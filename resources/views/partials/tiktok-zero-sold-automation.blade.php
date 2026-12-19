{{--
  TikTok 0 Sold Automation (TikTok 1 / TikTok 2) - same panel and live behaviour as the eBay "EL30 CPN" coupon:
  a toolbar button, a modal (switch, rule row, "run on" SKU picker, automation status, running list, history graph)
  and the "0 Sold" grid column. The server job (tiktok:zero-sold-automation, every 10 min) does the work; the page
  only changes this account's settings and shows what TikTok has.
  Include: button | modal | script  + zsChannel ('tiktok' | 'tiktok2').
--}}
@php
    $zsPart = $zsPart ?? 'button';
    $zsChannel = ($zsChannel ?? 'tiktok') === 'tiktok2' ? 'tiktok2' : 'tiktok';
    $zsLabel = $zsChannel === 'tiktok2' ? 'TikTok 2' : 'TikTok 1';
    $zsUrls = ['tiktok' => '/tiktok-zero-sold-automation', 'tiktok2' => '/tiktok2-zero-sold-automation'];
@endphp

@if ($zsPart === 'button')
    <button type="button" id="ttzs-btn" class="btn btn-outline-secondary btn-sm pricing-filter-item ttzs-btn"
        title="0 Sold Automation: a SKU with TT L30 = 0 and stock gets the 'Zero sold' discount on TikTok, and loses it when it sells.">
        <i class="fas fa-tags"></i> 0 Sold Off
    </button>
@endif

