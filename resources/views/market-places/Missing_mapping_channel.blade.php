@extends('layouts.vertical', ['title' => 'Missing Mapping ' . $channelName, 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-paginator label { margin-right: 5px; }
        #mmc-toolbar {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #mmc-toolbar .btn {
            flex: 0 0 auto;
            height: 31px;
            padding: .2rem .45rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
        }
        #mmc-toolbar #mmc-search {
            flex: 1 1 160px;
            min-width: 120px;
            max-width: 240px;
            height: 31px;
            font-size: 12px;
        }
        #mmc-toolbar .badge {
            flex: 0 0 auto;
            font-size: 12px !important;
            font-weight: 700;
            padding: .25rem .4rem !important;
            white-space: nowrap;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Missing Mapping ' . $channelName,
        'sub_title'  => '',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="mmc-toolbar" title="{{ $channelName }} — same as Marketplace Manager Active + Inactive SKU Mismatch. Shopify live catalog; equal qty or gap ≤ max(3 units, 3% of Shopify).">
                    <a href="{{ route('map.issues') }}" class="btn btn-sm btn-outline-secondary" title="Missing Mapping" aria-label="Missing Mapping">
                        <i class="fas fa-arrow-left"></i>
                    </a>
                    <input type="text" id="mmc-search" class="form-control form-control-sm" placeholder="SKU" aria-label="Search by SKU">
                    <span class="badge bg-danger" id="mmc-total-badge" style="background-color:#a71d2a !important;">
                        Missing: <span id="mmc-total-count">0</span>
                    </span>
                    @if (!empty($plsApi))
                        @if (!empty($plsApi['connected']))
                            <span class="badge bg-success" title="{{ $plsApi['message'] ?? '' }}">API{{ !empty($plsApi['shop']) ? ' '.$plsApi['shop'] : '' }}</span>
                        @else
                            <span class="badge bg-danger" title="{{ $plsApi['message'] ?? '' }}">API off</span>
                        @endif
                    @endif
                    @if (!empty($hasSkuDetail))
                        <button type="button" id="mmc-export-btn" class="btn btn-sm btn-success" title="Export" aria-label="Export">
                            <i class="fas fa-file-excel"></i>
                        </button>
                    @endif
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="mmc-table" style="height: calc(100vh - 160px);"></div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    let mmcTable = null;
    const hasSkuDetail = @json((bool) $hasSkuDetail);

    $(document).ready(function() {
        if (!hasSkuDetail) {
            $('#mmc-table').html(
                '<div class="p-4 text-center text-muted">SKU-level Missing Mapping is not available for this channel yet.</div>'
            );
            return;
        }

        mmcTable = new Tabulator("#mmc-table", {
            ajaxURL: "{{ route('map.issues.channel.data', ['channel' => $channelSlug]) }}",
            ajaxResponse: function(_url, _params, response) {
                const data = (response && response.data) ? response.data : [];
                $('#mmc-total-count').text(Number(response && response.count != null ? response.count : data.length).toLocaleString('en-US'));
                return data;
            },
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [25, 50, 100, 200, 500, true],
            initialSort: [{ column: "diff", dir: "desc" }],
            placeholder: "No SKUs with Missing Mapping.",
            columns: [
                {
                    title: "SKU",
                    field: "sku",
                    minWidth: 180,
                    headerFilter: "input",
                },
                {
                    title: "Channel SKU",
                    field: "channel_sku",
                    minWidth: 160,
                },
                {
                    title: "INV",
                    field: "inv",
                    width: 110,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        return Number(cell.getValue() || 0).toLocaleString('en-US');
                    },
                },
                {
                    title: "Expected",
                    field: "expected",
                    width: 110,
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Qty this channel should have under its settings rule (Qty % of Shopify / Max Cap)",
                    formatter: function(cell) {
                        const v = cell.getValue();
                        return v === undefined || v === null ? '—' : Number(v).toLocaleString('en-US');
                    },
                },
                {
                    title: @json($channelInvLabel ?? 'Channel Inv'),
                    field: "channel_inv",
                    width: 130,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        return Number(cell.getValue() || 0).toLocaleString('en-US');
                    },
                },
                {
                    title: "Diff",
                    field: "diff",
                    width: 110,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const v = Number(cell.getValue() || 0);
                        return `<span style="color:#dc3545;font-weight:700;">${v.toLocaleString('en-US')}</span>`;
                    },
                },
            ],
        });

        $('#mmc-search').on('input', function() {
            const q = $(this).val().trim().toLowerCase();
            if (!q) {
                mmcTable.clearFilter(true);
                return;
            }
            mmcTable.setFilter(function(row) {
                return String(row.sku || '').toLowerCase().includes(q)
                    || String(row.channel_sku || '').toLowerCase().includes(q);
            });
        });

        $('#mmc-export-btn').on('click', function() {
            if (!mmcTable) return;
            const slug = @json($channelSlug);
            const stamp = new Date().toISOString().slice(0, 10);
            mmcTable.download("csv", `missing_mapping_${slug}_${stamp}.csv`, {
                bom: true,
            });
        });
    });
</script>
@endsection
