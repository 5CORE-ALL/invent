{{--
  Best Buy / Macy's 0 Sold Automation - same panel and live behaviour as the eBay "EL30 CPN" coupon, the TikTok 0 Sold and the
  AliExpress 0 Sold (same design): a toolbar button, a modal (switch, rule row, "run on" SKU picker, automation status, running list, history
  graph) and the "0 Sold" grid column. The server job (mirakl:zero-sold-automation, every 10 min) does the work; the page only
  changes the settings and shows what the server did. A 0-sold SKU gets a Mirakl discount price (strikethrough, with an end date
  a few days away that the server keeps extending); the discount is taken off when the SKU sells or the switch goes Off.
  Include with ['zsPart' => 'button' | 'modal' | 'script', 'zsChannel' => 'bestbuy' | 'macys' | 'shein' | 'reverb'].
  Reverb is a price cut too (no end date of its own): the old price is remembered and put back when the SKU sells.
  Shein has no Mirakl discount: its "discount" is a lower SHEIN sale price (the list price stays as the crossed-out price).
--}}
@php
    $zsPart = $zsPart ?? 'button';
    $zsChannel = $zsChannel ?? 'bestbuy';
    $zsCfgs = [
        'bestbuy' => ['label' => 'Best Buy', 'price' => 'BB Price', 'missing' => 'is_missing_bb', 'inv' => 'INV'],
        'macys' => ['label' => "Macy's", 'price' => 'MC Price', 'missing' => 'is_missing_macy', 'inv' => 'INV'],
        'shein' => ['label' => 'Shein', 'price' => 'special_offer', 'missing' => 'is_missing_shein', 'inv' => 'inv'],
        'reverb' => ['label' => 'Reverb', 'price' => 'RV Price', 'missing' => 'Missing', 'inv' => 'INV', 'listed' => 'zs_live'],
    ];
    $zsCfg = $zsCfgs[$zsChannel] ?? $zsCfgs['bestbuy'];
    $zsLabel = $zsCfg['label'];
    $zsUrl = '/'.$zsChannel.'-zero-sold-automation';
@endphp

@if ($zsPart === 'button')
    <button type="button" id="mzs-btn" class="btn btn-outline-secondary btn-sm pricing-filter-item mzs-btn"
        title="0 Sold Automation: a SKU with no sale in 30 days and stock gets a % discount on {{ $zsLabel }}, and the regular price back when it sells.">
        <i class="fas fa-tags"></i> 0 Sold Off
    </button>
@endif

