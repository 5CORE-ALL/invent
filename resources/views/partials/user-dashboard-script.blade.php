{{-- JavaScript only (no script tag): include inside an existing <script>. Defines window.taskSummaryUserDashboard.open(userId, name). Needs partials.user-dashboard and ApexCharts. --}}
        // -------------------------------------------------------------------
        // User Dashboard modal (KPI column magnifying glass)
        // -------------------------------------------------------------------
        (function () {
            var endpoint = @json(route('tasks.userDashboard.get'));

            function el(id) { return document.getElementById(id); }
            function getModalEl() { return document.getElementById('taskSummaryUserDashboardModal'); }
            function getBsModal() {
                var m = getModalEl();
                if (!m) return null;
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    return bootstrap.Modal.getOrCreateInstance(m);
                }
                return null;
            }
            function fallbackShow(modalEl) {
                modalEl.classList.add('show');
                modalEl.style.display = 'block';
                modalEl.removeAttribute('aria-hidden');
                modalEl.setAttribute('aria-modal', 'true');
                document.body.classList.add('modal-open');
                if (!document.getElementById('ts-udash-fallback-backdrop')) {
                    var bd = document.createElement('div');
                    bd.id = 'ts-udash-fallback-backdrop';
                    bd.className = 'modal-backdrop fade show';
                    document.body.appendChild(bd);
                    bd.addEventListener('click', function () { fallbackHide(modalEl); });
                }
                modalEl.querySelectorAll('[data-bs-dismiss="modal"]').forEach(function (b) {
                    b.addEventListener('click', function () { fallbackHide(modalEl); }, { once: true });
                });
            }
            function fallbackHide(modalEl) {
                modalEl.classList.remove('show');
                modalEl.style.display = 'none';
                modalEl.setAttribute('aria-hidden', 'true');
                modalEl.removeAttribute('aria-modal');
                document.body.classList.remove('modal-open');
                var bd = document.getElementById('ts-udash-fallback-backdrop');
                if (bd) bd.remove();
            }
            function showModal() {
                var m = getModalEl();
                if (!m) {
                    console.error('[UserDashboard] taskSummaryUserDashboardModal not found in DOM.');
                    return;
                }
                var bs = getBsModal();
                if (bs) bs.show(); else fallbackShow(m);
            }

            function escapeHtml(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
            }

            function rolePill(level) {
                var l = (level || '').toLowerCase();
                if (l === 'mgr') return { cls: 'is-mgr', text: 'Manager' };
                if (l === 'director') return { cls: 'is-director', text: 'Director' };
                if (l === 'exec') return { cls: 'is-exec', text: 'Executive' };
                return { cls: 'is-none', text: 'No role' };
            }

            // Same round icons as the top bar: chat (red / yellow dot) and announcements.
            var topbarIcons = {
                chatRed: '<span class="ts-udash-ico is-chat is-red" aria-hidden="true"><i class="ri-chat-3-fill"></i></span>',
                chatYellow: '<span class="ts-udash-ico is-chat is-yellow" aria-hidden="true"><i class="ri-chat-3-fill"></i></span>',
                announcement: '<span class="ts-udash-ico is-ann" aria-hidden="true"><i class="ri-megaphone-fill"></i></span>'
            };

            function renderMetricTile(label, value, modCls, icon, hint) {
                return '<div class="ts-udash-tile ' + (modCls || '') + '" title="' + escapeHtml(hint || label) + '">'
                    + '<div class="val">' + (icon || '') + escapeHtml(value) + '</div>'
                    + '<div class="lbl">' + escapeHtml(label) + '</div>'
                    + '</div>';
            }

            // ---- Performance report: tiles per group -------------------------
            // Ring coloured like the Salary popup's DAR card: green, amber or red by band.
            function ringHtml(pct, band) {
                var cls = ['high', 'mid', 'low'].indexOf(band) >= 0 ? band : 'low';
                return '<div class="ts-udash-ring ' + cls + '" style="--pct:' + Math.min(100, Math.max(0, pct)) + ';">'
                    + '<span>' + pct + '%</span></div>';
            }

            function attendanceTiles(m) {
                var attHours = Math.round(Number(m.l30_hrs) || 0);
                var attTarget = parseInt(m.att_l30_target, 10) || 200;
                var attPct = (m.att_l30_pct !== undefined && m.att_l30_pct !== null)
                    ? parseInt(m.att_l30_pct, 10)
                    : Math.round((attHours / attTarget) * 100);
                return '<div class="ts-udash-tile is-ring" title="Attendance, last 30 days">'
                    + ringHtml(attPct, m.att_l30_band)
                    + '<div><div class="lbl">ATT</div><div class="lbl">30 days</div></div>'
                    + '</div>'
                    + renderMetricTile('Clk', m.input_tracked && m.clicks_per_min !== null && m.clicks_per_min !== undefined ? Number(m.clicks_per_min).toFixed(1) : '—',
                        '', '', 'Mouse clicks per active minute, average over the last 30 days')
                    + renderMetricTile('Key', m.input_tracked ? (Number(m.avg_keys) || 0).toLocaleString('en-US') : '—',
                        '', '', 'Keystrokes a day, average over the last 30 days with input');
            }

            // DAR tile with a magnifier that opens the DAR vs tasks-done-that-day modal.
            function darTile(m, u) {
                var target = parseInt(m.dar_l30_target, 10) || 25;
                var pct = parseInt(m.dar_l30_pct, 10) || 0;
                var count = parseInt(m.dar_l30_count, 10) || 0;
                var btn = (u && u.id)
                    ? '<button type="button" class="ts-dar-view-btn"'
                        + ' data-user-id="' + escapeHtml(String(u.id)) + '"'
                        + ' data-user-name="' + escapeHtml(u.name || '') + '"'
                        + ' data-user-avatar="' + escapeHtml(u.avatar || '') + '"'
                        + ' data-dar-pct="' + pct + '" data-dar-count="' + count + '" data-dar-target="' + target + '"'
                        + ' data-dar-band="' + escapeHtml(String(m.dar_l30_band || 'low')) + '"'
                        + ' title="View DAR and tasks done, day by day" aria-label="View DAR details"><i class="ri-search-line" aria-hidden="true"></i></button>'
                    : '';
                return '<div class="ts-udash-tile is-ring" title="DAR, last 30 days">'
                    + ringHtml(pct, m.dar_l30_band)
                    + '<div><div class="lbl">DAR</div><div class="val">' + count + ' / ' + target + '</div></div>'
                    + btn
                    + '</div>';
            }

            function taskTiles(m, u) {
                var tat = (m.tat_l30_days === null || m.tat_l30_days === undefined)
                    ? '—'
                    : (Number(m.tat_l30_days).toFixed(1) + 'd');
                var darTarget = parseInt(m.dar_l30_target, 10) || 25;
                return renderMetricTile('Task', m.task || 0)
                    + renderMetricTile('O-Due', m.overdue || 0, 'is-overdue')
                    + renderMetricTile('Task-G', m.assignor_task || 0)
                    + renderMetricTile('Done', m.done || 0, 'is-done')
                    + renderMetricTile('Y Done', m.y_done || 0, 'is-done')
                    + darTile(m, u)
                    + renderMetricTile('TAT', tat)
                    + renderMetricTile('ETC', (m.etc_l30_h || 0) + 'h')
                    + renderMetricTile('ATC', (m.atc_l30_h || 0) + 'h')
                    + renderMetricTile('ETC P', (m.etc_pending_h || 0) + 'h')
                    + renderMetricTile('Miss', (m.missed_p30 || 0), 'is-overdue')
                    + renderMetricTile('A Task H', (m.a_task_h || 0) + 'h');
            }

            function otherTiles(m) {
                var html = renderMetricTile('Chat red', m.chat_red || 0, (m.chat_red || 0) > 0 ? 'is-overdue' : '', topbarIcons.chatRed)
                    + renderMetricTile('Chat yellow', m.chat_yellow || 0, '', topbarIcons.chatYellow)
                    + renderMetricTile('Ann unseen', m.ann_unseen || 0, '', topbarIcons.announcement)
                    + renderMetricTile('SI', m.soi_count || 0);
                (m.kpis || []).forEach(function (k) {
                    // Kept off this popup on request; the KPI stays assigned and shows on the page.
                    if (/All Marketplace Master · Missing L$/i.test(k.label || '')) return;
                    var v = (k.value === null || k.value === undefined || k.value === '') ? '—' : k.value;
                    html += renderMetricTile(k.label || 'KPI', v);
                });
                return html;
            }

            function chartCard(key, title, hint, modCls) {
                return '<div class="ts-udash-chart-card ' + (modCls || '') + '" title="' + escapeHtml(hint || '') + '">'
                    + '<div class="ts-udash-chart-head">'
                    +   '<span class="ts-udash-chart-title">' + escapeHtml(title) + '</span>'
                    +   '<span class="ts-udash-chart-sub" id="ts-udash-sub-' + key + '"></span>'
                    + '</div>'
                    + '<div class="ts-udash-chart-mount" id="ts-udash-chart-' + key + '">'
                    +   '<div class="ts-udash-chart-empty">Loading history…</div>'
                    + '</div>'
                    + '</div>';
            }

            function panel(modCls, title, bodyHtml, hint) {
                return '<div class="ts-udash-panel ' + modCls + '" title="' + escapeHtml(hint || '') + '">'
                    + '<div class="ts-udash-panel-label">' + escapeHtml(title) + '</div>'
                    + bodyHtml
                    + '</div>';
            }

            // Designation and role are already in the header, so they get no tiles.
            function buildReportHtml(u, mgr) {
                var m = u.metrics || {};
                var s = u.scores || {};
                var metrics = function (html) { return '<div class="ts-udash-metrics">' + html + '</div>'; };

                return (canSeeSalary(u.id) ? '<div class="ts-udash-salary" id="ts-udash-salary"></div>' : '')
                    + '<div class="ts-udash-row">'
                    +   panel('is-tasks', 'Tasks', metrics(taskTiles(m, u)), 'Overdue and Y Done are live values')
                    + '</div>'
                    + '<div class="ts-udash-row">'
                    +   panel('is-att', 'Attendance', metrics(attendanceTiles(m)))
                    +   panel('is-scores', 'CL scores', '<div class="ts-udash-scores">' + renderScoresGrid(s, mgr) + '</div>')
                    +   panel('is-other', 'Other', metrics(otherTiles(m)), 'Chat dots, announcements and KPIs are live values')
                    + '</div>'
                    + '<div class="ts-udash-charts">'
                    +   chartCard('att', 'Daily active hours')
                    +   chartCard('input', 'Clicks & keys', 'Keystrokes a day (bars) and mouse clicks per active minute (line)')
                    +   chartCard('scores', 'CL score history', 'Snapshots saved when a checkpoint changes')
                    +   chartCard('tat', 'TAT (days)', 'Average turnaround of the tasks closed each day')
                    +   chartCard('time', 'ETC vs ATC', 'Hours')
                    +   chartCard('missed', 'Missed tasks')
                    +   chartCard('given', 'Tasks given', 'Task-G')
                    +   chartCard('si', 'SI added', 'Scope of Improvement added')
                    + '</div>';
            }

            // ---- History charts ---------------------------------------------
            var historyEndpoint = @json(route('tasks.userPerformanceHistory.get'));
            var udashCharts = [];
            var udashState = { userId: null, days: 30, token: 0, history: null };

            function destroyUdashCharts() {
                udashCharts.forEach(function (c) { try { c.destroy(); } catch (e) { /* ignore */ } });
                udashCharts = [];
            }

            function sumArr(a) { return (a || []).reduce(function (t, v) { return t + (Number(v) || 0); }, 0); }

            function setSub(key, text) {
                var sub = el('ts-udash-sub-' + key);
                if (sub) sub.textContent = text || '';
            }

            function drawChart(key, labels, series, o) {
                var mount = el('ts-udash-chart-' + key);
                if (!mount) return;
                mount.innerHTML = '';
                var hasData = series.some(function (s) {
                    return (s.data || []).some(function (v) { return v !== null && v !== undefined; });
                });
                if (!hasData) {
                    mount.innerHTML = '<div class="ts-udash-chart-empty">No history recorded for this period</div>';
                    return;
                }
                if (typeof ApexCharts === 'undefined') {
                    mount.innerHTML = '<div class="ts-udash-chart-empty">Charts unavailable</div>';
                    return;
                }
                o = o || {};
                // Short cards drop the legend (the names go in the heading) and show fewer dates.
                var height = Math.max(90, mount.clientHeight);
                var short = height < 170;
                var colors = o.colors || ['#8b5cf6', '#ec4899', '#f59e0b'];
                var every = short ? Math.max(1, Math.ceil(labels.length / Math.max(2, Math.floor(mount.clientWidth / 62)))) : 1;
                if (short && series.length > 1) {
                    var sub = el('ts-udash-sub-' + key);
                    if (sub) {
                        sub.innerHTML = series.map(function (s, i) {
                            return '<span class="ts-udash-key" style="--key:' + colors[i] + ';">' + escapeHtml(String(s.name).replace(/^CL /, '')) + '</span>';
                        }).join('');
                    }
                }
                var options = {
                    chart: {
                        type: o.type || 'line',
                        height: height,
                        parentHeightOffset: 0,
                        toolbar: { show: false },
                        zoom: { enabled: false },
                        fontFamily: 'inherit',
                        animations: { enabled: false }
                    },
                    series: series,
                    colors: colors,
                    stroke: { curve: 'smooth', width: o.type === 'bar' ? 0 : 2 },
                    markers: { size: o.type === 'bar' || short ? 0 : 2.5, hover: { size: 5 } },
                    plotOptions: { bar: { columnWidth: '70%', borderRadius: 2 } },
                    dataLabels: { enabled: false },
                    grid: { borderColor: '#e2e8f0', strokeDashArray: 4, padding: short ? { top: -16, bottom: -8, left: 4, right: 4 } : {} },
                    legend: { show: series.length > 1 && !short, fontSize: '11px', position: 'top', horizontalAlign: 'right' },
                    xaxis: {
                        categories: short ? labels.map(function (l, i) { return i % every === 0 ? l : ''; }) : labels,
                        tickAmount: short ? undefined : Math.min(labels.length - 1, 10),
                        axisTicks: { show: !short },
                        tooltip: { enabled: false },
                        labels: { rotate: short ? 0 : -45, rotateAlways: false, hideOverlappingLabels: !short, trim: false, style: { fontSize: short ? '9px' : '10px' } }
                    },
                    yaxis: {
                        min: 0,
                        max: o.max,
                        forceNiceScale: true,
                        tickAmount: short ? 2 : undefined,
                        decimalsInFloat: o.decimals === undefined ? 0 : o.decimals,
                        labels: { style: { fontSize: '10px' } }
                    },
                    tooltip: { shared: true, intersect: false, x: { formatter: function (v, opts) { return opts && labels[opts.dataPointIndex] !== undefined ? labels[opts.dataPointIndex] : v; } } }
                };
                // Two measures with their own scales: bars read on the left, the line on the right.
                if (o.dual) {
                    var axis = function (opposite, format) {
                        return { opposite: opposite, min: 0, forceNiceScale: true, tickAmount: short ? 2 : undefined, labels: { style: { fontSize: '10px' }, formatter: format } };
                    };
                    options.yaxis = [
                        axis(false, function (v) { return v === null || v === undefined ? '' : (v >= 1000 ? (Math.round(v / 100) / 10) + 'k' : Math.round(v)); }),
                        axis(true, function (v) { return v === null || v === undefined ? '' : Math.round(v * 10) / 10; })
                    ];
                    options.stroke.width = [0, 2];
                    options.markers.size = [0, short ? 2 : 3];
                }
                var chart = new ApexCharts(mount, options);
                chart.render();
                udashCharts.push(chart);
            }

            // Long ranges are drawn one point per week (Monday first) so the charts stay readable.
            function toWeeks(dates, labels, series) {
                var weeks = [];
                var last = null;
                dates.forEach(function (d, i) {
                    var monday = new Date(d + 'T12:00:00');
                    monday.setDate(monday.getDate() - (monday.getDay() + 6) % 7);
                    if (monday.toDateString() !== last) { weeks.push([]); last = monday.toDateString(); }
                    weeks[weeks.length - 1].push(i);
                });
                var round1 = function (v) { return Math.round(v * 10) / 10; };
                var known = function (list, week) {
                    return week.map(function (i) { return list[i]; }).filter(function (v) { return v !== null && v !== undefined; });
                };
                var total = function (v) { return round1(sumArr(v)); };
                var average = function (v) { return v.length ? round1(sumArr(v) / v.length) : null; };
                var latest = function (v) { return v.length ? v[v.length - 1] : null; };
                var how = { att_hours: average, clicks_min: average, keys: average, tat_days: average, clrr: latest, clmgr: latest, clgen: latest };
                return {
                    labels: weeks.map(function (w) { return labels[w[0]]; }),
                    series: Object.keys(series).reduce(function (out, k) {
                        out[k] = weeks.map(function (w) { return (how[k] || total)(known(series[k] || [], w)); });
                        return out;
                    }, {})
                };
            }

            function renderHistory(h) {
                destroyUdashCharts();
                var D = h.dates || [];
                var L = h.labels || [];
                var S = h.series || {};
                var T = h.totals || {};

                // Task Summary leaves Sundays out of its daily graphs.
                if (document.querySelector('.task-summary-table') && Array.isArray(h.dates)) {
                    var keep = h.dates.map(function (d, i) { return i; }).filter(function (i) {
                        return new Date(h.dates[i] + 'T12:00:00').getDay() !== 0;
                    });
                    var pick = function (list) { return keep.map(function (i) { return list[i]; }); };
                    L = pick(L);
                    D = pick(D);
                    S = Object.keys(S).reduce(function (out, k) { out[k] = pick(S[k] || []); return out; }, {});
                    T = Object.assign({}, T);
                    ['att_hours', 'etc_h', 'atc_h', 'missed', 'given', 'si'].forEach(function (k) {
                        T[k] = Math.round(sumArr(S[k]) * 10) / 10;
                    });
                }
                var n = L.length || 1;
                if (Number(h.days) > 90) {
                    // Don't average over the months before this person had any tracked hours.
                    var first = (S.att_hours || []).findIndex(function (v) { return Number(v) > 0; });
                    if (first > 0) n -= first;
                    var weekly = toWeeks(D, L, S);
                    L = weekly.labels;
                    S = weekly.series;
                }

                setSub('att', 'Total ' + (T.att_hours || 0) + 'h · avg ' + ((T.att_hours || 0) / n).toFixed(1) + 'h/day');
                drawChart('att', L, [{ name: 'Active hours', data: S.att_hours || [] }],
                    { type: 'bar', decimals: 1, colors: ['#8b5cf6'] });

                setSub('input', 'Keys a day · clicks a minute');
                drawChart('input', L, [
                    { name: 'Keys', type: 'column', data: S.keys || [] },
                    { name: 'Clk/min', type: 'line', data: S.clicks_min || [] }
                ], { dual: true, colors: ['#10b981', '#8b5cf6'] });

                setSub('scores', 'Snapshots');
                drawChart('scores', L, [
                    { name: 'CL R&R', data: S.clrr || [] },
                    { name: 'CL Mgr', data: S.clmgr || [] },
                    { name: 'CL Gen', data: S.clgen || [] }
                ], { max: 100, colors: ['#8b5cf6', '#ec4899', '#f59e0b'] });

                setSub('tat', T.avg_tat_days === null || T.avg_tat_days === undefined ? 'No closed tasks' : ('Avg ' + T.avg_tat_days + 'd'));
                drawChart('tat', L, [{ name: 'TAT (days)', data: S.tat_days || [] }],
                    { decimals: 1, colors: ['#7c3aed'] });

                setSub('time', 'ETC ' + (T.etc_h || 0) + 'h · ATC ' + (T.atc_h || 0) + 'h');
                drawChart('time', L, [
                    { name: 'ETC', data: S.etc_h || [] },
                    { name: 'ATC', data: S.atc_h || [] }
                ], { decimals: 1, colors: ['#f59e0b', '#6366f1'] });

                setSub('missed', 'Total ' + (T.missed || 0));
                drawChart('missed', L, [{ name: 'Missed', data: S.missed || [] }],
                    { type: 'bar', colors: ['#f43f5e'] });

                setSub('given', 'Total ' + (T.given || 0));
                drawChart('given', L, [{ name: 'Tasks given', data: S.given || [] }],
                    { type: 'bar', colors: ['#6366f1'] });

                setSub('si', 'Total ' + (T.si || 0));
                drawChart('si', L, [{ name: 'SI added', data: S.si || [] }],
                    { type: 'bar', colors: ['#ec4899'] });
            }

            function setHistoryStatus(text) {
                var st = el('ts-udash-history-status');
                if (st) st.textContent = text || '';
            }

            function loadHistory() {
                if (!udashState.userId) return;
                var token = ++udashState.token;
                setHistoryStatus('Loading history…');
                var url = historyEndpoint + (historyEndpoint.indexOf('?') >= 0 ? '&' : '?')
                    + 'user_id=' + encodeURIComponent(udashState.userId) + '&days=' + udashState.days;
                fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) {
                        return r.json().then(function (data) {
                            if (!r.ok || data.success === false) {
                                throw new Error((data && data.message) || ('Request failed (HTTP ' + r.status + ')'));
                            }
                            return data;
                        });
                    })
                    .then(function (data) {
                        if (token !== udashState.token) return;
                        udashState.history = data;
                        setHistoryStatus(data.days > 90
                            ? 'Last ' + (data.days === 365 ? '1 year' : data.days + ' days') + ' · weekly'
                            : 'Last ' + data.days + ' days');
                        renderHistory(data);
                    })
                    .catch(function (err) {
                        if (token !== udashState.token) return;
                        setHistoryStatus('');
                        document.querySelectorAll('#ts-udash-report .ts-udash-chart-mount').forEach(function (m) {
                            m.innerHTML = '<div class="ts-udash-chart-empty">'
                                + escapeHtml(err && err.message ? err.message : 'Failed to load history.') + '</div>';
                        });
                    });
            }

            (function bindRange() {
                var wrap = el('ts-udash-range');
                if (!wrap) return;
                wrap.addEventListener('click', function (e) {
                    var btn = e.target && e.target.closest && e.target.closest('.ts-udash-range-btn');
                    if (!btn) return;
                    var days = parseInt(btn.getAttribute('data-days'), 10) || 30;
                    if (days === udashState.days) return;
                    udashState.history = null;
                    udashState.days = days;
                    wrap.querySelectorAll('.ts-udash-range-btn').forEach(function (b) {
                        b.classList.toggle('is-active', b === btn);
                    });
                    loadHistory();
                });
                var modal = getModalEl();
                if (modal) {
                    // Chart heights come from the layout, so redraw once it is on screen or resized.
                    var redraw = function () {
                        if (udashState.history && modal.classList.contains('show')) renderHistory(udashState.history);
                    };
                    var resizeTimer = null;
                    modal.addEventListener('shown.bs.modal', redraw);
                    window.addEventListener('resize', function () {
                        clearTimeout(resizeTimer);
                        resizeTimer = setTimeout(redraw, 200);
                    });
                    modal.addEventListener('hidden.bs.modal', function () {
                        udashState.token++;
                        destroyUdashCharts();
                    });
                }
            })();

            function renderScoreCard(color, label, pct) {
                pct = parseInt(pct, 10) || 0;
                return '<div class="ts-udash-score">'
                    + '<div class="ts-udash-ring" style="--ring:' + color + ';--pct:' + Math.min(100, Math.max(0, pct)) + ';">'
                    +   '<span>' + pct + '%</span>'
                    + '</div>'
                    + '<div class="lbl">' + escapeHtml(label) + '</div>'
                    + '</div>';
            }

            function renderScoresGrid(scores, mgr) {
                return renderScoreCard('#8b5cf6', 'CL R&R', scores.clrr_percent || 0)
                    + renderScoreCard('#ec4899', mgr && mgr.has_mgr_checklist ? 'CL Mgr (Combined)' : 'CL Mgr',
                        mgr ? (mgr.combined_percent || 0) : 0)
                    + renderScoreCard('#f59e0b', 'CL Gen', scores.clgen_percent || 0);
            }

            // ---- Salary strip (own figures; the future-salary setter sees everyone's) ----
            var salaryUrl = @json(route('salaryFab.user', ['user' => 0]));
            var viewer = {
                id: @json((int) auth()->id()),
                all: @json(strtolower(trim((string) auth()->user()?->email)) === strtolower(trim((string) config('payroll.future_salary.setter_email', 'president@5core.com'))))
            };
            var salaryToken = 0;

            function canSeeSalary(userId) { return viewer.all || Number(userId) === viewer.id; }

            function money(n, cur) {
                if (n === null || n === undefined || isNaN(Number(n))) return '—';
                return cur.prefix + Number(n).toLocaleString(cur.locale, { maximumFractionDigits: 0 });
            }

            function payCard(cls, icon, label, value, sub, extra) {
                return '<div class="ts-udash-pay ' + cls + '"><span class="ico">' + icon + '</span>'
                    + '<div class="lbl">' + escapeHtml(label) + '</div>'
                    + '<div class="val">' + escapeHtml(value) + '</div>'
                    + '<div class="sub">' + escapeHtml(sub) + '</div>' + (extra || '') + '</div>';
            }

            function salaryHtml(m) {
                var cur = m.currency || { prefix: '₹', locale: 'en-IN' };
                var approved = m.next_increment !== null && m.next_increment !== undefined;
                var boost = (window.salaryDailyBoost && window.salaryDailyBoost()) || ['✨', 'Performance is the plot twist that pays. Make it count.'];
                var path = 'M44 122 C 200 128, 290 60, 430 70 S 650 30, 748 38';
                var goal = m.future_salary === null ? 'goal coming soon' : (Number(m.progress) >= 100 ? 'goal reached 🎉' : 'to your goal');

                var hero = '<div class="ts-udash-hero">'
                    + '<div class="goal">' + Math.round(Number(m.progress) || 0) + '<small>%</small><span>' + goal + '</span></div>'
                    + '<svg viewBox="0 0 800 150" role="img" aria-label="Progress toward the future salary">'
                    +   '<defs><linearGradient id="ts-udash-trail" gradientUnits="userSpaceOnUse" x1="44" y1="0" x2="748" y2="0">'
                    +     '<stop offset="0" stop-color="#22d3ee"/><stop offset=".5" stop-color="#a78bfa"/><stop offset="1" stop-color="#f472b6"/></linearGradient></defs>'
                    +   '<path d="M0 150 L0 122 Q140 98 280 118 T580 106 T800 116 L800 150 Z" fill="#2e1065" opacity=".75"/>'
                    +   '<path d="' + path + '" fill="none" stroke="rgba(255,255,255,.25)" stroke-width="5" stroke-linecap="round" stroke-dasharray="1 12"/>'
                    +   '<path id="ts-udash-progress" d="' + path + '" fill="none" stroke="url(#ts-udash-trail)" stroke-width="7" stroke-linecap="round" stroke-dasharray="0 2000"/>'
                    +   '<line x1="748" y1="38" x2="748" y2="14" stroke="#fff" stroke-width="3"/><path d="M748 14 L768 20 L748 26 Z" fill="#f472b6"/>'
                    +   '<text x="748" y="66" font-size="17" font-weight="800" fill="#fff" text-anchor="middle">GOAL</text>'
                    +   '<text x="44" y="146" font-size="17" font-weight="800" fill="rgba(255,255,255,.7)" text-anchor="middle">START</text>'
                    +   '<g id="ts-udash-rocket" transform="translate(44 116)"><text font-size="34" text-anchor="middle" dominant-baseline="central">🚀</text></g>'
                    + '</svg>'
                    + '<div class="ts-udash-boost"><span>' + escapeHtml(boost[0]) + '</span><b>daily boost</b><span>' + escapeHtml(boost[1]) + '</span></div>'
                    + '</div>';

                var currentSub = m.current_salary === null
                    ? 'No salary recorded yet'
                    : 'PP ' + money(m.salary_pp, cur) + ' + Incr ' + money(m.increment, cur) + (m.month_label ? ' · ' + m.month_label : '');
                var futureSub = m.future_salary === null
                    ? 'Not set by the company yet'
                    : 'Set by the company' + (m.future_updated_at ? ' · ' + m.future_updated_at : '');
                var incrSub = !approved
                    ? 'Not approved yet' + (m.next_month_label ? ' for ' + m.next_month_label : '')
                    : (m.next_from_label ? 'As per Increment page · ' + m.next_from_label : 'Approved for ' + (m.next_month_label || 'next month'));
                var incrNext = approved && m.current_salary !== null
                    ? '<div class="next" title="Current month salary + increment. Subject to Performance &amp; KPI">Next month '
                        + escapeHtml(money(Number(m.current_salary) + Number(m.next_increment), cur)) + '*</div>'
                    : '';
                var hasInc = Number(m.incentive_total) > 0 || Number(m.incentive_count) > 0;
                var days = m.incentive_days_left;
                var incSub = !hasInc ? 'Hit your goals to earn one 🎯'
                    : (m.incentive_count === 1 ? '1 active incentive' : m.incentive_count + ' active incentives')
                        + (days === null || days === undefined ? '' : (days <= 0 ? ' · cutoff today ⏰' : ' · ' + days + 'D left'));

                return hero
                    + payCard('is-current', '💸', 'Current salary', money(m.current_salary, cur), currentSub)
                    + payCard('is-future', '🔮', 'Future salary', money(m.future_salary, cur), futureSub)
                    + payCard(approved ? 'is-approved' : '', '🎁', 'Next month increment',
                        approved ? '+' + money(m.next_increment, cur) : '—', incrSub, incrNext)
                    + payCard('', '₹', 'Incentive', hasInc ? money(m.incentive_total, { prefix: '₹', locale: 'en-IN' }) : 'None yet', incSub);
            }

            // Rocket and trail travel to the progress point.
            function flyRocket(progress) {
                var trail = el('ts-udash-progress'), rocket = el('ts-udash-rocket');
                if (!trail || !rocket) return;
                var length = trail.getTotalLength();
                var target = Math.max(0.02, Math.min(100, Number(progress) || 0) / 100);
                var start = null;
                requestAnimationFrame(function step(ts) {
                    if (start === null) start = ts;
                    var k = Math.min(1, (ts - start) / 1100);
                    var done = length * target * (1 - Math.pow(1 - k, 3));
                    var point = trail.getPointAtLength(done);
                    trail.setAttribute('stroke-dasharray', done + ' ' + length);
                    rocket.setAttribute('transform', 'translate(' + point.x + ' ' + (point.y - 8) + ')');
                    if (k < 1) requestAnimationFrame(step);
                });
            }

            function loadSalary(userId) {
                var box = el('ts-udash-salary');
                var token = ++salaryToken;
                if (!box) return;
                fetch(salaryUrl.replace(/0$/, encodeURIComponent(userId)), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                    .then(function (data) {
                        if (token !== salaryToken) return;
                        box.innerHTML = salaryHtml(data.employee);
                        flyRocket(data.employee.progress);
                    })
                    .catch(function () {
                        if (token !== salaryToken) return;
                        box.remove();
                        if (udashState.history) renderHistory(udashState.history);
                    });
            }

            function renderJunior(j) {
                var m = j.metrics || {};
                var s = j.scores || {};
                return '<div class="ts-udash-junior-card">'
                    + '<img class="ts-udash-junior-avatar" src="' + escapeHtml(j.avatar || '') + '" alt="" loading="lazy" />'
                    + '<div class="min-w-0">'
                    +   '<div class="ts-udash-junior-name">' + escapeHtml(j.name || '—') + '</div>'
                    +   '<div class="ts-udash-junior-des">' + escapeHtml(j.designation || '') + '</div>'
                    + '</div>'
                    + '<div class="ts-udash-junior-pills">'
                    +   '<span class="pill task" title="Tasks">T ' + (m.task || 0) + '</span>'
                    +   '<span class="pill done" title="Done">D ' + (m.done || 0) + '</span>'
                    +   '<span class="pill overdue" title="Overdue">O ' + (m.overdue || 0) + '</span>'
                    +   '<span class="pill score" title="(CL R&R + CL Gen) / 2">Score ' + (s.blend_percent || 0) + '%</span>'
                    + '</div>'
                    + '</div>';
            }

            function applyPayload(data) {
                var u = data.user || {};

                // Header.
                var av = el('ts-udash-user-avatar'); if (av) av.setAttribute('src', u.avatar || '');
                var nm = el('ts-udash-user-name'); if (nm) nm.textContent = u.name || '—';
                var de = el('ts-udash-user-des'); if (de) de.textContent = u.designation || '';
                var pill = rolePill(u.org_level);
                var rp = el('ts-udash-user-role');
                if (rp) {
                    rp.className = 'ts-udash-role-pill ' + pill.cls;
                    rp.textContent = pill.text;
                }

                // Performance report: every factor of the page, grouped like the table.
                destroyUdashCharts();
                var report = el('ts-udash-report');
                if (report) report.innerHTML = buildReportHtml(u, data.mgr || null);
                loadSalary(u.id);

                var first = String(u.name || '').trim().split(' ')[0];
                var greeting = el('ts-udash-greeting');
                if (greeting) {
                    greeting.textContent = Number(u.id) === viewer.id
                        ? 'hey ' + first.toLowerCase() + ', here\'s your glow-up ✨'
                        : first + '\'s glow-up ✨';
                }

                // Juniors.
                var jWrap = el('ts-udash-juniors-list');
                var jEmpty = el('ts-udash-juniors-empty');
                var jCount = el('ts-udash-juniors-count');
                var juniors = Array.isArray(data.juniors) ? data.juniors : [];
                if (jCount) jCount.textContent = String(juniors.length);
                if (jWrap) jWrap.innerHTML = juniors.map(renderJunior).join('');
                if (jEmpty) jEmpty.classList.toggle('d-none', juniors.length > 0);
                if (jWrap) jWrap.classList.toggle('d-none', juniors.length === 0);

                // The team column only shows for people who have, or can have, a team.
                var level = String(u.org_level || '').toLowerCase();
                var box = el('ts-udash-content');
                if (box) box.classList.toggle('no-team', !juniors.length && level !== 'mgr' && level !== 'director');
            }

            function open(userId, userName) {
                if (!userId) {
                    console.warn('[UserDashboard] no user id for', userName);
                    return;
                }
                udashState.token++;
                udashState.userId = null;
                udashState.history = null;
                salaryToken++;
                destroyUdashCharts();
                var greet = el('ts-udash-greeting');
                if (greet) greet.textContent = '';
                var loading = el('ts-udash-loading');
                var content = el('ts-udash-content');
                var errEl = el('ts-udash-error');
                if (errEl) { errEl.classList.add('d-none'); errEl.textContent = ''; }
                if (loading) loading.classList.remove('d-none');
                if (content) content.classList.add('d-none');

                // Pre-fill header from the table row so the modal isn't blank
                // while the AJAX is in flight.
                var nameEl = el('ts-udash-user-name');
                if (nameEl) nameEl.textContent = userName || 'Loading…';
                showModal();

                var url = endpoint + (endpoint.indexOf('?') >= 0 ? '&' : '?') + 'user_id=' + encodeURIComponent(userId);
                fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) {
                        return r.json().then(function (data) {
                            if (!r.ok || data.success === false) {
                                var msg = (data && data.message) ? data.message : 'Request failed (HTTP ' + r.status + ')';
                                throw new Error(msg);
                            }
                            return data;
                        });
                    })
                    .then(function (data) {
                        if (loading) loading.classList.add('d-none');
                        if (content) content.classList.remove('d-none');
                        applyPayload(data);
                        udashState.userId = userId;
                        loadHistory();
                    })
                    .catch(function (err) {
                        if (loading) loading.classList.add('d-none');
                        if (content) content.classList.remove('d-none');
                        if (errEl) {
                            errEl.textContent = err && err.message ? err.message : 'Failed to load dashboard.';
                            errEl.classList.remove('d-none');
                        }
                    });
            }

            window.taskSummaryUserDashboard = { open: open };
        })();
