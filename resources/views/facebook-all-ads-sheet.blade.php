@php
    /**
     * This blade powers three pages — All / Video / Carousal — distinguished
     * by the controller-supplied `$pageType` ('all' | 'video' | 'carousal').
     * The Video and Carousal pages restrict the Ad Type dropdown and pass
     * `?type=…` to the data endpoint so the server filters server-side.
     */
    $pageType        = $pageType        ?? 'all';
    // Optional channel lens — when set ('FB' | 'Insta') the page only
    // shows rows tagged with that CH value (powers the Facebook /
    // Instagram channel pages). Null on the generic "all" page.
    $chFilter        = $chFilter        ?? null;
    $b2bFilter       = $b2bFilter       ?? null;
    $pageTitle       = $pageTitle       ?? 'Facebook All Ads Sheet';
    $pageSubtitle    = $pageSubtitle    ?? 'Generic CSV / Excel / TSV importer — upload any sheet and view it as a table';
    $allowedAdTypes   = $allowedAdTypes   ?? ['GROUP VIDEO', 'GROUP CAROUSAL', 'PARENT VIDEO', 'PARENT CAROUSAL', 'MUSIC STORE', 'MUSIC SCHOOL', 'WHOLESALE', 'DROPSHIP'];
    $canManageAdTypes = $canManageAdTypes ?? false;
    $b2bB2cOptions    = $b2bB2cOptions    ?? \App\Models\FacebookB2bB2cOption::options();
    $creatorOptions   = $creatorOptions   ?? \App\Models\FacebookAllAdsSheet::creatorOptions();
    $sheetTags        = $sheetTags        ?? \App\Models\FacebookSheetTag::catalog();
@endphp

