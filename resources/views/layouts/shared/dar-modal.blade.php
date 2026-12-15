{{--
    Shared DAR (Daily Activity Report) quick-entry modal.

    Included once from the main layout so the modal is available on every page.
    Opened from the topbar "DAR" button, and reused by the DAR index page for
    add/edit. Expose a small global API: window.DarModal.open(row|null).
--}}
@auth
    <style>
        /* Repeatable task rows in the DAR modal. */
        .dar-task-row {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #fcfdff;
            padding: 12px 14px;
            margin-bottom: 12px;
        }
        .dar-task-row__head {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            margin-bottom: 4px;
        }
        .dar-row-remove {
            border: 0;
            background: transparent;
            color: #dc2626;
            cursor: pointer;
            padding: 2px 6px;
            border-radius: 6px;
            line-height: 1;
        }
        .dar-row-remove:hover { background: #fee2e2; }
        .dar-row-remove[disabled] { opacity: 0.35; cursor: not-allowed; }
        .dar-row-time { height: calc(2 * 1.5em + 0.75rem + 2px); }

        /* Time (min) takes 20% of the row, Task the remaining 80%. */
        @media (min-width: 768px) {
            .dar-task-row .dar-col-task { flex: 0 0 auto; width: 80%; }
            .dar-task-row .dar-col-time { flex: 0 0 auto; width: 20%; }
        }

        /* Widen the modal ~20% beyond Bootstrap's modal-lg (800px → 960px). */
        @media (min-width: 992px) {
            .dar-modal-wide { max-width: 960px; }
        }

        .dar-modal-tagline {
            font-size: 13px;
            font-weight: 700;
            color: #0d6efd;
            white-space: nowrap;
        }

        .dar-total-time {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 14px;
            background: #eef2ff;
            color: #3730a3;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #c7d2fe;
            white-space: nowrap;
        }
        .dar-total-time strong { margin-left: 4px; }

        .dar-has-overdue-active .form-check-input {
            border-color: #dc2626;
            background-color: #dc2626;
        }
        /* Next-gen polish */
        #darModal .modal-content {
            border: 0;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(31, 41, 90, 0.28);
        }
        #darModal .modal-header {
            background: linear-gradient(135deg, #eef2ff 0%, #e6f7f4 100%);
            border-bottom: 1px solid #e3e8f5;
            padding: 16px 24px;
        }
        #darModal .modal-footer {
            border-top: 1px solid #eef1f8;
            padding: 14px 24px;
        }
        #darModal .dar-task-row {
            border: 1px solid #e3e8f5;
            border-radius: 14px;
            background: #fbfcff;
            box-shadow: 0 2px 10px rgba(31, 41, 90, 0.04);
            transition: box-shadow 0.15s ease, border-color 0.15s ease;
        }
        #darModal .dar-task-row:focus-within {
            border-color: #a5b4fc;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
        }
        #darModal .form-control {
            border-radius: 10px;
            border-color: #e3e8f5;
        }
        #darModal .form-control:focus {
            border-color: #818cf8;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
        }
        #darModal .btn-primary,
        #darModal button[type="submit"] {
            border: 0;
            border-radius: 10px;
            background: linear-gradient(135deg, #6366f1, #2563eb);
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.3);
        }
        #darModal .dar-total-time {
            background: linear-gradient(135deg, #eef2ff, #e0f2fe);
            border-radius: 999px;
        }

        .dar-appreciation {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px 18px;
            border-radius: 16px;
            color: #fff;
            background: var(--dar-appr-bg, linear-gradient(135deg, #10b981, #06b6d4));
            box-shadow: 0 10px 24px rgba(16, 185, 129, 0.25);
            animation: darApprIn 0.45s ease both;
        }
        .dar-appreciation__icon { font-size: 30px; line-height: 1; }
        .dar-appreciation__title { font-size: 15px; font-weight: 800; letter-spacing: 0.2px; }
        .dar-appreciation__text { font-size: 13px; opacity: 0.95; }
        @keyframes darApprIn {
            from { opacity: 0; transform: translateY(8px) scale(0.98); }
            to   { opacity: 1; transform: none; }
        }

        #darModal .dar-overdue.is-required-missing .form-check-input {
            border-color: #dc2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.15);
        }
        #darModal .dar-overdue.is-required-missing .form-check-label {
            color: #dc2626;
        }

        .dar-has-overdue-active .form-check-label {
            color: #dc2626;
            font-weight: 700;
        }
    </style>

    {{-- Add / Edit modal --}}
    <div class="modal fade" id="darModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered dar-modal-wide">
            <form class="modal-content" id="darForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title d-flex align-items-center gap-2">
                        <span id="darModalTitle">Daily Activity report (DAR)</span>
                        <i class="fas fa-chart-line text-success" title="Performance"></i>
                    </h5>
                    <span class="dar-modal-tagline ms-auto me-3">🚀 Manage Time, Achieve More</span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="dar_id" name="id">
                    <input type="hidden" name="report_date" id="dar_report_date">
                    <input type="hidden" name="user_id" id="dar_user_id" value="{{ auth()->id() }}">

                    {{-- Repeatable task rows (Task / Time Taken) --}}
                    <div id="darTaskRows" class="mt-3"></div>

                    <div class="mt-2 d-flex align-items-center justify-content-between" id="darAddRowWrap">
                        <button type="button" class="btn btn-sm btn-soft-primary" id="darAddRowBtn">
                            <i class="fas fa-plus me-1"></i> Add more
                        </button>
                        <span class="dar-total-time" id="darTotalTime">
                            <i class="fas fa-clock me-1"></i>Total: <strong>0h 0m</strong>
                        </span>
                    </div>

                    {{-- Overdue declaration --}}
                    <div class="dar-overdue mt-4">
                        {{-- Shown instead of the tickboxes when the user has zero overdues. --}}
                        <div class="dar-appreciation" id="darAppreciation" style="display:none;">
                            <span class="dar-appreciation__icon" id="darAppreciationIcon"></span>
                            <div>
                                <div class="dar-appreciation__title" id="darAppreciationTitle"></div>
                                <div class="dar-appreciation__text" id="darAppreciationText"></div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-4" id="darOverdueChoices">
                            <div class="form-check">
                                <input class="form-check-input dar-overdue-toggle" type="checkbox" id="dar_no_overdue">
                                <label class="form-check-label" for="dar_no_overdue">I have no overdues</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input dar-overdue-toggle" type="checkbox" id="dar_has_overdue">
                                <label class="form-check-label" for="dar_has_overdue" id="dar_has_overdue_label">I have overdues</label>
                            </div>
                        </div>

                        <div class="row g-3 mt-1" id="darOverdueFields" style="display:none;">
                            <div class="col-md-4">
                                <label for="dar_overdue_count" class="form-label">How many Overdue</label>
                                <input type="number" min="0" class="form-control" id="dar_overdue_count" placeholder="e.g. 3">
                            </div>
                            <div class="col-md-4">
                                <label for="dar_overdue_reason" class="form-label">Reason</label>
                                <textarea rows="2" class="form-control" id="dar_overdue_reason" placeholder="Why is it overdue?"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label for="dar_overdue_fix" class="form-label">How do I fix this issue</label>
                                <textarea rows="2" class="form-control" id="dar_overdue_fix" placeholder="Your plan to resolve it"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="darSaveBtn">Submit</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        $(function () {
            const modalEl = document.getElementById('darModal');
            if (!modalEl || typeof bootstrap === 'undefined') return;

            const csrf       = $('meta[name="csrf-token"]').attr('content');
            const storeUrl   = @json(route('dar.store'));
            const updateBase = @json(url('dar/update'));
            const overdueCountUrl = @json(route('dar.overdue-count'));

            const modal = new bootstrap.Modal(modalEl);
            const form  = document.getElementById('darForm');

            function fmtDate(d) {
                const m = ('0' + (d.getMonth() + 1)).slice(-2);
                const day = ('0' + d.getDate()).slice(-2);
                return d.getFullYear() + '-' + m + '-' + day;
            }

            // Default the report date to one day prior (yesterday).
            function yesterdayStr() {
                const d = new Date();
                d.setDate(d.getDate() - 1);
                return fmtDate(d);
            }

            // ---- Repeatable task rows ----
            const taskRowsEl = document.getElementById('darTaskRows');
            const addRowBtn  = document.getElementById('darAddRowBtn');
            const addRowWrap = document.getElementById('darAddRowWrap');

            function buildTaskRow(data) {
                data = data || {};
                const row = document.createElement('div');
                row.className = 'dar-task-row';
                row.innerHTML =
                    '<div class="dar-task-row__head">' +
                        '<button type="button" class="dar-row-remove" title="Remove this task">' +
                            '<i class="fas fa-times"></i>' +
                        '</button>' +
                    '</div>' +
                    '<div class="row g-3 align-items-end">' +
                        '<div class="col-md-9 dar-col-task">' +
                            '<label class="form-label">Task</label>' +
                            '<textarea rows="2" class="form-control dar-row-task" placeholder="Describe the task"></textarea>' +
                        '</div>' +
                        '<div class="col-md-3 dar-col-time">' +
                            '<label class="form-label">Time (min)</label>' +
                            '<input type="number" step="1" min="0" maxlength="3" class="form-control dar-row-time" placeholder="30">' +
                        '</div>' +
                    '</div>';
                row.querySelector('.dar-row-time').value = (data.time_taken === 0 || data.time_taken) ? Math.round(Number(data.time_taken)) : '';
                row.querySelector('.dar-row-task').value = data.task || '';
                return row;
            }

            function renumberRows() {
                const rows = taskRowsEl.querySelectorAll('.dar-task-row');
                rows.forEach(function (r) {
                    const rm = r.querySelector('.dar-row-remove');
                    if (rm) rm.disabled = rows.length <= 1;
                });
            }

            function addTaskRow(data) {
                taskRowsEl.appendChild(buildTaskRow(data));
                renumberRows();
                updateTotalTime();
            }

            function resetTaskRows(rowsData) {
                taskRowsEl.innerHTML = '';
                if (rowsData && rowsData.length) {
                    rowsData.forEach(addTaskRow);
                } else {
                    addTaskRow({});
                }
                updateTotalTime();
            }

            function updateTotalTime() {
                const el = document.getElementById('darTotalTime');
                if (!el) return;
                let totalMin = 0;
                taskRowsEl.querySelectorAll('.dar-row-time').forEach(function (inp) {
                    const v = parseInt(inp.value, 10);
                    if (!isNaN(v) && v > 0) totalMin += v;
                });
                const h = Math.floor(totalMin / 60);
                const m = totalMin % 60;
                const strong = el.querySelector('strong');
                if (strong) strong.textContent = h + 'h ' + m + 'm';
            }

            taskRowsEl.addEventListener('input', function (e) {
                if (e.target.classList.contains('dar-row-time')) {
                    updateTotalTime();
                }
            });

            taskRowsEl.addEventListener('click', function (e) {
                const btn = e.target.closest('.dar-row-remove');
                if (!btn || btn.disabled) return;
                const row = btn.closest('.dar-task-row');
                if (row) row.remove();
                renumberRows();
                updateTotalTime();
            });

            // ---- Overdue declaration (mutually-exclusive tickboxes) ----
            const noOverdueEl     = document.getElementById('dar_no_overdue');
            const hasOverdueEl    = document.getElementById('dar_has_overdue');
            const overdueFieldsEl = document.getElementById('darOverdueFields');
            const overdueCountEl  = document.getElementById('dar_overdue_count');
            const overdueReasonEl = document.getElementById('dar_overdue_reason');
            const overdueFixEl    = document.getElementById('dar_overdue_fix');

            function syncOverdueUI() {
                const on = !!(hasOverdueEl && hasOverdueEl.checked);
                if (overdueFieldsEl) overdueFieldsEl.style.display = on ? '' : 'none';
                if (hasOverdueEl) {
                    const wrap = hasOverdueEl.closest('.form-check');
                    if (wrap) wrap.classList.toggle('dar-has-overdue-active', on);
                }
            }

            function clearOverdueFields() {
                if (overdueCountEl)  overdueCountEl.value = '';
                if (overdueReasonEl) overdueReasonEl.value = '';
                if (overdueFixEl)    overdueFixEl.value = '';
            }

            // Auto-fill "How many Overdue" with the selected user's current overdue task count.
            function autofillOverdueCount() {
                if (!overdueCountEl) return;
                const uid = (document.getElementById('dar_user_id') || {}).value || '';
                overdueCountEl.placeholder = 'Loading…';
                $.get(overdueCountUrl, { user_id: uid }, function (res) {
                    if (hasOverdueEl && hasOverdueEl.checked && res && res.count !== undefined && res.count !== null) {
                        overdueCountEl.value = res.count;
                    }
                }).always(function () {
                    overdueCountEl.placeholder = 'e.g. 3';
                });
            }

            function flagOverdueRequired(on) {
                const box = document.querySelector('#darModal .dar-overdue');
                if (box) box.classList.toggle('is-required-missing', !!on);
            }

            // ---- Zero overdues: no declaration needed, show a daily-rotating appreciation instead ----
            const apprEl      = document.getElementById('darAppreciation');
            const choicesEl   = document.getElementById('darOverdueChoices');
            let overdueIsZero = false;

            const APPRECIATIONS = [
                { icon: '🏆', title: 'Champion move!', text: 'Zero overdues. You are setting the standard for the whole team.', bg: 'linear-gradient(135deg,#f59e0b,#ef4444)' },
                { icon: '🚀', title: 'Flying high!', text: 'A clean task list means more time for the work that moves the needle.', bg: 'linear-gradient(135deg,#6366f1,#06b6d4)' },
                { icon: '🌟', title: 'You shine!', text: 'No overdues today. Consistency like this is what gets noticed.', bg: 'linear-gradient(135deg,#8b5cf6,#ec4899)' },
                { icon: '💎', title: 'Pure quality.', text: 'Every task on time. That is real reliability.', bg: 'linear-gradient(135deg,#0ea5e9,#6366f1)' },
                { icon: '🔥', title: 'On fire!', text: 'Nothing pending past its date. Keep the streak alive.', bg: 'linear-gradient(135deg,#f97316,#e11d48)' },
                { icon: '🎯', title: 'Right on target.', text: 'Zero overdues. Precision and discipline, well done.', bg: 'linear-gradient(135deg,#14b8a6,#3b82f6)' },
                { icon: '👏', title: 'Round of applause!', text: 'Thank you for keeping every commitment on time.', bg: 'linear-gradient(135deg,#22c55e,#84cc16)' },
                { icon: '🦁', title: 'Leader energy.', text: 'Staying overdue-free is what leaders do. Proud of this.', bg: 'linear-gradient(135deg,#d97706,#b45309)' },
                { icon: '⚡', title: 'Lightning fast!', text: 'You finish what you start, right on time.', bg: 'linear-gradient(135deg,#eab308,#f97316)' },
                { icon: '🌈', title: 'What a day!', text: 'Clear list, clear mind. Enjoy the win.', bg: 'linear-gradient(135deg,#06b6d4,#a855f7)' },
                { icon: '🥇', title: 'Gold standard.', text: 'Zero overdues is incentive-worthy work. Keep it up.', bg: 'linear-gradient(135deg,#ca8a04,#f59e0b)' },
                { icon: '💪', title: 'Strong work!', text: 'Discipline beats motivation, and you are showing it daily.', bg: 'linear-gradient(135deg,#334155,#6366f1)' },
                { icon: '🎉', title: 'Celebrate this!', text: 'No overdues at all. The team is lucky to have you.', bg: 'linear-gradient(135deg,#ec4899,#f43f5e)' },
                { icon: '🧠', title: 'Smart planning.', text: 'Staying ahead of deadlines is a superpower.', bg: 'linear-gradient(135deg,#0d9488,#2563eb)' },
            ];

            function showAppreciation() {
                const now = new Date();
                const dayOfYear = Math.floor((now - new Date(now.getFullYear(), 0, 0)) / 86400000);
                const a = APPRECIATIONS[dayOfYear % APPRECIATIONS.length];
                document.getElementById('darAppreciationIcon').textContent = a.icon;
                document.getElementById('darAppreciationTitle').textContent = a.title;
                document.getElementById('darAppreciationText').textContent = a.text;
                if (apprEl) {
                    apprEl.style.setProperty('--dar-appr-bg', a.bg);
                    apprEl.style.display = 'flex';
                }
                if (choicesEl) choicesEl.style.display = 'none';
                if (noOverdueEl) noOverdueEl.checked = true;
                if (hasOverdueEl) hasOverdueEl.checked = false;
                flagOverdueRequired(false);
                syncOverdueUI();
            }

            function checkZeroOverdue() {
                const uid = (document.getElementById('dar_user_id') || {}).value || '';
                $.get(overdueCountUrl, { user_id: uid }, function (res) {
                    if (res && res.count !== null && res.count !== undefined && Number(res.count) === 0) {
                        overdueIsZero = true;
                        showAppreciation();
                    }
                });
            }

            function resetOverdue() {
                overdueIsZero = false;
                if (apprEl) apprEl.style.display = 'none';
                if (choicesEl) choicesEl.style.display = '';
                if (noOverdueEl)  noOverdueEl.checked = false;
                if (hasOverdueEl) hasOverdueEl.checked = false;
                flagOverdueRequired(false);
                clearOverdueFields();
                syncOverdueUI();
            }

            if (noOverdueEl) {
                noOverdueEl.addEventListener('change', function () {
                    flagOverdueRequired(false);
                    if (this.checked && hasOverdueEl) hasOverdueEl.checked = false;
                    clearOverdueFields();
                    syncOverdueUI();
                });
            }
            if (hasOverdueEl) {
                hasOverdueEl.addEventListener('change', function () {
                    flagOverdueRequired(false);
                    if (this.checked && noOverdueEl) noOverdueEl.checked = false;
                    syncOverdueUI();
                    if (this.checked) autofillOverdueCount();
                });
            }

            if (addRowBtn) {
                addRowBtn.addEventListener('click', function () { addTaskRow({}); });
            }

            function collectTaskRows() {
                const out = [];
                taskRowsEl.querySelectorAll('.dar-task-row').forEach(function (r) {
                    const task = (r.querySelector('.dar-row-task').value || '').trim();
                    const time = (r.querySelector('.dar-row-time').value || '').trim();
                    if (!task && !time) return; // skip fully-empty rows
                    out.push({ task: task, time_taken: time });
                });
                return out;
            }

            // ---- Open / close ----
            function openModal(row) {
                form.reset();
                resetOverdue();
                if (row && row.id) {
                    document.getElementById('darModalTitle').textContent = 'Daily Activity report (DAR)';
                    document.getElementById('dar_id').value = row.id;
                    document.getElementById('dar_report_date').value = row.report_date || yesterdayStr();
                    document.getElementById('dar_user_id').value = row.user_id || '{{ auth()->id() }}';
                    resetTaskRows([{ task: row.task, time_taken: row.time_taken }]);
                    if (addRowWrap) addRowWrap.style.display = 'none';
                } else {
                    document.getElementById('darModalTitle').textContent = 'Daily Activity report (DAR)';
                    document.getElementById('dar_id').value = '';
                    document.getElementById('dar_report_date').value = yesterdayStr();
                    document.getElementById('dar_user_id').value = '{{ auth()->id() }}';
                    resetTaskRows([]);
                    if (addRowWrap) addRowWrap.style.display = '';
                }
                modal.show();
                checkZeroOverdue();
            }

            // The topbar DAR % is rendered with the page. Paint the figure the save just returned.
            function applyTopbarDar(res) {
                const m = res && res.dar;
                const btn = document.getElementById('darTopbarOpenBtn');
                if (!m || !btn) return;
                const pct = Number(m.dar_l30_pct) || 0;
                const count = Number(m.dar_l30_count) || 0;
                const target = Number(m.dar_l30_target) || 25;
                const title = 'DAR — ' + count + '/' + target + ' last 30 days (' + pct + '%)';
                btn.title = title;
                btn.setAttribute('aria-label', title);
                btn.classList.remove('is-dar-high', 'is-dar-mid', 'is-dar-low');
                btn.classList.add(m.dar_l30_band === 'high' ? 'is-dar-high' : (m.dar_l30_band === 'mid' ? 'is-dar-mid' : 'is-dar-low'));
                const span = btn.querySelector('.topbar-dar-btn__pct');
                if (span) span.textContent = pct + '%';
            }

            // Reload the DAR table if we're on the DAR index page.
            function reloadTableIfPresent() {
                if (window.__darTable && typeof window.__darTable.replaceData === 'function') {
                    window.__darTable.replaceData();
                }
            }

            // ---- Save (create one-or-many, or update single) ----
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                const id         = document.getElementById('dar_id').value;
                const reportDate = document.getElementById('dar_report_date').value;
                const userId     = document.getElementById('dar_user_id').value;
                const btn        = document.getElementById('darSaveBtn');

                if (!reportDate || !userId) {
                    alert('Please select a date and a user.');
                    return;
                }

                const rows = collectTaskRows();
                if (!rows.length) {
                    alert('Please fill in at least one task.');
                    return;
                }

                // Overdue declaration is compulsory: one of the two boxes must be ticked.
                // Not needed when the user has zero overdues (auto-declared, appreciation shown instead).
                if (!overdueIsZero && !(noOverdueEl && noOverdueEl.checked) && !(hasOverdueEl && hasOverdueEl.checked)) {
                    flagOverdueRequired(true);
                    alert('Please select either "I have no overdues" or "I have overdues".');
                    return;
                }

                btn.disabled = true;

                function buildPayload(r) {
                    return {
                        _token: csrf,
                        report_date: reportDate,
                        user_id: userId,
                        task: r.task,
                        time_taken: r.time_taken,
                    };
                }

                function onError(xhr) {
                    let msg = 'Something went wrong.';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    alert(msg);
                }

                if (id) {
                    $.post(updateBase + '/' + id, buildPayload(rows[0]), function (res) {
                        applyTopbarDar(res);
                        modal.hide();
                        reloadTableIfPresent();
                    }).fail(onError).always(function () {
                        btn.disabled = false;
                    });
                    return;
                }

                const requests = rows.map(function (r) {
                    return $.post(storeUrl, buildPayload(r));
                });
                $.when.apply($, requests).done(function () {
                    const last = requests.length === 1 ? arguments[0] : (arguments[arguments.length - 1] || [])[0];
                    applyTopbarDar(last);
                    modal.hide();
                    reloadTableIfPresent();
                }).fail(onError).always(function () {
                    btn.disabled = false;
                });
            });

            // Expose a tiny global API + topbar trigger.
            window.DarModal = { open: openModal };

            const topbarBtn = document.getElementById('darTopbarOpenBtn');
            if (topbarBtn) {
                topbarBtn.addEventListener('click', function () { openModal(null); });
            }
        });
    </script>
@endauth

