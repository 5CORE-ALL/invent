{{--
    O-Due rolling history (Task Summary).

    Opened from the small red dot beside each O-Due number (one member) and from the dot in the O-Due
    column header (all members the viewer can see). Data comes from task_overdue_readings /
    task_overdue_history (hourly tasks:snapshot-overdue job and page visits), route tasks.overdueHistory.

    Same layout as the standard "Rolling History" graphs (Y Done / Y Time, eBay / channel badges): full-width
    blue header, range select, line chart with trend-coloured points, value labels, day-on-day change, dashed
    median line and a Now / Avg (Sundays excluded) / Highest / Median / Lowest side panel.

    Dots with data-metric="tat" / "etc_p" (TAT and ETC P columns) open the same graph on task_metric_history
    (route tasks.metricHistory).

    Overdue is a count at a point in time (not a daily total), so one value per day is plotted: the last
    reading of that day, and Sundays are left out. Fewer overdue is better, so the trend colours are the other way round from Y Done:
    down is green, up is red.
--}}
@include('partials.lazy-chart-js')
<style>
    .ts-overdue-hist-dot {
        display: inline-block;
        width: 6px;
        height: 6px;
        min-width: 6px;
        margin-right: 0.2rem;
        border-radius: 50%;
        background: #dc2626;
        cursor: pointer;
        vertical-align: middle;
        transition: transform 0.15s ease;
    }
    .ts-overdue-hist-dot:hover {
        transform: scale(1.35);
    }
    .ts-overdue-hist-dot:focus-visible {
        outline: 2px solid #dc2626;
        outline-offset: 2px;
    }
    /* O-Due trend arrow: red up = more overdue than the last saved day, green down = fewer. */
    .ts-overdue-trend {
        margin-left: 0.15rem;
        font-size: 1rem;
        font-weight: 800;
        vertical-align: middle;
    }
    .ts-overdue-trend.is-up {
        color: #dc2626;
    }
    .ts-overdue-trend.is-down {
        color: #16a34a;
    }
    #taskSummaryOverdueHistoryModal.modal {
        --tz-modal-width: 100%;
        --tz-modal-margin: 0.5rem 0;
        padding-left: 0 !important;
        padding-right: 0 !important;
        z-index: 10800;
    }
    #taskSummaryOverdueHistoryModal .modal-dialog { width: 100% !important; max-width: none !important; margin: 0.5rem 0 0 0 !important; }
    #taskSummaryOverdueHistoryModal .modal-content { border-radius: 0; width: 100%; max-width: 100%; }
</style>

