{{-- Amazon Analytics "Multi Buy": Buy 2 / Buy 3 / Buy 4 discount %, same look as the eBay Multi Buy Rule. Parts: css, buttons, modals, script. --}}
@php $amazonMultiBuyPart = $amazonMultiBuyPart ?? 'all'; @endphp

@if($amazonMultiBuyPart === 'css' || $amazonMultiBuyPart === 'all')
        #amzMultiBuyModal .amz-mb-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 22px; color: #fff;
            background: linear-gradient(120deg, #047857 0%, #10b981 100%); border-radius: 16px 16px 0 0; }
        #amzMultiBuyModal .amz-mb-header .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: .85; }
        #amzMultiBuyModal .amz-mb-title { display: flex; align-items: center; gap: 12px; }
        #amzMultiBuyModal .amz-mb-icon { width: 38px; height: 38px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; background: rgba(255,255,255,.18); }
        #amzMultiBuyModal .amz-mb-sub { font-size: 12px; opacity: .85; }
        #amzMultiBuyModal .modal-content { border: 0; border-radius: 16px; box-shadow: 0 24px 60px rgba(15,23,42,.28); }
        #amzMultiBuyModal .amz-mb-card { background: #fff; border: 1px solid #e6e8f0; border-radius: 12px; padding: 14px 10px; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
        #amzMultiBuyModal .amz-mb-card-title { font-weight: 700; font-size: 15px; color: #047857; margin-bottom: 8px; }
        #amzMultiBuyModal .amz-mb-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; text-transform: uppercase; letter-spacing: .5px; }
        #amzMultiBuyModal .amz-mb-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 22px; background: #fff; border-top: 1px solid #e6e8f0; border-radius: 0 0 16px 16px; }
        #amzMultiBuyModal .amz-mb-state { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 10px; background: rgba(255,255,255,.25); }
@endif

@if($amazonMultiBuyPart === 'buttons' || $amazonMultiBuyPart === 'all')
                    <button type="button" class="btn btn-sm btn-success" id="amz-multi-buy-btn"
                        title="Set Buy 2 / Buy 3 / Buy 4 discount % and send it to every Amazon listing as a quantity discount.">
                        <i class="fas fa-tags"></i> Multi Buy
                    </button>
@endif

@if($amazonMultiBuyPart === 'modals' || $amazonMultiBuyPart === 'all')
    <div class="modal fade" id="amzMultiBuyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="amz-mb-header">
                    <div class="amz-mb-title">
                        <span class="amz-mb-icon"><i class="fas fa-tags"></i></span>
                        <div>
                            <h5 class="mb-0">Multi Buy Rule <span class="amz-mb-state" id="amz-mb-state">Off</span></h5>
                            <div class="amz-mb-sub">Discount % when a buyer takes 2, 3 or 4 items</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="p-4" style="background:#f6f7fb;">
                    <div class="row g-3 text-center">
                        @foreach ([2 => 1, 3 => 2, 4 => 3] as $qty => $default)
                            <div class="col-4">
                                <div class="amz-mb-card">
                                    <div class="amz-mb-card-title">Buy {{ $qty }}</div>
                                    <div class="input-group input-group-sm">
                                        <input type="number" class="form-control text-center amz-mb-input" id="amz-mb-{{ $qty }}" data-default="{{ $default }}" min="0" max="50" step="0.01" value="{{ $default }}">
                                        <span class="input-group-text">%</span>
                                    </div>
                                    <div class="amz-mb-hint">off</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="small text-muted mt-3">Defaults are 1%, 2% and 3%. <b>Save and Apply</b> turns the rule On and sends it to every Amazon listing as a quantity discount (Buy 2 / Buy 3 / Buy 4). Every later price push keeps it. <b>Save</b> only stores the numbers.</div>
                    <div class="small text-muted mt-2">Amazon's API cannot create a store-wide "Buy 2 get X% off" promotion, so this is a per-listing quantity discount. It also shows in Seller Central under each listing's quantity discounts.</div>
                    <div class="border rounded p-2 mt-3 bg-white">
                        <div class="fw-bold small mb-1">Test on one SKU first (Amazon only validates, nothing is changed)</div>
                        <div class="d-flex gap-2 align-items-center">
                            <input type="text" class="form-control form-control-sm" id="amz-mb-test-sku" placeholder="SKU, e.g. CS 04 2W" style="max-width:220px;" autocomplete="off">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="amz-mb-test">Test</button>
                        </div>
                        <div class="small mt-2 d-none" id="amz-mb-test-result"></div>
                    </div>
                    <div class="small mt-2 d-none" id="amz-mb-status"></div>
                    <div class="small text-danger mt-2 d-none" id="amz-mb-error"></div>
                </div>
                <div class="amz-mb-footer">
                    <button type="button" class="btn btn-light border me-auto" id="amz-mb-reset">Reset to 1 / 2 / 3</button>
                    <button type="button" class="btn btn-outline-danger" id="amz-mb-remove" title="Turn Multi Buy off and remove the discount from every listing">Remove from all</button>
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-outline-success" id="amz-mb-save-only"><i class="fa fa-save"></i> Save</button>
                    <button type="button" class="btn btn-success" id="amz-mb-save" title="Save the discounts and send them to every Amazon listing"><i class="fa fa-bolt"></i> Save and Apply</button>
                </div>
            </div>
        </div>
    </div>
@endif

@if($amazonMultiBuyPart === 'script' || $amazonMultiBuyPart === 'all')
        (function() {
            const URL_RULE = '/amazon-analytics/multi-buy';
            let pollTimer = null;
            const $ = (id) => document.getElementById(id);
            const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const esc = (v) => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

            function values() {
                return { buy2: $('amz-mb-2').value, buy3: $('amz-mb-3').value, buy4: $('amz-mb-4').value };
            }

            function showError(msg) {
                const el = $('amz-mb-error');
                el.textContent = msg || '';
                el.classList.toggle('d-none', !msg);
            }

            function showStatus(html, tone) {
                const el = $('amz-mb-status');
                el.className = 'small mt-2 ' + (tone || 'text-muted');
                el.innerHTML = html || '';
                el.classList.toggle('d-none', !html);
            }

            function setBusy(busy) {
                ['amz-mb-save', 'amz-mb-save-only', 'amz-mb-remove', 'amz-mb-reset'].forEach(function(id) { $(id).disabled = busy; });
            }

            function render(state) {
                if (!state) return;
                if (state.discounts) {
                    $('amz-mb-2').value = state.discounts.buy2;
                    $('amz-mb-3').value = state.discounts.buy3;
                    $('amz-mb-4').value = state.discounts.buy4;
                }
                const stateEl = $('amz-mb-state');
                stateEl.textContent = state.enabled ? 'On' : 'Off';
                const run = state.last_run;
                if (run && run.status === 'running') {
                    setBusy(true);
                    showStatus('<i class="fas fa-spinner fa-spin"></i> ' + esc(run.message || 'Sending to Amazon...'), 'text-primary');
                    schedulePoll();
                } else {
                    setBusy(false);
                    if (run) {
                        const tone = run.status === 'done' ? 'text-success' : (run.status === 'partial' ? 'text-warning-emphasis' : 'text-danger');
                        let html = esc(run.message || '') + ' <span class="text-muted">(' + esc(run.at || '') + ')</span>';
                        if (run.errors && run.errors.length) html += '<br><span class="text-muted">' + run.errors.map(esc).join('<br>') + '</span>';
                        showStatus(html, tone);
                    } else {
                        showStatus('', '');
                    }
                }
            }

            function schedulePoll() {
                if (pollTimer) return;
                pollTimer = setTimeout(function() { pollTimer = null; load(); }, 5000);
            }

            function load() {
                return fetch(URL_RULE, { headers: { 'Accept': 'application/json' } })
                    .then(function(r) { return r.json(); }).then(render).catch(function() {});
            }

            function post(url, body) {
                return fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(body || {})
                }).then(function(r) { return r.json().then(function(j) { return { ok: r.ok, data: j }; }); });
            }

            function save(apply) {
                showError('');
                const ask = 'Send Buy 2 ' + $('amz-mb-2').value + '%, Buy 3 ' + $('amz-mb-3').value + '%, Buy 4 ' + $('amz-mb-4').value
                    + '% to EVERY Amazon listing now? Customers will see these quantity discounts.';
                if (apply && !window.confirm(ask)) return;
                setBusy(true);
                post(URL_RULE, { discounts: values(), apply: apply }).then(function(res) {
                    if (!res.ok) { setBusy(false); showError(res.data.error || 'Could not save.'); if (res.data.discounts) render(res.data); return; }
                    render(res.data);
                    if (apply && !res.data.applying) showError('Saved, but the send to Amazon could not be started on this server.');
                }).catch(function() { setBusy(false); showError('Could not save.'); });
            }

            document.addEventListener('click', function(e) {
                if (e.target.closest('#amz-multi-buy-btn')) {
                    showError('');
                    $('amz-mb-test-result').classList.add('d-none');
                    const modalEl = $('amzMultiBuyModal');
                    if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    load();
                    return;
                }
                if (e.target.closest('#amz-mb-save')) { save(true); return; }
                if (e.target.closest('#amz-mb-save-only')) { save(false); return; }
                if (e.target.closest('#amz-mb-reset')) {
                    document.querySelectorAll('.amz-mb-input').forEach(function(i) { i.value = i.getAttribute('data-default'); });
                    return;
                }
                if (e.target.closest('#amz-mb-remove')) {
                    if (!window.confirm('Turn Multi Buy off and remove the quantity discount from EVERY Amazon listing?')) return;
                    showError('');
                    setBusy(true);
                    post(URL_RULE + '/remove', {}).then(function(res) {
                        if (!res.ok) { setBusy(false); showError(res.data.error || 'Could not remove.'); return; }
                        render(res.data);
                    }).catch(function() { setBusy(false); showError('Could not remove.'); });
                    return;
                }
                if (e.target.closest('#amz-mb-test')) {
                    const out = $('amz-mb-test-result');
                    const sku = $('amz-mb-test-sku').value.trim();
                    out.classList.remove('d-none');
                    if (!sku) { out.className = 'small mt-2 text-danger'; out.textContent = 'Enter a SKU.'; return; }
                    out.className = 'small mt-2 text-muted';
                    out.textContent = 'Asking Amazon...';
                    post(URL_RULE + '/test-sku', { sku: sku, discounts: values() }).then(function(res) {
                        const d = res.data || {};
                        out.className = 'small mt-2 ' + (d.ok ? 'text-success' : 'text-danger');
                        out.textContent = d.message || d.error || 'No answer.';
                    }).catch(function() { out.className = 'small mt-2 text-danger'; out.textContent = 'Could not reach the server.'; });
                }
            });
        })();
@endif
