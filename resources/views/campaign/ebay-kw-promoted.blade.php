@extends('layouts.vertical', ['title' => $pageTitle, 'mode' => '', 'demo' => ''])

@section('content')
<div class="container-fluid px-0 py-2">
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
    #ekp-toolbar { display: flex; flex-wrap: nowrap; align-items: center; gap: .35rem; margin-bottom: .35rem; }
    #ekp-toolbar .ekp-row { display: flex; flex-wrap: nowrap; align-items: center; gap: .35rem; flex: 0 0 auto; }
    #ekp-toolbar .btn { height: 31px; display: inline-flex; align-items: center; gap: .25rem; }
    #ekp-toolbar #ekp-search { flex: 1 1 auto; min-width: 140px; height: 31px; font-size: 12px; }
    #ekp-count { font-size: 12px; }
    #ebay-kw-promoted-table .tabulator-col-title { font-size: 11px; }
</style>
@endsection

@section('script-after-vite')
<script src="https://unpkg.com/tabulator-tables@6.2.1/dist/js/tabulator.min.js"></script>
<script>
const money = (cell) => '$' + Number(cell.getValue() || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (cell) => Number(cell.getValue() || 0).toLocaleString();
const pct = (cell) => Number(cell.getValue() || 0).toFixed(1) + '%';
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

function metricCols(prefix) {
    return [
        { title: 'Impr', field: prefix + '.impressions', formatter: num, sorter: 'number', width: 90 },
        { title: 'Clicks', field: prefix + '.clicks', formatter: num, sorter: 'number', width: 90 },
        { title: 'Sold', field: prefix + '.sold', formatter: num, sorter: 'number', width: 80 },
        { title: 'Sales', field: prefix + '.sales', formatter: money, sorter: 'number', width: 100 },
        { title: 'Spend', field: prefix + '.spend', formatter: money, sorter: 'number', width: 100 },
        { title: 'ACOS', field: prefix + '.acos', formatter: pct, sorter: 'number', width: 80 },
        { title: 'ROAS', field: prefix + '.roas', formatter: dec, sorter: 'number', width: 80 },
        { title: 'CPC', field: prefix + '.cpc', formatter: money, sorter: 'number', width: 80 },
        { title: 'CTR', field: prefix + '.ctr', formatter: pct, sorter: 'number', width: 75 },
        { title: 'CVR', field: prefix + '.cvr', formatter: cvrFmt, sorter: 'number', width: 75 },
    ];
}

function metricGroup(prefix, label) {
    return { title: label, columns: metricCols(prefix) };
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
    height: 'calc(100vh - 124px)',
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
        { title: 'Budget', field: 'daily_budget', formatter: money, sorter: 'number', width: 100 },
        metricGroup('l30', 'L30'),
        metricGroup('l7', 'L7'),
        metricGroup('l1', 'L1'),
    ],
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
