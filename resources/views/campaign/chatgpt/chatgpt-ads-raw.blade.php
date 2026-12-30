@extends('layouts.vertical', ['title' => 'ChatGPT Ads Raw Data', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #gpt-raw-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; padding: 8px; white-space: nowrap; }
        #gpt-raw-toolbar > * { flex-shrink: 0; max-width: 100%; }
        #gpt-raw-toolbar > .form-select, #gpt-raw-toolbar > .form-control, #gpt-raw-toolbar > .btn, #gpt-raw-toolbar > .badge {
            height: 30px; min-height: 30px; font-size: 12px; box-sizing: border-box;
        }
        #gpt-raw-toolbar > .form-select {
            width: auto; field-sizing: content; padding: 0 24px 0 8px;
            background-position: right 6px center; background-size: 12px 10px;
        }
        #gpt-raw-toolbar > .form-control { flex: 0 1 140px; min-width: 100px; padding: 0 8px; }
        #gpt-raw-toolbar > .btn, #gpt-raw-toolbar > .badge:not(.d-none) {
            display: inline-flex; align-items: center; gap: 5px; padding: 0 8px;
        }
        #gpt-raw-note {
            flex: 1 1 0 !important; min-width: 150px; overflow: hidden; text-overflow: ellipsis;
            text-align: right; font-size: 11px; cursor: help;
        }
        #gpt-raw-error { margin: 0 8px 8px; font-size: 12px; }
        #gpt-raw-error:empty { display: none; }
        @media (max-width: 1199.98px) {
            #gpt-raw-note { flex: 1 0 100% !important; order: 1; white-space: normal; text-align: left; }
            #gpt-raw-csv { margin-left: auto; }
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'ChatGPT Ads Raw Data',
        'sub_title' => 'Ad account ' . $accountId,
    ])

    <div class="card shadow-sm mb-0">
        <div id="gpt-raw-toolbar" data-tcb-toolbar>
            <select id="gpt-raw-dataset" aria-label="Dataset" class="form-select form-select-sm">
                @foreach ($groups as $group => $options)
                    <optgroup label="{{ $group }}">
                        @foreach ($options as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <select id="gpt-raw-days" title="Date range" aria-label="Date range" class="form-select form-select-sm">
                <option value="7">7 days</option>
                <option value="30" selected>30 days</option>
                <option value="90">90 days</option>
            </select>
            <select id="gpt-raw-granularity" title="Period totals: one row each. Daily rows: one row per day." aria-label="Granularity" class="form-select form-select-sm">
                <option value="none" selected>Period totals</option>
                <option value="daily">Daily rows</option>
            </select>
            <input type="search" id="gpt-raw-search" class="form-control form-control-sm" placeholder="Search…" title="Search all columns" aria-label="Search all columns">
            <span class="badge bg-primary" id="gpt-raw-count">Rows 0</span>
            <span class="badge bg-info text-dark d-none" id="gpt-raw-totals"></span>
            <span class="text-muted" id="gpt-raw-note"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="gpt-raw-csv" title="Download CSV" aria-label="Download CSV"><i class="ri-download-2-line"></i> CSV</button>
            <button type="button" class="btn btn-sm btn-primary" id="gpt-raw-all" title="Download all data" aria-label="Download all data"><i class="ri-download-2-line"></i> All data</button>
        </div>
        <div class="alert alert-danger py-1 px-2" id="gpt-raw-error" role="alert"></div>
        <div class="card-body p-0">
            <div id="gpt-raw-table" style="height: calc(100vh - 270px); min-height: 320px;"></div>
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
                headerTooltip: key === 'ctr' ? 'CTR is a ratio: 0.0167 means 1.67%.' : false,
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
        const totals = sum('impressions').toLocaleString('en-US')
            + ' · Clicks ' + sum('clicks').toLocaleString('en-US')
            + ' · Spend $' + sum('spend').toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        badge.textContent = 'Impr. ' + totals;
        badge.title = 'Impressions ' + totals;
    }

    // Short text in the toolbar; the full explanation shows on hover.
    function showNote(text, detail) {
        const note = byId('note');
        note.textContent = text;
        note.title = detail || text;
        if (text) note.insertAdjacentHTML('afterbegin', '<i class="ri-information-line me-1"></i>');
    }

    function fitTable() {
        const top = byId('table').getBoundingClientRect().top + window.scrollY;
        table.setHeight(Math.max(320, Math.floor(window.innerHeight - top - 70)) + 'px');
    }

    function load() {
        const mine = ++requestNo;
        days.disabled = ![...dated, ...breakdowns, 'conversions'].includes(dataset.value);
        granularity.disabled = !dated.includes(dataset.value);
        byId('error').textContent = '';
        showNote('Loading…');
        table.alert('Loading…');

        fetchDataset(dataset.value)
            .then(function (res) {
                if (mine !== requestNo) return;
                const rows = res.data || [];
                table.clearFilter(true);
                table.setColumns(columnsFor(rows));
                table.setData(rows).then(applySearch);
                table.clearAlert();
                byId('error').textContent = res.message || '';
                if (res.message) {
                    showNote('');
                } else if (res.range) {
                    showNote(res.range.replace(/ \(.*\)$/, '') + (res.note ? '. ' + res.note : ''),
                        res.range + '. ' + (res.note || 'CTR is a ratio: 0.0167 means 1.67%.'));
                } else {
                    showNote('Current API values', 'Current values from the API.');
                }
                fitTable();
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
        const label = button.innerHTML;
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
        button.innerHTML = label;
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

    window.addEventListener('resize', fitTable);
    table.on('tableBuilt', function () { fitTable(); load(); });
    [dataset, days, granularity].forEach(el => el.addEventListener('change', load));
    search.addEventListener('input', applySearch);
    byId('all').addEventListener('click', downloadAll);
    byId('csv').addEventListener('click', () => table.download('csv', 'chatgpt_ads_' + dataset.value + '.csv'));
});
</script>
@endsection
