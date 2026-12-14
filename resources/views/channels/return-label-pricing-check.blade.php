@extends('layouts.vertical', ['title' => 'Return Label Pricing Check', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .rl { --pink:#ff4fa3; --violet:#7c5cff; --cyan:#22d3ee; --lime:#a3e635; --ink:#0f0b23; }

        /* ---------- hero ---------- */
        .rl-hero { position:relative; overflow:hidden; border-radius:22px; padding:1.4rem 1.6rem; color:#fff; margin-bottom:1rem;
            background: radial-gradient(900px 300px at 10% -20%, rgba(255,79,163,.55), transparent 60%),
                        radial-gradient(700px 300px at 95% 120%, rgba(34,211,238,.45), transparent 60%),
                        linear-gradient(135deg,#1b1145 0%,#2b1a73 55%,#3b1f8f 100%);
            box-shadow:0 18px 40px -18px rgba(76,29,149,.7); }
        .rl-hero h1 { font-size:1.65rem; font-weight:900; letter-spacing:-.02em; margin:0; line-height:1.15; }
        .rl-hero h1 .grad { background:linear-gradient(90deg,#ffd1ec,#a5f3fc,#d9f99d); -webkit-background-clip:text; background-clip:text; color:transparent; }
        .rl-hero p { margin:.35rem 0 0; color:rgba(255,255,255,.75); font-size:.9rem; max-width:620px; }
        .rl-hero .rl-sticker { position:absolute; right:22px; top:10px; font-size:3.4rem; transform:rotate(12deg); filter:drop-shadow(0 8px 14px rgba(0,0,0,.35)); animation:rlFloat 3.2s ease-in-out infinite; }
        @keyframes rlFloat { 0%,100% { transform:rotate(12deg) translateY(0); } 50% { transform:rotate(8deg) translateY(-8px); } }

        /* ---------- vibe chips (filters) ---------- */
        .rl-chips { display:flex; flex-wrap:wrap; gap:.55rem; margin-top:1rem; }
        .rl-chip { display:inline-flex; align-items:center; gap:.5rem; padding:.45rem .85rem .45rem .6rem; border-radius:999px; cursor:pointer; user-select:none;
            background:rgba(255,255,255,.12); border:1.5px solid rgba(255,255,255,.22); backdrop-filter:blur(8px); color:#fff; font-weight:700; font-size:.82rem;
            transition:transform .15s ease, background .15s ease, box-shadow .15s ease; }
        .rl-chip:hover { transform:translateY(-2px) scale(1.03); background:rgba(255,255,255,.2); }
        .rl-chip .em { font-size:1.15rem; }
        .rl-chip .n { background:#fff; color:var(--ink); border-radius:999px; padding:0 .55rem; font-size:.78rem; font-weight:900; min-width:26px; text-align:center; }
        .rl-chip.on { background:#fff; color:var(--ink); border-color:#fff; box-shadow:0 0 0 4px rgba(255,255,255,.22); }
        .rl-chip.on .n { background:var(--ink); color:#fff; }

        /* ---------- toolbar ---------- */
        .rl-bar { display:flex; flex-wrap:wrap; gap:.6rem; align-items:center; margin-bottom:.75rem; }
        .rl-search { flex:1; min-width:220px; max-width:360px; position:relative; }
        .rl-search input { width:100%; border:2px solid #e9e5ff; border-radius:999px; padding:.5rem 1rem .5rem 2.4rem; font-size:.9rem; background:#fff; outline:none; transition:border-color .15s, box-shadow .15s; }
        .rl-search input:focus { border-color:var(--violet); box-shadow:0 0 0 4px rgba(124,92,255,.15); }
        .rl-search .ic { position:absolute; left:.9rem; top:50%; transform:translateY(-50%); font-size:1rem; }
        .rl-progress { margin-left:auto; display:flex; align-items:center; gap:.6rem; font-size:.8rem; font-weight:700; color:#4b3fa7; }
        .rl-progress .bar { width:160px; height:10px; border-radius:999px; background:#ece9ff; overflow:hidden; }
        .rl-progress .bar > i { display:block; height:100%; width:0; border-radius:999px; background:linear-gradient(90deg,var(--pink),var(--violet),var(--cyan)); transition:width .5s ease; }

        /* ---------- table ---------- */
        #rlTable { border:0; background:transparent; }
        #rlTable .tabulator-header { background:transparent; border:0; }
        #rlTable .tabulator-col { background:transparent; border:0; }
        #rlTable .tabulator-col .tabulator-col-content { padding:.55rem .8rem; }
        #rlTable .tabulator-col-title { font-size:.68rem; font-weight:900; text-transform:uppercase; letter-spacing:.09em; color:#7c6fd0; }
        #rlTable .tabulator-tableholder { background:transparent; }
        #rlTable .tabulator-row { background:#fff; border:2px solid #f0edff; border-radius:16px; margin-bottom:8px; min-height:58px; transition:transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
        #rlTable .tabulator-row:hover { transform:translateY(-2px); border-color:#cfc6ff; box-shadow:0 12px 24px -14px rgba(124,92,255,.55); background:#fff !important; }
        /* Cells keep Tabulator's own display so the columns stay side by side; the .rl-w wrapper centres the content. */
        #rlTable .tabulator-row .tabulator-cell { border:0; padding:.3rem .8rem; }
        #rlTable .rl-w { display:flex; align-items:center; min-height:44px; height:100%; overflow:hidden; }
        #rlTable .rl-w.c { justify-content:center; }
        #rlTable .tabulator-footer { background:transparent; border:0; }
        #rlTable .tabulator-placeholder .tabulator-placeholder-contents { color:#7c6fd0; font-weight:800; }

        .rl-ch { display:flex; align-items:center; gap:.7rem; min-width:0; }
        .rl-logo { width:38px; height:38px; border-radius:12px; object-fit:contain; background:#faf9ff; border:2px solid #eee9ff; padding:3px; flex:0 0 auto; }
        .rl-logo-ph { width:38px; height:38px; border-radius:12px; flex:0 0 auto; display:flex; align-items:center; justify-content:center; font-weight:900; color:#fff;
            background:linear-gradient(135deg,var(--pink),var(--violet)); }
        .rl-ch-name { font-weight:800; color:#1e1b4b; font-size:.95rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }

        .rl-pill { display:inline-flex; align-items:center; gap:.4rem; border-radius:999px; padding:.3rem .8rem; font-weight:800; font-size:.8rem; border:2px solid transparent; white-space:nowrap; }
        .rl-pill.high { background:#fff1f2; color:#be123c; border-color:#fecdd3; }
        .rl-pill.moderate { background:#fffbeb; color:#b45309; border-color:#fde68a; }
        .rl-pill.low { background:#ecfdf5; color:#047857; border-color:#a7f3d0; }
        .rl-pill.none { background:#f5f3ff; color:#7c6fd0; border-color:#e4defe; border-style:dashed; }
        .rl-meta { font-size:.78rem; color:#6b6593; line-height:1.25; }
        .rl-meta b { color:#3b2f9e; }
        .rl-note { font-size:.8rem; color:#4c4778; font-style:italic; white-space:normal; line-height:1.25; }
        .rl-count { font-weight:900; color:#7c5cff; }

        .rl-btn { border:0; cursor:pointer; color:#fff; font-weight:800; font-size:.82rem; padding:.5rem 1rem; border-radius:999px;
            background:linear-gradient(135deg,var(--pink),var(--violet)); box-shadow:0 8px 18px -8px rgba(124,92,255,.8);
            transition:transform .15s ease, box-shadow .15s ease, filter .15s ease; white-space:nowrap; }
        .rl-btn:hover { transform:translateY(-2px) scale(1.04); box-shadow:0 12px 22px -8px rgba(255,79,163,.8); filter:saturate(1.15); }
        .rl-btn:active { transform:scale(.97); }

        /* ---------- modal ---------- */
        #rlModal .modal-content { border:0; border-radius:26px; overflow:hidden; box-shadow:0 30px 70px -20px rgba(36,17,99,.65); }
        #rlModal .rl-mh { padding:1.2rem 1.4rem 1rem; color:#fff;
            background: radial-gradient(500px 200px at 0% 0%, rgba(255,79,163,.55), transparent 60%), linear-gradient(135deg,#1b1145,#3b1f8f); }
        #rlModal .rl-mh h5 { margin:0; font-weight:900; font-size:1.2rem; letter-spacing:-.01em; }
        #rlModal .rl-mh .sub { font-size:.85rem; color:rgba(255,255,255,.75); margin-top:.2rem; }
        #rlModal .rl-mh .x { position:absolute; right:16px; top:14px; background:rgba(255,255,255,.18); border:0; color:#fff; width:32px; height:32px; border-radius:50%; font-size:1.1rem; line-height:1; cursor:pointer; }
        #rlModal .rl-mh .x:hover { background:rgba(255,255,255,.32); }
        #rlModal .modal-body { padding:1.2rem 1.4rem; background:#fcfbff; }
        .rl-q { font-weight:900; color:#1e1b4b; font-size:1.05rem; margin-bottom:.7rem; }
        .rl-opts { display:grid; grid-template-columns:repeat(3,1fr); gap:.7rem; }
        .rl-opt { border:2.5px solid #ece8ff; border-radius:20px; background:#fff; padding:.9rem .5rem; text-align:center; cursor:pointer; user-select:none;
            transition:transform .16s ease, border-color .16s ease, box-shadow .16s ease, background .16s ease; }
        .rl-opt:hover { transform:translateY(-3px); box-shadow:0 14px 24px -16px rgba(60,40,160,.5); }
        .rl-opt .em { font-size:2.3rem; display:block; line-height:1.1; transition:transform .2s ease; }
        .rl-opt:hover .em { transform:scale(1.18) rotate(-6deg); }
        .rl-opt .t { font-weight:900; font-size:1rem; color:#1e1b4b; margin-top:.25rem; }
        .rl-opt .d { font-size:.72rem; color:#7a74a8; margin-top:.1rem; }
        .rl-opt.high.on { border-color:#fb7185; background:#fff1f2; box-shadow:0 0 0 5px rgba(251,113,133,.22); }
        .rl-opt.moderate.on { border-color:#fbbf24; background:#fffbeb; box-shadow:0 0 0 5px rgba(251,191,36,.25); }
        .rl-opt.low.on { border-color:#34d399; background:#ecfdf5; box-shadow:0 0 0 5px rgba(52,211,153,.25); }
        .rl-opt.on .em { animation:rlPop .35s ease; }
        @keyframes rlPop { 0% { transform:scale(.7); } 60% { transform:scale(1.3); } 100% { transform:scale(1); } }
        #rlNote { width:100%; border:2px solid #e9e5ff; border-radius:16px; padding:.6rem .9rem; font-size:.9rem; margin-top:.9rem; resize:none; outline:none; background:#fff; }
        #rlNote:focus { border-color:var(--violet); box-shadow:0 0 0 4px rgba(124,92,255,.15); }
        #rlErr { color:#be123c; font-weight:700; font-size:.8rem; margin-top:.5rem; }
        .rl-hist { margin-top:1rem; }
        .rl-hist h6 { font-size:.68rem; font-weight:900; text-transform:uppercase; letter-spacing:.09em; color:#7c6fd0; margin-bottom:.4rem; }
        .rl-hist-list { max-height:150px; overflow:auto; display:flex; flex-direction:column; gap:.35rem; }
        .rl-hist-item { display:flex; gap:.5rem; align-items:flex-start; font-size:.78rem; background:#fff; border:1.5px solid #f0edff; border-radius:12px; padding:.4rem .6rem; color:#4c4778; }
        .rl-hist-item .when { color:#8a84b5; white-space:nowrap; }
        #rlModal .modal-footer { border:0; background:#fcfbff; padding:.2rem 1.4rem 1.3rem; }
        .rl-ghost { border:0; background:#efeaff; color:#5b46c9; font-weight:800; border-radius:999px; padding:.5rem 1.1rem; }
        .rl-ghost:hover { background:#e2dafe; }
        .rl-save { border:0; color:#fff; font-weight:900; border-radius:999px; padding:.55rem 1.5rem; font-size:.9rem; background:linear-gradient(135deg,var(--pink),var(--violet)); box-shadow:0 10px 20px -10px rgba(124,92,255,.9); }
        .rl-save:disabled { opacity:.55; }

        /* ---------- toast ---------- */
        #rlToast { position:fixed; left:50%; bottom:28px; transform:translate(-50%,40px); opacity:0; pointer-events:none; z-index:2000; background:#1b1145; color:#fff; font-weight:800;
            padding:.7rem 1.3rem; border-radius:999px; box-shadow:0 18px 40px -12px rgba(27,17,69,.8); transition:all .3s cubic-bezier(.2,1.4,.4,1); }
        #rlToast.show { opacity:1; transform:translate(-50%,0); }

        @media (max-width:640px) { .rl-opts { grid-template-columns:1fr; } .rl-hero .rl-sticker { display:none; } }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['sub_title' => 'Order Fulfillment', 'page_title' => 'Return Label Pricing Check'])

    <div class="rl">
        <div class="rl-hero">
            <div class="rl-sticker">🏷️</div>
            <h1>Return label pricing <span class="grad">vibe check</span></h1>
            <p>Every channel, one verdict. Hit <b>Audit</b> on a row and tell us if what they charge for return labels is high, moderate or low. 💅</p>
            <div class="rl-chips" id="rlChips">
                <div class="rl-chip" data-f="high" role="button" tabindex="0"><span class="em">🔥</span> High <span class="n" id="cHigh">0</span></div>
                <div class="rl-chip" data-f="moderate" role="button" tabindex="0"><span class="em">😐</span> Moderate <span class="n" id="cModerate">0</span></div>
                <div class="rl-chip" data-f="low" role="button" tabindex="0"><span class="em">💚</span> Low <span class="n" id="cLow">0</span></div>
                <div class="rl-chip" data-f="none" role="button" tabindex="0"><span class="em">👀</span> Not checked yet <span class="n" id="cNone">0</span></div>
            </div>
        </div>

        <div class="rl-bar">
            <div class="rl-search"><span class="ic">🔎</span><input type="search" id="rlSearch" placeholder="Find a channel…"></div>
            <div class="rl-progress"><span id="rlProgressText">0 / 0 checked</span><div class="bar"><i id="rlProgressBar"></i></div></div>
        </div>

        <div id="rlTable"></div>
    </div>

    <div class="modal fade" id="rlModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rl">
                <div class="rl-mh position-relative">
                    <button type="button" class="x" data-bs-dismiss="modal" aria-label="Close">×</button>
                    <h5>✨ Audit return label pricing</h5>
                    <div class="sub" id="rlModalChannel"></div>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="rlChannelId">
                    <div class="rl-q">Return label pricing here is…</div>
                    <div class="rl-opts" id="rlOpts">
                        <div class="rl-opt high" data-v="high" role="button" tabindex="0"><span class="em">🔥</span><div class="t">High</div><div class="d">Pricey, we're getting cooked</div></div>
                        <div class="rl-opt moderate" data-v="moderate" role="button" tabindex="0"><span class="em">😐</span><div class="t">Moderate</div><div class="d">It's fine, kinda mid</div></div>
                        <div class="rl-opt low" data-v="low" role="button" tabindex="0"><span class="em">💚</span><div class="t">Low</div><div class="d">Cheap, love that for us</div></div>
                    </div>
                    <textarea id="rlNote" rows="2" maxlength="1000" placeholder="Drop a note (optional): carrier, price you saw, what felt off…"></textarea>
                    <div id="rlErr" class="d-none"></div>
                    <div class="rl-hist d-none" id="rlHistWrap">
                        <h6>Past audits</h6>
                        <div class="rl-hist-list" id="rlHist"></div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="rl-ghost" data-bs-dismiss="modal">Nah, cancel</button>
                    <button type="button" class="rl-save" id="rlSave" disabled>Lock it in 🔒</button>
                </div>
            </div>
        </div>
    </div>

    <div id="rlToast"></div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            var dataUrl = @json(route('return.label.pricing.check.data'));
            var saveUrl = @json(route('return.label.pricing.check.save'));
            var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            var EMOJI = { high: '🔥', moderate: '😐', low: '💚' };
            var LABEL = { high: 'High', moderate: 'Moderate', low: 'Low' };

            function esc(s) {
                return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function $(id) { return document.getElementById(id); }
            // Wraps a cell's content so it is vertically centred (centred sideways too when `center` is set).
            function W(html, center) { return '<div class="rl-w' + (center ? ' c' : '') + '">' + html + '</div>'; }

            var filter = '';
            var search = '';

            var table = new Tabulator('#rlTable', {
                ajaxURL: dataUrl,
                ajaxResponse: function (u, p, r) { return (r && Array.isArray(r.data)) ? r.data : []; },
                layout: 'fitColumns',
                pagination: true,
                paginationSize: 50,
                paginationSizeSelector: [25, 50, 100, 250],
                placeholder: 'No channels yet 🫠',
                initialSort: [{ column: 'channel', dir: 'asc' }],
                columns: [
                    {
                        title: 'Channel', field: 'channel', widthGrow: 3, minWidth: 220,
                        formatter: function (c) {
                            var d = c.getData();
                            var logo = d.logo
                                ? '<img class="rl-logo" src="/storage/' + esc(d.logo) + '" alt="" onerror="this.outerHTML=\'<div class=&quot;rl-logo-ph&quot;>' + esc((d.channel || '?').charAt(0).toUpperCase()) + '</div>\'">'
                                : '<div class="rl-logo-ph">' + esc((d.channel || '?').charAt(0).toUpperCase()) + '</div>';
                            return W('<div class="rl-ch">' + logo + '<span class="rl-ch-name" title="' + esc(d.channel) + '">' + esc(d.channel) + '</span></div>');
                        }
                    },
                    {
                        title: 'Verdict', field: 'rating', width: 170, headerSort: true,
                        formatter: function (c) {
                            var r = c.getValue();
                            if (!r) { return W('<span class="rl-pill none">👀 Not checked</span>'); }
                            return W('<span class="rl-pill ' + esc(r) + '">' + EMOJI[r] + ' ' + LABEL[r] + '</span>');
                        }
                    },
                    {
                        title: 'Last audit', field: 'audited_at', width: 190,
                        formatter: function (c) {
                            var d = c.getData();
                            if (!d.audited_at) { return W('<span class="rl-meta">—</span>'); }
                            return W('<div class="rl-meta"><b>' + esc(d.audited_at) + '</b><br>' + (d.audited_by ? 'by ' + esc(d.audited_by) : '') + '</div>');
                        }
                    },
                    {
                        title: 'Note', field: 'note', widthGrow: 3, headerSort: false,
                        formatter: function (c) {
                            var v = c.getValue();
                            return W(v ? '<div class="rl-note">“' + esc(v) + '”</div>' : '<span class="rl-meta">—</span>');
                        }
                    },
                    {
                        title: 'Audits', field: 'audits', width: 90, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number',
                        formatter: function (c) { return W('<span class="rl-count">' + Number(c.getValue() || 0) + '</span>', true); }
                    },
                    {
                        title: '', field: 'id', width: 130, headerSort: false, hozAlign: 'center',
                        formatter: function () { return W('<button type="button" class="rl-btn">✨ Audit</button>', true); },
                        cellClick: function (e, cell) { openModal(cell.getData()); }
                    }
                ]
            });

            function applyFilters() {
                var q = search.trim().toLowerCase();
                table.setFilter(function (d) {
                    if (q && String(d.channel || '').toLowerCase().indexOf(q) === -1) { return false; }
                    if (filter === 'none') { return !d.rating; }
                    if (filter) { return d.rating === filter; }
                    return true;
                });
            }

            function updateCounts() {
                var rows = table.getData();
                var c = { high: 0, moderate: 0, low: 0, none: 0 };
                rows.forEach(function (r) { c[r.rating || 'none']++; });
                $('cHigh').textContent = c.high;
                $('cModerate').textContent = c.moderate;
                $('cLow').textContent = c.low;
                $('cNone').textContent = c.none;
                var total = rows.length, done = total - c.none;
                $('rlProgressText').textContent = done + ' / ' + total + ' checked' + (total && done === total ? ' 🎉' : '');
                $('rlProgressBar').style.width = (total ? Math.round(done / total * 100) : 0) + '%';
                document.querySelectorAll('.rl-chip').forEach(function (el) { el.classList.toggle('on', el.getAttribute('data-f') === filter); });
            }
            table.on('dataProcessed', updateCounts);

            document.querySelectorAll('.rl-chip').forEach(function (el) {
                function go() {
                    var f = el.getAttribute('data-f');
                    filter = filter === f ? '' : f;
                    applyFilters();
                    updateCounts();
                }
                el.addEventListener('click', go);
                el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
            });
            $('rlSearch').addEventListener('input', function () { search = this.value; applyFilters(); });

            /* ---------- modal ---------- */
            var picked = '';
            var current = null;

            function pick(v) {
                picked = v;
                document.querySelectorAll('.rl-opt').forEach(function (el) { el.classList.toggle('on', el.getAttribute('data-v') === v); });
                $('rlSave').disabled = !v;
            }
            document.querySelectorAll('.rl-opt').forEach(function (el) {
                el.addEventListener('click', function () { pick(el.getAttribute('data-v')); });
                el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(el.getAttribute('data-v')); } });
            });

            function openModal(d) {
                current = d;
                $('rlChannelId').value = d.id;
                $('rlModalChannel').textContent = d.channel;
                $('rlNote').value = '';
                $('rlErr').classList.add('d-none');
                pick('');
                var hist = d.history || [];
                $('rlHistWrap').classList.toggle('d-none', !hist.length);
                $('rlHist').innerHTML = hist.map(function (h) {
                    return '<div class="rl-hist-item"><span>' + (EMOJI[h.rating] || '') + '</span><div><b>' + esc(LABEL[h.rating] || h.rating) + '</b>'
                        + ' <span class="when">' + esc(h.at || '') + (h.by ? ' · ' + esc(h.by) : '') + '</span>'
                        + (h.note ? '<div>' + esc(h.note) + '</div>' : '') + '</div></div>';
                }).join('');
                bootstrap.Modal.getOrCreateInstance($('rlModal')).show();
            }

            function toast(msg) {
                var t = $('rlToast');
                t.textContent = msg;
                t.classList.add('show');
                clearTimeout(toast._t);
                toast._t = setTimeout(function () { t.classList.remove('show'); }, 2600);
            }

            $('rlSave').addEventListener('click', function () {
                if (!picked || !current) { return; }
                var btn = this, err = $('rlErr');
                btn.disabled = true;
                err.classList.add('d-none');
                fetch(saveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ channel_id: current.id, rating: picked, note: $('rlNote').value })
                }).then(function (res) {
                    return res.json().catch(function () { return {}; }).then(function (b) { return { ok: res.ok, body: b }; });
                }).then(function (out) {
                    if (out.ok && out.body && out.body.ok) {
                        bootstrap.Modal.getOrCreateInstance($('rlModal')).hide();
                        var name = current.channel, v = picked;
                        // Reload the rows so the verdict, history and counts come from the server.
                        table.replaceData().then(function () { updateCounts(); });
                        toast(EMOJI[v] + ' ' + name + ' marked ' + LABEL[v].toLowerCase());
                    } else {
                        var msg = 'Could not save. Try again?';
                        if (out.body && out.body.errors) { msg = Object.values(out.body.errors).map(function (a) { return a.join(' '); }).join(' '); }
                        else if (out.body && out.body.message) { msg = out.body.message; }
                        err.textContent = msg;
                        err.classList.remove('d-none');
                        btn.disabled = false;
                    }
                }).catch(function () {
                    err.textContent = 'Network hiccup. Try again?';
                    err.classList.remove('d-none');
                    btn.disabled = false;
                });
            });
        })();
    </script>
@endsection
