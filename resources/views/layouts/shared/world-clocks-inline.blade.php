{{-- World clocks: same topbar row, center (between left tools and right menu) --}}
<style>
    .topbar-world-clocks {
        flex: 1 1 0;
        min-width: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.15rem;
        padding: 0 0.25rem;
        overflow: hidden;
    }
    .topbar-world-clocks .wc-zone {
        flex: 0 0 auto;
        min-width: 0;
        text-align: left;
    }
    .topbar-world-clocks .wc-flag-row {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        line-height: 1.15;
        margin-bottom: 0;
    }
    .topbar-world-clocks .wc-code {
        font-size: 0.65rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: #5c6b7a;
        font-variant-numeric: tabular-nums;
    }
    .topbar-world-clocks .wc-code.wc-place-name {
        text-transform: none;
        letter-spacing: 0.02em;
        font-size: 0.6rem;
    }
    /* Raster flags: emoji regional indicators often render as letter pairs on Windows/Linux (looks like duplicate "US" next to .wc-code). */
    .topbar-world-clocks .wc-flag-img {
        width: 1.125rem;
        height: 0.85rem;
        object-fit: cover;
        display: block;
        flex-shrink: 0;
        border-radius: 2px;
        box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.06);
    }
    .topbar-world-clocks .wc-time {
        font-size: clamp(0.8rem, 1.5vw, 1rem);
        font-weight: 700;
        color: #0b2545;
        line-height: 1.15;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .topbar-world-clocks .wc-meta {
        font-size: 0.6rem;
        color: #5c6b7a;
        line-height: 1.1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .topbar-world-clocks .wc-divider {
        flex: 0 0 1px;
        width: 1px;
        align-self: stretch;
        max-height: 2.5rem;
        background-color: rgba(0, 0, 0, 0.08);
        margin: 0;
    }
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-code,
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-meta {
        color: rgba(255, 255, 255, 0.55);
    }
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-time {
        color: rgba(255, 255, 255, 0.95);
    }
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-divider {
        background-color: rgba(255, 255, 255, 0.12);
    }
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-flag-img {
        box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12);
    }
    /* Clickable clocks in the topbar */
    .topbar-world-clocks .wc-zone-btn {
        cursor: pointer;
        border: 0;
        background: transparent;
        padding: 0.2rem 0.5rem;
        border-radius: 6px;
        transition: background-color 0.15s ease;
    }
    .topbar-world-clocks .wc-zone-btn:hover,
    .topbar-world-clocks .wc-zone-btn:focus-visible {
        background-color: rgba(0, 0, 0, 0.05);
        outline: none;
    }
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-zone-btn:hover,
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-zone-btn:focus-visible {
        background-color: rgba(255, 255, 255, 0.08);
    }
    .topbar-world-clocks .wc-code { white-space: nowrap; }
    /* Tighter layouts, picked by the script when several clocks do not fit side by side. */
    .topbar-world-clocks.wc-fit-compact .wc-zone-btn { padding: 0.2rem 0.3rem; }
    .topbar-world-clocks.wc-fit-compact .wc-time { font-size: 0.8rem; }
    .topbar-world-clocks.wc-fit-compact .wc-meta { display: none; }
    @media (min-width: 992px) {
        .topbar-world-clocks.wc-fit-grid {
            display: grid !important;
            grid-template-columns: repeat(2, max-content);
            align-content: center;
            gap: 0 0.25rem;
        }
        .topbar-world-clocks.wc-fit-folded { grid-template-rows: repeat(2, auto); grid-auto-flow: column; }
        .topbar-world-clocks.wc-fit-folded .wc-more { grid-row: 1 / span 2; align-self: center; }
    }
    .topbar-world-clocks.wc-fit-grid .wc-divider,
    .topbar-world-clocks.wc-fit-grid .wc-meta { display: none; }
    .topbar-world-clocks.wc-fit-grid .wc-zone-btn {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.15rem 0.3rem;
    }
    .topbar-world-clocks.wc-fit-grid .wc-time { font-size: 0.75rem; margin-left: auto; }
    .topbar-world-clocks .wc-short { display: none; }
    .topbar-world-clocks.wc-fit-short .wc-place-name { display: none; }
    .topbar-world-clocks.wc-fit-short .wc-short { display: inline; }
    .topbar-world-clocks.wc-fit-short .wc-zone-btn { padding: 0.15rem 0.2rem; gap: 0.3rem; }
    .topbar-world-clocks .wc-more { font-size: 0.75rem; font-weight: 700; color: #5c6b7a; }
    html[data-bs-theme="dark"] .topbar-world-clocks .wc-more { color: rgba(255, 255, 255, 0.7); }
    /* Modal with all clocks */
    #worldClocksModal .wc-modal-card {
        border: 1px solid rgba(0, 0, 0, 0.08);
        border-radius: 10px;
        padding: 0.9rem 1rem;
        height: 100%;
        cursor: pointer;
        user-select: none;
    }
    #worldClocksModal .wc-modal-card.wc-current {
        border-color: #0d6efd;
        box-shadow: 0 0 0 1px #0d6efd inset;
    }
    #worldClocksModal .wc-modal-name {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.85rem;
        font-weight: 700;
        color: #5c6b7a;
    }
    #worldClocksModal .wc-modal-name img {
        width: 1.4rem;
        height: 1.05rem;
        object-fit: cover;
        border-radius: 2px;
        box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.08);
    }
    #worldClocksModal .wc-modal-time {
        font-size: 1.75rem;
        font-weight: 700;
        color: #0b2545;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
    }
    #worldClocksModal .wc-modal-meta {
        font-size: 0.8rem;
        color: #5c6b7a;
    }
    #worldClocksModal .wc-choose-btn { white-space: nowrap; }
    #worldClocksModal .wc-status { font-size: 0.8rem; }
    html[data-bs-theme="dark"] #worldClocksModal .wc-modal-card:not(.wc-current) {
        border-color: rgba(255, 255, 255, 0.15);
    }
    html[data-bs-theme="dark"] #worldClocksModal .wc-modal-time {
        color: rgba(255, 255, 255, 0.95);
    }
    html[data-bs-theme="dark"] #worldClocksModal .wc-modal-name,
    html[data-bs-theme="dark"] #worldClocksModal .wc-modal-meta {
        color: rgba(255, 255, 255, 0.6);
    }
