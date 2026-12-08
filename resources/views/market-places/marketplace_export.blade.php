@extends('layouts.vertical', ['title' => 'Marketplace Export', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 12px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .mx-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
        .mx-toolbar input[type=search] { width: 220px; }
        /* Parent summary rows: the app's parent colour (cream, bold), as on the Amazon / Walmart / TikTok tabulator pages */
        /* Two colours only: yellow parent row, white child rows */
        .tabulator-row:not(.mx-parent):not(.tabulator-selected), .tabulator-row:not(.mx-parent):not(.tabulator-selected) .tabulator-cell { background-color: #fff !important; }
        .tabulator-row.mx-parent, .tabulator-row.mx-parent .tabulator-cell { background-color: #fff3a8 !important; font-weight: 700; }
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
                        <a href="#" class="btn btn-sm btn-primary d-none" id="mxItemLink" title="The marketplace's Item Data page. Its category and column values are the ones used here."><i class="fas fa-database"></i> <span id="mxItemName"></span></a>
                        <a href="#" class="btn btn-sm btn-success d-none" id="mxSheetLink" title="The full data page of this marketplace: every template column per SKU, editable, same values as Details"><i class="fas fa-table"></i> <span id="mxSheetName"></span></a>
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
                            <select id="mxScope" class="form-select form-select-sm" style="width:auto" title="What the search looks in">
                                <option value="all">All</option>
                                <option value="parent">Parent</option>
                                <option value="sku">SKU</option>
                            </select>
                            <input type="search" id="mxSearch" class="form-control form-control-sm" placeholder="Search…" autocomplete="off">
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
                            <button type="button" class="btn btn-sm btn-outline-primary" id="mxSuggest" title="Suggest a category for the ticked parents that have none (all such parents when none is ticked), by matching the titles of their SKUs to the category names. Every SKU of a parent gets the same category."><i class="fas fa-magic"></i> Suggest categories</button>
                            <button type="button" class="btn btn-sm btn-outline-success" id="mxConfirm" title="Accept the suggested category of the selected SKUs"><i class="fas fa-check"></i> Confirm suggestions</button>
                            <select id="mxSetCat" class="form-select form-select-sm" style="width:auto;max-width:300px"><option value="">Set category of ticked parents…</option></select>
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
        sheet: @json(route('marketplace.export.sheet')),
    };
    const SOURCES = @json($sources);
    // Marketplaces that have an Item Data page (template key = channel key): their category and values are shared with this export.
    const ITEM_PAGES = @json($itemPages);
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
    // Category is chosen per PARENT: the parent row is followed by its child SKUs, which only show it.
    let skuMap = {};        // sku -> { sku, parent, title, category, state, typed }
    let groups = [];        // [{ parent, children: [sku] }]; a SKU without a parent is a group of its own (parent '')
    let groupByParent = {};
    let tplName = '';
    let syncing = false;
    const stateOf = function (r) { return !r.category ? 'none' : (r.state === 'suggested' ? 'suggested' : 'confirmed'); };

    function groupInfo(g) {
        const kids = g.children.map(function (s) { return skuMap[s]; });
        const first = kids[0].category || '';
        const same = kids.every(function (k) { return (k.category || '') === first; });
        const any = kids.some(function (k) { return k.category; });
        return {
            category: same ? first : '',
            mixed: !same && any,
            state: kids.some(function (k) { return k.category && k.state === 'suggested'; }) ? 'suggested' : (any ? 'confirmed' : ''),
        };
    }
    function childRow(s, isChild) {
        const r = skuMap[s];
        return { id: s, label: s, isParent: false, isChild: isChild, sku: s, parent: r.parent, title: r.title, category: r.category, state: r.state, typed: r.typed };
    }
    function parentRow(g) {
        const i = groupInfo(g);
        return { id: 'P::' + g.parent, label: g.parent, isParent: true, isChild: false, sku: '', parent: g.parent, title: g.children.length + ' SKUs', category: i.category, mixed: i.mixed, state: i.state, typed: 0 };
    }
    // Flat list: the child SKUs of a parent first, then the parent row itself (its summary row, in the parent colour).
    function buildTree() {
        const out = [];
        groups.forEach(function (g) {
            if (!g.parent) { out.push(childRow(g.children[0], false)); return; }
            g.children.forEach(function (s) { out.push(childRow(s, true)); });
            out.push(parentRow(g));
        });
        return out;
    }
    function childRowsOf(parent) {
        return groupByParent[parent].children.map(function (s) { return table.getRow(s); }).filter(Boolean);
    }

    function selectedData() { return table ? table.getSelectedData() : []; }
    function selectedSkus() {
        const set = {};
        selectedData().forEach(function (d) {
            if (d.isParent) groupByParent[d.parent].children.forEach(function (s) { set[s] = 1; });
            else set[d.sku] = 1;
        });
        return Object.keys(set);
    }
    // Parents (and stand-alone SKUs) a category action applies to: a ticked child counts as its parent.
    function selectedTargets() {
        const parents = {}; const skus = {};
        selectedData().forEach(function (d) {
            if (d.isParent) parents[d.parent] = 1;
            else if (d.isChild) parents[d.parent] = 1;
            else skus[d.sku] = 1;
        });
        return { parents: Object.keys(parents), skus: Object.keys(skus) };
    }

    function badges() {
        const n = { none: 0, suggested: 0, confirmed: 0 };
        groups.forEach(function (g) { const i = groupInfo(g); n[!i.category ? 'none' : (i.state === 'suggested' ? 'suggested' : 'confirmed')]++; });
        $('mxBadgeAll').textContent = 'Parents: ' + groups.length.toLocaleString() + ' · SKUs: ' + Object.keys(skuMap).length.toLocaleString();
        $('mxBadgeOk').textContent = 'Category set: ' + n.confirmed.toLocaleString();
        $('mxBadgeSug').textContent = 'Suggested: ' + n.suggested.toLocaleString();
        $('mxBadgeNone').textContent = 'No category: ' + n.none.toLocaleString();
    }

    function childPasses(row) {
        const d = skuMap[row.sku] || row; // current values (a parent's _children copy can be stale)
        const q = $('mxSearch').value.trim().toLowerCase();
        const scope = $('mxScope').value; // all | parent | sku
        const cat = $('mxCatFilter').value;
        if (filterMode !== 'all' && stateOf(d) !== filterMode) return false;
        if (cat && d.category !== cat) return false;
        if (q) {
            const has = function (v) { return String(v || '').toLowerCase().indexOf(q) !== -1; };
            if (scope === 'parent' && !has(d.parent)) return false;
            if (scope === 'sku' && !has(d.sku)) return false;
            if (scope === 'all' && !has(d.sku) && !has(d.parent) && !has(d.title)) return false;
        }
        return true;
    }
    function applyFilters() {
        if (!table) return;
        table.setFilter(function (d) {
            if (d.isParent) return groupByParent[d.parent].children.some(function (s) { return childPasses({ sku: s }); });
            return childPasses(d);
        });
    }
    function setFilter(mode) { filterMode = mode; $('mxFilter').value = mode; applyFilters(); }

    // Push the model into the rows that are on screen (keeps the ticked rows ticked).
    function refreshRows() {
        syncing = true;
        table.getRows().forEach(function (row) {
            const d = row.getData();
            if (d.isParent) {
                const g = groupByParent[d.parent]; const i = groupInfo(g);
                row.update({ category: i.category, mixed: i.mixed, state: i.state });
            } else {
                const s = skuMap[d.sku]; row.update({ category: s.category, state: s.state, typed: s.typed });
            }
        });
        syncing = false;
        badges();
        applyFilters();
    }
    function setSkuCategory(skus, category, state) {
        skus.forEach(function (s) { if (skuMap[s]) { skuMap[s].category = category; skuMap[s].state = category ? state : ''; } });
        refreshRows();
    }

    function build() {
        if (table) { table.destroy(); table = null; }
        table = new Tabulator('#mx-table', {
            data: buildTree(), index: 'id', layout: 'fitColumns', height: '66vh', selectableRows: true, placeholder: 'No SKU',
            columnDefaults: { headerSort: false },
            rowFormatter: function (row) { row.getElement().classList.toggle('mx-parent', !!row.getData().isParent); },
            columns: [
                { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 40 },
                {
                    title: 'Parent / SKU', field: 'label', width: 250,
                    formatter: function (cell) {
                        const d = cell.getRow().getData();
                        if (d.isParent) return '<b>' + esc(d.label) + '</b> <span class="text-muted fw-normal">(parent)</span>';
                        return (d.isChild ? '<span class="ps-3"></span>' : '') + esc(d.label);
                    },
                },
                { title: 'Title', field: 'title', minWidth: 220, tooltip: true },
                {
                    title: 'Category (chosen on the parent)', field: 'category', width: 360,
                    editable: function (cell) { return !cell.getRow().getData().isChild; },
                    editor: 'list', editorParams: { values: categories, autocomplete: true, listOnEmpty: true, clearable: true, freetext: false },
                    formatter: function (cell) {
                        const r = cell.getRow().getData();
                        if (r.mixed) return '<span class="text-danger">mixed — choose one for the parent</span>';
                        if (!r.category) return r.isChild ? '<span class="text-muted">—</span>' : '<span class="text-muted">— choose —</span>';
                        const t = esc(shortCat(r.category));
                        return r.state === 'suggested' ? '<span class="mx-cat-suggested" title="Suggested — confirm it: ' + esc(r.category) + '">' + t + ' (suggested)</span>' : '<span title="' + esc(r.category) + '">' + t + '</span>';
                    },
                },
                { title: 'Typed', field: 'typed', width: 70, hozAlign: 'center', formatter: function (c) { return c.getValue() ? '<span class="badge bg-primary">' + c.getValue() + '</span>' : ''; } },
                {
                    title: '', width: 90, headerSort: false, hozAlign: 'center',
                    formatter: function (cell) { return cell.getRow().getData().isParent ? '' : '<button type="button" class="btn btn-sm btn-outline-secondary py-0">Details</button>'; },
                    cellClick: function (e, cell) { const d = cell.getRow().getData(); if (!d.isParent) openSku(d.sku); },
                },
            ],
        });
        // Ticking a parent ticks its children (and the reverse).
        table.on('rowSelected', function (row) { if (syncing) return; const d = row.getData(); if (d.isParent) { syncing = true; childRowsOf(d.parent).forEach(function (c) { c.select(); }); syncing = false; } $('mxSel').textContent = String(selectedSkus().length); });
        table.on('rowDeselected', function (row) { if (syncing) return; const d = row.getData(); if (d.isParent) { syncing = true; childRowsOf(d.parent).forEach(function (c) { c.deselect(); }); syncing = false; } $('mxSel').textContent = String(selectedSkus().length); });
        table.on('cellEdited', async function (cell) {
            if (cell.getField() !== 'category') return;
            const d = cell.getRow().getData();
            const value = cell.getValue() || '';
            try {
                const body = d.isParent ? { parents: [d.parent], category: value } : { skus: [d.sku], category: value };
                const json = await post(URLS.category, body);
                setSkuCategory(json.skus, value, 'confirmed');
            } catch (err) { say(err.message); refreshRows(); }
        });
        badges();
    }

    async function load() {
        if (!tpl) { $('mxWork').hidden = true; $('mxEmpty').hidden = false; $('mxSheetLink').classList.add('d-none'); $('mxItemLink').classList.add('d-none'); return; }
        say('Loading…');
        try {
            const json = await api(URLS.data + '?template=' + encodeURIComponent(tpl));
            categories = json.template.categories; tplName = json.template.name;
            skuMap = {}; groups = []; groupByParent = {};
            const order = {};
            json.data.forEach(function (r) {
                skuMap[r.sku] = r;
                const gk = r.parent ? 'p:' + r.parent.toLowerCase() : 's:' + r.sku.toLowerCase();
                if (!order[gk]) { order[gk] = { parent: r.parent || '', children: [] }; groups.push(order[gk]); if (r.parent) groupByParent[r.parent] = order[gk]; }
                order[gk].children.push(r.sku);
            });
            groups.sort(function (a, b) { return (a.parent || a.children[0]).toLowerCase() < (b.parent || b.children[0]).toLowerCase() ? -1 : 1; });
            ['mxSetCat', 'mxCatFilter'].forEach(function (id) {
                const sel = $(id); const first = sel.options[0].outerHTML;
                sel.innerHTML = first + categories.map(function (c) { return '<option value="' + esc(c) + '">' + esc(c) + '</option>'; }).join('');
            });
            $('mxSheetLink').href = URLS.sheet + '?template=' + encodeURIComponent(tpl);
            const item = ITEM_PAGES[tpl] || null;
            $('mxItemLink').classList.toggle('d-none', !item);
            if (item) { $('mxItemLink').href = item.url; $('mxItemName').textContent = item.label + ' Data'; }
            // With an Item Data page the blue button is "<name> Data"; this one is the template's own column sheet.
            $('mxSheetName').textContent = item ? tplName + ' Export Sheet' : tplName + ' Data';
            $('mxSheetLink').classList.remove('d-none');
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
    $('mxScope').addEventListener('change', applyFilters);
    $('mxFilter').addEventListener('change', function () { setFilter(this.value); });
    $('mxCatFilter').addEventListener('change', applyFilters);
    $('mxBadgeOk').addEventListener('click', function () { setFilter('confirmed'); });
    $('mxBadgeSug').addEventListener('click', function () { setFilter('suggested'); });
    $('mxBadgeNone').addEventListener('click', function () { setFilter('none'); });

    $('mxSuggest').addEventListener('click', async function () {
        const t = selectedTargets();
        let parents = t.parents; let skus = t.skus;
        if (!parents.length && !skus.length) { // nothing ticked: every parent without a category
            groups.forEach(function (g) { if (!groupInfo(g).category) { if (g.parent) parents.push(g.parent); else skus.push(g.children[0]); } });
        }
        if (!parents.length && !skus.length) { say('Every parent already has a category.'); return; }
        say('Suggesting categories for ' + (parents.length + skus.length) + ' parents…');
        try {
            const json = await post(URLS.suggest, { parents: parents, skus: skus });
            const items = json.items || {}; const byCat = {};
            Object.keys(items).forEach(function (s) { (byCat[items[s]] = byCat[items[s]] || []).push(s); });
            Object.keys(byCat).forEach(function (c) { byCat[c].forEach(function (s) { skuMap[s].category = c; skuMap[s].state = 'suggested'; }); });
            refreshRows();
            say(json.suggested + ' parents got a suggestion (orange). ' + (json.no_match ? json.no_match + ' had no good match: choose their category by hand. ' : '') + 'Check them, change any that is wrong, then click "Confirm suggestions".');
        } catch (err) { say(err.message); }
    });

    $('mxConfirm').addEventListener('click', async function () {
        const sel = selectedSkus();
        const skus = sel.length ? sel : Object.keys(skuMap);
        try {
            const json = await post(URLS.confirm, { skus: skus });
            skus.forEach(function (s) { if (skuMap[s] && skuMap[s].state === 'suggested') skuMap[s].state = 'confirmed'; });
            refreshRows();
            say(json.confirmed + ' SKUs confirmed.');
        } catch (err) { say(err.message); }
    });

    $('mxApplyCat').addEventListener('click', async function () {
        const t = selectedTargets(); const cat = $('mxSetCat').value;
        if (!t.parents.length && !t.skus.length) { say('Tick the parents first.'); return; }
        if (!cat) { say('Choose the category to set.'); return; }
        try {
            const json = await post(URLS.category, { parents: t.parents, skus: t.skus, category: cat });
            setSkuCategory(json.skus, cat, 'confirmed');
            say('Category set on ' + (t.parents.length + t.skus.length) + ' parents (' + json.count + ' SKUs).');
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
            $('mxSkuNote').textContent = 'Category: ' + json.category + '. These are the same values as on the ' + tplName + ' Data page. Red = required and empty. Type a value to use it for this SKU instead of the master value; clear it to go back to the master value.';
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
