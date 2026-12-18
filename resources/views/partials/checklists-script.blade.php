{{-- JavaScript only (no script tag): CL R&R, CL Mgr and CL Gen modals. Include inside an existing <script> together with partials.cl-r-and-r, cl-mgr and cl-gen. Opened by clicking .task-summary-clrr-btn / -clmgr-btn / -clgen-btn. --}}
        // -------------------------------------------------------------------
        // CL R&R modal (Checklist for R&R — weighted checkpoints + scoring)
        // -------------------------------------------------------------------
        (function () {
            var csrfToken = (function () {
                var meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? meta.getAttribute('content') : '';
            })();

            var endpoints = {
                get: @json(route('tasks.designationRR.checklist.get')),
                generate: @json(route('tasks.designationRR.checklist.generate')),
                add: @json(route('tasks.designationRR.checklist.add')),
                suggest: @json(route('tasks.designationRR.checklist.suggest')),
                updateBase: @json(url('/tasks/designation-rr/checklist/items')),
                deleteBase: @json(url('/tasks/designation-rr/checklist/items')),
                progress: @json(route('tasks.designationRR.checklist.progress'))
            };

            var state = {
                userId: null,
                userName: '',
                designation: '',
                items: [],
                overall: { percent: 0, earned: 0, total: 0, checked: 0, count: 0 }
            };

            var PANE_IDS = {
                loading: 'ts-clrr-loading',
                aiLoading: 'ts-clrr-ai-loading',
                needsRr: 'ts-clrr-needs-rr',
                empty: 'ts-clrr-empty',
                content: 'ts-clrr-content'
            };

            function el(id) { return document.getElementById(id); }
            function getModalEl() { return document.getElementById('taskSummaryClRrModal'); }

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
                if (!document.getElementById('ts-clrr-fallback-backdrop')) {
                    var bd = document.createElement('div');
                    bd.id = 'ts-clrr-fallback-backdrop';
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
                var bd = document.getElementById('ts-clrr-fallback-backdrop');
                if (bd) bd.remove();
            }

            function showModal() {
                var modalEl = getModalEl();
                if (!modalEl) {
                    console.error('[CL R&R] taskSummaryClRrModal element not found in DOM. Did the partial load?');
                    return;
                }
                var bs = getBsModal();
                if (bs) {
                    bs.show();
                } else {
                    console.warn('[CL R&R] Bootstrap modal API not available; using manual fallback.');
                    fallbackShow(modalEl);
                }
            }

            function showOnly(targetKey) {
                Object.keys(PANE_IDS).forEach(function (key) {
                    var node = el(PANE_IDS[key]);
                    if (node) node.classList.toggle('d-none', key !== targetKey);
                });
            }

            function showError(msg) {
                var node = el('ts-clrr-error');
                if (!node) return;
                node.textContent = msg || 'Something went wrong.';
                node.classList.remove('d-none');
            }

            function clearError() {
                var node = el('ts-clrr-error');
                if (node) {
                    node.classList.add('d-none');
                    node.textContent = '';
                }
            }

            function escapeHtml(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // Re-compute scores entirely client-side so check toggles feel instant.
            // The server computes the canonical numbers on every getDesignationChecklist().
            function recomputeScores() {
                var earnedT = 0, totalT = 0, checkedT = 0, countT = 0;
                state.items.forEach(function (item) {
                    var iE = 0, iT = 0, iC = 0;
                    item.checkpoints.forEach(function (cp) {
                        var w = Math.max(1, parseInt(cp.weightage, 10) || 1);
                        iT += w;
                        if (cp.checked) {
                            iE += w;
                            iC++;
                        }
                    });
                    item.score = {
                        percent: iT > 0 ? Math.round((iE / iT) * 100) : 0,
                        earned: iE,
                        total: iT,
                        checked: iC,
                        count: item.checkpoints.length
                    };
                    earnedT += iE; totalT += iT; checkedT += iC; countT += item.checkpoints.length;
                });
                state.overall = {
                    percent: totalT > 0 ? Math.round((earnedT / totalT) * 100) : 0,
                    earned: earnedT,
                    total: totalT,
                    checked: checkedT,
                    count: countT
                };
            }

            function renderOverall() {
                var fill = el('ts-clrr-modal-progress-fill');
                var score = el('ts-clrr-modal-score');
                var detail = el('ts-clrr-modal-score-detail');
                if (fill) fill.style.width = state.overall.percent + '%';
                if (score) score.textContent = state.overall.percent + '%';
                if (detail) {
                    detail.textContent = state.overall.earned + '/' + state.overall.total
                        + ' points · ' + state.overall.checked + ' of ' + state.overall.count + ' checkpoints done';
                }
            }

            function renderItemScore(itemEl, item) {
                var pctEl = itemEl.querySelector('[data-role="item-score"]');
                var barEl = itemEl.querySelector('[data-role="item-score-bar"]');
                if (pctEl) pctEl.textContent = item.score.percent + '% · ' + item.score.earned + '/' + item.score.total;
                if (barEl) barEl.style.width = item.score.percent + '%';
                itemEl.setAttribute('data-fully-done', item.score.count > 0 && item.score.checked === item.score.count ? 'true' : 'false');
            }

            function renderItems() {
                var list = el('ts-clrr-item-list');
                if (!list) return;
                list.innerHTML = '';

                state.items.forEach(function (item) {
                    var card = document.createElement('div');
                    card.className = 'clrr-item-card';
                    card.setAttribute('data-item-id', item.id);
                    card.setAttribute('data-fully-done', item.score.count > 0 && item.score.checked === item.score.count ? 'true' : 'false');

                    var header = document.createElement('div');
                    header.className = 'clrr-item-header';
                    header.innerHTML =
                        '<div class="clrr-item-title">' + escapeHtml(item.title) + '</div>'
                        + '<button type="button" class="clrr-regen-btn" data-action="regen-item" title="Re-generate checkpoints for this R&R with AI">'
                        + '<i class="ri-refresh-line"></i> AI</button>'
                        + '<span class="clrr-item-score" data-role="item-score">'
                        + item.score.percent + '% · ' + item.score.earned + '/' + item.score.total + '</span>';

                    var barWrap = document.createElement('div');
                    barWrap.className = 'clrr-item-score-bar-wrap';
                    barWrap.innerHTML = '<div class="clrr-item-score-bar-fill" data-role="item-score-bar" style="width:' + item.score.percent + '%;"></div>';

                    card.appendChild(header);
                    card.appendChild(barWrap);

                    item.checkpoints.forEach(function (cp) {
                        var row = document.createElement('div');
                        row.className = 'clrr-checkpoint' + (cp.checked ? ' is-checked' : '');
                        row.setAttribute('data-checkpoint-id', cp.id);

                        var cbId = 'ts-clrr-cb-' + cp.id;
                        var inputHtml = '<input class="form-check-input" type="checkbox" id="' + cbId + '" data-action="toggle" ' + (cp.checked ? 'checked' : '') + ' />';
                        var srcBadge = '<span class="clrr-source-badge ' + (cp.source === 'manual' ? 'is-manual' : '') + '">'
                            + (cp.source === 'ai' ? 'AI' : 'Manual') + '</span>';
                        var bodyHtml = '<div class="clrr-checkpoint-body">'
                            + '<label class="clrr-checkpoint-title" for="' + cbId + '">'
                            + escapeHtml(cp.title) + srcBadge
                            + '</label>'
                            + (cp.description ? '<div class="clrr-checkpoint-desc">' + escapeHtml(cp.description) + '</div>' : '')
                            + '</div>';
                        var actionsHtml = '<div class="clrr-checkpoint-actions">'
                            + '<input type="number" class="form-control form-control-sm clrr-weight-input" min="1" max="10" step="1" '
                            + 'value="' + (parseInt(cp.weightage, 10) || 1) + '" data-action="weight" title="Weightage (1–10)" />'
                            + '<button type="button" class="clrr-delete-btn" data-action="delete" title="Remove checkpoint" aria-label="Remove checkpoint"><i class="ri-delete-bin-line"></i></button>'
                            + '</div>';

                        row.innerHTML = inputHtml + bodyHtml + actionsHtml;
                        card.appendChild(row);
                    });

                    var addRow = document.createElement('div');
                    addRow.className = 'clrr-add-row';
                    addRow.innerHTML =
                        '<input type="text" class="form-control form-control-sm clrr-add-input" placeholder="Add a checkpoint…" maxlength="500" />'
                        + '<input type="number" class="form-control form-control-sm clrr-weight-input" min="1" max="10" step="1" value="1" title="Weightage (1–10)" />'
                        + '<button type="button" class="clrr-add-btn" data-action="add" title="Add the typed checkpoint manually"><i class="ri-add-line"></i> Add</button>'
                        + '<button type="button" class="clrr-ai-suggest-btn" data-action="suggest-ai" title="Ask AI to suggest a new checkpoint contextual to this R&R">'
                        +     '<i class="ri-sparkling-line"></i> Ask AI'
                        + '</button>';
                    card.appendChild(addRow);

                    list.appendChild(card);
                });
            }

            function applyState(data) {
                state.designation = data.designation || '';
                state.items = Array.isArray(data.items) ? data.items : [];
                state.overall = data.overall || { percent: 0, earned: 0, total: 0, checked: 0, count: 0 };
                if (window.taskSummaryMarkChecklist) {
                    var hasClrr = !data.needs_rr_seed && state.items.some(function (item) {
                        return item.checkpoints && item.checkpoints.length > 0;
                    });
                    window.taskSummaryMarkChecklist('clrr', state.designation, hasClrr);
                }

                var desEl = el('ts-clrr-modal-designation');
                if (desEl) {
                    desEl.innerHTML = state.designation
                        ? '<i class="ri-briefcase-line me-1"></i>' + escapeHtml(state.designation)
                        : '<em>No designation set</em>';
                }

                var refresh = el('ts-clrr-refresh-ai-btn');

                if (data.needs_rr_seed) {
                    showOnly('needsRr');
                    if (refresh) refresh.style.display = 'none';
                    renderOverall();
                    return;
                }

                if (data.needs_checklist_seed && (!state.items.some(function (i) { return i.checkpoints.length > 0; }))) {
                    showOnly('empty');
                    if (refresh) refresh.style.display = 'none';
                    renderOverall();
                    return;
                }

                renderItems();
                renderOverall();
                showOnly('content');
                if (refresh) refresh.style.display = 'inline-flex';
            }

            function postJson(url, body, method) {
                return fetch(url, {
                    method: method || 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: body ? JSON.stringify(body) : null
                }).then(function (r) {
                    return r.json().then(function (data) {
                        if (!r.ok || data.success === false) {
                            var msg = (data && data.message) ? data.message : 'Request failed (HTTP ' + r.status + ')';
                            throw new Error(msg);
                        }
                        return data;
                    });
                });
            }

            function loadFromServer() {
                clearError();
                showOnly('loading');
                var params = new URLSearchParams();
                if (state.userId) params.set('user_id', String(state.userId));
                if (state.designation) params.set('designation', state.designation);
                var url = endpoints.get + (endpoints.get.indexOf('?') >= 0 ? '&' : '?') + params.toString();

                fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) {
                        if (!r.ok) throw new Error('Could not load CL R&R (HTTP ' + r.status + ')');
                        return r.json();
                    })
                    .then(applyState)
                    .catch(function (err) {
                        showOnly('content');
                        var list = el('ts-clrr-item-list');
                        if (list) list.innerHTML = '';
                        showError(err && err.message ? err.message : 'Failed to load CL R&R.');
                    });
            }

            function generate(opts) {
                opts = opts || {};
                if (!state.designation) {
                    showError('Designation is required.');
                    return;
                }
                clearError();
                showOnly('aiLoading');
                var body = { designation: state.designation };
                if (opts.force) body.force = true;
                if (opts.item_id) body.item_id = opts.item_id;
                postJson(endpoints.generate, body)
                    .then(function () { loadFromServer(); })
                    .catch(function (err) {
                        showOnly(state.items.length > 0 ? 'content' : 'empty');
                        showError(err.message || 'AI generation failed.');
                    });
            }

            function toggleCheckpoint(cpId, checked) {
                if (!state.userId) {
                    showError('Cannot save: user is missing.');
                    return;
                }
                clearError();
                postJson(endpoints.progress, {
                    user_id: state.userId,
                    designation_rr_checkpoint_id: parseInt(cpId, 10),
                    checked: !!checked
                })
                    .then(function () {
                        state.items.forEach(function (item) {
                            item.checkpoints.forEach(function (cp) {
                                if (String(cp.id) === String(cpId)) {
                                    cp.checked = !!checked;
                                    cp.checked_at = checked ? new Date().toISOString() : null;
                                }
                            });
                        });
                        recomputeScores();
                        // Update only the affected item card + the overall header (no full re-render).
                        var cpRow = document.querySelector('#ts-clrr-item-list .clrr-checkpoint[data-checkpoint-id="' + cpId + '"]');
                        if (cpRow) {
                            cpRow.classList.toggle('is-checked', !!checked);
                            var itemEl = cpRow.closest('.clrr-item-card');
                            var itemId = itemEl ? itemEl.getAttribute('data-item-id') : null;
                            var item = state.items.find(function (i) { return String(i.id) === String(itemId); });
                            if (itemEl && item) renderItemScore(itemEl, item);
                        }
                        renderOverall();
                    })
                    .catch(function (err) {
                        // Revert checkbox visually if the save failed.
                        var cb = document.querySelector('#ts-clrr-item-list .clrr-checkpoint[data-checkpoint-id="' + cpId + '"] input[type="checkbox"]');
                        if (cb) cb.checked = !checked;
                        showError(err.message || 'Could not save check state.');
                    });
            }

            function updateWeight(cpId, weight, fromCard) {
                weight = Math.max(1, Math.min(10, parseInt(weight, 10) || 1));
                clearError();
                postJson(endpoints.updateBase + '/' + encodeURIComponent(cpId), { weightage: weight }, 'PATCH')
                    .then(function () {
                        state.items.forEach(function (item) {
                            item.checkpoints.forEach(function (cp) {
                                if (String(cp.id) === String(cpId)) cp.weightage = weight;
                            });
                        });
                        recomputeScores();
                        if (fromCard) {
                            var itemId = fromCard.getAttribute('data-item-id');
                            var item = state.items.find(function (i) { return String(i.id) === String(itemId); });
                            if (item) renderItemScore(fromCard, item);
                        }
                        renderOverall();
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not update weightage.');
                    });
            }

            function deleteCheckpoint(cpId) {
                if (!window.confirm('Remove this checkpoint? This affects every user with this designation.')) return;
                clearError();
                postJson(endpoints.deleteBase + '/' + encodeURIComponent(cpId), null, 'DELETE')
                    .then(function () {
                        state.items.forEach(function (item) {
                            item.checkpoints = item.checkpoints.filter(function (cp) {
                                return String(cp.id) !== String(cpId);
                            });
                        });
                        recomputeScores();
                        renderItems();
                        renderOverall();
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not delete checkpoint.');
                    });
            }

            function addCheckpointFromCard(card) {
                var addInput = card.querySelector('.clrr-add-input');
                var weightInput = card.querySelectorAll('.clrr-weight-input');
                var weight = 1;
                if (weightInput && weightInput.length > 0) {
                    // The last weight input in this card is the "add row" one.
                    weight = parseInt(weightInput[weightInput.length - 1].value, 10) || 1;
                }
                var title = (addInput && addInput.value || '').trim();
                if (!title) {
                    showError('Enter a checkpoint title first.');
                    return;
                }
                var itemId = parseInt(card.getAttribute('data-item-id'), 10);
                clearError();
                postJson(endpoints.add, {
                    designation_rr_item_id: itemId,
                    title: title,
                    weightage: weight
                })
                    .then(function (data) {
                        if (addInput) addInput.value = '';
                        var item = state.items.find(function (i) { return i.id === itemId; });
                        if (item) {
                            item.checkpoints.push(data.checkpoint);
                            recomputeScores();
                            renderItems();
                            renderOverall();
                        }
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not add checkpoint.');
                    });
            }

            function suggestCheckpointFromCard(card, btn) {
                var itemId = parseInt(card.getAttribute('data-item-id'), 10);
                if (!itemId) return;
                clearError();
                var originalHtml = btn ? btn.innerHTML : '';
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="ri-loader-4-line spin"></i> Thinking…';
                }
                postJson(endpoints.suggest, { designation_rr_item_id: itemId })
                    .then(function (data) {
                        if (btn) { btn.disabled = false; btn.innerHTML = originalHtml; }
                        var item = state.items.find(function (i) { return i.id === itemId; });
                        if (item && data.checkpoint) {
                            item.checkpoints.push(data.checkpoint);
                            recomputeScores();
                            renderItems();
                            renderOverall();
                        }
                    })
                    .catch(function (err) {
                        if (btn) { btn.disabled = false; btn.innerHTML = originalHtml; }
                        showError(err.message || 'AI could not suggest a checkpoint.');
                    });
            }

            // Open from any magnifying-glass CL R&R button.
            document.addEventListener('click', function (e) {
                var target = e.target;
                if (!target || !target.closest) return;

                var openBtn = target.closest('.task-summary-clrr-btn');
                if (openBtn) {
                    e.preventDefault();
                    if (openBtn.disabled) return;
                    state.userId = parseInt(openBtn.getAttribute('data-user-id'), 10) || null;
                    state.userName = openBtn.getAttribute('data-user-name') || '';
                    state.designation = (openBtn.getAttribute('data-designation') || '').trim();
                    state.items = [];
                    state.overall = { percent: 0, earned: 0, total: 0, checked: 0, count: 0 };

                    var userLabel = el('ts-clrr-modal-user');
                    if (userLabel) {
                        userLabel.textContent = state.userName
                            ? (state.userName + ' — CL R&R')
                            : 'CL R&R — Checklist';
                    }
                    renderOverall();
                    clearError();
                    showModal();
                    loadFromServer();
                    return;
                }

                if (target.closest('#ts-clrr-generate-ai-btn')) {
                    e.preventDefault();
                    generate({ force: false });
                    return;
                }
                if (target.closest('#ts-clrr-refresh-ai-btn')) {
                    e.preventDefault();
                    if (!window.confirm('Refresh will replace existing AI-seeded checkpoints with new ones. Continue?')) return;
                    generate({ force: true });
                    return;
                }
                var regenBtn = target.closest('button[data-action="regen-item"]');
                if (regenBtn) {
                    e.preventDefault();
                    var card = regenBtn.closest('.clrr-item-card');
                    if (!card) return;
                    var itemId = parseInt(card.getAttribute('data-item-id'), 10);
                    if (!window.confirm('Re-generate AI checkpoints for this R&R item? Existing checkpoints will be replaced.')) return;
                    generate({ force: true, item_id: itemId });
                    return;
                }
                var addBtn = target.closest('button[data-action="add"]');
                if (addBtn && addBtn.closest('#ts-clrr-item-list')) {
                    e.preventDefault();
                    var addCard = addBtn.closest('.clrr-item-card');
                    if (addCard) addCheckpointFromCard(addCard);
                    return;
                }
                var suggestBtn = target.closest('button[data-action="suggest-ai"]');
                if (suggestBtn && suggestBtn.closest('#ts-clrr-item-list')) {
                    e.preventDefault();
                    var suggestCard = suggestBtn.closest('.clrr-item-card');
                    if (suggestCard) suggestCheckpointFromCard(suggestCard, suggestBtn);
                    return;
                }
                var delBtn = target.closest('#ts-clrr-item-list button[data-action="delete"]');
                if (delBtn) {
                    e.preventDefault();
                    var row = delBtn.closest('.clrr-checkpoint');
                    if (row) deleteCheckpoint(row.getAttribute('data-checkpoint-id'));
                    return;
                }
            });

            // Checkbox toggles.
            document.addEventListener('change', function (e) {
                var t = e.target;
                if (!t || !t.closest) return;
                var cb = t.closest('#ts-clrr-item-list input[type="checkbox"][data-action="toggle"]');
                if (cb) {
                    var row = cb.closest('.clrr-checkpoint');
                    if (row) toggleCheckpoint(row.getAttribute('data-checkpoint-id'), cb.checked);
                    return;
                }
                // Weightage editor on existing checkpoints.
                var w = t.closest('#ts-clrr-item-list .clrr-checkpoint input.clrr-weight-input[data-action="weight"]');
                if (w) {
                    var rowW = w.closest('.clrr-checkpoint');
                    var card = w.closest('.clrr-item-card');
                    if (rowW) updateWeight(rowW.getAttribute('data-checkpoint-id'), w.value, card);
                }
            });

            // Enter in add-input commits the checkpoint.
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') return;
                var t = e.target;
                if (t && t.classList && t.classList.contains('clrr-add-input')) {
                    e.preventDefault();
                    var card = t.closest('.clrr-item-card');
                    if (card) addCheckpointFromCard(card);
                }
            });
        })();

        // -------------------------------------------------------------------
        // CL Mgr modal (Manager / Senior checklist + juniors roll-up score)
        // -------------------------------------------------------------------
        (function () {
            var csrfToken = (function () {
                var meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? meta.getAttribute('content') : '';
            })();

            var endpoints = {
                get: @json(route('tasks.mgrChecklist.get')),
                generate: @json(route('tasks.mgrChecklist.generate')),
                add: @json(route('tasks.mgrChecklist.add')),
                updateBase: @json(url('/tasks/mgr-checklist/items')),
                deleteBase: @json(url('/tasks/mgr-checklist/items')),
                progress: @json(route('tasks.mgrChecklist.progress')),
                juniorsAdd: @json(route('tasks.mgrChecklist.juniors.add')),
                juniorsRemove: @json(route('tasks.mgrChecklist.juniors.remove'))
            };

            var state = {
                userId: null,
                userName: '',
                designation: '',
                items: [],
                juniors: [],
                eligible: [],
                ownScore: { percent: 0, earned: 0, total: 0, checked: 0, count: 0 },
                juniorsScore: { percent: 0, count: 0 },
                combinedScore: { percent: 0, own_weight: 0.6, juniors_weight: 0.4 }
            };

            var PANE_IDS = {
                loading: 'ts-clmgr-loading',
                aiLoading: 'ts-clmgr-ai-loading',
                empty: 'ts-clmgr-empty',
                content: 'ts-clmgr-content'
            };

            function el(id) { return document.getElementById(id); }
            function getModalEl() { return document.getElementById('taskSummaryClMgrModal'); }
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
                if (!document.getElementById('ts-clmgr-fallback-backdrop')) {
                    var bd = document.createElement('div');
                    bd.id = 'ts-clmgr-fallback-backdrop';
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
                var bd = document.getElementById('ts-clmgr-fallback-backdrop');
                if (bd) bd.remove();
            }
            function showModal() {
                var modalEl = getModalEl();
                if (!modalEl) {
                    console.error('[CL Mgr] taskSummaryClMgrModal element not found in DOM. Did the partial load?');
                    return;
                }
                var bs = getBsModal();
                if (bs) bs.show(); else fallbackShow(modalEl);
            }

            function showOnly(key) {
                Object.keys(PANE_IDS).forEach(function (k) {
                    var n = el(PANE_IDS[k]);
                    if (n) n.classList.toggle('d-none', k !== key);
                });
            }
            function showError(msg) {
                var n = el('ts-clmgr-error');
                if (!n) return;
                n.textContent = msg || 'Something went wrong.';
                n.classList.remove('d-none');
            }
            function clearError() {
                var n = el('ts-clmgr-error');
                if (n) { n.classList.add('d-none'); n.textContent = ''; }
            }
            function escapeHtml(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // Recompute Own score (client-side) on toggle/weight change.
            function recomputeOwnScore() {
                var earned = 0, total = 0, checked = 0;
                state.items.forEach(function (i) {
                    var w = Math.max(1, parseInt(i.weightage, 10) || 1);
                    total += w;
                    if (i.checked) { earned += w; checked++; }
                });
                state.ownScore = {
                    percent: total > 0 ? Math.round((earned / total) * 100) : 0,
                    earned: earned,
                    total: total,
                    checked: checked,
                    count: state.items.length
                };
                recomputeCombined();
            }
            function recomputeJuniorsScore() {
                if (state.juniors.length === 0) {
                    state.juniorsScore = { percent: 0, count: 0 };
                } else {
                    var sum = 0;
                    state.juniors.forEach(function (j) { sum += parseInt(j.blend_percent, 10) || 0; });
                    state.juniorsScore = {
                        percent: Math.round(sum / state.juniors.length),
                        count: state.juniors.length
                    };
                }
                recomputeCombined();
            }
            function recomputeCombined() {
                var ownW = parseFloat(state.combinedScore.own_weight) || 0.6;
                var juW = parseFloat(state.combinedScore.juniors_weight) || 0.4;
                var combined;
                if (state.juniors.length === 0) {
                    combined = state.ownScore.percent;
                } else {
                    combined = Math.round((state.ownScore.percent * ownW) + (state.juniorsScore.percent * juW));
                }
                state.combinedScore.percent = combined;
            }

            function renderScores() {
                var oP = el('ts-clmgr-own-pct'); if (oP) oP.textContent = state.ownScore.percent + '%';
                var oS = el('ts-clmgr-own-sub'); if (oS) oS.textContent = state.ownScore.earned + '/' + state.ownScore.total + ' pts · ' + state.ownScore.checked + ' of ' + state.ownScore.count + ' done';
                var jP = el('ts-clmgr-juniors-pct'); if (jP) jP.textContent = state.juniorsScore.percent + '%';
                var jS = el('ts-clmgr-juniors-sub'); if (jS) jS.textContent = state.juniorsScore.count + ' junior' + (state.juniorsScore.count === 1 ? '' : 's');
                var cP = el('ts-clmgr-combined-pct'); if (cP) cP.textContent = state.combinedScore.percent + '%';
                var cS = el('ts-clmgr-combined-sub'); if (cS) {
                    cS.textContent = Math.round((state.combinedScore.own_weight || 0.6) * 100) + '% own · '
                        + Math.round((state.combinedScore.juniors_weight || 0.4) * 100) + '% juniors';
                }
                var fill = el('ts-clmgr-progress-fill'); if (fill) fill.style.width = state.combinedScore.percent + '%';
                var badge = el('ts-clmgr-juniors-badge'); if (badge) badge.textContent = String(state.juniors.length);
            }

            function renderItems() {
                var list = el('ts-clmgr-list');
                if (!list) return;
                list.innerHTML = '';

                // Group by category preserving original order.
                var groups = [];
                var idx = {};
                state.items.forEach(function (it) {
                    var cat = (it.category && String(it.category).trim()) || 'General';
                    if (idx[cat] === undefined) {
                        idx[cat] = groups.length;
                        groups.push({ name: cat, items: [] });
                    }
                    groups[idx[cat]].items.push(it);
                });

                groups.forEach(function (group) {
                    var card = document.createElement('div');
                    card.className = 'clmgr-cat-card';
                    var doneCnt = group.items.filter(function (i) { return i.checked; }).length;
                    var header = document.createElement('div');
                    header.className = 'clmgr-cat-header';
                    header.innerHTML =
                        '<i class="ri-folder-2-line"></i><span>' + escapeHtml(group.name) + '</span>'
                        + '<span class="clmgr-cat-count">' + doneCnt + '/' + group.items.length + '</span>';
                    card.appendChild(header);

                    group.items.forEach(function (it) {
                        var row = document.createElement('div');
                        row.className = 'clmgr-item' + (it.checked ? ' is-checked' : '');
                        row.setAttribute('data-item-id', it.id);
                        var cbId = 'ts-clmgr-cb-' + it.id;
                        var inputHtml = '<input class="form-check-input" type="checkbox" id="' + cbId + '" data-action="toggle" ' + (it.checked ? 'checked' : '') + ' />';
                        var srcBadge = '<span class="clmgr-source-badge ' + (it.source === 'manual' ? 'is-manual' : '') + '">'
                            + (it.source === 'ai' ? 'AI' : 'Manual') + '</span>';
                        var bodyHtml = '<div class="clmgr-item-body">'
                            + '<label class="clmgr-item-title" for="' + cbId + '">'
                            + escapeHtml(it.title) + srcBadge
                            + '</label>'
                            + (it.description ? '<div class="clmgr-item-desc">' + escapeHtml(it.description) + '</div>' : '')
                            + '</div>';
                        var actionsHtml = '<div class="clmgr-item-actions">'
                            + '<input type="number" class="form-control form-control-sm clmgr-weight-input" min="1" max="10" step="1" '
                            + 'value="' + (parseInt(it.weightage, 10) || 1) + '" data-action="weight" title="Weightage (1–10)" />'
                            + '<button type="button" class="clmgr-delete-btn" data-action="delete" title="Remove" aria-label="Remove checkpoint"><i class="ri-delete-bin-line"></i></button>'
                            + '</div>';
                        row.innerHTML = inputHtml + bodyHtml + actionsHtml;
                        card.appendChild(row);
                    });
                    list.appendChild(card);
                });
            }

            function renderJuniors() {
                var list = el('ts-clmgr-juniors-list');
                var empty = el('ts-clmgr-juniors-empty');
                if (!list) return;
                list.innerHTML = '';
                if (state.juniors.length === 0) {
                    if (empty) empty.classList.remove('d-none');
                } else {
                    if (empty) empty.classList.add('d-none');
                    state.juniors.forEach(function (j) {
                        var row = document.createElement('div');
                        row.className = 'clmgr-junior-row';
                        row.setAttribute('data-junior-id', j.id);
                        row.innerHTML =
                            '<div class="clmgr-junior-meta">'
                            + '<div class="clmgr-junior-name">' + escapeHtml(j.name) + '</div>'
                            + '<div class="clmgr-junior-des">' + escapeHtml(j.designation || '—') + '</div>'
                            + '</div>'
                            + '<div class="clmgr-junior-scores">'
                            + '<span class="pill clrr" title="CL R&R %">R ' + j.clrr_percent + '%</span>'
                            + '<span class="pill clgen" title="CL Gen %">G ' + j.clgen_percent + '%</span>'
                            + '<span class="pill blend" title="(R+G)/2 — contributes to manager\u2019s combined score">Avg ' + j.blend_percent + '%</span>'
                            + '</div>'
                            + '<button type="button" class="clmgr-junior-remove" data-action="remove-junior" title="Unassign junior"><i class="ri-close-line"></i></button>';
                        list.appendChild(row);
                    });
                }
                // Refresh the eligible-juniors select.
                var sel = el('ts-clmgr-add-junior');
                if (sel) {
                    sel.innerHTML = '<option value="">Select a team member…</option>';
                    state.eligible.forEach(function (u) {
                        var opt = document.createElement('option');
                        opt.value = String(u.id);
                        opt.textContent = u.name + (u.designation ? ' — ' + u.designation : '');
                        sel.appendChild(opt);
                    });
                }
            }

            function applyState(data) {
                state.designation = data.designation || '';
                state.items = Array.isArray(data.items) ? data.items : [];
                if (window.taskSummaryMarkChecklist) {
                    window.taskSummaryMarkChecklist('clmgr', state.designation, state.items.length > 0);
                }
                state.juniors = Array.isArray(data.juniors) ? data.juniors : [];
                state.eligible = Array.isArray(data.eligible_juniors) ? data.eligible_juniors : [];
                state.ownScore = data.own_score || { percent: 0, earned: 0, total: 0, checked: 0, count: 0 };
                state.juniorsScore = data.juniors_score || { percent: 0, count: 0 };
                state.combinedScore = data.combined_score || { percent: 0, own_weight: 0.6, juniors_weight: 0.4 };

                var desEl = el('ts-clmgr-modal-designation');
                if (desEl) {
                    desEl.innerHTML = state.designation
                        ? '<i class="ri-briefcase-line me-1"></i>' + escapeHtml(state.designation)
                        : '<em>No designation set</em>';
                }

                var refresh = el('ts-clmgr-refresh-ai-btn');

                if (data.needs_seed && state.items.length === 0) {
                    renderScores();
                    if (refresh) refresh.style.display = 'none';
                    showOnly('empty');
                    return;
                }

                renderItems();
                renderJuniors();
                renderScores();
                showOnly('content');
                if (refresh) refresh.style.display = 'inline-flex';
            }

            function postJson(url, body, method) {
                return fetch(url, {
                    method: method || 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: body ? JSON.stringify(body) : null
                }).then(function (r) {
                    return r.json().then(function (data) {
                        if (!r.ok || data.success === false) {
                            var msg = (data && data.message) ? data.message : 'Request failed (HTTP ' + r.status + ')';
                            throw new Error(msg);
                        }
                        return data;
                    });
                });
            }

            function loadFromServer() {
                clearError();
                showOnly('loading');
                var params = new URLSearchParams();
                if (state.userId) params.set('user_id', String(state.userId));
                if (state.designation) params.set('designation', state.designation);
                var url = endpoints.get + (endpoints.get.indexOf('?') >= 0 ? '&' : '?') + params.toString();
                fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) {
                        if (!r.ok) throw new Error('Could not load CL Mgr (HTTP ' + r.status + ')');
                        return r.json();
                    })
                    .then(applyState)
                    .catch(function (err) {
                        showOnly('content');
                        var list = el('ts-clmgr-list');
                        if (list) list.innerHTML = '';
                        showError(err && err.message ? err.message : 'Failed to load CL Mgr.');
                    });
            }

            function generate(opts) {
                opts = opts || {};
                if (!state.designation) {
                    showError('Designation is required.');
                    return;
                }
                clearError();
                showOnly('aiLoading');
                var body = { designation: state.designation };
                if (opts.force) body.force = true;
                postJson(endpoints.generate, body)
                    .then(function () { loadFromServer(); })
                    .catch(function (err) {
                        showOnly(state.items.length > 0 ? 'content' : 'empty');
                        showError(err.message || 'AI generation failed.');
                    });
            }

            function toggleItem(itemId, checked) {
                if (!state.userId) {
                    showError('Cannot save: user is missing.');
                    return;
                }
                clearError();
                postJson(endpoints.progress, {
                    user_id: state.userId,
                    designation_mgr_checkpoint_id: parseInt(itemId, 10),
                    checked: !!checked
                })
                    .then(function () {
                        state.items.forEach(function (i) {
                            if (String(i.id) === String(itemId)) {
                                i.checked = !!checked;
                                i.checked_at = checked ? new Date().toISOString() : null;
                            }
                        });
                        recomputeOwnScore();
                        renderItems();
                        renderScores();
                    })
                    .catch(function (err) {
                        var cb = document.querySelector('#ts-clmgr-list .clmgr-item[data-item-id="' + itemId + '"] input[type="checkbox"]');
                        if (cb) cb.checked = !checked;
                        showError(err.message || 'Could not save check state.');
                    });
            }

            function updateWeight(itemId, weight) {
                weight = Math.max(1, Math.min(10, parseInt(weight, 10) || 1));
                clearError();
                postJson(endpoints.updateBase + '/' + encodeURIComponent(itemId), { weightage: weight }, 'PATCH')
                    .then(function () {
                        state.items.forEach(function (i) {
                            if (String(i.id) === String(itemId)) i.weightage = weight;
                        });
                        recomputeOwnScore();
                        renderScores();
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not update weightage.');
                    });
            }

            function deleteItem(itemId) {
                if (!window.confirm('Remove this checkpoint from the manager checklist? Affects every user with this designation.')) return;
                clearError();
                postJson(endpoints.deleteBase + '/' + encodeURIComponent(itemId), null, 'DELETE')
                    .then(function () {
                        state.items = state.items.filter(function (i) { return String(i.id) !== String(itemId); });
                        recomputeOwnScore();
                        renderItems();
                        renderScores();
                        if (window.taskSummaryMarkChecklist) {
                            window.taskSummaryMarkChecklist('clmgr', state.designation, state.items.length > 0);
                        }
                        if (state.items.length === 0) showOnly('empty');
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not delete checkpoint.');
                    });
            }

            function addItem() {
                var t = el('ts-clmgr-add-title');
                var c = el('ts-clmgr-add-category');
                var w = el('ts-clmgr-add-weight');
                var btn = el('ts-clmgr-add-btn');
                var title = (t && t.value || '').trim();
                if (!title) {
                    showError('Enter a checkpoint title first.');
                    return;
                }
                if (!state.designation) {
                    showError('Designation is required.');
                    return;
                }
                var payload = {
                    designation: state.designation,
                    title: title,
                    category: (c && c.value || '').trim() || null,
                    weightage: parseInt((w && w.value) || '1', 10) || 1
                };
                clearError();
                if (btn) btn.disabled = true;
                postJson(endpoints.add, payload)
                    .then(function (data) {
                        if (btn) btn.disabled = false;
                        if (t) t.value = '';
                        state.items.push(data.item);
                        recomputeOwnScore();
                        renderItems();
                        renderScores();
                        if (window.taskSummaryMarkChecklist) {
                            window.taskSummaryMarkChecklist('clmgr', state.designation, state.items.length > 0);
                        }
                    })
                    .catch(function (err) {
                        if (btn) btn.disabled = false;
                        showError(err.message || 'Could not add checkpoint.');
                    });
            }

            function addJunior() {
                var sel = el('ts-clmgr-add-junior');
                if (!sel || !sel.value) {
                    showError('Select a team member first.');
                    return;
                }
                if (!state.userId) {
                    showError('Manager user is missing.');
                    return;
                }
                var jid = parseInt(sel.value, 10);
                clearError();
                postJson(endpoints.juniorsAdd, {
                    manager_user_id: state.userId,
                    junior_user_id: jid
                })
                    .then(function (data) {
                        state.juniors.push(data.junior);
                        state.eligible = state.eligible.filter(function (u) { return parseInt(u.id, 10) !== jid; });
                        recomputeJuniorsScore();
                        renderJuniors();
                        renderScores();
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not add junior.');
                    });
            }

            function removeJunior(juniorId) {
                if (!window.confirm('Unassign this junior from the manager? Their score will no longer contribute.')) return;
                clearError();
                postJson(endpoints.juniorsRemove, {
                    manager_user_id: state.userId,
                    junior_user_id: parseInt(juniorId, 10)
                }, 'DELETE')
                    .then(function () {
                        var removed = state.juniors.find(function (j) { return String(j.id) === String(juniorId); });
                        state.juniors = state.juniors.filter(function (j) { return String(j.id) !== String(juniorId); });
                        if (removed) {
                            state.eligible.push({
                                id: removed.id,
                                name: removed.name,
                                email: removed.email,
                                designation: removed.designation
                            });
                            state.eligible.sort(function (a, b) { return String(a.name).localeCompare(String(b.name)); });
                        }
                        recomputeJuniorsScore();
                        renderJuniors();
                        renderScores();
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not remove junior.');
                    });
            }

            // Open from any CL Mgr magnifying-glass button.
            document.addEventListener('click', function (e) {
                var target = e.target;
                if (!target || !target.closest) return;

                var openBtn = target.closest('.task-summary-clmgr-btn');
                if (openBtn) {
                    e.preventDefault();
                    if (openBtn.disabled) return;
                    state.userId = parseInt(openBtn.getAttribute('data-user-id'), 10) || null;
                    state.userName = openBtn.getAttribute('data-user-name') || '';
                    state.designation = (openBtn.getAttribute('data-designation') || '').trim();
                    state.items = [];
                    state.juniors = [];
                    state.eligible = [];
                    state.ownScore = { percent: 0, earned: 0, total: 0, checked: 0, count: 0 };
                    state.juniorsScore = { percent: 0, count: 0 };
                    state.combinedScore = { percent: 0, own_weight: 0.6, juniors_weight: 0.4 };
                    var userLabel = el('ts-clmgr-modal-user');
                    if (userLabel) {
                        userLabel.textContent = state.userName
                            ? (state.userName + ' — CL Mgr')
                            : 'CL Mgr — Manager Checklist';
                    }
                    // Reset to checklist tab.
                    document.querySelectorAll('#taskSummaryClMgrModal .clmgr-tab').forEach(function (b) {
                        var on = b.getAttribute('data-tab') === 'checklist';
                        b.classList.toggle('is-active', on);
                        b.setAttribute('aria-selected', on ? 'true' : 'false');
                    });
                    document.querySelectorAll('#taskSummaryClMgrModal [data-pane]').forEach(function (p) {
                        p.classList.toggle('d-none', p.getAttribute('data-pane') !== 'checklist');
                    });
                    var addT = el('ts-clmgr-add-title'); if (addT) addT.value = '';
                    renderScores();
                    clearError();
                    showModal();
                    loadFromServer();
                    return;
                }

                // Tab switching inside the modal.
                var tabBtn = target.closest('#taskSummaryClMgrModal .clmgr-tab');
                if (tabBtn) {
                    e.preventDefault();
                    var name = tabBtn.getAttribute('data-tab');
                    document.querySelectorAll('#taskSummaryClMgrModal .clmgr-tab').forEach(function (b) {
                        var on = b === tabBtn;
                        b.classList.toggle('is-active', on);
                        b.setAttribute('aria-selected', on ? 'true' : 'false');
                    });
                    document.querySelectorAll('#taskSummaryClMgrModal [data-pane]').forEach(function (p) {
                        p.classList.toggle('d-none', p.getAttribute('data-pane') !== name);
                    });
                    return;
                }

                if (target.closest('#ts-clmgr-generate-ai-btn')) {
                    e.preventDefault();
                    generate({ force: false });
                    return;
                }
                if (target.closest('#ts-clmgr-refresh-ai-btn')) {
                    e.preventDefault();
                    if (!window.confirm('Refresh will replace existing manager checkpoints for this designation with new AI-generated ones. Continue?')) return;
                    generate({ force: true });
                    return;
                }
                if (target.closest('#ts-clmgr-add-btn')) {
                    e.preventDefault();
                    addItem();
                    return;
                }
                if (target.closest('#ts-clmgr-add-junior-btn')) {
                    e.preventDefault();
                    addJunior();
                    return;
                }
                var del = target.closest('#ts-clmgr-list button[data-action="delete"]');
                if (del) {
                    e.preventDefault();
                    var row = del.closest('.clmgr-item');
                    if (row) deleteItem(row.getAttribute('data-item-id'));
                    return;
                }
                var rem = target.closest('#ts-clmgr-juniors-list button[data-action="remove-junior"]');
                if (rem) {
                    e.preventDefault();
                    var jrow = rem.closest('.clmgr-junior-row');
                    if (jrow) removeJunior(jrow.getAttribute('data-junior-id'));
                    return;
                }
            });

            // Toggles + weight changes via delegated change handler.
            document.addEventListener('change', function (e) {
                var t = e.target;
                if (!t || !t.closest) return;
                var cb = t.closest('#ts-clmgr-list input[type="checkbox"][data-action="toggle"]');
                if (cb) {
                    var row = cb.closest('.clmgr-item');
                    if (row) toggleItem(row.getAttribute('data-item-id'), cb.checked);
                    return;
                }
                var w = t.closest('#ts-clmgr-list input.clmgr-weight-input[data-action="weight"]');
                if (w) {
                    var rowW = w.closest('.clmgr-item');
                    if (rowW) updateWeight(rowW.getAttribute('data-item-id'), w.value);
                }
            });

            // Enter in add inputs commits the new checkpoint.
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') return;
                var t = e.target;
                if (!t) return;
                if (t.id === 'ts-clmgr-add-title' || t.id === 'ts-clmgr-add-category' || t.id === 'ts-clmgr-add-weight') {
                    e.preventDefault();
                    addItem();
                }
            });
        })();

        // -------------------------------------------------------------------
        // CL Gen modal (Global / General team-wide checklist + score)
        // -------------------------------------------------------------------
        (function () {
            var csrfToken = (function () {
                var meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? meta.getAttribute('content') : '';
            })();

            var endpoints = {
                get: @json(route('tasks.generalChecklist.get')),
                generate: @json(route('tasks.generalChecklist.generate')),
                add: @json(route('tasks.generalChecklist.add')),
                updateBase: @json(url('/tasks/general-checklist/items')),
                deleteBase: @json(url('/tasks/general-checklist/items')),
                progress: @json(route('tasks.generalChecklist.progress'))
            };

            var state = {
                userId: null,
                userName: '',
                items: [],
                score: { percent: 0, earned: 0, total: 0, checked: 0, count: 0 }
            };

            var PANE_IDS = {
                loading: 'ts-clgen-loading',
                aiLoading: 'ts-clgen-ai-loading',
                empty: 'ts-clgen-empty',
                content: 'ts-clgen-content'
            };

            function el(id) { return document.getElementById(id); }
            function getModalEl() { return document.getElementById('taskSummaryClGenModal'); }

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
                if (!document.getElementById('ts-clgen-fallback-backdrop')) {
                    var bd = document.createElement('div');
                    bd.id = 'ts-clgen-fallback-backdrop';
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
                var bd = document.getElementById('ts-clgen-fallback-backdrop');
                if (bd) bd.remove();
            }

            function showModal() {
                var modalEl = getModalEl();
                if (!modalEl) {
                    console.error('[CL Gen] taskSummaryClGenModal element not found in DOM. Did the partial load?');
                    return;
                }
                var bs = getBsModal();
                if (bs) bs.show(); else fallbackShow(modalEl);
            }

            function showOnly(key) {
                Object.keys(PANE_IDS).forEach(function (k) {
                    var n = el(PANE_IDS[k]);
                    if (n) n.classList.toggle('d-none', k !== key);
                });
            }

            function showError(msg) {
                var n = el('ts-clgen-error');
                if (!n) return;
                n.textContent = msg || 'Something went wrong.';
                n.classList.remove('d-none');
            }

            function clearError() {
                var n = el('ts-clgen-error');
                if (n) { n.classList.add('d-none'); n.textContent = ''; }
            }

            function escapeHtml(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // Optimistic client-side recompute so toggles feel instant.
            function recomputeScore() {
                var earned = 0, total = 0, checked = 0;
                state.items.forEach(function (i) {
                    var w = Math.max(1, parseInt(i.weightage, 10) || 1);
                    total += w;
                    if (i.checked) {
                        earned += w;
                        checked++;
                    }
                });
                state.score = {
                    percent: total > 0 ? Math.round((earned / total) * 100) : 0,
                    earned: earned,
                    total: total,
                    checked: checked,
                    count: state.items.length
                };
            }

            function renderScore() {
                var fill = el('ts-clgen-modal-progress-fill');
                var sc = el('ts-clgen-modal-score');
                var detail = el('ts-clgen-modal-score-detail');
                if (fill) fill.style.width = state.score.percent + '%';
                if (sc) sc.textContent = state.score.percent + '%';
                if (detail) {
                    detail.textContent = state.score.earned + '/' + state.score.total
                        + ' points · ' + state.score.checked + ' of ' + state.score.count + ' checks done';
                }
            }

            function renderItems() {
                var list = el('ts-clgen-list');
                if (!list) return;
                list.innerHTML = '';

                // Group by category (preserve original order across categories
                // by walking the items array and bucketing the first time we
                // see each category).
                var groups = []; // [{name, items}]
                var idxByCat = {};
                state.items.forEach(function (it) {
                    var cat = (it.category && String(it.category).trim()) || 'General';
                    if (idxByCat[cat] === undefined) {
                        idxByCat[cat] = groups.length;
                        groups.push({ name: cat, items: [] });
                    }
                    groups[idxByCat[cat]].items.push(it);
                });

                groups.forEach(function (group) {
                    var card = document.createElement('div');
                    card.className = 'clgen-cat-card';
                    var doneInCat = group.items.filter(function (i) { return i.checked; }).length;

                    var header = document.createElement('div');
                    header.className = 'clgen-cat-header';
                    header.innerHTML =
                        '<i class="ri-folder-2-line"></i><span>' + escapeHtml(group.name) + '</span>'
                        + '<span class="clgen-cat-count">' + doneInCat + '/' + group.items.length + '</span>';
                    card.appendChild(header);

                    group.items.forEach(function (it) {
                        var row = document.createElement('div');
                        row.className = 'clgen-item' + (it.checked ? ' is-checked' : '');
                        row.setAttribute('data-item-id', it.id);

                        var cbId = 'ts-clgen-cb-' + it.id;
                        var inputHtml = '<input class="form-check-input" type="checkbox" id="' + cbId + '" data-action="toggle" ' + (it.checked ? 'checked' : '') + ' />';
                        var srcBadge = '<span class="clgen-source-badge ' + (it.source === 'manual' ? 'is-manual' : '') + '">'
                            + (it.source === 'ai' ? 'AI' : 'Manual') + '</span>';
                        var bodyHtml = '<div class="clgen-item-body">'
                            + '<label class="clgen-item-title" for="' + cbId + '">'
                            + escapeHtml(it.title) + srcBadge
                            + '</label>'
                            + (it.description ? '<div class="clgen-item-desc">' + escapeHtml(it.description) + '</div>' : '')
                            + '</div>';
                        var actionsHtml = '<div class="clgen-item-actions">'
                            + '<input type="number" class="form-control form-control-sm clgen-weight-input" min="1" max="10" step="1" '
                            + 'value="' + (parseInt(it.weightage, 10) || 1) + '" data-action="weight" title="Weightage (1–10)" />'
                            + '<button type="button" class="clgen-delete-btn" data-action="delete" title="Remove" aria-label="Remove checkpoint"><i class="ri-delete-bin-line"></i></button>'
                            + '</div>';

                        row.innerHTML = inputHtml + bodyHtml + actionsHtml;
                        card.appendChild(row);
                    });

                    list.appendChild(card);
                });
            }

            function applyState(data) {
                state.items = Array.isArray(data.items) ? data.items : [];
                state.score = data.score || { percent: 0, earned: 0, total: 0, checked: 0, count: 0 };
                if (window.taskSummaryMarkChecklist) {
                    window.taskSummaryMarkChecklist('clgen', '', !(data.needs_seed || state.items.length === 0));
                }
                renderScore();
                if (data.needs_seed || state.items.length === 0) {
                    var refresh = el('ts-clgen-refresh-ai-btn');
                    if (refresh) refresh.style.display = 'none';
                    showOnly('empty');
                    return;
                }
                renderItems();
                showOnly('content');
                var refreshBtn = el('ts-clgen-refresh-ai-btn');
                if (refreshBtn) refreshBtn.style.display = 'inline-flex';
            }

            function postJson(url, body, method) {
                return fetch(url, {
                    method: method || 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: body ? JSON.stringify(body) : null
                }).then(function (r) {
                    return r.json().then(function (data) {
                        if (!r.ok || data.success === false) {
                            var msg = (data && data.message) ? data.message : 'Request failed (HTTP ' + r.status + ')';
                            throw new Error(msg);
                        }
                        return data;
                    });
                });
            }

            function loadFromServer() {
                clearError();
                showOnly('loading');
                var params = new URLSearchParams();
                if (state.userId) params.set('user_id', String(state.userId));
                var url = endpoints.get + (endpoints.get.indexOf('?') >= 0 ? '&' : '?') + params.toString();
                fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) {
                        if (!r.ok) throw new Error('Could not load General Checklist (HTTP ' + r.status + ')');
                        return r.json();
                    })
                    .then(applyState)
                    .catch(function (err) {
                        showOnly('content');
                        var list = el('ts-clgen-list');
                        if (list) list.innerHTML = '';
                        showError(err && err.message ? err.message : 'Failed to load.');
                    });
            }

            function generate(opts) {
                opts = opts || {};
                clearError();
                showOnly('aiLoading');
                postJson(endpoints.generate, opts.force ? { force: true } : {})
                    .then(function () { loadFromServer(); })
                    .catch(function (err) {
                        showOnly(state.items.length > 0 ? 'content' : 'empty');
                        showError(err.message || 'AI generation failed.');
                    });
            }

            function toggleItem(itemId, checked) {
                if (!state.userId) {
                    showError('Cannot save: user is missing.');
                    return;
                }
                clearError();
                postJson(endpoints.progress, {
                    user_id: state.userId,
                    general_checklist_item_id: parseInt(itemId, 10),
                    checked: !!checked
                })
                    .then(function () {
                        state.items.forEach(function (i) {
                            if (String(i.id) === String(itemId)) {
                                i.checked = !!checked;
                                i.checked_at = checked ? new Date().toISOString() : null;
                            }
                        });
                        recomputeScore();
                        var row = document.querySelector('#ts-clgen-list .clgen-item[data-item-id="' + itemId + '"]');
                        if (row) row.classList.toggle('is-checked', !!checked);
                        // Refresh the category counter on the affected group.
                        renderItems();
                        renderScore();
                    })
                    .catch(function (err) {
                        var cb = document.querySelector('#ts-clgen-list .clgen-item[data-item-id="' + itemId + '"] input[type="checkbox"]');
                        if (cb) cb.checked = !checked;
                        showError(err.message || 'Could not save check state.');
                    });
            }

            function updateWeight(itemId, weight) {
                weight = Math.max(1, Math.min(10, parseInt(weight, 10) || 1));
                clearError();
                postJson(endpoints.updateBase + '/' + encodeURIComponent(itemId), { weightage: weight }, 'PATCH')
                    .then(function () {
                        state.items.forEach(function (i) {
                            if (String(i.id) === String(itemId)) i.weightage = weight;
                        });
                        recomputeScore();
                        renderScore();
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not update weightage.');
                    });
            }

            function deleteItem(itemId) {
                if (!window.confirm('Remove this checkpoint from the General Checklist? It will be removed for everyone.')) return;
                clearError();
                postJson(endpoints.deleteBase + '/' + encodeURIComponent(itemId), null, 'DELETE')
                    .then(function () {
                        state.items = state.items.filter(function (i) { return String(i.id) !== String(itemId); });
                        recomputeScore();
                        renderItems();
                        renderScore();
                        if (window.taskSummaryMarkChecklist) {
                            window.taskSummaryMarkChecklist('clgen', '', state.items.length > 0);
                        }
                        if (state.items.length === 0) showOnly('empty');
                    })
                    .catch(function (err) {
                        showError(err.message || 'Could not delete checkpoint.');
                    });
            }

            function addItem() {
                var titleEl = el('ts-clgen-add-title');
                var catEl = el('ts-clgen-add-category');
                var wEl = el('ts-clgen-add-weight');
                var btn = el('ts-clgen-add-btn');
                var title = (titleEl && titleEl.value || '').trim();
                if (!title) {
                    showError('Enter a checkpoint title first.');
                    return;
                }
                var payload = {
                    title: title,
                    category: (catEl && catEl.value || '').trim() || null,
                    weightage: parseInt((wEl && wEl.value) || '1', 10) || 1
                };
                clearError();
                if (btn) btn.disabled = true;
                postJson(endpoints.add, payload)
                    .then(function (data) {
                        if (btn) btn.disabled = false;
                        if (titleEl) titleEl.value = '';
                        // Keep category/weight for quick repeat-add.
                        state.items.push(data.item);
                        recomputeScore();
                        renderItems();
                        renderScore();
                        if (window.taskSummaryMarkChecklist) {
                            window.taskSummaryMarkChecklist('clgen', '', state.items.length > 0);
                        }
                    })
                    .catch(function (err) {
                        if (btn) btn.disabled = false;
                        showError(err.message || 'Could not add checkpoint.');
                    });
            }

            // Open from any CL Gen magnifying-glass button.
            document.addEventListener('click', function (e) {
                var target = e.target;
                if (!target || !target.closest) return;

                var openBtn = target.closest('.task-summary-clgen-btn');
                if (openBtn) {
                    e.preventDefault();
                    if (openBtn.disabled) return;
                    state.userId = parseInt(openBtn.getAttribute('data-user-id'), 10) || null;
                    state.userName = openBtn.getAttribute('data-user-name') || '';
                    state.items = [];
                    state.score = { percent: 0, earned: 0, total: 0, checked: 0, count: 0 };
                    var userLabel = el('ts-clgen-modal-user');
                    if (userLabel) {
                        userLabel.textContent = state.userName
                            ? (state.userName + ' — CL Gen')
                            : 'CL Gen — General Checklist';
                    }
                    var addT = el('ts-clgen-add-title');
                    if (addT) addT.value = '';
                    renderScore();
                    clearError();
                    showModal();
                    loadFromServer();
                    return;
                }

                if (target.closest('#ts-clgen-generate-ai-btn')) {
                    e.preventDefault();
                    generate({ force: false });
                    return;
                }
                if (target.closest('#ts-clgen-refresh-ai-btn')) {
                    e.preventDefault();
                    if (!window.confirm('Refresh will replace ALL existing checkpoints with new AI-generated ones. Continue?')) return;
                    generate({ force: true });
                    return;
                }
                if (target.closest('#ts-clgen-add-btn')) {
                    e.preventDefault();
                    addItem();
                    return;
                }
                var del = target.closest('#ts-clgen-list button[data-action="delete"]');
                if (del) {
                    e.preventDefault();
                    var row = del.closest('.clgen-item');
                    if (row) deleteItem(row.getAttribute('data-item-id'));
                    return;
                }
            });

            // Checkbox toggles + weight changes via delegated change handler.
            document.addEventListener('change', function (e) {
                var t = e.target;
                if (!t || !t.closest) return;
                var cb = t.closest('#ts-clgen-list input[type="checkbox"][data-action="toggle"]');
                if (cb) {
                    var row = cb.closest('.clgen-item');
                    if (row) toggleItem(row.getAttribute('data-item-id'), cb.checked);
                    return;
                }
                var w = t.closest('#ts-clgen-list input.clgen-weight-input[data-action="weight"]');
                if (w) {
                    var rowW = w.closest('.clgen-item');
                    if (rowW) updateWeight(rowW.getAttribute('data-item-id'), w.value);
                }
            });

            // Enter in add-title submits the new checkpoint.
            document.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') return;
                var t = e.target;
                if (t && (t.id === 'ts-clgen-add-title' || t.id === 'ts-clgen-add-category' || t.id === 'ts-clgen-add-weight')) {
                    e.preventDefault();
                    addItem();
                }
            });
        })();
