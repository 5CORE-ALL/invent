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
    .fab-dock > * { pointer-events: auto; }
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
    })();
</script>
@endauth