@extends('layouts.vertical', ['title' => $pageTitle, 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .faas-creator-avatar {
            width: 28px; height: 28px; border-radius: 50%; object-fit: cover;
            display: inline-block; vertical-align: middle; border: 1px solid #e5e7eb;
        }
        .faas-creator-initial {
            width: 28px; height: 28px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            background: #e0e7ff; color: #3730a3; font-size: 0.75rem; font-weight: 700;
            vertical-align: middle;
        }
        .faas-creator-filter-item { display: flex; align-items: center; gap: 8px; }
        .faas-meta { font-size: 0.8rem; color: #6b7280; }
        .faas-meta strong { color: #374151; }
        .faas-batch-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            background: #eef2ff;
            color: #3730a3;
            font-size: 0.75rem;
            font-weight: 600;
        }
        #facebook-all-ads-table .tabulator-header { background: #f9fafb; }
        #facebook-all-ads-table .tabulator-col-title { font-weight: 600; color: #1f2937; }
        .tabulator-paginator label { margin-right: 5px; }

        /* Hide the sort triangle in column headers — clicking the header
           still sorts, the indicator just isn't drawn. Targets all
           Tabulator versions: 6.x uses .tabulator-col-sorter, older
           builds emit .tabulator-arrow. */
        #facebook-all-ads-table .tabulator-col-sorter,
        #facebook-all-ads-table .tabulator-arrow { display: none !important; }
        /* Reclaim the space the indicator used so titles don't look
           awkwardly off-centre. */
        #facebook-all-ads-table .tabulator-col-content { padding-right: 8px; }

        /* ACOS cell backgrounds — 0–10 magenta, 10–20 green, 20–30 light blue,
           30–40 yellow, 40–50 orange, 50–60 red, 60–70 purple, 70–80 indigo,
           80–90 teal, 90–100 brown, >100 near-black */
        #facebook-all-ads-table .tabulator-cell.acos-bg-0-10 {
            background: #ec4899 !important;
            color: #000 !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-10-20 {
            background: #22c55e !important;
            color: #000 !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-20-30 {
            background: #93c5fd !important;
            color: #000 !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-30-40 {
            background: #facc15 !important;
            color: #000 !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-40-50 {
            background: #f97316 !important;
            color: #000 !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-50-60 {
            background: #dc2626 !important;
            color: #fff !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-60-70 {
            background: #9333ea !important;
            color: #fff !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-70-80 {
            background: #4338ca !important;
            color: #fff !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-80-90 {
            background: #0f766e !important;
            color: #fff !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-90-100 {
            background: #78350f !important;
            color: #fff !important;
            font-weight: 700;
        }
        #facebook-all-ads-table .tabulator-cell.acos-bg-over-100 {
            background: #111827 !important;
            color: #fff !important;
            font-weight: 700;
        }

        /* ── Sum badges (Impressions / Clicks / …) ────────────────────
           Solid-pill style. Each metric gets its own colour so users
           can scan the strip at a glance. flex-shrink:0 keeps each
           badge intact when the strip overflows horizontally — it just
           scrolls inside its container instead of squashing. */
        /* Tabulator pins the column header high in its own stacking
           context (z-index ~10), and the badge strip uses overflow-x:
           auto which creates a clipping box. Both fight Bootstrap's
           dropdown popups — bump every toolbar dropdown above them. */
        .card-body .dropdown-menu.show { z-index: 1080 !important; }
        /* The Sbgt filter is the one inside the overflow:auto strip.
           data-bs-strategy="fixed" already detaches it, but we still
           need an explicit z-index that beats Tabulator's column
           headers and frozen-row layers. */
        .faas-sbgt-dropdown .dropdown-menu.show {
            position: fixed !important;
            /* Popper's transform/inset are replaced by the top/left the page
               script sets, so the menu sits right under its button and does
               not ride down the page when the sheet scrolls. */
            transform: none !important;
            inset: auto !important;
            margin: 0 !important;
            z-index: 1080 !important;
            overscroll-behavior: contain;
        }

        .faas-stat-badge {
            display: inline-block;
            flex-shrink: 0;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 6px 12px;
            border-radius: 6px;
            white-space: nowrap;
            line-height: 1.2;
            cursor: pointer;            /* clicks open the trend chart */
            transition: transform 0.1s ease;
        }
        .faas-stat-badge:hover { transform: translateY(-1px); filter: brightness(1.1); }
        /* Compact title so the badge strip has more horizontal room. */
        .faas-toolbar-title { font-size: 1rem; flex-shrink: 0; }
        .faas-stat-badge--count { background: #475569; }   /* slate   */
        .faas-stat-badge--impr  { background: #4c7ed8; }   /* blue    */
        .faas-stat-badge--clk   { background: #f59e0b; }   /* amber   */
        .faas-stat-badge--spend { background: #ef4444; }   /* red     */
        .faas-stat-badge--sales { background: #16a34a; }   /* green   */
        .faas-stat-badge--sold  { background: #8b5cf6; }   /* purple  */
        .faas-stat-badge--acos  { background: #ea580c; }   /* orange  */
        /* ── Summary cards: Yesterday / L30 / Projected (same look as the Amazon / Google Shopping ads pages) ── */
        .faas-cards {
            display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 0.5rem;
            align-items: start; flex: 1 1 100% !important; width: 100%;
        }
        .faas-card {
            min-width: 0; border-radius: 12px; padding: 0.55rem 0.6rem 0.65rem;
            background: #fef9c3; border: 1px solid #facc15; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
        }
        /* Four cards: Yesterday | L30 Enabled | L30 All | Projected (2 × 2 on narrower screens). */
        .faas-card--yesterday, .faas-card--l30, .faas-card--projected { grid-column: span 3; }
        .faas-card--enabled { background: #dcfce7; border-color: #4ade80; }
        .faas-card--enabled .faas-card-title { color: #166534; }
        .faas-card-title {
            font-size: 0.68rem; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;
            line-height: 1; margin: 0 0 0.35rem; color: #854d0e;
        }
        .faas-card-tiles { display: grid; gap: 0.4rem; align-items: stretch; grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .faas-kpi-tile {
            display: inline-flex; flex-wrap: wrap; align-items: center; justify-content: center; text-align: center;
            column-gap: 4px; row-gap: 0; width: 100%; min-width: 0; min-height: 36px; box-sizing: border-box;
            white-space: normal; overflow-wrap: anywhere;
            font-size: clamp(0.68rem, 0.62vw + 0.28rem, 0.78rem); font-weight: 700; line-height: 1.25;
            padding: 0.3rem 0.4rem; border-radius: 0.375rem;
            background: #fff; color: #111827; border: 1px solid #e5e7eb;
            transition: transform 0.1s ease;
        }
        .faas-kpi-tile.badge-chart-link, .faas-kpi-tile.faas-y-hist { cursor: pointer; }
        .faas-kpi-tile.faas-y-hist:hover { transform: translateY(-1px); box-shadow: 0 2px 6px rgba(15, 23, 42, 0.15); }
        /* Trend dot: yellow = data updated but same as previous day (grey = not updated; green/red come from the layout). */
        .faas-kpi-tile .summary-trend-dot.same-updated { background: #eab308; }
        .faas-kpi-tile.faas-hist-tile { cursor: pointer; }
        .faas-kpi-tile.faas-hist-tile:hover { transform: translateY(-1px); box-shadow: 0 2px 6px rgba(15, 23, 42, 0.15); }
        .faas-kpi-tile.badge-chart-link:hover { transform: translateY(-1px); box-shadow: 0 2px 6px rgba(15, 23, 42, 0.15); }
        .faas-kpi-tile > .faas-kpi-val { font-size: 1.08em; font-weight: 800; white-space: nowrap; }
        .faas-kpi-tile--count  { background: #475569; color: #fff; border-color: #334155; }
        .faas-kpi-tile--active { background: #16a34a; color: #fff; border-color: #15803d; }
        .faas-kpi-tile--lifetime { background: #f0fdf4; border-color: #86efac; }
        .faas-kpi-tile.faas-cmp-better { background: #22c55e; color: #052e16; border-color: #16a34a; }
        .faas-kpi-tile.faas-cmp-worse  { background: #ef4444; color: #fff; border-color: #dc2626; }
        @media (max-width: 1399.98px) {
            .faas-card--yesterday, .faas-card--l30, .faas-card--projected { grid-column: span 6; }
        }
        @media (max-width: 991.98px) {
            .faas-card--yesterday, .faas-card--l30, .faas-card--projected { grid-column: span 12; }
        }
        @media (max-width: 575.98px) {
            .faas-card-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @keyframes faas-audit-flash {
            0%, 100% { opacity: 1; }
            50%      { opacity: 0.2; }
        }
        .faas-audit-now {
            border: 0;
            background: transparent;
            padding: 0;
            color: #dc2626;
            font-weight: 800;
            font-size: 11px;
            letter-spacing: 0.02em;
            cursor: pointer;
            animation: faas-audit-flash 0.9s ease-in-out infinite;
        }
        .faas-audit-done {
            border: 0;
            background: transparent;
            padding: 0;
            color: #16a34a;
            font-weight: 700;
            font-size: 11px;
            line-height: 1.2;
            cursor: pointer;
            text-align: center;
        }
        @media (prefers-reduced-motion: reduce) {
            .faas-audit-now { animation: none; }
        }
        .faas-stat-badge--ctr   { background: #0891b2; }   /* cyan    */
        .faas-stat-badge--cvr   { background: #db2777; }   /* pink    */
        .faas-stat-badge--cps   { background: #0d9488; }   /* teal    */

        /* ── Badge trend chart modal — full screen width, pinned to top
           (same look & sizing as /all-marketplace-master adBreakdownChartModal).
           Theme uses --tz-modal-* CSS variables, so we override those *and*
           the dialog/content widths directly to be safe across themes. */
        #badgeChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #badgeChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #badgeChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }

        /* Keep the sheet inside the viewport. Toolbars wrap; the grid
           scrolls sideways inside its own box instead of widening the page. */
        .faas-sheet {
            min-width: 0;
            max-width: 100%;
        }
        .faas-sheet > .card {
            max-width: 100%;
            min-width: 0;
            overflow: hidden;
        }
        .faas-badge-row,
        .faas-filter-row,
        .faas-badges,
        .faas-actions {
            min-width: 0;
        }
        .faas-filter-row > .faas-actions { display: contents; }
        .faas-filter-row .btn {
            height: 31px;
            font-size: 12px;
            padding: .2rem .45rem;
            white-space: nowrap;
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
        }
        #faas-search {
            flex: 1 1 140px;
            min-width: 110px;
            max-width: 220px;
            width: auto;
            height: 31px;
            font-size: 12px;
        }
        .faas-range {
            flex: 0 0 auto;
            white-space: nowrap;
        }
        .faas-range .form-control {
            width: 52px;
            height: 31px;
            font-size: 12px;
            text-align: center;
        }
        #faas-table-wrapper {
            display: flex;
            flex-direction: column;
            min-width: 0;
            width: 100%;
            max-width: 100%;
            height: calc(100vh - 230px);
            min-height: 320px;
            overflow: hidden;
        }
        #facebook-all-ads-table {
            flex: 1 1 auto;
            height: 100%;
            min-height: 0;
            min-width: 0;
        }
        #facebook-all-ads-table,
        #facebook-all-ads-table .tabulator {
            width: 100% !important;
            max-width: 100%;
            min-width: 0;
        }
        #facebook-all-ads-table .tabulator-tableholder {
            overflow-x: auto !important;
        }
        #facebook-all-ads-table .tabulator-cell[tabulator-field="Campaign name"] {
            overflow: hidden;
        }
        /* Tighter cells. The table uses layout 'fitDataFill' (like the other
           Tabulator pages), so it scrolls sideways when the columns are wider
           than the card instead of clipping Sbgt / Audit Req / History. */
        #facebook-all-ads-table .tabulator-tableholder { overflow-x: auto !important; }
        #facebook-all-ads-table .tabulator-col-title { white-space: normal; word-break: normal; overflow-wrap: normal; hyphens: none; font-size: 11px; }
        #facebook-all-ads-table .tabulator-cell { padding: 3px 2px; font-size: 11px; }
        #facebook-all-ads-table .tabulator-cell[tabulator-field="landing_page"] { text-align: left; }
        #facebook-all-ads-table .faas-media-strip { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; padding: 2px 0; }
        #facebook-all-ads-table .faas-media-thumb { position: relative; display: inline-block; width: 36px; height: 36px; cursor: pointer; vertical-align: middle; }
        #facebook-all-ads-table .faas-media-thumb img { width: 36px; height: 36px; object-fit: cover; border-radius: 6px; border: 1px solid #e5e7eb; display: block; }
        #facebook-all-ads-table .faas-media-badge { position: absolute; right: -3px; bottom: -3px; min-width: 16px; height: 16px; padding: 0 3px;
            border-radius: 8px; background: #111827; color: #fff; font-size: 9px; line-height: 16px; text-align: center; }
        #facebook-all-ads-table .faas-media-badge .fa-play { font-size: 7px; margin-left: 1px; }
        .faas-opt-cell { flex: 0 0 56px; width: 56px; text-align: right; font-size: 11px; font-weight: 600; color: #374151; white-space: nowrap; }
        /* ── Tags modal (next-gen look) ──────────────────────────────
           Pinned flush to the top-centre of the screen (overrides the dropdown's
           own positioning under the button). */
        .faas-tagm.show {
            position: fixed !important;
            margin: 0 !important;
            right: auto !important;
            bottom: auto !important;
            transform: none !important;
            max-height: 100vh;
            overflow: hidden;
            padding: 0;
            border: 0;
            border-radius: 0 0 18px 18px;
            background: #ffffff;
            z-index: 2000;
            box-shadow: 0 24px 70px rgba(15, 23, 42, .38), 0 0 0 1px rgba(15, 23, 42, .06);
            font-family: inherit;
        }
        .faas-tagm > li { list-style: none; }
        .faas-tagm-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 20px 10px;
            background: linear-gradient(135deg, #eef2ff 0%, #f5f3ff 55%, #fdf2f8 100%); }
        .faas-tagm-title { display: flex; align-items: center; gap: 10px; font-size: 16px; font-weight: 800; color: #1e1b4b; letter-spacing: -.01em; }
        .faas-tagm-title i { width: 30px; height: 30px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #6366f1, #8b5cf6); color: #fff; font-size: 13px; box-shadow: 0 6px 14px rgba(99,102,241,.35); }
        .faas-tagm-actions { display: flex; align-items: center; gap: 6px; }
        .faas-tagm-link { border: 0; background: rgba(99,102,241,.1); color: #4338ca; font-size: 12px; font-weight: 700; padding: 5px 12px; border-radius: 999px; cursor: pointer; }
        .faas-tagm-link:hover { background: rgba(99,102,241,.2); }
        .faas-tagm-link.is-muted { background: rgba(100,116,139,.12); color: #475569; }
        .faas-tagm-link.is-muted:hover { background: rgba(100,116,139,.22); }
        .faas-tagm-close { border: 0; background: rgba(15,23,42,.06); color: #475569; width: 30px; height: 30px; border-radius: 50%; font-size: 20px; line-height: 1; cursor: pointer; }
        .faas-tagm-close:hover { background: rgba(239,68,68,.15); color: #dc2626; }
        .faas-tagm-badges { display: flex; flex-wrap: wrap; gap: 8px; padding: 0 20px 14px;
            background: linear-gradient(135deg, #eef2ff 0%, #f5f3ff 55%, #fdf2f8 100%); }
        .faas-tbadge { display: flex; flex-direction: column; gap: 1px; min-width: 96px; padding: 7px 12px; border-radius: 12px; background: #ffffffcc;
            backdrop-filter: blur(4px); box-shadow: 0 1px 2px rgba(15,23,42,.06), inset 0 0 0 1px rgba(15,23,42,.05); border-left: 3px solid var(--c, #6366f1); }
        .faas-tbadge-label { font-size: 10px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #64748b; }
        .faas-tbadge-val { font-size: 17px; font-weight: 800; color: #0f172a; line-height: 1.15; }
        .faas-tagm-search { position: relative; padding: 12px 20px 10px; }
        .faas-tagm-search i { position: absolute; left: 34px; top: 50%; transform: translateY(-40%); color: #94a3b8; font-size: 12px; pointer-events: none; }
        .faas-tagm-search input { width: 100%; border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 12px; padding: 8px 12px 8px 34px; font-size: 13px; outline: none; transition: .15s; }
        .faas-tagm-search input:focus { background: #fff; border-color: #818cf8; box-shadow: 0 0 0 4px rgba(99,102,241,.14); }
        .faas-tagm .faas-tag-filter-list { padding: 0 20px 16px; }

        /* Table: soft rows, sticky header, no heavy borders. */
        .faas-tag-table { width: auto; min-width: 100%; border-collapse: separate; border-spacing: 0 3px; table-layout: auto; font-size: 12px; }
        .faas-tag-table th, .faas-tag-table td { padding: 7px 10px; text-align: right; white-space: nowrap; border: 0; }
        .faas-tag-table th { position: sticky; top: 0; z-index: 1; background: #fff; color: #64748b; font-size: 10.5px; font-weight: 800;
            letter-spacing: .05em; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; }
        .faas-tag-table th small { font-weight: 500; color: #a1a1aa; text-transform: none; letter-spacing: 0; }
        .faas-tag-table th.faas-tt-name, .faas-tag-table td.faas-tt-name { text-align: left; min-width: 210px; }
        .faas-tag-table td:not(.faas-tt-name) { min-width: 64px; font-weight: 600; color: #1e293b; }
        .faas-tag-table tbody td { background: #f8fafc; }
        .faas-tag-table tbody td:first-child { border-radius: 10px 0 0 10px; }
        .faas-tag-table tbody td:last-child  { border-radius: 0 10px 10px 0; }
        .faas-tag-table tbody tr:hover td { background: #eef2ff; }
        .faas-tag-table tbody tr.is-picked td { background: #e0e7ff; }
        .faas-tag-table td.faas-tt-req { padding: 3px 8px; }
        .faas-req-input { width: 58px; padding: 3px 6px; font-size: 12px; font-weight: 700; text-align: right; color: #3730a3;
            border: 1px solid #c7d2fe; border-radius: 8px; background: #fff; }
        .faas-tag-table td.faas-tt-del, .faas-tag-table th.faas-tt-del { width: 28px; padding: 0 6px 0 0; text-align: center; }
        .faas-tagm-x { border: 0; background: transparent; color: #94a3b8; width: 22px; height: 22px; border-radius: 50%; font-size: 17px; line-height: 1; cursor: pointer; padding: 0; }
        .faas-tagm-x:hover { background: rgba(239,68,68,.15); color: #dc2626; }
        .faas-req-sum { display: inline-block; min-width: 58px; padding: 3px 6px; font-size: 12px; font-weight: 800; text-align: right; color: #3730a3;
            background: rgba(99,102,241,.08); border-radius: 8px; cursor: help; }
        .faas-req-input:focus { outline: none; border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.2); }
        .faas-chip { display: inline-block; min-width: 38px; padding: 2px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 800; text-align: center; }
        .faas-chip--active { background: #dbeafe; color: #1d4ed8; }
        .faas-chip--zero   { background: #f1f5f9; color: #94a3b8; }
        .faas-chip--good   { background: #dcfce7; color: #166534; }
        .faas-chip--warn   { background: #fef3c7; color: #92400e; }
        .faas-chip--bad    { background: #fee2e2; color: #b91c1c; }
        .faas-chip--none   { background: transparent; color: #cbd5e1; }
        .faas-chip--reqr-ok  { background: #dcfce7; color: #166534; }
        .faas-chip--reqr-gap { background: #ffedd5; color: #c2410c; }
        .faas-opt-count { margin-left: auto; padding-left: 10px; font-size: 11px; font-weight: 600; color: #6b7280; }
        #facebook-all-ads-table .faas-media-more { display: inline-flex; align-items: center; justify-content: center; min-width: 30px; height: 30px; padding: 0 6px;
            border-radius: 15px; background: #e5e7eb; color: #111827; font-size: 12px; font-weight: 600; cursor: pointer; }
        #facebook-all-ads-table .faas-media-more:hover { background: #d1d5db; }
        #faas-media-modal { position: fixed; inset: 0; z-index: 20000; background: rgba(17,24,39,.55); display: flex; align-items: center; justify-content: center; padding: 20px; }
        #faas-media-modal .faas-mm-box { background: #fff; border-radius: 10px; width: 100%; max-width: 760px; max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 20px 50px rgba(0,0,0,.3); }
        #faas-media-modal .faas-mm-head { display: flex; align-items: center; justify-content: space-between; padding: 12px 16px; border-bottom: 1px solid #e5e7eb; }
        #faas-media-modal .faas-mm-title { font-weight: 600; font-size: 14px; color: #111827; }
        #faas-media-modal .faas-mm-title small { color: #6b7280; font-weight: 400; }
        #faas-media-modal .faas-mm-close { border: 0; background: transparent; font-size: 24px; line-height: 1; cursor: pointer; color: #6b7280; }
        #faas-media-modal .faas-mm-grid { padding: 16px; overflow-y: auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 12px; }
        #faas-media-modal .faas-mm-item { position: relative; aspect-ratio: 1 / 1; cursor: pointer; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb; background: #f3f4f6; display: flex; align-items: center; justify-content: center; }
        #faas-media-modal .faas-mm-item img { width: 100%; height: 100%; object-fit: cover; display: block; }
        #faas-media-modal .faas-mm-item:hover { border-color: #2563eb; }
        #faas-media-modal .faas-mm-play { position: absolute; right: 6px; bottom: 6px; width: 24px; height: 24px; border-radius: 50%; background: #111827; color: #fff; font-size: 10px; display: flex; align-items: center; justify-content: center; }
        #facebook-all-ads-table .tabulator-cell[tabulator-field="media"] { padding: 2px 4px; white-space: normal; }
        #facebook-all-ads-table .tabulator-col .tabulator-col-content { padding: 4px 4px; }

        /* Campaign name → green dot + hover popup */
        .faas-name-dot {
            display: block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            color: #16a34a;
        }
        .faas-name-dot::before {
            content: '';
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            margin-right: 6px;
            background: currentColor;
            vertical-align: middle;
        }
        .faas-name-dot.is-active   { color: #16a34a; }
        .faas-name-dot.is-inactive { color: #dc2626; }
        .faas-name-dot:hover { text-decoration: underline; }
        .faas-name-dot.copied { color: #0d6efd; }
        /* Campaign ID dot: just the dot, small hit area, no underline */
        .faas-name-dot.faas-id-dot { display: inline-block; max-width: none; padding: 3px 10px; }
        .faas-name-dot.faas-id-dot::before { margin-right: 0; width: 10px; height: 10px; }
        .faas-name-dot.faas-id-dot:hover { text-decoration: none; filter: brightness(0.85); }
        #faasNamePopup.is-inactive { border-top-color: #dc2626; }
        #faasNamePopup {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 2000;
            width: max-content;
            min-width: 220px;
            max-width: min(480px, 90vw);
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.25);
            border-top: 4px solid #16a34a;
            padding: 12px 16px;
            text-align: center;
            pointer-events: none;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.12s ease;
        }
        #faasNamePopup.show { opacity: 1; visibility: visible; }
        .faas-name-popup-title { font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 6px; }
        .faas-name-popup-text { font-size: 14px; font-weight: 600; color: #111827; word-break: break-word; }
        .faas-name-popup-hint { font-size: 10px; color: #9ca3af; margin-top: 8px; }

        @media (max-width: 991.98px) {
            #faas-table-wrapper {
                height: 60vh;
                min-height: 280px;
            }
            .faas-stat-badge {
                font-size: 11px;
                padding: 5px 8px;
            }
            #faas-search {
                flex: 1 1 140px;
                min-width: 110px;
                max-width: 220px;
            }
        }

        @media (max-width: 575.98px) {
            .faas-range .form-control {
                width: 52px;
            }
            .faas-sheet .card-body {
                padding-left: 0.65rem;
                padding-right: 0.65rem;
            }
            .faas-sheet > .card > .card-body:last-child {
                padding: 0;
            }
        }

        .faas-tag-chip, .faas-tag-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.3;
            max-width: 100%;
        }
        .faas-tag-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 3px;
            justify-content: center;
            cursor: pointer;
            min-height: 22px;
        }
        .faas-tag-col-filter {
            border: 0;
            background: transparent;
            color: #9ca3af;
            padding: 0 2px;
            line-height: 1;
            cursor: pointer;
        }
        .faas-tag-col-filter.is-on {
            color: #2563eb;
        }
        .faas-tagm {
            overflow: visible !important;
            max-height: none !important;
        }
        /* Tag choices stay in a short list. More tags scroll inside it
           instead of stretching the menu down the sheet. */
        .faas-tag-filter-list {
            list-style: none;
            margin: 0;
            padding: 6px 0 2px;
            /* Full height: grows to fit every tag, scrolls only past the screen. */
            max-height: calc(100vh - 150px);
            overflow-y: auto;
            overscroll-behavior: contain;
        }
        #faasTagFilterSearch {
            font-size: 12px;
        }
        .faas-tag-popover {
            position: fixed;
            z-index: 1080;
            display: flex;
            flex-direction: column;
            min-width: 220px;
            max-width: 280px;
            max-height: 320px;
            background: #fff;
            border: 1px solid rgba(0,0,0,.12);
            border-radius: 8px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16);
            padding: 0;
        }
        .faas-tag-pop-list {
            overflow-y: auto;
            padding: 6px;
        }
        .faas-tag-pop-row {
            display: flex;
            align-items: center;
            gap: 2px;
        }
        .faas-tag-pop-row label {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
            min-width: 0;
            padding: 4px 6px;
            margin: 0;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
        }
        .faas-tag-pop-row label span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .faas-tag-pop-x {
            border: 0;
            background: transparent;
            color: #9ca3af;
            line-height: 1;
            padding: 2px 4px;
            font-size: 14px;
        }
        .faas-tag-pop-x:hover { color: #dc2626; }
        .faas-tag-pop-create {
            display: flex;
            gap: 4px;
            padding: 6px;
            border-top: 1px solid #e5e7eb;
        }
        .faas-tag-pop-create input { flex: 1; min-width: 0; }
        .faas-tag-pop-error {
            padding: 0 8px 6px;
            color: #dc2626;
            font-size: 11px;
        }
        .faas-tag-pop-error:empty { display: none; }

        /* Columns panel — shared with the Amazon analytics page. */
        @include('partials.analytics-column-visibility', ['colVisPart' => 'css'])
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => $pageTitle,
        'sub_title'  => $pageSubtitle,
    ])

    <div class="toast-container"></div>

    <div class="row">
        <div class="col-12 faas-sheet">
        {{-- Off-screen per-creator tag badges (Tag Rahul · <tag> · Active / M Ads) — read by the ATE badge picker. --}}
        <div id="faasAceTagBadges" aria-hidden="true"
             style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;"></div>
        <div class="card shadow-sm">
            <div class="card-body py-1">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 faas-badge-row">
                    @php
                        // Yesterday / Projected tiles. Values come from the real daily
                        // Meta insights (period-stats endpoint) for the visible
                        // campaigns; the L30 card below is the live sheet totals.
                        $faasPeriodCards = [
                            'yesterday' => ['title' => 'Yesterday (PDT)', 'p' => 'Y ', 'tip' => 'Yesterday in PDT (Meta daily insights)'],
                            'projected' => ['title' => 'Projected · L7 ÷ 7 × 30', 'p' => '', 'tip' => 'Projected = last 7 PDT days of Meta daily insights ÷ days with data × 30'],
                        ];
                        $faasPeriodItems = [
                            ['bgt',   'BGT',      'Sum of Sbgt (suggested budget) snapshots'],
                            ['bid',   'AVG BID',  'Avg bid = spend ÷ clicks (avg CPC)'],
                            ['cvr',   'CVR%',     'CVR% = sold ÷ clicks'],
                            ['acos',  'ACOS%',    'ACOS% = spend ÷ sales'],
                            ['ctr',   'CTR%',     'CTR% = clicks ÷ impressions'],
                            ['impr',  'IMPR',     'Impressions'],
                            ['clicks','CLICKS',   'Clicks'],
                            ['sold',  'SOLD',     'Units sold'],
                            ['sales', 'SALES',    'Sales'],
                            ['spend', 'SPEND',    'Spend'],
                            ['cps',   'CPS',      'CPS = spend ÷ sold'],
                        ];
                    @endphp
                    <div class="faas-cards faas-badges flex-grow-1" id="faasSummaryCards">
                        <div class="faas-card faas-card--yesterday">
                            <div class="faas-card-title" id="faasYesterdayTitle">{{ $faasPeriodCards['yesterday']['title'] }}</div>
                            <div class="faas-card-tiles">
                                @foreach ($faasPeriodItems as [$k, $label, $tip])
                                    @php
                                        // Yesterday tile → metric key understood by badge-history?source=daily.
                                        $faasHistMetric = ['clicks' => 'clk', 'bgt' => 'sbgt'][$k] ?? $k;
                                    @endphp
                                    <span class="faas-kpi-tile faas-y-hist" id="faasKpi_yesterday_{{ $k }}" data-ace-label="Yesterday {{ $label }}" data-period="yesterday" data-kpi="{{ $k }}"
                                          data-hist="{{ $faasHistMetric }}" data-hist-label="Y {{ $label }}"
                                          title="{{ $faasPeriodCards['yesterday']['tip'] }} · {{ $tip }} · Click for daily history">Y {{ $label }}:<span class="faas-kpi-val">—</span></span>
                                @endforeach
                            </div>
                        </div>

                        {{-- L30 ENABLED: same sums as L30 ALL, but only over the ACTIVE
                             (enabled) campaigns of the visible rows. Filled by updateMetricBadges(). --}}
                        <div class="faas-card faas-card--l30 faas-card--enabled">
                            <div class="faas-card-title" title="Active (enabled) campaigns among the visible rows">L30 Enabled</div>
                            <div class="faas-card-tiles">
                                @foreach ([
                                    ['n',       'Count',     'Enabled (active) campaigns among the visible rows', 'faas-kpi-tile--active'],
                                    ['bgt',     'BGT',       'Sum of Sbgt across the enabled campaigns', ''],
                                    ['avgbid',  'AVG BID',   'Avg bid = Spend / Clicks (enabled campaigns)', ''],
                                    ['impr',    'Impr',      'Impressions (enabled campaigns)', ''],
                                    ['clicks',  'Clicks',    'Clicks (enabled campaigns)', ''],
                                    ['spend',   'Spend',     'Spend (enabled campaigns)', ''],
                                    ['sales',   'Sales',     'Sales (enabled campaigns)', ''],
                                    ['sold',    'Sold',      'Sold (enabled campaigns)', ''],
                                    ['acos',    'Acos%',     'Spend ÷ Sales (enabled campaigns)', ''],
                                    ['ctr',     'CTR',       'Clicks ÷ Impressions (enabled campaigns)', ''],
                                    ['cvr',     'CVR%',      'Sold ÷ Clicks (enabled campaigns)', ''],
                                    ['cps',     'CPS',       'Spend ÷ Sold (enabled campaigns)', ''],
                                    ['ltspend', 'LT Spend',  'Lifetime spend of the enabled campaigns', 'faas-kpi-tile--lifetime'],
                                    ['ltsales', 'LT Sales',  'Lifetime sales of the enabled campaigns', 'faas-kpi-tile--lifetime'],
                                    ['ltacos',  'LT Acos%',  'Lifetime spend ÷ lifetime sales (enabled campaigns)', 'faas-kpi-tile--lifetime'],
                                    ['ltctr',   'LT CTR',    'Lifetime clicks ÷ lifetime impressions (enabled campaigns)', 'faas-kpi-tile--lifetime'],
                                    ['ltsold',  'LT Sold',   'Lifetime purchases of the enabled campaigns', 'faas-kpi-tile--lifetime'],
                                    ['ltcvr',   'LT CVR',    'Lifetime purchases ÷ lifetime clicks (enabled campaigns)', 'faas-kpi-tile--lifetime'],
                                    ['ltcps',   'LT CPS',    'Lifetime spend ÷ lifetime purchases (enabled campaigns)', 'faas-kpi-tile--lifetime'],
                                ] as [$ek, $elabel, $etip, $ecls])
                                    <span class="faas-kpi-tile {{ $ecls }}" id="faasEnBadge_{{ $ek }}" data-ace-label="L30 Enabled {{ $elabel }}" title="{{ $etip }}">{{ $elabel }}:<span class="faas-kpi-val" id="faasEn_{{ $ek }}">—</span></span>
                                @endforeach
                            </div>
                        </div>

                        {{-- L30 ALL: live sums of ALL the visible rows (after search /
                             header filters), updated by updateMetricBadges(). --}}
                        <div class="faas-card faas-card--l30 faas-card--all">
                            <div class="faas-card-title">L30 All</div>
                            <div class="faas-card-tiles">
                                <span id="faasCountBadge" data-ace-label="L30 All Count" class="faas-kpi-tile faas-kpi-tile--count"
                                      title="Visible row count">Count:<span class="faas-kpi-val" id="faasCountValue">0</span></span>
                                <span id="faasActiveBadge" data-ace-label="L30 All Active" class="faas-kpi-tile faas-kpi-tile--active"
                                      title="Active campaigns among the visible rows">Active:<span class="faas-kpi-val" id="faasActiveValue">0</span></span>
                                <span id="faasAvgBidBadge" data-ace-label="L30 All AVG BID" class="faas-kpi-tile"
                                      title="Avg bid = Spend / Clicks (visible rows)">AVG BID:<span class="faas-kpi-val" id="faasAvgBidValue">$0</span></span>
                                <span id="faasImpressionsBadge" data-ace-label="L30 All Impr" data-metric="impr" data-label="Impr"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">Impr:<span class="faas-kpi-val" id="faasImpressionsValue">0</span></span>
                                <span id="faasClicksBadge" data-ace-label="L30 All Clicks" data-metric="clk" data-label="Clicks"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">Clicks:<span class="faas-kpi-val" id="faasClicksValue">0</span></span>
                                <span id="faasSpendBadge" data-ace-label="L30 All Spend" data-metric="spend" data-label="Spend"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">Spend:<span class="faas-kpi-val" id="faasSpendValue">$0</span></span>
                                <span id="faasSalesBadge" data-ace-label="L30 All Sales" data-metric="sales" data-label="Sales"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">Sales:<span class="faas-kpi-val" id="faasSalesValue">$0</span></span>
                                <span id="faasSoldBadge" data-ace-label="L30 All Sold" data-metric="sold" data-label="Sold"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">Sold:<span class="faas-kpi-val" id="faasSoldValue">0</span></span>
                                <span id="faasAcosBadge" data-ace-label="L30 All Acos%" data-metric="acos" data-label="ACOS"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">Acos%:<span class="faas-kpi-val" id="faasAcosValue">0%</span></span>
                                <span id="faasCtrBadge" data-ace-label="L30 All CTR" data-metric="ctr" data-label="CTR"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">CTR:<span class="faas-kpi-val" id="faasCtrValue">0%</span></span>
                                <span id="faasCvrBadge" data-ace-label="L30 All CVR%" data-metric="cvr" data-label="CVR"
                                      class="faas-kpi-tile badge-chart-link"
                                      title="Click for 32-day trend">CVR%:<span class="faas-kpi-val" id="faasCvrValue">0%</span></span>
                                <span id="faasCpsBadge" data-ace-label="L30 All CPS" class="faas-kpi-tile"
                                      title="CPS = Spend / Sold (visible rows)">CPS:<span class="faas-kpi-val" id="faasCpsValue">$0</span></span>
                                <span id="faasBgtBadge" data-ace-label="L30 All BGT" class="faas-kpi-tile"
                                      title="Sum of Sbgt (suggested budget) across the visible rows">BGT:<span class="faas-kpi-val" id="faasBgtValue">$0</span></span>
                                <span id="faasLtSpendBadge" data-ace-label="L30 All LT Spend" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="Lifetime Spend = all-time Meta ad spend of the visible campaigns">LT Spend:<span class="faas-kpi-val" id="faasLtSpendValue">$0</span></span>
                                <span id="faasLtSalesBadge" data-ace-label="L30 All LT Sales" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="Lifetime Sales = all-time Meta purchase value of the visible campaigns">LT Sales:<span class="faas-kpi-val" id="faasLtSalesValue">$0</span></span>
                                <span id="faasLtAcosBadge" data-ace-label="L30 All LT Acos%" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="Lifetime Acos = lifetime spend ÷ lifetime sales of the visible campaigns">LT Acos%:<span class="faas-kpi-val" id="faasLtAcosValue">0%</span></span>
                                <span id="faasLtCtrBadge" data-ace-label="L30 All LT CTR" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="Lifetime CTR = lifetime clicks ÷ lifetime impressions of the visible campaigns">LT CTR:<span class="faas-kpi-val" id="faasLtCtrValue">0%</span></span>
                                <span id="faasLtSoldBadge" data-ace-label="L30 All LT Sold" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="LT Sold = all-time Meta purchases (orders from the ads) of the visible campaigns">LT Sold:<span class="faas-kpi-val" id="faasLtSoldValue">0</span></span>
                                <span id="faasLtCvrBadge" data-ace-label="L30 All LT CVR" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="LT CVR = lifetime purchases ÷ lifetime clicks of the visible campaigns">LT CVR:<span class="faas-kpi-val" id="faasLtCvrValue">0%</span></span>
                                <span id="faasLtCpsBadge" data-ace-label="L30 All LT CPS" class="faas-kpi-tile faas-kpi-tile--lifetime"
                                      title="LT CPS = lifetime spend ÷ lifetime purchases of the visible campaigns">LT CPS:<span class="faas-kpi-val" id="faasLtCpsValue">—</span></span>
                            </div>
                        </div>

                        <div class="faas-card faas-card--projected">
                            <div class="faas-card-title" id="faasProjectedTitle">{{ $faasPeriodCards['projected']['title'] }}</div>
                            <div class="faas-card-tiles">
                                @foreach ($faasPeriodItems as [$k, $label, $tip])
                                    <span class="faas-kpi-tile" id="faasKpi_projected_{{ $k }}" data-ace-label="Projected {{ $label }}" data-period="projected" data-kpi="{{ $k }}" title="{{ $faasPeriodCards['projected']['tip'] }} · {{ $tip }}">{{ $label }}:<span class="faas-kpi-val">—</span></span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Second toolbar row — sits between the badge strip and
                 the table headers. Same card so the borders flow as
                 one continuous chrome. --}}
            <div class="card-body py-1 border-top">
                {{-- Order: Type · Search · Sbgt (2nd-last) · Stat (last) --}}
                <div class="d-flex align-items-center flex-wrap gap-2 faas-filter-row">
                    <div class="faas-actions">
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                    type="button"
                                    id="faasColumnsBtn"
                                    data-bs-toggle="dropdown"
                                    data-bs-auto-close="outside"
                                    aria-expanded="false"
                                    title="Columns">
                                <i class="fas fa-eye"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end px-2 py-1"
                                id="faasColumnDropdownMenu"
                                aria-labelledby="faasColumnsBtn">
                                <li class="text-muted small px-2 py-1">Loading…</li>
                            </ul>
                        </div>
                        <button type="button"
                                class="btn btn-sm btn-outline-primary"
                                data-bs-toggle="modal"
                                data-bs-target="#sbgtRuleModal"
                                title="Edit Lifetime ACOS → Sbgt brackets">
                            <i class="fas fa-sliders-h me-1"></i>Rule
                        </button>
                        <button type="button"
                                id="faasPushSbgtBtn"
                                class="btn btn-sm btn-warning text-dark"
                                title="Update each campaign's daily budget on Meta to its Sbgt value">
                            <i class="fas fa-cloud-upload-alt me-1"></i>Push
                        </button>
                        <button type="button"
                                id="faasAutoPushBtn"
                                class="btn btn-sm btn-outline-secondary"
                                aria-pressed="false"
                                title="When ON, every ACTIVE campaign whose Meta budget differs from Sbgt is forced to Sbgt (on page load and every 30 min). When OFF the difference is only flagged with a red triangle in Meta Bgt.">
                            Auto Push: OFF
                        </button>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-success dropdown-toggle"
                                    type="button"
                                    id="faasExportBtn"
                                    data-bs-toggle="dropdown"
                                    data-bs-auto-close="true"
                                    aria-expanded="false"
                                    title="Export visible rows and columns">
                                <i class="fas fa-file-export me-1"></i>Export
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end py-1"
                                aria-labelledby="faasExportBtn">
                                <li>
                                    <button type="button"
                                            class="dropdown-item"
                                            id="faasExportCsvBtn">
                                        <i class="fas fa-file-csv me-2 text-muted"></i>Export CSV
                                    </button>
                                </li>
                                <li>
                                    <button type="button"
                                            class="dropdown-item"
                                            id="faasExportExcelBtn">
                                        <i class="fas fa-file-excel me-2 text-muted"></i>Export Excel
                                    </button>
                                </li>
                            </ul>
                        </div>
                        <button type="button"
                                class="btn btn-sm btn-success"
                                data-bs-toggle="modal"
                                data-bs-target="#faasUploadModal"
                                title="Upload">
                            <i class="fas fa-cloud-upload-alt"></i>
                        </button>
                    </div>
                    {{-- Bulk-set the CH (channel) on the selected rows, or
                         every visible row when none are checked. --}}
                    <button type="button"
                            class="btn btn-sm btn-outline-info"
                            style="flex-shrink:0;"
                            data-bs-toggle="modal"
                            data-bs-target="#bulkChModal"
                            title="Set CH (FB / Insta) on the selected or visible rows">
                        <i class="fas fa-layer-group me-1"></i>Bulk CH
                    </button>

                    {{-- Type multi-select. Uses the AD_TYPE_COLORS
                         palette for the leading dot and shortAdType()
                         for compact labels. --}}
                    <div class="dropdown faas-sbgt-dropdown" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle"
                                type="button"
                                id="faasTypeFilterBtn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Filter rows by Ad Type">
                            <span id="faasTypeFilterLabel">Type: all</span>
                        </button>
                        <ul class="dropdown-menu px-2 py-1"
                            id="faasTypeFilterMenu"
                            aria-labelledby="faasTypeFilterBtn"
                            style="max-height:300px; overflow-y:auto; min-width:200px;">
                            <li class="d-flex justify-content-between align-items-center px-2 pt-1 pb-2 border-bottom">
                                <button type="button" class="btn btn-link btn-sm p-0" id="faasTypeFilterAll">All</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted" id="faasTypeFilterClear">None</button>
                            </li>
                        </ul>
                    </div>

                    <div class="dropdown faas-sbgt-dropdown" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle"
                                type="button"
                                id="faasB2bFilterBtn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Filter rows by B2B / B2C">
                            <span id="faasB2bFilterLabel">B2B / B2C: all</span>
                        </button>
                        <ul class="dropdown-menu px-2 py-1"
                            id="faasB2bFilterMenu"
                            aria-labelledby="faasB2bFilterBtn"
                            style="max-height:300px; overflow-y:auto; min-width:200px;">
                            <li class="d-flex justify-content-between align-items-center px-2 pt-1 pb-2 border-bottom">
                                <button type="button" class="btn btn-link btn-sm p-0" id="faasB2bFilterAll">All</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted" id="faasB2bFilterClear">None</button>
                            </li>
                        </ul>
                    </div>

                    {{-- Same checkbox dropdown as Type and Creator. --}}
                    <div class="dropdown faas-sbgt-dropdown" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle"
                                type="button"
                                id="faasTagFilterBtn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Filter rows by one or more tags">
                            <span id="faasTagFilterLabel">Tags: all</span>
                        </button>
                        <ul class="dropdown-menu faas-tagm"
                            id="faasTagFilterMenu"
                            aria-labelledby="faasTagFilterBtn"
                            style="width:max-content; min-width:0; max-width:95vw;">
                            <li class="faas-tagm-head">
                                <div class="faas-tagm-title"><i class="fas fa-tags"></i> Tags</div>
                                <div class="faas-tagm-actions">
                                    <button type="button" class="faas-tagm-link" id="faasTagFilterAll">Select all</button>
                                    <button type="button" class="faas-tagm-link is-muted" id="faasTagFilterClear">Clear</button>
                                    <button type="button" class="faas-tagm-close" id="faasTagModalClose" aria-label="Close">&times;</button>
                                </div>
                            </li>
                            <li class="faas-tagm-badges" id="faasTagBadges" aria-live="polite"></li>
                            <li class="faas-tagm-search">
                                <i class="fas fa-search"></i>
                                <input type="search"
                                       id="faasTagFilterSearch"
                                       placeholder="Search tags"
                                       autocomplete="off"
                                       aria-label="Search tags">
                            </li>
                            <li class="p-0">
                                <div class="faas-tag-filter-list">
                                    <table class="faas-tag-table">
                                        <thead>
                                            <tr>
                                                <th class="faas-tt-name">Tag <small>(active campaigns)</small></th>
                                                <th title="Req = Mariya's Req + Rahul's Req (edit each in their own Tags filter)">Req</th>
                                                <th title="Active campaigns with this tag">Active</th>
                                                <th>LT Spend</th>
                                                <th>LT Sales</th>
                                                <th>LT Acos</th>
                                                <th>LT CTR</th>
                                                <th>LT Sold</th>
                                                <th>LT CVR</th>
                                                <th>LT CPS</th>
                                                <th title="M Ads = Req − Active (never below 0)">M Ads</th>
                                                <th class="faas-tt-del" aria-label="Delete tag"></th>
                                            </tr>
                                        </thead>
                                        <tbody id="faasTagFilterList" data-faas-filter-list></tbody>
                                    </table>
                                </div>
                            </li>
                        </ul>
                    </div>

                    {{-- One Tags filter per creator (Mariya / Rahul): the same Tags table, but
                         every count / LT stat / M Ads only covers that creator's campaigns, and
                         ticking tags shows only that creator's campaigns that carry them. --}}
                    @foreach ($creatorOptions as $ci => $co)
                    <div class="dropdown faas-sbgt-dropdown faas-ctag-dd" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle faas-ctag-btn"
                                type="button"
                                id="faasCtagBtn{{ $ci }}"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Tags of {{ $co['name'] }}'s campaigns">
                            <span class="faas-ctag-label">{{ $co['name'] }} tags: all</span>
                        </button>
                        <ul class="dropdown-menu faas-tagm faas-ctag-menu"
                            id="faasCtagMenu{{ $ci }}"
                            data-creator="{{ $co['name'] }}"
                            aria-labelledby="faasCtagBtn{{ $ci }}"
                            style="width:max-content; min-width:0; max-width:95vw;">
                            <li class="faas-tagm-head">
                                <div class="faas-tagm-title"><i class="fas fa-tags"></i> Tags · {{ $co['name'] }}</div>
                                <div class="faas-tagm-actions">
                                    <button type="button" class="faas-tagm-link faas-ctag-all">Select all</button>
                                    <button type="button" class="faas-tagm-link is-muted faas-ctag-clear">Clear</button>
                                    <button type="button" class="faas-tagm-close faas-ctag-close" aria-label="Close">&times;</button>
                                </div>
                            </li>
                            <li class="faas-tagm-badges faas-ctag-badges" aria-live="polite"></li>
                            <li class="faas-tagm-search">
                                <i class="fas fa-search"></i>
                                <input type="search" class="faas-ctag-search" placeholder="Search tags" autocomplete="off" aria-label="Search tags">
                            </li>
                            <li class="p-0">
                                <div class="faas-tag-filter-list">
                                    <table class="faas-tag-table">
                                        <thead>
                                            <tr>
                                                <th class="faas-tt-name">Tag <small>({{ $co['name'] }}'s active campaigns)</small></th>
                                                <th title="Req — editable, default 10 (shared with the Tags filter)">Req</th>
                                                <th title="Active campaigns of {{ $co['name'] }} with this tag">Active</th>
                                                <th>LT Spend</th>
                                                <th>LT Sales</th>
                                                <th>LT Acos</th>
                                                <th>LT CTR</th>
                                                <th>LT Sold</th>
                                                <th>LT CVR</th>
                                                <th>LT CPS</th>
                                                <th title="M Ads = Req − Active (never below 0)">M Ads</th>
                                                <th class="faas-tt-del" aria-label="Delete tag"></th>
                                            </tr>
                                        </thead>
                                        <tbody class="faas-ctag-list" data-faas-filter-list></tbody>
                                    </table>
                                </div>
                            </li>
                        </ul>
                    </div>
                    @endforeach

                    {{-- Creator multi-select (Mariya / Rahul). --}}
                    <div class="dropdown faas-sbgt-dropdown" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle"
                                type="button"
                                id="faasCreatorFilterBtn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Filter rows by Creator">
                            <span id="faasCreatorFilterLabel">Creator: all</span>
                        </button>
                        <ul class="dropdown-menu px-2 py-1"
                            id="faasCreatorFilterMenu"
                            aria-labelledby="faasCreatorFilterBtn"
                            style="max-height:300px; overflow-y:auto; min-width:180px;">
                            <li class="d-flex justify-content-between align-items-center px-2 pt-1 pb-2 border-bottom">
                                <button type="button" class="btn btn-link btn-sm p-0" id="faasCreatorFilterAll">All</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted" id="faasCreatorFilterClear">None</button>
                            </li>
                        </ul>
                    </div>

                    @if ($canManageAdTypes)
                    <button type="button"
                            class="btn btn-sm btn-outline-primary"
                            style="flex-shrink:0;"
                            data-bs-toggle="modal"
                            data-bs-target="#faasAddTypeModal"
                            title="Create a Type and add it to the dropdown">
                        <i class="fas fa-plus me-1"></i>Add Type
                    </button>
                    <button type="button"
                            class="btn btn-sm btn-outline-primary"
                            style="flex-shrink:0;"
                            data-bs-toggle="modal"
                            data-bs-target="#faasAddB2bModal"
                            title="Create a B2B / B2C option and add it to the dropdown">
                        <i class="fas fa-plus me-1"></i>Add B2B / B2C
                    </button>
                    @endif

                    {{-- Global search — fills the horizontal space
                         between the leading filters and the trailing
                         Sbgt/Stat selectors. --}}
                    <input type="text"
                           id="faas-search"
                           class="form-control form-control-sm"
                           placeholder="Search"
                           title="Search across all columns"
                           autocomplete="off">

                    {{-- CTR % min-max range filter. --}}
                    <div class="d-flex align-items-center gap-1 faas-range" title="Filter rows by CTR %">
                        <span class="small fw-semibold text-muted">CTR%</span>
                        <input type="number" id="faasCtrMin" class="form-control form-control-sm" placeholder="Min" min="0" step="0.01" inputmode="decimal">
                        <span class="text-muted">–</span>
                        <input type="number" id="faasCtrMax" class="form-control form-control-sm" placeholder="Max" min="0" step="0.01" inputmode="decimal">
                    </div>

                    {{-- CVR % min-max range filter. --}}
                    <div class="d-flex align-items-center gap-1 faas-range" title="Filter rows by CVR %">
                        <span class="small fw-semibold text-muted">CVR%</span>
                        <input type="number" id="faasCvrMin" class="form-control form-control-sm" placeholder="Min" min="0" step="0.01" inputmode="decimal">
                        <span class="text-muted">–</span>
                        <input type="number" id="faasCvrMax" class="form-control form-control-sm" placeholder="Max" min="0" step="0.01" inputmode="decimal">
                    </div>

                    {{-- Spend $ min-max range filter. --}}
                    <div class="d-flex align-items-center gap-1 faas-range" title="Filter rows by Spend $">
                        <span class="small fw-semibold text-muted">Spend$</span>
                        <input type="number" id="faasSpendMin" class="form-control form-control-sm" placeholder="Min" min="0" step="1" inputmode="decimal">
                        <span class="text-muted">–</span>
                        <input type="number" id="faasSpendMax" class="form-control form-control-sm" placeholder="Max" min="0" step="1" inputmode="decimal">
                    </div>

                    {{-- ACOS % min-max range filter. --}}
                    <div class="d-flex align-items-center gap-1 faas-range" title="Filter rows by ACOS %">
                        <span class="small fw-semibold text-muted">ACOS%</span>
                        <input type="number" id="faasAcosMin" class="form-control form-control-sm" placeholder="Min" min="0" step="1" inputmode="decimal">
                        <span class="text-muted">–</span>
                        <input type="number" id="faasAcosMax" class="form-control form-control-sm" placeholder="Max" min="0" step="1" inputmode="decimal">
                    </div>

                    {{-- Sbgt-band multi-select (penultimate). --}}
                    <div class="dropdown faas-sbgt-dropdown" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle"
                                type="button"
                                id="faasSbgtFilterBtn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Filter rows by suggested-budget band">
                            <span id="faasSbgtFilterLabel">Sbgt: all</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end px-2 py-1"
                            id="faasSbgtFilterMenu"
                            aria-labelledby="faasSbgtFilterBtn"
                            style="max-height:300px; overflow-y:auto; min-width:200px;">
                            <li class="d-flex justify-content-between align-items-center px-2 pt-1 pb-2 border-bottom">
                                <button type="button" class="btn btn-link btn-sm p-0" id="faasSbgtFilterAll">All</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted" id="faasSbgtFilterClear">None</button>
                            </li>
                        </ul>
                    </div>

                    {{-- Status multi-select (last). --}}
                    <div class="dropdown faas-sbgt-dropdown" style="flex-shrink:0;">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle"
                                type="button"
                                id="faasStatusFilterBtn"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-bs-strategy="fixed"
                                aria-expanded="false"
                                title="Filter rows by Status">
                            <span id="faasStatusFilterLabel">Stat: all</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end px-2 py-1"
                            id="faasStatusFilterMenu"
                            aria-labelledby="faasStatusFilterBtn"
                            style="max-height:300px; overflow-y:auto; min-width:200px;">
                            <li class="d-flex justify-content-between align-items-center px-2 pt-1 pb-2 border-bottom">
                                <button type="button" class="btn btn-link btn-sm p-0" id="faasStatusFilterAll">All</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted" id="faasStatusFilterClear">None</button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="card-body" style="padding: 0;">
                <div id="faas-table-wrapper">
                    <div id="facebook-all-ads-table"></div>
                </div>
            </div>
        </div>
        </div>
    </div>

@if ($canManageAdTypes)
{{-- ── Add Type modal ─────────────────────────────────────────────── --}}
<div class="modal fade"
     id="faasAddTypeModal"
     tabindex="-1"
     aria-labelledby="faasAddTypeModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="faasAddTypeModalLabel">Add Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="faasNewTypeName" class="form-label small fw-semibold">Type name</label>
                <input type="text"
                       id="faasNewTypeName"
                       class="form-control"
                       maxlength="32"
                       placeholder="e.g. RETARGETING"
                       autocomplete="off">
                <div id="faasAddTypeError" class="text-danger small mt-2"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="faasAddTypeSave">Save</button>
            </div>
        </div>
    </div>
</div>
<div class="modal fade"
     id="faasAddB2bModal"
     tabindex="-1"
     aria-labelledby="faasAddB2bModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="faasAddB2bModalLabel">Add B2B / B2C</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="faasNewB2bName" class="form-label small fw-semibold">Option name</label>
                <input type="text"
                       id="faasNewB2bName"
                       class="form-control"
                       maxlength="32"
                       placeholder="e.g. B2B"
                       autocomplete="off">
                <div id="faasAddB2bError" class="text-danger small mt-2"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" id="faasAddB2bSave">Save</button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ── Upload Sheet modal ─────────────────────────────────────────── --}}
<div class="modal fade"
     id="faasUploadModal"
     tabindex="-1"
     aria-labelledby="faasUploadModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#1877f2,#0d5cb6);color:#fff;">
                <h5 class="modal-title" id="faasUploadModalLabel">
                    <i class="fas fa-cloud-upload-alt me-2"></i>Upload Sheet
                </h5>
                <button type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal"
                        aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="faasUploadForm" enctype="multipart/form-data">
                    @csrf
                    <div class="row g-2">
                        <div class="col-12 col-md-5">
                            <label for="faasUploadType" class="form-label small fw-semibold">Upload type</label>
                            <select id="faasUploadType" name="upload_type" class="form-select" required>
                                <option value="">— select —</option>
                                <option value="campaign">📣 Campaign</option>
                                <option value="spend">💰 Spend</option>
                                <option value="sales">🛒 Sales</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-7">
                            <label for="faasFile" class="form-label small fw-semibold">Choose a file</label>
                            <input type="file"
                                   name="file"
                                   id="faasFile"
                                   class="form-control"
                                   required>
                        </div>
                    </div>
                    <div class="faas-meta mt-2">
                        Accepts <strong>CSV, TSV, TXT, XLSX, XLS, ODS</strong> — or anything tab / comma /
                        semicolon / pipe separated. First non-empty row = header.
                    </div>
                    <div id="faasUploadStatus" class="mt-3"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="button"
                        id="faasUploadBtn"
                        class="btn btn-primary">
                    <i class="fas fa-upload me-1"></i>
                    Upload
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── SBGT Rule modal ──────────────────────────────────────────────
     Edit the ACOS-bracket → Suggested-budget bands. Persisted to
     facebook_sbgt_rules (key="facebook_all"). On save we re-fetch the
     table data so the Sbgt column reflects the new rule immediately. --}}
<div class="modal fade"
     id="sbgtRuleModal"
     tabindex="-1"
     aria-labelledby="sbgtRuleModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#1877f2,#0d5cb6);color:#fff;">
                <h5 class="modal-title" id="sbgtRuleModalLabel">
                    <i class="fas fa-sliders-h me-2"></i>Sbgt Rule — Lifetime ACOS % + Spend → Suggested Budget
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Each row is a band. Pick <strong>&gt;</strong>, <strong>&gt;=</strong>,
                    <strong>&lt;</strong>, <strong>&lt;=</strong>, or <strong>=</strong>
                    on Lifetime ACOS From, Lifetime ACOS To, and LT Spend. Rows are checked
                    <strong>top to bottom</strong>; the first band whose three
                    comparisons all match the campaign gets its Sbgt.
                    <strong>Lifetime ACOS</strong> = all-time spend ÷ all-time sales (the
                    Lifetime Acos column); <strong>LT Spend</strong> is the lifetime spend (the LT Spend column).
                    A campaign with no lifetime data yet falls back to its L30 ACOS and L30 spend.
                    <strong>Sbgt 0</strong> pauses the campaign on Meta automatically
                    (default pause band: LT ACOS &gt;= 80% and LT Spend &gt;= $30).
                    <strong>AUDIT NOW</strong> shows in Audit Req when Spend is above $15
                    and ACOS is red (above 40%).
                    Use <code>9999</code> with <code>&lt;=</code> on ACOS <em>To</em> for a catch-all.
                </p>

                <table class="table table-sm table-bordered align-middle mb-0" id="sbgt-rule-table">
                    <thead class="table-light">
                        <tr>
                            <th style="width:40px;">#</th>
                            <th style="width:110px;">Lifetime ACOS%</th>
                            <th style="min-width:180px;">Lifetime ACOS From (%)</th>
                            <th style="min-width:180px;">Lifetime ACOS To (%)</th>
                            <th style="min-width:170px;" title="Lifetime spend (the LT Spend column)">LT Spend</th>
                            <th style="width:90px;">Sbgt</th>
                            <th style="width:120px;"></th>
                        </tr>
                    </thead>
                    <tbody id="sbgt-bands-body"></tbody>
                </table>

                <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="sbgt-add-band-btn">
                    <i class="fas fa-plus me-1"></i>Add band
                </button>

                <p class="small text-danger mb-0 mt-2 d-none" id="sbgt-rule-err"></p>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-sm btn-primary" id="sbgt-rule-save-btn">
                    <i class="fas fa-save me-1"></i>Save Rule
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Push SBGT result modal ──────────────────────────────────────
     Opens after the Push SBGT call completes. Lists every campaign
     attempted and whether the Meta API accepted the new daily_budget. --}}
<div class="modal fade"
     id="sbgtResultModal"
     tabindex="-1"
     aria-labelledby="sbgtResultModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#1877f2,#0d5cb6);color:#fff;">
                <h5 class="modal-title" id="sbgtResultModalLabel">
                    <i class="fas fa-cloud-upload-alt me-2"></i>Push SBGT — Results
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-2 mb-3" id="sbgt-result-summary">
                    {{-- filled by JS: pushed / failed / skipped pills --}}
                </div>
                <table class="table table-sm table-bordered align-middle" id="sbgt-result-table">
                    <thead class="table-light">
                        <tr>
                            <th style="width:40px;">#</th>
                            <th>Campaign ID</th>
                            <th style="width:90px;">Sbgt</th>
                            <th style="width:110px;">Status</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody id="sbgt-result-body"></tbody>
                </table>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- ── Bulk CH modal ───────────────────────────────────────────────
     Sets the CH (channel) column on every row currently visible in the
     table (after Type / Search / Sbgt / Stat filters) in one go. The
     same per-campaign propagation as the inline dropdown applies. --}}
<div class="modal fade"
     id="bulkChModal"
     tabindex="-1"
     aria-labelledby="bulkChModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#1877f2,#0d5cb6);color:#fff;">
                <h5 class="modal-title" id="bulkChModalLabel">
                    <i class="fas fa-layer-group me-2"></i>Bulk update CH
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">
                    Applies the chosen channel to
                    <span id="bulkChScope" class="fw-semibold text-dark">all visible rows</span>.
                    Tick the row checkboxes to target only those; otherwise every
                    row currently visible (after the Type / Search / Sbgt / Stat
                    filters) is used.
                    <span id="bulkChCount" class="fw-semibold text-dark">0</span>
                    campaign(s) will be updated.
                </p>
                <div class="mb-3">
                    <label for="bulkChValue" class="form-label fw-semibold">Channel (CH)</label>
                    <select id="bulkChValue" class="form-select">
                        <option value="">— Clear (remove CH) —</option>
                        @foreach (($chOptions ?? ['FB', 'Insta']) as $opt)
                            <option value="{{ $opt }}">{{ $opt === 'FB Shop' ? 'FB Shop In Channel' : $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="bulkChError" class="alert alert-danger py-2 small d-none mb-0"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="bulkChApplyBtn" class="btn btn-sm btn-info text-white">
                    <i class="fas fa-check me-1"></i>Apply to visible rows
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Campaign Audit modal ────────────────────────────────────────
     Opens when the Audit cell is clicked. Renders the AUDIT_CHECKLIST
     items as point-weighted checkboxes with a live total, plus a
     comments box and an inline history list of the last 50 audits. --}}
<div class="modal fade"
     id="auditModal"
     tabindex="-1"
     aria-labelledby="auditModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#1877f2,#0d5cb6);color:#fff;">
                <h5 class="modal-title" id="auditModalLabel">
                    <i class="fas fa-clipboard-check me-2"></i>
                    Audit Req — <span id="auditCampaignName" class="fw-normal opacity-75"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="badge bg-secondary">Campaign ID: <code id="auditCampaignId" class="text-white"></code></span>
                    <span class="badge bg-light text-dark border">
                        Live score:
                        <strong id="auditLiveScore">0%</strong>
                        <small class="text-muted">(<span id="auditLiveEarned">0</span>/<span id="auditLiveTotal">0</span> pts)</small>
                    </span>
                </div>

                <div class="table-responsive border rounded mb-2">
                    <table class="table table-sm align-middle mb-0" id="auditChecklistTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px;"></th>
                                <th>Check</th>
                                <th style="min-width:200px;">Notes</th>
                                <th class="text-end" style="width:80px;">Points</th>
                                <th style="width:36px;"></th>
                            </tr>
                        </thead>
                        <tbody id="auditChecklistBody"></tbody>
                    </table>
                </div>

                {{-- Manually add a custom check + point row to the checklist
                     above. Added rows are scored and saved alongside the
                     built-in checklist items. --}}
                <div class="d-flex flex-wrap align-items-end gap-2 mb-3 p-2 border rounded bg-light">
                    <div class="flex-grow-1" style="min-width:200px;">
                        <label class="form-label small text-muted mb-1">Add custom check</label>
                        <input type="text" id="auditCustomLabel"
                               class="form-control form-control-sm"
                               placeholder="e.g. Landing page loads under 3s">
                    </div>
                    <div style="width:90px;">
                        <label class="form-label small text-muted mb-1">Points</label>
                        <input type="number" id="auditCustomWeight" min="0" step="1" value="5"
                               class="form-control form-control-sm text-end">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="auditAddCustomBtn">
                        <i class="fas fa-plus me-1"></i>Add
                    </button>
                </div>

                <label class="form-label small text-muted mb-1">Audit details</label>
                <textarea id="auditComments"
                          class="form-control form-control-sm"
                          rows="4"
                          placeholder="Record whatever you need to note for this audit…"></textarea>
                <div class="form-text">Date and time are saved automatically with this entry.</div>

                <hr class="my-3">
                <h6 class="small text-uppercase text-muted mb-2">Audit history</h6>
                <div id="auditHistoryEmpty" class="small text-muted d-none">No prior audits for this campaign.</div>
                <div class="table-responsive border rounded" id="auditHistoryWrap">
                    <table class="table table-sm mb-0" id="auditHistoryTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width:160px;">When</th>
                                <th style="width:160px;">By</th>
                                <th class="text-end" style="width:80px;">Score</th>
                                <th>Comments</th>
                            </tr>
                        </thead>
                        <tbody id="auditHistoryBody"></tbody>
                    </table>
                </div>

            </div>
            <div class="modal-footer py-2">
                {{-- Lives in the footer (not at the bottom of the scrolling body) so a
                     failed Save is always visible right next to the button. --}}
                <p class="small text-danger fw-semibold mb-0 me-auto d-none" id="auditError" role="alert"></p>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-sm btn-primary" id="auditSaveBtn">
                    <i class="fas fa-save me-1"></i>Save Audit
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── Badge history chart modal ───────────────────────────────────
     Same line-chart idea as /all-marketplace-master: clickable badge
     opens this modal, /facebook-all-ads-sheet/badge-history feeds it,
     and Chart.js draws a 32-day rolling line with dots (green = up,
     red = down, grey = flat), a dashed median line, and a side panel
     showing HIGHEST / MEDIAN / LOWEST. --}}
<div class="modal fade p-0"
     id="badgeChartModal"
     tabindex="-1"
     aria-labelledby="badgeChartModalLabel"
     aria-hidden="true">
    <div class="modal-dialog shadow-none m-0 mx-0">
        <div class="modal-content">
            <div class="modal-header py-2" style="background:#0d6efd;color:#fff;">
                <h6 class="modal-title fw-bold" id="badgeChartModalLabel">
                    <i class="fas fa-chart-line me-1"></i>
                    <span id="badgeChartTitle">Trend</span>
                </h6>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <select id="badgeChartRange" class="form-select form-select-sm" style="width:120px;">
                        <option value="7">7 Days</option>
                        <option value="30" selected>30 Days</option>
                        <option value="31">31 Days</option>
                        <option value="32">32 Days</option>
                        <option value="35">35 Days</option>
                        <option value="60">60 Days</option>
                        <option value="90">90 Days</option>
                        <option value="0">Lifetime</option>
                    </select>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
            </div>
            <div class="modal-body p-0">
                <div class="d-flex">
                    <div style="flex:1; min-height:300px; padding:8px;">
                        <canvas id="badgeChartCanvas"></canvas>
                        <p class="text-center text-muted small mb-0 d-none" id="badgeChartEmpty">
                            No history available for this metric in the selected window.
                        </p>
                    </div>
                    <div style="width:120px; border-left:1px solid #dee2e6; padding:14px 10px; text-align:center; font-family:'Inter',system-ui,sans-serif;">
                        <div class="small text-uppercase fw-bold" style="color:#dc3545;">Highest</div>
                        <div class="fs-5 fw-bold" id="badgeChartHighest">—</div>
                        <hr class="my-2">
                        <div class="small text-uppercase fw-bold" style="color:#6c757d;">Median</div>
                        <div class="fs-5 fw-bold" id="badgeChartMedian">—</div>
                        <hr class="my-2">
                        <div class="small text-uppercase fw-bold" style="color:#198754;">Lowest</div>
                        <div class="fs-5 fw-bold" id="badgeChartLowest">—</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    @include('partials.analytics-column-visibility', ['colVisPart' => 'script'])
</script>
<script>
    (function () {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
                        || document.querySelector('input[name="_token"]')?.value
                        || '';

        // Page-specific config (set by the controller).
        const PAGE_TYPE = @json($pageType);
        // Channel lens ('FB' | 'Insta' | null) — sent to the dxxata feed as
        // ?ch=… so the server filters rows by the CH column.
        const CH_FILTER = @json($chFilter);
        const B2B_FILTER = @json($b2bFilter);
        // Dropdown choices on this page. On Video/Carousal pages this is a
        // restricted subset so users can't pick a value that would make the
        // row disappear from the page they're currently looking at.
        const AD_TYPES  = @json($allowedAdTypes);
        const CAN_MANAGE_AD_TYPES = @json((bool) $canManageAdTypes);
        const ADD_TYPE_SENTINEL = '__add_type__';
        const B2B_OPTIONS = @json($b2bB2cOptions);
        const ADD_B2B_SENTINEL = '__add_b2b__';
        const B2B_COLORS = {
            'B2B': { bg: '#dbeafe', fg: '#1e40af' },
            'B2C': { bg: '#dcfce7', fg: '#166534' },
        };
        const AD_TYPE_COLORS = {
            'GROUP VIDEO':     { bg: '#dbeafe', fg: '#1e40af' },
            'GROUP CAROUSAL':  { bg: '#dcfce7', fg: '#166534' },
            'PARENT VIDEO':    { bg: '#fef3c7', fg: '#92400e' },
            'PARENT CAROUSAL': { bg: '#fce7f3', fg: '#9d174d' },
            'MUSIC STORE':     { bg: '#ede9fe', fg: '#5b21b6' },
            'MUSIC SCHOOL':    { bg: '#cffafe', fg: '#155e75' },
            'WHOLESALE':       { bg: '#ffedd5', fg: '#9a3412' },
            'DROPSHIP':        { bg: '#e0f2fe', fg: '#075985' },
        };
        const EXTRA_TYPE_PALETTE = [
            { bg: '#fef9c3', fg: '#854d0e' },
            { bg: '#fae8ff', fg: '#86198f' },
            { bg: '#d1fae5', fg: '#065f46' },
            { bg: '#fee2e2', fg: '#991b1b' },
            { bg: '#e0e7ff', fg: '#3730a3' },
        ];
        function adTypeColor(v) {
            if (AD_TYPE_COLORS[v]) return AD_TYPE_COLORS[v];
            let h = 0;
            const s = String(v || '');
            for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) >>> 0;
            return EXTRA_TYPE_PALETTE[h % EXTRA_TYPE_PALETTE.length];
        }
        function escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, function (c) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
            });
        }
        function adTypeEditorValues() {
            const values = { '': '— Select —' };
            (AD_TYPES || []).forEach(function (v) { values[v] = shortAdType(v); });
            if (CAN_MANAGE_AD_TYPES) values[ADD_TYPE_SENTINEL] = '+ Add type…';
            return values;
        }
        // CH (channel) dropdown — which platform the campaign runs on.
        const CH_OPTIONS = @json($chOptions ?? ['FB', 'Insta']);
        // Creator dropdown — who made the ad. [{ name, avatar }]
        const CREATOR_OPTIONS = @json($creatorOptions);
        function creatorAvatarHtml(name) {
            const opt = (CREATOR_OPTIONS || []).find(o => o.name === name);
            if (opt && opt.avatar) {
                return `<img class="faas-creator-avatar" src="${escapeHtml(opt.avatar)}" alt="${escapeHtml(name)}" title="${escapeHtml(name)}">`;
            }
            const initial = escapeHtml(String(name || '?').charAt(0).toUpperCase());
            return `<span class="faas-creator-initial" title="${escapeHtml(name)}">${initial}</span>`;
        }
        // Photo only — no name text in the cell.
        function formatCreatorCell(cell) {
            const v = cell.getValue();
            if (!v) return '<span class="text-muted small">—</span>';
            return creatorAvatarHtml(v);
        }

        // Saved tags. The same list feeds the manager, the Tags filter,
        // and the per-campaign picker. Mutations replace this array so
        // every section updates without a reload.
        let SHEET_TAGS = @json($sheetTags);
        const tagSaveSeq = {};
        let tagPopoverCid = '';
        // Bumped on every local catalog change so a slower tags fetch
        // cannot put an older list back over a tag just created here.
        let tagCatalogGen = 0;
        let tagRefreshSeq = 0;

        function setSheetTags(tags, selected) {
            tagCatalogGen++;
            SHEET_TAGS = Array.isArray(tags) ? tags.slice() : [];
            if (typeof buildTagFilter === 'function') buildTagFilter();
            const el = document.getElementById('faasTagPopover');
            if (el && tagPopoverCid && !el.classList.contains('d-none')) {
                paintTagPopover(el, tagPopoverCid, selected || popoverSelectedNames(el));
            }
        }
        function faasTagError(message) {
            const el = document.querySelector('#faasTagPopover .faas-tag-pop-error');
            if (el) el.textContent = message || '';
            // Delete from a Tags modal: the popover is not open, so tell the user directly.
            const popOpen = document.getElementById('faasTagPopover');
            if (message && (!popOpen || popOpen.classList.contains('d-none'))) alert(message);
        }
        function popoverSelectedNames(el) {
            if (!el) return [];
            return [...el.querySelectorAll('input[type="checkbox"]:checked')].map(cb => cb.value);
        }
        function tagJson(url, body) {
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(body || {}),
            }).then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || data.success === false) {
                    const err = new Error(data.message || `HTTP ${r.status}`);
                    err.payload = data;
                    throw err;
                }
                return data;
            });
        }
        function deleteSheetTag(tag) {
            if (tag.is_default) {
                faasTagError(tag.name + ' is a default tag and stays available.');
                return;
            }
            if (!window.confirm('Delete the tag “' + tag.name + '”? It will be removed from every campaign.')) return;
            const el = document.getElementById('faasTagPopover');
            const selected = new Set(popoverSelectedNames(el));
            selected.delete(tag.name);
            tagJson('/facebook-all-ads-sheet/tags/' + tag.id + '/delete', {})
                .then(data => {
                    removeTagFromRows(data.removed || tag.name);
                    setSheetTags(data.tags, selected);
                })
                .catch(err => {
                    faasTagError(err.message || 'Could not delete tag.');
                    if (err.payload && Array.isArray(err.payload.tags)) setSheetTags(err.payload.tags, selected);
                });
        }
        function addSheetTagFromPopover() {
            const el = document.getElementById('faasTagPopover');
            const input = el?.querySelector('.faas-tag-create-input');
            const name = (input?.value || '').trim();
            if (!name) {
                faasTagError('Enter a tag name.');
                input?.focus();
                return;
            }
            const btn = el.querySelector('.faas-tag-create-btn');
            if (btn) btn.disabled = true;
            const selected = new Set(popoverSelectedNames(el));
            tagJson('/facebook-all-ads-sheet/tags', { name })
                .then(data => {
                    const saved = (data.tag && data.tag.name) || name;
                    selected.add(saved);
                    if (input) input.value = '';
                    setSheetTags(data.tags, selected);
                    saveCampaignTags(tagPopoverCid, [...selected]);
                    const err = document.querySelector('#faasTagPopover .faas-tag-pop-error');
                    if (err) err.textContent = data.duplicate ? (data.message || 'That tag is already saved.') : '';
                    document.querySelector('#faasTagPopover .faas-tag-create-input')?.focus();
                })
                .catch(err => faasTagError(err.message || 'Could not save tag.'))
                .finally(() => { if (btn) btn.disabled = false; });
        }
        function removeTagFromRows(name) {
            if (!tabulator || !name) return;
            tabulator.getRows().forEach(row => {
                const tags = row.getData().tags;
                if (!Array.isArray(tags) || !tags.includes(name)) return;
                row.update({ tags: tags.filter(t => t !== name) });
            });
            tagFilterSelected.delete(name);
            Object.keys(creatorTagSel).forEach(function (n) { creatorTagSel[n].delete(name); });
        }
        function applyTagsToCampaign(cid, names) {
            if (!tabulator) return;
            const next = names.slice();
            tabulator.getRows().forEach(row => {
                if (rowCampaignId(row.getData()) === String(cid)) {
                    row.update({ tags: next });
                }
            });
        }
        function formatTagsCell(cell) {
            const data = cell.getRow().getData() || {};
            if (data._unattributed) return '';
            const tags = Array.isArray(data.tags) ? data.tags : [];
            if (!rowCampaignId(data)) {
                return '<span class="text-muted small">—</span>';
            }
            if (!tags.length) {
                return '<span class="faas-tag-cell"><span class="text-muted small">+ Tag</span></span>';
            }
            const chips = tags.map(name => {
                const c = adTypeColor(name);
                return `<span class="faas-tag-pill" style="background:${c.bg};color:${c.fg}">${escapeHtml(name)}</span>`;
            }).join('');
            return `<span class="faas-tag-cell">${chips}</span>`;
        }
        function tagPopoverEl() {
            let el = document.getElementById('faasTagPopover');
            if (!el) {
                el = document.createElement('div');
                el.id = 'faasTagPopover';
                el.className = 'faas-tag-popover d-none';
                document.body.appendChild(el);
            }
            return el;
        }
        function closeTagPopover() {
            tagPopoverCid = '';
            const el = document.getElementById('faasTagPopover');
            if (el) el.classList.add('d-none');
        }
        function paintTagPopover(el, cid, selected) {
            const typed = el.querySelector('.faas-tag-create-input')?.value || '';
            el.innerHTML = '';
            const list = document.createElement('div');
            list.className = 'faas-tag-pop-list';
            if (!(SHEET_TAGS || []).length) {
                const empty = document.createElement('div');
                empty.className = 'small text-muted px-1 py-1';
                empty.textContent = 'No tags yet. Add one below.';
                list.appendChild(empty);
            }
            (SHEET_TAGS || []).forEach(tag => {
                const row = document.createElement('div');
                row.className = 'faas-tag-pop-row';
                const label = document.createElement('label');
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.value = tag.name;
                cb.checked = selected.has(tag.name);
                cb.addEventListener('change', () => {
                    saveCampaignTags(cid, popoverSelectedNames(el));
                });
                const text = document.createElement('span');
                text.textContent = tag.name;
                label.append(cb, text);
                row.appendChild(label);
                if (!tag.is_default) {
                    const del = document.createElement('button');
                    del.type = 'button';
                    del.className = 'faas-tag-pop-x';
                    del.title = 'Delete tag';
                    del.setAttribute('aria-label', 'Delete ' + tag.name);
                    del.textContent = '×';
                    del.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        deleteSheetTag(tag);
                    });
                    row.appendChild(del);
                }
                list.appendChild(row);
            });
            const create = document.createElement('div');
            create.className = 'faas-tag-pop-create';
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'form-control form-control-sm faas-tag-create-input';
            input.maxLength = 48;
            input.placeholder = 'New tag';
            input.autocomplete = 'off';
            input.value = typed;
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    addSheetTagFromPopover();
                }
            });
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-primary faas-tag-create-btn';
            btn.title = 'Create tag';
            btn.textContent = '+';
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                addSheetTagFromPopover();
            });
            create.append(input, btn);
            const err = document.createElement('div');
            err.className = 'faas-tag-pop-error';
            el.append(list, create, err);
        }
        function openFaasTagPopover(cell) {
            const data = cell.getRow().getData() || {};
            if (data._unattributed) return;
            const cid = rowCampaignId(data);
            if (!/^\d{6,}$/.test(cid)) return;
            const el = tagPopoverEl();
            tagPopoverCid = cid;
            paintTagPopover(el, cid, new Set(Array.isArray(data.tags) ? data.tags : []));
            el.classList.remove('d-none');
            const rect = cell.getElement().getBoundingClientRect();
            const width = el.offsetWidth || 220;
            const height = el.offsetHeight || 160;
            let top = rect.bottom + 4;
            if (top + height > window.innerHeight - 8) top = Math.max(8, rect.top - height - 4);
            let left = rect.left;
            if (left + width > window.innerWidth - 8) left = window.innerWidth - width - 8;
            el.style.top = top + 'px';
            el.style.left = Math.max(8, left) + 'px';
        }
        function saveCampaignTags(cid, names) {
            const seq = (tagSaveSeq[cid] || 0) + 1;
            tagSaveSeq[cid] = seq;
            const previous = [];
            if (tabulator) {
                const row = tabulator.getRows().find(r => rowCampaignId(r.getData()) === String(cid));
                if (row && Array.isArray(row.getData().tags)) previous.push(...row.getData().tags);
            }
            applyTagsToCampaign(cid, names);
            tagJson('/facebook-all-ads-sheet/tags/assign', { campaign_id: cid, tags: names })
                .then(data => {
                    if (tagSaveSeq[cid] !== seq) return;
                    applyTagsToCampaign(cid, Array.isArray(data.tags) ? data.tags : names);
                })
                .catch(err => {
                    if (tagSaveSeq[cid] !== seq) return;
                    applyTagsToCampaign(cid, previous);
                    faasTagError(err.message || 'Could not save tags.');
                });
        }
        document.addEventListener('click', e => {
            const pop = document.getElementById('faasTagPopover');
            if (!pop || pop.classList.contains('d-none')) return;
            if (pop.contains(e.target)) return;
            if (e.target.closest && e.target.closest('.faas-tag-cell, .tabulator-cell')) {
                const cell = e.target.closest('.tabulator-cell');
                if (cell && cell.querySelector('.faas-tag-cell, .faas-tag-pill')) return;
            }
            closeTagPopover();
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && !e.target.closest('.faas-tag-create-input')) closeTagPopover();
        });
        function onCreatorEdited(cell) {
            const row    = cell.getRow();
            const id     = row.getData()._id;
            const value  = cell.getValue() || '';
            const oldVal = cell.getOldValue() || '';
            if (!id) return;

            const fd = new FormData();
            fd.append('creator', value);
            fd.append('_token',  csrfToken);

            fetch(`/facebook-all-ads-sheet/${id}/creator`, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body:        fd,
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .catch(err => {
                row.update({ creator: oldVal });
                alert('Failed to save Creator: ' + err.message);
            });
        }
        // Media items of a campaign (falls back to the single thumbnail for older rows).
        function faasMediaItems(m) {
            if (!m || typeof m !== 'object') return [];
            if (Array.isArray(m.items) && m.items.length) return m.items;
            return (m.thumb || m.full) ? [{ type: m.type === 'video' ? 'video' : 'image', thumb: m.thumb, full: m.full, video_id: m.video_id }] : [];
        }
        function faasOpenMediaItem(it) {
            if (!it) return;
            const url = (it.type === 'video' && it.video_id)
                ? 'https://www.facebook.com/watch/?v=' + encodeURIComponent(it.video_id)
                : (it.full || it.thumb);
            if (url) window.open(url, '_blank', 'noopener');
        }
        // Modal listing every picture / video of a campaign.
        function faasOpenMediaModal(items, title) {
            const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            const old = document.getElementById('faas-media-modal');
            if (old) old.remove();
            const grid = items.map((it, i) => {
                const label = it.type === 'video' ? 'Video' : 'Image';
                const badge = it.type === 'video' ? '<span class="faas-mm-play"><i class="fas fa-play"></i></span>' : '';
                return '<div class="faas-mm-item" data-i="' + i + '" title="Open ' + label + ' ' + (i + 1) + '">'
                     + '<img loading="lazy" referrerpolicy="no-referrer" src="' + esc(it.thumb || it.full) + '" alt="' + label + '"'
                     + ' onerror="this.replaceWith(Object.assign(document.createElement(\'i\'),{className:\'fas fa-image\',style:\'color:#9ca3af;font-size:28px\'}))">'
                     + badge + '</div>';
            }).join('');
            const wrap = document.createElement('div');
            wrap.id = 'faas-media-modal';
            wrap.innerHTML = '<div class="faas-mm-box" role="dialog" aria-modal="true">'
                + '<div class="faas-mm-head"><span class="faas-mm-title">' + esc(title || 'Media') + ' <small>(' + items.length + ')</small></span>'
                + '<button type="button" class="faas-mm-close" aria-label="Close">&times;</button></div>'
                + '<div class="faas-mm-grid">' + grid + '</div></div>';
            const close = () => { wrap.remove(); document.removeEventListener('keydown', onKey); };
            const onKey = ev => { if (ev.key === 'Escape') close(); };
            wrap.addEventListener('click', ev => {
                if (ev.target === wrap || ev.target.closest('.faas-mm-close')) return close();
                const holder = ev.target.closest('.faas-mm-item');
                if (holder) faasOpenMediaItem(items[parseInt(holder.dataset.i, 10)]);
            });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(wrap);
        }
        // "Video 3 pic(s)" text + every URL, used by exports.
        function faasMediaText(m) {
            const items = faasMediaItems(m);
            if (!items.length) return '';
            return items.map(it => (it.type === 'video' && it.video_id)
                ? 'Video https://www.facebook.com/watch/?v=' + it.video_id
                : 'Image ' + (it.full || it.thumb || '')).join(' | ');
        }
        function onLandingPageEdited(cell) {
            const row    = cell.getRow();
            const cid    = rowCampaignId(row.getData());
            const value  = (cell.getValue() || '').toString().trim();
            const oldVal = cell.getOldValue() || '';
            if (!cid) return;

            const fd = new FormData();
            fd.append('campaign_id',  cid);
            fd.append('landing_page', value);
            fd.append('_token',       csrfToken);

            fetch('/facebook-all-ads-sheet/landing-page', {
                method:      'POST',
                credentials: 'same-origin',
                headers:     { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body:        fd,
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .then(data => {
                // Show the normalised URL and sync every row of this campaign.
                (tabulator ? tabulator.getRows() : []).forEach(r => {
                    if (rowCampaignId(r.getData()) === String(cid)) r.update({ landing_page: data.landing_page || '' });
                });
            })
            .catch(err => {
                row.update({ landing_page: oldVal });
                alert('Failed to save Landing page: ' + err.message);
            });
        }
        const CH_COLORS = {
            'FB':    { bg: '#e0e7ff', fg: '#3730a3' },  // indigo  → Facebook
            'Insta': { bg: '#fce7f3', fg: '#9d174d' },  // pink    → Instagram
            'FB Shop': { bg: '#dcfce7', fg: '#166534' }, // green   → FB Shop In Channel
        };
        // Stored value → label shown in the dropdown (the ch column is varchar(16))
        const CH_LABELS = { 'FB Shop': 'FB Shop In Channel' };
        // Frontend-only short labels for the Ad-Type column. The DB
        // and the rest of the code keep using the full strings — only
        // what the user sees is shortened.
        const AD_TYPE_LABELS = {
            'WHOLESALE':    'WHS',
            'DROPSHIP':     'Dropship',
            'MUSIC SCHOOL': 'M Sch',
            'MUSIC STORE':  'M Str',
        };
        function shortAdType(v) {
            if (!v) return v;
            if (AD_TYPE_LABELS[v]) return AD_TYPE_LABELS[v];
            const up = String(v).trim().toUpperCase();
            if (AD_TYPE_LABELS[up]) return AD_TYPE_LABELS[up];
            return v.replace(/^GROUP\b/,  'G')
                    .replace(/^PARENT\b/, 'P');
        }

        // Tabulator column visibility is shared across users via the
        // channel_tabulator_column_settings table (channel_name +
        // visibility JSON). Same endpoints as /ebay3-tabulator.
        const FAAS_COLUMN_CHANNEL    = 'facebook_all_ads_sheet';
        const COLUMN_VISIBILITY_URL  = '/tabulator-column-visibility';
        // In-memory copy of the saved map so every table rebuild can
        // re-apply it without an extra round trip.
        let savedColumnVisibility = {};

        let tabulator = null;

        // Weighted CTR / CVR averages over the whole merged dataset, refreshed by
        // faasComputeAverages() each time the table loads. They drive the CTR/CVR
        // flag colours (red < avg*0.80, magenta > avg*1.20, green in between).
        let faasAvgCtr = 0;
        let faasAvgCvr = 0;
        let faasAvgLtCtr = 0;   // weighted LIFETIME CTR (Σ lifetime clicks ÷ Σ lifetime impressions)
        let faasAvgLtCvr = 0;   // weighted LIFETIME CVR (Σ lifetime purchases ÷ Σ lifetime clicks)

        // Recompute the weighted averages from a raw row set (CTR = ΣCLK/ΣIMPR,
        // CVR = ΣSOLD/ΣCLK) — matches the toolbar CTR/CVR badge formulas.
        function faasComputeAverages(rows) {
            let impr = 0, clk = 0, sold = 0, ltImpr = 0, ltClk = 0, ltSold = 0;
            (rows || []).forEach(function (r) {
                impr += toNumber(r.IMPR);
                clk  += toNumber(r.CLK);
                sold += toNumber(r.SOLD);
                ltImpr += Number(r._lt_impr) || 0;
                ltClk  += Number(r._lt_clk)  || 0;
                ltSold += Number(r._lt_sold) || 0;
            });
            faasAvgLtCtr = ltImpr > 0 ? (ltClk / ltImpr) * 100 : 0;
            faasAvgLtCvr = ltClk  > 0 ? (ltSold / ltClk) * 100 : 0;
            faasAvgCtr = impr > 0 ? (clk / impr) * 100 : 0;
            faasAvgCvr = clk  > 0 ? (sold / clk) * 100 : 0;
        }

        // Wrap a CTR/CVR display string in a colour span relative to `avg`:
        //   red     value < avg*0.80  (or, when avg<=0, value == 0 — the floor)
        //   magenta value > avg*1.20  (or, when avg<=0, any value > 0)
        //   green   in between
        // Blank / non-numeric values render red "0%" so empty ratios still stand out.
        function faasFlagRatioHtml(rawValue, avg) {
            const hasVal = !(rawValue === null || rawValue === undefined || String(rawValue).trim() === '');
            const display = hasVal ? String(rawValue) : '0%';
            const value = toNumber(rawValue);
            let color;
            if (!isFinite(avg) || avg <= 0) {
                color = value > 0 ? '#d400d4' : '#dc2626';
            } else if (value < avg * 0.80) {
                color = '#dc2626';
            } else if (value > avg * 1.20) {
                color = '#d400d4';
            } else {
                color = '#16a34a';
            }
            return '<span style="color:' + color + ';font-weight:700;">' + display + '</span>';
        }

        // Current average ACOS (%) — mirrors the toolbar ACOS badge
        // (ΣSPEND / ΣSALES over the visible rows). Refreshed by
        // updateMetricBadges() and drives the Action column alert.
        let faasAvgAcos = 0;
        let faasReformatting = false;

        // Redo column (field `_action`): red alert triangle when the campaign is
        // paused by the pause rule (LT ACOS >= 80% and LT Spend >= $30).
        // CH / Type / B2B editors are off for the synthetic "Unattributed Meta orders" row.
        function faasRowEditable(cell) {
            return !((cell.getRow().getData() || {})._unattributed);
        }

        function formatActionCell(cell) {
            // Red alert when the campaign is paused by the Sbgt pause rule:
            //   LT ACOS >= 80%  AND  LT Spend >= $30
            // (row._pause = the server's rule verdict, so a pause band edited in the
            //  Sbgt Rule modal is honoured too).
            const row = cell.getRow().getData() || {};
            if (row._unattributed) return '';
            const hasLt   = row['Lifetime Acos'] != null && String(row['Lifetime Acos']).trim() !== ''
                         && row['Lifetime Spend'] != null && String(row['Lifetime Spend']).trim() !== '';
            const ltAcos  = hasLt ? toNumber(row['Lifetime Acos'])  : 0;
            const ltSpend = hasLt ? toNumber(row['Lifetime Spend']) : 0;
            if (row._pause || (hasLt && ltAcos >= 80 && ltSpend >= 30)) {
                const tip = hasLt
                    ? 'Pause rule: LT ACOS ' + Math.round(ltAcos) + '% >= 80% and LT Spend $' + Math.round(ltSpend) + ' >= $30'
                    : 'Paused by the Sbgt rule';
                return '<i class="fas fa-exclamation-triangle" title="' + tip + '"'
                     + ' style="color:#dc2626;font-size:15px;"></i>';
            }
            return '';
        }

        // Re-run the Action column formatter after the average ACOS changes
        // (filter / search / page-type switch). Guarded against re-entry so
        // the reformat can't loop back through updateMetricBadges.
        function faasReformatActionColumn() {
            if (!tabulator || faasReformatting) return;
            faasReformatting = true;
            try {
                // reformat() re-runs the row's cell formatters (incl. the
                // Action cell) against the freshly-updated faasAvgAcos, so
                // the alert reflects the current visible average live.
                (tabulator.getRows('active') || []).forEach(function (r) {
                    r.reformat();
                });
            } catch (e) { /* table not ready */ }
            faasReformatting = false;
        }

        // Render the Ad Type cell as a coloured pill — pill text uses
        // the short label (G VIDEO / P CAROUSAL / …), but the underlying
        // cell value stays the full string.
        function formatAdTypeCell(cell) {
            const v = cell.getValue();
            if (!v) {
                return '<span class="text-muted small">— Select —</span>';
            }
            const c     = adTypeColor(v);
            const label = escapeHtml(shortAdType(v));
            // Full type name on hover, since the label is abbreviated (M Sch / M Str / G… / P…).
            return `<span title="${escapeHtml(v)}" style="display:inline-block;padding:2px 10px;border-radius:999px;`
                 + `background:${c.bg};color:${c.fg};font-size:0.75rem;font-weight:600;">${label}</span>`;
        }

        // Render the CH (channel) cell as a coloured pill — FB / Insta.
        function formatChCell(cell) {
            const v = cell.getValue();
            if (!v) {
                return '<span class="text-muted small">— Select —</span>';
            }
            const c = CH_COLORS[v] || { bg: '#e5e7eb', fg: '#374151' };
            return `<span title="${CH_LABELS[v] || v}" style="display:inline-block;padding:2px 10px;border-radius:999px;white-space:nowrap;`
                 + `background:${c.bg};color:${c.fg};font-size:0.75rem;font-weight:600;">${v}</span>`;
        }

        // Renders the Status column (sourced from Meta's "Campaign
        // delivery") as a coloured dot. The full status text lives in
        // the title= tooltip so users can still hover to see it; the
        // header-filter dropdown also still shows the words.
        function formatStatusCell(cell) {
            const raw = (cell.getValue() ?? '').toString().trim();
            if (!raw) return '';
            // Normalise so "Not_delivering" / "not delivering" / etc.
            // all hit the same key.
            const key = raw.toLowerCase().replace(/[\s_-]+/g, '_');
            const dotColors = {
                'active'           : '#16a34a',  // green
                'inactive'         : '#ca8a04',  // mustard
                'archived'         : '#dc2626',  // red
                'not_delivering'   : '#2563eb',  // blue
            };
            const color = dotColors[key] || '#9ca3af'; // neutral grey for anything else
            const safe  = raw.replace(/</g, '&lt;');
            return `<span title="${safe}"`
                 + ` style="display:inline-block;width:12px;height:12px;border-radius:50%;`
                 + `background:${color};box-shadow:0 0 0 1px rgba(0,0,0,0.05);"></span>`;
        }

        // Cells in the Sbgt column get coloured text to match the ACOS-band
        // the row falls into. The colour comes from the hidden `_sbgt_color`
        // field set by the controller, so editing the rule (Sbgt-Rule modal)
        // re-paints the whole table after the next loadTable().
        function formatBandColoredCell(cell) {
            const value = cell.getValue();
            const color = cell.getRow().getData()._sbgt_color;
            const el    = cell.getElement();
            // Always reset background — we only colour the text now.
            el.style.background = '';
            if (color) {
                el.style.color      = color;
                el.style.fontWeight = '700';
            } else {
                // No band match → reset any leftover styling from a
                // previous render (in case the row was re-projected).
                el.style.color      = '';
                el.style.fontWeight = '';
            }
            return (value === null || value === undefined || value === '') ? '' : String(value);
        }

        // "Meta Bgt" = the daily budget really set on the campaign in Meta (live API).
        // Sbgt is only the rule's suggestion, so when the two differ the cell turns red
        // and the tooltip says what "Push SBGT" would set — no more guessing which
        // number is right.
        function formatMetaBgtCell(cell) {
            const v = cell.getValue();
            const data = cell.getRow().getData() || {};
            if (v === null || v === undefined || String(v).trim() === '') {
                return '<span style="color:#9ca3af;" title="No campaign-level daily budget on Meta (budget is on the ad sets, or the campaign is not on this ad account)">—</span>';
            }
            const text = String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;');
            if (data._bgt_diff) {
                const want = '$' + (Math.round(toNumber(data['Sbgt']) * 100) / 100);
                return '<span style="color:#dc2626;font-weight:700;" title="Meta has ' + text
                     + ' but the Sbgt rule says ' + want + ' — turn Auto Push ON (or click Push) to match it">' + text + ' &#9888;</span>';
            }
            return text;
        }

        function parseAcosPct(value) {
            if (value === null || value === undefined || String(value).trim() === '') {
                return null;
            }
            const n = parseFloat(String(value).replace(/[^0-9.\-]/g, ''));
            return Number.isFinite(n) ? n : null;
        }

        // ACOS column — fixed background bands (independent of Sbgt rule colours):
        // 0–10 magenta, 10–20 green, 20–30 light blue, 30–40 yellow,
        // 40–50 orange, 50–60 red, 60–70 purple, 70–80 indigo, 80–90 teal,
        // 90–100 brown, >100 near-black.
        const ACOS_BG_CLASSES = [
            'acos-bg-0-10', 'acos-bg-10-20', 'acos-bg-20-30',
            'acos-bg-30-40', 'acos-bg-40-50', 'acos-bg-50-60', 'acos-bg-60-70',
            'acos-bg-70-80', 'acos-bg-80-90', 'acos-bg-90-100', 'acos-bg-over-100',
        ];
        /** Same palette as the Acos column — used by rule ACOS% labels + filter dots. */
        function acosSchemaStyle(pct) {
            const n = Number(pct);
            if (!isFinite(n)) return { bg: '#6c757d', fg: '#fff' };
            if (n <= 10) return { bg: '#ec4899', fg: '#000' };
            if (n <= 20) return { bg: '#22c55e', fg: '#000' };
            if (n <= 30) return { bg: '#93c5fd', fg: '#000' };
            if (n <= 40) return { bg: '#facc15', fg: '#000' };
            return { bg: '#dc2626', fg: '#fff' };
        }
        /** Representative ACOS % for a rule band (midpoint of From–To). */
        function acosSchemaStyleForBand(from, to) {
            const a = Number(from);
            const b = Number(to);
            const lo = isFinite(a) ? a : 0;
            const hi = (isFinite(b) && b < 9000) ? b : (lo + 10);
            return acosSchemaStyle((lo + hi) / 2);
        }
        function formatAcosCell(cell) {
            const value = cell.getValue();
            const el    = cell.getElement();
            el.classList.remove(...ACOS_BG_CLASSES);

            const pct = parseAcosPct(value);
            if (pct !== null) {
                if (pct <= 10)      el.classList.add('acos-bg-0-10');
                else if (pct <= 20) el.classList.add('acos-bg-10-20');
                else if (pct <= 30) el.classList.add('acos-bg-20-30');
                else if (pct <= 40) el.classList.add('acos-bg-30-40');
                else if (pct <= 50) el.classList.add('acos-bg-40-50');
                else if (pct <= 60) el.classList.add('acos-bg-50-60');
                else if (pct <= 70) el.classList.add('acos-bg-60-70');
                else if (pct <= 80) el.classList.add('acos-bg-70-80');
                else if (pct <= 90) el.classList.add('acos-bg-80-90');
                else if (pct <= 100) el.classList.add('acos-bg-90-100');
                else                el.classList.add('acos-bg-over-100');
            }

            return (value === null || value === undefined || value === '') ? '' : String(value);
        }

        // Persist a row's chosen Ad Type to the backend on edit.
        let faasSuppressAdTypeEdit = false;
        let faasAddTypeOnSaved = null;

        function rememberAdType(name) {
            if (!name || AD_TYPES.includes(name)) return;
            AD_TYPES.push(name);
            buildTypeFilter();
        }

        function persistAdType(row, value, oldVal) {
            const id = row.getData()._id;
            if (!id) return;

            const fd = new FormData();
            fd.append('ad_type', value);
            fd.append('_token',  csrfToken);

            fetch(`/facebook-all-ads-sheet/${id}/ad-type`, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body:        fd,
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .catch(err => {
                row.update({ ad_type: oldVal });
                alert('Failed to save Ad Type: ' + err.message);
            });
        }

        function onAdTypeEdited(cell) {
            if (faasSuppressAdTypeEdit) return;
            const row    = cell.getRow();
            const value  = cell.getValue() || '';
            const oldVal = cell.getOldValue() || '';
            if (!row.getData()._id) return;

            if (value === ADD_TYPE_SENTINEL) {
                faasSuppressAdTypeEdit = true;
                row.update({ ad_type: oldVal });
                faasSuppressAdTypeEdit = false;
                openAddTypeModal(function (name) {
                    faasSuppressAdTypeEdit = true;
                    row.update({ ad_type: name });
                    faasSuppressAdTypeEdit = false;
                    persistAdType(row, name, oldVal);
                });
                return;
            }

            persistAdType(row, value, oldVal);
        }

        function openAddTypeModal(onSaved) {
            faasAddTypeOnSaved = typeof onSaved === 'function' ? onSaved : null;
            const input = document.getElementById('faasNewTypeName');
            const err   = document.getElementById('faasAddTypeError');
            if (input) input.value = '';
            if (err) err.textContent = '';
            const el = document.getElementById('faasAddTypeModal');
            if (!el || !window.bootstrap) return;
            window.bootstrap.Modal.getOrCreateInstance(el).show();
            setTimeout(function () { input && input.focus(); }, 200);
        }

        function saveNewAdType() {
            const input = document.getElementById('faasNewTypeName');
            const err   = document.getElementById('faasAddTypeError');
            const name  = (input?.value || '').trim();
            if (!name) {
                if (err) err.textContent = 'Enter a type name.';
                return;
            }
            const btn = document.getElementById('faasAddTypeSave');
            if (btn) btn.disabled = true;

            fetch('/facebook-all-ads-sheet/ad-types', {
                method:      'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept':       'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ name: name }),
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .then(data => {
                const saved = data.ad_type;
                if (Array.isArray(data.ad_types)) {
                    data.ad_types.forEach(rememberAdType);
                } else {
                    rememberAdType(saved);
                }
                const cb = faasAddTypeOnSaved;
                faasAddTypeOnSaved = null;
                const el = document.getElementById('faasAddTypeModal');
                if (el && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(el).hide();
                if (cb) cb(saved);
            })
            .catch(e => {
                if (err) err.textContent = e.message || 'Could not save type.';
            })
            .finally(() => { if (btn) btn.disabled = false; });
        }

        function b2bColor(v) {
            if (B2B_COLORS[v]) return B2B_COLORS[v];
            let h = 0;
            const s = String(v || '');
            for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) >>> 0;
            return EXTRA_TYPE_PALETTE[h % EXTRA_TYPE_PALETTE.length];
        }

        function formatB2bCell(cell) {
            const v = cell.getValue();
            if (!v) {
                return '<span class="text-muted small">— Select —</span>';
            }
            const c = b2bColor(v);
            return `<span style="display:inline-block;padding:2px 10px;border-radius:999px;`
                 + `background:${c.bg};color:${c.fg};font-size:0.75rem;font-weight:600;">${escapeHtml(v)}</span>`;
        }

        function b2bEditorValues() {
            const values = { '': '— Select —' };
            (B2B_OPTIONS || []).forEach(function (v) { values[v] = v; });
            if (CAN_MANAGE_AD_TYPES) values[ADD_B2B_SENTINEL] = '+ Add option…';
            return values;
        }

        function isB2bDataColumn(field) {
            const n = String(field || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
            return n.includes('B2B') && n.includes('B2C');
        }

        function rowCampaignId(data) {
            return String(
                (data && (data['CAMPAIGN ID'] || data._campaign_id || data['Campaign ID'] || data['Marketing campaign'] || data['Campaign activities'])) || ''
            );
        }

        function b2bRowPatch(value, data) {
            const patch = { b2b_b2c: value };
            Object.keys(data || {}).forEach(function (k) {
                if (isB2bDataColumn(k)) patch[k] = value;
            });
            return patch;
        }

        function rememberB2b(name) {
            const key = String(name || '').trim().toUpperCase();
            if (!key || B2B_OPTIONS.includes(key)) return;
            B2B_OPTIONS.push(key);
            buildB2bFilter();
        }

        let faasSuppressB2bEdit = false;
        let faasAddB2bOnSaved = null;

        function persistB2b(row, value, oldVal) {
            const id = row.getData()._id;
            if (!id) return;
            const fd = new FormData();
            fd.append('b2b_b2c', value);
            fd.append('_token', csrfToken);
            fetch(`/facebook-all-ads-sheet/${id}/b2b-b2c`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: fd,
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                const cid = String(data.campaign_id || rowCampaignId(row.getData()) || '');
                faasSuppressB2bEdit = true;
                if (tabulator && cid) {
                    tabulator.getRows().forEach(function (r) {
                        if (rowCampaignId(r.getData()) === cid) {
                            r.update(b2bRowPatch(value, r.getData()));
                        }
                    });
                } else {
                    row.update(b2bRowPatch(value, row.getData()));
                }
                faasSuppressB2bEdit = false;
            })
            .catch(err => {
                row.update({ b2b_b2c: oldVal });
                alert('Failed to save B2B / B2C: ' + err.message);
            });
        }

        function onB2bEdited(cell) {
            if (faasSuppressB2bEdit) return;
            const row = cell.getRow();
            const value = cell.getValue() || '';
            const oldVal = cell.getOldValue() || '';
            if (!row.getData()._id) return;
            if (value === ADD_B2B_SENTINEL) {
                faasSuppressB2bEdit = true;
                row.update({ b2b_b2c: oldVal });
                faasSuppressB2bEdit = false;
                openAddB2bModal(function (name) {
                    faasSuppressB2bEdit = true;
                    row.update({ b2b_b2c: name });
                    faasSuppressB2bEdit = false;
                    persistB2b(row, name, oldVal);
                });
                return;
            }
            persistB2b(row, value, oldVal);
        }

        function openAddB2bModal(onSaved) {
            faasAddB2bOnSaved = typeof onSaved === 'function' ? onSaved : null;
            const input = document.getElementById('faasNewB2bName');
            const err = document.getElementById('faasAddB2bError');
            if (input) input.value = '';
            if (err) err.textContent = '';
            const el = document.getElementById('faasAddB2bModal');
            if (!el || !window.bootstrap) return;
            window.bootstrap.Modal.getOrCreateInstance(el).show();
            setTimeout(function () { input && input.focus(); }, 200);
        }

        function saveNewB2bOption() {
            const input = document.getElementById('faasNewB2bName');
            const err = document.getElementById('faasAddB2bError');
            const name = (input?.value || '').trim();
            if (!name) {
                if (err) err.textContent = 'Enter an option name.';
                return;
            }
            const btn = document.getElementById('faasAddB2bSave');
            if (btn) btn.disabled = true;
            fetch('/facebook-all-ads-sheet/b2b-b2c-options', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ name: name }),
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .then(data => {
                const saved = data.b2b_b2c;
                if (Array.isArray(data.options)) {
                    data.options.forEach(rememberB2b);
                } else {
                    rememberB2b(saved);
                }
                const cb = faasAddB2bOnSaved;
                faasAddB2bOnSaved = null;
                const el = document.getElementById('faasAddB2bModal');
                if (el && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(el).hide();
                if (cb) cb(saved);
            })
            .catch(e => {
                if (err) err.textContent = e.message || 'Could not save option.';
            })
            .finally(() => { if (btn) btn.disabled = false; });
        }

        // Persist a row's chosen CH (channel) to the backend on edit.
        function onChEdited(cell) {
            const row    = cell.getRow();
            const id     = row.getData()._id;
            const value  = cell.getValue() || '';
            const oldVal = cell.getOldValue() || '';
            if (!id) return;

            const fd = new FormData();
            fd.append('ch',     value);
            fd.append('_token', csrfToken);

            fetch(`/facebook-all-ads-sheet/${id}/ch`, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body:        fd,
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .catch(err => {
                row.update({ ch: oldVal });
                alert('Failed to save CH: ' + err.message);
            });
        }

        function showStatus(html, type = 'info') {
            const cls = {
                info:    'alert-info',
                success: 'alert-success',
                error:   'alert-danger',
                warn:    'alert-warning',
            }[type] || 'alert-info';
            document.getElementById('faasUploadStatus').innerHTML =
                `<div class="alert ${cls} mb-0 py-2 small">${html}</div>`;
        }

        function clearStatus() {
            document.getElementById('faasUploadStatus').innerHTML = '';
        }

        function uploadTypeLabel(t) {
            if (t === 'campaign') return '📣 Campaign';
            if (t === 'spend')    return '💰 Spend';
            if (t === 'sales')    return '🛒 Sales';
            if (t === 'merged')   return '🔗 Merged';
            return '';
        }

        // The batch pill / row counter / batch dropdown were removed from
        // the toolbar. updateBatchPill is now a no-op so existing callers
        // (loadTable.then(...)) keep working without touching missing DOM.
        function updateBatchPill(batch) { /* no-op — pill removed from UI */ }

        // loadBatches still pings /batches (cheap) so the merged-view
        // logic and post-upload refresh stay correct, but we no longer
        // render the dropdown options anywhere.
        function loadBatches(selectedId = '__merged__') {
            return fetch('/facebook-all-ads-sheet/batches', { credentials: 'same-origin' })
                .then(r => r.json())
                .catch(() => ({}));
        }

        function loadTable(batchId = '__merged__') {
            const params = new URLSearchParams();
            // '__merged__' means "join latest Campaign + latest Spend" — send
            // `view=merged` instead of a real batch id.
            if (batchId === '__merged__' || !batchId) {
                params.set('view', 'merged');
            } else {
                params.set('batch_id', batchId);
            }
            if (PAGE_TYPE !== 'all') params.set('type', PAGE_TYPE);
            if (CH_FILTER) params.set('ch', CH_FILTER);
            if (B2B_FILTER) params.set('b2b', B2B_FILTER);
            const url = '/facebook-all-ads-sheet/data?' + params.toString();

            return fetch(url, { credentials: 'same-origin' })
                .then(r => r.json())
                .then(resp => {
                    if (!resp.success) {
                        showStatus('Failed to load data.', 'error');
                        return;
                    }
                    (resp.data || []).forEach(function (row) {
                        const v = row.b2b_b2c;
                        if (!v) return;
                        Object.keys(row).forEach(function (k) {
                            if (isB2bDataColumn(k)) row[k] = v;
                        });
                    });
                    updateBatchPill(resp.batch);
                    // Weighted CTR/CVR averages for the whole dataset — computed once
                    // per load so the cell flag colours are stable while filtering.
                    faasComputeAverages(resp.data || []);

                    // Numeric / metric columns get no per-column search box —
                    // a free-text filter on a number doesn't make sense and
                    // it eats vertical space under the header.
                    const NO_HEADER_FILTER = new Set([
                        'Campaign name',
                        'Acos', 'Sbgt', 'Meta Bgt', 'IMPR', 'CLK', 'CTR',
                        'SPEND', 'SALES', 'SOLD', 'CVR', 'CPS',
                        'Sessions', 'Shopify Sales', 'Shopify Sold',
                        'Lifetime Acos', 'Lifetime CTR', 'Lifetime Sales', 'Lifetime Spend',
                        'LT Sold', 'LT CVR', 'LT CPS',
                        'Price', 'GPFT$', 'GPFT%', 'LMP',
                    ]);
                    // Price / GPFT$ / GPFT% / LMP come from the Shopify B2C analytics page for the
                    // Shopify parent the campaign name starts with (hover shows which one).
                    // Grey "—" when no parent matches.
                    function formatShopifyParentCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#9ca3af;">—</span>';
                        }
                        const parent = String((cell.getRow().getData() || {})._shopify_parent || '')
                            .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                        // Round off to whole numbers: "$32.88" → "$33", "40.0%" → "40%".
                        const raw = String(v).trim();
                        const num = parseFloat(raw.replace(/[^\d.\-]/g, ''));
                        let shown = raw.replace(/&/g, '&amp;').replace(/</g, '&lt;');
                        if (isFinite(num)) {
                            shown = (raw.indexOf('$') !== -1 ? '$' : '')
                                  + Math.round(num).toLocaleString('en-US')
                                  + (raw.indexOf('%') !== -1 ? '%' : '');
                        }
                        return '<span title="Shopify B2C analytics — parent: ' + parent + ' (' + raw.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;') + ')">'
                             + shown + '</span>';
                    }
                    // Sessions (live Shopify): grey "—" when unavailable, otherwise the plain value.
                    function formatLiveShopifyCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#9ca3af;">—</span>';
                        }
                        // Round off to whole numbers: "$1,782.57" → "$1,783".
                        const raw = String(v).trim();
                        const num = parseFloat(raw.replace(/[^\d.\-]/g, ''));
                        if (isFinite(num)) {
                            const rounded = Math.round(num).toLocaleString('en-US');
                            return (raw.indexOf('$') !== -1 ? '$' : '') + rounded;
                        }
                        return raw.replace(/&/g, '&amp;').replace(/</g, '&lt;');
                    }
                    // Columns whose cell should be painted with the
                    // matched ACOS-band colour (Sbgt only — Acos uses
                    // fixed background bands via formatAcosCell).
                    const COLOR_BY_BAND = new Set(['Sbgt']);
                    // SPEND above $29 → red text so high-spend rows stand out.
                    function formatSpendCell(cell) {
                        const v = cell.getValue();
                        // No spend row for this campaign in the latest Meta
                        // export → show $0 instead of a blank cell.
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#6b7280;">$0</span>';
                        }
                        const text = String(v);
                        if (toNumber(v) > 29) {
                            return `<span style="color:#dc2626;font-weight:700;">${text.replace(/&/g, '&amp;').replace(/</g, '&lt;')}</span>`;
                        }
                        return text;
                    }
                    // Empty SALES → "$0" in red so missing-revenue rows
                    // jump out instead of looking like a blank cell.
                    function formatSalesCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#dc2626;font-weight:700;">$0</span>';
                        }
                        return String(v);
                    }
                    // Lifetime Sales / Spend: all-time Meta values shown as pill badges
                    // (sales green, spend red); a grey "—" when Meta has no lifetime row.
                    function faasLifetimePill(cell, bg, fg) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#9ca3af;">—</span>';
                        }
                        const text = String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;');
                        return '<span style="display:inline-block;padding:1px 8px;border-radius:999px;'
                             + 'background:' + bg + ';color:' + fg + ';font-weight:700;">' + text + '</span>';
                    }
                    function formatLifetimeSalesCell(cell) { return faasLifetimePill(cell, '#dcfce7', '#166534'); }
                    function formatLifetimeSpendCell(cell) { return faasLifetimePill(cell, '#fee2e2', '#991b1b'); }
                    // Same idea for SOLD — show "0" in red when no
                    // orders attribute to the row, without the $ prefix.
                    function formatSoldCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#dc2626;font-weight:700;">0</span>';
                        }
                        return String(v);
                    }
                    // CVR is a ratio — flag-coloured relative to the dataset average
                    // CVR (red below, magenta above, green in band). Blank → red "0%".
                    function formatCvrCell(cell) {
                        return faasFlagRatioHtml(cell.getValue(), faasAvgCvr);
                    }
                    // CTR flag-coloured relative to the dataset average CTR.
                    function formatCtrCell(cell) {
                        return faasFlagRatioHtml(cell.getValue(), faasAvgCtr);
                    }
                    // Lifetime CTR: same flag colours as CTR, judged against the weighted
                    // LIFETIME average; grey "—" when Meta has no lifetime row.
                    function formatLifetimeCtrCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#9ca3af;">—</span>';
                        }
                        return faasFlagRatioHtml(v, faasAvgLtCtr);
                    }
                    // LT Sold: all-time Meta purchases; grey "—" when Meta has no lifetime row.
                    function formatLtSoldCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#9ca3af;">—</span>';
                        }
                        return String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;');
                    }
                    // LT CVR: same flag colours as CVR, judged against the weighted LIFETIME
                    // average; grey "—" when Meta has no lifetime row.
                    function formatLtCvrCell(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || String(v).trim() === '') {
                            return '<span style="color:#9ca3af;">—</span>';
                        }
                        return faasFlagRatioHtml(v, faasAvgLtCvr);
                    }
                    // Campaign name can be very long — truncate to 70
                    // chars in the cell but expose the full text on
                    // hover (and to header search) via a title tooltip.
                    // Campaign name renders as a green dot; hovering shows the
                    // full name in a small centred popup, clicking copies it.
                    function formatCampaignNameCell(cell) {
                        const v = (cell.getValue() ?? '').toString();
                        if (!v) return '';
                        // The synthetic "Unattributed Meta orders" row is not a campaign — no status dot.
                        if ((cell.getRow().getData() || {})._unattributed) {
                            return '<strong title="Shopify Meta orders with no campaign tag (or a tag not on this sheet)">'
                                 + v.replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</strong>';
                        }
                        const attr = v.replace(/&/g, '&amp;').replace(/</g, '&lt;')
                                      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                        // Green = active, red = anything else (paused, archived, …).
                        const status = ((cell.getRow().getData() || {})['Status'] ?? '').toString()
                            .trim().toLowerCase().replace(/[\s_-]+/g, '_');
                        const isActive = status === 'active';
                        return `<span class="faas-name-dot ${isActive ? 'is-active' : 'is-inactive'}"`
                             + ` role="button" tabindex="0"`
                             + ` data-name="${attr}" data-active="${isActive ? 1 : 0}" aria-label="${attr}">${attr}</span>`;
                    }
                    function formatAuditReqCell(cell) {
                        const row = cell.getRow().getData();
                        const cid = (row['CAMPAIGN ID'] ?? '').toString();
                        if (!cid || !/^\d{6,}$/.test(cid)) return '';
                        if (faasRowNeedsAudit(row) && !row._audit_at) {
                            return `<button type="button" class="faas-audit-now" data-audit-cid="${cid}"
                                        title="AUDIT NOW — Spend is above $15 and ACOS is red (above 40%). Record the audit — the date and time are saved automatically.">ADT</button>`;
                        }
                        if (row._audit_at) {
                            const when = faasAuditStamp(row._audit_at);
                            const esc = (s) => String(s || '')
                                .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            const note = esc(row._audit_comments);
                            const tip = note
                                ? (when + ' — ' + note)
                                : ('Audited ' + when + (row._audit_by ? ' by ' + esc(row._audit_by) : ''));
                            return `<button type="button" class="faas-audit-done" data-audit-cid="${cid}" title="${tip}">Done<br><span style="font-weight:600;">${when}</span></button>`;
                        }
                        return '<span class="text-muted">—</span>';
                    }
                    // History column — last audit "MMM dd · name" with
                    // a tooltip carrying the comments. Empty when
                    // never audited.
                    function formatHistoryCell(cell) {
                        const row = cell.getRow().getData();
                        const at  = row._audit_at;
                        if (!at) return '<span class="text-muted small">—</span>';
                        // Trim seconds and reformat: "2026-05-22 02:45:11" → "May 22"
                        const d = new Date(at.replace(' ', 'T'));
                        const when = isNaN(d) ? at
                            : d.toLocaleDateString('en-US', { month: 'short', day: '2-digit' });
                        const who  = (row._audit_by || '—').toString().replace(/</g, '&lt;');
                        const tip  = (row._audit_comments || 'No comments')
                            .toString().replace(/"/g, '&quot;').slice(0, 200);
                        return `<span title="${tip}" style="cursor:help;font-size:11px;">`
                             + `${when} <span class="text-muted">·</span> ${who}</span>`;
                    }

                    // Link column — icon-only anchor (opens in a new
                    // tab). Falls back to plain text if the value
                    // isn't a URL.
                    function formatLinkCell(cell) {
                        const v = (cell.getValue() ?? '').toString().trim();
                        if (!v) return '';
                        const isUrl = /^https?:\/\//i.test(v);
                        const safeHref = v.replace(/"/g, '&quot;');
                        const safeText = v.replace(/&/g, '&amp;').replace(/</g, '&lt;');
                        if (!isUrl) return safeText;
                        return `<a href="${safeHref}" target="_blank" rel="noopener noreferrer"`
                             + ` title="${safeHref}"`
                             + ` style="color:#2563eb;font-size:14px;">`
                             + `<i class="fas fa-external-link-alt"></i>`
                             + `</a>`;
                    }
                    // CAMPAIGN ID — a green dot (same widget as the campaign-name dot):
                    // hover shows the full ID in the popup, click copies it.
                    function formatCampaignIdCell(cell) {
                        const v = (cell.getValue() ?? '').toString().trim();
                        if (!v) return '';
                        const safe = v.replace(/&/g, '&amp;')
                                      .replace(/</g, '&lt;')
                                      .replace(/"/g, '&quot;');
                        // Same rule as the campaign-name dot: green = active, red = anything else
                        // (paused, archived, …) — a fixed green dot used to look like "running"
                        // on campaigns that are off.
                        const status = ((cell.getRow().getData() || {})['Status'] ?? '').toString()
                            .trim().toLowerCase().replace(/[\s_-]+/g, '_');
                        const isActive = status === 'active';
                        return `<span class="faas-name-dot faas-id-dot ${isActive ? 'is-active' : 'is-inactive'}" data-kind="id"`
                             + ` title="${isActive ? 'Active' : (status ? status.replace(/_/g, ' ') : 'Not active')} — click to copy the campaign ID"`
                             + ` role="button" tabindex="0" data-name="${safe}" data-active="${isActive ? 1 : 0}"`
                             + ` aria-label="Copy campaign ID ${safe}"></span>`;
                    }
                    // Distinct Status values present in this dataset →
                    // also populates the toolbar Status filter.
                    statusValues = Array.from(new Set(
                        (resp.data || [])
                            .map(r => (r['Status'] ?? '').toString().trim())
                            .filter(v => v !== '')
                    )).sort();

                    // First-load default: ALL statuses ticked (active + inactive …), so every
                    // campaign shows. Users can still untick a status to narrow the list.
                    if (!defaultStatusApplied) {
                        defaultStatusApplied = true;
                        statusValues.forEach(v => statusFilterSelected.add(statusKey(v)));
                    }
                    buildStatusFilter(resp.data || []);
                    const cols = (resp.columns || []).map(c => {
                        if (c.field === 'Status') {
                            return {
                                // Header is "Stat" — frontend rename only;
                                // field stays "Status" so filter/lookup
                                // code keeps working unchanged.
                                title:        'Stat',
                                field:        c.field,
                                headerSort:   true,
                                widthGrow:    0,
                                width:        60,
                                minWidth:     50,
                                hozAlign:     'center',
                                headerFilter: false,
                                formatter:    formatStatusCell,
                            };
                        }
                        if (c.field === 'CAMPAIGN ID') {
                            return {
                                // Campaign ID is a green copy-dot. Field stays
                                // "CAMPAIGN ID" so audit / bulk / export
                                // lookups stay unchanged.
                                title:          'Cmp ID',
                                headerTooltip:  'Campaign ID',
                                field:          c.field,
                                headerSort:     true,
                                widthGrow:      0,
                                width:          80,
                                minWidth:       60,
                                hozAlign:       'center',
                                headerHozAlign: 'center',
                                headerFilter:   false,
                                formatter:      formatCampaignIdCell,
                            };
                        }
                        let formatter = 'plaintext';
                        if (c.field === 'Acos' || c.field === 'Lifetime Acos') formatter = formatAcosCell;
                        else if (c.field === 'Lifetime CTR')   formatter = formatLifetimeCtrCell;
                        else if (c.field === 'LT Sold' || c.field === 'LT CPS') formatter = formatLtSoldCell;
                        else if (c.field === 'Price' || c.field === 'GPFT$' || c.field === 'GPFT%' || c.field === 'LMP') formatter = formatShopifyParentCell;
                        else if (c.field === 'LT CVR')         formatter = formatLtCvrCell;
                        else if (c.field === 'Lifetime Sales') formatter = formatLifetimeSalesCell;
                        else if (c.field === 'Lifetime Spend') formatter = formatLifetimeSpendCell;
                        else if (COLOR_BY_BAND.has(c.field))   formatter = formatBandColoredCell;
                        else if (c.field === 'Meta Bgt')       formatter = formatMetaBgtCell;
                        else if (c.field === 'SPEND')        formatter = formatSpendCell;
                        else if (c.field === 'IMPR' || c.field === 'CLK') {
                            formatter = function (cell) {
                                const v = cell.getValue();
                                return (v === null || v === undefined || String(v).trim() === '')
                                    ? '<span style="color:#6b7280;">0</span>' : String(v);
                            };
                        }
                        else if (c.field === 'SALES')        formatter = formatSalesCell;
                        else if (c.field === 'SOLD')         formatter = formatSoldCell;
                        else if (c.field === 'Sessions' || c.field === 'Shopify Sales' || c.field === 'Shopify Sold') formatter = formatLiveShopifyCell;
                        else if (c.field === 'CTR')          formatter = formatCtrCell;
                        else if (c.field === 'CVR')          formatter = formatCvrCell;
                        else if (c.field === 'Campaign name') formatter = formatCampaignNameCell;
                        else if (c.field === 'Link')         formatter = formatLinkCell;
                        else if (c.field === 'Audit Req')   formatter = formatAuditReqCell;
                        else if (c.field === 'History')      formatter = formatHistoryCell;

                        // Numeric columns ship as already-formatted
                        // strings ("$165", "1.8%", "$1,234"). Without
                        // a custom sorter Tabulator defaults to text
                        // sort which goes wildly wrong for those —
                        // strip everything except digits, sign and
                        // decimal, then sort numerically.
                        const NUMERIC = new Set([
                            'Acos','Sbgt','Meta Bgt','IMPR','CLK','CTR',
                            'SPEND','SALES','SOLD','CVR','CPS',
                            'Sessions','Shopify Sales','Shopify Sold',
                            'Lifetime Acos','Lifetime CTR','Lifetime Sales','Lifetime Spend',
                            'LT Sold','LT CVR','LT CPS',
                            'Price','GPFT$','GPFT%','LMP',
                        ]);
                        const sorter = NUMERIC.has(c.field)
                            ? function (a, b, aRow, bRow, column, dir) {
                                // The pink "Unattributed Meta orders" row always stays on top.
                                const aU = !!(aRow && aRow.getData()._unattributed);
                                const bU = !!(bRow && bRow.getData()._unattributed);
                                if (aU !== bU) {
                                    const top = aU ? -1 : 1;
                                    return dir === 'desc' ? -top : top;
                                }
                                const na = parseFloat(String(a ?? '').replace(/[^\d.\-]/g, ''));
                                const nb = parseFloat(String(b ?? '').replace(/[^\d.\-]/g, ''));
                                const aOk = isFinite(na), bOk = isFinite(nb);
                                if (aOk && bOk) return na - nb;
                                if (!aOk && !bOk) return 0;
                                // Blank / "—" cells always sink to the bottom, low→high or
                                // high→low (Tabulator swaps the arguments when sorting desc).
                                const r = aOk ? -1 : 1;
                                return dir === 'desc' ? -r : r;
                            }
                            // Default Tabulator string sort for text
                            // columns is fine.
                            : undefined;
                        // Compact metric columns get a much smaller
                        // min-width so 2–4-character values like "1%"
                        // or "68" don't reserve a 120px slot. Campaign
                        // name keeps a wide min so long names render
                        // without wrapping. Tabulator's fitDataStretch
                        // layout fills any leftover horizontal space.
                        const NARROW = new Set([
                            'Acos','Sbgt','Meta Bgt','IMPR','CLK','CTR','SPEND','SALES','SOLD','CVR','CPS',
                            'Sessions','Shopify Sales','Shopify Sold',
                            'Lifetime Acos','Lifetime CTR','Lifetime Sales','Lifetime Spend',
                            'LT Sold','LT CVR','LT CPS',
                            'Price','GPFT$','GPFT%','LMP',
                        ]);
                        const minWidth = NARROW.has(c.field) ? 58
                                       : (c.field === 'Campaign name' ? 150
                                       : (c.field === 'CAMPAIGN ID'  ? 50
                                       : (c.field === 'Link'         ? 40
                                       : (c.field === 'Audit Req'   ? 80
                                       : (c.field === 'History'      ? 90 : 60)))));
                        const maxWidth = undefined;
                        const widthGrow = NARROW.has(c.field) ? 1
                                       : (c.field === 'Campaign name' ? 4
                                       : (c.field === 'Link'         ? 0
                                       : (c.field === 'Audit Req'   ? 0
                                       : (c.field === 'History'      ? 1 : 1))));
                        // Link header — show just the icon, no word.
                        const title = c.field === 'Link'
                            ? '<i class="fas fa-link" title="Link"></i>'
                            // "Lifetime Acos" → "LT Acos" etc. Header text only — the field
                            // names stay the same so saved column choices keep working.
                            // "Shopify Sales" → "Shp Sales"; hovering the header shows the full name.
                            : String(c.title ?? '').replace(/^Lifetime /, 'LT ').replace(/^Shopify /, 'Shp ');
                        // Action columns aren't sortable — sorting them
                        // is meaningless (Audit is a button, History is
                        // a person+date string, Link is an icon).
                        const NO_SORT = new Set(['Audit Req', 'History', 'Link']);
                        const col = {
                          
                            title:        title,
                            headerTooltip: c.field === 'Link' ? 'Link' : String(c.title ?? ''),
                            field:        c.field,
                            
                            headerFilter: false,
                            headerSort:   !NO_SORT.has(c.field),
                            widthGrow:    widthGrow,
                            minWidth:     minWidth,
                            formatter:    formatter,
                            sorter:       sorter,
                        };
                        if (maxWidth) col.maxWidth = maxWidth;
                        // Unchecked (hidden) by default in the Columns box; tick to show.
                        if (['SPEND', 'SALES', 'SOLD', 'CVR', 'CPS'].includes(c.field)) col.visible = false;
                        // fitDataFill sizes columns to their content, and the
                        // campaign name text can be very long — give it a fixed
                        // width (the dot popup shows the full name on hover).
                        if (c.field === 'Campaign name') { col.minWidth = 150; col.widthGrow = 3; }
                        return col;
                    });
                    // Prepend the Ad Type + CH dropdown columns. (Row index
                    // hidden by request — the data is still in the row
                    // payload as `_row_index` for any future use.)
                    cols.unshift(
                        {
                            // Row-selection checkbox. Used by Bulk CH —
                            // when any rows are checked the bulk action
                            // targets only those, otherwise all visible.
                            formatter:       'rowSelection',
                            titleFormatter:  'rowSelection',
                            titleFormatterParams: { rowRange: 'active' },
                            hozAlign:        'center',
                            headerHozAlign:  'center',
                            headerSort:      false,
                            width:           34,
                            frozen:          true,
                            cellClick:       function (e, cell) { cell.getRow().toggleSelect(); },
                        },
                        {
                            // CH = channel the campaign runs on (FB / Insta).
                            title:        'CH',
                            field:        'ch',
                            width:        96,
                            headerFilter: false,
                            editable:     faasRowEditable,
                            editor:       'list',
                            editorParams: {
                                values: {
                                    '': '— Select —',
                                    ...Object.fromEntries(CH_OPTIONS.map(v => [v, CH_LABELS[v] || v])),
                                },
                                clearable:        true,
                                autocomplete:     true,
                                listOnEmpty:      true,
                                placeholderEmpty: '— Select —',
                            },
                            cellEdited:   onChEdited,
                            formatter:    formatChCell,
                        },
                        {
                            // Header is "Type" but the field stays
                            // ad_type so all backend code is unchanged.
                            title:        'Type',
                            field:        'ad_type',
                            width:        84,
                            headerFilter: false,
                            editable:     faasRowEditable,
                            editor:       'list',
                            editorParams: {
                                // valuesLookup is called every time the editor
                                // opens, so types added in this session show up.
                                valuesLookup:     function () { return adTypeEditorValues(); },
                                clearable:        true,
                                autocomplete:     true,
                                listOnEmpty:      true,
                                placeholderEmpty: '— Select —',
                            },
                            cellEdited:   onAdTypeEdited,
                            formatter:    formatAdTypeCell,
                        },
                        {
                            title:        'B2B / B2C',
                            field:        'b2b_b2c',
                            width:        76,
                            headerFilter: false,
                            editable:     faasRowEditable,
                            editor:       'list',
                            editorParams: {
                                valuesLookup:     function () { return b2bEditorValues(); },
                                clearable:        true,
                                autocomplete:     true,
                                listOnEmpty:      true,
                                placeholderEmpty: '— Select —',
                            },
                            cellEdited:   onB2bEdited,
                            formatter:    formatB2bCell,
                        },
                        {
                            // Creator = who made the ad (Mariya / Rahul).
                            // Dropdown picks the name; the cell shows the photo only.
                            title:        'Creator',
                            field:        'creator',
                            width:        64,
                            hozAlign:     'center',
                            headerHozAlign: 'center',
                            headerFilter: false,
                            editable:     faasRowEditable,
                            editor:       'list',
                            editorParams: {
                                values: {
                                    '': '— Select —',
                                    ...Object.fromEntries((CREATOR_OPTIONS || []).map(o => [o.name, o.name])),
                                },
                                clearable:        true,
                                autocomplete:     true,
                                listOnEmpty:      true,
                                placeholderEmpty: '— Select —',
                            },
                            cellEdited:   onCreatorEdited,
                            formatter:    formatCreatorCell,
                        },
                        {
                            title:        'Tags',
                            field:        'tags',
                            width:        100,
                            minWidth:     80,
                            headerSort:   false,
                            headerFilter: false,
                            titleFormatter: function () {
                                const wrap = document.createElement('span');
                                wrap.style.cssText = 'display:inline-flex;align-items:center;gap:6px;';
                                wrap.appendChild(document.createTextNode('Tags'));
                                const btn = document.createElement('button');
                                btn.type = 'button';
                                btn.className = 'faas-tag-col-filter';
                                btn.title = 'Filter by multiple tags';
                                btn.innerHTML = '<i class="fas fa-filter"></i>';
                                btn.addEventListener('click', function (ev) {
                                    ev.preventDefault();
                                    ev.stopPropagation();
                                    document.getElementById('faasTagFilterBtn')?.click();
                                });
                                wrap.appendChild(btn);
                                return wrap;
                            },
                            formatter:    formatTagsCell,
                            accessorDownload: function (value) {
                                return Array.isArray(value) ? value.join(', ') : '';
                            },
                            cellClick:    function (e, cell) {
                                e.stopPropagation();
                                openFaasTagPopover(cell);
                            },
                        }
                    );
                    // Redo column — red alert when paused by the pause rule (see formatActionCell)
                    // (legacy note: used to be ACOS > current avg ACOS
                    // AND Spend > $30. `_action` has no backing data; the
                    // formatter derives everything from the row + live average.
                    cols.push({
                        title:        'Redo',
                        headerTooltip: 'Redo — paused by rule: LT ACOS >= 80% and LT Spend >= $30',
                        field:        '_action',
                        headerSort:   false,
                        headerFilter: false,
                        width:        64,
                        minWidth:     56,
                        hozAlign:     'center',
                        headerHozAlign: 'center',
                        formatter:    formatActionCell,
                    });

                    // Campaign ID sits right after Campaign name so it is
                    // visible without scrolling.
                    const cidIdx = cols.findIndex(c => c.field === 'CAMPAIGN ID');
                    if (cidIdx >= 0) {
                        const [cidCol] = cols.splice(cidIdx, 1);
                        const nameIdx = cols.findIndex(c => c.field === 'Campaign name');
                        if (nameIdx >= 0) cols.splice(nameIdx + 1, 0, cidCol);
                        else cols.push(cidCol);
                    }

                    // Landing page — editable URL per campaign, placed right after
                    // Campaign name. Saved by campaign id (see onLandingPageEdited).
                    {
                        const lpCol = {
                            title:        'LP',
                            field:        'landing_page',
                            width:        44,
                            minWidth:     40,
                            hozAlign:     'center',
                            headerHozAlign: 'center',
                            headerFilter: false,
                            editable:     function (cell) {
                                const d = cell.getRow().getData() || {};
                                return !d._unattributed && /^\d{6,}$/.test(rowCampaignId(d));
                            },
                            editor:       'input',
                            cellEdited:   onLandingPageEdited,
                            formatter:    function (cell) {
                                const v = (cell.getValue() ?? '').toString().trim();
                                if (!v) return '<span style="color:#9ca3af;">—</span>';
                                const esc = s => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                                // One line, left aligned, "…" when the column is narrower than the URL
                                // (full URL on hover / in the editor).
                                // Link icon only (full URL on hover); click the icon to open it,
                                // click elsewhere in the cell to edit the URL.
                                if (!/^https?:\/\//i.test(v)) return '<span style="color:#6b7280;" title="' + esc(v) + '"><i class="fas fa-link"></i></span>';
                                return '<a href="' + esc(v) + '" target="_blank" rel="noopener noreferrer"'
                                     + ' title="' + esc(v) + '" style="color:#2563eb;"'
                                     + ' onclick="event.stopPropagation();"><i class="fas fa-link"></i></a>';
                            },
                        };
                        const lpNameIdx = cols.findIndex(c => c.field === 'Campaign name');
                        if (lpNameIdx >= 0) cols.splice(lpNameIdx + 1, 0, lpCol);
                        else cols.push(lpCol);

                        // Media — thumbnail of the campaign's ad creative (from the Meta API).
                        // Play badge = video, number badge = carousel cards. Click opens it.
                        const mediaCol = {
                            title:          'Media',
                            field:          'media',
                            width:          84,
                            minWidth:       50,
                            hozAlign:       'left',
                            headerHozAlign: 'center',
                            headerFilter:   false,
                            headerSort:     true,
                            sorter:         function (a, b) {
                                return faasMediaItems(a).length - faasMediaItems(b).length;   // most media first when descending
                            },
                            accessorDownload: function (v) { return faasMediaText(v); },
                            formatter:      function (cell) {
                                const m = cell.getValue();
                                if (!m) return '<span style="color:#9ca3af;">—</span>';
                                const items = faasMediaItems(m);
                                if (!items.length) return '<span style="color:#9ca3af;">—</span>';
                                const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                                // Show only the first item; "+N" badge when the campaign has more
                                // (click opens a modal with all of them).
                                const it0   = items[0];
                                const label = it0.type === 'video' ? 'Video' : 'Image';
                                const badge = it0.type === 'video' ? '<span class="faas-media-badge"><i class="fas fa-play"></i></span>' : '';
                                const more  = items.length > 1
                                    ? '<span class="faas-media-more" data-more="1" title="Show all ' + items.length + '">+' + (items.length - 1) + '</span>' : '';
                                return '<span class="faas-media-strip">'
                                     + '<span class="faas-media-thumb" data-i="0" title="' + label + (items.length > 1 ? ' (1 of ' + items.length + ')' : '') + '">'
                                     + '<img loading="lazy" referrerpolicy="no-referrer" data-i="0" src="' + esc(it0.thumb || it0.full) + '" alt="' + label + '"'
                                     + ' onerror="this.replaceWith(Object.assign(document.createElement(\'i\'),{className:\'fas fa-image\',style:\'color:#9ca3af\'}))">'
                                     + badge + '</span>' + more + '</span>';
                            },
                            cellClick:      function (e, cell) {
                                const m = cell.getValue();
                                if (!m) return;
                                e.stopPropagation();
                                const items = faasMediaItems(m);
                                if (!items.length) return;
                                if (items.length > 1) {
                                    const d = cell.getRow().getData() || {};
                                    faasOpenMediaModal(items, d['Campaign name'] || d.campaign_name || '');
                                    return;
                                }
                                faasOpenMediaItem(items[0]);
                            },
                        };
                        const lpIdx = cols.findIndex(c => c.field === 'landing_page');
                        if (lpIdx >= 0) cols.splice(lpIdx + 1, 0, mediaCol);
                        else cols.push(mediaCol);
                    }

                    if (tabulator) {
                        tabulator.destroy();
                    }
                    tabulator = new Tabulator('#facebook-all-ads-table', {
                        data:                   resp.data || [],
                        columns:                cols,
                        // fitDataFill (same as the other Tabulator pages): columns
                        // keep their natural width and the table scrolls sideways
                        // when they don't fit; if they're narrower than the card
                        // the last column stretches to fill it. 'fitColumns' used
                        // to squeeze every column onto one screen, which clipped
                        // Sbgt / Audit Req / History once Sessions was added.
                        // Now 'fitColumns' again: every visible column is squeezed onto
                        // one screen (compact widths/fonts keep Sbgt / Audit Req / History
                        // readable). The tableholder still scrolls sideways as a fallback
                        // if far more columns are shown than fit.
                        layout:                 'fitColumns',
                        // Default order: LT Acos low → high (blank rows last). Clicking
                        // any header still re-sorts.
                        initialSort:            [{ column: 'Lifetime Acos', dir: 'asc' }],
                        // Let the table fill #faas-table-wrapper which itself
                        // is sized to the viewport. Same pattern as
                        // /topdawg/sales-dashboard.
                        height:                 '100%',
                        pagination:             true,
                        paginationSize:         100,
                        paginationSizeSelector: [25, 50, 100, 250, 500],
                        paginationCounter:      'rows',
                        movableColumns:         true,
                        resizableColumns:       true,
                        clipboard:              true,
                        // Row checkboxes feed the Bulk CH action.
                        selectableRows:         true,
                        selectableRowsRangeMode:'click',
                        // The synthetic "Unattributed Meta orders" row is not a campaign:
                        // it can't be ticked for Bulk CH (selectableCheck = older Tabulator name).
                        selectableRowsCheck:    function (row) { return !row.getData()._unattributed; },
                        selectableCheck:        function (row) { return !row.getData()._unattributed; },
                        // Light pink background for that row (row + cells, so frozen /
                        // striped / hover styles can't hide it).
                        rowFormatter:           function (row) {
                            if (!row.getData()._unattributed) return;
                            const bg = '#ffe4ec';
                            row.getElement().style.backgroundColor = bg;
                            row.getCells().forEach(function (c) { c.getElement().style.backgroundColor = bg; });
                        },
                        // Centre every column unless a column overrides
                        // hozAlign explicitly (e.g. the # row-index column).
                        columnDefaults: {
                            hozAlign:       'center',
                            headerHozAlign: 'center',
                            vertAlign:      'middle',
                        },
                        placeholder:            resp.batch
                            ? 'No rows in this upload.'
                            : 'No uploads yet — click Upload Sheet to get started.',
                    });

                    // Tabulator builds asynchronously — wait until columns
                    // exist before touching them. tableBuilt fires once per
                    // construction.
                    tabulator.on('tableBuilt', function () {
                        bindSearch();
                        applyColumnVisibility();
                        buildColumnDropdown();
                        // Re-apply whatever Sbgt/Type/Status/search
                        // filters are currently selected — ensures the
                        // "default = active only" pre-selection takes
                        // effect on first paint, and survives table
                        // rebuilds (after upload, page-type switch,…).
                        applyAllFilters();
                        updateMetricBadges();
                        if (typeof buildTagFilter === 'function') buildTagFilter();   // refresh tag counts
                    });
                    // Recompute sums whenever the visible row set changes
                    // (search box, header filters, ad-type filter, …).
                    tabulator.on('dataFiltered', updateMetricBadges);
                    tabulator.on('dataLoaded',   updateMetricBadges);
                    bindFaasTableResize();
                    if (resp.batch && resp.batch.upload_type === 'merged') {
                        autoPauseZeroSbgt(resp.data || []);
                        faasAutoPushOn = !!resp.budget_push_on;
                        paintAutoPushBtn();
                        autoPushBudgets(resp.data || []);
                    }
                });
        }

        // Redraw when the card width changes (window resize, sidebar
        // toggle) so columns stay inside the viewport.
        function bindFaasTableResize() {
            if (bindFaasTableResize.bound) return;
            bindFaasTableResize.bound = true;
            const wrap = document.getElementById('faas-table-wrapper');
            if (!wrap || typeof ResizeObserver === 'undefined') return;
            let timer = null;
            new ResizeObserver(function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    if (tabulator) tabulator.redraw(true);
                }, 150);
            }).observe(wrap);
        }

        // ── Live sum badges (Impressions / Clicks) ────────────────────
        // Strips currency / thousand separators / "%" from a cell value
        // before summing. Anything non-numeric becomes 0.
        function toNumber(v) {
            if (v === null || v === undefined || v === '') return 0;
            if (typeof v === 'number') return isFinite(v) ? v : 0;
            const n = parseFloat(String(v).replace(/[^0-9.\-]/g, ''));
            return isFinite(n) ? n : 0;
        }

        // AUDIT NOW when Spend is above $15 and the Acos cell is red (> 40%).
        function faasRowNeedsAudit(row) {
            const spend = toNumber(row && row['SPEND']);
            const acos  = parseAcosPct(row && row['Acos']);
            return spend > 15 && acos !== null && acos > 40;
        }

        // Mirrors the controller's divPct(): (num / den) * 100, with the
        // given decimals; renders empty/zero denominator as "0%".
        function divPct(num, den, decimals = 2) {
            if (!den || !isFinite(num) || !isFinite(den)) return '0%';
            return ((num / den) * 100).toFixed(decimals) + '%';
        }

        // ── Yesterday / Projected cards ───────────────────────────────
        // Values come from Meta's real daily insights for the currently
        // visible campaigns. Yesterday = yesterday (PDT); Projected =
        // (last 7 days ÷ days with data) × 30. Tiles turn
        // green / red against the L30 card (daily pace for yesterday).
        const PERIOD_STATS_URL = '/facebook-all-ads-sheet/period-stats';
        let faasL30Totals = null;
        let faasEnTotals = null;         // raw sums of the active campaigns (L30 Enabled card)
        let faasPeriodData = null;       // last response from period-stats
        let faasCardTimer = null;
        let faasCardReq = 0;
        let faasCardKey = null;          // visible-cid signature of faasPeriodData

        function faasVisibleCids() {
            const cids = [];
            if (tabulator) {
                (tabulator.getData('active') || []).forEach(r => {
                    const cid = (r['CAMPAIGN ID'] ?? '').toString().trim();
                    if (cid && /^\d{6,}$/.test(cid)) cids.push(cid);
                });
            }
            return cids;
        }

        function faasScheduleCardRefresh() {
            // Always repaint from cached data right away (L30 totals may have
            // changed), then refetch only when the visible campaign set changed.
            faasPaintPeriodCards();
            clearTimeout(faasCardTimer);
            faasCardTimer = setTimeout(faasRefreshPeriodCards, 300);
        }

        function faasRefreshPeriodCards() {
            const cids = faasVisibleCids();
            const key = cids.join(',');
            if (key === faasCardKey && faasPeriodData) return;
            const req = ++faasCardReq;
            fetch(PERIOD_STATS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ campaign_ids: cids }),
            })
                .then(r => {
                    if (!r.ok) throw new Error('period-stats HTTP ' + r.status);
                    return r.json();
                })
                .then(resp => {
                    if (req !== faasCardReq) return;
                    if (!resp || !resp.success) throw new Error((resp && resp.error) || 'period-stats returned success=false');
                    faasPeriodData = resp;
                    faasCardKey = key;
                    faasPaintPeriodCards();
                    faasPaintPeriodTitles(resp, '');
                })
                .catch(err => {
                    console.error('period-stats fetch failed:', err);
                    if (req === faasCardReq) faasPaintPeriodTitles(null, String(err && err.message || err));
                });
        }

        // Card headings: show the PDT date, the 7-day window actually used for
        // Projected, and — when a card is blank — the reason (hover the heading).
        function faasPaintPeriodTitles(resp, errMsg) {
            const yt = document.getElementById('faasYesterdayTitle');
            const pt = document.getElementById('faasProjectedTitle');
            const diagReason = resp && resp.diag && resp.diag.reason ? resp.diag.reason : '';
            const yWhy = errMsg || (resp && !resp.yesterday ? diagReason : '');
            const pWhy = errMsg || (resp && !resp.l7 ? diagReason : '');
            if (yt) {
                yt.textContent = 'Yesterday (PDT' + (resp && resp.yesterday_date ? ' · ' + resp.yesterday_date : '') + ')'
                    + (yWhy ? ' — no data' : '');
                yt.title = yWhy;
            }
            if (pt) {
                const n = resp && resp.l7_days ? resp.l7_days : 0;
                pt.textContent = 'Projected · L7 ÷ ' + (n || 7) + ' × 30'
                    + (n && n < 7 ? ' (' + n + ' days of data)' : '')
                    + (pWhy ? ' — no data' : '');
                pt.title = pWhy;
            }
            if (yWhy || pWhy) console.warn('FAAS period cards blank:', yWhy || pWhy, resp && resp.diag);
        }

        // Turn raw sums into the tile values. `days` scales additive sums
        // (1 = as is). Returns null when there is no data for the period.
        function faasPeriodMetrics(t) {
            if (!t) return null;
            const impr = t.impr, clicks = t.clk, spend = t.spend, sales = t.sales, sold = t.sold;
            return {
                impr, clicks, spend, sales, sold,
                bgt:  t.sbgt,
                bid:  clicks > 0 ? spend / clicks : 0,
                cvr:  clicks > 0 ? (sold / clicks) * 100 : 0,
                acos: spend <= 0 ? 0 : (sales > 0 ? (spend / sales) * 100 : 100),
                ctr:  impr > 0 ? (clicks / impr) * 100 : 0,
                cps:  sold > 0 ? spend / sold : null,
            };
        }

        function faasFmtKpi(k, v) {
            if (v === null || v === undefined || !isFinite(v)) return '—';
            switch (k) {
                case 'spend': case 'sales': case 'bgt': return '$' + Math.round(v).toLocaleString();
                case 'bid':  return '$' + v.toFixed(2);
                case 'cps':  return '$' + Math.round(v).toLocaleString();
                case 'cvr': case 'ctr': case 'acos': return v.toFixed(1) + '%';
                default: return Math.round(v).toLocaleString();
            }
        }

        // true = higher is better, false = lower is better.
        // Same standard as /amazon-ads/all (AMZ_KPI_KIND): only Bid and ACOS (and
        // CPS = cost per sale) are lower-is-better; Spend counts as higher-is-better.
        const FAAS_KPI_HIGHER_BETTER = {
            bgt: true, bid: false, cvr: true, acos: false, ctr: true,
            impr: true, clicks: true, sold: true, sales: true, spend: true, cps: false,
        };

        // ── Badge trend dots (green up / red down / grey same) ─────────
        // The layout injects a grey `.summary-trend-dot.none` into every
        // `.badge-chart-link`; paint it the standard way: live L30 value vs the
        // previous day's L30 snapshot (same rule as ChBadgeHistory / Amazon ads).
        // Lower-is-better metrics (ACOS) flip the colours.
        const FAAS_DOT_METRICS = [
            { id: 'faasImpressionsBadge', k: 'impr',  lower: false, eps: 0.5,  fmt: v => Math.round(v).toLocaleString() },
            { id: 'faasClicksBadge',      k: 'clk',   lower: false, eps: 0.5,  fmt: v => Math.round(v).toLocaleString() },
            { id: 'faasSpendBadge',       k: 'spend', lower: !FAAS_KPI_HIGHER_BETTER.spend, eps: 0.5, fmt: v => '$' + Math.round(v).toLocaleString() },
            { id: 'faasSalesBadge',       k: 'sales', lower: false, eps: 0.5,  fmt: v => '$' + Math.round(v).toLocaleString() },
            { id: 'faasSoldBadge',        k: 'sold',  lower: false, eps: 0.5,  fmt: v => Math.round(v).toLocaleString() },
            { id: 'faasAcosBadge',        k: 'acos',  lower: true,  eps: 0.5,  fmt: v => Math.round(v) + '%' },
            { id: 'faasCtrBadge',         k: 'ctr',   lower: false, eps: 0.05, fmt: v => v.toFixed(1) + '%' },
            { id: 'faasCvrBadge',         k: 'cvr',   lower: false, eps: 0.05, fmt: v => v.toFixed(1) + '%' },
        ];
        let faasDotPrev = null;      // previous-day raw sums { date, impr, clk, spend, sales, sold } | null
        let faasDotPrevKey = null;   // campaign set faasDotPrev was fetched for
        let faasDotReq = 0;
        let faasDotTimer = null;

        // Ratios exactly as the badges show them (ACOS 0 when no sales).
        function faasDotValues(s) {
            return {
                impr: s.impr, clk: s.clk, spend: s.spend, sales: s.sales, sold: s.sold,
                acos: s.sales > 0 ? (s.spend / s.sales) * 100 : 0,
                ctr:  s.impr  > 0 ? (s.clk / s.impr) * 100 : 0,
                cvr:  s.clk   > 0 ? (s.sold / s.clk) * 100 : 0,
            };
        }

        function faasPaintTrendDots() {
            if (!faasL30Totals) return;
            const cur = faasDotValues({
                impr: faasL30Totals.impr, clk: faasL30Totals.clicks, spend: faasL30Totals.spend,
                sales: faasL30Totals.sales, sold: faasL30Totals.sold,
            });
            const prev = faasDotPrev ? faasDotValues(faasDotPrev) : null;
            // "Data updated" = the sheet was refreshed since the previous snapshot,
            // i.e. at least one raw L30 number moved. If none moved, nothing was
            // refreshed, so an unchanged badge is grey rather than yellow.
            const dataUpdated = !!prev && ['impr', 'clk', 'spend', 'sales', 'sold']
                .some(k => Math.abs(cur[k] - prev[k]) > 0.5);
            FAAS_DOT_METRICS.forEach(m => {
                const badge = document.getElementById(m.id);
                if (!badge) return;
                let dot = badge.querySelector('.summary-trend-dot');
                if (!dot) {
                    dot = document.createElement('span');
                    dot.className = 'summary-trend-dot none';
                    badge.insertBefore(dot, badge.firstChild);
                }
                const c = cur[m.k], p = prev ? prev[m.k] : NaN;
                if (!isFinite(c) || !isFinite(p)) {
                    dot.className = 'summary-trend-dot none';
                    dot.title = 'No prior-day snapshot yet';
                    return;
                }
                const diff = c - p;
                let cls = diff > m.eps ? 'up' : (diff < -m.eps ? 'down' : 'flat');
                if (m.lower && cls === 'up') cls = 'down';
                else if (m.lower && cls === 'down') cls = 'up';
                const same = cls === 'flat';
                // green = improved, red = worse, yellow = data updated but same as
                // previous, grey = data not updated (nothing changed at all).
                dot.className = 'summary-trend-dot ' + (same ? (dataUpdated ? 'same-updated' : 'flat') : cls);
                const word = diff > m.eps ? 'Up' : (diff < -m.eps ? 'Down' : 'Same');
                const prevLbl = faasDotPrev.date || 'prior day';
                dot.title = same
                    ? (dataUpdated
                        ? 'Data updated, but same as ' + prevLbl + ' (' + m.fmt(c) + ')'
                        : 'Data not updated since ' + prevLbl + ' (' + m.fmt(c) + ')')
                    : word + ' vs ' + prevLbl + ' (' + m.fmt(p) + ' → ' + m.fmt(c) + ')';
            });
        }

        // ── Rolling-history dot on EVERY badge ──────────────────────────
        // L30 Enabled (all tiles) and the L30 All tiles that had no dot (Count, Active,
        // Avg bid, CPS, BGT, Lifetime …). The dot compares the live badge with the previous
        // day's saved snapshot (green improved / red worse / yellow same but data refreshed /
        // grey nothing to compare) and clicking the badge opens its rolling history chart.
        // History comes from the per-campaign daily snapshots (facebook:snapshot-badges +
        // every sheet load), restricted to the visible campaigns — and to the ACTIVE ones
        // for the Enabled card.
        const FAAS_HIST_TILES = [];
        [['n', 'n', 'Count'], ['bgt', 'sbgt', 'BGT'], ['avgbid', 'bid', 'AVG BID'], ['impr', 'impr', 'Impr'],
         ['clicks', 'clk', 'Clicks'], ['spend', 'spend', 'Spend'], ['sales', 'sales', 'Sales'], ['sold', 'sold', 'Sold'],
         ['acos', 'acos', 'Acos%'], ['ctr', 'ctr', 'CTR'], ['cvr', 'cvr', 'CVR%'], ['cps', 'cps', 'CPS'],
         ['ltspend', 'ltspend', 'LT Spend'], ['ltsales', 'ltsales', 'LT Sales'], ['ltacos', 'ltacos', 'LT Acos%'],
         ['ltctr', 'ltctr', 'LT CTR'], ['ltsold', 'ltsold', 'LT Sold'], ['ltcvr', 'ltcvr', 'LT CVR'], ['ltcps', 'ltcps', 'LT CPS']]
            .forEach(([k, metric, label]) => FAAS_HIST_TILES.push(
                { id: 'faasEnBadge_' + k, scope: 'enabled', metric: metric, label: 'Enabled ' + label }));
        // L30 All tiles that don't already have the older dot / chart (impr, clicks, spend,
        // sales, sold, acos, ctr, cvr keep theirs).
        [['faasCountBadge', 'n', 'All Count'], ['faasActiveBadge', 'active', 'All Active'],
         ['faasAvgBidBadge', 'bid', 'All AVG BID'], ['faasCpsBadge', 'cps', 'All CPS'], ['faasBgtBadge', 'sbgt', 'All BGT'],
         ['faasLtSpendBadge', 'ltspend', 'All LT Spend'], ['faasLtSalesBadge', 'ltsales', 'All LT Sales'],
         ['faasLtAcosBadge', 'ltacos', 'All LT Acos%'], ['faasLtCtrBadge', 'ltctr', 'All LT CTR'],
         ['faasLtSoldBadge', 'ltsold', 'All LT Sold'], ['faasLtCvrBadge', 'ltcvr', 'All LT CVR'],
         ['faasLtCpsBadge', 'ltcps', 'All LT CPS']]
            .forEach(([id, metric, label]) => FAAS_HIST_TILES.push({ id: id, scope: 'all', metric: metric, label: label }));

        // true = lower is better (colours flip), same standard as the other dots.
        const FAAS_HIST_LOWER_BETTER = new Set(['acos', 'bid', 'cps', 'ltacos', 'ltcps']);
        const FAAS_HIST_EPS = { bid: 0.005, ctr: 0.05, cvr: 0.05, acos: 0.05, ltacos: 0.05, ltctr: 0.05, ltcvr: 0.05,
                                cps: 0.5, ltcps: 0.5 };
        let faasDotPrevAll = null;       // previous-day raw sums, all visible campaigns
        let faasDotPrevEnabled = null;   // previous-day raw sums, active campaigns only

        // One badge value from raw sums — same formulas as updateMetricBadges() / the server.
        function faasHistValue(metric, s) {
            switch (metric) {
                case 'n': return s.n;
                case 'active': return s.active;
                case 'impr': return s.impr;
                case 'clk': return s.clk;
                case 'spend': return s.spend;
                case 'sales': return s.sales;
                case 'sold': return s.sold;
                case 'sbgt': return s.sbgt;
                case 'bid': return s.clk > 0 ? s.spend / s.clk : 0;
                case 'acos': return s.spend <= 0 ? 0 : (s.sales > 0 ? (s.spend / s.sales) * 100 : 100);
                case 'ctr': return s.impr > 0 ? (s.clk / s.impr) * 100 : 0;
                case 'cvr': return s.clk > 0 ? (s.sold / s.clk) * 100 : 0;
                case 'cps': return s.spend <= 0 ? 0 : (s.sold > 0 ? s.spend / s.sold : NaN);
                case 'ltspend': return s.lt_spend;
                case 'ltsales': return s.lt_sales;
                case 'ltacos': return s.lt_spend <= 0 ? 0 : (s.lt_sales > 0 ? (s.lt_spend / s.lt_sales) * 100 : 100);
                case 'ltctr': return s.lt_impr > 0 ? (s.lt_clk / s.lt_impr) * 100 : 0;
                case 'ltsold': return s.lt_sold;
                case 'ltcvr': return s.lt_clk > 0 ? (s.lt_sold / s.lt_clk) * 100 : 0;
                case 'ltcps': return s.lt_spend <= 0 ? 0 : (s.lt_sold > 0 ? s.lt_spend / s.lt_sold : NaN);
            }
            return NaN;
        }

        // Live raw sums of a scope, in the shape the server stores them.
        function faasLiveSums(scope) {
            if (scope === 'enabled') {
                const e = faasEnTotals;
                if (!e) return null;
                return { n: e.n, active: e.n, impr: e.impr, clk: e.clk, spend: e.spend, sales: e.sales, sold: e.sold,
                         sbgt: e.bgt, lt_spend: e.ltSpend, lt_sales: e.ltSales, lt_impr: e.ltImpr, lt_clk: e.ltClk, lt_sold: e.ltSold };
            }
            const t = faasL30Totals;
            if (!t) return null;
            return { n: t.n, active: t.active, impr: t.impr, clk: t.clicks, spend: t.spend, sales: t.sales, sold: t.sold,
                     sbgt: t.bgt, lt_spend: t.ltSpend, lt_sales: t.ltSales, lt_impr: t.ltImpr, lt_clk: t.ltClk, lt_sold: t.ltSold };
        }

        function faasHistFmt(metric, v) {
            return (typeof fmtBadgeValue === 'function') ? fmtBadgeValue(metric, v) : String(v);
        }

        function faasPaintScopeDots() {
            FAAS_HIST_TILES.forEach(t => {
                const badge = document.getElementById(t.id);
                if (!badge) return;
                let dot = badge.querySelector('.summary-trend-dot');
                if (!dot) {
                    dot = document.createElement('span');
                    dot.className = 'summary-trend-dot none';
                    badge.insertBefore(dot, badge.firstChild);
                }
                const live = faasLiveSums(t.scope);
                const prev = t.scope === 'enabled' ? faasDotPrevEnabled : faasDotPrevAll;
                const c = live ? faasHistValue(t.metric, live) : NaN;
                const p = prev ? faasHistValue(t.metric, prev) : NaN;
                if (!isFinite(c) || !isFinite(p)) {
                    dot.className = 'summary-trend-dot none';
                    dot.title = 'No prior-day snapshot yet — history starts with the next daily snapshot. Click for rolling history.';
                    return;
                }
                // "Data refreshed" = some raw number behind the badge moved since the snapshot.
                const moved = ['n', 'impr', 'clk', 'spend', 'sales', 'sold', 'sbgt', 'lt_spend', 'lt_sales']
                    .some(k => Math.abs((live[k] || 0) - (prev[k] || 0)) > 0.5);
                const eps = FAAS_HIST_EPS[t.metric] ?? 0.5;
                const diff = c - p;
                let cls = diff > eps ? 'up' : (diff < -eps ? 'down' : 'same');
                if (FAAS_HIST_LOWER_BETTER.has(t.metric)) {
                    if (cls === 'up') cls = 'down'; else if (cls === 'down') cls = 'up';
                }
                dot.className = 'summary-trend-dot ' + (cls === 'same' ? (moved ? 'same-updated' : 'flat') : cls);
                const word = diff > eps ? 'Up' : (diff < -eps ? 'Down' : 'Same');
                const when = prev.date || 'prior day';
                dot.title = (cls === 'same'
                    ? (moved ? 'Data updated, but same as ' + when : 'Data not updated since ' + when)
                    : word + ' vs ' + when) + ' (' + faasHistFmt(t.metric, p) + ' → ' + faasHistFmt(t.metric, c)
                    + '). Click for rolling history.';
            });
        }

        // Click a badge → its rolling-history chart (bound once).
        FAAS_HIST_TILES.forEach(t => {
            const el = document.getElementById(t.id);
            if (!el || el.dataset.histBound) return;
            el.dataset.histBound = '1';
            el.classList.add('faas-hist-tile');
            el.title = (el.title ? el.title + ' · ' : '') + 'Click for rolling history';
            el.addEventListener('click', function () { openBadgeChart(t.metric, t.label, 'l30', t.scope); });
        });

        function faasScheduleTrendDots() {
            faasPaintTrendDots();   // repaint right away from the cached previous day
            faasPaintScopeDots();
            clearTimeout(faasDotTimer);
            faasDotTimer = setTimeout(function () {
                const cids = faasVisibleCids();
                const key = cids.join(',');
                if (key === faasDotPrevKey) return;
                const req = ++faasDotReq;
                const params = new URLSearchParams({ metric: 'tones' });
                if (cids.length) params.set('campaign_ids', cids.join(','));
                // POST: the campaign-id list is too long for a GET query string (HTTP 414).
                fetch('/facebook-all-ads-sheet/badge-history', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: params,
                })
                    .then(r => r.json())
                    .then(resp => {
                        if (req !== faasDotReq || !resp || !resp.success) return;
                        faasDotPrev = resp.prev || null;
                        faasDotPrevAll = resp.prev_all || null;
                        faasDotPrevEnabled = resp.prev_enabled || null;
                        faasDotPrevKey = key;
                        faasPaintTrendDots();
                        faasPaintScopeDots();
                    })
                    .catch(err => console.error('badge tones fetch failed:', err));
            }, 300);
        }

        // Trend dot on a Yesterday tile: yesterday vs the day before, same colour
        // standard as the L30 badges — green improved, red worse (Bid / ACOS / CPS are
        // lower-is-better), yellow = present both days but unchanged, grey = no prior day.
        const FAAS_Y_EPS = { bgt: 0.5, bid: 0.005, cvr: 0.05, acos: 0.05, ctr: 0.05,
                             impr: 0.5, clicks: 0.5, sold: 0.5, sales: 0.5, spend: 0.5, cps: 0.5 };
        function faasPaintYesterdayDot(el, k, cur, prev, prevDate) {
            let dot = el.querySelector('.summary-trend-dot');
            if (!dot) {
                dot = document.createElement('span');
                dot.className = 'summary-trend-dot none';
                el.insertBefore(dot, el.firstChild);
            }
            const ok = v => v !== null && v !== undefined && isFinite(v);
            if (!ok(cur) || !ok(prev)) {
                dot.className = 'summary-trend-dot none';
                dot.title = 'No prior day to compare yet. Click for daily history.';
                return;
            }
            const eps = FAAS_Y_EPS[k] ?? 0.5, diff = cur - prev;
            let cls = diff > eps ? 'up' : (diff < -eps ? 'down' : 'same-updated');
            if (!FAAS_KPI_HIGHER_BETTER[k]) {
                if (cls === 'up') cls = 'down'; else if (cls === 'down') cls = 'up';
            }
            dot.className = 'summary-trend-dot ' + cls;
            const word = diff > eps ? 'Up' : (diff < -eps ? 'Down' : 'Same');
            dot.title = word + ' vs ' + (prevDate || 'prior day') + ' (' + faasFmtKpi(k, prev) + ' → '
                + faasFmtKpi(k, cur) + '). Click for daily history.';
        }

        function faasPaintPeriodCards() {
            const d = faasPeriodData;
            const l30 = faasL30Totals ? faasPeriodMetrics({
                impr: faasL30Totals.impr, clk: faasL30Totals.clicks, spend: faasL30Totals.spend,
                sales: faasL30Totals.sales, sold: faasL30Totals.sold, sbgt: faasL30Totals.bgt,
            }) : null;
            // L30 sums → per-day pace for the additive tiles (BGT is already per day).
            const l30Daily = l30 ? Object.assign({}, l30, {
                impr: l30.impr / 30, clicks: l30.clicks / 30, spend: l30.spend / 30,
                sales: l30.sales / 30, sold: l30.sold / 30,
            }) : null;

            const days = d && d.l7_days > 0 ? d.l7_days : 0;
            const periods = {
                yesterday: d && d.yesterday ? faasPeriodMetrics(d.yesterday) : null,
                projected: d && d.l7 && days ? (function () {
                    const per = faasPeriodMetrics(d.l7);
                    // Additive sums: ÷ days with data × 30. BGT: average per day.
                    ['impr', 'clicks', 'spend', 'sales', 'sold'].forEach(k => { per[k] = per[k] / days * 30; });
                    per.bgt = per.bgt / days;
                    per.cps = per.sold > 0 ? per.spend / per.sold : null;
                    return per;
                })() : null,
            };
            const ref = { yesterday: l30Daily, projected: l30 };
            // Day before yesterday — for the Yesterday tiles' trend dots.
            const prevY = d && d.day_before ? faasPeriodMetrics(d.day_before) : null;

            document.querySelectorAll('#faasSummaryCards .faas-kpi-tile[data-period]').forEach(el => {
                const period = el.dataset.period, k = el.dataset.kpi;
                const m = periods[period];
                const valEl = el.querySelector('.faas-kpi-val');
                el.classList.remove('faas-cmp-better', 'faas-cmp-worse');
                if (!valEl) return;
                if (period === 'yesterday') faasPaintYesterdayDot(el, k, m ? m[k] : null, prevY ? prevY[k] : null,
                    d ? d.day_before_date : null);
                if (!m) { valEl.textContent = '—'; return; }
                valEl.textContent = faasFmtKpi(k, m[k]);
                const base = ref[period] ? ref[period][k] : null;
                const v = m[k];
                if (base === null || base === undefined || v === null || v === undefined
                    || !isFinite(base) || !isFinite(v) || Math.abs(v - base) < 1e-9) return;
                const better = FAAS_KPI_HIGHER_BETTER[k] ? v > base : v < base;
                el.classList.add(better ? 'faas-cmp-better' : 'faas-cmp-worse');
            });
        }

        function updateMetricBadges() {
            const countEl = document.getElementById('faasCountValue');
            const imprEl  = document.getElementById('faasImpressionsValue');
            const clkEl   = document.getElementById('faasClicksValue');
            const spendEl = document.getElementById('faasSpendValue');
            const salesEl = document.getElementById('faasSalesValue');
            const soldEl  = document.getElementById('faasSoldValue');
            const acosEl  = document.getElementById('faasAcosValue');
            const ctrEl   = document.getElementById('faasCtrValue');
            const cvrEl   = document.getElementById('faasCvrValue');
            if (!imprEl || !clkEl || !spendEl || !salesEl || !soldEl
                || !acosEl || !ctrEl || !cvrEl) return;

            let imprSum = 0, clkSum = 0, spendSum = 0, salesSum = 0, soldSum = 0, bgtSum = 0;
            let ltSpendSum = 0, ltSalesSum = 0;   // lifetime totals of the visible rows
            let ltImprSum = 0, ltClkSum = 0, ltSoldSum = 0;
            let visibleCount = 0;
            let activeCount = 0;
            // Same sums, but only over the ENABLED (active) campaigns → "L30 Enabled" card.
            const en = { n: 0, impr: 0, clk: 0, spend: 0, sales: 0, sold: 0, bgt: 0,
                         ltSpend: 0, ltSales: 0, ltImpr: 0, ltClk: 0, ltSold: 0 };
            if (tabulator) {
                // 'active' = rows after filters / search are applied,
                // which is what users see in the table.
                const rows = tabulator.getData('active') || [];
                visibleCount = rows.filter(r => !r._unattributed).length;
                rows.forEach(r => {
                    if (r._unattributed) return;   // not a campaign — keep it out of every total
                    if (statusKey(r.Status) === 'active') {
                        en.n++;
                        en.impr    += toNumber(r.IMPR);
                        en.clk     += toNumber(r.CLK);
                        en.spend   += toNumber(r.SPEND);
                        en.sales   += toNumber(r.SALES);
                        en.sold    += toNumber(r.SOLD);
                        en.bgt     += toNumber(r.Sbgt);
                        en.ltSpend += Number(r._lt_spend) || 0;
                        en.ltSales += Number(r._lt_sales) || 0;
                        en.ltImpr  += Number(r._lt_impr)  || 0;
                        en.ltClk   += Number(r._lt_clk)   || 0;
                        en.ltSold  += Number(r._lt_sold)  || 0;
                    }
                    ltSpendSum += Number(r._lt_spend) || 0;
                    ltSalesSum += Number(r._lt_sales) || 0;
                    ltImprSum  += Number(r._lt_impr)  || 0;
                    ltClkSum   += Number(r._lt_clk)   || 0;
                    ltSoldSum  += Number(r._lt_sold)  || 0;
                    imprSum  += toNumber(r.IMPR);
                    clkSum   += toNumber(r.CLK);
                    spendSum += toNumber(r.SPEND);
                    salesSum += toNumber(r.SALES);
                    soldSum  += toNumber(r.SOLD);
                    bgtSum   += toNumber(r.Sbgt);
                    if (statusKey(r.Status) === 'active') activeCount++;
                });
            }
            if (countEl) countEl.textContent = visibleCount.toLocaleString();
            const activeEl = document.getElementById('faasActiveValue');
            if (activeEl) activeEl.textContent = activeCount.toLocaleString();
            // Match column formatters: Spend & Sales are whole-dollar
            // amounts (controller already rounds them). Sold is a count.
            // Spend follows the visible row set (default Status=active) —
            // /all-marketplace-master FB Marketplace uses the same active total.
            imprEl.textContent  = imprSum.toLocaleString();
            clkEl.textContent   = clkSum.toLocaleString();
            spendEl.textContent = '$' + Math.round(spendSum).toLocaleString();
            salesEl.textContent = '$' + Math.round(salesSum).toLocaleString();
            soldEl.textContent  = soldSum.toLocaleString();
            // Ratios use the same decimals the controller passes to
            // divPct(): Acos → 0 dp, CTR & CVR → 1 dp.
            acosEl.textContent  = divPct(spendSum, salesSum, 0);
            ctrEl.textContent   = divPct(clkSum,   imprSum,  1);
            cvrEl.textContent   = divPct(soldSum,  clkSum,   1);
            // CPS mirrors the controller's cpsValue(): Spend / Sold, 0 dp,
            // "$0" when nothing was spent, "—" when spend has no sales.
            const cpsEl = document.getElementById('faasCpsValue');
            if (cpsEl) {
                cpsEl.textContent = spendSum <= 0 ? '$0'
                    : (soldSum > 0 ? '$' + Math.round(spendSum / soldSum).toLocaleString() : '—');
            }

            // AVG BID = Spend / Clicks (avg CPC); BGT = Σ Sbgt of the visible rows.
            const avgBidEl = document.getElementById('faasAvgBidValue');
            if (avgBidEl) {
                avgBidEl.textContent = clkSum > 0 ? '$' + (spendSum / clkSum).toFixed(2) : '$0';
            }
            const bgtEl = document.getElementById('faasBgtValue');
            if (bgtEl) bgtEl.textContent = '$' + Math.round(bgtSum).toLocaleString();

            // Lifetime badges: LT Sales = Σ lifetime sales; LT Acos% = Σ spend ÷ Σ sales
            // (same edge rules as the Acos column: no spend → 0%, spend but no sales → 100%).
            const ltSpendEl = document.getElementById('faasLtSpendValue');
            if (ltSpendEl) ltSpendEl.textContent = '$' + Math.round(ltSpendSum).toLocaleString();
            const ltSalesEl = document.getElementById('faasLtSalesValue');
            if (ltSalesEl) ltSalesEl.textContent = '$' + Math.round(ltSalesSum).toLocaleString();
            const ltAcosEl = document.getElementById('faasLtAcosValue');
            if (ltAcosEl) {
                ltAcosEl.textContent = (ltSpendSum <= 0 ? 0 : (ltSalesSum > 0 ? (ltSpendSum / ltSalesSum) * 100 : 100))
                    .toFixed(0) + '%';
            }
            const ltCtrEl = document.getElementById('faasLtCtrValue');
            if (ltCtrEl) ltCtrEl.textContent = divPct(ltClkSum, ltImprSum, 1);
            const ltSoldEl = document.getElementById('faasLtSoldValue');
            if (ltSoldEl) ltSoldEl.textContent = ltSoldSum.toLocaleString();
            const ltCvrEl = document.getElementById('faasLtCvrValue');
            if (ltCvrEl) ltCvrEl.textContent = divPct(ltSoldSum, ltClkSum, 1);
            // LT CPS = Σ lifetime spend ÷ Σ lifetime purchases ("—" when no purchases).
            const ltCpsEl = document.getElementById('faasLtCpsValue');
            if (ltCpsEl) {
                ltCpsEl.textContent = ltSpendSum <= 0 ? '$0'
                    : (ltSoldSum > 0 ? '$' + Math.round(ltSpendSum / ltSoldSum).toLocaleString() : '—');
            }

            // "L30 Enabled" card — same formulas as above, over the active campaigns only.
            const money0 = v => '$' + Math.round(v).toLocaleString();
            const enText = {
                n:       en.n.toLocaleString(),
                bgt:     money0(en.bgt),
                avgbid:  en.clk > 0 ? '$' + (en.spend / en.clk).toFixed(2) : '$0',
                impr:    en.impr.toLocaleString(),
                clicks:  en.clk.toLocaleString(),
                spend:   money0(en.spend),
                sales:   money0(en.sales),
                sold:    en.sold.toLocaleString(),
                acos:    divPct(en.spend, en.sales, 0),
                ctr:     divPct(en.clk, en.impr, 1),
                cvr:     divPct(en.sold, en.clk, 1),
                cps:     en.spend <= 0 ? '$0' : (en.sold > 0 ? money0(en.spend / en.sold) : '—'),
                ltspend: money0(en.ltSpend),
                ltsales: money0(en.ltSales),
                ltacos:  (en.ltSpend <= 0 ? 0 : (en.ltSales > 0 ? (en.ltSpend / en.ltSales) * 100 : 100)).toFixed(0) + '%',
                ltctr:   divPct(en.ltClk, en.ltImpr, 1),
                ltsold:  en.ltSold.toLocaleString(),
                ltcvr:   divPct(en.ltSold, en.ltClk, 1),
                ltcps:   en.ltSpend <= 0 ? '$0' : (en.ltSold > 0 ? money0(en.ltSpend / en.ltSold) : '—'),
            };
            Object.keys(enText).forEach(function (k) {
                const el = document.getElementById('faasEn_' + k);
                if (el) el.textContent = enText[k];
            });

            // Totals the Yesterday / Projected cards compare themselves against.
            faasL30Totals = { impr: imprSum, clicks: clkSum, spend: spendSum, sales: salesSum,
                              sold: soldSum, bgt: bgtSum,
                              n: visibleCount, active: activeCount,
                              ltSpend: ltSpendSum, ltSales: ltSalesSum, ltImpr: ltImprSum, ltClk: ltClkSum, ltSold: ltSoldSum };
            faasEnTotals = en;   // raw sums of the ACTIVE campaigns (L30 Enabled card)
            faasScheduleCardRefresh();
            faasScheduleTrendDots();

            // Keep the numeric average ACOS (matches the badge: ΣSPEND/ΣSALES,
            // 0 when there are no sales) in sync and repaint the Action column
            // so its red alert reflects the current visible average.
            const newAvgAcos = salesSum > 0 ? (spendSum / salesSum) * 100 : 0;
            if (newAvgAcos !== faasAvgAcos) {
                faasAvgAcos = newAvgAcos;
                faasReformatActionColumn();
            }
        }

        // ── Column visibility (channel_tabulator_column_settings) ─────
        function fetchColumnVisibility() {
            return fetch(`${COLUMN_VISIBILITY_URL}?channel=${encodeURIComponent(FAAS_COLUMN_CHANNEL)}`,
                { credentials: 'same-origin' })
                .then(r => r.json())
                .then(map => {
                    // Backend returns {} (empty object) when no row exists.
                    savedColumnVisibility = (map && typeof map === 'object' && !Array.isArray(map))
                        ? map
                        : {};
                    return savedColumnVisibility;
                })
                .catch(() => { savedColumnVisibility = {}; return {}; });
        }

        function applyColumnVisibility() {
            if (!tabulator) return;
            tabulator.getColumns().forEach(col => {
                const def = col.getDefinition();
                if (!def.field) return;
                const saved = savedColumnVisibility[def.field];
                if (saved === false) col.hide();
                else if (saved === true) col.show();
                // Never saved by this user → the column's designed default
                // (visible:false = unchecked in the Columns box).
                else if (def.visible === false) col.hide();
                else col.show();
            });
        }

        function saveColumnVisibility() {
            if (!tabulator) return Promise.resolve();
            const visibility = {};
            tabulator.getColumns().forEach(col => {
                const def = col.getDefinition();
                if (def.field) visibility[def.field] = col.isVisible();
            });
            savedColumnVisibility = visibility;
            return fetch(COLUMN_VISIBILITY_URL, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept':       'application/json',
                },
                body: JSON.stringify({
                    channel:    FAAS_COLUMN_CHANNEL,
                    visibility: visibility,
                }),
            }).catch(err => console.warn('column visibility save failed:', err));
        }

        // Which group of the Columns panel a column belongs to. Anything not listed
        // lands in "Other"; users can still drag a column to another group header
        // (remembered in this browser, like on the Amazon analytics page).
        const FAAS_COLVIS_GROUPS = {
            basic: new Set(['ch', 'ad_type', 'b2b_b2c', 'creator', 'tags', 'Campaign name', 'landing_page', 'media', 'CAMPAIGN ID', 'Link', 'Status',
                            '_action', 'Audit Req', 'History']),
            advertisement: new Set(['Acos', 'Sbgt', 'Meta Bgt', 'IMPR', 'CLK', 'CTR', 'SPEND', 'SALES', 'SOLD', 'CVR',
                                    'CPS', 'Sessions', 'Shopify Sales', 'Shopify Sold']),
            pricing: new Set(['Price', 'GPFT$', 'GPFT%', 'LMP']),
        };
        function faasColVisClassify(field) {
            if (FAAS_COLVIS_GROUPS.basic.has(field)) return 'basic';
            if (FAAS_COLVIS_GROUPS.advertisement.has(field)) return 'advertisement';
            if (FAAS_COLVIS_GROUPS.pricing.has(field)) return 'pricing';
            return 'other';   // Lifetime Spend / Sales / Acos / CTR, LT Sold / CVR / CPS, …
        }

        // Columns panel — the shared analytics panel (Show All / Show Default,
        // Basic / Pricing / Discounts / Advertisement / Other groups, drag to regroup),
        // built from whatever columns the table has, so new columns appear automatically.
        function buildColumnDropdown() {
            if (!tabulator) return;
            if (window.AnalyticsColVis) {
                window.AnalyticsColVis.install({
                    getTable:    function () { return tabulator; },
                    menuId:      'faasColumnDropdownMenu',
                    storageKey:  'facebook_all_ads_col_cats_v1',
                    skipFields:  ['_select', '_row_index'],
                    classify:    faasColVisClassify,
                    onSave:      function () { saveColumnVisibility(); },
                });
                window.AnalyticsColVis.rebuild(savedColumnVisibility, 'faasColumnDropdownMenu');
                return;
            }
            // Fallback if the shared panel script failed to load: plain checkbox list.
            const menu = document.getElementById('faasColumnDropdownMenu');
            if (!menu) return;
            menu.innerHTML = '';
            tabulator.getColumns().forEach(col => {
                const def = col.getDefinition();
                if (!def.field || def.field === '_row_index') return;
                const title = String(def.title || def.field).replace(/<[^>]*>/g, ' ').trim() || def.field;
                const li    = document.createElement('li');
                const label = document.createElement('label');
                label.style.cssText = 'display:flex; align-items:center; gap:6px; padding:4px 6px; cursor:pointer; user-select:none; white-space:nowrap;';
                const cb = document.createElement('input');
                cb.type    = 'checkbox';
                cb.value   = def.field;
                cb.checked = col.isVisible();
                cb.addEventListener('change', () => {
                    if (cb.checked) col.show();
                    else            col.hide();
                    saveColumnVisibility();
                });
                label.appendChild(cb);
                label.appendChild(document.createTextNode(title));
                li.appendChild(label);
                menu.appendChild(li);
            });
        }

        function bindSearch() {
            const input = document.getElementById('faas-search');
            if (!input || !tabulator) return;
            // Each keystroke recomposes the full filter list so the
            // search box, Sbgt, Type and Status filters always AND
            // together correctly.
            input.oninput = applyAllFilters;
            // CTR / CVR / Spend / ACOS range boxes re-run the same combined filter.
            ['faasCtrMin', 'faasCtrMax', 'faasCvrMin', 'faasCvrMax', 'faasSpendMin', 'faasSpendMax', 'faasAcosMin', 'faasAcosMax'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) el.oninput = applyAllFilters;
            });
        }

        // Read a numeric range box; returns null when blank / negative / non-numeric.
        function faasRangeVal(id) {
            const el = document.getElementById(id);
            if (!el) return null;
            const v = String(el.value || '').trim();
            if (v === '') return null;
            const n = parseFloat(v);
            return (Number.isFinite(n) && n >= 0) ? n : null;
        }

        // ── Wiring ──────────────────────────────────────────────
        function submitUpload() {
            const fileInput = document.getElementById('faasFile');
            const typeSel   = document.getElementById('faasUploadType');
            const uploadType = typeSel.value;
            if (!uploadType) {
                showStatus('Please pick an upload type (Campaign / Spend / Sales).', 'warn');
                return;
            }
            if (!fileInput.files.length) {
                showStatus('Please choose a file first.', 'warn');
                return;
            }

            const fd = new FormData();
            fd.append('file',        fileInput.files[0]);
            fd.append('upload_type', uploadType);
            fd.append('_token',      csrfToken);

            const btn = document.getElementById('faasUploadBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Uploading…';
            showStatus(`Parsing and importing as <strong>${uploadType}</strong> — this may take a moment for large files…`, 'info');

            fetch('/facebook-all-ads-sheet/upload', {
                method:      'POST',
                credentials: 'same-origin',
                headers:     { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body:        fd,
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) {
                    throw new Error(data.message || `HTTP ${r.status}`);
                }
                return data;
            })
            .then(resp => {
                fileInput.value = '';
                // Close the modal once the import succeeded.
                const modalEl = document.getElementById('faasUploadModal');
                if (modalEl && window.bootstrap?.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }
                clearStatus();
                // After any upload, return to the Merged view — that's where
                // the user expects to see Campaign + Spend together. The
                // newly-uploaded batch is automatically included because
                // Merged pulls the latest batch of each type.
                return loadBatches('__merged__').then(() => loadTable('__merged__'));
            })
            .catch(err => {
                showStatus('Upload failed: ' + err.message, 'error');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-upload me-1"></i> Upload';
            });
        }

        document.getElementById('faasUploadBtn').addEventListener('click', submitUpload);
        document.getElementById('faasUploadForm').addEventListener('submit', function (e) {
            // Pressing Enter inside the form should also trigger upload.
            e.preventDefault();
            submitUpload();
        });

        // Reset modal state when it's closed (so reopening shows a clean slate).
        document.getElementById('faasUploadModal')?.addEventListener('hidden.bs.modal', function () {
            clearStatus();
            document.getElementById('faasFile').value = '';
            document.getElementById('faasUploadType').value = '';
        });

        // ── SBGT Rule editor ──────────────────────────────────────────
        // Bands: { acos_from, acos_from_op, acos_to, acos_to_op,
        //          spend_from, spend_op, spend_to, sbgt, label, color }
        const SBGT_RULE_GET_URL  = '/facebook-all-ads-sheet/rule';
        const SBGT_RULE_SAVE_URL = '/facebook-all-ads-sheet/rule';
        let currentSbgtRule = { bands: [] };
        const DEFAULT_BAND_LABELS = ['Excellent', 'Good', 'Fair', 'Poor', 'Bad', 'Pause'];
        const SBGT_OPS = ['>', '>=', '<', '<=', '='];

        function sbgtOp(value, fallback) {
            return SBGT_OPS.includes(value) ? value : fallback;
        }

        function sbgtOpSelect(idx, field, value, fallback) {
            const current = sbgtOp(value, fallback);
            const opts = SBGT_OPS.map(op => {
                const label = op.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                const selected = op === current ? ' selected' : '';
                return `<option value="${label}"${selected}>${label}</option>`;
            }).join('');
            return `<select class="form-select form-select-sm" data-idx="${idx}" data-field="${field}" style="width:4.4rem;flex:0 0 auto;">${opts}</select>`;
        }

        /** Upgrade legacy acos_max-only bands to From–To for the editor. */
        function normalizeSbgtBandsForUi(bands) {
            if (!Array.isArray(bands) || !bands.length) return [];
            const hasFromTo = bands.some(b =>
                b && (b.acos_from !== undefined && b.acos_from !== null
                    || b.acos_to !== undefined && b.acos_to !== null)
            );
            const withDefaults = (b, i) => {
                const label = (b.label ?? '').toString().trim();
                return {
                    acos_from:    Number(b.acos_from ?? 0),
                    acos_from_op: sbgtOp(b.acos_from_op, '>='),
                    acos_to:      Number(b.acos_to ?? 9999),
                    acos_to_op:   sbgtOp(b.acos_to_op, '<='),
                    spend_from:   Number(b.spend_from ?? 0),
                    spend_op:     sbgtOp(b.spend_op, '>='),
                    spend_to:     Number(b.spend_to ?? 9999),
                    sbgt:         b.sbgt,
                    label:        label || (DEFAULT_BAND_LABELS[i] || 'Band'),
                    color:        b.color ?? '#6c757d',
                };
            };
            if (hasFromTo) {
                return renameLastBand(bands.map((b, i) => withDefaults(b, i)));
            }
            const sorted = [...bands].sort(
                (a, b) => (Number(a.acos_max) || 0) - (Number(b.acos_max) || 0)
            );
            let prevTo = 0;
            return renameLastBand(sorted.map((b, i) => {
                const to = Number(b.acos_max ?? 9999);
                const row = withDefaults({
                    ...b,
                    acos_from: prevTo,
                    acos_to:   to,
                }, i);
                prevTo = to;
                return row;
            }));
        }

        /** The last band used to be labeled Critical. Show it as Pause. */
        function renameLastBand(bands) {
            if (!bands.length) return bands;
            const last = bands[bands.length - 1];
            if (String(last.label || '').trim().toLowerCase() === 'critical') {
                last.label = 'Pause';
            }
            return bands;
        }

        // Selected values for each multi-select filter. Empty set →
        // that filter is inactive.
        let sbgtFilterSelected   = new Set();   // numbers (1..20)
        let typeFilterSelected   = new Set();   // ad-type strings
        let b2bFilterSelected    = new Set();   // B2B / B2C tags
        let creatorFilterSelected = new Set();  // creator names (Mariya / Rahul)
        let tagFilterSelected    = new Set();   // tag names ticked in this visit
        let tagFilterMatch       = 'all';       // a row matches only when it has every ticked tag
        const creatorTagSel      = {};          // creator name → Set of ticked tags in that creator's Tags filter
        let statusFilterSelected = new Set();   // status strings (lowercased keys)
        // Distinct Status values seen in the current dataset — refilled
        // every time loadTable() returns. Used to drive the Status
        // dropdown's checkbox list.
        let statusValues = [];
        // Default behaviour: show only "active" status rows on the
        // very first table load. Once true, we never auto-tick again
        // so any explicit user choice (including clearing all) sticks.
        let defaultStatusApplied = false;

        // Same colour map formatStatusCell uses, exposed so the Status
        // filter can prefix each option with the matching dot.
        const STATUS_DOTS = {
            'active'         : '#16a34a',
            'inactive'       : '#ca8a04',
            'archived'       : '#dc2626',
            'not_delivering' : '#2563eb',
        };
        function statusKey(s) {
            return (s ?? '').toString().toLowerCase().replace(/[\s_-]+/g, '_');
        }
        function statusDotColor(s) {
            return STATUS_DOTS[statusKey(s)] || '#9ca3af';
        }

        // Composite filter — every active source AND-ed together
        // through a single Tabulator function filter. Mixing filter
        // objects with raw functions inside setFilter([...]) is
        // unreliable in Tabulator 6; a single combined predicate
        // sidesteps that and behaves identically across versions.
        function applyAllFilters() {
            if (!tabulator) return;

            const sbgtSel   = sbgtFilterSelected;
            const typeSel   = typeFilterSelected;
            const b2bSel    = b2bFilterSelected;
            const creatorSel = creatorFilterSelected;
            const tagSel     = tagFilterSelected;
            // Creator Tags filters (OR across creators): a row passes when it is that
            // creator's campaign AND carries every tag ticked in that creator's filter.
            const ctNames    = Object.keys(creatorTagSel).filter(n => creatorTagSel[n] && creatorTagSel[n].size > 0);
            // Every known status ticked = no Status filter (so rows with a blank
            // Status still show under the default "all").
            const statusAllTicked = statusFilterSelected.size > 0
                && (statusValues || []).every(v => statusFilterSelected.has(statusKey(v)));
            const statusSel = statusAllTicked ? new Set() : statusFilterSelected;
            const term = (document.getElementById('faas-search')?.value || '')
                .toLowerCase().trim();

            // CTR / CVR numeric range bounds (blank / negative → no bound).
            const ctrMin = faasRangeVal('faasCtrMin');
            const ctrMax = faasRangeVal('faasCtrMax');
            const cvrMin = faasRangeVal('faasCvrMin');
            const cvrMax = faasRangeVal('faasCvrMax');
            const spendMin = faasRangeVal('faasSpendMin');
            const spendMax = faasRangeVal('faasSpendMax');
            const acosMin = faasRangeVal('faasAcosMin');
            const acosMax = faasRangeVal('faasAcosMax');
            const hasRange = ctrMin !== null || ctrMax !== null || cvrMin !== null || cvrMax !== null
                || spendMin !== null || spendMax !== null || acosMin !== null || acosMax !== null;

            // Fast path — no filters active → clear so Tabulator skips
            // the per-row predicate cost entirely.
            if (sbgtSel.size === 0 && typeSel.size === 0 && b2bSel.size === 0 && creatorSel.size === 0 && tagSel.size === 0 && ctNames.length === 0 && statusSel.size === 0 && !term && !hasRange) {
                tabulator.clearFilter(false);
                return;
            }

            tabulator.setFilter(function (row) {
                // The pink "Unattributed Meta orders" row is always shown.
                if (row._unattributed) return true;
                // Sbgt — exact-match by numeric value.
                if (sbgtSel.size > 0) {
                    const v = Number(row['Sbgt']);
                    if (!sbgtSel.has(v)) return false;
                }
                // CTR / CVR — numeric min-max on the "X.Y%" ratio strings.
                if (hasRange) {
                    const ctr = toNumber(row['CTR']);
                    const cvr = toNumber(row['CVR']);
                    if (ctrMin !== null && ctr < ctrMin) return false;
                    if (ctrMax !== null && ctr > ctrMax) return false;
                    if (cvrMin !== null && cvr < cvrMin) return false;
                    if (cvrMax !== null && cvr > cvrMax) return false;
                    const spend = toNumber(row['SPEND']);
                    if (spendMin !== null && spend < spendMin) return false;
                    if (spendMax !== null && spend > spendMax) return false;
                    const acos = toNumber(row['Acos']);
                    if (acosMin !== null && acos < acosMin) return false;
                    if (acosMax !== null && acos > acosMax) return false;
                }
                // Type (ad_type) — exact-match by full string.
                if (typeSel.size > 0) {
                    if (!typeSel.has(row['ad_type'])) return false;
                }
                if (b2bSel.size > 0) {
                    if (!b2bSel.has(row['b2b_b2c'])) return false;
                }
                if (creatorSel.size > 0) {
                    if (!creatorSel.has(row['creator'])) return false;
                }
                if (tagSel.size > 0 && !rowMatchesTagFilter(row, tagSel)) return false;
                if (ctNames.length > 0
                    && !ctNames.some(n => row['creator'] === n && rowMatchesTagFilter(row, creatorTagSel[n]))) return false;
                // Status — normalised keys so "Not delivering",
                // "not_delivering", "Not-Delivering" all match.
                if (statusSel.size > 0) {
                    if (!statusSel.has(statusKey(row['Status']))) return false;
                }
                // Free-text search — match against any column whose
                // key isn't an internal/hidden one (prefix `_`).
                if (term) {
                    let hit = false;
                    for (const k in row) {
                        if (k.startsWith('_')) continue;
                        const cell = row[k];
                        if (cell != null && String(cell).toLowerCase().includes(term)) {
                            hit = true;
                            break;
                        }
                    }
                    if (!hit) return false;
                }
                return true;
            });
        }

        // Build / refresh the toolbar Sbgt filter dropdown. Each band
        // becomes a checkbox row with its band colour as a leading
        // dot, matching the colour painting in the table cells.
        function buildSbgtFilter() {
            const menu = document.getElementById('faasSbgtFilterMenu');
            if (!menu) return;
            // Wipe everything except the All / None header row, which
            // is the first <li> in the menu.
            const headerLi = menu.firstElementChild;
            menu.innerHTML = '';
            if (headerLi) menu.appendChild(headerLi);

            // Sort by sbgt desc so the "best" band sits at the top.
            const bands = (currentSbgtRule.bands || []).slice().sort(
                (a, b) => (Number(b.sbgt) || 0) - (Number(a.sbgt) || 0)
            );

            // Drop any selected values that no longer exist in the
            // current rule (band may have been removed in the modal).
            const valid = new Set(bands.map(b => Number(b.sbgt)));
            sbgtFilterSelected = new Set([...sbgtFilterSelected].filter(v => valid.has(v)));

            bands.forEach(b => {
                const li    = document.createElement('li');
                const label = document.createElement('label');
                label.style.cssText = 'display:flex;align-items:center;gap:8px;'
                                    + 'padding:4px 6px;cursor:pointer;user-select:none;'
                                    + 'white-space:nowrap;font-size:12px;';
                const cb = document.createElement('input');
                cb.type    = 'checkbox';
                cb.value   = String(b.sbgt);
                cb.checked = sbgtFilterSelected.has(Number(b.sbgt));
                cb.addEventListener('change', () => {
                    if (cb.checked) sbgtFilterSelected.add(Number(b.sbgt));
                    else            sbgtFilterSelected.delete(Number(b.sbgt));
                    applySbgtFilter();
                });

                const schema = acosSchemaStyleForBand(b.acos_from, b.acos_to);
                const dot = document.createElement('span');
                dot.style.cssText = `display:inline-block;width:10px;height:10px;`
                                  + `border-radius:50%;background:${schema.bg};`
                                  + `box-shadow:0 0 0 1px rgba(0,0,0,0.05);`;

                const text = document.createElement('span');
                text.textContent = `${b.sbgt}${b.label ? ' · ' + b.label : ''}`;

                label.appendChild(cb);
                label.appendChild(dot);
                label.appendChild(text);
                li.appendChild(label);
                menu.appendChild(li);
            });

            updateSbgtFilterLabel();
        }

        // Update the button text to reflect the current selection count.
        function updateSbgtFilterLabel() {
            const lbl = document.getElementById('faasSbgtFilterLabel');
            if (!lbl) return;
            const n = sbgtFilterSelected.size;
            if (n === 0)        lbl.textContent = 'Sbgt: all';
            else if (n <= 3)    lbl.textContent = 'Sbgt: ' + [...sbgtFilterSelected].sort((a,b)=>b-a).join(', ');
            else                lbl.textContent = `Sbgt: ${n} bands`;
        }

        // Sbgt selection changed — refresh label, recompose all filters.
        function applySbgtFilter() {
            updateSbgtFilterLabel();
            applyAllFilters();
        }

        // "All" → tick every band; "None" → clear all ticks.
        document.getElementById('faasSbgtFilterAll')?.addEventListener('click', function () {
            sbgtFilterSelected = new Set(
                (currentSbgtRule.bands || []).map(b => Number(b.sbgt))
            );
            buildSbgtFilter();
            applySbgtFilter();
        });
        document.getElementById('faasSbgtFilterClear')?.addEventListener('click', function () {
            sbgtFilterSelected = new Set();
            buildSbgtFilter();
            applySbgtFilter();
        });

        // ── Generic builder for Type / Status multi-select dropdowns ──
        // Each option is rendered as [checkbox] [colour-dot] [label].
        function buildCheckboxFilter(menuId, options, selectedSet, onChange) {
            const menu = document.getElementById(menuId);
            if (!menu) return;
            // Tag filter keeps its choices in a fixed-height list. Other
            // filters still render options directly under the header row.
            const list = menu.querySelector('[data-faas-filter-list]');
            const host = list || menu;
            if (list) {
                list.innerHTML = '';
            } else {
                const headerLi = menu.firstElementChild;
                menu.innerHTML = '';
                if (headerLi) menu.appendChild(headerLi);
            }

            // Drop selections that no longer exist in the option list.
            const validValues = new Set(options.map(o => o.value));
            [...selectedSet].forEach(v => { if (!validValues.has(v)) selectedSet.delete(v); });

            const tableMode = !!list && list.tagName === 'TBODY';
            options.forEach(opt => {
                const li    = document.createElement(tableMode ? 'tr' : 'li');
                const label = document.createElement('label');
                label.style.cssText = 'display:flex;align-items:center;gap:8px;'
                                    + 'padding:4px 6px;cursor:pointer;user-select:none;'
                                    + 'white-space:nowrap;font-size:12px;';
                const cb = document.createElement('input');
                cb.type    = 'checkbox';
                cb.value   = String(opt.value);
                cb.checked = selectedSet.has(opt.value);
                cb.addEventListener('change', () => {
                    if (cb.checked) selectedSet.add(opt.value);
                    else            selectedSet.delete(opt.value);
                    onChange();
                });
                const dot = document.createElement('span');
                dot.style.cssText = `display:inline-block;width:10px;height:10px;`
                                  + `border-radius:50%;background:${opt.color || '#9ca3af'};`
                                  + `box-shadow:0 0 0 1px rgba(0,0,0,0.05);`;
                const text = document.createElement('span');
                text.textContent = opt.label;
                label.append(cb, dot, text);
                li.dataset.name = String(opt.label ?? '');
                if (tableMode) {
                    // Table row: [☐ ● tag name] | # | LT Spend | … (one <td> per stat).
                    label.style.cssText = 'display:flex;align-items:center;gap:8px;margin:0;cursor:pointer;user-select:none;';
                    text.style.cssText = 'flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;';
                    const nameTd = document.createElement('td');
                    nameTd.className = 'faas-tt-name';
                    nameTd.appendChild(label);
                    li.appendChild(nameTd);
                    // "M Ads" (Req R) = Req − Active, floored at 0 (last column; filled below).
                    const reqRTd = document.createElement('td');
                    reqRTd.className = 'faas-tt-reqr';
                    const activeN = parseInt((opt.cells || [])[0], 10) || 0;
                    const paintReqR = function (req) {
                        const gap = Math.max(0, (Number(req) || 0) - activeN);
                        reqRTd.innerHTML = '<span class="faas-chip ' + (gap > 0 ? 'faas-chip--reqr-gap' : 'faas-chip--reqr-ok') + '">' + gap + '</span>';
                        if (typeof opt.badgeRefresh === 'function') opt.badgeRefresh();
                        else if (typeof faasUpdateTagBadges === 'function') faasUpdateTagBadges();
                    };
                    li.classList.toggle('is-picked', selectedSet.has(opt.value));
                    cb.addEventListener('change', () => li.classList.toggle('is-picked', cb.checked));
                    paintReqR(opt.reqValue ?? 10);
                    if (opt.reqReadonly) {
                        // Main Tags modal: Req = Σ of each creator's own Req (edit it in their modals).
                        const reqTd = document.createElement('td');
                        reqTd.className = 'faas-tt-req';
                        const box = document.createElement('span');
                        box.className = 'faas-req-sum';
                        box.textContent = String(opt.reqValue ?? 0);
                        box.title = opt.reqTitle || '';
                        reqTd.appendChild(box);
                        li.appendChild(reqTd);
                    } else if (opt.reqId !== undefined) {
                        // Editable "Req" cell (saved per tag, default 10).
                        const reqTd = document.createElement('td');
                        reqTd.className = 'faas-tt-req';
                        const inp = document.createElement('input');
                        inp.type = 'number';
                        inp.min = '0';
                        inp.step = '1';
                        inp.className = 'faas-req-input';
                        inp.value = String(opt.reqValue ?? 10);
                        inp.title = 'Req — edit and press Enter / click away to save';
                        ['click', 'mousedown', 'keydown', 'keyup'].forEach(function (ev) {
                            inp.addEventListener(ev, function (e) { e.stopPropagation(); });
                        });
                        inp.addEventListener('keydown', function (e) {
                            if (e.key === 'Enter') { e.preventDefault(); inp.blur(); }
                        });
                        inp.addEventListener('change', function () {
                            const n = Math.max(0, parseInt(inp.value, 10));
                            const prev = opt.reqValue ?? 10;
                            if (!isFinite(n)) { inp.value = String(prev); return; }
                            inp.value = String(n);
                            const tagRef = (SHEET_TAGS || []).find(x => x.id === opt.reqId);
                            // Creator modals keep their OWN Req (never touches the general / other creator's).
                            const setRef = function (v) {
                                if (!tagRef) return;
                                if (opt.reqCreator) {
                                    tagRef.creator_reqs = tagRef.creator_reqs || {};
                                    tagRef.creator_reqs[opt.reqCreator] = v;
                                } else {
                                    tagRef.req = v;
                                }
                            };
                            setRef(n);                           // optimistic (badges read this)
                            paintReqR(n);
                            const reqBody = opt.reqCreator ? { req: n, creator: opt.reqCreator } : { req: n };
                            tagJson('/facebook-all-ads-sheet/tags/' + opt.reqId + '/req', reqBody)
                                .then(function () {
                                    opt.reqValue = n;
                                })
                                .catch(function (err) {
                                    inp.value = String(prev);
                                    setRef(prev);
                                    paintReqR(prev);
                                    alert('Could not save Req: ' + (err.message || 'error'));
                                });
                        });
                        reqTd.appendChild(inp);
                        li.appendChild(reqTd);
                    }
                    (opt.cells || []).forEach(function (val, i) {
                        const td = document.createElement('td');
                        const s = String(val);
                        if (i === 0) {
                            // Active campaigns → blue pill (grey when none).
                            td.innerHTML = '<span class="faas-chip ' + (parseInt(s, 10) > 0 ? 'faas-chip--active' : 'faas-chip--zero') + '">' + s + '</span>';
                            if (opt.countTitle) td.title = opt.countTitle;
                        } else if (i === 3) {
                            // LT Acos → green / amber / red chip.
                            const n = parseFloat(s);
                            const cls = !isFinite(n) ? 'faas-chip--none' : (n < 30 ? 'faas-chip--good' : (n < 50 ? 'faas-chip--warn' : 'faas-chip--bad'));
                            td.innerHTML = '<span class="faas-chip ' + cls + '">' + s + '</span>';
                        } else {
                            td.textContent = s;
                        }
                        li.appendChild(td);
                    });
                    li.appendChild(reqRTd);
                    // Delete-tag cross (same action as the × in the campaign Tags popover).
                    const delTd = document.createElement('td');
                    delTd.className = 'faas-tt-del';
                    if (opt.tagDef && !opt.tagDef.is_default) {
                        const del = document.createElement('button');
                        del.type = 'button';
                        del.className = 'faas-tagm-x';
                        del.title = 'Delete tag';
                        del.setAttribute('aria-label', 'Delete ' + opt.label);
                        del.textContent = '×';
                        ['click', 'mousedown'].forEach(function (ev) {
                            del.addEventListener(ev, function (e) { e.stopPropagation(); });
                        });
                        del.addEventListener('click', function (e) {
                            e.preventDefault();
                            deleteSheetTag(opt.tagDef);
                        });
                        delTd.appendChild(del);
                    }
                    li.appendChild(delTd);
                    host.appendChild(li);
                    return;
                }
                // Optional count badge, pushed to the right edge of the row.
                if (Array.isArray(opt.cells)) {
                    // Fixed-width stat cells (Tags dropdown: count + LT totals).
                    text.style.cssText = 'flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;';
                    opt.cells.forEach(function (val, i) {
                        const cell = document.createElement('span');
                        cell.className = 'faas-opt-cell';
                        cell.textContent = String(val);
                        if (i === 0 && opt.countTitle) cell.title = opt.countTitle;
                        label.appendChild(cell);
                    });
                } else if (opt.count !== undefined && opt.count !== null) {
                    const cnt = document.createElement('span');
                    cnt.className = 'faas-opt-count';
                    cnt.textContent = String(opt.count);
                    if (opt.countTitle) cnt.title = opt.countTitle;
                    label.appendChild(cnt);
                }
                li.appendChild(label);
                host.appendChild(li);
            });
        }

        // ── Type filter ──────────────────────────────────────────────
        function buildTypeFilter() {
            const opts = (AD_TYPES || []).map(v => ({
                value: v,
                label: shortAdType(v),
                color: (adTypeColor(v) || {}).bg || '#9ca3af',
            }));
            buildCheckboxFilter('faasTypeFilterMenu', opts, typeFilterSelected, function () {
                updateTypeFilterLabel();
                applyAllFilters();
            });
            updateTypeFilterLabel();
        }
        function updateTypeFilterLabel() {
            const lbl = document.getElementById('faasTypeFilterLabel');
            if (!lbl) return;
            const n = typeFilterSelected.size;
            if (n === 0)     lbl.textContent = 'Type: all';
            else if (n <= 2) lbl.textContent = 'Type: ' + [...typeFilterSelected].map(shortAdType).join(', ');
            else             lbl.textContent = `Type: ${n} sel`;
        }
        document.getElementById('faasTypeFilterAll')?.addEventListener('click', function () {
            typeFilterSelected = new Set(AD_TYPES || []);
            buildTypeFilter();
            applyAllFilters();
        });
        function buildB2bFilter() {
            const opts = (B2B_OPTIONS || []).map(v => ({
                value: v,
                label: v,
                color: (b2bColor(v) || {}).bg || '#9ca3af',
            }));
            buildCheckboxFilter('faasB2bFilterMenu', opts, b2bFilterSelected, function () {
                updateB2bFilterLabel();
                applyAllFilters();
            });
            updateB2bFilterLabel();
        }
        function updateB2bFilterLabel() {
            const lbl = document.getElementById('faasB2bFilterLabel');
            if (!lbl) return;
            const n = b2bFilterSelected.size;
            if (n === 0)     lbl.textContent = 'B2B / B2C: all';
            else if (n <= 2) lbl.textContent = 'B2B / B2C: ' + [...b2bFilterSelected].join(', ');
            else             lbl.textContent = `B2B / B2C: ${n} sel`;
        }
        document.getElementById('faasB2bFilterAll')?.addEventListener('click', function () {
            b2bFilterSelected = new Set(B2B_OPTIONS || []);
            buildB2bFilter();
            applyAllFilters();
        });
        document.getElementById('faasB2bFilterClear')?.addEventListener('click', function () {
            b2bFilterSelected = new Set();
            buildB2bFilter();
            applyAllFilters();
        });

        // ── Creator filter (Mariya / Rahul) ──────────────────────────
        function buildCreatorFilter() {
            const menu = document.getElementById('faasCreatorFilterMenu');
            if (!menu) return;
            const headerLi = menu.firstElementChild;
            menu.innerHTML = '';
            if (headerLi) menu.appendChild(headerLi);

            (CREATOR_OPTIONS || []).forEach(opt => {
                const li    = document.createElement('li');
                const label = document.createElement('label');
                label.className = 'faas-creator-filter-item';
                label.style.cssText = 'padding:4px 6px;cursor:pointer;user-select:none;'
                                    + 'white-space:nowrap;font-size:12px;';
                const cb = document.createElement('input');
                cb.type    = 'checkbox';
                cb.value   = opt.name;
                cb.checked = creatorFilterSelected.has(opt.name);
                cb.addEventListener('change', () => {
                    if (cb.checked) creatorFilterSelected.add(opt.name);
                    else            creatorFilterSelected.delete(opt.name);
                    updateCreatorFilterLabel();
                    applyAllFilters();
                });
                const photo = document.createElement('span');
                photo.innerHTML = creatorAvatarHtml(opt.name);
                const text = document.createElement('span');
                text.textContent = opt.name;
                label.append(cb, photo, text);
                li.appendChild(label);
                menu.appendChild(li);
            });
            updateCreatorFilterLabel();
        }
        function updateCreatorFilterLabel() {
            const lbl = document.getElementById('faasCreatorFilterLabel');
            if (!lbl) return;
            const n = creatorFilterSelected.size;
            lbl.textContent = n === 0 ? 'Creator: all' : 'Creator: ' + [...creatorFilterSelected].join(', ');
        }
        document.getElementById('faasCreatorFilterAll')?.addEventListener('click', function () {
            creatorFilterSelected = new Set((CREATOR_OPTIONS || []).map(o => o.name));
            buildCreatorFilter();
            applyAllFilters();
        });
        document.getElementById('faasCreatorFilterClear')?.addEventListener('click', function () {
            creatorFilterSelected = new Set();
            buildCreatorFilter();
            applyAllFilters();
        });

        function refreshSheetTagsFromServer() {
            const seq = ++tagRefreshSeq;
            const gen = tagCatalogGen;
            return fetch('/facebook-all-ads-sheet/tags', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            }).then(function (r) {
                return r.ok ? r.json() : null;
            }).then(function (data) {
                if (seq !== tagRefreshSeq || gen !== tagCatalogGen) return;
                if (!data || !Array.isArray(data.tags)) return;
                setSheetTags(data.tags);
            }).catch(function () {});
        }
        function rowMatchesTagFilter(row, tagSel) {
            const tags = Array.isArray(row.tags) ? row.tags : [];
            let ok = true;
            tagSel.forEach(function (t) {
                if (tags.indexOf(t) === -1) ok = false;
            });
            return ok;
        }
        // Rows used for the count badges in the Status / Tags dropdowns.
        function faasCountRows(rows) {
            if (Array.isArray(rows)) return rows;
            try { if (tabulator && typeof tabulator.getData === 'function') return tabulator.getData() || []; } catch (e) {}
            return [];
        }
        // Req of a tag. With a creator: that creator's OWN Req (kept apart from the
        // general one); until it has been set there, it starts from the general Req.
        function faasTagReq(t, creator) {
            const general = (t.req === undefined || t.req === null) ? 10 : Number(t.req);
            if (!creator) {
                // General (main) Tags modal: Req = Σ of every creator's own Req (Mariya + Rahul).
                return (CREATOR_OPTIONS || []).reduce(function (sum, o) { return sum + faasTagReq(t, o.name); }, 0);
            }
            const own = t.creator_reqs ? t.creator_reqs[creator] : undefined;
            return (own === undefined || own === null) ? general : Number(own);
        }
        // Table options for a Tags modal. `creator` = null → every campaign; a name →
        // only that creator's campaigns (the Rahul / Mariya Tags filters).
        function faasTagOptions(creator) {
            // Per tag, over its ACTIVE campaigns: count + lifetime (LT) totals.
            // Ratios are recomputed from the summed raw numbers (not averaged).
            const agg = {};
            faasCountRows().forEach(function (r) {
                if (r._unattributed || statusKey(r['Status']) !== 'active') return;
                if (creator && r['creator'] !== creator) return;
                (Array.isArray(r.tags) ? r.tags : []).forEach(function (n) {
                    const a = agg[n] || (agg[n] = { n: 0, spend: 0, sales: 0, impr: 0, clk: 0, sold: 0 });
                    a.n++;
                    a.spend += Number(r._lt_spend) || 0;
                    a.sales += Number(r._lt_sales) || 0;
                    a.impr  += Number(r._lt_impr)  || 0;
                    a.clk   += Number(r._lt_clk)   || 0;
                    a.sold  += Number(r._lt_sold)  || 0;
                });
            });
            const money = v => '$' + Math.round(v).toLocaleString('en-US');
            const pct   = (num, den, dp) => den > 0 ? (num / den * 100).toFixed(dp) + '%' : '—';
            const cellsFor = function (a) {
                if (!a) return ['0', '$0', '$0', '—', '—', '0', '—', '—'];
                return [
                    String(a.n), money(a.spend), money(a.sales),
                    a.spend > 0 || a.sales > 0 ? (a.sales > 0 ? Math.round(a.spend / a.sales * 100) + '%' : '100%') : '—',
                    pct(a.clk, a.impr, 1), a.sold.toLocaleString('en-US'), pct(a.sold, a.clk, 1),
                    a.sold > 0 ? money(a.spend / a.sold) : '—',
                ];
            };
            const opts = [];
            (SHEET_TAGS || []).forEach(function (t) {
                opts.push({
                    value: t.name,
                    label: t.name,
                    color: (adTypeColor(t.name) || {}).bg || '#9ca3af',
                    cells: cellsFor(agg[t.name]),
                    reqId: t.id,
                    tagDef: t,
                    reqCreator: creator || null,
                    reqReadonly: !creator,
                    reqTitle: 'Req = ' + (CREATOR_OPTIONS || []).map(function (o) { return o.name + ' ' + faasTagReq(t, o.name); }).join(' + '),
                    reqValue: faasTagReq(t, creator),
                    countTitle: creator ? ('Active campaigns of ' + creator + ' with this tag') : 'Active campaigns with this tag',
                });
            });
            return opts;
        }
        function buildTagFilter() {
            buildCheckboxFilter('faasTagFilterMenu', faasTagOptions(null), tagFilterSelected, function () {
                updateTagFilterLabel();
                applyAllFilters();
                faasUpdateTagBadges();
            });
            updateTagFilterLabel();
            applyTagFilterSearch();
            faasUpdateTagBadges();
            buildCreatorTagFilters();
        }
        // ── Creator Tags filters (Rahul / Mariya) ───────────────────
        // Creator tag badges for the ATE (Auto Task Event) picker: "Tag Rahul · M Ads", "Tag Mariya · LT Spend", …
        // Kept in an off-screen box (ATE only reads page badges that are rendered, and skips modals).
        // Nothing is published until the table has rows, so ATE never sees half-loaded numbers.
        function faasPublishAceTagBadges(items) {
            const host = document.getElementById('faasAceTagBadges');
            if (!host) return;
            if (!faasCountRows().length) { host.innerHTML = ''; return; }
            host.innerHTML = items.map(function (it) {
                return '<span id="' + it.id + '" data-ace-label="' + escapeHtml(it.label) + '">' + escapeHtml(it.short) + ': ' + it.value + '</span>';
            }).join('');
        }
        function buildCreatorTagFilters() {
            const aceItems = [];
            document.querySelectorAll('.faas-ctag-menu').forEach(function (menu) {
                const creator = menu.dataset.creator;
                const sel = creatorTagSel[creator] || (creatorTagSel[creator] = new Set());
                const opts = faasTagOptions(creator);
                opts.forEach(function (o) { o.badgeRefresh = function () { faasUpdateCreatorTagBadges(menu); }; });
                buildCheckboxFilter(menu.id, opts, sel, function () {
                    updateCreatorTagLabel(menu);
                    applyAllFilters();
                    faasUpdateCreatorTagBadges(menu);
                });
                updateCreatorTagLabel(menu);
                faasApplyTagSearch(menu.querySelector('.faas-ctag-search'), menu.querySelector('.faas-ctag-list'));
                faasUpdateCreatorTagBadges(menu);
                // Only the badges at the top of this creator's Tags modal (not the per-tag table rows),
                // taken over every tag (nothing ticked) so the numbers don't change with the filter.
                faasPaintTagBadges(null, new Set(), creator).forEach(function (it) {
                    if (it[0] === 'Selected' || it[0] === 'Tags') return;   // not creator-specific / not a metric
                    const slug = String(it[0]).toLowerCase().replace(/[^a-z0-9]+/g, '');
                    aceItems.push({
                        id: 'faasAceTag_' + String(creator).toLowerCase().replace(/[^a-z0-9]+/g, '') + '_' + slug,
                        label: 'Tag ' + creator + ' · ' + it[0],
                        short: it[0],
                        value: it[1],
                    });
                });
            });
            faasPublishAceTagBadges(aceItems);
        }
        function updateCreatorTagLabel(menu) {
            const creator = menu.dataset.creator;
            const sel = creatorTagSel[creator] || new Set();
            const lbl = menu.parentElement.querySelector('.faas-ctag-label');
            if (!lbl) return;
            const n = sel.size;
            lbl.textContent = creator + ' tags: ' + (n === 0 ? 'all' : (n <= 2 ? [...sel].join(', ') : n + ' sel'));        }
        function faasUpdateCreatorTagBadges(onlyMenu) {
            const menus = onlyMenu ? [onlyMenu] : [...document.querySelectorAll('.faas-ctag-menu')];
            menus.forEach(function (menu) {
                const creator = menu.dataset.creator;
                faasPaintTagBadges(menu.querySelector('.faas-ctag-badges'), creatorTagSel[creator] || new Set(), creator);
            });
        }
        // KPI badges at the top of the Tags modal. Scope = the ticked tags (campaigns
        // that carry ALL of them, same as the filter) or, with nothing ticked, every
        // active campaign that has at least one tag. Each campaign counts once.
        function faasUpdateTagBadges() {
            faasPaintTagBadges(document.getElementById('faasTagBadges'), tagFilterSelected, null);
        }
        // Paints the badge row into `host` (when given) and returns the badge items [label, value, colour].
        function faasPaintTagBadges(host, sel, creator) {
            const tags = SHEET_TAGS || [];
            const perTag = {};
            let rows = 0, spend = 0, sales = 0, sold = 0;
            faasCountRows().forEach(function (r) {
                if (r._unattributed || statusKey(r['Status']) !== 'active') return;
                if (creator && r['creator'] !== creator) return;
                const rt = Array.isArray(r.tags) ? r.tags : [];
                rt.forEach(function (n) { perTag[n] = (perTag[n] || 0) + 1; });
                if (sel.size ? !rowMatchesTagFilter(r, sel) : rt.length === 0) return;
                rows++;
                spend += Number(r._lt_spend) || 0;
                sales += Number(r._lt_sales) || 0;
                sold  += Number(r._lt_sold)  || 0;
            });
            let reqR = 0, reqTotal = 0;
            tags.forEach(function (t) {
                if (sel.size && !sel.has(t.name)) return;
                const req = faasTagReq(t, creator);
                reqTotal += req;
                reqR += Math.max(0, req - (perTag[t.name] || 0));
            });
            const money = v => '$' + Math.round(v).toLocaleString('en-US');
            const acos  = sales > 0 ? Math.round(spend / sales * 100) + '%' : (spend > 0 ? '100%' : '—');
            const items = [
                ['Tags',             tags.length,                               '#6366f1'],
                ['Selected',         sel.size,                                  '#8b5cf6'],
                ['Active campaigns', rows,                                      '#2563eb'],
                ['LT Spend',         money(spend),                              '#ef4444'],
                ['LT Sales',         money(sales),                              '#16a34a'],
                ['LT Acos',          acos,                                      '#f59e0b'],
                ['LT Sold',          sold.toLocaleString('en-US'),              '#0ea5e9'],
                ['Req',              reqTotal,                                  '#14b8a6'],
                ['M Ads',            reqR,                                      reqR > 0 ? '#f97316' : '#22c55e'],
            ];
            if (host) {
                host.innerHTML = items.map(function (it) {
                    return '<div class="faas-tbadge" style="--c:' + it[2] + '">'
                         + '<span class="faas-tbadge-label">' + it[0] + '</span>'
                         + '<span class="faas-tbadge-val">' + it[1] + '</span></div>';
                }).join('');
            }
            return items;
        }
        document.getElementById('faasTagModalClose')?.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const btn = document.getElementById('faasTagFilterBtn');
            try { bootstrap.Dropdown.getOrCreateInstance(btn).hide(); } catch (err) { btn?.click(); }
        });
        function applyTagFilterSearch() {
            faasApplyTagSearch(document.getElementById('faasTagFilterSearch'), document.getElementById('faasTagFilterList'));
        }
        function faasApplyTagSearch(input, list) {
            const q = (input?.value || '').trim().toLowerCase();
            if (!list) return;
            let shown = 0;
            [...list.children].forEach(function (li) {
                if (li.classList.contains('faas-tag-filter-empty')) return;
                const hit = !q || (li.dataset.name || li.textContent || '').toLowerCase().includes(q);
                li.classList.toggle('d-none', !hit);
                if (hit) shown++;
            });
            let empty = list.querySelector('.faas-tag-filter-empty');
            if (!shown && q) {
                if (!empty) {
                    const isTbody = list.tagName === 'TBODY';
                    empty = document.createElement(isTbody ? 'tr' : 'li');
                    empty.className = 'faas-tag-filter-empty px-2 py-1 text-muted small';
                    if (isTbody) {
                        const td = document.createElement('td');
                        td.colSpan = 12;
                        td.style.textAlign = 'left';
                        td.textContent = 'No matching tags';
                        empty.appendChild(td);
                    } else {
                        empty.textContent = 'No matching tags';
                    }
                    list.appendChild(empty);
                }
            } else if (empty) {
                empty.remove();
            }
        }
        function updateTagFilterLabel() {
            const lbl = document.getElementById('faasTagFilterLabel');
            const n = tagFilterSelected.size;
            const names = [...tagFilterSelected];
            if (lbl) {
                if (n === 0) lbl.textContent = 'Tags: all';
                else if (n <= 2) lbl.textContent = 'Tags: ' + names.join(', ');
                else lbl.textContent = 'Tags: ' + n + ' sel';
            }
            document.querySelectorAll('.faas-tag-col-filter').forEach(function (btn) {
                btn.classList.toggle('is-on', n > 0);
            });
        }
        document.getElementById('faasTagFilterAll')?.addEventListener('click', function () {
            tagFilterSelected = new Set((SHEET_TAGS || []).map(function (t) { return t.name; }));
            tagFilterMatch = 'all';
            buildTagFilter();
            applyAllFilters();
        });
        document.getElementById('faasTagFilterClear')?.addEventListener('click', function () {
            tagFilterSelected = new Set();
            tagFilterMatch = 'all';
            const search = document.getElementById('faasTagFilterSearch');
            if (search) search.value = '';
            buildTagFilter();
            applyAllFilters();
        });
        const tagFilterSearch = document.getElementById('faasTagFilterSearch');
        tagFilterSearch?.addEventListener('input', applyTagFilterSearch);
        tagFilterSearch?.addEventListener('click', function (e) { e.stopPropagation(); });
        tagFilterSearch?.addEventListener('keydown', function (e) {
            e.stopPropagation();
            if (e.key === 'Escape' && tagFilterSearch.value) {
                e.preventDefault();
                tagFilterSearch.value = '';
                applyTagFilterSearch();
            }
        });
        // Centre the Tags filter at the top of the screen. Measured against the
        // real viewport (not the dropdown's parent) so it can't drift sideways
        // when an ancestor creates its own containing block.
        function faasCenterTagMenu(el) {
            const menu = (el && el.nodeType === 1) ? el : document.getElementById('faasTagFilterMenu');
            if (!menu) return;
            const vw = document.documentElement.clientWidth;
            // Width = just the data (table content), capped to the screen.
            menu.style.setProperty('width', 'max-content', 'important');
            menu.style.setProperty('left', '0px', 'important');
            menu.style.setProperty('top', '0px', 'important');
            const r = menu.getBoundingClientRect();     // r.left / r.top = containing-block origin
            menu.style.setProperty('left', Math.round((vw - r.width) / 2 - r.left) + 'px', 'important');
            // Flush with the very top edge of the screen.
            menu.style.setProperty('top', Math.round(0 - r.top) + 'px', 'important');
        }
        document.getElementById('faasTagFilterBtn')?.closest('.dropdown')?.addEventListener('shown.bs.dropdown', function () {
            faasCenterTagMenu();
            requestAnimationFrame(faasCenterTagMenu);
            const search = document.getElementById('faasTagFilterSearch');
            if (search) search.focus();
            refreshSheetTagsFromServer();
        });

        // Rahul / Mariya Tags filters: same behaviour as the main Tags modal.
        document.querySelectorAll('.faas-ctag-menu').forEach(function (menu) {
            const dd = menu.closest('.dropdown');
            const btn = dd.querySelector('.faas-ctag-btn');
            const creator = menu.dataset.creator;
            const search = menu.querySelector('.faas-ctag-search');
            const list = menu.querySelector('.faas-ctag-list');
            menu.querySelector('.faas-ctag-all')?.addEventListener('click', function () {
                creatorTagSel[creator] = new Set((SHEET_TAGS || []).map(function (t) { return t.name; }));
                buildCreatorTagFilters();
                applyAllFilters();
            });
            menu.querySelector('.faas-ctag-clear')?.addEventListener('click', function () {
                creatorTagSel[creator] = new Set();
                if (search) search.value = '';
                buildCreatorTagFilters();
                applyAllFilters();
            });
            menu.querySelector('.faas-ctag-close')?.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                try { bootstrap.Dropdown.getOrCreateInstance(btn).hide(); } catch (err) { btn?.click(); }
            });
            search?.addEventListener('input', function () { faasApplyTagSearch(search, list); });
            search?.addEventListener('click', function (e) { e.stopPropagation(); });
            search?.addEventListener('keydown', function (e) {
                e.stopPropagation();
                if (e.key === 'Escape' && search.value) {
                    e.preventDefault();
                    search.value = '';
                    faasApplyTagSearch(search, list);
                }
            });
            dd.addEventListener('shown.bs.dropdown', function () {
                faasCenterTagMenu(menu);
                requestAnimationFrame(function () { faasCenterTagMenu(menu); });
                search?.focus();
                refreshSheetTagsFromServer();
            });
        });

        document.getElementById('faasTypeFilterClear')?.addEventListener('click', function () {
            typeFilterSelected = new Set();
            buildTypeFilter();
            applyAllFilters();
        });

        document.getElementById('faasAddTypeSave')?.addEventListener('click', saveNewAdType);
        document.getElementById('faasAddB2bSave')?.addEventListener('click', saveNewB2bOption);
        document.getElementById('faasNewB2bName')?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveNewB2bOption();
            }
        });
        document.getElementById('faasNewTypeName')?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveNewAdType();
            }
        });
        document.getElementById('faasAddTypeModal')?.addEventListener('show.bs.modal', function (e) {
            // Toolbar button opens a blank create. The cell's "+ Add type…"
            // sets faasAddTypeOnSaved before calling show(), with no relatedTarget.
            if (e.relatedTarget) faasAddTypeOnSaved = null;
            const err = document.getElementById('faasAddTypeError');
            if (e.relatedTarget) {
                const input = document.getElementById('faasNewTypeName');
                if (input) input.value = '';
            }
            if (err) err.textContent = '';
        });

        // ── Toolbar dropdowns: always open right below their button ──
        // The toolbar strip scrolls / clips and Popper's position drifted away
        // from the button. Pin the menu to the button's bottom edge ourselves
        // (re-checked against the real on-screen rect, so a transformed
        // ancestor can't shift it) and keep it there on scroll / resize.
        (function () {
            let openDd = null;
            let placeRaf = 0;
            // Static display stops Popper from rewriting top on scroll (that
            // rewrite used the document offset, so the menu slid downward).
            document.querySelectorAll('.faas-sbgt-dropdown [data-bs-toggle="dropdown"]').forEach(function (btn) {
                btn.setAttribute('data-bs-display', 'static');
            });
            function fixedOrigin() {
                const probe = document.createElement('div');
                probe.style.cssText = 'position:fixed;top:0;left:0;width:0;height:0;visibility:hidden;pointer-events:none;';
                document.body.appendChild(probe);
                const r = probe.getBoundingClientRect();
                probe.remove();
                return { top: r.top, left: r.left };
            }
            function place() {
                if (!openDd) return;
                const btn  = openDd.querySelector('[data-bs-toggle="dropdown"]');
                const menu = openDd.querySelector('.dropdown-menu.show');
                if (!btn || !menu) return;
                // The Tags modal positions itself (flush top, centred) — see faasCenterTagMenu().
                if (menu.classList.contains('faas-tagm')) return;
                const b   = btn.getBoundingClientRect();
                // The button scrolled off. Close the menu instead of leaving
                // it floating over the rows.
                if (b.bottom < 0 || b.top > window.innerHeight) {
                    window.bootstrap?.Dropdown?.getInstance(btn)?.hide();
                    return;
                }
                const gap = 2;
                const origin = fixedOrigin();
                const wantTop = b.bottom + gap - origin.top;
                const room = window.innerHeight - (b.bottom + gap) - 8;
                if (menu.classList.contains('faas-tagm')) {
                    menu.style.setProperty('max-height', 'none', 'important');
                    menu.style.setProperty('overflow', 'visible', 'important');
                } else {
                    menu.style.setProperty('max-height', Math.max(120, Math.min(360, room)) + 'px', 'important');
                }
                const mw = menu.offsetWidth;
                let wantLeft = (menu.classList.contains('dropdown-menu-end') ? b.right - mw : b.left) - origin.left;
                const maxLeft = window.innerWidth - mw - 4 - origin.left;
                wantLeft = Math.max(4 - origin.left, Math.min(wantLeft, maxLeft));
                menu.style.setProperty('top', wantTop + 'px', 'important');
                menu.style.setProperty('left', wantLeft + 'px', 'important');
            }
            function schedulePlace() {
                if (placeRaf) return;
                placeRaf = requestAnimationFrame(function () {
                    placeRaf = 0;
                    place();
                });
            }
            document.addEventListener('shown.bs.dropdown', function (e) {
                const dd = e.target && e.target.closest ? e.target.closest('.faas-sbgt-dropdown') : null;
                if (!dd) return;
                openDd = dd;
                place();
                requestAnimationFrame(place);
            });
            document.addEventListener('hidden.bs.dropdown', function (e) {
                if (openDd && e.target && openDd.contains(e.target)) openDd = null;
            });
            window.addEventListener('scroll', schedulePlace, true);
            window.addEventListener('resize', schedulePlace);
        })();

        // ── Status filter ────────────────────────────────────────────
        // Options come from whatever distinct Status values were in
        // the last loadTable() response, so the dropdown stays in
        // sync with what's actually in the dataset.
        function buildStatusFilter(rows) {
            const counts = {};
            faasCountRows(rows).forEach(function (r) {
                if (r._unattributed) return;
                const k = statusKey(r['Status']);
                if (k) counts[k] = (counts[k] || 0) + 1;
            });
            const opts = (statusValues || []).map(v => ({
                value: statusKey(v),    // key matches what applyAllFilters compares
                label: v,
                color: statusDotColor(v),
                count: counts[statusKey(v)] || 0,
            }));
            buildCheckboxFilter('faasStatusFilterMenu', opts, statusFilterSelected, function () {
                updateStatusFilterLabel();
                applyAllFilters();
            });
            updateStatusFilterLabel();
        }
        function updateStatusFilterLabel() {
            const lbl = document.getElementById('faasStatusFilterLabel');
            if (!lbl) return;
            const n = statusFilterSelected.size;
            const allTicked = n > 0 && (statusValues || []).every(v => statusFilterSelected.has(statusKey(v)));
            if (n === 0 || allTicked) lbl.textContent = 'Stat: all';
            else if (n <= 2) lbl.textContent = 'Stat: ' + [...statusFilterSelected].join(', ');
            else             lbl.textContent = `Stat: ${n} sel`;
        }
        document.getElementById('faasStatusFilterAll')?.addEventListener('click', function () {
            statusFilterSelected = new Set((statusValues || []).map(statusKey));
            buildStatusFilter();
            applyAllFilters();
        });
        document.getElementById('faasStatusFilterClear')?.addEventListener('click', function () {
            statusFilterSelected = new Set();
            buildStatusFilter();
            applyAllFilters();
        });

        // Load once at page boot so the filter is usable before the
        // user opens the Rule modal.
        function fetchSbgtRule() {
            return fetch(SBGT_RULE_GET_URL, { credentials: 'same-origin' })
                .then(r => r.json())
                .then(rule => {
                    const bands = normalizeSbgtBandsForUi(
                        (rule && Array.isArray(rule.bands)) ? rule.bands : []
                    );
                    currentSbgtRule = { bands };
                    buildSbgtFilter();
                    return currentSbgtRule;
                })
                .catch(() => { currentSbgtRule = { bands: [] }; });
        }


        // Build one editable <tr> per band. Re-rendered whenever a band
        // is added / removed; individual field edits update
        // currentSbgtRule.bands in-place to avoid losing focus.
        function renderSbgtBands(bands) {
            const tbody = document.getElementById('sbgt-bands-body');
            if (!tbody) return;
            tbody.innerHTML = '';
            bands.forEach((band, i) => {
                // Keep stored colour in sync with the Acos column schema.
                const schema = acosSchemaStyleForBand(band.acos_from, band.acos_to);
                band.color = schema.bg;
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="text-muted small">${i + 1}</td>
                    <td>
                        <input type="text"
                               class="form-control form-control-sm text-center fw-semibold"
                               value="${(band.label ?? '').toString().replace(/"/g, '&quot;')}"
                               data-idx="${i}" data-field="label"
                               placeholder="e.g. Good"
                               style="background:${schema.bg};color:${schema.fg};border:none;min-width:6.5rem;">
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            ${sbgtOpSelect(i, 'acos_from_op', band.acos_from_op, '>=')}
                            <input type="number" step="0.1" min="0"
                                   class="form-control form-control-sm"
                                   value="${band.acos_from ?? ''}"
                                   data-idx="${i}" data-field="acos_from"
                                   placeholder="0">
                        </div>
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            ${sbgtOpSelect(i, 'acos_to_op', band.acos_to_op, '<=')}
                            <input type="number" step="0.1" min="0"
                                   class="form-control form-control-sm"
                                   value="${band.acos_to ?? ''}"
                                   data-idx="${i}" data-field="acos_to"
                                   placeholder="9999">
                        </div>
                    </td>
                    <td>
                        <div class="d-flex gap-1">
                            ${sbgtOpSelect(i, 'spend_op', band.spend_op, '>=')}
                            <input type="number" step="0.01" min="0"
                                   class="form-control form-control-sm"
                                   value="${band.spend_from ?? ''}"
                                   data-idx="${i}" data-field="spend_from"
                                   placeholder="0">
                        </div>
                    </td>
                    <td><input type="number" step="1" min="0"
                               class="form-control form-control-sm"
                               value="${band.sbgt ?? ''}"
                               data-idx="${i}" data-field="sbgt"></td>
                    <td class="text-center text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-move-idx="${i}" data-move="-1" title="Move band up"
                                ${i === 0 ? 'disabled' : ''}>
                            <i class="fas fa-arrow-up"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-move-idx="${i}" data-move="1" title="Move band down"
                                ${i === bands.length - 1 ? 'disabled' : ''}>
                            <i class="fas fa-arrow-down"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger"
                                data-remove-idx="${i}" title="Remove band">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>`;
                tbody.appendChild(tr);
            });

            // Wire field inputs → write back into currentSbgtRule.bands.
            const floatFields = new Set(['acos_from', 'acos_to', 'spend_from']);
            const opFields = new Set(['acos_from_op', 'acos_to_op', 'spend_op']);
            tbody.querySelectorAll('[data-idx]').forEach(inp => {
                const write = function () {
                    const idx = +this.dataset.idx;
                    const fld = this.dataset.field;
                    if (!currentSbgtRule.bands[idx]) return;
                    if (opFields.has(fld)) {
                        currentSbgtRule.bands[idx][fld] = sbgtOp(this.value, this.value);
                        return;
                    }
                    currentSbgtRule.bands[idx][fld] = (fld === 'sbgt')
                        ? (this.value === '' ? '' : parseInt(this.value, 10))
                        : (floatFields.has(fld)
                            ? (this.value === '' ? '' : parseFloat(this.value))
                            : this.value);
                    // Re-colour the ACOS% label when the ACOS range changes.
                    if (fld === 'acos_from' || fld === 'acos_to') {
                        const band = currentSbgtRule.bands[idx];
                        const schema = acosSchemaStyleForBand(band.acos_from, band.acos_to);
                        band.color = schema.bg;
                        const labelInp = this.closest('tr')?.querySelector('input[data-field="label"]');
                        if (labelInp) {
                            labelInp.style.background = schema.bg;
                            labelInp.style.color = schema.fg;
                        }
                    }
                };
                inp.addEventListener('input', write);
                inp.addEventListener('change', write);
            });

            tbody.querySelectorAll('[data-move-idx]').forEach(btn => {
                btn.addEventListener('click', function () {
                    const idx = +this.dataset.moveIdx;
                    const dir = +this.dataset.move;
                    const next = idx + dir;
                    const list = currentSbgtRule.bands;
                    if (next < 0 || next >= list.length) return;
                    const [row] = list.splice(idx, 1);
                    list.splice(next, 0, row);
                    renderSbgtBands(list);
                });
            });

            // Wire the per-row remove buttons.
            tbody.querySelectorAll('[data-remove-idx]').forEach(btn => {
                btn.addEventListener('click', function () {
                    const idx = +this.dataset.removeIdx;
                    currentSbgtRule.bands.splice(idx, 1);
                    renderSbgtBands(currentSbgtRule.bands);
                });
            });
        }

        // Load the persisted rule each time the modal opens, so two
        // tabs editing the rule don't overwrite each other on save.
        document.getElementById('sbgtRuleModal')?.addEventListener('show.bs.modal', function () {
            const errEl = document.getElementById('sbgt-rule-err');
            errEl?.classList.add('d-none');
            fetch(SBGT_RULE_GET_URL, { credentials: 'same-origin' })
                .then(r => r.json())
                .then(rule => {
                    const bands = normalizeSbgtBandsForUi(
                        (rule && Array.isArray(rule.bands)) ? rule.bands : []
                    );
                    currentSbgtRule = { bands };
                    renderSbgtBands(currentSbgtRule.bands);
                });
        });

        // "Add band" — appends a sane new row and re-renders.
        document.getElementById('sbgt-add-band-btn')?.addEventListener('click', function () {
            const bands = currentSbgtRule.bands || [];
            const lastTo = bands.length
                ? Number(bands[bands.length - 1].acos_to ?? 0)
                : 0;
            currentSbgtRule.bands.push({
                acos_from:    lastTo,
                acos_from_op: '>=',
                acos_to:      9999,
                acos_to_op:   '<=',
                spend_from:   0,
                spend_op:     '>=',
                spend_to:     9999,
                sbgt:         1,
                label:        DEFAULT_BAND_LABELS[bands.length] || 'Band',
                color:        acosSchemaStyleForBand(lastTo, 9999).bg,
            });
            renderSbgtBands(currentSbgtRule.bands);
        });

        // Persist + re-fetch table so the Sbgt column reflects new bands.
        document.getElementById('sbgt-rule-save-btn')?.addEventListener('click', function () {
            const errEl = document.getElementById('sbgt-rule-err');
            errEl?.classList.add('d-none');

            const cleaned = (currentSbgtRule.bands || []).map(b => {
                const acosFrom = (b.acos_from === '' || b.acos_from === null || b.acos_from === undefined)
                    ? NaN : parseFloat(b.acos_from);
                const acosTo = (b.acos_to === '' || b.acos_to === null || b.acos_to === undefined)
                    ? NaN : parseFloat(b.acos_to);
                return {
                    acos_from: acosFrom,
                    acos_from_op: sbgtOp(b.acos_from_op, '>='),
                    acos_to: acosTo,
                    acos_to_op: sbgtOp(b.acos_to_op, '<='),
                    spend_from: (b.spend_from === '' || b.spend_from === null || b.spend_from === undefined)
                        ? NaN : parseFloat(b.spend_from),
                    spend_op: sbgtOp(b.spend_op, '>='),
                    spend_to: 9999,
                    sbgt:     (b.sbgt === '' || b.sbgt === null || b.sbgt === undefined)
                        ? NaN : parseInt(b.sbgt, 10),
                    label:    (b.label || '').toString(),
                    color:    acosSchemaStyleForBand(acosFrom, acosTo).bg,
                };
            });
            if (!cleaned.length) {
                errEl.textContent = 'Add at least one band before saving.';
                errEl.classList.remove('d-none');
                return;
            }
            for (const b of cleaned) {
                if (!isFinite(b.acos_from) || !isFinite(b.acos_to)
                    || !isFinite(b.spend_from)
                    || !isFinite(b.sbgt)) {
                    errEl.textContent = 'Every band needs numeric Lifetime ACOS From/To, Spend, and Sbgt.';
                    errEl.classList.remove('d-none');
                    return;
                }
                const lower = b.acos_from_op === '>' || b.acos_from_op === '>=';
                const upper = b.acos_to_op === '<' || b.acos_to_op === '<=';
                if (lower && upper && b.acos_from > b.acos_to) {
                    errEl.textContent = 'Each band needs Lifetime ACOS From ≤ Lifetime ACOS To when From is > or >= and To is < or <=.';
                    errEl.classList.remove('d-none');
                    return;
                }
            }

            const btn = this;
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving…';

            fetch(SBGT_RULE_SAVE_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept':       'application/json',
                },
                body: JSON.stringify({ bands: cleaned }),
            })
                .then(r => r.json().then(j => ({ ok: r.ok, body: j })))
                .then(({ ok, body }) => {
                    if (!ok || body.success === false) {
                        errEl.textContent = body.error || 'Failed to save rule.';
                        errEl.classList.remove('d-none');
                        return;
                    }
                    currentSbgtRule = body.rule || currentSbgtRule;
                    bootstrap.Modal.getInstance(document.getElementById('sbgtRuleModal')).hide();
                    // Re-build the toolbar Sbgt filter so its options
                    // mirror whatever was just saved.
                    buildSbgtFilter();
                    // Reload table so the Sbgt column re-projects with
                    // the new bands.
                    loadTable();
                })
                .catch(err => {
                    errEl.textContent = 'Network error: ' + err.message;
                    errEl.classList.remove('d-none');
                })
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = original;
                });
        });

        // ── Push SBGT to Meta ─────────────────────────────────────────
        // Collects every visible row that has a campaign id AND a non-
        // empty Sbgt value, then POSTs in chunks. The backend calls Meta
        // once per campaign to update `daily_budget`.
        const SBGT_PUSH_URL = '/facebook-all-ads-sheet/push-sbgt';
        const SBGT_PUSH_CHUNK_SIZE = 20;

        function collectSbgtRowsToPush() {
            if (!tabulator) return [];
            const rows = tabulator.getData('active') || [];
            const out = [];
            rows.forEach(r => {
                const cid  = (r['CAMPAIGN ID'] ?? '').toString().trim();
                const sbgt = toNumber(r['Sbgt']);
                // Meta campaign IDs are large numeric strings — guard
                // against placeholders ("—", "N/A") that snuck in.
                if (!cid || !/^\d{6,}$/.test(cid)) return;
                const sbgtBlank = r['Sbgt'] === null || r['Sbgt'] === undefined
                    || String(r['Sbgt']).trim() === '';
                if (r._pause || (!sbgtBlank && sbgt === 0)) {
                    out.push({ campaign_id: cid, sbgt: 0, pause: true });
                } else if (sbgt > 0) {
                    out.push({ campaign_id: cid, sbgt: sbgt });
                }
            });
            return out;
        }

        function sbgtPushErrorMessage(body, status) {
            if (!body || typeof body !== 'object') {
                return status ? ('HTTP ' + status) : 'unknown error';
            }
            return body.error || body.message || 'unknown error';
        }

        async function pushSbgtInChunks(allRows, btn) {
            const chunks = [];
            for (let i = 0; i < allRows.length; i += SBGT_PUSH_CHUNK_SIZE) {
                chunks.push(allRows.slice(i, i + SBGT_PUSH_CHUNK_SIZE));
            }

            const aggregated = { pushed: 0, paused: 0, activated: 0, failed: 0, skipped: 0, results: [] };
            let done = 0;

            for (const chunk of chunks) {
                done += chunk.length;
                if (btn) {
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Pushing '
                        + done + '/' + allRows.length + '…';
                }

                const resp = await fetch(SBGT_PUSH_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept':       'application/json',
                    },
                    body: JSON.stringify({ campaigns: chunk }),
                });

                let body = {};
                try {
                    body = await resp.json();
                } catch (_) {
                    throw new Error('Server returned a non-JSON response (HTTP '
                        + resp.status + '). The request may have timed out — try fewer rows.');
                }

                if (!resp.ok || body.success === false) {
                    throw new Error(sbgtPushErrorMessage(body, resp.status));
                }

                aggregated.pushed  += body.pushed  ?? 0;
                aggregated.paused  += body.paused  ?? 0;
                aggregated.activated += body.activated ?? 0;
                aggregated.failed  += body.failed  ?? 0;
                aggregated.skipped += body.skipped ?? 0;
                aggregated.results.push(...(body.results || []));
            }

            return aggregated;
        }

        function renderSbgtResult(payload) {
            const summary = document.getElementById('sbgt-result-summary');
            const body    = document.getElementById('sbgt-result-body');
            if (summary) {
                summary.innerHTML =
                    `<span class="badge bg-success">Pushed: ${payload.pushed ?? 0}</span>` +
                    `<span class="badge bg-primary">Turned on: ${payload.activated ?? 0}</span>` +
                    `<span class="badge bg-danger">Paused: ${payload.paused ?? 0}</span>` +
                    `<span class="badge bg-danger">Failed: ${payload.failed ?? 0}</span>` +
                    `<span class="badge bg-secondary">Skipped: ${payload.skipped ?? 0}</span>`;
            }
            if (body) {
                body.innerHTML = '';
                (payload.results || []).forEach((r, i) => {
                    const tr = document.createElement('tr');
                    const cls = r.status === 'pushed'
                        ? 'badge bg-success'
                        : (r.status === 'paused'
                            ? 'badge bg-danger'
                            : (r.status === 'failed' ? 'badge bg-danger' : 'badge bg-secondary'));
                    const sbgtCell = r.status === 'paused'
                        ? 'Pause'
                        : (r.sbgt != null ? '$' + r.sbgt : '—');
                    tr.innerHTML = `
                        <td class="text-muted small">${i + 1}</td>
                        <td><code>${r.campaign_id || ''}</code></td>
                        <td>${sbgtCell}</td>
                        <td><span class="${cls}">${r.status}</span>${r.activated ? ' <span class="badge bg-primary">turned on</span>' : ''}</td>
                        <td class="small">${(r.reason || '').toString().replace(/</g, '&lt;')}</td>`;
                    body.appendChild(tr);
                });
            }
            const modalEl = document.getElementById('sbgtResultModal');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        // Campaigns already sent for auto-pause during this page view.
        const faasAutoPausedIds = new Set();

        function autoPauseZeroSbgt(rows) {
            const targets = [];
            (rows || []).forEach(r => {
                const cid = (r['CAMPAIGN ID'] ?? '').toString().trim();
                const raw = r['Sbgt'];
                const blank = raw === null || raw === undefined || String(raw).trim() === '';
                if (!cid || !/^\d{6,}$/.test(cid) || faasAutoPausedIds.has(cid)) return;
                if (/paus|archiv|delet/i.test(String(r.Status || ''))) return;
                if (!(r._pause || (!blank && toNumber(raw) === 0))) return;
                faasAutoPausedIds.add(cid);
                targets.push({ campaign_id: cid, sbgt: 0, pause: true, auto: true });
            });
            if (!targets.length) return;

            pushSbgtInChunks(targets, null)
                .then(payload => {
                    const pausedIds = (payload.results || [])
                        .filter(r => r.status === 'paused')
                        .map(r => r.campaign_id);
                    if (tabulator && pausedIds.length) {
                        const set = new Set(pausedIds);
                        tabulator.getRows().forEach(row => {
                            const id = (row.getData()['CAMPAIGN ID'] ?? '').toString();
                            if (set.has(id)) { row.update({ Status: 'Paused' }); row.reformat(); }
                        });
                    }
                    if ((payload.paused || 0) > 0 || (payload.failed || 0) > 0) {
                        renderSbgtResult(payload);
                    }
                })
                .catch(err => {
                    targets.forEach(t => faasAutoPausedIds.delete(t.campaign_id));
                    alert('Auto-pause for Sbgt 0 failed: ' + err.message);
                });
        }

        // ── Auto Push (budget match) ─────────────────────────────────────
        // Same idea as Auto Push on the Amazon / eBay ads pages: while the switch is ON,
        // an ACTIVE campaign whose Meta daily budget differs from its Sbgt is forced to
        // Sbgt (budget only — never switches a campaign on). While OFF the Meta Bgt cell
        // just shows a red triangle. The switch is stored on the server, and the
        // scheduler (facebook:push-sbgt-budgets --respect-switch) does the same every
        // 30 minutes even when nobody has the page open.
        const BUDGET_PUSH_SWITCH_URL = '/facebook-all-ads-sheet/budget-push-switch';
        let faasAutoPushOn = false;
        let faasAutoPushBusy = false;
        const faasAutoPushedKeys = new Set();

        function paintAutoPushBtn() {
            const btn = document.getElementById('faasAutoPushBtn');
            if (!btn) return;
            btn.textContent = 'Auto Push: ' + (faasAutoPushOn ? 'ON' : 'OFF');
            btn.setAttribute('aria-pressed', faasAutoPushOn ? 'true' : 'false');
            btn.classList.toggle('btn-success', faasAutoPushOn);
            btn.classList.toggle('btn-outline-secondary', !faasAutoPushOn);
        }

        function autoPushBudgets(rows) {
            if (!faasAutoPushOn || faasAutoPushBusy) return;
            const targets = [];
            (rows || []).forEach(r => {
                const cid  = (r['CAMPAIGN ID'] ?? '').toString().trim();
                const sbgt = toNumber(r['Sbgt']);
                if (!r._bgt_diff || r._pause || !(sbgt > 0)) return;
                if (!cid || !/^\d{6,}$/.test(cid)) return;
                if (String(r.Status || '').toLowerCase() !== 'active') return;
                const key = cid + ':' + sbgt;
                if (faasAutoPushedKeys.has(key)) return;   // one attempt per value until reload / re-toggle
                faasAutoPushedKeys.add(key);
                targets.push({ campaign_id: cid, sbgt: sbgt, auto: true, budget_only: true });
            });
            if (!targets.length) return;

            faasAutoPushBusy = true;
            pushSbgtInChunks(targets, null)
                .then(payload => {
                    const done = new Map();
                    (payload.results || []).forEach(r => { if (r.status === 'pushed') done.set(r.campaign_id, r.sbgt); });
                    if (tabulator && done.size) {
                        tabulator.getRows().forEach(row => {
                            const id = (row.getData()['CAMPAIGN ID'] ?? '').toString();
                            if (done.has(id)) {
                                row.update({ 'Meta Bgt': '$' + Number(done.get(id)).toFixed(2), _bgt_diff: false });
                                row.reformat();
                            }
                        });
                    }
                    if ((payload.failed || 0) > 0) renderSbgtResult(payload);
                })
                .catch(err => {
                    targets.forEach(t => faasAutoPushedKeys.delete(t.campaign_id + ':' + t.sbgt));
                    alert('Auto Push (budget) failed: ' + err.message);
                })
                .finally(() => { faasAutoPushBusy = false; });
        }

        document.getElementById('faasAutoPushBtn')?.addEventListener('click', function () {
            const next = !faasAutoPushOn;
            if (next && !confirm('Turn Auto Push ON?\n\nEvery ACTIVE campaign whose Meta daily budget differs from its Sbgt '
                + 'will be changed on Meta to match Sbgt, now, on every page load and every 30 minutes.')) {
                return;
            }
            const btn = this;
            btn.disabled = true;
            fetch(BUDGET_PUSH_SWITCH_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept':       'application/json',
                },
                body: JSON.stringify({ enabled: next }),
            })
                .then(r => r.json().then(j => ({ ok: r.ok, body: j })))
                .then(({ ok, body }) => {
                    if (!ok || body.success === false) throw new Error(body.error || body.message || 'save failed');
                    faasAutoPushOn = !!body.enabled;
                    paintAutoPushBtn();
                    if (faasAutoPushOn) {
                        faasAutoPushedKeys.clear();
                        autoPushBudgets(tabulator ? tabulator.getData() : []);
                    }
                })
                .catch(err => alert('Could not change Auto Push: ' + err.message))
                .finally(() => { btn.disabled = false; });
        });

        document.getElementById('faasPushSbgtBtn')?.addEventListener('click', function () {
            const rows = collectSbgtRowsToPush();
            const pauseN = rows.filter(r => r.pause).length;
            const budgetN = rows.length - pauseN;
            if (rows.length === 0) {
                alert('No campaigns with a Campaign ID and an Sbgt (or a pause band) are currently visible.\n\n'
                    + 'Tip: upload Spend + Sales sheets, then come back and try again.');
                return;
            }
            const parts = [];
            if (budgetN) parts.push(`set the daily budget on ${budgetN} campaign(s)`);
            if (pauseN) parts.push(`pause ${pauseN} campaign(s) that hit Sbgt 0`);
            if (!confirm(`Push to Meta: ${parts.join(' and ')}?\n\n`
                + 'This updates live ads on Meta.')) {
                return;
            }

            const btn = this;
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Pushing…';

            pushSbgtInChunks(rows, btn)
                .then(payload => renderSbgtResult(payload))
                .catch(err => alert('Push SBGT failed: ' + err.message))
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = original;
                });
        });

        // ── Bulk CH update ───────────────────────────────────────────
        // Sets the CH column on every currently-visible (filtered) row.
        // Collects the distinct campaign ids on screen and POSTs them
        // with the chosen channel; the backend propagates per campaign.
        const BULK_CH_URL = '/facebook-all-ads-sheet/bulk-ch';

        // Distinct, valid campaign ids out of a list of row-data objects.
        function campaignIdsFromRows(rows) {
            const seen = new Set();
            (rows || []).forEach(r => {
                const cid = (r['CAMPAIGN ID'] ?? '').toString().trim();
                if (cid && /^\d{6,}$/.test(cid)) seen.add(cid);
            });
            return [...seen];
        }

        // Bulk CH targets the checked rows when any are selected, and
        // falls back to every visible (filtered) row otherwise.
        function collectBulkChTarget() {
            if (!tabulator) return { cids: [], scope: 'visible' };
            const selected = tabulator.getSelectedData() || [];
            if (selected.length > 0) {
                return { cids: campaignIdsFromRows(selected), scope: 'selected' };
            }
            return { cids: campaignIdsFromRows(tabulator.getData('active')), scope: 'visible' };
        }

        // Refresh the "N row(s) will be updated" hint + scope wording
        // whenever the modal opens, so it reflects the current selection
        // / filters.
        document.getElementById('bulkChModal')?.addEventListener('show.bs.modal', function () {
            const countEl = document.getElementById('bulkChCount');
            const scopeEl = document.getElementById('bulkChScope');
            const errEl   = document.getElementById('bulkChError');
            if (errEl) errEl.classList.add('d-none');
            const target = collectBulkChTarget();
            if (countEl) countEl.textContent = target.cids.length.toString();
            if (scopeEl) scopeEl.textContent = target.scope === 'selected'
                ? 'selected (checked) rows'
                : 'all visible rows';
        });

        document.getElementById('bulkChApplyBtn')?.addEventListener('click', function () {
            const errEl = document.getElementById('bulkChError');
            const ch    = document.getElementById('bulkChValue').value;
            const target = collectBulkChTarget();
            const cids   = target.cids;

            errEl.classList.add('d-none');
            if (cids.length === 0) {
                errEl.textContent = target.scope === 'selected'
                    ? 'None of the checked rows have a valid Campaign ID.'
                    : 'No campaigns with a valid Campaign ID are currently visible.';
                errEl.classList.remove('d-none');
                return;
            }

            const label = ch === '' ? 'clear CH on' : `set CH = "${ch}" for`;
            const scopeWord = target.scope === 'selected' ? 'selected' : 'visible';
            if (!confirm(`This will ${label} ${cids.length} ${scopeWord} campaign(s). Continue?`)) {
                return;
            }

            const btn = this;
            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Applying…';

            fetch(BULK_CH_URL, {
                method:      'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept':       'application/json',
                },
                body: JSON.stringify({ ch: ch, campaign_ids: cids }),
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) throw new Error(data.message || `HTTP ${r.status}`);
                return data;
            })
            .then(data => {
                bootstrap.Modal.getInstance(document.getElementById('bulkChModal')).hide();
                loadTable();
            })
            .catch(err => {
                errEl.textContent = 'Failed to update CH: ' + err.message;
                errEl.classList.remove('d-none');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = original;
            });
        });

        // ── Badge trend chart ────────────────────────────────────────
        // Each toolbar badge has data-metric/data-label; clicking opens
        // the chart modal and asks the backend for the daily series.
        // Same look & feel as the chart on /all-marketplace-master.
        const BADGE_HISTORY_URL = '/facebook-all-ads-sheet/badge-history';
        let badgeChartInstance = null;
        let badgeChartReq      = 0;
        let activeBadgeMetric  = null;
        let activeBadgeLabel   = '';

        // Format a number per metric so chart labels and the side panel
        // use the same conventions as the badges (currency for $, % for
        // ratio metrics, plain integers otherwise).
        function fmtBadgeValue(metric, v) {
            if (v === null || v === undefined || isNaN(v)) return '—';
            if (metric === 'spend' || metric === 'sales' || metric === 'sbgt' || metric === 'cps'
                || metric === 'ltspend' || metric === 'ltsales' || metric === 'ltcps') {
                return '$' + Math.round(v).toLocaleString('en-US');
            }
            if (metric === 'bid') return '$' + Number(v).toFixed(2);
            if (metric === 'acos' || metric === 'ctr' || metric === 'cvr'
                || metric === 'ltacos' || metric === 'ltctr' || metric === 'ltcvr') {
                return Number(v).toFixed(1) + '%';
            }
            return Math.round(v).toLocaleString('en-US');
        }

        // Push the click handler — only ever bound once.
        document.querySelectorAll('.badge-chart-link').forEach(el => {
            el.addEventListener('click', function () {
                const metric = this.dataset.metric;
                const label  = this.dataset.label || metric.toUpperCase();
                openBadgeChart(metric, label, 'l30');
            });
        });
        // Yesterday tiles → the same chart, fed with one real value per day.
        document.querySelectorAll('.faas-y-hist').forEach(el => {
            el.addEventListener('click', function () {
                openBadgeChart(this.dataset.hist, this.dataset.histLabel || this.dataset.hist.toUpperCase(), 'daily');
            });
        });

        // 'l30' = rolling-L30 snapshot history (L30 badges); 'daily' = per-day values (Yesterday tiles).
        let activeBadgeSource = 'l30';
        // Range label per the history-chart standard: "Rolling L30", or "Lifetime" for 0.
        function faasRangeLabel(days) { return days > 0 ? `Rolling L${days}` : 'Lifetime'; }

        // Range dropdown re-loads the chart with the new window length.
        document.getElementById('badgeChartRange')?.addEventListener('change', function () {
            if (activeBadgeMetric) loadBadgeChart(activeBadgeMetric, activeBadgeLabel);
        });

        // 'all' = every visible campaign; 'enabled' = only the ACTIVE ones (L30 Enabled card).
        let activeBadgeScope = 'all';

        function openBadgeChart(metric, label, source, scope) {
            activeBadgeMetric = metric;
            activeBadgeLabel  = label;
            activeBadgeSource = source || 'l30';
            activeBadgeScope  = scope === 'enabled' ? 'enabled' : 'all';
            const titleEl = document.getElementById('badgeChartTitle');
            const days    = parseInt(document.getElementById('badgeChartRange').value || '30', 10);
            if (titleEl) titleEl.textContent = `${label} (${faasRangeLabel(days)})`;

            const modalEl = document.getElementById('badgeChartModal');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
            loadBadgeChart(metric, label);
        }

        function clearBadgeChart(message) {
            if (badgeChartInstance) { badgeChartInstance.destroy(); badgeChartInstance = null; }
            const canvas = document.getElementById('badgeChartCanvas');
            const emptyEl = document.getElementById('badgeChartEmpty');
            if (canvas) canvas.style.display = 'none';
            if (emptyEl) {
                emptyEl.textContent = message || 'Loading…';
                emptyEl.classList.remove('d-none');
            }
            ['badgeChartHighest', 'badgeChartMedian', 'badgeChartLowest'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.textContent = '—';
            });
        }

        function loadBadgeChart(metric, label) {
            const days = parseInt(document.getElementById('badgeChartRange').value || '30', 10);
            const titleEl = document.getElementById('badgeChartTitle');
            if (titleEl) titleEl.textContent = `${label} (${faasRangeLabel(days)})`;
            const req = ++badgeChartReq;
            // Drop the previous series before the request returns. A slow
            // response for the first graph must not paint over the second.
            clearBadgeChart('Loading…');

            // Limit chart to currently-visible campaigns so the badges
            // and the chart agree about scope. Empty list → backend
            // falls back to the global aggregate.
            const cids = [];
            if (tabulator) {
                (tabulator.getData('active') || []).forEach(r => {
                    const cid = (r['CAMPAIGN ID'] ?? '').toString().trim();
                    if (cid && /^\d{6,}$/.test(cid)) cids.push(cid);
                });
            }
            const params = new URLSearchParams({ metric, days: String(days) });
            if (activeBadgeSource === 'daily') params.set('source', 'daily');
            if (activeBadgeScope === 'enabled' && activeBadgeSource !== 'daily') params.set('scope', 'enabled');
            if (cids.length) params.set('campaign_ids', cids.join(','));

            // POST: the campaign-id list is too long for a GET query string (HTTP 414).
            fetch(BADGE_HISTORY_URL, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: params,
            })
                .then(r => {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(resp => {
                    if (req !== badgeChartReq) return;
                    const data = (resp && resp.data) || [];
                    renderBadgeChart(metric, data);
                })
                .catch(err => {
                    if (req !== badgeChartReq) return;
                    console.error('badge-history fetch failed:', err);
                    clearBadgeChart('Could not load history (' + (err && err.message ? err.message : 'error') + ') — please retry.');
                });
        }

        function renderBadgeChart(metric, data) {
            const canvas  = document.getElementById('badgeChartCanvas');
            const emptyEl = document.getElementById('badgeChartEmpty');
            if (!canvas) return;

            // Reset side-panel + tear down previous chart before
            // checking for emptiness so we never end up with stale
            // numbers from a different metric.
            if (badgeChartInstance) { badgeChartInstance.destroy(); badgeChartInstance = null; }
            ['badgeChartHighest','badgeChartMedian','badgeChartLowest'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.textContent = '—';
            });

            if (!data.length) {
                canvas.style.display = 'none';
                if (emptyEl) {
                    emptyEl.textContent = 'No history available for this metric in the selected window.';
                    emptyEl.classList.remove('d-none');
                }
                return;
            }
            canvas.style.display = '';
            emptyEl?.classList.add('d-none');

            const labels = data.map(d => d.date);
            const values = data.map(d => Number(d.value) || 0);

            const dataMin = Math.min(...values);
            const dataMax = Math.max(...values);
            const sorted  = [...values].sort((a, b) => a - b);
            const mid     = Math.floor(sorted.length / 2);
            const median  = sorted.length % 2 !== 0
                ? sorted[mid]
                : (sorted[mid - 1] + sorted[mid]) / 2;
            const range = (dataMax - dataMin) || 1;
            const yMin  = Math.max(0, dataMin - range * 0.1);
            const yMax  = dataMax + range * 0.1;

            // Side panel — same colour rules as /all-marketplace-master.
            const refRed = '#dc3545', refGray = '#6c757d', refGreen = '#198754';
            const setStat = (id, v) => {
                const el = document.getElementById(id);
                if (!el) return;
                el.textContent = fmtBadgeValue(metric, v);
                el.style.color = (v === 0) ? refGreen : (v > 0 ? refRed : refGray);
            };
            setStat('badgeChartHighest', dataMax);
            setStat('badgeChartMedian',  median);
            setStat('badgeChartLowest',  dataMin);

            // Per-day dot colours: green = improved vs prev day,
            // red = worse, grey = flat. Inverted for "lower is better"
            // metrics (Acos — same standard as /amazon-ads/all and the badge dots).
            const invertedMetrics = ['acos', 'bid', 'cps', 'ltacos', 'ltcps'];
            const isInverted = invertedMetrics.includes(metric);
            const dotColors = values.map((v, i) => {
                if (i === 0) return refGray;
                if (isInverted) {
                    return v < values[i - 1] ? '#28a745'
                         : v > values[i - 1] ? '#dc3545'
                         : refGray;
                }
                return v > values[i - 1] ? '#28a745'
                     : v < values[i - 1] ? '#dc3545'
                     : refGray;
            });

            // Plugin: dashed median line.
            const medianLinePlugin = {
                id: 'medianLine',
                afterDraw(chart) {
                    const yScale = chart.scales.y;
                    const xScale = chart.scales.x;
                    const ctx = chart.ctx;
                    const yPixel = yScale.getPixelForValue(median);
                    ctx.save();
                    ctx.setLineDash([6, 4]);
                    ctx.strokeStyle = '#6c757d';
                    ctx.lineWidth = 1.2;
                    ctx.beginPath();
                    ctx.moveTo(xScale.left, yPixel);
                    ctx.lineTo(xScale.right, yPixel);
                    ctx.stroke();
                    ctx.restore();
                }
            };
            // Plugin: value label above each dot, alternating offset
            // so labels don't clobber each other on dense series.
            const labelColors = values.map(v => v === 0 ? refGreen : (v > 0 ? refRed : refGray));
            const valueLabelsPlugin = {
                id: 'valueLabels',
                afterDatasetsDraw(chart) {
                    const meta = chart.getDatasetMeta(0);
                    const ctx  = chart.ctx;
                    ctx.save();
                    ctx.font         = 'bold 11px Inter, system-ui, sans-serif';
                    ctx.textAlign    = 'center';
                    ctx.textBaseline = 'bottom';
                    meta.data.forEach((point, i) => {
                        const offY = (i % 2 === 0) ? -10 : -20;
                        ctx.fillStyle = labelColors[i];
                        ctx.fillText(fmtBadgeValue(metric, values[i]), point.x, point.y + offY);
                    });
                    ctx.restore();
                }
            };

            badgeChartInstance = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: activeBadgeLabel,
                        data: values,
                        backgroundColor: 'rgba(108,117,125,0.08)',
                        borderColor:     '#adb5bd',
                        borderWidth:     1.5,
                        fill:            true,
                        tension:         0.3,
                        pointRadius:     3,
                        pointHoverRadius: 5,
                        pointBackgroundColor: dotColors,
                        pointBorderColor:     dotColors,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 24, right: 16, bottom: 12, left: 16 } },
                    plugins: {
                        legend:  { display: false },
                        tooltip: {
                            callbacks: { label: (ctx) => fmtBadgeValue(metric, ctx.parsed.y) }
                        },
                    },
                    scales: {
                        y: { min: yMin, max: yMax,
                             ticks: { callback: (v) => fmtBadgeValue(metric, v) } },
                        x: { ticks: { autoSkip: false, maxRotation: 60, minRotation: 45 } },
                    },
                },
                plugins: [medianLinePlugin, valueLabelsPlugin],
            });
        }

        // Initial load — pull saved column visibility first so the very
        // first table render already respects it (no flash of hidden cols).
        // ── Campaign Audit modal ─────────────────────────────────────
        // Click handler: AUDIT NOW / the green audit stamp opens
        // the modal seeded with the latest audit + history. Save
        // POSTs to /audit and refreshes just the row in-place so the
        // table doesn't have to be reloaded.
        const AUDIT_GET_URL  = '/facebook-all-ads-sheet/audit';
        const AUDIT_SAVE_URL = '/facebook-all-ads-sheet/audit';
        let auditCurrentCid  = '';
        let auditChecklistCache = [];   // mirrors AUDIT_CHECKLIST from server
        let auditCustomSeq   = 0;       // counter for client-side custom check keys

        // ── Copy campaign name to clipboard (icon in the name cell) ─────
        function faasCopyText(text) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                return navigator.clipboard.writeText(text);
            }
            return new Promise((resolve, reject) => {
                try {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.focus(); ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    resolve();
                } catch (err) { reject(err); }
            });
        }
        // Hover on the green dot → small centred popup with the full name.
        function faasNamePopup() {
            let el = document.getElementById('faasNamePopup');
            if (!el) {
                el = document.createElement('div');
                el.id = 'faasNamePopup';
                el.innerHTML = '<div class="faas-name-popup-title">Campaign name</div>'
                             + '<div class="faas-name-popup-text"></div>'
                             + '<div class="faas-name-popup-hint">Click the name to copy</div>';
                document.body.appendChild(el);
            }
            return el;
        }
        function faasDotName(dot) {
            const tmp = document.createElement('textarea');
            tmp.innerHTML = dot.getAttribute('data-name') || '';
            return tmp.value;
        }
        document.addEventListener('mouseover', function (e) {
            const dot = e.target.closest && e.target.closest('.faas-name-dot');
            if (!dot) return;
            const el = faasNamePopup();
            const isId = dot.getAttribute('data-kind') === 'id';
            el.querySelector('.faas-name-popup-title').textContent = isId ? 'Campaign ID' : 'Campaign name';
            el.querySelector('.faas-name-popup-hint').textContent  = isId ? 'Click the dot to copy' : 'Click the name to copy';
            el.querySelector('.faas-name-popup-text').textContent = faasDotName(dot);
            el.classList.toggle('is-inactive', dot.getAttribute('data-active') !== '1');
            el.classList.add('show');
        });
        document.addEventListener('mouseout', function (e) {
            const dot = e.target.closest && e.target.closest('.faas-name-dot');
            if (!dot) return;
            if (e.relatedTarget && dot.contains(e.relatedTarget)) return;
            const el = document.getElementById('faasNamePopup');
            if (el) el.classList.remove('show');
        });
        document.addEventListener('click', function (e) {
            const dot = e.target.closest && e.target.closest('.faas-name-dot');
            if (!dot) return;
            e.stopPropagation();
            e.preventDefault();
            faasCopyText(faasDotName(dot)).then(() => {
                dot.classList.add('copied');
                setTimeout(() => dot.classList.remove('copied'), 1000);
            }).catch(() => {});
        });

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-audit-cid]');
            if (!btn) return;
            e.preventDefault();
            const cid = btn.dataset.auditCid;
            // Look up the row by campaign id so the modal title can
            // include the campaign name without another query.
            let name = '';
            if (tabulator) {
                const match = (tabulator.getData() || [])
                    .find(r => (r['CAMPAIGN ID'] ?? '').toString() === cid);
                if (match) name = match['Campaign name'] || '';
            }
            openAuditModal(cid, name);
        });

        function openAuditModal(cid, name) {
            auditCurrentCid = cid;
            document.getElementById('auditCampaignName').textContent = name || '';
            document.getElementById('auditCampaignId').textContent   = cid;
            document.getElementById('auditError')?.classList.add('d-none');
            document.getElementById('auditComments').value = '';
            document.getElementById('auditComments').classList.remove('is-invalid');
            auditCustomSeq = 0;
            const cl = document.getElementById('auditCustomLabel');
            const cw = document.getElementById('auditCustomWeight');
            if (cl) cl.value = '';
            if (cw) cw.value = '5';
            // Empty state until the fetch completes.
            document.getElementById('auditChecklistBody').innerHTML =
                '<tr><td colspan="5" class="text-center small text-muted py-3">Loading…</td></tr>';

            fetch(`${AUDIT_GET_URL}?campaign_id=${encodeURIComponent(cid)}`,
                { credentials: 'same-origin' })
                .then(r => r.json())
                .then(resp => {
                    if (!resp.success) throw new Error(resp.error || 'Failed to load audit.');
                    auditChecklistCache = resp.checklist || [];
                    const ticked = (resp.latest && resp.latest.checks) || {};
                    const notes  = (resp.latest && resp.latest.notes)  || {};
                    const custom = (resp.latest && resp.latest.custom_items) || [];
                    renderAuditChecklist(auditChecklistCache, ticked, notes);
                    custom.forEach(ci => appendAuditCustomRow(ci));
                    document.getElementById('auditComments').value =
                        (resp.latest && resp.latest.comments) || '';
                    renderAuditHistory(resp.history || []);
                    recalcAuditScore();
                })
                .catch(err => {
                    const e = document.getElementById('auditError');
                    e.textContent = err.message;
                    e.classList.remove('d-none');
                });

            const modalEl = document.getElementById('auditModal');
            if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        function escapeAuditHtml(s) {
            return (s ?? '').toString()
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function renderAuditChecklist(items, ticked, notes) {
            const tbody = document.getElementById('auditChecklistBody');
            tbody.innerHTML = '';
            notes = notes || {};
            items.forEach(it => {
                const tr = document.createElement('tr');
                const checked = ticked && ticked[it.key] ? 'checked' : '';
                const note    = escapeAuditHtml(notes[it.key] || '');
                tr.innerHTML = `
                    <td class="text-center">
                        <input type="checkbox" class="form-check-input"
                               data-audit-key="${it.key}"
                               data-audit-weight="${it.weight}" ${checked}>
                    </td>
                    <td>${escapeAuditHtml(it.label)}</td>
                    <td>
                        <input type="text" class="form-control form-control-sm audit-note-input"
                               data-audit-note-key="${it.key}"
                               value="${note}" placeholder="Add a note…">
                    </td>
                    <td class="text-end fw-semibold text-muted">${it.weight}</td>
                    <td></td>`;
                tbody.appendChild(tr);
            });
            tbody.querySelectorAll('input[type="checkbox"]').forEach(cb => {
                cb.addEventListener('change', recalcAuditScore);
            });
        }

        // Append a single manually-added custom check row. `item` may be
        // undefined (a brand-new blank row using the Add inputs) or a saved
        // { key, label, weight, checked, note } object loaded from history.
        function appendAuditCustomRow(item) {
            const tbody = document.getElementById('auditChecklistBody');
            if (!tbody) return;
            item = item || {};
            const key     = item.key || ('custom_' + (++auditCustomSeq));
            const label   = escapeAuditHtml(item.label || '');
            const weight  = Number(item.weight) || 0;
            const note    = escapeAuditHtml(item.note || '');
            const checked = item.checked ? 'checked' : '';
            const tr = document.createElement('tr');
            tr.dataset.auditCustom = '1';
            tr.innerHTML = `
                <td class="text-center">
                    <input type="checkbox" class="form-check-input"
                           data-audit-key="${key}"
                           data-audit-weight="${weight}" ${checked}>
                </td>
                <td>
                    <input type="text" class="form-control form-control-sm audit-custom-label"
                           value="${label}" placeholder="Custom check…">
                </td>
                <td>
                    <input type="text" class="form-control form-control-sm audit-note-input"
                           value="${note}" placeholder="Add a note…">
                </td>
                <td class="text-end">
                    <input type="number" min="0" step="1"
                           class="form-control form-control-sm text-end audit-custom-weight"
                           style="width:70px;display:inline-block;" value="${weight}">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-link text-danger p-0 audit-custom-remove"
                            title="Remove this check"><i class="fas fa-times"></i></button>
                </td>`;
            tbody.appendChild(tr);
            const cb = tr.querySelector('input[type="checkbox"]');
            cb.addEventListener('change', recalcAuditScore);
            const wt = tr.querySelector('.audit-custom-weight');
            wt.addEventListener('input', function () {
                cb.dataset.auditWeight = Number(this.value) || 0;
                recalcAuditScore();
            });
            tr.querySelector('.audit-custom-remove').addEventListener('click', function () {
                tr.remove();
                recalcAuditScore();
            });
            return tr;
        }

        function recalcAuditScore() {
            let earned = 0, total = 0;
            document.querySelectorAll('#auditChecklistBody input[type="checkbox"]')
                .forEach(cb => {
                    const w = Number(cb.dataset.auditWeight) || 0;
                    total += w;
                    if (cb.checked) earned += w;
                });
            const pct = total > 0 ? Math.round((earned / total) * 100) : 0;
            document.getElementById('auditLiveScore').textContent  = pct + '%';
            document.getElementById('auditLiveEarned').textContent = earned;
            document.getElementById('auditLiveTotal').textContent  = total;
        }

        // "Add custom check" button — pulls the label/points inputs, appends
        // a row, persists the audit immediately, then clears the inputs ready
        // for the next entry (the modal stays open).
        document.getElementById('auditAddCustomBtn')?.addEventListener('click', function () {
            const labelEl  = document.getElementById('auditCustomLabel');
            const weightEl = document.getElementById('auditCustomWeight');
            const label = (labelEl.value || '').trim();
            if (!label) {
                labelEl.focus();
                labelEl.classList.add('is-invalid');
                setTimeout(() => labelEl.classList.remove('is-invalid'), 1200);
                return;
            }
            appendAuditCustomRow({
                label:   label,
                weight:  Math.max(0, Number(weightEl.value) || 0),
                checked: true,
            });
            labelEl.value = '';
            weightEl.value = '5';
            recalcAuditScore();
            performAuditSave({ button: this, closeOnSuccess: false })
                .then(() => labelEl.focus());
        });

        document.getElementById('auditCustomLabel')?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                document.getElementById('auditAddCustomBtn')?.click();
            }
        });

        function renderAuditHistory(rows) {
            const body  = document.getElementById('auditHistoryBody');
            const empty = document.getElementById('auditHistoryEmpty');
            const wrap  = document.getElementById('auditHistoryWrap');
            body.innerHTML = '';
            if (!rows.length) {
                empty.classList.remove('d-none');
                wrap.classList.add('d-none');
                return;
            }
            empty.classList.add('d-none');
            wrap.classList.remove('d-none');
            rows.forEach(r => {
                const score = Number(r.score_pct) || 0;
                const colour = score >= 80 ? '#16a34a'
                             : score >= 50 ? '#ca8a04'
                             : '#dc2626';
                const tr = document.createElement('tr');
                const safeC = (r.comments || '').toString().replace(/</g, '&lt;');
                tr.innerHTML = `
                    <td class="small">${r.audited_at || '—'}</td>
                    <td class="small">${(r.audited_by_name || '—').toString().replace(/</g, '&lt;')}</td>
                    <td class="text-end small fw-bold" style="color:${colour}">${score}%</td>
                    <td class="small text-muted">${safeC || '—'}</td>`;
                body.appendChild(tr);
            });
        }

        // Collect the modal state + POST it. `opts.closeOnSuccess` hides the
        // modal afterwards (the Save button); the Add button persists without
        // closing so more custom checks can be added. `opts.button` is shown
        // in a spinner state while the request is in flight.
        function performAuditSave(opts) {
            opts = opts || {};
            const checks = {};
            const notes  = {};
            const customItems = [];
            document.querySelectorAll('#auditChecklistBody tr').forEach(tr => {
                const cb = tr.querySelector('input[type="checkbox"]');
                if (!cb) return;
                const noteEl = tr.querySelector('.audit-note-input');
                const note   = noteEl ? (noteEl.value || '').trim() : '';
                if (tr.dataset.auditCustom === '1') {
                    const labelEl  = tr.querySelector('.audit-custom-label');
                    const weightEl = tr.querySelector('.audit-custom-weight');
                    const label = labelEl ? (labelEl.value || '').trim() : '';
                    if (!label) return; // skip blank custom rows
                    customItems.push({
                        key:     cb.dataset.auditKey,
                        label:   label,
                        weight:  Math.max(0, Number(weightEl ? weightEl.value : 0) || 0),
                        checked: !!cb.checked,
                        note:    note,
                    });
                } else {
                    checks[cb.dataset.auditKey] = !!cb.checked;
                    if (note) notes[cb.dataset.auditKey] = note;
                }
            });
            const comments = (document.getElementById('auditComments').value || '').trim();
            // An audit is valid with ticked checks, a custom check, or written details —
            // only a completely empty form is refused (and the reason is shown by the button).
            const anyTicked = Object.values(checks).some(Boolean);
            if (!comments && customItems.length === 0 && !anyTicked) {
                const e = document.getElementById('auditError');
                e.textContent = 'Tick at least one check or enter the audit details before saving.';
                e.classList.remove('d-none');
                const ta = document.getElementById('auditComments');
                if (ta) {
                    ta.classList.add('is-invalid');
                    ta.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    ta.focus({ preventScroll: true });
                }
                return Promise.resolve();
            }
            document.getElementById('auditComments')?.classList.remove('is-invalid');
            const btn = opts.button || null;
            const original = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving…';
            }

            // Look up the row's campaign name once more (might have
            // changed if the user switched filters between open + save).
            let campaignName = '';
            if (tabulator) {
                const match = (tabulator.getData() || [])
                    .find(r => (r['CAMPAIGN ID'] ?? '').toString() === auditCurrentCid);
                if (match) campaignName = match['Campaign name'] || '';
            }

            return fetch(AUDIT_SAVE_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept':       'application/json',
                },
                body: JSON.stringify({
                    campaign_id:   auditCurrentCid,
                    campaign_name: campaignName,
                    checks:        checks,
                    notes:         notes,
                    custom_items:  customItems,
                    comments:      comments,
                }),
            })
                .then(r => r.json()
                    .then(j => ({ ok: r.ok, body: j }))
                    .catch(() => ({
                        ok: false,
                        body: { error: (r.status === 419 || r.status === 401)
                            ? 'Your session expired — reload the page and log in again, then save.'
                            : 'Server error (' + r.status + ') — the audit was not saved.' },
                    })))
                .then(({ ok, body }) => {
                    if (!ok || body.success === false) {
                        const e = document.getElementById('auditError');
                        e.textContent = body.error || 'Failed to save.';
                        e.classList.remove('d-none');
                        return;
                    }
                    document.getElementById('auditError')?.classList.add('d-none');
                    // Patch the corresponding Tabulator row in place so
                    // the Audit / History columns repaint without a
                    // full table reload.
                    if (tabulator) {
                        const row = tabulator.getRows().find(r =>
                            (r.getData()['CAMPAIGN ID'] ?? '').toString() === auditCurrentCid);
                        if (row) {
                            row.update({
                                _audit_score:    body.score_pct,
                                _audit_at:       body.audited_at,
                                _audit_by:       body.audited_by_name,
                                _audit_comments: comments,
                            });
                            row.reformat();
                        }
                    }
                    if (opts.closeOnSuccess) {
                        bootstrap.Modal.getInstance(document.getElementById('auditModal'))?.hide();
                    }
                })
                .catch(err => {
                    const e = document.getElementById('auditError');
                    e.textContent = 'Network error: ' + err.message;
                    e.classList.remove('d-none');
                })
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = original;
                    }
                });
        }

        document.getElementById('auditSaveBtn')?.addEventListener('click', function () {
            performAuditSave({ button: this, closeOnSuccess: true });
        });

        // ── Export (filtered rows + visible columns) ───────────────────
        function faasColumnExportTitle(col) {
            const raw = col.getDefinition().title || col.getField() || '';
            const plain = String(raw).replace(/<[^>]*>/g, '').trim();
            return plain || col.getField();
        }

        function faasVisibleExportColumns() {
            if (!tabulator) return [];
            // Every column of the page (shown or hidden): js/tabulator-download-all-columns.js
            return (window.tabDownloadColumns ? window.tabDownloadColumns(tabulator) : tabulator.getColumns().filter(col => col.isVisible()))
                .map(col => ({
                    field: col.getField(),
                    title: faasColumnExportTitle(col),
                }))
                .filter(c => c.field && ! c.field.startsWith('_'));
        }

        function faasAuditStamp(at) {
            const d = new Date(String(at || '').replace(' ', 'T'));
            if (isNaN(d.getTime())) return String(at || '');
            return d.toLocaleString('en-US', {
                month: 'short', day: '2-digit',
                hour: 'numeric', minute: '2-digit',
            });
        }

        function faasExportCellValue(row, field) {
            if (field === 'media') {
                return faasMediaText(row.media);
            }
            if (field === 'tags') {
                return Array.isArray(row.tags) ? row.tags.join(', ') : '';
            }
            if (field === 'Audit Req') {
                if (row._audit_at) return faasAuditStamp(row._audit_at);
                if (faasRowNeedsAudit(row)) return 'AUDIT NOW';
                return '';
            }
            if (field === 'History') {
                if (! row._audit_at) return '';
                const d = new Date(String(row._audit_at).replace(' ', 'T'));
                const when = isNaN(d)
                    ? row._audit_at
                    : d.toLocaleDateString('en-US', { month: 'short', day: '2-digit' });
                return `${when} · ${row._audit_by || '—'}`;
            }
            const v = row[field];
            if (v === null || v === undefined) return '';
            return String(v);
        }

        function faasCsvEscapeCell(v) {
            const s = String(v ?? '').replace(/"/g, '""');
            return /[",\r\n]/.test(s) ? `"${s}"` : s;
        }

        function faasExportFilename(ext) {
            // Compose CH lens + PAGE_TYPE so the export filename reflects the exact view
            // (e.g. /facebook-ads/video → facebook_fb_video_ads_…csv,
            //       /facebook-ads      → facebook_fb_ads_…csv).
            const chSlug   = CH_FILTER ? `${CH_FILTER.toLowerCase()}_` : '';
            const typeSlug = PAGE_TYPE === 'all' ? (CH_FILTER ? '' : 'all_') : `${PAGE_TYPE}_`;
            const pageSlug = (chSlug + typeSlug + 'ads').replace(/_+/g, '_').replace(/^_|_$/g, '');
            const dateStr  = new Date().toISOString().slice(0, 10);
            return `facebook_${pageSlug}_${dateStr}.${ext}`;
        }

        function exportFaasData(format) {
            if (! tabulator) {
                alert('Table not loaded yet.');
                return;
            }

            const rows = tabulator.getData('active');
            if (! rows.length) {
                alert('No data to export.');
                return;
            }

            const columns = faasVisibleExportColumns();
            if (! columns.length) {
                alert('No visible columns to export.');
                return;
            }

            if (format === 'csv') {
                const header = columns.map(c => faasCsvEscapeCell(c.title));
                const lines  = [header.join(',')];
                rows.forEach(row => {
                    lines.push(columns.map(c => faasCsvEscapeCell(faasExportCellValue(row, c.field))).join(','));
                });
                const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
                const a    = document.createElement('a');
                a.href     = URL.createObjectURL(blob);
                a.download = faasExportFilename('csv');
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(a.href);
                return;
            }

            if (format === 'xlsx') {
                if (typeof XLSX === 'undefined') {
                    alert('Excel export is unavailable — reload the page and try again.');
                    return;
                }
                const exportData = rows.map(row => {
                    const obj = {};
                    columns.forEach(c => {
                        obj[c.title] = faasExportCellValue(row, c.field);
                    });
                    return obj;
                });
                const ws = XLSX.utils.json_to_sheet(exportData);
                const wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Facebook Ads');
                XLSX.writeFile(wb, faasExportFilename('xlsx'));
            }
        }

        document.getElementById('faasExportCsvBtn')?.addEventListener('click', () => exportFaasData('csv'));
        document.getElementById('faasExportExcelBtn')?.addEventListener('click', () => exportFaasData('xlsx'));

        // Type and B2B / B2C filters are driven by the option lists, so
        // they can be built immediately, before the first data fetch.
        buildTypeFilter();
        buildB2bFilter();
        buildCreatorFilter();
        try { localStorage.removeItem('faasTagFilter:' + location.pathname); } catch (e) {}
        tagFilterSelected = new Set();
        buildTagFilter();
        refreshSheetTagsFromServer();

        fetchColumnVisibility()
            .then(() => fetchSbgtRule())   // populates the Sbgt filter dropdown
            .then(() => loadBatches())
            .then(() => loadTable());
    })();
</script>
@endsection
