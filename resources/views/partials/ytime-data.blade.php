{{--
    Day-by-day Active time, Clicks and Keys for one member (Task Summary).

    Opened from the blue dot (.task-summary-ytime-dot) beside each member's Y Time value.
    Pacific days, newest first, ending yesterday. Data: route tasks.yesterdayTimeHistory.
--}}
<style>
    #taskSummaryYTimeDataModal { z-index: 10800; }
    #taskSummaryYTimeDataModal table { font-size: 0.78rem; font-variant-numeric: tabular-nums; }
    #taskSummaryYTimeDataModal thead { position: sticky; top: 0; background: #fff; z-index: 1; }
    #taskSummaryYTimeDataModal th,
    #taskSummaryYTimeDataModal td { text-align: right; padding: 0.3rem 0.75rem; }
    #taskSummaryYTimeDataModal th:first-child,
    #taskSummaryYTimeDataModal td:first-child { text-align: left; }
    #taskSummaryYTimeDataModal .ts-yt-avg th { background: #eff6ff; color: #1d4ed8; }
    #taskSummaryYTimeDataModal tr.is-empty td { color: #9ca3af; }
</style>

<div class="modal fade" id="taskSummaryYTimeDataModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title mb-0" id="ts-yt-title">History</h6>
                <div class="d-flex align-items-center gap-2">
                    <select id="ts-yt-days" class="form-select form-select-sm" style="width: 115px;" aria-label="Period">
                        <option value="7">7 Days</option>
                        <option value="30" selected>30 Days</option>
                        <option value="60">60 Days</option>
                        <option value="90">90 Days</option>
                    </select>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <p class="text-center text-muted small my-3" id="ts-yt-status"></p>
                <table class="table table-sm table-hover mb-0" id="ts-yt-table" hidden>
                    <thead>
                        <tr>
                            <th scope="col">Date (PT)</th>
                            <th scope="col">Active time</th>
                            <th scope="col">Clicks</th>
                            <th scope="col">Keys</th>
                        </tr>
                        <tr class="ts-yt-avg" title="Average over the days that have data">
                            <th scope="row">Average</th>
                            <th id="ts-yt-avg-time"></th>
                            <th id="ts-yt-avg-clicks"></th>
                            <th id="ts-yt-avg-keys"></th>
                        </tr>
                    </thead>
                    <tbody id="ts-yt-body"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var endpoint = @json(route('tasks.yesterdayTimeHistory'));
        var userId = 0;
        var req = 0;

        function el(id) { return document.getElementById(id); }

        function time(seconds) {
            if (!seconds) return '—';
            var minutes = Math.floor(seconds / 60);
            return Math.floor(minutes / 60) + 'h ' + (minutes % 60) + 'm';
        }

        function count(v) {
            return v === null || v === undefined ? '—' : Math.round(v).toLocaleString('en-US');
        }

        function average(values) {
            if (!values.length) return null;
            return values.reduce(function (t, v) { return t + v; }, 0) / values.length;
        }

        function status(text) {
            el('ts-yt-status').textContent = text;
            el('ts-yt-status').hidden = text === '';
            el('ts-yt-table').hidden = text !== '';
        }

        function render(data) {
            var rows = '';
            var times = [], clicks = [], keys = [];
            for (var i = data.dates.length - 1; i >= 0; i--) {
                var s = data.seconds[i], c = data.clicks[i], k = data.keys[i];
                if (s > 0) times.push(s);
                // Same rule as the Clicks / Keys columns: only days with some input are averaged.
                if (c > 0 || k > 0) { clicks.push(c); keys.push(k); }
                var day = new Date(data.dates[i] + 'T12:00:00').toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
                rows += '<tr' + (!s && c === null ? ' class="is-empty"' : '') + '><td>' + day + '</td><td>' + time(s)
                    + '</td><td>' + count(c) + '</td><td>' + count(k) + '</td></tr>';
            }
            el('ts-yt-body').innerHTML = rows;
            el('ts-yt-avg-time').textContent = time(average(times));
            el('ts-yt-avg-clicks').textContent = count(average(clicks));
            el('ts-yt-avg-keys').textContent = count(average(keys));
            status('');
        }

        function load() {
            var token = ++req;
            status('Loading history…');
            fetch(endpoint + '?user_id=' + userId + '&days=' + encodeURIComponent(el('ts-yt-days').value), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) {
                    return r.json().then(function (data) {
                        if (!r.ok || data.success === false) {
                            throw new Error((data && data.message) || 'Request failed (HTTP ' + r.status + ')');
                        }
                        return data;
                    });
                })
                .then(function (data) {
                    if (token === req) render(data);
                })
                .catch(function (err) {
                    if (token === req) status((err && err.message) || 'Failed to load history.');
                });
        }

        document.addEventListener('click', function (e) {
            var dot = e.target && e.target.closest && e.target.closest('.task-summary-ytime-dot');
            if (!dot) return;
            e.preventDefault();
            e.stopPropagation();
            userId = parseInt(dot.getAttribute('data-user-id'), 10) || 0;
            el('ts-yt-title').textContent = (dot.getAttribute('data-user-name') || 'Member') + ' — History';
            el('ts-yt-days').value = '30';
            var modal = el('taskSummaryYTimeDataModal');
            if (modal.parentElement !== document.body) document.body.appendChild(modal);
            if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modal).show();
            load();
        }, true);

        el('ts-yt-days').addEventListener('change', load);
    })();
</script>
