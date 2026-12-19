{{--
  AliExpress 0 Sold Automation - same panel and live behaviour as the eBay "EL30 CPN" coupon and the TikTok 0 Sold:
  a toolbar button, a modal (switch, rule row, "run on" SKU picker, automation status, running list, history graph)
  and the "0 Sold" grid column. The server job (aliexpress:zero-sold-automation, every 10 min) does the work; the page
  only changes the settings and shows what the server did. AliExpress has no coupon API, so the "discount" is a
  temporary price cut (the old price is put back when the SKU sells or the switch goes Off).
  Include: button | modal | script.
--}}
@php
    $zsPart = $zsPart ?? 'button';
    $zsUrl = '/aliexpress-zero-sold-automation';
@endphp

@if ($zsPart === 'button')
    <button type="button" id="aezs-btn" class="btn btn-outline-secondary btn-sm pricing-filter-item aezs-btn"
        title="0 Sold Automation: a SKU with no sale in 30 days and stock gets a % price cut on AliExpress, and its old price back when it sells.">
        <i class="fas fa-tags"></i> 0 Sold Off
    </button>
@endif

@if ($zsPart === 'modal')
<style>

    .aezs-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .aezs .modal-content.aezs-content { border: 0; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 70px rgba(76, 29, 149, .35); background: #faf7ff; }
    .aezs-hero { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 16px; padding: 16px 22px; color: #fff;
        background: linear-gradient(120deg, #6d28d9, #db2777, #f97316, #6d28d9); background-size: 300% 300%; animation: aezsFlow 9s ease infinite; }
    .aezs-hero::after { content: ""; position: absolute; inset: 0; pointer-events: none;
        background: radial-gradient(circle at 12% 20%, rgba(255,255,255,.22), transparent 38%), radial-gradient(circle at 88% 85%, rgba(255,255,255,.16), transparent 40%); }
    .aezs-hero > * { position: relative; z-index: 1; }
    @keyframes aezsFlow { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
    .aezs-gif { width: 84px; height: 84px; border-radius: 20px; border: 3px solid rgba(255,255,255,.85); box-shadow: 0 8px 22px rgba(0,0,0,.25); flex: 0 0 auto; background: #fff; }
    .aezs-hero-text { flex: 1 1 240px; min-width: 0; }
    .aezs-hero .modal-title { font-size: 1.25rem; font-weight: 800; letter-spacing: .01em; text-shadow: 0 2px 8px rgba(0,0,0,.25); margin: 0; }
    .aezs-mkt { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 6px; padding: 3px 14px 3px 4px; border-radius: 999px; background: #fff; color: #3b0764; font-weight: 800; font-size: .85rem; box-shadow: 0 3px 10px rgba(0,0,0,.2); }
    .aezs-mkt img { width: 30px; height: 30px; border-radius: 50%; object-fit: contain; background: #fff; }
    .aezs-sub { font-size: .8rem; opacity: .92; margin-top: 2px; }
    .aezs-formula { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 999px; background: rgba(255,255,255,.2); border: 1px dashed rgba(255,255,255,.7); font-size: .74rem; font-weight: 700; letter-spacing: .02em; }
    .aezs-power { display: flex; align-items: center; gap: 10px; padding: 8px 14px; border-radius: 999px; background: rgba(255,255,255,.18); backdrop-filter: blur(4px); border: 1px solid rgba(255,255,255,.45); }
    .aezs-power .form-check-input { width: 3rem; height: 1.5rem; margin: 0; cursor: pointer; background-color: rgba(255,255,255,.45); border-color: rgba(255,255,255,.8); }
    .aezs-power .form-check-input:checked { background-color: #22c55e; border-color: #bbf7d0; box-shadow: 0 0 0 4px rgba(34,197,94,.3); }
    .aezs-power label { font-weight: 800; font-size: .9rem; margin: 0; white-space: nowrap; cursor: pointer; }
    .aezs-power label .fa-bolt { color: #fde047; margin-right: 2px; }
    .aezs-state { margin-left: 6px; padding: 2px 10px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.28); }
    .aezs-state.is-on { background: #16a34a; }
    .aezs-hero .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: .9; align-self: flex-start; }
    .aezs .modal-body { padding: 18px 22px 20px; background: linear-gradient(180deg, #faf7ff 0%, #fff5fa 100%); }
    .aezs-note { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-radius: 14px; font-size: .78rem; color: #4c1d95; background: #ede9fe; border: 1px solid #ddd6fe; margin-bottom: 14px; }
    .aezs-note i { color: #7c3aed; margin-top: 2px; }
    .aezs-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
    .aezs-table thead th { padding: 6px 6px; font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7c3aed; font-weight: 800; border: 0; background: transparent; }
    .aezs-table tbody tr { background: #fff; box-shadow: 0 2px 10px rgba(76, 29, 149, .08); transition: transform .15s ease, box-shadow .15s ease; }
    .aezs-table tbody tr:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(76, 29, 149, .16); }
    .aezs-table tbody td { padding: 10px 6px; border: 0; vertical-align: middle; }
    .aezs-table tbody td:first-child { border-radius: 14px 0 0 14px; border-left: 6px solid var(--c, #7c3aed); }
    .aezs-table tbody td:last-child { border-radius: 0 14px 14px 0; }
    .aezs-input { width: 78px !important; border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; color: #3b0764; text-align: center; transition: border-color .15s, box-shadow .15s; }
    .aezs-input:focus { border-color: var(--c, #7c3aed); box-shadow: 0 0 0 3px color-mix(in srgb, var(--c, #7c3aed) 22%, transparent); }
    .aezs-count { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px 4px 14px; border-radius: 999px; font-weight: 800; font-size: 1rem; color: #fff;
        background: linear-gradient(135deg, var(--c, #7c3aed), color-mix(in srgb, var(--c, #7c3aed) 55%, #ec4899)); box-shadow: 0 3px 10px color-mix(in srgb, var(--c, #7c3aed) 40%, transparent); }
    .aezs-slab-dot { display: inline-block; width: 13px; height: 13px; border-radius: 50%; cursor: pointer; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(15,23,42,.25); background: #9ca3af; transition: transform .15s; }
    .aezs-slab-dot:hover { transform: scale(1.35); }
    .aezs-slab-dot.up { background: #22c55e; animation: aezsPulse 1.8s infinite; }
    .aezs-slab-dot.down { background: #ef4444; animation: aezsPulse 1.8s infinite; }
    .aezs-slab-dot.flat { background: #eab308; }
    @keyframes aezsPulse { 0% { box-shadow: 0 0 0 0 rgba(255,255,255,.9), 0 0 0 1px rgba(15,23,42,.25); } 70% { box-shadow: 0 0 0 7px rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } 100% { box-shadow: 0 0 0 0 rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } }
    .aezs-pct { display: inline-flex; align-items: center; border: 2px solid #ede9fe; border-radius: 10px; background: #fff; overflow: hidden; }
    .aezs-pct input { width: 56px !important; border: 0 !important; box-shadow: none !important; text-align: center; font-weight: 800; color: #be185d; background: transparent; }
    .aezs-pct span { padding: 0 10px 0 2px; font-weight: 800; color: #db2777; }
    .aezs-code { display: inline-block; white-space: nowrap; padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: .75rem; letter-spacing: .06em; color: #9ca3af; border: 2px dashed #e5e7eb; background: #f9fafb; }
    .aezs-code.is-on { color: #fff; border-color: rgba(255,255,255,.75); background: linear-gradient(135deg, #7c3aed, #db2777); box-shadow: 0 3px 10px rgba(219, 39, 119, .35); }
    .aezs-del { width: 30px; height: 30px; border-radius: 50%; border: 0; background: #fee2e2; color: #dc2626; font-weight: 800; line-height: 1; transition: transform .15s, background .15s; }
    .aezs-del:hover { background: #dc2626; color: #fff; transform: rotate(90deg); }
    .aezs-add { border: 0; border-radius: 999px; padding: 8px 20px; font-weight: 800; color: #fff; background: linear-gradient(135deg, #06b6d4, #6366f1, #a855f7); box-shadow: 0 4px 14px rgba(99, 102, 241, .4); transition: transform .15s; }
    .aezs-add:hover { transform: translateY(-2px) scale(1.03); color: #fff; }
    .aezs-status { display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: .8rem; font-weight: 600; color: #6b21a8; }
    .aezs-status::before { content: ""; width: 9px; height: 9px; border-radius: 50%; background: #a855f7; animation: aezsPulse 1.8s infinite; }
    .aezs-hist { display: none; margin-top: 16px; padding: 14px 16px 12px; border-radius: 18px; background: #fff; border: 2px solid color-mix(in srgb, var(--c, #7c3aed) 35%, #fff); box-shadow: 0 8px 26px rgba(76, 29, 149, .12); animation: aezsIn .25s ease; }
    .aezs-hist.show { display: block; }
    @keyframes aezsIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .aezs-hist-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
    .aezs-hist-title { font-weight: 800; color: #3b0764; flex: 1 1 auto; }
    .aezs-hist-title small { display: block; font-weight: 600; color: #7c3aed; }
    .aezs-hist select { border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; font-size: .78rem; padding: 3px 8px; }
    .aezs-hist .aezs-x { border: 0; background: #f3e8ff; color: #7c3aed; width: 28px; height: 28px; border-radius: 50%; font-weight: 800; }
    .aezs-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
    .aezs-chip { padding: 3px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .aezs-chip.up { color: #166534; background: #dcfce7; }
    .aezs-chip.down { color: #991b1b; background: #fee2e2; }
    .aezs-svg { width: 100%; height: auto; display: block; }
    .aezs-svg .line { fill: none; stroke: var(--c, #7c3aed); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 1; stroke-dashoffset: 1; animation: aezsDraw 1.1s ease forwards; }
    @keyframes aezsDraw { to { stroke-dashoffset: 0; } }
    .aezs-svg .pt { fill: #fff; stroke: var(--c, #7c3aed); stroke-width: 2.5; cursor: pointer; transition: r .12s; }
    .aezs-svg .pt:hover { r: 7; }
    .aezs-svg .grid { stroke: #ede9fe; stroke-width: 1; }
    .aezs-svg text { font-size: 11px; font-weight: 700; fill: #6b7280; }
    .aezs-scope { margin-top: 16px; padding: 14px 16px; border-radius: 18px; background: #fff; border: 2px solid #ede9fe; box-shadow: 0 6px 20px rgba(76, 29, 149, .08); }
    /* Row one: title on the left, "N selected" pill on the right (it shortens with "…" instead of wrapping). Row two: the two options. Same at every modal width. */
    .aezs-scope-head { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
    .aezs-scope-top { flex: 1 1 100%; min-width: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .aezs-scope-head b { flex: 0 0 auto; color: #3b0764; white-space: nowrap; }
    .aezs-scope-modes { flex: 1 1 100%; display: flex; flex-wrap: wrap; gap: 6px 18px; }
    .aezs-scope-head label { margin: 0; font-weight: 700; font-size: .85rem; color: #4c1d95; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
    .aezs-scope-count { flex: 0 1 auto; min-width: 5.6rem; max-width: 100%; margin-left: auto; padding: 2px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; line-height: 1.5; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #4c1d95; background: #f3e8ff; }
    .aezs-scope-count:empty { display: none; }
    .aezs-scope-count.dirty { color: #92400e; background: #fef3c7; }
    .aezs-scope-body { margin-top: 12px; }
    .aezs-scope-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; }
    .aezs-scope-tools input[type=search] { flex: 1 1 200px; min-width: 160px; border-radius: 10px; border: 2px solid #ede9fe; padding: 4px 10px; font-size: .82rem; }
    .aezs-mini { border: 0; border-radius: 999px; padding: 4px 12px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .aezs-mini:hover { background: #e9d5ff; }
    .aezs-sku-list { max-height: 210px; overflow: auto; border: 2px solid #ede9fe; border-radius: 12px; padding: 6px 10px; display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 2px 12px; background: #faf7ff; }
    .aezs-sku-list label { margin: 0; font-size: .78rem; font-weight: 600; color: #374151; display: flex; align-items: center; gap: 6px; padding: 2px 0; cursor: pointer; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .aezs-sku-more { grid-column: 1 / -1; font-size: .74rem; color: #7c3aed; font-weight: 700; padding: 4px 0; }
    .aezs-paste { width: 100%; margin-top: 8px; border-radius: 10px; border: 2px solid #ede9fe; padding: 6px 10px; font-size: .8rem; min-height: 54px; }
    .aezs-scope-note { font-size: .74rem; color: #6b21a8; margin-top: 6px; }
    .aezs-empty { padding: 24px 0; text-align: center; color: #7c3aed; font-weight: 700; }
    /* Coupon Automation switch: strict 0-sold coupon run by the server, separate from the coupon switch above */
    .aezs-auto { margin-top: 16px; padding: 12px 16px; border-radius: 18px; background: #fff; border: 2px solid #fde68a; box-shadow: 0 6px 20px rgba(217, 119, 6, .10); }
    .aezs-auto-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .aezs-auto-row b { color: #92400e; }
    .aezs-auto-state { font-size: .72rem; font-weight: 800; padding: 2px 10px; border-radius: 999px; background: #f3f4f6; color: #374151; }
    .aezs-auto-state.on { background: #dcfce7; color: #166534; }
    .aezs-auto-last { font-size: .72rem; color: #6b7280; margin-left: auto; }
    /* Running coupons: SKUs that have a 0-sold coupon RUNNING on eBay 1 / 2 / 3, with their eBay link */
    .aezs-run { margin-top: 16px; border-radius: 18px; background: #fff; border: 2px solid #dcfce7; box-shadow: 0 6px 20px rgba(22, 163, 74, .10); overflow: hidden; }
    .aezs-run-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 16px; cursor: pointer; user-select: none; color: #14532d; background: linear-gradient(90deg, #f0fdf4, #fff); }
    .aezs-run-head b { white-space: nowrap; }
    .aezs-run-live { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #22c55e; margin-right: 6px; animation: aezsLive 1.8s infinite; }
    @keyframes aezsLive { 0% { box-shadow: 0 0 0 0 rgba(34,197,94,.6); } 70% { box-shadow: 0 0 0 7px rgba(34,197,94,0); } 100% { box-shadow: 0 0 0 0 rgba(34,197,94,0); } }
    .aezs-run-sum { flex: 1 1 auto; min-width: 0; font-size: .74rem; font-weight: 700; color: #166534; opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .aezs-run-caret { transition: transform .2s; color: #16a34a; }
    .aezs-run.open .aezs-run-caret { transform: rotate(180deg); }
    .aezs-run-body { padding: 4px 16px 14px; }
    .aezs-run-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0 10px; }
    .aezs-run-tab { border: 2px solid #dcfce7; background: #fff; color: #14532d; border-radius: 999px; padding: 4px 14px; font-size: .8rem; font-weight: 800; cursor: pointer; transition: background .15s, transform .15s; }
    .aezs-run-tab:hover { background: #f0fdf4; transform: translateY(-1px); }
    .aezs-run-tab.active { color: #fff; border-color: #16a34a; background: linear-gradient(135deg, #16a34a, #22c55e); box-shadow: 0 3px 10px rgba(22, 163, 74, .35); }
    .aezs-run-tab .n { margin-left: 6px; padding: 1px 8px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.08); }
    .aezs-run-tab.active .n { background: rgba(255,255,255,.28); }
    .aezs-run-stamp { font-size: .7rem; color: #6b7280; margin-left: auto; }
    .aezs-run-camp { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 12px 0 6px; font-size: .78rem; font-weight: 800; color: #14532d; }
    .aezs-run-camp .code { padding: 2px 10px; border-radius: 8px; color: #fff; letter-spacing: .05em; background: linear-gradient(135deg, #7c3aed, #db2777); }
    .aezs-run-camp .pct { padding: 2px 10px; border-radius: 999px; background: #dcfce7; color: #166534; }
    .aezs-run-camp .meta { font-weight: 600; color: #6b7280; }
    .aezs-run-list { max-height: 300px; overflow: auto; border: 2px solid #dcfce7; border-radius: 12px; background: #f7fdf9; }
    .aezs-run-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 6px 12px; border-bottom: 1px solid #e7f5ec; font-size: .8rem; }
    .aezs-run-row:last-child { border-bottom: 0; }
    .aezs-run-row:hover { background: #ecfdf3; }
    .aezs-run-skus { display: flex; flex-wrap: wrap; gap: 4px 6px; min-width: 0; }
    .aezs-run-sku { padding: 1px 9px; border-radius: 999px; background: #fff; border: 1px solid #bbf7d0; font-weight: 700; color: #14532d; word-break: break-word; }
    .aezs-run-sku.none { border-style: dashed; color: #9ca3af; font-weight: 600; }
    .aezs-run-link { white-space: nowrap; font-weight: 800; font-size: .74rem; color: #4338ca; text-decoration: none; padding: 2px 10px; border-radius: 999px; background: #eef2ff; }
    .aezs-run-link:hover { background: #e0e7ff; color: #3730a3; text-decoration: underline; }
    .aezs-run-msg { padding: 18px 12px; text-align: center; font-size: .8rem; font-weight: 700; color: #166534; }
    .aezs-run-msg.err { color: #b91c1c; }

    .aezs-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .aezs-run-sku .pc { margin-left: 6px; padding: 0 6px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: .7rem; }
    .aezs-run-sku.off { border-style: dashed; color: #92400e; border-color: #fcd34d; background: #fffbeb; }
    .aezs-prev { margin-top: 8px; font-size: .78rem; padding: 8px 12px; border-radius: 12px; background: #f5f3ff; color: #4c1d95; border: 1px solid #ddd6fe; }
    .aezs-prev.err { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
</style>
<div class="modal fade aezs" id="aezs-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content aezs-content">
            <div class="aezs-hero">
                <img class="aezs-gif" src="{{ asset('images/ebay-coupon.gif') }}" alt="Discount">
                <div class="aezs-hero-text">
                    <span class="aezs-mkt"><i class="fas fa-store" style="margin-left:10px;"></i> AliExpress</span>
                    <h5 class="modal-title">0 Sold Price Cut</h5>
                    <div class="aezs-sub">Every SKU with no sale in the last 30 days and stock gets a % price cut on AliExpress. When it sells, its old price comes back.</div>
                    <span class="aezs-formula">0 Sold = no sale in 30 days and INV &gt; 0</span>
                </div>
                <div class="aezs-power form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="aezs-switch">
                    <label class="form-check-label" for="aezs-switch" title="On: the server cuts the price of 0-sold SKUs and puts the old price back when they sell, every 10 minutes, even with this page closed. Off: every cut price is put back."><i class="fas fa-bolt"></i> Automation <span class="aezs-state" id="aezs-switch-state">Off</span></label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="aezs-note">
                    <i class="fas fa-lightbulb"></i>
                    <div>AliExpress has no coupon API, so the "discount" is a temporary <b>price cut</b> (<b>1&ndash;80</b> %) through the same price push as this page. INV must be above 0. The old price is remembered and put back when the SKU sells, when INV runs out, or when you turn the switch Off. A SKU whose cut price would not cover LP + Ship is skipped, and a price somebody else changed is never overwritten. Changing the % updates the SKUs already cut at the next run. Click the colored dot next to the SKUs count to see the daily history.</div>
                </div>
                <div class="table-responsive">
                    <table class="aezs-table">
                        <thead>
                            <tr>
                                <th>Sold L30 From</th>
                                <th>Sold L30 To</th>
                                <th class="text-center">SKUs</th>
                                <th>Price cut %</th>
                                <th>AliExpress price</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="--c:#ef4444;">
                                <td><input type="number" class="form-control form-control-sm aezs-input" value="0" disabled></td>
                                <td><input type="number" class="form-control form-control-sm aezs-input" value="0" disabled></td>
                                <td class="text-center"><span class="aezs-count"><span id="aezs-count">0</span><span class="aezs-slab-dot none" id="aezs-dot" title="Click for history"></span></span></td>
                                <td><div class="aezs-pct"><input type="number" min="1" max="80" step="1" class="form-control form-control-sm" id="aezs-pct" value="5"><span>%</span></div></td>
                                <td><span class="aezs-code" id="aezs-code">&mdash;</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="aezs-scope" id="aezs-scope">
                    <div class="aezs-scope-head">
                        <div class="aezs-scope-top">
                            <b><i class="fas fa-check-square me-1"></i> Run price cut on</b>
                            <span class="aezs-scope-count" id="aezs-scope-count"></span>
                        </div>
                        <div class="aezs-scope-modes">
                            <label><input type="radio" name="aezs-scope-mode" value="all" checked> All SKUs</label>
                            <label><input type="radio" name="aezs-scope-mode" value="selected"> Selected SKUs only</label>
                        </div>
                    </div>
                    <div class="aezs-scope-body" id="aezs-scope-body" style="display:none;">
                        <div class="aezs-scope-tools">
                            <input type="search" id="aezs-sku-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="aezs-mini" id="aezs-sku-all">Select all matching</button>
                            <button type="button" class="aezs-mini" id="aezs-sku-none">Clear selection</button>
                        </div>
                        <div class="aezs-sku-list" id="aezs-sku-list"></div>
                        <textarea class="aezs-paste" id="aezs-sku-paste" placeholder="Or paste SKUs here (comma or one per line)"></textarea>
                        <button type="button" class="aezs-mini mt-1" id="aezs-sku-addpaste">Add pasted SKUs</button>
                        <div class="aezs-scope-note">The price cut then applies only to the selected SKUs. A SKU that is not selected gets no cut, and one it already has gets its old price back at the next run after you click Apply.</div>
                    </div>
                    <button type="button" class="aezs-add mt-2" id="aezs-scope-apply"><i class="fas fa-check me-1"></i> Apply</button>
                </div>
                <div class="aezs-auto" id="aezs-auto">
                    <div class="aezs-auto-row">
                        <b><i class="fas fa-robot me-1"></i> Automation</b>
                        <span class="aezs-auto-state" id="aezs-auto-state">Loading…</span>
                        <button type="button" class="aezs-mini" id="aezs-check-btn" title="Read the orders now (read-only, no price is changed) and show what the next run would do"><i class="fas fa-search me-1"></i> Check what the next run does</button>
                        <span class="aezs-auto-last" id="aezs-auto-last"></span>
                    </div>
                    <div class="aezs-prev" id="aezs-prev" style="display:none;"></div>
                    <div class="aezs-scope-note">Every 10 minutes (and right after each 30-minute order sync) the server cuts the price of SKUs with <b>no sale in 30 days</b> (and INV above 0) and puts the old price back on SKUs that <b>sold</b>, even with this page closed. Sales come from the stored AliExpress orders plus a live read of the last 3 days of orders, so a sale is seen within one run. If the live order read fails, nothing new is cut. Turning the switch <b>Off</b> puts every cut price back. The S PRC of a cut SKU follows the cut price, and the Sprc Dil / blue-triangle pushes skip it. Default Off.</div>
                </div>
                <div class="aezs-run" id="aezs-run">
                    <div class="aezs-run-head" id="aezs-run-toggle" role="button" tabindex="0" aria-expanded="false">
                        <b><span class="aezs-run-live"></span><i class="fas fa-tags me-1"></i> Running price cuts</b>
                        <span class="aezs-run-sum" id="aezs-run-sum">SKUs whose price is cut on AliExpress</span>
                        <i class="fas fa-chevron-down aezs-run-caret"></i>
                    </div>
                    <div class="aezs-run-body" id="aezs-run-body" style="display:none;">
                        <div class="aezs-scope-tools">
                            <input type="search" id="aezs-run-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="aezs-mini" id="aezs-run-refresh"><i class="fas fa-sync-alt me-1"></i> Refresh</button>
                            <span class="aezs-run-stamp" id="aezs-run-stamp"></span>
                        </div>
                        <div id="aezs-run-list"></div>
                        <div class="aezs-scope-note">The SKUs whose price the automation has cut, with the old price it will put back. A SKU shown dashed has sold or is out of the scope and gets its old price back at the next run.</div>
                    </div>
                </div>
                <div class="aezs-status" id="aezs-status"></div>
                <div class="aezs-hist" id="aezs-hist">
                    <div class="aezs-hist-head">
                        <div class="aezs-hist-title"><span class="aezs-hist-name"></span><small>0-sold SKUs with stock per day (daily snapshot)</small></div>
                        <select class="aezs-hist-range" aria-label="Range">
                            <option value="7">7 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="90">90 days</option>
                            <option value="0">All</option>
                        </select>
                        <button type="button" class="aezs-x" aria-label="Close history">×</button>
                    </div>
                    <div class="aezs-chips"></div>
                    <div class="aezs-chart"></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if ($zsPart === 'script')
(function() {
    const url = @json($zsUrl);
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
    // 0 sold = listed on AliExpress, INV above 0 and no sale in the last 30 days (zs_l30 = units sold from the stored orders;
    // not the AL30 column, which comes from an uploaded sheet). The server also reads the last 3 days of orders live and skips
    // SKUs that cannot be cut.
    function isListed(d) { return d && !d.is_missing_aliexpress && (parseFloat(d.price) || 0) > 0 && String(d.ae_product_id || '').trim() !== ''; }
    function isZero(d) { return d && !isParent(d) && isListed(d) && (parseFloat(d.inv) || 0) > 0 && (parseFloat(d.zs_l30) || 0) <= 0; }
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
    window.AEZS = {
        cellHtml: function(d, parent) {
            if (parent) return '<span style="color:#6c757d;">-</span>';
            const live = livePct(d);
            const it = liveItem(d);
            const want = wanted(d);
            const was = it ? ' (was ' + money(it.orig) + ', now ' + money(it.cut) + ')' : '';
            if (live !== null && want) {
                const same = Math.abs(live - state.pct) < 0.01;
                return '<span style="color:#198754;font-weight:700;font-size:11px;" title="' + live + '% price cut is live on AliExpress' + was
                    + (same ? '' : '. The next run changes it to ' + state.pct + '%') + '">' + live + '% OFF' + (same ? '' : ' &rarr; ' + state.pct) + '</span>';
            }
            if (live !== null) {
                return '<span style="color:#dc3545;font-weight:600;font-size:11px;" title="Sold, out of stock, out of scope or the switch is Off: the next run puts the old price back' + was + '">' + live + '% off &middot; ending</span>';
            }
            if (want) {
                return '<span style="color:#6c757d;font-weight:600;font-size:11px;" title="Waiting: the next run (every 10 min) cuts the price by ' + state.pct + '%, unless it is skipped (cut price below cost, no AliExpress stock, price changed elsewhere)">' + state.pct + '% queued</span>';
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
        $('#aezs-btn').toggleClass('btn-outline-secondary', !on).toggleClass('btn-primary', on)
            .html('<i class="fas fa-tags"></i> ' + label);
        $('#aezs-switch').prop('checked', on);
        $('#aezs-switch-state').text(on ? 'On' : 'Off').toggleClass('is-on', on);
        const pctEl = document.getElementById('aezs-pct');
        if (pctEl && document.activeElement !== pctEl) pctEl.value = state.pct;
        $('#aezs-code').text(state.pct + '% OFF').addClass('is-on');
        $('#aezs-count').text(rows().length ? zeroCount() : '…');
        paintDot();
        paintAuto();
        paintScopeCount();
        repaintColumn();
        scheduleHistReport();
    }
    function paintAuto() {
        const on = !!state.enabled;
        $('#aezs-auto-state').text(on ? 'ON · server runs every 10 min' : 'OFF').toggleClass('on', on);
        const l = state.last;
        let t = '';
        if (l && l.finished_at) {
            t = 'Last run ' + new Date(l.finished_at).toLocaleString() + ': ' + (l.status || '?')
                + ' · cut ' + ((l.enrolled || 0) + (l.updated || 0)) + ' · put back ' + (l.removed || 0) + ' · failed ' + (l.failed || 0)
                + (l.deferred ? ' · ' + l.deferred + ' waiting' : '')
                + (l.additions_blocked ? ' · nothing cut: ' + l.additions_blocked : '');
        } else if (on) {
            t = 'No run yet';
        }
        $('#aezs-auto-last').text(t);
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
        $('#aezs-dot').attr('class', 'aezs-slab-dot ' + cls).attr('title', tip);
        if (histOpen) drawHist();
    }
    function dLabel(ymd) { return new Date(ymd + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: '2-digit' }); }
    function chartSvg(pts, color) {
        if (!pts.length) return '<div class="aezs-empty">No history yet. Today\'s count is saved automatically.</div>';
        const W = 700, H = 230, pl = 44, pr = 16, pt = 14, pb = 34;
        let max = Math.max.apply(null, pts.map(function(p) { return p.v; }));
        let min = Math.min.apply(null, pts.map(function(p) { return p.v; }));
        if (max === min) { max += 1; min = Math.max(0, min - 1); }
        const pad = (max - min) * 0.15;
        const hi = max + pad, lo = Math.max(0, min - pad);
        const x = function(i) { return pts.length === 1 ? pl + (W - pl - pr) / 2 : pl + (W - pl - pr) * i / (pts.length - 1); };
        const y = function(v) { return pt + (H - pt - pb) * (1 - (v - lo) / (hi - lo)); };
        let svg = '<svg class="aezs-svg" viewBox="0 0 ' + W + ' ' + H + '" style="--c:' + color + ';">'
            + '<defs><linearGradient id="aezsg" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="' + color + '" stop-opacity="0.38"/><stop offset="100%" stop-color="' + color + '" stop-opacity="0.02"/></linearGradient></defs>';
        for (let k = 0; k <= 4; k++) {
            const gv = lo + (hi - lo) * k / 4, gy = y(gv);
            svg += '<line class="grid" x1="' + pl + '" y1="' + gy + '" x2="' + (W - pr) + '" y2="' + gy + '"/><text x="' + (pl - 8) + '" y="' + (gy + 4) + '" text-anchor="end">' + Math.round(gv) + '</text>';
        }
        const line = pts.map(function(p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ',' + y(p.v).toFixed(1); }).join(' ');
        if (pts.length > 1) {
            svg += '<path d="' + line + ' L' + x(pts.length - 1).toFixed(1) + ',' + (H - pb) + ' L' + x(0).toFixed(1) + ',' + (H - pb) + ' Z" fill="url(#aezsg)"/><path class="line" pathLength="1" d="' + line + '"/>';
        }
        const step = Math.max(1, Math.ceil(pts.length / 8));
        pts.forEach(function(p, i) {
            svg += '<circle class="pt" cx="' + x(i).toFixed(1) + '" cy="' + y(p.v).toFixed(1) + '" r="5"><title>' + dLabel(p.d) + ': ' + p.v + ' SKUs</title></circle>';
            if (i % step === 0 || i === pts.length - 1) svg += '<text x="' + x(i).toFixed(1) + '" y="' + (H - 12) + '" text-anchor="middle">' + dLabel(p.d) + '</text>';
        });
        return svg + '</svg>';
    }
    function drawHist() {
        const $panel = $('#aezs-hist');
        if (!histOpen) { $panel.removeClass('show'); return; }
        let pts = series();
        const range = parseInt($panel.find('.aezs-hist-range').val(), 10) || 0;
        if (range > 0 && pts.length) {
            const end = new Date(pts[pts.length - 1].d + 'T12:00:00');
            end.setDate(end.getDate() - (range - 1));
            const cut = end.toISOString().slice(0, 10);
            pts = pts.filter(function(p) { return p.d >= cut; });
        }
        $panel.css('--c', COLOR);
        $panel.find('.aezs-hist-name').text('AliExpress SKUs with no sale in 30 days and stock');
        const vals = pts.map(function(p) { return p.v; });
        const last = vals.length ? vals[vals.length - 1] : null;
        const prev = vals.length > 1 ? vals[vals.length - 2] : null;
        let chips = '';
        if (last !== null) chips += '<span class="aezs-chip">Now ' + last + '</span>';
        if (prev !== null) {
            const d = last - prev;
            chips += '<span class="aezs-chip ' + (d < 0 ? 'up' : (d > 0 ? 'down' : '')) + '">' + (d > 0 ? '▲ +' : (d < 0 ? '▼ ' : '● ')) + d + ' vs prior</span>';
        }
        if (vals.length) {
            chips += '<span class="aezs-chip">Peak ' + Math.max.apply(null, vals) + '</span><span class="aezs-chip">Low ' + Math.min.apply(null, vals) + '</span><span class="aezs-chip">' + vals.length + ' day' + (vals.length === 1 ? '' : 's') + '</span>';
        }
        chips += '<span class="aezs-chip">Price cut now ' + Object.keys(state.items).length + '</span>';
        $panel.find('.aezs-chips').html(chips);
        $panel.find('.aezs-chart').html(chartSvg(pts, COLOR));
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
    function modalOpen() { const el = document.getElementById('aezs-modal'); return !!(el && el.classList.contains('show')); }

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
        return $.get(url, refresh ? { refresh: 1 } : {}).done(apply).fail(function() { $('#aezs-status').text('Could not load the 0 Sold setting.'); });
    }
    function save(body, msg) {
        $('#aezs-status').text(msg || 'Saving…');
        return $.ajax({ url: url, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': csrf() }, data: JSON.stringify(body) })
            .done(function(res) { apply(res); $('#aezs-status').text('Saved. The server applies it at the next run (every 10 minutes).'); })
            .fail(function() { $('#aezs-status').text('Could not save the setting.'); loadSettingsBack(); });
    }
    function loadSettingsBack() { load(false); }
    function scheduleApplyPct() {
        clearTimeout(applyTimer);
        applyTimer = setTimeout(function() {
            const v = Math.max(1, Math.min(80, Math.round(Number($('#aezs-pct').val()) || state.pct)));
            $('#aezs-pct').val(v);
            if (v === state.pct) return;
            state.pct = v;
            paintChrome();
            save({ pct: v }, 'Saving ' + v + '%…');
        }, 500);
    }
    $('#aezs-pct').on('change input', scheduleApplyPct);
    $('#aezs-switch').on('change', function() {
        const want = $(this).is(':checked');
        const msg = want
            ? 'Turn 0 Sold Automation ON for AliExpress?\n\nEvery 10 minutes the server will CUT THE PRICE by ' + state.pct + '% of every SKU with no sale in 30 days and stock (' + zeroCount() + ' on this page right now), and put the old price back when a SKU sells, with this page closed. Prices that someone else changed are never overwritten.\n\nTip: click "Check what the next run does" first to see the list.'
            : 'Turn 0 Sold Automation OFF for AliExpress?\n\nEvery price the automation cut (' + Object.keys(state.items).length + ' SKUs now) is put back to its old price at the next run.';
        if (!window.confirm(msg)) { $(this).prop('checked', !want); return; }
        state.enabled = want;
        paintChrome();
        save({ enabled: want });
    });
    $('#aezs-check-btn').on('click', function() {
        const $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Reading orders…');
        $('#aezs-prev').hide();
        load(true).done(function(res) {
            const p = res && res.preview;
            const $p = $('#aezs-prev').removeClass('err').show();
            if (!p || p.status === 'failed') {
                $p.addClass('err').text('Check failed: ' + ((p && (p.message || (p.errors || [])[0])) || 'unknown error') + '. Nothing was changed.');
                return;
            }
            let t = 'Next run would cut the price of ' + (p.to_enrol || 0) + ' SKU(s), change the % on ' + (p.to_update || 0) + ' and put the old price back on ' + (p.to_remove || 0) + ' (' + (p.eligible || 0) + ' have no sale in 30 days and stock).';
            if (p.deferred) t += ' ' + p.deferred + ' wait for a later run (per-run limit).';
            if (p.skipped_no_stock) t += ' ' + p.skipped_no_stock + ' skipped: no AliExpress stock.';
            if (p.skipped_below_cost) t += ' ' + p.skipped_below_cost + ' skipped: the cut price would not cover LP + Ship.';
            if (p.skipped_cooldown) t += ' ' + p.skipped_cooldown + ' skipped: waiting after a failed or changed price.';
            if (p.released) t += ' ' + p.released + ' released (price changed elsewhere or listing gone).';
            if (!p.switch_on) t += ' The switch is Off, so nothing happens until you turn it On.';
            if (p.additions_blocked) t += ' No new SKU is cut right now: ' + p.additions_blocked + '.';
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
    function draftMode() { return $('input[name="aezs-scope-mode"]:checked').val() === 'selected' ? 'selected' : 'all'; }
    function resetDraft() {
        state.draft = {};
        state.selected.forEach(function(x) { state.draft[norm(x)] = x; });
        $('input[name="aezs-scope-mode"][value="' + state.scope + '"]').prop('checked', true);
        $('#aezs-sku-search').val('');
        $('#aezs-sku-paste').val('');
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
        const q = String($('#aezs-sku-search').val() || '').trim().toUpperCase();
        const all = allSkus();
        return q ? all.filter(function(x) { return x.toUpperCase().indexOf(q) !== -1; }) : all;
    }
    function paintScopeCount() {
        const mode = draftMode();
        const sameList = draftCount() === state.selected.length && state.selected.every(function(x) { return !!state.draft[norm(x)]; });
        const dirty = mode !== state.scope || (mode === 'selected' && !sameList);
        const label = mode === 'selected' ? (draftCount() + ' selected' + (dirty ? ' · not applied yet' : '')) : (dirty ? 'not applied yet' : 'every SKU');
        $('#aezs-scope-count').text(label).attr('title', label).toggleClass('dirty', dirty);
    }
    function paintSkuList() {
        const MAX = 200, list = matchingSkus();
        let html = list.slice(0, MAX).map(function(sku) {
            return '<label title="' + escHtml(sku) + '"><input type="checkbox" class="aezs-sku" data-sku="' + escHtml(sku) + '"' + (state.draft[norm(sku)] ? ' checked' : '') + '> ' + escHtml(sku) + '</label>';
        }).join('');
        if (!list.length) html = '<div class="aezs-sku-more">' + (rows().length ? 'No SKU matches.' : 'The grid has not loaded yet.') + '</div>';
        else if (list.length > MAX) html += '<div class="aezs-sku-more">Showing ' + MAX + ' of ' + list.length + ' matching SKUs. Narrow the search, or use “Select all matching”.</div>';
        $('#aezs-sku-list').html(html);
    }
    function paintScope() {
        const selected = draftMode() === 'selected';
        $('#aezs-scope-body').toggle(selected);
        if (selected) paintSkuList();
        paintScopeCount();
    }
    let tempMsg = null, tempPrev = '';
    function setTemp(msg) {
        const $st = $('#aezs-status');
        if (tempMsg === null || $st.text() !== tempMsg) tempPrev = $st.text();
        tempMsg = msg;
        $st.text(msg);
    }
    function clearTemp() {
        if (tempMsg === null) return;
        const $st = $('#aezs-status');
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
            if (!window.confirm('Run the price cut only on ' + skus.length + ' selected SKU' + (skus.length === 1 ? '' : 's') + '?\n\nEvery other SKU gets no cut, and one it already has gets its old price back at the next run.')) { clearTemp(); return; }
        }
        clearTemp();
        setApplied(mode, skus);
        paintScope();
        paintChrome();
        save({ scope: mode, selected_skus: mode === 'selected' ? skus : [] });
    }
    $('#aezs-scope').on('change', 'input[name="aezs-scope-mode"]', paintScope);
    let searchTimer = null;
    $('#aezs-sku-search').on('input', function() { clearTimeout(searchTimer); searchTimer = setTimeout(paintSkuList, 200); });
    $('#aezs-sku-list').on('change', '.aezs-sku', function() {
        const sku = String($(this).attr('data-sku') || '');
        if (this.checked) state.draft[norm(sku)] = sku; else delete state.draft[norm(sku)];
        paintScopeCount();
    });
    $('#aezs-sku-all').on('click', function() { matchingSkus().forEach(function(x) { state.draft[norm(x)] = x; }); paintSkuList(); paintScopeCount(); });
    $('#aezs-sku-none').on('click', function() { state.draft = {}; paintSkuList(); paintScopeCount(); });
    $('#aezs-sku-addpaste').on('click', function() {
        const typed = String($('#aezs-sku-paste').val() || '').split(/[\r\n,;\t]+/).map(function(x) { return x.trim(); }).filter(Boolean);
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
        $('#aezs-sku-paste').val('');
        setTemp('Added ' + added + ' SKU' + (added === 1 ? '' : 's') + (unknown ? ' (' + unknown + ' not found in this grid, skipped)' : '') + '. Click Apply to use the selection.');
        paintSkuList();
        paintScopeCount();
    });
    $('#aezs-scope-apply').on('click', applyScope);

    // ---- running price cuts (SKUs whose price the automation has cut, with the old price it will put back) ----
    const run = { loading: false, opened: false };
    function paintRun() {
        const m = state.members || {};
        const items = state.items || {};
        const total = Object.keys(items).length;
        $('#aezs-run-sum').text(state.loaded ? (total + ' SKU' + (total === 1 ? '' : 's') + ' with a price cut now') : 'SKUs whose price is cut on AliExpress');
        const $list = $('#aezs-run-list'), $stamp = $('#aezs-run-stamp');
        if (!state.loaded) { $stamp.text(''); $list.html('<div class="aezs-run-msg">Loading…</div>'); return; }
        $stamp.text(run.loading ? 'Refreshing…' : (m.at ? 'Updated ' + ago(m.at) : 'No run yet'));
        const q = String($('#aezs-run-search').val() || '').trim().toLowerCase();
        let keys = Object.keys(items).sort(function(a, b) { return a.localeCompare(b, undefined, { numeric: true }); });
        if (!keys.length) { $list.html('<div class="aezs-run-msg">No SKU has a price cut on AliExpress right now.</div>'); return; }
        if (q) keys = keys.filter(function(k) { return k.toLowerCase().indexOf(q) >= 0; });
        let html = '<div class="aezs-run-camp"><span class="code">0 Sold</span><span class="pct">' + escHtml(String(state.pct)) + '% cut</span>'
            + '<span class="meta">' + escHtml(String(total)) + ' SKUs</span></div>';
        if (!keys.length) html += '<div class="aezs-run-msg">No price-cut SKU matches “' + escHtml(q) + '”.</div>';
        const gridRows = {};
        rows().forEach(function(d) { if (d && !isParent(d)) gridRows[norm(rowSku(d))] = d; });
        html += '<div class="aezs-run-list">';
        keys.forEach(function(k) {
            const it = items[k] || {};
            const d = gridRows[k];
            const ending = d && !(isZero(d) && inScope(d) && state.enabled);
            html += '<div class="aezs-run-row"><div class="aezs-run-skus"><span class="aezs-run-sku' + (ending ? ' off' : '') + '" title="'
                + (ending ? 'Sold, out of stock, out of scope or the switch is Off: the old price comes back at the next run' : 'Price is cut') + '">'
                + escHtml(String(it.sku || k)) + '<span class="pc">' + escHtml(String(it.pct)) + '% off</span></span></div>'
                + '<span class="aezs-run-stamp">' + escHtml(money(it.orig)) + ' &rarr; ' + escHtml(money(it.cut)) + '</span></div>';
        });
        html += '</div>';
        $list.html(html);
    }
    function runToggle() {
        const $box = $('#aezs-run');
        const open = !$box.hasClass('open');
        $box.toggleClass('open', open);
        $('#aezs-run-toggle').attr('aria-expanded', open ? 'true' : 'false');
        $('#aezs-run-body').toggle(open);
        if (open && !run.opened) { run.opened = true; paintRun(); }
    }
    $('#aezs-run-toggle').on('click', runToggle).on('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); runToggle(); } });
    $('#aezs-run-search').on('input', paintRun);
    $('#aezs-run-refresh').on('click', function() { run.loading = true; paintRun(); load(false).always(function() { run.loading = false; paintRun(); }); });

    // ---- modal + history dot ----
    $('#aezs-btn').on('click', function() {
        const open = function() {
            clearTemp();
            resetDraft();
            histOpen = false;
            $('#aezs-hist').removeClass('show');
            paintChrome();
            const el = document.getElementById('aezs-modal');
            if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
            load(false);
        };
        if (state.ready) open(); else load(false).always(open);
    });
    $('#aezs-modal').on('click', '.aezs-slab-dot', function(e) {
        e.preventDefault(); e.stopPropagation();
        histOpen = !($('#aezs-hist').hasClass('show'));
        drawHist();
        const el = document.getElementById('aezs-hist');
        if (histOpen && el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    $('#aezs-hist').on('change', '.aezs-hist-range', drawHist);
    $('#aezs-hist').on('click', '.aezs-x', function() { histOpen = false; drawHist(); });
    $('#aezs-modal').on('hidden.bs.modal', function() { clearTemp(); histOpen = false; $('#aezs-hist').removeClass('show'); scheduleHistReport(); });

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
        if (t._aezsBound) return;
        t._aezsBound = true;
        t.on('dataLoaded', function() { if (!state.ready) load(false); else paintChrome(); });
        try { if (typeof t.getDataCount === 'function' && t.getDataCount() > 0) load(false); } catch (e) {}
        setTimeout(function() { if (!state.ready) load(false); }, 1500);
    }
    bind();
})();
@endif
