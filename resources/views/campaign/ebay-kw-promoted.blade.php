@extends('layouts.vertical', ['title' => $pageTitle, 'mode' => '', 'demo' => ''])

@section('content')
<div class="container-fluid px-0 py-2">
    <div id="ekp-panels">
        <div class="ekp-panel">
            <div class="ekp-panel-title">Yesterday</div>
            <div class="ekp-panel-row">
                <span class="ekp-pbadge" id="ekp-y-sales" style="background:#17a2b8"><span class="ekp-pdot none"></span>Sales: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-y-sold" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Sold: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-y-ads" style="background:#d63384"><span class="ekp-pdot none"></span>Ads%: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-y-clicks" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Clicks: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-y-cvr" style="background:#6f42c1"><span class="ekp-pdot none"></span>CVR: <span class="ekp-pval">—</span></span>
            </div>
        </div>
        <div class="ekp-panel ekp-panel--wide">
            <div class="ekp-panel-title">L7</div>
            <div class="ekp-panel-row">
                <span class="ekp-pbadge" id="ekp-l7-sales" style="background:#198754"><span class="ekp-pdot none"></span>Sales: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-l7-sold" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Sold: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-l7-spend" style="background:#6c757d"><span class="ekp-pdot none"></span>Spend: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-l7-ads" style="background:#d63384"><span class="ekp-pdot none"></span>Ads%: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-l7-clicks" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Clicks: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-l7-cvr" style="background:#0d6efd"><span class="ekp-pdot none"></span>CVR: <span class="ekp-pval">—</span></span>
            </div>
        </div>
        <div class="ekp-panel ekp-panel--wide">
            <div class="ekp-panel-title">L30</div>
            <div class="ekp-panel-row">
                <span class="ekp-pbadge" id="ekp-l30-sales" style="background:#198754"><span class="ekp-pdot none"></span>Sales: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-l30-sold" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Sold: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-l30-spend" style="background:#6c757d"><span class="ekp-pdot none"></span>Spend: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-l30-ads" style="background:#d63384"><span class="ekp-pdot none"></span>Ads%: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-l30-clicks" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Clicks: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-l30-cvr" style="background:#0d6efd"><span class="ekp-pdot none"></span>CVR: <span class="ekp-pval">—</span></span>
            </div>
        </div>
        <div class="ekp-panel">
            <div class="ekp-panel-title">Projected</div>
            <div class="ekp-panel-row">
                <span class="ekp-pbadge" id="ekp-p-sales" style="background:#0d6efd"><span class="ekp-pdot none"></span>Sales: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge ekp-dark" id="ekp-p-sold" style="background:#0dcaf0"><span class="ekp-pdot none"></span>Sold: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-p-ads" style="background:#d63384"><span class="ekp-pdot none"></span>Ads%: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-p-clicks" style="background:#0d6efd"><span class="ekp-pdot none"></span>Clicks: <span class="ekp-pval">—</span></span>
                <span class="ekp-pbadge" id="ekp-p-cvr" style="background:#6f42c1"><span class="ekp-pdot none"></span>CVR: <span class="ekp-pval">—</span></span>
            </div>
        </div>
    </div>
    <div id="ekp-badges">
        <span class="ekp-stat ekp-stat--active" title="Running campaigns">ACTIVE: <span id="ekp-b-active">0</span><span class="ekp-bdot none" id="ekp-d-active"></span></span>
        <span class="ekp-stat ekp-stat--spend" title="L30 ad spend">SPEND: <span id="ekp-b-spend">$0</span><span class="ekp-bdot none" id="ekp-d-spend"></span></span>
        <span class="ekp-stat ekp-stat--clicks" title="L30 clicks">CLICKS: <span id="ekp-b-clicks">0</span><span class="ekp-bdot none" id="ekp-d-clicks"></span></span>
        <span class="ekp-stat ekp-stat--sold" title="L30 attributed sales">SOLD: <span id="ekp-b-sold">0</span><span class="ekp-bdot none" id="ekp-d-sold"></span></span>
        <span class="ekp-stat ekp-stat--sales" title="L30 ad sales">AD SALES: <span id="ekp-b-sales">$0</span><span class="ekp-bdot none" id="ekp-d-sales"></span></span>
        <span class="ekp-stat ekp-stat--cvr" title="L30 sold ÷ clicks">CVR: <span id="ekp-b-cvr">0%</span><span class="ekp-bdot none" id="ekp-d-cvr"></span></span>
        <span class="ekp-stat ekp-stat--acos" title="L30 spend ÷ ad sales">ACOS: <span id="ekp-b-acos">0%</span><span class="ekp-bdot none" id="ekp-d-acos"></span></span>
    </div>
    <div id="ekp-toolbar">
        <div class="ekp-row" data-tcb-toolbar>
            <span class="badge bg-success" id="ekp-count">Loading…</span>
            <button type="button" class="btn btn-sm btn-primary" id="ekp-fetch" title="Pull Priority results from eBay">
                <i class="fas fa-cloud-download-alt"></i> Fetch results
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="ekp-reload" title="Reload campaigns">
                <i class="fas fa-sync-alt"></i>
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="CSV" onclick="table.download('csv', @json($csvName))">
                <i class="fas fa-download"></i>
            </button>
            @if (! empty($utilAfterBgt))
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#amazonAdsBgtRulesModal" title="BGT Rules">BGT Rules</button>
            <button type="button" class="btn btn-sm btn-outline-primary" id="ekp-bgt-cap-btn" data-bs-toggle="modal" data-bs-target="#ekpBgtCapModal" title="BGT CAP rules">BGT CAP <span class="badge bg-secondary ms-1" id="ekp-bgt-cap-state">OFF</span></button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ekpSbidModal" title="SBID rule">SBID Rule</button>
            @else
            <button type="button" class="btn btn-sm btn-outline-warning text-dark" data-bs-toggle="modal" data-bs-target="#ekpSbgtModal" title="Same SBGT rule as Amazon Ads">SBGT</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ekpSbidModal" title="Same SBID rule as Amazon Ads">SBID</button>
            @endif
        </div>
        <input type="text" id="ekp-search" class="form-control form-control-sm" placeholder="Search campaign…">
    </div>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div id="ebay-kw-promoted-table"></div>
        </div>
    </div>
</div>
<div class="modal fade" id="ekpSbgtModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0">SBGT rule</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Same BGT Vs ACOS bands as Amazon Ads. SBGT on this page is that band plus the Amazon Bgt CVR and Bgt Dil amounts, then floored.</p>
                <div id="ekp-sbgt-bands"></div>
                <p class="small text-danger mb-0" id="ekp-sbgt-err"></p>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-primary" id="ekp-sbgt-save">Save</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="ekpSbidModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0">SBID Rule</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Same rule as Amazon Ads. Both UB7 and UB1 below the first threshold use the low box. Both below Low % but not that low use the middle box. Both above High % use L1 CPC times the high multiplier. Anything else is blank.</p>
                <div class="row g-2" id="ekp-sbid-fields"></div>
                <p class="small text-danger mb-0" id="ekp-sbid-err"></p>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-primary" id="ekp-sbid-save">Save</button>
            </div>
        </div>
    </div>
