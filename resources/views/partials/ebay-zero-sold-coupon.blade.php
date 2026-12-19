@php
    $ebayZeroSoldChannel = $ebayZeroSoldChannel ?? 'ebay1';
    $ebayZeroSoldPart = $ebayZeroSoldPart ?? 'button';
    // Snapshot mode (e.g. the Promotions page, which has no SKU grid): the Count column shows the
    // latest per-slab count saved by the eBay page, instead of counting live rows.
    $ebayZeroSoldSnapshot = ! empty($ebayZeroSoldSnapshot);
    $ebayZeroSoldPrefix = $ebayZeroSoldChannel.'-zero-sold-coupon';
    $ebayZeroSoldUrl = $ebayZeroSoldChannel === 'ebay1'
        ? '/ebay-zero-sold-coupon'
        : '/'.$ebayZeroSoldChannel.'-zero-sold-coupon';
    $ebayZeroSoldHistUrl = $ebayZeroSoldChannel === 'ebay1'
        ? '/ebay-el30-cpn-history'
        : '/'.$ebayZeroSoldChannel.'-el30-cpn-history';
    // Read-only list of the 0-sold coupons RUNNING on eBay 1 / 2 / 3 (?channel=ebay1|ebay2|ebay3)
    $ebayZeroSoldRunningUrl = '/ebay-zero-sold-coupon/running';
    // Coupon Automation switch (per account, default OFF): the server runs the strict 0-sold coupon every 10 minutes
    $ebayZeroSoldChannelLabel = 'eBay '.substr($ebayZeroSoldChannel, 4); // e.g. "eBay 3"
    $ebayZeroSoldAutoUrl = $ebayZeroSoldChannel === 'ebay1'
        ? '/ebay-coupon-automation'
        : '/'.$ebayZeroSoldChannel.'-coupon-automation';
@endphp

@if($ebayZeroSoldPart === 'button')
<button type="button" id="{{ $ebayZeroSoldPrefix }}-btn" class="btn btn-outline-secondary btn-sm pricing-filter-item el30cpn-btn"
    title="Public eBay coupon by EL30 Dil % slab. EL30 Dil % = E L30 ÷ INV × 100. Coupon % of 0 leaves that slab off.">
    <i class="fas fa-ticket-alt"></i> EL30 CPN Off
</button>
@endif

