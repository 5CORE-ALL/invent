@extends('layouts.vertical', ['title' => 'Sourcing'])
@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .sp-badge { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 3px 8px;
            border-radius: 6px; color: #fff; font-size: 12px; font-weight: 700; line-height: 1.2; white-space: nowrap;
            flex: 0 0 auto; }
        .sp-badge .value { font-weight: 700; font-size: 13px; }
        .sp-badge--total { background: #2563eb; }
        .sp-badge--selected { background: #7c3aed; }
        .sp-toolbar { display: flex; flex-wrap: nowrap; align-items: center; gap: .25rem; margin-bottom: 8px; overflow-x: auto; }
        .sp-toolbar .btn, .sp-toolbar .sp-badge { flex: 0 0 auto; }
        .sp-toolbar .sp-search { flex: 1 1 160px; width: auto; min-width: 140px; max-width: 240px; }
        #sp-table .tabulator-header { background: #D8F3F3; border-bottom: 1px solid #403f3f; }
        #sp-table .tabulator-header .tabulator-col { background: #3bc0c3; color: #fff; font-weight: 700; border-right: 1px solid #fff; }
        #sp-table .tabulator-row:nth-child(even) { background-color: #f8fafc; }
        #sp-table .tabulator-row:hover { background-color: #dbeafe; }
        #sp-table .tabulator-cell { padding: 7px 8px; font-size: 0.9rem; }
        .sp-img { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }
        .sp-note { font-size: .85rem; }
    </style>
@endsection
@section('content')
    @include('layouts.shared.page-title', ['page_title' => 'Sourcing', 'sub_title' => 'Purchase'])

    @unless ($tableReady)
        <div class="alert alert-danger">The <code>sourcing_products</code> table is missing. Run <code>php artisan migrate</code>.</div>
    @endunless

    <div class="alert alert-info sp-note py-2">
        Products added here are <strong>not</strong> in CP Masters or any other page. They appear only in
        <strong>Purchase Forecast Analysis</strong> and <strong>Purchase Order</strong>. When sourcing is finished, use
        <em>Move to CP Master</em> to make the product a regular one (status "Coming").
    </div>

    <div id="sp-flash" class="alert d-none py-2" role="alert"></div>

    <div class="card shadow-sm">
        <div class="card-body py-2">
            <div class="sp-toolbar" data-tcb-toolbar>
                <span class="sp-badge sp-badge--total"><span>📦 Sourcing SKUs</span><span class="value" id="sp-total">0</span></span>
                <span class="sp-badge sp-badge--selected"><span>☑️ Selected</span><span class="value" id="sp-selected">0</span></span>
                <input type="text" id="sp-search" class="form-control form-control-sm border-primary sp-search" placeholder="Search SKU, parent, title, supplier…" autocomplete="off">
                <button type="button" class="btn btn-sm btn-primary" id="sp-add-btn"><i class="fas fa-plus"></i> Add sourcing product</button>
                <button type="button" class="btn btn-sm btn-outline-danger" id="sp-delete-btn" disabled><i class="fas fa-trash"></i> Delete selected</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="sp-refresh-btn"><i class="fas fa-rotate"></i> Refresh</button>
            </div>
            <div id="sp-table"></div>
        </div>
    </div>

    <div class="modal fade" id="spAddModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="sp-add-form" autocomplete="off">
                <div class="modal-header">
                    <h5 class="modal-title">Add sourcing product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none py-2" id="sp-add-error"></div>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label">SKU *</label><input class="form-control" name="sku" required maxlength="191"></div>
                        <div class="col-6"><label class="form-label">Parent</label><input class="form-control" name="parent" maxlength="191"></div>
                        <div class="col-12"><label class="form-label">Title</label><input class="form-control" name="title" maxlength="255"></div>
                        <div class="col-6"><label class="form-label">Supplier</label><input class="form-control" name="supplier" maxlength="191"></div>
                        <div class="col-6"><label class="form-label">Item link</label><input class="form-control" name="item_link" maxlength="500"></div>
                        <div class="col-4"><label class="form-label">CP</label><input class="form-control" name="cp" type="number" step="0.01" min="0"></div>
                        <div class="col-4"><label class="form-label">MOQ</label><input class="form-control" name="moq" type="number" step="1" min="0"></div>
                        <div class="col-4"><label class="form-label">CBM</label><input class="form-control" name="cbm" type="number" step="0.0001" min="0"></div>
                        <div class="col-12"><label class="form-label">Image URL</label><input class="form-control" name="image_path" maxlength="500"></div>
                        <div class="col-12"><label class="form-label">Remark</label><textarea class="form-control" name="remark" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="sp-add-save">Save</button>
                </div>
            </form>
        </div>
    </div>
@endsection
@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const URLS = {
                data: @json(route('sourcing.products.data')),
                store: @json(route('sourcing.products.store')),
                update: @json(url('/sourcing-products/update')),
                del: @json(route('sourcing.products.delete')),
                promote: @json(url('/sourcing-products/promote')),
            };
            const CSRF = @json(csrf_token());
            const $ = (id) => document.getElementById(id);

            function flash(msg, type) {
                const el = $('sp-flash');
                el.className = 'alert py-2 alert-' + (type || 'success');
                el.textContent = msg;
                clearTimeout(flash._t);
                flash._t = setTimeout(() => el.classList.add('d-none'), 4000);
            }

            async function post(url, body) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify(body || {}),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || json.success === false) {
                    const firstErr = json.errors ? Object.values(json.errors)[0][0] : null;
                    throw new Error(firstErr || json.message || ('Request failed (' + res.status + ')'));
                }
                return json;
            }

            const editable = (extra) => Object.assign({ editor: 'input' }, extra || {});

            const table = new Tabulator('#sp-table', {
                layout: 'fitDataStretch',
                height: '65vh',
                placeholder: 'No sourcing products yet.',
                selectableRows: true,
                index: 'id',
                columns: [
                    { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 40 },
                    { title: 'Image', field: 'image_path', width: 70, headerSort: false, hozAlign: 'center', editor: 'input',
                      tooltip: 'Click to set the image URL',
                      formatter: (c) => c.getValue() ? '<img class="sp-img" src="' + String(c.getValue()).replace(/"/g, '&quot;') + '" alt="">' : '' },
                    Object.assign({ title: 'SKU', field: 'sku', minWidth: 160 }, editable()),
                    Object.assign({ title: 'Parent', field: 'parent', minWidth: 120 }, editable()),
                    Object.assign({ title: 'Title', field: 'title', minWidth: 220 }, editable()),
                    Object.assign({ title: 'Supplier', field: 'supplier', minWidth: 140 }, editable()),
                    Object.assign({ title: 'CP', field: 'cp', hozAlign: 'right', width: 90 }, editable()),
                    Object.assign({ title: 'MOQ', field: 'moq', hozAlign: 'right', width: 90 }, editable()),
                    Object.assign({ title: 'CBM', field: 'cbm', hozAlign: 'right', width: 90 }, editable()),
                    Object.assign({ title: 'Link', field: 'item_link', minWidth: 140,
                        formatter: (c) => c.getValue() ? '<a href="' + String(c.getValue()).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener">open</a>' : '' }, editable()),
                    Object.assign({ title: 'Remark', field: 'remark', minWidth: 180 }, editable()),
                    { title: '', headerSort: false, width: 150, hozAlign: 'center',
                      formatter: () => '<button type="button" class="btn btn-sm btn-success sp-promote">Move to CP Master</button>',
                      cellClick: async (e, cell) => {
                          if (!e.target.closest('.sp-promote')) return;
                          const row = cell.getRow().getData();
                          if (!confirm('Move ' + row.sku + ' to CP Master (status "Coming") and remove it from Sourcing?')) return;
                          try {
                              await post(URLS.promote + '/' + row.id);
                              cell.getRow().delete();
                              refreshCounts();
                              flash(row.sku + ' moved to CP Master.');
                          } catch (err) { flash(err.message, 'danger'); }
                      } },
                ],
            });

            table.on('cellEdited', async function (cell) {
                const field = cell.getField();
                const row = cell.getRow().getData();
                try {
                    const res = await post(URLS.update + '/' + row.id, { field, value: cell.getValue() == null ? '' : String(cell.getValue()) });
                    cell.getRow().update(res.data);
                } catch (err) {
                    cell.restoreOldValue();
                    flash(err.message, 'danger');
                }
            });
            table.on('rowSelectionChanged', refreshCounts);

            function refreshCounts() {
                $('sp-total').textContent = table.getDataCount();
                const n = table.getSelectedData().length;
                $('sp-selected').textContent = n;
                $('sp-delete-btn').disabled = n === 0;
            }

            async function load() {
                try {
                    const res = await fetch(URLS.data, { headers: { 'Accept': 'application/json' } });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Could not load sourcing products.');
                    await table.setData(json.data);
                    refreshCounts();
                } catch (err) { flash(err.message, 'danger'); }
            }

            $('sp-search').addEventListener('input', function () {
                const q = this.value.trim().toLowerCase();
                if (!q) { table.clearFilter(); return; }
                table.setFilter((d) => ['sku', 'parent', 'title', 'supplier'].some((k) => String(d[k] || '').toLowerCase().includes(q)));
            });
            $('sp-refresh-btn').addEventListener('click', load);

            const modal = new bootstrap.Modal($('spAddModal'));
            $('sp-add-btn').addEventListener('click', () => { $('sp-add-form').reset(); $('sp-add-error').classList.add('d-none'); modal.show(); });
            $('sp-add-form').addEventListener('submit', async function (e) {
                e.preventDefault();
                const body = Object.fromEntries(new FormData(this).entries());
                Object.keys(body).forEach((k) => { if (body[k] === '') delete body[k]; });
                $('sp-add-save').disabled = true;
                try {
                    const res = await post(URLS.store, body);
                    table.addData([res.data], true);
                    refreshCounts();
                    modal.hide();
                    flash('Added ' + res.data.sku + '. It now shows in Purchase Forecast Analysis.');
                } catch (err) {
                    $('sp-add-error').textContent = err.message;
                    $('sp-add-error').classList.remove('d-none');
                } finally { $('sp-add-save').disabled = false; }
            });

            $('sp-delete-btn').addEventListener('click', async function () {
                const rows = table.getSelectedData();
                if (!rows.length || !confirm('Delete ' + rows.length + ' sourcing product(s)?')) return;
                try {
                    await post(URLS.del, { ids: rows.map((r) => r.id) });
                    table.deleteRow(rows.map((r) => r.id));
                    refreshCounts();
                    flash('Deleted.');
                } catch (err) { flash(err.message, 'danger'); }
            });

            load();
        });
    </script>
@endsection