</div>
@include('amazon_ads.partials.bgt-rules-modal', ['amzBgtAutoPush' => false])
<div class="modal fade" id="ekpBgtCapModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0">BGT CAP rules</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <p class="small text-muted mb-0">Same BGT CAP rule as Amazon Ads. A cap of $0 pauses. Saving here updates Amazon Ads too.</p>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="ekpBgtCapEnabled" style="width:2.6em;height:1.3em;cursor:pointer;" aria-label="BGT CAP rule on or off">
                        <label class="form-check-label small fw-semibold" for="ekpBgtCapEnabled"><span class="badge bg-secondary" id="ekpBgtCapEnabledLbl">OFF</span></label>
                    </div>
                </div>
                <table class="table table-sm align-middle mb-2">
                    <thead><tr class="small text-muted"><th>Slab</th><th>Yellow cap $</th><th>Red cap $</th></tr></thead>
                    <tbody>
                        @foreach (['kw' => 'KW', 'pt' => 'PT', 'hl' => 'HL'] as $capKey => $capLabel)
                        <tr>
                            <td class="fw-semibold small">{{ $capLabel }}</td>
                            <td><input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" data-cap="{{ $capKey }}" data-colour="yellow" style="max-width:100px"></td>
                            <td><input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" data-cap="{{ $capKey }}" data-colour="red" style="max-width:100px"></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="border rounded p-2 mb-2">
                    <div class="small fw-semibold mb-1">Inv Dil%</div>
                    <div class="d-flex gap-2 align-items-center">
                        <span class="small">Above</span>
                        <input type="number" min="0" step="any" class="form-control form-control-sm" id="ekpCapDilAbove" style="max-width:90px">
                        <span class="small">cap $</span>
                        <input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" id="ekpCapDilCap" style="max-width:90px">
                    </div>
                </div>
                <div class="border rounded p-2 mb-2">
                    <div class="small fw-semibold mb-1">Reviews</div>
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                        <span class="small">Below</span>
                        <input type="number" min="0" max="5" step="any" class="form-control form-control-sm" id="ekpCapRevLowBelow" style="max-width:80px">
                        <span class="small">cap $</span>
                        <input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" id="ekpCapRevLowCap" style="max-width:80px">
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="small">From</span>
                        <input type="number" min="0" max="5" step="any" class="form-control form-control-sm" id="ekpCapRevMidFrom" style="max-width:80px">
                        <span class="small">to</span>
                        <input type="number" min="0" max="5" step="any" class="form-control form-control-sm" id="ekpCapRevMidTo" style="max-width:80px">
                        <span class="small">cap $</span>
                        <input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" id="ekpCapRevMidCap" style="max-width:80px">
                    </div>
                </div>
                <div class="border rounded p-2">
                    <div class="small fw-semibold mb-1">Price</div>
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                        <span class="small">Up to $</span>
                        <input type="number" min="0" step="any" class="form-control form-control-sm" id="ekpCapPriceLowUpto" style="max-width:80px">
                        <span class="small">cap $</span>
                        <input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" id="ekpCapPriceLowCap" style="max-width:80px">
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                        <span class="small">Up to $</span>
                        <input type="number" min="0" step="any" class="form-control form-control-sm" id="ekpCapPriceMidUpto" style="max-width:80px">
                        <span class="small">cap $</span>
                        <input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" id="ekpCapPriceMidCap" style="max-width:80px">
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="small">Above that, cap $</span>
                        <input type="number" min="0" max="9999" step="1" class="form-control form-control-sm" id="ekpCapPriceHighCap" style="max-width:80px">
                    </div>
                </div>
                <p class="small text-danger mb-0 mt-2" id="ekp-bgt-cap-err"></p>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-primary" id="ekp-bgt-cap-save">Save</button>
            </div>
        </div>
    </div>
