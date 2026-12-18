{{-- Amazon Analytics: live Buy X Get % off promotions from SP-API Promotions (read-only). Parts: css, buttons, badge, modals, columns, script. --}}
@php $amazonBasketPromoPart = $amazonBasketPromoPart ?? 'all'; @endphp

@if($amazonBasketPromoPart === 'css' || $amazonBasketPromoPart === 'all')
        #amazon-buy-promo-badge { cursor: pointer; }
        #amzBasketPromoModal .table { font-size: 12px; }
        #amzBasketPromoModal .amz-bp-status { font-weight: 700; font-size: 11px; }
        #amzBasketPromoModal .amz-bp-status.is-running { color: #047857; }
        #amzBasketPromoModal .amz-bp-status.is-upcoming { color: #1d4ed8; }
        #amzBasketPromoModal .amz-bp-status.is-expired { color: #64748b; }
        .amz-buy-promo-cell { font-weight: 700; color: #047857; white-space: nowrap; }
@endif

@if($amazonBasketPromoPart === 'buttons' || $amazonBasketPromoPart === 'all')
                    <button type="button" class="btn btn-sm btn-outline-success" id="amz-basket-promo-btn"
                        title="Live Amazon Buy X Get % off promotions from the Promotions API. Amazon does not allow creating these from the API; create them in Seller Central.">
                        <i class="fas fa-tags"></i> Buy Get %
                    </button>
@endif

@if($amazonBasketPromoPart === 'badge' || $amazonBasketPromoPart === 'all')
                            <span class="badge fs-6 p-2" id="amazon-buy-promo-badge"
                                style="background-color:#059669;color:#fff;font-weight:bold;"
                                title="SKUs in a running or upcoming Amazon Buy Get % promotion. Click to show only those SKUs.">
                                Buy Get %: <span id="amazon-buy-promo-count">0</span>
                            </span>
@endif

@if($amazonBasketPromoPart === 'modals' || $amazonBasketPromoPart === 'all')
    <div class="modal fade" id="amzBasketPromoModal" tabindex="-1" aria-labelledby="amzBasketPromoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <div>
                        <h5 class="modal-title fs-6 mb-0" id="amzBasketPromoModalLabel"><i class="fas fa-tags me-1"></i> Amazon Buy Get %</h5>
                        <div class="text-muted" style="font-size:12px;">Live from Amazon Promotions API. Create or edit these in Seller Central — the API can read them, not create them.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-2 mb-3 bg-light">
                        <div class="fw-bold small mb-1"><i class="fas fa-search me-1"></i> Check one SKU</div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <input type="text" id="amz-bp-sku-input" class="form-control form-control-sm" style="max-width:280px;" placeholder="Enter SKU, e.g. CS 04 2W" autocomplete="off">
                            <button type="button" class="btn btn-sm btn-primary" id="amz-bp-sku-check">Check SKU</button>
                            <span class="small text-muted" id="amz-bp-sku-status"></span>
                        </div>
                        <div class="mt-2" id="amz-bp-sku-result"></div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <button type="button" class="btn btn-sm btn-success" id="amz-bp-refresh"><i class="fas fa-sync-alt me-1"></i> Refresh from Amazon</button>
                        <span class="small text-muted" id="amz-bp-status">Loading…</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Status</th>
                                    <th>Promotion</th>
                                    <th>Offer</th>
                                    <th>Start</th>
                                    <th>End</th>
                                    <th>SKUs</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="amz-bp-rows">
                                <tr><td colspan="7" class="text-muted">Loading Amazon promotions…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif

@if($amazonBasketPromoPart === 'columns' || $amazonBasketPromoPart === 'all')
                    {
                        title: "Buy Get %",
                        field: "buy_promo",
                        hozAlign: "center",
                        width: 120,
                        headerTooltip: "Amazon Buy X Get % off on this SKU, pulled live from the Promotions API. Click a cell to check that SKU live.",
                        cellClick: function(e, cell) {
                            const row = cell.getRow().getData() || {};
                            if (row.is_parent_summary) return;
                            if (typeof window.amazonBuyPromoCheckSku === 'function') {
                                window.amazonBuyPromoCheckSku(row['(Child) sku'] || row.sku || '', true);
                            }
                        },
                        formatter: function(cell) {
                            const row = cell.getRow().getData() || {};
                            if (row.is_parent_summary) return '';
                            const hit = (typeof window.amazonBuyPromoForRow === 'function') ? window.amazonBuyPromoForRow(row) : null;
                            if (!hit) return '<span class="text-muted">—</span>';
                            const label = hit.tiers_label || hit.discount || 'Promo';
                            const title = (hit.title || '') + (hit.status ? ' · ' + hit.status : '');
                            return '<span class="amz-buy-promo-cell" title="' + String(title).replace(/"/g, '&quot;') + '">' + String(label).replace(/</g, '&lt;') + '</span>';
                        }
                    },
@endif

@if($amazonBasketPromoPart === 'script' || $amazonBasketPromoPart === 'all')
        window.amazonBuyPromoFilterActive = false;
        window.amazonBuyPromoState = { promotions: [], sku_map: {}, asin_map: {}, running_count: 0, mapped_sku_count: 0, error: null };

        window.amazonBuyPromoSkuKey = function(sku) {
            return String(sku == null ? '' : sku).replace(/\u00a0/g, ' ').toUpperCase().replace(/\s+/g, '').replace(/(\d+)(PCS?|PIECES?)$/i, '$1PC');
        };

        window.amazonBuyPromoForRow = function(row) {
            if (!row || row.is_parent_summary) return null;
            const state = window.amazonBuyPromoState || {};
            const sku = window.amazonBuyPromoSkuKey(row['(Child) sku'] || row.sku || '');
            if (sku && state.sku_map && state.sku_map[sku]) return state.sku_map[sku];
            const asin = String(row.asin || '').trim().toUpperCase();
            if (asin && state.asin_map && state.asin_map[asin]) return state.asin_map[asin];
            return null;
        };

        function amazonBuyPromoCsrf() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        }

        function amazonBuyPromoFmtDate(v) {
            if (!v) return '—';
            const d = new Date(v);
            return isNaN(d.getTime()) ? String(v) : d.toLocaleString();
        }

        function amazonBuyPromoStatusClass(status) {
            const s = String(status || '').toUpperCase();
            if (s === 'RUNNING') return 'is-running';
            if (s === 'UPCOMING' || s === 'PROCESSING') return 'is-upcoming';
            return 'is-expired';
        }

        function amazonBuyPromoApplyState(payload) {
            window.amazonBuyPromoState = {
                promotions: payload.promotions || [],
                sku_map: payload.sku_map || {},
                asin_map: payload.asin_map || {},
                running_count: payload.running_count || 0,
                mapped_sku_count: payload.mapped_sku_count || 0,
                error: payload.error || null,
                fetched_at: payload.fetched_at || null,
                cached: !!payload.cached
            };
            amazonBuyPromoRenderModal();
            amazonBuyPromoRefreshGrid();
        }

        function amazonBuyPromoRefreshGrid() {
            let count = 0;
            if (typeof table !== 'undefined' && table) {
                (table.getData('all') || []).forEach(function(row) {
                    if (window.amazonBuyPromoForRow(row)) count++;
                });
                try { table.redraw(true); } catch (e) { /* table not ready */ }
            }
            const el = document.getElementById('amazon-buy-promo-count');
            if (el) el.textContent = String(count);
        }

        function amazonBuyPromoRenderModal() {
            const body = document.getElementById('amz-bp-rows');
            const status = document.getElementById('amz-bp-status');
            if (!body) return;
            const state = window.amazonBuyPromoState || {};
            if (state.error) {
                body.innerHTML = '<tr><td colspan="7" class="text-danger">' + String(state.error).replace(/</g, '&lt;') + '</td></tr>';
                if (status) status.textContent = 'Could not load promotions';
                return;
            }
            const rows = state.promotions || [];
            if (status) {
                status.textContent = (state.cached ? 'Cached · ' : 'Live · ')
                    + rows.length + ' Buy Get % promotion' + (rows.length === 1 ? '' : 's')
                    + ' · ' + (state.running_count || 0) + ' running/upcoming'
                    + (state.fetched_at ? ' · ' + amazonBuyPromoFmtDate(state.fetched_at) : '');
            }
            if (!rows.length) {
                body.innerHTML = '<tr><td colspan="7" class="text-muted">No Amazon Buy Get % promotions found.</td></tr>';
                return;
            }
            body.innerHTML = rows.map(function(p) {
                const skuText = p.skus_loaded ? String(p.sku_count || 0) : '—';
                return '<tr>'
                    + '<td class="amz-bp-status ' + amazonBuyPromoStatusClass(p.status) + '">' + String(p.status || '').replace(/</g, '&lt;') + '</td>'
                    + '<td>' + String(p.title || '').replace(/</g, '&lt;') + '</td>'
                    + '<td>' + String(p.tiers_label || p.discount || '—').replace(/</g, '&lt;') + '</td>'
                    + '<td>' + amazonBuyPromoFmtDate(p.start) + '</td>'
                    + '<td>' + amazonBuyPromoFmtDate(p.end) + '</td>'
                    + '<td class="text-center">' + skuText + '</td>'
                    + '<td><button type="button" class="btn btn-sm btn-outline-primary amz-bp-load-skus" data-id="' + String(p.promotion_id || '').replace(/"/g, '&quot;') + '">Load SKUs</button></td>'
                    + '</tr>';
            }).join('');
        }

        function amazonBuyPromoLoad(refresh) {
            const status = document.getElementById('amz-bp-status');
            if (status) status.textContent = refresh ? 'Refreshing from Amazon…' : 'Loading…';
            const url = '/amazon-analytics/basket-promos' + (refresh ? '?refresh=1' : '');
            return fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': amazonBuyPromoCsrf() }
            }).then(function(r) { return r.json(); }).then(function(payload) {
                amazonBuyPromoApplyState(payload || {});
            }).catch(function(err) {
                amazonBuyPromoApplyState({ ok: false, error: (err && err.message) ? err.message : 'Could not load Amazon promotions.', promotions: [] });
            });
        }

        function amazonBuyPromoLoadSkus(promotionId, btn) {
            if (!promotionId) return;
            if (btn) { btn.disabled = true; btn.textContent = 'Loading…'; }
            fetch('/amazon-analytics/basket-promos/' + encodeURIComponent(promotionId) + '/skus', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': amazonBuyPromoCsrf() }
            }).then(function(r) { return r.json(); }).then(function(payload) {
                if (payload && payload.snapshot) amazonBuyPromoApplyState(payload.snapshot);
                else if (payload && payload.error) {
                    const status = document.getElementById('amz-bp-status');
                    if (status) status.textContent = payload.error;
                }
            }).catch(function(err) {
                const status = document.getElementById('amz-bp-status');
                if (status) status.textContent = (err && err.message) ? err.message : 'Could not load SKUs';
            }).finally(function() {
                if (btn) { btn.disabled = false; btn.textContent = 'Load SKUs'; }
            });
        }

        function amazonBuyPromoEsc(v) {
            return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function amazonBuyPromoRenderSku(payload) {
            const box = document.getElementById('amz-bp-sku-result');
            const status = document.getElementById('amz-bp-sku-status');
            if (!box) return;
            if (!payload || !payload.ok) {
                box.innerHTML = '<div class="text-danger small">' + amazonBuyPromoEsc((payload && payload.error) || 'Could not check this SKU.') + '</div>';
                if (status) status.textContent = '';
                return;
            }
            const all = payload.promotions || [];
            const active = payload.active || [];
            if (status) {
                status.textContent = amazonBuyPromoEsc(payload.sku) + ': ' + active.length + ' running/upcoming · ' + all.length + ' total · checked just now';
            }
            if (!all.length) {
                box.innerHTML = '<div class="small text-muted">No Amazon promotion includes this SKU.</div>';
                return;
            }
            box.innerHTML = '<table class="table table-sm table-bordered mb-0"><thead class="table-light"><tr>'
                + '<th>Status</th><th>Type</th><th>Promotion</th><th>Offer</th><th>Start</th><th>End</th></tr></thead><tbody>'
                + all.map(function(p) {
                    const offer = p.tiers_label || p.discount || '—';
                    return '<tr>'
                        + '<td class="amz-bp-status ' + amazonBuyPromoStatusClass(p.status) + '">' + amazonBuyPromoEsc(p.status) + '</td>'
                        + '<td>' + amazonBuyPromoEsc(p.type) + '</td>'
                        + '<td>' + amazonBuyPromoEsc(p.title) + '</td>'
                        + '<td>' + amazonBuyPromoEsc(offer) + '</td>'
                        + '<td>' + amazonBuyPromoFmtDate(p.start) + '</td>'
                        + '<td>' + amazonBuyPromoFmtDate(p.end) + '</td></tr>';
                }).join('')
                + '</tbody></table>';
        }

        window.amazonBuyPromoCheckSku = function(sku, openModal) {
            sku = String(sku == null ? '' : sku).trim();
            const input = document.getElementById('amz-bp-sku-input');
            if (input) input.value = sku;
            if (openModal) {
                const modalEl = document.getElementById('amzBasketPromoModal');
                if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                amazonBuyPromoLoad(false);
            }
            const status = document.getElementById('amz-bp-sku-status');
            const box = document.getElementById('amz-bp-sku-result');
            if (!sku) {
                if (box) box.innerHTML = '';
                if (status) status.textContent = 'Enter a SKU.';
                return Promise.resolve();
            }
            if (status) status.textContent = 'Checking ' + sku + ' on Amazon…';
            if (box) box.innerHTML = '';
            return fetch('/amazon-analytics/basket-promos/check-sku?sku=' + encodeURIComponent(sku), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': amazonBuyPromoCsrf() }
            }).then(function(r) { return r.json(); }).then(amazonBuyPromoRenderSku).catch(function(err) {
                amazonBuyPromoRenderSku({ ok: false, error: (err && err.message) ? err.message : 'Could not check this SKU.' });
            });
        };

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.target && e.target.id === 'amz-bp-sku-input') {
                e.preventDefault();
                window.amazonBuyPromoCheckSku(e.target.value, false);
            }
        });

        document.addEventListener('click', function(e) {
            if (e.target.closest('#amz-bp-sku-check')) {
                const input = document.getElementById('amz-bp-sku-input');
                window.amazonBuyPromoCheckSku(input ? input.value : '', false);
                return;
            }
            const openBtn = e.target.closest('#amz-basket-promo-btn');
            if (openBtn) {
                const modalEl = document.getElementById('amzBasketPromoModal');
                if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                amazonBuyPromoLoad(false);
                return;
            }
            if (e.target.closest('#amz-bp-refresh')) {
                amazonBuyPromoLoad(true);
                return;
            }
            const skuBtn = e.target.closest('.amz-bp-load-skus');
            if (skuBtn) {
                amazonBuyPromoLoadSkus(skuBtn.getAttribute('data-id'), skuBtn);
                return;
            }
            if (e.target.closest('#amazon-buy-promo-badge')) {
                window.amazonBuyPromoFilterActive = !window.amazonBuyPromoFilterActive;
                const badge = document.getElementById('amazon-buy-promo-badge');
                if (badge) badge.style.outline = window.amazonBuyPromoFilterActive ? '2px solid #212529' : '';
                if (typeof window.applyFilters === 'function') window.applyFilters();
                else if (typeof applyFilters === 'function') applyFilters();
            }
        });

        amazonBuyPromoLoad(false);
@endif
