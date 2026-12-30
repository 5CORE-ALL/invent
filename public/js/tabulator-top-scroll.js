/**
 * Moves the left/right scrollbar of Tabulator tables above the header on the analytics pages
 * (see app/Support/AnalyticsTopScroll.php). The up/down scrollbar stays on the table body.
 * The bar lives inside the table, so pages that fix the table's height keep their layout.
 */
(function () {
    'use strict';
    if (!window.ResizeObserver || !window.MutationObserver) return;

    var T = '.tabulator.has-top-scroll';
    var F = '.tabulator.has-top-scroll.tab-top-scroll-fill';
    var H = T + ' > .tabulator-tableholder';
    var css = [
        '.tab-top-scroll{flex:0 0 auto;overflow-x:auto;overflow-y:hidden;background:#f1f5f9;scrollbar-width:auto;scrollbar-color:auto}',
        '.tab-top-scroll[hidden]{display:none!important}',
        '.tab-top-scroll>div{height:1px}',
        // Let the body give up the bar's height so the footer stays inside a fixed-height table.
        F + '{display:flex;flex-direction:column}',
        F + '>.tabulator-header,' + F + '>.tabulator-footer{flex:0 0 auto}',
        F + '>.tabulator-tableholder{flex:1 1 0px;min-height:0!important;max-height:none!important}',
        '.tab-top-scroll::-webkit-scrollbar{height:12px}',
        '.tab-top-scroll::-webkit-scrollbar-track,' + H + '::-webkit-scrollbar-track{background:#f1f5f9}',
        '.tab-top-scroll::-webkit-scrollbar-thumb,' + H + '::-webkit-scrollbar-thumb{background:#94a3b8;border:2px solid #f1f5f9;border-radius:6px;min-width:40px}',
        '.tab-top-scroll::-webkit-scrollbar-thumb:hover,' + H + '::-webkit-scrollbar-thumb:hover{background:#64748b}',
        '@supports selector(::-webkit-scrollbar){' +
            // Chrome ignores ::-webkit-scrollbar while these two are set.
            H + '{scrollbar-width:auto!important;scrollbar-color:auto!important}' +
            H + '::-webkit-scrollbar{width:12px;height:0!important}' +
        '}',
        '@supports not selector(::-webkit-scrollbar){' +
            '.tab-top-scroll{scrollbar-width:auto;scrollbar-color:#94a3b8 #f1f5f9}' +
            H + '{overflow-x:hidden!important}' +
        '}',
        '@media print{.tab-top-scroll{display:none!important}}'
    ].join('\n');
    var style = document.createElement('style');
    style.textContent = css;
    document.head.appendChild(style);

    var bound = new WeakSet();

    function bind(el) {
        var holder = el.querySelector(':scope > .tabulator-tableholder');
        var found = window.Tabulator && Tabulator.findTable ? Tabulator.findTable(el) : null;
        var table = found && found[0];
        if (!holder || !table || bound.has(holder)) return;
        bound.add(holder);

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

        function resize() {
            queued = 0;
            if (!holder.isConnected || !holder.clientWidth) return;
            var range = holder.scrollWidth - holder.clientWidth;
            var show = range > 1;
            if (bar.hidden === show) {
                bar.hidden = !show;
                el.classList.toggle('has-top-scroll', show);
                el.classList.toggle('tab-top-scroll-fill', !!rm.fixedHeight);
                rm.scrollBarCheck();
                range = holder.scrollWidth - holder.clientWidth;
            }
            if (!show) return;
            var width = (bar.clientWidth + range) + 'px';
            if (inner.style.width !== width) inner.style.width = width;
            lastLeft = holder.scrollLeft;
            move(bar, lastLeft);
        }
        function queue() {
            if (!queued) queued = requestAnimationFrame(resize);
        }

        function stale() {
            return Math.abs((holder.scrollWidth - holder.clientWidth) - (bar.scrollWidth - bar.clientWidth)) > 1;
        }
        bar.addEventListener('pointerenter', queue);
        bar.addEventListener('scroll', function () {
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
        if (!CSS.supports('selector(::-webkit-scrollbar)')) {
            holder.addEventListener('wheel', function (e) {
                var dx = e.shiftKey && !e.deltaX ? e.deltaY : (Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : 0);
                if (!dx || bar.hidden) return;
                holder.scrollLeft += e.deltaMode === 1 ? dx * 30 : dx;
                e.preventDefault();
            }, { passive: false });
        }

        var observer = new ResizeObserver(queue);
        observer.observe(holder);
        // The body can keep its size while columns change, so watch the header columns as well.
        [holder.querySelector('.tabulator-table'), el.querySelector('.tabulator-headers')].forEach(function (n) {
            if (n) observer.observe(n);
        });
        ['renderComplete', 'dataProcessed', 'pageLoaded', 'columnVisibilityChanged', 'columnResized', 'columnMoved'].forEach(function (evt) { table.on(evt, queue); });
        table.on('tableDestroyed', function () {
            observer.disconnect();
            el.classList.remove('has-top-scroll', 'tab-top-scroll-fill');
        });
        resize();
    }

    function scan() {
        document.querySelectorAll('.tabulator').forEach(function (el) {
            if (!el.closest('.modal, .offcanvas')) bind(el);
        });
    }

    // Tables can be built late or rebuilt after being destroyed.
    new MutationObserver(function (records) {
        for (var i = 0; i < records.length; i++) {
            var t = records[i].target;
            if (t.classList && t.classList.contains('tabulator')) { scan(); return; }
            var added = records[i].addedNodes;
            for (var j = 0; j < added.length; j++) {
                var n = added[j];
                if (n.nodeType === 1 && !t.closest('.tabulator') && (n.classList.contains('tabulator') || n.querySelector('.tabulator'))) { scan(); return; }
            }
        }
    }).observe(document.body, { childList: true, subtree: true });

    scan();
    window.addEventListener('load', scan);
})();
