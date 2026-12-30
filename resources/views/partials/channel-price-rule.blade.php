{{-- Decrease Rule / Increase Rule for the marketplace tabulator pages (not Amazon). Needs: chKey (channel key), amzRuleMode (dec | inc), chPart (buttons | modals | script). The page defines "const chRuleAdapter = {...}" before the script part is included. Rules are stored per channel (ChannelPriceRulesController). --}}
@php
    $chPart = $chPart ?? 'all';
    $chKey = $chKey ?? '';
    $chLabel = \App\Http\Controllers\MarketPlace\ChannelPriceRulesController::CHANNELS[$chKey] ?? $chKey;
    $isInc = ($amzRuleMode ?? 'dec') === 'inc';
    $rp = $isInc ? 'amz-inc' : 'amz-dec';
    $ns = $isInc ? 'amzinc' : 'amzdec';
    $modalId = $isInc ? 'amzIncRuleModal' : 'amzDecRuleModal';
    $Word = $isInc ? 'Increase' : 'Decrease';
    $word = $isInc ? 'increase' : 'decrease';
    $emoji = $isInc ? '📈' : '📉';
    $maxPct = $isInc ? 500 : 100;
    $c1 = $isInc ? '#00c48c' : '#ff3d77';
    $c2 = $isInc ? '#3d8bff' : '#ff8a3d';
    $glow = $isInc ? 'rgba(0,196,140,.45)' : 'rgba(255,61,119,.45)';
@endphp

@if($chPart === 'buttons' || $chPart === 'all')
                    <button type="button" class="btn btn-sm" id="{{ $rp }}-rule-btn"
                        style="font-weight:700;color:#fff;border:0;border-radius:999px;padding:4px 14px;background:linear-gradient(135deg,{{ $c1 }},{{ $c2 }});box-shadow:0 4px 14px {{ $glow }};"
                        title="Rules: up to 4 column conditions, a CVR trend and a {{ $word }} %. SKUs that match a rule get S PRC = Price {{ $isInc ? 'plus' : 'minus' }} the {{ $word }}.">
                        {{ $emoji }} {{ $Word }} Rule
                        <span class="badge ms-1" id="{{ $rp }}-rule-count" style="display:none;background:rgba(255,255,255,.3);border-radius:999px;">0</span>
                    </button>
@endif

