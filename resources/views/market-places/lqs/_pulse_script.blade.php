            // "Action Taken" graph, drawn in the same standard style as the Active Channel / LQS Master rolling chart:
            // grey line, dots green/red by change vs the previous day, value labels, dashed median line,
            // Highest / Median / Lowest panel and a range selector.
            const pulseRoot = document.getElementById('lqs-pulse');
            if (pulseRoot && pulseRoot.dataset.url && window.Chart) {
                let pulseChart = null;
                let pulseDays = 30;
                const pulseFmt = function (v) { return (Number(v) || 0).toLocaleString(); };
                const pulseArrow = function (diff) { return diff > 0 ? '▲' : (diff < 0 ? '▼' : '▬'); };
                const pulseSet = function (id, text) {
                    const el = document.getElementById(id);
                    if (el) el.textContent = text;
                };

                const drawPulse = function (rows) {
                    const labels = rows.map(function (r) { return r.label; });
                    const values = rows.map(function (r) { return Number(r.actions) || 0; });
                    const total = values.reduce(function (a, b) { return a + b; }, 0);
                    const dataMin = values.length ? Math.min.apply(null, values) : 0;
                    const dataMax = values.length ? Math.max.apply(null, values) : 0;
                    const sorted = values.slice().sort(function (a, b) { return a - b; });
                    const mid = Math.floor(sorted.length / 2);
                    const median = !sorted.length ? 0 : (sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2);
                    const span = dataMax - dataMin || 1;
                    // Keep the line off the axis edge: with zero actions the old 0..1 range drew the line on the
                    // bottom border where it was clipped, so the graph looked empty.
                    const yMin = dataMin - Math.max(span * 0.15, 0.5);
                    const yMax = dataMax + Math.max(span * 0.25, 1);

                    pulseSet('lqs-pulse-today', pulseFmt(values.length ? values[values.length - 1] : 0));
                    pulseSet('lqs-pulse-avg', pulseFmt(values.length ? Math.round(total / values.length) : 0));
                    pulseSet('lqs-pulse-highest', pulseFmt(dataMax));
                    pulseSet('lqs-pulse-median', pulseFmt(Math.round(median * 10) / 10));
                    pulseSet('lqs-pulse-lowest', pulseFmt(dataMin));
                    pulseSet('lqs-pulse-range-label', 'L' + pulseDays);

                    const canvas = document.getElementById('lqsPulseChart');
                    if (!canvas) return;
                    if (pulseChart) pulseChart.destroy();

                    const dotColors = values.map(function (v, i) {
                        if (i === 0) return '#6c757d';
                        return v > values[i - 1] ? '#28a745' : (v < values[i - 1] ? '#dc3545' : '#6c757d');
                    });

                    const medianLine = {
                        id: 'lqsPulseMedianLine',
                        afterDraw: function (chart) {
                            const y = chart.scales.y;
                            const x = chart.scales.x;
                            const c = chart.ctx;
                            const yPx = y.getPixelForValue(median);
                            c.save();
                            c.setLineDash([6, 4]);
                            c.strokeStyle = '#6c757d';
                            c.lineWidth = 1.2;
                            c.beginPath();
                            c.moveTo(x.left, yPx);
                            c.lineTo(x.right, yPx);
                            c.stroke();
                            c.restore();
                        }
                    };
                    const valueLabels = {
                        id: 'lqsPulseValueLabels',
                        afterDatasetsDraw: function (chart) {
                            const meta = chart.getDatasetMeta(0);
                            const c = chart.ctx;
                            const every = values.length > 35 ? 2 : 1; // keep labels readable on long ranges
                            c.save();
                            c.font = 'bold 11px Inter, system-ui, sans-serif';
                            c.textAlign = 'center';
                            c.textBaseline = 'bottom';
                            meta.data.forEach(function (pt, i) {
                                if (i % every !== 0 && i !== values.length - 1) return;
                                c.fillStyle = dotColors[i];
                                c.fillText(pulseFmt(values[i]), pt.x, pt.y + ((i % 2 === 0) ? -10 : -20));
                            });
                            c.restore();
                        }
                    };

                    const emptyNote = {
                        id: 'lqsPulseEmptyNote',
                        afterDraw: function (chart) {
                            if (total > 0) return;
                            const c = chart.ctx;
                            const a = chart.chartArea;
                            c.save();
                            c.font = '12px Inter, system-ui, sans-serif';
                            c.fillStyle = '#6c757d';
                            c.textAlign = 'center';
                            c.textBaseline = 'middle';
                            c.fillText('No actions recorded in this range', (a.left + a.right) / 2, a.top + (a.bottom - a.top) * 0.28);
                            c.restore();
                        }
                    };

                    pulseChart = new Chart(canvas.getContext('2d'), {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Actions',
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
                                pointBorderWidth: 1.5
                            }]
                        },
                        plugins: [medianLine, valueLabels, emptyNote],
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            layout: { padding: { top: 26, left: 2, right: 2, bottom: 2 } },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    titleFont: { size: 10 },
                                    bodyFont: { size: 10 },
                                    padding: 6,
                                    callbacks: {
                                        title: function (items) { return (rows[items[0].dataIndex] || {}).date || ''; },
                                        label: function (item) {
                                            const i = item.dataIndex;
                                            const parts = ['Actions: ' + pulseFmt(item.raw)];
                                            if (i > 0) {
                                                const diff = item.raw - values[i - 1];
                                                parts.push('vs Yesterday: ' + pulseArrow(diff) + ' ' + pulseFmt(Math.abs(diff)));
                                            }
                                            if (i >= 7) {
                                                const diff7 = item.raw - values[i - 7];
                                                parts.push('vs 7d Ago: ' + pulseArrow(diff7) + ' ' + pulseFmt(Math.abs(diff7)));
                                            }
                                            return parts;
                                        },
                                        afterBody: function (items) {
                                            const row = rows[items[0].dataIndex] || {};
                                            const lines = (row.details || []).map(function (d) {
                                                return d.sku + ' · ' + d.sku_actions + ' on this SKU · ' + d.user + (d.action ? ' · ' + d.action : '');
                                            });
                                            if (row.more) lines.push('+' + row.more + ' more');
                                            return lines;
                                        }
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    min: yMin,
                                    max: yMax,
                                    ticks: { font: { size: 9 }, precision: 0, callback: function (v) { return (Number.isInteger(v) && v >= 0) ? pulseFmt(v) : ''; } }
                                },
                                x: {
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 45,
                                        autoSkip: labels.length > 14,
                                        maxTicksLimit: labels.length > 14 ? 14 : labels.length,
                                        font: { size: 8 }
                                    }
                                }
                            }
                        }
                    });
                };

                window.lqsReloadPulse = function () {
                    const select = document.getElementById('lqs-pulse-range');
                    if (select) select.value = String(pulseDays);
                    fetch(pulseRoot.dataset.url + '?days=' + pulseDays, { headers: { Accept: 'application/json' } })
                        .then(function (res) { return res.json(); })
                        .then(function (json) { drawPulse(Array.isArray(json.days) ? json.days : []); })
                        .catch(function () {});
                };
                const pulseSelect = document.getElementById('lqs-pulse-range');
                if (pulseSelect) {
                    pulseSelect.addEventListener('change', function () {
                        pulseDays = Number(pulseSelect.value) || 30;
                        window.lqsReloadPulse();
                    });
                }
                window.lqsReloadPulse();
            }
