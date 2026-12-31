@extends('layouts.vertical', ['title' => 'Label Studio'])

@section('css')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .ls { font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif; --ink:#0f172a; --mut:#64748b; --line:#e8ecf4; --card:#fff; --acc:#6d5efc; --acc2:#22d3ee; --good:#10b981; --warn:#f59e0b; --bad:#ef4444; color:var(--ink); }
        .ls * { box-sizing: border-box; }
        .ls-hero { position:relative; overflow:hidden; border-radius:22px; padding:22px 26px; margin-bottom:16px; color:#fff;
            background: radial-gradient(900px 300px at 100% -20%, rgba(34,211,238,.45), transparent 60%), radial-gradient(700px 300px at 0% 120%, rgba(244,114,182,.40), transparent 60%), linear-gradient(135deg,#1e1b4b 0%,#4338ca 55%,#6d5efc 100%);
            box-shadow:0 18px 40px -18px rgba(67,56,202,.55); }
        .ls-hero h1 { font-size:26px; font-weight:800; letter-spacing:-.02em; margin:0; }
        .ls-hero p { margin:4px 0 0; opacity:.85; font-size:13.5px; }
        .ls-hero-top { display:flex; flex-wrap:wrap; gap:14px; align-items:center; justify-content:space-between; }
        .ls-chips { display:flex; flex-wrap:wrap; gap:7px; margin-top:14px; }
        .ls-chip { display:inline-flex; align-items:center; gap:7px; padding:5px 11px; border-radius:999px; font-size:11.5px; font-weight:700; background:rgba(255,255,255,.13); border:1px solid rgba(255,255,255,.22); backdrop-filter: blur(6px); }
        .ls-dot { width:8px; height:8px; border-radius:50%; background:#94a3b8; display:inline-block; }
        .ls-dot.on { background:#34d399; box-shadow:0 0 0 3px rgba(52,211,153,.25); }
        .ls-dot.off { background:#fb7185; }
        .ls-btn { border:0; cursor:pointer; font-weight:700; font-size:12.5px; border-radius:12px; padding:8px 14px; display:inline-flex; align-items:center; gap:7px; transition:transform .12s, box-shadow .12s, background .12s; font-family:inherit; }
        .ls-btn:active { transform:scale(.97); }
        .ls-btn.glass { background:rgba(255,255,255,.16); color:#fff; border:1px solid rgba(255,255,255,.28); }
        .ls-btn.glass:hover { background:rgba(255,255,255,.26); }
        .ls-btn.pri { background:linear-gradient(135deg,#6d5efc,#8b5cf6); color:#fff; box-shadow:0 8px 18px -8px rgba(109,94,252,.8); }
        .ls-btn.pri:hover { box-shadow:0 10px 22px -8px rgba(109,94,252,.95); }
        .ls-btn.ghost { background:#f1f4fb; color:#334155; }
        .ls-btn.ghost:hover { background:#e6ebf7; }
        .ls-btn.buy { background:linear-gradient(135deg,#10b981,#059669); color:#fff; padding:7px 13px; }
        .ls-btn.buy:hover { box-shadow:0 8px 16px -8px rgba(16,185,129,.9); }
        .ls-btn[disabled] { opacity:.5; cursor:not-allowed; box-shadow:none; }
        .ls-tabs { display:inline-flex; gap:4px; padding:5px; background:#eef1f9; border-radius:15px; margin-bottom:14px; }
        .ls-tab { border:0; background:transparent; padding:8px 16px; border-radius:11px; font-weight:700; font-size:13px; color:#64748b; cursor:pointer; font-family:inherit; display:flex; align-items:center; gap:7px; }
        .ls-tab.active { background:#fff; color:#4338ca; box-shadow:0 4px 12px -6px rgba(15,23,42,.25); }
        .ls-count { background:#e0e7ff; color:#4338ca; border-radius:999px; padding:1px 8px; font-size:11px; }
        .ls-card { background:var(--card); border:1px solid var(--line); border-radius:20px; box-shadow:0 10px 30px -20px rgba(15,23,42,.25); padding:16px; }
        .ls-toolbar { display:flex; flex-wrap:wrap; gap:9px; align-items:center; margin-bottom:12px; }
        .ls-input, .ls-select { height:38px; border:1px solid var(--line); background:#f8fafc; border-radius:12px; padding:0 12px; font-size:13px; font-family:inherit; color:var(--ink); outline:none; }
        .ls-input:focus, .ls-select:focus { border-color:#a5b4fc; box-shadow:0 0 0 4px rgba(109,94,252,.12); background:#fff; }
        .ls-search { min-width:260px; flex:1; max-width:380px; }
        .ls-switch { display:inline-flex; gap:7px; align-items:center; font-size:12.5px; font-weight:600; color:#475569; cursor:pointer; user-select:none; }
        .ls-spacer { flex:1; }
        .ls-pane { display:none; } .ls-pane.active { display:block; animation: lsfade .25s ease; }
        @keyframes lsfade { from { opacity:0; transform:translateY(6px);} to { opacity:1; transform:none; } }

        /* tabulator skin */
        .ls .tabulator { border:0; background:transparent; font-family:inherit; font-size:12.5px; }
        .ls .tabulator .tabulator-header { background:transparent; border-bottom:1px solid var(--line); color:#64748b; }
        .ls .tabulator .tabulator-header .tabulator-col { background:transparent; border-right:0; }
        .ls .tabulator .tabulator-col .tabulator-col-content { padding:8px 4px; }
        .ls .tabulator .tabulator-col .tabulator-col-title { white-space:normal !important; text-overflow:clip !important; overflow:visible !important; line-height:1.25; }
        /* The declared columns (the ones every rate is priced on) get a light green background. */
        .ls .tabulator-row .tabulator-cell.ls-decl { background:#e8f8ee !important; }
        .ls .tabulator-row:hover .tabulator-cell.ls-decl { background:#d6f1e0 !important; }
        .ls .tabulator .tabulator-header .tabulator-col.ls-decl { background:#d3f0de !important; }
        .ls .tabulator .tabulator-col-title { font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:#64748b; }
        .ls .tabulator-row { border-bottom:1px solid #f0f3fa; min-height:46px; background:transparent; cursor:default; transition:background .12s; display:flex; flex-wrap:nowrap; align-items:stretch; white-space:nowrap; }
        .ls .tabulator-row:hover { background:#f5f3ff !important; }
        .ls .tabulator-row .tabulator-cell { border-right:0; padding:8px 6px; display:flex; align-items:center; flex:none; min-height:46px; overflow:hidden; text-overflow:ellipsis; }
        .ls .tabulator-row .tabulator-cell > div { min-width:0; overflow:hidden; text-overflow:ellipsis; }
        .ls .tabulator-row .tabulator-cell[style*="text-align: center"] { justify-content:center; }
        .ls .tabulator-row .tabulator-cell[style*="text-align: center"] > div { text-align:center; }
        .ls .tabulator-footer { background:transparent; border-top:1px solid var(--line); }
        .ls .tabulator-page { border-radius:9px; }
        .ls .tabulator-page.active { background:#6d5efc !important; color:#fff !important; }
        .ls-pill { display:inline-block; padding:3px 10px; border-radius:999px; font-size:11px; font-weight:700; background:#eef2ff; color:#4338ca; white-space:nowrap; }
        .ls-pill.green { background:#d1fae5; color:#047857; } .ls-pill.amber { background:#fef3c7; color:#b45309; } .ls-pill.red { background:#fee2e2; color:#b91c1c; } .ls-pill.grey { background:#f1f5f9; color:#64748b; }
        .ls-sub { color:var(--mut); font-size:11.5px; }
        .ls-strong { font-weight:700; }
        .ls-best { font-weight:800; color:#047857; }

        /* quick quote */
        .ls-form { display:grid; grid-template-columns:repeat(12,1fr); gap:12px; }
        .ls-field { display:flex; flex-direction:column; gap:5px; }
        .ls-field label { font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.05em; color:#64748b; }
        .ls-field .ls-input { width:100%; }
        .c2{grid-column:span 2}.c3{grid-column:span 3}.c4{grid-column:span 4}.c6{grid-column:span 6}.c12{grid-column:span 12}
        @media (max-width: 900px) { .c2,.c3,.c4,.c6 { grid-column: span 6; } }

        /* drawer */
        .ls-scrim { position:fixed; inset:0; background:rgba(15,23,42,.45); backdrop-filter:blur(3px); opacity:0; pointer-events:none; transition:opacity .2s; z-index:1990; }
        .ls-scrim.open { opacity:1; pointer-events:auto; }
        .ls-drawer { position:fixed; top:0; right:0; bottom:0; width:min(760px,100vw); background:#f6f7fc; z-index:2000; transform:translateX(104%); transition:transform .28s cubic-bezier(.2,.8,.2,1); display:flex; flex-direction:column; box-shadow:-30px 0 60px -30px rgba(15,23,42,.45); }
        .ls-drawer.open { transform:none; }
        .ls-d-head { padding:18px 22px 14px; background:#fff; border-bottom:1px solid var(--line); display:flex; gap:12px; align-items:flex-start; }
        .ls-d-head h3 { margin:0; font-size:18px; font-weight:800; letter-spacing:-.01em; }
        .ls-x { margin-left:auto; border:0; background:#f1f4fb; width:34px; height:34px; border-radius:11px; cursor:pointer; font-size:16px; color:#475569; }
        .ls-d-body { padding:16px 22px 28px; overflow:auto; flex:1; }
        .ls-parcel { background:#fff; border:1px solid var(--line); border-radius:16px; padding:12px; display:grid; grid-template-columns:repeat(6,1fr); gap:9px; margin-bottom:14px; }
        .ls-parcel .ls-field.w2 { grid-column:span 2; }
        .ls-parcel .ls-input { height:34px; }
        .ls-hero-rate { position:relative; border-radius:20px; padding:18px 20px; color:#fff; margin-bottom:14px; background:linear-gradient(135deg,#059669 0%,#10b981 45%,#22d3ee 130%); box-shadow:0 18px 34px -18px rgba(5,150,105,.8); overflow:hidden; }
        .ls-hero-rate:before { content:''; position:absolute; right:-40px; top:-40px; width:160px; height:160px; background:rgba(255,255,255,.16); border-radius:50%; }
        .ls-hero-tag { font-size:10.5px; font-weight:800; letter-spacing:.09em; text-transform:uppercase; background:rgba(255,255,255,.22); padding:4px 10px; border-radius:999px; display:inline-block; }
        .ls-hero-price { font-size:40px; font-weight:800; letter-spacing:-.03em; line-height:1.05; margin:8px 0 2px; }
        .ls-hero-svc { font-size:15px; font-weight:700; }
        .ls-hero-meta { font-size:12px; opacity:.92; margin-top:3px; }
        .ls-hero-row { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; justify-content:space-between; position:relative; }
        .ls-hero-rate .ls-btn.buy { background:#fff; color:#047857; font-size:13.5px; padding:10px 18px; box-shadow:0 10px 20px -10px rgba(0,0,0,.4); }
        .ls-filters { display:flex; flex-wrap:wrap; gap:7px; align-items:center; margin:2px 0 10px; }
        .ls-fchip { border:1px solid var(--line); background:#fff; border-radius:999px; padding:5px 11px; font-size:12px; font-weight:700; cursor:pointer; color:#475569; font-family:inherit; display:inline-flex; gap:6px; align-items:center; }
        .ls-fchip.active { background:#1e1b4b; color:#fff; border-color:#1e1b4b; }
        .ls-fchip small { opacity:.7; font-weight:600; }
        .ls-seg { display:inline-flex; background:#eaedf7; border-radius:10px; padding:3px; margin-left:auto; }
        .ls-seg button { border:0; background:transparent; font-size:11.5px; font-weight:700; padding:4px 10px; border-radius:8px; color:#64748b; cursor:pointer; font-family:inherit; }
        .ls-seg button.active { background:#fff; color:#4338ca; box-shadow:0 2px 6px -2px rgba(0,0,0,.2); }
        .ls-rate { position:relative; display:grid; grid-template-columns:44px 1fr auto auto; gap:12px; align-items:center; background:#fff; border:1px solid var(--line); border-radius:16px; padding:11px 14px; margin-bottom:8px; transition:transform .12s, box-shadow .12s, border-color .12s; }
        .ls-rate:hover { transform:translateY(-1px); box-shadow:0 12px 24px -16px rgba(15,23,42,.35); border-color:#c7d2fe; }
        .ls-rate.best { border-color:#6ee7b7; background:linear-gradient(0deg,#fff,#f0fdf8); }
        .ls-logo { width:44px; height:44px; border-radius:13px; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:11px; color:#fff; letter-spacing:.02em; }
        .ls-rate-svc { font-weight:700; font-size:13.5px; display:flex; gap:7px; align-items:center; flex-wrap:wrap; }
        .ls-rate-meta { font-size:11.5px; color:var(--mut); margin-top:2px; display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
        .ls-bar { height:4px; border-radius:99px; background:#eef1f8; margin-top:7px; overflow:hidden; }
        .ls-bar > i { display:block; height:100%; border-radius:99px; background:linear-gradient(90deg,#34d399,#6d5efc); }
        .ls-price { text-align:right; }
        .ls-price b { font-size:19px; font-weight:800; letter-spacing:-.02em; display:block; }
        .ls-price span { font-size:11px; font-weight:700; color:#b45309; }
        .ls-price span.z { color:#047857; }
        .ls-quoteonly { font-size:11px; font-weight:700; color:#94a3b8; background:#f1f5f9; padding:6px 10px; border-radius:10px; white-space:nowrap; }
        .ls-health { display:flex; flex-wrap:wrap; gap:6px; margin-top:14px; }
        .ls-h { font-size:11px; font-weight:700; padding:4px 10px; border-radius:999px; background:#fff; border:1px solid var(--line); color:#475569; display:inline-flex; gap:6px; align-items:center; cursor:default; }
        .ls-skel { height:62px; border-radius:16px; margin-bottom:8px; background:linear-gradient(90deg,#eef1f9 25%,#f8f9fd 37%,#eef1f9 63%); background-size:400% 100%; animation: lssk 1.2s ease infinite; }
        @keyframes lssk { 0% { background-position:100% 50%; } 100% { background-position:0 50%; } }
        .ls-empty { text-align:center; padding:34px 14px; color:#64748b; font-size:13px; }
        .ls-warn { background:#fffbeb; border:1px solid #fde68a; color:#92400e; border-radius:12px; padding:8px 12px; font-size:12px; font-weight:600; margin-bottom:10px; }
        .ls-err { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; border-radius:12px; padding:10px 12px; font-size:12.5px; font-weight:600; margin-bottom:10px; }

        /* modal + toast */
        .ls-modal-wrap { position:fixed; inset:0; z-index:2100; display:none; align-items:center; justify-content:center; background:rgba(15,23,42,.55); backdrop-filter:blur(4px); }
        .ls-modal-wrap.open { display:flex; }
        .ls-modal.wide { width:min(860px,95vw); max-height:90vh; overflow:auto; }
        .ls-modal.xwide { width:min(1240px,97vw); max-height:92vh; overflow:auto; }
        .ls-bulk td, .ls-bulk th { white-space:nowrap; }
        .ls-bulk .ls-select { height:32px; max-width:430px; font-size:12.5px; }
        .ls-bulk tr.off td { opacity:.5; }
        .ls-bulk tr.ok td { background:#ecfdf5; }
        .ls-bulk tr.bad td { background:#fef2f2; }
        .ls-bulk-bar { height:8px; border-radius:6px; background:#eef0f6; overflow:hidden; margin:12px 0 6px; }
        .ls-bulk-bar i { display:block; height:100%; width:0; background:linear-gradient(90deg,#6d5efc,#10b981); transition:width .25s; }
        .ls-rules { width:100%; border-collapse:collapse; margin:10px 0; font-size:13px; }
        .ls-rules th { text-align:left; font-size:10.5px; text-transform:uppercase; letter-spacing:.06em; color:#64748b; padding:6px 6px; }
        .ls-rules td { padding:7px 6px; border-top:1px solid #eef0f6; vertical-align:middle; }
        .ls-rules .ls-input { width:84px; }
        .ls-rules label { display:inline-flex; align-items:center; gap:4px; margin:0 12px 4px 0; white-space:nowrap; font-weight:600; }
        .ls-modal { width:min(440px,92vw); background:#fff; border-radius:22px; padding:22px; box-shadow:0 30px 70px -20px rgba(0,0,0,.5); animation: lsfade .2s ease; }
        .ls-modal h4 { margin:0 0 4px; font-weight:800; font-size:18px; }
        .ls-modal .ls-sum { background:#f6f7fc; border-radius:14px; padding:12px 14px; margin:12px 0; font-size:13px; }
        .ls-modal .ls-sum div { display:flex; justify-content:space-between; padding:3px 0; }
        .ls-toasts { position:fixed; right:18px; bottom:18px; z-index:2200; display:flex; flex-direction:column; gap:8px; }
        .ls-toast { background:#0f172a; color:#fff; padding:11px 16px; border-radius:14px; font-size:13px; font-weight:600; box-shadow:0 14px 30px -12px rgba(0,0,0,.5); max-width:380px; animation: lsfade .2s ease; }
        .ls-toast.ok { background:#047857; } .ls-toast.err { background:#b91c1c; }
    </style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('layouts.shared/page-title', ['page_title' => 'Label Studio', 'sub_title' => 'Label Spent'])

    <div class="ls" id="ls">
        <div class="ls-hero">
            <div class="ls-hero-top">
                <div>
                    <h1>Label Studio</h1>
                    <p>Every carrier and shipping app priced side by side. Lowest rate on top, one click to buy.</p>
                </div>
                <div style="display:flex; gap:8px;">
                    <button class="ls-btn glass" id="lsRefresh">&#8635; Refresh orders</button>
                </div>
            </div>
            <div class="ls-chips">
                @foreach ($providers as $p)
                    <span class="ls-chip" title="{{ $p['configured'] ? ($p['can_buy'] ? 'Connected: quotes and buys labels' : 'Connected: quotes only. '.($p['buy_note'] ?? '')) : 'Not connected: add the keys in .env' }}">
                        <i class="ls-dot {{ $p['configured'] ? 'on' : 'off' }}"></i>{{ $p['label'] }}
                        <small style="opacity:.7">{{ $p['configured'] ? ($p['can_buy'] ? 'buy + quote' : 'quote') : 'off' }}</small>
                    </span>
                @endforeach
            </div>
        </div>

        @unless ($canBuy)
            <div class="ls-warn">Label purchases are not ready yet: run <code>php artisan migrate</code> on the server (creates shipping_label_purchases). Rate shopping works already.</div>
        @endunless

        <div class="ls-tabs">
            <button class="ls-tab active" data-pane="orders">Orders to ship <span class="ls-count" id="lsOrdersCount">0</span></button>
            <button class="ls-tab" data-pane="quick">Quick quote</button>
            <button class="ls-tab" data-pane="bought">Purchased labels <span class="ls-count" id="lsBoughtCount">0</span></button>
        </div>

        <div class="ls-pane active" id="pane-orders">
            <div class="ls-card">
                <div class="ls-toolbar">
                    <input class="ls-input ls-search" id="lsSearch" type="search" placeholder="Search order, name, ZIP, SKU...">
                    <select class="ls-select" id="lsChannel"><option value="">All channels</option></select>
                    <label class="ls-switch"><input type="checkbox" id="lsNeedsSize"> Missing weight / size</label>
                    <label class="ls-switch"><input type="checkbox" id="lsHideBought" checked> Hide label bought</label>
                    <select class="ls-select" id="lsAge" title="Only orders of the chosen period are shown.">
                        <option value="7">L7 (last 7 days)</option>
                        <option value="30" selected>L30 (last 30 days)</option>
                        <option value="90">L90 (last 90 days)</option>
                        <option value="custom">Custom range</option>
                    </select>
                    <span id="lsCustomRange" style="display:none;align-items:center;gap:6px">
                        <input type="date" class="ls-input" id="lsFrom" title="From (order date)">
                        <span class="ls-sub">to</span>
                        <input type="date" class="ls-input" id="lsTo" title="To (order date)">
                    </span>
                    <button type="button" class="ls-btn" id="lsTemuAddr" style="display:none" title="Temu hides the buyer address. This asks Temu for the address of every Temu order in the list that has none, then reloads the list.">Fetch Temu addresses</button>
                    <button type="button" class="ls-btn" id="lsFetchRules" title="Choose which carriers are asked for each weight slab, so the automatic fetch is faster">Fetch Rules</button>
                    <span class="ls-sub" id="lsFetchRates" title="Best rates are fetched automatically"></span>
                    <button type="button" class="ls-btn buy" id="lsBulkBuy" title="Tick orders, then buy all their labels at once. You see every price first and can change the carrier.">Buy labels in bulk</button>
                    <span class="ls-spacer"></span>
                    <span class="ls-sub" id="lsOrdersNote"></span>
                </div>
                <div id="lsOrdersTable"></div>
            </div>
        </div>

        <div class="ls-pane" id="pane-quick">
            <div class="ls-card">
                <form id="lsQuickForm" class="ls-form" autocomplete="off">
                    <div class="ls-field c4"><label>Recipient name</label><input class="ls-input" name="name" placeholder="Jane Doe"></div>
                    <div class="ls-field c6"><label>Street</label><input class="ls-input" name="street1" placeholder="123 Main St"></div>
                    <div class="ls-field c2"><label>Residential</label><select class="ls-select" name="residential"><option value="1">Yes</option><option value="0">Business</option></select></div>
                    <div class="ls-field c4"><label>City</label><input class="ls-input" name="city"></div>
                    <div class="ls-field c2"><label>State</label><input class="ls-input" name="state" maxlength="30" placeholder="CA"></div>
                    <div class="ls-field c3"><label>Destination ZIP *</label><input class="ls-input" name="zip" required placeholder="90210"></div>
                    <div class="ls-field c3"><label>Ship-from ZIP</label><input class="ls-input" name="from_zip" value="{{ $shipFromZip }}" placeholder="from .env"></div>
                    <div class="ls-field c2"><label>Weight lb</label><input class="ls-input" name="lb" type="number" step="0.01" min="0" value="1"></div>
                    <div class="ls-field c2"><label>Weight oz</label><input class="ls-input" name="oz" type="number" step="0.01" min="0" value="0"></div>
                    <div class="ls-field c2"><label>Length in</label><input class="ls-input" name="length" type="number" step="0.1" min="0" value="10"></div>
                    <div class="ls-field c2"><label>Width in</label><input class="ls-input" name="width" type="number" step="0.1" min="0" value="8"></div>
                    <div class="ls-field c2"><label>Height in</label><input class="ls-input" name="height" type="number" step="0.1" min="0" value="4"></div>
                    <div class="ls-field c2" style="justify-content:flex-end"><button class="ls-btn pri" type="submit" style="height:38px; justify-content:center">Compare rates</button></div>
                </form>
                <p class="ls-sub" style="margin:12px 0 0">Quick quotes price any parcel without an order (Veeqo rates need an order, the other APIs work without). Buy from the Orders tab so the label and tracking stay tied to the order.</p>
            </div>
        </div>

        <div class="ls-pane" id="pane-bought">
            <div class="ls-card">
                <div class="ls-toolbar">
                    <input class="ls-input ls-search" id="lsBoughtSearch" type="search" placeholder="Search order, SKU, tracking, carrier...">
                    <select class="ls-select" id="lsBoughtRange">
                        <option value="today">Today</option>
                        <option value="7">Last 7 days</option>
                        <option value="30">Last 30 days</option>
                        <option value="all">All time</option>
                    </select>
                    <span class="ls-spacer"></span>
                    <span class="ls-sub" id="lsBoughtNote"></span>
                    <button type="button" class="ls-btn ghost" id="lsRemoveFailed" style="display:none" title="Delete the failed attempts listed below (bought labels are never removed)">Remove failed</button>
                    <button type="button" class="ls-btn pri" id="lsDownloadNew" title="Download only the labels that were not downloaded before, in one ZIP. They are marked as downloaded; older labels stay in the list.">Download new labels (ZIP)</button>
                </div>
                <div class="ls-toolbar" style="margin-top:-4px" id="lsManageBar">
                    <select class="ls-select" id="lsBoughtState" title="Which labels to list">
                        <option value="all">All labels</option>
                        <option value="new">New (not downloaded)</option>
                        <option value="done">Downloaded before</option>
                    </select>
                    <button type="button" class="ls-btn ghost" id="lsDownloadSel" title="Download the ticked labels again or for the first time">Download ticked</button>
                    <button type="button" class="ls-btn ghost" id="lsMarkDone" title="Mark the ticked labels as downloaded (nothing is deleted)">Mark ticked as downloaded</button>
                    <button type="button" class="ls-btn ghost" id="lsMarkNew" title="Mark the ticked labels as new again so the next download includes them">Mark ticked as new</button>
                    <button type="button" class="ls-btn ghost" id="lsMarkAllDone" title="Mark every label in the list below as downloaded, without downloading (use once for labels you already printed)">Mark all listed as downloaded</button>
                    <button type="button" class="ls-btn ghost" id="lsDownloadAll" title="Download every label listed below, also the ones downloaded before">Download all listed (again)</button>
                    <span class="ls-spacer"></span>
                    <span class="ls-sub" id="lsSelNote"></span>
                </div>
                <form id="lsDlForm" method="POST" action="{{ route('label.studio.labels.download') }}" target="_blank" style="display:none">
                    @csrf
                    <input type="hidden" name="ids" id="lsDlIds" value="">
                    <input type="hidden" name="only_new" id="lsDlOnlyNew" value="0">
                </form>
                <div id="lsBoughtTable"></div>
            </div>
        </div>
    </div>

    <div class="ls-scrim" id="lsScrim"></div>
    <aside class="ls-drawer" id="lsDrawer" aria-hidden="true">
        <div class="ls-d-head">
            <div>
                <h3 id="lsDTitle">Rates</h3>
                <div class="ls-sub" id="lsDSub"></div>
            </div>
            <button class="ls-x" id="lsDClose" aria-label="Close">&#10005;</button>
        </div>
        <div class="ls-d-body" id="lsDBody"></div>
    </aside>

    <div class="ls-modal-wrap" id="lsModalWrap"><div class="ls-modal" id="lsModal"></div></div>
    <div class="ls-toasts" id="lsToasts"></div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        window.LS = {
            urls: {
                orders: @json(route('label.studio.orders')),
                quote: @json(route('label.studio.quote')),
                purchase: @json(route('label.studio.purchase')),
                order: @json(url('/label-studio/order')),
                purchases: @json(route('label.studio.purchases')),
                removeFailed: @json(route('label.studio.purchases.remove-failed')),
                temuAddresses: @json(route('label.studio.temu-addresses')),
                purchasesBase: @json(url('/label-studio/purchases')),
                markDownloaded: @json(route('label.studio.labels.mark')),
            },
            canBuy: @json($canBuy),
            veeqoSource: @json(strtolower((string) config('services.label_studio.source', 'marketplaces')) === 'veeqo'),
            providers: @json($providers),
            shipFromZip: @json($shipFromZip),
            fetchRules: @json($fetchRules),
            urls_rules: @json(route('label.studio.fetch-rules.save')),
        };
    </script>
    @verbatim
    <script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const $ = (s, r = document) => r.querySelector(s);
        const $$ = (s, r = document) => [...r.querySelectorAll(s)];
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const money = (n) => (n === null || n === undefined || n === '' || isNaN(n)) ? '-' : '$' + Number(n).toFixed(2);
        const wt = (oz) => { oz = Number(oz || 0); if (oz <= 0) return '-'; oz = Math.max(1, Math.round(oz)); const lb = Math.floor(oz / 16); const o = oz - lb * 16; return (lb ? lb + ' lb ' : '') + (o ? o + ' oz' : '').trim(); };
        const CARRIER = {
            usps: ['USPS', '#334eac'], ups: ['UPS', '#7a4a1e'], fedex: ['FedEx', '#5b2d90'], dhl: ['DHL', '#d99e00'],
            gofo: ['GOFO', '#0891b2'], ontrac: ['OnTrac', '#15803d'], amazon: ['AMZ', '#0f172a'], other: ['SHIP', '#64748b'],
        };
        const PROV = { veeqo: 'Veeqo', shipstation: 'ShipStation', shippo: 'Shippo', usps: 'USPS API', ups: 'UPS API', fedex: 'FedEx API', gofo: 'GOFO' };

        function toast(msg, type) {
            const el = document.createElement('div');
            el.className = 'ls-toast ' + (type || '');
            el.textContent = msg;
            $('#lsToasts').appendChild(el);
            setTimeout(() => el.remove(), type === 'err' ? 8000 : 4500);
        }
        async function api(url, opts = {}) {
            const res = await fetch(url, Object.assign({ headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }, opts));
            let json = {};
            try { json = await res.json(); } catch (e) { /* non-json */ }
            if (!res.ok && !json.message) json.message = 'Request failed (HTTP ' + res.status + ')';
            json._status = res.status;
            return json;
        }

        /* ---------- tabs ---------- */
        $$('.ls-tab').forEach((t) => t.addEventListener('click', () => {
            $$('.ls-tab').forEach((x) => x.classList.toggle('active', x === t));
            $$('.ls-pane').forEach((p) => p.classList.toggle('active', p.id === 'pane-' + t.dataset.pane));
            if (t.dataset.pane === 'bought') { loadBought(); }
            setTimeout(() => { ordersTable && ordersTable.redraw(); boughtTable && boughtTable.redraw(); }, 30);
        }));

        /* ---------- orders ---------- */
        let ordersTable = null, boughtTable = null, orders = [];
        function destCell(c) {
            const r = c.getData();
            const street = [r.street1, r.street2].filter(Boolean).join(', ');
            const line2 = esc(r.city) + (r.state ? ', ' + esc(r.state) : '') + ' ' + esc(r.zip) + (r.country && r.country !== 'US' ? ' · ' + esc(r.country) : '');
            return '<div title="' + esc(r.address_full || '') + '"><div class="ls-strong" style="font-size:13px">' + esc(r.name || '-') + '</div><div>' + (street ? esc(street) : '<span class="ls-pill amber" title="No Shopify copy of this order was found yet, so there is no delivery address">' + (r.no_address && r.channel_type !== 'shopify' ? 'no address yet' : 'street missing') + '</span>') + '</div><div class="ls-sub">' + line2 + '</div></div>';
        }
        // The parcel size the rate engine really prices: a side that is missing is priced as 6 in (see ShippingRateAggregator::normalize).
        // Shipping Master style: below 1 lb in OZ, 1 lb and above in LB, one decimal.
        const declWt = (oz) => { const lb = Number(oz || 0) / 16; if (lb <= 0) return '-'; return lb < 1 ? Math.max(1, Math.round(lb * 16)) + ' OZ' : Math.round(lb) + ' LB'; };
        function declaredDims(r) {
            const l = parseFloat(r.length) || 0, w = parseFloat(r.width) || 0, h = parseFloat(r.height) || 0;
            if (l <= 0 && w <= 0 && h <= 0) return { text: '', assumed: false };
            const f = (v) => (v > 0 ? v : 6);
            return { text: f(l) + 'x' + f(w) + 'x' + f(h), assumed: l <= 0 || w <= 0 || h <= 0 };
        }
        function buildOrders() {
            ordersTable = new Tabulator('#lsOrdersTable', {
                data: [], layout: 'fitColumns', height: '62vh', placeholder: 'No orders waiting for a label.',
                pagination: true, paginationSize: 50, paginationSizeSelector: [25, 50, 100, 250], index: 'order_id',
                initialSort: [{ column: 'created_at', dir: 'desc' }],
                columns: [
                    { title: '', field: 'sel', width: 38, hozAlign: 'center', headerHozAlign: 'center', headerSort: false, titleFormatter: () => '<input type="checkbox" id="lsSelAll" title="Select every listed order">', formatter: (c) => c.getData().label_bought ? '' : '<input type="checkbox" data-sel="1"' + (c.getValue() ? ' checked' : '') + '>' },
                    { title: 'Order', field: 'number', minWidth: 118, formatter: (c) => { const r = c.getData(); const d = r.duplicates || []; return '<div><div class="ls-strong">' + esc(c.getValue()) + '</div><div class="ls-sub">' + esc(r.created_at) + '</div>' + (d.length ? '<div class="ls-sub" style="color:#6d5efc" title="Same order, merged so only one label is bought">+ ' + esc(d.map((x) => x.channel + ' ' + x.number).join(', ')) + ' (merged)</div>' : '') + '</div>'; } },
                    { title: 'Track', field: 'label_bought', width: 58, hozAlign: 'center', headerHozAlign: 'center', sorter: (a, b) => (a ? 1 : 0) - (b ? 1 : 0), headerTooltip: 'Green = a tracking number exists (label bought or already shipped). Red = no tracking yet, still to ship.', formatter: (c) => { const v = c.getValue(); const tn = v && v !== 'yes' ? String(v) : ''; return '<span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:' + (v ? '#16a34a' : '#dc2626') + ';box-shadow:0 0 0 3px ' + (v ? 'rgba(22,163,74,.18)' : 'rgba(220,38,38,.18)') + '" title="' + esc(v ? ('Tracking: ' + (tn || 'label bought')) : 'No tracking yet') + '"></span>'; } },
                    { title: 'Channel', field: 'channel_display', minWidth: 96, formatter: (c) => { const r = c.getData(); return '<div><span class="ls-pill">' + esc(c.getValue() || r.channel || '-') + '</span>' + (r.via ? '<div class="ls-sub" title="This marketplace order was pushed to Shopify and arrives in Veeqo from there">via ' + esc(r.via) + '</div>' : '') + (r.marketplace_ref ? '<div class="ls-sub">' + esc(r.marketplace_ref) + '</div>' : '') + '</div>'; } },
                    { title: 'Customer / ship to (full address)', field: 'name', minWidth: 230, formatter: destCell },
                    { title: 'Items', field: 'items', hozAlign: 'center', headerHozAlign: 'center', minWidth: 110, formatter: (c) => '<span class="ls-strong" style="color:#000;font-weight:700" title="' + esc(c.getValue()) + '">' + esc((c.getValue() || '-').slice(0, 46)) + '</span>' },
                    { title: 'QTY', field: 'qty', width: 62, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', headerTooltip: 'Total units on the order (all lines added up).', formatter: (c) => { const q = parseInt(c.getValue(), 10) || 0; if (q <= 0) return '<span class="ls-sub">-</span>'; const d = c.getData(); const short = d.inv !== null && d.inv !== undefined && d.inv !== '' && !!d.inv_short; return '<span class="ls-strong"' + (q > 1 ? ' style="color:#6d5efc"' : '') + '>' + q + '</span>' + (short ? '<span style="color:#dc3545;margin-left:4px;font-size:13px" title="Not enough stock: on hand ' + Math.round(Number(d.inv)) + ' is less than the quantity ordered">&#9650;</span>' : ''); } },
                    { title: 'On hand', field: 'inv', width: 66, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', headerTooltip: 'Shopify on-hand stock (not available). With several SKUs it is the lowest one. Red = out of stock or less than the quantity ordered.', formatter: (c) => { const v = c.getValue(); if (v === null || v === undefined || v === '') return '<span class="ls-sub">-</span>'; const bad = Number(v) <= 0 || c.getData().inv_short; return '<span class="ls-strong"' + (bad ? ' style="color:#dc3545"' : '') + '>' + Math.round(Number(v)) + '</span>'; } },
                    { title: 'Label qty', field: 'label_qty', cssClass: 'ls-decl', width: 66, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', headerTooltip: 'Label Qty from Shipping Master: how many labels (packages) the SKU needs. With several SKUs on one order they are added up.', formatter: (c) => { const v = c.getValue(); return v === null || v === undefined || v === '' ? '<span class="ls-sub" title="Not set in Shipping Master">-</span>' : '<span class="ls-strong"' + (Number(v) > 1 ? ' style="color:#6d5efc"' : '') + '>' + Math.round(Number(v)) + '</span>'; } },
                    { title: 'ACT', field: 'actual_weight_oz', hozAlign: 'center', headerHozAlign: 'center', width: 78, headerTooltip: 'Real weight of the items: Itm wt ACT from Shipping Master x qty.', formatter: (c) => c.getValue() > 0 ? esc(wt(c.getValue())) : '<span class="ls-sub">-</span>' },
                    { title: 'ACT L x W x H', field: 'act_length', width: 104, hozAlign: 'center', headerHozAlign: 'center', headerTooltip: 'Measured item size from Shipping Master (Item L / W / H IN). Shown for reference; rates use the DECL size.', formatter: (c) => { const r = c.getData(); const l = parseFloat(r.act_length) || 0, w = parseFloat(r.act_width) || 0, h = parseFloat(r.act_height) || 0; if (l <= 0 && w <= 0 && h <= 0) return '<span class="ls-sub">-</span>'; const f = (v) => (v > 0 ? Math.round(v) : '-'); return '<span class="ls-strong">' + f(l) + ' x ' + f(w) + ' x ' + f(h) + '</span>'; } },
                    { title: 'DECL', field: 'weight_oz', cssClass: 'ls-decl', width: 84, hozAlign: 'center', headerHozAlign: 'center', headerTooltip: 'From Shipping Master: Itm wt GW Decl x qty (the ACT weight when Decl is empty), or what you typed in the rate window. Below 1 lb shows in OZ, 1 lb and above in LB. Every carrier is priced on this.', formatter: (c) => c.getValue() > 0 ? '<span class="ls-strong">' + esc(declWt(c.getValue())) + '</span>' : '<span class="ls-pill amber" title="No weight, so no rate can be calculated. Open Rates and type it.">add</span>' },
                    { title: 'DECL L x W x H', field: 'length', cssClass: 'ls-decl', width: 104, hozAlign: 'center', headerHozAlign: 'center', headerTooltip: 'From Shipping Master: Item L / W / H IN Decl (the ACT size when Decl is empty), or what you typed in the rate window. Every carrier is priced on this. A missing side shows 6? and is priced as 6 in.', formatter: (c) => { const r = c.getData(); const l = parseFloat(r.length) || 0, w = parseFloat(r.width) || 0, h = parseFloat(r.height) || 0; if (l <= 0 && w <= 0 && h <= 0) return '<span class="ls-pill amber" title="No size: every side is priced as 6 in">add</span>'; const f = (v) => (v > 0 ? Math.round(v) : '<span style="color:#b45309" title="Missing: priced as 6 in">6?</span>'); return '<span class="ls-strong">' + f(l) + ' x ' + f(w) + ' x ' + f(h) + '</span>'; } },
                    { title: 'Buyer paid', field: 'buyer_paid', hozAlign: 'center', headerHozAlign: 'center', width: 96, formatter: (c) => { const m = c.getData().buyer_method || ''; const rush = /expedit|over\s*-?\s*night|next\s*-?\s*day/i.test(m); return '<div title="' + esc(m) + '"><div class="ls-strong">' + (rush ? '<span style="color:#dc3545;margin-right:4px;font-size:13px" title="Buyer chose ' + esc(m) + ': ship it fast">&#9650;</span>' : '') + money(c.getValue()) + '</div><div class="ls-sub"' + (rush ? ' style="color:#dc3545;font-weight:700"' : '') + '>' + esc(/^standard/i.test(m) ? 'Standard' : m.slice(0, 16)) + '</div></div>'; } },
                    { title: 'Ship', field: 'ship', width: 66, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', headerTooltip: 'Ship from Shipping Master (slab rate + O-Size + PR charge) for the SKUs on this order. Several units or lines are added up. Red = 20 or more.', formatter: (c) => { const v = c.getValue(); return v === null || v === undefined || v === '' ? '<span class="ls-sub">-</span>' : '<span class="ls-strong"' + (Number(v) >= 20 ? ' style="color:#dc3545"' : '') + '>' + money(v) + '</span>'; } },
                    { title: 'Temu ship', field: 'temu_ship', width: 70, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', headerTooltip: 'Temu ship from Shipping Master (slab rate + O-Size charge) for the SKUs on this order. Several units or lines are added up. Red = 20 or more.', formatter: (c) => { const v = c.getValue(); return v === null || v === undefined || v === '' ? '<span class="ls-sub">-</span>' : '<span class="ls-strong"' + (Number(v) >= 20 ? ' style="color:#dc3545"' : '') + '>' + money(v) + '</span>'; } },
                    { title: 'Best rate', field: 'best', hozAlign: 'center', headerHozAlign: 'center', width: 110, formatter: (c) => { const b = c.getValue(); if (b) { const age = b.at ? Math.max(0, Math.round((Date.now() / 1000 - b.at) / 60)) : null; const tip = age === null ? '' : 'Priced ' + (age < 60 ? age + ' min' : Math.round(age / 60) + ' h') + ' ago'; return '<div title="' + esc(tip) + '"><div class="ls-best">' + money(b.amount) + '</div><div class="ls-sub">' + esc(b.label) + '</div></div>'; } const d = c.getData(); const e = d.best_err; if (e) { const short = /ZIP/i.test(e) ? 'no ZIP / address' : /weight/i.test(e) ? 'no weight' : /Older than/i.test(e) ? 'too old' : e.length > 34 ? e.slice(0, 32) + '...' : e; return '<div title="' + esc(e) + '"><div class="ls-sub" style="color:#b45309">no rate</div><div class="ls-sub" style="font-size:10px;line-height:1.2;white-space:normal">' + esc(short) + '</div></div>'; } return (d.weight_oz > 0 && d.zip) ? '<span class="ls-sub" style="color:#6d5efc">pricing...</span>' : '<span class="ls-sub">-</span>'; } },
                    { title: '', field: 'label_bought', width: 118, hozAlign: 'right', headerSort: false, formatter: (c) => c.getValue() ? '<span class="ls-pill green">Label bought</span>' : '<button type="button" data-compare="1" class="ls-btn pri" style="padding:6px 9px">Rates</button>' },
                ],
            });
            // Only the "Compare rates" button opens the rate window; clicking anywhere else on a row does nothing.
            ordersTable.on('cellClick', (e, cell) => {
                if (e.target.closest('[data-compare]')) { openOrder(cell.getRow().getData()); }
                const box = e.target.closest('[data-sel]');
                if (box) { const d = cell.getRow().getData(); const o = orders.find((x) => x.order_id === d.order_id); if (o) o.sel = box.checked; cell.getRow().update({ sel: box.checked }); refreshFetchLabel(); }
            });
            // Header checkbox: tick or untick every order that is listed (respects the filters).
            document.addEventListener('change', (e) => {
                if (!e.target || e.target.id !== 'lsSelAll') return;
                const on = e.target.checked;
                ordersTable.getRows('active').forEach((r) => { const d = r.getData(); if (d.label_bought) return; const o = orders.find((x) => x.order_id === d.order_id); if (o) o.sel = on; r.update({ sel: on }); });
                refreshFetchLabel();
            });
        }
        // L7 / L30 / L90 / custom range of order dates. `days` = how far back the server should price (7 to 90).
        const ymdLocal = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        function orderRange() {
            const v = $('#lsAge').value;
            const today = new Date();
            let from = '', to = '';
            if (v === 'custom') { from = $('#lsFrom').value || ''; to = $('#lsTo').value || ''; }
            else { const d = new Date(); d.setDate(d.getDate() - (parseInt(v, 10) || 30)); from = ymdLocal(d); }
            let days = 30;
            if (from) days = Math.ceil((today - new Date(from + 'T00:00:00')) / 86400000) + 1;
            return { from, to, days: Math.max(7, Math.min(90, days || 30)) };
        }
        $('#lsFrom').value = (() => { const d = new Date(); d.setDate(d.getDate() - 30); return ymdLocal(d); })();
        $('#lsTo').value = ymdLocal(new Date());
        $('#lsAge').addEventListener('change', () => {
            $('#lsCustomRange').style.display = $('#lsAge').value === 'custom' ? 'inline-flex' : 'none';
            loadOrders(false, true); // tell the server how far back to price
        });
        ['#lsFrom', '#lsTo'].forEach((s) => $(s).addEventListener('change', () => loadOrders(false, true)));
        function applyOrderFilters() {
            if (!ordersTable) return;
            const q = $('#lsSearch').value.trim().toLowerCase();
            const ch = $('#lsChannel').value;
            const need = $('#lsNeedsSize').checked;
            const hide = $('#lsHideBought').checked;
            const range = orderRange();
            ordersTable.setFilter((r) => {
                if (r.created_at && ((range.from && r.created_at < range.from) || (range.to && r.created_at > range.to))) return false; // outside the chosen period
                if (ch && (r.channel_display || r.channel) !== ch) return false;
                if (need && !r.size_missing) return false;
                if (hide && r.label_bought) return false;
                if (q) {
                    const hay = [r.number, r.name, r.address_full, r.zip, r.city, r.items, r.channel, r.channel_display, r.marketplace_ref].join(' ').toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
            // Orders to ship = listed orders that still have no tracking (red dot).
            $('#lsOrdersCount').textContent = ordersTable.getData('active').filter((r) => !r.label_bought).length;
        }
        // Best rates are fetched by the server in the background and saved for everyone; this page only reads them.
        let pricingTimer = null;
        function schedulePricingPoll(res) {
            clearTimeout(pricingTimer);
            const p = res && res.pricing;
            const el = $('#lsFetchRates');
            if (el) el.textContent = p && p.pending > 0 ? 'Getting best rates in the background: ' + p.pending + ' left...' : '';
            if (p && p.pending > 0) pricingTimer = setTimeout(pollPricing, 12000);
        }
        async function pollPricing() {
            if (document.visibilityState !== 'visible') { pricingTimer = setTimeout(pollPricing, 12000); return; }
            const res = await api(window.LS.urls.orders + '?days=' + orderRange().days, { method: 'GET' });
            if (!res.ok) { pricingTimer = setTimeout(pollPricing, 20000); return; }
            const known = new Map(orders.map((o) => [o.order_id, o]));
            const list = res.data || [];
            if (list.length !== orders.length || list.some((d) => !known.has(d.order_id))) { await loadOrders(false, true); return; } // the list itself changed
            list.forEach((d) => {
                const o = known.get(d.order_id);
                const upd = {};
                if (d.best && (!o.best || o.best.amount !== d.best.amount || o.best.label !== d.best.label)) upd.best = d.best;
                if (!o.best && (d.best_err || '') !== (o.best_err || '')) upd.best_err = d.best_err || '';
                if (d.label_bought && !o.label_bought) upd.label_bought = d.label_bought;
                if (Object.keys(upd).length) { Object.assign(o, upd); const row = ordersTable.getRow(o.order_id); if (row) row.update(upd); }
            });
            schedulePricingPoll(res);
        }
        async function loadOrders(refresh, quiet) {
            if (!quiet) $('#lsOrdersNote').textContent = 'Loading orders...';
            const res = await api(window.LS.urls.orders + '?days=' + orderRange().days + (refresh ? '&refresh=1' : ''), { method: 'GET' });
            if (!res.ok) { $('#lsOrdersNote').textContent = res.message || 'Could not load orders.'; toast(res.message || 'Could not load orders', 'err'); return; }
            const keep = {}, ticked = {};
            orders.forEach((o) => { if (o.best) keep[o.order_id] = o.best; if (o.sel) ticked[o.order_id] = true; });
            orders = (res.data || []).map((o) => Object.assign(o, { sel: !!ticked[o.order_id], best: keep[o.order_id] || o.best || null, qty: (o.item_lines || []).reduce((s, l) => s + (parseInt(l.qty, 10) || 0), 0) }));
            ordersTable.setData(orders);
            const channels = res.channels || [...new Set(orders.map((o) => o.channel_display || o.channel).filter(Boolean))].map((n) => ({ name: n, count: 0 }));
            const sel = $('#lsChannel'); const cur = sel.value;
            sel.innerHTML = '<option value="">All channels (' + orders.length + ')</option>' + channels.map((c) => '<option value="' + esc(c.name) + '">' + esc(c.name) + ' (' + c.count + ')</option>').join('');
            sel.value = cur;
            applyOrderFilters();
            updateTemuBtn();
            if (res.stale) setTimeout(() => loadOrders(false), 8000); // the list is rebuilt in the background; pick up the new one
            else schedulePricingPoll(res); // the server prices the orders that have no rate yet; keep reading until they are done
            $('#lsOrdersNote').textContent = (res.stale ? 'Showing the last list, updating... · ' : '') + (res.message ? res.message + ' · ' : '') + orders.length + ' orders' + (res.merged ? ' (' + res.merged + ' duplicate copies merged)' : '') + ' · updated ' + new Date(res.at || Date.now()).toLocaleTimeString();
        }
        ['input', 'change'].forEach((ev) => ['#lsSearch', '#lsChannel', '#lsNeedsSize', '#lsHideBought', '#lsAge', '#lsFrom', '#lsTo'].forEach((s) => $(s).addEventListener(ev, applyOrderFilters)));
        $('#lsRefresh').addEventListener('click', () => loadOrders(true));

        /* ---------- Temu addresses (Temu hides them; the server asks Temu) ---------- */
        const isTemu = (o) => /^temu\d?$/.test(String(o.channel_type || ''));
        function updateTemuBtn() {
            const n = orders.filter((o) => isTemu(o) && o.no_address).length;
            const b = $('#lsTemuAddr');
            b.style.display = n ? '' : 'none';
            b.textContent = 'Fetch Temu addresses (' + n + ')';
        }
        let temuBusy = false;
        $('#lsTemuAddr').addEventListener('click', async () => {
            if (temuBusy) return;
            temuBusy = true;
            const b = $('#lsTemuAddr'); b.disabled = true;
            let found = 0, tried = 0, guard = 0, left = 1;
            try {
                while (left > 0 && guard++ < 30) {
                    b.textContent = 'Asking Temu... ' + tried + ' done';
                    const res = await api(window.LS.urls.temuAddresses, { method: 'POST', body: '{}' });
                    if (!res.ok) { toast(res.message || 'Temu did not answer.', 'err'); break; }
                    found += res.found; tried += res.tried; left = res.left;
                    if (res.tried === 0) break;
                }
                toast('Temu gave an address for ' + found + ' of ' + tried + ' orders.' + (found < tried ? ' The rest have none at Temu yet; type the address in the order window.' : ''), found ? 'ok' : 'err');
            } finally {
                b.disabled = false; temuBusy = false;
                await loadOrders(true);
            }
        });

        /* ---------- fetch the best rate for every order ---------- */
        let fetchingRates = false, stopFetching = false;
        // The weight slab rule that applies to an order decides which APIs are asked. No matching slab = every connected API.
        function ruleFor(o) {
            const lb = (Number(o.weight_oz) || 0) / 16;
            return ((window.LS.fetchRules || {}).slabs || []).find((s) => lb >= Number(s.min_lb) && (s.max_lb === null || s.max_lb === undefined || lb <= Number(s.max_lb))) || null;
        }
        function providersFor(o) {
            const all = (window.LS.providers || []).filter((p) => p.configured);
            const rule = ruleFor(o);
            if (!rule) return all;
            const picked = all.filter((p) => rule.providers.includes(p.key));
            return picked.length ? picked : all;
        }
        function openFetchRules() {
            const provs = window.LS.providers || [];
            const slabs = JSON.parse(JSON.stringify(((window.LS.fetchRules || {}).slabs) || []));
            const rowHtml = (s, i) => '<tr data-i="' + i + '"><td><input class="ls-input" data-f="min" type="number" step="0.01" min="0" value="' + (s.min_lb ?? '') + '"></td>' +
                '<td><input class="ls-input" data-f="max" type="number" step="0.01" min="0" value="' + (s.max_lb ?? '') + '" placeholder="and up"></td>' +
                '<td>' + provs.map((p) => '<label' + (p.configured ? '' : ' style="opacity:.45" title="Not connected"') + '><input type="checkbox" data-p="' + esc(p.key) + '"' + ((s.providers || []).includes(p.key) ? ' checked' : '') + '> ' + esc(p.label) + '</label>').join('') + '</td>' +
                '<td><button type="button" class="ls-btn ghost" data-del="1" title="Remove this slab" style="padding:4px 9px">&#10005;</button></td></tr>';
            const draw = () => {
                $('#lsModal').classList.add('wide');
                const meta = (window.LS.fetchRules || {}).updated_at ? 'Last saved by ' + esc(window.LS.fetchRules.updated_by || '?') + ' on ' + esc(window.LS.fetchRules.updated_at) : 'No rules saved yet: every connected API is asked for every order.';
                $('#lsModal').innerHTML = '<h4>Fetch rules</h4><div class="ls-sub">Pick the carriers to ask for each weight slab (declared weight, in lb). Fewer carriers means a faster automatic fetch. An order that matches no slab is priced by every connected API. The Rates window always shows every carrier.</div>' +
                    '<table class="ls-rules"><thead><tr><th>From lb</th><th>To lb</th><th>Ask these carriers</th><th></th></tr></thead><tbody>' + (slabs.length ? slabs.map(rowHtml).join('') : '<tr><td colspan="4" class="ls-sub">No slabs yet. Click "Add slab".</td></tr>') + '</tbody></table>' +
                    '<div class="ls-sub" style="margin-bottom:10px">From is included, To is included. If slabs overlap, the first one (lowest From) wins. ' + meta + '</div>' +
                    '<div style="display:flex;gap:8px;justify-content:space-between;margin-top:6px"><button class="ls-btn ghost" id="frAdd">+ Add slab</button><div style="display:flex;gap:8px"><button class="ls-btn ghost" id="frNo">Cancel</button><button class="ls-btn pri" id="frSave">Save rules</button></div></div>';
                $('#lsModalWrap').classList.add('open');
                $('#frNo').onclick = () => { closeModal(); $('#lsModal').classList.remove('wide'); };
                $('#frAdd').onclick = () => { read(); const last = slabs[slabs.length - 1]; slabs.push({ min_lb: last && last.max_lb != null ? last.max_lb : (last ? Number(last.min_lb) + 1 : 0), max_lb: null, providers: provs.filter((p) => p.configured).map((p) => p.key) }); draw(); };
                $$('#lsModal [data-del]').forEach((b) => { b.onclick = () => { read(); slabs.splice(Number(b.closest('tr').dataset.i), 1); draw(); }; });
                $('#frSave').onclick = save;
            };
            const read = () => {
                $$('#lsModal tbody tr[data-i]').forEach((tr) => {
                    const s = slabs[Number(tr.dataset.i)]; if (!s) return;
                    s.min_lb = tr.querySelector('[data-f=min]').value === '' ? 0 : Number(tr.querySelector('[data-f=min]').value);
                    s.max_lb = tr.querySelector('[data-f=max]').value === '' ? null : Number(tr.querySelector('[data-f=max]').value);
                    s.providers = $$('[data-p]', tr).filter((x) => x.checked).map((x) => x.dataset.p);
                });
            };
            const save = async () => {
                read();
                const bad = slabs.findIndex((s) => !s.providers.length || (s.max_lb !== null && s.max_lb <= s.min_lb));
                if (bad >= 0) { toast('Slab ' + (bad + 1) + ': pick at least one carrier, and make "To" larger than "From".', 'err'); return; }
                const btn = $('#frSave'); btn.disabled = true; btn.textContent = 'Saving...';
                const res = await api(window.LS.urls_rules, { method: 'POST', body: JSON.stringify({ slabs }) });
                if (!res.ok) { btn.disabled = false; btn.textContent = 'Save rules'; toast(res.message || 'Could not save the rules', 'err'); return; }
                window.LS.fetchRules = { slabs: res.slabs, updated_by: res.updated_by, updated_at: res.updated_at };
                closeModal(); $('#lsModal').classList.remove('wide');
                toast(res.message + ' The server is re-pricing the orders with them...', 'ok');
                loadOrders(false, true);
            };
            draw();
        }
        // A request that never answers must not freeze the whole run.
        async function apiLimited(url, opts, ms, parent) {
            const ctl = new AbortController();
            const timer = setTimeout(() => ctl.abort(), ms);
            const onParent = () => ctl.abort();
            if (parent) { if (parent.aborted) ctl.abort(); else parent.addEventListener('abort', onParent); }
            try { return await api(url, Object.assign({}, opts, { signal: ctl.signal })); }
            catch (e) { return { ok: false, message: e && e.name === 'AbortError' ? 'Timed out after ' + Math.round(ms / 1000) + 's' : String((e && e.message) || e) }; }
            finally { clearTimeout(timer); if (parent) parent.removeEventListener('abort', onParent); }
        }
        // The server can only answer a few price requests at a time. Every request of every order goes through these slots,
        // so a long list can never flood it (which is what made the run crawl or look frozen).
        const QSLOTS = 5; let qBusy = 0; const qWait = [];
        async function qAcquire() { if (qBusy < QSLOTS) { qBusy++; return; } await new Promise((r) => qWait.push(r)); }
        function qRelease() { const n = qWait.shift(); if (n) n(); else qBusy--; }
        const QUOTE_MS = 30000;
        async function quoteCall(body, parent) {
            await qAcquire();
            try {
                if (parent && parent.aborted) return { ok: false, message: 'Timed out (stopped)' };
                let r = await apiLimited(window.LS.urls.quote, { method: 'POST', body }, QUOTE_MS, parent);
                if (r._status === 429) { await sleep(3000); r = await apiLimited(window.LS.urls.quote, { method: 'POST', body }, QUOTE_MS, parent); }
                return r;
            } finally { qRelease(); }
        }
        // A carrier API that keeps timing out or failing is left out for 5 minutes so it cannot slow down every order.
        const provHealth = {};
        const provSkipped = (k) => !!provHealth[k] && provHealth[k].until > Date.now();
        function provNote(k, ok) {
            const h = provHealth[k] || (provHealth[k] = { fails: 0, until: 0 });
            if (ok) { h.fails = 0; return; }
            if (++h.fails >= 4) { h.until = Date.now() + 5 * 60000; h.fails = 0; }
        }
        const waiting = {}; // order number -> carriers still to answer (shown on the button)
        function showWaiting() {
            const btn = $('#lsFetchRates'); if (!btn) return;
            const lines = Object.keys(waiting).slice(0, 6).map((k) => '#' + k + ': ' + [...waiting[k]].join(', '));
            const skipped = Object.keys(provHealth).filter(provSkipped).map((k) => PROV[k] || k);
            btn.title = (lines.length ? 'Waiting for ' + lines.join(' | ') : 'Get the cheapest rate for every listed order, or only the ticked orders when some are ticked') + (skipped.length ? ' | Skipped for now (kept failing): ' + skipped.join(', ') : '');
        }
        async function fetchBestRate(o) {
            const row = ordersTable.getRow(o.order_id);
            const set = (u) => { Object.assign(o, u); if (row) row.update(u); };
            if (!(o.weight_oz > 0)) { set({ best: null, best_err: 'No declared weight: add it in Shipping Master' }); return; }
            if (!o.zip) { set({ best: null, best_err: 'No destination ZIP' }); return; }
            let providers = providersFor(o);
            const live = providers.filter((p) => !provSkipped(p.key));
            if (live.length) providers = live;
            const payload = {
                to: { name: o.name, company: o.company, street1: o.street1, street2: o.street2, city: o.city, state: o.state, zip: o.zip, country: o.country, phone: o.phone, email: o.email, residential: o.residential },
                from: {}, weight_oz: o.weight_oz, length: o.length, width: o.width, height: o.height,
                allocation_id: o.allocation_id, order_id: o.order_id, order_number: o.number, fresh: false,
            };
            const sid = 'f' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
            let top = null, err = '';
            // Show the best rate as soon as the first carrier answers, then improve it with each later answer.
            const apply = () => {
                const best = top && top.rates && top.rates[0];
                if (best) set({ best: { amount: best.amount, label: best.carrier_name + ' ' + best.service, at: Math.floor(Date.now() / 1000) }, best_err: '' });
            };
            const key = String(o.number);
            waiting[key] = new Set(providers.map((p) => PROV[p.key] || p.key));
            const ask = async (p) => {
                const body = JSON.stringify(Object.assign({}, payload, { provider: p.key, session: sid }));
                const r = await quoteCall(body, null);
                waiting[key].delete(PROV[p.key] || p.key); showWaiting();
                const prow = (r.providers || []).find((x) => x.key === p.key);
                provNote(p.key, !!r.ok && (!prow || prow.ok));
                if (r.ok) { if (!top || (r.done || 0) >= (top.done || 0)) { top = r; apply(); } }
                else err = err || r.message || '';
                return r;
            };
            showWaiting();
            try { await Promise.all(providers.map(ask)); } finally { delete waiting[key]; showWaiting(); }
            if (top && top.rates && top.rates[0]) { apply(); return; }
            // A rate that was found before stays on screen even when today's re-check fails.
            if (o.best) { set({ err_tries: (o.err_tries || 0) + 1, recheck_at: Date.now() }); return; }
            set({ best: null, best_err: err || 'No carrier returned a rate', err_tries: (o.err_tries || 0) + 1 });
        }
        // auto = runs by itself after the list loads and only prices orders that have no rate yet; the button re-prices everything.
        // Clicking the button while a run is going stops it at once (a slow answer can no longer keep it stuck on "Stopping...").
        let fetchRun = 0, lastProgress = Date.now();
        // Safety net: when a run has made no progress for 2.5 minutes it is dropped and started again with what is still unpriced.
        const selectedOrders = () => orders.filter((o) => o.sel && !o.label_bought);
        function refreshFetchLabel() {
            const n = selectedOrders().length;
            const bb = $('#lsBulkBuy'); if (bb) bb.textContent = n ? 'Buy ' + n + ' labels' : 'Buy labels in bulk';
        }
        async function fetchAllRates(auto) {
            const btn = $('#lsFetchRates');
            if (fetchingRates) {
                if (auto !== true) { fetchRun++; fetchingRates = false; refreshFetchLabel(); toast('Stopped.'); }
                return;
            }
            if (!(window.LS.providers || []).some((p) => p.configured)) { if (auto !== true) toast('No shipping API is connected.', 'err'); return; }
            const ticked = auto === true ? [] : selectedOrders();
            // The automatic run prices every order that has no rate yet, and tries an order whose last attempt timed out or failed up to 3 times in all.
            // A saved rate older than 12 hours is quietly checked again (the old one stays on screen meanwhile).
            const stale = (r) => !!r.best && !!r.best.at && (Date.now() / 1000 - r.best.at) > 43200 && (r.err_tries || 0) < 3 && Date.now() - (r.recheck_at || 0) > 1800000;
            const needsRate = (r) => stale(r) || (!r.best && (!r.best_err || ((r.err_tries || 0) < 3 && /timed out|did not answer|HTTP|failed|refused|No carrier/i.test(r.best_err))));
            const todo = ticked.length ? ticked : ordersTable.getData('active').filter((r) => !r.label_bought && (auto !== true || needsRate(r)));
            if (!todo.length) { if (auto !== true) toast('No orders in the list to price.', 'err'); return; }
            const run = ++fetchRun;
            fetchingRates = true;
            let done = 0, found = 0, next = 0, firstErr = '';
            const tick = () => { lastProgress = Date.now(); btn.textContent = 'Getting best rates ' + done + '/' + todo.length + '...'; };
            tick();
            const worker = async () => {
                while (run === fetchRun && next < todo.length) {
                    const o = orders.find((x) => x.order_id === todo[next++].order_id);
                    if (!o) { done++; continue; }
                    try { await fetchBestRate(o); } catch (e) { o.best_err = String((e && e.message) || e); }
                    if (run !== fetchRun) return;
                    if (o.best) found++; else if (!firstErr && o.best_err) firstErr = o.best_err;
                    done++; tick();
                }
            };
            await Promise.all([worker(), worker()]);
            if (run !== fetchRun) return; // stopped by the button; it already reset itself
            fetchingRates = false;
            refreshFetchLabel();
            if (auto === true && found === done) { return; }
            toast('Done. ' + found + ' of ' + done + ' orders priced.' + (found < done ? ' Orders showing "no rate" have the reason on hover' + (firstErr ? ' (first one: ' + firstErr + ')' : '') + '.' : ''), found ? '' : 'err');
        }
        $('#lsFetchRules').addEventListener('click', openFetchRules);

        /* ---------- purchased ---------- */
        function buildBought() {
            boughtTable = new Tabulator('#lsBoughtTable', {
                data: [], layout: 'fitColumns', height: '62vh', placeholder: 'No labels bought here yet.', pagination: true, paginationSize: 50,
                index: 'id', selectableRows: true, selectableRowsRangeMode: 'click',
                rowFormatter: (row) => { const r = row.getData(); row.getElement().style.background = (r.status === 'purchased' && !r.downloaded_at) ? '#f5f3ff' : ''; },
                rowHeader: { formatter: 'rowSelection', titleFormatter: 'rowSelection', headerSort: false, resizable: false, frozen: true, headerHozAlign: 'center', hozAlign: 'center', width: 40 },
                columns: [
                    { title: 'Download', field: 'downloaded_at', width: 130, formatter: (c) => { const r = c.getData(); if (r.status !== 'purchased') return ''; return r.downloaded_at ? '<span class="ls-pill green" title="Downloaded ' + esc(r.downloaded_at) + (r.downloaded_count > 1 ? ' (' + r.downloaded_count + ' times)' : '') + '">downloaded</span><div class="ls-sub">' + esc(r.downloaded_at) + '</div>' : '<span class="ls-pill amber">NEW</span>'; } },
                    { title: 'When', field: 'created_at', width: 140 },
                    { title: 'Order', field: 'order_number', minWidth: 120, formatter: (c) => '<span class="ls-strong">' + esc(c.getValue() || '-') + '</span>' },
                    { title: 'SKU', field: 'skus', minWidth: 130, formatter: (c) => c.getValue() ? '<span class="ls-strong" title="' + esc(c.getValue()) + '">' + esc(c.getValue()) + '</span>' : '<span class="ls-sub">-</span>' },
                    { title: 'Carrier / service', field: 'service', minWidth: 220, formatter: (c) => { const r = c.getData(); const cr = CARRIER[r.carrier] || CARRIER.other; return '<span class="ls-pill" style="background:' + cr[1] + '1a;color:' + cr[1] + '">' + esc(cr[0]) + '</span>&nbsp;' + esc(r.service || ''); } },
                    { title: 'Via', field: 'provider', width: 110, formatter: (c) => esc(PROV[c.getValue()] || c.getValue()) },
                    { title: 'Paid', field: 'amount', width: 90, formatter: (c) => '<span class="ls-strong">' + money(c.getValue()) + '</span>' },
                    { title: 'Saved', field: 'cheapest_amount', width: 100, formatter: (c) => { const r = c.getData(); if (r.status !== 'purchased') return ''; const over = (r.amount || 0) - (r.cheapest_amount || 0); return over > 0.004 ? '<span class="ls-pill amber">+' + money(over) + ' vs best</span>' : '<span class="ls-pill green">cheapest</span>'; } },
                    { title: 'Tracking', field: 'tracking_number', minWidth: 170, formatter: (c) => esc(c.getValue() || '-') },
                    { title: 'Ship to', field: 'to_name', minWidth: 140, formatter: (c) => esc(c.getValue() || '') + ' <span class="ls-sub">' + esc(c.getData().to_zip || '') + '</span>' },
                    { title: 'Status', field: 'status', width: 100, formatter: (c) => c.getValue() === 'purchased' ? '<span class="ls-pill green">bought</span>' : '<span class="ls-pill red" title="' + esc(c.getData().error || '') + '">failed</span>' },
                    { title: 'Shopify', field: 'shopify_status', width: 120, headerSort: false, formatter: (c) => {
                        const r = c.getData(); if (r.status !== 'purchased') return '';
                        const t = esc(r.shopify_note || '');
                        if (r.shopify_status === 'fulfilled') return '<span class="ls-pill green" title="' + t + '">fulfilled</span>';
                        if (r.shopify_status === 'none') return '<span class="ls-pill" title="' + t + '">no Shopify order</span>';
                        return '<button type="button" class="ls-btn ghost ls-shp" style="padding:4px 9px" title="' + (t ? t + ' - ' : '') + 'Click to send the tracking to Shopify">' + (r.shopify_status === 'failed' ? 'Retry' : 'Send') + '</button>';
                      },
                      cellClick: async (e, c) => {
                          const b = e.target.closest('.ls-shp'); if (!b) return;
                          b.disabled = true; b.textContent = '...';
                          const res = await api(window.LS.urls.purchasesBase + '/' + c.getData().id + '/shopify', { method: 'POST' });
                          toast(res.message || 'Done.', res.ok ? 'ok' : 'err');
                          if (res.purchase) c.getRow().update(res.purchase);
                      } },
                    { title: '', field: 'label_href', width: 90, headerSort: false, formatter: (c) => c.getValue() ? '<a class="ls-btn ghost" style="padding:5px 10px" target="_blank" href="' + esc(c.getValue()) + '">Label</a>' : (c.getData().status !== 'purchased' ? '<button type="button" class="ls-btn ghost ls-rm1" style="padding:5px 10px" title="Remove this failed attempt">Remove</button>' : ''),
                      cellClick: (e, c) => { if (e.target.closest('.ls-rm1')) removeFailed([c.getData().id]); } },
                ],
            });
            boughtTable.on('rowSelectionChanged', () => updateSelNote());
        }
        async function loadBought() {
            const res = await api(window.LS.urls.purchases, { method: 'GET' });
            const rows = res.data || [];
            await boughtTable.setData(rows);
            $('#lsBoughtCount').textContent = rows.filter((r) => r.status === 'purchased').length;
            applyBoughtFilters();
        }
        function applyBoughtFilters() {
            const q = $('#lsBoughtSearch').value.trim().toLowerCase();
            const range = $('#lsBoughtRange').value;
            const state = $('#lsBoughtState').value;
            const d = new Date();
            const ymd = (x) => x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0');
            let from = '';
            if (range === 'today') from = ymd(d);
            else if (range !== 'all') { d.setDate(d.getDate() - (parseInt(range, 10) - 1)); from = ymd(d); }
            boughtTable.setFilter((r) => {
                if (from && String(r.created_at || '').slice(0, 10) < from) return false;
                if (state === 'new' && !(r.status === 'purchased' && !r.downloaded_at)) return false;
                if (state === 'done' && !(r.status === 'purchased' && r.downloaded_at)) return false;
                return !q || [r.order_number, r.skus, r.tracking_number, r.carrier, r.service, r.to_name].join(' ').toLowerCase().includes(q);
            });
            const n = boughtTable.getData('active').filter((r) => r.status === 'purchased' && r.has_label).length;
            $('#lsBoughtNote').textContent = n + ' label' + (n === 1 ? '' : 's') + ' listed';
            const listed = boughtTable.getData('active').filter((r) => r.status === 'purchased' && r.has_label);
            const nNew = listed.filter((r) => !r.downloaded_at).length;
            $('#lsDownloadAll').disabled = n === 0;
            $('#lsDownloadNew').disabled = nNew === 0;
            $('#lsDownloadNew').textContent = 'Download new labels (' + nNew + ')';
            $('#lsMarkAllDone').disabled = nNew === 0;
            updateSelNote();
            const failed = boughtTable.getData('active').filter((r) => r.status !== 'purchased').length;
            const rb = $('#lsRemoveFailed');
            rb.style.display = failed ? '' : 'none';
            rb.textContent = 'Remove failed (' + failed + ')';
        }
        async function removeFailed(ids) {
            const list = ids || boughtTable.getData('active').filter((r) => r.status !== 'purchased').map((r) => r.id);
            if (!list.length) return;
            if (!ids && !confirm('Remove ' + list.length + ' failed attempt' + (list.length === 1 ? '' : 's') + ' from this list? Bought labels are not touched.')) return;
            const res = await api(window.LS.urls.removeFailed, { method: 'POST', body: JSON.stringify({ ids: list }) });
            if (res.ok) { toast('Removed ' + res.removed + ' failed attempt' + (res.removed === 1 ? '' : 's') + '.', 'ok'); await loadBought(); }
            else toast(res.message || 'Could not remove.', 'err');
        }
        $('#lsRemoveFailed').addEventListener('click', () => removeFailed(null));
        $('#lsBoughtSearch').addEventListener('input', applyBoughtFilters);
        $('#lsBoughtRange').addEventListener('change', applyBoughtFilters);
        // One ZIP: onlyNew = leave out labels that were downloaded before. The server marks what it packed as downloaded.
        function downloadZip(ids, onlyNew) {
            if (!ids.length) { toast('No labels to download.', 'err'); return; }
            $('#lsDlIds').value = ids.join(',');
            $('#lsDlOnlyNew').value = onlyNew ? '1' : '0';
            $('#lsDlForm').submit();
            $('#lsDlOnlyNew').value = '0';
            toast('Preparing ' + ids.length + ' label' + (ids.length === 1 ? '' : 's') + ' as one ZIP...', 'ok');
            // the page learns which labels are now "downloaded" by reading the list again
            [3500, 9000].forEach((ms) => setTimeout(() => { loadBought(); }, ms));
        }
        const listedLabels = () => boughtTable.getData('active').filter((r) => r.status === 'purchased' && r.has_label);
        const tickedLabels = () => boughtTable.getSelectedData().filter((r) => r.status === 'purchased' && boughtTable.getData('active').some((a) => a.id === r.id));
        function updateSelNote() {
            const n = boughtTable.getSelectedData().length;
            $('#lsSelNote').textContent = n ? n + ' ticked' : 'Tick labels to download or mark them';
            ['#lsDownloadSel', '#lsMarkDone', '#lsMarkNew'].forEach((s) => { $(s).disabled = n === 0; });
        }
        async function markLabels(ids, state) {
            if (!ids.length) { toast('Nothing to mark.', 'err'); return; }
            const res = await api(window.LS.urls.markDownloaded, { method: 'POST', body: JSON.stringify({ ids, state }) });
            toast(res.message || (res.ok ? 'Done.' : 'Could not update.'), res.ok ? 'ok' : 'err');
            if (res.ok) { boughtTable.deselectRow(); await loadBought(); }
        }
        $('#lsDownloadNew').addEventListener('click', () => downloadZip(listedLabels().filter((r) => !r.downloaded_at).map((r) => r.id), true));
        $('#lsDownloadAll').addEventListener('click', () => {
            const ids = listedLabels().map((r) => r.id);
            if (ids.length && listedLabels().some((r) => r.downloaded_at) && !confirm('Download all ' + ids.length + ' listed labels, including the ones downloaded before?')) return;
            downloadZip(ids, false);
        });
        $('#lsDownloadSel').addEventListener('click', () => downloadZip(tickedLabels().filter((r) => r.has_label).map((r) => r.id), false));
        $('#lsMarkDone').addEventListener('click', () => markLabels(tickedLabels().map((r) => r.id), 'downloaded'));
        $('#lsMarkNew').addEventListener('click', () => markLabels(tickedLabels().map((r) => r.id), 'new'));
        $('#lsMarkAllDone').addEventListener('click', () => {
            const ids = listedLabels().filter((r) => !r.downloaded_at).map((r) => r.id);
            if (!ids.length) return;
            if (!confirm('Mark ' + ids.length + ' listed label' + (ids.length === 1 ? '' : 's') + ' as downloaded without downloading them? Nothing is deleted.')) return;
            markLabels(ids, 'downloaded');
        });
        $('#lsBoughtState').addEventListener('change', applyBoughtFilters);
        /* ---------- drawer / rate shopper ---------- */
        const drawer = $('#lsDrawer'), scrim = $('#lsScrim'), body = $('#lsDBody');
        let quoteRun = 0, pending = [], ctx = null, last = null, view = { carrier: '', sort: 'price', buyOnly: false };

        function openDrawer() { drawer.classList.add('open'); scrim.classList.add('open'); drawer.setAttribute('aria-hidden', 'false'); }
        function closeDrawer() { drawer.classList.remove('open'); scrim.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); }
        $('#lsDClose').addEventListener('click', closeDrawer); scrim.addEventListener('click', closeDrawer);
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closeModal(); closeDrawer(); } });

        function setOrderCtx(o) {
            ctx = {
                order_id: o.order_id, order_number: o.number, allocation_id: o.allocation_id, buyer_paid: o.buyer_paid, buyer_method: o.buyer_method,
                to: { name: o.name, company: o.company, street1: o.street1, street2: o.street2, city: o.city, state: o.state, zip: o.zip, country: o.country, phone: o.phone, email: o.email, residential: o.residential },
                from_zip: ctx && ctx.order_id === o.order_id ? ctx.from_zip : '', weight_oz: o.weight_oz, length: o.length, width: o.width, height: o.height,
            };
            $('#lsDTitle').textContent = 'Order ' + o.number;
            $('#lsDSub').textContent = [o.name, o.address_full || (o.city + (o.state ? ', ' + o.state : '') + ' ' + o.zip), o.channel].filter(Boolean).join(' · ');
        }
        async function openOrder(o) {
            ctx = null;
            setOrderCtx(o);
            openDrawer();
            body.innerHTML = '<div class="ls-skel"></div>'.repeat(4);
            // With the Veeqo list the order is read fresh so the delivery address is complete (marketplace / Shopify rows already hold it).
            const d = /^\d+$/.test(String(o.order_id)) && window.LS.veeqoSource ? await api(window.LS.urls.order + '/' + encodeURIComponent(o.order_id), { method: 'GET' }) : { ok: false };
            if (d.ok && d.order) {
                const full = Object.assign({}, o, d.order, { best: o.best, label_bought: o.label_bought });
                setOrderCtx(full);
                const row = ordersTable.getRow(o.order_id);
                if (row) row.update({ street1: full.street1, street2: full.street2, city: full.city, state: full.state, zip: full.zip, address_full: full.address_full, name: full.name });
            } else if (d.message) {
                toast('Could not refresh the address: ' + d.message, 'err');
            }
            startQuote(false);
        }
        function addressEditor() {
            const t = ctx.to;
            const f = (id, label, val, cls) => '<div class="ls-field ' + (cls || '') + '"><label>' + label + '</label><input class="ls-input" id="' + id + '" value="' + esc(val || '') + '"></div>';
            return '<div class="ls-parcel" style="grid-template-columns:repeat(6,1fr)">' +
                '<div style="grid-column:span 6;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#64748b">Ship to (editable)</div>' +
                f('aName', 'Name', t.name, 'w2') + f('aStreet1', 'Street', t.street1, 'w2') + f('aStreet2', 'Apt / Suite', t.street2, 'w2') +
                f('aCity', 'City', t.city, 'w2') + f('aState', 'State', t.state) + f('aZip', 'ZIP', t.zip) +
                f('aPhone', 'Phone', t.phone, 'w2') +
                '<div class="ls-field w2"><label>Address type</label><select class="ls-select" id="aRes" style="height:34px"><option value="1" ' + (t.residential ? 'selected' : '') + '>Residential</option><option value="0" ' + (!t.residential ? 'selected' : '') + '>Business</option></select></div>' +
                '</div>';
        }
        function readAddress() {
            if (!$('#aStreet1')) return;
            Object.assign(ctx.to, {
                name: $('#aName').value.trim(), street1: $('#aStreet1').value.trim(), street2: $('#aStreet2').value.trim(), city: $('#aCity').value.trim(),
                state: $('#aState').value.trim(), zip: $('#aZip').value.trim(), phone: $('#aPhone').value.trim(), residential: $('#aRes').value === '1',
            });
        }
        function openQuick(f) {
            const g = (n) => f.elements[n].value;
            const lb = parseFloat(g('lb') || 0), oz = parseFloat(g('oz') || 0);
            ctx = {
                order_id: '', order_number: '', allocation_id: 0, buyer_paid: null,
                to: { name: g('name'), street1: g('street1'), street2: '', city: g('city'), state: g('state'), zip: g('zip'), country: 'US', residential: g('residential') === '1' },
                from_zip: g('from_zip'), weight_oz: lb * 16 + oz, length: parseFloat(g('length') || 0), width: parseFloat(g('width') || 0), height: parseFloat(g('height') || 0),
            };
            $('#lsDTitle').textContent = 'Quick quote';
            $('#lsDSub').textContent = (g('city') ? g('city') + ', ' : '') + g('state') + ' ' + g('zip');
            startQuote(false);
        }
        $('#lsQuickForm').addEventListener('submit', (e) => { e.preventDefault(); openQuick(e.target); });

        function parcelEditor() {
            const lb = Math.floor((ctx.weight_oz || 0) / 16), oz = Math.round(((ctx.weight_oz || 0) - lb * 16) * 100) / 100;
            return '<div class="ls-parcel">' +
                '<div class="ls-field"><label>Weight lb</label><input class="ls-input" id="pLb" type="number" step="0.01" min="0" value="' + lb + '"></div>' +
                '<div class="ls-field"><label>Weight oz</label><input class="ls-input" id="pOz" type="number" step="0.01" min="0" value="' + oz + '"></div>' +
                '<div class="ls-field"><label>L in</label><input class="ls-input" id="pL" type="number" step="0.1" min="0" value="' + (ctx.length || '') + '"></div>' +
                '<div class="ls-field"><label>W in</label><input class="ls-input" id="pW" type="number" step="0.1" min="0" value="' + (ctx.width || '') + '"></div>' +
                '<div class="ls-field"><label>H in</label><input class="ls-input" id="pH" type="number" step="0.1" min="0" value="' + (ctx.height || '') + '"></div>' +
                '<div class="ls-field"><label>From ZIP</label><input class="ls-input" id="pFrom" value="' + esc(ctx.from_zip || window.LS.shipFromZip || '') + '" placeholder="auto"></div>' +
                '<div class="ls-field w2" style="grid-column:span 6;flex-direction:row;justify-content:space-between;align-items:center"><span class="ls-sub">Change the parcel and re-price: every API is asked again.</span><button class="ls-btn pri" id="pGo">Re-price</button></div>' +
                '</div>';
        }
        function readParcel() {
            readAddress();
            ctx.weight_oz = (parseFloat($('#pLb').value || 0) * 16) + parseFloat($('#pOz').value || 0);
            ctx.length = parseFloat($('#pL').value || 0); ctx.width = parseFloat($('#pW').value || 0); ctx.height = parseFloat($('#pH').value || 0);
            ctx.from_zip = ($('#pFrom').value || '').trim();
        }

        async function startQuote(fresh) {
            openDrawer();
            body.innerHTML = addressEditor() + parcelEditor() + '<div id="lsRates">' + '<div class="ls-skel"></div>'.repeat(5) + '</div>';
            $('#pGo').addEventListener('click', () => { readParcel(); startQuote(true); });
            // Show the parcel the rates are priced on in the orders table. If it changed, the old best rate no longer applies.
            if (ctx.order_id && typeof ordersTable !== 'undefined' && ordersTable) {
                const same = (a, b) => Math.abs((parseFloat(a) || 0) - (parseFloat(b) || 0)) < 0.005;
                const o0 = orders.find((x) => x.order_id === ctx.order_id);
                const row0 = ordersTable.getRow(ctx.order_id);
                if (o0 && !(same(o0.weight_oz, ctx.weight_oz) && same(o0.length, ctx.length) && same(o0.width, ctx.width) && same(o0.height, ctx.height))) {
                    const upd = { weight_oz: ctx.weight_oz, length: ctx.length, width: ctx.width, height: ctx.height, best: null };
                    Object.assign(o0, upd);
                    if (row0) row0.update(upd);
                }
            }
            const payload = {
                to: ctx.to, from: ctx.from_zip ? { zip: ctx.from_zip } : {}, weight_oz: ctx.weight_oz, length: ctx.length, width: ctx.width, height: ctx.height,
                allocation_id: ctx.allocation_id, order_id: ctx.order_id, order_number: ctx.order_number, fresh: !!fresh,
            };
            // Ask every connected API at the same time and show each answer as soon as it arrives.
            const run = ++quoteRun;
            const sid = 'q' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
            const active = (window.LS.providers || []).filter((p) => p.configured);
            pending = active.map((p) => p.label);
            let seen = -1, firstError = '';
            last = null; view = { carrier: '', sort: 'price', buyOnly: false };
            await Promise.all(active.map(async (p) => {
                const res = await api(window.LS.urls.quote, { method: 'POST', body: JSON.stringify(Object.assign({}, payload, { provider: p.key, session: sid })) });
                if (run !== quoteRun) return;
                pending = pending.filter((l) => l !== p.label);
                if (!res.ok) { firstError = firstError || res.message || 'Could not get rates.'; if (last) renderRates(); return; }
                if ((res.done || 0) < seen) { if (last) renderRates(); return; }
                seen = res.done || 0;
                last = res;
                if (ctx.order_id && res.rates[0]) {
                    const best = res.rates[0];
                    const row = ordersTable.getRow(ctx.order_id);
                    if (row) row.update({ best: { amount: best.amount, label: best.carrier_name + ' ' + best.service } });
                    const o = orders.find((x) => x.order_id === ctx.order_id); if (o) o.best = { amount: best.amount, label: best.carrier_name + ' ' + best.service };
                }
                renderRates();
            }));
            if (run !== quoteRun) return;
            pending = [];
            if (!last) {
                $('#lsRates').innerHTML = '<div class="ls-err">' + esc(firstError || 'No shipping API is connected.') + '</div>';
                return;
            }
            renderRates();
        }
        function visibleRates() {
            let list = last.rates.slice();
            if (view.carrier) list = list.filter((r) => r.carrier === view.carrier);
            if (view.buyOnly) list = list.filter((r) => r.can_buy);
            if (view.sort === 'speed') {
                const d = (r) => { const m = String(r.days || '').match(/\d+/); return m ? parseInt(m[0], 10) : 99; };
                list.sort((a, b) => d(a) - d(b) || a.amount - b.amount);
            }
            return list;
        }
        function renderRates() {
            const box = $('#lsRates');
            const rates = last.rates;
            if (!rates.length && pending.length) { box.innerHTML = '<div class="ls-sub" style="margin-bottom:8px">Checking ' + esc(pending.join(', ')) + '...</div>' + '<div class="ls-skel"></div>'.repeat(4) + healthStrip(); return; }
            if (!rates.length) {
                const errs = (last.providers || []).filter((p) => p.error && p.configured).map((p) => '<li><b>' + esc(p.label) + ':</b> ' + esc(p.error) + '</li>').join('');
                box.innerHTML = '<div class="ls-empty">No carrier returned a price for this parcel.</div>' + (errs ? '<div class="ls-err"><ul style="margin:0;padding-left:18px">' + errs + '</ul></div>' : '') + healthStrip();
                return;
            }
            const best = rates[0], max = rates[rates.length - 1];
            const buyable = rates.find((r) => r.can_buy);
            const carriers = {};
            rates.forEach((r) => { (carriers[r.carrier] = carriers[r.carrier] || { n: 0, min: r.amount }).n++; });
            const bp = ctx.buyer_paid;
            let html = pending.length ? '<div class="ls-warn">Still checking ' + esc(pending.join(', ')) + '. Prices so far are shown; Buy unlocks when every API has answered, so you never buy a label that is not the cheapest.</div>' : '';
            if (last.assumed_dims) html += '<div class="ls-warn">No package size on file, so 6 x 6 x 6 in was assumed. Enter the real size above and re-price for exact rates.</div>';
            const cr = CARRIER[best.carrier] || CARRIER.other;
            html += '<div class="ls-hero-rate"><div class="ls-hero-row"><div>' +
                '<span class="ls-hero-tag">' + (pending.length ? 'Lowest so far of ' : 'Lowest of ') + rates.length + ' options</span>' +
                '<div class="ls-hero-price">' + money(best.amount) + '</div>' +
                '<div class="ls-hero-svc">' + esc(best.carrier_name) + ' &middot; ' + esc(best.service) + '</div>' +
                '<div class="ls-hero-meta">via ' + esc(best.provider_name) + (best.days ? ' &middot; ' + esc(best.days) + ' days' : '') +
                ' &middot; saves ' + money(max.amount - best.amount) + ' vs the priciest' +
                (bp !== null && bp !== undefined ? ' &middot; buyer paid ' + money(bp) + ' (' + (bp - best.amount >= 0 ? 'margin +' : 'loss ') + money(Math.abs(bp - best.amount)) + ')' : '') +
                '</div>' + (!best.can_buy && buyable ? '<div class="ls-hero-meta">Purchase is not set up for this API yet. Cheapest you can buy now: ' + esc(buyable.carrier_name + ' ' + buyable.service) + ' ' + money(buyable.amount) + ' via ' + esc(buyable.provider_name) + '.</div>' : '') +
                '</div><div>' +
                (best.can_buy ? '<button class="ls-btn buy" data-buy="' + best.id + '">Buy cheapest label</button>' : (buyable ? '<button class="ls-btn buy" data-buy="' + buyable.id + '">Buy best buyable</button>' : '')) +
                '</div></div></div>';

            html += '<div class="ls-filters"><button class="ls-fchip ' + (!view.carrier ? 'active' : '') + '" data-carrier="">All <small>' + rates.length + '</small></button>' +
                Object.keys(carriers).map((k) => '<button class="ls-fchip ' + (view.carrier === k ? 'active' : '') + '" data-carrier="' + k + '">' + esc((CARRIER[k] || CARRIER.other)[0]) + ' <small>' + carriers[k].n + ' &middot; from ' + money(carriers[k].min) + '</small></button>').join('') +
                '<label class="ls-switch" style="margin-left:6px"><input type="checkbox" id="fBuy" ' + (view.buyOnly ? 'checked' : '') + '> Buyable only</label>' +
                '<span class="ls-seg"><button data-sort="price" class="' + (view.sort === 'price' ? 'active' : '') + '">Lowest price</button><button data-sort="speed" class="' + (view.sort === 'speed' ? 'active' : '') + '">Fastest</button></span></div>';

            html += visibleRates().map((r) => {
                const c = CARRIER[r.carrier] || CARRIER.other;
                return '<div class="ls-rate ' + (r.is_best ? 'best' : '') + '">' +
                    '<div class="ls-logo" style="background:' + c[1] + '">' + esc(c[0].slice(0, 5)) + '</div>' +
                    '<div><div class="ls-rate-svc">' + esc(r.service) + (r.is_best ? ' <span class="ls-pill green">Lowest</span>' : (r.carrier_best ? ' <span class="ls-pill">Best ' + esc(c[0]) + '</span>' : '')) + '</div>' +
                    '<div class="ls-rate-meta"><span>' + esc(r.carrier_name) + '</span><span>&middot; via ' + esc(r.provider_name) + '</span>' + (['usps', 'ups', 'fedex', 'gofo'].includes(r.provider) ? '<span class="ls-pill green" style="padding:1px 8px">Direct</span>' : '') + (r.days ? '<span>&middot; ' + esc(r.days) + ' days</span>' : '') + '</div>' +
                    '<div class="ls-bar"><i style="width:' + r.pct + '%"></i></div></div>' +
                    '<div class="ls-price"><b>' + money(r.amount) + '</b>' + (r.delta > 0 ? '<span>+' + money(r.delta) + '</span>' : '<span class="z">cheapest</span>') + '</div>' +
                    '<div>' + (r.can_buy && window.LS.canBuy ? '<button class="ls-btn buy" data-buy="' + r.id + '">Buy</button>' : '<span class="ls-quoteonly" title="' + esc(buyNote(r.provider)) + '">Quote only</span>') + '</div></div>';
            }).join('') || '<div class="ls-empty">Nothing matches these filters.</div>';

            html += healthStrip();
            box.innerHTML = html;
            $$('[data-carrier]', box).forEach((b) => b.addEventListener('click', () => { view.carrier = b.dataset.carrier; renderRates(); }));
            $$('[data-sort]', box).forEach((b) => b.addEventListener('click', () => { view.sort = b.dataset.sort; renderRates(); }));
            const fb = $('#fBuy', box); if (fb) fb.addEventListener('change', () => { view.buyOnly = fb.checked; renderRates(); });
            $$('[data-buy]', box).forEach((b) => b.addEventListener('click', () => confirmBuy(b.dataset.buy)));
        }
        function buyNote(key) {
            const p = (last.providers || []).find((x) => x.key === key);
            return (p && p.buy_note) || 'Label purchase is not set up for this API yet. Buy the same carrier through another connected app.';
        }
        function healthStrip() {
            const lp = (last && last.providers) || [];
            const notes = lp.filter((p) => p.configured && !p.can_buy && p.buy_note).map((p) => '<div class="ls-warn" style="margin-top:8px"><b>' + esc(p.label) + ' cannot buy yet:</b> ' + esc(p.buy_note) + '</div>').join('');
            const waiting = pending.map((l) => '<span class="ls-h"><i class="ls-dot" style="background:#f59e0b"></i>' + esc(l) + ' <span style="opacity:.6;font-weight:600">checking...</span></span>').join('');
            return '<div class="ls-health">' + waiting + lp.map((p) => {
                const state = !p.configured ? '#94a3b8' : (p.ok ? '#10b981' : '#ef4444');
                const label = !p.configured ? 'not connected' : (p.ok ? p.count + ' rates · ' + p.ms + 'ms' : 'failed');
                return '<span class="ls-h" title="' + esc(p.error || '') + '"><i class="ls-dot" style="background:' + state + '"></i>' + esc(p.label) + ' <span style="opacity:.6;font-weight:600">' + esc(label) + '</span></span>';
            }).join('') + '</div>' + notes + lp.filter((p) => p.configured && !p.ok).map((p) => '<div class="ls-sub" style="margin-top:6px"><b>' + esc(p.label) + ':</b> ' + esc(p.error) + '</div>').join('');
        }

        /* ---------- buy ---------- */
        function closeModal() {
            if (bulkBuying) { toast('Labels are being bought. Wait until it finishes.', 'err'); return; }
            bulkRun++; if (bulkCtl) bulkCtl.abort();
            $('#lsModalWrap').classList.remove('open'); $('#lsModal').classList.remove('wide'); $('#lsModal').classList.remove('xwide');
        }
        function confirmBuy(rateId, dup) {
            if (pending.length) { toast('Still checking ' + pending.join(', ') + '. Wait a moment so you buy the cheapest.', 'err'); return; }
            const r = last.rates.find((x) => x.id === rateId); if (!r) return;
            const best = last.rates.find((x) => x.can_buy);
            const over = best ? r.amount - best.amount : 0;
            $('#lsModal').innerHTML = '<h4>' + (dup ? 'Buy another label?' : 'Buy this label?') + '</h4><div class="ls-sub">' + (ctx.order_number ? 'Order ' + esc(ctx.order_number) + ' &middot; ' : '') + esc(ctx.to.name || '') + ' &middot; ' + esc(ctx.to.zip) + '</div>' +
                (dup ? '<div class="ls-warn" style="margin-top:10px">A label was already bought for this order.</div>' : '') +
                '<div class="ls-sum"><div><span>Carrier</span><b>' + esc(r.carrier_name) + '</b></div><div><span>Service</span><b>' + esc(r.service) + '</b></div><div><span>Bought via</span><b>' + esc(r.provider_name) + '</b></div><div><span>Weight</span><b>' + esc(wt(ctx.weight_oz)) + '</b></div><div><span>Price</span><b style="font-size:17px">' + money(r.amount) + '</b></div></div>' +
                (over > 0.004 ? '<div class="ls-warn">This is ' + money(over) + ' more than the cheapest buyable option (' + esc(best.carrier_name + ' ' + best.service) + ' ' + money(best.amount) + ').</div>' : '') +
                '<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:6px"><button class="ls-btn ghost" id="mNo">Cancel</button><button class="ls-btn buy" id="mYes" style="padding:9px 18px">Confirm &amp; buy ' + money(r.amount) + '</button></div>';
            $('#lsModalWrap').classList.add('open');
            $('#mNo').onclick = closeModal;
            $('#mYes').onclick = async () => {
                const yes = $('#mYes'); yes.disabled = true; yes.textContent = 'Buying...';
                const res = await api(window.LS.urls.purchase, { method: 'POST', body: JSON.stringify({ quote_id: last.quote_id, rate_id: rateId, confirm_duplicate: !!dup }) });
                closeModal();
                if (res.duplicate) { toast(res.message, 'err'); const row = ordersTable.getRow(ctx.order_id); if (row) row.update({ label_bought: 'yes' }); applyOrderFilters(); closeDrawer(); loadBought(); return; }
                if (!res.ok) { toast(res.message || 'Purchase failed', 'err'); return; }
                toast(res.message + (res.purchase?.tracking_number ? ' · ' + res.purchase.tracking_number : ''), 'ok');
                if (ctx.order_id) { const row = ordersTable.getRow(ctx.order_id); if (row) row.update({ label_bought: res.purchase?.tracking_number || 'yes' }); const o = orders.find((x) => x.order_id === ctx.order_id); if (o) o.label_bought = 'yes'; applyOrderFilters(); }
                if (res.purchase?.label_href) window.open(res.purchase.label_href, '_blank');
                closeDrawer(); loadBought();
            };
        }
        $('#lsModalWrap').addEventListener('click', (e) => { if (e.target.id === 'lsModalWrap') closeModal(); });

        /* ---------- bulk buy ---------- */
        // Tick orders, press "Buy N labels": every order is priced by every connected API, the best (cheapest buyable) carrier is
        // pre-selected for each, and the carrier can be changed per order or for all orders at once before anything is bought.
        let bulkRun = 0, bulkCtl = null, bulkBuying = false;
        const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
        const rateSig = (r) => r.provider + '|' + r.carrier + '|' + String(r.service || '').toLowerCase().replace(/[^a-z0-9]/g, '');

        // Full price list of one order from every connected API (not limited by the Fetch Rules).
        async function bulkQuote(o, signal) {
            if (!(o.weight_oz > 0)) return { error: 'No declared weight: add it in Shipping Master' };
            if (!o.zip) return { error: 'No destination ZIP' };
            const payload = {
                to: { name: o.name, company: o.company, street1: o.street1, street2: o.street2, city: o.city, state: o.state, zip: o.zip, country: o.country, phone: o.phone, email: o.email, residential: o.residential },
                from: {}, weight_oz: o.weight_oz, length: o.length, width: o.width, height: o.height,
                allocation_id: o.allocation_id, order_id: o.order_id, order_number: o.number, fresh: false,
            };
            const sid = 'k' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
            const providers = (window.LS.providers || []).filter((p) => p.configured);
            let top = null, err = '';
            await Promise.all(providers.map(async (p) => {
                const body = JSON.stringify(Object.assign({}, payload, { provider: p.key, session: sid }));
                const r = await quoteCall(body, signal);
                if (r.ok) { if (!top || (r.done || 0) >= (top.done || 0)) top = r; } else err = err || r.message || '';
            }));
            if (!top || !top.rates || !top.rates.length) return { error: err || 'No carrier returned a rate' };
            const row = ordersTable.getRow(o.order_id);
            const b = top.rates[0];
            o.best = { amount: b.amount, label: b.carrier_name + ' ' + b.service };
            if (row) row.update({ best: o.best, best_err: '' });
            return { quote_id: top.quote_id, rates: top.rates, assumed: !!top.assumed_dims };
        }

        async function openBulk() {
            if (bulkBuying) return;
            const sel = selectedOrders();
            if (!sel.length) { toast('Tick the orders you want to buy labels for first.', 'err'); return; }
            if (!window.LS.canBuy) { toast('Label purchase is not set up yet (missing keys in .env).', 'err'); return; }
            if (!(window.LS.providers || []).some((p) => p.configured)) { toast('No shipping API is connected.', 'err'); return; }
            const run = ++bulkRun;
            bulkCtl = new AbortController();
            const signal = bulkCtl.signal;
            const rows = sel.map((o) => ({ o, include: true, quote_id: '', rates: [], buyable: [], pick: '', err: '', note: '', status: '' }));
            const modal = $('#lsModal');
            modal.classList.remove('wide'); modal.classList.add('xwide');
            modal.innerHTML = '<h4>Getting the best prices for ' + rows.length + ' orders...</h4><div class="ls-sub">Every connected carrier API is asked for each order. Nothing is bought yet.</div>' +
                '<div class="ls-bulk-bar"><i id="bkBar"></i></div><div class="ls-sub" id="bkTxt">0 / ' + rows.length + '</div>' +
                '<div style="display:flex;justify-content:flex-end;margin-top:10px"><button class="ls-btn ghost" id="bkCancel">Cancel</button></div>';
            $('#lsModalWrap').classList.add('open');
            $('#bkCancel').onclick = closeModal;
            let next = 0, done = 0;
            const worker = async () => {
                while (run === bulkRun && next < rows.length) {
                    const r = rows[next++];
                    let q;
                    try { q = await bulkQuote(r.o, signal); } catch (e) { q = { error: String((e && e.message) || e) }; }
                    if (run !== bulkRun) return;
                    if (q.error) { r.err = q.error; r.include = false; }
                    else {
                        r.quote_id = q.quote_id; r.rates = q.rates; r.assumed = q.assumed;
                        r.buyable = q.rates.filter((x) => x.can_buy).sort((a, b) => a.amount - b.amount);
                        if (r.buyable.length) r.pick = r.buyable[0].id;
                        else { r.err = 'Quote only: no carrier here can be bought through your connected APIs'; r.include = false; }
                    }
                    done++;
                    const bar = $('#bkBar'); if (bar) bar.style.width = Math.round(done / rows.length * 100) + '%';
                    const txt = $('#bkTxt'); if (txt) txt.textContent = done + ' / ' + rows.length;
                }
            };
            await Promise.all([worker(), worker(), worker()]);
            if (run !== bulkRun) return; // cancelled
            renderBulk(rows);
        }

        function renderBulk(rows) {
            const modal = $('#lsModal');
            const carriers = {};
            rows.forEach((r) => r.buyable.forEach((x) => { carriers[x.carrier] = x.carrier_name; }));
            const pickOf = (r) => r.buyable.find((x) => x.id === r.pick) || null;
            modal.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap"><div><h4>Buy labels in bulk</h4>' +
                '<div class="ls-sub">The cheapest buyable carrier is selected for every order. Change it per order, or pick one carrier for all.</div></div>' +
                '<div style="display:flex;gap:8px;align-items:center"><label class="ls-sub" for="bkAll">Carrier for all</label>' +
                '<select class="ls-select" id="bkAll"><option value="">Cheapest of all carriers</option>' +
                Object.keys(carriers).map((k) => '<option value="' + esc(k) + '">' + esc(carriers[k]) + ' (cheapest ' + esc(carriers[k]) + ' service)</option>').join('') + '</select></div></div>' +
                '<table class="ls-rules ls-bulk"><thead><tr><th><input type="checkbox" id="bkSelAll" checked title="Include / exclude every order"></th><th>Order</th><th>Ship to</th><th>Parcel</th><th>Carrier &amp; service (change here)</th><th style="text-align:right">Price</th><th>Buyer paid</th><th>Status</th></tr></thead><tbody id="bkBody"></tbody></table>' +
                '<div id="bkWarn"></div>' +
                '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:10px;flex-wrap:wrap"><div class="ls-strong" id="bkSum"></div>' +
                '<div style="display:flex;gap:8px"><button class="ls-btn ghost" id="bkClose">Close</button><button class="ls-btn buy" id="bkBuy" style="padding:10px 20px"></button></div></div>';

            const draw = () => {
                $('#bkBody').innerHTML = rows.map((r, i) => {
                    const o = r.o, p = pickOf(r);
                    const lowest = r.buyable[0];
                    const cls = r.status === 'bought' ? 'ok' : (r.status === 'failed' || r.status === 'dup' ? 'bad' : (!r.include ? 'off' : ''));
                    const locked = r.status === 'buying' || r.status === 'bought' || bulkBuying;
                    const opts = r.buyable.map((x, k) => '<option value="' + esc(x.id) + '"' + (x.id === r.pick ? ' selected' : '') + '>' + (k === 0 ? '★ ' : '') + esc(x.carrier_name + ' · ' + x.service) + ' — ' + money(x.amount) + (x.days ? ' · ' + esc(x.days) + 'd' : '') + ' (' + esc(x.provider_name) + ')</option>').join('');
                    const more = p && lowest && p.amount - lowest.amount > 0.004 ? '<div class="ls-sub" style="color:#b45309">+' + money(p.amount - lowest.amount) + ' vs lowest</div>' : '';
                    const bp = o.buyer_paid;
                    const margin = p && bp !== null && bp !== undefined ? bp - p.amount : null;
                    let st = '';
                    if (r.status === 'bought') {
                        const sh = r.shopify ? (r.shopify.status === 'fulfilled' ? ' <span class="ls-pill green" title="' + esc(r.shopify.message) + '">Shopify fulfilled</span>'
                            : ' <span class="ls-pill ' + (r.shopify.status === 'none' ? '' : 'amber') + '" title="' + esc(r.shopify.message) + '">Shopify: ' + (r.shopify.status === 'none' ? 'no order' : 'not sent') + '</span>') : '';
                        st = '<span class="ls-pill green">bought' + (r.tracking ? ' · ' + esc(r.tracking) : '') + '</span>' + sh;
                    }
                    else if (r.status === 'buying') st = '<span class="ls-pill amber">buying...</span>';
                    else if (r.status === 'dup') st = '<span class="ls-pill red" title="' + esc(r.err) + '">already bought</span>';
                    else if (r.status === 'failed') st = '<span class="ls-pill red" title="' + esc(r.err) + '">failed: ' + esc(String(r.err).slice(0, 60)) + '</span>';
                    else if (r.err) st = '<span class="ls-pill red" title="' + esc(r.err) + '">' + esc(String(r.err).slice(0, 60)) + '</span>';
                    else if (r.note) st = '<span class="ls-pill amber">' + esc(r.note) + '</span>';
                    return '<tr class="' + cls + '" data-i="' + i + '"><td><input type="checkbox" data-inc="1"' + (r.include ? ' checked' : '') + (!r.buyable.length || locked ? ' disabled' : '') + '></td>' +
                        '<td><b>' + esc(o.number) + '</b><div class="ls-sub">' + esc(o.channel_display || o.channel || '') + '</div></td>' +
                        '<td>' + esc(o.name || '') + '<div class="ls-sub">' + esc((o.city || '') + (o.state ? ', ' + o.state : '') + ' ' + (o.zip || '')) + '</div></td>' +
                        '<td>' + esc(wt(o.weight_oz)) + '<div class="ls-sub">' + (o.length > 0 ? Math.round(o.length) + 'x' + Math.round(o.width) + 'x' + Math.round(o.height) : 'size assumed') + '</div></td>' +
                        '<td>' + (r.buyable.length ? '<select class="ls-select" data-pick="1"' + (locked ? ' disabled' : '') + '>' + opts + '</select>' : '<span class="ls-sub">-</span>') + '</td>' +
                        '<td style="text-align:right"><b>' + (p ? money(p.amount) : '-') + '</b>' + more + '</td>' +
                        '<td>' + money(bp) + (margin !== null ? '<div class="ls-sub" style="color:' + (margin < 0 ? '#dc3545' : '#059669') + '">' + (margin < 0 ? 'loss ' : 'margin ') + money(Math.abs(margin)) + '</div>' : '') + '</td>' +
                        '<td>' + st + '</td></tr>';
                }).join('');
                const chosen = rows.filter((r) => r.include && r.pick && r.status !== 'bought');
                const total = chosen.reduce((s, r) => s + (pickOf(r) ? pickOf(r).amount : 0), 0);
                const bought = rows.filter((r) => r.status === 'bought');
                $('#bkSum').textContent = chosen.length + ' label' + (chosen.length === 1 ? '' : 's') + ' to buy · total ' + money(total) + (bought.length ? ' · ' + bought.length + ' bought' : '');
                const btn = $('#bkBuy');
                btn.textContent = bulkBuying ? 'Buying...' : (chosen.length ? 'Buy ' + chosen.length + ' labels · ' + money(total) : 'Nothing to buy');
                btn.disabled = bulkBuying || !chosen.length;
                const skipped = rows.filter((r) => r.err && !r.status).length;
                $('#bkWarn').innerHTML = (skipped ? '<div class="ls-warn" style="margin-top:8px">' + skipped + ' order' + (skipped === 1 ? ' has' : 's have') + ' no price or cannot be bought and will be skipped (see Status).</div>' : '') +
                    (rows.some((r) => r.assumed) ? '<div class="ls-warn" style="margin-top:8px">Some orders have no package size on file, so 6 x 6 x 6 in was assumed for their price.</div>' : '');
            };
            const bodyEl = $('#bkBody');
            bodyEl.addEventListener('change', (e) => {
                const tr = e.target.closest('tr[data-i]'); if (!tr) return;
                const r = rows[Number(tr.dataset.i)];
                if (e.target.matches('[data-inc]')) r.include = e.target.checked;
                if (e.target.matches('[data-pick]')) { r.pick = e.target.value; r.note = ''; }
                draw();
            });
            $('#bkSelAll').addEventListener('change', (e) => { rows.forEach((r) => { if (r.buyable.length && r.status !== 'bought') r.include = e.target.checked; }); draw(); });
            $('#bkAll').addEventListener('change', (e) => {
                const k = e.target.value;
                rows.forEach((r) => {
                    if (!r.buyable.length || r.status === 'bought') return;
                    const hit = k ? r.buyable.find((x) => x.carrier === k) : r.buyable[0];
                    if (hit) { r.pick = hit.id; r.note = ''; }
                    else r.note = 'No ' + (carriers[k] || k) + ' rate: ' + (pickOf(r) ? pickOf(r).carrier_name : '') + ' kept';
                });
                draw();
            });
            $('#bkClose').onclick = closeModal;

            const purchaseCall = (r) => api(window.LS.urls.purchase, { method: 'POST', body: JSON.stringify({ quote_id: r.quote_id, rate_id: r.pick }) });
            const buyOne = async (r) => {
                r.status = 'buying'; r.err = ''; draw();
                let res = await purchaseCall(r);
                if (res._status === 429) { await sleep(6000); res = await purchaseCall(r); }
                if (res._status === 410) { // the saved price list expired: price again and buy the same carrier service
                    const want = pickOf(r) ? rateSig(pickOf(r)) : '';
                    const q = await bulkQuote(r.o);
                    if (q.rates) {
                        const same = q.rates.find((x) => x.can_buy && rateSig(x) === want);
                        if (same) { r.quote_id = q.quote_id; r.buyable = q.rates.filter((x) => x.can_buy).sort((a, b) => a.amount - b.amount); r.pick = same.id; res = await purchaseCall(r); }
                    }
                }
                const o = r.o;
                const mark = (tn) => { o.label_bought = tn || 'yes'; const row = ordersTable.getRow(o.order_id); if (row) row.update({ label_bought: o.label_bought }); };
                if (res.ok) { r.status = 'bought'; r.tracking = res.purchase && res.purchase.tracking_number; r.purchase_id = res.purchase && res.purchase.id; r.shopify = res.shopify || null; mark(r.tracking); }
                else if (res.duplicate) { r.status = 'dup'; r.err = res.message || 'A label was already bought for this order'; mark('yes'); }
                else { r.status = 'failed'; r.err = res.message || 'Purchase failed'; }
                draw();
            };
            $('#bkBuy').onclick = async () => {
                const todo = rows.filter((r) => r.include && r.pick && r.status !== 'bought');
                if (!todo.length) return;
                const total = todo.reduce((s, r) => s + (pickOf(r) ? pickOf(r).amount : 0), 0);
                if (!window.confirm('Buy ' + todo.length + ' labels for ' + money(total) + '? This charges your carrier accounts.')) return;
                bulkBuying = true; draw();
                let next = 0;
                const worker = async () => { while (next < todo.length) { const r = todo[next++]; try { await buyOne(r); } catch (e) { r.status = 'failed'; r.err = String((e && e.message) || e); draw(); } } };
                await Promise.all([worker(), worker()]);
                bulkBuying = false;
                const ok = rows.filter((r) => r.status === 'bought'), bad = rows.filter((r) => r.status === 'failed' || r.status === 'dup');
                applyOrderFilters(); refreshFetchLabel(); loadBought();
                draw();
                const ids = ok.map((r) => r.purchase_id).filter(Boolean);
                $('#bkWarn').innerHTML = '<div class="ls-warn" style="margin-top:8px;background:' + (bad.length ? '#fff7ed' : '#ecfdf5') + '"><b>' + ok.length + ' bought' + (bad.length ? ', ' + bad.length + ' not bought' : '') + '.</b> ' +
                    (ids.length ? 'Labels are saved in Purchased labels. <button class="ls-btn pri" id="bkZip" style="padding:5px 12px;margin-left:6px">Download these labels (ZIP)</button>' : '') + '</div>';
                const z = $('#bkZip'); if (z) z.onclick = () => downloadZip(ids, false);
                toast(ok.length + ' labels bought' + (bad.length ? ', ' + bad.length + ' failed (see Status)' : ''), bad.length ? 'err' : 'ok');
            };
            draw();
        }
        $('#lsBulkBuy').addEventListener('click', openBulk);

        buildOrders(); buildBought(); loadOrders(false); loadBought();
    })();
    </script>
    @endverbatim
@endsection