</div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('css')
<link rel="stylesheet" href="https://unpkg.com/tabulator-tables@6.2.1/dist/css/tabulator_bootstrap5.min.css">
<style>
    #ekp-panels {
        display: grid;
        grid-template-columns: 1fr 1.45fr 1.45fr 1fr;
        gap: .5rem;
        zoom: .7;
        margin-bottom: .35rem;
    }
    @media (max-width: 1200px) { #ekp-panels { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    #ekp-panels .ekp-panel {
        min-width: 0;
        border-radius: 12px;
        padding: .55rem .6rem .65rem;
        background: #fef9c3;
        border: 1px solid #facc15;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .06);
    }
    #ekp-panels .ekp-panel-title {
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
        line-height: 1;
        margin: 0 0 .35rem;
        color: #854d0e;
    }
    #ekp-panels .ekp-panel-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .3rem; }
    #ekp-panels .ekp-panel--wide .ekp-panel-row { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    #ekp-panels .ekp-pbadge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 0;
        min-height: 31px;
        padding: .1rem .25rem;
        border-radius: .375rem;
        font-size: .92rem;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
        color: #fff;
    }
    #ekp-panels .ekp-pbadge.ekp-dark { color: #111; }
    #ekp-panels .ekp-pbadge.ekp-up { background: #198754 !important; color: #fff; }
    #ekp-panels .ekp-pbadge.ekp-down { background: #dc3545 !important; color: #fff; }
    #ekp-panels .ekp-vs { font-size: .7rem; margin-left: .2rem; }
    #ekp-panels .ekp-pdot {
        display: inline-block; width: 7px; height: 7px; border-radius: 50%;
        margin-right: .22rem; flex-shrink: 0; background: #9ca3af;
        box-shadow: 0 0 0 1px rgba(255,255,255,.9);
    }
    #ekp-panels .ekp-pdot.up { background: #22c55e; }
    #ekp-panels .ekp-pdot.down { background: #ef4444; }
    #ekp-panels .ekp-pdot.flat { background: #facc15; }
    #ekp-badges { display: flex; flex-wrap: nowrap; gap: .3rem; overflow-x: auto; margin-bottom: .35rem; }
    .ekp-stat {
        display: inline-flex; align-items: center; flex-shrink: 0;
        color: #fff; font-size: 11.5px; font-weight: 700;
        padding: 4px 8px; border-radius: 6px; white-space: nowrap; line-height: 1.2;
    }
    .ekp-stat--active { background: #059669; }
    .ekp-stat--spend { background: #ef4444; }
    .ekp-stat--clicks { background: #4c7ed8; }
    .ekp-stat--sold { background: #f59e0b; }
    .ekp-stat--sales { background: #16a34a; }
    .ekp-stat--cvr { background: #db2777; }
    .ekp-stat--acos { background: #ea580c; }
    .ekp-bdot {
        display: inline-block; width: 9px; height: 9px; margin-left: 5px;
        border-radius: 50%; background: #9ca3af; border: 2px solid #fff;
        box-shadow: 0 0 0 1px rgba(15,23,42,.35);
    }
    .ekp-bdot.up { background: #22c55e; }
    .ekp-bdot.down { background: #ef4444; }
    .ekp-bdot.flat { background: #facc15; }
    #ekp-toolbar { display: flex; flex-wrap: nowrap; align-items: center; gap: .35rem; margin-bottom: .35rem; }
    #ekp-toolbar .ekp-row { display: flex; flex-wrap: nowrap; align-items: center; gap: .35rem; flex: 0 0 auto; }
    #ekp-toolbar .btn { height: 31px; display: inline-flex; align-items: center; gap: .25rem; }
    #ekp-toolbar #ekp-search { flex: 1 1 auto; min-width: 140px; height: 31px; font-size: 12px; }
    #ekp-count { font-size: 12px; }
    #ebay-kw-promoted-table .tabulator-col-title { font-size: 11px; }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col[tabulator-field^="bgt_util_"] .tabulator-col-title {
        white-space: normal;
        overflow: visible;
        text-overflow: unset;
    }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l30,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l30 > .tabulator-col-content,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.ekp-h-l30 .tabulator-col-group-cols > .tabulator-col { background: #dbeafe !important; color: #1d4ed8; }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l7,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l7 > .tabulator-col-content,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.ekp-h-l7 .tabulator-col-group-cols > .tabulator-col { background: #dcfce7 !important; color: #15803d; }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l2,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l2 > .tabulator-col-content,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.ekp-h-l2 .tabulator-col-group-cols > .tabulator-col { background: #ede9fe !important; color: #6d28d9; }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l1,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group.ekp-h-l1 > .tabulator-col-content,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.ekp-h-l1 .tabulator-col-group-cols > .tabulator-col { background: #ffedd5 !important; color: #c2410c; }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group > .tabulator-col-content {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        box-sizing: border-box;
    }
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group > .tabulator-col-content .tabulator-col-title-holder,
    #ebay-kw-promoted-table .tabulator-header .tabulator-col.tabulator-col-group > .tabulator-col-content .tabulator-col-title {
        width: 100%;
        text-align: center !important;
    }
</style>
@endsection

@section('script-after-vite')
<script src="https://unpkg.com/tabulator-tables@6.2.1/dist/js/tabulator.min.js"></script>
<script>
const money = (cell) => '$' + Number(cell.getValue() || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (cell) => Number(cell.getValue() || 0).toLocaleString();
const pct = (cell) => Number(cell.getValue() || 0).toFixed(1) + '%';
const EKP_ACOS_BANDS = @json($acosBands ?? []);
function acosTierColor(v) {
    const a = Math.round(Number(v) || 0);
    let hit = null;
    let highest = null;
    let lowest = null;
    EKP_ACOS_BANDS.forEach(function (b) {
        let from = parseFloat(b.acos_from);
        let to = parseFloat(b.acos_to);
        if (!isFinite(from)) from = 0;
        if (!isFinite(to)) to = 9999;
        if (a >= from && a <= to) hit = b;
        if (!highest || from > parseFloat(highest.acos_from)) highest = b;
        if (!lowest || from < parseFloat(lowest.acos_from)) lowest = b;
    });
    if (!hit && highest && a >= parseFloat(highest.acos_from || 0)) hit = highest;
    if (!hit) hit = lowest;
    return (hit && hit.color) ? hit.color : '#6b7280';
}
const acosFmt = (cell) => {
    const r = Math.round(Number(cell.getValue() || 0));
    return '<span style="color:' + acosTierColor(r) + ';font-weight:600;">' + r + '%</span>';
};
const dec = (cell) => Number(cell.getValue() || 0).toFixed(2);
function cvrColor(v) {
    if (v <= 4) return '#a00211';
    if (v <= 7) return '#ffc107';
    if (v <= 13) return '#28a745';
    return '#e83e8c';
}
const cvrFmt = (cell) => {
    const v = Number(cell.getValue() || 0);
    return '<span style="color:' + cvrColor(v) + ';font-weight:600;">' + v.toFixed(1) + '%</span>';
};
const invFmt = (cell) => String(Math.round(Number(cell.getValue() || 0)));
const dilFmt = (cell) => {
    const dil = Number(cell.getValue() || 0);
    if (!(dil > 0)) return '<span style="color:#6c757d;">0%</span>';
    const color = dil < 25 ? '#a00211' : (dil < 50 ? '#28a745' : '#e83e8c');
    return '<span style="color:' + color + ';font-weight:600;" title="OV L30 ÷ Shopify INV">' + Math.round(dil) + '%</span>';
};
function bgtUtil(row, prefix, times) {
    const bgt = Number(row.daily_budget || 0);
    const spend = Number((row[prefix] && row[prefix].spend) || 0);
    if (!(bgt > 0)) return 0;
    return (spend / bgt) * times * 100;
}
function bgtUtilFmt(prefix, times) {
    return (cell) => {
        const v = bgtUtil(cell.getRow().getData(), prefix, times);
        const color = v < 66 ? '#a00211' : (v <= 99 ? '#28a745' : '#e83e8c');
        return '<span style="color:' + color + ';font-weight:600;">' + v.toFixed(1) + '%</span>';
    };
}
function bgtUtilSort(prefix, times) {
    return (a, b, aRow, bRow) => bgtUtil(aRow.getData(), prefix, times) - bgtUtil(bRow.getData(), prefix, times);
}
const sbgtFmt = (cell) => {
    const v = cell.getValue();
    if (v === null || v === undefined || v === '') return '—';
    return '$' + Math.round(Number(v));
};
const sbidFmt = (cell) => {
    const v = cell.getValue();
    if (v === null || v === undefined || v === '') return '—';
    const n = Number(v);
    if (!isFinite(n)) return '—';
    return '$' + n.toFixed(2);
};

function metricCols(prefix) {
    return [
        { title: 'Impr', field: prefix + '.impressions', formatter: num, sorter: 'number', width: 90 },
        { title: 'Clicks', field: prefix + '.clicks', formatter: num, sorter: 'number', width: 90 },
        { title: 'Sold', field: prefix + '.sold', formatter: num, sorter: 'number', width: 80 },
        { title: 'Sales', field: prefix + '.sales', formatter: money, sorter: 'number', width: 100 },
        { title: 'Spend', field: prefix + '.spend', formatter: money, sorter: 'number', width: 100 },
        { title: 'ACOS', field: prefix + '.acos', formatter: acosFmt, sorter: 'number', width: 80, visible: false },
        { title: 'ROAS', field: prefix + '.roas', formatter: dec, sorter: 'number', width: 80, visible: false },
        { title: 'CPC', field: prefix + '.cpc', formatter: money, sorter: 'number', width: 80, visible: false },
        { title: 'CTR', field: prefix + '.ctr', formatter: pct, sorter: 'number', width: 75, visible: false },
        { title: 'CVR', field: prefix + '.cvr', formatter: cvrFmt, sorter: 'number', width: 75 },
    ];
}

function bgtUtilCol(prefix, times, label, tip) {
    return {
        title: 'UB' + label,
        field: 'bgt_util_' + prefix,
        headerTooltip: tip,
        formatter: bgtUtilFmt(prefix, times),
        sorter: bgtUtilSort(prefix, times),
        width: 70,
    };
}
const EKP_UTIL = {
    l1: bgtUtilCol('l1', 1, '1', 'UB1: (L1 spend ÷ daily budget) × 1'),
    l2: bgtUtilCol('l2', 2, '2', 'UB2: (L2 spend ÷ daily budget) × 2'),
    l7: bgtUtilCol('l7', 7, '7', 'UB7: (L7 spend ÷ daily budget) × 7'),
};
const EKP_UTIL_AFTER_BGT = @json(! empty($utilAfterBgt));

function metricGroup(prefix, label, cls) {
    const cols = metricCols(prefix);
    if (!EKP_UTIL_AFTER_BGT && EKP_UTIL[prefix]) cols.push(EKP_UTIL[prefix]);
    return { title: label, cssClass: cls, columns: cols };
}

function ekpN(v) { const x = Number(v); return isFinite(x) ? x : 0; }
function ekpMoney(v) { return '$' + Math.round(v).toLocaleString('en-US'); }
function ekpCompact(v) {
    const r = Math.round(v);
    if (Math.abs(r) >= 1000000) return (r / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
    if (Math.abs(r) >= 1000) return Math.round(r / 1000) + 'K';
    return String(r);
}
function ekpPct(v, d) {
    const p = Math.pow(10, d);
    return (Math.round(v * p) / p).toFixed(d) + '%';
}
function ekpInt(v) { return Math.round(v).toLocaleString('en-US'); }
function ekpTotals(rows, prefix) {
    const t = { clicks: 0, sold: 0, sales: 0, spend: 0 };
    rows.forEach(function (r) {
        const w = r[prefix] || {};
        t.clicks += ekpN(w.clicks);
        t.sold += ekpN(w.sold);
        t.sales += ekpN(w.sales);
        t.spend += ekpN(w.spend);
    });
    t.acos = t.sales > 0 ? (t.spend / t.sales) * 100 : (t.spend > 0 ? 100 : 0);
    t.cvr = t.clicks > 0 ? (t.sold / t.clicks) * 100 : 0;
    return t;
}
function ekpTrend(cur, base, invert) {
    if (cur == null || base == null || !isFinite(cur) || !isFinite(base)) return 'none';
    if (Math.abs(cur - base) < 0.05) return 'flat';
    const better = invert ? cur < base : cur > base;
    return better ? 'up' : 'down';
}
function ekpPaintCell(id, text, trend, vs) {
    const el = document.getElementById(id);
    if (!el) return;
    const val = el.querySelector('.ekp-pval');
    if (val) val.textContent = text;
    const dot = el.querySelector('.ekp-pdot');
    if (dot) dot.className = 'ekp-pdot ' + (trend || 'none');
    el.classList.remove('ekp-up', 'ekp-down');
    if (trend === 'up' || trend === 'down') el.classList.add(trend === 'up' ? 'ekp-up' : 'ekp-down');
    const old = el.querySelector('.ekp-vs');
    if (old) old.remove();
    if (vs != null && isFinite(vs) && Math.abs(vs) >= 0.1) {
        const s = document.createElement('span');
        s.className = 'ekp-vs';
        s.textContent = (vs > 0 ? '+' : '−') + Math.abs(vs).toFixed(0) + '%';
        el.appendChild(s);
    }
}
function ekpDot(id, trend) {
    const el = document.getElementById(id);
    if (el) el.className = 'ekp-bdot ' + (trend || 'none');
}
function paintEkpBadges(rows) {
    rows = rows || [];
    const y = ekpTotals(rows, 'l1');
    const l7 = ekpTotals(rows, 'l7');
    const l30 = ekpTotals(rows, 'l30');
    const day = {
        sales: l30.sales / 30,
        sold: l30.sold / 30,
        clicks: l30.clicks / 30,
        acos: l30.acos,
        cvr: l30.cvr,
    };
    const proj = {
        sales: (l7.sales / 7) * 30,
        sold: (l7.sold / 7) * 30,
        clicks: (l7.clicks / 7) * 30,
        spend: (l7.spend / 7) * 30,
    };
    proj.acos = proj.sales > 0 ? (proj.spend / proj.sales) * 100 : (proj.spend > 0 ? 100 : 0);
    proj.cvr = proj.clicks > 0 ? (proj.sold / proj.clicks) * 100 : 0;
    const vs = l30.sales > 0 ? ((proj.sales - l30.sales) / l30.sales) * 100 : null;

    ekpPaintCell('ekp-y-sales', ekpMoney(y.sales), ekpTrend(y.sales, day.sales, false));
    ekpPaintCell('ekp-y-sold', ekpInt(y.sold), ekpTrend(y.sold, day.sold, false));
    ekpPaintCell('ekp-y-ads', ekpPct(y.acos, 1), ekpTrend(y.acos, day.acos, true));
    ekpPaintCell('ekp-y-clicks', ekpCompact(y.clicks), ekpTrend(y.clicks, day.clicks, false));
    ekpPaintCell('ekp-y-cvr', ekpPct(y.cvr, 2), ekpTrend(y.cvr, day.cvr, false));

    ekpPaintCell('ekp-l7-sales', ekpCompact(l7.sales), 'none');
    ekpPaintCell('ekp-l7-sold', ekpInt(l7.sold), 'none');
    ekpPaintCell('ekp-l7-spend', ekpCompact(l7.spend), 'none');
    ekpPaintCell('ekp-l7-ads', ekpPct(l7.acos, 1), 'none');
    ekpPaintCell('ekp-l7-clicks', ekpCompact(l7.clicks), 'none');
    ekpPaintCell('ekp-l7-cvr', ekpPct(l7.cvr, 2), 'none');

    ekpPaintCell('ekp-l30-sales', ekpCompact(l30.sales), 'none');
    ekpPaintCell('ekp-l30-sold', ekpInt(l30.sold), 'none');
    ekpPaintCell('ekp-l30-spend', ekpCompact(l30.spend), 'none');
    ekpPaintCell('ekp-l30-ads', ekpPct(l30.acos, 1), 'none');
    ekpPaintCell('ekp-l30-clicks', ekpCompact(l30.clicks), 'none');
    ekpPaintCell('ekp-l30-cvr', ekpPct(l30.cvr, 2), 'none');

    ekpPaintCell('ekp-p-sales', ekpCompact(proj.sales), ekpTrend(proj.sales, l30.sales, false), vs);
    ekpPaintCell('ekp-p-sold', ekpInt(proj.sold), ekpTrend(proj.sold, l30.sold, false));
    ekpPaintCell('ekp-p-ads', ekpPct(proj.acos, 1), ekpTrend(proj.acos, l30.acos, true));
    ekpPaintCell('ekp-p-clicks', ekpCompact(proj.clicks), ekpTrend(proj.clicks, l30.clicks, false));
    ekpPaintCell('ekp-p-cvr', ekpPct(proj.cvr, 2), ekpTrend(proj.cvr, l30.cvr, false));

    const running = rows.filter(function (r) { return r.status === 'RUNNING'; }).length;
    document.getElementById('ekp-b-active').textContent = String(running);
    ekpDot('ekp-d-active', running > 0 ? 'up' : 'none');
    document.getElementById('ekp-b-spend').textContent = ekpMoney(l30.spend);
    document.getElementById('ekp-b-clicks').textContent = ekpInt(l30.clicks);
    document.getElementById('ekp-b-sold').textContent = ekpInt(l30.sold);
    document.getElementById('ekp-b-sales').textContent = ekpMoney(l30.sales);
    document.getElementById('ekp-b-cvr').textContent = ekpPct(l30.cvr, 1);
    document.getElementById('ekp-b-acos').textContent = Math.round(l30.acos) + '%';
    ekpDot('ekp-d-spend', ekpTrend(y.spend, l30.spend / 30, false));
    ekpDot('ekp-d-clicks', ekpTrend(y.clicks, day.clicks, false));
    ekpDot('ekp-d-sold', ekpTrend(y.sold, day.sold, false));
    ekpDot('ekp-d-sales', ekpTrend(y.sales, day.sales, false));
    ekpDot('ekp-d-cvr', ekpTrend(y.cvr, l30.cvr, false));
    ekpDot('ekp-d-acos', ekpTrend(y.acos, l30.acos, true));
}

let table = new Tabulator('#ebay-kw-promoted-table', {
    ajaxURL: @json(route($dataRoute)),
    ajaxResponse: function (url, params, response) {
        const count = document.getElementById('ekp-count');
        if (response.error) {
            count.textContent = 'Error';
            count.className = 'badge bg-danger';
            count.title = response.error;
            return [];
        }
        count.textContent = (response.running || 0) + ' running · ' + (response.count || 0) + ' with results';
        count.className = 'badge bg-success';
        count.title = '';
        return response.data || [];
    },
    layout: 'fitDataFill',
    height: 'calc(100vh - 248px)',
    columnDefaults: { hozAlign: 'center', headerHozAlign: 'center' },
    pagination: true,
    paginationSize: 100,
    paginationSizeSelector: [50, 100, 200, 500],
    placeholder: 'No running Promoted Listings Priority campaigns.',
    columns: [
        { title: 'Campaign', field: 'campaign_name', hozAlign: 'left', headerHozAlign: 'left', frozen: true, minWidth: 220 },
        { title: 'Status', field: 'status', width: 70, formatter: (cell) => {
            const v = String(cell.getValue() || '');
            const el = cell.getElement();
            el.style.backgroundColor = '';
            el.style.color = '';
            el.style.fontWeight = '';
            const color = v === 'RUNNING' ? '#28a745' : '#6c757d';
            const tip = v.replace(/[<>"&]/g, '');
            return '<span title="' + tip + '" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' + color + ';"></span>';
        } },
        { title: 'INV', field: 'inv', formatter: invFmt, sorter: 'number', width: 70, headerTooltip: 'Shopify INV of the parent, summed across its child SKUs.' },
        { title: 'Dil', field: 'dil', formatter: dilFmt, sorter: 'number', width: 70, headerTooltip: 'Dil = OV L30 ÷ Shopify INV. Red under 25% · Green 25–50% · Pink 50%+.' },
        { title: 'Bgt', field: 'daily_budget', formatter: money, sorter: 'number', width: 100 },
        ...(EKP_UTIL_AFTER_BGT ? [EKP_UTIL.l1, EKP_UTIL.l7, EKP_UTIL.l2] : []),
        { title: 'SBGT', field: 'sbgt', formatter: sbgtFmt, sorter: 'number', width: 80, headerTooltip: 'Same as Amazon Ads SBGT: BGT ACOS + Bgt CVR + Bgt Dil, then floored. Views, price, reviews, GPFT, and flag are not on this page.' },
        { title: 'SBID', field: 'sbid', formatter: sbidFmt, sorter: 'number', width: 80, headerTooltip: 'Same as Amazon Ads SBID: UB7 and UB1 against the SBID rule, then L1, L2, or L7 CPC.' },
        metricGroup('l30', 'L30', 'ekp-h-l30'),
        metricGroup('l7', 'L7', 'ekp-h-l7'),
        metricGroup('l2', 'L2', 'ekp-h-l2'),
        metricGroup('l1', 'L1', 'ekp-h-l1'),
    ],
});

table.on('dataLoaded', function (data) { paintEkpBadges(data || []); });
table.on('dataFiltered', function (filters, rows) {
    paintEkpBadges((rows || []).map(function (r) { return r.getData(); }));
});

document.getElementById('ekp-search').addEventListener('input', function () {
    const q = this.value.trim();
    if (!q) {
        table.clearFilter();
        return;
    }
    table.setFilter('campaign_name', 'like', q);
});

document.getElementById('ekp-reload').addEventListener('click', function () {
    table.setData();
});

let pullTimer = null;
document.getElementById('ekp-fetch').addEventListener('click', function () {
    const btn = this;
    btn.disabled = true;
    fetch(@json(route($pullRoute)), {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'Accept': 'application/json',
        },
    }).then(r => r.json()).then(() => {
        if (pullTimer) clearInterval(pullTimer);
        pullTimer = setInterval(() => {
            fetch(@json(route($statusRoute)), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(body => {
                    if (!body.running) {
                        clearInterval(pullTimer);
                        btn.disabled = false;
                        table.setData();
                    }
                })
                .catch(() => {});
        }, 8000);
    }).catch(() => { btn.disabled = false; });
});

const ekpCsrf = document.querySelector('meta[name="csrf-token"]').content;
const ekpEsc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const ekpJson = (url, body) => fetch(url, {
    method: body ? 'POST' : 'GET',
    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ekpCsrf },
    body: body ? JSON.stringify(body) : undefined,
}).then(r => r.json().then(j => { if (!r.ok) throw new Error(j.message || 'Save failed'); return j; }));

const SBID_FIELDS = [
    ['util_vlow', 'Under %'], ['util_low', 'Low %'], ['util_high', 'High %'],
    ['vlow_mult_l1', 'Under × L1'], ['vlow_mult_l2', 'Under × L2'], ['vlow_mult_l7', 'Under × L7'],
    ['vlow_avg_cpc_add', 'Under avg CPC add'], ['vlow_fallback', 'Under fallback'],
    ['both_low_mult_l1', 'Low × L1'], ['both_low_mult_l2', 'Low × L2'], ['both_low_mult_l7', 'Low × L7'],
    ['avg_cpc_add', 'Low avg CPC add'], ['both_low_fallback', 'Low fallback'],
    ['both_high_mult_l1', 'High × L1'],
];
document.getElementById('ekpSbidModal').addEventListener('show.bs.modal', function () {
    const host = document.getElementById('ekp-sbid-fields');
    document.getElementById('ekp-sbid-err').textContent = '';
    ekpJson(@json(route('amazon.ads.sbid-rule'))).then(function (body) {
        const rule = body.rule || {};
        host.innerHTML = SBID_FIELDS.map(function (f) {
            return '<div class="col-6 col-md-4"><label class="form-label small mb-0">' + f[1] + '</label>'
                + '<input class="form-control form-control-sm" data-sbid="' + f[0] + '" value="' + ekpEsc(rule[f[0]] ?? '') + '"></div>';
        }).join('');
    }).catch(function (e) { document.getElementById('ekp-sbid-err').textContent = e.message; });
});
document.getElementById('ekp-sbid-save').addEventListener('click', function () {
    const inputs = document.querySelectorAll('#ekp-sbid-fields [data-sbid]');
    if (!inputs.length) return;
    const payload = {};
    inputs.forEach(function (el) { payload[el.dataset.sbid] = el.value; });
    ekpJson(@json(route('amazon.ads.sbid-rule.save')), payload).then(function () {
        bootstrap.Modal.getInstance(document.getElementById('ekpSbidModal')).hide();
        table.setData();
    }).catch(function (e) { document.getElementById('ekp-sbid-err').textContent = e.message; });
});

document.getElementById('ekpSbgtModal').addEventListener('show.bs.modal', function () {
    const host = document.getElementById('ekp-sbgt-bands');
    document.getElementById('ekp-sbgt-err').textContent = '';
    ekpJson(@json(route('amazon.ads.bgt-rule'))).then(function (body) {
        const bands = (body.rule && body.rule.bands) || [];
        host.innerHTML = '<table class="table table-sm mb-0"><thead><tr><th>From %</th><th>To %</th><th>SBGT</th><th>Label</th></tr></thead><tbody>'
            + bands.map(function (b, i) {
                return '<tr data-band="' + i + '">'
                    + '<td><input class="form-control form-control-sm" data-k="acos_from" value="' + ekpEsc(b.acos_from) + '"></td>'
                    + '<td><input class="form-control form-control-sm" data-k="acos_to" value="' + ekpEsc(b.acos_to) + '"></td>'
                    + '<td><input class="form-control form-control-sm" data-k="sbgt" value="' + ekpEsc(b.sbgt) + '"></td>'
                    + '<td><input class="form-control form-control-sm" data-k="label" value="' + ekpEsc(b.label || '') + '"><input type="hidden" data-k="color" value="' + ekpEsc(b.color || '') + '"></td>'
                    + '</tr>';
            }).join('') + '</tbody></table>';
    }).catch(function (e) { document.getElementById('ekp-sbgt-err').textContent = e.message; });
});
document.getElementById('ekp-sbgt-save').addEventListener('click', function () {
    const rows = document.querySelectorAll('#ekp-sbgt-bands tr[data-band]');
    if (!rows.length) return;
    const bands = [];
    rows.forEach(function (tr) {
        const band = {};
        tr.querySelectorAll('[data-k]').forEach(function (el) { band[el.dataset.k] = el.value; });
        bands.push(band);
    });
    ekpJson(@json(route('amazon.ads.bgt-rule.save')), { bands: bands }).then(function () {
        bootstrap.Modal.getInstance(document.getElementById('ekpSbgtModal')).hide();
        table.setData();
    }).catch(function (e) { document.getElementById('ekp-sbgt-err').textContent = e.message; });
});

const EKP_BGT_COLORS = ['#dc2626', '#2563eb', '#16a34a', '#ca8a04', '#ea580c', '#db2777', '#7c3aed', '#0f766e'];
const EKP_BGT_PANELS = [
    { body: 'amazonAdsBgtRuleBandsBody', add: 'amazonAdsBgtRuleAddBandBtn', err: 'amazonAdsBgtRuleModalError', from: 'acos_from', to: 'acos_to', amt: 'sbgt', get: @json(route('amazon.ads.bgt-rule')), save: @json(route('amazon.ads.bgt-rule.save')), value: function (row) { return row.l30 && row.l30.present ? Number(row.l30.acos) : null; } },
    { body: 'amazonAdsBgtViewsRuleBandsBody', add: 'amazonAdsBgtViewsRuleAddBandBtn', err: 'amazonAdsBgtViewsRuleModalError', from: 'views_from', to: 'views_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-views-rule')), save: @json(route('amazon.ads.bgt-views-rule.save')) },
    { body: 'amazonAdsBgtCvrRuleBandsBody', add: 'amazonAdsBgtCvrRuleAddBandBtn', err: 'amazonAdsBgtCvrRuleModalError', from: 'cvr_from', to: 'cvr_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-cvr-rule')), save: @json(route('amazon.ads.bgt-cvr-rule.save')), value: function (row) { return row.l30 ? Number(row.l30.cvr) : null; } },
    { body: 'amazonAdsBgtPrcRuleBandsBody', add: 'amazonAdsBgtPrcRuleAddBandBtn', err: 'amazonAdsBgtPrcRuleModalError', from: 'prc_from', to: 'prc_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-prc-rule')), save: @json(route('amazon.ads.bgt-prc-rule.save')) },
    { body: 'amazonAdsBgtReviewsRuleBandsBody', add: 'amazonAdsBgtReviewsRuleAddBandBtn', err: 'amazonAdsBgtReviewsRuleModalError', from: 'rev_from', to: 'rev_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-reviews-rule')), save: @json(route('amazon.ads.bgt-reviews-rule.save')) },
    { body: 'amazonAdsBgtDilRuleBandsBody', add: 'amazonAdsBgtDilRuleAddBandBtn', err: 'amazonAdsBgtDilRuleModalError', from: 'dil_from', to: 'dil_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-dil-rule')), save: @json(route('amazon.ads.bgt-dil-rule.save')), value: function (row) { return row.dil == null ? null : Number(row.dil); } },
    { body: 'amazonAdsBgtGpftRuleBandsBody', add: 'amazonAdsBgtGpftRuleAddBandBtn', err: 'amazonAdsBgtGpftRuleModalError', from: 'gpft_from', to: 'gpft_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-gpft-rule')), save: @json(route('amazon.ads.bgt-gpft-rule.save')) },
    { body: 'amazonAdsBgtFlagRuleBandsBody', add: 'amazonAdsBgtFlagRuleAddBandBtn', err: 'amazonAdsBgtFlagRuleModalError', from: 'flag_from', to: 'flag_to', amt: 'bgt', get: @json(route('amazon.ads.bgt-flag-rule')), save: @json(route('amazon.ads.bgt-flag-rule.save')) },
];
function ekpBgtRows() {
    try { return table.getData() || []; } catch (e) { return []; }
}
function ekpBgtMatch(bands, fromKey, toKey, value) {
    if (value == null || !isFinite(value)) return -1;
    for (let i = 0; i < bands.length; i++) {
        const from = parseFloat(bands[i][fromKey]);
        const to = parseFloat(bands[i][toKey]);
        if (isFinite(from) && isFinite(to) && value >= from && value <= to) return i;
    }
    return -1;
}
function ekpBgtCounts(panel) {
    const rows = ekpBgtRows();
    const counts = panel.bands.map(function () { return 0; });
    let unmatched = 0;
    if (!panel.value) return { counts: counts, unmatched: rows.length, total: rows.length };
    rows.forEach(function (row) {
        const hit = ekpBgtMatch(panel.bands, panel.from, panel.to, panel.value(row));
        if (hit < 0) unmatched++;
        else counts[hit]++;
    });
    return { counts: counts, unmatched: unmatched, total: rows.length };
}
function ekpBgtPaintCounts(panel) {
    const tbody = document.getElementById(panel.body);
    if (!tbody) return;
    const stat = ekpBgtCounts(panel);
    const cells = tbody.querySelectorAll('td.amz-bgt-cnt');
    let sum = 0;
    cells.forEach(function (td, i) {
        const n = stat.counts[i] || 0;
        sum += n;
        td.textContent = n.toLocaleString('en-US');
    });
    const tableEl = tbody.closest('table');
    if (tableEl) {
        let foot = tableEl.querySelector('tfoot.amz-bgt-cnt-foot');
        if (!foot) {
            foot = document.createElement('tfoot');
            foot.className = 'amz-bgt-cnt-foot';
            tableEl.appendChild(foot);
        }
        foot.innerHTML = '<tr><td></td><td class="amz-bgt-foot-label">Total</td><td></td><td></td><td class="amz-bgt-cnt amz-bgt-cnt-sum text-center">' + sum.toLocaleString('en-US') + '</td><td></td></tr>';
    }
    const head = tbody.closest('.amz-bgt-col') && tbody.closest('.amz-bgt-col').querySelector('.amz-bgt-col-head');
    if (!head) return;
    let holder = head.querySelector('.amz-bgt-count-badges');
    if (!holder) {
        holder = document.createElement('span');
        holder.className = 'amz-bgt-count-badges';
        head.insertBefore(holder, head.querySelector('.amz-bgt-head-actions'));
    }
    let html = '<span class="amz-bgt-count-badge">' + sum.toLocaleString('en-US') + '</span>';
    if (stat.unmatched > 0) html += '<span class="amz-bgt-count-badge is-nomatch">No match ' + stat.unmatched.toLocaleString('en-US') + '</span>';
    holder.innerHTML = html;
}
function ekpBgtPaintSum() {
    const box = document.getElementById('amz-bgt-budget-badges');
    if (!box) return;
    const buckets = {};
    let total = 0;
    let n = 0;
    ekpBgtRows().forEach(function (row) {
        if (row.sbgt == null || row.sbgt === '') return;
        const amt = Math.round(Number(row.sbgt));
        if (!isFinite(amt)) return;
        buckets[amt] = (buckets[amt] || 0) + 1;
        total += amt;
        n++;
    });
    const chips = Object.keys(buckets).map(Number).sort(function (a, b) { return a - b; }).map(function (amt) {
        const count = buckets[amt];
        const color = EKP_BGT_COLORS[Math.abs(amt) % EKP_BGT_COLORS.length];
        return '<span class="amz-bgt-budget-badge" style="--bgt-c:' + color + '">'
            + '<span class="amz-bgt-budget-amt">$' + amt.toLocaleString('en-US') + '</span>'
            + '<span class="amz-bgt-budget-n">' + count.toLocaleString('en-US') + ' campaigns</span>'
            + '<span class="amz-bgt-budget-day">$' + (amt * count).toLocaleString('en-US') + '/day</span></span>';
    }).join('');
    box.innerHTML = chips
        + '<span class="amz-bgt-budget-badge amz-bgt-budget-badge--total"><span class="amz-bgt-budget-amt">Daily budget</span><span class="amz-bgt-budget-n">$' + total.toLocaleString('en-US') + '</span><span class="amz-bgt-budget-day">' + n.toLocaleString('en-US') + ' campaigns</span></span>'
        + '<span class="amz-bgt-budget-badge amz-bgt-budget-badge--total"><span class="amz-bgt-budget-amt">Monthly budget</span><span class="amz-bgt-budget-n">$' + (total * 30).toLocaleString('en-US') + '</span><span class="amz-bgt-budget-day">daily × 30</span></span>';
}
function ekpBgtRead(panel) {
    const tbody = document.getElementById(panel.body);
    if (!tbody) return;
    tbody.querySelectorAll('input[data-idx]').forEach(function (el) {
        const band = panel.bands[+el.dataset.idx];
        if (!band) return;
        band[el.dataset.field] = el.value === '' ? '' : parseFloat(el.value);
    });
}
function ekpBgtRender(panel) {
    const tbody = document.getElementById(panel.body);
    if (!tbody) return;
    tbody.innerHTML = (panel.bands || []).map(function (band, i) {
        return '<tr>'
            + '<td class="text-muted small">' + (i + 1) + '</td>'
            + '<td><input type="text" inputmode="decimal" class="form-control form-control-sm" data-idx="' + i + '" data-field="' + panel.from + '" value="' + ekpEsc(band[panel.from] ?? '') + '"></td>'
            + '<td><input type="text" inputmode="decimal" class="form-control form-control-sm" data-idx="' + i + '" data-field="' + panel.to + '" value="' + ekpEsc(band[panel.to] ?? '') + '"></td>'
            + '<td><input type="text" inputmode="decimal" class="form-control form-control-sm" data-idx="' + i + '" data-field="' + panel.amt + '" value="' + ekpEsc(band[panel.amt] ?? '') + '"></td>'
            + '<td class="amz-bgt-cnt text-center fw-semibold">0</td>'
            + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Remove band"><i class="fas fa-trash"></i></button></td>'
            + '</tr>';
    }).join('');
    tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            ekpBgtRead(panel);
            panel.bands.splice(+btn.dataset.removeIdx, 1);
            ekpBgtRender(panel);
        });
    });
    ekpBgtPaintCounts(panel);
}
function ekpBgtAdd(panel) {
    if (!Array.isArray(panel.bands)) panel.bands = [];
    panel.dirty = true;
    ekpBgtRead(panel);
    const last = panel.bands[panel.bands.length - 1];
    const from = last ? parseFloat(last[panel.to]) : 0;
    const prevFrom = last ? parseFloat(last[panel.from]) : 0;
    let span = (isFinite(from) && isFinite(prevFrom) && from > prevFrom && from < 9999) ? (from - prevFrom) : 10;
    if (!isFinite(span) || span <= 0) span = 10;
    let start = isFinite(from) ? from : 0;
    if (last && start >= 9999) {
        start = isFinite(prevFrom) ? prevFrom + span : span;
        last[panel.to] = start;
    }
    const amt = last && isFinite(parseFloat(last[panel.amt])) ? parseFloat(last[panel.amt]) + 1 : 1;
    const band = { label: '', color: EKP_BGT_COLORS[panel.bands.length % EKP_BGT_COLORS.length] };
    band[panel.from] = start;
    band[panel.to] = start + span;
    band[panel.amt] = amt;
    panel.bands.push(band);
    ekpBgtRender(panel);
}
function ekpBgtLoad() {
    const st = document.getElementById('amz-bgt-status');
    EKP_BGT_PANELS.forEach(function (panel) {
        if (!Array.isArray(panel.bands)) panel.bands = [];
        ekpJson(panel.get).then(function (body) {
            if (panel.dirty) return;
            const bands = (body.rule && body.rule.bands) || body.bands || [];
            panel.bands = bands.map(function (b) { return Object.assign({}, b); });
            ekpBgtRender(panel);
            ekpBgtPaintSum();
        }).catch(function (e) {
            if (st) st.textContent = e.message || 'Could not load rules.';
            ekpBgtRender(panel);
        });
    });
}
const ekpBgtModal = document.getElementById('amazonAdsBgtRulesModal');
if (ekpBgtModal) {
    EKP_BGT_PANELS.forEach(function (panel) { panel.bands = []; });
    ekpBgtModal.addEventListener('click', function (e) {
        const t = e.target && e.target.closest ? e.target : (e.target && e.target.parentElement);
        if (!t || !t.closest) return;
        const addBtn = t.closest('.amz-bgt-add');
        if (addBtn) {
            const panel = EKP_BGT_PANELS.filter(function (p) { return p.add === addBtn.id; })[0];
            if (panel) {
                ekpBgtAdd(panel);
                ekpBgtPaintSum();
            }
            return;
        }
        const min = t.closest('.amz-bgt-min-btn');
        const exp = t.closest('.amz-bgt-exp-btn');
        if (min) {
            const col = min.closest('.amz-bgt-col');
            if (col) col.classList.toggle('is-min');
        }
        if (exp) {
            const col = exp.closest('.amz-bgt-col');
            const cols = exp.closest('.amz-bgt-cols');
            if (!col || !cols) return;
            const on = !col.classList.contains('is-max');
            cols.querySelectorAll('.amz-bgt-col').forEach(function (c) { c.classList.remove('is-max'); });
            cols.classList.toggle('is-expanded', on);
            col.classList.toggle('is-max', on);
        }
    });
    ekpBgtModal.addEventListener('show.bs.modal', ekpBgtLoad);
    ekpBgtLoad();
    const saveBtn = document.getElementById('amazonAdsBgtSaveApplyBtn');
    if (saveBtn) saveBtn.addEventListener('click', function () {
        const st = document.getElementById('amz-bgt-status');
        if (EKP_BGT_PANELS.some(function (panel) { return !panel.bands; })) return;
        EKP_BGT_PANELS.forEach(ekpBgtRead);
        if (st) st.textContent = 'Saving rules…';
        saveBtn.disabled = true;
        Promise.all(EKP_BGT_PANELS.map(function (panel) {
            return ekpJson(panel.save, { bands: panel.bands }).catch(function (e) {
                const err = document.getElementById(panel.err);
                if (err) { err.textContent = e.message; err.classList.remove('d-none'); }
                throw e;
            });
        })).then(function () {
            if (st) st.textContent = 'Saved.';
            bootstrap.Modal.getInstance(ekpBgtModal).hide();
            table.setData();
        }).catch(function (e) {
            if (st) st.textContent = e.message || 'Save failed.';
        }).finally(function () { saveBtn.disabled = false; });
    });
}

