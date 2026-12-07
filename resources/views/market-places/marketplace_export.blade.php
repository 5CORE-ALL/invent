@extends('layouts.vertical', ['title' => 'Marketplace Export', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 12px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .mx-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
        .mx-toolbar input[type=search] { width: 220px; }
        .mx-cat-suggested { color: #b45309; font-style: italic; }
        .mx-src { font-size: 10px; padding: 1px 6px; border-radius: 8px; color: #fff; white-space: nowrap; }
        .mx-src.typed { background: #0d6efd; } .mx-src.master { background: #198754; } .mx-src.fixed { background: #6f42c1; }
        .mx-src.category { background: #0dcaf0; color: #000; } .mx-src.empty { background: #adb5bd; }
        .mx-fields td { vertical-align: middle; }
        .mx-fields input.form-control, .mx-fields select.form-select { min-width: 220px; }
        .mx-job { margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; background: #f8f9fa; border: 1px solid #dee2e6; font-size: 12px; white-space: pre-line; }
        .mx-job[hidden] { display: none; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Marketplace Export',
        'sub_title'  => 'Fill a marketplace\'s own upload sheet from our masters. Pick the SKUs, pick (or accept) their category, export, and upload the file on the marketplace.',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="mx-toolbar">
                        <select id="mxTemplate" class="form-select form-select-sm" style="width:auto;min-width:200px">
                            <option value="">— choose a marketplace template —</option>
                            @foreach ($templates as $t)
                                <option value="{{ $t['key'] }}" @selected($selected === $t['key'])>{{ $t['name'] }} ({{ $t['fields'] }} columns, {{ $t['categories'] }} categories)</option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="mxUploadBtn" title="Upload the marketplace's blank template (.xlsx) once. A new upload of the same name replaces the old one and keeps your mapping."><i class="fas fa-file-excel"></i> Upload template</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="mxMappingBtn" title="Choose where each template column takes its value from"><i class="fas fa-link"></i> Column mapping</button>
                    </div>

                    <div id="mxWork" hidden>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge bg-dark fs-6 p-2" id="mxBadgeAll">SKUs: 0</span>
                            <span class="badge bg-success fs-6 p-2" id="mxBadgeOk" style="cursor:pointer" title="Click: SKUs with a confirmed category">Category set: 0</span>
                            <span class="badge bg-warning text-dark fs-6 p-2" id="mxBadgeSug" style="cursor:pointer" title="Click: SKUs whose category is only a suggestion (confirm it before exporting)">Suggested: 0</span>
                            <span class="badge bg-danger fs-6 p-2" id="mxBadgeNone" style="cursor:pointer" title="Click: SKUs with no category">No category: 0</span>
                        </div>

                        <div class="mx-toolbar">
                            <input type="search" id="mxSearch" class="form-control form-control-sm" placeholder="Search SKU, parent or title…" autocomplete="off">
                            <select id="mxFilter" class="form-select form-select-sm" style="width:auto">
                                <option value="all">All</option>
                                <option value="none">No category</option>
                                <option value="suggested">Suggested</option>
                                <option value="confirmed">Category set</option>
                            </select>
                            <select id="mxCatFilter" class="form-select form-select-sm" style="width:auto;max-width:260px"><option value="">Any category</option></select>
                            <span class="text-muted small ms-2">Selected: <b id="mxSel">0</b></span>
                        </div>
                        <div class="mx-toolbar">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="mxSuggest" title="Suggest a category for the selected SKUs that have none (all of them when none is ticked). Same parent as an already-categorised SKU wins; otherwise the title is matched to the category names."><i class="fas fa-magic"></i> Suggest categories</button>
                            <button type="button" class="btn btn-sm btn-outline-success" id="mxConfirm" title="Accept the suggested category of the selected SKUs"><i class="fas fa-check"></i> Confirm suggestions</button>
                            <select id="mxSetCat" class="form-select form-select-sm" style="width:auto;max-width:300px"><option value="">Set category of selected…</option></select>
                            <button type="button" class="btn btn-sm btn-outline-dark" id="mxApplyCat">Apply</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="mxBulkField" title="Type one value for a column on all selected SKUs (for example Warranty, Hazmat, Legal Warnings)"><i class="fas fa-edit"></i> Fill a column for selected</button>
                            <button type="button" class="btn btn-sm btn-success" id="mxExport" title="Check the selected SKUs and download the filled template"><i class="fas fa-file-export"></i> Export selected</button>
                        </div>

                        <div class="mx-job" id="mxJob" hidden></div>
                        <div id="mx-table"></div>
                    </div>
                    <div id="mxEmpty" class="text-muted py-4 text-center">Choose a marketplace template, or upload one to start.</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Upload template --}}
    <div class="modal fade" id="mxUploadModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Upload marketplace template</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <label class="form-label">Marketplace name</label>
            <input type="text" id="mxUpName" class="form-control mb-2" placeholder="Macy's" maxlength="150">
            <label class="form-label">Blank template (.xlsx) from the marketplace</label>
            <input type="file" id="mxUpFile" class="form-control" accept=".xlsx,.xlsm">
            <div class="form-text">The "Data" sheet (labels in row 1, codes in row 2), its drop-down lists and the "Columns" sheet (required / optional per category) are read. The file is kept as is, so the sheet you download has the marketplace's own drop-downs.</div>
            <div class="text-danger small mt-2" id="mxUpErr"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" id="mxUpGo"><i class="fas fa-upload"></i> Upload</button></div>
    </div></div></div>

    {{-- Column mapping --}}
    <div class="modal fade" id="mxMapModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Column mapping</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <p class="text-muted small">Where each template column takes its value from. A value typed for a SKU always wins over this. Columns set to "nothing" stay empty (and are highlighted when the category requires them).</p>
            <table class="table table-sm mx-fields"><thead><tr><th>Template column</th><th>Required in</th><th>Takes its value from</th><th>Fixed value</th></tr></thead><tbody id="mxMapBody"></tbody></table>
        </div>
        <div class="modal-footer"><span class="text-danger small me-auto" id="mxMapErr"></span><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" id="mxMapSave">Save mapping</button></div>
    </div></div></div>

    {{-- SKU details --}}
    <div class="modal fade" id="mxSkuModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="mxSkuTitle">SKU</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <p class="text-muted small mb-2" id="mxSkuNote"></p>
            <table class="table table-sm mx-fields"><thead><tr><th>Column</th><th>Value</th><th>From</th></tr></thead><tbody id="mxSkuBody"></tbody></table>
        </div>
        <div class="modal-footer"><span class="text-danger small me-auto" id="mxSkuErr"></span><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" id="mxSkuSave">Save typed values</button></div>
    </div></div></div>

    {{-- Fill a column for the selected SKUs --}}
    <div class="modal fade" id="mxFieldModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Fill a column for the selected SKUs</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <label class="form-label">Column</label>
            <select id="mxFieldCode" class="form-select mb-2"></select>
            <label class="form-label">Value</label>
            <div id="mxFieldValueBox"></div>
            <div class="form-text">Saved on every selected SKU and used instead of the master value. Leave it empty to remove a typed value.</div>
            <div class="text-danger small mt-2" id="mxFieldErr"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" id="mxFieldSave">Apply to selected</button></div>
    </div></div></div>

    {{-- Export check --}}
    <div class="modal fade" id="mxCheckModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Export check</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body" id="mxCheckBody"></div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-success" id="mxDownload"><i class="fas fa-download"></i> Download sheet</button></div>
    </div></div></div>

    <form id="mxDownloadForm" method="POST" action="{{ route('marketplace.export.download') }}" hidden>
        @csrf
        <input type="hidden" name="template" id="mxDlTemplate">
        <textarea name="skus" id="mxDlSkus"></textarea>
    </form>
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const URLS = {
        data: @json(route('marketplace.export.data')),
        template: @json(route('marketplace.export.template')),
        mapping: @json(route('marketplace.export.mapping')),
        saveMapping: @json(route('marketplace.export.mapping.save')),
        category: @json(route('marketplace.export.category')),
        suggest: @json(route('marketplace.export.suggest')),
        confirm: @json(route('marketplace.export.confirm')),
        sku: @json(route('marketplace.export.sku')),
        values: @json(route('marketplace.export.values')),
        check: @json(route('marketplace.export.check')),
    };
    const SOURCES = @json($sources);
    let tpl = '';
    let table = null;
    let rows = [];
    let categories = [];
    let mappingRows = [];
    let filterMode = 'all';
    let checkedSkus = [];
    let detailSku = '';

    const $ = function (id) { return document.getElementById(id); };
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
    const modal = function (id) { return bootstrap.Modal.getOrCreateInstance($(id)); };
    const shortCat = function (c) { const p = String(c || '').split('/'); return p.slice(-2).join(' / '); };

    async function api(url, opts) {
        const o = Object.assign({ headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }, opts || {});
        const res = await fetch(url, o);
        const json = await res.json().catch(function () { return {}; });
        if (!res.ok || json.success === false || json.status === 500) {
            const first = json.errors ? Object.values(json.errors).flat()[0] : '';
            throw new Error(json.message || first || ('Request failed (' + res.status + ')'));
        }
        return json;
    }
    function post(url, body) {
        return api(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(Object.assign({ template: tpl }, body)) });
    }
    function say(text) { const b = $('mxJob'); b.hidden = !text; b.textContent = text || ''; }

    // ---------------------------------------------------------------- table
    function selectedSkus() { return table ? table.getSelectedData().map(function (r) { return r.sku; }) : []; }
    function stateOf(r) { return !r.category ? 'none' : (r.state === 'suggested' ? 'suggested' : 'confirmed'); }

    function badges() {
        const n = { none: 0, suggested: 0, confirmed: 0 };
        rows.forEach(function (r) { n[stateOf(r)]++; });
        $('mxBadgeAll').textContent = 'SKUs: ' + rows.length.toLocaleString();
        $('mxBadgeOk').textContent = 'Category set: ' + n.confirmed.toLocaleString();
        $('mxBadgeSug').textContent = 'Suggested: ' + n.suggested.toLocaleString();
        $('mxBadgeNone').textContent = 'No category: ' + n.none.toLocaleString();
    }

    function applyFilters() {
        if (!table) return;
        const q = $('mxSearch').value.trim().toLowerCase();
        const cat = $('mxCatFilter').value;
        table.setFilter(function (r) {
            if (filterMode !== 'all' && stateOf(r) !== filterMode) return false;
            if (cat && r.category !== cat) return false;
            if (q && (String(r.sku).toLowerCase().indexOf(q) === -1 && String(r.parent).toLowerCase().indexOf(q) === -1 && String(r.title).toLowerCase().indexOf(q) === -1)) return false;
            return true;
        });
    }
    function setFilter(mode) { filterMode = mode; $('mxFilter').value = mode; applyFilters(); }

    function patch(skus, fields) {
        const set = {};
        skus.forEach(function (s) { set[s] = true; });
        const updates = [];
        rows.forEach(function (r) { if (set[r.sku]) { Object.assign(r, fields(r)); updates.push({ sku: r.sku, category: r.category, state: r.state, typed: r.typed }); } });
        table.updateData(updates);
        badges();
        applyFilters();
    }

    function build() {
        if (table) { table.destroy(); table = null; }
        table = new Tabulator('#mx-table', {
            data: rows, index: 'sku', layout: 'fitColumns', height: '66vh', selectableRows: true, placeholder: 'No SKU',
            columns: [
                { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 40 },
                { title: 'Parent', field: 'parent', width: 130, sorter: 'string' },
                { title: 'SKU', field: 'sku', width: 170, sorter: 'string' },
                { title: 'Title', field: 'title', minWidth: 220, sorter: 'string', tooltip: true },
                {
                    title: 'Category (click to change)', field: 'category', width: 330, sorter: 'string',
                    editor: 'list', editorParams: { values: categories, autocomplete: true, listOnEmpty: true, clearable: true, freetext: false },
                    formatter: function (cell) {
                        const r = cell.getRow().getData();
                        if (!r.category) return '<span class="text-muted">— choose —</span>';
                        const t = esc(shortCat(r.category));
                        return r.state === 'suggested' ? '<span class="mx-cat-suggested" title="Suggested — confirm it: ' + esc(r.category) + '">' + t + ' (suggested)</span>' : '<span title="' + esc(r.category) + '">' + t + '</span>';
                    },
                },
                { title: 'Typed', field: 'typed', width: 70, hozAlign: 'center', sorter: 'number', formatter: function (c) { return c.getValue() ? '<span class="badge bg-primary">' + c.getValue() + '</span>' : ''; } },
                {
                    title: '', width: 90, headerSort: false, hozAlign: 'center',
                    formatter: function () { return '<button type="button" class="btn btn-sm btn-outline-secondary py-0">Details</button>'; },
                    cellClick: function (e, cell) { openSku(cell.getRow().getData().sku); },
                },
            ],
        });
        table.on('rowSelectionChanged', function () { $('mxSel').textContent = String(table.getSelectedData().length); });
        table.on('cellEdited', async function (cell) {
            if (cell.getField() !== 'category') return;
            const sku = cell.getRow().getData().sku;
            const value = cell.getValue() || '';
            try {
                await post(URLS.category, { skus: [sku], category: value });
                patch([sku], function () { return { category: value, state: value ? 'confirmed' : '' }; });
            } catch (err) { say(err.message); load(); }
        });
        badges();
    }

    async function load() {
        if (!tpl) { $('mxWork').hidden = true; $('mxEmpty').hidden = false; return; }
        say('Loading…');
        try {
            const json = await api(URLS.data + '?template=' + encodeURIComponent(tpl));
            rows = json.data; categories = json.template.categories;
            ['mxSetCat', 'mxCatFilter'].forEach(function (id) {
                const sel = $(id); const first = sel.options[0].outerHTML;
                sel.innerHTML = first + categories.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c) + '</option>'; }).join('');
            });
            $('mxWork').hidden = false; $('mxEmpty').hidden = true;
            build(); applyFilters(); say('');
        } catch (err) { say(err.message); }
    }

    // ----------------------------------------------------------- actions
    $('mxTemplate').addEventListener('change', function () {
        tpl = this.value;
        history.replaceState(null, '', tpl ? '?template=' + encodeURIComponent(tpl) : location.pathname);
        load();
    });
    $('mxSearch').addEventListener('input', applyFilters);
    $('mxFilter').addEventListener('change', function () { setFilter(this.value); });
    $('mxCatFilter').addEventListener('change', applyFilters);
    $('mxBadgeOk').addEventListener('click', function () { setFilter('confirmed'); });
    $('mxBadgeSug').addEventListener('click', function () { setFilter('suggested'); });
    $('mxBadgeNone').addEventListener('click', function () { setFilter('none'); });

    $('mxSuggest').addEventListener('click', async function () {
        const sel = selectedSkus();
        const pool = (sel.length ? rows.filter(function (r) { return sel.indexOf(r.sku) !== -1; }) : rows).filter(function (r) { return !r.category; });
        if (!pool.length) { say('Every SKU here already has a category.'); return; }
        say('Suggesting categories for ' + pool.length + ' SKUs…');
        try {
            const json = await post(URLS.suggest, { skus: pool.map(function (r) { return r.sku; }) });
            const items = json.items || {};
            patch(Object.keys(items), function (r) { return { category: items[r.sku], state: 'suggested' }; });
            say(json.suggested + ' suggested (shown in orange). ' + (json.no_match ? json.no_match + ' had no good match: choose their category by hand. ' : '') + 'Check them, change any that is wrong, then click "Confirm suggestions".');
        } catch (err) { say(err.message); }
    });

    $('mxConfirm').addEventListener('click', async function () {
        const sel = selectedSkus();
        const skus = (sel.length ? sel : rows.map(function (r) { return r.sku; }));
        try {
            const json = await post(URLS.confirm, { skus: skus });
            patch(skus, function (r) { return r.state === 'suggested' ? { state: 'confirmed' } : {}; });
            say(json.confirmed + ' suggestions confirmed.');
        } catch (err) { say(err.message); }
    });

    $('mxApplyCat').addEventListener('click', async function () {
        const skus = selectedSkus(); const cat = $('mxSetCat').value;
        if (!skus.length) { say('Tick the SKUs first.'); return; }
        if (!cat) { say('Choose the category to set.'); return; }
        try {
            await post(URLS.category, { skus: skus, category: cat });
            patch(skus, function () { return { category: cat, state: 'confirmed' }; });
            say('Category set on ' + skus.length + ' SKUs.');
        } catch (err) { say(err.message); }
    });

    // upload template
    $('mxUploadBtn').addEventListener('click', function () { $('mxUpErr').textContent = ''; modal('mxUploadModal').show(); });
    $('mxUpGo').addEventListener('click', async function () {
        const name = $('mxUpName').value.trim(); const file = $('mxUpFile').files[0];
        if (!name || !file) { $('mxUpErr').textContent = 'Give the marketplace name and choose the .xlsx file.'; return; }
        const fd = new FormData(); fd.append('name', name); fd.append('file', file);
        $('mxUpGo').disabled = true; $('mxUpErr').textContent = 'Reading the template…';
        try {
            const json = await api(URLS.template, { method: 'POST', body: fd });
            location.href = location.pathname + '?template=' + encodeURIComponent(json.key);
        } catch (err) { $('mxUpErr').textContent = err.message; $('mxUpGo').disabled = false; }
    });

    // mapping
    async function loadMapping() {
        const json = await api(URLS.mapping + '?template=' + encodeURIComponent(tpl));
        mappingRows = json.rows; return json;
    }
    $('mxMappingBtn').addEventListener('click', async function () {
        if (!tpl) { say('Choose a template first.'); return; }
        $('mxMapErr').textContent = '';
        try {
            await loadMapping();
            const opts = Object.keys(SOURCES).map(function (k) { return '<option value="' + esc(k) + '">' + esc(SOURCES[k]) + '</option>'; }).join('');
            $('mxMapBody').innerHTML = mappingRows.map(function (r, i) {
                return '<tr><td><b>' + esc(r.label) + '</b><div class="text-muted" style="font-size:10px">' + esc(r.code) + (r.options ? ' · ' + r.options + ' allowed values' : '') + '</div></td>' +
                    '<td>' + (r.required_in ? r.required_in + ' categories' : '<span class="text-muted">optional</span>') + '</td>' +
                    '<td><select class="form-select form-select-sm mx-map-src" data-i="' + i + '">' + opts + '</select></td>' +
                    '<td><input type="text" class="form-control form-control-sm mx-map-fixed" data-i="' + i + '" value="' + esc(r.fixed) + '"' + (r.source === 'fixed' ? '' : ' disabled') + '></td></tr>';
            }).join('');
            $('mxMapBody').querySelectorAll('.mx-map-src').forEach(function (s) {
                s.value = mappingRows[s.dataset.i].source;
                s.addEventListener('change', function () {
                    const f = $('mxMapBody').querySelector('.mx-map-fixed[data-i="' + s.dataset.i + '"]');
                    f.disabled = s.value !== 'fixed';
                });
            });
            modal('mxMapModal').show();
        } catch (err) { say(err.message); }
    });
    $('mxMapSave').addEventListener('click', async function () {
        const out = mappingRows.map(function (r, i) {
            const s = $('mxMapBody').querySelector('.mx-map-src[data-i="' + i + '"]').value;
            const f = $('mxMapBody').querySelector('.mx-map-fixed[data-i="' + i + '"]').value;
            return { code: r.code, source: s, fixed: f };
        });
        try { const j = await post(URLS.saveMapping, { rows: out }); $('mxMapErr').textContent = ''; say(j.message); modal('mxMapModal').hide(); }
        catch (err) { $('mxMapErr').textContent = err.message; }
    });

    // SKU details
    async function openSku(sku) {
        detailSku = sku; $('mxSkuErr').textContent = '';
        $('mxSkuTitle').textContent = sku; $('mxSkuNote').textContent = 'Loading…'; $('mxSkuBody').innerHTML = '';
        modal('mxSkuModal').show();
        try {
            const json = await api(URLS.sku + '?template=' + encodeURIComponent(tpl) + '&sku=' + encodeURIComponent(sku));
            $('mxSkuNote').textContent = 'Category: ' + json.category + '. Red = required and empty. Type a value to use it for this SKU instead of the master value; clear it to go back to the master value.';
            $('mxSkuBody').innerHTML = json.fields.map(function (f, i) {
                let input;
                const cls = f.required && (f.value === '' || f.invalid) ? ' is-invalid' : '';
                if (f.options.length) {
                    const has = f.options.indexOf(f.value) !== -1;
                    input = '<select class="form-select form-select-sm' + cls + '" data-code="' + esc(f.code) + '" data-orig="' + esc(f.value) + '"><option value="">—</option>' +
                        (f.value && !has ? '<option value="' + esc(f.value) + '" selected>' + esc(f.value) + ' (not allowed)</option>' : '') +
                        f.options.map(function (o) { return '<option value="' + esc(o) + '"' + (o === f.value ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>';
                } else {
                    input = '<input type="text" class="form-control form-control-sm' + cls + '" data-code="' + esc(f.code) + '" data-orig="' + esc(f.value) + '" value="' + esc(f.value) + '"' +
                        (f.example ? ' placeholder="e.g. ' + esc(f.example) + '"' : '') + (f.many_options ? ' title="This column has a long list of allowed values; the exact spelling matters."' : '') + '>';
                }
                return '<tr><td><b>' + esc(f.label) + '</b>' + (f.required ? ' <span class="badge bg-danger">required</span>' : '') +
                    (f.description ? '<div class="text-muted" style="font-size:10px;max-width:340px">' + esc(f.description.slice(0, 160)) + '</div>' : '') + '</td><td>' + input + '</td>' +
                    '<td><span class="mx-src ' + esc(f.source) + '">' + esc(f.source) + '</span></td></tr>';
            }).join('');
        } catch (err) { $('mxSkuNote').textContent = ''; $('mxSkuErr').textContent = err.message; }
    }
    $('mxSkuSave').addEventListener('click', async function () {
        const values = {}; let n = 0;
        $('mxSkuBody').querySelectorAll('[data-code]').forEach(function (el) {
            if (el.value !== el.dataset.orig) { values[el.dataset.code] = el.value; n++; }
        });
        if (!n) { modal('mxSkuModal').hide(); return; }
        try {
            await post(URLS.values, { skus: [detailSku], values: values });
            modal('mxSkuModal').hide();
            say('Saved ' + n + ' value' + (n === 1 ? '' : 's') + ' for ' + detailSku + '.');
            load();
        } catch (err) { $('mxSkuErr').textContent = err.message; }
    });

    // fill a column for selected SKUs
    $('mxBulkField').addEventListener('click', async function () {
        if (!selectedSkus().length) { say('Tick the SKUs first.'); return; }
        $('mxFieldErr').textContent = '';
        try {
            await loadMapping();
            $('mxFieldCode').innerHTML = mappingRows.map(function (r, i) { return '<option value="' + i + '">' + esc(r.label) + '</option>'; }).join('');
            renderFieldValue();
            modal('mxFieldModal').show();
        } catch (err) { say(err.message); }
    });
    function renderFieldValue() {
        const r = mappingRows[$('mxFieldCode').value];
        $('mxFieldValueBox').innerHTML = r && r.options_list.length
            ? '<select class="form-select" id="mxFieldValue"><option value="">— remove typed value —</option>' + r.options_list.map(function (o) { return '<option value="' + esc(o) + '">' + esc(o) + '</option>'; }).join('') + '</select>'
            : '<input type="text" class="form-control" id="mxFieldValue" placeholder="' + (r && r.options ? 'Exact allowed value (' + r.options + ' options)' : 'Value') + '">';
    }
    $('mxFieldCode').addEventListener('change', renderFieldValue);
    $('mxFieldSave').addEventListener('click', async function () {
        const r = mappingRows[$('mxFieldCode').value]; const v = $('mxFieldValue').value;
        const skus = selectedSkus(); const values = {}; values[r.code] = v;
        try {
            await post(URLS.values, { skus: skus, values: values });
            modal('mxFieldModal').hide();
            say((v === '' ? 'Typed value removed' : '"' + r.label + '" set') + ' on ' + skus.length + ' SKUs.');
            load();
        } catch (err) { $('mxFieldErr').textContent = err.message; }
    });

    // export
    $('mxExport').addEventListener('click', async function () {
        const skus = selectedSkus();
        if (!skus.length) { say('Tick the SKUs to export.'); return; }
        say('Checking ' + skus.length + ' SKUs against the template… (reads our masters, can take a minute)');
        try {
            const j = await post(URLS.check, { skus: skus });
            say('');
            checkedSkus = skus;
            let h = '<p><b>' + j.exportable + '</b> of ' + j.total + ' SKUs will be in the sheet; <b>' + j.complete + '</b> of them have every required column filled.</p>';
            if (j.suggested_only) h += '<div class="alert alert-warning py-2">' + j.suggested_only + ' of them only have a <b>suggested</b> category. Close this, check them and click "Confirm suggestions" — a wrong category makes the marketplace reject the row.</div>';
            if (j.no_category.length) h += '<div class="alert alert-danger py-2"><b>' + j.no_category.length + '</b> SKUs have no category and are left out: ' + esc(j.no_category.slice(0, 15).join(', ')) + (j.no_category.length > 15 ? ' …' : '') + '</div>';
            if (j.missing_count) {
                h += '<p class="mb-1"><b>' + j.missing_count + '</b> SKUs still miss required columns (highlighted red in the sheet). Fix them with "Details" on the row, or "Fill a column for selected":</p><div style="max-height:260px;overflow:auto"><table class="table table-sm"><tbody>' +
                    j.missing.map(function (m) { return '<tr><td style="white-space:nowrap">' + esc(m.sku) + '</td><td class="text-danger">' + esc(m.fields.join('; ')) + '</td></tr>'; }).join('') + '</tbody></table></div>';
            } else if (j.exportable) h += '<div class="alert alert-success py-2">Every required column is filled.</div>';
            $('mxCheckBody').innerHTML = h;
            $('mxDownload').disabled = !j.exportable;
            modal('mxCheckModal').show();
        } catch (err) { say(err.message); }
    });
    $('mxDownload').addEventListener('click', function () {
        $('mxDlTemplate').value = tpl; $('mxDlSkus').value = checkedSkus.join('\n');
        $('mxDownloadForm').submit();
        modal('mxCheckModal').hide();
        say('Preparing the sheet — the download starts in a moment.');
    });

    const params = new URLSearchParams(location.search);
    if (params.get('template')) { tpl = params.get('template'); $('mxTemplate').value = tpl; load(); }
})();
</script>
@endsection
