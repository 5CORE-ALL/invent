{{--
  /pls-pricing EL30 Dil % coupon: same button, modal, slabs, Coupon Automation and Coupon column as the eBay pages.
  PLS uses real Shopify discount codes. Shopify coupons in this app may hold only SKUs whose PLS L30 is 0.
  Include: button | modal | script | column
--}}
@php
    $plsCpnPart = $plsCpnPart ?? 'button';
@endphp

@if($plsCpnPart === 'button')
<button type="button" id="pls-zero-sold-coupon-btn" class="btn btn-outline-secondary btn-sm pricing-filter-item el30cpn-btn"
    title="Shopify coupon by PLS Dil % slab. PLS Dil % = PLS L30 ÷ INV × 100. Only SKUs with PLS L30 = 0 can go on a Shopify coupon. Coupon % of 0 leaves that slab off.">
    <i class="fas fa-ticket-alt"></i> EL30 CPN Off
</button>
@endif

@if($plsCpnPart === 'modal')
<style>
    .el30cpn-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .el30cpn .modal-content.el30cpn-content { border: 0; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 70px rgba(76, 29, 149, .35); background: #faf7ff; }
    .el30cpn-hero { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 16px; padding: 16px 22px; color: #fff;
        background: linear-gradient(120deg, #6d28d9, #db2777, #f97316, #6d28d9); background-size: 300% 300%; animation: el30cpnFlow 9s ease infinite; }
    .el30cpn-hero::after { content: ""; position: absolute; inset: 0; pointer-events: none;
        background: radial-gradient(circle at 12% 20%, rgba(255,255,255,.22), transparent 38%), radial-gradient(circle at 88% 85%, rgba(255,255,255,.16), transparent 40%); }
    .el30cpn-hero > * { position: relative; z-index: 1; }
    @keyframes el30cpnFlow { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
    .el30cpn-gif { width: 84px; height: 84px; border-radius: 20px; border: 3px solid rgba(255,255,255,.85); box-shadow: 0 8px 22px rgba(0,0,0,.25); flex: 0 0 auto; background: #fff; }
    .el30cpn-hero-text { flex: 1 1 240px; min-width: 0; }
    .el30cpn-hero .modal-title { font-size: 1.25rem; font-weight: 800; letter-spacing: .01em; text-shadow: 0 2px 8px rgba(0,0,0,.25); margin: 0; }
    .el30cpn-mkt { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 6px; padding: 3px 14px 3px 4px; border-radius: 999px; background: #fff; color: #3b0764; font-weight: 800; font-size: .85rem; box-shadow: 0 3px 10px rgba(0,0,0,.2); }
    .el30cpn-mkt img { width: 30px; height: 30px; border-radius: 50%; object-fit: contain; background: #fff; }
    .el30cpn-sub { font-size: .8rem; opacity: .92; margin-top: 2px; }
    .el30cpn-formula { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 999px; background: rgba(255,255,255,.2); border: 1px dashed rgba(255,255,255,.7); font-size: .74rem; font-weight: 700; letter-spacing: .02em; }
    .el30cpn-power { display: flex; align-items: center; gap: 10px; padding: 8px 14px; border-radius: 999px; background: rgba(255,255,255,.18); backdrop-filter: blur(4px); border: 1px solid rgba(255,255,255,.45); }
    .el30cpn-power .form-check-input { width: 3rem; height: 1.5rem; margin: 0; cursor: pointer; background-color: rgba(255,255,255,.45); border-color: rgba(255,255,255,.8); }
    .el30cpn-power .form-check-input:checked { background-color: #22c55e; border-color: #bbf7d0; box-shadow: 0 0 0 4px rgba(34,197,94,.3); }
    .el30cpn-power label { font-weight: 800; font-size: .9rem; margin: 0; white-space: nowrap; cursor: pointer; }
    .el30cpn-power label .fa-bolt { color: #fde047; margin-right: 2px; }
    .el30cpn-state { margin-left: 6px; padding: 2px 10px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.28); }
    .el30cpn-state.is-on { background: #16a34a; }
    .el30cpn-hero .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: .9; align-self: flex-start; }
    .el30cpn .modal-body { padding: 18px 22px 20px; background: linear-gradient(180deg, #faf7ff 0%, #fff5fa 100%); }
    .el30cpn-note { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-radius: 14px; font-size: .78rem; color: #4c1d95; background: #ede9fe; border: 1px solid #ddd6fe; margin-bottom: 14px; }
    .el30cpn-note i { color: #7c3aed; margin-top: 2px; }
    .el30cpn-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
    .el30cpn-table thead th { padding: 6px 6px; font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7c3aed; font-weight: 800; border: 0; background: transparent; }
    .el30cpn-table tbody tr { background: #fff; box-shadow: 0 2px 10px rgba(76, 29, 149, .08); }
    .el30cpn-table tbody td { padding: 10px 6px; border: 0; vertical-align: middle; }
    .el30cpn-table tbody td:first-child { border-radius: 14px 0 0 14px; border-left: 6px solid var(--c, #7c3aed); }
    .el30cpn-table tbody td:last-child { border-radius: 0 14px 14px 0; }
    .el30cpn-input { width: 78px !important; border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; color: #3b0764; text-align: center; }
    .el30cpn-count { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px 4px 14px; border-radius: 999px; font-weight: 800; font-size: 1rem; color: #fff;
        background: linear-gradient(135deg, var(--c, #7c3aed), color-mix(in srgb, var(--c, #7c3aed) 55%, #ec4899)); }
    .el30cpn-pct { display: inline-flex; align-items: center; border: 2px solid #ede9fe; border-radius: 10px; background: #fff; overflow: hidden; }
    .el30cpn-pct input { width: 56px !important; border: 0 !important; box-shadow: none !important; text-align: center; font-weight: 800; color: #be185d; background: transparent; }
    .el30cpn-pct span { padding: 0 10px 0 2px; font-weight: 800; color: #db2777; }
    .el30cpn-code { display: inline-block; white-space: nowrap; padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: .75rem; letter-spacing: .06em; color: #9ca3af; border: 2px dashed #e5e7eb; background: #f9fafb; }
    .el30cpn-code.is-on { color: #fff; border-color: rgba(255,255,255,.75); background: linear-gradient(135deg, #7c3aed, #db2777); }
    .el30cpn-del { width: 30px; height: 30px; border-radius: 50%; border: 0; background: #fee2e2; color: #dc2626; font-weight: 800; }
    .el30cpn-add { border: 0; border-radius: 999px; padding: 8px 20px; font-weight: 800; color: #fff; background: linear-gradient(135deg, #06b6d4, #6366f1, #a855f7); }
    .el30cpn-status { display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: .8rem; font-weight: 600; color: #6b21a8; }
    .el30cpn-scope { margin-top: 16px; padding: 14px 16px; border-radius: 18px; background: #fff; border: 2px solid #ede9fe; }
    .el30cpn-scope-head { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
    .el30cpn-scope-modes { display: flex; flex-wrap: wrap; gap: 6px 18px; }
    .el30cpn-scope-head label { margin: 0; font-weight: 700; font-size: .85rem; color: #4c1d95; cursor: pointer; }
    .el30cpn-scope-body { margin-top: 12px; }
    .el30cpn-scope-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; }
    .el30cpn-scope-tools input[type=search] { flex: 1 1 200px; min-width: 160px; border-radius: 10px; border: 2px solid #ede9fe; padding: 4px 10px; font-size: .82rem; }
    .el30cpn-mini { border: 0; border-radius: 999px; padding: 4px 12px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .el30cpn-sku-list { max-height: 210px; overflow: auto; border: 2px solid #ede9fe; border-radius: 12px; padding: 6px 10px; display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 2px 12px; background: #faf7ff; }
    .el30cpn-sku-list label { margin: 0; font-size: .78rem; font-weight: 600; color: #374151; display: flex; align-items: center; gap: 6px; }
    .el30cpn-paste { width: 100%; margin-top: 8px; border-radius: 10px; border: 2px solid #ede9fe; padding: 6px 10px; font-size: .8rem; min-height: 54px; }
    .el30cpn-scope-note { font-size: .74rem; color: #6b21a8; margin-top: 6px; }
    .el30cpn-auto { margin-top: 16px; padding: 12px 16px; border-radius: 18px; background: #fff; border: 2px solid #fde68a; }
    .el30cpn-auto-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .el30cpn-auto-row b { color: #92400e; }
    .el30cpn-auto-state { font-size: .72rem; font-weight: 800; padding: 2px 10px; border-radius: 999px; background: #f3f4f6; color: #374151; }
    .el30cpn-auto-state.on { background: #dcfce7; color: #166534; }
    .el30cpn-auto-last { font-size: .72rem; color: #6b7280; margin-left: auto; }
    .el30cpn-run { margin-top: 16px; border-radius: 18px; background: #fff; border: 2px solid #dcfce7; overflow: hidden; }
    .el30cpn-run-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 16px; cursor: pointer; color: #14532d; background: linear-gradient(90deg, #f0fdf4, #fff); }
    .el30cpn-run-body { padding: 4px 16px 14px; }
    .el30cpn-run-camp { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 12px 0 6px; font-size: .78rem; font-weight: 800; color: #14532d; }
    .el30cpn-run-camp .code { padding: 2px 10px; border-radius: 8px; color: #fff; background: linear-gradient(135deg, #7c3aed, #db2777); }
    .el30cpn-run-list { max-height: 300px; overflow: auto; border: 2px solid #dcfce7; border-radius: 12px; background: #f7fdf9; }
    .el30cpn-run-sku { padding: 1px 9px; border-radius: 999px; background: #fff; border: 1px solid #bbf7d0; font-weight: 700; color: #14532d; }
    .el30cpn-run-msg { padding: 18px 12px; text-align: center; font-size: .8rem; font-weight: 700; color: #166534; }
</style>
<div class="modal fade el30cpn" id="pls-zero-sold-coupon-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content el30cpn-content">
            <div class="el30cpn-hero">
                <img class="el30cpn-gif" src="{{ asset('images/ebay-coupon.gif') }}" alt="Coupon">
                <div class="el30cpn-hero-text">
                    <span class="el30cpn-mkt">
                        <img src="{{ asset('uploads/shopify.png') }}" alt="">
                        PLS
                    </span>
                    <h5 class="modal-title">EL30 Dil % Coupons</h5>
                    <div class="el30cpn-sub">Every SKU gets the Shopify coupon of the slab its sell-through falls in.</div>
                    <span class="el30cpn-formula">PLS Dil % = PLS L30 ÷ INV × 100</span>
                </div>
                <div class="el30cpn-power form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="pls-zero-sold-coupon-switch">
                    <label class="form-check-label" for="pls-zero-sold-coupon-switch"><i class="fas fa-bolt"></i> Save &amp; Autopush <span class="el30cpn-state" id="pls-zero-sold-coupon-switch-state">Off</span></label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="el30cpn-note">
                    <i class="fas fa-lightbulb"></i>
                    <div>INV must be above 0. The <b>0–0</b> slab is PLS L30 = 0. Coupon % of <b>0</b> leaves that slab off. Shopify coupons on this page accept <b>5–80</b>. A Shopify coupon may hold only SKUs whose PLS L30 is <b>0</b>, so a slab above 0 stays off even if a % is typed. One code holds at most 100 SKUs; extra SKUs get SAVE05OFF2, SAVE05OFF3, …</div>
                </div>
                <div class="table-responsive">
                    <table class="el30cpn-table">
                        <thead>
                            <tr>
                                <th>PLS Dil % From</th>
                                <th>PLS Dil % To</th>
                                <th class="text-center">SKUs</th>
                                <th>Coupon %</th>
                                <th>Shopify code</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="pls-zero-sold-coupon-slabs"></tbody>
                    </table>
                </div>
                <button type="button" class="el30cpn-add" id="pls-zero-sold-coupon-add"><i class="fas fa-plus me-1"></i> Add slab</button>
                <div class="el30cpn-scope">
                    <div class="el30cpn-scope-head">
                        <b><i class="fas fa-check-square me-1"></i> Run coupon on</b>
                        <div class="el30cpn-scope-modes">
                            <label><input type="radio" name="pls-zero-sold-coupon-scope-mode" value="all" checked> All SKUs</label>
                            <label><input type="radio" name="pls-zero-sold-coupon-scope-mode" value="selected"> Selected SKUs only</label>
                        </div>
                    </div>
                    <div class="el30cpn-scope-body" id="pls-zero-sold-coupon-scope-body" style="display:none;">
                        <div class="el30cpn-scope-tools">
                            <input type="search" id="pls-zero-sold-coupon-sku-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="el30cpn-mini" id="pls-zero-sold-coupon-sku-all">Select all matching</button>
                            <button type="button" class="el30cpn-mini" id="pls-zero-sold-coupon-sku-none">Clear selection</button>
                        </div>
                        <div class="el30cpn-sku-list" id="pls-zero-sold-coupon-sku-list"></div>
                        <textarea class="el30cpn-paste" id="pls-zero-sold-coupon-sku-paste" placeholder="Or paste SKUs here (comma or one per line)"></textarea>
                        <button type="button" class="el30cpn-mini mt-1" id="pls-zero-sold-coupon-sku-addpaste">Add pasted SKUs</button>
                    </div>
                    <button type="button" class="el30cpn-add mt-2" id="pls-zero-sold-coupon-scope-apply"><i class="fas fa-check me-1"></i> Apply</button>
                </div>
                <div class="el30cpn-auto">
                    <div class="el30cpn-auto-row">
                        <b><i class="fas fa-robot me-1"></i> Coupon Automation</b>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="pls-zero-sold-coupon-auto-switch" aria-label="Coupon Automation">
                        </div>
                        <span class="el30cpn-auto-state" id="pls-zero-sold-coupon-auto-state">Loading…</span>
                        <span class="el30cpn-auto-last" id="pls-zero-sold-coupon-auto-last"></span>
                    </div>
                    <div class="el30cpn-scope-note">Every 10 minutes the server enrols SKUs whose PLS L30 is <b>0</b> and removes SKUs whose PLS L30 is <b>1 or more</b>, even with this page closed. Needs the coupon switch above to be On. While this is On the page no longer enrols coupons itself. Default Off.</div>
                </div>
                <div class="el30cpn-run" id="pls-zero-sold-coupon-run">
                    <div class="el30cpn-run-head" id="pls-zero-sold-coupon-run-toggle">
                        <b><i class="fas fa-ticket-alt me-1"></i> Running coupons</b>
                        <span id="pls-zero-sold-coupon-run-sum">SAVE coupons recorded for PLS</span>
                    </div>
                    <div class="el30cpn-run-body" id="pls-zero-sold-coupon-run-body" style="display:none;">
                        <div id="pls-zero-sold-coupon-run-list"></div>
                    </div>
                </div>
                <div class="el30cpn-status" id="pls-zero-sold-coupon-status"></div>
            </div>
        </div>
    </div>
</div>
@endif

@if($plsCpnPart === 'column')
{
    title: "Coupon",
    field: "zero_sold_coupon_code",
    hozAlign: "center",
    width: 92,
    headerTooltip: "Shopify coupon from the PLS Dil % slab. PLS Dil % = PLS L30 ÷ INV × 100. Only PLS L30 = 0 can go on the coupon. INV = 0 is blank.",
    formatter: function(cell) {
        const data = cell.getRow().getData() || {};
        const code = (typeof window.plsZeroSoldColumnCode === 'function') ? window.plsZeroSoldColumnCode(data) : '';
        if (!code) return '';
        const livePct = parseFloat(data.coupon_pct) || 0;
        const want = parseInt(String(code).replace(/\D/g, ''), 10) || 0;
        const pending = !(livePct > 0 && Math.round(livePct) === want);
        const color = pending ? '#6c757d' : '#0d6efd';
        const title = pending ? ('Sending ' + code + ' to Shopify') : (code + ' is live on Shopify');
        return '<span style="color:' + color + ';font-weight:600;font-size:11px;" title="' + title + '">' + code + '</span>';
    }
},
@endif

@if($plsCpnPart === 'script')
(function() {
    const prefix = 'pls-zero-sold-coupon';
    const url = '/pls-zero-sold-coupon';
    const runningUrl = '/pls-zero-sold-coupon/running';
    const autoUrl = '/shopify-coupons/pls/automation';
    const SLAB_COLORS = ['#ef4444', '#f97316', '#eab308', '#22c55e', '#06b6d4', '#6366f1', '#a855f7', '#ec4899'];
    const state = {
        enabled: false,
        automation: false,
        slabs: [
            { min: 0, max: 0, pct: 5 },
            { min: 0.01, max: 10, pct: 0 },
            { min: 10, max: 25, pct: 0 },
            { min: 25, max: 50, pct: 0 },
            { min: 50, max: 100, pct: 0 },
            { min: 100, max: 9999, pct: 0 }
        ],
        ready: false,
        saving: false,
        scope: 'all',
        selected: [],
        selSet: {},
        draft: {}
    };

    function csrf() {
        const m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    function couponPct(pct) {
        const n = Math.round(Number(pct) || 0);
        return (n >= 5 && n <= 80) ? n : 0;
    }
    function codeFor(pct) {
        const n = couponPct(pct);
        return n >= 5 ? ('SAVE' + String(n).padStart(2, '0') + 'OFF') : '';
    }
    function rowSku(data) {
        return String((data && (data.sku || data['(Child) sku'])) || '').trim();
    }
    function isParent(data) {
        if (!data) return true;
        return rowSku(data).toUpperCase().indexOf('PARENT') !== -1;
    }
    function rowL30(data) {
        if (data && data.coupon_l30 !== null && data.coupon_l30 !== undefined && data.coupon_l30 !== '') {
            return parseFloat(data.coupon_l30);
        }
        return parseFloat(data && data.pls_l30) || 0;
    }
    function rowMetrics(data) {
        const inv = parseFloat(data && data.inventory) || 0;
        const l30 = rowL30(data);
        return { inv: inv, ov: l30, dil: inv > 0 ? (l30 / inv) * 100 : null };
    }
    function contains(dil, ov, slab, prevMax) {
        const min = Number(slab.min) || 0;
        const max = Number(slab.max) || 0;
        if (Math.abs(min) < 0.0000001 && Math.abs(max) < 0.0000001) return Math.abs(ov) < 0.0000001;
        const shares = prevMax !== null && Math.abs(min - prevMax) < 0.0001;
        const loOk = shares ? dil > min : dil >= min;
        return loOk && dil <= max;
    }
    function slabFor(data) {
        if (!data || isParent(data)) return null;
        const metric = rowMetrics(data);
        if (!(metric.inv > 0) || metric.dil === null || !isFinite(metric.ov)) return null;
        let prevMax = null;
        const slabs = state.slabs || [];
        for (let i = 0; i < slabs.length; i++) {
            if (contains(metric.dil, metric.ov, slabs[i], prevMax)) return slabs[i];
            prevMax = Number(slabs[i].max) || 0;
        }
        return null;
    }
    function columnCode(data) {
        if (!state.enabled) return '';
        if (state.scope === 'selected' && !state.selSet[rowSku(data).toUpperCase()]) return '';
        const slab = slabFor(data);
        // Shopify coupons may hold only L30 = 0.
        if (!slab || Math.abs(rowL30(data)) > 0.0000001) return '';
        return slab ? codeFor(slab.pct) : '';
    }
    window.plsZeroSoldColumnCode = columnCode;

    function rows() {
        const table = window.table;
        if (table && typeof table.getData === 'function') return table.getData() || [];
        return [];
    }
    function setStatus(text) {
        const el = document.getElementById(prefix + '-status');
        if (el) el.textContent = text || '';
    }
    function paintButton() {
        const btn = document.getElementById(prefix + '-btn');
        if (!btn) return;
        btn.classList.toggle('btn-primary', !!state.enabled);
        btn.classList.toggle('btn-outline-secondary', !state.enabled);
        btn.innerHTML = '<i class="fas fa-ticket-alt"></i> EL30 CPN ' + (state.enabled ? 'On' : 'Off');
        const sw = document.getElementById(prefix + '-switch');
        const st = document.getElementById(prefix + '-switch-state');
        if (sw) sw.checked = !!state.enabled;
        if (st) {
            st.textContent = state.enabled ? 'On' : 'Off';
            st.classList.toggle('is-on', !!state.enabled);
        }
    }
    function slabCount(slab, idx) {
        let n = 0;
        rows().forEach(function(data) {
            if (!data || isParent(data)) return;
            const metric = rowMetrics(data);
            if (!(metric.inv > 0) || metric.dil === null) return;
            const prevMax = idx > 0 ? Number(state.slabs[idx - 1].max) || 0 : null;
            if (contains(metric.dil, metric.ov, slab, prevMax)) n++;
        });
        return n;
    }
    function renderSlabs() {
        const body = document.getElementById(prefix + '-slabs');
        if (!body) return;
        body.innerHTML = '';
        state.slabs.forEach(function(slab, idx) {
            const pct = couponPct(slab.pct);
            const code = codeFor(slab.pct);
            const tr = document.createElement('tr');
            tr.style.setProperty('--c', SLAB_COLORS[idx % SLAB_COLORS.length]);
            tr.innerHTML =
                '<td><input class="el30cpn-input" data-k="min" data-i="' + idx + '" type="number" step="0.01" value="' + slab.min + '"></td>' +
                '<td><input class="el30cpn-input" data-k="max" data-i="' + idx + '" type="number" step="0.01" value="' + slab.max + '"></td>' +
                '<td class="text-center"><span class="el30cpn-count">' + slabCount(slab, idx) + '</span></td>' +
                '<td><span class="el30cpn-pct"><input data-k="pct" data-i="' + idx + '" type="number" min="0" max="80" value="' + (Number(slab.pct) || 0) + '"><span>%</span></span></td>' +
                '<td><span class="el30cpn-code' + (pct ? ' is-on' : '') + '">' + (code || '—') + '</span></td>' +
                '<td><button type="button" class="el30cpn-del" data-del="' + idx + '">×</button></td>';
            body.appendChild(tr);
        });
    }
    function readSlabsFromDom() {
        document.querySelectorAll('#' + prefix + '-slabs [data-k]').forEach(function(inp) {
            const i = parseInt(inp.getAttribute('data-i'), 10);
            const k = inp.getAttribute('data-k');
            if (!state.slabs[i]) return;
            state.slabs[i][k] = k === 'pct' ? (parseInt(inp.value, 10) || 0) : (parseFloat(inp.value) || 0);
        });
    }
    function selectedMode() {
        const picked = document.querySelector('input[name="' + prefix + '-scope-mode"]:checked');
        return picked ? picked.value : 'all';
    }
    function renderSkuList() {
        const box = document.getElementById(prefix + '-sku-list');
        if (!box) return;
        const q = String((document.getElementById(prefix + '-sku-search') || {}).value || '').trim().toUpperCase();
        box.innerHTML = '';
        rows().forEach(function(data) {
            if (!data || isParent(data)) return;
            const sku = rowSku(data);
            if (!sku) return;
            if (q && sku.toUpperCase().indexOf(q) === -1) return;
            const id = prefix + '-sku-' + sku.replace(/[^A-Za-z0-9]+/g, '_');
            const lab = document.createElement('label');
            lab.innerHTML = '<input type="checkbox" data-sku="' + sku.replace(/"/g, '') + '"' + (state.draft[sku.toUpperCase()] ? ' checked' : '') + '> ' + sku;
            box.appendChild(lab);
        });
    }
    function applySetting(data) {
        state.enabled = !!data.enabled;
        state.automation = !!data.automation;
        if (Array.isArray(data.slabs) && data.slabs.length) state.slabs = data.slabs;
        state.scope = data.scope === 'selected' ? 'selected' : 'all';
        state.selected = Array.isArray(data.selected_skus) ? data.selected_skus : [];
        state.selSet = {};
        state.selected.forEach(function(s) { state.selSet[String(s).toUpperCase()] = true; });
        state.draft = Object.assign({}, state.selSet);
        state.ready = true;
        paintButton();
        renderSlabs();
        const all = document.querySelector('input[name="' + prefix + '-scope-mode"][value="all"]');
        const sel = document.querySelector('input[name="' + prefix + '-scope-mode"][value="selected"]');
        if (all && sel) {
            all.checked = state.scope !== 'selected';
            sel.checked = state.scope === 'selected';
        }
        const body = document.getElementById(prefix + '-scope-body');
        if (body) body.style.display = state.scope === 'selected' ? '' : 'none';
        if (window.table && typeof window.table.redraw === 'function') window.table.redraw(true);
    }
    function load() {
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                applySetting(data || {});
                if (data && data.live_writes === false) setStatus('Live Shopify writes are off: saving checks the coupon and does not create it on Shopify.');
            })
            .catch(function() { setStatus('Could not load the PLS coupon setting.'); });
        loadAuto();
    }
    function save(extra) {
        if (state.saving) return;
        readSlabsFromDom();
        state.saving = true;
        setStatus('Saving…');
        const payload = Object.assign({
            enabled: state.enabled,
            slabs: state.slabs,
            scope: selectedMode(),
            selected_skus: Object.keys(state.draft)
        }, extra || {});
        fetch(url, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify(payload)
        }).then(function(r) { return r.json().then(function(j) { return { ok: r.ok, j: j }; }); })
        .then(function(res) {
            applySetting(res.j || {});
            setStatus((res.j && res.j.message) ? res.j.message : (res.ok ? 'Saved.' : 'Save failed.'));
            loadRunning();
        }).catch(function() { setStatus('Save failed.'); })
        .finally(function() { state.saving = false; });
    }
    function loadAuto() {
        fetch(autoUrl, { headers: { 'Accept': 'application/json' } })
            .then(function(r) { return r.json(); })
            .then(function(s) {
                const on = !!s.automation_enabled;
                state.automation = on;
                const sw = document.getElementById(prefix + '-auto-switch');
                const st = document.getElementById(prefix + '-auto-state');
                const last = document.getElementById(prefix + '-auto-last');
                if (sw) sw.checked = on;
                if (st) {
                    st.textContent = on ? 'On' : 'Off';
                    st.classList.toggle('on', on);
                }
                if (last) last.textContent = s.reconcile_finished_at ? ('Last run ' + s.reconcile_finished_at) : '';
            }).catch(function() {
                const st = document.getElementById(prefix + '-auto-state');
                if (st) st.textContent = 'Unavailable';
            });
    }
    function loadRunning() {
        fetch(runningUrl, { headers: { 'Accept': 'application/json' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                const list = document.getElementById(prefix + '-run-list');
                const sum = document.getElementById(prefix + '-run-sum');
                const camps = (data && data.campaigns) || [];
                if (sum) sum.textContent = camps.length + ' SAVE coupon(s) recorded for PLS';
                if (!list) return;
                if (!camps.length) {
                    list.innerHTML = '<div class="el30cpn-run-msg">No SAVE coupon is recorded for PLS yet.</div>';
                    return;
                }
                list.innerHTML = camps.map(function(c) {
                    const skus = (c.skus || []).map(function(s) { return '<span class="el30cpn-run-sku">' + s + '</span>'; }).join(' ');
                    return '<div class="el30cpn-run-camp"><span class="code">' + c.code + '</span> ' + c.pct + '% · ' + (c.skus || []).length + ' SKU(s)</div><div class="el30cpn-run-list" style="padding:8px;">' + (skus || 'None') + '</div>';
                }).join('');
            }).catch(function() {});
    }

    document.addEventListener('DOMContentLoaded', function() {
        const btn = document.getElementById(prefix + '-btn');
        const modalEl = document.getElementById(prefix + '-modal');
        if (btn && modalEl && window.bootstrap) {
            btn.addEventListener('click', function() {
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                renderSlabs();
                renderSkuList();
                loadRunning();
            });
        }
        const sw = document.getElementById(prefix + '-switch');
        if (sw) sw.addEventListener('change', function() {
            state.enabled = !!sw.checked;
            paintButton();
            save();
        });
        const add = document.getElementById(prefix + '-add');
        if (add) add.addEventListener('click', function() {
            readSlabsFromDom();
            state.slabs.push({ min: 0, max: 0, pct: 0 });
            renderSlabs();
        });
        const slabs = document.getElementById(prefix + '-slabs');
        if (slabs) slabs.addEventListener('click', function(e) {
            const del = e.target.closest('[data-del]');
            if (!del) return;
            readSlabsFromDom();
            state.slabs.splice(parseInt(del.getAttribute('data-del'), 10), 1);
            if (!state.slabs.length) state.slabs = [{ min: 0, max: 0, pct: 5 }];
            renderSlabs();
        });
        document.querySelectorAll('input[name="' + prefix + '-scope-mode"]').forEach(function(r) {
            r.addEventListener('change', function() {
                const body = document.getElementById(prefix + '-scope-body');
                if (body) body.style.display = selectedMode() === 'selected' ? '' : 'none';
                renderSkuList();
            });
        });
        const search = document.getElementById(prefix + '-sku-search');
        if (search) search.addEventListener('input', renderSkuList);
        const skuAll = document.getElementById(prefix + '-sku-all');
        if (skuAll) skuAll.addEventListener('click', function() {
            document.querySelectorAll('#' + prefix + '-sku-list input[data-sku]').forEach(function(cb) {
                state.draft[cb.getAttribute('data-sku').toUpperCase()] = true;
            });
            renderSkuList();
        });
        const skuNone = document.getElementById(prefix + '-sku-none');
        if (skuNone) skuNone.addEventListener('click', function() { state.draft = {}; renderSkuList(); });
        const skuList = document.getElementById(prefix + '-sku-list');
        if (skuList) skuList.addEventListener('change', function(e) {
            const cb = e.target.closest('input[data-sku]');
            if (!cb) return;
            const key = cb.getAttribute('data-sku').toUpperCase();
            if (cb.checked) state.draft[key] = true; else delete state.draft[key];
        });
        const pasteBtn = document.getElementById(prefix + '-sku-addpaste');
        if (pasteBtn) pasteBtn.addEventListener('click', function() {
            const raw = String((document.getElementById(prefix + '-sku-paste') || {}).value || '');
            raw.split(/[\s,;]+/).forEach(function(s) {
                s = s.trim();
                if (s) state.draft[s.toUpperCase()] = true;
            });
            renderSkuList();
        });
        const applyBtn = document.getElementById(prefix + '-scope-apply');
        if (applyBtn) applyBtn.addEventListener('click', function() { save(); });
        const autoSw = document.getElementById(prefix + '-auto-switch');
        if (autoSw) autoSw.addEventListener('change', function() {
            const on = !!autoSw.checked;
            const msg = on
                ? 'Turn Coupon Automation ON for PLS?\n\nEvery 10 minutes the server will enrol SKUs with PLS L30 = 0 and remove SKUs that sold, with this page closed.'
                : 'Turn Coupon Automation OFF for PLS? Coupons already on Shopify stay as they are.';
            if (!confirm(msg)) { autoSw.checked = !on; return; }
            fetch(autoUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ confirm: 1, enabled: on ? 1 : 0 })
            }).then(function(r) { return r.json(); }).then(function() { loadAuto(); }).catch(function() { loadAuto(); });
        });
        const runToggle = document.getElementById(prefix + '-run-toggle');
        if (runToggle) runToggle.addEventListener('click', function() {
            const body = document.getElementById(prefix + '-run-body');
            if (!body) return;
            body.style.display = body.style.display === 'none' ? '' : 'none';
            if (body.style.display !== 'none') loadRunning();
        });
        load();
        const waitTable = setInterval(function() {
            if (window.table && typeof window.table.on === 'function') {
                clearInterval(waitTable);
                window.table.on('dataLoaded', function() { if (state.ready) renderSlabs(); });
            }
        }, 300);
    });
})();
@endif
