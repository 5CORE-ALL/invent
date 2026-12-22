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

            function renderMetricTile(label, value, modCls) {
                return '<div class="ts-udash-tile ' + (modCls || '') + '" title="' + escapeHtml(label) + '">'
                    + '<div class="val">' + escapeHtml(value) + '</div>'
                    + '<div class="lbl">' + escapeHtml(label) + '</div>'
                    + '</div>';
            }

            // ---- Performance report: tiles per group -------------------------
            function attendanceTiles(m) {
                var attHours = Math.round(Number(m.l30_hrs) || 0);
                var attTarget = parseInt(m.att_l30_target, 10) || 200;
                var attPct = (m.att_l30_pct !== undefined && m.att_l30_pct !== null)
                    ? parseInt(m.att_l30_pct, 10)
                    : Math.round((attHours / attTarget) * 100);
                return renderMetricTile('ATT', attPct + '%');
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
                return '<div class="ts-udash-tile" title="DAR ' + count + ' of ' + target + '">'
                    + btn
                    + '<div class="val">' + pct + '%<small>' + count + '/' + target + '</small></div>'
                    + '<div class="lbl">DAR</div>'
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
                    + renderMetricTile('ETC P', (m.etc_pending_h || 0) + 'h')
                    + renderMetricTile('ETC', (m.etc_l30_h || 0) + 'h')
                    + renderMetricTile('ATC', (m.atc_l30_h || 0) + 'h')
                    + renderMetricTile('Miss', (m.missed_p30 || 0), 'is-overdue')
                    + renderMetricTile('A Task H', (m.a_task_h || 0) + 'h');
            }

            function otherTiles(m) {
                var inc = Number(m.incentive_amount) || 0;
                var incLabel = inc <= 0 ? '0' : (Math.round(inc / 100) / 10) + 'K';
                var html = renderMetricTile('Chat red', m.chat_red || 0, (m.chat_red || 0) > 0 ? 'is-overdue' : '')
                    + renderMetricTile('Chat yellow', m.chat_yellow || 0)
                    + renderMetricTile('Ann unseen', m.ann_unseen || 0)
                    + renderMetricTile('SI', m.soi_count || 0)
                    + renderMetricTile('Incentive', incLabel);
                (m.kpis || []).forEach(function (k) {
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

                return '<div class="ts-udash-row">'
                    +   panel('is-att', 'Attendance', metrics(attendanceTiles(m)))
                    +   panel('is-tasks', 'Tasks', metrics(taskTiles(m, u)), 'Overdue and Y Done are live values')
                    + '</div>'
                    + '<div class="ts-udash-row">'
                    +   panel('is-scores', 'CL scores', '<div class="ts-udash-scores">' + renderScoresGrid(s, mgr) + '</div>')
                    +   panel('is-other', 'Other', metrics(otherTiles(m)), 'Chat dots, announcements, incentives and KPIs are live values')
                    + '</div>'
                    + '<div class="ts-udash-charts">'
                    +   chartCard('att', 'Daily active hours', '', 'is-wide')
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
                var chart = new ApexCharts(mount, {
                    chart: {
                        type: o.type || 'line',
                        height: Math.max(120, mount.clientHeight),
                        parentHeightOffset: 0,
                        toolbar: { show: false },
                        zoom: { enabled: false },
                        fontFamily: 'inherit',
                        animations: { enabled: false }
                    },
                    series: series,
                    colors: o.colors || ['#0d9488', '#6366f1', '#f59e0b'],
                    stroke: { curve: 'smooth', width: o.type === 'bar' ? 0 : 2 },
                    markers: { size: o.type === 'bar' ? 0 : 2.5, hover: { size: 5 } },
                    plotOptions: { bar: { columnWidth: '70%', borderRadius: 2 } },
                    dataLabels: { enabled: false },
                    grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
                    legend: { show: series.length > 1, fontSize: '11px', position: 'top', horizontalAlign: 'right' },
                    xaxis: {
                        categories: labels,
                        tickAmount: Math.min(labels.length - 1, 10),
                        labels: { rotate: -45, rotateAlways: false, hideOverlappingLabels: true, style: { fontSize: '10px' } }
                    },
                    yaxis: {
                        min: 0,
                        max: o.max,
                        forceNiceScale: true,
                        decimalsInFloat: o.decimals === undefined ? 0 : o.decimals,
                        labels: { style: { fontSize: '10px' } }
                    },
                    tooltip: { shared: true, intersect: false }
                });
                chart.render();
                udashCharts.push(chart);
            }

            function renderHistory(h) {
                destroyUdashCharts();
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
                    S = Object.keys(S).reduce(function (out, k) { out[k] = pick(S[k] || []); return out; }, {});
                    T = Object.assign({}, T);
                    ['att_hours', 'etc_h', 'atc_h', 'missed', 'given', 'si'].forEach(function (k) {
                        T[k] = Math.round(sumArr(S[k]) * 10) / 10;
                    });
                }
                var n = L.length || 1;

                setSub('att', 'Total ' + (T.att_hours || 0) + 'h · avg ' + ((T.att_hours || 0) / n).toFixed(1) + 'h/day');
                drawChart('att', L, [{ name: 'Active hours', data: S.att_hours || [] }],
                    { type: 'bar', decimals: 1, colors: ['#0d9488'] });

                setSub('scores', 'Snapshots');
                drawChart('scores', L, [
                    { name: 'CL R&R', data: S.clrr || [] },
                    { name: 'CL Mgr', data: S.clmgr || [] },
                    { name: 'CL Gen', data: S.clgen || [] }
                ], { max: 100, colors: ['#0e7490', '#1d4ed8', '#b45309'] });

                setSub('tat', T.avg_tat_days === null || T.avg_tat_days === undefined ? 'No closed tasks' : ('Avg ' + T.avg_tat_days + 'd'));
                drawChart('tat', L, [{ name: 'TAT (days)', data: S.tat_days || [] }],
                    { decimals: 1, colors: ['#dc2626'] });

                setSub('time', 'ETC ' + (T.etc_h || 0) + 'h · ATC ' + (T.atc_h || 0) + 'h');
                drawChart('time', L, [
                    { name: 'ETC', data: S.etc_h || [] },
                    { name: 'ATC', data: S.atc_h || [] }
                ], { decimals: 1, colors: ['#b45309', '#0f766e'] });

                setSub('missed', 'Total ' + (T.missed || 0));
                drawChart('missed', L, [{ name: 'Missed', data: S.missed || [] }],
                    { type: 'bar', colors: ['#dc2626'] });

                setSub('given', 'Total ' + (T.given || 0));
                drawChart('given', L, [{ name: 'Tasks given', data: S.given || [] }],
                    { type: 'bar', colors: ['#6366f1'] });

                setSub('si', 'Total ' + (T.si || 0));
                drawChart('si', L, [{ name: 'SI added', data: S.si || [] }],
                    { type: 'bar', colors: ['#f59e0b'] });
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
                        setHistoryStatus('Last ' + data.days + ' days');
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
                return renderScoreCard('#0891b2', 'CL R&R', scores.clrr_percent || 0)
                    + renderScoreCard('#4f46e5', mgr && mgr.has_mgr_checklist ? 'CL Mgr (Combined)' : 'CL Mgr',
                        mgr ? (mgr.combined_percent || 0) : 0)
                    + renderScoreCard('#d97706', 'CL Gen', scores.clgen_percent || 0);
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
                destroyUdashCharts();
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
