@extends('layouts.vertical', ['title' => 'Depop Ads', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #depop-ads-table .tabulator-header .tabulator-col { cursor: pointer; }
        .depop-boost { background: #fff3cd; font-weight: 700; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Depop Ads',
        'sub_title' => 'Upload the Depop sales / fees sheet. "Boosting fee" is the Depop ad spend.',
    ])

    <div class="card shadow-sm">
        <div class="card-body py-2">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <span class="badge bg-primary fs-6 p-2" id="dp-b-rows">SALES: 0</span>
                <span class="badge bg-secondary fs-6 p-2" id="dp-b-price">ITEM PRICE: $0.00</span>
                <span class="badge bg-info fs-6 p-2" id="dp-b-total">TOTAL: $0.00</span>
                <span class="badge bg-warning text-dark fs-6 p-2" id="dp-b-boosted">BOOSTED SALES: 0</span>
                <span class="badge bg-danger fs-6 p-2" id="dp-b-fee">BOOSTING FEE: $0.00</span>
                <span class="badge bg-dark fs-6 p-2" id="dp-b-acos" title="Boosting fee ÷ item price of the boosted sales">BOOST ACOS: -</span>
                <span class="badge bg-success fs-6 p-2" id="dp-b-fees" title="Depop fee + Depop Payments fee + Buyer Marketplace fee">DEPOP FEES: $0.00</span>
                <span class="text-muted small ms-1" id="dp-last"></span>

                <div class="ms-auto d-flex align-items-center flex-wrap gap-2">
                    <input type="text" id="dp-f-sku" class="form-control form-control-sm" style="width:150px;" placeholder="SKU…" autocomplete="off">
                    <input type="date" id="dp-f-from" class="form-control form-control-sm" style="width:140px;" title="Sale date from">
                    <input type="date" id="dp-f-to" class="form-control form-control-sm" style="width:140px;" title="Sale date to">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="dp-f-boost">
                        <label class="form-check-label small" for="dp-f-boost">Boosted only</label>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="dp-csv" title="Export CSV"><i class="fas fa-file-export"></i></button>
                    <button type="button" class="btn btn-sm btn-success" id="dp-upload-btn"><i class="fas fa-upload me-1"></i>Upload sheet</button>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div id="depop-ads-table" style="height: max(360px, calc(100vh - 330px));"></div>
        </div>
    </div>

    <div class="modal fade" id="dp-upload-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-upload me-2"></i>Upload Depop sheet</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">
                        The Depop sales / fees export (tab, comma or semicolon separated text, or .xlsx). Needs the
                        <strong>Date of sale</strong>, <strong>SKU</strong>, <strong>Item price</strong> and <strong>Boosting fee</strong> columns.
                        Uploading the same sheet again updates the existing rows instead of duplicating them.
                        Buyer name and address columns are not saved.
                    </p>
                    <input type="file" id="dp-file" class="form-control">
                    <div class="alert d-none mt-3 mb-0" id="dp-upload-msg"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-success" id="dp-upload-go"><i class="fas fa-upload me-1"></i>Upload</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    const DATA_URL = "{{ route('depop.ads.data') }}";
    const UPLOAD_URL = "{{ route('depop.ads.upload') }}";
    const CSRF = "{{ csrf_token() }}";

    function money(n) { return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function moneyCell(c) { const v = c.getValue(); return (v === null || v === undefined || v === '') ? '' : money(v); }

    $(function() {
        const table = new Tabulator('#depop-ads-table', {
            ajaxURL: DATA_URL,
            ajaxResponse: function(_u, _p, resp) {
                const l = resp && resp.last_upload;
                $('#dp-last').text(l ? 'Last upload: ' + l.file + ' · ' + l.at + (l.by ? ' · ' + l.by : '') : 'No sheet uploaded yet.');
                return (resp && resp.data) || [];
            },
            layout: 'fitData',
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [50, 100, 250, 500],
            placeholder: 'No Depop sheet uploaded yet - click "Upload sheet".',
            initialSort: [{ column: 'sale_date', dir: 'desc' }],
            columns: [
                { title: 'Date of sale', field: 'sale_date', width: 110, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'Time', field: 'sale_time', width: 80, hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'Listed', field: 'listing_date', width: 105, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'SKU', field: 'sku', width: 170, sorter: 'string', tooltip: true },
                { title: 'Buyer', field: 'buyer', width: 130, sorter: 'string' },
                { title: 'Category', field: 'category', width: 90, sorter: 'string' },
                { title: 'Brand', field: 'brand', width: 100, sorter: 'string' },
                { title: 'Description', field: 'description', width: 260, tooltip: function(e, cell) { return String(cell.getValue() || '').slice(0, 600); },
                  formatter: function(c) { const v = String(c.getValue() || ''); const first = v.replace(/^About Item\s*/i, '').split(/\n/).filter(Boolean)[0] || ''; return $('<div>').text(first.slice(0, 90)).html(); } },
                { title: 'Bundle', field: 'bundle', width: 70, hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'Item price', field: 'item_price', width: 95, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Buyer ship', field: 'buyer_shipping_cost', width: 95, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Total', field: 'total', width: 85, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'USPS', field: 'usps_cost', width: 80, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Depop fee', field: 'depop_fee', width: 90, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Payments fee', field: 'depop_payments_fee', width: 105, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Marketplace fee', field: 'buyer_marketplace_fee', width: 120, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Boosting fee', field: 'boosting_fee', width: 105, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center',
                  headerTooltip: 'Depop ad spend (boost) for this sale',
                  formatter: function(c) { const v = c.getValue(); if (v == null || v === '') { return ''; } return '<span class="depop-boost px-1 rounded">' + money(v) + '</span>'; } },
                { title: 'Sales tax', field: 'us_sales_tax', width: 90, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
                { title: 'Payment', field: 'payment_type', width: 85, hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'Payout', field: 'payout_arrival_date', width: 105, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center' },
                { title: 'Refunded', field: 'refunded_to_buyer', width: 90, sorter: 'number', hozAlign: 'right', headerHozAlign: 'center', formatter: moneyCell },
            ],
        });

        function sum(rows, k) { return rows.reduce(function(a, r) { return a + Number(r[k] || 0); }, 0); }
        function badges() {
            const rows = table.getData('active');
            const boosted = rows.filter(function(r) { return Number(r.boosting_fee || 0) > 0; });
            const fee = sum(boosted, 'boosting_fee'), boostedPrice = sum(boosted, 'item_price');
            $('#dp-b-rows').text('SALES: ' + rows.length.toLocaleString());
            $('#dp-b-price').text('ITEM PRICE: ' + money(sum(rows, 'item_price')));
            $('#dp-b-total').text('TOTAL: ' + money(sum(rows, 'total')));
            $('#dp-b-boosted').text('BOOSTED SALES: ' + boosted.length.toLocaleString());
            $('#dp-b-fee').text('BOOSTING FEE: ' + money(fee));
            $('#dp-b-acos').text('BOOST ACOS: ' + (boostedPrice > 0 ? (fee / boostedPrice * 100).toFixed(1) + '%' : '-'));
            $('#dp-b-fees').text('DEPOP FEES: ' + money(sum(rows, 'depop_fee') + sum(rows, 'depop_payments_fee') + sum(rows, 'buyer_marketplace_fee')));
        }
        table.on('dataLoaded', badges);
        table.on('dataFiltered', badges);

        function applyFilters() {
            const sku = $('#dp-f-sku').val().trim().toLowerCase(), from = $('#dp-f-from').val(), to = $('#dp-f-to').val(), boost = $('#dp-f-boost').prop('checked');
            table.setFilter(function(r) {
                if (sku && String(r.sku || '').toLowerCase().indexOf(sku) === -1) { return false; }
                if (from && (!r.sale_date || r.sale_date < from)) { return false; }
                if (to && (!r.sale_date || r.sale_date > to)) { return false; }
                if (boost && !(Number(r.boosting_fee || 0) > 0)) { return false; }
                return true;
            });
        }
        $('#dp-f-sku').on('input', applyFilters);
        $('#dp-f-from, #dp-f-to, #dp-f-boost').on('change', applyFilters);
        $('#dp-csv').on('click', function() { table.download('csv', 'depop_ads.csv'); });

        const modal = new bootstrap.Modal(document.getElementById('dp-upload-modal'));
        $('#dp-upload-btn').on('click', function() { $('#dp-file').val(''); $('#dp-upload-msg').addClass('d-none'); modal.show(); });
        $('#dp-upload-go').on('click', function() {
            const f = $('#dp-file')[0].files[0];
            const msg = $('#dp-upload-msg');
            if (!f) { msg.removeClass('d-none alert-success').addClass('alert-danger').text('Choose the Depop sheet first.'); return; }
            const fd = new FormData();
            fd.append('sheet', f);
            const btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Uploading…');
            $.ajax({ url: UPLOAD_URL, method: 'POST', data: fd, processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': CSRF } })
                .done(function(r) {
                    const x = r.result || {};
                    msg.removeClass('d-none alert-danger').addClass('alert-success')
                       .text('Saved ' + x.rows + ' sales (' + x.inserted + ' new, ' + x.updated + ' updated). ' + x.boosted + ' boosted, boosting fee ' + money(x.boosting_fee) + '.');
                    table.setData(DATA_URL);
                })
                .fail(function(x) {
                    const j = x.responseJSON || {};
                    const firstErr = j.errors ? Object.values(j.errors)[0][0] : null;
                    msg.removeClass('d-none alert-success').addClass('alert-danger').text(j.message || firstErr || 'Upload failed (' + x.status + ').');
                })
                .always(function() { btn.prop('disabled', false).html('<i class="fas fa-upload me-1"></i>Upload'); });
        });
    });
</script>
@endsection