@if ($zsPart === 'modal')
<style>

    .mzs-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .mzs .modal-content.mzs-content { border: 0; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 70px rgba(76, 29, 149, .35); background: #faf7ff; }
    .mzs-hero { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 16px; padding: 16px 22px; color: #fff;
        background: linear-gradient(120deg, #6d28d9, #db2777, #f97316, #6d28d9); background-size: 300% 300%; animation: mzsFlow 9s ease infinite; }
    .mzs-hero::after { content: ""; position: absolute; inset: 0; pointer-events: none;
        background: radial-gradient(circle at 12% 20%, rgba(255,255,255,.22), transparent 38%), radial-gradient(circle at 88% 85%, rgba(255,255,255,.16), transparent 40%); }
    .mzs-hero > * { position: relative; z-index: 1; }
    @keyframes mzsFlow { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
    .mzs-gif { width: 84px; height: 84px; border-radius: 20px; border: 3px solid rgba(255,255,255,.85); box-shadow: 0 8px 22px rgba(0,0,0,.25); flex: 0 0 auto; background: #fff; }
    .mzs-hero-text { flex: 1 1 240px; min-width: 0; }
    .mzs-hero .modal-title { font-size: 1.25rem; font-weight: 800; letter-spacing: .01em; text-shadow: 0 2px 8px rgba(0,0,0,.25); margin: 0; }
    .mzs-mkt { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 6px; padding: 3px 14px 3px 4px; border-radius: 999px; background: #fff; color: #3b0764; font-weight: 800; font-size: .85rem; box-shadow: 0 3px 10px rgba(0,0,0,.2); }
    .mzs-mkt img { width: 30px; height: 30px; border-radius: 50%; object-fit: contain; background: #fff; }
    .mzs-sub { font-size: .8rem; opacity: .92; margin-top: 2px; }
    .mzs-formula { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 999px; background: rgba(255,255,255,.2); border: 1px dashed rgba(255,255,255,.7); font-size: .74rem; font-weight: 700; letter-spacing: .02em; }
    .mzs-power { display: flex; align-items: center; gap: 10px; padding: 8px 14px; border-radius: 999px; background: rgba(255,255,255,.18); backdrop-filter: blur(4px); border: 1px solid rgba(255,255,255,.45); }
    .mzs-power .form-check-input { width: 3rem; height: 1.5rem; margin: 0; cursor: pointer; background-color: rgba(255,255,255,.45); border-color: rgba(255,255,255,.8); }
    .mzs-power .form-check-input:checked { background-color: #22c55e; border-color: #bbf7d0; box-shadow: 0 0 0 4px rgba(34,197,94,.3); }
    .mzs-power label { font-weight: 800; font-size: .9rem; margin: 0; white-space: nowrap; cursor: pointer; }
    .mzs-power label .fa-bolt { color: #fde047; margin-right: 2px; }
    .mzs-state { margin-left: 6px; padding: 2px 10px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.28); }
    .mzs-state.is-on { background: #16a34a; }
    .mzs-hero .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: .9; align-self: flex-start; }
    .mzs .modal-body { padding: 18px 22px 20px; background: linear-gradient(180deg, #faf7ff 0%, #fff5fa 100%); }
    .mzs-note { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-radius: 14px; font-size: .78rem; color: #4c1d95; background: #ede9fe; border: 1px solid #ddd6fe; margin-bottom: 14px; }
    .mzs-note i { color: #7c3aed; margin-top: 2px; }
    .mzs-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
    .mzs-table thead th { padding: 6px 6px; font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7c3aed; font-weight: 800; border: 0; background: transparent; }
    .mzs-table tbody tr { background: #fff; box-shadow: 0 2px 10px rgba(76, 29, 149, .08); transition: transform .15s ease, box-shadow .15s ease; }
    .mzs-table tbody tr:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(76, 29, 149, .16); }
    .mzs-table tbody td { padding: 10px 6px; border: 0; vertical-align: middle; }
    .mzs-table tbody td:first-child { border-radius: 14px 0 0 14px; border-left: 6px solid var(--c, #7c3aed); }
    .mzs-table tbody td:last-child { border-radius: 0 14px 14px 0; }
    .mzs-input { width: 78px !important; border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; color: #3b0764; text-align: center; transition: border-color .15s, box-shadow .15s; }
    .mzs-input:focus { border-color: var(--c, #7c3aed); box-shadow: 0 0 0 3px color-mix(in srgb, var(--c, #7c3aed) 22%, transparent); }
    .mzs-count { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px 4px 14px; border-radius: 999px; font-weight: 800; font-size: 1rem; color: #fff;
        background: linear-gradient(135deg, var(--c, #7c3aed), color-mix(in srgb, var(--c, #7c3aed) 55%, #ec4899)); box-shadow: 0 3px 10px color-mix(in srgb, var(--c, #7c3aed) 40%, transparent); }
    .mzs-slab-dot { display: inline-block; width: 13px; height: 13px; border-radius: 50%; cursor: pointer; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(15,23,42,.25); background: #9ca3af; transition: transform .15s; }
    .mzs-slab-dot:hover { transform: scale(1.35); }
    .mzs-slab-dot.up { background: #22c55e; animation: mzsPulse 1.8s infinite; }
    .mzs-slab-dot.down { background: #ef4444; animation: mzsPulse 1.8s infinite; }
    .mzs-slab-dot.flat { background: #eab308; }
    @keyframes mzsPulse { 0% { box-shadow: 0 0 0 0 rgba(255,255,255,.9), 0 0 0 1px rgba(15,23,42,.25); } 70% { box-shadow: 0 0 0 7px rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } 100% { box-shadow: 0 0 0 0 rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } }
    .mzs-pct { display: inline-flex; align-items: center; border: 2px solid #ede9fe; border-radius: 10px; background: #fff; overflow: hidden; }
    .mzs-pct input { width: 56px !important; border: 0 !important; box-shadow: none !important; text-align: center; font-weight: 800; color: #be185d; background: transparent; }
    .mzs-pct span { padding: 0 10px 0 2px; font-weight: 800; color: #db2777; }
    .mzs-code { display: inline-block; white-space: nowrap; padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: .75rem; letter-spacing: .06em; color: #9ca3af; border: 2px dashed #e5e7eb; background: #f9fafb; }
    .mzs-code.is-on { color: #fff; border-color: rgba(255,255,255,.75); background: linear-gradient(135deg, #7c3aed, #db2777); box-shadow: 0 3px 10px rgba(219, 39, 119, .35); }
    .mzs-del { width: 30px; height: 30px; border-radius: 50%; border: 0; background: #fee2e2; color: #dc2626; font-weight: 800; line-height: 1; transition: transform .15s, background .15s; }
    .mzs-del:hover { background: #dc2626; color: #fff; transform: rotate(90deg); }
    .mzs-add { border: 0; border-radius: 999px; padding: 8px 20px; font-weight: 800; color: #fff; background: linear-gradient(135deg, #06b6d4, #6366f1, #a855f7); box-shadow: 0 4px 14px rgba(99, 102, 241, .4); transition: transform .15s; }
    .mzs-add:hover { transform: translateY(-2px) scale(1.03); color: #fff; }
    .mzs-status { display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: .8rem; font-weight: 600; color: #6b21a8; }
    .mzs-status::before { content: ""; width: 9px; height: 9px; border-radius: 50%; background: #a855f7; animation: mzsPulse 1.8s infinite; }
    .mzs-hist { display: none; margin-top: 16px; padding: 14px 16px 12px; border-radius: 18px; background: #fff; border: 2px solid color-mix(in srgb, var(--c, #7c3aed) 35%, #fff); box-shadow: 0 8px 26px rgba(76, 29, 149, .12); animation: mzsIn .25s ease; }
    .mzs-hist.show { display: block; }
    @keyframes mzsIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .mzs-hist-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
    .mzs-hist-title { font-weight: 800; color: #3b0764; flex: 1 1 auto; }
    .mzs-hist-title small { display: block; font-weight: 600; color: #7c3aed; }
    .mzs-hist select { border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; font-size: .78rem; padding: 3px 8px; }
    .mzs-hist .mzs-x { border: 0; background: #f3e8ff; color: #7c3aed; width: 28px; height: 28px; border-radius: 50%; font-weight: 800; }
    .mzs-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
    .mzs-chip { padding: 3px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .mzs-chip.up { color: #166534; background: #dcfce7; }
    .mzs-chip.down { color: #991b1b; background: #fee2e2; }
    .mzs-svg { width: 100%; height: auto; display: block; }
    .mzs-svg .line { fill: none; stroke: var(--c, #7c3aed); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 1; stroke-dashoffset: 1; animation: mzsDraw 1.1s ease forwards; }
    @keyframes mzsDraw { to { stroke-dashoffset: 0; } }
    .mzs-svg .pt { fill: #fff; stroke: var(--c, #7c3aed); stroke-width: 2.5; cursor: pointer; transition: r .12s; }
    .mzs-svg .pt:hover { r: 7; }
    .mzs-svg .grid { stroke: #ede9fe; stroke-width: 1; }
    .mzs-svg text { font-size: 11px; font-weight: 700; fill: #6b7280; }
    .mzs-scope { margin-top: 16px; padding: 14px 16px; border-radius: 18px; background: #fff; border: 2px solid #ede9fe; box-shadow: 0 6px 20px rgba(76, 29, 149, .08); }
    /* Row one: title on the left, "N selected" pill on the right (it shortens with "…" instead of wrapping). Row two: the two options. Same at every modal width. */
    .mzs-scope-head { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
    .mzs-scope-top { flex: 1 1 100%; min-width: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .mzs-scope-head b { flex: 0 0 auto; color: #3b0764; white-space: nowrap; }
    .mzs-scope-modes { flex: 1 1 100%; display: flex; flex-wrap: wrap; gap: 6px 18px; }
    .mzs-scope-head label { margin: 0; font-weight: 700; font-size: .85rem; color: #4c1d95; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
    .mzs-scope-count { flex: 0 1 auto; min-width: 5.6rem; max-width: 100%; margin-left: auto; padding: 2px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; line-height: 1.5; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #4c1d95; background: #f3e8ff; }
    .mzs-scope-count:empty { display: none; }
    .mzs-scope-count.dirty { color: #92400e; background: #fef3c7; }
    .mzs-scope-body { margin-top: 12px; }
    .mzs-scope-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; }
    .mzs-scope-tools input[type=search] { flex: 1 1 200px; min-width: 160px; border-radius: 10px; border: 2px solid #ede9fe; padding: 4px 10px; font-size: .82rem; }
    .mzs-mini { border: 0; border-radius: 999px; padding: 4px 12px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .mzs-mini:hover { background: #e9d5ff; }
    .mzs-sku-list { max-height: 210px; overflow: auto; border: 2px solid #ede9fe; border-radius: 12px; padding: 6px 10px; display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 2px 12px; background: #faf7ff; }
    .mzs-sku-list label { margin: 0; font-size: .78rem; font-weight: 600; color: #374151; display: flex; align-items: center; gap: 6px; padding: 2px 0; cursor: pointer; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .mzs-sku-more { grid-column: 1 / -1; font-size: .74rem; color: #7c3aed; font-weight: 700; padding: 4px 0; }
    .mzs-paste { width: 100%; margin-top: 8px; border-radius: 10px; border: 2px solid #ede9fe; padding: 6px 10px; font-size: .8rem; min-height: 54px; }
    .mzs-scope-note { font-size: .74rem; color: #6b21a8; margin-top: 6px; }
    .mzs-empty { padding: 24px 0; text-align: center; color: #7c3aed; font-weight: 700; }
    /* Coupon Automation switch: strict 0-sold coupon run by the server, separate from the coupon switch above */
    .mzs-auto { margin-top: 16px; padding: 12px 16px; border-radius: 18px; background: #fff; border: 2px solid #fde68a; box-shadow: 0 6px 20px rgba(217, 119, 6, .10); }
    .mzs-auto-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .mzs-auto-row b { color: #92400e; }
    .mzs-auto-state { font-size: .72rem; font-weight: 800; padding: 2px 10px; border-radius: 999px; background: #f3f4f6; color: #374151; }
    .mzs-auto-state.on { background: #dcfce7; color: #166534; }
    .mzs-auto-last { font-size: .72rem; color: #6b7280; margin-left: auto; }
    /* Running coupons: SKUs that have a 0-sold coupon RUNNING on eBay 1 / 2 / 3, with their eBay link */
    .mzs-run { margin-top: 16px; border-radius: 18px; background: #fff; border: 2px solid #dcfce7; box-shadow: 0 6px 20px rgba(22, 163, 74, .10); overflow: hidden; }
    .mzs-run-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 16px; cursor: pointer; user-select: none; color: #14532d; background: linear-gradient(90deg, #f0fdf4, #fff); }
    .mzs-run-head b { white-space: nowrap; }
    .mzs-run-live { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #22c55e; margin-right: 6px; animation: mzsLive 1.8s infinite; }
    @keyframes mzsLive { 0% { box-shadow: 0 0 0 0 rgba(34,197,94,.6); } 70% { box-shadow: 0 0 0 7px rgba(34,197,94,0); } 100% { box-shadow: 0 0 0 0 rgba(34,197,94,0); } }
    .mzs-run-sum { flex: 1 1 auto; min-width: 0; font-size: .74rem; font-weight: 700; color: #166534; opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .mzs-run-caret { transition: transform .2s; color: #16a34a; }
    .mzs-run.open .mzs-run-caret { transform: rotate(180deg); }
    .mzs-run-body { padding: 4px 16px 14px; }
    .mzs-run-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0 10px; }
    .mzs-run-tab { border: 2px solid #dcfce7; background: #fff; color: #14532d; border-radius: 999px; padding: 4px 14px; font-size: .8rem; font-weight: 800; cursor: pointer; transition: background .15s, transform .15s; }
    .mzs-run-tab:hover { background: #f0fdf4; transform: translateY(-1px); }
    .mzs-run-tab.active { color: #fff; border-color: #16a34a; background: linear-gradient(135deg, #16a34a, #22c55e); box-shadow: 0 3px 10px rgba(22, 163, 74, .35); }
    .mzs-run-tab .n { margin-left: 6px; padding: 1px 8px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.08); }
    .mzs-run-tab.active .n { background: rgba(255,255,255,.28); }
    .mzs-run-stamp { font-size: .7rem; color: #6b7280; margin-left: auto; }
    .mzs-run-camp { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 12px 0 6px; font-size: .78rem; font-weight: 800; color: #14532d; }
    .mzs-run-camp .code { padding: 2px 10px; border-radius: 8px; color: #fff; letter-spacing: .05em; background: linear-gradient(135deg, #7c3aed, #db2777); }
    .mzs-run-camp .pct { padding: 2px 10px; border-radius: 999px; background: #dcfce7; color: #166534; }
    .mzs-run-camp .meta { font-weight: 600; color: #6b7280; }
    .mzs-run-list { max-height: 300px; overflow: auto; border: 2px solid #dcfce7; border-radius: 12px; background: #f7fdf9; }
    .mzs-run-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 6px 12px; border-bottom: 1px solid #e7f5ec; font-size: .8rem; }
    .mzs-run-row:last-child { border-bottom: 0; }
    .mzs-run-row:hover { background: #ecfdf3; }
    .mzs-run-skus { display: flex; flex-wrap: wrap; gap: 4px 6px; min-width: 0; }
    .mzs-run-sku { padding: 1px 9px; border-radius: 999px; background: #fff; border: 1px solid #bbf7d0; font-weight: 700; color: #14532d; word-break: break-word; }
    .mzs-run-sku.none { border-style: dashed; color: #9ca3af; font-weight: 600; }
    .mzs-run-link { white-space: nowrap; font-weight: 800; font-size: .74rem; color: #4338ca; text-decoration: none; padding: 2px 10px; border-radius: 999px; background: #eef2ff; }
    .mzs-run-link:hover { background: #e0e7ff; color: #3730a3; text-decoration: underline; }
    .mzs-run-msg { padding: 18px 12px; text-align: center; font-size: .8rem; font-weight: 700; color: #166534; }
    .mzs-run-msg.err { color: #b91c1c; }

    .mzs-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .mzs-run-sku .pc { margin-left: 6px; padding: 0 6px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: .7rem; }
    .mzs-run-sku.off { border-style: dashed; color: #92400e; border-color: #fcd34d; background: #fffbeb; }
    .mzs-prev { margin-top: 8px; font-size: .78rem; padding: 8px 12px; border-radius: 12px; background: #f5f3ff; color: #4c1d95; border: 1px solid #ddd6fe; }
    .mzs-prev.err { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
</style>
<div class="modal fade mzs" id="mzs-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content mzs-content">
            <div class="mzs-hero">
                <img class="mzs-gif" src="{{ asset('images/ebay-coupon.gif') }}" alt="Discount">
                <div class="mzs-hero-text">
                    <span class="mzs-mkt"><i class="fas fa-store" style="margin-left:10px;"></i> {{ $zsLabel }}</span>
                    <h5 class="modal-title">0 Sold Discount</h5>
                    <div class="mzs-sub">Every SKU with no sale in the last 30 days and stock gets a % discount price on {{ $zsLabel }}. When it sells, the discount is taken off.</div>
                    <span class="mzs-formula">0 Sold = no sale in 30 days and INV &gt; 0</span>
                </div>
                <div class="mzs-power form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="mzs-switch">
                    <label class="form-check-label" for="mzs-switch" title="On: the server puts a discount on 0-sold SKUs and takes it off when they sell, every 10 minutes, even with this page closed. Off: every discount of this automation is taken off."><i class="fas fa-bolt"></i> Automation <span class="mzs-state" id="mzs-switch-state">Off</span></label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mzs-note">
                    <i class="fas fa-lightbulb"></i>
                    @if ($zsChannel === 'reverb')
                    <div>{{ $zsLabel }} listings are cut with a <b>lower listing price</b> (<b>1&ndash;80</b> % off the live price), through the same price call the Sprc Dil push uses. INV must be above 0 and the listing must be live. A Reverb price has no end date, so the server remembers the old price and puts it back when the SKU sells, when INV runs out, or when you turn the switch Off. A SKU whose cut price would not cover LP + Ship and a SKU without LP are skipped. A price somebody changes after our cut is never overwritten. The S PRC of a cut SKU is held as hand-set, so the Sprc Dil pushes skip it. Changing the % updates the SKUs already cut at the next run. Click the colored dot next to the SKUs count to see the daily history.</div>
                    @elseif ($zsChannel === 'shein')
                    <div>{{ $zsLabel }} has no seller coupon API, so the "discount" is a <b>lower sale price</b> (<b>1&ndash;80</b> % off the price the SKU sells at now; the list price stays as the crossed-out price). INV must be above 0. The cut runs a few days and the server keeps extending it while the SKU stays at 0 sold, and the old price is put back after that if the job ever stops. The price is put back when the SKU sells, when INV runs out, or when you turn the switch Off. A SKU whose cut price would not cover LP + Ship, a SKU without LP, and a SKU that is in a Slab / manual promotion are skipped. A price somebody saves after our cut is never overwritten. SHEIN reviews price changes, so the Price column only moves after the next live pull. Changing the % updates the SKUs already cut at the next run. Click the colored dot next to the SKUs count to see the daily history.</div>
                    @else
                                        <div>{{ $zsLabel }} runs on Mirakl: the "discount" is a <b>discount price</b> (<b>1&ndash;80</b> % off the regular price, shown to buyers as a strikethrough) with a start and an end date. INV must be above 0. The end date is a few days away and the server keeps extending it while the SKU stays at 0 sold, so a stopped job can never leave a discount behind for long. The discount is taken off when the SKU sells, when INV runs out, or when you turn the switch Off. A SKU whose discount price would not cover LP + Ship, a SKU without LP, and a SKU that already has a discount made elsewhere are skipped. A discount somebody changed or removed in Seller Center is never overwritten. Changing the % updates the SKUs already discounted at the next run. Click the colored dot next to the SKUs count to see the daily history.</div>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="mzs-table">
                        <thead>
                            <tr>
                                <th>Sold L30 From</th>
                                <th>Sold L30 To</th>
                                <th class="text-center">SKUs</th>
                                <th>Discount %</th>
                                <th>{{ $zsLabel }} price</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="--c:#ef4444;">
                                <td><input type="number" class="form-control form-control-sm mzs-input" value="0" disabled></td>
                                <td><input type="number" class="form-control form-control-sm mzs-input" value="0" disabled></td>
                                <td class="text-center"><span class="mzs-count"><span id="mzs-count">0</span><span class="mzs-slab-dot none" id="mzs-dot" title="Click for history"></span></span></td>
                                <td><div class="mzs-pct"><input type="number" min="1" max="80" step="1" class="form-control form-control-sm" id="mzs-pct" value="5"><span>%</span></div></td>
                                <td><span class="mzs-code" id="mzs-code">&mdash;</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mzs-scope" id="mzs-scope">
                    <div class="mzs-scope-head">
                        <div class="mzs-scope-top">
                            <b><i class="fas fa-check-square me-1"></i> Run the discount on</b>
                            <span class="mzs-scope-count" id="mzs-scope-count"></span>
                        </div>
                        <div class="mzs-scope-modes">
                            <label><input type="radio" name="mzs-scope-mode" value="all" checked> All SKUs</label>
                            <label><input type="radio" name="mzs-scope-mode" value="selected"> Selected SKUs only</label>
                        </div>
                    </div>
                    <div class="mzs-scope-body" id="mzs-scope-body" style="display:none;">
                        <div class="mzs-scope-tools">
                            <input type="search" id="mzs-sku-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="mzs-mini" id="mzs-sku-all">Select all matching</button>
                            <button type="button" class="mzs-mini" id="mzs-sku-none">Clear selection</button>
                        </div>
                        <div class="mzs-sku-list" id="mzs-sku-list"></div>
                        <textarea class="mzs-paste" id="mzs-sku-paste" placeholder="Or paste SKUs here (comma or one per line)"></textarea>
                        <button type="button" class="mzs-mini mt-1" id="mzs-sku-addpaste">Add pasted SKUs</button>
                        <div class="mzs-scope-note">The discount then applies only to the selected SKUs. A SKU that is not selected gets no discount, and one it already has is taken off at the next run after you click Apply.</div>
                    </div>
                    <button type="button" class="mzs-add mt-2" id="mzs-scope-apply"><i class="fas fa-check me-1"></i> Apply</button>
                </div>
                <div class="mzs-auto" id="mzs-auto">
                    <div class="mzs-auto-row">
                        <b><i class="fas fa-robot me-1"></i> Automation</b>
                        <span class="mzs-auto-state" id="mzs-auto-state">Loading…</span>
                        <button type="button" class="mzs-mini" id="mzs-check-btn" title="Read the orders now (read-only, no price is changed) and show what the next run would do"><i class="fas fa-search me-1"></i> Check what the next run does</button>
                        <span class="mzs-auto-last" id="mzs-auto-last"></span>
                    </div>
                    <div class="mzs-prev" id="mzs-prev" style="display:none;"></div>
                    @if ($zsChannel === 'reverb')
                    <div class="mzs-scope-note">Every 10 minutes (and right after each Reverb order sync) the server cuts the price of live listings with <b>no sale in 30 days</b> (and INV above 0) and puts the old price back on SKUs that <b>sold</b>, even with this page closed. Sales come from RV L30 and the Reverb order lines (refreshed during the day); if the daily Reverb product sync is too old, nothing new is cut. Turning the switch <b>Off</b> puts every cut price back. Default Off.</div>
                    @elseif ($zsChannel === 'shein')
                    <div class="mzs-scope-note">Every 10 minutes (and right after each SHEIN order sync) the server cuts the price of SKUs with <b>no sale in 30 days</b> (and INV above 0) and puts the old price back on SKUs that <b>sold</b>, even with this page closed. Sales come from the SHEIN order lines this page uses for its L30 (synced 3 times a day, so a sale shows up after the next sync); if the newest order or the daily SHEIN price sync is too old, nothing new is cut. Turning the switch <b>Off</b> puts every cut price back. The S PRC of a cut SKU is held as hand-set, so the Sprc Dil pushes skip it. Default Off.</div>
                    @else
                    <div class="mzs-scope-note">Every 10 minutes (and right after each 30-minute order sync) the server puts a discount on SKUs with <b>no sale in 30 days</b> (and INV above 0) and takes it off SKUs that <b>sold</b>, even with this page closed. Sales come from the {{ $zsLabel }} order lines this page uses for its L30 (synced every 30 minutes); if the newest order is too old, or the live offer read fails, nothing new is discounted. The regular price comes from a live read of the {{ $zsLabel }} offers, never from the uploaded sheet. Turning the switch <b>Off</b> takes every discount of this automation off. The S PRC of a discounted SKU is held as hand-set, so the Sprc Dil pushes skip it. Default Off.</div>
                    @endif
                </div>
                <div class="mzs-run" id="mzs-run">
                    <div class="mzs-run-head" id="mzs-run-toggle" role="button" tabindex="0" aria-expanded="false">
                        <b><span class="mzs-run-live"></span><i class="fas fa-tags me-1"></i> Running discounts</b>
                        <span class="mzs-run-sum" id="mzs-run-sum">SKUs with a discount on {{ $zsLabel }}</span>
                        <i class="fas fa-chevron-down mzs-run-caret"></i>
                    </div>
                    <div class="mzs-run-body" id="mzs-run-body" style="display:none;">
                        <div class="mzs-scope-tools">
                            <input type="search" id="mzs-run-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="mzs-mini" id="mzs-run-refresh"><i class="fas fa-sync-alt me-1"></i> Refresh</button>
                            <span class="mzs-run-stamp" id="mzs-run-stamp"></span>
                        </div>
                        <div id="mzs-run-list"></div>
                        <div class="mzs-scope-note">The SKUs this automation has put a discount on, with the regular price and the discount price. A SKU shown dashed has sold or is out of the scope and has its discount taken off at the next run.</div>
                    </div>
                </div>
                <div class="mzs-status" id="mzs-status"></div>
                <div class="mzs-hist" id="mzs-hist">
                    <div class="mzs-hist-head">
                        <div class="mzs-hist-title"><span class="mzs-hist-name"></span><small>0-sold SKUs with stock per day (daily snapshot)</small></div>
                        <select class="mzs-hist-range" aria-label="Range">
                            <option value="7">7 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="90">90 days</option>
                            <option value="0">All</option>
                        </select>
                        <button type="button" class="mzs-x" aria-label="Close history">×</button>
                    </div>
                    <div class="mzs-chips"></div>
                    <div class="mzs-chart"></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if ($zsPart === 'script')
(function() {
    const url = @json($zsUrl);
    const CFG = @json($zsCfg);
    const LABEL = CFG.label;
    const COLOR = '#ef4444';
    const state = {
        enabled: false, pct: 5, scope: 'all', selected: [], selSet: {}, draft: {},
        last: null, members: null, items: {}, hist: null, ready: false, loading: false, loaded: false,
    };
    let applyTimer = null;
    let histOpen = false;
    let histReportTimer = null;
    let histReportSig = '';

    const norm = function(s) { return String(s == null ? '' : s).replace(/\u00a0/g, ' ').trim().toUpperCase(); };
    const escHtml = function(v) { return String(v).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    const csrf = function() { return $('meta[name="csrf-token"]').attr('content'); };
    function ago(iso) {
        if (!iso) return '-';
        const t = new Date(iso).getTime();
        if (isNaN(t)) return '-';
        const m = Math.max(0, Math.round((Date.now() - t) / 60000));
        if (m < 1) return 'just now';
        if (m < 60) return m + ' min ago';
        if (m < 1440) return Math.round(m / 60) + ' h ago';
        return Math.round(m / 1440) + ' d ago';
    }
    function rowSku(d) { return String((d && (d.sku || d['(Child) sku'])) || '').trim(); }
    function isParent(d) {
        if (!d) return true;
        if (d.is_parent === true || d.is_parent === 1 || d.is_parent === '1' || d.is_parent === 'true' || d.is_parent_summary || d.is_parent_row) return true;
        return norm(rowSku(d)).indexOf('PARENT') !== -1;
    }
    function money(v) { const n = Number(v); return isFinite(n) ? '$' + n.toFixed(2) : ''; }
    function flatten(list) {
        const out = [];
        (function walk(arr) {
            arr.forEach(function(d) {
                if (!d) return;
                out.push(d);
                if (Array.isArray(d._children) && d._children.length) walk(d._children);
            });
        })(list);
        return out;
    }
    function rows() {
        try { if (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) return flatten(allTableData); } catch (e) {}
        try { if (typeof table !== 'undefined' && table && typeof table.getData === 'function') return flatten(table.getData() || []); } catch (e) {}
        return [];
    }
    function inScope(d) { return state.scope !== 'selected' || !!state.selSet[norm(rowSku(d))]; }
    // 0 sold = listed, INV above 0 and no sale in the last 30 days (zs_l30 = units sold from the order lines the server job
    // uses). The server also skips SKUs that cannot be discounted (no stock on the marketplace, below cost, no LP, a discount
    // made elsewhere).
    function isListed(d) { return d && !d[CFG.missing] && (parseFloat(d[CFG.price]) || 0) > 0 && (!CFG.listed || !!d[CFG.listed]); }
    function isZero(d) { return d && !isParent(d) && isListed(d) && (parseFloat(d[CFG.inv]) || 0) > 0 && (parseFloat(d.zs_l30) || 0) <= 0; }
    function wanted(d) { return state.enabled && isZero(d) && inScope(d); }
    function liveItem(d) {
        const k = norm(rowSku(d));
        return k && Object.prototype.hasOwnProperty.call(state.items, k) ? state.items[k] : null;
    }
    function livePct(d) {
        const it = liveItem(d);
        return it ? Number(it.pct) : null;
    }
    function zeroCount() {
        let n = 0;
        rows().forEach(function(d) { if (isZero(d)) n++; });
        return n;
    }
    function wantedCount() {
        let n = 0;
        rows().forEach(function(d) { if (isZero(d) && inScope(d)) n++; });
        return n;
    }

    // ---- grid column ----
    window.MZS = {
        cellHtml: function(d, parent) {
            if (parent) return '<span style="color:#6c757d;">-</span>';
            const live = livePct(d);
            const it = liveItem(d);
            const want = wanted(d);
            const was = it ? ' (regular ' + money(it.orig) + ', discount ' + money(it.cut) + ')' : '';
            if (live !== null && want) {
                const same = Math.abs(live - state.pct) < 0.01;
                return '<span style="color:#198754;font-weight:700;font-size:11px;" title="' + live + '% discount is live on ' + LABEL + was
                    + (same ? '' : '. The next run changes it to ' + state.pct + '%') + '">' + live + '% OFF' + (same ? '' : ' &rarr; ' + state.pct) + '</span>';
            }
            if (live !== null) {
                return '<span style="color:#dc3545;font-weight:600;font-size:11px;" title="Sold, out of stock, out of scope or the switch is Off: the next run takes the discount off' + was + '">' + live + '% off &middot; ending</span>';
            }
            if (want) {
                return '<span style="color:#6c757d;font-weight:600;font-size:11px;" title="Waiting: the next run (every 10 min) puts a ' + state.pct + '% discount on it, unless it is skipped (discount price below cost, no LP, no stock on ' + LABEL + ', a discount made elsewhere)">' + state.pct + '% queued</span>';
            }
            return '';
        },
        sorter: function(a, b, aRow, bRow) {
            const x = livePct(aRow.getData()), y = livePct(bRow.getData());
            return (x === null ? -1 : x) - (y === null ? -1 : y);
        },
    };
    function repaintColumn() {
        try {
            if (typeof table === 'undefined' || !table || typeof table.getRows !== 'function') return;
            table.getRows().forEach(function(r) { try { r.reformat(); } catch (e) {} });
        } catch (e) {}
    }

    // ---- chrome (button label, switch, rule row) ----
    function paintChrome() {
        const on = !!state.enabled;
        let label = '0 Sold Off';
        if (on) label = '0 Sold ' + state.pct + '% On';
        if (on && state.scope === 'selected') label += ' · ' + state.selected.length + ' SKUs';
        $('#mzs-btn').toggleClass('btn-outline-secondary', !on).toggleClass('btn-primary', on)
            .html('<i class="fas fa-tags"></i> ' + label);
        $('#mzs-switch').prop('checked', on);
        $('#mzs-switch-state').text(on ? 'On' : 'Off').toggleClass('is-on', on);
        const pctEl = document.getElementById('mzs-pct');
        if (pctEl && document.activeElement !== pctEl) pctEl.value = state.pct;
        $('#mzs-code').text(state.pct + '% OFF').addClass('is-on');
        $('#mzs-count').text(rows().length ? zeroCount() : '…');
        paintDot();
        paintAuto();
        paintScopeCount();
        repaintColumn();
        scheduleHistReport();
    }
    function paintAuto() {
        const on = !!state.enabled;
        $('#mzs-auto-state').text(on ? 'ON · server runs every 10 min' : 'OFF').toggleClass('on', on);
        const l = state.last;
        let t = '';
        if (l && l.finished_at) {
            t = 'Last run ' + new Date(l.finished_at).toLocaleString() + ': ' + (l.status || '?')
                + ' · discounted ' + ((l.enrolled || 0) + (l.updated || 0)) + ' · taken off ' + (l.removed || 0) + ' · failed ' + (l.failed || 0)
                + (l.deferred ? ' · ' + l.deferred + ' waiting' : '')
                + (l.additions_blocked ? ' · nothing new: ' + l.additions_blocked : '');
        } else if (on) {
            t = 'No run yet';
        }
        $('#mzs-auto-last').text(t);
    }

    // ---- history dot + graph (daily count of 0-sold SKUs with stock) ----
    function today() {
        if (state.hist && state.hist.today) return state.hist.today;
        try { return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Los_Angeles' }).format(new Date()); }
        catch (e) { return new Date().toISOString().slice(0, 10); }
    }
    function series() {
        const days = (state.hist && state.hist.days) || {};
        const t = today();
        const out = [];
        Object.keys(days).sort().forEach(function(d) {
            if (d === t) return;
            const v = days[d] && days[d].eligible;
            if (v != null && isFinite(Number(v))) out.push({ d: d, v: Number(v) });
        });
        if (rows().length) out.push({ d: t, v: zeroCount() });
        else if (state.hist && state.hist.days && state.hist.days[t] && state.hist.days[t].eligible != null) out.push({ d: t, v: Number(state.hist.days[t].eligible) });
        return out;
    }
    function paintDot() {
        const pts = series();
        const live = pts.length ? pts[pts.length - 1].v : null;
        const prevPt = pts.length > 1 ? pts[pts.length - 2] : null;
        let cls = 'none', tip = 'Click for history (no prior day saved yet).';
        if (live != null && prevPt) {
            const diff = live - prevPt.v;
            // Fewer 0-sold SKUs is the good direction (green).
            cls = diff > 0 ? 'down' : (diff < 0 ? 'up' : 'flat');
            tip = (diff > 0 ? 'Up ' + diff : (diff < 0 ? 'Down ' + Math.abs(diff) : 'Same')) + ' vs prior day (' + prevPt.v + ' → ' + live + '). Click for history.';
        }
        $('#mzs-dot').attr('class', 'mzs-slab-dot ' + cls).attr('title', tip);
        if (histOpen) drawHist();
    }
    function dLabel(ymd) { return new Date(ymd + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: '2-digit' }); }
    function chartSvg(pts, color) {
        if (!pts.length) return '<div class="mzs-empty">No history yet. Today\'s count is saved automatically.</div>';
        const W = 700, H = 230, pl = 44, pr = 16, pt = 14, pb = 34;
        let max = Math.max.apply(null, pts.map(function(p) { return p.v; }));
        let min = Math.min.apply(null, pts.map(function(p) { return p.v; }));
        if (max === min) { max += 1; min = Math.max(0, min - 1); }
        const pad = (max - min) * 0.15;
        const hi = max + pad, lo = Math.max(0, min - pad);
        const x = function(i) { return pts.length === 1 ? pl + (W - pl - pr) / 2 : pl + (W - pl - pr) * i / (pts.length - 1); };
        const y = function(v) { return pt + (H - pt - pb) * (1 - (v - lo) / (hi - lo)); };
        let svg = '<svg class="mzs-svg" viewBox="0 0 ' + W + ' ' + H + '" style="--c:' + color + ';">'
            + '<defs><linearGradient id="mzsg" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="' + color + '" stop-opacity="0.38"/><stop offset="100%" stop-color="' + color + '" stop-opacity="0.02"/></linearGradient></defs>';
        for (let k = 0; k <= 4; k++) {
            const gv = lo + (hi - lo) * k / 4, gy = y(gv);
            svg += '<line class="grid" x1="' + pl + '" y1="' + gy + '" x2="' + (W - pr) + '" y2="' + gy + '"/><text x="' + (pl - 8) + '" y="' + (gy + 4) + '" text-anchor="end">' + Math.round(gv) + '</text>';
        }
        const line = pts.map(function(p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ',' + y(p.v).toFixed(1); }).join(' ');
        if (pts.length > 1) {
            svg += '<path d="' + line + ' L' + x(pts.length - 1).toFixed(1) + ',' + (H - pb) + ' L' + x(0).toFixed(1) + ',' + (H - pb) + ' Z" fill="url(#mzsg)"/><path class="line" pathLength="1" d="' + line + '"/>';
        }
        const step = Math.max(1, Math.ceil(pts.length / 8));
        pts.forEach(function(p, i) {
            svg += '<circle class="pt" cx="' + x(i).toFixed(1) + '" cy="' + y(p.v).toFixed(1) + '" r="5"><title>' + dLabel(p.d) + ': ' + p.v + ' SKUs</title></circle>';
            if (i % step === 0 || i === pts.length - 1) svg += '<text x="' + x(i).toFixed(1) + '" y="' + (H - 12) + '" text-anchor="middle">' + dLabel(p.d) + '</text>';
        });
        return svg + '</svg>';
    }
    function drawHist() {
        const $panel = $('#mzs-hist');
        if (!histOpen) { $panel.removeClass('show'); return; }
        let pts = series();
        const range = parseInt($panel.find('.mzs-hist-range').val(), 10) || 0;
        if (range > 0 && pts.length) {
            const end = new Date(pts[pts.length - 1].d + 'T12:00:00');
            end.setDate(end.getDate() - (range - 1));
            const cut = end.toISOString().slice(0, 10);
            pts = pts.filter(function(p) { return p.d >= cut; });
        }
        $panel.css('--c', COLOR);
        $panel.find('.mzs-hist-name').text(LABEL + ' SKUs with no sale in 30 days and stock');
        const vals = pts.map(function(p) { return p.v; });
        const last = vals.length ? vals[vals.length - 1] : null;
        const prev = vals.length > 1 ? vals[vals.length - 2] : null;
        let chips = '';
        if (last !== null) chips += '<span class="mzs-chip">Now ' + last + '</span>';
        if (prev !== null) {
            const d = last - prev;
            chips += '<span class="mzs-chip ' + (d < 0 ? 'up' : (d > 0 ? 'down' : '')) + '">' + (d > 0 ? '▲ +' : (d < 0 ? '▼ ' : '● ')) + d + ' vs prior</span>';
        }
        if (vals.length) {
            chips += '<span class="mzs-chip">Peak ' + Math.max.apply(null, vals) + '</span><span class="mzs-chip">Low ' + Math.min.apply(null, vals) + '</span><span class="mzs-chip">' + vals.length + ' day' + (vals.length === 1 ? '' : 's') + '</span>';
        }
        chips += '<span class="mzs-chip">On discount now ' + Object.keys(state.items).length + '</span>';
        $panel.find('.mzs-chips').html(chips);
        $panel.find('.mzs-chart').html(chartSvg(pts, COLOR));
        $panel.addClass('show');
    }
    // The page also saves today's count (the server saves it after each run), so the graph fills even while the switch is Off.
    function scheduleHistReport() {
        if (!state.ready || modalOpen() || !rows().length) return;
        const n = zeroCount();
        const sig = today() + ':' + n;
        if (sig === histReportSig) return;
        clearTimeout(histReportTimer);
        histReportTimer = setTimeout(function() {
            if (document.visibilityState === 'hidden') return;
            histReportSig = sig;
            $.ajax({
                url: url, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': csrf() },
                data: JSON.stringify({ report_eligible: n }),
                success: function() {
                    if (!state.hist) state.hist = { today: today(), days: {} };
                    state.hist.days[today()] = { eligible: n, on: Object.keys(state.items).length };
                },
                error: function() { histReportSig = ''; },
            });
        }, 2500);
    }
    function modalOpen() { const el = document.getElementById('mzs-modal'); return !!(el && el.classList.contains('show')); }

    // ---- load / save ----
    function apply(res) {
        if (!res || typeof res !== 'object') return;
        state.enabled = !!res.enabled;
        state.pct = Number(res.pct) || 5;
        state.last = res.last_run || null;
        state.members = res.members || null;
        state.items = (res.members && res.members.items) ? res.members.items : {};
        if (res.history) state.hist = res.history;
        if (!modalOpen() || !state.ready) setApplied(res.scope, res.selected_skus);
        state.ready = true;
        state.loaded = true;
        paintChrome();
        paintRun();
    }
    function load(refresh) {
        return $.get(url, refresh ? { refresh: 1 } : {}).done(apply).fail(function() { $('#mzs-status').text('Could not load the 0 Sold setting.'); });
    }
    function save(body, msg) {
        $('#mzs-status').text(msg || 'Saving…');
        return $.ajax({ url: url, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': csrf() }, data: JSON.stringify(body) })
            .done(function(res) { apply(res); $('#mzs-status').text('Saved. The server applies it at the next run (every 10 minutes).'); })
            .fail(function() { $('#mzs-status').text('Could not save the setting.'); loadSettingsBack(); });
    }
    function loadSettingsBack() { load(false); }
    function scheduleApplyPct() {
        clearTimeout(applyTimer);
        applyTimer = setTimeout(function() {
            const v = Math.max(1, Math.min(80, Math.round(Number($('#mzs-pct').val()) || state.pct)));
            $('#mzs-pct').val(v);
            if (v === state.pct) return;
            state.pct = v;
            paintChrome();
            save({ pct: v }, 'Saving ' + v + '%…');
        }, 500);
    }
    $('#mzs-pct').on('change input', scheduleApplyPct);
    $('#mzs-switch').on('change', function() {
        const want = $(this).is(':checked');
        const msg = want
            ? 'Turn 0 Sold Automation ON for ' + LABEL + '?\n\nEvery 10 minutes the server will put a ' + state.pct + '% DISCOUNT on every SKU with no sale in 30 days and stock (' + zeroCount() + ' on this page right now), and take it off when a SKU sells, with this page closed. A discount that already exists on ' + LABEL + ' is never touched.\n\nTip: click "Check what the next run does" first to see the list.'
            : 'Turn 0 Sold Automation OFF for ' + LABEL + '?\n\nEvery discount this automation made (' + Object.keys(state.items).length + ' SKUs now) is taken off at the next run.';
        if (!window.confirm(msg)) { $(this).prop('checked', !want); return; }
        state.enabled = want;
        paintChrome();
        save({ enabled: want });
    });
    $('#mzs-check-btn').on('click', function() {
        const $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Reading offers and orders…');
        $('#mzs-prev').hide();
        load(true).done(function(res) {
            const p = res && res.preview;
            const $p = $('#mzs-prev').removeClass('err').show();
            if (!p || p.status === 'failed') {
                $p.addClass('err').text('Check failed: ' + ((p && (p.message || (p.errors || [])[0])) || 'unknown error') + '. Nothing was changed.');
                return;
            }
            let t = 'Next run would put a discount on ' + (p.to_enrol || 0) + ' SKU(s), change or extend ' + (p.to_update || 0) + ' and take the discount off ' + (p.to_remove || 0) + ' (' + (p.eligible || 0) + ' have no sale in 30 days and stock).';
            if (p.deferred) t += ' ' + p.deferred + ' wait for a later run (per-run limit).';
            if (p.skipped_no_stock) t += ' ' + p.skipped_no_stock + ' skipped: no stock on ' + LABEL + '.';
            if (p.skipped_other_promo) t += ' ' + p.skipped_other_promo + ' skipped: already have a discount made elsewhere.';
            if (p.skipped_no_cost) t += ' ' + p.skipped_no_cost + ' skipped: no LP in Product Master.';
            if (p.skipped_below_cost) t += ' ' + p.skipped_below_cost + ' skipped: the discount price would not cover LP + Ship.';
            if (p.skipped_cooldown) t += ' ' + p.skipped_cooldown + ' skipped: waiting after a failed or changed price.';
            if (p.released) t += ' ' + p.released + ' released (discount changed elsewhere or offer gone).';
            if (!p.switch_on) t += ' The switch is Off, so nothing happens until you turn it On.';
            if (p.additions_blocked) t += ' No new discount right now: ' + p.additions_blocked + '.';
            $p.text(t);
        }).always(function() { $b.prop('disabled', false).html('<i class="fas fa-search me-1"></i> Check what the next run does'); });
    });

    // ---- run on: all SKUs or only the chosen ones ----
    function setApplied(scope, skus) {
        const list = Array.isArray(skus) ? skus.map(function(x) { return String(x || '').trim(); }).filter(Boolean) : [];
        state.selected = list;
        state.selSet = {};
        list.forEach(function(x) { state.selSet[norm(x)] = true; });
        state.scope = (scope === 'selected' && list.length) ? 'selected' : 'all';
    }
    function draftCount() { return Object.keys(state.draft).length; }
    function draftMode() { return $('input[name="mzs-scope-mode"]:checked').val() === 'selected' ? 'selected' : 'all'; }
    function resetDraft() {
        state.draft = {};
        state.selected.forEach(function(x) { state.draft[norm(x)] = x; });
        $('input[name="mzs-scope-mode"][value="' + state.scope + '"]').prop('checked', true);
        $('#mzs-sku-search').val('');
        $('#mzs-sku-paste').val('');
        paintScope();
    }
    function allSkus() {
        const seen = {}, out = [];
        rows().forEach(function(d) {
            if (!d || isParent(d)) return;
            const sku = rowSku(d), key = norm(sku);
            if (!sku || seen[key]) return;
            seen[key] = true;
            out.push(sku);
        });
        out.sort(function(a, b) { return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }); });
        return out;
    }
    function matchingSkus() {
        const q = String($('#mzs-sku-search').val() || '').trim().toUpperCase();
        const all = allSkus();
        return q ? all.filter(function(x) { return x.toUpperCase().indexOf(q) !== -1; }) : all;
    }
    function paintScopeCount() {
        const mode = draftMode();
        const sameList = draftCount() === state.selected.length && state.selected.every(function(x) { return !!state.draft[norm(x)]; });
        const dirty = mode !== state.scope || (mode === 'selected' && !sameList);
        const label = mode === 'selected' ? (draftCount() + ' selected' + (dirty ? ' · not applied yet' : '')) : (dirty ? 'not applied yet' : 'every SKU');
        $('#mzs-scope-count').text(label).attr('title', label).toggleClass('dirty', dirty);
    }
    function paintSkuList() {
        const MAX = 200, list = matchingSkus();
        let html = list.slice(0, MAX).map(function(sku) {
            return '<label title="' + escHtml(sku) + '"><input type="checkbox" class="mzs-sku" data-sku="' + escHtml(sku) + '"' + (state.draft[norm(sku)] ? ' checked' : '') + '> ' + escHtml(sku) + '</label>';
        }).join('');
        if (!list.length) html = '<div class="mzs-sku-more">' + (rows().length ? 'No SKU matches.' : 'The grid has not loaded yet.') + '</div>';
        else if (list.length > MAX) html += '<div class="mzs-sku-more">Showing ' + MAX + ' of ' + list.length + ' matching SKUs. Narrow the search, or use “Select all matching”.</div>';
        $('#mzs-sku-list').html(html);
    }
    function paintScope() {
        const selected = draftMode() === 'selected';
        $('#mzs-scope-body').toggle(selected);
        if (selected) paintSkuList();
        paintScopeCount();
    }
    let tempMsg = null, tempPrev = '';
    function setTemp(msg) {
        const $st = $('#mzs-status');
        if (tempMsg === null || $st.text() !== tempMsg) tempPrev = $st.text();
        tempMsg = msg;
        $st.text(msg);
    }
    function clearTemp() {
        if (tempMsg === null) return;
        const $st = $('#mzs-status');
        if ($st.text() === tempMsg) $st.text(tempPrev);
        tempMsg = null;
        tempPrev = '';
    }
    function applyScope() {
        if (!state.ready) return;
        const mode = draftMode();
        const skus = Object.keys(state.draft).map(function(k) { return state.draft[k]; });
        if (mode === 'selected') {
            if (!skus.length) { setTemp('Select at least one SKU first.'); return; }
            if (!window.confirm('Run the discount only on ' + skus.length + ' selected SKU' + (skus.length === 1 ? '' : 's') + '?\n\nEvery other SKU gets no discount, and one it already has is taken off at the next run.')) { clearTemp(); return; }
        }
        clearTemp();
        setApplied(mode, skus);
        paintScope();
        paintChrome();
        save({ scope: mode, selected_skus: mode === 'selected' ? skus : [] });
    }
    $('#mzs-scope').on('change', 'input[name="mzs-scope-mode"]', paintScope);
    let searchTimer = null;
    $('#mzs-sku-search').on('input', function() { clearTimeout(searchTimer); searchTimer = setTimeout(paintSkuList, 200); });
    $('#mzs-sku-list').on('change', '.mzs-sku', function() {
        const sku = String($(this).attr('data-sku') || '');
        if (this.checked) state.draft[norm(sku)] = sku; else delete state.draft[norm(sku)];
        paintScopeCount();
    });
    $('#mzs-sku-all').on('click', function() { matchingSkus().forEach(function(x) { state.draft[norm(x)] = x; }); paintSkuList(); paintScopeCount(); });
    $('#mzs-sku-none').on('click', function() { state.draft = {}; paintSkuList(); paintScopeCount(); });
    $('#mzs-sku-addpaste').on('click', function() {
        const typed = String($('#mzs-sku-paste').val() || '').split(/[\r\n,;\t]+/).map(function(x) { return x.trim(); }).filter(Boolean);
        const known = {};
        allSkus().forEach(function(x) { known[norm(x)] = x; });
        const haveGrid = Object.keys(known).length > 0;
        let added = 0, unknown = 0;
        typed.forEach(function(x) {
            const key = norm(x);
            if (haveGrid && !known[key]) { unknown++; return; }
            if (!state.draft[key]) added++;
            state.draft[key] = known[key] || x;
        });
        $('#mzs-sku-paste').val('');
        setTemp('Added ' + added + ' SKU' + (added === 1 ? '' : 's') + (unknown ? ' (' + unknown + ' not found in this grid, skipped)' : '') + '. Click Apply to use the selection.');
        paintSkuList();
        paintScopeCount();
    });
    $('#mzs-scope-apply').on('click', applyScope);

    // ---- running discounts (SKUs this automation has put a discount on) ----
    const run = { loading: false, opened: false };
    function paintRun() {
        const m = state.members || {};
        const items = state.items || {};
        const total = Object.keys(items).length;
        $('#mzs-run-sum').text(state.loaded ? (total + ' SKU' + (total === 1 ? '' : 's') + ' on a discount now') : 'SKUs with a discount on ' + LABEL);
        const $list = $('#mzs-run-list'), $stamp = $('#mzs-run-stamp');
        if (!state.loaded) { $stamp.text(''); $list.html('<div class="mzs-run-msg">Loading…</div>'); return; }
        $stamp.text(run.loading ? 'Refreshing…' : (m.at ? 'Updated ' + ago(m.at) : 'No run yet'));
        const q = String($('#mzs-run-search').val() || '').trim().toLowerCase();
        let keys = Object.keys(items).sort(function(a, b) { return a.localeCompare(b, undefined, { numeric: true }); });
        if (!keys.length) { $list.html('<div class="mzs-run-msg">No SKU has a discount from this automation on ' + escHtml(LABEL) + ' right now.</div>'); return; }
        if (q) keys = keys.filter(function(k) { return k.toLowerCase().indexOf(q) >= 0; });
        let html = '<div class="mzs-run-camp"><span class="code">0 Sold</span><span class="pct">' + escHtml(String(state.pct)) + '% off</span>'
            + '<span class="meta">' + escHtml(String(total)) + ' SKUs</span></div>';
        if (!keys.length) html += '<div class="mzs-run-msg">No discounted SKU matches “' + escHtml(q) + '”.</div>';
        const gridRows = {};
        rows().forEach(function(d) { if (d && !isParent(d)) gridRows[norm(rowSku(d))] = d; });
        html += '<div class="mzs-run-list">';
        keys.forEach(function(k) {
            const it = items[k] || {};
            const d = gridRows[k];
            const ending = d && !(isZero(d) && inScope(d) && state.enabled);
            html += '<div class="mzs-run-row"><div class="mzs-run-skus"><span class="mzs-run-sku' + (ending ? ' off' : '') + '" title="'
                + (ending ? 'Sold, out of stock, out of scope or the switch is Off: the discount is taken off at the next run' : 'On discount') + '">'
                + escHtml(String(it.sku || k)) + '<span class="pc">' + escHtml(String(it.pct)) + '% off</span></span></div>'
                + '<span class="mzs-run-stamp">' + escHtml(money(it.orig)) + ' &rarr; ' + escHtml(money(it.cut)) + '</span></div>';
        });
        html += '</div>';
        $list.html(html);
    }
    function runToggle() {
        const $box = $('#mzs-run');
        const open = !$box.hasClass('open');
        $box.toggleClass('open', open);
        $('#mzs-run-toggle').attr('aria-expanded', open ? 'true' : 'false');
        $('#mzs-run-body').toggle(open);
        if (open && !run.opened) { run.opened = true; paintRun(); }
    }
    $('#mzs-run-toggle').on('click', runToggle).on('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); runToggle(); } });
    $('#mzs-run-search').on('input', paintRun);
    $('#mzs-run-refresh').on('click', function() { run.loading = true; paintRun(); load(false).always(function() { run.loading = false; paintRun(); }); });

    // ---- modal + history dot ----
    $('#mzs-btn').on('click', function() {
        const open = function() {
            clearTemp();
            resetDraft();
            histOpen = false;
            $('#mzs-hist').removeClass('show');
            paintChrome();
            const el = document.getElementById('mzs-modal');
            if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
            load(false);
        };
        if (state.ready) open(); else load(false).always(open);
    });
    $('#mzs-modal').on('click', '.mzs-slab-dot', function(e) {
        e.preventDefault(); e.stopPropagation();
        histOpen = !($('#mzs-hist').hasClass('show'));
        drawHist();
        const el = document.getElementById('mzs-hist');
        if (histOpen && el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    $('#mzs-hist').on('change', '.mzs-hist-range', drawHist);
    $('#mzs-hist').on('click', '.mzs-x', function() { histOpen = false; drawHist(); });
    $('#mzs-modal').on('hidden.bs.modal', function() { clearTemp(); histOpen = false; $('#mzs-hist').removeClass('show'); scheduleHistReport(); });

    // ---- live: follow the server job (minute poll, faster while the modal is open) and the grid ----
    let pollN = 0;
    setInterval(function() {
        if (document.hidden || !state.ready) return;
        pollN++;
        if (modalOpen() || pollN % 4 === 0) load(false);
    }, 15000);
    function bind() {
        let t = null;
        try { t = (typeof table !== 'undefined') ? table : null; } catch (e) { t = null; }
        if (!t || typeof t.on !== 'function') { setTimeout(bind, 400); return; }
        if (t._mzsBound) return;
        t._mzsBound = true;
        t.on('dataLoaded', function() { if (!state.ready) load(false); else paintChrome(); });
        try { if (typeof t.getDataCount === 'function' && t.getDataCount() > 0) load(false); } catch (e) {}
        setTimeout(function() { if (!state.ready) load(false); }, 1500);
    }
    bind();
})();
@endif
