@extends('layouts.vertical', ['title' => 'Business 5 Core — Volume Pricing', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #vp-table { min-height: 70vh; }
        .vp-tiers { display: flex; flex-wrap: wrap; gap: 10px; align-items: stretch; }
        .vp-tier { border: 1px solid #e6edf5; border-radius: 12px; padding: 8px 12px; background: #fff; min-width: 150px; }
        .vp-tier label { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 4px; }
        .vp-tier .input-group { width: 120px; }
        .vp-tier .form-control { text-align: center; font-weight: 700; }
        .vp-tier .vp-sub { font-size: 11px; color: #64748b; margin-top: 4px; }
        .vp-toast { position: fixed; right: 16px; bottom: 16px; z-index: 20000; min-width: 260px; }
        #vp-filter-bar { gap: 6px; align-items: center; }
        #vp-filter-bar .form-control, #vp-filter-bar .btn { height: 28px; font-size: 12px; }
        .b5c-cpn-code { display: inline-block; min-width: 92px; padding: 3px 10px; border-radius: 8px; font-weight: 800; font-size: 12px; letter-spacing: .04em; color: #9ca3af; border: 2px dashed #e5e7eb; background: #f9fafb; }
        .b5c-cpn-code.is-on { color: #fff; border-color: #7c3aed; background: #7c3aed; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Business 5 Core Volume Pricing',
        'sub_title' => 'Buy 2, Buy 3, and Buy 4 from the same Weight, Dil, and Std NPFT slabs as eBay 1',
    ])
    <div id="vpPage">
        <div class="card shadow-sm mb-2">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-start justify-content-between" style="gap:12px;">
                    <div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="vp-enabled">
                            <label class="form-check-label small fw-semibold" for="vp-enabled" id="vp-enabled-label">Rules Off</label>
                        </div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="vp-auto">
                            <label class="form-check-label small fw-semibold" for="vp-auto" id="vp-auto-label">Auto push Off</label>
                        </div>
                        <div class="small text-muted">Buy 2 / Buy 3 / Buy 4 = Weight + Dil + Std NPFT. Dil is OV L30 ÷ INV. Std NPFT % is ((Std Prc × 0.70 − ship − LP) ÷ Std Prc) × 100.</div>
                    </div>
                    <div class="d-flex flex-column align-items-end" style="gap:6px;">
                        <div class="d-flex flex-wrap justify-content-end" style="gap:6px;">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="vp-copy-ebay">Copy eBay 1 slabs</button>
                            <button type="button" class="btn btn-sm btn-outline-success" id="vp-save"><i class="fas fa-save me-1"></i> Save</button>
                            <button type="button" class="btn btn-sm btn-success" id="vp-apply" title="Save the slabs and push Buy 2 / Buy 3 / Buy 4 to every Business 5 Core listing"><i class="fas fa-bolt me-1"></i> Save and Apply to Business 5 Core</button>
                        </div>
                        <div class="small" id="vp-run-status"></div>
                    </div>
                </div>
                <div class="row g-2 mt-2">
                    <div class="col-lg-4">
                        <h6 class="mb-1">Weight (lb)</h6>
                        <div class="table-responsive"><table class="table table-sm mb-0" id="vp-weight-table"><thead><tr><th>From</th><th>To</th><th>Buy 2</th><th>Buy 3</th><th>Buy 4</th></tr></thead><tbody></tbody></table></div>
                    </div>
                    <div class="col-lg-4">
                        <h6 class="mb-1">Dil %</h6>
                        <div class="table-responsive"><table class="table table-sm mb-0" id="vp-dil-table"><thead><tr><th>From</th><th>To</th><th>Buy 2</th><th>Buy 3</th><th>Buy 4</th></tr></thead><tbody></tbody></table></div>
                    </div>
                    <div class="col-lg-4">
                        <h6 class="mb-1">Std NPFT %</h6>
                        <div class="table-responsive"><table class="table table-sm mb-0" id="vp-npft-table"><thead><tr><th>From</th><th>To</th><th>Buy 2</th><th>Buy 3</th><th>Buy 4</th></tr></thead><tbody></tbody></table></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-2">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between" style="gap:8px;">
                    <div>
                        <h6 class="mb-1">EL30 Dil % coupon</h6>
                        <div class="small text-muted">Same slabs as eBay 1. Dil % = B2B L30 ÷ INV × 100. Coupon % of 0 leaves that slab off. 5% off uses code SAVE05OFF. Coupon is quantity 1 only and cannot be combined with volume pricing.</div>
                    </div>
                    <div class="d-flex flex-wrap" style="gap:6px;">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="b5c-cpn-btn">EL30 CPN Off</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="b5c-cpn-copy">Copy eBay 1 coupon</button>
                        <button type="button" class="btn btn-sm btn-success" id="b5c-cpn-apply">Save and Apply coupon</button>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center mt-2" style="gap:10px;">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="b5c-cpn-enabled">
                        <label class="form-check-label small fw-semibold" for="b5c-cpn-enabled">Coupon Off</label>
                    </div>
                    <span class="small" id="b5c-cpn-status"></span>
                    <span class="b5c-cpn-code" id="b5c-cpn-live-code">—</span>
                </div>
                <div class="table-responsive mt-2" style="max-width:560px;">
                    <table class="table table-sm mb-0" id="b5c-cpn-slabs"><thead><tr><th>From</th><th>To</th><th>Coupon %</th><th>Code</th></tr></thead><tbody></tbody></table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-2">
            <div class="card-body py-3">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <h6 class="mb-2">SKU wise</h6>
                        <div class="d-flex flex-wrap" style="gap:6px;">
                            <input type="text" id="vp-sku-edit" class="form-control form-control-sm" placeholder="SKU" style="width:160px;">
                            <input type="number" id="vp-sku-p1" class="form-control form-control-sm" placeholder="1 pc price" min="0.01" step="0.01" style="width:110px;">
                            <input type="number" id="vp-sku-p2" class="form-control form-control-sm" placeholder="2 pc price" min="0.01" step="0.01" style="width:110px;">
                            <input type="number" id="vp-sku-p3" class="form-control form-control-sm" placeholder="3 pc price" min="0.01" step="0.01" style="width:110px;">
                            <input type="number" id="vp-sku-p4" class="form-control form-control-sm" placeholder="4 pc price" min="0.01" step="0.01" style="width:110px;">
                            <button type="button" class="btn btn-sm btn-primary" id="vp-sku-save">Save SKU</button>
                        </div>
                        <div class="small text-muted mt-1">Each price is the price for one piece when the buyer takes that quantity. Click a SKU row to fill this form.</div>
                    </div>
                    <div class="col-lg-6">
                        <h6 class="mb-2">Bundle</h6>
                        <div class="d-flex flex-wrap mb-1" style="gap:6px;">
                            <input type="text" id="vp-bundle-name" class="form-control form-control-sm" placeholder="Bundle name" style="width:160px;">
                            <input type="number" id="vp-bundle-p2" class="form-control form-control-sm" placeholder="Buy 2 %" min="0.1" max="80" step="0.1" style="width:90px;">
                            <input type="number" id="vp-bundle-p3" class="form-control form-control-sm" placeholder="Buy 3 %" min="0.1" max="80" step="0.1" style="width:90px;">
                            <input type="number" id="vp-bundle-p4" class="form-control form-control-sm" placeholder="Buy 4 %" min="0.1" max="80" step="0.1" style="width:90px;">
                            <label class="small mb-0"><input type="checkbox" id="vp-bundle-together"> Count together</label>
                            <button type="button" class="btn btn-sm btn-success" id="vp-bundle-save">Save bundle</button>
                        </div>
                        <textarea id="vp-bundle-skus" class="form-control form-control-sm" rows="2" placeholder="SKUs in this bundle, one per line"></textarea>
                        <div class="small text-muted mt-1" id="vp-bundle-status"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div class="d-flex flex-wrap align-items-center mb-2" id="vp-filter-bar">
                    <input type="text" id="vp-parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="width: 170px;">
                    <input type="text" id="vp-sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="width: 170px;">
                    <span class="badge bg-dark" id="vp-rows-badge">Rows: 0</span>
                    <span class="badge bg-danger" id="vp-neg-badge" title="SKUs whose GPFT% turns negative at Buy 4">Loss at Buy 4: 0</span>
                    <span class="small text-muted" id="vp-status">Loading Business 5 Core…</span>
                </div>
                <div id="vp-table"></div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        const VP_DATA_URL = @json(url('/business-5core-volume-pricing/data'));
        const VP_RULE_URL = @json(url('/business-5core-volume-pricing/rule'));
        const VP_COPY_URL = @json(url('/business-5core-volume-pricing/copy-ebay'));
        const VP_SKU_URL = @json(url('/business-5core-volume-pricing/sku'));
        const VP_BUNDLE_URL = @json(url('/business-5core-volume-pricing/bundles'));
        const B5C_CPN_URL = @json(url('/business-5core-zero-sold-coupon'));
        const B5C_CPN_COPY_URL = @json(url('/business-5core-zero-sold-coupon/copy-ebay'));
        const VP_CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        let VP_TAKEHOME = {{ (float) ($b5cTakeHome ?? 0.95) }};
        let VP_RULES = { enabled: true, auto_push: false, weight: [], dil: [], npft: [] };

        let vpTable = null;
        let vpPoll = null;

        function vpToast(kind, text) {
            const el = document.createElement('div');
            el.className = 'alert alert-' + (kind === 'error' ? 'danger' : 'success') + ' vp-toast shadow-sm';
            el.textContent = text;
            document.body.appendChild(el);
            setTimeout(function() { el.remove(); }, 4200);
        }
        function vpNum(v) { const n = Number(v); return isFinite(n) ? n : 0; }
        function vpIsParent(d) {
            if (!d) return false;
            if (d.is_parent_summary) return true;
            return String(d.sku || '').toUpperCase().indexOf('PARENT') === 0;
        }
        function vpMoney(n) {
            const v = vpNum(n);
            return v ? ('$' + v.toFixed(2)) : '';
        }
        function vpPctCell(n) {
            if (n === null || n === undefined || n === '') return '';
            const v = vpNum(n);
            const color = v < 0 ? '#a00211' : (v > 0 ? '#198754' : '#6c757d');
            return '<span style="color:' + color + ';font-weight:600;">' + Math.round(v) + '%</span>';
        }
        function vpTakeHome(d) {
            const raw = Number(d && d.percentage);
            const n = (isFinite(raw) && raw > 0) ? raw : VP_TAKEHOME;
            if (!isFinite(n) || n <= 0) return 0.95;
            return n > 1 ? n / 100 : n;
        }
        function vpRangeHit(value, ranges) {
            const zero = { buy2: 0, buy3: 0, buy4: 0 };
            if (value === null || value === undefined || !isFinite(Number(value)) || !Array.isArray(ranges) || !ranges.length) return zero;
            const n = Number(value);
            let prevMax = null;
            for (let i = 0; i < ranges.length; i++) {
                const range = ranges[i] || {};
                const min = vpNum(range.min);
                const max = vpNum(range.max);
                const shares = prevMax !== null && Math.abs(min - prevMax) < 0.0001;
                const loOk = shares ? n > min : n >= min;
                if ((Math.abs(min) < 0.0000001 && Math.abs(max) < 0.0000001) ? Math.abs(n) < 0.0000001 : (loOk && n <= max)) {
                    return { buy2: vpNum(range.buy2), buy3: vpNum(range.buy3), buy4: vpNum(range.buy4) };
                }
                prevMax = max;
            }
            const last = ranges[ranges.length - 1] || {};
            return n > vpNum(last.max) ? { buy2: vpNum(last.buy2), buy3: vpNum(last.buy3), buy4: vpNum(last.buy4) } : zero;
        }
        function vpDiscountsFor(d) {
            if (d && (d.buy2 !== undefined || d.buy3 !== undefined || d.buy4 !== undefined) && !document.getElementById('vp-weight-table').dataset.dirty) {
                return { buy2: vpNum(d.buy2), buy3: vpNum(d.buy3), buy4: vpNum(d.buy4) };
            }
            const weight = vpRangeHit(d && d.wt_act, VP_RULES.weight);
            const dil = vpRangeHit(d && d.dil, VP_RULES.dil);
            const npft = vpRangeHit(d && d.npft, VP_RULES.npft);
            return {
                buy2: Math.round((weight.buy2 + dil.buy2 + npft.buy2) * 10) / 10,
                buy3: Math.round((weight.buy3 + dil.buy3 + npft.buy3) * 10) / 10,
                buy4: Math.round((weight.buy4 + dil.buy4 + npft.buy4) * 10) / 10
            };
        }
        function vpDiscountFor(d, qty) {
            const v = vpDiscountsFor(d);
            return qty === 2 ? v.buy2 : (qty === 3 ? v.buy3 : v.buy4);
        }
        function vpQty(d, qty) {
            if (!d || vpIsParent(d)) return null;
            const price = vpNum(d.price);
            if (!(price > 0)) return null;
            const disc = Math.min(100, Math.max(0, vpDiscountFor(d, qty)));
            const unit = Math.round(price * (1 - disc / 100) * 100) / 100;
            if (!(unit > 0)) return null;
            const lp = vpNum(d.lp);
            const gpft = ((unit * vpTakeHome(d) - (lp > 0 ? lp : 0)) / unit) * 100;
            return {
                gpft: Math.round(gpft * 100) / 100,
                unit: unit,
                tip: qty + ' pcs at $' + unit.toFixed(2) + ' (' + disc + '% off $' + price.toFixed(2) + '). LP $' + (lp > 0 ? lp : 0).toFixed(2) + '. GPFT% = ((price × take-home − LP) ÷ price) × 100.'
            };
        }
        function vpPriceCell(cell, qty) {
            const d = cell.getRow().getData();
            if (vpIsParent(d)) return '';
            const hit = vpQty(d, qty);
            if (!hit) return '<span style="color:#adb5bd;">—</span>';
            return '<span style="font-weight:600;">$' + hit.unit.toFixed(2) + '</span>';
        }
        function vpGpftCell(cell, qty) {
            const d = cell.getRow().getData();
            if (vpIsParent(d)) return '';
            const hit = vpQty(d, qty);
            if (!hit) return '<span style="color:#adb5bd;">—</span>';
            return '<span title="' + String(hit.tip).replace(/"/g, '&quot;') + '">' + vpPctCell(hit.gpft) + '</span>';
        }
        function vpGpftSort(qty) {
            return function(a, b, aRow, bRow) {
                const l = vpQty(aRow.getData(), qty);
                const r = vpQty(bRow.getData(), qty);
                return ((l && l.gpft) || 0) - ((r && r.gpft) || 0);
            };
        }
        function vpRefreshGrid() {
            if (!vpTable) return;
            try { vpTable.redraw(true); } catch (e) { /* table not ready */ }
            vpCountLosses();
        }
        function vpCountLosses() {
            if (!vpTable) return;
            let n = 0;
            (vpTable.getData() || []).forEach(function(d) {
                const hit = vpQty(d, 4);
                if (hit && hit.gpft < 0) n++;
            });
            document.getElementById('vp-neg-badge').textContent = 'Loss at Buy 4: ' + n;
        }
        function vpApplyFilters() {
            if (!vpTable) return;
            const parent = document.getElementById('vp-parent-search').value.trim().toLowerCase();
            const sku = document.getElementById('vp-sku-search').value.trim().toLowerCase();
            const filters = [];
            if (parent) filters.push({ field: 'Parent', type: 'like', value: parent });
            if (sku) filters.push({ field: 'sku', type: 'like', value: sku });
            vpTable.setFilter(filters);
        }
        function vpHeaders() {
            return { 'X-CSRF-TOKEN': VP_CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' };
        }
        function vpPaintRun(last) {
            const el = document.getElementById('vp-run-status');
            if (!last || !last.status) { el.textContent = ''; return; }
            const color = last.status === 'running' ? '#0d6efd' : (last.status === 'failed' ? '#dc3545' : '#198754');
            el.style.color = color;
            el.textContent = (last.status === 'running' ? 'Applying to Business 5 Core… ' : 'Last apply: ') + (last.message || '') + (last.at ? ' (' + last.at + ')' : '');
        }
        function vpFillSlabTable(id, rows) {
            const body = document.querySelector('#' + id + ' tbody');
            body.innerHTML = '';
            (rows || []).forEach(function(row, idx) {
                const tr = document.createElement('tr');
                ['min', 'max', 'buy2', 'buy3', 'buy4'].forEach(function(field) {
                    const td = document.createElement('td');
                    const input = document.createElement('input');
                    input.type = 'number';
                    input.step = field === 'min' || field === 'max' ? '0.01' : '0.1';
                    input.className = 'form-control form-control-sm vp-slab';
                    input.dataset.table = id;
                    input.dataset.idx = String(idx);
                    input.dataset.field = field;
                    input.value = row[field];
                    td.appendChild(input);
                    tr.appendChild(td);
                });
                body.appendChild(tr);
            });
        }
        function vpReadSlabs(id) {
            const rows = [];
            document.querySelectorAll('#' + id + ' tbody tr').forEach(function(tr) {
                const row = {};
                tr.querySelectorAll('input').forEach(function(input) { row[input.dataset.field] = vpNum(input.value); });
                rows.push(row);
            });
            return rows;
        }
        function vpCollectRules() {
            return {
                enabled: document.getElementById('vp-enabled').checked,
                auto_push: document.getElementById('vp-auto').checked,
                weight: vpReadSlabs('vp-weight-table'),
                dil: vpReadSlabs('vp-dil-table'),
                npft: vpReadSlabs('vp-npft-table')
            };
        }
        function vpPaintRules(rules) {
            VP_RULES = rules || VP_RULES;
            document.getElementById('vp-enabled').checked = !!VP_RULES.enabled;
            document.getElementById('vp-auto').checked = !!VP_RULES.auto_push;
            document.getElementById('vp-enabled-label').textContent = VP_RULES.enabled ? 'Rules On' : 'Rules Off';
            document.getElementById('vp-auto-label').textContent = VP_RULES.auto_push ? 'Auto push On' : 'Auto push Off';
            vpFillSlabTable('vp-weight-table', VP_RULES.weight);
            vpFillSlabTable('vp-dil-table', VP_RULES.dil);
            vpFillSlabTable('vp-npft-table', VP_RULES.npft);
            document.getElementById('vp-weight-table').dataset.dirty = '';
        }
        function vpPaintState(res) {
            if (res.rules) vpPaintRules(res.rules);
            vpPaintRun(res.last_run);
            vpRefreshGrid();
            clearTimeout(vpPoll);
            if (res.last_run && res.last_run.status === 'running') {
                vpPoll = setTimeout(vpLoadRule, 8000);
            }
        }
        function vpLoadRule() {
            return fetch(VP_RULE_URL, { headers: { 'Accept': 'application/json' } })
                .then(function(r) { return r.json(); })
                .then(vpPaintState)
                .catch(function() { document.getElementById('vp-status').textContent = 'Could not load the saved discounts'; });
        }
        function vpSave(apply) {
            const buttons = document.querySelectorAll('#vp-save, #vp-apply');
            buttons.forEach(function(b) { b.disabled = true; });
            fetch(VP_RULE_URL, {
                method: 'POST',
                headers: vpHeaders(),
                body: JSON.stringify({ rules: vpCollectRules(), apply: apply })
            }).then(function(r) { return r.json().then(function(j) { return { ok: r.ok, j: j }; }); })
                .then(function(res) {
                    if (!res.ok) { vpToast('error', (res.j && (res.j.error || res.j.message)) || 'Could not save'); return; }
                    vpPaintState(res.j);
                    if (!apply) { vpToast('ok', 'Volume Pricing saved'); return; }
                    if (res.j.applying) vpToast('ok', 'Saved. Applying Volume Pricing to Business 5 Core in the background.');
                    else vpToast('error', 'Saved, but the push to Business 5 Core could not start. Run: php artisan business5core:volume-pricing-apply');
                })
                .catch(function() { vpToast('error', 'Could not save Volume Pricing'); })
                .finally(function() { buttons.forEach(function(b) { b.disabled = false; }); });
        }
        document.getElementById('vp-save').addEventListener('click', function() { vpSave(false); });
        document.getElementById('vp-apply').addEventListener('click', function() {
            if (!window.confirm('Push eBay-style Buy 2 / Buy 3 / Buy 4 from Weight + Dil + Std NPFT to every Business 5 Core listing?')) return;
            vpSave(true);
        });
        document.getElementById('vp-copy-ebay').addEventListener('click', function() {
            fetch(VP_COPY_URL, { method: 'POST', headers: vpHeaders(), body: '{}' })
                .then(function(r) { return r.json(); })
                .then(function(j) { vpPaintState(j); vpToast('ok', j.message || 'Copied eBay 1 slabs'); vpLoadRows(); })
                .catch(function() { vpToast('error', 'Could not copy eBay 1 slabs'); });
        });
        document.getElementById('vp-enabled').addEventListener('change', function() {
            document.getElementById('vp-enabled-label').textContent = this.checked ? 'Rules On' : 'Rules Off';
        });
        document.getElementById('vp-auto').addEventListener('change', function() {
            document.getElementById('vp-auto-label').textContent = this.checked ? 'Auto push On' : 'Auto push Off';
        });
        document.getElementById('vpPage').addEventListener('input', function(e) {
            if (!e.target.classList.contains('vp-slab')) return;
            VP_RULES = vpCollectRules();
            document.getElementById('vp-weight-table').dataset.dirty = '1';
            vpRefreshGrid();
        });
        document.getElementById('vp-parent-search').addEventListener('input', vpApplyFilters);
        document.getElementById('vp-sku-search').addEventListener('input', vpApplyFilters);

        function vpParseJson(text) {
            const raw = String(text == null ? '' : text).replace(/^\uFEFF/, '');
            try { return JSON.parse(raw); } catch (e) {
                const m = String((e && e.message) || '').match(/position\s+(\d+)/i);
                if (m && Number(m[1]) > 0) {
                    try { return JSON.parse(raw.slice(0, Number(m[1]))); } catch (e2) { /* keep the original error */ }
                }
                throw e;
            }
        }
        function vpLoadRows() {
            const status = document.getElementById('vp-status');
            status.textContent = 'Loading Business 5 Core…';
            return fetch(VP_DATA_URL, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function(res) {
                return res.text().then(function(text) {
                    if (!res.ok) {
                        let message = 'Business 5 Core data failed (' + res.status + ')';
                        try { const body = vpParseJson(text); if (body && body.error) message = String(body.error); } catch (e) { /* keep the status code */ }
                        throw new Error(message);
                    }
                    const payload = vpParseJson(text);
                    const rows = Array.isArray(payload) ? payload : ((payload && Array.isArray(payload.data)) ? payload.data : []);
                    return vpTable.setData(rows).then(function() {
                        status.textContent = rows.length + ' rows from Business 5 Core';
                        document.getElementById('vp-rows-badge').textContent = 'Rows: ' + rows.length;
                        vpCountLosses();
                    });
                });
            }).catch(function(err) {
                status.textContent = (err && err.message) ? err.message : 'Could not load Business 5 Core data';
                vpToast('error', status.textContent);
            });
        }

        vpTable = new Tabulator('#vp-table', {
            data: [],
            layout: 'fitDataStretch',
            height: 'calc(100vh - 330px)',
            placeholder: 'Loading Business 5 Core rows…',
            pagination: true,
            paginationMode: 'local',
            paginationSize: 100,
            paginationCounter: 'rows',
            columnDefaults: { headerSort: true, resizable: true, vertAlign: 'middle' },
            columns: [
                { title: 'Parent', field: 'Parent', frozen: true, width: 120, headerFilter: 'input', cssClass: 'text-primary' },
                { title: 'Image', field: 'image_path', width: 56, headerSort: false, frozen: true,
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (!value) return '';
                        return '<img src="' + String(value).replace(/"/g, '&quot;') + '" alt="" style="width:28px;height:28px;object-fit:cover;">';
                    } },
                { title: 'SKU', field: 'sku', width: 180, frozen: true, cssClass: 'fw-bold text-primary', headerFilter: 'input' },
                { title: 'Link', field: 'product_url', hozAlign: 'center', width: 56, headerSort: false,
                    formatter: function(cell) {
                        const url = String(cell.getValue() || '').trim();
                        if (!url) return '';
                        return '<a href="' + url.replace(/"/g, '&quot;') + '" target="_blank" rel="noopener" title="Open on Business 5 Core"><i class="fas fa-external-link-alt"></i></a>';
                    } },
                { title: 'INV', field: 'INV', hozAlign: 'center', width: 60, sorter: 'number',
                    formatter: function(cell) { return Math.round(vpNum(cell.getValue())); } },
                { title: 'OV L30', field: 'L30', hozAlign: 'center', width: 70, sorter: 'number',
                    formatter: function(cell) { return Math.round(vpNum(cell.getValue())); } },
                { title: 'Coupon', field: 'coupon_code', hozAlign: 'center', width: 100, headerFilter: 'input',
                    headerTooltip: 'Business 5 Core coupon code from the Dil % slab. 5% off is SAVE05OFF.',
                    formatter: function(cell) {
                        const code = String(cell.getValue() || '').trim();
                        if (!code) return '';
                        return '<span style="color:#0d6efd;font-weight:600;font-size:11px;" title="' + code + ' is the 5% off coupon code">' + code + '</span>';
                    } },
                { title: 'B2B L30', field: 'B2B L30', hozAlign: 'center', width: 70, sorter: 'number',
                    formatter: function(cell) { return Math.round(vpNum(cell.getValue())); } },
                { title: 'Wt', field: 'wt_act', hozAlign: 'center', width: 60, sorter: 'number' },
                { title: 'Dil%', field: 'dil', hozAlign: 'center', width: 64, sorter: 'number' },
                { title: 'NPFT%', field: 'npft', hozAlign: 'center', width: 70, sorter: 'number' },
                { title: 'Buy 2%', field: 'buy2', hozAlign: 'center', width: 68, sorter: 'number' },
                { title: 'Buy 3%', field: 'buy3', hozAlign: 'center', width: 68, sorter: 'number' },
                { title: 'Buy 4%', field: 'buy4', hozAlign: 'center', width: 68, sorter: 'number' },
                { title: 'Price', field: 'price', hozAlign: 'center', width: 80, sorter: 'number',
                    formatter: function(cell) { return vpMoney(cell.getValue()); } },
                { title: 'GPFT%', field: 'GPFT%', hozAlign: 'center', width: 70, sorter: 'number',
                    headerTooltip: 'Current GPFT% for one piece, before any volume discount.',
                    formatter: function(cell) { return vpPctCell(cell.getValue()); } },
                { title: 'Buy 2 Prc', field: 'p2', hozAlign: 'center', width: 84, headerSort: false,
                    headerTooltip: 'Price per piece after the Buy 2 discount.',
                    formatter: function(cell) { return vpPriceCell(cell, 2); } },
                { title: 'GPFT%2', field: 'n2', hozAlign: 'center', width: 76, sorter: vpGpftSort(2),
                    headerTooltip: 'GPFT% when 2 pieces sell at the Buy 2 discount.',
                    formatter: function(cell) { return vpGpftCell(cell, 2); } },
                { title: 'Buy 3 Prc', field: 'p3', hozAlign: 'center', width: 84, headerSort: false,
                    headerTooltip: 'Price per piece after the Buy 3 discount.',
                    formatter: function(cell) { return vpPriceCell(cell, 3); } },
                { title: 'GPFT%3', field: 'n3', hozAlign: 'center', width: 76, sorter: vpGpftSort(3),
                    headerTooltip: 'GPFT% when 3 pieces sell at the Buy 3 discount.',
                    formatter: function(cell) { return vpGpftCell(cell, 3); } },
                { title: 'Buy 4 Prc', field: 'p4', hozAlign: 'center', width: 84, headerSort: false,
                    headerTooltip: 'Price per piece after the Buy 4 discount.',
                    formatter: function(cell) { return vpPriceCell(cell, 4); } },
                { title: 'GPFT%4', field: 'n4', hozAlign: 'center', width: 76, sorter: vpGpftSort(4),
                    headerTooltip: 'GPFT% when 4 pieces sell at the Buy 4 discount.',
                    formatter: function(cell) { return vpGpftCell(cell, 4); } }
            ]
        });
        vpTable.on('dataProcessed', function() {
            document.getElementById('vp-rows-badge').textContent = 'Rows: ' + vpTable.getDataCount('active');
        });

        function vpFillSku(row) {
            if (!row || vpIsParent(row)) return;
            document.getElementById('vp-sku-edit').value = row.sku || '';
            document.getElementById('vp-sku-p1').value = row.price || '';
            const two = vpQty(row, 2);
            const three = vpQty(row, 3);
            const four = vpQty(row, 4);
            document.getElementById('vp-sku-p2').value = two ? two.unit : '';
            document.getElementById('vp-sku-p3').value = three ? three.unit : '';
            document.getElementById('vp-sku-p4').value = four ? four.unit : '';
        }
        document.getElementById('vp-sku-save').addEventListener('click', function() {
            const sku = document.getElementById('vp-sku-edit').value.trim();
            const tiers = [1, 2, 3, 4].map(function(qty) {
                return { qty: qty, price: vpNum(document.getElementById('vp-sku-p' + qty).value) };
            }).filter(function(tier) { return tier.price > 0; });
            fetch(VP_SKU_URL, {
                method: 'POST',
                headers: vpHeaders(),
                body: JSON.stringify({ sku: sku, volume_pricing: tiers })
            }).then(function(r) { return r.json().then(function(j) { return { ok: r.ok, j: j }; }); })
                .then(function(res) {
                    if (!res.ok) { vpToast('error', (res.j && res.j.message) || 'Could not save SKU pricing'); return; }
                    vpToast('ok', 'Saved volume pricing for ' + sku);
                })
                .catch(function() { vpToast('error', 'Could not save SKU pricing'); });
        });
        document.getElementById('vp-bundle-save').addEventListener('click', function() {
            const skus = document.getElementById('vp-bundle-skus').value.split(/\s+/).map(function(sku) { return sku.trim(); }).filter(Boolean);
            const tiers = [2, 3, 4].map(function(qty) {
                return { qty: qty, price_type: 'percent', value: vpNum(document.getElementById('vp-bundle-p' + qty).value) };
            }).filter(function(tier) { return tier.value > 0; });
            fetch(VP_BUNDLE_URL, {
                method: 'POST',
                headers: vpHeaders(),
                body: JSON.stringify({
                    name: document.getElementById('vp-bundle-name').value.trim(),
                    skus: skus,
                    tiers: tiers,
                    count_together: document.getElementById('vp-bundle-together').checked,
                    is_active: true,
                    apply: true
                })
            }).then(function(r) { return r.json().then(function(j) { return { ok: r.ok, j: j }; }); })
                .then(function(res) {
                    if (!res.ok) { vpToast('error', (res.j && res.j.message) || 'Could not save bundle'); return; }
                    document.getElementById('vp-bundle-status').textContent = 'Saved ' + ((res.j.data && res.j.data.name) || 'bundle');
                    vpToast('ok', 'Bundle saved on Business 5 Core');
                })
                .catch(function() { vpToast('error', 'Could not save bundle'); });
        });
        vpTable.on('rowClick', function(e, row) { vpFillSku(row.getData()); });

        function b5cCpnCode(pct) {
            const n = Math.round(Number(pct) || 0);
            return (n >= 5 && n <= 80) ? ('SAVE' + String(n).padStart(2, '0') + 'OFF') : '';
        }
        function b5cCpnPaint(cfg) {
            const on = !!(cfg && cfg.enabled);
            document.getElementById('b5c-cpn-enabled').checked = on;
            document.querySelector('label[for="b5c-cpn-enabled"]').textContent = on ? 'Coupon On' : 'Coupon Off';
            document.getElementById('b5c-cpn-btn').textContent = on ? ('EL30 CPN ' + (cfg.pct || 5) + '%') : 'EL30 CPN Off';
            document.getElementById('b5c-cpn-btn').classList.toggle('btn-primary', on);
            const live = on ? (cfg.coupon_code || b5cCpnCode(cfg.pct || 5) || '') : '';
            const liveEl = document.getElementById('b5c-cpn-live-code');
            liveEl.textContent = live || '—';
            liveEl.classList.toggle('is-on', !!live);
            liveEl.title = live ? (live + ' is the ' + (cfg.pct || 5) + '% off coupon code') : 'Coupon code is off';
            const body = document.querySelector('#b5c-cpn-slabs tbody');
            body.innerHTML = '';
            ((cfg && cfg.slabs) || []).forEach(function(row, idx) {
                const tr = document.createElement('tr');
                ['min', 'max', 'pct'].forEach(function(field) {
                    const td = document.createElement('td');
                    const input = document.createElement('input');
                    input.type = 'number';
                    input.step = field === 'pct' ? '1' : '0.01';
                    input.className = 'form-control form-control-sm b5c-cpn-slab';
                    input.dataset.idx = String(idx);
                    input.dataset.field = field;
                    input.value = row[field];
                    input.addEventListener('input', b5cCpnPaintCodes);
                    td.appendChild(input);
                    tr.appendChild(td);
                });
                const codeTd = document.createElement('td');
                const code = document.createElement('span');
                code.className = 'b5c-cpn-code b5c-cpn-slab-code';
                codeTd.appendChild(code);
                tr.appendChild(codeTd);
                body.appendChild(tr);
            });
            b5cCpnPaintCodes();
        }
        function b5cCpnPaintCodes() {
            document.querySelectorAll('#b5c-cpn-slabs tbody tr').forEach(function(tr) {
                const pctInput = tr.querySelector('input[data-field="pct"]');
                const codeEl = tr.querySelector('.b5c-cpn-slab-code');
                const code = b5cCpnCode(pctInput ? pctInput.value : 0);
                codeEl.textContent = code || '—';
                codeEl.classList.toggle('is-on', !!code);
            });
        }
        function b5cCpnSlabs() {
            const rows = [];
            document.querySelectorAll('#b5c-cpn-slabs tbody tr').forEach(function(tr) {
                const row = {};
                tr.querySelectorAll('input').forEach(function(input) { row[input.dataset.field] = vpNum(input.value); });
                rows.push(row);
            });
            return rows;
        }
        function b5cCpnLoad() {
            return fetch(B5C_CPN_URL, { headers: { 'Accept': 'application/json' } })
                .then(function(r) { return r.json(); })
                .then(b5cCpnPaint)
                .catch(function() { document.getElementById('b5c-cpn-status').textContent = 'Could not load the coupon setting'; });
        }
        function b5cCpnSave(copyEbay) {
            const url = copyEbay ? B5C_CPN_COPY_URL : B5C_CPN_URL;
            const body = copyEbay ? {} : { enabled: document.getElementById('b5c-cpn-enabled').checked, slabs: b5cCpnSlabs(), scope: 'all' };
            document.getElementById('b5c-cpn-status').textContent = 'Applying coupon…';
            return fetch(url, { method: 'POST', headers: vpHeaders(), body: JSON.stringify(body) })
                .then(function(r) { return r.json().then(function(j) { return { ok: r.ok, j: j }; }); })
                .then(function(res) {
                    b5cCpnPaint(res.j);
                    document.getElementById('b5c-cpn-status').textContent = res.j.message || '';
                    vpToast(res.ok ? 'ok' : 'error', res.j.message || (res.ok ? 'Coupon saved' : 'Could not apply coupon'));
                })
                .catch(function() { vpToast('error', 'Could not apply coupon'); });
        }
        document.getElementById('b5c-cpn-apply').addEventListener('click', function() { b5cCpnSave(false); });
        document.getElementById('b5c-cpn-copy').addEventListener('click', function() { b5cCpnSave(true); });
        document.getElementById('b5c-cpn-btn').addEventListener('click', function() {
            document.getElementById('b5c-cpn-enabled').focus();
        });

        vpLoadRule();
        vpLoadRows();
        b5cCpnLoad();
    </script>
@endsection
