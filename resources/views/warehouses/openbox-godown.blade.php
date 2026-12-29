@extends('layouts.vertical', ['title' => 'Openbox Godown', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    @vite(['node_modules/admin-resources/rwd-table/rwd-table.min.css'])
    <!-- Add DataTables Buttons CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.dataTables.min.css">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">


    <style>
        /* Your existing styles */
        .dt-buttons .btn {
            margin-left: 10px;
        }

        .dataTables_wrapper .dataTables_filter input {
            border-radius: 4px;
            border: 1px solid #ddd;
            padding: 5px;
        }
    </style>
    <style>
        /* Add this to your existing styles */
        .table-responsive {
            position: relative;
            border: 1px solid #dee2e6;
            max-height: 600px;
            /* or whatever height you prefer */
            overflow-y: auto;
        }

        .table-responsive thead th {
            position: sticky;
            top: 0;
            background-color: #2c6ed5;
            /* Grid blue color */
            color: white;
            /* White text for better contrast */
            z-index: 10;
            padding: 12px 15px;
            /* Adjust padding as needed */
            font-weight: 600;
            /* Make header text slightly bold */
            border-bottom: 2px solid #1a56b7;
            /* Darker blue border bottom */
        }

        /* Optional: Add some shadow to the sticky header */
        .table-responsive thead th {
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        /* Hover effect for header cells */
        .table-responsive thead th:hover {
            background-color: #1a56b7;
            /* Slightly darker blue on hover */
        }

        /* Style for table cells to match the design */
        .table-responsive tbody td {
            padding: 10px 15px;
            vertical-align: middle;
            border-bottom: 1px solid #e0e0e0;
        }

        /* Alternate row coloring for better readability */
        .table-responsive tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        /* Hover effect for rows */
        .table-responsive tbody tr:hover {
            background-color: #ebf2fb;
        }
    </style>
    <style>
        .sku-thumb {
            width: 44px;
            height: 44px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #dee2e6;
            background: #fff;
        }
        #selectAllRows, .row-select { cursor: pointer; }
        .ob-hist-dot {
            display: inline-block; width: 11px; height: 11px; border-radius: 50%;
            background: #fff; border: 2px solid #2c6ed5; cursor: pointer; vertical-align: middle; margin-left: 4px;
        }
        .ob-hist-dot:hover, .ob-hist-dot:focus { background: #fde68a; outline: none; }
        /* Toolbar badges: one size for all */
        /* one-row toolbar: the badges share the free space equally (all the same size) */
        .ob-badges .ob-badge {
            display: block !important; box-sizing: border-box;
            flex: 1 1 0; min-width: 0; max-width: 118px;
            height: 30px !important; line-height: 30px !important; padding: 0 8px !important;
            font-size: .74rem; font-weight: 600; text-align: center; vertical-align: middle;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-radius: 6px;
        }
        .ob-badges .ob-badge span { line-height: inherit; vertical-align: baseline; }
        /* SPRICE input: no outline/border, plain text look (a thin underline only while typing) */
        #ob-grid-wrap .sprice-input,
        #ob-grid-wrap .sprice-input:focus {
            border: 0 !important; outline: 0 !important; box-shadow: none !important; background: transparent !important;
            text-align: center; font-weight: 500;
        }
        #ob-grid-wrap .sprice-input:focus { border-bottom: 1px solid #2c6ed5 !important; border-radius: 0; }
        #ob-grid-wrap .sprice-input.sprice-saved { color: #198754; }

        /* ---- Add Sale: channel profit panel ---- */
        .ob-profit-panel { border: 1px solid #dbe4f5; background: #f6f9ff; border-radius: 12px; padding: 12px 14px; }
        .ob-profit-panel .ob-pp-head { font-size: .78rem; color: #64748b; margin-bottom: 8px; }
        .ob-profit-panel .ob-pp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(92px, 1fr)); gap: 8px; }
        .ob-profit-panel .ob-pp-tile { background: #fff; border: 1px solid #e3e8f4; border-radius: 10px; padding: 8px 10px; text-align: center; }
        .ob-profit-panel .ob-pp-label { font-size: .68rem; letter-spacing: .04em; color: #64748b; font-weight: 700; }
        .ob-profit-panel .ob-pp-val { font-size: 1rem; font-weight: 700; }
        .ob-profit-panel .ob-pp-warn { font-size: .75rem; color: #b45309; margin-top: 8px; }

        /* ---- Add Inventory (multi-SKU) modal ---- */
        .ob-modal .modal-content { border: 0; border-radius: 18px; box-shadow: 0 24px 60px rgba(30, 41, 90, .28); }
        .ob-modal .modal-header {
            border: 0; color: #fff; padding: 18px 24px;
            border-radius: 18px 18px 0 0;
            background: linear-gradient(135deg, #4f46e5 0%, #2c6ed5 55%, #06b6d4 100%);
        }
        .ob-modal .ob-modal-icon {
            width: 40px; height: 40px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center;
            background: rgba(255, 255, 255, .2); font-size: 1.1rem; margin-right: 12px;
        }
        .ob-modal .modal-title { font-weight: 700; line-height: 1.2; }
        .ob-modal .ob-modal-sub { font-size: .78rem; opacity: .85; font-weight: 400; }
        .ob-modal .modal-body { background: #f6f8fd; padding: 18px 24px; }
        .ob-modal .modal-footer { border: 0; background: #fff; padding: 14px 24px; border-radius: 0 0 18px 18px; justify-content: space-between; }
        .ob-lines { max-height: 46vh; overflow-y: auto; padding: 2px 4px 2px 0; }
        .ob-line {
            display: grid; grid-template-columns: 26px minmax(0, 1fr) 120px minmax(0, 190px) 34px; gap: 10px; align-items: start;
            background: #fff; border: 1px solid #e3e8f4; border-radius: 12px; padding: 12px; margin-bottom: 10px;
            box-shadow: 0 1px 2px rgba(30, 41, 90, .04); animation: obLineIn .18s ease-out;
        }
        .ob-line:focus-within { border-color: #7c9df0; box-shadow: 0 0 0 3px rgba(44, 110, 213, .12); }
        .ob-line.ob-invalid { border-color: #ef4444; box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }
        @keyframes obLineIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }
        .ob-line-no {
            width: 26px; height: 26px; margin-top: 6px; border-radius: 50%; background: #e8eefc; color: #2c6ed5;
            font-size: .75rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center;
        }
        .ob-line .form-control, .ob-line .select2-container--default .select2-selection--single {
            border-radius: 10px; border-color: #dbe2f1; min-height: 38px;
        }
        .ob-line .select2-container--default .select2-selection--single { height: 38px; display: flex; align-items: center; }
        .ob-line .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
        .ob-line-preview { font-size: .72rem; color: #64748b; margin-top: 4px; min-height: 1em; }
        .ob-line-preview strong { color: #2c6ed5; }
        .ob-line-remove {
            width: 34px; height: 34px; margin-top: 2px; border: 0; border-radius: 10px; background: #fff1f2; color: #e11d48;
            display: inline-flex; align-items: center; justify-content: center; transition: background .15s;
        }
        .ob-line-remove:hover { background: #ffe0e4; }
        .ob-line-remove:disabled { opacity: .35; pointer-events: none; }
        .ob-add-line {
            width: 100%; border: 2px dashed #b9c8ec; background: transparent; color: #2c6ed5; font-weight: 600;
            border-radius: 12px; padding: 10px; transition: background .15s, border-color .15s;
        }
        .ob-add-line:hover { background: #eaf0ff; border-color: #2c6ed5; }
        .ob-summary { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .ob-pill {
            display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px;
            background: #eef2ff; color: #3730a3; font-size: .8rem; font-weight: 600;
        }
        .ob-save-btn {
            border: 0; border-radius: 12px; padding: 9px 22px; font-weight: 600; color: #fff;
            background: linear-gradient(135deg, #16a34a, #22c55e); box-shadow: 0 6px 14px rgba(34, 197, 94, .3);
        }
        .ob-save-btn:hover { color: #fff; filter: brightness(1.05); }
        .ob-save-btn:disabled { opacity: .7; }
        @media (max-width: 767px) { .ob-line { grid-template-columns: 26px 1fr 34px; } .ob-line > .ob-col-qty, .ob-line > .ob-col-reason { grid-column: 2 / 3; } }
    </style>
    <style>
        /* ---- Open Box grid (Tabulator): same look as /amazon-ads/all ---- */
        .ob-page,
        .ob-page .col-12,
        .ob-page .card,
        .ob-page .card-body {
            min-width: 0;
        }
        .ob-page .card,
        .ob-page .card-body {
            max-width: 100%;
        }
        /* clip does not create a scrollport, so sticky headers still pin to the page */
        .ob-page .card { overflow-x: clip; }
        .ob-page .card-body { overflow-x: visible; }
        #ob-grid-wrap {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow: visible;
            padding-bottom: 56px;
        }
        #ob-grid-wrap .tabulator {
            border: 1px solid #dee2e6; border-radius: 0 0 8px 8px; font-size: 13px;
            width: 100% !important;
            max-width: 100%;
            min-width: 0;
            overflow: visible !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header,
        #ob-grid-wrap .tabulator .tabulator-tableholder,
        #ob-grid-wrap .tabulator .tabulator-footer {
            max-width: 100%;
            min-width: 0;
        }
        #ob-grid-wrap .tabulator .tabulator-tableholder {
            overflow-x: auto !important;
            overflow-y: visible !important;
            -webkit-overflow-scrolling: touch;
        }
        #ob-grid-wrap .tabulator .tabulator-header {
            position: sticky !important;
            top: var(--tz-topbar-height, 70px) !important;
            z-index: 24 !important;
            background: #dbeafe; border-bottom: 1px solid #dee2e6;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
        }
        /* Frozen checkbox + campaign name — same pin as eBay 3 (solid fill so scrolled cells don't show through) */
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-frozen {
            background-color: #dbeafe !important;
            z-index: 12 !important;
        }
        #ob-grid-wrap .tabulator-row .tabulator-frozen {
            background-color: #fff !important;
            z-index: 11 !important;
        }
        #ob-grid-wrap .tabulator-row.tabulator-selectable:hover .tabulator-frozen {
            background-color: #bbb !important;
        }
        #ob-grid-wrap .tabulator-row.tabulator-selected .tabulator-frozen {
            background-color: #9ABCEA !important;
        }
        #ob-grid-wrap .tabulator-row.tabulator-selected:hover .tabulator-frozen {
            background-color: #769BCC !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable {
            cursor: pointer;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter {
            display: flex !important;
            align-items: center;
            visibility: visible !important;
            width: auto !important;
            height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
            opacity: 0.4;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter .tabulator-arrow {
            display: inline-block !important;
            visibility: visible !important;
            width: 0 !important;
            height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
            border-left: 4px solid transparent !important;
            border-right: 4px solid transparent !important;
            border-bottom: 5px solid #64748b !important;
            border-top: 0 !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable[aria-sort="desc"] .tabulator-col-sorter .tabulator-arrow {
            border-bottom: 0 !important;
            border-top: 5px solid #334155 !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable[aria-sort="asc"] .tabulator-col-sorter .tabulator-arrow {
            border-top: 0 !important;
            border-bottom: 5px solid #334155 !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover .tabulator-col-sorter,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="asc"] .tabulator-col-sorter,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="desc"] .tabulator-col-sorter {
            opacity: 1;
        }
        /* Vertical column titles. Campaign name, checkbox, and task stay horizontal. */
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col {
            height: 118px !important;
            min-height: 118px;
            vertical-align: bottom;
            overflow: visible;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            height: 118px !important;
            min-height: 118px;
            padding: 0 0 14px !important;
            display: flex !important;
            align-items: flex-end;
            justify-content: center;
            box-sizing: border-box;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-content-holder,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: nowrap !important;
            width: 100%;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            transform: rotate(180deg);
            white-space: nowrap !important;
            height: 100px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.15;
            padding: 4px 0;
            text-align: center;
            overflow: visible;
            text-overflow: clip;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter {
            position: absolute !important;
            top: auto !important;
            bottom: 2px !important;
            left: 50% !important;
            right: auto !important;
            width: auto !important;
            height: auto !important;
            transform: translateX(-50%);
            justify-content: center;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="sku"] .tabulator-col-title,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_sel"] .tabulator-col-title,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_audit"] .tabulator-col-title,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_act"] .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            height: auto !important;
            min-height: 0 !important;
            display: flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap !important;
            padding: 5px 3px;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="sku"] .tabulator-col-content,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_sel"] .tabulator-col-content,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_audit"] .tabulator-col-content,
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_act"] .tabulator-col-content {
            align-items: center;
            padding-bottom: 0 !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="sku"] .tabulator-col-sorter {
            top: 0 !important;
            bottom: 0 !important;
            left: auto !important;
            right: 4px !important;
            transform: none !important;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="sku"].tabulator-sortable .tabulator-col-title {
            padding-right: 14px !important;
        }
        #ob-grid-wrap .tabulator .tabulator-row { min-height: 32px; }
        #ob-grid-wrap .tabulator .tabulator-row .tabulator-cell { padding: 3px 4px !important; }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content-holder { padding-left: 2px !important; padding-right: 2px !important; }
        /* Pagination footer */
        #ob-grid-wrap .tabulator .tabulator-footer {
            background: #f8fafc !important; border-top: 1px solid #e2e8f0 !important; padding: 10px 16px !important;
            overflow-x: auto;
        }
        #ob-grid-wrap .tabulator .tabulator-footer .tabulator-paginator {
            display: flex; align-items: center; justify-content: center; gap: 4px; flex-wrap: wrap;
        }
        #ob-grid-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            font-size: 14px !important; font-weight: 500 !important; min-width: 36px !important; height: 36px !important;
            line-height: 36px !important; padding: 0 10px !important; border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important; background: #fff !important; color: #475569 !important;
            cursor: pointer; transition: all 0.15s ease !important; text-align: center !important;
        }
        #ob-grid-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover { background: #f1f5f9 !important; border-color: #cbd5e1 !important; color: #1e293b !important; }
        #ob-grid-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important; border-color: #4361ee !important; color: #fff !important; font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67,97,238,0.3) !important;
        }
        #ob-grid-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page[disabled] { opacity: 0.4 !important; cursor: not-allowed !important; }
        #ob-grid-wrap .tabulator .tabulator-footer .tabulator-page-counter { margin: 0 0.5rem; font-size: 12px; color: #334155; }
        /* Base Tabulator look the Amazon Ads page gets from assets/css/styles.css (teal header, bordered bold cells, white rows) */
        #ob-grid-wrap .tabulator { font-size: 13px; }
        #ob-grid-wrap .tabulator .tabulator-header,
        #ob-grid-wrap .tabulator .tabulator-tableholder { background-color: #fff; }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col {
            background: #00d5d5 !important; border-right: 1px solid #ffffff; color: #000 !important; font-weight: bold; padding: 8px; min-width: 0;
        }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="_sel"] { min-width: 40px; }
        #ob-grid-wrap .tabulator .tabulator-cell {
            border-right: 1px solid #dee2e6; border-bottom: 1px solid #dee2e6; color: black; font-weight: 600;
        }
        #ob-grid-wrap .tabulator-row { background-color: #ffffff !important; }
        #ob-grid-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title { padding-right: 0 !important; }

        /* use the full screen width: trim the page / card side padding (no empty strip on the left) */
        .content-page .content > .container-fluid { padding-left: 6px !important; padding-right: 6px !important; }
        .ob-page { margin-left: 0 !important; margin-right: 0 !important; }
        .ob-page > .col-12 { padding-left: 0 !important; padding-right: 0 !important; }
        .ob-page .card { margin-bottom: 0; }
        .ob-page .card-body { padding: 10px 8px 0 !important; }

        /* ---- Audit report ---- */
        .ob-aq { display: grid; grid-template-columns: 34px 1fr auto; gap: 10px; align-items: center; padding: 10px 12px;
                 border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; margin-bottom: 8px; transition: background .15s, border-color .15s; }
        .ob-aq.is-yes { border-color: #bbf7d0; background: #f0fdf4; }
        .ob-aq.is-no { border-color: #fecaca; background: #fef2f2; }
        .ob-aq-no { width: 30px; height: 30px; border-radius: 50%; background: #eef2ff; color: #4361ee; font-weight: 700;
                    display: flex; align-items: center; justify-content: center; font-size: .85rem; }
        .ob-aq-text { font-weight: 600; color: #1e293b; }
        .ob-aq-tools { display: flex; align-items: center; gap: 6px; }
        .ob-aq .btn-group .btn { min-width: 58px; font-weight: 600; }
        .ob-aq .btn-outline-success { color: #16a34a; border-color: #16a34a; }
        .ob-aq .btn-check:checked + .btn-outline-success, .ob-aq .btn-outline-success:hover { background: #16a34a; border-color: #16a34a; color: #fff; }
        .ob-aq .btn-outline-danger { color: #dc2626; border-color: #dc2626; }
        .ob-aq .btn-check:checked + .btn-outline-danger, .ob-aq .btn-outline-danger:hover { background: #dc2626; border-color: #dc2626; color: #fff; }
        .ob-audit-section { font-size: .72rem; letter-spacing: .06em; font-weight: 700; color: #64748b; text-transform: uppercase; margin: 14px 0 6px; }
        .ob-ans { display: inline-block; min-width: 40px; text-align: center; padding: 2px 10px; border-radius: 20px; font-size: .75rem; font-weight: 700; color: #fff; }
        .ob-ans.yes { background: #16a34a; } .ob-ans.no { background: #dc2626; }
        #auditHistoryModal .ob-hist-row { cursor: pointer; }
        #auditHistoryModal .ob-hist-row:hover { background: #f1f5f9; }
        /* red triangle on audited rows: click for that row's audit history */
        .ob-audit-tri { display: inline-block; width: 0; height: 0; margin-left: 6px; vertical-align: middle; cursor: pointer;
                        border-left: 6px solid transparent; border-right: 6px solid transparent; border-bottom: 11px solid #dc2626;
                        filter: drop-shadow(0 0 1px rgba(220, 38, 38, .5)); transition: transform .12s; }
        .ob-audit-tri:hover, .ob-audit-tri:focus { transform: scale(1.35); outline: none; }
        #obToast { position: fixed; right: 20px; bottom: 90px; z-index: 2000; display: none; }

        /* Open Box specifics: vertically centre cell content, compact thumbnails */
        #ob-grid-wrap .tabulator .tabulator-row .tabulator-cell { display: inline-flex; align-items: center; }
        #ob-grid-wrap .tabulator .tabulator-row .tabulator-cell.ob-c { justify-content: center; }
        #ob-grid-wrap .tabulator .tabulator-row .tabulator-cell.ob-l { justify-content: flex-start; }
        #ob-grid-wrap .sku-thumb { width: 30px; height: 30px; }
        #ob-grid-wrap .sprice-input { height: 26px; padding: 0 6px; font-size: 12px; width: 100%; }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', [
        'page_title' => 'OB Warehouse',
        'sub_title' => 'OB Warehouse',
    ])

    <div class="row ob-page">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    <!-- Search Box and Add Button-->
                    <div class="d-flex align-items-center flex-wrap gap-2 mb-2 ob-toolbar">
                        <div class="d-flex align-items-center flex-nowrap gap-1 flex-shrink-0">
                            <button type="button" class="btn btn-sm btn-primary text-nowrap" id="openAddInventoryModal">
                                <i class="fas fa-plus me-1"></i> ADD OB INV
                            </button>
                            <button type="button" class="btn btn-sm btn-success text-nowrap" id="openAddSaleModal">
                                <i class="fas fa-plus me-1"></i> Sales
                            </button>
                            <a href="{{ route('openbox.godown.sales.page') }}" class="btn btn-sm btn-info text-white text-nowrap" id="openSalesRecordsPage" title="Sale OB Records">
                                <i class="fas fa-list me-1"></i> Sale OB Records
                            </a>
                            @if ($canAudit)
                            <button type="button" class="btn btn-sm btn-warning text-dark text-nowrap" id="openAuditModal" title="Audit a listing after the action is done">
                                <i class="fas fa-clipboard-check me-1"></i> Audit
                            </button>
                            @endif
                            <button type="button" class="btn btn-sm btn-dark text-nowrap" id="openAuditHistory" title="All previous audit reports">
                                <i class="fas fa-history me-1"></i> Audit History
                            </button>
                            <button type="button" class="btn btn-sm btn-danger text-nowrap d-none" id="deleteSelectedBtn" title="Delete all ticked rows">
                                <i class="fas fa-trash me-1"></i> Delete Selected (<span id="deleteSelectedCount">0</span>)
                            </button>
                        </div>
                        <div class="d-flex align-items-center flex-nowrap gap-1 ob-badges" style="flex:1 1 430px; min-width:0">
                        <span class="badge ob-badge bg-primary" id="totalQtyBadge" title="Total Qty: sum of quantity for the rows shown (follows the search)">
                            Qty: <span id="totalQty">0</span>
                        </span>
                        <span class="badge ob-badge bg-secondary" title="Number of rows shown">
                            Rows: <span id="badgeRows">0</span>
                        </span>
                        <span class="badge ob-badge bg-warning text-dark" title="Rows ticked as listed on eBay">
                            eBay: <span id="badgeEbay">0</span>
                        </span>
                        <span class="badge ob-badge bg-danger" title="Rows ticked as listed on Reverb">
                            Reverb: <span id="badgeReverb">0</span>
                        </span>
                        <span class="badge ob-badge bg-success" title="Rows ticked as listed on Vinted">
                            Vinted: <span id="badgeVinted">0</span>
                        </span>
                        <span class="badge ob-badge bg-dark" title="Rows ticked as listed on Depop">
                            Depop: <span id="badgeDepop">0</span>
                        </span>
                        <span class="badge ob-badge bg-info text-dark" title="Sales Qty: number of sales recorded (one per sale)">
                            Sold: <span id="badgeSalesQty">0</span>
                        </span>
                        <span class="badge ob-badge" style="background:#6f42c1" title="Sales value: total of all recorded sale values">
                            Sales: <span id="badgeSalesValue">$0.00</span>
                        </span>
                        </div>
                        <!-- <div class="col-md-6 d-flex align-items-center">
                            <button type="button" class="btn btn-primary" id="openAddWarehouseModal" data-bs-toggle="modal" data-bs-target="#addWarehouseModal">
                                <i class="fas fa-plus me-1"></i> CREATE INCOMING
                            </button>
                            <div class="dataTables_length ms-3"></div>
                        </div> -->

                        <select id="invFilter" class="form-select form-select-sm flex-shrink-0" style="width:96px" title="Filter by inventory (quantity)">
                            <option value="all">All Inv</option>
                            <option value="gt0">Inv &gt; 0</option>
                            <option value="eq0">Inv = 0</option>
                        </select>
                        <div class="flex-shrink-0" style="width:200px">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" id="customSearch" class="form-control" placeholder="Search all columns">
                                <button class="btn btn-outline-secondary" type="button" id="clearSearch">Clear</button>
                            </div>
                        </div>
                    </div>



                    <!-- <div class="col-md-6 text-end">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal"
                            data-bs-target="#addWarehouseModal">
                            <i class="fas fa-plus me-1"></i> ADD WAREHOUSE
                        </button>
                        <button type="button" class="btn btn-success ms-2" id="downloadExcel">
                            <i class="fas fa-file-excel me-1"></i> Download Excel
                        </button>
                    </div> -->




                    <!-- Add Purchase Order Modal -->
                    <!-- <div class="modal fade" id="addWarehouseModal1" tabindex="-1" aria-labelledby="addWarehouseModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <form id="purchaseOrderForm" method="POST">
                            @csrf
                            <div class="modal-content" style="border: none; border-radius: 0; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">

                                <div class="modal-header" style="background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%); border-bottom: 4px solid #4D55E6; padding: 1.5rem; border-radius: 0;">
                                    <h5 class="modal-title" id="warehouseModalLabel"
                                        style="color: white; font-weight: 800; font-size: 1.8rem; letter-spacing: 1px;">
                                        <i class="fas fa-plus-circle me-2"></i>ADD NEW PURCHASE ORDER
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>

                                <div class="modal-body" style="background-color: #F8FAFF; padding: 2rem;">
                                    <input type="hidden" id="warehouseId" name="id">
                                    <div id="form-errors-warehouse" class="mb-3"></div>
                                        <div class="row mb-4">
                                            
                                            <div class="col-md-6 mb-3">
                                                <label for="po_date" class="form-label fw-bold text-secondary">Date</label>
                                                <input type="text" id="po_date" name="po_date" class="form-control" readonly>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="purchase_order_no" class="form-label fw-bold text-secondary">PO Number</label>
                                                <input type="text" id="purchase_order_no" name="purchase_order_no" class="form-control" readonly>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="supplier" class="form-label fw-bold text-secondary">Supplier</label>
                                                <select id="supplier_id" name="supplier_id" class="form-select" required>
                                                    <option value="" disabled selected>Select Supplier</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="warehouse" class="form-label fw-bold text-secondary">Warehouse</label>
                                                <select id="warehouse_id" name="warehouse_id" class="form-select" required>
                                                    <option value="" disabled selected>Select Warehouse</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="parent" class="form-label fw-bold text-secondary">Parent</label>
                                                <select id="parent" name="parent" class="form-select" required>
                                                    <option value="" disabled selected>Select Parent</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="sku" class="form-label fw-bold text-secondary">SKU</label>
                                                <select id="sku" name="sku" class="form-select" required>
                                                    <option value="" disabled selected>Select SKU</option>
                                                        <option value=""></option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="qty" class="form-label fw-bold text-secondary">Quantity</label>
                                                <input type="number" id="qty" name="qty" class="form-control">
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="rate" class="form-label fw-bold text-secondary">Rate</label>
                                                <input type="number" id="rate" name="rate" class="form-control">
                                            </div>

                                            <div class="col-md-12 mb-3">
                                                <div class="form-group">
                                                    <label for="currency" class="form-label fw-bold" style="color: #4A5568;">Currency</label>
                                                    <select class="form-select" id="currency" name="currency"
                                                        style="border: 2px solid #E2E8F0; border-radius: 6px; padding: 0.75rem; background-color: white;" required>
                                                        <option selected disabled>Select Currency</option>
                                                        <option value="RMB">RMB</option>
                                                        <option value="USD">USD</option>
                                                    </select>
                                                    <div class="invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="rmb_amt" class="form-label fw-bold text-secondary">Amount-RMB</label>
                                                <input type="number" id="rmb_amt" name="rmb_amt" class="form-control" readonly>
                                            </div>
                                           
                                            <div class="col-md-6 mb-3">
                                                <label for="usd_amt" class="form-label fw-bold text-secondary">Amount-USD</label>
                                                <input type="number" id="usd_amt" name="usd_amt" class="form-control" readonly>
                                            </div>
                                            <div class="col-md-12">
                                                <label for="cbm" class="form-label fw-bold text-secondary">CBM</label>
                                                <input type="text" id="cbm" name="cbm" class="form-control">
                                            </div>
                                           
                                        </div>
                                    </form>
                                </div>

                                <input type="hidden" id="warehouseId">
                                <div class="modal-footer"
                                    style="background: linear-gradient(135deg, #F8FAFF 0%, #E6F0FF 100%); border-top: 4px solid #E2E8F0; padding: 1.5rem; border-radius: 0;">
                                    <button type="button" class="btn btn-lg" data-bs-dismiss="modal"
                                        style="background: linear-gradient(135deg, #FF6B6B 0%, #FF0000 100%); color: white; border: none; border-radius: 6px; padding: 0.75rem 2rem; font-weight: 700; letter-spacing: 0.5px;">
                                        Cancel
                                    </button>
                                    <button type="submit" class="btn btn-lg" id="saveWarehouseBtn"
                                        style="background: linear-gradient(135deg, #4ADE80 0%, #22C55E 100%); color: white; border: none; border-radius: 6px; padding: 0.75rem 2rem; font-weight: 700; letter-spacing: 0.5px;">
                                        Save
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div> -->


                    <!-- Add Inventory Modal (multi-SKU) -->
                    <div class="modal fade ob-modal" id="addInventoryModal" tabindex="-1" aria-labelledby="addInventoryModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered modal-xl">
                            <form id="addInventoryForm" class="modal-content" novalidate>
                                <div class="modal-header">
                                    <span class="ob-modal-icon"><i class="fas fa-boxes-stacked"></i></span>
                                    <div class="me-auto">
                                        <h5 class="modal-title" id="addInventoryModalLabel">Add OB Inv</h5>
                                        <div class="ob-modal-sub">Add or reduce one or many SKUs at once. Use <strong>+</strong> qty to add and <strong>&minus;</strong> qty to reduce. Saved as <strong>"SKU OPENBOX"</strong>.</div>
                                    </div>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="addInventoryErrors"></div>

                                    <div class="ob-lines" id="obLines"></div>

                                    <button type="button" class="ob-add-line" id="obAddLine">
                                        <i class="fas fa-plus me-1"></i> Add another SKU
                                    </button>
                                </div>
                                <div class="modal-footer">
                                    <div class="ob-summary">
                                        <span class="ob-pill"><i class="fas fa-barcode"></i> <span id="obSumSkus">0</span> SKU(s)</span>
                                        <span class="ob-pill"><i class="fas fa-cubes"></i> <span id="obSumQty">0</span> net unit(s)</span>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn ob-save-btn" id="saveInventoryBtn">
                                            <i class="fas fa-save me-1"></i> Save All
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Add Sale Modal -->
                    <div class="modal fade" id="addSaleModal" tabindex="-1" aria-labelledby="addSaleModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <form id="addSaleForm" class="modal-content" novalidate>
                                <div class="modal-header bg-success text-white">
                                    <h5 class="modal-title" id="addSaleModalLabel"><i class="fas fa-plus-circle me-2"></i>Add Sale</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="addSaleErrors"></div>
                                    <div class="mb-3">
                                        <label for="saleSku" class="form-label fw-bold">SKU <span class="text-danger">*</span></label>
                                        <select id="saleSku" class="form-select" style="width:100%" required>
                                            <option value="" selected disabled>Select SKU</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label for="saleChannel" class="form-label fw-bold">Channel <span class="text-danger">*</span></label>
                                        <select id="saleChannel" class="form-select">
                                            <option value="ebay" selected>eBay</option>
                                            <option value="reverb">Reverb</option>
                                            <option value="vinted">Vinted</option>
                                            <option value="depop">Depop</option>
                                        </select>
                                        <div class="form-text">The channel's margin is applied automatically to work out the profit.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="saleQty" class="form-label fw-bold">Qty <span class="text-danger">*</span></label>
                                        <input type="number" id="saleQty" class="form-control" step="1" min="1" value="1" placeholder="e.g. 1" required>
                                        <div class="form-text">
                                            A sale always <strong>reduces</strong> inventory by this quantity.
                                            <span id="saleStockHint" class="ms-1 fw-semibold text-primary"></span>
                                        </div>
                                    </div>
                                    <div class="mb-0">
                                        <label for="saleValue" class="form-label fw-bold">Sale Value ($) <span class="text-danger">*</span></label>
                                        <input type="number" id="saleValue" class="form-control" min="0.01" step="0.01" value="1" placeholder="Enter sale value" required>
                                    </div>

                                    <div id="saleProfitPanel" class="ob-profit-panel d-none mt-3"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success" id="saveSaleBtn"><i class="fas fa-save me-1"></i> Save</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Audit Report Modal -->
                    <div class="modal fade" id="auditModal" tabindex="-1" aria-labelledby="auditModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header bg-warning">
                                    <h5 class="modal-title" id="auditModalLabel"><i class="fas fa-clipboard-check me-2"></i>Audit Report</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="auditErrors"></div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-8">
                                            <label for="auditSku" class="form-label fw-bold">Listing (SKU) <span class="text-danger">*</span></label>
                                            <select id="auditSku" class="form-select" style="width:100%"><option value=""></option></select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label fw-bold">Auditor</label>
                                            <div class="form-control bg-light">{{ Auth::user()->name ?? 'N/A' }}</div>
                                        </div>
                                    </div>

                                    <div class="ob-audit-section">Checklist</div>
                                    <div id="auditChecklist"></div>

                                    <div class="d-flex align-items-center justify-content-between">
                                        <div class="ob-audit-section mb-0">Additional questions</div>
                                        <button type="button" class="btn btn-sm btn-outline-primary" id="auditAddQuestion"><i class="fas fa-plus me-1"></i> Add More Questions</button>
                                    </div>
                                    <div id="auditCustom" class="mt-2"></div>

                                    <div class="ob-audit-section">Remarks (optional)</div>
                                    <textarea id="auditRemarks" class="form-control" rows="2" maxlength="1000" placeholder="Anything the audit should note"></textarea>
                                    <div class="form-text">The audit date and time are recorded when you submit. Submitted audits cannot be edited.</div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="button" class="btn btn-success" id="submitAuditBtn"><i class="fas fa-check me-1"></i> Submit Audit</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Audit History Modal (read-only) -->
                    <div class="modal fade" id="auditHistoryModal" tabindex="-1" aria-labelledby="auditHistoryLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header bg-dark text-white">
                                    <h5 class="modal-title" id="auditHistoryLabel"><i class="fas fa-history me-2"></i><span id="auditHistTitle">Audit History</span></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="auditHistList">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <input type="text" id="auditHistSearch" class="form-control form-control-sm" style="max-width:280px" placeholder="Search SKU / auditor">
                                            <div class="text-muted small"><span id="auditHistCount">0</span> audit reports &middot; click a row to view</div>
                                        </div>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-hover align-middle mb-0">
                                                <thead class="table-light text-nowrap">
                                                    <tr><th>#</th><th>Date</th><th>Auditor</th><th>Listing / action reference</th><th class="text-center">Yes</th><th class="text-center">No</th><th>Remarks</th><th></th></tr>
                                                </thead>
                                                <tbody id="auditHistBody"></tbody>
                                            </table>
                                        </div>
                                    </div>
                                    <div id="auditHistDetail" class="d-none"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary me-auto d-none" id="auditHistBack"><i class="fas fa-arrow-left me-1"></i> Back to list</button>
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="obToast" class="alert alert-success shadow mb-0 py-2 px-3"></div>

                    <!-- History Modal -->
                    <div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="historyModalLabel"><i class="fas fa-history me-2"></i>History — <span id="historySku"></span></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="table-responsive" style="max-height:420px">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead>
                                                <tr><th>DATE</th><th>USER</th><th>ACTION</th><th>QTY</th><th>REASON</th></tr>
                                            </thead>
                                            <tbody id="historyBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Edit Row Modal (edits every ticked row at once when the clicked row is part of a selection) -->
                    <div class="modal fade" id="editRowModal" tabindex="-1" aria-labelledby="editRowModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <form id="editRowForm" class="modal-content" novalidate>
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="editRowModalLabel"><i class="fas fa-pen me-2"></i><span id="editRowTitle">Edit Inventory</span></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="editRowErrors"></div>
                                    <input type="hidden" id="editRowSource">
                                    <input type="hidden" id="editRowId">

                                    <div class="mb-3">
                                        <label class="form-label fw-bold">SKU</label>
                                        <input type="text" id="editRowSku" class="form-control" readonly>
                                    </div>
                                    <p class="text-muted small d-none" id="editRowBulkHint">Only the fields you fill in are applied to every selected row.</p>
                                    <div class="mb-3">
                                        <label for="editRowQty" class="form-label fw-bold">Quantity <span class="text-danger" id="editRowQtyStar">*</span></label>
                                        <input type="number" id="editRowQty" class="form-control" min="0" step="1" required>
                                    </div>
                                    <div class="mb-0">
                                        <label for="editRowReason" class="form-label fw-bold">Reason</label>
                                        <input type="text" id="editRowReason" class="form-control" maxlength="1000" placeholder="Optional">
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-success" id="saveEditRowBtn">
                                        <i class="fas fa-save me-1"></i> Update
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Progress Modal -->
                    <div id="progressModal" class="modal fade" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title">Processing Data</h5>
                                </div>
                                <div class="modal-body">
                                    <div id="progress-container" class="mb-3"></div>
                                    <div id="error-container"></div>
                                    <div id="success-alert" class="alert alert-success" style="display:none">
                                        All sheets updated successfully!
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button id="cancelUploadBtn" class="btn btn-secondary">Cancel</button>
                                    <button id="doneBtn" class="btn btn-primary" style="display:none">Done</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tabulator grid -->
                    <div id="ob-grid-wrap">
                        <div id="inventoryTabulator"></div>
                    </div>

                    <!-- Rainbow Wave Loader -->
                    <div id="rainbow-loader" class="rainbow-loader">
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="loading-text">Loading OB Warehouse Data...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <!-- Load jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>


    <script>


        document.addEventListener('DOMContentLoaded', function() {
            // Set zoom level
            document.body.style.zoom = "75%";

            // Select2 positions its dropdown from getBoundingClientRect() values, which are wrong inside a CSS-zoomed
            // body (dropdown shows displaced / closes straight away). Cancel the page zoom inside the modals that
            // contain a Select2 so their coordinates line up.
            ['addInventoryModal', 'addSaleModal', 'auditModal'].forEach(id => {
                document.getElementById(id).style.zoom = String(1 / 0.75);
            });

            // Show loader immediately
            document.getElementById('rainbow-loader').style.display = 'block';

            // Store the loaded data globally
            let tableData = [];

            // Only Ritu can audit (server enforces it too); everyone else can only read the audit history
            const CAN_AUDIT = @json($canAudit);

            // Selected rows ("source:id"), kept across search/re-render
            const selectedRows = new Set();

            // Rows currently shown (after search); the toolbar badges summarise these
            let shownData = [];
            let searchBound = false;

            // Sales badges: one sale record = 1 unit sold, value = sum of the recorded sale values
            function setSalesBadges(count, value) {
                document.getElementById('badgeSalesQty').textContent = Number(count || 0).toLocaleString();
                const v = Number(value || 0);
                // big totals are shortened ($123.4K) so the badge stays small; the full amount is in the tooltip
                document.getElementById('badgeSalesValue').textContent = v >= 100000
                    ? '$' + v.toLocaleString(undefined, { notation: 'compact', maximumFractionDigits: 1 })
                    : '$' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                document.getElementById('badgeSalesValue').parentElement.title = 'Sales value: total of all recorded sale values ($'
                    + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ')';
            }

            function refreshSalesBadges() {
                $.getJSON('{{ route('openbox.godown.sales.list') }}', function (res) {
                    const rows = res.data || [];
                    setSalesBadges(rows.length, rows.reduce((sum, r) => sum + (Number(r.sale_value) || 0), 0));
                });
            }

            function updateBadges() {
                const rows = shownData || [];
                const totalQty = rows.reduce((sum, r) => sum + (Number(r.verified_stock ?? r.quantity) || 0), 0);
                const count = ch => rows.filter(r => r['ch_' + ch]).length;

                document.getElementById('totalQty').textContent = totalQty.toLocaleString();
                document.getElementById('badgeRows').textContent = rows.length.toLocaleString();
                document.getElementById('badgeEbay').textContent = count('ebay');
                document.getElementById('badgeReverb').textContent = count('reverb');
                document.getElementById('badgeVinted').textContent = count('vinted');
                document.getElementById('badgeDepop').textContent = count('depop');
            }

            // "Ujjal Roy" -> "Ujjal"
            function firstName(name) {
                const n = String(name || '').trim();
                return n ? n.split(/\s+/)[0] : '-';
            }

            // "Open Box Godown" / "Openbox Godown" -> "OB Godown"
            function shortWarehouseName(name) {
                if (!name) return '-';
                return String(name).replace(/open\s*box/i, 'OB');
            }

            // eBay rule inputs (take-home %, channel ads %) from the server
            let profitMeta = { percentage: 0, ad_percent: 0 };

            // S GPFT / S PFT / S GROI / S ROI for a given SPRICE (same formulas as the eBay page)
            function calcProfits(item, sprice) {
                const s = parseFloat(sprice);
                if (!(s > 0)) return null;
                const pct = Number(profitMeta.percentage) || 0;
                const ad = Number(profitMeta.ad_percent) || 0;
                const lp = Number(item.lp) || 0;
                const ship = Number(item.ship) || 0;
                const net = s * pct - ship - lp;
                const gpft = (net / s) * 100;
                return {
                    gpft: gpft,
                    pft: gpft - ad,
                    groi: lp > 0 ? (net / lp) * 100 : 0,
                    roi: lp > 0 ? ((net - s * ad / 100) / lp) * 100 : 0
                };
            }

            function profitCellHtml(val, name) {
                if (val == null) return `<span class="pf-${name}">-</span>`;
                const cls = val < 0 ? 'text-danger' : 'text-success';
                return `<span class="pf-${name} fw-semibold ${cls}">${val.toFixed(1)}%</span>`;
            }

            function updateSelectionUI() {
                // header checkbox reflects every row currently shown (all pages), not just the rendered ones
                const checked = (shownData || []).filter(r => selectedRows.has(r._key)).length;
                const total = (shownData || []).length;
                const all = document.getElementById('selectAllRows');
                if (all) {
                    all.checked = total > 0 && checked === total;
                    all.indeterminate = checked > 0 && checked < total;
                }
                // "Delete Selected (n)" shows while any row is ticked (selection survives search / filter changes)
                const delBtn = document.getElementById('deleteSelectedBtn');
                if (delBtn) {
                    document.getElementById('deleteSelectedCount').textContent = selectedRows.size;
                    delBtn.classList.toggle('d-none', selectedRows.size === 0);
                }
            }

            function setupProgressModal() {
                const progressModal = new bootstrap.Modal(document.getElementById('progressModal'));
                const cancelUploadBtn = document.getElementById('cancelUploadBtn');
                const doneBtn = document.getElementById('doneBtn');
                let uploadInProgress = false;
                let currentUpload = null;

                cancelUploadBtn.addEventListener('click', function() {
                    if (uploadInProgress && currentUpload) {
                        currentUpload.abort();
                    }
                    progressModal.hide();
                });

                doneBtn.addEventListener('click', function() {
                    progressModal.hide();
                });

                window.showUploadProgress = function(sheets) {
                    const progressContainer = document.getElementById('progress-container');
                    const errorContainer = document.getElementById('error-container');

                    progressContainer.innerHTML = '';
                    errorContainer.innerHTML = '';
                    document.getElementById('success-alert').style.display = 'none';
                    doneBtn.style.display = 'none';
                    cancelUploadBtn.disabled = false;
                    uploadInProgress = true;

                    sheets.forEach(sheet => {
                        progressContainer.innerHTML += `
                            <div class="progress-item mb-3" id="${sheet.id}-container">
                                <h6 class="d-flex align-items-center">
                                    <i class="fas fa-file-excel text-primary me-2"></i>
                                    ${sheet.displayName}
                                    <span id="${sheet.id}-icon" class="ms-auto">
                                        <i class="fas fa-circle-notch fa-spin"></i>
                                    </span>
                                </h6>
                                <div class="progress">
                                    <div id="${sheet.id}-progress" class="progress-bar progress-bar-striped progress-bar-animated" 
                                        role="progressbar" style="width: 0%"></div>
                                </div>
                                <div id="${sheet.id}-status" class="small text-muted mt-1">Initializing...</div>
                                <div id="${sheet.id}-error" class="small text-danger mt-1"></div>
                            </div>
                        `;
                    });

                    progressModal.show();
                };

                window.updateUploadProgress = function(sheetId, progress, status, isSuccess, errorMessage) {
                    const progressEl = document.getElementById(`${sheetId}-progress`);
                    const statusEl = document.getElementById(`${sheetId}-status`);
                    const iconEl = document.getElementById(`${sheetId}-icon`);
                    const errorEl = document.getElementById(`${sheetId}-error`);

                    if (progressEl && statusEl && iconEl) {
                        progressEl.style.width = `${progress}%`;

                        if (isSuccess) {
                            progressEl.classList.remove('progress-bar-animated');
                            progressEl.classList.add('bg-success');
                            statusEl.textContent = status || 'Completed successfully';
                            statusEl.classList.add('text-success');
                            iconEl.innerHTML = '<i class="fas fa-check-circle text-success"></i>';
                        } else if (progress === 100) {
                            progressEl.classList.remove('progress-bar-animated');
                            progressEl.classList.add('bg-danger');
                            statusEl.textContent = status || 'Failed';
                            statusEl.classList.add('text-danger');
                            iconEl.innerHTML = '<i class="fas fa-times-circle text-danger"></i>';

                            if (errorMessage) {
                                errorEl.textContent = errorMessage;
                                document.getElementById('error-container').innerHTML += `
                                    <div class="alert alert-danger py-2 mb-2">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        <strong>${sheetId} Error:</strong> ${errorMessage}
                                    </div>
                                `;
                            }
                        } else {
                            statusEl.textContent = status || 'Processing...';
                        }
                    }
                };

                window.completeUpload = function(successCount, totalCount) {
                    uploadInProgress = false;
                    cancelUploadBtn.disabled = true;

                    if (successCount === totalCount) {
                        document.getElementById('success-alert').style.display = 'block';
                        doneBtn.style.display = 'block';
                    } else {
                        document.getElementById('error-container').innerHTML += `
                            <div class="alert alert-warning mt-3">
                                <i class="fas fa-info-circle me-2"></i>
                                ${successCount}/${totalCount} sheets updated successfully
                            </div>
                        `;
                        doneBtn.style.display = 'block';
                    }
                };
            }

            function initializeTable() {
                buildMainTable();
                loadData(); // binds the search box once, on first load
                setupAddWarehouseModal();
                setupProgressModal();
                setupEditDeleteButtons();
                // setupEditButtons();
            }
            

            $(document).ready(function () {

                // ---- Add Inventory modal (multi-SKU) ----
                const addInventoryModalEl = document.getElementById('addInventoryModal');
                const addInventoryModal = new bootstrap.Modal(addInventoryModalEl);
                const allSkus = @json($skus);
                const knownSkus = new Set(allSkus.map(x => String(x).toLowerCase()));
                const skuOptionsHtml = '<option value=""></option>'
                    + allSkus.map(s => `<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`).join('');
                const $obLines = $('#obLines');

                function renumberLines() {
                    const $lines = $obLines.children('.ob-line');
                    $lines.each(function (i) { $(this).find('.ob-line-no').text(i + 1); });
                    $lines.find('.ob-line-remove').prop('disabled', $lines.length <= 1);
                    updateAddSummary();
                }

                function updateAddSummary() {
                    let skus = 0, units = 0;
                    $obLines.children('.ob-line').each(function () {
                        const sku = $(this).find('.ob-line-sku').val();
                        const qty = parseInt($(this).find('.ob-line-qty').val(), 10) || 0;
                        if (sku) skus++;
                        if (sku) units += qty;
                    });
                    $('#obSumSkus').text(skus);
                    $('#obSumQty').text((units > 0 ? '+' : '') + units);
                }

                function addInventoryLine(openSelect) {
                    const $line = $(`
                        <div class="ob-line">
                            <span class="ob-line-no">1</span>
                            <div>
                                <select class="form-select ob-line-sku" style="width:100%">${skuOptionsHtml}</select>
                                <div class="ob-line-preview">New SKU: <strong>&mdash;</strong></div>
                            </div>
                            <div class="ob-col-qty">
                                <input type="number" class="form-control ob-line-qty" step="1" placeholder="Qty (+ add / - reduce)" title="Positive adds to inventory, negative (e.g. -2) reduces it">
                            </div>
                            <div class="ob-col-reason">
                                <input type="text" class="form-control ob-line-reason" maxlength="1000" placeholder="Reason (optional)">
                            </div>
                            <button type="button" class="ob-line-remove" title="Remove this SKU"><i class="fas fa-trash-can"></i></button>
                        </div>`);
                    $obLines.append($line);

                    // tags: a SKU that is not in the list can be typed and added as a brand-new SKU
                    $line.find('.ob-line-sku').select2({
                        dropdownParent: $('#addInventoryModal .modal-content'),
                        placeholder: 'Search & select SKU, or type a new one',
                        width: '100%',
                        tags: true,
                        createTag: function (params) {
                            const term = $.trim(params.term || '').replace(/\s+/g, ' ');
                            if (term === '' || knownSkus.has(term.toLowerCase())) return null;
                            return { id: term.toUpperCase(), text: term.toUpperCase(), isNew: true };
                        },
                        templateResult: function (item) {
                            if (item.loading || !item.isNew) return item.text;
                            return $('<span><i class="fas fa-plus-circle text-success me-1"></i>Add new SKU: <strong></strong></span>')
                                .find('strong').text(item.text).end();
                        }
                    });

                    renumberLines();
                    const el = $obLines[0];
                    el.scrollTop = el.scrollHeight;
                    if (openSelect) $line.find('.ob-line-sku').select2('open');
                    return $line;
                }

                function resetInventoryLines() {
                    $obLines.find('.ob-line-sku').each(function () { $(this).select2('destroy'); });
                    $obLines.empty();
                    $('#addInventoryErrors').empty();
                    addInventoryLine(false);
                }

                $('#obAddLine').on('click', function () { addInventoryLine(true); });

                function refreshLinePreview($line) {
                    const v = $line.find('.ob-line-sku').val();
                    const qty = parseInt($line.find('.ob-line-qty').val(), 10) || 0;
                    const name = v ? escapeHtml(v) + ' OPENBOX' : '&mdash;';
                    const isNewSku = v && !knownSkus.has(String(v).toLowerCase());
                    const $p = $line.find('.ob-line-preview');
                    if (qty < 0) $p.html('<span class="text-danger">Reduces</span> <strong class="text-danger">' + name + '</strong> by ' + Math.abs(qty));
                    else $p.html('New SKU: <strong>' + name + '</strong>'
                        + (isNewSku ? ' <span class="badge bg-success ms-1">new SKU</span> <span class="text-muted">not in Product Master</span>' : ''));
                }
                $obLines.on('change', '.ob-line-sku', function () {
                    const $line = $(this).closest('.ob-line');
                    refreshLinePreview($line);
                    $line.removeClass('ob-invalid');
                    updateAddSummary();
                    if ($(this).val()) $line.find('.ob-line-qty').trigger('focus');
                });
                $obLines.on('input', '.ob-line-qty', function () {
                    const $line = $(this).closest('.ob-line');
                    $line.removeClass('ob-invalid');
                    refreshLinePreview($line);
                    updateAddSummary();
                });
                $obLines.on('click', '.ob-line-remove', function () {
                    const $line = $(this).closest('.ob-line');
                    if ($obLines.children('.ob-line').length <= 1) return;
                    $line.find('.ob-line-sku').select2('destroy');
                    $line.remove();
                    renumberLines();
                });
                // Enter in a row never submits: on the last row it starts the next row
                $obLines.on('keydown', '.ob-line-qty, .ob-line-reason', function (e) {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    const $line = $(this).closest('.ob-line');
                    if ($line.is(':last-child')) addInventoryLine(true);
                    else $line.next().find('.ob-line-sku').select2('open');
                });

                $('#openAddInventoryModal').on('click', function () {
                    resetInventoryLines();
                    addInventoryModal.show();
                });
                addInventoryModalEl.addEventListener('shown.bs.modal', function () {
                    $obLines.find('.ob-line-sku').first().select2('open');
                });

                $('#addInventoryForm').on('submit', function (e) {
                    e.preventDefault();

                    const $errors = $('#addInventoryErrors').empty();
                    const items = [];
                    let bad = 0;

                    $obLines.children('.ob-line').each(function () {
                        const $l = $(this);
                        const sku = $l.find('.ob-line-sku').val();
                        const qtyRaw = $l.find('.ob-line-qty').val();
                        const qty = parseInt(qtyRaw, 10);
                        $l.removeClass('ob-invalid');

                        if (!sku && !qtyRaw) return; // untouched row: ignore
                        if (!sku || !qty) {
                            $l.addClass('ob-invalid');
                            bad++;
                            return;
                        }
                        items.push({ sku: sku, quantity: qty, reason: $l.find('.ob-line-reason').val().trim() });
                    });

                    if (bad) {
                        $errors.html('<div class="alert alert-danger py-2">Each row needs a SKU and a quantity that is not 0 (highlighted in red). Use a minus (e.g. -2) to reduce inventory. Remove rows you do not need.</div>');
                        return;
                    }
                    if (!items.length) {
                        $errors.html('<div class="alert alert-danger py-2">Select at least one SKU and enter its quantity (+ to add, - to reduce).</div>');
                        return;
                    }

                    const $btn = $('#saveInventoryBtn').prop('disabled', true)
                        .html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

                    $.ajax({
                        url: '{{ route('openbox.godown.store.many') }}',
                        method: 'POST',
                        contentType: 'application/json',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: JSON.stringify({ items: items }),
                        success: function () {
                            addInventoryModal.hide();
                            loadData();
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to add inventory.';
                            if (res.errors) {
                                msg = Object.values(res.errors).flat().join('<br>');
                            }
                            $errors.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save All');
                        }
                    });
                });

                // ---- + Sales (record a sale) ----
                const addSaleModal = new bootstrap.Modal(document.getElementById('addSaleModal'));

                $('#saleSku').select2({
                    dropdownParent: $('#addSaleModal .modal-content'),
                    placeholder: 'Select SKU',
                    allowClear: true,
                    width: '100%'
                });

                $('#openAddSaleModal').on('click', function () {
                    // SKUs currently on this page (distinct, sorted)
                    const skus = Array.from(new Set(tableData.map(r => String(r.sku || '').trim()).filter(Boolean)))
                        .sort((a, b) => a.localeCompare(b));

                    const $sel = $('#saleSku').empty().append('<option value=""></option>');
                    skus.forEach(s => $sel.append($('<option>').val(s).text(s)));
                    $sel.val(null).trigger('change');

                    $('#saleValue').val('1'); // default sale value
                    $('#saleQty').val('1');   // default: 1
                    $('#saleStockHint').text('');
                    $('#saleChannel').val('ebay'); // channel is always set so margin / profit are always saved
                    $('#saleProfitPanel').addClass('d-none').empty();
                    $('#addSaleErrors').empty();
                    addSaleModal.show();
                });

                // Channel profit for one sale (same rules as the server): profit = price x margin - ship - LP,
                // GPFT = profit / price, GROI = profit / LP. eBay also shows PFT / ROI after the ads %.
                function saleProfit(item, ch, price) {
                    const cfg = (profitMeta.channels || {})[ch];
                    if (!cfg || !(price > 0)) return null;
                    const lp = Number(item && item.lp) || 0;
                    const ship = cfg.use_ship ? Math.max(0, Number(item && item.ship) || 0) : 0;
                    const profit = price * cfg.margin - ship - lp;
                    const gpft = profit / price * 100;
                    const ads = Number(cfg.ads) || 0;
                    return {
                        cfg: cfg, lp: lp, ship: ship, profit: profit, gpft: gpft,
                        groi: lp > 0 ? profit / lp * 100 : null,
                        pft: ads > 0 ? gpft - ads : null,
                        roi: ads > 0 && lp > 0 ? (profit - price * ads / 100) / lp * 100 : null
                    };
                }

                function refreshSaleProfit() {
                    const $panel = $('#saleProfitPanel');
                    const sku = String($('#saleSku').val() || '');
                    const ch = String($('#saleChannel').val() || '');
                    const price = parseFloat($('#saleValue').val());
                    if (!ch) { $panel.addClass('d-none').empty(); return; }

                    const item = tableData.find(r => String(r.sku || '').trim() === sku);
                    const p = (sku && item) ? saleProfit(item, ch, price) : null;
                    if (!p) {
                        $panel.removeClass('d-none').html('<div class="ob-pp-head">Select a SKU and enter a sale value to see the profit.</div>');
                        return;
                    }

                    const money = v => (v < 0 ? '-$' : '$') + Math.abs(v).toFixed(2);
                    const pct = v => v == null ? '-' : v.toFixed(1) + '%';
                    const tone = v => v == null ? '' : (v < 0 ? 'text-danger' : 'text-success');
                    const tile = (label, val, cls) => `<div class="ob-pp-tile"><div class="ob-pp-label">${label}</div><div class="ob-pp-val ${cls || ''}">${val}</div></div>`;

                    let html = `<div class="ob-pp-head">${escapeHtml(p.cfg.label)} &middot; margin <strong>${(p.cfg.margin * 100).toFixed(1)}%</strong> (take-home)`
                        + ` &middot; LP ${money(p.lp)}${p.cfg.use_ship ? ' &middot; Ship ' + money(p.ship) : ''}</div><div class="ob-pp-grid">`
                        + tile('PROFIT', money(p.profit), tone(p.profit))
                        + tile('GPFT', pct(p.gpft), tone(p.gpft))
                        + tile('GROI', pct(p.groi), tone(p.groi));
                    if (p.pft != null) html += tile('PFT', pct(p.pft), tone(p.pft)) + tile('ROI', pct(p.roi), tone(p.roi));
                    html += '</div>';
                    if (!(p.lp > 0)) html += '<div class="ob-pp-warn">LP is missing for this SKU, so GROI cannot be calculated.</div>';
                    $panel.removeClass('d-none').html(html);
                }

                $('#saleChannel').on('change', refreshSaleProfit);
                $('#saleValue').on('input', refreshSaleProfit);

                $('#saleSku').on('change', function () {
                    refreshSaleProfit();
                    const sku = String($(this).val() || '');
                    if (!sku) { $('#saleStockHint').text(''); return; }
                    const stock = tableData
                        .filter(r => String(r.sku || '').trim() === sku)
                        .reduce((sum, r) => sum + (Number(r.verified_stock ?? r.quantity) || 0), 0);
                    $('#saleStockHint').text('In stock: ' + stock);
                });

                $('#addSaleForm').on('submit', function (e) {
                    e.preventDefault();

                    const $errors = $('#addSaleErrors').empty();
                    const sku = $('#saleSku').val();
                    const value = parseFloat($('#saleValue').val());
                    const qtyRaw = String($('#saleQty').val()).trim();
                    const qty = Number(qtyRaw);

                    if (!sku) {
                        $errors.html('<div class="alert alert-danger py-2">Please select a SKU.</div>');
                        return;
                    }
                    if (qtyRaw === '' || !Number.isInteger(qty) || qty < 1) {
                        $errors.html('<div class="alert alert-danger py-2">Qty must be a whole number of at least 1.</div>');
                        return;
                    }
                    if (!(value > 0)) {
                        $errors.html('<div class="alert alert-danger py-2">Sale value must be greater than 0.</div>');
                        return;
                    }

                    const $btn = $('#saveSaleBtn').prop('disabled', true)
                        .html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

                    $.ajax({
                        url: '{{ route('openbox.godown.sales.store') }}',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: { sku: sku, sale_value: value, quantity: qty /* positive; the server always subtracts it */, channel: $('#saleChannel').val() || 'ebay' },
                        success: function () {
                            addSaleModal.hide();
                            refreshSalesBadges();
                            loadData(); // inventory quantity may have changed
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to record sale.';
                            if (res.errors) {
                                msg = Object.values(res.errors).flat().join('<br>');
                            }
                            $errors.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save');
                        }
                    });
                });

                // ---- Audit report (post-action audit) + audit history ----
                const AUDIT_QUESTIONS = @json($auditQuestions);
                const auditModal = new bootstrap.Modal(document.getElementById('auditModal'));
                const auditHistModal = new bootstrap.Modal(document.getElementById('auditHistoryModal'));
                const $auditSku = $('#auditSku');
                let auditToken = '';
                let auditRowKey = '';
                let auditSending = false;
                let auditSeq = 0;

                $auditSku.select2({
                    dropdownParent: $('#auditModal .modal-content'),
                    placeholder: 'Select the listing (SKU) to audit',
                    allowClear: true,
                    width: '100%'
                });

                function obToast(msg) {
                    $('#obToast').stop(true, true).text(msg).fadeIn(150).delay(2500).fadeOut(300);
                }

                function ynGroup(name) {
                    return `<div class="btn-group" role="group">
                        <input type="radio" class="btn-check" name="${name}" id="${name}-yes" value="yes" autocomplete="off">
                        <label class="btn btn-outline-success" for="${name}-yes">Yes</label>
                        <input type="radio" class="btn-check" name="${name}" id="${name}-no" value="no" autocomplete="off">
                        <label class="btn btn-outline-danger" for="${name}-no">No</label>
                    </div>`;
                }

                function renumberAuditCustom() {
                    const base = Object.keys(AUDIT_QUESTIONS).length;
                    $('#auditCustom .ob-aq').each(function (i) { $(this).find('.ob-aq-no').text(base + i + 1); });
                }

                function addAuditQuestion(focus) {
                    const id = 'aqc' + (++auditSeq);
                    const $q = $(`<div class="ob-aq custom">
                        <div class="ob-aq-no"></div>
                        <input type="text" class="form-control form-control-sm ob-aq-input" maxlength="255" placeholder="Type your question">
                        <div class="ob-aq-tools">${ynGroup(id)}
                            <button type="button" class="btn btn-sm btn-outline-secondary ob-aq-remove" title="Remove question"><i class="fas fa-times"></i></button>
                        </div>
                    </div>`);
                    $('#auditCustom').append($q);
                    renumberAuditCustom();
                    if (focus) $q.find('.ob-aq-input').trigger('focus');
                }

                function resetAudit(sku, rowKey) {
                    auditToken = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : (Date.now().toString(36) + Math.random().toString(36).slice(2, 14));
                    auditRowKey = rowKey || '';
                    auditSending = false;

                    $('#auditErrors').empty();
                    $('#auditRemarks').val('');
                    $('#auditCustom').empty();
                    $('#auditChecklist').html(Object.entries(AUDIT_QUESTIONS).map(([no, text]) =>
                        `<div class="ob-aq" data-no="${no}"><div class="ob-aq-no">${no}</div>
                            <div class="ob-aq-text">${escapeHtml(text)}</div>${ynGroup('aq' + no)}</div>`).join(''));

                    const skus = Array.from(new Set(tableData.map(r => String(r.sku || '').trim()).filter(Boolean)))
                        .sort((a, b) => a.localeCompare(b));
                    $auditSku.empty().append('<option value=""></option>');
                    skus.forEach(v => $auditSku.append($('<option>').val(v).text(v)));
                    $auditSku.val(sku || null).trigger('change');

                    $('#submitAuditBtn').prop('disabled', false).html('<i class="fas fa-check me-1"></i> Submit Audit');
                }

                function openAudit(rowKey) {
                    let key = rowKey || '';
                    if (!key && selectedRows.size === 1) key = Array.from(selectedRows)[0]; // exactly one ticked row = the listing
                    const row = key ? tableData.find(r => `${r.source}:${r.id}` === key) : null;
                    resetAudit(row ? String(row.sku).trim() : '', row ? key : '');
                    auditModal.show();
                }

                $('#openAuditModal').on('click', function () { openAudit(''); });
                $(document).on('click', '.audit-row-btn', function () { openAudit(String($(this).data('key'))); });
                $('#auditAddQuestion').on('click', function () { addAuditQuestion(true); });
                $('#auditCustom').on('click', '.ob-aq-remove', function () { $(this).closest('.ob-aq').remove(); renumberAuditCustom(); });
                $('#auditModal').on('change', '.btn-check', function () {
                    $(this).closest('.ob-aq').removeClass('is-yes is-no').addClass(this.value === 'yes' ? 'is-yes' : 'is-no');
                });
                // picking a different SKU drops the row that was pre-selected from the grid
                $auditSku.on('change', function () {
                    const row = auditRowKey ? tableData.find(r => `${r.source}:${r.id}` === auditRowKey) : null;
                    if (row && String(row.sku).trim() !== String($(this).val() || '')) auditRowKey = '';
                });

                $('#submitAuditBtn').on('click', function () {
                    if (auditSending) return; // no double submit
                    const $err = $('#auditErrors').empty();
                    const fail = msg => $err.html('<div class="alert alert-danger py-2">' + msg + '</div>');

                    const sku = String($auditSku.val() || '').trim();
                    if (!sku) return fail('Please select the listing (SKU) being audited.');

                    const answers = {};
                    let missing = false;
                    Object.keys(AUDIT_QUESTIONS).forEach(no => {
                        const v = $(`input[name="aq${no}"]:checked`).val();
                        if (!v) missing = true; else answers[no] = v;
                    });
                    if (missing) return fail('Please answer every checklist question (Yes / No).');

                    const custom = [];
                    let customBad = false;
                    $('#auditCustom .ob-aq').each(function () {
                        const q = $.trim($(this).find('.ob-aq-input').val());
                        const a = $(this).find('.btn-check:checked').val();
                        if (!q || !a) { customBad = true; return; }
                        custom.push({ question: q, answer: a });
                    });
                    if (customBad) return fail('Each added question needs its text and a Yes / No answer (or remove it).');

                    const row = (auditRowKey && tableData.find(r => `${r.source}:${r.id}` === auditRowKey))
                        || tableData.find(r => String(r.sku).trim() === sku);

                    auditSending = true;
                    const $btn = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Submitting...');

                    $.ajax({
                        url: '{{ route('openbox.godown.audits.store') }}',
                        method: 'POST',
                        contentType: 'application/json',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
                        data: JSON.stringify({
                            token: auditToken, sku: sku,
                            source: row ? row.source : null, row_id: row ? row.id : null,
                            answers: answers, custom: custom, remarks: $('#auditRemarks').val() || ''
                        }),
                        success: function () {
                            auditModal.hide();
                            obToast('Audit submitted for ' + sku);
                            loadData(); // the AUDITOR column picks up the new audit
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to submit the audit.';
                            if (res.errors) msg = Object.values(res.errors).flat().join('<br>');
                            if (res.duplicate) { // already saved: nothing more to send, refresh the grid
                                loadData();
                                $btn.prop('disabled', true).html('<i class="fas fa-check me-1"></i> Already submitted');
                                $err.html('<div class="alert alert-warning py-2">' + escapeHtml(msg) + '</div>');
                                return;
                            }
                            $err.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                            auditSending = false;
                            $btn.prop('disabled', false).html('<i class="fas fa-check me-1"></i> Submit Audit');
                        }
                    });
                });

                // ---- Audit history (read-only) ----
                let auditRows = [];

                function ansBadge(a) { return `<span class="ob-ans ${a === 'yes' ? 'yes' : 'no'}">${a === 'yes' ? 'Yes' : 'No'}</span>`; }

                function auditRef(a) {
                    const src = { openbox: 'OB inventory', inventory: 'Inventory', incoming: 'Incoming' }[a.source] || a.source || '';
                    return escapeHtml(a.sku) + (src ? ` <span class="text-muted small">(${escapeHtml(src)}${a.row_id ? ' #' + a.row_id : ''})</span>` : '');
                }

                function renderAuditList() {
                    const q = String($('#auditHistSearch').val() || '').toLowerCase().trim();
                    const rows = auditRows.filter(a => !q || String(a.sku).toLowerCase().includes(q) || String(a.auditor_name || '').toLowerCase().includes(q));
                    $('#auditHistCount').text(rows.length);
                    $('#auditHistBody').html(rows.length ? rows.map(a => `
                        <tr class="ob-hist-row" data-id="${a.id}">
                            <td class="text-muted">${a.id}</td>
                            <td class="text-nowrap">${escapeHtml(formatDateTime(a.audited_at))}</td>
                            <td class="fw-semibold">${escapeHtml(a.auditor_name)}</td>
                            <td>${auditRef(a)}</td>
                            <td class="text-center text-success fw-bold">${a.yes_count}</td>
                            <td class="text-center text-danger fw-bold">${a.no_count}</td>
                            <td class="small text-muted">${escapeHtml(String(a.remarks || '').slice(0, 60))}</td>
                            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-dark">View</button></td>
                        </tr>`).join('') : '<tr><td colspan="8" class="text-center text-muted py-4">No audit reports yet</td></tr>');
                }

                function showAuditDetail(id) {
                    const a = auditRows.find(r => String(r.id) === String(id));
                    if (!a) return;
                    const items = a.items || [];
                    const std = items.filter(i => !i.custom), extra = items.filter(i => i.custom);
                    const block = list => list.map(i => `
                        <div class="ob-aq ${i.answer === 'yes' ? 'is-yes' : 'is-no'}">
                            <div class="ob-aq-no">${i.no}</div><div class="ob-aq-text">${escapeHtml(i.question)}</div>${ansBadge(i.answer)}
                        </div>`).join('');
                    $('#auditHistDetail').html(`
                        <div class="d-flex flex-wrap gap-3 mb-2">
                            <div><div class="text-muted small">Auditor</div><div class="fw-bold">${escapeHtml(a.auditor_name)}</div></div>
                            <div><div class="text-muted small">Audit date &amp; time</div><div class="fw-bold">${escapeHtml(formatDateTime(a.audited_at))}</div></div>
                            <div><div class="text-muted small">Listing / action reference</div><div class="fw-bold">${auditRef(a)}</div></div>
                            <div><div class="text-muted small">Result</div><div><span class="text-success fw-bold">${a.yes_count} Yes</span> &middot; <span class="text-danger fw-bold">${a.no_count} No</span></div></div>
                            <div class="ms-auto text-muted small align-self-end">Audit #${a.id} &middot; read-only</div>
                        </div>
                        <div class="ob-audit-section">Checklist</div>${block(std)}
                        ${extra.length ? '<div class="ob-audit-section">Additional questions</div>' + block(extra) : ''}
                        ${a.remarks ? '<div class="ob-audit-section">Remarks</div><div class="border rounded p-2 bg-light">' + escapeHtml(a.remarks) + '</div>' : ''}
                    `);
                    $('#auditHistList').addClass('d-none');
                    $('#auditHistDetail').removeClass('d-none');
                    $('#auditHistBack').removeClass('d-none');
                }

                function showAuditList() {
                    $('#auditHistDetail').addClass('d-none').empty();
                    $('#auditHistList').removeClass('d-none');
                    $('#auditHistBack').addClass('d-none');
                }

                // sku = '' -> every audit; sku = 'X' -> only that row's audits (red triangle in the AUDITOR column)
                function openAuditHistory(sku) {
                    showAuditList();
                    $('#auditHistSearch').val('');
                    $('#auditHistTitle').text(sku ? 'Audit History \u2014 ' + sku : 'Audit History');
                    $('#auditHistBody').html('<tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr>');
                    auditHistModal.show();
                    $.getJSON('{{ route('openbox.godown.audits.list') }}', sku ? { sku: sku } : {}, function (res) {
                        auditRows = res.data || [];
                        renderAuditList();
                    }).fail(function () {
                        $('#auditHistBody').html('<tr><td colspan="8" class="text-center text-danger py-4">Failed to load audit history</td></tr>');
                    });
                }
                $('#openAuditHistory').on('click', function () { openAuditHistory(''); });
                $(document).on('click keydown', '.ob-audit-tri', function (e) {
                    if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
                    e.preventDefault();
                    openAuditHistory(String($(this).data('sku')));
                });
                $('#auditHistSearch').on('input', renderAuditList);
                $('#auditHistBody').on('click', '.ob-hist-row', function () { showAuditDetail($(this).data('id')); });
                $('#auditHistBack').on('click', showAuditList);

                // ---- Marketplace checkboxes (eBay / Reverb / Vinted / Depop) ----
                $(document).on('change', '.channel-check', function () {
                    const box = this;
                    const channel = String($(box).data('channel'));
                    const key = String($(box).data('key'));
                    const item = tableData.find(r => `${r.source}:${r.id}` === key);
                    if (!item) return;

                    const checked = box.checked;
                    box.disabled = true;

                    $.ajax({
                        url: '{{ route('openbox.godown.channel') }}',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: { sku: item.sku, channel: channel, checked: checked ? 1 : 0 },
                        success: function () {
                            // rows sharing this SKU share the flags
                            tableData.forEach(r => { if (String(r.sku).toUpperCase().trim() === String(item.sku).toUpperCase().trim()) r['ch_' + channel] = checked; });
                            $(`.channel-check[data-channel="${channel}"]`).each(function () {
                                const other = tableData.find(r => `${r.source}:${r.id}` === String($(this).data('key')));
                                if (other && other.sku === item.sku) this.checked = checked;
                            });
                            updateBadges();
                        },
                        error: function () {
                            box.checked = !checked;
                            alert('Failed to save.');
                        },
                        complete: function () {
                            box.disabled = false;
                        }
                    });
                });

                // ---- History dot (USER column) ----
                const historyModal = new bootstrap.Modal(document.getElementById('historyModal'));
                const actionLabels = { added: 'Added', reduced: 'Reduced', sale: 'Sale', returned: 'Return', edited: 'Edited', bulk_edit: 'Bulk edit', created: 'Created', deleted: 'Deleted' };

                function openHistory(dot) {
                    const sku = String(dot.dataset.sku || '');
                    const item = tableData.find(r => String(r.source) === String(dot.dataset.source) && String(r.id) === String(dot.dataset.id));

                    $('#historySku').text(sku);
                    $('#historyBody').html('<tr><td colspan="5" class="text-center text-muted">Loading...</td></tr>');
                    historyModal.show();

                    $.ajax({
                        url: '{{ route('openbox.godown.history') }}',
                        method: 'GET',
                        data: { sku: sku },
                        headers: { 'Accept': 'application/json' },
                        success: function (res) {
                            const rows = (res.data || []).slice();

                            // Rows created before logging existed: show their original entry from the row itself.
                            if (item && !rows.some(r => r.action === 'added' || r.action === 'returned')) {
                                rows.push({
                                    action: 'created',
                                    old_qty: null,
                                    new_qty: item.verified_stock ?? item.quantity ?? null,
                                    new_reason: item.reason || '',
                                    user: item.approved_by || '-',
                                    at: item.approved_at || ''
                                });
                            }

                            if (!rows.length) {
                                $('#historyBody').html('<tr><td colspan="5" class="text-center text-muted">No history</td></tr>');
                                return;
                            }

                            $('#historyBody').html(rows.map(r => {
                                const qty = r.old_qty != null && r.new_qty != null
                                    ? `${r.old_qty} → ${r.new_qty}`
                                    : (r.new_qty != null ? String(r.new_qty) : '-');
                                return `<tr>
                                    <td class="text-nowrap">${escapeHtml(formatDateTime(r.at))}</td>
                                    <td>${escapeHtml(r.user || '-')}</td>
                                    <td>${escapeHtml(actionLabels[r.action] || r.action)}</td>
                                    <td>${escapeHtml(qty)}</td>
                                    <td>${escapeHtml(r.new_reason || '-')}</td>
                                </tr>`;
                            }).join(''));
                        },
                        error: function () {
                            $('#historyBody').html('<tr><td colspan="5" class="text-center text-danger">Failed to load history.</td></tr>');
                        }
                    });
                }

                $(document).on('click', '.ob-hist-dot', function () { openHistory(this); });
                $(document).on('keydown', '.ob-hist-dot', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openHistory(this); }
                });

                // ---- SPRICE inline edit: live profit recalculation + save ----
                function findRowByKey(key) {
                    return tableData.find(r => `${r.source}:${r.id}` === key);
                }

                $(document).on('input', '.sprice-input', function () {
                    const item = findRowByKey(String($(this).data('key')));
                    if (!item) return;
                    const p = calcProfits(item, this.value);
                    const tr = this.closest('.tabulator-row');
                    [['gpft', p && p.gpft], ['pft', p && p.pft], ['groi', p && p.groi], ['roi', p && p.roi]].forEach(([name, val]) => {
                        const el = tr && tr.querySelector('.pf-' + name);
                        if (!el) return;
                        el.className = 'pf-' + name + (val == null ? '' : ' fw-semibold ' + (val < 0 ? 'text-danger' : 'text-success'));
                        el.textContent = val == null ? '-' : val.toFixed(1) + '%';
                    });
                });

                $(document).on('change', '.sprice-input', function () {
                    const input = this;
                    const item = findRowByKey(String($(input).data('key')));
                    if (!item) return;

                    const raw = input.value.trim();
                    input.disabled = true;

                    $.ajax({
                        url: '{{ route('openbox.godown.sprice') }}',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        data: { sku: item.sku, sprice: raw === '' ? '' : raw },
                        success: function (res) {
                            if (res.cleared) {
                                // back to default: eBay price x 0.80
                                item.sprice_saved = false;
                                item.sprice = item.ebay_price != null
                                    ? Math.round(item.ebay_price * (profitMeta.sprice_factor || 0.8) * 100) / 100
                                    : null;
                                input.value = item.sprice != null ? item.sprice.toFixed(2) : '';
                                input.classList.remove('sprice-saved');
                                $(input).trigger('input');
                            } else {
                                item.sprice_saved = true;
                                item.sprice = res.sprice;
                                input.classList.add('sprice-saved');
                            }
                        },
                        error: function (xhr) {
                            alert((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save SPRICE.');
                            input.value = item.sprice != null ? Number(item.sprice).toFixed(2) : '';
                            $(input).trigger('input');
                        },
                        complete: function () {
                            input.disabled = false;
                        }
                    });
                });

                // ---- Selection (checkboxes) + bulk edit ----
                $(document).on('change', '.row-select', function () {
                    const key = String($(this).data('key'));
                    this.checked ? selectedRows.add(key) : selectedRows.delete(key);
                    updateSelectionUI();
                });

                // Header checkbox selects / clears every row currently shown (respects search filter)
                $(document).on('change', '#selectAllRows', function () {
                    const on = this.checked;
                    (shownData || []).forEach(r => { on ? selectedRows.add(r._key) : selectedRows.delete(r._key); });
                    document.querySelectorAll('#inventoryTabulator .row-select').forEach(b => {
                        b.checked = selectedRows.has(String(b.dataset.key));
                    });
                    updateSelectionUI();
                });

                // ---- Edit row modal: the pen on a ticked row edits ALL ticked rows (bulk) ----
                const editRowModal = new bootstrap.Modal(document.getElementById('editRowModal'));
                let editBulkItems = null; // null = single-row edit, array = bulk edit of selected rows

                $(document).on('click', '.edit-row-btn', function () {
                    const source = String($(this).data('source'));
                    const id = String($(this).data('id'));
                    const key = `${source}:${id}`;
                    const item = tableData.find(r => String(r.source) === source && String(r.id) === id);
                    if (!item) return;

                    $('#editRowErrors').empty();

                    if (selectedRows.has(key) && selectedRows.size > 1) {
                        // Bulk: apply to every ticked row; empty fields keep their current value
                        editBulkItems = Array.from(selectedRows).map(k => {
                            const [s, i] = k.split(':');
                            return { source: s, id: parseInt(i, 10) };
                        });
                        $('#editRowTitle').text(`Edit ${editBulkItems.length} selected rows`);
                        $('#editRowSku').val(`${editBulkItems.length} rows selected`);
                        $('#editRowQty').val('').prop('required', false).attr('placeholder', 'Leave empty to keep current');
                        $('#editRowReason').val('').attr('placeholder', 'Leave empty to keep current');
                        $('#editRowQtyStar').addClass('d-none');
                        $('#editRowBulkHint').removeClass('d-none');
                    } else {
                        editBulkItems = null;
                        $('#editRowTitle').text('Edit Inventory');
                        $('#editRowSource').val(source);
                        $('#editRowId').val(id);
                        $('#editRowSku').val(item.sku || '');
                        $('#editRowQty').val(item.verified_stock ?? item.quantity ?? 0).prop('required', true).attr('placeholder', '');
                        $('#editRowReason').val(item.reason || '').attr('placeholder', 'Optional');
                        $('#editRowQtyStar').removeClass('d-none');
                        $('#editRowBulkHint').addClass('d-none');
                    }

                    editRowModal.show();
                });

                // ---- Delete: the trash on a ticked row deletes ALL ticked rows ----
                const selectedItems = () => Array.from(selectedRows).map(k => {
                    const [s, i] = k.split(':');
                    return { source: s, id: parseInt(i, 10) };
                });

                $(document).on('click', '#deleteSelectedBtn', function () {
                    const items = selectedItems();
                    if (!items.length) return;
                    deleteRows(items, `${items.length} selected row(s)`, $(this));
                });

                $(document).on('click', '.delete-row-btn', function () {
                    const $btn = $(this);
                    const source = String($btn.data('source'));
                    const id = String($btn.data('id'));
                    const key = `${source}:${id}`;

                    // A ticked row's trash deletes every ticked row (bulk); an un-ticked row deletes just itself
                    if (selectedRows.has(key)) {
                        const items = selectedItems();
                        deleteRows(items, items.length === 1 ? 'the selected row' : `${items.length} selected rows`, $btn);
                        return;
                    }
                    const item = tableData.find(r => String(r.source) === source && String(r.id) === id);
                    deleteRows([{ source: source, id: parseInt(id, 10) }], `"${item ? item.sku : 'this row'}"`, $btn);
                });

                function deleteRows(items, what, $btn) {
                    if (!confirm(`Delete ${what}? This cannot be undone.`)) return;

                    $btn.prop('disabled', true);
                    $.ajax({
                        url: '{{ route('openbox.godown.delete') }}',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify({ items: items }),
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        success: function () {
                            items.forEach(i => selectedRows.delete(`${i.source}:${i.id}`));
                            $btn.prop('disabled', false);
                            loadData();
                        },
                        error: function (xhr) {
                            $btn.prop('disabled', false);
                            alert((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to delete.');
                        }
                    });
                }

                $('#editRowForm').on('submit', function (e) {
                    e.preventDefault();

                    const $errors = $('#editRowErrors').empty();
                    const qtyRaw = $('#editRowQty').val().trim();
                    const qty = parseInt(qtyRaw, 10);
                    const reasonRaw = $('#editRowReason').val().trim();
                    const bulk = editBulkItems !== null;

                    if (bulk && qtyRaw === '' && reasonRaw === '') {
                        $errors.html('<div class="alert alert-danger py-2">Enter a quantity and/or a reason.</div>');
                        return;
                    }
                    if ((!bulk || qtyRaw !== '') && (isNaN(qty) || qty < 0)) {
                        $errors.html('<div class="alert alert-danger py-2">Quantity must be 0 or more.</div>');
                        return;
                    }

                    const $btn = $('#saveEditRowBtn').prop('disabled', true)
                        .html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

                    const request = bulk
                        ? {
                            url: '{{ route('openbox.godown.bulk') }}',
                            method: 'POST',
                            contentType: 'application/json',
                            data: JSON.stringify({
                                items: editBulkItems,
                                quantity: qtyRaw === '' ? null : qty,
                                reason: reasonRaw === '' ? null : reasonRaw
                            })
                        }
                        : {
                            url: '/openbox-godown/' + encodeURIComponent($('#editRowSource').val()) + '/' + encodeURIComponent($('#editRowId').val()),
                            method: 'PUT',
                            data: { quantity: qty, reason: $('#editRowReason').val() }
                        };

                    $.ajax(Object.assign(request, {
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                            'Accept': 'application/json'
                        },
                        success: function () {
                            editRowModal.hide();
                            if (bulk) selectedRows.clear();
                            loadData();
                        },
                        error: function (xhr) {
                            const res = xhr.responseJSON || {};
                            let msg = res.message || 'Failed to update row.';
                            if (res.errors) {
                                msg = Object.values(res.errors).flat().join('<br>');
                            }
                            $errors.html('<div class="alert alert-danger py-2">' + msg + '</div>');
                        },
                        complete: function () {
                            $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Update');
                        }
                    }));
                });

                $('#incomingForm').on('submit', function (e) {
                    e.preventDefault();

                    const formData = $(this).serialize();

                    $.ajax({
                        url: '{{ route("incoming.store") }}',
                        method: 'POST',
                        data: formData,
                        success: function (response) {
                            $('#addWarehouseModal').modal('hide');
                            loadData(); // Reload after store
                            $('#incomingForm')[0].reset(); // Optional: clear form
                        },
                        error: function (xhr) {
                            console.log(xhr.responseJSON);
                            alert('Error storing purchase order.');
                        }
                    });
                });

                $('#sku').select2({
                    dropdownParent: $('#addWarehouseModal'),
                    placeholder: "Select SKU",
                    allowClear: true
                });
                
                // Auto-fill Parent when select sku
                $('#sku').on('change', function () {
                    const parent = $(this).find('option:selected').data('parent');
                    $('#parent').val(parent || '');
                });

               

               
                $(document).on('click', '#openAddWarehouseModal', function () {
                    $('#incomingForm')[0].reset(); // Only resets for add
                    $('#warehouseId').val('');
                    $('#warehouseModalLabel').text('Create Incoming');
                    // $('#warehouseGroup').val('').trigger('change');

                    // Auto-fill PO number and date when modal is shown
                    // const today = new Date();
                    // const formattedDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
                    const ohioTime = new Date(
                        new Intl.DateTimeFormat('en-US', {
                            timeZone: 'America/New_York',
                            year: 'numeric',
                            month: '2-digit',
                            day: '2-digit',
                        }).format(new Date())
                    );

                    // Format to YYYY-MM-DD for input field
                    const yyyy = ohioTime.getFullYear();
                    const mm = String(ohioTime.getMonth() + 1).padStart(2, '0');
                    const dd = String(ohioTime.getDate()).padStart(2, '0');
                    const formattedDate = `${yyyy}-${mm}-${dd}`;

                    $('#date').val(formattedDate);

                    $('#addWarehouseModal').modal('show');
                });

            });


            function loadData() {
                $.ajax({
                    url: '/openbox-godown',
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    beforeSend: function () {
                        $('#rainbow-loader').show(); 
                    },
                    success: function (response) {
                        tableData = response.data || [];
                        tableData.forEach(r => { r._key = `${r.source}:${r.id}`; });
                        if (response.meta) {
                            profitMeta = response.meta;
                            setSalesBadges(response.meta.sales_qty, response.meta.sales_value);
                        }
                        // drop selections for rows that no longer exist
                        const existing = new Set(tableData.map(r => `${r.source}:${r.id}`));
                        Array.from(selectedRows).forEach(k => { if (!existing.has(k)) selectedRows.delete(k); });
                        if (!searchBound) { setupSearch(); searchBound = true; }
                        applyFilters(); // keeps the current search + Inv filter choice after a refresh
                        $('#rainbow-loader').hide();
                    },
                    error: function(xhr) {
                        console.error("Load error:", xhr.responseText);
                    }
                });
            }

            
            // ---- Main grid (Tabulator) ----
            let obTable = null;
            let obBuilt = false;
            let obPending = null;

            const obQty = d => Number(d.verified_stock ?? d.quantity) || 0;
            const obNum = v => (v == null || v === '' || isNaN(Number(v))) ? null : Number(v);

            // sorter that compares a value derived from each row's data (nulls sort first)
            function obSorter(fn) {
                return function (a, b, aRow, bRow) {
                    let x = fn(aRow.getData()), y = fn(bRow.getData());
                    if (typeof x === 'string' || typeof y === 'string') {
                        x = String(x ?? '').toLowerCase(); y = String(y ?? '').toLowerCase();
                    } else {
                        x = x == null ? -Infinity : x; y = y == null ? -Infinity : y;
                    }
                    return x === y ? 0 : (x > y ? 1 : -1);
                };
            }

            // priceField 'sprice' = the S columns; 'ebay_price' = profit at the current price.
            // The cell class differs so editing SPRICE never overwrites the current-price cells.
            function obProfitCol(title, key, priceField = 'sprice') {
                const name = priceField === 'sprice' ? key : 'cur-' + key;
                const value = d => { const p = calcProfits(d, d[priceField]); return p ? p[key] : null; };
                return {
                    title: title, field: 'pf_' + name, headerSort: true,
                    sorter: obSorter(value),
                    formatter: c => profitCellHtml(value(c.getData()), name)
                };
            }

            function buildMainTable() {
                if (obTable) return;

                const channelCol = (title, ch) => ({
                    title: title, field: 'ch_' + ch,
                    sorter: obSorter(d => d['ch_' + ch] ? 1 : 0),
                    formatter: c => {
                        const d = c.getData();
                        return `<input type="checkbox" class="form-check-input channel-check" data-key="${escapeHtml(d._key)}" data-channel="${ch}" ${d['ch_' + ch] ? 'checked' : ''}>`;
                    }
                });

                obTable = new Tabulator('#inventoryTabulator', {
                    data: [],
                    index: '_key',
                    // same grid behaviour as /amazon-ads/all: auto-fit columns, page scroll with a sticky header,
                    // frozen checkbox/image/SKU, sort by clicking the arrow icon
                    layout: 'fitColumns', // columns share the full width, so everything fits on one screen
                    layoutColumnsOnNewData: true,
                    height: false,
                    placeholder: 'No records found',
                    pagination: true,
                    paginationSize: 100,
                    paginationSizeSelector: [25, 50, 100, 250, 500, 1000],
                    paginationCounter: 'rows',
                    paginationButtonCount: 10,
                    headerSortClickElement: 'icon',
                    columnDefaults: { hozAlign: 'center', headerHozAlign: 'center', cssClass: 'ob-c', minWidth: 44 },
                    columns: [
                        {
                            title: '', field: '_sel', width: 40, minWidth: 40, widthGrow: 0, headerSort: false, frozen: true,
                            titleFormatter: () => '<input type="checkbox" class="form-check-input" id="selectAllRows" title="Select all">',
                            formatter: c => {
                                const k = c.getData()._key;
                                return `<input type="checkbox" class="form-check-input row-select" data-key="${escapeHtml(k)}" ${selectedRows.has(k) ? 'checked' : ''}>`;
                            }
                        },
                        {
                            title: 'IMAGE', field: 'image_url', headerSort: false, frozen: true, width: 52, minWidth: 52,
                            formatter: c => {
                                const imgUrl = String(c.getValue() || '').trim();
                                return imgUrl
                                    ? `<img class="sku-thumb" src="${escapeHtml(imgUrl)}" alt="" loading="lazy" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';"><span class="text-muted small" style="display:none">—</span>`
                                    : '<span class="text-muted small">—</span>';
                            }
                        },
                        { title: 'SKU', field: 'sku', minWidth: 150, widthGrow: 4, frozen: true, hozAlign: 'left', cssClass: 'ob-l', sorter: obSorter(d => String(d.sku || '')), formatter: c => escapeHtml(c.getValue() || '-') },
                        {
                            title: 'EBAY PRC', field: 'ebay_price', minWidth: 64, sorter: obSorter(d => obNum(d.ebay_price)),
                            formatter: c => c.getValue() != null ? '$' + Number(c.getValue()).toFixed(2) : '-'
                        },
                        obProfitCol('PFT', 'pft', 'ebay_price'),
                        obProfitCol('ROI', 'roi', 'ebay_price'),
                        {
                            title: 'SPRICE', field: 'sprice', minWidth: 84, widthGrow: 1.5, sorter: obSorter(d => obNum(d.sprice)),
                            formatter: c => {
                                const d = c.getData();
                                return `<input type="number" step="0.01" min="0"
                                    class="form-control form-control-sm sprice-input ${d.sprice_saved ? 'sprice-saved' : ''}"
                                    data-key="${escapeHtml(d._key)}" data-sku="${escapeHtml(d.sku)}"
                                    value="${d.sprice != null ? Number(d.sprice).toFixed(2) : ''}" placeholder="-">`;
                            }
                        },
                        obProfitCol('S GPFT', 'gpft'),
                        obProfitCol('S PFT', 'pft'),
                        obProfitCol('S GROI', 'groi'),
                        obProfitCol('S ROI', 'roi'),
                        { title: 'QUANTITY', field: 'quantity', sorter: obSorter(obQty), formatter: c => String(obQty(c.getData())) },
                        channelCol('EBAY', 'ebay'),
                        channelCol('REVERB', 'reverb'),
                        channelCol('VINTED', 'vinted'),
                        channelCol('DEPOP', 'depop'),
                        {
                            title: 'WAREHOUSE', field: 'warehouse', minWidth: 84,
                            sorter: obSorter(d => shortWarehouseName(d.warehouse && d.warehouse.name)),
                            formatter: c => escapeHtml(shortWarehouseName((c.getData().warehouse || {}).name))
                        },
                        {
                            title: 'USER', field: 'approved_by', minWidth: 84, sorter: obSorter(d => firstName(d.approved_by)),
                            formatter: c => {
                                const d = c.getData();
                                return `<span class="text-nowrap">${escapeHtml(firstName(d.approved_by))}
                                    <span class="ob-hist-dot" role="button" tabindex="0" title="History"
                                        data-sku="${escapeHtml(d.sku)}" data-source="${escapeHtml(d.source)}" data-id="${escapeHtml(d.id)}"></span></span>`;
                            }
                        },
                        {
                            title: 'DATE', field: 'approved_at', minWidth: 104, widthGrow: 1.5, sorter: obSorter(d => String(d.approved_at || '')),
                            formatter: c => formatDateTime(c.getValue())
                        },
                        {
                            title: 'AUDITOR', field: 'last_auditor', minWidth: 84,
                            sorter: obSorter(d => firstName(d.last_auditor)),
                            formatter: c => {
                                const d = c.getData();
                                if (!d.last_auditor) return '<span class="text-muted">-</span>';
                                const tip = 'Last audit ' + formatDateTime(d.last_audited_at) + ' (' + (d.audit_count || 1) + ' audit' + ((d.audit_count || 1) > 1 ? 's' : '') + ')';
                                return `<span class="text-nowrap" title="${escapeHtml(tip)}">${escapeHtml(firstName(d.last_auditor))}`
                                    + `<span class="ob-audit-tri" role="button" tabindex="0" title="View this row's audit history" data-sku="${escapeHtml(d.sku)}"></span></span>`;
                            }
                        },
                        {
                            title: 'ACTION', field: '_act', width: 92, minWidth: 92, widthGrow: 0, headerSort: false,
                            formatter: c => {
                                const d = c.getData();
                                return `<button type="button" class="btn btn-sm btn-outline-primary edit-row-btn"
                                        data-source="${escapeHtml(d.source)}" data-id="${escapeHtml(d.id)}" title="Edit"><i class="fas fa-pen"></i></button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-row-btn ms-1"
                                        data-source="${escapeHtml(d.source)}" data-id="${escapeHtml(d.id)}" title="Delete"><i class="fas fa-trash"></i></button>`;
                            }
                        }
                    ].concat(CAN_AUDIT ? [
                        {
                            title: 'AUDIT', field: '_audit', width: 56, minWidth: 56, widthGrow: 0, headerSort: false,
                            formatter: c => `<button type="button" class="btn btn-sm btn-outline-warning audit-row-btn" data-key="${escapeHtml(c.getData()._key)}" title="Audit this listing"><i class="fas fa-clipboard-check"></i></button>`
                        }
                    ] : [])
                });

                obTable.on('tableBuilt', function () {
                    obBuilt = true;
                    if (obPending) { obTable.setData(obPending); obPending = null; }
                });
                obTable.on('renderComplete', updateSelectionUI);
            }

            function renderTable(data) {
                shownData = data;
                updateBadges();

                if (!obBuilt) { obPending = data; updateSelectionUI(); return; }
                // replaceData keeps the current page / sort / scroll position across refreshes and filter changes
                obTable.replaceData(data).then(updateSelectionUI);
            }

            function setupSearch() {
                const searchInput = document.getElementById('customSearch');
                const clearButton = document.getElementById('clearSearch');

                searchInput.addEventListener('input', debounce(function() {
                    applyFilters();
                }, 300));

                clearButton.addEventListener('click', function() {
                    searchInput.value = '';
                    applyFilters();
                });
            }

            // Search box + Inv filter dropdown -> rows to render
            function applyFilters() {
                const term = (document.getElementById('customSearch').value || '').toLowerCase().trim();
                const inv = document.getElementById('invFilter').value;

                const rows = tableData.filter(item => {
                    const qty = Number(item.verified_stock ?? item.quantity) || 0;
                    if (inv === 'gt0' && !(qty > 0)) return false;
                    if (inv === 'eq0' && qty !== 0) return false;
                    if (!term) return true;
                    return Object.values(item).some(value => String(value).toLowerCase().includes(term));
                });

                renderTable(rows);
            }

            document.getElementById('invFilter').addEventListener('change', applyFilters);


            function setupAddWarehouseModal() {
                const modal = document.getElementById('addProductModal');
                const saveBtn = document.getElementById('saveProductBtn');
                const refreshParentsBtn = document.getElementById('refreshParents');

                $(saveBtn).off('click');

            }

            function setupEditDeleteButtons() {
                // EDIT BUTTON
                $(document).on('click', '.edit-btn', function () {
                    const id = $(this).data('id');
                    const warehouse = tableData.find(w => w.id == id);

                    if (warehouse) {
                        $('#warehouseModalLabel').text('Edit Warehouse');
                        $('#warehouseId').val(warehouse.id);
                        $('#warehouseName').val(warehouse.name);
                        $('#warehouseGroup').val(warehouse.group).trigger('change');
                        $('#warehouseLocation').val(warehouse.location);
                        $('#addWarehouseModal').modal('show');
                    }
                });

                // DELETE BUTTON
                $(document).on('click', '.delete-btn', function () {
                    const id = $(this).data('id');

                    if (confirm('Are you sure you want to delete this warehouse?')) {
                        $.ajax({
                            url: `/warehouses/${id}`,
                            type: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            success: function () {
                                loadData(); // Refresh table
                            },
                            error: function (xhr) {
                                alert('Failed to delete warehouse.');
                                console.error(xhr.responseText);
                            }
                        });
                    }
                });
            }


            function deleteWarehouse(id) {
                $.ajax({
                    url: `/warehouses/${id}`,
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function (response) {
                        loadData(); // Refresh table
                    },
                    error: function () {
                        alert("Failed to delete warehouse.");
                    }
                });
            }


            function validateProductForm() {
                let isValid = true;
                const requiredFields = ['labelQty', 'cps', 'ship', 'wtAct', 'wtDecl', 'w', 'l', 'h'];

                requiredFields.forEach(id => {
                    const field = document.getElementById(id);
                    if (!field.value.trim()) {
                        showFieldError(field, 'This field is required');
                        isValid = false;
                    } else if (isNaN(field.value)) {
                        showFieldError(field, 'Must be a number');
                        isValid = false;
                    } else {
                        clearFieldError(field);
                    }
                });

                return isValid;
            }

            function getFormData() {
                return {
                    SKU: document.getElementById('sku').value,
                    Parent: document.getElementById('parent').value || '',
                    Label_QTY: document.getElementById('labelQty').value,
                    CP: document.getElementById('cps').value,
                    SHIP: document.getElementById('ship').value,
                    WT_ACT: document.getElementById('wtAct').value,
                    WT_DECL: document.getElementById('wtDecl').value,
                    W: document.getElementById('w').value,
                    L: document.getElementById('l').value,
                    H: document.getElementById('h').value,
                    '5C': document.getElementById('l2Url').value || '',
                    pcbox: document.getElementById('pcbox').value || '',
                    l1: document.getElementById('l1').value || '',
                    b: document.getElementById('b').value || '',
                    h1: document.getElementById('h1').value || '',
                    UPC: document.getElementById('upc').value || ''
                };
            }

            async function saveProduct(formData) {
                try {
                    const sheets = [{
                            name: 'ProductMaster',
                            displayName: 'Product Master',
                            id: 'product-master'
                        },
                        {
                            name: 'Amz',
                            displayName: 'Amz',
                            id: 'amazon'
                        },
                        {
                            name: 'Ebay',
                            displayName: 'Ebay',
                            id: 'ebay'
                        },
                        {
                            name: 'ShopifyB2C',
                            displayName: 'Shopify B2C',
                            id: 'shopifyb2c'
                        },
                        {
                            name: 'Mecy',
                            displayName: 'Mecy',
                            id: 'mecy'
                        },
                        {
                            name: 'NeweggB2C',
                            displayName: 'Newegg B2C',
                            id: 'neweggb2c'
                        }
                    ];

                    showUploadProgress(sheets);
                    const saveBtn = document.getElementById('saveProductBtn');
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = formData.operation === 'update' ?
                        '<i class="fas fa-spinner fa-spin me-2"></i> Updating...' :
                        '<i class="fas fa-spinner fa-spin me-2"></i> Saving...';

                    currentUpload = new AbortController();
                    const response = await fetch('/api/sync-sheets', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(formData),
                        signal: currentUpload.signal
                    });

                    const contentType = response.headers.get('content-type');
                    if (!contentType || !contentType.includes('application/json')) {
                        const textResponse = await response.text();
                        throw new Error('Server returned an HTML error page. Please check the server logs.');
                    }

                    const data = await response.json();

                    if (!response.ok) {
                        throw new Error(data.message || `Server returned status ${response.status}`);
                    }

                    let successCount = 0;
                    sheets.forEach(sheet => {
                        const result = data.results[sheet.name];
                        if (result?.success) {
                            updateUploadProgress(sheet.id, 100, 'Completed successfully', true);
                            successCount++;
                        } else {
                            updateUploadProgress(sheet.id, 100, 'Failed', false, result?.message);
                        }
                    });

                    completeUpload(successCount, sheets.length);

                    if (successCount === sheets.length) {
                        showAlert('success', 'All sheets updated successfully!');
                        return true;
                    } else {
                        showAlert('warning', `${successCount}/${sheets.length} sheets updated successfully`);
                        return false;
                    }
                } catch (error) {
                    let errorMessage = error.message;
                    if (error.name === 'AbortError') {
                        errorMessage = 'Request was cancelled';
                    } else if (error.message.includes('HTML error page')) {
                        errorMessage = 'Server error occurred. Please try again or contact support.';
                    }

                    showAlert('danger', errorMessage);
                    updateUploadProgress('product-master', 100, 'Failed', false, errorMessage);
                    completeUpload(0, 1);
                    return false;
                } finally {
                    currentUpload = null;
                    const saveBtn = document.getElementById('saveProductBtn');
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = formData.operation === 'update' ?
                        '<i class="fas fa-save me-2"></i> Update Product' :
                        '<i class="fas fa-save me-2"></i> Save Product';
                }
            }

            function resetProductForm() {
                document.getElementById('incomingForm').reset();

                document.querySelectorAll('.is-invalid').forEach(el => {
                    el.classList.remove('is-invalid');
                    const feedback = el.closest('.form-group')?.querySelector('.invalid-feedback');
                    if (feedback) feedback.textContent = '';
                });
                document.getElementById('form-errors').innerHTML = '';

                const saveBtn = document.getElementById('saveProductBtn');
                const newSaveBtn = saveBtn.cloneNode(true);
                saveBtn.parentNode.replaceChild(newSaveBtn, saveBtn);

                newSaveBtn.innerHTML = '<i class="fas fa-save me-2"></i> Save Product';
                newSaveBtn.onclick = async function() {
                    if (!validateProductForm()) return;

                    const formData = getFormData();
                    formData.operation = 'create';

                    // Display the data being sent to the server
                    console.log('Data being sent to server:\n' + JSON.stringify(formData, null, 2));

                    const success = await saveProduct(formData);
                    if (success) {
                        bootstrap.Modal.getInstance(document.getElementById('addProductModal')).hide();
                        loadData();
                    }
                };

                newSaveBtn.removeAttribute('data-original-sku');
                newSaveBtn.removeAttribute('data-original-parent');
            }


            function editProduct(product) {
                const modal = new bootstrap.Modal(document.getElementById('addProductModal'));
                const saveBtn = document.getElementById('saveProductBtn');

                $(saveBtn).off('click');
                const newSaveBtn = saveBtn.cloneNode(true);
                saveBtn.parentNode.replaceChild(newSaveBtn, saveBtn);

                newSaveBtn.setAttribute('data-original-sku', product.SKU || '');
                newSaveBtn.setAttribute('data-original-parent', product.Parent || '');

                newSaveBtn.innerHTML = '<i class="fas fa-save me-2"></i> Update Product';
                newSaveBtn.addEventListener('click', async function handleUpdate() {
                    if (!validateProductForm()) return;

                    const formData = getFormData();
                    formData.operation = 'update';
                    formData.original_sku = newSaveBtn.getAttribute('data-original-sku');
                    formData.original_parent = newSaveBtn.getAttribute('data-original-parent');

                    // Display the data being sent to the server
                    console.log('Data being sent to server:\n' + JSON.stringify(formData, null, 2));

                    const success = await saveProduct(formData);
                    if (success) {
                        bootstrap.Modal.getInstance(document.getElementById('addProductModal')).hide();
                        loadData();
                        resetProductForm();
                    }
                });

                const fields = {
                    sku: product.SKU || '',
                    parent: product.Parent || '',
                    labelQty: product['Label QTY'] || '1',
                    cps: product.CP || '',
                    ship: product.SHIP || '',
                    wtAct: product['WT ACT'] || product.weight_actual || '',
                    wtDecl: product['WT DECL'] || product.WT_DECL || product.wt_decl || product
                        .weight_declared || '',
                    w: product.W || product.width || product.Width || product.product_width || '',
                    l: product.L || product.length || item.Length || product.product_length || '',
                    h: product.H || product.height || product.product_height || '',
                    l2Url: product['5C'] || '',
                    pcbox: product.pcbox || '',
                    l1: product.l1 || '',
                    b: product.b || '',
                    h1: product.h1 || '',
                    upc: product.upc || ''
                };

                Object.entries(fields).forEach(([id, value]) => {
                    const element = document.getElementById(id);
                    if (element) element.value = value;
                });

                calculateCBM();
                calculateLP();
                modal.show();
            }

            function escapeHtml(str) {
                if (!str) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            // "2025-09-02 05:07:00" -> "2 Sep 25 05:07:00" (parsed from the string, no timezone shift)
            function formatDateTime(value) {
                if (!value) return '-';
                const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2})(?::\d{2})?)?/); // time shown as HH:mm (no seconds)
                if (!m) return escapeHtml(value);
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const date = `${parseInt(m[3], 10)} ${months[parseInt(m[2], 10) - 1]} ${m[1].slice(-2)}`;
                return m[4] ? `${date} ${m[4]}` : date;
            }

            function formatNumber(num, decimals) {
                if (num === undefined || num === null) return '-';
                const n = parseFloat(num);
                return isNaN(n) ? '-' : n.toFixed(decimals);
            }

            function debounce(func, wait) {
                let timeout;
                return function() {
                    const context = this,
                        args = arguments;
                    clearTimeout(timeout);
                    timeout = setTimeout(() => func.apply(context, args), wait);
                };
            }

            function showError(message) {
                document.getElementById('rainbow-loader').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        ${escapeHtml(message)}
                    </div>
                `;
            }

            function showAlert(type, message) {
                const alert = document.createElement('div');
                alert.className = `alert alert-${type} alert-dismissible fade show`;
                alert.innerHTML = `
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                `;

                const container = document.getElementById('form-errors');
                container.innerHTML = '';
                container.appendChild(alert);
            }

            function showFieldError(field, message) {
                const formGroup = field.closest('.form-group');
                if (!formGroup) return;

                let errorElement = formGroup.querySelector('.invalid-feedback');
                if (!errorElement) {
                    errorElement = document.createElement('div');
                    errorElement.className = 'invalid-feedback';
                    formGroup.appendChild(errorElement);
                }

                field.classList.add('is-invalid');
                errorElement.textContent = message;
            }

            function clearFieldError(field) {
                const formGroup = field.closest('.form-group');
                if (!formGroup) return;

                const errorElement = formGroup.querySelector('.invalid-feedback');
                if (errorElement) {
                    field.classList.remove('is-invalid');
                    errorElement.textContent = '';
                }
            }

            initializeTable();
        });
    </script>

@endsection
