@extends('layouts.vertical', ['title' => 'Missing Mapping', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-paginator label { margin-right: 5px; }
        .mm-channel-logo {
            width: 28px;
            height: 28px;
            object-fit: contain;
            border-radius: 4px;
            background: #fff;
            border: 1px solid #e9ecef;
            padding: 1px;
            display: inline-block;
        }
        .mm-channel-logo-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 4px;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            color: #adb5bd;
            font-size: 12px;
        }
        .mm-channel-link {
            color: inherit;
            font-weight: 600;
            text-decoration: none;
        }
        .mm-listings-arrow {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            text-decoration: none;
            line-height: 1;
        }
        .mm-listings-arrow-on {
            color: #0d6efd;
        }
        .mm-listings-arrow-on:hover {
            color: #0a58ca;
        }
        .mm-listings-arrow-off {
            color: #dc3545;
            cursor: default;
        }
        .mm-api-dot {
            display: inline-block;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            box-shadow: 0 0 0 2px rgba(0,0,0,0.06);
        }
        .mm-api-dot-green { background: #198754; }
        .mm-api-dot-yellow { background: #ffc107; }
        .mm-api-dot-red { background: #dc3545; }
        .content-page:has(#missing-mapping-table) .content { padding-top: 14px !important; padding-bottom: 6px !important; }
        .mm-hero { padding: .4rem .55rem !important; }
        .mm-toolbar {
            display: flex; align-items: center; flex-wrap: nowrap; gap: .35rem;
            min-width: 0; overflow-x: auto; margin: 0 0 .4rem;
        }
        .mm-toolbar .page-title { margin: 0; font-size: .95rem; line-height: 1.2; white-space: nowrap; flex: 0 0 auto; }
        .mm-toolbar .btn-sm { white-space: nowrap; flex: 0 0 auto; }
        #missing-mapping-search { flex: 1 1 140px; min-width: 120px; max-width: 220px; height: 28px; }
        #stat-missing-mapping.badge,
        .badge-mm-stat {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
            width: 190px;
            min-width: 190px;
            max-width: 190px;
            height: 28px;
            font-size: .74rem !important;
            line-height: 1;
            padding: 0 .5rem !important;
            border-radius: 0.35rem !important;
            font-weight: 700;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .badge-mm-stat.d-none { display: none !important; }
        @media (max-width: 1100px) {
            .mm-toolbar { flex-wrap: wrap; overflow-x: visible; }
        }

        /* ---------- Push Shopify inventory (Gen Z modal) ---------- */
        #gz-push-btn { font-weight: 600; white-space: nowrap; position: relative; }
        #gz-push-btn.gz-running { background: linear-gradient(90deg,#8b5cf6,#ec4899,#06b6d4,#8b5cf6); background-size: 300% 100%; border: 0; color: #fff; animation: gzBtnFlow 3s linear infinite; }
        #gz-push-btn.gz-running::after { content: ''; position: absolute; inset: -4px; border-radius: 8px; border: 2px solid rgba(236,72,153,.55); animation: gzPing 1.6s ease-out infinite; }
        @keyframes gzBtnFlow { to { background-position: 300% 0; } }
        @keyframes gzPing { 0% { transform: scale(.96); opacity: .9; } 100% { transform: scale(1.12); opacity: 0; } }

        .gz-overlay { position: fixed; inset: 0; z-index: 20000; display: none; align-items: center; justify-content: center; padding: 18px;
            background: radial-gradient(1200px 600px at 20% 10%, rgba(139,92,246,.35), transparent 60%), radial-gradient(900px 600px at 90% 90%, rgba(236,72,153,.28), transparent 60%), rgba(6,6,18,.78);
            backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); }
        .gz-overlay.gz-open { display: flex; animation: gzFade .25s ease-out; }
        @keyframes gzFade { from { opacity: 0; } to { opacity: 1; } }

        .gz-card { position: relative; width: min(1040px, 100%); max-height: calc(100vh - 36px); display: flex; flex-direction: column; border-radius: 26px; color: #ecebff; overflow: hidden;
            background: linear-gradient(160deg, rgba(26,22,56,.96), rgba(12,10,30,.97)); box-shadow: 0 30px 90px rgba(0,0,0,.6), 0 0 0 1px rgba(255,255,255,.07);
            animation: gzPop .45s cubic-bezier(.2,1.3,.4,1); }
        @keyframes gzPop { from { transform: translateY(30px) scale(.94); opacity: 0; } to { transform: none; opacity: 1; } }
        .gz-card::before { content: ''; position: absolute; inset: 0; padding: 2px; border-radius: 26px; pointer-events: none;
            background: conic-gradient(from var(--gz-a, 0deg), #8b5cf6, #ec4899, #22d3ee, #a3e635, #8b5cf6); animation: gzSpin 6s linear infinite;
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0); -webkit-mask-composite: xor; mask-composite: exclude; opacity: .9; }
        @property --gz-a { syntax: '<angle>'; initial-value: 0deg; inherits: false; }
        @keyframes gzSpin { to { --gz-a: 360deg; } }

        .gz-blob { position: absolute; border-radius: 50%; filter: blur(60px); opacity: .35; pointer-events: none; animation: gzFloat 9s ease-in-out infinite; }
        .gz-blob.b1 { width: 260px; height: 260px; background: #8b5cf6; top: -80px; left: -60px; }
        .gz-blob.b2 { width: 220px; height: 220px; background: #ec4899; bottom: -70px; right: 10%; animation-delay: -3s; }
        .gz-blob.b3 { width: 180px; height: 180px; background: #22d3ee; top: 30%; right: -60px; animation-delay: -6s; }
        @keyframes gzFloat { 0%,100% { transform: translate(0,0) scale(1); } 50% { transform: translate(30px,-26px) scale(1.15); } }

        .gz-head { position: relative; padding: 22px 26px 14px; z-index: 1; }
        .gz-title { font-size: 1.55rem; font-weight: 800; letter-spacing: -.5px; margin: 0; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .gz-title .gz-grad { background: linear-gradient(90deg,#c4b5fd,#f9a8d4,#67e8f9); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .gz-rocket { display: inline-block; animation: gzRocket 1.8s ease-in-out infinite; }
        @keyframes gzRocket { 0%,100% { transform: translate(0,0) rotate(-6deg); } 50% { transform: translate(6px,-6px) rotate(6deg); } }
        .gz-sub { color: #a5a3c9; font-size: .85rem; margin-top: 2px; }
        .gz-state-pill { font-size: .72rem; font-weight: 700; padding: 4px 11px; border-radius: 999px; text-transform: uppercase; letter-spacing: .6px; background: rgba(139,92,246,.2); color: #ddd6fe; border: 1px solid rgba(167,139,250,.4); }
        .gz-state-pill.is-running { background: rgba(236,72,153,.18); color: #fbcfe8; border-color: rgba(244,114,182,.5); animation: gzBlink 1.4s ease-in-out infinite; }
        .gz-state-pill.is-done { background: rgba(52,211,153,.18); color: #a7f3d0; border-color: rgba(52,211,153,.5); }
        .gz-state-pill.is-bad { background: rgba(248,113,113,.18); color: #fecaca; border-color: rgba(248,113,113,.5); }
        @keyframes gzBlink { 50% { opacity: .55; } }

        .gz-close { position: absolute; top: 16px; right: 18px; z-index: 3; width: 38px; height: 38px; border-radius: 12px; border: 1px solid rgba(255,255,255,.14); background: rgba(255,255,255,.06); color: #fff; cursor: pointer; transition: .2s; }
        .gz-close:hover { background: rgba(236,72,153,.35); transform: rotate(90deg) scale(1.05); }

        .gz-stats { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .gz-stat { flex: 1 1 110px; padding: 10px 14px; border-radius: 16px; background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.08); transition: transform .2s; }
        .gz-stat:hover { transform: translateY(-2px); }
        .gz-stat b { display: block; font-size: 1.45rem; line-height: 1.1; font-variant-numeric: tabular-nums; }
        .gz-stat span { font-size: .7rem; text-transform: uppercase; letter-spacing: .7px; color: #9d9bc4; }
        .gz-stat.s-ok b { color: #6ee7b7; } .gz-stat.s-bad b { color: #fca5a5; } .gz-stat.s-wait b { color: #c4b5fd; } .gz-stat.s-time b { color: #67e8f9; }

        .gz-bar { margin-top: 14px; height: 12px; border-radius: 999px; background: rgba(255,255,255,.08); overflow: hidden; position: relative; }
        .gz-bar > i { position: absolute; inset: 0 auto 0 0; width: 0; border-radius: 999px; transition: width .6s cubic-bezier(.3,1,.4,1);
            background: linear-gradient(90deg,#8b5cf6,#ec4899,#22d3ee); background-size: 200% 100%; animation: gzBarFlow 2.2s linear infinite; }
        .gz-bar > i::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 30%, rgba(255,255,255,.55) 50%, transparent 70%); background-size: 200% 100%; animation: gzShine 1.6s linear infinite; }
        .gz-bar.is-idle > i, .gz-bar.is-idle > i::after { animation: none; }
        @keyframes gzBarFlow { to { background-position: 200% 0; } }
        @keyframes gzShine { from { background-position: 200% 0; } to { background-position: -200% 0; } }

        .gz-body { position: relative; z-index: 1; padding: 6px 22px 8px; overflow-y: auto; flex: 1 1 auto; min-height: 120px; scrollbar-width: thin; scrollbar-color: #6d4fd8 transparent; }
        .gz-ch { margin: 10px 0; border-radius: 20px; background: rgba(255,255,255,.045); border: 1px solid rgba(255,255,255,.09); overflow: hidden; transition: border-color .3s, box-shadow .3s, transform .3s; animation: gzSlide .5s both; }
        @keyframes gzSlide { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
        .gz-ch.st-running, .gz-ch.st-queued, .gz-ch.st-loading { border-color: rgba(236,72,153,.6); box-shadow: 0 0 0 1px rgba(236,72,153,.25), 0 0 30px rgba(236,72,153,.22); }
        .gz-ch.st-done { border-color: rgba(52,211,153,.5); }
        .gz-ch.st-failed { border-color: rgba(248,113,113,.55); }
        .gz-ch-head { display: flex; align-items: center; gap: 12px; padding: 12px 16px; cursor: pointer; user-select: none; }
        .gz-ch-head:hover { background: rgba(255,255,255,.03); }
        .gz-num { width: 26px; height: 26px; border-radius: 9px; background: rgba(255,255,255,.08); display: grid; place-items: center; font-size: .75rem; font-weight: 700; color: #c4b5fd; flex: 0 0 auto; }
        .gz-logo { width: 38px; height: 38px; border-radius: 12px; background: #fff; object-fit: contain; padding: 3px; flex: 0 0 auto; }
        .gz-logo-ph { width: 38px; height: 38px; border-radius: 12px; background: rgba(255,255,255,.1); display: grid; place-items: center; color: #a5a3c9; flex: 0 0 auto; }
        .gz-ch-name { font-weight: 700; font-size: 1.02rem; line-height: 1.15; }
        .gz-ch-note { font-size: .74rem; color: #a5a3c9; min-height: 1em; max-width: 52ch; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gz-ch-mid { flex: 1 1 auto; min-width: 0; }
        .gz-mini { height: 6px; border-radius: 99px; background: rgba(255,255,255,.08); overflow: hidden; margin-top: 7px; }
        .gz-mini > i { display: block; height: 100%; width: 0; border-radius: 99px; background: linear-gradient(90deg,#8b5cf6,#22d3ee); transition: width .5s ease; }
        .gz-ch.st-done .gz-mini > i { background: linear-gradient(90deg,#34d399,#a3e635); }
        .gz-ch.st-failed .gz-mini > i { background: linear-gradient(90deg,#fb7185,#f59e0b); }
        .gz-count { font-variant-numeric: tabular-nums; font-weight: 700; font-size: .95rem; min-width: 64px; text-align: right; color: #e9e7ff; }
        .gz-pill { font-size: .7rem; font-weight: 700; padding: 5px 11px; border-radius: 999px; white-space: nowrap; border: 1px solid transparent; flex: 0 0 auto; }
        .gz-pill.p-waiting { background: rgba(148,163,184,.15); color: #cbd5e1; border-color: rgba(148,163,184,.3); }
        .gz-pill.p-loading, .gz-pill.p-queued, .gz-pill.p-running { background: rgba(236,72,153,.18); color: #fbcfe8; border-color: rgba(244,114,182,.5); animation: gzBlink 1.3s ease-in-out infinite; }
        .gz-pill.p-done { background: rgba(52,211,153,.17); color: #a7f3d0; border-color: rgba(52,211,153,.5); }
        .gz-pill.p-failed { background: rgba(248,113,113,.17); color: #fecaca; border-color: rgba(248,113,113,.5); }
        .gz-pill.p-empty, .gz-pill.p-cancelled { background: rgba(250,204,21,.13); color: #fde68a; border-color: rgba(250,204,21,.35); }
        .gz-chev { transition: transform .25s; color: #a5a3c9; }
        .gz-ch.is-open .gz-chev { transform: rotate(180deg); }

        .gz-skus { display: none; padding: 4px 16px 16px; }
        .gz-ch.is-open .gz-skus { display: block; animation: gzSlide .35s both; }
        .gz-skus-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(215px, 1fr)); gap: 8px; }
        .gz-sku { display: flex; align-items: center; gap: 9px; padding: 8px 11px; border-radius: 13px; background: rgba(255,255,255,.05); border: 1px solid rgba(255,255,255,.07); font-size: .8rem; min-width: 0; transition: background .3s, border-color .3s; }
        .gz-sku-name { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
        .gz-sku-ico { width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; font-size: .68rem; flex: 0 0 auto; background: rgba(148,163,184,.2); color: #cbd5e1; }
        .gz-sku.k-sending { border-color: rgba(236,72,153,.6); background: rgba(236,72,153,.1); }
        .gz-sku.k-sending .gz-sku-ico { background: rgba(236,72,153,.3); color: #fff; }
        .gz-sku.k-verifying { border-color: rgba(34,211,238,.5); background: rgba(34,211,238,.08); }
        .gz-sku.k-verifying .gz-sku-ico { background: rgba(34,211,238,.28); color: #fff; animation: gzBlink 1s infinite; }
        .gz-sku.k-success { border-color: rgba(52,211,153,.5); background: rgba(52,211,153,.09); }
        .gz-sku.k-success .gz-sku-ico { background: #10b981; color: #fff; animation: gzCheck .5s cubic-bezier(.2,1.6,.4,1); }
        .gz-sku.k-failed { border-color: rgba(248,113,113,.6); background: rgba(248,113,113,.1); animation: gzShake .5s; }
        .gz-sku.k-failed .gz-sku-ico { background: #ef4444; color: #fff; }
        .gz-sku.k-cancelled { opacity: .55; }
        .gz-sku-msg { display: block; font-size: .66rem; font-weight: 500; color: #fca5a5; white-space: normal; line-height: 1.25; margin-top: 2px; }
        .gz-sku.k-success .gz-sku-msg { color: #86efac; }
        @keyframes gzCheck { 0% { transform: scale(0) rotate(-90deg); } 100% { transform: scale(1) rotate(0); } }
        @keyframes gzShake { 0%,100% { transform: translateX(0); } 20% { transform: translateX(-5px); } 40% { transform: translateX(5px); } 60% { transform: translateX(-3px); } 80% { transform: translateX(3px); } }

        .gz-foot { position: relative; z-index: 1; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 14px 24px 20px; border-top: 1px solid rgba(255,255,255,.07); }
        .gz-hint { font-size: .78rem; color: #a5a3c9; flex: 1 1 260px; }
        .gz-btn { border: 0; border-radius: 14px; padding: 10px 18px; font-weight: 700; font-size: .88rem; cursor: pointer; transition: transform .15s, box-shadow .2s, opacity .2s; color: #fff; }
        .gz-btn:hover { transform: translateY(-2px); }
        .gz-btn:active { transform: scale(.96); }
        .gz-btn[disabled] { opacity: .45; pointer-events: none; }
        .gz-btn.primary { background: linear-gradient(90deg,#8b5cf6,#ec4899); box-shadow: 0 8px 24px rgba(236,72,153,.35); }
        .gz-btn.ghost { background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14); }
        .gz-btn.danger { background: rgba(248,113,113,.2); border: 1px solid rgba(248,113,113,.5); color: #fecaca; }
        .gz-now { margin-top: 14px; display: flex; align-items: center; gap: 14px; padding: 12px 16px; border-radius: 18px; position: relative; overflow: hidden;
            background: linear-gradient(100deg, rgba(139,92,246,.22), rgba(236,72,153,.2), rgba(34,211,238,.16)); border: 1px solid rgba(244,114,182,.45); box-shadow: 0 0 28px rgba(236,72,153,.2); }
        .gz-now::after { content: ''; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 30%, rgba(255,255,255,.12) 50%, transparent 70%); background-size: 200% 100%; animation: gzShine 2.4s linear infinite; pointer-events: none; }
        .gz-now .gz-logo, .gz-now .gz-logo-ph { width: 46px; height: 46px; }
        .gz-now-main { flex: 1 1 auto; min-width: 0; position: relative; z-index: 1; }
        .gz-now-title { font-weight: 800; font-size: 1.02rem; }
        .gz-now-sub { font-size: .8rem; color: #d9d6ff; margin-top: 2px; }
        .gz-now-skus { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 5px; }
        .gz-now-skus span { font-size: .68rem; padding: 2px 8px; border-radius: 99px; background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.18); max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gz-live { position: relative; z-index: 1; text-align: right; font-size: .7rem; color: #c7c4ee; white-space: nowrap; }
        .gz-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #34d399; margin-right: 6px; box-shadow: 0 0 0 0 rgba(52,211,153,.7); animation: gzDot 1.4s infinite; vertical-align: middle; }
        .gz-dot.slow { background: #fbbf24; box-shadow: 0 0 0 0 rgba(251,191,36,.7); }
        @keyframes gzDot { 0% { box-shadow: 0 0 0 0 rgba(52,211,153,.7); } 70% { box-shadow: 0 0 0 10px rgba(52,211,153,0); } 100% { box-shadow: 0 0 0 0 rgba(52,211,153,0); } }
        .gz-empty { text-align: center; padding: 50px 10px; color: #a5a3c9; }
        .gz-empty .gz-big { font-size: 2.6rem; display: block; animation: gzRocket 2s infinite; }
        .gz-warn { margin: 6px 0 0; padding: 9px 13px; border-radius: 13px; font-size: .78rem; background: rgba(250,204,21,.12); border: 1px solid rgba(250,204,21,.35); color: #fde68a; display: none; }
        .gz-confetti { position: fixed; top: -20px; z-index: 20001; pointer-events: none; font-size: 22px; animation: gzFall linear forwards; }
        @keyframes gzFall { to { transform: translateY(105vh) rotate(720deg); opacity: .9; } }
        @media (max-width: 640px) { .gz-title { font-size: 1.2rem; } .gz-ch-note { display: none; } .gz-pill { display: none; } }
    </style>
@endsection

@section('content')
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body mm-hero">
                <div class="mm-toolbar" data-tcb-toolbar>
                    <h4 class="page-title">Missing Mapping</h4>
                    <span class="badge bg-danger badge-mm-stat flex-shrink-0" id="stat-missing-mapping" title="Sum of Missing Mapping Titas (Active SKU Mismatch from listings)" style="background-color:#a71d2a !important;">
                        Missing Mapping: <span id="total-missing-mapping">{{ number_format(\App\Support\Marketplace\MappingChannelCounts::cachedTotalOrZero()) }}</span>
                    </span>
                    <span class="badge bg-warning text-dark badge-mm-stat flex-shrink-0 d-none" id="stat-webhook-stale">Webhook stale</span>
                    <input type="text" id="missing-mapping-search" class="form-control form-control-sm" placeholder="Search by Channel...">
                    <button type="button" id="gz-push-btn" class="btn btn-warning btn-sm flex-shrink-0" title="Push Shopify inventory to every channel listed here, only for the SKUs counted in Missing Mapping">
                        <i class="fas fa-upload me-1"></i><span id="gz-push-btn-label">Push Shopify inventory</span>
                    </button>
                </div>
                <div id="missing-mapping-table" style="height: calc(100vh - 200px);"></div>
            </div>
        </div>
    </div>
    <div class="gz-overlay" id="gz-overlay" role="dialog" aria-modal="true" aria-labelledby="gz-title">
        <div class="gz-card">
            <span class="gz-blob b1"></span><span class="gz-blob b2"></span><span class="gz-blob b3"></span>
            <button type="button" class="gz-close" id="gz-close" title="Close (the push keeps running in the background)"><i class="fas fa-xmark"></i></button>
            <div class="gz-head">
                <h3 class="gz-title" id="gz-title">
                    <span class="gz-rocket" id="gz-rocket">🚀</span>
                    <span class="gz-grad">Push Shopify inventory</span>
                    <span class="gz-state-pill" id="gz-state">starting</span>
                </h3>
                <div class="gz-sub" id="gz-sub">Sending Shopify qty to each channel, one by one, for the Missing Mapping SKUs only.</div>
                <div class="gz-stats">
                    <div class="gz-stat s-ok"><b id="gz-n-ok">0</b><span>✅ Success</span></div>
                    <div class="gz-stat s-bad"><b id="gz-n-bad">0</b><span>❌ Failed</span></div>
                    <div class="gz-stat s-wait"><b id="gz-n-left">0</b><span>⏳ Left</span></div>
                    <div class="gz-stat s-time"><b id="gz-n-time">0:00</b><span>⏱ Time</span></div>
                </div>
                <div class="gz-bar is-idle" id="gz-bar"><i id="gz-bar-fill"></i></div>
                <div class="gz-now" id="gz-now" style="display:none;"></div>
                <div class="gz-warn" id="gz-warn"></div>
            </div>
            <div class="gz-body" id="gz-body">
                <div class="gz-empty"><span class="gz-big">🛰️</span>Getting things ready…</div>
            </div>
            <div class="gz-foot">
                <div class="gz-hint" id="gz-hint">💡 You can close this window. The push keeps running in the background and the button turns purple while it works.</div>
                <button type="button" class="gz-btn danger" id="gz-stop"><i class="fas fa-hand me-1"></i> Stop</button>
                <button type="button" class="gz-btn primary" id="gz-again" style="display:none;"><i class="fas fa-rotate me-1"></i> Run again</button>
                <button type="button" class="gz-btn ghost" id="gz-bg"><i class="fas fa-moon me-1"></i> Run in background</button>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    let table = null;

    function syncSidebarMissingMapping(total) {
        const n = Number(total);
        if (!isFinite(n) || n < 0) return;
        const badge = document.querySelector('.map-issues-nmap-badge');
        if (!badge) return;
        badge.textContent = n.toLocaleString('en-US');
        badge.style.display = n > 0 ? '' : 'none';
    }

    function updateStats(rows, totalTitas) {
        if (totalTitas !== undefined && totalTitas !== null && !isNaN(Number(totalTitas))) {
            const n = Number(totalTitas);
            $('#total-missing-mapping').text(n.toLocaleString('en-US'));
            syncSidebarMissingMapping(n);
            return;
        }
        const total = (rows || []).reduce((sum, r) => sum + Number(r.missing_mapping_titas || 0), 0);
        $('#total-missing-mapping').text(total.toLocaleString('en-US'));
        syncSidebarMissingMapping(total);
    }

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function mmLogoSrc(logo) {
        const v = String(logo || '').trim();
        if (!v) return '';
        if (/^https?:\/\//i.test(v) || v.startsWith('/')) return v;
        return '/storage/' + v.replace(/^\/+/, '');
    }

    $(document).ready(function() {
        table = new Tabulator("#missing-mapping-table", {
            ajaxURL: "{{ route('map.issues.channels') }}",
            ajaxResponse: function(_url, _params, response) {
                const data = (response && response.data) ? response.data : [];
                updateStats(data, response && response.total_titas);
                const wh = response && response.webhook_health;
                const badge = $('#stat-webhook-stale');
                if (wh && wh.stale) {
                    const msg = wh.message || 'Shopify inventory webhook has stopped';
                    badge.text('Webhook stale').attr('title', msg).removeClass('d-none');
                } else {
                    badge.addClass('d-none');
                }
                return data;
            },
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [25, 50, 100, 200, 500, true],
            initialSort: [{ column: "missing_mapping_titas", dir: "desc" }],
            placeholder: "No channels found.",
            columns: [
                {
                    title: "Image",
                    field: "image",
                    headerSort: false,
                    width: 90,
                    hozAlign: "center",
                    formatter: function(cell) {
                        const logo = cell.getValue();
                        const channel = (cell.getRow().getData().channel || '').trim();
                        if (!logo) {
                            return '<span class="mm-channel-logo-placeholder" title="No logo"><i class="fas fa-image"></i></span>';
                        }
                        const src = mmLogoSrc(logo);
                        return `<img src="${escapeHtml(src)}" alt="${escapeHtml(channel)}" class="mm-channel-logo" onerror="this.style.display='none'">`;
                    }
                },
                {
                    title: "Channel",
                    field: "channel",
                    minWidth: 260,
                    formatter: function(cell) {
                        const name = (cell.getValue() || '').trim();
                        if (!name) return '';
                        return escapeHtml(name);
                    },
                },
                {
                    title: "API",
                    field: "api_status",
                    width: 80,
                    hozAlign: "center",
                    headerHozAlign: "center",
                    headerTooltip: "Green: API linked and inventory synced in the last 24h. Yellow: linked but last sync is older than 24h. Red: not linked.",
                    sorter: function(a, b) {
                        const rank = { green: 0, yellow: 1, red: 2 };
                        return (rank[a] ?? 9) - (rank[b] ?? 9);
                    },
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const status = String(row.api_status || 'red').toLowerCase();
                        const cls = status === 'green' ? 'mm-api-dot-green'
                            : (status === 'yellow' ? 'mm-api-dot-yellow' : 'mm-api-dot-red');
                        const title = escapeHtml(row.api_label || status);
                        return `<span class="mm-api-dot ${cls}" title="${title}"></span>`;
                    },
                },
                {
                    title: "Link",
                    field: "listings_url",
                    headerSort: false,
                    width: 90,
                    hozAlign: "center",
                    headerHozAlign: "center",
                    formatter: function(cell) {
                        const url = (cell.getValue() || '').trim();
                        const name = (cell.getRow().getData().channel || 'channel').trim();
                        if (!url) {
                            return '<span class="mm-listings-arrow mm-listings-arrow-off" title="Listings link not available"><i class="fas fa-arrow-up-right-from-square"></i></span>';
                        }
                        return `<a href="${escapeHtml(url)}" class="mm-listings-arrow mm-listings-arrow-on" title="Open ${escapeHtml(name)} listings" target="_self"><i class="fas fa-arrow-up-right-from-square"></i></a>`;
                    },
                },
                {
                    title: "Missing Mapping Titas",
                    field: "missing_mapping_titas",
                    width: 230,
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Active SKU Mismatch from Marketplace Manager listings (Link column)",
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        if (String(row.inventory_push || '') === 'failed') {
                            const label = escapeHtml(row.inventory_push_label || 'Inventory push failed');
                            const detail = escapeHtml(row.inventory_push_detail || '');
                            return `<span class="badge bg-danger" title="${detail}">${label}</span>`;
                        }
                        const v = Number(cell.getValue() || 0);
                        const url = (row.listings_url || '').trim();
                        const color = v === 0 ? '#198754' : '#dc3545';
                        const html = `<span style="color:${color};font-weight:700;">${v.toLocaleString('en-US')}</span>`;
                        if (!url) return html;
                        return `<a href="${escapeHtml(url)}" style="text-decoration:none;">${html}</a>`;
                    },
                    bottomCalc: "sum",
                },
                {
                    title: "Auto push (hourly)",
                    field: "auto_push",
                    width: 300,
                    headerSort: false,
                    headerTooltip: "The automatic push runs every hour for every channel by itself. This is what its last run did.",
                    formatter: function(cell) {
                        const a = cell.getValue();
                        if (!a) return '<span class="text-muted" style="font-size:.78rem;" title="No automatic run has been recorded yet since the last server restart or cache clear.">not run yet</span>';
                        const m = Number(a.minutes_ago || 0);
                        const ago = m < 1 ? 'just now' : (m < 60 ? m + ' min ago' : (m < 1440 ? Math.floor(m / 60) + ' h ago' : Math.floor(m / 1440) + ' d ago'));
                        const stale = m > 180;
                        const sample = (a.still_sample || []).slice(0, 10).join(', ');
                        const tip = escapeHtml('Last auto push ' + ago + ': ' + a.skus + ' SKU(s) counted, ' + a.fixed + ' fixed, ' + a.still + ' still off.'
                            + (a.note ? ' ' + a.note : '') + (sample ? ' Still off: ' + sample : ''));
                        const color = stale ? '#b45309' : (a.still > 0 ? '#dc3545' : '#198754');
                        const text = a.skus === 0 ? 'nothing to push' : (a.fixed + ' fixed' + (a.still > 0 ? ', ' + a.still + ' still off' : ''));
                        return `<span style="font-size:.8rem;color:${color};font-weight:600;" title="${tip}">${escapeHtml(ago)} &middot; ${escapeHtml(text)}${stale ? ' &#9888;' : ''}</span>`;
                    },
                },
                {
                    title: "Inventory Push",
                    field: "inventory_push",
                    width: 190,
                    hozAlign: "center",
                    headerHozAlign: "center",
                    headerTooltip: "Channels whose API cannot update inventory are flagged here and are not counted in Missing Mapping Titas.",
                    sorter: "string",
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        if (String(row.inventory_push || '') !== 'failed') return '';
                        const label = escapeHtml(row.inventory_push_label || 'Inventory push failed');
                        const detail = escapeHtml(row.inventory_push_detail || '');
                        return `<span class="badge bg-danger" title="${detail}">${label}</span>`;
                    },
                },
            ],
        });

        $('#missing-mapping-search').on('input', function() {
            const q = $(this).val().trim().toLowerCase();
            if (!q) {
                table.clearFilter(true);
                return;
            }
            table.setFilter(function(row) {
                return String(row.channel || '').toLowerCase().includes(q);
            });
        });
    });
</script>
<script>
(function () {
    const URL_START = @json(route('map.issues.push.start'));
    const URL_STATUS = @json(route('map.issues.push.status'));
    const URL_CANCEL = @json(route('map.issues.push.cancel'));
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || @json(csrf_token());
    const $id = (x) => document.getElementById(x);
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const S = { run: null, open: false, offset: 0, timer: null, tick: null, expanded: new Set(), touched: new Set(), lastRunning: null, wasActive: false, celebrated: null, lastTableRefresh: 0 };

    const PILL = {
        waiting: ['⏳ In line', 'p-waiting'], loading: ['🔎 Finding SKUs', 'p-loading'], queued: ['📡 Starting', 'p-queued'],
        running: ['⚡ Pushing', 'p-running'], done: ['✅ All good', 'p-done'], failed: ['❌ Some failed', 'p-failed'],
        empty: ['😎 Nothing to push', 'p-empty'], cancelled: ['🛑 Stopped', 'p-cancelled'],
    };
    const ICON = {
        waiting: 'fa-clock', sending: 'fa-circle-notch fa-spin', verifying: 'fa-hourglass-half',
        success: 'fa-check', failed: 'fa-xmark', cancelled: 'fa-ban',
    };

    function api(url, method) {
        return fetch(url, {
            method: method || 'GET', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        }).then((r) => r.json().catch(() => ({ success: false, message: 'Bad response (' + r.status + ')' })));
    }

    const isActive = (run) => !!run && (run.status === 'queued' || run.status === 'running') && !run.stalled;
    const PHASE = {
        loading: ['🔎', 'Finding which SKUs are off'], checking: ['🧐', 'Checking what the marketplace holds now'],
        sending: ['⚡', 'Sending Shopify qty'], verifying: ['🔁', 'Verifying the new qty'], waiting: ['😴', 'Short wait (rate limit or retry)'],
    };
    const nowSrv = () => Date.now() / 1000 + S.offset;

    function counts(run) {
        const c = { ok: 0, bad: 0, left: 0, total: 0 };
        (run.channels || []).forEach((ch) => {
            if (!ch.skus) { c.total += ch.expected || 0; c.left += ch.expected || 0; return; }
            ch.skus.forEach((s) => {
                c.total++;
                if (s.status === 'success') c.ok++;
                else if (s.status === 'failed' || s.status === 'cancelled') c.bad++;
                else c.left++;
            });
        });
        return c;
    }

    function fmtTime(sec) {
        sec = Math.max(0, Math.floor(sec));
        return Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0');
    }

    function renderTime() {
        const r = S.run;
        if (!r) return;
        const end = r.finished_at || (isActive(r) ? nowSrv() : r.updated_at);
        $id('gz-n-time').textContent = fmtTime(end - (r.started_at || r.created_at));
        const age = $id('gz-live-age');
        if (age && isActive(r)) {
            const s = Math.max(0, Math.floor(nowSrv() - (r.updated_at || nowSrv())));
            age.textContent = s < 3 ? 'live, just updated' : 'last update ' + s + 's ago';
            const dot = $id('gz-live-dot');
            if (dot) dot.classList.toggle('slow', s > 45);
        }
    }

    function renderNow(run) {
        const el = $id('gz-now');
        if (!isActive(run)) { el.style.display = 'none'; el.dataset.sig = ''; return; }
        el.style.display = 'flex';
        const n = run.now;
        const ch = n ? (run.channels || []).find((c) => c.slug === n.slug) : null;
        let sig; let html;
        const logo = (c) => (c && c.image)
            ? '<img class="gz-logo" src="' + esc(mmLogoSrc(c.image)) + '" alt="">'
            : '<span class="gz-logo-ph"><i class="fas ' + (run.status === 'queued' ? 'fa-hourglass-start' : 'fa-store') + '"></i></span>';
        const live = '<div class="gz-live"><span class="gz-dot" id="gz-live-dot"></span><span id="gz-live-age">live</span></div>';
        if (run.status === 'queued') {
            sig = 'queued';
            html = logo(null) + '<div class="gz-now-main"><div class="gz-now-title">⏳ Waiting for the server to start this run</div>' +
                '<div class="gz-now-sub">It picks the run up within a minute, then updates one marketplace at a time.</div></div>';
        } else if (!n) {
            sig = 'between';
            html = logo(null) + '<div class="gz-now-main"><div class="gz-now-title">➡️ Moving to the next marketplace…</div></div>' + live;
        } else {
            const ph = PHASE[n.phase] || ['⚡', 'Working'];
            const pos = (run.channels || []).findIndex((c) => c.slug === n.slug) + 1;
            sig = [n.slug, n.phase, (n.skus || []).join(',')].join('|');
            const chips = (n.skus || []).map((s) => '<span title="' + esc(s) + '">' + esc(s) + '</span>').join('') +
                ((n.sku_total || 0) > (n.skus || []).length ? '<span>+' + (n.sku_total - n.skus.length) + ' more</span>' : '');
            html = logo(ch) + '<div class="gz-now-main"><div class="gz-now-title">' + ph[0] + ' Now updating: ' + esc(n.label) +
                ' <span style="font-weight:600;color:#c7c4ee;font-size:.78rem;">(marketplace ' + pos + ' of ' + (run.channels || []).length + ')</span></div>' +
                '<div class="gz-now-sub">' + esc(ph[1]) + (n.sku_total ? ' · ' + n.sku_total + ' SKU' + (n.sku_total === 1 ? '' : 's') : '') + '</div>' +
                (chips ? '<div class="gz-now-skus">' + chips + '</div>' : '') + '</div>' + live;
        }
        if (el.dataset.sig !== sig) { el.dataset.sig = sig; el.innerHTML = html; }
    }

    function renderButton() {
        const btn = $id('gz-push-btn');
        const lbl = $id('gz-push-btn-label');
        const lastBtn = $id('gz-last-btn');
        const r = S.run;
        if (isActive(r)) {
            const c = counts(r);
            const done = c.ok + c.bad;
            btn.classList.add('gz-running');
            lbl.textContent = r.status === 'queued' ? 'Starting…' : 'Pushing… ' + done + '/' + c.total;
        } else {
            btn.classList.remove('gz-running');
            lbl.textContent = 'Push Shopify inventory';
        }
        if (lastBtn) lastBtn.classList.toggle('d-none', !r || isActive(r));
    }

    function ensureCard(ch, idx) {
        const body = $id('gz-body');
        let el = body.querySelector('[data-slug="' + ch.slug + '"]');
        if (el) return el;
        el = document.createElement('div');
        el.className = 'gz-ch';
        el.dataset.slug = ch.slug;
        el.style.animationDelay = Math.min(idx, 12) * 60 + 'ms';
        const logo = ch.image
            ? '<img class="gz-logo" src="' + esc(mmLogoSrc(ch.image)) + '" alt="" onerror="this.outerHTML=\'<span class=&quot;gz-logo-ph&quot;><i class=&quot;fas fa-store&quot;></i></span>\'">'
            : '<span class="gz-logo-ph"><i class="fas fa-store"></i></span>';
        el.innerHTML =
            '<div class="gz-ch-head">' +
            '<span class="gz-num">' + (idx + 1) + '</span>' + logo +
            '<div class="gz-ch-mid"><div class="gz-ch-name">' + esc(ch.label) + '</div><div class="gz-ch-note"></div><div class="gz-mini"><i></i></div></div>' +
            '<span class="gz-count">0/0</span><span class="gz-pill"></span><i class="fas fa-chevron-down gz-chev"></i></div>' +
            '<div class="gz-skus"><div class="gz-skus-grid"></div></div>';
        el.querySelector('.gz-ch-head').addEventListener('click', () => {
            const open = !el.classList.contains('is-open');
            el.classList.toggle('is-open', open);
            S.touched.add(ch.slug);
            open ? S.expanded.add(ch.slug) : S.expanded.delete(ch.slug);
        });
        body.appendChild(el);

        return el;
    }

    function renderChannel(ch, idx, run) {
        const el = ensureCard(ch, idx);
        el.className = el.className.replace(/\bst-\S+/g, '').trim() + ' st-' + ch.status;
        const total = ch.skus ? ch.skus.length : (ch.expected || 0);
        const done = ch.skus ? ch.skus.filter((s) => s.status === 'success' || s.status === 'failed' || s.status === 'cancelled').length : 0;
        const ok = ch.skus ? ch.skus.filter((s) => s.status === 'success').length : 0;
        el.querySelector('.gz-count').textContent = ok + '/' + total;
        el.querySelector('.gz-mini > i').style.width = (total ? Math.round((done / total) * 100) : 0) + '%';

        const pill = PILL[ch.status] || PILL.waiting;
        const pEl = el.querySelector('.gz-pill');
        pEl.className = 'gz-pill ' + pill[1];
        pEl.textContent = pill[0];

        let note = ch.note || '';
        if (!note && ch.status === 'loading') {
            note = 'Looking up which SKUs are off…';
        } else if (!note && ch.status === 'waiting') {
            note = total + ' SKU' + (total === 1 ? '' : 's') + ' waiting for their turn';
        } else if (!note && ch.status === 'running') {
            note = 'Sending Shopify qty to ' + ch.label + '…';
        } else if (!note && ch.status === 'done') {
            note = 'Every SKU now matches Shopify';
        }
        el.querySelector('.gz-ch-note').textContent = note;

        const auto = ch.status === 'running' || ch.status === 'queued' || ch.status === 'failed';
        const open = S.touched.has(ch.slug) ? S.expanded.has(ch.slug) : auto;
        el.classList.toggle('is-open', open);

        const grid = el.querySelector('.gz-skus-grid');
        if (!ch.skus) {
            if (!grid.dataset.ph) { grid.dataset.ph = '1'; grid.innerHTML = '<div class="gz-ch-note">The SKU list loads when this marketplace gets its turn…</div>'; }
        } else {
            if (grid.dataset.ph) { grid.dataset.ph = ''; grid.innerHTML = ''; }
            ch.skus.forEach((s, k) => {
                let chip = grid.children[k];
                if (!chip) {
                    chip = document.createElement('div');
                    chip.innerHTML = '<span class="gz-sku-ico"><i class="fas"></i></span><span class="gz-sku-name"></span>';
                    chip.querySelector('.gz-sku-name').textContent = s.sku;
                    chip.title = s.sku;
                    grid.appendChild(chip);
                }
                const sig = s.status + '|' + (s.message || '');
                if (chip.dataset.sig === sig) return;
                chip.dataset.sig = sig;
                chip.className = 'gz-sku k-' + s.status;
                chip.querySelector('.gz-sku-ico i').className = 'fas ' + (ICON[s.status] || ICON.waiting);
                const nameEl = chip.querySelector('.gz-sku-name');
                const old = nameEl.querySelector('.gz-sku-msg');
                if (old) old.remove();
                if (s.message && (s.status === 'failed' || s.status === 'success' || s.status === 'sending')) {
                    const m = document.createElement('span');
                    m.className = 'gz-sku-msg';
                    m.textContent = s.message;
                    nameEl.style.whiteSpace = 'normal';
                    nameEl.appendChild(m);
                    chip.title = s.sku + ' - ' + s.message;
                }
            });
        }

        if (ch.status === 'running' && S.lastRunning !== ch.slug && S.open) {
            S.lastRunning = ch.slug;
            el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function render() {
        const run = S.run;
        renderButton();
        if (!run) return;
        const c = counts(run);
        $id('gz-n-ok').textContent = c.ok;
        $id('gz-n-bad').textContent = c.bad;
        $id('gz-n-left').textContent = c.left;
        const pct = c.total ? Math.round(((c.ok + c.bad) / c.total) * 100) : 0;
        $id('gz-bar-fill').style.width = (isActive(run) && pct < 3 ? 3 : pct) + '%';
        $id('gz-bar').classList.toggle('is-idle', !isActive(run));
        renderNow(run);
        renderTime();

        const st = $id('gz-state');
        const active = isActive(run);
        let label = 'done'; let cls = 'is-done';
        if (run.stalled) { label = 'stalled'; cls = 'is-bad'; }
        else if (run.status === 'queued') { label = 'starting'; cls = 'is-running'; }
        else if (run.status === 'running') { label = 'running ' + pct + '%'; cls = 'is-running'; }
        else if (run.status === 'cancelled') { label = 'stopped'; cls = 'is-bad'; }
        else if (run.status === 'failed') { label = 'failed'; cls = 'is-bad'; }
        else if (c.bad > 0) { label = 'done, ' + c.bad + ' failed'; cls = 'is-bad'; }
        else { label = 'done 🎉'; }
        st.textContent = label;
        st.className = 'gz-state-pill ' + cls;
        $id('gz-rocket').textContent = active ? '🚀' : (cls === 'is-done' ? '🎉' : '🧯');
        $id('gz-sub').textContent = active
            ? 'Started by ' + (run.by || 'someone') + '. Channels go one after another, biggest count first, and only their Missing Mapping SKUs are pushed.'
            : 'Run by ' + (run.by || 'someone') + '. Results below are from the last run.';

        const warn = $id('gz-warn');
        if (run.stalled) {
            warn.style.display = 'block';
            warn.textContent = '⚠️ No progress has been saved for a long time, so the run may have stopped. Press "Run again". If it keeps stopping, the server scheduler (cron schedule:run) is not running.';
        } else if (run.waiting_long) {
            warn.style.display = 'block';
            warn.textContent = '⚠️ The server has not started this run yet. It should within a minute. If this stays, the scheduler (cron "php artisan schedule:run" every minute) is not running.';
        } else {
            warn.style.display = 'none';
        }

        $id('gz-stop').style.display = active ? '' : 'none';
        $id('gz-again').style.display = active ? 'none' : '';
        $id('gz-bg').innerHTML = active ? '<i class="fas fa-moon me-1"></i> Run in background' : '<i class="fas fa-check me-1"></i> Close';
        $id('gz-hint').textContent = active
            ? '💡 You can close this window. The push keeps running in the background and the button turns purple while it works.'
            : '💡 Tap a channel to see its SKUs. Failed SKUs show why right under them.';

        const body = $id('gz-body');
        const ph = body.querySelector('.gz-empty');
        if (ph && (run.channels || []).length) ph.remove();
        (run.channels || []).forEach((ch, i) => renderChannel(ch, i, run));
    }

    function confetti() {
        const bits = ['🎉', '✨', '💜', '💖', '⚡', '🔥', '✅', '🚀'];
        for (let i = 0; i < 46; i++) {
            const e = document.createElement('span');
            e.className = 'gz-confetti';
            e.textContent = bits[i % bits.length];
            e.style.left = Math.random() * 100 + 'vw';
            e.style.animationDuration = 2.2 + Math.random() * 2.2 + 's';
            e.style.animationDelay = Math.random() * 0.8 + 's';
            e.style.fontSize = 16 + Math.random() * 18 + 'px';
            document.body.appendChild(e);
            setTimeout(() => e.remove(), 5500);
        }
    }

    function refreshTable(force) {
        if (typeof table === 'undefined' || !table || typeof table.replaceData !== 'function') return;
        if (!force && Date.now() - S.lastTableRefresh < 15000) return;
        S.lastTableRefresh = Date.now();
        try { table.replaceData(); } catch (e) { /* ignore */ }
    }

    function onRun(run, now) {
        if (now) S.offset = now - Date.now() / 1000;
        if (!run && S.run && S.open) {
            // the server has no saved run any more: say so instead of showing an old state forever
            const warn = $id('gz-warn');
            warn.style.display = 'block';
            warn.textContent = '⚠️ The server lost this run (its saved state is gone). Press "Run again".';
            S.run = Object.assign({}, S.run, { stalled: true });
            render();
            warn.style.display = 'block';
            warn.textContent = '⚠️ The server lost this run (its saved state is gone). Press "Run again".';
            return;
        }
        const prevActive = S.wasActive;
        S.run = run || null;
        const active = isActive(S.run);
        S.wasActive = active;
        render();
        if (active) refreshTable(false);
        if (prevActive && !active && S.run) {
            refreshTable(true);
            const c = counts(S.run);
            if (S.open && S.run.status === 'done' && c.bad === 0 && S.celebrated !== S.run.id) {
                S.celebrated = S.run.id;
                confetti();
            }
        }
        schedule();
    }

    function poll() {
        api(URL_STATUS).then((d) => { if (d && d.success) onRun(d.run, d.now); else schedule(); }).catch(schedule);
    }

    function schedule() {
        clearTimeout(S.timer);
        const active = isActive(S.run);
        if (!active && !S.open) return;
        S.timer = setTimeout(poll, S.open ? 1500 : 6000);
    }

    function openModal() {
        S.open = true;
        $id('gz-overlay').classList.add('gz-open');
        document.body.style.overflow = 'hidden';
        render();
        poll();
        clearInterval(S.tick);
        S.tick = setInterval(renderTime, 1000);
    }

    function closeModal() {
        S.open = false;
        $id('gz-overlay').classList.remove('gz-open');
        document.body.style.overflow = '';
        clearInterval(S.tick);
        schedule();
    }

    function startRun() {
        const btn = $id('gz-push-btn');
        btn.disabled = true;
        // fresh list for a new run
        $id('gz-body').innerHTML = '<div class="gz-empty"><span class="gz-big">🛰️</span>Warming up the engines…</div>';
        S.expanded.clear(); S.touched.clear(); S.lastRunning = null;
        api(URL_START, 'POST').then((d) => {
            btn.disabled = false;
            if (!d || !d.success) {
                alert((d && d.message) || 'Could not start the push.');
                if (S.run) { $id('gz-body').innerHTML = ''; render(); }
                return;
            }
            onRun(d.run, null);
            openModal();
        }).catch((e) => { btn.disabled = false; alert('Could not start the push: ' + e); });
    }

    $id('gz-push-btn').addEventListener('click', () => {
        if (isActive(S.run)) { openModal(); return; }
        startRun();
    });
    const lastBtn = document.createElement('button');
    lastBtn.type = 'button'; lastBtn.id = 'gz-last-btn';
    lastBtn.className = 'btn btn-outline-secondary btn-sm flex-shrink-0 d-none';
    lastBtn.innerHTML = '<i class="fas fa-clock-rotate-left me-1"></i>Last run';
    lastBtn.addEventListener('click', openModal);
    $id('gz-push-btn').insertAdjacentElement('afterend', lastBtn);

    $id('gz-close').addEventListener('click', closeModal);
    $id('gz-bg').addEventListener('click', closeModal);
    $id('gz-again').addEventListener('click', startRun);
    $id('gz-stop').addEventListener('click', () => {
        if (!confirm('Stop after the SKUs being sent right now? Channels not reached yet will be skipped.')) return;
        api(URL_CANCEL, 'POST').then(poll);
    });
    $id('gz-overlay').addEventListener('mousedown', (e) => { if (e.target === $id('gz-overlay')) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && S.open) closeModal(); });

    poll();
})();
</script>
@endsection
