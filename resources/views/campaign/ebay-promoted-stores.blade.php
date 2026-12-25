@extends('layouts.vertical', ['title' => 'eBay Promoted Stores — Raw Data', 'mode' => '', 'demo' => ''])

@section('content')
<div class="container-fluid px-2 py-1">

    <div id="eps-toolbar">
        <span class="badge bg-primary" id="eps-rows">Loading…</span>
        <span class="badge bg-success" id="eps-spend">Spend $0.00</span>
        <span class="badge bg-info text-dark" id="eps-clicks">Clicks 0</span>
        <span class="badge bg-secondary" id="eps-cpc">CPC $0.00</span>
        <span class="badge bg-dark" id="eps-campaigns">Campaigns 0</span>
        <select id="eps-account" class="form-select form-select-sm">
            <option value="">All accounts</option>
            <option value="ebay1">eBay 1</option>
            <option value="ebay2">eBay 2</option>
            <option value="ebay3">eBay 3</option>
        </select>
        <label class="small text-muted mb-0" for="eps-from">Click date</label>
        <input type="date" id="eps-from" class="form-control form-control-sm">
        <input type="date" id="eps-to" class="form-control form-control-sm" aria-label="Click date to">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="eps-clear">Clear</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="eps-csv"><i class="fas fa-download me-1"></i>CSV</button>
        <button type="button" class="btn btn-sm btn-primary" id="eps-fetch" title="Read the last 30 days of charges from eBay 1, 2 and 3">
            <i class="fas fa-sync me-1"></i>Fetch from eBay
        </button>
        <span class="text-muted small" id="eps-status"></span>
    </div>

    <div id="eps-table"></div>
</div>

@include('partials.tabulator-column-box-auto')
@endsection

@section('css')
<link rel="stylesheet" href="https://unpkg.com/tabulator-tables@6.2.1/dist/css/tabulator_bootstrap5.min.css">
<style>
    #eps-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .35rem; }
    #eps-toolbar .form-select, #eps-toolbar .form-control, #eps-toolbar .btn { height: 31px; font-size: 12px; width: auto; }
    #eps-toolbar .badge { font-size: 12px; }
    #eps-table.tabulator .tabulator-header,
    #eps-table .tabulator-header .tabulator-col,
    #eps-table .tabulator-header .tabulator-col .tabulator-col-content,
    #eps-table .tabulator-header .tabulator-col.tabulator-sortable:hover,
    #eps-table .tabulator-header .tabulator-col.tabulator-sortable.tabulator-col-sorter-element:hover {
        background: #0d6efd !important;
        color: #fff !important;
    }
    #eps-table .tabulator-header .tabulator-col-content,
    #eps-table .tabulator-header .tabulator-col-title-holder {
        text-align: center !important;
    }
    #eps-table .tabulator-header .tabulator-col-title {
        color: #fff !important;
        text-align: center !important;
        font-weight: 600;
        width: 100%;
    }
    #eps-table .tabulator-header .tabulator-col .tabulator-col-sorter .tabulator-arrow {
        border-bottom-color: #fff !important;
        border-top-color: #fff !important;
    }
    #eps-table .tabulator-header .tabulator-header-filter input {
        text-align: center;
    }
    #eps-table .tabulator-cell,
    #eps-table .tabulator-footer .tabulator-cell,
    #eps-table .tabulator-calcs-holder .tabulator-cell {
        text-align: center !important;
    }
</style>
@endsection

