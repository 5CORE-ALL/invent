@extends('layouts.vertical', ['title' => 'ChatGPT Ads Raw Data', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'ChatGPT Ads Raw Data',
        'sub_title' => 'Ad account ' . $accountId,
    ])

    <div class="card shadow-sm">
        <div class="card-body py-3">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <select id="gpt-raw-dataset" class="form-select form-select-sm w-auto">
                    @foreach ($groups as $group => $options)
                        <optgroup label="{{ $group }}">
                            @foreach ($options as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <select id="gpt-raw-days" class="form-select form-select-sm w-auto">
                    <option value="7">Last 7 days</option>
                    <option value="30" selected>Last 30 days</option>
                    <option value="90">Last 90 days</option>
                </select>
                <select id="gpt-raw-granularity" class="form-select form-select-sm w-auto">
                    <option value="none" selected>Period totals (one row each)</option>
                    <option value="daily">Daily rows (one row per day)</option>
                </select>
                <input type="search" id="gpt-raw-search" class="form-control form-control-sm w-auto" placeholder="Search all columns…">
                <span class="badge bg-primary fs-6" id="gpt-raw-count">Rows 0</span>
                <span class="badge bg-info text-dark fs-6 d-none" id="gpt-raw-totals"></span>
                <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="gpt-raw-csv">Download CSV</button>
                <button type="button" class="btn btn-sm btn-primary" id="gpt-raw-all">Download all data</button>
            </div>
            <div class="small text-muted mt-2" id="gpt-raw-note"></div>
        </div>
        <div class="card-body p-0">
            <div id="gpt-raw-table" style="height: calc(100vh - 290px); min-height: 320px;"></div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
@endsection

@section('script-bottom')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const dataUrl = @json($dataUrl);
    const dated = @json(array_keys($groups['Performance']));
    const breakdowns = @json(array_keys($groups['Breakdowns']));
    const byId = id => document.getElementById('gpt-raw-' + id);
    const dataset = byId('dataset'), days = byId('days'), granularity = byId('granularity'), search = byId('search');
    let requestNo = 0;

    const table = new Tabulator('#gpt-raw-table', {
        layout: 'fitDataFill',
        pagination: true,
        paginationSize: 100,
        paginationSizeSelector: [50, 100, 500],
        placeholder: 'No rows',
        columns: [],
    });

    function columnsFor(rows) {
        // Date, name and metrics first; the long internal id last; everything else in API order.
        const first = ['readable_time', 'campaign_name', 'ad_group_name', 'ad_name', 'name', 'country_name', 'device_type', 'platform', 'status',
            'impressions', 'clicks', 'spend', 'ctr', 'cpc', 'cpm'];
        const rank = key => first.includes(key) ? first.indexOf(key) : (key === 'id' ? first.length + 1 : first.length);
        const keys = [...new Set(rows.flatMap(Object.keys))].sort((a, b) => rank(a) - rank(b));
        return keys.map(function (key) {
            const numeric = rows.every(r => r[key] === undefined || r[key] === null || typeof r[key] === 'number');
            return {
                title: key,
                field: key,
                sorter: numeric ? 'number' : 'string',
                hozAlign: numeric ? 'right' : 'left',
                maxInitialWidth: 320,
                tooltip: true,
            };
        });
    }

    function showTotals(rows) {
        const badge = byId('totals');
        // No totals on breakdowns: they are incomplete and would read as account totals.
        const has = rows.length && rows[0].impressions !== undefined && !breakdowns.includes(dataset.value);
        badge.classList.toggle('d-none', !has);
        if (!has) return;
        const sum = key => rows.reduce((total, r) => total + (Number(r[key]) || 0), 0);
        badge.textContent = 'Impressions ' + sum('impressions').toLocaleString('en-US')
            + ' · Clicks ' + sum('clicks').toLocaleString('en-US')
            + ' · Spend $' + sum('spend').toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function load() {
        const mine = ++requestNo;
        days.disabled = ![...dated, ...breakdowns, 'conversions'].includes(dataset.value);
        granularity.disabled = !dated.includes(dataset.value);
        byId('note').textContent = 'Loading…';
        table.alert('Loading…');

        fetchDataset(dataset.value)
            .then(function (res) {
                if (mine !== requestNo) return;
                const rows = res.data || [];
                table.clearFilter(true);
                table.setColumns(columnsFor(rows));
                table.setData(rows).then(applySearch);
                table.clearAlert();
                byId('note').textContent = res.message
                    || (res.range ? res.range + '. ' + (res.note || 'CTR is a ratio: 0.0167 means 1.67%.') : 'Current values from the API.');
            });
    }

    function fetchDataset(name) {
        const params = new URLSearchParams({ dataset: name, days: days.value, granularity: granularity.value });
        return fetch(dataUrl + '?' + params, { headers: { Accept: 'application/json' } })
            .then(res => res.ok ? res.json() : Promise.reject(new Error('Request failed (' + res.status + ')')))
            .catch(err => ({ data: [], message: err.message }));
    }

    // One JSON file holding every dataset, fetched one at a time to stay within the API rate limit.
    async function downloadAll() {
        const button = byId('all');
        const names = [...dataset.options].map(o => o.value);
        const file = { account_id: @json($accountId), days: Number(days.value), granularity: granularity.value, datasets: {} };
        button.disabled = true;
        for (const [i, name] of names.entries()) {
            button.textContent = 'Fetching ' + (i + 1) + ' of ' + names.length + '…';
            const res = await fetchDataset(name);
            file.datasets[name] = res.message ? { error: res.message } : { range: res.range, note: res.note || undefined, rows: res.data };
        }
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([JSON.stringify(file, null, 2)], { type: 'application/json' }));
        link.download = 'chatgpt_ads_all_data.json';
        link.click();
        URL.revokeObjectURL(link.href);
        button.disabled = false;
        button.textContent = 'Download all data';
    }

    function applySearch() {
        const q = search.value.trim().toLowerCase();
        if (q) {
            table.setFilter(row => Object.values(row).some(v => String(v ?? '').toLowerCase().includes(q)));
        } else {
            table.clearFilter(true);
        }
    }

    table.on('dataFiltered', function (filters, rows) {
        const data = rows.map(r => r.getData());
        byId('count').textContent = 'Rows ' + data.length.toLocaleString('en-US');
        showTotals(data);
    });

    table.on('tableBuilt', load);
    [dataset, days, granularity].forEach(el => el.addEventListener('change', load));
    search.addEventListener('input', applySearch);
    byId('all').addEventListener('click', downloadAll);
    byId('csv').addEventListener('click', () => table.download('csv', 'chatgpt_ads_' + dataset.value + '.csv'));
});
</script>
@endsection
