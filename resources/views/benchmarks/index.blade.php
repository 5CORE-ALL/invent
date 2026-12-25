@extends('layouts.vertical', ['title' => ($account ?? 'ebay1') === 'ebay1' ? 'Benchmarks' : ($accountLabel.' Benchmarks'), 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #benchmarks-table .tabulator-col .tabulator-col-title,
        #benchmarks-table .tabulator-cell {
            font-size: 12px;
        }
        #benchmarks-table .tabulator-col .tabulator-col-title {
            white-space: normal;
        }
        #benchmarks-table .tabulator-row.bm-yours .tabulator-cell {
            background: #eef2ff;
            font-weight: 600;
        }
        #benchmarks-table .tabulator-row.bm-top .tabulator-cell {
            background: #f0fdf4;
        }
        #benchmarks-table .tabulator-row.bm-bottom .tabulator-cell {
            background: #fef2f2;
        }
        #benchmarks-table .tabulator-cell.bm-na {
            color: #9ca3af;
        }
        #benchmarks-table .tabulator-group {
            background: #e0e7ff;
            font-weight: 700;
        }
        .bm-toolbar .form-select,
        .bm-toolbar .form-control {
            width: auto;
            min-width: 150px;
        }

        /* Columns box: full-width panel pinned to the top of the page (same as /amazon-tabulator-view). */
        #column-dropdown-menu.show {
            position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important;
            inset: 0 0 auto 0 !important; transform: none !important;
            width: 100vw; min-width: 100vw; max-width: 100vw; max-height: 85vh;
            margin: 0 !important; border-radius: 0 0 8px 8px; z-index: 2000; overflow-y: auto;
            padding: 0.6rem 1rem 0.75rem; box-shadow: 0 6px 24px rgba(0, 0, 0, 0.25);
        }
        #column-dropdown-menu > li.col-vis-full { list-style: none; }
        #column-dropdown-menu .col-vis-groups {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px;
            list-style: none; margin: 0; padding: 0;
        }
        #column-dropdown-menu .col-vis-group {
            background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 6px; padding: 6px;
            min-height: 120px; display: flex; flex-direction: column;
        }
        #column-dropdown-menu .col-vis-toolbar { display: flex; gap: 6px; align-items: center; margin-bottom: 8px; flex-wrap: wrap; }
        #column-dropdown-menu .col-vis-toolbar .col-vis-search { flex: 1 1 200px; width: auto; }
        #column-dropdown-menu .col-vis-toolbar .col-vis-newname { flex: 0 1 170px; width: auto; }
        #column-dropdown-menu .col-vis-group-custom { background: #f3f0ff; border-color: #d9d0f5; }
        #column-dropdown-menu .col-vis-group-tools { display: flex; gap: 4px; margin-bottom: 6px; }
        #column-dropdown-menu .col-vis-group-tools .col-vis-group-search { flex: 1 1 auto; min-width: 0; width: auto; font-size: 0.72rem; }
        #column-dropdown-menu .col-vis-group-tools .btn { padding: 0 6px; line-height: 1.6; font-size: 0.7rem; }
        #column-dropdown-menu .col-vis-group-results { border: 1px solid #d9d0f5; border-radius: 4px; background: #fff; margin-bottom: 6px; max-height: 150px; overflow-y: auto; }
        #column-dropdown-menu .col-vis-result { display: flex; align-items: center; gap: 6px; width: 100%; margin: 0; padding: 3px 6px; font-size: 0.78rem; cursor: pointer; }
        #column-dropdown-menu .col-vis-result span { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #column-dropdown-menu .col-vis-result input { margin: 0; flex-shrink: 0; }
        #column-dropdown-menu .col-vis-result-foot { position: sticky; bottom: 0; display: flex; justify-content: space-between; align-items: center; gap: 6px; padding: 4px 6px; background: #f8f9fa; border-top: 1px solid #e9ecef; }
        #column-dropdown-menu .col-vis-result-all { display: flex; align-items: center; gap: 4px; margin: 0; font-size: 0.75rem; cursor: pointer; }
        #column-dropdown-menu .col-vis-result-foot .btn { padding: 0 8px; font-size: 0.72rem; }
        #column-dropdown-menu .col-vis-result:hover { background: #eef5ff; }
        #column-dropdown-menu .col-vis-result small { color: #868e96; white-space: nowrap; }
        #column-dropdown-menu .col-vis-noresult { padding: 4px 6px; font-size: 0.75rem; color: #868e96; }
        #column-dropdown-menu .col-vis-group.col-vis-drop-over { border-color: #0d6efd; background: #eef5ff; box-shadow: inset 0 0 0 1px rgba(13, 110, 253, 0.25); }
        #column-dropdown-menu .col-vis-group-title {
            display: flex; align-items: center; gap: 6px; font-size: 0.72rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.04em; color: #495057; margin: 0 0 6px;
            padding: 2px 4px; border-bottom: 1px solid #dee2e6; user-select: none; cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-title input[type="checkbox"] { margin: 0; flex-shrink: 0; cursor: pointer; }
        #column-dropdown-menu .col-vis-group-list { flex: 1; min-height: 60px; max-height: 320px; overflow-y: auto; margin: 0; padding: 0; list-style: none; }
        #column-dropdown-menu .col-vis-item { list-style: none; margin: 0; padding: 0; border-radius: 4px; cursor: grab; display: flex; align-items: center; }
        #column-dropdown-menu .col-vis-item:active { cursor: grabbing; }
        #column-dropdown-menu .col-vis-item > label { flex: 1 1 auto; min-width: 0; }
        #column-dropdown-menu .col-vis-item.col-vis-selected { background: #dbe7ff; box-shadow: inset 0 0 0 1px #6ea8fe; }
        #column-dropdown-menu .col-vis-group.col-vis-active { box-shadow: 0 0 0 2px #6f42c1; }
        #column-dropdown-menu .col-vis-item.col-vis-drop-before { box-shadow: inset 0 2px 0 0 #0d6efd; }
        #column-dropdown-menu .col-vis-item.col-vis-drop-after { box-shadow: inset 0 -2px 0 0 #0d6efd; }
        #column-dropdown-menu .col-vis-hint { font-size: 0.72rem; margin: -2px 0 8px; }
        #column-dropdown-menu .col-vis-status { color: #198754; font-weight: 600; }
        #column-dropdown-menu .col-vis-item-x { flex: 0 0 auto; border: 0; background: none; color: #dc3545; font-size: 1rem; line-height: 1; padding: 0 6px; cursor: pointer; opacity: 0.55; }
        #column-dropdown-menu .col-vis-item-x:hover { opacity: 1; background: rgba(220, 53, 69, 0.1); border-radius: 3px; }
        #column-dropdown-menu .col-vis-item.col-vis-dragging { opacity: 0.55; }
        #column-dropdown-menu .col-vis-item > label {
            display: flex; align-items: center; gap: 6px; padding: 3px 5px; cursor: pointer; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis; margin: 0; font-size: 0.8rem; user-select: none;
        }
        #column-dropdown-menu .col-vis-item > label input[type="checkbox"] { margin: 0; flex-shrink: 0; width: 14px; height: 14px; }
        #column-dropdown-menu .col-vis-item > label:hover { background: rgba(0, 0, 0, 0.04); border-radius: 3px; }
        @media (max-width: 768px) {
            #column-dropdown-menu .col-vis-groups { grid-template-columns: repeat(2, minmax(140px, 1fr)); }
        }
    </style>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function() {
            const DATA_URL = @json($dataUrl ?? route('benchmarks.data'));
            const COLUMN_CHANNEL = @json($columnChannel ?? 'benchmarks_tabulator');
            const COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
            const COLUMN_ORDER_URL = '/tabulator-column-order';
            const FIXED_FIELDS = ['category', 'section', 'benchmark', 'metric', 'value'];

            const $category = document.getElementById('bm-category');
            const $section = document.getElementById('bm-section');
            const $benchmark = document.getElementById('bm-benchmark');
            const $search = document.getElementById('bm-search');
            const $group = document.getElementById('bm-group');
            const $count = document.getElementById('bm-count');
            const $source = document.getElementById('bm-source');
            const $empty = document.getElementById('bm-empty');

            /** "96%", "1,234", "10.2" -> number; anything else ("Not relevant", "") -> null. */
            function toNumber(v) {
                if (v === null || v === undefined) return null;
                const s = String(v).replace(/[%,$\s]/g, '');
                if (s === '' || isNaN(Number(s))) return null;
                return Number(s);
            }

            /** Numeric sort on the displayed text; non-numeric cells always sink to the bottom. */
            function textNumberSorter(a, b, aRow, bRow, column, dir) {
                const x = toNumber(a), y = toNumber(b);
                if (x === null && y === null) return 0;
                if (x === null) return dir === 'asc' ? 1 : -1;
                if (y === null) return dir === 'asc' ? -1 : 1;
                return x - y;
            }

            function valueFormatter(cell) {
                const v = cell.getValue();
                if (v === '' || v === null || v === undefined) return '';
                if (toNumber(v) === null) {
                    cell.getElement().classList.add('bm-na');
                }
                return String(v).replace(/[<>&]/g, function(c) {
                    return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[c];
                });
            }

            function fillSelect(el, values, allLabel) {
                const current = el.value;
                el.innerHTML = '';
                el.appendChild(new Option(allLabel, ''));
                values.forEach(function(v) { el.appendChild(new Option(v, v)); });
                if (values.indexOf(current) !== -1) el.value = current;
            }

            function distinct(rows, key) {
                const seen = [];
                rows.forEach(function(r) { if (r[key] && seen.indexOf(r[key]) === -1) seen.push(r[key]); });
                return seen;
            }

            let table = null;

            function applyFilters() {
                if (!table) return;
                const cat = $category.value, sec = $section.value, bm = $benchmark.value;
                const q = $search.value.trim().toLowerCase();
                const filters = [];
                if (cat) filters.push({ field: 'category', type: '=', value: cat });
                if (sec) filters.push({ field: 'section', type: '=', value: sec });
                if (bm) filters.push({ field: 'benchmark', type: '=', value: bm });
                table.setFilter(filters.length ? filters : []);
                if (q) {
                    table.addFilter(function(row) {
                        return Object.keys(row).some(function(k) {
                            return String(row[k] == null ? '' : row[k]).toLowerCase().indexOf(q) !== -1;
                        });
                    });
                }
                $count.textContent = 'Rows: ' + table.getDataCount('active').toLocaleString();
            }

            function build(payload) {
                const rows = payload.rows || [];
                if ($source) {
                    $source.textContent = payload.source && payload.source.filename
                        ? payload.source.filename : 'No workbook uploaded';
                }

                if (!rows.length) {
                    $empty.classList.remove('d-none');
                    document.getElementById('benchmarks-table').classList.add('d-none');
                    return;
                }

                fillSelect($category, distinct(rows, 'category'), 'All categories');
                fillSelect($section, distinct(rows, 'section'), 'All sections');

                const columns = [
                    { title: 'Category', field: 'category', frozen: true, width: 200, headerFilter: 'input',
                      headerFilterPlaceholder: 'Search...', sorter: 'string' },
                    { title: 'Section', field: 'section', frozen: true, width: 170, sorter: 'string' },
                    { title: 'Benchmark', field: 'benchmark', frozen: true, width: 100, sorter: 'string',
                      tooltip: function(e, cell) { return cell.getRow().getData().benchmark_label || ''; } },
                    { title: 'Metric', field: 'metric', width: 170, sorter: 'string' },
                    { title: 'Value', field: 'value', width: 90, hozAlign: 'right',
                      sorter: textNumberSorter, formatter: valueFormatter },
                    { title: 'Price Range', field: 'price_range', width: 110, sorter: 'string' },
                    { title: 'Sales Rank', field: 'sales_rank', width: 100, hozAlign: 'right' },
                ];

                (payload.columns || []).forEach(function(col) {
                    columns.push({
                        title: col.title, field: col.field, width: 110, hozAlign: 'right',
                        sorter: textNumberSorter, formatter: valueFormatter,
                        headerTooltip: col.title
                    });
                });

                table = new Tabulator('#benchmarks-table', {
                    data: rows,
                    layout: 'fitData',
                    height: 'calc(100vh - 330px)',
                    columns: columns,
                    groupBy: $group.checked ? 'category' : false,
                    groupStartOpen: true,
                    groupToggleElement: 'header',
                    rowFormatter: function(row) {
                        const el = row.getElement();
                        const b = row.getData().benchmark;
                        el.classList.remove('bm-yours', 'bm-top', 'bm-bottom');
                        if (b === 'Yours') el.classList.add('bm-yours');
                        else if (b === 'Top 10%') el.classList.add('bm-top');
                        else if (b === 'Bottom 10%') el.classList.add('bm-bottom');
                    }
                });
                table.on('tableBuilt', applyFilters);
                // Saved columns (shown / hidden + order) come back from the server, then the Columns box is drawn.
                table.on('tableBuilt', function() {
                    loadSavedColumnLayout().then(buildColumnBox);
                });
                table.on('columnMoved', function() {
                    if (colApplying) return;
                    scheduleColumnOrderSave();
                    buildColumnBox();
                });
                table.on('dataFiltered', function() {
                    $count.textContent = 'Rows: ' + table.getDataCount('active').toLocaleString();
                });
            }

            [$category, $section, $benchmark].forEach(function(el) { el.addEventListener('change', applyFilters); });
            $search.addEventListener('input', applyFilters);
            $group.addEventListener('change', function() {
                if (table) table.setGroupBy($group.checked ? 'category' : false);
            });

            /*
             * Columns box (same as /amazon-tabulator-view).
             * - Ticking / unticking a column shows / hides it and saves it at once in channel_tabulator_column_settings.
             * - Column order is saved there too ("Save & Close", or after a change in the box).
             * - Your own headers, renames, moves and copies are remembered in this browser.
             */
            const FROZEN_FIELDS = ['category', 'section', 'benchmark'];   // stay pinned on the left, never re-ordered
            const COL_BASE_KEYS = ['basic', 'details', 'attributes'];
            const COL_BASE_LABELS = { basic: 'Basic', details: 'Details', attributes: 'Attributes' };
            const COL_BASIC_FIELDS = ['category', 'section', 'benchmark', 'metric', 'value'];
            const COL_DETAIL_FIELDS = ['price_range', 'sales_rank'];
            const COL_LS = 'benchmarks_cols_' + COLUMN_CHANNEL + '_';

            const colMenu = document.getElementById('column-dropdown-menu');
            let colActiveCat = '';
            let colFlashMsg = '';
            let colDropRef = null;
            let colApplying = false;
            let colOrderTimer = null;
            let colArrangeTimer = null;
            let colClipboard = [];
            let colLastSelectedLi = null;
            const colPicked = {};

            function lsLoad(name, fallback) {
                try {
                    const p = JSON.parse(localStorage.getItem(COL_LS + name) || 'null');
                    return (p !== null && typeof p === 'object' && Array.isArray(p) === Array.isArray(fallback)) ? p : fallback;
                } catch (e) { return fallback; }
            }
            function lsSave(name, value) {
                try { localStorage.setItem(COL_LS + name, JSON.stringify(value)); } catch (e) { /* storage blocked */ }
            }
            function csrf() {
                const m = document.querySelector('meta[name="csrf-token"]');
                return m ? m.getAttribute('content') : '';
            }
            function postJson(url, body) {
                return fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify(body)
                }).catch(function(err) { console.error('Error saving columns:', err); });
            }
            function getJson(url) {
                return fetch(url + '?channel=' + encodeURIComponent(COLUMN_CHANNEL), {
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }
                }).then(function(r) { return r.json(); });
            }

            function loadGroups() {
                return lsLoad('groups', []).filter(function(g) {
                    return g && /^u_[a-z0-9]+$/.test(String(g.key || '')) && String(g.label || '').trim();
                }).map(function(g) { return { key: String(g.key), label: String(g.label).trim().slice(0, 30) }; });
            }
            function colKeys() { return COL_BASE_KEYS.concat(loadGroups().map(function(g) { return g.key; })); }
            function colIsCustom(key) { return COL_BASE_KEYS.indexOf(key) === -1; }
            function colLabel(key) {
                if (COL_BASE_LABELS[key]) {
                    return String(lsLoad('labels', {})[key] || '').trim() || COL_BASE_LABELS[key];
                }
                const g = loadGroups().filter(function(x) { return x.key === key; })[0];
                return g ? g.label : key;
            }
            function colTitle(def) {
                const raw = def && def.title != null ? def.title : (def && def.field) || '';
                return String(raw).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim() || String(def.field);
            }
            function colClassify(field) {
                if (COL_BASIC_FIELDS.indexOf(field) !== -1) return 'basic';
                if (COL_DETAIL_FIELDS.indexOf(field) !== -1) return 'details';
                return 'attributes';
            }
            function colExtraAdd(field, cat) {
                const ex = lsLoad('extra', {});
                const list = Array.isArray(ex[field]) ? ex[field] : [];
                if (list.indexOf(cat) === -1) list.push(cat);
                ex[field] = list;
                lsSave('extra', ex);
            }
            function colExtraRemove(field, cat) {
                const ex = lsLoad('extra', {});
                if (!Array.isArray(ex[field])) return;
                ex[field] = ex[field].filter(function(c) { return c !== cat; });
                if (!ex[field].length) delete ex[field];
                lsSave('extra', ex);
            }
            /** Order of the columns inside each header: { header key: [fields] }. */
            function colSaveListOrder(list) {
                if (!list) return;
                const ord = lsLoad('order', {});
                ord[list.dataset.category] = Array.from(list.children)
                    .filter(function(li) { return li.classList.contains('col-vis-item'); })
                    .map(function(li) { return li.dataset.field; });
                lsSave('order', ord);
            }
            function colApplyListOrder(lists) {
                const ord = lsLoad('order', {});
                Object.keys(lists).forEach(function(cat) {
                    const saved = ord[cat];
                    if (!Array.isArray(saved)) return;
                    const rank = function(f) { const i = saved.indexOf(f); return i < 0 ? 1e6 : i; };
                    Array.from(lists[cat].children).map(function(li, i) { return { li: li, i: i }; })
                        .sort(function(a, b) { return (rank(a.li.dataset.field) - rank(b.li.dataset.field)) || (a.i - b.i); })
                        .forEach(function(o) { lists[cat].appendChild(o.li); });
                });
            }

            function colSyncHeaderCb(groupEl) {
                if (!groupEl) return;
                const headerCb = groupEl.querySelector('.col-vis-group-toggle');
                const cbs = groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]');
                if (!headerCb || !cbs.length) return;
                let n = 0;
                cbs.forEach(function(cb) { if (cb.checked) n++; });
                headerCb.checked = n === cbs.length;
                headerCb.indeterminate = n > 0 && n < cbs.length;
            }
            /** Same column under several headers: keep every checkbox of one field equal. */
            function colSyncField(field, checked) {
                colMenu.querySelectorAll('.col-vis-item input.col-vis-field-toggle').forEach(function(cb) {
                    if (cb.getAttribute('data-field') === field) cb.checked = checked;
                });
                colMenu.querySelectorAll('.col-vis-group').forEach(colSyncHeaderCb);
            }

            /** Save which columns are shown (called when an input is ticked / unticked). */
            function saveColumnVisibility() {
                if (!table) return;
                const visibility = {};
                table.getColumns().forEach(function(col) {
                    const f = col.getField();
                    if (f) visibility[f] = col.isVisible();
                });
                postJson(COLUMN_VISIBILITY_URL, { channel: COLUMN_CHANNEL, visibility: visibility });
            }

            function currentColumnOrder() {
                if (!table) return [];
                return table.getColumns().map(function(c) { return c.getField(); }).filter(function(f) { return !!f; });
            }
            function saveColumnOrder() {
                if (!table || colApplying) return;
                const order = currentColumnOrder();
                if (order.length) postJson(COLUMN_ORDER_URL, { channel: COLUMN_CHANNEL, order: order });
            }
            function scheduleColumnOrderSave() {
                if (colOrderTimer) clearTimeout(colOrderTimer);
                colOrderTimer = setTimeout(saveColumnOrder, 350);
            }
            /** Move the (non-pinned) columns into the given order. */
            function moveColumnsToOrder(order) {
                if (!table) return;
                const list = order.filter(function(f) { return FROZEN_FIELDS.indexOf(f) === -1; });
                colApplying = true;
                try {
                    for (let i = 0; i < list.length; i++) {
                        const cols = table.getColumns().filter(function(c) {
                            const f = c.getField();
                            return f && FROZEN_FIELDS.indexOf(f) === -1;
                        });
                        const idx = cols.findIndex(function(c) { return c.getField() === list[i]; });
                        if (idx === i || idx < 0) continue;
                        if (i === 0) table.moveColumn(list[i], cols[0].getField(), false);
                        else table.moveColumn(list[i], list[i - 1], true);
                    }
                } catch (err) {
                    console.error('Error arranging columns:', err);
                } finally {
                    colApplying = false;
                }
            }
            function applySavedColumnOrder(order) {
                if (!Array.isArray(order) || !order.length) return;
                const existing = currentColumnOrder();
                const seen = {};
                const valid = [];
                order.forEach(function(f) {
                    if (f && !seen[f] && existing.indexOf(f) !== -1) { seen[f] = true; valid.push(f); }
                });
                existing.forEach(function(f) { if (!seen[f]) { seen[f] = true; valid.push(f); } });
                moveColumnsToOrder(valid);
            }
            /**
             * A header you made (or whose columns you re-ordered) becomes one block of columns in the table,
             * in the order shown in the box, starting where its left-most column already was.
             */
            function applyColumnArrangement() {
                if (!table) return;
                const cats = lsLoad('cats', {});
                const extras = lsLoad('extra', {});
                const ord = lsLoad('order', {});
                const groups = [];
                loadGroups().forEach(function(g) {
                    const members = new Set();
                    Object.keys(cats).forEach(function(f) { if (cats[f] === g.key) members.add(f); });
                    Object.keys(extras).forEach(function(f) { if (Array.isArray(extras[f]) && extras[f].indexOf(g.key) !== -1) members.add(f); });
                    const saved = Array.isArray(ord[g.key]) ? ord[g.key] : [];
                    const list = saved.filter(function(f) { return members.has(f); });
                    members.forEach(function(f) { if (list.indexOf(f) === -1) list.push(f); });
                    if (list.length) groups.push(list);
                });
                COL_BASE_KEYS.forEach(function(cat) {
                    if (!Array.isArray(ord[cat]) || !ord[cat].length) return;
                    const own = ord[cat].filter(function(f) { return !(Array.isArray(extras[f]) && extras[f].indexOf(cat) !== -1); });
                    if (own.length) groups.push(own);
                });
                if (!groups.length) return;
                let order = currentColumnOrder().filter(function(f) { return FROZEN_FIELDS.indexOf(f) === -1; });
                const consumed = new Set();
                groups.forEach(function(list) {
                    const have = new Set(order);
                    const L = [];
                    list.forEach(function(f) { if (have.has(f) && !consumed.has(f) && L.indexOf(f) === -1) L.push(f); });
                    L.forEach(function(f) { consumed.add(f); });
                    if (L.length < 2) return;
                    const inL = new Set(L);
                    const next = [];
                    let placed = false;
                    order.forEach(function(f) {
                        if (inL.has(f)) {
                            if (!placed) { placed = true; L.forEach(function(x) { next.push(x); }); }
                        } else {
                            next.push(f);
                        }
                    });
                    order = next;
                });
                moveColumnsToOrder(order);
            }
            function scheduleColumnArrangement() {
                if (colArrangeTimer) clearTimeout(colArrangeTimer);
                colArrangeTimer = setTimeout(function() {
                    colArrangeTimer = null;
                    applyColumnArrangement();
                    scheduleColumnOrderSave();
                }, 250);
            }

            /** Apply the saved on / off and order from the server, then draw the box. */
            function loadSavedColumnLayout() {
                return getJson(COLUMN_VISIBILITY_URL)
                    .then(function(saved) {
                        if (!saved || typeof saved !== 'object') return;
                        table.getColumns().forEach(function(col) {
                            const f = col.getField();
                            if (!f || !Object.prototype.hasOwnProperty.call(saved, f)) return;
                            if (saved[f]) col.show(); else col.hide();
                        });
                    })
                    .catch(function(err) { console.error('Error loading column visibility:', err); })
                    .then(function() { return getJson(COLUMN_ORDER_URL); })
                    .then(function(resp) {
                        if (resp && resp.success) applySavedColumnOrder(resp.order);
                    })
                    .catch(function(err) { console.error('Error loading column order:', err); })
                    .then(function() { applyColumnArrangement(); });
            }

            // ---- drag a column to re-order / move it to another header ----
            function clearDropMarks(root) {
                (root || document).querySelectorAll('.col-vis-drop-before, .col-vis-drop-after').forEach(function(el) {
                    el.classList.remove('col-vis-drop-before', 'col-vis-drop-after');
                });
            }
            function bindItemDrag(li, groupEls) {
                li.draggable = true;
                li.addEventListener('dragstart', function(e) {
                    e.stopPropagation();
                    li.classList.add('col-vis-dragging');
                    e.dataTransfer.setData('text/plain', li.dataset.field || '');
                    e.dataTransfer.setData('text/col-vis-field', li.dataset.field || '');
                    e.dataTransfer.setData('text/col-vis-from', li.dataset.group || '');
                    e.dataTransfer.effectAllowed = 'move';
                });
                li.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    const r = li.getBoundingClientRect();
                    const after = (e.clientY - r.top) > r.height / 2;
                    clearDropMarks(li.parentNode);
                    li.classList.add(after ? 'col-vis-drop-after' : 'col-vis-drop-before');
                    colDropRef = { li: li, after: after };
                });
                li.addEventListener('dragend', function() {
                    colDropRef = null;
                    clearDropMarks(colMenu);
                    li.classList.remove('col-vis-dragging');
                    Object.keys(groupEls).forEach(function(k) { groupEls[k].classList.remove('col-vis-drop-over'); });
                });
            }
            function bindGroupDrop(group, list) {
                [group, list].forEach(function(zone) {
                    zone.addEventListener('dragover', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        group.classList.add('col-vis-drop-over');
                        if (!e.target.closest || !e.target.closest('.col-vis-item')) colDropRef = null;
                        e.dataTransfer.dropEffect = 'move';
                    });
                    zone.addEventListener('dragleave', function(e) {
                        if (!group.contains(e.relatedTarget)) group.classList.remove('col-vis-drop-over');
                    });
                    zone.addEventListener('drop', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        group.classList.remove('col-vis-drop-over');
                        const field = e.dataTransfer.getData('text/col-vis-field') || e.dataTransfer.getData('text/plain');
                        if (!field) return;
                        const from = e.dataTransfer.getData('text/col-vis-from');
                        const li = colMenu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"][data-group="' + CSS.escape(from) + '"]')
                            || colMenu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]');
                        if (!li) return;
                        const nextCat = group.dataset.category;
                        if (!nextCat) return;
                        const ref = (colDropRef && list.contains(colDropRef.li) && colDropRef.li !== li) ? colDropRef : null;
                        const place = function() {
                            if (ref) list.insertBefore(li, ref.after ? ref.li.nextSibling : ref.li);
                            else list.appendChild(li);
                        };
                        colDropRef = null;
                        clearDropMarks(colMenu);
                        if (li.dataset.group === nextCat) {          // same header: only the order changes
                            place();
                            colSaveListOrder(list);
                            scheduleColumnArrangement();
                            return;
                        }
                        if (list.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]')) return;
                        const fromGroup = li.closest('.col-vis-group');
                        const prevCat = li.dataset.group;
                        place();
                        li.dataset.group = nextCat;
                        const cb = li.querySelector('input[type="checkbox"]');
                        if (cb) cb.dataset.group = nextCat;
                        if (li.dataset.copy === '1') {
                            colExtraRemove(field, prevCat);
                            colExtraAdd(field, nextCat);
                        } else {
                            const cats = lsLoad('cats', {});
                            cats[field] = nextCat;
                            lsSave('cats', cats);
                        }
                        colSyncHeaderCb(fromGroup);
                        colSyncHeaderCb(group);
                        colSaveListOrder(list);
                        colSaveListOrder(fromGroup ? fromGroup.querySelector('.col-vis-group-list') : null);
                        scheduleColumnArrangement();
                    });
                });
            }

            function buildColumnBox() {
                if (!colMenu || !table) return;
                colMenu.innerHTML = '';
                const cats = lsLoad('cats', {});
                const extras = lsLoad('extra', {});
                const visKeys = colKeys();
                const lists = {};
                const groupEls = {};

                const groupsLi = document.createElement('li');
                groupsLi.className = 'col-vis-full';
                const groupsWrap = document.createElement('div');
                groupsWrap.className = 'col-vis-groups';

                const toolbarLi = document.createElement('li');
                toolbarLi.className = 'col-vis-full';
                toolbarLi.innerHTML = '<div class="col-vis-toolbar">'
                    + '<input type="search" class="form-control form-control-sm col-vis-search" placeholder="Quick search columns…" autocomplete="off">'
                    + '<input type="text" class="form-control form-control-sm col-vis-newname" maxlength="30" placeholder="New header name" autocomplete="off">'
                    + '<button type="button" class="btn btn-sm btn-primary col-vis-addgroup" title="Add a new header (column group)">+ Add header</button>'
                    + '<button type="button" class="btn btn-sm btn-success col-vis-save ms-auto" title="Arrange the table columns as shown here, save, and close">Save &amp; Close</button>'
                    + '</div>'
                    + '<div class="col-vis-hint"><span class="col-vis-status"></span>'
                    + '<span class="text-muted">⌘/Ctrl + click a column to select (Shift = range) · ⌘/Ctrl+C copy · ⌘/Ctrl+V paste into the highlighted header · drag a column to move or re-order it</span></div>';
                colMenu.appendChild(toolbarLi);
                if (colFlashMsg) {
                    toolbarLi.querySelector('.col-vis-status').textContent = colFlashMsg + ' ';
                    colFlashMsg = '';
                }

                visKeys.forEach(function(cat) {
                    const group = document.createElement('div');
                    group.className = 'col-vis-group' + (colIsCustom(cat) ? ' col-vis-group-custom' : '');
                    group.dataset.category = cat;
                    if (cat === colActiveCat) group.classList.add('col-vis-active');

                    const titleEl = document.createElement('label');
                    titleEl.className = 'col-vis-group-title';
                    const groupCb = document.createElement('input');
                    groupCb.type = 'checkbox';
                    groupCb.className = 'col-vis-group-toggle';
                    groupCb.dataset.group = cat;
                    groupCb.title = 'Select / deselect all in ' + colLabel(cat);
                    titleEl.appendChild(groupCb);
                    titleEl.appendChild(document.createTextNode(colLabel(cat)));
                    group.appendChild(titleEl);

                    const tools = document.createElement('div');
                    tools.className = 'col-vis-group-tools';
                    tools.innerHTML = '<input type="search" class="form-control form-control-sm col-vis-group-search" placeholder="Search &amp; add column…" autocomplete="off" data-category="' + cat + '">'
                        + '<button type="button" class="btn btn-sm btn-outline-secondary col-vis-rename" data-category="' + cat + '" title="Rename this header"><i class="fas fa-pen"></i></button>'
                        + (colIsCustom(cat)
                            ? '<button type="button" class="btn btn-sm btn-outline-danger col-vis-delgroup" data-category="' + cat + '" title="Delete this header (its columns go back to their normal header)"><i class="fas fa-trash-alt"></i></button>'
                            : '');
                    group.appendChild(tools);
                    const results = document.createElement('div');
                    results.className = 'col-vis-group-results';
                    results.style.display = 'none';
                    group.appendChild(results);

                    const list = document.createElement('ul');
                    list.className = 'col-vis-group-list';
                    list.dataset.category = cat;
                    group.appendChild(list);
                    groupsWrap.appendChild(group);
                    lists[cat] = list;
                    groupEls[cat] = group;
                    bindGroupDrop(group, list);
                });

                table.getColumns().forEach(function(col) {
                    const def = col.getDefinition();
                    const field = def.field;
                    if (!field) return;
                    const title = colTitle(def);
                    let cat = cats[field];
                    if (visKeys.indexOf(cat) === -1) cat = colClassify(field);
                    const isVisible = col.isVisible();

                    const makeItem = function(itemCat, isCopy) {
                        const li = document.createElement('li');
                        li.className = 'col-vis-item';
                        li.dataset.field = field;
                        li.dataset.group = itemCat;
                        if (isCopy) li.dataset.copy = '1';

                        const label = document.createElement('label');
                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.value = field;
                        checkbox.setAttribute('data-field', field);
                        checkbox.className = 'col-vis-field-toggle';
                        checkbox.dataset.group = itemCat;
                        checkbox.checked = isVisible;
                        label.appendChild(checkbox);
                        label.appendChild(document.createTextNode(' ' + title));
                        label.title = title + ' (drag to another header)';
                        li.appendChild(label);

                        const xBtn = document.createElement('button');
                        xBtn.type = 'button';
                        xBtn.className = 'col-vis-item-x';
                        xBtn.innerHTML = '&times;';
                        xBtn.dataset.field = field;
                        xBtn.title = isCopy ? 'Remove from this header' : 'Remove from this header (in a normal header: hide the column)';
                        li.appendChild(xBtn);
                        bindItemDrag(li, groupEls);
                        lists[itemCat].appendChild(li);
                    };
                    makeItem(cat, false);
                    const extraCats = extras[field];
                    if (Array.isArray(extraCats)) {
                        extraCats.forEach(function(c) { if (c !== cat && lists[c]) makeItem(c, true); });
                    }
                });

                colApplyListOrder(lists);
                Object.keys(lsLoad('order', {})).forEach(function(cat) { if (lists[cat]) colSaveListOrder(lists[cat]); });
                visKeys.forEach(function(cat) { colSyncHeaderCb(groupEls[cat]); });

                groupsLi.appendChild(groupsWrap);
                colMenu.appendChild(groupsLi);
            }

            // ---- helpers for the box ----
            function colMoveToGroup(field, cat) {
                const li = colMenu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]:not([data-copy="1"])');
                const group = colMenu.querySelector('.col-vis-group[data-category="' + CSS.escape(cat) + '"]');
                if (!li || !group) return;
                const fromGroup = li.closest('.col-vis-group');
                group.querySelector('.col-vis-group-list').appendChild(li);
                li.dataset.group = cat;
                const cb = li.querySelector('input[type="checkbox"]');
                if (cb) cb.dataset.group = cat;
                const cats = lsLoad('cats', {});
                cats[field] = cat;
                lsSave('cats', cats);
                colSyncHeaderCb(fromGroup);
                colSyncHeaderCb(group);
                colSaveListOrder(group.querySelector('.col-vis-group-list'));
                colSaveListOrder(fromGroup ? fromGroup.querySelector('.col-vis-group-list') : null);
                scheduleColumnArrangement();
            }
            function colAddHeader() {
                const input = colMenu.querySelector('.col-vis-newname');
                const name = input ? input.value.trim().slice(0, 30) : '';
                if (!name) { if (input) input.focus(); return; }
                const list = loadGroups();
                const dup = list.concat(COL_BASE_KEYS.map(function(k) { return { label: colLabel(k) }; }))
                    .some(function(g) { return String(g.label).toLowerCase() === name.toLowerCase(); });
                if (dup) { alert('A header named "' + name + '" already exists.'); return; }
                list.push({ key: 'u_' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5), label: name });
                lsSave('groups', list);
                buildColumnBox();
            }
            function pickedSet(cat) { return colPicked[cat] || (colPicked[cat] = new Set()); }
            function syncResultFoot(box) {
                const cbs = box.querySelectorAll('.col-vis-result-cb');
                const n = Array.from(cbs).filter(function(c) { return c.checked; }).length;
                const all = box.querySelector('.col-vis-result-cb-all');
                const btn = box.querySelector('.col-vis-add-selected');
                if (all) { all.checked = cbs.length > 0 && n === cbs.length; all.indeterminate = n > 0 && n < cbs.length; }
                if (btn) { btn.disabled = n === 0; btn.textContent = n ? ('Add selected (' + n + ')') : 'Add selected'; }
            }
            function paintGroupResults(searchEl) {
                const group = searchEl.closest('.col-vis-group');
                const box = group ? group.querySelector('.col-vis-group-results') : null;
                if (!box) return;
                const cat = group.dataset.category;
                const picked = pickedSet(cat);
                const q = searchEl.value.trim().toLowerCase();
                if (!q) { picked.clear(); box.style.display = 'none'; box.innerHTML = ''; return; }
                const hits = [];
                const seen = {};
                colMenu.querySelectorAll('.col-vis-item').forEach(function(li) {
                    if (li.dataset.group === cat) seen[li.dataset.field] = true;
                });
                colMenu.querySelectorAll('.col-vis-item:not([data-copy="1"])').forEach(function(li) {
                    if (seen[li.dataset.field]) return;
                    seen[li.dataset.field] = true;
                    const text = ((li.querySelector('label') || li).textContent || '').trim();
                    if (text.toLowerCase().indexOf(q) !== -1) hits.push({ field: li.dataset.field, text: text, from: colLabel(li.dataset.group) });
                });
                const shown = hits.slice(0, 40);
                Array.from(picked).forEach(function(f) { if (!shown.some(function(h) { return h.field === f; })) picked.delete(f); });
                box.innerHTML = '';
                if (!shown.length) {
                    box.innerHTML = '<div class="col-vis-noresult">No column found</div>';
                    box.style.display = '';
                    return;
                }
                shown.forEach(function(h) {
                    const row = document.createElement('label');
                    row.className = 'col-vis-result';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.className = 'col-vis-result-cb';
                    cb.dataset.field = h.field;
                    cb.checked = picked.has(h.field);
                    const name = document.createElement('span');
                    name.textContent = h.text;
                    const from = document.createElement('small');
                    from.textContent = h.from;
                    row.appendChild(cb); row.appendChild(name); row.appendChild(from);
                    box.appendChild(row);
                });
                const foot = document.createElement('div');
                foot.className = 'col-vis-result-foot';
                foot.innerHTML = '<label class="col-vis-result-all"><input type="checkbox" class="col-vis-result-cb-all"> All</label>'
                    + '<button type="button" class="btn btn-sm btn-primary col-vis-add-selected" disabled>Add selected</button>';
                box.appendChild(foot);
                box.style.display = '';
                syncResultFoot(box);
            }
            function colSetActive(cat) {
                colActiveCat = cat || '';
                colMenu.querySelectorAll('.col-vis-group').forEach(function(g) {
                    g.classList.toggle('col-vis-active', g.dataset.category === colActiveCat);
                });
            }
            function colFlash(msg) {
                const el = colMenu.querySelector('.col-vis-status');
                if (el) el.textContent = msg + ' ';
            }
            function closeColumnBox() {
                const tg = document.getElementById('columnVisibilityDropdown');
                if (tg && window.bootstrap && bootstrap.Dropdown) bootstrap.Dropdown.getOrCreateInstance(tg).hide();
                else if (tg) tg.click();
            }

            function initColumnBox() {
                if (!colMenu) return;

                // Tick / untick: show or hide the column and save it in the table.
                colMenu.addEventListener('change', function(e) {
                    const t = e.target;
                    if (!t.classList || t.type !== 'checkbox' || !table) return;

                    // "Search & add column" pick list: only picks, never switches a column.
                    const resBox = t.closest('.col-vis-group-results');
                    if (resBox) {
                        const cat = t.closest('.col-vis-group').dataset.category;
                        const picked = pickedSet(cat);
                        if (t.classList.contains('col-vis-result-cb')) {
                            if (t.checked) picked.add(t.dataset.field); else picked.delete(t.dataset.field);
                        } else if (t.classList.contains('col-vis-result-cb-all')) {
                            resBox.querySelectorAll('.col-vis-result-cb').forEach(function(c) {
                                c.checked = t.checked;
                                if (t.checked) picked.add(c.dataset.field); else picked.delete(c.dataset.field);
                            });
                        }
                        syncResultFoot(resBox);
                        return;
                    }

                    if (t.classList.contains('col-vis-group-toggle')) {      // header: all columns of the header
                        const checked = t.checked;
                        const groupEl = t.closest('.col-vis-group');
                        (groupEl ? groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]') : []).forEach(function(cb) {
                            const field = cb.getAttribute('data-field');
                            cb.checked = checked;
                            const col = table.getColumn(field);
                            if (!col) return;
                            if (checked) col.show(); else col.hide();
                            colSyncField(field, checked);
                        });
                        t.indeterminate = false;
                        saveColumnVisibility();
                        return;
                    }

                    if (!t.classList.contains('col-vis-field-toggle')) return;
                    const field = t.getAttribute('data-field');
                    const col = table.getColumn(field);
                    if (!col) return;
                    if (t.checked) col.show(); else col.hide();
                    colSyncField(field, t.checked);
                    saveColumnVisibility();
                });

                colMenu.addEventListener('input', function(e) {
                    const t = e.target;
                    if (!t.classList) return;
                    if (t.classList.contains('col-vis-search')) {
                        const q = t.value.trim().toLowerCase();
                        colMenu.querySelectorAll('.col-vis-item').forEach(function(li) {
                            li.style.display = (!q || ((li.querySelector('label') || li).textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
                        });
                    } else if (t.classList.contains('col-vis-group-search')) {
                        paintGroupResults(t);
                    }
                });
                colMenu.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('col-vis-newname')) {
                        e.preventDefault();
                        colAddHeader();
                    }
                });
                colMenu.addEventListener('mousedown', function(e) {
                    const g = e.target.closest ? e.target.closest('.col-vis-group') : null;
                    if (g) colSetActive(g.dataset.category);
                });

                colMenu.addEventListener('click', function(e) {
                    // Keep the box open when clicking checkboxes / labels.
                    if (e.target.closest('label') || e.target.type === 'checkbox') e.stopPropagation();

                    // Ctrl/Cmd + click (Shift = range) selects columns without ticking them.
                    const lab = e.target.closest ? e.target.closest('.col-vis-item > label') : null;
                    if (lab) {
                        const li = lab.closest('.col-vis-item');
                        if (e.ctrlKey || e.metaKey || e.shiftKey) {
                            e.preventDefault();
                            if (e.shiftKey && colLastSelectedLi && colLastSelectedLi.parentNode === li.parentNode) {
                                const items = Array.from(li.parentNode.children);
                                const a = items.indexOf(colLastSelectedLi), b = items.indexOf(li);
                                items.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function(x) { x.classList.add('col-vis-selected'); });
                            } else {
                                li.classList.toggle('col-vis-selected');
                                colLastSelectedLi = li;
                            }
                            const g = li.closest('.col-vis-group');
                            if (g) colSetActive(g.dataset.category);
                        } else {
                            colMenu.querySelectorAll('.col-vis-item.col-vis-selected').forEach(function(x) { x.classList.remove('col-vis-selected'); });
                        }
                    }

                    if (e.target.closest('.col-vis-save')) {
                        e.preventDefault();
                        if (colArrangeTimer) { clearTimeout(colArrangeTimer); colArrangeTimer = null; }
                        applyColumnArrangement();
                        saveColumnVisibility();
                        saveColumnOrder();
                        closeColumnBox();
                        return;
                    }
                    if (e.target.closest('.col-vis-addgroup')) { e.preventDefault(); colAddHeader(); return; }

                    const xBtn = e.target.closest('.col-vis-item-x');
                    if (xBtn) {
                        e.preventDefault();
                        e.stopPropagation();
                        const li = xBtn.closest('.col-vis-item');
                        if (!li) return;
                        const field = li.dataset.field;
                        if (li.dataset.copy === '1') {
                            // A copy under this header: take it out of here (the column and its own header stay).
                            colExtraRemove(field, li.dataset.group);
                            const grp = li.closest('.col-vis-group');
                            li.remove();
                            colSyncHeaderCb(grp);
                            colSaveListOrder(grp ? grp.querySelector('.col-vis-group-list') : null);
                            scheduleColumnArrangement();
                        } else if (colIsCustom(li.dataset.group)) {
                            // Your header: the column goes back to its normal header.
                            colMoveToGroup(field, colClassify(field));
                            const cats = lsLoad('cats', {});
                            delete cats[field];
                            lsSave('cats', cats);
                        } else {
                            // Normal header: hide the column (tick it again to bring it back) and save.
                            const col = table.getColumn(field);
                            if (col) col.hide();
                            colSyncField(field, false);
                            saveColumnVisibility();
                        }
                        return;
                    }

                    const addSel = e.target.closest('.col-vis-add-selected');
                    if (addSel) {
                        e.preventDefault();
                        const group = addSel.closest('.col-vis-group');
                        if (!group) return;
                        const cat = group.dataset.category;
                        Array.from(pickedSet(cat)).forEach(function(f) { colExtraAdd(f, cat); });   // a copy: stays under its own header too
                        pickedSet(cat).clear();
                        scheduleColumnArrangement();
                        buildColumnBox();
                        return;
                    }

                    const renBtn = e.target.closest('.col-vis-rename');
                    if (renBtn) {
                        e.preventDefault();
                        const key = renBtn.dataset.category;
                        const name = prompt('Header name', colLabel(key));
                        if (name === null) return;
                        const clean = name.trim().slice(0, 30);
                        if (!clean) return;
                        if (colIsCustom(key)) {
                            const list = loadGroups();
                            list.forEach(function(g) { if (g.key === key) g.label = clean; });
                            lsSave('groups', list);
                        } else {
                            const labels = lsLoad('labels', {});
                            labels[key] = clean;
                            lsSave('labels', labels);
                        }
                        buildColumnBox();
                        return;
                    }

                    const delBtn = e.target.closest('.col-vis-delgroup');
                    if (delBtn) {
                        e.preventDefault();
                        const key = delBtn.dataset.category;
                        if (!confirm('Delete the header "' + colLabel(key) + '"? Its columns go back to their normal header (they stay as they are in the table).')) return;
                        lsSave('groups', loadGroups().filter(function(g) { return g.key !== key; }));
                        const cats = lsLoad('cats', {});
                        Object.keys(cats).forEach(function(f) { if (cats[f] === key) delete cats[f]; });
                        lsSave('cats', cats);
                        Object.keys(lsLoad('extra', {})).forEach(function(f) { colExtraRemove(f, key); });
                        scheduleColumnArrangement();
                        buildColumnBox();
                    }
                });

                // Ctrl/Cmd+C copies the selected columns, Ctrl/Cmd+V pastes them into the highlighted header.
                document.addEventListener('keydown', function(e) {
                    if (!colMenu.classList.contains('show')) return;
                    if (!(e.ctrlKey || e.metaKey)) return;
                    const t = e.target;
                    if (t && ((t.tagName === 'INPUT' && t.type !== 'checkbox') || t.tagName === 'TEXTAREA' || t.isContentEditable)) return;
                    const k = String(e.key || '').toLowerCase();
                    if (k === 'c') {
                        const fields = [];
                        colMenu.querySelectorAll('.col-vis-item.col-vis-selected').forEach(function(li) {
                            if (fields.indexOf(li.dataset.field) === -1) fields.push(li.dataset.field);
                        });
                        if (!fields.length) return;
                        e.preventDefault();
                        colClipboard = fields;
                        colFlash('Copied ' + fields.length + ' column' + (fields.length === 1 ? '' : 's') + '.');
                    } else if (k === 'v') {
                        if (!colClipboard.length) return;
                        e.preventDefault();
                        const cat = colActiveCat;
                        const group = cat ? colMenu.querySelector('.col-vis-group[data-category="' + CSS.escape(cat) + '"]') : null;
                        if (!group) { colFlash('Click a header first, then paste.'); return; }
                        let added = 0;
                        colClipboard.forEach(function(f) {
                            if (group.querySelector('.col-vis-item[data-field="' + CSS.escape(f) + '"]')) return;
                            colExtraAdd(f, cat);
                            added++;
                        });
                        if (!added) { colFlash('Already in ' + colLabel(cat) + '.'); return; }
                        scheduleColumnArrangement();
                        colFlashMsg = 'Pasted ' + added + ' column' + (added === 1 ? '' : 's') + ' into ' + colLabel(cat) + '.';
                        buildColumnBox();
                    }
                });
            }
            initColumnBox();

            /** When these benchmarks differ from the last ones seen, tell the open eBay tabulator views to re-sync. */
            function announceChange(payload) {
                try {
                    const s = JSON.stringify([payload.source || null, payload.rows || []]);
                    let h = 5381;
                    for (let i = 0; i < s.length; i++) h = ((h * 33) ^ s.charCodeAt(i)) >>> 0;
                    const sig = s.length + ':' + h;
                    const key = 'ebay_benchmarks_sig:' + DATA_URL;
                    if (localStorage.getItem(key) !== sig) {
                        localStorage.setItem(key, sig);
                        localStorage.setItem('ebay_benchmarks_updated', String(Date.now()));
                    }
                } catch (e) { /* storage blocked */ }
            }

            fetch(DATA_URL, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                .then(function(r) { return r.json(); })
                .then(function(payload) { announceChange(payload); return payload; })
                .then(build)
                .catch(function() {
                    if ($source) $source.textContent = 'Could not load benchmarks';
                    $empty.classList.remove('d-none');
                });
        })();
    </script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => ($account ?? 'ebay1') === 'ebay1' ? 'Benchmarks' : $accountLabel.' Benchmarks',
        'sub_title' => 'More benchmarks by category (from the '.(($account ?? 'ebay1') === 'ebay1' ? 'eBay LQS' : $accountLabel.' Listing Quality Report').' upload)',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div class="d-flex align-items-center flex-wrap gap-2 bm-toolbar mb-2">
                    <select id="bm-category" class="form-select form-select-sm" title="Category">
                        <option value="">All categories</option>
                    </select>
                    <select id="bm-section" class="form-select form-select-sm" title="Section">
                        <option value="">All sections</option>
                    </select>
                    <select id="bm-benchmark" class="form-select form-select-sm" title="Benchmark">
                        <option value="">All benchmarks</option>
                        <option value="Yours">Yours</option>
                        <option value="Top 10%">Top 10%</option>
                        <option value="Bottom 10%">Bottom 10%</option>
                    </select>
                    <input type="search" id="bm-search" class="form-control form-control-sm" placeholder="Search...">
                    <div class="form-check form-switch ms-1">
                        <input class="form-check-input" type="checkbox" id="bm-group" checked>
                        <label class="form-check-label small" for="bm-group">Group by category</label>
                    </div>
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Columns">
                            <i class="fas fa-columns"></i>
                        </button>
                        <ul class="dropdown-menu" id="column-dropdown-menu" aria-labelledby="columnVisibilityDropdown">
                            <!-- Populated by JS: Basic / Details / Attributes + your own headers -->
                        </ul>
                    </div>
                    <span class="badge bg-dark fs-6 p-2" id="bm-count">Rows: 0</span>
                    @if(($account ?? 'ebay1') !== 'ebay2')
                    <span class="ms-auto small text-muted" id="bm-source"></span>
                    @endif
                </div>

                <div id="bm-empty" class="alert alert-info d-none mb-2">
                    No benchmarks found. Upload the eBay Listing Quality report in
                    <a href="{{ $excelUrl ?? route('excel.index') }}">{{ ($account ?? 'ebay1') === 'ebay1' ? 'eBay LQS' : $accountLabel.' Listing Quality Report' }}</a> first.
                </div>

                <div id="benchmarks-table"></div>
            </div>
        </div>
    </div>
@endsection
