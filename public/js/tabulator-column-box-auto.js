/*
 * Auto Columns box for Tabulator pages (same box as /amazon-tabulator-view).
 *
 * Finds the page's main Tabulator table, adds a "Columns" button above it and opens the full-width Columns box.
 *  - Unticking a column hides it and saves it at once (channel_tabulator_column_settings, per user and per page).
 *  - Column order / your own headers are saved too (flat tables; tables with nested column groups keep their order).
 *  - Column names are exactly the table's own titles; nested column groups become the box's headers.
 *  - Does nothing when the page already has its own Columns menu, and never throws into the page.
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
    var ATTACHED = false;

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
    function ownMenuExists() {
        return !!document.querySelector('#columnVisibilityDropdown, #column-dropdown-menu, .col-vis-toolbar, [data-tcb-managed]');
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
    function findToolbarRow(host) {
        // A page can name its own toolbar row: <div data-tcb-toolbar> (first visible one wins).
        var marked = document.querySelectorAll('[data-tcb-toolbar]');
        for (var mi = 0; mi < marked.length; mi++) {
            var m = marked[mi];
            // display:contents rows have no box of their own: judge them by their first child.
            var shown = visible(m) || (getComputedStyle(m).display === 'contents' && visible(m.firstElementChild));
            if (shown && !host.contains(m)) return m;
        }
        var el = host, prev = null;
        for (var level = 0; level < 3 && el && el !== document.body; level++) {
            var p = el.previousElementSibling;
            while (p && !visible(p)) p = p.previousElementSibling;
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

    function attach(el, t) {
        if (ATTACHED || el.__tcbDone) return;
        if (typeof createTabulatorColumnBox !== 'function') return;
        if (ownMenuExists()) { ATTACHED = true; return; }
        el.__tcbDone = true;
        ATTACHED = true;
        ensureFontAwesome();

        var channel = channelKey();
        var info = describeColumns(t);
        // A page can set its own headers: window.TCB_CONFIG = { groups: [{key, label}], classify: function (field, def) -> key }
        var cfg = window.TCB_CONFIG;
        if (cfg && Array.isArray(cfg.groups) && cfg.groups.length && typeof cfg.classify === 'function') {
            info = { groups: cfg.groups, map: {}, fallback: cfg.groups[cfg.groups.length - 1].key, noOrder: false, classify: cfg.classify };
        }

        // Columns that show nothing readable in the header (icons, checkboxes, action buttons) are not listed.
        var readable = {};
        leafColumns(t).forEach(function (c) {
            var d = c.getDefinition();
            if (d.field && (plain(d.title) || plain(d.menuTitle))) readable[d.field] = true;
        });
        var excluded = function (field) { return !readable[field]; };

        var saveTimer = null;
        function saveVisibility() {
            var visibility = {};
            leafColumns(t).forEach(function (c) {
                var f = c.getField();
                if (f && !excluded(f)) visibility[f] = c.isVisible();
            });
            return fetch(VIS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ channel: channel, visibility: visibility })
            }).catch(function (err) { console.error('Failed to save column settings.', err); });
        }
        function queueSave() {
            clearTimeout(saveTimer);
            saveTimer = setTimeout(saveVisibility, 300);
        }

        // The panel lives on <body> so no page container can clip it or put it under the top bar.
        var menu = document.createElement('ul');
        menu.className = 'dropdown-menu';
        menu.id = 'column-dropdown-menu';
        document.body.appendChild(menu);

        var bar = document.createElement('div');
        bar.className = 'tcb-auto-bar';
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-dark';
        btn.id = 'columnVisibilityDropdown';
        btn.title = 'Columns';
        btn.setAttribute('aria-label', 'Columns');
        btn.setAttribute('aria-expanded', 'false');
        btn.innerHTML = '<i class="fas fa-columns" style="color:#000;"></i>';   // icon only; the name shows on hover

        // Put the button on the toolbar row right above the table (filters, badges ...) to save space.
        // If there is no such row, or the button would push the row onto a second line, it gets its own row above the table.
        var host = el;
        for (var i = 0; i < 4 && host.parentNode && host.parentNode !== document.body; i++) {
            var d = getComputedStyle(host.parentNode).display;
            if (d.indexOf('flex') === -1 && d.indexOf('grid') === -1) break;
            host = host.parentNode;
        }
        var row = findToolbarRow(host);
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
            row.appendChild(btn);
            // On a line of its own below the last item = no room on the row: use its own row instead.
            var wrapped = lastVisible && btn.getBoundingClientRect().top >= lastVisible.getBoundingClientRect().bottom - 1;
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
            host.parentNode.insertBefore(bar, host);
        }

        function setOpen(open) {
            menu.classList.toggle('show', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        var box = createTabulatorColumnBox({
            getTable: function () { return t; },
            menuId: 'column-dropdown-menu',
            toggleId: 'columnVisibilityDropdown',
            channel: channel,
            orderUrl: ORDER_URL,
            storageKey: channel,
            baseGroups: info.groups,
            classify: function (field, def) { return info.classify ? info.classify(field, def) : (info.map[field] || info.fallback); },
            isExcluded: excluded,
            noOrder: info.noOrder,
            onVisibilityChange: queueSave,
            saveVisibilityNow: function () { clearTimeout(saveTimer); saveVisibility(); },
            closeBox: function () { setOpen(false); }
        });

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            if (menu.classList.contains('show')) { setOpen(false); return; }
            try { box.build(); } catch (err) { console.error(err); }   // always in step with the table
            setOpen(true);
        });
        document.addEventListener('mousedown', function (e) {
            if (!menu.classList.contains('show')) return;
            if (menu.contains(e.target) || btn.contains(e.target)) return;
            setOpen(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && menu.classList.contains('show')) setOpen(false);
        });

        // Saved layout from the server: shown / hidden, then order.
        fetch(VIS_URL + '?channel=' + encodeURIComponent(channel), {
            credentials: 'same-origin', headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (saved) {
            if (!saved || typeof saved !== 'object' || Array.isArray(saved)) return;
            leafColumns(t).forEach(function (c) {
                var f = c.getField();
                if (!f || excluded(f) || !Object.prototype.hasOwnProperty.call(saved, f)) return;
                if (saved[f]) c.show(); else c.hide();
            });
        }).catch(function () { /* nothing saved yet */ })
            .then(function () { return box.loadOrder(); })
            .then(function () { box.build(); })
            .catch(function (err) { console.error(err); });
    }

    function usableColumns(t) {
        try {
            return leafColumns(t).filter(function (c) { return !!c.getField(); }).length;
        } catch (e) { return 0; }
    }

    /** The main table: the visible, non-modal Tabulator with the most columns. */
    function scan() {
        if (ATTACHED) return true;
        if (ownMenuExists()) { ATTACHED = true; return true; }
        var best = null;
        var els = document.querySelectorAll('.tabulator');
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (el.__tcbDone || el.__tcbWait || el.closest('.modal') || el.offsetParent === null) continue;
            var t = findTable(el);
            if (!t) continue;
            var n = usableColumns(t);
            if (n < 2) continue;
            if (!best || n > best.n) best = { el: el, t: t, n: n };
        }
        if (!best) return false;
        var go = function () { try { attach(best.el, best.t); } catch (err) { console.error(err); } };
        if (best.t.initialized === false && typeof best.t.on === 'function') {
            best.el.__tcbWait = true;   // do not queue it twice
            best.t.on('tableBuilt', go);
        } else {
            go();
        }
        return true;
    }

    function start() {
        var tries = 0;
        var timer = setInterval(function () {
            tries++;
            var done = false;
            try { done = scan(); } catch (err) { done = false; }
            if (done || tries > 120) clearInterval(timer);   // up to ~2 minutes (tables in tabs / loaded late)
        }, 1000);
        try { scan(); } catch (err) { /* ignore */ }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