@if($ebayZeroSoldPart === 'modal')
<style>
    .el30cpn-btn.btn-primary { background: linear-gradient(135deg, #7c3aed, #db2777 55%, #f97316); border: 0; color: #fff; box-shadow: 0 2px 10px rgba(219, 39, 119, .35); }
    .el30cpn .modal-content.el30cpn-content { border: 0; border-radius: 22px; overflow: hidden; box-shadow: 0 24px 70px rgba(76, 29, 149, .35); background: #faf7ff; }
    .el30cpn-hero { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 14px 16px; padding: 16px 22px; color: #fff;
        background: linear-gradient(120deg, #6d28d9, #db2777, #f97316, #6d28d9); background-size: 300% 300%; animation: el30cpnFlow 9s ease infinite; }
    .el30cpn-hero::after { content: ""; position: absolute; inset: 0; pointer-events: none;
        background: radial-gradient(circle at 12% 20%, rgba(255,255,255,.22), transparent 38%), radial-gradient(circle at 88% 85%, rgba(255,255,255,.16), transparent 40%); }
    .el30cpn-hero > * { position: relative; z-index: 1; }
    @keyframes el30cpnFlow { 0% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } 100% { background-position: 0% 50%; } }
    .el30cpn-gif { width: 84px; height: 84px; border-radius: 20px; border: 3px solid rgba(255,255,255,.85); box-shadow: 0 8px 22px rgba(0,0,0,.25); flex: 0 0 auto; background: #fff; }
    .el30cpn-hero-text { flex: 1 1 240px; min-width: 0; }
    .el30cpn-hero .modal-title { font-size: 1.25rem; font-weight: 800; letter-spacing: .01em; text-shadow: 0 2px 8px rgba(0,0,0,.25); margin: 0; }
    .el30cpn-mkt { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 6px; padding: 3px 14px 3px 4px; border-radius: 999px; background: #fff; color: #3b0764; font-weight: 800; font-size: .85rem; box-shadow: 0 3px 10px rgba(0,0,0,.2); }
    .el30cpn-mkt img { width: 30px; height: 30px; border-radius: 50%; object-fit: contain; background: #fff; }
    .el30cpn-sub { font-size: .8rem; opacity: .92; margin-top: 2px; }
    .el30cpn-formula { display: inline-block; margin-top: 8px; padding: 3px 12px; border-radius: 999px; background: rgba(255,255,255,.2); border: 1px dashed rgba(255,255,255,.7); font-size: .74rem; font-weight: 700; letter-spacing: .02em; }
    .el30cpn-power { display: flex; align-items: center; gap: 10px; padding: 8px 14px; border-radius: 999px; background: rgba(255,255,255,.18); backdrop-filter: blur(4px); border: 1px solid rgba(255,255,255,.45); }
    .el30cpn-power .form-check-input { width: 3rem; height: 1.5rem; margin: 0; cursor: pointer; background-color: rgba(255,255,255,.45); border-color: rgba(255,255,255,.8); }
    .el30cpn-power .form-check-input:checked { background-color: #22c55e; border-color: #bbf7d0; box-shadow: 0 0 0 4px rgba(34,197,94,.3); }
    .el30cpn-power label { font-weight: 800; font-size: .9rem; margin: 0; white-space: nowrap; cursor: pointer; }
    .el30cpn-power label .fa-bolt { color: #fde047; margin-right: 2px; }
    .el30cpn-state { margin-left: 6px; padding: 2px 10px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.28); }
    .el30cpn-state.is-on { background: #16a34a; }
    .el30cpn-hero .btn-close { filter: invert(1) grayscale(1) brightness(2); opacity: .9; align-self: flex-start; }
    .el30cpn .modal-body { padding: 18px 22px 20px; background: linear-gradient(180deg, #faf7ff 0%, #fff5fa 100%); }
    .el30cpn-note { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-radius: 14px; font-size: .78rem; color: #4c1d95; background: #ede9fe; border: 1px solid #ddd6fe; margin-bottom: 14px; }
    .el30cpn-note i { color: #7c3aed; margin-top: 2px; }
    .el30cpn-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; }
    .el30cpn-table thead th { padding: 6px 6px; font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7c3aed; font-weight: 800; border: 0; background: transparent; }
    .el30cpn-table tbody tr { background: #fff; box-shadow: 0 2px 10px rgba(76, 29, 149, .08); transition: transform .15s ease, box-shadow .15s ease; }
    .el30cpn-table tbody tr:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(76, 29, 149, .16); }
    .el30cpn-table tbody td { padding: 10px 6px; border: 0; vertical-align: middle; }
    .el30cpn-table tbody td:first-child { border-radius: 14px 0 0 14px; border-left: 6px solid var(--c, #7c3aed); }
    .el30cpn-table tbody td:last-child { border-radius: 0 14px 14px 0; }
    .el30cpn-input { width: 78px !important; border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; color: #3b0764; text-align: center; transition: border-color .15s, box-shadow .15s; }
    .el30cpn-input:focus { border-color: var(--c, #7c3aed); box-shadow: 0 0 0 3px color-mix(in srgb, var(--c, #7c3aed) 22%, transparent); }
    .el30cpn-count { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px 4px 14px; border-radius: 999px; font-weight: 800; font-size: 1rem; color: #fff;
        background: linear-gradient(135deg, var(--c, #7c3aed), color-mix(in srgb, var(--c, #7c3aed) 55%, #ec4899)); box-shadow: 0 3px 10px color-mix(in srgb, var(--c, #7c3aed) 40%, transparent); }
    .el30-slab-dot { display: inline-block; width: 13px; height: 13px; border-radius: 50%; cursor: pointer; border: 2px solid #fff; box-shadow: 0 0 0 1px rgba(15,23,42,.25); background: #9ca3af; transition: transform .15s; }
    .el30-slab-dot:hover { transform: scale(1.35); }
    .el30-slab-dot.up { background: #22c55e; animation: el30cpnPulse 1.8s infinite; }
    .el30-slab-dot.down { background: #ef4444; animation: el30cpnPulse 1.8s infinite; }
    .el30-slab-dot.flat { background: #eab308; }
    @keyframes el30cpnPulse { 0% { box-shadow: 0 0 0 0 rgba(255,255,255,.9), 0 0 0 1px rgba(15,23,42,.25); } 70% { box-shadow: 0 0 0 7px rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } 100% { box-shadow: 0 0 0 0 rgba(255,255,255,0), 0 0 0 1px rgba(15,23,42,.25); } }
    .el30cpn-pct { display: inline-flex; align-items: center; border: 2px solid #ede9fe; border-radius: 10px; background: #fff; overflow: hidden; }
    .el30cpn-pct input { width: 56px !important; border: 0 !important; box-shadow: none !important; text-align: center; font-weight: 800; color: #be185d; background: transparent; }
    .el30cpn-pct span { padding: 0 10px 0 2px; font-weight: 800; color: #db2777; }
    .el30cpn-code { display: inline-block; white-space: nowrap; padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: .75rem; letter-spacing: .06em; color: #9ca3af; border: 2px dashed #e5e7eb; background: #f9fafb; }
    .el30cpn-code.is-on { color: #fff; border-color: rgba(255,255,255,.75); background: linear-gradient(135deg, #7c3aed, #db2777); box-shadow: 0 3px 10px rgba(219, 39, 119, .35); }
    .el30cpn-del { width: 30px; height: 30px; border-radius: 50%; border: 0; background: #fee2e2; color: #dc2626; font-weight: 800; line-height: 1; transition: transform .15s, background .15s; }
    .el30cpn-del:hover { background: #dc2626; color: #fff; transform: rotate(90deg); }
    .el30cpn-add { border: 0; border-radius: 999px; padding: 8px 20px; font-weight: 800; color: #fff; background: linear-gradient(135deg, #06b6d4, #6366f1, #a855f7); box-shadow: 0 4px 14px rgba(99, 102, 241, .4); transition: transform .15s; }
    .el30cpn-add:hover { transform: translateY(-2px) scale(1.03); color: #fff; }
    .el30cpn-status { display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: .8rem; font-weight: 600; color: #6b21a8; }
    .el30cpn-status::before { content: ""; width: 9px; height: 9px; border-radius: 50%; background: #a855f7; animation: el30cpnPulse 1.8s infinite; }
    .el30cpn-hist { display: none; margin-top: 16px; padding: 14px 16px 12px; border-radius: 18px; background: #fff; border: 2px solid color-mix(in srgb, var(--c, #7c3aed) 35%, #fff); box-shadow: 0 8px 26px rgba(76, 29, 149, .12); animation: el30cpnIn .25s ease; }
    .el30cpn-hist.show { display: block; }
    @keyframes el30cpnIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .el30cpn-hist-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
    .el30cpn-hist-title { font-weight: 800; color: #3b0764; flex: 1 1 auto; }
    .el30cpn-hist-title small { display: block; font-weight: 600; color: #7c3aed; }
    .el30cpn-hist select { border-radius: 10px; border: 2px solid #ede9fe; font-weight: 700; font-size: .78rem; padding: 3px 8px; }
    .el30cpn-hist .el30cpn-x { border: 0; background: #f3e8ff; color: #7c3aed; width: 28px; height: 28px; border-radius: 50%; font-weight: 800; }
    .el30cpn-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
    .el30cpn-chip { padding: 3px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .el30cpn-chip.up { color: #166534; background: #dcfce7; }
    .el30cpn-chip.down { color: #991b1b; background: #fee2e2; }
    .el30cpn-svg { width: 100%; height: auto; display: block; }
    .el30cpn-svg .line { fill: none; stroke: var(--c, #7c3aed); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 1; stroke-dashoffset: 1; animation: el30cpnDraw 1.1s ease forwards; }
    @keyframes el30cpnDraw { to { stroke-dashoffset: 0; } }
    .el30cpn-svg .pt { fill: #fff; stroke: var(--c, #7c3aed); stroke-width: 2.5; cursor: pointer; transition: r .12s; }
    .el30cpn-svg .pt:hover { r: 7; }
    .el30cpn-svg .grid { stroke: #ede9fe; stroke-width: 1; }
    .el30cpn-svg text { font-size: 11px; font-weight: 700; fill: #6b7280; }
    .el30cpn-scope { margin-top: 16px; padding: 14px 16px; border-radius: 18px; background: #fff; border: 2px solid #ede9fe; box-shadow: 0 6px 20px rgba(76, 29, 149, .08); }
    /* Row one: title on the left, "N selected" pill on the right (it shortens with "…" instead of wrapping). Row two: the two options. Same at every modal width. */
    .el30cpn-scope-head { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
    .el30cpn-scope-top { flex: 1 1 100%; min-width: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .el30cpn-scope-head b { flex: 0 0 auto; color: #3b0764; white-space: nowrap; }
    .el30cpn-scope-modes { flex: 1 1 100%; display: flex; flex-wrap: wrap; gap: 6px 18px; }
    .el30cpn-scope-head label { margin: 0; font-weight: 700; font-size: .85rem; color: #4c1d95; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
    .el30cpn-scope-count { flex: 0 1 auto; min-width: 5.6rem; max-width: 100%; margin-left: auto; padding: 2px 12px; border-radius: 999px; font-size: .74rem; font-weight: 800; line-height: 1.5; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #4c1d95; background: #f3e8ff; }
    .el30cpn-scope-count:empty { display: none; }
    .el30cpn-scope-count.dirty { color: #92400e; background: #fef3c7; }
    .el30cpn-scope-body { margin-top: 12px; }
    .el30cpn-scope-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 8px; }
    .el30cpn-scope-tools input[type=search] { flex: 1 1 200px; min-width: 160px; border-radius: 10px; border: 2px solid #ede9fe; padding: 4px 10px; font-size: .82rem; }
    .el30cpn-mini { border: 0; border-radius: 999px; padding: 4px 12px; font-size: .74rem; font-weight: 800; color: #4c1d95; background: #f3e8ff; }
    .el30cpn-mini:hover { background: #e9d5ff; }
    .el30cpn-sku-list { max-height: 210px; overflow: auto; border: 2px solid #ede9fe; border-radius: 12px; padding: 6px 10px; display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 2px 12px; background: #faf7ff; }
    .el30cpn-sku-list label { margin: 0; font-size: .78rem; font-weight: 600; color: #374151; display: flex; align-items: center; gap: 6px; padding: 2px 0; cursor: pointer; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .el30cpn-sku-more { grid-column: 1 / -1; font-size: .74rem; color: #7c3aed; font-weight: 700; padding: 4px 0; }
    .el30cpn-paste { width: 100%; margin-top: 8px; border-radius: 10px; border: 2px solid #ede9fe; padding: 6px 10px; font-size: .8rem; min-height: 54px; }
    .el30cpn-scope-note { font-size: .74rem; color: #6b21a8; margin-top: 6px; }
    .el30cpn-empty { padding: 24px 0; text-align: center; color: #7c3aed; font-weight: 700; }
    /* Coupon Automation switch: strict 0-sold coupon run by the server, separate from the coupon switch above */
    .el30cpn-auto { margin-top: 16px; padding: 12px 16px; border-radius: 18px; background: #fff; border: 2px solid #fde68a; box-shadow: 0 6px 20px rgba(217, 119, 6, .10); }
    .el30cpn-auto-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .el30cpn-auto-row b { color: #92400e; }
    .el30cpn-auto-state { font-size: .72rem; font-weight: 800; padding: 2px 10px; border-radius: 999px; background: #f3f4f6; color: #374151; }
    .el30cpn-auto-state.on { background: #dcfce7; color: #166534; }
    .el30cpn-auto-last { font-size: .72rem; color: #6b7280; margin-left: auto; }
    /* Running coupons: SKUs that have a 0-sold coupon RUNNING on eBay 1 / 2 / 3, with their eBay link */
    .el30cpn-run { margin-top: 16px; border-radius: 18px; background: #fff; border: 2px solid #dcfce7; box-shadow: 0 6px 20px rgba(22, 163, 74, .10); overflow: hidden; }
    .el30cpn-run-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 16px; cursor: pointer; user-select: none; color: #14532d; background: linear-gradient(90deg, #f0fdf4, #fff); }
    .el30cpn-run-head b { white-space: nowrap; }
    .el30cpn-run-live { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #22c55e; margin-right: 6px; animation: el30cpnLive 1.8s infinite; }
    @keyframes el30cpnLive { 0% { box-shadow: 0 0 0 0 rgba(34,197,94,.6); } 70% { box-shadow: 0 0 0 7px rgba(34,197,94,0); } 100% { box-shadow: 0 0 0 0 rgba(34,197,94,0); } }
    .el30cpn-run-sum { flex: 1 1 auto; min-width: 0; font-size: .74rem; font-weight: 700; color: #166534; opacity: .85; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .el30cpn-run-caret { transition: transform .2s; color: #16a34a; }
    .el30cpn-run.open .el30cpn-run-caret { transform: rotate(180deg); }
    .el30cpn-run-body { padding: 4px 16px 14px; }
    .el30cpn-run-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 8px 0 10px; }
    .el30cpn-run-tab { border: 2px solid #dcfce7; background: #fff; color: #14532d; border-radius: 999px; padding: 4px 14px; font-size: .8rem; font-weight: 800; cursor: pointer; transition: background .15s, transform .15s; }
    .el30cpn-run-tab:hover { background: #f0fdf4; transform: translateY(-1px); }
    .el30cpn-run-tab.active { color: #fff; border-color: #16a34a; background: linear-gradient(135deg, #16a34a, #22c55e); box-shadow: 0 3px 10px rgba(22, 163, 74, .35); }
    .el30cpn-run-tab .n { margin-left: 6px; padding: 1px 8px; border-radius: 999px; font-size: .7rem; background: rgba(0,0,0,.08); }
    .el30cpn-run-tab.active .n { background: rgba(255,255,255,.28); }
    .el30cpn-run-stamp { font-size: .7rem; color: #6b7280; margin-left: auto; }
    .el30cpn-run-camp { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin: 12px 0 6px; font-size: .78rem; font-weight: 800; color: #14532d; }
    .el30cpn-run-camp .code { padding: 2px 10px; border-radius: 8px; color: #fff; letter-spacing: .05em; background: linear-gradient(135deg, #7c3aed, #db2777); }
    .el30cpn-run-camp .pct { padding: 2px 10px; border-radius: 999px; background: #dcfce7; color: #166534; }
    .el30cpn-run-camp .meta { font-weight: 600; color: #6b7280; }
    .el30cpn-run-list { max-height: 300px; overflow: auto; border: 2px solid #dcfce7; border-radius: 12px; background: #f7fdf9; }
    .el30cpn-run-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 6px 12px; border-bottom: 1px solid #e7f5ec; font-size: .8rem; }
    .el30cpn-run-row:last-child { border-bottom: 0; }
    .el30cpn-run-row:hover { background: #ecfdf3; }
    .el30cpn-run-skus { display: flex; flex-wrap: wrap; gap: 4px 6px; min-width: 0; }
    .el30cpn-run-sku { padding: 1px 9px; border-radius: 999px; background: #fff; border: 1px solid #bbf7d0; font-weight: 700; color: #14532d; word-break: break-word; }
    .el30cpn-run-sku.none { border-style: dashed; color: #9ca3af; font-weight: 600; }
    .el30cpn-run-link { white-space: nowrap; font-weight: 800; font-size: .74rem; color: #4338ca; text-decoration: none; padding: 2px 10px; border-radius: 999px; background: #eef2ff; }
    .el30cpn-run-link:hover { background: #e0e7ff; color: #3730a3; text-decoration: underline; }
    .el30cpn-run-msg { padding: 18px 12px; text-align: center; font-size: .8rem; font-weight: 700; color: #166534; }
    .el30cpn-run-msg.err { color: #b91c1c; }
</style>
<div class="modal fade el30cpn" id="{{ $ebayZeroSoldPrefix }}-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content el30cpn-content">
            <div class="el30cpn-hero">
                <img class="el30cpn-gif" src="{{ asset('images/ebay-coupon.gif') }}" alt="Coupon">
                <div class="el30cpn-hero-text">
                    <span class="el30cpn-mkt">
                        <img src="{{ asset('uploads/'.(['ebay1' => 1, 'ebay2' => 2, 'ebay3' => 3][$ebayZeroSoldChannel] ?? 1).'.png') }}" alt="">
                        {{ ['ebay1' => 'eBay', 'ebay2' => 'eBay 2', 'ebay3' => 'eBay 3'][$ebayZeroSoldChannel] ?? 'eBay' }}
                    </span>
                    <h5 class="modal-title">EL30 Dil % Coupons</h5>
                    <div class="el30cpn-sub">
                        @if($ebayZeroSoldChannel === 'ebay2')
                            Every parent gets the eBay coupon of the slab its sell-through falls in. All its SKUs share that coupon.
                        @else
                            Every SKU gets the eBay coupon of the slab its sell-through falls in.
                        @endif
                    </div>
                    <span class="el30cpn-formula">EL30 Dil % = E L30 ÷ INV × 100 @if($ebayZeroSoldChannel === 'ebay2')(summed over the parent's SKUs) @endif</span>
                </div>
                <div class="el30cpn-power form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="{{ $ebayZeroSoldPrefix }}-switch">
                    <label class="form-check-label" for="{{ $ebayZeroSoldPrefix }}-switch" id="{{ $ebayZeroSoldPrefix }}-switch-label" title="On: slab changes are saved and coupons are pushed to eBay automatically."><i class="fas fa-bolt"></i> Save &amp; Autopush <span class="el30cpn-state" id="{{ $ebayZeroSoldPrefix }}-switch-state">Off</span></label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="el30cpn-note">
                    <i class="fas fa-lightbulb"></i>
                    <div>INV must be above 0. The <b>0–0</b> slab is E L30 = 0. Coupon % of <b>0</b> leaves that slab off. eBay accepts <b>5–80</b>, letters and numbers only. @if($ebayZeroSoldChannel === 'ebay2')E L30 and INV are totals across a parent's SKUs, and the count is parents. @endif Click a colored dot next to a {{ $ebayZeroSoldChannel === 'ebay2' ? 'parent' : 'SKUs' }} count to see that slab's history.</div>
                </div>
                <div class="table-responsive">
                    <table class="el30cpn-table">
                        <thead>
                            <tr>
                                <th>EL30 Dil % From</th>
                                <th>EL30 Dil % To</th>
                                <th class="text-center">{{ $ebayZeroSoldSnapshot ? 'Count' : ($ebayZeroSoldChannel === 'ebay2' ? 'Parents' : 'SKUs') }}</th>
                                <th>Coupon %</th>
                                <th>eBay code</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="{{ $ebayZeroSoldPrefix }}-slabs"></tbody>
                    </table>
                </div>
                <button type="button" class="el30cpn-add" id="{{ $ebayZeroSoldPrefix }}-add"><i class="fas fa-plus me-1"></i> Add slab</button>
                @unless($ebayZeroSoldSnapshot)
                <div class="el30cpn-scope" id="{{ $ebayZeroSoldPrefix }}-scope">
                    <div class="el30cpn-scope-head">
                        <div class="el30cpn-scope-top">
                            <b><i class="fas fa-check-square me-1"></i> Run coupon on</b>
                            <span class="el30cpn-scope-count" id="{{ $ebayZeroSoldPrefix }}-scope-count"></span>
                        </div>
                        <div class="el30cpn-scope-modes">
                            <label><input type="radio" name="{{ $ebayZeroSoldPrefix }}-scope-mode" value="all" checked> All SKUs</label>
                            <label><input type="radio" name="{{ $ebayZeroSoldPrefix }}-scope-mode" value="selected"> Selected SKUs only</label>
                        </div>
                    </div>
                    <div class="el30cpn-scope-body" id="{{ $ebayZeroSoldPrefix }}-scope-body" style="display:none;">
                        <div class="el30cpn-scope-tools">
                            <input type="search" id="{{ $ebayZeroSoldPrefix }}-sku-search" placeholder="Search SKU…" autocomplete="off">
                            <button type="button" class="el30cpn-mini" id="{{ $ebayZeroSoldPrefix }}-sku-all">Select all matching</button>
                            <button type="button" class="el30cpn-mini" id="{{ $ebayZeroSoldPrefix }}-sku-none">Clear selection</button>
                        </div>
                        <div class="el30cpn-sku-list" id="{{ $ebayZeroSoldPrefix }}-sku-list"></div>
                        <textarea class="el30cpn-paste" id="{{ $ebayZeroSoldPrefix }}-sku-paste" placeholder="Or paste SKUs here (comma or one per line)"></textarea>
                        <button type="button" class="el30cpn-mini mt-1" id="{{ $ebayZeroSoldPrefix }}-sku-addpaste">Add pasted SKUs</button>
                        <div class="el30cpn-scope-note">The coupon slabs above then apply only to the selected SKUs. A SKU that is not selected gets no coupon, and one it already has is removed from eBay when you click Apply.</div>
                    </div>
                    <button type="button" class="el30cpn-add mt-2" id="{{ $ebayZeroSoldPrefix }}-scope-apply"><i class="fas fa-check me-1"></i> Apply</button>
                </div>
                @endunless
                <div class="el30cpn-auto" id="{{ $ebayZeroSoldPrefix }}-auto">
                    <div class="el30cpn-auto-row">
                        <b><i class="fas fa-robot me-1"></i> Coupon Automation</b>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $ebayZeroSoldPrefix }}-auto-switch" aria-label="Coupon Automation">
                        </div>
                        <span class="el30cpn-auto-state" id="{{ $ebayZeroSoldPrefix }}-auto-state">Loading…</span>
                        <span class="el30cpn-auto-last" id="{{ $ebayZeroSoldPrefix }}-auto-last"></span>
                    </div>
                    <div class="el30cpn-scope-note">Every 10 minutes the server enrols SKUs whose EL30 is <b>0</b> and removes SKUs whose EL30 is <b>1 or more</b> (never moved to another coupon), even with this page closed. Independent of Push on Reload: it never starts a price push or a PRMT job. Needs the coupon switch above to be On. While this is On the page no longer pushes coupons itself. Default Off.</div>
                </div>
                <div class="el30cpn-run" id="{{ $ebayZeroSoldPrefix }}-run">
                    <div class="el30cpn-run-head" id="{{ $ebayZeroSoldPrefix }}-run-toggle" role="button" tabindex="0" aria-expanded="false">
                        <b><span class="el30cpn-run-live"></span><i class="fas fa-ticket-alt me-1"></i> Running coupons</b>
                        <span class="el30cpn-run-sum" id="{{ $ebayZeroSoldPrefix }}-run-sum">SKUs with a coupon live on eBay 1 · 2 · 3, with their eBay link</span>
                        <i class="fas fa-chevron-down el30cpn-run-caret"></i>
                    </div>
                    <div class="el30cpn-run-body" id="{{ $ebayZeroSoldPrefix }}-run-body" style="display:none;">
                        <div class="el30cpn-run-tabs" id="{{ $ebayZeroSoldPrefix }}-run-tabs">
                            <button type="button" class="el30cpn-run-tab" data-ch="ebay1">eBay 1 <span class="n">…</span></button>
                            <button type="button" class="el30cpn-run-tab" data-ch="ebay2">eBay 2 <span class="n">…</span></button>
                            <button type="button" class="el30cpn-run-tab" data-ch="ebay3">eBay 3 <span class="n">…</span></button>
                        </div>
                        <div class="el30cpn-scope-tools">
                            <input type="search" id="{{ $ebayZeroSoldPrefix }}-run-search" placeholder="Search SKU or eBay item id…" autocomplete="off">
                            <button type="button" class="el30cpn-mini" id="{{ $ebayZeroSoldPrefix }}-run-refresh"><i class="fas fa-sync-alt me-1"></i> Refresh from eBay</button>
                            <span class="el30cpn-run-stamp" id="{{ $ebayZeroSoldPrefix }}-run-stamp"></span>
                        </div>
                        <div id="{{ $ebayZeroSoldPrefix }}-run-list"></div>
                        <div class="el30cpn-scope-note">Read live from eBay: only the 0-sold coupons (<b>SAVE…OFF</b> codes) that are <b>RUNNING</b> right now. Paused, scheduled and ended coupons, and the account's other coupons, are not listed. A listing with several SKUs (variations) shows all of them. Cached for up to 5 minutes; Refresh reads eBay again.</div>
                    </div>
                </div>
                <div class="el30cpn-status" id="{{ $ebayZeroSoldPrefix }}-status"></div>
                <div class="el30cpn-hist" id="{{ $ebayZeroSoldPrefix }}-hist">
                    <div class="el30cpn-hist-head">
                        <div class="el30cpn-hist-title"><span class="el30cpn-hist-name"></span><small>SKUs per day (daily snapshot)</small></div>
                        <select class="el30cpn-hist-range" aria-label="Range">
                            <option value="7">7 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="90">90 days</option>
                            <option value="0">All</option>
                        </select>
                        <button type="button" class="el30cpn-x" aria-label="Close history">×</button>
                    </div>
                    <div class="el30cpn-chips"></div>
                    <div class="el30cpn-chart"></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if($ebayZeroSoldPart === 'column')
{
    title: "Coupon",
    field: "zero_sold_coupon_code",
    hozAlign: "center",
    width: 92,
    headerTooltip: "Public eBay coupon from the EL30 Dil % slab. EL30 Dil % = E L30 ÷ INV × 100. INV = 0 is blank. Gray means the code is still sending.",
    formatter: function(cell) {
        const data = cell.getRow().getData() || {};
        const code = (typeof window.ebayZeroSoldColumnCode === 'function') ? window.ebayZeroSoldColumnCode(data) : '';
        if (!code) return '';
        const live = String(data.zero_sold_coupon_code || '').trim().toUpperCase();
        // A renewed campaign has a new code (SAVE05OFF -> SAVE05OFF2): still the same coupon, not "sending".
        const same = (typeof window.ebayZeroSoldSameCoupon === 'function') ? window.ebayZeroSoldSameCoupon(live, code) : (live === code.toUpperCase());
        const pending = !same;
        const shown = (!pending && live) ? live : code;
        const color = pending ? '#6c757d' : '#0d6efd';
        const title = pending ? ('Sending ' + code + ' to eBay') : (shown + ' is live on eBay');
        return '<span style="color:' + color + ';font-weight:600;font-size:11px;" title="' + title + '">' + shown + '</span>';
    }
},
@endif

@if($ebayZeroSoldPart === 'script')
(function() {
    const prefix = @json($ebayZeroSoldPrefix);
    const url = @json($ebayZeroSoldUrl);
    const histUrl = @json($ebayZeroSoldHistUrl);
    const runningUrl = @json($ebayZeroSoldRunningUrl);
    const autoUrl = @json($ebayZeroSoldAutoUrl);
    const channelLabel = @json($ebayZeroSoldChannelLabel);
    const SLAB_COLORS = ['#ef4444', '#f97316', '#eab308', '#22c55e', '#06b6d4', '#6366f1', '#a855f7', '#ec4899'];
    const skipOffSync = @json(($ebayZeroSoldChannel ?? '') === 'ebay3');
    const snapshotMode = @json($ebayZeroSoldSnapshot);
    const perParent = @json(($ebayZeroSoldChannel ?? '') === 'ebay2');
    const state = {
        enabled: false,
        // Coupon Automation is ON for this account: the server job owns the coupon, the page must not push it.
        automation: false,
        slabs: [
            { min: 0, max: 0, pct: 5 },
            { min: 0.01, max: 10, pct: 0 },
            { min: 10, max: 25, pct: 0 },
            { min: 25, max: 50, pct: 0 },
            { min: 50, max: 100, pct: 0 },
            { min: 100, max: 9999, pct: 0 }
        ],
        ready: false,
        loading: false,
        saving: false,
        pending: false,
        abort: false,
        afterSave: null,
        // Which SKUs the coupon runs on: "all", or only `selected` (the applied, saved list). `draft` is the list being edited.
        scope: 'all',
        selected: [],
        selSet: {},
        draft: {}
    };
    let applyTimer = null;

    function couponPct(pct) {
        const n = Math.round(Number(pct) || 0);
        return (n >= 5 && n <= 80) ? n : 0;
    }
    function codeFor(pct) {
        const n = couponPct(pct);
        return n >= 5 ? ('SAVE' + String(n).padStart(2, '0') + 'OFF') : '';
    }
    // eBay keeps a code reserved after its campaign ends, so a renewal gets a generation number:
    // SAVE05OFF, SAVE05OFF2, SAVE05OFF3 ... All of them are the same 5% coupon.
    function codeKey(code) {
        return String(code || '').trim().toUpperCase().replace(/^(SAVE\d+OFF)\d{0,3}$/, '$1');
    }
    window.ebayZeroSoldSameCoupon = function(a, b) { return codeKey(a) === codeKey(b); };
    function rowSku(data) {
        return String((data && (data['(Child) sku'] || data.sku)) || '').trim();
    }
    function isParent(data) {
        if (!data) return true;
        if (data.is_parent_summary) return true;
        return rowSku(data).toUpperCase().indexOf('PARENT') !== -1;
    }
    // EL30 Dil % = E L30 (the eBay L30 column) ÷ INV × 100.
    function rowMetrics(data) {
        const inv = parseFloat(data && data.INV) || 0;
        const el30 = parseFloat(data && data['eBay L30']) || 0;
        return { inv: inv, ov: el30, dil: inv > 0 ? (el30 / inv) * 100 : null };
    }
    // eBay 2 only: slabs are decided per parent. E L30 and INV are summed over the parent's child SKUs,
    // and every child SKU gets the coupon of its parent's slab.
    function familyKey(data) {
        const p = String((data && (data.Parent || data.parent)) || '').replace(/^PARENT\s+/i, '').trim().toUpperCase();
        return (p && p !== 'PARENT') ? p : ('SKU:' + rowSku(data).toUpperCase());
    }
    let famCache = null;
    function familyMap() {
        const list = rows();
        const now = Date.now();
        if (famCache && famCache.len === list.length && now - famCache.t < 3000) return famCache.map;
        const map = {};
        list.forEach(function(d) {
            if (!d || isParent(d)) return;
            const key = familyKey(d);
            const fam = map[key] || (map[key] = { inv: 0, l30: 0 });
            fam.inv += parseFloat(d.INV) || 0;
            fam.l30 += parseFloat(d['eBay L30']) || 0;
        });
        famCache = { len: list.length, t: now, map: map };
        return map;
    }
    function famMetric(fam) {
        return { inv: fam.inv, ov: fam.l30, dil: fam.inv > 0 ? (fam.l30 / fam.inv) * 100 : null };
    }
    // Metric used to pick a SKU's slab: its parent's totals on eBay 2, its own numbers elsewhere.
    function metricFor(data) {
        if (!perParent) return rowMetrics(data);
        const fam = familyMap()[familyKey(data)];
        return fam ? famMetric(fam) : rowMetrics(data);
    }
    function contains(dil, ov, slab, prevMax) {
        const min = Number(slab.min) || 0;
        const max = Number(slab.max) || 0;
        if (Math.abs(min) < 0.0000001 && Math.abs(max) < 0.0000001) return Math.abs(ov) < 0.0000001;
        const shares = prevMax !== null && Math.abs(min - prevMax) < 0.0001;
        const loOk = shares ? dil > min : dil >= min;
        return loOk && dil <= max;
    }
    function slabFor(data) {
        if (!data || isParent(data)) return null;
        const metric = metricFor(data);
        if (!(metric.inv > 0)) return null;
        let prevMax = null;
        const slabs = state.slabs || [];
        for (let i = 0; i < slabs.length; i++) {
            if (contains(metric.dil, metric.ov, slabs[i], prevMax)) return slabs[i];
            prevMax = Number(slabs[i].max) || 0;
        }
        return null;
    }
    function columnCode(data) {
        if (!state.enabled) return '';
        if (state.scope === 'selected' && !state.selSet[rowSku(data).toUpperCase()]) return '';
        const slab = slabFor(data);
        return slab ? codeFor(slab.pct) : '';
    }
    window.ebayZeroSoldColumnCode = columnCode;
    // SKUs currently on an EL30 Dil % coupon (null until the setting has loaded). Drives the EL30 CPN history dot.
    window.ebayZeroSoldCouponCount = function() {
        if (!state.ready) return null;
        if (!state.enabled) return 0;
        let n = 0;
        rows().forEach(function(data) {
            if (data && !isParent(data) && columnCode(data)) n++;
        });
        return n;
    };
    function announce() {
        scheduleHistReport();
        try { document.dispatchEvent(new CustomEvent('ebayZeroSoldChanged', { detail: { channel: @json($ebayZeroSoldChannel) } })); } catch (e) {}
    }

    // eBay 3 sends a tree: child SKUs sit inside each parent's `_children`. Flatten it, or the coupon
    // rule only ever sees the parent rows (which it skips) and no child SKU gets a coupon.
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
        if (Array.isArray(window.allTableData) && window.allTableData.length) return flatten(window.allTableData);
        const table = window.table;
        if (table && typeof table.getData === 'function') return flatten(table.getData() || []);
        return [];
    }
    function counts() {
        // Snapshot mode: latest saved count per slab (null = nothing saved for that slab yet).
        if (snapshotMode) return (state.slabs || []).map(function(s) { return snapPair(slabKey(s)).live; });
        const totals = (state.slabs || []).map(function() { return 0; });
        // One unit per parent on eBay 2, one per SKU elsewhere.
        let units = [];
        if (perParent) {
            const map = familyMap();
            units = Object.keys(map).map(function(key) { return famMetric(map[key]); });
        } else {
            rows().forEach(function(data) {
                if (data && !isParent(data)) units.push(rowMetrics(data));
            });
        }
        units.forEach(function(metric) {
            if (!(metric.inv > 0)) return;
            let prevMax = null;
            for (let i = 0; i < state.slabs.length; i++) {
                if (contains(metric.dil, metric.ov, state.slabs[i], prevMax)) {
                    totals[i] += 1;
                    return;
                }
                prevMax = Number(state.slabs[i].max) || 0;
            }
        });
        return totals;
    }
    function activeCodes() {
        const seen = {};
        const out = [];
        (state.slabs || []).forEach(function(slab) {
            const code = codeFor(slab.pct);
            if (code && !seen[code]) {
                seen[code] = true;
                out.push(code);
            }
        });
        return out;
    }
    function paintChrome() {
        const on = !!state.enabled;
        const codes = activeCodes();
        let label = 'EL30 CPN Off';
        if (on && codes.length === 1) label = 'EL30 CPN ' + codes[0];
        else if (on && codes.length > 1) label = 'EL30 CPN On';
        if (on && codes.length && state.scope === 'selected') label += ' · ' + state.selected.length + ' SKUs';
        $('#' + prefix + '-switch').prop('checked', on);
        $('#' + prefix + '-switch-state').text(on ? 'On' : 'Off').toggleClass('is-on', on);
        $('#' + prefix + '-btn')
            .toggleClass('btn-outline-secondary', !on || !codes.length)
            .toggleClass('btn-primary', on && codes.length > 0)
            .html('<i class="fas fa-ticket-alt"></i> ' + label);
        const tally = counts();
        $('#' + prefix + '-slabs tr').each(function(i) {
            $(this).find('.ebay-dil-count').text(cnt(tally[i]));
            const pct = couponPct($(this).find('.ebay-dil-pct').val());
            $(this).find('.ebay-dil-code').text(codeFor(pct) || '—').toggleClass('is-on', !!codeFor(pct));
        });
        paintDots(tally);
        announce();
    }
    function paintSlabs() {
        const tally = counts();
        const html = (state.slabs || []).map(function(slab, i) {
            const pct = couponPct(slab.pct);
            const code = codeFor(pct);
            const color = SLAB_COLORS[i % SLAB_COLORS.length];
            return '<tr style="--c:' + color + ';">'
                + '<td><input type="number" step="0.01" class="form-control form-control-sm el30cpn-input ebay-dil-min" value="' + slab.min + '"></td>'
                + '<td><input type="number" step="0.01" class="form-control form-control-sm el30cpn-input ebay-dil-max" value="' + slab.max + '"></td>'
                + '<td class="text-center"><span class="el30cpn-count"><span class="ebay-dil-count">' + cnt(tally[i]) + '</span>'
                + '<span class="el30-slab-dot none" data-i="' + i + '" title="Click for history"></span></span></td>'
                + '<td><div class="el30cpn-pct"><input type="number" min="0" max="80" step="1" class="form-control form-control-sm ebay-dil-pct" value="' + pct + '"><span>%</span></div></td>'
                + '<td><span class="el30cpn-code ebay-dil-code' + (code ? ' is-on' : '') + '">' + (code || '—') + '</span></td>'
                + '<td class="text-end"><button type="button" class="el30cpn-del ebay-dil-del" data-i="' + i + '" aria-label="Remove slab">×</button></td>'
                + '</tr>';
        }).join('');
        $('#' + prefix + '-slabs').html(html);
        paintChrome();
    }
    // ---- Daily SKU count per slab: history dot + graph ----
    state.hist = null;
    let histReportTimer = null;
    let histReportSig = '';
    let histOpenIdx = null;
    function r2(n) { return Math.round((Number(n) || 0) * 100) / 100; }
    function slabKey(slab) {
        const a = r2(slab.min), b = r2(slab.max);
        return String(Math.min(a, b)) + '-' + String(Math.max(a, b));
    }
    function todayPt() {
        if (state.hist && state.hist.today) return state.hist.today;
        try { return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Los_Angeles' }).format(new Date()); }
        catch (e) { return new Date().toISOString().slice(0, 10); }
    }
    function prevCount(key) {
        const days = (state.hist && state.hist.days) || {};
        const today = todayPt();
        const keys = Object.keys(days).sort().reverse();
        for (let i = 0; i < keys.length; i++) {
            if (keys[i] >= today) continue;
            const row = days[keys[i]];
            if (row && row[key] != null && isFinite(Number(row[key]))) return Number(row[key]);
        }
        return null;
    }
    // Snapshot mode: newest saved count for a slab, the one before it, and the newest date.
    function snapPair(key) {
        const days = (state.hist && state.hist.days) || {};
        const found = [];
        Object.keys(days).sort().reverse().forEach(function(d) {
            if (found.length >= 2) return;
            const row = days[d];
            if (row && row[key] != null && isFinite(Number(row[key]))) found.push({ d: d, v: Number(row[key]) });
        });
        return {
            live: found[0] ? found[0].v : null,
            date: found[0] ? found[0].d : null,
            prev: found[1] ? found[1].v : null
        };
    }
    function cnt(v) { return (snapshotMode && v == null) ? '—' : (v || 0); }
    function dotClass(live, prev, invert) {
        if (live == null || prev == null || !isFinite(live)) return 'none';
        const d = live - prev;
        let c = d > 0 ? 'up' : (d < 0 ? 'down' : 'flat');
        if (invert && c === 'up') c = 'down';
        else if (invert && c === 'down') c = 'up';
        return c;
    }
    function paintDots(tally) {
        $('#' + prefix + '-slabs tr').each(function(i) {
            const slab = (state.slabs || [])[i];
            const $dot = $(this).find('.el30-slab-dot');
            if (!slab || !$dot.length) return;
            let live = tally[i] || 0;
            let prev = prevCount(slabKey(slab));
            if (snapshotMode) {
                const snap = snapPair(slabKey(slab));
                live = snap.live;
                prev = snap.prev;
                $(this).find('.el30cpn-count').attr('title', snap.date
                    ? 'Latest saved count (' + snap.date + ') from the eBay page'
                    : 'No saved count for this slab yet');
            }
            // 0–0 slab = SKUs with no E L30 sales, so fewer of them is the good direction.
            const zeroSlab = Math.abs(Number(slab.min) || 0) < 0.0000001 && Math.abs(Number(slab.max) || 0) < 0.0000001;
            const cls = dotClass(live, prev, zeroSlab);
            let tip = 'Click for history (no prior day saved yet).';
            if (prev != null) {
                const diff = live - prev;
                tip = (diff > 0 ? 'Up ' + diff : (diff < 0 ? 'Down ' + Math.abs(diff) : 'Same'))
                    + ' vs prior day (' + prev + ' → ' + live + '). Click for history.';
            }
            $dot.attr('class', 'el30-slab-dot ' + cls).attr('title', tip);
        });
        if (histOpenIdx !== null) drawHist();
    }
    function loadHist() {
        $.get(histUrl, function(res) {
            if (!res || !res.success) return;
            state.hist = { today: res.today, days: res.days || {} };
            // Snapshot mode: the counts themselves come from history, so repaint them too.
            if (snapshotMode) paintChrome();
            else paintDots(counts());
        });
    }
    function histSeries(key, live) {
        const days = (state.hist && state.hist.days) || {};
        const today = todayPt();
        const out = [];
        Object.keys(days).sort().forEach(function(d) {
            if (d === today && !snapshotMode) return;
            const row = days[d];
            if (row && row[key] != null && isFinite(Number(row[key]))) out.push({ d: d, v: Number(row[key]) });
        });
        // Snapshot mode already includes today's saved point; there is no live count to append.
        if (!snapshotMode && live != null) out.push({ d: today, v: live });
        return out;
    }
    function dLabel(ymd) {
        return new Date(ymd + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: '2-digit' });
    }
    function chartSvg(pts, color) {
        if (!pts.length) return '<div class="el30cpn-empty">No history yet. Today\'s count is saved automatically.</div>';
        const W = 700, H = 230, pl = 44, pr = 16, pt = 14, pb = 34;
        let max = Math.max.apply(null, pts.map(function(p) { return p.v; }));
        let min = Math.min.apply(null, pts.map(function(p) { return p.v; }));
        if (max === min) { max += 1; min = Math.max(0, min - 1); }
        const pad = (max - min) * 0.15;
        const hi = max + pad, lo = Math.max(0, min - pad);
        const x = function(i) { return pts.length === 1 ? pl + (W - pl - pr) / 2 : pl + (W - pl - pr) * i / (pts.length - 1); };
        const y = function(v) { return pt + (H - pt - pb) * (1 - (v - lo) / (hi - lo)); };
        const gid = 'el30g-' + prefix;
        let svg = '<svg class="el30cpn-svg" viewBox="0 0 ' + W + ' ' + H + '" style="--c:' + color + ';">'
            + '<defs><linearGradient id="' + gid + '" x1="0" y1="0" x2="0" y2="1">'
            + '<stop offset="0%" stop-color="' + color + '" stop-opacity="0.38"/><stop offset="100%" stop-color="' + color + '" stop-opacity="0.02"/></linearGradient></defs>';
        for (let k = 0; k <= 4; k++) {
            const gv = lo + (hi - lo) * k / 4, gy = y(gv);
            svg += '<line class="grid" x1="' + pl + '" y1="' + gy + '" x2="' + (W - pr) + '" y2="' + gy + '"/>'
                + '<text x="' + (pl - 8) + '" y="' + (gy + 4) + '" text-anchor="end">' + Math.round(gv) + '</text>';
        }
        const line = pts.map(function(p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ',' + y(p.v).toFixed(1); }).join(' ');
        if (pts.length > 1) {
            svg += '<path d="' + line + ' L' + x(pts.length - 1).toFixed(1) + ',' + (H - pb) + ' L' + x(0).toFixed(1) + ',' + (H - pb) + ' Z" fill="url(#' + gid + ')"/>'
                + '<path class="line" pathLength="1" d="' + line + '"/>';
        }
        const step = Math.max(1, Math.ceil(pts.length / 8));
        pts.forEach(function(p, i) {
            svg += '<circle class="pt" cx="' + x(i).toFixed(1) + '" cy="' + y(p.v).toFixed(1) + '" r="5"><title>' + dLabel(p.d) + ': ' + p.v + ' SKUs</title></circle>';
            if (i % step === 0 || i === pts.length - 1) {
                svg += '<text x="' + x(i).toFixed(1) + '" y="' + (H - 12) + '" text-anchor="middle">' + dLabel(p.d) + '</text>';
            }
        });
        return svg + '</svg>';
    }
    function drawHist() {
        const i = histOpenIdx;
        const slab = (state.slabs || [])[i];
        const $panel = $('#' + prefix + '-hist');
        if (i === null || !slab) { $panel.removeClass('show'); return; }
        const color = SLAB_COLORS[i % SLAB_COLORS.length];
        const tally = counts();
        let pts = histSeries(slabKey(slab), tally[i] || 0);
        const range = parseInt($panel.find('.el30cpn-hist-range').val(), 10) || 0;
        if (range > 0 && pts.length) {
            const end = new Date(pts[pts.length - 1].d + 'T12:00:00');
            end.setDate(end.getDate() - (range - 1));
            const cut = end.toISOString().slice(0, 10);
            pts = pts.filter(function(p) { return p.d >= cut; });
        }
        $panel.css('--c', color);
        $panel.find('.el30cpn-hist-name').text('SKUs with EL30 Dil % ' + slab.min + ' – ' + slab.max);
        const vals = pts.map(function(p) { return p.v; });
        const last = vals.length ? vals[vals.length - 1] : null;
        const prev = vals.length > 1 ? vals[vals.length - 2] : null;
        let chips = '';
        if (last !== null) chips += '<span class="el30cpn-chip">Now ' + last + '</span>';
        if (prev !== null) {
            const d = last - prev;
            chips += '<span class="el30cpn-chip ' + (d > 0 ? 'up' : (d < 0 ? 'down' : '')) + '">' + (d > 0 ? '▲ +' : (d < 0 ? '▼ ' : '● ')) + d + ' vs prior</span>';
        }
        if (vals.length) {
            chips += '<span class="el30cpn-chip">Peak ' + Math.max.apply(null, vals) + '</span>'
                + '<span class="el30cpn-chip">Low ' + Math.min.apply(null, vals) + '</span>'
                + '<span class="el30cpn-chip">' + vals.length + ' day' + (vals.length === 1 ? '' : 's') + '</span>';
        }
        $panel.find('.el30cpn-chips').html(chips);
        $panel.find('.el30cpn-chart').html(chartSvg(pts, color));
        $panel.addClass('show');
    }
    function histCounts() {
        const t = counts();
        return (state.slabs || []).map(function(s, i) { return { min: r2(s.min), max: r2(s.max), count: t[i] || 0 }; });
    }
    // Saves today's per-slab SKU counts once the grid is loaded (not while the modal is being edited).
    function scheduleHistReport() {
        if (!state.ready || modalOpen() || !rows().length) return;
        const list = histCounts();
        const sig = JSON.stringify(list);
        if (sig === histReportSig) return;
        clearTimeout(histReportTimer);
        histReportTimer = setTimeout(function() {
            if (document.visibilityState === 'hidden') return;
            histReportSig = sig;
            $.ajax({
                url: histUrl,
                method: 'POST',
                contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: JSON.stringify({ counts: list }),
                success: function() {
                    if (!state.hist) state.hist = { today: todayPt(), days: {} };
                    const today = state.hist.today;
                    state.hist.days[today] = state.hist.days[today] || {};
                    list.forEach(function(c) { state.hist.days[today][slabKey(c)] = c.count; });
                },
                error: function() { histReportSig = ''; }
            });
        }, 2500);
    }
    function readSlabs() {
        const body = $('#' + prefix + '-slabs tr');
        if (!body.length) return state.slabs.slice();
        const out = [];
        body.each(function() {
            let min = Number($(this).find('.ebay-dil-min').val());
            let max = Number($(this).find('.ebay-dil-max').val());
            if (!isFinite(min)) min = 0;
            if (!isFinite(max)) max = 0;
            if (max < min) {
                const swap = min;
                min = max;
                max = swap;
                $(this).find('.ebay-dil-min').val(min);
                $(this).find('.ebay-dil-max').val(max);
            }
            out.push({
                min: min,
                max: max,
                pct: couponPct($(this).find('.ebay-dil-pct').val())
            });
        });
        return out.length ? out : state.slabs.slice();
    }
    function modalOpen() {
        const el = document.getElementById(prefix + '-modal');
        return !!(el && el.classList.contains('show'));
    }
    function patchRow(sku, code) {
        const want = String(sku || '').trim().toUpperCase();
        if (!want) return;
        const apply = function(data) {
            if (!data || rowSku(data).toUpperCase() !== want) return;
            data.zero_sold_coupon_code = code || null;
        };
        try { if (typeof allTableData !== 'undefined' && Array.isArray(allTableData)) flatten(allTableData).forEach(apply); } catch (e) {}
        if (Array.isArray(window.allTableData)) flatten(window.allTableData).forEach(apply);
        const table = window.table;
        if (table && typeof table.getRows === 'function') {
            // Child SKU rows of a tree table (eBay 3) are nested under their parent row.
            const visit = function(row) {
                const data = row.getData() || {};
                if (rowSku(data).toUpperCase() === want && typeof row.update === 'function') {
                    row.update({ zero_sold_coupon_code: code || null });
                }
                if (typeof row.getTreeChildren === 'function') {
                    (row.getTreeChildren() || []).forEach(visit);
                }
            };
            table.getRows().forEach(visit);
        }
    }
    function jobs() {
        const codeBySku = {};
        const out = [];
        rows().forEach(function(data) {
            if (!data || isParent(data)) return;
            const sku = rowSku(data);
            if (!sku || codeBySku[sku.toUpperCase()]) return;
            codeBySku[sku.toUpperCase()] = true;
            // Not listed on this eBay account (no listing id): the server can only answer "item_id not found",
            // so do not send it on every load.
            if (Object.prototype.hasOwnProperty.call(data, 'eBay_item_id') && !String(data.eBay_item_id || '').trim()) return;
            const stored = String(data.zero_sold_coupon_code || '').trim().toUpperCase();
            const want = columnCode(data).toUpperCase();
            // Same coupon even when the campaign was renewed under a new code (SAVE05OFF -> SAVE05OFF2).
            if (want && codeKey(stored) === codeKey(want)) return;
            if (!want && stored === '') return;
            const job = { sku: sku, on: !!want, pct: want ? couponPct(want.replace(/\D/g, '')) : 0, el30: rowMetrics(data).ov };
            if (perParent) {
                const fam = metricFor(data);
                job.family_el30 = fam.ov;
                job.family_inv = fam.inv;
            }
            out.push(job);
        });
        return out;
    }
    function sync() {
        if (!state.ready) return;
        if (state.automation) {
            // The server job (strict 0-sold rule) owns this coupon. The page never pushes it, so it can never put a SKU
            // that has sold back on the coupon because an above-zero slab offers a percent.
            $('#' + prefix + '-status').text('Coupon Automation is On: the server manages this coupon every 10 minutes.');
            return;
        }
        if (state.saving) { state.pending = true; return; }
        const list = jobs();
        if (!list.length) {
            $('#' + prefix + '-status').text(state.enabled ? 'Coupons follow the EL30 Dil % slabs.' : 'Coupon is off.');
            return;
        }
        state.saving = true;
        let index = 0, ok = 0, fail = 0;
        function finish() {
            state.saving = false;
            state.abort = false;
            $('#' + prefix + '-status').text('eBay EL30 Dil % coupon: ' + ok + ' updated, ' + fail + ' failed.');
            // A switch/slab change arrived mid-push: save it now (after this chunk ended), then re-sync.
            if (typeof state.afterSave === 'function') {
                const run = state.afterSave;
                state.afterSave = null;
                state.pending = false;
                run();
                return;
            }
            if (state.pending) { state.pending = false; sync(); }
        }
        function next() {
            if (state.abort || index >= list.length) { finish(); return; }
            const chunk = list.slice(index, index + 4);
            index += chunk.length;
            $('#' + prefix + '-status').text('Updating eBay coupon ' + index + ' / ' + list.length + '…');
            $.ajax({
                url: url,
                method: 'POST',
                contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: JSON.stringify({ enabled: !!state.enabled, slabs: state.slabs, items: chunk }),
                success: function(res) {
                    if (res && Array.isArray(res.slabs) && !modalOpen()) state.slabs = res.slabs;
                    (res && res.results ? res.results : []).forEach(function(row) {
                        if (row && row.success) {
                            ok++;
                            patchRow(row.sku, row.on ? (row.coupon_code || '') : null);
                        } else {
                            fail++;
                        }
                    });
                    paintChrome();
                    next();
                },
                error: function(xhr) {
                    fail += chunk.length;
                    const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'eBay coupon update failed';
                    $('#' + prefix + '-status').text(msg);
                    next();
                }
            });
        }
        next();
    }
    function persistSetting() {
        return $.ajax({
            url: url,
            method: 'POST',
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: JSON.stringify({ enabled: !!state.enabled, slabs: state.slabs, items: [], scope: state.scope, selected_skus: state.selected }),
        });
    }
    function autoSync() {
        if (skipOffSync && !state.enabled) return;
        sync();
    }
    function applyFromModal() {
        if (!state.ready) return;
        state.slabs = readSlabs();
        state.enabled = $('#' + prefix + '-switch').is(':checked');
        paintChrome();
        if (window.table && typeof window.table.redraw === 'function') window.table.redraw(true);
        const save = function() { persistSetting().always(function() { sync(); }); };
        if (state.saving) {
            // Stop the running push after its current chunk, so its old On/Off value cannot overwrite this change.
            state.abort = true;
            state.afterSave = save;
            $('#' + prefix + '-status').text('Applying change…');
        } else {
            save();
        }
    }
    function scheduleApply() {
        clearTimeout(applyTimer);
        applyTimer = setTimeout(applyFromModal, 400);
    }
    // ---- Run the coupon on all SKUs, or only on the chosen ones ----
    const $scopeBox = $('#' + prefix + '-scope');
    const hasScopeUi = $scopeBox.length > 0;
    function setApplied(scope, skus) {
        const list = Array.isArray(skus) ? skus.map(function(x) { return String(x || '').trim(); }).filter(Boolean) : [];
        state.selected = list;
        state.selSet = {};
        list.forEach(function(x) { state.selSet[x.toUpperCase()] = true; });
        state.scope = (scope === 'selected' && list.length) ? 'selected' : 'all';
    }
    function draftCount() { return Object.keys(state.draft).length; }
    function draftMode() {
        return $('input[name="' + prefix + '-scope-mode"]:checked').val() === 'selected' ? 'selected' : 'all';
    }
    function resetDraft() {
        if (!hasScopeUi) return;
        state.draft = {};
        state.selected.forEach(function(x) { state.draft[x.toUpperCase()] = x; });
        $('input[name="' + prefix + '-scope-mode"][value="' + state.scope + '"]').prop('checked', true);
        $('#' + prefix + '-sku-search').val('');
        $('#' + prefix + '-sku-paste').val('');
        paintScope();
    }
    function allSkus() {
        const seen = {};
        const out = [];
        rows().forEach(function(d) {
            if (!d || isParent(d)) return;
            const sku = rowSku(d);
            const key = sku.toUpperCase();
            if (!sku || seen[key]) return;
            seen[key] = true;
            out.push(sku);
        });
        out.sort(function(a, b) { return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }); });
        return out;
    }
    function matchingSkus() {
        const q = String($('#' + prefix + '-sku-search').val() || '').trim().toUpperCase();
        const all = allSkus();
        return q ? all.filter(function(x) { return x.toUpperCase().indexOf(q) !== -1; }) : all;
    }
    function escHtml(v) {
        return String(v).replace(/[&<>"']/g, function(c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }
    function paintScopeCount() {
        const mode = draftMode();
        const sameList = draftCount() === state.selected.length
            && state.selected.every(function(x) { return !!state.draft[x.toUpperCase()]; });
        const dirty = mode !== state.scope || (mode === 'selected' && !sameList);
        const label = mode === 'selected' ? (draftCount() + ' selected' + (dirty ? ' · not applied yet' : '')) : (dirty ? 'not applied yet' : 'every SKU');
        $('#' + prefix + '-scope-count').text(label).attr('title', label).toggleClass('dirty', dirty);
    }
    function paintSkuList() {
        const MAX = 200;
        const list = matchingSkus();
        let html = list.slice(0, MAX).map(function(sku) {
            return '<label title="' + escHtml(sku) + '"><input type="checkbox" class="el30cpn-sku" data-sku="' + escHtml(sku) + '"'
                + (state.draft[sku.toUpperCase()] ? ' checked' : '') + '> ' + escHtml(sku) + '</label>';
        }).join('');
        if (!list.length) html = '<div class="el30cpn-sku-more">' + (rows().length ? 'No SKU matches.' : 'The grid has not loaded yet.') + '</div>';
        else if (list.length > MAX) html += '<div class="el30cpn-sku-more">Showing ' + MAX + ' of ' + list.length + ' matching SKUs. Narrow the search, or use “Select all matching”.</div>';
        $('#' + prefix + '-sku-list').html(html);
    }
    function paintScope() {
        if (!hasScopeUi) return;
        const selected = draftMode() === 'selected';
        $('#' + prefix + '-scope-body').toggle(selected);
        if (selected) paintSkuList();
        paintScopeCount();
    }
    // Short-lived messages of the SKU picker (validation, "Added N SKUs"). They are removed on cancel, close and reopen,
    // and only while they are still on screen: push progress / results written to the same line are never touched.
    let tempStatusMsg = null;
    let tempStatusPrev = '';
    function setTempStatus(msg) {
        const $st = $('#' + prefix + '-status');
        if (tempStatusMsg === null || $st.text() !== tempStatusMsg) tempStatusPrev = $st.text();
        tempStatusMsg = msg;
        $st.text(msg);
    }
    function clearTempStatus() {
        if (tempStatusMsg === null) return;
        const $st = $('#' + prefix + '-status');
        if ($st.text() === tempStatusMsg) $st.text(tempStatusPrev);
        tempStatusMsg = null;
        tempStatusPrev = '';
    }
    function applyScope() {
        if (!hasScopeUi || !state.ready) return;
        const mode = draftMode();
        const skus = Object.keys(state.draft).map(function(k) { return state.draft[k]; });
        if (mode === 'selected') {
            if (!skus.length) { setTempStatus('Select at least one SKU first.'); return; }
            if (!window.confirm('Run the coupon only on ' + skus.length + ' selected SKU' + (skus.length === 1 ? '' : 's') + '?\n\n'
                + 'Every other SKU gets no coupon, and a coupon it already has is removed from eBay.')) { clearTempStatus(); return; }
        }
        clearTempStatus();
        setApplied(mode, skus);
        paintScope();
        applyFromModal();
    }
    if (hasScopeUi) {
        $scopeBox.on('change', 'input[name="' + prefix + '-scope-mode"]', paintScope);
        let searchTimer = null;
        $('#' + prefix + '-sku-search').on('input', function() { clearTimeout(searchTimer); searchTimer = setTimeout(paintSkuList, 200); });
        $('#' + prefix + '-sku-list').on('change', '.el30cpn-sku', function() {
            const sku = String($(this).attr('data-sku') || '');
            if (this.checked) state.draft[sku.toUpperCase()] = sku; else delete state.draft[sku.toUpperCase()];
            paintScopeCount();
        });
        $('#' + prefix + '-sku-all').on('click', function() {
            matchingSkus().forEach(function(x) { state.draft[x.toUpperCase()] = x; });
            paintSkuList();
            paintScopeCount();
        });
        $('#' + prefix + '-sku-none').on('click', function() {
            state.draft = {};
            paintSkuList();
            paintScopeCount();
        });
        $('#' + prefix + '-sku-addpaste').on('click', function() {
            const typed = String($('#' + prefix + '-sku-paste').val() || '').split(/[\r\n,;\t]+/).map(function(x) { return x.trim(); }).filter(Boolean);
            const known = {};
            allSkus().forEach(function(x) { known[x.toUpperCase()] = x; });
            const haveGrid = Object.keys(known).length > 0;
            let added = 0, unknown = 0;
            typed.forEach(function(x) {
                const key = x.toUpperCase();
                if (haveGrid && !known[key]) { unknown++; return; }
                if (!state.draft[key]) added++;
                state.draft[key] = known[key] || x;
            });
            $('#' + prefix + '-sku-paste').val('');
            setTempStatus('Added ' + added + ' SKU' + (added === 1 ? '' : 's') + (unknown ? ' (' + unknown + ' not found in this grid, skipped)' : '') + '. Click Apply to use the selection.');
            paintSkuList();
            paintScopeCount();
        });
        $('#' + prefix + '-scope-apply').on('click', applyScope);
    }
    function load() {
        if (state.ready) { autoSync(); paintChrome(); return; }
        if (state.loading) return;
        state.loading = true;
        $.get(url, function(res) {
            state.loading = false;
            state.enabled = !!(res && (res.enabled === true || res.enabled === 1 || res.enabled === '1'));
            state.automation = !!(res && (res.automation === true || res.automation === 1 || res.automation === '1'));
            if (res && Array.isArray(res.slabs) && res.slabs.length) state.slabs = res.slabs;
            setApplied(res && res.scope, res && res.selected_skus);
            state.ready = true;
            loadHist();
            paintSlabs();
            if (window.table && typeof window.table.redraw === 'function') window.table.redraw(true);
            autoSync();
            if (typeof state.afterLoad === 'function') {
                const open = state.afterLoad;
                state.afterLoad = null;
                open();
            }
        }).fail(function() {
            state.loading = false;
            $('#' + prefix + '-status').text('Could not load the coupon setting.');
            if (typeof state.afterLoad === 'function') {
                const open = state.afterLoad;
                state.afterLoad = null;
                open();
            }
        });
    }
    function openModal() {
        clearTempStatus();
        resetDraft();
        histOpenIdx = null;
        $('#' + prefix + '-hist').removeClass('show');
        loadHist();
        loadAuto();
        paintSlabs();
        const modalEl = document.getElementById(prefix + '-modal');
        if (modalEl && window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    $('#' + prefix + '-btn').on('click', function() {
        if (state.ready) { openModal(); return; }
        state.afterLoad = openModal;
        load();
    });
    $('#' + prefix + '-switch').on('change', scheduleApply);
    $('#' + prefix + '-add').on('click', function() {
        state.slabs = readSlabs();
        const last = state.slabs[state.slabs.length - 1] || { max: 0, pct: 0 };
        const min = Number(last.max) || 0;
        state.slabs.push({ min: min, max: Math.round((min + 10) * 100) / 100, pct: 0 });
        paintSlabs();
        scheduleApply();
    });
    $('#' + prefix + '-modal').on('change', '.ebay-dil-min, .ebay-dil-max, .ebay-dil-pct', function() {
        if ($(this).hasClass('ebay-dil-pct')) $(this).val(couponPct($(this).val()));
        scheduleApply();
    });
    $('#' + prefix + '-modal').on('click', '.ebay-dil-del', function() {
        state.slabs = readSlabs();
        if (state.slabs.length <= 1) return;
        state.slabs.splice(Number($(this).attr('data-i')) || 0, 1);
        paintSlabs();
        scheduleApply();
    });
    $('#' + prefix + '-modal').on('click', '.el30-slab-dot', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const i = Number($(this).attr('data-i'));
        histOpenIdx = (histOpenIdx === i && $('#' + prefix + '-hist').hasClass('show')) ? null : i;
        drawHist();
        if (histOpenIdx !== null) {
            const el = document.getElementById(prefix + '-hist');
            if (el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    });
    $('#' + prefix + '-hist').on('change', '.el30cpn-hist-range', drawHist);
    $('#' + prefix + '-hist').on('click', '.el30cpn-x', function() { histOpenIdx = null; drawHist(); });
    $('#' + prefix + '-modal').on('hidden.bs.modal', function() {
        clearTempStatus();
        histOpenIdx = null;
        $('#' + prefix + '-hist').removeClass('show');
        scheduleHistReport();
    });
    // ---- Coupon Automation switch (per account, default Off). Changes only this switch: nothing is sent to eBay. ----
    function paintAuto(res) {
        const on = !!(res && res.enabled);
        state.automation = on;
        $('#' + prefix + '-auto-switch').prop('checked', on);
        $('#' + prefix + '-auto-state').text(on ? 'ON · server runs every 10 min' : 'OFF').toggleClass('on', on);
        let last = '';
        const lr = res && res.last_run;
        if (on && !res.coupon_switch) {
            last = 'Waiting: the coupon switch above is Off';
        } else if (lr && lr.finished_at) {
            last = 'Last run ' + new Date(lr.finished_at).toLocaleString() + ': ' + (lr.status || '?')
                + (lr.status === 'skipped' ? ' (' + (lr.skipped_reason || '') + ')' : ' · enrolled ' + (lr.enrolled || 0) + ' · removed ' + (lr.removed || 0) + ' · failed ' + (lr.failed || 0))
                + (lr.stale_metrics ? ' · sales data not fresh, nothing added' : '');
        } else if (on) {
            last = 'No run yet';
        }
        $('#' + prefix + '-auto-last').text(last);
    }
    function loadAuto() {
        $.get(autoUrl).done(paintAuto).fail(function() { $('#' + prefix + '-auto-state').text('unavailable'); });
    }
    $('#' + prefix + '-auto-switch').on('change', function() {
        const want = $(this).is(':checked');
        const msg = want
            ? 'Turn Coupon Automation ON for ' + channelLabel + '?\n\nEvery 10 minutes the server will enrol SKUs with EL30 = 0 and remove SKUs with EL30 of 1 or more from the 0-sold coupon, with this page closed. It does not use Push on Reload and starts no price push.'
            : 'Turn Coupon Automation OFF for ' + channelLabel + '? Coupons already on eBay stay as they are.';
        if (!window.confirm(msg)) { $(this).prop('checked', !want); return; }
        $.ajax({
            url: autoUrl,
            method: 'POST',
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: JSON.stringify({ enabled: want })
        }).done(paintAuto).fail(function() {
            $('#' + prefix + '-auto-switch').prop('checked', !want);
            $('#' + prefix + '-auto-state').text('could not save');
        });
    });

    // ---- Running coupons: SKUs that have a 0-sold coupon RUNNING on eBay 1 / 2 / 3 (read-only) ----
    const runChannels = ['ebay1', 'ebay2', 'ebay3'];
    const runLabels = { ebay1: 'eBay 1', ebay2: 'eBay 2', ebay3: 'eBay 3' };
    const run = { tab: @json($ebayZeroSoldChannel), data: {}, loading: {}, opened: false };
    if (runChannels.indexOf(run.tab) < 0) run.tab = 'ebay1';
    function runSkuCount(res) {
        const seen = {};
        let listingsNoSku = 0;
        ((res && res.campaigns) || []).forEach(function(c) {
            (c.items || []).forEach(function(it) {
                if (it.skus && it.skus.length) it.skus.forEach(function(s) { seen[s] = true; });
                else listingsNoSku++;
            });
        });
        return Object.keys(seen).length + listingsNoSku;
    }
    function runDate(v) {
        if (!v) return '';
        const d = new Date(v);
        return isNaN(d.getTime()) ? '' : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }
    function paintRun() {
        const pre = '#' + prefix + '-run';
        let total = 0, known = 0;
        runChannels.forEach(function(ch) {
            const res = run.data[ch];
            let n = '…';
            if (run.loading[ch] && !res) n = '…';
            else if (res && res.ok === false) n = '!';
            else if (res) { const c = runSkuCount(res); n = String(c); total += c; known++; }
            $(pre + '-tabs .el30cpn-run-tab[data-ch="' + ch + '"]').toggleClass('active', ch === run.tab).find('.n').text(n);
        });
        if (known === runChannels.length) {
            $(pre + '-sum').text(total + ' SKU' + (total === 1 ? '' : 's') + ' with a coupon running now · eBay 1 · 2 · 3');
        }
        const res = run.data[run.tab];
        const $list = $(pre + '-list');
        const $stamp = $(pre + '-stamp');
        if (!res) {
            $stamp.text('');
            $list.html('<div class="el30cpn-run-msg">Loading ' + escHtml(runLabels[run.tab]) + ' from eBay…</div>');
            return;
        }
        $stamp.text(run.loading[run.tab] ? 'Refreshing…' : (res.generated_at ? 'Updated ' + new Date(res.generated_at).toLocaleTimeString() : ''));
        if (res.ok === false) {
            $list.html('<div class="el30cpn-run-msg err">' + escHtml(res.message || 'Could not read eBay.') + ' Nothing was changed.</div>');
            return;
        }
        const q = String($(pre + '-search').val() || '').trim().toLowerCase();
        const camps = res.campaigns || [];
        if (!camps.length) {
            $list.html('<div class="el30cpn-run-msg">No 0-sold coupon is running on ' + escHtml(runLabels[run.tab]) + ' right now.</div>');
            return;
        }
        let html = '';
        let shown = 0;
        camps.forEach(function(c) {
            const items = (c.items || []).filter(function(it) {
                if (!q) return true;
                return String(it.item_id).toLowerCase().indexOf(q) >= 0 || (it.skus || []).some(function(s) { return s.toLowerCase().indexOf(q) >= 0; });
            });
            if (q && !items.length) return;
            const end = runDate(c.end);
            html += '<div class="el30cpn-run-camp"><span class="code">' + escHtml(c.code || '') + '</span>'
                + (c.pct != null ? '<span class="pct">' + escHtml(String(c.pct)) + '% off</span>' : '')
                + '<span class="meta">' + escHtml(String(c.skus)) + ' SKUs · ' + escHtml(String(c.listings)) + ' listings'
                + (end ? ' · ends ' + escHtml(end) : '') + (c.name ? ' · ' + escHtml(c.name) : '') + '</span></div>';
            html += '<div class="el30cpn-run-list">';
            items.forEach(function(it) {
                shown++;
                const skus = (it.skus && it.skus.length)
                    ? it.skus.map(function(s) { return '<span class="el30cpn-run-sku">' + escHtml(s) + '</span>'; }).join('')
                    : '<span class="el30cpn-run-sku none">SKU not found · item ' + escHtml(it.item_id) + '</span>';
                html += '<div class="el30cpn-run-row"><div class="el30cpn-run-skus">' + skus + '</div>'
                    + '<a class="el30cpn-run-link" href="' + escHtml(it.url) + '" target="_blank" rel="noopener noreferrer" title="Open listing ' + escHtml(it.item_id) + ' on eBay">'
                    + escHtml(it.item_id) + ' <i class="fas fa-external-link-alt"></i></a></div>';
            });
            html += '</div>';
        });
        if (q && !shown) html = '<div class="el30cpn-run-msg">No running-coupon SKU matches “' + escHtml(q) + '”.</div>';
        if (res.warnings && res.warnings.length) {
            html += '<div class="el30cpn-run-msg err">Some campaigns could not be read, so this list may be incomplete: ' + escHtml(res.warnings.join(' ')) + '</div>';
        }
        $list.html(html);
    }
    function runLoad(ch, refresh) {
        run.loading[ch] = true;
        paintRun();
        $.get(runningUrl, { channel: ch, refresh: refresh ? 1 : 0 }).done(function(res) {
            run.data[ch] = res || { ok: false, message: 'Empty answer.', campaigns: [] };
        }).fail(function(xhr) {
            run.data[ch] = { ok: false, message: (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the running coupons.', campaigns: [] };
        }).always(function() {
            run.loading[ch] = false;
            paintRun();
        });
    }
    function runLoadAll(refresh) {
        runChannels.forEach(function(ch) { runLoad(ch, refresh); });
    }
    function runToggle() {
        const $box = $('#' + prefix + '-run');
        const open = !$box.hasClass('open');
        $box.toggleClass('open', open);
        $('#' + prefix + '-run-toggle').attr('aria-expanded', open ? 'true' : 'false');
        $('#' + prefix + '-run-body').toggle(open);
        if (open && !run.opened) {
            run.opened = true;
            paintRun();
            runLoadAll(false);
        }
    }
    $('#' + prefix + '-run-toggle').on('click', runToggle).on('keydown', function(e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); runToggle(); }
    });
    $('#' + prefix + '-run-tabs').on('click', '.el30cpn-run-tab', function() {
        run.tab = String($(this).attr('data-ch'));
        paintRun();
    });
    $('#' + prefix + '-run-search').on('input', paintRun);
    $('#' + prefix + '-run-refresh').on('click', function() { runLoadAll(true); });
    function bind() {
        const table = window.table;
        if (!table || typeof table.on !== 'function') {
            setTimeout(bind, 400);
            return;
        }
        if (table._ebayZeroSoldBound) return;
        table._ebayZeroSoldBound = true;
        table.on('dataLoaded', function() {
            famCache = null;
            load();
            paintChrome();
        });
        try {
            if (typeof table.getDataCount === 'function' && table.getDataCount() > 0) load();
        } catch (e) {}
    }
    bind();
})();
@endif
