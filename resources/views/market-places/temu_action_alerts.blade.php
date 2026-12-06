@extends('layouts.vertical', ['title' => 'Temu Actionalerts', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #temu-action-alerts-table .tabulator-header,
        #temu-action-alerts-table .tabulator-header .tabulator-col {
            background: #fd7e14 !important;
            color: #fff !important;
        }
        #temu-action-alerts-table .tabulator-header .tabulator-col {
            border-right: 1px solid rgba(255, 255, 255, 0.25);
        }
        #temu-action-alerts-table .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 8px 8px;
        }
        #temu-action-alerts-table .tabulator-header .tabulator-col .tabulator-col-title {
            color: #fff !important;
            white-space: nowrap;
        }
        #temu-action-alerts-table .tabulator-col .tabulator-col-sorter,
        #temu-action-alerts-table .tabulator-col .tabulator-col-sorter-element,
        #temu-action-alerts-table .tabulator-col .tabulator-arrow {
            display: none !important;
        }
        #temu-action-alerts-table .tabulator-header .tabulator-col.tabulator-sortable {
            cursor: pointer;
        }
        #temu-action-alerts-table .tabulator-cell {
            font-size: 0.85rem;
            padding: 8px !important;
            white-space: normal;
        }
        #temu-action-alerts-table .tabulator-cell[tabulator-field="count"],
        #temu-action-alerts-table .tabulator-cell[tabulator-field="is_new"],
        #temu-action-alerts-table .tabulator-cell[tabulator-field="fix_url"],
        #temu-action-alerts-table .tabulator-cell[tabulator-field="app_url"] {
            text-align: center;
        }
        #taa-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .4rem;
        }
        #taa-toolbar .form-control {
            height: 31px;
            font-size: 12px;
            max-width: 280px;
        }
        #taa-toolbar .badge {
            font-size: 12px;
            font-weight: 700;
        }
        .taa-new {
            display: inline-block;
            background: #fd7e14;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            padding: 3px 6px;
            border-radius: 4px;
        }
        .taa-count {
            color: #e8590c;
            font-weight: 700;
            font-size: 1.05rem;
        }
        .taa-take {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            color: #e8590c;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
        }
        .taa-take:hover { color: #c2410c; text-decoration: underline; }
        .taa-app {
            color: #0d6efd;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
        }
        .taa-app:hover { text-decoration: underline; }
        .taa-hint {
            font-size: 12px;
            color: #6c757d;
            margin: 0;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Temu Actionalerts',
        'sub_title' => 'Temu',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm border-0 mb-2">
                <div class="card-body py-2">
                    <div id="taa-toolbar">
                        <input type="text" id="taa-search" class="form-control form-control-sm"
                               placeholder="Search alerts" aria-label="Search alerts">
                        <span class="badge bg-dark" id="taa-alerts" title="Action needed cards">Alerts: 0</span>
                        <span class="badge" id="taa-items" style="background:#fd7e14;color:#fff;"
                              title="Products and opportunities still to fix">Items: 0</span>
                    </div>
                    <p class="taa-hint mt-2 mb-0">
                        These are the Action needed cards on Temu Seller Center.
                        <strong>Take action</strong> opens Seller Center so you can fix that alert.
                        <strong>Open in app</strong> goes to the Invent page for the same issue.
                    </p>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-body p-0">
                    <div id="temu-action-alerts-table"></div>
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
            const dataUrl = @json(route('temu.action.alerts.data'));

            function escapeHtml(value) {
                return String(value == null ? '' : value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            const table = new Tabulator('#temu-action-alerts-table', {
                ajaxURL: dataUrl,
                ajaxResponse: function (url, params, response) {
                    const alerts = document.getElementById('taa-alerts');
                    const items = document.getElementById('taa-items');
                    if (alerts) alerts.textContent = 'Alerts: ' + (response.total || 0);
                    if (items) items.textContent = 'Items: ' + Number(response.items || 0).toLocaleString();
                    return response.data || [];
                },
                layout: 'fitColumns',
                placeholder: 'No action alerts',
                initialSort: [{ column: 'sort', dir: 'asc' }],
                columnDefaults: { headerSort: true, vertAlign: 'middle' },
                columns: [
                    { title: 'Order', field: 'sort', visible: false, sorter: 'number' },
                    {
                        title: 'Alert',
                        field: 'alert',
                        minWidth: 240,
                        widthGrow: 2,
                    },
                    {
                        title: 'New',
                        field: 'is_new',
                        width: 80,
                        hozAlign: 'center',
                        sorter: 'boolean',
                        formatter: function (cell) {
                            return cell.getValue() ? '<span class="taa-new">New</span>' : '';
                        },
                    },
                    {
                        title: 'Items',
                        field: 'count',
                        width: 90,
                        hozAlign: 'center',
                        sorter: 'number',
                        formatter: function (cell) {
                            const n = Number(cell.getValue() || 0);
                            return '<span class="taa-count">' + n.toLocaleString() + '</span>';
                        },
                    },
                    {
                        title: 'What to fix',
                        field: 'detail',
                        minWidth: 280,
                        widthGrow: 3,
                    },
                    {
                        title: 'Where',
                        field: 'where',
                        minWidth: 240,
                        widthGrow: 2,
                    },
                    {
                        title: 'Seller Center',
                        field: 'fix_url',
                        width: 140,
                        headerSort: false,
                        hozAlign: 'center',
                        formatter: function (cell) {
                            const url = cell.getValue();
                            const row = cell.getRow().getData();
                            const label = escapeHtml(row.alert || 'this alert');
                            return '<a class="taa-take" href="' + escapeHtml(url) + '" target="_blank" rel="noopener" title="Open Seller Center to fix ' + label + '">Take action &rsaquo;</a>';
                        },
                    },
                    {
                        title: 'In app',
                        field: 'app_url',
                        width: 160,
                        headerSort: false,
                        hozAlign: 'center',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            return '<a class="taa-app" href="' + escapeHtml(cell.getValue()) + '">' + escapeHtml(row.app_label || 'Open') + '</a>';
                        },
                    },
                ],
            });

            const search = document.getElementById('taa-search');
            if (search) {
                search.addEventListener('input', function () {
                    const q = search.value.trim();
                    if (!q) {
                        table.clearFilter();
                        return;
                    }
                    table.setFilter(function (data) {
                        const hay = [data.alert, data.detail, data.where, data.app_label].join(' ').toLowerCase();
                        return hay.indexOf(q.toLowerCase()) !== -1;
                    });
                });
            }
        });
    </script>
@endsection
