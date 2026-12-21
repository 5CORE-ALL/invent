{{-- Amazon Analytics Multi Buy: Buy 2 / Buy 3 / Buy 4 % off, same idea as eBay Multi Buy. Parts: css, buttons, modals, columns, script. --}}
@php $amazonMultiBuyPart = $amazonMultiBuyPart ?? 'all'; @endphp

@if($amazonMultiBuyPart === 'css' || $amazonMultiBuyPart === 'all')
        .amz-mb-card { background: #fff; border: 1px solid #e6e8f0; border-radius: 12px; padding: 14px 10px; }
        .amz-mb-title { font-weight: 700; font-size: 15px; color: #047857; margin-bottom: 8px; }
        .amz-mb-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; text-transform: uppercase; letter-spacing: .5px; }
        .amz-multi-buy-cell { font-weight: 700; color: #047857; white-space: nowrap; }
@endif

@if($amazonMultiBuyPart === 'buttons' || $amazonMultiBuyPart === 'all')
                    <button type="button" class="btn btn-sm btn-success" id="amz-multi-buy-btn"
                        title="Set Buy 2 / Buy 3 / Buy 4 percent off and push it to every listed Amazon SKU">
                        <i class="fas fa-tags"></i> Multi Buy
                    </button>
@endif

@if($amazonMultiBuyPart === 'modals' || $amazonMultiBuyPart === 'all')
    <div class="modal fade" id="amzMultiBuyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2" style="background: linear-gradient(120deg, #047857 0%, #10b981 100%); color:#fff;">
                    <div>
                        <h5 class="modal-title fs-6 mb-0"><i class="fas fa-tags me-1"></i> Amazon Multi Buy</h5>
                        <div style="font-size:12px;opacity:.9;">Discount % when a buyer takes 2, 3 or 4 of the same SKU</div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="background:#f6f7fb;">
                    <div class="row g-3 text-center">
                        <div class="col-4">
                            <div class="amz-mb-card">
                                <div class="amz-mb-title">Buy 2</div>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control text-center" id="amz-multi-buy-2" min="0" max="80" step="0.01" value="1">
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="amz-mb-hint">off</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="amz-mb-card">
                                <div class="amz-mb-title">Buy 3</div>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control text-center" id="amz-multi-buy-3" min="0" max="80" step="0.01" value="2">
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="amz-mb-hint">off</div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="amz-mb-card">
                                <div class="amz-mb-title">Buy 4</div>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control text-center" id="amz-multi-buy-4" min="0" max="80" step="0.01" value="3">
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="amz-mb-hint">off</div>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted mt-3">Defaults are 1%, 2% and 3%. <b>Save and Apply</b> puts these discounts on every listed Amazon SKU as a quantity discount (Buy 2 / Buy 3 / Buy 4). On Amazon US this applies to consumer and Business buyers. <b>Save</b> only stores them.</div>
                    <div class="small mt-2 d-none" id="amz-multi-buy-status"></div>
                    <div class="small text-danger mt-2 d-none" id="amz-multi-buy-error"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border me-auto" id="amz-multi-buy-reset">Reset to 1 / 2 / 3</button>
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-outline-success" id="amz-multi-buy-save-only"><i class="fa fa-save"></i> Save</button>
                    <button type="button" class="btn btn-success" id="amz-multi-buy-save"><i class="fa fa-bolt"></i> Save and Apply</button>
                </div>
            </div>
        </div>
    </div>
@endif

@if($amazonMultiBuyPart === 'columns' || $amazonMultiBuyPart === 'all')
                    {
                        title: "Multi Buy",
                        field: "multi_buy_rule",
                        hozAlign: "center",
                        width: 150,
                        headerTooltip: "Amazon Multi Buy: Buy 2 / Buy 3 / Buy 4 % off. Save and Apply puts it on the listing as a quantity discount.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData() || {};
                            if (row.is_parent_summary) return '';
                            const d = window.amazonMultiBuyDiscounts ? window.amazonMultiBuyDiscounts() : null;
                            if (!d || !(Number(d.buy2) > 0)) return '<span class="text-muted">—</span>';
                            const fmt = function(n) { return String(Number(n) || 0); };
                            return '<span class="amz-multi-buy-cell" title="Buy 2 ' + fmt(d.buy2) + '%, Buy 3 ' + fmt(d.buy3) + '%, Buy 4 ' + fmt(d.buy4) + '%">'
                                + fmt(d.buy2) + ' / ' + fmt(d.buy3) + ' / ' + fmt(d.buy4) + '%</span>';
                        }
                    },
@endif

@if($amazonMultiBuyPart === 'script' || $amazonMultiBuyPart === 'all')
        (function() {
            const URL = '/amazon-analytics/multi-buy';
            const FIELDS = { buy2: '#amz-multi-buy-2', buy3: '#amz-multi-buy-3', buy4: '#amz-multi-buy-4' };
            let saved = { buy2: 1, buy3: 2, buy4: 3 };

            function csrf() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            }
            function fill(d) {
                Object.keys(FIELDS).forEach(function(k) {
                    const el = document.querySelector(FIELDS[k]);
                    if (el) el.value = d[k];
                });
            }
            window.amazonMultiBuyDiscounts = function() { return Object.assign({}, saved); };
            function refreshColumn() {
                try {
                    if (typeof table !== 'undefined' && table) table.redraw(true);
                } catch (e) { /* table not ready */ }
            }
            function paintStatus(d) {
                const el = document.getElementById('amz-multi-buy-status');
                if (!el) return;
                const run = d && d.last_run;
                if (!run) { el.classList.add('d-none'); el.textContent = ''; return; }
                el.classList.remove('d-none', 'text-success', 'text-primary', 'text-danger');
                el.classList.add(run.status === 'ok' ? 'text-success' : (run.status === 'running' ? 'text-primary' : 'text-danger'));
                el.textContent = 'Last apply (' + (run.at || '') + '): ' + (run.message || run.status);
            }
            function load() {
                return fetch(URL, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d && d.discounts) { saved = d.discounts; refreshColumn(); }
                        paintStatus(d);
                        return d;
                    })
                    .catch(function() { return null; });
            }
            load();

            document.addEventListener('click', function(e) {
                if (e.target.closest('#amz-multi-buy-btn')) {
                    const err = document.getElementById('amz-multi-buy-error');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    fill(saved);
                    const modalEl = document.getElementById('amzMultiBuyModal');
                    if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    load().then(function() { fill(saved); });
                    return;
                }
                if (e.target.closest('#amz-multi-buy-reset')) {
                    fill({ buy2: 1, buy3: 2, buy4: 3 });
                    return;
                }
                const saveOnly = e.target.closest('#amz-multi-buy-save-only');
                const saveApply = e.target.closest('#amz-multi-buy-save');
                if (!saveOnly && !saveApply) return;
                const apply = !!saveApply;
                const discounts = {};
                Object.keys(FIELDS).forEach(function(k) {
                    const el = document.querySelector(FIELDS[k]);
                    discounts[k] = el ? el.value : '';
                });
                const btns = document.querySelectorAll('#amz-multi-buy-save, #amz-multi-buy-save-only');
                btns.forEach(function(b) { b.disabled = true; });
                const err = document.getElementById('amz-multi-buy-error');
                if (err) { err.classList.add('d-none'); err.textContent = ''; }
                fetch(URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf(),
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ discounts: discounts, apply: apply })
                }).then(function(r) { return r.json().then(function(d) { return { ok: r.ok, d: d }; }); })
                .then(function(res) {
                    if (!res.ok) {
                        if (err) { err.classList.remove('d-none'); err.textContent = (res.d && (res.d.error || res.d.message)) || 'Could not save.'; }
                        return;
                    }
                    saved = res.d.discounts || saved;
                    refreshColumn();
                    paintStatus(res.d);
                    if (apply && !res.d.applying) {
                        if (err) { err.classList.remove('d-none'); err.textContent = 'Saved, but the push to Amazon could not start. Run: php artisan amazon:multi-buy-apply'; }
                        return;
                    }
                    if (apply) {
                        const status = document.getElementById('amz-multi-buy-status');
                        if (status) {
                            status.classList.remove('d-none', 'text-success', 'text-danger');
                            status.classList.add('text-primary');
                            status.textContent = 'Applying to Amazon in the background. Reopen this window in a few minutes to see the result.';
                        }
                        return;
                    }
                    const modalEl = document.getElementById('amzMultiBuyModal');
                    if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }).catch(function() {
                    if (err) { err.classList.remove('d-none'); err.textContent = 'Could not save.'; }
                }).finally(function() {
                    btns.forEach(function(b) { b.disabled = false; });
                });
            });
        })();
@endif
