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
        </div>
        <input type="text" id="ekp-search" class="form-control form-control-sm" placeholder="Search campaign…">
    </div>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div id="ebay-kw-promoted-table"></div>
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
        title: 'Bgt Util ' + label,
        field: 'bgt_util_' + prefix,
        headerTooltip: tip,
        formatter: bgtUtilFmt(prefix, times),
        sorter: bgtUtilSort(prefix, times),
        width: 110,
        headerWordWrap: true,
    };
}
const EKP_UTIL = {
    l1: bgtUtilCol('l1', 1, '1', 'Bgt Utilization 1: (L1 spend ÷ daily budget) × 1'),
    l2: bgtUtilCol('l2', 2, '2', 'Bgt Utilization 2: (L2 spend ÷ daily budget) × 2'),
    l7: bgtUtilCol('l7', 7, '7', 'Bgt Utilization 7: (L7 spend ÷ daily budget) × 7'),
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
        ...(EKP_UTIL_AFTER_BGT ? [EKP_UTIL.l1, EKP_UTIL.l2, EKP_UTIL.l7] : []),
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
</script>
@endsection
