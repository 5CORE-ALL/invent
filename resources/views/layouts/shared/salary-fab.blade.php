{{--
    Floating "Salary" icon, shown on every page for logged-in users.

    Shows the logged-in user's OWN current salary (same figures as the Salary page: Salary PP + Incr from
    their latest payroll month), the future salary the company planned for them, a progress illustration
    (a rocket climbing toward the target) and a motivational message that changes every day.
    The salary is meant to grow by about 500-1000 per month based on performance.

    Only president@5core.com sees the extra "Set future salary" list and can set / clear it for any
    employee (enforced again on the server in SalaryFabController).

      GET  /salary-fab          (own salary; plus employee list for president@5core.com)
      POST /salary-fab/future   (president@5core.com only)

    Hide on a page with: @extends('layouts.vertical', [..., 'hideSalaryFab' => true])
--}}
@auth
@unless($hideSalaryFab ?? false)
<style>
    /* ---------- floating button ---------- */
    #salaryFab {
        /* placed by the shared .fab-dock (layouts/shared/fab-dock.blade.php), not positioned here */
        position: relative; flex: 0 0 auto;
        width: 56px; height: 56px; border-radius: 20px; border: 0; padding: 0;
        background: linear-gradient(135deg, #8b5cf6 0%, #ec4899 60%, #f59e0b 100%); color: #fff;
        display: flex; flex-direction: column; align-items: center; justify-content: center; line-height: 1;
        box-shadow: 0 8px 22px rgba(236, 72, 153, .45), inset 0 1px 0 rgba(255,255,255,.35);
        cursor: pointer; transition: transform .18s ease, box-shadow .18s ease, border-radius .18s ease;
        animation: salBob 3.4s ease-in-out infinite;
    }
    #salaryFab:hover { transform: translateY(-4px) rotate(-4deg) scale(1.05); border-radius: 50%; box-shadow: 0 14px 28px rgba(139, 92, 246, .55); animation: none; }
    #salaryFab i { font-size: 21px; }
    #salaryFab .sal-fab-text { font-size: 8.5px; font-weight: 900; letter-spacing: .1em; margin-top: 2px; }
    #salaryFab::after { content: '✨'; position: absolute; top: -7px; right: -5px; font-size: 14px; animation: salTwinkle 2s ease-in-out infinite; }
    @keyframes salBob { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }
    @keyframes salTwinkle { 0%,100% { opacity: 1; transform: scale(1) rotate(0); } 50% { opacity: .4; transform: scale(.7) rotate(25deg); } }
    @media (max-width: 991.98px) { #salaryFab { width: 50px; height: 50px; border-radius: 18px; } }
    @media (prefers-reduced-motion: reduce) { #salaryFab, #salaryFab::after { animation: none; } }

    /* ---------- modal shell ---------- */
    #salaryFabModal .modal-content { border-radius: 28px; border: 0; overflow: hidden; background: #f6f5fb; box-shadow: 0 30px 80px rgba(76, 29, 149, .35); }
    /* full-height modal */
    #salaryFabModal .modal-dialog { height: 100vh; height: 100dvh; max-height: 100vh; max-height: 100dvh; min-height: 100vh; min-height: 100dvh; margin-top: 0; margin-bottom: 0; }
    #salaryFabModal .modal-content { height: 100%; max-height: 100%; border-radius: 0; }
    #salaryFabModal .modal-body { flex: 1 1 auto; overflow-y: auto; }
    #salaryFabModal .modal-header {
        position: relative; overflow: hidden; border-bottom: 0; color: #fff; padding: 20px 22px 26px;
        background: #1e1b4b;
    }
    #salaryFabModal .modal-header::before, #salaryFabModal .modal-header::after {
        content: ''; position: absolute; border-radius: 50%; filter: blur(34px); opacity: .85; pointer-events: none;
    }
    #salaryFabModal .modal-header::before { width: 220px; height: 220px; left: -50px; top: -90px; background: #8b5cf6; }
    #salaryFabModal .modal-header::after { width: 200px; height: 200px; right: -40px; top: -60px; background: #ec4899; }
    #salaryFabModal .sal-head { position: relative; z-index: 1; flex: 1; min-width: 0; }
    #salaryFabModal .modal-title { font-weight: 900; font-size: 1.35rem; letter-spacing: -.02em; }
    #salaryFabModal .sal-sub { font-size: .85rem; opacity: .85; margin-top: 2px; }
    #salaryFabModal .btn-close { position: relative; z-index: 1; filter: brightness(0) invert(1); opacity: .9; }
    #salaryFabModal .modal-body { padding: 0 18px 8px; margin-top: -14px; position: relative; z-index: 2; }
    #salaryFabModal .modal-footer { border-top: 0; background: transparent; }
    #salaryFabModal .modal-footer .btn { border-radius: 14px; font-weight: 700; padding: 8px 22px; }

    /* ---------- progress hero ---------- */
    #salaryFabModal .sal-hero {
        position: relative; border-radius: 24px; overflow: hidden; color: #fff;
        background: linear-gradient(160deg, #1e1b4b 0%, #4c1d95 55%, #831843 120%);
        box-shadow: 0 14px 34px rgba(76, 29, 149, .3);
    }
    #salaryFabModal .sal-hero svg { display: block; width: 100%; height: auto; }
    #salaryFabModal .sal-hero { width: 100%; max-width: none; }
    #salaryFabModal .sal-hero svg { max-height: 190px; }
    #salaryFabModal .sal-hero .sal-daily { padding: 10px 18px 12px; }
    #salaryFabModal .sal-hero .sal-pct { font-size: 1.7rem; }
    #salaryFabModal .sal-hero-top { position: absolute; left: 16px; top: 14px; z-index: 2; }
    #salaryFabModal .sal-pct { font-size: 2.3rem; font-weight: 900; letter-spacing: -.03em; line-height: 1; }
    #salaryFabModal .sal-pct small { font-size: 1rem; font-weight: 800; opacity: .8; }
    #salaryFabModal .sal-pct-label { font-size: .7rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; opacity: .75; margin-top: 4px; }
    #salaryFabModal .sal-star { animation: salTwinkle 2.6s ease-in-out infinite; transform-box: fill-box; transform-origin: center; }
    #salaryFabModal .sal-daily {
        margin: 0; padding: 14px 18px 16px; display: flex; gap: 12px; align-items: flex-start;
        background: rgba(255,255,255,.08); border-top: 1px solid rgba(255,255,255,.12); backdrop-filter: blur(6px);
    }
    #salaryFabModal .sal-daily-emoji { font-size: 1.8rem; line-height: 1; }
    #salaryFabModal .sal-daily-tag { display: inline-block; font-size: .62rem; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; padding: 2px 8px; border-radius: 999px; background: linear-gradient(90deg, #f59e0b, #ec4899); margin-bottom: 4px; }
    #salaryFabModal .sal-daily-text { font-size: .95rem; font-weight: 700; line-height: 1.35; }

    /* ---------- stat cards ---------- */
    #salaryFabModal .sal-cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-top: 14px; }
    @media (max-width: 767.98px) { #salaryFabModal .sal-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 419.98px) { #salaryFabModal .sal-cards { grid-template-columns: minmax(0, 1fr); } }
    /* Incentive tile lives in the cards row (after the increment card): same height, compact so it fits one line */
    #salaryFabModal .sal-cards .sal-tile { border-radius: 22px; padding: 14px 14px; gap: 10px; min-width: 0; }
    #salaryFabModal .sal-cards .sal-tile .sal-badge-num { width: 44px; height: 44px; border-radius: 14px; font-size: 1.3rem; }
    #salaryFabModal .sal-cards .sal-card-value { font-size: 1.75rem; }
    #salaryFabModal .sal-cards .sal-tile .sal-tile-main { font-size: 1rem; overflow-wrap: anywhere; }
    #salaryFabModal .sal-card { position: relative; border-radius: 22px; padding: 16px 18px; background: #fff; box-shadow: 0 6px 20px rgba(30, 27, 75, .07); overflow: hidden; }
    #salaryFabModal .sal-card.future { color: #fff; background: linear-gradient(135deg, #6366f1 0%, #a855f7 55%, #ec4899 100%); box-shadow: 0 10px 26px rgba(168, 85, 247, .35); }
    #salaryFabModal .sal-card.future::after { content: '🔮'; position: absolute; right: 12px; top: 8px; font-size: 1.6rem; opacity: .9; }
    #salaryFabModal .sal-card.current::after { content: '💸'; position: absolute; right: 12px; top: 8px; font-size: 1.6rem; }
    #salaryFabModal .sal-card.nextincr::after { content: '🎁'; position: absolute; right: 12px; top: 8px; font-size: 1.6rem; }
    #salaryFabModal .sal-card.nextincr .sal-card-value { color: #94a3b8; }
    #salaryFabModal .sal-card.nextincr.approved { background: linear-gradient(135deg, #ecfdf5, #d1fae5); box-shadow: 0 8px 22px rgba(16, 185, 129, .22); }
    #salaryFabModal .sal-card.nextincr.approved .sal-card-value { color: #047857; }
    #salaryFabModal .sal-next-badge { display: inline-block; margin-top: 8px; padding: 4px 12px; border-radius: 999px; font-size: .78rem; font-weight: 800; color: #fff; background: linear-gradient(90deg, #059669, #10b981); box-shadow: 0 4px 10px rgba(16, 185, 129, .3); font-variant-numeric: tabular-nums; }
    #salaryFabModal .sal-next-note { margin-top: 6px; font-size: .7rem; font-weight: 700; font-style: italic; color: #065f46; opacity: .85; }
    #salaryFabModal .sal-card.nextincr.approved .sal-card-label,
    #salaryFabModal .sal-card.nextincr.approved .sal-card-sub { color: #065f46; }
    #salaryFabModal .sal-next-pill { display: inline-block; margin-top: 4px; font-size: .68rem; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: #d1fae5; color: #047857; }
    #salaryFabModal .sal-card-label { font-size: .68rem; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; color: #8b8aa8; }
    #salaryFabModal .sal-card.future .sal-card-label { color: rgba(255,255,255,.8); }
    #salaryFabModal .sal-card-value { font-size: 2rem; font-weight: 900; letter-spacing: -.03em; line-height: 1.2; font-variant-numeric: tabular-nums; color: #1e1b4b; margin: 4px 0; }
    #salaryFabModal .sal-card.current .sal-card-value { background: linear-gradient(90deg, #7c3aed, #ec4899); -webkit-background-clip: text; background-clip: text; color: transparent; }
    #salaryFabModal .sal-card.future .sal-card-value { color: #fff; }
    #salaryFabModal .sal-card-sub { font-size: .74rem; color: #8b8aa8; }
    #salaryFabModal .sal-card.future .sal-card-sub { color: rgba(255,255,255,.82); }

    /* performance tiles: DAR % + overdue */
    #salaryFabModal .sal-perf { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 12px; }
    #salaryFabModal button.sal-tile { border: 0; width: 100%; text-align: left; cursor: pointer; transition: transform .15s ease, box-shadow .15s ease; }
    #salaryFabModal a.sal-tile { text-decoration: none; color: inherit; transition: transform .15s ease, box-shadow .15s ease; }
    #salaryFabModal a.sal-tile:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(30, 27, 75, .14); }
    #salaryFabModal .sal-badge-num.inc { font-size: 1.7rem; background: linear-gradient(135deg, #fbbf24, #f59e0b); color: #fff; box-shadow: 0 6px 14px rgba(245, 158, 11, .35); }
    #salaryFabModal .sal-badge-num.kpi { font-size: 1.7rem; background: linear-gradient(135deg, #38bdf8, #6366f1); color: #fff; box-shadow: 0 6px 14px rgba(99, 102, 241, .35); }
    #salaryFabModal .sal-badge-num.kpi.none { background: #f1f5f9; color: #94a3b8; box-shadow: none; }
    /* Team Monitoring tile: current-month working hours, opens the user's own Team Monitoring page */
    #salaryFabModal .sal-badge-num.mon { font-size: 1.6rem; background: linear-gradient(135deg, #14b8a6, #0ea5e9); color: #fff; box-shadow: 0 6px 14px rgba(14, 165, 233, .35); }
    #salaryFabModal .sal-badge-num.mon.none { background: #f1f5f9; color: #94a3b8; box-shadow: none; }
    #salaryFabModal .sal-tile-go { margin-left: auto; align-self: flex-start; font-size: 1.1rem; color: #8b8aa8; }
    #salaryFabModal .sal-si-list { display: grid; gap: 8px; }
    #salaryFabModal .sal-si-item { border: 1px solid #fecaca; background: #fff7f7; border-radius: 16px; padding: 10px 14px; }
    #salaryFabModal .sal-si-issue { font-size: .9rem; font-weight: 900; color: #991b1b; }
    #salaryFabModal .sal-si-lbl { font-size: .62rem; font-weight: 900; letter-spacing: .1em; text-transform: uppercase; color: #8b8aa8; margin-top: 6px; }
    #salaryFabModal .sal-si-txt { font-size: .82rem; color: #1e1b4b; white-space: pre-wrap; }
    #salaryFabModal .sal-si-meta { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; font-size: .68rem; color: #8b8aa8; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-si-item { background: #2a1f2f; border-color: #5b2a3a; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-si-issue { color: #fca5a5; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-si-txt { color: #f1efff; }
    #salaryFabModal .sal-kpi-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; }
    #salaryFabModal .sal-kpi-card { border: 1px solid #ece9f8; border-radius: 16px; padding: 10px 12px; }
    #salaryFabModal .sal-kpi-page { font-size: .62rem; font-weight: 900; letter-spacing: .1em; text-transform: uppercase; color: #8b8aa8; }
    #salaryFabModal .sal-kpi-field { font-size: .82rem; font-weight: 800; color: #1e1b4b; }
    #salaryFabModal .sal-kpi-val { font-size: 1.35rem; font-weight: 900; color: #4338ca; }
    #salaryFabModal .sal-kpi-time { font-size: .62rem; color: #8b8aa8; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-kpi-card { border-color: #34305f; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-kpi-field { color: #f1efff; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-kpi-val { color: #a5b4fc; }
    #salaryFabModal .sal-badge-num.inc.none { background: #f1f5f9; color: #94a3b8; box-shadow: none; }
    #salaryFabModal button.sal-tile:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(30, 27, 75, .14); }
    #salaryFabModal .sal-si { position: relative; flex: none; width: 62px; height: 62px; border-radius: 20px; display: grid; place-items: center;
        font-size: 1.35rem; font-weight: 900; letter-spacing: .02em; color: #fff; background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 6px 14px rgba(5, 150, 105, .35); }
    #salaryFabModal .sal-si.has { background: linear-gradient(135deg, #f43f5e, #dc2626); box-shadow: 0 6px 14px rgba(220, 38, 38, .38); }
    #salaryFabModal .sal-si-count { position: absolute; top: -7px; right: -7px; min-width: 24px; height: 24px; padding: 0 6px; border-radius: 999px; display: grid; place-items: center;
        background: #fff; color: #dc2626; font-size: .78rem; font-weight: 900; box-shadow: 0 3px 8px rgba(0,0,0,.2); font-variant-numeric: tabular-nums; }
    #salaryFabModal .sal-si:not(.has) .sal-si-count { color: #059669; }
    #salaryFabModal .sal-tile { background: #fff; border-radius: 20px; padding: 14px 16px; box-shadow: 0 6px 20px rgba(30, 27, 75, .07); display: flex; align-items: center; gap: 14px; }
    #salaryFabModal .sal-ring { --p: 0; --c: #ef4444; flex: none; width: 62px; height: 62px; border-radius: 50%; display: grid; place-items: center;
        background: conic-gradient(var(--c) calc(var(--p) * 1%), #ede9fe 0); position: relative; }
    #salaryFabModal .sal-ring::before { content: ''; position: absolute; inset: 7px; border-radius: 50%; background: #fff; }
    #salaryFabModal .sal-ring span { position: relative; font-weight: 900; font-size: .9rem; color: #1e1b4b; }
    #salaryFabModal .sal-ring.high { --c: #10b981; } #salaryFabModal .sal-ring.mid { --c: #f59e0b; } #salaryFabModal .sal-ring.low { --c: #ef4444; }
    #salaryFabModal .sal-badge-num { flex: none; width: 62px; height: 62px; border-radius: 20px; display: grid; place-items: center; font-size: 1.7rem; font-weight: 900; font-variant-numeric: tabular-nums; }
    #salaryFabModal .sal-badge-num.tat { font-size: 1.3rem; }
    #salaryFabModal .sal-tile-rel { position: relative; }
    /* history dot: same red dot as the Task Summary / Penalty history dots */
    #salaryFabModal .sal-hist-dot { position: absolute; top: 12px; right: 12px; width: 14px; height: 14px; border-radius: 50%; border: 0; padding: 0; cursor: pointer;
        background: #dc2626; box-shadow: 0 0 0 3px rgba(220, 38, 38, .2); transition: transform .15s ease; }
    #salaryFabModal .sal-hist-dot:hover { transform: scale(1.3); }
    #salaryFabModal .sal-hist-dot:focus-visible { outline: 3px solid #8b5cf6; outline-offset: 2px; }
    #salaryFabModal .sal-chart { margin-top: 12px; background: #fff; border-radius: 22px; padding: 14px 14px 6px; box-shadow: 0 8px 22px rgba(30, 27, 75, .08); }
    #salaryFabModal .sal-chart-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    #salaryFabModal .sal-chart-title { font-weight: 900; font-size: .88rem; color: #1e1b4b; flex: 1; min-width: 150px; }
    #salaryFabModal .sal-chart-title small { display: block; font-weight: 600; color: #8b8aa8; font-size: .7rem; }
    #salaryFabModal .sal-chart select { width: 92px; border-radius: 10px; }
    #salaryFabModal .sal-chart-x { border: 0; background: #f1effa; border-radius: 10px; width: 30px; height: 30px; font-size: 1.1rem; line-height: 1; color: #6b6a86; }
    #salaryFabModal .sal-chart-empty { text-align: center; padding: 28px 10px; color: #8b8aa8; font-size: .85rem; }
    #salaryFabModal .sal-inc-item { border: 1px solid #ece9f8; border-radius: 16px; padding: 10px 12px; margin-top: 8px; }
    #salaryFabModal .sal-inc-top { display: flex; align-items: center; gap: 8px; }
    #salaryFabModal .sal-inc-title { flex: 1; font-weight: 800; font-size: .88rem; color: #1e1b4b; }
    #salaryFabModal .sal-inc-amt { font-weight: 900; font-size: .95rem; color: #b45309; background: #fef3c7; border-radius: 999px; padding: 2px 10px; }
    #salaryFabModal .sal-inc-body { font-size: .78rem; color: #55537a; margin-top: 4px; white-space: pre-line; }
    #salaryFabModal .sal-inc-meta { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; font-size: .7rem; font-weight: 700; }
    #salaryFabModal .sal-inc-pill { border-radius: 999px; padding: 2px 9px; background: #f1effa; color: #6b6a86; }
    #salaryFabModal .sal-inc-pill.ok { background: #d1fae5; color: #047857; }
    #salaryFabModal .sal-inc-pill.warn { background: #fef3c7; color: #b45309; }
    #salaryFabModal .sal-inc-pill.bad { background: #fee2e2; color: #b91c1c; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-inc-item { border-color: #34305f; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-inc-title { color: #f1efff; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-inc-body { color: #c9c6ea; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-chart { background: #1f1c3d; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-chart-title { color: #f1efff; }
    #salaryFabModal .sal-badge-num.zero { background: #d1fae5; color: #047857; }
    #salaryFabModal .sal-badge-num.some { background: #fef3c7; color: #b45309; }
    #salaryFabModal .sal-badge-num.many { background: #fee2e2; color: #b91c1c; }
    #salaryFabModal .sal-tile-label { font-size: .68rem; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; color: #8b8aa8; }
    #salaryFabModal .sal-tile-main { font-size: 1.05rem; font-weight: 900; color: #1e1b4b; line-height: 1.2; }
    #salaryFabModal .sal-tile-sub { font-size: .74rem; color: #8b8aa8; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-tile { background: #1f1c3d; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-ring::before { background: #1f1c3d; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-ring span,
    html[data-bs-theme="dark"] #salaryFabModal .sal-tile-main { color: #f1efff; }
    #salaryFabModal .sal-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    #salaryFabModal .sal-chip { font-size: .76rem; font-weight: 800; padding: 6px 12px; border-radius: 999px; background: #fff; color: #4c1d95; box-shadow: 0 3px 10px rgba(30, 27, 75, .06); }
    #salaryFabModal .sal-chip.hot { background: #fff1f7; color: #be185d; }
    #salaryFabModal .sal-chip.ok { background: #ecfdf5; color: #047857; }

    /* ---------- president editor ---------- */
    #salaryFabModal .sal-setter { margin-top: 22px; }
    #salaryFabModal .sal-section-label { font-size: .72rem; font-weight: 900; text-transform: uppercase; letter-spacing: .12em; color: #6d28d9; margin: 0 0 10px; }
    #salaryFabModal .sal-search { border-radius: 14px; border: 2px solid transparent; background: #fff; box-shadow: 0 4px 14px rgba(30,27,75,.06); padding: 9px 14px; }
    #salaryFabModal .sal-search:focus { border-color: #a78bfa; box-shadow: 0 0 0 4px rgba(167, 139, 250, .25); }
    #salaryFabModal .sal-list { max-height: 330px; overflow-y: auto; margin-top: 10px; padding: 2px 4px 4px 2px; display: flex; flex-direction: column; gap: 8px; }
    #salaryFabModal .sal-row { display: flex; align-items: center; gap: 12px; background: #fff; border-radius: 18px; padding: 10px 12px; box-shadow: 0 3px 10px rgba(30,27,75,.05); flex-wrap: wrap; }
    #salaryFabModal .sal-avatar { width: 40px; height: 40px; border-radius: 14px; flex: none; display: grid; place-items: center; color: #fff; font-weight: 900; font-size: .95rem; }
    #salaryFabModal .sal-row-main { flex: 1 1 130px; min-width: 0; }
    #salaryFabModal .sal-row-name { font-weight: 800; color: #1e1b4b; font-size: .9rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #salaryFabModal .sal-row-cur { font-size: .75rem; color: #8b8aa8; font-variant-numeric: tabular-nums; }
    #salaryFabModal .sal-mini { height: 5px; border-radius: 99px; background: #ede9fe; margin-top: 5px; overflow: hidden; }
    #salaryFabModal .sal-mini > i { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #8b5cf6, #ec4899); transition: width .6s ease; }
    #salaryFabModal .sal-row-edit { display: flex; align-items: center; gap: 8px; margin-left: auto; }
    #salaryFabModal .sal-amt { display: flex; align-items: center; background: #f3f0ff; border-radius: 12px; padding: 0 10px; }
    #salaryFabModal .sal-amt span { font-size: .75rem; font-weight: 800; color: #7c3aed; white-space: nowrap; }
    #salaryFabModal .sal-amt input { width: 92px; border: 0; background: transparent; text-align: right; font-weight: 800; color: #1e1b4b; padding: 8px 4px; outline: none; font-variant-numeric: tabular-nums; }
    #salaryFabModal .sal-amt:focus-within { box-shadow: 0 0 0 3px rgba(167, 139, 250, .4); }
    #salaryFabModal .sal-save { border: 0; border-radius: 12px; padding: 8px 14px; font-weight: 800; font-size: .8rem; color: #fff; background: linear-gradient(135deg, #8b5cf6, #ec4899); transition: transform .12s ease, opacity .12s ease; }
    #salaryFabModal .sal-save:hover { transform: scale(1.05); }
    #salaryFabModal .sal-save:disabled { opacity: .55; transform: none; }
    #salaryFabModal .sal-saved { font-size: .72rem; font-weight: 800; color: #059669; min-width: 48px; }
    /* saved confirmation: row, amount box and button turn green */
    #salaryFabModal .sal-row.is-saved { background: #dcfce7; box-shadow: 0 0 0 2px #22c55e, 0 6px 16px rgba(34, 197, 94, .3); animation: salSavedPop .5s ease; }
    #salaryFabModal .sal-row.is-saved .sal-amt { background: #bbf7d0; box-shadow: 0 0 0 2px #22c55e; }
    #salaryFabModal .sal-row.is-saved .sal-amt span,
    #salaryFabModal .sal-row.is-saved .sal-amt input { color: #166534; }
    #salaryFabModal .sal-row.is-saved .sal-save { background: linear-gradient(135deg, #22c55e, #16a34a); }
    #salaryFabModal .sal-row.is-saved .sal-row-name { color: #166534; }
    @keyframes salSavedPop { 0% { transform: scale(.98); } 60% { transform: scale(1.015); } 100% { transform: scale(1); } }
    html[data-bs-theme="dark"] #salaryFabModal .sal-row.is-saved { background: #14532d; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-row.is-saved .sal-amt { background: #166534; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-row.is-saved .sal-amt span,
    html[data-bs-theme="dark"] #salaryFabModal .sal-row.is-saved .sal-amt input,
    html[data-bs-theme="dark"] #salaryFabModal .sal-row.is-saved .sal-row-name { color: #dcfce7; }
    #salaryFabModal .sal-hint-small { font-size: .74rem; color: #8b8aa8; margin-top: 8px; }
    #salaryFabModal .sal-hidden { display: none !important; }
    #salaryFabModal .sal-error { border-radius: 14px; font-size: .85rem; margin-bottom: 10px; }

    /* ---------- dark theme ---------- */
    html[data-bs-theme="dark"] #salaryFabModal .modal-content { background: #14122b; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-card:not(.future),
    html[data-bs-theme="dark"] #salaryFabModal .sal-row,
    html[data-bs-theme="dark"] #salaryFabModal .sal-chip:not(.hot):not(.ok),
    html[data-bs-theme="dark"] #salaryFabModal .sal-search { background: #1f1c3d; color: #e9e7ff; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-row-name,
    html[data-bs-theme="dark"] #salaryFabModal .sal-amt input { color: #f1efff; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-amt { background: #2a2650; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-chip { color: #c4b5fd; }
    html[data-bs-theme="dark"] #salaryFabModal .sal-section-label { color: #c4b5fd; }

    @media (max-width: 575.98px) {
        #salaryFabModal .modal-content { border-radius: 0; }
        #salaryFabModal .sal-row-edit { width: 100%; margin-left: 0; }
        #salaryFabModal .sal-amt { flex: 1; }
        #salaryFabModal .sal-amt input { width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) { #salaryFabModal .sal-star { animation: none; } }
</style>

@push('fab-dock')
<button type="button" id="salaryFab" data-bs-toggle="modal" data-bs-target="#salaryFabModal" title="My salary" aria-label="Open my salary">
    <i class="ri-wallet-3-line" aria-hidden="true"></i>
    <span class="sal-fab-text">SALARY</span>
</button>
@endpush

<div class="modal fade" id="salaryFabModal" tabindex="-1" aria-hidden="true" aria-labelledby="salaryFabTitle">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <div class="sal-head">
                    <h5 class="modal-title mb-0" id="salaryFabTitle">My Salary 💰</h5>
                    <div class="sal-sub" id="salGreeting">loading your glow-up…</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 sal-error sal-hidden" id="salError" role="alert"></div>

                {{-- Progress illustration + daily message --}}
                <div class="sal-hero">
                    <div class="sal-hero-top">
                        <div class="sal-pct"><span id="salPct">0</span><small>%</small></div>
                        <div class="sal-pct-label" id="salPctLabel">to your goal</div>
                    </div>
                    <svg viewBox="0 0 800 150" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Progress toward your future salary" id="salSvg">
                        <defs>
                            <linearGradient id="salTrail" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0" stop-color="#22d3ee"/><stop offset=".5" stop-color="#a78bfa"/><stop offset="1" stop-color="#f472b6"/>
                            </linearGradient>
                            <radialGradient id="salMoon" cx=".35" cy=".35" r=".8">
                                <stop offset="0" stop-color="#fff7d6"/><stop offset="1" stop-color="#fbbf24"/>
                            </radialGradient>
                            <filter id="salGlow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="3.2" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
                        </defs>
                        {{-- sky --}}
                        <circle cx="748" cy="34" r="14" fill="url(#salMoon)" opacity=".9"/>
                        <circle cx="120" cy="34" r="1.6" fill="#fff" class="sal-star"/>
                        <circle cx="262" cy="20" r="1.2" fill="#fff" class="sal-star" style="animation-delay:.6s"/>
                        <circle cx="452" cy="30" r="1.8" fill="#fff" class="sal-star" style="animation-delay:1.2s"/>
                        <circle cx="610" cy="16" r="1.2" fill="#fff" class="sal-star" style="animation-delay:.3s"/>
                        <circle cx="70" cy="84" r="1.2" fill="#fff" class="sal-star" style="animation-delay:1.8s"/>
                        <circle cx="340" cy="60" r="1.1" fill="#fff" class="sal-star" style="animation-delay:.9s"/>
                        {{-- hills --}}
                        <path d="M0 150 L0 122 Q140 98 280 118 T580 106 T800 116 L800 150 Z" fill="#2e1065" opacity=".75"/>
                        <path d="M0 150 L0 134 Q180 120 380 132 T800 128 L800 150 Z" fill="#1e1b4b" opacity=".9"/>
                        {{-- track + progress trail --}}
                        <path id="salTrack" d="M44 122 C 200 128, 290 60, 430 70 S 650 30, 748 38" fill="none" stroke="rgba(255,255,255,.22)" stroke-width="4" stroke-linecap="round" stroke-dasharray="1 10"/>
                        <path id="salTrail2" d="M44 122 C 200 128, 290 60, 430 70 S 650 30, 748 38" fill="none" stroke="url(#salTrail)" stroke-width="5" stroke-linecap="round" filter="url(#salGlow)"/>
                        {{-- milestones --}}
                        <g id="salMiles"></g>
                        {{-- start + goal --}}
                        <text x="44" y="144" font-size="9" font-weight="800" fill="rgba(255,255,255,.65)" text-anchor="middle" id="salStartLbl">START</text>
                        <g transform="translate(748 38)"><line x1="0" y1="0" x2="0" y2="-20" stroke="#fff" stroke-width="2" stroke-linecap="round"/><path d="M0 -20 L14 -16 L0 -11 Z" fill="#f472b6"/></g>
                        <text x="748" y="56" font-size="9" font-weight="800" fill="rgba(255,255,255,.8)" text-anchor="middle">GOAL</text>
                        {{-- rocket --}}
                        <g id="salRocket" transform="translate(44 122)"><text id="salRocketTxt" font-size="22" text-anchor="middle" dominant-baseline="central">🚀</text></g>
                    </svg>
                    <p class="sal-daily">
                        <span class="sal-daily-emoji" id="salDailyEmoji">✨</span>
                        <span><span class="sal-daily-tag">daily boost</span><br><span class="sal-daily-text" id="salDailyText"></span></span>
                    </p>
                </div>

                <div class="sal-cards" id="salCards"></div>
                <div class="sal-perf" id="salPerf"></div>

                {{-- TAT history graph (opened from the red dot on the TAT badge) --}}
                <div class="sal-chart sal-hidden" id="salTatChart">
                    <div class="sal-chart-head">
                        <div class="sal-chart-title" id="salChartTitle">TAT · task accomplished time<small>Rolling last 30 days average (days), one point per day</small></div>
                        <select class="form-select form-select-sm" id="salTatDays" aria-label="Days">
                            <option value="30">30 days</option><option value="60" selected>60 days</option><option value="90">90 days</option>
                        </select>
                        <button type="button" class="sal-chart-x" id="salTatClose" aria-label="Close graph">&times;</button>
                    </div>
                    <div id="salTatMount" style="min-height:260px"></div>
                    <div class="sal-chart-empty sal-hidden" id="salTatEmpty"></div>
                </div>
                {{-- Incentive details (opened from the Incentive tile) --}}
                <div class="sal-chart sal-hidden" id="salIncPanel">
                    <div class="sal-chart-head">
                        <div class="sal-chart-title">💰 My incentives<small id="salIncSub">Your active incentives and their cutoff dates</small></div>
                        <a class="btn btn-sm btn-light" href="{{ route('incentives.index') }}" title="Claim or request a date extension on the Incentives page">Open full page</a>
                        <button type="button" class="sal-chart-x" id="salIncClose" aria-label="Close incentives">&times;</button>
                    </div>
                    <div id="salIncBody" style="padding:8px 0 10px"></div>
                </div>
                {{-- KPI badges (opened from the KPI tile) --}}
                <div class="sal-chart sal-hidden" id="salKpiPanel">
                    <div class="sal-chart-head">
                        <div class="sal-chart-title">📊 My KPI badges<small>Live values of the badges you picked (up to 5)</small></div>
                        <button type="button" class="btn btn-sm btn-light" id="salKpiManage" title="Add or remove KPI badges">Manage badges</button>
                        <button type="button" class="sal-chart-x" id="salKpiClose" aria-label="Close KPI">&times;</button>
                    </div>
                    <div id="salKpiBody" style="padding:8px 0 10px"></div>
                </div>
                {{-- Scope of Improvement points (opened from the SI tile) --}}
                <div class="sal-chart sal-hidden" id="salSiPanel">
                    <div class="sal-chart-head">
                        <div class="sal-chart-title">🛠️ My Scope of Improvement<small>What was filed against you, with the root cause and the fix</small></div>
                        <button type="button" class="btn btn-sm btn-success" id="salSiAdd" title="Add a Scope of Improvement point (opens the form)">+ Add Scope of Improvement</button>
                        <a class="btn btn-sm btn-light" href="{{ route('scope-of-improvement.index') }}" title="Open the full Scope of Improvement page">Open full page</a>
                        <button type="button" class="sal-chart-x" id="salSiClose" aria-label="Close Scope of Improvement">&times;</button>
                    </div>
                    <div id="salSiBody" style="padding:8px 0 10px"></div>
                </div>
                <div class="sal-chips" id="salChips"></div>

                {{-- president@5core.com only --}}
                <div class="sal-setter sal-hidden" id="salSetter">
                    <div class="sal-section-label">👑 Set future salary · president only</div>
                    <input type="search" class="form-control sal-search" id="salSearch" placeholder="Search employee…" autocomplete="off">
                    <div class="sal-list" id="salRows"></div>
                    <div class="sal-hint-small">Leave the amount empty and tap Save to clear it. Employees see their future salary read-only, and progress is measured from the salary at the time you first set it.</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        if (window.self !== window.top) { // never inside an embedded iframe
            var f = document.getElementById('salaryFab'); if (f) f.remove();
            return;
        }
        var URL_SHOW = @json(route('salaryFab.show'));
        var URL_SET = @json(route('salaryFab.setFuture'));
        var CSRF = @json(csrf_token());

        var modalEl = document.getElementById('salaryFabModal');
        var $ = function (id) { return document.getElementById(id); };
        var state = { me: null, employees: [], isSetter: false, stepMin: 500, stepMax: 1000 };
        var NS = 'http://www.w3.org/2000/svg';
        var anim = null;

        // One message per day (changes at local midnight, cycles through the whole list).
        var DAILY = [
            ['🚀', 'Small steps every day add up to a big raise. Keep climbing.'],
            ['🔥', 'Your effort today is next month\'s increment. Main character energy only.'],
            ['💎', 'Pressure makes diamonds, and diamonds get paid. Shine today.'],
            ['⚡', 'Do the work nobody sees. The results will be loud.'],
            ['🌱', 'Growth is quiet until it isn\'t. Keep watering your skills.'],
            ['🏆', 'Be so good they can\'t ignore your numbers.'],
            ['🎯', 'One focused hour beats five distracted ones. Lock in.'],
            ['💪', 'You\'re not behind, you\'re building. Stay consistent.'],
            ['✨', 'Performance is the plot twist that pays. Make it count.'],
            ['📈', 'Every ₹500 up starts with one great day. Make today that day.'],
            ['🧠', 'Learn one new thing today. Skills compound faster than salary.'],
            ['🌟', 'Your future salary is just a few great months away.'],
            ['🦾', 'Hard days build the best raises. Don\'t skip this one.'],
            ['🎧', 'Put on your playlist, get in the zone, and cook.'],
            ['🏁', 'Finish what you start. Closed tasks are the real flex.'],
            ['🌈', 'Bad day? Fine. Do one good thing anyway. Momentum is real.'],
            ['🛠️', 'Be the person people go to when it needs to get done.'],
            ['🧗', 'The climb is the flex. Enjoy the view from every step.'],
            ['🎉', 'Celebrate small wins, they\'re the receipts of your progress.'],
            ['🔑', 'Consistency is the cheat code. No shortcuts needed.'],
            ['🤝', 'Help a teammate win today. Good vibes get noticed.'],
            ['⏰', 'Show up on time, deliver on time, level up on time.'],
            ['💡', 'Bring one idea today that makes work better for everyone.'],
            ['🥇', 'Don\'t compare. Just beat yesterday\'s you.'],
            ['🌊', 'Ride the wave of momentum, don\'t wait for motivation.'],
            ['🧩', 'Quality over speed, then speed over excuses.'],
            ['💫', 'You\'re closer to your goal than you were this morning.'],
            ['🔭', 'Keep your eyes on the future salary and your hands on today\'s tasks.'],
            ['🍀', 'Luck is preparation meeting performance. Prep up.'],
            ['🛡️', 'Own your mistakes, fix them fast, and keep leveling.'],
            ['🌅', 'New day, fresh run. Make it your best one yet.']
        ];
        function dailyIndex() {
            var d = new Date();
            var dayNum = Math.floor(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / 86400000);
            return dayNum % DAILY.length;
        }
        // Today's line, also shown in the Task Summary "Summ" popup.
        window.salaryDailyBoost = function () { return DAILY[dailyIndex()]; };

        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
        function money(n, cur) {
            if (n === null || n === undefined || isNaN(Number(n))) return '—';
            cur = cur || { prefix: '₹', locale: 'en-IN' };
            return cur.prefix + Number(n).toLocaleString(cur.locale, { maximumFractionDigits: 0 });
        }
        function showError(msg) { var e = $('salError'); e.textContent = msg || ''; e.classList.toggle('sal-hidden', !msg); }
        function firstError(data) {
            if (data && data.errors) { var k = Object.keys(data.errors)[0]; return data.errors[k][0]; }
            return (data && data.message) || 'Something went wrong. Please try again.';
        }
        function call(method, url, body) {
            return fetch(url, {
                method: method, credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: body ? JSON.stringify(body) : undefined
            }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, data: j }; }); });
        }
        function colorFor(name) {
            var palette = [['#8b5cf6', '#6366f1'], ['#ec4899', '#f43f5e'], ['#06b6d4', '#3b82f6'], ['#f59e0b', '#ef4444'], ['#10b981', '#06b6d4'], ['#a855f7', '#ec4899']];
            var h = 0, s = String(name || '?');
            for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) >>> 0;
            var p = palette[h % palette.length];
            return 'linear-gradient(135deg,' + p[0] + ',' + p[1] + ')';
        }

        // ---------- progress illustration ----------
        function placeRocket(trailLen, track, frac) {
            var len = trailLen * frac;
            var p = track.getPointAtLength(len);
            var p2 = track.getPointAtLength(Math.min(trailLen, len + 2));
            var p1 = track.getPointAtLength(Math.max(0, len - 2));
            // 🚀 points up-right (-45deg on screen); rotate it to follow the path
            var ang = Math.atan2(p2.y - p1.y, p2.x - p1.x) * 180 / Math.PI + 45;
            $('salRocket').setAttribute('transform', 'translate(' + p.x.toFixed(1) + ' ' + (p.y - 6).toFixed(1) + ')');
            $('salRocketTxt').setAttribute('transform', 'rotate(' + ang.toFixed(1) + ')');
            $('salTrail2').style.strokeDashoffset = String(trailLen - len);
        }
        function renderMilestones(track, trailLen, frac) {
            var g = $('salMiles'); g.innerHTML = '';
            [0.25, 0.5, 0.75].forEach(function (m) {
                var p = track.getPointAtLength(trailLen * m);
                var c = document.createElementNS(NS, 'circle');
                c.setAttribute('cx', p.x); c.setAttribute('cy', p.y); c.setAttribute('r', 4.5);
                c.setAttribute('fill', frac >= m ? '#fde68a' : '#312e81');
                c.setAttribute('stroke', 'rgba(255,255,255,.7)'); c.setAttribute('stroke-width', 1.5);
                g.appendChild(c);
            });
        }
        function renderProgress() {
            var m = state.me, track = $('salTrack'), trail = $('salTrail2');
            var trailLen = track.getTotalLength();
            trail.style.strokeDasharray = trailLen + ' ' + trailLen;
            var pct = (m && m.progress !== null && m.progress !== undefined) ? Number(m.progress) : 0;
            var target = Math.max(0, Math.min(100, pct)) / 100;
            // keep the rocket visible on the path even at 0%
            var visual = target === 0 ? 0.02 : target;

            renderMilestones(track, trailLen, target);
            $('salPctLabel').textContent = (m && m.future_salary !== null)
                ? (target >= 1 ? 'goal reached 🎉' : 'to your goal')
                : 'goal coming soon';

            if (anim) cancelAnimationFrame(anim);
            var t0 = null, dur = 1300, from = 0;
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            function step(ts) {
                if (t0 === null) t0 = ts;
                var k = reduce ? 1 : Math.min(1, (ts - t0) / dur);
                var e = 1 - Math.pow(1 - k, 3); // easeOutCubic
                var f = from + (visual - from) * e;
                placeRocket(trailLen, track, f);
                $('salPct').textContent = Math.round(target * 100 * e);
                if (k < 1) anim = requestAnimationFrame(step);
            }
            anim = requestAnimationFrame(step);
        }

        function renderDaily() {
            var d = DAILY[dailyIndex()];
            $('salDailyEmoji').textContent = d[0];
            $('salDailyText').textContent = d[1];
        }

        // ---------- cards ----------
        // Increment approved on the Salary → Increment page for next month.
        function nextIncrCard(m) {
            var cur = m.currency;
            if (m.next_increment !== null && m.next_increment !== undefined) {
                return '<div class="sal-card nextincr approved"><div class="sal-card-label">Next month increment</div>'
                    + '<div class="sal-card-value">+' + esc(money(m.next_increment, cur)) + '</div>'
                    + '<div class="sal-card-sub">✅ ' + (m.next_from_label
                        ? 'As per Increment page · ' + esc(m.next_from_label)
                        : 'Approved for ' + esc(m.next_month_label || 'next month')
                            + (m.next_salary !== null ? ' · new salary ' + esc(money(m.next_salary, cur)) : ''))
                    + '</div>'
                    + (m.current_salary !== null && m.current_salary !== undefined
                        ? '<div class="sal-next-badge" title="Current month salary + increment">Next month salary · '
                            + esc(money(Number(m.current_salary) + Number(m.next_increment), cur)) + '*</div>'
                        : '')
                    + '<div class="sal-next-note">* Subject to Performance &amp; KPI</div></div>';
            }
            return '<div class="sal-card nextincr"><div class="sal-card-label">Next month increment</div>'
                + '<div class="sal-card-value">—</div>'
                + '<div class="sal-card-sub">Not approved yet' + (m.next_month_label ? ' for ' + esc(m.next_month_label) : '') + '. Keep performing 💪</div></div>';
        }

        // Performance tiles: own DAR % (last 30 days) and overdue task count.
        function renderPerf(p) {
            var box = $('salPerf');
            if (!p) { box.innerHTML = ''; return; }
            var pct = Math.max(0, Math.min(100, Number(p.dar_pct) || 0));
            var band = ['high', 'mid', 'low'].indexOf(p.dar_band) >= 0 ? p.dar_band : 'low';
            var od = Number(p.overdue) || 0;
            var si = Number(p.si_count) || 0;
            var odCls = od === 0 ? 'zero' : (od < 5 ? 'some' : 'many');
            var odMsg = od === 0 ? 'All clear, nice 🎉' : (od < 5 ? 'Close them to stay on track' : 'Clear these to protect your raise');
            // Missed tasks as shown in the Task Summary "Miss" column (days 31–60), plus the last 30 days.
            var missed = Number(p.missed_p30) || 0;
            var missedL30 = Number(p.missed_l30) || 0;
            var missCls = missed === 0 ? 'zero' : (missed < 5 ? 'some' : 'many');
            var missMsg = missed === 0 ? 'No missed tasks 🎉' : (missed < 5 ? 'Plan ahead so none slip' : 'Too many missed, finish tasks on time');
            var hasTat = p.tat !== null && p.tat !== undefined && !isNaN(Number(p.tat));
            var tatTxt = hasTat ? Number(p.tat).toFixed(1) : '–';
            var tatCls = !hasTat ? 'zero' : (Number(p.tat) <= 2 ? 'zero' : (Number(p.tat) <= 5 ? 'some' : 'many'));
            var kpis = Array.isArray(p.kpis) ? p.kpis : [];
            state.kpis = kpis;
            var incTotal = Number(p.incentive_total) || 0, incCount = Number(p.incentive_count) || 0;
            var incDays = (p.incentive_days_left === null || p.incentive_days_left === undefined) ? null : Number(p.incentive_days_left);
            var incSub = incCount === 0 ? 'Hit your goals to earn one 🎯'
                : (incCount === 1 ? '1 active incentive' : incCount + ' active incentives')
                    + (incDays === null ? '' : (incDays <= 0 ? ' · cutoff today ⏰' : ' · ' + incDays + 'D left'));
            var darMsg = pct > 90 ? 'Crushing it 🔥' : (pct >= 80 ? 'Almost there' : 'File daily to level up');
            // Incentive tile sits right after the "Next month increment" card: same amount as the top-bar ₹ badge.
            var oldInc = $('salIncTile'); if (oldInc) oldInc.remove();
            $('salCards').insertAdjacentHTML('beforeend',
                '<button type="button" class="sal-tile" id="salIncTile" title="View my incentive details">'
                + '<div class="sal-badge-num inc' + (incTotal > 0 || incCount > 0 ? '' : ' none') + '">₹</div>'
                + '<div><div class="sal-tile-label">Incentive</div>'
                + '<div class="sal-tile-main">' + (incTotal > 0 || incCount > 0 ? '₹' + esc(incTotal.toLocaleString('en-IN', { maximumFractionDigits: 0 })) : 'No incentive yet') + '</div>'
                + '<div class="sal-tile-sub">' + incSub + '</div></div></button>');
            box.innerHTML =
                '<div class="sal-tile sal-tile-rel" title="Your DAR Should Be Above 90%"><div class="sal-ring ' + band + '" style="--p:' + pct + '"><span>' + Math.round(Number(p.dar_pct) || 0) + '%</span></div>'
                + '<div><div class="sal-tile-label">DAR · last 30 days</div>'
                + '<div class="sal-tile-main">' + esc(p.dar_count) + ' / ' + esc(p.dar_target) + ' days</div>'
                + '<div class="sal-tile-sub">' + darMsg + '</div></div>'
                + '<button type="button" class="sal-hist-dot" data-metric="dar" title="DAR history (L30)" aria-label="Open DAR history"></button></div>'
                + '<div class="sal-tile sal-tile-rel" title="There Should Be Zero Overdue Task"><div class="sal-badge-num ' + odCls + '">' + od + '</div>'
                + '<div><div class="sal-tile-label">Overdue tasks</div>'
                + '<div class="sal-tile-main">' + (od === 1 ? '1 task' : od + ' tasks') + '</div>'
                + '<div class="sal-tile-sub">' + odMsg + '</div>'
                + (p.overdue_days_avg !== null && p.overdue_days_avg !== undefined
                    ? '<div class="sal-tile-sub" style="margin-top:2px;font-weight:700;" title="Average number of days your overdue tasks are past due (same as the Avg Overdue badge on Tasks)">Avg Overdue: ' + esc(Number(p.overdue_days_avg).toFixed(1)) + ' days</div>'
                    : '')
                + (p.overdue_avg !== null && p.overdue_avg !== undefined
                    ? '<div class="sal-tile-sub" style="margin-top:2px;font-weight:700;" title="Your own average overdue tasks per day over the last 30 days">Average (L30): ' + esc(p.overdue_avg) + ' tasks per day</div>'
                    : '')
                + '</div>'
                + '<button type="button" class="sal-hist-dot" data-metric="overdue" title="Overdue history (L30)" aria-label="Open overdue history"></button></div>'
                // Missed tasks: same number as the "Miss" column on the Task Summary page
                + '<div class="sal-tile" title="Same number as the Miss column on the Task Summary page"><div class="sal-badge-num ' + missCls + '">' + missed + '</div>'
                + '<div><div class="sal-tile-label">Missed tasks</div>'
                + '<div class="sal-tile-main">' + (missed === 1 ? '1 task' : missed + ' tasks') + '</div>'
                + '<div class="sal-tile-sub">' + missMsg + '</div>'
                + '<div class="sal-tile-sub" style="margin-top:2px;font-weight:700;">Days 31–60 · Task Summary · Last 30 days: ' + missedL30 + '</div></div></div>'
                // TAT badge: task accomplished time (avg days start → done, last 30 days) + history dot
                + '<div class="sal-tile sal-tile-rel" title="TAT Should Be Less Than 1.0"><div class="sal-badge-num tat ' + tatCls + '">' + tatTxt + '</div>'
                + '<div><div class="sal-tile-label">TAT · Task accomplished time</div>'
                + '<div class="sal-tile-main">' + (hasTat ? tatTxt + ' days' : 'No data yet') + '</div>'
                + '<div class="sal-tile-sub">' + (hasTat ? 'Avg start → done · last 30 days' : 'Close tasks to see your TAT') + '</div></div>'
                + '<button type="button" class="sal-hist-dot" id="salTatDot" data-metric="tat" title="TAT history" aria-label="Open TAT history"></button></div>'
                + '<button type="button" class="sal-tile" id="salSiTile" title="Open Scope of Improvement">'
                + '<div class="sal-si' + (si > 0 ? ' has' : '') + '">SI<span class="sal-si-count">' + si + '</span></div>'
                + '<div><div class="sal-tile-label">Scope of improvement</div>'
                + '<div class="sal-tile-main">' + (si === 1 ? '1 point' : si + ' points') + '</div>'
                + '<div class="sal-tile-sub">' + (si > 0 ? 'Tap to view &amp; work on them' : 'Nothing pending 🌟') + '</div></div></button>'
                // KPI tile: the badges picked in My KPI, with their live values.
                + '<button type="button" class="sal-tile" id="salKpiTile" title="View my KPI badges">'
                + '<div class="sal-badge-num kpi' + (kpis.length ? '' : ' none') + '">' + kpis.length + '</div>'
                + '<div><div class="sal-tile-label">KPI badges</div>'
                + '<div class="sal-tile-main">' + (kpis.length ? (kpis.length === 1 ? '1 badge' : kpis.length + ' badges') : 'No badges yet') + '</div>'
                + '<div class="sal-tile-sub">' + (kpis.length ? esc(kpis[0].field_label) + ': <b>' + esc(kpis[0].value_display) + '</b>' + (kpis.length > 1 ? ' · +' + (kpis.length - 1) + ' more' : '') : 'Tap to pick the KPIs you track') + '</div></div></button>'
                + monitorTile(p.monitor);
        }

        // Team Monitoring box: payroll Hours LM and attendance details for this month.
        function monitorTile(mon) {
            if (!mon || !mon.url) return '';
            var days = Number(mon.days_worked) || 0;
            var hasData = mon.worked_label != null || days > 0;
            return '<a class="sal-tile" id="salMonTile" href="' + esc(mon.url) + '" title="Hours LM from Payroll · Open Team Monitoring">'
                + '<div class="sal-badge-num mon' + (hasData ? '' : ' none') + '"><i class="ri-time-line" aria-hidden="true"></i></div>'
                + '<div><div class="sal-tile-label">Team monitoring · ' + esc(mon.month_label || 'this month') + '</div>'
                + '<div class="sal-tile-main">' + esc(mon.worked_label || '—') + '</div>'
                + '<div class="sal-tile-sub">' + (days > 0
                    ? days + (days === 1 ? ' day' : ' days') + ' worked · ' + (Number(mon.active_percent) || 0) + '% active · tap to track'
                    : 'Tap to track your working hours') + '</div></div>'
                + '<i class="ri-arrow-right-up-line sal-tile-go" aria-hidden="true"></i></a>';
        }

        // ---------- TAT history graph (line graph, opened from the red dot on the TAT badge) ----------
        var URL_TAT = @json(route('salaryFab.tatHistory'));
        var URL_INCENTIVES = @json(route('tasks.userIncentives.get'));

        // ---------- incentive details (opened from the Incentive tile) ----------
        function incDateInfo(iso) {
            var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || ''));
            if (!m) return null;
            var d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
            var t = new Date(); t.setHours(0, 0, 0, 0);
            return { label: d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }), days: Math.round((d - t) / 86400000) };
        }
        function renderIncentives(items) {
            var box = $('salIncBody');
            if (!items.length) { box.innerHTML = '<div class="sal-chart-empty">No incentive assigned to you yet.</div>'; return; }
            var total = 0;
            var html = items.map(function (it) {
                var amt = Number(it.amount) || 0;
                if (it.is_active) total += amt;
                var pills = [];
                if (it.is_achieved) pills.push('<span class="sal-inc-pill ok">✅ Achieved</span>');
                else if (!it.is_active) pills.push('<span class="sal-inc-pill">Inactive</span>');
                else pills.push('<span class="sal-inc-pill warn">In progress</span>');
                if (it.is_claimed) pills.push('<span class="sal-inc-pill ok">Claimed</span>');
                if (it.pending_claim) pills.push('<span class="sal-inc-pill warn">Claim pending</span>');
                if (it.pending_extend) pills.push('<span class="sal-inc-pill warn">Extension requested</span>');
                var di = incDateInfo(it.additional_condition);
                if (di) {
                    var cls = it.is_achieved ? '' : (di.days < 0 ? ' bad' : (di.days <= 1 ? ' warn' : ''));
                    var txt = it.is_achieved ? di.label : (di.days < 0 ? 'Cutoff passed · ' + di.label : (di.days === 0 ? 'Cutoff today' : di.days + ' day' + (di.days === 1 ? '' : 's') + ' left') + ' · ' + di.label);
                    pills.push('<span class="sal-inc-pill' + cls + '">📅 ' + esc(txt) + '</span>');
                } else if (it.additional_condition) {
                    pills.push('<span class="sal-inc-pill">' + esc(it.additional_condition) + '</span>');
                }
                return '<div class="sal-inc-item"><div class="sal-inc-top"><div class="sal-inc-title">' + esc(it.title || 'Incentive') + '</div>'
                    + (amt > 0 ? '<span class="sal-inc-amt">₹' + esc(amt.toLocaleString('en-IN', { maximumFractionDigits: 0 })) + '</span>' : '') + '</div>'
                    + (it.body ? '<div class="sal-inc-body">' + esc(it.body) + '</div>' : '')
                    + '<div class="sal-inc-meta">' + pills.join('') + '</div></div>';
            }).join('');
            box.innerHTML = html + '<div class="sal-hint-small" style="margin-top:10px;font-weight:800;">Total active: ₹' + esc(total.toLocaleString('en-IN', { maximumFractionDigits: 0 })) + '</div>';
        }
        // ---------- KPI badges (opened from the KPI tile) ----------
        // ---------- Scope of Improvement (opened from the SI tile) ----------
        var URL_SCOPE = @json(route('salaryFab.scopeItems'));
        var siRows = [];
        function openScope() {
            $('salIncPanel').classList.add('sal-hidden');
            $('salKpiPanel').classList.add('sal-hidden');
            var panel = $('salSiPanel'), box = $('salSiBody');
            panel.classList.remove('sal-hidden');
            box.innerHTML = '<div class="sal-chart-empty">Loading…</div>';
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            call('GET', URL_SCOPE).then(function (res) {
                if (!res.ok || !res.data || res.data.success === false) { box.innerHTML = '<div class="sal-chart-empty">' + esc(firstError(res.data)) + '</div>'; return; }
                siRows = res.data.items || [];
                if (!siRows.length) {
                    box.innerHTML = '<div class="sal-chart-empty">Nothing pending 🌟<br>No Scope of Improvement points are filed against you.</div>';
                    return;
                }
                box.innerHTML = '<div class="sal-si-list">' + siRows.map(function (r, i) {
                    return '<div class="sal-si-item"><div class="sal-si-issue">' + esc(r.issue || '—') + '</div>'
                        + '<div class="sal-si-lbl">Root cause</div><div class="sal-si-txt">' + (r.root_cause ? esc(r.root_cause) : '<span class="text-muted">Not filled yet</span>') + '</div>'
                        + '<div class="sal-si-lbl">How it will be fixed</div><div class="sal-si-txt">' + (r.fixing_root_cause ? esc(r.fixing_root_cause) : '<span class="text-muted">Not filled yet</span>') + '</div>'
                        + '<div class="sal-si-meta"><span>Suggested by ' + esc(r.s_by || '—') + ' · ' + esc(r.updated_at || r.created_at || '') + '</span>'
                        + '<button type="button" class="btn btn-sm btn-light sal-si-progress" data-i="' + i + '">Update my progress</button></div></div>';
                }).join('') + '</div>';
            }).catch(function () { box.innerHTML = '<div class="sal-chart-empty">Network error. Please try again.</div>'; });
        }
        function openKpis() {
            $('salIncPanel').classList.add('sal-hidden');
            $('salSiPanel').classList.add('sal-hidden');
            var list = state.kpis || [];
            $('salKpiBody').innerHTML = list.length
                ? '<div class="sal-kpi-grid">' + list.map(function (k) {
                    return '<div class="sal-kpi-card"><div class="sal-kpi-page">' + esc(k.page_label) + '</div>'
                        + '<div class="sal-kpi-field">' + esc(k.field_label) + '</div>'
                        + '<div class="sal-kpi-val">' + esc(k.value_display) + '</div>'
                        + '<div class="sal-kpi-time">' + (k.updated_at ? 'Data as of ' + esc(k.updated_at) : '') + '</div></div>';
                }).join('') + '</div>'
                : '<div class="sal-chart-empty">You have not picked any KPI badges yet. Tap “Manage badges” to add up to 5.</div>';
            $('salKpiPanel').classList.remove('sal-hidden');
            $('salKpiPanel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        function openIncentives() {
            $('salKpiPanel').classList.add('sal-hidden');
            $('salSiPanel').classList.add('sal-hidden');
            var panel = $('salIncPanel'), box = $('salIncBody');
            panel.classList.remove('sal-hidden');
            box.innerHTML = '<div class="sal-chart-empty">Loading…</div>';
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            call('GET', URL_INCENTIVES + '?user_id=' + encodeURIComponent(state.me ? state.me.user_id : '')).then(function (res) {
                if (!res.ok || !res.data || res.data.success === false) { box.innerHTML = '<div class="sal-chart-empty">' + esc(firstError(res.data)) + '</div>'; return; }
                renderIncentives(res.data.items || []);
            }).catch(function () { box.innerHTML = '<div class="sal-chart-empty">Network error. Please try again.</div>'; });
        }
        var CDN_APEX = 'https://cdn.jsdelivr.net/npm/apexcharts@3.54.1/dist/apexcharts.min.js';
        var tatChart = null;
        function loadApex(cb) {
            if (typeof ApexCharts !== 'undefined') { cb(); return; }
            var s = document.createElement('script');
            s.src = CDN_APEX; s.onload = cb;
            s.onerror = function () { tatMessage('Chart library could not be loaded.'); };
            document.head.appendChild(s);
        }
        function tatMessage(msg) {
            if (tatChart) { tatChart.destroy(); tatChart = null; }
            $('salTatMount').innerHTML = '';
            var e = $('salTatEmpty'); e.textContent = msg; e.classList.remove('sal-hidden');
        }
        // One graph panel shared by the TAT, DAR and Overdue tiles (rolling last-30-days line, one point per day).
        var URL_DAR = @json(route('salaryFab.darHistory'));
        var URL_OVERDUE = @json(route('salaryFab.overdueHistory'));
        var CHARTS = {
            tat: { url: URL_TAT, title: 'TAT · task accomplished time', sub: 'Rolling last 30 days average (days), one point per day', empty: 'No completed tasks in this period yet.', name: 'TAT (days)', unit: ' days', dec: 1, color: '#7c3aed' },
            dar: { url: URL_DAR, title: 'DAR · last 30 days', sub: 'Rolling last 30 days DAR % (counted days ÷ 25). Sundays and days with no login are skipped.', empty: 'No DAR filed in this period yet.', name: 'DAR %', unit: '%', dec: 0, color: '#0f766e', cap: 100, target: 90, keepTarget: true, dots: true, targetText: 'Target 90%' },
            overdue: { url: URL_OVERDUE, title: 'Overdue tasks · last 30 days', sub: 'Rolling last 30 days average of your saved daily overdue count (daily count shown too)', empty: 'No overdue history saved yet.', name: 'L30 average', unit: ' tasks', dec: 1, color: '#dc2626', target: 0, targetText: 'Target 0', daily: true }
        };
        var curMetric = 'tat';
        function drawTat() {
            var cfg = CHARTS[curMetric];
            $('salChartTitle').innerHTML = esc(cfg.title) + '<small>' + esc(cfg.sub) + '</small>';
            $('salTatEmpty').classList.add('sal-hidden');
            call('GET', cfg.url + '?days=' + encodeURIComponent($('salTatDays').value)).then(function (res) {
                if (!res.ok || !res.data || res.data.success === false) { tatMessage(firstError(res.data)); return; }
                var pts = res.data.points || [];
                if (!pts.some(function (p) { return p.value !== null && p.value !== undefined; })) { tatMessage(cfg.empty); return; }
                // Sunday and days with no login are off, so a missing DAR those days is not shown as missed.
                if (curMetric === 'dar') {
                    pts = pts.filter(function (p) {
                        if (new Date(p.date + 'T12:00:00').getDay() === 0) return false;
                        return p.required === undefined || p.required === null ? true : !!p.required;
                    });
                }
                var fmt = function (v) { return v == null ? 'No data' : Number(v).toFixed(cfg.dec) + cfg.unit; };
                var series = [{ name: cfg.name, data: pts.map(function (p) { return { x: new Date(p.date + 'T12:00:00').getTime(), y: p.value }; }) }];
                var colors = [cfg.color];
                if (cfg.daily) {
                    series.push({ name: 'Daily count', data: pts.map(function (p) { return { x: new Date(p.date + 'T12:00:00').getTime(), y: p.daily === undefined ? null : p.daily }; }) });
                    colors.push('#fca5a5');
                }
                // Axis runs from the lowest to the highest value in the graph (not from zero).
                var vals = [];
                series.forEach(function (s) { s.data.forEach(function (d) { if (d.y !== null && d.y !== undefined) vals.push(Number(d.y)); }); });
                if (cfg.target !== undefined && cfg.keepTarget) vals.push(cfg.target);
                var lo = Math.min.apply(null, vals), hi = Math.max.apply(null, vals);
                var pad = (hi - lo) * 0.1 || (cfg.dec ? 0.5 : 2);
                var yMin = Math.max(0, lo - pad), yMax = hi + pad;
                if (!cfg.dec) { yMin = Math.floor(yMin); yMax = Math.ceil(yMax); }
                if (cfg.cap !== undefined) yMax = Math.min(cfg.cap, yMax);
                var yaxis = { min: yMin, max: yMax, tickAmount: 6, decimalsInFloat: cfg.dec, labels: { style: { fontSize: '12px' }, formatter: function (v) { return v == null ? '' : Number(v).toFixed(cfg.dec); } } };
                // DAR: a green dot on every day a DAR was filed, red on every day it was not.
                var discrete = [];
                if (cfg.dots) {
                    pts.forEach(function (p, i) {
                        if (p.filed === undefined) return;
                        var c = p.filed ? '#16a34a' : '#dc2626';
                        discrete.push({ seriesIndex: 0, dataPointIndex: i, fillColor: c, strokeColor: '#fff', size: 5 });
                    });
                }
                var annotations = cfg.target === undefined ? {} : { yaxis: [{ y: cfg.target, borderColor: '#10b981', strokeDashArray: 4, label: { text: cfg.targetText, style: { color: '#fff', background: '#10b981', fontSize: '10px' } } }] };
                loadApex(function () {
                    if (tatChart) { tatChart.destroy(); tatChart = null; }
                    $('salTatMount').innerHTML = '';
                    tatChart = new ApexCharts($('salTatMount'), {
                        chart: { type: 'line', height: 280, toolbar: { show: true }, animations: { enabled: true, easing: 'easeinout', speed: 500 }, fontFamily: 'inherit' },
                        series: series,
                        stroke: { curve: 'smooth', width: cfg.daily ? [3, 2] : 3, colors: colors },
                        markers: { size: 3, colors: colors, strokeColors: '#fff', strokeWidth: 2, hover: { size: 6 }, discrete: discrete },
                        colors: colors,
                        xaxis: { type: 'datetime', labels: { style: { fontSize: '11px' }, datetimeUTC: false } },
                        yaxis: yaxis,
                        annotations: annotations,
                        legend: { show: !!cfg.daily },
                        grid: { borderColor: '#e2e8f0', strokeDashArray: 4 },
                        dataLabels: { enabled: false },
                        tooltip: { theme: 'light', x: { format: 'dd MMM yyyy' }, y: { formatter: fmt } }
                    });
                    tatChart.render();
                });
            }).catch(function () { tatMessage('Network error. Please try again.'); });
        }
        function closeTat() {
            $('salTatChart').classList.add('sal-hidden');
            if (tatChart) { tatChart.destroy(); tatChart = null; }
        }
        modalEl.addEventListener('click', function (e) {
            var dot = e.target.closest('.sal-hist-dot[data-metric]');
            if (dot && CHARTS[dot.getAttribute('data-metric')]) {
                curMetric = dot.getAttribute('data-metric');
                $('salTatChart').classList.remove('sal-hidden');
                drawTat();
                $('salTatChart').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            } else if (e.target.closest('#salTatClose')) {
                closeTat();
            }
        });
        $('salTatDays').addEventListener('change', drawTat);
        modalEl.addEventListener('hidden.bs.modal', closeTat);
        $('salIncClose').addEventListener('click', function () { $('salIncPanel').classList.add('sal-hidden'); });
        modalEl.addEventListener('hidden.bs.modal', function () { $('salIncPanel').classList.add('sal-hidden'); $('salKpiPanel').classList.add('sal-hidden'); $('salSiPanel').classList.add('sal-hidden'); });
        $('salSiClose').addEventListener('click', function () { $('salSiPanel').classList.add('sal-hidden'); });
        // "+ Add Scope of Improvement": close this window, then open the same create form as the top-bar SI button.
        $('salSiAdd').addEventListener('click', function () {
            var topbarSi = document.getElementById('activityTopbarBtn');
            if (!topbarSi && !window.ScopeOfImprovementTopbarModal) return;
            modalEl.addEventListener('hidden.bs.modal', function openAdd() {
                modalEl.removeEventListener('hidden.bs.modal', openAdd);
                if (window.ScopeOfImprovementTopbarModal) window.ScopeOfImprovementTopbarModal.open('add');
                else topbarSi.click();
            });
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        });
        // "Update my progress" closes this window and opens the progress form for that point.
        $('salSiBody').addEventListener('click', function (e) {
            var b = e.target.closest('.sal-si-progress'); if (!b) return;
            var row = siRows[parseInt(b.getAttribute('data-i'), 10)];
            if (!row || !window.ScopeOfImprovementTopbarModal) return;
            modalEl.addEventListener('hidden.bs.modal', function openRow() {
                modalEl.removeEventListener('hidden.bs.modal', openRow);
                window.ScopeOfImprovementTopbarModal.open('progress', row);
            });
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        });
        $('salKpiClose').addEventListener('click', function () { $('salKpiPanel').classList.add('sal-hidden'); });
        // "Manage badges" closes this window and opens the My KPI window (add / remove badges).
        $('salKpiManage').addEventListener('click', function () {
            var kpiBtn = document.getElementById('kpiFab');
            if (!kpiBtn) return;
            modalEl.addEventListener('hidden.bs.modal', function openKpi() {
                modalEl.removeEventListener('hidden.bs.modal', openKpi);
                kpiBtn.click();
            });
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        });

        function renderMine() {
            var m = state.me, box = $('salCards'), chips = $('salChips');
            if (!m) return;
            var cur = m.currency;
            var first = String(m.name || 'you').split(' ')[0];
            $('salGreeting').textContent = 'hey ' + first.toLowerCase() + ', here\'s your glow-up ✨';

            var sub = m.current_salary === null
                ? 'No salary recorded yet'
                : 'Salary PP ' + money(m.salary_pp, cur) + ' + Incr ' + money(m.increment, cur) + (m.month_label ? ' · ' + esc(m.month_label) : '');
            var futureSub = m.future_salary === null
                ? 'Not set by the company yet'
                : 'Set by the company' + (m.future_updated_at ? ' · ' + esc(m.future_updated_at) : '');

            box.innerHTML =
                '<div class="sal-card current"><div class="sal-card-label">Current salary</div>'
                + '<div class="sal-card-value">' + esc(money(m.current_salary, cur)) + '</div>'
                + '<div class="sal-card-sub">' + sub + '</div></div>'
                + '<div class="sal-card future"><div class="sal-card-label">Future salary</div>'
                + '<div class="sal-card-value">' + esc(money(m.future_salary, cur)) + '</div>'
                + '<div class="sal-card-sub">' + futureSub + '</div></div>'
                + nextIncrCard(m);

            renderPerf(m.performance);

            var c = '<span class="sal-chip">📈 +' + esc(money(state.stepMin, cur)) + ' to ' + esc(money(state.stepMax, cur)) + ' / month on performance</span>';
            if (m.gap !== null && m.gap > 0) {
                var est = m.months_max + ' month' + (m.months_max === 1 ? '' : 's');
                c += '<span class="sal-chip hot">🎯 ' + esc(money(m.gap, cur)) + ' to go</span>';
                c += '<span class="sal-chip">⏳ ~' + esc(est) + ' at ' + esc(money(state.stepMax, cur)) + ' / month</span>';
            } else if (m.gap !== null) {
                c += '<span class="sal-chip ok">🏆 You hit your planned salary. Legend.</span>';
            }
            chips.innerHTML = c;
        }

        // ---------- president editor ----------
        function initials(name) {
            var p = String(name || '?').trim().split(/\s+/);
            return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
        }
        function renderRows() {
            var q = $('salSearch').value.trim().toLowerCase(), html = '';
            state.employees.forEach(function (e) {
                if (q && String(e.name || '').toLowerCase().indexOf(q) === -1) return;
                var pct = e.progress === null || e.progress === undefined ? 0 : e.progress;
                html += '<div class="sal-row" data-uid="' + e.user_id + '">'
                    + '<div class="sal-avatar" style="background:' + colorFor(e.name) + '">' + esc(initials(e.name)) + '</div>'
                    + '<div class="sal-row-main"><div class="sal-row-name">' + esc(e.name) + '</div>'
                    + '<div class="sal-row-cur">now ' + esc(money(e.current_salary, e.currency))
                    + (e.future_salary !== null ? ' · ' + Math.round(pct) + '% there' : '') + '</div>'
                    + (e.next_increment !== null && e.next_increment !== undefined
                        ? '<div class="sal-next-pill" title="Approved on the Increment page for ' + esc(e.next_month_label || 'next month') + '">🎁 next +' + esc(money(e.next_increment, e.currency)) + '</div>'
                        : '')
                    + (e.future_salary !== null ? '<div class="sal-mini"><i style="width:' + pct + '%"></i></div>' : '')
                    + '</div>'
                    + '<div class="sal-row-edit"><label class="sal-amt mb-0"><span>' + esc((e.currency || {}).prefix || '₹') + '</span>'
                    + '<input type="number" min="0" step="1" class="sal-in" aria-label="Future salary for ' + esc(e.name) + '" value="'
                    + (e.future_salary === null ? '' : Math.round(e.future_salary)) + '" placeholder="not set"></label>'
                    + '<button type="button" class="sal-save">Save</button><span class="sal-saved"></span></div>'
                    + '</div>';
            });
            $('salRows').innerHTML = html || '<div class="text-muted small p-2">No employees found.</div>';
        }

        function load() {
            showError('');
            renderDaily();
            return call('GET', URL_SHOW).then(function (res) {
                if (!res.ok || !res.data || res.data.success === false) { showError(firstError(res.data)); return; }
                state.me = res.data.me;
                state.isSetter = !!res.data.is_setter;
                state.employees = res.data.employees || [];
                state.stepMin = res.data.step_min || 500;
                state.stepMax = res.data.step_max || 1000;
                renderMine();
                renderProgress();
                $('salSetter').classList.toggle('sal-hidden', !state.isSetter);
                if (state.isSetter) renderRows();
            }).catch(function () { showError('Network error. Please try again.'); });
        }

        function save(row) {
            var uid = parseInt(row.getAttribute('data-uid'), 10);
            var val = row.querySelector('.sal-in').value.trim();
            var btn = row.querySelector('.sal-save'), tag = row.querySelector('.sal-saved');
            btn.disabled = true; tag.textContent = '';
            showError('');
            call('POST', URL_SET, { user_id: uid, future_salary: val === '' ? null : val }).then(function (res) {
                btn.disabled = false;
                if (!res.ok || !res.data || !res.data.success) { showError(firstError(res.data)); return; }
                var emp = res.data.employee;
                state.employees = state.employees.map(function (e) { return e.user_id === emp.user_id ? emp : e; });
                if (state.me && state.me.user_id === emp.user_id) { emp.performance = state.me.performance; state.me = emp; renderMine(); renderProgress(); }
                // refresh this row's progress bar without losing what the president typed in other rows
                var keep = {}; $('salRows').querySelectorAll('.sal-row').forEach(function (r) { keep[r.getAttribute('data-uid')] = r.querySelector('.sal-in').value; });
                renderRows();
                $('salRows').querySelectorAll('.sal-row').forEach(function (r) {
                    var id = r.getAttribute('data-uid');
                    if (id !== String(uid) && keep[id] !== undefined) r.querySelector('.sal-in').value = keep[id];
                    if (id === String(uid)) {
                        // turn the saved row green for a few seconds
                        var sb = r.querySelector('.sal-save');
                        r.classList.add('is-saved');
                        sb.textContent = '✓ Saved';
                        setTimeout(function () {
                            // the list may have been re-rendered meanwhile, so look the row up again
                            var again = $('salRows').querySelector('.sal-row[data-uid="' + uid + '"]');
                            if (again) { again.classList.remove('is-saved'); var b2 = again.querySelector('.sal-save'); if (b2) b2.textContent = 'Save'; }
                        }, 3000);
                    }
                });
            }).catch(function () { btn.disabled = false; showError('Network error. Please try again.'); });
        }

        $('salRows').addEventListener('click', function (e) {
            var b = e.target.closest('.sal-save'); if (!b) return;
            save(b.closest('.sal-row'));
        });
        $('salRows').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.classList.contains('sal-in')) { e.preventDefault(); save(e.target.closest('.sal-row')); }
        });
        // SI tile: close this window, then open the same Scope of Improvement modal as the top-bar SI button.
        $('salCards').addEventListener('click', function (e) {
            if (e.target.closest('#salIncTile')) openIncentives();
        });
        $('salPerf').addEventListener('click', function (e) {
            if (e.target.closest('#salKpiTile')) { openKpis(); return; }
            if (e.target.closest('#salSiTile')) openScope();
        });
        $('salSearch').addEventListener('input', function () {
            var keep = {}; $('salRows').querySelectorAll('.sal-row').forEach(function (r) { keep[r.getAttribute('data-uid')] = r.querySelector('.sal-in').value; });
            renderRows();
            $('salRows').querySelectorAll('.sal-row').forEach(function (r) {
                var id = r.getAttribute('data-uid'); if (keep[id] !== undefined) r.querySelector('.sal-in').value = keep[id];
            });
        });
        modalEl.addEventListener('shown.bs.modal', load);
    })();
</script>
@endunless
@endauth
