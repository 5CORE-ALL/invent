            // "Action Taken" graph, drawn in the same standard style as the Active Channel / LQS Master rolling chart:
            // grey line, dots green/red by change vs the previous day, value labels, dashed median line,
            // Highest / Median / Lowest panel and a range selector.
            const pulseRoot = document.getElementById('lqs-pulse');
            if (pulseRoot && pulseRoot.dataset.url && window.Chart) {
                let pulseChart = null;
                let pulseDays = 30;
                // When nobody has logged an action in the range the line would be flat at 0, so the same graph
                // shows the daily average LQS instead (the Active Channel / LQS Master series).
                const lqsUrl = pulseRoot.dataset.lqsUrl || '';
                const lqsIsPercent = pulseRoot.dataset.lqsPercent === '1';
                let pulseLqsMode = false;
                const countFmt = function (v) { return (Number(v) || 0).toLocaleString(); };
                const lqsFmt = function (v) {
                    const n = Number(v) || 0;
                    return lqsIsPercent ? Math.round(n) + '%' : n.toFixed(1);
                };
                const pulseFmt = function (v) { return pulseLqsMode ? lqsFmt(v) : countFmt(v); };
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
                    pulseSet('lqs-pulse-avg', pulseLqsMode ? pulseFmt(values.length ? total / values.length : 0) : pulseFmt(values.length ? Math.round(total / values.length) : 0));
                    const titleEl = pulseRoot.querySelector('.lqs-pulse-head h6');
                    if (titleEl) {
                        titleEl.innerHTML = '<i class="fas fa-chart-area me-1"></i> ' + (pulseLqsMode ? 'LQS (daily avg)' : 'Action Taken')
                            + ' – Rolling <span id="lqs-pulse-range-label">L' + pulseDays + '</span>';
                    }
                    pulseSet('lqs-pulse-highest', pulseFmt(dataMax));
                    pulseSet('lqs-pulse-median', pulseLqsMode ? pulseFmt(median) : pulseFmt(Math.round(median * 10) / 10));
                    pulseSet('lqs-pulse-lowest', pulseFmt(dataMin));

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
                            if (pulseLqsMode || total > 0) return;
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
                                label: pulseLqsMode ? 'LQS' : 'Actions',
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
                                            const parts = [(pulseLqsMode ? 'LQS: ' : 'Actions: ') + pulseFmt(item.raw)];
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
                                    ticks: {
                                        font: { size: 9 },
                                        precision: pulseLqsMode ? undefined : 0,
                                        callback: function (v) {
                                            if (pulseLqsMode) return pulseFmt(v);
                                            return (Number.isInteger(v) && v >= 0) ? pulseFmt(v) : '';
                                        }
                                    }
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

                const getJson = function (url) {
                    return fetch(url, { headers: { Accept: 'application/json' } }).then(function (res) { return res.json(); });
                };
                window.lqsReloadPulse = function () {
                    const select = document.getElementById('lqs-pulse-range');
                    if (select) select.value = String(pulseDays);
                    getJson(pulseRoot.dataset.url + '?days=' + pulseDays)
                        .then(function (json) {
                            const rows = Array.isArray(json.days) ? json.days : [];
                            const anyAction = rows.some(function (r) { return Number(r.actions) > 0; });
                            if (anyAction || !lqsUrl) {
                                pulseLqsMode = false;
                                drawPulse(rows);
                                return null;
                            }
                            return getJson(lqsUrl + '?metric=avg_lqs&days=' + pulseDays).then(function (res) {
                                const series = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                                const real = series.filter(function (d) { return Number(d.value) > 0; });
                                if (!real.length) {
                                    pulseLqsMode = false;
                                    drawPulse(rows);
                                    return;
                                }
                                pulseLqsMode = true;
                                drawPulse(real.map(function (d) {
                                    return { label: d.date, date: d.date, actions: Number(d.value), details: [], more: 0 };
                                }));
                            });
                        })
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
