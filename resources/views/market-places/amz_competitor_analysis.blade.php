@extends('layouts.vertical', ['title' => 'Amz Competitor Analysis', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        #aca-wrap .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 13px; }
        #aca-wrap .tabulator .tabulator-header { background: #1a56b7 !important; border-bottom: none; color: #fff !important; }
        #aca-wrap .tabulator .tabulator-header .tabulator-col {
            background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%) !important;
            color: #fff !important;
            border-right: 1px solid rgba(255, 255, 255, 0.12);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
            vertical-align: middle;
        }
        #aca-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover {
            background: linear-gradient(135deg, #1a56b7 0%, #0a3d8f 100%) !important;
            color: #fff !important;
        }
        #aca-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="status"] { background: #284a9e !important; }
        #aca-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="status"]:hover { background: #3257b0 !important; }
        #aca-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content { padding: 8px 6px; }
        #aca-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title { color: #fff !important; }
        #aca-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-sorter .tabulator-arrow {
            border-bottom-color: rgba(255, 255, 255, 0.7);
        }
        #aca-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="descending"] .tabulator-col-content .tabulator-col-sorter .tabulator-arrow {
            border-top-color: #fff;
            border-bottom-color: transparent;
        }
        #aca-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="ascending"] .tabulator-col-content .tabulator-col-sorter .tabulator-arrow {
            border-bottom-color: #fff;
        }
        #aca-wrap .aca-filter {
            width: 100%;
            margin-top: 4px;
            padding: 3px 4px;
            font-size: 11px;
            font-weight: 500;
            text-transform: none;
            letter-spacing: 0;
            color: #333;
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        #aca-wrap .aca-filter.is-on { background: #fecaca; color: #b91c1c; border-color: #ef4444; }
        #aca-wrap [tabulator-field="status"] .aca-filter:not(.is-on) {
            color: #fff;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.35);
            border-radius: 8px;
            font-weight: 600;
        }
        #aca-wrap .aca-filter option { color: #212529; background: #fff; }
        #aca-wrap .tabulator-row .tabulator-cell {
            padding: 4px 8px;
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
        }
        #aca-wrap .tabulator-row .tabulator-cell[style*="text-align: center"] { justify-content: center; }
        #aca-wrap .tabulator-row.tabulator-row-odd,
        #aca-wrap .tabulator-row.tabulator-row-even { background-color: #fff; }
        #aca-wrap .tabulator-row.aca-parent,
        #aca-wrap .tabulator-row.aca-parent .tabulator-cell { background: #fffef2; font-weight: 600; }
        #aca-wrap .tabulator-row.tabulator-selected,
        #aca-wrap .tabulator-row.tabulator-selected .tabulator-cell { background: #e7f1ff; }
        #aca-wrap .tabulator-row.tabulator-selectable:hover { cursor: default; }
        .aca-thumb { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }
        .aca-missing {
            display: inline-block; color: #dc3545; font-weight: bold; font-size: 12px;
            background: #ffebee; padding: 2px 8px; border-radius: 4px; border: 1px solid #dc3545;
        }
        .aca-sku { color: #0a3d91; font-weight: 600; text-decoration: none; }
        .aca-sku-nourl { color: #dc3545; font-weight: 600; }
        .aca-copy { background: none; border: none; padding: 0 0 0 5px; color: #adb5bd; cursor: pointer; font-size: 11px; }
        .aca-copy:hover { color: #0d6efd; }
        .aca-status { display: inline-flex; align-items: center; gap: 8px; color: #4a5568; font-weight: 500; }
        .aca-marble {
            display: inline-block; width: 14px; height: 14px; border-radius: 50%; flex-shrink: 0;
            box-shadow: inset 2px 2px 4px rgba(255, 255, 255, 0.55), inset -2px -3px 5px rgba(0, 0, 0, 0.35);
        }
        .aca-marble--active { background: radial-gradient(circle at 32% 28%, #bbf7d0, #22c55e 42%, #14532d); }
        .aca-marble--inactive, .aca-marble--dc { background: radial-gradient(circle at 32% 28%, #fecaca, #ef4444 42%, #7f1d1d); }
        .aca-marble--upcoming { background: radial-gradient(circle at 32% 28%, #fffef2, #eab308 45%, #713f12); }
        .aca-marble--2bdc { background: radial-gradient(circle at 32% 28%, #bfdbfe, #2563eb 45%, #1e3a8a); }
        .aca-marble--muted { background: radial-gradient(circle at 32% 28%, #e5e7eb, #9ca3af 45%, #374151); }
        .aca-dil { font-weight: 700; font-size: 0.95rem; }
        .aca-lmp { font-weight: 600; text-decoration: none; }
        .aca-lmp:hover { text-decoration: underline; }
        .aca-na { display: inline-flex; align-items: center; gap: 4px; width: 100%; }
        .aca-na-select {
            flex: 1; min-width: 0; padding: 2px 3px; font-size: 12px; color: #6c757d;
            background: #fff; border: 1px solid #ced4da; border-radius: 4px; cursor: pointer;
        }
        .aca-na-select option { color: #212529; background: #fff; }
        .aca-na-select.is-no_competitor { color: #0a3d91; background: #e7f1ff; border-color: #9ec5fe; font-weight: 600; }
        .aca-na-select.is-pending { color: #8a5a00; background: #fff3cd; border-color: #ffda6a; font-weight: 600; }
        .aca-na-select.is-nr { color: #b02a37; background: #f8d7da; border-color: #f1aeb5; font-weight: 600; }
        .aca-na-add { color: #0d6efd; font-size: 11px; flex-shrink: 0; }
        #aca-toolbar .form-control { max-width: 220px; }
        #aca-default-menu { min-width: 230px; padding: 8px; }
        #aca-default-menu .aca-default-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 4px 6px; }
        #aca-default-menu .aca-default-row > span { font-weight: 600; font-size: 13px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Amz Competitor Analysis',
        'sub_title' => "LMP's Master",
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body" id="aca-wrap">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2" id="aca-toolbar">
                        <input type="search" id="aca-parent-search" class="form-control form-control-sm" placeholder="Search Parent" aria-label="Search Parent">
                        <input type="search" id="aca-sku-search" class="form-control form-control-sm" placeholder="Search SKU" aria-label="Search SKU">
                        <div class="d-flex align-items-center gap-1">
                            <span class="small fw-semibold text-muted">Row Filter</span>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Row Filter" id="aca-row-filter">
                                <button type="button" class="btn btn-outline-primary" data-rows="sku" aria-pressed="false" title="Show only SKU rows">SKU</button>
                                <button type="button" class="btn btn-outline-primary" data-rows="parent" aria-pressed="false" title="Show only Parent rows">Parent</button>
                                <button type="button" class="btn btn-outline-primary active" data-rows="all" aria-pressed="true" title="Show SKU and Parent rows">ALL</button>
                            </div>
                        </div>
                        <span class="badge bg-success" id="aca-total" title="SKUs from the Active tab of Product Master">Active SKUs: —</span>
                        <span class="badge bg-primary" id="aca-selected">Selected: 0</span>
                        <div class="dropdown">
                            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" id="aca-default-btn"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                title="Choose the order this page opens in. Saved for your account.">
                                <span id="aca-default-label">Default</span>
                            </button>
                            <div class="dropdown-menu" id="aca-default-menu" aria-labelledby="aca-default-btn">
                                @foreach (['rank' => ['Ovl Rank', 'Ovl Rank'], 'price' => ['Price', 'LMP price'], 'sold' => ['Sold', 'L30 sold']] as $key => [$label, $tip])
                                    <div class="aca-default-row">
                                        <span title="{{ $tip }}">{{ $label }}</span>
                                        <div class="btn-group btn-group-sm" role="group" aria-label="{{ $label }} order">
                                            <button type="button" class="btn btn-outline-primary" data-by="{{ $key }}" data-dir="high" title="{{ $key === 'rank' ? 'Ovl Rank: No. 1 first' : $tip . ': high to low' }}">High</button>
                                            <button type="button" class="btn btn-outline-primary" data-by="{{ $key }}" data-dir="low" title="{{ $key === 'rank' ? 'Ovl Rank: lowest rank first' : $tip . ': low to high' }}">Low</button>
                                        </div>
                                    </div>
                                @endforeach
                                <div class="dropdown-divider"></div>
                                <button type="button" class="dropdown-item" data-by="" data-dir="">Off</button>
                                <div class="small text-muted px-2 pt-1" id="aca-default-msg" role="status"></div>
                            </div>
                        </div>
                        <span class="text-muted small ms-auto" id="aca-refreshed"></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="aca-refresh"><i class="fas fa-rotate"></i> Refresh</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="aca-export" title="Export selected rows, or all filtered rows when none are selected"><i class="fas fa-file-export"></i> Export</button>
                    </div>
                    <div id="aca-table"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            const DATA_URL = @json(route('amz.competitor.analysis.data'));
            const AMZ_URL = @json(route('amazon.tabulator.view'));
            const MISSING = '<span class="aca-missing" title="Missing Data">M</span>';
            const LMP_STATUS_URL = @json(route('amz.competitor.analysis.lmp-status'));
            const LMP_STATUSES = Object.entries(@json($lmpStatuses));

            function esc(s) {
                if (s == null) return '';
                return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            }

            function isMissing(v) {
                if (v === null || v === undefined) return true;
                const s = String(v).trim();
                return s === '' || s === '-' || s === 'null' || s === 'undefined';
            }

            function statusInfo(raw) {
                const s = String(raw || '').trim();
                const lower = s.toLowerCase();
                const known = { active: 'Active', inactive: 'Inactive', dc: 'DC', upcoming: 'Coming', '2bdc': '2BDC' };
                return known[lower] ? { label: known[lower], mod: lower } : { label: s, mod: 'muted' };
            }

            function dilColor(pct) {
                if (pct < 25) return '#dc3545';
                if (pct < 50) return '#1b5e20';
                return '#ad1457';
            }

            let rowMode = 'all';

            // Column filters skip parent rows unless only parents are being shown.
            function skipParent(row) {
                return !!row.is_parent_summary && rowMode !== 'parent';
            }

            function selectFilter(label, options, initial) {
                return function (cell, onRendered, success) {
                    const select = document.createElement('select');
                    select.className = 'aca-filter';
                    select.setAttribute('aria-label', label + ' filter');
                    [['', 'All']].concat(options).forEach(function (o) {
                        const opt = document.createElement('option');
                        opt.value = o[0];
                        opt.textContent = o[1];
                        select.appendChild(opt);
                    });
                    if (initial) {
                        select.value = initial;
                        select.classList.add('is-on');
                    }
                    select.addEventListener('click', function (e) { e.stopPropagation(); });
                    select.addEventListener('change', function () {
                        select.classList.toggle('is-on', select.value !== '');
                        success(select.value);
                    });
                    return select;
                };
            }

            function numberSorter(a, b, aRow, bRow, column, dir) {
                const av = parseFloat(a), bv = parseFloat(b);
                const aOk = isFinite(av), bOk = isFinite(bv);
                if (!aOk && !bOk) return 0;
                if (!aOk) return dir === 'asc' ? 1 : -1;
                if (!bOk) return dir === 'asc' ? -1 : 1;
                return av - bv;
            }

            function lmpHref(sku) {
                return esc(AMZ_URL + '?lmp_sku=' + encodeURIComponent(sku || ''));
            }

            function lmpCell(cell) {
                const row = cell.getRow().getData();
                const lmp = parseFloat(row.lmp_price) || 0;

                if (row.is_parent_summary) {
                    const n = row.lmp_child_count || 0;
                    if (!(lmp > 0) || !n) {
                        return '<span class="text-muted" title="No child LMP values" style="font-size:11px;font-weight:600;">—</span>';
                    }
                    const tip = 'AVG LMP of ' + n + ' child SKU' + (n === 1 ? '' : 's') + ': $' + lmp.toFixed(2);
                    return '<span style="color:#0d6efd;font-weight:700;font-size:13px;" title="' + tip + '">$' + lmp.toFixed(2) + '</span>';
                }

                const total = row.lmp_entries_total || 0;
                const link = 'href="' + lmpHref(row.sku) + '" target="_blank" rel="noopener noreferrer" class="aca-lmp"';
                const countLink = '<a ' + link + ' title="View ' + total + ' competitor' + (total === 1 ? '' : 's')
                    + '" style="color:#007bff;">(' + total + ')</a>';

                if (lmp > 0) {
                    const amz = parseFloat(row.price) || 0;
                    const color = lmp < amz ? '#dc3545' : '#28a745';
                    const tip = amz > 0 ? 'Amz Price $' + amz.toFixed(2) + ' — open LMP competitors' : 'Open LMP competitors';
                    return '<span><a ' + link + ' title="' + tip + '" style="color:' + color + ';">$' + lmp.toFixed(2) + '</a>'
                        + (total > 0 ? ' ' + countLink : '') + '</span>';
                }
                if (total > 0) return countLink;
                const status = row.lmp_status || '';
                const options = [['', 'N/A']].concat(LMP_STATUSES).map(function (o) {
                    return '<option value="' + o[0] + '"' + (o[0] === status ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
                }).join('');
                return '<span class="aca-na"><select class="aca-na-select' + (status ? ' is-' + status : '') + '" data-id="' + row.id + '"'
                    + ' aria-label="LMP status for ' + esc(row.sku) + '">' + options + '</select>'
                    + '<a ' + link + ' title="Add LMP competitors"><i class="fas fa-plus aca-na-add"></i></a></span>';
            }

            const parentSearch = document.getElementById('aca-parent-search');
            const skuSearch = document.getElementById('aca-sku-search');
            const totalEl = document.getElementById('aca-total');
            const selectedEl = document.getElementById('aca-selected');
            const refreshedEl = document.getElementById('aca-refreshed');

            const DEFAULT_URL = @json(route('amz.competitor.analysis.default'));
            const DEFAULT_FIELDS = { rank: ['rank', 'Ovl Rank'], price: ['lmp_price', 'Price'], sold: ['l30', 'Sold'] };
            let savedDefault = @json($defaultSort);
            if (savedDefault && !DEFAULT_FIELDS[savedDefault.by]) savedDefault = null;

            function sortFor(pref) {
                if (!pref) return [];
                // Rank 1 is the highest rank, so High lists the smallest rank number first.
                const descending = (pref.dir === 'high') !== (pref.by === 'rank');
                return [{ column: DEFAULT_FIELDS[pref.by][0], dir: descending ? 'desc' : 'asc' }];
            }

            const table = new Tabulator('#aca-table', {
                index: 'id',
                height: 'calc(100vh - 190px)',
                layout: 'fitColumns',
                headerSortTristate: true,
                columnDefaults: { resizable: true, headerHozAlign: 'center' },
                placeholder: 'Loading…',
                selectableRows: 'highlight',
                initialHeaderFilter: [{ field: 'inv', value: 'positive' }],
                rowFormatter: function (row) {
                    row.getElement().classList.toggle('aca-parent', !!row.getData().is_parent_summary);
                },
                columns: [
                    {
                        title: '',
                        formatter: 'rowSelection',
                        titleFormatter: 'rowSelection',
                        titleFormatterParams: { rowRange: 'active' },
                        hozAlign: 'center',
                        headerSort: false,
                        width: 44,
                        download: false,
                    },
                    {
                        title: 'IMG',
                        field: 'image',
                        hozAlign: 'center',
                        width: 84,
                        headerFilter: selectFilter('IMG', [['missing', 'Missing']]),
                        headerFilterFunc: function (v, value, row) { return !skipParent(row) && isMissing(value); },
                        formatter: function (cell) {
                            const url = cell.getValue();
                            if (isMissing(url)) return cell.getRow().getData().is_parent_summary ? '-' : MISSING;
                            return '<img class="aca-thumb" src="' + esc(url) + '" alt="" loading="lazy">';
                        },
                    },
                    {
                        title: 'PARENT',
                        field: 'parent',
                        minWidth: 140,
                        widthGrow: 2,
                        sorter: 'string',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (isMissing(v)) return cell.getRow().getData().is_parent_summary ? '-' : MISSING;
                            return esc(v);
                        },
                    },
                    {
                        title: 'SKU',
                        field: 'sku',
                        minWidth: 200,
                        widthGrow: 3,
                        sorter: 'string',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const sku = cell.getValue();
                            if (isMissing(sku)) return MISSING;
                            const text = esc(sku);
                            let html = text;
                            if (!row.is_parent_summary) {
                                html = row.sku_url
                                    ? '<a class="aca-sku" href="' + esc(row.sku_url) + '" target="_blank" rel="noopener noreferrer">' + text + '</a>'
                                    : '<span class="aca-sku-nourl">' + text + '</span>';
                            }
                            return html + '<button type="button" class="aca-copy" title="Copy SKU" data-sku="' + text + '"><i class="fas fa-copy"></i></button>';
                        },
                    },
                    {
                        title: 'STATUS',
                        field: 'status',
                        visible: false,
                        hozAlign: 'center',
                        width: 120,
                        sorter: 'string',
                        headerFilter: selectFilter('STATUS', [
                            ['missing', 'Missing'], ['active', 'Active'], ['inactive', 'Inactive'], ['2bdc', '2BDC'],
                        ]),
                        headerFilterFunc: function (v, value, row) {
                            if (v === 'missing') return !skipParent(row) && isMissing(value);
                            return String(value || '').trim().toLowerCase() === v;
                        },
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (isMissing(v)) return cell.getRow().getData().is_parent_summary ? '-' : MISSING;
                            const s = statusInfo(v);
                            return '<span class="aca-status"><span class="aca-marble aca-marble--' + s.mod + '" title="' + esc(v) + '"></span>' + esc(s.label) + '</span>';
                        },
                    },
                    {
                        title: 'INV',
                        field: 'inv',
                        hozAlign: 'center',
                        width: 90,
                        sorter: numberSorter,
                        headerFilter: selectFilter('INV', [['zero', '0'], ['positive', 'Inv > 0']], 'positive'),
                        headerFilterFunc: function (v, value, row) {
                            if (skipParent(row)) return false;
                            return v === 'positive' ? Number(value) > 0 : Number(value) === 0;
                        },
                    },
                    {
                        title: 'L30',
                        field: 'l30',
                        hozAlign: 'center',
                        width: 90,
                        sorter: numberSorter,
                        headerFilter: selectFilter('L30', [['missing', 'Missing']]),
                        headerFilterFunc: function (v, value, row) {
                            return !skipParent(row) && (value === null || value === undefined || value === '' || isNaN(parseFloat(value)));
                        },
                    },
                    {
                        title: 'DIL',
                        field: 'dil',
                        hozAlign: 'center',
                        width: 90,
                        sorter: numberSorter,
                        headerTooltip: 'L30 ÷ INV × 100',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined) return '-';
                            return '<span class="aca-dil" style="color:' + dilColor(v) + ';">' + Math.round(v) + '%</span>';
                        },
                    },
                    {
                        title: 'LMP',
                        field: 'lmp_price',
                        hozAlign: 'center',
                        width: 140,
                        sorter: numberSorter,
                        headerTooltip: 'Lowest landed Amazon competitor price (same as Amz Analytics)',
                        headerFilter: selectFilter('LMP', [['has', 'Has LMP'], ['missing', 'Missing'], ['na', 'N/A']].concat(LMP_STATUSES)),
                        headerFilterFunc: function (v, value, row) {
                            if (skipParent(row)) return false;
                            const has = parseFloat(value) > 0;
                            if (v === 'has') return has;
                            if (v === 'missing') return !has;
                            if (has || row.is_parent_summary || (row.lmp_entries_total || 0) > 0) return false;
                            return (row.lmp_status || 'na') === v;
                        },
                        formatter: lmpCell,
                        accessorDownload: function (value, row) {
                            if (row.is_parent_summary || parseFloat(value) > 0 || (row.lmp_entries_total || 0) > 0 || !row.lmp_status) return value;
                            const found = LMP_STATUSES.find(function (o) { return o[0] === row.lmp_status; });
                            return found ? found[1] : value;
                        },
                    },
                    {
                        title: 'OVL RANK',
                        field: 'rank',
                        hozAlign: 'center',
                        width: 110,
                        sorter: numberSorter,
                        headerTooltip: 'Rank/5C of 5 Core in the LMP competitor view. 1 is the best.',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const v = cell.getValue();
                            if (v === null || v === undefined) return '<span style="color:#999;">—</span>';
                            if (row.is_parent_summary) {
                                const n = row.rank_child_count || 0;
                                return '<span style="color:#0d6efd;font-weight:700;" title="AVG Ovl Rank of ' + n + ' child SKU'
                                    + (n === 1 ? '' : 's') + '">' + v + '</span>';
                            }
                            const tip = 'Ovl Rank ' + v + ' of ' + row.rank_of + ' — Amazon Best Sellers Rank #'
                                + Number(row.sales_rank).toLocaleString();
                            return '<a href="' + lmpHref(row.sku) + '" target="_blank" rel="noopener noreferrer" class="aca-lmp"'
                                + ' title="' + tip + '" style="color:#212529;font-weight:700;">' + v + '</a>';
                        },
                    },
                    {
                        title: 'PRICE RANK',
                        field: 'price_rank',
                        hozAlign: 'center',
                        width: 120,
                        sorter: numberSorter,
                        headerTooltip: '5 Core price rank in the LMP competitor view. 1 is the lowest price.',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const v = cell.getValue();
                            if (v === null || v === undefined) return '<span style="color:#999;">—</span>';
                            if (row.is_parent_summary) {
                                const n = row.price_rank_child_count || 0;
                                return '<span style="color:#0d6efd;font-weight:700;" title="AVG Price Rank of ' + n + ' child SKU'
                                    + (n === 1 ? '' : 's') + '">' + v + '</span>';
                            }
                            const tip = 'Price Rank ' + v + ' of ' + row.price_rank_of + ' — 5 Core price $'
                                + Number(row.price_rank_price).toFixed(2);
                            return '<a href="' + lmpHref(row.sku) + '" target="_blank" rel="noopener noreferrer" class="aca-lmp"'
                                + ' title="' + tip + '" style="color:#212529;font-weight:700;">' + v + '</a>';
                        },
                    },
                    {
                        title: 'SOLD RANK',
                        field: 'sold_rank',
                        hozAlign: 'center',
                        width: 120,
                        sorter: numberSorter,
                        headerTooltip: '5 Core sold rank in the LMP competitor view (Units 30d). 1 is the highest sold.',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const v = cell.getValue();
                            if (v === null || v === undefined) return '<span style="color:#999;">—</span>';
                            if (row.is_parent_summary) {
                                const n = row.sold_rank_child_count || 0;
                                return '<span style="color:#0d6efd;font-weight:700;" title="AVG Sold Rank of ' + n + ' child SKU'
                                    + (n === 1 ? '' : 's') + '">' + v + '</span>';
                            }
                            const tip = 'Sold Rank ' + v + ' of ' + row.sold_rank_of + ' — 5 Core sold '
                                + Number(row.sold_rank_units).toLocaleString() + ' units (30d)';
                            return '<a href="' + lmpHref(row.sku) + '" target="_blank" rel="noopener noreferrer" class="aca-lmp"'
                                + ' title="' + tip + '" style="color:#212529;font-weight:700;">' + v + '</a>';
                        },
                    },
                    {
                        title: 'REVIEW RANK',
                        field: 'review_rank',
                        hozAlign: 'center',
                        width: 145,
                        sorter: numberSorter,
                        headerTooltip: '5 Core review rank in the LMP competitor view. 1 is the most reviews.',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const v = cell.getValue();
                            if (v === null || v === undefined) return '<span style="color:#999;">—</span>';
                            if (row.is_parent_summary) {
                                const n = row.review_rank_child_count || 0;
                                return '<span style="color:#0d6efd;font-weight:700;" title="AVG Review Rank of ' + n + ' child SKU'
                                    + (n === 1 ? '' : 's') + '">' + v + '</span>';
                            }
                            const tip = 'Review Rank ' + v + ' of ' + row.review_rank_of + ' — 5 Core has '
                                + Number(row.review_rank_count).toLocaleString() + ' reviews';
                            return '<a href="' + lmpHref(row.sku) + '" target="_blank" rel="noopener noreferrer" class="aca-lmp"'
                                + ' title="' + tip + '" style="color:#212529;font-weight:700;">' + v + '</a>';
                        },
                    },
                ],
            });

            function norm(s) {
                return String(s || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim().toLowerCase();
            }

            function applySearch() {
                const p = norm(parentSearch.value);
                const s = norm(skuSearch.value);
                const mode = rowMode;
                if (!p && !s && mode === 'all') {
                    table.clearFilter();
                    return;
                }
                table.setFilter(function (row) {
                    if (mode === 'sku' && row.is_parent_summary) return false;
                    if (mode === 'parent' && !row.is_parent_summary) return false;
                    return (!p || norm(row.parent).includes(p)) && (!s || norm(row.sku).includes(s));
                });
            }

            function updateCounts() {
                const rows = table.getData('active');
                if (rowMode === 'parent') {
                    totalEl.textContent = 'Parents: ' + rows.length.toLocaleString();
                } else {
                    const active = rows.filter(function (r) { return !r.is_parent_summary; }).length;
                    totalEl.textContent = 'Active SKUs: ' + active.toLocaleString();
                }
                selectedEl.textContent = 'Selected: ' + table.getSelectedRows().length;
            }

            function load(keepPosition) {
                const holder = document.querySelector('#aca-table .tabulator-tableholder');
                const top = keepPosition && holder ? holder.scrollTop : 0;
                return fetch(DATA_URL, { headers: { Accept: 'application/json' }, cache: 'no-store' })
                    .then(function (r) {
                        if (!r.ok) throw new Error('HTTP ' + r.status);
                        return r.json();
                    })
                    .then(function (body) {
                        const rows = (body && body.data) || [];
                        const done = keepPosition ? table.updateData(rows) : table.replaceData(rows);
                        return Promise.resolve(done).then(function () {
                            if (holder) holder.scrollTop = top;
                            refreshedEl.textContent = 'Updated ' + ((body.meta && body.meta.refreshed_at) || '');
                            updateCounts();
                        });
                    })
                    .catch(function (err) {
                        refreshedEl.textContent = 'Could not load data (' + err.message + ')';
                        const ph = document.querySelector('#aca-table .tabulator-placeholder-contents');
                        if (ph) ph.textContent = 'Could not load data. Click Refresh to try again.';
                    });
            }

            let lmpOpened = false;
            document.getElementById('aca-table').addEventListener('click', function (e) {
                if (e.target.closest('.aca-lmp')) {
                    lmpOpened = true;
                    return;
                }
                const copy = e.target.closest('.aca-copy');
                if (!copy) return;
                e.preventDefault();
                const sku = copy.getAttribute('data-sku') || '';
                if (navigator.clipboard) navigator.clipboard.writeText(sku).catch(function () {});
                const icon = copy.querySelector('i');
                icon.className = 'fas fa-check';
                setTimeout(function () { icon.className = 'fas fa-copy'; }, 1000);
            });

            document.addEventListener('change', function (e) {
                const select = e.target.closest('.aca-na-select');
                if (!select) return;
                const row = table.getRow(Number(select.dataset.id));
                if (!row) return;
                const data = row.getData();
                const previous = data.lmp_status || null;
                const next = select.value || null;
                data.lmp_status = next;
                select.className = 'aca-na-select' + (next ? ' is-' + next : '');
                select.disabled = true;
                fetch(LMP_STATUS_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({ sku: data.sku, status: next }),
                }).then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    select.disabled = false;
                }).catch(function () {
                    data.lmp_status = previous;
                    row.reformat();
                    alert('Could not save the LMP status for ' + data.sku + '. Try again.');
                });
            });

            // Pick up competitor edits made in the LMP tab.
            window.addEventListener('focus', function () {
                if (!lmpOpened) return;
                lmpOpened = false;
                load(true);
            });

            const defaultMenu = document.getElementById('aca-default-menu');
            const defaultMsg = document.getElementById('aca-default-msg');

            function showDefault(pref) {
                const sort = sortFor(pref);
                if (sort.length) table.setSort(sort);
                else table.clearSort();
                document.getElementById('aca-default-label').textContent = pref
                    ? 'Default: ' + DEFAULT_FIELDS[pref.by][1] + ' ' + (pref.dir === 'high' ? 'High' : 'Low')
                    : 'Default';
                defaultMenu.querySelectorAll('[data-by]').forEach(function (btn) {
                    const on = pref ? (btn.dataset.by === pref.by && btn.dataset.dir === pref.dir) : btn.dataset.by === '';
                    btn.classList.toggle('active', on);
                    btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
            }

            let defaultSave = Promise.resolve();
            defaultMenu.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-by]');
                if (!btn) return;
                const pref = btn.dataset.by ? { by: btn.dataset.by, dir: btn.dataset.dir } : null;
                showDefault(pref);
                defaultMsg.className = 'small text-muted px-2 pt-1';
                defaultMsg.textContent = 'Saving…';
                defaultSave = defaultSave.then(function () {
                    return fetch(DEFAULT_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': @json(csrf_token()),
                        },
                        body: JSON.stringify(pref || { by: null, dir: null }),
                    }).then(function (r) {
                        if (!r.ok) throw new Error('HTTP ' + r.status);
                        savedDefault = pref;
                        defaultMsg.className = 'small text-success px-2 pt-1';
                        defaultMsg.textContent = 'Saved';
                    }).catch(function () {
                        showDefault(savedDefault);
                        defaultMsg.className = 'small text-danger px-2 pt-1';
                        defaultMsg.textContent = 'Could not save. Try again.';
                    });
                });
            });

            const rowFilter = document.getElementById('aca-row-filter');
            rowFilter.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-rows]');
                if (!btn || btn.dataset.rows === rowMode) return;
                rowMode = btn.dataset.rows;
                rowFilter.querySelectorAll('[data-rows]').forEach(function (b) {
                    b.classList.toggle('active', b === btn);
                    b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
                });
                applySearch();
                updateCounts();
            });

            parentSearch.addEventListener('input', applySearch);
            skuSearch.addEventListener('input', applySearch);
            document.getElementById('aca-refresh').addEventListener('click', function () { load(false); });
            document.getElementById('aca-export').addEventListener('click', function () {
                table.download('csv', 'amz-competitor-analysis.csv', {}, table.getSelectedRows().length ? 'selected' : 'active');
            });

            table.on('rowSelectionChanged', updateCounts);
            table.on('dataFiltered', function () {
                setTimeout(function () {
                    updateCounts();
                    const ph = document.querySelector('#aca-table .tabulator-placeholder-contents');
                    if (ph && table.getDataCount() > 0) ph.textContent = 'No products found';
                }, 0);
            });
            table.on('tableBuilt', function () {
                showDefault(savedDefault);
                load(false);
            });
        })();
    </script>
@endsection
