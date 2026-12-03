@extends('layouts.vertical', ['title' => '4Seller Orders Upload'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .fs-card { border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 2px 12px rgba(44,110,213,.06); }
        .fs-toolbar { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; margin-bottom:.5rem; }
        .fs-toolbar label > input[type=search] { flex:1; min-width:0; }
        .fs-toolbar label { display:flex; flex-direction:row; align-items:center; gap:.3rem; margin:0; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#475569; white-space:nowrap; }
        .fs-toolbar input, .fs-toolbar select { height:28px; font-size:.78rem; padding-top:.1rem; padding-bottom:.1rem; }
        .fs-toolbar .btn-sm { white-space:nowrap; padding-top:.15rem; padding-bottom:.15rem; font-size:.78rem; }
        .fs-toprow { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; margin-bottom:.5rem; }
        .fs-actions { display:flex; align-items:center; gap:.4rem; margin-left:auto; }
        .fs-actions .btn-sm { white-space:nowrap; padding-top:.15rem; padding-bottom:.15rem; font-size:.78rem; }
        .fs-badges { display:flex; flex-wrap:wrap; gap:.4rem; }
        .fs-badge { display:inline-flex; align-items:baseline; gap:.4rem; border-radius:999px; padding:.15rem .65rem; background:#f8fafc; border:1px solid #e2e8f0; }
        .fs-badge .fs-k { font-size:.64rem; font-weight:700; text-transform:uppercase; color:#64748b; letter-spacing:.03em; }
        .fs-badge .fs-v { font-size:.86rem; font-weight:700; color:#0f172a; }
        .fs-badge.fs-money .fs-v { color:#15803d; }
        .fs-badge.fs-loss .fs-v { color:#b91c1c; }
        #fourseller-table { border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; background:#fff; }
        #fourseller-table .tabulator-header { background:linear-gradient(135deg,#2c6ed5 0%,#1a56b7 100%) !important; }
        #fourseller-table .tabulator-col { background:transparent !important; color:#fff !important; border-right:1px solid rgba(255,255,255,.15); }
        /* Frozen header cells must be opaque, or scrolled columns show through them. */
        #fourseller-table .tabulator-col.tabulator-frozen { background:#2262c6 !important; z-index:5; }
        #fourseller-table .tabulator-col-title { font-size:11px; font-weight:700; text-transform:uppercase; white-space:normal; }
        #fourseller-table .tabulator-header-filter input { border:none; border-radius:4px; padding:3px 5px; font-size:11px; color:#333; }
        #fourseller-table .tabulator-cell { font-size:12.5px; color:#334155; }
        #fourseller-table .tabulator-row:nth-child(even) { background:#f8fafc; }
        #fourseller-table .tabulator-row:hover { background:#e8f0fe !important; }
        #fs-col-dropdown { max-height:70vh; overflow-y:auto; width:min(860px, 94vw); padding:.6rem .8rem; }
        #fs-col-dropdown.show { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:.2rem 1rem; }
        @media (max-width: 760px) { #fs-col-dropdown.show { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
        #fs-col-dropdown .fs-col-group-title { font-size:.68rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#1e3a8a; border-bottom:2px solid #dbeafe; padding-bottom:3px; margin-bottom:4px; }
        #fs-col-dropdown label { display:flex; gap:.4rem; align-items:center; font-size:.8rem; padding:2px 0; margin:0; white-space:nowrap; cursor:pointer; }
        .fs-title { font-size:.8rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#1e3a8a; white-space:nowrap; }
        .fs-chip { display:inline-block; padding:1px 8px; border-radius:999px; font-size:10.5px; font-weight:700; background:#e2e8f0; color:#334155; }
        .fs-chip.shipped { background:#dcfce7; color:#166534; }
        .fs-chip.cancelled, .fs-chip.canceled { background:#fee2e2; color:#991b1b; }
        .fs-chip.pending, .fs-chip.unshipped { background:#fef9c3; color:#854d0e; }
    </style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.shared/page-title', [
        'page_title' => '4Seller Orders Upload',
        'sub_title' => 'Channels',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card fs-card">
                <div class="card-body">
                    <div class="fs-toprow">
                        <div class="fs-badges" id="fsBadges"></div>
                        <div class="fs-actions">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Columns">
                                    <i class="fas fa-columns"></i>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end" id="fs-col-dropdown"></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-primary" id="fsExport" title="Export page" aria-label="Export page"><i class="fas fa-download"></i></button>
                            <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#fsUploadModal"><i class="fa-solid fa-cloud-arrow-up"></i> Upload orders</button>
                        </div>
                    </div>

                    <div class="fs-toolbar">
                        <label>From <input type="date" id="fsFrom" class="form-control form-control-sm" style="width:125px;"></label>
                        <label>To <input type="date" id="fsTo" class="form-control form-control-sm" style="width:125px;"></label>
                        <label>Shop <select id="fsShop" class="form-select form-select-sm" style="width:120px;"><option value="">All</option></select></label>
                        <label>Status <select id="fsStatus" class="form-select form-select-sm" style="width:110px;"><option value="">All</option></select></label>
                        <label style="min-width:160px;flex:1;">Search
                            <input type="search" id="fsSearch" class="form-control form-control-sm" placeholder="Order, SKU, tracking, product, buyer…">
                        </label>
                    </div>

                    <div id="fourseller-table"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('modal')
    <div class="modal fade" id="fsUploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fs-title mb-0"><i class="fa-solid fa-cloud-arrow-up me-1"></i>Upload 4Seller orders</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="fsUploadForm" class="mb-0">
                    <div class="modal-body">
                        <label class="form-label small mb-1">4Seller order export (.txt, .tsv, .csv, .xlsx)</label>
                        <input type="file" id="fsFile" class="form-control form-control-sm" accept=".txt,.tsv,.csv,.xlsx,.xls" required>
                        <div class="small text-muted mt-1">Re-uploading the same orders updates them; nothing is duplicated.</div>
                        <div id="fsProgressWrap" class="mt-3 d-none">
                            <div class="progress" style="height: 16px;">
                                <div id="fsBar" class="progress-bar progress-bar-striped progress-bar-animated small" role="progressbar" style="width: 0%">0%</div>
                            </div>
                            <div id="fsStatus" class="small text-muted mt-1"></div>
                        </div>
                        <div id="fsResult"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <a href="{{ route('fourseller.orders.upload.template') }}" class="btn btn-sm btn-outline-secondary me-auto"><i class="fa-solid fa-download me-1"></i>Format</a>
                        <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" id="fsBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-upload me-1"></i>Upload</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            const COL_KEY = 'fourseller_hidden_cols_v2';
            // Shown by default; everything else is available from the columns button.
            const DEFAULT_HIDDEN = ['product_id', 'title', 'variant_name', 'sales_link', 'paid_time', 'latest_ship_date',
                'latest_delivery_date', 'cancel_time', 'cancel_reason', 'fulfilment_option', 'shipping_warehouse', 'ship_from',
                'fulfilment_type', 'buyer_name', 'recipient_name', 'phone', 'email', 'address1', 'address2', 'full_address',
                'weight_unit', 'weight', 'length_unit', 'length', 'width', 'height', 'buyer_notes', 'seller_notes',
                'platform_marker', 'source_url', 'product_picture', 'package_number', 'internal_notes', 'platform_number',
                'fba_order_id', 'delivery_instructions'];
            let table = null;

            function esc(s) {
                return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function money(v) {
                if (v === null || v === undefined || v === '') return '';
                const n = Number(v);
                if (isNaN(n)) return esc(v);
                const abs = Math.abs(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                return (n < 0 ? '-$' : '$') + abs;
            }
            function moneyCell(cell) { return money(cell.getValue()); }
            function signedMoneyCell(cell) {
                const v = cell.getValue();
                if (v === null || v === undefined || v === '') return '';
                const n = Number(v);
                return '<span style="color:' + (n < 0 ? '#b91c1c' : '#15803d') + ';font-weight:600;">' + money(n) + '</span>';
            }
            function statusCell(cell) {
                const v = cell.getValue();
                return v ? '<span class="fs-chip ' + esc(String(v).toLowerCase()) + '">' + esc(v) + '</span>' : '';
            }
            function linkCell(cell) {
                const v = cell.getValue();
                return v ? '<a href="' + esc(v) + '" target="_blank" rel="noopener">' + esc(v) + '</a>' : '';
            }
            function params() {
                return {
                    from: document.getElementById('fsFrom').value,
                    to: document.getElementById('fsTo').value,
                    shop: document.getElementById('fsShop').value,
                    status: document.getElementById('fsStatus').value,
                    search: document.getElementById('fsSearch').value.trim(),
                };
            }
            function qs(obj) {
                return Object.keys(obj).filter(k => obj[k] !== '').map(k => encodeURIComponent(k) + '=' + encodeURIComponent(obj[k])).join('&');
            }

            function col(title, field, extra) {
                return Object.assign({ title: title, field: field, headerFilter: 'input', headerFilterLiveFilter: false, minWidth: 90 }, extra || {});
            }
            function moneyCol(title, field) {
                return col(title, field, { hozAlign: 'right', formatter: moneyCell, headerFilter: false, minWidth: 90 });
            }
            function numCol(title, field) {
                return col(title, field, { hozAlign: 'right', headerFilter: false, minWidth: 70 });
            }

            function hiddenCols() {
                try {
                    const saved = localStorage.getItem(COL_KEY);
                    return saved === null ? DEFAULT_HIDDEN.slice() : JSON.parse(saved);
                } catch (_) { return DEFAULT_HIDDEN.slice(); }
            }

            function columns() {
                const hiddenSet = new Set(hiddenCols());
                return [
                    col('Order #', 'order_number', { frozen: true, width: 160, minWidth: 160 }),
                    col('Created', 'create_time', { minWidth: 130 }),
                    col('Platform', 'platform', { minWidth: 80 }),
                    col('Shop', 'shop_name'),
                    col('Status', 'platform_order_status', { formatter: statusCell, minWidth: 100 }),
                    col('Product', 'product_name', { minWidth: 220 }),
                    col('Shop SKU', 'shop_sku', { minWidth: 120 }),
                    col('Stock SKU', 'stock_sku', { minWidth: 120 }),
                    numCol('Qty', 'quantity'),
                    moneyCol('Unit Price', 'unit_price'),
                    moneyCol('Subtotal', 'subtotal'),
                    moneyCol('Ship rec', 'total_shipping_fee'),
                    moneyCol('Ship spent', 'logistics_shipping_fee'),
                    col('Diff', 'ship_diff', {
                        hozAlign: 'right', formatter: signedMoneyCell, headerFilter: false, minWidth: 90,
                        headerTooltip: 'Ship rec minus ship spent. Green means the buyer paid more shipping than it cost.',
                    }),
                    moneyCol('Tax', 'total_tax'),
                    moneyCol('Discount', 'total_discount'),
                    moneyCol('Order Total', 'order_total'),
                    col('Currency', 'currency', { minWidth: 70 }),
                    col('Tracking #', 'tracking_no', { minWidth: 180 }),
                    col('Shipping Service', 'shipping_service'),
                    col('Shipped', 'shipped_time', { minWidth: 130 }),
                    col('Country', 'country', { minWidth: 70 }),
                    col('State', 'state_or_region', { minWidth: 70 }),
                    col('City', 'city'),
                    col('Zip', 'zip_code', { minWidth: 80 }),
                    col('Product ID', 'product_id'),
                    col('Title', 'title', { minWidth: 220 }),
                    col('Variant', 'variant_name'),
                    col('Sales Link', 'sales_link', { formatter: linkCell, minWidth: 160 }),
                    col('Paid', 'paid_time', { minWidth: 130 }),
                    col('Latest Ship Date', 'latest_ship_date', { minWidth: 130 }),
                    col('Latest Delivery', 'latest_delivery_date', { minWidth: 130 }),
                    col('Cancelled At', 'cancel_time', { minWidth: 130 }),
                    col('Cancel Reason', 'cancel_reason'),
                    col('Fulfilment Option', 'fulfilment_option'),
                    col('Warehouse', 'shipping_warehouse'),
                    col('Ship From', 'ship_from', { minWidth: 200 }),
                    col('Fulfilment Type', 'fulfilment_type'),
                    col('Buyer', 'buyer_name'),
                    col('Recipient', 'recipient_name'),
                    col('Phone', 'phone'),
                    col('Email', 'email', { minWidth: 180 }),
                    col('Address 1', 'address1', { minWidth: 180 }),
                    col('Address 2', 'address2'),
                    col('Full Address', 'full_address', { minWidth: 260 }),
                    col('Weight Unit', 'weight_unit', { minWidth: 60 }),
                    numCol('Weight', 'weight'),
                    col('Length Unit', 'length_unit', { minWidth: 60 }),
                    numCol('Length', 'length'),
                    numCol('Width', 'width'),
                    numCol('Height', 'height'),
                    col('Buyer Notes', 'buyer_notes', { minWidth: 160 }),
                    col('Seller Notes', 'seller_notes', { minWidth: 160 }),
                    col('Platform Marker', 'platform_marker'),
                    col('Source URL', 'source_url', { formatter: linkCell, minWidth: 160 }),
                    col('Product Picture', 'product_picture', { formatter: linkCell, minWidth: 160 }),
                    col('Package #', 'package_number'),
                    col('Internal Notes', 'internal_notes', { minWidth: 160 }),
                    col('Platform #', 'platform_number'),
                    col('FBA Order ID', 'fba_order_id'),
                    col('Delivery Instructions', 'delivery_instructions', { minWidth: 180 }),
                ].map(function (c) {
                    // Hidden columns are applied in the definition (not hide() after build) so the frozen
                    // column measures its header and body together.
                    if (hiddenSet.has(c.field)) c.visible = false;
                    return c;
                });
            }

            // Column picker layout: one dropdown column per group. Fields not listed fall into "Other".
            const PICKER_GROUPS = [
                ['Basic', ['order_number', 'create_time', 'platform', 'shop_name', 'platform_order_status', 'product_name',
                    'shop_sku', 'stock_sku', 'quantity', 'product_id', 'title', 'variant_name', 'sales_link']],
                ['Money & Shipping', ['unit_price', 'subtotal', 'total_shipping_fee', 'logistics_shipping_fee', 'ship_diff',
                    'total_tax', 'total_discount', 'order_total', 'currency', 'tracking_no', 'shipping_service',
                    'fulfilment_option', 'fulfilment_type', 'shipping_warehouse', 'ship_from']],
                ['Customer & Address', ['buyer_name', 'recipient_name', 'phone', 'email', 'country', 'state_or_region',
                    'city', 'zip_code', 'address1', 'address2', 'full_address', 'delivery_instructions', 'buyer_notes']],
                ['Other', []],
            ];

            function buildColumnPicker() {
                const menu = document.getElementById('fs-col-dropdown');
                if (!menu || !table) return;
                const hidden = new Set(hiddenCols());
                menu.innerHTML = '';
                const groupOf = function (field) {
                    for (let i = 0; i < PICKER_GROUPS.length - 1; i++) {
                        if (PICKER_GROUPS[i][1].indexOf(field) !== -1) return i;
                    }
                    return PICKER_GROUPS.length - 1;
                };
                const holders = PICKER_GROUPS.map(function (g) {
                    const box = document.createElement('div');
                    box.className = 'fs-col-group';
                    const h = document.createElement('div');
                    h.className = 'fs-col-group-title';
                    h.textContent = g[0];
                    box.appendChild(h);
                    menu.appendChild(box);
                    return box;
                });
                // Keep each group in the same order as the table.
                table.getColumns().forEach(function (c) {
                    const def = c.getDefinition();
                    if (!def.field) return;
                    const row = document.createElement('label');
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = !hidden.has(def.field);
                    cb.addEventListener('change', function () {
                        const now = new Set(hiddenCols());
                        if (cb.checked) { c.show(); now.delete(def.field); } else { c.hide(); now.add(def.field); }
                        localStorage.setItem(COL_KEY, JSON.stringify(Array.from(now)));
                        table.redraw(true); // re-measure header + frozen column
                    });
                    row.appendChild(cb);
                    row.appendChild(document.createTextNode(def.title));
                    holders[groupOf(def.field)].appendChild(row);
                });
            }

            function buildTable() {
                if (table) table.destroy();
                table = new Tabulator('#fourseller-table', {
                    layout: 'fitDataStretch',
                    height: 'calc(100vh - 270px)',
                    placeholder: 'No 4Seller orders for these filters yet.',
                    pagination: true,
                    paginationMode: 'remote',
                    paginationSize: 100,
                    paginationSizeSelector: [50, 100, 250, 500, 1000],
                    paginationCounter: 'rows',
                    sortMode: 'remote',
                    filterMode: 'remote',
                    ajaxURL: '{{ route('fourseller.orders.upload.data') }}',
                    ajaxParams: params,
                    ajaxResponse: function (url, p, response) { return response; },
                    columns: columns(),
                });
                table.on('tableBuilt', function () {
                    buildColumnPicker();
                    table.redraw(true);
                });
            }

            function setOptions(id, values) {
                const sel = document.getElementById(id);
                const current = sel.value;
                sel.innerHTML = '<option value="">All</option>' + (values || []).map(v => '<option value="' + esc(v) + '">' + esc(v) + '</option>').join('');
                sel.value = current;
            }

            function badge(k, v, cls, title) {
                return '<div class="fs-badge ' + (cls || '') + '"' + (title ? ' title="' + esc(title) + '"' : '') + '><div class="fs-k">' + esc(k) + '</div><div class="fs-v">' + v + '</div></div>';
            }

            async function loadSummary() {
                const res = await fetch('{{ route('fourseller.orders.upload.summary') }}?' + qs(params()), { headers: { Accept: 'application/json' } });
                const json = await res.json();
                const t = json.totals || {};
                const diff = Number(t.ship_diff || 0);
                document.getElementById('fsBadges').innerHTML =
                    badge('Orders', Number(t.orders || 0).toLocaleString(), '', 'Distinct orders') +
                    badge('Rows', Number(t.rows || 0).toLocaleString(), '', 'Order lines uploaded') +
                    badge('Units', Number(t.units || 0).toLocaleString()) +
                    badge('Ord total', money(t.order_total || 0), 'fs-money', 'Sum of order totals, once per order.') +
                    badge('Subtotal', money(t.subtotal || 0), 'fs-money') +
                    badge('Tax', money(t.tax || 0), 'fs-money') +
                    badge('Discount', money(t.discount || 0), 'fs-money') +
                    badge('Ship rec', money(t.ship_rec || 0), 'fs-money', 'Shipping the buyer paid (once per order).') +
                    badge('Ship spent', money(t.ship_spent || 0), 'fs-money', 'Logistics shipping fee (once per order).') +
                    badge('Diff', money(diff), diff < 0 ? 'fs-loss' : 'fs-money', 'Ship rec minus ship spent.');
                const f = json.filters || {};
                setOptions('fsShop', f.shops);
                setOptions('fsStatus', f.statuses);
            }

            function refresh() {
                if (table) table.setData();
                loadSummary();
            }
            window.fsRefresh = refresh;

            document.addEventListener('DOMContentLoaded', function () {
                ['fsFrom', 'fsTo', 'fsShop', 'fsStatus'].forEach(id => document.getElementById(id).addEventListener('change', refresh));
                let timer = null;
                document.getElementById('fsSearch').addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(refresh, 350);
                });
                document.getElementById('fsExport').addEventListener('click', function () {
                    if (table) table.download('csv', 'fourseller_orders_page.csv');
                });
                loadSummary().finally(buildTable);
            });
        })();
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const CHUNK = 200;
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const form = document.getElementById('fsUploadForm');
            const btn = document.getElementById('fsBtn');
            const bar = document.getElementById('fsBar');
            const wrap = document.getElementById('fsProgressWrap');
            const status = document.getElementById('fsStatus');
            const result = document.getElementById('fsResult');

            function setProgress(pct, text) {
                pct = Math.max(0, Math.min(100, Math.round(pct)));
                bar.style.width = pct + '%';
                bar.textContent = pct + '%';
                status.textContent = text || '';
            }

            function fail(msg) {
                bar.classList.remove('progress-bar-animated');
                bar.classList.add('bg-danger');
                result.innerHTML = '<div class="alert alert-danger py-1 px-2 mt-1 mb-0 small"></div>';
                result.firstChild.textContent = msg;
                btn.disabled = false;
            }

            async function post(url, body, isForm) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: Object.assign({ 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        isForm ? {} : { 'Content-Type': 'application/json' }),
                    body: isForm ? body : JSON.stringify(body),
                });
                let json = {};
                try { json = await res.json(); } catch (e) {}
                if (!res.ok) {
                    const first = json.errors ? Object.values(json.errors)[0][0] : null;
                    throw new Error(first || json.message || ('Request failed (' + res.status + ')'));
                }
                return json;
            }

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const file = document.getElementById('fsFile').files[0];
                if (!file) return;

                btn.disabled = true;
                result.innerHTML = '';
                bar.classList.remove('bg-danger');
                bar.classList.add('progress-bar-animated');
                wrap.classList.remove('d-none');
                setProgress(0, 'Uploading and reading ' + file.name + '...');

                try {
                    const fd = new FormData();
                    fd.append('file', file);
                    const prep = await post(@json(route('fourseller.orders.upload.prepare')), fd, true);

                    let offset = 0, created = 0, updated = 0;
                    if (prep.total === 0) {
                        setProgress(100, 'No rows to import.');
                    }
                    while (prep.total > 0) {
                        const r = await post(@json(route('fourseller.orders.upload.chunk')),
                            { token: prep.token, offset: offset, limit: CHUNK });
                        created += r.created;
                        updated += r.updated;
                        offset = r.next_offset;
                        setProgress(offset / prep.total * 100,
                            offset + ' / ' + prep.total + ' rows (' + created + ' new, ' + updated + ' updated)');
                        if (r.done) break;
                        if (r.processed === 0) throw new Error('Import stopped unexpectedly at row ' + offset + '.');
                    }

                    bar.classList.remove('progress-bar-animated');
                    bar.classList.add('bg-success');
                    const box = document.createElement('div');
                    box.className = 'alert alert-success py-1 px-2 mt-1 mb-0 small';
                    box.textContent = 'Done: ' + prep.total + ' rows imported (' + created + ' new, ' + updated +
                        ' updated), ' + prep.skipped + ' skipped.';
                    (prep.errors || []).forEach(function (m) {
                        const d = document.createElement('div');
                        d.className = 'small text-danger';
                        d.textContent = m;
                        box.appendChild(d);
                    });
                    result.appendChild(box);
                    btn.disabled = false;
                    setTimeout(function () { if (window.fsRefresh) window.fsRefresh(); }, 1500);
                } catch (err) {
                    fail(err.message);
                }
            });
        });
    </script>
@endsection
