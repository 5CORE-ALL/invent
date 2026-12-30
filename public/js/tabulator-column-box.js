/*
 * Columns box (same as /amazon-tabulator-view), reusable for any Tabulator page.
 *
 *   var box = createTabulatorColumnBox({
 *       getTable, menuId, toggleId, channel, orderUrl, storageKey,
 *       baseGroups: [{ key, label }], classify(field, def) -> key, isExcluded(field),
 *       onVisibilityChange(), saveVisibilityNow(), onLayoutChange(),
 *       showEmptyGroups: false, noOrder: false, closeBox: function() {},
 *       showAll: false, storeOrder(fields)   // keep the column order yourself instead of posting it to orderUrl
 *       menu, toolbarExtras: [{ label, run }], onShown(sync), setMany(fields, show)   // used by the automatic box
 *   });
 *   box.build();  box.loadOrder().then(box.build);
 *
 * Source of truth: public/js/tabulator-column-box.js. Pages either load it with <script src>
 * (partials.tabulator-column-box-auto) or inline it (partials.tabulator-column-box-js).
 */
function createTabulatorColumnBox(opts) {
    const menu = opts.menu || document.getElementById(opts.menuId);
    const BASE = opts.baseGroups || [];
    const BASE_KEYS = BASE.map(function(g) { return g.key; });
    const BASE_LABELS = {};
    BASE.forEach(function(g) { BASE_LABELS[g.key] = g.label; });
    const LS = 'tcb_' + (opts.storageKey || opts.channel) + '_';
    const ORDER_URL = opts.orderUrl || '/tabulator-column-order';
    const T = function() { return opts.getTable(); };
    const noop = function() {};
    const onChange = opts.onVisibilityChange || noop;
    const onLayout = opts.onLayoutChange || noop;

    let activeCat = '';
    let flashMsg = '';
    let dropRef = null;
    let applying = false;
    let orderTimer = null;
    let arrangeTimer = null;
    let clipboard = [];
    let lastSelectedLi = null;
    const picked = {};

    function lsLoad(name, fallback) {
        try {
            const p = JSON.parse(localStorage.getItem(LS + name) || 'null');
            return (p !== null && typeof p === 'object' && Array.isArray(p) === Array.isArray(fallback)) ? p : fallback;
        } catch (e) { return fallback; }
    }
    function lsSave(name, value) {
        try { localStorage.setItem(LS + name, JSON.stringify(value)); } catch (e) { /* storage blocked */ }
    }
    function csrf() {
        const m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    function postJson(url, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify(body)
        }).catch(function(err) { console.error('Error saving columns:', err); });
    }

    function loadGroups() {
        return lsLoad('groups', []).filter(function(g) {
            return g && /^u_[a-z0-9]+$/.test(String(g.key || '')) && String(g.label || '').trim();
        }).map(function(g) { return { key: String(g.key), label: String(g.label).trim().slice(0, 30) }; });
    }
    function allKeys() { return BASE_KEYS.concat(loadGroups().map(function(g) { return g.key; })); }
    function isCustom(key) { return BASE_KEYS.indexOf(key) === -1; }
    function labelOf(key) {
        if (BASE_LABELS[key]) return String(lsLoad('labels', {})[key] || '').trim() || BASE_LABELS[key];
        const g = loadGroups().filter(function(x) { return x.key === key; })[0];
        return g ? g.label : key;
    }
    function plainText(v) {
        return String(v == null ? '' : v).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    }
    /** Column name exactly as the table header shows it (never renamed). menuTitle is only used when the title has no text. */
    function titleOf(def) {
        return plainText(def && def.title) || plainText(def && def.menuTitle) || String(def.field).trim();
    }
    /** Hover text: the longer menuTitle when the column has one. */
    function hoverOf(def) {
        return plainText(def && def.menuTitle) || titleOf(def);
    }
    function classifyField(field, def) {
        const k = opts.classify ? opts.classify(field, def) : '';
        return BASE_KEYS.indexOf(k) !== -1 ? k : BASE_KEYS[BASE_KEYS.length - 1];
    }
    function isFrozenCol(col) { return col.getDefinition().frozen === true; }

    function extraAdd(field, cat) {
        const ex = lsLoad('extra', {});
        const list = Array.isArray(ex[field]) ? ex[field] : [];
        if (list.indexOf(cat) === -1) list.push(cat);
        ex[field] = list;
        lsSave('extra', ex);
    }
    function extraRemove(field, cat) {
        const ex = lsLoad('extra', {});
        if (!Array.isArray(ex[field])) return;
        ex[field] = ex[field].filter(function(c) { return c !== cat; });
        if (!ex[field].length) delete ex[field];
        lsSave('extra', ex);
    }
    function saveListOrder(list) {
        if (!list) return;
        const ord = lsLoad('order', {});
        ord[list.dataset.category] = Array.from(list.children)
            .filter(function(li) { return li.classList.contains('col-vis-item'); })
            .map(function(li) { return li.dataset.field; });
        lsSave('order', ord);
    }
    function applyListOrder(lists) {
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

    function syncHeaderCb(groupEl) {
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
    function syncField(field, checked) {
        menu.querySelectorAll('.col-vis-item input.col-vis-field-toggle').forEach(function(cb) {
            if (cb.getAttribute('data-field') === field) cb.checked = checked;
        });
        menu.querySelectorAll('.col-vis-group').forEach(syncHeaderCb);
    }

    /** Leaf columns only: a nested column group is replaced by its sub columns. */
    function leafCols() {
        const t = T();
        const out = [];
        if (!t) return out;
        const walk = function(c) {
            let subs = [];
            try { subs = c.getSubColumns ? c.getSubColumns() : []; } catch (e) { subs = []; }
            if (subs && subs.length) subs.forEach(walk); else out.push(c);
        };
        t.getColumns().forEach(walk);
        return out;
    }

    function currentOrder() {
        const t = T();
        if (!t) return [];
        return leafCols().map(function(c) { return c.getField(); }).filter(function(f) { return !!f; });
    }
    function frozenFields() {
        const t = T();
        return t ? leafCols().filter(isFrozenCol).map(function(c) { return c.getField(); }) : [];
    }
    function saveOrder() {
        if (!T() || applying || opts.noOrder) return;
        const order = currentOrder();
        if (!order.length) return;
        if (opts.storeOrder) { opts.storeOrder(order); return; }
        postJson(ORDER_URL, { channel: opts.channel, order: order });
    }
    function scheduleOrderSave() {
        if (orderTimer) clearTimeout(orderTimer);
        orderTimer = setTimeout(saveOrder, 350);
    }
    /** Move the (non-frozen) columns into the given order. */
    function moveColumnsToOrder(order) {
        const t = T();
        if (!t || opts.noOrder) return;
        const frozen = frozenFields();
        const list = order.filter(function(f) { return frozen.indexOf(f) === -1; });
        applying = true;
        // Each moveColumn remeasures every cell. Batch the saved order into one redraw.
        const blocked = typeof t.blockRedraw === 'function';
        if (blocked) t.blockRedraw();
        try {
            for (let i = 0; i < list.length; i++) {
                const cols = leafCols().filter(function(c) { return c.getField() && !isFrozenCol(c); });
                const idx = cols.findIndex(function(c) { return c.getField() === list[i]; });
                if (idx === i || idx < 0) continue;
                if (i === 0) t.moveColumn(list[i], cols[0].getField(), false);
                else t.moveColumn(list[i], list[i - 1], true);
            }
        } catch (err) {
            console.error('Error arranging columns:', err);
        } finally {
            if (blocked) {
                try { t.restoreRedraw(); } catch (e) { /* table may have been destroyed */ }
            }
            applying = false;
        }
    }
    function applySavedOrder(order) {
        if (!Array.isArray(order) || !order.length) return;
        const existing = currentOrder();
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
    function applyArrangement() {
        if (!T()) return;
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
        BASE_KEYS.forEach(function(cat) {
            if (!Array.isArray(ord[cat]) || !ord[cat].length) return;
            const own = ord[cat].filter(function(f) { return !(Array.isArray(extras[f]) && extras[f].indexOf(cat) !== -1); });
            if (own.length) groups.push(own);
        });
        if (!groups.length) return;
        const frozen = frozenFields();
        let order = currentOrder().filter(function(f) { return frozen.indexOf(f) === -1; });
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
        onLayout();
    }
    function scheduleArrangement() {
        if (arrangeTimer) clearTimeout(arrangeTimer);
        arrangeTimer = setTimeout(function() {
            arrangeTimer = null;
            applyArrangement();
            scheduleOrderSave();
        }, 250);
    }
    /** Saved column order from the server, then your headers' blocks. */
    function loadOrder() {
        if (opts.noOrder) return Promise.resolve().then(function() { onLayout(); });
        return fetch(ORDER_URL + '?channel=' + encodeURIComponent(opts.channel), {
            credentials: 'same-origin', headers: { 'Accept': 'application/json' }
        }).then(function(r) { return r.json(); })
            .then(function(resp) { if (resp && resp.success) applySavedOrder(resp.order); })
            .catch(function(err) { console.error('Error loading column order:', err); })
            .then(function() { applyArrangement(); onLayout(); });
    }

    // ---- drag a column to re-order it / move it to another header ----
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
            dropRef = { li: li, after: after };
        });
        li.addEventListener('dragend', function() {
            dropRef = null;
            clearDropMarks(menu);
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
                if (!e.target.closest || !e.target.closest('.col-vis-item')) dropRef = null;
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
                const li = menu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"][data-group="' + CSS.escape(from) + '"]')
                    || menu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]');
                if (!li) return;
                const nextCat = group.dataset.category;
                if (!nextCat) return;
                const ref = (dropRef && list.contains(dropRef.li) && dropRef.li !== li) ? dropRef : null;
                const place = function() {
                    if (ref) list.insertBefore(li, ref.after ? ref.li.nextSibling : ref.li);
                    else list.appendChild(li);
                };
                dropRef = null;
                clearDropMarks(menu);
                if (li.dataset.group === nextCat) {          // same header: only the order changes
                    place();
                    saveListOrder(list);
                    scheduleArrangement();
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
                    extraRemove(field, prevCat);
                    extraAdd(field, nextCat);
                } else {
                    const cats = lsLoad('cats', {});
                    cats[field] = nextCat;
                    lsSave('cats', cats);
                }
                syncHeaderCb(fromGroup);
                syncHeaderCb(group);
                saveListOrder(list);
                saveListOrder(fromGroup ? fromGroup.querySelector('.col-vis-group-list') : null);
                scheduleArrangement();
            });
        });
    }

    function build() {
        const t = T();
        if (!menu || !t) return;
        menu.innerHTML = '';
        const cats = lsLoad('cats', {});
        const extras = lsLoad('extra', {});
        // Built-in headers that have no column at all stay out of the box (as before); your own headers always show.
        const used = {};
        leafCols().forEach(function(col) {
            const def = col.getDefinition();
            const field = def.field;
            if (!field || (opts.isExcluded && opts.isExcluded(field))) return;
            used[allKeys().indexOf(cats[field]) !== -1 ? cats[field] : classifyField(field, def)] = true;
            (Array.isArray(extras[field]) ? extras[field] : []).forEach(function(c) { used[c] = true; });
        });
        const visKeys = allKeys().filter(function(k) { return isCustom(k) || used[k] || opts.showEmptyGroups; });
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
            + (opts.showAll ? '<button type="button" class="btn btn-sm btn-outline-secondary col-vis-showall" title="Show every column">Show all</button>' : '')
            + '<button type="button" class="btn btn-sm btn-success col-vis-save ms-auto" title="Arrange the table columns as shown here, save, and close">Save &amp; Close</button>'
            + '</div>'
            + '<div class="col-vis-hint"><span class="col-vis-status"></span>'
            + '<span class="text-muted">⌘/Ctrl + click a column to select (Shift = range) · ⌘/Ctrl+C copy · ⌘/Ctrl+V paste into the highlighted header · drag a column to move or re-order it</span></div>';
        (opts.toolbarExtras || []).forEach(function(x) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-sm btn-outline-secondary col-vis-extra';
            b.textContent = x.label;
            b.addEventListener('click', function(e) {
                e.preventDefault();
                x.run();
                build();
            });
            const bar = toolbarLi.querySelector('.col-vis-toolbar');
            bar.insertBefore(b, bar.querySelector('.col-vis-save'));
        });
        menu.appendChild(toolbarLi);
        if (flashMsg) {
            toolbarLi.querySelector('.col-vis-status').textContent = flashMsg + ' ';
            flashMsg = '';
        }

        visKeys.forEach(function(cat) {
            const group = document.createElement('div');
            group.className = 'col-vis-group' + (isCustom(cat) ? ' col-vis-group-custom' : '');
            group.dataset.category = cat;
            if (cat === activeCat) group.classList.add('col-vis-active');

            const titleEl = document.createElement('label');
            titleEl.className = 'col-vis-group-title';
            const groupCb = document.createElement('input');
            groupCb.type = 'checkbox';
            groupCb.className = 'col-vis-group-toggle';
            groupCb.dataset.group = cat;
            groupCb.title = 'Select / deselect all in ' + labelOf(cat);
            titleEl.appendChild(groupCb);
            titleEl.appendChild(document.createTextNode(labelOf(cat)));
            group.appendChild(titleEl);

            const tools = document.createElement('div');
            tools.className = 'col-vis-group-tools';
            tools.innerHTML = '<input type="search" class="form-control form-control-sm col-vis-group-search" placeholder="Search &amp; add column…" autocomplete="off" data-category="' + cat + '">'
                + '<button type="button" class="btn btn-sm btn-outline-secondary col-vis-rename" data-category="' + cat + '" title="Rename this header"><i class="fas fa-pen"></i></button>'
                + (isCustom(cat)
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

        leafCols().forEach(function(col) {
            const def = col.getDefinition();
            const field = def.field;
            if (!field) return;
            if (opts.isExcluded && opts.isExcluded(field)) return;
            const title = titleOf(def);
            let cat = cats[field];
            if (visKeys.indexOf(cat) === -1) cat = classifyField(field, def);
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
                label.title = hoverOf(def) + ' (drag to another header)';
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

        applyListOrder(lists);
        Object.keys(lsLoad('order', {})).forEach(function(cat) { if (lists[cat]) saveListOrder(lists[cat]); });
        visKeys.forEach(function(cat) { syncHeaderCb(groupEls[cat]); });

        groupsLi.appendChild(groupsWrap);
        menu.appendChild(groupsLi);
    }

    // ---- helpers ----
    function moveToGroup(field, cat) {
        const li = menu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]:not([data-copy="1"])');
        const group = menu.querySelector('.col-vis-group[data-category="' + CSS.escape(cat) + '"]');
        if (!li || !group) return;
        const fromGroup = li.closest('.col-vis-group');
        group.querySelector('.col-vis-group-list').appendChild(li);
        li.dataset.group = cat;
        const cb = li.querySelector('input[type="checkbox"]');
        if (cb) cb.dataset.group = cat;
        const cats = lsLoad('cats', {});
        cats[field] = cat;
        lsSave('cats', cats);
        syncHeaderCb(fromGroup);
        syncHeaderCb(group);
        saveListOrder(group.querySelector('.col-vis-group-list'));
        saveListOrder(fromGroup ? fromGroup.querySelector('.col-vis-group-list') : null);
        scheduleArrangement();
    }
    function addHeader() {
        const input = menu.querySelector('.col-vis-newname');
        const name = input ? input.value.trim().slice(0, 30) : '';
        if (!name) { if (input) input.focus(); return; }
        const list = loadGroups();
        const dup = list.concat(BASE_KEYS.map(function(k) { return { label: labelOf(k) }; }))
            .some(function(g) { return String(g.label).toLowerCase() === name.toLowerCase(); });
        if (dup) { alert('A header named "' + name + '" already exists.'); return; }
        list.push({ key: 'u_' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5), label: name });
        lsSave('groups', list);
        build();
    }
    function pickedSet(cat) { return picked[cat] || (picked[cat] = new Set()); }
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
        const pk = pickedSet(cat);
        const q = searchEl.value.trim().toLowerCase();
        if (!q) { pk.clear(); box.style.display = 'none'; box.innerHTML = ''; return; }
        const hits = [];
        const seen = {};
        menu.querySelectorAll('.col-vis-item').forEach(function(li) {
            if (li.dataset.group === cat) seen[li.dataset.field] = true;
        });
        menu.querySelectorAll('.col-vis-item:not([data-copy="1"])').forEach(function(li) {
            if (seen[li.dataset.field]) return;
            seen[li.dataset.field] = true;
            const text = ((li.querySelector('label') || li).textContent || '').trim();
            if (text.toLowerCase().indexOf(q) !== -1) hits.push({ field: li.dataset.field, text: text, from: labelOf(li.dataset.group) });
        });
        const shown = hits.slice(0, 40);
        Array.from(pk).forEach(function(f) { if (!shown.some(function(h) { return h.field === f; })) pk.delete(f); });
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
            cb.checked = pk.has(h.field);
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
    function setActive(cat) {
        activeCat = cat || '';
        menu.querySelectorAll('.col-vis-group').forEach(function(g) {
            g.classList.toggle('col-vis-active', g.dataset.category === activeCat);
        });
    }
    function flash(msg) {
        const el = menu.querySelector('.col-vis-status');
        if (el) el.textContent = msg + ' ';
    }
    function closeBox() {
        if (opts.closeBox) { opts.closeBox(); return; }
        const tg = document.getElementById(opts.toggleId);
        if (tg && window.bootstrap && bootstrap.Dropdown) bootstrap.Dropdown.getOrCreateInstance(tg).hide();
        else if (tg) tg.click();
    }
    function showHide(field, show) {
        const col = T().getColumn(field);
        if (!col) return false;
        if (show) col.show(); else col.hide();
        return true;
    }

    function init() {
        if (!menu) return;

        // Tick / untick: show or hide the column and save it.
        menu.addEventListener('change', function(e) {
            const t = e.target;
            if (!t.classList || t.type !== 'checkbox' || !T()) return;

            // "Search & add column" pick list: only picks, never switches a column.
            const resBox = t.closest('.col-vis-group-results');
            if (resBox) {
                const pk = pickedSet(t.closest('.col-vis-group').dataset.category);
                if (t.classList.contains('col-vis-result-cb')) {
                    if (t.checked) pk.add(t.dataset.field); else pk.delete(t.dataset.field);
                } else if (t.classList.contains('col-vis-result-cb-all')) {
                    resBox.querySelectorAll('.col-vis-result-cb').forEach(function(c) {
                        c.checked = t.checked;
                        if (t.checked) pk.add(c.dataset.field); else pk.delete(c.dataset.field);
                    });
                }
                syncResultFoot(resBox);
                return;
            }

            if (t.classList.contains('col-vis-group-toggle')) {      // header: all columns of the header
                const checked = t.checked;
                const groupEl = t.closest('.col-vis-group');
                const groupCbs = Array.from(groupEl ? groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]') : []);
                if (opts.setMany) opts.setMany(groupCbs.map(function(cb) { return cb.getAttribute('data-field'); }), checked);
                groupCbs.forEach(function(cb) {
                    const field = cb.getAttribute('data-field');
                    cb.checked = checked;
                    if (!opts.setMany && !showHide(field, checked)) return;
                    syncField(field, checked);
                });
                t.indeterminate = false;
                onChange();
                if (opts.onShown) opts.onShown(syncField);
                return;
            }

            if (!t.classList.contains('col-vis-field-toggle')) return;
            const field = t.getAttribute('data-field');
            if (!showHide(field, t.checked)) return;
            syncField(field, t.checked);
            onChange();
            if (opts.onShown) opts.onShown(syncField);
        });

        menu.addEventListener('input', function(e) {
            const t = e.target;
            if (!t.classList) return;
            if (t.classList.contains('col-vis-search')) {
                const q = t.value.trim().toLowerCase();
                menu.querySelectorAll('.col-vis-item').forEach(function(li) {
                    li.style.display = (!q || ((li.querySelector('label') || li).textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
                });
            } else if (t.classList.contains('col-vis-group-search')) {
                paintGroupResults(t);
            }
        });
        menu.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('col-vis-newname')) {
                e.preventDefault();
                addHeader();
            }
        });
        menu.addEventListener('mousedown', function(e) {
            const g = e.target.closest ? e.target.closest('.col-vis-group') : null;
            if (g) setActive(g.dataset.category);
        });

        menu.addEventListener('click', function(e) {
            // Keep the box open when clicking checkboxes / labels.
            if (e.target.closest('label') || e.target.type === 'checkbox') e.stopPropagation();

            // Ctrl/Cmd + click (Shift = range) selects columns without ticking them.
            const lab = e.target.closest ? e.target.closest('.col-vis-item > label') : null;
            if (lab) {
                const li = lab.closest('.col-vis-item');
                if (e.ctrlKey || e.metaKey || e.shiftKey) {
                    e.preventDefault();
                    if (e.shiftKey && lastSelectedLi && lastSelectedLi.parentNode === li.parentNode) {
                        const items = Array.from(li.parentNode.children);
                        const a = items.indexOf(lastSelectedLi), b = items.indexOf(li);
                        items.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function(x) { x.classList.add('col-vis-selected'); });
                    } else {
                        li.classList.toggle('col-vis-selected');
                        lastSelectedLi = li;
                    }
                    const g = li.closest('.col-vis-group');
                    if (g) setActive(g.dataset.category);
                } else {
                    menu.querySelectorAll('.col-vis-item.col-vis-selected').forEach(function(x) { x.classList.remove('col-vis-selected'); });
                }
            }

            if (e.target.closest('.col-vis-save')) {
                e.preventDefault();
                if (arrangeTimer) { clearTimeout(arrangeTimer); arrangeTimer = null; }
                applyArrangement();
                if (opts.saveVisibilityNow) opts.saveVisibilityNow(); else onChange();
                saveOrder();
                closeBox();
                return;
            }
            if (e.target.closest('.col-vis-addgroup')) { e.preventDefault(); addHeader(); return; }
            if (e.target.closest('.col-vis-showall')) {
                e.preventDefault();
                leafCols().forEach(function(col) { col.show(); });
                onChange();
                build();
                return;
            }

            const xBtn = e.target.closest('.col-vis-item-x');
            if (xBtn) {
                e.preventDefault();
                e.stopPropagation();
                const li = xBtn.closest('.col-vis-item');
                if (!li) return;
                const field = li.dataset.field;
                if (li.dataset.copy === '1') {
                    // A copy under this header: take it out of here (the column and its own header stay).
                    extraRemove(field, li.dataset.group);
                    const grp = li.closest('.col-vis-group');
                    li.remove();
                    syncHeaderCb(grp);
                    saveListOrder(grp ? grp.querySelector('.col-vis-group-list') : null);
                    scheduleArrangement();
                } else if (isCustom(li.dataset.group)) {
                    // Your header: the column goes back to its normal header.
                    const col = T().getColumn(field);
                    moveToGroup(field, classifyField(field, col ? col.getDefinition() : { field: field }));
                    const cats = lsLoad('cats', {});
                    delete cats[field];
                    lsSave('cats', cats);
                } else {
                    // Normal header: hide the column (tick it again to bring it back) and save.
                    if (showHide(field, false)) {
                        syncField(field, false);
                        onChange();
                        if (opts.onShown) opts.onShown(syncField);
                    }
                }
                return;
            }

            const addSel = e.target.closest('.col-vis-add-selected');
            if (addSel) {
                e.preventDefault();
                const group = addSel.closest('.col-vis-group');
                if (!group) return;
                const cat = group.dataset.category;
                Array.from(pickedSet(cat)).forEach(function(f) { extraAdd(f, cat); });   // a copy: stays under its own header too
                pickedSet(cat).clear();
                scheduleArrangement();
                build();
                return;
            }

            const renBtn = e.target.closest('.col-vis-rename');
            if (renBtn) {
                e.preventDefault();
                const key = renBtn.dataset.category;
                const name = prompt('Header name', labelOf(key));
                if (name === null) return;
                const clean = name.trim().slice(0, 30);
                if (!clean) return;
                if (isCustom(key)) {
                    const list = loadGroups();
                    list.forEach(function(g) { if (g.key === key) g.label = clean; });
                    lsSave('groups', list);
                } else {
                    const labels = lsLoad('labels', {});
                    labels[key] = clean;
                    lsSave('labels', labels);
                }
                build();
                return;
            }

            const delBtn = e.target.closest('.col-vis-delgroup');
            if (delBtn) {
                e.preventDefault();
                const key = delBtn.dataset.category;
                if (!confirm('Delete the header "' + labelOf(key) + '"? Its columns go back to their normal header (they stay as they are in the table).')) return;
                lsSave('groups', loadGroups().filter(function(g) { return g.key !== key; }));
                const cats = lsLoad('cats', {});
                Object.keys(cats).forEach(function(f) { if (cats[f] === key) delete cats[f]; });
                lsSave('cats', cats);
                Object.keys(lsLoad('extra', {})).forEach(function(f) { extraRemove(f, key); });
                scheduleArrangement();
                build();
            }
        });

        // Ctrl/Cmd+C copies the selected columns, Ctrl/Cmd+V pastes them into the highlighted header.
        const onKey = function(e) {
            if (opts.isShown ? !opts.isShown() : !menu.classList.contains('show')) return;
            if (!(e.ctrlKey || e.metaKey)) return;
            const t = e.target;
            if (t && ((t.tagName === 'INPUT' && t.type !== 'checkbox') || t.tagName === 'TEXTAREA' || t.isContentEditable)) return;
            const k = String(e.key || '').toLowerCase();
            if (k === 'c') {
                const fields = [];
                menu.querySelectorAll('.col-vis-item.col-vis-selected').forEach(function(li) {
                    if (fields.indexOf(li.dataset.field) === -1) fields.push(li.dataset.field);
                });
                if (!fields.length) return;
                e.preventDefault();
                clipboard = fields;
                flash('Copied ' + fields.length + ' column' + (fields.length === 1 ? '' : 's') + '.');
            } else if (k === 'v') {
                if (!clipboard.length) return;
                e.preventDefault();
                const cat = activeCat;
                const group = cat ? menu.querySelector('.col-vis-group[data-category="' + CSS.escape(cat) + '"]') : null;
                if (!group) { flash('Click a header first, then paste.'); return; }
                let added = 0;
                clipboard.forEach(function(f) {
                    if (group.querySelector('.col-vis-item[data-field="' + CSS.escape(f) + '"]')) return;
                    extraAdd(f, cat);
                    added++;
                });
                if (!added) { flash('Already in ' + labelOf(cat) + '.'); return; }
                scheduleArrangement();
                flashMsg = 'Pasted ' + added + ' column' + (added === 1 ? '' : 's') + ' into ' + labelOf(cat) + '.';
                build();
            }
        };
        document.addEventListener('keydown', onKey);
        unbind = function() { document.removeEventListener('keydown', onKey); };
    }
    let unbind = noop;
    init();

    return {
        build: build,
        destroy: function() { unbind(); },
        sync: syncField,
        applyOrder: applySavedOrder,
        loadOrder: loadOrder,
        isOpen: function() { return !!menu && menu.classList.contains('show'); },
        /** Call from the table's columnMoved event (user drags a header in the table). */
        onTableColumnMoved: function() {
            if (applying) return;
            scheduleOrderSave();
            if (!menu.classList.contains('show')) build();
        }
    };
}
