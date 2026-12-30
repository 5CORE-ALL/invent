{{-- Decrease Rule / Increase Rule: saved rules (up to 4 column conditions + a CVR trend + a %) that fill the S PRC column. Pass amzRuleMode = dec | inc. Parts: buttons, modals, script. --}}
@php
    $amazonDecRulePart = $amazonDecRulePart ?? 'all';
    $isInc = ($amzRuleMode ?? 'dec') === 'inc';
    $rp = $isInc ? 'amz-inc' : 'amz-dec';
    $ns = $isInc ? 'amzinc' : 'amzdec';
    $modalId = $isInc ? 'amzIncRuleModal' : 'amzDecRuleModal';
    $Word = $isInc ? 'Increase' : 'Decrease';
    $word = $isInc ? 'increase' : 'decrease';
    $maxPct = $isInc ? 500 : 100;
    $c1 = $isInc ? '#00c48c' : '#ff3d77';
    $c2 = $isInc ? '#3d8bff' : '#ff8a3d';
@endphp

@if($amazonDecRulePart === 'buttons' || $amazonDecRulePart === 'all')
                    @include('partials.price-rule-drawer', ['priceRuleUiPart' => 'button'])
@endif

@if($amazonDecRulePart === 'modals' || $amazonDecRulePart === 'all')
    @include('partials.price-rule-drawer', ['priceRuleUiPart' => 'modal'])
@endif

