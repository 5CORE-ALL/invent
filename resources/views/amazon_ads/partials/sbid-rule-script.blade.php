function initSbidRuleEditor(options) {
    let savedRule = {};
    const sbidModalEl = document.getElementById('amazonAdsSbidRuleModal');
    const sbidSaveBtn = document.getElementById('amazonAdsSbidRuleSaveBtn');
    const fields = sbidModalEl.querySelectorAll('input[name]');
    const error = document.getElementById('amazonAdsSbidRuleModalError');
    let ready = false;
    let loadSequence = 0;

    function amzFillSbidForm(rule) {
        fields.forEach(function (el) {
            el.value = rule[el.name] ?? '';
            el.disabled = false;
        });
        amzSbidSyncTitles();
        amzSbidPaint();
    }
    function amzSbidNum(n) {
        return (isFinite(n) ? String(parseFloat(n.toFixed(2))) : '?');
    }
    // Box titles follow the thresholds typed in the modal: "< Utilized 30" and "30 to 66 Utilized".
    function amzSbidSyncTitles() {
        var vlow = parseFloat((document.getElementById('amazonAdsSbidRuleUtilVlow') || {}).value);
        var low = parseFloat((document.getElementById('amazonAdsSbidRuleUtilLow') || {}).value);
        var high = parseFloat(document.getElementById('amazonAdsSbidRuleUtilHigh').value);
        var a = document.getElementById('amzSbidTitleVlow');
        var b = document.getElementById('amzSbidTitleBelow');
        var c = document.getElementById('amzSbidTitleAbove');
        if (a) a.textContent = '< Utilized ' + amzSbidNum(vlow);
        if (b) b.textContent = amzSbidNum(vlow) + ' to ' + amzSbidNum(low) + ' Utilized';
        if (c) c.textContent = '> ' + amzSbidNum(high) + '% Utilized';
        var panels = { vlow: a, below: b, above: c };
        Object.keys(panels).forEach(function (k) {
            var el = document.querySelector('#amazonAdsSbidRuleModal [data-amz-sbid-panel="' + k + '"] .amz-sbid-min-btn');
            var t = panels[k];
            if (el && t) {
                var min = el.closest('[data-amz-sbid-panel]').classList.contains('is-min');
                el.title = (min ? 'Maximize ' : 'Minimize ') + t.textContent;
                el.setAttribute('aria-label', el.title);
            }
        });
    }
    var amzSbidCharts = {};
    function amzSbidPos(row, key) {
        var n = parseFloat(row && row[key]);
        return isFinite(n) && n > 0 ? n : 0;
    }
    function amzSbidUtil(row, key) {
        var n = parseFloat(row && row[key]);
        if (isFinite(n)) return n;
        var bgt = parseFloat(row && (row.bgt != null && row.bgt !== '' ? row.bgt : row.campaignBudgetAmount));
        if (isFinite(bgt) && bgt > 0) return 0;
        return NaN;
    }
    function amzSbidGroups() {
        var vlow = parseFloat((document.getElementById('amazonAdsSbidRuleUtilVlow') || {}).value);
        var low = parseFloat((document.getElementById('amazonAdsSbidRuleUtilLow') || {}).value);
        var high = parseFloat((document.getElementById('amazonAdsSbidRuleUtilHigh') || {}).value);
        var vlowG = { l1: 0, l2: 0, l7: 0, avg: 0, fb: 0 };
        var below = { l1: 0, l2: 0, l7: 0, avg: 0, fb: 0 };
        var above = { l1: 0, none: 0 };
        var mid = 0;
        var sbidRows = options.rows();
        if (!sbidRows) return null;
        sbidRows.forEach(function (row) {
            var u7 = amzSbidUtil(row, 'U7%');
            var u1 = amzSbidUtil(row, 'U1%');
            if (!isFinite(u7) || !isFinite(u1) || !isFinite(vlow) || !isFinite(low) || !isFinite(high)) { mid++; return; }
            var l1 = amzSbidPos(row, 'costPerClick');
            var l2 = amzSbidPos(row, 'CPC2');
            var l7 = amzSbidPos(row, 'CPC3');
            var avg = amzSbidPos(row, 'CPCAvg');
            if (u7 < low && u1 < low) {
                // Both below the very low threshold = first box; otherwise the second box.
                var box = (u7 < vlow && u1 < vlow) ? vlowG : below;
                if (l1 > 0) box.l1++;
                else if (l2 > 0) box.l2++;
                else if (l7 > 0) box.l7++;
                else if (avg > 0) box.avg++;
                else box.fb++;
            } else if (u7 > high && u1 > high) {
                if (l1 > 0) above.l1++;
                else above.none++;
            } else {
                mid++;
            }
        });
        return { vlow: vlowG, below: below, above: above, mid: mid };
    }
    function amzSbidPaintColumn(key, rows) {
        var legend = document.getElementById('amz-sbid-leg-' + key);
        var canvas = document.getElementById('amz-sbid-chart-' + key);
        var total = rows.reduce(function (s, r) { return s + r.n; }, 0);
        if (legend) {
            var head = '<div class="amz-sbid-leg-head"><span></span><span></span><span>Count</span><span>%</span></div>';
            legend.innerHTML = head + rows.map(function (r) {
                var pct = total > 0 ? Math.round((r.n / total) * 100) : 0;
                return '<div class="amz-sbid-leg-row"><span class="amz-sbid-swatch" style="background:' + r.color + '"></span><span>' + options.escape(r.label) + '</span><strong>' + r.n + '</strong><span class="amz-sbid-leg-pct">' + pct + '%</span>' + (options.historyDot && r.hid ? options.historyDot(key, r) : '') + '</div>';
            }).join('') + '<div class="amz-sbid-leg-row amz-sbid-leg-total"><span></span><span>Sum</span><strong>' + total.toLocaleString('en-US') + '</strong><span class="amz-sbid-leg-pct">' + (total > 0 ? '100%' : '0%') + '</span></div>';
        }
        if (!canvas || typeof Chart === 'undefined' || !sbidModalEl.classList.contains('show')) return;
        if (amzSbidCharts[key]) { try { amzSbidCharts[key].destroy(); } catch (e) {} amzSbidCharts[key] = null; }
        amzSbidCharts[key] = new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: rows.map(function (r) { return r.label; }),
                datasets: [{
                    data: rows.map(function (r) { return r.n; }),
                    backgroundColor: rows.map(function (r) { return r.color; }),
                    borderWidth: 0,
                    borderRadius: 4,
                    maxBarThickness: 36
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { display: false, grid: { display: false } },
                    y: { display: false, beginAtZero: true, grid: { display: false } }
                }
            }
        });
    }
    function amzSbidAvgAddLabel() {
        var el = document.getElementById('amazonAdsSbidRuleAvgCpcAdd');
        var n = parseFloat(el && el.value !== '' ? el.value : savedRule.avg_cpc_add);
        if (!isFinite(n)) n = 0.10;
        var txt = n.toFixed(2);
        var sub = document.getElementById('amazonAdsSbidAvgAddText');
        if (sub) sub.textContent = txt;
        return txt;
    }
    function amzSbidVlowAvgAddLabel() {
        var el = document.getElementById('amazonAdsSbidRuleVlowAvgCpcAdd');
        var n = parseFloat(el && el.value !== '' ? el.value : savedRule.vlow_avg_cpc_add);
        if (!isFinite(n)) n = 0.10;
        return n.toFixed(2);
    }
    function amzSbidPaintWaiting() {
        ['vlow', 'below', 'mid', 'above'].forEach(function (key) {
            var legend = document.getElementById('amz-sbid-leg-' + key);
            if (legend) {
                legend.innerHTML = '<div class="amz-sbid-leg-row"><span class="spinner-border spinner-border-sm text-primary" role="status"></span><span>Counting campaigns…</span></div>';
            }
            if (amzSbidCharts[key]) { try { amzSbidCharts[key].destroy(); } catch (e) {} amzSbidCharts[key] = null; }
        });
    }
    function amzSbidPaint() {
        if (!ready) return;
        var g = amzSbidGroups();
        if (!g) { amzSbidPaintWaiting(); document.getElementById('amazonAdsSbidSumAll').textContent = '…'; return; }
        var sumAll = g.vlow.l1 + g.vlow.l2 + g.vlow.l7 + g.vlow.avg + g.vlow.fb
            + g.below.l1 + g.below.l2 + g.below.l7 + g.below.avg + g.below.fb + g.mid + g.above.l1 + g.above.none;
        document.getElementById('amazonAdsSbidSumAll').textContent = sumAll.toLocaleString('en-US');
        amzSbidPaintColumn('vlow', [
            { hid: 'vlow_l1', label: '× L1', n: g.vlow.l1, color: '#7c3aed' },
            { hid: 'vlow_l2', label: '× L2', n: g.vlow.l2, color: '#2563eb' },
            { hid: 'vlow_l7', label: '× L7', n: g.vlow.l7, color: '#16a34a' },
            { hid: 'vlow_avg', label: 'Avg + ' + amzSbidVlowAvgAddLabel(), n: g.vlow.avg, color: '#f59e0b' },
            { hid: 'vlow_fb', label: 'Fallback', n: g.vlow.fb, color: '#94a3b8' }
        ]);
        amzSbidPaintColumn('below', [
            { hid: 'below_l1', label: '× L1', n: g.below.l1, color: '#7c3aed' },
            { hid: 'below_l2', label: '× L2', n: g.below.l2, color: '#2563eb' },
            { hid: 'below_l7', label: '× L7', n: g.below.l7, color: '#16a34a' },
            { hid: 'below_avg', label: 'Avg + ' + amzSbidAvgAddLabel(), n: g.below.avg, color: '#f59e0b' },
            { hid: 'below_fb', label: 'Fallback', n: g.below.fb, color: '#94a3b8' }
        ]);
        amzSbidPaintColumn('mid', [
            { hid: 'mid', label: 'Between', n: g.mid, color: '#16a34a' }
        ]);
        amzSbidPaintColumn('above', [
            { hid: 'above_l1', label: '× L1', n: g.above.l1, color: '#ec4899' },
            { hid: 'above_none', label: 'No L1', n: g.above.none, color: '#dc2626' }
        ]);
        if (options.onCounts) options.onCounts(g);
    }
    sbidModalEl.addEventListener('show.bs.modal', async function () {
        const sequence = ++loadSequence;
        ready = false;
        sbidSaveBtn.disabled = true;
        fields.forEach(el => { el.disabled = true; el.value = ''; });
        error.classList.add('d-none');
        document.getElementById('amazonAdsSbidSumAll').textContent = '…';
        amzSbidPaintWaiting();
        try {
            const response = await fetch(options.ruleUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const body = await response.json();
            if (sequence !== loadSequence) return;
            if (!response.ok || !body.rule) throw new Error();
            savedRule = body.rule;
            options.onRule?.(savedRule);
            ready = true;
            amzFillSbidForm(body.rule);
            sbidSaveBtn.disabled = false;
        } catch {
            if (sequence !== loadSequence) return;
            ready = false;
            sbidModalEl.querySelectorAll('.amz-sbid-legend').forEach(el => { el.textContent = ''; });
            error.textContent = 'Could not load the SBID rule. Close and reopen to retry.';
            error.classList.remove('d-none');
        }
    });
    sbidModalEl.addEventListener('shown.bs.modal', function () {
        amzSbidPaint();
        if (options.loadRows) options.loadRows().then(amzSbidPaint);
    });
    ['amazonAdsSbidRuleUtilVlow', 'amazonAdsSbidRuleUtilLow', 'amazonAdsSbidRuleUtilHigh', 'amazonAdsSbidRuleAvgCpcAdd', 'amazonAdsSbidRuleVlowAvgCpcAdd'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('input', function () { amzSbidSyncTitles(); amzSbidPaint(); });
    });
    (function () {
        var minKey = options.minKey;
        function minSet() {
            try {
                var raw = JSON.parse(localStorage.getItem(minKey) || '[]');
                return new Set(Array.isArray(raw) ? raw : []);
            } catch (e) { return new Set(); }
        }
        function saveMin(set) {
            try { localStorage.setItem(minKey, JSON.stringify(Array.from(set))); } catch (e) {}
        }
        function paintMin() {
            var min = minSet();
            document.querySelectorAll('#amazonAdsSbidRuleModal [data-amz-sbid-panel]').forEach(function (el) {
                var on = min.has(el.getAttribute('data-amz-sbid-panel'));
                el.classList.toggle('is-min', on);
                var btn = el.querySelector('.amz-sbid-min-btn');
                if (!btn) return;
                var title = (el.querySelector('.amz-sbid-title') || {}).textContent || 'rule';
                btn.textContent = on ? '+' : '−';
                btn.title = (on ? 'Maximize ' : 'Minimize ') + title.trim();
                btn.setAttribute('aria-label', btn.title);
            });
            Object.keys(amzSbidCharts).forEach(function (k) {
                if (amzSbidCharts[k]) { try { amzSbidCharts[k].resize(); } catch (e) {} }
            });
        }
        document.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest ? e.target.closest('#amazonAdsSbidRuleModal .amz-sbid-min-btn') : null;
            if (btn) {
                e.preventDefault();
                e.stopPropagation();
                var col = btn.closest('[data-amz-sbid-panel]');
                if (!col) return;
                var min = minSet();
                var key = col.getAttribute('data-amz-sbid-panel');
                if (min.has(key)) min.delete(key); else min.add(key);
                saveMin(min);
                paintMin();
                return;
            }
            var collapsed = e.target && e.target.closest ? e.target.closest('#amazonAdsSbidRuleModal .amz-sbid-col.is-min') : null;
            if (!collapsed) return;
            var min = minSet();
            min.delete(collapsed.getAttribute('data-amz-sbid-panel'));
            saveMin(min);
            paintMin();
        });
        paintMin();
    })();
    sbidSaveBtn.addEventListener('click', async function () {
        if (!ready || sbidSaveBtn.disabled) return;
        error.classList.add('d-none');
        const payload = {};
        for (const field of fields) {
            if (!Number.isFinite(field.valueAsNumber)) {
                error.textContent = 'All SBID rule fields must be numeric.';
                error.classList.remove('d-none');
                return;
            }
            payload[field.name] = field.valueAsNumber;
        }
        sbidSaveBtn.disabled = true;
        try {
            const response = await fetch(options.ruleUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': options.csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(payload)
            });
            const body = await response.json();
            if (!response.ok || !body.rule) {
                error.textContent = body.message || 'Could not save the SBID rule.';
                error.classList.remove('d-none');
                return;
            }
            savedRule = body.rule;
            options.onRule?.(savedRule);
            bootstrap.Modal.getInstance(sbidModalEl)?.hide();
            await options.refresh();
            options.afterRefresh?.();
        } catch {
            error.textContent = 'Network or server error.';
            error.classList.remove('d-none');
        } finally {
            sbidSaveBtn.disabled = !ready;
        }
    });

    return amzSbidPaint;
}
