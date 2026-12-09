{{--
    Floating "Rule Book" icon, shown on every page for logged-in users (placed by the shared .fab-dock).

    - Opens a modal listing every rule. Everyone can read it.
    - Play button: shows the rules one by one, full screen, like a presentation (auto-advance, pause,
      previous / next, progress bar, arrow keys / space / Esc).
    - Only president@5core.com and software5@5core.com get the "+" (add), edit, delete and re-order tools.
      This is enforced again on the server in RuleBookController.

      GET  /rule-book    POST /rule-book    PUT /rule-book/{id}    DELETE /rule-book/{id}    POST /rule-book/{id}/move

    Hide on a page with: @extends('layouts.vertical', [..., 'hideRuleBookFab' => true])
--}}
@auth
@unless($hideRuleBookFab ?? false)
<style>
    /* ---------- floating button ---------- */
    #ruleBookFab {
        /* placed by the shared .fab-dock (layouts/shared/fab-dock.blade.php), not positioned here */
        position: relative; flex: 0 0 auto; width: 56px; height: 56px; border-radius: 20px; border: 0; padding: 0;
        background: linear-gradient(135deg, #0d9488 0%, #2563eb 100%); color: #fff;
        display: flex; flex-direction: column; align-items: center; justify-content: center; line-height: 1;
        box-shadow: 0 8px 22px rgba(13, 148, 136, .45), inset 0 1px 0 rgba(255,255,255,.35);
        cursor: pointer; transition: transform .18s ease, box-shadow .18s ease, border-radius .18s ease;
    }
    #ruleBookFab:hover { transform: translateY(-4px) rotate(-4deg) scale(1.05); border-radius: 50%; box-shadow: 0 14px 28px rgba(37, 99, 235, .5); }
    #ruleBookFab i { font-size: 21px; }
    #ruleBookFab .rb-fab-text { font-size: 8px; font-weight: 900; letter-spacing: .08em; margin-top: 2px; }
    @media (max-width: 991.98px) { #ruleBookFab { width: 50px; height: 50px; border-radius: 18px; } }
    @media print { #ruleBookFab { display: none !important; } }

    /* ---------- modal ---------- */
    #ruleBookModal .modal-content { border-radius: 22px; border: 0; overflow: hidden; background: #f4f7fb; }
    #ruleBookModal.rb-playing .modal-content { border-radius: 0; }
    #ruleBookModal .modal-header { background: linear-gradient(135deg, #0f766e 0%, #1d4ed8 100%); color: #fff; border-bottom: 0; align-items: center; gap: 8px; }
    #ruleBookModal .rb-head-icon { width: 40px; height: 40px; border-radius: 12px; background: rgba(255,255,255,.2); display: flex; align-items: center; justify-content: center; font-size: 18px; }
    #ruleBookModal .rb-sub { font-size: .78rem; opacity: .85; }
    #ruleBookModal .rb-tools { margin-left: auto; display: flex; align-items: center; gap: 8px; }
    #ruleBookModal .rb-btn { border: 0; height: 36px; border-radius: 999px; padding: 0 14px; font-weight: 800; font-size: .82rem; color: #fff; background: rgba(255,255,255,.2); display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
    #ruleBookModal .rb-btn:hover:not(:disabled) { background: rgba(255,255,255,.35); }
    #ruleBookModal .rb-btn:disabled { opacity: .45; cursor: not-allowed; }
    #ruleBookModal .rb-btn.rb-play { background: #fff; color: #0f766e; }
    #ruleBookModal .rb-btn.rb-play:hover:not(:disabled) { background: #ecfeff; }
    #ruleBookModal .rb-btn.rb-add { width: 36px; padding: 0; justify-content: center; font-size: 16px; background: #22c55e; }
    #ruleBookModal .rb-btn.rb-add:hover { background: #16a34a; }
    #ruleBookModal .btn-close { filter: brightness(0) invert(1); }
    #ruleBookModal .modal-body { padding: 18px; }
    #ruleBookModal .rb-hidden { display: none !important; }

    /* rule cards */
    #ruleBookModal .rb-card { display: flex; gap: 14px; background: #fff; border-radius: 16px; padding: 14px 16px; margin-bottom: 12px; box-shadow: 0 2px 8px rgba(15, 23, 42, .06); border: 1px solid #e5eaf2; }
    #ruleBookModal .rb-num { flex: 0 0 auto; width: 38px; height: 38px; border-radius: 12px; background: linear-gradient(135deg, #0d9488, #2563eb); color: #fff; font-weight: 900; display: flex; align-items: center; justify-content: center; }
    #ruleBookModal .rb-main { flex: 1; min-width: 0; }
    #ruleBookModal .rb-title { font-weight: 800; font-size: 1.02rem; color: #0f172a; word-break: break-word; }
    #ruleBookModal .rb-body { white-space: pre-wrap; word-break: break-word; color: #334155; line-height: 1.55; margin-top: 4px; }
    #ruleBookModal .rb-meta { font-size: .72rem; color: #94a3b8; margin-top: 6px; }
    #ruleBookModal .rb-actions { display: flex; flex-flow: row wrap; justify-content: flex-end; align-content: flex-start; gap: 4px; max-width: 132px; align-self: flex-start; }
    #ruleBookModal .rb-actions button { border: 0; width: 30px; height: 30px; border-radius: 9px; background: #eef2f7; color: #475569; font-size: .8rem; }
    #ruleBookModal .rb-actions button:hover:not(:disabled) { background: #dbe5f1; }
    #ruleBookModal .rb-actions button.rb-del:hover { background: #fee2e2; color: #b91c1c; }
    #ruleBookModal .rb-actions button:disabled { opacity: .35; }
    #ruleBookModal .rb-empty { text-align: center; color: #94a3b8; padding: 50px 10px; }
    #ruleBookModal .rb-empty i { font-size: 38px; display: block; margin-bottom: 10px; }

    /* add / edit form */
    #ruleBookModal .rb-form { background: #fff; border-radius: 16px; padding: 18px; border: 1px solid #e5eaf2; }
    #ruleBookModal .rb-form textarea { min-height: 150px; }

    /* presentation */
    #ruleBookModal .rb-stage { display: flex; flex-direction: column; min-height: calc(100vh - 150px); }
    #ruleBookModal .rb-slide { flex: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 20px min(8vw, 90px); animation: rbSlideIn .35s ease; }
    #ruleBookModal .rb-slide .rb-kicker { font-weight: 800; letter-spacing: .12em; text-transform: uppercase; color: #0d9488; font-size: .95rem; margin-bottom: 14px; }
    #ruleBookModal .rb-slide .rb-big-title { font-weight: 900; font-size: clamp(1.8rem, 4.2vw, 3.4rem); line-height: 1.15; color: #0f172a; word-break: break-word; }
    #ruleBookModal .rb-slide .rb-big-body { white-space: pre-wrap; word-break: break-word; max-width: 1000px; margin-top: 22px; font-size: clamp(1.1rem, 2.2vw, 1.75rem); line-height: 1.6; color: #334155; text-align: left; }
    #ruleBookModal .rb-slide.rb-end .rb-big-title { color: #0f766e; }
    @keyframes rbSlideIn { from { opacity: 0; transform: translateX(24px); } to { opacity: 1; transform: none; } }
    #ruleBookModal .rb-progress { height: 5px; background: #dbe5f1; border-radius: 999px; overflow: hidden; }
    #ruleBookModal .rb-progress > span { display: block; height: 100%; width: 0; background: linear-gradient(90deg, #0d9488, #2563eb); }
    #ruleBookModal .rb-controls { display: flex; align-items: center; justify-content: center; gap: 12px; padding: 14px 0 2px; flex-wrap: wrap; }
    #ruleBookModal .rb-controls button { border: 0; height: 44px; min-width: 44px; padding: 0 16px; border-radius: 999px; font-weight: 800; background: #fff; color: #0f172a; box-shadow: 0 2px 8px rgba(15,23,42,.12); }
    #ruleBookModal .rb-controls button:hover:not(:disabled) { background: #e8f1ff; }
    #ruleBookModal .rb-controls button:disabled { opacity: .4; }
    #ruleBookModal .rb-controls button.rb-primary { background: #0d9488; color: #fff; }
    #ruleBookModal .rb-controls button.rb-primary:hover { background: #0f766e; }
    #ruleBookModal .rb-counter { font-weight: 800; color: #475569; min-width: 70px; text-align: center; }
    #ruleBookModal .rb-dots { display: flex; justify-content: center; gap: 6px; flex-wrap: wrap; margin-top: 8px; }
    #ruleBookModal .rb-dots i { width: 9px; height: 9px; border-radius: 50%; background: #cbd5e1; cursor: pointer; }
    #ruleBookModal .rb-dots i.on { background: #0d9488; transform: scale(1.3); }
    @media (prefers-reduced-motion: reduce) { #ruleBookModal .rb-slide { animation: none; } }
</style>

@push('fab-dock')
<button type="button" id="ruleBookFab" title="Rule Book" aria-label="Open the Rule Book">
    <i class="ri-book-open-line"></i>
    <span class="rb-fab-text">RULES</span>
</button>
@endpush

<div class="modal fade" id="ruleBookModal" tabindex="-1" aria-hidden="true" aria-labelledby="ruleBookTitle">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" id="ruleBookDialog">
        <div class="modal-content shadow-lg">
            <div class="modal-header">
                <div class="rb-head-icon"><i class="ri-book-open-line"></i></div>
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="ruleBookTitle">Rule Book</h5>
                    <div class="rb-sub" id="ruleBookSub"></div>
                </div>
                <div class="rb-tools">
                    <button type="button" class="rb-btn rb-play" id="rbPlayBtn" title="Show the rules one by one, like a presentation" disabled><i class="ri-play-fill"></i> Play</button>
                    <button type="button" class="rb-btn rb-add rb-hidden" id="rbAddBtn" title="Add a new rule" aria-label="Add a new rule"><i class="ri-add-line"></i></button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 rb-hidden" id="rbError"></div>

                {{-- list --}}
                <div id="rbListView"></div>

                {{-- add / edit (President and Software 5 only) --}}
                <div id="rbFormView" class="rb-form rb-hidden">
                    <h6 class="fw-bold mb-3" id="rbFormHeading">New rule</h6>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="rbFormTitle">Rule title</label>
                        <input type="text" class="form-control" id="rbFormTitle" maxlength="255" placeholder="e.g. Reply to every customer message within 2 hours">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="rbFormBody">Details <span class="text-muted fw-normal">(optional)</span></label>
                        <textarea class="form-control" id="rbFormBody" maxlength="20000" placeholder="Explain the rule, with examples if needed…"></textarea>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light" id="rbFormCancel">Cancel</button>
                        <button type="button" class="btn btn-primary" id="rbFormSave"><i class="ri-save-line me-1"></i> Save rule</button>
                    </div>
                </div>

                {{-- presentation --}}
                <div id="rbPlayView" class="rb-stage rb-hidden">
                    <div class="rb-progress"><span id="rbProgressBar"></span></div>
                    <div class="rb-slide" id="rbSlide"></div>
                    <div class="rb-dots" id="rbDots"></div>
                    <div class="rb-controls">
                        <button type="button" id="rbPrev" title="Previous (←)"><i class="ri-skip-back-fill"></i></button>
                        <button type="button" class="rb-primary" id="rbPause" title="Pause / resume (Space)"><i class="ri-pause-fill"></i></button>
                        <span class="rb-counter" id="rbCounter"></span>
                        <button type="button" id="rbNext" title="Next (→)"><i class="ri-skip-forward-fill"></i></button>
                        <button type="button" id="rbExit" title="Back to the list (Esc)"><i class="ri-close-line me-1"></i> Exit</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // The button is rendered by the shared .fab-dock, which comes AFTER this script in the page, so wait for it.
    (function () {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
        else init();

        function init() {
        var fab = document.getElementById('ruleBookFab');
        if (!fab) return;
        // never inside an embedded iframe
        if (window.self !== window.top) { fab.remove(); return; }

        var URL_BASE = @json(route('ruleBook.index'));
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || @json(csrf_token());
        var modalEl = document.getElementById('ruleBookModal');
        var dialogEl = document.getElementById('ruleBookDialog');
        var $ = function (id) { return document.getElementById(id); };
        var state = { rules: [], canEdit: false, mode: 'list', editId: null, idx: 0, paused: false, timer: null };

        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function showError(m) { var e = $('rbError'); e.textContent = m || ''; e.classList.toggle('rb-hidden', !m); }
        function req(url, method, body) {
            var opts = { method: method || 'GET', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
            if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
            if (opts.method !== 'GET') opts.headers['X-CSRF-TOKEN'] = csrf;
            return fetch(url, opts).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok || j.success === false) {
                        var m = j.message || 'Request failed.';
                        if (j.errors) m = Object.keys(j.errors).map(function (k) { return j.errors[k].join(' '); }).join(' ');
                        throw new Error(m);
                    }
                    return j;
                });
            });
        }
        function apply(j) { state.rules = j.rules || []; state.canEdit = !!j.can_edit; render(); }

        /* ---------------- views ---------------- */
        function setMode(m) {
            var changed = state.mode !== m;
            state.mode = m;
            if (changed) { var mb = modalEl.querySelector('.modal-body'); if (mb) mb.scrollTop = 0; }
            $('rbListView').classList.toggle('rb-hidden', m !== 'list');
            $('rbFormView').classList.toggle('rb-hidden', m !== 'form');
            $('rbPlayView').classList.toggle('rb-hidden', m !== 'play');
            var playing = m === 'play';
            modalEl.classList.toggle('rb-playing', playing);
            dialogEl.classList.toggle('modal-fullscreen', playing);
            dialogEl.classList.toggle('modal-lg', !playing);
            $('rbAddBtn').classList.toggle('rb-hidden', !state.canEdit || m !== 'list');
            $('rbPlayBtn').classList.toggle('rb-hidden', playing);
        }

        function render() {
            var n = state.rules.length;
            $('ruleBookSub').textContent = n + (n === 1 ? ' rule' : ' rules') + (state.canEdit ? '' : '  ·  view only');
            $('rbPlayBtn').disabled = n === 0;
            if (state.mode !== 'play' && state.mode !== 'form') setMode('list'); else setMode(state.mode);

            var html = '';
            if (!n) {
                html = '<div class="rb-empty"><i class="ri-book-open-line"></i>No rules yet.' +
                    (state.canEdit ? ' Click the <b>+</b> button to add the first one.' : '') + '</div>';
            } else {
                state.rules.forEach(function (r, i) {
                    html += '<div class="rb-card" data-id="' + r.id + '">' +
                        '<div class="rb-num">' + (i + 1) + '</div>' +
                        '<div class="rb-main"><div class="rb-title">' + esc(r.title) + '</div>' +
                        (r.body ? '<div class="rb-body">' + esc(r.body) + '</div>' : '') +
                        (r.updated_at ? '<div class="rb-meta">Updated ' + esc(r.updated_at) + (r.updated_by ? ' by ' + esc(r.updated_by) : '') + '</div>' : '') +
                        '</div>' +
                        (state.canEdit
                            ? '<div class="rb-actions">' +
                              '<button type="button" data-act="up" title="Move up"' + (i === 0 ? ' disabled' : '') + '><i class="ri-arrow-up-s-line"></i></button>' +
                              '<button type="button" data-act="down" title="Move down"' + (i === n - 1 ? ' disabled' : '') + '><i class="ri-arrow-down-s-line"></i></button>' +
                              '<button type="button" data-act="edit" title="Edit"><i class="ri-pencil-line"></i></button>' +
                              '<button type="button" class="rb-del" data-act="del" title="Delete"><i class="ri-delete-bin-line"></i></button>' +
                              '</div>'
                            : '') +
                        '</div>';
                });
            }
            $('rbListView').innerHTML = html;
            if (state.mode === 'play') { if (state.idx > n) state.idx = n; drawSlide(); }
        }

        /* ---------------- add / edit ---------------- */
        function openForm(rule) {
            showError('');
            state.editId = rule ? rule.id : null;
            $('rbFormHeading').textContent = rule ? 'Edit rule' : 'New rule';
            $('rbFormTitle').value = rule ? rule.title : '';
            $('rbFormBody').value = rule ? rule.body : '';
            setMode('form');
            $('rbFormTitle').focus();
        }
        function closeForm() { showError(''); setMode('list'); render(); }

        $('rbAddBtn').addEventListener('click', function () { if (state.canEdit) openForm(null); });
        $('rbFormCancel').addEventListener('click', closeForm);
        $('rbFormSave').addEventListener('click', function () {
            var btn = this, title = $('rbFormTitle').value.trim();
            if (!title) { showError('Please enter the rule title.'); $('rbFormTitle').focus(); return; }
            btn.disabled = true; showError('');
            var body = { title: title, body: $('rbFormBody').value };
            (state.editId ? req(URL_BASE + '/' + state.editId, 'PUT', body) : req(URL_BASE, 'POST', body))
                .then(function (j) { state.mode = 'list'; apply(j); })
                .catch(function (e) { showError(e.message); })
                .then(function () { btn.disabled = false; });
        });

        $('rbListView').addEventListener('click', function (e) {
            var b = e.target.closest('[data-act]');
            if (!b || !state.canEdit) return;
            var card = b.closest('.rb-card'), id = card && +card.dataset.id;
            var rule = state.rules.filter(function (r) { return r.id === id; })[0];
            if (!rule) return;
            var act = b.dataset.act;
            showError('');
            if (act === 'edit') return openForm(rule);
            if (act === 'del') {
                if (!window.confirm('Delete this rule?\n\n' + rule.title)) return;
                return req(URL_BASE + '/' + id, 'DELETE').then(apply).catch(function (er) { showError(er.message); });
            }
            req(URL_BASE + '/' + id + '/move', 'POST', { direction: act }).then(apply).catch(function (er) { showError(er.message); });
        });

        /* ---------------- presentation ---------------- */
        function slideMs(r) { return Math.min(30000, 7000 + (r.body ? r.body.length * 45 : 0)); }
        function clearTimer() { if (state.timer) { clearTimeout(state.timer); state.timer = null; } }

        function drawSlide() {
            clearTimer();
            var n = state.rules.length, bar = $('rbProgressBar');
            var atEnd = state.idx >= n;
            var slide = $('rbSlide');
            // restart the entrance animation
            slide.style.animation = 'none'; void slide.offsetWidth; slide.style.animation = '';
            if (atEnd) {
                slide.className = 'rb-slide rb-end';
                slide.innerHTML = '<div class="rb-kicker">That\'s all</div><div class="rb-big-title"><i class="ri-checkbox-circle-line me-2"></i>End of the Rule Book</div>' +
                    '<div class="rb-big-body" style="text-align:center">' + n + (n === 1 ? ' rule' : ' rules') + ' shown.</div>';
                $('rbCounter').textContent = n + ' / ' + n;
                $('rbPause').innerHTML = '<i class="ri-restart-line"></i>';
                $('rbPause').title = 'Play again';
            } else {
                var r = state.rules[state.idx];
                slide.className = 'rb-slide';
                slide.innerHTML = '<div class="rb-kicker">Rule ' + (state.idx + 1) + ' of ' + n + '</div>' +
                    '<div class="rb-big-title">' + esc(r.title) + '</div>' +
                    (r.body ? '<div class="rb-big-body">' + esc(r.body) + '</div>' : '');
                $('rbCounter').textContent = (state.idx + 1) + ' / ' + n;
                $('rbPause').innerHTML = state.paused ? '<i class="ri-play-fill"></i>' : '<i class="ri-pause-fill"></i>';
                $('rbPause').title = state.paused ? 'Resume (Space)' : 'Pause (Space)';
            }
            $('rbPrev').disabled = state.idx <= 0;
            $('rbNext').disabled = atEnd;
            var dots = '';
            for (var i = 0; i < n; i++) dots += '<i data-i="' + i + '" class="' + (i === state.idx ? 'on' : '') + '"></i>';
            $('rbDots').innerHTML = dots;

            // progress bar = time left on this slide
            bar.style.transition = 'none'; bar.style.width = (atEnd ? '100%' : '0');
            if (!atEnd && !state.paused) {
                var ms = slideMs(state.rules[state.idx]);
                void bar.offsetWidth;
                bar.style.transition = 'width ' + ms + 'ms linear'; bar.style.width = '100%';
                state.timer = setTimeout(function () { go(state.idx + 1); }, ms);
            }
        }
        function go(i) { state.idx = Math.max(0, Math.min(state.rules.length, i)); drawSlide(); }
        function togglePause() {
            if (state.idx >= state.rules.length) { state.paused = false; return go(0); }
            state.paused = !state.paused; drawSlide();
        }
        function startPlay() {
            if (!state.rules.length) return;
            showError(''); state.paused = false; state.idx = 0;
            setMode('play'); drawSlide();
            modalEl.focus();
        }
        function stopPlay() { clearTimer(); state.paused = false; setMode('list'); render(); }

        $('rbPlayBtn').addEventListener('click', startPlay);
        $('rbPrev').addEventListener('click', function () { go(state.idx - 1); });
        $('rbNext').addEventListener('click', function () { go(state.idx + 1); });
        $('rbPause').addEventListener('click', togglePause);
        $('rbExit').addEventListener('click', stopPlay);
        $('rbDots').addEventListener('click', function (e) { var d = e.target.closest('[data-i]'); if (d) go(+d.dataset.i); });

        // keyboard while presenting (capture so Esc leaves the presentation first, not the whole modal)
        // Bound on the document (not the modal): when Play is clicked its button is hidden and focus falls back to <body>.
        function isSpace(e) { return e.key === ' ' || e.key === 'Spacebar' || e.key === 'Space' || e.code === 'Space'; }
        document.addEventListener('keyup', function (e) {
            // a focused button would otherwise also "click" on Space and toggle twice
            if (state.mode === 'play' && modalEl.classList.contains('show') && isSpace(e)) e.preventDefault();
        }, true);
        document.addEventListener('keydown', function (e) {
            if (state.mode !== 'play' || !modalEl.classList.contains('show')) return;
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); stopPlay(); }
            else if (e.key === 'ArrowRight') { e.preventDefault(); go(state.idx + 1); }
            else if (e.key === 'ArrowLeft') { e.preventDefault(); go(state.idx - 1); }
            else if (isSpace(e)) { e.preventDefault(); togglePause(); }
        }, true);

        /* ---------------- open / close ---------------- */
        fab.addEventListener('click', function () {
            state.mode = 'list'; showError(''); render();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            req(URL_BASE).then(apply).catch(function (e) { showError(e.message); });
        });
        modalEl.addEventListener('hidden.bs.modal', function () { clearTimer(); state.paused = false; state.mode = 'list'; setMode('list'); });
        }
    })();
</script>
@endunless
@endauth
