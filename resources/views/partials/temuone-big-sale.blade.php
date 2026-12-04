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
            <div class="small text-muted mt-2" id="bsd-status"></div>
        </div>
        <div class="bsd-foot">
            <button type="button" class="btn btn-sm btn-outline-danger" id="bsd-stop-btn"
                title="Switch the Big Sale discount of the selected rows off">
                <i class="fas fa-ban me-1"></i>Stop discount
            </button>
            <span class="bsd-spacer"></span>
            <button type="button" class="btn btn-sm btn-secondary" id="bsd-cancel-btn">Close</button>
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
    const BS_TODAY = '{{ $bigSaleToday ?? \Carbon\Carbon::today()->toDateString() }}';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const STATUS_META = {
        running:   { label: 'Running',   cls: 'bg-success' },
        scheduled: { label: 'Scheduled', cls: 'bg-info text-dark' },
        ended:     { label: 'Ended',     cls: 'bg-danger' },
        stopped:   { label: 'Stopped',   cls: 'bg-secondary' },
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
            sorter: temuComputedSorter(function (d) { return { running: 4, scheduled: 3, stopped: 2, ended: 1 }[d && d.bs_status] || null; }),
            headerTooltip: 'Running = Big Sale discount is switched on and today is inside its dates. Scheduled = starts later. Ended = past the end date. Stopped = switched off.',
            formatter: function (cell) {
                const row = cell.getRow().getData() || {};
                const m = STATUS_META[row.bs_status];
                if (row.is_parent_summary || !m) return '';
                const label = row.bs_status === 'scheduled' ? 'From ' + shortDate(row.bs_start) : m.label;
                return '<span class="badge ' + m.cls + '" title="' + esc(m.label + ': ' + row.bs_start + ' → ' + row.bs_end) + '">' + esc(label) + '</span>';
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
                row.update({ bs_discount: it.bs_discount, bs_start: it.bs_start, bs_end: it.bs_end, bs_active: it.bs_active, bs_status: it.bs_status });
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
            if (typeof showToast === 'function') showToast('Big Sale ' + pct + '% applied on ' + ((res && res.saved) || skus.length) + ' SKU(s), ' + start + ' → ' + end, 'success');
            closeModal();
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
    $(document).on('click', '#bsd-stop-btn', stop);
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && isOpen() && !isMin()) setMinimized(true); });
})();
</script>
@endif