</style>
@php
    $worldClockZones = [
        ['prefix' => 'wc-ca', 'short' => 'CA', 'name' => 'California', 'tz' => 'America/Los_Angeles', 'flag' => 'us'],
        ['prefix' => 'wc-in', 'short' => 'IN', 'name' => 'India',      'tz' => 'Asia/Kolkata',        'flag' => 'in'],
        ['prefix' => 'wc-oh', 'short' => 'OH', 'name' => 'Ohio',       'tz' => 'America/New_York',    'flag' => 'us'],
        ['prefix' => 'wc-cn', 'short' => 'CN', 'name' => 'China',      'tz' => 'Asia/Shanghai',       'flag' => 'cn'],
    ];
    // Order Fulfillment pages run on Ohio (Eastern) time, so the top bar shows the Ohio clock there
    // by default and keeps a separate saved selection from every other page.
    $worldClockForced = request()->is('order-fulfillment', 'order-fulfillment/*') ? 'wc-oh' : null;
    if ($worldClockForced) {
        $worldClockZones = collect($worldClockZones)->sortBy(fn ($z) => $z['prefix'] === $worldClockForced ? 0 : 1)->values()->all();
    }
    $worldClockScope = $worldClockForced
        ? \App\Models\UserWorldClockPreference::SCOPE_FULFILLMENT
        : \App\Models\UserWorldClockPreference::SCOPE_DEFAULT;
    $worldClockSaved = auth()->check()
        ? \App\Models\UserWorldClockPreference::clocksFor((int) auth()->id(), $worldClockScope)
        : [];
    $worldClockShown = $worldClockSaved ?: [$worldClockZones[0]['prefix']];
    $worldClockSaveUrl = auth()->check() && Route::has('profile.world-clocks.update')
        ? route('profile.world-clocks.update', [], false)
        : null;
