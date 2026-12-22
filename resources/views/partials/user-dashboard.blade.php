{{--
    User Dashboard modal — opened from the KPI column magnifying glass.

    Shows the clicked user's profile + task metrics + scores (R&R, CL R&R,
    CL Gen, CL Mgr) plus everyone tagged under them (via manager_juniors)
    with the same metrics, so it acts as a "what does this person own"
    dashboard scoped by their tags.
--}}

<style>
    /* Full-screen, one-page performance report */
    #taskSummaryUserDashboardModal .modal-content { border: 0; border-radius: 0; background: #eef2f8; }
    #taskSummaryUserDashboardModal .modal-header {
        flex-wrap: wrap;
        gap: 0.75rem;
        padding: 0.55rem 1rem;
        border: 0;
        border-radius: 0;
        color: #fff;
        background:
            radial-gradient(600px 140px at 12% 0%, rgba(45, 212, 191, 0.28), transparent 70%),
            radial-gradient(600px 160px at 85% 0%, rgba(99, 102, 241, 0.32), transparent 70%),
            #0b1220;
    }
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
        box-shadow: 0 0 0 2px rgba(94, 234, 212, 0.7), 0 6px 18px rgba(0, 0, 0, 0.35);
    }
    #ts-udash-kicker {
        font-size: 0.58rem;
        font-weight: 800;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: #5eead4;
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
    .ts-udash-range-btn.is-active { background: #fff; color: #0f172a; }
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
        border: 1px solid #e3e8f2;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        padding: 0.35rem 0.5rem 0.5rem;
        min-width: 0;
    }
    .ts-udash-panel.is-att { --accent: #14b8a6; flex: 0 0 104px; }
    .ts-udash-panel.is-tasks { --accent: #6366f1; flex: 1 1 640px; }
    .ts-udash-panel.is-scores { --accent: #0ea5e9; flex: 0 0 auto; }
    .ts-udash-panel.is-other { --accent: #f59e0b; flex: 1 1 420px; }
    .ts-udash-panel-label {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        margin-bottom: 0.3rem;
        font-size: 0.58rem;
        font-weight: 800;
        letter-spacing: 0.1em;
        text-transform: uppercase;
        color: #64748b;
    }
    .ts-udash-panel-label::before {
        content: "";
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: var(--accent, #64748b);
        box-shadow: 0 0 8px var(--accent, #64748b);
    }

    /* Metric tiles */
    .ts-udash-metrics {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(72px, 1fr));
        gap: 0.35rem;
    }
    .ts-udash-tile {
        position: relative;
        background: linear-gradient(180deg, #fff, #f6f8fc);
        border: 1px solid #e9eef6;
        border-top: 2px solid var(--accent, #cbd5e1);
        border-radius: 10px;
        padding: 0.3rem 0.25rem;
        text-align: center;
        min-width: 0;
    }
    .ts-udash-tile .val {
        font-weight: 800;
        font-size: 1.1rem;
        font-variant-numeric: tabular-nums;
        line-height: 1.2;
        color: #0f172a;
        white-space: nowrap;
    }
    .ts-udash-tile .val small { font-size: 0.6rem; color: #94a3b8; margin-left: 2px; }
    .ts-udash-tile .lbl {
        font-size: 0.56rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .ts-udash-tile.is-done .val { color: #15803d; }
    .ts-udash-tile.is-overdue .val { color: #dc2626; }
    .ts-udash-tile .ts-dar-view-btn {
        position: absolute;
        top: 1px;
        right: 1px;
        width: 15px;
        height: 15px;
        font-size: 9px;
    }

    /* Score rings */
    .ts-udash-scores { display: flex; gap: 0.9rem; }
    .ts-udash-score { display: flex; align-items: center; gap: 0.4rem; }
    .ts-udash-ring {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: conic-gradient(var(--ring) calc(var(--pct) * 1%), #e8edf5 0);
    }
    .ts-udash-ring span {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: #fff;
        font-size: 0.66rem;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }
    .ts-udash-score .lbl {
        max-width: 72px;
        font-size: 0.6rem;
        font-weight: 800;
        line-height: 1.15;
        text-transform: uppercase;
        color: #475569;
    }

    /* Charts fill whatever height is left */
    .ts-udash-charts {
        flex: 1 1 auto;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        grid-template-rows: repeat(2, minmax(170px, 1fr));
        gap: 0.6rem;
    }
    .ts-udash-chart-card {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        overflow: hidden;
        background: #fff;
        border: 1px solid #e3e8f2;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        padding: 0.4rem 0.55rem 0;
    }
    .ts-udash-chart-card.is-wide { grid-column: span 2; }
    .ts-udash-chart-head {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 0.5rem;
        white-space: nowrap;
    }
    .ts-udash-chart-title { font-size: 0.74rem; font-weight: 800; color: #0f172a; }
    .ts-udash-chart-sub {
        font-size: 0.64rem;
        color: #64748b;
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
    }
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

    /* Team list */
    #ts-udash-team { display: flex; flex-direction: column; --accent: #8b5cf6; }
    #ts-udash-juniors-list,
    #ts-udash-juniors-empty { flex: 1 1 0; min-height: 0; overflow: auto; }
    .ts-udash-junior-card {
        display: grid;
        grid-template-columns: 30px minmax(0, 1fr);
        gap: 0.25rem 0.45rem;
        align-items: center;
        border: 1px solid #e9eef6;
        border-radius: 10px;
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
    .ts-udash-junior-name { font-weight: 700; font-size: 0.8rem; color: #0f172a; line-height: 1.2; }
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
    .ts-udash-junior-pills .pill.score { background: #e0e7ff; color: #1e3a8a; border-color: #a5b4fc; }
    #ts-udash-juniors-empty { text-align: center; font-size: 0.76rem; color: #94a3b8; padding: 0.75rem 0.25rem; }
    #ts-udash-formula-hint { font-size: 0.6rem; color: #94a3b8; padding-top: 0.3rem; }

    @media (max-width: 1199.98px) {
        #ts-udash-content { grid-template-columns: minmax(0, 1fr); }
        .ts-udash-charts { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: none; grid-auto-rows: 200px; }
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
                <span id="ts-udash-history-status"></span>
                <div class="d-flex" id="ts-udash-range" role="group" aria-label="History range">
                    <button type="button" class="ts-udash-range-btn is-active" data-days="30">30 days</button>
                    <button type="button" class="ts-udash-range-btn" data-days="60">60 days</button>
                    <button type="button" class="ts-udash-range-btn" data-days="90">90 days</button>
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
