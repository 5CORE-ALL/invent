{{--
    History dot + rolling history graph for the LMP total badges (same as Active Channel).
    Include after jQuery. The badge needs the lmp-total-history class and a .summary-trend-dot child.
    lthUrl returns { success, data: [{ date, full_date, value }], today }.
--}}
@include('partials.lazy-chart-js')
<style>
    .lmp-total-history.badge {
        display: inline-flex;
        align-items: center;
        cursor: pointer;
    }
    /* Same dot colours as the Active Channel badges. */
    .lmp-total-history .summary-trend-dot { margin-right: 0.45rem !important; }
    .lmp-total-history .summary-trend-dot.flat { background: #eab308; }

    /* History modal — same full-width layout as Active Channel */
    #lmpTotalChartModal.modal {
        --tz-modal-width: 100%;
        --tz-modal-margin: 0.5rem 0;
        padding-left: 0 !important;
        padding-right: 0 !important;
        z-index: 10050;
    }
    #lmpTotalChartModal .modal-dialog {
        width: 100% !important;
        max-width: none !important;
        margin: 0.5rem 0 0 0 !important;
    }
    #lmpTotalChartModal .modal-content {
        border-radius: 0;
        width: 100%;
        max-width: 100%;
    }
</style>
    <div class="modal fade p-0" id="lmpTotalChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="lmpTotalChartTitle">All - {{ $lthLabel }} (Rolling L30)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="lmpTotalChartRange" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="31">31 Days</option>
                            <option value="32">32 Days</option>
                            <option value="35">35 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="lmpTotalChartContainer" style="height: 34vh; min-height: 220px; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="lmpTotalChart"></canvas>
                        </div>
                        <div style="width: 118px; flex-shrink: 0; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0; overflow: auto;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="lmpTotalChartHighest" style="font-size: 13px; font-weight: 700; color: #dc3545; white-space: nowrap;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="lmpTotalChartMedian" style="font-size: 13px; font-weight: 700; color: #6c757d; white-space: nowrap;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="lmpTotalChartLowest" style="font-size: 13px; font-weight: 700; color: #198754; white-space: nowrap;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="lmpTotalChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="lmpTotalChartNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">Daily data is not available yet.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