let ekpCapSaved = false;
function ekpPaintCapState(on) {
    const lbl = document.getElementById('ekpBgtCapEnabledLbl');
    if (lbl) {
        lbl.textContent = on ? 'ON' : 'OFF';
        lbl.classList.toggle('bg-success', !!on);
        lbl.classList.toggle('bg-secondary', !on);
    }
    const badge = document.getElementById('ekp-bgt-cap-state');
    const btn = document.getElementById('ekp-bgt-cap-btn');
    if (badge) {
        badge.textContent = on ? 'ON' : 'OFF';
        badge.classList.toggle('bg-success', !!on);
        badge.classList.toggle('bg-secondary', !on);
    }
    if (btn) {
        btn.classList.toggle('btn-primary', !!on);
        btn.classList.toggle('btn-outline-primary', !on);
    }
}
const ekpCapOn = document.getElementById('ekpBgtCapEnabled');
ekpCapOn.addEventListener('change', function () {
    ekpPaintCapState(ekpCapOn.checked);
});
ekpJson(@json(route('amazon.ads.bgt-cap-rule'))).then(function (body) {
    ekpCapSaved = !!(body.rule && body.rule.enabled);
    ekpPaintCapState(ekpCapSaved);
}).catch(function () {});
document.getElementById('ekpBgtCapModal').addEventListener('show.bs.modal', function () {
    const err = document.getElementById('ekp-bgt-cap-err');
    const modal = document.getElementById('ekpBgtCapModal');
    err.textContent = '';
    modal.dataset.ready = '';
    ekpJson(@json(route('amazon.ads.bgt-cap-rule'))).then(function (body) {
        const rule = body.rule || {};
        ekpCapOn.checked = !!rule.enabled;
        ekpCapSaved = ekpCapOn.checked;
        ekpPaintCapState(ekpCapSaved);
        document.querySelectorAll('#ekpBgtCapModal [data-cap]').forEach(function (el) {
            const row = (rule.caps || {})[el.dataset.cap] || {};
            el.value = row[el.dataset.colour] ?? '';
        });
        const dil = rule.dil || {};
        const low = rule.rev_low || {};
        const mid = rule.rev_mid || {};
        const price = rule.price || {};
        document.getElementById('ekpCapDilAbove').value = dil.above ?? '';
        document.getElementById('ekpCapDilCap').value = dil.cap ?? '';
        document.getElementById('ekpCapRevLowBelow').value = low.below ?? '';
        document.getElementById('ekpCapRevLowCap').value = low.cap ?? '';
        document.getElementById('ekpCapRevMidFrom').value = mid.from ?? '';
        document.getElementById('ekpCapRevMidTo').value = mid.to ?? '';
        document.getElementById('ekpCapRevMidCap').value = mid.cap ?? '';
        document.getElementById('ekpCapPriceLowUpto').value = price.low_upto ?? '';
        document.getElementById('ekpCapPriceLowCap').value = price.low_cap ?? '';
        document.getElementById('ekpCapPriceMidUpto').value = price.mid_upto ?? '';
        document.getElementById('ekpCapPriceMidCap').value = price.mid_cap ?? '';
        document.getElementById('ekpCapPriceHighCap').value = price.high_cap ?? '';
        modal.dataset.ready = '1';
    }).catch(function (e) { err.textContent = e.message; });
});
document.getElementById('ekp-bgt-cap-save').addEventListener('click', function () {
    const modal = document.getElementById('ekpBgtCapModal');
    const err = document.getElementById('ekp-bgt-cap-err');
    if (modal.dataset.ready !== '1') return;
    const caps = {};
    document.querySelectorAll('#ekpBgtCapModal [data-cap]').forEach(function (el) {
        caps[el.dataset.cap] = caps[el.dataset.cap] || {};
        caps[el.dataset.cap][el.dataset.colour] = el.value;
    });
    err.textContent = '';
    ekpJson(@json(route('amazon.ads.bgt-cap-rule.save')), {
        enabled: ekpCapOn.checked,
        caps: caps,
        dil: { above: document.getElementById('ekpCapDilAbove').value, cap: document.getElementById('ekpCapDilCap').value },
        rev_low: { below: document.getElementById('ekpCapRevLowBelow').value, cap: document.getElementById('ekpCapRevLowCap').value },
        rev_mid: { from: document.getElementById('ekpCapRevMidFrom').value, to: document.getElementById('ekpCapRevMidTo').value, cap: document.getElementById('ekpCapRevMidCap').value },
        price: {
            low_upto: document.getElementById('ekpCapPriceLowUpto').value,
            low_cap: document.getElementById('ekpCapPriceLowCap').value,
            mid_upto: document.getElementById('ekpCapPriceMidUpto').value,
            mid_cap: document.getElementById('ekpCapPriceMidCap').value,
            high_cap: document.getElementById('ekpCapPriceHighCap').value,
        },
    }).then(function () {
        ekpCapSaved = ekpCapOn.checked;
        ekpPaintCapState(ekpCapSaved);
        bootstrap.Modal.getInstance(modal).hide();
        table.setData();
    }).catch(function (e) { err.textContent = e.message; });
});
document.getElementById('ekpBgtCapModal').addEventListener('hidden.bs.modal', function () {
    ekpCapOn.checked = ekpCapSaved;
    ekpPaintCapState(ekpCapSaved);
});
</script>
@endsection
