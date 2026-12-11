@extends('layouts.vertical', ['title' => $pageTitle, 'mode' => '', 'demo' => ''])

@section('content')
<div class="container-fluid px-0 py-2">
    <div class="page-title-box py-1 mb-1">
        <div class="page-title-right">
            <ol class="breadcrumb m-0">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                <li class="breadcrumb-item">{{ $crumb }}</li>
                <li class="breadcrumb-item active">KW Promoted</li>
            </ol>
        </div>
        <h4 class="page-title">{{ $pageTitle }}</h4>
    </div>
    <div id="ekp-toolbar">
        <div class="ekp-row">
            <span class="badge bg-success" id="ekp-count">Loading…</span>
            <span class="text-muted small" id="ekp-meta">Running Promoted Listings Priority from the eBay API</span>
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
        <div class="ekp-row">
            <input type="text" id="ekp-search" class="form-control form-control-sm" placeholder="Search campaign…">
        </div>
    </div>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div id="ebay-kw-promoted-table"></div>
        </div>
    </div>
</div>
@endsection

@section('css')
<link rel="stylesheet" href="https://unpkg.com/tabulator-tables@6.2.1/dist/css/tabulator_bootstrap5.min.css">
<style>
    #ekp-toolbar { display: flex; flex-direction: column; gap: .35rem; margin-bottom: .35rem; }
    #ekp-toolbar .ekp-row { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
    #ekp-toolbar .btn { height: 31px; display: inline-flex; align-items: center; gap: .25rem; }
    #ekp-toolbar #ekp-search { flex: 1 1 220px; height: 31px; font-size: 12px; }
    #ekp-count { font-size: 12px; }
    #ebay-kw-promoted-table .tabulator-col-title { font-size: 11px; }
    .ekp-run { background: #198754; color: #fff; border-radius: 4px; padding: 1px 6px; font-size: 11px; font-weight: 700; }
    .ekp-other { background: #6c757d; color: #fff; border-radius: 4px; padding: 1px 6px; font-size: 11px; font-weight: 700; }
</style>
@endsection

@section('script-after-vite')
<script src="https://unpkg.com/tabulator-tables@6.2.1/dist/js/tabulator.min.js"></script>
<script>
const money = (cell) => '$' + Number(cell.getValue() || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (cell) => Number(cell.getValue() || 0).toLocaleString();
const pct = (cell) => Number(cell.getValue() || 0).toFixed(1) + '%';
const dec = (cell) => Number(cell.getValue() || 0).toFixed(2);

function metricCols(prefix, label) {
    return [
        { title: label + ' Impr', field: prefix + '.impressions', formatter: num, sorter: 'number', width: 90 },
        { title: label + ' Clicks', field: prefix + '.clicks', formatter: num, sorter: 'number', width: 90 },
        { title: label + ' Sold', field: prefix + '.sold', formatter: num, sorter: 'number', width: 80 },
        { title: label + ' Sales', field: prefix + '.sales', formatter: money, sorter: 'number', width: 100 },
        { title: label + ' Spend', field: prefix + '.spend', formatter: money, sorter: 'number', width: 100 },
        { title: label + ' ACOS', field: prefix + '.acos', formatter: pct, sorter: 'number', width: 80 },
        { title: label + ' ROAS', field: prefix + '.roas', formatter: dec, sorter: 'number', width: 80 },
        { title: label + ' CPC', field: prefix + '.cpc', formatter: money, sorter: 'number', width: 80 },
        { title: label + ' CTR', field: prefix + '.ctr', formatter: pct, sorter: 'number', width: 75 },
        { title: label + ' CVR', field: prefix + '.cvr', formatter: pct, sorter: 'number', width: 75 },
    ];
}

let table = new Tabulator('#ebay-kw-promoted-table', {
    ajaxURL: @json(route($dataRoute)),
    ajaxResponse: function (url, params, response) {
        const count = document.getElementById('ekp-count');
        const meta = document.getElementById('ekp-meta');
        if (response.error) {
            count.textContent = 'Error';
            count.className = 'badge bg-danger';
            meta.textContent = response.error;
            return [];
        }
        count.textContent = (response.running || 0) + ' running · ' + (response.count || 0) + ' with results';
        count.className = 'badge bg-success';
        const fetched = response.fetched_at ? 'Campaigns fetched ' + response.fetched_at : '';
        const results = response.results_pulled_at ? ' · Priority results ' + response.results_pulled_at : ' · Priority results not pulled yet';
        meta.textContent = 'Promoted Listings Priority · ' + fetched + results;
        return response.data || [];
    },
    layout: 'fitDataFill',
    height: 'calc(100vh - 210px)',
    columnDefaults: { hozAlign: 'center', headerHozAlign: 'center' },
    pagination: true,
    paginationSize: 100,
    paginationSizeSelector: [50, 100, 200, 500],
    placeholder: 'No running Promoted Listings Priority campaigns.',
    columns: [
        { title: 'Campaign', field: 'campaign_name', hozAlign: 'left', headerHozAlign: 'left', frozen: true, minWidth: 220 },
        { title: 'Status', field: 'status', width: 100, formatter: (cell) => {
            const v = cell.getValue() || '';
            return '<span class="' + (v === 'RUNNING' ? 'ekp-run' : 'ekp-other') + '">' + v + '</span>';
        } },
        { title: 'Budget', field: 'daily_budget', formatter: money, sorter: 'number', width: 100 },
        ...metricCols('l30', 'L30'),
        ...metricCols('l7', 'L7'),
        ...metricCols('l1', 'L1'),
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
