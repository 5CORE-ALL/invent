{{--
    User Dashboard modal — opened from the KPI column magnifying glass.

    Shows the clicked user's profile + task metrics + scores (R&R, CL R&R,
    CL Gen, CL Mgr) plus everyone tagged under them (via manager_juniors)
    with the same metrics, so it acts as a "what does this person own"
    dashboard scoped by their tags.
--}}

<style>
    /* Full-screen, one-page performance report, in the Salary popup's colours */
    #taskSummaryUserDashboardModal .modal-content { border: 0; border-radius: 0; background: #f6f5fb; }
    #taskSummaryUserDashboardModal .modal-header {
        position: relative;
        overflow: hidden;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding: 0.55rem 1rem;
        border: 0;
        border-radius: 0;
        color: #fff;
        background: #1e1b4b;
    }
    #taskSummaryUserDashboardModal .modal-header::before,
    #taskSummaryUserDashboardModal .modal-header::after {
        content: "";
        position: absolute;
        border-radius: 50%;
        filter: blur(34px);
        opacity: 0.85;
        pointer-events: none;
    }
    #taskSummaryUserDashboardModal .modal-header::before { width: 220px; height: 220px; left: -50px; top: -150px; background: #8b5cf6; }
    #taskSummaryUserDashboardModal .modal-header::after { width: 200px; height: 200px; right: 22%; top: -150px; background: #ec4899; }
    #taskSummaryUserDashboardModal .modal-header > * { position: relative; z-index: 1; }
    #taskSummaryUserDashboardModal .modal-header .btn-close { filter: brightness(0) invert(1); margin: 0; }
    #taskSummaryUserDashboardModal .modal-body {
        display: flex;
        flex-direction: column;
        padding: 0.6rem;
    }
    #ts-udash-user-header { display: flex; align-items: center; gap: 0.75rem; }
    #ts-udash-user-avatar {
        width: 48px;
        height: 48px;
        border-radius: 14px;
        object-fit: cover;
        flex-shrink: 0;
        box-shadow: 0 0 0 2px #ec4899, 0 6px 18px rgba(139, 92, 246, 0.45);
    }
    #ts-udash-kicker {
        font-size: 0.58rem;
        font-weight: 800;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: #f9a8d4;
    }
    #ts-udash-user-name { font-size: 1.1rem; font-weight: 800; line-height: 1.15; }
    #ts-udash-user-meta { font-size: 0.74rem; opacity: 0.9; }
    .ts-udash-role-pill {
        display: inline-block;
        font-size: 0.58rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        padding: 0.12em 0.6em;
        border-radius: 999px;
        margin-left: 0.4rem;
        vertical-align: middle;
    }
    .ts-udash-role-pill.is-mgr { background: #a5f3fc; color: #155e75; }
    .ts-udash-role-pill.is-director { background: #c7d2fe; color: #1e3a8a; }
    .ts-udash-role-pill.is-exec { background: #fef3c7; color: #92400e; }
    .ts-udash-role-pill.is-none { background: #e2e8f0; color: #475569; }

    #ts-udash-range {
        padding: 3px;
        gap: 2px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.14);
    }
    .ts-udash-range-btn {
        border: 0;
        background: transparent;
        color: #cbd5e1;
        font-size: 0.74rem;
        font-weight: 700;
        padding: 0.2rem 0.75rem;
        border-radius: 999px;
        cursor: pointer;
    }
    .ts-udash-range-btn.is-active { background: #fff; color: #1e1b4b; }
    #ts-udash-history-status { font-size: 0.7rem; color: #94a3b8; }

    /* Layout: report on the left, team on the right */
    #ts-udash-content {
        flex: 1 0 auto;
        display: grid;
        grid-template-columns: minmax(0, 1fr) 250px;
        gap: 0.6rem;
    }
    #ts-udash-content.no-team { grid-template-columns: minmax(0, 1fr); }
    #ts-udash-content.no-team #ts-udash-team { display: none; }
    #ts-udash-report { display: flex; flex-direction: column; gap: 0.6rem; min-width: 0; }
    .ts-udash-row { display: flex; flex-wrap: wrap; gap: 0.6rem; }
    .ts-udash-panel {
        background: #fff;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 6px 20px rgba(30, 27, 75, 0.07);
        padding: 0.25rem 0.5rem 0.3rem;
        min-width: 0;
    }
    /* One colour per badge group */
    .ts-udash-panel.is-att { --accent: #10b981; --tint: #d1fae5; --edge: #6ee7b7; --ink: #047857; flex: 0 0 auto; }
    .ts-udash-panel.is-tasks { --accent: #8b5cf6; --tint: #ede9fe; --edge: #c4b5fd; --ink: #6d28d9; flex: 1 1 100%; }
    .ts-udash-panel.is-scores { --accent: #ec4899; --tint: #fce7f3; --edge: #f9a8d4; --ink: #be185d; flex: 0 0 auto; }
    .ts-udash-panel.is-other { --accent: #f59e0b; --tint: #fef3c7; --edge: #fcd34d; --ink: #92400e; flex: 1 1 340px; }
    .is-att .ts-udash-metrics { display: flex; align-items: stretch; }
    .is-att .ts-udash-tile:not(.is-ring) { min-width: 58px; padding-left: 0.4rem; padding-right: 0.4rem; }
    .ts-udash-row .ts-udash-panel { background: var(--tint); box-shadow: inset 0 0 0 1px var(--edge); }
    .ts-udash-panel-label {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        margin-bottom: 0.2rem;
        font-size: 0.66rem;
        font-weight: 800;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: var(--ink, #8b8aa8);
    }
    .ts-udash-panel-label::before {
        content: "";
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: var(--accent, #64748b);
        box-shadow: 0 0 8px var(--accent, #64748b);
    }

    /* Metric tiles */
    .ts-udash-metrics {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(92px, 1fr));
        gap: 0.35rem;
    }
    .ts-udash-tile {
        position: relative;
        display: flex;
        flex-direction: column;
        justify-content: center;
        background: #fff;
        border: 1px solid var(--edge, #ede9fe);
        border-radius: 14px;
        padding: 0.25rem 0.25rem;
        text-align: center;
        min-width: 0;
    }
    .ts-udash-tile .val {
        font-weight: 900;
        font-size: 1.72rem;
        font-variant-numeric: tabular-nums;
        letter-spacing: -0.02em;
        line-height: 1.15;
        color: #1e1b4b;
        white-space: nowrap;
    }
    .ts-udash-tile .lbl {
        font-size: 0.84rem;
        font-weight: 900;
        line-height: 1.15;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: var(--ink, #8b8aa8);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .is-other .ts-udash-tile .lbl { white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
    @media (min-width: 1200px) {
        .ts-udash-panel.is-other { min-width: min-content; }
        .is-other .ts-udash-metrics { grid-template-columns: none; grid-auto-flow: column; grid-auto-columns: minmax(min-content, 1fr); }
    }
    .ts-udash-ico {
        display: inline-grid;
        place-items: center;
        position: relative;
        width: 30px;
        height: 30px;
        flex: none;
        margin-right: 0.4rem;
        border-radius: 50%;
        color: #fff;
        font-size: 0.95rem;
        font-weight: 400;
    }
    .ts-udash-tile .val:has(.ts-udash-ico) { display: flex; align-items: center; justify-content: center; height: 1.15em; }
    .ts-udash-ico.is-chat { background: #0f766e; box-shadow: 0 3px 8px rgba(15, 118, 110, 0.35); }
    .ts-udash-ico.is-ann { background: #f59e0b; box-shadow: 0 3px 8px rgba(245, 158, 11, 0.35); }
    .ts-udash-ico.is-red::after,
    .ts-udash-ico.is-yellow::after { content: ""; position: absolute; top: -2px; width: 10px; height: 10px; border-radius: 50%; box-shadow: 0 0 0 2px #fff; }
    .ts-udash-ico.is-red::after { left: -2px; background: #dc2626; }
    .ts-udash-ico.is-yellow::after { right: -2px; background: #facc15; }
    .ts-udash-tile.is-done .val { color: #059669; }
    .ts-udash-tile.is-overdue .val { color: #dc2626; }
    .ts-udash-tile .ts-dar-view-btn {
        position: absolute;
        top: 1px;
        right: 1px;
        width: 22px;
        height: 22px;
        font-size: 13px;
    }

    /* Tasks row: tiles sized to their content, with the wider DAR ring tile among them */
    .is-tasks .ts-udash-metrics { display: flex; flex-wrap: wrap; align-items: stretch; }
    .is-tasks .ts-udash-tile { flex: 1 1 auto; }
    .is-tasks .ts-udash-tile.is-ring { flex: 0 0 auto; }

    /* Rings */
    .ts-udash-ring {
        --ring: #ef4444;
        position: relative;
        flex: none;
        width: 60px;
        height: 60px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: conic-gradient(var(--ring) calc(var(--pct) * 1%), #ede9fe 0);
    }
    .ts-udash-ring::before { content: ""; position: absolute; inset: 7px; border-radius: 50%; background: #fff; }
    .ts-udash-ring span {
        position: relative;
        font-size: 1rem;
        font-weight: 900;
        color: #1e1b4b;
        font-variant-numeric: tabular-nums;
    }
    .ts-udash-ring.high { --ring: #10b981; }
    .ts-udash-ring.mid { --ring: #f59e0b; }
    .ts-udash-ring.low { --ring: #ef4444; }
    .ts-udash-tile.is-ring {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: flex-start;
        gap: 0.45rem;
        padding: 0.15rem 0.55rem 0.15rem 0.35rem;
        text-align: left;
    }
    .ts-udash-tile.is-ring .val { font-size: 1.42rem; }
    .ts-udash-tile.is-ring .ts-dar-view-btn { position: static; width: 26px; height: 26px; font-size: 14px; }
    .ts-udash-scores { display: flex; gap: 0.75rem; }
    .ts-udash-score { display: flex; align-items: center; gap: 0.35rem; }
    .ts-udash-score .lbl {
        max-width: 48px;
        font-size: 0.84rem;
        font-weight: 900;
        line-height: 1.15;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--ink, #8b8aa8);
    }

    /* Chart height follows the screen */
    .ts-udash-charts {
        flex: 0 0 auto;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        grid-template-rows: repeat(2, clamp(112px, calc(40vh - 148px), 340px));
        gap: 0.6rem;
    }
    .ts-udash-chart-card {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        background: #fff;
        border: 0;
        border-radius: 20px;
        box-shadow: 0 6px 20px rgba(30, 27, 75, 0.07);
        padding: 0.3rem 0.6rem 0;
    }
    .ts-udash-chart-card.is-wide { grid-column: span 2; }
    .ts-udash-chart-head {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 0.5rem;
        white-space: nowrap;
    }
    .ts-udash-chart-title { font-size: 0.76rem; font-weight: 900; color: #1e1b4b; }
    .ts-udash-chart-sub {
        font-size: 0.64rem;
        color: #8b8aa8;
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .ts-udash-key { margin-left: 0.4rem; }
    .ts-udash-key::before { content: ""; display: inline-block; width: 6px; height: 6px; margin-right: 3px; border-radius: 50%; background: var(--key); }
    .ts-udash-chart-mount { flex: 1 1 0; min-height: 0; overflow: hidden; }
    .ts-udash-chart-empty {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 100%;
        text-align: center;
        font-size: 0.74rem;
        color: #94a3b8;
    }

    #ts-udash-report:not(:has(.ts-udash-salary)) .ts-udash-charts { grid-template-rows: repeat(2, clamp(112px, calc(40vh - 103px), 380px)); }

    /* Salary strip: progress to the future salary, then the four salary cards */
    #ts-udash-greeting { font-size: 0.95rem; font-weight: 700; color: #e9d5ff; }
    .ts-udash-salary { display: grid; grid-template-columns: minmax(0, 1.6fr) repeat(4, minmax(0, 1fr)); gap: 0.6rem; min-height: 102px; }
    .ts-udash-hero {
        position: relative;
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        overflow: hidden;
        border-radius: 20px;
        color: #fff;
        background: linear-gradient(160deg, #1e1b4b 0%, #4c1d95 55%, #831843 120%);
        box-shadow: 0 8px 22px rgba(76, 29, 149, 0.25);
    }
    .ts-udash-hero svg { display: block; width: 100%; height: auto; max-height: 66px; }
    .ts-udash-hero .goal { position: absolute; left: 12px; top: 6px; font-size: 1.2rem; font-weight: 900; line-height: 1; }
    .ts-udash-hero .goal small { font-size: 0.7rem; }
    .ts-udash-hero .goal span { display: block; font-size: 0.52rem; font-weight: 800; letter-spacing: 0.12em; text-transform: uppercase; opacity: 0.75; }
    .ts-udash-boost {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.25rem 0.6rem;
        background: rgba(255, 255, 255, 0.08);
        border-top: 1px solid rgba(255, 255, 255, 0.12);
        font-size: 0.64rem;
        font-weight: 700;
        line-height: 1.25;
    }
    .ts-udash-boost b {
        flex: none;
        padding: 0.1rem 0.45rem;
        border-radius: 999px;
        background: linear-gradient(90deg, #f59e0b, #ec4899);
        font-size: 0.5rem;
        letter-spacing: 0.1em;
        text-transform: uppercase;
    }
    .ts-udash-pay {
        position: relative;
        min-width: 0;
        border-radius: 20px;
        padding: 0.35rem 0.75rem;
        background: #fff;
        box-shadow: 0 6px 20px rgba(30, 27, 75, 0.07);
    }
    .ts-udash-pay .ico { position: absolute; right: 10px; top: 6px; font-size: 1.05rem; }
    .ts-udash-pay .lbl { font-size: 0.55rem; font-weight: 900; letter-spacing: 0.12em; text-transform: uppercase; color: #8b8aa8; padding-right: 1.3rem; }
    .ts-udash-pay .val { font-size: 1.25rem; font-weight: 900; letter-spacing: -0.03em; line-height: 1.25; color: #1e1b4b; font-variant-numeric: tabular-nums; }
    .ts-udash-pay .sub { font-size: 0.62rem; line-height: 1.3; color: #8b8aa8; }
    .ts-udash-pay.is-current .val { background: linear-gradient(90deg, #7c3aed, #ec4899); -webkit-background-clip: text; background-clip: text; color: transparent; width: fit-content; }
    .ts-udash-pay.is-future { background: linear-gradient(135deg, #6366f1 0%, #a855f7 55%, #ec4899 100%); }
    .ts-udash-pay.is-future .lbl, .ts-udash-pay.is-future .val, .ts-udash-pay.is-future .sub { color: #fff; }
    .ts-udash-pay.is-approved { background: linear-gradient(135deg, #ecfdf5, #d1fae5); }
    .ts-udash-pay.is-approved .lbl, .ts-udash-pay.is-approved .sub { color: #065f46; }
    .ts-udash-pay.is-approved .val { color: #047857; }
    .ts-udash-pay .next {
        display: inline-block;
        margin-top: 0.15rem;
        padding: 0.05rem 0.5rem;
        border-radius: 999px;
        background: linear-gradient(90deg, #059669, #10b981);
        color: #fff;
        font-size: 0.62rem;
        font-weight: 800;
    }

    /* Team list */
    #ts-udash-team { display: flex; flex-direction: column; --accent: #8b5cf6; }
    #ts-udash-juniors-list,
    #ts-udash-juniors-empty { flex: 1 1 0; min-height: 0; overflow: auto; }
    .ts-udash-junior-card {
        display: grid;
        grid-template-columns: 30px minmax(0, 1fr);
        gap: 0.25rem 0.45rem;
        align-items: center;
        background: #f6f5fb;
        border-radius: 14px;
        padding: 0.4rem 0.45rem;
        margin-bottom: 0.35rem;
    }
    .ts-udash-junior-card .ts-udash-junior-avatar {
        width: 30px;
        height: 30px;
        border-radius: 9px;
        object-fit: cover;
        border: 1px solid #e2e8f0;
    }
    .ts-udash-junior-name { font-weight: 900; font-size: 0.8rem; color: #1e1b4b; line-height: 1.2; }
    .ts-udash-junior-des { font-size: 0.66rem; color: #64748b; }
    .ts-udash-junior-pills {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        font-size: 0.64rem;
    }
    .ts-udash-junior-pills .pill {
        padding: 0.05em 0.5em;
        border-radius: 999px;
        font-weight: 700;
        border: 1px solid transparent;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .ts-udash-junior-pills .pill.task { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
    .ts-udash-junior-pills .pill.done { background: #f0fdf4; color: #15803d; border-color: #bbf7d0; }
    .ts-udash-junior-pills .pill.overdue { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
    .ts-udash-junior-pills .pill.score { background: #ede9fe; color: #4338ca; border-color: #ddd6fe; }
    #ts-udash-juniors-empty { text-align: center; font-size: 0.76rem; color: #94a3b8; padding: 0.75rem 0.25rem; }
    #ts-udash-formula-hint { font-size: 0.6rem; color: #94a3b8; padding-top: 0.3rem; }

    @media (max-width: 1199.98px) {
        .ts-udash-salary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ts-udash-hero { grid-column: 1 / -1; }
        #ts-udash-content { grid-template-columns: minmax(0, 1fr); }
        #ts-udash-report .ts-udash-charts { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: none; grid-auto-rows: 160px; }
        #ts-udash-juniors-list, #ts-udash-juniors-empty { flex: 0 0 auto; max-height: 320px; }
    }
    @media (max-width: 767.98px) {
        .ts-udash-charts { grid-template-columns: minmax(0, 1fr); }
        .ts-udash-chart-card.is-wide { grid-column: auto; }
        .ts-udash-panel.is-scores { flex: 1 1 100%; }
        .ts-udash-scores { flex-wrap: wrap; }
    }

    /* KPI button (new magnifier style — matches the other column dots) */
    .kpi-search-icon-btn {
        border: none;
        background: transparent;
        color: #334155;
        padding: 0.15rem 0.35rem;
        cursor: pointer;
        border-radius: 6px;
        transition: background 0.15s ease, color 0.15s ease, transform 0.15s ease;
    }
    .kpi-search-icon-btn:hover {
        background: rgba(15, 23, 42, 0.08);
        color: #0f172a;
        transform: scale(1.1);
    }
    .kpi-search-icon-btn:focus-visible {
        outline: 2px solid #334155;
        outline-offset: 2px;
    }
</style>

<div class="modal fade" id="taskSummaryUserDashboardModal" tabindex="-1" aria-labelledby="ts-udash-user-name" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div id="ts-udash-user-header" class="flex-grow-1 min-w-0">
                    <img id="ts-udash-user-avatar" src="" alt="" />
                    <div class="flex-grow-1 min-w-0">
                        <div id="ts-udash-kicker">PFMS &middot; Performance Report</div>
                        <div id="ts-udash-user-name">User Dashboard</div>
                        <div id="ts-udash-user-meta">
                            <span id="ts-udash-user-des"></span>
                            <span class="ts-udash-role-pill" id="ts-udash-user-role"></span>
                        </div>
                    </div>
                </div>
                <div id="ts-udash-greeting" class="me-auto ms-3"></div>
                <span id="ts-udash-history-status"></span>
                <div class="d-flex" id="ts-udash-range" role="group" aria-label="History range">
                    <button type="button" class="ts-udash-range-btn is-active" data-days="30">30 days</button>
                    <button type="button" class="ts-udash-range-btn" data-days="60">60 days</button>
                    <button type="button" class="ts-udash-range-btn" data-days="90">90 days</button>
                    <button type="button" class="ts-udash-range-btn" data-days="180">180 days</button>
                    <button type="button" class="ts-udash-range-btn" data-days="365">1 year</button>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="ts-udash-loading" class="text-center py-4 d-none">
                    <div class="spinner-border text-secondary" role="status">
                        <span class="visually-hidden">Loading…</span>
                    </div>
                    <p class="text-muted small mt-2 mb-0">Loading dashboard…</p>
                </div>
                <div id="ts-udash-error" class="alert alert-danger d-none" role="alert"></div>

                <div id="ts-udash-content" class="d-none">
                    {{-- Filled by JS: metric tiles, score rings and history charts --}}
                    <div id="ts-udash-report"></div>

                    <div id="ts-udash-team" class="ts-udash-panel">
                        <div class="ts-udash-panel-label" id="ts-udash-juniors-label">
                            Team <span id="ts-udash-juniors-count" class="badge bg-secondary ms-1">0</span>
                        </div>
                        <div id="ts-udash-juniors-list"></div>
                        <div id="ts-udash-juniors-empty" class="d-none">
                            No team members tagged under this user.
                            @if($canEditTags ?? false)
                                <br><small class="text-muted">If they're a Mgr or Director, use the Tags dot in the Role column to assign juniors.</small>
                            @endif
                        </div>
                        <div id="ts-udash-formula-hint">Score = (CL R&amp;R + CL Gen) / 2. It also drives the manager's combined Mgr score.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