@if($chPart === 'modals' || $chPart === 'all')
    <style>
        #{{ $modalId }} { --a1: {{ $c1 }}; --a2: {{ $c2 }}; }
        #{{ $modalId }} .modal-dialog { max-width: min(1180px, 96vw); width: 96vw; }
        #{{ $modalId }} .modal-content { border: 0; border-radius: 26px; overflow: hidden; background: #faf9ff; box-shadow: 0 30px 80px rgba(20, 10, 60, .45); }
        #{{ $modalId }} .amz-gz-head { position: relative; padding: 18px 26px 16px; color: #fff; background: linear-gradient(135deg, var(--a1), var(--a2)); }
        #{{ $modalId }} .amz-gz-head:after { content: ""; position: absolute; right: -40px; top: -60px; width: 220px; height: 220px; border-radius: 50%; background: rgba(255,255,255,.14); pointer-events: none; }
        #{{ $modalId }} .amz-gz-title { margin: 0; font-size: 24px; font-weight: 800; letter-spacing: -.4px; }
        #{{ $modalId }} .amz-gz-sub { margin-top: 3px; font-size: 13px; opacity: .95; font-weight: 500; }
        #{{ $modalId }} .amz-gz-chips span { display: inline-block; margin: 9px 6px 0 0; padding: 3px 11px; border-radius: 999px; font-size: 11.5px; font-weight: 700; background: rgba(255,255,255,.22); }
        #{{ $modalId }} .amz-gz-head .btn-close { position: absolute; top: 16px; right: 18px; z-index: 2; filter: invert(1) grayscale(1) brightness(2); opacity: .9; }
        #{{ $modalId }} .modal-body { padding: 10px 22px 6px; }
        #{{ $modalId }} .amz-gz-table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0 10px; margin: 0; }
        #{{ $modalId }} .amz-gz-table thead th { border: 0; background: none; padding: 0 6px; font-size: 10.5px; font-weight: 800; letter-spacing: .09em; text-transform: uppercase; color: #8a87a8; }
        #{{ $modalId }} .amz-gz-table tbody td { background: #fff; padding: 10px 6px; vertical-align: middle; border-top: 1.5px solid #ece9ff; border-bottom: 1.5px solid #ece9ff; }
        #{{ $modalId }} .amz-gz-table tbody td:first-child { border-left: 1.5px solid #ece9ff; border-radius: 16px 0 0 16px; text-align: center; padding-left: 4px; }
        #{{ $modalId }} .amz-gz-table tbody td:last-child { border-right: 1.5px solid #ece9ff; border-radius: 0 16px 16px 0; text-align: center; }
        #{{ $modalId }} .amz-gz-table.no-trend th:nth-child(6), #{{ $modalId }} .amz-gz-table.no-trend td:nth-child(6) { display: none; }
        #{{ $modalId }} .amz-gz-table tbody tr:hover td { background: #fcfbff; border-color: #d9d3ff; }
        #{{ $modalId }} .{{ $rp }}-num { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; border-radius: 50%; font-weight: 800; font-size: 13px; color: #fff; background: linear-gradient(135deg, var(--a1), var(--a2)); }
        #{{ $modalId }} .{{ $rp }}-cond { display: flex; flex-direction: column; gap: 4px; }
        #{{ $modalId }} .{{ $rp }}-cond select { width: 100%; min-width: 0; }
        #{{ $modalId }} .{{ $rp }}-cond .{{ $rp }}-range { display: flex; gap: 4px; }
        #{{ $modalId }} .{{ $rp }}-cond .{{ $rp }}-range input { width: 50%; min-width: 0; padding-left: 8px; padding-right: 4px; }
        #{{ $modalId }} .form-control, #{{ $modalId }} .form-select { border: 1.5px solid #e4e1f7; border-radius: 12px; background-color: #fbfaff; font-size: 12.5px; font-weight: 600; color: #2b2750; }
        #{{ $modalId }} select.form-select-sm { padding-right: 24px; }
        #{{ $modalId }} .form-control:focus, #{{ $modalId }} .form-select:focus { border-color: var(--a1); background-color: #fff; box-shadow: 0 0 0 3px rgba(130, 110, 255, .18); }
        #{{ $modalId }} .input-group-text { border: 1.5px solid #e4e1f7; border-left: 0; border-radius: 0 12px 12px 0; background: #f1eeff; font-weight: 800; color: #5b4de0; }
        #{{ $modalId }} .input-group .form-control { border-radius: 12px 0 0 12px; font-size: 15px; font-weight: 800; text-align: center; }
        #{{ $modalId }} .{{ $rp }}-trend { width: 100%; min-width: 0; }
        #{{ $modalId }} .{{ $rp }}-count { display: inline-block; min-width: 40px; padding: 3px 11px; border-radius: 999px; background: #f1eeff; color: #4b3fd0; font-weight: 800; font-size: 14px; }
        #{{ $modalId }} .{{ $rp }}-skip { margin-top: 3px; }
        #{{ $modalId }} .amz-gz-del { width: 32px; height: 32px; border: 0; border-radius: 50%; background: #fff0f3; color: #ff3d77; line-height: 1; }
        #{{ $modalId }} .amz-gz-del:hover { background: #ff3d77; color: #fff; }
        #{{ $modalId }} .amz-gz-add { border: 2px dashed #c9c2ff; background: transparent; color: #5b4de0; font-weight: 800; border-radius: 999px; padding: 6px 18px; }
        #{{ $modalId }} .amz-gz-add:hover { background: #f1eeff; }
        #{{ $modalId }} .amz-gz-card { border-radius: 18px; background: #fff; border: 1.5px solid #ece9ff; padding: 12px 14px; }
        #{{ $modalId }} .modal-footer { border: 0; padding: 8px 22px 18px; gap: 8px; background: #faf9ff; }
        #{{ $modalId }} .amz-gz-btn { border-radius: 999px; padding: 8px 20px; font-weight: 800; font-size: 13px; border: 2px solid transparent; }
        #{{ $modalId }} .amz-gz-btn-ghost { background: transparent; color: #7c7a96; }
        #{{ $modalId }} .amz-gz-btn-ghost:hover { background: #f1eeff; }
        #{{ $modalId }} .amz-gz-btn-outline { background: #fff; color: #4b3fd0; border-color: #cfc8ff; }
        #{{ $modalId }} .amz-gz-btn-outline:hover { background: #f1eeff; }
        #{{ $modalId }} .amz-gz-btn-main { color: #fff; background: linear-gradient(135deg, var(--a1), var(--a2)); box-shadow: 0 8px 22px {{ $glow }}; }
        #{{ $modalId }} .amz-gz-btn-main:hover { color: #fff; filter: brightness(1.07); transform: translateY(-1px); }
        #{{ $modalId }} details summary { cursor: pointer; font-weight: 700; font-size: 12px; color: #6a67c9; }
    </style>
    <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="amz-gz-head">
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    <h5 class="amz-gz-title" id="{{ $modalId }}Label">{{ $emoji }} {{ $Word }} Rule</h5>
                    <div class="amz-gz-sub">{{ $chLabel }}: pick who qualifies, pick how much to {{ $isInc ? 'raise' : 'cut' }}, hit fill. S PRC does the rest ✨</div>
                    <div class="amz-gz-chips">
                        <span>1 · pick columns</span><span>2 · from → to (inclusive)</span><span>3 · CVR trend (optional)</span><span>4 · {{ $word }} %</span><span>top rule wins 🏆</span>
                    </div>
                </div>
                <div class="modal-body">
                    <table class="amz-gz-table" id="{{ $rp }}-table">
                        <thead>
                            <tr>
                                <th style="width:4%;text-align:center;">#</th>
                                <th style="width:16%;">Condition 1</th>
                                <th style="width:16%;">Condition 2</th>
                                <th style="width:16%;">Condition 3</th>
                                <th style="width:16%;">Condition 4</th>
                                <th style="width:10%;" title="CVR L30 vs the prior period L31-L60 (same as the CVR trend filter, within 0.1% counts as Same)">CVR trend</th>
                                <th style="width:10%;text-align:center;">{{ $Word }} %</th>
                                <th style="width:8%;text-align:center;">SKUs</th>
                                <th style="width:4%;"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                    <button type="button" class="amz-gz-add mt-1" id="{{ $rp }}-add">＋ add another rule</button>
                    <div class="amz-gz-card mt-3" id="{{ $rp }}-why-box">
                        <div class="fw-bold mb-2" style="font-size:13px;color:#2b2750;">🔍 Why is a SKU (not) filled?</div>
                        <div class="input-group input-group-sm" style="max-width:440px;">
                            <input type="text" class="form-control" id="{{ $rp }}-why-sku" placeholder="Type a SKU, e.g. CONGO 2 BLU" autocomplete="off" style="text-align:left;font-size:12.5px;font-weight:600;">
                            <button type="button" class="btn btn-sm" id="{{ $rp }}-why-btn" style="border-radius:0 12px 12px 0;background:#f1eeff;color:#4b3fd0;font-weight:800;border:1.5px solid #e4e1f7;border-left:0;">Check</button>
                        </div>
                        <div id="{{ $rp }}-why-out" class="mt-2" style="font-size:12px;"></div>
                    </div>
                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="{{ $rp }}-only-shown" checked>
                        <label class="form-check-label fw-semibold" for="{{ $rp }}-only-shown" style="font-size:13px;">Only the SKUs shown in the table (respects your filters)</label>
                    </div>
                    <details class="mt-2 mb-2">
                        <summary>How it works</summary>
                        <div class="mt-2" style="font-size:12px;color:#6b6890;" id="{{ $rp }}-note">A SKU matches a rule when it meets every condition you filled in (From / To are both inclusive, a blank side means no limit). The first matching rule from the top is used. Counts are child SKUs with INV &gt; 0 and a Price (clearance SKUs included). A rule with no condition filled in is ignored, so it can never match every SKU by accident. "Save &amp; fill S PRC" overwrites the S PRC of every matching SKU with Price {{ $isInc ? 'plus' : 'minus' }} the {{ $word }} %, rounded to a retail ending, and it never ends {{ $isInc ? 'below' : 'above' }} the current Price.</div>
                    </details>
                </div>
                <div class="modal-footer">
                    <button type="button" class="amz-gz-btn amz-gz-btn-ghost" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="amz-gz-btn amz-gz-btn-outline" id="{{ $rp }}-save">Save rules</button>
                    <button type="button" class="amz-gz-btn amz-gz-btn-main" id="{{ $rp }}-save-fill">Save &amp; fill S PRC 🚀</button>
                </div>
            </div>
        </div>
    </div>
