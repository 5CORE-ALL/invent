@extends('layouts.vertical', ['title' => 'TikTok Dashboard', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tt-summary-row { flex-wrap: nowrap; white-space: nowrap; gap: .35rem !important; }
        .tt-summary-row .badge {
            flex: 0 1 auto; min-width: 0; font-weight: bold; color: #fff;
            font-size: clamp(.6rem, .85vw, .95rem) !important;
            padding: .4rem .5rem !important;
        }
        .tt-summary-row .btn { flex: 0 0 auto; padding: .2rem .5rem; }
        .tt-summary-row input.form-control { flex: 1 1 90px !important; min-width: 70px; max-width: 170px; width: auto !important; }
        .tt-summary-row .badge.bg-warning { color: #000; }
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
                <div class="d-flex align-items-center gap-2 tt-summary-row">
                    <div class="btn-group" role="group" id="tt-range" style="flex:0 0 auto;">
                        <button type="button" class="btn btn-sm btn-primary" data-range="L30">L30</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-range="L7">L7</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-range="L1">L1</button>
                    </div>
                    <span class="badge bg-primary fs-6 p-2" id="tt-b-campaigns">CAMPAIGNS: 0</span>
                    <span class="badge bg-info fs-6 p-2" id="tt-b-cost">COST: $0.00</span>
                    <span class="badge bg-success fs-6 p-2" id="tt-b-growth">GROWTH INVESTMENT: $0.00</span>
                    <span class="badge bg-secondary fs-6 p-2" id="tt-b-orders">SKU ORDERS: 0</span>
                    <span class="badge bg-dark fs-6 p-2" id="tt-b-rev">GROSS REVENUE: $0.00</span>
                    <span class="badge bg-danger fs-6 p-2" id="tt-b-acos">ACOS: -</span>
                    <span class="badge bg-warning fs-6 p-2" id="tt-b-roi">ROI: -</span>
                    <span class="text-muted ms-1" id="tt-period-icon" data-bs-toggle="tooltip" title="" style="cursor:help;">
                        <i class="fas fa-circle-info"></i>
                    </span>
                    <input type="text" id="tt-f-name" class="form-control form-control-sm ms-auto"
                           placeholder="Campaign name…" autocomplete="off">
                    <input type="text" id="tt-f-id" class="form-control form-control-sm"
                           placeholder="Campaign ID…" autocomplete="off">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="tt-csv" title="Export CSV">
                        <i class="fas fa-file-export"></i>
                    </button>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="tt-table" style="height: calc(100vh - 240px);"></div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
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
        return { title: title, field: field, width: width, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number',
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
                $('#tt-b-campaigns').text('CAMPAIGNS: ' + Number(s.campaigns || 0).toLocaleString('en-US'));
                $('#tt-b-cost').text('COST: ' + money(s.cost));
                $('#tt-b-growth').text('GROWTH INVESTMENT: ' + money(s.growth_investment));
                $('#tt-b-orders').text('SKU ORDERS: ' + Number(s.sku_orders || 0).toLocaleString('en-US'));
                $('#tt-b-rev').text('GROSS REVENUE: ' + money(s.gross_revenue));
                $('#tt-b-acos').text('ACOS: ' + (Number(s.gross_revenue) > 0 ? (Number(s.cost) / Number(s.gross_revenue) * 100).toFixed(2) + '%' : '-'));
                $('#tt-b-roi').text('ROI: ' + (s.roi == null ? '-' : Number(s.roi).toFixed(2)));
                const p = (resp && resp.period_start) ? (resp.period_start + ' → ' + resp.period_end) : '';
                const f = (resp && resp.fetched_at) ? ('  ·  fetched ' + resp.fetched_at + ' UTC') : '';
                const tip = p ? ('Period ' + p + f) : 'No data yet for ' + range;
                const icon = document.getElementById('tt-period-icon');
                icon.setAttribute('title', tip);
                icon.setAttribute('data-bs-original-title', tip);
                return (resp && resp.data) ? resp.data : [];
            },
            layout: 'fitDataStretch',
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [25, 50, 100, 250],
            initialSort: [{ column: 'cost', dir: 'desc' }],
            placeholder: 'No TikTok campaign data yet.',
            columns: [
                { title: 'Campaign ID', field: 'campaign_id', width: 170, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'Campaign name', field: 'campaign_name', minWidth: 240, sorter: 'string', tooltip: true, hozAlign: 'center', headerHozAlign: 'center' },
                numCol('Current budget', 'budget', 140, moneyCell),
                numCol('Cost', 'cost', 110, moneyCell),
                numCol('Growth investment', 'growth_investment', 160, moneyCell),
                numCol('SKU orders', 'sku_orders', 110, intCell),
                numCol('Cost per order', 'cost_per_order', 130, moneyCell),
                numCol('Gross revenue', 'gross_revenue', 130, moneyCell),
                numCol('ROI', 'roi', 90, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(2); }),
                numCol('ACOS', 'acos', 90, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(2) + '%'; }),
                numCol('Active upgrades', 'active_upgrades', 140, intCell),
                { title: 'Status', field: 'status', width: 110, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center',
                  formatter: function(c) {
                      const v = c.getValue();
                      if (v == null || v === '') { return ''; }
                      const u = String(v).toUpperCase();
                      const el = c.getElement();
                      el.style.fontWeight = '700';
                      if (u.indexOf('DISABLE') !== -1 || u.indexOf('PAUSE') !== -1 || u.indexOf('DELETE') !== -1) {
                          el.style.backgroundColor = '#f8d7da'; el.style.color = '#842029';
                      } else if (u.indexOf('ENABLE') !== -1 || u.indexOf('ACTIVE') !== -1) {
                          el.style.backgroundColor = '#d1e7dd'; el.style.color = '#0f5132';
                      } else {
                          el.style.backgroundColor = '#fff3cd'; el.style.color = '#664d03';
                      }
                      return String(v);
                  } },
                { title: 'Currency', field: 'currency', width: 100, hozAlign: 'center', headerHozAlign: 'center' },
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
        $('#tt-csv').on('click', function() { table.download('csv', 'tiktok_dashboard_' + range + '.csv'); });
    });
</script>
@endsection
