{{--
  TikTok 0 Sold Automation (TikTok 1 / TikTok 2): switch + live status + the "0 Sold" column.
  The server job (tiktok:zero-sold-automation, every 10 min) does the work; this only shows it and flips the account's switch.
  Include: buttons | script  + zsChannel ('tiktok' | 'tiktok2').
--}}
@php
    $zsPart = $zsPart ?? 'buttons';
    $zsChannel = ($zsChannel ?? 'tiktok') === 'tiktok2' ? 'tiktok2' : 'tiktok';
    $zsUrl = $zsChannel === 'tiktok2' ? '/tiktok2-zero-sold-automation' : '/tiktok-zero-sold-automation';
@endphp

@if ($zsPart === 'buttons')
    <div class="dropdown d-inline-block flex-shrink-0" id="ttzs-wrap">
        <button type="button" id="ttzs-btn" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"
            data-bs-auto-close="outside" aria-expanded="false"
            title="0 Sold Automation: TT L30 = 0 puts the SKU in the 'Zero sold' discount on TikTok, TT L30 &gt;= 1 takes it out">
            <i class="fas fa-tags"></i> 0 Sold Auto: <span id="ttzs-btn-state">...</span>
        </button>
        <div class="dropdown-menu p-3" style="min-width: 340px; font-size: 13px;">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <strong>0 Sold Automation</strong>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="ttzs-switch" style="cursor:pointer;">
                    <label class="form-check-label" for="ttzs-switch" id="ttzs-switch-label">OFF</label>
                </div>
            </div>
            <div class="text-muted mb-2" style="line-height:1.35;">
                Every 10 minutes: a SKU with <b>TT L30 = 0</b> and INV &gt; 0 gets <b><span id="ttzs-pct">5</span>% off</b> (TikTok
                "Zero sold" product discount). When it sells (TT L30 &ge; 1) or INV is 0, it is taken out. Other promotions are never touched.
            </div>
            <table class="table table-sm mb-2" style="font-size:12px;">
                <tbody>
                    <tr><td class="text-muted">SKUs on discount now</td><td class="text-end fw-bold" id="ttzs-count">-</td></tr>
                    <tr><td class="text-muted">Activity</td><td class="text-end" id="ttzs-activity">-</td></tr>
                    <tr><td class="text-muted">Last run</td><td class="text-end" id="ttzs-last">-</td></tr>
                    <tr><td class="text-muted">Last run changes</td><td class="text-end" id="ttzs-last-changes">-</td></tr>
                    <tr><td class="text-muted">Snapshot</td><td class="text-end" id="ttzs-snap">-</td></tr>
                </tbody>
            </table>
            <div id="ttzs-preview" class="alert alert-light border py-2 px-2 mb-2" style="display:none; font-size:12px;"></div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary flex-grow-1" id="ttzs-check-btn"
                    title="Read TikTok now (read-only, nothing is changed) and show what the next run would do">
                    <i class="fas fa-sync"></i> Check now
                </button>
            </div>
            <div id="ttzs-msg" class="mt-2 text-danger" style="display:none;"></div>
        </div>
    </div>
@endif

