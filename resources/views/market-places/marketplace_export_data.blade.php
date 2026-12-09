@extends('layouts.vertical', ['title' => $tplName.' Data', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 12px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .tabulator .tabulator-col .tabulator-col-title { white-space: normal; }
        .mxd-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
        .mxd-toolbar input[type=search] { width: 230px; }
        .mxd-cat-suggested { color: #b45309; font-style: italic; }
        .mxd-job { margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; background: #f8f9fa; border: 1px solid #dee2e6; font-size: 12px; white-space: pre-line; }
        .mxd-job[hidden] { display: none; }
        .mxd-bar { height: 5px; background: #e9ecef; border-radius: 3px; margin-top: 6px; overflow: hidden; }
        .mxd-bar span { display: block; height: 100%; width: 0; background: #198754; transition: width .2s; }
        .mxd-legend span { display: inline-block; padding: 1px 8px; margin-right: 4px; border-radius: 4px; font-size: 11px; border: 1px solid #dee2e6; }
        #mxdCols { position: absolute; z-index: 30; background: #fff; border: 1px solid #ced4da; border-radius: 8px; padding: 8px; width: 340px; max-height: 360px; overflow: auto; box-shadow: 0 6px 18px rgba(0,0,0,.15); }
        #mxdCols[hidden] { display: none; }
        #mxdCols label { display: block; font-size: 12px; margin: 0; padding: 1px 0; }
        /* Parent summary rows: the app's parent colour (cream, bold) */
        /* Two row colours only: yellow parent row, white child rows (the colours inside the value cells show where a value comes from) */
        .tabulator-row:not(.mx-parent):not(.tabulator-selected) { background-color: #fff !important; }
        .tabulator-row:not(.mx-parent):not(.tabulator-selected) .tabulator-cell.tabulator-frozen { background-color: #fff; }
        .tabulator-row.mx-parent, .tabulator-row.mx-parent .tabulator-cell { background-color: #fff3a8 !important; font-weight: 700; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => $tplName.' Data',
        'sub_title'  => 'Every column of the '.$tplName.' upload sheet, one row per SKU under its parent. Click a cell to type a value; it is kept for that SKU and used in the export instead of the master value.',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <span class="badge bg-dark fs-6 p-2" id="mxdBadgeAll">Parents: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="mxdBadgeOk" style="cursor:pointer" title="Click: SKUs with every required column filled">Complete: 0</span>
                        <span class="badge bg-danger fs-6 p-2" id="mxdBadgeMiss" style="cursor:pointer" title="Click: SKUs with required columns still empty">Missing required: 0</span>
                        <span class="badge bg-secondary fs-6 p-2" id="mxdBadgeNone" style="cursor:pointer" title="Click: parents with no category (choose it on the parent row or on the Marketplace Export page)">No category: 0</span>
                    </div>

                    <div class="mxd-toolbar">
                        <select id="mxdScope" class="form-select form-select-sm" style="width:auto" title="What the search looks in"><option value="all">All</option><option value="parent">Parent</option><option value="sku">SKU</option></select>
                        <input type="search" id="mxdSearch" class="form-control form-control-sm" placeholder="Search…" autocomplete="off">
                        <select id="mxdFilter" class="form-select form-select-sm" style="width:auto">
                            <option value="all">All</option>
                            <option value="missing">Missing required</option>
                            <option value="complete">Complete</option>
                            <option value="none">No category</option>
                        </select>
                        <div style="position:relative">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="mxdColsBtn"><i class="fas fa-columns"></i> Columns</button>
                            <div id="mxdCols" hidden></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="mxdReload" title="Read the masters again (titles, UPC, images, sizes ...) for the SKUs shown"><i class="fas fa-sync-alt"></i> Reload from masters</button>
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('marketplace.export', ['template' => $tplKey]) }}" title="Suggest / confirm categories in bulk and export"><i class="fas fa-file-export"></i> Marketplace Export</a>
                        <button type="button" class="btn btn-sm btn-success" id="mxdExport" title="Check the ticked SKUs and download the filled sheet"><i class="fas fa-download"></i> Export ticked</button>
                        <span class="text-muted small ms-2">Ticked: <b id="mxdSel">0</b></span>
                    </div>
                    <div class="mxd-legend small mb-2">
                        <span style="background:#dbeafe">typed</span><span style="background:#dcfce7">from masters</span><span style="background:#ede9fe">fixed value</span><span style="background:#fecaca">required, empty</span><span style="background:#e2e8f0">not used by this category</span>
                    </div>

                    <div class="mxd-job" id="mxdJob" hidden><div id="mxdJobText"></div><div class="mxd-bar"><span id="mxdJobBar"></span></div></div>
                    <div id="mxd-table"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="mxdCheckModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Export check</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body" id="mxdCheckBody"></div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-success" id="mxdDownload"><i class="fas fa-download"></i> Download sheet</button></div>
    </div></div></div>

    <form id="mxdDownloadForm" method="POST" action="{{ route('marketplace.export.download') }}" hidden>
        @csrf
        <input type="hidden" name="template" value="{{ $tplKey }}">
        <textarea name="skus" id="mxdDlSkus"></textarea>
    </form>
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const TPL = @json($tplKey);
    const COLS = @json($columns);
    const CATEGORIES = @json($categories);
    const URLS = {
        data: @json(route('marketplace.export.data')),
        rows: @json(route('marketplace.export.rows')),
        values: @json(route('marketplace.export.values')),
        category: @json(route('marketplace.export.category')),
        check: @json(route('marketplace.export.check')),
    };
    const $ = function (id) { return document.getElementById(id); };
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
    const shortCat = function (c) { return String(c || '').split('/').slice(-2).join(' / '); };
    const COLORS = { t: '#dbeafe', m: '#dcfce7', f: '#ede9fe', c: '#cffafe', n: '#e2e8f0' };

    let table = null;
    let skuMap = {};      // sku -> { sku, parent, title, category, state, v, m, loaded }
    let groups = [];
    let groupByParent = {};
    let filterMode = 'all';
    let loadToken = 0;
    let checkedSkus = [];
    let syncing = false;
    let hidden = {};      // column index -> true when hidden

    async function api(url, opts) {
        const res = await fetch(url, Object.assign({ headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }, opts || {}));
        const json = await res.json().catch(function () { return {}; });
        if (!res.ok || json.success === false || json.status === 500) {
            const first = json.errors ? Object.values(json.errors).flat()[0] : '';
            throw new Error(json.message || first || ('Request failed (' + res.status + ')'));
        }
        return json;
    }
    function post(url, body) {
        return api(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(Object.assign({ template: TPL }, body)) });
    }
    function job(text, pct) {
        const box = $('mxdJob'); box.hidden = !text;
        $('mxdJobText').textContent = text || '';
        $('mxdJobBar').style.width = Math.max(0, Math.min(100, pct || 0)) + '%';
    }

    // -------------------------------------------------------------- model
    function missingOf(s) {
        if (!s.m) return null;
        let n = 0;
        for (let i = 0; i < COLS.length; i++) {
            const m = s.m[i] || '';
            if (m.indexOf('r') !== -1 && (!s.v[i] || m.indexOf('i') !== -1)) n++;
        }
        return n;
    }
    function groupInfo(g) {
        const kids = g.children.map(function (k) { return skuMap[k]; });
        const first = kids[0].category || '';
        const same = kids.every(function (k) { return (k.category || '') === first; });
        const any = kids.some(function (k) { return k.category; });
        let miss = 0; let loaded = 0;
        kids.forEach(function (k) { const n = missingOf(k); if (n !== null) { loaded++; miss += n; } });
        return { category: same ? first : '', mixed: !same && any, state: kids.some(function (k) { return k.category && k.state === 'suggested'; }) ? 'suggested' : (any ? 'confirmed' : ''), missing: loaded ? miss : null };
    }
    function flat(s) {
        const o = { category: s.category, state: s.state, missing: missingOf(s), m: s.m || null };
        for (let i = 0; i < COLS.length; i++) o['f' + i] = s.v ? s.v[i] : '';
        return o;
    }
    function childRow(k, isChild) {
        const s = skuMap[k];
        return Object.assign({ id: k, label: k, isParent: false, isChild: isChild, sku: k, parent: s.parent, title: s.title }, flat(s));
    }
    function parentRow(g) {
        const i = groupInfo(g);
        return { id: 'P::' + g.parent, label: g.parent, isParent: true, isChild: false, sku: '', parent: g.parent, title: g.children.length + ' SKUs', category: i.category, mixed: i.mixed, state: i.state, missing: i.missing, m: null };
    }
    // Flat list: the child SKUs of a parent first, then the parent row itself (summary row, in the parent colour).
    function buildTree() {
        const out = [];
        groups.forEach(function (g) {
            if (!g.parent) { out.push(childRow(g.children[0], false)); return; }
            g.children.forEach(function (k) { out.push(childRow(k, true)); });
            out.push(parentRow(g));
        });
        return out;
    }
    function childRowsOf(parent) {
        return groupByParent[parent].children.map(function (k) { return table.getRow(k); }).filter(Boolean);
    }

    function skuState(s) {
        if (!s.category) return 'none';
        const n = missingOf(s);
        return n === null ? 'loading' : (n > 0 ? 'missing' : 'complete');
    }
    function badges() {
        const c = { none: 0, missing: 0, complete: 0 };
        Object.keys(skuMap).forEach(function (k) { const st = skuState(skuMap[k]); if (c[st] !== undefined) c[st]++; });
        $('mxdBadgeAll').textContent = 'Parents: ' + groups.length.toLocaleString() + ' · SKUs: ' + Object.keys(skuMap).length.toLocaleString();
        $('mxdBadgeOk').textContent = 'Complete: ' + c.complete.toLocaleString();
        $('mxdBadgeMiss').textContent = 'Missing required: ' + c.missing.toLocaleString();
        $('mxdBadgeNone').textContent = 'No category: ' + c.none.toLocaleString();
    }

    function childPasses(d) {
        const q = $('mxdSearch').value.trim().toLowerCase();
        const scope = $('mxdScope').value; // all | parent | sku
        d = skuMap[d.sku] || d;
        const st = skuState(d);
        if (filterMode !== 'all' && st !== filterMode) return false;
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
        table.setFilter(function (d) { return d.isParent ? groupByParent[d.parent].children.some(function (k) { return childPasses({ sku: k }); }) : childPasses(d); });
    }
    function setFilter(mode) { filterMode = mode; $('mxdFilter').value = mode; applyFilters(); }

    function refreshRows() {
        syncing = true;
        table.getRows().forEach(function (row) {
            const d = row.getData();
            if (d.isParent) {
                const i = groupInfo(groupByParent[d.parent]);
                row.update({ category: i.category, mixed: i.mixed, state: i.state, missing: i.missing });
            } else {
                row.update(flat(skuMap[d.sku]));
            }
        });
        syncing = false;
        badges();
        applyFilters();
    }

    // ------------------------------------------------------------- columns
    function colDefs() {
        const defs = [
            { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 40, frozen: true },
            {
                title: 'Parent / SKU', field: 'label', width: 230, frozen: true,
                formatter: function (cell) {
                    const d = cell.getRow().getData();
                    if (d.isParent) return '<b>' + esc(d.label) + '</b> <span class="text-muted fw-normal">(parent)</span>';
                    return (d.isChild ? '<span class="ps-3"></span>' : '') + esc(d.label);
                },
            },
            {
                title: 'Category (set on the parent)', field: 'category', width: 300, frozen: true,
                editable: function (cell) { return !cell.getRow().getData().isChild; },
                editor: 'list', editorParams: { values: CATEGORIES, autocomplete: true, listOnEmpty: true, clearable: true, freetext: false },
                formatter: function (cell) {
                    const r = cell.getRow().getData();
                    if (r.mixed) return '<span class="text-danger">mixed — choose one for the parent</span>';
                    if (!r.category) return r.isChild ? '<span class="text-muted">—</span>' : '<span class="text-muted">— choose —</span>';
                    const t = esc(shortCat(r.category));
                    return r.state === 'suggested' ? '<span class="mxd-cat-suggested" title="Suggested — confirm it on the Marketplace Export page: ' + esc(r.category) + '">' + t + ' (suggested)</span>' : '<span title="' + esc(r.category) + '">' + t + '</span>';
                },
            },
            {
                title: 'Missing', field: 'missing', width: 80, hozAlign: 'center', frozen: true,
                formatter: function (cell) {
                    const v = cell.getValue();
                    if (v === null || v === undefined) return '';
                    return v > 0 ? '<span class="badge bg-danger">' + v + '</span>' : '<span class="badge bg-success">ok</span>';
                },
            },
            { title: 'Title', field: 'title', width: 260, tooltip: true },
        ];
        COLS.forEach(function (c) {
            if (hidden[c.i]) return;
            const def = {
                title: esc(c.label) + (c.req ? ' <span class="text-danger" title="Required in ' + c.req + ' categories">*</span>' : ''),
                titleFormatter: 'html', field: 'f' + c.i, width: c.options.length ? 190 : 170, headerSort: false, headerTooltip: c.description || c.code,
                editable: function (cell) { const d = cell.getRow().getData(); return !d.isParent && d.m && (d.m[c.i] || '').charAt(0) !== 'n'; },
                formatter: function (cell) {
                    const d = cell.getRow().getData(); const el = cell.getElement();
                    if (d.isParent || !d.m) { el.style.background = ''; return ''; }
                    const meta = d.m[c.i] || ''; const v = cell.getValue() || '';
                    const kind = meta.charAt(0);
                    let bg = COLORS[kind] || '';
                    if (kind !== 'n' && meta.indexOf('r') !== -1 && (v === '' || meta.indexOf('i') !== -1)) bg = '#fecaca';
                    el.style.background = bg;
                    el.title = meta.indexOf('i') !== -1 ? 'Not one of the values the marketplace allows' : '';
                    return esc(v) + (meta.indexOf('i') !== -1 ? ' <span class="text-danger">!</span>' : '');
                },
            };
            if (c.options.length) def.editor = 'list', def.editorParams = { values: c.options, autocomplete: true, listOnEmpty: true, clearable: true, freetext: false };
            else def.editor = 'input';
            defs.push(def);
        });
        return defs;
    }

    function build() {
        if (table) { table.destroy(); table = null; }
        table = new Tabulator('#mxd-table', {
            data: buildTree(), index: 'id', layout: 'fitData', height: '68vh', selectableRows: true, placeholder: 'No SKU',
            columnDefaults: { headerSort: false },
            rowFormatter: function (row) { row.getElement().classList.toggle('mx-parent', !!row.getData().isParent); },
            columns: colDefs(),
        });
        table.on('rowSelected', function (row) { if (syncing) return; const d = row.getData(); if (d.isParent) { syncing = true; childRowsOf(d.parent).forEach(function (c) { c.select(); }); syncing = false; } $('mxdSel').textContent = String(selectedSkus().length); });
        table.on('rowDeselected', function (row) { if (syncing) return; const d = row.getData(); if (d.isParent) { syncing = true; childRowsOf(d.parent).forEach(function (c) { c.deselect(); }); syncing = false; } $('mxdSel').textContent = String(selectedSkus().length); });
        table.on('cellEdited', onEdit);
        badges();
    }

    function selectedSkus() {
        const set = {};
        (table ? table.getSelectedData() : []).forEach(function (d) {
            if (d.isParent) groupByParent[d.parent].children.forEach(function (s) { set[s] = 1; });
            else set[d.sku] = 1;
        });
        return Object.keys(set);
    }

    // ------------------------------------------------------------- edits
    async function onEdit(cell) {
        const field = cell.getField(); const d = cell.getRow().getData();
        if (field === 'category') {
            const value = cell.getValue() || '';
            try {
                const json = await post(URLS.category, d.isParent ? { parents: [d.parent], category: value } : { skus: [d.sku], category: value });
                json.skus.forEach(function (s) { skuMap[s].category = value; skuMap[s].state = value ? 'confirmed' : ''; skuMap[s].v = null; skuMap[s].m = null; skuMap[s].loaded = false; });
                refreshRows();
                loadCells(json.skus, false);
            } catch (err) { job(err.message); refreshRows(); }
            return;
        }
        const m = /^f(\d+)$/.exec(field);
        if (!m || d.isParent) return;
        const col = COLS[Number(m[1])];
        const values = {}; values[col.code] = String(cell.getValue() == null ? '' : cell.getValue());
        try {
            const json = await post(URLS.values, { skus: [d.sku], values: values });
            const r = (json.rows || [])[0];
            if (r) { const s = skuMap[d.sku]; s.v = r.v; s.m = r.m; s.loaded = true; }
            refreshRows();
        } catch (err) { job(err.message); skuMap[d.sku].loaded = false; refreshRows(); }
    }

    // ------------------------------------------------------------- loading
    const sleep = function (ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); };

    // Updates only the rows that just got data (and their parent rows), never the whole table: with a thousand SKUs a full
    // update after every batch froze the page.
    function updateRows(skus) {
        if (!table) return;
        syncing = true;
        const parents = {};
        skus.forEach(function (sku) {
            const s = skuMap[sku];
            if (!s) return;
            const row = table.getRow(sku);
            if (row) row.update(flat(s));
            if (s.parent && groupByParent[s.parent]) parents[s.parent] = true;
        });
        Object.keys(parents).forEach(function (p) {
            const row = table.getRow('P::' + p);
            if (!row) return;
            const i = groupInfo(groupByParent[p]);
            row.update({ category: i.category, mixed: i.mixed, state: i.state, missing: i.missing });
        });
        syncing = false;
        badges();
        if (filterMode !== 'all' || $('mxdSearch').value.trim() !== '') applyFilters();
    }

    // The page opens at once with the master data the server already holds (kept warm by a scheduled job); whatever it does
    // not hold yet is read afterwards in the background, a few SKUs at a time, while the page stays usable.
    async function loadCells(skus, fresh) {
        const todo = skus.filter(function (s) { return skuMap[s] && skuMap[s].category && (fresh || !skuMap[s].loaded); });
        if (!todo.length) { badges(); return; }
        const token = ++loadToken;
        let rest = todo;
        if (!fresh) {
            job('Opening…');
            for (let i = 0; i < todo.length; i += 150) {
                if (token !== loadToken) return;
                const part = todo.slice(i, i + 150);
                try {
                    const json = await post(URLS.rows, { skus: part, cache_only: 1 });
                    json.rows.forEach(function (r) { const s = skuMap[r.sku]; if (s && r.v) { s.v = r.v; s.m = r.m; s.loaded = true; } });
                    updateRows(part);
                } catch (err) { break; }
                await sleep(0);
            }
            rest = todo.filter(function (s) { return !skuMap[s].loaded; });
        }
        const size = 15; let done = 0;
        for (let i = 0; i < rest.length; i += size) {
            if (token !== loadToken) return;
            const part = rest.slice(i, i + size);
            job((fresh ? 'Reading masters: ' : 'Refreshing in the background: ') + done + ' / ' + rest.length + ' SKUs…', (done / rest.length) * 100);
            try {
                const json = await post(URLS.rows, { skus: part, fresh: fresh ? 1 : 0 });
                json.rows.forEach(function (r) { const s = skuMap[r.sku]; if (s) { s.v = r.v; s.m = r.m; s.loaded = true; } });
            } catch (err) { job('Could not read some SKUs: ' + err.message); return; }
            done += part.length;
            updateRows(part);
            await sleep(30);
        }
        job('');
    }

    async function init() {
        job('Loading SKUs…');
        try {
            const json = await api(URLS.data + '?template=' + encodeURIComponent(TPL));
            const order = {};
            json.data.forEach(function (r) {
                r.v = null; r.m = null; r.loaded = false; skuMap[r.sku] = r;
                const gk = r.parent ? 'p:' + r.parent.toLowerCase() : 's:' + r.sku.toLowerCase();
                if (!order[gk]) { order[gk] = { parent: r.parent || '', children: [] }; groups.push(order[gk]); if (r.parent) groupByParent[r.parent] = order[gk]; }
                order[gk].children.push(r.sku);
            });
            groups.sort(function (a, b) { return (a.parent || a.children[0]).toLowerCase() < (b.parent || b.children[0]).toLowerCase() ? -1 : 1; });
            // Columns shown first: the ones some category requires.
            COLS.forEach(function (c) { hidden[c.i] = !c.req; });
            buildColsPanel();
            build();
            job('');
            const withCat = Object.keys(skuMap).filter(function (s) { return skuMap[s].category; });
            if (!withCat.length) job('No parent has a category yet: choose it on the parent rows below (or suggest in bulk on the Marketplace Export page). The columns fill in as soon as a category is set.');
            else loadCells(withCat, false);
        } catch (err) { job(err.message); }
    }

    // ------------------------------------------------------- column chooser
    function buildColsPanel() {
        const box = $('mxdCols');
        box.innerHTML = '<div class="d-flex gap-1 mb-1"><button type="button" class="btn btn-xs btn-sm btn-outline-secondary py-0" data-p="req">Required in any category</button>' +
            '<button type="button" class="btn btn-sm btn-outline-secondary py-0" data-p="all">All</button></div>' +
            COLS.map(function (c) { return '<label><input type="checkbox" data-i="' + c.i + '"' + (hidden[c.i] ? '' : ' checked') + '> ' + esc(c.label) + (c.req ? ' <span class="text-danger">*</span>' : '') + '</label>'; }).join('');
        box.querySelectorAll('input[data-i]').forEach(function (cb) {
            cb.addEventListener('change', function () { hidden[cb.dataset.i] = !cb.checked; rebuildColumns(); });
        });
        box.querySelectorAll('button[data-p]').forEach(function (b) {
            b.addEventListener('click', function () {
                COLS.forEach(function (c) { hidden[c.i] = b.dataset.p === 'req' ? !c.req : false; });
                buildColsPanel(); rebuildColumns();
            });
        });
    }
    function rebuildColumns() { table.setColumns(colDefs()); refreshRows(); }
    $('mxdColsBtn').addEventListener('click', function () { $('mxdCols').hidden = !$('mxdCols').hidden; });
    document.addEventListener('click', function (e) { if (!e.target.closest('#mxdCols') && !e.target.closest('#mxdColsBtn')) $('mxdCols').hidden = true; });

    // -------------------------------------------------------------- toolbar
    $('mxdSearch').addEventListener('input', applyFilters);
    $('mxdScope').addEventListener('change', applyFilters);
    $('mxdFilter').addEventListener('change', function () { setFilter(this.value); });
    $('mxdBadgeOk').addEventListener('click', function () { setFilter('complete'); });
    $('mxdBadgeMiss').addEventListener('click', function () { setFilter('missing'); });
    $('mxdBadgeNone').addEventListener('click', function () { setFilter('none'); });
    $('mxdReload').addEventListener('click', function () {
        const sel = selectedSkus();
        const skus = sel.length ? sel : Object.keys(skuMap).filter(function (s) { return skuMap[s].loaded; });
        loadCells(skus, true);
    });

    $('mxdExport').addEventListener('click', async function () {
        const skus = selectedSkus();
        if (!skus.length) { job('Tick the SKUs (or a parent) to export.'); return; }
        job('Checking ' + skus.length + ' SKUs against the template…');
        try {
            const j = await post(URLS.check, { skus: skus });
            job('');
            checkedSkus = skus;
            let h = '<p><b>' + j.exportable + '</b> of ' + j.total + ' SKUs will be in the sheet; <b>' + j.complete + '</b> of them have every required column filled.</p>';
            if (j.suggested_only) h += '<div class="alert alert-warning py-2">' + j.suggested_only + ' SKUs only have a <b>suggested</b> category: confirm it on the Marketplace Export page first.</div>';
            if (j.no_category.length) h += '<div class="alert alert-danger py-2"><b>' + j.no_category.length + '</b> SKUs have no category and are left out.</div>';
            if (j.missing_count) h += '<p class="mb-1"><b>' + j.missing_count + '</b> SKUs still miss required columns (red in the sheet):</p><div style="max-height:260px;overflow:auto"><table class="table table-sm"><tbody>' + j.missing.map(function (m) { return '<tr><td style="white-space:nowrap">' + esc(m.sku) + '</td><td class="text-danger">' + esc(m.fields.join('; ')) + '</td></tr>'; }).join('') + '</tbody></table></div>';
            else if (j.exportable) h += '<div class="alert alert-success py-2">Every required column is filled.</div>';
            $('mxdCheckBody').innerHTML = h;
            $('mxdDownload').disabled = !j.exportable;
            bootstrap.Modal.getOrCreateInstance($('mxdCheckModal')).show();
        } catch (err) { job(err.message); }
    });
    $('mxdDownload').addEventListener('click', function () {
        $('mxdDlSkus').value = checkedSkus.join('\n');
        $('mxdDownloadForm').submit();
        bootstrap.Modal.getOrCreateInstance($('mxdCheckModal')).hide();
        job('Preparing the sheet — the download starts in a moment.');
    });

    init();
})();
</script>
@endsection