<div class="modal fade p-0" id="taskSummaryOverdueHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog shadow-none m-0 mx-0">
        <div class="modal-content" style="overflow: hidden;">
            <div class="modal-header bg-info text-white py-1 px-3">
                <h6 class="modal-title mb-0" style="font-size: 13px;">
                    <i class="fas fa-chart-area me-1"></i>
                    <span id="ts-oh-user">O-Due — Rolling History</span>
                </h6>
                <div class="d-flex align-items-center gap-2">
                    <select id="ts-oh-days" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                        <option value="7">7 Days</option>
                        <option value="30" selected>30 Days</option>
                        <option value="60">60 Days</option>
                        <option value="90">90 Days</option>
                    </select>
                    <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body p-2">
                <div id="ts-oh-wrap" style="height: 52vh; display: none; align-items: stretch;">
                    <div style="flex: 1; min-width: 0; position: relative;">
                        <canvas id="ts-oh-canvas"></canvas>
                    </div>
                    <div style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                        <div style="text-align: center;" title="Latest reading">
                            <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #0d6efd; margin-bottom: 1px;">Now</div>
                            <div id="ts-oh-now" style="font-size: 13px; font-weight: 700; color: #0d6efd;">-</div>
                        </div>
                        <div style="text-align: center; border-bottom: 1px dashed #adb5bd; padding-bottom: 6px;" title="Average of the daily values, Sundays not counted">
                            <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #0d6efd; margin-bottom: 1px;">Avg / day</div>
                            <div id="ts-oh-avg" style="font-size: 13px; font-weight: 700; color: #0d6efd;">-</div>
                            <div style="font-size: 8px; color: #6c757d;">excl. Sundays</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                            <div id="ts-oh-highest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                        </div>
                        <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                            <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                            <div id="ts-oh-median" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                            <div id="ts-oh-lowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                        </div>
                    </div>
                </div>
                <div id="ts-oh-loading" class="text-center py-3" style="display: none;">
                    <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                    <p class="mt-1 text-muted small mb-0">Loading history…</p>
                </div>
                <div id="ts-oh-nodata" class="text-center py-3" style="display: none;">
                    <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                    <p class="text-muted small mb-0" id="ts-oh-nodata-text">No overdue history yet. Counts are saved every hour, so the line fills in as time passes.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        // Both metrics are "fewer is better", so they share the trend colours.
        var METRICS = {
            overdue: { url: @json(route('tasks.overdueHistory')), title: 'O-Due', label: 'Overdue', dec: 0, unit: '',
                empty: 'No overdue history yet. Counts are saved every hour, so the line fills in as time passes.' },
            tat: { url: @json(route('tasks.metricHistory', ['metric' => 'tat'])), title: 'TAT', label: 'TAT', dec: 1, unit: 'd',
                empty: 'No TAT history yet. It is saved every day once tasks are completed.' },
            etc_p: { url: @json(route('tasks.metricHistory', ['metric' => 'etc_p'])), title: 'ETC P', label: 'ETC P', dec: 0, unit: 'h',
                empty: 'No ETC P history yet. It is saved every day from now on.' }
        };
        var metric = METRICS.overdue;
        var chart = null;
        var req = 0;
        var current = { userId: 0, userName: '' };
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        function el(id) { return document.getElementById(id); }
        function fmt(v) {
            var opts = { minimumFractionDigits: metric.dec, maximumFractionDigits: metric.dec };
            return (Number(v) || 0).toLocaleString('en-US', opts) + metric.unit;
        }
        function show(id, on, flex) { var e = el(id); if (e) e.style.display = on ? (flex ? 'flex' : 'block') : 'none'; }

        // Fewer overdue is better: down green, up red (the opposite of Y Done), same grey for no change.
        function trendColor(curr, prev) {
            if (prev === null || prev === undefined) return '#9ca3af';
            if (curr - prev > 0.05) return '#ef4444';
            if (curr - prev < -0.05) return '#22c55e';
            return '#9ca3af';
        }

        function destroyChart() {
            if (chart) { chart.destroy(); chart = null; }
        }

        // Hourly readings -> one value per day (the last reading of the day), oldest first.
        function toDaily(points) {
            var byDay = {};
            var order = [];
            points.forEach(function (p) {
                var day = String(p.t).slice(0, 10);
                if (new Date(day + 'T12:00:00').getDay() === 0) return; // Sundays are not plotted
                if (!byDay[day]) order.push(day);
                byDay[day] = Number(p.value) || 0;   // points arrive oldest first: the last one wins
            });
            order.sort();
            return {
                now: points.length ? Number(points[points.length - 1].value) || 0 : 0,
                dates: order,
                labels: order.map(function (d) { return d.slice(8, 10) + ' ' + MONTHS[Number(d.slice(5, 7)) - 1]; }),
                values: order.map(function (d) { return byDay[d]; })
            };
        }

        function renderChart(data) {
            if (typeof Chart === 'undefined') {
                if (typeof loadChartJs === 'function') loadChartJs().then(function () { renderChart(data); });
                return;
            }
            destroyChart();
            var labels = data.labels;
            var values = data.values.map(Number);

            var dataMin = Math.min.apply(null, values);
            var dataMax = Math.max.apply(null, values);
            var sorted = values.slice().sort(function (a, b) { return a - b; });
            var mid = Math.floor(sorted.length / 2);
            var median = sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
            el('ts-oh-highest').textContent = fmt(dataMax);
            el('ts-oh-median').textContent = metric.dec || Number.isInteger(median) ? fmt(median) : median.toFixed(1);
            el('ts-oh-lowest').textContent = fmt(dataMin);
            el('ts-oh-now').textContent = fmt(data.now);

            // The average skips Sundays (both their value and the day itself).
            var workSum = 0, workDays = 0;
            (data.dates || []).forEach(function (d, i) {
                if (new Date(d + 'T12:00:00').getDay() === 0) return;
                workSum += values[i];
                workDays++;
            });
            el('ts-oh-avg').textContent = workDays ? (workSum / workDays).toFixed(1) + metric.unit : '-';

            var range = dataMax - dataMin;
            var yMin, yMax;
            if (range < 1e-9) {
                var pad = Math.max(Math.abs(dataMax) * 0.2, 0.5);
                yMin = Math.max(0, dataMin - pad);
                yMax = dataMax + pad;
            } else {
                yMin = Math.max(0, dataMin - range * 0.12);
                yMax = dataMax + Math.max(range * 0.28, Math.abs(dataMax) * 0.08, range * 0.1);
            }

            // Keep the graph readable: every value up to ~a month, day-on-day change only on short ranges
            // (the tooltip always has both).
            var labelAll = values.length <= 31;
            var showDeltas = values.length <= 14;

            var colors = values.map(function (v, i) { return i === 0 ? '#9ca3af' : trendColor(v, values[i - 1]); });

            var medianLine = {
                id: 'tsOhMedianLine',
                afterDraw: function (c) {
                    var y = c.scales.y.getPixelForValue(median);
                    var x = c.scales.x;
                    var g = c.ctx;
                    g.save();
                    g.setLineDash([6, 4]);
                    g.strokeStyle = '#6c757d';
                    g.lineWidth = 1.2;
                    g.beginPath(); g.moveTo(x.left, y); g.lineTo(x.right, y); g.stroke();
                    g.restore();
                }
            };

            var valueLabels = {
                id: 'tsOhValueLabels',
                afterDraw: function (c) {
                    var ds = c.data.datasets[0];
                    var meta = c.getDatasetMeta(0);
                    var g = c.ctx;
                    if (!ds || !meta || !meta.data) return;
                    var lastIdx = meta.data.length - 1;
                    var anchors = [];
                    meta.data.forEach(function (pt, i) {
                        if (!pt || pt.skip) return;
                        // Long ranges would be a wall of numbers: label only the extremes and the latest day.
                        if (!labelAll && !(values[i] === dataMax || values[i] === dataMin || i === lastIdx)) return;
                        var offsetY = (i % 2 === 0) ? -14 : -32;
                        if (i === lastIdx) offsetY = (lastIdx % 2 === 0) ? -32 : -14;
                        if (i > 0 && anchors.length) {
                            var p = anchors[anchors.length - 1];
                            if (Math.abs(pt.x - p.x) < 42 && Math.abs((pt.y + offsetY) - p.y) < 16) {
                                offsetY = (offsetY === -14) ? -34 : -14;
                            }
                        }
                        anchors.push({ x: pt.x, y: pt.y + offsetY });
                        g.save();
                        g.font = 'bold 13px Inter, system-ui, sans-serif';
                        g.textAlign = 'left';
                        g.textBaseline = 'middle';
                        g.lineJoin = 'round';
                        g.lineWidth = 3;
                        g.strokeStyle = 'rgba(255,255,255,0.95)';
                        g.fillStyle = colors[i];
                        g.translate(pt.x + 3, pt.y + offsetY);
                        g.rotate(-35 * Math.PI / 180);
                        var txt = fmt(ds.data[i]);
                        g.strokeText(txt, 0, 0);
                        g.fillText(txt, 0, 0);
                        g.restore();
                    });
                }
            };

            // Small day-on-day change under each point (e.g. "▲ +3" / "▼ -2"): more overdue is red, fewer is green.
            var deltaLabels = {
                id: 'tsOhDeltaLabels',
                afterDraw: function (c) {
                    var ds = c.data.datasets[0];
                    var meta = c.getDatasetMeta(0);
                    var g = c.ctx;
                    if (!ds || !meta || !meta.data) return;
                    if (!showDeltas) return;
                    meta.data.forEach(function (pt, i) {
                        if (!pt || pt.skip || i === 0) return;
                        var diff = values[i] - values[i - 1];
                        if (Math.abs(diff) < 0.05) return;
                        var up = diff > 0;
                        g.save();
                        g.font = 'bold 9px Inter, system-ui, sans-serif';
                        g.textAlign = 'right';
                        g.textBaseline = 'middle';
                        g.fillStyle = up ? '#dc2626' : '#16a34a';
                        g.translate(pt.x, pt.y + 8);
                        g.rotate(-90 * Math.PI / 180);
                        g.fillText((up ? '▲ +' : '▼ -') + fmt(Math.abs(diff)), 0, 0);
                        g.restore();
                    });
                }
            };

            chart = new Chart(el('ts-oh-canvas').getContext('2d'), {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: metric.label,
                        data: values,
                        backgroundColor: 'rgba(32, 201, 151, 0.08)',
                        borderColor: '#20c997',
                        borderWidth: 1.5,
                        fill: true,
                        tension: 0,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: colors,
                        pointBorderColor: colors,
                        pointBorderWidth: 1.5
                    }]
                },
                plugins: [medianLine, valueLabels, deltaLabels],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    clip: false,
                    layout: { padding: { top: 44, left: 8, right: 22, bottom: 28 } },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            titleFont: { size: 13 },
                            bodyFont: { size: 13 },
                            padding: 8,
                            callbacks: {
                                label: function (ctx) {
                                    var i = ctx.dataIndex;
                                    var parts = [metric.label + ': ' + fmt(ctx.raw)];
                                    if (i > 0) {
                                        var diff = ctx.raw - values[i - 1];
                                        parts.push('vs prior: ' + (diff < 0 ? '▼' : diff > 0 ? '▲' : '▬') + ' ' + fmt(Math.abs(diff)));
                                    }
                                    return parts;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            min: yMin,
                            max: yMax,
                            ticks: { font: { size: 13, weight: '600' }, precision: metric.dec, callback: function (v) { return fmt(v); } }
                        },
                        x: {
                            offset: true,
                            ticks: {
                                maxRotation: 90,
                                minRotation: 90,
                                autoSkip: false,
                                font: { size: labels.length > 45 ? 9 : 10, weight: '600' }
                            }
                        }
                    }
                }
            });
        }

        function load() {
            var token = ++req;
            var days = el('ts-oh-days') ? el('ts-oh-days').value : '30';
            show('ts-oh-wrap', false);
            show('ts-oh-nodata', false);
            show('ts-oh-loading', true);
            destroyChart();

            var url = metric.url + (metric.url.indexOf('?') >= 0 ? '&' : '?') + 'days=' + encodeURIComponent(days)
                + (current.userId > 0 ? '&user_id=' + encodeURIComponent(current.userId) : '');

            fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) {
                    return r.json().then(function (data) {
                        if (!r.ok || data.success === false) {
                            throw new Error((data && data.message) ? data.message : 'Request failed (HTTP ' + r.status + ')');
                        }
                        return data;
                    });
                })
                .then(function (data) {
                    if (token !== req) return;
                    show('ts-oh-loading', false);
                    var pts = Array.isArray(data.points) ? data.points : [];
                    var daily = toDaily(pts);
                    if (!daily.values.length) {
                        el('ts-oh-nodata-text').textContent = metric.empty;
                        show('ts-oh-nodata', true);
                        return;
                    }
                    show('ts-oh-wrap', true, true);
                    renderChart(daily);
                })
                .catch(function (err) {
                    if (token !== req) return;
                    show('ts-oh-loading', false);
                    el('ts-oh-nodata-text').textContent = err && err.message ? err.message : 'Failed to load history.';
                    show('ts-oh-nodata', true);
                });
        }

        function open(dot) {
            current.userId = parseInt(dot.getAttribute('data-user-id'), 10) || 0;
            current.userName = dot.getAttribute('data-user-name') || '';
            metric = METRICS[dot.getAttribute('data-metric')] || METRICS.overdue;
            el('ts-oh-user').textContent = (current.userName || 'Team') + ' — ' + metric.title + ' Rolling History';
            el('ts-oh-days').value = '30';
            var m = el('taskSummaryOverdueHistoryModal');
            if (m.parentElement !== document.body) document.body.appendChild(m);
            if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(m).show();
            load();
        }

        // Capture phase so the click never reaches the sortable column header.
        document.addEventListener('click', function (e) {
            var dot = e.target && e.target.closest && e.target.closest('.ts-overdue-hist-dot');
            if (!dot) return;
            e.preventDefault();
            e.stopPropagation();
            open(dot);
        }, true);
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            var dot = e.target && e.target.closest && e.target.closest('.ts-overdue-hist-dot');
            if (!dot) return;
            e.preventDefault();
            e.stopPropagation();
            open(dot);
        }, true);

        var daysSel = el('ts-oh-days');
        if (daysSel) daysSel.addEventListener('change', load);

        var modalEl = el('taskSummaryOverdueHistoryModal');
        if (modalEl) modalEl.addEventListener('hidden.bs.modal', function () { req++; destroyChart(); });
    })();
</script>
