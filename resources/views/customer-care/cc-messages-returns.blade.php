@extends('layouts.vertical', ['title' => 'CC Message', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* Tabulator header — teal pill so it matches the reference design. */
        #ccMessagesReturnsTable .tabulator-header {
            background: #1abc9c;
        }

        #ccMessagesReturnsTable .tabulator-header .tabulator-col {
            background: #1abc9c;
            border-right: 1px solid rgba(255, 255, 255, 0.25);
        }

        #ccMessagesReturnsTable .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            color: #000000;
            font-weight: 700;
            font-size: 12px;
            letter-spacing: 0.1px;
            white-space: nowrap;
            overflow: visible;
            text-overflow: clip;
        }

        #ccMessagesReturnsTable .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 10px 6px;
        }

        #ccMessagesReturnsTable .tabulator-col .tabulator-arrow {
            border-bottom-color: #000000 !important;
            border-top-color: #000000 !important;
        }

        /* Keep cell layout simple — let Tabulator handle column widths/positions.
           Vertical centering is requested per-column via the `vertAlign` option
           in the JS column definitions below. */
        #ccMessagesReturnsTable .tabulator-cell {
            padding: 8px 6px !important;
            white-space: normal !important;
        }

        /* Channel logo thumbnail in the IMG column (sourced from channel_master.logo). */
        .channel-logo-thumb {
            width: 36px;
            height: 36px;
            object-fit: contain;
            border-radius: 6px;
            background: #fff;
            border: 1px solid #e9ecef;
            padding: 2px;
            display: inline-block;
        }

        .channel-logo-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 6px;
            background: #f1f3f5;
            border: 1px dashed #ced4da;
            color: #adb5bd;
            font-size: 14px;
        }

        /* Channel type badge (same colours as /all-marketplace-master). */
        .type-badge { font-size: 12px; font-weight: 700; line-height: 1.2; }
        .type-b2c { color: #11998e; }
        .type-b2b { color: #4568dc; }
        .type-c2c { color: #8e44ad; }
        .type-dropship { color: #f5576c; }
        .type-wholesale { color: #e67e22; }

        /* Channel name "pill" — light blue background, blue bold text. */
        .channel-pill {
            display: inline-block;
            padding: 4px 14px;
            background: #e7f1ff;
            color: #0d6efd;
            border-radius: 14px;
            font-size: 13px;
            font-weight: 700;
        }

        /* M link cell — arrow image (same as Escalated Claims) + empty-state dot. */
        .link-cell-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            min-width: 32px;
            min-height: 24px;
        }

        .link-cell-wrap .ccmr-link-arrow {
            width: 28px;
            height: 28px;
            object-fit: contain;
            display: inline-block;
            vertical-align: middle;
        }

        .link-edit-btn {
            border: 0;
            background: transparent;
            padding: 0 2px;
            font-size: 11px;
            line-height: 1;
            color: #6b7280;
            cursor: pointer;
        }

        .link-edit-btn:hover {
            color: #2563eb;
        }

        .link-empty-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #dc2626;
            cursor: pointer;
            box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.08) inset;
        }

        .link-empty-dot:hover {
            background: #b91c1c;
        }

        /* ---- Status (red cross) button for the per-channel checklist ---- */
        .ccmr-status-btn {
            background: transparent;
            border: 0;
            padding: 0;
            cursor: pointer;
            line-height: 0;
            color: #dc2626;
            font-size: 22px;
            transition: transform 0.12s ease, color 0.12s ease;
        }
        .ccmr-status-btn:hover { transform: scale(1.12); color: #b91c1c; }
        .ccmr-status-btn.is-complete { color: #16a34a; }
        .ccmr-status-btn.is-complete:hover { color: #15803d; }
        .ccmr-status-btn:focus { outline: none; }
        .ccmr-status-btn:focus-visible {
            outline: 2px solid rgba(13, 110, 253, 0.45);
            border-radius: 4px;
        }

        /* ---- "History" cell (latest user + timestamp on a single row) ---- */
        .ccmr-history-cell {
            display: flex;
            flex-direction: row;
            align-items: center;
            gap: 4px;
            line-height: 1.2;
            font-size: 12px;
            white-space: nowrap;
        }
        .ccmr-history-cell .h-user {
            font-weight: 600;
            color: #212529;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ccmr-history-cell .h-time {
            color: #6c757d;
            font-size: 11px;
        }
        .ccmr-history-cell.is-empty {
            color: #adb5bd;
            font-style: italic;
        }
        .ccmr-history-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            color: #0d6efd;
            cursor: pointer;
            text-decoration: none;
            border-radius: 50%;
            transition: background 0.12s ease, color 0.12s ease, transform 0.12s ease;
            flex-shrink: 0;
        }
        .ccmr-history-link:hover {
            background: #e7f1ff;
            color: #084298;
            transform: scale(1.06);
            text-decoration: none;
        }

        /* ---- Checklist modal layout ---- */
        #ccmrChecklistModal .ccmr-check-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        #ccmrChecklistModal .ccmr-check-list li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 10px 12px;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            margin-bottom: 8px;
            background: #fff;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        #ccmrChecklistModal .ccmr-check-list li:hover {
            border-color: #90caf9;
            background: #f5faff;
        }
        #ccmrChecklistModal .ccmr-check-list li.is-checked {
            background: #e8f5e9;
            border-color: #66bb6a;
        }
        #ccmrChecklistModal .ccmr-check-list input[type="checkbox"] {
            margin-top: 3px;
            width: 18px;
            height: 18px;
            accent-color: #1976d2;
            flex-shrink: 0;
        }
        #ccmrChecklistModal .ccmr-check-list label {
            font-weight: 600;
            color: #212529;
            margin: 0;
            cursor: pointer;
        }
        #ccmrChecklistModal .ccmr-chk-snap-drop {
            border: 2px dashed #93c5fd;
            border-radius: 8px;
            background: #f8fbff;
            padding: 10px 12px;
            text-align: center;
            font-size: 12.5px;
            color: #1e3a8a;
            outline: none;
        }
        #ccmrChecklistModal .ccmr-chk-snap-drop:focus,
        #ccmrChecklistModal .ccmr-chk-snap-drop.is-over {
            border-color: #2563eb;
            background: #eff6ff;
        }
        #ccmrChecklistModal .ccmr-chk-snap-drop kbd { font-size: 11px; padding: 1px 5px; }
        #ccmrChecklistModal .ccmr-snap-list { margin-top: 8px; }

        /* ---- History modal table ---- */
        #ccmrHistoryModal .ccmr-history-table {
            width: 100%;
            font-size: 12px;
        }
        #ccmrHistoryModal .ccmr-history-table th,
        #ccmrHistoryModal .ccmr-history-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #e9ecef;
            vertical-align: top;
        }
        #ccmrHistoryModal .ccmr-history-table th {
            background: #f8f9fa;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 11px;
            color: #495057;
            letter-spacing: 0.3px;
        }
        #ccmrHistoryModal .ccmr-check-pill {
            display: inline-block;
            min-width: 18px;
            text-align: center;
            padding: 1px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
        }
        #ccmrHistoryModal .ccmr-check-pill.is-yes { background: #d1fae5; color: #065f46; }
        #ccmrHistoryModal .ccmr-check-pill.is-no  { background: #fee2e2; color: #991b1b; }

        /* ---- "Next" priority cell (1..9 dropdown — manager-only) ---- */
        .ccmr-next-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            min-height: 28px;
            padding: 2px 10px;
            border-radius: 14px;
            background: #fff7e6;
            color: #b45309;
            font-weight: 700;
            font-size: 13px;
            border: 1px solid #fcd34d;
        }
        .ccmr-next-pill.is-empty {
            background: #f8f9fa;
            color: #adb5bd;
            border-style: dashed;
            border-color: #ced4da;
            font-weight: 500;
            font-style: italic;
        }
        /* When the cell is editable for the manager, show a subtle hover so
           they know it's interactive. Tabulator adds `tabulator-editable`
           on cells whose `editable` callback returned true. */
        #ccMessagesReturnsTable .tabulator-cell.tabulator-editable {
            cursor: pointer;
        }
        #ccMessagesReturnsTable .tabulator-cell.tabulator-editable:hover .ccmr-next-pill {
            background: #fde68a;
            border-color: #f59e0b;
            color: #92400e;
        }

        /* ---- TAT cell pill — read-only, sortable minutes count ---- */
        .ccmr-tat-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 24px;
            padding: 2px 10px;
            border-radius: 12px;
            background: #eef2ff;
            color: #3730a3;
            font-weight: 700;
            font-size: 12px;
            border: 1px solid #c7d2fe;
            white-space: nowrap;
        }
        .ccmr-tat-pill.is-empty {
            background: #f8f9fa;
            color: #adb5bd;
            border-style: dashed;
            border-color: #ced4da;
            font-weight: 500;
            font-style: italic;
        }

        /* ---- Average-TAT pills on the page title row ---- */
        .ccmr-header { overflow-x: auto; gap: 10px; }
        .ccmr-tat-badges {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 8px;
            margin: 0 0 0 auto;
        }
        .ccmr-tat-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px;
            border-radius: 999px;
            border: 1px solid transparent;
            min-width: 0;
            background: #fff;
            white-space: nowrap;
        }
        .ccmr-tat-badge__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            border-radius: 999px;
            font-size: 11px;
            flex-shrink: 0;
        }
        .ccmr-tat-badge__body {
            display: inline-flex;
            flex-direction: row;
            align-items: baseline;
            gap: 6px;
            line-height: 1.2;
        }
        .ccmr-tat-badge__label {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
        }
        .ccmr-tat-badge__value {
            font-size: 13px;
            font-weight: 700;
            color: #212529;
            line-height: 1.1;
        }
        .ccmr-tat-badge__meta { display: none; }
        /* Messages variant: indigo accent (matches TAT pill colour). */
        .ccmr-tat-badge--messages {
            background: linear-gradient(135deg, #eef2ff 0%, #ffffff 60%);
            border-color: #c7d2fe;
        }
        .ccmr-tat-badge--messages .ccmr-tat-badge__icon {
            background: #c7d2fe;
            color: #3730a3;
        }
        .ccmr-tat-badge--messages .ccmr-tat-badge__value { color: #3730a3; }
        /* Returns variant: amber accent (echoes the R-side cell pills). */
        .ccmr-tat-badge--pending {
            background: linear-gradient(135deg, #fdecee 0%, #ffffff 60%);
            border-color: #f1aeb5;
            text-decoration: none;
        }
        .ccmr-tat-badge--pending .ccmr-tat-badge__icon {
            background: #f8d7da;
            color: #a71d2a;
        }
        .ccmr-tat-badge--pending .ccmr-tat-badge__value { color: #a71d2a; }
        a.ccmr-tat-badge--pending:hover { filter: brightness(0.97); }
        /* ---- Senior audit ---- */
        #ccmrAuditHistoryModal .ccmr-history-table { width: 100%; font-size: 12px; }
        #ccmrAuditHistoryModal .ccmr-history-table th,
        #ccmrAuditHistoryModal .ccmr-history-table td { padding: 6px 8px; border-bottom: 1px solid #e9ecef; }
        #ccmrAuditHistoryModal .ccmr-history-table th {
            background: #f8f9fa; font-weight: 700; text-transform: uppercase; font-size: 11px;
            color: #495057; letter-spacing: 0.3px; position: sticky; top: 0;
        }
        /* Right-side full-height audit sheet */
        #ccmrAuditModal .ccmr-audit-dialog {
            position: fixed; top: 0; right: 0; bottom: 0; margin: 0;
            width: 820px; max-width: 98vw; height: 100vh; display: flex;
        }
        #ccmrAuditModal.fade .ccmr-audit-dialog { transform: translateX(105%); transition: transform .32s cubic-bezier(.2,.9,.3,1); }
        #ccmrAuditModal.show .ccmr-audit-dialog { transform: none; }
        #ccmrAuditModal .ccmr-audit-content {
            width: 100%; height: 100vh; border: 0; overflow: hidden; display: flex; flex-direction: column;
            border-radius: 28px 0 0 28px; background: #f6f4ff; box-shadow: -18px 0 50px rgba(76, 29, 149, .25);
        }
        .ccmr-audit-head {
            padding: 12px 18px 10px; color: #fff;
            background: linear-gradient(135deg, #7c3aed 0%, #db2777 55%, #f97316 100%);
        }
        .ccmr-audit-eyebrow { font-size: 10px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; opacity: .9; }
        .ccmr-audit-title { margin: 0; font-weight: 900; font-size: 1.15rem; color: #fff; }
        .ccmr-audit-meter__row { display: flex; align-items: center; gap: 12px; }
        .ccmr-audit-pts b { font-size: 1.5rem; font-weight: 900; }
        .ccmr-audit-pts small { font-size: 12px; font-weight: 700; opacity: .95; }
        .ccmr-audit-meter__row .ccmr-audit-meter__bar { flex: 1; }
        .ccmr-audit-pct { font-size: 1.05rem; min-width: 46px; text-align: right; }
        .ccmr-audit-meter__txt { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
        .ccmr-audit-rule { opacity: .9; font-size: 11px; }
        .ccmr-card--row { display: flex; gap: 12px; }
        .ccmr-card--row .ccmr-col-grow { flex: 1; }
        .ccmr-card--row .ccmr-col-count { width: 190px; }
        .ccmr-audit-x {
            border: 0; background: rgba(255,255,255,.22); color: #fff; width: 32px; height: 32px;
            border-radius: 50%; font-size: 20px; line-height: 1; cursor: pointer;
        }
        .ccmr-audit-x:hover { background: rgba(255,255,255,.4); }
        .ccmr-audit-chan {
            display: inline-block; background: rgba(255,255,255,.25); border: 1px solid rgba(255,255,255,.5);
            padding: 2px 12px; border-radius: 999px; font-weight: 800; font-size: 12px;
        }
        .ccmr-audit-meter { margin-top: 8px; }
        .ccmr-audit-meter__bar { height: 10px; border-radius: 999px; background: rgba(255,255,255,.28); overflow: hidden; }
        .ccmr-audit-meter__bar span { display: block; height: 100%; border-radius: 999px; background: #fff; transition: width .35s ease; }
        .ccmr-audit-meter__txt { margin-top: 3px; font-size: 12px; }
        .ccmr-audit-body { flex: 1 1 auto; overflow-y: auto; padding: 10px 16px; }
        .ccmr-audit-foot {
            display: flex; align-items: center; gap: 8px; padding: 9px 16px;
            background: #fff; border-top: 1px solid #ece9f8;
        }
        .ccmr-card { background: #fff; border-radius: 16px; padding: 10px 12px; box-shadow: 0 4px 16px rgba(124,58,237,.08); }
        .ccmr-lbl { display: block; font-size: 12px; font-weight: 800; color: #4c1d95; margin-bottom: 3px; }
        .ccmr-input { border-radius: 12px !important; border: 2px solid #ede9fe !important; background: #faf8ff; padding-top: 4px; padding-bottom: 4px; font-size: 13px; }
        .ccmr-input:focus { border-color: #a78bfa !important; box-shadow: 0 0 0 .2rem rgba(167,139,250,.25) !important; }
        .ccmr-section { font-size: 13px; font-weight: 900; color: #4c1d95; letter-spacing: .02em; }
        .ccmr-add-cp-btn {
            border: 2px dashed #a78bfa; background: #fff; color: #6d28d9; font-weight: 800; font-size: 12px;
            padding: 4px 12px; border-radius: 999px; cursor: pointer;
        }
        .ccmr-add-cp-btn:hover { background: #ede9fe; }
        .ccmr-add-cp { background: #fff; border-radius: 18px; padding: 12px; margin-bottom: 10px; box-shadow: 0 4px 16px rgba(124,58,237,.1); }
        .ccmr-pill {
            border: 0; border-radius: 999px; padding: 8px 18px; font-weight: 800; font-size: 13px; cursor: pointer;
            transition: transform .12s ease, filter .12s ease;
        }
        .ccmr-pill:hover { transform: translateY(-1px); filter: brightness(1.05); }
        .ccmr-pill:disabled { opacity: .5; cursor: not-allowed; transform: none; }
        .ccmr-pill--go { color: #fff; background: linear-gradient(135deg, #7c3aed, #db2777); box-shadow: 0 6px 16px rgba(219,39,119,.35); }
        .ccmr-pill--ghost { background: #ede9fe; color: #5b21b6; }
        .ccmr-audit-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        @media (max-width: 700px) { .ccmr-audit-list { grid-template-columns: 1fr; } }
        .ccmr-audit-list li {
            background: #fff; border: 2px solid transparent; border-radius: 16px; padding: 8px 10px;
            box-shadow: 0 4px 14px rgba(124,58,237,.07); transition: border-color .15s, background .15s;
        }
        .ccmr-audit-list li.is-pass { border-color: #34d399; background: #ecfdf5; }
        .ccmr-audit-list li.is-fail { border-color: #fb7185; background: #fff1f2; }
        .ccmr-audit-list li.is-na   { border-color: #c4b5fd; background: #f5f3ff; }
        .ccmr-audit-list .ccmr-audit-label { display: flex; align-items: flex-start; gap: 6px; font-size: 12px; line-height: 1.3; font-weight: 700; color: #1e1b4b; margin-bottom: 6px; min-height: 31px; }
        .ccmr-audit-list .ccmr-audit-label span.t { flex: 1; }
        .ccmr-cp-x { border: 0; background: transparent; color: #9ca3af; font-size: 16px; line-height: 1; cursor: pointer; padding: 0 2px; }
        .ccmr-cp-x:hover { color: #e11d48; }
        .ccmr-cp-new { font-size: 10px; font-weight: 900; background: #f97316; color: #fff; border-radius: 999px; padding: 1px 7px; align-self: center; }
        .ccmr-seg { display: flex; gap: 6px; }
        .ccmr-seg button {
            flex: 1; border: 2px solid #ede9fe; background: #fff; border-radius: 999px; padding: 2px 4px;
            font-size: 11.5px; font-weight: 800; color: #4b5563; cursor: pointer; transition: all .12s ease;
        }
        .ccmr-seg button:hover { transform: translateY(-1px); border-color: #a78bfa; }
        .ccmr-seg button.on[data-v="pass"] { background: #10b981; border-color: #10b981; color: #fff; }
        .ccmr-seg button.on[data-v="fail"] { background: #f43f5e; border-color: #f43f5e; color: #fff; }
        .ccmr-seg button.on[data-v="na"]   { background: #8b5cf6; border-color: #8b5cf6; color: #fff; }
        .ccmr-audit-score { display: inline-block; min-width: 42px; text-align: center; font-weight: 800; font-size: 12px; border-radius: 999px; padding: 1px 8px; }
        .ccmr-audit-score.is-good { background: #d1fae5; color: #065f46; }
        .ccmr-audit-score.is-mid  { background: #f6e3a1; color: #7a5b00; }
        .ccmr-audit-score.is-bad  { background: #fee2e2; color: #991b1b; }
        .ccmr-snap-drop { border: 2px dashed #c4b5fd; border-radius: 12px; background: #faf8ff; padding: 12px; text-align: center; font-size: 12.5px; color: #4c1d95; outline: none; }
        .ccmr-snap-drop:focus, .ccmr-snap-drop.is-over { border-color: #7c3aed; background: #f3efff; }
        .ccmr-snap-drop kbd { font-size: 11px; padding: 1px 5px; }
        .ccmr-snap-list { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
        .ccmr-snap { position: relative; width: 110px; height: 80px; border-radius: 10px; overflow: hidden; border: 2px solid #ede9fe; background: #fff; }
        .ccmr-snap img { width: 100%; height: 100%; object-fit: cover; cursor: zoom-in; }
        .ccmr-snap button { position: absolute; top: 2px; right: 2px; width: 20px; height: 20px; border: 0; border-radius: 50%; background: rgba(15,23,42,.75); color: #fff; font-size: 12px; line-height: 20px; padding: 0; cursor: pointer; }
        .ccmr-hist-snaps { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px; }
        .ccmr-hist-snaps img { width: 64px; height: 46px; object-fit: cover; border-radius: 6px; border: 1px solid #e5e7eb; cursor: zoom-in; }
        .ccmr-audit-history-table td { vertical-align: top; }
        .ccmr-audit-cp { font-size: 11.5px; line-height: 1.45; }
        .ccmr-audit-cp .is-pass { color: #047857; font-weight: 700; }
        .ccmr-audit-cp .is-fail { color: #b91c1c; font-weight: 700; }
        .ccmr-audit-cp .is-na   { color: #6b7280; font-weight: 700; }

        /* Red total in the Messages Pending column header. */
        #ccMessagesReturnsTable .tabulator-col-title .ccmr-hdr-total {
            display: inline-block;
            color: #dc3545;
            font-weight: 800;
            font-size: 15px;
            margin-left: 4px;
        }
        /* Prominent "Total Pending Messages" badge: label + solid red count pill. */
        .ccmr-tat-badge--total { padding: 4px 6px 4px 10px; border-width: 2px; }
        .ccmr-tat-badge--total .ccmr-tat-badge__label { font-size: 12px; color: #a71d2a; }
        .ccmr-tat-badge--total .ccmr-total-pill {
            background: #dc3545;
            color: #fff;
            font-size: 14px;
            min-width: 30px;
            text-align: center;
            padding: 2px 10px;
            border-radius: 999px;
        }
        .ccmr-tat-badge--pending.ccmr-tat-badge--total .ccmr-total-pill { color: #fff; }

        .ccmr-tat-badge--returns {
            background: linear-gradient(135deg, #fff7e6 0%, #ffffff 60%);
            border-color: #fcd34d;
        }
        .ccmr-tat-badge--returns .ccmr-tat-badge__icon {
            background: #fde68a;
            color: #92400e;
        }
        .ccmr-tat-badge--returns .ccmr-tat-badge__value { color: #92400e; }

        /* Grow the "Next" dropdown so all 10 options (clear + 1..9) are
           visible without scrolling. Tabulator's list editor floats its
           container as `.tabulator-edit-list` (appended near the cell) and
           each option is `.tabulator-edit-list-item`. */
        .tabulator-edit-list {
            max-height: none !important;
            padding: 4px 0;
        }
        .tabulator-edit-list .tabulator-edit-list-item {
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 600;
        }

        .ccmr-mail-link { color: inherit; text-decoration: none; }
        .ccmr-mail {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: 52px;
            font-weight: 700;
            color: #6c757d;
            line-height: 1;
        }
        .ccmr-mail .fa-envelope { font-size: 16px; }
        .ccmr-mail.is-unread { color: #dc3545; }
        .ccmr-mail.is-clear { color: #198754; }
        .ccmr-mail.is-fail { color: #d97706; }
        .ccmr-mail.is-stale { opacity: .6; }
        .ccmr-mail-link:hover .ccmr-mail { filter: brightness(.85); }
    </style>
@endsection

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex align-items-center flex-nowrap ccmr-header">
                <h4 class="page-title mb-0 text-nowrap flex-shrink-0">
                    <i class="ri-message-3-line me-2 text-primary"></i>CC Message
                </h4>
                <div class="ccmr-tat-badges">
                    <div class="ccmr-tat-badge ccmr-tat-badge--messages" id="ccmrAvgTatMessages" title="no data">
                        <span class="ccmr-tat-badge__icon">
                            <i class="fa-regular fa-message"></i>
                        </span>
                        <span class="ccmr-tat-badge__body">
                            <span class="ccmr-tat-badge__label">Avg TAT</span>
                            <span class="ccmr-tat-badge__value" data-role="value">—</span>
                            <span class="ccmr-tat-badge__meta" data-role="meta">no data</span>
                        </span>
                    </div>
                    <div class="ccmr-tat-badge ccmr-tat-badge--pending ccmr-tat-badge--total" id="ccmrMessagesPendingTotal"
                        title="Total pending marketplace messages.">
                        <span class="ccmr-tat-badge__icon">
                            <i class="fa-solid fa-envelope"></i>
                        </span>
                        <span class="ccmr-tat-badge__body">
                            <span class="ccmr-tat-badge__label">Total Pending Messages</span>
                            <span class="ccmr-tat-badge__value ccmr-total-pill" data-role="value">0</span>
                            <span class="ccmr-tat-badge__meta" data-role="meta">across all channels</span>
                        </span>
                    </div>
                </div>
                <div class="page-title-right flex-shrink-0">
                    <ol class="breadcrumb m-0 text-nowrap">
                        <li class="breadcrumb-item"><a href="javascript:void(0);">Customer Care</a></li>
                        <li class="breadcrumb-item active">CC Message</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div id="ccMessagesReturnsTable" data-no-img-hover></div>
                </div>
            </div>
        </div>
    </div>

    {{-- ================ M / H link modal (shared scope link) ================
         Same markup + IDs as /account-health-master/tabulator so the helper
         JS below can drive it without changes. Saves through the existing
         `account.health.master.scope.link.save` endpoint. --}}
    <div class="modal fade" id="scopeLinkModal" tabindex="-1" aria-labelledby="scopeLinkModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-semibold mb-0" id="scopeLinkModalLabel">Add link</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2">
                        <span id="scope-link-modal-channel">—</span>
                    </div>
                    <label class="form-label small mb-1" for="scope-link-modal-input">URL</label>
                    <input type="url" class="form-control form-control-sm" id="scope-link-modal-input"
                        placeholder="https://…" autocomplete="off">
                    <div class="small text-muted mt-1">Leave blank and save to clear the link.</div>
                    <div class="small text-danger mt-2 d-none" id="scope-link-modal-error"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="scope-link-modal-save">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ================ Row Edit modal (Edit column, after Next) ================
         Edits the channel's M link and Next priority in one place. The two
         values save through the same endpoints as the inline pencil / Next cell. --}}
    <div class="modal fade" id="ccmrEditModal" tabindex="-1" aria-labelledby="ccmrEditModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-semibold mb-0" id="ccmrEditModalLabel">Edit channel</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2"><span id="ccmr-edit-channel">—</span></div>
                    <label class="form-label small mb-1" for="ccmr-edit-mlink">M link (URL)</label>
                    <input type="url" class="form-control form-control-sm mb-1" id="ccmr-edit-mlink" placeholder="https://…" autocomplete="off">
                    <div class="small text-muted mb-3">Leave blank to clear the link.</div>
                    <label class="form-label small mb-1" for="ccmr-edit-next">Next (priority 1–9)</label>
                    <select class="form-select form-select-sm" id="ccmr-edit-next">
                        <option value="">— (clear)</option>
                        @for ($i = 1; $i <= 9; $i++)
                            <option value="{{ $i }}">{{ $i }}</option>
                        @endfor
                    </select>
                    <div class="small text-muted mt-1 d-none" id="ccmr-edit-next-note">Only the manager can change Next.</div>
                    <div class="small text-danger mt-2 d-none" id="ccmr-edit-error"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="ccmr-edit-save">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ================ CC checklist modal ================
         Triggered by the red-cross "Status" column. Four required items the
         agent confirms before submission. Submit POSTs to the checklist
         store endpoint and refreshes the row's "History" cell in place. --}}
    <div class="modal fade" id="ccmrChecklistModal" tabindex="-1" aria-labelledby="ccmrChecklistLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-semibold mb-0" id="ccmrChecklistLabel">
                        <i class="fa-regular fa-square-check me-1 text-primary"></i>
                        <span id="ccmrChecklistKind">CC Messages</span> Checklist
                        <span class="badge bg-info-subtle text-info ms-2" id="ccmrChecklistChannel">—</span>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <ul class="ccmr-check-list">
                        <li>
                            <input type="checkbox" id="ccmr-chk-1" data-field="messages_resolved">
                            <label for="ccmr-chk-1"><span data-chk-idx="0">1. All messages resolved</span></label>
                        </li>
                        <li>
                            <input type="checkbox" id="ccmr-chk-2" data-field="unresolved_messages_followup">
                            <label for="ccmr-chk-2"><span data-chk-idx="1">2. All unresolved Messages Posted on Follow Up</span></label>
                        </li>
                        <li>
                            <input type="checkbox" id="ccmr-chk-3" data-field="activity_documented">
                            <label for="ccmr-chk-3"><span data-chk-idx="2">3. All Activity documented for Corrective Actions</span></label>
                        </li>
                    </ul>
                    <label class="form-label small mt-2 mb-1" for="ccmr-chk-notes">Notes (optional)</label>
                    <textarea id="ccmr-chk-notes" class="form-control form-control-sm" rows="2"
                              placeholder="Anything worth recording for this submission…"></textarea>
                    <div id="ccmr-chk-snap-wrap" class="mt-2">
                        <label class="form-label small mb-1">
                            <i class="fa-solid fa-camera me-1 text-primary"></i>
                            Screenshot <span class="text-muted fw-normal">(optional, up to 3)</span>
                        </label>
                        <div class="ccmr-chk-snap-drop" id="ccmr-chk-snap-drop" tabindex="0">
                            Take a snip (<kbd>Win</kbd>+<kbd>Shift</kbd>+<kbd>S</kbd> or <kbd>Cmd</kbd>+<kbd>Shift</kbd>+<kbd>4</kbd>), then press <kbd>Ctrl</kbd>+<kbd>V</kbd> / <kbd>Cmd</kbd>+<kbd>V</kbd> here.
                            You can also drop an image or
                            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="ccmr-chk-snap-browse">browse</button>.
                            <input type="file" id="ccmr-chk-snap-file" accept="image/*" multiple class="d-none">
                        </div>
                        <div class="ccmr-snap-list" id="ccmr-chk-snap-list"></div>
                    </div>
                    <div class="small text-danger mt-2 d-none" id="ccmr-chk-error"></div>
                </div>
                <div class="modal-footer py-2">
                    <span class="me-auto small text-muted" id="ccmr-chk-progress">0 / 4 checked</span>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="ccmr-chk-submit">
                        <i class="fa-solid fa-paper-plane me-1"></i>Submit
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ================ CC history modal ================ --}}
    <div class="modal fade" id="ccmrHistoryModal" tabindex="-1" aria-labelledby="ccmrHistoryLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-semibold mb-0" id="ccmrHistoryLabel">
                        <i class="fa-solid fa-clock-rotate-left me-1 text-primary"></i>
                        <span id="ccmrHistoryKind">CC Messages</span> Checklist History
                        <span class="badge bg-info-subtle text-info ms-2" id="ccmrHistoryChannel">—</span>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="ccmrHistoryEmpty" class="text-center text-muted py-4 d-none">
                        No history yet for this channel.
                    </div>
                    <div class="table-responsive">
                        <table class="ccmr-history-table">
                            <thead>
                                <tr>
                                    <th>Date / Time</th>
                                    <th>User</th>
                                    <th class="text-center" data-th-idx="0" title="All messages resolved">1</th>
                                    <th class="text-center" data-th-idx="1" title="Unresolved Messages on Follow Up">2</th>
                                    <th class="text-center" data-th-idx="2" title="Activity documented">3</th>
                                    <th>Notes</th>
                                    <th id="ccmrHistorySnapTh">Screenshot</th>
                                </tr>
                            </thead>
                            <tbody id="ccmrHistoryBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    {{-- ================ Senior audit sheet (right side, full height) ================ --}}
    <div class="modal fade" id="ccmrAuditModal" tabindex="-1" aria-labelledby="ccmrAuditLabel" aria-hidden="true">
        <div class="modal-dialog ccmr-audit-dialog">
            <div class="modal-content ccmr-audit-content">
                <div class="ccmr-audit-head">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <span class="ccmr-audit-eyebrow">🕵️ audit mode</span>
                            <h5 class="ccmr-audit-title" id="ccmrAuditLabel">Vibe check the inbox</h5>
                            <span class="ccmr-audit-chan" id="ccmrAuditChannel">—</span>
                        </div>
                        <button type="button" class="ccmr-audit-x" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                    </div>
                    <div class="ccmr-audit-meter" title="Pass = 1 point, Fail = 0 points, N/A is not counted">
                        <div class="ccmr-audit-meter__row">
                            <span class="ccmr-audit-pts"><b id="ccmrAuditPts">0</b><small> / <span id="ccmrAuditMax">0</span> pts</small></span>
                            <div class="ccmr-audit-meter__bar"><span id="ccmrAuditBar" style="width:0%"></span></div>
                            <b id="ccmrAuditScore" class="ccmr-audit-pct">—</b>
                        </div>
                        <div class="ccmr-audit-meter__txt"><span id="ccmrAuditVibe">mark the check points to see the vibe</span>
                            <span class="ccmr-audit-rule">✅ Pass = 1 pt · ❌ Fail = 0 · 🤷 N/A not counted</span></div>
                    </div>
                </div>

                <div class="ccmr-audit-body">
                    <div class="alert alert-warning py-2 small d-none" id="ccmrAuditNoAccess">
                        🔒 Only seniors can audit. You can still read the audit history.
                    </div>

                    <div class="ccmr-card ccmr-card--row">
                        <div class="ccmr-col-grow">
                            <label class="ccmr-lbl" for="ccmrAuditExec">👤 Who are we auditing?</label>
                            <select class="form-select ccmr-input" id="ccmrAuditExec">
                                <option value="">— Select executive —</option>
                            </select>
                        </div>
                        <div class="ccmr-col-count">
                            <label class="ccmr-lbl" for="ccmrAuditCount">💬 Messages checked</label>
                            <input type="number" min="0" step="1" class="form-control ccmr-input" id="ccmrAuditCount" placeholder="e.g. 10">
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-between mt-2 mb-2">
                        <div class="ccmr-section">✅ Check points</div>
                        <button type="button" class="ccmr-add-cp-btn" id="ccmrAuditAddBtn">＋ add check point</button>
                    </div>

                    <div class="ccmr-add-cp d-none" id="ccmrAuditAddBox">
                        <input type="text" class="form-control ccmr-input" id="ccmrAuditAddInput" maxlength="255"
                               placeholder="Type the new check point… e.g. Greeted the customer by name">
                        <div class="d-flex gap-2 mt-2">
                            <button type="button" class="ccmr-pill ccmr-pill--go" id="ccmrAuditAddSave">Add it ✨</button>
                            <button type="button" class="ccmr-pill ccmr-pill--ghost" id="ccmrAuditAddCancel">Nvm</button>
                        </div>
                        <div class="small text-danger mt-1 d-none" id="ccmrAuditAddError"></div>
                    </div>

                    <ul class="ccmr-audit-list" id="ccmrAuditList"></ul>

                    <div class="ccmr-card mt-2">
                        <label class="ccmr-lbl" for="ccmrAuditRemark">
                            📝 Remark <span class="text-muted fw-normal">(must-have if anything fails)</span>
                        </label>
                        <textarea id="ccmrAuditRemark" class="form-control ccmr-input" rows="2"
                                  placeholder="What went well, what flopped, and what they should fix next time…"></textarea>
                    </div>
                    <div class="ccmr-card mt-2" id="ccmrSnapCard">
                        <label class="ccmr-lbl">
                            📸 Snapshots <span class="text-muted fw-normal">(optional, up to 5)</span>
                        </label>
                        <div class="ccmr-snap-drop" id="ccmrSnapDrop" tabindex="0">
                            Take a snip with <b>Snipping Tool</b> (<kbd>Win</kbd>+<kbd>Shift</kbd>+<kbd>S</kbd>), then press <kbd>Ctrl</kbd>+<kbd>V</kbd> here.
                            You can also drop an image or
                            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="ccmrSnapBrowse">browse</button>.
                            <input type="file" id="ccmrSnapFile" accept="image/*" multiple class="d-none">
                        </div>
                        <div class="ccmr-snap-list" id="ccmrSnapList"></div>
                    </div>
                    <div class="small text-danger mt-2 d-none" id="ccmrAuditError"></div>
                </div>

                <div class="ccmr-audit-foot">
                    <span class="me-auto small fw-semibold" id="ccmrAuditSummary">✅ 0 · ❌ 0 · 🤷 0</span>
                    <button type="button" class="ccmr-pill ccmr-pill--ghost" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="ccmr-pill ccmr-pill--go" id="ccmrAuditSubmit">Send audit 🚀</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ================ Audit history modal ================ --}}
    <div class="modal fade" id="ccmrAuditHistoryModal" tabindex="-1" aria-labelledby="ccmrAuditHistoryLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-semibold mb-0" id="ccmrAuditHistoryLabel">
                        <i class="fa-solid fa-clock-rotate-left me-1 text-primary"></i>
                        Audit History
                        <span class="badge bg-info-subtle text-info ms-2" id="ccmrAuditHistoryChannel">—</span>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="ccmrAuditHistoryEmpty" class="text-center text-muted py-4 d-none">No audits yet for this channel.</div>
                    <div class="table-responsive">
                        <table class="ccmr-history-table ccmr-audit-history-table">
                            <thead>
                                <tr>
                                    <th>Date / Time</th>
                                    <th>Audited by</th>
                                    <th>Executive</th>
                                    <th class="text-center">Msgs</th>
                                    <th class="text-center">Score</th>
                                    <th>Check points</th>
                                    <th>Remark</th>
                                </tr>
                            </thead>
                            <tbody id="ccmrAuditHistoryBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-after-vite')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        $(function () {
            // Active channels (with logo + m_link / h_link) pulled from
            // AuditMasterController::ccMessagesReturns(). Each row already
            // includes the resolved scope-wide M and H links.
            const channelsWithLogo = @json($channelsWithLogo);

            // Endpoint shared with /account-health-master/tabulator. POSTs
            // { channel_id, field: 'm_link'|'h_link', value: <url> }.
            const urlScopeLinkSave = @json(route('account.health.master.scope.link.save'));
            const linkArrowSrc = @json(asset('images/cute-blue-cursor.png'));

            // Per-channel CC Message & Returns checklist endpoints.
            const urlChecklistStore   = @json(route('customer.care.cc.messages.returns.checklist.store'));
            const urlChecklistHistory = @json(route('customer.care.cc.messages.returns.checklist.history'));
            // Parallel "Returns" checklist endpoints (writes / reads from
            // the separate cc_returns_checklists table). Drives the second
            // Status + History column pair placed after R link.
            const urlReturnsChecklistStore   = @json(route('customer.care.cc.messages.returns.returns.checklist.store'));
            const urlReturnsChecklistHistory = @json(route('customer.care.cc.messages.returns.returns.checklist.history'));

            // Lookup table that tells every checklist helper which endpoint
            // to call, which row field carries the latest submission, and
            // what to show in the modal title — driven by a `kind` string
            // of 'messages' (default) or 'returns'. Adding a third workflow
            // later means appending one more entry here.
            const CHECKLIST_KINDS = {
                messages: {
                    storeUrl:      urlChecklistStore,
                    historyUrl:    urlChecklistHistory,
                    rowField:      'latest_checklist',
                    nextField:     'next_value',
                    titleLabel:    'CC Messages',
                    historyLabel:  'CC Messages',
                    // Item labels (one per data-field in order). Numbering
                    // is prepended at render time so we don't have to keep
                    // "1.", "2." in sync.
                    items: [
                        'All messages resolved',
                        'All unresolved Messages Posted on Follow Up',
                        'All Activity documented for Corrective Actions',
                    ],
                },
                returns: {
                    storeUrl:      urlReturnsChecklistStore,
                    historyUrl:    urlReturnsChecklistHistory,
                    rowField:      'latest_returns_checklist',
                    nextField:     'next_returns_value',
                    titleLabel:    'Returns',
                    historyLabel:  'Returns',
                    items: [
                        'All return & Refund Done',
                        'All inventory updated',
                        'All Restocking fees applied',
                    ],
                },
            };

            // "Next" priority value (1..9). Save endpoint is gated server-side
            // to NEXT_EDITOR_EMAILS; this flag controls UI editability only.
            const urlNextValueSave = @json(route('customer.care.cc.messages.returns.next.store'));
            const canEditNext      = @json($canEditNext ?? false);

            // R link (Returns link) — per-channel (cc_returns_channel_links),
            // same pattern as S link on cc-shipping.
            const urlRLinkSave = @json(route('customer.care.cc.messages.returns.r.link.store'));
            const PER_CHANNEL_LINK_FIELDS = ['r_link'];

            function channelIdsMatch(rowId, targetId) {
                if (rowId == null || targetId == null || rowId === '' || targetId === '') {
                    return false;
                }
                return String(rowId) === String(targetId);
            }

            function applyPerChannelLinkToTable(field, channelId, newVal) {
                if (!window.__ccmrTable || !PER_CHANNEL_LINK_FIELDS.includes(field)) {
                    return;
                }
                const target = window.__ccmrTable.getRows().find(r =>
                    channelIdsMatch(r.getData().id, channelId));
                if (!target) {
                    return;
                }
                target.update({ [field]: newVal || null });
            }

            // "R Next" save endpoint — mirrors the Next endpoint but writes
            // to cc_returns_channel_next and drives the R Status freshness.
            const urlRNextValueSave = @json(route('customer.care.cc.messages.returns.r.next.store'));

            // ---- Generic fetch + CSRF helper (copied from tabulator-master) ----
            function csrf() {
                const meta = document.querySelector('meta[name="csrf-token"]');
                return (window.__LaravelCsrfToken) || (meta && meta.getAttribute('content')) || '';
            }

            function api(path, options = {}) {
                const headers = Object.assign({
                    'X-CSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                }, options.headers || {});
                if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
                    headers['Content-Type'] = 'application/json';
                }
                return fetch(path, Object.assign({ credentials: 'same-origin' }, options, { headers }))
                    .then(r => {
                        if (!r.ok) {
                            return r.json().catch(() => ({})).then(j => Promise.reject({
                                status: r.status, body: j,
                            }));
                        }
                        if (r.status === 204) return {};
                        return r.json();
                    });
            }

            // ---- M / H link modal wiring (copied from tabulator-master) ----
            const scopeLinkModal     = document.getElementById('scopeLinkModal');
            const scopeLinkInput     = document.getElementById('scope-link-modal-input');
            const scopeLinkLabel     = document.getElementById('scopeLinkModalLabel');
            const scopeLinkChannelEl = document.getElementById('scope-link-modal-channel');
            const scopeLinkSaveBtn   = document.getElementById('scope-link-modal-save');
            const scopeLinkErrorEl   = document.getElementById('scope-link-modal-error');
            let scopeLinkCtx = null;
            let scopeLinkInFlight = false;

            function openScopeLinkModal(channelId, channelName, field, currentValue) {
                if (!scopeLinkModal || typeof bootstrap === 'undefined') return;
                if (channelId == null || channelId === '') {
                    console.warn('Cannot edit link: missing channel id');
                    return;
                }
                scopeLinkCtx = { channelId: String(channelId), field };
                if (scopeLinkLabel) {
                    const fieldLabel = field === 'h_link' ? 'H link'
                        : field === 'r_link' ? 'R link'
                        : 'M link';
                    scopeLinkLabel.textContent = (currentValue ? 'Edit ' : 'Add ') + fieldLabel;
                }
                if (scopeLinkChannelEl) scopeLinkChannelEl.textContent = channelName || '';
                if (scopeLinkInput)     scopeLinkInput.value = currentValue || '';
                if (scopeLinkErrorEl) {
                    scopeLinkErrorEl.textContent = '';
                    scopeLinkErrorEl.classList.add('d-none');
                }
                bootstrap.Modal.getOrCreateInstance(scopeLinkModal).show();
                setTimeout(() => {
                    if (scopeLinkInput) {
                        scopeLinkInput.focus();
                        scopeLinkInput.select();
                    }
                }, 200);
            }

            function saveScopeLink(channelId, field, value) {
                // R link is per-channel; M / H links use the shared AHM endpoint.
                if (field === 'r_link') {
                    return api(urlRLinkSave, {
                        method: 'POST',
                        body: JSON.stringify({ channel_id: channelId, value }),
                    });
                }
                return api(urlScopeLinkSave, {
                    method: 'POST',
                    body: JSON.stringify({ channel_id: channelId, field, value }),
                });
            }

            function commitScopeLinkFromModal() {
                if (scopeLinkInFlight || !scopeLinkCtx) return;
                const val = scopeLinkInput ? (scopeLinkInput.value || '').trim() : '';
                scopeLinkInFlight = true;
                if (scopeLinkSaveBtn) scopeLinkSaveBtn.disabled = true;
                if (scopeLinkErrorEl) {
                    scopeLinkErrorEl.textContent = '';
                    scopeLinkErrorEl.classList.add('d-none');
                }
                const ctxField = scopeLinkCtx.field;
                const ctxChannelId = scopeLinkCtx.channelId;
                saveScopeLink(ctxChannelId, ctxField, val)
                    .then(resp => {
                        const newVal = (resp && Object.prototype.hasOwnProperty.call(resp, 'value'))
                            ? (resp.value || '')
                            : val;
                        const channelId = (resp && resp.channel_id != null)
                            ? resp.channel_id
                            : ctxChannelId;
                        if (PER_CHANNEL_LINK_FIELDS.includes(ctxField)) {
                            applyPerChannelLinkToTable(ctxField, channelId, newVal);
                        } else if (window.__ccmrTable) {
                            window.__ccmrTable.getRows().forEach(r => {
                                r.update({ [ctxField]: newVal || null });
                            });
                        }
                        if (scopeLinkModal && typeof bootstrap !== 'undefined') {
                            bootstrap.Modal.getOrCreateInstance(scopeLinkModal).hide();
                        }
                    })
                    .catch(e => {
                        const msg = (e && e.body && (e.body.message ||
                            (e.body.errors && JSON.stringify(e.body.errors)))) || 'Could not save link.';
                        if (scopeLinkErrorEl) {
                            scopeLinkErrorEl.textContent = msg;
                            scopeLinkErrorEl.classList.remove('d-none');
                        }
                    })
                    .finally(() => {
                        scopeLinkInFlight = false;
                        if (scopeLinkSaveBtn) scopeLinkSaveBtn.disabled = false;
                    });
            }

            if (scopeLinkSaveBtn) scopeLinkSaveBtn.addEventListener('click', commitScopeLinkFromModal);
            if (scopeLinkInput) {
                scopeLinkInput.addEventListener('keydown', ev => {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        commitScopeLinkFromModal();
                    }
                });
            }

            // ---- Generic link-cell formatter (same shape as tabulator-master) ----
            function genericLinkFormatter(cell, fieldName, iconColorClass, ariaLabel) {
                const data        = cell.getRow().getData() || {};
                const link        = data[fieldName] ? String(data[fieldName]).trim() : '';
                const channelId   = data.id;
                const channelName = data.channel ? String(data.channel) : '';

                const wrap = document.createElement('span');
                wrap.className = 'link-cell-wrap';

                if (!link) {
                    const dot = document.createElement('span');
                    dot.className = 'link-empty-dot';
                    dot.title = 'Click to add link';
                    dot.setAttribute('aria-label', 'Add link');
                    dot.addEventListener('click', ev => {
                        ev.stopPropagation();
                        openScopeLinkModal(channelId, channelName, fieldName, '');
                    });
                    wrap.appendChild(dot);
                    return wrap;
                }

                const a = document.createElement('a');
                a.href = link;
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
                a.className = 'text-decoration-none';
                a.title = link + ' — double-click to edit';
                a.setAttribute('aria-label', ariaLabel);
                const img = document.createElement('img');
                img.src = linkArrowSrc;
                img.alt = 'Link';
                img.className = 'ccmr-link-arrow';
                img.title = 'Link';
                a.appendChild(img);
                // Click opens the link in a new tab. Editing the link is done only
                // from the Edit column button (no pencil / double-click here).
                a.title = link;
                a.addEventListener('click', ev => {
                    ev.stopPropagation();
                    ev.preventDefault();
                    window.open(link, '_blank', 'noopener,noreferrer');
                });
                wrap.appendChild(a);
                return wrap;
            }

            function mLinkFormatter(cell) {
                return genericLinkFormatter(cell, 'm_link', 'text-primary', 'Open M link');
            }
            function hLinkFormatter(cell) {
                return genericLinkFormatter(cell, 'h_link', 'text-success', 'Open H link');
            }
            function rLinkFormatter(cell) {
                return genericLinkFormatter(cell, 'r_link', 'text-warning', 'Open R link');
            }

            // ---- CC checklist modal wiring ----
            const checklistFields = [
                'messages_resolved',
                'unresolved_messages_followup',
                'activity_documented',
            ];
            const checklistModalEl    = document.getElementById('ccmrChecklistModal');
            const checklistChannelEl  = document.getElementById('ccmrChecklistChannel');
            const checklistNotesEl    = document.getElementById('ccmr-chk-notes');
            const checklistErrorEl    = document.getElementById('ccmr-chk-error');
            const checklistSubmitBtn  = document.getElementById('ccmr-chk-submit');
            const checklistProgressEl = document.getElementById('ccmr-chk-progress');
            const checklistSnapWrapEl = document.getElementById('ccmr-chk-snap-wrap');
            const checklistSnapDropEl = document.getElementById('ccmr-chk-snap-drop');
            const checklistSnapListEl = document.getElementById('ccmr-chk-snap-list');
            const checklistSnapFileEl = document.getElementById('ccmr-chk-snap-file');
            const checklistSnapBrowseEl = document.getElementById('ccmr-chk-snap-browse');
            const CHK_SNAP_MAX = 3;
            const checklistSnaps = [];
            const checklistInputs     = checklistFields.map(f =>
                document.querySelector('#ccmrChecklistModal input[data-field="' + f + '"]'));
            let checklistCtx = null;
            let checklistInFlight = false;

            function updateChecklistProgress() {
                const total = checklistInputs.length;
                let checked = 0;
                checklistInputs.forEach(inp => {
                    if (inp && inp.checked) checked++;
                    if (inp) {
                        const li = inp.closest('li');
                        if (li) li.classList.toggle('is-checked', inp.checked);
                    }
                });
                if (checklistProgressEl) {
                    checklistProgressEl.textContent = checked + ' / ' + total + ' checked';
                }
                if (checklistSubmitBtn) {
                    checklistSubmitBtn.disabled = checked === 0;
                }
            }

            checklistInputs.forEach(inp => {
                if (inp) inp.addEventListener('change', updateChecklistProgress);
            });

            const checklistKindEl = document.getElementById('ccmrChecklistKind');
            // Spans inside each <label> that carry the visible item text —
            // swapped per kind so Messages and Returns can have completely
            // different wording while sharing one modal and one DB schema.
            const checklistLabelEls = Array.from(
                document.querySelectorAll('#ccmrChecklistModal [data-chk-idx]')
            ).sort((a, b) => Number(a.dataset.chkIdx) - Number(b.dataset.chkIdx));

            function applyChecklistLabels(kind) {
                const cfg = CHECKLIST_KINDS[kind] || CHECKLIST_KINDS.messages;
                const items = Array.isArray(cfg.items) ? cfg.items : [];
                checklistLabelEls.forEach((el, i) => {
                    const text = items[i] || '';
                    el.textContent = (i + 1) + '. ' + text;
                });
            }

            function renderChecklistSnaps() {
                if (!checklistSnapListEl) return;
                checklistSnapListEl.innerHTML = '';
                checklistSnaps.forEach((src, i) => {
                    const box = document.createElement('div');
                    box.className = 'ccmr-snap';
                    const img = document.createElement('img');
                    img.src = src;
                    img.title = 'Click to enlarge';
                    img.addEventListener('click', () => showImageFull(src));
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.title = 'Remove';
                    rm.textContent = '×';
                    rm.addEventListener('click', () => { checklistSnaps.splice(i, 1); renderChecklistSnaps(); });
                    box.appendChild(img);
                    box.appendChild(rm);
                    checklistSnapListEl.appendChild(box);
                });
            }

            function addChecklistSnapFiles(files) {
                const imgs = Array.from(files || []).filter(f => f && /^image\//.test(f.type));
                if (!imgs.length) return;
                const room = CHK_SNAP_MAX - checklistSnaps.length;
                if (room <= 0) {
                    if (checklistErrorEl) {
                        checklistErrorEl.textContent = 'You can attach up to ' + CHK_SNAP_MAX + ' screenshots.';
                        checklistErrorEl.classList.remove('d-none');
                    }
                    return;
                }
                imgs.slice(0, room).reduce((p, f) => p.then(() => shrinkImage(f).then(d => {
                    checklistSnaps.push(d);
                    renderChecklistSnaps();
                })), Promise.resolve())
                    .catch(() => {
                        if (checklistErrorEl) {
                            checklistErrorEl.textContent = 'Could not read that image.';
                            checklistErrorEl.classList.remove('d-none');
                        }
                    });
            }

            function openChecklistModal(channelId, channelName, kind) {
                if (!checklistModalEl || typeof bootstrap === 'undefined') return;
                const k = CHECKLIST_KINDS[kind] ? kind : 'messages';
                checklistCtx = { channelId, channelName, kind: k };
                if (checklistChannelEl) checklistChannelEl.textContent = channelName || '';
                // Swap title + per-item labels so the modal clearly shows
                // whether the agent is submitting the Messages or Returns
                // checklist. Icon, badge, and list structure stay shared.
                if (checklistKindEl) {
                    checklistKindEl.textContent = CHECKLIST_KINDS[k].titleLabel;
                }
                applyChecklistLabels(k);
                checklistInputs.forEach(inp => {
                    if (inp) inp.checked = false;
                });
                if (checklistNotesEl) checklistNotesEl.value = '';
                checklistSnaps.length = 0;
                renderChecklistSnaps();
                if (checklistSnapWrapEl) {
                    checklistSnapWrapEl.classList.toggle('d-none', k !== 'messages');
                }
                if (checklistErrorEl) {
                    checklistErrorEl.textContent = '';
                    checklistErrorEl.classList.add('d-none');
                }
                updateChecklistProgress();
                bootstrap.Modal.getOrCreateInstance(checklistModalEl).show();
            }

            function submitChecklist() {
                if (checklistInFlight || !checklistCtx) return;
                const k = CHECKLIST_KINDS[checklistCtx.kind] ? checklistCtx.kind : 'messages';
                const cfg = CHECKLIST_KINDS[k];
                const payload = { channel_id: checklistCtx.channelId };
                checklistInputs.forEach((inp, i) => {
                    payload[checklistFields[i]] = inp && inp.checked ? 1 : 0;
                });
                const notes = checklistNotesEl ? (checklistNotesEl.value || '').trim() : '';
                if (notes) payload.notes = notes;
                if (k === 'messages' && checklistSnaps.length) {
                    payload.screenshots = checklistSnaps.slice();
                }

                checklistInFlight = true;
                if (checklistSubmitBtn) checklistSubmitBtn.disabled = true;
                if (checklistErrorEl) {
                    checklistErrorEl.textContent = '';
                    checklistErrorEl.classList.add('d-none');
                }

                api(cfg.storeUrl, {
                    method: 'POST',
                    body: JSON.stringify(payload),
                }).then(resp => {
                    const row = window.__ccmrTable && window.__ccmrTable.getRows().find(r =>
                        r.getData().id === checklistCtx.channelId);
                    if (row && resp && resp.row) {
                        row.update({ [cfg.rowField]: resp.row });
                    }
                    if (checklistModalEl && typeof bootstrap !== 'undefined') {
                        bootstrap.Modal.getOrCreateInstance(checklistModalEl).hide();
                    }
                }).catch(e => {
                    const msg = (e && e.body && (e.body.message ||
                        (e.body.errors && JSON.stringify(e.body.errors)))) || 'Could not save checklist.';
                    if (checklistErrorEl) {
                        checklistErrorEl.textContent = msg;
                        checklistErrorEl.classList.remove('d-none');
                    }
                }).finally(() => {
                    checklistInFlight = false;
                    if (checklistSubmitBtn) checklistSubmitBtn.disabled = false;
                    updateChecklistProgress();
                });
            }
            if (checklistSubmitBtn) checklistSubmitBtn.addEventListener('click', submitChecklist);

            if (checklistSnapDropEl) {
                if (checklistSnapBrowseEl && checklistSnapFileEl) {
                    checklistSnapBrowseEl.addEventListener('click', () => checklistSnapFileEl.click());
                    checklistSnapFileEl.addEventListener('change', () => {
                        addChecklistSnapFiles(checklistSnapFileEl.files);
                        checklistSnapFileEl.value = '';
                    });
                }
                ['dragenter', 'dragover'].forEach(ev => checklistSnapDropEl.addEventListener(ev, e => {
                    e.preventDefault();
                    checklistSnapDropEl.classList.add('is-over');
                }));
                ['dragleave', 'drop'].forEach(ev => checklistSnapDropEl.addEventListener(ev, e => {
                    e.preventDefault();
                    checklistSnapDropEl.classList.remove('is-over');
                }));
                checklistSnapDropEl.addEventListener('drop', e => addChecklistSnapFiles(e.dataTransfer && e.dataTransfer.files));
            }
            document.addEventListener('paste', function (e) {
                if (!checklistModalEl || !checklistModalEl.classList.contains('show')) return;
                if (!checklistCtx || checklistCtx.kind !== 'messages') return;
                const items = (e.clipboardData && e.clipboardData.items) || [];
                const files = [];
                for (let i = 0; i < items.length; i++) {
                    if (items[i].kind === 'file' && /^image\//.test(items[i].type)) {
                        const f = items[i].getAsFile();
                        if (f) files.push(f);
                    }
                }
                if (!files.length) return;
                e.preventDefault();
                addChecklistSnapFiles(files);
            });

            // ---- History modal wiring ----
            const historyModalEl   = document.getElementById('ccmrHistoryModal');
            const historyChannelEl = document.getElementById('ccmrHistoryChannel');
            const historyBodyEl    = document.getElementById('ccmrHistoryBody');
            const historyEmptyEl   = document.getElementById('ccmrHistoryEmpty');
            const historyKindEl    = document.getElementById('ccmrHistoryKind');
            const historySnapThEl  = document.getElementById('ccmrHistorySnapTh');

            function fmtDateTime(iso) {
                if (!iso) return '—';
                const d = new Date(iso);
                if (isNaN(d.getTime())) return '—';
                const date = d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: '2-digit' });
                const time = d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit', hour12: true });
                return date + ' ' + time;
            }

            function fmtRelative(iso) {
                if (!iso) return '';
                const d = new Date(iso);
                if (isNaN(d.getTime())) return '';
                const diffSec = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
                if (diffSec < 60)     return diffSec + 's';
                if (diffSec < 3600)   return Math.floor(diffSec / 60) + 'm';
                if (diffSec < 86400)  return Math.floor(diffSec / 3600) + 'h';
                const days = Math.floor(diffSec / 86400);
                if (days < 30)        return days + 'd';
                if (days < 365)       return Math.floor(days / 30) + 'mo';
                return Math.floor(days / 365) + 'y';
            }

            function escHtml(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');
            }

            // Numbered <th> cells in the History modal — their `title`
            // tooltips are swapped per kind so hovering shows the right
            // item description for whichever workflow is being viewed.
            const historyThEls = Array.from(
                document.querySelectorAll('#ccmrHistoryModal [data-th-idx]')
            ).sort((a, b) => Number(a.dataset.thIdx) - Number(b.dataset.thIdx));

            function applyHistoryHeaderTooltips(kind) {
                const cfg = CHECKLIST_KINDS[kind] || CHECKLIST_KINDS.messages;
                const items = Array.isArray(cfg.items) ? cfg.items : [];
                historyThEls.forEach((th, i) => {
                    if (items[i]) th.setAttribute('title', items[i]);
                });
            }

            function openHistoryModal(channelId, channelName, kind) {
                if (!historyModalEl || typeof bootstrap === 'undefined') return;
                const k = CHECKLIST_KINDS[kind] ? kind : 'messages';
                const cfg = CHECKLIST_KINDS[k];
                if (historyKindEl)    historyKindEl.textContent = cfg.historyLabel;
                if (historyChannelEl) historyChannelEl.textContent = channelName || '';
                applyHistoryHeaderTooltips(k);
                const showSnaps = k === 'messages';
                if (historySnapThEl) historySnapThEl.classList.toggle('d-none', !showSnaps);
                const historyColspan = showSnaps ? 7 : 6;
                if (historyBodyEl)    historyBodyEl.innerHTML =
                    '<tr><td colspan="' + historyColspan + '" class="text-center text-muted py-3">Loading…</td></tr>';
                if (historyEmptyEl)   historyEmptyEl.classList.add('d-none');
                bootstrap.Modal.getOrCreateInstance(historyModalEl).show();

                const url = cfg.historyUrl + '?channel_id=' + encodeURIComponent(channelId) + '&limit=100';
                api(url, { method: 'GET' })
                    .then(resp => {
                        const rows = (resp && resp.rows) || [];
                        if (!rows.length) {
                            if (historyBodyEl) historyBodyEl.innerHTML = '';
                            if (historyEmptyEl) historyEmptyEl.classList.remove('d-none');
                            return;
                        }
                        if (historyEmptyEl) historyEmptyEl.classList.add('d-none');
                        const pill = b => b
                            ? '<span class="ccmr-check-pill is-yes">✓</span>'
                            : '<span class="ccmr-check-pill is-no">✕</span>';
                        if (historyBodyEl) {
                            historyBodyEl.innerHTML = rows.map(r => {
                                const snaps = Array.isArray(r.screenshots) ? r.screenshots : [];
                                const snapHtml = showSnaps
                                    ? ('<td>' + (snaps.length
                                        ? '<div class="ccmr-hist-snaps">' + snaps.map(u =>
                                            '<img src="' + escHtml(u) + '" data-full="' + escHtml(u) + '" alt="Screenshot" title="Click to enlarge">'
                                          ).join('') + '</div>'
                                        : '<span class="text-muted">—</span>') + '</td>')
                                    : '';
                                return (
                                    '<tr>' +
                                        '<td>' + escHtml(fmtDateTime(r.submitted_at)) + '</td>' +
                                        '<td>' + escHtml(r.user_name || '—') + '</td>' +
                                        '<td class="text-center">' + pill(r.messages_resolved) + '</td>' +
                                        '<td class="text-center">' + pill(r.unresolved_messages_followup) + '</td>' +
                                        '<td class="text-center">' + pill(r.activity_documented) + '</td>' +
                                        '<td>' + escHtml(r.notes || '') + '</td>' +
                                        snapHtml +
                                    '</tr>'
                                );
                            }).join('');
                            historyBodyEl.querySelectorAll('.ccmr-hist-snaps img').forEach(img => {
                                img.addEventListener('click', () => showImageFull(img.getAttribute('data-full') || img.src));
                            });
                        }
                    })
                    .catch(() => {
                        if (historyBodyEl) historyBodyEl.innerHTML =
                            '<tr><td colspan="' + historyColspan + '" class="text-center text-danger py-3">Could not load history.</td></tr>';
                    });
            }

            // ---- Status column formatter ----
            // The icon is green (✓) only when:
            //   - the most recent submission has ALL four boxes ticked, AND
            //   - the submission is still within the freshness window defined
            //     by the channel's "Next" value (in hours).
            // After `next_value` hours from the submission timestamp, the
            // icon automatically reverts to red (✕) — meaning "due again".
            // If Next is unset, a fully-ticked submission stays green forever
            // (no expiry).
            function isStatusFresh(latest, nextValue) {
                if (!latest) return false;
                const allChecked = latest.messages_resolved
                    && latest.unresolved_messages_followup && latest.activity_documented;
                if (!allChecked) return false;

                const hours = parseInt(nextValue, 10);
                if (!hours || isNaN(hours) || hours <= 0) {
                    return true;
                }
                if (!latest.submitted_at) return true;

                const submittedMs = new Date(latest.submitted_at).getTime();
                if (isNaN(submittedMs)) return true;

                const ageMs = Date.now() - submittedMs;
                return ageMs < hours * 3600 * 1000;
            }

            function statusCrossFormatter(cell, kind) {
                const k = CHECKLIST_KINDS[kind] ? kind : 'messages';
                const cfg = CHECKLIST_KINDS[k];
                const data = cell.getRow().getData() || {};
                const channelId = data.id;
                const channelName = data.channel || '';
                const latest = data[cfg.rowField];
                // Each kind reads its own Next field — Messages uses
                // next_value, Returns uses next_returns_value.
                const nextValue = data[cfg.nextField];

                const fresh = isStatusFresh(latest, nextValue);
                const kindWord = cfg.titleLabel;

                // Compose a richer tooltip explaining WHY the icon is the
                // colour it is — helpful for understanding the time-based
                // expiry without having to open the history modal.
                let tip;
                if (!latest) {
                    tip = 'Open ' + kindWord + ' checklist for ' + channelName + ' (no submissions yet)';
                } else if (fresh) {
                    tip = nextValue
                        ? kindWord + ': all items confirmed — fresh for ' + nextValue + 'h from last submission · click to submit again'
                        : kindWord + ': all items confirmed on last submission · click to submit again';
                } else {
                    const allChecked = latest.messages_resolved
                        && latest.unresolved_messages_followup && latest.activity_documented;
                    if (allChecked && nextValue) {
                        tip = kindWord + ': last submission expired (' + nextValue + 'h window passed) · click to re-submit';
                    } else {
                        tip = 'Open ' + kindWord + ' checklist for ' + channelName;
                    }
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ccmr-status-btn' + (fresh ? ' is-complete' : '');
                btn.title = tip;
                btn.setAttribute('aria-label', 'Open ' + kindWord + ' checklist');
                btn.innerHTML = fresh
                    ? '<i class="fa-solid fa-circle-check" aria-hidden="true"></i>'
                    : '<i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>';
                btn.addEventListener('click', ev => {
                    ev.stopPropagation();
                    openChecklistModal(channelId, channelName, k);
                });
                return btn;
            }

            // Thin per-kind wrappers so Tabulator's `(cell)`-only formatter
            // signature can route to the kind-aware implementation above.
            function messagesStatusFormatter(cell) { return statusCrossFormatter(cell, 'messages'); }
            function returnsStatusFormatter(cell)  { return statusCrossFormatter(cell, 'returns'); }

            // ---- "Next" column shared helpers ----
            // The two "Next" columns (Messages-side `Next` and Returns-side
            // `R Next`) share the same dropdown values, the same edit gate,
            // and the same save flow — only the endpoint URL and the row
            // field they update differ. Factored out so both columns stay
            // in lock-step automatically.
            const NEXT_EDITOR_PARAMS = {
                values: {
                    '':  '— (clear)',
                    '1': '1',
                    '2': '2',
                    '3': '3',
                    '4': '4',
                    '5': '5',
                    '6': '6',
                    '7': '7',
                    '8': '8',
                    '9': '9',
                },
                autocomplete: false,
                clearable: false,
                placeholderEmpty: 'Select 1–9',
            };

            function makeNextCellEditedHandler(saveUrl, rowFieldName) {
                return function (cell) {
                    if (!canEditNext) return;
                    const data = cell.getRow().getData();
                    const raw = cell.getValue();
                    const next = (raw === '' || raw === null || raw === undefined)
                        ? null
                        : parseInt(raw, 10);
                    const payload = { channel_id: data.id };
                    if (next !== null && !isNaN(next)) payload.next_value = next;

                    api(saveUrl, {
                        method: 'POST',
                        body: JSON.stringify(payload),
                    }).then(resp => {
                        const newVal = resp && resp.row && resp.row.next_value !== undefined
                            ? resp.row.next_value
                            : (next ?? null);
                        cell.getRow().update({ [rowFieldName]: newVal });
                    }).catch(e => {
                        cell.restoreOldValue();
                        const msg = (e && e.body && (e.body.message ||
                            (e.body.errors && JSON.stringify(e.body.errors))))
                            || 'Could not save Next value.';
                        if (typeof window.alert === 'function') {
                            window.alert(msg);
                        }
                    });
                };
            }

            // ---- "Next" column formatter ----
            // Renders the saved 1..9 value as a small amber pill, or "—" when
            // unset. Tabulator's edit lifecycle handles the actual dropdown.
            function nextValueFormatter(cell) {
                const v = cell.getValue();
                const wrap = document.createElement('span');
                if (v === null || v === undefined || v === '') {
                    wrap.className = 'ccmr-next-pill is-empty';
                    wrap.textContent = '—';
                    wrap.title = canEditNext
                        ? 'Click to set priority (1–9)'
                        : 'Only mgr-operations@5core.com can set this';
                } else {
                    wrap.className = 'ccmr-next-pill';
                    wrap.textContent = String(v).padStart(2, '0');
                    wrap.title = canEditNext
                        ? 'Click to change (1–9). 00 / blank clears.'
                        : 'Set by manager — read-only';
                }
                return wrap;
            }

            function historyCellFormatter(cell, kind) {
                const k = CHECKLIST_KINDS[kind] ? kind : 'messages';
                const cfg = CHECKLIST_KINDS[k];
                const data = cell.getRow().getData() || {};
                const channelId = data.id;
                const channelName = data.channel || '';
                const latest = data[cfg.rowField];

                const wrap = document.createElement('div');
                wrap.className = 'ccmr-history-cell';

                if (!latest) {
                    wrap.classList.add('is-empty');
                    wrap.textContent = 'No submissions yet';
                    return wrap;
                }

                const linkEl = document.createElement('a');
                linkEl.className = 'ccmr-history-link';
                linkEl.href = 'javascript:void(0)';
                linkEl.title = 'View full ' + cfg.historyLabel + ' history';
                linkEl.setAttribute('aria-label', 'View full ' + cfg.historyLabel + ' history');
                linkEl.innerHTML = '<i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>';
                linkEl.addEventListener('click', ev => {
                    ev.stopPropagation();
                    openHistoryModal(channelId, channelName, k);
                });
                wrap.appendChild(linkEl);

                const userEl = document.createElement('span');
                userEl.className = 'h-user';
                userEl.textContent = String(latest.user_name || '').trim().split(/\s+/)[0] || '—'; // first name only
                if (latest.user_name) userEl.title = latest.user_name;
                wrap.appendChild(userEl);

                const timeEl = document.createElement('span');
                timeEl.className = 'h-time';
                // Compact relative time (e.g. "5m", "2h", "3d"). Full date is
                // available as a tooltip and the History modal still shows
                // the absolute date + time.
                timeEl.textContent = fmtRelative(latest.submitted_at);
                if (latest.submitted_at) {
                    timeEl.title = fmtDateTime(latest.submitted_at);
                }
                wrap.appendChild(timeEl);

                return wrap;
            }

            function messagesHistoryFormatter(cell) { return historyCellFormatter(cell, 'messages'); }
            function returnsHistoryFormatter(cell)  { return historyCellFormatter(cell, 'returns'); }

            // ---- TAT column formatter ----
            // Renders off-hours-minutes (server-computed) as hours only
            // when >= 1h ("15h"), or minutes only when under 1h ("36m").
            // Null / no prior submission renders a muted dash.
            function fmtMinutesAsTat(n) {
                if (n === null || n === undefined) return null;
                const m = Math.max(0, parseInt(n, 10));
                if (!isFinite(m)) return null;
                if (m < 60) return m + 'm';
                return Math.floor(m / 60) + 'h';
            }

            function makeTatCellFormatter(kindLabel) {
                return function (cell) {
                    const v = cell.getValue();
                    const display = fmtMinutesAsTat(v);
                    const wrap = document.createElement('span');
                    if (display === null) {
                        wrap.className = 'ccmr-tat-pill is-empty';
                        wrap.textContent = '—';
                        wrap.title = 'Needs at least two ' + kindLabel + ' submissions to compute a TAT';
                    } else {
                        wrap.className = 'ccmr-tat-pill';
                        wrap.textContent = display;
                        wrap.title = v + ' off-hour minutes between the last two ' + kindLabel
                            + ' submissions (working window 06:00–18:00 excluded)';
                    }
                    return wrap;
                };
            }
            const tatCellFormatter        = makeTatCellFormatter('Messages');
            const returnsTatCellFormatter = makeTatCellFormatter('Returns');

            // ---- Row "Edit" modal (M link + Next) ----
            const editModalEl   = document.getElementById('ccmrEditModal');
            const editChannelEl = document.getElementById('ccmr-edit-channel');
            const editMLinkEl   = document.getElementById('ccmr-edit-mlink');
            const editNextEl    = document.getElementById('ccmr-edit-next');
            const editNextNote  = document.getElementById('ccmr-edit-next-note');
            const editErrorEl   = document.getElementById('ccmr-edit-error');
            const editSaveBtn   = document.getElementById('ccmr-edit-save');
            const urlPendingManualSave = @json(route('customer.care.cc.messages.returns.pending.manual'));
            let editCtx = null;

            function openRowEditModal(rowData) {
                if (!editModalEl || typeof bootstrap === 'undefined' || !rowData || rowData.id == null) return;
                // A live API count is never overridden by hand; manual entry is for marketplaces
                // without a (working) message API.
                // The manual "Messages pending" field was removed from this modal.
                const pendingEditable = false;
                editCtx = {
                    id: rowData.id,
                    m_link: rowData.m_link ? String(rowData.m_link) : '',
                    next: (rowData.next_value === 0 || rowData.next_value) ? String(rowData.next_value) : '',
                    pending: (rowData.pending_manual === 0 || rowData.pending_manual) ? String(rowData.pending_manual) : '',
                    pendingEditable: pendingEditable,
                };
                editChannelEl.textContent = rowData.channel || '';
                editMLinkEl.value = editCtx.m_link;
                editNextEl.value = editCtx.next;
                editNextEl.disabled = !canEditNext;
                editNextNote.classList.toggle('d-none', !!canEditNext);
                editErrorEl.textContent = '';
                editErrorEl.classList.add('d-none');
                editSaveBtn.disabled = false;
                bootstrap.Modal.getOrCreateInstance(editModalEl).show();
            }

            function saveRowEdit() {
                if (!editCtx || editSaveBtn.disabled) return;
                const ctx = editCtx;
                const newLink = (editMLinkEl.value || '').trim();
                const newNext = editNextEl.value;
                const jobs = [];

                if (newLink !== ctx.m_link) {
                    jobs.push(saveScopeLink(ctx.id, 'm_link', newLink).then(resp => {
                        const val = (resp && Object.prototype.hasOwnProperty.call(resp, 'value')) ? (resp.value || '') : newLink;
                        // M link is shared by every channel row (same as the inline pencil).
                        window.__ccmrTable.getRows().forEach(r => r.update({ m_link: val || null }));
                    }));
                }
                if (canEditNext && newNext !== ctx.next) {
                    const payload = { channel_id: ctx.id };
                    if (newNext !== '') payload.next_value = parseInt(newNext, 10);
                    jobs.push(api(urlNextValueSave, { method: 'POST', body: JSON.stringify(payload) }).then(resp => {
                        const val = resp && resp.row && resp.row.next_value !== undefined
                            ? resp.row.next_value
                            : (newNext === '' ? null : parseInt(newNext, 10));
                        window.__ccmrTable.getRows().forEach(r => {
                            if (channelIdsMatch(r.getData().id, ctx.id)) r.update({ next_value: val });
                        });
                    }));
                }
                const newPending = '';
                if (ctx.pendingEditable && newPending !== ctx.pending) {
                    const count = newPending === '' ? null : Math.max(0, parseInt(newPending, 10) || 0);
                    jobs.push(api(urlPendingManualSave, {
                        method: 'POST',
                        body: JSON.stringify({ channel_id: ctx.id, count }),
                    }).then(resp => {
                        const r = (resp && resp.row) || {};
                        const manual = (r.manual_count === 0 || r.manual_count) ? Number(r.manual_count) : null;
                        window.__ccmrTable.getRows().forEach(row => {
                            if (!channelIdsMatch(row.getData().id, ctx.id)) return;
                            row.update({
                                pending_manual: manual,
                                pending_origin: manual !== null ? 'manual' : 'none',
                            });
                        });
                        refreshPendingTotalBadge();
                    }));
                }
                if (!jobs.length) {
                    bootstrap.Modal.getOrCreateInstance(editModalEl).hide();
                    return;
                }

                editSaveBtn.disabled = true;
                Promise.all(jobs).then(() => {
                    bootstrap.Modal.getOrCreateInstance(editModalEl).hide();
                }).catch(e => {
                    const msg = (e && e.body && (e.body.message ||
                        (e.body.errors && JSON.stringify(e.body.errors)))) || 'Could not save changes.';
                    editErrorEl.textContent = msg;
                    editErrorEl.classList.remove('d-none');
                    editSaveBtn.disabled = false;
                });
            }
            if (editSaveBtn) editSaveBtn.addEventListener('click', saveRowEdit);

            // ---- Build table data + columns ----
            const tableData = channelsWithLogo.map(row => ({
                id:                       row.id != null ? row.id : null,
                channel:                  row.channel || '',
                logo:                     row.logo    || null,
                type:                     row.type    || null,
                m_link:                   row.m_link  || null,
                h_link:                   row.h_link  || null,
                r_link:                   row.r_link  || null,
                latest_checklist:         row.latest_checklist         || null,
                latest_returns_checklist: row.latest_returns_checklist || null,
                next_value:               (row.next_value === 0 || row.next_value) ? row.next_value : null,
                next_returns_value:       (row.next_returns_value === 0 || row.next_returns_value) ? row.next_returns_value : null,
                tat_minutes:              (row.tat_minutes === 0 || row.tat_minutes) ? row.tat_minutes : null,
                tat_returns_minutes:      (row.tat_returns_minutes === 0 || row.tat_returns_minutes) ? row.tat_returns_minutes : null,
                l30_orders:               (row.l30_orders === 0 || row.l30_orders) ? Number(row.l30_orders) : null,
                pending_count:            Number(row.pending_count || 0),
                pending_origin:           row.pending_origin || 'none',
                pending_manual:           (row.pending_manual === 0 || row.pending_manual) ? Number(row.pending_manual) : null,
                pending_status:           row.pending_status || '',
                pending_source:           row.pending_source || '',
                pending_note:             row.pending_note || '',
                pending_fetched_at:       row.pending_fetched_at || null,
            }));

            // ---- Senior audit (Audit + Audit History columns) ----
            const urlAuditMeta    = @json(route('customer.care.cc.messages.returns.audit.meta'));
            const urlAuditStore   = @json(route('customer.care.cc.messages.returns.audit.store'));
            const urlAuditHistory = @json(route('customer.care.cc.messages.returns.audit.history'));
            const urlAuditCheckpoint = @json(route('customer.care.cc.messages.returns.audit.checkpoint.add'));
            const auditState = { loaded: false, canAudit: false, checkpoints: [], labels: {}, executives: [], latest: {}, totals: {} };
            const auditModalEl   = document.getElementById('ccmrAuditModal');
            const auditListEl    = document.getElementById('ccmrAuditList');
            const auditExecEl    = document.getElementById('ccmrAuditExec');
            const auditCountEl   = document.getElementById('ccmrAuditCount');
            const auditRemarkEl  = document.getElementById('ccmrAuditRemark');
            const auditErrorEl   = document.getElementById('ccmrAuditError');
            const auditSummaryEl = document.getElementById('ccmrAuditSummary');
            const auditSubmitEl  = document.getElementById('ccmrAuditSubmit');
            const auditNoAccessEl = document.getElementById('ccmrAuditNoAccess');
            const auditHistModalEl = document.getElementById('ccmrAuditHistoryModal');
            let auditCtx = null;

            // ---- Snapshots: paste a Snipping Tool capture (Ctrl+V), drop an image, or browse ----
            const SNAP_MAX = 5;
            const auditSnaps = []; // data URLs (JPEG, shrunk)
            const snapListEl = document.getElementById('ccmrSnapList');
            const snapDropEl = document.getElementById('ccmrSnapDrop');
            const snapFileEl = document.getElementById('ccmrSnapFile');

            function showImageFull(src) {
                const o = document.createElement('div');
                o.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;cursor:zoom-out;padding:20px';
                o.innerHTML = '<img src="' + src + '" style="max-width:100%;max-height:100%;border-radius:8px;background:#fff">';
                o.addEventListener('click', () => o.remove());
                document.body.appendChild(o);
            }

            function renderSnaps() {
                if (!snapListEl) return;
                snapListEl.innerHTML = '';
                auditSnaps.forEach((src, i) => {
                    const box = document.createElement('div');
                    box.className = 'ccmr-snap';
                    const img = document.createElement('img');
                    img.src = src;
                    img.title = 'Click to enlarge';
                    img.addEventListener('click', () => showImageFull(src));
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.title = 'Remove';
                    rm.textContent = '×';
                    rm.addEventListener('click', () => { auditSnaps.splice(i, 1); renderSnaps(); });
                    box.appendChild(img);
                    box.appendChild(rm);
                    snapListEl.appendChild(box);
                });
            }

            // Shrink to max 1600px wide and a JPEG under ~300 KB so the save stays small and fast.
            function shrinkImage(file) {
                return new Promise((resolve, reject) => {
                    const url = URL.createObjectURL(file);
                    const img = new Image();
                    img.onload = function () {
                        let w = img.naturalWidth, h = img.naturalHeight;
                        let scale = Math.min(1, 1600 / w);
                        let quality = 0.85, out = '';
                        for (let i = 0; i < 6; i++) {
                            const c = document.createElement('canvas');
                            c.width = Math.max(1, Math.round(w * scale));
                            c.height = Math.max(1, Math.round(h * scale));
                            const ctx = c.getContext('2d');
                            ctx.fillStyle = '#fff';
                            ctx.fillRect(0, 0, c.width, c.height);
                            ctx.drawImage(img, 0, 0, c.width, c.height);
                            out = c.toDataURL('image/jpeg', quality);
                            if (out.length * 0.75 <= 300 * 1024) break;
                            quality = Math.max(0.6, quality - 0.1);
                            scale *= 0.8;
                        }
                        URL.revokeObjectURL(url);
                        resolve(out);
                    };
                    img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('bad image')); };
                    img.src = url;
                });
            }

            function addSnapFiles(files) {
                const imgs = Array.from(files || []).filter(f => f && /^image\//.test(f.type));
                if (!imgs.length) return;
                const room = SNAP_MAX - auditSnaps.length;
                if (room <= 0) {
                    auditErrorEl.textContent = 'You can attach up to ' + SNAP_MAX + ' snapshots.';
                    auditErrorEl.classList.remove('d-none');
                    return;
                }
                imgs.slice(0, room).reduce((p, f) => p.then(() => shrinkImage(f).then(d => { auditSnaps.push(d); renderSnaps(); })), Promise.resolve())
                    .catch(() => { auditErrorEl.textContent = 'Could not read that image.'; auditErrorEl.classList.remove('d-none'); });
            }

            if (snapDropEl) {
                document.getElementById('ccmrSnapBrowse').addEventListener('click', () => snapFileEl.click());
                snapFileEl.addEventListener('change', () => { addSnapFiles(snapFileEl.files); snapFileEl.value = ''; });
                ['dragenter', 'dragover'].forEach(ev => snapDropEl.addEventListener(ev, e => { e.preventDefault(); snapDropEl.classList.add('is-over'); }));
                ['dragleave', 'drop'].forEach(ev => snapDropEl.addEventListener(ev, e => { e.preventDefault(); snapDropEl.classList.remove('is-over'); }));
                snapDropEl.addEventListener('drop', e => addSnapFiles(e.dataTransfer && e.dataTransfer.files));
            }
            // Ctrl+V anywhere on the open audit sheet: only image clipboards are taken, plain-text paste still works.
            document.addEventListener('paste', function (e) {
                if (!auditModalEl || !auditModalEl.classList.contains('show') || !auditState.canAudit) return;
                const items = (e.clipboardData && e.clipboardData.items) || [];
                const files = [];
                for (let i = 0; i < items.length; i++) {
                    if (items[i].kind === 'file' && /^image\//.test(items[i].type)) {
                        const f = items[i].getAsFile();
                        if (f) files.push(f);
                    }
                }
                if (!files.length) return;
                e.preventDefault();
                addSnapFiles(files);
            });

            function auditScoreClass(score) {
                return score === null || score === undefined ? '' : (score > 90 ? 'is-good' : (score >= 80 ? 'is-mid' : 'is-bad')); // >90 green, 80-90 mustard, <80 red
            }
            function auditScoreHtml(score) {
                if (score === null || score === undefined) return '<span class="text-muted">—</span>';
                return '<span class="ccmr-audit-score ' + auditScoreClass(score) + '">' + score + '%</span>';
            }
            function auditEsc(s) {
                return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }

            function loadAuditMeta() {
                api(urlAuditMeta).then(res => {
                    auditState.loaded = true;
                    auditState.canAudit = !!res.can_audit;
                    auditState.checkpoints = res.checkpoints || [];
                    auditState.labels = res.labels || {};
                    auditState.executives = res.executives || [];
                    auditState.latest = res.latest || {};
                    auditState.totals = res.totals || {};
                    auditExecEl.innerHTML = '<option value="">— Select executive —</option>'
                        + auditState.executives.map(u => '<option value="' + u.id + '">' + auditEsc(u.name) + '</option>').join('');
                    window.__ccmrTable.getRows().forEach(r => r.reformat());
                }).catch(() => { /* columns just show "No audits yet" */ });
            }

            function auditTally() {
                let pass = 0, fail = 0, na = 0, open = 0;
                auditListEl.querySelectorAll('li').forEach(li => {
                    const v = li.getAttribute('data-value');
                    if (v === 'pass') pass++; else if (v === 'fail') fail++; else if (v === 'na') na++; else open++;
                });
                const score = (pass + fail) > 0 ? Math.round(pass / (pass + fail) * 100) : null;
                auditSummaryEl.textContent = '✅ ' + pass + ' · ❌ ' + fail + ' · 🤷 ' + na
                    + (open ? ' · ⏳ ' + open + ' left' : '');
                const bar = document.getElementById('ccmrAuditBar');
                const scoreEl = document.getElementById('ccmrAuditScore');
                const vibeEl = document.getElementById('ccmrAuditVibe');
                // Points: Pass = 1, Fail = 0, N/A not counted.
                const ptsEl = document.getElementById('ccmrAuditPts');
                const maxEl = document.getElementById('ccmrAuditMax');
                if (ptsEl) ptsEl.textContent = pass;
                if (maxEl) maxEl.textContent = pass + fail;
                if (bar) bar.style.width = (score === null ? 0 : score) + '%';
                if (scoreEl) scoreEl.textContent = score === null ? '—' : score + '%';
                if (vibeEl) {
                    vibeEl.textContent = score === null ? 'mark the check points to see the vibe'
                        : (score >= 90 ? 'immaculate vibes ✨' : (score >= 80 ? 'lowkey solid 👌' : (score >= 50 ? 'mid… needs work 😬' : 'rough one, big fixes needed 🚨')));
                }
            }

            // (Re)draw the check point cards, keeping whatever was already marked.
            function renderAuditList() {
                const kept = {};
                auditListEl.querySelectorAll('li').forEach(li => { kept[li.getAttribute('data-key')] = li.getAttribute('data-value') || ''; });
                auditListEl.innerHTML = auditState.checkpoints.map((cp, i) => {
                    const v = kept[cp.key] || '';
                    return '<li data-key="' + auditEsc(cp.key) + '" data-value="' + v + '" class="' + (v ? 'is-' + v : '') + '">'
                        + '<div class="ccmr-audit-label"><span class="t">' + (i + 1) + '. ' + auditEsc(cp.label) + '</span>'
                        + (cp.custom ? '<span class="ccmr-cp-new">NEW</span>'
                            + (auditState.canAudit ? '<button type="button" class="ccmr-cp-x" data-remove="' + auditEsc(cp.key) + '" title="Remove this check point">&times;</button>' : '') : '')
                        + '</div>'
                        + '<div class="ccmr-seg">'
                        + '<button type="button" data-v="pass" class="' + (v === 'pass' ? 'on' : '') + '">✅ Pass +1</button>'
                        + '<button type="button" data-v="fail" class="' + (v === 'fail' ? 'on' : '') + '">❌ Fail 0</button>'
                        + '<button type="button" data-v="na" class="' + (v === 'na' ? 'on' : '') + '">🤷 N/A</button>'
                        + '</div></li>';
                }).join('');
                auditTally();
            }

            function openAuditModal(rowData) {
                if (!auditModalEl || typeof bootstrap === 'undefined' || !rowData || rowData.id == null) return;
                if (!auditState.loaded) { loadAuditMeta(); }
                auditCtx = { id: rowData.id, channel: rowData.channel || '' };
                document.getElementById('ccmrAuditChannel').textContent = rowData.channel || '';
                auditListEl.innerHTML = '';
                renderAuditList();
                document.getElementById('ccmrAuditAddBox').classList.add('d-none');
                document.getElementById('ccmrAuditAddBtn').classList.toggle('d-none', !auditState.canAudit);
                auditExecEl.value = '';
                auditCountEl.value = '';
                auditRemarkEl.value = '';
                auditSnaps.length = 0;
                renderSnaps();
                auditErrorEl.classList.add('d-none');
                auditNoAccessEl.classList.toggle('d-none', auditState.canAudit);
                auditSubmitEl.disabled = !auditState.canAudit;
                auditTally();
                bootstrap.Modal.getOrCreateInstance(auditModalEl).show();
            }

            if (auditListEl) {
                auditListEl.addEventListener('click', function (e) {
                    const rm = e.target.closest('button[data-remove]');
                    if (rm) {
                        if (!auditState.canAudit || !confirm('Remove this check point for everyone? Old audits keep it.')) return;
                        const key = rm.getAttribute('data-remove');
                        api(urlAuditCheckpoint + '/' + encodeURIComponent(key.replace(/^c/, '')) + '/remove', { method: 'POST', body: JSON.stringify({}) })
                            .then(() => {
                                auditState.checkpoints = auditState.checkpoints.filter(c => c.key !== key);
                                renderAuditList();
                            })
                            .catch(() => { auditErrorEl.textContent = 'Could not remove the check point.'; auditErrorEl.classList.remove('d-none'); });
                        return;
                    }
                    const btn = e.target.closest('button[data-v]');
                    if (!btn || !auditState.canAudit) return;
                    const li = btn.closest('li');
                    const v = btn.getAttribute('data-v');
                    li.setAttribute('data-value', v);
                    li.classList.remove('is-pass', 'is-fail', 'is-na');
                    li.classList.add('is-' + v);
                    li.querySelectorAll('button[data-v]').forEach(b => b.classList.toggle('on', b === btn));
                    auditTally();
                });
            }

            // "＋ add check point": saved for everyone, available in every future audit.
            (function wireAddCheckpoint() {
                const addBtn = document.getElementById('ccmrAuditAddBtn');
                const box = document.getElementById('ccmrAuditAddBox');
                const input = document.getElementById('ccmrAuditAddInput');
                const save = document.getElementById('ccmrAuditAddSave');
                const cancel = document.getElementById('ccmrAuditAddCancel');
                const err = document.getElementById('ccmrAuditAddError');
                if (!addBtn) return;
                addBtn.addEventListener('click', () => { box.classList.remove('d-none'); err.classList.add('d-none'); input.value = ''; input.focus(); });
                cancel.addEventListener('click', () => box.classList.add('d-none'));
                function doAdd() {
                    const label = (input.value || '').trim();
                    if (label.length < 3) { err.textContent = 'Write at least 3 characters.'; err.classList.remove('d-none'); return; }
                    save.disabled = true;
                    api(urlAuditCheckpoint, { method: 'POST', body: JSON.stringify({ label: label }) }).then(res => {
                        auditState.checkpoints.push(res.checkpoint);
                        auditState.labels[res.checkpoint.key] = res.checkpoint.label;
                        box.classList.add('d-none');
                        renderAuditList();
                        const last = auditListEl.lastElementChild;
                        if (last) last.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }).catch(e => {
                        const b = (e && e.body) || {};
                        err.textContent = b.message || (b.errors && b.errors.label && b.errors.label[0]) || 'Could not add the check point.';
                        err.classList.remove('d-none');
                    }).finally(() => { save.disabled = false; });
                }
                save.addEventListener('click', doAdd);
                input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); doAdd(); } });
            })();

            function submitAudit() {
                if (!auditCtx || auditSubmitEl.disabled) return;
                const checks = {};
                let open = 0, fail = 0;
                auditListEl.querySelectorAll('li').forEach(li => {
                    const v = li.getAttribute('data-value');
                    if (!v) open++; else checks[li.getAttribute('data-key')] = v;
                    if (v === 'fail') fail++;
                });
                const showErr = m => { auditErrorEl.textContent = m; auditErrorEl.classList.remove('d-none'); };
                if (open) { showErr('Mark every check point as Pass, Fail or N/A (' + open + ' left).'); return; }
                const remark = (auditRemarkEl.value || '').trim();
                if (fail && !remark) { showErr('Add a remark explaining the failed check point(s).'); return; }
                auditErrorEl.classList.add('d-none');
                auditSubmitEl.disabled = true;
                const count = (auditCountEl.value || '').trim();
                api(urlAuditStore, {
                    method: 'POST',
                    body: JSON.stringify({
                        channel_id: auditCtx.id,
                        executive_user_id: auditExecEl.value || null,
                        messages_checked: count === '' ? null : parseInt(count, 10),
                        checks: checks,
                        remark: remark,
                        snapshots: auditSnaps.slice(),
                    }),
                }).then(res => {
                    auditState.latest[auditCtx.id] = res.row;
                    auditState.totals[auditCtx.id] = res.total;
                    window.__ccmrTable.getRows().forEach(r => {
                        if (channelIdsMatch(r.getData().id, auditCtx.id)) r.reformat();
                    });
                    bootstrap.Modal.getOrCreateInstance(auditModalEl).hide();
                }).catch(e => {
                    const b = (e && e.body) || {};
                    showErr(e && e.status === 413
                        ? 'The snapshots are too large for the server. Remove one or use smaller snips.'
                        : (b.message || (b.errors && JSON.stringify(b.errors)) || 'Could not save the audit.'));
                }).finally(() => { auditSubmitEl.disabled = !auditState.canAudit; });
            }
            if (auditSubmitEl) auditSubmitEl.addEventListener('click', submitAudit);
            const auditHistBodyEl = document.getElementById('ccmrAuditHistoryBody');
            if (auditHistBodyEl) {
                auditHistBodyEl.addEventListener('click', function (e) {
                    const img = e.target.closest('img[data-full]');
                    if (img) showImageFull(img.getAttribute('data-full'));
                });
            }

            function openAuditHistory(rowData) {
                if (!auditHistModalEl || typeof bootstrap === 'undefined' || !rowData || rowData.id == null) return;
                const bodyEl = document.getElementById('ccmrAuditHistoryBody');
                const emptyEl = document.getElementById('ccmrAuditHistoryEmpty');
                document.getElementById('ccmrAuditHistoryChannel').textContent = rowData.channel || '';
                bodyEl.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">Loading…</td></tr>';
                emptyEl.classList.add('d-none');
                bootstrap.Modal.getOrCreateInstance(auditHistModalEl).show();
                const labels = Object.assign({}, auditState.labels || {});
                auditState.checkpoints.forEach(cp => { labels[cp.key] = cp.label; });
                api(urlAuditHistory + '?channel_id=' + encodeURIComponent(rowData.id)).then(res => {
                    const rows = (res && res.rows) || [];
                    if (!rows.length) { bodyEl.innerHTML = ''; emptyEl.classList.remove('d-none'); return; }
                    bodyEl.innerHTML = rows.map(r => {
                        const cps = Object.keys(r.checks || {}).map(k => {
                            const v = r.checks[k];
                            const mark = v === 'pass' ? '✔' : (v === 'fail' ? '✖' : '–');
                            return '<div class="is-' + v + '"><span class="' + 'is-' + v + '">' + mark + '</span> '
                                + '<span style="font-weight:400;color:#374151">' + auditEsc(labels[k] || k) + '</span></div>';
                        }).join('');
                        return '<tr>'
                            + '<td>' + auditEsc(fmtDateTime(r.audited_at)) + '</td>'
                            + '<td>' + auditEsc(r.auditor_name || '—') + '</td>'
                            + '<td>' + auditEsc(r.executive_name || '—') + '</td>'
                            + '<td class="text-center">' + (r.messages_checked === null ? '—' : auditEsc(r.messages_checked)) + '</td>'
                            + '<td class="text-center">' + auditScoreHtml(r.score)
                            + '<div class="fw-semibold" style="font-size:11px">' + r.pass_count + ' / ' + (r.pass_count + r.fail_count) + ' pts</div>'
                            + '<div class="text-muted" style="font-size:10px">' + r.pass_count + 'P · ' + r.fail_count + 'F · ' + r.na_count + 'NA</div></td>'
                            + '<td class="ccmr-audit-cp">' + cps + '</td>'
                            + '<td style="white-space:pre-wrap;min-width:160px">' + (r.remark ? auditEsc(r.remark) : '<span class="text-muted">—</span>')
                            + ((r.snapshots || []).length
                                ? '<div class="ccmr-hist-snaps">' + r.snapshots.map(u => '<img src="' + auditEsc(u) + '" data-full="' + auditEsc(u) + '" alt="Snapshot" title="Click to enlarge">').join('') + '</div>'
                                : '')
                            + '</td>'
                            + '</tr>';
                    }).join('');
                }).catch(() => {
                    bodyEl.innerHTML = '<tr><td colspan="7" class="text-center text-danger py-3">Could not load the audit history.</td></tr>';
                });
            }

            function auditHistoryFormatter(cell) {
                const d = cell.getRow().getData() || {};
                const last = auditState.latest[d.id] || auditState.latest[String(d.id)];
                const total = auditState.totals[d.id] || 0;
                if (!last) {
                    return '<span class="text-muted small">No audits yet</span>';
                }
                // Re-audit due: the last audit is 84 hours old or more.
                const ageHrs = (Date.now() - new Date(last.audited_at).getTime()) / 36e5;
                const reAudit = isFinite(ageHrs) && ageHrs >= 84
                    ? '<i class="fa-solid fa-triangle-exclamation" style="color:#f5b400;font-size:15px" title="Re-audit due — last audit was ' + auditEsc(fmtRelative(last.audited_at)) + ' ago (due after 84 hrs)"></i>'
                    : '';
                return '<div class="d-flex align-items-center gap-2" title="Latest audit — click the magnifier for the full history">'
                    + reAudit
                    + auditScoreHtml(last.score)
                    + '<span class="small text-truncate" style="max-width:150px">'
                    + auditEsc(last.executive_name || '—') + ' · by ' + auditEsc(last.auditor_name || '—')
                    + ' · ' + auditEsc(fmtRelative(last.audited_at))
                    + (total > 1 ? ' · ' + total + ' audits' : '') + '</span>'
                    + '<button type="button" class="btn btn-sm btn-link p-0 ccmr-audit-hist-btn" title="Audit history"><i class="fa-solid fa-magnifying-glass"></i></button>'
                    + '</div>';
            }

            window.__ccmrTable = new Tabulator('#ccMessagesReturnsTable', {
                data: tableData,
                layout: 'fitColumns',
                rowHeight: 52,
                // Red Status rows on top, oldest first.
                initialSort: [{ column: 'latest_checklist', dir: 'asc' }],
                pagination: 'local',
                paginationSize: 25,
                paginationSizeSelector: [10, 25, 50, 100],
                placeholder: 'No channels found in Channel Master.',
                columns: [
                    {
                        title: 'IMG',
                        field: 'logo',
                        width: 60,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        formatter: function (cell) {
                            const logo = cell.getValue();
                            const channel = (cell.getRow().getData().channel || '').toString();
                            if (!logo) {
                                return `<span class="channel-logo-placeholder" title="No logo">
                                            <i class="fas fa-image"></i>
                                        </span>`;
                            }
                            const safeChannel = channel.replace(/"/g, '&quot;');
                            const url = `/storage/${logo}`;
                            return `<img src="${url}" alt="${safeChannel}" class="channel-logo-thumb no-img-hover" data-no-img-hover
                                         onerror="this.outerHTML='<span class=&quot;channel-logo-placeholder&quot;><i class=&quot;fas fa-image&quot;></i></span>'"/>`;
                        },
                    },
                    {
                        title: 'Type',
                        field: 'type',
                        width: 78,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: true,
                        headerFilter: 'list',
                        headerFilterParams: {
                            values: { '': 'All', 'B2C': 'B2C', 'B2B': 'B2B', 'C2C': 'C2C', 'Dropship': 'DS', 'Wholesale': 'WS' },
                            clearable: true,
                        },
                        headerFilterFunc: '=',
                        headerTooltip: 'Channel type from Channel Master (B2C, B2B, C2C, DS, Wholesale)',
                        formatter: function (cell) {
                            const type = (cell.getValue() || '').toString().trim();
                            if (!type) return '<span style="color:#adb5bd;">-</span>';
                            const slug = type.toLowerCase().replace(/[^a-z0-9]+/g, '');
                            const known = { b2c: 'type-b2c', b2b: 'type-b2b', c2c: 'type-c2c', dropship: 'type-dropship', ds: 'type-dropship', wholesale: 'type-wholesale' };
                            const labels = { dropship: 'DS', ds: 'DS', wholesale: 'WS' };
                            const titles = { dropship: 'Dropship', ds: 'Dropship', wholesale: 'Wholesale' };
                            const label = labels[slug] || type;
                            const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
                            return '<span class="type-badge ' + (known[slug] || 'type-b2c') + '" title="' + esc(titles[slug] || label) + '">' + esc(label) + '</span>';
                        },
                    },
                    {
                        title: 'Channels',
                        field: 'channel',
                        width: 205, // fixed, ~60% narrower than before; the other columns take the freed space
                        minWidth: 150,
                        hozAlign: 'left',
                        vertAlign: 'middle',
                        headerSort: true,
                        formatter: cell => {
                            const value = (cell.getValue() ?? '').toString();
                            const safe = value
                                .replace(/&/g, '&amp;')
                                .replace(/</g, '&lt;')
                                .replace(/>/g, '&gt;');
                            return `<span class="channel-pill">${safe}</span>`;
                        },
                    },
                    {
                        title: 'L30 ORD',
                        field: 'l30_orders',
                        width: 80,
                        hozAlign: 'right',
                        vertAlign: 'middle',
                        headerSort: true,
                        sorter: 'number',
                        headerTooltip: 'Number of orders in the last 30 days for this channel (same figure as the Orders column on Active Channels / All Marketplace Master)',
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined || isNaN(v)) return '<span class="text-muted">—</span>';
                            return '<span class="fw-semibold">' + Math.round(Number(v)).toLocaleString('en-US') + '</span>';
                        },
                    },
                    {
                        title: 'M link',
                        field: 'm_link',
                        width: 66,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        headerTooltip: "M link from the marketplace's factors",
                        formatter: mLinkFormatter,
                    },
                    {
                        title: 'Messages Pending',
                        titleFormatter: function () {
                            return '<span>Messages Pending</span> <span class="ccmr-hdr-total">'
                                + Number(window.__ccmrPendingTotal || 0).toLocaleString('en-US') + '</span>';
                        },
                        field: 'pending_count',
                        width: 170,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: true,
                        sorter: 'number',
                        headerTooltip: 'Unread / unanswered messages from the marketplace API (same as Messages Pending page)',
                        formatter: function (cell) {
                            const d = cell.getRow().getData() || {};
                            const status = d.pending_status || '';
                            const note = String(d.pending_note || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            let cls = 'ccmr-mail';
                            let label = '—';
                            let title = (note || 'No message count') + ' — use the Edit button to enter the count by hand';
                            if (d.pending_origin === 'manual' && status !== 'ok') {
                                // No (working) API for this marketplace: show the hand-entered count.
                                const mv = Number(d.pending_manual || 0);
                                cls += mv === 0 ? ' is-clear' : ' is-unread';
                                label = mv.toLocaleString('en-US') + ' <i class="fas fa-pen" style="font-size:9px;opacity:.6"></i>';
                                title = 'Entered manually — use the Edit button to change';
                            } else if (status === 'error') {
                                cls += ' is-fail';
                                label = '<i class="fas fa-triangle-exclamation"></i>';
                                title = note || 'Pull failed';
                            } else if (status === 'pending') {
                                label = '…';
                                title = 'Loading unread count';
                            } else if (status !== 'unsupported') {
                                const v = Number(cell.getValue() || 0);
                                const stale = /^Stale/i.test(d.pending_note || '');
                                cls += v === 0 ? ' is-clear' : ' is-unread';
                                if (stale) cls += ' is-stale';
                                label = v.toLocaleString('en-US') + (stale ? '*' : '');
                                title = v.toLocaleString('en-US') + ' unread'
                                    + (stale && note ? '. ' + note : '');
                            }
                            const icon = '<span class="' + cls + '"><i class="fa-regular fa-envelope"></i><span>' + label + '</span></span>';
                            const safeTitle = String(title).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            // Count only: no in-app inbox link. The icon opens the marketplace's own
                            // messages page (M link) in a new tab when one is set.
                            const link = String(d.m_link || '');
                            if (/^https?:\/\//i.test(link)) {
                                const safe = link.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                                return '<a class="ccmr-mail-link" href="' + safe + '" target="_blank" rel="noopener noreferrer" title="' + safeTitle + '. Open marketplace messages">' + icon + '</a>';
                            }
                            return '<span title="' + safeTitle + '">' + icon + '</span>';
                        },
                    },
                    {
                        title: 'Status',
                        field: 'latest_checklist',
                        width: 70,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        // Red (not fresh / due) first, oldest submission on top; never-submitted
                        // channels are the oldest of all. Green ones follow, oldest first.
                        headerSort: true,
                        sorter: function (a, b, aRow, bRow) {
                            const key = row => {
                                const d = row.getData() || {};
                                const fresh = isStatusFresh(d.latest_checklist, d.next_value);
                                const t = d.latest_checklist && d.latest_checklist.submitted_at
                                    ? new Date(d.latest_checklist.submitted_at).getTime() : NaN;
                                return { fresh: fresh ? 1 : 0, t: isNaN(t) ? -Infinity : t };
                            };
                            const ka = key(aRow), kb = key(bRow);
                            if (ka.fresh !== kb.fresh) return ka.fresh - kb.fresh;
                            if (ka.t === kb.t) return 0;
                            return ka.t < kb.t ? -1 : 1;
                        },
                        headerTooltip: 'Open the CC Messages checklist for this channel',
                        formatter: messagesStatusFormatter,
                    },
                    {
                        title: 'CC History',
                        field: '_history',
                        width: 100, // was ~220px wide; fixed so the other columns take the space
                        minWidth: 100,
                        hozAlign: 'left',
                        vertAlign: 'middle',
                        headerSort: false,
                        headerTooltip: 'Latest CC Messages checklist submission — click the magnifier for full history',
                        formatter: messagesHistoryFormatter,
                    },
                    {
                        title: 'TAT',
                        field: 'tat_minutes',
                        width: 72,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: true,
                        sorter: 'number',
                        headerTooltip: 'Turn-around-time between the last two Messages submissions, '
                            + 'in off-hour minutes only (working window 06:00–18:00 excluded)',
                        formatter: tatCellFormatter,
                    },
                    {
                        title: 'Next',
                        field: 'next_value',
                        width: 66,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: true,
                        headerTooltip: canEditNext
                            ? 'Priority 1–9 — drives the Messages Status freshness window'
                            : 'Priority 1–9 (manager-only edit)',
                        formatter: nextValueFormatter,
                        editable: () => !!canEditNext,
                        editor: 'list',
                        editorParams: NEXT_EDITOR_PARAMS,
                        cellEdited: makeNextCellEditedHandler(urlNextValueSave, 'next_value'),
                    },
                    {
                        title: 'Edit',
                        field: '_edit',
                        width: 58,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        headerTooltip: 'Edit this channel (M link, Next)',
                        formatter: function () {
                            return '<button type="button" class="btn btn-sm btn-outline-primary ccmr-row-edit-btn" title="Edit">'
                                + '<i class="fa-solid fa-pen" aria-hidden="true"></i></button>';
                        },
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            openRowEditModal(cell.getRow().getData());
                        },
                    },
                    {
                        title: 'Audit History',
                        field: '_audit_history',
                        minWidth: 170,
                        widthGrow: 1,
                        hozAlign: 'left',
                        vertAlign: 'middle',
                        headerSort: false,
                        headerTooltip: 'Latest senior audit of this channel — click the magnifier for every audit with details',
                        formatter: auditHistoryFormatter,
                        cellClick: function (e, cell) {
                            if (!e.target.closest('.ccmr-audit-hist-btn')) return;
                            e.stopPropagation();
                            openAuditHistory(cell.getRow().getData());
                        },
                    },
                    {
                        title: 'Audit',
                        field: '_audit',
                        width: 58,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        headerTooltip: 'Senior audit of the customer care executive\'s messages on this channel',
                        formatter: function () {
                            return '<button type="button" class="btn btn-sm btn-primary ccmr-audit-btn fw-bold" title="Audit this channel" aria-label="Audit this channel">A</button>';
                        },
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            openAuditModal(cell.getRow().getData());
                        },
                    },
                ],
            });

            // ---- Avg-TAT badge updaters ----
            // Read straight from whichever rows currently sit in the table
            // (post-filter / post-update) so the badges stay in sync as
            // values change in place.
            function avgOfField(rows, field) {
                let sum = 0, n = 0;
                rows.forEach(r => {
                    const v = r.getData()[field];
                    if (v !== null && v !== undefined && isFinite(v)) {
                        sum += Number(v);
                        n++;
                    }
                });
                return n > 0 ? { avg: Math.round(sum / n), count: n } : { avg: null, count: 0 };
            }

            function setBadge(badgeId, field) {
                const el = document.getElementById(badgeId);
                if (!el || !window.__ccmrTable) return;
                const rows = window.__ccmrTable.getRows();
                const { avg, count } = avgOfField(rows, field);
                const valueEl = el.querySelector('[data-role="value"]');
                const metaEl  = el.querySelector('[data-role="meta"]');
                if (valueEl) valueEl.textContent = (avg === null) ? '—' : fmtMinutesAsTat(avg);
                const metaText = (count === 0)
                    ? 'no data'
                    : ('across ' + count + ' channel' + (count === 1 ? '' : 's'));
                if (metaEl) metaEl.textContent = metaText;
                el.title = 'Avg TAT (Messages): ' + metaText;
            }

            // Total of the Messages Pending column (only channels whose last pull succeeded).
            function refreshPendingTotalBadge() {
                const el = document.getElementById('ccmrMessagesPendingTotal');
                if (!el || !window.__ccmrTable) return;
                // total     = sum of counts from channels whose last pull succeeded
                // channels  = every channel that HAS a message API (anything not
                //             'unsupported'), so the label no longer shrinks to
                //             "7 channels" while other channels are still loading
                //             or failed.
                // missing   = supported channels without a good count right now.
                let total = 0, channels = 0, missing = 0;
                window.__ccmrTable.getRows().forEach(r => {
                    const d = r.getData() || {};
                    const manualCounted = d.pending_origin === 'manual' && d.pending_status !== 'ok';
                    if (d.pending_status === 'unsupported' && !manualCounted) return;
                    channels++;
                    if (manualCounted) {
                        total += Number(d.pending_manual || 0);
                    } else if (d.pending_status === 'ok') {
                        total += Number(d.pending_count || 0);
                    } else {
                        missing++;
                    }
                });
                const valueEl = el.querySelector('[data-role="value"]');
                const metaEl  = el.querySelector('[data-role="meta"]');
                const count = total.toLocaleString('en-US');
                const coverage = `Channels reporting: ${channels - missing} of ${channels}`;
                if (valueEl) valueEl.textContent = count;
                if (metaEl) metaEl.textContent = coverage;
                // Same total, shown in red in the "Messages Pending" column header.
                window.__ccmrPendingTotal = total;
                document.querySelectorAll('#ccMessagesReturnsTable .ccmr-hdr-total').forEach(n => { n.textContent = count; });
                el.title = `Pending messages: ${count}\n${coverage}`
                    + (missing > 0 ? '\nFailed or loading channels are excluded.' : '');
            }

            function refreshAvgTatBadges() {
                setBadge('ccmrAvgTatMessages', 'tat_minutes');
                refreshPendingTotalBadge();
            }

            // Tabulator v6 builds the table asynchronously after the
            // constructor returns, so calling refreshAvgTatBadges() right
            // here would race against an empty getRows(). Wait for the
            // `tableBuilt` event instead — it fires once the rows actually
            // exist in the DOM.
            if (window.__ccmrTable && typeof window.__ccmrTable.on === 'function') {
                window.__ccmrTable.on('tableBuilt', refreshAvgTatBadges);
                window.__ccmrTable.on('tableBuilt', loadAuditMeta);
                window.__ccmrTable.on('dataLoaded', refreshAvgTatBadges);
                window.__ccmrTable.on('renderComplete', refreshAvgTatBadges);
            }
            // Cheap safety net for any environment where the Tabulator
            // event system isn't available — fire once on the next tick.
            setTimeout(refreshAvgTatBadges, 0);

            // Live-refresh Messages Pending: the column only reads what the
            // 15-min cron stored, so rows that were never pulled (shown as "…"),
            // failed, or are older than 15 minutes are pulled here one by one
            // (same endpoint as the Messages Pending page) and updated in place.
            (function autoRefreshPending() {
                const urlPendingPull = @json(route('customer.care.cc.messages.returns.pending.pull'));
                const STALE_MS = 15 * 60 * 1000;

                function needsPull(d) {
                    if (!d || !d.id) return false;
                    if (d.pending_status === 'unsupported') return false;
                    if (d.pending_status !== 'ok') return true; // '', 'pending', 'error'
                    const t = d.pending_fetched_at ? Date.parse(d.pending_fetched_at) : NaN;
                    // eBay: always read the live number on page load (older than a minute), and
                    // re-pull any count saved by the old "Unanswered" method (source ends ':unanswered').
                    if (/^ebay\d?:/i.test(d.pending_source || '')) {
                        if (/:unanswered$/i.test(d.pending_source)) return true;
                        return isNaN(t) || (Date.now() - t) > 60 * 1000;
                    }
                    // Mirakl: re-pull counts saved by the old "all reply-needed threads" method.
                    if (/:mirakl$/i.test(d.pending_source || '')) return true;
                    return isNaN(t) || (Date.now() - t) > STALE_MS || /^Stale/i.test(d.pending_note || '');
                }

                function applyRow(id, row) {
                    if (!window.__ccmrTable || !row) return;
                    window.__ccmrTable.getRows().forEach(r => {
                        if (String(r.getData().id) !== String(id)) return;
                        const manual = (row.manual_count === 0 || row.manual_count) ? Number(row.manual_count) : null;
                        r.update({
                            pending_count:      Number(row.pending_count || 0),
                            pending_manual:     manual,
                            pending_origin:     (row.fetch_status === 'ok') ? 'api' : (manual !== null ? 'manual' : 'none'),
                            pending_status:     row.fetch_status || '',
                            pending_source:     row.source || r.getData().pending_source || '',
                            pending_note:       row.fetch_note || '',
                            pending_fetched_at: row.last_fetched_at || null,
                        });
                    });
                    refreshPendingTotalBadge();
                }

                function run() {
                    if (!window.__ccmrTable) return;
                    const ids = window.__ccmrTable.getData().filter(needsPull).map(d => d.id);
                    let i = 0;
                    (function next() {
                        if (i >= ids.length) return;
                        const id = ids[i++];
                        api(urlPendingPull, { method: 'POST', body: JSON.stringify({ channel_id: id }) })
                            .then(resp => applyRow(id, resp && resp.row))
                            .catch(e => {
                                // Network/HTTP failure: keep any good count already shown.
                                const cur = (window.__ccmrTable.getData().find(x => String(x.id) === String(id))) || {};
                                if (cur.pending_status === 'ok') return;
                                applyRow(id, {
                                    pending_count: 0,
                                    manual_count: cur.pending_manual,
                                    fetch_status: 'error',
                                    fetch_note: (e && e.body && e.body.message) || 'Pull failed',
                                    last_fetched_at: null,
                                });
                            })
                            .then(next);
                    })();
                }

                if (window.__ccmrTable && typeof window.__ccmrTable.on === 'function') {
                    window.__ccmrTable.on('tableBuilt', run);
                }
            })();

            // Re-format every row once a minute so the "Status" icon flips
            // back from green ✓ to red ✕ as soon as the Next-hours window
            // passes, and the relative time in the "History" column ticks
            // forward. We re-format only those rows whose Status COULD have
            // changed (had a fully-ticked submission with a Next value set),
            // to keep this cheap even with hundreds of channels.
            setInterval(function () {
                if (!window.__ccmrTable) return;
                window.__ccmrTable.getRows().forEach(r => {
                    const d = r.getData() || {};
                    if (d.latest_checklist || d.latest_returns_checklist) {
                        // Covers Status expiry + relative time in both the
                        // History and R History cells.
                        r.reformat();
                    }
                });
                // TAT values themselves don't drift over time (they're
                // anchored to stored submission timestamps), but the
                // average DOES change when a row is updated in place
                // after a new submission. Cheap to re-run.
                refreshAvgTatBadges();
            }, 60 * 1000);
        });
    </script>
@endsection
