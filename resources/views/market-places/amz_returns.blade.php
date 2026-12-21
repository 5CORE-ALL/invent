@extends('layouts.vertical', ['title' => 'AMZ Returns', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #amz-returns-table .tabulator-header .tabulator-col { font-size: 12px; font-weight: 600; }
        #amz-returns-table .tabulator-row .tabulator-cell { padding: 4px 8px; font-size: 12.5px; }
        #amz-returns-table .tabulator-header-filter input { width: 100%; box-sizing: border-box; }
        .ar-period .btn.active { background: #0d6efd; color: #fff; border-color: #0d6efd; }
        .ar-cp-head { background: #eef2f7; }
        .ar-ret-head { background: #fff3e0; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'AMZ Returns',
        'sub_title' => 'Amazon customer returns by SKU',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <h4 class="mb-2">AMZ Returns</h4>

                <div class="d-flex align-items-center flex-wrap gap-2 mb-3">
                    <div class="btn-group ar-period" role="group" aria-label="Period">
                        <button type="button" class="btn btn-sm btn-outline-primary active" data-period="l30">L30</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-period="l90">L90</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-period="lifetime">Lifetime</button>
                    </div>
                    <input type="text" id="ar-search" class="form-control form-control-sm" style="max-width: 280px;" placeholder="Search SKU / parent / reason" autocomplete="off">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="ar-show-all">
                        <label class="form-check-label small" for="ar-show-all">Show SKUs with no returns</label>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="ar-reload" title="Reload"><i class="mdi mdi-refresh"></i></button>
                    <button type="button" class="btn btn-sm btn-success" id="ar-export"><i class="mdi mdi-download"></i> Export CSV</button>
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3" id="ar-badges">
                    <span class="badge bg-danger fs-6 p-2" id="ar-b-qty">Returned units: 0</span>
                    <span class="badge bg-primary fs-6 p-2" id="ar-b-skus">SKUs with returns: 0</span>
                    <span class="badge bg-info fs-6 p-2" id="ar-b-orders">Return orders: 0</span>
                    <span class="badge bg-secondary fs-6 p-2" id="ar-b-fba">FBA: 0</span>
                    <span class="badge bg-secondary fs-6 p-2" id="ar-b-mfn">Merchant fulfilled: 0</span>
                </div>
                <div class="small text-muted mb-2" id="ar-note"></div>
                <div class="alert alert-warning py-2 d-none" id="ar-msg"></div>

                <div id="amz-returns-table"></div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    var DATA_URL = @json(route('amz.returns.data'));
    var period = 'l30';
    var allRows = [];
    var meta = {};
    var table;

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function periodLabel() { return { l30: 'L30', l90: 'L90', lifetime: 'Lifetime' }[period]; }

    function visibleRows() {
        var showAll = $('#ar-show-all').prop('checked');
        return allRows.filter(function (r) { return showAll || r.ret_qty > 0; });
    }

    function updateBadges() {
        var qty = 0, skus = 0, orders = 0, fba = 0, mfn = 0;
        allRows.forEach(function (r) {
            qty += r.ret_qty; orders += r.ret_orders; fba += r.ret_fba; mfn += r.ret_mfn;
            if (r.ret_qty > 0) skus++;
        });
        $('#ar-b-qty').text('Returned units (' + periodLabel() + '): ' + qty.toLocaleString());
        $('#ar-b-skus').text('SKUs with returns: ' + skus.toLocaleString());
        $('#ar-b-orders').text('Return orders: ' + orders.toLocaleString());
        $('#ar-b-fba').text('FBA: ' + fba.toLocaleString());
        $('#ar-b-mfn').text('Merchant fulfilled: ' + mfn.toLocaleString());
        var note = [];
        if (meta.earliest) note.push('Return data from ' + String(meta.earliest).substring(0, 10));
        if (meta.last_sync) note.push('last synced ' + String(meta.last_sync).substring(0, 16).replace('T', ' ') + ' UTC');
        if (meta.total_rows != null) note.push(Number(meta.total_rows).toLocaleString() + ' return lines stored');
        $('#ar-note').text(note.join(' \u00b7 '));
    }

    function numFmt(cell) { var v = cell.getValue(); return v == null || v === '' ? '' : Number(v).toLocaleString(); }

    function buildTable() {
        table = new Tabulator('#amz-returns-table', {
            data: [],
            layout: 'fitDataStretch',
            height: Math.max(420, window.innerHeight - 330) + 'px',
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [50, 100, 250, 500],
            placeholder: 'No returns for this period',
            initialSort: [{ column: 'ret_qty', dir: 'desc' }],
            columns: [
                // ---- first 8 columns: CP Master ----
                { title: 'Image', field: 'image', width: 70, hozAlign: 'center', headerSort: false, cssClass: 'ar-cp-head',
                  formatter: function (c) { var v = c.getValue(); return v ? '<img src="' + esc(v) + '" style="width:36px;height:36px;object-fit:cover;border-radius:4px;" loading="lazy">' : ''; } },
                { title: 'Parent', field: 'parent', minWidth: 110, headerFilter: 'input' },
                { title: 'SKU', field: 'sku', minWidth: 150, headerFilter: 'input',
                  formatter: function (c) {
                      var d = c.getRow().getData();
                      return '<strong>' + esc(d.sku) + '</strong>' + (d.in_cp_master ? '' : ' <span class="badge bg-warning text-dark" title="Returned SKU that is not in CP Master">not in CP</span>');
                  } },
                { title: 'INV', field: 'inv', hozAlign: 'right', width: 80, formatter: numFmt },
                { title: 'OV L30', field: 'ov_l30', hozAlign: 'right', width: 85, formatter: numFmt },
                { title: 'Status', field: 'status', width: 95, headerFilter: 'input' },
                { title: 'CP$', field: 'cp', hozAlign: 'right', width: 80,
                  formatter: function (c) { var v = c.getValue(); return v == null ? '' : '$' + Number(v).toFixed(2); } },
                { title: 'Unit', field: 'unit', width: 80 },

                // ---- reviews from Review Master (/reviews) ----
                @include('partials.analytics-sku-reviews-column', ['marketplace' => 'amazon'])

                // ---- returns for the chosen period ----
                { title: 'Returned Qty', field: 'ret_qty', hozAlign: 'right', width: 110, sorter: 'number',
                  formatter: function (c) { var v = c.getValue(); return v > 0 ? '<strong style="color:#dc3545;">' + v.toLocaleString() + '</strong>' : '<span class="text-muted">0</span>'; } },
                { title: 'Return Orders', field: 'ret_orders', hozAlign: 'right', width: 115, sorter: 'number', formatter: numFmt },
                { title: 'FBA', field: 'ret_fba', hozAlign: 'right', width: 70, sorter: 'number', formatter: numFmt },
                { title: 'Merchant', field: 'ret_mfn', hozAlign: 'right', width: 90, sorter: 'number', formatter: numFmt },
                { title: 'Top Reason', field: 'top_reason', minWidth: 220, headerFilter: 'input' },
                { title: 'Last Return', field: 'last_return', width: 110, hozAlign: 'center' }
            ]
        });
    }

    function render() {
        updateBadges();
        var rows = visibleRows();
        table.setData(rows);
        applySearch();
    }

    function applySearch() {
        var q = ($('#ar-search').val() || '').toLowerCase().trim();
        if (!q) { table.clearFilter(); return; }
        var words = q.split(/\s+/);
        table.setFilter(function (d) {
            var hay = [d.sku, d.parent, d.top_reason, d.status, d.asin].join(' ').toLowerCase();
            return words.every(function (w) { return hay.indexOf(w) !== -1; });
        });
    }

    function load() {
        $('#ar-msg').addClass('d-none');
        $.getJSON(DATA_URL, { period: period }).done(function (res) {
            if (!res.ok) {
                $('#ar-msg').text(res.message || 'Could not load returns.').removeClass('d-none');
            }
            allRows = res.rows || [];
            meta = res;
            render();
            if (res.ok && !res.total_rows) {
                $('#ar-msg').text('No returns stored yet. Run "php artisan amazon:sync-returns --lifetime" on the server to load Amazon\'s return history.').removeClass('d-none');
            }
        }).fail(function () {
            $('#ar-msg').text('Could not load returns.').removeClass('d-none');
        });
    }

    function exportCsv() {
        var rows = table.getData('active');
        var cols = [['parent', 'Parent'], ['sku', 'SKU'], ['inv', 'INV'], ['ov_l30', 'OV L30'], ['status', 'Status'], ['cp', 'CP$'], ['unit', 'Unit'],
            ['ret_qty', 'Returned Qty'], ['ret_orders', 'Return Orders'], ['ret_fba', 'FBA'], ['ret_mfn', 'Merchant'], ['top_reason', 'Top Reason'], ['last_return', 'Last Return']];
        var q = function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
        var lines = [cols.map(function (c) { return q(c[1]); }).join(',')];
        rows.forEach(function (r) { lines.push(cols.map(function (c) { return q(r[c[0]]); }).join(',')); });
        var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'amz-returns-' + period + '.csv';
        a.click();
    }

    $(function () {
        buildTable();
        $('.ar-period').on('click', 'button[data-period]', function () {
            period = $(this).data('period');
            $('.ar-period button').removeClass('active');
            $(this).addClass('active');
            load();
        });
        $('#ar-search').on('input', applySearch);
        $('#ar-show-all').on('change', render);
        $('#ar-reload').on('click', load);
        $('#ar-export').on('click', exportCsv);
        $(window).on('resize', function () { table.setHeight(Math.max(420, window.innerHeight - 330) + 'px'); });
        load();
    });
})();
</script>
@endsection