@endphp
{{-- Topbar shows the user's saved office clocks (default: the first). Click any of them to choose which to show. --}}
<div class="topbar-world-clocks d-none d-lg-flex" aria-label="Office time zones">
    @foreach ($worldClockZones as $z)
        <span class="wc-divider" aria-hidden="true" style="display:none;"></span>
        <button type="button" class="wc-zone wc-zone-btn" data-wc="{{ $z['prefix'] }}"
                @if (!in_array($z['prefix'], $worldClockShown, true)) style="display:none;" @endif
                title="Click to see all clocks and choose which to show here"
                data-bs-toggle="modal" data-bs-target="#worldClocksModal">
            <div class="wc-flag-row">
                <span class="wc-code wc-place-name">{{ $z['name'] }}</span>
                <span class="wc-code wc-short">{{ $z['short'] }}</span>
                <img class="wc-flag-img" src="https://flagcdn.com/w40/{{ $z['flag'] }}.png" width="18" height="14" alt="" decoding="async" loading="eager">
            </div>
            <div class="wc-time" id="{{ $z['prefix'] }}-time">—</div>
            <div class="wc-meta" id="{{ $z['prefix'] }}-meta"></div>
        </button>
    @endforeach
    <button type="button" class="wc-zone wc-zone-btn wc-more" style="display:none;"
            data-bs-toggle="modal" data-bs-target="#worldClocksModal"></button>
</div>

{{-- All clocks + multi-select chooser (moved to <body> by the script below so the topbar can't clip it) --}}
<div class="modal fade" id="worldClocksModal" tabindex="-1" aria-labelledby="worldClocksModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title" id="worldClocksModalLabel"><i class="mdi mdi-clock-outline me-1"></i>Office clocks</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3" style="font-size: 0.8rem;">
                    Select one or more clocks to show in the top bar{{ $worldClockForced ? ' on Order Fulfillment pages' : '' }}, then click Save.
                </p>
                <div class="row g-3">
                    @foreach ($worldClockZones as $z)
                        <div class="col-6 col-md-3">
                            <div class="wc-modal-card d-flex flex-column" data-wc-card="{{ $z['prefix'] }}">
                                <div class="wc-modal-name">
                                    <img src="https://flagcdn.com/w40/{{ $z['flag'] }}.png" alt="" loading="lazy">
                                    <span>{{ $z['name'] }}</span>
                                </div>
                                <div class="wc-modal-time" id="{{ $z['prefix'] }}-m-time">—</div>
                                <div class="wc-modal-meta mb-2" id="{{ $z['prefix'] }}-m-meta"></div>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-auto wc-choose-btn"
                                        data-wc-choose="{{ $z['prefix'] }}" aria-pressed="false" aria-label="{{ $z['name'] }} clock">
                                    Select
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer py-2">
                <span class="wc-status text-muted me-auto" id="worldClocksStatus" role="status" aria-live="polite"></span>
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="worldClocksSave">Save</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var zones = [
        @foreach ($worldClockZones as $z)
        { prefix: '{{ $z['prefix'] }}', name: '{{ $z['name'] }}', tz: '{{ $z['tz'] }}', flag: '{{ $z['flag'] }}' },
        @endforeach
    ];

    // --- Which clocks the topbar shows (saved per user; per browser only for guests) ---
    var STORE_KEY = 'topbar.worldClock.selected';
    var FORCED = @json($worldClockForced);
    var SCOPE = @json($worldClockScope);
    var SAVE_URL = @json($worldClockSaveUrl);
    var CSRF = @json(csrf_token());
    var bar = document.querySelector('.topbar-world-clocks');
    var modalEl = document.getElementById('worldClocksModal');
    var saveBtn = document.getElementById('worldClocksSave');
    var statusEl = document.getElementById('worldClocksStatus');
    var saving = false;

    function clean(list) {
        if (!Array.isArray(list)) return [];
        return zones.map(function (z) { return z.prefix; }).filter(function (p) { return list.indexOf(p) !== -1; });
    }
    function localKey() { return FORCED ? STORE_KEY + '.' + SCOPE : STORE_KEY; }
    function readLocal() {
        var v = null;
        try { v = localStorage.getItem(localKey()); } catch (e) { /* ignore */ }
        if (!v) return [];
        try { return clean(JSON.parse(v)); } catch (e) { return clean([v]); } // older single-clock value
    }

    // Until a user saves, keep showing the clock this browser remembered before.
    var saved = clean(@json($worldClockSaved));
    if (!saved.length) saved = readLocal();
    if (!saved.length) saved = [zones[0].prefix];
    var draft = saved.slice();

    function overflows() {
        // Centered content spills past both edges, and scrollWidth only counts the right side.
        var box = bar.getBoundingClientRect();
        var btns = bar.querySelectorAll('.wc-zone-btn');
        for (var i = 0; i < btns.length; i++) {
            if (btns[i].style.display === 'none') continue;
            var r = btns[i].getBoundingClientRect();
            if (r.left < box.left - 0.5 || r.right > box.right + 0.5) return true;
        }
        return false;
    }
    var zoneBtns = Array.prototype.slice.call(bar.querySelectorAll('[data-wc]'));
    var moreBtn = bar.querySelector('.wc-more');
    var FIT_MODES = ['wc-fit-compact', 'wc-fit-grid', 'wc-fit-short', 'wc-fit-folded'];

    function showInBar(list) {
        var seen = false;
        zoneBtns.forEach(function (btn) {
            var on = list.indexOf(btn.getAttribute('data-wc')) !== -1;
            btn.style.display = on ? '' : 'none';
            btn.previousElementSibling.style.display = on && seen ? '' : 'none';
            if (on) seen = true;
        });
        var extra = saved.length - list.length;
        moreBtn.style.display = extra > 0 ? '' : 'none';
        if (extra > 0) {
            moreBtn.textContent = '+' + extra;
            moreBtn.title = zones.filter(function (z) {
                return saved.indexOf(z.prefix) !== -1 && list.indexOf(z.prefix) === -1;
            }).map(function (z) { return z.name; }).join(', ') + ' — click to see all clocks';
        }
    }
    function fitBar() {
        FIT_MODES.forEach(function (m) { bar.classList.remove(m); });
        showInBar(saved);
        if (saved.length < 2 || !bar.clientWidth || !overflows()) return;
        bar.classList.add('wc-fit-compact');
        if (!overflows()) return;
        bar.classList.remove('wc-fit-compact');
        bar.classList.add('wc-fit-grid');
        if (!overflows()) return;
        bar.classList.add('wc-fit-short');
        // Still too narrow: keep the clocks that fit and fold the rest into "+N".
        if (!overflows()) return;
        bar.classList.add('wc-fit-folded');
        for (var n = Math.min(2, saved.length - 1); n >= 1 && overflows(); n--) showInBar(saved.slice(0, n));
    }
    function setStatus(text, isError) {
        statusEl.textContent = text;
        statusEl.classList.toggle('text-danger', !!isError);
        statusEl.classList.toggle('text-muted', !isError);
    }
    function renderDraft() {
        var cards = modalEl.querySelectorAll('[data-wc-card]');
        for (var j = 0; j < cards.length; j++) {
            var isCur = draft.indexOf(cards[j].getAttribute('data-wc-card')) !== -1;
            cards[j].classList.toggle('wc-current', isCur);
            var btn = cards[j].querySelector('.wc-choose-btn');
            btn.setAttribute('aria-pressed', isCur ? 'true' : 'false');
            btn.classList.toggle('btn-primary', isCur);
            btn.classList.toggle('btn-outline-primary', !isCur);
            btn.textContent = isCur ? '✓ Selected' : 'Select';
        }
        saveBtn.disabled = saving || !draft.length;
        saveBtn.textContent = saving ? 'Saving…' : 'Save';
        if (draft.length) setStatus(draft.length + ' of ' + zones.length + ' selected', false);
        else setStatus('Select at least one clock.', true);
    }
    function resetDraft() {
        draft = saved.slice();
        renderDraft();
    }
    function closeModal() {
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        } else {
            modalEl.querySelector('.btn-close').click();
        }
    }
    function finishSave(list) {
        saved = clean(list);
        saving = false;
        fitBar();
        resetDraft();
        closeModal();
    }
    function save() {
        if (saving || !draft.length) return;
        if (!SAVE_URL) {
            try { localStorage.setItem(localKey(), JSON.stringify(draft)); } catch (err) { /* ignore */ }
            finishSave(draft);
            return;
        }
        saving = true;
        renderDraft();
        var meta = document.querySelector('meta[name="csrf-token"]');
        fetch(SAVE_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': (meta && meta.content) || CSRF
            },
            body: JSON.stringify({ clocks: draft, scope: SCOPE })
        }).then(function (res) {
            if (res.status === 401 || res.status === 419) throw new Error('expired');
            if (!res.ok) throw new Error('failed');
            return res.json();
        }).then(function (data) {
            if (!data || !data.success || !clean(data.clocks).length) throw new Error('failed');
            finishSave(data.clocks);
        }).catch(function (err) {
            saving = false;
            renderDraft();
            setStatus(err && err.message === 'expired'
                ? 'Your session expired. Refresh the page and try again.'
                : 'Could not save your clocks. Please try again.', true);
        });
    }

    // Bootstrap's backdrop/stacking misbehave when a modal lives inside the fixed topbar.
    if (modalEl && modalEl.parentNode !== document.body) {
        document.body.appendChild(modalEl);
    }
    modalEl.addEventListener('show.bs.modal', function () { if (!saving) resetDraft(); });
    modalEl.addEventListener('click', function (e) {
        var card = e.target.closest ? e.target.closest('[data-wc-card]') : null;
        if (!card || saving) return;
        var p = card.getAttribute('data-wc-card');
        var at = draft.indexOf(p);
        if (at === -1) draft.push(p); else draft.splice(at, 1);
        renderDraft();
    });
    saveBtn.addEventListener('click', save);
    fitBar();
    resetDraft();

    function tzAbbrev(now, timeZone) {
        // Asia/Kolkata: browsers often emit GMT+05:30 (IST is ambiguous with Israel/Ireland).
        // Keep the short office label consistent with PDT / EDT / CST.
        if (timeZone === 'Asia/Kolkata') {
            return 'IST';
        }
        try {
            var parts = new Intl.DateTimeFormat('en-US', {
                timeZone: timeZone,
                timeZoneName: 'short'
            }).formatToParts(now);
            for (var i = 0; i < parts.length; i++) {
                if (parts[i].type === 'timeZoneName') {
                    return parts[i].value;
                }
            }
        } catch (e) { /* ignore */ }
        return '';
    }
    function tick() {
        var now = new Date();
        // Every clock (topbar button + modal card) is kept ticking, so the modal is always current.
        var targets = [];
        zones.forEach(function (z) {
            targets.push({ name: z.name, tz: z.tz, timeId: z.prefix + '-time', metaId: z.prefix + '-meta' });
            targets.push({ tz: z.tz, timeId: z.prefix + '-m-time', metaId: z.prefix + '-m-meta' });
        });
        targets.forEach(function (z) {
            var timeEl = document.getElementById(z.timeId);
            var metaEl = document.getElementById(z.metaId);
            if (!timeEl || !metaEl) {
                return;
            }
            try {
                var timeStr = new Intl.DateTimeFormat('en-US', {
                    timeZone: z.tz,
                    hour: 'numeric',
                    minute: '2-digit',
                    hour12: true
                }).format(now);
                var dateStr = new Intl.DateTimeFormat('en-US', {
                    timeZone: z.tz,
                    weekday: 'short',
                    month: 'short',
                    day: 'numeric'
                }).format(now);
                var tz = tzAbbrev(now, z.tz);
                timeEl.textContent = timeStr;
                metaEl.textContent = dateStr + (tz ? ' · ' + tz : '');
                if (metaEl.parentNode.classList.contains('wc-zone-btn')) {
                    metaEl.parentNode.title = z.name + ' · ' + metaEl.textContent + ' — click to choose which clocks to show here';
                }
            } catch (e) {
                if (z.tz === 'Asia/Kolkata') {
                    timeEl.textContent = timeEl.textContent === '—' ? 'IST' : timeEl.textContent;
                }
            }
        });
    }
    tick();
    fitBar();
    setInterval(function () {
        var minute = new Date().getMinutes();
        tick();
        if (minute !== lastFitMinute) { lastFitMinute = minute; fitBar(); }
    }, 1000);
    var lastFitMinute = new Date().getMinutes();
    if (window.ResizeObserver) {
        var lastWidth = bar.clientWidth;
        new ResizeObserver(function () {
            if (bar.clientWidth === lastWidth) return;
            lastWidth = bar.clientWidth;
            fitBar();
        }).observe(bar);
    } else {
        window.addEventListener('resize', fitBar);
    }
    window.addEventListener('load', fitBar);
})();
</script>
