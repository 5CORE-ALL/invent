@extends('layouts.vertical', ['title' => 'eBay 1 — Bundle Discount', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #bd-table { min-height: 70vh; }
        .bd-tiers { display: flex; flex-wrap: wrap; gap: 10px; align-items: stretch; }
        .bd-tier { border: 1px solid #e6edf5; border-radius: 12px; padding: 8px 12px; background: #fff; min-width: 150px; }
        .bd-tier label { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 4px; }
        .bd-tier .input-group { width: 120px; }
        .bd-tier .form-control { text-align: center; font-weight: 700; }
        .bd-tier .bd-sub { font-size: 11px; color: #64748b; margin-top: 4px; }
        .bd-toast { position: fixed; right: 16px; bottom: 16px; z-index: 20000; min-width: 260px; }
        #bd-filter-bar { gap: 6px; align-items: center; }
        #bd-filter-bar .form-control, #bd-filter-bar .btn { height: 28px; font-size: 12px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'eBay 1 Bundle Discount',
        'sub_title' => 'Extra discount when a buyer takes 2, 3, or 4 items from the store — same % on every SKU',
    ])
    <div id="bdPage">
        <div class="card shadow-sm mb-2">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-start justify-content-between" style="gap:12px;">
                    <div class="bd-tiers">
                        <div class="bd-tier">
                            <label for="bd-buy2">Buy 2 items</label>
                            <div class="input-group input-group-sm">
                                <input type="number" id="bd-buy2" class="form-control bd-input" min="0" max="80" step="0.1" value="3">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="bd-sub">extra off the order</div>
                        </div>
                        <div class="bd-tier">
                            <label for="bd-buy3">Buy 3 items</label>
                            <div class="input-group input-group-sm">
                                <input type="number" id="bd-buy3" class="form-control bd-input" min="0" max="80" step="0.1" value="6">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="bd-sub">extra off the order</div>
                        </div>
                        <div class="bd-tier">
                            <label for="bd-buy4">Buy 4 items</label>
                            <div class="input-group input-group-sm">
                                <input type="number" id="bd-buy4" class="form-control bd-input" min="0" max="80" step="0.1" value="10">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="bd-sub">extra off the order</div>
                        </div>
                    </div>
                    <div class="d-flex flex-column align-items-end" style="gap:6px;">
                        <div class="d-flex" style="gap:6px;">
                            <button type="button" class="btn btn-sm btn-light border" id="bd-reset">Reset to 3 / 6 / 10</button>
                            <button type="button" class="btn btn-sm btn-outline-success" id="bd-save"><i class="fas fa-save me-1"></i> Save</button>
                            <button type="button" class="btn btn-sm btn-success" id="bd-apply" title="Save the discounts and push them to every eBay 1 listing"><i class="fas fa-bolt me-1"></i> Save and Apply to eBay 1</button>
                        </div>
                        <div class="small" id="bd-run-status"></div>
                    </div>
                </div>
                <div class="small text-warning-emphasis bg-warning-subtle rounded p-2 mt-2 d-none" id="bd-warning">
                    Volume Pricing (Weight + Dil + Std NPFT) has Rules On and Auto push On. Its next run (05:30 / 21:30 IST) will replace these discounts. Turn it off on the Volume Pricing page to keep the Bundle Discount.
                </div>
                <div class="small text-muted mt-2">
                    eBay puts a listing in only one volume promotion. Applying here moves every eBay 1 listing into the Bundle Discount promotion, replacing any Multi Buy or Volume Pricing discount it had. Buy 2 must be above 0 and each tier higher than the one before.
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div class="d-flex flex-wrap align-items-center mb-2" id="bd-filter-bar">
                    <input type="text" id="bd-parent-search" class="form-control form-control-sm" placeholder="Search Parent..." style="width: 170px;">
                    <input type="text" id="bd-sku-search" class="form-control form-control-sm" placeholder="Search SKU..." style="width: 170px;">
                    <span class="badge bg-dark" id="bd-rows-badge">Rows: 0</span>
                    <span class="badge bg-danger" id="bd-neg-badge" title="SKUs whose NPFT% turns negative at Buy 4">Loss at Buy 4: 0</span>
                    <span class="small text-muted" id="bd-status">Loading eBay 1…</span>
                </div>
                <div id="bd-table"></div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        const BD_DATA_URL = @json(url('/ebay-data-json')) + '?cache=1';
        const BD_RULE_URL = @json(url('/ebay-bundle-discount/rule'));
        const BD_SHIP_URL = @json(url('/ebay-volume-pricing/ship-slabs'));
        const BD_CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const BD_DEFAULTS = { buy2: 3, buy3: 6, buy4: 10 };
        let BD_TAKEHOME = {{ (float) ($ebayTakeHome ?? 1) }};

        let bdTable = null;
        let bdShipBands = [];
        let bdShipState = 'loading';
        let bdPoll = null;

        function bdToast(kind, text) {
            const el = document.createElement('div');
            el.className = 'alert alert-' + (kind === 'error' ? 'danger' : 'success') + ' bd-toast shadow-sm';
            el.textContent = text;
            document.body.appendChild(el);
            setTimeout(function() { el.remove(); }, 4200);
        }
        function bdNum(v) { const n = Number(v); return isFinite(n) ? n : 0; }
        function bdIsParent(d) {
            if (!d) return false;
            if (d.is_parent_summary) return true;
            return String(d['(Child) sku'] || '').toUpperCase().indexOf('PARENT') === 0;
        }
        function bdDil(d) {
            const inv = bdNum(d && d.INV);
            return inv > 0 ? (bdNum(d && d.L30) / inv) * 100 : 0;
        }
        function bdWeight(d) {
            const n = Number(d && d.wt_act);
            return isFinite(n) ? n : null;
        }
        function bdMoney(n) {
            const v = bdNum(n);
            return v ? ('$' + v.toFixed(2)) : '';
        }
        function bdPctCell(n) {
            if (n === null || n === undefined || n === '') return '';
            const v = bdNum(n);
            const color = v < 0 ? '#a00211' : (v > 0 ? '#198754' : '#6c757d');
            return '<span style="color:' + color + ';font-weight:600;">' + Math.round(v) + '%</span>';
        }
        function bdTakeHome(d) {
            const raw = Number(d && d.percentage);
            const n = (isFinite(raw) && raw > 0) ? raw : BD_TAKEHOME;
            if (!isFinite(n) || n <= 0) return 1;
            return n > 1 ? n / 100 : n;
        }

        // ---- the three discounts, read from the boxes ----
        function bdDiscounts() {
            return {
                buy2: bdNum(document.getElementById('bd-buy2').value),
                buy3: bdNum(document.getElementById('bd-buy3').value),
                buy4: bdNum(document.getElementById('bd-buy4').value)
            };
        }
        function bdSetDiscounts(v) {
            document.getElementById('bd-buy2').value = v.buy2;
            document.getElementById('bd-buy3').value = v.buy3;
            document.getElementById('bd-buy4').value = v.buy4;
        }
        function bdDiscountFor(qty) {
            const v = bdDiscounts();
            return qty === 2 ? v.buy2 : (qty === 3 ? v.buy3 : v.buy4);
        }

        // ---- shipping: same weight-slab rule the Volume Pricing page uses ----
        function bdBandAt(lb) {
            if (!bdShipBands.length) return null;
            const w = Number(lb);
            const weight = isFinite(w) && w > 0 ? w : 0;
            for (let i = 0; i < bdShipBands.length; i++) {
                const band = bdShipBands[i];
                if (band.max == null || weight <= Number(band.max) + 1e-9) return band;
            }
            return bdShipBands[bdShipBands.length - 1];
        }
        function bdOrderShip(d, qty) {
            const unitShip = bdNum(d && d.Ship_productmaster);
            const wt = bdWeight(d);
            if (bdShipState === 'loading') return { pending: true };
            if (wt == null || !(wt > 0) || bdShipState !== 'ready') return { ship: unitShip };
            const unitBand = bdBandAt(wt);
            const orderBand = bdBandAt(wt * qty);
            if (!orderBand || (unitBand && unitBand.key === orderBand.key)) return { ship: unitShip };
            if (!(Number(orderBand.rate) > 0)) return { ship: null };
            return { ship: Number(orderBand.rate) };
        }
        // Same SKU twice at the bundle price: ((sales x take-home - ship - LP) / sales) x 100 - Ads%.
        function bdQty(d, qty) {
            if (!d || bdIsParent(d)) return null;
            const price = bdNum(d['eBay Price']);
            if (!(price > 0)) return null;
            const ship = bdOrderShip(d, qty);
            if (ship.pending) return { pending: true };
            if (ship.ship == null) return null;
            const disc = Math.min(100, Math.max(0, bdDiscountFor(qty)));
            const unit = price * (1 - disc / 100);
            if (!(unit > 0)) return null;
            const sales = qty * unit;
            const lp = bdNum(d.LP_productmaster);
            const gpft = ((sales * bdTakeHome(d) - ship.ship - qty * (lp > 0 ? lp : 0)) / sales) * 100;
            const npft = Math.round((gpft - bdNum(d['AD%'])) * 100) / 100;
            return {
                npft: npft,
                unit: unit,
                tip: qty + ' pcs at $' + unit.toFixed(2) + ' (' + disc + '% off $' + price.toFixed(2) + '). Ship $' + ship.ship.toFixed(2)
                    + '. LP $' + (lp > 0 ? lp : 0).toFixed(2) + ' × ' + qty + '. NPFT = ((sales × take-home − ship − LP) ÷ sales) × 100 − Ads%.'
            };
        }
        function bdPriceCell(cell, qty) {
            const d = cell.getRow().getData();
            if (bdIsParent(d)) return '';
            const hit = bdQty(d, qty);
            if (!hit || hit.pending) return '<span style="color:#adb5bd;">—</span>';
            return '<span style="font-weight:600;">$' + hit.unit.toFixed(2) + '</span>';
        }
        function bdNpftCell(cell, qty) {
            const d = cell.getRow().getData();
            if (bdIsParent(d)) return '';
            const hit = bdQty(d, qty);
            if (hit && hit.pending) return '<span style="color:#adb5bd;">…</span>';
            if (!hit) return '<span style="color:#adb5bd;">—</span>';
            return '<span title="' + String(hit.tip).replace(/"/g, '&quot;') + '">' + bdPctCell(hit.npft) + '</span>';
        }
        function bdNpftSort(qty) {
            return function(a, b, aRow, bRow) {
                const l = bdQty(aRow.getData(), qty);
                const r = bdQty(bRow.getData(), qty);
                return ((l && l.npft) || 0) - ((r && r.npft) || 0);
            };
        }

        function bdRefreshGrid() {
            if (!bdTable) return;
            ['p2', 'n2', 'p3', 'n3', 'p4', 'n4'].forEach(function(field) {
                try {
                    const col = bdTable.getColumn(field);
                    if (col) col.getCells().forEach(function(cell) { cell.reformat(); });
                } catch (e) { /* column not ready */ }
            });
            bdCountLosses();
        }
        function bdCountLosses() {
            if (!bdTable) return;
            let n = 0;
            (bdTable.getData() || []).forEach(function(d) {
                const hit = bdQty(d, 4);
                if (hit && !hit.pending && hit.npft < 0) n++;
            });
            document.getElementById('bd-neg-badge').textContent = 'Loss at Buy 4: ' + n;
        }
        function bdApplyFilters() {
            if (!bdTable) return;
            const parent = document.getElementById('bd-parent-search').value.trim().toLowerCase();
            const sku = document.getElementById('bd-sku-search').value.trim().toLowerCase();
            const filters = [];
            if (parent) filters.push({ field: 'Parent', type: 'like', value: parent });
            if (sku) filters.push({ field: '(Child) sku', type: 'like', value: sku });
            bdTable.setFilter(filters);
        }

        // ---- save / apply ----
        function bdHeaders() {
            return { 'X-CSRF-TOKEN': BD_CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' };
        }
        function bdPaintRun(last) {
            const el = document.getElementById('bd-run-status');
            if (!last || !last.status) { el.textContent = ''; return; }
            const color = last.status === 'running' ? '#0d6efd' : (last.status === 'failed' ? '#dc3545' : '#198754');
            el.style.color = color;
            el.textContent = (last.status === 'running' ? 'Applying to eBay… ' : 'Last apply: ') + (last.message || '') + (last.at ? ' (' + last.at + ')' : '');
        }
        function bdPaintState(res) {
            if (res.discounts) bdSetDiscounts(res.discounts);
            document.getElementById('bd-warning').classList.toggle('d-none', !res.volume_pricing_auto);
            bdPaintRun(res.last_run);
            bdRefreshGrid();
            clearTimeout(bdPoll);
            if (res.last_run && res.last_run.status === 'running') {
                bdPoll = setTimeout(bdLoadRule, 8000);
            }
        }
        function bdLoadRule() {
            return fetch(BD_RULE_URL, { headers: { 'Accept': 'application/json' } })
                .then(function(r) { return r.json(); })
                .then(bdPaintState)
                .catch(function() { document.getElementById('bd-status').textContent = 'Could not load the saved discounts'; });
        }
        function bdSave(apply) {
            const buttons = document.querySelectorAll('#bd-save, #bd-apply');
            buttons.forEach(function(b) { b.disabled = true; });
            fetch(BD_RULE_URL, {
                method: 'POST',
                headers: bdHeaders(),
                body: JSON.stringify({ discounts: bdDiscounts(), apply: apply })
            }).then(function(r) { return r.json().then(function(j) { return { ok: r.ok, j: j }; }); })
                .then(function(res) {
                    if (!res.ok) { bdToast('error', (res.j && (res.j.error || res.j.message)) || 'Could not save'); return; }
                    bdPaintState(res.j);
                    if (!apply) { bdToast('ok', 'Bundle Discount saved'); return; }
                    if (res.j.applying) bdToast('ok', 'Saved. Applying the Bundle Discount to eBay 1 in the background.');
                    else bdToast('error', 'Saved, but the push to eBay could not start. Run: php artisan ebay1:bundle-discount-apply');
                })
                .catch(function() { bdToast('error', 'Could not save the Bundle Discount'); })
                .finally(function() { buttons.forEach(function(b) { b.disabled = false; }); });
        }
        document.getElementById('bd-save').addEventListener('click', function() { bdSave(false); });
        document.getElementById('bd-apply').addEventListener('click', function() {
            if (!window.confirm('Push Buy 2 / Buy 3 / Buy 4 = ' + bdDiscounts().buy2 + '% / ' + bdDiscounts().buy3 + '% / ' + bdDiscounts().buy4 + '% to every eBay 1 listing? This replaces any Multi Buy or Volume Pricing discount they have.')) return;
            bdSave(true);
        });
        document.getElementById('bd-reset').addEventListener('click', function() { bdSetDiscounts(BD_DEFAULTS); bdRefreshGrid(); });
        document.querySelectorAll('.bd-input').forEach(function(el) { el.addEventListener('input', bdRefreshGrid); });
        document.getElementById('bd-parent-search').addEventListener('input', bdApplyFilters);
        document.getElementById('bd-sku-search').addEventListener('input', bdApplyFilters);

        fetch(BD_SHIP_URL, { headers: { 'Accept': 'application/json' } })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                bdShipBands = (res && Array.isArray(res.bands)) ? res.bands : [];
                if (res && isFinite(Number(res.take_home)) && Number(res.take_home) > 0) BD_TAKEHOME = Number(res.take_home);
                bdShipState = bdShipBands.length ? 'ready' : 'error';
                bdRefreshGrid();
            })
            .catch(function() { bdShipState = 'error'; bdRefreshGrid(); });

        // ---- data ----
        function bdParseJson(text) {
            const raw = String(text == null ? '' : text).replace(/^\uFEFF/, '');
            try { return JSON.parse(raw); } catch (e) {
                const m = String((e && e.message) || '').match(/position\s+(\d+)/i);
                if (m && Number(m[1]) > 0) {
                    try { return JSON.parse(raw.slice(0, Number(m[1]))); } catch (e2) { /* keep the original error */ }
                }
                throw e;
            }
        }
        function bdLoadRows() {
            const status = document.getElementById('bd-status');
            status.textContent = 'Loading eBay 1…';
            return fetch(BD_DATA_URL, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function(res) {
                return res.text().then(function(text) {
                    if (!res.ok) {
                        let message = 'eBay 1 data failed (' + res.status + ')';
                        try { const body = bdParseJson(text); if (body && body.error) message = String(body.error); } catch (e) { /* keep the status code */ }
                        throw new Error(message);
                    }
                    const payload = bdParseJson(text);
                    const rows = Array.isArray(payload) ? payload : ((payload && Array.isArray(payload.data)) ? payload.data : []);
                    return bdTable.setData(rows).then(function() {
                        status.textContent = rows.length + ' rows from eBay 1';
                        document.getElementById('bd-rows-badge').textContent = 'Rows: ' + rows.length;
                        bdCountLosses();
                    });
                });
            }).catch(function(err) {
                status.textContent = (err && err.message) ? err.message : 'Could not load eBay 1 data';
                bdToast('error', status.textContent);
            });
        }

        bdTable = new Tabulator('#bd-table', {
            data: [],
            layout: 'fitDataStretch',
            height: 'calc(100vh - 330px)',
            placeholder: 'Loading eBay 1 rows… this can take up to a minute on the first open.',
            pagination: true,
            paginationMode: 'local',
            paginationSize: 100,
            paginationCounter: 'rows',
            columnDefaults: { headerSort: true, resizable: true, vertAlign: 'middle' },
            columns: [
                { title: 'Parent', field: 'Parent', frozen: true, width: 120, headerFilter: 'input', cssClass: 'text-primary',
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '');
                        return value.toUpperCase().indexOf('PARENT ') === 0 ? value.replace(/^PARENT\s+/i, '') : value;
                    } },
                { title: 'Image', field: 'image_path', width: 56, headerSort: false, frozen: true,
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (!value) return '';
                        return '<img src="' + String(value).replace(/"/g, '&quot;') + '" alt="" style="width:28px;height:28px;object-fit:cover;">';
                    } },
                { title: 'SKU', field: '(Child) sku', width: 180, frozen: true, cssClass: 'fw-bold text-primary', headerFilter: 'input' },
                { title: 'Link', field: 'eBay_item_id', hozAlign: 'center', width: 56, headerSort: false,
                    formatter: function(cell) {
                        const raw = String(cell.getValue() || '').trim();
                        const m = raw.match(/^v1\|(\d+)/) || raw.match(/^(\d{9,})$/);
                        if (!m) return '';
                        return '<a href="https://www.ebay.com/itm/' + m[1] + '" target="_blank" rel="noopener" title="Open on eBay (' + m[1] + ')"><i class="fas fa-external-link-alt"></i></a>';
                    } },
                { title: 'INV', field: 'INV', hozAlign: 'center', width: 60, sorter: 'number',
                    formatter: function(cell) { return Math.round(bdNum(cell.getValue())); } },
                { title: 'OV L30', field: 'L30', hozAlign: 'center', width: 70, sorter: 'number',
                    formatter: function(cell) { return Math.round(bdNum(cell.getValue())); } },
                { title: 'E L30', field: 'eBay L30', hozAlign: 'center', width: 62, sorter: 'number',
                    formatter: function(cell) { return Math.round(bdNum(cell.getValue())); } },
                { title: 'Price', field: 'eBay Price', hozAlign: 'center', width: 80, sorter: 'number',
                    formatter: function(cell) { return bdMoney(cell.getValue()); } },
                { title: 'NPFT%', field: 'PFT %', hozAlign: 'center', width: 70, sorter: 'number',
                    headerTooltip: 'Current NPFT% for one piece, before any bundle discount.',
                    formatter: function(cell) { return bdPctCell(cell.getValue()); } },
                { title: 'Weight', field: 'wt_act', hozAlign: 'center', width: 70, sorter: 'number',
                    formatter: function(cell) {
                        const n = Number(cell.getValue());
                        return isFinite(n) ? n.toFixed(2) : '<span style="color:#adb5bd;">—</span>';
                    } },
                { title: 'Buy 2 Prc', field: 'p2', hozAlign: 'center', width: 84, headerSort: false,
                    headerTooltip: 'Price per piece after the Buy 2 discount.',
                    formatter: function(cell) { return bdPriceCell(cell, 2); } },
                { title: 'NPFT%2', field: 'n2', hozAlign: 'center', width: 76, sorter: bdNpftSort(2),
                    headerTooltip: 'NPFT% when 2 pieces of this SKU sell at the Buy 2 discount. Ship is one package at the heavier weight slab. LP × 2. Ads% subtracted.',
                    formatter: function(cell) { return bdNpftCell(cell, 2); } },
                { title: 'Buy 3 Prc', field: 'p3', hozAlign: 'center', width: 84, headerSort: false,
                    headerTooltip: 'Price per piece after the Buy 3 discount.',
                    formatter: function(cell) { return bdPriceCell(cell, 3); } },
                { title: 'NPFT%3', field: 'n3', hozAlign: 'center', width: 76, sorter: bdNpftSort(3),
                    headerTooltip: 'NPFT% when 3 pieces of this SKU sell at the Buy 3 discount.',
                    formatter: function(cell) { return bdNpftCell(cell, 3); } },
                { title: 'Buy 4 Prc', field: 'p4', hozAlign: 'center', width: 84, headerSort: false,
                    headerTooltip: 'Price per piece after the Buy 4 discount.',
                    formatter: function(cell) { return bdPriceCell(cell, 4); } },
                { title: 'NPFT%4', field: 'n4', hozAlign: 'center', width: 76, sorter: bdNpftSort(4),
                    headerTooltip: 'NPFT% when 4 pieces of this SKU sell at the Buy 4 discount.',
                    formatter: function(cell) { return bdNpftCell(cell, 4); } }
            ]
        });
        bdTable.on('dataProcessed', function() {
            document.getElementById('bd-rows-badge').textContent = 'Rows: ' + bdTable.getDataCount('active');
        });

        bdLoadRule();
        bdLoadRows();
    </script>
@endsection