<script>
(function() {
    const lthBadge = @json($lthBadge);
    const lthLabel = @json($lthLabel);
    const lthUrl = @json($lthUrl);
    let lthPrev = null;
    let lthLive = null;
    let lthLiveDay = null;
    let lmpTotalChart = null;
    let lmpTotalChartAjax = null;
    let lmpTotalChartDays = 30;

    const lthFmt = (v) => Math.round(Number(v) || 0).toLocaleString('en-US');

    // A lower total is better: a drop is green, a rise is red.
    function lthTrend(prev, cur) {
        if (prev === null || prev === undefined || cur === null || cur === undefined) return 'none';
        if (cur < prev) return 'up';
        if (cur > prev) return 'down';
        return 'flat';
    }

    function lthPaintDot() {
        const prev = lthPrev;
        const dot = document.querySelector(lthBadge + ' .summary-trend-dot');
        if (!dot) return;
        const trend = lthTrend(prev, lthLive);
        dot.className = 'summary-trend-dot ' + trend;
        if (trend === 'none') {
            dot.title = 'No prior day saved yet. Click for rolling history.';
            return;
        }
        const diff = lthLive - prev;
        const change = diff === 0 ? 'No change' : (diff > 0 ? '+' : '−') + lthFmt(Math.abs(diff));
        dot.title = change + ' vs prior day (' + lthFmt(prev) + ' → ' + lthFmt(lthLive) + '). Click for rolling history.';
    }

    function lthDayLabel(ymd) {
        const [y, m, d] = ymd.split('-').map(Number);
        return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    }

    function lthSetTitle() {
        const range = lmpTotalChartDays === 0 ? 'Lifetime' : 'L' + lmpTotalChartDays;
        $('#lmpTotalChartTitle').text('All - ' + lthLabel + ' (Rolling ' + range + ')');
    }

    function lthOpenChart() {
        lmpTotalChartDays = 30;
        $('#lmpTotalChartRange').val('30');
        lthSetTitle();
        const el = document.getElementById('lmpTotalChartModal');
        if (el.parentElement !== document.body) document.body.appendChild(el);
        bootstrap.Modal.getOrCreateInstance(el).show();
        lmpTotalChartLoad();
    }

    function lmpTotalChartLoad() {
        if (lmpTotalChartAjax) lmpTotalChartAjax.abort();
        $('#lmpTotalChartNoData').hide();
        $('#lmpTotalChartContainer').hide();
        $('#lmpTotalChartLoading').show();

        lmpTotalChartAjax = $.ajax({
            url: lthUrl,
            method: 'GET',
            cache: false,
            data: { days: lmpTotalChartDays },
            success: function(response) {
                lmpTotalChartAjax = null;
                const rows = (response && response.success && Array.isArray(response.data)) ? response.data.slice() : [];
                // Today's point is the number on the badge.
                if (lthLive !== null && lthLiveDay && lthLiveDay === response.today) {
                    const last = rows[rows.length - 1];
                    if (last && last.full_date === lthLiveDay) last.value = lthLive;
                    else rows.push({ date: lthDayLabel(lthLiveDay), full_date: lthLiveDay, value: lthLive });
                }
                if (!rows.length) {
                    $('#lmpTotalChartLoading').hide();
                    $('#lmpTotalChartNoData').show();
                    return;
                }
                window.loadChartJs().then(function() {
                    $('#lmpTotalChartLoading').hide();
                    $('#lmpTotalChartContainer').css('display', 'flex');
                    lthRenderChart(rows);
                }).catch(function() {
                    $('#lmpTotalChartLoading').hide();
                    $('#lmpTotalChartNoData').show();
                });
            },
            error: function(_xhr, status) {
                if (status === 'abort') return;
                lmpTotalChartAjax = null;
                $('#lmpTotalChartLoading').hide();
                $('#lmpTotalChartNoData').show();
            }
        });
    }

    function lthRenderChart(data) {
        const ctx = document.getElementById('lmpTotalChart').getContext('2d');
        if (lmpTotalChart) lmpTotalChart.destroy();

        const labels = data.map(d => d.date);
        const values = data.map(d => Number(d.value));
        const dataMin = Math.min(...values);
        const dataMax = Math.max(...values);
        const sorted = [...values].sort((a, b) => a - b);
        const mid = Math.floor(sorted.length / 2);
        const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;

        const range = dataMax - dataMin || 1;
        const yPad = Math.max(range * 0.28, Math.abs(dataMax) * 0.08, range * 0.1);
        const yMin = Math.max(0, dataMin - range * 0.12);
        const yMax = dataMax + yPad;

        const gray = '#6c757d';
        const palette = { up: '#28a745', down: '#dc3545', flat: gray };
        const dotColors = values.map((v, i) => i === 0 ? gray : palette[lthTrend(values[i - 1], v)]);

        if (lthLive !== null && values.length > 1 && data[data.length - 1].full_date === lthLiveDay) {
            lthPrev = values[values.length - 2];
            lthPaintDot();
        }

        // Highest / Lowest take the colour of the day that reached that value.
        const extremeColor = (target) => {
            for (let i = 0; i < values.length; i++) {
                if (values[i] === target && dotColors[i] !== gray) return dotColors[i];
            }
            return gray;
        };
        const paintRef = (id, value, color) => {
            const el = document.getElementById(id);
            el.textContent = lthFmt(value);
            el.style.color = color;
            el.previousElementSibling.style.color = color;
        };
        paintRef('lmpTotalChartHighest', dataMax, extremeColor(dataMax));
        paintRef('lmpTotalChartMedian', median, gray);
        paintRef('lmpTotalChartLowest', dataMin, extremeColor(dataMin));

        const medianLinePlugin = {
            id: 'medianLine',
            afterDraw(chart) {
                const xScale = chart.scales.x;
                const c = chart.ctx;
                const yPixel = chart.scales.y.getPixelForValue(median);
                c.save();
                c.setLineDash([6, 4]);
                c.strokeStyle = gray;
                c.lineWidth = 1.2;
                c.beginPath();
                c.moveTo(xScale.left, yPixel);
                c.lineTo(xScale.right, yPixel);
                c.stroke();
                c.restore();
            }
        };

        const valueLabelsPlugin = {
            id: 'valueLabels',
            afterDraw(chart) {
                const dataset = chart.data.datasets[0];
                const meta = chart.getDatasetMeta(0);
                const c = chart.ctx;
                const lastIdx = meta.data.length - 1;
                const anchors = [];

                c.save();
                c.font = 'bold 10px Inter, system-ui, sans-serif';
                c.textAlign = 'left';
                c.textBaseline = 'middle';

                const angle = Math.PI / 5;
                const sinA = Math.sin(angle);
                const cosA = Math.cos(angle);
                const minGap = 13;
                const minOffset = -44;
                const maxOffset = -8;

                meta.data.forEach((point, i) => {
                    const text = lthFmt(dataset.data[i]);
                    const textW = c.measureText(text).width;
                    let offsetY = (i % 2 === 0) ? -12 : -26;
                    if (i === lastIdx) offsetY = (lastIdx % 2 === 0) ? -26 : -12;

                    const collisionShift = function(oy) {
                        const sx = point.x;
                        const sy = point.y + oy;
                        for (let k = anchors.length - 1; k >= Math.max(0, anchors.length - 3); k--) {
                            const p = anchors[k];
                            const dx = sx - p.x;
                            const dy = sy - p.y;
                            const along = dx * cosA - dy * sinA;
                            if (!(along < p.w && along + textW > 0)) continue;
                            const d = dx * sinA + dy * cosA;
                            if (Math.abs(d) >= minGap) continue;
                            const down = (minGap - d) / cosA;
                            const up = (-minGap - d) / cosA;
                            const options = [down, up].sort((a, b) => Math.abs(a) - Math.abs(b));
                            for (const shift of options) {
                                const next = oy + shift;
                                if (next >= minOffset && next <= maxOffset) return next;
                            }
                            return oy;
                        }
                        return oy;
                    };
                    offsetY = collisionShift(offsetY);
                    anchors.push({ x: point.x, y: point.y + offsetY, w: textW });

                    c.save();
                    c.fillStyle = dotColors[i];
                    c.translate(point.x, point.y + offsetY);
                    c.rotate(-angle);
                    c.fillText(text, 2, 0);
                    c.restore();
                });
                c.restore();
            }
        };

        ctx.save();
        ctx.font = 'bold 10px Inter, system-ui, sans-serif';
        const tailLabelWidth = Math.max(...values.slice(-2).map(v => ctx.measureText(lthFmt(v)).width));
        ctx.restore();
        const chartRightPad = Math.max(22, Math.ceil(tailLabelWidth * Math.cos(Math.PI / 5)) + 12);

        lmpTotalChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: lthLabel,
                    data: values,
                    backgroundColor: 'rgba(108,117,125,0.08)',
                    borderColor: '#adb5bd',
                    borderWidth: 1.5,
                    fill: true,
                    tension: 0.3,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: dotColors,
                    pointBorderColor: dotColors,
                    pointHoverBackgroundColor: dotColors,
                    pointHoverBorderColor: dotColors,
                    pointBorderWidth: 1.5,
                    pointHoverBorderWidth: 1.5
                }]
            },
            plugins: [medianLinePlugin, valueLabelsPlugin],
            options: {
                responsive: true,
                maintainAspectRatio: false,
                clip: false,
                layout: { padding: { top: 44, left: 4, right: chartRightPad, bottom: 8 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        titleFont: { size: 10 },
                        bodyFont: { size: 10 },
                        padding: 6,
                        callbacks: {
                            labelColor: function(context) {
                                const c = dotColors[context.dataIndex] || gray;
                                return { borderColor: c, backgroundColor: c, borderWidth: 2, borderRadius: 8 };
                            },
                            label: function(context) {
                                const idx = context.dataIndex;
                                const parts = ['Value: ' + lthFmt(context.raw)];
                                if (idx > 0) {
                                    const diff = context.raw - values[idx - 1];
                                    const arrow = diff < 0 ? '▼' : diff > 0 ? '▲' : '▬';
                                    parts.push('vs Yesterday: ' + arrow + ' ' + lthFmt(Math.abs(diff)));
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
                        ticks: { font: { size: 9 }, callback: (value) => lthFmt(value) }
                    },
                    x: {
                        ticks: {
                            maxRotation: 60,
                            minRotation: 60,
                            autoSkip: false,
                            maxTicksLimit: Math.max(labels.length, 31),
                            font: { size: 8 }
                        }
                    }
                }
            }
        });
    }

    $(lthBadge).on('click', function(e) {
        e.preventDefault();
        lthOpenChart();
    });
    $('#lmpTotalChartRange').on('change', function() {
        const days = parseInt($(this).val(), 10) || 0;
        if (days === lmpTotalChartDays) return;
        lmpTotalChartDays = days;
        lthSetTitle();
        lmpTotalChartLoad();
    });

    window.LmpTotalHistory = {
        // Call once the page's live total has loaded.
        load: function(total, response) {
            lthLive = Number(total || 0);
            lthLiveDay = response.today || null;
            lthPrev = response.previous ? Number(response.previous.value) : null;
            lthPaintDot();
            if ($('#lmpTotalChartModal').hasClass('show')) lmpTotalChartLoad();
        },
        // Call when the live total changes on the page.
        update: function(total) {
            if (lthLive === null) return;
            lthLive = Number(total || 0);
            lthPaintDot();
        }
    };
})();
</script>
