{{--
    Y Done history modal (Task Summary).

    Opened from the small green dot beside each member's Y Done badge. Shows tasks completed per day
    (Pacific calendar days, live + deleted Done tasks - the same rule as the Y Done number).
    ApexCharts is loaded by task-summary.blade.php; this script only uses it on click.
--}}
<style>
    .ts-ydone-hist-dot {
        display: inline-block;
        width: 10px;
        height: 10px;
        min-width: 10px;
        margin-right: 0.35rem;
        border-radius: 50%;
        background: #15803d;
        box-shadow: 0 0 0 1px rgba(21, 128, 61, 0.35);
        cursor: pointer;
        vertical-align: middle;
        transition: transform 0.15s ease;
    }
    .ts-ydone-hist-dot:hover { transform: scale(1.35); }
    .ts-ydone-hist-dot:focus-visible { outline: 2px solid #15803d; outline-offset: 2px; }
    #taskSummaryYDoneHistoryModal .modal-content {
        border-radius: 16px;
        border: none;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.18);
    }
    #taskSummaryYDoneHistoryModal .modal-header {
        background: linear-gradient(135deg, #166534, #22c55e);
        color: #fff;
        border-bottom: 0;
        border-top-left-radius: 16px;
        border-top-right-radius: 16px;
    }
    #taskSummaryYDoneHistoryModal .modal-header .btn-close { filter: brightness(0) invert(1); }
    #taskSummaryYDoneHistoryModal .yd-meta { font-size: 0.8rem; opacity: 0.92; }
    #taskSummaryYDoneHistoryModal .yd-current {
        background: rgba(255, 255, 255, 0.18);
        border: 2px solid rgba(255, 255, 255, 0.55);
        border-radius: 999px;
        padding: 0.15em 0.7em;
        font-weight: 800;
        font-size: 0.95rem;
        font-variant-numeric: tabular-nums;
    }
    #ts-yd-chart { min-height: 320px; }
    #ts-yd-loading, #ts-yd-empty { text-align: center; padding: 1.5rem; color: #64748b; }
</style>

