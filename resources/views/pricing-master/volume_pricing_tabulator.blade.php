@extends('layouts.vertical', ['title' => 'Volume Pricing', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #vpt-filter-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .35rem; }
        #vpt-filter-bar .form-control, #vpt-filter-bar .form-select { height: 31px; font-size: 12px; }
        #vpt-filter-bar input[type=text] { flex: 1 1 140px; min-width: 110px; max-width: 200px; width: auto; }
        #vpt-filter-bar .form-select { flex: 0 0 auto; width: auto; }
        #vpt-filter-bar .vp-stat { flex: 0 0 auto; display: inline-flex; align-items: center; gap: 4px; color: #fff; font-size: 12px; font-weight: 700; padding: .25rem .4rem; border-radius: 6px; white-space: nowrap; }
        #vpt-filter-bar .vp-stat.skus { background: #4f46e5; }
        #vpt-filter-bar .vp-stat.ruled { background: #059669; }
        #vpt-filter-bar .vp-stat.rules { background: #d97706; }
        #vpt-filter-bar .vp-stat.qty { background: #0284c7; }
        #vpt-filter-bar .vp-btn { height: 31px; padding: 0 .45rem; border-radius: 6px; font-size: 12px; gap: .25rem; flex: 0 0 auto; }
        #vpt-filter-bar .vp-btn.plain { background: #fff; color: #0f172a; border: 1px solid #e2e8f0; }
        #vpt-filter-bar .vp-btn.primary { background: #4f46e5; color: #fff; }
        #vpt-filter-bar #vpt-rows-badge { font-size: 12px; font-weight: 700; padding: .25rem .4rem; }
        #vpt-status { flex: 0 1 auto; max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; }
        #vpt-table { min-height: 0; }
        /* SPRICE $ column: input + ✓ + GPFT / GROI / NPFT / NROI (same look as /price-increase) */
        .pi-box-wrap { display: flex; align-items: center; gap: 4px; flex-wrap: nowrap; white-space: nowrap; }
        .pi-box-wrap .pi-box-input { width: 78px; min-width: 78px; height: 28px; font-size: 13px; font-weight: 600; padding: 2px 6px; }
        .pi-box-wrap .pi-box-input,
        .pi-box-wrap .pi-box-input:hover,
        .pi-box-wrap .pi-box-input:focus,
        .pi-box-wrap .pi-box-input:focus-visible { border: 0 !important; outline: none !important; box-shadow: none !important; background: transparent !important; }
        .pi-box-wrap .pi-box-go { height: 28px; width: 30px; padding: 0; line-height: 1; flex: 0 0 auto; }
        .pi-box-wrap .pi-box-chips { display: inline-flex; align-items: center; gap: 3px; margin-left: 4px; padding-left: 6px; border-left: 1px solid #cbd5e1; }
        .pi-box-wrap .pi-box-chip { display: inline-flex; align-items: center; gap: 3px; height: 26px; padding: 0 5px; background: #fff; border: 1px solid #ced4da; border-radius: 6px; font-size: 11px; font-weight: 700; }
        .pi-box-wrap .pi-box-lbl { font-size: 9px; font-weight: 700; color: #64748b; }
        .vpt-toast { position: fixed; right: 16px; bottom: 16px; z-index: 20000; min-width: 240px; padding: 8px 12px; border-radius: 8px; color: #fff; font-size: 13px; box-shadow: 0 6px 20px rgba(0,0,0,.2); }
        .vpt-toast.ok { background: #198754; }
        .vpt-toast.err { background: #dc3545; }

        /* ================= Next-gen shell ================= */
        :root { --vp-ink: #0f172a; --vp-mute: #64748b; --vp-line: #e2e8f0; --vp-brand: #6366f1; --vp-brand2: #8b5cf6; --vp-s1: #0ea5e9; --vp-s2: #8b5cf6; --vp-s3: #f59e0b; }
        .vp-hero { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; padding: 18px 22px; margin-bottom: 14px; border-radius: 18px; color: #fff;
            background: radial-gradient(1200px 300px at 90% -40%, rgba(255,255,255,.22), transparent 60%), linear-gradient(120deg, #4338ca 0%, #7c3aed 55%, #db2777 120%);
            box-shadow: 0 14px 34px rgba(79, 70, 229, .28); }
        .vp-hero h2 { margin: 0; font-size: 21px; font-weight: 700; letter-spacing: -.01em; color: #fff; }
        .vp-hero p { margin: 2px 0 0; font-size: 12.5px; opacity: .85; }
        .vp-hero-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .vp-btn { display: inline-flex; align-items: center; gap: 8px; height: 38px; padding: 0 16px; border-radius: 12px; border: 1px solid transparent; font-size: 13px; font-weight: 600; cursor: pointer; transition: transform .15s, box-shadow .15s, background .15s; }
        .vp-btn:hover { transform: translateY(-1px); }
        .vp-btn.primary { background: #fff; color: #4338ca; box-shadow: 0 6px 16px rgba(15, 23, 42, .18); }
        .vp-btn.ghost { background: rgba(255,255,255,.14); color: #fff; border-color: rgba(255,255,255,.35); backdrop-filter: blur(6px); }
        .vp-btn.ghost:hover { background: rgba(255,255,255,.24); }
        .vp-btn.solid { background: linear-gradient(120deg, var(--vp-brand), var(--vp-brand2)); color: #fff; box-shadow: 0 8px 18px rgba(99,102,241,.35); }
        .vp-btn.plain { background: #fff; color: var(--vp-ink); border-color: var(--vp-line); }
        .vp-btn.sm { height: 30px; padding: 0 12px; font-size: 12px; border-radius: 9px; }
        .vp-count { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 10px; background: #fff; color: #4338ca; font-size: 11px; font-weight: 700; }

        .vp-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 14px; }
        .vp-kpi { background: #fff; border: 1px solid var(--vp-line); border-radius: 16px; padding: 12px 16px; box-shadow: 0 2px 10px rgba(15,23,42,.04); position: relative; overflow: hidden; }
        .vp-kpi::after { content: ''; position: absolute; right: -18px; top: -18px; width: 70px; height: 70px; border-radius: 50%; background: var(--vp-tint, rgba(99,102,241,.12)); }
        .vp-kpi .lbl { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--vp-mute); }
        .vp-kpi .val { font-size: 24px; font-weight: 700; color: var(--vp-ink); line-height: 1.15; }
        .vp-kpi .sub { font-size: 11px; color: var(--vp-mute); }

        #vpt-card { border: 1px solid var(--vp-line); border-radius: 18px; overflow: hidden; box-shadow: 0 6px 24px rgba(15,23,42,.06); }
        #vpt-filter-bar .form-control, #vpt-filter-bar .form-select { border-radius: 10px; border-color: var(--vp-line); background-color: #f8fafc; }
        #vpt-filter-bar .form-control:focus, #vpt-filter-bar .form-select:focus { border-color: var(--vp-brand); box-shadow: 0 0 0 3px rgba(99,102,241,.15); background-color: #fff; }
        #vpt-table.tabulator { border: 0; background: #fff; font-size: 13px; }
        #vpt-table .tabulator-header { background: #f8fafc; border-bottom: 1px solid var(--vp-line); }
        #vpt-table .tabulator-header .tabulator-col { background: transparent; border-right: 1px solid #eef2f7; }
        #vpt-table .tabulator-header .tabulator-col .tabulator-col-content { padding: 8px 8px; }
        #vpt-table .tabulator-header .tabulator-col-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #475569; }
        #vpt-table .tabulator-row { border-bottom: 1px solid #f1f5f9; background: #fff; }
        #vpt-table .tabulator-row.tabulator-row-even { background: #fff; }
        #vpt-table .tabulator-row:hover { background: #f5f3ff; }
        #vpt-table .tabulator-row .tabulator-cell { border-right: 1px solid #f8fafc; }
        #vpt-table .tabulator-footer { background: #f8fafc; border-top: 1px solid var(--vp-line); }

        /* slab sub rows */
        #vpt-table .tabulator-row.vp-slab-row { background: linear-gradient(90deg, rgba(99,102,241,.07), rgba(99,102,241,.02) 40%, #fff); min-height: 44px; }
        #vpt-table .tabulator-row.vp-slab-row:hover { background: linear-gradient(90deg, rgba(99,102,241,.13), rgba(99,102,241,.04) 40%, #fff); }
        #vpt-table .tabulator-row.vp-slab-row.vp-blocked { background: repeating-linear-gradient(135deg, #f8fafc, #f8fafc 8px, #f1f5f9 8px, #f1f5f9 16px); opacity: .8; }
        #vpt-table .tabulator-row.vp-slab-row .tabulator-cell { border-right-color: transparent; }
        .vp-tg { font-size: 10px; color: var(--vp-brand); transition: transform .15s; display: inline-block; width: 14px; text-align: center; }
        .vp-pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; color: #fff; white-space: nowrap; }
        .vp-pill i { width: 7px; height: 7px; border-radius: 50%; background: rgba(255,255,255,.85); }
        .vp-pill.s1 { background: var(--vp-s1); } .vp-pill.s2 { background: var(--vp-s2); } .vp-pill.s3 { background: var(--vp-s3); } .vp-pill.off { background: #94a3b8; }
        .vp-off { display: inline-block; padding: 2px 9px; border-radius: 8px; font-size: 12px; font-weight: 800; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .vp-rulechip { display: inline-flex; align-items: center; gap: 5px; max-width: 170px; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .vp-muted { color: #94a3b8; }
        .vp-qty { font-weight: 700; color: var(--vp-ink); }
        .vp-ship { display: flex; flex-direction: column; gap: 3px; width: 100%; }
        .vp-ship .t { font-size: 11px; font-weight: 600; color: #334155; }
        .vp-bar { height: 5px; border-radius: 3px; background: #e2e8f0; overflow: hidden; }
        .vp-bar i { display: block; height: 100%; border-radius: 3px; background: linear-gradient(90deg, #34d399, #f59e0b); }
        .vp-unit { font-size: 14px; font-weight: 700; color: var(--vp-ink); min-width: 78px; }
        .vp-unit small { display: block; font-size: 10px; font-weight: 500; color: var(--vp-mute); }
        .vp-slab-price { display: flex; align-items: center; gap: 4px; white-space: nowrap; }
        .vp-warn { font-size: 11px; color: #b45309; font-weight: 600; }

        /* rules drawer */
        .vp-overlay { position: fixed; inset: 0; z-index: 18990; background: rgba(15,23,42,.45); backdrop-filter: blur(3px); opacity: 0; pointer-events: none; transition: opacity .2s; }
        .vp-overlay.open { opacity: 1; pointer-events: auto; }
        .vp-drawer { position: fixed; top: 0; right: 0; bottom: 0; z-index: 19000; width: min(560px, 100vw); display: flex; flex-direction: column; background: #f8fafc; box-shadow: -20px 0 50px rgba(15,23,42,.25); transform: translateX(104%); transition: transform .28s cubic-bezier(.2,.8,.2,1); border-radius: 22px 0 0 22px; }
        .vp-drawer.open { transform: none; }
        .vp-d-head { padding: 18px 22px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px; background: #fff; border-radius: 22px 0 0 0; border-bottom: 1px solid var(--vp-line); }
        .vp-d-head h3 { margin: 0; font-size: 17px; font-weight: 700; color: var(--vp-ink); }
        .vp-d-head p { margin: 0; font-size: 12px; color: var(--vp-mute); }
        .vp-x { width: 34px; height: 34px; border-radius: 10px; border: 1px solid var(--vp-line); background: #fff; color: var(--vp-mute); cursor: pointer; }
        .vp-d-body { flex: 1; overflow-y: auto; padding: 16px 22px; }
        .vp-d-foot { padding: 12px 22px; background: #fff; border-top: 1px solid var(--vp-line); display: flex; justify-content: space-between; gap: 10px; }
        .vp-empty { text-align: center; padding: 40px 10px; color: var(--vp-mute); }
        .vp-empty i { font-size: 34px; color: #c7d2fe; margin-bottom: 10px; display: block; }

        .vp-rule-card { background: #fff; border: 1px solid var(--vp-line); border-radius: 16px; padding: 14px 16px; margin-bottom: 12px; box-shadow: 0 2px 10px rgba(15,23,42,.04); transition: box-shadow .15s, border-color .15s; }
        .vp-rule-card:hover { box-shadow: 0 8px 22px rgba(99,102,241,.14); border-color: #c7d2fe; }
        .vp-rule-card.inactive { opacity: .6; }
        .vp-rule-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
        .vp-rule-top b { font-size: 14.5px; color: var(--vp-ink); }
        .vp-pri { margin-left: 6px; font-size: 10px; font-weight: 700; padding: 1px 7px; border-radius: 6px; background: #f1f5f9; color: var(--vp-mute); }
        .vp-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
        .vp-chip { padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; background: #f1f5f9; color: #334155; }
        .vp-chip.s1 { background: #e0f2fe; color: #0369a1; } .vp-chip.s2 { background: #ede9fe; color: #6d28d9; } .vp-chip.s3 { background: #fef3c7; color: #b45309; }
        .vp-rule-foot { display: flex; justify-content: space-between; align-items: center; margin-top: 10px; font-size: 11.5px; color: var(--vp-mute); }
        .vp-icon-btn { border: 0; background: #f1f5f9; width: 30px; height: 30px; border-radius: 9px; color: #475569; cursor: pointer; }
        .vp-icon-btn:hover { background: #e0e7ff; color: #4338ca; }
        .vp-icon-btn.del:hover { background: #fee2e2; color: #b91c1c; }
        .vp-switch { position: relative; display: inline-block; width: 38px; height: 22px; margin: 0; }
        .vp-switch input { opacity: 0; width: 0; height: 0; }
        .vp-switch span { position: absolute; inset: 0; background: #cbd5e1; border-radius: 22px; cursor: pointer; transition: .2s; }
        .vp-switch span::before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; top: 3px; border-radius: 50%; background: #fff; transition: .2s; box-shadow: 0 1px 3px rgba(0,0,0,.3); }
        .vp-switch input:checked + span { background: linear-gradient(120deg, var(--vp-brand), var(--vp-brand2)); }
        .vp-switch input:checked + span::before { transform: translateX(16px); }

        .vp-sec { background: #fff; border: 1px solid var(--vp-line); border-radius: 16px; padding: 14px 16px; margin-bottom: 12px; }
        .vp-sec h4 { margin: 0 0 10px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--vp-mute); }
        .vp-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .vp-grid .full { grid-column: 1 / -1; }
        .vp-f label { display: block; font-size: 11.5px; font-weight: 600; color: #334155; margin-bottom: 3px; }
        .vp-f input[type=text], .vp-f input[type=number] { width: 100%; height: 36px; padding: 0 10px; border: 1px solid var(--vp-line); border-radius: 10px; background: #f8fafc; font-size: 13px; }
        .vp-f input:focus { outline: none; border-color: var(--vp-brand); box-shadow: 0 0 0 3px rgba(99,102,241,.15); background: #fff; }
        .vp-f .hint { font-size: 10.5px; color: var(--vp-mute); margin-top: 2px; }
        .vp-slab-edit { display: grid; grid-template-columns: 74px 1fr 1fr 34px; gap: 8px; align-items: end; padding: 8px 0; border-bottom: 1px dashed var(--vp-line); }
        .vp-slab-edit:last-of-type { border-bottom: 0; }
        .vp-prev-bar { position: relative; display: flex; height: 30px; border-radius: 9px; overflow: hidden; background: repeating-linear-gradient(135deg, #fee2e2, #fee2e2 6px, #fef2f2 6px, #fef2f2 12px); border: 1px solid var(--vp-line); }
        .vp-prev-bar div { display: flex; align-items: center; justify-content: center; font-size: 10.5px; font-weight: 700; color: #fff; overflow: hidden; white-space: nowrap; }
        .vp-prev-scale { display: flex; justify-content: space-between; font-size: 10px; color: var(--vp-mute); margin-top: 3px; }
        .vp-prev-row { display: flex; justify-content: space-between; align-items: center; font-size: 12px; padding: 5px 0; border-bottom: 1px solid #f1f5f9; }
        .vp-prev-row:last-child { border-bottom: 0; }
        .vp-err { color: #b91c1c; font-size: 12px; font-weight: 600; margin-top: 8px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Volume Pricing',
        'sub_title' => 'Volume slabs per SKU',
    ])

    <div class="card shadow-sm" id="vpt-card">
        <div class="card-body py-2">
            <div id="vpt-filter-bar" title="Up to 3 quantity slabs per SKU. Every shipment stays within 20 LB.">
                <span class="vp-stat skus" title="SKUs shown after filters">SKUs <b id="vp-k-skus">0</b></span>
                <span class="vp-stat ruled" title="SKUs with a rule">Ruled <b id="vp-k-ruled">0</b> <span id="vp-k-ruled-sub"></span></span>
                <span class="vp-stat rules" title="Active rules. First match by priority wins.">Rules <b id="vp-k-rules">0</b></span>
                <span class="vp-stat qty" title="Average max quantity within the 20 LB cap">Avg qty <b id="vp-k-qty">-</b></span>
                <button type="button" class="vp-btn plain" id="vp-open-rules" title="Volume Rules" aria-label="Volume Rules"><i class="fas fa-sliders-h"></i> <span class="vp-count" id="vp-rules-count">0</span></button>
                <button type="button" class="vp-btn primary" id="vp-new-rule" title="Create Rule" aria-label="Create Rule"><i class="fas fa-plus"></i></button>
                <input type="text" id="vpt-parent-search" class="form-control form-control-sm" placeholder="Search Parent..." title="Search Parent">
                <input type="text" id="vpt-sku-search" class="form-control form-control-sm" placeholder="Search SKU..." title="Search SKU">
                <select id="vpt-inv-filter" class="form-select form-select-sm" title="Inventory">
                    <option value="all">INV: All</option>
                    <option value="gt0" selected>INV: &gt; 0</option>
                    <option value="zero">INV: 0</option>
                    <option value="1to10">INV: 1–10</option>
                    <option value="11to50">INV: 11–50</option>
                    <option value="gt50">INV: 50+</option>
                </select>
                <select id="vpt-dil-filter" class="form-select form-select-sm" title="Dil = OV L30 ÷ INV">
                    <option value="all">Dil: All</option>
                    <option value="zero">Dil: 0%</option>
                    <option value="lt25">Dil: 1–24%</option>
                    <option value="25to50">Dil: 25–49%</option>
                    <option value="gte50">Dil: 50%+</option>
                </select>
                <select id="vpt-rule-filter" class="form-select form-select-sm" title="Rule">
                    <option value="all">Rule: All</option>
                    <option value="with">Rule: With rule</option>
                    <option value="without">Rule: No rule</option>
                </select>
                <button type="button" class="vp-btn plain" id="vp-expand-all" title="Show every slab sub-row" aria-label="Expand"><i class="fas fa-angle-double-down"></i></button>
                <button type="button" class="vp-btn plain" id="vp-collapse-all" title="Hide slab sub-rows" aria-label="Collapse"><i class="fas fa-angle-double-up"></i></button>
                <span class="badge bg-dark" id="vpt-rows-badge">Rows: 0</span>
                <span class="small text-muted" id="vpt-status">Loading…</span>
            </div>
            <div id="vpt-table"></div>
        </div>
    </div>

    <div class="vp-overlay" id="vp-overlay"></div>
    <aside class="vp-drawer" id="vp-drawer" aria-hidden="true">
        <div class="vp-d-head">
            <div><h3 id="vp-d-title">Volume Rules</h3><p id="vp-d-sub">Rules pick SKUs and give up to 3 quantity slabs.</p></div>
            <button type="button" class="vp-x" id="vp-d-close" aria-label="Close"><i class="fas fa-times"></i></button>
        </div>
        <div class="vp-d-body" id="vp-d-body"></div>
        <div class="vp-d-foot" id="vp-d-foot"></div>
    </aside>
<script>
    // Columns box headers for this page: Basic, Price, Discounts (volume rule and slab size), Other.
    window.TCB_CONFIG = {
        groups: [
            { key: 'basic', label: 'Basic' },
            { key: 'price', label: 'Price' },
            { key: 'discounts', label: 'Discounts' },
            { key: 'other', label: 'Other' }
        ],
        classify: function (field) {
            if (field === 'parent' || field === 'sku') return 'basic';
            if (field === 'box_sprice') return 'price';
            if (field === 'rule_name' || field === 'max_qty') return 'discounts';
            return 'other';
        }
    };
</script>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const DATA_URL = @json(route('volume.pricing.data'));
            const status = document.getElementById('vpt-status');
            const badge = document.getElementById('vpt-rows-badge');

            function num(v) {
                const n = Number(v);
                return isFinite(n) ? n : 0;
            }

            // Dil = OV L30 ÷ INV, same as the eBay volume pricing page.
            function dil(d) {
                const inv = num(d && d.inv);
                return inv > 0 ? (num(d.ov_l30) / inv) * 100 : 0;
            }

            const table = new Tabulator('#vpt-table', {
                data: [],
                layout: 'fitDataStretch',
                height: 'calc(100vh - 160px)',
                placeholder: 'Loading rows…',
                pagination: true,
                paginationMode: 'local',
                paginationSize: 100,
                paginationCounter: 'rows',
                // Slab sub-rows: each SKU's `slabs` array is its child rows
                dataTree: true,
                dataTreeChildField: 'slabs',
                dataTreeStartExpanded: true,
                dataTreeElementColumn: 'sku',
                dataTreeFilter: false,
                dataTreeSort: false,
                dataTreeBranchElement: false,
                dataTreeChildIndent: 16,
                dataTreeExpandElement: '<i class="fas fa-chevron-right vp-tg"></i>',
                dataTreeCollapseElement: '<i class="fas fa-chevron-down vp-tg"></i>',
                rowFormatter: function(row) {
                    const el = row.getElement();
                    const d = row.getData() || {};
                    el.classList.toggle('vp-slab-row', !!d._slab);
                    el.classList.toggle('vp-blocked', !!(d._slab && d.blocked));
                },
                columnDefaults: { headerSort: true, resizable: true, vertAlign: 'middle' },
                columns: [
                    { title: 'Parent', field: 'parent', width: 160, frozen: true, headerFilter: 'input', cssClass: 'text-primary',
                        formatter: function(cell) { return isSlab(cell.getData()) ? '' : esc(cell.getValue()); } },
                    { title: 'SKU', field: 'sku', width: 220, frozen: true, headerFilter: 'input', cssClass: 'fw-bold text-primary',
                        formatter: function(cell) {
                            const d = cell.getData() || {};
                            if (!isSlab(d)) return esc(cell.getValue());
                            const cls = d.blocked ? 'off' : 's' + d.slab_no;
                            return '<span class="vp-pill ' + cls + '"><i></i>Slab ' + d.slab_no + '</span>';
                        } },
                    { title: 'INV', field: 'inv', hozAlign: 'center', width: 80, sorter: 'number',
                        formatter: function(cell) { return isSlab(cell.getData()) ? '' : Math.round(num(cell.getValue())); } },
                    { title: 'Dil', field: 'dil', hozAlign: 'center', width: 80,
                        headerTooltip: 'Dil = OV L30 ÷ INV',
                        sorter: function(a, b, aRow, bRow) { return dil(aRow.getData()) - dil(bRow.getData()); },
                        formatter: function(cell) {
                            if (isSlab(cell.getData())) return '';
                            const v = dil(cell.getRow().getData());
                            let color = '#6c757d';
                            if (v > 0 && v < 25) color = '#a00211';
                            else if (v >= 25 && v < 50) color = '#28a745';
                            else if (v >= 50) color = '#e83e8c';
                            return '<span style="color:' + color + ';font-weight:600;">' + Math.round(v) + '%</span>';
                        } },
                    { title: 'OV L30', field: 'ov_l30', hozAlign: 'center', width: 90, sorter: 'number',
                        formatter: function(cell) { return isSlab(cell.getData()) ? '' : Math.round(num(cell.getValue())); } },
                    { title: 'Weight', field: 'weight_lb', hozAlign: 'center', width: 150,
                        headerTooltip: 'Item WT ACT from Shipping Master (below 1 lb shown in OZ). On slab rows: total shipment weight vs the rule cap.',
                        sorter: function(a, b) { return num(a) - num(b); },
                        formatter: function(cell) {
                            const d = cell.getData() || {};
                            if (isSlab(d)) {
                                const par = parentData(cell.getRow());
                                const cap = num(par && par.rule_cap_lb) || 20;
                                if (d.blocked) return '<span class="vp-warn">Over ' + cap + ' LB</span>';
                                const a = num(d.ship_lb_from), b = num(d.ship_lb_to);
                                const txt = (a === b ? a.toFixed(1) : a.toFixed(1) + ' – ' + b.toFixed(1)) + ' LB';
                                return '<div class="vp-ship"><span class="t">' + txt + '</span><span class="vp-bar"><i style="width:' + Math.min(100, (b / cap) * 100).toFixed(0) + '%"></i></span></div>';
                            }
                            return fmtWeight(parseFloat(cell.getValue()));
                        } },
                    { title: 'Max Qty', field: 'max_qty', hozAlign: 'center', width: 110, sorter: 'number',
                        headerTooltip: 'Most pieces that fit in one shipment under the rule cap (20 LB max). On slab rows: the quantity range of that slab.',
                        formatter: function(cell) {
                            const d = cell.getData() || {};
                            if (isSlab(d)) {
                                if (d.blocked) return '<span class="vp-muted">' + d.qty_from + '+ pcs</span>';
                                if (d.open_ended) {
                                    return '<span class="vp-qty" title="' + d.qty_from + ' and any quantity above, up to ' + d.qty_to + ' pcs (shipment cap)">' + d.qty_from + '+</span> <span class="vp-muted">pcs</span>';
                                }
                                return '<span class="vp-qty">' + (d.qty_from === d.qty_to ? d.qty_from : d.qty_from + '–' + d.qty_to) + '</span> <span class="vp-muted">pcs</span>';
                            }
                            if (!d.rule_id) return '<span class="vp-muted">-</span>';
                            return d.max_qty > 0 ? '<span class="vp-qty">' + d.max_qty + '</span> <span class="vp-muted">pcs</span>' : '<span class="vp-warn">none</span>';
                        } },
                    { title: 'Rule / Off', field: 'rule_name', hozAlign: 'center', width: 150, headerFilter: 'input',
                        headerTooltip: 'The rule that applies to this SKU. On slab rows: the discount off the SPRICE $.',
                        formatter: function(cell) {
                            const d = cell.getData() || {};
                            if (isSlab(d)) return d.blocked ? '<span class="vp-muted">n/a</span>' : '<span class="vp-off">−' + trimNum(d.pct) + '%</span>';
                            return d.rule_name ? '<span class="vp-rulechip" title="' + esc(d.rule_name) + '"><i class="fas fa-bolt"></i>' + esc(d.rule_name) + '</span>' : '<span class="vp-muted">-</span>';
                        } },
                    { title: 'SPRICE $', field: 'box_sprice', hozAlign: 'left', headerSort: false, minWidth: 430, width: 440,
                        headerTooltip: 'Type a price and press ✓ (or Enter) to fill every channel by its column rule, save and push (Push All) — same as /price-increase. GPFT / GROI / NPFT / NROI = Amazon percentages on that price. Slab rows show the volume price per unit.',
                        formatter: function(cell) {
                            return isSlab(cell.getData()) ? slabPriceEl(cell) : spriceCellEl(cell);
                        } },
                ],
            });

            // ==================== slab helpers ====================
            function isSlab(d) { return !!(d && d._slab); }
            function esc(s) {
                return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }
            function trimNum(n) { return String(Math.round(num(n) * 10) / 10); }
            function fmtWeight(lb) {
                if (!isFinite(lb) || lb <= 0) return '<span class="vp-muted">-</span>';
                if (lb < 1) return (Math.round(lb * 16 * 10) / 10).toFixed(1) + ' OZ';
                return lb.toFixed(1) + ' LB';
            }
            function parentData(row) {
                const p = row && row.getTreeParent ? row.getTreeParent() : null;
                return p ? p.getData() : null;
            }
            /** Re-draw only the slab sub-rows of a SKU (after its price changed). */
            function refreshSlabs(row) {
                if (!row || !row.getTreeChildren) return;
                row.getTreeChildren().forEach(function(c) { c.reformat(); });
            }

            /** Slab sub-row: volume price per unit (SPRICE $ less the slab %), total for the slab's smallest qty, and the Amazon % chips. */
            function slabPriceEl(cell) {
                const d = cell.getData() || {};
                const par = parentData(cell.getRow()) || {};
                const wrap = document.createElement('div');
                wrap.className = 'vp-slab-price';
                if (d.blocked) {
                    wrap.innerHTML = '<span class="vp-warn">Slab starts above the shipment cap — not offered for this SKU</span>';
                    return wrap;
                }
                const key = skuKey(par.sku);
                const t = Object.prototype.hasOwnProperty.call(typed, key) ? parseFloat(typed[key]) : NaN;
                const base = t > 0 ? t : savedPrice(par);
                if (!(base > 0)) {
                    wrap.innerHTML = '<span class="vp-muted">Set a SPRICE $ above to price this slab</span>';
                    return wrap;
                }
                const unit = Math.round(base * (1 - num(d.pct) / 100) * 100) / 100;
                wrap.innerHTML = '<span class="vp-unit">$' + unit.toFixed(2) + '<small>per unit &middot; ' + d.qty_from + ' = $' + (unit * d.qty_from).toFixed(2) + '</small></span>'
                    + '<span class="pi-box-chips">' + chipsHtml(unit, par) + '</span>';
                return wrap;
            }

            // ==================== SPRICE $ column ====================
            const typed = {}; // SKU (UPPER) -> text typed and not saved yet

            function toast(msg, type) {
                const el = document.createElement('div');
                el.className = 'vpt-toast ' + (type === 'error' ? 'err' : 'ok');
                el.textContent = msg;
                document.body.appendChild(el);
                setTimeout(function() { el.remove(); }, 3500);
            }
            function skuKey(sku) { return String(sku || '').trim().toUpperCase(); }

            /** The price the box shows: its own saved price, else (never fed) the saved Amazon SPRICE — like /price-increase. */
            function savedPrice(d) {
                const own = parseFloat(d && d.box_sprice);
                if (own > 0) return own;
                const seed = parseFloat(d && d.amazon_sprice);
                return seed > 0 ? seed : 0;
            }

            /** GPFT / GROI / NPFT / NROI of Amazon at this price — same formulas as /price-increase. */
            function metrics(price, d) {
                price = parseFloat(price) || 0;
                const lp = parseFloat(d && d.lp) || 0;
                const ship = parseFloat(d && d.ship) || 0;
                const ads = parseFloat(d && d.amazon_ads) || 0;
                const mAttr = parseFloat(d && d.amazon_margin);
                const margin = isFinite(mAttr) && mAttr > 0 ? mAttr : 0.80;
                if (!(price > 0) || !(lp > 0)) return null;
                const gross = price * 0.80 - ship - lp;
                const gpft = (gross / price) * 100;
                return {
                    price: price, lp: lp, ship: ship, ads: ads, margin: margin,
                    gpft: gpft,
                    groi: (gross / lp) * 100,
                    npft: gpft - ads,
                    nroi: ((price * margin - ship - lp - price * (ads / 100)) / lp) * 100
                };
            }

            function chipsHtml(price, d) {
                const am = metrics(price, d);
                const defs = [['GPFT', am && am.gpft, 'gpft'], ['GROI', am && am.groi, 'groi'],
                              ['NPFT', am && am.npft, 'npft'], ['NROI', am && am.nroi, 'nroi']];
                const title = am
                    ? ('Amazon percentages on $' + am.price.toFixed(2) + ': LP $' + am.lp.toFixed(2) + ', ship $' + am.ship.toFixed(2)
                        + ', Ads ' + am.ads.toFixed(2) + '%, margin ' + Math.round(am.margin * 100) + '%')
                    : 'Enter a price (needs LP) to see GPFT / GROI / NPFT / NROI';
                return defs.map(function(v) {
                    let val = '<span class="text-muted">-</span>';
                    if (am) {
                        val = window.MetricPctColors
                            ? MetricPctColors.htmlFor(v[2], v[1], { decimals: 0, empty: '0%' })
                            : '<span style="color:#dc3545;font-weight:600;">' + Math.round(v[1]) + '%</span>';
                    }
                    return '<span class="pi-box-chip" title="' + title + '"><span class="pi-box-lbl">' + v[0] + '</span>' + val + '</span>';
                }).join('');
            }

            function spriceCellEl(cell) {
                const row = cell.getRow();
                const d = row.getData() || {};
                const key = skuKey(d.sku);
                const saved = savedPrice(d);
                const t = Object.prototype.hasOwnProperty.call(typed, key) ? typed[key] : null;
                const shown = t != null ? t : (saved > 0 ? saved.toFixed(2) : '');

                const wrap = document.createElement('div');
                wrap.className = 'pi-box-wrap';
                wrap.innerHTML =
                    '<input type="number" class="form-control form-control-sm text-end pi-box-input" step="0.01" min="0.01" placeholder="0.00" title="SPRICE $ — press ✓ or Enter to fill every channel, save and push (Push All)">'
                    + '<button type="button" class="btn btn-sm btn-outline-success pi-box-go" title="Push All — fills every channel by its column rule, then saves and pushes them (same as /price-increase SPRICE $ ✓)" aria-label="Push all channels with this SPRICE"><i class="fas fa-check"></i></button>'
                    + '<span class="pi-box-chips"></span>';
                const input = wrap.querySelector('.pi-box-input');
                const btn = wrap.querySelector('.pi-box-go');
                const chips = wrap.querySelector('.pi-box-chips');
                input.value = shown;
                chips.innerHTML = chipsHtml(parseFloat(shown) > 0 ? shown : saved, d);

                ['click', 'mousedown', 'dblclick', 'keyup'].forEach(function(ev) {
                    wrap.addEventListener(ev, function(e) { e.stopPropagation(); });
                });
                input.addEventListener('input', function() {
                    typed[key] = input.value;
                    const p = parseFloat(input.value);
                    chips.innerHTML = chipsHtml(p > 0 ? p : saved, row.getData() || d);
                    refreshSlabs(row);
                });
                input.addEventListener('keydown', function(e) {
                    e.stopPropagation();
                    if (e.key === 'Enter') { e.preventDefault(); saveSprice(row, input, btn); }
                });
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    saveSprice(row, input, btn);
                });
                return wrap;
            }

            // ==================== ✓ = Push All (same as /price-increase) ====================
            // The push engine IS the /price-increase page: it is loaded once in a hidden frame and does exactly what its own
            // SPRICE $ ✓ does — fills every channel by its column rule (B2C = X, B2B/C2C = 0.75 × X, B2B without ship =
            // 0.75 × X − Ship, High Shipping = X + Diff, Doba −25% and never pushed), saves each channel's SPRICE, saves the
            // SPRICE $ box value, and pushes in a tracked server background job (failed pushes are retried hourly + e-mailed).
            let bridgeFrame = null;
            let bridgeReady = false;
            let bridgeWaiters = [];
            const pendingPush = {}; // SKU (UPPER) -> { row, btn, startedAt, price }

            function ensureBridge() {
                return new Promise(function(resolve, reject) {
                    if (bridgeReady) { resolve(); return; }
                    bridgeWaiters.push({ resolve: resolve, reject: reject });
                    if (bridgeFrame) return;
                    bridgeFrame = document.createElement('iframe');
                    bridgeFrame.src = @json(url('/price-increase'));
                    bridgeFrame.setAttribute('aria-hidden', 'true');
                    bridgeFrame.tabIndex = -1;
                    bridgeFrame.style.cssText = 'position:fixed;left:-10000px;top:0;width:1280px;height:800px;border:0;opacity:0;pointer-events:none;';
                    document.body.appendChild(bridgeFrame);
                    setTimeout(function() {
                        if (bridgeReady) return;
                        const w = bridgeWaiters; bridgeWaiters = [];
                        w.forEach(function(x) { x.reject(new Error('The push engine (/price-increase) did not load — try again')); });
                        if (bridgeFrame) { bridgeFrame.remove(); bridgeFrame = null; }
                    }, 120000);
                });
            }

            function setBtnBusy(btn, busy) {
                if (!btn) return;
                btn.disabled = !!busy;
                btn.innerHTML = busy ? '<i class="fas fa-spinner fa-spin"></i>' : '<i class="fas fa-check"></i>';
            }

            /** After the job started: follow the server's tracked pushes of this SKU and report the outcome. */
            function followPush(sku, startedAt) {
                const url = @json(url('/price-push-status')) + '?sku=' + encodeURIComponent(sku);
                let tries = 0;
                (function poll() {
                    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                        .then(function(r) { return r.json(); })
                        .then(function(res) {
                            const rows = Object.values((res && res.rows) || {}).filter(function(r) {
                                return r && r.at && (new Date(r.at).getTime() >= startedAt - 120000);
                            });
                            const waiting = rows.filter(function(r) { return r.status === 'pending' && /^Queued/i.test(String(r.error || '')); });
                            if (waiting.length && ++tries < 400) { setTimeout(poll, 3000); return; }
                            const pushed = rows.filter(function(r) { return r.status === 'pushed'; }).length;
                            const failed = rows.length - pushed - waiting.length;
                            toast(sku + ': pushed ' + pushed + ' channel(s)' + (failed > 0 ? (', ' + failed + ' failed (see Push Pending)') : ''), failed > 0 ? 'error' : 'ok');
                        })
                        .catch(function() { if (++tries < 400) setTimeout(poll, 5000); });
                })();
            }

            window.addEventListener('message', function(ev) {
                if (ev.origin !== window.location.origin) return;
                const m = ev.data;
                if (!m) return;
                if (m.type === 'pi-bridge-ready') {
                    bridgeReady = true;
                    const w = bridgeWaiters; bridgeWaiters = [];
                    w.forEach(function(x) { x.resolve(); });
                    return;
                }
                if (m.type !== 'pi-box-push-result') return;
                const key = skuKey(m.sku);
                const p = pendingPush[key];
                if (!p) return;
                delete pendingPush[key];
                setBtnBusy(p.btn, false);
                if (!m.ok) {
                    toast(m.message || ('Could not push ' + m.sku), 'error');
                    return;
                }
                // The engine saved the SPRICE $ box value too (shared with /price-increase)
                delete typed[key];
                const d = p.row.getData() || {};
                d.box_sprice = p.price;
                p.row.update({ box_sprice: p.price });
                refreshSlabs(p.row);
                toast(m.sku + ': SPRICE $' + p.price.toFixed(2) + ' saved, pushing to all channels…', 'ok');
                followPush(m.sku, p.startedAt);
            });

            /** ✓ / Enter: Push All for this SKU. */
            function saveSprice(row, input, btn) {
                const d = row.getData() || {};
                const sku = String(d.sku || '');
                const price = parseFloat(String(input.value == null ? '' : input.value).replace(/[$,\s]/g, '').replace(',', '.'));
                if (!isFinite(price) || !(price > 0)) {
                    toast('Enter SPRICE $ greater than 0', 'error');
                    input.focus();
                    return;
                }
                if (!sku) return;
                const key = skuKey(sku);
                if (pendingPush[key]) { toast('A push for ' + sku + ' is still being prepared', 'error'); return; }
                const value = Math.max(0.01, +price.toFixed(2));
                pendingPush[key] = { row: row, btn: btn, startedAt: Date.now(), price: value };
                setBtnBusy(btn, true);
                if (!bridgeReady) toast('Loading the push engine (/price-increase) — the first push can take a moment…', 'ok');

                ensureBridge().then(function() {
                    bridgeFrame.contentWindow.postMessage({
                        type: 'pi-box-push', sku: sku, price: value,
                        data: { inventory: num(d.inv), overall_l30: num(d.ov_l30), dil_percent: dil(d), image_path: '' }
                    }, window.location.origin);
                }).catch(function(err) {
                    delete pendingPush[key];
                    setBtnBusy(btn, false);
                    toast((err && err.message) || 'Could not start the push', 'error');
                });
            }

            function applySearch() {
                const parent = document.getElementById('vpt-parent-search').value.trim().toLowerCase();
                const sku = document.getElementById('vpt-sku-search').value.trim().toLowerCase();
                const mode = dilSelect.value;
                const invMode = invSelect.value;
                const ruleMode = ruleSelect.value;
                table.setFilter(function(d) {
                    if (ruleMode === 'with' && !d.rule_id) return false;
                    if (ruleMode === 'without' && d.rule_id) return false;
                    if (parent && String(d.parent || '').toLowerCase().indexOf(parent) === -1) return false;
                    if (sku && String(d.sku || '').toLowerCase().indexOf(sku) === -1) return false;

                    const inv = Math.round(num(d.inv));
                    if (invMode === 'gt0' && !(inv > 0)) return false;
                    if (invMode === 'zero' && inv !== 0) return false;
                    if (invMode === '1to10' && !(inv >= 1 && inv <= 10)) return false;
                    if (invMode === '11to50' && !(inv >= 11 && inv <= 50)) return false;
                    if (invMode === 'gt50' && !(inv > 50)) return false;

                    const v = Math.round(dil(d));
                    if (mode === 'zero' && v !== 0) return false;
                    if (mode === 'lt25' && !(v >= 1 && v < 25)) return false;
                    if (mode === '25to50' && !(v >= 25 && v < 50)) return false;
                    if (mode === 'gte50' && v < 50) return false;
                    return true;
                });
                badge.textContent = 'Rows: ' + table.getDataCount('active');
                updateKpis();
            }
            const dilSelect = document.getElementById('vpt-dil-filter');
            const invSelect = document.getElementById('vpt-inv-filter');
            const ruleSelect = document.getElementById('vpt-rule-filter');
            invSelect.addEventListener('change', applySearch);
            ruleSelect.addEventListener('change', applySearch);
            document.getElementById('vpt-parent-search').addEventListener('input', applySearch);
            document.getElementById('vpt-sku-search').addEventListener('input', applySearch);
            dilSelect.addEventListener('change', applySearch);

            document.getElementById('vp-expand-all').addEventListener('click', function() {
                table.getRows().forEach(function(r) { if (r.getTreeChildren().length) r.treeExpand(); });
            });
            document.getElementById('vp-collapse-all').addEventListener('click', function() {
                table.getRows().forEach(function(r) { if (r.getTreeChildren().length) r.treeCollapse(); });
            });

            // ==================== KPI tiles ====================
            function updateKpis() {
                const shown = table.getData('active');
                const ruled = shown.filter(function(d) { return d.rule_id; });
                const withQty = ruled.filter(function(d) { return num(d.max_qty) > 0; });
                document.getElementById('vp-k-skus').textContent = shown.length;
                document.getElementById('vp-k-ruled').textContent = ruled.length;
                document.getElementById('vp-k-ruled-sub').textContent = shown.length ? Math.round((ruled.length / shown.length) * 100) + '%' : '';
                document.getElementById('vp-k-rules').textContent = rules.filter(function(r) { return r.is_active; }).length;
                document.getElementById('vp-k-qty').textContent = withQty.length
                    ? (withQty.reduce(function(s, d) { return s + num(d.max_qty); }, 0) / withQty.length).toFixed(1)
                    : '-';
                document.getElementById('vp-rules-count').textContent = rules.length;
            }

            // ==================== load data ====================
            let rules = [];
            let allRows = [];
            function loadData() {
                status.textContent = 'Loading…';
                return fetch(DATA_URL, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function(res) {
                    if (!res.ok) throw new Error('Data failed (' + res.status + ')');
                    return res.json();
                }).then(function(payload) {
                    const rows = (payload && payload.data) || [];
                    rules = (payload && payload.rules) || [];
                    // a SKU with no rule has no sub-rows (and no expand arrow)
                    rows.forEach(function(r) { if (!r.slabs || !r.slabs.length) delete r.slabs; });
                    allRows = rows;
                    return table.setData(rows).then(function() {
                        status.textContent = rows.length + ' rows loaded';
                        applySearch(); // the filters (INV > 0 by default) apply to the loaded rows
                    });
                }).catch(function(err) {
                    status.textContent = (err && err.message) || 'Could not load data';
                });
            }

            // ==================== rules drawer ====================
            const drawer = document.getElementById('vp-drawer');
            const overlay = document.getElementById('vp-overlay');
            const dBody = document.getElementById('vp-d-body');
            const dFoot = document.getElementById('vp-d-foot');
            const dTitle = document.getElementById('vp-d-title');
            const dSub = document.getElementById('vp-d-sub');
            const MAX_SLABS = 3;
            const MAX_SHIP = 20;
            const SLAB_COLORS = ['#0ea5e9', '#8b5cf6', '#f59e0b'];
            const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            let draft = null;   // the rule being edited
            let sampleWt = 2;   // preview weight (LB)

            function openDrawer() { drawer.classList.add('open'); overlay.classList.add('open'); drawer.setAttribute('aria-hidden', 'false'); }
            function closeDrawer() { drawer.classList.remove('open'); overlay.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); draft = null; }
            overlay.addEventListener('click', closeDrawer);
            document.getElementById('vp-d-close').addEventListener('click', closeDrawer);
            document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && drawer.classList.contains('open')) closeDrawer(); });
            document.getElementById('vp-open-rules').addEventListener('click', function() { showList(); openDrawer(); });
            document.getElementById('vp-new-rule').addEventListener('click', function() { showEditor(null); openDrawer(); });

            function api(method, url, body) {
                return fetch(url, {
                    method: method,
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: body ? JSON.stringify(body) : undefined
                }).then(function(res) {
                    return res.json().catch(function() { return {}; }).then(function(j) {
                        if (!res.ok || j.success === false) throw new Error(j.message || ('Request failed (' + res.status + ')'));
                        return j;
                    });
                });
            }

            function condChips(c) {
                c = c || {};
                const out = [];
                if (c.weight_min != null || c.weight_max != null) out.push('Weight ' + (c.weight_min != null ? c.weight_min : '0') + '–' + (c.weight_max != null ? c.weight_max : '∞') + ' LB');
                if (c.dil_min != null || c.dil_max != null) out.push('Dil ' + (c.dil_min != null ? c.dil_min : '0') + '–' + (c.dil_max != null ? c.dil_max : '∞') + '%');
                if (c.text) out.push('Matches: ' + c.text);
                return out.length ? out : ['All SKUs'];
            }

            function showList() {
                draft = null;
                dTitle.textContent = 'Volume Rules';
                dSub.textContent = 'First matching active rule (lowest priority number) applies to a SKU.';
                if (!rules.length) {
                    dBody.innerHTML = '<div class="vp-empty"><i class="fas fa-layer-group"></i><b>No rules yet</b><div class="small mt-1">Create a rule to give SKUs up to 3 quantity slabs.</div></div>';
                } else {
                    dBody.innerHTML = rules.map(function(r) {
                        const matched = allRows.filter(function(d) { return d.rule_id === r.id; }).length;
                        const slabs = (r.slabs || []).map(function(s, i) {
                            return '<span class="vp-chip s' + (i + 1) + '">' + s.min_qty + '+ pcs &rarr; −' + trimNum(s.pct) + '%</span>';
                        }).join('');
                        return '<div class="vp-rule-card' + (r.is_active ? '' : ' inactive') + '" data-id="' + r.id + '">'
                            + '<div class="vp-rule-top"><div><b>' + esc(r.name) + '</b><span class="vp-pri">P' + r.priority + '</span></div>'
                            + '<label class="vp-switch" title="Turn rule on / off"><input type="checkbox" data-act="toggle" ' + (r.is_active ? 'checked' : '') + '><span></span></label></div>'
                            + '<div class="vp-chips">' + slabs + '</div>'
                            + '<div class="vp-chips">' + condChips(r.conditions).map(function(t) { return '<span class="vp-chip">' + esc(t) + '</span>'; }).join('') + '</div>'
                            + '<div class="vp-rule-foot"><span>Cap ' + trimNum(r.max_weight_lb) + ' LB per shipment &middot; ' + matched + ' SKU' + (matched === 1 ? '' : 's') + '</span>'
                            + '<span><button type="button" class="vp-icon-btn" data-act="edit" title="Edit"><i class="fas fa-pen"></i></button> '
                            + '<button type="button" class="vp-icon-btn del" data-act="delete" title="Delete"><i class="fas fa-trash"></i></button></span></div></div>';
                    }).join('');
                }
                dFoot.innerHTML = '<span></span><button type="button" class="vp-btn solid" id="vp-f-new"><i class="fas fa-plus"></i> Create Rule</button>';
                document.getElementById('vp-f-new').addEventListener('click', function() { showEditor(null); });
            }

            dBody.addEventListener('click', function(e) {
                const btn = e.target.closest('[data-act]');
                if (!btn) return;
                const card = btn.closest('.vp-rule-card');
                const id = card ? parseInt(card.getAttribute('data-id'), 10) : 0;
                const act = btn.getAttribute('data-act');
                if (act === 'edit') {
                    showEditor(rules.find(function(r) { return r.id === id; }));
                } else if (act === 'delete') {
                    if (!confirm('Delete this rule? SKUs using it lose their slabs.')) return;
                    api('DELETE', @json(url('/volume-pricing/rules')) + '/' + id).then(function() {
                        toast('Rule deleted', 'ok');
                        return loadData().then(showList);
                    }).catch(function(err) { toast(err.message, 'error'); });
                } else if (act === 'rm-slab') {
                    readEditor();
                    draft.slabs.splice(parseInt(btn.getAttribute('data-i'), 10), 1);
                    renderEditor();
                } else if (act === 'add-slab') {
                    readEditor();
                    if (draft.slabs.length < MAX_SLABS) {
                        const last = draft.slabs[draft.slabs.length - 1] || { min_qty: 1, pct: 0 };
                        draft.slabs.push({ min_qty: (parseInt(last.min_qty, 10) || 1) + 2, pct: (parseFloat(last.pct) || 0) + 3 });
                    }
                    renderEditor();
                }
            });
            dBody.addEventListener('change', function(e) {
                if (e.target.getAttribute('data-act') !== 'toggle') return;
                const id = parseInt(e.target.closest('.vp-rule-card').getAttribute('data-id'), 10);
                api('POST', @json(url('/volume-pricing/rules')) + '/' + id + '/toggle').then(function() {
                    return loadData().then(showList);
                }).catch(function(err) { toast(err.message, 'error'); showList(); });
            });
            dBody.addEventListener('input', function(e) {
                if (!draft) return;
                readEditor();
                if (e.target.id === 'vp-e-sample') sampleWt = parseFloat(e.target.value) || 0;
                renderPreview();
            });

            // ---- editor ----
            function showEditor(rule) {
                draft = rule ? JSON.parse(JSON.stringify(rule)) : {
                    id: 0, name: '', is_active: true, priority: 100, max_weight_lb: MAX_SHIP,
                    slabs: [{ min_qty: 2, pct: 5 }, { min_qty: 4, pct: 8 }, { min_qty: 6, pct: 12 }],
                    conditions: { weight_min: null, weight_max: null, dil_min: null, dil_max: null, text: '' }
                };
                draft.conditions = draft.conditions || {};
                dTitle.textContent = rule ? 'Edit Rule' : 'Create Rule';
                dSub.textContent = 'Pick the SKUs, then set up to 3 quantity slabs (shipment max ' + MAX_SHIP + ' LB).';
                renderEditor();
                openDrawer();
            }

            function fld(label, id, val, extra) {
                return '<div class="vp-f"><label for="' + id + '">' + label + '</label><input type="' + ((extra && extra.type) || 'number') + '" id="' + id + '" step="' + ((extra && extra.step) || 'any') + '" value="' + esc(val == null ? '' : val) + '" placeholder="' + ((extra && extra.ph) || '') + '"'
                    + (extra && extra.max ? ' max="' + extra.max + '"' : '') + (extra && extra.min != null ? ' min="' + extra.min + '"' : '') + '>'
                    + (extra && extra.hint ? '<div class="hint">' + extra.hint + '</div>' : '') + '</div>';
            }

            function renderEditor() {
                const c = draft.conditions || {};
                const slabsHtml = draft.slabs.map(function(s, i) {
                    return '<div class="vp-slab-edit">'
                        + '<div><span class="vp-pill s' + (i + 1) + '"><i></i>Slab ' + (i + 1) + '</span></div>'
                        + fld('From qty (pcs) &amp; above', 'vp-e-q' + i, s.min_qty, { step: '1', min: 2, ph: '2', hint: i === draft.slabs.length - 1 ? 'This qty and every qty above it (up to the shipment cap).' : '' })
                        + fld('Discount off SPRICE $ (%)', 'vp-e-p' + i, s.pct, { step: '0.1', min: 0, max: 80, ph: '5' })
                        + (draft.slabs.length > 1 ? '<button type="button" class="vp-icon-btn del" data-act="rm-slab" data-i="' + i + '" title="Remove slab"><i class="fas fa-times"></i></button>' : '<span></span>')
                        + '</div>';
                }).join('');
                dBody.innerHTML =
                    '<div class="vp-sec"><h4>Rule</h4><div class="vp-grid">'
                    + '<div class="vp-f full"><label for="vp-e-name">Rule name</label><input type="text" id="vp-e-name" maxlength="80" value="' + esc(draft.name) + '" placeholder="e.g. Light items — buy more, save more"></div>'
                    + fld('Max shipment weight (LB)', 'vp-e-cap', draft.max_weight_lb, { step: '0.5', max: MAX_SHIP, min: 0.5, hint: 'Never more than ' + MAX_SHIP + ' LB.' })
                    + fld('Priority', 'vp-e-pri', draft.priority, { step: '1', min: 1, hint: 'Lower number wins when 2 rules match.' })
                    + '<div class="full" style="display:flex;align-items:center;gap:10px;"><label class="vp-switch"><input type="checkbox" id="vp-e-active" ' + (draft.is_active ? 'checked' : '') + '><span></span></label><span class="small">Rule is active</span></div>'
                    + '</div></div>'
                    + '<div class="vp-sec"><h4>Applies to (leave blank = every SKU)</h4><div class="vp-grid">'
                    + fld('Weight from (LB)', 'vp-e-wmin', c.weight_min, { step: '0.01', ph: 'any' })
                    + fld('Weight to (LB)', 'vp-e-wmax', c.weight_max, { step: '0.01', ph: 'any' })
                    + fld('Dil from (%)', 'vp-e-dmin', c.dil_min, { step: '1', ph: 'any' })
                    + fld('Dil to (%)', 'vp-e-dmax', c.dil_max, { step: '1', ph: 'any' })
                    + '<div class="vp-f full"><label for="vp-e-text">SKU / Parent contains</label><input type="text" id="vp-e-text" value="' + esc(c.text || '') + '" placeholder="e.g. CS, WF 8 (comma separated)"><div class="hint">A SKU matches when its SKU or parent contains any of these.</div></div>'
                    + '</div></div>'
                    + '<div class="vp-sec"><h4>Quantity slabs (max ' + MAX_SLABS + ')</h4>' + slabsHtml
                    + (draft.slabs.length < MAX_SLABS ? '<button type="button" class="vp-btn plain sm mt-2" data-act="add-slab"><i class="fas fa-plus"></i> Add slab</button>' : '')
                    + '<div class="hint small text-muted mt-2">A slab runs from its quantity up to the next slab; the last slab runs up to the most pieces that fit in the shipment cap.</div></div>'
                    + '<div class="vp-sec"><h4>Live preview</h4>'
                    + '<div class="vp-f" style="max-width:220px;margin-bottom:10px;"><label for="vp-e-sample">Try with an item weighing (LB)</label><input type="number" id="vp-e-sample" step="0.1" min="0.1" value="' + sampleWt + '"></div>'
                    + '<div id="vp-preview"></div><div class="vp-err" id="vp-e-err" style="display:none"></div></div>';
                dFoot.innerHTML = '<button type="button" class="vp-btn plain" id="vp-e-cancel">Back</button><button type="button" class="vp-btn solid" id="vp-e-save"><i class="fas fa-check"></i> Save rule</button>';
                document.getElementById('vp-e-cancel').addEventListener('click', showList);
                document.getElementById('vp-e-save').addEventListener('click', saveDraft);
                renderPreview();
            }

            function val(id) { const el = document.getElementById(id); return el ? el.value.trim() : ''; }
            function numOrNull(s) { return s !== '' && isFinite(Number(s)) ? Number(s) : null; }

            /** Copy the form fields into `draft`. */
            function readEditor() {
                if (!document.getElementById('vp-e-name')) return;
                draft.name = val('vp-e-name');
                draft.max_weight_lb = numOrNull(val('vp-e-cap')) || MAX_SHIP;
                draft.priority = parseInt(val('vp-e-pri'), 10) || 100;
                draft.is_active = document.getElementById('vp-e-active').checked;
                draft.conditions = {
                    weight_min: numOrNull(val('vp-e-wmin')), weight_max: numOrNull(val('vp-e-wmax')),
                    dil_min: numOrNull(val('vp-e-dmin')), dil_max: numOrNull(val('vp-e-dmax')),
                    text: val('vp-e-text')
                };
                draft.slabs = draft.slabs.map(function(s, i) {
                    return { min_qty: val('vp-e-q' + i), pct: val('vp-e-p' + i) };
                });
            }

            /** Same slab maths as the server (App\Support\VolumePricingRule). */
            function slabRanges(w, cap, slabs) {
                const maxQty = w > 0 ? Math.floor((cap + 0.00001) / w) : 0;
                const s = slabs.map(function(x) { return { q: parseInt(x.min_qty, 10), p: parseFloat(x.pct) }; })
                    .filter(function(x) { return x.q >= 2 && x.p > 0; })
                    .sort(function(a, b) { return a.q - b.q; });
                return {
                    maxQty: maxQty,
                    rows: s.map(function(x, i) {
                        const blocked = !(w > 0) || x.q > maxQty;
                        let to = i + 1 < s.length ? s[i + 1].q - 1 : maxQty;
                        to = blocked ? x.q : Math.min(to, maxQty);
                        return { no: i + 1, from: x.q, to: to, pct: x.p, blocked: blocked, open: i + 1 === s.length };
                    })
                };
            }

            function renderPreview() {
                const host = document.getElementById('vp-preview');
                if (!host) return;
                const cap = Math.min(MAX_SHIP, num(draft.max_weight_lb) || MAX_SHIP);
                const w = sampleWt;
                const r = slabRanges(w, cap, draft.slabs);
                if (!(w > 0)) { host.innerHTML = '<span class="vp-muted small">Enter a weight to preview.</span>'; return; }
                if (r.maxQty < 1) { host.innerHTML = '<span class="vp-warn">One piece (' + w + ' LB) is already over the ' + cap + ' LB cap — no slab applies.</span>'; return; }

                const pctOf = function(lb) { return Math.min(100, (lb / cap) * 100); };
                // contiguous segments for qty 1..maxQty, coloured by slab (qty with no slab = full price, grey)
                let bar = '';
                let q = 1;
                const segs = [];
                while (q <= r.maxQty) {
                    const slab = r.rows.find(function(s) { return !s.blocked && q >= s.from && q <= s.to; });
                    const key = slab ? slab.no : 0;
                    const last = segs[segs.length - 1];
                    if (last && last.key === key) { last.to = q; } else { segs.push({ key: key, from: q, to: q }); }
                    q++;
                }
                segs.forEach(function(sg) {
                    const wd = pctOf((sg.to - sg.from + 1) * w);
                    const color = sg.key ? SLAB_COLORS[sg.key - 1] : '#94a3b8';
                    bar += '<div style="width:' + wd + '%;background:' + color + '" title="' + (sg.from === sg.to ? sg.from : sg.from + '–' + sg.to) + ' pcs">' + (sg.from === sg.to ? sg.from : sg.from + '–' + sg.to) + '</div>';
                });

                let rowsHtml = '<div class="vp-prev-row"><span><span class="vp-pill off"><i></i>No slab</span> &nbsp;1 pc</span><span>full price &middot; ' + w.toFixed(1) + ' LB</span></div>';
                r.rows.forEach(function(s) {
                    const pill = '<span class="vp-pill ' + (s.blocked ? 'off' : 's' + s.no) + '"><i></i>Slab ' + s.no + '</span>';
                    if (s.blocked) {
                        rowsHtml += '<div class="vp-prev-row"><span>' + pill + ' &nbsp;' + s.from + '+ pcs</span><span class="vp-warn">starts above ' + cap + ' LB (' + (s.from * w).toFixed(1) + ' LB) — not offered</span></div>';
                    } else {
                        rowsHtml += '<div class="vp-prev-row"><span>' + pill + ' &nbsp;' + (s.open ? s.from + '+' : (s.from === s.to ? s.from : s.from + '–' + s.to)) + ' pcs</span><span><b>−' + trimNum(s.pct) + '%</b> &middot; ships ' + (s.from * w).toFixed(1) + (s.from === s.to ? '' : '–' + (s.to * w).toFixed(1)) + ' LB</span></div>';
                    }
                });
                host.innerHTML = '<div class="small mb-2"><b>' + r.maxQty + '</b> pcs fit in ' + cap + ' LB (' + (r.maxQty * w).toFixed(1) + ' LB shipped)</div>'
                    + '<div class="vp-prev-bar">' + bar + '</div>'
                    + '<div class="vp-prev-scale"><span>0</span><span>' + (cap / 2) + ' LB</span><span>' + cap + ' LB</span></div>'
                    + '<div class="mt-2">' + rowsHtml + '</div>';
            }

            function saveDraft() {
                readEditor();
                const errEl = document.getElementById('vp-e-err');
                const btn = document.getElementById('vp-e-save');
                errEl.style.display = 'none';
                btn.disabled = true;
                api('POST', @json(route('volume.pricing.rules.save')), {
                    id: draft.id || 0, name: draft.name, is_active: draft.is_active, priority: draft.priority,
                    max_weight_lb: draft.max_weight_lb, slabs: draft.slabs, conditions: draft.conditions
                }).then(function() {
                    toast('Rule saved', 'ok');
                    return loadData().then(showList);
                }).catch(function(err) {
                    errEl.textContent = err.message;
                    errEl.style.display = 'block';
                    btn.disabled = false;
                });
            }

            loadData();
        });
    </script>
@endsection
