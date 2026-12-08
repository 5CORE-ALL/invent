{{--
    One shared dock for the floating action buttons (Meeting, KPI, Salary, Penalty).

    Before, every button was its own `position: fixed` element with a hard-coded `bottom` offset
    (84 / 148 / 212 / 276 px), so they always formed one tall column over the right edge of the page
    and never reacted to the available space.

    Now each partial pushes its <button> onto the `fab-dock` stack (they keep their own look, icon,
    colour and click handler) and this dock is the ONLY fixed element. It is a wrapping flex row, so:
      - buttons sit side by side with one consistent gap,
      - when there is not enough width the remaining buttons wrap onto the next row (upwards),
      - the dock sits above the fixed page footer (it only grows upwards by one button row at a time).

    Include this AFTER the four fab partials (it renders what they pushed).
--}}
@auth
<style>
    .fab-dock {
        position: fixed; z-index: 1040;
        right: 20px; bottom: calc(var(--bs-footer-height, 60px) + 12px);
        display: flex; flex-flow: row-reverse wrap-reverse; justify-content: flex-start; align-items: flex-end;
        gap: 10px;
        max-width: calc(100vw - 40px);
        pointer-events: none; /* the gaps between buttons must not swallow clicks meant for the table underneath */
    }
    .fab-dock > * { pointer-events: auto; touch-action: none; -webkit-user-select: none; user-select: none; }
    .fab-dock.fab-dock-dragging, .fab-dock.fab-dock-dragging * { cursor: grabbing !important; }
    .fab-dock.fab-dock-dragging { transition: none; }
    @media (max-width: 991.98px) {
        .fab-dock { right: 12px; gap: 8px; max-width: calc(100vw - 24px); }
    }
    @media (max-width: 575.98px) {
        .fab-dock { bottom: calc(var(--bs-footer-height, 60px) + 8px); }
    }
    @media print { .fab-dock { display: none !important; } }
</style>

<div class="fab-dock" id="fabDock" role="toolbar" aria-label="Quick actions">
    @stack('fab-dock')
</div>

<script>
    (function () {
        // Publish the dock's real height (1 row or several) so anything that must sit above it (e.g. the meeting toast) can follow it.
        var dock = document.getElementById('fabDock');
        if (!dock) return;
        // The four buttons are never shown inside an embedded iframe. Their own scripts used to remove just
        // the button, but the buttons now arrive through this dock, so remove the whole dock here instead.
        if (window.self !== window.top) { dock.remove(); return; }
        function publish() { document.documentElement.style.setProperty('--fab-dock-h', dock.offsetHeight + 'px'); }
        publish();
        if (window.ResizeObserver) { new ResizeObserver(publish).observe(dock); }
        else { window.addEventListener('resize', publish); }

        // ---- Movable dock: press and drag any button to move the whole group; a plain click still opens the button. ----
        // The dock keeps its default CSS place (bottom-right); the drag is stored as a pixel offset (transform) from there,
        // so wrapping still works. The offset is remembered in this browser and kept on screen.
        var KEY = 'fabDockOffset';
        var off = { x: 0, y: 0 };
        try {
            var saved = JSON.parse(localStorage.getItem(KEY) || 'null');
            if (saved && isFinite(saved.x) && isFinite(saved.y)) off = { x: +saved.x, y: +saved.y };
        } catch (e) { /* ignore */ }

        function apply() {
            dock.style.transform = (off.x || off.y) ? 'translate(' + off.x + 'px,' + off.y + 'px)' : '';
        }
        function bounds() {
            var r = dock.getBoundingClientRect();
            return {
                minX: off.x - r.left + 4, maxX: off.x + window.innerWidth - r.right - 4,
                minY: off.y - r.top + 4, maxY: off.y + window.innerHeight - r.bottom - 4
            };
        }
        function clampToScreen() {
            if (!off.x && !off.y) return;
            var b = bounds();
            off.x = Math.max(b.minX, Math.min(b.maxX, off.x));
            off.y = Math.max(b.minY, Math.min(b.maxY, off.y));
            apply();
        }
        function save() {
            try {
                if (off.x || off.y) localStorage.setItem(KEY, JSON.stringify(off));
                else localStorage.removeItem(KEY);
            } catch (e) { /* ignore */ }
        }
        apply();
        clampToScreen();
        window.addEventListener('resize', clampToScreen);

        var st = null, justDragged = false;
        dock.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            if (!e.target.closest('#fabDock > *')) return;
            var b = bounds();
            st = { id: e.pointerId, sx: e.clientX, sy: e.clientY, ox: off.x, oy: off.y, b: b, moving: false };
        });
        document.addEventListener('pointermove', function (e) {
            if (!st || e.pointerId !== st.id) return;
            var dx = e.clientX - st.sx, dy = e.clientY - st.sy;
            if (!st.moving) {
                if (Math.abs(dx) < 6 && Math.abs(dy) < 6) return;
                st.moving = true;
                dock.classList.add('fab-dock-dragging');
            }
            e.preventDefault();
            off.x = Math.max(st.b.minX, Math.min(st.b.maxX, st.ox + dx));
            off.y = Math.max(st.b.minY, Math.min(st.b.maxY, st.oy + dy));
            apply();
        }, { passive: false });
        function end(e) {
            if (!st || (e && e.pointerId !== st.id)) return;
            if (st.moving) {
                justDragged = true;               // the click that follows a drag must not open the button
                setTimeout(function () { justDragged = false; }, 80);
                dock.classList.remove('fab-dock-dragging');
                save();
            }
            st = null;
        }
        document.addEventListener('pointerup', end);
        document.addEventListener('pointercancel', end);
        dock.addEventListener('click', function (e) {
            if (justDragged) { e.stopPropagation(); e.preventDefault(); }
        }, true);
        dock.addEventListener('dragstart', function (e) { e.preventDefault(); });
    })();
</script>
@endauth
