@extends('layouts.vertical', ['title' => 'TikTok Dashboard', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tt-badge {
            font-size: 1.05rem !important;
            padding: 0.5rem 0.9rem !important;
            border-radius: 0.35rem !important;
            font-weight: 700;
            color: #000 !important;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'TikTok Dashboard',
        'sub_title'  => 'Campaign performance from TikTok Ads Manager',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <div class="btn-group me-2" role="group" id="tt-range">
                        <button type="button" class="btn btn-sm btn-primary" data-range="L30">L30</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-range="L7">L7</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-range="L1">L1</button>
                    </div>
                    <span class="badge tt-badge" style="background:#cfe2ff" id="tt-b-campaigns">Campaigns 0</span>
                    <span class="badge tt-badge" style="background:#a5d6e8" id="tt-b-cost">Cost $0.00</span>
                    <span class="badge tt-badge" style="background:#d1e7dd" id="tt-b-growth">Growth investment $0.00</span>
                    <span class="badge tt-badge" style="background:#d7e3fc" id="tt-b-orders">SKU orders 0</span>
                    <span class="badge tt-badge" style="background:#9ec5fe" id="tt-b-rev">Gross revenue $0.00</span>
                    <span class="badge tt-badge" style="background:#ffe69c" id="tt-b-roi">ROI -</span>
                    <span class="text-muted small ms-2" id="tt-period"></span>
                    <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="tt-csv">
                        <i class="fas fa-download me-1"></i>CSV
                    </button>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="p-2 bg-light border-bottom">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <input type="text" id="tt-f-name" class="form-control form-control-sm"
                                   placeholder="Filter by campaign name…" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <input type="text" id="tt-f-id" class="form-control form-control-sm"
                                   placeholder="Filter by campaign ID…" autocomplete="off">
                        </div>
                        <div class="col-md-3">
                            <button type="button" class="btn btn-sm btn-outline-secondary w-100" id="tt-f-clear">Clear filters</button>
                        </div>
                    </div>
                </div>
                <div id="tt-table" style="height: calc(100vh - 300px);"></div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    // Campaigns come straight from the /tiktok-gmv-max-campaigns page's data endpoint.
    const DATA_URL = "{{ route('tiktok.gmv.max.campaigns.data') }}";

    function money(n) { return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function moneyCell(cell) {
        const v = cell.getValue();
        return (v === null || v === undefined || v === '') ? '' : money(v);
    }
    function numCol(title, field, width, fmt) {
        return { title: title, field: field, width: width, hozAlign: 'right', sorter: 'number',
                 headerSortStartingDir: 'desc', formatter: fmt };
    }
    function intCell(c) {
        const v = c.getValue();
        return (v === null || v === undefined || v === '') ? '' : Number(v).toLocaleString('en-US');
    }

    $(document).ready(function() {
        let range = 'L30';
        const table = new Tabulator('#tt-table', {
            ajaxURL: DATA_URL,
            ajaxParams: function() { return { range: range }; },
            ajaxResponse: function(_u, _p, resp) {
                const s = Object.assign({}, (resp && resp.sums) || {});
                s.growth_investment = ((resp && resp.data) || []).reduce(function(a, r) { return a + Number(r.growth_investment || 0); }, 0);
                $('#tt-b-campaigns').text('Campaigns ' + Number(s.campaigns || 0).toLocaleString('en-US'));
                $('#tt-b-cost').text('Cost ' + money(s.cost));
                $('#tt-b-growth').text('Growth investment ' + money(s.growth_investment));
                $('#tt-b-orders').text('SKU orders ' + Number(s.sku_orders || 0).toLocaleString('en-US'));
                $('#tt-b-rev').text('Gross revenue ' + money(s.gross_revenue));
                $('#tt-b-roi').text('ROI ' + (s.roi == null ? '-' : Number(s.roi).toFixed(2)));
                const p = (resp && resp.period_start) ? (resp.period_start + ' → ' + resp.period_end) : '';
                const f = (resp && resp.fetched_at) ? ('  ·  fetched ' + resp.fetched_at + ' UTC') : '';
                $('#tt-period').text(p ? ('Period ' + p + f) : 'No data yet for ' + range);
                return (resp && resp.data) ? resp.data : [];
            },
            layout: 'fitDataStretch',
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [25, 50, 100, 250],
            initialSort: [{ column: 'cost', dir: 'desc' }],
            placeholder: 'No TikTok campaign data yet.',
            columns: [
                { title: 'Campaign ID', field: 'campaign_id', width: 170, sorter: 'string' },
                { title: 'Campaign name', field: 'campaign_name', minWidth: 240, sorter: 'string', tooltip: true },
                numCol('Current budget', 'budget', 140, moneyCell),
                numCol('Cost', 'cost', 110, moneyCell),
                numCol('Growth investment', 'growth_investment', 160, moneyCell),
                numCol('SKU orders', 'sku_orders', 110, intCell),
                numCol('Cost per order', 'cost_per_order', 130, moneyCell),
                numCol('Gross revenue', 'gross_revenue', 130, moneyCell),
                numCol('ROI', 'roi', 90, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(2); }),
                numCol('Active upgrades', 'active_upgrades', 140, intCell),
                { title: 'Currency', field: 'currency', width: 100, hozAlign: 'center' },
            ],
        });

        $('#tt-range button').on('click', function() {
            range = $(this).data('range');
            $('#tt-range button').removeClass('btn-primary').addClass('btn-outline-primary');
            $(this).removeClass('btn-outline-primary').addClass('btn-primary');
            table.setData(DATA_URL, { range: range });
        });

        function applyFilters() {
            const name = $('#tt-f-name').val().trim().toLowerCase();
            const id = $('#tt-f-id').val().trim();
            if (!name && !id) { table.clearFilter(true); return; }
            table.setFilter(function(row) {
                if (name && !String(row.campaign_name || '').toLowerCase().includes(name)) return false;
                if (id && !String(row.campaign_id || '').includes(id)) return false;
                return true;
            });
        }
        $('#tt-f-name, #tt-f-id').on('input', applyFilters);
        $('#tt-f-clear').on('click', function() {
            $('#tt-f-name, #tt-f-id').val('');
            table.clearFilter(true);
        });

        $('#tt-csv').on('click', function() { table.download('csv', 'tiktok_dashboard_' + range + '.csv'); });
    });
</script>
@endsection