@if ($zsPart === 'modal')
<style>

    .ttzs-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .ttzs .modal-content.ttzs-content { border: 0; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 70px rgba(76, 29, 149, .35); background: #faf7ff; }
    .ttzs-hero { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 16px; padding: 16px 22px; color: #fff;
        background: linear-gradient(120deg, #6d28d9, #db2777, #f97316, #6d28d9); background-size: 300% 300%; animation: ttzsFlow 9s ease infinite; }
    .ttzs-hero::after { content: ""; position: absolute; inset: 0; pointer-events: none;
        background: radial-gradient(circle at 12% 20%, rgba(255,255,255,.22), transparent 38%), radial-gradient(circle at 88% 85%, rgba(255,255,255,.16), transparent 40%); }
    .ttzs-hero > * { position: relative; z-index: 1; }
    @keyframes ttzsFlow { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
    .ttzs-gif { width: 84px; height: 84px; border-radius: 20px; border: 3px solid rgba(255,255,255,.85); box-shadow: 0 8px 22px rgba(0,0,0,.25); flex: 0 0 auto; background: #fff; }
    .ttzs-hero-text { flex: 1 1 240px; min-width: 0; }
    .ttzs-hero .modal-title { font-size: 1.25rem; font-weight: 800; letter-spacing: .01em; text-shadow: 0 2px 8px rgba(0,0,0,.25); margin: 0; }
    .ttzs-mkt { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 6px; padding: 3px 14px 3px 4px; border-radius: 999px; background: #fff; color: #3b0764; font-weight: 800; font-size: .85rem; box-shadow: 0 3px 10px rgba(0,0,0,.2); }
    .ttzs-mkt img { width: 30px; height: 30px; border-radius: 50%; object-fit: contain; background: #fff; }
    .ttzs-sub { font-size: .8rem; opacity: .92; margin-top: 2px; }
    .ttzs-formula { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 999px; background: rgba(255,255,255,.2); border: 1px dashed rgba(255,255,255,.7); font-size: .74rem; font-weight: 700; letter-spacing: .02em; }
    .ttzs-power { display: flex; align-items: center; gap: 10px; padding: 8px 14px; border-radius: 999px; background: rgba(255,255,255,.18); backdrop-filter: blur(4px); border: 1px solid rgba(255,255,255,.45); }
    .ttzs-power .form-check-input { width: 3rem; height: 1.5rem; margin: 0; cursor: pointer; background-color: rgba(255,255,255,.45); border-color: rgba(255,255,255,.8); }
    .ttzs-power .form-check-input:checked { background-color: #22c55e; border-color: #bbf7d0; box-shadow: 0 0 0 4px rgba(34,197,94,.3); }
    .ttzs-power label { font-weight: 800; font-size: .9rem; margin: 0; white-space: nowrap; cursor: pointer; }
    .ttzs-power label .fa-bolt { color: #fde047; margin-right: 2px; }
    .ttzs-state { margin-left: 6px; padding: 2px 10px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.28); }
    .ttzs-state.is-on { background: #16a34a; }
    .ttzs-hero .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: .9; align-self: flex-start; }
    .ttzs .modal-body { padding: 18px 22px 20px; background: linear-gradient(180deg, #faf7ff 0%, #fff5fa 100%); }
    .ttzs-note { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-radius: 14px; font-size: .78rem; color: #4c1d95; background: #ede9fe; border: 1px solid #ddd6fe; margin-bottom: 14px; }
    .ttzs-note i { color: #7c3aed; margin-top: 2px; }
    .ttzs-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
    .ttzs-table thead th { padding: 6px 6px; font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7c3aed; font-weight: 800; border: 0; background: transparent; }
    .ttzs-table tbody tr { background: #fff; box-shadow: 0 2px 10px rgba(76, 29, 149, .08); transition: transform .15s ease, box-shadow .15s ease; }
    .ttzs-table tbody tr:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(76, 29, 149, .16); }
    .ttzs-table tbody td { padding: 10px 6px; border: 0; vertical-align: middle; }
    .ttzs-table tbody td:first-child { border-radius: 14px 0 0 14px; border-left: 6px solid var(--c, #7c3aed); }
    .ttzs-table tbody td:last-child { border-radius: 0 14px 14px 0; }
    .ttzs-input { width: 78px !important; border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; color: #3b0764; text-align: center; transition: border-color .15s, box-shadow .15s; }
    .ttzs-input:focus { border-color: var(--c, #7c3aed); box-shadow: 0 0 0 3px color-mix(in srgb, var(--c, #7c3aed) 22%, transparent); }
    .ttzs-count { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px 4px 14px; border-radius: 999px; font-weight: 800; font-size: 1rem; color: #fff;
        background: linear-gradient(135deg, var(--c, #7c3aed), color-mix(in srgb, var(--c, #7c3aed) 55%, #ec4899)); box-shadow: 0 3px 10px color-mix(in srgb, var(--c, #7c3aed) 40%, transparent); }
    .ttzs-slab-dot { display: inline-block; width: 13px; height: 13px; border-radius: 50%; cursor: pointer; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(15,23,42,.25); background: #9ca3af; transition: transform .15s; }
    .ttzs-slab-dot:hover { transform: scale(1.35); }
    .ttzs-slab-dot.up { background: #22c55e; animation: ttzsPulse 1.8s infinite; }
    .ttzs-slab-dot.down { background: #ef4444; animation: ttzsPulse 1.8s infinite; }
    .ttzs-slab-dot.flat { background: #eab308; }
    @keyframes ttzsPulse { 0% { box-shadow: 0 0 0 0 rgba(255,255,255,.9), 0 0 0 1px rgba(15,23,42,.25); } 70% { box-shadow: 0 0 0 7px rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } 100% { box-shadow: 0 0 0 0 rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } }
    .ttzs-pct { display: inline-flex; align-items: center; border: 2px solid #ede9fe; border-radius: 10px; background: #fff; overflow: hidden; }
    .ttzs-pct input { width: 56px !important; border: 0 !important; box-shadow: none !important; text-align: center; font-weight: 800; color: #be185d; background: transparent; }
    .ttzs-pct span { padding: 0 10px 0 2px; font-weight: 800; color: #db2777; }
    .ttzs-code { display: inline-block; white-space: nowrap; padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: .75rem; letter-spacing: .06em; color: #9ca3af; border: 2px dashed #e5e7eb; background: #f9fafb; }
    .ttzs-code.is-on { color: #fff; border-color: rgba(255,255,255,.75); background: linear-gradient(135deg, #7c3aed, #db2777); box-shadow: 0 3px 10px rgba(219, 39, 119, .35); }
    .ttzs-del { width: 30px; height: 30px; border-radius: 50%; border: 0; background: #fee2e2; color: #dc2626; font-weight: 800; line-height: 1; transition: transform .15s, background .15s; }
    .ttzs-del:hover { background: #dc2626; color: #fff; transform: rotate(90deg); }
    .ttzs-add { border: 0; border-radius: 999px; padding: 8px 20px; font-weight: 800; color: #fff; background: linear-gradient(135deg, #06b6d4, #6366f1, #a855f7); box-shadow: 0 4px 14px rgba(99, 102, 241, .4); transition: transform .15s; }
    .ttzs-add:hover { transform: translateY(-2px) scale(1.03); color: #fff; }
    .ttzs-status { display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: .8rem; font-weight: 600; color: #6b21a8; }
    .ttzs-status::before { content: ""; width: 9px; height: 9px; border-radius: 50%; background: #a855f7; animation: ttzsPulse 1.8s infinite; }
    .ttzs-hist { display: none; margin-top: 16px; padding: 14px 16px 12px; border-radius: 18px; background: #fff; border: 2px solid color-mix(in srgb, var(--c, #7c3aed) 35%, #fff); box-shadow: 0 8px 26px rgba(76, 29, 149, .12); animation: ttzsIn .25s ease; }
    .ttzs-hist.show { display: block; }
    @keyframes ttzsIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .ttzs-hist-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
    .ttzs-hist-title { font-weight: 800; color: #3b0764; flex: 1 1 auto; }
    .ttzs-hist-title small { display: block; font-weight: 600; color: #7c3aed; }
    .ttzs-hist select { border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; font-size: .78rem; padding: 3px 8px; }
    .ttzs-hist .ttzs-x { border: 0; background: #f3e8ff; color: #7c3aed; width: 28px; height: 28px; border-radius: 50%; font-weight: 800; }
    .ttzs-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
    .ttzs-chip { padding: 3px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .ttzs-chip.up { color: #166534; background: #dcfce7; }
    .ttzs-chip.down { color: #991b1b; background: #fee2e2; }
    .ttzs-svg { width: 100%; height: auto; display: block; }
    .ttzs-svg .line { fill: none; stroke: var(--c, #7c3aed); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 1; stroke-dashoffset: 1; animation: ttzsDraw 1.1s ease forwards; }
    @keyframes ttzsDraw { to { stroke-dashoffset: 0; } }
    .ttzs-svg .pt { fill: #fff; stroke: var(--c, #7c3aed); stroke-width: 2.5; cursor: pointer; transition: r .12s; }
    .ttzs-svg .pt:hover { r: 7; }
    .ttzs-svg .grid { stroke: #ede9fe; stroke-width: 1; }
    .ttzs-svg text { font-size: 11px; font-weight: 700; fill: #6b7280; }
    .ttzs-scope { margin-top: 16px; padding: 14px 16px; border-radius: 18px; background: #fff; border: 2px solid #ede9fe; box-shadow: 0 6px 20px rgba(76, 29, 149, .08); }
    /* Row one: title on the left, "N selected" pill on the right (it shortens with "…" instead of wrapping). Row two: the two options. Same at every modal width. */
    .ttzs-scope-head { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
    .ttzs-scope-top { flex: 1 1 100%; min-width: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .ttzs-scope-head b { flex: 0 0 auto; color: #3b0764; white-space: nowrap; }
    .ttzs-scope-modes { flex: 1 1 100%; display: flex; flex-wrap: wrap; gap: 6px 18px; }
    .ttzs-scope-head label { margin: 0; font-weight: 700; font-size: .85rem; color: #4c1d95; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
    .ttzs-scope-count { flex: 0 1 auto; min-width: 5.6rem; max-width: 100%; margin-left: auto; padding: 2px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; line-height: 1.5; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #4c1d95; background: #f3e8ff; }
    .ttzs-scope-count:empty { display: none; }
    .ttzs-scope-count.dirty { color: #92400e; background: #fef3c7; }
    .ttzs-scope-body { margin-top: 12px; }
    .ttzs-scope-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; }
    .ttzs-scope-tools input[type=search] { flex: 1 1 200px; min-width: 160px; border-radius: 10px; border: 2px solid #ede9fe; padding: 4px 10px; font-size: .82rem; }
    .ttzs-mini { border: 0; border-radius: 999px; padding: 4px 12px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .ttzs-mini:hover { background: #e9d5ff; }
    .ttzs-sku-list { max-height: 210px; overflow: auto; border: 2px solid #ede9fe; border-radius: 12px; padding: 6px 10px; display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 2px 12px; background: #faf7ff; }
    .ttzs-sku-list label { margin: 0; font-size: .78rem; font-weight: 600; color: #374151; display: flex; align-items: center; gap: 6px; padding: 2px 0; cursor: pointer; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .ttzs-sku-more { grid-column: 1 / -1; font-size: .74rem; color: #7c3aed; font-weight: 700; padding: 4px 0; }
    .ttzs-paste { width: 100%; margin-top: 8px; border-radius: 10px; border: 2px solid #ede9fe; padding: 6px 10px; font-size: .8rem; min-height: 54px; }
    .ttzs-scope-note { font-size: .74rem; color: #6b21a8; margin-top: 6px; }
    .ttzs-empty { padding: 24px 0; text-align: center; color: #7c3aed; font-weight: 700; }
    /* Coupon Automation switch: strict 0-sold coupon run by the server, separate from the coupon switch above */
    .ttzs-auto { margin-top: 16px; padding: 12px 16px; border-radius: 18px; background: #fff; border: 2px solid #fde68a; box-shadow: 0 6px 20px rgba(217, 119, 6, .10); }
    .ttzs-auto-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .ttzs-auto-row b { color: #92400e; }
    .ttzs-auto-state { font-size: .72rem; font-weight: 800; padding: 2px 10px; border-radius: 999px; background: #f3f4f6; color: #374151; }
    .ttzs-auto-state.on { background: #dcfce7; color: #166534; }
    .ttzs-auto-last { font-size: .72rem; color: #6b7280; margin-left: auto; }
    /* Running coupons: SKUs that have a 0-sold coupon RUNNING on eBay 1 / 2 / 3, with their eBay link */
    .ttzs-run { margin-top: 16px; border-radius: 18px; background: #fff; border: 2px solid #dcfce7; box-shadow: 0 6px 20px rgba(22, 163, 74, .10); overflow: hidden; }
    .ttzs-run-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 16px; cursor: pointer; user-select: none; color: #14532d; background: linear-gradient(90deg, #f0fdf4, #fff); }
    .ttzs-run-head b { white-space: nowrap; }
    .ttzs-run-live { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #22c55e; margin-right: 6px; animation: ttzsLive 1.8s infinite; }
    @keyframes ttzsLive { 0% { box-shadow: 0 0 0 0 rgba(34,197,94,.6); } 70% { box-shadow: 0 0 0 7px rgba(34,197,94,0); } 100% { box-shadow: 0 0 0 0 rgba(34,197,94,0); } }
    .ttzs-run-sum { flex: 1 1 auto; min-width: 0; font-size: .74rem; font-weight: 700; color: #166534; opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ttzs-run-caret { transition: transform .2s; color: #16a34a; }
    .ttzs-run.open .ttzs-run-caret { transform: rotate(180deg); }
    .ttzs-run-body { padding: 4px 16px 14px; }
    .ttzs-run-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0 10px; }
    .ttzs-run-tab { border: 2px solid #dcfce7; background: #fff; color: #14532d; border-radius: 999px; padding: 4px 14px; font-size: .8rem; font-weight: 800; cursor: pointer; transition: background .15s, transform .15s; }
    .ttzs-run-tab:hover { background: #f0fdf4; transform: translateY(-1px); }
    .ttzs-run-tab.active { color: #fff; border-color: #16a34a; background: linear-gradient(135deg, #16a34a, #22c55e); box-shadow: 0 3px 10px rgba(22, 163, 74, .35); }
    .ttzs-run-tab .n { margin-left: 6px; padding: 1px 8px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.08); }
    .ttzs-run-tab.active .n { background: rgba(255,255,255,.28); }
    .ttzs-run-stamp { font-size: .7rem; color: #6b7280; margin-left: auto; }
    .ttzs-run-camp { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 12px 0 6px; font-size: .78rem; font-weight: 800; color: #14532d; }
    .ttzs-run-camp .code { padding: 2px 10px; border-radius: 8px; color: #fff; letter-spacing: .05em; background: linear-gradient(135deg, #7c3aed, #db2777); }
    .ttzs-run-camp .pct { padding: 2px 10px; border-radius: 999px; background: #dcfce7; color: #166534; }
    .ttzs-run-camp .meta { font-weight: 600; color: #6b7280; }
    .ttzs-run-list { max-height: 300px; overflow: auto; border: 2px solid #dcfce7; border-radius: 12px; background: #f7fdf9; }
    .ttzs-run-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 6px 12px; border-bottom: 1px solid #e7f5ec; font-size: .8rem; }
    .ttzs-run-row:last-child { border-bottom: 0; }
    .ttzs-run-row:hover { background: #ecfdf3; }
    .ttzs-run-skus { display: flex; flex-wrap: wrap; gap: 4px 6px; min-width: 0; }
    .ttzs-run-sku { padding: 1px 9px; border-radius: 999px; background: #fff; border: 1px solid #bbf7d0; font-weight: 700; color: #14532d; word-break: break-word; }
    .ttzs-run-sku.none { border-style: dashed; color: #9ca3af; font-weight: 600; }
    .ttzs-run-link { white-space: nowrap; font-weight: 800; font-size: .74rem; color: #4338ca; text-decoration: none; padding: 2px 10px; border-radius: 999px; background: #eef2ff; }
    .ttzs-run-link:hover { background: #e0e7ff; color: #3730a3; text-decoration: underline; }
    .ttzs-run-msg { padding: 18px 12px; text-align: center; font-size: .8rem; font-weight: 700; color: #166534; }
    .ttzs-run-msg.err { color: #b91c1c; }

    .ttzs-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .ttzs-run-sku .pc { margin-left: 6px; padding: 0 6px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: .7rem; }
    .ttzs-run-sku.off { border-style: dashed; color: #92400e; border-color: #fcd34d; background: #fffbeb; }
    .ttzs-prev { margin-top: 8px; font-size: .78rem; padding: 8px 12px; border-radius: 12px; background: #f5f3ff; color: #4c1d95; border: 1px solid #ddd6fe; }
    .ttzs-prev.err { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
</style>
<div class="modal fade ttzs" id="ttzs-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content ttzs-content">
            <div class="ttzs-hero">
                <img class="ttzs-gif" src="{{ asset('images/ebay-coupon.gif') }}" alt="Discount">
                <div class="ttzs-hero-text">
                    <span class="ttzs-mkt"><i class="fas fa-store" style="margin-left:10px;"></i> {{ $zsLabel }}</span>
                    <h5 class="modal-title">0 Sold Discount</h5>
                    <div class="ttzs-sub">Every SKU with no sale in the last 30 days and stock gets the TikTok "Zero sold" product discount. When it sells, the discount comes off.</div>
                    <span class="ttzs-formula">0 Sold = TT L30 = 0 and INV &gt; 0</span>
                </div>
                <div class="ttzs-power form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="ttzs-switch">
                    <label class="form-check-label" for="ttzs-switch" title="On: the server puts 0-sold SKUs on the TikTok discount and takes them off when they sell, every 10 minutes, even with this page closed."><i class="fas fa-bolt"></i> Automation <span class="ttzs-state" id="ttzs-switch-state">Off</span></label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="ttzs-note">
                    <i class="fas fa-lightbulb"></i>
                    <div>INV must be above 0. TikTok takes <b>1&ndash;80</b> % off. A SKU that is already in another TikTok promotion is never touched. A SKU whose discounted price would be below its cost is skipped. Changing the % updates the SKUs already on the discount at the next run. Click the colored dot next to the SKUs count to see the daily history.</div>
                </div>
                <div class="table-responsive">
                    <table class="ttzs-table">
                        <thead>
                            <tr>
                                <th>TT L30 From</th>
                                <th>TT L30 To</th>
                                <th class="text-center">SKUs</th>
                                <th>Discount %</th>
                                <th>TikTok discount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="--c:#ef4444;">
                                <td><input type="number" class="form-control form-control-sm ttzs-input" value="0" disabled></td>
                                <td><input type="number" class="form-control form-control-sm ttzs-input" value="0" disabled></td>
                                <td class="text-center"><span class="ttzs-count"><span id="ttzs-count">0</span><span class="ttzs-slab-dot none" id="ttzs-dot" title="Click for history"></span></span></td>
                                <td><div class="ttzs-pct"><input type="number" min="1" max="80" step="1" class="form-control form-control-sm" id="ttzs-pct" value="5"><span>%</span></div></td>
                                <td><span class="ttzs-code" id="ttzs-code">&mdash;</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="ttzs-scope" id="ttzs-scope">
                    <div class="ttzs-scope-head">
                        <div class="ttzs-scope-top">
                            <b><i class="fas fa-check-square me-1"></i> Run discount on</b>
                            <span class="ttzs-scope-count" id="ttzs-scope-count"></span>
                        </div>
                        <div class="ttzs-scope-modes">
                            <label><input type="radio" name="ttzs-scope-mode" value="all" checked> All SKUs</label>
                            <label><input type="radio" name="ttzs-scope-mode" value="selected"> Selected SKUs only</label>
                        </div>
                    </div>
                    <div class="ttzs-scope-body" id="ttzs-scope-body" style="display:none;">
                        <div class="ttzs-scope-tools">
                            <input type="search" id="ttzs-sku-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="ttzs-mini" id="ttzs-sku-all">Select all matching</button>
                            <button type="button" class="ttzs-mini" id="ttzs-sku-none">Clear selection</button>
                        </div>
                        <div class="ttzs-sku-list" id="ttzs-sku-list"></div>
                        <textarea class="ttzs-paste" id="ttzs-sku-paste" placeholder="Or paste SKUs here (comma or one per line)"></textarea>
                        <button type="button" class="ttzs-mini mt-1" id="ttzs-sku-addpaste">Add pasted SKUs</button>
                        <div class="ttzs-scope-note">The discount then applies only to the selected SKUs. A SKU that is not selected gets no discount, and one it already has is taken off TikTok at the next run after you click Apply.</div>
                    </div>
                    <button type="button" class="ttzs-add mt-2" id="ttzs-scope-apply"><i class="fas fa-check me-1"></i> Apply</button>
                </div>
                <div class="ttzs-auto" id="ttzs-auto">
                    <div class="ttzs-auto-row">
                        <b><i class="fas fa-robot me-1"></i> Automation</b>
                        <span class="ttzs-auto-state" id="ttzs-auto-state">Loading…</span>
                        <button type="button" class="ttzs-mini" id="ttzs-check-btn" title="Read TikTok now (read-only, nothing is changed) and show what the next run would do"><i class="fas fa-search me-1"></i> Check what the next run does</button>
                        <span class="ttzs-auto-last" id="ttzs-auto-last"></span>
                    </div>
                    <div class="ttzs-prev" id="ttzs-prev" style="display:none;"></div>
                    <div class="ttzs-scope-note">Every 10 minutes the server puts SKUs whose TT L30 is <b>0</b> (and INV above 0) on the discount and takes SKUs whose TT L30 is <b>1 or more</b> off it, even with this page closed. TT L30 comes from stored orders (refreshed daily) plus a live read of the last 3 days of TikTok orders, so a sale is seen within one run. If TikTok orders cannot be read, nothing new is added. Default Off.</div>
                </div>
                <div class="ttzs-run" id="ttzs-run">
                    <div class="ttzs-run-head" id="ttzs-run-toggle" role="button" tabindex="0" aria-expanded="false">
                        <b><span class="ttzs-run-live"></span><i class="fas fa-tags me-1"></i> Running discounts</b>
                        <span class="ttzs-run-sum" id="ttzs-run-sum">SKUs on the "Zero sold" discount on TikTok 1 · 2</span>
                        <i class="fas fa-chevron-down ttzs-run-caret"></i>
                    </div>
                    <div class="ttzs-run-body" id="ttzs-run-body" style="display:none;">
                        <div class="ttzs-run-tabs" id="ttzs-run-tabs">
                            <button type="button" class="ttzs-run-tab" data-ch="tiktok">TikTok 1 <span class="n">…</span></button>
                            <button type="button" class="ttzs-run-tab" data-ch="tiktok2">TikTok 2 <span class="n">…</span></button>
                        </div>
                        <div class="ttzs-scope-tools">
                            <input type="search" id="ttzs-run-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="ttzs-mini" id="ttzs-run-refresh"><i class="fas fa-sync-alt me-1"></i> Refresh from TikTok</button>
                            <span class="ttzs-run-stamp" id="ttzs-run-stamp"></span>
                        </div>
                        <div id="ttzs-run-list"></div>
                        <div class="ttzs-scope-note">The SKUs in the "Zero sold" activity, as the server last read them from TikTok (after every run). A SKU shown dashed has sold or is out of the scope and is taken off at the next run. Refresh reads TikTok again (read-only).</div>
                    </div>
                </div>
                <div class="ttzs-status" id="ttzs-status"></div>
                <div class="ttzs-hist" id="ttzs-hist">
                    <div class="ttzs-hist-head">
                        <div class="ttzs-hist-title"><span class="ttzs-hist-name"></span><small>0-sold SKUs with stock per day (daily snapshot)</small></div>
                        <select class="ttzs-hist-range" aria-label="Range">
                            <option value="7">7 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="90">90 days</option>
                            <option value="0">All</option>
                        </select>
                        <button type="button" class="ttzs-x" aria-label="Close history">×</button>
                    </div>
                    <div class="ttzs-chips"></div>
                    <div class="ttzs-chart"></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if ($zsPart === 'script')
(function() {
    const URLS = @json($zsUrls);
    const CH = @json($zsChannel);
    const url = URLS[CH];
    const LABELS = { tiktok: 'TikTok 1', tiktok2: 'TikTok 2' };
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
    function rowSku(d) { return String((d && (d['(Child) sku'] || d.sku)) || '').trim(); }
    function isParent(d) {
        if (!d) return true;
        try { if (typeof ttIsParentRow === 'function' && ttIsParentRow(d)) return true; } catch (e) {}
        return norm(rowSku(d)).indexOf('PARENT') !== -1;
    }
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
    // 0 sold = TT L30 0 with stock. The server also checks the last 3 days of orders live and skips SKUs that cannot be discounted.
    function isZero(d) { return d && !isParent(d) && (parseFloat(d.INV) || 0) > 0 && (parseFloat(d['TT L30']) || 0) <= 0; }
    function wanted(d) { return state.enabled && isZero(d) && inScope(d); }
    function livePct(d) {
        const k = norm(rowSku(d));
        return k && Object.prototype.hasOwnProperty.call(state.items, k) ? Number(state.items[k]) : null;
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
    window.TTZS = {
        cellHtml: function(d, parent) {
            if (parent) return '<span style="color:#6c757d;">-</span>';
            const live = livePct(d);
            const want = wanted(d);
            if (live !== null && want) {
                const same = Math.abs(live - state.pct) < 0.01;
                return '<span style="color:#198754;font-weight:700;font-size:11px;" title="' + live + '% off is live on TikTok (Zero sold)'
                    + (same ? '' : '. The next run changes it to ' + state.pct + '%') + '">' + live + '% OFF' + (same ? '' : ' &rarr; ' + state.pct) + '</span>';
            }
            if (live !== null) {
                return '<span style="color:#dc3545;font-weight:600;font-size:11px;" title="Sold, out of stock or out of scope: the next run takes it off">' + live + '% off &middot; ending</span>';
            }
            if (want) {
                return '<span style="color:#6c757d;font-weight:600;font-size:11px;" title="Sending: the next run (every 10 min) puts ' + state.pct + '% off on it, unless TikTok skips it (other promotion, below cost, no stock)">' + state.pct + '% queued</span>';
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
        $('#ttzs-btn').toggleClass('btn-outline-secondary', !on).toggleClass('btn-primary', on)
            .html('<i class="fas fa-tags"></i> ' + label);
        $('#ttzs-switch').prop('checked', on);
        $('#ttzs-switch-state').text(on ? 'On' : 'Off').toggleClass('is-on', on);
        const pctEl = document.getElementById('ttzs-pct');
        if (pctEl && document.activeElement !== pctEl) pctEl.value = state.pct;
        $('#ttzs-code').text(state.pct + '% OFF').addClass('is-on');
        $('#ttzs-count').text(rows().length ? zeroCount() : '…');
        paintDot();
        paintAuto();
        paintScopeCount();
        repaintColumn();
        scheduleHistReport();
    }
    function paintAuto() {
        const on = !!state.enabled;
        $('#ttzs-auto-state').text(on ? 'ON · server runs every 10 min' : 'OFF').toggleClass('on', on);
        const l = state.last;
        let t = '';
        if (l && l.finished_at) {
            t = 'Last run ' + new Date(l.finished_at).toLocaleString() + ': ' + (l.status || '?')
                + ' · enrolled ' + (l.enrolled || 0) + ' · removed ' + (l.removed || 0) + ' · failed ' + (l.failed || 0)
                + (l.deferred ? ' · ' + l.deferred + ' waiting' : '')
                + (l.additions_blocked ? ' · nothing added: ' + l.additions_blocked : '');
        } else if (on) {
            t = 'No run yet';
        }
        $('#ttzs-auto-last').text(t);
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
        $('#ttzs-dot').attr('class', 'ttzs-slab-dot ' + cls).attr('title', tip);
        if (histOpen) drawHist();
    }
    function dLabel(ymd) { return new Date(ymd + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: '2-digit' }); }
    function chartSvg(pts, color) {
        if (!pts.length) return '<div class="ttzs-empty">No history yet. Today\'s count is saved automatically.</div>';
        const W = 700, H = 230, pl = 44, pr = 16, pt = 14, pb = 34;
        let max = Math.max.apply(null, pts.map(function(p) { return p.v; }));
        let min = Math.min.apply(null, pts.map(function(p) { return p.v; }));
        if (max === min) { max += 1; min = Math.max(0, min - 1); }
        const pad = (max - min) * 0.15;
        const hi = max + pad, lo = Math.max(0, min - pad);
        const x = function(i) { return pts.length === 1 ? pl + (W - pl - pr) / 2 : pl + (W - pl - pr) * i / (pts.length - 1); };
        const y = function(v) { return pt + (H - pt - pb) * (1 - (v - lo) / (hi - lo)); };
        let svg = '<svg class="ttzs-svg" viewBox="0 0 ' + W + ' ' + H + '" style="--c:' + color + ';">'
            + '<defs><linearGradient id="ttzsg" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="' + color + '" stop-opacity="0.38"/><stop offset="100%" stop-color="' + color + '" stop-opacity="0.02"/></linearGradient></defs>';
        for (let k = 0; k <= 4; k++) {
            const gv = lo + (hi - lo) * k / 4, gy = y(gv);
            svg += '<line class="grid" x1="' + pl + '" y1="' + gy + '" x2="' + (W - pr) + '" y2="' + gy + '"/><text x="' + (pl - 8) + '" y="' + (gy + 4) + '" text-anchor="end">' + Math.round(gv) + '</text>';
        }
        const line = pts.map(function(p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ',' + y(p.v).toFixed(1); }).join(' ');
        if (pts.length > 1) {
            svg += '<path d="' + line + ' L' + x(pts.length - 1).toFixed(1) + ',' + (H - pb) + ' L' + x(0).toFixed(1) + ',' + (H - pb) + ' Z" fill="url(#ttzsg)"/><path class="line" pathLength="1" d="' + line + '"/>';
        }
        const step = Math.max(1, Math.ceil(pts.length / 8));
        pts.forEach(function(p, i) {
            svg += '<circle class="pt" cx="' + x(i).toFixed(1) + '" cy="' + y(p.v).toFixed(1) + '" r="5"><title>' + dLabel(p.d) + ': ' + p.v + ' SKUs</title></circle>';
            if (i % step === 0 || i === pts.length - 1) svg += '<text x="' + x(i).toFixed(1) + '" y="' + (H - 12) + '" text-anchor="middle">' + dLabel(p.d) + '</text>';
        });
        return svg + '</svg>';
    }
    function drawHist() {
        const $panel = $('#ttzs-hist');
        if (!histOpen) { $panel.removeClass('show'); return; }
        let pts = series();
        const range = parseInt($panel.find('.ttzs-hist-range').val(), 10) || 0;
        if (range > 0 && pts.length) {
            const end = new Date(pts[pts.length - 1].d + 'T12:00:00');
            end.setDate(end.getDate() - (range - 1));
            const cut = end.toISOString().slice(0, 10);
            pts = pts.filter(function(p) { return p.d >= cut; });
        }
        $panel.css('--c', COLOR);
        $panel.find('.ttzs-hist-name').text(LABELS[CH] + ' SKUs with TT L30 = 0 and stock');
        const vals = pts.map(function(p) { return p.v; });
        const last = vals.length ? vals[vals.length - 1] : null;
        const prev = vals.length > 1 ? vals[vals.length - 2] : null;
        let chips = '';
        if (last !== null) chips += '<span class="ttzs-chip">Now ' + last + '</span>';
        if (prev !== null) {
            const d = last - prev;
            chips += '<span class="ttzs-chip ' + (d < 0 ? 'up' : (d > 0 ? 'down' : '')) + '">' + (d > 0 ? '▲ +' : (d < 0 ? '▼ ' : '● ')) + d + ' vs prior</span>';
        }
        if (vals.length) {
            chips += '<span class="ttzs-chip">Peak ' + Math.max.apply(null, vals) + '</span><span class="ttzs-chip">Low ' + Math.min.apply(null, vals) + '</span><span class="ttzs-chip">' + vals.length + ' day' + (vals.length === 1 ? '' : 's') + '</span>';
        }
        chips += '<span class="ttzs-chip">On discount ' + Object.keys(state.items).length + '</span>';
        $panel.find('.ttzs-chips').html(chips);
        $panel.find('.ttzs-chart').html(chartSvg(pts, COLOR));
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
    function modalOpen() { const el = document.getElementById('ttzs-modal'); return !!(el && el.classList.contains('show')); }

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
        run.data[CH] = { members: state.members, last: state.last };
        paintChrome();
        paintRun();
    }
    function load(refresh) {
        return $.get(url, refresh ? { refresh: 1 } : {}).done(apply).fail(function() { $('#ttzs-status').text('Could not load the 0 Sold setting.'); });
    }
    function save(body, msg) {
        $('#ttzs-status').text(msg || 'Saving…');
        return $.ajax({ url: url, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': csrf() }, data: JSON.stringify(body) })
            .done(function(res) { apply(res); $('#ttzs-status').text('Saved. The server applies it at the next run (every 10 minutes).'); })
            .fail(function() { $('#ttzs-status').text('Could not save the setting.'); loadSettingsBack(); });
    }
    function loadSettingsBack() { load(false); }
    function scheduleApplyPct() {
        clearTimeout(applyTimer);
        applyTimer = setTimeout(function() {
            const v = Math.max(1, Math.min(80, Math.round(Number($('#ttzs-pct').val()) || state.pct)));
            $('#ttzs-pct').val(v);
            if (v === state.pct) return;
            state.pct = v;
            paintChrome();
            save({ pct: v }, 'Saving ' + v + '%…');
        }, 500);
    }
    $('#ttzs-pct').on('change input', scheduleApplyPct);
    $('#ttzs-switch').on('change', function() {
        const want = $(this).is(':checked');
        const msg = want
            ? 'Turn 0 Sold Automation ON for ' + LABELS[CH] + '?\n\nEvery 10 minutes the server will put SKUs with TT L30 = 0 and stock on the TikTok "Zero sold" discount (' + state.pct + '% off) and take them off when they sell, with this page closed. Other promotions are never touched.'
            : 'Turn 0 Sold Automation OFF for ' + LABELS[CH] + '? Discounts already on TikTok stay as they are until their activity ends.';
        if (!window.confirm(msg)) { $(this).prop('checked', !want); return; }
        state.enabled = want;
        paintChrome();
        save({ enabled: want });
    });
    $('#ttzs-check-btn').on('click', function() {
        const $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Reading TikTok…');
        $('#ttzs-prev').hide();
        load(true).done(function(res) {
            const p = res && res.preview;
            const $p = $('#ttzs-prev').removeClass('err').show();
            if (!p || p.status === 'failed') {
                $p.addClass('err').text('Check failed: ' + ((p && (p.message || (p.errors || [])[0])) || 'unknown error') + '. Nothing was changed.');
                return;
            }
            let t = 'Next run would put ' + (p.to_enrol || 0) + ' SKU(s) on the discount and take ' + (p.to_remove || 0) + ' off (' + (p.eligible || 0) + ' are 0-sold with stock).';
            if (p.deferred) t += ' ' + p.deferred + ' wait for a later run (per-run limit).';
            if (p.skipped_other_promo) t += ' ' + p.skipped_other_promo + ' skipped: already in another TikTok promotion.';
            if (p.skipped_below_cost) t += ' ' + p.skipped_below_cost + ' skipped: price after discount is below cost.';
            if (p.additions_blocked) t += ' No new SKU is added right now: ' + p.additions_blocked + '.';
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
    function draftMode() { return $('input[name="ttzs-scope-mode"]:checked').val() === 'selected' ? 'selected' : 'all'; }
    function resetDraft() {
        state.draft = {};
        state.selected.forEach(function(x) { state.draft[norm(x)] = x; });
        $('input[name="ttzs-scope-mode"][value="' + state.scope + '"]').prop('checked', true);
        $('#ttzs-sku-search').val('');
        $('#ttzs-sku-paste').val('');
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
        const q = String($('#ttzs-sku-search').val() || '').trim().toUpperCase();
        const all = allSkus();
        return q ? all.filter(function(x) { return x.toUpperCase().indexOf(q) !== -1; }) : all;
    }
    function paintScopeCount() {
        const mode = draftMode();
        const sameList = draftCount() === state.selected.length && state.selected.every(function(x) { return !!state.draft[norm(x)]; });
        const dirty = mode !== state.scope || (mode === 'selected' && !sameList);
        const label = mode === 'selected' ? (draftCount() + ' selected' + (dirty ? ' · not applied yet' : '')) : (dirty ? 'not applied yet' : 'every SKU');
        $('#ttzs-scope-count').text(label).attr('title', label).toggleClass('dirty', dirty);
    }
    function paintSkuList() {
        const MAX = 200, list = matchingSkus();
        let html = list.slice(0, MAX).map(function(sku) {
            return '<label title="' + escHtml(sku) + '"><input type="checkbox" class="ttzs-sku" data-sku="' + escHtml(sku) + '"' + (state.draft[norm(sku)] ? ' checked' : '') + '> ' + escHtml(sku) + '</label>';
        }).join('');
        if (!list.length) html = '<div class="ttzs-sku-more">' + (rows().length ? 'No SKU matches.' : 'The grid has not loaded yet.') + '</div>';
        else if (list.length > MAX) html += '<div class="ttzs-sku-more">Showing ' + MAX + ' of ' + list.length + ' matching SKUs. Narrow the search, or use “Select all matching”.</div>';
        $('#ttzs-sku-list').html(html);
    }
    function paintScope() {
        const selected = draftMode() === 'selected';
        $('#ttzs-scope-body').toggle(selected);
        if (selected) paintSkuList();
        paintScopeCount();
    }
    let tempMsg = null, tempPrev = '';
    function setTemp(msg) {
        const $st = $('#ttzs-status');
        if (tempMsg === null || $st.text() !== tempMsg) tempPrev = $st.text();
        tempMsg = msg;
        $st.text(msg);
    }
    function clearTemp() {
        if (tempMsg === null) return;
        const $st = $('#ttzs-status');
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
            if (!window.confirm('Run the discount only on ' + skus.length + ' selected SKU' + (skus.length === 1 ? '' : 's') + '?\n\nEvery other SKU gets no discount, and one it already has is taken off TikTok at the next run.')) { clearTemp(); return; }
        }
        clearTemp();
        setApplied(mode, skus);
        paintScope();
        paintChrome();
        save({ scope: mode, selected_skus: mode === 'selected' ? skus : [] });
    }
    $('#ttzs-scope').on('change', 'input[name="ttzs-scope-mode"]', paintScope);
    let searchTimer = null;
    $('#ttzs-sku-search').on('input', function() { clearTimeout(searchTimer); searchTimer = setTimeout(paintSkuList, 200); });
    $('#ttzs-sku-list').on('change', '.ttzs-sku', function() {
        const sku = String($(this).attr('data-sku') || '');
        if (this.checked) state.draft[norm(sku)] = sku; else delete state.draft[norm(sku)];
        paintScopeCount();
    });
    $('#ttzs-sku-all').on('click', function() { matchingSkus().forEach(function(x) { state.draft[norm(x)] = x; }); paintSkuList(); paintScopeCount(); });
    $('#ttzs-sku-none').on('click', function() { state.draft = {}; paintSkuList(); paintScopeCount(); });
    $('#ttzs-sku-addpaste').on('click', function() {
        const typed = String($('#ttzs-sku-paste').val() || '').split(/[\r\n,;\t]+/).map(function(x) { return x.trim(); }).filter(Boolean);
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
        $('#ttzs-sku-paste').val('');
        setTemp('Added ' + added + ' SKU' + (added === 1 ? '' : 's') + (unknown ? ' (' + unknown + ' not found in this grid, skipped)' : '') + '. Click Apply to use the selection.');
        paintSkuList();
        paintScopeCount();
    });
    $('#ttzs-scope-apply').on('click', applyScope);

    // ---- running discounts (SKUs in the Zero sold activity, per account) ----
    const run = { tab: CH, data: {}, loading: {}, opened: false };
    function runDate(v) { if (!v) return ''; const d = new Date(v); return isNaN(d.getTime()) ? '' : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); }
    function paintRun() {
        let total = 0, known = 0;
        ['tiktok', 'tiktok2'].forEach(function(ch) {
            const res = run.data[ch];
            let n = '…';
            if (res && res.error) n = '!';
            else if (res && res.members) { const c = Object.keys(res.members.items || {}).length; n = String(c); total += c; known++; }
            $('#ttzs-run-tabs .ttzs-run-tab[data-ch="' + ch + '"]').toggleClass('active', ch === run.tab).find('.n').text(n);
        });
        if (known === 2) $('#ttzs-run-sum').text(total + ' SKU' + (total === 1 ? '' : 's') + ' on the Zero sold discount now · TikTok 1 · 2');
        const res = run.data[run.tab];
        const $list = $('#ttzs-run-list'), $stamp = $('#ttzs-run-stamp');
        if (!res) { $stamp.text(''); $list.html('<div class="ttzs-run-msg">Loading ' + escHtml(LABELS[run.tab]) + '…</div>'); return; }
        if (res.error) { $list.html('<div class="ttzs-run-msg err">' + escHtml(res.error) + ' Nothing was changed.</div>'); return; }
        const m = res.members || {};
        $stamp.text(run.loading[run.tab] ? 'Refreshing…' : (m.at ? 'Read from TikTok ' + ago(m.at) : 'Not read yet'));
        const items = m.items || {};
        const q = String($('#ttzs-run-search').val() || '').trim().toLowerCase();
        let keys = Object.keys(items).sort(function(a, b) { return a.localeCompare(b, undefined, { numeric: true }); });
        if (!keys.length) { $list.html('<div class="ttzs-run-msg">No SKU is on the Zero sold discount on ' + escHtml(LABELS[run.tab]) + ' right now.</div>'); return; }
        if (q) keys = keys.filter(function(k) { return k.toLowerCase().indexOf(q) >= 0; });
        const pcts = {};
        keys.forEach(function(k) { const p = String(items[k]); (pcts[p] = pcts[p] || []).push(k); });
        let html = '<div class="ttzs-run-camp"><span class="code">Zero sold</span>'
            + '<span class="meta">' + escHtml(String(Object.keys(items).length)) + ' SKUs'
            + (m.activity_end ? ' · ends ' + escHtml(runDate(m.activity_end)) : '') + (m.activity_id ? ' · activity ' + escHtml(String(m.activity_id).slice(-6)) : '') + '</span></div>';
        if (!keys.length) html += '<div class="ttzs-run-msg">No running-discount SKU matches “' + escHtml(q) + '”.</div>';
        const gridRows = {};
        if (run.tab === CH) rows().forEach(function(d) { if (d && !isParent(d)) gridRows[norm(rowSku(d))] = d; });
        html += '<div class="ttzs-run-list">';
        keys.forEach(function(k) {
            const d = gridRows[k];
            const ending = run.tab === CH && d && !(isZero(d) && inScope(d) && state.enabled);
            html += '<div class="ttzs-run-row"><div class="ttzs-run-skus"><span class="ttzs-run-sku' + (ending ? ' off' : '') + '" title="' + (ending ? 'Sold or out of scope: taken off at the next run' : 'On the Zero sold discount') + '">' + escHtml(k) + '<span class="pc">' + escHtml(String(items[k])) + '% off</span></span></div></div>';
        });
        html += '</div>';
        $list.html(html);
    }
    function runLoad(ch, refresh) {
        if (ch === CH && !refresh && state.loaded) { run.data[ch] = { members: state.members, last: state.last }; paintRun(); return; }
        run.loading[ch] = true;
        paintRun();
        $.get(URLS[ch], refresh ? { refresh: 1 } : {}).done(function(res) {
            run.data[ch] = { members: res && res.members, last: res && res.last_run };
            if (ch === CH) apply(res);
        }).fail(function(xhr) {
            run.data[ch] = { error: (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the running discounts.' };
        }).always(function() { run.loading[ch] = false; paintRun(); });
    }
    function runToggle() {
        const $box = $('#ttzs-run');
        const open = !$box.hasClass('open');
        $box.toggleClass('open', open);
        $('#ttzs-run-toggle').attr('aria-expanded', open ? 'true' : 'false');
        $('#ttzs-run-body').toggle(open);
        if (open && !run.opened) { run.opened = true; paintRun(); ['tiktok', 'tiktok2'].forEach(function(ch) { runLoad(ch, false); }); }
    }
    $('#ttzs-run-toggle').on('click', runToggle).on('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); runToggle(); } });
    $('#ttzs-run-tabs').on('click', '.ttzs-run-tab', function() { run.tab = String($(this).attr('data-ch')); paintRun(); });
    $('#ttzs-run-search').on('input', paintRun);
    $('#ttzs-run-refresh').on('click', function() { runLoad(run.tab, true); });

    // ---- modal + history dot ----
    $('#ttzs-btn').on('click', function() {
        const open = function() {
            clearTemp();
            resetDraft();
            histOpen = false;
            $('#ttzs-hist').removeClass('show');
            paintChrome();
            const el = document.getElementById('ttzs-modal');
            if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
            load(false);
        };
        if (state.ready) open(); else load(false).always(open);
    });
    $('#ttzs-modal').on('click', '.ttzs-slab-dot', function(e) {
        e.preventDefault(); e.stopPropagation();
        histOpen = !($('#ttzs-hist').hasClass('show'));
        drawHist();
        const el = document.getElementById('ttzs-hist');
        if (histOpen && el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    $('#ttzs-hist').on('change', '.ttzs-hist-range', drawHist);
    $('#ttzs-hist').on('click', '.ttzs-x', function() { histOpen = false; drawHist(); });
    $('#ttzs-modal').on('hidden.bs.modal', function() { clearTemp(); histOpen = false; $('#ttzs-hist').removeClass('show'); scheduleHistReport(); });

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
        if (t._ttzsBound) return;
        t._ttzsBound = true;
        t.on('dataLoaded', function() { if (!state.ready) load(false); else paintChrome(); });
        try { if (typeof t.getDataCount === 'function' && t.getDataCount() > 0) load(false); } catch (e) {}
        setTimeout(function() { if (!state.ready) load(false); }, 1500);
    }
    bind();
})();
@endif
