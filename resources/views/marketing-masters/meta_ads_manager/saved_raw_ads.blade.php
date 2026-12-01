@extends('layouts.vertical', ['title' => 'All Raw Meta Ads', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        #meta-raw-table .tabulator-header .tabulator-col-title {
            font-size: 11.5px;
            font-weight: 600;
        }
        #sra-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #sra-toolbar .sra-badge {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            flex: 0 0 auto;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: .25rem .45rem;
            border-radius: 6px;
            white-space: nowrap;
        }
        #sra-toolbar .btn,
        #sra-toolbar .form-select,
        #sra-toolbar .form-control { flex: 0 0 auto; }
        #sra-toolbar #search-input {
            flex: 1 1 160px;
            width: auto;
            min-width: 140px;
            max-width: 240px;
        }
        #sra-toolbar #shopify-sync-note { white-space: nowrap; }
        .json-modal-pre {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 16px;
            border-radius: 8px;
            max-height: 65vh;
            overflow: auto;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .status-badge {
            font-size: 0.75rem;
            text-transform: capitalize;
        }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'All Raw Meta Ads',
        'sub_title' => 'Saved raw ad records from Meta API sync',
    ])

    <div id="sra-toolbar">
        <span class="sra-badge" style="background:#16a34a;" title="Shopify sales, last 7 days. Sales/orders from Shopify API by campaign ID, not Meta Pixel.">Sales L7 <span id="stat-sales-l7">—</span></span>
        <span class="sra-badge" style="background:#16a34a;" title="Shopify sales, last 30 days">Sales L30 <span id="stat-sales-l30">—</span></span>
        <span class="sra-badge" style="background:#4c7ed8;" title="Shopify orders, last 7 days">Orders L7 <span id="stat-orders-l7">—</span></span>
        <span class="sra-badge" style="background:#4c7ed8;" title="Shopify orders, last 30 days">Orders L30 <span id="stat-orders-l30">—</span></span>
        <span class="sra-badge" style="background:#0891b2;" title="Sessions, last 30 days">Sessions <span id="stat-sessions-l30">—</span></span>
        <span class="sra-badge" style="background:#111827;" title="Campaigns with sales in the last 30 days">Camp <span id="stat-campaigns-with-sales">—</span></span>
        <span class="sra-badge" style="background:#4c7ed8;" title="Ads matching the current filters">Ads <span id="stat-filtered-total">{{ number_format($latestCount) }}</span></span>
        <span class="sra-badge" style="background:#16a34a;" title="Earliest sync date in the current range">From <span id="stat-range-from">{{ $monthFrom ?? '—' }}</span></span>
        <span class="sra-badge" style="background:#0891b2;" title="Latest sync date in the current range">To <span id="stat-range-to">{{ $monthTo ?? '—' }}</span></span>
        <span class="sra-badge" style="background:#6b7280;" title="All saved raw ads">Saved {{ number_format($totalRecords) }}</span>
        <span class="text-muted small" id="shopify-sync-note" title="Sales/orders from Shopify API by campaign ID (not Meta Pixel)."></span>
        <a href="{{ route('meta.ads.raw') }}" class="btn btn-sm btn-outline-secondary" title="Live API Fetch">
            <i class="fa fa-cloud"></i>
        </a>
        <button type="button" class="btn btn-sm btn-success" id="export-btn" title="Export CSV">
            <i class="fa fa-file-excel"></i>
        </button>
        <select id="sync-date-filter" class="form-select form-select-sm" style="width: 160px;" title="Sync date">
            <option value="month" selected>Last 30 days</option>
            <option value="latest">Latest ({{ $latestSyncDate ?? 'none' }})</option>
            <option value="range">Custom Range</option>
            @foreach ($syncDates as $date)
                <option value="{{ $date }}">{{ $date }}</option>
            @endforeach
        </select>
        <div id="date-range-wrap" class="d-none d-flex align-items-center gap-1">
            <input type="date" id="date-from" class="form-control form-control-sm" style="width: 138px;" title="From"
                   value="{{ $monthFrom ?? '' }}"
                   min="{{ $monthFrom }}"
                   max="{{ $monthTo }}">
            <input type="date" id="date-to" class="form-control form-control-sm" style="width: 138px;" title="To"
                   value="{{ $monthTo ?? '' }}"
                   min="{{ $monthFrom }}"
                   max="{{ $monthTo }}">
        </div>
        <select id="status-filter" class="form-select form-select-sm" style="width: 110px;" title="Status">
            <option value="active" selected>Active</option>
            <option value="paused">Paused</option>
            <option value="archived">Archived</option>
            <option value="all">All</option>
        </select>
        <input type="text" id="search-input" class="form-control form-control-sm" placeholder="Search ad, ID, campaign">
        <button type="button" class="btn btn-sm btn-primary" id="reload-btn" title="Reload">
            <i class="fa fa-sync"></i>
        </button>
    </div>

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body" style="padding: 0;">
                <div id="meta-raw-table-wrapper" style="height: calc(100vh - 160px);">
                    <div id="meta-raw-table" style="height: 100%;"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="raw-json-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Raw JSON — <span id="modal-ad-name"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <pre class="json-modal-pre" id="modal-json-content"></pre>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" id="copy-json-btn">
                        <i class="fa fa-copy me-1"></i> Copy JSON
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    <script>
        let table = null;
        let modalJson = null;

        function statusFormatter(cell) {
            const value = (cell.getValue() || '').toLowerCase();
            const colors = {
                active: 'success',
                paused: 'warning',
                archived: 'secondary',
                deleted: 'danger',
            };
            const color = colors[value] || 'light';
            const textClass = color === 'warning' || color === 'light' ? 'text-dark' : 'text-white';
            return `<span class="badge bg-${color} status-badge ${textClass}">${value || 'unknown'}</span>`;
        }

        function linkFormatter(cell) {
            const url = cell.getValue();
            if (!url) return '—';
            return `<a href="${url}" target="_blank" rel="noopener">Preview</a>`;
        }

        function reloadTable() {
            if (table) {
                table.setData();
            }
            loadSalesStats();
        }

        function moneyFormatter(cell) {
            const value = parseFloat(cell.getValue()) || 0;
            return '$' + value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function syncDateMode() {
            return $('#sync-date-filter').val();
        }

        function toggleDateRangeInputs() {
            const isRange = syncDateMode() === 'range';
            $('#date-range-wrap').toggleClass('d-none', !isRange);
        }

        const MONTH_FROM = @json($monthFrom);
        const MONTH_TO = @json($monthTo);

        /** Shared filter params for table + badge cards (always within last 30 days). */
        function currentFilterParams() {
            const mode = syncDateMode();
            const params = {
                search: $('#search-input').val().trim(),
                status: $('#status-filter').val() || 'active',
                sync_date: '',
                latest_only: 0,
                date_from: '',
                date_to: '',
            };

            if (mode === 'latest') {
                params.latest_only = 1;
            } else if (mode === 'month') {
                params.date_from = MONTH_FROM || '';
                params.date_to = MONTH_TO || '';
            } else if (mode === 'range') {
                params.date_from = $('#date-from').val() || MONTH_FROM || '';
                params.date_to = $('#date-to').val() || MONTH_TO || '';
            } else {
                params.sync_date = mode;
            }

            return params;
        }

        function loadSalesStats() {
            $.get("{{ route('meta.ads.saved.raw.sales.stats') }}", currentFilterParams())
                .done(function(response) {
                    if (!response.success || !response.stats) return;
                    const s = response.stats;
                    $('#stat-sales-l7').text('$' + Number(s.sales_l7 || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                    $('#stat-sales-l30').text('$' + Number(s.sales_l30 || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                    $('#stat-orders-l7').text(Number(s.orders_l7 || 0).toLocaleString());
                    $('#stat-orders-l30').text(Number(s.orders_l30 || 0).toLocaleString());
                    $('#stat-sessions-l30').text(Number(s.sessions_l30 || 0).toLocaleString());
                    $('#stat-campaigns-with-sales').text(Number(s.campaigns_with_sales_l30 || 0).toLocaleString());
                    $('#stat-filtered-total').text(Number(s.filtered_total || 0).toLocaleString());
                    $('#stat-range-from').text(s.sync_date_min || '—');
                    $('#stat-range-to').text(s.sync_date_max || '—');
                    if (s.shopify_synced_at) {
                        $('#shopify-sync-note').text('Shopify data last synced: ' + s.shopify_synced_at);
                    }
                });
        }

        $(document).ready(function() {
            toggleDateRangeInputs();
            loadSalesStats();

            table = new Tabulator("#meta-raw-table", {
                ajaxURL: "{{ route('meta.ads.saved.raw.data') }}",
                ajaxParams: function() {
                    return currentFilterParams();
                },
                ajaxResponse: function(url, params, response) {
                    return {
                        last_page: response.last_page,
                        data: response.data,
                    };
                },
                pagination: true,
                paginationMode: "remote",
                paginationSize: 100,
                paginationSizeSelector: [50, 100, 200, 500],
                paginationCounter: "rows",
                layout: "fitDataStretch",
                placeholder: "No raw Meta ads found",
                initialSort: [{ column: "ad_name", dir: "asc" }],
                columns: [
                    {
                        title: "View",
                        field: "raw_data",
                        width: 70,
                        hozAlign: "center",
                        headerSort: false,
                        formatter: function() {
                            return '<button class="btn btn-sm btn-outline-primary view-json-btn"><i class="fa fa-code"></i></button>';
                        },
                        cellClick: function(e, cell) {
                            if (!$(e.target).closest('.view-json-btn').length) return;
                            const row = cell.getRow().getData();
                            modalJson = row.raw_data;
                            $('#modal-ad-name').text(row.ad_name || row.ad_id || 'Ad');
                            $('#modal-json-content').text(JSON.stringify(row.raw_data, null, 2));
                            new bootstrap.Modal(document.getElementById('raw-json-modal')).show();
                        },
                    },
                    { title: "Ad ID", field: "ad_id", width: 170, headerFilter: "input" },
                    { title: "Ad Name", field: "ad_name", minWidth: 220, headerFilter: "input" },
                    { title: "Sales L7", field: "sales_l7", width: 110, hozAlign: "right", sorter: "number", formatter: moneyFormatter },
                    { title: "Sales L30", field: "sales_l30", width: 115, hozAlign: "right", sorter: "number", formatter: moneyFormatter },
                    { title: "Orders L7", field: "orders_l7", width: 95, hozAlign: "center", sorter: "number" },
                    { title: "Orders L30", field: "orders_l30", width: 100, hozAlign: "center", sorter: "number" },
                    { title: "Sessions L30", field: "sessions_l30", width: 110, hozAlign: "center", sorter: "number", visible: false },
                    { title: "Campaign ID", field: "campaign_id", width: 170, headerFilter: "input" },
                    { title: "Campaign Name", field: "campaign_name", minWidth: 180, visible: false },
                    { title: "Ad Set ID", field: "adset_id", width: 170, visible: false },
                    { title: "Status", field: "status", width: 100, formatter: statusFormatter },
                    { title: "Sync Date", field: "sync_date", width: 110, sorter: "date" },
                    { title: "Updated", field: "ad_updated_time", width: 150, sorter: "datetime" },
                    { title: "Created", field: "ad_created_time", width: 150, visible: false },
                    { title: "Source Ad ID", field: "source_ad_id", width: 150, visible: false },
                    { title: "Preview", field: "preview_shareable_link", width: 90, formatter: linkFormatter, headerSort: false },
                ],
            });

            $('#reload-btn').on('click', reloadTable);

            $('#sync-date-filter').on('change', function() {
                toggleDateRangeInputs();
                reloadTable();
            });

            $('#status-filter').on('change', reloadTable);

            $('#date-from, #date-to').on('change', function() {
                if (syncDateMode() === 'range') {
                    reloadTable();
                }
            });

            let searchTimer = null;
            $('#search-input').on('keyup', function() {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(reloadTable, 350);
            });

            $('#export-btn').on('click', function() {
                const btn = $(this);
                const original = btn.html();
                btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Exporting…');

                const params = new URLSearchParams(currentFilterParams());
                const url = "{{ route('meta.ads.saved.raw.export') }}?" + params.toString();

                // Fetch as blob so all pages download cleanly (avoids
                // ERR_INVALID_RESPONSE from streamed window.location downloads).
                fetch(url, { credentials: 'same-origin' })
                    .then(async function(res) {
                        const ct = (res.headers.get('content-type') || '').toLowerCase();
                        if (!res.ok || ct.includes('application/json')) {
                            const body = await res.json().catch(function() { return {}; });
                            throw new Error(body.error || ('Export failed (' + res.status + ')'));
                        }
                        const disposition = res.headers.get('content-disposition') || '';
                        const match = disposition.match(/filename=\"?([^\";]+)\"?/i);
                        const filename = match ? match[1] : 'meta-raw-ads.csv';
                        const blob = await res.blob();
                        return { blob: blob, filename: filename };
                    })
                    .then(function(file) {
                        const a = document.createElement('a');
                        a.href = URL.createObjectURL(file.blob);
                        a.download = file.filename;
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                        URL.revokeObjectURL(a.href);
                    })
                    .catch(function(err) {
                        alert(err.message || 'Export failed');
                    })
                    .finally(function() {
                        btn.prop('disabled', false).html(original);
                    });
            });

            $('#copy-json-btn').on('click', function() {
                if (!modalJson) return;
                navigator.clipboard.writeText(JSON.stringify(modalJson, null, 2)).then(function() {
                    const btn = $('#copy-json-btn');
                    const original = btn.html();
                    btn.html('<i class="fa fa-check me-1"></i> Copied!');
                    setTimeout(function() { btn.html(original); }, 1500);
                });
            });
        });
    </script>
@endsection