@if ($zsPart === 'script')
    (function () {
        const URL_ZS = @json($zsUrl);
        const norm = (s) => String(s == null ? '' : s).replace(/\u00a0/g, ' ').trim().toUpperCase();
        const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        const state = { enabled: null, pct: 5, items: {}, last: null, members: null, loaded: false };
        const $ = (id) => document.getElementById(id);

        function ago(iso) {
            if (!iso) return '-';
            const t = new Date(iso).getTime();
            if (isNaN(t)) return '-';
            const m = Math.max(0, Math.round((Date.now() - t) / 60000));
            if (m < 1) return 'just now';
            if (m < 60) return m + ' min ago';
            if (m < 1440) return Math.round(m / 60) + ' h ago';
            return Math.round(m / 1440) + ' d ago';
        }

        function pctFor(rowData) {
            const k = norm(rowData && rowData['(Child) sku']);
            return k && Object.prototype.hasOwnProperty.call(state.items, k) ? Number(state.items[k]) : null;
        }

        function repaintColumn() {
            try {
                if (typeof table === 'undefined' || !table) return;
                table.getRows().forEach((r) => { try { r.reformat(); } catch (e) {} });
            } catch (e) {}
        }

        function render() {
            const on = !!state.enabled;
            const btn = $('ttzs-btn');
            if (!btn) return;
            $('ttzs-btn-state').textContent = state.enabled === null ? '...' : (on ? 'ON' : 'OFF');
            btn.className = 'btn btn-sm dropdown-toggle ' + (state.enabled === null ? 'btn-outline-secondary' : (on ? 'btn-success' : 'btn-outline-secondary'));
            $('ttzs-switch').checked = on;
            $('ttzs-switch-label').textContent = on ? 'ON' : 'OFF';
            $('ttzs-pct').textContent = String(state.pct);
            const n = Object.keys(state.items).length;
            $('ttzs-count').textContent = state.members && state.members.at ? String(n) : '-';
            const m = state.members || {};
            $('ttzs-activity').textContent = m.activity_id ? (String(m.activity_id).slice(-6) + (m.activity_end ? ' (ends ' + String(m.activity_end).slice(0, 10) + ')' : '')) : 'none yet';
            const l = state.last;
            $('ttzs-last').textContent = l ? ago(l.finished_at) + ' (' + (l.status || '?') + ')' : (on ? 'waiting for the next 10-min run' : 'none');
            $('ttzs-last-changes').textContent = l ? ('+' + (l.enrolled || 0) + ' enrolled, -' + (l.removed || 0) + ' removed' + (l.failed ? ', ' + l.failed + ' failed' : '') + (l.deferred ? ', ' + l.deferred + ' waiting' : '')) : '-';
            $('ttzs-snap').textContent = ago(m.at);
        }

        function apply(j) {
            if (!j || typeof j !== 'object') return;
            state.enabled = !!j.enabled;
            state.pct = Number(j.pct) || 5;
            state.last = j.last_run || null;
            state.members = j.members || null;
            state.items = (j.members && j.members.items) ? j.members.items : {};
            state.loaded = true;
            render();
            repaintColumn();
        }

        function showMsg(t) {
            const el = $('ttzs-msg');
            if (!el) return;
            el.textContent = t || '';
            el.style.display = t ? '' : 'none';
        }

        async function load(refresh) {
            const res = await fetch(URL_ZS + (refresh ? '?refresh=1' : ''), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const j = await res.json();
            apply(j);
            return j;
        }

        function showPreview(p) {
            const el = $('ttzs-preview');
            if (!el) return;
            if (!p) { el.style.display = 'none'; return; }
            if (p.status === 'failed') {
                el.className = 'alert alert-danger border py-2 px-2 mb-2';
                el.textContent = 'Check failed: ' + (p.message || (p.errors || [])[0] || 'unknown error');
            } else {
                el.className = 'alert alert-light border py-2 px-2 mb-2';
                let t = 'Next run would enrol ' + (p.to_enrol || 0) + ' and remove ' + (p.to_remove || 0) + ' SKU(s) (' + (p.eligible || 0) + ' are 0-sold with stock).';
                if (p.deferred) t += ' ' + p.deferred + ' wait for a later run (per-run limit).';
                if (p.skipped_other_promo) t += ' ' + p.skipped_other_promo + ' skipped: already in another promotion.';
                if (p.skipped_below_cost) t += ' ' + p.skipped_below_cost + ' skipped: below cost.';
                if (p.additions_blocked) t += ' No new SKU is added right now: ' + p.additions_blocked + '.';
                el.textContent = t;
            }
            el.style.display = '';
        }

        async function setEnabled(on) {
            showMsg('');
            const sw = $('ttzs-switch');
            sw.disabled = true;
            try {
                const res = await fetch(URL_ZS, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ enabled: on }),
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                apply(await res.json());
            } catch (e) {
                showMsg('Could not change the switch: ' + e.message);
                render();
            } finally {
                sw.disabled = false;
            }
        }

        function initZs() {
            const sw = $('ttzs-switch');
            if (sw) {
                sw.addEventListener('change', function () {
                    const on = sw.checked;
                    if (on && !confirm('Turn ON 0 Sold Automation?\n\nEvery 10 minutes the server will put 0-sold SKUs (TT L30 = 0, with stock) into the TikTok "Zero sold" discount at ' + state.pct + '% off, and take them out when they sell.')) {
                        sw.checked = false;
                        return;
                    }
                    setEnabled(on);
                });
            }
            const chk = $('ttzs-check-btn');
            if (chk) {
                chk.addEventListener('click', async function () {
                    showMsg('');
                    chk.disabled = true;
                    chk.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Reading TikTok...';
                    try {
                        const j = await load(true);
                        showPreview(j.preview);
                    } catch (e) {
                        showMsg('Check failed: ' + e.message);
                    } finally {
                        chk.disabled = false;
                        chk.innerHTML = '<i class="fas fa-sync"></i> Check now';
                    }
                });
            }
            load(false).catch(function (e) { showMsg('Status unavailable: ' + e.message); });
            // Live: re-read the saved status every minute so the switch, last run and the column follow the server job.
            setInterval(function () { if (!document.hidden) load(false).catch(function () {}); }, 60000);
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initZs); else initZs();

        window.TTZS = {
            pctFor: pctFor,
            /** Cell html for the "0 Sold" column. */
            cellHtml: function (rowData, isParent) {
                if (isParent) return '<span style="color:#6c757d;">-</span>';
                const p = pctFor(rowData);
                if (p !== null) {
                    return '<span class="badge" style="background:#198754;color:#fff;font-weight:600;" title="In the TikTok \'Zero sold\' discount at ' + p + '% off">' + p + '% OFF</span>';
                }
                const l30 = parseFloat(rowData['TT L30']) || 0;
                const inv = parseFloat(rowData['INV']) || 0;
                if (state.enabled && state.loaded && l30 <= 0 && inv > 0) {
                    return '<span style="color:#b45309;font-size:11px;" title="0 sold with stock: the next run will put it on discount (if not skipped for cost / stock / another promotion)">queued</span>';
                }
                return '';
            },
            sorter: function (a, b, aRow, bRow) {
                const x = pctFor(aRow.getData()), y = pctFor(bRow.getData());
                return (x === null ? -1 : x) - (y === null ? -1 : y);
            },
        };
    })();
@endif