@if($amazonDecRulePart === 'script' || $amazonDecRulePart === 'all')
(function () {
            // ---- {{ $Word }} Rule: column conditions + {{ $word }} % -> S PRC ----
            let amzDecRules = @json($isInc ? \App\Http\Controllers\MarketPlace\OverallAmazonController::amazonIncreaseRulesConfig() : \App\Http\Controllers\MarketPlace\OverallAmazonController::amazonDecreaseRulesConfig());
            const AMZ_DEC_COLS = [
                { key: 'dil', label: 'DIL%' },
                { key: 'cvr', label: 'CVR% (L30)' },
                { key: 'npft', label: 'NPFT%' },
                { key: 'nroi', label: 'NROI%' },
                { key: 'sold', label: 'A L30 (sold)' }
            ];
            /** Value of a column for a row (same numbers the table columns / filters use). */
            function amzDecValue(key, d) {
                switch (key) {
                    case 'dil': { const inv = parseFloat(d['INV']) || 0; return inv === 0 ? 0 : ((parseFloat(d['L30']) || 0) / inv) * 100; }
                    case 'cvr': return amazonRowCvrL30(d);
                    case 'npft': return parseFloat(amazonRowNpftPct(d)) || 0;
                    case 'nroi': return parseFloat(amazonRowNroiPct(d)) || 0;
                    case 'sold': return parseFloat(d['A_L30']) || 0;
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
                    const v = amzDecValue(c.col, d);
                    const lo = amzDecNum(c.from), hi = amzDecNum(c.to);
                    return (lo === null || v >= lo) && (hi === null || v <= hi);
                });
            }
            /** The CVR trend condition only (true when the rule has none). */
            function amzDecTrendMatch(rule, d) {
                const trend = amzDecTrend(rule);
                if (!trend) return true;
                const t = (typeof amazonCvrTrend === 'function') ? amazonCvrTrend(d, 0.1) : null;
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
                    if (!d || d.is_parent_summary) return;
                    const sku = String(d['(Child) sku'] || '').trim().toUpperCase();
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
                if (!d || d.is_parent_summary) return false;
                const sku = String(d['(Child) sku'] || '').trim().toUpperCase();
                if (!sku || sku === 'PARENT' || sku.indexOf('PARENT ') === 0) return false;
                if (!(parseFloat(d['INV']) > 0)) return false;
                if (!(parseFloat(d.price) > 0)) return false;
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
                if (!table || !table.getData) return [];
                const onlyShown = $('#{{ $rp }}-only-shown').is(':checked');
                return (onlyShown ? table.getData('active') : table.getData('all')) || [];
            }
            /** S PRC for a row: Price minus the %, retail ending, never above the current Price. */
            function amzDecNewPrice(d, pct) {
                const original = parseFloat(d.price) || 0;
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
                const all = (table && table.getData) ? (table.getData('all') || []) : [];
                const norm = function (d) { return String(d['(Child) sku'] || '').trim().toUpperCase().replace(/\s+/g, ' '); };
                let d = all.find(function (x) { return norm(x) === q; }) || all.find(function (x) { return norm(x).indexOf(q) >= 0 && !x.is_parent_summary; });
                if (!d) return '<span class="text-danger">No SKU like "' + amzDecEsc(text) + '" is loaded in the table.</span>';
                const rules = amzDecRead();
                const out = [];
                const inActive = ((table.getData('active') || []).indexOf(d) >= 0);
                out.push('<b>' + amzDecEsc(d['(Child) sku']) + '</b> &middot; INV ' + (parseFloat(d['INV']) || 0) + ' &middot; Price $' + (parseFloat(d.price) || 0).toFixed(2)
                    + ' &middot; S PRC ' + ((parseFloat(d.SPRICE) || 0) > 0 ? '$' + (parseFloat(d.SPRICE)).toFixed(2) : 'blank'));
                const probs = [];
                if (d.is_parent_summary) probs.push('it is a parent row');
                if (!(parseFloat(d['INV']) > 0)) probs.push('INV is 0');
                if (!(parseFloat(d.price) > 0)) probs.push('it has no Price');
                if ($('#{{ $rp }}-only-shown').is(':checked') && !inActive) probs.push('it is hidden by the current table filters and "Only fill the SKUs currently shown" is ticked');
                out.push(probs.length ? '<span class="text-danger">Skipped because ' + probs.join(', ') + '.</span>' : '<span class="text-success">Eligible.</span>');
                const trendNow = (typeof amazonCvrTrend === 'function') ? amazonCvrTrend(d, 0.1) : '?';
                out.push('DIL ' + amzDecFmt('dil', amzDecValue('dil', d)) + ' &middot; CVR ' + amzDecFmt('cvr', amzDecValue('cvr', d)) + ' &middot; NPFT ' + amzDecFmt('npft', amzDecValue('npft', d))
                    + ' &middot; NROI ' + amzDecFmt('nroi', amzDecValue('nroi', d)) + ' &middot; A L30 ' + amzDecFmt('sold', amzDecValue('sold', d)) + ' &middot; CVR trend ' + (trendNow === 'equal' ? 'same' : trendNow));
                let winner = -1;
                rules.forEach(function (r, i) {
                    if (!amzDecHasCondition(r)) { out.push('Rule ' + (i + 1) + ': no condition filled in (ignored).'); return; }
                    const lines = [];
                    amzDecActiveConds(r).forEach(function (c) {
                        const v = amzDecValue(c.col, d);
                        const lo = amzDecNum(c.from), hi = amzDecNum(c.to);
                        const ok = (lo === null || v >= lo) && (hi === null || v <= hi);
                        const lab = (AMZ_DEC_COLS.find(function (k) { return k.key === c.col; }) || {}).label || c.col;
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
                    out.push('<b>Rule ' + (winner + 1) + ' (' + amzDecRulePct(rules[winner]) + '% {{ $isInc ? 'on top of' : 'off' }} $' + (parseFloat(d.price) || 0).toFixed(2) + ' = $' + ((parseFloat(d.price) || 0) * (1 {{ $isInc ? '+' : '-' }} amzDecRulePct(rules[winner]) / 100)).toFixed(2) + ') would set S PRC to ' + (np === null ? 'nothing (price cannot go {{ $isInc ? 'higher' : 'lower' }})' : '$' + np.toFixed(2) + ' = ' + ((Math.abs(parseFloat(d.price) - np) / parseFloat(d.price)) * 100).toFixed(1) + '% {{ $isInc ? 'above' : 'below' }} Price, retail-rounded') + '.</b>');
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
                    opts += '<option value="' + col.key + '"' + (c.col === col.key ? ' selected' : '') + '>' + col.label + '</option>';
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
                    url: @json(route($isInc ? 'amazon.increase-rules.save' : 'amazon.decrease-rules.save')),
                    method: 'POST',
                    data: JSON.stringify({ rules: payload }),
                    contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': (typeof amzPefCsrf === 'function' ? amzPefCsrf() : $('meta[name="csrf-token"]').attr('content')), 'Accept': 'application/json' }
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
                try { table.getRows().forEach(function (r) { const s = r.getData()['(Child) sku']; if (s) rowBySku[s] = r; }); } catch (e) { /* ignore */ }
                const jobs = [];
                // Every SKU in the pool that is NOT filled is tallied under one reason, so the numbers add up to the Row count.
                const skipped = { noInv: [], noPrice: [], clearance: [], noRule: [], noLower: [], noRow: [] };
                let poolChildren = 0;
                amzDecPool().forEach(function (d) {
                    if (!d || d.is_parent_summary) return;
                    const sku = String(d['(Child) sku'] || '').trim();
                    const up = sku.toUpperCase();
                    if (!sku || up === 'PARENT' || up.indexOf('PARENT ') === 0) return;
                    poolChildren++;
                    if (!(parseFloat(d['INV']) > 0)) { skipped.noInv.push(sku); return; }
                    if (!(parseFloat(d.price) > 0)) { skipped.noPrice.push(sku); return; }
                    const i = amzDecFirstRule(rules, d);
                    if (i < 0) { skipped.noRule.push(sku); return; }
                    const price = amzDecNewPrice(d, amzDecRulePct(rules[i]));
                    if (price === null) { skipped.noLower.push(sku); return; }
                    if (!rowBySku[d['(Child) sku']]) { skipped.noRow.push(sku); return; }
                    jobs.push({ sku: d['(Child) sku'], price: price, row: rowBySku[d['(Child) sku']] });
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
                    showToast(failed ? 'warning' : 'success', '{{ $Word }} Rule: S PRC filled for ' + (done - failed) + ' SKU(s)' + (failed ? ', ' + failed + ' failed' : '') + '.');
                    amzDecShowFailures(failList);
                };
                const worker = function () {
                    if (next >= jobs.length) { if (done >= jobs.length) finish(); return; }
                    const j = jobs[next++];
                    amazonPersistClearThenSave(j.sku, j.price, j.row).done(function (response) {
                        const savedPrice = (response && parseFloat(response.data) > 0) ? parseFloat(response.data) : j.price;
                        const upd = { SPRICE: savedPrice, has_custom_sprice: true, SPRICE_STATUS: (response && response.SPRICE_STATUS != null) ? response.SPRICE_STATUS : null };
                        if (response && response.sgpft_percent !== undefined) upd['SGPFT'] = response.sgpft_percent;
                        if (response && response.spft_percent !== undefined) upd['Spft%'] = response.spft_percent;
                        if (response && response.sroi_percent !== undefined) upd['SROI'] = response.sroi_percent;
                        if (response && response.sgroi_percent !== undefined) upd['SGROI'] = response.sgroi_percent;
                        j.row.update(upd);
                        try { j.row.reformat(); } catch (e) { /* ignore */ }
                    }).fail(function (xhr) {
                        failed++;
                        let msg = 'HTTP ' + ((xhr && xhr.status) || '?');
                        try { if (xhr && xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) msg = xhr.responseJSON.error || xhr.responseJSON.message; } catch (e) { /* ignore */ }
                        failList.push({ sku: j.sku, msg: msg });
                    }).always(function () {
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
                        showToast('success', '{{ $Word }} Rule saved.');
                        const el = document.getElementById('{{ $modalId }}');
                        if (el && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide();
                    }).fail(function () { showToast('error', 'Could not save the {{ $Word }} Rule.'); }).always(function () { $b.prop('disabled', false); });
                });
                $('#{{ $rp }}-save-fill').off('click.{{ $ns }}').on('click.{{ $ns }}', function () {
                    if (window._{{ $ns }}Running) { showToast('warning', 'A {{ $Word }} Rule fill is still running.'); return; }
                    const $b = $(this).prop('disabled', true);
                    amzDecSave().done(function () {
                        const el = document.getElementById('{{ $modalId }}');
                        if (el && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide();
                        amzDecFill(amzDecRules);
                    }).fail(function () { showToast('error', 'Could not save the {{ $Word }} Rule.'); }).always(function () { $b.prop('disabled', false); });
                });
            });
})();
@endif
