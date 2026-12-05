{{--
    Temu 1 "Create Big Sale Discount" (new-temuone).
    Button + minimizable modal that puts a Big Sale discount (% + period) on the ticked rows. It fills the Big Sale Discount
    column, shows the GPRFT% / GROI% / NPFT% / NROI% the SKU keeps after the discount, and the status column says whether the
    discount is running. Button: green = some discount is active, red = discounts exist but none is active.
    Parts: 'css' (inside <style>), 'button' (toolbar), 'modal' (with the other modals), 'script' (before the page script).
--}}
@php $bsPart = $bsPart ?? 'button'; @endphp

@if ($bsPart === 'css')
        #bsd-open-btn { color: #fff; }
        #bsd-open-btn.is-active { background: #198754; border-color: #198754; }
        #bsd-open-btn.is-inactive { background: #dc3545; border-color: #dc3545; }
        #bsd-open-btn.is-none { background: #6c757d; border-color: #6c757d; }
        #bsd-open-btn .bsd-count { font-weight: 700; }
        /* Docked to the right edge, full height. No dimming and click-through, so the grid stays usable (tick rows) while it is open. */
        .bsd-overlay { position: fixed; inset: 0; background: transparent; pointer-events: none; z-index: 1050; }
        .bsd-panel {
            position: fixed; top: 0; right: 0; bottom: 0; left: auto;
            width: min(780px, 96vw); height: 100vh; display: flex; flex-direction: column;
            background: #fff; border-radius: 0; box-shadow: -8px 0 30px rgba(15, 23, 42, .3);
            z-index: 1055; overflow: hidden;
        }
        .bsd-panel.is-min {
            top: auto; bottom: 12px; right: 12px; left: auto; width: 330px; height: auto; border-radius: 8px;
        }
        .bsd-panel.is-min .bsd-body, .bsd-panel.is-min .bsd-foot { display: none; }
        .bsd-head {
            display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: #198754; color: #fff;
            font-weight: 700; font-size: 14px; flex: 0 0 auto;
        }
        .bsd-head .bsd-title { flex: 1 1 auto; cursor: default; }
        .bsd-panel.is-min .bsd-head .bsd-title { cursor: pointer; }
        .bsd-head .bsd-hbtn {
            border: 0; background: rgba(255, 255, 255, .18); color: #fff; width: 28px; height: 28px; border-radius: 4px;
            line-height: 1; cursor: pointer;
        }
        .bsd-head .bsd-hbtn:hover { background: rgba(255, 255, 255, .35); }
        .bsd-body { padding: 10px 12px; overflow: hidden; flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
        .bsd-foot { padding: 8px 12px; border-top: 1px solid #dee2e6; display: flex; gap: 8px; align-items: center; flex: 0 0 auto; }
        .bsd-foot .bsd-spacer { flex: 1 1 auto; }
        .bsd-fields { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
        .bsd-fields label { font-size: 12px; font-weight: 600; margin-bottom: 2px; display: block; }
        .bsd-fields .form-control { height: 31px; font-size: 13px; }
        .bsd-preview-wrap { flex: 1 1 auto; min-height: 0; overflow: auto; border: 1px solid #dee2e6; border-radius: 4px; }
        .bsd-preview { width: 100%; font-size: 12px; margin: 0; }
        .bsd-preview th { position: sticky; top: 0; background: #f1f3f5; z-index: 1; white-space: nowrap; }
        .bsd-preview td, .bsd-preview th { padding: 3px 8px; text-align: right; white-space: nowrap; }
        .bsd-preview td:first-child, .bsd-preview th:first-child { text-align: left; }
        .bsd-temu { flex: 1 1 auto; min-height: 0; display: none; flex-direction: column; }
        .bsd-temu.is-on { display: flex; }
        .bsd-temu .bsd-preview td.bsd-left, .bsd-temu .bsd-preview th.bsd-left { text-align: left; white-space: normal; }
@endif

@if ($bsPart === 'button')
    <button type="button" class="btn btn-sm is-none" id="bsd-open-btn"
        title="Put a Big Sale discount on the selected rows. Green = a Big Sale discount is active, red = discounts exist but none is active.">
        <i class="fas fa-tags me-1"></i> Create Big Sale Discount <span class="bsd-count" id="bsd-open-count"></span>
    </button>
@endif

@if ($bsPart === 'modal')
    <div class="bsd-overlay" id="bsd-overlay" style="display:none;"></div>
    <div class="bsd-panel" id="bsd-panel" style="display:none;" role="dialog" aria-labelledby="bsd-title">
        <div class="bsd-head">
            <i class="fas fa-tags"></i>
            <span class="bsd-title" id="bsd-title" title="Click to restore when minimized">Create Big Sale Discount <span id="bsd-min-info" class="fw-normal"></span></span>
            <button type="button" class="bsd-hbtn" id="bsd-min-btn" title="Minimize" aria-label="Minimize"><i class="fas fa-minus"></i></button>
            <button type="button" class="bsd-hbtn" id="bsd-close-btn" title="Close" aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>
        <div class="bsd-body">
            <p class="small text-muted mb-2">
                The discount is taken off each selected SKU&rsquo;s current Temu Price and fills the <strong>Big Sale Discount</strong> column.
                The four margin columns show what the SKU keeps after the discount. It counts as running between the start and end dates.
            </p>
            <div class="bsd-fields mb-2">
                <div>
                    <label for="bsd-pct">Discount %</label>
                    <input type="number" id="bsd-pct" class="form-control" min="0.01" max="95" step="0.1" value="10" style="width:100px;">
                </div>
                <div>
                    <label for="bsd-start">Start date</label>
                    <input type="date" id="bsd-start" class="form-control" style="width:150px;">
                </div>
                <div>
                    <label for="bsd-end">End date</label>
                    <input type="date" id="bsd-end" class="form-control" style="width:150px;">
                </div>
                <div>
                    <label>Period from start</label>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Quick period">
                        <button type="button" class="btn btn-outline-secondary bsd-period" data-days="1">1 day</button>
                        <button type="button" class="btn btn-outline-secondary bsd-period" data-days="3">3 days</button>
                        <button type="button" class="btn btn-outline-secondary bsd-period" data-days="7">7 days</button>
                        <button type="button" class="btn btn-outline-secondary bsd-period" data-days="14">14 days</button>
                        <button type="button" class="btn btn-outline-secondary bsd-period" data-days="30">30 days</button>
                    </div>
                </div>
                <div class="ms-auto d-flex gap-1 align-items-center">
                    <span class="badge bg-dark" id="bsd-sel-count">0 selected</span>
                    <span class="badge bg-danger d-none" id="bsd-neg-count" title="SKUs whose profit after the discount is below zero"></span>
                </div>
            </div>
            <div class="bsd-preview-wrap">
                <table class="table table-sm table-striped bsd-preview">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th title="Current Temu Price">Price</th>
                            <th title="Price after the discount">New Price</th>
                            <th title="Profit after discount ÷ new price">GPRFT%</th>
                            <th title="Profit after discount ÷ LP">GROI%</th>
                            <th title="(Profit − Ads% of new price) ÷ new price">NPFT%</th>
                            <th title="(Profit − Ads% of new price) ÷ LP">NROI%</th>
                            <th>Now</th>
                        </tr>
                    </thead>
                    <tbody id="bsd-preview-body">
                        <tr><td colspan="8" class="text-muted text-center py-3">Tick rows in the table first.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="bsd-temu" id="bsd-temu">
                <div class="alert alert-info py-2 small mb-2">
                    <strong>Step 2 &ndash; apply on Temu.</strong> The discount is saved in our system. Temu has no &ldquo;create discount&rdquo; API, so
                    the SKUs below are <strong>enrolled in Temu&rsquo;s Official Big Sale</strong> at <strong>Temu&rsquo;s own activity price</strong>
                    (it can differ from the % you typed). Nothing is sent to Temu until you press <strong>Confirm &amp; send to Temu</strong>.
                </div>
                <div class="d-flex gap-2 align-items-end mb-2">
                    <div class="flex-grow-1">
                        <label for="bsd-temu-activity" class="small fw-bold mb-1">Official Big Sale</label>
                        <select id="bsd-temu-activity" class="form-select form-select-sm"></select>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="bsd-temu-reload" title="Ask Temu again">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
                <div class="bsd-preview-wrap">
                    <table class="table table-sm table-striped bsd-preview">
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th title="Current Temu Price">Price</th>
                                <th title="Temu's own Big Sale price for this SKU">Temu Big Sale price</th>
                                <th title="Temu Big Sale price vs current price">% off</th>
                                <th title="Profit % after Temu's Big Sale price">GPRFT%</th>
                                <th title="Quantity to enroll = min(Temu's recommended quantity, our INV)">Qty / INV</th>
                                <th class="bsd-left">Result</th>
                            </tr>
                        </thead>
                        <tbody id="bsd-temu-body"></tbody>
                    </table>
                </div>
            </div>
            <div class="small text-muted mt-2" id="bsd-status"></div>
        </div>
        <div class="bsd-foot">
            <button type="button" class="btn btn-sm btn-outline-danger" id="bsd-stop-btn"
                title="Switch the Big Sale discount of the selected rows off">
                <i class="fas fa-ban me-1"></i>Stop discount
            </button>
            <span class="bsd-spacer"></span>
            <button type="button" class="btn btn-sm btn-secondary" id="bsd-cancel-btn">Close</button>
            <button type="button" class="btn btn-sm btn-warning d-none" id="bsd-temu-send-btn"
                title="Enroll the ready SKUs in the chosen Temu Official Big Sale. This changes live Temu promotions.">
                <i class="fas fa-paper-plane me-1"></i>Confirm &amp; send to Temu
            </button>
            <button type="button" class="btn btn-sm btn-success" id="bsd-apply-btn"
                title="Save the discount on the selected rows and make it active for the period">
                <i class="fas fa-check me-1"></i>Save &amp; Apply
            </button>
        </div>
    </div>
@endif

@if ($bsPart === 'script')
<script>
(function () {
    'use strict';
    const BS_SAVE_URL = '{{ route("newtemuone.big-sale.save") }}';
    const BS_STOP_URL = '{{ route("newtemuone.big-sale.deactivate") }}';
    const BS_TEMU_PREVIEW_URL = '{{ route("newtemuone.big-sale.temu-preview") }}';
    const BS_TEMU_ENROLL_URL = '{{ route("newtemuone.big-sale.temu-enroll") }}';
    const BS_TODAY = '{{ $bigSaleToday ?? \Carbon\Carbon::today()->toDateString() }}';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const STATUS_META = {
        running:   { label: 'Running',   cls: 'bg-success' },
        scheduled: { label: 'Scheduled', cls: 'bg-info text-dark' },
        ended:     { label: 'Ended',     cls: 'bg-danger' },
        stopped:   { label: 'Stopped',   cls: 'bg-secondary' },
        not_applied: { label: 'Not on Temu', cls: 'bg-warning text-dark' },
        failed:    { label: 'Failed on Temu', cls: 'bg-danger' },
    };

    function addDays(iso, days) {
        const d = new Date(iso + 'T00:00:00Z');
        d.setUTCDate(d.getUTCDate() + days);
        return d.toISOString().slice(0, 10);
    }
    const shortDate = (iso) => String(iso || '').slice(5);

    /** Margins the SKU keeps at pct% off its current Price (same chain as the GPRFT% / GROI% / NPFT% / NROI% columns). */
    function calc(row, pct) {
        const d = parseFloat(pct);
        if (!row || row.is_parent_summary || !isFinite(d) || d <= 0) return null;
        const basis = temuPriceBasis(row);
        if (!(basis > 0)) return null;
        const lp = parseFloat(row.lp) || 0;
        const ship = parseFloat(row.temu_ship) || 0;
        const price = basis * (1 - d / 100);
        if (!(price > 0)) return null;
        const profit = (price * TEMU_S_RECOVERY_RATE * temuRowMargin(row)) - ship - lp;
        const npft = profit - (price * (temuAdsPercentForNet() / 100));
        return {
            basis: basis, price: price, profit: profit, npftDollars: npft,
            gpft: (profit / price) * 100,
            groi: lp > 0 ? (profit / lp) * 100 : null,
            npft: (npft / price) * 100,
            nroi: lp > 0 ? (npft / lp) * 100 : null,
        };
    }

    const METRIC_KIND = { gpft: 'pft', groi: 'roi', npft: 'pft', nroi: 'roi' };
    const METRIC_NAME = { gpft: 'GPRFT%', groi: 'GROI%', npft: 'NPFT%', nroi: 'NROI%' };

    function metricOf(row, key) {
        if (!row || !(parseFloat(row.bs_discount) > 0)) return null;
        const c = calc(row, row.bs_discount);
        return c ? c[key] : null;
    }

    window.ntoBsMetricValue = metricOf;
    window.ntoBsMetricColumn = function (key, width) {
        return {
            title: 'BS ' + METRIC_NAME[key],
            field: 'bs_' + key,
            hozAlign: 'center',
            width: width || 74,
            sorter: temuComputedSorter(function (d) { return metricOf(d, key); }),
            headerTooltip: METRIC_NAME[key] + ' after the Big Sale discount: the SKU\'s current Price less the Big Sale Discount %, same profit chain as the ' + METRIC_NAME[key] + ' column.',
            formatter: function (cell) {
                const row = cell.getRow().getData() || {};
                if (row.is_parent_summary || !(parseFloat(row.bs_discount) > 0)) return '';
                const c = calc(row, row.bs_discount);
                if (!c) return '<span style="color:#6c757d;">—</span>';
                const tip = 'After ' + Number(row.bs_discount) + '% off: Price $' + c.basis.toFixed(2) + ' → $' + c.price.toFixed(2)
                    + ', profit $' + c.profit.toFixed(2) + (key === 'npft' || key === 'nroi' ? ', net of ads $' + c.npftDollars.toFixed(2) : '');
                return temuPercentCell(c[key], METRIC_KIND[key], tip);
            },
        };
    };
    window.ntoBsDiscountColumn = function () {
        return {
            title: 'Big Sale Discount',
            field: 'bs_discount',
            hozAlign: 'center',
            width: 74,
            sorter: temuComputedSorter(function (d) { const n = parseFloat(d && d.bs_discount); return n > 0 ? n : null; }),
            headerTooltip: 'Big Sale discount % set with "Create Big Sale Discount".',
            formatter: function (cell) {
                const row = cell.getRow().getData() || {};
                const n = parseFloat(row.bs_discount);
                if (row.is_parent_summary || !(n > 0)) return '';
                return '<span style="font-weight:700;" title="' + esc(row.bs_start + ' → ' + row.bs_end) + '">' + (Math.round(n * 100) / 100) + '%</span>';
            },
        };
    };
    window.ntoBsStatusColumn = function () {
        return {
            title: 'Big Sale Running',
            field: 'bs_status',
            hozAlign: 'center',
            width: 86,
            sorter: temuComputedSorter(function (d) { return { running: 6, scheduled: 5, failed: 4, not_applied: 3, stopped: 2, ended: 1 }[d && d.bs_status] || null; }),
            headerTooltip: 'Running = Temu enrolled the SKU in its Official Big Sale and today is inside the dates. Scheduled = enrolled, starts later. Ended = past the end date. Not on Temu = saved here but never enrolled on Temu. Failed on Temu = Temu refused it (hover for the reason). Stopped = switched off.',
            formatter: function (cell) {
                const row = cell.getRow().getData() || {};
                const m = STATUS_META[row.bs_status];
                if (row.is_parent_summary || !m) return '';
                const label = row.bs_status === 'scheduled' ? 'From ' + shortDate(row.bs_start) : m.label;
                let tip = m.label + ': ' + row.bs_start + ' → ' + row.bs_end;
                if (row.bs_status === 'not_applied') tip += '\nNot enrolled on Temu yet (not sent, or Temu has no open Big Sale). Open "Create Big Sale Discount" → Save & Apply to send it.';
                if (row.bs_temu_message && row.bs_status !== 'running' && row.bs_status !== 'scheduled') tip += '\nTemu: ' + row.bs_temu_message;
                if (row.bs_temu_activity && (row.bs_status === 'running' || row.bs_status === 'scheduled' || row.bs_status === 'ended')) tip += '\nTemu activity #' + row.bs_temu_activity;
                return '<span class="badge ' + m.cls + '" title="' + esc(tip) + '">' + esc(label) + '</span>';
            },
        };
    };

    function childRows(rows) {
        return (rows || []).filter(function (r) { return chPromoIsChildRow(r.getData() || {}); });
    }
    function selectedRows() {
        return (table && typeof table.getSelectedRows === 'function') ? childRows(table.getSelectedRows()) : [];
    }
    const skuOf = (d) => chPromoSku(d);

    /** Button colour: green when a Big Sale discount is active, red when discounts exist but none is active. */
    function refreshButton() {
        const btn = document.getElementById('bsd-open-btn');
        if (!btn || !table) return;
        let active = 0, inactive = 0;
        (table.getData() || []).forEach(function (d) {
            if (!d || d.is_parent_summary || !(parseFloat(d.bs_discount) > 0)) return;
            if (d.bs_active) active++; else inactive++;
        });
        btn.classList.remove('is-active', 'is-inactive', 'is-none');
        btn.classList.add(active > 0 ? 'is-active' : (inactive > 0 ? 'is-inactive' : 'is-none'));
        const count = document.getElementById('bsd-open-count');
        if (count) count.textContent = active > 0 ? '(' + active + ' active' + (inactive ? ', ' + inactive + ' off' : '') + ')' : (inactive > 0 ? '(' + inactive + ' off)' : '');
        btn.title = 'Put a Big Sale discount on the selected rows. Active: ' + active + ', inactive (ended / stopped): ' + inactive + '. Green = active, red = none active.';
    }
    window.ntoBigSaleRefreshButton = refreshButton;

    const $ = window.jQuery;
    const panel = () => document.getElementById('bsd-panel');
    const isOpen = () => { const p = panel(); return !!p && p.style.display !== 'none'; };
    const isMin = () => { const p = panel(); return !!p && p.classList.contains('is-min'); };
    const status = (t) => { const el = document.getElementById('bsd-status'); if (el) el.textContent = t || ''; };
    const fmtPct = (n) => (n == null || !isFinite(n)) ? '—' : Math.round(n) + '%';
    const pctColor = (n) => (n == null || !isFinite(n)) ? '#6c757d' : (n < 0 ? '#dc3545' : '#198754');

    function renderPreview() {
        if (!isOpen()) return;
        const rows = selectedRows();
        const pct = parseFloat(document.getElementById('bsd-pct').value);
        document.getElementById('bsd-sel-count').textContent = rows.length + ' selected';
        const minInfo = document.getElementById('bsd-min-info');
        if (minInfo) minInfo.textContent = '— ' + rows.length + ' selected' + (pct > 0 ? ', ' + pct + '%' : '');
        const tb = document.getElementById('bsd-preview-body');
        if (!rows.length) {
            tb.innerHTML = '<tr><td colspan="8" class="text-muted text-center py-3">Tick rows in the table first (you can minimize this window to select).</td></tr>';
            document.getElementById('bsd-neg-count').classList.add('d-none');
            return;
        }
        let neg = 0;
        const html = [];
        rows.forEach(function (r, i) {
            const d = r.getData() || {};
            const c = calc(d, pct);
            if (c && c.profit < 0) neg++;
            if (i >= 2000) return;
            const has = parseFloat(d.bs_discount) > 0;
            const now = has ? (STATUS_META[d.bs_status] ? STATUS_META[d.bs_status].label + ' ' + d.bs_discount + '%' : d.bs_discount + '%') : '';
            const cellHtml = (v) => '<td style="color:' + pctColor(v) + ';font-weight:700;">' + fmtPct(v) + '</td>';
            html.push('<tr><td>' + esc(skuOf(d)) + '</td>'
                + '<td>' + (c ? '$' + c.basis.toFixed(2) : '—') + '</td>'
                + '<td>' + (c ? '$' + c.price.toFixed(2) : '—') + '</td>'
                + cellHtml(c && c.gpft) + cellHtml(c && c.groi) + cellHtml(c && c.npft) + cellHtml(c && c.nroi)
                + '<td class="text-muted">' + esc(now) + '</td></tr>');
        });
        if (rows.length > 2000) html.push('<tr><td colspan="8" class="text-muted text-center">… and ' + (rows.length - 2000) + ' more (all are saved)</td></tr>');
        tb.innerHTML = html.join('');
        const negEl = document.getElementById('bsd-neg-count');
        negEl.classList.toggle('d-none', neg === 0);
        negEl.textContent = neg + ' below 0 profit';
    }
    window.ntoBigSaleSelectionChanged = renderPreview;

    function setMinimized(min) {
        const p = panel();
        p.classList.toggle('is-min', !!min);
        document.getElementById('bsd-overlay').style.display = min ? 'none' : 'block';
        const icon = document.querySelector('#bsd-min-btn i');
        if (icon) icon.className = min ? 'fas fa-window-maximize' : 'fas fa-minus';
        document.getElementById('bsd-min-btn').title = min ? 'Restore' : 'Minimize';
        document.getElementById('bsd-min-info').style.display = min ? '' : 'none';
        if (!min) renderPreview();
    }
    function openModal() {
        const start = document.getElementById('bsd-start');
        const end = document.getElementById('bsd-end');
        if (!start.value) start.value = BS_TODAY;
        if (!end.value) end.value = addDays(start.value, 6);
        panel().style.display = 'flex';
        setMinimized(false);
        status('');
        renderPreview();
    }
    function closeModal() {
        panel().style.display = 'none';
        document.getElementById('bsd-overlay').style.display = 'none';
        setStep(1);
    }

    /* ---------- Step 2: apply on Temu (Official Big Sale enroll). Preview first, send only after confirm. ---------- */
    let temuSkus = [];
    let temuItems = [];
    let temuSent = false;

    function setStep(n) {
        document.querySelectorAll('#bsd-panel .bsd-body > p, #bsd-panel .bsd-body > .bsd-fields, #bsd-panel .bsd-body > .bsd-preview-wrap')
            .forEach(function (el) { el.style.display = n === 2 ? 'none' : ''; });
        document.getElementById('bsd-temu').classList.toggle('is-on', n === 2);
        $('#bsd-apply-btn, #bsd-stop-btn').toggleClass('d-none', n === 2);
        if (n !== 2) {
            $('#bsd-temu-send-btn').addClass('d-none');
            temuSkus = []; temuItems = []; temuSent = false;
        }
    }

    function rowDataBySku(skus) {
        const want = {};
        skus.forEach(function (s) { want[String(s).toLowerCase()] = true; });
        const out = {};
        (table.getRows() || []).forEach(function (r) {
            const d = r.getData() || {};
            if (d.is_parent_summary) return;
            const k = String(skuOf(d)).toLowerCase();
            if (want[k]) out[k] = d;
        });
        return out;
    }

    function renderTemuItems(results) {
        const byRow = rowDataBySku(temuItems.map(function (i) { return i.sku; }));
        const resBySku = {};
        (results || []).forEach(function (r) { resBySku[String(r.sku).toLowerCase()] = r; });
        const html = temuItems.map(function (it) {
            const d = byRow[String(it.sku).toLowerCase()] || null;
            const basis = d ? temuPriceBasis(d) : 0;
            const ap = it.activity_price;
            const off = (basis > 0 && ap > 0) ? (1 - ap / basis) * 100 : null;
            const c = (off != null && off > 0 && d) ? calc(d, off) : null;
            const res = resBySku[String(it.sku).toLowerCase()];
            let result;
            if (res) {
                const cls = res.status === 'ok' ? 'bg-success' : (res.status === 'skipped' ? 'bg-secondary' : 'bg-danger');
                const lbl = res.status === 'ok' ? 'Enrolled' : (res.status === 'skipped' ? 'Skipped' : 'Failed');
                result = '<span class="badge ' + cls + '">' + lbl + '</span> <span class="text-muted">' + esc(res.status === 'ok' ? '' : res.message) + '</span>';
            } else if (it.status === 'ready') {
                result = '<span class="badge bg-info text-dark">Ready</span>'
                    + (it.other_skus && it.other_skus.length ? ' <span class="text-muted" title="Temu enrolls a goods with all its SKUs">+ also enrolls ' + esc(it.other_skus.join(', ')) + '</span>' : '')
                    + (it.warning ? ' <span class="text-danger fw-bold">' + esc(it.warning) + '</span>' : '');
            } else {
                result = '<span class="badge bg-secondary">Skip</span> <span class="text-muted">' + esc(it.reason || '') + '</span>';
            }
            return '<tr><td>' + esc(it.sku) + '</td>'
                + '<td>' + (basis > 0 ? '$' + basis.toFixed(2) : '—') + '</td>'
                + '<td>' + (ap > 0 ? '$' + Number(ap).toFixed(2) : '—') + '</td>'
                + '<td>' + (off != null ? Math.round(off * 10) / 10 + '%' : '—') + '</td>'
                + '<td style="color:' + pctColor(c && c.gpft) + ';font-weight:700;">' + fmtPct(c && c.gpft) + '</td>'
                + '<td>' + (it.status === 'ready' ? it.qty + ' / ' + it.inv : '—') + '</td>'
                + '<td class="bsd-left">' + result + '</td></tr>';
        }).join('');
        document.getElementById('bsd-temu-body').innerHTML = html
            || '<tr><td colspan="7" class="text-muted text-center py-3">Nothing to show.</td></tr>';
    }

    function loadTemuPreview(activityId, refresh) {
        status('Asking Temu for open Official Big Sales…');
        $('#bsd-temu-send-btn').addClass('d-none');
        document.getElementById('bsd-temu-body').innerHTML = '<tr><td colspan="7" class="text-muted text-center py-3">Loading from Temu…</td></tr>';
        const payload = { skus: temuSkus, refresh: !!refresh };
        if (activityId) payload.activity_id = activityId;
        post(BS_TEMU_PREVIEW_URL, payload).done(function (res) {
            const sel = document.getElementById('bsd-temu-activity');
            const acts = (res && res.activities) || [];
            sel.innerHTML = acts.map(function (a) {
                return '<option value="' + esc(a.activity_id) + '">' + esc(a.name + ' — ' + a.status + (a.start ? ', ' + a.start : '') + (a.end ? ' → ' + a.end : '') + ' (#' + a.activity_id + ')') + '</option>';
            }).join('') || '<option value="">No open Official Big Sale</option>';
            if (res && res.activity_id) sel.value = res.activity_id;
            temuItems = (res && res.items) || [];
            renderTemuItems(null);
            applyItems(res && res.rows);
            if (!acts.length) {
                status((res && res.message) || 'Temu has no open Official Big Sale. Nothing applied on Temu.');
                return;
            }
            const ready = res.ready || 0;
            status('Saved in our system. On Temu: ' + ready + ' SKU(s) ready to enroll, ' + (res.skipped || 0) + ' skipped. Nothing sent yet.');
            $('#bsd-temu-send-btn').toggleClass('d-none', ready < 1).prop('disabled', false);
        }).fail(function (xhr) {
            temuItems = [];
            renderTemuItems(null);
            status('Saved in our system, but Temu could not be reached: ' + errMsg(xhr) + ' — NOT applied on Temu.');
        });
    }

    function openTemuStep(skus) {
        temuSkus = skus.slice();
        temuSent = false;
        setStep(2);
        loadTemuPreview(null, false);
    }

    function sendToTemu() {
        const activityId = document.getElementById('bsd-temu-activity').value;
        const ready = temuItems.filter(function (i) { return i.status === 'ready'; });
        if (!activityId || !ready.length) { status('Nothing ready to send.'); return; }
        const goods = {};
        ready.forEach(function (i) { goods[i.goods_id] = true; });
        if (!window.confirm('Enroll ' + ready.length + ' SKU(s) (' + Object.keys(goods).length + ' goods) in Temu Official Big Sale #' + activityId
            + ' at Temu\'s activity prices?\n\nThis changes live Temu promotions and Temu has no withdraw API (remove in Seller Center).')) return;
        busy(true);
        $('#bsd-temu-send-btn').prop('disabled', true);
        status('Sending to Temu…');
        post(BS_TEMU_ENROLL_URL, { skus: temuSkus, activity_id: activityId, confirm: true }).done(function (res) {
            temuSent = true;
            renderTemuItems(res && res.results);
            applyItems(res && res.rows);
            status((res && res.message) || 'Done.');
            $('#bsd-temu-send-btn').addClass('d-none');
            if (typeof showToast === 'function') showToast((res && res.message) || 'Sent to Temu', (res && res.failed_goods) ? 'warning' : 'success');
        }).fail(function (xhr) {
            status('Temu enroll failed: ' + errMsg(xhr));
            $('#bsd-temu-send-btn').prop('disabled', false);
        }).always(function () { busy(false); });
    }

    function applyItems(items) {
        const map = {};
        (items || []).forEach(function (it) { map[String(it.sku).toLowerCase()] = it; });
        const blocked = table && typeof table.blockRedraw === 'function';
        if (blocked) table.blockRedraw();
        try {
            (table.getRows() || []).forEach(function (row) {
                const d = row.getData() || {};
                if (d.is_parent_summary) return;
                const it = map[String(skuOf(d)).toLowerCase()];
                if (!it) return;
                row.update({
                    bs_discount: it.bs_discount, bs_start: it.bs_start, bs_end: it.bs_end, bs_active: it.bs_active, bs_status: it.bs_status,
                    bs_temu_status: it.bs_temu_status, bs_temu_message: it.bs_temu_message, bs_temu_activity: it.bs_temu_activity,
                });
            });
        } finally {
            if (blocked) table.restoreRedraw();
        }
        refreshButton();
    }

    function post(url, payload) {
        return $.ajax({
            url: url, method: 'POST', dataType: 'json', contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            data: JSON.stringify(payload),
        });
    }
    const errMsg = (xhr) => {
        const j = xhr && xhr.responseJSON;
        if (j && j.errors) return Object.values(j.errors).map((a) => a[0]).join(' ');
        return (j && j.message) || (xhr && xhr.statusText) || 'Request failed';
    };
    function busy(b) { $('#bsd-apply-btn, #bsd-stop-btn').prop('disabled', b); }

    function apply() {
        const rows = selectedRows();
        const pct = parseFloat(document.getElementById('bsd-pct').value);
        const start = document.getElementById('bsd-start').value;
        const end = document.getElementById('bsd-end').value;
        if (!rows.length) { status('Tick at least one SKU row in the table first.'); return; }
        if (!isFinite(pct) || pct < 0.01 || pct > 95) { status('Discount % must be between 0.01 and 95.'); return; }
        if (!start || !end) { status('Pick the start and end date.'); return; }
        if (end < start) { status('End date must not be before the start date.'); return; }
        const skus = rows.map((r) => skuOf(r.getData() || {})).filter(Boolean);
        busy(true);
        status('Saving…');
        post(BS_SAVE_URL, { skus: skus, discount_pct: pct, start_date: start, end_date: end }).done(function (res) {
            applyItems(res && res.items);
            if (typeof showToast === 'function') showToast('Big Sale ' + pct + '% saved on ' + ((res && res.saved) || skus.length) + ' SKU(s), ' + start + ' → ' + end + '. Now apply on Temu.', 'success');
            openTemuStep(skus);
        }).fail(function (xhr) {
            status('Could not save: ' + errMsg(xhr));
        }).always(function () { busy(false); });
    }

    function stop() {
        const rows = selectedRows().filter((r) => parseFloat((r.getData() || {}).bs_discount) > 0);
        if (!rows.length) { status('None of the selected SKUs has a Big Sale discount.'); return; }
        if (!window.confirm('Switch the Big Sale discount off on ' + rows.length + ' selected SKU(s)?')) return;
        busy(true);
        status('Stopping…');
        post(BS_STOP_URL, { skus: rows.map((r) => skuOf(r.getData() || {})) }).done(function (res) {
            applyItems(res && res.items);
            if (typeof showToast === 'function') showToast('Big Sale discount stopped on ' + ((res && res.stopped) || rows.length) + ' SKU(s)', 'success');
            renderPreview();
            status('Stopped.');
        }).fail(function (xhr) {
            status('Could not stop: ' + errMsg(xhr));
        }).always(function () { busy(false); });
    }

    $(document).on('click', '#bsd-open-btn', openModal);
    $(document).on('click', '#bsd-close-btn, #bsd-cancel-btn', closeModal);
    $(document).on('click', '#bsd-min-btn', function () { setMinimized(!isMin()); });
    $(document).on('click', '#bsd-title', function () { if (isMin()) setMinimized(false); });
    $(document).on('input change', '#bsd-pct', renderPreview);
    $(document).on('change', '#bsd-start', function () {
        const end = document.getElementById('bsd-end');
        if (end.value && end.value < this.value) end.value = this.value;
    });
    $(document).on('click', '.bsd-period', function () {
        const start = document.getElementById('bsd-start');
        if (!start.value) start.value = BS_TODAY;
        document.getElementById('bsd-end').value = addDays(start.value, Math.max(0, parseInt($(this).attr('data-days'), 10) - 1));
    });
    $(document).on('click', '#bsd-apply-btn', apply);
    $(document).on('click', '#bsd-temu-send-btn', sendToTemu);
    $(document).on('change', '#bsd-temu-activity', function () { if (!temuSent && this.value) loadTemuPreview(this.value, false); });
    $(document).on('click', '#bsd-temu-reload', function () { if (!temuSent) loadTemuPreview(document.getElementById('bsd-temu-activity').value, true); });
    $(document).on('click', '#bsd-stop-btn', stop);
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && isOpen() && !isMin()) setMinimized(true); });
})();
</script>
@endif
