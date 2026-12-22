@php
    $pageTitle = 'Dashboard advertisement';
    $pageSubtitle = '';
@endphp

@extends('layouts.vertical', ['title' => $pageTitle, 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link href="{{ asset('css/select-searchable.css') }}" rel="stylesheet">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .adm-stat-badge {
            display: inline-block;
            flex-shrink: 0;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: 6px 12px;
            border-radius: 6px;
            white-space: nowrap;
            line-height: 1.2;
        }
        .adm-stat-badge--spend  { background: #ef4444; }
        .adm-stat-badge--clicks { background: #4c7ed8; }
        .adm-stat-badge--sold   { background: #f59e0b; }
        .adm-stat-badge--sales  { background: #16a34a; }
        .adm-stat-badge--cvr    { background: #db2777; }
        .adm-stat-badge--acos   { background: #ea580c; }
        .adm-stat-badge--tcos   { background: #7c3aed; }
        .adm-stat-badge--ssales { background: #0d9488; }
        .adm-stat-badge--active { background: #059669; }
        .adm-stat-badge--missing { background: #dc2626; }
        .adm-missing-cell {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }
        .adm-missing-count { font-weight: 700; color: #0f172a; }
        .adm-missing-count.is-alert { color: #dc2626; }
        .adm-missing-ads-link {
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            line-height: 1;
            text-decoration: none;
        }
        .adm-missing-ads-link svg { display: block; }
        .adm-alert-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: transparent;
            padding: 2px;
            cursor: pointer;
            line-height: 1;
        }
        .adm-alert-btn svg { display: block; filter: drop-shadow(0 1px 1px rgba(220, 38, 38, .35)); }
        .adm-alert-btn:hover svg { transform: scale(1.15); }
        #admAlertModal .adm-alert-table th { font-size: 12px; white-space: nowrap; }
        #admAlertModal .adm-alert-table td { font-size: 12.5px; vertical-align: middle; }
        #admAlertModal .adm-alert-row.is-ignored td { opacity: .5; }
        #admAlertModal .adm-alert-row.is-ignored .adm-alert-error { text-decoration: line-through; }
        .adm-missing-ads-link:hover { color: #1d4ed8; }
        .adm-missing-header {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        /* Grouped yellow badge panels (same look as /all-marketplace-master). */
        /* All five panels share ONE row (compact), so the grid stays in the first screen.
           They only wrap on narrow windows. */
        .adm-panels {
            display: flex;
            flex-wrap: nowrap;
            gap: 6px;
            align-items: stretch;
            margin-bottom: 8px;
        }
        .adm-panel {
            background: #fef9c3;
            border: 1px solid #fde68a;
            border-radius: 6px;
            padding: 4px 6px 6px;
            min-width: min-content;
            flex: 0 1 auto;
        }
        .adm-panel-title {
            font-size: 10px;
            font-weight: 800;
            color: #854d0e;
            text-transform: uppercase;
            letter-spacing: .3px;
            margin-bottom: 3px;
            line-height: 1.1;
        }
        .adm-panel-grid { display: grid; gap: 3px; }
        .adm-panel-grid.cols-1 { grid-template-columns: minmax(max-content, 1fr); }
        .adm-panel-grid.cols-2 { grid-template-columns: repeat(2, minmax(max-content, 1fr)); }
        .adm-panel-grid.cols-3 { grid-template-columns: repeat(3, minmax(max-content, 1fr)); }
        .adm-panel-grid.cols-4 { grid-template-columns: repeat(4, minmax(max-content, 1fr)); }
        .adm-panel--l30 { flex: 1 1 auto; }
        .adm-panel--projected, .adm-panel--view { flex: 0 1 auto; }
        .adm-panel--yesterday, .adm-panel--l7 { flex: 0 1 auto; }
        @media (max-width: 1280px) {
            .adm-panels { flex-wrap: wrap; }
        }
        .adm-panel .adm-stat-badge {
            display: flex;
            align-items: center;
            background: #d1d5db;
            color: #1f2937;
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 6px;
            line-height: 1.25;
            border-radius: 4px;
            white-space: nowrap;
        }
        .adm-panel .adm-stat-badge.adm-good { background: #22c55e; color: #fff; }
        .adm-panel .adm-stat-badge.adm-bad  { background: #ef4444; color: #fff; }
        .adm-panel .adm-trend-dot,
        .adm-panel .adm-trend-dot.is-up,
        .adm-panel .adm-trend-dot.is-down,
        .adm-panel .adm-trend-dot.is-same,
        .adm-panel .adm-trend-dot.is-flat {
            width: 6px;
            height: 6px;
            margin-right: 4px;
            background: transparent;
            border: 1.5px solid currentColor;
        }
        .adm-badge-link { cursor: pointer; transition: transform .1s ease, filter .1s ease; }
        .adm-badge-link:hover { transform: translateY(-1px); filter: brightness(1.1); }

        #advertisement-master-wrap {
            overflow: visible;
        }

        #advertisement-master-wrap .tabulator {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            font-size: 11px;
        }

        #advertisement-master-wrap .tabulator .tabulator-header {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-content-holder,
        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: normal !important;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 3px;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: normal !important;
            height: auto !important;
            min-height: 0 !important;
            display: block;
            align-items: unset;
            justify-content: unset;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.25;
            padding: 5px 3px;
            text-align: center;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            height: auto !important;
            min-height: 34px;
            padding: 0;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col {
            height: auto !important;
            min-height: 34px;
            vertical-align: middle;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col.tabulator-sortable {
            cursor: pointer;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter {
            display: inline-flex !important;
            align-items: center;
            position: static !important;
            pointer-events: none;
            color: #94a3b8;
            font-size: 10px;
            line-height: 1;
            margin: 0 !important;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="ascending"] .tabulator-col-sorter,
        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col[aria-sort="descending"] .tabulator-col-sorter {
            color: #1e3a8a;
        }

        #advertisement-master-wrap .tabulator .tabulator-row {
            min-height: 32px;
        }

        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell {
            padding: 3px 4px !important;
            text-align: center;
        }

        #advertisement-master-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content-holder {
            padding-left: 2px !important;
            padding-right: 2px !important;
        }

        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell:first-child,
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell:nth-child(2) {
            text-align: left;
        }

        #advertisement-master-wrap .tabulator-row.adm-sum-row,
        #advertisement-master-wrap .tabulator-row.tabulator-row-even.adm-sum-row,
        #advertisement-master-wrap .tabulator-row.tabulator-row-odd.adm-sum-row {
            background: #fff3cd;
        }

        #advertisement-master-wrap .tabulator-row.adm-sum-row .tabulator-cell {
            background: #fff3cd;
        }

        #advertisement-master-wrap .tabulator-row.adm-sum-row:hover .tabulator-cell {
            background: #ffe69c;
        }

        #advertisement-master-wrap .tabulator-row.adm-sum-row .tabulator-cell.adm-metric-cell:hover {
            background: #ffd966;
        }

        #advertisement-master-wrap .tabulator-row.adm-child-row .tabulator-cell {
            background: #f8fafc;
        }

        #advertisement-master-wrap .tabulator-row.adm-child-row:hover .tabulator-cell {
            background: #f1f5f9;
        }

        /* Metric cells open the trend chart on click. */
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-metric-cell {
            cursor: pointer;
        }
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-metric-cell:hover {
            background: #e0f7fa;
        }
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-period-cell {
            color: #334155;
            font-size: 10.5px;
        }
        #advertisement-master-wrap .adm-pspend-arrow {
            display: inline-block;
            margin-left: 3px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1;
        }
        #advertisement-master-wrap .adm-pspend-arrow.is-up { color: #16a34a; }
        #advertisement-master-wrap .adm-pspend-arrow.is-down { color: #dc2626; }
        #advertisement-master-wrap .adm-pspend-arrow.is-flat { color: #94a3b8; }

        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-edit-cell,
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-delete-cell,
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-task-cell {
            cursor: pointer;
        }

        .adm-edit-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            min-width: 26px;
            height: 26px;
            padding: 0;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #fff;
            color: #334155;
            cursor: pointer;
            line-height: 1;
        }
        .adm-edit-btn:hover {
            color: #0d6efd;
            border-color: #0d6efd;
            background: #eff6ff;
        }
        .adm-edit-btn svg {
            width: 13px;
            height: 13px;
            flex-shrink: 0;
        }

        .adm-delete-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            min-width: 26px;
            height: 26px;
            padding: 0;
            border: 1px solid #fecaca;
            border-radius: 6px;
            background: #fff;
            color: #dc2626;
            cursor: pointer;
            line-height: 1;
        }
        .adm-delete-btn:hover {
            color: #fff;
            border-color: #dc2626;
            background: #dc2626;
        }
        .adm-delete-btn svg {
            width: 13px;
            height: 13px;
            flex-shrink: 0;
        }

        .adm-trend-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            margin-left: 5px;
            vertical-align: middle;
            background: #9ca3af;
            border: 1px solid rgba(15, 23, 42, 0.35);
            box-sizing: border-box;
            flex-shrink: 0;
        }
        #advertisement-master-wrap .tabulator .tabulator-row .tabulator-cell.adm-metric-cell {
            overflow: visible;
            white-space: nowrap;
        }
        .adm-stat-badge .adm-trend-dot {
            margin-left: 0;
            margin-right: 6px;
        }
        .adm-trend-dot.is-up { background: #22c55e; }
        .adm-trend-dot.is-down { background: #ef4444; }
        .adm-trend-dot.is-flat { background: #9ca3af; }
        /* Refreshed, but identical to the previous day. */
        .adm-trend-dot.is-same { background: #facc15; }

        .adm-task-btn {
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
        .adm-task-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(13, 148, 136, 0.5), inset 0 -1px 0 rgba(0, 0, 0, 0.08);
            background: linear-gradient(135deg, #0f766e, #0d9488);
            color: #fff;
        }

        .adm-rn-switch {
            position: relative;
            display: inline-block;
            width: 36px;
            height: 20px;
            margin: 0;
            vertical-align: middle;
        }
        .adm-rn-switch input {
            opacity: 0;
            width: 0;
            height: 0;
            position: absolute;
        }
        .adm-rn-slider {
            position: absolute;
            inset: 0;
            background: #dc2626;
            border-radius: 999px;
            cursor: pointer;
            transition: background .15s ease;
        }
        .adm-rn-slider:before {
            content: "";
            position: absolute;
            height: 14px;
            width: 14px;
            left: 3px;
            top: 3px;
            background: #fff;
            border-radius: 50%;
            box-shadow: 0 1px 2px rgba(0,0,0,.2);
            transition: transform .15s ease;
        }
        .adm-rn-switch input:checked + .adm-rn-slider {
            background: #16a34a;
        }
        .adm-rn-switch input:checked + .adm-rn-slider:before {
            transform: translateX(16px);
        }
        .adm-rn-switch input:disabled + .adm-rn-slider {
            opacity: 0.55;
            cursor: wait;
        }

        .adm-type-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            vertical-align: -3px;
        }
        .adm-type-icon svg {
            width: 15px;
            height: 15px;
            display: block;
        }
        .adm-type-sep {
            color: #94a3b8;
            padding: 0 1px;
        }

        /* Badge trend chart modal — full-screen width, pinned to top
           (same look & sizing as /shopify-ads-master). */
        #adm-loading, #adm-error {
            font-size: 13px;
            padding: 14px 8px;
        }
        #admTrendsModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #admTrendsModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #admTrendsModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
        #admEditModal .modal-content,
        #admEditModal .modal-body { overflow: visible; }
        #admEditModal .select-searchable-display {
            font-size: 1rem;
            min-height: calc(1.5em + 0.75rem + 2px);
            padding-top: 0.375rem;
            padding-bottom: 0.375rem;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => $pageTitle,
        'sub_title' => $pageSubtitle,
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    {{-- Badge panels: same grouped yellow-box layout as /all-marketplace-master.
                         Green = better than the L30 daily average / rate, red = worse, grey = neutral. --}}
                    <div class="adm-panels">
                        <div class="adm-panel adm-panel--view">
                            <div class="adm-panel-title">TABLE</div>
                            <div class="adm-panel-grid cols-2">
                                <span class="adm-stat-badge adm-badge-link" data-metric="missing_ads" data-label="Missing" title="Sum of missing ads on required (REQ) rows — click for trend"><span class="adm-trend-dot is-flat" data-badge-metric="missing_ads" title="vs previous day"></span>Missing: <span id="adm-badge-missing">0</span></span>
                                <span class="adm-stat-badge" title="Active campaigns in the ACTIVE column"><span class="adm-trend-dot is-flat" data-badge-metric="active" title="vs previous day"></span>Active: <span id="adm-badge-active">0</span></span>
                                <span class="adm-stat-badge" title="Sum of the CLICKS column"><span class="adm-trend-dot"></span>Clicks: <span id="adm-badge-col-clicks">0</span></span>
                            </div>
                        </div>

                        <div class="adm-panel adm-panel--yesterday">
                            <div class="adm-panel-title">YESTERDAY</div>
                            <div class="adm-panel-grid cols-1">
                                <span class="adm-stat-badge" id="adm-pb-y-sales" title="Yesterday's sales across active channels. Green when at or above the L30 daily average."><span class="adm-trend-dot"></span>Sales: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-y-spend" title="Yesterday's measured ad spend (channels with a daily ad report only)."><span class="adm-trend-dot"></span>Spend: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-y-ads" title="Yesterday's Ads% = measured spend ÷ sales on those channels. Green when at or below L30 Ads%."><span class="adm-trend-dot"></span>Ads%: <span class="v">-</span></span>
                            </div>
                        </div>

                        <div class="adm-panel adm-panel--l7">
                            <div class="adm-panel-title">L7</div>
                            <div class="adm-panel-grid cols-1">
                                <span class="adm-stat-badge" id="adm-pb-l7-sales" title="Last 7 days sales across active channels."><span class="adm-trend-dot"></span>Sales: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-l7-avg" title="L7 sales ÷ 7 (average per day)."><span class="adm-trend-dot"></span>Avg/Day: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-l7-pace" title="L7 daily average vs L30 daily average. Green at 100% or above."><span class="adm-trend-dot"></span>Pace: <span class="v">-</span></span>
                            </div>
                        </div>

                        <div class="adm-panel adm-panel--l30">
                            <div class="adm-panel-title">L30</div>
                            <div class="adm-panel-grid cols-3">
                                <span class="adm-stat-badge adm-badge-link" data-metric="spend" data-label="Spend" title="Same Spend badge as Active Channel"><span class="adm-trend-dot is-flat" data-badge-metric="spend" title="vs previous day"></span>Spend: <span id="adm-badge-spend">$0</span></span>
                                <span class="adm-stat-badge adm-badge-link" data-metric="ad_sales" data-label="Ad Sales" title="Active Channel Ad Sales total — click for trend"><span class="adm-trend-dot is-flat" data-badge-metric="ad_sales" title="vs previous day"></span>Ad Sales: <span id="adm-badge-ad-sales">$0</span></span>
                                <span class="adm-stat-badge adm-badge-link" data-metric="ssales" data-label="Total Sales" title="Active Channel L30 Sales total — click for trend"><span class="adm-trend-dot is-flat" data-badge-metric="ssales" title="vs previous day"></span>Total Sales: <span id="adm-badge-total-sales">$0</span></span>
                                <span class="adm-stat-badge adm-badge-link" data-metric="acos" data-label="ACOS" title="Active Channel ACOS: Total Ad Spend ÷ Ad Sales"><span class="adm-trend-dot is-flat" data-badge-metric="acos" title="vs previous day"></span>ACOS: <span id="adm-badge-acos">0%</span></span>
                                <span class="adm-stat-badge adm-badge-link" data-metric="tcos" data-label="TCOS" title="Same Ads % as Active Channel: Spend ÷ Sales"><span class="adm-trend-dot is-flat" data-badge-metric="tcos" title="vs previous day"></span>TCOS: <span id="adm-badge-tcos">0%</span></span>
                                <span class="adm-stat-badge adm-badge-link" data-metric="clicks" data-label="Clicks" title="Same Clicks badge as Active Channel"><span class="adm-trend-dot is-flat" data-badge-metric="clicks" title="vs previous day"></span>Clicks: <span id="adm-badge-clicks">0</span></span>
                                <span class="adm-stat-badge adm-badge-link" data-metric="cvr" data-label="CVR" title="Same CVR badge as Active Channel"><span class="adm-trend-dot is-flat" data-badge-metric="cvr" title="vs previous day"></span>CVR: <span id="adm-badge-cvr">0.00%</span></span>
                                <span class="adm-stat-badge" id="adm-pb-l30-spend-day" title="Average: L30 spend ÷ 30"><span class="adm-trend-dot"></span>Spend/Day: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-l30-sales-day" title="Average: L30 sales ÷ 30"><span class="adm-trend-dot"></span>Sales/Day: <span class="v">-</span></span>
                            </div>
                        </div>

                        <div class="adm-panel adm-panel--projected">
                            <div class="adm-panel-title">PROJECTED</div>
                            <div class="adm-panel-grid cols-2">
                                <span class="adm-stat-badge" id="adm-pb-p-sales" title="P-Sales = (L7 ÷ 7) × 30. Green when above L30 sales."><span class="adm-trend-dot"></span>Sales: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-p-spend" title="Same P Ads $ as Active Channel: (L7 ad spend ÷ 7) × 30. Arrow compares P Spend with L30 Spend."><span class="adm-trend-dot"></span>Spend: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-p-ads" title="P Ads% = P Spend ÷ P-Sales. Green when at or below L30 Ads%."><span class="adm-trend-dot"></span>Ads%: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-p-clicks" title="P Clicks = Σ (Clicks × P-Sales ÷ L30 Sales). Green when above L30 clicks."><span class="adm-trend-dot"></span>Clicks: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-p-orders" title="P Orders = Σ (L30 Orders × P-Sales ÷ L30 Sales). Same 30-day pace as P-Sales."><span class="adm-trend-dot"></span>Orders: <span class="v">-</span></span>
                                <span class="adm-stat-badge" id="adm-pb-p-cvr" title="P CVR = P Orders ÷ P Views. Green when at or above L30 CVR."><span class="adm-trend-dot"></span>CVR: <span class="v">-</span></span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="flex-grow-1" style="min-width:0;"></div>
                        <div class="d-flex align-items-center gap-1" style="flex-shrink:0;">
                            <select id="adm-filter-kind" class="form-select form-select-sm" style="width:140px;" aria-label="Row view" title="Row view">
                                <option value="">All</option>
                                <option value="total">Channel Total</option>
                                <option value="types" selected>Ads Types</option>
                            </select>
                        </div>
                        <div class="d-flex align-items-center gap-1" style="flex-shrink:0;">
                            <select id="adm-filter-rn" class="form-select form-select-sm" style="width:100px;" aria-label="Filter REQ/ NR" title="Filter REQ/ NR">
                                <option value="">REQ/ NR</option>
                                <option value="REQ" selected>REQ</option>
                                <option value="NR">NR</option>
                            </select>
                        </div>
                        <div class="input-group input-group-sm" style="width:180px; flex-shrink:0;">
                            <span class="input-group-text" title="Quick Search Channel"><i class="fa fa-search"></i></span>
                            <input type="text" id="adm-filter-channel" class="form-control"
                                list="adm-filter-channel-list"
                                placeholder="Channel…"
                                autocomplete="off"
                                aria-label="Quick Search Channel"
                                title="Quick Search Channel">
                            <datalist id="adm-filter-channel-list"></datalist>
                        </div>
                        <input type="text" id="adm-search" class="form-control form-control-sm"
                            placeholder="Search type…" style="width:180px; flex-shrink:0;">
                        <button type="button" id="adm-trends" class="btn btn-sm btn-outline-secondary">
                            <i class="fa fa-chart-line"></i> Trends
                        </button>
                        <button type="button" id="adm-refresh" class="btn btn-sm btn-outline-primary">
                            <i class="fa fa-refresh"></i> Refresh
                        </button>
                        <span id="adm-generated-at" class="text-muted small" style="white-space:nowrap;"></span>
                        <button type="button" id="adm-add-row" class="btn btn-sm btn-primary fw-bold" title="Add Channel and Type" style="min-width:32px;">+</button>
                    </div>

                    <div id="advertisement-master-wrap">
                        <div id="adm-loading" class="text-muted">Loading channel metrics…</div>
                        <div id="adm-error" class="text-danger d-none"></div>
                        <div id="advertisement-master-table"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Trend chart — same modal + graph format as /all-marketplace-master --}}
    <div class="modal fade p-0" id="admTrendsModal" tabindex="-1" aria-labelledby="admTrendsLabel" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;" id="admTrendsLabel">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="adm-trend-title">Trend</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="adm-trend-channel" class="form-select form-select-sm bg-white" style="width:auto; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="__total__">All channels</option>
                        </select>
                        <select id="adm-trend-days" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="31">31 Days</option>
                            <option value="32">32 Days</option>
                            <option value="35">35 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div style="height: 28vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="adm-trend-canvas"></canvas>
                            <p class="text-center text-muted small mb-0 d-none" id="adm-trend-empty">
                                No history available for this metric in the selected window.
                            </p>
                        </div>
                        <div id="adm-trend-ref-panel" style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="adm-trend-highest" style="font-size: 13px; font-weight: 700; color: #dc3545;">—</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="adm-trend-median" style="font-size: 13px; font-weight: 700; color: #6c757d;">—</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="adm-trend-lowest" style="font-size: 13px; font-weight: 700; color: #198754;">—</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="admAlertModal" tabindex="-1" aria-labelledby="admAlertLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0" id="admAlertLabel">Data Alerts</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2" id="adm-alert-sub"></p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0 adm-alert-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Error</th>
                                    <th>Reason</th>
                                    <th class="text-center">Autofix</th>
                                    <th class="text-center">Ignore</th>
                                </tr>
                            </thead>
                            <tbody id="adm-alert-body"></tbody>
                        </table>
                    </div>
                    <p class="text-danger small mb-0 mt-2 d-none" id="adm-alert-error"></p>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="admEditModal" tabindex="-1" aria-labelledby="admEditLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0" id="admEditLabel">Edit Channel &amp; Type</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="adm-edit-form">
                    <div class="modal-body">
                        <input type="hidden" id="adm-edit-key" name="channel_key">
                        <p class="text-muted small mb-3" id="adm-edit-original"></p>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="adm-edit-group">Channel</label>
                            <select class="form-select select-searchable" id="adm-edit-group" name="group_name">
                                <option value="">Select channel</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-semibold" for="adm-edit-channel">Type</label>
                            <input type="text" class="form-control" id="adm-edit-channel" name="channel_name" maxlength="191" required autocomplete="off">
                        </div>
                        <p class="text-danger small mb-0 mt-2 d-none" id="adm-edit-error"></p>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary" id="adm-edit-save">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="admTaskModal" tabindex="-1" aria-labelledby="admTaskLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0" id="admTaskLabel">Assign Task</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="adm-task-form">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="adm-task-group">Group</label>
                            <input type="text" class="form-control" id="adm-task-group" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="adm-task-title">Task <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="adm-task-title" placeholder="Enter Task" maxlength="1000" autocomplete="off" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="adm-task-page-link">Page Link</label>
                            <input type="text" class="form-control" id="adm-task-page-link" placeholder="" autocomplete="off">
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-semibold" for="adm-task-assignee">Assign to <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="adm-task-assignee-search" list="adm-task-assignee-list" placeholder="Search user…" autocomplete="off" required>
                                <datalist id="adm-task-assignee-list"></datalist>
                                <button type="submit" class="btn btn-primary" id="adm-task-assign">Assign</button>
                            </div>
                            <input type="hidden" id="adm-task-assignee-id" value="">
                        </div>
                        <p class="text-danger small mb-0 mt-2 d-none" id="adm-task-error"></p>
                        <p class="text-success small mb-0 mt-2 d-none" id="adm-task-success"></p>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    <script src="{{ asset('js/select-searchable.js') }}"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            let admAllRows = [];
            let admBadgeTrends = {};
            const admActiveChannels = @json($activeChannels ?? []);

            // Metrics where a HIGHER value is worse (cost side): an up move
            // reads red, a down move green — the opposite of clicks/sold/etc.
            const ADM_INVERTED_METRICS = { spend: true, acos: true, tcos: true, missing_ads: true };

            // green = improved, red = worse, yellow = refreshed but same value as the
            // previous day, gray = no previous day to compare against.
            function admTrendClass(dir, inverted) {
                if (dir === 'same') return 'is-same';
                if (dir !== 'up' && dir !== 'down') return 'is-flat';
                const improved = inverted ? (dir === 'down') : (dir === 'up');
                return improved ? 'is-up' : 'is-down';
            }

            function admTrendDot(cell) {
                const field = cell.getField();
                const data  = cell.getRow().getData() || {};
                const dir = (data.trend || {})[field];
                const cls = admTrendClass(dir, !!ADM_INVERTED_METRICS[field]);
                const tip = cls === 'is-same' ? 'Updated — same value as the previous day'
                    : (cls === 'is-flat' ? 'No previous day to compare' : 'vs previous day');
                return '<span class="adm-trend-dot ' + cls + '" title="' + tip + '"></span>';
            }

            function admBadgeDir(rows, field) {
                const fromChart = admBadgeTrends[field];
                if (fromChart === 'up' || fromChart === 'down' || fromChart === 'same' || fromChart === 'flat') {
                    return fromChart;
                }
                let up = 0;
                let down = 0;
                let same = 0;
                (rows || []).forEach(function (r) {
                    if (!r || r.is_sub_row) return;
                    const dir = (r.trend || {})[field];
                    if (dir === 'up') up++;
                    else if (dir === 'down') down++;
                    else if (dir === 'same') same++;
                });
                if (up === 0 && down === 0) return same > 0 ? 'same' : 'flat';
                if (up === down) return 'flat';
                return up > down ? 'up' : 'down';
            }

            function admPaintBadgeDots(rows) {
                document.querySelectorAll('.adm-trend-dot[data-badge-metric]').forEach(function (el) {
                    const field = el.getAttribute('data-badge-metric');
                    el.classList.remove('is-up', 'is-down', 'is-same', 'is-flat');
                    const cls = admTrendClass(admBadgeDir(rows, field), !!ADM_INVERTED_METRICS[field]);
                    el.classList.add(cls);
                    // Tint the whole badge like the all-marketplace panels: green = better, red = worse.
                    const badge = el.closest('.adm-stat-badge');
                    if (badge) {
                        badge.classList.remove('adm-good', 'adm-bad');
                        if (field === 'missing_ads') {
                            // Missing is a count of gaps: any missing ad reads red, zero reads green.
                            const n = Number((document.getElementById('adm-badge-missing') || {}).textContent.replace(/,/g, '')) || 0;
                            badge.classList.add(n > 0 ? 'adm-bad' : 'adm-good');
                        } else if (cls === 'is-up') {
                            badge.classList.add('adm-good');
                        } else if (cls === 'is-down') {
                            badge.classList.add('adm-bad');
                        }
                    }
                });
            }

            function admSetPeriodBadge(id, text, state) {
                const el = document.getElementById(id);
                if (!el) return;
                const v = el.querySelector('.v');
                if (v) v.textContent = text;
                el.classList.remove('adm-good', 'adm-bad');
                if (state === 'good') el.classList.add('adm-good');
                else if (state === 'bad') el.classList.add('adm-bad');
            }

            // Totals + averages for the Yesterday / L7 / L30-average / Projected panels.
            function paintPeriodBadges(pb, l30) {
                pb = pb || {};
                l30 = l30 || {};
                const has = function (x) { return x !== null && x !== undefined && !isNaN(Number(x)); };
                const money = function (x) { return '$' + Math.round(Number(x)).toLocaleString(); };
                const pct = function (x, d) { return Number(x).toFixed(d == null ? 1 : d) + '%'; };
                const perDay = pb.l30_per_day || {};
                const y = pb.yesterday || {};
                const l7 = pb.l7 || {};
                const p = pb.projected || {};
                const l30Ads = has(perDay.ads_pct) ? Number(perDay.ads_pct) : null;

                // Yesterday
                admSetPeriodBadge('adm-pb-y-sales', has(y.sales) ? money(y.sales) : '-',
                    has(y.sales) && has(perDay.sales) && Number(perDay.sales) > 0
                        ? (Number(y.sales) >= Number(perDay.sales) ? 'good' : 'bad') : '');
                admSetPeriodBadge('adm-pb-y-spend', has(y.spend) ? money(y.spend) : '-', '');
                admSetPeriodBadge('adm-pb-y-ads', has(y.ads_pct) ? pct(y.ads_pct) : '-',
                    has(y.ads_pct) && l30Ads !== null ? (Number(y.ads_pct) <= l30Ads ? 'good' : 'bad') : '');

                // L7
                admSetPeriodBadge('adm-pb-l7-sales', has(l7.sales) ? money(l7.sales) : '-', '');
                admSetPeriodBadge('adm-pb-l7-avg', has(l7.avg_day) ? money(l7.avg_day) : '-', '');
                admSetPeriodBadge('adm-pb-l7-pace', has(l7.pace_pct) ? pct(l7.pace_pct, 0) : '-',
                    has(l7.pace_pct) ? (Number(l7.pace_pct) >= 100 ? 'good' : 'bad') : '');

                // L30 averages (per day)
                admSetPeriodBadge('adm-pb-l30-spend-day', has(perDay.spend) ? money(perDay.spend) : '-', '');
                admSetPeriodBadge('adm-pb-l30-sales-day', has(perDay.sales) ? money(perDay.sales) : '-', '');

                // Projected
                admSetPeriodBadge('adm-pb-p-sales', has(p.sales) ? money(p.sales) : '-',
                    has(p.sales) && has(l30.ssales) && Number(l30.ssales) > 0
                        ? (Number(p.sales) >= Number(l30.ssales) ? 'good' : 'bad') : '');
                admSetPeriodBadge('adm-pb-p-spend', has(p.spend) ? money(p.spend) : '-', '');
                admSetPeriodBadge('adm-pb-p-ads', has(p.ads_pct) ? pct(p.ads_pct) : '-',
                    has(p.ads_pct) && l30Ads !== null ? (Number(p.ads_pct) <= l30Ads ? 'good' : 'bad') : '');
                admSetPeriodBadge('adm-pb-p-clicks', has(p.clicks) ? Math.round(Number(p.clicks)).toLocaleString() : '-',
                    has(p.clicks) && has(l30.clicks) && Number(l30.clicks) > 0
                        ? (Number(p.clicks) >= Number(l30.clicks) ? 'good' : 'bad') : '');
                admSetPeriodBadge('adm-pb-p-orders', has(p.orders) ? Math.round(Number(p.orders)).toLocaleString() : '-', '');
                admSetPeriodBadge('adm-pb-p-cvr', has(p.cvr) ? pct(p.cvr, 2) : '-',
                    has(p.cvr) && has(l30.cvr) ? (Number(p.cvr) >= Number(l30.cvr) ? 'good' : 'bad') : '');
            }

            function wholeMoneyFormatter(cell) {
                const value = Number(cell.getValue() || 0);
                return '$' + Math.round(value).toLocaleString() + admTrendDot(cell);
            }

            function intFormatter(cell) {
                const value = Number(cell.getValue() || 0);
                return Math.round(value).toLocaleString() + admTrendDot(cell);
            }

            function admIsTypeMetricRow(row) {
                if (!row) return false;
                if (row.is_default_type) return true;
                if (row.is_custom && !row.is_sum_row && !row.is_group_total) return true;
                const name = String(row.channel_key || row.channel || '');
                return name.indexOf(' · ') !== -1;
            }

            function tSalesFormatter(cell) {
                const row = cell.getRow().getData() || {};
                if (!row.has_t_sales || admIsTypeMetricRow(row)) {
                    return '<span class="text-muted">-</span>';
                }
                return wholeMoneyFormatter(cell);
            }

            function periodMoneyFormatter(cell) {
                const value = Number(cell.getValue() || 0);
                return '$' + Math.round(value).toLocaleString();
            }

            function periodSpendFormatter(cell) {
                const row = cell.getRow().getData() || {};
                const value = Number(cell.getValue() || 0);
                const l30 = Number(row.spend || 0);
                let html = '$' + Math.round(value).toLocaleString();
                if (!(l30 > 0) && !(value > 0)) {
                    return html;
                }
                const diff = value - l30;
                let cls = 'is-flat';
                let arrow = '▬';
                let tip = 'P Spend in line with L30 Spend';
                if (Math.abs(diff) >= 0.5) {
                    const up = diff > 0;
                    // Higher spend is worse, same as the L30 Spend trend.
                    cls = up ? 'is-down' : 'is-up';
                    arrow = up ? '↑' : '↓';
                    tip = 'P Spend ' + (up ? 'above' : 'below') + ' L30 Spend by $'
                        + Math.abs(Math.round(diff)).toLocaleString();
                }
                return html + '<span class="adm-pspend-arrow ' + cls + '" title="' + tip + '">' + arrow + '</span>';
            }

            function periodIntFormatter(cell) {
                const value = Number(cell.getValue() || 0);
                return Math.round(value).toLocaleString();
            }

            function periodPercentFormatter(cell) {
                const value = Number(cell.getValue() || 0);
                return value.toLocaleString(undefined, {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 1,
                }) + '%';
            }

            function periodStoreSalesFormatter(cell) {
                const row = cell.getRow().getData() || {};
                if (!row.has_period_store_sales || admIsTypeMetricRow(row)) {
                    return '<span class="text-muted">-</span>';
                }
                return periodMoneyFormatter(cell);
            }

            function periodTcosFormatter(cell) {
                const row = cell.getRow().getData() || {};
                if (!row.has_period_tcos || admIsTypeMetricRow(row)) {
                    return '<span class="text-muted">-</span>';
                }
                return periodPercentFormatter(cell);
            }

            function admPeriodCol(title, field, formatter, tip) {
                return {
                    title: title,
                    field: field,
                    minWidth: 68,
                    hozAlign: 'center',
                    headerHozAlign: 'center',
                    formatter: formatter,
                    headerSort: true,
                    headerSortStartingDir: 'desc',
                    sorter: admSmartSorter,
                    headerTooltip: tip,
                    cssClass: 'adm-metric-cell adm-period-cell',
                };
            }

            // Inline SVG so the icon never depends on an icon font being loaded.
            const ADM_LINK_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';

            function missingAdsTitleFormatter() {
                return '<span class="adm-missing-header">Missing</span>';
            }

            function missingAdsFormatter(cell) {
                const row = cell.getRow().getData() || {};
                if (!row.has_missing_ads) {
                    return '<span class="text-muted">-</span>';
                }
                const n = Math.round(Number(row.missing_ads || 0));
                const href = String(row.missing_ads_href || '').trim();
                const num = '<span class="adm-missing-count' + (n > 0 ? ' is-alert' : '') + '">' + n.toLocaleString() + '</span>';
                const arrow = href
                    ? '<a class="adm-missing-ads-link" href="' + admEsc(href) + '" target="_blank" rel="noopener" title="Open missing page in new tab">' + ADM_LINK_ICON_SVG + '</a>'
                    : '';
                return '<span class="adm-missing-cell">' + num + arrow + '</span>' + admTrendDot(cell);
            }

            function missingAdsCellClick(e, cell) {
                if (e.target.closest && e.target.closest('a.adm-missing-ads-link')) {
                    return;
                }
                const row = cell.getRow().getData() || {};
                if (!row.has_missing_ads) {
                    return;
                }
                admCellChart(e, cell);
            }

            // ---- Data Alerts: the red triangle shows ONLY when a metric dot is GRAY ----
            // Gray = no previous-day snapshot to compare against (a data gap).
            // Green (better), yellow (refreshed, same value) and red (worse than
            // the previous day, a real value change) never raise an alert.
            const ADM_ALERT_FIELDS = [
                { field: 'missing_ads', label: 'Missing', kind: 'int', needs: 'has_missing_ads' },
                { field: 'active', label: 'Active', kind: 'int' },
                { field: 'spend', label: 'Spend', kind: 'money' },
                { field: 'clicks', label: 'Clicks', kind: 'int' },
                { field: 'sold', label: 'Sold', kind: 'int' },
                { field: 'sales', label: 'Ads Sales', kind: 'money' },
                { field: 'cvr', label: 'CVR', kind: 'pct' },
                { field: 'acos', label: 'ACOS', kind: 'pct' },
            ];
            const ADM_ALERT_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.6 1.8 20.4a1 1 0 0 0 .87 1.5h18.66a1 1 0 0 0 .87-1.5L12 2.6z" fill="#dc2626" stroke="#b91c1c" stroke-width="1" stroke-linejoin="round"/><rect x="11" y="9" width="2" height="6.2" rx="1" fill="#fff"/><circle cx="12" cy="17.9" r="1.2" fill="#fff"/></svg>';

            function admAlertFormatValue(kind, value) {
                const n = Number(value || 0);
                if (kind === 'money') return '$' + Math.round(n).toLocaleString();
                if (kind === 'pct') return n.toLocaleString(undefined, { maximumFractionDigits: 1 }) + '%';
                return Math.round(n).toLocaleString();
            }

            function admAlertReason(row, def) {
                return 'No previous-day snapshot exists for this channel, so the change in ' + def.label
                    + ' cannot be measured yet. It clears once a snapshot is saved (Autofix reloads the data).';
            }

            // All gray columns for a row, each flagged ignored or not.
            function admRowAlerts(row) {
                row = row || {};
                if (row.is_custom && !row.is_sum_row) return [];
                const ignored = Array.isArray(row.alert_ignored) ? row.alert_ignored : [];
                const trend = row.trend || {};
                const out = [];
                ADM_ALERT_FIELDS.forEach(function (def) {
                    if (def.needs && !row[def.needs]) return;
                    // Gray dot only: green, yellow (same value) and red never alert.
                    if (admTrendClass(trend[def.field], !!ADM_INVERTED_METRICS[def.field]) !== 'is-flat') return;
                    out.push({
                        field: def.field,
                        label: def.label,
                        error: def.label + ' is gray (' + admAlertFormatValue(def.kind, row[def.field]) + ')',
                        reason: admAlertReason(row, def),
                        ignored: ignored.indexOf(def.field) !== -1,
                    });
                });
                return out;
            }

            function admActiveAlerts(row) {
                return admRowAlerts(row).filter(function (a) { return !a.ignored; });
            }

            function dataAlertFormatter(cell) {
                const row = cell.getRow().getData() || {};
                const n = admActiveAlerts(row).length;
                if (!n) return '';
                return '<button type="button" class="adm-alert-btn" title="' + n + ' data alert' + (n === 1 ? '' : 's') + ' — click for details">'
                    + ADM_ALERT_ICON_SVG + '</button>';
            }

            function percentFormatter(cell) {
                const value = Number(cell.getValue() || 0);
                return value.toLocaleString(undefined, {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 1,
                }) + '%' + admTrendDot(cell);
            }

            function tcosFormatter(cell) {
                const row = cell.getRow().getData() || {};
                if (!row.has_tcos || admIsTypeMetricRow(row)) {
                    return '<span class="text-muted">-</span>';
                }
                return percentFormatter(cell);
            }

            function paintActiveChannelAdBadges(badges) {
                badges = badges || {};
                const spendEl = document.getElementById('adm-badge-spend');
                if (spendEl && badges.spend != null && !isNaN(Number(badges.spend))) {
                    spendEl.textContent = '$' + Math.round(Number(badges.spend)).toLocaleString();
                }
                const adSalesEl = document.getElementById('adm-badge-ad-sales');
                if (adSalesEl && badges.ad_sales != null && !isNaN(Number(badges.ad_sales))) {
                    adSalesEl.textContent = '$' + Math.round(Number(badges.ad_sales)).toLocaleString();
                }
                const totalSalesEl = document.getElementById('adm-badge-total-sales');
                if (totalSalesEl && badges.ssales != null && !isNaN(Number(badges.ssales))) {
                    totalSalesEl.textContent = '$' + Math.round(Number(badges.ssales)).toLocaleString();
                }
                const tcosEl = document.getElementById('adm-badge-tcos');
                if (tcosEl && badges.tcos != null && !isNaN(Number(badges.tcos))) {
                    tcosEl.textContent = Number(badges.tcos).toFixed(1) + '%';
                }
                const acosEl = document.getElementById('adm-badge-acos');
                if (acosEl && badges.acos != null && !isNaN(Number(badges.acos))) {
                    acosEl.textContent = Number(badges.acos).toFixed(1) + '%';
                }
                const clicksEl = document.getElementById('adm-badge-clicks');
                if (clicksEl && badges.clicks != null && !isNaN(Number(badges.clicks))) {
                    clicksEl.textContent = Math.round(Number(badges.clicks)).toLocaleString();
                }
                const cvrEl = document.getElementById('adm-badge-cvr');
                if (cvrEl && badges.cvr != null && !isNaN(Number(badges.cvr))) {
                    cvrEl.textContent = Number(badges.cvr).toFixed(2) + '%';
                }
            }

            function updateBadges(rows) {
                let active = 0, clicks = 0, missing = 0;
                const kind = String((document.getElementById('adm-filter-kind') || {}).value || '');
                const rnRaw = String((document.getElementById('adm-filter-rn') || {}).value || '').trim().toUpperCase();
                const rn = (rnRaw === 'REQ' || rnRaw === 'NR') ? rnRaw : '';
                const channelRaw = String((document.getElementById('adm-filter-channel') || {}).value || '').trim().toLowerCase();
                const channel = (channelRaw && channelRaw !== 'all') ? channelRaw : '';
                const typeQ = String((document.getElementById('adm-search') || {}).value || '').trim().toLowerCase();
                (admAllRows.length ? admAllRows : rows).forEach(function (r) {
                    if (!r || !r.has_missing_ads || !r.missing_ads_href) return;
                    if (r.is_group_total || r.is_sum_row) return;
                    if (rn && String(r.nr_req || 'REQ').toUpperCase() !== rn) return;
                    missing += Number(r.missing_ads || 0);
                });
                (admAllRows.length ? admAllRows : rows).forEach(function (r) {
                    if (!r) return;
                    if (kind === 'total' && !r.is_sum_row) return;
                    if (kind !== 'total' && r.is_sum_row) return;
                    if (channel && String(r.channel_group || '').toLowerCase().indexOf(channel) === -1) return;
                    if (typeQ && String(r.channel || '').toLowerCase().indexOf(typeQ) === -1) return;
                    if (rn && String(r.nr_req || 'REQ').toUpperCase() !== rn) return;
                    active += Number(r.active || 0);
                    clicks += Number(r.clicks || 0);
                });
                const missingEl = document.getElementById('adm-badge-missing');
                if (missingEl) missingEl.textContent = Math.round(missing).toLocaleString();
                const activeEl = document.getElementById('adm-badge-active');
                if (activeEl) activeEl.textContent = Math.round(active).toLocaleString();
                const colClicksEl = document.getElementById('adm-badge-col-clicks');
                if (colClicksEl) colClicksEl.textContent = Math.round(clicks).toLocaleString();
                admPaintBadgeDots(rows);
            }

            const channelLinks = {
                'Amazon': "{{ route('amazon.ads.all') }}",
                'Amazon · KW': "{{ route('amazon.ads.all') }}?search=KW",
                'Amazon · PT': "{{ route('amazon.ads.all') }}?search=PT",
                'Amazon · HL': "{{ route('amazon.ads.all') }}?source=sb_reports",
                'Amz': "{{ route('amazon.ads.all') }}",
                'Amz · KW': "{{ route('amazon.ads.all') }}?search=KW",
                'Amz · PT': "{{ route('amazon.ads.all') }}?search=PT",
                'Amz · HL': "{{ route('amazon.ads.all') }}?source=sb_reports",
                'eBay Total': "{{ route('ebay.campaign.ads') }}",
                'eBay': "{{ route('ebay.campaign.ads') }}",
                'eBay 2': "{{ route('ebay2.campaign.ads') }}",
                'eBay 3': "{{ route('ebay3.campaign.ads') }}",
                'Shopify': "{{ route('shopify.ads.master') }}",
                'Shopify · Google Shopping': "{{ route('google.shopping.campaigns') }}",
                'Shopify · Google SERP': "{{ route('google.serp.campaigns') }}",
                'Shopify · Youtube ads': "{{ route('google.youtube.ads.campaigns') }}",
                'Shopify · Facebook': "{{ route('facebook.ads.channel') }}",
                'Shopify · Facebook · G Video': "{{ route('facebook.ads.channel.group.video') }}",
                'Shopify · Facebook · G Carousal': "{{ route('facebook.ads.channel.group.carousal') }}",
                'Shopify · Facebook · P Video': "{{ route('facebook.ads.channel.parent.video') }}",
                'Shopify · Facebook · P Carousal': "{{ route('facebook.ads.channel.parent.carousal') }}",
                'Shopify · Facebook · Music Store': "{{ route('music.store.ads.sheet') }}",
                'Shopify · Facebook · Music School': "{{ route('music.school.ads.sheet') }}",
                'Shopify · Instagram': "{{ route('instagram.ads.channel') }}",
                'Shopify · Instagram · G Video': "{{ route('instagram.ads.channel.group.video') }}",
                'Shopify · Instagram · G Carousal': "{{ route('instagram.ads.channel.group.carousal') }}",
                'Shopify · Instagram · P Video': "{{ route('instagram.ads.channel.parent.video') }}",
                'Shopify · Instagram · P Carousal': "{{ route('instagram.ads.channel.parent.carousal') }}",
                'TikTok Total': "{{ route('tiktok.gmv.max.campaigns') }}",
                'TikTok 1': "{{ route('tiktok.gmv.max.campaigns') }}",
                'Shopify · TikTok Video Ads': "{{ Route::has('tiktok.ads.master') ? route('tiktok.ads.master') : route('tiktok.video.ads') }}",
                'Temu': "{{ Route::has('temu.ads') ? route('temu.ads') : url('/new-temuone') }}",
                'Temu Total': "{{ Route::has('temu.ads') ? route('temu.ads') : url('/new-temuone') }}",
                'Temu 2': "{{ Route::has('temu2.ads') ? route('temu2.ads') : url('/new-temu2') }}",
                'Temu 2 Total': "{{ Route::has('temu2.ads') ? route('temu2.ads') : url('/new-temu2') }}",
                'TikTok 2': "{{ Route::has('tiktok2.gmv.ads.raw') ? route('tiktok2.gmv.ads.raw') : route('tiktok2.pricing') }}",
                'TikTok 2 Total': "{{ Route::has('tiktok2.gmv.ads.raw') ? route('tiktok2.gmv.ads.raw') : route('tiktok2.pricing') }}",
            };

            function admChannelGroup(row, inherited) {
                if (inherited) return inherited;
                const name = String((row && row.channel) || '');
                const mp = String((row && row.marketplace) || '').toLowerCase();
                if (mp === 'amazon' || /^(amazon|amz)\b/i.test(name)) return 'Amazon';
                if (mp.indexOf('ebay') === 0 || /^ebay\b/i.test(name)) return 'eBay';
                if (mp === 'shopify' || /^shopify\b/i.test(name)) return 'Shopify';
                if (mp === 'tiktok' || /^tiktok\b/i.test(name)) return 'TikTok';
                if (mp.indexOf('temu') === 0 || /^temu\b/i.test(name)) return 'Temu';
                return name || 'Other';
            }

            function admEsc(value) {
                return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
                    return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
                });
            }

            function flattenAdmRows(rows, inheritedGroup) {
                const flat = [];
                (rows || []).forEach(function (r) {
                    if (!r) return;
                    const group = r.channel_group || admChannelGroup(r, inheritedGroup);
                    const children = Array.isArray(r._children) ? r._children : [];
                    const copy = Object.assign({}, r);
                    delete copy._children;
                    copy.channel_key = copy.channel_key || copy.channel;
                    copy.channel_group = group;
                    copy.nr_req = String(copy.nr_req || 'REQ').toUpperCase() === 'NR' ? 'NR' : 'REQ';
                    copy.acos = Number(copy.acos || 0);
                    copy.tcos = Number(copy.tcos || 0);
                    copy.views = Number(copy.views || 0);
                    copy.t_sales = Number(copy.t_sales || 0);
                    copy.has_t_sales = !!copy.has_t_sales;
                    copy.has_tcos = !!copy.has_tcos;
                    if (admIsTypeMetricRow(copy)) {
                        copy.t_sales = 0;
                        copy.tcos = 0;
                        copy.has_t_sales = false;
                        copy.has_tcos = false;
                    }
                    copy.missing_ads = Number(copy.missing_ads || 0);
                    copy.has_missing_ads = !!copy.has_missing_ads;
                    copy.alert_ignored = Array.isArray(copy.alert_ignored) ? copy.alert_ignored : [];
                    copy.is_sum_row = children.length > 0 || !!copy.is_group_total || !!copy.is_sum_row;
                    if (copy.is_sum_row) {
                        const typeName = String(copy.channel || '').trim();
                        if (typeName && !/\bTotal$/i.test(typeName)) {
                            copy.channel = typeName + ' Total';
                        }
                    }
                    if (children.length) {
                        Array.prototype.push.apply(flat, flattenAdmRows(children, group));
                    }
                    copy.alert_count = admActiveAlerts(copy).length;
                    flat.push(copy);
                });
                return flat;
            }

            function admCampaignTypeLabel(row, name) {
                const group = String((row && row.channel_group) || '').trim();
                let label = String(name == null ? '' : name).trim();
                if (group && label.indexOf(group + ' · ') === 0) {
                    label = label.slice(group.length + 3).trim();
                }
                return label || String(name == null ? '' : name);
            }

            function admFilterKind() {
                return String((document.getElementById('adm-filter-kind') || {}).value || '').trim();
            }

            function groupFormatter(cell) {
                const name = cell.getValue() || '';
                return '<span style="font-weight:600;color:#1e3a8a;">' + admEsc(name) + '</span>';
            }

            function admNumberSorter(a, b) {
                const na = parseFloat(a);
                const nb = parseFloat(b);
                const va = Number.isFinite(na) ? na : 0;
                const vb = Number.isFinite(nb) ? nb : 0;
                return va - vb;
            }

            function admStringSorter(a, b) {
                return String(a == null ? '' : a).localeCompare(String(b == null ? '' : b), undefined, {
                    numeric: true,
                    sensitivity: 'base',
                });
            }

            function admIsTextField(field) {
                return field === 'channel_group' || field === 'channel' || field === 'nr_req';
            }

            function admCompareField(field, a, b) {
                return admIsTextField(field) ? admStringSorter(a, b) : admNumberSorter(a, b);
            }

            function admGroupSortValue(group, field) {
                const target = String(group || '').toLowerCase();
                const rows = admAllRows || [];
                let fallback = null;
                for (let i = 0; i < rows.length; i++) {
                    const row = rows[i];
                    if (String((row && row.channel_group) || '').toLowerCase() !== target) continue;
                    if (row.is_sum_row) {
                        return row[field];
                    }
                    if (fallback === null) fallback = row[field];
                }
                return fallback;
            }

            function admSmartSorter(a, b, aRow, bRow, column, dir) {
                const field = (column && column.getField) ? column.getField() : '';
                const da = (aRow && aRow.getData) ? (aRow.getData() || {}) : {};
                const db = (bRow && bRow.getData) ? (bRow.getData() || {}) : {};

                if (admFilterKind() === '') {
                    const ga = String(da.channel_group || '');
                    const gb = String(db.channel_group || '');
                    if (ga !== gb) {
                        const cmp = admCompareField(field, admGroupSortValue(ga, field), admGroupSortValue(gb, field));
                        return cmp !== 0 ? cmp : admStringSorter(ga, gb);
                    }
                    const sa = da.is_sum_row ? 1 : 0;
                    const sb = db.is_sum_row ? 1 : 0;
                    if (sa !== sb) {
                        const cmp = sa - sb;
                        return dir === 'desc' ? -cmp : cmp;
                    }
                }

                const cmp = admCompareField(field, a, b);
                if (cmp !== 0) return cmp;
                return admStringSorter(da.channel, db.channel);
            }

            function sortAdmRows(rows) {
                const groups = {};
                const order = [];
                (rows || []).forEach(function (r) {
                    const g = String((r && r.channel_group) || '');
                    if (!groups[g]) {
                        groups[g] = [];
                        order.push(g);
                    }
                    groups[g].push(r);
                });
                order.sort(function (a, b) {
                    return a.localeCompare(b);
                });
                const flat = [];
                order.forEach(function (g) {
                    groups[g].sort(function (a, b) {
                        const sa = a.is_sum_row ? 1 : 0;
                        const sb = b.is_sum_row ? 1 : 0;
                        if (sa !== sb) return sa - sb;
                        return String(a.channel || '').localeCompare(String(b.channel || ''));
                    });
                    Array.prototype.push.apply(flat, groups[g]);
                });
                return flat;
            }

            function admTypeIcon(kind, title) {
                const svgs = {
                    facebook: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#1877F2" d="M24 12.07C24 5.41 18.63 0 12 0S0 5.41 0 12.07C0 18.1 4.39 23.09 10.13 24v-8.44H7.08v-3.49h3.05v-2.66c0-3.02 1.79-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.95h-1.51c-1.49 0-1.95.93-1.95 1.89v2.28h3.32l-.53 3.49h-2.79V24C19.61 23.09 24 18.1 24 12.07z"/></svg>',
                    instagram: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#E4405F" d="M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5zm5 5.2A4.8 4.8 0 1 0 16.8 12 4.8 4.8 0 0 0 12 7.2zm0 1.8A3 3 0 1 1 9 12a3 3 0 0 1 3-3zm5.35-2.85a1.15 1.15 0 1 0 1.15 1.15 1.15 1.15 0 0 0-1.15-1.15z"/></svg>',
                    youtube: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#FF0000" d="M23.5 6.2a3.05 3.05 0 0 0-2.15-2.16C19.5 3.6 12 3.6 12 3.6s-7.5 0-9.35.44A3.05 3.05 0 0 0 .5 6.2 31.9 31.9 0 0 0 0 12a31.9 31.9 0 0 0 .5 5.8 3.05 3.05 0 0 0 2.15 2.16C4.5 20.4 12 20.4 12 20.4s7.5 0 9.35-.44a3.05 3.05 0 0 0 2.15-2.16A31.9 31.9 0 0 0 24 12a31.9 31.9 0 0 0-.5-5.8z"/><path fill="#fff" d="M9.75 15.5v-7l6.2 3.5z"/></svg>',
                    google: '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5c-.3 1.5-1.1 2.8-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.7z"/><path fill="#34A853" d="M12 24c3.2 0 5.9-1.1 7.9-2.9l-3.9-3c-1.1.7-2.5 1.2-4 1.2-3.1 0-5.7-2.1-6.6-4.9H1.4v3.1C3.4 21.4 7.4 24 12 24z"/><path fill="#FBBC05" d="M5.4 14.4c-.2-.7-.4-1.5-.4-2.4s.1-1.7.4-2.4V6.5H1.4C.5 8.2 0 10.1 0 12s.5 3.8 1.4 5.5l4-3.1z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4C17.9 1.2 15.2 0 12 0 7.4 0 3.4 2.6 1.4 6.5l4 3.1C6.3 6.8 8.9 4.8 12 4.8z"/></svg>',
                };
                return '<span class="adm-type-icon" title="' + admEsc(title) + '">' + (svgs[kind] || '') + '</span>';
            }

            function admIsGoogleGType(name) {
                return /\bg\s+(video|carousal|carousel)\b/i.test(String(name || ''));
            }

            function admFormatTypeLabel(name) {
                const full = String(name || '');
                return full.split(' · ').map(function (part) {
                    const low = part.trim().toLowerCase();
                    if (low === 'facebook') {
                        return admIsGoogleGType(full)
                            ? admTypeIcon('google', 'Google')
                            : admTypeIcon('facebook', 'Facebook');
                    }
                    if (low === 'instagram') return admTypeIcon('instagram', 'Instagram');
                    if (low === 'youtube' || low === 'youtube ads' || low.indexOf('youtube') === 0) {
                        return admTypeIcon('youtube', part.trim());
                    }
                    if (low === 'google' || low.indexOf('google ') === 0) {
                        const rest = part.trim().replace(/^google\s+/i, '');
                        return rest
                            ? admTypeIcon('google', 'Google') + '&nbsp;' + admEsc(rest)
                            : admTypeIcon('google', 'Google');
                    }
                    return admEsc(part);
                }).join('<span class="adm-type-sep"> · </span>');
            }

            function channelFormatter(cell) {
                const name = cell.getValue() || '';
                const row  = cell.getRow().getData() || {};
                const url  = row.href || channelLinks[row.channel_key || ''] || channelLinks[name];
                const isChild = !!row.is_sub_row;
                const weight = isChild ? 'font-weight:500;' : 'font-weight:600;';
                const style = weight + 'color:#1e3a8a;';
                const label = admFormatTypeLabel(admCampaignTypeLabel(row, name));
                if (url) {
                    return '<a href="' + url + '" target="_blank" style="color:#1e3a8a;text-decoration:none;' + style + '">' + label + '</a>';
                }
                return '<span style="' + style + '">' + label + '</span>';
            }

            function editFormatter() {
                return '<button type="button" class="adm-edit-btn" title="Edit Channel and Type" aria-label="Edit Channel and Type">'
                    + '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    + '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>'
                    + '</svg></button>';
            }

            function deleteFormatter() {
                return '<button type="button" class="adm-delete-btn" title="Delete" aria-label="Delete">'
                    + '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
                    + '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>'
                    + '</svg></button>';
            }

            function taskFormatter() {
                return '<button type="button" class="adm-task-btn" title="Assign Task" aria-label="Assign Task">TM</button>';
            }

            function rnFormatter(cell) {
                const row = cell.getRow().getData() || {};
                const isReq = String(row.nr_req || 'REQ').toUpperCase() !== 'NR';
                const key = admEsc(row.channel_key || row.channel || '');
                return '<label class="adm-rn-switch" title="' + (isReq ? 'R (REQ)' : 'N (NR)') + '">'
                    + '<input type="checkbox" class="adm-rn-input"'
                    + (isReq ? ' checked' : '')
                    + ' data-key="' + key + '"'
                    + ' aria-label="R/N">'
                    + '<span class="adm-rn-slider"></span>'
                    + '</label>';
            }

            const dataUrl = "{{ route('advertisement.master.data') }}";
            const loadingEl = document.getElementById('adm-loading');
            const errorEl = document.getElementById('adm-error');

            function admFreezeHeight() {
                const el = document.getElementById('advertisement-master-table');
                if (!el) return 480;
                const docTop = el.getBoundingClientRect().top + window.scrollY;
                return Math.max(320, Math.floor(window.innerHeight - docTop - 20));
            }

            function showAdmError(message) {
                if (loadingEl) loadingEl.classList.add('d-none');
                if (errorEl) {
                    errorEl.textContent = message || 'Failed to load Advertisement Master data. Try Refresh.';
                    errorEl.classList.remove('d-none');
                }
            }

            function showAdmLoading() {
                if (errorEl) errorEl.classList.add('d-none');
                if (loadingEl) loadingEl.classList.remove('d-none');
            }

            const table = new Tabulator('#advertisement-master-table', {
                height: admFreezeHeight(),
                ajaxURL: dataUrl,
                ajaxRequestTimeout: 180000,
                placeholder: 'Loading channel metrics…',
                ajaxResponse: function (url, params, response) {
                    if (loadingEl) loadingEl.classList.add('d-none');
                    if (errorEl) errorEl.classList.add('d-none');
                    if (!response || Number(response.status) === 500) {
                        showAdmError((response && response.message) || 'Failed to load Advertisement Master data.');
                        return [];
                    }
                    const generatedEl = document.getElementById('adm-generated-at');
                    if (generatedEl) {
                        const gen = response.generated_at ? new Date(response.generated_at) : null;
                        generatedEl.textContent = (gen && !isNaN(gen.getTime()))
                            ? 'Data as of ' + gen.toLocaleString('en-US', { timeZone: 'America/Los_Angeles', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) + ' PT'
                            : '';
                    }
                    const rows = sortAdmRows(flattenAdmRows(response.data || []));
                    admAllRows = rows;
                    admBadgeTrends = (response && response.badge_trends) || {};
                    paintActiveChannelAdBadges((response && response.active_channel_badges) || {});
                    paintPeriodBadges((response && response.period_badges) || {}, (response && response.active_channel_badges) || {});
                    updateBadges(rows);
                    buildAdmChannelOptions(rows);
                    fillAdmChannelFilter(rows);
                    setTimeout(function () {
                        applyAdmFilters();
                        table.setHeight(admFreezeHeight());
                    }, 0);
                    return rows;
                },
                ajaxError: function () {
                    showAdmError('Advertisement Master data request failed or timed out. Try Refresh.');
                },
                layout: 'fitData',
                headerSort: true,
                headerSortClickElement: 'header',
                headerSortElement: function (column, dir) {
                    if (dir === 'asc') return '<i class="fa fa-sort-asc" aria-hidden="true"></i>';
                    if (dir === 'desc') return '<i class="fa fa-sort-desc" aria-hidden="true"></i>';
                    return '<i class="fa fa-sort" aria-hidden="true"></i>';
                },
                initialSort: [{ column: 'channel_group', dir: 'asc' }],
                rowFormatter: function (row) {
                    const data = row.getData() || {};
                    const el = row.getElement();
                    if (data.is_sum_row) {
                        el.classList.add('adm-sum-row');
                    } else if (data.is_sub_row) {
                        el.classList.add('adm-child-row');
                    }
                },
                columns: [
                    { title: 'Channel', field: 'channel_group', minWidth: 110, width: 118, hozAlign: 'left', headerSort: true, sorter: admSmartSorter, formatter: groupFormatter },
                    { title: 'Type', field: 'channel', minWidth: 150, hozAlign: 'center', headerHozAlign: 'center', headerSort: true, sorter: admSmartSorter, formatter: channelFormatter },
                    { title: 'R/N', field: 'nr_req', width: 64, minWidth: 64, hozAlign: 'center', headerHozAlign: 'center', headerSort: true, sorter: admSmartSorter, formatter: rnFormatter, cssClass: 'adm-rn-cell' },
                    { title: 'Missing', field: 'missing_ads', width: 110, minWidth: 100, hozAlign: 'center', headerHozAlign: 'center', headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, titleFormatter: missingAdsTitleFormatter, formatter: missingAdsFormatter, cssClass: 'adm-metric-cell', cellClick: missingAdsCellClick },
                    admPeriodCol('P Missing', 'p_missing_ads', periodIntFormatter, 'Projected missing ads (held at the current Missing count)'),
                    admPeriodCol('Y Missing', 'y_missing_ads', periodIntFormatter, 'Yesterday missing ads from the previous saved day'),
                    admPeriodCol('T Missing', 't_missing_ads', periodIntFormatter, 'Today missing ads (current Missing count)'),
                    { title: 'ACTIVE', field: 'active', hozAlign: 'center', formatter: intFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    admPeriodCol('P Active', 'p_active', periodIntFormatter, 'Projected active campaigns (held at the current ACTIVE count)'),
                    admPeriodCol('Y Active', 'y_active', periodIntFormatter, 'Yesterday active campaigns from the previous saved day'),
                    admPeriodCol('T Active', 't_active', periodIntFormatter, 'Today active campaigns (current ACTIVE count)'),
                    { title: 'SPEND', field: 'spend', hozAlign: 'center', formatter: wholeMoneyFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    Object.assign(admPeriodCol('P Spend', 'p_spend', periodSpendFormatter, 'Same P Ads $ as Active Channel: (L7 ad spend ÷ 7) × 30, else Ads% × P-Sales. Arrow compares P Spend with L30 Spend.'), { minWidth: 86 }),
                    admPeriodCol('Y Spend', 'y_spend', periodMoneyFormatter, 'Yesterday ad spend: measured one-day spend when available, else Y Sales × L30 Ads%'),
                    admPeriodCol('T Spend', 't_spend', periodMoneyFormatter, 'Today ad spend: measured today spend when available, else Today Sales × Ads%'),
                    { title: 'CLICKS', field: 'clicks', hozAlign: 'center', formatter: intFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    admPeriodCol('P Clicks', 'p_clicks', periodIntFormatter, 'P Clicks = L30 Clicks × P-Sales ÷ L30 Sales'),
                    admPeriodCol('Y Clicks', 'y_clicks', periodIntFormatter, 'Y Clicks = L30 Clicks × Y Sales ÷ L30 Sales'),
                    admPeriodCol('T Clicks', 't_clicks', periodIntFormatter, 'T Clicks = L30 Clicks × Today Sales ÷ L30 Sales'),
                    { title: 'SOLD', field: 'sold', hozAlign: 'center', formatter: intFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    admPeriodCol('P Sold', 'p_sold', periodIntFormatter, 'P Sold = L30 Sold × P-Sales ÷ L30 Sales'),
                    admPeriodCol('Y Sold', 'y_sold', periodIntFormatter, 'Y Sold = L30 Sold × Y Sales ÷ L30 Sales'),
                    admPeriodCol('T Sold', 't_sold', periodIntFormatter, 'T Sold = L30 Sold × Today Sales ÷ L30 Sales'),
                    { title: 'ADS SALES', field: 'sales', hozAlign: 'center', formatter: wholeMoneyFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    admPeriodCol('P Ads Sales', 'p_ads_sales', periodMoneyFormatter, 'P Ads Sales = L30 Ads Sales × P-Sales ÷ L30 Sales'),
                    admPeriodCol('Y Ads Sales', 'y_ads_sales', periodMoneyFormatter, 'Y Ads Sales = L30 Ads Sales × Y Sales ÷ L30 Sales'),
                    admPeriodCol('T Ads Sales', 't_ads_sales', periodMoneyFormatter, 'T Ads Sales = L30 Ads Sales × Today Sales ÷ L30 Sales'),
                    { title: 'T Sales', field: 't_sales', hozAlign: 'center', headerHozAlign: 'center', formatter: tSalesFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, visible: false },
                    Object.assign(admPeriodCol('P Sales', 'p_store_sales', periodStoreSalesFormatter, 'P-Sales = (L7 Sales ÷ 7) × 30'), { visible: false }),
                    Object.assign(admPeriodCol('Y Sales', 'y_store_sales', periodStoreSalesFormatter, 'Yesterday store sales'), { visible: false }),
                    Object.assign(admPeriodCol('Today Sales', 't_store_sales', periodStoreSalesFormatter, 'Today store sales'), { visible: false }),
                    { title: 'CVR', field: 'cvr', hozAlign: 'center', formatter: percentFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    admPeriodCol('P CVR', 'p_cvr', periodPercentFormatter, 'P CVR = P Sold ÷ P Clicks'),
                    admPeriodCol('Y CVR', 'y_cvr', periodPercentFormatter, 'Y CVR = Y Sold ÷ Y Clicks'),
                    admPeriodCol('T CVR', 't_cvr', periodPercentFormatter, 'T CVR = T Sold ÷ T Clicks'),
                    { title: 'ACOS', field: 'acos', hozAlign: 'center', formatter: percentFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admCellChart },
                    admPeriodCol('P ACOS', 'p_acos', periodPercentFormatter, 'P ACOS = P Spend ÷ P Ads Sales'),
                    admPeriodCol('Y ACOS', 'y_acos', periodPercentFormatter, 'Y ACOS = Y Spend ÷ Y Ads Sales'),
                    admPeriodCol('T ACOS', 't_acos', periodPercentFormatter, 'T ACOS = T Spend ÷ T Ads Sales'),
                    { title: 'Tcos', field: 'tcos', hozAlign: 'center', formatter: tcosFormatter, headerSort: true, headerSortStartingDir: 'desc', sorter: admSmartSorter, cssClass: 'adm-metric-cell', cellClick: admTcosCellChart, visible: false },
                    Object.assign(admPeriodCol('P Tcos', 'p_tcos', periodTcosFormatter, 'P Tcos = P Spend ÷ P Sales'), { visible: false }),
                    Object.assign(admPeriodCol('Y Tcos', 'y_tcos', periodTcosFormatter, 'Y Tcos = Y Spend ÷ Y Sales'), { visible: false }),
                    Object.assign(admPeriodCol('T Tcos', 't_tcos', periodTcosFormatter, 'T Tcos = T Spend ÷ Today Sales'), { visible: false }),
                    { title: 'Data Alerts', field: 'alert_count', width: 84, minWidth: 76, hozAlign: 'center', headerHozAlign: 'center', headerSort: true, headerSortStartingDir: 'desc', sorter: admNumberSorter, formatter: dataAlertFormatter, cssClass: 'adm-alert-cell', cellClick: openAdmAlertFromCell },
                    { title: '', field: '_task', width: 42, minWidth: 42, hozAlign: 'center', headerSort: false, formatter: taskFormatter, cssClass: 'adm-task-cell', cellClick: openAdmTaskFromCell },
                    { title: '', field: '_edit', width: 42, minWidth: 42, hozAlign: 'center', headerSort: false, formatter: editFormatter, cssClass: 'adm-edit-cell', cellClick: openAdmEditFromCell },
                    { title: '', field: '_delete', width: 42, minWidth: 42, hozAlign: 'center', headerSort: false, formatter: deleteFormatter, cssClass: 'adm-delete-cell', cellClick: openAdmDeleteFromCell },
                ],
            });

            table.on('dataFiltered', function () {
                updateBadges(table.getData('active') || table.getData());
            });

            window.addEventListener('resize', function () {
                table.setHeight(admFreezeHeight());
            });

            function fillAdmChannelFilter(rows) {
                const list = document.getElementById('adm-filter-channel-list');
                if (!list) return;
                const seen = {};
                (rows || []).forEach(function (r) {
                    const g = String((r && r.channel_group) || '').trim();
                    if (g) seen[g] = true;
                });
                const names = Object.keys(seen).sort(function (a, b) {
                    return a.localeCompare(b);
                });
                list.innerHTML = '<option value="All">'
                    + names.map(function (n) {
                        return '<option value="' + admEsc(n) + '">';
                    }).join('');
            }

            function refreshAdmSort() {
                const sorters = table.getSorters ? table.getSorters() : [];
                if (!sorters.length) return;
                table.setSort(sorters.map(function (s) {
                    return { column: s.field, dir: s.dir };
                }));
            }

            function syncAdmChannelSalesColumns() {
                const show = admFilterKind() !== 'types';
                ['t_sales', 'p_store_sales', 'y_store_sales', 't_store_sales', 'tcos', 'p_tcos', 'y_tcos', 't_tcos'].forEach(function (field) {
                    const col = table.getColumn(field);
                    if (!col) return;
                    if (show) col.show();
                    else col.hide();
                });
            }

            function applyAdmFilters() {
                const kind = String((document.getElementById('adm-filter-kind') || {}).value || '').trim();
                const channelRaw = String((document.getElementById('adm-filter-channel') || {}).value || '').trim();
                const channelQ = channelRaw.toLowerCase();
                const channel = (channelQ && channelQ !== 'all') ? channelQ : '';
                const typeQ = String((document.getElementById('adm-search') || {}).value || '').trim().toLowerCase();
                const rnRaw = String((document.getElementById('adm-filter-rn') || {}).value || '').trim().toUpperCase();
                const rn = (rnRaw === 'REQ' || rnRaw === 'NR') ? rnRaw : '';
                syncAdmChannelSalesColumns();
                if (!kind && !channel && !typeQ && !rn) {
                    table.clearFilter();
                    refreshAdmSort();
                    table.redraw(true);
                    return;
                }
                table.setFilter(function (data) {
                    if (kind === 'total' && !data.is_sum_row) return false;
                    if (kind === 'types' && data.is_sum_row) return false;
                    if (channel && String(data.channel_group || '').toLowerCase().indexOf(channel) === -1) return false;
                    if (typeQ && String(data.channel || '').toLowerCase().indexOf(typeQ) === -1) return false;
                    if (rn && String(data.nr_req || 'REQ').toUpperCase() !== rn) return false;
                    return true;
                });
                refreshAdmSort();
                table.redraw(true);
            }

            document.getElementById('adm-filter-kind').addEventListener('change', applyAdmFilters);
            document.getElementById('adm-filter-channel').addEventListener('input', applyAdmFilters);
            document.getElementById('adm-filter-channel').addEventListener('change', applyAdmFilters);
            document.getElementById('adm-search').addEventListener('input', applyAdmFilters);
            document.getElementById('adm-filter-rn').addEventListener('change', applyAdmFilters);

            document.getElementById('adm-refresh').addEventListener('click', function () {
                document.getElementById('adm-search').value = '';
                const kindSel = document.getElementById('adm-filter-kind');
                if (kindSel) kindSel.value = 'types';
                const chInput = document.getElementById('adm-filter-channel');
                if (chInput) chInput.value = '';
                const rnSel = document.getElementById('adm-filter-rn');
                if (rnSel) rnSel.value = 'REQ';
                table.clearFilter();
                showAdmLoading();
                table.setData(dataUrl, { refresh: 1 });
            });

            const admEditSaveUrl = "{{ route('advertisement.master.label.save') }}";
            const admDeleteUrl = "{{ route('advertisement.master.row.delete') }}";
            const admNrSaveUrl = "{{ route('advertisement.master.nr.save') }}";
            const admCsrf = document.querySelector('meta[name="csrf-token"]');
            let admEditRow = null;

            document.getElementById('advertisement-master-wrap').addEventListener('click', function (e) {
                if (e.target && (e.target.closest && e.target.closest('.adm-rn-switch'))) {
                    e.stopPropagation();
                }
            }, true);

            document.getElementById('advertisement-master-wrap').addEventListener('change', function (e) {
                const input = e.target;
                if (!input || !input.classList || !input.classList.contains('adm-rn-input')) return;
                const key = String(input.getAttribute('data-key') || '').trim();
                const nr = input.checked ? 'REQ' : 'NR';
                if (!key) {
                    input.checked = !input.checked;
                    return;
                }
                input.disabled = true;
                const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
                if (admCsrf && admCsrf.content) headers['X-CSRF-TOKEN'] = admCsrf.content;
                fetch(admNrSaveUrl, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({ channel_key: key, nr_req: nr }),
                }).then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                .then(function (result) {
                    if (!result.ok || !result.body || Number(result.body.status) !== 200) {
                        input.checked = !input.checked;
                        return;
                    }
                    const rows = table.getRows();
                    rows.forEach(function (row) {
                        const data = row.getData() || {};
                        if (String(data.channel_key || '') === key) {
                            row.update({ nr_req: nr });
                        }
                    });
                    applyAdmFilters();
                }).catch(function () {
                    input.checked = !input.checked;
                }).finally(function () {
                    input.disabled = false;
                    const label = input.closest('.adm-rn-switch');
                    if (label) label.title = input.checked ? 'R (REQ)' : 'N (NR)';
                });
            });

            function admFillGroupList(selected) {
                const sel = document.getElementById('adm-edit-group');
                if (!sel) return;
                const selectedName = String(selected || '').trim();
                const selectedKey = selectedName.toLowerCase();
                const names = [];
                const seen = {};
                (admActiveChannels || []).forEach(function (n) {
                    const name = String(n || '').trim();
                    if (!name) return;
                    const key = name.toLowerCase();
                    if (seen[key]) return;
                    seen[key] = true;
                    names.push(name);
                });
                let matched = '';
                if (selectedKey) {
                    names.forEach(function (n) {
                        if (!matched && n.toLowerCase() === selectedKey) matched = n;
                    });
                    if (!matched) {
                        names.push(selectedName);
                        matched = selectedName;
                    }
                }
                names.sort(function (a, b) {
                    return a.localeCompare(b, undefined, { sensitivity: 'base' });
                });
                sel.innerHTML = '<option value="">Select channel</option>' + names.map(function (n) {
                    return '<option value="' + admEsc(n) + '"' + (n === matched ? ' selected' : '') + '>' + admEsc(n) + '</option>';
                }).join('');
                if (window.SelectSearchable) SelectSearchable.refresh(sel);
            }

            function admShowEditModal() {
                const modalEl = document.getElementById('admEditModal');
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

            function admHideEditModal() {
                const modalEl = document.getElementById('admEditModal');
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

            function openAdmEditModal(data) {
                admEditRow = data || {};
                const isAdd = !!admEditRow._is_add;
                const key = isAdd ? '' : (admEditRow.channel_key || admEditRow.channel || '');
                const title = document.getElementById('admEditLabel');
                if (title) title.textContent = isAdd ? 'Add Channel & Type' : 'Edit Channel & Type';
                document.getElementById('adm-edit-key').value = key;
                document.getElementById('adm-edit-channel').value = isAdd ? '' : (admEditRow.channel || '');
                const orig = document.getElementById('adm-edit-original');
                if (orig) {
                    orig.textContent = (!isAdd && key && key.indexOf('custom:') !== 0) ? ('Original: ' + key) : '';
                    orig.classList.toggle('d-none', orig.textContent === '');
                }
                const err = document.getElementById('adm-edit-error');
                if (err) { err.textContent = ''; err.classList.add('d-none'); }
                admFillGroupList(isAdd ? '' : (admEditRow.channel_group || ''));
                admShowEditModal();
                setTimeout(function () {
                    const input = document.getElementById('adm-edit-group');
                    const display = input && input.closest('.select-searchable-wrap')
                        ? input.closest('.select-searchable-wrap').querySelector('.select-searchable-display')
                        : null;
                    if (display) display.focus();
                    else if (input) input.focus();
                }, 150);
            }

            function openAdmEditFromCell(e, cell) {
                if (e && e.stopPropagation) e.stopPropagation();
                openAdmEditModal(cell.getRow().getData() || {});
            }

            document.getElementById('adm-add-row').addEventListener('click', function () {
                openAdmEditModal({ _is_add: true });
            });

            function openAdmDeleteFromCell(e, cell) {
                if (e && e.stopPropagation) e.stopPropagation();
                const row = cell.getRow();
                const data = row.getData() || {};
                const key = String(data.channel_key || data.channel || '').trim();
                const name = String(data.channel || data.channel_group || 'this row').trim();
                if (!key) return;
                if (!window.confirm('Delete ' + name + '?')) return;
                const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
                if (admCsrf && admCsrf.content) headers['X-CSRF-TOKEN'] = admCsrf.content;
                fetch(admDeleteUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: headers,
                    body: JSON.stringify({ channel_key: key }),
                }).then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                .then(function (result) {
                    if (!result.ok || !result.body || Number(result.body.status) !== 200) {
                        window.alert((result.body && result.body.message) || 'Could not delete.');
                        return;
                    }
                    admAllRows = (admAllRows || []).filter(function (r) {
                        return String((r && (r.channel_key || r.channel)) || '') !== key;
                    });
                    row.delete();
                    updateBadges(table.getData('active') || table.getData());
                }).catch(function () {
                    window.alert('Could not delete.');
                });
            }

            // ---- Data Alerts modal ----
            const admAlertIgnoreUrl = "{{ route('advertisement.master.data-alert.ignore') }}";
            const admAlertAutofixUrl = "{{ route('advertisement.master.data-alert.autofix') }}";
            let admAlertRow = null;

            function admJsonHeaders() {
                const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
                if (admCsrf && admCsrf.content) headers['X-CSRF-TOKEN'] = admCsrf.content;
                return headers;
            }

            function admAlertShowError(msg) {
                const el = document.getElementById('adm-alert-error');
                if (!el) return;
                el.textContent = msg || '';
                el.classList.toggle('d-none', !msg);
            }

            function renderAdmAlertModal() {
                if (!admAlertRow) return;
                const data = admAlertRow.getData() || {};
                const name = [data.channel_group, data.channel].filter(Boolean).join(' · ') || data.channel_key || '';
                const sub = document.getElementById('adm-alert-sub');
                if (sub) sub.textContent = name + ' — columns showing a gray dot (no previous day to compare). Green, yellow and red dots do not alert.';
                const body = document.getElementById('adm-alert-body');
                if (!body) return;
                const alerts = admRowAlerts(data);
                if (!alerts.length) {
                    body.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No data alerts for this row.</td></tr>';
                    return;
                }
                body.innerHTML = alerts.map(function (a) {
                    return '<tr class="adm-alert-row' + (a.ignored ? ' is-ignored' : '') + '" data-field="' + admEsc(a.field) + '">'
                        + '<td class="adm-alert-error fw-semibold text-danger">' + admEsc(a.error) + '</td>'
                        + '<td>' + admEsc(a.reason) + '</td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-primary adm-alert-autofix" data-field="' + admEsc(a.field) + '">Autofix</button></td>'
                        + '<td class="text-center"><input type="checkbox" class="form-check-input adm-alert-ignore" data-field="' + admEsc(a.field) + '"' + (a.ignored ? ' checked' : '') + '></td>'
                        + '</tr>';
                }).join('');
            }

            function openAdmAlertFromCell(e, cell) {
                if (e && e.stopPropagation) e.stopPropagation();
                const row = cell.getRow();
                if (!admActiveAlerts(row.getData() || {}).length) return;
                admAlertRow = row;
                admAlertShowError('');
                renderAdmAlertModal();
                const modalEl = document.getElementById('admAlertModal');
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                } else {
                    modalEl.classList.add('show');
                    modalEl.style.display = 'block';
                }
            }

            function admAlertSetIgnored(field, ignored, checkbox) {
                if (!admAlertRow) return;
                const data = admAlertRow.getData() || {};
                const key = String(data.channel_key || data.channel || '').trim();
                if (!key) return;
                admAlertShowError('');
                fetch(admAlertIgnoreUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: admJsonHeaders(),
                    body: JSON.stringify({ channel_key: key, field: field, ignored: ignored }),
                }).then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                .then(function (result) {
                    if (!result.ok || !result.body || Number(result.body.status) !== 200) {
                        if (checkbox) checkbox.checked = !ignored;
                        admAlertShowError((result.body && result.body.message) || 'Could not save.');
                        return;
                    }
                    const list = (Array.isArray(data.alert_ignored) ? data.alert_ignored : []).filter(function (f) { return f !== field; });
                    if (ignored) list.push(field);
                    data.alert_ignored = list;
                    const count = admActiveAlerts(data).length;
                    admAlertRow.update({ alert_ignored: list, alert_count: count });
                    renderAdmAlertModal();
                }).catch(function () {
                    if (checkbox) checkbox.checked = !ignored;
                    admAlertShowError('Could not save.');
                });
            }

            function admAlertAutofix(btn) {
                if (!admAlertRow) return;
                const data = admAlertRow.getData() || {};
                const key = String(data.channel_key || data.channel || '').trim();
                if (!key) return;
                admAlertShowError('');
                btn.disabled = true;
                const oldText = btn.textContent;
                btn.textContent = 'Fixing…';
                fetch(admAlertAutofixUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: admJsonHeaders(),
                    body: JSON.stringify({ channel_key: key }),
                }).then(function (res) { return res.json().then(function (body) { return { ok: res.ok, body: body }; }); })
                .then(function (result) {
                    if (!result.ok || !result.body || Number(result.body.status) !== 200) {
                        btn.disabled = false;
                        btn.textContent = oldText;
                        admAlertShowError((result.body && result.body.message) || 'Autofix failed.');
                        return;
                    }
                    const modalEl = document.getElementById('admAlertModal');
                    if (window.bootstrap && bootstrap.Modal) {
                        const inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst) inst.hide();
                    }
                    showAdmLoading();
                    table.setData(dataUrl, { refresh: 1 });
                }).catch(function () {
                    btn.disabled = false;
                    btn.textContent = oldText;
                    admAlertShowError('Autofix failed.');
                });
            }

            document.getElementById('adm-alert-body').addEventListener('change', function (e) {
                const cb = e.target && e.target.closest ? e.target.closest('.adm-alert-ignore') : null;
                if (!cb) return;
                admAlertSetIgnored(cb.getAttribute('data-field'), cb.checked, cb);
            });
            document.getElementById('adm-alert-body').addEventListener('click', function (e) {
                const btn = e.target && e.target.closest ? e.target.closest('.adm-alert-autofix') : null;
                if (!btn) return;
                admAlertAutofix(btn);
            });

            const admTaskStoreUrl = "{{ route('tasks.store') }}";
            const admAssignorId = {{ (int) (Auth::id() ?? 0) }};
            const admPageLink = @json(url('/advertisement-master'));
            let admTaskRow = {};
            let admTaskUsers = [];

            function admTaskGroupLabel(row) {
                return String((row && row.channel_group) || (row && row.channel) || '').trim();
            }

            function admShowTaskModal() {
                const modalEl = document.getElementById('admTaskModal');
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

            function admHideTaskModal() {
                const modalEl = document.getElementById('admTaskModal');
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

            function admFillTaskAssignees(users) {
                admTaskUsers = Array.isArray(users) ? users : [];
                const list = document.getElementById('adm-task-assignee-list');
                if (!list) return;
                list.innerHTML = admTaskUsers.map(function (u) {
                    const name = String(u.name || '').trim();
                    return name ? '<option value="' + admEsc(name) + '"></option>' : '';
                }).join('');
            }

            function admLoadTaskUsers(cb) {
                if (admTaskUsers.length) {
                    cb(admTaskUsers);
                    return;
                }
                const dataEl = document.getElementById('quick-assignee-users-data');
                if (dataEl) {
                    try {
                        const parsed = JSON.parse(dataEl.textContent || '[]');
                        if (Array.isArray(parsed) && parsed.length) {
                            admFillTaskAssignees(parsed);
                            cb(admTaskUsers);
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
                        admFillTaskAssignees(users);
                        cb(admTaskUsers);
                    })
                    .catch(function () {
                        admFillTaskAssignees([]);
                        cb([]);
                    });
            }

            function admResolveAssigneeId(label) {
                const q = String(label || '').trim().toLowerCase();
                if (!q) return 0;
                const exact = admTaskUsers.find(function (u) {
                    return String(u.name || '').trim().toLowerCase() === q;
                });
                if (exact) return parseInt(exact.id, 10) || 0;
                const partial = admTaskUsers.filter(function (u) {
                    return String(u.name || '').toLowerCase().indexOf(q) !== -1;
                });
                return partial.length === 1 ? (parseInt(partial[0].id, 10) || 0) : 0;
            }

            function openAdmTaskModal(data) {
                admTaskRow = data || {};
                const groupEl = document.getElementById('adm-task-group');
                const titleEl = document.getElementById('adm-task-title');
                const linkEl = document.getElementById('adm-task-page-link');
                const searchEl = document.getElementById('adm-task-assignee-search');
                const idEl = document.getElementById('adm-task-assignee-id');
                const err = document.getElementById('adm-task-error');
                const ok = document.getElementById('adm-task-success');
                if (groupEl) groupEl.value = admTaskGroupLabel(admTaskRow);
                if (titleEl) titleEl.value = '';
                if (linkEl) linkEl.value = '';
                if (searchEl) searchEl.value = '';
                if (idEl) idEl.value = '';
                if (err) { err.textContent = ''; err.classList.add('d-none'); }
                if (ok) { ok.textContent = ''; ok.classList.add('d-none'); }
                admLoadTaskUsers(function () {
                    admShowTaskModal();
                    setTimeout(function () {
                        if (titleEl) titleEl.focus();
                    }, 150);
                });
            }

            function openAdmTaskFromCell(e, cell) {
                if (e && e.stopPropagation) e.stopPropagation();
                openAdmTaskModal(cell.getRow().getData() || {});
            }

            const admTaskAssigneeSearch = document.getElementById('adm-task-assignee-search');
            if (admTaskAssigneeSearch) {
                admTaskAssigneeSearch.addEventListener('input', function () {
                    const idEl = document.getElementById('adm-task-assignee-id');
                    if (idEl) idEl.value = String(admResolveAssigneeId(this.value) || '');
                });
                admTaskAssigneeSearch.addEventListener('change', function () {
                    const idEl = document.getElementById('adm-task-assignee-id');
                    if (idEl) idEl.value = String(admResolveAssigneeId(this.value) || '');
                });
            }

            document.getElementById('adm-task-form').addEventListener('submit', function (e) {
                e.preventDefault();
                const err = document.getElementById('adm-task-error');
                const ok = document.getElementById('adm-task-success');
                const saveBtn = document.getElementById('adm-task-assign');
                const group = String((document.getElementById('adm-task-group') || {}).value || '').trim();
                const title = String((document.getElementById('adm-task-title') || {}).value || '').trim();
                const pageLink = String((document.getElementById('adm-task-page-link') || {}).value || '').trim() || admPageLink;
                const assigneeLabel = String((document.getElementById('adm-task-assignee-search') || {}).value || '').trim();
                const assigneeId = admResolveAssigneeId(assigneeLabel)
                    || parseInt((document.getElementById('adm-task-assignee-id') || {}).value || '0', 10);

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
                if (!admAssignorId) {
                    if (err) { err.textContent = 'You must be signed in to assign a task.'; err.classList.remove('d-none'); }
                    return;
                }
                if (err) { err.textContent = ''; err.classList.add('d-none'); }

                const body = new FormData();
                body.append('title', title);
                body.append('group', group);
                body.append('priority', 'normal');
                body.append('assignor_id', String(admAssignorId));
                body.append('assignee_id', String(assigneeId));
                body.append('etc_minutes', '10');
                body.append('tid', new Date().toISOString().slice(0, 16));
                body.append('l1', pageLink);
                body.append('quick_create_more', '1');

                if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Assigning…'; }
                fetch(admTaskStoreUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': admCsrf ? admCsrf.getAttribute('content') : '',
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
                        setTimeout(admHideTaskModal, 700);
                    })
                    .catch(function (ex) {
                        if (err) { err.textContent = ex.message || 'Could not assign task.'; err.classList.remove('d-none'); }
                    })
                    .finally(function () {
                        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Assign'; }
                    });
            });

            function admInsertCustomRow(payload) {
                const group = payload.channel_group;
                const rows = table.getRows();
                let totalRow = null;
                rows.forEach(function (row) {
                    const d = row.getData() || {};
                    if (String(d.channel_group || '') === group && d.is_sum_row) {
                        totalRow = row;
                    }
                });
                if (totalRow) {
                    table.addRow(payload, true, totalRow);
                    return;
                }
                table.addRow(payload, false);
            }

            document.getElementById('adm-edit-form').addEventListener('submit', function (e) {
                e.preventDefault();
                const key = String(document.getElementById('adm-edit-key').value || '').trim();
                const group = String(document.getElementById('adm-edit-group').value || '').trim();
                let channel = String(document.getElementById('adm-edit-channel').value || '').trim();
                const err = document.getElementById('adm-edit-error');
                const saveBtn = document.getElementById('adm-edit-save');
                const isAdd = !!(admEditRow && admEditRow._is_add);
                if (!group || !channel) {
                    if (err) { err.textContent = 'Channel and Type are required.'; err.classList.remove('d-none'); }
                    return;
                }
                if (admEditRow && admEditRow.is_sum_row && !/\bTotal$/i.test(channel)) {
                    channel = channel + ' Total';
                    document.getElementById('adm-edit-channel').value = channel;
                }
                if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving…'; }
                fetch(admEditSaveUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': admCsrf ? admCsrf.getAttribute('content') : '',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        channel_key: key,
                        group_name: group,
                        channel_name: channel,
                    }),
                })
                    .then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
                    .then(function (res) {
                        if (!res.ok) {
                            throw new Error((res.body && res.body.message) || 'Could not save.');
                        }
                        const savedKey = (res.body && res.body.channel_key) || key;
                        if (isAdd) {
                            admInsertCustomRow({
                                channel_group: group,
                                channel: channel,
                                channel_key: savedKey,
                                is_custom: true,
                                is_sub_row: true,
                                spend: 0,
                                clicks: 0,
                                sold: 0,
                                sales: 0,
                                cvr: 0,
                                acos: 0,
                                tcos: 0,
                                active: 0,
                            });
                        } else {
                            const oldGroup = admEditRow ? String(admEditRow.channel_group || '') : '';
                            const isSum = !!(admEditRow && admEditRow.is_sum_row);
                            table.getRows().forEach(function (row) {
                                const d = row.getData() || {};
                                const rowKey = d.channel_key || d.channel;
                                if (rowKey === key || rowKey === savedKey) {
                                    row.update({ channel: channel, channel_group: group, channel_key: savedKey });
                                } else if (isSum && oldGroup && d.channel_group === oldGroup) {
                                    row.update({ channel_group: group });
                                }
                            });
                        }
                        buildAdmChannelOptions(table.getData());
                        admHideEditModal();
                    })
                    .catch(function (ex) {
                        if (err) { err.textContent = ex.message || 'Could not save.'; err.classList.remove('d-none'); }
                    })
                    .finally(function () {
                        if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save'; }
                    });
            });

            // ── Badge / cell trend chart (same look as /shopify-ads-master) ──
            const historyUrl = "{{ route('advertisement.master.history') }}";
            let admTrendChart  = null;
            let admTrendCache  = null;
            let admTrendMetric = 'spend';
            let admTrendLabel  = 'Spend';
            let admHistoryReq  = 0;

            // Build the channel selector options from the loaded tree (flattened),
            // so every parent + child channel can be lensed in the chart.
            function buildAdmChannelOptions(rows) {
                const sel = document.getElementById('adm-trend-channel');
                if (!sel) return;
                const options = [];
                (rows || []).forEach(function (r) {
                    if (!r) return;
                    const key = r.channel_key || r.channel;
                    const label = r.channel || key;
                    if (key) options.push({ key: key, label: label });
                });
                const current = sel.value;
                sel.innerHTML = '<option value="__total__">All channels</option>'
                    + options.map(function (o) {
                        return '<option value="' + admEsc(o.key) + '" data-alt="' + admEsc(o.label) + '">' + admEsc(o.label) + '</option>';
                    }).join('');
                if (Array.prototype.slice.call(sel.options).some(function (o) { return o.value === current; })) sel.value = current;
            }

            function fmtAdmValue(metric, v) {
                if (v === null || v === undefined || isNaN(v)) return '—';
                if (metric === 'spend' || metric === 'sales' || metric === 'ssales' || metric === 'ad_sales') return '$' + Math.round(v).toLocaleString('en-US');
                if (metric === 'acos' || metric === 'cvr' || metric === 'tcos') return Number(v).toFixed(1) + '%';
                return Math.round(v).toLocaleString('en-US');
            }

            function admSeriesFor(payload, channel, metric) {
                if (!payload) return [];
                return (payload.metrics || {})[metric] || [];
            }

            // Clicking a metric cell opens the chart lensed to that row + metric.
            function admCellChart(e, cell) {
                const metric  = cell.getField();
                const data = cell.getRow().getData() || {};
                const channel = data.channel_key || data.channel || '__total__';
                const labels  = { spend: 'Spend', clicks: 'Clicks', sold: 'Sold', sales: 'Ads Sales', active: 'Active', cvr: 'CVR', acos: 'ACOS', tcos: 'Tcos', missing_ads: 'Missing' };
                openAdmChart(metric, labels[metric] || metric.toUpperCase(), channel);
            }

            function admTcosCellChart(e, cell) {
                const row = cell.getRow().getData() || {};
                if (!row.has_tcos || admIsTypeMetricRow(row)) return;
                admCellChart(e, cell);
            }

            document.querySelectorAll('.adm-badge-link').forEach(function (el) {
                el.addEventListener('click', function () {
                    openAdmChart(this.dataset.metric, this.dataset.label || this.dataset.metric.toUpperCase());
                });
            });
            var admTrendsBtn = document.getElementById('adm-trends');
            if (admTrendsBtn) admTrendsBtn.addEventListener('click', function () {
                openAdmChart('spend', 'Spend');
            });
            var admTrendChannel = document.getElementById('adm-trend-channel');
            if (admTrendChannel) admTrendChannel.addEventListener('change', function () {
                admSetTrendTitle();
                loadAdmHistory();
            });
            var admTrendDays = document.getElementById('adm-trend-days');
            if (admTrendDays) admTrendDays.addEventListener('change', loadAdmHistory);

            // Show/hide the modal — Bootstrap API when available, manual fallback
            // otherwise so it opens even if window.bootstrap isn't ready.
            function admShowModal() {
                const modalEl = document.getElementById('admTrendsModal');
                if (!modalEl) return;
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                } else {
                    modalEl.classList.add('show');
                    modalEl.style.display = 'block';
                    modalEl.removeAttribute('aria-hidden');
                    modalEl.setAttribute('aria-modal', 'true');
                    document.body.classList.add('modal-open');
                    if (!document.getElementById('adm-modal-backdrop')) {
                        const bd = document.createElement('div');
                        bd.id = 'adm-modal-backdrop';
                        bd.className = 'modal-backdrop fade show';
                        document.body.appendChild(bd);
                        bd.addEventListener('click', admHideModal);
                    }
                }
                setTimeout(function () { if (admTrendChart) admTrendChart.resize(); }, 200);
            }

            function admHideModal() {
                const modalEl = document.getElementById('admTrendsModal');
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
                const bd = document.getElementById('adm-modal-backdrop');
                if (bd) bd.remove();
            }

            document.querySelectorAll('#admTrendsModal [data-bs-dismiss="modal"]').forEach(function (btn) {
                btn.addEventListener('click', admHideModal);
            });

            function admClearTrendChart() {
                if (admTrendChart) {
                    admTrendChart.destroy();
                    admTrendChart = null;
                }
                admTrendCache = null;
                const canvas = document.getElementById('adm-trend-canvas');
                const emptyEl = document.getElementById('adm-trend-empty');
                if (canvas) canvas.style.display = 'none';
                if (emptyEl) {
                    emptyEl.textContent = 'Loading…';
                    emptyEl.classList.remove('d-none');
                }
                ['adm-trend-highest', 'adm-trend-median', 'adm-trend-lowest'].forEach(function (id) {
                    const el = document.getElementById(id);
                    if (el) el.textContent = '—';
                });
            }

            function openAdmChart(metric, label, channel) {
                admTrendMetric = metric;
                admTrendLabel  = label;
                const chSel = document.getElementById('adm-trend-channel');
                if (chSel) {
                    const wanted = channel || '__total__';
                    chSel.value = Array.prototype.slice.call(chSel.options).some(function (o) { return o.value === wanted; }) ? wanted : '__total__';
                }
                admSetTrendTitle();
                admClearTrendChart();
                admShowModal();
                loadAdmHistory();
            }

            function admSetTrendTitle() {
                const days = parseInt(document.getElementById('adm-trend-days').value || '30', 10);
                const chSel = document.getElementById('adm-trend-channel');
                const ch = chSel ? chSel.value : '__total__';
                const chTxt = (ch && ch !== '__total__') ? ' · ' + ch : '';
                const titleEl = document.getElementById('adm-trend-title');
                if (titleEl) titleEl.textContent = admTrendLabel + chTxt + ' (Rolling L' + days + ')';
            }

            function loadAdmHistory() {
                const days = parseInt(document.getElementById('adm-trend-days').value || '30', 10);
                const req = ++admHistoryReq;
                admSetTrendTitle();
                admClearTrendChart();
                const chSel = document.getElementById('adm-trend-channel');
                const channel = chSel ? chSel.value : '__total__';
                // Snapshots may be saved under the key (Temu) or the display name (Temu 1).
                const selOpt = chSel && chSel.selectedOptions ? chSel.selectedOptions[0] : null;
                const alt = selOpt ? (selOpt.getAttribute('data-alt') || '') : '';
                fetch(historyUrl + '?days=' + encodeURIComponent(days)
                    + '&channel=' + encodeURIComponent(channel)
                    + '&alt=' + encodeURIComponent(alt)
                    + '&metric=' + encodeURIComponent(admTrendMetric)
                    + '&_=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
                    .then(function (r) { return r.json(); })
                    .then(function (payload) {
                        if (req !== admHistoryReq) return;
                        admTrendCache = payload;
                        renderAdmChart();
                    })
                    .catch(function () {
                        if (req !== admHistoryReq) return;
                        admTrendCache = { labels: [], metrics: {}, channels: {} };
                        renderAdmChart();
                    });
            }

            function renderAdmChart() {
                const canvas  = document.getElementById('adm-trend-canvas');
                const emptyEl = document.getElementById('adm-trend-empty');
                if (!canvas) return;
                const metric  = admTrendMetric;
                const channel = document.getElementById('adm-trend-channel').value;
                const labels  = (admTrendCache && admTrendCache.labels) || [];
                const rawSeries = admSeriesFor(admTrendCache, channel, metric);
                const isMissing = labels.map(function (_, i) {
                    const v = rawSeries[i];
                    return v === null || v === undefined || v === '';
                });
                const values = labels.map(function (_, i) {
                    if (isMissing[i]) return 0;
                    const n = Number(rawSeries[i]);
                    return Number.isFinite(n) ? n : 0;
                });
                const numericValues = values.filter(function (_, i) { return !isMissing[i]; });

                if (admTrendChart) { admTrendChart.destroy(); admTrendChart = null; }
                ['adm-trend-highest', 'adm-trend-median', 'adm-trend-lowest'].forEach(function (id) {
                    const el = document.getElementById(id);
                    if (el) el.textContent = '—';
                });

                if (!labels.length || !numericValues.length) {
                    canvas.style.display = 'none';
                    if (emptyEl) {
                        emptyEl.textContent = 'No history available for this metric in the selected window.';
                        emptyEl.classList.remove('d-none');
                    }
                    return;
                }
                if (typeof Chart === 'undefined') {
                    canvas.style.display = 'none';
                    if (emptyEl) { emptyEl.textContent = 'Chart library failed to load. Check your connection and refresh.'; emptyEl.classList.remove('d-none'); }
                    return;
                }
                canvas.style.display = '';
                if (emptyEl) emptyEl.classList.add('d-none');

                const dataMin = Math.min.apply(null, numericValues);
                const dataMax = Math.max.apply(null, numericValues);
                const sorted  = numericValues.slice().sort(function (a, b) { return a - b; });
                const mid     = Math.floor(sorted.length / 2);
                const median  = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                const range = (dataMax - dataMin) || 1;
                const yPad  = Math.max(range * 0.28, Math.abs(dataMax) * 0.08, range * 0.1);
                const yMin  = Math.max(0, dataMin - range * 0.12);
                const yMax  = dataMax + yPad;

                const refGray = '#6c757d';
                const isInverted = (metric === 'acos' || metric === 'tcos' || metric === 'spend' || metric === 'missing_ads');
                const prevNumeric = function (i) {
                    for (let j = i - 1; j >= 0; j--) {
                        if (!isMissing[j]) return values[j];
                    }
                    return null;
                };
                const dotColors = values.map(function (v, i) {
                    if (isMissing[i]) return refGray;
                    const prev = prevNumeric(i);
                    if (prev === null) return refGray;
                    if (isInverted) {
                        return v < prev ? '#28a745' : v > prev ? '#dc3545' : refGray;
                    }
                    return v > prev ? '#28a745' : v < prev ? '#dc3545' : refGray;
                });

                let maxIdx = 0, minIdx = 0;
                values.forEach(function (v, i) {
                    if (isMissing[i]) return;
                    if (isMissing[maxIdx] || v >= values[maxIdx]) maxIdx = i;
                    if (isMissing[minIdx] || v <= values[minIdx]) minIdx = i;
                });
                const highestEl = document.getElementById('adm-trend-highest');
                const medianEl  = document.getElementById('adm-trend-median');
                const lowestEl  = document.getElementById('adm-trend-lowest');
                if (highestEl) {
                    highestEl.textContent = fmtAdmValue(metric, dataMax);
                    highestEl.style.color = dotColors[maxIdx] || refGray;
                    if (highestEl.previousElementSibling) highestEl.previousElementSibling.style.color = highestEl.style.color;
                }
                if (medianEl) {
                    medianEl.textContent = fmtAdmValue(metric, median);
                    medianEl.style.color = refGray;
                    if (medianEl.previousElementSibling) medianEl.previousElementSibling.style.color = refGray;
                }
                if (lowestEl) {
                    lowestEl.textContent = fmtAdmValue(metric, dataMin);
                    lowestEl.style.color = dotColors[minIdx] || refGray;
                    if (lowestEl.previousElementSibling) lowestEl.previousElementSibling.style.color = lowestEl.style.color;
                }

                const medianLinePlugin = {
                    id: 'medianLine',
                    afterDraw: function (chart) {
                        const yScale = chart.scales.y, xScale = chart.scales.x, ctx = chart.ctx;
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
                const valueLabelsPlugin = {
                    id: 'valueLabels',
                    afterDraw: function (chart) {
                        const dataset = chart.data.datasets[0];
                        const meta = chart.getDatasetMeta(0);
                        const ctx = chart.ctx;
                        const lastIdx = meta.data.length - 1;
                        const anchors = [];
                        ctx.save();
                        ctx.font = 'bold 10px Inter, system-ui, sans-serif';
                        ctx.textAlign = 'left';
                        ctx.textBaseline = 'middle';
                        meta.data.forEach(function (point, i) {
                            if (isMissing[i] || !point || dataset.data[i] === null) return;
                            let offsetY = (i % 2 === 0) ? -12 : -26;
                            if (i === lastIdx) offsetY = (lastIdx % 2 === 0) ? -26 : -12;
                            if (anchors.length) {
                                const prev = anchors[anchors.length - 1];
                                if (Math.abs(point.x - prev.x) < 36 && Math.abs((point.y + offsetY) - prev.y) < 14) {
                                    offsetY = (offsetY === -12) ? -28 : -12;
                                }
                            }
                            anchors.push({ x: point.x, y: point.y + offsetY });
                            ctx.save();
                            ctx.fillStyle = dotColors[i] || refGray;
                            ctx.translate(point.x, point.y + offsetY);
                            ctx.rotate(-Math.PI / 5);
                            ctx.fillText(fmtAdmValue(metric, dataset.data[i]), 2, 0);
                            ctx.restore();
                        });
                        ctx.restore();
                    }
                };

                const plotValues = values.map(function (v, i) { return isMissing[i] ? null : v; });

                admTrendChart = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: admTrendLabel,
                            data: plotValues,
                            backgroundColor: 'rgba(108,117,125,0.08)',
                            borderColor: '#adb5bd',
                            borderWidth: 1.5,
                            fill: true,
                            spanGaps: false, // show days with no saved history as real gaps
                            tension: 0.3,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            pointBackgroundColor: dotColors,
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                        }],
                    },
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
                                    label: function (ctx) {
                                        const parts = ['Value: ' + fmtAdmValue(metric, ctx.raw)];
                                        const idx = ctx.dataIndex;
                                        const prev = prevNumeric(idx);
                                        if (prev !== null) {
                                            const diff = ctx.raw - prev;
                                            const arrow = diff < 0 ? '▼' : (diff > 0 ? '▲' : '▬');
                                            parts.push('vs prev: ' + arrow + ' ' + fmtAdmValue(metric, Math.abs(diff)));
                                        }
                                        return parts;
                                    },
                                },
                            },
                        },
                        scales: {
                            y: {
                                min: yMin,
                                max: yMax,
                                ticks: { font: { size: 9 }, callback: function (v) { return fmtAdmValue(metric, v); } },
                            },
                            x: {
                                ticks: {
                                    maxRotation: 60,
                                    minRotation: 60,
                                    autoSkip: false,
                                    maxTicksLimit: Math.max(labels.length, 31),
                                    font: { size: 8 },
                                },
                            },
                        },
                    },
                    plugins: [medianLinePlugin, valueLabelsPlugin],
                });
            }

            var admTrendsModal = document.getElementById('admTrendsModal');
            if (admTrendsModal) admTrendsModal.addEventListener('shown.bs.modal', function () {
                if (admTrendChart) admTrendChart.resize();
            });
        });
    </script>
@endsection
