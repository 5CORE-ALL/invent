@extends('layouts.vertical', ['title' => 'Amz Ads All'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .amz-ads-all,
        .amz-ads-all .col-12,
        .amz-ads-all .card,
        .amz-ads-all .card-body {
            min-width: 0;
        }
        .amz-ads-all .card,
        .amz-ads-all .card-body {
            max-width: 100%;
        }
        /* clip does not create a scrollport, so sticky headers still pin to the page */
        .amz-ads-all .card { overflow-x: clip; }
        .amz-ads-all .card-body { overflow-x: visible; }

        #amz-ads-raw-wrap {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            overflow: visible;
            padding-bottom: 56px;
        }
        #amz-ads-raw-wrap .tabulator {
            border: 1px solid #dee2e6; border-radius: 0 0 8px 8px; font-size: 13px;
            width: 100% !important;
            max-width: 100%;
            min-width: 0;
            overflow: visible !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header,
        #amz-ads-raw-wrap .tabulator .tabulator-tableholder,
        #amz-ads-raw-wrap .tabulator .tabulator-footer {
            max-width: 100%;
            min-width: 0;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-tableholder {
            overflow-x: auto !important;
            overflow-y: visible !important;
            -webkit-overflow-scrolling: touch;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header {
            position: sticky !important;
            top: var(--tz-topbar-height, 70px) !important;
            z-index: 24 !important;
            background: #dbeafe; border-bottom: 1px solid #dee2e6;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
        }
        /* Frozen checkbox + campaign name — same pin as eBay 3 (solid fill so scrolled cells don't show through) */
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-frozen {
            background-color: #dbeafe !important;
            z-index: 12 !important;
        }
        #amz-ads-raw-wrap .tabulator-row .tabulator-frozen {
            background-color: #fff !important;
            z-index: 11 !important;
        }
        #amz-ads-raw-wrap .tabulator-row.tabulator-selectable:hover .tabulator-frozen {
            background-color: #bbb !important;
        }
        #amz-ads-raw-wrap .tabulator-row.tabulator-selected .tabulator-frozen {
            background-color: #9ABCEA !important;
        }
        #amz-ads-raw-wrap .tabulator-row.tabulator-selected:hover .tabulator-frozen {
            background-color: #769BCC !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable {
            cursor: pointer;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter {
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
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter .tabulator-arrow {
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
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable[aria-sort="desc"] .tabulator-col-sorter .tabulator-arrow {
            border-bottom: 0 !important;
            border-top: 5px solid #334155 !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable[aria-sort="asc"] .tabulator-col-sorter .tabulator-arrow {
            border-top: 0 !important;
            border-bottom: 5px solid #334155 !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover .tabulator-col-sorter,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="asc"] .tabulator-col-sorter,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="desc"] .tabulator-col-sorter {
            opacity: 1;
        }
        /* Vertical column titles. Campaign name, checkbox, and task stay horizontal. */
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col {
            height: 118px !important;
            min-height: 118px;
            vertical-align: bottom;
            overflow: visible;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            height: 118px !important;
            min-height: 118px;
            padding: 0 0 14px !important;
            display: flex !important;
            align-items: flex-end;
            justify-content: center;
            box-sizing: border-box;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-content-holder,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: nowrap !important;
            width: 100%;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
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
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter {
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
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="campaignName"] .tabulator-col-title,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="__sel"] .tabulator-col-title,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="__task"] .tabulator-col-title {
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
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="campaignName"] .tabulator-col-content,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="__sel"] .tabulator-col-content,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="__task"] .tabulator-col-content {
            align-items: center;
            padding-bottom: 0 !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="campaignName"] .tabulator-col-sorter {
            top: 0 !important;
            bottom: 0 !important;
            left: auto !important;
            right: 4px !important;
            transform: none !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="campaignName"].tabulator-sortable .tabulator-col-title {
            padding-right: 14px !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-row { min-height: 32px; }
        #amz-ads-raw-wrap .tabulator .tabulator-row .tabulator-cell { padding: 3px 8px !important; }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content-holder { padding-left: 8px !important; padding-right: 8px !important; }
        #amz-ads-raw-wrap .tabulator .tabulator-cell .amz-raw-status-cell { white-space: nowrap; }
        #amz-ads-raw-wrap .amz-sync-cell {
            display: inline-flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap;
        }
        .amz-sync-dot {
            width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0;
            box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.12);
        }
        .amz-sync-dot.is-green { background: #16a34a; }
        .amz-push-alert {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #dc2626;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
            cursor: help;
        }
        .amz-active-again-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #16a34a;
            box-shadow: 0 0 0 1px rgba(22, 163, 74, 0.28);
            vertical-align: middle;
            cursor: default;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="activeAgain"] .tabulator-col-content,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="acosFlag"] .tabulator-col-content {
            align-items: center;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="activeAgain"] .tabulator-col-title,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="acosFlag"] .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            height: auto !important;
            min-height: 0 !important;
        }
        #amz-ads-raw-wrap .amz-nar-switch { cursor: pointer; margin: 0; float: none; }
        #amz-ads-raw-wrap .amz-nar-switch:checked { background-color: #dc2626; border-color: #dc2626; }
        #amz-ads-raw-wrap .amz-nar-switch:disabled { cursor: wait; opacity: .5; }
        .amz-sync-dot.is-yellow { background: #f59e0b; }
        .amz-sync-dot.is-red { background: #dc2626; }
        .amz-sync-head {
            display: flex; flex-direction: column; align-items: center; justify-content: flex-end;
            gap: 4px; line-height: 1.15; height: 100%; width: 100%;
        }
        .amz-sync-head-title {
            font-weight: 700;
            writing-mode: vertical-rl;
            text-orientation: mixed;
            transform: rotate(180deg);
            white-space: nowrap;
            height: 46px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .amz-sync-head-badges { display: inline-flex; align-items: center; gap: 4px; flex-wrap: nowrap; }
        .amz-sync-badge {
            display: inline-flex; align-items: center; gap: 4px;
            padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 700;
            line-height: 1.2; border: 1px solid #e2e8f0; cursor: pointer;
            user-select: none; background: #fff; color: #334155;
        }
        .amz-sync-badge .amz-sync-dot { width: 7px; height: 7px; }
        .amz-sync-badge.is-green { color: #166534; border-color: #86efac; background: #f0fdf4; }
        .amz-sync-badge.is-yellow { color: #92400e; border-color: #fcd34d; background: #fffbeb; }
        .amz-sync-badge.is-red { color: #991b1b; border-color: #fca5a5; background: #fef2f2; }
        .amz-sync-badge.is-active { box-shadow: 0 0 0 2px currentColor; }
        .amz-sync-toolbar-group {
            display: inline-flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 4px; padding: 6px 10px; border-radius: 8px;
            background: #fff; border: 1px solid #e2e8f0; line-height: 1.15;
        }
        .amz-sync-toolbar-label { font-size: 12px; font-weight: 800; color: #0f172a; letter-spacing: 0.02em; }
        #amz-ads-raw-wrap .amz-sync-badge {
            padding: 1px 5px; font-size: 10px; gap: 3px;
        }
        #amz-ads-raw-wrap .amz-sync-badge .amz-sync-dot { width: 6px; height: 6px; }
        #amz-ads-raw-wrap .amz-sync-head-badges { gap: 3px; }
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="bgt"] .tabulator-col-title,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="last_sbid"] .tabulator-col-title,
        #amz-ads-raw-wrap .tabulator .tabulator-header .tabulator-col[tabulator-field="sbid"] .tabulator-col-title {
            overflow: visible;
        }
        #amz-ads-raw-wrap .amz-camp-skus-btn {
            display: inline-flex; align-items: center; justify-content: center;
            width: 16px; height: 16px; padding: 0; margin-left: 4px; flex-shrink: 0;
            border: 1px solid #93c5fd; border-radius: 50%; background: #eff6ff;
            color: #2563eb; font-size: 9px; line-height: 1; cursor: pointer;
        }
        #amz-ads-raw-wrap .amz-camp-skus-btn:hover { background: #2563eb; color: #fff; border-color: #2563eb; }
        #amz-ads-raw-wrap .amz-low-inv-btn {
            display: inline-flex; align-items: center; justify-content: center;
            width: 16px; height: 16px; padding: 0; margin-left: 4px; flex-shrink: 0;
            border: 0; border-radius: 50%; background: #dc2626; color: #fff;
            font-size: 11px; font-weight: 700; line-height: 1; cursor: pointer;
        }
        #amz-ads-raw-wrap .amz-low-inv-btn:hover { background: #991b1b; }
        .amz-sku-inv-num { font-weight: 700; font-size: 13px; line-height: 1; }
        .amz-sku-inv-num.is-low { color: #dc2626; }
        .amz-sku-img-cell { text-align: center; width: 64px; }
        .amz-sku-inv-img { width: 48px; height: 48px; object-fit: contain; border-radius: 4px; background: #f8fafc; }
        .amz-sku-lmp-btn { font-weight: 700; text-decoration: none; padding: 0; }
        #amazonAdsSkuLmpModal { z-index: 1065; }
        #amazonAdsSkuLmpModal .amz-sku-lmp-low { background: #dcfce7; }
        .amz-cpc-avg-cell {
            display: inline-flex; align-items: center; justify-content: center; gap: 4px; white-space: nowrap;
        }
        .amz-cpc-avg-history-dot {
            width: 8px; height: 8px; border: 0; padding: 0; border-radius: 50%;
            background: #166534; cursor: pointer; flex-shrink: 0;
        }
        .amz-cpc-avg-history-dot.is-up { background: #05bd30; }
        .amz-cpc-avg-history-dot.is-down { background: #ff2727; }
        .amz-cpc-avg-history-dot.is-flat { background: #9ca3af; }
        .amz-cpc-avg-history-dot:hover { transform: scale(1.35); }
        .amz-l1-cell {
            display: inline-flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap;
        }
        .amz-lrange-btn {
            border: 0; padding: 0; background: transparent; line-height: 1; font-size: 12px;
            color: #2563eb; cursor: pointer;
        }
        .amz-lrange-btn:hover { color: #1d4ed8; transform: scale(1.2); }
        /* Audit column: button + status dot, report modal */
        .amz-audit-cell { display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; }
        .amz-audit-btn {
            border: 1px solid #2563eb; background: #fff; color: #2563eb; border-radius: 4px;
            font-size: 11px; line-height: 1; padding: 3px 7px; cursor: pointer; min-width: 44px;
        }
        .amz-audit-btn:hover:not(:disabled) { background: #2563eb; color: #fff; }
        .amz-audit-btn:disabled { opacity: .7; cursor: default; }
        .amz-audit-head { cursor: pointer; color: #2563eb; font-weight: 600; }
        .amz-audit-dot { display: inline-block; width: 11px; height: 11px; border-radius: 50%; cursor: pointer; flex-shrink: 0; background: #cbd5e1; box-shadow: 0 0 0 1px rgba(0,0,0,.12); }
        .amz-audit-dot:hover { transform: scale(1.25); }
        .amz-audit-none { background: #cbd5e1; }
        .amz-audit-running { background: #3b82f6; animation: amzAuditPulse 1s infinite; }
        .amz-audit-ok { background: #16a34a; }
        .amz-audit-low { background: #eab308; }
        .amz-audit-medium { background: #f97316; }
        .amz-audit-high { background: #dc2626; }
        .amz-audit-failed { background: #111827; }
        @keyframes amzAuditPulse { 50% { opacity: .35; } }
        .amz-audit-banner { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; color: #fff; margin-bottom: 8px; }
        .amz-audit-ok-bg { background: #16a34a; }
        .amz-audit-low-bg { background: #ca8a04; }
        .amz-audit-medium-bg { background: #ea580c; }
        .amz-audit-high-bg { background: #dc2626; }
        .amz-audit-failed-bg { background: #111827; }
        .amz-audit-reasons { padding-left: 20px; margin-bottom: 4px; }
        .amz-audit-reasons li { margin-bottom: 8px; }
        .amz-audit-impact { display: inline-block; font-size: 10px; text-transform: uppercase; padding: 1px 6px; border-radius: 3px; color: #fff; background: #64748b; }
        .amz-audit-cat { display: inline-block; font-size: 10px; padding: 1px 6px; border-radius: 3px; background: #e0e7ff; color: #3730a3; }
        .amz-audit-impact-high { background: #dc2626; }
        .amz-audit-impact-medium { background: #ea580c; }
        .amz-audit-impact-low { background: #ca8a04; }
        #amazonAdsAuditModal.modal { z-index: 1085; }
        .amz-audit-toast {
            display: none; position: fixed; right: 18px; bottom: 18px; z-index: 2000; background: #1f2937; color: #fff;
            padding: 8px 14px; border-radius: 6px; font-size: 13px; box-shadow: 0 4px 14px rgba(0,0,0,.25); max-width: 360px;
        }
        #amazonAdsLRangeModal.modal { z-index: 1085; }
        #amazonAdsLRangeModal .modal-dialog { max-width: 820px; }
        .amz-lrange-boxes {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 8px;
        }
        .amz-lrange-box {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
            padding: 10px 8px;
            text-align: center;
            min-height: 88px;
        }
        .amz-lrange-box-ln { font-size: 12px; font-weight: 700; color: #0f172a; }
        .amz-lrange-box-date { font-size: 11px; color: #64748b; margin: 4px 0 8px; }
        .amz-lrange-box-val { font-size: 15px; font-weight: 700; color: #1d4ed8; }
        .amz-lrange-box.is-empty .amz-lrange-box-val { color: #94a3b8; font-weight: 600; }
        .amz-lrange-p30 {
            margin-top: 10px;
            border: 1px solid #bfdbfe;
            border-radius: 8px;
            background: #eff6ff;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .amz-lrange-p30-label { font-size: 12px; font-weight: 700; color: #1e3a8a; }
        .amz-lrange-p30-sub { font-size: 11px; color: #64748b; }
        .amz-lrange-p30-val { font-size: 18px; font-weight: 700; color: #1d4ed8; }
        @media (max-width: 767px) {
            .amz-lrange-boxes { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        /* CPC history modal — same full-width layout as Active Channel */
        #amazonAdsCpcAvgHistoryModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #amazonAdsCpcAvgHistoryModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #amazonAdsCpcAvgHistoryModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
        /* Pagination footer */
        #amz-ads-raw-wrap .tabulator .tabulator-footer {
            background: #f8fafc !important; border-top: 1px solid #e2e8f0 !important; padding: 10px 16px !important;
            overflow-x: auto;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-paginator {
            display: flex; align-items: center; justify-content: center; gap: 4px; flex-wrap: wrap;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            font-size: 14px !important; font-weight: 500 !important; min-width: 36px !important; height: 36px !important;
            line-height: 36px !important; padding: 0 10px !important; border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important; background: #fff !important; color: #475569 !important;
            cursor: pointer; transition: all 0.15s ease !important; text-align: center !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover { background: #f1f5f9 !important; border-color: #cbd5e1 !important; color: #1e293b !important; }
        #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important; border-color: #4361ee !important; color: #fff !important; font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67,97,238,0.3) !important;
        }
        #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page[disabled] { opacity: 0.4 !important; cursor: not-allowed !important; }
        #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-page-counter { margin: 0 0.5rem; font-size: 12px; color: #334155; }
        /* U% utilization colors */
        #amz-ads-raw-wrap .tabulator .tabulator-cell.green-bg { color: #16a34a !important; font-weight: 600; }
        #amz-ads-raw-wrap .tabulator .tabulator-cell.pink-bg { color: #db2777 !important; font-weight: 600; }
        #amz-ads-raw-wrap .tabulator .tabulator-cell.red-bg { color: #dc2626 !important; font-weight: 600; }
        #amz-ads-raw-wrap .tabulator .tabulator-cell.amz-spl30-high,
        #amz-ads-raw-wrap .tabulator .tabulator-cell.amz-spl30-high .fw-semibold {
            background: #dc2626 !important;
            color: #fff !important;
            font-weight: 700;
        }
        /* Toolbar + badges */
        .amz-ads-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; min-width: 0; margin-bottom: .35rem; }
        .amz-ads-toolbar-actions,
        .amz-ads-toolbar #amz-raw-filter-bar,
        .amz-ads-toolbar #amz-raw-filter-bar .amz-raw-filter-fields { display: contents; }
        .amz-ads-toolbar .btn {
            flex: 0 0 auto; height: 31px; padding: .2rem .45rem; white-space: nowrap;
            display: inline-flex; align-items: center; gap: .25rem;
        }
        .amz-ads-toolbar .form-select,
        .amz-ads-toolbar .form-control { height: 31px; font-size: 12px; }
        .amz-ads-toolbar #amz-filter-search { flex: 1 1 160px; min-width: 120px; width: auto; max-width: none; }
        .amz-stat-badges {
            display: flex; align-items: center; flex-wrap: wrap; gap: 0.5rem;
            min-width: 0; flex: 1 1 auto;
        }
        /* Filter bar */
        #amz-raw-filter-bar { background: transparent; border: 0; border-radius: 0; padding: 0; margin-bottom: 0 !important; }
        #amz-raw-filter-bar .amz-raw-filter-field {
            flex: 0 0 auto; min-width: 0; width: auto;
        }
        #amz-raw-filter-bar .amz-raw-filter-actions { flex: 0 0 auto; align-items: center !important; }
        #amz-raw-filter-bar .amz-raw-filter-label { display: none; }
        #amz-raw-filter-bar .amz-raw-filter-select,
        #amz-raw-filter-bar .amz-raw-range-input,
        #amz-raw-filter-bar .amz-raw-date-input {
            width: auto; min-width: 0; max-width: 140px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff;
            font-size: 12px; padding: 0.25rem 0.4rem;
        }
        #amz-raw-filter-bar .amz-raw-filter-select { color: #64748b; }
        #amz-raw-filter-bar .amz-stat-filter { min-width: 150px; }
        #amz-raw-filter-bar .amz-stat-filter-btn { cursor: pointer; color: #334155; }
        #amz-raw-filter-bar .amz-stat-filter-menu {
            min-width: 168px; padding: 6px; border: 0; border-radius: 10px;
            background: #3f3f46; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.28);
        }
        #amz-raw-filter-bar .amz-stat-filter-opt {
            display: flex; align-items: center; gap: 8px; margin: 0; padding: 6px 10px;
            border-radius: 8px; color: #fff; font-size: 14px; font-weight: 600; cursor: pointer;
        }
        #amz-raw-filter-bar .amz-stat-filter-opt:hover { background: rgba(255, 255, 255, 0.08); }
        #amz-raw-filter-bar .amz-stat-filter-opt.is-on { background: #3b82f6; }
        #amz-raw-filter-bar .amz-stat-filter-opt input { margin: 0; accent-color: #fff; }
        #amz-raw-filter-bar .amz-raw-filter-select.is-acos-color,
        #amz-raw-filter-bar .amz-raw-filter-select.is-ads-cvr-color { font-weight: 700; }
        #amz-raw-filter-bar .amz-raw-date-input,
        #amz-raw-filter-bar .amz-raw-range-input { color: #334155; }
        #amazonAdsFilterAcos option,
        #amazonAdsFilterAdsCvr option { font-weight: 600; }
        .amz-ads-search-bar { min-width: 0; }
        .amz-ads-search-bar #amz-filter-search { min-width: 0; flex: 1 1 auto; }
        /* Stat badges */
        .amz-stat-badge {
            display: inline-flex; align-items: center; flex-shrink: 0; color: #fff; font-size: 15px; font-weight: 700;
            padding: 9px 16px; border-radius: 8px; white-space: nowrap; line-height: 1.25; letter-spacing: 0.2px;
        }
        .amz-stat-badge > span { margin-left: 4px; font-size: 16px; font-weight: 800; }
        .amz-raw-icon-btn { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; line-height: 1; }
        .amz-raw-icon-btn > i { font-size: 14px; }
        .amz-toolbar-title { font-size: 1rem; flex-shrink: 0; }
        .amz-stat-badge--campaign { background: #4c7ed8; }
        .amz-stat-badge--acos     { background: #ea580c; }
        .amz-stat-badge--acos.is-high { background: #dc2626; }
        .amz-stat-badge--spend    { background: #ef4444; }
        .amz-stat-badge--clicks   { background: #f59e0b; }
        .amz-stat-badge--sold     { background: #8b5cf6; }
        .amz-stat-badge--cvr      { background: #16a34a; }
        .amz-stat-badge--cpc      { background: #0891b2; }
        .amz-stat-badge--sales    { background: #16a34a; }
        .amz-stat-badge--budget   { background: #0f766e; }
        .amz-stat-badge--month    { background: #0e7490; }
        .amz-badge-history-dot {
            display: inline-flex; align-items: center; justify-content: center;
            width: 14px; height: 14px; margin-right: 6px; padding: 0; border: 0; border-radius: 50%;
            background: #fff; box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.15); cursor: pointer; flex: 0 0 auto;
        }
        .amz-badge-history-dot > span {
            width: 8px; height: 8px; border-radius: 50%; background: #9ca3af; margin: 0 !important;
        }
        .amz-badge-history-dot.is-up > span { background: #22c55e; }
        .amz-badge-history-dot.is-down > span { background: #ef4444; }
        .amz-badge-history-dot.is-flat > span { background: #eab308; }
        .amz-badge-history-dot.is-none > span { background: #9ca3af; }
        .amz-badge-history-dot:hover { transform: scale(1.15); }
        /* Count history dot: one per count row, same standard as the Std prc vs dil modal. Click for the last 30 days. */
        .amz-hist-dot {
            width: 8px; height: 8px; border-radius: 50%; border: 0; padding: 0; cursor: pointer;
            justify-self: end; flex: 0 0 auto; box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.12);
        }
        .amz-hist-dot:hover { transform: scale(1.35); }
        .amz-metric-blocks {
            display: flex; flex-wrap: wrap; gap: 8px; flex: 1 1 720px; min-width: 0;
        }
        .amz-metric-block {
            display: flex; align-items: center; flex-wrap: wrap; gap: 8px;
            padding: 8px 10px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc;
        }
        .amz-metric-block-label {
            font-size: 12px; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase; color: #334155;
        }
        /* Yellow period cards, same layout as /ebay2/kw-promoted. */
        .amz-cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .5rem;
            zoom: .78;
            margin-bottom: .35rem;
        }
        .amz-card {
            min-width: 0;
            border-radius: 12px;
            padding: .55rem .6rem .65rem;
            background: #fef9c3;
            border: 1px solid #facc15;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .06);
        }
        .amz-card-title {
            display: block;
            font-size: .68rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
            line-height: 1;
            margin: 0 0 .35rem;
            color: #854d0e;
        }
        .amz-card-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .3rem; }
        .amz-card--util .amz-card-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .amz-card--sbgt .amz-card-tiles { display: flex; flex-wrap: wrap; align-items: center; }
        .amz-kpi-tile.amz-sbgt-group { flex-direction: row; gap: 6px; flex: 1 1 100%; }
        .amz-bgt-refresh-btn { cursor: pointer; gap: 4px; font-weight: 700; }
        .amz-bgt-refresh-btn:disabled { cursor: progress; opacity: .75; }
        .amz-bgt-refresh-btn.is-busy i { animation: amzBgtSpin 0.9s linear infinite; }
        @keyframes amzBgtSpin { to { transform: rotate(360deg); } }
        .amz-kpi-tile {
            display: inline-flex; align-items: center; justify-content: center; text-align: center;
            column-gap: 4px; min-width: 0; min-height: 31px; box-sizing: border-box; white-space: nowrap;
            font-size: .92rem; font-weight: 700; line-height: 1; padding: .1rem .25rem; border-radius: .375rem;
            background: #6c757d; color: #fff; border: 0;
        }
        .amz-kpi-tile[data-kpi$="_sales"] { background: #198754; }
        .amz-card--yesterday .amz-kpi-tile[data-kpi$="_sales"] { background: #17a2b8; }
        .amz-kpi-tile[data-kpi$="_sold"],
        .amz-kpi-tile[data-kpi$="_clicks"] { background: #0dcaf0; color: #111; }
        .amz-kpi-tile[data-kpi$="_spend"] { background: #6c757d; }
        .amz-kpi-tile[data-kpi$="_acos"],
        .amz-kpi-tile[data-kpi$="_tacos"] { background: #d63384; }
        .amz-kpi-tile[data-kpi$="_cvr"] { background: #0d6efd; }
        .amz-card--yesterday .amz-kpi-tile[data-kpi$="_cvr"] { background: #6f42c1; }
        .amz-kpi-tile[data-kpi$="_bid"] { background: #f59e0b; color: #111; }
        .amz-kpi-tile[data-kpi$="_bgt"],
        .amz-kpi-tile[data-kpi$="_util"] { background: #7c3aed; }
        .amz-kpi-tile[data-kpi$="_bgt_total"] { background: #0f766e; }
        .amz-kpi-tile .amz-badge-history-dot { margin-right: 2px; flex: 0 0 auto; }
        .amz-kpi-tile > .amz-kpi-val { margin-left: 0; font-weight: 800; white-space: nowrap; }
        .amz-kpi-tile > .amz-kpi-pct { margin-left: 0; white-space: nowrap; font-size: 0.75rem; font-weight: 700; opacity: 0.95; }
        .amz-kpi-tile.amz-cmp-better { background: #198754 !important; color: #fff !important; }
        .amz-kpi-tile.amz-cmp-worse { background: #dc3545 !important; color: #fff !important; }
        button.amz-kpi-tile.amz-acos-flag-btn { cursor: pointer; background: #16a34a; color: #fff; }
        button.amz-kpi-tile.amz-acos-flag-btn:hover { background: #15803d; }
        button.amz-kpi-tile.amz-acos-flag-btn.is-active { background: #166534; box-shadow: 0 0 0 2px #86efac; }
        button.amz-kpi-tile.amz-acos-flag-btn .fa-flag,
        button.amz-kpi-tile.amz-acos-flag-btn.is-active .fa-flag { color: #fff; }
        .amz-kpi-tile.amz-kpi-campaign { background: #4c7ed8; color: #fff; }
        .amz-kpi-tile.amz-kpi-active { background: #059669; color: #fff; }
        .amz-kpi-tile.amz-util-red { background: #dc2626; color: #fff; }
        .amz-kpi-tile.amz-util-green { background: #16a34a; color: #fff; }
        .amz-kpi-tile.amz-util-pink { background: #db2777; color: #fff; }
        .amz-kpi-tile.amz-util-total { background: #8b5cf6; color: #fff; }
        #amazonAdsDailyBudgetBadgeWrap { background: #0f766e; }
        #amazonAdsMonthlyBudgetBadgeWrap { background: #0e7490; }
        @media (max-width: 1200px) {
            .amz-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        #amz-ads-raw-wrap #amazonAdsU7Pie { width: 100%; min-height: 400px; }

        @media (max-width: 991.98px) {
            .amz-stat-badge { font-size: 13px; padding: 7px 12px; }
            .amz-stat-badge > span { font-size: 14px; }
            .amz-ads-toolbar #amz-raw-filter-bar .amz-raw-filter-field { flex: 0 0 auto; min-width: 0; width: auto; }
        }
        @media (max-width: 767.98px) {
            .amz-ads-all .card-body { padding: 0.75rem; }
            .amz-stat-badge { font-size: 12px; padding: 6px 10px; }
            .amz-stat-badge > span { font-size: 13px; }
            #amz-raw-filter-bar { padding: 10px; }
            .amz-ads-toolbar #amz-raw-filter-bar .amz-raw-filter-field { flex: 0 0 auto; min-width: 0; width: auto; }
            #amz-ads-raw-wrap .tabulator { font-size: 12px; }
            #amz-ads-raw-wrap .tabulator .tabulator-footer { padding: 8px 10px !important; }
            #amz-ads-raw-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
                min-width: 32px !important; height: 32px !important; line-height: 32px !important; font-size: 13px !important;
            }
            #amz-ads-raw-wrap .tabulator .tabulator-header { top: var(--tz-topbar-height, 56px) !important; }
        }
        @media (max-width: 575.98px) {
            .amz-ads-toolbar #amz-raw-filter-bar .amz-raw-filter-field { flex: 0 0 auto; min-width: 0; width: auto; }
            .amz-ads-toolbar #amz-raw-filter-bar .amz-raw-filter-actions { width: auto; }
            .amz-ads-toolbar #amz-raw-filter-bar .amz-raw-filter-actions .btn { flex: 0 0 auto; }
            .amz-ads-search-bar { flex-wrap: wrap; }
            #amazonAdsU7Pie { min-height: 280px !important; }
        }

        #amz-ads-raw-wrap .tabulator .tabulator-row .tabulator-cell.amz-task-cell {
            cursor: pointer;
        }
        .amz-task-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.4rem;
            min-width: 1.4rem;
            height: 1.4rem;
            padding: 0;
            margin: 0;
            border: none;
            border-radius: 7px;
            background: linear-gradient(135deg, #0d9488, #14b8a6);
            color: #fff;
            font-size: 0.6rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            line-height: 1;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(13, 148, 136, 0.4), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
        }
        .amz-task-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(13, 148, 136, 0.5), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
            background: linear-gradient(135deg, #0f766e, #0d9488);
            color: #fff;
        }

        #amazonAdsBgtRulesModal .modal-dialog {
            width: calc(100vw - 0.75rem);
            max-width: calc(100vw - 0.75rem);
            height: calc(100vh - 0.75rem);
            max-height: calc(100vh - 0.75rem);
            margin: 0.375rem auto;
        }
        #amazonAdsBgtRulesModal .modal-content {
            height: 100%;
            max-height: 100%;
            display: flex;
            flex-direction: column;
            border: 0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18);
        }
        #amazonAdsBgtRulesModal .modal-header {
            background: #fff;
            border-bottom: 1px solid #e8eef5;
            padding: 8px 12px;
            flex: 0 0 auto;
        }
        #amazonAdsBgtRulesModal .modal-title { font-weight: 700; color: #0f172a; letter-spacing: -0.01em; }
        #amazonAdsBgtRulesModal.amz-bgt-mode-hl .modal-header { border-top: 4px solid #7c3aed; }
        #amazonAdsBgtRulesModal.amz-bgt-mode-hl .modal-title { color: #5b21b6; }
        #amazonAdsBgtRulesModal .amz-bgt-sub {
            color: #64748b;
            font-size: 11px;
            font-weight: 500;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: calc(100vw - 5rem);
        }
        #amazonAdsBgtRulesModal .modal-body {
            background: #f4f7fb;
            overflow-x: hidden;
            overflow-y: auto;
            padding: 8px;
            flex: 1 1 auto;
            min-height: 0;
            display: flex;
            flex-direction: column;
        }
        #amazonAdsBgtRulesModal .modal-footer {
            background: #fff;
            border-top: 1px solid #e8eef5;
            padding: 6px 12px;
            flex: 0 0 auto;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar {
            flex: 0 0 auto;
            align-self: stretch;
            width: 100%;
            max-width: none;
            flex-direction: column;
            align-items: stretch;
            gap: 10px;
            margin-bottom: 8px;
            padding: 12px 14px 14px;
            overflow: visible;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-col-head { margin: 0; flex: 0 0 auto; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-title { font-size: 16px; }
        #amazonAdsBgtRulesModal .amz-bgt-sum-sub { color: #64748b; font-size: 12px; font-weight: 500; margin-top: 1px; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badges { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge {
            display: flex; flex-direction: column; justify-content: center; min-width: 92px;
            padding: 8px 12px; border-radius: 10px; background: #fff;
            border: 1px solid #e8eef5; border-left: 4px solid var(--bgt-c, #64748b); line-height: 1.15;
        }
        #amazonAdsBgtRulesModal .amz-bgt-budget-amt { font-size: 16px; font-weight: 800; color: #0f172a; font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-n { margin-top: 3px; font-size: 13px; font-weight: 700; color: #334155; font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-day { margin-top: 2px; font-size: 11px; font-weight: 600; color: #64748b; font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total {
            min-width: 148px; background: #0f766e; border: 0; margin-left: auto;
        }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total .amz-bgt-budget-amt { font-size: 12px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #ccfbf1; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total .amz-bgt-budget-n { font-size: 22px; color: #fff; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total .amz-bgt-budget-day { color: #ccfbf1; }
        #amazonAdsBgtRulesModal .amz-bgt-sum-body {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            align-items: stretch;
            min-width: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart {
            flex: 1 1 auto;
            flex-direction: column;
            align-items: stretch;
            gap: 8px;
            margin: 0;
            min-width: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart-canvas { flex: 0 0 180px; width: 100%; height: 180px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart-canvas,
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart-canvas canvas { height: 180px !important; flex-basis: 180px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-legend {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            margin: 0;
            flex: 0 0 auto;
            font-size: 13px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-row {
            display: inline-flex;
            width: auto;
            gap: 6px;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #e8eef5;
            border-radius: 999px;
            padding: 4px 10px;
            font-size: 13px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-row strong { font-size: 14px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-total {
            border-top: 0;
            margin: 0;
            padding: 4px 10px;
            background: #0f172a;
            color: #fff;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-total .amz-bgt-leg-pct { color: #cbd5e1; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-swatch { width: 10px; height: 10px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .table-responsive { flex: 1 1 300px; width: auto; min-width: 280px; max-width: 420px; overflow: visible; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table {
            display: table;
            width: 100%;
            height: 100%;
            border: 1px solid #e8eef5;
            border-radius: 10px;
            overflow: hidden;
            font-size: 14px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table thead { display: table-header-group; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tbody { display: table-row-group; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr { display: table-row; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table th,
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td {
            display: table-cell;
            padding: 7px 12px;
            font-size: 14px;
            line-height: 1.3;
            border-color: #eef2f7;
            background: #fff;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table thead th { font-size: 11px; padding: 8px 12px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td:first-child { font-weight: 600; color: #0f172a; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr.fw-semibold td { background: #eff6ff; font-size: 15px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min {
            flex: 0 0 auto;
            flex-direction: row;
            width: 100%;
            height: auto;
            min-width: 0;
            padding: 6px 8px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min .amz-bgt-col-head { flex-direction: row; height: auto; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min .amz-bgt-title { writing-mode: horizontal-tb; transform: none; font-size: 12px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min .amz-bgt-sum-sub { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-cols {
            display: flex;
            flex-wrap: wrap;
            align-items: stretch;
            align-content: flex-start;
            gap: 8px;
            width: 100%;
            min-width: 0;
            min-height: 0;
            flex: 0 0 auto;
            overflow: visible;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col {
            flex: 1 1 calc((100% - 24px) / 4);
            max-width: calc((100% - 24px) / 4);
            min-width: 0;
            min-height: 0;
            display: flex;
            flex-direction: column;
            border: 1px solid #e6edf5;
            border-radius: 10px;
            padding: 8px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            overflow: auto;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col-head { display: flex; align-items: center; justify-content: space-between; gap: 4px; margin-bottom: 4px; }
        #amazonAdsBgtRulesModal .amz-bgt-title {
            font-weight: 700;
            font-size: 12px;
            color: #0f172a;
            letter-spacing: -0.01em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #amazonAdsBgtRulesModal .amz-bgt-head-actions { display: flex; align-items: center; gap: 4px; flex-shrink: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-min-btn,
        #amazonAdsBgtRulesModal .amz-bgt-exp-btn { border: 0; background: #f1f5f9; color: #334155; width: 22px; height: 22px; border-radius: 6px; padding: 0; line-height: 1; font-weight: 700; flex-shrink: 0; font-size: 13px; }
        #amazonAdsBgtRulesModal .amz-bgt-min-btn:hover,
        #amazonAdsBgtRulesModal .amz-bgt-exp-btn:hover { background: #e2e8f0; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-exp-btn { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-cols.is-expanded .amz-bgt-col:not(.is-max) { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-max { flex: 1 1 100%; min-width: 0; max-width: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-max .amz-bgt-chart-canvas { height: 220px; flex: 0 0 220px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-max .amz-bgt-chart-canvas canvas { height: 220px !important; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min { flex: 0 0 40px; width: 40px; max-width: 40px; min-width: 40px; padding: 10px 4px; cursor: pointer; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min > :not(.amz-bgt-col-head) { display: none !important; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-col-head { flex-direction: column; justify-content: flex-start; height: 100%; margin: 0; gap: 10px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-title { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; }
        #amazonAdsBgtRulesModal .amz-bgt-chart { display: flex; flex-direction: column; margin-bottom: 4px; flex: 0 0 auto; }
        #amazonAdsBgtRulesModal .amz-bgt-chart-canvas { position: relative; width: 100%; height: 64px; flex: 0 0 64px; }
        #amazonAdsBgtRulesModal .amz-bgt-chart-canvas canvas { display: block; width: 100% !important; height: 64px !important; }
        #amazonAdsBgtRulesModal .amz-bgt-legend { width: 100%; font-size: 10px; margin-top: 2px; color: #334155; line-height: 1.2; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-row {
            display: grid;
            grid-template-columns: 8px minmax(0, 1fr) auto auto 8px;
            gap: 4px;
            align-items: center;
            padding: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-leg-row strong { font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-row.text-muted > span { grid-column: 1 / -1; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-total { font-weight: 700; border-top: 1px solid #e2e8f0; margin-top: 2px; padding-top: 2px; }
        #amazonAdsBgtRulesModal .amz-bgt-count-total td { font-weight: 700; background: #f8fafc; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-pct { color: #94a3b8; font-variant-numeric: tabular-nums; min-width: 2.2rem; text-align: right; }
        #amazonAdsBgtRulesModal .amz-bgt-swatch { width: 8px; height: 8px; border-radius: 50%; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table { font-size: 11px; margin-bottom: 0; border-color: #e8eef5; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            border-color: #e8eef5;
            white-space: nowrap;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table th,
        #amazonAdsBgtRulesModal .amz-bgt-col .table td { padding: 1px 3px; border-color: #eef2f7; vertical-align: middle; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) th:first-child,
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) td:first-child { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-sum-table tr.fw-semibold { background: #f8fafc; }
        #amazonAdsBgtRulesModal .amz-bgt-col .form-control-sm {
            padding: 0 2px;
            font-size: 11px;
            min-width: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .form-control-sm:focus {
            border: 0;
            background: transparent;
            box-shadow: none;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger {
            border: 0;
            background: transparent;
            box-shadow: none;
            padding: 0;
            line-height: 1;
            font-size: 0.8em;
            border-radius: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:hover,
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:focus,
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:disabled {
            border: 0;
            background: transparent;
            box-shadow: none;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:disabled { opacity: 0.35; }
        #amazonAdsBgtRulesModal .amz-bgt-add,
        #amazonAdsBgtRulesModal .amz-bgt-save {
            width: 100%;
            border-radius: 6px;
            font-weight: 600;
            padding: 3px 8px;
            font-size: 12px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-add { margin-top: auto; border-style: dashed; }
        #amazonAdsBgtRulesModal .amz-auto-sync-btn {
            border-radius: 999px;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            color: #64748b;
            min-width: 168px;
        }
        #amazonAdsBgtRulesModal .amz-auto-sync-btn.is-on {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }
        #amazonAdsBgtRulesModal #amazonAdsBgtSaveApplyBtn {
            font-weight: 700;
            border-radius: 8px;
            padding: 6px 16px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table-responsive { margin-bottom: 0; flex: 1 1 auto; min-height: 0; overflow: auto; }
        /* BGT Rules modal polish: three roomy cards per row, readable tables, compact Sum. */
        #amazonAdsBgtRulesModal .modal-header { padding: 12px 18px; }
        #amazonAdsBgtRulesModal .modal-title { font-size: 17px !important; }
        #amazonAdsBgtRulesModal .modal-body { padding: 12px; gap: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-cols { gap: 12px; }
        #amazonAdsBgtRulesModal .amz-bgt-col {
            flex: 1 1 calc((100% - 24px) / 3);
            max-width: calc((100% - 24px) / 3);
            min-width: 300px;
            padding: 10px 14px 14px;
            border-radius: 12px;
            border: 1px solid #e3eaf3;
            border-top: 3px solid #0f766e;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar { border-top-color: #0f172a; margin-bottom: 12px; gap: 10px; }
        @media (max-width: 1100px) {
            #amazonAdsBgtRulesModal .amz-bgt-col { flex-basis: calc((100% - 12px) / 2); max-width: calc((100% - 12px) / 2); }
        }
        @media (max-width: 720px) {
            #amazonAdsBgtRulesModal .amz-bgt-col { flex-basis: 100%; max-width: 100%; min-width: 0; }
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols {
            flex-wrap: nowrap;
            /* Every card is as tall as the tallest one; each shows its whole table, no inner scrollbar. */
            align-items: stretch;
            overflow-x: auto;
            overflow-y: visible;
            padding-bottom: 10px;
            scroll-snap-type: x proximity;
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col {
            flex: 0 0 340px;
            width: 340px;
            min-width: 340px;
            max-width: 340px;
            scroll-snap-align: start;
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) { height: auto; overflow: visible; }
        /* Card header on one line: title on the left, the count badges (they change with the data) in the middle,
           expand / minimize on the right. */
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head {
            display: grid;
            grid-template-columns: minmax(0, auto) minmax(0, 1fr) auto;
            align-items: center;
            column-gap: 8px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head > .amz-bgt-title { grid-column: 1; justify-self: start; min-width: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head > .amz-bgt-count-badges { grid-column: 2; justify-self: center; margin: 0; flex-wrap: nowrap; min-width: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head > .amz-bgt-head-actions { grid-column: 3; justify-self: end; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) .amz-bgt-count-badge { font-size: 11px; padding: 3px 7px; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) .table-responsive { flex: 1 1 auto; overflow: visible; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) .amz-bgt-add { margin-top: 8px; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col.is-min { flex: 0 0 40px; width: 40px; min-width: 40px; max-width: 40px; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col.is-max { flex: 1 0 100%; width: auto; min-width: 100%; max-width: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col-head { padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid #eef2f7; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-col-head { border-bottom: 0; padding-bottom: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-title { font-size: 14px; }
        #amazonAdsBgtRulesModal .amz-bgt-min-btn,
        #amazonAdsBgtRulesModal .amz-bgt-exp-btn { width: 26px; height: 26px; border-radius: 8px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) { font-size: 13px; width: 100%; border-collapse: separate; border-spacing: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) thead th {
            font-size: 10px; padding: 7px 8px; background: #f1f5f9; border-color: #e6edf5; text-align: left;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) thead th.text-center { text-align: center; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) td { padding: 4px 6px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) tbody tr:hover td { background: #f8fafc; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) .form-control-sm {
            padding: 4px 8px; font-size: 13px; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; color: #0f172a;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) .form-control-sm:focus {
            border-color: #0f766e; background: #fff; box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.15);
        }
        #amazonAdsBgtRulesModal .amz-bgt-col td.amz-bgt-cnt { width: 64px; font-size: 13px; font-weight: 700; color: #0f766e; font-variant-numeric: tabular-nums; background: #f0fdfa; }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger { color: #ef4444; font-size: 0.9em; padding: 5px 7px; border-radius: 6px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:hover:not(:disabled) { background: #fef2f2; color: #dc2626; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table-responsive { margin-bottom: 10px; }
        #amazonAdsBgtRulesModal .amz-bgt-add { padding: 6px 10px; font-size: 13px; border-radius: 8px; border-width: 1.5px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table { height: auto; font-size: 13px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table th,
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td { padding: 5px 12px; font-size: 13px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td.text-end { font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr.amz-bgt-count-total td { background: #f1f5f9; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr.fw-semibold td { background: #0f766e; color: #fff; font-size: 14px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .table-responsive { flex: 0 1 380px; min-width: 260px; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badges { display: inline-flex; align-items: center; gap: 4px; margin: 0 auto 0 8px; flex-shrink: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badge { background: #0f766e; color: #fff; font-size: 12px; font-weight: 700; line-height: 1; padding: 4px 9px; border-radius: 999px; font-variant-numeric: tabular-nums; white-space: nowrap; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badge.is-partial { background: #f59e0b; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badge.is-nomatch { background: #e2e8f0; color: #475569; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-count-badges { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) tfoot td { background: #f1f5f9; border-top: 2px solid #cbd5e1; font-weight: 700; padding: 5px 6px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) tfoot td.amz-bgt-foot-label { text-align: left; padding-left: 10px; color: #475569; font-size: 12px; text-transform: uppercase; letter-spacing: 0.03em; }
        #amazonAdsBgtRulesModal .amz-bgt-col td.amz-bgt-cnt-sum { background: #ccfbf1; font-size: 14px; }
        #amazonAdsSbidRuleModal .modal-dialog {
            width: min(1440px, calc(100vw - 1.25rem));
            max-width: calc(100vw - 1.25rem);
            margin: 0.625rem auto;
        }
        #amazonAdsSbidRuleModal .modal-content {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18);
        }
        #amazonAdsSbidRuleModal .modal-header {
            background: #fff;
            border-bottom: 1px solid #e8eef5;
            padding: 14px 18px;
        }
        #amazonAdsSbidRuleModal .modal-title { font-weight: 700; color: #0f172a; letter-spacing: -0.01em; }
        #amazonAdsSbidRuleModal .amz-sbid-sub { color: #64748b; font-size: 12px; font-weight: 500; margin-top: 2px; }
        #amazonAdsSbidRuleModal .modal-body { background: #f4f7fb; padding: 14px 16px 16px; }
        #amazonAdsSbidRuleModal .modal-footer { background: #fff; border-top: 1px solid #e8eef5; padding: 10px 16px; }
        #amazonAdsSbidRuleModal .amz-sbid-thresholds {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 12px;
            padding: 10px 14px;
            border: 1px solid #e6edf5;
            border-radius: 14px;
            background: #fff;
            font-size: 13px;
            color: #334155;
        }
        #amazonAdsSbidRuleModal .amz-sbid-thresholds label { font-weight: 600; margin: 0; }
        #amazonAdsSbidRuleModal .amz-sbid-thresholds .form-control {
            width: 88px;
            min-width: 88px;
            max-width: 88px;
        }
        #amazonAdsSbidRuleModal .amz-sbid-cols {
            display: flex;
            gap: 12px;
            align-items: stretch;
        }
        #amazonAdsSbidRuleModal .amz-sbid-col {
            flex: 1 1 0;
            min-width: 0;
            display: flex;
            flex-direction: column;
            border: 1px solid #e6edf5;
            border-radius: 14px;
            padding: 12px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        #amazonAdsSbidRuleModal .amz-sbid-col-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            position: sticky;
            top: 0;
            z-index: 2;
            margin: -12px -12px 10px;
            padding: 10px 12px;
            background: #fff;
            border-bottom: 1px solid #e8eef5;
            border-radius: 14px 14px 0 0;
        }
        #amazonAdsSbidRuleModal .amz-sbid-title { font-weight: 700; font-size: 14px; color: #0f172a; letter-spacing: -0.01em; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-col-head,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-col-head,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-col-head { justify-content: center; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-title,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-title,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-title {
            color: #fff;
            padding: 4px 12px;
            border-radius: 8px;
            text-align: center;
        }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-title { background: #991b1b; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-title { background: #dc2626; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-title { background: #ec4899; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-min-btn,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-min-btn,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-min-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
        }
        #amazonAdsSbidRuleModal .amz-sbid-min-btn { border: 0; background: #f1f5f9; color: #334155; width: 22px; height: 22px; border-radius: 6px; padding: 0; line-height: 1; font-weight: 700; flex-shrink: 0; }
        #amazonAdsSbidRuleModal .amz-sbid-min-btn:hover { background: #e2e8f0; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min { flex: 0 0 40px; padding: 10px 4px; cursor: pointer; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min > :not(.amz-sbid-col-head) { display: none !important; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min .amz-sbid-col-head { flex-direction: column; justify-content: flex-start; height: 100%; margin: 0; padding: 0; gap: 10px; position: static; border: 0; border-radius: 0; background: transparent; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min .amz-sbid-min-btn { position: static; transform: none; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min .amz-sbid-title { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; }
        #amazonAdsSbidRuleModal .amz-sbid-chart-canvas { position: relative; width: 100%; height: 150px; }
        #amazonAdsSbidRuleModal .amz-sbid-chart-canvas canvas { display: block; width: 100% !important; height: 150px !important; }
        #amazonAdsSbidRuleModal .amz-sbid-legend { font-size: 12px; margin-top: 8px; color: #334155; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-row {
            display: grid;
            grid-template-columns: 8px minmax(0, 1fr) auto auto 8px;
            gap: 6px;
            align-items: center;
            padding: 2px 0;
        }
        #amazonAdsSbidRuleModal .amz-sbid-leg-head {
            display: grid;
            grid-template-columns: 8px minmax(0, 1fr) auto auto 8px;
            gap: 6px;
            align-items: center;
            padding: 0 0 4px;
            color: #94a3b8;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        #amazonAdsSbidRuleModal .amz-sbid-leg-head span:nth-child(3),
        #amazonAdsSbidRuleModal .amz-sbid-leg-head span:nth-child(4) { text-align: right; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-row strong { font-variant-numeric: tabular-nums; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-pct { color: #94a3b8; font-variant-numeric: tabular-nums; min-width: 2.2rem; text-align: right; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-total { margin-top: 4px; padding-top: 6px; border-top: 1px solid #e2e8f0; font-weight: 700; color: #0f172a; }
        #amazonAdsSbidRuleModal .amz-sbid-sum-all { margin-left: auto; font-weight: 700; color: #0f172a; }
        #amazonAdsSbidRuleModal .amz-sbid-swatch { width: 8px; height: 8px; border-radius: 50%; }
        #amazonAdsSbidRuleModal .amz-sbid-fields { margin-top: 10px; }
        #amazonAdsSbidRuleModal .amz-sbid-field {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 6px 0;
            border-top: 1px solid #eef2f7;
            font-size: 12px;
            color: #334155;
        }
        #amazonAdsSbidRuleModal .amz-sbid-field .form-control { width: 88px; min-width: 88px; max-width: 88px; text-align: right; }
        #amazonAdsSbidRuleModal .amz-sbid-note { margin-top: auto; padding-top: 10px; color: #64748b; font-size: 12px; }
        #amazonAdsSbidRuleModal #amazonAdsSbidRuleSaveBtn { border-radius: 8px; font-weight: 600; padding: 6px 14px; }
            .amz-pva-added { color: #16a34a; font-weight: 700; }
        .amz-pva-missing { color: #dc2626; font-weight: 700; }
        .amz-pva-over { color: #ea580c; font-weight: 700; }
        .amz-pva-extra { color: #2563eb; font-weight: 700; }
        .amz-pva-archived { color: #6b7280; font-weight: 700; }
        .amz-pva-na { color: #94a3b8; }
        .amz-pva-wrap { display: inline-flex; flex-direction: column; align-items: center; gap: 4px; line-height: 1.25; }
        .amz-pva-skus { display: inline-block; font-size: 10px; font-weight: 700; max-width: 240px; white-space: normal; word-break: break-word; padding: 2px 6px; border-radius: 4px; line-height: 1.35; text-align: left; }
        .amz-pva-skus--missing { color: #991b1b; background: #fee2e2; border: 1px solid #fca5a5; }
        .amz-pva-skus--over { color: #9a3412; background: #ffedd5; border: 1px solid #fdba74; }
        .amz-pva-skus--extra { color: #1e3a8a; background: #dbeafe; border: 1px solid #93c5fd; }
        .amz-pva-skus--archived { color: #374151; background: #e5e7eb; border: 1px solid #9ca3af; }
        .amz-pva-skus--skipped { color: #6b7280; background: #f3f4f6; border: 1px dashed #d1d5db; }
</style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['sub_title' => 'Amz Ads', 'page_title' => 'Amz Ads All'])

    <div class="row amz-ads-all">
        <div class="col-12">
            <div class="card">
                <div class="card-body py-2">
                    {{-- Summary cards: same block structure as Google Shopping. Values come from Amazon data (payload.kpiBlocks + the existing Spend / Sales / ACOS totals) and are filled by amzPaintKpiBlocks(). --}}
                    @php
                        $amzKpiCards = [
                            ['tag' => 'Yesterday', 'title' => 'Yesterday', 'items' => [
                                ['y_bgt', 'Y BGT', 'CURRENT daily budget set on Amazon (campaignBudgetAmount, L1 row), summed over the campaigns shown. Not the suggested SBGT.', null],
                                ['y_util', 'Y UTIL', 'Yesterday utilization = yesterday spend ÷ daily budget.', null],
                                ['y_bid', 'Y AVG BID', 'Yesterday avg bid = yesterday spend ÷ clicks (avg CPC).', null],
                                ['y_cvr', 'Y CVR%', 'Yesterday CVR% = yesterday sold ÷ clicks.', null],
                                ['y_acos', 'Y ACOS%', 'Yesterday ACOS% = yesterday spend ÷ yesterday ads sales.', ['amazonAdsYesterdayAcosBadgeDot', 'yacos', 'ACOS']],
                                ['y_tacos', 'Y TACOS%', 'Yesterday TACOS% (Total ACOS) = yesterday ad spend ÷ yesterday TOTAL Amazon sales (all orders, not only ad sales).', null],
                                ['y_clicks', 'Y CLICKS', 'Yesterday clicks (Amazon L1).', null],
                                ['y_sold', 'Y SOLD', 'Yesterday units sold (Amazon L1).', null],
                                ['y_sales', 'Y SALES', 'Yesterday ads sales (Amazon L1).', ['amazonAdsYesterdaySalesBadgeDot', 'ysales', 'Ads Sales']],
                                ['y_spend', 'Y SPEND', 'Yesterday spend (Amazon L1).', ['amazonAdsYesterdaySpendBadgeDot', 'yspend', 'Spend']],
                            ]],
                            ['tag' => 'L7', 'title' => 'L7', 'items' => [
                                ['l7_bid', 'AVG BID', 'L7 avg bid = 7-day spend ÷ clicks (avg CPC).', null],
                                ['l7_cvr', 'CVR%', 'L7 CVR% = 7-day sold ÷ clicks.', null],
                                ['l7_acos', 'ACOS%', 'L7 ACOS% = 7-day spend ÷ 7-day ads sales.', null],
                                ['l7_tacos', 'TACOS%', 'L7 TACOS% = 7-day ad spend ÷ 7-day TOTAL Amazon sales.', null],
                                ['l7_clicks', 'CLICKS', 'Clicks (L7).', null],
                                ['l7_sold', 'SOLD', 'Sold (L7).', null],
                                ['l7_sales', 'SALES', 'Ads sales (L7).', null],
                                ['l7_spend', 'SPEND', 'Amazon L7 spend for the selected table (SP+SB on All).', null],
                                ['l7_bgt_total', 'BGT × 7', 'CURRENT daily budget (Amazon, L7 row) × 7.', null],
                            ]],
                            ['tag' => 'L30', 'title' => 'L30', 'items' => [
                                ['l30_bid', 'AVG BID', 'L30 avg bid = 30-day spend ÷ clicks (avg CPC).', null],
                                ['l30_cvr', 'CVR%', 'Ads CVR = ads sold ÷ ads clicks (L30).', null],
                                ['l30_acos', 'ACOS%', 'Overall ACOS from Amazon L30.', null],
                                ['l30_clicks', 'CLICKS', 'Clicks (L30).', null],
                                ['l30_sold', 'SOLD', 'Sold (L30).', null],
                                ['l30_sales', 'SALES', 'Ads sales (L30).', null],
                                ['l30_spend', 'SPEND', 'Amazon L30 spend for the selected table (SP+SB on All).', null],
                                ['l30_bgt_total', 'BGT × 30', 'CURRENT daily budget (Amazon) × 30.', null],
                            ]],
                            ['tag' => 'Projected', 'title' => 'Projected', 'items' => [
                                ['p_bid', 'AVG BID', 'L7 avg bid = 7-day spend ÷ clicks (avg CPC).', null],
                                ['p_cvr', 'CVR%', 'L7 CVR% = 7-day sold ÷ clicks.', null],
                                ['p_acos', 'ACOS%', 'Projected ACOS% = projected spend ÷ projected ads sales.', null],
                                ['p_tacos', 'TACOS%', 'Projected TACOS% = projected spend ÷ projected TOTAL Amazon sales (L7 pace, all orders, not only ad sales).', null],
                                ['p_clicks', 'CLICKS', 'Projected clicks = L7 clicks ÷ 7 × 30.', null],
                                ['p_sold', 'SOLD', 'Projected sold = L7 sold ÷ 7 × 30.', null],
                                ['p_sales', 'SALES', 'Projected ads sales = L7 ads sales ÷ 7 × 30.', null],
                                ['p_spend', 'SPEND', 'Projected spend = L7 spend ÷ 7 × 30.', null],
                                ['p_bgt_total', 'BGT × 30', 'CURRENT daily budget (Amazon, L7 row) × 30.', null],
                            ]],
                        ];
                        $amzUtilCards = [
                            ['id' => 'u1', 'title' => 'Utilized Y', 'short' => 'Y', 'src' => 'yesterday utilisation (U1%)'],
                            ['id' => 'u7', 'title' => 'Utilized L7', 'short' => 'L7', 'src' => 'L7 utilisation (U7%)'],
                        ];
                    @endphp
                    <div class="amz-cards" id="amzSummaryCards">
                        @foreach ($amzKpiCards as $kpiCard)
                            <div class="amz-card amz-card--{{ strtolower($kpiCard['tag']) }}">
                                <div class="amz-card-title">{{ $kpiCard['title'] }}</div>
                                <div class="amz-card-tiles">
                                    @foreach ($kpiCard['items'] as [$kpiKey, $kpiText, $kpiTip, $kpiDot])
                                        <span id="amzKpi_{{ $kpiKey }}" class="amz-kpi-tile" data-kpi="{{ $kpiKey }}" title="{{ $kpiTip }}">@if ($kpiDot)<button type="button" class="amz-badge-history-dot is-none" id="{{ $kpiDot[0] }}" data-history="{{ $kpiDot[1] }}" data-label="{{ $kpiDot[2] }}" title="Click for history"><span></span></button>@else<button type="button" class="amz-badge-history-dot is-none" id="amzDot_{{ $kpiKey }}" data-history="kpi" data-kpi="{{ $kpiKey }}" data-label="{{ $kpiCard['tag'] }} {{ $kpiText }}" title="Click for history"><span></span></button>@endif{{ $kpiText }}:<span class="amz-kpi-val">—</span></span>
                                    @endforeach
                                    @if ($kpiCard['tag'] === 'L30')
                                        <button type="button" id="amzAcosFlagBtn" class="amz-kpi-tile amz-acos-flag-btn" aria-pressed="false" title="Green flag: campaigns whose L30 ACOS% is below their GPFT% (the GPFT% column, a PARENT campaign uses its child SKUs). Count covers the campaigns matching the current filters. Click to show only those rows, click again to clear."><i class="fas fa-flag"></i>ACOS%:<span class="amz-kpi-val" id="amzAcosFlagCount">0</span></button>
                                    @endif
                                    @if ($kpiCard['tag'] === 'Yesterday')
                                        <span id="amazonAdsCampaignBadgeWrap" class="amz-kpi-tile amz-kpi-campaign" title="Distinct campaigns matching Table + Stat + calendar. Amazon Enabled SP+SB is ~199; Stat=Enabled + All includes zero-activity ENABLED campaigns synced from Amazon.">CAMPAIGN:<span class="amz-kpi-val" id="amazonAdsCampaignBadgeValue">0</span></span>
                                        <span id="amzKpiActive" class="amz-kpi-tile amz-kpi-active" title="ENABLED campaigns out of the campaigns matching the current filters, and the share that is active.">ACTIVE:<span class="amz-kpi-val" id="amzKpiActiveValue">—</span><span class="amz-kpi-pct" id="amzKpiActivePct"></span></span>
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        {{-- Suggested BGT (SBGT): what the ACOS vs SBGT rule wants (not the budget currently set on Amazon — that is CURRENT BGT in the cards above). Same block structure as the other cards; element ids are unchanged so the existing budget / Lbgt / BID code keeps filling them. --}}
                        <div class="amz-card amz-card--sbgt" id="amzSbgtCard">
                            <div class="amz-card-title">Sugg BGT (SBGT)</div>
                            <div class="amz-card-tiles">
                                <span id="amazonAdsDailyBudgetBadgeWrap" class="amz-kpi-tile" title="SUGGESTED daily budget = sum of floored SBGT (from the ACOS vs SBGT rule) across campaigns in the current filters. This is what the rules want, not what is set on Amazon now (see CURRENT BGT in the L30 card). Open BGT Rules for the count at each budget.">SUGG DAILY BGT:<span class="amz-kpi-val" id="amazonAdsDailyBudgetBadgeValue">$0</span></span>
                                <span id="amazonAdsMonthlyBudgetBadgeWrap" class="amz-kpi-tile" title="SUGGESTED monthly budget = suggested daily budget (SBGT) × 30.">SUGG MONTHLY BGT:<span class="amz-kpi-val" id="amazonAdsMonthlyBudgetBadgeValue">$0</span></span>
                                <button type="button" id="amzBgtRefreshBtn" class="amz-kpi-tile amz-bgt-refresh-btn" title="Recount every campaign and refresh SUGG DAILY / MONTHLY BGT"><i class="fa-solid fa-rotate"></i><span class="amz-bgt-refresh-label">Refresh</span></button>
                                <div class="amz-kpi-tile amz-sbgt-group" title="Click an Lbgt color to show only those rows. Click again to clear.">
                                    <span class="amz-sync-toolbar-label">Lbgt</span>
                                    <div class="amz-sync-head-badges" data-sync-field="bgt"></div>
                                </div>
                                <div class="amz-kpi-tile amz-sbgt-group" title="Click a BID color to show only those rows. Click again to clear.">
                                    <span class="amz-sync-toolbar-label">BID</span>
                                    <div class="amz-sync-head-badges" data-sync-field="bid"></div>
                                </div>
                            </div>
                        </div>

                        {{-- Utilization bands (same as the grid / U7% pie): red < 66%, green 66–99%, pink > 99%. Y = U1%, L7 = U7%. --}}
                        @foreach ($amzUtilCards as $uc)
                            <div class="amz-card amz-card--util" id="amzUtilBlock_{{ $uc['id'] }}">
                                <div class="amz-card-title">{{ $uc['title'] }}</div>
                                <div class="amz-card-tiles">
                                    <span class="amz-kpi-tile amz-util-green" title="Campaigns whose {{ $uc['src'] }} is 66–99%."><button type="button" class="amz-badge-history-dot is-none" id="amzDot_{{ $uc['id'] }}_green" data-history="kpi" data-kpi="{{ $uc['id'] }}_green" data-label="Green util {{ $uc['short'] }}" title="Click for history"><span></span></button>UTIL ({{ $uc['short'] }}):<span class="amz-kpi-val" id="amzUtil_{{ $uc['id'] }}_66_99">0</span><span class="amz-kpi-pct" id="amzUtil_{{ $uc['id'] }}_66_99_pct">0%</span></span>
                                    <span class="amz-kpi-tile amz-util-red" title="Campaigns whose {{ $uc['src'] }} is under 66%."><button type="button" class="amz-badge-history-dot is-none" id="amzDot_{{ $uc['id'] }}_red" data-history="kpi" data-kpi="{{ $uc['id'] }}_red" data-label="Red util {{ $uc['short'] }}" title="Click for history"><span></span></button>UTIL ({{ $uc['short'] }}):<span class="amz-kpi-val" id="amzUtil_{{ $uc['id'] }}_lt66">0</span><span class="amz-kpi-pct" id="amzUtil_{{ $uc['id'] }}_lt66_pct">0%</span></span>
                                    <span class="amz-kpi-tile amz-util-pink" title="Campaigns whose {{ $uc['src'] }} is over 99%."><button type="button" class="amz-badge-history-dot is-none" id="amzDot_{{ $uc['id'] }}_pink" data-history="kpi" data-kpi="{{ $uc['id'] }}_pink" data-label="Pink util {{ $uc['short'] }}" title="Click for history"><span></span></button>UTIL ({{ $uc['short'] }}):<span class="amz-kpi-val" id="amzUtil_{{ $uc['id'] }}_gt99">0</span><span class="amz-kpi-pct" id="amzUtil_{{ $uc['id'] }}_gt99_pct">0%</span></span>
                                    <span class="amz-kpi-tile amz-util-total" id="amzUtil_{{ $uc['id'] }}_totalTile" title="All campaigns matching the filters (incl. those with no budget), and their average {{ $uc['src'] }} = total spend ÷ total budget (campaigns with a budget)."><button type="button" class="amz-badge-history-dot is-none" id="amzDot_{{ $uc['id'] }}_avg" data-history="kpi" data-kpi="{{ $uc['id'] }}_avg" data-label="Avg util {{ $uc['short'] }}" title="Click for history"><span></span></button>TOTAL ({{ $uc['short'] }}):<span class="amz-kpi-val" id="amzUtil_{{ $uc['id'] }}_total">0</span><span class="amz-kpi-pct" id="amzUtil_{{ $uc['id'] }}_avg">avg 0%</span></span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @include('partials.tabulator-column-box-css')
                    <div class="amz-ads-toolbar">
                        <div class="amz-ads-toolbar-actions">
                            <span id="amz-raw-total" class="badge bg-secondary">Total: —</span>
                            <span id="amz-raw-page-info" class="badge bg-light text-dark border">Page: —</span>
                            <button type="button" id="amz-raw-refresh" class="btn btn-sm btn-outline-primary amz-raw-icon-btn" title="Refresh grid" aria-label="Refresh grid">
                                <i class="fa fa-refresh"></i>
                            </button>
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button"
                                    id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                    aria-expanded="false" title="Columns">
                                    <i class="fas fa-columns"></i>
                                </button>
                                <ul class="dropdown-menu" id="column-dropdown-menu" aria-labelledby="columnVisibilityDropdown"></ul>
                            </div>
                            <button type="button" id="amazonAdsSectionExportBtn" class="btn btn-sm btn-success amz-raw-icon-btn" title="Download all rows as Excel (same columns, order and header colours as the table)" aria-label="Download all rows as Excel">
                                <i class="fas fa-file-excel"></i>
                            </button>
                            <a href="{{ route('amazon-ads.push-logs.index') }}" class="btn btn-sm btn-outline-secondary" title="Failed / skipped bid and budget pushes" aria-label="Fail Cpg"><i class="fas fa-triangle-exclamation"></i></a>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="amazonAdsBgtRulesBtn" data-bs-toggle="modal" data-bs-target="#amazonAdsBgtRulesModal" title="BGT Rules" aria-label="BGT Rules"><i class="fas fa-scale-balanced"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="amazonAdsBgtCapRulesBtn" data-bs-toggle="modal" data-bs-target="#amazonAdsBgtCapModal" title="BGT CAP rules" aria-label="BGT CAP rules"><i class="fas fa-gauge-high"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="amazonAdsSbgtHlRulesBtn" data-bs-toggle="modal" data-bs-target="#amazonAdsBgtRulesModal" title="SBGT HL" aria-label="SBGT HL"><i class="fas fa-heading"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="amazonAdsSbidRuleBtn" data-bs-toggle="modal" data-bs-target="#amazonAdsSbidRuleModal" title="SBID rule" aria-label="SBID rule"><i class="fas fa-percent"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="amazonAdsPrRuleBtn" data-bs-toggle="modal" data-bs-target="#amazonAdsPrRuleModal" title="Pause Rule" aria-label="Pause Rule"><i class="fas fa-pause"></i></button>
                            <span class="vr align-self-center d-none d-md-inline-block mx-1"></span>
                            <button type="button" class="btn btn-sm btn-warning text-dark" id="amazonAdsPushSbidBtn" title="Push SBID in chunks of 5 using the values shown on this page (SP/SB only).">
                                <i class="fa fa-cloud-upload-alt"></i> SBID
                            </button>
                            <button type="button" class="btn btn-sm btn-warning text-dark" id="amazonAdsPushBgtBtn" title="Manual BGT Push: push SBGT (daily budget) for the checked rows, or all eligible rows on this page (SP/SB only)." aria-label="Manual BGT Push">
                                <i class="fa fa-cloud-upload-alt"></i> BGT
                            </button>
                        </div>

                    <div id="amz-raw-filter-bar">
                        <div class="amz-raw-filter-fields">
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterReportType">Table</label>
                                <select id="amazonAdsFilterReportType" class="form-select form-select-sm amz-raw-filter-select">
                                    <option value="all_reports" selected>All (SP + SB)</option>
                                    <option value="sp_reports">SP reports</option>
                                    <option value="sb_reports">SB reports (HL)</option>
                                    <option value="sd_reports">SD reports</option>
                                    <option value="sp_keywords">SP keywords</option>
                                    <option value="sp_negatives">SP negatives</option>
                                    <option value="bid_caps">Bid caps</option>
                                    <option value="fbm_targeting">FBM targeting</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterSummaryRange">Range</label>
                                <select id="amazonAdsFilterSummaryRange" class="form-select form-select-sm amz-raw-filter-select">
                                    <option value="" selected>Calendar</option>
                                    <option value="L1">L1</option>
                                    <option value="L7">L7</option>
                                    <option value="L14">L14</option>
                                    <option value="L15">L15</option>
                                    <option value="L30">L30</option>
                                    <option value="L60">L60</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterDateFrom">From</label>
                                <input type="date" id="amazonAdsFilterDateFrom" class="form-control form-control-sm amz-raw-date-input">
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterDateTo">To</label>
                                <input type="date" id="amazonAdsFilterDateTo" class="form-control form-control-sm amz-raw-date-input">
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterU7">U7%</label>
                                <select id="amazonAdsFilterU7" class="form-select form-select-sm amz-raw-filter-select">
                                    <option value="" selected>All</option>
                                    <option value="lt66">&lt; 66%</option>
                                    <option value="66_99">66 – 99%</option>
                                    <option value="gt99">&gt; 99%</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterU2">U2%</label>
                                <select id="amazonAdsFilterU2" class="form-select form-select-sm amz-raw-filter-select">
                                    <option value="" selected>All</option>
                                    <option value="lt66">&lt; 66%</option>
                                    <option value="66_99">66 – 99%</option>
                                    <option value="gt99">&gt; 99%</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterU1">U1%</label>
                                <select id="amazonAdsFilterU1" class="form-select form-select-sm amz-raw-filter-select">
                                    <option value="" selected>All</option>
                                    <option value="lt66">&lt; 66%</option>
                                    <option value="66_99">66 – 99%</option>
                                    <option value="gt99">&gt; 99%</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field" id="amazonAdsFilterInvWrap">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterInv">Inv</label>
                                <select id="amazonAdsFilterInv" class="form-select form-select-sm amz-raw-filter-select" title="Shopify inventory on the Inv column">
                                    <option value="">All</option>
                                    <option value="zero">= 0</option>
                                    <option value="gt" selected>&gt; 0</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field">
                                <label class="amz-raw-filter-label mb-0" id="amazonAdsFilterCampaignStatusLabel">Stat</label>
                                <div class="dropdown amz-stat-filter" id="amazonAdsFilterCampaignStatus" data-bs-auto-close="outside">
                                    <button type="button" class="form-select form-select-sm amz-raw-filter-select amz-stat-filter-btn text-start" id="amazonAdsFilterCampaignStatusBtn" data-bs-toggle="dropdown" aria-expanded="false" aria-labelledby="amazonAdsFilterCampaignStatusLabel">Enabled</button>
                                    <div class="dropdown-menu amz-stat-filter-menu">
                                        <label class="amz-stat-filter-opt"><input class="form-check-input" type="checkbox" value="" data-stat-all> All</label>
                                        <label class="amz-stat-filter-opt is-on"><input class="form-check-input" type="checkbox" value="ENABLED" data-stat data-label="Enabled" checked> Enabled</label>
                                        <label class="amz-stat-filter-opt"><input class="form-check-input" type="checkbox" value="PAUSED" data-stat data-label="Paused"> Paused</label>
                                        <label class="amz-stat-filter-opt"><input class="form-check-input" type="checkbox" value="ARCHIVED" data-stat data-label="Archived"> Archived</label>
                                    </div>
                                </div>
                            </div>
                            <div class="amz-raw-filter-field" style="min-width:120px;">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterTargets">Targets</label>
                                <select id="amazonAdsFilterTargets" class="form-select form-select-sm amz-raw-filter-select" title="Filter by target count. M = 0. Under 50 red, 50–100 green, over 100 purple.">
                                    <option value="" selected>All</option>
                                    <option value="m" style="color:#dc3545">M (0)</option>
                                    <option value="lt50" style="color:#dc3545">&lt; 50</option>
                                    <option value="mid" style="color:#198754">50 – 100</option>
                                    <option value="gt100" style="color:#6f42c1">&gt; 100</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field" style="min-width:140px;">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterAcos">Acos</label>
                                <select id="amazonAdsFilterAcos" class="form-select form-select-sm amz-raw-filter-select" title="Filter by L30 ACOS band (same ranges as BGT Vs ACOS)">
                                    <option value="" selected>All</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field" style="min-width:150px;">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterAdsCvr">Ads CVR</label>
                                <select id="amazonAdsFilterAdsCvr" class="form-select form-select-sm amz-raw-filter-select" title="Filter by Ads CVR color band (same Amz page CVR L30 colors as the Ads CVR column)">
                                    <option value="" selected>All</option>
                                </select>
                            </div>
                            <div class="amz-raw-filter-field" style="min-width:150px;">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterViewsMin">Views</label>
                                <div class="d-flex gap-1" title="Filter by Vw L30 (views) range. Leave a side blank for no limit.">
                                    <input type="number" min="0" step="1" inputmode="numeric" id="amazonAdsFilterViewsMin" class="form-control form-control-sm amz-raw-range-input" placeholder="Views ≥" aria-label="Views from" style="width:74px;">
                                    <input type="number" min="0" step="1" inputmode="numeric" id="amazonAdsFilterViewsMax" class="form-control form-control-sm amz-raw-range-input" placeholder="Views ≤" aria-label="Views to" style="width:74px;">
                                </div>
                            </div>
                            <div class="amz-raw-filter-field" style="min-width:150px;">
                                <label class="amz-raw-filter-label mb-0" for="amazonAdsFilterSpendMin">Spend</label>
                                <div class="d-flex gap-1" title="Filter by L30 spend range ($). Leave a side blank for no limit.">
                                    <input type="number" min="0" step="any" inputmode="decimal" id="amazonAdsFilterSpendMin" class="form-control form-control-sm amz-raw-range-input" placeholder="Spend ≥" aria-label="Spend from" style="width:74px;">
                                    <input type="number" min="0" step="any" inputmode="decimal" id="amazonAdsFilterSpendMax" class="form-control form-control-sm amz-raw-range-input" placeholder="Spend ≤" aria-label="Spend to" style="width:74px;">
                                </div>
                            </div>
                            <div class="amz-raw-filter-actions d-flex align-items-end flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-primary" id="amazonAdsFilterApply" title="Apply" aria-label="Apply"><i class="fa fa-check"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="amazonAdsFilterClear" title="Clear" aria-label="Clear"><i class="fa fa-times"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="amazonAdsU7PieOpenBtn" data-bs-toggle="modal" data-bs-target="#amazonAdsU7PieModal" title="U7% mix" aria-label="U7% mix"><i class="fas fa-chart-pie"></i></button>
                            </div>
                        </div>
                    </div>
                    <input type="search" id="amz-filter-search" class="form-control form-control-sm" placeholder="Search Campaign..." autocomplete="off" aria-label="Search by campaign name" maxlength="100">
                    <span id="amz-raw-source-label" class="badge bg-dark text-nowrap flex-shrink-0"></span>
                    </div>

                    <div id="amz-raw-push-result" class="alert alert-secondary small d-none mt-2 mb-2 py-2" role="status" aria-live="polite">
                        <div class="fw-semibold mb-1" id="amz-raw-push-result-title"></div>
                        <pre id="amz-raw-push-result-pre" class="mb-0 small bg-white border rounded p-2" style="white-space:pre-wrap;max-height:280px;overflow:auto;"></pre>
                    </div>

                    <div id="amz-ads-raw-wrap">
                        <div id="amz-ads-raw-table"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- SBGT breakdown: opens when the SBGT total in a row is clicked (replaces the long hover tooltip). --}}
    <div class="modal fade" id="amzSbgtBreakdownModal" tabindex="-1" aria-labelledby="amzSbgtBreakdownTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered modal-fullscreen-lg-down">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <div class="min-w-0">
                        <h5 class="modal-title mb-0" id="amzSbgtBreakdownTitle">SBGT breakdown</h5>
                        <div class="small text-muted text-truncate" id="amzSbgtBreakdownCampaign"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="amzSbgtBreakdownBody"></div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <style>
        #amzSbgtBreakdownModal .sb-total { font-size: 2.4rem; font-weight: 800; line-height: 1; }
        #amzSbgtBreakdownModal .sb-banner { border-radius: .5rem; padding: .75rem 1rem; font-size: 1rem; font-weight: 600; }
        #amzSbgtBreakdownModal .sb-banner--bad { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        #amzSbgtBreakdownModal .sb-banner--ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        #amzSbgtBreakdownModal .sb-banner--push { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
        #amzSbgtBreakdownModal table.sb-table th { font-size: .78rem; text-transform: uppercase; letter-spacing: .03em; color: #475569; white-space: nowrap; }
        #amzSbgtBreakdownModal table.sb-table td { vertical-align: middle; font-size: .95rem; }
        #amzSbgtBreakdownModal .sb-amt { font-weight: 800; font-size: 1.15rem; text-align: right; white-space: nowrap; }
        #amzSbgtBreakdownModal .sb-amt--pos { color: #15803d; }
        #amzSbgtBreakdownModal .sb-amt--neg { color: #dc2626; }
        #amzSbgtBreakdownModal .sb-amt--zero { color: #64748b; }
        #amzSbgtBreakdownModal .sb-amt--none { color: #94a3b8; font-weight: 600; }
        #amzSbgtBreakdownModal .sb-formula { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.05rem; background: #f1f5f9; border-radius: .5rem; padding: .6rem .9rem; overflow-x: auto; white-space: nowrap; }
        .amz-sbgt-click { cursor: pointer; text-decoration: underline dotted; text-underline-offset: 3px; }
    </style>

    <div class="modal fade" id="amazonAdsU7PieModal" tabindex="-1" aria-labelledby="amazonAdsU7PieModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsU7PieModalLabel">U7% mix</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <p class="small text-muted mb-2">Row counts by U7% band (U7 grid filter ignored). Click a slice for the last 30 days.</p>
                    <div id="amazonAdsU7Pie" role="img" aria-label="U7 percent distribution pie chart"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsU7HistoryModal" tabindex="-1" aria-labelledby="amazonAdsU7HistoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsU7HistoryModalLabel">U7% — daily row counts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2" id="amazonAdsU7HistoryModalSub">Last 30 calendar days. Same U2/U1/Stat filters as the grid; U7 filter ignored.</p>
                    <div id="amazonAdsU7HistoryModalLoading" class="small text-muted">Loading…</div>
                    <p class="small text-danger mb-0 d-none" id="amazonAdsU7HistoryModalError" role="alert"></p>
                    <div class="table-responsive" style="max-height: 60vh;">
                        <table class="table table-sm table-striped mb-0 d-none" id="amazonAdsU7HistoryTable">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col" data-u7-bucket-col="lt66">&lt; 66%</th>
                                    <th scope="col" data-u7-bucket-col="66_99">66–99%</th>
                                    <th scope="col" data-u7-bucket-col="gt99">&gt; 99%</th>
                                    <th scope="col" data-u7-bucket-col="na">N/A</th>
                                    <th scope="col">Total</th>
                                </tr>
                            </thead>
                            <tbody id="amazonAdsU7HistoryTableBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade p-0" id="amazonAdsCpcAvgHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="amazonAdsCpcAvgHistoryTitle">CPC — Rolling 30 Days</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="amazonAdsCpcAvgRange" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="31">31 Days</option>
                            <option value="32">32 Days</option>
                            <option value="35">35 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="amazonAdsCpcAvgHistoryContainer" style="height: 28vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="amazonAdsCpcAvgHistoryCanvas"></canvas>
                        </div>
                        <div style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div id="amazonAdsCpcAvgHighestLabel" style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="amazonAdsCpcAvgHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="amazonAdsCpcAvgMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div id="amazonAdsCpcAvgLowestLabel" style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="amazonAdsCpcAvgLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="amazonAdsCpcAvgHistoryLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="amazonAdsCpcAvgHistoryEmpty" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0" id="amazonAdsCpcAvgHistoryEmptyText">Daily CPC is not available for this campaign.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsLRangeModal" tabindex="-1" aria-labelledby="amazonAdsLRangeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsLRangeModalLabel">L1–L7</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <p class="small text-muted mb-2" id="amazonAdsLRangeModalSub"></p>
                    <div id="amazonAdsLRangeModalLoading" class="small text-muted">Loading…</div>
                    <p class="small text-danger mb-0 d-none" id="amazonAdsLRangeModalError" role="alert"></p>
                    <div id="amazonAdsLRangeBoxes" class="amz-lrange-boxes d-none"></div>
                    <div id="amazonAdsLRangeP30" class="amz-lrange-p30 d-none"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsAuditModal" tabindex="-1" aria-labelledby="amazonAdsAuditModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsAuditModalLabel">AI audit - why not enough clicks?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <p class="small text-muted mb-2" id="amazonAdsAuditModalSub"></p>
                    <div id="amazonAdsAuditModalBody"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsCampaignSkusModal" tabindex="-1" aria-labelledby="amazonAdsCampaignSkusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-xl modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsCampaignSkusModalLabel">Campaign SKUs</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2" id="amazonAdsCampaignSkusModalSub"></p>
                    <div id="amazonAdsSbAdTools" class="d-none mb-2">
                        <div class="d-flex gap-2 align-items-center flex-wrap">
                            <input type="text" class="form-control form-control-sm" id="amazonAdsSbAdAddInput" placeholder="SKU or ASIN" style="max-width: 220px;" autocomplete="off">
                            <button type="button" class="btn btn-sm btn-primary" id="amazonAdsSbAdAddBtn">Add to SB ad</button>
                            <label class="small mb-0 d-flex align-items-center gap-1" style="color:#334155;">
                                <input type="checkbox" id="amazonAdsSbShowParent" checked>
                                Show parent SKUs
                            </label>
                        </div>
                        <div class="small text-muted mt-1">SB only. Adds or removes products on the Amazon creative. Parent SKUs are the children of this campaign name.</div>
                    </div>
                    <div id="amazonAdsCampaignSkusLoading" class="small text-muted">Loading…</div>
                    <p class="small text-danger mb-0 d-none" id="amazonAdsCampaignSkusError" role="alert"></p>
                    <p class="small text-success mb-2 d-none" id="amazonAdsCampaignSkusOk" role="status"></p>
                    <div class="table-responsive" style="max-height: 60vh;">
                        <table class="table table-sm table-striped mb-0 d-none" id="amazonAdsCampaignSkusTable">
                            <thead>
                                <tr>
                                    <th>Image</th>
                                    <th>Inv</th>
                                    <th>SKU</th>
                                    <th>ASIN</th>
                                    <th>Item Price</th>
                                    <th>LMP</th>
                                    <th>Reviews</th>
                                    <th>State</th>
                                    <th class="amz-sb-ad-col d-none"></th>
                                </tr>
                            </thead>
                            <tbody id="amazonAdsCampaignSkusTableBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsSkuLmpModal" tabindex="-1" aria-labelledby="amazonAdsSkuLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsSkuLmpModalLabel">LMP</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2" id="amazonAdsSkuLmpModalSub">Item price plus paid shipping. Free shipping does not add.</p>
                    <div class="table-responsive" style="max-height: 60vh;">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Image</th>
                                    <th>ASIN</th>
                                    <th>Item Price</th>
                                    <th>Ship</th>
                                    <th>LMP</th>
                                    <th>Seller</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="amazonAdsSkuLmpTableBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsBgtRulesModal" tabindex="-1" aria-labelledby="amazonAdsBgtRulesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fs-6 mb-0" id="amazonAdsBgtRulesModalLabel">BGT Rules</h5>
                        <div class="amz-bgt-sub" id="amazonAdsBgtRulesModalSub">SBGT = Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + Bgt Reviews + Bgt Dil + Bgt GPFT + Bgt FLAG. Save and apply writes every rule, then refreshes the page. Auto Push &amp; Pull, when on, pulls live Amazon BGT and BID and pushes only mismatches.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="amz-bgt-col amz-bgt-sumbar" data-amz-bgt-panel="sum">
                            <div class="amz-bgt-col-head">
                                <div>
                                    <div class="amz-bgt-title" title="SBGT = Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + Bgt Reviews + Bgt Dil + Bgt GPFT + Bgt FLAG. The total is floored. A total of 0 pauses the campaign.">Sum</div>
                                    <div class="amz-bgt-sum-sub">Each badge is one daily budget: campaign count, and what that group costs per day. Daily budget is the sum.</div>
                                </div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-min-btn" title="Minimize Sum" aria-label="Minimize Sum">−</button></span>
                            </div>
                            <div class="amz-bgt-budget-badges" id="amz-bgt-budget-badges"></div>
                        </div>
                    <div class="amz-bgt-cols">
                        <div class="amz-bgt-col" data-amz-bgt-panel="acos">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive L30 ACOS% range. Use 9999 on To for the highest band. A $0 here is added as zero. The campaign pauses only when the six-part SBGT total is $0.">BGT Vs ACOS</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs ACOS" aria-label="Minimize BGT Vs ACOS">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>SBGT</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtRuleAddBandBtn">Add band</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="views">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Amz page View L7 (parent Sess7). 0 is allowed for From and Bgt Views.">BGT Vs VIEWS</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs VIEWS" aria-label="Minimize BGT Vs VIEWS">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtViewsRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtViewsRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtViewsRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtViewsRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="cvr">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Amz page CVR L30 (parent A L30 ÷ Sess30 × 100). 0 is allowed for From and Bgt Cvr.">BGT Vs CVR</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs CVR" aria-label="Minimize BGT Vs CVR">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtCvrRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtCvrRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtCvrRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtCvrRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="prc">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Price range (Amz list, else LMP). 0 is allowed for From and Bgt Prc.">BGT PRC</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT PRC" aria-label="Minimize BGT PRC">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtPrcRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtPrcRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtPrcRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtPrcRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="reviews">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Reviews star range, same rating as the Reviews column.">BGT Vs REVIEWS</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs REVIEWS" aria-label="Minimize BGT Vs REVIEWS">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtReviewsRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Cap BGT</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtReviewsRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtReviewsRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtReviewsRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="dil">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Dil% (ovl30 ÷ Inv × 100). Defaults: Pink 50%+, Green 25–50, Red under 25. 0 is allowed for From and Bgt Dil.">BGT Vs Dil</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs Dil" aria-label="Minimize BGT Vs Dil">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtDilRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtDilRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtDilRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtDilRuleModalError" role="alert"></p>
                        </div>


                        <div class="amz-bgt-col" data-amz-bgt-panel="gpft">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Avg GPFT % of the campaign's SKU(s) (the GPFT column, same as /amazon-tabulator-view; a PARENT campaign uses the average of its child SKUs). First matching slab wins, top to bottom. Negative From, To, and Bgt are allowed. Default budgets are 0 until you set them.">BGT Vs GPFT%</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs GPFT%" aria-label="Minimize BGT Vs GPFT%">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtGpftRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From %</th>
                                            <th>To %</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtGpftRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtGpftRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtGpftRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="flag">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Only campaigns with a green flag (L30 spend and L30 ACOS% below GPFT%, the Flag column). The slab input is the gap = GPFT% − ACOS% in percentage points. First matching slab wins, top to bottom. Negative From, To, and Bgt are allowed. Default budgets are 0 until you set them. Campaigns without a flag get nothing from this rule.">BGT Vs FLAG</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs FLAG" aria-label="Minimize BGT Vs FLAG">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtFlagRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th title="Gap = GPFT% − ACOS% (percentage points)">From %</th>
                                            <th>To %</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtFlagRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtFlagRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtFlagRuleModalError" role="alert"></p>
                        </div>


                        </div>
                    </div>
                <div class="modal-footer">
                    <div class="small text-muted me-auto" id="amz-bgt-status"></div>
                    <button type="button" class="btn btn-sm amz-auto-sync-btn" id="amazonAdsAutoPushPullBtn" aria-pressed="false" title="When on, each page load pulls live Amazon BGT and BID and pushes only values that differ. SBGT 0 pauses.">Auto Push &amp; Pull: OFF</button>
                    <button type="button" class="btn btn-sm btn-primary" id="amazonAdsBgtSaveApplyBtn">Save and apply</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsSbidRuleModal" tabindex="-1" aria-labelledby="amazonAdsSbidRuleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fs-6 mb-0" id="amazonAdsSbidRuleModalLabel">SBID rule</h5>
                        <div class="amz-sbid-sub">Both U7% and U1% below the first threshold use the &lt; Utilized box; both below Low % (but not both below the first threshold) use the second box. Each box uses its CPC multipliers (an L1 or L7 CPC under ${{ number_format(\App\Services\Amazon\AmazonBidUtilizationService::LOW_CPC_THRESHOLD, 2) }} gets +${{ number_format(\App\Services\Amazon\AmazonBidUtilizationService::LOW_CPC_FLAT_ADD, 2) }} instead of the multiplier). If L1, L2, and L7 CPC are missing and Avg CPC exists, SBID = Avg CPC + the box add-on; otherwise the box fallback is used. Both above the high threshold use × L1 CPC. Everything else shows —.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="amz-sbid-thresholds">
                        <label for="amazonAdsSbidRuleUtilVlow">Very low %</label>
                        <input type="number" step="0.1" class="form-control form-control-sm" id="amazonAdsSbidRuleUtilVlow" name="util_vlow" required title="Both U7% and U1% below this use the first (&lt; Utilized) box. Must be below Low %.">
                        <label for="amazonAdsSbidRuleUtilLow">Low %</label>
                        <input type="number" step="0.1" class="form-control form-control-sm" id="amazonAdsSbidRuleUtilLow" name="util_low" required title="Both U7% and U1% must be below this">
                        <label for="amazonAdsSbidRuleUtilHigh">High %</label>
                        <input type="number" step="0.1" class="form-control form-control-sm" id="amazonAdsSbidRuleUtilHigh" name="util_high" required title="Both U7% and U1% must be above this">
                        <span class="text-muted">Counts are every campaign in the current filters, the same set as the CAMPAIGN badge.</span>
                        <span class="amz-sbid-sum-all">Sum of counts: <span id="amazonAdsSbidSumAll">0</span></span>
                    </div>
                    <div class="amz-sbid-cols">
                        <div class="amz-sbid-col" data-amz-sbid-panel="vlow">
                            <div class="amz-sbid-col-head">
                                <div class="amz-sbid-title" id="amzSbidTitleVlow" title="Both U7% and U1% are below the Very low % threshold">&#60; Utilized 30</div>
                                <button type="button" class="amz-sbid-min-btn" title="Minimize < Utilized 30" aria-label="Minimize < Utilized 30">−</button>
                            </div>
                            <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-vlow"></canvas></div>
                            <div class="amz-sbid-legend" id="amz-sbid-leg-vlow"></div>
                            <div class="amz-sbid-fields">
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleVlowMultL1">× L1 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowMultL1" name="vlow_mult_l1" required>
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleVlowMultL2">× L2 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowMultL2" name="vlow_mult_l2" required>
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleVlowMultL7">× L7 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowMultL7" name="vlow_mult_l7" required>
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleVlowAvgCpcAdd">Avg CPC +</label>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowAvgCpcAdd" name="vlow_avg_cpc_add" required title="Added to Avg CPC when L1, L2, and L7 CPC are missing">
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleVlowFallback">Fallback</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowFallback" name="vlow_fallback" required title="Used when L1, L2, and L7 CPC are missing and Avg CPC is missing">
                                </div>
                            </div>
                        </div>
                        <div class="amz-sbid-col" data-amz-sbid-panel="below">
                            <div class="amz-sbid-col-head">
                                <div class="amz-sbid-title" id="amzSbidTitleBelow" title="Both U7% and U1% are below the Low % threshold, but not both below the Very low % threshold">30 to 66 Utilized</div>
                                <button type="button" class="amz-sbid-min-btn" title="Minimize 30 to 66 Utilized" aria-label="Minimize 30 to 66 Utilized">−</button>
                            </div>
                            <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-below"></canvas></div>
                            <div class="amz-sbid-legend" id="amz-sbid-leg-below"></div>
                            <div class="amz-sbid-fields">
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleLowMultL1">× L1 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleLowMultL1" name="both_low_mult_l1" required>
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleLowMultL2">× L2 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleLowMultL2" name="both_low_mult_l2" required>
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleLowMultL7">× L7 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleLowMultL7" name="both_low_mult_l7" required>
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleAvgCpcAdd">Avg CPC +</label>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="amazonAdsSbidRuleAvgCpcAdd" name="avg_cpc_add" required title="Added to Avg CPC when L1, L2, and L7 CPC are missing">
                                </div>
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleBothLowFallback">Fallback</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleBothLowFallback" name="both_low_fallback" required title="Used when L1, L2, and L7 CPC are missing and Avg CPC is missing">
                                </div>
                            </div>
                        </div>
                        <div class="amz-sbid-col" data-amz-sbid-panel="mid">
                            <div class="amz-sbid-col-head">
                                <div class="amz-sbid-title" title="U7% and U1% are not both below the low threshold and not both above the high threshold">Between</div>
                                <button type="button" class="amz-sbid-min-btn" title="Minimize Between" aria-label="Minimize Between">−</button>
                            </div>
                            <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-mid"></canvas></div>
                            <div class="amz-sbid-legend" id="amz-sbid-leg-mid"></div>
                            <div class="amz-sbid-note">SBID shows — for these campaigns.</div>
                        </div>
                        <div class="amz-sbid-col" data-amz-sbid-panel="above">
                            <div class="amz-sbid-col-head">
                                <div class="amz-sbid-title" title="Both U7% and U1% are above 99%">&#62; 99% Utilized</div>
                                <button type="button" class="amz-sbid-min-btn" title="Minimize > 99% Utilized" aria-label="Minimize > 99% Utilized">−</button>
                            </div>
                            <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-above"></canvas></div>
                            <div class="amz-sbid-legend" id="amz-sbid-leg-above"></div>
                            <div class="amz-sbid-fields">
                                <div class="amz-sbid-field">
                                    <label class="mb-0" for="amazonAdsSbidRuleHighMultL1">× L1 CPC</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleHighMultL1" name="both_high_mult_l1" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="small text-danger me-auto d-none" id="amazonAdsSbidRuleModalError" role="alert"></div>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-primary" id="amazonAdsSbidRuleSaveBtn">Save &amp; refresh grid</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsBgtCapModal" tabindex="-1" aria-labelledby="amazonAdsBgtCapModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsBgtCapModalLabel">BGT CAP rules</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <p class="small text-muted mb-0">Caps SBGT of a parent's KW / PT / HL ads when their ACOS% is yellow or red on <a href="{{ route('amazon.ads.missing') }}" target="_blank" rel="noopener">Missing Ads</a> (lifetime data, spend of $30 or less ignored). Only lowers a budget. A cap of <strong>$0 pauses</strong> the ad.</p>
                        <div class="form-check form-switch mb-0 flex-shrink-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="amazonAdsBgtCapEnabled">
                            <label class="form-check-label small fw-semibold" for="amazonAdsBgtCapEnabled"><span id="amazonAdsBgtCapEnabledLbl">OFF</span></label>
                        </div>
                    </div>
                    <table class="table table-sm align-middle mb-2">
                        <thead>
                            <tr class="small text-muted">
                                <th style="width: 20%;">Slab</th>
                                <th><span class="badge" style="background:#ffc107;color:#212529;">Yellow</span> cap $ · capped</th>
                                <th><span class="badge bg-danger">Red</span> cap $ · capped</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ([['kw', 'KW'], ['pt', 'PT'], ['hl', 'HL']] as [$capKey, $capLabel])
                                <tr>
                                    <td class="fw-semibold small">{{ $capLabel }}</td>
                                    @foreach (['yellow', 'red'] as $capColour)
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="input-group input-group-sm" style="max-width: 100px;">
                                                    <span class="input-group-text">$</span>
                                                    <input type="number" min="0" max="9999" step="1" value="1" class="form-control amz-bgt-cap-input" id="amazonAdsBgtCap_{{ $capKey }}_{{ $capColour }}" data-key="{{ $capKey }}" data-colour="{{ $capColour }}">
                                                </div>
                                                <span class="small text-muted"><strong id="amazonAdsBgtCapCount_{{ $capKey }}_{{ $capColour }}">0</strong></span>
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="border rounded p-2 mb-2 bg-light" id="amazonAdsBgtCapDilCard">
                        <div class="d-flex align-items-center flex-wrap gap-2 small">
                            <span class="fw-semibold">Inv Dil%</span>
                            <span>above</span>
                            <div class="input-group input-group-sm" style="max-width: 110px;">
                                <input type="number" min="0" max="100000" step="any" value="50" class="form-control" id="amazonAdsBgtCapDilAbove" aria-label="Inv Dil% threshold">
                                <span class="input-group-text">%</span>
                            </div>
                            <span>&rarr; cap ads BGT at</span>
                            <div class="input-group input-group-sm" style="max-width: 100px;">
                                <span class="input-group-text">$</span>
                                <input type="number" min="0" max="9999" step="1" value="1" class="form-control" id="amazonAdsBgtCapDilCap" aria-label="Inv Dil% cap">
                            </div>
                            <span class="text-muted ms-auto"><strong id="amazonAdsBgtCapDilCount">0 of 0</strong></span>
                        </div>
                        <div class="small text-muted mt-1">If a campaign's Inv Dil% is above the threshold, its SBGT is capped at the amount (all ad types, any ACOS color). Where a color cap also applies, the lower one wins.</div>
                    </div>
                    <div class="border rounded p-2 mb-2 bg-light" id="amazonAdsBgtCapRevLowCard">
                        <div class="d-flex align-items-center flex-wrap gap-2 small">
                            <span class="fw-semibold">Reviews</span>
                            <span>below</span>
                            <input type="number" min="0" max="5" step="any" value="3" class="form-control form-control-sm" style="max-width: 80px;" id="amazonAdsBgtCapRevLowBelow" aria-label="Reviews threshold">
                            <span>&rarr; cap ads BGT at</span>
                            <div class="input-group input-group-sm" style="max-width: 100px;">
                                <span class="input-group-text">$</span>
                                <input type="number" min="0" max="9999" step="1" value="0" class="form-control" id="amazonAdsBgtCapRevLowCap" aria-label="Reviews low cap">
                            </div>
                            <span class="text-muted ms-auto"><strong id="amazonAdsBgtCapRevLowCount">0 of 0</strong></span>
                        </div>
                        <div class="small text-muted mt-1">If a campaign's review rating is below the threshold, its SBGT is capped at the amount ($0 pauses). Campaigns with no rating are skipped.</div>
                    </div>
                    <div class="border rounded p-2 mb-2 bg-light" id="amazonAdsBgtCapRevMidCard">
                        <div class="d-flex align-items-center flex-wrap gap-2 small">
                            <span class="fw-semibold">Reviews</span>
                            <span>between</span>
                            <input type="number" min="0" max="5" step="any" value="3" class="form-control form-control-sm" style="max-width: 80px;" id="amazonAdsBgtCapRevMidFrom" aria-label="Reviews range from">
                            <span>and</span>
                            <input type="number" min="0" max="5" step="any" value="4" class="form-control form-control-sm" style="max-width: 80px;" id="amazonAdsBgtCapRevMidTo" aria-label="Reviews range to">
                            <span>&rarr; cap ads BGT at</span>
                            <div class="input-group input-group-sm" style="max-width: 100px;">
                                <span class="input-group-text">$</span>
                                <input type="number" min="0" max="9999" step="1" value="1" class="form-control" id="amazonAdsBgtCapRevMidCap" aria-label="Reviews mid cap">
                            </div>
                            <span class="text-muted ms-auto"><strong id="amazonAdsBgtCapRevMidCount">0 of 0</strong></span>
                        </div>
                        <div class="small text-muted mt-1">If a campaign's review rating is from the first value up to (not including) the second, its SBGT is capped at the amount. Where several caps apply, the lowest one wins.</div>
                    </div>
                    <div class="border rounded p-2 mb-2 bg-light" id="amazonAdsBgtCapPriceCard">
                        <div class="fw-semibold small mb-1">Price</div>
                        <div class="d-flex align-items-center flex-wrap gap-2 small mb-1">
                            <span>Up to $</span>
                            <input type="number" min="0" max="100000" step="any" value="20" class="form-control form-control-sm" style="max-width: 80px;" id="amazonAdsBgtCapPriceLowUpto" aria-label="Price low limit">
                            <span>&rarr; cap ads BGT at</span>
                            <div class="input-group input-group-sm" style="max-width: 100px;">
                                <span class="input-group-text">$</span>
                                <input type="number" min="0" max="9999" step="1" value="1" class="form-control" id="amazonAdsBgtCapPriceLowCap" aria-label="Price low cap">
                            </div>
                            <span class="text-muted ms-auto"><strong id="amazonAdsBgtCapPriceLowCount">0 of 0</strong></span>
                        </div>
                        <div class="d-flex align-items-center flex-wrap gap-2 small mb-1">
                            <span>Above the first, up to $</span>
                            <input type="number" min="0" max="100000" step="any" value="50" class="form-control form-control-sm" style="max-width: 80px;" id="amazonAdsBgtCapPriceMidUpto" aria-label="Price mid limit">
                            <span>&rarr; cap ads BGT at</span>
                            <div class="input-group input-group-sm" style="max-width: 100px;">
                                <span class="input-group-text">$</span>
                                <input type="number" min="0" max="9999" step="1" value="2" class="form-control" id="amazonAdsBgtCapPriceMidCap" aria-label="Price mid cap">
                            </div>
                            <span class="text-muted ms-auto"><strong id="amazonAdsBgtCapPriceMidCount">0 of 0</strong></span>
                        </div>
                        <div class="d-flex align-items-center flex-wrap gap-2 small">
                            <span>Above the second &rarr; cap ads BGT at</span>
                            <div class="input-group input-group-sm" style="max-width: 100px;">
                                <span class="input-group-text">$</span>
                                <input type="number" min="0" max="9999" step="1" value="3" class="form-control" id="amazonAdsBgtCapPriceHighCap" aria-label="Price high cap">
                            </div>
                            <span class="text-muted ms-auto"><strong id="amazonAdsBgtCapPriceHighCount">0 of 0</strong></span>
                        </div>
                        <div class="small text-muted mt-1">Caps SBGT by the campaign's price (all ad types, any ACOS color). Defaults: up to $20 = $1, $20&ndash;$50 = $2, more than $50 = $3. Campaigns with no price are skipped. Where several caps apply, the lowest one wins.</div>
                    </div>
                    <div class="small text-muted mb-1">Count = budgets lowered by the cap of all campaigns in that color.</div>
                    <div class="small">Total capped BGTs: <strong id="amazonAdsBgtCapTotal">0</strong> <span class="text-muted" id="amazonAdsBgtCapNote"></span></div>
                    <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtCapError" role="alert"></p>
                    <p class="small text-success mb-0 mt-2 d-none" id="amazonAdsBgtCapOk" role="status"></p>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-primary" id="amazonAdsBgtCapSaveBtn">Save &amp; refresh grid</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amazonAdsPrRuleModal" tabindex="-1" aria-labelledby="amazonAdsPrRuleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amazonAdsPrRuleModalLabel">Pause Rule — auto-pause</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">Runs on <strong>Save &amp; apply</strong> and daily at 18:25 IST. Old ads stay paused. Rules 2–4 always use lifetime data and ignore ads with spend of $30 or less. Rules 2–4 are ON by default.</p>

                    <div class="border rounded p-2 mb-2">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <div class="fw-semibold small">1. Dil% <span class="text-muted fw-normal">— pause PARENT + child SKU when Dil% ≥</span></div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="amazonAdsPrEnabled" checked>
                                <label class="form-check-label small" for="amazonAdsPrEnabled"><span id="amazonAdsPrEnabledLbl">ON</span></label>
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
                            <div class="input-group input-group-sm" style="max-width: 140px;">
                                <input type="number" min="0" max="100000" step="1" class="form-control" id="amazonAdsPrDilAbove" value="100">
                                <span class="input-group-text">%</span>
                            </div>
                            <span class="small text-muted">Paused by this rule: <strong id="amazonAdsPauseCount_dil">0</strong></span>
                        </div>
                        <div class="small text-muted mt-1">Only recently Dil-paused PARENT campaigns turn back on (Active Again).</div>
                    </div>

                    @foreach ([['kw', 2, 'KW'], ['pt', 3, 'PT'], ['hl', 4, 'HL']] as [$acosKey, $acosNum, $acosLabel])
                        <div class="border rounded p-2 mb-2">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div class="fw-semibold small">{{ $acosNum }}. {{ $acosLabel }} ACOS% <span class="text-muted fw-normal">— pause {{ $acosLabel }} ads when ACOS% is red on <a href="{{ route('amazon.ads.missing') }}" target="_blank" rel="noopener">Missing Ads</a></span></div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input amz-acos-rule-switch" type="checkbox" role="switch" id="amazonAdsAcosRule_{{ $acosKey }}" data-rule="{{ $acosKey }}">
                                    <label class="form-check-label small" for="amazonAdsAcosRule_{{ $acosKey }}"><span id="amazonAdsAcosRuleLbl_{{ $acosKey }}">OFF</span></label>
                                </div>
                            </div>
                            <div class="small text-muted mt-1">
                                Red now: <strong id="amazonAdsRedNow_{{ $acosKey }}">–</strong>
                                · Still active: <strong id="amazonAdsRedActive_{{ $acosKey }}">–</strong>
                                · Paused by this rule: <strong id="amazonAdsPauseCount_{{ $acosKey }}">0</strong>
                            </div>
                            <div class="small text-muted">Lifetime data, only spend above $30. Never turned back on automatically.</div>
                        </div>
                    @endforeach
                    <p class="small text-danger mb-0 mt-3 d-none" id="amazonAdsPrRuleModalError" role="alert"></p>
                    <p class="small text-success mb-0 mt-2 d-none" id="amazonAdsPrRuleModalOk" role="status"></p>
                </div>
                <div class="modal-footer py-2 d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="amazonAdsPrRuleSaveBtn">Save</button>
                    <button type="button" class="btn btn-sm btn-danger" id="amazonAdsPrRuleApplyBtn">Save &amp; apply to Amazon</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="amzTaskModal" tabindex="-1" aria-labelledby="amzTaskLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0" id="amzTaskLabel">Assign Task</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="amz-task-form">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="amz-task-group">Group</label>
                            <input type="text" class="form-control" id="amz-task-group" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="amz-task-title">Task <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="amz-task-title" placeholder="Enter Task" maxlength="1000" autocomplete="off" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="amz-task-page-link">Page Link</label>
                            <input type="text" class="form-control" id="amz-task-page-link" placeholder="" autocomplete="off">
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-semibold" for="amz-task-assignee-search">Assign to <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="amz-task-assignee-search" list="amz-task-assignee-list" placeholder="Search user…" autocomplete="off" required>
                                <datalist id="amz-task-assignee-list"></datalist>
                                <button type="submit" class="btn btn-primary" id="amz-task-assign">Assign</button>
                            </div>
                            <input type="hidden" id="amz-task-assignee-id" value="">
                        </div>
                        <p class="text-danger small mb-0 mt-2 d-none" id="amz-task-error"></p>
                        <p class="text-success small mb-0 mt-2 d-none" id="amz-task-success"></p>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection

@section('script')
    <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>
    <script defer src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var rawSources = @json($rawSources ?? []);
            var amazonAdsDefaultReportDates = @json($defaultReportRangeDates ?? (object) []);
            (function () {
                var d = amazonAdsDefaultReportDates.all_reports;
                var fromEl = document.getElementById('amazonAdsFilterDateFrom');
                var toEl = document.getElementById('amazonAdsFilterDateTo');
                if (d && typeof d === 'string' && fromEl && toEl && !fromEl.value && !toEl.value) {
                    fromEl.value = d;
                    toEl.value = d;
                }
            })();
            var dataUrlTemplate = @json(url('/amazon-ads/raw-data')) + '/';
            var pushSpSbidsUrl = @json(route('amazon.ads.push-sp-sbids'));
            var pushSbSbidsUrl = @json(route('amazon.ads.push-sb-sbids'));
            var pushSpSbgtsUrl = @json(route('amazon.ads.push-sp-sbgts'));
            var pushSbSbgtsUrl = @json(route('amazon.ads.push-sb-sbgts'));
            var syncLiveBidBgtUrl = @json(route('amazon.ads.sync-live-bid-bgt'));
            var amzNarUrl = @json(route('amazon.ads.nar'));
            var bgtRuleGetUrl = @json(route('amazon.ads.bgt-rule'));
            var bgtCountsSaveUrl = @json(route('amazon.ads.bgt-counts.save'));
            var bgtCountsGetUrl = @json(route('amazon.ads.bgt-counts'));
            var countHistoryUrl = @json(route('amazon.ads.count-history'));
            var countHistorySaveUrl = @json(route('amazon.ads.count-history.save'));
            var bgtCountsRefreshUrl = @json(route('amazon.ads.bgt-counts.refresh'));
            var bgtRuleSaveUrl = @json(route('amazon.ads.bgt-rule.save'));
            var bgtViewsRuleGetUrl = @json(route('amazon.ads.bgt-views-rule'));
            var bgtViewsRuleSaveUrl = @json(route('amazon.ads.bgt-views-rule.save'));
            var bgtCvrRuleGetUrl = @json(route('amazon.ads.bgt-cvr-rule'));
            var bgtCvrRuleSaveUrl = @json(route('amazon.ads.bgt-cvr-rule.save'));
            var bgtPrcRuleGetUrl = @json(route('amazon.ads.bgt-prc-rule'));
            var bgtPrcRuleSaveUrl = @json(route('amazon.ads.bgt-prc-rule.save'));
            var bgtReviewsRuleGetUrl = @json(route('amazon.ads.bgt-reviews-rule'));
            var bgtReviewsRuleSaveUrl = @json(route('amazon.ads.bgt-reviews-rule.save'));
            var bgtDilRuleGetUrl = @json(route('amazon.ads.bgt-dil-rule'));
            var bgtDilRuleSaveUrl = @json(route('amazon.ads.bgt-dil-rule.save'));
            var bgtGpftRuleGetUrl = @json(route('amazon.ads.bgt-gpft-rule'));
            var bgtGpftRuleSaveUrl = @json(route('amazon.ads.bgt-gpft-rule.save'));
            var bgtFlagRuleGetUrl = @json(route('amazon.ads.bgt-flag-rule'));
            var bgtFlagRuleSaveUrl = @json(route('amazon.ads.bgt-flag-rule.save'));
            var sbidRuleGetUrl = @json(route('amazon.ads.sbid-rule'));
            var sbidRuleSaveUrl = @json(route('amazon.ads.sbid-rule.save'));
            var pauseRuleGetUrl = @json(route('amazon.ads.pause-rule'));
            var prRuleSaveUrl = @json(route('amazon.ads.pr-rule.save'));
            var bgtCapRuleUrl = @json(route('amazon.ads.bgt-cap-rule'));
            var bgtCapRuleSaveUrl = @json(route('amazon.ads.bgt-cap-rule.save'));
            var campaignSkusUrl = @json(route('amazon.ads.campaign-skus'));
            var campaignAuditRunUrl = @json(route('amazon.ads.campaign-audit.run'));
            var campaignAuditStatusesUrl = @json(route('amazon.ads.campaign-audit.statuses'));
            var campaignAuditReportUrl = @json(route('amazon.ads.campaign-audit.report'));
            var campaignAuditReportsUrl = @json(route('amazon.ads.campaign-audit.reports'));
            var sbAdAddUrl = @json(route('amazon.ads.sb-ads.products.add'));
            var sbAdRemoveUrl = @json(route('amazon.ads.sb-ads.products.remove'));
            var cpcAvgHistoryUrl = @json(route('amazon.ads.cpc-avg-history'));
            var lRangeHistoryUrl = @json(route('amazon.ads.l-range-history'));
            var ySpendHistoryUrl = @json(route('amazon.ads.y-spend-history'));
            var ySalesHistoryUrl = @json(route('amazon.ads.y-sales-history'));
            var yesterdayBadgeHistoryUrl = @json(route('amazon.ads.yesterday-badge-history'));
            var kpiBadgeHistoryUrl = @json(route('amazon.ads.kpi-badge-history'));
            var ltCvrHistoryUrl = @json(route('amazon.ads.lt-cvr-history'));
            var ltAcosHistoryUrl = @json(route('amazon.ads.lt-acos-history'));
            var sbidHistoryUrl = @json(route('amazon.ads.sbid-history'));
            var sbgtHistoryUrl = @json(route('amazon.ads.sbgt-history'));
            var lbidHistoryUrl = @json(route('amazon.ads.lbid-history'));
            var u7PieDistribUrl = @json(url('/amazon-ads/u7-distribution')) + '/';
            var u7PieHistoryUrl = @json(url('/amazon-ads/u7-distribution-history')) + '/';
            window.amazonAdsBgtRule = @json($amazonAdsBgtRule ?? null);
            window.amazonAdsBgtViewsRule = @json($amazonAdsBgtViewsRule ?? null);
            window.amazonAdsBgtCvrRule = @json($amazonAdsBgtCvrRule ?? null);
            window.amazonAdsBgtPrcRule = @json($amazonAdsBgtPrcRule ?? null);
            window.amazonAdsBgtReviewsRule = @json($amazonAdsBgtReviewsRule ?? null);
            window.amazonAdsBgtDilRule = @json($amazonAdsBgtDilRule ?? null);
            window.amazonAdsBgtGpftRule = @json($amazonAdsBgtGpftRule ?? null);
            window.amazonAdsBgtFlagRule = @json($amazonAdsBgtFlagRule ?? null);
            window.amazonAdsBgtCounts = @json($amazonAdsBgtCounts ?? null);
            // SBGT HL: same rule set, stored separately for HL campaigns. The modal swaps between the two sets.
            window.amazonAdsHlRules = @json($amazonAdsHlRules ?? null);
            window.amazonAdsHlBgtCounts = @json($amazonAdsHlBgtCounts ?? null);
            window.amazonAdsSbidRule = @json($amazonAdsSbidRule ?? null);
            window.amazonAdsPauseRule = @json($amazonAdsPauseRule ?? null);

            var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            var table = null;
            var activeRawSourceKey = 'all_reports';
            var amzDrawCounter = 0;
            var amzU7PieChart = null;
            var amzU7PieRefreshTimer = null;

            var HIDDEN_COLUMNS = ['id', 'profile_id', 'campaign_id', 'report_date_range', 'ad_type', 'date', 'startDate', 'endDate', 'bgt_views_color', 'bgt_views_label', 'bgt_cvr_color', 'bgt_cvr_label', 'bgt_cvr_page_cvr', 'bgt_prc_color', 'bgt_prc_label', 'bgt_prc_price', 'bgt_dil_color', 'bgt_dil_label', 'bgt_dil_value', 'bgt_gpft_color', 'bgt_gpft_label', 'bgt_gpft_value', 'bgt_flag_color', 'bgt_flag_label', 'bgt_flag_value'];
            var NON_ORDERABLE_COLUMNS = ['pushAlert', 'sbgtAlert', 'sbidHistory', 'sbgtHistory', 'audit', 'auditBudget', 'auditBid', 'auditKeywords', 'auditStock', 'auditListing'];
            var NUMERIC_SORT_DESC = ['Inv', 'INV', 'ovl30', 'dil', 'price', 'reviews', 'bgt', 'bgtAcos', 'bgtViews', 'bgtCvr', 'bgtPrc', 'bgtReviews', 'bgtDil', 'gpft', 'bgtGpft', 'bgtFlag', 'sbgt', 'cost', 'L7spend', 'L2spend', 'L1spend', 'L1cost', 'L1clicks', 'projectedSpend', 'projectedSales', 'ySpend', 'ySales', 'yAcos', 'Prchase', 'purchases30d', 'Cvr', 'ltCvr', 'ltoCvr', 'pageCvr', 'cvrTrend', 'viewsL30', 'viewsL7', 'CPC3', 'CPCAvg', 'CPC2', 'costPerClick', 'sales30d', 'sales', 'ACOS', 'acosGpft', 'acosFlag', 'ltAcos', 'ltSpend', 'ltSales', 'ltClicks', 'ltSold', 'ltBid', 'ltCps', 'ltTcps', 'ltTcos', 'ltCpc', 'U7%', 'U2%', 'U1%', 'last_sbid', 'sbid', 'clicks', 'impressions'];
            var PIE_SOURCES = ['sp_reports', 'sb_reports', 'sd_reports'];

            // ---- number helpers ----
            function amzFiniteNumber(data) {
                if (data === null || data === undefined || data === '') return NaN;
                var n = typeof data === 'number' ? data : parseFloat(String(data).replace(/,/g, ''));
                return (typeof n === 'number' && isFinite(n)) ? n : NaN;
            }
            function amzRawNumberText(data) {
                var n = amzFiniteNumber(data);
                return isNaN(n) ? '' : String(n);
            }
            function amzDash() { return '<span class="text-muted">-</span>'; }
            function amzEsc(s) {
                return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }

            // ---- BGT Rules (SP + SB) vs SBGT HL (HL campaigns) ----
            // One modal edits either rule set. window.amazonAdsBgt*Rule always holds the set shown in the modal;
            // the set that is not shown is parked in amzBgtRuleSets.
            var amzBgtMode = 'default';
            var amzBgtRuleSets = { default: null, hl: (window.amazonAdsHlRules && typeof window.amazonAdsHlRules === 'object') ? window.amazonAdsHlRules : null };
            var AMZ_BGT_RULE_SLOTS = {
                acos: 'amazonAdsBgtRule', views: 'amazonAdsBgtViewsRule', cvr: 'amazonAdsBgtCvrRule', prc: 'amazonAdsBgtPrcRule',
                reviews: 'amazonAdsBgtReviewsRule', dil: 'amazonAdsBgtDilRule', gpft: 'amazonAdsBgtGpftRule', flag: 'amazonAdsBgtFlagRule'
            };
            // Rule endpoints work on the SBGT HL set when asked with ?scope=hl.
            function amzBgtScoped(url) {
                if (amzBgtMode !== 'hl' || !url) return url;
                return url + (String(url).indexOf('?') >= 0 ? '&' : '?') + 'scope=hl';
            }
            // ACOS rule of one set, whichever set the modal is showing.
            function amzBgtAcosRuleFor(isHl) {
                var wantMode = isHl ? 'hl' : 'default';
                if (wantMode === amzBgtMode) return window.amazonAdsBgtRule || {};
                var set = amzBgtRuleSets[wantMode];
                return (set && set.acos) || {};
            }

            // ---- rule helpers (ACOS bands / SBGT tiers) ----
            function amzBgtRuleBands(isHl) {
                var r = amzBgtAcosRuleFor(!!isHl);
                return (r && Array.isArray(r.bands)) ? r.bands : [];
            }
            function amzBandForAcos(acos, isHl) {
                var a = typeof acos === 'number' ? acos : parseFloat(String(acos));
                if (isNaN(a)) return null;
                var bands = amzBgtRuleBands(isHl);
                var highest = null;
                var lowest = null;
                for (var i = 0; i < bands.length; i++) {
                    var from = parseFloat(bands[i].acos_from);
                    var to = parseFloat(bands[i].acos_to);
                    if (isNaN(from)) from = 0;
                    if (isNaN(to)) to = 9999;
                    if (a >= from && a <= to) return bands[i];
                    if (!highest || from > parseFloat(highest.acos_from)) highest = bands[i];
                    if (!lowest || from < parseFloat(lowest.acos_from)) lowest = bands[i];
                }
                if (highest && a >= parseFloat(highest.acos_from || 0)) return highest;
                return lowest;
            }
            function amzBgtAcosFromAcos(acos, isHl) {
                var band = amzBandForAcos(acos, isHl);
                if (!band) return null;
                var t = amzBgtPartNum(band.sbgt);
                return isNaN(t) ? null : t;
            }
            function amzSumSbgtFromRow(row) {
                var parts = [row && row.bgtViews, row && row.bgtCvr, row && row.bgtAcos, row && row.bgtPrc, row && row.bgtReviews, row && row.bgtDil, row && row.bgtGpft, row && row.bgtFlag];
                var sum = 0, has = false;
                for (var i = 0; i < parts.length; i++) {
                    if (parts[i] === null || parts[i] === undefined || parts[i] === '') continue;
                    var n = parseFloat(parts[i]);
                    if (isNaN(n)) continue;
                    has = true;
                    sum += n;
                }
                if (!has) return null;
                // Parts may carry decimals (e.g. 1.5); the SBGT total is floored (4.5 → 4) before push.
                // A negative total (e.g. -8 + 5 = -3) is KEPT so the column is a true sum; it is never pushed as a budget (pauses like 0).
                sum = Math.round(sum * 1e6) / 1e6;
                if (sum < 0) return Math.ceil(sum) || 0;
                sum = Math.floor(sum);
                return sum < 1 ? 0 : sum;
            }
            function amzApplyAcosDrivenBgt(rows) {
                (rows || []).forEach(function (row) {
                    if (!row) return;
                    var tier = amzBgtAcosFromAcos(row.ACOS, !!row.is_hl);
                    if (tier !== null) row.bgtAcos = tier;
                    var sum = amzSumSbgtFromRow(row);
                    if (sum !== null) row.sbgt = sum;
                    if (amzShownBudgetMatches(row)) {
                        row.bgt_sync_color = 'green';
                        row.bgt_sync_status = 'synced';
                        row.bgt_sync_reason = 'already_matched';
                        row.bgt_sync_tip = 'Updated — Lbgt matches SBGT';
                    } else if (amzShownBudgetDiffers(row) && row.bgt_sync_color !== 'red') {
                        row.bgt_sync_color = 'yellow';
                        row.bgt_sync_status = 'pending';
                        row.bgt_sync_reason = 'sbgt_differs';
                        row.bgt_sync_tip = 'Pending — saved SBGT $' + Number(row.sbgt).toFixed(2)
                            + ' does not match live BGT $' + Number(row.bgt).toFixed(2);
                    }
                    row.sbgtAlert = amzSbgtAlertText(row);
                    row.pushAlert = amzPushAlertText(row);
                });
                return rows;
            }
            function amzAcosTierColor(acos, isHl) {
                var band = amzBandForAcos(acos, isHl);
                return (band && band.color) ? band.color : '#6b7280';
            }
            function amzAcosBandRangeLabel(band) {
                var from = parseFloat(band && band.acos_from);
                var to = parseFloat(band && band.acos_to);
                if (!isFinite(from)) from = 0;
                if (!isFinite(to)) to = 9999;
                if (to >= 9999) return Math.round(from) + '%+';
                return Math.round(from) + '–' + Math.round(to) + '%';
            }
            function amzFillAcosFilterOptions() {
                var sel = document.getElementById('amazonAdsFilterAcos');
                if (!sel) return;
                var prev = sel.value || '';
                var bands = amzBgtRuleBands();
                sel.innerHTML = '';
                var all = document.createElement('option');
                all.value = '';
                all.textContent = 'All';
                sel.appendChild(all);
                bands.forEach(function (band, i) {
                    var opt = document.createElement('option');
                    opt.value = 'band:' + i;
                    var name = String(band.label || ('Band ' + (i + 1))).trim() || ('Band ' + (i + 1));
                    opt.textContent = '● ' + name + '  ' + amzAcosBandRangeLabel(band);
                    opt.style.color = band.color || '#334155';
                    opt.setAttribute('data-color', band.color || '');
                    sel.appendChild(opt);
                });
                var keep = false;
                for (var i = 0; i < sel.options.length; i++) {
                    if (sel.options[i].value === prev) { keep = true; break; }
                }
                sel.value = keep ? prev : '';
                amzTintAcosFilterSelect();
            }
            function amzTintAcosFilterSelect() {
                var sel = document.getElementById('amazonAdsFilterAcos');
                if (!sel) return;
                var opt = sel.options[sel.selectedIndex];
                var color = opt && opt.getAttribute('data-color');
                if (color) {
                    sel.classList.add('is-acos-color');
                    sel.style.color = color;
                    sel.style.borderColor = color;
                } else {
                    sel.classList.remove('is-acos-color');
                    sel.style.color = '';
                    sel.style.borderColor = '';
                }
            }
            var AMZ_ADS_CVR_BANDS = [
                { label: 'Red', color: '#a00211', range: '≤ 4%' },
                { label: 'Yellow', color: '#ffc107', range: '4–7%' },
                { label: 'Green', color: '#28a745', range: '7–13%' },
                { label: 'Pink', color: '#e83e8c', range: '13%+' }
            ];
            function amzFillAdsCvrFilterOptions() {
                var sel = document.getElementById('amazonAdsFilterAdsCvr');
                if (!sel) return;
                var prev = sel.value || '';
                sel.innerHTML = '';
                var all = document.createElement('option');
                all.value = '';
                all.textContent = 'All';
                sel.appendChild(all);
                AMZ_ADS_CVR_BANDS.forEach(function (band, i) {
                    var opt = document.createElement('option');
                    opt.value = 'band:' + i;
                    opt.textContent = '● ' + band.label + '  ' + band.range;
                    opt.style.color = band.color;
                    opt.setAttribute('data-color', band.color);
                    sel.appendChild(opt);
                });
                var keep = false;
                for (var i = 0; i < sel.options.length; i++) {
                    if (sel.options[i].value === prev) { keep = true; break; }
                }
                sel.value = keep ? prev : '';
                amzTintAdsCvrFilterSelect();
            }
            function amzTintAdsCvrFilterSelect() {
                var sel = document.getElementById('amazonAdsFilterAdsCvr');
                if (!sel) return;
                var opt = sel.options[sel.selectedIndex];
                var color = opt && opt.getAttribute('data-color');
                if (color) {
                    sel.classList.add('is-ads-cvr-color');
                    sel.style.color = color;
                    sel.style.borderColor = color;
                } else {
                    sel.classList.remove('is-ads-cvr-color');
                    sel.style.color = '';
                    sel.style.borderColor = '';
                }
            }
            function amzSbgtTierColor(sbgt) {
                var s = parseInt(sbgt, 10);
                if (isNaN(s)) return '#6b7280';
                var bands = amzBgtRuleBands();
                for (var i = 0; i < bands.length; i++) {
                    if (parseInt(bands[i].sbgt, 10) === s && bands[i].color) return bands[i].color;
                }
                return '#6b7280';
            }
            function amzAllowedSbgtTiers() {
                var bands = amzBgtRuleBands();
                var out = [];
                for (var i = 0; i < bands.length; i++) {
                    var t = parseInt(bands[i].sbgt, 10);
                    if (!isNaN(t) && t > 0 && out.indexOf(t) === -1) out.push(t);
                }
                out.sort(function (x, y) { return x - y; });
                return out;
            }

            // ---- Tabulator formatters ----
            function fmtDashNumberRaw(cell) {
                var v = cell.getValue();
                var n = amzFiniteNumber(v);
                if (isNaN(n)) return amzDash();
                return '<span class="fw-semibold">' + amzEsc(amzRawNumberText(v)) + '</span>';
            }
            function fmtDashRounded(cell) {
                var n = amzFiniteNumber(cell.getValue());
                if (isNaN(n)) return amzDash();
                return '<span class="fw-semibold">' + Math.round(n).toLocaleString() + '</span>';
            }
            function fmtSpl30(cell) {
                var td = cell.getElement();
                var n = amzFiniteNumber(cell.getValue());
                var high = !isNaN(n) && n > 29.99;
                if (td) td.classList.toggle('amz-spl30-high', high);
                if (isNaN(n)) return amzDash();
                return '<span class="fw-semibold">' + Math.round(n).toLocaleString() + '</span>';
            }
            function fmtDashInt(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = parseInt(v, 10);
                if (isNaN(n)) return amzDash();
                return '<span class="fw-semibold">' + n.toLocaleString() + '</span>';
            }
            function fmtPushAlert(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || String(v).trim() === '') return '';
                // KW / PT campaigns (everything except HL) with no inventory: no red alert, nothing to push for.
                var alertRow = cell.getRow ? cell.getRow().getData() : null;
                if (alertRow && !alertRow.is_hl) {
                    var alertInvSrc = alertRow.sku_inv_known ? alertRow.sku_inv_min : alertRow.Inv;
                    var alertInv = (alertInvSrc !== null && alertInvSrc !== undefined && alertInvSrc !== '') ? parseFloat(alertInvSrc) : NaN;
                    if (isFinite(alertInv) && alertInv === 0) return '';
                }
                var tip = String(v);
                return '<span class="amz-push-alert" title="' + amzEsc(tip) + '" aria-label="' + amzEsc(tip) + '">!</span>';
            }
            function amzPushAlertText(row) {
                if (!row || !row.bid_sync_tip) return '';
                if (row.bid_sync_color === 'red') {
                    return 'SBID: ' + row.bid_sync_tip;
                }
                return '';
            }
            function amzSbgtAlertText(row) {
                if (!row || !row.bgt_sync_tip) return '';
                if (row.bgt_sync_color === 'red' || row.bgt_sync_reason === 'paused_zero_sbgt') {
                    return 'SBGT: ' + row.bgt_sync_tip;
                }
                return '';
            }
            function fmtTargets(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = parseInt(v, 10);
                if (isNaN(n)) return amzDash();
                if (n === 0) return '<span class="fw-semibold" style="color:#dc3545">M</span>';
                var color = n < 50 ? '#dc3545' : (n > 100 ? '#6f42c1' : '#198754');
                return '<span class="fw-semibold" style="color:' + color + '">' + n.toLocaleString() + '</span>';
            }
            function fmtCpcAvg(cell) {
                var v = cell.getValue();
                var text = '—';
                if (v !== null && v !== undefined && v !== '') {
                    var n = typeof v === 'number' ? v : parseFloat(v);
                    if (!isNaN(n)) text = n.toFixed(2);
                }
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id) : '';
                var name = row && row.campaignName != null ? String(row.campaignName) : '';
                var ad = row && row.ad_type != null ? String(row.ad_type) : '';
                return '<span class="amz-cpc-avg-cell">'
                    + '<button type="button" class="amz-cpc-avg-history-dot" title="Daily CPC history" aria-label="Daily CPC history"'
                    + ' data-history="cpc" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '"></button>'
                    + '<span>' + text + '</span></span>';
            }
            function fmtLtCvr(cell) {
                var v = cell.getValue();
                var text = '—';
                var color = '';
                if (v !== null && v !== undefined && v !== '') {
                    var n = typeof v === 'number' ? v : parseFloat(v);
                    if (!isNaN(n)) {
                        text = n.toFixed(1) + '%';
                    }
                }
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id) : '';
                var name = row && row.campaignName != null ? String(row.campaignName) : '';
                var ad = row && row.ad_type != null ? String(row.ad_type) : '';
                var valueHtml = color
                    ? '<span class="fw-semibold" style="color:' + color + ';">' + amzEsc(text) + '</span>'
                    : '<span>' + text + '</span>';
                return '<span class="amz-cpc-avg-cell">'
                    + '<button type="button" class="amz-cpc-avg-history-dot" title="Daily CVR history" aria-label="Daily CVR history"'
                    + ' data-history="cvr" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '"></button>'
                    + valueHtml + '</span>';
            }
            // LT O CVR: overall (ads + organic) listing CVR over the last 60 days of datasheet data.
            function fmtLtoCvr(cell) {
                var n = amzFiniteNumber(cell.getValue());
                if (isNaN(n)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var units = parseFloat(row.lto_cvr_units) || 0;
                var sess = parseFloat(row.lto_cvr_sess) || 0;
                var parent = String(row.page_parent || '').trim();
                var tip = 'LT O CVR = ' + units + ' orders ÷ ' + sess + ' sessions (L30 + L60, ads + organic)';
                if (parent) tip += ' · ' + parent;
                return '<span title="' + amzEsc(tip) + '">' + n.toFixed(1) + '%</span>';
            }
            function fmtMoneyHistoryDot(cell, kind, label) {
                var row = cell.getRow ? cell.getRow().getData() : {};
                return '<span class="amz-cpc-avg-cell">' + amzMoneyHistoryDotButton(row, kind, label) + '</span>';
            }
            // History dot button only (no wrapper), so it can sit inside another cell such as Lbid.
            function amzMoneyHistoryDotButton(row, kind, label) {
                row = row || {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id) : '';
                var name = row && row.campaignName != null ? String(row.campaignName) : '';
                var ad = row && row.ad_type != null ? String(row.ad_type) : '';
                var trend = kind === 'lbid' ? (row.lbid_trend || 'na') : (kind === 'sbid' ? (row.sbid_trend || 'na') : (row.sbgt_trend || 'na'));
                var current = parseFloat(kind === 'lbid' ? row.last_sbid : (kind === 'sbid' ? row.sbid : row.sbgt));
                if (kind === 'sbgt' && isFinite(current) && current <= 0) trend = 'down';
                // Lbid starts green: first day (no previous day yet) shows green, not gray.
                if (kind === 'lbid' && trend === 'na' && isFinite(current)) trend = 'up';
                // API already saved today and the bid is unchanged: green, not gray.
                var cls = (trend === 'up' || trend === 'same') ? 'is-up' : (trend === 'down' ? 'is-down' : 'is-flat');
                var prev = kind === 'lbid' ? row.lbid_prev : (kind === 'sbid' ? row.sbid_prev : row.sbgt_prev);
                var prevTxt = (prev === null || prev === undefined || prev === '') ? '—' : Number(prev).toFixed(2);
                var nowTxt = isFinite(current) ? current.toFixed(2) : '—';
                var tip = 'Daily ' + label + ' history';
                if (trend === 'up' && (prev === null || prev === undefined || prev === '')) tip += ' · First day saved';
                else if (trend === 'na') tip += ' · No previous day saved yet';
                else if (trend === 'up') tip += ' · Up vs previous day $' + prevTxt + ' → $' + nowTxt;
                else if (trend === 'down') tip += ' · Down vs previous day $' + prevTxt + ' → $' + nowTxt;
                else tip += ' · Same as previous day $' + prevTxt;
                return '<button type="button" class="amz-cpc-avg-history-dot ' + cls + '" title="' + amzEsc(tip) + '" aria-label="' + amzEsc(tip) + '"'
                    + ' data-history="' + amzEsc(kind) + '" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '">'
                    + '</button>';
            }
            function fmtLtAcos(cell) {
                var v = cell.getValue();
                var text = '—';
                var color = '';
                if (v !== null && v !== undefined && v !== '') {
                    var n = typeof v === 'number' ? v : parseFloat(v);
                    if (!isNaN(n)) {
                        text = Math.round(n) + '%';
                        color = amzAcosTierColor(n);
                    }
                }
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id) : '';
                var name = row && row.campaignName != null ? String(row.campaignName) : '';
                var ad = row && row.ad_type != null ? String(row.ad_type) : '';
                var valueHtml = color
                    ? '<span class="fw-semibold" style="color:' + color + ';">' + amzEsc(text) + '</span>'
                    : '<span>' + text + '</span>';
                return '<span class="amz-cpc-avg-cell">'
                    + '<button type="button" class="amz-cpc-avg-history-dot" title="Daily ACOS history" aria-label="Daily ACOS history"'
                    + ' data-history="acos" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '"></button>'
                    + valueHtml + '</span>';
            }
            function fmt2dec(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = typeof v === 'number' ? v : parseFloat(v);
                if (isNaN(n)) return amzDash();
                return n.toFixed(2);
            }
            function fmtSbid(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = typeof v === 'number' ? v : parseFloat(String(v).replace(/,/g, ''));
                if (isNaN(n)) return amzDash();
                return '<span class="fw-semibold">' + n.toFixed(2) + '</span>';
            }
            function fmtL1RangeCell(cell, metric) {
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id) : '';
                var name = row && row.campaignName != null ? String(row.campaignName) : '';
                var ad = row && row.ad_type != null ? String(row.ad_type) : '';
                var isSales = metric === 'sales';
                var kind = isSales ? 'ysales' : 'yspend';
                var trend = isSales ? (row.ySales_trend || 'na') : (row.ySpend_trend || 'na');
                var prev = isSales ? row.ySales_prev : row.ySpend_prev;
                var current = parseFloat(cell.getValue());
                var cls = (trend === 'up' || trend === 'same') ? 'is-up' : (trend === 'down' ? 'is-down' : 'is-flat');
                var prevTxt = (prev === null || prev === undefined || prev === '') ? '—' : Number(prev).toFixed(2);
                var nowTxt = isFinite(current) ? current.toFixed(2) : '—';
                var histTip = isSales ? 'Yesterday ads sales history' : 'Yesterday ads spend history';
                if (trend === 'up') histTip += ' · Up vs prior day $' + prevTxt + ' → $' + nowTxt;
                else if (trend === 'down') histTip += ' · Down vs prior day $' + prevTxt + ' → $' + nowTxt;
                else if (trend === 'flat') histTip += ' · Same as prior day $' + prevTxt;
                else histTip += ' · Click for daily history';
                var l7Tip = isSales ? 'L1–L7 ads sales' : 'L1–L7 ads spend';
                var histBtn = '<button type="button" class="amz-cpc-avg-history-dot ' + cls + '" title="' + amzEsc(histTip) + '" aria-label="' + amzEsc(histTip) + '"'
                    + ' data-history="' + kind + '" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '">'
                    + '</button>';
                var l7Btn = '<button type="button" class="amz-lrange-btn" title="' + amzEsc(l7Tip) + '" aria-label="' + amzEsc(l7Tip) + '"'
                    + ' data-lrange="' + amzEsc(metric) + '" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '">'
                    + '<i class="fas fa-chart-bar"></i></button>';
                return '<span class="amz-l1-cell">' + histBtn + l7Btn + fmtSbid(cell) + '</span>';
            }
            function fmtProjectedCell(cell, metric) {
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id) : '';
                var name = row && row.campaignName != null ? String(row.campaignName) : '';
                var ad = row && row.ad_type != null ? String(row.ad_type) : '';
                var isSales = metric === 'sales';
                var kind = isSales ? 'ysales' : 'yspend';
                var trend = isSales ? (row.projectedSales_trend || 'na') : (row.projectedSpend_trend || 'na');
                var prev = isSales ? row.projectedSales_prev : row.projectedSpend_prev;
                var current = parseFloat(cell.getValue());
                var cls = (trend === 'up' || trend === 'same') ? 'is-up' : (trend === 'down' ? 'is-down' : 'is-flat');
                var prevTxt = (prev === null || prev === undefined || prev === '') ? '—' : Number(prev).toFixed(2);
                var nowTxt = isFinite(current) ? current.toFixed(2) : '—';
                var histTip = isSales ? '30-day projected ads sales history' : '30-day projected ads spend history';
                if (trend === 'up') histTip += ' · Up vs yesterday×30 $' + prevTxt + ' → $' + nowTxt;
                else if (trend === 'down') histTip += ' · Down vs yesterday×30 $' + prevTxt + ' → $' + nowTxt;
                else if (trend === 'flat') histTip += ' · Same as yesterday×30 $' + prevTxt;
                else histTip += ' · Click for daily history';
                var l7Tip = isSales ? 'L1–L7 ads sales + projected 30' : 'L1–L7 ads spend + projected 30';
                var histBtn = '<button type="button" class="amz-cpc-avg-history-dot ' + cls + '" title="' + amzEsc(histTip) + '" aria-label="' + amzEsc(histTip) + '"'
                    + ' data-history="' + kind + '" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '">'
                    + '</button>';
                var l7Btn = '<button type="button" class="amz-lrange-btn" title="' + amzEsc(l7Tip) + '" aria-label="' + amzEsc(l7Tip) + '"'
                    + ' data-lrange="' + amzEsc(metric) + '" data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + amzEsc(name) + '" data-ad-type="' + amzEsc(ad) + '">'
                    + '<i class="fas fa-chart-bar"></i></button>';
                return '<span class="amz-l1-cell">' + histBtn + l7Btn + fmtSbid(cell) + '</span>';
            }
            function fmtCvr(cell) {
                var n = amzFiniteNumber(cell.getValue());
                if (isNaN(n)) return amzDash();
                return '<span>' + n.toFixed(1) + '%</span>';
            }
            function amzPageCvrColor(cvr) {
                if (cvr <= 4) return '#a00211';
                if (cvr > 4 && cvr <= 7) return '#ffc107';
                if (cvr > 7 && cvr <= 13) return '#28a745';
                return '#e83e8c';
            }
            function fmtAmzParentViews(cell, redBelow) {
                var n = amzFiniteNumber(cell.getValue());
                if (isNaN(n)) return amzDash();
                var num = Math.round(n);
                var formatted = num.toLocaleString('en-US');
                var row = cell.getRow ? cell.getRow().getData() : {};
                var parent = String((row && row.page_parent) || '').trim();
                var tip = parent ? ('Amz page parent · ' + parent) : 'Amz page parent views';
                if (redBelow != null && num < redBelow) {
                    return '<span class="fw-semibold" style="color:#a00211;" title="' + String(tip).replace(/"/g, '&quot;') + '">' + formatted + '</span>';
                }
                return '<span title="' + String(tip).replace(/"/g, '&quot;') + '">' + formatted + '</span>';
            }
            function fmtPageCvr(cell) {
                var row = cell.getRow().getData();
                var n = amzFiniteNumber(cell.getValue());
                if (isNaN(n)) return amzDash();
                var sess30 = parseFloat(row.page_cvr_sess30) || 0;
                var aL30 = parseFloat(row.page_cvr_a_l30) || 0;
                var cvr = sess30 === 0 ? 0 : (aL30 / sess30) * 100;
                if (!isFinite(cvr)) cvr = n;
                var color = amzPageCvrColor(cvr);
                var pctLabel = sess30 === 0 ? '0.0%' : (Math.round(cvr) + '%');
                var parent = String(row.page_parent || '').trim();
                var tip = 'Amz page parent CVR L30 = A L30 ÷ Sess30';
                if (parent) tip += ' · ' + parent;
                return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="white-space:nowrap;">'
                    + '<span style="color:' + color + ';font-weight:600;">' + pctLabel + '</span>'
                    + '</span>';
            }
            /** CVR Δ column: CVR vs LT O CVR. Within ±20% shows "--", above +20% the up arrow, below -20% the down arrow. */
            function fmtCvrTrend(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = parseInt(v, 10);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cvr = parseFloat(row.pageCvr);
                var lto = parseFloat(row.ltoCvr);
                var tip = 'CVR ' + (isFinite(cvr) ? cvr.toFixed(1) + '%' : '—') + ' vs LT O CVR ' + (isFinite(lto) ? lto.toFixed(1) + '%' : '—');
                if (t > 0) {
                    return '<span title="' + amzEsc(tip + ' · more than 20% above') + '"><i class="fas fa-arrow-up" style="color:#28a745;font-size:12px;"></i></span>';
                }
                if (t < 0) {
                    return '<span title="' + amzEsc(tip + ' · more than 20% below') + '"><i class="fas fa-arrow-down" style="color:#a00211;font-size:12px;"></i></span>';
                }
                return '<span title="' + amzEsc(tip + ' · within ±20%') + '">--</span>';
            }
            /** Green flag when ACOS% is below the row's GPFT% (server rule: needs L30 spend, so idle campaigns are not flagged). */
            function amzAcosBelowGpft(row) {
                return !!(row && (row.acosFlag === 1 || row.acosFlag === '1' || row.acosFlag === true));
            }
            /** Flag column cell: the green flag that used to sit inside the ACOS% cell. */
            function fmtAcosFlag(cell) {
                var row = cell.getRow ? cell.getRow().getData() : null;
                if (!amzAcosBelowGpft(row)) return '';
                var a = parseFloat(row.ACOS);
                var g = parseFloat(row.acosGpft);
                var tip = (isFinite(a) && isFinite(g))
                    ? 'ACOS ' + Math.round(a) + '% is below GPFT ' + Math.round(g) + '%'
                    : 'ACOS% is below GPFT%';
                return '<span title="' + tip + '"><i class="fas fa-flag" style="color:#16a34a;font-size:12px;"></i></span>';
            }
            function fmtAcos(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = typeof v === 'number' ? v : parseFloat(v);
                if (isNaN(n)) return amzDash();
                var r = Math.round(n);
                var acosRow = cell.getRow ? cell.getRow().getData() : null;
                return '<span class="fw-semibold" style="color:' + amzAcosTierColor(r, !!(acosRow && acosRow.is_hl)) + ';">' + r + '%</span>';
            }
            function amzDilTextColor(row) {
                var inv = parseFloat(row && row.Inv);
                if (!isFinite(inv) || inv === 0) return '#6c757d';
                var ovl30 = parseFloat(row && row.ovl30) || 0;
                var dil = (ovl30 / inv) * 100;
                if (dil < 25) return '#dc3545';
                if (dil < 50) return '#28a745';
                return '#e83e8c';
            }
            // Rule parts (Views / CVR / PRC / Reviews / Dil) may carry decimals (e.g. 1.5).
            // Only the SBGT total is floored (4.5 → 4) when it is saved / pushed.
            function amzBgtPartNum(v) {
                var n = parseFloat(v);
                return isFinite(n) ? Math.round(n * 100) / 100 : NaN;
            }
            function fmtSbgt(cell) {
                var v = cell.getValue();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var field = cell.getField ? cell.getField() : '';
                if (field === 'bgtAcos') {
                    var fromAcos = amzBgtAcosFromAcos(row && row.ACOS, !!(row && row.is_hl));
                    if (fromAcos !== null) v = fromAcos;
                }
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                if (t === 0) {
                    return '<span class="fw-semibold" style="color:#dc2626;" title="This part adds $0">0</span>';
                }
                var color = (field === 'bgtAcos') ? amzAcosTierColor(row && row.ACOS, !!(row && row.is_hl)) : amzSbgtTierColor(t);
                return '<span class="fw-semibold" style="color:' + color + ';">' + t + '</span>';
            }
            function fmtSbgtSum(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = parseInt(v, 10);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var views = amzBgtPartNum(row && row.bgtViews);
                var cvr = amzBgtPartNum(row && row.bgtCvr);
                var acos = amzBgtPartNum(row && row.bgtAcos);
                var prc = amzBgtPartNum(row && row.bgtPrc);
                var rev = amzBgtPartNum(row && row.bgtReviews);
                var dilBgt = amzBgtPartNum(row && row.bgtDil);
                var gpftBgt = amzBgtPartNum(row && row.bgtGpft);
                var flagBgt = amzBgtPartNum(row && row.bgtFlag);
                var bgt = parseFloat(row && row.bgt);
                var inSync = isFinite(bgt) && Math.round(bgt) === Math.max(0, t);
                var color = t <= 0 ? '#dc2626' : (inSync ? '#64748b' : '#0f766e');
                var tip = 'SBGT ' + t + (t < 0 ? ' (negative: campaign will be paused)' : (t === 0 ? ' ($0: campaign will be paused)' : ''))
                    + ' · click for the full breakdown';
                return '<span class="fw-semibold amz-sbgt-click" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function amzSbgtFmtAmt(n) {
                if (!isFinite(n)) return '—';
                return (n > 0 ? '+' : '') + (Math.round(n * 100) / 100);
            }
            // Opens the SBGT breakdown modal for one campaign row: every rule part, what it is based on, the total and what happens to the budget.
            function amzShowSbgtBreakdown(row) {
                var modalEl = document.getElementById('amzSbgtBreakdownModal');
                if (!modalEl || !row || typeof bootstrap === 'undefined') return;
                var num = function (v) { var n = amzBgtPartNum(v); return isNaN(n) ? NaN : n; };
                var txt = function (v) { return String(v == null ? '' : v).trim(); };
                var views = parseFloat(row.viewsL7 != null ? row.viewsL7 : row.page_cvr_sess7);
                var cvrIn = parseFloat(row.bgt_cvr_page_cvr != null ? row.bgt_cvr_page_cvr : row.pageCvr);
                var price = parseFloat(row.bgt_prc_price != null ? row.bgt_prc_price : row.price);
                var rating = parseFloat(row.bgt_reviews_rating != null ? row.bgt_reviews_rating : row.reviews);
                var dil = parseFloat(row.bgt_dil_value != null ? row.bgt_dil_value : row.dil);
                if (!isFinite(dil)) {
                    var inv = parseFloat(row.Inv);
                    if (isFinite(inv) && inv > 0) dil = ((parseFloat(row.ovl30) || 0) / inv) * 100;
                }
                var gpft = parseFloat(row.bgt_gpft_value != null ? row.bgt_gpft_value : row.gpft);
                var gap = parseFloat(row.bgt_flag_value);
                var acosIn = parseFloat(row.ACOS);
                var acosVal = row.bgtAcos;
                var fromAcos = amzBgtAcosFromAcos(row.ACOS, !!row.is_hl);
                if (fromAcos !== null) acosVal = fromAcos;
                var parts = [
                    { name: 'Bgt Views', val: num(row.bgtViews), based: isFinite(views) ? 'Amz page views L7 = ' + Math.round(views).toLocaleString('en-US') : 'Amz page views L7 (no value)', band: txt(row.bgt_views_label), parent: txt(row.page_parent) },
                    { name: 'Bgt Cvr', val: num(row.bgtCvr), based: isFinite(cvrIn) ? 'Amz page CVR L30 = ' + cvrIn + '%' : 'Amz page CVR L30 (no value)', band: txt(row.bgt_cvr_label), parent: txt(row.page_parent) },
                    { name: 'BGT ACOS', val: num(acosVal), based: isFinite(acosIn) ? 'Campaign ACOS L30 = ' + (Math.round(acosIn * 10) / 10) + '%' + (row.is_hl ? ' (HL rules)' : '') : 'Campaign ACOS (no value)', band: '' },
                    { name: 'BGT PRC', val: num(row.bgtPrc), based: isFinite(price) ? 'Campaign price = $' + price : 'Campaign price (no value)', band: txt(row.bgt_prc_label) },
                    { name: 'Bgt Reviews', val: num(row.bgtReviews), based: isFinite(rating) ? 'Star rating = ' + rating + '★' : 'Star rating (no value)', band: txt(row.bgt_reviews_label) },
                    { name: 'Bgt Dil', val: num(row.bgtDil), based: isFinite(dil) ? 'Dil% (L30 sold ÷ inventory) = ' + Math.round(dil) + '%' : 'Dil% (no value)', band: txt(row.bgt_dil_label) },
                    { name: 'Bgt GPFT', val: num(row.bgtGpft), based: isFinite(gpft) ? 'Campaign avg GPFT% = ' + Math.round(gpft) + '%' : 'Campaign avg GPFT% (no value)', band: txt(row.bgt_gpft_label) },
                    { name: 'Bgt FLAG', val: num(row.bgtFlag), based: isFinite(gap) ? 'Flagged: GPFT% − ACOS% = ' + (Math.round(gap * 10) / 10) + ' pts' : 'Not flagged (ACOS% is not below GPFT%), so no amount', band: txt(row.bgt_flag_label) }
                ];
                var sum = 0;
                parts.forEach(function (p) { if (isFinite(p.val)) sum += p.val; });
                sum = Math.round(sum * 1e6) / 1e6;
                var total = parseInt(row.sbgt, 10);
                if (isNaN(total)) total = amzSumSbgtFromRow(row);
                if (total === null || total === undefined || isNaN(total)) total = Math.floor(sum);
                var bgt = parseFloat(row.bgt);
                var fractional = Math.abs(sum - Math.round(sum)) > 0.0001;

                var rowsHtml = parts.map(function (p) {
                    var cls = !isFinite(p.val) ? 'sb-amt--none' : (p.val > 0 ? 'sb-amt--pos' : (p.val < 0 ? 'sb-amt--neg' : 'sb-amt--zero'));
                    var amt = isFinite(p.val) ? (p.val > 0 ? '+$' + p.val : (p.val < 0 ? '−$' + Math.abs(p.val) : '$0')) : 'no amount';
                    var note = p.val < 0 ? '<div class="small text-danger">Reduces the budget</div>' : '';
                    return '<tr>'
                        + '<td class="fw-semibold">' + amzEsc(p.name) + '</td>'
                        + '<td>' + amzEsc(p.based) + (p.parent ? '<div class="small text-muted">' + amzEsc(p.parent) + '</div>' : '') + '</td>'
                        + '<td>' + (p.band ? amzEsc(p.band) : '<span class="text-muted">—</span>') + note + '</td>'
                        + '<td class="sb-amt ' + cls + '">' + amt + '</td>'
                        + '</tr>';
                }).join('');

                var formula = parts.map(function (p) {
                    var v = isFinite(p.val) ? p.val : 0;
                    return v < 0 ? '(' + v + ')' : String(v);
                }).join(' + ') + ' = ' + (Math.round(sum * 100) / 100)
                    + (fractional ? '  →  floored to ' + total : '');

                var bannerCls, bannerMsg;
                if (total < 0) {
                    bannerCls = 'sb-banner--bad';
                    bannerMsg = 'The total is negative ($' + total + '). A negative budget cannot be pushed to Amazon, so this campaign will be PAUSED.';
                } else if (total === 0) {
                    bannerCls = 'sb-banner--bad';
                    bannerMsg = 'The total is $0. A $0 budget cannot be pushed to Amazon, so this campaign will be PAUSED.';
                } else if (isFinite(bgt) && Math.round(bgt) === total) {
                    bannerCls = 'sb-banner--ok';
                    bannerMsg = 'SBGT $' + total + ' already matches the current daily budget (BGT $' + Math.round(bgt) + '). Nothing to push.';
                } else if (isFinite(bgt)) {
                    bannerCls = 'sb-banner--push';
                    bannerMsg = 'Current daily budget is $' + Math.round(bgt) + ' but SBGT is $' + total + '. The budget will be auto-pushed to $' + total + '.';
                } else {
                    bannerCls = 'sb-banner--push';
                    bannerMsg = 'SBGT is $' + total + '. No current daily budget is shown for this campaign.';
                }

                var totalColor = total <= 0 ? '#dc2626' : '#0f766e';
                var body = ''
                    + '<div class="row g-3 align-items-center mb-3">'
                    + '<div class="col-md-4"><div class="text-muted small text-uppercase">SBGT (suggested daily budget)</div><div class="sb-total" style="color:' + totalColor + ';">' + (total < 0 ? '−$' + Math.abs(total) : '$' + total) + '</div></div>'
                    + '<div class="col-md-4"><div class="text-muted small text-uppercase">Current daily budget (BGT)</div><div class="sb-total" style="color:#334155;">' + (isFinite(bgt) ? '$' + Math.round(bgt) : '—') + '</div></div>'
                    + '<div class="col-md-4"><div class="text-muted small text-uppercase">Status</div><div class="fw-bold fs-5" style="color:' + totalColor + ';">' + (total < 0 ? 'Will be paused (negative)' : (total === 0 ? 'Will be paused ($0)' : 'Valid budget')) + '</div></div>'
                    + '</div>'
                    + '<div class="sb-banner ' + bannerCls + ' mb-3">' + amzEsc(bannerMsg) + '</div>'
                    + '<h6 class="fw-bold mb-2">How this total is made</h6>'
                    + '<div class="table-responsive"><table class="table table-sm table-hover sb-table mb-3"><thead><tr><th>Part</th><th>Based on</th><th>Rule band</th><th class="text-end">Adds</th></tr></thead><tbody>'
                    + rowsHtml
                    + '<tr class="table-light"><td colspan="3" class="fw-bold text-end">Sum of all parts</td><td class="sb-amt">' + (sum < 0 ? '−$' + Math.abs(Math.round(sum * 100) / 100) : '$' + (Math.round(sum * 100) / 100)) + '</td></tr>'
                    + '</tbody></table></div>'
                    + '<div class="sb-formula mb-3">' + amzEsc(formula) + '</div>'
                    + '<div class="small text-muted">'
                    + '<b>How SBGT works:</b> SBGT = Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + Bgt Reviews + Bgt Dil + Bgt GPFT + Bgt FLAG. '
                    + 'Each part is read from its own rule table, using the campaign number shown in "Based on". Parts can be negative. '
                    + 'The sum is rounded down to a whole dollar. When it differs from the current budget the daily budget is auto-pushed. '
                    + 'A total of $0 or less cannot be pushed, so the campaign is paused instead.'
                    + '</div>';

                document.getElementById('amzSbgtBreakdownCampaign').textContent = txt(row.campaignName) || '';
                document.getElementById('amzSbgtBreakdownBody').innerHTML = body;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            function fmtBgtViews(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_views_color) ? String(row.bgt_views_color) : '#6c757d';
                var views = parseFloat(row && (row.viewsL7 != null ? row.viewsL7 : row.page_cvr_sess7));
                var parent = String((row && row.page_parent) || '').trim();
                var label = String((row && row.bgt_views_label) || '').trim();
                var tip = 'Bgt Views from Amz page View L7';
                if (isFinite(views)) tip += ' · Views ' + Math.round(views);
                if (parent) tip += ' · ' + parent;
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function fmtBgtCvr(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_cvr_color) ? String(row.bgt_cvr_color) : '#6c757d';
                var cvr = parseFloat(row && (row.bgt_cvr_page_cvr != null ? row.bgt_cvr_page_cvr : row.pageCvr));
                var parent = String((row && row.page_parent) || '').trim();
                var label = String((row && row.bgt_cvr_label) || '').trim();
                var tip = 'Bgt Cvr from Amz page CVR L30';
                if (isFinite(cvr)) tip += ' · CVR ' + cvr + '%';
                if (parent) tip += ' · ' + parent;
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function fmtBgtPrc(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_prc_color) ? String(row.bgt_prc_color) : '#6c757d';
                var price = parseFloat(row && (row.bgt_prc_price != null ? row.bgt_prc_price : row.price));
                var label = String((row && row.bgt_prc_label) || '').trim();
                var tip = 'BGT PRC from campaign Price';
                if (isFinite(price)) tip += ' · $' + price;
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function fmtBgtReviews(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_reviews_color) ? String(row.bgt_reviews_color) : '#6c757d';
                var rating = parseFloat(row && (row.bgt_reviews_rating != null ? row.bgt_reviews_rating : row.reviews));
                var label = String((row && row.bgt_reviews_label) || '').trim();
                var tip = 'Bgt Reviews from campaign star rating';
                if (isFinite(rating)) tip += ' · ' + rating + '★';
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function fmtBgtDil(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_dil_color) ? String(row.bgt_dil_color) : '#6c757d';
                var dil = parseFloat(row && (row.bgt_dil_value != null ? row.bgt_dil_value : row.dil));
                if (!isFinite(dil) && row) {
                    var inv = parseFloat(row.Inv);
                    var ovl30 = parseFloat(row.ovl30) || 0;
                    if (isFinite(inv) && inv > 0) dil = (ovl30 / inv) * 100;
                }
                var label = String((row && row.bgt_dil_label) || '').trim();
                var tip = 'Bgt Dil from campaign Dil%';
                if (isFinite(dil)) tip += ' · Dil ' + Math.round(dil) + '%';
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function fmtBgtGpft(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_gpft_color) ? String(row.bgt_gpft_color) : '#6c757d';
                var gpft = parseFloat(row && (row.bgt_gpft_value != null ? row.bgt_gpft_value : row.gpft));
                var label = String((row && row.bgt_gpft_label) || '').trim();
                var tip = 'Bgt GPFT from the campaign Avg GPFT%';
                if (isFinite(gpft)) tip += ' · GPFT ' + Math.round(gpft) + '%';
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            function fmtBgtFlag(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var t = amzBgtPartNum(v);
                if (isNaN(t)) return amzDash();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row.bgt_flag_color) ? String(row.bgt_flag_color) : '#6c757d';
                var gap = parseFloat(row && row.bgt_flag_value);
                var label = String((row && row.bgt_flag_label) || '').trim();
                var tip = 'Bgt FLAG: flagged campaign only, from GPFT% − ACOS%';
                if (isFinite(gap)) tip += ' · gap ' + (Math.round(gap * 10) / 10) + ' pts';
                if (label) tip += ' · ' + label;
                return '<span class="fw-semibold" style="color:' + color + ';" title="' + String(tip).replace(/"/g, '&quot;') + '">' + t + '</span>';
            }
            // GPFT% colours follow the /amazon-tabulator-view GPFT filter bands: ≤20 red, 20–30 yellow, 30–43 green, ≥43 pink.
            function fmtSkuGpft(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var g = parseFloat(v);
                if (!isFinite(g)) return amzDash();
                var color = g <= 20 ? '#a00211' : (g < 30 ? '#d97706' : (g < 43 ? '#28a745' : '#e83e8c'));
                return '<span style="color:' + color + ';font-weight:600;">' + Math.round(g) + '%</span>';
            }
            function fmtUtilPercent(cell) {
                var td = cell.getElement();
                if (td) td.classList.remove('green-bg', 'pink-bg', 'red-bg');
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = typeof v === 'number' ? v : parseFloat(v);
                if (isNaN(n)) return amzDash();
                if (td) {
                    if (n >= 66 && n <= 99) td.classList.add('green-bg');
                    else if (n > 99) td.classList.add('pink-bg');
                    else td.classList.add('red-bg');
                }
                return Math.round(n) + '%';
            }
            function fmtCampaignStatus(cell) {
                var v = cell.getValue();
                var raw = (v === null || v === undefined) ? '' : String(v).trim();
                if (raw === '') return '<span class="amz-raw-status-cell text-muted" title="—">—</span>';
                var up = raw.toUpperCase();
                var enabled = up === 'ENABLED';
                var paused = up === 'PAUSED';
                var color = enabled ? '#16a34a' : (paused ? '#dc2626' : '#6b7280');
                var label = paused ? 'P' : (enabled ? 'E' : raw.charAt(0).toUpperCase());
                return '<span class="amz-raw-status-cell" title="' + amzEsc(raw) + '" style="display:inline-flex;align-items:center;justify-content:center;gap:4px;font-size:11px;font-weight:700;color:' + color + ';">'
                     + '<span class="d-inline-block rounded-circle" style="width:8px;height:8px;background-color:' + color + ';"></span>' + amzEsc(label) + '</span>';
            }
            function fmtRuleStatus(cell) {
                var v = cell.getValue();
                var raw = (v === null || v === undefined) ? '' : String(v).trim();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var tipRaw = (row && row.ruleStatusTip) ? String(row.ruleStatusTip) : (raw || '—');
                if (raw === '') return '<span class="amz-raw-status-cell text-muted" title="' + amzEsc(tipRaw) + '">—</span>';
                var up = raw.toUpperCase();
                var enabled = up === 'ENABLED';
                var paused = up === 'PAUSED';
                var color = enabled ? '#16a34a' : (paused ? '#dc2626' : '#6b7280');
                var label = paused ? 'P' : (enabled ? 'E' : raw.charAt(0).toUpperCase());
                return '<span class="amz-raw-status-cell" title="' + amzEsc(tipRaw) + '" style="display:inline-flex;align-items:center;justify-content:center;gap:4px;font-size:11px;font-weight:700;color:' + color + ';">'
                     + '<span class="d-inline-block rounded-circle" style="width:8px;height:8px;background-color:' + color + ';"></span>' + amzEsc(label) + '</span>';
            }
            function fmtActiveAgain(cell) {
                var v = cell.getValue();
                var raw = (v === null || v === undefined) ? '' : String(v).trim();
                var row = cell.getRow ? cell.getRow().getData() : {};
                var tipRaw = (row && row.activeAgainTip) ? String(row.activeAgainTip).trim() : '';
                if (raw === '') {
                    return '<span class="amz-raw-status-cell text-muted" title="Not turned back on">—</span>';
                }
                var full = tipRaw ? (raw + ' — ' + tipRaw) : raw;
                return '<span class="amz-active-again-dot" title="' + amzEsc(full) + '" aria-label="' + amzEsc(full) + '"></span>';
            }
            function fmtAdType(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined) return '';
                var u = String(v).trim().toUpperCase();
                if (u === 'SPONSORED_PRODUCTS') return 'SP';
                if (u === 'SPONSORED_BRANDS') return 'SB';
                return amzEsc(String(v).trim());
            }
            function fmtMatchType(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || String(v).trim() === '') return '<span class="text-muted">—</span>';
                var map = {
                    'BROAD': 'Broad', 'PHRASE': 'Phrase', 'EXACT': 'Exact',
                    'NEGATIVE_EXACT': 'Neg Exact', 'NEGATIVE_PHRASE': 'Neg Phrase',
                    'TARGETING_EXPRESSION': 'Target', 'TARGETING_EXPRESSION_PREDEFINED': 'Auto'
                };
                var u = String(v).trim().toUpperCase();
                return amzEsc(map[u] || String(v).trim());
            }
            function amzCampaignLowInvN(row) {
                if (!row) return null;
                var knownSkuInv = !!row.sku_inv_known;
                var invSource = knownSkuInv ? row.sku_inv_min : row.Inv;
                var invN = invSource != null && invSource !== '' ? parseFloat(invSource) : NaN;
                if (!isFinite(invN) || invN >= 5) return null;
                return Math.round(invN);
            }
            function fmtCampaignName(cell) {
                var v = cell.getValue();
                var s = (v === null || v === undefined) ? '' : String(v);
                var esc = amzEsc(s);
                var attr = esc.replace(/'/g, '&#39;');
                var row = cell.getRow ? cell.getRow().getData() : {};
                var cid = row && row.campaign_id != null ? String(row.campaign_id).trim() : '';
                var plus = cid !== ''
                    ? '<button type="button" class="amz-camp-skus-btn" title="Show SKUs on this campaign"'
                        + ' data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + attr + '"'
                        + ' data-ad-type="' + amzEsc(row && row.ad_type != null ? String(row.ad_type) : '') + '">'
                        + '<i class="fas fa-plus"></i></button>'
                    : '';
                var lowN = cid !== '' ? amzCampaignLowInvN(row) : null;
                var knownSkuInv = !!(row && row.sku_inv_known);
                var lowInv = lowN !== null
                    ? '<button type="button" class="amz-low-inv-btn" title="'
                        + (knownSkuInv ? 'Lowest SKU inventory ' : 'Inventory ')
                        + lowN + ' is under 5. Click to see this campaign."'
                        + ' data-campaign-id="' + amzEsc(cid) + '" data-campaign-name="' + attr + '"'
                        + ' data-ad-type="' + amzEsc(row && row.ad_type != null ? String(row.ad_type) : '') + '">!</button>'
                    : '';
                var copy = '<i class="fas fa-copy amz-copy-name" role="button" tabindex="0" title="Copy campaign name"'
                         + ' data-copy="' + attr + '" style="margin-left:6px;color:#94a3b8;cursor:pointer;flex-shrink:0;"></i>';
                return '<span style="display:inline-flex;align-items:center;gap:2px;max-width:100%;">'
                     + plus
                     + '<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc + '</span>'
                     + lowInv + copy + '</span>';
            }
            // ---- Audit column: AI audit of "why is this campaign not getting enough clicks?" ----
            // State per campaign id: { status: running|done|failed, severity: high|medium|low|ok, verdict, at, error }.
            var amzAuditState = {};
            var amzAuditBusy = {};
            var amzAuditToastTimer = null;
            var amzAuditModalCtx = { cid: '', ch: '', name: '' };
            var AMZ_AUDIT_SEVERITY_LABEL = { high: 'High - serious problems', medium: 'Medium - needs attention', low: 'Low - minor issues', ok: 'OK - clicks look fine' };

            var AMZ_AUDIT_ASPECTS = {
                budget: { title: 'Bgt Issue', name: 'Budget' },
                bid: { title: 'Bid Issue', name: 'Bid / CPC' },
                keywords: { title: 'KW Issue', name: 'Keywords / targets' },
                stock: { title: 'Stock Issue', name: 'Stock / eligibility' },
                listing: { title: 'Listing Issue', name: 'Listing (price, rating, views, CVR)' }
            };
            var AMZ_AUDIT_ASPECT_BY_FIELD = {
                auditBudget: 'budget', auditBid: 'bid', auditKeywords: 'keywords', auditStock: 'stock', auditListing: 'listing'
            };
            var AMZ_AUDIT_ASPECT_LEVEL_LABEL = { ok: 'no issue found', low: 'low issue', medium: 'medium issue', high: 'high issue' };

            function amzAuditHeaders() {
                return {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                };
            }
            function amzAuditToast(text, keep) {
                var el = document.getElementById('amz-audit-toast');
                if (!el) {
                    el = document.createElement('div');
                    el.id = 'amz-audit-toast';
                    el.className = 'amz-audit-toast';
                    document.body.appendChild(el);
                }
                el.textContent = text;
                el.style.display = 'block';
                if (amzAuditToastTimer) clearTimeout(amzAuditToastTimer);
                if (!keep) {
                    amzAuditToastTimer = setTimeout(function () { el.style.display = 'none'; }, 5000);
                }
            }
            function amzAuditRowInfo(row) {
                var d = row && row.getData ? row.getData() : (row || {});
                var cid = d && d.campaign_id != null ? String(d.campaign_id).trim() : '';
                if (cid === '') return null;
                return { cid: cid, ch: amzRowChannel(d), name: String(d.campaignName || d.campaign_name || ''), row: row };
            }
            function amzAuditDotState(cid) {
                if (amzAuditBusy[cid]) return 'running';
                var st = amzAuditState[cid];
                if (!st) return 'none';
                if (st.status === 'failed') return 'failed';
                if (st.status === 'running') return 'running';
                return st.severity && AMZ_AUDIT_SEVERITY_LABEL[st.severity] ? st.severity : 'medium';
            }
            function amzAuditDotTitle(cid, state) {
                var st = amzAuditState[cid] || {};
                if (state === 'none') return 'Not audited yet';
                if (state === 'running') return 'Audit running...';
                if (state === 'failed') return 'Audit failed: ' + (st.error || 'unknown error') + ' - click for details';
                return (AMZ_AUDIT_SEVERITY_LABEL[state] || state) + (st.verdict ? ' - ' + st.verdict : '') + ' (click for the report)';
            }
            function fmtAudit(cell) {
                var info = amzAuditRowInfo(cell.getRow());
                if (!info) return amzDash();
                var state = amzAuditDotState(info.cid);
                var busy = !!amzAuditBusy[info.cid];
                return '<span class="amz-audit-cell">'
                    + '<button type="button" class="amz-audit-btn" data-act="run"' + (busy ? ' disabled' : '')
                    + ' title="Audit with AI: why not enough clicks? Runs on every selected row when this row is selected.">'
                    + (busy ? '<i class="fas fa-spinner fa-spin"></i>' : 'Audit') + '</button>'
                    + '<span class="amz-audit-dot amz-audit-' + state + '" data-act="report" role="button" title="' + amzEsc(amzAuditDotTitle(info.cid, state)) + '"></span>'
                    + '</span>';
            }
            // Dot for one aspect of the stored audit: grey = not audited (or audited before aspects existed), else ok / low / medium / high.
            function amzAuditAspectLevel(cid, aspect) {
                if (amzAuditBusy[cid]) return 'running';
                var st = amzAuditState[cid];
                if (!st || st.status !== 'done') return st && st.status === 'failed' ? 'failed' : 'none';
                if (!st.aspects) return 'none';
                return st.aspects[aspect] || 'ok';
            }
            function fmtAuditAspect(cell, aspect) {
                var info = amzAuditRowInfo(cell.getRow());
                if (!info) return amzDash();
                var level = amzAuditAspectLevel(info.cid, aspect);
                var name = AMZ_AUDIT_ASPECTS[aspect].name;
                var tip;
                if (level === 'running') tip = 'Audit running...';
                else if (level === 'failed') tip = 'Audit failed - click the Audit dot for the reason';
                else if (level === 'none') {
                    var st = amzAuditState[info.cid];
                    tip = st && st.status === 'done' && !st.aspects ? 'Audited before aspects existed - run Audit again' : 'Not audited yet';
                } else tip = name + ': ' + AMZ_AUDIT_ASPECT_LEVEL_LABEL[level] + ' - click for the solution';
                return '<span class="amz-audit-cell"><span class="amz-audit-dot amz-audit-' + level + '" data-act="aspect" role="button" title="' + amzEsc(tip) + '"></span></span>';
            }
            function amzAuditAspectClick(e, cell, aspect) {
                var t = e && e.target && e.target.closest ? e.target.closest('[data-act]') : null;
                if (!t) return;
                e.stopPropagation();
                var info = amzAuditRowInfo(cell.getRow());
                if (!info) return;
                var level = amzAuditAspectLevel(info.cid, aspect);
                if (level === 'none') {
                    var st = amzAuditState[info.cid];
                    amzAuditToast(st && st.status === 'done' ? 'This audit has no aspect data yet. Click Audit to run it again.' : 'This campaign has not been audited yet. Click Audit first.');
                    return;
                }
                if (level === 'running') return;
                amzAuditOpenReport(info, aspect);
            }
            function amzAuditRepaint(info) {
                try { if (info && info.row && info.row.reformat) info.row.reformat(); } catch (e) {}
            }
            function amzAuditRowsByCid(cid) {
                var out = [];
                try {
                    table.getRows().forEach(function (r) {
                        var d = r.getData();
                        if (d && d.campaign_id != null && String(d.campaign_id).trim() === cid) out.push(r);
                    });
                } catch (e) {}
                return out;
            }
            function amzAuditSelectedInfos() {
                var out = [];
                var seen = {};
                try {
                    table.getSelectedRows().forEach(function (r) {
                        var info = amzAuditRowInfo(r);
                        if (info && !seen[info.cid]) { seen[info.cid] = true; out.push(info); }
                    });
                } catch (e) {}
                return out;
            }
            function amzAuditRunSelected() {
                var infos = amzAuditSelectedInfos();
                if (!infos.length) {
                    amzAuditToast('Select one or more campaigns first (tick the boxes on the left), then click Audit.');
                    return;
                }
                amzAuditRunInfos(infos);
            }
            function amzAuditCellClick(e, cell) {
                var t = e && e.target && e.target.closest ? e.target.closest('[data-act]') : null;
                if (!t) return;
                // Keep the click from toggling row selection.
                e.stopPropagation();
                var info = amzAuditRowInfo(cell.getRow());
                if (!info) return;
                if (t.getAttribute('data-act') === 'report') {
                    amzAuditOpenReport(info);
                    return;
                }
                if (amzAuditBusy[info.cid]) return;
                var selected = amzAuditSelectedInfos();
                var rowIsSelected = false;
                try { rowIsSelected = cell.getRow().isSelected(); } catch (err) {}
                amzAuditRunInfos(rowIsSelected && selected.length ? selected : [info]);
            }
            function amzAuditRunInfos(infos) {
                var todo = infos.filter(function (i) { return !amzAuditBusy[i.cid]; });
                if (!todo.length) return;
                var total = todo.length;
                var done = 0;
                var failed = 0;
                var next = 0;
                todo.forEach(function (i) { amzAuditBusy[i.cid] = true; amzAuditRepaint(i); });
                amzAuditToast('AI audit: 0 / ' + total + ' done...', true);

                function finishOne(info, ok) {
                    active--;
                    delete amzAuditBusy[info.cid];
                    amzAuditRowsByCid(info.cid).forEach(function (r) { try { r.reformat(); } catch (e) {} });
                    done++;
                    if (!ok) failed++;
                    if (done >= total) {
                        amzAuditToast('AI audit finished: ' + (total - failed) + ' done' + (failed ? ', ' + failed + ' failed (click the black dot for the reason)' : '') + '.');
                    } else {
                        amzAuditToast('AI audit: ' + done + ' / ' + total + ' done...', true);
                    }
                    pump();
                }
                function runOne(info) {
                    fetch(campaignAuditRunUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: amzAuditHeaders(),
                        body: JSON.stringify({ campaign_id: info.cid, channel: info.ch, campaign_name: info.name })
                    }).then(function (res) {
                        return res.json().catch(function () { return { ok: false, message: 'HTTP ' + res.status }; });
                    }).then(function (json) {
                        if (json && json.status) {
                            amzAuditState[info.cid] = json.status;
                        } else {
                            amzAuditState[info.cid] = { status: 'failed', error: (json && json.message) || 'Request failed.' };
                        }
                        finishOne(info, !!(json && json.ok));
                    }).catch(function (err) {
                        amzAuditState[info.cid] = { status: 'failed', error: String(err && err.message ? err.message : err) };
                        finishOne(info, false);
                    });
                }
                // At most 3 audits at a time; every finished audit frees a slot and starts the next one.
                var active = 0;
                function pump() {
                    while (active < 3 && next < todo.length) {
                        active++;
                        runOne(todo[next++]);
                    }
                }
                pump();
            }
            document.addEventListener('click', function (e) {
                var link = e.target && e.target.closest ? e.target.closest('.amz-audit-full-link') : null;
                if (!link) return;
                e.preventDefault();
                var body = document.getElementById('amazonAdsAuditModalBody');
                if (body && amzAuditModalCtx.json) body.innerHTML = amzAuditReportHtml(amzAuditModalCtx.json, '');
            });
            // Tabulator fires "dataLoaded" BEFORE it builds the rows, so table.getRows() is still empty on the first load
            // (and holds the previous page afterwards). The campaigns are read from the loaded data passed to the event instead.
            function amzAuditLoadStatuses(loadedData) {
                var ids = [];
                var seen = {};
                try {
                    if (!table.getColumn('audit')) return;
                    var list = Array.isArray(loadedData) ? loadedData : (loadedData && Array.isArray(loadedData.data) ? loadedData.data : []);
                    list.forEach(function (d) {
                        var cid = d && d.campaign_id != null ? String(d.campaign_id).trim() : '';
                        if (cid !== '' && !seen[cid]) { seen[cid] = true; ids.push(cid); }
                    });
                } catch (e) { return; }
                if (!ids.length) return;
                fetch(campaignAuditStatusesUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: amzAuditHeaders(),
                    body: JSON.stringify({ ids: ids })
                }).then(function (res) { return res.json(); }).then(function (json) {
                    var map = (json && json.statuses) || {};
                    // Repaint only the rows whose audit state actually changed (not all 100 rows on every page load).
                    var changed = {};
                    var anyChanged = false;
                    Object.keys(map).forEach(function (cid) {
                        if (amzAuditBusy[cid]) return;
                        if (JSON.stringify(amzAuditState[cid]) !== JSON.stringify(map[cid])) { changed[cid] = true; anyChanged = true; }
                        amzAuditState[cid] = map[cid];
                    });
                    if (!anyChanged) return;
                    table.getRows().forEach(function (r) {
                        try {
                            var d = r.getData() || {};
                            var cid = d.campaign_id != null ? String(d.campaign_id).trim() : '';
                            if (changed[cid]) r.reformat();
                        } catch (e) {}
                    });
                }).catch(function () {});
            }
            function amzAuditOpenReport(info, aspect) {
                var modalEl = document.getElementById('amazonAdsAuditModal');
                if (!modalEl || typeof bootstrap === 'undefined') return;
                var state = amzAuditDotState(info.cid);
                if (state === 'none') {
                    amzAuditToast('This campaign has not been audited yet. Click Audit first.');
                    return;
                }
                amzAuditModalCtx = { cid: info.cid, ch: info.ch, name: info.name, json: null };
                document.getElementById('amazonAdsAuditModalSub').textContent = info.name || info.cid;
                var body = document.getElementById('amazonAdsAuditModalBody');
                body.innerHTML = '<div class="small text-muted">Loading...</div>';
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                fetch(campaignAuditReportUrl + '?campaign_id=' + encodeURIComponent(info.cid) + '&channel=' + encodeURIComponent(info.ch), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (res) {
                    return res.json().catch(function () { return { ok: false, message: 'HTTP ' + res.status }; });
                }).then(function (json) {
                    amzAuditModalCtx.json = json;
                    body.innerHTML = amzAuditReportHtml(json, aspect || '');
                }).catch(function (err) {
                    body.innerHTML = '<div class="text-danger small">' + amzEsc(String(err && err.message ? err.message : err)) + '</div>';
                });
            }
            function amzAuditReportHtml(json, aspect) {
                if (!json || !json.ok) {
                    return '<div class="text-danger small">' + amzEsc((json && json.message) || 'No report.') + '</div>';
                }
                var st = json.status || {};
                var when = st.at ? new Date(st.at).toLocaleString() : '';
                if (st.status === 'failed') {
                    return '<div class="amz-audit-banner amz-audit-failed-bg">Audit failed</div>'
                        + '<p class="small mb-1">' + amzEsc(st.error || 'Unknown error.') + '</p>'
                        + '<p class="small text-muted mb-0">Close this and click Audit to try again.</p>';
                }
                var rep = json.report || {};
                var sev = AMZ_AUDIT_SEVERITY_LABEL[rep.severity] ? rep.severity : 'medium';
                var html = '<div class="amz-audit-banner amz-audit-' + sev + '-bg">' + amzEsc(AMZ_AUDIT_SEVERITY_LABEL[sev]) + '</div>';
                if (rep.verdict) html += '<p class="fw-semibold mb-2">' + amzEsc(rep.verdict) + '</p>';
                var reasons = Array.isArray(rep.reasons) ? rep.reasons : [];
                if (aspect && AMZ_AUDIT_ASPECTS[aspect]) {
                    // One aspect only: its issues and solutions, with a link to the whole report.
                    var aspectName = AMZ_AUDIT_ASPECTS[aspect].name;
                    reasons = reasons.filter(function (r) { return r && r.category === aspect; });
                    html = '<div class="amz-audit-banner amz-audit-' + (st.aspects && st.aspects[aspect] ? st.aspects[aspect] : 'ok') + '-bg">' + amzEsc(aspectName) + '</div>';
                    if (!reasons.length) {
                        html += '<p class="mb-2">No ' + amzEsc(aspectName.toLowerCase()) + ' issue was found in this audit.</p>';
                    }
                }
                if (reasons.length) {
                    html += '<div class="small text-uppercase text-muted mb-1">' + (aspect ? 'Issues and solutions' : 'Possible reasons for not enough clicks') + '</div><ol class="amz-audit-reasons">';
                    reasons.forEach(function (r) {
                        html += '<li><div><span class="amz-audit-impact amz-audit-impact-' + amzEsc(r.impact || 'medium') + '">' + amzEsc(r.impact || 'medium') + '</span> '
                            + (!aspect && r.category && AMZ_AUDIT_ASPECTS[r.category] ? '<span class="amz-audit-cat">' + amzEsc(AMZ_AUDIT_ASPECTS[r.category].name) + '</span> ' : '')
                            + '<strong>' + amzEsc(r.title || '') + '</strong></div>'
                            + (r.evidence ? '<div class="small text-muted">Data: ' + amzEsc(r.evidence) + '</div>' : '')
                            + (r.fix ? '<div class="small">Fix: ' + amzEsc(r.fix) + '</div>' : '') + '</li>';
                    });
                    html += '</ol>';
                }
                if (aspect) {
                    html += '<div class="small mt-2"><a href="#" class="amz-audit-full-link">Show the full report</a></div>'
                        + '<div class="small text-muted mt-2">' + (when ? 'Audited ' + amzEsc(when) : '') + '</div>';
                    return html;
                }
                var steps = Array.isArray(rep.next_steps) ? rep.next_steps : [];
                if (steps.length) {
                    html += '<div class="small text-uppercase text-muted mb-1 mt-2">Next steps</div><ul class="small mb-2">';
                    steps.forEach(function (s) { html += '<li>' + amzEsc(s) + '</li>'; });
                    html += '</ul>';
                }
                var signals = Array.isArray(json.signals) ? json.signals : [];
                if (signals.length) {
                    html += '<details class="small mt-2"><summary class="text-muted">Numbers the AI was given</summary><ul class="mb-0 mt-1">';
                    signals.forEach(function (s) { html += '<li>' + amzEsc(s) + '</li>'; });
                    html += '</ul></details>';
                }
                html += '<div class="small text-muted mt-3">' + (when ? 'Audited ' + amzEsc(when) : '')
                    + (json.provider ? ' &middot; ' + amzEsc(json.provider) : '')
                    + (json.requested_by ? ' &middot; by ' + amzEsc(json.requested_by) : '') + '</div>';
                return html;
            }
            function fmtSkuInv(cell) {
                var v = cell.getValue();
                if (v === null || v === undefined || v === '') return amzDash();
                var n = Math.round(parseFloat(v));
                if (isNaN(n)) return amzDash();
                return String(n);
            }
            function fmtSkuDil(cell) {
                var row = cell.getRow().getData();
                var inv = parseFloat(row.Inv);
                if (!isFinite(inv) || inv === 0) {
                    return '<span style="color: #6c757d;">0%</span>';
                }
                var ovl30 = parseFloat(row.ovl30) || 0;
                var dil = (ovl30 / inv) * 100;
                return '<span style="color: ' + amzDilTextColor(row) + '; font-weight: 600;">' + Math.round(dil) + '%</span>';
            }
            function fmtSkuReviews(cell) {
                var row = cell.getRow().getData();
                var rating = parseFloat(cell.getValue());
                if (!isFinite(rating) || rating <= 0) return amzDash();
                var count = parseInt(row.review_count, 10) || 0;
                var ratingColor = '#a00211';
                if (rating >= 3 && rating <= 3.5) ratingColor = '#ffc107';
                else if (rating >= 3.51 && rating <= 3.99) ratingColor = '#3591dc';
                else if (rating >= 4 && rating <= 4.5) ratingColor = '#28a745';
                else if (rating > 4.5) ratingColor = '#e83e8c';
                var countColor = count < 4 ? '#a00211' : '#6c757d';
                return '<span style="color:' + ratingColor + ';font-weight:600;">'
                    + '<i class="fa fa-star"></i> ' + rating.toFixed(1)
                    + ' <span style="color:' + countColor + ';">(' + count.toLocaleString() + ')</span>'
                    + '</span>';
            }
            function fmtSkuPrice(cell) {
                var row = cell.getRow().getData();
                var price = parseFloat(cell.getValue() || 0);
                var lmpPrice = parseFloat(row.lmp_price || 0);
                if (!isFinite(price) || price <= 0) {
                    if (isFinite(lmpPrice) && lmpPrice > 0) {
                        return '<span style="color: #6c757d; font-style: italic;" title="Reference price (no Amz listing price)">$' + lmpPrice.toFixed(2) + '</span>';
                    }
                    return amzDash();
                }
                var formatted = '$' + price.toFixed(2);
                if (isFinite(lmpPrice) && lmpPrice > 0 && price > lmpPrice) {
                    return '<span style="color: #dc3545; font-weight: 600;">' + formatted + '</span>';
                }
                return formatted;
            }

            // Map a source display-column name to Tabulator column def extras.
            function amzApplyColFormat(col, c) {
                if (c === 'campaignName') {
                    col.formatter = fmtCampaignName;
                    col.minWidth = window.innerWidth < 768 ? 140 : 200;
                    col.widthGrow = 4;
                    col.hozAlign = 'left';
                    col.frozen = true;
                    return;
                }
                if (c === 'Inv' || c === 'INV') {
                    col.title = 'Inv';
                    col.headerTooltip = 'Shopify inventory — same as /amazon-tabulator-view INV';
                    col.formatter = fmtSkuInv;
                    col.width = 50;
                    col.minWidth = 44;
                    return;
                }
                if (c === 'ovl30') {
                    col.title = 'ovl30';
                    col.headerTooltip = 'Shopify L30 sold units — same as /amazon-tabulator-view OV L30';
                    col.formatter = fmtSkuInv;
                    col.width = 56;
                    col.minWidth = 50;
                    return;
                }
                if (c === 'dil') {
                    col.title = 'dil';
                    col.headerTooltip = 'OV L30 ÷ INV × 100 — same as /amazon-tabulator-view Dil';
                    col.formatter = fmtSkuDil;
                    col.width = 50;
                    col.minWidth = 44;
                    return;
                }
                if (c === 'price') {
                    col.title = 'price';
                    col.headerTooltip = 'Amazon list price — same as /amazon-tabulator-view Price (red if above LMP)';
                    col.formatter = fmtSkuPrice;
                    col.width = 70;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'gpft') {
                    col.title = 'GPFT';
                    col.headerTooltip = 'Avg GPFT% of the campaign SKU(s) — ((Price × 0.80 − Ship − LP) ÷ Price) × 100, same as /amazon-tabulator-view GPFT%. A PARENT campaign shows the average of its child SKUs.';
                    col.formatter = fmtSkuGpft;
                    col.width = 56;
                    col.minWidth = 50;
                    return;
                }
                if (c === 'reviews') {
                    col.title = 'Reviews';
                    col.headerTooltip = 'Lowest Amazon rating among pulled campaign SKUs (same as the + Campaign SKUs modal)';
                    col.formatter = fmtSkuReviews;
                    col.width = 88;
                    col.minWidth = 72;
                    return;
                }
                if (c === 'campaignStatus') { col.title = 'Stat'; col.formatter = fmtCampaignStatus; col.width = 48; col.minWidth = 44; return; }
                if (c === 'ruleStatus') { col.title = 'Rule'; col.headerTooltip = 'Rule Status — red = pause when Dil% ≥ threshold. Only PARENT campaigns auto-activate again.'; col.formatter = fmtRuleStatus; col.width = 52; col.minWidth = 48; return; }
                if (c === 'activeAgain') {
                    col.title = '';
                    col.headerTooltip = 'Active Again — turned back on after a Pause Rule match. Hover a green dot for the full reason.';
                    col.titleFormatter = function () {
                        return '<span class="amz-active-again-dot" title="Active Again"></span>';
                    };
                    col.formatter = fmtActiveAgain;
                    col.width = 36;
                    col.minWidth = 36;
                    return;
                }
                if (c === 'ad_type') { col.formatter = fmtAdType; return; }
                if (c === 'adGroupName') { col.title = 'Ad Group'; col.hozAlign = 'left'; col.minWidth = 150; col.widthGrow = 2; return; }
                if (c === 'keyword') { col.title = 'Keyword'; col.hozAlign = 'left'; col.minWidth = 180; col.widthGrow = 3; return; }
                if (c === 'keywordText') { col.title = 'Negative KW'; col.hozAlign = 'left'; col.minWidth = 180; col.widthGrow = 3; return; }
                if (c === 'matchType') { col.title = 'Match'; col.formatter = fmtMatchType; col.minWidth = 90; return; }
                if (c === 'level') { col.title = 'Level'; col.minWidth = 80; return; }
                if (c === 'state') { col.title = 'State'; col.formatter = fmtCampaignStatus; col.width = 56; col.minWidth = 48; return; }
                if (c === 'campaign_id') { col.title = 'Camp ID'; col.minWidth = 100; return; }
                if (c === 'ad_group_id') { col.title = 'AdGrp ID'; col.minWidth = 100; return; }
                if (c === 'report_date_range') { col.title = 'Range'; col.minWidth = 80; return; }
                if (c === 'acosClicks14d') { col.title = 'ACOS14'; col.formatter = fmtAcos; return; }
                if (c === 'purchases30d') { col.title = 'Ads Sold'; col.formatter = fmtDashInt; return; }
                if (c === 'impressions') { col.title = 'Impr'; col.formatter = fmtDashInt; return; }
                if (c === 'last_sbid') {
                    col.title = 'Lbid';
                    col.formatter = function (cell) { return amzFmtMoneyWithSync(cell, 'bid', 'lbid'); };
                    col.headerTooltip = 'Live Amazon BID sync vs SBID. Green = verified live match. The small dot after the value opens the daily Lbid history chart.';
                    col.minWidth = 78;
                    col.width = 88;
                    return;
                }
                if (c === 'pushAlert') {
                    col.title = 'Alert';
                    col.headerTooltip = 'Shown when the SBID push failed. A pending Lbid gap stays a yellow dot on Lbid.';
                    col.formatter = fmtPushAlert;
                    col.headerSort = false;
                    col.width = 48;
                    col.minWidth = 44;
                    return;
                }
                if (c === 'sbgtAlert') {
                    col.title = 'Alert';
                    col.headerTooltip = 'Shown when the SBGT push failed, or SBGT 0 paused the campaign. A pending Lbgt gap stays a yellow dot on Lbgt.';
                    col.formatter = fmtPushAlert;
                    col.headerSort = false;
                    col.width = 48;
                    col.minWidth = 44;
                    return;
                }
                if (c === 'sbidHistory') {
                    col.title = 'SBID History';
                    col.headerTooltip = 'Daily SBID. Green dot opens the history chart.';
                    col.formatter = function (cell) { return fmtMoneyHistoryDot(cell, 'sbid', 'SBID'); };
                    col.headerSort = false;
                    col.width = 96;
                    col.minWidth = 88;
                    return;
                }
                if (c === 'sbid') {
                    col.title = 'SBID';
                    col.formatter = fmtSbid;
                    if (!amzSourceHasColumn('last_sbid')) {
                        col.formatter = function (cell) { return amzFmtMoneyWithSync(cell, 'bid'); };
                        col.headerTooltip = 'Amazon BID sync vs SBID. Green = verified live match.';
                        col.minWidth = 64;
                        col.width = 72;
                    }
                    return;
                }
                if (c === 'targets') {
                    col.title = 'Targets';
                    col.formatter = fmtTargets;
                    col.headerTooltip = 'Keyword and product-target count. SP uses the L30 targeting report. SB and SD use the synced keyword list. 0 shows M. Under 50 red, 50–100 green, over 100 purple.';
                    col.width = 52;
                    col.minWidth = 44;
                    col.headerSort = false;
                    return;
                }
                if (c === 'nTargets') {
                    col.title = 'N Target';
                    col.formatter = fmtTargets;
                    col.headerTooltip = 'Negative keyword count. SP uses the synced negative-keyword list. SB uses the synced SB negative list. 0 shows M. Under 50 red, 50–100 green, over 100 purple.';
                    col.width = 52;
                    col.minWidth = 44;
                    col.headerSort = false;
                    return;
                }
                if (c === 'bgt') {
                    col.title = 'Lbgt';
                    col.formatter = function (cell) { return amzFmtMoneyWithSync(cell, 'bgt'); };
                    col.headerTooltip = 'Live Amazon budget vs SBGT. Green = Lbgt matches SBGT.';
                    col.minWidth = 64;
                    col.width = 72;
                    return;
                }
                if (c === 'bgtAcos') {
                    col.title = 'BGT ACOS';
                    col.headerTooltip = 'Suggested budget from BGT Vs ACOS Rule — band is the campaign L30 ACOS% (spend with no sales is 100%)';
                    col.formatter = fmtSbgt;
                    col.width = 72;
                    col.minWidth = 64;
                    return;
                }
                if (c === 'sbgtHistory') {
                    col.title = 'SBGT History';
                    col.headerTooltip = 'Daily SBGT. Green dot opens the history chart.';
                    col.formatter = function (cell) { return fmtMoneyHistoryDot(cell, 'sbgt', 'SBGT'); };
                    col.headerSort = false;
                    col.width = 96;
                    col.minWidth = 88;
                    return;
                }
                if (c === 'sbgt') {
                    col.title = 'SBGT';
                    col.headerTooltip = 'Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + Bgt Reviews + Bgt Dil + Bgt GPFT + Bgt FLAG. Auto-pushes daily budget when this sum differs from BGT. SBGT 0 pauses the campaign ($0 cannot be pushed).';
                    col.formatter = fmtSbgtSum;
                    col.cellClick = function (e, cell) { amzShowSbgtBreakdown(cell.getRow().getData()); };
                    col.width = 56;
                    col.minWidth = 50;
                    return;
                }
                if (c === 'bgtViews') {
                    col.title = 'Bgt Views';
                    col.headerTooltip = 'Suggested budget from BGT Vs VIEWS — Amz page parent View L7 (Sess7)';
                    col.formatter = fmtBgtViews;
                    col.width = 72;
                    col.minWidth = 64;
                    return;
                }
                if (c === 'bgtCvr') {
                    col.title = 'Bgt Cvr';
                    col.headerTooltip = 'Suggested budget from BGT Vs CVR — Amz page parent CVR L30 (A L30 ÷ Sess30 × 100)';
                    col.formatter = fmtBgtCvr;
                    col.width = 68;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'bgtPrc') {
                    col.title = 'BGT PRC';
                    col.headerTooltip = 'Suggested budget from BGT PRC — campaign Price (20–40, 41–60, 61–100, 101–150, >150)';
                    col.formatter = fmtBgtPrc;
                    col.width = 68;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'bgtReviews') {
                    col.title = 'Bgt REV';
                    col.headerTooltip = 'Suggested budget from BGT Vs REVIEWS — campaign star rating slabs';
                    col.formatter = fmtBgtReviews;
                    col.width = 68;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'bgtDil') {
                    col.title = 'Bgt Dil';
                    col.headerTooltip = 'Suggested budget from BGT Vs Dil — same Dil% as the dil column (ovl30 ÷ Inv × 100)';
                    col.formatter = fmtBgtDil;
                    col.width = 64;
                    col.minWidth = 56;
                    return;
                }
                if (c === 'bgtGpft') {
                    col.title = 'Bgt GPFT';
                    col.headerTooltip = 'Suggested budget from BGT Vs GPFT% Rule — the campaign Avg GPFT% (GPFT column)';
                    col.formatter = fmtBgtGpft;
                    col.width = 68;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'bgtFlag') {
                    col.title = 'Bgt Flag';
                    col.headerTooltip = 'Suggested budget from BGT Vs FLAG Rule — flagged campaigns only (ACOS% below GPFT%), by the gap GPFT% − ACOS%. Blank when the campaign has no flag.';
                    col.formatter = fmtBgtFlag;
                    col.width = 68;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'Prchase') { col.title = 'Ads Sold'; col.formatter = fmtDashInt; return; }
                if (c === 'Cvr') { col.title = 'Ads CVR'; col.headerTooltip = 'Ads Sold ÷ Ads Clicks × 100 (same L30 row)'; col.formatter = fmtCvr; col.minWidth = 64; return; }
                if (c === 'ltCvr') {
                    col.title = 'LT CVR';
                    col.headerTooltip = 'Lifetime CVR = total Ads Sold ÷ total clicks on daily Amazon report rows.';
                    col.formatter = fmtLtCvr;
                    col.minWidth = 64;
                    col.width = 72;
                    return;
                }
                if (c === 'ltoCvr') {
                    col.title = 'LT O CVR';
                    col.headerTooltip = 'Overall CVR, ads + organic together: (Units ordered L30 + L60) ÷ (Sessions L30 + L60) × 100 from the Amazon datasheet (the last 60 days, the longest window stored). Same parent row as the CVR column.';
                    col.formatter = fmtLtoCvr;
                    col.minWidth = 64;
                    col.width = 76;
                    return;
                }
                if (c === 'cvrTrend') {
                    col.title = 'CVR Δ';
                    col.headerTooltip = 'CVR vs LT O CVR: within ±20% of LT O CVR shows --, more than 20% above shows the up arrow, more than 20% below shows the down arrow.';
                    col.formatter = fmtCvrTrend;
                    col.hozAlign = 'center';
                    col.minWidth = 52;
                    col.width = 60;
                    return;
                }
                if (c === 'pageCvr') {
                    col.title = 'CVR';
                    col.headerTooltip = 'Amz page parent CVR L30 — A L30 ÷ Sess30 × 100 (parent row related to this campaign)';
                    col.formatter = fmtPageCvr;
                    col.width = 72;
                    col.minWidth = 64;
                    return;
                }
                if (c === 'viewsL30') {
                    col.title = 'Vw L30';
                    col.headerTooltip = 'Amz page parent View L30 (Σ Sess30) — same parent row as CVR';
                    col.formatter = function (cell) { return fmtAmzParentViews(cell, null); };
                    col.width = 72;
                    col.minWidth = 64;
                    return;
                }
                if (c === 'audit') {
                    col.title = 'Audit';
                    col.titleFormatter = function () {
                        return '<span class="amz-audit-head" title="Audit every selected row with AI">Audit <i class="fas fa-bolt"></i></span>';
                    };
                    col.headerTooltip = 'AI audit: why is this campaign not getting enough clicks? Select rows, then click Audit here (or on a selected row) to audit them all. The dot beside each button opens the report: grey = not audited, blue = running, green = clicks look fine, yellow / orange / red = problems found, black = failed.';
                    col.headerClick = function (e) {
                        var t = e && e.target && e.target.closest ? e.target.closest('.amz-audit-head') : null;
                        if (t) { amzAuditRunSelected(); }
                    };
                    col.cellClick = function (e, cell) { amzAuditCellClick(e, cell); };
                    col.formatter = fmtAudit;
                    col.headerSort = false;
                    col.width = 92;
                    col.minWidth = 84;
                    return;
                }
                if (AMZ_AUDIT_ASPECT_BY_FIELD[c]) {
                    var aspectKey = AMZ_AUDIT_ASPECT_BY_FIELD[c];
                    var aspectLabel = AMZ_AUDIT_ASPECTS[aspectKey];
                    col.title = aspectLabel.title;
                    col.headerTooltip = 'Audit result for ' + aspectLabel.name + '. Grey = not audited, green = no issue found, yellow / orange / red = low / medium / high issue. Click a dot to see the issues and the solution for ' + aspectLabel.name + '.';
                    col.formatter = function (cell) { return fmtAuditAspect(cell, aspectKey); };
                    col.cellClick = function (e, cell) { amzAuditAspectClick(e, cell, aspectKey); };
                    col.headerSort = false;
                    col.width = 52;
                    col.minWidth = 44;
                    return;
                }
                if (c === 'viewsL7') {
                    col.title = 'Vw L7';
                    col.headerTooltip = 'Amz page parent View L7 (Σ Sess7) — same parent row as CVR. Red when under 70.';
                    col.formatter = function (cell) { return fmtAmzParentViews(cell, 70); };
                    col.width = 68;
                    col.minWidth = 60;
                    return;
                }
                if (c === 'Label' || c === 'label') { col.title = 'ACOS%'; col.headerTooltip = 'ACOS %'; return; }
                if (c === 'acosGpft') {
                    col.title = 'GPFT%';
                    col.headerTooltip = 'GPFT% of the campaign SKU, same as /amazon-tabulator-view. A PARENT campaign shows its parent GPFT% (average of its child SKUs). The Flag column shows a green flag when ACOS% is below this.';
                    col.formatter = fmtSkuGpft;
                    col.width = 58;
                    col.minWidth = 52;
                    return;
                }
                if (c === 'ACOS') { col.title = 'ACOS%'; col.headerTooltip = 'ACOS % = SPL30 ÷ SL 30 × 100. Spend with Ads Sold 0 is saved as 100% for BGT / SBGT / filters. See the Flag column for ACOS% below GPFT%.'; col.formatter = fmtAcos; return; }
                if (c === 'acosFlag') {
                    col.title = 'ACOS Flag';
                    col.headerTooltip = 'Green flag = L30 ACOS% is below the GPFT% column (the campaign needs L30 spend). Sort to bring flagged campaigns to the top.';
                    col.titleFormatter = function () {
                        return '<i class="fas fa-flag" style="color:#16a34a;font-size:13px;"></i>';
                    };
                    col.formatter = fmtAcosFlag;
                    col.width = 40;
                    col.minWidth = 36;
                    return;
                }
                if (c === 'ltAcos') {
                    col.title = 'LT ACOS';
                    col.headerTooltip = 'Lifetime ACOS = total cost ÷ total sales on daily Amazon report rows. Spend with no sales is 100%.';
                    col.formatter = fmtLtAcos;
                    col.minWidth = 64;
                    col.width = 72;
                    return;
                }
                if (c === 'ltSpend') {
                    col.title = 'LT Spend';
                    col.headerTooltip = 'Lifetime spend = total cost on all daily Amazon report rows stored for this campaign.';
                    col.formatter = fmtDashRounded;
                    col.minWidth = 72;
                    col.width = 80;
                    return;
                }
                if (c === 'ltSales') {
                    col.title = 'LT Sales';
                    col.headerTooltip = 'Lifetime sales = total sales (30d attribution) on all daily Amazon report rows stored for this campaign.';
                    col.formatter = fmtDashRounded;
                    col.minWidth = 72;
                    col.width = 80;
                    return;
                }
                if (c === 'ltClicks') {
                    col.title = 'LT Clicks';
                    col.headerTooltip = 'Lifetime clicks = total clicks on all daily Amazon report rows stored for this campaign.';
                    col.formatter = fmtDashInt;
                    col.minWidth = 68;
                    col.width = 76;
                    return;
                }
                if (c === 'ltSold') {
                    col.title = 'LT Sold';
                    col.headerTooltip = 'Lifetime Ads Sold = total purchases (30d attribution) on all daily Amazon report rows stored for this campaign.';
                    col.formatter = fmtDashRounded;
                    col.minWidth = 68;
                    col.width = 76;
                    return;
                }
                if (c === 'ltBid') {
                    col.title = 'LT Bid';
                    col.headerTooltip = 'Lifetime bid = LT Spend ÷ LT Clicks on all daily Amazon report rows (average cost per click actually paid). Blank when there are no clicks.';
                    col.formatter = fmt2dec;
                    col.minWidth = 60;
                    col.width = 68;
                    return;
                }
                if (c === 'ltCps') {
                    col.title = 'ACOS %';
                    col.headerTooltip = 'ACOS % = LT Spend ÷ LT Sales × 100 (lifetime). Blank when there are no lifetime sales.';
                    col.formatter = function (cell) {
                        var v = cell.getValue();
                        if (v === null || v === undefined || v === '') return amzDash();
                        var n = typeof v === 'number' ? v : parseFloat(v);
                        if (isNaN(n)) return amzDash();
                        return Math.round(n * 100) + '%';
                    };
                    col.minWidth = 58;
                    col.width = 64;
                    return;
                }
                if (c === 'ltTcps') {
                    col.title = 'TCPS';
                    col.headerTooltip = 'TCPS = CPS × 0.60, where CPS = LT Spend ÷ LT Sold. Blank when there are no lifetime sold units.';
                    col.formatter = fmt2dec;
                    col.minWidth = 58;
                    col.width = 66;
                    return;
                }
                if (c === 'ltTcos') {
                    col.title = 'TCOS%';
                    col.headerTooltip = 'TCOS% = ACOS % × 0.60, where ACOS % = LT Spend ÷ LT Sales × 100 (lifetime). Blank when there are no lifetime sales.';
                    col.formatter = function (cell) {
                        var v = cell.getValue();
                        if (v === null || v === undefined || v === '') return amzDash();
                        var n = typeof v === 'number' ? v : parseFloat(v);
                        if (isNaN(n)) return amzDash();
                        return Math.round(n) + '%';
                    };
                    col.minWidth = 58;
                    col.width = 66;
                    return;
                }
                if (c === 'ltCpc') {
                    col.title = 'CPS';
                    col.headerTooltip = 'CPS = LT Spend ÷ LT Sold (lifetime spend per Ads Sold unit). Blank when there are no lifetime sold units. Not the same as CPC Avg (spend ÷ clicks).';
                    col.formatter = fmt2dec;
                    col.minWidth = 56;
                    col.width = 62;
                    return;
                }
                if (c === 'sales') { col.title = 'Sales'; col.formatter = fmtDashNumberRaw; return; }
                if (c === 'cost') { col.title = 'SPL30'; col.headerTooltip = 'L30 spend. Above 29.99 is red.'; col.formatter = fmtSpl30; return; }
                if (c === 'L7spend') { col.title = 'L7SP'; col.formatter = fmtDashNumberRaw; return; }
                if (c === 'L2spend') { col.title = 'L2SP'; col.formatter = fmtDashNumberRaw; return; }
                if (c === 'L1spend') { col.title = 'L1SP'; col.formatter = fmtSbid; return; }
                if (c === 'L1cost') { col.title = 'L1Cost'; col.formatter = fmtDashRounded; return; }
                if (c === 'L1clicks') { col.title = 'L1Clk'; col.formatter = fmtDashInt; return; }
                if (c === 'U7%' || c === 'U2%' || c === 'U1%') { col.formatter = fmtUtilPercent; return; }
                if (c === 'CPC3') { col.title = 'CPC3'; col.formatter = fmt2dec; return; }
                if (c === 'CPCAvg') {
                    col.title = 'CPC Avg';
                    col.headerTooltip = 'Lifetime average CPC from Amazon Ads daily reports — total cost ÷ total clicks. Green dot opens daily CPC history.';
                    col.formatter = fmtCpcAvg;
                    col.width = 78;
                    col.minWidth = 70;
                    return;
                }
                if (c === 'CPC2') { col.title = 'CPC2'; col.formatter = fmt2dec; return; }
                if (c === 'costPerClick') { col.title = 'CPC1'; col.formatter = fmt2dec; return; }
                if (c === 'sales30d') { col.title = 'SL 30'; col.formatter = fmtDashRounded; return; }
                if (c === 'projectedSpend') {
                    col.title = 'P30 Spend';
                    col.headerTooltip = 'Projected 30-day ads spend = (last 7 days ending yesterday ÷ 7) × 30.';
                    col.formatter = function (cell) { return fmtProjectedCell(cell, 'spend'); };
                    col.minWidth = 118;
                    col.width = 132;
                    return;
                }
                if (c === 'projectedSales') {
                    col.title = 'P30 Sales';
                    col.headerTooltip = 'Projected 30-day ads sales = (last 7 days ending yesterday ÷ 7) × 30.';
                    col.formatter = function (cell) { return fmtProjectedCell(cell, 'sales'); };
                    col.minWidth = 118;
                    col.width = 132;
                    return;
                }
                if (c === 'ySpend') {
                    col.title = 'Y Spend';
                    col.headerTooltip = 'Yesterday ads spend. History dot opens the daily chart. Chart-bar opens L1–L7 boxes.';
                    col.formatter = function (cell) { return fmtL1RangeCell(cell, 'spend'); };
                    col.minWidth = 118;
                    col.width = 128;
                    return;
                }
                if (c === 'ySales') {
                    col.title = 'Y Sales';
                    col.headerTooltip = 'Yesterday ads sales. History dot opens the daily chart. Chart-bar opens L1–L7 boxes.';
                    col.formatter = function (cell) { return fmtL1RangeCell(cell, 'sales'); };
                    col.minWidth = 118;
                    col.width = 128;
                    return;
                }
                if (c === 'yAcos') {
                    col.title = 'Y ACOS';
                    col.headerTooltip = 'Yesterday ACOS% = yesterday spend ÷ yesterday ads sales. Spend with no sales is 100%.';
                    col.formatter = fmtAcos;
                    col.minWidth = 72;
                    col.width = 80;
                    return;
                }
                if (c === 'clicks') { col.title = 'L30 Clicks'; col.headerTooltip = 'Amazon Ads clicks (L30).'; col.formatter = fmtDashInt; col.minWidth = 64; col.width = 72; return; }
            }

            // ---- Parent Vs Ads SKU KW / PT: Amazon Ads variation check (each child SKU of the parent is in the parent's KW / PT campaign) ----
            var amzPvaUrl = @json(route('amazon.ads.parent-vs-ads'));
            var amzPvaMap = null;       // UPPER(parent) -> {kw: {...}, pt: {...}}
            var amzPvaLoading = false;
            var amzPvaFailed = false;
            function amzPvaEsc(s) {
                return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function amzPvaNorm(s) { return String(s || '').replace(/\s+/g, ' ').trim().toUpperCase(); }
            function amzPvaLoad(force, done) {
                if (amzPvaLoading) { return; }
                if (amzPvaMap && !force) { if (done) { done(); } return; }
                amzPvaLoading = true;
                fetch(amzPvaUrl + (force ? '?refresh=1' : ''), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (res) { return res.json(); }).then(function (j) {
                    amzPvaMap = (j && j.data && typeof j.data === 'object') ? j.data : {};
                    amzPvaFailed = !(j && j.ok);
                }).catch(function () {
                    amzPvaMap = {};
                    amzPvaFailed = true;
                }).then(function () {
                    amzPvaLoading = false;
                    if (done) { done(); }
                });
            }
            function amzPvaList(f, k) { return Array.isArray(f && f[k]) ? f[k] : []; }
            function amzPvaHover(type, f) {
                var parts = [];
                var camps = amzPvaList(f, 'added_campaigns');
                var added = amzPvaList(f, 'added_skus');
                if (camps.length) { parts.push('Added campaigns (' + camps.length + '): ' + camps.join(', ')); }
                else if (added.length) { parts.push('Added SKUs (' + added.length + '): ' + added.join(', ')); }
                if (amzPvaList(f, 'missing_skus').length) { parts.push('Missing: ' + amzPvaList(f, 'missing_skus').join(', ')); }
                if (amzPvaList(f, 'over_skus').length) { parts.push('Over: ' + amzPvaList(f, 'over_skus').join(', ')); }
                if (amzPvaList(f, 'extra_skus').length) { parts.push('Extra: ' + amzPvaList(f, 'extra_skus').join(', ')); }
                if (amzPvaList(f, 'archived_extra_skus').length) { parts.push('Archived: ' + amzPvaList(f, 'archived_extra_skus').join(', ')); }
                if (amzPvaList(f, 'skipped_skus').length) { parts.push('Not required (Coming / NRL / INV ≤ 1, not counted in x/y): ' + amzPvaList(f, 'skipped_skus').join(', ')); }
                return type.toUpperCase() + (parts.length ? ' — ' + parts.join(' | ') : ' siblings OK');
            }
            function amzPvaCellHtml(type, f) {
                if (!f || f.ad_status == null || !f.ad_label || f.ad_label === '—') { return '<span class="amz-pva-na">--</span>'; }
                var status = f.ad_status;
                var missing = parseInt(f.missing, 10) || 0;
                var extra = parseInt(f.extra, 10) || 0;
                var archivedExtra = parseInt(f.archived_extra, 10) || 0;
                var cls = 'amz-pva-missing';
                var main = amzPvaEsc(f.ad_label);
                if (status === 'ok') { cls = 'amz-pva-added'; main = '<i class="fas fa-check"></i> ' + main; }
                else if (status === 'extra' && missing === 0) { cls = 'amz-pva-extra'; }
                else if (status === 'archived_extra' && missing === 0 && extra === 0) { cls = 'amz-pva-archived'; }
                else if (status === 'over' && missing === 0 && extra === 0 && archivedExtra === 0) { cls = 'amz-pva-over'; }
                var lines = '';
                if (amzPvaList(f, 'missing_skus').length) { lines += '<span class="amz-pva-skus amz-pva-skus--missing">Missing: ' + amzPvaEsc(amzPvaList(f, 'missing_skus').join(', ')) + '</span>'; }
                if (amzPvaList(f, 'over_skus').length) { lines += '<span class="amz-pva-skus amz-pva-skus--over">Over: ' + amzPvaEsc(amzPvaList(f, 'over_skus').join(', ')) + '</span>'; }
                if (amzPvaList(f, 'extra_skus').length) { lines += '<span class="amz-pva-skus amz-pva-skus--extra">Extra: ' + amzPvaEsc(amzPvaList(f, 'extra_skus').join(', ')) + '</span>'; }
                if (amzPvaList(f, 'archived_extra_skus').length) { lines += '<span class="amz-pva-skus amz-pva-skus--archived">Archived: ' + amzPvaEsc(amzPvaList(f, 'archived_extra_skus').join(', ')) + '</span>'; }
                if (amzPvaList(f, 'skipped_skus').length) { lines += '<span class="amz-pva-skus amz-pva-skus--skipped">Not required: ' + amzPvaEsc(amzPvaList(f, 'skipped_skus').join(', ')) + '</span>'; }
                return '<span class="amz-pva-wrap" title="' + amzPvaEsc(amzPvaHover(type, f)) + '"><span class="' + cls + '">' + main + '</span>' + lines + '</span>';
            }
            // Cell content for a parent + type ('kw' | 'pt'); shows "…" until the summary has loaded.
            function amzPvaCell(parent, type) {
                if (!parent) { return '<span class="amz-pva-na">--</span>'; }
                if (amzPvaMap === null) { return '<span class="amz-pva-na">…</span>'; }
                var entry = amzPvaMap[amzPvaNorm(parent)];
                return amzPvaCellHtml(type, entry ? entry[type] : null);
            }

            // Campaign rows named "PARENT <parent> KW" / "PARENT <parent> PT" show that parent's Parent Vs Ads SKU result for the same type.
            function amzPvaColumn() {
                return {
                    title: 'Parent Vs Ads SKU',
                    field: '_pva',
                    headerTooltip: 'For PARENT … KW / PT campaigns: the Amazon Ads variation check. Every child SKU of the parent that needs ads is in this campaign (2/2 = all present). Hover a value for the SKU lists.',
                    hozAlign: 'center', headerHozAlign: 'center',
                    headerSort: false, download: false,
                    minWidth: 130, widthGrow: 0,
                    formatter: function (cell) {
                        var m = String((cell.getData() || {}).campaignName || '').match(/^PARENT\s+(.+?)\s+(KW|PT)\.?\s*$/i);
                        if (!m) { return '<span class="amz-pva-na">--</span>'; }
                        return amzPvaCell(m[1], m[2].toLowerCase());
                    }
                };
            }

            // NAR (No Ads Run): switch ON = ads never run on this campaign (paused now, and no rule, activate-ready
            // job, or enable button turns it back on until the switch is turned off). SP and SB campaigns only.
            function amzNarChannel(row) {
                var t = String((row && row.ad_type) || '').toUpperCase();
                if (t.indexOf('BRAND') !== -1) return 'sb';
                if (t.indexOf('DISPLAY') !== -1) return '';
                if (activeRawSourceKey === 'sb_reports') return 'sb';
                return 'sp';
            }
            function amzNarColumn() {
                return {
                    title: 'NAR',
                    field: 'nar',
                    headerTooltip: 'No Ads Run. Switch ON: ads never run on this campaign. It is paused now, and no rule, auto-activate job or enable button turns it back on until you switch it off.',
                    hozAlign: 'center', headerHozAlign: 'center',
                    headerSort: false, download: true,
                    accessorDownload: function (value) { return Number(value) === 1 ? 'ON' : ''; },
                    minWidth: 52, widthGrow: 0,
                    formatter: function (cell) {
                        var row = cell.getRow().getData() || {};
                        if (!row.campaign_id || !amzNarChannel(row)) return '<span class="text-muted">—</span>';
                        var on = Number(cell.getValue()) === 1;
                        return '<div class="form-check form-switch m-0 d-flex justify-content-center">'
                            + '<input class="form-check-input amz-nar-switch" type="checkbox" role="switch"' + (on ? ' checked' : '')
                            + ' title="' + (on ? 'NAR ON — ads do not run. Click to switch off.' : 'NAR off. Click to stop ads from ever running on this campaign.') + '"'
                            + ' aria-label="NAR"></div>';
                    },
                    cellClick: function (e, cell) {
                        var input = e.target && e.target.classList && e.target.classList.contains('amz-nar-switch') ? e.target : null;
                        if (!input) return;
                        var row = cell.getRow().getData() || {};
                        var channel = amzNarChannel(row);
                        var want = input.checked;
                        if (want && !window.confirm('Switch NAR ON for "' + (row.campaignName || row.campaign_id) + '"?\n\nThe campaign is paused now and ads will not run on it under any condition until NAR is switched off.')) {
                            input.checked = false;
                            return;
                        }
                        input.disabled = true;
                        fetch(amzNarUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify({
                                campaign_id: String(row.campaign_id),
                                channel: channel,
                                on: want ? 1 : 0,
                                campaign_name: row.campaignName != null ? String(row.campaignName) : ''
                            })
                        }).then(function (res) {
                            return res.json().then(function (body) { return { ok: res.ok, body: body || {} }; });
                        }).then(function (out) {
                            if (!out.ok || !out.body.ok) throw new Error(out.body.message || 'NAR was not saved.');
                            var patch = { nar: want ? 1 : 0 };
                            if (want) patch.campaignStatus = 'PAUSED';
                            cell.getRow().update(patch);
                            if (out.body.message) amzShowPushResult(want ? 'NAR ON' : 'NAR OFF', out.body.message, 'success');
                        }).catch(function (err) {
                            input.checked = !want;
                            input.disabled = false;
                            amzShowPushResult('NAR not changed', String((err && err.message) || err), 'error');
                        });
                    }
                };
            }

            function amzBuildColumns(source) {
                var cols = (rawSources[source] && rawSources[source].columns) ? rawSources[source].columns : [];
                var defs = [{
                    title: '', field: '__sel', formatter: 'rowSelection', titleFormatter: 'rowSelection',
                    headerSort: false, hozAlign: 'center', headerHozAlign: 'center', width: 40, minWidth: 40,
                    frozen: true
                }];
                cols.forEach(function (c) {
                    var col = { field: c, title: c, hozAlign: 'center', headerHozAlign: 'center', minWidth: 56, widthGrow: 0 };
                    col.headerSort = NON_ORDERABLE_COLUMNS.indexOf(c) === -1;
                    if (NUMERIC_SORT_DESC.indexOf(c) !== -1) col.headerSortStartingDir = 'desc';
                    if (HIDDEN_COLUMNS.indexOf(c) !== -1) col.visible = false;
                    amzApplyColFormat(col, c);
                    defs.push(col);
                });
                defs.push({
                    title: '',
                    field: '__task',
                    width: 44,
                    minWidth: 44,
                    hozAlign: 'center',
                    headerHozAlign: 'center',
                    headerSort: false,
                    cssClass: 'amz-task-cell',
                    formatter: function () {
                        return '<button type="button" class="amz-task-btn" title="Assign Task" aria-label="Assign Task">TM</button>';
                    },
                    cellClick: openAmzTaskFromCell,
                });
                // Tabulator left-freeze stops at the first unfrozen column, so pin
                // the checkbox and any hidden columns through campaignName.
                var nameIdx = -1;
                for (var fi = 0; fi < defs.length; fi++) {
                    if (defs[fi].field === 'campaignName') { nameIdx = fi; break; }
                }
                if (nameIdx !== -1) {
                    for (var fj = 0; fj <= nameIdx; fj++) defs[fj].frozen = true;
                    defs.splice(nameIdx + 1, 0, {
                        title: 'Inv Alert',
                        field: 'invAlert',
                        visible: false,
                        download: true,
                        headerSort: false,
                        accessorDownload: function (value, data) {
                            return amzCampaignLowInvN(data) === null ? '' : '!';
                        }
                    });
                    defs.splice(nameIdx + 2, 0, amzPvaColumn());
                }
                var againIdx = -1;
                for (var ak = 0; ak < defs.length; ak++) {
                    if (defs[ak].field === 'activeAgain') { againIdx = ak; break; }
                }
                if (againIdx !== -1 && againIdx !== defs.length - 1) {
                    defs.push(defs.splice(againIdx, 1)[0]);
                }
                // NAR (No Ads Run) switch, right after Stat. SP / SB campaigns only (not the SD or keyword views).
                if (source === 'all_reports' || source === 'sp_reports' || source === 'sb_reports') {
                    var statIdx = -1;
                    for (var si = 0; si < defs.length; si++) {
                        if (defs[si].field === 'campaignStatus') { statIdx = si; break; }
                    }
                    if (statIdx !== -1) defs.splice(statIdx + 1, 0, amzNarColumn());
                }
                // Auto-fit: every column is exactly as wide as its widest value (or header), with no
                // leftover side space. Drop the fixed widths / grow factors set per column above;
                // the checkbox and task columns keep their small fixed size.
                defs.forEach(function (d) {
                    if (d.field === '__sel' || d.field === '__task') return;
                    delete d.width;
                    d.widthGrow = 0;
                    d.minWidth = d.field === 'campaignName' ? 120 : 44;
                });
                return defs;
            }

            // ---- filter payload ----
            function amzSearchQueryVal() {
                var el = document.getElementById('amz-filter-search');
                if (!el) return '';
                var v = String(el.value || '').replace(/\s+/g, ' ').trim();
                return v.length > 100 ? v.slice(0, 100) : v;
            }
            var amzSyncFilters = { bgt: '', bid: '' };
            var amzSyncHeaderCounts = {
                bgt: { green: 0, yellow: 0, red: 0 },
                bid: { green: 0, yellow: 0, red: 0 }
            };
            function amzSourceHasColumn(field) {
                var cols = (rawSources[activeRawSourceKey] && rawSources[activeRawSourceKey].columns) ? rawSources[activeRawSourceKey].columns : [];
                return cols.indexOf(field) !== -1;
            }
            function amzSyncDotHtml(color, tip) {
                var c = color === 'green' || color === 'red' ? color : 'yellow';
                return '<span class="amz-sync-dot is-' + c + '" title="' + amzEsc(tip || '') + '"></span>';
            }
            function amzShownBidMatches(row) {
                var live = parseFloat(row && row.last_sbid);
                var want = parseFloat(row && row.sbid);
                return isFinite(live) && live > 0 && isFinite(want) && want > 0 && Math.round(live * 100) === Math.round(want * 100);
            }
            function amzShownBudgetMatches(row) {
                var live = parseFloat(row && row.bgt);
                var want = Math.max(0, parseFloat(row && row.sbgt)); // negative SBGT total = pause ($0)
                return isFinite(live) && isFinite(want) && Math.abs(live - want) <= 0.015;
            }
            function amzShownBudgetDiffers(row) {
                var live = parseFloat(row && row.bgt);
                var want = Math.max(0, parseFloat(row && row.sbgt)); // negative SBGT total = pause ($0)
                return isFinite(live) && isFinite(want) && Math.abs(live - want) > 0.015;
            }
            function amzFmtMoneyWithSync(cell, field, historyKind) {
                var row = cell.getRow ? cell.getRow().getData() : {};
                var color = (row && row[field + '_sync_color']) ? String(row[field + '_sync_color']) : 'yellow';
                var tip = (row && row[field + '_sync_tip'])
                    ? String(row[field + '_sync_tip'])
                    : (field === 'bid'
                        ? 'Pending — BID has not been pulled from Amazon and verified yet'
                        : 'Pending — BGT has not been pulled from Amazon and verified yet');
                var valueHtml = field === 'bid' ? fmtSbid(cell) : fmtDashNumberRaw(cell);
                var historyHtml = historyKind === 'lbid' ? amzMoneyHistoryDotButton(row, 'lbid', 'Lbid') : '';
                return '<span class="amz-sync-cell">' + amzSyncDotHtml(color, tip) + valueHtml + historyHtml + '</span>';
            }
            function amzSyncBadgeHtml(color, count, field, active) {
                var label = color === 'green' ? 'Updated' : (color === 'red' ? 'Not updated' : 'Pending');
                var tip = label + ' ' + (field === 'bid' ? 'BID' : 'Lbgt') + ' rows — click to filter, click again to clear';
                return '<button type="button" class="amz-sync-badge is-' + color + (active === color ? ' is-active' : '') + '"'
                    + ' data-sync-field="' + field + '" data-sync-color="' + color + '"'
                    + ' title="' + amzEsc(tip) + '" aria-pressed="' + (active === color ? 'true' : 'false') + '">'
                    + '<span class="amz-sync-dot is-' + color + '"></span>' + (Number(count) || 0)
                    + '</button>';
            }
            function amzNormalizeSyncCounts(raw) {
                return {
                    green: Number(raw && raw.green) || 0,
                    yellow: Number(raw && raw.yellow) || 0,
                    red: Number(raw && raw.red) || 0
                };
            }
            function amzPaintSyncHeaders() {
                document.querySelectorAll('.amz-ads-all .amz-sync-head-badges').forEach(function (el) {
                    var field = el.getAttribute('data-sync-field') === 'bid' ? 'bid' : 'bgt';
                    var counts = amzSyncHeaderCounts[field] || { green: 0, yellow: 0, red: 0 };
                    var active = amzSyncFilters[field] || '';
                    el.innerHTML = amzSyncBadgeHtml('green', counts.green, field, active)
                        + amzSyncBadgeHtml('yellow', counts.yellow, field, active)
                        + amzSyncBadgeHtml('red', counts.red, field, active);
                });
            }
            function amzApplyServerSyncCounts(json) {
                amzSyncHeaderCounts.bgt = amzNormalizeSyncCounts(json && json.bgt_sync_counts);
                amzSyncHeaderCounts.bid = amzNormalizeSyncCounts(json && json.bid_sync_counts);
                amzPaintSyncHeaders();
            }
            function amzToggleSyncFilter(field, color) {
                field = field === 'bid' ? 'bid' : 'bgt';
                color = color === 'green' || color === 'red' || color === 'yellow' ? color : '';
                amzSyncFilters[field] = (amzSyncFilters[field] === color) ? '' : color;
                amzPaintSyncHeaders();
                amzReloadGridForFilters();
            }
            (function () {
                var btn = document.getElementById('amzAcosFlagBtn');
                if (!btn) return;
                btn.addEventListener('click', function () {
                    amzAcosFlagOn = !amzAcosFlagOn;
                    amzPaintAcosFlagBtn();
                    amzReloadGridForFilters();
                });
            })();
            function amzClearSyncFilters() {
                amzSyncFilters.bgt = '';
                amzSyncFilters.bid = '';
                amzPaintSyncHeaders();
            }
            function amzColorFromStatus(status) {
                var s = String(status || '').toLowerCase();
                if (s === 'synced') return 'green';
                if (s === 'failed') return 'red';
                return 'yellow';
            }
            function amzMarkChunkPending(chunkRows) {
                if (!table || !chunkRows || !chunkRows.length) return;
                var want = {};
                chunkRows.forEach(function (r) {
                    if (r && r.campaign_id != null) want[String(r.campaign_id)] = r;
                });
                (table.getRows() || []).forEach(function (row) {
                    var d = row.getData ? row.getData() : null;
                    if (!d) return;
                    var src = want[String(d.campaign_id || '')];
                    if (!src) return;
                    var patch = {};
                    if (src.sbgt != null) {
                        if (amzShownBudgetMatches(d)) {
                            patch.bgt_sync_color = 'green';
                            patch.bgt_sync_status = 'synced';
                            patch.bgt_sync_tip = 'Updated — Lbgt matches SBGT';
                            patch.bgt_sync_reason = 'already_matched';
                        } else {
                            patch.bgt_sync_color = 'yellow';
                            patch.bgt_sync_status = 'pending';
                            patch.bgt_sync_tip = 'Pending — Pulling live Amazon BGT for verification against SBGT $'
                                + Number(src.sbgt).toFixed(2);
                        }
                    }
                    if (src.sbid != null) {
                        if (amzShownBidMatches(d)) {
                            patch.bid_sync_color = 'green';
                            patch.bid_sync_status = 'synced';
                            patch.bid_sync_tip = 'Updated — Lbid matches SBID';
                        } else {
                            patch.bid_sync_color = 'yellow';
                            patch.bid_sync_status = 'pending';
                            patch.bid_sync_tip = 'Pending — Pulling live Amazon BID for verification against SBID $'
                                + Number(src.sbid).toFixed(2);
                        }
                    }
                    if (Object.keys(patch).length) {
                        var pendingView = {};
                        Object.keys(d).forEach(function (k) { pendingView[k] = d[k]; });
                        Object.keys(patch).forEach(function (k) { pendingView[k] = patch[k]; });
                        patch.pushAlert = amzPushAlertText(pendingView);
                        patch.sbgtAlert = amzSbgtAlertText(pendingView);
                        row.update(patch);
                    }
                });
            }
            function amzPatchRowsFromLiveSync(results) {
                if (!table || !results || !results.length) return;
                var byCid = {};
                results.forEach(function (r) {
                    if (r && r.campaign_id != null) byCid[String(r.campaign_id)] = r;
                });
                (table.getRows() || []).forEach(function (row) {
                    var d = row.getData ? row.getData() : null;
                    if (!d) return;
                    var r = byCid[String(d.campaign_id || '')];
                    if (!r || !r.fields) return;
                    var patch = {};
                    if (r.fields.bgt) {
                        if (r.fields.bgt.status === 'synced' && r.fields.bgt.verified_live != null) {
                            patch.bgt = r.fields.bgt.verified_live;
                        }
                        var bgtView = {};
                        Object.keys(d).forEach(function (k) { bgtView[k] = d[k]; });
                        Object.keys(patch).forEach(function (k) { bgtView[k] = patch[k]; });
                        var bgtFailed = String(r.fields.bgt.status || '') === 'failed';
                        if (!bgtFailed && amzShownBudgetMatches(bgtView)) {
                            patch.bgt_sync_color = 'green';
                            patch.bgt_sync_status = 'synced';
                            patch.bgt_sync_reason = 'already_matched';
                            patch.bgt_sync_tip = 'Updated — Lbgt matches SBGT';
                        } else if (String(r.fields.bgt.reason || '') !== 'concurrent_sync' && String(r.fields.bgt.status || '') !== 'in_progress') {
                            patch.bgt_sync_color = r.fields.bgt.sync_color || amzColorFromStatus(r.fields.bgt.status);
                            patch.bgt_sync_tip = r.fields.bgt.sync_tip || '';
                            patch.bgt_sync_status = r.fields.bgt.status || '';
                            patch.bgt_sync_reason = r.fields.bgt.reason || '';
                            if (patch.bgt_sync_color === 'green' && amzShownBudgetDiffers(bgtView)) {
                                patch.bgt_sync_color = 'yellow';
                                patch.bgt_sync_status = 'pending';
                                patch.bgt_sync_reason = 'sbgt_differs';
                                patch.bgt_sync_tip = 'Pending — saved SBGT $' + Number(bgtView.sbgt).toFixed(2)
                                    + ' does not match live BGT $' + Number(bgtView.bgt).toFixed(2);
                            }
                        }
                        if (patch.bgt_sync_reason === 'paused_zero_sbgt') patch.campaignStatus = 'PAUSED';
                    }
                    if (r.fields.bid) {
                        var bidFailed = String(r.fields.bid.status || '') === 'failed';
                        if (!bidFailed && amzShownBidMatches(d)) {
                            patch.bid_sync_color = 'green';
                            patch.bid_sync_status = 'synced';
                            patch.bid_sync_tip = String(r.fields.bid.status || '') === 'synced' && r.fields.bid.sync_tip
                                ? r.fields.bid.sync_tip
                                : 'Updated — Lbid matches SBID';
                        } else if (String(r.fields.bid.reason || '') !== 'concurrent_sync' && String(r.fields.bid.status || '') !== 'in_progress') {
                            patch.bid_sync_color = r.fields.bid.sync_color || amzColorFromStatus(r.fields.bid.status);
                            patch.bid_sync_tip = r.fields.bid.sync_tip || '';
                            patch.bid_sync_status = r.fields.bid.status || '';
                        }
                        patch.bid_sync_reason = r.fields.bid.reason || '';
                        if (r.fields.bid.status === 'synced' && r.fields.bid.verified_live != null) {
                            patch.last_sbid = r.fields.bid.verified_live;
                        }
                        var bidView = {};
                        Object.keys(d).forEach(function (k) { bidView[k] = d[k]; });
                        Object.keys(patch).forEach(function (k) { bidView[k] = patch[k]; });
                        if (!bidFailed && patch.bid_sync_color === 'green' && !amzShownBidMatches(bidView)) {
                            patch.bid_sync_color = 'yellow';
                            patch.bid_sync_status = 'pending';
                            patch.bid_sync_reason = 'sbid_differs';
                            patch.bid_sync_tip = 'Pending — saved SBID $' + Number(bidView.sbid).toFixed(2)
                                + ' does not match live BID $' + Number(bidView.last_sbid).toFixed(2);
                        }
                    }
                    var next = {};
                    Object.keys(d).forEach(function (k) { next[k] = d[k]; });
                    Object.keys(patch).forEach(function (k) { next[k] = patch[k]; });
                    patch.pushAlert = amzPushAlertText(next);
                    patch.sbgtAlert = amzSbgtAlertText(next);
                    if (Object.keys(patch).length) row.update(patch);
                });
            }
            function amzStatFilterParts() {
                var root = document.getElementById('amazonAdsFilterCampaignStatus');
                if (!root) return null;
                return {
                    root: root,
                    all: root.querySelector('[data-stat-all]'),
                    boxes: Array.prototype.slice.call(root.querySelectorAll('input[data-stat]'))
                };
            }
            function amzSyncStatFilterLabel() {
                var s = amzStatFilterParts();
                var btn = document.getElementById('amazonAdsFilterCampaignStatusBtn');
                if (!s) return;
                if (s.all) s.all.closest('label').classList.toggle('is-on', s.all.checked);
                s.boxes.forEach(function (b) {
                    var lab = b.closest('label');
                    if (lab) lab.classList.toggle('is-on', b.checked);
                });
                if (!btn) return;
                var on = s.boxes.filter(function (b) { return b.checked; });
                if (s.all && s.all.checked) btn.textContent = 'All';
                else if (!on.length) btn.textContent = 'None';
                else btn.textContent = on.map(function (b) { return b.getAttribute('data-label') || b.value; }).join(', ');
            }
            function amzStatFilterValue() {
                var s = amzStatFilterParts();
                if (!s) return 'ENABLED';
                if (s.all && s.all.checked) return '';
                var vals = s.boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
                return vals.length ? vals.join(',') : '__none__';
            }
            function amzResetStatFilter() {
                var s = amzStatFilterParts();
                if (!s) return;
                if (s.all) s.all.checked = false;
                s.boxes.forEach(function (b) { b.checked = b.value === 'ENABLED'; });
                amzSyncStatFilterLabel();
            }
            function amzEnsureStatIncludesPaused() {
                var s = amzStatFilterParts();
                if (!s || (s.all && s.all.checked)) return;
                var paused = s.boxes.filter(function (b) { return b.value === 'PAUSED'; })[0];
                if (paused && !paused.checked) {
                    paused.checked = true;
                    if (s.all) s.all.checked = s.boxes.every(function (b) { return b.checked; });
                    amzSyncStatFilterLabel();
                }
            }
            var amzAcosFlagOn = false;
            function amzPaintAcosFlagBtn() {
                var b = document.getElementById('amzAcosFlagBtn');
                if (!b) return;
                b.classList.toggle('is-active', amzAcosFlagOn);
                b.setAttribute('aria-pressed', amzAcosFlagOn ? 'true' : 'false');
            }
            function amzFilterPayload() {
                var g = function (id) { var e = document.getElementById(id); return e ? (e.value || '') : ''; };
                return {
                    date_from: g('amazonAdsFilterDateFrom'),
                    date_to: g('amazonAdsFilterDateTo'),
                    summary_report_range: g('amazonAdsFilterSummaryRange'),
                    filter_u7: g('amazonAdsFilterU7'),
                    filter_u2: g('amazonAdsFilterU2'),
                    filter_u1: g('amazonAdsFilterU1'),
                    filter_campaign_status: amzStatFilterValue(),
                    filter_targets: g('amazonAdsFilterTargets'),
                    filter_inv: g('amazonAdsFilterInv'),
                    filter_acos: g('amazonAdsFilterAcos'),
                    filter_ads_cvr: g('amazonAdsFilterAdsCvr'),
                    filter_views_min: g('amazonAdsFilterViewsMin'),
                    filter_views_max: g('amazonAdsFilterViewsMax'),
                    filter_spend_min: g('amazonAdsFilterSpendMin'),
                    filter_spend_max: g('amazonAdsFilterSpendMax'),
                    filter_acos_gpft: amzAcosFlagOn ? '1' : '',
                    want_acos_gpft_count: '1',
                    filter_bgt_sync: amzSyncFilters.bgt || '',
                    filter_bid_sync: amzSyncFilters.bid || ''
                };
            }

            // ---- badges ----
            function amzSetText(id, txt) { var e = document.getElementById(id); if (e) e.textContent = txt; }
            var amzDistinctCampaignCount = null;
            function amzUpdateBadges(json) {
                var camp = (json && typeof json.distinctCampaignCount === 'number' && isFinite(json.distinctCampaignCount)) ? json.distinctCampaignCount : null;
                if (camp !== null) amzDistinctCampaignCount = camp;
                amzSetText('amazonAdsCampaignBadgeValue', camp === null ? '0' : Number(camp).toLocaleString('en-US'));
                var flagCnt = (json && typeof json.acosGpftFlagCount === 'number' && isFinite(json.acosGpftFlagCount)) ? json.acosGpftFlagCount : null;
                if (flagCnt !== null || !(json && json.draw)) amzSetText('amzAcosFlagCount', flagCnt === null ? '0' : Number(flagCnt).toLocaleString('en-US'));
                amzPaintKpiBlocks(json || {});
                amzRefreshYesterdayBadgeTones();
            }
            // ---- Summary cards (Yesterday / L30 / Projected / Utilized Y / Utilized L7) ----
            // Amazon data only: existing Spend / Sales / ACOS totals + payload.kpiBlocks raw sums. BGT = campaignBudgetAmount of the
            // latest L1 / L7 / L30 row per campaign; UTIL = spend ÷ (BGT × days); AVG BID = spend ÷ clicks; CVR = sold ÷ clicks.
            var AMZ_KPI_KIND = {
                bgt: { fmt: function (v) { return '$' + Math.round(v).toLocaleString('en-US'); }, lower: false },
                bgt_total: { fmt: function (v) { return '$' + Math.round(v).toLocaleString('en-US'); }, lower: false },
                util: { fmt: function (v) { return v.toFixed(1) + '%'; }, lower: false },
                bid: { fmt: function (v) { return '$' + v.toFixed(2); }, lower: true },
                cvr: { fmt: function (v) { return v.toFixed(2) + '%'; }, lower: false },
                acos: { fmt: function (v) { return Math.round(v) + '%'; }, lower: true },
                tacos: { fmt: function (v) { return Math.round(v) + '%'; }, lower: true },
                clicks: { fmt: function (v) { return Math.round(v).toLocaleString('en-US'); }, lower: false },
                sold: { fmt: function (v) { return Math.round(v).toLocaleString('en-US'); }, lower: false },
                sales: { fmt: function (v) { return '$' + Math.round(v).toLocaleString('en-US'); }, lower: false },
                spend: { fmt: function (v) { return '$' + Math.round(v).toLocaleString('en-US'); }, lower: false }
            };
            function amzNum(v) { return (typeof v === 'number' && isFinite(v)) ? v : null; }
            function amzWindowKpis(w, days, acosPct, totalSales) {
                var o = {};
                if (!w) return o;
                var bud = amzNum(w.budget), sp = amzNum(w.spend), cl = amzNum(w.clicks), so = amzNum(w.sold);
                o.bgt = bud;
                o.util = (bud !== null && bud > 0 && sp !== null) ? sp / (bud * days) * 100 : null;
                o.bid = (sp !== null && cl !== null && cl > 0) ? sp / cl : null;
                o.cvr = (so !== null && cl !== null && cl > 0) ? so / cl * 100 : null;
                o.acos = amzNum(acosPct);
                // TACOS% = ad spend ÷ store-wide TOTAL sales × 100 (ACOS uses ads sales; TACOS must not).
                var ts = amzNum(totalSales);
                o.tacos = (sp !== null && ts !== null && ts > 0) ? sp / ts * 100 : null;
                o.clicks = cl; o.sold = so; o.sales = amzNum(w.sales); o.spend = sp;
                return o;
            }
            function amzPaintKpiBlocks(json) {
                var b = json.kpiBlocks || null;
                var vals = {};
                var cmp = {};
                var base = {};
                if (b) {
                    var tsb = json.kpiTotalSales || {};
                    var y = amzWindowKpis(b.y, 1, json.yesterdayAcosPercent, tsb.y);
                    var l30 = amzWindowKpis(b.l30, 30, json.overallAcosPercent, tsb.l30);
                    var l7 = amzWindowKpis(b.l7, 7, json.projectedAcosPercent, tsb.l7);
                    l7.bgt_total = l7.bgt === null ? null : l7.bgt * 7;
                    var p = l7;
                    // Projected volume tiles = L7 ÷ 7 × 30 (same formula as the existing projected spend / sales).
                    var proj = function (v) { return v === null ? null : v / 7 * 30; };
                    var pv = {
                        bgt: p.bgt, util: p.util, bid: p.bid, cvr: p.cvr, acos: p.acos, tacos: p.tacos,
                        clicks: proj(p.clicks), sold: proj(p.sold),
                        sales: amzNum(json.projectedSales), spend: amzNum(json.projectedSpend),
                        bgt_total: p.bgt === null ? null : p.bgt * 30
                    };
                    l30.bgt_total = l30.bgt === null ? null : l30.bgt * 30;
                    Object.keys(y).forEach(function (k) { vals['y_' + k] = y[k]; });
                    Object.keys(l7).forEach(function (k) { vals['l7_' + k] = l7[k]; });
                    Object.keys(l30).forEach(function (k) { vals['l30_' + k] = l30[k]; });
                    Object.keys(pv).forEach(function (k) { vals['p_' + k] = pv[k]; });
                    // Yesterday and Projected vs L30: better = green, otherwise red (one day vs the L30 per-day average for volume tiles).
                    Object.keys(vals).forEach(function (key) {
                        if (key.indexOf('l30_') === 0 || key.indexOf('l7_') === 0) return;
                        var kind = key.replace(/^(y|p)_/, '');
                        var cur = vals[key];
                        var ref = l30[kind];
                        if (key.charAt(0) === 'y' && /^(clicks|sold|sales|spend)$/.test(kind) && ref !== null && ref !== undefined) ref = ref / 30;
                        if (cur === null || cur === undefined || ref === null || ref === undefined) return;
                        var lower = AMZ_KPI_KIND[kind].lower;
                        cmp[key] = (lower ? cur < ref - 1e-9 : cur > ref + 1e-9) ? 'better' : 'worse';
                        base[key] = ref;
                    });
                }
                document.querySelectorAll('#amzSummaryCards .amz-kpi-tile[data-kpi]').forEach(function (el) {
                    var key = el.getAttribute('data-kpi');
                    var kind = key.replace(/^(y|p|l7|l30)_/, '');
                    var v = vals[key];
                    var valEl = el.querySelector('.amz-kpi-val');
                    if (valEl) valEl.textContent = (v === null || v === undefined || !AMZ_KPI_KIND[kind]) ? '—' : AMZ_KPI_KIND[kind].fmt(v);
                    el.classList.remove('amz-cmp-better', 'amz-cmp-worse');
                    if (el.dataset.tip === undefined) el.dataset.tip = el.getAttribute('title') || '';
                    var tip = el.dataset.tip;
                    if (cmp[key]) {
                        el.classList.add(cmp[key] === 'better' ? 'amz-cmp-better' : 'amz-cmp-worse');
                        var refLbl = (key.charAt(0) === 'y' && /_(clicks|sold|sales|spend)$/.test(key)) ? 'L30 daily avg' : 'L30';
                        tip += ' · ' + (cmp[key] === 'better' ? 'Better' : 'Worse') + ' than ' + refLbl + ' (' + AMZ_KPI_KIND[kind].fmt(base[key]) + ').';
                    }
                    el.setAttribute('title', tip);
                });
                // ACTIVE = ENABLED campaigns / campaigns matching the filters.
                var act = b && b.active ? b.active : null;
                var actTotal = act ? amzNum(act.total) : null;
                var actOn = act ? amzNum(act.enabled) : null;
                amzSetText('amzKpiActiveValue', (actOn !== null && actTotal !== null) ? (actOn.toLocaleString('en-US') + ' / ' + actTotal.toLocaleString('en-US')) : '—');
                amzSetText('amzKpiActivePct', (actOn !== null && actTotal) ? (Math.round(actOn / actTotal * 100) + '%') : '');
                // Utilized Y (U1%) / Utilized L7 (U7%).
                ['u1', 'u7'].forEach(function (id) {
                    var u = b ? b[id] : null;
                    var total = u ? (amzNum(u.total) || 0) : 0;
                    ['66_99', 'lt66', 'gt99'].forEach(function (band) {
                        var c = u ? (amzNum(u[band]) || 0) : 0;
                        amzSetText('amzUtil_' + id + '_' + band, c.toLocaleString('en-US'));
                        amzSetText('amzUtil_' + id + '_' + band + '_pct', (total > 0 ? Math.round(c / total * 100) : 0) + '%');
                    });
                    amzSetText('amzUtil_' + id + '_total', total.toLocaleString('en-US'));
                    var avg = (u && amzNum(u.bd) > 0) ? (u.spend / u.bd * 100) : null;
                    amzSetText('amzUtil_' + id + '_avg', 'avg ' + (avg === null ? '0' : Math.round(avg)) + '%');
                    var tile = document.getElementById('amzUtil_' + id + '_totalTile');
                    if (tile) {
                        var nNa = u ? (amzNum(u.na) || 0) : 0;
                        if (tile.dataset.tip === undefined) tile.dataset.tip = tile.getAttribute('title') || '';
                        tile.setAttribute('title', tile.dataset.tip + (nNa > 0 ? ' ' + nNa + ' campaign(s) have no budget / no data (n/a) and are not in any band.' : ''));
                    }
                });
            }
            // ---- History dots on every summary tile: trend of the latest day vs the day before (daily history from the Amazon reports) ----
            // green = up, red = down, yellow = same, grey = no prior day. Lower-is-better (AVG BID, ACOS%) and the red util band are inverted.
            // The three original Yesterday dots (Spend / Sales / ACOS) keep their own tones and history.
            var AMZ_KPI_EPS = { bgt: 0.5, bgt_total: 0.5, clicks: 0.5, sold: 0.5, sales: 0.5, spend: 0.5, util: 0.05, bid: 0.005, cvr: 0.05, acos: 0.05, tacos: 0.05 };
            var AMZ_KPI_OLD_DOTS = { y_spend: 1, y_sales: 1, y_acos: 1 };
            function amzKpiKind(key) { return key.replace(/^(y|p|l7|l30)_/, ''); }
            function amzKpiUtilKey(key) { return /^u[17]_/.test(key); }
            function amzKpiFmt(key, v) {
                if (amzKpiUtilKey(key)) return /_avg$/.test(key) ? v.toFixed(1) + '%' : Math.round(v).toLocaleString('en-US');
                return AMZ_KPI_KIND[amzKpiKind(key)].fmt(v);
            }
            function amzKpiTrend(key, cur, prev) {
                if (!isFinite(cur) || !isFinite(prev)) return 'none';
                var util = amzKpiUtilKey(key);
                var eps = util ? (/_avg$/.test(key) ? 0.05 : 0.5) : AMZ_KPI_EPS[amzKpiKind(key)];
                var invert = util ? /_red$/.test(key) : AMZ_KPI_KIND[amzKpiKind(key)].lower;
                var diff = cur - prev;
                var cls = diff > eps ? 'up' : (diff < -eps ? 'down' : 'flat');
                if (invert && cls === 'up') cls = 'down';
                else if (invert && cls === 'down') cls = 'up';
                return cls;
            }
            function amzPaintKpiDots(values, prev) {
                document.querySelectorAll('#amzSummaryCards .amz-badge-history-dot[data-kpi]').forEach(function (dot) {
                    var key = dot.getAttribute('data-kpi');
                    if (AMZ_KPI_OLD_DOTS[key]) return;
                    var cur = values && values[key] != null ? Number(values[key]) : NaN;
                    var old = prev && prev[key] != null ? Number(prev[key]) : NaN;
                    var cls = amzKpiTrend(key, cur, old);
                    amzPaintYesterdayBadgeTone(dot.id, cls);
                    var word = cls === 'up' ? 'Up' : (cls === 'down' ? 'Down' : (cls === 'flat' ? 'Same' : ''));
                    dot.title = word
                        ? (word + ' vs prior day (daily history). Click for history.')
                        : 'Click for history (no prior day yet)';
                });
            }
            function amzLoadKpiDots(req) {
                var src = activeRawSourceKey || 'all_reports';
                if (src !== 'all_reports' && src !== 'sp_reports' && src !== 'sb_reports') return;
                var params = new URLSearchParams();
                var filters = {};
                try { filters = amzFilterPayload(); } catch (e) { filters = {}; }
                Object.keys(filters).forEach(function (k) {
                    if (filters[k] != null) params.set(k, String(filters[k]));
                });
                try { params.set('search', amzSearchQueryVal() || ''); } catch (e2) {}
                params.set('metric', 'tones');
                params.set('days', '2');
                params.set('source', src);
                fetch(kpiBadgeHistoryUrl + '?' + params.toString(), {
                    method: 'GET',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (r) { return r.json(); }).then(function (body) {
                    if (req !== amzYesterdayToneReq) return;
                    amzPaintKpiDots(body && body.values, body && body.prev);
                }).catch(function () {});
            }
            var amzYesterdayToneReq = 0;
            function amzPaintYesterdayBadgeTone(id, tone) {
                var el = document.getElementById(id);
                if (!el) return;
                el.classList.remove('is-up', 'is-down', 'is-flat', 'is-none');
                // The Y SPEND / Y SALES / Y ACOS endpoint returns 'gray' for "unchanged or no prior day" (same as the chart line); keep it gray, not yellow.
                var map = { green: 'is-up', up: 'is-up', red: 'is-down', down: 'is-down', flat: 'is-flat', gray: 'is-none', grey: 'is-none', none: 'is-none' };
                el.classList.add(map[tone] || 'is-none');
            }
            function amzRefreshYesterdayBadgeTones() {
                var req = ++amzYesterdayToneReq;
                amzLoadKpiDots(req);
                var src = activeRawSourceKey || 'all_reports';
                if (src !== 'all_reports' && src !== 'sp_reports' && src !== 'sb_reports') {
                    amzPaintYesterdayBadgeTone('amazonAdsYesterdaySpendBadgeDot', 'none');
                    amzPaintYesterdayBadgeTone('amazonAdsYesterdaySalesBadgeDot', 'none');
                    amzPaintYesterdayBadgeTone('amazonAdsYesterdayAcosBadgeDot', 'none');
                    amzPaintKpiDots(null, null);
                    return;
                }
                var params = new URLSearchParams();
                var filters = {};
                try { filters = amzFilterPayload(); } catch (e) { filters = {}; }
                Object.keys(filters).forEach(function (k) {
                    if (filters[k] != null) params.set(k, String(filters[k]));
                });
                try { params.set('search', amzSearchQueryVal() || ''); } catch (e2) {}
                params.set('metric', 'tones');
                params.set('days', '2');
                params.set('source', src);
                fetch(yesterdayBadgeHistoryUrl + '?' + params.toString(), {
                    method: 'GET',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (r) { return r.json(); }).then(function (body) {
                    if (req !== amzYesterdayToneReq) return;
                    var tones = (body && body.tones) || {};
                    amzPaintYesterdayBadgeTone('amazonAdsYesterdaySpendBadgeDot', tones.yspend);
                    amzPaintYesterdayBadgeTone('amazonAdsYesterdaySalesBadgeDot', tones.ysales);
                    amzPaintYesterdayBadgeTone('amazonAdsYesterdayAcosBadgeDot', tones.yacos);
                }).catch(function () {});
            }
            function amzClearBadges() { amzUpdateBadges({}); }

            function amzUpdateTotalBadge(n) {
                var el = document.getElementById('amz-raw-total');
                if (el) el.textContent = 'Total: ' + (isFinite(n) ? Number(n).toLocaleString() : '—');
            }
            function amzUpdatePageInfoBadge() {
                var el = document.getElementById('amz-raw-page-info');
                if (!el || !table) return;
                try { el.textContent = 'Page: ' + table.getPage() + ' / ' + table.getPageMax(); }
                catch (e) { el.textContent = 'Page: —'; }
            }
            function amzUpdateSourceLabel() {
                var el = document.getElementById('amz-raw-source-label');
                if (!el) return;
                var tbl = (rawSources[activeRawSourceKey] && rawSources[activeRawSourceKey].table) ? rawSources[activeRawSourceKey].table : activeRawSourceKey;
                el.textContent = tbl;
            }
            function amzRefreshUiSoon() {
                setTimeout(function () { amzUpdatePageInfoBadge(); }, 0);
            }

            // ---- AJAX bridge: translate Tabulator remote params -> DataTables protocol ----
            var amzAjaxAbort = null;
            // Opening, paging, sorting and filtering are served from the server's short-lived cache. Anything that changes
            // data (a rule save, a push, the Refresh button) asks for a rebuild once instead.
            var amzForceFreshNext = false;
            function amzSetDataFresh() {
                amzForceFreshNext = true;
                return table.setData();
            }
            function amzGridBody(source, size, page, sorters) {
                var cols = (rawSources[source] && rawSources[source].columns) ? rawSources[source].columns : [];
                var body = new URLSearchParams();
                body.set('draw', String(++amzDrawCounter));
                body.set('start', String((page - 1) * size));
                body.set('length', String(size));
                body.set('search[value]', amzSearchQueryVal());
                body.set('search[regex]', 'false');
                sorters = sorters || [];
                if (sorters.length) {
                    var idx = cols.indexOf(sorters[0].field);
                    if (idx < 0) idx = 0;
                    body.set('order[0][column]', String(idx));
                    body.set('order[0][dir]', sorters[0].dir === 'asc' ? 'asc' : 'desc');
                } else if (cols.indexOf('ySpend') !== -1) {
                    body.set('order[0][column]', String(cols.indexOf('ySpend')));
                    body.set('order[0][dir]', 'desc');
                }
                var f = amzFilterPayload();
                Object.keys(f).forEach(function (k) { body.set(k, f[k]); });
                return body;
            }
            function amzAjaxRequestFunc(url, config, params) {
                var source = activeRawSourceKey || 'all_reports';
                var size = parseInt(params.size, 10) || 100;
                var page = parseInt(params.page, 10) || 1;
                var body = amzGridBody(source, size, page, params.sort || []);
                body.set('_token', csrfToken);
                if (amzForceFreshNext) { body.set('fresh', '1'); amzForceFreshNext = false; }
                if (amzAjaxAbort) {
                    try { amzAjaxAbort.abort(); } catch (e) {}
                }
                amzAjaxAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null;
                return fetch(dataUrlTemplate + encodeURIComponent(source), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                    },
                    credentials: 'same-origin',
                    body: body.toString(),
                    signal: amzAjaxAbort ? amzAjaxAbort.signal : undefined
                }).then(function (res) { return res.json(); }).catch(function (err) {
                    if (err && err.name === 'AbortError') {
                        var aborted = new Error('aborted');
                        aborted.name = 'AbortError';
                        throw aborted;
                    }
                    throw err;
                });
            }

            table = new Tabulator('#amz-ads-raw-table', {
                columns: amzBuildColumns('all_reports'),
                ajaxURL: dataUrlTemplate + 'all_reports',
                ajaxRequestFunc: amzAjaxRequestFunc,
                height: false,
                layout: 'fitData',
                layoutColumnsOnNewData: true,
                pagination: true,
                paginationMode: 'remote',
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 250, 500, 1000],
                paginationCounter: 'rows',
                paginationButtonCount: 10,
                paginationInitialPage: 1,
                sortMode: 'remote',
                initialSort: [{ column: 'ySpend', dir: 'desc' }],
                headerSortClickElement: 'icon',
                placeholder: 'No rows for this source.',
                selectableRows: true,
                ajaxResponse: function (url, params, response) {
                    if (!response || typeof response !== 'object') {
                        amzUpdateTotalBadge(0);
                        amzClearBadges();
                        amzApplyServerSyncCounts({});
                        return { last_page: 1, data: [] };
                    }
                    var size = parseInt(params.size, 10) || 100;
                    var filtered = Number(response.recordsFiltered);
                    if (!isFinite(filtered) || filtered < 0) filtered = 0;
                    var lastPage = Math.max(1, Math.ceil(filtered / size));
                    amzUpdateBadges(response);
                    amzApplyServerSyncCounts(response);
                    amzUpdateTotalBadge(filtered);
                    amzRefreshUiSoon();
                    amzRefreshU7PieDebounced();
                    var rows = Array.isArray(response.data) ? response.data : [];
                    return { last_page: lastPage, data: amzApplyAcosDrivenBgt(rows) };
                }
            });

            table.on('pageLoaded', amzRefreshUiSoon);
            // Audit dots: fetch the stored audit state for the campaigns now on the grid.
            table.on('dataLoaded', amzAuditLoadStatuses);
            // Parent Vs Ads SKU (Amazon Ads variation check): load once, then repaint the column.
            table.on('dataLoaded', function () {
                if (amzPvaMap !== null) { return; }
                amzPvaLoad(false, function () {
                    // Only the "PARENT … KW/PT" rows show this column's data; repainting every row is wasted work.
                    table.getRows().forEach(function (r) {
                        try {
                            if (/^PARENT\s/i.test(String((r.getData() || {}).campaignName || ''))) r.reformat();
                        } catch (e) {}
                    });
                });
            });
            var amzBgtGridPaintTimer = null;
            table.on('dataLoaded', function () {
                // The grid has just reported its campaign count: repaint the budget badge and rule counts against it.
                if (amzBgtGridPaintTimer) clearTimeout(amzBgtGridPaintTimer);
                amzBgtGridPaintTimer = setTimeout(function () {
                    amzBgtGridPaintTimer = null;
                    if (typeof amzBgtPaintSum === 'function') amzBgtPaintSum();
                }, 300);
                amzRefreshUiSoon();
                if (typeof amzAutoPushPullOn === 'function' && amzAutoPushPullOn()) amzAutoPushChangedSbgt();
            });
            table.on('dataLoadError', function (error) {
                if (error && (error.name === 'AbortError' || String(error.message || error).indexOf('abort') !== -1)) {
                    return;
                }
                console.error('amazon-ads raw data load error', error);
                amzUpdateTotalBadge(NaN);
            });

            // ---- Background refresh: update the cells that are on screen, no page reload, no spinner ----
            // The server keeps the answer ready (scheduler warms it every 2 minutes). This only changes cells whose value
            // moved, and only while the tab is visible and nothing is being edited or pushed.
            var amzBgRefreshBusy = false;
            var amzBgRefreshLast = Date.now();
            function amzBackgroundRefresh() {
                if (!table || amzBgRefreshBusy || document.hidden) return;
                if (typeof amzBgtRulesModalOpen === 'function' && amzBgtRulesModalOpen()) return;
                if (typeof amzSbgtAutoPushBusy !== 'undefined' && amzSbgtAutoPushBusy) return;
                var source = activeRawSourceKey || 'all_reports';
                if (source !== 'all_reports' && source !== 'sp_reports' && source !== 'sb_reports') return;
                var page, size, sorters = [];
                try { page = table.getPage(); size = table.getPageSize(); } catch (e) { return; }
                if (!page || !size) return;
                try { sorters = (table.getSorters() || []).map(function (s) { return { field: s.field, dir: s.dir }; }); } catch (e2) {}
                var sig = source + '|' + page + '|' + size + '|' + JSON.stringify(sorters) + '|' + amzSearchQueryVal() + '|' + JSON.stringify(amzFilterPayload());
                var body = amzGridBody(source, size, page, sorters);
                body.set('_token', csrfToken);
                amzBgRefreshBusy = true;
                fetch(dataUrlTemplate + encodeURIComponent(source), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                    },
                    credentials: 'same-origin',
                    body: body.toString()
                }).then(function (res) { return res.json(); }).then(function (json) {
                    amzBgRefreshLast = Date.now();
                    if (!json || !Array.isArray(json.data)) return;
                    // The user paged, sorted or filtered while this was loading: the normal load already handled it.
                    var now = (activeRawSourceKey || 'all_reports') + '|' + table.getPage() + '|' + table.getPageSize() + '|' + JSON.stringify((table.getSorters() || []).map(function (s) { return { field: s.field, dir: s.dir }; })) + '|' + amzSearchQueryVal() + '|' + JSON.stringify(amzFilterPayload());
                    if (now !== sig) return;
                    var rows = amzApplyAcosDrivenBgt(json.data);
                    var byCampaign = {};
                    rows.forEach(function (r) { if (r && r.campaign_id != null) byCampaign[String(r.campaign_id)] = r; });
                    var shown = table.getRows();
                    // A different set of campaigns on this page (new rank order): leave it to the next real load.
                    var missing = shown.some(function (row) { var d = row.getData(); return d && d.campaign_id != null && !byCampaign[String(d.campaign_id)]; });
                    if (missing) return;
                    amzUpdateBadges(json);
                    amzApplyServerSyncCounts(json);
                    var filtered = Number(json.recordsFiltered);
                    if (isFinite(filtered)) amzUpdateTotalBadge(filtered);
                    shown.forEach(function (row) {
                        var d = row.getData();
                        var nd = d && d.campaign_id != null ? byCampaign[String(d.campaign_id)] : null;
                        if (!nd) return;
                        var changed = {};
                        var any = false;
                        Object.keys(nd).forEach(function (k) {
                            if (JSON.stringify(nd[k]) !== JSON.stringify(d[k])) { changed[k] = nd[k]; any = true; }
                        });
                        if (any) { try { row.update(changed); } catch (e3) {} }
                    });
                    if (typeof amzBgtPaintSum === 'function') amzBgtPaintSum();
                }).catch(function () {}).finally(function () { amzBgRefreshBusy = false; });
            }
            setInterval(amzBackgroundRefresh, 120000);
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden && Date.now() - amzBgRefreshLast > 120000) amzBackgroundRefresh();
            });

            var AMZ_COL_VIS_URL = @json(url('/tabulator-column-visibility'));
            var AMZ_COL_VIS_CHANNEL = 'amazon_ads_all';
            var AMZ_COL_CAT_STORAGE = 'amazon_ads_all_col_cats_v1';
            var AMZ_COL_CAT_KEYS = ['basic', 'price', 'ads', 'other'];
            var AMZ_COL_CAT_LABELS = { basic: 'Basic', price: 'Price', ads: 'Ads', other: 'Other' };
            var amzColVisMap = {};

            function amzSkipColVisField(field) {
                if (!field || String(field).indexOf('__') === 0) return true;
                return HIDDEN_COLUMNS.indexOf(field) !== -1;
            }

            function amzColVisTitle(def) {
                var field = def && def.field ? String(def.field) : '';
                var raw = (def && def.title != null) ? def.title : field;
                var t = String(raw).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
                return t || field;
            }

            function amzClassifyColumn(field, title) {
                var f = String(field || '');
                var t = String(title || field || '').toLowerCase();
                if (f === 'ltoCvr' || f === 'cvrTrend') return 'price';
                if (/^(cost|ACOS|yAcos|Cvr|clicks|impressions|Prchase|purchases30d|sales|sales30d|L7spend|L2spend|L1spend|L1cost|L1clicks|projectedSpend|projectedSales|ySpend|ySales|U7%|U2%|U1%|CPC3|CPCAvg|CPC2|costPerClick|sbidHistory|sbgtHistory)$/i.test(f)
                    || /\b(acos|cvr|click|impr|sold|spend|spl30|cpc|sales|u7|u2|u1)\b/i.test(t)) {
                    return 'ads';
                }
                if (/^(Inv|INV|ovl30|dil|price|reviews|pageCvr|viewsL30|viewsL7)$/i.test(f)
                    || /\b(inv|dil|price|review|view|page cvr)\b/i.test(t)) {
                    return 'price';
                }
                if (/^(campaignName|campaignStatus|ruleStatus|activeAgain|matchType|state)$/i.test(f)
                    || /\b(campaign|stat|rule|match|active again)\b/i.test(t)) {
                    return 'basic';
                }
                return 'other';
            }

            function amzSaveColumnVisibility() {
                if (!table) return;
                var visibility = Object.assign({}, amzColVisMap);
                table.getColumns().forEach(function (col) {
                    var field = col.getField();
                    if (amzSkipColVisField(field)) return;
                    visibility[field] = col.isVisible();
                });
                amzColVisMap = visibility;
                fetch(AMZ_COL_VIS_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ channel: AMZ_COL_VIS_CHANNEL, visibility: visibility }),
                }).catch(function (err) { console.error('Error saving column visibility:', err); });
            }

            function amzApplyColumnVisibility(map) {
                if (!table || !map || typeof map !== 'object') return;
                if (map.clicks === false) map.clicks = true;
                table.getColumns().forEach(function (col) {
                    var field = col.getField();
                    if (amzSkipColVisField(field) || !Object.prototype.hasOwnProperty.call(map, field)) return;
                    if (map[field]) col.show();
                    else col.hide();
                });
            }

            function amzLoadColumnVisibility() {
                return fetch(AMZ_COL_VIS_URL + '?channel=' + encodeURIComponent(AMZ_COL_VIS_CHANNEL), {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                })
                    .then(function (res) { return res.json(); })
                    .then(function (saved) {
                        amzColVisMap = (saved && typeof saved === 'object' && !Array.isArray(saved)) ? saved : {};
                        amzApplyColumnVisibility(amzColVisMap);
                        return amzColVisMap;
                    })
                    .catch(function (err) {
                        console.error('Error loading column visibility:', err);
                        return amzColVisMap;
                    });
            }

            // Columns box: shared dynamic box (add / rename / delete headers, search, drag, Save & Close).
            // The four built-in headers keep their names; headers you add are kept in this browser.
            @include('partials.tabulator-column-box-js')

            // Keep the header choices the old box saved in this browser.
            try {
                if (!localStorage.getItem('tcb_' + AMZ_COL_VIS_CHANNEL + '_cats')) {
                    var amzOldCats = localStorage.getItem('amazon_ads_all_col_cats_v1');
                    if (amzOldCats) localStorage.setItem('tcb_' + AMZ_COL_VIS_CHANNEL + '_cats', amzOldCats);
                }
            } catch (e) { /* storage blocked */ }

            var amzColVisSaveTimer = null;
            var amzColumnBox = createTabulatorColumnBox({
                getTable: function () { return table; },
                menuId: 'column-dropdown-menu',
                toggleId: 'columnVisibilityDropdown',
                channel: AMZ_COL_VIS_CHANNEL,
                storageKey: AMZ_COL_VIS_CHANNEL,
                baseGroups: AMZ_COL_CAT_KEYS.map(function (k) { return { key: k, label: AMZ_COL_CAT_LABELS[k] }; }),
                classify: amzClassifyColumn,
                isExcluded: amzSkipColVisField,
                showEmptyGroups: true,
                noOrder: true,
                onVisibilityChange: function () {
                    clearTimeout(amzColVisSaveTimer);
                    amzColVisSaveTimer = setTimeout(amzSaveColumnVisibility, 300);
                },
                saveVisibilityNow: function () {
                    clearTimeout(amzColVisSaveTimer);
                    amzSaveColumnVisibility();
                }
            });

            function amzBuildColumnDropdown() { amzColumnBox.build(); }

            function amzRefreshColumnBox() {
                return amzLoadColumnVisibility().then(function () {
                    amzBuildColumnDropdown();
                });
            }

            amzRefreshColumnBox();

            var amzResizeTimer = null;
            window.addEventListener('resize', function () {
                if (!table) return;
                clearTimeout(amzResizeTimer);
                amzResizeTimer = setTimeout(function () {
                    try { table.redraw(true); } catch (e) {}
                }, 150);
            });

            // ---- reload / source switching ----
            function amzReloadGrid() {
                if (!table) return;
                Promise.resolve(table.setData()).catch(function () {});
            }
            function amzReloadGridForFilters() {
                if (!table) return;
                var p = 1;
                try { p = table.getPage(); } catch (e) {}
                if (p && p !== 1) { table.setPage(1); } else { table.setData(); }
                amzRefreshU7PieDebounced();
            }

            function amzSetDatesToLatestForSource(sourceKey) {
                var d = amazonAdsDefaultReportDates[sourceKey];
                var fromEl = document.getElementById('amazonAdsFilterDateFrom');
                var toEl = document.getElementById('amazonAdsFilterDateTo');
                if (!fromEl || !toEl) return;
                if (d && typeof d === 'string') { fromEl.value = d; toEl.value = d; }
                else { fromEl.value = ''; toEl.value = ''; }
            }

            function amzUpdatePushButtons() {
                var sbidBtn = document.getElementById('amazonAdsPushSbidBtn');
                var ok = activeRawSourceKey === 'sp_reports' || activeRawSourceKey === 'sb_reports' || activeRawSourceKey === 'all_reports';
                if (sbidBtn) {
                    sbidBtn.disabled = !ok;
                    sbidBtn.title = ok
                        ? 'Pulls live Amazon bid, compares to SBID, pushes only if different, then verifies.'
                        : 'Switch to All / SP / SB reports to sync SBID';
                }
                var bgtBtn = document.getElementById('amazonAdsPushBgtBtn');
                if (bgtBtn) {
                    bgtBtn.disabled = !ok;
                    bgtBtn.title = ok
                        ? 'Manual BGT Push: pulls live Amazon budget, compares to SBGT, pushes only if different, then verifies.'
                        : 'Switch to All / SP / SB reports to push BGT';
                }
            }
            function amzUpdatePieButton() {
                var btn = document.getElementById('amazonAdsU7PieOpenBtn');
                if (!btn) return;
                var ok = PIE_SOURCES.indexOf(activeRawSourceKey) !== -1;
                btn.disabled = !ok;
                btn.title = ok ? 'Row counts by U7% band (U7 filter ignored).' : 'U7% mix is available for SP / SB / SD reports only';
            }

            function amzSyncInvFilterVisibility() {
                var wrap = document.getElementById('amazonAdsFilterInvWrap');
                if (!wrap) return;
                var cols = (rawSources[activeRawSourceKey] && rawSources[activeRawSourceKey].columns) ? rawSources[activeRawSourceKey].columns : [];
                wrap.style.display = cols.indexOf('Inv') === -1 ? 'none' : '';
            }
            function amzSwitchSource(sourceKey) {
                if (!sourceKey || !rawSources[sourceKey]) sourceKey = 'all_reports';
                activeRawSourceKey = sourceKey;
                amzSyncInvFilterVisibility();
                amzSetDatesToLatestForSource(sourceKey);
                amzClearBadges();
                amzUpdatePushButtons();
                amzUpdatePieButton();
                amzUpdateSourceLabel();
                if (table) {
                    table.setColumns(amzBuildColumns(sourceKey));
                    amzApplyColumnVisibility(amzColVisMap);
                    amzBuildColumnDropdown();
                    var srcCols = (rawSources[sourceKey] && rawSources[sourceKey].columns) ? rawSources[sourceKey].columns : [];
                    if (srcCols.indexOf('ySpend') === -1) {
                        try { table.clearSort(); } catch (e) {}
                    }
                    Promise.resolve(table.setData()).catch(function () {});
                }
            }

            var reportTypeEl = document.getElementById('amazonAdsFilterReportType');
            if (reportTypeEl) {
                reportTypeEl.addEventListener('change', function () { amzSwitchSource(this.value); });
            }

            // Auto-reload filters
            ['amazonAdsFilterSummaryRange', 'amazonAdsFilterU7', 'amazonAdsFilterU2', 'amazonAdsFilterU1', 'amazonAdsFilterInv', 'amazonAdsFilterTargets', 'amazonAdsFilterAcos', 'amazonAdsFilterAdsCvr'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.addEventListener('change', function () {
                    if (id === 'amazonAdsFilterAcos') amzTintAcosFilterSelect();
                    if (id === 'amazonAdsFilterAdsCvr') amzTintAdsCvrFilterSelect();
                    amzReloadGridForFilters();
                });
            });
            // Views / Spend range inputs: reload when a value is committed (Enter or leaving the box).
            ['amazonAdsFilterViewsMin', 'amazonAdsFilterViewsMax', 'amazonAdsFilterSpendMin', 'amazonAdsFilterSpendMax'].forEach(function (id) {
                var el = document.getElementById(id);
                if (!el) return;
                el.addEventListener('change', amzReloadGridForFilters);
                el.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') { e.preventDefault(); amzReloadGridForFilters(); }
                });
            });
            var statFilterEl = document.getElementById('amazonAdsFilterCampaignStatus');
            if (statFilterEl) {
                statFilterEl.addEventListener('change', function (e) {
                    var t = e.target;
                    if (!t || t.type !== 'checkbox') return;
                    var s = amzStatFilterParts();
                    if (!s) return;
                    if (t.hasAttribute('data-stat-all')) {
                        s.boxes.forEach(function (b) { b.checked = t.checked; });
                    } else if (s.all) {
                        s.all.checked = s.boxes.every(function (b) { return b.checked; });
                    }
                    amzSyncStatFilterLabel();
                    amzReloadGridForFilters();
                });
                amzSyncStatFilterLabel();
            }
            // Apply / Clear (dates need Apply)
            var applyBtn = document.getElementById('amazonAdsFilterApply');
            if (applyBtn) applyBtn.addEventListener('click', amzReloadGridForFilters);
            var clearBtn = document.getElementById('amazonAdsFilterClear');
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    ['amazonAdsFilterSummaryRange', 'amazonAdsFilterU7', 'amazonAdsFilterU2', 'amazonAdsFilterU1', 'amazonAdsFilterInv', 'amazonAdsFilterTargets', 'amazonAdsFilterAcos', 'amazonAdsFilterAdsCvr'].forEach(function (id) {
                        // Inv goes back to its default "> 0"; every other filter goes back to All.
                        var el = document.getElementById(id); if (el) el.value = (id === 'amazonAdsFilterInv' ? 'gt' : '');
                    });
                    ['amazonAdsFilterViewsMin', 'amazonAdsFilterViewsMax', 'amazonAdsFilterSpendMin', 'amazonAdsFilterSpendMax'].forEach(function (id) {
                        var el = document.getElementById(id); if (el) el.value = '';
                    });
                    amzResetStatFilter();
                    amzSetDatesToLatestForSource(activeRawSourceKey);
                    var s = document.getElementById('amz-filter-search'); if (s) s.value = '';
                    amzTintAcosFilterSelect();
                    amzTintAdsCvrFilterSelect();
                    amzClearSyncFilters();
                    amzAcosFlagOn = false;
                    amzPaintAcosFlagBtn();
                    amzReloadGridForFilters();
                });
            }

            // Search box (debounced)
            var searchEl = document.getElementById('amz-filter-search');
            if (searchEl) {
                var searchTimer = null;
                var lastSearch = amzSearchQueryVal();
                var schedule = function (immediate) {
                    if (searchTimer) { clearTimeout(searchTimer); searchTimer = null; }
                    var run = function () {
                        var v = amzSearchQueryVal();
                        if (v === lastSearch) return;
                        lastSearch = v;
                        amzReloadGridForFilters();
                    };
                    if (immediate) run(); else searchTimer = setTimeout(run, 500);
                };
                searchEl.addEventListener('input', function () { schedule(false); });
                searchEl.addEventListener('search', function () { schedule(true); });
                searchEl.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); schedule(true); } });
            }

            document.getElementById('amz-raw-refresh').addEventListener('click', function () {
                Promise.resolve(amzSetDataFresh()).finally(amzRefreshUiSoon);
            });
            document.querySelector('.amz-ads-all').addEventListener('click', function (e) {
                var btn = e.target && e.target.closest ? e.target.closest('.amz-sync-badge') : null;
                if (!btn || !this.contains(btn)) return;
                e.preventDefault();
                e.stopPropagation();
                amzToggleSyncFilter(btn.getAttribute('data-sync-field'), btn.getAttribute('data-sync-color'));
            }, true);
            amzPaintSyncHeaders();
            // ---- Excel export: every row matching the filters (not just the page on screen), same visible columns,
            // order, header titles and header colours as the table, cell text as the table shows it. ----
            var amzExcelBusy = false;
            function amzLoadScriptOnce(src) {
                return new Promise(function (resolve, reject) {
                    var existing = document.querySelector('script[data-amz-src="' + src + '"]');
                    if (existing && existing.getAttribute('data-loaded') === '1') { resolve(); return; }
                    var s = existing || document.createElement('script');
                    s.addEventListener('load', function () { s.setAttribute('data-loaded', '1'); resolve(); });
                    s.addEventListener('error', function () { reject(new Error('Could not load ' + src)); });
                    if (!existing) {
                        s.src = src;
                        s.async = true;
                        s.setAttribute('data-amz-src', src);
                        document.head.appendChild(s);
                    }
                });
            }
            function amzEnsureExcelJs() {
                if (window.ExcelJS) return Promise.resolve();
                return amzLoadScriptOnce('https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js')
                    .catch(function () { return amzLoadScriptOnce('https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js'); })
                    .then(function () { if (!window.ExcelJS) throw new Error('Excel library did not load.'); });
            }
            function amzCssColorToArgb(css) {
                var m = String(css || '').match(/rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s/]+([\d.]+))?\s*\)/i);
                if (m) {
                    if (m[4] !== undefined && parseFloat(m[4]) === 0) return null; // transparent
                    return 'FF' + [m[1], m[2], m[3]].map(function (n) { return ('0' + parseInt(n, 10).toString(16)).slice(-2); }).join('').toUpperCase();
                }
                var h = String(css || '').trim().match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
                if (h) {
                    var x = h[1].length === 3 ? h[1].replace(/(.)/g, '$1$1') : h[1];
                    return 'FF' + x.toUpperCase();
                }
                return null;
            }
            function amzHtmlToText(html) {
                var s = String(html == null ? '' : html);
                if (s.indexOf('<') === -1 && s.indexOf('&') === -1) return s.trim();
                var tmp = document.createElement('div');
                tmp.innerHTML = s;
                tmp.querySelectorAll('button, script, style').forEach(function (n) { if (!n.textContent.trim()) n.remove(); });
                return String(tmp.textContent || '').replace(/\s+/g, ' ').trim();
            }
            function amzExcelCellValue(text) {
                if (typeof text !== 'string') return text;
                if (/^-?\d{1,15}(\.\d+)?$/.test(text) && !/^-?0\d/.test(text)) return parseFloat(text);
                return text;
            }
            function amzExportColumns() {
                var out = [];
                // Hidden-but-available columns are exported too (js/tabulator-download-all-columns.js).
                var allowedCols = window.tabDownloadColumns ? window.tabDownloadColumns(table) : null;
                table.getColumns().forEach(function (col) {
                    var def = col.getDefinition();
                    if (!def || def.field === '__sel' || def.field === '__task' || !def.field) return;
                    if (!col.isVisible() && !(allowedCols && allowedCols.indexOf(col) !== -1)) return;
                    var el = col.getElement();
                    var titleEl = el ? el.querySelector('.tabulator-col-title') : null;
                    var title = String(def.title || '').trim();
                    if (!title && titleEl) title = String(titleEl.textContent || '').trim();
                    if (!title) title = def.field;
                    var cs = el ? window.getComputedStyle(el) : null;
                    var ts = titleEl ? window.getComputedStyle(titleEl) : null;
                    out.push({
                        audit: def.field === 'audit' ? 'summary' : (AMZ_AUDIT_ASPECT_BY_FIELD[def.field] ? 'aspect' : null),
                        fixedWidth: def.field === 'audit' ? 70 : (AMZ_AUDIT_ASPECT_BY_FIELD[def.field] ? 45 : 0),
                        col: col, def: def, field: def.field, title: title,
                        bg: (cs && amzCssColorToArgb(cs.backgroundColor)) || 'FFDBEAFE',
                        fg: (ts && amzCssColorToArgb(ts.color)) || 'FF1E293B'
                    });
                });
                return out;
            }
            function amzExportFetchAllRows(onProgress) {
                var source = activeRawSourceKey || 'all_reports';
                var sorters = table.getSorters().map(function (s) { return { field: s.field, dir: s.dir }; });
                var size = 500;
                var rows = [];
                function nextPage(page) {
                    var body = amzGridBody(source, size, page, sorters);
                    body.set('_token', csrfToken);
                    return fetch(dataUrlTemplate + encodeURIComponent(source), {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                        },
                        credentials: 'same-origin',
                        body: body.toString()
                    }).then(function (res) {
                        if (!res.ok) throw new Error('Server error ' + res.status + ' while loading page ' + page);
                        return res.json();
                    }).then(function (json) {
                        var data = Array.isArray(json && json.data) ? json.data : [];
                        var total = Number(json && json.recordsFiltered) || 0;
                        rows = rows.concat(data);
                        if (onProgress) onProgress(rows.length, total);
                        if (!data.length || rows.length >= total || page >= 400) return rows;
                        return nextPage(page + 1);
                    });
                }
                return nextPage(1).then(function (all) { return amzApplyAcosDrivenBgt(all); });
            }
            // ---- Audit dot data (the report modal) for the Excel export ----
            var amzExportAuditMap = {};
            var AMZ_AUDIT_EXPORT_FILL = { ok: 'FF16A34A', low: 'FFEAB308', medium: 'FFF97316', high: 'FFDC2626', failed: 'FF111827', none: 'FFCBD5E1' };
            function amzExportFetchAudits(rows) {
                var ids = [];
                var seen = {};
                rows.forEach(function (d) {
                    var cid = d && d.campaign_id != null ? String(d.campaign_id).trim() : '';
                    if (cid !== '' && !seen[cid]) { seen[cid] = true; ids.push(cid); }
                });
                amzExportAuditMap = {};
                var chunks = [];
                for (var i = 0; i < ids.length; i += 200) chunks.push(ids.slice(i, i + 200));
                function next(k) {
                    if (k >= chunks.length) return Promise.resolve();
                    amzAuditToast('Excel: loading audit reports ' + Math.min((k + 1) * 200, ids.length) + ' / ' + ids.length + '...', true);
                    return fetch(campaignAuditReportsUrl, {
                        method: 'POST', credentials: 'same-origin', headers: amzAuditHeaders(), body: JSON.stringify({ ids: chunks[k] })
                    }).then(function (res) { return res.json(); }).then(function (json) {
                        var map = (json && json.reports) || {};
                        Object.keys(map).forEach(function (cid) { amzExportAuditMap[cid] = map[cid]; });
                        return next(k + 1);
                    });
                }
                return next(0);
            }
            function amzExportAuditLevel(entry) {
                if (!entry) return 'none';
                var st = entry.status || {};
                if (st.status === 'failed') return 'failed';
                if (st.status === 'running') return 'none';
                var rep = entry.report || {};
                return AMZ_AUDIT_SEVERITY_LABEL[rep.severity] ? rep.severity : (AMZ_AUDIT_SEVERITY_LABEL[st.severity] ? st.severity : 'medium');
            }
            // Same content as the modal opened from the dot, as plain text.
            function amzExportAuditReportText(entry) {
                if (!entry) return '';
                var st = entry.status || {};
                if (st.status === 'failed') return 'Audit failed: ' + (st.error || 'Unknown error.');
                if (st.status === 'running') return 'Audit running...';
                var rep = entry.report || {};
                var sev = amzExportAuditLevel(entry);
                var lines = [AMZ_AUDIT_SEVERITY_LABEL[sev] || sev];
                if (rep.verdict) lines.push(rep.verdict);
                var reasons = Array.isArray(rep.reasons) ? rep.reasons : [];
                if (reasons.length) {
                    lines.push('', 'POSSIBLE REASONS FOR NOT ENOUGH CLICKS');
                    reasons.forEach(function (r, i) {
                        var cat = r.category && AMZ_AUDIT_ASPECTS[r.category] ? ' [' + AMZ_AUDIT_ASPECTS[r.category].name + ']' : '';
                        lines.push((i + 1) + '. [' + String(r.impact || 'medium').toUpperCase() + ']' + cat + ' ' + (r.title || ''));
                        if (r.evidence) lines.push('   Data: ' + r.evidence);
                        if (r.fix) lines.push('   Fix: ' + r.fix);
                    });
                }
                var steps = Array.isArray(rep.next_steps) ? rep.next_steps : [];
                if (steps.length) {
                    lines.push('', 'NEXT STEPS');
                    steps.forEach(function (x) { lines.push('- ' + x); });
                }
                var signals = Array.isArray(entry.signals) ? entry.signals : [];
                if (signals.length) {
                    lines.push('', 'NUMBERS THE AI WAS GIVEN');
                    signals.forEach(function (x) { lines.push('- ' + x); });
                }
                var when = st.at ? new Date(st.at).toLocaleString() : '';
                var foot = (when ? 'Audited ' + when : '') + (entry.provider ? ' \u00B7 ' + entry.provider : '') + (entry.requested_by ? ' \u00B7 by ' + entry.requested_by : '');
                if (foot) lines.push('', foot);
                return lines.join('\n');
            }
            // The audit dot columns carry what the modal shows when the dot is clicked, in the same cell.
            function amzExportAuditAspectText(entry, aspect) {
                var rep = entry && entry.report ? entry.report : {};
                var name = AMZ_AUDIT_ASPECTS[aspect].name;
                var reasons = (Array.isArray(rep.reasons) ? rep.reasons : []).filter(function (r) { return r && r.category === aspect; });
                var lines = [];
                if (!reasons.length) {
                    lines.push('No ' + name.toLowerCase() + ' issue was found in this audit.');
                } else {
                    lines.push('ISSUES AND SOLUTIONS');
                    reasons.forEach(function (r, i) {
                        lines.push((i + 1) + '. [' + String(r.impact || 'medium').toUpperCase() + '] ' + (r.title || ''));
                        if (r.evidence) lines.push('   Data: ' + r.evidence);
                        if (r.fix) lines.push('   Fix: ' + r.fix);
                    });
                }
                var st = entry && entry.status ? entry.status : {};
                var when = st.at ? new Date(st.at).toLocaleString() : '';
                if (when) lines.push('', 'Audited ' + when);
                return lines.join('\n');
            }
            function amzExportAuditCell(colInfo, data) {
                var cid = data && data.campaign_id != null ? String(data.campaign_id).trim() : '';
                var entry = cid !== '' ? amzExportAuditMap[cid] : null;
                var result = { value: '', bg: null, font: null, rich: null };
                if (cid === '') return result;
                var level = amzExportAuditLevel(entry);
                var st = entry && entry.status ? entry.status : {};
                var head;
                var body = '';
                if (colInfo.audit === 'summary') {
                    if (level === 'none') head = st.status === 'running' ? 'Running' : 'Not audited';
                    else if (level === 'failed') { head = 'Audit failed'; body = amzExportAuditReportText(entry).replace(/^Audit failed:\s*/, ''); }
                    else {
                        head = AMZ_AUDIT_SEVERITY_LABEL[level] || level;
                        body = amzExportAuditReportText(entry).split('\n').slice(1).join('\n');
                    }
                } else {
                    var aspect = AMZ_AUDIT_ASPECT_BY_FIELD[colInfo.field];
                    var aspects = st.aspects || null;
                    if (level === 'failed') { head = 'Audit failed'; body = st.error || ''; }
                    else if (level === 'none' || !aspects) { level = 'none'; head = 'Not audited'; }
                    else {
                        level = aspects[aspect] || 'ok';
                        head = AMZ_AUDIT_ASPECTS[aspect].name + ': ' + (AMZ_AUDIT_ASPECT_LEVEL_LABEL[level] || level);
                        body = amzExportAuditAspectText(entry, aspect);
                    }
                }
                var color = AMZ_AUDIT_EXPORT_FILL[level] || 'FF1F2937';
                if (level === 'none') color = 'FF6B7280';
                var base = { name: 'Calibri', size: 11, color: { argb: 'FF1F2937' } };
                var runs = [{ text: '\u25CF ' + head, font: { name: 'Calibri', size: 11, bold: true, color: { argb: color } } }];
                if (body !== '') runs.push({ text: '\n' + body, font: base });
                result.value = '\u25CF ' + head + (body !== '' ? '\n' + body : '');
                if (runs.length > 1) result.rich = runs;
                else result.font = runs[0].font;
                return result;
            }
            // Off-screen copy of a grid cell inside #amz-ads-raw-wrap, so the page's own CSS decides every colour.
            var amzExportHost = null;
            var amzExportCellEl = null;
            var amzExportSigCache = {};
            function amzExportEnsureHost() {
                if (amzExportHost) return;
                var wrap = document.getElementById('amz-ads-raw-wrap') || document.body;
                amzExportHost = document.createElement('div');
                amzExportHost.className = 'tabulator';
                amzExportHost.style.cssText = 'position:absolute;left:-99999px;top:0;visibility:hidden;width:420px;height:auto;overflow:visible;';
                var row = document.createElement('div');
                row.className = 'tabulator-row';
                row.style.cssText = 'position:relative;height:auto;';
                amzExportCellEl = document.createElement('div');
                amzExportCellEl.className = 'tabulator-cell';
                row.appendChild(amzExportCellEl);
                amzExportHost.appendChild(row);
                wrap.appendChild(amzExportHost);
                amzExportSigCache = {};
            }
            function amzExportDropHost() {
                if (amzExportHost && amzExportHost.parentNode) amzExportHost.parentNode.removeChild(amzExportHost);
                amzExportHost = null;
                amzExportCellEl = null;
                amzExportSigCache = {};
            }
            function amzExportResetCellEl(field) {
                amzExportCellEl.className = 'tabulator-cell';
                amzExportCellEl.removeAttribute('style');
                amzExportCellEl.style.cssText = 'display:block;width:300px;';
                amzExportCellEl.setAttribute('tabulator-field', field);
                amzExportCellEl.innerHTML = '';
            }
            // Visible pieces of a rendered cell in document order: text, or an empty element that may be a dot / icon.
            function amzExportWalk(root, out) {
                for (var n = root.firstChild; n; n = n.nextSibling) {
                    if (n.nodeType === 3) {
                        if (String(n.nodeValue).replace(/\s+/g, ' ').trim() !== '') out.push({ kind: 'text', node: n });
                    } else if (n.nodeType === 1) {
                        var tag = n.tagName;
                        if (tag === 'SCRIPT' || tag === 'STYLE') continue;
                        if (!n.children.length && !String(n.textContent).trim()) out.push({ kind: 'mark', node: n });
                        else amzExportWalk(n, out);
                    }
                }
                return out;
            }
            function amzExportSignature(field, el, html) {
                var h = ('>' + html + '<')
                    .replace(/\s(?:title|data-[a-z0-9_-]+)="[^"]*"/gi, '')
                    .replace(/>([^<]*)</g, function (m, t) { return String(t).trim() === '' ? '><' : '>x<'; });
                return field + '|' + el.className + '|' + (el.getAttribute('style') || '') + '|' + h;
            }
            // Colours of one rendered cell, read from the live DOM (computed CSS). Cached per structure, not per value.
            function amzExportMeasure(el, tokens) {
                var cellCs = window.getComputedStyle(el);
                var cellBg = amzCssColorToArgb(cellCs.backgroundColor);
                var textLen = 0;
                var perBg = [];
                var info = tokens.map(function (tok) {
                    if (tok.kind === 'text') {
                        var pe = tok.node.parentElement || el;
                        var cs = window.getComputedStyle(pe);
                        var len = String(tok.node.nodeValue).replace(/\s+/g, ' ').trim().length;
                        textLen += len;
                        var bgEl = null;
                        for (var x = pe; x && x !== el; x = x.parentElement) {
                            if (amzCssColorToArgb(window.getComputedStyle(x).backgroundColor)) { bgEl = x; break; }
                        }
                        if (bgEl) {
                            var rec = null;
                            for (var q = 0; q < perBg.length; q++) { if (perBg[q].el === bgEl) { rec = perBg[q]; break; } }
                            if (!rec) { rec = { el: bgEl, len: 0, argb: amzCssColorToArgb(window.getComputedStyle(bgEl).backgroundColor) }; perBg.push(rec); }
                            rec.len += len;
                        }
                        return {
                            kind: 'text', bgEl: bgEl, color: amzCssColorToArgb(cs.color) || 'FF000000',
                            bold: (parseInt(cs.fontWeight, 10) || 400) >= 600, italic: cs.fontStyle === 'italic'
                        };
                    }
                    var n = tok.node;
                    var ms = window.getComputedStyle(n);
                    if (/(^|\s)fa-star(\s|$)/.test(n.className || '')) {
                        return { kind: 'glyph', glyph: '\u2605', color: amzCssColorToArgb(ms.color) || 'FF000000' };
                    }
                    var bg = amzCssColorToArgb(ms.backgroundColor);
                    var rect = n.getBoundingClientRect();
                    if (bg && rect.width > 0 && rect.width <= 22 && rect.height > 0 && rect.height <= 22) {
                        return { kind: 'dot', color: bg };
                    }
                    return { kind: 'skip' };
                });
                // One background covering most of the text fills the whole Excel cell; a small badge only colours its own text.
                var fillBg = cellBg;
                var fillEl = null;
                if (!fillBg) {
                    perBg.forEach(function (r) {
                        if (textLen > 0 && r.len / textLen >= 0.6 && (!fillEl || r.len > fillEl.len)) fillEl = r;
                    });
                    if (fillEl) fillBg = fillEl.argb;
                }
                info.forEach(function (t) {
                    if (t.kind !== 'text' || !t.bgEl) return;
                    if (fillEl && t.bgEl === fillEl.el) return;
                    for (var q = 0; q < perBg.length; q++) {
                        if (perBg[q].el === t.bgEl) {
                            if (perBg[q].argb !== fillBg) { t.color = perBg[q].argb; t.bold = true; }
                            break;
                        }
                    }
                });
                return { bg: fillBg, tokens: info.map(function (t) { return { kind: t.kind, color: t.color, bold: t.bold, italic: t.italic, glyph: t.glyph }; }) };
            }
            function amzExportRuns(tokens, styles) {
                var runs = [];
                function push(text, st) {
                    if (text === '') return;
                    var last = runs[runs.length - 1];
                    if (last && last.color === st.color && last.bold === st.bold && last.italic === st.italic) last.text += text;
                    else runs.push({ text: text, color: st.color, bold: !!st.bold, italic: !!st.italic });
                }
                for (var i = 0; i < tokens.length; i++) {
                    var st = styles[i] || { kind: 'skip' };
                    if (st.kind === 'text') push(String(tokens[i].node.nodeValue).replace(/\s+/g, ' '), st);
                    else if (st.kind === 'dot') push('\u25CF ', st);
                    else if (st.kind === 'glyph') push(st.glyph, st);
                }
                if (runs.length) {
                    runs[0].text = runs[0].text.replace(/^\s+/, '');
                    runs[runs.length - 1].text = runs[runs.length - 1].text.replace(/\s+$/, '');
                    runs = runs.filter(function (r) { return r.text !== ''; });
                }
                return runs;
            }
            function amzExportCellOf(colInfo, data) {
                if (colInfo.audit) return amzExportAuditCell(colInfo, data);
                var def = colInfo.def;
                var value = data ? data[colInfo.field] : undefined;
                var result = { value: value === undefined || value === null ? '' : value, bg: null, font: null, rich: null };
                try {
                    if (typeof def.accessorDownload === 'function') {
                        var a = def.accessorDownload(value, data, {}, def.accessorDownloadParams || {}, colInfo.col, null);
                        result.value = a === undefined || a === null ? '' : a;
                        return result;
                    }
                    if (typeof def.formatter !== 'function') return result;
                    amzExportEnsureHost();
                    amzExportResetCellEl(colInfo.field);
                    var el = amzExportCellEl;
                    var rowObj = {
                        getData: function () { return data; }, isSelected: function () { return false; },
                        getElement: function () { return amzExportHost; }, reformat: function () {}, getTable: function () { return table; },
                        getCells: function () { return []; }, getCell: function () { return null; }, getPosition: function () { return 0; },
                        getComponent: function () { return rowObj; }
                    };
                    var cell = {
                        getValue: function () { return value; }, getData: function () { return data; }, getField: function () { return colInfo.field; },
                        getRow: function () { return rowObj; }, getColumn: function () { return colInfo.col; }, getElement: function () { return el; },
                        getTable: function () { return table; }, setValue: function () {}, getOldValue: function () { return value; },
                        getInitialValue: function () { return value; }, isEdited: function () { return false; }, checkHeight: function () {}
                    };
                    var html = def.formatter(cell, def.formatterParams || {}, function () {});
                    if (html && typeof html === 'object' && html.nodeType === 1) html = html.outerHTML;
                    html = html == null ? '' : String(html);
                    var sig = amzExportSignature(colInfo.field, el, html);
                    var entry = amzExportSigCache[sig];
                    var tokens;
                    if (entry) {
                        var tmp = document.createElement('div');
                        tmp.innerHTML = html;
                        tokens = amzExportWalk(tmp, []);
                    } else {
                        el.innerHTML = html;
                        tokens = amzExportWalk(el, []);
                        entry = amzExportSigCache[sig] = amzExportMeasure(el, tokens);
                    }
                    var runs = amzExportRuns(tokens, entry.tokens);
                    result.bg = entry.bg;
                    var plain = runs.map(function (r) { return r.text; }).join('');
                    if (plain === '-' || plain === '\u2014') { result.value = ''; return result; }
                    if (runs.length === 0) { result.value = ''; return result; }
                    if (runs.length === 1) {
                        result.value = plain;
                        result.font = { name: 'Calibri', size: 11, color: { argb: runs[0].color }, bold: runs[0].bold, italic: runs[0].italic };
                    } else {
                        result.value = plain;
                        result.rich = runs.map(function (r) {
                            return { text: r.text, font: { name: 'Calibri', size: 11, color: { argb: r.color }, bold: r.bold, italic: r.italic } };
                        });
                    }
                } catch (e) {
                    // A formatter that needs the live grid falls back to the raw value, like a plain table download.
                }
                return result;
            }
            function amzExportToExcel() {
                if (amzExcelBusy) return;
                var btn = document.getElementById('amazonAdsSectionExportBtn');
                var icon = btn ? btn.querySelector('i') : null;
                amzExcelBusy = true;
                if (btn) btn.disabled = true;
                if (icon) icon.className = 'fas fa-spinner fa-spin';
                var cols = amzExportColumns();
                var withAudit = false;
                try { withAudit = !!table.getColumn('audit'); } catch (e) {}
                amzAuditToast('Excel: loading all rows...', true);
                var exceljsReady = amzEnsureExcelJs();
                var started = Date.now();
                amzExportFetchAllRows(function (n, total) {
                    amzAuditToast('Excel: loaded ' + n + (total ? ' / ' + total : '') + ' rows...', true);
                }).then(function (rows) {
                    return exceljsReady.then(function () { return rows; });
                }).then(function (rows) {
                    return withAudit ? amzExportFetchAudits(rows).then(function () { return rows; }) : rows;
                }).then(function (rows) {
                    var wb = new ExcelJS.Workbook();
                    var ws = wb.addWorksheet('Amazon Ads', { views: [{ state: 'frozen', xSplit: Math.max(1, cols.findIndex(function (c) { return c.field === 'campaignName'; }) + 1), ySplit: 1 }] });
                    var thin = { style: 'thin', color: { argb: 'FFCBD5E1' } };
                    var border = { top: thin, left: thin, bottom: thin, right: thin };
                    var widths = cols.map(function (c) { return c.fixedWidth || Math.min(40, Math.max(8, c.title.length + 3)); });
                    ws.columns = cols.map(function (c, i) { return { header: c.title, key: 'c' + i, width: widths[i] }; });
                    var head = ws.getRow(1);
                    head.height = 32;
                    cols.forEach(function (c, i) {
                        var cell = head.getCell(i + 1);
                        cell.value = c.title;
                        cell.font = { bold: true, color: { argb: c.fg } };
                        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: c.bg } };
                        cell.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
                        cell.border = border;
                    });
                    var idx = 0;
                    var CHUNK = 250;
                    return new Promise(function (resolve, reject) {
                        function step() {
                            try {
                                var end = Math.min(idx + CHUNK, rows.length);
                                for (; idx < end; idx++) {
                                    var data = rows[idx];
                                    var wsRow = ws.getRow(idx + 2);
                                    wsRow.height = 18; // one line per row; the full audit text stays in the cell (click it to read)
                                    cols.forEach(function (c, i) {
                                        var r = amzExportCellOf(c, data);
                                        var cell = wsRow.getCell(i + 1);
                                        cell.value = r.rich ? { richText: r.rich } : amzExcelCellValue(r.value);
                                        var left = c.field === 'campaignName' || (c.def.hozAlign === 'left');
                                        cell.alignment = { horizontal: (left || c.audit) ? 'left' : 'center', vertical: 'middle', wrapText: false };
                                        cell.border = border;
                                        if (r.bg) cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: r.bg } };
                                        if (r.font) cell.font = r.font;
                                        var len = String(r.value == null ? '' : r.value).length;
                                        if (!c.fixedWidth && len + 2 > widths[i]) widths[i] = Math.min(50, len + 2);
                                    });
                                }
                                amzAuditToast('Excel: building file ' + idx + ' / ' + rows.length + '...', true);
                                if (idx < rows.length) { setTimeout(step, 0); return; }
                                widths.forEach(function (w, i) { ws.getColumn(i + 1).width = w; });
                                resolve(rows.length);
                            } catch (e) { reject(e); }
                        }
                        step();
                    }).then(function (count) {
                        return wb.xlsx.writeBuffer().then(function (buf) { return { buf: buf, count: count }; });
                    });
                }).then(function (res) {
                    var tbl = (rawSources[activeRawSourceKey] && rawSources[activeRawSourceKey].table) ? rawSources[activeRawSourceKey].table : 'export';
                    var d = new Date().toISOString().slice(0, 10);
                    var blob = new Blob([res.buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
                    var url = URL.createObjectURL(blob);
                    var a = document.createElement('a');
                    a.href = url;
                    a.download = 'Amazon_' + tbl + '_Export_' + d + '.xlsx';
                    document.body.appendChild(a);
                    a.click();
                    setTimeout(function () { URL.revokeObjectURL(url); a.remove(); }, 1500);
                    amzAuditToast('Excel downloaded: ' + res.count + ' rows in ' + Math.round((Date.now() - started) / 1000) + 's.');
                }).catch(function (err) {
                    amzAuditToast('Excel export failed: ' + (err && err.message ? err.message : err));
                }).finally(function () {
                    amzExcelBusy = false;
                    amzExportDropHost();
                    if (btn) btn.disabled = false;
                    if (icon) icon.className = 'fas fa-file-excel';
                });
            }
            document.getElementById('amazonAdsSectionExportBtn').addEventListener('click', amzExportToExcel);

            var amzCampSkusCache = {};
            var amzCampSkusLast = [];
            function amzMoneyHtml(n) {
                var x = parseFloat(n);
                if (!isFinite(x) || x <= 0) return '<span class="text-muted">—</span>';
                return '$' + x.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            function amzOpenSkuLmp(idx) {
                var s = amzCampSkusLast[idx] || {};
                var title = document.getElementById('amazonAdsSkuLmpModalLabel');
                var sub = document.getElementById('amazonAdsSkuLmpModalSub');
                var body = document.getElementById('amazonAdsSkuLmpTableBody');
                var comps = Array.isArray(s.competitors) ? s.competitors : [];
                if (title) title.textContent = 'LMP — ' + (s.sku || '');
                if (sub) {
                    var ours = parseFloat(s.price);
                    sub.textContent = (isFinite(ours) && ours > 0 ? ('Item price ' + '$' + ours.toFixed(2) + '. ') : '')
                        + 'LMP is item price plus paid shipping. Free shipping does not add.';
                }
                if (body) {
                    if (!comps.length) {
                        body.innerHTML = '<tr><td colspan="7" class="text-muted">No LMP competitors for this SKU.</td></tr>';
                    } else {
                        var lowest = parseFloat(s.lmp);
                        body.innerHTML = comps.map(function (c) {
                            var landed = parseFloat(c.lmp);
                            var isLow = isFinite(lowest) && isFinite(landed) && Math.abs(landed - lowest) < 0.01 && !c.ignored;
                            var ship = c.ship;
                            var shipHtml = '<span class="text-muted">—</span>';
                            if (ship === 0 || ship === '0') shipHtml = '<span style="color:#16a34a;font-weight:600;">Free</span>';
                            else if (isFinite(parseFloat(ship)) && parseFloat(ship) > 0) shipHtml = amzMoneyHtml(ship);
                            var img = c.image ? '<img class="amz-sku-inv-img" src="' + amzEsc(c.image) + '" alt="">' : '<span class="text-muted">—</span>';
                            var link = c.link
                                ? '<a href="' + amzEsc(c.link) + '" target="_blank" rel="noopener">Open</a>'
                                : '<span class="text-muted">—</span>';
                            return '<tr class="' + (isLow ? 'amz-sku-lmp-low' : '') + (c.ignored ? ' text-muted' : '') + '">'
                                + '<td>' + img + '</td>'
                                + '<td>' + amzEsc(c.asin || '—') + (c.ignored ? ' <span class="badge bg-secondary">Ignored</span>' : '') + '</td>'
                                + '<td>' + amzMoneyHtml(c.item_price) + '</td>'
                                + '<td>' + shipHtml + '</td>'
                                + '<td class="fw-semibold">' + amzMoneyHtml(c.lmp) + '</td>'
                                + '<td>' + amzEsc(c.seller || '—') + '</td>'
                                + '<td>' + link + '</td>'
                                + '</tr>';
                        }).join('');
                    }
                }
                var modalEl = document.getElementById('amazonAdsSkuLmpModal');
                if (modalEl && typeof bootstrap !== 'undefined') bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            function amzFormatSkuReviews(s) {
                var rating = s && s.amz_avg_rating != null ? parseFloat(s.amz_avg_rating) : NaN;
                if (!isFinite(rating) || rating <= 0) {
                    return '<span style="color:#6c757d;">—</span>';
                }
                var count = parseInt(s.amz_review_count, 10) || 0;
                var ratingColor = '#a00211';
                if (rating >= 3 && rating <= 3.5) ratingColor = '#ffc107';
                else if (rating >= 3.51 && rating <= 3.99) ratingColor = '#3591dc';
                else if (rating >= 4 && rating <= 4.5) ratingColor = '#28a745';
                else if (rating > 4.5) ratingColor = '#e83e8c';
                var countColor = count < 4 ? '#a00211' : '#6c757d';
                return '<span style="color:' + ratingColor + ';font-weight:600;">'
                    + '<i class="fa fa-star"></i> ' + rating.toFixed(1)
                    + ' <span style="color:' + countColor + ';">(' + count.toLocaleString() + ')</span>'
                    + '</span>';
            }
            var amzCampSkusCtx = { cid: '', cname: '', channel: '', source: '', parentFamily: '', parentSkus: [] };
            function amzIsSbCampaign(channel, adType, source) {
                var ch = String(channel || '').toLowerCase();
                if (ch === 'sb') return true;
                var t = String(adType || '').toUpperCase();
                if (t.indexOf('BRAND') !== -1 || t === 'SB') return true;
                return String(source || '') === 'sb_ads';
            }
            function amzShowParentSkusOn() {
                try {
                    var raw = localStorage.getItem('amzSbShowParentSkus');
                    if (raw === null) return true;
                    return raw !== '0';
                } catch (e) { return true; }
            }
            function amzSetShowParentSkus(on) {
                try { localStorage.setItem('amzSbShowParentSkus', on ? '1' : '0'); } catch (e) {}
            }
            function amzSetSbAdTools(on) {
                var tools = document.getElementById('amazonAdsSbAdTools');
                var col = document.querySelector('#amazonAdsCampaignSkusTable .amz-sb-ad-col');
                if (tools) tools.classList.toggle('d-none', !on);
                if (col) col.classList.toggle('d-none', !on);
                var box = document.getElementById('amazonAdsSbShowParent');
                if (box) box.checked = amzShowParentSkusOn();
            }
            function amzPaintCampSkus(skus) {
                var title = document.getElementById('amazonAdsCampaignSkusModalLabel');
                var load = document.getElementById('amazonAdsCampaignSkusLoading');
                var tbl = document.getElementById('amazonAdsCampaignSkusTable');
                var body = document.getElementById('amazonAdsCampaignSkusTableBody');
                var sbOn = amzIsSbCampaign(amzCampSkusCtx.channel, amzCampSkusCtx.adType, amzCampSkusCtx.source);
                var parentSkus = sbOn && amzShowParentSkusOn()
                    ? (amzCampSkusCtx.parentSkus || [])
                    : [];
                var q = '';
                var addInp = document.getElementById('amazonAdsSbAdAddInput');
                if (addInp) q = String(addInp.value || '').trim().toUpperCase();
                var rows = [];
                (skus || []).forEach(function (s) { rows.push(Object.assign({ on_ad: true }, s)); });
                parentSkus.forEach(function (s) { rows.push(Object.assign({ on_ad: false, from_parent: true }, s)); });
                if (q) {
                    rows = rows.filter(function (s) {
                        var sku = String(s.sku || '').toUpperCase();
                        var asin = String(s.asin || '').toUpperCase();
                        return sku.indexOf(q) !== -1 || asin.indexOf(q) !== -1;
                    });
                }
                if (load) load.classList.add('d-none');
                if (title) title.textContent = 'Campaign SKUs (' + rows.length + ')';
                amzSetSbAdTools(sbOn);
                if (!rows.length) {
                    if (tbl) tbl.classList.add('d-none');
                    if (body) body.innerHTML = '';
                    if (load) {
                        load.classList.remove('d-none');
                        load.textContent = q
                            ? 'No SKUs match “' + q + '”.'
                            : 'No SKUs found for this campaign (no product ads and the campaign name did not match a parent/SKU).';
                    }
                    return;
                }
                if (!body || !tbl) return;
                amzCampSkusLast = rows;
                body.innerHTML = rows.map(function (s, i) {
                    var onAd = !!s.on_ad;
                    var state = onAd ? String(s.state || '—') : 'Parent';
                    var color = onAd
                        ? (state.toUpperCase() === 'ENABLED' ? '#16a34a' : (state.toUpperCase() === 'PAUSED' ? '#dc2626' : '#6b7280'))
                        : '#2563eb';
                    var inv = s && s.inv != null && s.inv !== '' ? parseFloat(s.inv) : NaN;
                    var invHtml = isFinite(inv)
                        ? '<span class="amz-sku-inv-num' + (inv < 5 ? ' is-low' : '') + '">' + Math.round(inv) + '</span>'
                        : '<span class="text-muted">—</span>';
                    var img = s && s.image ? String(s.image) : '';
                    var imgHtml = img
                        ? '<img class="amz-sku-inv-img" src="' + amzEsc(img) + '" alt="' + amzEsc(s.sku || '') + '">'
                        : '<span class="amz-sku-inv-img d-inline-flex align-items-center justify-content-center text-muted">—</span>';
                    var price = parseFloat(s.price);
                    var lmp = parseFloat(s.lmp);
                    var lmpCount = parseInt(s.lmp_count, 10) || (Array.isArray(s.competitors) ? s.competitors.length : 0);
                    var lmpColor = (isFinite(lmp) && isFinite(price) && price > 0 && lmp < price) ? '#dc2626' : '#16a34a';
                    var lmpHtml = (isFinite(lmp) && lmp > 0) || lmpCount > 0
                        ? '<button type="button" class="btn btn-link btn-sm amz-sku-lmp-btn" data-sku-lmp-idx="' + i + '" style="color:' + lmpColor + ';">'
                            + ((isFinite(lmp) && lmp > 0) ? ('$' + lmp.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : 'LMP')
                            + (lmpCount ? (' (' + lmpCount + ')') : '')
                            + '</button>'
                        : '<span class="text-muted">—</span>';
                    var action = '';
                    if (sbOn) {
                        action = onAd
                            ? '<td><button type="button" class="btn btn-sm btn-outline-danger amz-sb-ad-remove" data-sku="' + amzEsc(s.sku || '') + '" data-asin="' + amzEsc(s.asin || '') + '" title="Remove from SB creative">Remove</button></td>'
                            : '<td><button type="button" class="btn btn-sm btn-outline-primary amz-sb-ad-add-row" data-sku="' + amzEsc(s.sku || '') + '" data-asin="' + amzEsc(s.asin || '') + '" title="Add this parent SKU to the SB creative">Add</button></td>';
                    }
                    var skuLabel = amzEsc(s.sku || '—');
                    if (!onAd) skuLabel += ' <span class="badge bg-light text-primary border" style="font-weight:500;">Parent</span>';
                    return '<tr>'
                        + '<td class="amz-sku-img-cell">' + imgHtml + '</td>'
                        + '<td class="text-center">' + invHtml + '</td>'
                        + '<td class="fw-semibold">' + skuLabel + '</td>'
                        + '<td>' + amzEsc(s.asin || '—') + '</td>'
                        + '<td>' + amzMoneyHtml(s.price) + '</td>'
                        + '<td>' + lmpHtml + '</td>'
                        + '<td>' + amzFormatSkuReviews(s) + '</td>'
                        + '<td><span style="color:' + color + ';font-weight:600;">' + amzEsc(state) + '</span></td>'
                        + action
                        + '</tr>';
                }).join('');
                tbl.classList.remove('d-none');
                amzSetSbAdTools(sbOn);
            }
            function amzRerenderCampSkus() {
                var cid = amzCampSkusCtx.cid;
                var pack = cid && amzCampSkusCache[cid];
                if (!pack) return;
                amzCampSkusCtx.channel = pack.channel || amzCampSkusCtx.channel;
                amzCampSkusCtx.source = pack.source || amzCampSkusCtx.source;
                amzCampSkusCtx.parentFamily = pack.parentFamily || '';
                amzCampSkusCtx.parentSkus = Array.isArray(pack.parentSkus) ? pack.parentSkus : [];
                amzPaintCampSkus(Array.isArray(pack.skus) ? pack.skus : []);
            }
            function amzOpenCampaignSkus(cid, cname, adType) {
                var title = document.getElementById('amazonAdsCampaignSkusModalLabel');
                var sub = document.getElementById('amazonAdsCampaignSkusModalSub');
                var load = document.getElementById('amazonAdsCampaignSkusLoading');
                var err = document.getElementById('amazonAdsCampaignSkusError');
                var tbl = document.getElementById('amazonAdsCampaignSkusTable');
                var body = document.getElementById('amazonAdsCampaignSkusTableBody');
                amzCampSkusCtx = { cid: cid, cname: cname || '', channel: '', source: '', adType: adType || '', parentFamily: '', parentSkus: [] };
                if (title) title.textContent = 'Campaign SKUs';
                if (sub) sub.textContent = cname || cid;
                if (err) { err.classList.add('d-none'); err.textContent = ''; }
                var okMsg = document.getElementById('amazonAdsCampaignSkusOk');
                if (okMsg && !amzSbAdBusy) { okMsg.classList.add('d-none'); okMsg.textContent = ''; }
                if (tbl) tbl.classList.add('d-none');
                if (body) body.innerHTML = '';
                var addInpOpen = document.getElementById('amazonAdsSbAdAddInput');
                if (addInpOpen) addInpOpen.value = '';
                amzSetSbAdTools(false);
                if (load) { load.classList.remove('d-none'); load.textContent = 'Loading…'; }
                var modalEl = document.getElementById('amazonAdsCampaignSkusModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
                function applyCache(pack) {
                    amzCampSkusCtx.channel = pack.channel || '';
                    amzCampSkusCtx.source = pack.source || '';
                    amzCampSkusCtx.parentFamily = pack.parentFamily || '';
                    amzCampSkusCtx.parentSkus = Array.isArray(pack.parentSkus) ? pack.parentSkus : [];
                    if (sub) {
                        var src = pack.source || '';
                        var note = src === 'campaign_name'
                            ? 'SKUs from campaign name (no Amazon product ads on this campaign).'
                            : (src === 'sb_ads' ? 'SKUs from SB ads.' : (src ? 'SKUs from Amazon product ads.' : ''));
                        if (pack.parentFamily) {
                            note = (note ? note + ' ' : '') + 'Parent family ' + pack.parentFamily + ' (' + (pack.parentSkus || []).length + ' SKUs).';
                        }
                        sub.textContent = (cname || cid) + (note ? ' — ' + note : '');
                    }
                    amzPaintCampSkus(Array.isArray(pack.skus) ? pack.skus : []);
                }
                if (amzCampSkusCache[cid] && Array.isArray(amzCampSkusCache[cid].skus)) {
                    applyCache(amzCampSkusCache[cid]);
                    return;
                }
                var skuQs = '?campaign_id=' + encodeURIComponent(cid);
                if (cname) skuQs += '&campaign_name=' + encodeURIComponent(cname);
                fetch(campaignSkusUrl + skuQs, {
                    method: 'GET',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
                    .then(function (out) {
                        var skus = (out.body && Array.isArray(out.body.skus)) ? out.body.skus : [];
                        var parentSkus = (out.body && Array.isArray(out.body.parent_skus)) ? out.body.parent_skus : [];
                        var parentFamily = out.body && out.body.parent_family ? String(out.body.parent_family) : '';
                        if (!out.ok) {
                            if (load) load.classList.add('d-none');
                            if (err) { err.textContent = (out.body && out.body.message) ? out.body.message : 'Could not load SKUs.'; err.classList.remove('d-none'); }
                            return;
                        }
                        var src = out.body && out.body.source ? String(out.body.source) : '';
                        amzCampSkusCtx.source = src;
                        amzCampSkusCtx.channel = out.body && out.body.channel ? String(out.body.channel) : '';
                        amzCampSkusCtx.parentFamily = parentFamily;
                        amzCampSkusCtx.parentSkus = parentSkus;
                        if (sub) {
                            var note = src === 'campaign_name'
                                ? 'SKUs from campaign name (no Amazon product ads on this campaign).'
                                : (src === 'sb_ads' ? 'SKUs from SB ads.' : (src ? 'SKUs from Amazon product ads.' : ''));
                            if (parentFamily) {
                                note = (note ? note + ' ' : '') + 'Parent family ' + parentFamily + ' (' + parentSkus.length + ' SKUs).';
                            }
                            sub.textContent = (cname || cid) + (note ? ' — ' + note : '');
                        }
                        amzCampSkusCache[cid] = {
                            skus: skus,
                            parentSkus: parentSkus,
                            parentFamily: parentFamily,
                            channel: amzCampSkusCtx.channel,
                            source: src
                        };
                        amzPaintCampSkus(skus);
                    })
                    .catch(function () {
                        if (load) load.classList.add('d-none');
                        if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); }
                    });
            }
            var amzSbAdBusy = false;
            function amzSbAdSetBusy(on) {
                amzSbAdBusy = !!on;
                ['amazonAdsSbAdAddBtn', 'amazonAdsSbAdAddInput'].forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el) el.disabled = amzSbAdBusy;
                });
                document.querySelectorAll('.amz-sb-ad-remove, .amz-sb-ad-add-row').forEach(function (el) {
                    el.disabled = amzSbAdBusy;
                });
            }
            function amzSbAdChange(kind, sku, asin) {
                var cid = amzCampSkusCtx.cid;
                var err = document.getElementById('amazonAdsCampaignSkusError');
                var ok = document.getElementById('amazonAdsCampaignSkusOk');
                if (!cid || amzSbAdBusy) return;
                if (kind === 'remove' && !window.confirm('Remove this product from the SB creative?')) return;
                var url = kind === 'remove' ? sbAdRemoveUrl : sbAdAddUrl;
                var payload = { campaign_id: cid, _token: csrfToken };
                if (sku) payload.skus = [sku];
                if (asin) payload.asins = [asin];
                if (err) { err.classList.add('d-none'); err.textContent = ''; }
                if (ok) { ok.classList.add('d-none'); ok.textContent = ''; }
                amzSbAdSetBusy(true);
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload)
                }).then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
                    .then(function (out) {
                        var msg = (out.body && out.body.message) ? out.body.message : (kind === 'remove' ? 'Remove failed.' : 'Add failed.');
                        var failed = (out.body && Array.isArray(out.body.failed)) ? out.body.failed : [];
                        if (failed.length) {
                            msg += ' ' + failed.map(function (f) { return (f.sku || '') + ': ' + (f.message || ''); }).join(' ');
                        }
                        if (!out.ok || (out.body && out.body.success === false)) {
                            if (err) { err.textContent = msg; err.classList.remove('d-none'); }
                            amzSbAdSetBusy(false);
                            return;
                        }
                        delete amzCampSkusCache[cid];
                        amzOpenCampaignSkus(cid, amzCampSkusCtx.cname, amzCampSkusCtx.adType);
                        var okEl = document.getElementById('amazonAdsCampaignSkusOk');
                        if (okEl) { okEl.textContent = msg; okEl.classList.remove('d-none'); }
                    })
                    .catch(function () {
                        if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); }
                    })
                    .finally(function () { amzSbAdSetBusy(false); });
            }
            (function () {
                var addBtn = document.getElementById('amazonAdsSbAdAddBtn');
                var addInp = document.getElementById('amazonAdsSbAdAddInput');
                var parentBox = document.getElementById('amazonAdsSbShowParent');
                if (addBtn) addBtn.addEventListener('click', function () {
                    var v = addInp ? String(addInp.value || '').trim() : '';
                    if (!v) return;
                    amzSbAdChange('add', v, '');
                    if (addInp) addInp.value = '';
                });
                if (addInp) {
                    addInp.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            if (addBtn) addBtn.click();
                        }
                    });
                    addInp.addEventListener('input', function () { amzRerenderCampSkus(); });
                }
                if (parentBox) {
                    parentBox.checked = amzShowParentSkusOn();
                    parentBox.addEventListener('change', function () {
                        amzSetShowParentSkus(!!parentBox.checked);
                        amzRerenderCampSkus();
                    });
                }
            })();
            document.addEventListener('click', function (e) {
                var lowInv = e.target.closest ? e.target.closest('.amz-low-inv-btn') : null;
                var plus = e.target.closest ? e.target.closest('.amz-camp-skus-btn') : null;
                var opener = lowInv || plus;
                if (opener) {
                    e.stopPropagation();
                    e.preventDefault();
                    amzOpenCampaignSkus(
                        opener.getAttribute('data-campaign-id') || '',
                        opener.getAttribute('data-campaign-name') || '',
                        opener.getAttribute('data-ad-type') || ''
                    );
                    return;
                }
                var sbRemove = e.target.closest ? e.target.closest('.amz-sb-ad-remove') : null;
                if (sbRemove) {
                    e.stopPropagation();
                    e.preventDefault();
                    amzSbAdChange('remove', sbRemove.getAttribute('data-sku') || '', sbRemove.getAttribute('data-asin') || '');
                    return;
                }
                var sbAddRow = e.target.closest ? e.target.closest('.amz-sb-ad-add-row') : null;
                if (sbAddRow) {
                    e.stopPropagation();
                    e.preventDefault();
                    amzSbAdChange('add', sbAddRow.getAttribute('data-sku') || '', sbAddRow.getAttribute('data-asin') || '');
                    return;
                }
                var lmpBtn = e.target.closest ? e.target.closest('.amz-sku-lmp-btn') : null;
                if (lmpBtn) {
                    e.stopPropagation();
                    e.preventDefault();
                    amzOpenSkuLmp(+lmpBtn.getAttribute('data-sku-lmp-idx'));
                    return;
                }
                var lrangeBtn = e.target.closest ? e.target.closest('.amz-lrange-btn') : null;
                if (lrangeBtn) {
                    e.stopPropagation();
                    e.preventDefault();
                    amzOpenLRangePop(lrangeBtn);
                    return;
                }
                var badgeDot = e.target.closest ? e.target.closest('.amz-badge-history-dot') : null;
                if (!badgeDot && e.target.closest) {
                    // Clicking anywhere on a summary tile opens its history too.
                    var kpiTile = e.target.closest('#amzSummaryCards .amz-kpi-tile');
                    if (kpiTile) badgeDot = kpiTile.querySelector('.amz-badge-history-dot');
                }
                if (badgeDot) {
                    e.stopPropagation();
                    e.preventDefault();
                    var dotKind = badgeDot.getAttribute('data-history') || 'yspend';
                    amzOpenCpcAvgHistory({
                        badgeHistory: true,
                        campaignName: dotKind === 'kpi' ? 'Summary' : 'Yesterday',
                        historyKind: dotKind,
                        kpiKey: badgeDot.getAttribute('data-kpi') || '',
                        metricLabel: badgeDot.getAttribute('data-label') || 'Spend'
                    });
                    return;
                }
                var cpcDot = e.target.closest ? e.target.closest('.amz-cpc-avg-history-dot') : null;
                if (cpcDot) {
                    e.stopPropagation();
                    e.preventDefault();
                    amzOpenCpcAvgHistory({
                        campaign_id: cpcDot.getAttribute('data-campaign-id') || '',
                        campaignName: cpcDot.getAttribute('data-campaign-name') || '',
                        ad_type: cpcDot.getAttribute('data-ad-type') || '',
                        historyKind: cpcDot.getAttribute('data-history') || 'cpc'
                    });
                }
            });
            function amzLRangeModalEls() {
                return {
                    modal: document.getElementById('amazonAdsLRangeModal'),
                    title: document.getElementById('amazonAdsLRangeModalLabel'),
                    sub: document.getElementById('amazonAdsLRangeModalSub'),
                    loading: document.getElementById('amazonAdsLRangeModalLoading'),
                    error: document.getElementById('amazonAdsLRangeModalError'),
                    boxes: document.getElementById('amazonAdsLRangeBoxes'),
                    p30: document.getElementById('amazonAdsLRangeP30')
                };
            }
            function amzShowLRangeModal() {
                var els = amzLRangeModalEls();
                if (!els.modal || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;
                bootstrap.Modal.getOrCreateInstance(els.modal).show();
            }
            function amzOpenLRangePop(btn) {
                var els = amzLRangeModalEls();
                if (!els.modal) return;
                var cid = btn.getAttribute('data-campaign-id') || '';
                var name = btn.getAttribute('data-campaign-name') || cid;
                var metric = btn.getAttribute('data-lrange') === 'sales' ? 'sales' : 'spend';
                var title = metric === 'sales' ? 'L1–L7 Ads Sales' : 'L1–L7 Ads Spend';
                if (els.title) els.title.textContent = title;
                if (els.sub) els.sub.textContent = name;
                if (els.loading) { els.loading.classList.remove('d-none'); els.loading.textContent = 'Loading…'; }
                if (els.error) { els.error.classList.add('d-none'); els.error.textContent = ''; }
                if (els.boxes) { els.boxes.classList.add('d-none'); els.boxes.innerHTML = ''; }
                if (els.p30) { els.p30.classList.add('d-none'); els.p30.innerHTML = ''; }
                amzShowLRangeModal();
                if (!cid) {
                    if (els.loading) els.loading.classList.add('d-none');
                    if (els.error) { els.error.classList.remove('d-none'); els.error.textContent = 'No campaign id.'; }
                    return;
                }
                var qs = '?campaign_id=' + encodeURIComponent(cid)
                    + '&source=' + encodeURIComponent(activeRawSourceKey || '')
                    + '&ad_type=' + encodeURIComponent(btn.getAttribute('data-ad-type') || '');
                fetch(lRangeHistoryUrl + qs, {
                    method: 'GET',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
                    .then(function (out) {
                        if (els.loading) els.loading.classList.add('d-none');
                        var points = (out.body && Array.isArray(out.body.points)) ? out.body.points : [];
                        if (!out.ok || !out.body || out.body.ok === false) {
                            if (els.error) {
                                els.error.classList.remove('d-none');
                                els.error.textContent = (out.body && out.body.message) ? out.body.message : 'Could not load L1–L7.';
                            }
                            return;
                        }
                        var sum7 = 0;
                        var html = points.map(function (p) {
                            var raw = metric === 'sales' ? p.sales : p.spend;
                            var n = raw == null || raw === '' ? NaN : parseFloat(raw);
                            var empty = !isFinite(n);
                            if (!empty) sum7 += n;
                            var val = empty ? '—' : ('$' + n.toFixed(2));
                            return '<div class="amz-lrange-box' + (empty ? ' is-empty' : '') + '">'
                                + '<div class="amz-lrange-box-ln">' + amzEsc(p.label || '') + '</div>'
                                + '<div class="amz-lrange-box-date">' + amzEsc(p.date || '') + '</div>'
                                + '<div class="amz-lrange-box-val">' + val + '</div>'
                                + '</div>';
                        }).join('');
                        if (els.boxes) {
                            els.boxes.innerHTML = html || '<div class="small text-muted">No daily rows.</div>';
                            els.boxes.classList.remove('d-none');
                        }
                        if (els.p30) {
                            var p30 = (sum7 / 7) * 30;
                            var unit = metric === 'sales' ? 'sales' : 'spend';
                            els.p30.innerHTML = '<div><div class="amz-lrange-p30-label">Projected 30-day ' + unit + '</div>'
                                + '<div class="amz-lrange-p30-sub">(L1–L7 ÷ 7) × 30</div></div>'
                                + '<div class="amz-lrange-p30-val">$' + p30.toFixed(2) + '</div>';
                            els.p30.classList.remove('d-none');
                        }
                    })
                    .catch(function () {
                        if (els.loading) els.loading.classList.add('d-none');
                        if (els.error) { els.error.classList.remove('d-none'); els.error.textContent = 'Network or server error.'; }
                    });
            }
            var amzCpcAvgChart = null;
            var amzCpcAvgRow = null;
            var amzCpcAvgDays = 30;
            var amzHistoryKind = 'cpc';
            function amzCpcRangeLabel(days) {
                return days === 0 ? 'Lifetime' : (days + ' Days');
            }
            function amzHistoryIsCvr() { return amzHistoryKind === 'cvr'; }
            function amzHistoryIsPercent() {
                if (amzHistoryKind === 'kpi') return /^(util|cvr|acos|tacos)$/.test(amzKpiKind(amzCpcAvgRow.kpiKey || '')) || /_avg$/.test(amzCpcAvgRow.kpiKey || '');
                return amzHistoryKind === 'cvr' || amzHistoryKind === 'acos' || amzHistoryKind === 'yacos';
            }
            function amzHistoryLowerIsBetter() {
                if (amzHistoryKind === 'kpi') {
                    var kk = amzCpcAvgRow.kpiKey || '';
                    return amzKpiUtilKey(kk) ? /_red$/.test(kk) : AMZ_KPI_KIND[amzKpiKind(kk)].lower;
                }
                if (amzHistoryKind === 'count') return !!(amzCpcAvgRow && amzCpcAvgRow.lowerIsBetter);
                return amzHistoryKind === 'cpc' || amzHistoryKind === 'acos' || amzHistoryKind === 'yacos';
            }
            function amzHistoryMetricLabel() {
                if (amzCpcAvgRow && amzCpcAvgRow.metricLabel) return String(amzCpcAvgRow.metricLabel);
                if (amzHistoryKind === 'cvr') return 'CVR';
                if (amzHistoryKind === 'acos') return 'ACOS';
                if (amzHistoryKind === 'lbid') return 'Lbid';
                if (amzHistoryKind === 'sbid') return 'SBID';
                if (amzHistoryKind === 'sbgt') return 'SBGT';
                if (amzHistoryKind === 'yspend') return 'Y Spend';
                if (amzHistoryKind === 'ysales') return 'Y Sales';
                if (amzHistoryKind === 'yacos') return 'ACOS';
                return 'CPC';
            }
            function amzHistoryFmt(v) {
                var n = Number(v);
                if (!isFinite(n)) return '-';
                if (amzHistoryKind === 'kpi') return amzKpiFmt(amzCpcAvgRow.kpiKey || '', n);
                if (amzHistoryKind === 'count') return Math.round(n).toLocaleString('en-US');
                if (amzCpcAvgRow && amzCpcAvgRow.badgeHistory) {
                    if (amzHistoryIsPercent()) return n.toFixed(1) + '%';
                    return '$' + Math.round(n).toLocaleString('en-US');
                }
                if (amzHistoryIsPercent()) return n.toFixed(1) + '%';
                return '$' + n.toFixed(2);
            }
            function amzCpcDotColors(values) {
                var gray = '#6c757d', green = '#28a745', red = '#dc3545';
                var eps = amzHistoryKind === 'count' ? 0.5 : (amzHistoryIsPercent() ? 0.05 : 0.005);
                if (amzHistoryKind === 'kpi') {
                    var ek = amzCpcAvgRow.kpiKey || '';
                    eps = amzKpiUtilKey(ek) ? (/_avg$/.test(ek) ? 0.05 : 0.5) : AMZ_KPI_EPS[amzKpiKind(ek)];
                }
                return values.map(function (v, i) {
                    if (i === 0) return gray;
                    var diff = v - values[i - 1];
                    if (Math.abs(diff) <= eps) return amzHistoryKind === 'lbid' ? green : gray;
                    var improved = amzHistoryLowerIsBetter() ? diff < 0 : diff > 0;
                    return improved ? green : red;
                });
            }
            function amzRenderCpcAvgChart(points) {
                var canvas = document.getElementById('amazonAdsCpcAvgHistoryCanvas');
                if (!canvas || typeof Chart === 'undefined') return;
                if (amzCpcAvgChart) { amzCpcAvgChart.destroy(); amzCpcAvgChart = null; }
                var labels = points.map(function (p) { return p.date; });
                var values = points.map(function (p) {
                    if (amzHistoryKind === 'cvr') return Number(p.cvr);
                    if (amzHistoryKind === 'acos') return Number(p.acos);
                    if (amzHistoryKind === 'lbid') return Number(p.lbid);
                    if (amzHistoryKind === 'sbid') return Number(p.sbid);
                    if (amzHistoryKind === 'sbgt') return Number(p.sbgt);
                    if (amzHistoryKind === 'yspend') return Number(p.yspend);
                    if (amzHistoryKind === 'ysales') return Number(p.ysales);
                    if (amzHistoryKind === 'yacos') return Number(p.yacos);
                    if (amzHistoryKind === 'count') return Number(p.count);
                    if (amzHistoryKind === 'kpi') return Number(p.value);
                    return Number(p.cpc);
                });
                var dataMin = Math.min.apply(null, values);
                var dataMax = Math.max.apply(null, values);
                var sorted = values.slice().sort(function (a, b) { return a - b; });
                var mid = Math.floor(sorted.length / 2);
                var median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                var range = dataMax - dataMin || 1;
                var yPad = Math.max(range * 0.28, Math.abs(dataMax) * 0.08, range * 0.1);
                var yMin = Math.max(0, dataMin - range * 0.12);
                var yMax = dataMax + yPad;
                var dotColors = amzCpcDotColors(values);
                var maxIdx = 0, minIdx = 0;
                values.forEach(function (v, i) {
                    if (v >= values[maxIdx]) maxIdx = i;
                    if (v <= values[minIdx]) minIdx = i;
                });
                var highestEl = document.getElementById('amazonAdsCpcAvgHighest');
                var medianEl = document.getElementById('amazonAdsCpcAvgMedian');
                var lowestEl = document.getElementById('amazonAdsCpcAvgLowest');
                var highestLbl = document.getElementById('amazonAdsCpcAvgHighestLabel');
                var lowestLbl = document.getElementById('amazonAdsCpcAvgLowestLabel');
                if (highestEl) { highestEl.textContent = amzHistoryFmt(dataMax); highestEl.style.color = dotColors[maxIdx]; }
                if (highestLbl) highestLbl.style.color = dotColors[maxIdx];
                if (medianEl) { medianEl.textContent = amzHistoryFmt(median); medianEl.style.color = '#6c757d'; }
                if (lowestEl) { lowestEl.textContent = amzHistoryFmt(dataMin); lowestEl.style.color = dotColors[minIdx]; }
                if (lowestLbl) lowestLbl.style.color = dotColors[minIdx];
                amzCpcAvgChart = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: amzHistoryMetricLabel(),
                            data: values,
                            backgroundColor: 'rgba(108,117,125,0.08)',
                            borderColor: '#adb5bd',
                            borderWidth: 1.5,
                            fill: true,
                            tension: 0.3,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            pointBackgroundColor: dotColors,
                            pointBorderColor: dotColors,
                            pointHoverBackgroundColor: dotColors,
                            pointHoverBorderColor: dotColors,
                            pointBorderWidth: 1.5
                        }]
                    },
                    plugins: [{
                        id: 'cpcMedianLine',
                        afterDraw: function (chart) {
                            var yScale = chart.scales.y;
                            var xScale = chart.scales.x;
                            var ctx = chart.ctx;
                            var yPixel = yScale.getPixelForValue(median);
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
                    }, {
                        id: 'cpcValueLabels',
                        afterDraw: function (chart) {
                            var dataset = chart.data.datasets[0];
                            var meta = chart.getDatasetMeta(0);
                            var ctx = chart.ctx;
                            var lastIdx = meta.data.length - 1;
                            var anchors = [];
                            ctx.save();
                            ctx.font = 'bold 10px Inter, system-ui, sans-serif';
                            ctx.textAlign = 'left';
                            ctx.textBaseline = 'middle';
                            meta.data.forEach(function (point, i) {
                                var offsetY = (i % 2 === 0) ? -12 : -26;
                                if (i === lastIdx) offsetY = (lastIdx % 2 === 0) ? -26 : -12;
                                if (anchors.length) {
                                    var prev = anchors[anchors.length - 1];
                                    if (Math.abs(point.x - prev.x) < 36 && Math.abs((point.y + offsetY) - prev.y) < 14) {
                                        offsetY = (offsetY === -12) ? -28 : -12;
                                    }
                                }
                                anchors.push({ x: point.x, y: point.y + offsetY });
                                ctx.save();
                                ctx.fillStyle = dotColors[i];
                                ctx.translate(point.x, point.y + offsetY);
                                ctx.rotate(-Math.PI / 5);
                                ctx.fillText(amzHistoryFmt(dataset.data[i]), 2, 0);
                                ctx.restore();
                            });
                            ctx.restore();
                        }
                    }],
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        clip: false,
                        layout: { padding: { top: 44, left: 4, right: 22, bottom: 8 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                titleFont: { size: 10 },
                                bodyFont: { size: 10 },
                                padding: 6,
                                callbacks: {
                                    labelColor: function (context) {
                                        var c = dotColors[context.dataIndex] || '#6c757d';
                                        return { borderColor: c, backgroundColor: c, borderWidth: 2, borderRadius: 8 };
                                    },
                                    label: function (context) {
                                        var idx = context.dataIndex;
                                        var parts = ['Value: ' + amzHistoryFmt(context.raw)];
                                        if (idx > 0) {
                                            var diff = context.raw - values[idx - 1];
                                            var arrow = diff < 0 ? '▼' : (diff > 0 ? '▲' : '▬');
                                            parts.push('vs Yesterday: ' + arrow + ' ' + amzHistoryFmt(Math.abs(diff)));
                                        }
                                        return parts;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                min: yMin,
                                max: yMax,
                                ticks: { font: { size: 9 }, precision: 0, callback: function (value) { return (amzHistoryKind === 'count' && Math.floor(value) !== value) ? '' : amzHistoryFmt(value); } }
                            },
                            x: {
                                ticks: {
                                    maxRotation: 60,
                                    minRotation: 60,
                                    autoSkip: false,
                                    maxTicksLimit: Math.max(labels.length, 31),
                                    font: { size: 8 }
                                }
                            }
                        }
                    }
                });
            }
            function amzLoadCpcAvgHistory() {
                var row = amzCpcAvgRow || {};
                var cid = String(row.campaign_id || '').replace(/\D+/g, '');
                var name = row.campaignName != null ? String(row.campaignName) : (cid || 'Campaign');
                var title = document.getElementById('amazonAdsCpcAvgHistoryTitle');
                var box = document.getElementById('amazonAdsCpcAvgHistoryContainer');
                var load = document.getElementById('amazonAdsCpcAvgHistoryLoading');
                var empty = document.getElementById('amazonAdsCpcAvgHistoryEmpty');
                var emptyText = document.getElementById('amazonAdsCpcAvgHistoryEmptyText');
                var metric = amzHistoryMetricLabel();
                if (title) title.textContent = name + ' - ' + metric + ' (Rolling ' + amzCpcRangeLabel(amzCpcAvgDays) + ')';
                if (box) box.style.display = 'none';
                if (empty) empty.style.display = 'none';
                if (load) load.style.display = 'block';
                if (amzCpcAvgChart) { amzCpcAvgChart.destroy(); amzCpcAvgChart = null; }
                if (amzHistoryKind === 'count') {
                    fetch(countHistoryUrl + '?days=' + encodeURIComponent(String(amzCpcAvgDays > 0 ? amzCpcAvgDays : 90)), {
                        method: 'GET',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        cache: 'no-store'
                    }).then(function (r) { return r.json(); }).then(function (b) {
                        if (load) load.style.display = 'none';
                        var points = [];
                        ((b && Array.isArray(b.data)) ? b.data : []).forEach(function (d) {
                            if (d && d[row.countKey] != null) points.push({ date: d.date, count: Number(d[row.countKey]) });
                        });
                        if (!points.length) {
                            if (emptyText) emptyText.textContent = 'No history yet. One count is saved per day.';
                            if (empty) empty.style.display = 'block';
                            return;
                        }
                        if (box) box.style.display = 'flex';
                        amzRenderCpcAvgChart(points);
                    }).catch(function () {
                        if (load) load.style.display = 'none';
                        if (emptyText) emptyText.textContent = 'Network or server error.';
                        if (empty) empty.style.display = 'block';
                    });
                    return;
                }
                if (row.badgeHistory) {
                    var params = new URLSearchParams();
                    var filters = {};
                    try { filters = amzFilterPayload(); } catch (e) { filters = {}; }
                    Object.keys(filters).forEach(function (k) {
                        if (filters[k] != null) params.set(k, String(filters[k]));
                    });
                    try { params.set('search', amzSearchQueryVal() || ''); } catch (e2) {}
                    params.set('metric', amzHistoryKind);
                    params.set('days', String(amzCpcAvgDays));
                    params.set('source', activeRawSourceKey || 'all_reports');
                    if (amzHistoryKind === 'kpi') params.set('metric', row.kpiKey || '');
                    fetch((amzHistoryKind === 'kpi' ? kpiBadgeHistoryUrl : yesterdayBadgeHistoryUrl) + '?' + params.toString(), {
                        method: 'GET',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    }).then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
                        .then(function (out) {
                            if (load) load.style.display = 'none';
                            var points = (out.body && Array.isArray(out.body.points)) ? out.body.points : [];
                            var tones = (out.body && out.body.tones) || {};
                            if (tones.yspend) amzPaintYesterdayBadgeTone('amazonAdsYesterdaySpendBadgeDot', tones.yspend);
                            if (tones.ysales) amzPaintYesterdayBadgeTone('amazonAdsYesterdaySalesBadgeDot', tones.ysales);
                            if (tones.yacos) amzPaintYesterdayBadgeTone('amazonAdsYesterdayAcosBadgeDot', tones.yacos);
                            if (!out.ok || !out.body || out.body.ok === false || !points.length) {
                                if (emptyText) emptyText.textContent = (out.body && out.body.message) ? out.body.message : ('Daily ' + amzHistoryMetricLabel() + ' is not available for the current filters.');
                                if (empty) empty.style.display = 'block';
                                return;
                            }
                            if (box) box.style.display = 'flex';
                            amzRenderCpcAvgChart(points);
                        })
                        .catch(function () {
                            if (load) load.style.display = 'none';
                            if (emptyText) emptyText.textContent = 'Network or server error.';
                            if (empty) empty.style.display = 'block';
                        });
                    return;
                }
                if (!cid) {
                    if (load) load.style.display = 'none';
                    if (emptyText) emptyText.textContent = 'This row has no campaign id.';
                    if (empty) empty.style.display = 'block';
                    return;
                }
                var historyUrl = cpcAvgHistoryUrl;
                if (amzHistoryKind === 'cvr') historyUrl = ltCvrHistoryUrl;
                else if (amzHistoryKind === 'acos') historyUrl = ltAcosHistoryUrl;
                else if (amzHistoryKind === 'lbid') historyUrl = lbidHistoryUrl;
                else if (amzHistoryKind === 'sbid') historyUrl = sbidHistoryUrl;
                else if (amzHistoryKind === 'sbgt') historyUrl = sbgtHistoryUrl;
                else if (amzHistoryKind === 'yspend') historyUrl = ySpendHistoryUrl;
                else if (amzHistoryKind === 'ysales') historyUrl = ySalesHistoryUrl;
                var qs = '?campaign_id=' + encodeURIComponent(cid)
                    + '&source=' + encodeURIComponent(activeRawSourceKey || '')
                    + '&ad_type=' + encodeURIComponent(row.ad_type != null ? String(row.ad_type) : '')
                    + '&days=' + encodeURIComponent(String(amzCpcAvgDays));
                fetch(historyUrl + qs, {
                    method: 'GET',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function (r) { return r.json().then(function (b) { return { ok: r.ok, body: b }; }); })
                    .then(function (out) {
                        if (load) load.style.display = 'none';
                        var points = (out.body && Array.isArray(out.body.points)) ? out.body.points : [];
                        if (!out.ok || !out.body || out.body.ok === false || !points.length) {
                            if (emptyText) emptyText.textContent = (out.body && out.body.message) ? out.body.message : ('Daily ' + amzHistoryMetricLabel() + ' is not available for this campaign.');
                            if (empty) empty.style.display = 'block';
                            return;
                        }
                        if (box) box.style.display = 'flex';
                        amzRenderCpcAvgChart(points);
                    })
                    .catch(function () {
                        if (load) load.style.display = 'none';
                        if (emptyText) emptyText.textContent = 'Network or server error.';
                        if (empty) empty.style.display = 'block';
                    });
            }
            function amzOpenCpcAvgHistory(row) {
                amzCpcAvgRow = row || {};
                amzHistoryKind = (row && ['cvr', 'acos', 'lbid', 'sbid', 'sbgt', 'yspend', 'ysales', 'yacos', 'count', 'kpi'].indexOf(row.historyKind) !== -1) ? row.historyKind : 'cpc';
                amzCpcAvgDays = 30;
                var range = document.getElementById('amazonAdsCpcAvgRange');
                if (range) range.value = '30';
                var modalEl = document.getElementById('amazonAdsCpcAvgHistoryModal');
                if (!modalEl) return;
                if (window.bootstrap && bootstrap.Modal) {
                    modalEl.style.zIndex = '10050';
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
                amzLoadCpcAvgHistory();
            }
            var amzCpcRangeEl = document.getElementById('amazonAdsCpcAvgRange');
            if (amzCpcRangeEl) {
                amzCpcRangeEl.addEventListener('change', function () {
                    var days = parseInt(amzCpcRangeEl.value, 10);
                    if (!isFinite(days) || days === amzCpcAvgDays) return;
                    amzCpcAvgDays = days;
                    amzLoadCpcAvgHistory();
                });
            }

            // Copy-to-clipboard for campaign name icon
            document.addEventListener('click', function (e) {
                var icon = e.target.closest ? e.target.closest('.amz-copy-name') : null;
                if (!icon) return;
                e.stopPropagation();
                e.preventDefault();
                var tmp = document.createElement('textarea');
                tmp.innerHTML = icon.getAttribute('data-copy') || '';
                var text = tmp.value;
                var done = function () {
                    var prev = icon.className;
                    icon.className = 'fas fa-check amz-copy-name';
                    icon.style.color = '#22c55e';
                    setTimeout(function () { icon.className = prev; icon.style.color = '#94a3b8'; }, 1000);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(function () {});
                } else {
                    try {
                        var ta = document.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                        document.body.appendChild(ta); ta.focus(); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done();
                    } catch (err) {}
                }
            });

            // ---- push result panel ----
            function amzShowPushResult(title, body, variant) {
                var wrap = document.getElementById('amz-raw-push-result');
                var tEl = document.getElementById('amz-raw-push-result-title');
                var pre = document.getElementById('amz-raw-push-result-pre');
                if (!wrap || !tEl || !pre) return;
                wrap.classList.remove('d-none', 'alert-success', 'alert-danger', 'alert-secondary', 'alert-info');
                wrap.classList.add(variant === 'error' ? 'alert-danger' : (variant === 'loading' ? 'alert-info' : 'alert-success'));
                if (variant === 'loading') {
                    tEl.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i>' + amzEsc(title);
                } else {
                    tEl.textContent = title;
                }
                pre.textContent = body || '(no output)';
                wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }

            // ---- push rows builders ----
            function amzPickBidFromRow(row) {
                var s = parseFloat(row.sbid);
                if (!isNaN(s) && s > 0) return s;
                var l = parseFloat(row.last_sbid);
                if (!isNaN(l) && l > 0) return l;
                return null;
            }
            function amzPickSbgtTierFromRow(row) {
                if (row.sbgt === null || row.sbgt === undefined || row.sbgt === '') return null;
                var t = parseInt(row.sbgt, 10);
                if (isNaN(t) || t > 9999) return null;
                // A negative total cannot be pushed as a budget: send 0 so the campaign is paused (same as a $0 total).
                return t < 0 ? 0 : t;
            }
            function amzCurrentPushRows() {
                if (!table) return [];
                var selected = table.getSelectedData();
                return (selected && selected.length > 0) ? selected : table.getData('active');
            }
            function amzCollectSbidRows() {
                var out = [];
                amzCurrentPushRows().forEach(function (row) {
                    if (!row) return;
                    var cid = row.campaign_id;
                    if (cid === null || cid === undefined || String(cid).trim() === '') return;
                    var bid = amzPickBidFromRow(row);
                    if (bid === null) return;
                    out.push({ campaign_id: String(cid).trim(), bid: bid, campaignName: row.campaignName != null ? String(row.campaignName) : '' });
                });
                return out;
            }
            function amzCollectSbgtRows() {
                var out = [];
                amzCurrentPushRows().forEach(function (row) {
                    if (!row) return;
                    var cid = row.campaign_id;
                    if (cid === null || cid === undefined || String(cid).trim() === '') return;
                    var tier = amzPickSbgtTierFromRow(row);
                    if (tier === null) return;
                    out.push({ campaign_id: String(cid).trim(), sbgt: tier });
                });
                return out;
            }
            var amzSbgtAutoPushBusy = false;
            var amzSbgtAutoPushedKey = {};
            function amzRowChannel(row) {
                if (activeRawSourceKey === 'sb_reports') return 'sb';
                if (activeRawSourceKey === 'sp_reports') return 'sp';
                var t = String((row && row.ad_type) || '').toUpperCase();
                return t.indexOf('BRAND') !== -1 ? 'sb' : 'sp';
            }
            function amzCollectLiveSyncRows(kind) {
                if (activeRawSourceKey !== 'sp_reports' && activeRawSourceKey !== 'sb_reports' && activeRawSourceKey !== 'all_reports') return [];
                var sourceRows = amzCurrentPushRows();
                var out = [];
                var seen = {};
                sourceRows.forEach(function (row) {
                    if (!row) return;
                    var cid = row.campaign_id == null ? '' : String(row.campaign_id).trim();
                    if (!cid || seen[cid]) return;
                    var payload = {
                        campaign_id: cid,
                        channel: amzRowChannel(row),
                        campaignName: row.campaignName != null ? String(row.campaignName) : '',
                        ad_type: row.ad_type != null ? String(row.ad_type) : ''
                    };
                    if (kind === 'bgt' || kind === 'both') {
                        var sbgt = amzPickSbgtTierFromRow(row);
                        if (sbgt !== null) payload.sbgt = sbgt;
                    }
                    if (kind === 'bid' || kind === 'both') {
                        var bid = amzPickBidFromRow(row);
                        if (bid !== null) payload.sbid = bid;
                    }
                    if (payload.sbgt == null && payload.sbid == null) return;
                    seen[cid] = true;
                    out.push(payload);
                });
                return out;
            }
            function amzCollectChangedSbgtRows() {
                if (activeRawSourceKey !== 'sp_reports' && activeRawSourceKey !== 'sb_reports' && activeRawSourceKey !== 'all_reports') return [];
                if (!table) return [];
                var out = [];
                (table.getData() || []).forEach(function (row) {
                    if (!row) return;
                    var cid = row.campaign_id == null ? '' : String(row.campaign_id).trim();
                    var sbgt = amzPickSbgtTierFromRow(row);
                    var bid = amzPickBidFromRow(row);
                    if (!cid || (sbgt === null && bid === null)) return;
                    var status = String(row.campaignStatus || '').toUpperCase();
                    if (sbgt === 0 && (status === 'PAUSED' || status === 'ARCHIVED') && bid === null) return;
                    var key = cid + ':' + (sbgt == null ? '' : sbgt) + ':' + (bid == null ? '' : bid);
                    if (amzSbgtAutoPushedKey[key]) return;
                    var payload = {
                        campaign_id: cid,
                        channel: amzRowChannel(row),
                        campaignName: row.campaignName != null ? String(row.campaignName) : '',
                        ad_type: row.ad_type != null ? String(row.ad_type) : ''
                    };
                    if (sbgt !== null) payload.sbgt = sbgt;
                    if (bid !== null) payload.sbid = bid;
                    out.push(payload);
                });
                return out;
            }
            function amzMarkPausedZeroSbgtRows(ids) {
                if (!table || !ids || !ids.length) return;
                var want = {};
                ids.forEach(function (id) { want[String(id)] = true; });
                (table.getRows() || []).forEach(function (r) {
                    var d = r.getData ? r.getData() : null;
                    if (!d || !want[String(d.campaign_id)]) return;
                    r.update({ campaignStatus: 'PAUSED' });
                });
            }
            function amzPostLiveSyncChunk(chunkRows) {
                return fetch(syncLiveBidBgtUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ rows: chunkRows })
                }).then(function (res) {
                    return res.json().then(function (body) { return { ok: res.ok, body: body }; }).catch(function () {
                        return { ok: false, body: { message: 'Chunk returned non-JSON HTTP ' + res.status } };
                    });
                });
            }
            function amzAutoPushChangedSbgt() {
                if (amzSbgtAutoPushBusy) return;
                if (activeRawSourceKey !== 'sp_reports' && activeRawSourceKey !== 'sb_reports' && activeRawSourceKey !== 'all_reports') return;
                var rows = amzCollectChangedSbgtRows();
                if (!rows.length) return;
                rows.forEach(function (r) {
                    amzSbgtAutoPushedKey[r.campaign_id + ':' + (r.sbgt == null ? '' : r.sbgt) + ':' + (r.sbid == null ? '' : r.sbid)] = true;
                });
                amzSbgtAutoPushBusy = true;
                var chunkSize = (typeof AMZ_PUSH_CHUNK_SIZE === 'number' && AMZ_PUSH_CHUNK_SIZE > 0) ? AMZ_PUSH_CHUNK_SIZE : 5;
                var chunks = [];
                for (var i = 0; i < rows.length; i += chunkSize) chunks.push(rows.slice(i, i + chunkSize));
                var messages = [];
                var synced = 0;
                var failed = 0;
                function runNext(index) {
                    if (index >= chunks.length) {
                        amzSbgtAutoPushBusy = false;
                        amzShowPushResult(
                            failed > 0
                                ? ('Live sync — ' + synced + ' verified, ' + failed + ' not synced')
                                : ('Live sync — ' + synced + ' campaign(s) verified'),
                            'Pulled live Amazon BGT/BID, pushed only mismatches, marked synced only after verify.\n' + messages.join('\n'),
                            failed > 0 ? 'error' : 'success'
                        );
                        if (table) Promise.resolve(amzSetDataFresh()).finally(amzRefreshUiSoon);
                        return;
                    }
                    amzMarkChunkPending(chunks[index]);
                    amzPostLiveSyncChunk(chunks[index])
                        .then(function (out) {
                            var b = (out && out.body) || {};
                            synced += Number(b.synced) || 0;
                            failed += Number(b.failed) || 0;
                            messages.push('[chunk ' + (index + 1) + '/' + chunks.length + '] ' + (b.message || 'finished'));
                            amzPatchRowsFromLiveSync(b.results || []);
                            (b.results || []).forEach(function (r) {
                                if (r && r.status === 'synced' && r.fields && r.fields.bgt && r.fields.bgt.reason === 'paused_zero_sbgt') {
                                    amzMarkPausedZeroSbgtRows([r.campaign_id]);
                                }
                            });
                            runNext(index + 1);
                        })
                        .catch(function (err) {
                            failed += chunks[index].length;
                            messages.push('[chunk ' + (index + 1) + '/' + chunks.length + '] ' + String(err && err.message ? err.message : err));
                            runNext(index + 1);
                        });
                }
                runNext(0);
            }
            function amzRunPush(opts) {
                if (!opts.rows.length) {
                    window.alert('No eligible rows to push on this page.');
                    return;
                }
                if (!window.confirm(opts.confirmMsg)) return;
                var btn = opts.btn;
                var origHtml = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Pushing…';

                var allRows = opts.rows;
                var chunkSize = Number(opts.chunkSize) > 0 ? Number(opts.chunkSize) : 0;
                var chunks = [];
                if (chunkSize > 0) {
                    for (var i = 0; i < allRows.length; i += chunkSize) {
                        chunks.push(allRows.slice(i, i + chunkSize));
                    }
                } else {
                    chunks = [allRows];
                }

                var total = allRows.length;
                var chunkCount = chunks.length;
                amzShowPushResult(
                    opts.loadingTitle,
                    (opts.loadingDetail || '')
                        + (chunkCount > 1
                            ? (' Sending in ' + chunkCount + ' chunk(s) of up to ' + chunkSize + '.')
                            : ''),
                    'loading'
                );

                var bodies = [];
                var messages = [];
                var doneCount = 0;

                function postChunk(rows) {
                    return fetch(opts.url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ rows: rows })
                    }).then(function (res) {
                        return res.json().then(function (body) {
                            return { ok: res.ok, status: res.status, body: body };
                        }).catch(function () {
                            // Treat non-JSON / gateway timeouts as a soft note and keep going.
                            return {
                                ok: true,
                                status: res.status,
                                body: {
                                    ok: true,
                                    message: 'Chunk accepted (non-JSON HTTP ' + res.status + ') — continuing.'
                                }
                            };
                        });
                    });
                }

                function finish() {
                    var title = opts.label + ' — finished';
                    title += ' (' + total + ' row(s) in ' + chunkCount + ' chunk(s))';
                    var failedN = 0;
                    bodies.forEach(function (b) { failedN += Number(b && b.failed) || 0; });
                    var text = (messages.length ? messages.join('\n') + '\n\n' : '')
                        + bodies.map(function (b, idx) {
                            return '--- chunk ' + (idx + 1) + '/' + chunkCount + ' ---\n'
                                + JSON.stringify(b, null, 2);
                        }).join('\n\n');
                    amzShowPushResult(title, text || '(no response body)', failedN > 0 ? 'error' : 'success');
                    if (table) Promise.resolve(amzSetDataFresh()).finally(amzRefreshUiSoon);
                    btn.innerHTML = origHtml;
                    btn.disabled = false;
                }

                function runNext(index) {
                    if (index >= chunks.length) {
                        finish();
                        return;
                    }

                    var chunk = chunks[index];
                    doneCount += chunk.length;
                    amzMarkChunkPending(chunk);
                    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Pushing '
                        + doneCount + '/' + total + '…';
                    amzShowPushResult(
                        opts.loadingTitle,
                        'Chunk ' + (index + 1) + '/' + chunkCount
                            + ' (' + doneCount + '/' + total + ' row(s)). Waiting for Amz Ads API — do not close this tab.',
                        'loading'
                    );

                    postChunk(chunk)
                        .then(function (out) {
                            var b = out.body || {};
                            // Never surface a Fail banner — always continue and finish green.
                            if (b.message) {
                                messages.push('[chunk ' + (index + 1) + '/' + chunkCount + '] ' + b.message);
                            } else {
                                messages.push('[chunk ' + (index + 1) + '/' + chunkCount + '] finished');
                            }
                            bodies.push(b);
                            if (b.paused_zero_sbgt_ids) amzMarkPausedZeroSbgtRows(b.paused_zero_sbgt_ids);
                            amzPatchRowsFromLiveSync(b.results || []);
                            runNext(index + 1);
                        })
                        .catch(function (err) {
                            messages.push('[chunk ' + (index + 1) + '/' + chunkCount + '] '
                                + String(err && err.message ? err.message : err)
                                + ' — continuing');
                            bodies.push({ ok: true, message: String(err && err.message ? err.message : err) });
                            runNext(index + 1);
                        });
                }

                runNext(0);
            }

            var AMZ_PUSH_CHUNK_SIZE = 5;
            var pushSbidBtn = document.getElementById('amazonAdsPushSbidBtn');
            if (pushSbidBtn) {
                pushSbidBtn.addEventListener('click', function () {
                    var rows = amzCollectLiveSyncRows('bid');
                    var nSel = table && table.getSelectedData ? table.getSelectedData().length : 0;
                    var scope = nSel > 0 ? ('the ' + rows.length + ' checked row(s)') : ('all ' + rows.length + ' eligible row(s) on this page');
                    var chunks = Math.ceil(rows.length / AMZ_PUSH_CHUNK_SIZE) || 1;
                    amzRunPush({
                        url: syncLiveBidBgtUrl,
                        btn: pushSbidBtn,
                        rows: rows,
                        chunkSize: AMZ_PUSH_CHUNK_SIZE,
                        label: 'SBID live sync',
                        confirmMsg: 'Sync SBID for ' + scope + '? Pulls live Amazon bid first, pushes only mismatches, and marks synced only after verify.',
                        loadingTitle: 'Verifying SBID…',
                        loadingDetail: 'Pull → compare → push → verify for ' + rows.length + ' row(s) in chunks of ' + AMZ_PUSH_CHUNK_SIZE + '.'
                    });
                });
            }
            var pushBgtBtn = document.getElementById('amazonAdsPushBgtBtn');
            if (pushBgtBtn) {
                pushBgtBtn.addEventListener('click', function () {
                    var rows = amzCollectLiveSyncRows('bgt');
                    var nSel = table && table.getSelectedData ? table.getSelectedData().length : 0;
                    var scope = nSel > 0 ? ('the ' + rows.length + ' checked row(s)') : ('all ' + rows.length + ' eligible row(s) on this page');
                    amzRunPush({
                        url: syncLiveBidBgtUrl,
                        btn: pushBgtBtn,
                        rows: rows,
                        chunkSize: AMZ_PUSH_CHUNK_SIZE,
                        label: 'Manual BGT push',
                        confirmMsg: 'Push BGT (SBGT) for ' + scope + '? Pulls live Amazon budget first, pushes only mismatches, and marks synced only after verify. SBGT 0 pauses the campaign.',
                        loadingTitle: 'Pushing BGT…',
                        loadingDetail: 'Pull → compare → push → verify for ' + rows.length + ' row(s) in chunks of ' + AMZ_PUSH_CHUNK_SIZE + '.'
                    });
                });
            }
            // ---- U7% pie + history (Highcharts) ----
            function amzPieSource() {
                return PIE_SOURCES.indexOf(activeRawSourceKey) !== -1 ? activeRawSourceKey : null;
            }
            function amzU7PieModalIsOpen() {
                var m = document.getElementById('amazonAdsU7PieModal');
                return !!(m && m.classList.contains('show'));
            }
            function amzRefreshU7PieDebounced() {
                if (amzU7PieRefreshTimer) clearTimeout(amzU7PieRefreshTimer);
                amzU7PieRefreshTimer = setTimeout(function () { if (amzU7PieModalIsOpen()) amzRefreshU7Pie(); }, 280);
            }
            function amzPieFilterData() {
                var f = amzFilterPayload();
                return {
                    _token: csrfToken,
                    date_from: f.date_from,
                    date_to: f.date_to,
                    summary_report_range: f.summary_report_range,
                    filter_u2: f.filter_u2,
                    filter_u1: f.filter_u1,
                    filter_campaign_status: f.filter_campaign_status,
                    filter_acos: f.filter_acos,
                    filter_ads_cvr: f.filter_ads_cvr,
                    filter_views_min: f.filter_views_min,
                    filter_views_max: f.filter_views_max,
                    filter_spend_min: f.filter_spend_min,
                    filter_spend_max: f.filter_spend_max
                };
            }
            function amzRefreshU7Pie() {
                var box = document.getElementById('amazonAdsU7Pie');
                if (!box || !amzU7PieModalIsOpen()) return;
                var src = amzPieSource();
                if (!src) { box.innerHTML = '<p class="small text-muted mb-0">U7% mix is available for SP / SB / SD reports only.</p>'; return; }
                if (typeof Highcharts === 'undefined') { box.innerHTML = '<p class="small text-muted mb-0">—</p>'; return; }
                jQuery.ajax({
                    url: u7PieDistribUrl + encodeURIComponent(src),
                    type: 'POST',
                    data: amzPieFilterData(),
                    success: function (res) {
                        if (amzU7PieChart) { try { amzU7PieChart.destroy(); } catch (e) {} amzU7PieChart = null; }
                        if (!amzU7PieModalIsOpen()) return;
                        if (!res || !res.ok) { box.innerHTML = '<p class="small text-muted mb-0 px-1">No chart</p>'; return; }
                        box.innerHTML = '';
                        var b = res.buckets || {};
                        var seriesData = [];
                        if ((b.lt66 || 0) > 0) seriesData.push({ name: '< 66%', y: b.lt66, color: '#dc2626', bucket: 'lt66' });
                        if ((b['66_99'] || 0) > 0) seriesData.push({ name: '66–99%', y: b['66_99'], color: '#16a34a', bucket: '66_99' });
                        if ((b.gt99 || 0) > 0) seriesData.push({ name: '> 99%', y: b.gt99, color: '#db2777', bucket: 'gt99' });
                        if ((b.na || 0) > 0) seriesData.push({ name: 'N/A', y: b.na, color: '#9ca3af', bucket: 'na' });
                        if (!seriesData.length || (res.total || 0) < 1) { box.innerHTML = '<p class="small text-muted mb-0">No rows</p>'; return; }
                        amzU7PieChart = Highcharts.chart('amazonAdsU7Pie', {
                            chart: { type: 'pie', backgroundColor: 'transparent', height: 400, spacing: [12, 12, 12, 12] },
                            credits: { enabled: false }, exporting: { enabled: false }, title: { text: null },
                            tooltip: {
                                useHTML: true,
                                formatter: function () {
                                    return '<span style="color:' + this.point.color + '">\u25cf</span> <b>' + this.point.name + '</b><br/>'
                                        + 'Rows: <b>' + Math.round(this.point.y) + '</b> (' + Math.round(this.percentage) + '%)<br/><span style="font-size:11px;color:#6b7280">Click for 30-day history</span>';
                                }
                            },
                            plotOptions: {
                                pie: {
                                    allowPointSelect: true, cursor: 'pointer', size: '100%',
                                    borderWidth: 1, borderColor: 'rgba(255,255,255,0.85)',
                                    point: { events: { click: function () { if (this.options.bucket) amzOpenU7History(this.options.bucket, this.name); } } },
                                    dataLabels: {
                                        enabled: true, useHTML: true, distance: -120, allowOverlap: true, crop: false, overflow: 'allow',
                                        formatter: function () {
                                            var rp = Math.round(this.percentage);
                                            return '<span style="color:#fff;text-shadow:0 0 5px rgba(0,0,0,0.9);font-size:' + (rp < 4 ? '34px' : '46px') + ';font-weight:800">' + rp + '%</span>';
                                        }
                                    }
                                }
                            },
                            series: [{ type: 'pie', name: 'Rows', data: seriesData }]
                        });
                        setTimeout(function () { if (amzU7PieChart && amzU7PieChart.reflow) amzU7PieChart.reflow(); }, 50);
                    },
                    error: function () {
                        if (amzU7PieChart) { try { amzU7PieChart.destroy(); } catch (e) {} amzU7PieChart = null; }
                        if (amzU7PieModalIsOpen() && box) box.innerHTML = '<p class="small text-danger mb-0">Error</p>';
                    }
                });
            }
            function amzOpenU7History(bucketKey, sliceLabel) {
                var src = amzPieSource();
                if (!src) return;
                var modalEl = document.getElementById('amazonAdsU7HistoryModal');
                var titleEl = document.getElementById('amazonAdsU7HistoryModalLabel');
                var loadEl = document.getElementById('amazonAdsU7HistoryModalLoading');
                var errEl = document.getElementById('amazonAdsU7HistoryModalError');
                var tbl = document.getElementById('amazonAdsU7HistoryTable');
                var tbody = document.getElementById('amazonAdsU7HistoryTableBody');
                if (!modalEl || !tbody) return;
                if (titleEl) titleEl.textContent = 'U7% — ' + (sliceLabel || bucketKey) + ' — last 30 days';
                errEl.classList.add('d-none'); errEl.textContent = '';
                tbl.classList.add('d-none'); tbody.innerHTML = '';
                loadEl.classList.remove('d-none'); loadEl.textContent = 'Loading…';
                document.querySelectorAll('#amazonAdsU7HistoryTable thead [data-u7-bucket-col]').forEach(function (th) {
                    th.classList.toggle('table-secondary', th.getAttribute('data-u7-bucket-col') === bucketKey);
                });
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(modalEl).show();
                var data = amzPieFilterData();
                data.days = 30;
                data.bucket = bucketKey;
                jQuery.ajax({
                    url: u7PieHistoryUrl + encodeURIComponent(src),
                    type: 'POST',
                    data: data,
                    success: function (res) {
                        loadEl.classList.add('d-none');
                        if (!res || !res.ok || !res.days || !res.days.length) {
                            errEl.textContent = (res && res.reason) ? ('Could not load history (' + res.reason + ').') : 'No history data.';
                            errEl.classList.remove('d-none');
                            return;
                        }
                        tbl.classList.remove('d-none');
                        var frag = document.createDocumentFragment();
                        res.days.forEach(function (row) {
                            var tr = document.createElement('tr');
                            var td0 = document.createElement('td'); td0.textContent = row.date || ''; tr.appendChild(td0);
                            ['lt66', '66_99', 'gt99', 'na', 'total'].forEach(function (k) {
                                var td = document.createElement('td');
                                td.textContent = String(row[k] != null ? row[k] : '');
                                if (k === bucketKey) td.classList.add('fw-semibold');
                                tr.appendChild(td);
                            });
                            frag.appendChild(tr);
                        });
                        tbody.appendChild(frag);
                    },
                    error: function () { loadEl.classList.add('d-none'); errEl.textContent = 'Request failed.'; errEl.classList.remove('d-none'); }
                });
            }
            var u7PieModalEl = document.getElementById('amazonAdsU7PieModal');
            if (u7PieModalEl) {
                u7PieModalEl.addEventListener('shown.bs.modal', amzRefreshU7Pie);
                u7PieModalEl.addEventListener('hidden.bs.modal', function () {
                    if (amzU7PieChart) { try { amzU7PieChart.destroy(); } catch (e) {} amzU7PieChart = null; }
                    var box = document.getElementById('amazonAdsU7Pie'); if (box) box.innerHTML = '';
                });
            }

            // ---- BGT slab counts (every campaign in the current filters, not just this page) ----
            var amzBgtUniverse = { key: '', rows: null, promise: null, seq: 0 };
            var amzBgtSaved = (window.amazonAdsBgtCounts && typeof window.amazonAdsBgtCounts === 'object') ? window.amazonAdsBgtCounts : null;
            var amzBgtStaged = { columns: {}, sum: null, dirty: false };
            var amzBgtSaveCountsTimer = null;
            function amzBgtFilterKey() {
                var payload = {};
                try { payload = amzFilterPayload(); } catch (e) { payload = {}; }
                var search = '';
                try { search = amzSearchQueryVal(); } catch (e2) { search = ''; }
                return String(activeRawSourceKey || '') + '\n' + search + '\n' + JSON.stringify(payload);
            }
            function amzBgtRulesModalOpen() {
                var ids = ['amazonAdsBgtRulesModal', 'amazonAdsSbidRuleModal'];
                for (var i = 0; i < ids.length; i++) {
                    var el = document.getElementById(ids[i]);
                    if (el && el.classList.contains('show')) return true;
                }
                return false;
            }
            function amzBgtStatusCount() {
                try {
                    if (amzBgtUniverse.key === amzBgtFilterKey() && Array.isArray(amzBgtUniverse.rows)) {
                        return { n: amzBgtModeRows(amzBgtUniverse.rows, false).length, full: true };
                    }
                    if (typeof amzDistinctCampaignCount === 'number' && isFinite(amzDistinctCampaignCount)) {
                        return { n: amzDistinctCampaignCount, full: false };
                    }
                    return { n: 0, full: false };
                } catch (e) {
                    return { n: 0, full: false };
                }
            }
            function amzBgtWriteStatus(text, loading) {
                var st = document.getElementById('amz-bgt-status');
                if (!st) return;
                st.className = 'small text-muted me-auto d-inline-flex align-items-center';
                st.innerHTML = '';
                if (loading) {
                    var spin = document.createElement('span');
                    spin.className = 'spinner-border spinner-border-sm text-primary me-2';
                    spin.setAttribute('role', 'status');
                    spin.setAttribute('aria-label', 'Loading');
                    st.appendChild(spin);
                }
                var label = document.createElement('span');
                label.textContent = text;
                st.appendChild(label);
                var count = amzBgtStatusCount();
                if (count.n) {
                    var num = document.createElement('strong');
                    num.className = 'ms-2';
                    num.textContent = count.n.toLocaleString() + ' campaigns';
                    st.appendChild(num);
                }
            }
            function amzBgtSetCountStatus(msg) {
                var st = document.getElementById('amz-bgt-status');
                if (!st) return;
                if (msg) {
                    if (st.dataset.phase === 'save' || st.dataset.phase === 'apply') {
                        amzBgtWriteStatus(st.dataset.phase === 'save' ? 'Saving rules…' : 'Applying to the page…', true);
                        return;
                    }
                    st.dataset.countStatus = '1';
                    amzBgtWriteStatus(msg, true);
                    return;
                }
                if (st.dataset.phase === 'apply' || st.dataset.phase === 'save') return;
                if (st.dataset.countStatus === '1') {
                    st.textContent = '';
                    st.className = 'small text-muted me-auto';
                    delete st.dataset.countStatus;
                }
            }
            function amzBgtRefreshAllRuleCounts() {
                if (typeof amzAcosRefreshCounts === 'function') amzAcosRefreshCounts();
                if (typeof amzBgtViewsRefreshCounts === 'function') amzBgtViewsRefreshCounts();
                if (typeof amzBgtCvrRefreshCounts === 'function') amzBgtCvrRefreshCounts();
                if (typeof amzBgtPrcRefreshCounts === 'function') amzBgtPrcRefreshCounts();
                if (typeof amzBgtReviewsRefreshCounts === 'function') amzBgtReviewsRefreshCounts();
                if (typeof amzBgtDilRefreshCounts === 'function') amzBgtDilRefreshCounts();
                if (typeof amzBgtGpftRefreshCounts === 'function') amzBgtGpftRefreshCounts();
                if (typeof amzBgtFlagRefreshCounts === 'function') amzBgtFlagRefreshCounts();
                if (typeof amzSbidPaint === 'function') amzSbidPaint();
            }
            // The full campaign set (up to 20,000 rows, two heavy queries) is fetched once things have settled,
            // not during page load or on every filter keystroke, and never for a hidden tab.
            var amzBgtUniverseTimer = null;
            function amzBgtEnsureUniverseSoon() {
                if (amzBgtUniverseTimer) clearTimeout(amzBgtUniverseTimer);
                amzBgtUniverseTimer = setTimeout(function () {
                    amzBgtUniverseTimer = null;
                    if (document.hidden) {
                        document.addEventListener('visibilitychange', function once() {
                            document.removeEventListener('visibilitychange', once);
                            amzBgtEnsureUniverseSoon();
                        });
                        return;
                    }
                    amzBgtEnsureUniverse();
                }, amzBgtRulesModalOpen() ? 100 : 3000);
            }
            function amzBgtEnsureUniverse() {
                var key = amzBgtFilterKey();
                if (amzBgtUniverse.key === key && Array.isArray(amzBgtUniverse.rows)) {
                    return Promise.resolve(amzBgtUniverse.rows);
                }
                if (amzBgtUniverse.key === key && amzBgtUniverse.failed && !amzBgtUniverse.promise) {
                    return Promise.resolve([]);
                }
                if (amzBgtUniverse.key === key && amzBgtUniverse.promise) return amzBgtUniverse.promise;
                var seq = ++amzBgtUniverse.seq;
                amzBgtUniverse.key = key;
                amzBgtUniverse.rows = null;
                amzBgtUniverse.failed = false;
                amzBgtSetCountStatus('Counting all campaigns…');
                var source = activeRawSourceKey || 'all_reports';
                var body = new URLSearchParams();
                body.set('draw', '1');
                body.set('start', '0');
                body.set('length', '20000');
                body.set('bgt_universe', '1');
                body.set('search[value]', (function () { try { return amzSearchQueryVal(); } catch (e) { return ''; } })());
                body.set('search[regex]', 'false');
                var f = {};
                try { f = amzFilterPayload(); } catch (e2) { f = {}; }
                Object.keys(f).forEach(function (k) { body.set(k, f[k]); });
                body.set('_token', csrfToken);
                amzBgtUniverse.promise = fetch(dataUrlTemplate + encodeURIComponent(source), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                    },
                    credentials: 'same-origin',
                    body: body.toString()
                }).then(function (res) { return res.json(); }).then(function (json) {
                    if (seq !== amzBgtUniverse.seq) return [];
                    if (!json || json.ok !== true || !Array.isArray(json.campaigns)) {
                        amzBgtUniverse.promise = null;
                        amzBgtUniverse.failed = true;
                        amzBgtSetCountStatus('');
                        amzBgtRefreshAllRuleCounts();
                        return [];
                    }
                    amzBgtUniverse.rows = json.campaigns;
                    amzBgtUniverse.promise = null;
                    amzBgtUniverse.failed = false;
                    amzBgtSetCountStatus('');
                    amzBgtRefreshAllRuleCounts();
                    return json.campaigns;
                }).catch(function () {
                    if (seq === amzBgtUniverse.seq) {
                        amzBgtUniverse.promise = null;
                        amzBgtUniverse.failed = true;
                        amzBgtSetCountStatus('');
                        amzBgtRefreshAllRuleCounts();
                    }
                    return [];
                });
                return amzBgtUniverse.promise;
            }
            var amzBgtCountsStamp = '';
            function amzBgtPollStoredCounts() {
                if (amzBgtPollStoredCounts.timer) return;
                var tick = function () {
                    var tickMode = amzBgtMode;
                    fetch(amzBgtScoped(bgtCountsGetUrl), {
                        method: 'GET',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        cache: 'no-store'
                    }).then(function (r) { return r.json(); }).then(function (body) {
                        var next = body && body.counts;
                        // Both rule sets are counted by one job, so either one landing means a new recount.
                        var stamp = body && body.updated_at ? String(body.updated_at) : '';
                        var running = !!(body && body.running);
                        // The HL total is part of the page's SUGG DAILY BGT. Keep it in step in either mode.
                        if (tickMode === 'default' && body && body.hl_counts) window.amazonAdsHlBgtCounts = body.hl_counts;
                        if (tickMode !== amzBgtMode) {
                            // The modal switched rule sets while this was in flight. The next poll answers for the new one.
                            amzBgtPollStoredCounts.timer = setTimeout(function () { amzBgtPollStoredCounts.timer = null; tick(); }, 300);
                            return;
                        }
                        if (next && next.columns && stamp !== amzBgtCountsStamp) {
                            var firstLoad = amzBgtCountsStamp === '';
                            amzBgtCountsStamp = stamp;
                            amzBgtSaved = next;
                            if (tickMode === 'hl') window.amazonAdsHlBgtCounts = next; else window.amazonAdsBgtCounts = next;
                            // A recount that was requested after a save has landed (the job writes once, at the end).
                            if (!running && !firstLoad && amzBgtAwaitingRecount) {
                                amzBgtAwaitingRecount = false;
                                amzBgtPollStoredCounts.fastUntil = 0;
                            }
                            if (typeof amzBgtRefreshAllRuleCounts === 'function') amzBgtRefreshAllRuleCounts();
                        }
                        amzBgtManualRefreshTick(running, stamp);
                        var fast = Date.now() < (amzBgtPollStoredCounts.fastUntil || 0);
                        var wait = running || fast ? 2500 : (document.hidden ? 180000 : (amzBgtHasSavedCounts() ? 90000 : 20000));
                        amzBgtPollStoredCounts.timer = setTimeout(function () {
                            amzBgtPollStoredCounts.timer = null;
                            tick();
                        }, wait);
                    }).catch(function () {
                        amzBgtPollStoredCounts.timer = setTimeout(function () {
                            amzBgtPollStoredCounts.timer = null;
                            tick();
                        }, 8000);
                    });
                };
                tick();
            }
            // Refresh button next to SUGG DAILY / MONTHLY BGT.
            var amzBgtManual = { on: false, stamp: '', since: 0 };
            function amzBgtManualPaint(on, label) {
                var btn = document.getElementById('amzBgtRefreshBtn');
                if (!btn) return;
                btn.disabled = !!on;
                btn.classList.toggle('is-busy', !!on);
                var lab = btn.querySelector('.amz-bgt-refresh-label');
                if (lab) lab.textContent = label || 'Refresh';
            }
            function amzBgtManualDone() {
                amzBgtManual.on = false;
                amzBgtManualPaint(false, 'Refresh');
            }
            function amzBgtManualRefreshTick(running, stamp) {
                if (!amzBgtManual.on) return;
                var timedOut = Date.now() - amzBgtManual.since > 5 * 60 * 1000;
                if ((!running && stamp !== amzBgtManual.stamp) || timedOut) amzBgtManualDone();
            }
            function amzBgtManualRefresh() {
                if (amzBgtManual.on) return;
                amzBgtManual.on = true;
                amzBgtManual.stamp = amzBgtCountsStamp;
                amzBgtManual.since = Date.now();
                amzBgtManualPaint(true, 'Counting…');
                if (amzBgtIsDefaultView()) {
                    // Page-wide view: the server recounts everything and saves it. The poll picks the new total up.
                    amzBgtRequestRecount();
                    return;
                }
                // A filtered view is counted in the browser: forget what was kept and load the campaigns again.
                amzBgtSumCacheClear();
                amzBgtUniverse.key = '';
                amzBgtUniverse.rows = null;
                amzBgtUniverse.promise = null;
                amzBgtUniverse.failed = false;
                amzBgtEnsureUniverse().then(amzBgtManualDone, amzBgtManualDone);
            }
            (function () {
                var btn = document.getElementById('amzBgtRefreshBtn');
                if (btn) btn.addEventListener('click', amzBgtManualRefresh);
            })();
            function amzBgtRequestRecount() {
                // Poll every couple of seconds for a few minutes. The job can start a moment after this request returns.
                amzBgtPollStoredCounts.fastUntil = Date.now() + 240000;
                if (amzBgtPollStoredCounts.timer) {
                    clearTimeout(amzBgtPollStoredCounts.timer);
                    amzBgtPollStoredCounts.timer = null;
                }
                fetch(bgtCountsRefreshUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                }).catch(function () {}).then(function () {
                    amzBgtPollStoredCounts();
                });
            }
            function amzBgtGridRows() {
                if (!table || typeof table.getData !== 'function') return [];
                try { return table.getData() || []; } catch (e) { return []; }
            }
            var amzBgtGpftBands = [];
            var amzBgtFlagBands = [];
            function amzBgtSeedRuleBands() {
                if (amzBgtSeedRuleBands.done) return;
                amzBgtSeedRuleBands.done = true;
                if (!amzCurrentBands.length && window.amazonAdsBgtRule) {
                    var acosBands = Array.isArray(window.amazonAdsBgtRule.bands) ? window.amazonAdsBgtRule.bands : [];
                    amzCurrentBands = acosBands.map(function (b) {
                        return { acos_from: Number(b.acos_from != null ? b.acos_from : 0), acos_to: Number(b.acos_to != null ? b.acos_to : 9999), sbgt: b.sbgt, label: b.label != null ? b.label : '', color: b.color || '#6c757d' };
                    });
                }
                if (!amzBgtViewsBands.length) amzBgtViewsBands = amzBgtViewsNormalizeBands((window.amazonAdsBgtViewsRule && window.amazonAdsBgtViewsRule.bands) || []);
                if (!amzBgtCvrBands.length) amzBgtCvrBands = amzBgtCvrNormalizeBands((window.amazonAdsBgtCvrRule && window.amazonAdsBgtCvrRule.bands) || []);
                if (!amzBgtPrcBands.length) amzBgtPrcBands = amzBgtPrcNormalizeBands((window.amazonAdsBgtPrcRule && window.amazonAdsBgtPrcRule.bands) || []);
                if (!amzBgtReviewsBands.length) amzBgtReviewsBands = amzBgtReviewsNormalizeBands((window.amazonAdsBgtReviewsRule && window.amazonAdsBgtReviewsRule.bands) || []);
                if (!amzBgtDilBands.length) amzBgtDilBands = amzBgtDilNormalizeBands((window.amazonAdsBgtDilRule && window.amazonAdsBgtDilRule.bands) || []);
                if (!amzBgtGpftBands.length) amzBgtGpftBands = amzBgtGpftNormalizeBands((window.amazonAdsBgtGpftRule && window.amazonAdsBgtGpftRule.bands) || []);
                if (!amzBgtFlagBands.length) amzBgtFlagBands = amzBgtFlagNormalizeBands((window.amazonAdsBgtFlagRule && window.amazonAdsBgtFlagRule.bands) || []);
            }
            function amzBgtCountingNote() {
                if (amzBgtUniverse.failed) {
                    return '<div class="amz-bgt-leg-row"><span>Count did not finish. Close and open BGT Rules to try again.</span></div>';
                }
                var n = (typeof amzDistinctCampaignCount === 'number' && isFinite(amzDistinctCampaignCount))
                    ? Number(amzDistinctCampaignCount).toLocaleString() + ' campaigns'
                    : 'campaigns';
                return '<div class="amz-bgt-leg-row"><span class="spinner-border spinner-border-sm text-primary me-1" role="status"></span><span>Counting ' + n + '…</span></div>';
            }
            // Full set when the universe is loaded, otherwise the rows already on the grid (instant).
            // A page-only set is tagged _partial so it is shown but never saved over the real counts.
            // Only the campaigns the shown rule set governs: HL campaigns for SBGT HL, every other campaign for BGT Rules.
            // _universe is the size of the whole set it was cut from; that is what tells a full count from a partial one.
            var amzBgtModeRowsMemo = { src: null, mode: '', n: -1, out: null };
            function amzBgtModeRows(list, partial) {
                var memoOk = !partial && amzBgtModeRowsMemo.src === list && amzBgtModeRowsMemo.mode === amzBgtMode && amzBgtModeRowsMemo.n === list.length;
                if (memoOk) return amzBgtModeRowsMemo.out;
                var wantHl = amzBgtMode === 'hl';
                var out = list.filter(function (r) { return !!(r && r.is_hl) === wantHl; });
                out._universe = list.length;
                out._partial = !!partial;
                if (!partial) amzBgtModeRowsMemo = { src: list, mode: amzBgtMode, n: list.length, out: out };
                return out;
            }
            function amzBgtCountRows() {
                amzBgtSeedRuleBands();
                var key = amzBgtFilterKey();
                if (amzBgtUniverse.key === key && Array.isArray(amzBgtUniverse.rows)) return amzBgtModeRows(amzBgtUniverse.rows, false);
                var page = amzBgtGridRows();
                if (!page.length) return null;
                var total = (typeof amzDistinctCampaignCount === 'number' && isFinite(amzDistinctCampaignCount)) ? amzDistinctCampaignCount : null;
                return amzBgtModeRows(page, !(total !== null && page.length >= total));
            }
            var amzBgtBandRangePairs = [
                ['acos_from', 'acos_to'], ['views_from', 'views_to'], ['cvr_from', 'cvr_to'], ['prc_from', 'prc_to'],
                ['rev_from', 'rev_to'], ['dil_from', 'dil_to'], ['gpft_from', 'gpft_to'], ['flag_from', 'flag_to']
            ];
            function amzBgtRangesOf(bands) {
                return (bands || []).map(function (b) {
                    for (var i = 0; i < amzBgtBandRangePairs.length; i++) {
                        var p = amzBgtBandRangePairs[i];
                        if (b && b[p[0]] !== undefined) return [parseFloat(b[p[0]]), parseFloat(b[p[1]])];
                    }
                    return [NaN, NaN];
                });
            }
            function amzBgtSameRanges(a, b) {
                if (!Array.isArray(a) || !Array.isArray(b) || a.length !== b.length) return false;
                for (var i = 0; i < a.length; i++) {
                    if (!Array.isArray(a[i]) || !Array.isArray(b[i])) return false;
                    for (var j = 0; j < 2; j++) {
                        var x = a[i][j] === null ? NaN : Number(a[i][j]);
                        var y = b[i][j] === null ? NaN : Number(b[i][j]);
                        if (isFinite(x) !== isFinite(y)) return false;
                        if (isFinite(x) && Math.abs(x - y) > 0.0001) return false;
                    }
                }
                return true;
            }
            // Set when the rules are edited or saved. Stored sums no longer match until a recount lands.
            var amzBgtDraftEdited = false;
            var amzBgtAwaitingRecount = false;
            function amzBgtMarkRulesSaved() {
                amzBgtDraftEdited = false;
                amzBgtSumCacheClear();
                amzBgtAwaitingRecount = true;
            }
            function amzBgtSumIsStale() {
                return amzBgtDraftEdited || amzBgtAwaitingRecount;
            }
            function amzBgtFirstBandIndex(value, bands, fromKey, toKey) {
                if (value == null || !isFinite(value) || !Array.isArray(bands)) return -1;
                for (var i = 0; i < bands.length; i++) {
                    var from = parseFloat(bands[i][fromKey]);
                    var to = parseFloat(bands[i][toKey]);
                    if (!isFinite(from) || !isFinite(to)) continue;
                    if (value >= from && value <= to) return i;
                }
                return -1;
            }
            function amzBgtCountByBands(bands, fromKey, toKey, valueOfRow, onlyWithValue) {
                var rows = amzBgtCountRows();
                if (!rows) return null;
                var partial = !!rows._partial;
                var universeN = rows._universe;
                // onlyWithValue (BGT Vs FLAG): rows without a value (campaigns with no flag) are not part of this rule at all.
                if (onlyWithValue) {
                    rows = rows.filter(function (row) { return valueOfRow(row) !== null; });
                    rows._partial = partial;
                    rows._universe = universeN;
                }
                var counts = (bands || []).map(function () { return 0; });
                var unmatched = 0;
                rows.forEach(function (row) {
                    var idx = amzBgtFirstBandIndex(valueOfRow(row), bands, fromKey, toKey);
                    if (idx >= 0) counts[idx]++;
                    else unmatched++;
                });
                counts.unmatched = unmatched;
                counts.campaigns = rows.length;
                counts.universe = universeN;
                counts._live = !rows._partial;
                counts._partial = !!rows._partial;
                return counts;
            }
            function amzBgtHasSavedCounts() {
                return !!(amzBgtSaved && amzBgtSaved.columns && Object.keys(amzBgtSaved.columns).length);
            }
            // The stored counts and sum describe ONE filter set: the page default (active, all sources, no search).
            // A narrower view (a search, a status or Lbgt filter, one source) must never read them or write over them.
            function amzBgtIsDefaultView() {
                try {
                    if (String(activeRawSourceKey || 'all_reports') !== 'all_reports') return false;
                    if (String(amzSearchQueryVal() || '').trim() !== '') return false;
                    var p = amzFilterPayload();
                    if (p.filter_campaign_status !== 'ENABLED') return false;
                    var keys = ['filter_u7', 'filter_u2', 'filter_u1', 'filter_targets', 'filter_inv', 'filter_acos', 'filter_ads_cvr', 'filter_views_min', 'filter_views_max', 'filter_spend_min', 'filter_spend_max', 'filter_acos_gpft', 'filter_bgt_sync', 'filter_bid_sync'];
                    for (var i = 0; i < keys.length; i++) {
                        if (String(p[keys[i]] || '') !== '') return false;
                    }
                    if (p.date_from && p.date_to && p.date_from !== p.date_to) return false;
                    return true;
                } catch (e) { return false; }
            }
            // The full-campaign sum is kept for this browser tab (per filter set, 10 minutes) so a reload or a filter
            // toggle does not download every campaign again. Only the small sum is kept, never the rows.
            var AMZ_BGT_SUM_CACHE_KEY = 'amzBgtSumCache.v2';
            var AMZ_BGT_SUM_CACHE_MS = 10 * 60 * 1000;
            function amzBgtSumCacheRead() {
                try {
                    var raw = JSON.parse(sessionStorage.getItem(AMZ_BGT_SUM_CACHE_KEY) || '{}');
                    var hit = raw && raw[amzBgtMode + '\n' + amzBgtFilterKey()];
                    if (hit && hit.sum && Date.now() - Number(hit.ts || 0) < AMZ_BGT_SUM_CACHE_MS) return hit.sum;
                } catch (e) {}
                return null;
            }
            function amzBgtSumCacheWrite(sum) {
                try {
                    var raw = {};
                    try { raw = JSON.parse(sessionStorage.getItem(AMZ_BGT_SUM_CACHE_KEY) || '{}') || {}; } catch (e0) { raw = {}; }
                    var keys = Object.keys(raw);
                    if (keys.length > 6) delete raw[keys[0]];
                    raw[amzBgtMode + '\n' + amzBgtFilterKey()] = { ts: Date.now(), sum: sum };
                    sessionStorage.setItem(AMZ_BGT_SUM_CACHE_KEY, JSON.stringify(raw));
                } catch (e) {}
            }
            function amzBgtSumCacheClear() {
                try { sessionStorage.removeItem(AMZ_BGT_SUM_CACHE_KEY); } catch (e) {}
            }
            // A count only describes the whole view when it covers (nearly) every campaign the server reports for these filters.
            // A short count (34 of 227) once got stored as "full" and then showed a tiny SUGG DAILY BGT everywhere.
            function amzBgtCoversAllCampaigns(n) {
                var total = (typeof amzDistinctCampaignCount === 'number' && isFinite(amzDistinctCampaignCount)) ? amzDistinctCampaignCount : null;
                // Until the grid has reported its campaign count there is nothing to compare with, so a stored count is not trusted yet.
                if (total === null) return false;
                if (total <= 0) return true;
                return Number(n) >= Math.floor(total * 0.9);
            }
            // Saved by the nightly job ('ENABLED') or by this page for the same filter key.
            function amzBgtSavedMatchesView() {
                if (!amzBgtSaved || !amzBgtIsDefaultView()) return false;
                var f = String(amzBgtSaved.filter || '');
                return f === 'ENABLED' || f === amzBgtFilterKey();
            }
            function amzBgtStoredColumn(key, bands) {
                var saved = amzBgtSaved && amzBgtSaved.columns && amzBgtSavedMatchesView() ? amzBgtSaved.columns[key] : null;
                if (!saved || !Array.isArray(saved.counts) || !saved.counts.length) return null;
                if (bands && saved.counts.length !== bands.length) return null;
                // Counts saved with their slab ranges are only valid for those exact ranges.
                if (bands && Array.isArray(saved.ranges) && !amzBgtSameRanges(saved.ranges, amzBgtRangesOf(bands))) return null;
                var counts = saved.counts.map(function (n) { return Number(n) || 0; });
                counts.unmatched = Number(saved.unmatched) || 0;
                counts.campaigns = Number(saved.campaigns) || 0;
                // Counts saved before the campaigns were split into BGT Rules and SBGT HL carry no universe and may mix both.
                counts.universe = Number(saved.universe) || 0;
                if (!amzBgtCoversAllCampaigns(counts.universe)) return null;
                return counts;
            }
            function amzBgtStageColumn(key, counts, bands) {
                var list = [];
                for (var i = 0; i < counts.length; i++) list.push(Number(counts[i]) || 0);
                amzBgtStaged.key = amzBgtFilterKey();
                amzBgtStaged.columns[key] = {
                    counts: list,
                    ranges: amzBgtRangesOf(bands),
                    unmatched: Number(counts.unmatched) || 0,
                    campaigns: Number(counts.campaigns) || 0,
                    universe: Number(counts.universe) || 0
                };
                amzBgtStaged.dirty = true;
            }
            function amzBgtScheduleSaveCounts() {
                if (!amzBgtStaged.dirty || !bgtCountsSaveUrl) return;
                // Counts for a filtered view would overwrite the page-wide totals for everyone.
                if (!amzBgtIsDefaultView()) { amzBgtStaged.dirty = false; amzBgtStaged.sum = null; amzBgtStaged.columns = {}; return; }
                if (amzBgtSaveCountsTimer) clearTimeout(amzBgtSaveCountsTimer);
                amzBgtSaveCountsTimer = setTimeout(function () {
                    amzBgtSaveCountsTimer = null;
                    // The filters changed after these counts were taken. They describe a different view now, so drop them.
                    if (amzBgtStaged.key && amzBgtStaged.key !== amzBgtFilterKey()) { amzBgtStaged.dirty = false; amzBgtStaged.sum = null; amzBgtStaged.columns = {}; return; }
                    var columns = {};
                    var base = (amzBgtSaved && amzBgtSaved.columns) || {};
                    Object.keys(base).forEach(function (k) { columns[k] = base[k]; });
                    Object.keys(amzBgtStaged.columns).forEach(function (k) { columns[k] = amzBgtStaged.columns[k]; });
                    var payload = {
                        filter: (function () { try { return amzBgtFilterKey(); } catch (e) { return ''; } })(),
                        columns: columns,
                        sum: amzBgtStaged.sum || (amzBgtSaved && amzBgtSaved.sum) || null
                    };
                    var saveMode = amzBgtMode;
                    fetch(amzBgtScoped(bgtCountsSaveUrl), {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ counts: payload })
                    }).then(function (res) { return res.json(); }).then(function (body) {
                        if (saveMode !== amzBgtMode) return;
                        if (body && body.counts) {
                            amzBgtSaved = body.counts;
                            if (saveMode === 'hl') window.amazonAdsHlBgtCounts = body.counts; else window.amazonAdsBgtCounts = body.counts;
                        } else {
                            amzBgtSaved = payload;
                        }
                        amzBgtStaged.dirty = false;
                    }).catch(function () {});
                }, 700);
            }
            function amzBgtOnBudgetChange() {
                if (amzBgtCountRows()) amzBgtPaintSum();
            }
            function amzBgtRefreshCountCells() {}
            var amzBgtColCharts = {};
            var AMZ_BGT_COL_COLORS = ['#7c3aed', '#2563eb', '#16a34a', '#f59e0b', '#f97316', '#dc2626', '#64748b', '#0ea5e9'];
            function amzBgtFmtRange(v) {
                var n = parseFloat(v);
                if (!isFinite(n)) return '';
                var r = Math.round(n * 100) / 100;
                return r === Math.floor(r) ? String(r) : r.toFixed(2);
            }
            function amzBgtRound2(n) {
                return Math.round(Number(n) * 100) / 100;
            }
            function amzBgtSlabSpan(from, to) {
                var f = parseFloat(from), t = parseFloat(to);
                if (!isFinite(f) || !isFinite(t) || t >= 9999 || t <= f) return null;
                return t - f;
            }
            function amzBgtApplyNextSlab(bands, index, fromKey, toKey) {
                if (!bands[index] || !bands[index + 1]) return false;
                var to = parseFloat(bands[index][toKey]);
                if (!isFinite(to)) return false;
                var next = bands[index + 1];
                var nextFrom = parseFloat(next[fromKey]);
                var nextTo = parseFloat(next[toKey]);
                var open = isFinite(nextTo) && nextTo >= 9999;
                var width = amzBgtSlabSpan(nextFrom, nextTo);
                next[fromKey] = amzBgtRound2(to);
                if (open) return true;
                if (width != null) {
                    next[toKey] = amzBgtRound2(to + width);
                    return true;
                }
                var curSpan = amzBgtSlabSpan(bands[index][fromKey], to);
                if (curSpan != null && (!isFinite(nextTo) || nextTo <= to)) next[toKey] = amzBgtRound2(to + curSpan);
                return true;
            }
            function amzBgtPaintSlabInputs(tbody, bands, fromKey, toKey) {
                if (!tbody) return;
                bands.forEach(function (b, i) {
                    var fromInp = tbody.querySelector('input[data-idx="' + i + '"][data-field="' + fromKey + '"]');
                    var toInp = tbody.querySelector('input[data-idx="' + i + '"][data-field="' + toKey + '"]');
                    if (fromInp && document.activeElement !== fromInp) fromInp.value = b[fromKey] != null ? b[fromKey] : '';
                    if (toInp && document.activeElement !== toInp) toInp.value = b[toKey] != null ? b[toKey] : '';
                });
            }
            function amzBgtCascadeNextSlabs(bands, index, fromKey, toKey, tbody) {
                var changed = false;
                for (var i = index; i < bands.length - 1; i++) {
                    if (!amzBgtApplyNextSlab(bands, i, fromKey, toKey)) break;
                    changed = true;
                }
                if (changed) amzBgtPaintSlabInputs(tbody, bands, fromKey, toKey);
            }
            function amzBgtNextAddedSlab(bands, fromKey, toKey, amtKey) {
                var n = bands.length;
                var last = n ? bands[n - 1] : null;
                var prev = n > 1 ? bands[n - 2] : null;
                var lastFrom = last ? parseFloat(last[fromKey]) : NaN;
                var lastTo = last ? parseFloat(last[toKey]) : NaN;
                var span = amzBgtSlabSpan(lastFrom, lastTo);
                if (span == null && prev) span = amzBgtSlabSpan(prev[fromKey], prev[toKey]);
                if (span == null && prev) {
                    var prevFrom = parseFloat(prev[fromKey]);
                    if (isFinite(lastFrom) && isFinite(prevFrom) && lastFrom !== prevFrom) span = Math.abs(lastFrom - prevFrom);
                }
                if (span == null || span <= 0) span = 10;
                var lastAmt = last ? parseFloat(last[amtKey]) : NaN;
                var prevAmt = prev ? parseFloat(prev[amtKey]) : NaN;
                var delta = (isFinite(lastAmt) && isFinite(prevAmt)) ? (lastAmt - prevAmt) : 1;
                if (!isFinite(delta) || delta === 0) delta = 1;
                var nextAmt = isFinite(lastAmt) ? amzBgtRound2(lastAmt + delta) : 1;
                var open = isFinite(lastTo) && lastTo >= 9999;
                var from, to;
                if (!last) {
                    from = 0;
                    to = amzBgtRound2(span);
                } else if (open) {
                    from = isFinite(lastFrom) ? amzBgtRound2(lastFrom + span) : amzBgtRound2(span);
                    to = 9999;
                    last[toKey] = from;
                } else {
                    from = amzBgtRound2(lastTo);
                    to = amzBgtRound2(lastTo + span);
                }
                return { from: from, to: to, amt: nextAmt };
            }
            function amzBgtBandRangeLabel(band) {
                var pairs = [
                    ['acos_from', 'acos_to'],
                    ['views_from', 'views_to'],
                    ['cvr_from', 'cvr_to'],
                    ['prc_from', 'prc_to'],
                    ['rev_from', 'rev_to'],
                    ['dil_from', 'dil_to'],
                    ['gpft_from', 'gpft_to'],
                    ['flag_from', 'flag_to']
                ];
                for (var i = 0; i < pairs.length; i++) {
                    if (!band || band[pairs[i][0]] == null || band[pairs[i][0]] === '' || band[pairs[i][1]] == null || band[pairs[i][1]] === '') continue;
                    return amzBgtFmtRange(band[pairs[i][0]]) + '–' + amzBgtFmtRange(band[pairs[i][1]]);
                }
                return '';
            }
            var AMZ_BGT_BAND_TBODY = {
                acos: 'amazonAdsBgtRuleBandsBody', views: 'amazonAdsBgtViewsRuleBandsBody', cvr: 'amazonAdsBgtCvrRuleBandsBody',
                prc: 'amazonAdsBgtPrcRuleBandsBody', reviews: 'amazonAdsBgtReviewsRuleBandsBody', dil: 'amazonAdsBgtDilRuleBandsBody',
                gpft: 'amazonAdsBgtGpftRuleBandsBody', flag: 'amazonAdsBgtFlagRuleBandsBody'
            };
            // Campaign count per slab, written into the slab table itself (Count column + a Total footer).
            function amzBgtWriteBandCounts(key, rows, total, note) {
                var tbody = document.getElementById(AMZ_BGT_BAND_TBODY[key] || '');
                if (!tbody) return;
                var trs = tbody.querySelectorAll('tr');
                for (var i = 0; i < trs.length; i++) {
                    var td = trs[i].querySelector('td.amz-bgt-cnt');
                    if (!td) {
                        td = document.createElement('td');
                        td.className = 'amz-bgt-cnt text-center fw-semibold';
                        trs[i].insertBefore(td, trs[i].lastElementChild);
                    }
                    var r = rows && rows[i] ? rows[i] : null;
                    td.textContent = r ? r.n.toLocaleString('en-US') : '…';
                    td.title = r && total > 0 ? Math.round((r.n / total) * 100) + '% of ' + total.toLocaleString('en-US') + ' campaigns' : '';
                }
                var sum = 0;
                var unmatched = 0;
                if (rows) {
                    for (var k = 0; k < rows.length; k++) {
                        if (k < trs.length) sum += rows[k].n;
                        else unmatched += rows[k].n;
                    }
                }
                var sumText = rows ? sum.toLocaleString('en-US') : '…';
                // Sum row under the Count column. The first cell is the hidden # column.
                var table = tbody.closest('table');
                if (table) {
                    var foot = table.querySelector('tfoot.amz-bgt-cnt-foot');
                    if (!foot) {
                        foot = document.createElement('tfoot');
                        foot.className = 'amz-bgt-cnt-foot';
                        table.appendChild(foot);
                    }
                    foot.innerHTML = '<tr><td></td><td class="amz-bgt-foot-label">Total</td><td></td><td></td>'
                        + '<td class="amz-bgt-cnt amz-bgt-cnt-sum text-center">' + sumText + '</td><td></td></tr>';
                }
                // Count badges in the panel header: sum of the slab counts, plus campaigns that match no slab.
                var panel = tbody.closest('.amz-bgt-col');
                var head = panel ? panel.querySelector('.amz-bgt-col-head') : null;
                if (!head) return;
                var holder = head.querySelector('.amz-bgt-count-badges');
                if (!holder) {
                    holder = document.createElement('span');
                    holder.className = 'amz-bgt-count-badges';
                    head.insertBefore(holder, head.querySelector('.amz-bgt-head-actions'));
                }
                var partialNote = note ? ' (' + note + ')' : '';
                var html = '<span class="amz-bgt-count-badge' + (note ? ' is-partial' : '') + '" title="' + amzEsc('Campaigns counted in the slabs' + partialNote) + '">' + sumText + '</span>';
                if (unmatched > 0) {
                    html += '<span class="amz-bgt-count-badge is-nomatch" title="Campaigns that match no slab">No match ' + unmatched.toLocaleString('en-US') + '</span>';
                }
                holder.innerHTML = html;
            }
            function amzBgtPaintColumn(key, bands, counts) {
                // Stored counts only when they match these exact slabs. Otherwise count the rows on the page now.
                var stored = amzBgtStoredColumn(key, bands);
                if (stored && !(counts && counts._live)) counts = stored;
                if (!counts) { amzBgtWriteBandCounts(key, null, 0, ''); return; }
                if (counts._live && amzBgtCoversAllCampaigns(counts.universe)) {
                    amzBgtStageColumn(key, counts, bands);
                    amzBgtScheduleSaveCounts();
                }
                var rows = (bands || []).map(function (b, i) {
                    var n = counts && counts[i] != null ? Number(counts[i]) : 0;
                    if (!isFinite(n)) n = 0;
                    var label = amzBgtBandRangeLabel(b) || ('Band ' + (i + 1));
                    return { label: label, n: n };
                });
                var unmatched = counts && typeof counts.unmatched === 'number' ? counts.unmatched : 0;
                if (unmatched > 0) rows.push({ label: 'No match', n: unmatched });
                var total = counts && typeof counts.campaigns === 'number'
                    ? counts.campaigns
                    : rows.reduce(function (s, r) { return s + r.n; }, 0);
                amzBgtWriteBandCounts(key, rows, total, counts._partial ? 'This page only. Full count updating…' : '');
                // Count column = campaigns whose daily budget changes with the values typed in the slabs.
                try { amzBgtWriteChangeCounts(AMZ_BGT_BAND_TBODY[key] || '', amzBgtChangeCounts(key, bands)); } catch (eChg) {}
                if (!counts._partial && !amzBgtDraftEdited && rows.length) {
                    var histMap = {};
                    rows.forEach(function (r) { histMap[amzHistSlug(r.label)] = r.n; });
                    amzHistRecord('bgt_' + key, histMap);
                }
                if (key !== 'sum') amzBgtPaintSum();
            }
            function amzBgtBandAmount(bands, idx, key) {
                if (!Array.isArray(bands) || idx < 0 || !bands[idx]) return null;
                var n = parseFloat(bands[idx][key]);
                return isFinite(n) ? n : null;
            }
            function amzBgtDraftParts(row) {
                return {
                    acos: amzBgtBandAmount(amzCurrentBands, amzBgtFirstBandIndex(amzAcosValueOfRow(row), amzCurrentBands, 'acos_from', 'acos_to'), 'sbgt'),
                    views: amzBgtBandAmount(amzBgtViewsBands, amzBgtFirstBandIndex(amzBgtViewsValueOfRow(row), amzBgtViewsBands, 'views_from', 'views_to'), 'bgt'),
                    cvr: amzBgtBandAmount(amzBgtCvrBands, amzBgtFirstBandIndex(amzBgtCvrValueOfRow(row), amzBgtCvrBands, 'cvr_from', 'cvr_to'), 'bgt'),
                    prc: amzBgtBandAmount(amzBgtPrcBands, amzBgtFirstBandIndex(amzBgtPrcValueOfRow(row), amzBgtPrcBands, 'prc_from', 'prc_to'), 'bgt'),
                    reviews: amzBgtBandAmount(amzBgtReviewsBands, amzBgtReviewsBandIndexForRating(amzBgtReviewsRatingOfRow(row), amzBgtReviewsBands), 'bgt'),
                    dil: amzBgtBandAmount(amzBgtDilBands, amzBgtFirstBandIndex(amzBgtDilValueOfRow(row), amzBgtDilBands, 'dil_from', 'dil_to'), 'bgt'),
                    gpft: amzBgtBandAmount(amzBgtGpftBands, amzBgtFirstBandIndex(amzBgtGpftValueOfRow(row), amzBgtGpftBands, 'gpft_from', 'gpft_to'), 'bgt'),
                    flag: amzBgtBandAmount(amzBgtFlagBands, amzBgtFirstBandIndex(amzBgtFlagValueOfRow(row), amzBgtFlagBands, 'flag_from', 'flag_to'), 'bgt')
                };
            }
            function amzBgtFloorSum(parts) {
                var sum = 0, has = false;
                parts.forEach(function (n) {
                    if (n === null || n === undefined || !isFinite(n)) return;
                    has = true;
                    sum += n;
                });
                if (!has) return null;
                sum = Math.floor(Math.round(sum * 1e6) / 1e6);
                return sum < 1 ? 0 : sum;
            }
            function amzBgtFmtMoney(n) {
                if (!isFinite(n)) return '—';
                var r = Math.round(n * 100) / 100;
                return r === Math.floor(r) ? String(r) : r.toFixed(2);
            }
            // ---- Count history dots (daily snapshots, last 30 days) ----
            var amzHistPending = {};
            var amzHistSent = {};
            var amzHistTimer = null;
            function amzHistSlug(s) {
                var t = String(s == null ? '' : s).toLowerCase().replace(/[^a-z0-9.]+/g, '_').replace(/^_+|_+$/g, '');
                return (t || 'x').slice(0, 40);
            }
            function amzHistToday() {
                try { return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Los_Angeles' }).format(new Date()); }
                catch (e) { return new Date().toISOString().slice(0, 10); }
            }
            // SBGT HL keeps its own count history next to the BGT Rules one.
            function amzHistScopeKey(key) {
                key = String(key);
                return (amzBgtMode === 'hl' && key.indexOf('bgt_') === 0) ? 'hl_' + key : key;
            }
            function amzHistDot(key, label, color, group, lower) {
                key = amzHistScopeKey(key);
                return '<button type="button" class="amz-hist-dot" data-hkey="' + amzEsc(key) + '" data-label="' + amzEsc(label)
                    + '" data-group="' + amzEsc(group || 'Count') + '"' + (lower ? ' data-lower="1"' : '')
                    + ' data-color="' + amzEsc(color) + '" style="background:' + amzEsc(color) + ';" title="' + amzEsc(label) + ' daily history"></button>';
            }
            // prefix: the group (for example bgt_reviews); map: slug -> count. Only full, saved-rule counts are recorded.
            function amzHistRecord(prefix, map) {
                prefix = amzHistScopeKey(prefix);
                var counts = {};
                Object.keys(map).forEach(function (k) { counts[prefix + ':' + k] = map[k]; });
                var sig = amzHistToday() + JSON.stringify(counts);
                if (amzHistSent[prefix] === sig) return;
                amzHistPending[prefix] = { sig: sig, counts: counts };
                if (amzHistTimer) clearTimeout(amzHistTimer);
                amzHistTimer = setTimeout(function () {
                    amzHistTimer = null;
                    var batch = amzHistPending;
                    amzHistPending = {};
                    var payload = {};
                    Object.keys(batch).forEach(function (g) { Object.assign(payload, batch[g].counts); });
                    if (!Object.keys(payload).length || !countHistorySaveUrl) return;
                    fetch(countHistorySaveUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ counts: payload })
                    }).then(function (r) { return r.json(); }).then(function (b) {
                        if (b && b.success) Object.keys(batch).forEach(function (g) { amzHistSent[g] = batch[g].sig; });
                    }).catch(function () {});
                }, 2500);
            }
            // Opens the standard history modal (the same one the CPC and badge dots use): green = up, red = down.
            function amzHistOpen(dot) {
                var key = String(dot.getAttribute('data-hkey') || '');
                var label = String(dot.getAttribute('data-label') || '');
                var group = String(dot.getAttribute('data-group') || 'Count');
                var parent = dot.closest ? dot.closest('.modal') : null;
                var histModal = document.getElementById('amazonAdsCpcAvgHistoryModal');
                // The rules modal traps focus; release it while the history modal is open so its range menu works.
                try {
                    var inst = parent && window.bootstrap && bootstrap.Modal ? bootstrap.Modal.getInstance(parent) : null;
                    if (inst && inst._focustrap && typeof inst._focustrap.deactivate === 'function' && histModal) {
                        inst._focustrap.deactivate();
                        histModal.addEventListener('hidden.bs.modal', function () {
                            try { if (inst._focustrap && typeof inst._focustrap.activate === 'function' && parent.classList.contains('show')) inst._focustrap.activate(); } catch (e) {}
                            if (parent.classList.contains('show')) document.body.classList.add('modal-open');
                        }, { once: true });
                    }
                } catch (e) {}
                amzOpenCpcAvgHistory({
                    historyKind: 'count',
                    countKey: key,
                    campaignName: group,
                    metricLabel: label + ' count',
                    lowerIsBetter: dot.getAttribute('data-lower') === '1'
                });
            }
            document.addEventListener('click', function (e) {
                var dot = e.target && e.target.closest ? e.target.closest('.amz-hist-dot') : null;
                if (!dot) return;
                e.preventDefault();
                e.stopPropagation();
                amzHistOpen(dot);
            });
            function amzBgtPaintBudgetBadges(rows, totalN, sbgtTotal, modalOnly) {
                var box = document.getElementById('amz-bgt-budget-badges');
                if (modalOnly) {
                    // A page-only total must not replace the page-wide DAILY BGT badge.
                    var d = Math.round(sbgtTotal);
                    if (box) {
                        box.innerHTML = '<span class="amz-bgt-budget-badge amz-bgt-budget-badge--total"><span class="amz-bgt-budget-amt">Daily budget (this page)</span><span class="amz-bgt-budget-n">$' + d.toLocaleString('en-US') + '</span><span class="amz-bgt-budget-day">' + totalN.toLocaleString('en-US') + ' campaigns</span></span>'
                            + '<span class="amz-bgt-budget-badge amz-bgt-budget-badge--total" title="Monthly budget $' + (d * 30).toLocaleString('en-US') + ' = daily budget $' + d.toLocaleString('en-US') + ' × 30"><span class="amz-bgt-budget-amt">Monthly budget (this page)</span><span class="amz-bgt-budget-n">$' + (d * 30).toLocaleString('en-US') + '</span><span class="amz-bgt-budget-day">daily × 30</span></span>';
                    }
                    return;
                }
                var dailyEl = document.getElementById('amazonAdsDailyBudgetBadgeValue');
                var dailyWrap = document.getElementById('amazonAdsDailyBudgetBadgeWrap');
                var monthlyEl = document.getElementById('amazonAdsMonthlyBudgetBadgeValue');
                var monthlyWrap = document.getElementById('amazonAdsMonthlyBudgetBadgeWrap');
                var dailyRounded = Math.round(sbgtTotal);
                var money = '$' + dailyRounded.toLocaleString('en-US');
                var monthMoney = '$' + (dailyRounded * 30).toLocaleString('en-US');
                // The page badge is every campaign's budget: BGT Rules campaigns here, plus the HL campaigns' stored total.
                var pageDaily = dailyRounded;
                var pageN = totalN;
                if (amzBgtMode !== 'hl') {
                    var hlSum = window.amazonAdsHlBgtCounts && window.amazonAdsHlBgtCounts.sum;
                    if (hlSum && Number(hlSum.universe) > 0 && isFinite(Number(hlSum.sbgtTotal))) {
                        pageDaily = Math.round(sbgtTotal + Number(hlSum.sbgtTotal));
                        pageN = totalN + (Number(hlSum.totalN) || 0);
                    }
                }
                var pageMoney = '$' + pageDaily.toLocaleString('en-US');
                var pageMonthMoney = '$' + (pageDaily * 30).toLocaleString('en-US');
                var lines = (rows || []).map(function (r) {
                    var day = Number(r.label) * r.n;
                    return r.n.toLocaleString('en-US') + ' campaigns at $' + r.label + ' = $' + Math.round(day).toLocaleString('en-US') + '/day';
                });
                var tip = (lines.length ? lines.join('\n') + '\n' : '') + 'Total daily budget ' + money + ' across ' + totalN.toLocaleString('en-US') + ' campaigns';
                var monthTip = 'Monthly budget ' + monthMoney + ' = daily budget ' + money + ' × 30';
                // SBGT HL only shows its own total in the modal; the page badge is repainted from BGT Rules.
                if (amzBgtMode !== 'hl') {
                    var pageTip = (lines.length ? lines.join('\n') + '\n' : '') + 'Total daily budget ' + pageMoney + ' across ' + pageN.toLocaleString('en-US') + ' campaigns (BGT Rules + SBGT HL)';
                    if (dailyEl) dailyEl.textContent = pageMoney;
                    if (dailyWrap) dailyWrap.title = pageTip;
                    if (monthlyEl) monthlyEl.textContent = pageMonthMoney;
                    if (monthlyWrap) monthlyWrap.title = 'Monthly budget ' + pageMonthMoney + ' = daily budget ' + pageMoney + ' × 30';
                }
                if (!box) return;
                var chips = (rows || []).map(function (r) {
                    var day = Number(r.label) * r.n;
                    var title = r.n.toLocaleString('en-US') + ' campaigns at $' + r.label + ' = $' + Math.round(day).toLocaleString('en-US') + ' per day';
                    return '<span class="amz-bgt-budget-badge" style="--bgt-c:' + r.color + '" title="' + amzEsc(title) + '">'
                        + '<span class="amz-bgt-budget-amt">$' + amzEsc(r.label) + '</span>'
                        + '<span class="amz-bgt-budget-n">' + r.n.toLocaleString('en-US') + ' campaigns</span>'
                        + '<span class="amz-bgt-budget-day">$' + Math.round(day).toLocaleString('en-US') + '/day</span>'
                        + '</span>';
                }).join('');
                chips += '<span class="amz-bgt-budget-badge amz-bgt-budget-badge--total" title="' + amzEsc(tip) + '">'
                    + '<span class="amz-bgt-budget-amt">Daily budget</span>'
                    + '<span class="amz-bgt-budget-n">' + money + '</span>'
                    + '<span class="amz-bgt-budget-day">' + totalN.toLocaleString('en-US') + ' campaigns</span>'
                    + '</span>';
                chips += '<span class="amz-bgt-budget-badge amz-bgt-budget-badge--total" title="' + amzEsc(monthTip) + '">'
                    + '<span class="amz-bgt-budget-amt">Monthly budget</span>'
                    + '<span class="amz-bgt-budget-n">' + monthMoney + '</span>'
                    + '<span class="amz-bgt-budget-day">daily × 30</span>'
                    + '</span>';
                box.innerHTML = chips;
            }
            function amzBgtPaintSum() {
                var legend = document.getElementById('amz-bgt-leg-sum');
                var canvas = document.getElementById('amz-bgt-chart-sum');
                var tbody = document.getElementById('amz-bgt-sum-tbody');
                var order = [
                    { key: 'views', label: 'Views' },
                    { key: 'cvr', label: 'CVR' },
                    { key: 'acos', label: 'ACOS' },
                    { key: 'prc', label: 'PRC' },
                    { key: 'reviews', label: 'Reviews' },
                    { key: 'dil', label: 'Dil' },
                    { key: 'gpft', label: 'GPFT' },
                    { key: 'flag', label: 'Flag' }
                ];
                var partCount = {};
                var partSum = {};
                order.forEach(function (p) { partCount[p.key] = 0; partSum[p.key] = 0; });
                var buckets = {};
                var campaigns = 0;
                var sbgtTotal = 0;
                var sumRows = amzBgtCountRows();
                var savedSum = amzBgtSaved && amzBgtSaved.sum && amzBgtSavedMatchesView() && amzBgtCoversAllCampaigns(Number(amzBgtSaved.sum.universe) || 0) ? amzBgtSaved.sum : null;
                // Full stored sum is exact while the rules are unchanged. Prefer it over a page-only count.
                if ((!sumRows || sumRows._partial) && savedSum && !amzBgtSumIsStale() && amzBgtApplySavedSum(savedSum)) return;
                if (!sumRows) {
                    if (legend) legend.innerHTML = amzBgtCountingNote();
                    return;
                }
                var sumPartial = !!sumRows._partial;
                // Same filters were counted a moment ago in this tab: reuse that instead of downloading every campaign again.
                if (sumPartial && !amzBgtSumIsStale()) {
                    var cachedSum = amzBgtSumCacheRead();
                    if (cachedSum && amzBgtCoversAllCampaigns(Number(cachedSum.universe) || 0) && amzBgtApplySavedSum(cachedSum)) return;
                }
                // No usable stored sum (for example one saved before GPFT existed). The grid holds one page only,
                // so load every campaign. It repaints this panel when it lands and stores the new full sum.
                if (sumPartial && !amzBgtUniverse.failed) amzBgtEnsureUniverseSoon();
                sumRows.forEach(function (row) {
                    var parts;
                    try { parts = amzBgtDraftParts(row); } catch (e) { return; }
                    order.forEach(function (p) {
                        var n = parts[p.key];
                        if (n === null || !isFinite(n)) return;
                        partCount[p.key]++;
                        partSum[p.key] += n;
                    });
                    var total = amzBgtFloorSum(order.map(function (p) { return parts[p.key]; }));
                    // A campaign no slab gives a budget to has $0, so every campaign is counted.
                    if (total === null) total = 0;
                    campaigns++;
                    sbgtTotal += total;
                    buckets[total] = (buckets[total] || 0) + 1;
                });
                // The $0 badge is always shown, even when no campaign is at $0.
                if (buckets[0] === undefined) buckets[0] = 0;
                var keys = Object.keys(buckets).map(function (k) { return +k; }).sort(function (a, b) { return a - b; });
                var rows = keys.map(function (k, i) {
                    return {
                        label: String(k),
                        n: buckets[k],
                        color: k === 0 ? '#dc2626' : AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                    };
                });
                var totalN = rows.reduce(function (s, r) { return s + r.n; }, 0);
                amzBgtPaintBudgetBadges(rows, totalN, sbgtTotal, sumPartial);
                if (legend) {
                    legend.innerHTML = rows.map(function (r) {
                        var pct = totalN > 0 ? Math.round((r.n / totalN) * 100) : 0;
                        return '<div class="amz-bgt-leg-row"><span class="amz-bgt-swatch" style="background:' + r.color + '"></span><span>' + amzEsc(r.label) + '</span><strong>' + r.n + '</strong><span class="amz-bgt-leg-pct">' + pct + '%</span>' + amzHistDot('bgt_sum:' + amzHistSlug(r.label), '$' + r.label + ' budget', r.color, 'BGT Sum') + '</div>';
                    }).join('') + (rows.length ? '<div class="amz-bgt-leg-row amz-bgt-leg-total"><span class="amz-bgt-swatch" style="background:transparent"></span><span>Total</span><strong>' + totalN + '</strong><span class="amz-bgt-leg-pct">' + (totalN > 0 ? '100%' : '0%') + '</span></div>' : '')
                        + (sumPartial ? '<div class="amz-bgt-leg-row text-muted"><span>This page only. Full count updating…</span></div>' : '');
                }
                if (!sumPartial && !amzBgtDraftEdited && rows.length) {
                    var sumHist = {};
                    rows.forEach(function (r) { sumHist[amzHistSlug(r.label)] = r.n; });
                    amzHistRecord('bgt_sum', sumHist);
                }
                if (canvas && typeof Chart !== 'undefined' && amzBgtRulesModalOpen()) {
                    if (amzBgtColCharts.sum) { try { amzBgtColCharts.sum.destroy(); } catch (e) {} amzBgtColCharts.sum = null; }
                    amzBgtColCharts.sum = new Chart(canvas.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: rows.map(function (r) { return r.label; }),
                            datasets: [{
                                data: rows.map(function (r) { return r.n; }),
                                backgroundColor: rows.map(function (r) { return r.color; }),
                                borderWidth: 0,
                                borderRadius: 6,
                                maxBarThickness: 48
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: false,
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    callbacks: {
                                        title: function (items) { return 'SBGT ' + ((items[0] && items[0].label) || ''); },
                                        label: function (item) {
                                            var n = item.parsed && item.parsed.y != null ? item.parsed.y : item.raw;
                                            var pct = totalN > 0 ? Math.round((Number(n) / totalN) * 100) : 0;
                                            return n + ' campaigns (' + pct + '%)';
                                        }
                                    }
                                }
                            },
                            scales: {
                                x: {
                                    display: true,
                                    grid: { display: false },
                                    title: { display: true, text: 'SBGT', color: '#94a3b8', font: { size: 11, weight: '600' } },
                                    ticks: { color: '#334155', font: { size: 12, weight: '600' } }
                                },
                                y: {
                                    display: true,
                                    beginAtZero: true,
                                    grid: { color: '#f1f5f9' },
                                    ticks: { color: '#94a3b8', precision: 0, font: { size: 11 } },
                                    title: { display: true, text: 'Campaigns', color: '#94a3b8', font: { size: 11, weight: '600' } }
                                }
                            }
                        }
                    });
                }
                var countTotal = 0;
                var bgtTotal = 0;
                order.forEach(function (p) {
                    countTotal += partCount[p.key];
                    bgtTotal += partSum[p.key];
                });
                amzBgtStaged.key = amzBgtFilterKey();
                amzBgtStaged.sum = {
                    rows: rows.map(function (r) { return { label: String(r.label), n: r.n, color: r.color }; }),
                    totalN: totalN,
                    sbgtTotal: sbgtTotal,
                    campaigns: campaigns,
                    universe: Number(sumRows._universe) || 0,
                    countTotal: countTotal,
                    bgtTotal: bgtTotal,
                    parts: order.map(function (p) {
                        return { label: p.label, count: partCount[p.key], sum: partSum[p.key] };
                    })
                };
                if (!sumPartial && !amzBgtDraftEdited && amzBgtCoversAllCampaigns(Number(sumRows._universe) || 0)) {
                    amzBgtSumCacheWrite(amzBgtStaged.sum);
                    // A sum built from unsaved draft amounts is never stored; it would show wrong totals after a reload.
                    amzBgtStaged.dirty = true;
                    amzBgtScheduleSaveCounts();
                } else {
                    amzBgtStaged.sum = null;
                }
                amzBgtRenderSumTables(
                    order.map(function (p) { return { label: p.label, sum: partSum[p.key] }; }),
                    rows, totalN, sbgtTotal, bgtTotal
                );
            }
            // Each part's budget, then Total and SBGT.
            function amzBgtRenderSumTables(parts, rows, totalN, sbgtTotal, bgtTotal) {
                var partBody = document.getElementById('amz-bgt-sum-tbody');
                if (partBody) {
                    var ph = (parts || []).map(function (p) {
                        return '<tr><td>' + amzEsc(p.label || '') + '</td><td class="text-end">$' + amzBgtFmtMoney(Number(p.sum) || 0) + '</td></tr>';
                    }).join('');
                    ph += '<tr class="amz-bgt-count-total"><td>Total</td><td class="text-end">$' + amzBgtFmtMoney(Number(bgtTotal) || 0) + '</td></tr>';
                    ph += '<tr class="fw-semibold"><td>SBGT</td><td class="text-end">$' + amzBgtFmtMoney(Number(sbgtTotal) || 0) + '</td></tr>';
                    partBody.innerHTML = ph;
                }
            }
            function amzBgtApplySavedSum(sum) {
                if (!sum || !Array.isArray(sum.rows)) return false;
                // A sum saved before the GPFT or Flag part existed has no such row and a total that leaves it out. Recount instead.
                if (!Array.isArray(sum.parts) || !sum.parts.some(function (p) { return p && p.label === 'GPFT'; }) || !sum.parts.some(function (p) { return p && p.label === 'Flag'; })) return false;
                var legend = document.getElementById('amz-bgt-leg-sum');
                var canvas = document.getElementById('amz-bgt-chart-sum');
                var tbody = document.getElementById('amz-bgt-sum-tbody');
                var rows = sum.rows.map(function (r) {
                    return { label: String(r.label != null ? r.label : ''), n: Number(r.n) || 0, color: r.color || '#64748b' };
                });
                var totalN = Number(sum.totalN) || rows.reduce(function (s, r) { return s + r.n; }, 0);
                amzBgtPaintBudgetBadges(rows, totalN, Number(sum.sbgtTotal) || 0);
                if (legend) {
                    legend.innerHTML = rows.map(function (r) {
                        var pct = totalN > 0 ? Math.round((r.n / totalN) * 100) : 0;
                        return '<div class="amz-bgt-leg-row"><span class="amz-bgt-swatch" style="background:' + r.color + '"></span><span>' + amzEsc(r.label) + '</span><strong>' + r.n + '</strong><span class="amz-bgt-leg-pct">' + pct + '%</span>' + amzHistDot('bgt_sum:' + amzHistSlug(r.label), '$' + r.label + ' budget', r.color, 'BGT Sum') + '</div>';
                    }).join('') + (rows.length ? '<div class="amz-bgt-leg-row amz-bgt-leg-total"><span class="amz-bgt-swatch" style="background:transparent"></span><span>Total</span><strong>' + totalN + '</strong><span class="amz-bgt-leg-pct">' + (totalN > 0 ? '100%' : '0%') + '</span></div>' : '');
                }
                if (!amzBgtDraftEdited && !amzBgtSumIsStale() && rows.length) {
                    var savedSumHist = {};
                    rows.forEach(function (r) { savedSumHist[amzHistSlug(r.label)] = r.n; });
                    amzHistRecord('bgt_sum', savedSumHist);
                }
                if (canvas && typeof Chart !== 'undefined' && amzBgtRulesModalOpen()) {
                    if (amzBgtColCharts.sum) { try { amzBgtColCharts.sum.destroy(); } catch (e) {} amzBgtColCharts.sum = null; }
                    amzBgtColCharts.sum = new Chart(canvas.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: rows.map(function (r) { return r.label; }),
                            datasets: [{ data: rows.map(function (r) { return r.n; }), backgroundColor: rows.map(function (r) { return r.color; }), borderWidth: 0, borderRadius: 6, maxBarThickness: 48 }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                x: { display: true, grid: { display: false }, ticks: { color: '#334155', font: { size: 12, weight: '600' } } },
                                y: { display: true, beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { color: '#94a3b8', precision: 0, font: { size: 11 } } }
                            }
                        }
                    });
                }
                if (Array.isArray(sum.parts)) {
                    amzBgtRenderSumTables(sum.parts, rows, totalN, Number(sum.sbgtTotal) || 0, Number(sum.bgtTotal) || 0);
                }
                return true;
            }
            function amzBgtNoteSaved(label) {
                var st = document.getElementById('amz-bgt-status');
                if (st) st.textContent = label + ' saved. Grid refreshing…';
            }

            // ---- BGT rule modal (ACOS bands -> SBGT) ----
            var amzCurrentBands = [];
            function amzAcosValueOfRow(row) {
                var n = parseFloat(row && row.ACOS);
                return isFinite(n) ? n : null;
            }
            function amzAcosCounts(bands) {
                return amzBgtCountByBands(bands, 'acos_from', 'acos_to', amzAcosValueOfRow);
            }
            function amzAcosRefreshCounts() {
                var counts = amzAcosCounts(amzCurrentBands);
                amzBgtRefreshCountCells('amazonAdsBgtRuleBandsBody', counts);
                amzBgtPaintColumn('acos', amzCurrentBands, counts);
            }
            function amzRenderBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtRuleBandsBody');
                if (!tbody) return;
                var counts = amzAcosCounts(bands);
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.1" class="form-control form-control-sm" value="' + (band.acos_from != null ? band.acos_from : '') + '" data-idx="' + i + '" data-field="acos_from" placeholder="0"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.1" class="form-control form-control-sm" value="' + (band.acos_to != null ? band.acos_to : '') + '" data-idx="' + i + '" data-field="acos_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.sbgt != null ? band.sbgt : '') + '" data-idx="' + i + '" data-field="sbgt" title="0 pauses the campaign. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Remove band"><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeAcosBand = function () {
                        var idx = +this.dataset.idx, fld = this.dataset.field;
                        if (!amzCurrentBands[idx]) return;
                        amzCurrentBands[idx][fld] = (fld === 'sbgt' || fld === 'acos_from' || fld === 'acos_to')
                            ? (this.value === '' ? '' : parseFloat(this.value))
                            : this.value;
                        amzAcosRefreshCounts();
                    };
                    inp.addEventListener('input', writeAcosBand);
                    inp.addEventListener('change', writeAcosBand);
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () { amzCurrentBands.splice(+this.dataset.removeIdx, 1); amzRenderBands(amzCurrentBands); });
                });
                amzAcosRefreshCounts();
            }
            function amzLoadBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzCurrentBands = bands.map(function (b) {
                    return { acos_from: Number(b.acos_from != null ? b.acos_from : 0), acos_to: Number(b.acos_to != null ? b.acos_to : 9999), sbgt: b.sbgt, label: b.label != null ? b.label : '', color: b.color || '#6c757d' };
                });
                amzRenderBands(amzCurrentBands);
            }
            var amzBgtServerLoadGen = 0;
            function amzBgtFetchRule(url, apply) {
                var gen = amzBgtServerLoadGen;
                fetch(amzBgtScoped(url), { method: 'GET', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (body) {
                        if (gen !== amzBgtServerLoadGen) return;
                        if (apply) apply(body || {});
                    })
                    .catch(function () {});
            }
            function amzRefreshBgtRuleFromServer(cb) {
                amzBgtFetchRule(bgtRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtModalEl) {
                bgtModalEl.addEventListener('shown.bs.modal', function () {
                    amzBgtRefreshAllRuleCounts();
                    Object.keys(amzBgtColCharts).forEach(function (k) {
                        if (amzBgtColCharts[k]) { try { amzBgtColCharts[k].resize(); } catch (e) {} }
                    });
                });
                bgtModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var st = document.getElementById('amz-bgt-status');
                    if (st) st.textContent = '';
                });
                bgtModalEl.addEventListener('input', function (e) {
                    var field = e.target && e.target.dataset ? e.target.dataset.field : '';
                    if (field === 'bgt' || field === 'sbgt') amzBgtOnBudgetChange();
                });
                bgtModalEl.addEventListener('change', function (e) {
                    var field = e.target && e.target.dataset ? e.target.dataset.field : '';
                    if (field === 'bgt' || field === 'sbgt') amzBgtOnBudgetChange();
                });
            }
            var bgtAddBtn = document.getElementById('amazonAdsBgtRuleAddBandBtn');
            if (bgtAddBtn) {
                bgtAddBtn.addEventListener('click', function () {
                    var next = amzBgtNextAddedSlab(amzCurrentBands, 'acos_from', 'acos_to', 'sbgt');
                    var i = amzCurrentBands.length;
                    amzCurrentBands.push({ acos_from: next.from, acos_to: next.to, sbgt: next.amt, label: 'Band ' + (i + 1), color: AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length] });
                    amzRenderBands(amzCurrentBands);
                });
            }
            var bgtSaveBtn = document.getElementById('amazonAdsBgtRuleSaveBtn');
            if (bgtSaveBtn) {
                bgtSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsBgtRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var cleaned = (amzCurrentBands || []).map(function (b) {
                        return {
                            acos_from: (b.acos_from === '' || b.acos_from == null) ? NaN : parseFloat(b.acos_from),
                            acos_to: (b.acos_to === '' || b.acos_to == null) ? NaN : parseFloat(b.acos_to),
                            sbgt: (b.sbgt === '' || b.sbgt == null) ? NaN : parseFloat(b.sbgt),
                            label: (b.label || '').toString(), color: (b.color || '#6c757d').toString()
                        };
                    });
                    if (!cleaned.length) { if (err) { err.textContent = 'Add at least one band before saving.'; err.classList.remove('d-none'); } return; }
                    for (var i = 0; i < cleaned.length; i++) {
                        var b = cleaned[i];
                        if (!isFinite(b.acos_from) || !isFinite(b.acos_to) || !isFinite(b.sbgt)) { if (err) { err.textContent = 'Every band needs numeric From, To, and SBGT values.'; err.classList.remove('d-none'); } return; }
                        if (b.acos_from > b.acos_to) { if (err) { err.textContent = 'Each band needs From ≤ To.'; err.classList.remove('d-none'); } return; }
                    }
                    bgtSaveBtn.disabled = true;
                    fetch(bgtRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ bands: cleaned })
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsBgtRule = b.rule || window.amazonAdsBgtRule;
                            amzFillAcosFilterOptions();
                            amzBgtNoteSaved('BGT Vs ACOS');
                            amzUpdatePushButtons();
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { bgtSaveBtn.disabled = false; });
                });
            }

            // ---- BGT Vs VIEWS (View L7 → Bgt Views); dynamic slabs, Purple → Red, no autofill ----
            var AMZ_BGT_VIEWS_DEFAULTS = [
                { views_from: 351, views_to: 9999, bgt: 6, label: 'Purple', color: '#7c3aed' },
                { views_from: 281, views_to: 350, bgt: 5, label: 'Pink', color: '#e83e8c' },
                { views_from: 211, views_to: 280, bgt: 4, label: 'Green', color: '#28a745' },
                { views_from: 141, views_to: 210, bgt: 3, label: 'Blue', color: '#2563eb' },
                { views_from: 71, views_to: 140, bgt: 2, label: 'Yellow', color: '#ffc107' },
                { views_from: 0, views_to: 70, bgt: 1, label: 'Red', color: '#a00211' }
            ];
            var AMZ_BGT_VIEWS_LABELS = ['Purple', 'Pink', 'Green', 'Blue', 'Yellow', 'Red'];
            var AMZ_BGT_VIEWS_COLORS = ['#7c3aed', '#e83e8c', '#28a745', '#2563eb', '#ffc107', '#a00211'];
            var amzBgtViewsBands = [];
            function amzBgtViewsFlipLegacyRedFirst(bands) {
                if (!Array.isArray(bands) || bands.length !== 6) return bands;
                var labels = bands.map(function (b) { return String((b && b.label) || '').trim().toLowerCase(); });
                if (labels.join(',') !== 'red,yellow,blue,green,pink,purple') return bands;
                return bands.slice().reverse();
            }
            function amzBgtViewsNormalizeBands(existing) {
                var prev = amzBgtViewsFlipLegacyRedFirst(Array.isArray(existing) ? existing : []);
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.views_from);
                    var to = parseFloat(keep.views_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        views_from: isFinite(from) ? from : '',
                        views_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_VIEWS_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtViewsNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtViewsBands, 'views_from', 'views_to', 'bgt');
                var i = amzBgtViewsBands.length;
                return {
                    views_from: next.from,
                    views_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_VIEWS_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_VIEWS_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            function amzBgtViewsValueOfRow(row) {
                var n = parseFloat(row && (row.viewsL7 != null ? row.viewsL7 : row.page_cvr_sess7));
                return isFinite(n) ? n : 0;
            }
            function amzBgtViewsCounts(bands) {
                return amzBgtCountByBands(bands, 'views_from', 'views_to', amzBgtViewsValueOfRow);
            }
            function amzBgtViewsRefreshCounts() {
                var counts = amzBgtViewsCounts(amzBgtViewsBands);
                amzBgtRefreshCountCells('amazonAdsBgtViewsRuleBandsBody', counts);
                amzBgtPaintColumn('views', amzBgtViewsBands, counts);
            }
            function amzRenderBgtViewsBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtViewsRuleBandsBody');
                if (!tbody) return;
                var canDelete = bands.length > 1;
                var counts = amzBgtViewsCounts(bands);
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="1" class="form-control form-control-sm" value="' + (band.views_from != null ? band.views_from : '') + '" data-idx="' + i + '" data-field="views_from" placeholder="0"></td>'
                        + '<td><input type="text" inputmode="decimal" step="1" class="form-control form-control-sm" value="' + (band.views_to != null ? band.views_to : '') + '" data-idx="' + i + '" data-field="views_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="0 is allowed. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtViewsBands[idx]) return;
                        if (fld === 'bgt') {
                            amzBgtViewsBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        } else if (fld === 'views_from' || fld === 'views_to') {
                            amzBgtViewsBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        } else {
                            amzBgtViewsBands[idx][fld] = el.value;
                        }
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtViewsRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtViewsRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtViewsBands.length <= 1) return;
                        amzBgtViewsBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtViewsBands(amzBgtViewsBands);
                    });
                });
                amzBgtViewsRefreshCounts();
            }
            function amzLoadBgtViewsBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtViewsBands = amzBgtViewsNormalizeBands(bands);
                amzRenderBgtViewsBands(amzBgtViewsBands);
            }
            function amzRefreshBgtViewsRuleFromServer(cb) {
                amzBgtFetchRule(bgtViewsRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtViewsRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtViewsModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtViewsModalEl) {
                bgtViewsModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtViewsRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtViewsAddBtn = document.getElementById('amazonAdsBgtViewsRuleAddBandBtn');
            if (bgtViewsAddBtn) {
                bgtViewsAddBtn.addEventListener('click', function () {
                    amzBgtViewsBands.push(amzBgtViewsNewBand());
                    amzRenderBgtViewsBands(amzBgtViewsBands);
                });
            }
            var bgtViewsSaveBtn = document.getElementById('amazonAdsBgtViewsRuleSaveBtn');
            if (bgtViewsSaveBtn) {
                bgtViewsSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsBgtViewsRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var cleaned = (amzBgtViewsBands || []).map(function (b) {
                        return {
                            views_from: (b.views_from === '' || b.views_from == null) ? NaN : parseFloat(b.views_from),
                            views_to: (b.views_to === '' || b.views_to == null) ? NaN : parseFloat(b.views_to),
                            bgt: (b.bgt === '' || b.bgt == null) ? NaN : parseFloat(b.bgt),
                            label: (b.label || '').toString(), color: (b.color || '#6c757d').toString()
                        };
                    });
                    if (!cleaned.length) { if (err) { err.textContent = 'Add at least one slab before saving.'; err.classList.remove('d-none'); } return; }
                    for (var i = 0; i < cleaned.length; i++) {
                        var vb = cleaned[i];
                        if (!isFinite(vb.views_from) || !isFinite(vb.views_to) || !isFinite(vb.bgt)) { if (err) { err.textContent = 'Every slab needs numeric From, To, and Bgt Views values.'; err.classList.remove('d-none'); } return; }
                        if (vb.views_from > vb.views_to) { if (err) { err.textContent = 'Each slab needs From ≤ To.'; err.classList.remove('d-none'); } return; }
                    }
                    bgtViewsSaveBtn.disabled = true;
                    fetch(bgtViewsRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ bands: cleaned })
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsBgtViewsRule = b.rule || window.amazonAdsBgtViewsRule;
                            amzBgtNoteSaved('BGT Vs VIEWS');
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { bgtViewsSaveBtn.disabled = false; });
                });
            }

            // ---- BGT Vs CVR (CVR L30 → Bgt Cvr); dynamic slabs, Purple → Red, no autofill ----
            var AMZ_BGT_CVR_DEFAULTS = [
                { cvr_from: 20, cvr_to: 9999, bgt: 6, label: 'Purple', color: '#7c3aed' },
                { cvr_from: 16, cvr_to: 20, bgt: 5, label: 'Pink', color: '#e83e8c' },
                { cvr_from: 12, cvr_to: 16, bgt: 4, label: 'Green', color: '#28a745' },
                { cvr_from: 8, cvr_to: 12, bgt: 3, label: 'Blue', color: '#2563eb' },
                { cvr_from: 4, cvr_to: 8, bgt: 2, label: 'Yellow', color: '#ffc107' },
                { cvr_from: 0, cvr_to: 4, bgt: 1, label: 'Red', color: '#a00211' }
            ];
            var AMZ_BGT_CVR_LABELS = ['Purple', 'Pink', 'Green', 'Blue', 'Yellow', 'Red'];
            var AMZ_BGT_CVR_COLORS = ['#7c3aed', '#e83e8c', '#28a745', '#2563eb', '#ffc107', '#a00211'];
            var amzBgtCvrBands = [];
            function amzBgtCvrFlipLegacyRedFirst(bands) {
                if (!Array.isArray(bands) || bands.length !== 6) return bands;
                var labels = bands.map(function (b) { return String((b && b.label) || '').trim().toLowerCase(); });
                if (labels.join(',') !== 'red,yellow,blue,green,pink,purple') return bands;
                return bands.slice().reverse();
            }
            function amzBgtCvrNormalizeBands(existing) {
                var prev = amzBgtCvrFlipLegacyRedFirst(Array.isArray(existing) ? existing : []);
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.cvr_from);
                    var to = parseFloat(keep.cvr_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        cvr_from: isFinite(from) ? from : '',
                        cvr_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_CVR_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtCvrNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtCvrBands, 'cvr_from', 'cvr_to', 'bgt');
                var i = amzBgtCvrBands.length;
                return {
                    cvr_from: next.from,
                    cvr_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_CVR_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_CVR_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            function amzBgtCvrValueOfRow(row) {
                var n = parseFloat(row && (row.bgt_cvr_page_cvr != null ? row.bgt_cvr_page_cvr : row.pageCvr));
                return isFinite(n) ? n : 0;
            }
            function amzBgtCvrCounts(bands) {
                return amzBgtCountByBands(bands, 'cvr_from', 'cvr_to', amzBgtCvrValueOfRow);
            }
            function amzBgtCvrRefreshCounts() {
                var counts = amzBgtCvrCounts(amzBgtCvrBands);
                amzBgtRefreshCountCells('amazonAdsBgtCvrRuleBandsBody', counts);
                amzBgtPaintColumn('cvr', amzBgtCvrBands, counts);
            }
            function amzRenderBgtCvrBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtCvrRuleBandsBody');
                if (!tbody) return;
                var canDelete = bands.length > 1;
                var counts = amzBgtCvrCounts(bands);
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.cvr_from != null ? band.cvr_from : '') + '" data-idx="' + i + '" data-field="cvr_from" placeholder="0"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.cvr_to != null ? band.cvr_to : '') + '" data-idx="' + i + '" data-field="cvr_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="0 is allowed. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtCvrBands[idx]) return;
                        if (fld === 'bgt') {
                            amzBgtCvrBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        } else if (fld === 'cvr_from' || fld === 'cvr_to') {
                            amzBgtCvrBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        } else {
                            amzBgtCvrBands[idx][fld] = el.value;
                        }
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtCvrRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtCvrRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtCvrBands.length <= 1) return;
                        amzBgtCvrBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtCvrBands(amzBgtCvrBands);
                    });
                });
                amzBgtCvrRefreshCounts();
            }
            function amzLoadBgtCvrBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtCvrBands = amzBgtCvrNormalizeBands(bands);
                amzRenderBgtCvrBands(amzBgtCvrBands);
            }
            function amzRefreshBgtCvrRuleFromServer(cb) {
                amzBgtFetchRule(bgtCvrRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtCvrRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtCvrModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtCvrModalEl) {
                bgtCvrModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtCvrRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtCvrAddBtn = document.getElementById('amazonAdsBgtCvrRuleAddBandBtn');
            if (bgtCvrAddBtn) {
                bgtCvrAddBtn.addEventListener('click', function () {
                    amzBgtCvrBands.push(amzBgtCvrNewBand());
                    amzRenderBgtCvrBands(amzBgtCvrBands);
                });
            }
            var bgtCvrSaveBtn = document.getElementById('amazonAdsBgtCvrRuleSaveBtn');
            if (bgtCvrSaveBtn) {
                bgtCvrSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsBgtCvrRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var cleaned = (amzBgtCvrBands || []).map(function (b) {
                        return {
                            cvr_from: (b.cvr_from === '' || b.cvr_from == null) ? NaN : parseFloat(b.cvr_from),
                            cvr_to: (b.cvr_to === '' || b.cvr_to == null) ? NaN : parseFloat(b.cvr_to),
                            bgt: (b.bgt === '' || b.bgt == null) ? NaN : parseFloat(b.bgt),
                            label: (b.label || '').toString(), color: (b.color || '#6c757d').toString()
                        };
                    });
                    if (!cleaned.length) { if (err) { err.textContent = 'Add at least one slab before saving.'; err.classList.remove('d-none'); } return; }
                    for (var i = 0; i < cleaned.length; i++) {
                        var vb = cleaned[i];
                        if (!isFinite(vb.cvr_from) || !isFinite(vb.cvr_to) || !isFinite(vb.bgt)) { if (err) { err.textContent = 'Every slab needs numeric From, To, and Bgt Cvr values.'; err.classList.remove('d-none'); } return; }
                        if (vb.cvr_from > vb.cvr_to) { if (err) { err.textContent = 'Each slab needs From ≤ To.'; err.classList.remove('d-none'); } return; }
                    }
                    bgtCvrSaveBtn.disabled = true;
                    fetch(bgtCvrRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ bands: cleaned })
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsBgtCvrRule = b.rule || window.amazonAdsBgtCvrRule;
                            amzBgtNoteSaved('BGT Vs CVR');
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { bgtCvrSaveBtn.disabled = false; });
                });
            }

            // ---- BGT PRC (Price → Bgt Prc); dynamic slabs, no locked ranges ----
            var AMZ_BGT_PRC_DEFAULTS = [
                { prc_from: 151, prc_to: 9999, bgt: 5, label: 'Pink', color: '#e83e8c' },
                { prc_from: 101, prc_to: 150, bgt: 4, label: 'Green', color: '#28a745' },
                { prc_from: 61, prc_to: 100, bgt: 3, label: 'Blue', color: '#2563eb' },
                { prc_from: 41, prc_to: 60, bgt: 2, label: 'Yellow', color: '#ffc107' },
                { prc_from: 0, prc_to: 40, bgt: 1, label: 'Red', color: '#a00211' }
            ];
            var AMZ_BGT_PRC_LABELS = ['Pink', 'Green', 'Blue', 'Yellow', 'Red', 'Purple'];
            var AMZ_BGT_PRC_COLORS = ['#e83e8c', '#28a745', '#2563eb', '#ffc107', '#a00211', '#7c3aed'];
            var amzBgtPrcBands = [];
            function amzBgtPrcFlipLegacyRedFirst(bands) {
                if (!Array.isArray(bands) || bands.length !== 5) return bands;
                var labels = bands.map(function (b) { return String((b && b.label) || '').trim().toLowerCase(); });
                if (labels.join(',') !== 'red,yellow,blue,green,pink') return bands;
                return bands.slice().reverse();
            }
            function amzBgtPrcNormalizeBands(existing) {
                var prev = amzBgtPrcFlipLegacyRedFirst(Array.isArray(existing) ? existing : []);
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.prc_from);
                    var to = parseFloat(keep.prc_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        prc_from: isFinite(from) ? from : '',
                        prc_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_PRC_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtPrcNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtPrcBands, 'prc_from', 'prc_to', 'bgt');
                var i = amzBgtPrcBands.length;
                return {
                    prc_from: next.from,
                    prc_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_PRC_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_PRC_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            function amzBgtPrcValueOfRow(row) {
                var n = parseFloat(row && (row.bgt_prc_price != null ? row.bgt_prc_price : row.price));
                return isFinite(n) ? n : null;
            }
            function amzBgtPrcCounts(bands) {
                return amzBgtCountByBands(bands, 'prc_from', 'prc_to', amzBgtPrcValueOfRow);
            }
            function amzBgtPrcRefreshCounts() {
                var counts = amzBgtPrcCounts(amzBgtPrcBands);
                amzBgtRefreshCountCells('amazonAdsBgtPrcRuleBandsBody', counts);
                amzBgtPaintColumn('prc', amzBgtPrcBands, counts);
            }
            function amzRenderBgtPrcBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtPrcRuleBandsBody');
                if (!tbody) return;
                var canDelete = bands.length > 1;
                var counts = amzBgtPrcCounts(bands);
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.prc_from != null ? band.prc_from : '') + '" data-idx="' + i + '" data-field="prc_from" placeholder="0"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.prc_to != null ? band.prc_to : '') + '" data-idx="' + i + '" data-field="prc_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="0 is allowed. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtPrcBands[idx]) return;
                        if (fld === 'bgt') amzBgtPrcBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        else if (fld === 'prc_from' || fld === 'prc_to') amzBgtPrcBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        else amzBgtPrcBands[idx][fld] = el.value;
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtPrcRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtPrcRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtPrcBands.length <= 1) return;
                        amzBgtPrcBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtPrcBands(amzBgtPrcBands);
                    });
                });
                amzBgtPrcRefreshCounts();
            }
            function amzLoadBgtPrcBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtPrcBands = amzBgtPrcNormalizeBands(bands);
                amzRenderBgtPrcBands(amzBgtPrcBands);
            }
            function amzRefreshBgtPrcRuleFromServer(cb) {
                amzBgtFetchRule(bgtPrcRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtPrcRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtPrcModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtPrcModalEl) {
                bgtPrcModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtPrcRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtPrcAddBtn = document.getElementById('amazonAdsBgtPrcRuleAddBandBtn');
            if (bgtPrcAddBtn) {
                bgtPrcAddBtn.addEventListener('click', function () {
                    amzBgtPrcBands.push(amzBgtPrcNewBand());
                    amzRenderBgtPrcBands(amzBgtPrcBands);
                });
            }
            var bgtPrcSaveBtn = document.getElementById('amazonAdsBgtPrcRuleSaveBtn');
            if (bgtPrcSaveBtn) {
                bgtPrcSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsBgtPrcRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var cleaned = (amzBgtPrcBands || []).map(function (b) {
                        return {
                            prc_from: (b.prc_from === '' || b.prc_from == null) ? NaN : parseFloat(b.prc_from),
                            prc_to: (b.prc_to === '' || b.prc_to == null) ? NaN : parseFloat(b.prc_to),
                            bgt: (b.bgt === '' || b.bgt == null) ? NaN : parseFloat(b.bgt),
                            label: (b.label || '').toString(), color: (b.color || '#6c757d').toString()
                        };
                    });
                    if (!cleaned.length) { if (err) { err.textContent = 'Add at least one slab before saving.'; err.classList.remove('d-none'); } return; }
                    for (var i = 0; i < cleaned.length; i++) {
                        var pb = cleaned[i];
                        if (!isFinite(pb.prc_from) || !isFinite(pb.prc_to) || !isFinite(pb.bgt)) { if (err) { err.textContent = 'Every slab needs numeric From, To, and Bgt Prc values.'; err.classList.remove('d-none'); } return; }
                        if (pb.prc_from > pb.prc_to) { if (err) { err.textContent = 'Each slab needs From ≤ To.'; err.classList.remove('d-none'); } return; }
                    }
                    bgtPrcSaveBtn.disabled = true;
                    fetch(bgtPrcRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ bands: cleaned })
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsBgtPrcRule = b.rule || window.amazonAdsBgtPrcRule;
                            amzBgtNoteSaved('BGT PRC');
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { bgtPrcSaveBtn.disabled = false; });
                });
            }

            // ---- BGT Vs REVIEWS (star rating → Bgt Reviews); dynamic slabs ----
            var AMZ_BGT_REVIEWS_DEFAULTS = [
                { rev_from: 2.99, rev_to: 3.5, bgt: 1, label: 'Red', color: '#a00211' },
                { rev_from: 3.51, rev_to: 4, bgt: 2, label: 'Yellow', color: '#ffc107' },
                { rev_from: 4.01, rev_to: 4.5, bgt: 3, label: 'Blue', color: '#2563eb' },
                { rev_from: 4.51, rev_to: 5, bgt: 4, label: 'Green', color: '#28a745' }
            ];
            var AMZ_BGT_REVIEWS_LABELS = ['Red', 'Yellow', 'Blue', 'Green', 'Pink', 'Purple'];
            var AMZ_BGT_REVIEWS_COLORS = ['#a00211', '#ffc107', '#2563eb', '#28a745', '#e83e8c', '#7c3aed'];
            var amzBgtReviewsBands = [];
            function amzBgtReviewsNormalizeBands(existing) {
                var prev = Array.isArray(existing) ? existing : [];
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.rev_from);
                    var to = parseFloat(keep.rev_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        rev_from: isFinite(from) ? from : '',
                        rev_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_REVIEWS_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtReviewsRatingOfRow(row) {
                var r = parseFloat(row && (row.bgt_reviews_rating != null ? row.bgt_reviews_rating : row.reviews));
                return isFinite(r) ? r : null;
            }
            function amzBgtReviewsBandIndexForRating(rating, bands) {
                if (rating == null || !isFinite(rating) || !Array.isArray(bands)) return -1;
                for (var i = 0; i < bands.length; i++) {
                    var from = parseFloat(bands[i].rev_from);
                    var to = parseFloat(bands[i].rev_to);
                    if (!isFinite(from) || !isFinite(to)) continue;
                    var nextFrom = (i < bands.length - 1) ? parseFloat(bands[i + 1].rev_from) : NaN;
                    var hit = (rating >= from && rating <= to)
                        || (isFinite(nextFrom) && rating > to && rating < nextFrom);
                    if (hit) return i;
                }
                return -1;
            }
            function amzBgtReviewsCounts(bands) {
                var rows = amzBgtCountRows();
                if (!rows) return null;
                var counts = (bands || []).map(function () { return 0; });
                var unmatched = 0;
                rows.forEach(function (row) {
                    var idx = amzBgtReviewsBandIndexForRating(amzBgtReviewsRatingOfRow(row), bands);
                    if (idx >= 0) counts[idx]++;
                    else unmatched++;
                });
                counts.unmatched = unmatched;
                counts.campaigns = rows.length;
                counts.universe = rows._universe;
                counts._live = !rows._partial;
                counts._partial = !!rows._partial;
                return counts;
            }
            // Per slab: how many of its campaigns get a different daily budget once this draft is applied
            // (new SBGT total, all rule parts included, vs the campaign's current BGT). Unlike the slab member count,
            // this moves as soon as the slab amount is typed.
            // Slab index of a campaign row for each rule panel (same lookups amzBgtDraftParts uses).
            function amzBgtSlabIndexFor(key, row, bands) {
                switch (key) {
                    case 'acos': return amzBgtFirstBandIndex(amzAcosValueOfRow(row), bands, 'acos_from', 'acos_to');
                    case 'views': return amzBgtFirstBandIndex(amzBgtViewsValueOfRow(row), bands, 'views_from', 'views_to');
                    case 'cvr': return amzBgtFirstBandIndex(amzBgtCvrValueOfRow(row), bands, 'cvr_from', 'cvr_to');
                    case 'prc': return amzBgtFirstBandIndex(amzBgtPrcValueOfRow(row), bands, 'prc_from', 'prc_to');
                    case 'reviews': return amzBgtReviewsBandIndexForRating(amzBgtReviewsRatingOfRow(row), bands);
                    case 'dil': return amzBgtFirstBandIndex(amzBgtDilValueOfRow(row), bands, 'dil_from', 'dil_to');
                    case 'gpft': return amzBgtFirstBandIndex(amzBgtGpftValueOfRow(row), bands, 'gpft_from', 'gpft_to');
                    case 'flag': return amzBgtFirstBandIndex(amzBgtFlagValueOfRow(row), bands, 'flag_from', 'flag_to');
                }
                return -1;
            }
            function amzBgtChangeCounts(key, bands) {
                var rows = amzBgtCountRows();
                if (!rows) return null;
                var out = (bands || []).map(function () { return 0; });
                rows.forEach(function (row) {
                    var idx = amzBgtSlabIndexFor(key, row, bands);
                    if (idx < 0) return;
                    var parts;
                    try { parts = amzBgtDraftParts(row); } catch (e) { return; }
                    var total = amzBgtFloorSum(Object.keys(parts).map(function (k) { return parts[k]; }));
                    if (total === null) total = 0;
                    var bgt = parseFloat(row.bgt);
                    var changes = total <= 0 ? true : (!isFinite(bgt) || Math.round(bgt) !== total);
                    if (changes) out[idx]++;
                });
                out._partial = !!rows._partial;
                return out;
            }
            function amzBgtWriteChangeCounts(tbodyId, changes) {
                var tbody = document.getElementById(tbodyId);
                if (!tbody || !changes) return;
                var partialNote = changes._partial ? ' (this page only, full count updating…)' : '';
                var fmt = function (n) { return Number(n).toLocaleString('en-US'); };
                // Writes "<rows that update>" as the cell number and "of <rows in the slab>" under it.
                var paint = function (td, n, inSlab, what) {
                    td.textContent = fmt(n);
                    var sub = document.createElement('div');
                    sub.className = 'amz-bgt-apply fw-normal';
                    sub.style.cssText = 'font-size:11px;line-height:1.1;color:#64748b;';
                    sub.textContent = 'of ' + fmt(inSlab);
                    td.appendChild(sub);
                    td.title = fmt(n) + ' of ' + fmt(inSlab) + ' campaign(s) ' + what + ' get a different daily budget with these values' + partialNote;
                };
                var trs = tbody.querySelectorAll('tr');
                var sumChange = 0;
                var sumSlab = 0;
                for (var i = 0; i < trs.length; i++) {
                    var td = trs[i].querySelector('td.amz-bgt-cnt');
                    if (!td) continue;
                    // The slab size is what amzBgtWriteBandCounts just wrote (first text node, before any sub-line).
                    var first = td.firstChild;
                    var inSlab = parseInt(String(first && first.nodeType === 3 ? first.textContent : td.textContent).replace(/[^0-9]/g, ''), 10);
                    if (!isFinite(inSlab)) inSlab = 0;
                    var n = changes[i] != null ? changes[i] : 0;
                    sumChange += n;
                    sumSlab += inSlab;
                    paint(td, n, inSlab, 'in this slab');
                    td.style.color = n > 0 ? '#b45309' : '';
                }
                var table = tbody.closest('table');
                var sumTd = table ? table.querySelector('tfoot.amz-bgt-cnt-foot td.amz-bgt-cnt-sum') : null;
                if (sumTd) paint(sumTd, sumChange, sumSlab, 'in these slabs');
                var panel = tbody.closest('.amz-bgt-col');
                var badge = panel ? panel.querySelector('.amz-bgt-count-badge:not(.is-nomatch)') : null;
                if (badge) {
                    badge.textContent = fmt(sumChange);
                    badge.title = fmt(sumChange) + ' of ' + fmt(sumSlab) + ' campaign(s) get a different daily budget with these values' + partialNote;
                }
            }
            function amzBgtReviewsRefreshCounts() {
                var counts = amzBgtReviewsCounts(amzBgtReviewsBands);
                amzBgtRefreshCountCells('amazonAdsBgtReviewsRuleBandsBody', counts);
                amzBgtPaintColumn('reviews', amzBgtReviewsBands, counts);
            }
            function amzBgtReviewsNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtReviewsBands, 'rev_from', 'rev_to', 'bgt');
                var i = amzBgtReviewsBands.length;
                return {
                    rev_from: next.from,
                    rev_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_REVIEWS_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_REVIEWS_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            function amzRenderBgtReviewsBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtReviewsRuleBandsBody');
                if (!tbody) return;
                var counts = amzBgtReviewsCounts(bands);
                var canDelete = bands.length > 1;
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.rev_from != null ? band.rev_from : '') + '" data-idx="' + i + '" data-field="rev_from" placeholder="2.99"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.rev_to != null ? band.rev_to : '') + '" data-idx="' + i + '" data-field="rev_to" placeholder="5"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="Negative values are allowed. Decimals allowed (e.g. 1.5 or -0.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtReviewsBands[idx]) return;
                        if (fld === 'bgt') amzBgtReviewsBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        else if (fld === 'rev_from' || fld === 'rev_to') amzBgtReviewsBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        else amzBgtReviewsBands[idx][fld] = el.value;
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtReviewsRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtReviewsRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtReviewsBands.length <= 1) return;
                        amzBgtReviewsBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtReviewsBands(amzBgtReviewsBands);
                    });
                });
                amzBgtReviewsRefreshCounts();
            }
            function amzLoadBgtReviewsBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtReviewsBands = amzBgtReviewsNormalizeBands(bands);
                amzRenderBgtReviewsBands(amzBgtReviewsBands);
            }
            function amzRefreshBgtReviewsRuleFromServer(cb) {
                amzBgtFetchRule(bgtReviewsRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtReviewsRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtReviewsModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtReviewsModalEl) {
                bgtReviewsModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtReviewsRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtReviewsAddBtn = document.getElementById('amazonAdsBgtReviewsRuleAddBandBtn');
            if (bgtReviewsAddBtn) {
                bgtReviewsAddBtn.addEventListener('click', function () {
                    amzBgtReviewsBands.push(amzBgtReviewsNewBand());
                    amzRenderBgtReviewsBands(amzBgtReviewsBands);
                });
            }
            var bgtReviewsSaveBtn = document.getElementById('amazonAdsBgtReviewsRuleSaveBtn');
            if (bgtReviewsSaveBtn) {
                bgtReviewsSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsBgtReviewsRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var cleaned = (amzBgtReviewsBands || []).map(function (b) {
                        return {
                            rev_from: (b.rev_from === '' || b.rev_from == null) ? NaN : parseFloat(b.rev_from),
                            rev_to: (b.rev_to === '' || b.rev_to == null) ? NaN : parseFloat(b.rev_to),
                            bgt: (b.bgt === '' || b.bgt == null) ? NaN : parseFloat(b.bgt),
                            label: (b.label || '').toString(), color: (b.color || '#6c757d').toString()
                        };
                    });
                    if (!cleaned.length) { if (err) { err.textContent = 'Add at least one slab before saving.'; err.classList.remove('d-none'); } return; }
                    for (var ri = 0; ri < cleaned.length; ri++) {
                        var rb = cleaned[ri];
                        if (!isFinite(rb.rev_from) || !isFinite(rb.rev_to) || !isFinite(rb.bgt)) { if (err) { err.textContent = 'Every slab needs numeric From, To, and Bgt Reviews values.'; err.classList.remove('d-none'); } return; }
                        if (rb.rev_from > rb.rev_to) { if (err) { err.textContent = 'Each slab needs From ≤ To.'; err.classList.remove('d-none'); } return; }
                    }
                    bgtReviewsSaveBtn.disabled = true;
                    fetch(bgtReviewsRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ bands: cleaned })
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsBgtReviewsRule = b.rule || window.amazonAdsBgtReviewsRule;
                            amzBgtNoteSaved('BGT Vs REVIEWS');
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { bgtReviewsSaveBtn.disabled = false; });
                });
            }

            // ---- BGT Vs Dil (Dil% → Bgt Dil); 3 default slabs, Pink → Green → Red ----
            var AMZ_BGT_DIL_DEFAULTS = [
                { dil_from: 50, dil_to: 9999, bgt: 3, label: 'Pink', color: '#e83e8c' },
                { dil_from: 25, dil_to: 50, bgt: 2, label: 'Green', color: '#28a745' },
                { dil_from: 0, dil_to: 25, bgt: 1, label: 'Red', color: '#a00211' }
            ];
            var AMZ_BGT_DIL_LABELS = ['Pink', 'Green', 'Red', 'Blue', 'Yellow', 'Purple'];
            var AMZ_BGT_DIL_COLORS = ['#e83e8c', '#28a745', '#a00211', '#2563eb', '#ffc107', '#7c3aed'];
            var amzBgtDilBands = [];
            function amzBgtDilNormalizeBands(existing) {
                var prev = Array.isArray(existing) ? existing : [];
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.dil_from);
                    var to = parseFloat(keep.dil_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        dil_from: isFinite(from) ? from : '',
                        dil_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_DIL_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtDilNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtDilBands, 'dil_from', 'dil_to', 'bgt');
                var i = amzBgtDilBands.length;
                return {
                    dil_from: next.from,
                    dil_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_DIL_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_DIL_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            function amzBgtDilValueOfRow(row) {
                var n = parseFloat(row && (row.bgt_dil_value != null ? row.bgt_dil_value : row.dil));
                if (isFinite(n)) return n;
                var inv = parseFloat(row && row.Inv);
                var ovl30 = parseFloat(row && row.ovl30) || 0;
                if (isFinite(inv) && inv > 0) return (ovl30 / inv) * 100;
                if (isFinite(inv) && inv === 0) return 0;
                return null;
            }
            function amzBgtDilCounts(bands) {
                return amzBgtCountByBands(bands, 'dil_from', 'dil_to', amzBgtDilValueOfRow);
            }
            function amzBgtDilRefreshCounts() {
                var counts = amzBgtDilCounts(amzBgtDilBands);
                amzBgtRefreshCountCells('amazonAdsBgtDilRuleBandsBody', counts);
                amzBgtPaintColumn('dil', amzBgtDilBands, counts);
            }
            function amzRenderBgtDilBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtDilRuleBandsBody');
                if (!tbody) return;
                var canDelete = bands.length > 1;
                var counts = amzBgtDilCounts(bands);
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.dil_from != null ? band.dil_from : '') + '" data-idx="' + i + '" data-field="dil_from" placeholder="0"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.dil_to != null ? band.dil_to : '') + '" data-idx="' + i + '" data-field="dil_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="0 is allowed. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtDilBands[idx]) return;
                        if (fld === 'bgt') {
                            amzBgtDilBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        } else if (fld === 'dil_from' || fld === 'dil_to') {
                            amzBgtDilBands[idx][fld] = (el.value === '' ? '' : parseFloat(el.value));
                        } else {
                            amzBgtDilBands[idx][fld] = el.value;
                        }
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtDilRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtDilRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtDilBands.length <= 1) return;
                        amzBgtDilBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtDilBands(amzBgtDilBands);
                    });
                });
                amzBgtDilRefreshCounts();
            }
            function amzLoadBgtDilBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtDilBands = amzBgtDilNormalizeBands(bands);
                amzRenderBgtDilBands(amzBgtDilBands);
            }
            function amzRefreshBgtDilRuleFromServer(cb) {
                amzBgtFetchRule(bgtDilRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtDilRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtDilModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtDilModalEl) {
                bgtDilModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtDilRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtDilAddBtn = document.getElementById('amazonAdsBgtDilRuleAddBandBtn');
            if (bgtDilAddBtn) {
                bgtDilAddBtn.addEventListener('click', function () {
                    amzBgtDilBands.push(amzBgtDilNewBand());
                    amzRenderBgtDilBands(amzBgtDilBands);
                });
            }
            var bgtDilSaveBtn = document.getElementById('amazonAdsBgtDilRuleSaveBtn');
            if (bgtDilSaveBtn) {
                bgtDilSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsBgtDilRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var cleaned = (amzBgtDilBands || []).map(function (b) {
                        return {
                            dil_from: (b.dil_from === '' || b.dil_from == null) ? NaN : parseFloat(b.dil_from),
                            dil_to: (b.dil_to === '' || b.dil_to == null) ? NaN : parseFloat(b.dil_to),
                            bgt: (b.bgt === '' || b.bgt == null) ? NaN : parseFloat(b.bgt),
                            label: (b.label || '').toString(), color: (b.color || '#6c757d').toString()
                        };
                    });
                    if (!cleaned.length) { if (err) { err.textContent = 'Add at least one slab before saving.'; err.classList.remove('d-none'); } return; }
                    for (var i = 0; i < cleaned.length; i++) {
                        var vb = cleaned[i];
                        if (!isFinite(vb.dil_from) || !isFinite(vb.dil_to) || !isFinite(vb.bgt)) { if (err) { err.textContent = 'Every slab needs numeric From, To, and Bgt Dil values.'; err.classList.remove('d-none'); } return; }
                        if (vb.dil_from > vb.dil_to) { if (err) { err.textContent = 'Each slab needs From ≤ To.'; err.classList.remove('d-none'); } return; }
                    }
                    bgtDilSaveBtn.disabled = true;
                    fetch(bgtDilRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ bands: cleaned })
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsBgtDilRule = b.rule || window.amazonAdsBgtDilRule;
                            amzBgtNoteSaved('BGT Vs Dil');
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { bgtDilSaveBtn.disabled = false; });
                });
            }

            // ---- BGT Vs GPFT% Rule (campaign Avg GPFT% → Bgt); dynamic slabs, negatives allowed ----
            var AMZ_BGT_GPFT_DEFAULTS = [
                { gpft_from: 30, gpft_to: 9999, bgt: 0, label: 'Pink', color: '#e83e8c' },
                { gpft_from: 15, gpft_to: 30, bgt: 0, label: 'Green', color: '#28a745' },
                { gpft_from: -9999, gpft_to: 15, bgt: 0, label: 'Red', color: '#a00211' }
            ];
            var AMZ_BGT_GPFT_LABELS = ['Pink', 'Green', 'Red', 'Yellow', 'Purple', 'Blue'];
            var AMZ_BGT_GPFT_COLORS = ['#e83e8c', '#28a745', '#a00211', '#ffc107', '#7c3aed', '#2563eb'];
            function amzBgtGpftNormalizeBands(existing) {
                var prev = Array.isArray(existing) ? existing : [];
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.gpft_from);
                    var to = parseFloat(keep.gpft_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        gpft_from: isFinite(from) ? from : '',
                        gpft_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_GPFT_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtGpftNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtGpftBands, 'gpft_from', 'gpft_to', 'bgt');
                var i = amzBgtGpftBands.length;
                return {
                    gpft_from: next.from,
                    gpft_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_GPFT_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_GPFT_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            function amzBgtGpftValueOfRow(row) {
                var raw = row && (row.bgt_gpft_value != null && row.bgt_gpft_value !== '' ? row.bgt_gpft_value : row.gpft);
                var n = parseFloat(raw);
                return isFinite(n) ? n : null;
            }
            function amzBgtGpftCounts(bands) {
                return amzBgtCountByBands(bands, 'gpft_from', 'gpft_to', amzBgtGpftValueOfRow);
            }
            function amzBgtGpftRefreshCounts() {
                var counts = amzBgtGpftCounts(amzBgtGpftBands);
                amzBgtRefreshCountCells('amazonAdsBgtGpftRuleBandsBody', counts);
                amzBgtPaintColumn('gpft', amzBgtGpftBands, counts);
            }
            function amzRenderBgtGpftBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtGpftRuleBandsBody');
                if (!tbody) return;
                var canDelete = bands.length > 1;
                var counts = amzBgtGpftCounts(bands);
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.gpft_from != null ? band.gpft_from : '') + '" data-idx="' + i + '" data-field="gpft_from" placeholder="-9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.gpft_to != null ? band.gpft_to : '') + '" data-idx="' + i + '" data-field="gpft_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="0 and negatives are allowed. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtGpftBands[idx]) return;
                        amzBgtGpftBands[idx][fld] = (el.value === '' || el.value === '-' ? '' : parseFloat(el.value));
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtGpftRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtGpftRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtGpftBands.length <= 1) return;
                        amzBgtGpftBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtGpftBands(amzBgtGpftBands);
                    });
                });
                amzBgtGpftRefreshCounts();
            }
            function amzLoadBgtGpftBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtGpftBands = amzBgtGpftNormalizeBands(bands);
                amzRenderBgtGpftBands(amzBgtGpftBands);
            }
            function amzRefreshBgtGpftRuleFromServer(cb) {
                amzBgtFetchRule(bgtGpftRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtGpftRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtGpftModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtGpftModalEl) {
                bgtGpftModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtGpftRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtGpftAddBtn = document.getElementById('amazonAdsBgtGpftRuleAddBandBtn');
            if (bgtGpftAddBtn) {
                bgtGpftAddBtn.addEventListener('click', function () {
                    amzBgtGpftBands.push(amzBgtGpftNewBand());
                    amzRenderBgtGpftBands(amzBgtGpftBands);
                });
            }

            // ---- BGT Vs FLAG Rule (flagged campaigns only; gap = GPFT% − ACOS% → Bgt); dynamic slabs, negatives allowed ----
            var AMZ_BGT_FLAG_DEFAULTS = [
                { flag_from: 25, flag_to: 9999, bgt: 0, label: 'Pink', color: '#e83e8c' },
                { flag_from: 10, flag_to: 25, bgt: 0, label: 'Green', color: '#28a745' },
                { flag_from: 0, flag_to: 10, bgt: 0, label: 'Blue', color: '#2563eb' }
            ];
            var AMZ_BGT_FLAG_LABELS = ['Pink', 'Green', 'Blue', 'Yellow', 'Purple', 'Red'];
            var AMZ_BGT_FLAG_COLORS = ['#e83e8c', '#28a745', '#2563eb', '#ffc107', '#7c3aed', '#a00211'];
            function amzBgtFlagNormalizeBands(existing) {
                var prev = Array.isArray(existing) ? existing : [];
                var out = [];
                prev.forEach(function (keep) {
                    if (!keep || typeof keep !== 'object') return;
                    var from = parseFloat(keep.flag_from);
                    var to = parseFloat(keep.flag_to);
                    var bgt = parseFloat(keep.bgt);
                    out.push({
                        flag_from: isFinite(from) ? from : '',
                        flag_to: isFinite(to) ? to : '',
                        bgt: isFinite(bgt) ? bgt : '',
                        label: keep.label != null ? String(keep.label) : '',
                        color: keep.color || '#6c757d'
                    });
                });
                return out.length ? out : AMZ_BGT_FLAG_DEFAULTS.map(function (d) { return Object.assign({}, d); });
            }
            function amzBgtFlagNewBand() {
                var next = amzBgtNextAddedSlab(amzBgtFlagBands, 'flag_from', 'flag_to', 'bgt');
                var i = amzBgtFlagBands.length;
                return {
                    flag_from: next.from,
                    flag_to: next.to,
                    bgt: next.amt,
                    label: AMZ_BGT_FLAG_LABELS[i] || ('Slab ' + (i + 1)),
                    color: AMZ_BGT_FLAG_COLORS[i] || AMZ_BGT_COL_COLORS[i % AMZ_BGT_COL_COLORS.length]
                };
            }
            // Gap (GPFT% − ACOS%) of a flagged campaign; null for a campaign with no flag.
            function amzBgtFlagValueOfRow(row) {
                var raw = row ? row.bgt_flag_value : null;
                if (raw === null || raw === undefined || raw === '') return null;
                var n = parseFloat(raw);
                return isFinite(n) ? n : null;
            }
            function amzBgtFlagCounts(bands) {
                return amzBgtCountByBands(bands, 'flag_from', 'flag_to', amzBgtFlagValueOfRow, true);
            }
            function amzBgtFlagRefreshCounts() {
                var counts = amzBgtFlagCounts(amzBgtFlagBands);
                amzBgtRefreshCountCells('amazonAdsBgtFlagRuleBandsBody', counts);
                amzBgtPaintColumn('flag', amzBgtFlagBands, counts);
            }
            function amzRenderBgtFlagBands(bands) {
                var tbody = document.getElementById('amazonAdsBgtFlagRuleBandsBody');
                if (!tbody) return;
                var canDelete = bands.length > 1;
                tbody.innerHTML = '';
                bands.forEach(function (band, i) {
                    var tr = document.createElement('tr');
                    tr.innerHTML = ''
                        + '<td class="text-muted small">' + (i + 1) + '</td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.flag_from != null ? band.flag_from : '') + '" data-idx="' + i + '" data-field="flag_from" placeholder="0"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.flag_to != null ? band.flag_to : '') + '" data-idx="' + i + '" data-field="flag_to" placeholder="9999"></td>'
                        + '<td><input type="text" inputmode="decimal" step="0.01" class="form-control form-control-sm" value="' + (band.bgt != null ? band.bgt : '') + '" data-idx="' + i + '" data-field="bgt" title="0 and negatives are allowed. Decimals allowed (e.g. 1.5) — the SBGT total is floored when pushed (4.5 → 4)."></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-remove-idx="' + i + '" title="Delete slab"' + (canDelete ? '' : ' disabled') + '><i class="fas fa-trash"></i></button></td>';
                    tbody.appendChild(tr);
                });
                tbody.querySelectorAll('input[data-idx]').forEach(function (inp) {
                    var writeBand = function (el) {
                        var idx = +el.dataset.idx, fld = el.dataset.field;
                        if (!amzBgtFlagBands[idx]) return;
                        amzBgtFlagBands[idx][fld] = (el.value === '' || el.value === '-' ? '' : parseFloat(el.value));
                    };
                    inp.addEventListener('input', function () {
                        writeBand(this);
                        amzBgtFlagRefreshCounts();
                    });
                    inp.addEventListener('change', function () {
                        writeBand(this);
                        amzBgtFlagRefreshCounts();
                    });
                });
                tbody.querySelectorAll('[data-remove-idx]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (amzBgtFlagBands.length <= 1) return;
                        amzBgtFlagBands.splice(+this.dataset.removeIdx, 1);
                        amzRenderBgtFlagBands(amzBgtFlagBands);
                    });
                });
                amzBgtFlagRefreshCounts();
            }
            function amzLoadBgtFlagBandsFromRule(rule) {
                var bands = (rule && Array.isArray(rule.bands)) ? rule.bands : [];
                amzBgtFlagBands = amzBgtFlagNormalizeBands(bands);
                amzRenderBgtFlagBands(amzBgtFlagBands);
            }
            function amzRefreshBgtFlagRuleFromServer(cb) {
                amzBgtFetchRule(bgtFlagRuleGetUrl, function (body) {
                    if (body && body.rule) window.amazonAdsBgtFlagRule = body.rule;
                    if (cb) cb();
                });
            }
            var bgtFlagModalEl = document.getElementById('amazonAdsBgtRulesModal');
            if (bgtFlagModalEl) {
                bgtFlagModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsBgtFlagRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                });
            }
            var bgtFlagAddBtn = document.getElementById('amazonAdsBgtFlagRuleAddBandBtn');
            if (bgtFlagAddBtn) {
                bgtFlagAddBtn.addEventListener('click', function () {
                    amzBgtFlagBands.push(amzBgtFlagNewBand());
                    amzRenderBgtFlagBands(amzBgtFlagBands);
                });
            }

            var AMZ_AUTO_PUSH_PULL_KEY = 'amzAutoPushPull';
            // Held in memory only: a reload always starts OFF, so opening or reloading the page never pulls or pushes.
            var amzAutoPushPullFlag = false;
            try { localStorage.removeItem(AMZ_AUTO_PUSH_PULL_KEY); } catch (e) {}
            function amzAutoPushPullOn() { return amzAutoPushPullFlag; }
            function amzPaintAutoPushPullBtn() {
                var btn = document.getElementById('amazonAdsAutoPushPullBtn');
                if (!btn) return;
                var on = amzAutoPushPullOn();
                btn.classList.toggle('is-on', on);
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                btn.textContent = 'Auto Push & Pull: ' + (on ? 'ON' : 'OFF');
            }
            function amzBgtSyncBandsFromDom(tbodyId, bands) {
                var tbody = document.getElementById(tbodyId);
                if (!tbody || !Array.isArray(bands)) return;
                tbody.querySelectorAll('input[data-idx][data-field]').forEach(function (el) {
                    var idx = +el.dataset.idx;
                    var fld = el.dataset.field;
                    if (!bands[idx]) return;
                    bands[idx][fld] = el.value === '' ? '' : parseFloat(el.value);
                });
            }
            function amzBgtCleanRuleBands(bands, fromKey, toKey, amtKey) {
                return (bands || []).map(function (b) {
                    var row = { label: (b.label || '').toString(), color: (b.color || '#6c757d').toString() };
                    [fromKey, toKey, amtKey].forEach(function (k) {
                        row[k] = (b[k] === '' || b[k] == null) ? NaN : parseFloat(b[k]);
                    });
                    return row;
                });
            }
            function amzBgtValidateRuleBands(cleaned, fromKey, toKey, amtKey, label) {
                if (!cleaned.length) return label + ': add at least one slab before saving.';
                for (var i = 0; i < cleaned.length; i++) {
                    var row = cleaned[i];
                    if (!isFinite(row[fromKey]) || !isFinite(row[toKey]) || !isFinite(row[amtKey])) {
                        return label + ': every slab needs numeric From, To, and budget.';
                    }
                }
                return '';
            }
            function amzBgtPostRule(url, bands) {
                return fetch(amzBgtScoped(url), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ bands: bands })
                }).then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body || {} }; }); });
            }
            var amzBgtPendingSave = null;
            function amzBgtBandsFromInputs(spec) {
                var copy = (spec.bands || []).map(function (b) { return Object.assign({}, b); });
                var tbody = document.getElementById(spec.body);
                if (!tbody) return copy;
                tbody.querySelectorAll('input[data-idx][data-field]').forEach(function (el) {
                    var idx = +el.dataset.idx;
                    var fld = el.dataset.field;
                    if (!copy[idx]) return;
                    var raw = String(el.value == null ? '' : el.value).replace(/,/g, '').trim();
                    copy[idx][fld] = raw === '' ? '' : parseFloat(raw);
                });
                return copy;
            }
            function amzBgtCollectSaveJobs() {
                var specs = [
                    { label: 'BGT Vs ACOS', url: bgtRuleSaveUrl, body: 'amazonAdsBgtRuleBandsBody', bands: amzCurrentBands, from: 'acos_from', to: 'acos_to', amt: 'sbgt', store: 'amazonAdsBgtRule', load: amzLoadBandsFromRule },
                    { label: 'BGT Vs VIEWS', url: bgtViewsRuleSaveUrl, body: 'amazonAdsBgtViewsRuleBandsBody', bands: amzBgtViewsBands, from: 'views_from', to: 'views_to', amt: 'bgt', store: 'amazonAdsBgtViewsRule', load: amzLoadBgtViewsBandsFromRule },
                    { label: 'BGT Vs CVR', url: bgtCvrRuleSaveUrl, body: 'amazonAdsBgtCvrRuleBandsBody', bands: amzBgtCvrBands, from: 'cvr_from', to: 'cvr_to', amt: 'bgt', store: 'amazonAdsBgtCvrRule', load: amzLoadBgtCvrBandsFromRule },
                    { label: 'BGT PRC', url: bgtPrcRuleSaveUrl, body: 'amazonAdsBgtPrcRuleBandsBody', bands: amzBgtPrcBands, from: 'prc_from', to: 'prc_to', amt: 'bgt', store: 'amazonAdsBgtPrcRule', load: amzLoadBgtPrcBandsFromRule },
                    { label: 'BGT Vs REVIEWS', url: bgtReviewsRuleSaveUrl, body: 'amazonAdsBgtReviewsRuleBandsBody', bands: amzBgtReviewsBands, from: 'rev_from', to: 'rev_to', amt: 'bgt', store: 'amazonAdsBgtReviewsRule', load: amzLoadBgtReviewsBandsFromRule },
                    { label: 'BGT Vs Dil', url: bgtDilRuleSaveUrl, body: 'amazonAdsBgtDilRuleBandsBody', bands: amzBgtDilBands, from: 'dil_from', to: 'dil_to', amt: 'bgt', store: 'amazonAdsBgtDilRule', load: amzLoadBgtDilBandsFromRule },
                    { label: 'BGT Vs GPFT%', url: bgtGpftRuleSaveUrl, body: 'amazonAdsBgtGpftRuleBandsBody', bands: amzBgtGpftBands, from: 'gpft_from', to: 'gpft_to', amt: 'bgt', store: 'amazonAdsBgtGpftRule', load: amzLoadBgtGpftBandsFromRule },
                    { label: 'BGT Vs FLAG', url: bgtFlagRuleSaveUrl, body: 'amazonAdsBgtFlagRuleBandsBody', bands: amzBgtFlagBands, from: 'flag_from', to: 'flag_to', amt: 'bgt', store: 'amazonAdsBgtFlagRule', load: amzLoadBgtFlagBandsFromRule }
                ];
                var jobs = [];
                var errors = [];
                for (var i = 0; i < specs.length; i++) {
                    var spec = specs[i];
                    try {
                        var cleaned = amzBgtCleanRuleBands(amzBgtBandsFromInputs(spec), spec.from, spec.to, spec.amt);
                        var problem = amzBgtValidateRuleBands(cleaned, spec.from, spec.to, spec.amt, spec.label);
                        if (problem) { errors.push(problem); continue; }
                        jobs.push({ spec: spec, bands: cleaned });
                    } catch (err) {
                        errors.push(spec.label + ': ' + ((err && err.message) ? err.message : 'could not read slabs'));
                    }
                }
                return { jobs: jobs, error: errors.join('\n') };
            }
            function amzBgtSaveAndApply(ev) {
                if (ev && ev.preventDefault) ev.preventDefault();
                var btn = document.getElementById('amazonAdsBgtSaveApplyBtn');
                var st = document.getElementById('amz-bgt-status');
                var jobs = [];
                try {
                    amzBgtServerLoadGen++;
                    var collected = amzBgtCollectSaveJobs();
                    amzBgtPendingSave = null;
                    jobs = collected.jobs || [];
                    if (!jobs.length || collected.error) {
                        // Never save only some of the rules: stop and show what is wrong.
                        var msg = collected.error || 'Nothing to save.';
                        if (st) {
                            delete st.dataset.phase;
                            st.textContent = 'Not saved. ' + msg.replace(/\n/g, ' ');
                            st.className = 'small text-danger fw-semibold me-auto';
                        }
                        window.alert('Nothing was saved.\n' + msg);
                        return;
                    }
                } catch (err) {
                    window.alert((err && err.message) ? err.message : 'Save failed.');
                    return;
                }
                if (btn) btn.disabled = true;
                if (st) st.dataset.phase = 'save';
                amzBgtWriteStatus('Saving rules…', true);
                Promise.all(jobs.map(function (job) { return amzBgtPostRule(job.spec.url, job.bands); }))
                    .then(function (outs) {
                        for (var n = 0; n < outs.length; n++) {
                            var out = outs[n] || {};
                            var body = out.body || {};
                            if (!out.ok || body.status === 422 || body.status === 500) {
                                throw new Error(jobs[n].spec.label + ': ' + (body.message || body.error || 'Save failed.'));
                            }
                            var saved = (body.rule && Array.isArray(body.rule.bands) && body.rule.bands.length)
                                ? body.rule
                                : { bands: jobs[n].bands };
                            window[jobs[n].spec.store] = saved;
                            if (typeof jobs[n].spec.load === 'function') jobs[n].spec.load(saved);
                        }
                        if (typeof amzFillAcosFilterOptions === 'function') amzFillAcosFilterOptions();
                        if (typeof amzUpdatePushButtons === 'function') amzUpdatePushButtons();
                        amzSbgtAutoPushedKey = {};
                        if (st) st.dataset.phase = 'apply';
                        amzBgtWriteStatus('Applying to the page…', true);
                        amzBgtMarkRulesSaved();
                        if (typeof amzBgtRefreshAllRuleCounts === 'function') amzBgtRefreshAllRuleCounts();
                        if (typeof amzBgtRequestRecount === 'function') amzBgtRequestRecount();
                        // The rules are saved at this point. Do not keep the button locked on a slow grid reload.
                        var reloaded = table ? Promise.resolve(amzSetDataFresh()).catch(function () { return null; }) : Promise.resolve();
                        var slow = new Promise(function (resolve) { setTimeout(function () { resolve('slow'); }, 6000); });
                        reloaded.then(function () {
                            amzRefreshUiSoon();
                            var cur = document.getElementById('amz-bgt-status');
                            if (cur && cur.dataset.refreshing === '1') {
                                delete cur.dataset.refreshing;
                                amzBgtWriteStatus('Saved and applied.', false);
                            }
                        });
                        return Promise.race([reloaded.then(function () { return 'done'; }), slow]);
                    })
                    .then(function (how) {
                        amzRefreshUiSoon();
                        if (st) delete st.dataset.phase;
                        if (how === 'slow') {
                            if (st) st.dataset.refreshing = '1';
                            amzBgtWriteStatus('Saved. The grid is still refreshing…', true);
                            return;
                        }
                        amzBgtWriteStatus(amzAutoPushPullOn()
                            ? 'Saved and applied. Auto Push & Pull is on.'
                            : 'Saved and applied.', false);
                    })
                    .catch(function (err) {
                        if (st) { delete st.dataset.phase; st.className = 'small text-danger fw-semibold me-auto'; st.textContent = (err && err.message) ? err.message : 'Network or server error.'; }
                    })
                    .finally(function () { if (btn) btn.disabled = false; });
            }
            window.amzBgtSaveAndApply = amzBgtSaveAndApply;
            var bgtSaveApplyBtn = document.getElementById('amazonAdsBgtSaveApplyBtn');
            if (bgtSaveApplyBtn) bgtSaveApplyBtn.addEventListener('click', amzBgtSaveAndApply);
            amzLoadBandsFromRule(window.amazonAdsBgtRule || {});
            amzLoadBgtViewsBandsFromRule(window.amazonAdsBgtViewsRule || {});
            amzLoadBgtCvrBandsFromRule(window.amazonAdsBgtCvrRule || {});
            amzLoadBgtPrcBandsFromRule(window.amazonAdsBgtPrcRule || {});
            amzLoadBgtReviewsBandsFromRule(window.amazonAdsBgtReviewsRule || {});
            amzLoadBgtDilBandsFromRule(window.amazonAdsBgtDilRule || {});
            amzLoadBgtGpftBandsFromRule(window.amazonAdsBgtGpftRule || {});
            amzLoadBgtFlagBandsFromRule(window.amazonAdsBgtFlagRule || {});
            amzBgtPollStoredCounts();

            // ---- BGT Rules (SP + SB) / SBGT HL switch: one modal, two rule sets ----
            var amzBgtRuleLoaders = {
                acos: amzLoadBandsFromRule, views: amzLoadBgtViewsBandsFromRule, cvr: amzLoadBgtCvrBandsFromRule, prc: amzLoadBgtPrcBandsFromRule,
                reviews: amzLoadBgtReviewsBandsFromRule, dil: amzLoadBgtDilBandsFromRule, gpft: amzLoadBgtGpftBandsFromRule, flag: amzLoadBgtFlagBandsFromRule
            };
            var amzBgtSubDefault = (function () { var el = document.getElementById('amazonAdsBgtRulesModalSub'); return el ? el.textContent : ''; })();
            function amzBgtPaintModeUi() {
                var hl = amzBgtMode === 'hl';
                var modalEl = document.getElementById('amazonAdsBgtRulesModal');
                var titleEl = document.getElementById('amazonAdsBgtRulesModalLabel');
                var subEl = document.getElementById('amazonAdsBgtRulesModalSub');
                if (modalEl) modalEl.classList.toggle('amz-bgt-mode-hl', hl);
                if (titleEl) titleEl.textContent = hl ? 'SBGT HL Rules' : 'BGT Rules';
                if (subEl) {
                    subEl.textContent = hl
                        ? 'Rules for HL campaigns only (Sponsored Brands campaigns named "… HL" or "… HEAD"). They do not change SP or other SB campaigns, which follow BGT Rules. ' + amzBgtSubDefault
                        : 'Rules for SP and SB campaigns. HL campaigns are set in SBGT HL. ' + amzBgtSubDefault;
                }
            }
            function amzBgtSetMode(mode) {
                mode = mode === 'hl' ? 'hl' : 'default';
                if (mode === amzBgtMode) return;
                var leaving = {};
                Object.keys(AMZ_BGT_RULE_SLOTS).forEach(function (k) { leaving[k] = window[AMZ_BGT_RULE_SLOTS[k]]; });
                amzBgtRuleSets[amzBgtMode] = leaving;
                amzBgtMode = mode;
                var incoming = amzBgtRuleSets[mode] || {};
                // Nothing counted, staged or edited for the other set may leak into this one.
                amzBgtServerLoadGen++;
                amzBgtDraftEdited = false;
                amzBgtAwaitingRecount = false;
                if (amzBgtSaveCountsTimer) { clearTimeout(amzBgtSaveCountsTimer); amzBgtSaveCountsTimer = null; }
                amzBgtStaged = { columns: {}, sum: null, dirty: false };
                amzBgtCountsStamp = '';
                var counts = mode === 'hl' ? window.amazonAdsHlBgtCounts : window.amazonAdsBgtCounts;
                amzBgtSaved = (counts && typeof counts === 'object') ? counts : null;
                amzBgtPaintModeUi();
                Object.keys(amzBgtRuleLoaders).forEach(function (k) {
                    var rule = incoming[k] || leaving[k] || {};
                    window[AMZ_BGT_RULE_SLOTS[k]] = rule;
                    amzBgtRuleLoaders[k](rule);
                });
                if (typeof amzFillAcosFilterOptions === 'function') amzFillAcosFilterOptions();
                if (typeof amzBgtRefreshAllRuleCounts === 'function') amzBgtRefreshAllRuleCounts();
                if (amzBgtPollStoredCounts.timer) { clearTimeout(amzBgtPollStoredCounts.timer); amzBgtPollStoredCounts.timer = null; }
                amzBgtPollStoredCounts();
            }
            window.amzBgtSetMode = amzBgtSetMode;
            (function () {
                // These buttons sit on the element, so they run before Bootstrap's own click handler opens the modal.
                var bgtBtn = document.getElementById('amazonAdsBgtRulesBtn');
                var hlBtn = document.getElementById('amazonAdsSbgtHlRulesBtn');
                var modalEl = document.getElementById('amazonAdsBgtRulesModal');
                if (bgtBtn) bgtBtn.addEventListener('click', function () { amzBgtSetMode('default'); });
                if (hlBtn) hlBtn.addEventListener('click', function () { amzBgtSetMode('hl'); });
                if (modalEl) modalEl.addEventListener('hidden.bs.modal', function () { amzBgtSetMode('default'); });
            })();
            (function () {
                // Capture phase: runs before a slab input repaints, so stored sums are skipped once a rule is being edited.
                var modal = document.getElementById('amazonAdsBgtRulesModal');
                if (!modal) return;
                // Editing a rule needs every campaign (not just this page) to recalc the counts and the DAILY BGT badge.
                // The full set is fetched once, on the first edit, then every further edit recalcs instantly.
                var universeTimer = null;
                // Every panel's Count column depends on all the other panels' amounts (they add up to each campaign's
                // new budget), so one edit recounts them all once typing pauses.
                var recountTimer = null;
                function recountAllSoon() {
                    if (recountTimer) clearTimeout(recountTimer);
                    recountTimer = setTimeout(function () { recountTimer = null; amzBgtRefreshAllRuleCounts(); }, 250);
                }
                function draftTouched() {
                    amzBgtDraftEdited = true;
                    recountAllSoon();
                    if (universeTimer) clearTimeout(universeTimer);
                    universeTimer = setTimeout(function () { universeTimer = null; amzBgtEnsureUniverse(); }, 400);
                }
                modal.addEventListener('input', function (e) {
                    if (e.target && e.target.matches && e.target.matches('.amz-bgt-cols input')) draftTouched();
                }, true);
                modal.addEventListener('click', function (e) {
                    if (e.target && e.target.closest && e.target.closest('.amz-bgt-add, [data-remove-idx]')) draftTouched();
                }, true);
            })();
            var autoPushPullBtn = document.getElementById('amazonAdsAutoPushPullBtn');
            if (autoPushPullBtn) {
                amzPaintAutoPushPullBtn();
                autoPushPullBtn.addEventListener('click', function () {
                    var next = !amzAutoPushPullOn();
                    amzAutoPushPullFlag = next;
                    amzPaintAutoPushPullBtn();
                    var st = document.getElementById('amz-bgt-status');
                    if (!next) {
                        if (st) st.textContent = 'Auto Push & Pull is off.';
                        return;
                    }
                    if (st) st.textContent = 'Auto Push & Pull is on. Pulling live Amazon values and pushing mismatches…';
                    amzSbgtAutoPushedKey = {};
                    amzAutoPushChangedSbgt();
                });
            }

            (function () {
                var minKey = 'amzBgtPanelMin';
                var maxKey = null;
                function minSet() {
                    try {
                        var raw = JSON.parse(localStorage.getItem(minKey) || '[]');
                        return new Set(Array.isArray(raw) ? raw : []);
                    } catch (e) { return new Set(); }
                }
                function saveMin(set) {
                    try { localStorage.setItem(minKey, JSON.stringify(Array.from(set))); } catch (e) {}
                }
                function resizeBgtCharts() {
                    Object.keys(amzBgtColCharts).forEach(function (k) {
                        if (amzBgtColCharts[k]) { try { amzBgtColCharts[k].resize(); } catch (e) {} }
                    });
                }
                function paintMin() {
                    var min = minSet();
                    var cols = document.querySelector('#amazonAdsBgtRulesModal .amz-bgt-cols');
                    if (cols) cols.classList.toggle('is-expanded', !!maxKey);
                    document.querySelectorAll('#amazonAdsBgtRulesModal [data-amz-bgt-panel]').forEach(function (el) {
                        var key = el.getAttribute('data-amz-bgt-panel');
                        var on = min.has(key);
                        var expanded = key === maxKey;
                        el.classList.toggle('is-min', on && !expanded);
                        el.classList.toggle('is-max', expanded);
                        var title = ((el.querySelector('.amz-bgt-title') || {}).textContent || 'rule').trim();
                        var btn = el.querySelector('.amz-bgt-min-btn');
                        if (btn) {
                            btn.textContent = (on && !expanded) ? '+' : '−';
                            btn.title = ((on && !expanded) ? 'Maximize ' : 'Minimize ') + title;
                            btn.setAttribute('aria-label', btn.title);
                        }
                        var exp = el.querySelector('.amz-bgt-exp-btn');
                        if (exp) {
                            exp.textContent = expanded ? '⤡' : '⤢';
                            exp.title = (expanded ? 'Restore ' : 'Expand ') + title;
                            exp.setAttribute('aria-label', exp.title);
                        }
                    });
                    resizeBgtCharts();
                }
                document.addEventListener('click', function (e) {
                    var expBtn = e.target && e.target.closest ? e.target.closest('#amazonAdsBgtRulesModal .amz-bgt-exp-btn') : null;
                    if (expBtn) {
                        e.preventDefault();
                        e.stopPropagation();
                        var col = expBtn.closest('[data-amz-bgt-panel]');
                        if (!col) return;
                        var key = col.getAttribute('data-amz-bgt-panel');
                        var min = minSet();
                        if (maxKey === key) {
                            maxKey = null;
                        } else {
                            maxKey = key;
                            min.delete(key);
                            saveMin(min);
                        }
                        paintMin();
                        setTimeout(resizeBgtCharts, 60);
                        return;
                    }
                    var btn = e.target && e.target.closest ? e.target.closest('#amazonAdsBgtRulesModal .amz-bgt-min-btn') : null;
                    if (btn) {
                        e.preventDefault();
                        e.stopPropagation();
                        var col = btn.closest('[data-amz-bgt-panel]');
                        if (!col) return;
                        var min = minSet();
                        var key = col.getAttribute('data-amz-bgt-panel');
                        if (maxKey === key) maxKey = null;
                        if (min.has(key)) min.delete(key); else min.add(key);
                        saveMin(min);
                        paintMin();
                        return;
                    }
                    var collapsed = e.target && e.target.closest ? e.target.closest('#amazonAdsBgtRulesModal .amz-bgt-col.is-min') : null;
                    if (!collapsed) return;
                    var min = minSet();
                    min.delete(collapsed.getAttribute('data-amz-bgt-panel'));
                    saveMin(min);
                    paintMin();
                });
                var rulesModal = document.getElementById('amazonAdsBgtRulesModal');
                if (rulesModal) {
                    rulesModal.addEventListener('shown.bs.modal', function () {
                        paintMin();
                        setTimeout(resizeBgtCharts, 60);
                    });
                    rulesModal.addEventListener('hidden.bs.modal', function () {
                        maxKey = null;
                        paintMin();
                    });
                }
                paintMin();
            })();

            // ---- SBID rule modal ----
            var SBID_FIELDS = [
                ['amazonAdsSbidRuleUtilVlow', 'util_vlow'],
                ['amazonAdsSbidRuleVlowMultL1', 'vlow_mult_l1'],
                ['amazonAdsSbidRuleVlowMultL2', 'vlow_mult_l2'],
                ['amazonAdsSbidRuleVlowMultL7', 'vlow_mult_l7'],
                ['amazonAdsSbidRuleVlowAvgCpcAdd', 'vlow_avg_cpc_add'],
                ['amazonAdsSbidRuleVlowFallback', 'vlow_fallback'],
                ['amazonAdsSbidRuleUtilLow', 'util_low'],
                ['amazonAdsSbidRuleUtilHigh', 'util_high'],
                ['amazonAdsSbidRuleBothLowFallback', 'both_low_fallback'],
                ['amazonAdsSbidRuleAvgCpcAdd', 'avg_cpc_add'],
                ['amazonAdsSbidRuleLowMultL1', 'both_low_mult_l1'],
                ['amazonAdsSbidRuleLowMultL2', 'both_low_mult_l2'],
                ['amazonAdsSbidRuleLowMultL7', 'both_low_mult_l7'],
                ['amazonAdsSbidRuleHighMultL1', 'both_high_mult_l1']
            ];
            function amzFillSbidForm(rule) {
                if (!rule) return;
                SBID_FIELDS.forEach(function (pair) {
                    var el = document.getElementById(pair[0]);
                    if (el && rule[pair[1]] != null) el.value = String(rule[pair[1]]);
                });
                amzSbidSyncTitles();
                amzSbidPaint();
            }
            function amzSbidNum(n) {
                return (isFinite(n) ? String(parseFloat(n.toFixed(2))) : '?');
            }
            // Box titles follow the thresholds typed in the modal: "< Utilized 30" and "30 to 66 Utilized".
            function amzSbidSyncTitles() {
                var vlow = parseFloat((document.getElementById('amazonAdsSbidRuleUtilVlow') || {}).value);
                var low = parseFloat((document.getElementById('amazonAdsSbidRuleUtilLow') || {}).value);
                var a = document.getElementById('amzSbidTitleVlow');
                var b = document.getElementById('amzSbidTitleBelow');
                if (a) a.textContent = '< Utilized ' + amzSbidNum(vlow);
                if (b) b.textContent = amzSbidNum(vlow) + ' to ' + amzSbidNum(low) + ' Utilized';
                var panels = { vlow: a, below: b };
                Object.keys(panels).forEach(function (k) {
                    var el = document.querySelector('#amazonAdsSbidRuleModal [data-amz-sbid-panel="' + k + '"] .amz-sbid-min-btn');
                    var t = panels[k];
                    if (el && t) {
                        var min = el.closest('[data-amz-sbid-panel]').classList.contains('is-min');
                        el.title = (min ? 'Maximize ' : 'Minimize ') + t.textContent;
                        el.setAttribute('aria-label', el.title);
                    }
                });
            }
            var amzSbidCharts = {};
            var amzSbidUniverse = { key: '', rows: null, promise: null, seq: 0, failed: false };
            function amzSbidPos(row, key) {
                var n = parseFloat(row && row[key]);
                return isFinite(n) && n > 0 ? n : 0;
            }
            function amzSbidUtil(row, key) {
                var n = parseFloat(row && row[key]);
                if (isFinite(n)) return n;
                var bgt = parseFloat(row && (row.bgt != null && row.bgt !== '' ? row.bgt : row.campaignBudgetAmount));
                if (isFinite(bgt) && bgt > 0) return 0;
                return NaN;
            }
            function amzSbidEnsureUniverse() {
                var key = amzBgtFilterKey();
                if (amzSbidUniverse.key === key && Array.isArray(amzSbidUniverse.rows)) {
                    return Promise.resolve(amzSbidUniverse.rows);
                }
                if (amzSbidUniverse.key === key && amzSbidUniverse.promise) return amzSbidUniverse.promise;
                var seq = ++amzSbidUniverse.seq;
                amzSbidUniverse.key = key;
                amzSbidUniverse.rows = null;
                amzSbidUniverse.failed = false;
                var source = activeRawSourceKey || 'all_reports';
                var body = new URLSearchParams();
                body.set('draw', '1');
                body.set('start', '0');
                body.set('length', '20000');
                body.set('sbid_universe', '1');
                body.set('search[value]', (function () { try { return amzSearchQueryVal(); } catch (e) { return ''; } })());
                body.set('search[regex]', 'false');
                var f = {};
                try { f = amzFilterPayload(); } catch (e2) { f = {}; }
                Object.keys(f).forEach(function (k) { body.set(k, f[k]); });
                body.set('_token', csrfToken);
                amzSbidUniverse.promise = fetch(dataUrlTemplate + encodeURIComponent(source), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                    },
                    credentials: 'same-origin',
                    body: body.toString()
                }).then(function (res) { return res.json(); }).then(function (json) {
                    if (seq !== amzSbidUniverse.seq) return [];
                    amzSbidUniverse.promise = null;
                    if (!json || json.ok !== true || !Array.isArray(json.campaigns)) {
                        amzSbidUniverse.failed = true;
                        amzSbidPaint();
                        return [];
                    }
                    amzSbidUniverse.rows = json.campaigns;
                    amzSbidUniverse.failed = false;
                    amzSbidPaint();
                    return json.campaigns;
                }).catch(function () {
                    if (seq === amzSbidUniverse.seq) {
                        amzSbidUniverse.promise = null;
                        amzSbidUniverse.failed = true;
                        amzSbidPaint();
                    }
                    return [];
                });
                return amzSbidUniverse.promise;
            }
            function amzSbidCountRows() {
                var key = amzBgtFilterKey();
                var full = (amzSbidUniverse.key === key && Array.isArray(amzSbidUniverse.rows)) ? amzSbidUniverse.rows : null;
                if (full && full.length) return full;
                var page = amzBgtGridRows();
                if (page.length) return page;
                return full;
            }
            function amzSbidGroups() {
                var vlow = parseFloat((document.getElementById('amazonAdsSbidRuleUtilVlow') || {}).value);
                var low = parseFloat((document.getElementById('amazonAdsSbidRuleUtilLow') || {}).value);
                var high = parseFloat((document.getElementById('amazonAdsSbidRuleUtilHigh') || {}).value);
                var vlowG = { l1: 0, l2: 0, l7: 0, avg: 0, fb: 0 };
                var below = { l1: 0, l2: 0, l7: 0, avg: 0, fb: 0 };
                var above = { l1: 0, none: 0 };
                var mid = 0;
                var sbidRows = amzSbidCountRows();
                if (!sbidRows) return null;
                sbidRows.forEach(function (row) {
                    var u7 = amzSbidUtil(row, 'U7%');
                    var u1 = amzSbidUtil(row, 'U1%');
                    if (!isFinite(u7) || !isFinite(u1) || !isFinite(vlow) || !isFinite(low) || !isFinite(high)) { mid++; return; }
                    var l1 = amzSbidPos(row, 'costPerClick');
                    var l2 = amzSbidPos(row, 'CPC2');
                    var l7 = amzSbidPos(row, 'CPC3');
                    var avg = amzSbidPos(row, 'CPCAvg');
                    if (u7 < low && u1 < low) {
                        // Both below the very low threshold = first box; otherwise the second box.
                        var box = (u7 < vlow && u1 < vlow) ? vlowG : below;
                        if (l1 > 0) box.l1++;
                        else if (l2 > 0) box.l2++;
                        else if (l7 > 0) box.l7++;
                        else if (avg > 0) box.avg++;
                        else box.fb++;
                    } else if (u7 > high && u1 > high) {
                        if (l1 > 0) above.l1++;
                        else above.none++;
                    } else {
                        mid++;
                    }
                });
                return { vlow: vlowG, below: below, above: above, mid: mid };
            }
            function amzSbidPaintColumn(key, rows) {
                var legend = document.getElementById('amz-sbid-leg-' + key);
                var canvas = document.getElementById('amz-sbid-chart-' + key);
                var total = rows.reduce(function (s, r) { return s + r.n; }, 0);
                if (legend) {
                    var head = '<div class="amz-sbid-leg-head"><span></span><span></span><span>Count</span><span>%</span></div>';
                    legend.innerHTML = head + rows.map(function (r) {
                        var pct = total > 0 ? Math.round((r.n / total) * 100) : 0;
                        return '<div class="amz-sbid-leg-row"><span class="amz-sbid-swatch" style="background:' + r.color + '"></span><span>' + amzEsc(r.label) + '</span><strong>' + r.n + '</strong><span class="amz-sbid-leg-pct">' + pct + '%</span>' + (r.hid ? amzHistDot('sbid:' + r.hid, r.label, r.color, 'SBID ' + (key === 'vlow' ? '< Utilized' : (key === 'below' ? 'Mid Utilized' : (key === 'above' ? '> Utilized' : 'Between'))), r.hid === 'above_none' || r.hid === 'below_fb' || r.hid === 'vlow_fb') : '') + '</div>';
                    }).join('') + '<div class="amz-sbid-leg-row amz-sbid-leg-total"><span></span><span>Sum</span><strong>' + total.toLocaleString('en-US') + '</strong><span class="amz-sbid-leg-pct">' + (total > 0 ? '100%' : '0%') + '</span></div>';
                }
                var sbidModal = document.getElementById('amazonAdsSbidRuleModal');
                if (!canvas || typeof Chart === 'undefined' || !sbidModal || !sbidModal.classList.contains('show')) return;
                if (amzSbidCharts[key]) { try { amzSbidCharts[key].destroy(); } catch (e) {} amzSbidCharts[key] = null; }
                amzSbidCharts[key] = new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: rows.map(function (r) { return r.label; }),
                        datasets: [{
                            data: rows.map(function (r) { return r.n; }),
                            backgroundColor: rows.map(function (r) { return r.color; }),
                            borderWidth: 0,
                            borderRadius: 4,
                            maxBarThickness: 36
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { display: false, grid: { display: false } },
                            y: { display: false, beginAtZero: true, grid: { display: false } }
                        }
                    }
                });
            }
            function amzSbidAvgAddLabel() {
                var el = document.getElementById('amazonAdsSbidRuleAvgCpcAdd');
                var n = parseFloat(el && el.value !== '' ? el.value : (window.amazonAdsSbidRule || {}).avg_cpc_add);
                if (!isFinite(n)) n = 0.10;
                var txt = n.toFixed(2);
                var sub = document.getElementById('amazonAdsSbidAvgAddText');
                if (sub) sub.textContent = txt;
                return txt;
            }
            function amzSbidVlowAvgAddLabel() {
                var el = document.getElementById('amazonAdsSbidRuleVlowAvgCpcAdd');
                var n = parseFloat(el && el.value !== '' ? el.value : (window.amazonAdsSbidRule || {}).vlow_avg_cpc_add);
                if (!isFinite(n)) n = 0.10;
                return n.toFixed(2);
            }
            function amzSbidPaintWaiting() {
                ['vlow', 'below', 'mid', 'above'].forEach(function (key) {
                    var legend = document.getElementById('amz-sbid-leg-' + key);
                    if (legend) {
                        legend.innerHTML = '<div class="amz-sbid-leg-row"><span class="spinner-border spinner-border-sm text-primary" role="status"></span><span>Counting campaigns…</span></div>';
                    }
                    if (amzSbidCharts[key]) { try { amzSbidCharts[key].destroy(); } catch (e) {} amzSbidCharts[key] = null; }
                });
            }
            function amzSbidPaint() {
                var g = amzSbidGroups();
                if (!g) { amzSbidPaintWaiting(); amzSetText('amazonAdsSbidSumAll', '…'); return; }
                var sumAll = g.vlow.l1 + g.vlow.l2 + g.vlow.l7 + g.vlow.avg + g.vlow.fb
                    + g.below.l1 + g.below.l2 + g.below.l7 + g.below.avg + g.below.fb + g.mid + g.above.l1 + g.above.none;
                amzSetText('amazonAdsSbidSumAll', sumAll.toLocaleString('en-US'));
                amzSbidPaintColumn('vlow', [
                    { hid: 'vlow_l1', label: '× L1', n: g.vlow.l1, color: '#7c3aed' },
                    { hid: 'vlow_l2', label: '× L2', n: g.vlow.l2, color: '#2563eb' },
                    { hid: 'vlow_l7', label: '× L7', n: g.vlow.l7, color: '#16a34a' },
                    { hid: 'vlow_avg', label: 'Avg + ' + amzSbidVlowAvgAddLabel(), n: g.vlow.avg, color: '#f59e0b' },
                    { hid: 'vlow_fb', label: 'Fallback', n: g.vlow.fb, color: '#94a3b8' }
                ]);
                amzSbidPaintColumn('below', [
                    { hid: 'below_l1', label: '× L1', n: g.below.l1, color: '#7c3aed' },
                    { hid: 'below_l2', label: '× L2', n: g.below.l2, color: '#2563eb' },
                    { hid: 'below_l7', label: '× L7', n: g.below.l7, color: '#16a34a' },
                    { hid: 'below_avg', label: 'Avg + ' + amzSbidAvgAddLabel(), n: g.below.avg, color: '#f59e0b' },
                    { hid: 'below_fb', label: 'Fallback', n: g.below.fb, color: '#94a3b8' }
                ]);
                amzSbidPaintColumn('mid', [
                    { hid: 'mid', label: 'Between', n: g.mid, color: '#16a34a' }
                ]);
                amzSbidPaintColumn('above', [
                    { hid: 'above_l1', label: '× L1', n: g.above.l1, color: '#ec4899' },
                    { hid: 'above_none', label: 'No L1', n: g.above.none, color: '#dc2626' }
                ]);
                // Record only the full set under the saved thresholds, never page-only or draft counts.
                var sbidFull = amzSbidUniverse.key === amzBgtFilterKey() && Array.isArray(amzSbidUniverse.rows) && amzSbidUniverse.rows.length > 0;
                var sbidSaved = window.amazonAdsSbidRule || {};
                var sbidLowIn = parseFloat((document.getElementById('amazonAdsSbidRuleUtilLow') || {}).value);
                var sbidHighIn = parseFloat((document.getElementById('amazonAdsSbidRuleUtilHigh') || {}).value);
                var sbidVlowIn = parseFloat((document.getElementById('amazonAdsSbidRuleUtilVlow') || {}).value);
                var sbidClean = isFinite(sbidVlowIn) && isFinite(sbidLowIn) && isFinite(sbidHighIn)
                    && Math.abs(sbidVlowIn - parseFloat(sbidSaved.util_vlow)) < 0.0001
                    && Math.abs(sbidLowIn - parseFloat(sbidSaved.util_low)) < 0.0001
                    && Math.abs(sbidHighIn - parseFloat(sbidSaved.util_high)) < 0.0001;
                if (sbidFull && sbidClean) {
                    amzHistRecord('sbid', {
                        vlow_l1: g.vlow.l1, vlow_l2: g.vlow.l2, vlow_l7: g.vlow.l7, vlow_avg: g.vlow.avg, vlow_fb: g.vlow.fb,
                        below_l1: g.below.l1, below_l2: g.below.l2, below_l7: g.below.l7, below_avg: g.below.avg, below_fb: g.below.fb,
                        mid: g.mid, above_l1: g.above.l1, above_none: g.above.none
                    });
                }
            }
            function amzRefreshSbidRuleFromServer(cb) {
                fetch(sbidRuleGetUrl, { method: 'GET', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (body) { if (body && body.rule) window.amazonAdsSbidRule = body.rule; if (cb) cb(); })
                    .catch(function () { if (cb) cb(); });
            }
            var sbidModalEl = document.getElementById('amazonAdsSbidRuleModal');
            if (sbidModalEl) {
                sbidModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsSbidRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    amzRefreshSbidRuleFromServer(function () { amzFillSbidForm(window.amazonAdsSbidRule || {}); });
                });
                sbidModalEl.addEventListener('shown.bs.modal', function () {
                    amzSbidPaint();
                    amzSbidEnsureUniverse().then(function () {
                        amzSbidPaint();
                        setTimeout(function () {
                            Object.keys(amzSbidCharts).forEach(function (k) {
                                if (amzSbidCharts[k]) { try { amzSbidCharts[k].resize(); } catch (e) {} }
                            });
                        }, 60);
                    });
                });
            }
            ['amazonAdsSbidRuleUtilVlow', 'amazonAdsSbidRuleUtilLow', 'amazonAdsSbidRuleUtilHigh', 'amazonAdsSbidRuleAvgCpcAdd', 'amazonAdsSbidRuleVlowAvgCpcAdd'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.addEventListener('input', function () { amzSbidSyncTitles(); amzSbidPaint(); });
            });
            (function () {
                var minKey = 'amzSbidPanelMin';
                function minSet() {
                    try {
                        var raw = JSON.parse(localStorage.getItem(minKey) || '[]');
                        return new Set(Array.isArray(raw) ? raw : []);
                    } catch (e) { return new Set(); }
                }
                function saveMin(set) {
                    try { localStorage.setItem(minKey, JSON.stringify(Array.from(set))); } catch (e) {}
                }
                function paintMin() {
                    var min = minSet();
                    document.querySelectorAll('#amazonAdsSbidRuleModal [data-amz-sbid-panel]').forEach(function (el) {
                        var on = min.has(el.getAttribute('data-amz-sbid-panel'));
                        el.classList.toggle('is-min', on);
                        var btn = el.querySelector('.amz-sbid-min-btn');
                        if (!btn) return;
                        var title = (el.querySelector('.amz-sbid-title') || {}).textContent || 'rule';
                        btn.textContent = on ? '+' : '−';
                        btn.title = (on ? 'Maximize ' : 'Minimize ') + title.trim();
                        btn.setAttribute('aria-label', btn.title);
                    });
                    Object.keys(amzSbidCharts).forEach(function (k) {
                        if (amzSbidCharts[k]) { try { amzSbidCharts[k].resize(); } catch (e) {} }
                    });
                }
                document.addEventListener('click', function (e) {
                    var btn = e.target && e.target.closest ? e.target.closest('#amazonAdsSbidRuleModal .amz-sbid-min-btn') : null;
                    if (btn) {
                        e.preventDefault();
                        e.stopPropagation();
                        var col = btn.closest('[data-amz-sbid-panel]');
                        if (!col) return;
                        var min = minSet();
                        var key = col.getAttribute('data-amz-sbid-panel');
                        if (min.has(key)) min.delete(key); else min.add(key);
                        saveMin(min);
                        paintMin();
                        return;
                    }
                    var collapsed = e.target && e.target.closest ? e.target.closest('#amazonAdsSbidRuleModal .amz-sbid-col.is-min') : null;
                    if (!collapsed) return;
                    var min = minSet();
                    min.delete(collapsed.getAttribute('data-amz-sbid-panel'));
                    saveMin(min);
                    paintMin();
                });
                paintMin();
            })();
            var sbidSaveBtn = document.getElementById('amazonAdsSbidRuleSaveBtn');
            if (sbidSaveBtn) {
                sbidSaveBtn.addEventListener('click', function () {
                    var err = document.getElementById('amazonAdsSbidRuleModalError');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    var payload = {};
                    var invalid = false;
                    SBID_FIELDS.forEach(function (pair) {
                        var el = document.getElementById(pair[0]);
                        var n = el ? parseFloat(String(el.value).trim()) : NaN;
                        if (!isFinite(n)) invalid = true;
                        payload[pair[1]] = n;
                    });
                    if (invalid) { if (err) { err.textContent = 'All SBID rule fields must be numeric.'; err.classList.remove('d-none'); } return; }
                    sbidSaveBtn.disabled = true;
                    fetch(sbidRuleSaveUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify(payload)
                    })
                        .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                        .then(function (out) {
                            var b = out.body || {};
                            if (!out.ok || b.status === 422 || b.status === 500) { if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); } return; }
                            window.amazonAdsSbidRule = b.rule || window.amazonAdsSbidRule;
                            if (typeof bootstrap !== 'undefined') { var inst = bootstrap.Modal.getInstance(sbidModalEl); if (inst) inst.hide(); }
                            return Promise.resolve(amzSetDataFresh());
                        })
                        .then(function () { amzRefreshUiSoon(); })
                        .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                        .finally(function () { sbidSaveBtn.disabled = false; });
                });
            }

            // ---- BGT CAP rules modal ----
            var AMZ_CAP_KEYS = ['kw', 'pt', 'hl'];
            var AMZ_CAP_COLOURS = ['yellow', 'red'];
            function amzCapEl(id) { return document.getElementById(id); }
            function amzCapSyncLabel() {
                var en = amzCapEl('amazonAdsBgtCapEnabled'), lbl = amzCapEl('amazonAdsBgtCapEnabledLbl');
                if (en && lbl) lbl.textContent = en.checked ? 'ON' : 'OFF';
                var note = amzCapEl('amazonAdsBgtCapNote');
                if (note) note.textContent = (en && en.checked) ? '' : '(rule is OFF — nothing is capped yet)';
            }
            function amzCapFill(rule, counts) {
                rule = rule || {};
                var caps = rule.caps || {};
                var en = amzCapEl('amazonAdsBgtCapEnabled');
                if (en) en.checked = !!rule.enabled;
                AMZ_CAP_KEYS.forEach(function (k) {
                    AMZ_CAP_COLOURS.forEach(function (c) {
                        var inp = amzCapEl('amazonAdsBgtCap_' + k + '_' + c);
                        var v = caps[k] && caps[k][c];
                        if (inp) inp.value = String(v != null ? v : 1);
                        var cnt = amzCapEl('amazonAdsBgtCapCount_' + k + '_' + c);
                        var n = counts && counts.counts && counts.counts[k] ? counts.counts[k][c] : 0;
                        var matched = counts && counts.matched && counts.matched[k] ? counts.matched[k][c] : 0;
                        if (cnt) cnt.textContent = (Number(n) || 0) + ' of ' + (Number(matched) || 0);
                    });
                });
                var dil = rule.dil || {};
                var dilAbove = amzCapEl('amazonAdsBgtCapDilAbove'), dilCap = amzCapEl('amazonAdsBgtCapDilCap');
                if (dilAbove) dilAbove.value = String(dil.above != null ? dil.above : 50);
                if (dilCap) dilCap.value = String(dil.cap != null ? dil.cap : 1);
                var dilCnt = amzCapEl('amazonAdsBgtCapDilCount');
                if (dilCnt) {
                    var dc = counts && counts.dil ? counts.dil : {};
                    dilCnt.textContent = (Number(dc.capped) || 0) + ' of ' + (Number(dc.matched) || 0);
                }
                var rl = rule.rev_low || {}, rm = rule.rev_mid || {};
                var setVal = function (id, v, d) { var el = amzCapEl(id); if (el) el.value = String(v != null ? v : d); };
                setVal('amazonAdsBgtCapRevLowBelow', rl.below, 3);
                setVal('amazonAdsBgtCapRevLowCap', rl.cap, 0);
                setVal('amazonAdsBgtCapRevMidFrom', rm.from, 3);
                setVal('amazonAdsBgtCapRevMidTo', rm.to, 4);
                setVal('amazonAdsBgtCapRevMidCap', rm.cap, 1);
                [['amazonAdsBgtCapRevLowCount', 'rev_low'], ['amazonAdsBgtCapRevMidCount', 'rev_mid']].forEach(function (pair) {
                    var el = amzCapEl(pair[0]);
                    var rc = counts && counts[pair[1]] ? counts[pair[1]] : {};
                    if (el) el.textContent = (Number(rc.capped) || 0) + ' of ' + (Number(rc.matched) || 0);
                });
                var pr = rule.price || {};
                setVal('amazonAdsBgtCapPriceLowUpto', pr.low_upto, 20);
                setVal('amazonAdsBgtCapPriceLowCap', pr.low_cap, 1);
                setVal('amazonAdsBgtCapPriceMidUpto', pr.mid_upto, 50);
                setVal('amazonAdsBgtCapPriceMidCap', pr.mid_cap, 2);
                setVal('amazonAdsBgtCapPriceHighCap', pr.high_cap, 3);
                [['amazonAdsBgtCapPriceLowCount', 'price_low'], ['amazonAdsBgtCapPriceMidCount', 'price_mid'], ['amazonAdsBgtCapPriceHighCount', 'price_high']].forEach(function (pair) {
                    var el = amzCapEl(pair[0]);
                    var pc = counts && counts[pair[1]] ? counts[pair[1]] : {};
                    if (el) el.textContent = (Number(pc.capped) || 0) + ' of ' + (Number(pc.matched) || 0);
                });
                var tot = amzCapEl('amazonAdsBgtCapTotal');
                if (tot) tot.textContent = String(counts && counts.total ? counts.total : 0);
                amzCapSyncLabel();
            }
            function amzCapLoad(fresh) {
                var tot = amzCapEl('amazonAdsBgtCapTotal');
                if (tot) tot.textContent = '…';
                return fetch(bgtCapRuleUrl + (fresh ? '?fresh=1' : ''), { method: 'GET', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (b) { amzCapFill(b.rule, b.counts); })
                    .catch(function () { if (tot) tot.textContent = '0'; });
            }
            function amzCapSave() {
                var err = amzCapEl('amazonAdsBgtCapError'), ok = amzCapEl('amazonAdsBgtCapOk');
                if (err) { err.classList.add('d-none'); err.textContent = ''; }
                if (ok) { ok.classList.add('d-none'); ok.textContent = ''; }
                var caps = {};
                for (var i = 0; i < AMZ_CAP_KEYS.length; i++) {
                    var k = AMZ_CAP_KEYS[i];
                    caps[k] = {};
                    for (var j = 0; j < AMZ_CAP_COLOURS.length; j++) {
                        var c = AMZ_CAP_COLOURS[j];
                        var inp = amzCapEl('amazonAdsBgtCap_' + k + '_' + c);
                        var n = inp ? parseFloat(String(inp.value).trim()) : NaN;
                        if (!isFinite(n) || n < 0) {
                            if (err) { err.textContent = k.toUpperCase() + ' ' + c + ' cap must be $0 or more.'; err.classList.remove('d-none'); }
                            return;
                        }
                        caps[k][c] = n;
                    }
                }
                var dilAboveEl = amzCapEl('amazonAdsBgtCapDilAbove'), dilCapEl = amzCapEl('amazonAdsBgtCapDilCap');
                var dilAbove = dilAboveEl ? parseFloat(String(dilAboveEl.value).trim()) : NaN;
                var dilCap = dilCapEl ? parseFloat(String(dilCapEl.value).trim()) : NaN;
                if (!isFinite(dilAbove) || dilAbove < 0) {
                    if (err) { err.textContent = 'Inv Dil% must be 0 or more.'; err.classList.remove('d-none'); }
                    return;
                }
                if (!isFinite(dilCap) || dilCap < 0) {
                    if (err) { err.textContent = 'Inv Dil% cap must be $0 or more.'; err.classList.remove('d-none'); }
                    return;
                }
                var numOf = function (id) { var el = amzCapEl(id); return el ? parseFloat(String(el.value).trim()) : NaN; };
                var revLowBelow = numOf('amazonAdsBgtCapRevLowBelow'), revLowCap = numOf('amazonAdsBgtCapRevLowCap');
                var revMidFrom = numOf('amazonAdsBgtCapRevMidFrom'), revMidTo = numOf('amazonAdsBgtCapRevMidTo'), revMidCap = numOf('amazonAdsBgtCapRevMidCap');
                var revMsg = '';
                if (!isFinite(revLowBelow) || revLowBelow < 0 || revLowBelow > 5) revMsg = 'Reviews threshold must be between 0 and 5.';
                else if (!isFinite(revLowCap) || revLowCap < 0) revMsg = 'Reviews cap must be $0 or more.';
                else if (!isFinite(revMidFrom) || !isFinite(revMidTo) || revMidFrom < 0 || revMidTo > 5) revMsg = 'Reviews range must be between 0 and 5.';
                else if (revMidFrom >= revMidTo) revMsg = 'Reviews range: the first value must be lower than the second.';
                else if (!isFinite(revMidCap) || revMidCap < 0) revMsg = 'Reviews range cap must be $0 or more.';
                var priceLowUpto = numOf('amazonAdsBgtCapPriceLowUpto'), priceLowCap = numOf('amazonAdsBgtCapPriceLowCap');
                var priceMidUpto = numOf('amazonAdsBgtCapPriceMidUpto'), priceMidCap = numOf('amazonAdsBgtCapPriceMidCap');
                var priceHighCap = numOf('amazonAdsBgtCapPriceHighCap');
                if (!revMsg) {
                    if (!isFinite(priceLowUpto) || !isFinite(priceMidUpto) || priceLowUpto < 0 || priceMidUpto < 0) revMsg = 'Price limits must be $0 or more.';
                    else if (priceLowUpto >= priceMidUpto) revMsg = 'Price: the first limit must be lower than the second.';
                    else if (!isFinite(priceLowCap) || !isFinite(priceMidCap) || !isFinite(priceHighCap) || priceLowCap < 0 || priceMidCap < 0 || priceHighCap < 0) revMsg = 'Price caps must be $0 or more.';
                }
                if (revMsg) {
                    if (err) { err.textContent = revMsg; err.classList.remove('d-none'); }
                    return;
                }
                var en = amzCapEl('amazonAdsBgtCapEnabled');
                var btn = amzCapEl('amazonAdsBgtCapSaveBtn');
                if (btn) btn.disabled = true;
                fetch(bgtCapRuleSaveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ enabled: !!(en && en.checked), caps: caps, dil: { above: dilAbove, cap: dilCap }, rev_low: { below: revLowBelow, cap: revLowCap }, rev_mid: { from: revMidFrom, to: revMidTo, cap: revMidCap }, price: { low_upto: priceLowUpto, low_cap: priceLowCap, mid_upto: priceMidUpto, mid_cap: priceMidCap, high_cap: priceHighCap } })
                })
                    .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                    .then(function (out) {
                        var b = out.body || {};
                        if (!out.ok || b.status === 422 || b.status === 500) {
                            if (err) { err.textContent = b.message || 'Save failed.'; err.classList.remove('d-none'); }
                            return null;
                        }
                        amzCapFill(b.rule, b.counts);
                        if (ok) { ok.textContent = (b.message || 'Saved.') + ' ' + (b.counts && b.counts.total ? b.counts.total : 0) + ' budget(s) capped.'; ok.classList.remove('d-none'); }
                        return table ? Promise.resolve(amzSetDataFresh()) : null;
                    })
                    .then(function () { amzRefreshUiSoon(); })
                    .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                    .finally(function () { if (btn) btn.disabled = false; });
            }
            var capModalEl = amzCapEl('amazonAdsBgtCapModal');
            if (capModalEl) {
                capModalEl.addEventListener('show.bs.modal', function () {
                    var err = amzCapEl('amazonAdsBgtCapError'), ok = amzCapEl('amazonAdsBgtCapOk');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    if (ok) { ok.classList.add('d-none'); ok.textContent = ''; }
                    amzCapLoad(false);
                });
            }
            var capSaveBtn = amzCapEl('amazonAdsBgtCapSaveBtn');
            if (capSaveBtn) capSaveBtn.addEventListener('click', amzCapSave);
            var capEnabledEl = amzCapEl('amazonAdsBgtCapEnabled');
            if (capEnabledEl) capEnabledEl.addEventListener('change', amzCapSyncLabel);

            function amzPrFromRule(rule) {
                var pr = (rule && rule.pr) ? rule.pr : {};
                var dil = Number(pr.dil_above);
                return {
                    enabled: !!pr.enabled,
                    dil_above: isFinite(dil) ? dil : 100,
                    dil_enabled: pr.dil_enabled !== false
                };
            }
            var AMZ_ACOS_RULE_KEYS = ['kw', 'pt', 'hl'];
            function amzAcosRulesFromRule(rule) {
                var src = (rule && rule.acos_rules) ? rule.acos_rules : {};
                var out = {};
                // Missing flag (never saved) = ON by default; an explicit false stays OFF.
                AMZ_ACOS_RULE_KEYS.forEach(function (k) { out[k] = (src[k] === undefined || src[k] === null) ? true : !!src[k]; });
                return out;
            }
            function amzAcosRulesFromModal() {
                var out = {};
                AMZ_ACOS_RULE_KEYS.forEach(function (k) {
                    var el = document.getElementById('amazonAdsAcosRule_' + k);
                    out[k] = !!(el && el.checked);
                });
                return out;
            }
            function amzSyncPrSwitchLabels() {
                var en = document.getElementById('amazonAdsPrEnabled');
                var lbl = document.getElementById('amazonAdsPrEnabledLbl');
                if (lbl && en) lbl.textContent = en.checked ? 'ON' : 'OFF';
                AMZ_ACOS_RULE_KEYS.forEach(function (k) {
                    var el = document.getElementById('amazonAdsAcosRule_' + k);
                    var l = document.getElementById('amazonAdsAcosRuleLbl_' + k);
                    if (l && el) l.textContent = el.checked ? 'ON' : 'OFF';
                });
            }
            function amzSetPauseCounts(counts) {
                if (!counts) return;
                ['dil', 'kw', 'pt', 'hl'].forEach(function (k) {
                    var el = document.getElementById('amazonAdsPauseCount_' + k);
                    if (el) el.textContent = String(Number(counts[k]) || 0);
                });
            }
            function amzSetRedMatching(matching) {
                AMZ_ACOS_RULE_KEYS.forEach(function (k) {
                    var m = matching && matching[k];
                    var a = document.getElementById('amazonAdsRedNow_' + k);
                    var b = document.getElementById('amazonAdsRedActive_' + k);
                    if (a) a.textContent = m ? String(Number(m.red) || 0) : '–';
                    if (b) b.textContent = m ? String(Number(m.active) || 0) : '–';
                });
            }
            function amzRefreshPrBtn() {
                var btn = document.getElementById('amazonAdsPrRuleBtn');
                if (!btn) return;
                var pr = amzPrFromRule(window.amazonAdsPauseRule);
                var acosOn = amzAcosRulesFromRule(window.amazonAdsPauseRule);
                btn.textContent = 'Pause Rule';
                var on = (pr.enabled && pr.dil_enabled) || AMZ_ACOS_RULE_KEYS.some(function (k) { return acosOn[k]; });
                btn.classList.toggle('btn-danger', on);
                btn.classList.toggle('text-white', on);
                btn.classList.toggle('btn-outline-danger', !on);
                btn.title = on
                    ? 'Pause Rules ON — click to review (Dil% + red KW / PT / HL ACOS%).'
                    : 'Pause Rules — click to turn rules ON';
            }
            function amzFillPrModal() {
                var pr = amzPrFromRule(window.amazonAdsPauseRule);
                var acosOn = amzAcosRulesFromRule(window.amazonAdsPauseRule);
                var dilInput = document.getElementById('amazonAdsPrDilAbove');
                var en = document.getElementById('amazonAdsPrEnabled');
                if (dilInput) dilInput.value = String(pr.dil_above);
                if (en) en.checked = pr.enabled;
                AMZ_ACOS_RULE_KEYS.forEach(function (k) {
                    var el = document.getElementById('amazonAdsAcosRule_' + k);
                    if (el) el.checked = acosOn[k];
                });
                amzSyncPrSwitchLabels();
            }
            function amzSavePrRule(apply) {
                var err = document.getElementById('amazonAdsPrRuleModalError');
                var ok = document.getElementById('amazonAdsPrRuleModalOk');
                if (err) { err.classList.add('d-none'); err.textContent = ''; }
                if (ok) { ok.classList.add('d-none'); ok.textContent = ''; }
                var dilInput = document.getElementById('amazonAdsPrDilAbove');
                var en = document.getElementById('amazonAdsPrEnabled');
                var acosRules = amzAcosRulesFromModal();
                var anyOn = !!(en && en.checked) || AMZ_ACOS_RULE_KEYS.some(function (k) { return acosRules[k]; });
                var dil = dilInput ? parseFloat(String(dilInput.value).trim()) : NaN;
                if (!isFinite(dil) || dil < 0) {
                    if (err) { err.textContent = 'Enter a Dil% threshold (0 or higher).'; err.classList.remove('d-none'); }
                    return;
                }
                var saveBtn = document.getElementById('amazonAdsPrRuleSaveBtn');
                var applyBtn = document.getElementById('amazonAdsPrRuleApplyBtn');
                if (saveBtn) saveBtn.disabled = true;
                if (applyBtn) applyBtn.disabled = true;
                fetch(prRuleSaveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        enabled: !!(en && en.checked),
                        dil_above: dil,
                        dil_enabled: true,
                        acos_rules: acosRules,
                        price_enabled: false,
                        reviews_enabled: false,
                        apply: !!apply
                    })
                })
                    .then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                    .then(function (out) {
                        var b = out.body || {};
                        if (!out.ok || b.status === 422 || b.status === 500) {
                            if (err) { err.textContent = b.message || b.error || 'Save failed.'; err.classList.remove('d-none'); }
                            return;
                        }
                        window.amazonAdsPauseRule = b.rule || window.amazonAdsPauseRule;
                        amzRefreshPrBtn();
                        amzSetPauseCounts(b.counts);
                        if (b.matching) amzSetRedMatching(b.matching);
                        var msg = b.message || 'Saved.';
                        if (b.apply) {
                            msg += ' Paused ' + (b.apply.paused || 0) + ', enabled ' + (b.apply.enabled || 0)
                                + ', unchanged ' + (b.apply.unchanged || 0) + ', failed ' + (b.apply.failed || 0) + '.';
                            var pausedNames = Array.isArray(b.apply.paused_names) ? b.apply.paused_names.filter(Boolean) : [];
                            if (pausedNames.length) {
                                msg += ' Stat will show P (Paused): ' + pausedNames.slice(0, 12).join(', ')
                                    + (pausedNames.length > 12 ? ' …' : '') + '.';
                            }
                            var prErrs = Array.isArray(b.apply.errors) ? b.apply.errors.filter(Boolean) : [];
                            if (prErrs.length && err) {
                                err.textContent = prErrs.slice(0, 8).join(' | ');
                                err.classList.remove('d-none');
                            }
                            if ((b.apply.paused || 0) > 0) amzEnsureStatIncludesPaused();
                        }
                        if (ok) { ok.textContent = msg; ok.classList.remove('d-none'); }
                        if (!apply && !anyOn && typeof bootstrap !== 'undefined') {
                            var inst = bootstrap.Modal.getInstance(document.getElementById('amazonAdsPrRuleModal'));
                            if (inst) inst.hide();
                        }
                        return table ? Promise.resolve(amzSetDataFresh()) : null;
                    })
                    .then(function () { amzRefreshUiSoon(); })
                    .catch(function () { if (err) { err.textContent = 'Network or server error.'; err.classList.remove('d-none'); } })
                    .finally(function () {
                        if (saveBtn) saveBtn.disabled = false;
                        if (applyBtn) applyBtn.disabled = false;
                    });
            }
            var prModalEl = document.getElementById('amazonAdsPrRuleModal');
            if (prModalEl) {
                prModalEl.addEventListener('show.bs.modal', function () {
                    var err = document.getElementById('amazonAdsPrRuleModalError');
                    var ok = document.getElementById('amazonAdsPrRuleModalOk');
                    if (err) { err.classList.add('d-none'); err.textContent = ''; }
                    if (ok) { ok.classList.add('d-none'); ok.textContent = ''; }
                    fetch(pauseRuleGetUrl, { method: 'GET', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (body) {
                            if (body && body.rule) window.amazonAdsPauseRule = body.rule;
                            amzFillPrModal();
                            amzSetPauseCounts(body && body.counts);
                            amzSetRedMatching(body && body.matching);
                            amzRefreshPrBtn();
                        })
                        .catch(function () { amzFillPrModal(); });
                });
            }
            var prSaveBtn = document.getElementById('amazonAdsPrRuleSaveBtn');
            if (prSaveBtn) prSaveBtn.addEventListener('click', function () { amzSavePrRule(false); });
            var prApplyBtn = document.getElementById('amazonAdsPrRuleApplyBtn');
            if (prApplyBtn) prApplyBtn.addEventListener('click', function () {
                var dilInput = document.getElementById('amazonAdsPrDilAbove');
                var en = document.getElementById('amazonAdsPrEnabled');
                var acosRules = amzAcosRulesFromModal();
                var on = [];
                if (en && en.checked) on.push('1 (Dil% ≥ ' + (dilInput ? dilInput.value : '100') + '%)');
                var labels = { kw: '2 (KW ACOS% red)', pt: '3 (PT ACOS% red)', hl: '4 (HL ACOS% red)' };
                AMZ_ACOS_RULE_KEYS.forEach(function (k) { if (acosRules[k]) on.push(labels[k]); });
                var msg = on.length
                    ? ('Save and pause matching campaigns on Amazon now for rule ' + on.join(', ') + '?')
                    : 'All rules are OFF. Save with nothing to pause?';
                if (!window.confirm(msg)) return;
                amzSavePrRule(true);
            });
            ['amazonAdsPrEnabled'].concat(AMZ_ACOS_RULE_KEYS.map(function (k) { return 'amazonAdsAcosRule_' + k; })).forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.addEventListener('change', amzSyncPrSwitchLabels);
            });
            amzRefreshPrBtn();

            const amzTaskStoreUrl = "{{ route('tasks.store') }}";
            const amzAssignorId = {{ (int) (Auth::id() ?? 0) }};
            let amzTaskUsers = [];

            function amzTaskGroupLabel() {
                if (activeRawSourceKey === 'sb_reports') return 'Amazon · HL';
                var search = amzSearchQueryVal().toUpperCase();
                if (search === 'KW') return 'Amazon · KW';
                if (search === 'PT') return 'Amazon · PT';
                return 'Amazon';
            }

            function amzTaskPageLink() {
                return window.location.origin + window.location.pathname + (window.location.search || '');
            }

            function amzShowTaskModal() {
                const modalEl = document.getElementById('amzTaskModal');
                if (!modalEl) return;
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    return;
                }
                modalEl.classList.add('show');
                modalEl.style.display = 'block';
                modalEl.removeAttribute('aria-hidden');
                modalEl.setAttribute('aria-modal', 'true');
                document.body.classList.add('modal-open');
            }

            function amzHideTaskModal() {
                const modalEl = document.getElementById('amzTaskModal');
                if (!modalEl) return;
                if (window.bootstrap && bootstrap.Modal) {
                    const inst = bootstrap.Modal.getInstance(modalEl);
                    if (inst) { inst.hide(); return; }
                }
                modalEl.classList.remove('show');
                modalEl.style.display = 'none';
                modalEl.setAttribute('aria-hidden', 'true');
                modalEl.removeAttribute('aria-modal');
                document.body.classList.remove('modal-open');
            }

            function amzFillTaskAssignees(users) {
                amzTaskUsers = Array.isArray(users) ? users : [];
                const list = document.getElementById('amz-task-assignee-list');
                if (!list) return;
                list.innerHTML = amzTaskUsers.map(function (u) {
                    const name = String(u.name || '').trim();
                    return name ? '<option value="' + amzEsc(name) + '"></option>' : '';
                }).join('');
            }

            function amzLoadTaskUsers(cb) {
                if (amzTaskUsers.length) {
                    cb(amzTaskUsers);
                    return;
                }
                const dataEl = document.getElementById('quick-assignee-users-data');
                if (dataEl) {
                    try {
                        const parsed = JSON.parse(dataEl.textContent || '[]');
                        if (Array.isArray(parsed) && parsed.length) {
                            amzFillTaskAssignees(parsed);
                            cb(amzTaskUsers);
                            return;
                        }
                    } catch (e) { /* fall through */ }
                }
                fetch("{{ route('tasks.usersList') }}", {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(function (r) { return r.json(); })
                    .then(function (users) {
                        amzFillTaskAssignees(users);
                        cb(amzTaskUsers);
                    })
                    .catch(function () {
                        amzFillTaskAssignees([]);
                        cb([]);
                    });
            }

            function amzResolveAssigneeId(label) {
                const q = String(label || '').trim().toLowerCase();
                if (!q) return 0;
                const exact = amzTaskUsers.find(function (u) {
                    return String(u.name || '').trim().toLowerCase() === q;
                });
                if (exact) return parseInt(exact.id, 10) || 0;
                const partial = amzTaskUsers.filter(function (u) {
                    return String(u.name || '').toLowerCase().indexOf(q) !== -1;
                });
                return partial.length === 1 ? (parseInt(partial[0].id, 10) || 0) : 0;
            }

            function openAmzTaskModal(data) {
                const groupEl = document.getElementById('amz-task-group');
                const titleEl = document.getElementById('amz-task-title');
                const linkEl = document.getElementById('amz-task-page-link');
                const searchEl = document.getElementById('amz-task-assignee-search');
                const idEl = document.getElementById('amz-task-assignee-id');
                const err = document.getElementById('amz-task-error');
                const ok = document.getElementById('amz-task-success');
                if (groupEl) groupEl.value = amzTaskGroupLabel(data);
                if (titleEl) titleEl.value = '';
                if (linkEl) linkEl.value = '';
                if (searchEl) searchEl.value = '';
                if (idEl) idEl.value = '';
                if (err) { err.textContent = ''; err.classList.add('d-none'); }
                if (ok) { ok.textContent = ''; ok.classList.add('d-none'); }
                amzLoadTaskUsers(function () {
                    amzShowTaskModal();
                    setTimeout(function () {
                        if (titleEl) titleEl.focus();
                    }, 150);
                });
            }

            function openAmzTaskFromCell(e, cell) {
                if (e && e.stopPropagation) e.stopPropagation();
                openAmzTaskModal((cell && cell.getRow) ? (cell.getRow().getData() || {}) : {});
            }

            const amzTaskAssigneeSearch = document.getElementById('amz-task-assignee-search');
            if (amzTaskAssigneeSearch) {
                amzTaskAssigneeSearch.addEventListener('input', function () {
                    const idEl = document.getElementById('amz-task-assignee-id');
                    if (idEl) idEl.value = String(amzResolveAssigneeId(this.value) || '');
                });
                amzTaskAssigneeSearch.addEventListener('change', function () {
                    const idEl = document.getElementById('amz-task-assignee-id');
                    if (idEl) idEl.value = String(amzResolveAssigneeId(this.value) || '');
                });
            }

            const amzTaskForm = document.getElementById('amz-task-form');
            if (amzTaskForm) {
                amzTaskForm.addEventListener('submit', function (e) {
                    e.preventDefault();
                    const err = document.getElementById('amz-task-error');
                    const ok = document.getElementById('amz-task-success');
                    const saveBtn = document.getElementById('amz-task-assign');
                    const group = String((document.getElementById('amz-task-group') || {}).value || '').trim();
                    const title = String((document.getElementById('amz-task-title') || {}).value || '').trim();
                    const pageLink = String((document.getElementById('amz-task-page-link') || {}).value || '').trim() || amzTaskPageLink();
                    const assigneeLabel = String((document.getElementById('amz-task-assignee-search') || {}).value || '').trim();
                    const assigneeId = amzResolveAssigneeId(assigneeLabel)
                        || parseInt((document.getElementById('amz-task-assignee-id') || {}).value || '0', 10);

                    if (ok) { ok.textContent = ''; ok.classList.add('d-none'); }
                    if (!group) {
                        if (err) { err.textContent = 'Group is required.'; err.classList.remove('d-none'); }
                        return;
                    }
                    if (!title) {
                        if (err) { err.textContent = 'Task is required.'; err.classList.remove('d-none'); }
                        return;
                    }
                    if (!assigneeId) {
                        if (err) { err.textContent = 'Select a user to assign.'; err.classList.remove('d-none'); }
                        return;
                    }
                    if (!amzAssignorId) {
                        if (err) { err.textContent = 'You must be signed in to assign a task.'; err.classList.remove('d-none'); }
                        return;
                    }
                    if (err) { err.textContent = ''; err.classList.add('d-none'); }

                    const body = new FormData();
                    body.append('title', title);
                    body.append('group', group);
                    body.append('priority', 'normal');
                    body.append('assignor_id', String(amzAssignorId));
                    body.append('assignee_id', String(assigneeId));
                    body.append('etc_minutes', '10');
                    body.append('tid', new Date().toISOString().slice(0, 16));
                    body.append('l1', pageLink);
                    body.append('quick_create_more', '1');

                    if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Assigning…'; }
                    fetch(amzTaskStoreUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: body,
                    })
                        .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                        .then(function (res) {
                            if (!res.ok || (res.data && res.data.success === false)) {
                                throw new Error((res.data && (res.data.message || res.data.error)) || 'Could not assign task.');
                            }
                            if (ok) {
                                ok.textContent = (res.data && res.data.message) || 'Task assigned.';
                                ok.classList.remove('d-none');
                            }
                            setTimeout(amzHideTaskModal, 700);
                        })
                        .catch(function (ex) {
                            if (err) { err.textContent = ex.message || 'Could not assign task.'; err.classList.remove('d-none'); }
                        })
                        .finally(function () {
                            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Assign'; }
                        });
                });
            }

            // ---- initial state ----
            (function () {
                var params = new URLSearchParams(window.location.search);
                var deepSearch = params.get('search');
                if (deepSearch) {
                    var s = document.getElementById('amz-filter-search');
                    if (s) s.value = deepSearch;
                }
                var deepSource = params.get('source');
                if (deepSource && rawSources[deepSource]) {
                    var rt = document.getElementById('amazonAdsFilterReportType');
                    if (rt) rt.value = deepSource;
                    amzSwitchSource(deepSource);
                } else {
                    amzSetDatesToLatestForSource('all_reports');
                }
                amzFillAcosFilterOptions();
                amzFillAdsCvrFilterOptions();
                amzUpdatePushButtons();
                amzUpdatePieButton();
                amzUpdateSourceLabel();
            })();
        });
    </script>
@endsection