@endif

@if($chPart === 'script' || $chPart === 'all')
(function () {
            // ---- {{ $Word }} Rule: column conditions + {{ $word }} % -> S PRC ----
            let amzDecRules = @json(\App\Http\Controllers\MarketPlace\ChannelPriceRulesController::config($chKey, $isInc ? 'inc' : 'dec'));
            /* The page's adapter (const chRuleAdapter). Missing pieces fall back to the usual Amazon-style row fields. */
            const A0 = (typeof chRuleAdapter !== 'undefined' && chRuleAdapter) ? chRuleAdapter : {};
            const A = {
                table: A0.table || function () { return (typeof table !== 'undefined') ? table : null; },
                sku: A0.sku || function (d) { return d && d['(Child) sku']; },
                isParent: A0.isParent || function (d) { return !!(d && d.is_parent_summary); },
                inv: A0.inv || function (d) { return parseFloat(d && d['INV']) || 0; },
                price: A0.price || function (d) { return parseFloat(d && d.price) || 0; },
                l30: A0.l30 || function (d) { return parseFloat(d && d['L30']) || 0; },
                cvr: A0.cvr || null,
                npft: A0.npft || null,
                nroi: A0.nroi || null,
                sold: A0.sold || null,
                trend: A0.trend || null,
                save: A0.save || null,
                applySaved: A0.applySaved || function (row, sku, price, response) {
                    const saved = (response && parseFloat(response.data) > 0) ? parseFloat(response.data) : price;
                    const upd = { SPRICE: saved, sprice: saved, has_custom_sprice: true, SPRICE_STATUS: (response && response.SPRICE_STATUS != null) ? response.SPRICE_STATUS : null };
                    if (response && response.sgpft_percent !== undefined) upd['SGPFT'] = response.sgpft_percent;
                    if (response && response.spft_percent !== undefined) { upd['Spft%'] = response.spft_percent; upd['SPFT'] = response.spft_percent; }
                    if (response && response.sroi_percent !== undefined) upd['SROI'] = response.sroi_percent;
                    if (response && response.sgroi_percent !== undefined) upd['SGROI'] = response.sgroi_percent;
                    row.update(upd);
                    try { row.reformat(); } catch (e) { /* ignore */ }
                },
                toast: A0.toast || null
            };
            function amzDecToast(type, msg) {
                if (A.toast) return A.toast(type, msg);
                if (typeof showToast === 'function') return showToast(type, msg);
                window.alert(msg);
            }
            function amzDecTable() { try { return A.table(); } catch (e) { return null; } }
            function roundToRetailPrice(price) {
                if (price < 20.99) return +price.toFixed(2);
                return +(Math.ceil(price) - 0.01).toFixed(2);
            }
            function roundToRetailPrice49(price) {
                if (price < 20.99) return +price.toFixed(2);
                return +(Math.ceil(price) - 0.51).toFixed(2);
            }
            const AMZ_DEC_COLS = [
                { key: 'dil', label: 'DIL%' },
                { key: 'cvr', label: 'CVR% (L30)' },
                { key: 'npft', label: 'NPFT%' },
                { key: 'nroi', label: 'NROI%' },
                { key: 'sold', label: 'Sold (L30)' }
            ].map(function (c) { return { key: c.key, label: c.label, na: !(c.key === 'dil' || !!A[c.key]) }; });
            /** A column this page has no data for: a rule that uses it can never match here (it is not silently ignored). */
            function amzDecColNA(key) {
                const c = AMZ_DEC_COLS.find(function (k) { return k.key === key; });
                return !c || c.na;
            }
            /** Value of a column for a row (same numbers the table columns / filters use). */
            function amzDecValue(key, d) {
                switch (key) {
                    case 'dil': { const inv = A.inv(d); return inv === 0 ? 0 : (A.l30(d) / inv) * 100; }
                    case 'cvr': return A.cvr ? (parseFloat(A.cvr(d)) || 0) : 0;
                    case 'npft': return A.npft ? (parseFloat(A.npft(d)) || 0) : 0;
                    case 'nroi': return A.nroi ? (parseFloat(A.nroi(d)) || 0) : 0;
                    case 'sold': return A.sold ? (parseFloat(A.sold(d)) || 0) : 0;
                }
                return 0;
            }
            function amzDecNum(v) {
                if (v === null || v === undefined || String(v).trim() === '') return null;
                const n = parseFloat(v);
                return isFinite(n) ? n : null;
            }
            /** Conditions of a rule that actually limit something (a column plus at least one bound). */
            function amzDecActiveConds(rule) {
                return ((rule && rule.c) || []).filter(function (c) {
                    return c && c.col && (amzDecNum(c.from) !== null || amzDecNum(c.to) !== null);
                });
            }
            /** Condition 5: CVR trend (CVR L30 vs L31-L60), '' = not used. */
            function amzDecTrend(rule) {
                const t = String((rule && rule.trend) || '');
                return (t === 'up' || t === 'down' || t === 'same') ? t : '';
            }
            /** A rule needs at least one real condition (a column with a bound, or a CVR trend). */
            function amzDecHasCondition(rule) {
                return amzDecActiveConds(rule).length > 0 || amzDecTrend(rule) !== '';
            }
            /** The column conditions only (from / to, both inclusive; 0 counts). */
            function amzDecColsMatch(rule, d) {
                return amzDecActiveConds(rule).every(function (c) {
                    if (amzDecColNA(c.col)) return false;
                    const v = amzDecValue(c.col, d);
                    const lo = amzDecNum(c.from), hi = amzDecNum(c.to);
                    return (lo === null || v >= lo) && (hi === null || v <= hi);
                });
            }
            /** The CVR trend condition only (true when the rule has none). */
            function amzDecTrendMatch(rule, d) {
                const trend = amzDecTrend(rule);
                if (!trend) return true;
                if (!A.trend) return false; // this page has no CVR trend: a rule that needs one never matches
                const t = A.trend(d);
                return t === (trend === 'same' ? 'equal' : trend);
            }
            function amzDecRuleMatches(rule, d) {
                if (!amzDecHasCondition(rule)) return false;
                return amzDecTrendMatch(rule, d) && amzDecColsMatch(rule, d);
            }
            /** SKUs whose column values are inside the rule's ranges but that are left out, and why. */
            function amzDecSkipInfo(rule) {
                const out = { noStock: 0, trend: 0 };
                if (!amzDecHasCondition(rule)) return out;
                amzDecPool().forEach(function (d) {
                    if (!d || A.isParent(d)) return;
                    const sku = String(A.sku(d) || '').trim().toUpperCase();
                    if (!sku || sku === 'PARENT' || sku.indexOf('PARENT ') === 0) return;
                    if (!amzDecColsMatch(rule, d)) return;
                    if (!amzDecEligible(d)) { out.noStock++; return; }
                    if (!amzDecTrendMatch(rule, d)) out.trend++;
                });
                return out;
            }
            function amzDecRulePct(rule) {
                const p = amzDecNum(rule && rule.pct);
                return (p !== null && p > 0 && p <= {{ $maxPct }}) ? p : null;
            }
            function amzDecEligible(d) {
                if (!d || A.isParent(d)) return false;
                const sku = String(A.sku(d) || '').trim().toUpperCase();
                if (!sku || sku === 'PARENT' || sku.indexOf('PARENT ') === 0) return false;
                if (!(A.inv(d) > 0)) return false;
                if (!(A.price(d) > 0)) return false;
                return true;
            }
            /** First rule (top to bottom, with a usable % and condition) that matches the row, as an index; -1 for none. */
            function amzDecFirstRule(rules, d, ignorePct) {
                for (let i = 0; i < rules.length; i++) {
                    if (!ignorePct && amzDecRulePct(rules[i]) === null) continue;
                    if (amzDecRuleMatches(rules[i], d)) return i;
                }
                return -1;
            }
            function amzDecPool() {
                const tb = amzDecTable();
                if (!tb || !tb.getData) return [];
                const onlyShown = $('#{{ $rp }}-only-shown').is(':checked');
                return (onlyShown ? tb.getData('active') : tb.getData('all')) || [];
            }
            /** S PRC for a row: Price minus the %, retail ending, never above the current Price. */
            function amzDecNewPrice(d, pct) {
                const original = A.price(d) || 0;
@if($isInc)
                const raw = original * (1 + pct / 100);
                if (!(raw > original + 0.005)) return null;
                let p = roundToRetailPrice(raw);
                if (!(p > original + 0.005)) p = +raw.toFixed(2);
                if (!(p > original + 0.005)) return null;
                return +p.toFixed(2);
@else
                const raw = original * (1 - pct / 100);
                if (!(raw > 0.01)) return null;
                let p = roundToRetailPrice(raw);
                if (p > original - 0.005) p = roundToRetailPrice49(raw);
                if (p > original - 0.005) p = +raw.toFixed(2);
                if (!(p > 0) || p > original - 0.005) return null;
                return +p.toFixed(2);
@endif
            }
            function amzDecEsc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
            function amzDecFmt(key, v) {
                if (key === 'sold') return String(Math.round(v * 100) / 100);
                return (Math.round(v * 100) / 100) + '%';
            }
            /** Explain, for one SKU, how every rule sees it (values, conditions passed / failed, eligibility). */
            function amzDecWhy(text) {
                const q = String(text || '').trim().toUpperCase().replace(/\s+/g, ' ');
                if (!q) return 'Type a SKU first.';
                const tb = amzDecTable();
                const all = (tb && tb.getData) ? (tb.getData('all') || []) : [];
                const norm = function (d) { return String(A.sku(d) || '').trim().toUpperCase().replace(/\s+/g, ' '); };
                let d = all.find(function (x) { return norm(x) === q; }) || all.find(function (x) { return norm(x).indexOf(q) >= 0 && !A.isParent(x); });
                if (!d) return '<span class="text-danger">No SKU like "' + amzDecEsc(text) + '" is loaded in the table.</span>';
                const rules = amzDecRead();
                const out = [];
                const inActive = ((tb.getData('active') || []).indexOf(d) >= 0);
                out.push('<b>' + amzDecEsc(A.sku(d)) + '</b> &middot; INV ' + (A.inv(d) || 0) + ' &middot; Price $' + (A.price(d) || 0).toFixed(2)
                    + ' &middot; S PRC ' + ((parseFloat(d.SPRICE) || 0) > 0 ? '$' + (parseFloat(d.SPRICE)).toFixed(2) : 'blank'));
                const probs = [];
                if (A.isParent(d)) probs.push('it is a parent row');
                if (!(A.inv(d) > 0)) probs.push('INV is 0');
                if (!(A.price(d) > 0)) probs.push('it has no Price');
                if ($('#{{ $rp }}-only-shown').is(':checked') && !inActive) probs.push('it is hidden by the current table filters and "Only fill the SKUs currently shown" is ticked');
                out.push(probs.length ? '<span class="text-danger">Skipped because ' + probs.join(', ') + '.</span>' : '<span class="text-success">Eligible.</span>');
                const trendNow = A.trend ? A.trend(d) : 'n/a';
                out.push('DIL ' + amzDecFmt('dil', amzDecValue('dil', d)) + ' &middot; CVR ' + amzDecFmt('cvr', amzDecValue('cvr', d)) + ' &middot; NPFT ' + amzDecFmt('npft', amzDecValue('npft', d))
                    + ' &middot; NROI ' + amzDecFmt('nroi', amzDecValue('nroi', d)) + ' &middot; Sold L30 ' + amzDecFmt('sold', amzDecValue('sold', d)) + ' &middot; CVR trend ' + (trendNow === 'equal' ? 'same' : trendNow));
                let winner = -1;
                rules.forEach(function (r, i) {
                    if (!amzDecHasCondition(r)) { out.push('Rule ' + (i + 1) + ': no condition filled in (ignored).'); return; }
                    const lines = [];
                    amzDecActiveConds(r).forEach(function (c) {
                        const v = amzDecValue(c.col, d);
                        const lo = amzDecNum(c.from), hi = amzDecNum(c.to);
                        const ok = !amzDecColNA(c.col) && (lo === null || v >= lo) && (hi === null || v <= hi);
                        const lab = ((AMZ_DEC_COLS.find(function (k) { return k.key === c.col; }) || {}).label || c.col) + (amzDecColNA(c.col) ? ' (not on this page, so this rule cannot match)' : '');
                        lines.push((ok ? '&#10003; ' : '<span class="text-danger">&#10007;</span> ') + lab + ' ' + amzDecFmt(c.col, v) + ' in [' + (lo === null ? '-' : lo) + ' to ' + (hi === null ? '-' : hi) + ']');
                    });
                    if (amzDecTrend(r)) {
                        const ok = amzDecTrendMatch(r, d);
                        lines.push((ok ? '&#10003; ' : '<span class="text-danger">&#10007;</span> ') + 'CVR trend is ' + (trendNow === 'equal' ? 'same' : trendNow) + ', rule needs ' + amzDecTrend(r));
                    }
                    const match = amzDecRuleMatches(r, d);
                    const pct = amzDecRulePct(r);
                    if (match && pct === null) lines.push('<span class="text-warning">matches, but no {{ $Word }} % is typed</span>');
                    if (match && pct !== null && winner < 0) { winner = i; }
                    out.push('Rule ' + (i + 1) + ' (' + (match ? '<span class="text-success">matches</span>' : '<span class="text-danger">does not match</span>') + '): ' + lines.join(' &nbsp;|&nbsp; '));
                });
                if (winner >= 0) {
                    const np = amzDecNewPrice(d, amzDecRulePct(rules[winner]));
                    out.push('<b>Rule ' + (winner + 1) + ' (' + amzDecRulePct(rules[winner]) + '% {{ $isInc ? 'on top of' : 'off' }} $' + (A.price(d) || 0).toFixed(2) + ' = $' + ((A.price(d) || 0) * (1 {{ $isInc ? '+' : '-' }} amzDecRulePct(rules[winner]) / 100)).toFixed(2) + ') would set S PRC to ' + (np === null ? 'nothing (price cannot go {{ $isInc ? 'higher' : 'lower' }})' : '$' + np.toFixed(2) + ' = ' + ((Math.abs(A.price(d) - np) / A.price(d)) * 100).toFixed(1) + '% {{ $isInc ? 'above' : 'below' }} Price, retail-rounded') + '.</b>');
                }
                return out.join('<br>');
            }
            function amzDecShowFailures(list) {
                let el = document.getElementById('{{ $rp }}-fail');
                if (el) el.remove();
                if (!list.length) return;
                el = document.createElement('div');
                el.id = '{{ $rp }}-fail';
                el.style.cssText = 'position:fixed;left:20px;bottom:20px;z-index:2100;background:#fff;border:2px solid #dc3545;border-radius:10px;padding:10px 14px;max-width:560px;max-height:50vh;overflow:auto;box-shadow:0 8px 24px rgba(0,0,0,.3);font-size:12px;';
                el.innerHTML = '<div style="display:flex;justify-content:space-between;gap:12px;font-weight:700;margin-bottom:6px;"><span style="color:#dc3545;">' + list.length + ' SKU(s) could not be saved</span><a href="#" id="{{ $rp }}-fail-x" style="text-decoration:none;color:#555;">&#10005;</a></div>'
                    + list.slice(0, 25).map(function (f) { return '<div><b>' + amzDecEsc(f.sku) + '</b>: ' + amzDecEsc(f.msg) + '</div>'; }).join('')
                    + (list.length > 25 ? '<div>... and ' + (list.length - 25) + ' more</div>' : '');
                document.body.appendChild(el);
                document.getElementById('{{ $rp }}-fail-x').addEventListener('click', function (e) { e.preventDefault(); el.remove(); });
            }
            function amzDecCounts(rules) {
                const counts = rules.map(function () { return 0; });
                amzDecPool().forEach(function (d) {
                    if (!amzDecEligible(d)) return;
                    // The preview counts the SKUs a rule matches even before its {{ $Word }} % is typed.
                    const i = amzDecFirstRule(rules, d, true);
                    if (i >= 0) counts[i]++;
                });
                return counts;
            }
            function amzDecBlankRule() {
                return { c: [{}, {}, {}, {}], trend: '', pct: '' };
            }
            function amzDecCondHtml(c, ci) {
                c = c || {};
                let opts = '<option value="">—</option>';
                AMZ_DEC_COLS.forEach(function (col) {
                    opts += '<option value="' + col.key + '"' + (c.col === col.key ? ' selected' : (col.na ? ' disabled' : '')) + '>' + col.label + (col.na ? ' (n/a on this page)' : '') + '</option>';
                });
                const v = function (x) { return (x === null || x === undefined) ? '' : x; };
                return '<td><div class="{{ $rp }}-cond" data-ci="' + ci + '">'
                    + '<select class="form-select form-select-sm {{ $rp }}-col">' + opts + '</select>'
                    + '<div class="{{ $rp }}-range">'
                    + '<input type="number" step="any" class="form-control form-control-sm {{ $rp }}-from" placeholder="from" value="' + v(c.from) + '">'
                    + '<input type="number" step="any" class="form-control form-control-sm {{ $rp }}-to" placeholder="to" value="' + v(c.to) + '">'
                    + '</div></div></td>';
            }
            function amzDecRender(rules) {
                $('#{{ $rp }}-table').toggleClass('no-trend', !A.trend);
                const $tb = $('#{{ $rp }}-table tbody').empty();
                if (!rules.length) rules = [amzDecBlankRule()];
                rules.forEach(function (r, i) {
                    const conds = (r.c || []).slice(0, 4);
                    while (conds.length < 4) conds.push({});
                    let html = '<tr><td class="{{ $rp }}-num">' + (i + 1) + '</td>';
                    conds.forEach(function (c, ci) { html += amzDecCondHtml(c, ci); });
                    const tr = amzDecTrend(r);
                    html += '<td><select class="form-select form-select-sm {{ $rp }}-trend">'
                        + '<option value="">—</option>'
                        + '<option value="up"' + (tr === 'up' ? ' selected' : '') + '>📈 Up</option>'
                        + '<option value="same"' + (tr === 'same' ? ' selected' : '') + '>😐 Same</option>'
                        + '<option value="down"' + (tr === 'down' ? ' selected' : '') + '>📉 Down</option>'
                        + '</select></td>';
                    html += '<td><div class="input-group input-group-sm"><input type="number" inputmode="decimal" min="0.01" max="{{ $maxPct }}" step="0.1" class="form-control {{ $rp }}-pct" placeholder="10" value="' + ((r.pct === null || r.pct === undefined) ? '' : r.pct) + '"><span class="input-group-text">%</span></div></td>'
                        + '<td class="text-end text-muted"><span class="{{ $rp }}-count">—</span></td>'
                        + '<td><button type="button" class="amz-gz-del {{ $rp }}-del" title="Delete this rule"><i class="fas fa-trash"></i></button></td></tr>';
                    $tb.append(html);
                });
                amzDecPaintCounts();
            }
            function amzDecRead() {
                const rules = [];
                $('#{{ $rp }}-table tbody tr').each(function () {
                    const conds = [];
                    $(this).find('.{{ $rp }}-cond').each(function () {
                        conds.push({ col: $(this).find('.{{ $rp }}-col').val() || '', from: $(this).find('.{{ $rp }}-from').val(), to: $(this).find('.{{ $rp }}-to').val() });
                    });
                    rules.push({ c: conds, trend: $(this).find('.{{ $rp }}-trend').val() || '', pct: $(this).find('.{{ $rp }}-pct').val() });
                });
                return rules;
            }
            function amzDecPaintCounts() {
                const rules = amzDecRead();
                const counts = amzDecCounts(rules);
                $('#{{ $rp }}-table tbody tr').each(function (i) {
                    const hasCond = amzDecHasCondition(rules[i]);
                    const hasPct = amzDecRulePct(rules[i]) !== null;
                    $(this).find('.{{ $rp }}-count').text(hasCond ? counts[i].toLocaleString() : '—')
                        .attr('title', !hasCond ? 'Pick at least one condition (a column with from/to, or a CVR trend)'
                            : (hasPct ? 'SKUs this rule matches' : 'SKUs this rule matches. Type a {{ $Word }} % above 0 for it to be used when filling S PRC.'))
                        .css('color', hasCond && !hasPct ? '#b45309' : '');
                    $(this).find('.{{ $rp }}-num').text(i + 1);
                });
            }
            function amzDecPaintBadge() {
                const n = (amzDecRules || []).filter(function (r) { return amzDecRulePct(r) !== null && amzDecHasCondition(r); }).length;
                $('#{{ $rp }}-rule-count').text(n).toggle(n > 0);
            }
            function amzDecSave() {
                const payload = amzDecRead();
                return $.ajax({
                    url: @json(route('channel-price-rules.save', ['channel' => $chKey, 'mode' => $isInc ? 'inc' : 'dec'])),
                    method: 'POST',
                    data: JSON.stringify({ rules: payload }),
                    contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' }
                }).then(function (res) {
                    if (!res || !res.success) return $.Deferred().reject();
                    amzDecRules = res.rules || [];
                    amzDecPaintBadge();
                    return res;
                });
            }
            function amzDecProgress(done, total, failed) {
                let el = document.getElementById('{{ $rp }}-progress');
                if (!el) {
                    el = document.createElement('div');
                    el.id = '{{ $rp }}-progress';
                    el.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:2100;background:#111827;color:#fff;border-radius:14px;padding:14px 20px;width:min(460px,92vw);box-shadow:0 12px 40px rgba(0,0,0,.45);font-size:14px;';
                    document.body.appendChild(el);
                }
                const pct = total ? Math.round(done / total * 100) : 100;
                el.innerHTML = '<div style="display:flex;justify-content:space-between;font-weight:700;margin-bottom:8px"><span><i class="fas fa-spinner fa-spin me-2"></i>Filling S PRC ({{ $Word }} Rule)</span><span>' + pct + '%</span></div>'
                    + '<div style="height:10px;background:#374151;border-radius:8px;overflow:hidden"><div style="height:100%;width:' + pct + '%;background:linear-gradient(90deg,{{ $c1 }},{{ $c2 }});transition:width .25s"></div></div>'
                    + '<div style="margin-top:8px;font-size:12px;opacity:.85">' + done + ' of ' + total + ' done' + (failed ? ' &middot; <span style="color:#fca5a5">' + failed + ' failed</span>' : '') + '. Please do not reload the page until it finishes.</div>';
            }
            /** Fill S PRC for every SKU that matches a saved rule (same save call as the {{ $Word }} button). */
            function amzDecFill(rules) {
                const rowBySku = {};
                try { amzDecTable().getRows().forEach(function (r) { const s = A.sku(r.getData()); if (s) rowBySku[s] = r; }); } catch (e) { /* ignore */ }
                if (!A.save) { amzDecToast('error', 'This page has no S PRC save hook yet.'); return; }
                const jobs = [];
                // Every SKU in the pool that is NOT filled is tallied under one reason, so the numbers add up to the Row count.
                const skipped = { noInv: [], noPrice: [], clearance: [], noRule: [], noLower: [], noRow: [] };
                let poolChildren = 0;
                amzDecPool().forEach(function (d) {
                    if (!d || A.isParent(d)) return;
                    const sku = String(A.sku(d) || '').trim();
                    const up = sku.toUpperCase();
                    if (!sku || up === 'PARENT' || up.indexOf('PARENT ') === 0) return;
                    poolChildren++;
                    if (!(A.inv(d) > 0)) { skipped.noInv.push(sku); return; }
                    if (!(A.price(d) > 0)) { skipped.noPrice.push(sku); return; }
                    const i = amzDecFirstRule(rules, d);
                    if (i < 0) { skipped.noRule.push(sku); return; }
                    const price = amzDecNewPrice(d, amzDecRulePct(rules[i]));
                    if (price === null) { skipped.noLower.push(sku); return; }
                    if (!rowBySku[A.sku(d)]) { skipped.noRow.push(sku); return; }
                    jobs.push({ sku: A.sku(d), price: price, row: rowBySku[A.sku(d)] });
                });
                const reasonLines = [];
                const addReason = function (arr, label) {
                    if (!arr.length) return;
                    reasonLines.push('  - ' + arr.length + ' ' + label + ': ' + arr.slice(0, 8).join(', ') + (arr.length > 8 ? ', ...' : ''));
                };
                addReason(skipped.noInv, 'have INV 0');
                addReason(skipped.noPrice, 'have no Price');
                addReason(skipped.noRule, 'match none of the rules (conditions / trend / missing {{ $Word }} %)');
                addReason(skipped.noLower, 'cannot get a price {{ $isInc ? 'above' : 'below' }} the current Price');
                addReason(skipped.noRow, 'were not found in the table');
                const skipTotal = poolChildren - jobs.length;
                try { console.log('[{{ $Word }} Rule] shown ' + poolChildren + ', fill ' + jobs.length + ', skipped ' + skipTotal, skipped); } catch (e) { /* ignore */ }
                if (!jobs.length) {
                    window.alert('Nothing to fill. Of the ' + poolChildren + ' SKU(s) in scope, none can be filled:\n' + reasonLines.join('\n'));
                    return;
                }
                if (!window.confirm('SKUs in scope (Row count): ' + poolChildren + '\nWill be filled: ' + jobs.length + '\nLeft out: ' + skipTotal + (skipTotal ? '\n' + reasonLines.join('\n') : '') + '\n\nFill S PRC for ' + jobs.length + ' SKU(s)? Their current S PRC is overwritten.')) return;
                let done = 0, failed = 0, next = 0;
                const failList = [];
                window._{{ $ns }}Running = true;
                amzDecProgress(0, jobs.length, 0);
                const finish = function () {
                    window._{{ $ns }}Running = false;
                    const box = document.getElementById('{{ $rp }}-progress');
                    if (box) box.remove();
                    amzDecToast(failed ? 'warning' : 'success', '{{ $Word }} Rule: S PRC filled for ' + (done - failed) + ' SKU(s)' + (failed ? ', ' + failed + ' failed' : '') + '.');
                    amzDecShowFailures(failList);
                };
                const worker = function () {
                    if (next >= jobs.length) { if (done >= jobs.length) finish(); return; }
                    const j = jobs[next++];
                    // A.save may return a jqXHR / jQuery promise or a native Promise: both are thenables.
                    let pr;
                    try { pr = Promise.resolve(A.save(j.sku, j.price, j.row)); } catch (e) { pr = Promise.reject(e); }
                    pr.then(function (response) {
                        try { A.applySaved(j.row, j.sku, j.price, response || {}); } catch (e) { console.error(e); }
                    }, function (err) {
                        failed++;
                        const xhr = (err && err.xhr) ? err.xhr : err;
                        let msg = (xhr && xhr.status) ? ('HTTP ' + xhr.status) : String((err && err.message) || 'save failed');
                        try { if (xhr && xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) msg = xhr.responseJSON.error || xhr.responseJSON.message; } catch (e) { /* ignore */ }
                        failList.push({ sku: j.sku, msg: msg });
                    }).then(function () {
                        done++;
                        amzDecProgress(done, jobs.length, failed);
                        if (done >= jobs.length) finish(); else worker();
                    });
                };
                for (let k = 0; k < Math.min(3, jobs.length); k++) worker();
            }

            $(document).ready(function () {
                amzDecPaintBadge();
                $('#{{ $rp }}-rule-btn').off('click.{{ $ns }}').on('click.{{ $ns }}', function (e) {
                    e.preventDefault();
                    amzDecRender((amzDecRules || []).map(function (r) { return JSON.parse(JSON.stringify(r)); }));
                    const el = document.getElementById('{{ $modalId }}');
                    if (el && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).show();
                });
                $('#{{ $rp }}-add').off('click.{{ $ns }}').on('click.{{ $ns }}', function () {
                    const rules = amzDecRead();
                    rules.push(amzDecBlankRule());
                    amzDecRender(rules);
                });
                $(document).off('click.{{ $ns }}del').on('click.{{ $ns }}del', '#{{ $rp }}-table .{{ $rp }}-del', function () {
                    $(this).closest('tr').remove();
                    if (!$('#{{ $rp }}-table tbody tr').length) amzDecRender([amzDecBlankRule()]);
                    amzDecPaintCounts();
                });
                $(document).off('input.{{ $ns }} change.{{ $ns }}').on('input.{{ $ns }} change.{{ $ns }}', '#{{ $rp }}-table input, #{{ $rp }}-table select, #{{ $rp }}-only-shown', amzDecPaintCounts);
                $('#{{ $rp }}-why-btn').off('click.{{ $ns }}').on('click.{{ $ns }}', function () {
                    $('#{{ $rp }}-why-out').html(amzDecWhy($('#{{ $rp }}-why-sku').val()));
                });
                $('#{{ $rp }}-why-sku').off('keydown.{{ $ns }}').on('keydown.{{ $ns }}', function (e) {
                    if (e.which === 13) { e.preventDefault(); $('#{{ $rp }}-why-btn').click(); }
                });
                $('#{{ $rp }}-save').off('click.{{ $ns }}').on('click.{{ $ns }}', function () {
                    const $b = $(this).prop('disabled', true);
                    amzDecSave().done(function () {
                        amzDecToast('success', '{{ $Word }} Rule saved.');
                        const el = document.getElementById('{{ $modalId }}');
                        if (el && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide();
                    }).fail(function () { amzDecToast('error', 'Could not save the {{ $Word }} Rule.'); }).always(function () { $b.prop('disabled', false); });
                });
                $('#{{ $rp }}-save-fill').off('click.{{ $ns }}').on('click.{{ $ns }}', function () {
                    if (window._{{ $ns }}Running) { amzDecToast('warning', 'A {{ $Word }} Rule fill is still running.'); return; }
                    const $b = $(this).prop('disabled', true);
                    amzDecSave().done(function () {
                        const el = document.getElementById('{{ $modalId }}');
                        if (el && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide();
                        amzDecFill(amzDecRules);
                    }).fail(function () { amzDecToast('error', 'Could not save the {{ $Word }} Rule.'); }).always(function () { $b.prop('disabled', false); });
                });
            });
})();
@endif
