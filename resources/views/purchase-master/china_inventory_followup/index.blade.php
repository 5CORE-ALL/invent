@extends('layouts.vertical', ['title' => 'China Inventory Followup'])
@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <style>
        .cif-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 10px; }
        .cif-toolbar .cif-search { max-width: 280px; }
        #cif-table .tabulator-header { background: #D8F3F3; border-bottom: 1px solid #403f3f; }
        #cif-table .tabulator-header .tabulator-col { background: #3bc0c3; color: #fff; font-weight: 700; border-right: 1px solid #fff; }
        #cif-table .tabulator-header .tabulator-col .tabulator-col-content { padding: 10px 8px; }
        #cif-table .tabulator-row:nth-child(even) { background-color: #f8fafc; }
        #cif-table .tabulator-row:hover { background-color: #dbeafe; }
        #cif-table .tabulator-cell { padding: 7px 8px; font-size: 0.9rem; }
        #cif-table .tabulator-row.cif-received-row,
        #cif-table .tabulator-row.cif-received-row:hover { background-color: #d1fae5 !important; }
        #cif-table .cif-remarks { white-space: normal; word-break: break-word; line-height: 1.25; }
        #cifRecdModal .cif-hist { max-height: 240px; overflow: auto; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
        #cifRecdModal .cif-hist-item { padding: 8px 12px; border-bottom: 1px solid #e2e8f0; font-size: .85rem; }
        #cifRecdModal .cif-hist-item:last-child { border-bottom: 0; }
        #cifRecdModal .cif-hist-meta { color: #64748b; font-size: .78rem; }
        .cif-img { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }

        #cifAddModal .cif-section { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; background: #f8fafc; }
        #cifAddModal .cif-section-title { font-weight: 700; font-size: .85rem; color: #334155; margin-bottom: 8px; text-transform: uppercase; letter-spacing: .03em; }
        #cifAddModal .cif-item-row { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 8px; }
        #cifAddModal .cif-item-row .cif-sku-wrap { flex: 1 1 auto; min-width: 0; }
        #cifAddModal .cif-item-row .cif-qty { flex: 0 0 120px; }
        #cifAddModal .select2-container { width: 100% !important; }
    </style>
