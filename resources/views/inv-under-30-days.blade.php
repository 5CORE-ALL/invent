@extends('layouts.vertical', ['title' => 'Inv<30 Days', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
<link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
<style>
    #inv30-table.tabulator { width: 100%; }
    #inv30-table .tabulator-header {
        background: linear-gradient(180deg, #eef3fb 0%, #e3ebf8 100%);
        border-bottom: 1px solid #c5d4ea;
    }
    #inv30-table .tabulator-header .tabulator-col {
        background: transparent;
        border-right: 1px solid #d7e0ef;
    }
    #inv30-table .tabulator-header .tabulator-col-content .tabulator-col-title {
        color: #1a3d7c;
        font-weight: 700;
        font-size: 0.9rem;
        text-align: center;
    }
    #inv30-table .tabulator-row .tabulator-cell {
        padding: 6px 8px;
        overflow: visible;
    }
    #inv30-table .tabulator-tableholder { overflow: auto !important; }
    #inv30-table .inv30-cell {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        min-height: 56px;
    }
    .inv30-product-img {
        width: 48px;
        height: 48px;
        object-fit: cover;
        border-radius: 6px;
        border: 1px solid #e5e7eb;
        background: #f8fafc;
        display: block;
    }
    .inv30-dil {
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 0.85rem;
    }
    .inv30-toolbar {
        display: flex;
        flex-wrap: nowrap;
        align-items: center;
        gap: .4rem;
        margin-bottom: .5rem;
    }
    .inv30-toolbar .form-control,
    .inv30-toolbar .btn,
    .inv30-toolbar .badge,
    .inv30-toolbar .input-group {
        flex: 0 0 auto;
    }
    .inv30-toolbar .badge {
        font-size: 12px;
        font-weight: 700;
        padding: .35rem .55rem;
    }
    .inv30-toolbar .input-group { width: 160px; }
    .inv30-dil--hot { background: #fee2e2; color: #b91c1c; }
    .inv30-dil--warm { background: #fef3c7; color: #b45309; }
</style>
@endsection

@section('content')
@include('layouts.shared.page-title', ['page_title' => 'Inv<30 Days', 'sub_title' => 'Inventory'])

<div class="row">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div class="inv30-toolbar">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="inv30Refresh" title="Refresh">
                        <i class="fas fa-rotate"></i>
                    </button>
                    <span class="badge bg-primary" id="inv30CountWrap" title="CP Master SKUs with INV &gt; 0 and DIL &gt; 100%, sorted by DIL highest to lowest. Days Exp = (INV ÷ OVL30) × 30. Rows currently shown.">Rows: <span id="inv30Count">0</span></span>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input type="text" id="inv30ParentSearch" class="form-control" placeholder="Parent" title="Search Parent">
                    </div>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input type="text" id="inv30SkuSearch" class="form-control" placeholder="SKU" title="Search SKU">
                    </div>
                </div>
                <div id="inv30-table"></div>
            </div>
        </div>
    </div>
</div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const dataUrl = @json(route('inv.under.30.days.data'));
    let table = null;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function fmtNum(v, decimals) {
        const n = Number(v);
        if (!Number.isFinite(n)) return '—';
        return Number.isInteger(n) ? String(n) : n.toFixed(decimals || 2).replace(/\.?0+$/, '');
    }

    let allRows = [];

    function rowPasses(data) {
        const skuQ = (document.getElementById('inv30SkuSearch').value || '').trim().toLowerCase();
        const parentQ = (document.getElementById('inv30ParentSearch').value || '').trim().toLowerCase();
        if (!(Number(data.inv) > 0)) return false;
        if (!(Number(data.dil) > 100)) return false;
        if (skuQ && !String(data.sku || '').toLowerCase().includes(skuQ)) return false;
        if (parentQ && !String(data.parent || '').toLowerCase().includes(parentQ)) return false;
        return true;
    }

    function updateCount() {
        const n = allRows.filter(rowPasses).length;
        document.getElementById('inv30Count').textContent = n.toLocaleString();
    }

    function applyFilters() {
        if (!table) return;
        table.setFilter(rowPasses);
        updateCount();
    }

    table = new Tabulator('#inv30-table', {
        ajaxURL: dataUrl,
        ajaxResponse: function (url, params, response) {
            allRows = Array.isArray(response?.data) ? response.data : [];
            updateCount();
            return allRows;
        },
        layout: 'fitColumns',
        height: 'calc(100vh - 160px)',
        pagination: true,
        paginationSize: 50,
        paginationSizeSelector: [25, 50, 100, 200, true],
        placeholder: 'No SKUs with INV > 0 and DIL > 100%',
        initialSort: [{ column: 'dil', dir: 'desc' }],
        initialFilter: rowPasses,
        columns: [
            {
                title: 'Image',
                field: 'image',
                width: 90,
                hozAlign: 'center',
                headerHozAlign: 'center',
                headerSort: false,
                formatter: function (cell) {
                    const src = cell.getValue();
                    if (!src) return '<div class="inv30-cell"><span class="text-muted">—</span></div>';
                    return `<div class="inv30-cell"><img src="${escapeHtml(src)}" class="inv30-product-img" alt="SKU" loading="lazy" onerror="this.outerHTML='<span class=\\'text-muted\\'>—</span>'"></div>`;
                },
            },
            {
                title: 'Parent',
                field: 'parent',
                minWidth: 140,
                widthGrow: 1,
                headerFilter: 'input',
                formatter: function (cell) {
                    const v = String(cell.getValue() || '').trim();
                    return v ? escapeHtml(v) : '<span class="text-muted">—</span>';
                },
            },
            {
                title: 'SKU',
                field: 'sku',
                minWidth: 220,
                widthGrow: 2,
                headerFilter: 'input',
                formatter: function (cell) {
                    return `<span class="fw-semibold">${escapeHtml(cell.getValue())}</span>`;
                },
            },
            {
                title: 'INV',
                field: 'inv',
                width: 100,
                hozAlign: 'right',
                headerHozAlign: 'center',
                sorter: 'number',
                formatter: function (cell) {
                    return fmtNum(cell.getValue());
                },
            },
            {
                title: 'OVL30',
                field: 'ovl30',
                width: 100,
                hozAlign: 'right',
                headerHozAlign: 'center',
                sorter: 'number',
                formatter: function (cell) {
                    return fmtNum(cell.getValue());
                },
            },
            {
                title: 'DIL',
                field: 'dil',
                width: 110,
                hozAlign: 'center',
                headerHozAlign: 'center',
                sorter: 'number',
                formatter: function (cell) {
                    const v = cell.getValue();
                    if (v === null || v === undefined) return '<span class="text-muted">—</span>';
                    const n = Number(v);
                    const cls = n >= 200 ? 'inv30-dil--hot' : 'inv30-dil--warm';
                    return `<span class="inv30-dil ${cls}">${n}%</span>`;
                },
            },
            {
                title: 'Days Exp',
                field: 'days_exp',
                width: 110,
                hozAlign: 'right',
                headerHozAlign: 'center',
                sorter: 'number',
                formatter: function (cell) {
                    const v = cell.getValue();
                    return (v === null || v === undefined) ? '—' : String(Math.round(Number(v)));
                },
            },
        ],
    });

    table.on('dataFiltered', updateCount);

    let searchTimer = null;
    function onSearchInput() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 200);
    }
    document.getElementById('inv30SkuSearch').addEventListener('input', onSearchInput);
    document.getElementById('inv30ParentSearch').addEventListener('input', onSearchInput);
    document.getElementById('inv30Refresh').addEventListener('click', function () {
        if (table) table.replaceData();
    });
});
</script>
@endsection
