{{-- Shared INV history dots and chart for marketplace analytics pages. --}}
<div class="modal fade" id="analyticsInvChartModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="analyticsInvChartTitle">INV history</h5>
                <select id="analyticsInvChartDays" class="form-select form-select-sm ms-auto me-2" style="width: auto;">
                    <option value="7">L7</option>
                    <option value="30" selected>L30</option>
                    <option value="60">L60</option>
                    <option value="0">Lifetime</option>
                </select>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="analyticsInvChartLoading" class="text-muted small" style="display:none;">Loading INV history…</div>
                <div id="analyticsInvChartEmpty" class="text-muted small" style="display:none;">No INV history for this SKU.</div>
                <div style="height: 320px;">
                    <canvas id="analyticsInvChartCanvas"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.__analyticsInvHistoryReady) return;
    window.__analyticsInvHistoryReady = true;

    var prevBySku = null;
    var prevLoading = null;
    var chart = null;
    var currentSku = '';
    var applying = false;

    function normSku(sku) {
        return String(sku || '')
            .replace(/\u00A0/g, ' ')
            .replace(/[-\u2010-\u2015_]+/g, ' ')
            .replace(/\s+/g, ' ')
            .trim()
            .toUpperCase();
    }

    function countColor(current, previous) {
        if (previous == null || previous === '' || !isFinite(Number(previous))) return '#ffc107';
        var cur = Math.round(Number(current) || 0);
        var prev = Math.round(Number(previous));
        if (cur > prev) return '#28a745';
        if (cur < prev) return '#dc3545';
        return '#ffc107';
    }

    function countTitle(current, previous) {
        var cur = Math.round(Number(current) || 0);
        if (previous == null || previous === '' || !isFinite(Number(previous))) {
            return 'View INV chart';
        }
        var prev = Math.round(Number(previous));
        if (cur > prev) return 'INV up vs previous (' + prev + ' → ' + cur + ')';
        if (cur < prev) return 'INV down vs previous (' + prev + ' → ' + cur + ')';
        return 'INV same as previous (' + cur + ')';
    }

    function loadPrev() {
        if (prevBySku) return Promise.resolve(prevBySku);
        if (prevLoading) return prevLoading;
        prevLoading = fetch('/analytics-inv-prev', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : {}; })
            .then(function (data) {
                prevBySku = data && typeof data === 'object' ? data : {};
                return prevBySku;
            })
            .catch(function () {
                prevBySku = {};
                return prevBySku;
            });
        return prevLoading;
    }

    function tableForRow(rowEl) {
        var tableEl = rowEl.closest('.tabulator');
        if (!tableEl || typeof Tabulator === 'undefined' || typeof Tabulator.findTable !== 'function') return null;
        var found = Tabulator.findTable(tableEl);
        return found && found[0] ? found[0] : null;
    }

    function rowData(rowEl) {
        var table = tableForRow(rowEl);
        if (!table || typeof table.getRow !== 'function') return null;
        try {
            var row = table.getRow(rowEl);
            return row ? row.getData() : null;
        } catch (e) {
            return null;
        }
    }

    function skuFromData(data, rowEl) {
        if (data) {
            var keys = ['(Child) sku', 'sku', 'SKU', 'Sku', 'child_sku', 'seller_sku'];
            for (var i = 0; i < keys.length; i++) {
                if (data[keys[i]]) return String(data[keys[i]]).trim();
            }
        }
        var skuCell = rowEl.querySelector('.tabulator-cell[tabulator-field="(Child) sku"], .tabulator-cell[tabulator-field="sku"], .tabulator-cell[tabulator-field="SKU"]');
        return skuCell ? String(skuCell.textContent || '').trim() : '';
    }

    function isParentRow(data, sku) {
        if (data) {
            if (data.is_parent || data.isParent) return true;
            var parent = String(data.Parent || data.parent || '');
            if (parent.toUpperCase().indexOf('PARENT') === 0) return true;
        }
        return /^PARENT\b/i.test(String(sku || ''));
    }

    function invValue(data, cell) {
        if (data) {
            if (data.shopify_inv != null && data.shopify_inv !== '') return data.shopify_inv;
            if (data.INV != null && data.INV !== '') return data.INV;
            if (data.inv != null && data.inv !== '') return data.inv;
            if (data.inventory != null && data.inventory !== '') return data.inventory;
        }
        var text = String(cell.textContent || '').replace(/[^\d.-]/g, '');
        return text === '' ? 0 : text;
    }

    function invCell(rowEl) {
        return rowEl.querySelector('.tabulator-cell[tabulator-field="shopify_inv"]')
            || rowEl.querySelector('.tabulator-cell[tabulator-field="INV"], .tabulator-cell[tabulator-field="inv"], .tabulator-cell[tabulator-field="inventory"]');
    }

    function applyDots() {
        if (applying || !prevBySku) return;
        applying = true;
        try {
            document.querySelectorAll('.tabulator-row').forEach(function (rowEl) {
                var cell = invCell(rowEl);
                if (!cell) return;
                if (cell.querySelector('[data-metric="inv"]')) return;
                var data = rowData(rowEl);
                var sku = skuFromData(data, rowEl);
                if (!sku || isParentRow(data, sku)) return;
                var current = invValue(data, cell);
                var previous = prevBySku[normSku(sku)];
                var color = countColor(current, previous);
                var title = countTitle(current, previous);
                var existing = cell.querySelector('.analytics-inv-chart');
                if (existing) {
                    existing.setAttribute('data-sku', sku);
                    existing.setAttribute('title', title + ' — click for INV history');
                    var span = existing.querySelector('span');
                    if (span) span.style.background = color;
                    return;
                }
                cell.querySelectorAll('span[title*="prior"], span[title*="INV"]').forEach(function (el) {
                    if (el.closest('.analytics-inv-chart')) return;
                    if (el.style && el.style.borderRadius === '50%') el.remove();
                });
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-sm p-0 analytics-inv-chart align-middle';
                btn.setAttribute('data-sku', sku);
                btn.setAttribute('title', title + ' — click for INV history');
                btn.style.cssText = 'border:none;background:none;cursor:pointer;padding:0 2px;line-height:1;vertical-align:middle;margin-left:3px;';
                btn.innerHTML = '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:' + color + ';"></span>';
                var wrap = cell.querySelector('span') || cell;
                wrap.appendChild(btn);
            });
        } finally {
            applying = false;
        }
    }

    function ensureChartJs() {
        if (typeof Chart !== 'undefined') return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
            s.onload = resolve;
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    function invCountColor(values, i) {
        if (i === 0 || values[i - 1] == null) return '#ffc107';
        var cur = Number(values[i]);
        var prev = Number(values[i - 1]);
        if (cur > prev) return '#28a745';
        if (cur < prev) return '#dc3545';
        return '#ffc107';
    }

    function renderChart(rows) {
        var canvas = document.getElementById('analyticsInvChartCanvas');
        var empty = document.getElementById('analyticsInvChartEmpty');
        if (!canvas) return;
        if (!rows || !rows.length) {
            if (chart) {
                chart.data.labels = [];
                chart.data.datasets[0].data = [];
                chart.update();
            }
            if (empty) empty.style.display = '';
            return;
        }
        if (empty) empty.style.display = 'none';
        var labels = rows.map(function (r) { return r.date_formatted || r.date; });
        var values = rows.map(function (r) { return Number(r.inv) || 0; });
        var colors = values.map(function (v, i) { return invCountColor(values, i); });
        if (!chart) {
            chart = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'INV',
                        data: values,
                        borderColor: '#795548',
                        backgroundColor: 'rgba(121,85,72,0.1)',
                        pointBackgroundColor: colors,
                        pointBorderColor: colors,
                        pointRadius: 4,
                        tension: 0.15,
                        fill: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: true },
                        tooltip: {
                            callbacks: {
                                label: function (ctx) { return 'INV: ' + Math.round(ctx.parsed.y || 0); }
                            }
                        }
                    },
                    scales: {
                        y: {
                            ticks: { callback: function (v) { return Math.round(v); } }
                        }
                    }
                }
            });
            return;
        }
        chart.data.labels = labels;
        chart.data.datasets[0].data = values;
        chart.data.datasets[0].pointBackgroundColor = colors;
        chart.data.datasets[0].pointBorderColor = colors;
        chart.update();
    }

    function openChart(sku) {
        currentSku = sku;
        var title = document.getElementById('analyticsInvChartTitle');
        if (title) title.textContent = sku + ' · INV history';
        var daysEl = document.getElementById('analyticsInvChartDays');
        var days = daysEl ? daysEl.value : '30';
        var loading = document.getElementById('analyticsInvChartLoading');
        var empty = document.getElementById('analyticsInvChartEmpty');
        if (loading) loading.style.display = '';
        if (empty) empty.style.display = 'none';
        var modalEl = document.getElementById('analyticsInvChartModal');
        if (modalEl && window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
        ensureChartJs()
            .then(function () {
                return fetch('/analytics-inv-history?days=' + encodeURIComponent(days) + '&sku=' + encodeURIComponent(sku), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                });
            })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (rows) {
                if (loading) loading.style.display = 'none';
                renderChart(Array.isArray(rows) ? rows : []);
            })
            .catch(function () {
                if (loading) loading.style.display = 'none';
                if (empty) empty.style.display = '';
            });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.analytics-inv-chart');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        openChart(btn.getAttribute('data-sku') || '');
    }, true);

    var daysEl = document.getElementById('analyticsInvChartDays');
    if (daysEl) {
        daysEl.addEventListener('change', function () {
            if (currentSku) openChart(currentSku);
        });
    }

    function start() {
        loadPrev().then(function () {
            applyDots();
            var tries = 0;
            var timer = setInterval(function () {
                applyDots();
                tries += 1;
                if (tries > 40) clearInterval(timer);
            }, 500);
            var observer = new MutationObserver(function () { applyDots(); });
            observer.observe(document.body, { childList: true, subtree: true });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
</script>
