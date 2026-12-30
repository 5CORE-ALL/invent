/*
 * Auto Columns box for every page with a table (same box as /amazon-tabulator-view).
 *
 *  - Tabulator tables get a "Columns" button above them that opens the full-width Columns box.
 *  - Unticking a column hides it and saves it at once (channel_tabulator_column_settings, per user and per page).
 *  - Column order / your own headers are saved too (flat tables; tables with nested column groups keep their order).
 *  - Column names are exactly the table's own titles; nested column groups become the box's headers.
 *  - Plain HTML and DataTables tables get the same box (shown / hidden and headers; their column order stays fixed).
 *  - An older column menu on a page is replaced by this box. Its headers, labels and buttons are kept, and every
 *    tick is passed on to the older menu, so the page saves the choice where it always did.
 *  - Pages that already have this dynamic box are left alone. Never throws into the page.
 *
 * Opt out: data-tcb-off on a table or its container. data-tcb-managed on the page keeps the page's own box.
 * data-tcb-menu="<menu id>" on a button names an older menu that is not found by itself.
 * data-tcb-order="<channel>" on an older menu saves the column order under that channel.
 *
 * Needs: public/js/tabulator-column-box.js (createTabulatorColumnBox) loaded first, and window.TCB_USER.
 */
(function () {
    'use strict';
    if (window.__tcbAuto) return;
    window.__tcbAuto = true;

    var VIS_URL = '/tabulator-column-visibility';
    var ORDER_URL = '/tabulator-column-order';
    var USER = String(window.TCB_USER || 'guest');
    var ESTABLISHED = !!window.TCB_ESTABLISHED;   // pages that had this box before it went site-wide keep their behaviour

    function plain(v) {
        return String(v == null ? '' : v).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    }
    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }
    function hash(str) {
        var h = 5381;
        for (var i = 0; i < str.length; i++) h = ((h * 33) ^ str.charCodeAt(i)) >>> 0;
        return h.toString(36);
    }
    /** One saved layout per page: the URL path (numbers in the path become "n"), plus the user. */
    function channelKey() {
        var p = location.pathname.replace(/\/\d+(?=\/|$)/g, '/n').replace(/[^a-zA-Z0-9]+/g, '_').replace(/^_+|_+$/g, '') || 'home';
        if (p.length > 80) p = p.slice(0, 64) + '_' + hash(p);
        return 'pg_' + p + '_u' + USER.replace(/[^a-zA-Z0-9]/g, '');
    }

    function subColumns(c) {
        try { return c.getSubColumns ? c.getSubColumns() : []; } catch (e) { return []; }
    }
    function leafColumns(t) {
        var out = [];
        var walk = function (c) {
            var subs = subColumns(c);
            if (subs && subs.length) subs.forEach(walk); else out.push(c);
        };
        t.getColumns().forEach(walk);
        return out;
    }
    function findTable(el) {
        try {
            if (window.Tabulator && typeof Tabulator.findTable === 'function') {
                var r = Tabulator.findTable(el);
                if (r && r[0]) return r[0];
            }
        } catch (e) { /* fall through */ }
        return el.tabulator || null;
    }
    function ensureFontAwesome() {
        if (document.querySelector('link[href*="font-awesome"], link[href*="fontawesome"], link[href*="/fa-"]')) return;
        var l = document.createElement('link');
        l.rel = 'stylesheet';
        l.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css';
        document.head.appendChild(l);
    }

    function visible(x) {
        return x && x.nodeType === 1 && !/^(SCRIPT|STYLE|LINK|TEMPLATE)$/.test(x.tagName) && x.offsetParent !== null;
    }
    /** The flex row of filters / badges / buttons directly above the table, or null. */
    function findToolbarRow(host, ignoreMarked) {
        // A page can name its own toolbar row: <div data-tcb-toolbar> (first visible one wins).
        var marked = ignoreMarked ? [] : document.querySelectorAll('[data-tcb-toolbar]');
        for (var mi = 0; mi < marked.length; mi++) {
            var m = marked[mi];
            // display:contents rows have no box of their own: judge them by their first child.
            var shown = visible(m) || (getComputedStyle(m).display === 'contents' && visible(m.firstElementChild));
            if (shown && !host.contains(m)) return m;
        }
        var el = host, prev = null;
        for (var level = 0; level < 3 && el && el !== document.body; level++) {
            var p = el.previousElementSibling;
            while (p && (!visible(p) || p.classList.contains('plain-top-scroll'))) p = p.previousElementSibling;
            if (p) { prev = p; break; }
            el = el.parentNode;
        }
        if (!prev || prev.offsetHeight > 140 || prev.querySelector('.tabulator')) return null;
        var queue = [prev], seen = 0;
        while (queue.length && seen++ < 40) {
            var n = queue.shift();
            var cs = getComputedStyle(n);
            var kids = Array.prototype.filter.call(n.children, visible);
            var isRow = cs.display.indexOf('flex') !== -1 && cs.flexDirection.indexOf('column') === -1;
            var hasCols = kids.some(function (k) { return /(^|\s)col(-|\s|$)/.test(k.className || ''); });
            if (isRow && !hasCols && kids.length >= 2 && n.querySelector('button, input, select, a.btn')) return n;
            kids.forEach(function (k) { queue.push(k); });
        }
        return null;
    }

    /** Headers for the box: the table's own column groups when it has them, otherwise one header. */
    function describeColumns(t) {
        var top = t.getColumns(true);      // structured: column groups keep their sub-columns
        var nested = top.some(function (c) { return subColumns(c).length > 0; });
        if (!nested) {
            return { groups: [{ key: 'all', label: 'Basic' }], map: {}, fallback: 'all', noOrder: false };
        }
        var groups = [];
        var map = {};
        var hasGeneral = false;
        top.forEach(function (c, i) {
            var subs = subColumns(c);
            if (subs.length) {
                var key = 'g' + i;
                groups.push({ key: key, label: (plain(c.getDefinition().title) || ('Group ' + (i + 1))).slice(0, 30) });
                var walk = function (x) {
                    var s = subColumns(x);
                    if (s.length) s.forEach(walk);
                    else if (x.getField()) map[x.getField()] = key;
                };
                subs.forEach(walk);
            } else if (c.getField()) {
                map[c.getField()] = 'general';
                hasGeneral = true;
            }
        });
        if (hasGeneral) groups.unshift({ key: 'general', label: 'General' });
        return { groups: groups, map: map, fallback: groups[0].key, noOrder: true };
    }


    // ------------------------------------------------------------------ shared helpers
    var MODAL = '.modal,.offcanvas,[role="dialog"],.swal2-container';
    var SKIP_PLAIN = '.tabulator,[data-tcb-off],[data-tcb-managed],.leftside-menu,.navbar-custom,.footer,.datepicker,.daterangepicker,' +
        '.ui-datepicker,.bootstrap-datetimepicker-widget,.tempus-dominus-widget,.flatpickr-calendar,.fc,.tox,.ql-editor,' +
        '.note-editable,.ck-content,.mce-content-body,[contenteditable="true"],.apexcharts-canvas,.handsontable,.ht_clone_top,' +
        '.jexcel,.jss_container,.popover,.tooltip,.dropdown-menu,.dataTables_scrollHead,.dt-scroll-head,.dataTables_scrollFoot,.dt-scroll-foot,' + MODAL;
    var STOP = 'body,.wrapper,.content-page,.content,.content>.container-fluid';
    var ICON = '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" style="vertical-align:-2px;color:#000"><rect x="1.5" y="2.5" width="13" height="11" rx="1"/><path d="M6 2.5v11M10 2.5v11"/></svg>';

    function arr(list) { return Array.prototype.slice.call(list || []); }
    function text(el) { return el ? String(el.textContent || '').replace(/\s+/g, ' ').trim() : ''; }
    function cls(el) { return el && typeof el.className === 'string' ? el.className : ''; }
    function shown(el) { return !!el && el.isConnected && el.getClientRects().length > 0; }
    function slug(s) { return String(s).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40) || 'x'; }
    function subKey(suffix) {
        var base = channelKey();
        var s = '_' + String(suffix).replace(/[^a-zA-Z0-9_]/g, '_');
        if (base.length + s.length > 118) s = '_' + hash(s);
        return base + s;
    }
    function safe(fn) { try { return fn(); } catch (err) { console.error('[column-box]', err); } }

    var styled = false;
    function ensureStyles() {
        if (styled) return;
        styled = true;
        var st = document.createElement('style');
        st.id = 'tcb-auto-css';
        var css = (window.TCB_CSS || '') + '#column-dropdown-menu[data-tcb-panel] li.col-vis-full{list-style:none}';
        css += '[data-tcb-legacy]{display:none!important}' +
            '[data-tcb-hide]{display:none!important}' +
            '.tcb-auto-bar.tcb-bar-right{display:flex;justify-content:flex-end;margin:0 0 4px;clear:both;flex:0 0 auto;grid-column:1/-1}' +
            '.tcb-auto-bar.tcb-bar-right>button{padding:0 8px;height:26px;line-height:1;flex:0 0 auto}' +
            '#tcb-menu:not(#_){background:#fff;border:1px solid rgba(0,0,0,.15);color:#212529;box-sizing:border-box;column-count:auto!important;columns:auto!important;float:none}' +
            '#tcb-menu:not(#_).tcb-open{display:block!important;z-index:100000!important;bottom:auto!important;height:auto!important}' +
            '#tcb-menu:not(#_):not(.tcb-open){display:none!important}' +
            '#tcb-menu:not(#_) .col-vis-groups{grid-template-columns:repeat(auto-fill,minmax(190px,1fr))!important}' +
            '#tcb-menu:not(#_) input[type=checkbox]{position:static;opacity:1;appearance:auto;-webkit-appearance:checkbox;float:none}' +
            '#tcb-menu:not(#_) .col-vis-item>label{color:#212529;font-weight:400}' +
            '@media (max-width:768px){#tcb-menu:not(#_) .col-vis-groups{grid-template-columns:repeat(2,minmax(140px,1fr))!important}}' +
            '@media print{.tcb-btn,.tcb-auto-bar.tcb-bar-right{display:none!important}}';
        if (!ESTABLISHED) {
            css += '#tcb-menu .fa-pen::before{content:"\\270E";font-family:Arial,sans-serif;font-style:normal;font-weight:400}' +
                '#tcb-menu .fa-trash-alt::before{content:"\\2715";font-family:Arial,sans-serif;font-style:normal;font-weight:700}';
        }
        st.textContent = css;
        document.head.appendChild(st);
        if (ESTABLISHED) ensureFontAwesome();
    }

    // ------------------------------------------------------------------ the one panel
    var panel = null, current = null, OPEN = 'show';
    function getPanel() {
        if (panel) return panel;
        ensureStyles();
        if (ESTABLISHED && !document.getElementById('column-dropdown-menu')) {
            panel = document.createElement('ul');
            panel.className = 'dropdown-menu';
            panel.id = 'column-dropdown-menu';
        } else {
            // Own names, so page scripts that close every ".dropdown-menu" leave this panel alone.
            panel = document.createElement('div');
            panel.id = 'tcb-menu';
            OPEN = 'tcb-open';
        }
        panel.setAttribute('data-tcb-panel', '');
        document.body.appendChild(panel);
        // Page-wide handlers (delegated column toggles, "click outside" closers, shortcuts) must not see these.
        if (!ESTABLISHED) ['click', 'dblclick', 'change', 'input', 'mousedown', 'mouseup', 'pointerdown', 'pointerup', 'keyup', 'keypress', 'focusin', 'dragstart', 'drop'].forEach(function (type) {
            panel.addEventListener(type, function (e) { e.stopPropagation(); });
        });
        if (!ESTABLISHED) panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' || e.ctrlKey || e.metaKey) return;
            e.stopPropagation();
        });
        document.addEventListener('mousedown', function (e) {
            if (!current) return;
            if (panel.contains(e.target) || current.btn.contains(e.target)) return;
            closePanel();
        }, !ESTABLISHED);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && current) closePanel();
        });
        return panel;
    }
    function closePanel() {
        if (!current) return;
        var c = current;
        current = null;
        panel.classList.remove(OPEN);
        c.btn.setAttribute('aria-expanded', 'false');
        if (c.box) c.box.destroy();
        if (c.onClose) safe(c.onClose);
    }
    /** Each opening gets a fresh inner element, so listeners of an earlier box never pile up. */
    function openPanel(entry) {
        getPanel();
        closePanel();
        current = entry;
        var inner = document.createElement(panel.tagName === 'UL' ? 'li' : 'div');
        inner.setAttribute('style', 'list-style:none!important;margin:0!important;padding:0!important;display:block!important;border:0!important;background:none!important');
        panel.innerHTML = '';
        panel.appendChild(inner);
        entry.opts.menu = inner;
        entry.opts.closeBox = closePanel;
        entry.opts.isShown = function () { return current === entry; };
        entry.box = createTabulatorColumnBox(entry.opts);
        entry.box.build();
        panel.classList.add(OPEN);
        fitZoom();
        entry.btn.setAttribute('aria-expanded', 'true');
    }
    /** Pages that zoom <body> would otherwise get a panel narrower than the window. */
    function fitZoom() {
        var props = ['width', 'min-width', 'max-width', 'max-height'];
        props.forEach(function (p) { panel.style.removeProperty(p); });
        var z = panel.currentCSSZoom || parseFloat(getComputedStyle(document.body).zoom) || 1;
        if (Math.abs(z - 1) < 0.01) return;
        var w = (document.documentElement.clientWidth / z) + 'px';
        props.slice(0, 3).forEach(function (p) { panel.style.setProperty(p, w, 'important'); });
        panel.style.setProperty('max-height', (window.innerHeight * 0.85 / z) + 'px', 'important');
    }
    function togglePanel(entry) {
        if (current === entry) closePanel(); else openPanel(entry);
    }

    // ------------------------------------------------------------------ button placement
    function makeButton(primary) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-dark tcb-btn';
        if (primary && !document.getElementById('columnVisibilityDropdown')) btn.id = 'columnVisibilityDropdown';
        btn.title = 'Columns';
        btn.setAttribute('aria-label', 'Columns');
        btn.setAttribute('aria-expanded', 'false');
        btn.innerHTML = ESTABLISHED ? '<i class="fas fa-columns" style="color:#000;"></i>' : ICON;   // icon only; the name shows on hover
        return btn;
    }
    function placeButton(el, btn, primary) {
        var bar = document.createElement('div');
        bar.className = 'tcb-auto-bar' + (ESTABLISHED && primary ? '' : ' tcb-bar-right');
        // Put the button on the toolbar row right above the table (filters, badges ...) to save space.
        // If there is no such row, or the button would push the row onto a second line, it gets its own row above the table.
        var host = el;
        for (var i = 0; i < 4 && host.parentNode && host.parentNode !== document.body; i++) {
            var d = getComputedStyle(host.parentNode).display;
            if (d.indexOf('flex') === -1 && d.indexOf('grid') === -1) break;
            if (!ESTABLISHED && d.indexOf('flex') !== -1 && getComputedStyle(host.parentNode).flexDirection === 'column') break;
            if (!ESTABLISHED && host.parentNode.matches(STOP)) break;
            host = host.parentNode;
        }
        var row = findToolbarRow(host, !primary);
        if (row && (row.querySelector('.tcb-btn') || (!row.hasAttribute('data-tcb-toolbar') && row.matches('ul,ol,[role="tablist"]')) || (!ESTABLISHED && row.matches('nav,.nav,.btn-group,.input-group')))) row = null;
        if (row && !ESTABLISHED) {
            var form = row.closest('form');
            if (form && (form.getAttribute('method') || '').toLowerCase() === 'post') row = null;
        }
        var inline = false;
        if (row) {
            // Look like the buttons already on the row (this keeps compact toolbars compact).
            var rowBtns = row.querySelectorAll('button, a.btn');
            var ref = null;
            for (var ri = rowBtns.length - 1; ri >= 0; ri--) {
                var rb = rowBtns[ri];
                // Skip link-style buttons (no border, zero padding): copying them squashes the icon.
                if (rb.classList.contains('btn-link') || !rb.offsetHeight) continue;
                if (parseFloat(getComputedStyle(rb).paddingLeft) < 4) continue;
                ref = rb; break;
            }
            if (ref) {
                var rcs = getComputedStyle(ref);
                btn.style.padding = rcs.padding;
                btn.style.fontSize = rcs.fontSize;
                btn.style.lineHeight = rcs.lineHeight;
                btn.style.height = ref.offsetHeight + 'px';
                btn.style.minWidth = ref.offsetHeight + 'px';
            } else {
                btn.style.padding = '0 .5rem';
                btn.style.height = '30px';
                btn.style.minWidth = '34px';
            }
            // Toolbars the page named itself keep the button right after the last item; others push it to the right edge.
            btn.style.marginLeft = row.hasAttribute('data-tcb-toolbar') ? '0' : 'auto';
            btn.style.whiteSpace = 'nowrap';
            btn.style.flex = '0 0 auto';
            var lastVisible = null;
            for (var k = row.children.length - 1; k >= 0; k--) {
                if (visible(row.children[k])) { lastVisible = row.children[k]; break; }
            }
            var before = row.offsetHeight;
            row.appendChild(btn);
            // On a line of its own below the last item = no room on the row: use its own row instead.
            var wrapped = lastVisible && btn.getBoundingClientRect().top >= lastVisible.getBoundingClientRect().bottom - 1;
            if (!ESTABLISHED) {
                var br = btn.getBoundingClientRect(), rr = row.getBoundingClientRect();
                if (row.offsetHeight > before + 12 || br.right > Math.min(rr.right, window.innerWidth) + 2 || row.scrollWidth > row.clientWidth + 2) wrapped = true;
            }
            // Pushed past the right edge of the window, the button could not be reached.
            if (btn.getBoundingClientRect().right > window.innerWidth + 2) wrapped = true;
            // A row the page named itself (data-tcb-toolbar) always keeps the button, even when it wraps.
            if (wrapped && !row.hasAttribute('data-tcb-toolbar')) {
                row.removeChild(btn);
                btn.removeAttribute('style');
            } else {
                inline = true;
            }
        }
        if (!inline) {
            bar.appendChild(btn);
            var at = host;
            while (at.previousElementSibling && at.previousElementSibling.classList.contains('plain-top-scroll')) at = at.previousElementSibling;
            host.parentNode.insertBefore(bar, at);
        }
        return bar;
    }

    // ------------------------------------------------------------------ saved visibility
    var stores = {};
    function store(channel) {
        if (stores[channel]) return stores[channel];
        var s = stores[channel] = { saved: {}, timer: 0 };
        s.ready = fetch(VIS_URL + '?channel=' + encodeURIComponent(channel), {
            credentials: 'same-origin', headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (saved) {
            if (saved && typeof saved === 'object' && !Array.isArray(saved)) {
                Object.keys(saved).forEach(function (k) { if (!(k in s.saved)) s.saved[k] = saved[k]; });
            }
        }).catch(function () { /* nothing saved yet */ });
        s.saveNow = function () {
            clearTimeout(s.timer);
            s.timer = 0;
            if (!Object.keys(s.saved).length) return;
            return fetch(VIS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ channel: channel, visibility: s.saved })
            }).catch(function (err) { console.error('Failed to save column settings.', err); });
        };
        s.queue = function () { clearTimeout(s.timer); s.timer = setTimeout(s.saveNow, 300); };
        return s;
    }
    window.addEventListener('pagehide', function () {
        Object.keys(stores).forEach(function (k) { if (stores[k].timer) stores[k].saveNow(); });
    });

    /** A stand-in column that reports what the user switched. */
    function wrapCol(col, field, title, onSet) {
        return {
            real: col,
            getField: function () { return field; },
            getDefinition: function () {
                var d = col.getDefinition() || {};
                return { field: field, title: title || d.title, menuTitle: d.menuTitle, frozen: d.frozen };
            },
            getSubColumns: function () { return []; },
            isVisible: function () { return col.isVisible(); },
            show: function () { if (!col.isVisible()) { col.show(); onSet(field, true); } },
            hide: function () { if (col.isVisible()) { col.hide(); onSet(field, false); } }
        };
    }
    function apiFor(list, mover) {
        var byField = {};
        list.forEach(function (c) { byField[c.getField()] = c; });
        return {
            getColumns: function () { return mover ? mover.sorted(list) : list; },
            getColumn: function (f) { return byField[f] || false; },
            moveColumn: function (a, b, after) { if (mover) mover.move(a, b, after); },
            blockRedraw: function () { if (mover && mover.block) mover.block(); },
            restoreRedraw: function () { if (mover && mover.restore) mover.restore(); }
        };
    }
    function tabMover(t) {
        return {
            sorted: function (list) {
                var rank = {};
                leafColumns(t).forEach(function (c, i) { var f = c.getField(); if (f && !(f in rank)) rank[f] = i; });
                return list.slice().sort(function (a, b) {
                    var x = a.getField() in rank ? rank[a.getField()] : 1e6, y = b.getField() in rank ? rank[b.getField()] : 1e6;
                    return x - y;
                });
            },
            move: function (a, b, after) { if (t.getColumn(a) && t.getColumn(b)) t.moveColumn(a, b, after); },
            block: function () { if (t.blockRedraw) t.blockRedraw(); },
            restore: function () { if (t.restoreRedraw) t.restoreRedraw(); }
        };
    }
    function loadOrderFor(channel, api, info, classify) {
        if (info.noOrder) return Promise.resolve();
        var b = createTabulatorColumnBox({
            menu: document.createElement('div'), getTable: function () { return api; },
            channel: channel, storageKey: channel, orderUrl: ORDER_URL, baseGroups: info.groups, classify: classify
        });
        b.destroy();
        return b.loadOrder();
    }
    function classifier(info) {
        return function (field, def) { return info.classify ? info.classify(field, def) : (info.map[field] || info.fallback); };
    }

    // ------------------------------------------------------------------ Tabulator tables
    var entries = [];       // one per table that got its own button
    var primaryKey = null;

    function colTitle(c) {
        var d = c.getDefinition() || {};
        var t = plain(d.title) || plain(d.menuTitle);
        if (!t && !ESTABLISHED && d.formatter !== 'rowSelection' && d.titleFormatter !== 'rowSelection') {
            try {
                var el = c.getElement && c.getElement();
                var h = el && el.querySelector('.tabulator-col-title');
                t = text(h);
            } catch (e) { /* not drawn */ }
        }
        return t;
    }
    function usableColumns(t) {
        try { return leafColumns(t).filter(function (c) { return !!c.getField(); }).length; } catch (e) { return 0; }
    }
    function signature(t) {
        return leafColumns(t).map(function (c) { return c.getField() || ''; }).sort().join('\u0001');
    }
    function tabTables() {
        var out = [];
        if (!window.Tabulator) return out;
        arr(document.querySelectorAll('.tabulator')).forEach(function (el) {
            if (el.closest(ESTABLISHED ? '.modal' : MODAL) || el.closest('[data-tcb-off]')) return;
            if (el.parentElement && el.parentElement.closest('.tabulator')) return;
            var t = findTable(el);
            if (t) out.push({ el: el, t: t, n: usableColumns(t) });
        });
        return out;
    }
    function describe(t, primary) {
        var info = describeColumns(t);
        // A page can set its own headers: window.TCB_CONFIG = { groups: [{key, label}], classify: function (field, def) -> key }
        var cfg = window.TCB_CONFIG;
        if (primary && cfg && Array.isArray(cfg.groups) && cfg.groups.length && typeof cfg.classify === 'function') {
            info = { groups: cfg.groups, map: {}, fallback: cfg.groups[cfg.groups.length - 1].key, noOrder: false, classify: cfg.classify };
        }
        return info;
    }

    /** Build the options for one Tabulator table and apply its saved layout. */
    function tabSetup(entry) {
        var t = entry.t;
        var info = describe(t, entry.primary);
        var s = store(entry.channel);
        var full = ESTABLISHED && entry.primary;
        var list = [], seen = {};
        var record = function (f, on) { s.saved[f] = on; };
        // Columns that show nothing readable in the header (icons, checkboxes, action buttons) are not listed.
        leafColumns(t).forEach(function (c) {
            var f = c.getField();
            if (!f || seen[f]) return;
            var title = colTitle(c);
            if (!title) return;
            seen[f] = true;
            list.push(wrapCol(c, f, full ? null : title, record));
        });
        entry.sig = signature(t);
        entry.count = list.length;
        var api = apiFor(list, tabMover(t));
        var snapshot = function () {
            if (full) list.forEach(function (c) { s.saved[c.getField()] = c.isVisible(); });
        };
        entry.opts = {
            getTable: function () { return api; },
            channel: entry.channel, orderUrl: ORDER_URL, storageKey: entry.channel,
            baseGroups: info.groups, classify: classifier(info), noOrder: info.noOrder,
            setMany: function (fields, on) {
                var blocked = typeof t.blockRedraw === 'function';
                if (blocked) t.blockRedraw();
                try { fields.forEach(function (f) { var c = api.getColumn(f); if (c) { if (on) c.show(); else c.hide(); } }); }
                finally { if (blocked) t.restoreRedraw(); }
            },
            onVisibilityChange: function () { snapshot(); s.queue(); },
            saveVisibilityNow: function () { snapshot(); s.saveNow(); }
        };
        return s.ready.then(function () {
            if (entry.t !== t || entry.dead) return;
            var todo = list.filter(function (c) {
                var f = c.getField();
                return Object.prototype.hasOwnProperty.call(s.saved, f) && !!s.saved[f] !== !!c.isVisible();
            });
            if (todo.length) {
                var blocked = typeof t.blockRedraw === 'function' && todo.length > 1;
                if (blocked) t.blockRedraw();
                try { todo.forEach(function (c) { if (s.saved[c.getField()]) c.real.show(); else c.real.hide(); }); }
                finally { if (blocked) t.restoreRedraw(); }
            }
            return loadOrderFor(entry.channel, api, info, classifier(info));
        }).catch(function (err) { console.error(err); });
    }

    function dropEntry(e) {
        e.dead = true;
        if (current === e) closePanel();
        if (e.btn) e.btn.remove();
        if (e.bar) e.bar.remove();
        if (e.observer) e.observer.disconnect();
        entries.splice(entries.indexOf(e), 1);
    }
    function bindButton(e, host) {
        ensureStyles();
        e.btn = makeButton(e.primary);
        e.bar = placeButton(host, e.btn, e.primary);
        e.btn.addEventListener('click', function (ev) {
            ev.preventDefault();
            safe(function () {
                if (e.refresh) e.refresh();
                togglePanel(e);
            });
        });
        entries.push(e);
    }
    function attachTab(found, key) {
        var primary = primaryKey === null || primaryKey === key;
        if (primary) primaryKey = key;
        var e = { key: key, el: found.el, t: found.t, primary: primary, channel: primary ? channelKey() : subKey(slug(key)) };
        e.refresh = function () {
            var t = findTable(e.el);
            if (t && (t !== e.t || signature(t) !== e.sig)) { e.t = t; tabSetup(e); }
        };
        tabSetup(e);
        if (!e.count && !(ESTABLISHED && primary)) return;
        bindButton(e, e.el);
    }
    function tabKey(el, i) { return el.id || ('table' + i); }

    function scanTabs() {
        var all = tabTables();
        entries.slice().forEach(function (e) {
            if (!e.t) return;
            var f = null;
            all.forEach(function (x, i) { if (x.el === e.el) f = x; });
            if (!f || !e.btn.isConnected) {
                // Rebuilt in place under the same id: keep the button where it is.
                var again = e.btn.isConnected ? all.filter(function (x, i) { return tabKey(x.el, i) === e.key; })[0] : null;
                if (again && again.n >= 2 && again.t.initialized !== false) { e.el = again.el; f = again; }
                else { dropEntry(e); return; }
            }
            if (f.n >= 2 && f.t.initialized !== false && current !== e) e.refresh();
        });
        var fresh = [];
        all.forEach(function (x, i) {
            x.key = tabKey(x.el, i);
            if (x.n < 2 || x.t.initialized === false || x.el.offsetParent === null) return;
            if (entries.some(function (e) { return e.el === x.el; })) return;
            fresh.push(x);
        });
        fresh.sort(function (a, b) { return b.n - a.n; });
        fresh.forEach(function (x) {
            if (entries.length >= 8) return;
            // Pages that name their own toolbar keep a single button there.
            if (entries.length && document.querySelector('[data-tcb-toolbar]')) return;
            safe(function () { attachTab(x, x.key); });
        });
        return all.length;
    }

    // ------------------------------------------------------------------ plain HTML tables
    function dtApi(table) {
        try {
            var $ = window.jQuery;
            if ($ && $.fn && $.fn.dataTable && $.fn.dataTable.isDataTable(table)) return $(table).DataTable();
        } catch (e) { /* no DataTables */ }
        return null;
    }
    function cellText(cell) {
        var c = cell.cloneNode(true);
        arr(c.querySelectorAll('select,option,input,textarea,script,style,.dropdown-menu,datalist,.badge,[id*="count" i],[class*="count" i],[class*="icons" i]')).forEach(function (n) { n.remove(); });
        arr(c.querySelectorAll('span,small,div,b,strong')).forEach(function (n) {
            if (/^[\s(\[]*[\d,.]+[\s)\]]*$/.test(n.textContent) && text(c).length > text(n).length + 1) n.remove();
        });
        arr(c.querySelectorAll('br,div,p')).forEach(function (n) { n.after(' '); });
        var t = text(c).replace(/[↑↓▲▼⇅↕▴▾]/g, '').replace(/\s*\(\s*[\d,.\s\/%]*\)\s*$/, '').trim();
        return t.slice(0, 80);
    }
    function spanOf(cell) { return cell.__tcbSpan || cell.colSpan || 1; }
    /** Walk a row group and report each cell with its first column and width. */
    function walkRows(rows, fn) {
        var carry = [];
        for (var r = 0; r < rows.length; r++) {
            var col = 0, cells = rows[r].cells;
            for (var i = 0; i < cells.length; i++) {
                while (carry[col] > 0) col++;
                var cell = cells[i], w = spanOf(cell), h = cell.rowSpan || 1;
                fn(cell, col, w, r);
                if (h > 1) for (var k = 0; k < w; k++) carry[col + k] = h;
                col += w;
            }
            for (var j = 0; j < carry.length; j++) if (carry[j] > 0) carry[j]--;
        }
    }
    function headRows(table) {
        if (table.tHead && table.tHead.rows.length) return arr(table.tHead.rows);
        var first = table.rows[0];
        if (first && first.cells.length && arr(first.cells).every(function (c) { return c.tagName === 'TH'; })) return [first];
        return [];
    }
    function readHead(table) {
        var rows = headRows(table);
        // A row of search boxes under the titles is not part of the naming.
        while (rows.length > 1 && !arr(rows[rows.length - 1].cells).some(function (c) { return !!cellText(c); })) rows.pop();
        if (!rows.length || rows.length > 4) return null;
        var cols = [], total = 0;
        walkRows(rows, function (cell, col, w, r) {
            total = Math.max(total, col + w);
            var bottom = r + (cell.rowSpan || 1) >= rows.length;
            for (var k = 0; k < w; k++) {
                var c = cols[col + k] || (cols[col + k] = { idx: col + k, title: '', group: '', cell: null });
                var t = cellText(cell);
                if (bottom && w === 1) { c.title = t; c.cell = cell; }
                else if (!bottom && t && !c.group) c.group = t;
                else if (bottom && !c.title && t) c.title = t;
            }
        });
        if (total > 300) return null;
        return cols;
    }
    function plainHost(table) {
        var dt = table.closest('.dataTables_wrapper,.dt-container');
        var host = dt || table;
        for (var n = host, i = 0; n && i < 4; n = n.parentElement, i++) {
            if (n.matches(STOP)) break;
            var ox = getComputedStyle(n).overflowX;
            if (ox === 'auto' || ox === 'scroll' || n.classList.contains('table-responsive')) {
                if (n === host || table.getBoundingClientRect().top - n.getBoundingClientRect().top + n.scrollTop < 160) host = n;
                break;
            }
        }
        return host;
    }
    function plainCandidates() {
        var root = document.querySelector('.content-page .content') || document.body;
        return arr(root.getElementsByTagName('table')).filter(function (t) {
            return !t.parentElement.closest('table') && !t.closest(SKIP_PLAIN);
        });
    }
    function nameCols(cols) {
        var used = {};
        cols.forEach(function (c) {
            if (!c.title) return;
            var base = ((c.group ? c.group + ' / ' : '') + c.title).replace(/\s+/g, ' ').trim();
            var f = base.slice(0, 150), n = 1;
            while (used[f]) f = base.slice(0, 150) + ' #' + (++n);
            used[f] = true;
            c.field = f;
        });
        return cols;
    }

    function plainModel(table) {
        var dt = dtApi(table);
        var cols;
        if (dt) {
            cols = [];
            dt.columns().every(function (i) {
                var node = this.header();
                cols.push({ idx: i, title: node ? cellText(node) : '', group: '', cell: node, off: !this.visible() });
            });
            // Columns the page itself keeps hidden stay out of the box.
            cols = cols.filter(function (c) { return !c.off; });
        } else {
            cols = readHead(table);
            if (!cols) return null;
            cols.forEach(function (c) {
                if (c.cell && getComputedStyle(c.cell).display === 'none') c.title = '';
            });
        }
        nameCols(cols);
        var named = cols.filter(function (c) { return c.field; });
        if (named.length < 4) return null;
        return { dt: dt, cols: cols, named: named, sig: named.map(function (c) { return c.field; }).join('\u0001') };
    }

    function paintPlain(e) {
        var table = e.el, hidden = e.hidden, any = Object.keys(hidden).length > 0;
        if (!any && !e.painted) return;
        e.painted = any;
        var groups = [table.tHead].concat(arr(table.tBodies), [table.tFoot]);
        groups.forEach(function (g) {
            if (!g) return;
            walkRows(arr(g.rows), function (cell, col, w) {
                var off = 0;
                for (var k = 0; k < w; k++) if (hidden[col + k]) off++;
                if (off === w) {
                    if (!cell.hasAttribute('data-tcb-hide')) cell.setAttribute('data-tcb-hide', '');
                    return;
                }
                if (cell.hasAttribute('data-tcb-hide')) cell.removeAttribute('data-tcb-hide');
                if (off || cell.__tcbSpan) {
                    cell.__tcbSpan = off ? w : 0;
                    if (cell.colSpan !== w - off) cell.colSpan = w - off;
                }
            });
        });
        var cg = table.querySelector(':scope > colgroup');
        if (cg) arr(cg.children).forEach(function (c, i) { c.toggleAttribute('data-tcb-hide', !!hidden[i]); });
    }

    var shared = {};
    function attachPlain(table, m, primary) {
        var id = table.id && !/^(DataTables_Table_|dt-)/.test(table.id) ? table.id : '';
        var channel = subKey('h' + hash(id || m.sig.replace(/[\d]/g, '')));
        var s = store(channel);
        var e = { el: table, primary: primary, channel: channel, hidden: {}, model: m };
        var peers = shared[channel] || (shared[channel] = []);
        function set(c, on) {
            if (m.dt) {
                m.dt.column(c.idx).visible(on, false);
                if (!e.adj) { e.adj = true; Promise.resolve().then(function () { e.adj = false; safe(function () { m.dt.columns.adjust(); }); }); }
            } else {
                if (on) delete e.hidden[c.idx]; else e.hidden[c.idx] = true;
                if (!e.q) { e.q = true; Promise.resolve().then(function () { e.q = false; paintPlain(e); }); }
            }
        }
        function isOn(c) { return m.dt ? m.dt.column(c.idx).visible() : !e.hidden[c.idx]; }
        e.apply = function () {
            m.named.forEach(function (c) {
                if (Object.prototype.hasOwnProperty.call(s.saved, c.field) && !!s.saved[c.field] !== !!isOn(c)) set(c, !!s.saved[c.field]);
            });
        };
        var info = { groups: [], map: {}, fallback: 'all', noOrder: true };
        var gk = {};
        m.named.forEach(function (c) {
            var label = c.group || 'Basic';
            if (!gk[label]) { gk[label] = 'g' + info.groups.length; info.groups.push({ key: gk[label], label: label.slice(0, 30) }); }
            info.map[c.field] = gk[label];
        });
        if (gk.Basic) info.groups.sort(function (a, b) { return (b.key === gk.Basic) - (a.key === gk.Basic); });
        info.fallback = info.groups[0].key;
        var list = m.named.map(function (c) {
            var col = {
                getDefinition: function () { return { field: c.field, title: c.title }; },
                isVisible: function () { return isOn(c); },
                show: function () { set(c, true); },
                hide: function () { set(c, false); }
            };
            return wrapCol(col, c.field, c.title, function (f, on) {
                s.saved[f] = on;
                peers.forEach(function (p) { if (p !== e && !p.dead) p.apply(); });
            });
        });
        var api = apiFor(list);
        e.opts = {
            getTable: function () { return api; },
            channel: channel, storageKey: channel, baseGroups: info.groups, classify: classifier(info), noOrder: true,
            onVisibilityChange: s.queue, saveVisibilityNow: s.saveNow
        };
        e.observer = new MutationObserver(function (recs) {
            var head = false, body = false;
            recs.forEach(function (r) {
                var n = r.target.nodeType === 1 ? r.target : r.target.parentElement;
                if (!n) return;
                if (n === table || n.closest('thead')) head = true;
                else if (n.tagName === 'TBODY' || n.tagName === 'TFOOT' || n.tagName === 'TR') body = true;
            });
            if (head && !m.dt) {
                paintPlain(e);
                clearTimeout(e.ht);
                e.ht = setTimeout(function () {
                    safe(function () {
                        if (e.dead || current === e) return;
                        // Counters in the header change all the time; only a different set of columns needs a new box.
                        var now = readHead(table) || [];
                        var same = now.length === m.cols.length && m.named.every(function (c) {
                            var t = now[c.idx].title.replace(/[\d\s]/g, '');
                            return t === c.title.replace(/[\d\s]/g, '') || (now[c.idx].cell && now[c.idx].cell === c.cell);
                        });
                        if (!same) { e.hidden = {}; paintPlain(e); dropEntry(e); later(50); }
                    });
                }, 300);
            }
            if (body && !m.dt) paintPlain(e);
        });
        e.observer.observe(table, { childList: true, subtree: true });
        peers.push(e);
        bindButton(e, plainHost(table));
        s.ready.then(function () { if (!e.dead) safe(e.apply); });
    }

    function scanPlain() {
        entries.slice().forEach(function (e) {
            if (e.model && (!e.el.isConnected || !e.btn.isConnected || (!e.model.dt && dtApi(e.el)))) {
                if (e.el.isConnected && !e.model.dt) { e.hidden = {}; paintPlain(e); }
                dropEntry(e);
            }
        });
        var cands = plainCandidates();
        // A page made of dozens of small tables is a layout, not a list.
        if (cands.length > 12) cands = cands.slice(0, 12);
        var first = null;
        var ready = [];
        cands.forEach(function (t) {
            if (entries.some(function (e) { return e.el === t; })) return;
            if (!shown(t) || t.offsetWidth < 300) return;
            var mark = t.tHead ? t.tHead.textContent : (t.rows[0] ? t.rows[0].textContent : '');
            if (t.__tcbSkip === mark) return;
            var m = safe(function () { return plainModel(t); });
            if (!m) { t.__tcbSkip = mark; return; }
            ready.push({ t: t, m: m });
            if (!first || m.named.length > first.m.named.length) first = { t: t, m: m };
        });
        var had = entries.length > 0;
        ready.forEach(function (r) {
            if (entries.length >= 8) return;
            safe(function () { attachPlain(r.t, r.m, !had && r.t === first.t); });
        });
    }

    // ------------------------------------------------------------------ older column menus on the page
    var MENU_NAME = /(^|[^a-z])col(umn)?s?([^a-z]|$)|colvis|column|cols|col(menu|drop|vis|list|panel)/i;
    var NOT_MENU = /colou?r|collaps|collect|export|import|filter|mapping|add[-_ ]?col|edit[-_ ]?col|new[-_ ]?col|rule/i;
    var BTN_TEXT = /^((show|hide|toggle|manage|choose|select|customi[sz]e|visible)(\s*(\/|or|and|&)\s*(show|hide))?\s+)?(table\s+)?columns?(\s+(visibility|chooser|picker|settings))?$/i;
    var BTN_TITLE = /^(columns?\b|(show|hide|toggle|manage|choose|select|customi[sz]e)\b.{0,20}\bcolumns?\b)/i;
    var legacy = [];
    var bypass = false;

    function nameOf(el) { return (el.id || '') + ' ' + cls(el); }
    function menuLike(el) { return el && MENU_NAME.test(nameOf(el)) && !NOT_MENU.test(nameOf(el)); }
    function triggerLike(b) {
        var n = nameOf(b);
        if (NOT_MENU.test(n) || /all|reset|default/i.test(n)) return false;
        if (menuLike(b)) return true;
        var t = text(b);
        if (t && t.length < 40 && BTN_TEXT.test(t)) return true;
        var ti = b.getAttribute('title') || b.getAttribute('aria-label') || b.getAttribute('data-bs-original-title') || '';
        return ti.length < 120 && BTN_TITLE.test(ti) && !/^(add|edit)/i.test(ti);
    }
    function isTrigger(el) { return el && el.matches && el.matches('button,a,[role="button"],[data-bs-toggle],[data-toggle]'); }
    function triggerFor(menu) {
        var lb = menu.getAttribute('aria-labelledby');
        var b = lb && document.getElementById(lb);
        if (isTrigger(b)) return b;
        if (menu.id) {
            b = document.querySelector('[aria-controls="' + CSS.escape(menu.id) + '"],[data-tcb-menu="' + CSS.escape(menu.id) + '"]');
            if (b) return b;
        }
        var near = null;
        for (var p = menu.previousElementSibling; p; p = p.previousElementSibling) {
            if (!isTrigger(p)) continue;
            if (triggerLike(p)) return p;
            if (!near) near = p;
        }
        if (near && (menu.classList.contains('dropdown-menu') || near === menu.previousElementSibling)) return near;
        var wrap = menu.parentElement;
        if (wrap && !wrap.matches(STOP) && !wrap.querySelector('table,.tabulator')) {
            var list = arr(wrap.querySelectorAll('button,a.btn,[data-bs-toggle="dropdown"]')).filter(function (x) { return !menu.contains(x); });
            if (list.length === 1) return list[0];
            return list.filter(triggerLike)[0] || null;
        }
        return null;
    }
    function findLegacy() {
        var found = [];
        var add = function (btn, menu) {
            if (!btn || !menu || btn.classList.contains('tcb-btn') || menu.hasAttribute('data-tcb-panel')) return;
            if (btn.closest(MODAL) || btn.closest('.tabulator,table,.leftside-menu,.navbar-custom,[data-tcb-off]')) return;
            if (menu.querySelector('table,.tabulator,textarea,select')) return;
            if (found.some(function (f) { return f.menu === menu || f.btn === btn; })) return;
            found.push({ btn: btn, menu: menu });
        };
        arr(document.querySelectorAll('[data-tcb-menu]')).forEach(function (b) { add(b, document.getElementById(b.getAttribute('data-tcb-menu'))); });
        arr(document.querySelectorAll('.dropdown-menu,[id*="col" i],[class*="column" i]')).forEach(function (m) {
            if (m.matches('button,a,input,select,label,table,th,td,tr,i,span,li,option,svg,form') || m.closest('.tabulator,table,.modal,.leftside-menu,.navbar-custom')) return;
            if (found.some(function (f) { return f.menu.contains(m); })) return;
            var named = menuLike(m) && /menu|drop|panel|list|content|picker|toggle|vis|chooser|cols$/i.test(nameOf(m).trim());
            if (!named && !m.classList.contains('dropdown-menu')) return;
            var b = triggerFor(m);
            if (!b) return;
            if (named || triggerLike(b)) add(b, m);
        });
        return found;
    }

    function cbLabelEl(cb, menu) {
        var l = cb.closest('label');
        if (l) return l;
        if (cb.id) { l = menu.querySelector('label[for="' + CSS.escape(cb.id) + '"]'); if (l) return l; }
        var p = cb.parentElement;
        if (p && p !== menu && p.querySelectorAll('input[type=checkbox]').length === 1) return p;
        return cb.nextElementSibling && cb.nextElementSibling.tagName === 'LABEL' ? cb.nextElementSibling : null;
    }
    function cbLabel(cb, menu) {
        var l = cbLabelEl(cb, menu);
        if (l) return text(l);
        var n = cb.nextSibling;
        return n && n.nodeType === 3 ? n.nodeValue.trim() : '';
    }
    function cbKey(cb) {
        var d = cb.dataset;
        var k = d.field || d.col || d.column || d.colKey || d.columnKey || d.visKey || d.key || d.colId || d.i;
        if (k) return k;
        var v = cb.getAttribute('value');
        if (v && v !== 'on') return v;
        var li = cb.closest('[data-field]');
        if (li) return li.getAttribute('data-field');
        return '';
    }
    function counter(l) {
        return arr(l.children).filter(function (c) { return /^\d+\s*\/\s*\d+$/.test(text(c)); })[0] || null;
    }
    function isHeadCb(cb, menu) {
        var l = cbLabelEl(cb, menu);
        var n = cls(cb) + ' ' + cls(l);
        if (/(group|grp|cat|category|section|head)[-_]?(toggle|check|cb|title|head|header|all)/i.test(n)) return true;
        if (/^(select|deselect|show\s*\/\s*hide every)/i.test(cb.title || '')) return true;
        if (!cbKey(cb) && (/(^|[-_\s])(head|header|heading)($|[-_\s])/i.test(n) || cb.getAttributeNames().some(function (a) { return /^data-(group|grp|cat|category|section)/.test(a); }))) return true;
        // A header row with a "3/8" counter beside its name.
        if (!cb.id && !cbKey(cb) && l && l === cb.parentElement && counter(l)) return true;
        return false;
    }
    var ALL_RE = /^((show|select|check|unhide)\s+)?all(\s+columns)?$/i;
    var HEAD_SEL = '.dropdown-header,h4,h5,h6,[class*="group" i],[class*="header" i],[class*="heading" i],[class*="section" i],[class*="category" i]';

    /** Read the checkboxes, headers and extra buttons of an older menu. */
    function readLegacy(menu) {
        var items = [], groups = [], heads = [], byLabel = {}, used = {};
        var cur = null, allCb = null;
        var group = function (label, head) {
            label = label.slice(0, 30);
            var g = byLabel[label];
            if (!g) { g = byLabel[label] = { key: 'l_' + slug(label) + '_' + groups.length, label: label, head: head || null, fields: [] }; groups.push(g); }
            else if (head && !g.head) g.head = head;
            return g;
        };
        var walker = document.createTreeWalker(menu, NodeFilter.SHOW_ELEMENT);
        var n;
        while ((n = walker.nextNode())) {
            if (n.tagName === 'INPUT' && n.type === 'checkbox') {
                var label = cbLabel(n, menu);
                var key = cbKey(n);
                if (!key && ALL_RE.test(label)) { allCb = n; continue; }
                if (isHeadCb(n, menu)) {
                    var m = /^select\s*\/\s*deselect all in (.+)$/i.exec(n.title || '');
                    var gl = (m ? m[1] : label).trim();
                    var hl = cbLabelEl(n, menu), cnt = hl && counter(hl);
                    if (cnt) gl = gl.slice(0, gl.length - text(cnt).length).trim() || gl;
                    if (gl) { cur = group(gl, n); heads.push(cur); }
                    continue;
                }
                if (n.disabled) continue;
                if (!label && !key) continue;
                var field = key || label;
                if (used[field]) { if (key) continue; field = field + ' #' + items.length; }
                used[field] = true;
                var it = { cb: n, field: field, key: key, label: label || key, group: cur };
                if (cur) cur.fields.push(field);
                items.push(it);
            } else if (n.tagName !== 'INPUT' && n.matches(HEAD_SEL) && !n.querySelector('input,button,a') && !n.closest('button,a')) {
                var ht = text(n);
                if (ht && ht.length <= 40 && !/^(toggle |show|hide |manage |select )?columns?( visibility)?$/i.test(ht) && !/column visibility/i.test(ht)) cur = group(ht);
            }
        }
        var extras = [];
        arr(menu.querySelectorAll('button,a,[role="button"],li.dropdown-item[id]')).forEach(function (b) {
            if (b.querySelector('input') || b.closest('label') || b.matches('[data-bs-dismiss],[data-dismiss],.btn-close,.close')) return;
            if (extras.some(function (x) { return x.el.contains(b); })) return;
            var t = text(b);
            if (!t || t.length > 40 || /^(close|cancel|done|save|apply|maximi[sz]e|×|x)$/i.test(t)) return;
            extras.push({ el: b, label: t });
        });
        if (allCb && !extras.length) extras.push({ el: allCb, label: 'Show all', cb: true });
        return { items: items, groups: groups.filter(function (g) { return g.fields.length; }), extras: extras.slice(0, 5) };
    }

    function fire(cb, on) {
        if (cb.checked === on) return;
        cb.click();
        if (cb.isConnected && cb.checked !== on) {
            cb.checked = on;
            cb.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    function matchTable(items) {
        var best = null, score = 0;
        tabTables().forEach(function (x) {
            var fields = {}, titles = {};
            leafColumns(x.t).forEach(function (c) { if (c.getField()) fields[c.getField()] = c; titles[colTitle(c).toLowerCase()] = c; });
            var byKey = 0, byTitle = 0;
            items.forEach(function (it) {
                if (it.key && fields[it.key]) byKey++;
                if (titles[it.label.toLowerCase()]) byTitle++;
            });
            var sc = Math.max(byKey, byTitle * 0.9) + (shown(x.el) ? 0.5 : 0);
            if (Math.max(byKey, byTitle) >= items.length * 0.5 && sc > score) { score = sc; best = { t: x.t, el: x.el, fields: fields, titles: titles, keyed: byKey >= items.length * 0.8 }; }
        });
        return best;
    }

    function legacyOpenState(L) {
        return L.menu.classList.contains('show') || (!L.menu.hidden && L.menu.style.display && L.menu.style.display !== 'none');
    }
    function bsDropdown(L) {
        try {
            if (window.bootstrap && bootstrap.Dropdown && L.btn.matches('[data-bs-toggle="dropdown"]')) return bootstrap.Dropdown.getInstance(L.btn);
        } catch (e) { /* ignore */ }
        return null;
    }
    function rawClick(el) { bypass = true; try { el.click(); } finally { bypass = false; } }
    function shutLegacy(L) {
        var dd = bsDropdown(L);
        if (dd) { safe(function () { dd.hide(); }); }
        else if (legacyOpenState(L) && !L.menu.classList.contains('modal')) rawClick(L.btn);
    }

    function legacySetup(L) {
        var data = readLegacy(L.menu);
        if (!data.items.length) return false;
        var match = matchTable(data.items);
        var info;
        var map = {};
        if (data.groups.length) {
            var groups = data.groups.map(function (g) { return { key: g.key, label: g.label }; });
            if (data.items.some(function (it) { return !it.group; })) groups.unshift({ key: 'l_general', label: 'General' });
            data.items.forEach(function (it) { map[it.field] = it.group ? it.group.key : 'l_general'; });
            info = { groups: groups, map: map, fallback: groups[0].key };
        } else if (match) {
            info = describeColumns(match.t);
            if (info.noOrder) {
                data.items.forEach(function (it) {
                    var c = match.fields[it.key] || match.titles[it.label.toLowerCase()];
                    if (c && info.map[c.getField()]) map[it.field] = info.map[c.getField()];
                });
                info.map = map;
            }
        } else {
            info = { groups: [{ key: 'all', label: 'Basic' }], map: {}, fallback: 'all' };
        }
        var nested = match ? describeColumns(match.t).noOrder : true;
        info.noOrder = !(match && match.keyed && !nested && data.items.length <= 250);

        var index = {};
        var reindex = function () { index = {}; data.items.forEach(function (it) { index[it.field] = it; }); };
        reindex();
        var live = function (f) {
            var it = index[f];
            if (it && !it.cb.isConnected) { data = readLegacy(L.menu); reindex(); it = index[f]; }
            return it;
        };
        // Some older menus leave their ticks out of date; the table itself is then right.
        var state = function (it) {
            return it.cb.checked;
        };
        if (match && match.keyed) data.items.forEach(function (it) {
            var c = it.key ? match.fields[it.key] : null;
            if (c && !!c.isVisible() !== it.cb.checked) it.cb.checked = !!c.isVisible();
        });
        var list = data.items.map(function (it) {
            var f = it.field;
            var real = match && match.keyed ? match.fields[it.key] : null;
            return {
                getField: function () { return f; },
                getDefinition: function () { return { field: f, title: it.label.replace(/</g, '‹'), frozen: !!(real && real.getDefinition().frozen) }; },
                getSubColumns: function () { return []; },
                isVisible: function () { var x = live(f); return x ? state(x) : false; },
                show: function () { var x = live(f); if (x) { state(x); fire(x.cb, true); } },
                hide: function () { var x = live(f); if (x) { state(x); fire(x.cb, false); } }
            };
        });
        var api = apiFor(list, info.noOrder ? null : tabMover(match.t));
        var orderChannel = L.menu.getAttribute('data-tcb-order') || L.channel;
        var startOrder = api.getColumns().map(function (c) { return c.getField(); }).join('\u0001');
        L.opts = {
            getTable: function () { return api; },
            channel: orderChannel, orderUrl: ORDER_URL, storageKey: L.channel,
            baseGroups: info.groups, classify: classifier(info), noOrder: info.noOrder,
            setMany: function (fields, on) {
                if (data.items[0]) live(data.items[0].field);
                var want = fields.slice().sort().join('\u0001');
                var g = data.groups.filter(function (x) { return x.head && x.head.isConnected && !x.head.disabled && x.fields.slice().sort().join('\u0001') === want; })[0];
                if (g) {
                    g.head.checked = !on;
                    g.head.indeterminate = false;
                    fire(g.head, on);
                }
                var t = match && match.t;
                var blocked = !g && t && typeof t.blockRedraw === 'function' && fields.length > 3;
                if (blocked) t.blockRedraw();
                try { fields.forEach(function (f) { var x = live(f); if (x) { state(x); fire(x.cb, on); } }); }
                finally { if (blocked) safe(function () { t.restoreRedraw(); }); }
            },
            onShown: function (sync) { L.sync(sync); },
            // Only an order the user changed is saved.
            storeOrder: function (order) {
                var sig = order.join('\u0001');
                if (sig === startOrder) return;
                startOrder = sig;
                try { localStorage.setItem('tcb_' + L.channel + '_ordered', '1'); } catch (err) { /* ignore */ }
                fetch(ORDER_URL, { method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ channel: orderChannel, order: order }) }).catch(function () {});
            },
            toolbarExtras: data.extras.map(function (x) {
                return { label: x.label, run: function () {
                    var el = x.el;
                    if (!el.isConnected) {
                        var again = readLegacy(L.menu).extras.filter(function (y) { return y.label === x.label; })[0];
                        el = again && again.el;
                    }
                    if (!el) return;
                    if (x.cb) { el.checked = false; fire(el, true); } else el.click();
                } };
            })
        };
        L.sync = function (sync) {
            data = readLegacy(L.menu); reindex();
            var now = {};
            data.items.forEach(function (it) { now[it.field] = state(it); });
            arr(panel.querySelectorAll('.col-vis-field-toggle')).forEach(function (cb) {
                var f = cb.getAttribute('data-field');
                if (f in now && cb.checked !== now[f]) sync(f, now[f]);
            });
        };
        L.order = { channel: orderChannel, api: api, info: info };
        return true;
    }

    function openLegacy(L) {
        if (legacySetup(L)) {
            openPanel(L);
            var tm = 0;
            var mo = new MutationObserver(function () {
                clearTimeout(tm);
                tm = setTimeout(function () { if (current === L) safe(function () { L.sync(L.box.sync); }); }, 80);
            });
            mo.observe(L.menu, { childList: true, subtree: true, attributes: true, attributeFilter: ['checked'] });
            L.onClose = function () { mo.disconnect(); };
            return;
        }
        // The page's own menu is empty: drive the table directly.
        var tabs = tabTables().filter(function (x) { return x.n >= 2 && shown(x.el); }).sort(function (a, b) { return b.n - a.n; });
        if (tabs.length) {
            if (!L.direct || L.direct.t !== tabs[0].t) {
                L.direct = { t: tabs[0].t, el: tabs[0].el, btn: L.btn, primary: true, channel: channelKey() };
                tabSetup(L.direct);
            }
            openPanel(L.direct);
            return;
        }
        // Nothing to show: give the page its own menu back.
        L.menu.removeAttribute('data-tcb-legacy');
        L.off = true;
        rawClick(L.btn);
    }

    function bindLegacy(f, i) {
        var L = { btn: f.btn, menu: f.menu, channel: i === 0 ? subKey('m') : subKey('m' + i) };
        ensureStyles();
        L.menu.setAttribute('data-tcb-legacy', '');
        L.btn.setAttribute('data-tcb-trigger', '');
        if (L.menu.classList.contains('modal')) {
            L.menu.addEventListener('show.bs.modal', function (e) { if (!L.off) e.preventDefault(); });
        }
        legacy.push(L);
        // Saved column order, once the table is there.
        var tries = 0;
        var restore = function () {
            if (!window.Tabulator) return;
            if (!tabTables().some(function (x) { return x.n >= 2 && x.t.initialized !== false; })) { if (tries++ < 20) setTimeout(restore, 1000); return; }
            setTimeout(function () {
                safe(function () {
                    var known = false;
                    try { known = !!localStorage.getItem('tcb_' + L.channel + '_ordered'); } catch (e) { /* ignore */ }
                    if (!known || current === L || L.menu.hasAttribute('data-tcb-order')) return;
                    if (legacySetup(L) && !L.order.info.noOrder) loadOrderFor(L.order.channel, L.order.api, L.order.info, classifier(L.order.info));
                });
            }, 1200);
        };
        restore();
    }
    function onLegacyClick(e) {
        if (bypass || !legacy.length) return;
        var L = legacy.filter(function (x) { return !x.off && x.btn.contains(e.target); })[0];
        if (!L) return;
        if (current && (current === L || current === L.direct)) {
            e.preventDefault(); e.stopImmediatePropagation();
            closePanel();
            return;
        }
        // Let the page fill its own (now invisible) menu first.
        setTimeout(function () {
            safe(function () {
                shutLegacy(L);
                openLegacy(L);
            });
        }, 30);
    }

    // ------------------------------------------------------------------ start
    /** Pages that already ship this same dynamic box keep theirs. */
    function hasDynamicBox() {
        if (document.querySelector('[data-tcb-managed],#tcm-css')) return true;
        var marker = 'col-vis-' + 'addgroup', call = 'createTabulatorColumnBox' + '(';
        return arr(document.scripts).some(function (s) {
            if (s.src || s.hasAttribute('data-tcb-auto')) return false;
            var src = s.textContent;
            return src.indexOf(marker) !== -1 || src.indexOf(call) !== -1;
        });
    }

    var timer = 0, mode = '';
    function scan() {
        timer = 0;
        safe(function () {
            if (!ESTABLISHED) {
                legacy = legacy.filter(function (L) { return L.btn.isConnected && L.menu.isConnected; });
                if (!legacy.length) findLegacy().forEach(bindLegacy);
                if (legacy.length) {
                    entries.slice().forEach(dropEntry);
                    mode = 'legacy';
                    return;
                }
            }
            if (entries.some(function (e) { return e.model; }) && tabTables().length) {
                entries.slice().forEach(function (e) { if (e.model) { if (!e.model.dt) { e.hidden = {}; paintPlain(e); } dropEntry(e); } });
            }
            var n = scanTabs();
            if (!ESTABLISHED && !n && !entries.some(function (e) { return e.t; })) scanPlain();
            mode = n ? 'tabulator' : 'plain';
        });
    }
    function later(ms) { if (!timer) timer = setTimeout(scan, ms || 400); }

    function start() {
        if (typeof createTabulatorColumnBox !== 'function') return;
        if (!ESTABLISHED && hasDynamicBox()) return;
        if (ESTABLISHED && document.querySelector('#columnVisibilityDropdown, #column-dropdown-menu, .col-vis-toolbar, [data-tcb-managed]')) return;
        window.addEventListener('click', onLegacyClick, true);
        scan();
        var ticks = 0;
        var poll = setInterval(function () {
            ticks++;
            if (mode !== 'legacy' || !legacy.every(function (L) { return L.btn.isConnected; })) scan();
            if (ticks > 120) clearInterval(poll);
        }, 1000);
        // Tabs, accordions and late content.
        document.addEventListener('click', function () { later(500); }, true);
        document.addEventListener('shown.bs.tab', function () { later(100); });
        document.addEventListener('shown.bs.collapse', function () { later(100); });
        new MutationObserver(function (recs) {
            if (timer) return;
            for (var i = 0; i < recs.length; i++) {
                var r = recs[i], t = r.target;
                if (t.nodeType !== 1 || /^(TBODY|TR|TD|TH)$/.test(t.tagName)) continue;
                if (panel && panel.contains(t)) continue;
                if (t.closest('.tabulator-tableholder,.tabulator-col')) continue;
                if (r.addedNodes.length || (entries.length && r.removedNodes.length)) { later(600); return; }
            }
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
