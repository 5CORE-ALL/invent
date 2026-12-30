/**
 * Moves the left/right scrollbar of every Tabulator table above its header.
 * Loaded on every page by resources/views/partials/tabulator-top-scroll.blade.php.
 * The up/down scrollbar stays on the table body. The bar lives inside the table,
 * so pages that fix the table's height keep their layout.
 * A table that brings its own top scrollbar opts out with data-own-top-scroll.
 * A plain HTML table in the page markup opts in with data-top-scroll on its scrolling container.
 */
(function () {
    'use strict';
    if (window.__tabTopScroll || !window.ResizeObserver || !window.MutationObserver) return;
    window.__tabTopScroll = true;

    var webkit = window.CSS && CSS.supports && CSS.supports('selector(::-webkit-scrollbar)');
    // :not(#_) outranks page rules written with an id.
    var S = '.tabulator.has-top-scroll:not(#_)';
    var B = '.tabulator > .tab-top-scroll:not(#_)';
    var F = S + '.tab-top-scroll-fit';
    var H = S + ' > .tabulator-tableholder';
    var PB = '.plain-top-scroll:not(#_)';
    var PH = '[data-top-scroll].has-top-scroll:not(#_)';
    function each(sel, suffix) { return sel.split(',').map(function (x) { return x + suffix; }).join(','); }
    var BARS = B + ',.amm-table-hscroll,' + PB;
    var HOLDERS = H + ',' + PH;
    var css = [
        B + ',' + PB + '{display:block!important;position:relative;flex:0 0 auto!important;box-sizing:border-box!important;' +
            'width:100%!important;min-width:0!important;max-width:100%!important;height:auto!important;min-height:0!important;max-height:none!important;' +
            'margin:0!important;padding:0!important;border:0!important;contain:inline-size;' +
            'overflow-x:auto!important;overflow-y:hidden!important;scroll-behavior:auto!important;' +
            'background:#f1f5f9!important;scrollbar-width:auto!important;scrollbar-color:auto!important}',
        each(B + ',' + PB, '[hidden]') + '{display:none!important}',
        each(B + ',' + PB, '>div') + '{display:block!important;height:1px!important;min-height:0!important;max-width:none!important;margin:0!important;padding:0!important;border:0!important}',
        // Let the body give up the bar's height so the footer stays inside a table with a set height.
        // display stays overridable so a page can still hide the table itself.
        '.tabulator.tab-top-scroll-fit{display:flex}',
        F + '{flex-direction:column!important;flex-wrap:nowrap!important;align-items:stretch!important;justify-content:flex-start!important;gap:0!important}',
        F + '>*{flex-shrink:0}',
        F + '>.tabulator-tableholder{flex:0 1 auto!important;min-height:0!important}',
        // Pages where the header sticks while the page scrolls: keep the bar stuck above it.
        S + '.tab-top-scroll-sticky>.tab-top-scroll{position:sticky!important;top:var(--tab-top-scroll-top,0px)!important;z-index:var(--tab-top-scroll-z,7)!important}',
        S + '.tab-top-scroll-sticky>.tabulator-header{top:var(--tab-top-scroll-head,13px)!important}',
        HOLDERS + '{scroll-behavior:auto!important}',
        each(BARS, '::-webkit-scrollbar') + '{display:block!important;height:12px!important}',
        each(BARS + ',' + HOLDERS, '::-webkit-scrollbar-track') + '{background:#f1f5f9!important}',
        each(BARS + ',' + HOLDERS, '::-webkit-scrollbar-thumb') + '{background:#94a3b8!important;border:2px solid #f1f5f9!important;border-radius:6px!important;min-width:40px}',
        each(BARS + ',' + HOLDERS, '::-webkit-scrollbar-thumb:hover') + '{background:#64748b!important}',
        webkit
            // Chrome ignores ::-webkit-scrollbar while these two are set.
            ? HOLDERS + '{scrollbar-width:auto!important;scrollbar-color:auto!important}' + each(HOLDERS, '::-webkit-scrollbar') + '{width:12px;height:0!important}'
            : BARS + '{scrollbar-color:#94a3b8 #f1f5f9!important}' + HOLDERS + '{overflow-x:hidden!important}',
        '@media print{' + B + ',' + PB + '{display:none!important}}'
    ].join('\n');
    var style = document.createElement('style');
    style.textContent = css;

    var bound = new WeakSet();

    function findTable(el) {
        try {
            var found = window.Tabulator && Tabulator.findTable ? Tabulator.findTable(el) : null;
            return found && found[0];
        } catch (e) { return null; }
    }

    function bind(el) {
        var holder = el.querySelector(':scope > .tabulator-tableholder');
        if (!holder || bound.has(holder) || el.hasAttribute('data-own-top-scroll')) return;
        var table = findTable(el);
        if (!table || !table.rowManager) return;
        bound.add(holder);

        var header = el.querySelector(':scope > .tabulator-header');
        var bar = document.createElement('div');
        bar.className = 'tab-top-scroll';
        bar.setAttribute('aria-label', 'Scroll table left and right');
        bar.hidden = true;
        var inner = bar.appendChild(document.createElement('div'));
        el.insertBefore(bar, el.firstChild);

        var rm = table.rowManager;
        var lastLeft = 0;
        var echo = new Map();
        var queued = 0;
        var off = false;

        function range() { return holder.scrollWidth - holder.clientWidth; }

        // Skip the scroll event caused by our own write so the two never fight while dragging.
        function move(target, left) {
            var before = target.scrollLeft;
            if (Math.abs(before - left) < 1) return;
            target.scrollLeft = left;
            if (target.scrollLeft !== before) echo.set(target, target.scrollLeft);
        }
        function isEcho(target) {
            if (!echo.has(target)) return false;
            var left = echo.get(target);
            echo.delete(target);
            return Math.abs(target.scrollLeft - left) < 1;
        }
        function size() {
            var width = (bar.clientWidth + Math.max(0, range())) + 'px';
            if (inner.style.width !== width) inner.style.width = width;
        }

        function overflowBelow() {
            var bottom = 0;
            for (var c = el.firstElementChild; c; c = c.nextElementSibling) {
                if (c === bar || !c.offsetHeight) continue;
                var pos = getComputedStyle(c).position;
                if (pos === 'absolute' || pos === 'fixed') continue;
                bottom = Math.max(bottom, c.offsetTop + c.offsetHeight);
            }
            return bottom - el.clientHeight;
        }

        function clear() {
            el.classList.remove('has-top-scroll', 'tab-top-scroll-fit', 'tab-top-scroll-sticky');
        }

        function stick() {
            if (!header) return;
            var root = getComputedStyle(el);
            if (root.overflowY !== 'visible' && root.overflowY !== 'clip') return;
            var hs = getComputedStyle(header);
            if (hs.position !== 'sticky' && hs.position !== '-webkit-sticky') return;
            var top = parseFloat(hs.top) || 0;
            var z = (parseInt(hs.zIndex, 10) || 6) + 1;
            el.style.setProperty('--tab-top-scroll-top', top + 'px');
            el.style.setProperty('--tab-top-scroll-head', (top + bar.offsetHeight) + 'px');
            el.style.setProperty('--tab-top-scroll-z', z);
            el.classList.add('tab-top-scroll-sticky');
        }

        function show() {
            var before = overflowBelow();
            bar.hidden = false;
            el.classList.add('has-top-scroll');
            size();
            // No room for a visible scrollbar (overlay scrollbars on touch screens): keep the native one.
            // Give up for good only where the browser draws its own scrollbar; a styled one can be measured too early.
            if (bar.offsetHeight - bar.clientHeight < 6) {
                var measured = !webkit && bar.clientWidth > 0 && bar.scrollWidth - bar.clientWidth > 1;
                hide();
                off = measured;
                return false;
            }
            var after = overflowBelow();
            if (after > 1 && after > before) el.classList.add('tab-top-scroll-fit');
            stick();
            if (rm.scrollBarCheck) rm.scrollBarCheck();
            return true;
        }
        function hide() {
            bar.hidden = true;
            clear();
            if (rm.scrollBarCheck && !table.destroyed) rm.scrollBarCheck();
        }

        function resize() {
            if (queued) cancelAnimationFrame(queued);
            queued = 0;
            if (off || !holder.isConnected || !holder.clientWidth) return;
            if (bar.parentNode !== el) el.insertBefore(bar, el.firstChild);
            var want = range() > 1;
            if (want && bar.hidden) {
                // The page turned sideways scrolling off for this table.
                var ox = getComputedStyle(holder).overflowX;
                if (ox !== 'auto' && ox !== 'scroll') return;
                if (!show()) return;
            } else if (!want && !bar.hidden) {
                hide();
            } else if (want && !el.classList.contains('tab-top-scroll-fit') && rm.renderer && rm.renderer.verticalFillMode === 'fill' && overflowBelow() > 1) {
                // Tabulator sets the body height after each render, which can be after the bar appeared.
                el.classList.add('tab-top-scroll-fit');
            }
            if (!want) return;
            size();
            lastLeft = holder.scrollLeft;
            move(bar, lastLeft);
        }
        function queue() {
            if (!queued) queued = requestAnimationFrame(resize);
        }

        function stale() {
            return Math.abs(range() - (bar.scrollWidth - bar.clientWidth)) > 1;
        }
        bar.addEventListener('pointerenter', queue);
        bar.addEventListener('scroll', function () {
            if (bar.hidden) return;
            if (stale()) queue();
            if (!isEcho(bar)) move(holder, bar.scrollLeft);
        }, { passive: true });
        holder.addEventListener('scroll', function () {
            if (stale()) queue();
            if (holder.scrollLeft === lastLeft) return;
            lastLeft = holder.scrollLeft;
            if (!isEcho(holder)) move(bar, lastLeft);
        }, { passive: true });
        // Firefox hides the bottom bar with overflow-x: hidden, so pass sideways swipes through.
        if (!webkit) {
            holder.addEventListener('wheel', function (e) {
                var dx = e.shiftKey && !e.deltaX ? e.deltaY : (Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : 0);
                if (!dx || bar.hidden) return;
                holder.scrollLeft += e.deltaMode === 1 ? dx * 30 : dx;
                e.preventDefault();
            }, { passive: false });
        }

        var observer = new ResizeObserver(queue);
        observer.observe(el);
        observer.observe(holder);
        // The body can keep its size while columns change, so watch the header columns as well.
        [holder.querySelector('.tabulator-table'), el.querySelector('.tabulator-headers'), header].forEach(function (n) {
            if (n) observer.observe(n);
        });
        ['tableBuilt', 'renderComplete', 'dataProcessed', 'pageLoaded', 'columnVisibilityChanged', 'columnResized', 'columnMoved'].forEach(function (evt) { table.on(evt, queue); });
        function restick() {
            if (bar.hidden || !el.classList.contains('tab-top-scroll-sticky')) return;
            el.classList.remove('tab-top-scroll-sticky');
            stick();
        }
        window.addEventListener('resize', restick);
        table.on('tableDestroyed', function () {
            off = true;
            window.removeEventListener('resize', restick);
            observer.disconnect();
            clear();
            bar.remove();
        });
        resize();
    }

    // Plain HTML tables: the bar sits just above the scrolling container.
    function bindPlain(holder) {
        if (bound.has(holder) || !holder.parentNode) return;
        bound.add(holder);

        var bar = document.createElement('div');
        bar.className = 'plain-top-scroll';
        bar.setAttribute('aria-label', 'Scroll table left and right');
        bar.hidden = true;
        var inner = bar.appendChild(document.createElement('div'));
        holder.parentNode.insertBefore(bar, holder);

        var lastLeft = 0;
        var echo = new Map();
        var queued = 0;
        var off = false;

        function range() { return holder.scrollWidth - holder.clientWidth; }
        function move(target, left) {
            var before = target.scrollLeft;
            if (Math.abs(before - left) < 1) return;
            target.scrollLeft = left;
            if (target.scrollLeft !== before) echo.set(target, target.scrollLeft);
        }
        function isEcho(target) {
            if (!echo.has(target)) return false;
            var left = echo.get(target);
            echo.delete(target);
            return Math.abs(target.scrollLeft - left) < 1;
        }
        function size() {
            var width = (bar.clientWidth + Math.max(0, range())) + 'px';
            if (inner.style.width !== width) inner.style.width = width;
        }
        function hide() {
            bar.hidden = true;
            holder.classList.remove('has-top-scroll');
        }
        function resize() {
            if (queued) cancelAnimationFrame(queued);
            queued = 0;
            if (off || !holder.isConnected) return;
            if (bar.nextElementSibling !== holder) holder.parentNode.insertBefore(bar, holder);
            // A hidden container has no width, so its bar hides with it.
            if (!holder.clientWidth || range() <= 1) {
                if (!bar.hidden) hide();
                return;
            }
            if (bar.hidden) {
                var ox = getComputedStyle(holder).overflowX;
                if (ox !== 'auto' && ox !== 'scroll') return;
                bar.hidden = false;
                holder.classList.add('has-top-scroll');
                size();
                var borders = bar.clientTop + (parseFloat(getComputedStyle(bar).borderBottomWidth) || 0);
                if (bar.offsetHeight - bar.clientHeight - borders < 6) {
                    var measured = !webkit && bar.clientWidth > 0 && bar.scrollWidth - bar.clientWidth > 1;
                    hide();
                    off = measured;
                    return;
                }
            }
            size();
            lastLeft = holder.scrollLeft;
            move(bar, lastLeft);
        }
        function queue() {
            if (!queued) queued = requestAnimationFrame(resize);
        }
        function stale() {
            return Math.abs(range() - (bar.scrollWidth - bar.clientWidth)) > 1;
        }
        bar.addEventListener('pointerenter', queue);
        bar.addEventListener('scroll', function () {
            if (bar.hidden) return;
            if (stale()) queue();
            if (!isEcho(bar)) move(holder, bar.scrollLeft);
        }, { passive: true });
        holder.addEventListener('scroll', function () {
            if (bar.hidden) return;
            if (stale()) queue();
            if (holder.scrollLeft === lastLeft) return;
            lastLeft = holder.scrollLeft;
            if (!isEcho(holder)) move(bar, lastLeft);
        }, { passive: true });
        if (!webkit) {
            holder.addEventListener('wheel', function (e) {
                var dx = e.shiftKey && !e.deltaX ? e.deltaY : (Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : 0);
                if (!dx || bar.hidden) return;
                holder.scrollLeft += e.deltaMode === 1 ? dx * 30 : dx;
                e.preventDefault();
            }, { passive: false });
        }

        var observer = new ResizeObserver(queue);
        observer.observe(holder);
        for (var c = holder.firstElementChild; c; c = c.nextElementSibling) observer.observe(c);
        resize();
    }

    function scanPlain() {
        document.querySelectorAll('[data-top-scroll]').forEach(function (el) {
            try { bindPlain(el); } catch (e) { if (window.console) console.warn('[top-scroll]', e); }
        });
    }

    function scan() {
        scanPlain();
        if (!window.Tabulator) return;
        document.querySelectorAll('.tabulator').forEach(function (el) {
            try { bind(el); } catch (e) { if (window.console) console.warn('[top-scroll]', e); }
        });
    }

    (document.head || document.documentElement).appendChild(style);

    function start() {
        // Tables can be built late or rebuilt after being destroyed.
        new MutationObserver(function (records) {
            if (!window.Tabulator) return;
            for (var i = 0; i < records.length; i++) {
                var t = records[i].target;
                if (!t.classList) continue;
                if (t.classList.contains('tabulator')) { scan(); return; }
                var added = records[i].addedNodes;
                if (!added.length || t.closest('.tabulator-tableholder')) continue;
                for (var j = 0; j < added.length; j++) {
                    var n = added[j];
                    if (n.nodeType === 1 && (n.classList.contains('tabulator') || (n.firstElementChild && n.querySelector('.tabulator')))) { scan(); return; }
                }
            }
        }).observe(document.documentElement, { childList: true, subtree: true });
        scan();
    }

    start();
    document.addEventListener('DOMContentLoaded', scan);
    window.addEventListener('load', scan);
})();