@section('script-after-vite')
<script src="https://unpkg.com/tabulator-tables@6.2.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    const urls = {
        data: @json(route('ebay.promoted.stores.data', [], false)),
        fetch: @json(route('ebay.promoted.stores.fetch', [], false)),
        name: @json(route('ebay.promoted.stores.campaign.name', [], false)),
    };
    const headers = { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json', 'Content-Type': 'application/json' };
    const byId = (id) => document.getElementById(id);
    const money = (v) => '$' + Number(v || 0).toFixed(2);
    const moneyCell = (cell) => {
        const v = cell.getValue();
        return v === null || v === undefined || v === '' ? '' : money(v);
    };
    const text = (title, field, extra) => Object.assign({ title, field, headerFilter: 'input', hozAlign: 'center', headerHozAlign: 'center' }, extra || {});

    const baseColumns = [
        text('Account', 'account'),
        text('Charged at (IST)', 'charged_at'),
        text('Click date', 'click_date'),
        text('Campaign ID', 'campaign_id'),
        text('Campaign name', 'campaign_name', { editor: 'input', minWidth: 200, cssClass: 'bg-light' }),
        { title: 'Clicks', field: 'clicks', hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', bottomCalc: 'sum' },
        { title: 'Avg CPC', field: 'avg_cpc', hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', formatter: moneyCell },
        { title: 'Amount', field: 'amount', hozAlign: 'center', headerHozAlign: 'center', sorter: 'number', formatter: moneyCell, bottomCalc: 'sum', bottomCalcFormatter: moneyCell },
    ];

    let rawKeys = [];
    const table = new Tabulator('#eps-table', {
        columns: baseColumns,
        columnDefaults: { hozAlign: 'center', headerHozAlign: 'center' },
        layout: 'fitDataStretch',
        height: 'calc(100vh - 230px)',
        pagination: true,
        paginationSize: 100,
        paginationSizeSelector: [50, 100, 500, true],
        placeholder: 'No Promoted Stores charges saved yet. Click "Fetch from eBay".',
    });

    function updateBadges(rows) {
        let spend = 0, clicks = 0;
        const campaigns = new Set();
        rows.forEach((r) => {
            spend += Number(r.amount || 0);
            clicks += Number(r.clicks || 0);
            if (r.campaign_id) campaigns.add(r.campaign_id);
        });
        byId('eps-rows').textContent = rows.length.toLocaleString() + ' rows';
        byId('eps-spend').textContent = 'Spend ' + money(spend);
        byId('eps-clicks').textContent = 'Clicks ' + clicks.toLocaleString();
        byId('eps-cpc').textContent = 'CPC ' + money(clicks ? spend / clicks : 0);
        byId('eps-campaigns').textContent = 'Campaigns ' + campaigns.size;
    }

    table.on('dataFiltered', (filters, rows) => updateBadges(rows.map((r) => r.getData())));

    function applyFilters() {
        const account = byId('eps-account').value;
        const from = byId('eps-from').value;
        const to = byId('eps-to').value;
        table.setFilter((r) => {
            if (account && r.account !== account) return false;
            if (from && (!r.click_date || r.click_date < from)) return false;
            if (to && (!r.click_date || r.click_date > to)) return false;
            return true;
        });
    }

    async function load() {
        try {
            const response = await fetch(urls.data, { headers });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const json = await response.json();

            // Every field eBay returned gets its own column; rebuild only when the set of fields changes.
            if (json.raw_keys.join() !== rawKeys.join()) {
                rawKeys = json.raw_keys;
                await table.setColumns(baseColumns.concat(rawKeys.map((key) => text('eBay: ' + key, 'raw.' + key, { maxWidth: 420 }))));
            }
            await table.replaceData(json.data);
            applyFilters();
            byId('eps-status').textContent = json.last_fetched ? 'Last fetched: ' + json.last_fetched : '';
        } catch (e) {
            byId('eps-rows').textContent = 'Error';
            byId('eps-status').textContent = 'Could not load data: ' + e.message;
        }
    }

    table.on('cellEdited', async (cell) => {
        if (cell.getField() !== 'campaign_name') return;
        const campaignId = cell.getRow().getData().campaign_id;
        if (!campaignId) return;
        try {
            const response = await fetch(urls.name, {
                method: 'POST', headers,
                body: JSON.stringify({ campaign_id: campaignId, name: cell.getValue() || '' }),
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const saved = (await response.json()).name;
            table.getRows()
                .filter((row) => row.getData().campaign_id === campaignId)
                .forEach((row) => row.update({ campaign_name: saved }));
        } catch (e) {
            cell.restoreOldValue();
            alert('Campaign name was not saved: ' + e.message);
        }
    });

    byId('eps-fetch').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        byId('eps-status').textContent = 'Reading eBay…';
        try {
            const response = await fetch(urls.fetch, { method: 'POST', headers });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const json = await response.json();
            await load();
            const errors = Object.entries(json.errors || {}).map(([account, message]) => account + ': ' + message);
            if (errors.length) byId('eps-status').textContent = 'Failed — ' + errors.join(' | ');
        } catch (e) {
            byId('eps-status').textContent = 'Fetch failed: ' + e.message;
        } finally {
            button.disabled = false;
        }
    });

    ['eps-account', 'eps-from', 'eps-to'].forEach((id) => byId(id).addEventListener('change', applyFilters));
    byId('eps-clear').addEventListener('click', () => {
        ['eps-account', 'eps-from', 'eps-to'].forEach((id) => { byId(id).value = ''; });
        table.clearHeaderFilter();
        applyFilters();
    });
    byId('eps-csv').addEventListener('click', () => table.download('csv', 'ebay_promoted_stores.csv'));

    table.on('tableBuilt', load);
})();
</script>
@endsection
