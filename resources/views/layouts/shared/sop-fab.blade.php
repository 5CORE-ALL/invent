{{--
    Floating "SOP" icon, shown on every page for logged-in users (placed by the shared .fab-dock).

    - Shows the SOP, Do's and Don'ts written for the CURRENT page only (keyed by the page's route).
    - Small badge on the icon: green dot = data exists, red alert triangle = nothing written yet.
    - 5Core users get a pen icon in the modal to add / edit it.

      GET  /page-sop?key=<route>      POST /page-sop  (key, sop, dos, donts)

    Hide on a page with: @extends('layouts.vertical', [..., 'hideSopFab' => true])
--}}
@auth
@unless($hideSopFab ?? false)
@php
    $sopPageKey = trim((string) (optional(request()->route())->uri() ?? request()->path()), '/');
    $sopPageKey = $sopPageKey === '' ? 'home' : $sopPageKey;
@endphp
<style>
    #sopFab {
        position: relative; flex: 0 0 auto; width: 56px; height: 56px; border-radius: 50%; border: 2px solid #fff; padding: 0;
        background: #fff; overflow: visible; cursor: pointer; line-height: 0;
        box-shadow: 0 8px 22px rgba(37, 99, 235, .35); transition: transform .18s ease, box-shadow .18s ease;
    }
    #sopFab:hover { transform: translateY(-4px) scale(1.06); box-shadow: 0 14px 28px rgba(37, 99, 235, .45); }
    #sopFab img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; display: block; pointer-events: none; }
    #sopFab .sop-state {
        position: absolute; top: -4px; right: -4px; width: 22px; height: 22px; border-radius: 50%; background: #fff;
        display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 6px rgba(0,0,0,.3); line-height: 1;
    }
    #sopFab .sop-state .dot { width: 12px; height: 12px; border-radius: 50%; background: #22c55e; border: 2px solid #15803d; display: none; }
    #sopFab .sop-state .tri { color: #dc2626; font-size: 13px; display: none; }
    #sopFab.has-data .sop-state .dot { display: block; }
    #sopFab.no-data .sop-state .tri { display: block; }
    @media (max-width: 991.98px) { #sopFab { width: 50px; height: 50px; } }

    #sopFabModal .modal-content { border-radius: 20px; border: 0; overflow: hidden; }
    #sopFabModal .modal-header { background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); color: #fff; border-bottom: 0; align-items: center; }
    #sopFabModal .modal-header img { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; background: #fff; margin-right: 12px; }
    #sopFabModal .sop-sub { font-size: .78rem; opacity: .85; }
    #sopFabModal .sop-pen { border: 0; background: rgba(255,255,255,.2); color: #fff; width: 34px; height: 34px; border-radius: 50%; margin-left: auto; margin-right: 10px; display: inline-grid; place-items: center; padding: 0; }
    #sopFabModal .sop-pen.d-none { display: none !important; }
    #sopFabModal .sop-pen:hover { background: rgba(255,255,255,.35); }
    #sopFabModal .btn-close { filter: brightness(0) invert(1); }
    #sopFabModal .nav-tabs .nav-link { font-weight: 700; color: #475569; }
    #sopFabModal .nav-tabs .nav-link.active { color: #1e3a8a; border-bottom: 3px solid #2563eb; }
    #sopFabModal .nav-tabs .nav-link.tab-do.active { color: #15803d; border-bottom-color: #22c55e; }
    #sopFabModal .nav-tabs .nav-link.tab-dont.active { color: #b91c1c; border-bottom-color: #ef4444; }
    #sopFabModal .sop-view { white-space: pre-wrap; word-break: break-word; line-height: 1.55; min-height: 140px; padding: 14px 4px; }
    #sopFabModal .sop-empty { color: #94a3b8; font-style: italic; }
    #sopFabModal textarea { min-height: 260px; }
    @media print { #sopFab { display: none !important; } }
</style>

@push('fab-dock')
<button type="button" id="sopFab" class="no-data" title="SOP — this page" aria-label="Open the SOP of this page">
    <img src="{{ asset('images/sop-icon.png') }}" alt="SOP" class="no-img-hover" data-no-img-hover>
    <span class="sop-state"><span class="dot"></span><i class="ri-alert-fill tri"></i></span>
</button>
@endpush

<div class="modal fade" id="sopFabModal" tabindex="-1" aria-hidden="true" aria-labelledby="sopFabTitle">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow-lg">
            <div class="modal-header">
                <img src="{{ asset('images/sop-icon.png') }}" alt="SOP" class="no-img-hover" data-no-img-hover>
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="sopFabTitle">SOP</h5>
                    <div class="sop-sub" id="sopFabSub"></div>
                </div>
                <button type="button" class="sop-pen d-none" id="sopFabPen" title="Add / edit SOP for this page"><i class="ri-pencil-line" style="font-size:18px;line-height:1"></i></button>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" id="sopFabError"></div>
                <ul class="nav nav-tabs mb-2" role="tablist">
                    <li class="nav-item"><button type="button" class="nav-link active" data-sop-tab="sop"><i class="ri-list-check-2 me-1"></i>SOP</button></li>
                    <li class="nav-item"><button type="button" class="nav-link tab-do" data-sop-tab="dos"><i class="ri-checkbox-circle-line me-1"></i>Do's</button></li>
                    <li class="nav-item"><button type="button" class="nav-link tab-dont" data-sop-tab="donts"><i class="ri-close-circle-line me-1"></i>Don'ts</button></li>
                </ul>
                @foreach (['sop' => 'Write the SOP for this page…', 'dos' => 'Write the Do\'s (one per line)…', 'donts' => 'Write the Don\'ts (one per line)…'] as $k => $ph)
                    <div class="sop-pane {{ $k === 'sop' ? '' : 'd-none' }}" data-sop-pane="{{ $k }}">
                        <div class="sop-view" id="sopView_{{ $k }}"></div>
                        <textarea class="form-control d-none" id="sopEdit_{{ $k }}" maxlength="60000" placeholder="{{ $ph }}"></textarea>
                    </div>
                @endforeach
            </div>
            <div class="modal-footer d-none" id="sopFabFooter">
                <span class="small text-muted me-auto">Each tab is saved together.</span>
                <button type="button" class="btn btn-light" id="sopFabCancel">Cancel</button>
                <button type="button" class="btn btn-primary" id="sopFabSave"><i class="ri-save-line me-1"></i> Save</button>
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
        var fab = document.getElementById('sopFab');
        if (!fab) return;
        // never inside an embedded iframe
        if (window.self !== window.top) { fab.remove(); return; }
        var KEY = @json($sopPageKey);
        var URL_SHOW = @json(route('pageSop.show'));
        var URL_SAVE = @json(route('pageSop.save'));
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || @json(csrf_token());
        var modalEl = document.getElementById('sopFabModal');
        var state = { sop: '', dos: '', donts: '', can_edit: false, editing: false, tab: 'sop' };
        var $ = function (id) { return document.getElementById(id); };

        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function linkify(s) { return esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>'); }
        function showError(m) { var e = $('sopFabError'); e.textContent = m || ''; e.classList.toggle('d-none', !m); }
        function req(url, opts) {
            return fetch(url, opts).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok || j.success === false) { var m = j.message || 'Request failed.'; if (j.errors) m = Object.keys(j.errors).map(function (k) { return j.errors[k].join(' '); }).join(' '); throw new Error(m); }
                    return j;
                });
            });
        }
        function setBadge(has) { fab.classList.toggle('has-data', !!has); fab.classList.toggle('no-data', !has); fab.title = has ? 'SOP — this page' : 'SOP — nothing written for this page yet'; }
        function apply(j) {
            state.sop = j.sop || ''; state.dos = j.dos || ''; state.donts = j.donts || ''; state.can_edit = !!j.can_edit;
            setBadge(j.has_data);
            $('sopFabSub').textContent = (document.title || KEY).replace(/\s+/g, ' ').trim() + (j.updated_at ? '  ·  updated ' + j.updated_at + (j.updated_by ? ' by ' + j.updated_by : '') : '');
            $('sopFabPen').classList.toggle('d-none', !state.can_edit);
            render();
        }
        function render() {
            ['sop', 'dos', 'donts'].forEach(function (k) {
                var v = $('sopView_' + k), t = $('sopEdit_' + k);
                v.classList.toggle('d-none', state.editing);
                t.classList.toggle('d-none', !state.editing);
                if (state.editing) { t.value = state[k]; }
                else {
                    v.innerHTML = state[k] ? linkify(state[k]) : '<span class="sop-empty">' + (state.can_edit ? 'Nothing written yet — click the pen to add it.' : 'Nothing written yet.') + '</span>';
                }
            });
            $('sopFabFooter').classList.toggle('d-none', !state.editing);
            document.querySelectorAll('#sopFabModal [data-sop-tab]').forEach(function (b) { b.classList.toggle('active', b.dataset.sopTab === state.tab); });
            document.querySelectorAll('#sopFabModal [data-sop-pane]').forEach(function (p) { p.classList.toggle('d-none', p.dataset.sopPane !== state.tab); });
        }
        function load() {
            return req(URL_SHOW + '?key=' + encodeURIComponent(KEY), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(apply);
        }

        fab.addEventListener('click', function () {
            state.editing = false; state.tab = 'sop'; showError('');
            render();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            load().catch(function (e) { showError(e.message); });
        });
        modalEl.addEventListener('click', function (e) {
            var tab = e.target.closest('[data-sop-tab]');
            if (tab) { state.tab = tab.dataset.sopTab; render(); }
        });
        $('sopFabPen').addEventListener('click', function () { state.editing = true; showError(''); render(); var t = $('sopEdit_' + state.tab); if (t) t.focus(); });
        $('sopFabCancel').addEventListener('click', function () { state.editing = false; showError(''); render(); });
        $('sopFabSave').addEventListener('click', function () {
            var btn = this; btn.disabled = true; showError('');
            req(URL_SAVE, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ key: KEY, sop: $('sopEdit_sop').value, dos: $('sopEdit_dos').value, donts: $('sopEdit_donts').value }),
            }).then(function (j) { state.editing = false; apply(j); })
              .catch(function (e) { showError(e.message); })
              .then(function () { btn.disabled = false; });
        });

        // red triangle / green dot on the icon without opening the modal
        load().catch(function () {});
        }
    })();
</script>
@endunless
@endauth