@endsection
@section('content')
    @include('layouts.shared.page-title', ['page_title' => 'China Inventory Followup', 'sub_title' => 'Purchase'])

    <div class="row">
        <div class="col-12">
            <div id="cif-flash" class="alert d-none py-2" role="alert"></div>
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="mb-0">China Inventory Followup</h4>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary fs-6" title="Rows in the current view">
                                Rows: <span id="cif-total">0</span>
                            </span>
                            <span class="badge bg-info fs-6" title="Total QTY of goods not yet marked received (current view)">
                                Items: <span id="cif-items-total">0</span>
                            </span>
                            <span class="badge bg-warning text-dark fs-6" title="Sum of Amt Cal (Qty × CP) of goods not yet marked received (current view)">
                                Amt: <span id="cif-amt-total">0</span>
                            </span>
                            <button type="button" id="cif-add-btn" class="btn btn-success">
                                <i class="fas fa-plus"></i><i class="fas fa-plus me-1"></i> Add
                            </button>
                        </div>
                    </div>
                    <div class="cif-toolbar">
                        <input type="text" id="cif-search" class="form-control form-control-sm border-primary cif-search"
                            placeholder="Search parent, SKU or supplier…" autocomplete="off">
                        <button type="button" id="cif-refresh" class="btn btn-sm btn-outline-secondary" title="Reload data">
                            <i class="fas fa-rotate"></i> Refresh
                        </button>
                        <span id="cif-loading" class="text-muted small d-none"><i class="fas fa-spinner fa-spin"></i> Loading…</span>
                    </div>
                    <div id="cif-table"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- ++ Add modal --}}
    <div class="modal fade" id="cifAddModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add to China Inventory Followup</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="cif-modal-error" class="alert alert-danger py-2 d-none"></div>

                    <div class="cif-section">
                        <div class="cif-section-title">1. Supplier, Container No &amp; Forwarder</div>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label small mb-1" for="cif-supplier">Supplier <span class="text-danger">*</span></label>
                                <select id="cif-supplier" class="form-select" aria-label="Supplier">
                                    <option value=""></option>
                                    @foreach ($suppliers as $name)
                                        <option value="{{ $name }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1" for="cif-container">Container No</label>
                                <select id="cif-container" class="form-select" aria-label="Container No">
                                    <option value=""></option>
                                    @foreach ($containerNos as $no)
                                        <option value="{{ $no }}">{{ preg_replace('/^container\s*/i', 'CNTR ', $no) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1" for="cif-forwarder">Forwarder</label>
                                <select id="cif-forwarder" class="form-select" aria-label="Forwarder">
                                    <option value=""></option>
                                    @foreach ($forwarders as $name)
                                        <option value="{{ $name }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="cif-section">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="cif-section-title mb-0">2. SKU &amp; Qty</div>
                            <button type="button" id="cif-add-row" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-plus"></i> Add SKU
                            </button>
                        </div>
                        <div id="cif-items"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="cif-save">Save</button>
                </div>
            </div>
        </div>
    </div>
    {{-- Recd modal: details / remarks + user history --}}
    <div class="modal fade" id="cifRecdModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cif-recd-title">Mark as received</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="cif-recd-error" class="alert alert-danger py-2 d-none"></div>
                    <div class="small text-muted mb-2" id="cif-recd-info"></div>
                    <label class="form-label" for="cif-recd-remarks">Details / Remarks <span class="text-danger">*</span></label>
                    <textarea id="cif-recd-remarks" class="form-control" rows="4" maxlength="5000"
                        placeholder="Enter received details / remarks"></textarea>

                    <div class="mt-3">
                        <div class="fw-bold small text-uppercase text-secondary mb-1">History</div>
                        <div class="cif-hist" id="cif-recd-history"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="cif-recd-save">Mark Received</button>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection
@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const URLS = {
                data: @json(route('china.inventory.followup.data')),
                store: @json(route('china.inventory.followup.store')),
                base: @json(url('/china-inventory-followup')),
            };
            const CSRF = @json(csrf_token());
            const $ = (id) => document.getElementById(id);
            const jq = window.jQuery;
            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            let table = null;
            let skuOptions = []; // [{sku, parent}]

            function flash(type, message) {
                const el = $('cif-flash');
                el.className = 'alert alert-' + type + ' py-2';
                el.textContent = message;
                clearTimeout(flash._t);
                flash._t = setTimeout(() => el.classList.add('d-none'), 7000);
            }

            const fmtMoney = (n) => Number(n).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});

            function updateTotal() {
                if (!table) return;
                const rows = table.getData('active');
                $('cif-total').textContent = rows.length.toLocaleString();
                // Items / Amt badges only count goods that are NOT marked received (current filter applies).
                const pending = rows.filter((r) => !r.is_received);
                $('cif-items-total').textContent = pending.reduce((s, r) => s + (Number(r.qty) || 0), 0).toLocaleString();
                $('cif-amt-total').textContent = fmtMoney(pending.reduce((s, r) => s + (Number(r.amt) || 0), 0));
            }

            function applySearch() {
                const q = $('cif-search').value.trim().toLowerCase();
                if (!q) { table.clearFilter(); return; }
                table.setFilter((row) =>
                    String(row.parent || '').toLowerCase().includes(q)
                    || String(row.sku || '').toLowerCase().includes(q)
                    || String(row.supplier || '').toLowerCase().includes(q)
                    || String(row.container_no || '').toLowerCase().includes(q)
                    || String(row.forwarder || '').toLowerCase().includes(q));
            }

            function buildTable() {
                table = new Tabulator('#cif-table', {
                    data: [],
                    height: '70vh',
                    layout: 'fitColumns',
                    placeholder: 'No entries yet — click "++ Add" to add SKUs',
                    index: 'id',
                    pagination: true,
                    paginationSize: 100,
                    paginationSizeSelector: [50, 100, 200, 500],
                    paginationCounter: 'rows',
                    // Received rows always sort to the bottom (this hidden key is kept as the first sort level).
                    initialSort: [{column: 'is_received', dir: 'asc'}],
                    rowFormatter: (row) => {
                        row.getElement().classList.toggle('cif-received-row', !!row.getData().is_received);
                    },
                    columns: [
                        {title: 'Received?', field: 'is_received', sorter: 'number', visible: false, download: false},
                        {title: 'Image', field: 'image', headerSort: false, hozAlign: 'center', width: 90,
                            formatter: (cell) => {
                                const v = cell.getValue();
                                return v ? '<img class="cif-img" loading="lazy" src="' + esc(v) + '" alt="">' : '-';
                            }},
                        {title: 'Parent', field: 'parent', sorter: 'string', minWidth: 128, widthGrow: 1.6,
                            sorterParams: {locale: true},
                            formatter: (cell) => esc(cell.getValue()) || '-'},
                        {title: 'SKU', field: 'sku', sorter: 'string', minWidth: 160, widthGrow: 2.4,
                            sorterParams: {locale: true},
                            formatter: (cell) => esc(cell.getValue()) || '-'},
                        {title: 'Supplier', field: 'supplier', sorter: 'string', minWidth: 140, widthGrow: 1.6,
                            sorterParams: {locale: true},
                            formatter: (cell) => esc(cell.getValue()) || '<span class="text-muted">-</span>'},
                        {title: 'Container No', field: 'container_no', sorter: 'string', minWidth: 120, widthGrow: 1.2,
                            sorterParams: {locale: true},
                            // "Container 106" is shown short as "CNTR 106" (same as the Quotations Container page).
                            formatter: (cell) => {
                                const v = String(cell.getValue() || '');
                                return v ? '<b title="' + esc(v) + '">' + esc(v.replace(/^container\s*/i, 'CNTR ')) + '</b>' : '<span class="text-muted">-</span>';
                            }},
                        {title: 'Forwarder', field: 'forwarder', sorter: 'string', minWidth: 120, widthGrow: 1.2,
                            sorterParams: {locale: true},
                            formatter: (cell) => esc(cell.getValue()) || '<span class="text-muted">-</span>'},
                        {title: 'Qty', field: 'qty', sorter: 'number', hozAlign: 'center', width: 100,
                            formatter: (cell) => '<b>' + (Number(cell.getValue()) || 0).toLocaleString() + '</b>'},
                        {title: 'CP', field: 'cp', sorter: 'number', hozAlign: 'center', width: 90,
                            headerTooltip: 'Cost price from CP Master',
                            sorterParams: {alignEmptyValues: 'bottom'},
                            formatter: (cell) => {
                                const v = cell.getValue();
                                return (v === null || v === undefined || v === '') ? '<span class="text-muted">-</span>' : fmtMoney(v);
                            }},
                        {title: 'Amt Cal', field: 'amt', sorter: 'number', hozAlign: 'center', width: 110,
                            headerTooltip: 'Qty × CP',
                            sorterParams: {alignEmptyValues: 'bottom'},
                            formatter: (cell) => {
                                const v = cell.getValue();
                                return (v === null || v === undefined || v === '') ? '<span class="text-muted">-</span>' : '<b>' + fmtMoney(v) + '</b>';
                            }},
                        {title: 'Received', field: 'received_at', sorter: 'string', hozAlign: 'center', minWidth: 120, widthGrow: 1.2,
                            formatter: (cell) => {
                                const d = cell.getRow().getData();
                                if (!d.is_received) return '<span class="text-muted">-</span>';
                                return '<span title="' + esc(d.received_at_full) + '">' + esc(d.received_at) + '</span><br><small class="text-muted">' + esc(d.received_by) + '</small>';
                            }},
                        {title: 'Remarks', field: 'received_remarks', sorter: 'string', minWidth: 140, widthGrow: 2,
                            formatter: (cell) => {
                                const v = String(cell.getValue() || '');
                                return v ? '<div class="cif-remarks">' + esc(v) + '</div>' : '<span class="text-muted">-</span>';
                            }},
                        {title: 'Recd', field: 'recd', headerSort: false, hozAlign: 'center', headerHozAlign: 'center', width: 100,
                            formatter: (cell) => cell.getRow().getData().is_received
                                ? '<button type="button" class="btn btn-sm btn-success cif-recd-btn" title="Received — click to view history / update remarks"><i class="fas fa-check"></i> Recd</button>'
                                : '<button type="button" class="btn btn-sm btn-outline-success cif-recd-btn" title="Mark as received">Recd</button>',
                            cellClick: (e, cell) => {
                                if (!e.target.closest('.cif-recd-btn')) return;
                                e.stopPropagation();
                                openRecd(cell.getRow().getData());
                            }},
                    ],
                });
                table.on('dataFiltered', updateTotal);
                table.on('dataLoaded', updateTotal);
                // A header click replaces the sort list; put the received-last key back in front.
                table.on('dataSorted', (sorters) => {
                    if (!sorters.length || sorters[0].field === 'is_received') return;
                    table.setSort([{column: 'is_received', dir: 'asc'}]
                        .concat(sorters.map((s) => ({column: s.field, dir: s.dir}))));
                });
            }

            async function load() {
                $('cif-loading').classList.remove('d-none');
                try {
                    const res = await fetch(URLS.data, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Could not load data.');
                    skuOptions = json.skus || [];
                    await table.setData(json.entries || []);
                    applySearch();
                    updateTotal();
                } catch (err) {
                    flash('danger', err.message);
                } finally {
                    $('cif-loading').classList.add('d-none');
                }
            }

            // ------------------------------------------------------------ ++ Add modal
            const modalEl = $('cifAddModal');
            const $supplier = jq('#cif-supplier');
            const $container = jq('#cif-container');
            const $forwarder = jq('#cif-forwarder');

            function initHeaderSelects() {
                [[$supplier, 'Select supplier…'], [$container, 'Select container no…'], [$forwarder, 'Select forwarder…']]
                    .forEach(([$el, placeholder]) => {
                        if ($el.data('select2')) return;
                        $el.select2({
                            theme: 'bootstrap-5',
                            dropdownParent: jq(modalEl),
                            placeholder,
                            allowClear: true,
                            width: '100%',
                        });
                    });
            }

            function addItemRow() {
                const row = document.createElement('div');
                row.className = 'cif-item-row';
                row.innerHTML =
                    '<div class="cif-sku-wrap"><select class="form-select cif-sku" aria-label="SKU"><option value=""></option></select></div>' +
                    '<input type="number" class="form-control cif-qty" min="1" step="1" placeholder="Qty" aria-label="Qty">' +
                    '<button type="button" class="btn btn-outline-danger cif-remove" title="Remove row"><i class="fas fa-times"></i></button>';
                $('cif-items').appendChild(row);

                const sel = row.querySelector('.cif-sku');
                const frag = document.createDocumentFragment();
                skuOptions.forEach((o) => frag.appendChild(new Option(o.sku, o.sku, false, false)));
                sel.appendChild(frag);
                jq(sel).select2({
                    theme: 'bootstrap-5',
                    dropdownParent: jq(modalEl),
                    placeholder: 'Select SKU…',
                    allowClear: true,
                    width: '100%',
                });
                row.querySelector('.cif-remove').addEventListener('click', () => {
                    jq(sel).select2('destroy');
                    row.remove();
                    if (!$('cif-items').children.length) addItemRow();
                });
                return row;
            }

            function resetModal() {
                $('cif-modal-error').classList.add('d-none');
                $supplier.val(null).trigger('change');
                $container.val(null).trigger('change');
                $forwarder.val(null).trigger('change');
                Array.from($('cif-items').querySelectorAll('.cif-sku')).forEach((s) => jq(s).select2('destroy'));
                $('cif-items').innerHTML = '';
                addItemRow();
            }

            function openModal() {
                initHeaderSelects();
                resetModal();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }

            function modalError(msg) {
                const el = $('cif-modal-error');
                el.textContent = msg;
                el.classList.remove('d-none');
            }

            async function save() {
                const supplier = ($supplier.val() || '').trim();
                if (!supplier) { modalError('Select a supplier.'); return; }

                const items = [];
                const seen = new Set();
                for (const row of $('cif-items').querySelectorAll('.cif-item-row')) {
                    const sku = (row.querySelector('.cif-sku').value || '').trim();
                    const qtyRaw = row.querySelector('.cif-qty').value;
                    if (!sku && !qtyRaw) continue; // untouched blank row
                    if (!sku) { modalError('Select a SKU for every row.'); return; }
                    const qty = Number(qtyRaw);
                    if (!Number.isInteger(qty) || qty < 1) { modalError('Enter a whole-number quantity (1 or more) for ' + sku + '.'); return; }
                    if (seen.has(sku)) { modalError('SKU ' + sku + ' is selected more than once.'); return; }
                    seen.add(sku);
                    items.push({sku, qty});
                }
                if (!items.length) { modalError('Add at least one SKU with a quantity.'); return; }

                const btn = $('cif-save');
                btn.disabled = true;
                try {
                    const res = await fetch(URLS.store, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                        credentials: 'same-origin',
                        body: JSON.stringify({
                            supplier,
                            container_no: ($container.val() || '').trim(),
                            forwarder: ($forwarder.val() || '').trim(),
                            items,
                        }),
                    });
                    let json = {};
                    try { json = await res.json(); } catch (e) {}
                    if (!res.ok || json.success === false) {
                        throw new Error(json.message || (json.errors ? Object.values(json.errors).flat().join(' ') : 'Request failed (' + res.status + ').'));
                    }
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                    flash('success', json.message || 'Saved.');
                    await load();
                } catch (err) {
                    modalError(err.message);
                } finally {
                    btn.disabled = false;
                }
            }

            // ------------------------------------------------------------ Recd modal
            const recdModalEl = $('cifRecdModal');
            let recdTarget = null;
            const ACTION_LABELS = {added: 'Added', received: 'Marked received', remark_updated: 'Remarks updated'};

            function recdError(msg) {
                const el = $('cif-recd-error');
                if (!msg) { el.classList.add('d-none'); return; }
                el.textContent = msg;
                el.classList.remove('d-none');
            }

            async function loadHistory(id) {
                const box = $('cif-recd-history');
                box.innerHTML = '<div class="cif-hist-item text-muted">Loading…</div>';
                try {
                    const res = await fetch(URLS.base + '/' + id + '/history', {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Could not load history.');
                    box.innerHTML = json.history.length
                        ? json.history.map((h) =>
                            '<div class="cif-hist-item"><div><b>' + esc(ACTION_LABELS[h.action] || h.action) + '</b> — ' + esc(h.user || 'N/A') +
                            ' <span class="cif-hist-meta">' + esc(h.at) + '</span></div>' +
                            (h.remarks ? '<div style="white-space:pre-wrap;word-break:break-word;">' + esc(h.remarks) + '</div>' : '') + '</div>').join('')
                        : '<div class="cif-hist-item text-muted">No history yet.</div>';
                } catch (err) {
                    box.innerHTML = '<div class="cif-hist-item text-danger">' + esc(err.message) + '</div>';
                }
            }

            function openRecd(d) {
                recdTarget = d;
                recdError('');
                const received = !!d.is_received;
                $('cif-recd-title').textContent = received ? 'Received — history / update remarks' : 'Mark as received';
                $('cif-recd-info').innerHTML = 'SKU: <b>' + esc(d.sku) + '</b> · Supplier: <b>' + esc(d.supplier) + '</b> · Qty: <b>' + esc(d.qty) + '</b>';
                $('cif-recd-remarks').value = received ? (d.received_remarks || '') : '';
                $('cif-recd-save').textContent = received ? 'Update Remarks' : 'Mark Received';
                loadHistory(d.id);
                bootstrap.Modal.getOrCreateInstance(recdModalEl).show();
                setTimeout(() => $('cif-recd-remarks').focus(), 250);
            }

            async function saveRecd() {
                if (!recdTarget) return;
                const remarks = $('cif-recd-remarks').value.trim();
                if (!remarks) { recdError('Enter the received details / remarks.'); return; }
                const btn = $('cif-recd-save');
                btn.disabled = true;
                try {
                    const res = await fetch(URLS.base + '/' + recdTarget.id + '/received', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF},
                        credentials: 'same-origin',
                        body: JSON.stringify({remarks}),
                    });
                    let json = {};
                    try { json = await res.json(); } catch (e) {}
                    if (!res.ok || json.success === false) {
                        throw new Error(json.message || (json.errors ? Object.values(json.errors).flat().join(' ') : 'Request failed (' + res.status + ').'));
                    }
                    bootstrap.Modal.getOrCreateInstance(recdModalEl).hide();
                    flash('success', json.message || 'Saved.');
                    await load();
                } catch (err) {
                    recdError(err.message);
                } finally {
                    btn.disabled = false;
                }
            }

            $('cif-recd-save').addEventListener('click', saveRecd);
            $('cif-add-btn').addEventListener('click', openModal);
            $('cif-add-row').addEventListener('click', addItemRow);
            $('cif-save').addEventListener('click', save);
            $('cif-refresh').addEventListener('click', load);
            $('cif-search').addEventListener('input', applySearch);

            buildTable();
            table.on('tableBuilt', load);
        });
    </script>
@endsection
