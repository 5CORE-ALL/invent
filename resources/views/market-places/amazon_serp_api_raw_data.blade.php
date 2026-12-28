@extends('layouts.vertical', ['title' => 'Raw Data SERP API AMZ', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #serp-amz-raw-table .tabulator-header .tabulator-col .tabulator-col-title {
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        #serp-amz-raw-table .tabulator-cell {
            font-size: 12px;
            padding: 4px 8px;
        }

        #serp-amz-raw-table .tabulator-header-filter input {
            font-size: 11px;
            padding: 1px 4px;
        }

        #serp-amz-raw-table .serp-api-col.tabulator-cell {
            background: #f6fbff;
        }

        .serp-null { color: #adb5bd; }
        .serp-long {
            color: #495057;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 11px;
        }
        .serp-view {
            cursor: pointer;
            color: #0d6efd;
            font-weight: 600;
            margin-left: 6px;
            white-space: nowrap;
        }

        #serp-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .35rem; }
        #serp-toolbar #serp-tabs { flex: 0 1 auto; margin: 0; gap: .25rem; }
        #serp-toolbar #serp-tabs .nav-link { font-size: 12px; padding: .25rem .5rem; white-space: nowrap; }
        #serp-toolbar .serp-search { flex: 1 1 160px; min-width: 120px; max-width: 240px; }
        #serp-toolbar .form-control,
        #serp-toolbar .input-group-text { height: 31px; font-size: 12px; }
        #serp-toolbar .btn {
            flex: 0 0 auto; height: 31px; padding: .2rem .45rem; white-space: nowrap;
            display: inline-flex; align-items: center;
        }
        #serp-toolbar #serp-total {
            flex: 0 0 auto; font-size: 12px; font-weight: 700;
            padding: .25rem .4rem; white-space: nowrap;
        }
        #serp-toolbar #serp-meta {
            flex: 1 1 160px; min-width: 0; font-size: 12px;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }

        #serp-cell-body {
            max-height: 65vh;
            overflow: auto;
            white-space: pre-wrap;
            word-break: break-all;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 12px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 10px;
        }
    </style>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Raw Data SERP API AMZ',
        'sub_title' => 'Raw Data SERP API AMZ',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                @if (!$tableExists)
                    <div class="alert alert-warning mb-2">Table serp_api_raw_responses is not available on this environment.</div>
                @endif

                <div id="serp-toolbar">
                    <ul class="nav nav-pills" id="serp-tabs">
                        @foreach ($sources as $key => $s)
                            <li class="nav-item">
                                <a href="#" class="nav-link {{ $loop->first ? 'active' : '' }}" data-source="{{ $key }}">
                                    {{ $s['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    <div class="input-group input-group-sm serp-search">
                        <span class="input-group-text"><i class="fa fa-search"></i></span>
                        <input type="search" id="serp-search" class="form-control" placeholder="Search ASIN or query" aria-label="Search raw SerpApi data">
                    </div>

                    <button type="button" class="btn btn-sm btn-outline-secondary" id="serp-reload" title="Reload" aria-label="Reload">
                        <i class="fa fa-rotate"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="serp-clear-filters" title="Clear filters" aria-label="Clear filters">
                        <i class="fa fa-filter-circle-xmark"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success" id="serp-csv" title="CSV (this page)" aria-label="CSV (this page)">
                        <i class="fa fa-download"></i>
                    </button>

                    <span class="badge bg-primary" id="serp-total">0 rows</span>
                    <span class="text-muted" id="serp-meta"></span>
                </div>

                <div id="serp-amz-raw-table" style="height: calc(100vh - 160px);"></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="serp-cell-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="serp-cell-title">Value</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="serp-cell-body"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="serp-cell-copy">Copy</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
    <script>
        (function() {
            const URLS = {
                columns: @json(url('/serp-api-amz-raw-data/columns')),
                data: @json(url('/serp-api-amz-raw-data/data')),
                cell: @json(url('/serp-api-amz-raw-data/cell')),
            };
            const SOURCES = @json($sources);

            let table = null;
            let source = 'product';
            let searchTimer = null;

            function esc(v) {
                return String(v).replace(/[&<>"']/g, c => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[c]));
            }

            function buildColumn(col) {
                const isApi = col.kind === 'api';
                const def = {
                    title: col.name,
                    field: col.name,
                    headerSort: col.sortable,
                    headerTooltip: col.name + (isApi ? ' (API field)' : ''),
                    minWidth: 70,
                };

                if (col.sortable) {
                    def.headerFilter = 'input';
                    def.headerFilterPlaceholder = 'filter';
                }

                if (col.name === 'id') {
                    def.frozen = true;
                    def.width = 70;
                }

                if (isApi) {
                    def.cssClass = 'serp-api-col';
                }

                if (col.long) {
                    def.width = 240;
                    def.formatter = function(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || v === '') return '<span class="serp-null">—</span>';
                        const str = String(v);
                        const len = cell.getRow().getData()[col.name + '__len'] || str.length;
                        const more = len > str.length;
                        let html = '<span class="serp-long">' + esc(str.replace(/\s+/g, ' ')) + (more ? '…' : '') + '</span>';
                        if (more || col.name === 'raw_body' || col.name === 'request_params') {
                            html += '<span class="serp-view" data-serp-view="1">View (' + Number(len).toLocaleString() + ')</span>';
                        }
                        return html;
                    };
                    def.cellClick = function(e, cell) {
                        if (!e.target.closest('[data-serp-view]')) return;
                        openCell(cell.getRow().getData().id, col.name);
                    };
                } else {
                    def.formatter = function(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || v === '') return '<span class="serp-null">—</span>';
                        return esc(v);
                    };
                }

                return def;
            }

            function openCell(id, column) {
                const body = document.getElementById('serp-cell-body');
                document.getElementById('serp-cell-title').textContent = column + ' · id ' + id;
                body.textContent = 'Loading...';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('serp-cell-modal')).show();
                $.getJSON(URLS.cell, { id: id, column: column })
                    .done(res => {
                        body.textContent = res.value === '' ? '(empty)' : res.value;
                    })
                    .fail(xhr => {
                        body.textContent = 'Failed to load value (' + xhr.status + ').';
                    });
            }

            function setMeta() {
                const s = SOURCES[source];
                const text = s ? (s.api || '') : '';
                const el = document.getElementById('serp-meta');
                el.textContent = text;
                el.title = text;
            }

            function load() {
                setMeta();
                if (table) {
                    table.destroy();
                    table = null;
                }
                document.getElementById('serp-total').textContent = 'Loading...';

                $.getJSON(URLS.columns, { source: source }).done(res => {
                    const columns = res.columns.map(buildColumn);

                    table = new Tabulator('#serp-amz-raw-table', {
                        ajaxURL: URLS.data,
                        ajaxParams: function() {
                            return {
                                source: source,
                                q: document.getElementById('serp-search').value.trim()
                            };
                        },
                        ajaxConfig: {
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        },
                        nestedFieldSeparator: false,
                        pagination: true,
                        paginationMode: 'remote',
                        filterMode: 'remote',
                        sortMode: 'remote',
                        paginationSize: 50,
                        paginationSizeSelector: [25, 50, 100, 200],
                        paginationCounter: 'rows',
                        layout: 'fitData',
                        renderHorizontal: 'virtual',
                        columns: columns,
                        placeholder: 'No rows',
                        ajaxResponse: function(url, params, response) {
                            document.getElementById('serp-total').textContent =
                                Number(response.total || 0).toLocaleString() + ' rows · ' + columns.length + ' columns';
                            return response;
                        },
                        ajaxError: function(err) {
                            document.getElementById('serp-total').textContent = 'Load failed';
                            console.error('SERP API AMZ raw data load failed', err);
                        },
                    });
                }).fail(xhr => {
                    const msg = xhr.responseJSON && xhr.responseJSON.message;
                    document.getElementById('serp-total').textContent =
                        msg ? msg : (xhr.status === 404 ? 'Table not available on this environment' : 'Failed to load columns');
                });
            }

            document.querySelectorAll('#serp-tabs .nav-link').forEach(a => {
                a.addEventListener('click', function(e) {
                    e.preventDefault();
                    document.querySelectorAll('#serp-tabs .nav-link').forEach(x => x.classList.remove('active'));
                    this.classList.add('active');
                    source = this.dataset.source;
                    load();
                });
            });

            document.getElementById('serp-search').addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => table && table.setPage(1), 350);
            });

            document.getElementById('serp-reload').addEventListener('click', () => table && table.setData());
            document.getElementById('serp-clear-filters').addEventListener('click', () => {
                document.getElementById('serp-search').value = '';
                table && table.clearHeaderFilter();
                table && table.setPage(1);
            });
            document.getElementById('serp-csv').addEventListener('click', () => {
                table && table.download('csv', 'raw-data-serp-api-amz-' + source + '.csv');
            });
            document.getElementById('serp-cell-copy').addEventListener('click', () => {
                navigator.clipboard && navigator.clipboard.writeText(document.getElementById('serp-cell-body').textContent);
            });

            load();
        })();
    </script>
@endsection