<div class="modal fade" id="taskSummaryYDoneHistoryModal" tabindex="-1" aria-labelledby="taskSummaryYDoneHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header flex-column align-items-stretch">
                <div class="d-flex align-items-start w-100">
                    <div class="flex-grow-1 min-w-0">
                        <h5 class="modal-title mb-1" id="taskSummaryYDoneHistoryModalLabel">
                            <i class="ri-line-chart-line me-2" aria-hidden="true"></i>
                            <span id="ts-yd-user">Y Done history</span>
                        </h5>
                        <div class="yd-meta">Tasks completed per day (PT), ending yesterday</div>
                    </div>
                    <div class="d-flex align-items-center gap-2 ms-2">
                        <select id="ts-yd-days" class="form-select form-select-sm" style="width: 92px;" aria-label="Days">
                            <option value="7">7 days</option>
                            <option value="14">14 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="60">60 days</option>
                            <option value="90">90 days</option>
                        </select>
                        <span class="yd-current" id="ts-yd-current" title="Done yesterday">—</span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
            </div>
            <div class="modal-body">
                <div id="ts-yd-loading" class="d-none">
                    <div class="spinner-border text-success" role="status"><span class="visually-hidden">Loading…</span></div>
                    <p class="text-muted small mt-2 mb-0">Loading Y Done history…</p>
                </div>
                <div id="ts-yd-error" class="alert alert-danger d-none" role="alert"></div>
                <div id="ts-yd-content" class="d-none">
                    <div id="ts-yd-total" class="small text-muted mb-1"></div>
                    <div id="ts-yd-chart"></div>
                </div>
                <div id="ts-yd-empty" class="d-none">
                    <i class="ri-line-chart-line d-block mb-2" style="font-size:2rem;color:#94a3b8;"></i>
                    <div class="fw-semibold mb-1">No completed tasks in this period</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var endpoint = @json(route('tasks.yesterdayDoneHistory'));
        var chart = null;
        var current = { userId: 0, userName: '' };

        function el(id) { return document.getElementById(id); }

        function destroyChart() {
            if (chart) { chart.destroy(); chart = null; }
            var mount = el('ts-yd-chart');
            if (mount) mount.innerHTML = '';
        }

        function showModal() {
            var m = el('taskSummaryYDoneHistoryModal');
            if (m && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(m).show();
            }
        }

        function renderChart(data) {
            var mount = el('ts-yd-chart');
            if (!mount) return;
            if (typeof ApexCharts === 'undefined') {
                mount.innerHTML = '<div class="text-muted text-center p-3">Chart library not loaded</div>';
                return;
            }
            destroyChart();
            chart = new ApexCharts(mount, {
                chart: { type: 'bar', height: 340, toolbar: { show: true }, fontFamily: 'inherit', animations: { enabled: true, speed: 500 } },
                series: [{ name: 'Done', data: data.values }],
                colors: ['#16a34a'],
                plotOptions: { bar: { columnWidth: '70%', borderRadius: 2 } },
                dataLabels: { enabled: data.values.length <= 14, style: { fontSize: '11px' } },
                xaxis: {
                    categories: data.labels,
                    tickAmount: Math.min(data.labels.length - 1, 12),
                    labels: { rotate: -45, rotateAlways: false, hideOverlappingLabels: true, style: { fontSize: '10px' } }
                },
                yaxis: { min: 0, forceNiceScale: true, decimalsInFloat: 0, labels: { style: { fontSize: '12px' } } },
                grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
                tooltip: { theme: 'light' }
            });
            chart.render();
        }

        function load() {
            var loading = el('ts-yd-loading');
            var content = el('ts-yd-content');
            var emptyEl = el('ts-yd-empty');
            var errEl = el('ts-yd-error');
            var curEl = el('ts-yd-current');
            var days = el('ts-yd-days') ? el('ts-yd-days').value : '30';

            if (errEl) { errEl.classList.add('d-none'); errEl.textContent = ''; }
            if (loading) loading.classList.remove('d-none');
            if (content) content.classList.add('d-none');
            if (emptyEl) emptyEl.classList.add('d-none');
            destroyChart();

            var url = endpoint + '?days=' + encodeURIComponent(days)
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
                    if (loading) loading.classList.add('d-none');
                    if (curEl) curEl.textContent = String(data.yesterday || 0);
                    if (!data.total) {
                        if (emptyEl) emptyEl.classList.remove('d-none');
                        return;
                    }
                    if (content) content.classList.remove('d-none');
                    var totalEl = el('ts-yd-total');
                    if (totalEl) {
                        totalEl.textContent = 'Total ' + data.total + ' done in the last ' + data.days + ' days · avg '
                            + (data.total / data.days).toFixed(1) + '/day';
                    }
                    renderChart(data);
                })
                .catch(function (err) {
                    if (loading) loading.classList.add('d-none');
                    if (errEl) {
                        errEl.textContent = err && err.message ? err.message : 'Failed to load history.';
                        errEl.classList.remove('d-none');
                    }
                });
        }

        function open(dot) {
            current.userId = parseInt(dot.getAttribute('data-user-id'), 10) || 0;
            current.userName = dot.getAttribute('data-user-name') || '';
            var nameEl = el('ts-yd-user');
            if (nameEl) nameEl.textContent = (current.userName || 'Team') + ' — Y Done history';
            var curEl = el('ts-yd-current');
            if (curEl) curEl.textContent = dot.getAttribute('data-current') || '…';
            showModal();
            load();
        }

        document.addEventListener('click', function (e) {
            var dot = e.target && e.target.closest && e.target.closest('.ts-ydone-hist-dot');
            if (!dot) return;
            e.preventDefault();
            e.stopPropagation();
            open(dot);
        }, true);
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            var dot = e.target && e.target.closest && e.target.closest('.ts-ydone-hist-dot');
            if (!dot) return;
            e.preventDefault();
            e.stopPropagation();
            open(dot);
        }, true);

        var daysSel = el('ts-yd-days');
        if (daysSel) daysSel.addEventListener('change', load);

        var modalEl = el('taskSummaryYDoneHistoryModal');
        if (modalEl) modalEl.addEventListener('hidden.bs.modal', destroyChart);
    })();
</script>
