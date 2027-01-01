@extends(request()->filled('lmp_sku') ? 'layouts.lmp-only' : 'layouts.vertical', ['title' => request()->filled('lmp_sku') ? 'LMP ' . request('lmp_sku') : 'Amz Analytics', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        /* Compact filter dropdowns — size each to its own content */
        #amazon-filter-bar .form-select {
            width: auto !important;
            max-width: 120px;
            padding-right: 1.2rem !important;
            padding-left: 0.4rem !important;
            background-position: right 0.3rem center !important;
        }

        /* Match ROI% / GPFT% inputs to the S PRC dropdown width */
        #amazon-filter-bar #sprice-filter { width: 78px !important; }

        #amazon-filter-bar #parent-search,
        #amazon-filter-bar #sku-search {
            width: auto !important;
            flex: 1 1 140px;
            min-width: 120px;
            max-width: 200px;
        }
        #amazon-filter-bar .btn-sm {
            padding: 0.2rem 0.4rem;
            font-size: 0.8rem;
        }

        @include('partials.amazon-pef-promo', ['amazonPefPromoPart' => 'css'])
        @include('partials.amazon-basket-promo', ['amazonBasketPromoPart' => 'css'])
        @include('partials.amazon-multi-buy', ['amazonMultiBuyPart' => 'css'])

        /* Uniform body-cell font + fixed row height (prevents tall/short rows from wrap) */
        #amazon-table .tabulator-row {
            height: 36px !important;
            max-height: 36px !important;
            min-height: 36px !important;
        }
        #amazon-table .tabulator-row .tabulator-cell {
            font-size: 13px !important;
            line-height: 1.2 !important;
            height: 36px !important;
            max-height: 36px !important;
            padding-top: 2px !important;
            padding-bottom: 2px !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            vertical-align: middle !important;
        }
        #amazon-table .tabulator-row .tabulator-cell[tabulator-field="price"] {
            font-weight: 700 !important;
        }
        #amazon-table .tabulator-row .tabulator-cell span,
        #amazon-table .tabulator-row .tabulator-cell a,
        #amazon-table .tabulator-row .tabulator-cell div,
        #amazon-table .tabulator-row .tabulator-cell button,
        #amazon-table .tabulator-row .tabulator-cell label,
        #amazon-table .tabulator-row .tabulator-cell input:not([type="checkbox"]):not([type="radio"]),
        #amazon-table .tabulator-row .tabulator-cell select,
        #amazon-table .tabulator-row .tabulator-cell i {
            font-size: 13px !important;
        }
        #amazon-table .tabulator-row .tabulator-cell img.hover-thumb {
            width: 28px !important;
            height: 28px !important;
            max-width: 28px !important;
            max-height: 28px !important;
            object-fit: cover !important;
            display: block !important;
            flex-shrink: 0 !important;
        }
        #amazon-table .tabulator-row .tabulator-cell > div {
            flex-wrap: nowrap !important;
            max-width: 100%;
            overflow: hidden;
        }

        /* Only the table body should scroll. Sticky header + Mac scrollbar gutter
           + virtual rows must not snap scroll back when columns stretch. */
        #amazon-table-wrapper {
            min-height: 0;
            min-width: 0;
            overflow: hidden;
        }
        #amazon-table {
            height: 100% !important;
            min-height: 0 !important;
            overflow: hidden;
        }
        #amazon-table.tabulator .tabulator-header {
            position: relative !important;
            top: auto !important;
        }
        #amazon-table .tabulator-tableholder {
            overflow: auto !important;
            overflow-anchor: none;
            scrollbar-gutter: stable;
        }
        #amazon-table .tabulator-row .tabulator-cell.tabulator-frozen {
            height: 36px !important;
            max-height: 36px !important;
            min-height: 36px !important;
        }

        /* Give room between items without inflating control height */
        #amazon-filter-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem !important; overflow: visible; }
        #amazon-filter-bar .form-select,
        #amazon-filter-bar .form-control { height: 31px; font-size: 12px; }
        #amazon-filter-bar #selected-rows-count { font-size: 12px !important; padding: .25rem .4rem !important; }
        /* Dashboard-standard KPI dots: green = up, red = down, gray = same / no prior */
        #summary-stats .summary-trend-dot {
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            margin-right: 0.22rem;
            margin-left: 0;
            flex-shrink: 0;
            cursor: pointer;
            vertical-align: 0.08em;
            box-shadow: 0 0 0 1px rgba(255,255,255,0.85);
            position: relative;
            z-index: 2;
        }
        #summary-stats .summary-trend-dot:hover {
            transform: scale(1.25);
            box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.25);
        }
        #summary-stats .summary-trend-dot.up { background: #22c55e; }
        #summary-stats .summary-trend-dot.down { background: #ef4444; }
        #summary-stats .summary-trend-dot.flat,
        #summary-stats .summary-trend-dot.none { background: #9ca3af; }

        #summary-stats.amz-sum-grid {
            order: -1;
            flex: 0 0 100%;
            min-width: 0;
        }
        #summary-stats .summary-trend-dot { margin: 0 2px 0 0; }
        #summary-stats #amazon-y-utilized-badge,
        #summary-stats #total-sales-amt-badge,
        #summary-stats #amazon-ad-sales-badge { grid-column: 1 / -1; }
        #summary-stats #amazon-ad-sales-badge { grid-row: 1; }
        /* Give projected sales room for its comparison percentage. */
        #summary-stats .amz-sum-block--projected .analytics-card__badges { grid-template-columns: repeat(6, minmax(0, 1fr)); }
        #summary-stats .amz-sum-block--projected .analytics-card__badges > .badge { grid-column: span 2; }
        #summary-stats #amazon-p-sales-badge { grid-column: span 4; }
        #summary-stats #amazon-p-acos-badge,
        #summary-stats #amazon-p-ads-badge,
        #summary-stats #amazon-p-views-badge,
        #summary-stats #amazon-p-cvr-badge { grid-column: span 3; }
        /* Column visibility — 4 groups (Basic / Price / Ads / Other) */
        /* Full width panel pinned to the top of the page (Popper's own positioning is overridden). */
        #column-dropdown-menu.show {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            inset: 0 0 auto 0 !important;
            transform: none !important;
            width: 100vw;
            min-width: 100vw;
            max-width: 100vw;
            max-height: 85vh;
            margin: 0 !important;
            border-radius: 0 0 8px 8px;
            z-index: 2000;
            overflow-y: auto;
            padding: 0.6rem 1rem 0.75rem;
            box-shadow: 0 6px 24px rgba(0, 0, 0, 0.25);
        }
        #column-dropdown-menu > li.col-vis-full {
            list-style: none;
        }
        #column-dropdown-menu .col-vis-groups {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
            gap: 10px;
            list-style: none;
            margin: 0;
            padding: 0;
        }
        #column-dropdown-menu .col-vis-group {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 6px;
            min-height: 120px;
            display: flex;
            flex-direction: column;
        }
        #column-dropdown-menu .col-vis-toolbar { display: flex; gap: 6px; align-items: center; margin-bottom: 8px; flex-wrap: wrap; }
        #column-dropdown-menu .col-vis-toolbar .col-vis-search { flex: 1 1 200px; }
        #column-dropdown-menu .col-vis-toolbar .col-vis-newname { flex: 0 1 170px; }
        #column-dropdown-menu .col-vis-group-custom { background: #f3f0ff; border-color: #d9d0f5; }
        #column-dropdown-menu .col-vis-group-tools { display: flex; gap: 4px; margin-bottom: 6px; }
        #column-dropdown-menu .col-vis-group-tools .col-vis-group-search { flex: 1 1 auto; min-width: 0; font-size: 0.72rem; }
        #column-dropdown-menu .col-vis-group-tools .btn { padding: 0 6px; line-height: 1.6; font-size: 0.7rem; }
        #column-dropdown-menu .col-vis-group-results { border: 1px solid #d9d0f5; border-radius: 4px; background: #fff; margin-bottom: 6px; max-height: 150px; overflow-y: auto; }
        #column-dropdown-menu .col-vis-result { display: flex; align-items: center; gap: 6px; width: 100%; margin: 0; padding: 3px 6px; font-size: 0.78rem; cursor: pointer; }
        #column-dropdown-menu .col-vis-result span { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #column-dropdown-menu .col-vis-result input { margin: 0; flex-shrink: 0; }
        #column-dropdown-menu .col-vis-result-foot { position: sticky; bottom: 0; display: flex; justify-content: space-between; align-items: center; gap: 6px; padding: 4px 6px; background: #f8f9fa; border-top: 1px solid #e9ecef; }
        #column-dropdown-menu .col-vis-result-all { display: flex; align-items: center; gap: 4px; margin: 0; font-size: 0.75rem; cursor: pointer; }
        #column-dropdown-menu .col-vis-result-foot .btn { padding: 0 8px; font-size: 0.72rem; }
        #column-dropdown-menu .col-vis-result:hover { background: #eef5ff; }
        #column-dropdown-menu .col-vis-result small { color: #868e96; white-space: nowrap; }
        #column-dropdown-menu .col-vis-noresult { padding: 4px 6px; font-size: 0.75rem; color: #868e96; }
        #column-dropdown-menu .col-vis-group.col-vis-drop-over {
            border-color: #0d6efd;
            background: #eef5ff;
            box-shadow: inset 0 0 0 1px rgba(13, 110, 253, 0.25);
        }
        #column-dropdown-menu .col-vis-group-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #495057;
            margin: 0 0 6px;
            padding: 2px 4px;
            border-bottom: 1px solid #dee2e6;
            user-select: none;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-title input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-list {
            flex: 1;
            min-height: 60px;
            max-height: 320px;
            overflow-y: auto;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        #column-dropdown-menu .col-vis-item {
            list-style: none;
            margin: 0;
            padding: 0;
            border-radius: 4px;
            cursor: grab;
        }
        #column-dropdown-menu .col-vis-item:active { cursor: grabbing; }
        #column-dropdown-menu .col-vis-item { display: flex; align-items: center; }
        #column-dropdown-menu .col-vis-item > label { flex: 1 1 auto; min-width: 0; }
        #column-dropdown-menu .col-vis-item.col-vis-selected { background: #dbe7ff; border-radius: 4px; box-shadow: inset 0 0 0 1px #6ea8fe; }
        #column-dropdown-menu .col-vis-group.col-vis-active { box-shadow: 0 0 0 2px #6f42c1; }
        #column-dropdown-menu .col-vis-item.col-vis-drop-before { box-shadow: inset 0 2px 0 0 #0d6efd; }
        #column-dropdown-menu .col-vis-item.col-vis-drop-after { box-shadow: inset 0 -2px 0 0 #0d6efd; }
        #column-dropdown-menu .col-vis-hint { font-size: 0.72rem; margin: -2px 0 8px; }
        #column-dropdown-menu .col-vis-status { color: #198754; font-weight: 600; }
        #column-dropdown-menu .col-vis-item-x { flex: 0 0 auto; border: 0; background: none; color: #dc3545; font-size: 1rem; line-height: 1; padding: 0 6px; cursor: pointer; opacity: 0.55; }
        #column-dropdown-menu .col-vis-item-x:hover { opacity: 1; background: rgba(220, 53, 69, 0.1); border-radius: 3px; }
        #column-dropdown-menu .col-vis-item.col-vis-dragging { opacity: 0.55; }
        #column-dropdown-menu .col-vis-item > label {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 3px 5px;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin: 0;
            font-size: 0.8rem;
            user-select: none;
        }
        #column-dropdown-menu .col-vis-item > label input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            width: 14px;
            height: 14px;
        }
        #column-dropdown-menu .col-vis-item > label:hover {
            background: rgba(0, 0, 0, 0.04);
            border-radius: 3px;
        }
        @media (max-width: 768px) {
            #column-dropdown-menu .col-vis-groups {
                grid-template-columns: repeat(2, minmax(140px, 1fr));
            }
        }

        /* Image column hover preview — 0.4× natural size */
        #image-hover-preview {
            transition: opacity 0.2s ease;
            pointer-events: auto;
            z-index: 10050;
            max-width: min(40vw, 420px);
            max-height: min(40vh, 420px);
            overflow: hidden;
        }
        #image-hover-preview img {
            display: block;
            width: auto;
            height: auto;
            max-width: 100%;
            max-height: min(40vh, 420px);
            object-fit: contain;
        }

        /* Sort by clicking the header; keep vertical titles free of carets */
        .tabulator-col .tabulator-col-sorter,
        .tabulator .tabulator-header .tabulator-col .tabulator-col-sorter {
            display: none !important;
            visibility: hidden !important;
            width: 0 !important;
            height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: hidden !important;
        }
        .tabulator-col .tabulator-col-sorter-element,
        .tabulator-col .tabulator-arrow {
            display: none !important;
        }
        /* Drag to reorder columns (shared for all users) */
        #amazon-table .tabulator-col {
            cursor: grab;
        }
        #amazon-table .tabulator-col.tabulator-moving {
            cursor: grabbing;
            opacity: 0.85;
        }

        .parent-row {
            background-color: #fffef2 !important;
            font-weight: bold !important;
        }

        .tabulator-row.parent-row {
            background-color: #fffef2 !important;
            font-weight: bold !important;
            height: 36px !important;
            max-height: 36px !important;
            min-height: 36px !important;
        }

        /* Parent row cells: same fixed height as child rows */
        .tabulator-row.parent-row .tabulator-cell {
            height: 36px !important;
            max-height: 36px !important;
            min-height: 36px !important;
            padding-top: 2px !important;
            padding-bottom: 2px !important;
            overflow: hidden !important;
            vertical-align: middle !important;
        }

        /* Play / Pause parent navigation (same as product-master / eBay) */
        .time-navigation-group {
            margin-left: 0;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            border-radius: 50px;
            overflow: hidden;
            padding: 2px;
            background: #f8f9fa;
            display: inline-flex;
            align-items: center;
        }
        .time-navigation-group button {
            padding: 0;
            border-radius: 50% !important;
            width: 31px;
            height: 31px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 3px;
            transition: all 0.2s ease;
            border: 1px solid #dee2e6;
            background: white;
            cursor: pointer;
        }
        .time-navigation-group button:hover {
            background-color: #f1f3f5 !important;
            transform: scale(1.05);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .time-navigation-group button:active { transform: scale(0.95); }
        .time-navigation-group button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none !important;
        }
        .time-navigation-group button i { font-size: 1.1rem; transition: transform 0.2s ease; }
        #play-auto { color: #28a745; }
        #play-auto:hover { background-color: #28a745 !important; color: white !important; }
        #play-pause { color: #ffc107; display: none; }
        #play-pause:hover { background-color: #ffc107 !important; color: white !important; }
        #play-backward, #play-forward { color: #007bff; }
        #play-backward:hover, #play-forward:hover { background-color: #007bff !important; color: white !important; }
        .time-navigation-group button:focus { outline: none; box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.25); }

        /* Vertical column headers (0.8× of prior 80px) */
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
        }
        
        /* Keep checkbox column header upright (not rotated) */
        .tabulator .tabulator-header .tabulator-col[tabulator-field="row_select"] .tabulator-col-content .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            height: auto !important;
        }
        
        .tabulator .tabulator-header .tabulator-col[tabulator-field="row_select"] .tabulator-col-content .tabulator-col-title input {
            transform: none !important;
        }
        
        .tabulator .tabulator-header .tabulator-col {
            height: 64px !important;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        /* Hide built-in pagination counter (moved above table) */
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page-counter {
            display: none !important;
        }

        /* Style pagination buttons - bigger and modern */
        .tabulator .tabulator-footer {
            background: #f8fafc !important;
            border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            font-size: 14px !important;
            font-weight: 500 !important;
            min-width: 36px !important;
            height: 36px !important;
            line-height: 36px !important;
            padding: 0 10px !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            background: #fff !important;
            color: #475569 !important;
            cursor: pointer;
            transition: all 0.15s ease !important;
            text-align: center !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #1e293b !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important;
            border-color: #4361ee !important;
            color: #fff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67,97,238,0.3) !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page[disabled] {
            opacity: 0.4 !important;
            cursor: not-allowed !important;
        }

        .tabulator .tabulator-cell.linked-sku-col .linked-sku-badge:hover {
            background-color: #cffafe !important;
        }

        .linked-sku-badge-wrap {
            display: inline-flex;
            align-items: center;
            gap: 2px;
        }

        .linked-sku-badge-wrap .sku-link-lmp-remove {
            font-size: 0.55rem;
            opacity: 0.65;
            padding: 0;
            margin-left: 2px;
        }

        .linked-sku-badge-wrap .sku-link-lmp-remove:hover {
            opacity: 1;
        }

        .sku-link-lmp-suggestion-item {
            cursor: pointer;
        }

        .sku-link-lmp-suggestion-item .form-check-input {
            pointer-events: none;
        }

        .sku-link-lmp-selected-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            font-size: 12px;
        }

        .sku-link-lmp-selected-chip button {
            border: 0;
            background: transparent;
            padding: 0;
            line-height: 1;
            font-size: 14px;
            color: #64748b;
        }

        /* Metric history modals — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #skuMetricsModal.modal,
        #amzMetricChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #skuMetricsModal .modal-dialog,
        #amzMetricChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        /* The history chart can open on top of the CVR Price Rule modal (history dots in its SKUs column). */
        #amzMetricChartModal.modal { z-index: 10800; }
        #skuMetricsModal .modal-content,
        #amzMetricChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }

        /* LMP ignore: dim ignored competitors; they don't count toward L1 */
        #lmpModal tr.lmp-ignored-row {
            opacity: 0.75;
            background: #f1f3f5 !important;
        }
        /* Larger, bolder competitor table text for readability */
        #lmpModal #lmpDataList table {
            font-size: 15px;
        }
        #lmpModal #lmpDataList tbody td {
            font-size: 15px;
            font-weight: 700;
            vertical-align: middle;
        }
        #lmpModal #lmpDataList tbody td span,
        #lmpModal #lmpDataList tbody td strong,
        #lmpModal #lmpDataList tbody td .badge {
            font-size: 15px !important;
            font-weight: 700 !important;
        }
        #lmpModal #lmpDataList tbody td small {
            font-size: 12px !important;
            font-weight: 600 !important;
        }
        #lmpModal #lmpDataList tbody td .badge {
            padding: 0.4em 0.6em;
        }
        #lmpModal #lmpDataList thead th {
            font-size: 14px;
            font-weight: 700;
        }
        #lmpModal #lmpDataList thead th small {
            font-size: 12px;
        }
        #lmpModal tr.lmp-ignored-row td {
            text-decoration: line-through;
            text-decoration-color: #adb5bd;
        }
        #lmpModal tr.lmp-ignored-row td.lmp-ignore-cell,
        #lmpModal tr.lmp-ignored-row td:last-child,
        #lmpModal tr.lmp-ignored-row .lmp-ignore-cb {
            text-decoration: none;
        }
        #lmpModal .lmp-ignore-cb {
            cursor: pointer;
            width: 1.1em;
            height: 1.1em;
        }
        #lmpModal tr.lmp-lowest-row,
        #lmpModal tr.lmp-lowest-row:hover,
        #lmpModal tr.lmp-lowest-row > td {
            background: #fff8c5 !important;
        }
        #lmpModal tr.lmp-own-row > td {
            background: #fef08a !important;
        }
        #lmpModal #lmpDataList thead th {
            background: #334155 !important;
            color: #fff !important;
            border-color: #475569 !important;
            font-weight: 700;
        }
        #lmpModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0;
            padding: 0 !important;
            align-items: flex-start !important;
        }
        #lmpModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0 !important;
            height: auto !important;
            transform: none !important;
        }
        #lmpModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
            height: auto !important;
        }
        #lmpModal #lmpDataList .table-responsive {
            overflow-x: auto;
        }
        #lmpModal #lmpDataList th.lmp-serp-col,
        #lmpModal #lmpDataList td.lmp-serp-col {
            background: #f6fbff;
            width: 160px;
            min-width: 140px;
            max-width: 160px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: middle;
        }
        #lmpModal #lmpDataList td.lmp-serp-col span,
        #lmpModal #lmpDataList th.lmp-serp-col .lmp-serp-head {
            display: block;
            width: 148px;
            max-width: 148px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        #lmpModal #lmpDataList td.lmp-serp-col span {
            font-size: 12px !important;
            font-weight: 600 !important;
        }
        #lmpSerpHoverTip {
            position: fixed;
            z-index: 2000;
            display: none;
            max-width: min(640px, calc(100vw - 24px));
            max-height: min(420px, calc(100vh - 24px));
            overflow: auto;
            padding: 8px 10px;
            border-radius: 6px;
            background: #0f172a;
            color: #f8fafc;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
            white-space: pre-wrap;
            word-break: break-word;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.28);
            pointer-events: auto;
        }
        #lmpModal .lmp-text-cell {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            max-width: 220px;
            text-align: left;
        }
        #lmpModal .lmp-text-cell .lmp-text-value {
            display: inline-block;
            max-width: 190px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 13px !important;
            font-weight: 700 !important;
        }
        #lmpModal #lmpDataList table {
            width: 100%;
            table-layout: auto;
        }
        #lmpModal #lmpDataList .lmp-col-hidden {
            display: none !important;
        }
        #lmpColumnPicker {
            position: relative;
            margin-left: auto;
        }
        #lmpColumnPickerPanel {
            display: none;
            position: absolute;
            z-index: 30;
            top: calc(100% + 4px);
            right: 0;
            width: min(520px, calc(100vw - 32px));
            max-height: 360px;
            overflow: auto;
            padding: 8px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.16);
        }
        #lmpColumnPickerPanel.is-open {
            display: block;
        }
        #lmpColumnChecks {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2px 10px;
        }
        #lmpColumnChecks label {
            display: flex;
            align-items: center;
            gap: 6px;
            margin: 0;
            font-size: 12px;
            font-weight: 600;
            color: #1e293b;
            cursor: pointer;
        }
        #lmpColumnChecks label.is-serp {
            grid-column: 1 / -1;
            font-weight: 500;
        }
        #lmpColumnChecks .lmp-col-group {
            grid-column: 1 / -1;
            margin-top: 6px;
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            text-transform: uppercase;
        }
        #lmpModal .lmp-text-preview-btn {
            flex-shrink: 0;
            color: #0d6efd;
            line-height: 1;
            padding: 0 2px;
            border: 0;
            background: none;
            cursor: pointer;
            font-size: 14px;
        }
        #lmpModal .lmp-text-preview-btn:hover { color: #0a58ca; }
        #lmpModal .lmp-asin-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            color: #0d6efd;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            white-space: nowrap;
            min-width: 16px;
            min-height: 16px;
        }
        #lmpModal .lmp-asin-link:hover {
            color: #0a58ca;
            text-decoration: none;
        }
        #lmpModal .lmp-asin-text {
            display: none;
        }
        #lmpModal .lmp-asin-link:hover .lmp-asin-text {
            display: inline;
            text-decoration: underline;
        }
        #lmpModal .lmp-asin-hover-dot,
        #lmpModal .lmp-qty-stock-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: #22c55e;
            box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.28);
            flex: 0 0 auto;
            cursor: pointer;
        }
        #lmpModal .lmp-qty-stock-hover {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            cursor: default;
        }
        #lmpModal .lmp-qty-stock-text {
            display: none;
            color: #15803d;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }
        #lmpModal .lmp-qty-stock-hover:hover .lmp-qty-stock-text {
            display: inline;
        }
        #lmpModal #lmpDataList thead th.lmp-sortable {
            cursor: pointer;
            user-select: none;
            white-space: nowrap;
        }
        #lmpModal #lmpDataList thead th.lmp-sortable::after {
            content: '\2195';
            opacity: 0.45;
            font-size: 11px;
            margin-left: 3px;
        }
        #lmpModal #lmpDataList thead th.lmp-sortable.is-asc::after {
            content: '\2191';
            opacity: 1;
        }
        #lmpModal #lmpDataList thead th.lmp-sortable.is-desc::after {
            content: '\2193';
            opacity: 1;
        }
        .lmp-text-preview-overlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 2000;
            align-items: center;
            justify-content: center;
            background: rgba(15, 23, 42, 0.45);
            padding: 1.5rem;
        }
        .lmp-text-preview-overlay.is-open { display: flex; }
        .lmp-text-preview-card {
            width: min(640px, 100%);
            max-height: 80vh;
            overflow: auto;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 18px 50px rgba(0,0,0,.28);
        }
        .lmp-text-preview-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px;
            background: #334155;
            color: #fff;
            border-radius: 10px 10px 0 0;
        }
        .lmp-text-preview-body {
            padding: 16px 18px 18px;
            font-size: 14px;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
        }
        /* The LMP view hides Bootstrap's backdrop, so this modal dims the page itself. */
        #addCompModal {
            z-index: 1065;
            background: rgba(15, 23, 42, 0.5);
        }
        /* Show the whole competitor photo: overrides the site-wide 32px cropped thumbnail. */
        #lmpDataList table td img.lmp-thumb {
            width: 56px !important;
            height: 56px !important;
            max-width: 56px !important;
            max-height: 56px !important;
            object-fit: contain !important;
        }
    </style>
@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Amz Analytics',
        'sub_title' => 'Amz Analytics',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2 d-flex flex-column">
                
                <div class="d-flex align-items-center flex-wrap gap-2" id="amazon-filter-bar">
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Search Parent...">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="Search SKU...">

                    <select id="inventory-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">INV</option>
                        <option value="zero">Zero </option>
                        <option value="more" selected>More</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by A L30 sold quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="gpft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">GPFT%</option>
                        <option value="lt-20">≤ 20%</option>
                        <option value="20-30">20–30%</option>
                        <option value="30-43">30–43%</option>
                        <option value="gt-43">≥ 43%</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by CVR% slab band">
                        <option value="all">CVR%</option>
                        <option value="zero">0%</option>
                        <option value="yellow">0.01–3.5%</option>
                        <option value="blue">3.51–7%</option>
                        <option value="green">7.01–13%</option>
                        <option value="pink">&gt;13.01%</option>
                    </select>

                    <select id="roi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">GROI%</option>
                        <option value="lt-60">&lt; 60%</option>
                        <option value="60-90">60–90%</option>
                        <option value="90-150">90–150%</option>
                        <option value="gte-150">≥ 150%</option>
                    </select>

                    <select id="nroi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by NROI% band (same bands as the NROI% colours)">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>

                    <select id="npft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by NPFT% band (same bands as the NPFT% colours)">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>

                    <select id="diff-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">Diff%</option>
                        <option value="lt80">&lt; 80%</option>
                        <option value="80-100">80–100%</option>
                        <option value="gt100">&gt; 100%</option>
                    </select>

                    <select id="al30-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="A L30 arrow: Up = A L30 &gt; AL60 Sold, Down = A L30 &lt; AL60 Sold, Equal = same">
                        <option value="all" selected>A L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="pal30-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="PAL30 arrow: Up = PAL30 &gt; A L30, Down = PAL30 &lt; A L30, Equal = same">
                        <option value="all" selected>PAL30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>

                    <select id="cvr-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="CVR L30 vs prior period L31–L60 (CVR L60)">
                        <option value="all">CVR trend</option>
                        <option value="down">Down</option>
                        <option value="up">Up</option>
                        <option value="same">Same</option>
                    </select>

                    <select id="cvr-delta-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="CVR L30 vs LT O CVR (±20%)">
                        <option value="all">CVR Δ</option>
                        <option value="up">&#8593; Up</option>
                        <option value="same">-- Within target</option>
                        <option value="down">&#8595; Down</option>
                    </select>

                    <select id="dil-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;">
                        <option value="all">DIL%</option>
                        <option value="d0_10">0-10%</option>
                        <option value="d10_25">10-25%</option>
                        <option value="green">Green 25-50%</option>
                        <option value="d50_100">50-100%</option>
                        <option value="d100plus">&gt;100%</option>
                    </select>

                    <select id="rating-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;"
                        title="Filter by Reviews column (Amz avg rating)">
                        <option value="all">Reviews</option>
                        <option value="red">Red &lt;3</option>
                        <option value="yellow">Yellow 3-3.5</option>
                        <option value="blue">Blue 3.51-3.99</option>
                        <option value="green">Green 4-4.5</option>
                        <option value="pink">Pink &gt;4.5</option>
                    </select>

                    <select id="parent-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">All Rows</option>
                        <option value="parents">Parents</option>
                        {{-- Default: SKUs (parent-only default is eBay 2 / eBay 3 only) --}}
                        <option value="skus" selected>SKUs</option>
                    </select>

                    <select id="status-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">Status</option>
                        <option value="not-pushed">Not Pushed</option>
                        <option value="pushed">Pushed</option>
                        <option value="applied">Applied</option>
                        <option value="error">Error</option>
                    </select>

                    <select id="sprice-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">S PRC</option>
                        <option value="blank">Blank S PRC only</option>
                    </select>

                    @include('partials.amazon-pef-promo', ['amazonPefPromoPart' => 'buttons'])
                    @include('partials.amazon-cvr-price-rule', ['amazonCvrRulePart' => 'buttons'])
                    @include('partials.amazon-decrease-rule', ['amazonDecRulePart' => 'buttons', 'amzRuleMode' => 'dec'])
                    @include('partials.amazon-decrease-rule', ['amazonDecRulePart' => 'buttons', 'amzRuleMode' => 'inc'])
                    @include('partials.amazon-basket-promo', ['amazonBasketPromoPart' => 'buttons'])
                    @include('partials.amazon-multi-buy', ['amazonMultiBuyPart' => 'buttons'])

                    <!-- Selected Rows Count -->
                    <span class="badge bg-primary" id="selected-rows-count" style="display: none;">
                        0 selected
                    </span>
                    <button class="btn btn-sm btn-outline-secondary" id="clear-selection-btn" style="display: none;" title="Clear Selection" aria-label="Clear Selection">
                        <i class="fas fa-times"></i>
                    </button>

                    <!-- Bulk Actions Dropdown -->
                    <div class="dropdown d-inline-block" id="bulk-actions-container" style="display: none;">
                        <button class="btn btn-sm btn-warning dropdown-toggle" type="button"
                            id="bulkActionsDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Bulk Actions">
                            <i class="fas fa-upload"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="bulkActionsDropdown" style="min-width: 250px;">
                            <li><a class="dropdown-item bulk-action-item" href="#" data-action="NRA">Mark as NRA</a></li>
                            <li><a class="dropdown-item bulk-action-item" href="#" data-action="RA">Mark as RA</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li class="px-3 py-2">
                                <div style="font-weight: 600; margin-bottom: 8px; color: #495057;">
                                    <i class="fas fa-upload"></i> Bulk Push Prices
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input bulk-push-checkbox" type="checkbox" value="amazon" id="bulkPushAmazon" checked>
                                    <label class="form-check-label" for="bulkPushAmazon" style="color: #FF9900; font-weight: 500;">
                                        Amz
                                    </label>
                                </div>
                                <button class="btn btn-sm btn-primary w-100 mt-2" id="executeBulkPush">
                                    <i class="fas fa-paper-plane"></i> Push Selected
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- Column Visibility Dropdown -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Columns">
                            <i class="fas fa-columns"></i>
                        </button>
                        <ul class="dropdown-menu" id="column-dropdown-menu" aria-labelledby="columnVisibilityDropdown">
                            <!-- Populated dynamically: Basic / Price / Ads / Other -->
                        </ul>
                    </div>

                    <div class="btn-group">
                        <button type="button" class="btn btn-sm btn-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Export">
                            <i class="fas fa-file-export"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="{{ url('/amazon-export-pricing-cvr') }}"><i class="fas fa-file-csv text-success"></i> Export</a></li>
                            <li><a class="dropdown-item" href="#" id="section-export-btn"><i class="fas fa-download text-primary"></i> Export view</a></li>
                            <li><a class="dropdown-item" href="#" id="export-lmp-btn"><i class="fas fa-file-export text-warning"></i> Export LMP</a></li>
                            <li><a class="dropdown-item" href="{{ url('/amazon-export-sprice-upload') }}"><i class="fas fa-download text-info"></i> SPRICE N Upload</a></li>
                        </ul>
                    </div>
                    
                    <div class="btn-group">
                        <button type="button" id="price-pct-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="price-pct-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>

                    <button id="clear-sprice-btn" class="btn btn-sm btn-danger"
                        title="Clear SPRICE for selected SKUs (use the left checkbox column)" aria-label="Clear SPRICE">
                        <i class="fas fa-eraser"></i>
                    </button>

                    <div class="btn-group time-navigation-group" role="group" aria-label="Parent navigation">
                        <button type="button" id="play-backward" class="btn btn-light rounded-circle" title="Previous parent">
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-pause" class="btn btn-light rounded-circle" title="Show all products" style="display: none;">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-auto" class="btn btn-light rounded-circle" title="Start parent navigation">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-forward" class="btn btn-light rounded-circle" title="Next parent">
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>

                    <button type="button" id="summary-stats-toggle" class="btn btn-sm btn-outline-secondary"
                        title="Minimize the summary blocks" aria-expanded="true" aria-controls="summary-stats">
                        <i class="fas fa-chevron-up"></i>
                    </button>
                    <script>
                        (function() {
                            var KEY = 'amazon_summary_stats_minimized';
                            function paint(min) {
                                var box = document.getElementById('summary-stats');
                                var btn = document.getElementById('summary-stats-toggle');
                                if (box) box.style.display = min ? 'none' : '';
                                if (!btn) return;
                                btn.setAttribute('aria-expanded', min ? 'false' : 'true');
                                btn.title = min ? 'Show the summary blocks' : 'Minimize the summary blocks';
                                btn.innerHTML = '<i class="fas fa-chevron-' + (min ? 'down' : 'up') + '"></i>';
                            }
                            function isMin() { try { return localStorage.getItem(KEY) === '1'; } catch (e) { return false; } }
                            document.addEventListener('click', function(e) {
                                if (!e.target.closest || !e.target.closest('#summary-stats-toggle')) return;
                                var min = !isMin();
                                try { localStorage.setItem(KEY, min ? '1' : '0'); } catch (err) { /* ignore */ }
                                paint(min);
                            });
                            document.addEventListener('DOMContentLoaded', function() { paint(isMin()); });
                        })();
                    </script>

                <!-- Summary cards -->
                <div id="summary-stats" class="amz-sum-grid">
                    <div id="analytics-cards">
                        <x-analytics-card title="Yesterday">
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_spend" data-live-value="{{ isset($amazonYSpend) && $amazonYSpend !== null ? (float) $amazonYSpend : '' }}" data-format="money" data-invert="1" id="amazon-y-spend-badge" style="background-color: #4c1d95; color: white; font-weight: bold; cursor:pointer;" title="Yesterday Amazon ad spend (L1) from SP+SB campaign reports, same pull as Amazon Ads. Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_spend" title="Rolling history"></span>Y spend: {{ isset($amazonYSpend) && $amazonYSpend !== null ? '$' . number_format((float) $amazonYSpend) : 'N/A' }}</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_acos_pct" data-live-value="{{ isset($amazonYAcosPercent) && $amazonYAcosPercent !== null ? (float) $amazonYAcosPercent : '' }}" data-format="pct" data-invert="1" id="amazon-y-acos-badge" style="background-color: #e11d48; color: white; font-weight: bold; cursor:pointer;" title="Yesterday ACOS = L1 spend ÷ L1 ad sales × 100. 100% when spend is positive and ad sales are 0. Lower is better. Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_acos_pct" title="Rolling history"></span>Y ACOS%: {{ isset($amazonYAcosPercent) && $amazonYAcosPercent !== null ? round((float) $amazonYAcosPercent, 1) . '%' : 'N/A' }}</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_tacos_pct" data-live-value="{{ isset($amazonYTacosPercent) && $amazonYTacosPercent !== null ? (float) $amazonYTacosPercent : '' }}" data-format="pct" data-invert="1" id="amazon-y-tacos-badge" style="background-color: #c2410c; color: white; font-weight: bold; cursor:pointer;" title="Yesterday TACOS% = yesterday ad spend (L1) ÷ yesterday total sales × 100. Total sales (not just ad sales) is the base. Lower is better. Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_tacos_pct" title="Rolling history"></span>Y TACOS%: {{ isset($amazonYTacosPercent) && $amazonYTacosPercent !== null ? round((float) $amazonYTacosPercent, 1) . '%' : 'N/A' }}</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_sales" data-live-value="{{ isset($amazonYSalesTotal) && $amazonYSalesTotal !== null ? (float) $amazonYSalesTotal : '' }}" data-format="money" id="amazon-y-sales-pct-badge" style="background-color: #17a2b8; color: white; font-weight: bold; cursor:pointer;" title="Yesterday's total Amazon sales (Pacific day, product sales tax excluded) — same Y Sales as /amazon/daily-sales.{{ isset($amazonYSalesPercent) && $amazonYSalesPercent !== null ? ' vs L30 daily average: ' . round((float) $amazonYSalesPercent, 1) . '% (positive = yesterday below a typical day).' : '' }} Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_sales" title="Rolling history"></span>Y Sales: {{ isset($amazonYSalesTotal) && $amazonYSalesTotal !== null ? '$' . number_format((float) $amazonYSalesTotal) : 'N/A' }}</span>
                            @php
                                $yCvr = $amazonYCvr ?? [];
                                $yCvrPct = $yCvr['cvr'] ?? null;
                                $yCvrAsOf = (! empty($yCvr['date']) && empty($yCvr['is_yesterday'])) ? \Carbon\Carbon::parse($yCvr['date'])->format('M j') : '';
                                $yCvrTip = ($yCvrPct === null)
                                    ? 'Y CVR% = yesterday units ÷ yesterday sessions × 100. Amazon sessions settle about 3 days after a day ends and none are saved yet, so there is no value.'
                                    : 'Y CVR% = units ordered ÷ sessions × 100 for one day: ' . number_format((int) ($yCvr['qty'] ?? 0)) . ' units ÷ ' . number_format((int) ($yCvr['views'] ?? 0)) . ' sessions'
                                        . ($yCvrAsOf !== '' ? ' on ' . $yCvrAsOf . '. Amazon sessions settle about 3 days after a day ends, so this is the newest settled day, not yesterday.' : ' (yesterday).');
                            @endphp
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_cvr_pct" data-live-value="{{ $yCvrPct !== null ? (float) $yCvrPct : '' }}" data-format="pct" id="amazon-y-cvr-badge" style="background-color: #059669; color: white; font-weight: bold; cursor:pointer;" title="{{ $yCvrTip }} Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_cvr_pct" title="Rolling history"></span>Y CVR%: {{ $yCvrPct !== null ? number_format((float) $yCvrPct, 1) . '%' : 'N/A' }}</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_bgt" data-live-value="{{ isset($amazonYBgt) && $amazonYBgt !== null ? (float) $amazonYBgt : '' }}" data-format="money" id="amazon-y-bgt-pct-badge" style="background-color: #b45309; color: white; font-weight: bold; cursor:pointer;" title="Current daily budget of ENABLED SP+SB campaigns (latest L1 row) — same as Y BGT on /amazon-ads/all.{{ isset($amazonYBgtPercent) && $amazonYBgtPercent !== null ? ' That is ' . round((float) $amazonYBgtPercent, 1) . '% of a typical day\'s sales (L30 sales / 30).' : '' }} Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_bgt" title="Rolling history"></span>Y bgt: {{ isset($amazonYBgt) && $amazonYBgt !== null ? '$' . number_format((float) $amazonYBgt) : 'N/A' }}</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="y_utilized_pct" data-live-value="{{ isset($amazonYUtilizedPercent) && $amazonYUtilizedPercent !== null ? (float) $amazonYUtilizedPercent : '' }}" data-format="pct" id="amazon-y-utilized-badge" style="background-color: #0f766e; color: white; font-weight: bold; cursor:pointer;" title="Yesterday spend (L1) ÷ sum of daily campaign budgets × 100. Same ratio as U1% on Amazon Ads, totaled across SP+SB. Click badge or dot for history."><span class="summary-trend-dot none" data-metric="y_utilized_pct" title="Rolling history"></span>Y utilized %: {{ isset($amazonYUtilizedPercent) && $amazonYUtilizedPercent !== null ? round((float) $amazonYUtilizedPercent, 1) . '%' : 'N/A' }}</span>
                        </x-analytics-card>
                        <x-analytics-card title="L30 · Sales & Profit">
                            <span class="badge bg-success fs-6 p-2 amz-badge-chart d-none" data-metric="total_pft" data-live-value="0" data-format="money" id="total-pft-amt-badge" style="color: black; font-weight: bold; cursor:pointer;" title="View trend" aria-hidden="true"><span class="summary-trend-dot none" data-metric="total_pft" title="Rolling history"></span>PFT: $0.00</span>
                            <span class="badge bg-primary fs-6 p-2 amz-badge-chart" data-metric="total_sales" data-live-value="{{ (float) ($amazonSalesL30 ?? 0) }}" data-format="money" id="total-sales-amt-badge" style="color: black; font-weight: bold; cursor:pointer;" title="30-day sales from real Amz orders (same source as /amazon/daily-sales). Click badge or dot for trend."><span class="summary-trend-dot none" data-metric="total_sales" title="Rolling history"></span>Sales: ${{ number_format((float) ($amazonSalesL30 ?? 0)) }}</span>
                            <span class="badge bg-info fs-6 p-2 amz-badge-chart" data-metric="gpft_pct" data-live-value="{{ (float) ($ordersL30Gpft ?? 0) }}" data-format="pct" id="avg-gpft-badge" style="color: black; font-weight: bold; cursor:pointer;" title="L30 GPFT% = rounded Σ PFT ÷ rounded Σ line sales from real Amz orders — same as /amazon/daily-sales GPFT. PFT = (Sales × 80%) − COGS − COGS Ship. Click for trend."><span class="summary-trend-dot none" data-metric="gpft_pct" title="Rolling history"></span>GPFT: {{ (int) round((float) ($ordersL30Gpft ?? 0)) }}%</span>
                            <span class="badge bg-info fs-6 p-2 amz-badge-chart" data-metric="npft_pct" data-live-value="{{ (float) (($ordersL30Gpft ?? 0) - (float) ($amazonAdsPercent ?? 0)) }}" data-format="pct" id="avg-pft-badge" style="color: black; font-weight: bold; cursor:pointer;" title="NPFT% = GPFT% − Ads%. GPFT from real Amz orders (same as /amazon/daily-sales). Click for trend."><span class="summary-trend-dot none" data-metric="npft_pct" title="Rolling history"></span>NPFT: {{ (int) round((float) ($ordersL30Gpft ?? 0) - (float) ($amazonAdsPercent ?? 0)) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="groi_pct" data-live-value="{{ (float) ($ordersL30Groi ?? 0) }}" data-format="pct" id="groi-percent-badge" style="background-color: #6f42c1; color: white; font-weight: bold; cursor:pointer;" title="L30 GROI% = rounded Σ PFT ÷ rounded Σ COGS from real Amz orders — same as /amazon/daily-sales GROI. Click for trend."><span class="summary-trend-dot none" data-metric="groi_pct" title="Rolling history"></span>GROI: {{ (int) round((float) ($ordersL30Groi ?? 0)) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="nroi_pct" data-live-value="{{ (float) ($ordersL30Nroi ?? 0) }}" data-format="pct" id="nroi-percent-badge" style="background-color: #6f42c1; color: white; font-weight: bold; cursor:pointer;" title="L30 NROI% = (Σ PFT − Ads% × Sales) ÷ Σ COGS. PFT/COGS from real Amz orders (same as /amazon/daily-sales). Click for trend."><span class="summary-trend-dot none" data-metric="nroi_pct" title="Rolling history"></span>NROI: {{ (int) round((float) ($ordersL30Nroi ?? 0)) }}%</span>
                        </x-analytics-card>
                        <x-analytics-card title="L30 · Ads">
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="tcos_pct" data-live-value="{{ $amazonAdsPercent !== null ? round((float) $amazonAdsPercent, 1) : 0 }}" data-format="pct" data-invert="1" id="amazon-ads-badge" style="background-color: #fd7e14; color: white; font-weight: bold; cursor:pointer;" title="Amz Ads% (Total Ad Spend / L30 Sales). Lower is better. Click dot for rolling history."><span class="summary-trend-dot none" data-metric="tcos_pct" title="Rolling history"></span>Ads: {{ $amazonAdsPercent !== null ? round($amazonAdsPercent, 1) . '%' : 'N/A' }}</span>
                            <span class="badge fs-6 p-2" id="amazon-ad-sales-badge" style="background-color: #0d6efd; color: white; font-weight: bold;" title="Amazon ad-attributed sales. Same Ad Sales as All Marketplace Master."><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>Ads sales: {{ $amazonAdSales !== null ? '$' . number_format((float) $amazonAdSales) : 'N/A' }}</span>
                            <span class="badge fs-6 p-2" id="amazon-acos-badge" style="background-color: #dc3545; color: white; font-weight: bold;" title="ACOS% = Ad Spend ÷ Ad Sales × 100. Same ACOS as All Marketplace Master. Lower is better."><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>ACOS: {{ $amazonAcosPercent !== null ? round((float) $amazonAcosPercent, 1) . '%' : 'N/A' }}</span>
                            @php
                                $l30TacosV = (isset($amazonL30Spend) && $amazonL30Spend !== null && (float) ($amazonSalesL30 ?? 0) > 0)
                                    ? round(((float) $amazonL30Spend / (float) $amazonSalesL30) * 100, 1)
                                    : null;
                            @endphp
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="tcos_pct" data-live-value="{{ $l30TacosV ?? 0 }}" data-format="pct" data-invert="1" id="amazon-tacos-badge" style="background-color: #0d9488; color: white; font-weight: bold; cursor:pointer;" title="TACOS% = L30 ad spend ÷ L30 total sales × 100 (total sales, not just ad sales). Lower is better. Click dot for rolling history."><span class="summary-trend-dot none" data-metric="tcos_pct" title="Rolling history"></span>TACOS%: {{ $l30TacosV !== null ? $l30TacosV . '%' : 'N/A' }}</span>
                            <span class="badge fs-6 p-2" id="amazon-l30-spend-badge" style="background-color: #6f42c1; color: white; font-weight: bold;" title="Amazon L30 ad spend. Same Total Ad Spend as All Marketplace Master (the numerator of Ads%)."><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>L30 spend: {{ isset($amazonL30Spend) && $amazonL30Spend !== null ? '$' . number_format((float) $amazonL30Spend) : 'N/A' }}</span>
                        </x-analytics-card>
                        @php
                            $pr = $amazonProjected ?? [];
                            $pSalesV = (float) ($pr['p_sales'] ?? 0);
                            $pVsPct = ((float) ($amazonSalesL30 ?? 0)) > 0
                                ? (($pSalesV - (float) $amazonSalesL30) / (float) $amazonSalesL30) * 100
                                : null;
                        @endphp
                        <x-analytics-card title="Projected" class="amz-sum-block--projected">
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_sales" data-live-value="{{ $pSalesV }}" data-format="money" id="amazon-p-sales-badge" style="background-color: #0d6efd; color: white; font-weight: bold; cursor:pointer;" title="Projected 30-day sales from last-7-day pace: (L7 Sales ÷ 7) × 30, from real Amz orders. % is P-Sales vs L30 Sales. Click badge or dot for trend."><span class="summary-trend-dot none" data-metric="p_sales" title="Rolling history"></span>Sales: ${{ number_format($pSalesV) }}@if($pVsPct !== null)<span class="amz-p-vs" style="margin-left:.3rem;font-size:.75rem;color:{{ abs($pVsPct) < 0.1 ? '#e2e8f0' : ($pVsPct > 0 ? '#86efac' : '#fca5a5') }};">{{ abs($pVsPct) < 0.1 ? '0%' : ($pVsPct > 0 ? '+' : '−') . number_format(abs($pVsPct), 0) . '%' }}</span>@endif</span>
                            <span class="badge bg-info fs-6 p-2 amz-badge-chart" data-metric="p_qty" data-live-value="{{ (float) ($pr['p_qty'] ?? 0) }}" data-format="int" id="amazon-p-qty-badge" style="color: black; font-weight: bold; cursor:pointer;" title="P Qty = L7 units ÷ 7 × 30 (real Amz orders). Click for trend."><span class="summary-trend-dot none" data-metric="p_qty" title="Rolling history"></span>Qty: {{ number_format((float) ($pr['p_qty'] ?? 0)) }}</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_groi_pct" data-live-value="{{ (float) ($pr['p_groi'] ?? 0) }}" data-format="pct" id="amazon-p-groi-badge" style="background-color: #0d6efd; color: white; font-weight: bold; cursor:pointer;" title="P-GROI% = projected PFT ÷ projected COGS. Both scale from L7 (× 30 ÷ 7), so this is L7 PFT ÷ L7 COGS from real Amz orders. Click for trend."><span class="summary-trend-dot none" data-metric="p_groi_pct" title="Rolling history"></span>GROI%: {{ (int) round((float) ($pr['p_groi'] ?? 0)) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_npft" data-live-value="{{ (float) ($pr['p_npft'] ?? 0) }}" data-format="pct" id="amazon-p-npft-badge" style="background-color: #0d6efd; color: white; font-weight: bold; cursor:pointer;" title="Projected NPFT% = L7 GPFT% − P TACOS%. Ad spend is the current L30 spend over P-Sales. Click for trend."><span class="summary-trend-dot none" data-metric="p_npft" title="Rolling history"></span>Npft%: {{ (int) round((float) ($pr['p_npft'] ?? 0)) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_nroi_pct" data-live-value="{{ (float) ($pr['p_nroi'] ?? 0) }}" data-format="pct" id="amazon-p-nroi-badge" style="background-color: #0d6efd; color: white; font-weight: bold; cursor:pointer;" title="P-NROI% = (projected PFT − L30 ad spend) ÷ projected COGS. Click for trend."><span class="summary-trend-dot none" data-metric="p_nroi_pct" title="Rolling history"></span>NROI%: {{ (int) round((float) ($pr['p_nroi'] ?? 0)) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_acos_pct" data-live-value="{{ (float) ($pr['p_acos'] ?? 0) }}" data-format="pct" data-invert="1" id="amazon-p-acos-badge" style="background-color: #e11d48; color: white; font-weight: bold; cursor:pointer;" title="P ACOS% = L30 ad spend ÷ projected ad sales × 100. Projected ad sales = (L7 ad sales ÷ 7) × 30 from the Amazon Ads L7 SP+SB pull. 100% when spend is positive and projected ad sales are 0. Lower is better. Click for trend."><span class="summary-trend-dot none" data-metric="p_acos_pct" title="Rolling history"></span>P ACOS%: {{ number_format((float) ($pr['p_acos'] ?? 0), 1) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_ads_pct" data-live-value="{{ (float) ($pr['p_ads'] ?? 0) }}" data-format="pct" data-invert="1" id="amazon-p-ads-badge" style="background-color: #c2410c; color: white; font-weight: bold; cursor:pointer;" title="P TACOS% = L30 ad spend ÷ P-Sales × 100 (total projected sales, not just ad sales). Lower is better. Click for trend."><span class="summary-trend-dot none" data-metric="p_ads_pct" title="Rolling history"></span>P TACOS%: {{ number_format((float) ($pr['p_ads'] ?? 0), 1) }}%</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="p_views" data-live-value="0" data-format="int" id="amazon-p-views-badge" style="background-color: #0d6efd; color: white; font-weight: bold; cursor:pointer;" title="P Views = Σ Views × (P-Sales ÷ L30 Sales). Same 30-day pace as P-Sales. Click for trend."><span class="summary-trend-dot none" data-metric="p_views" title="Rolling history"></span>Views: 0</span>
                            <span class="badge fs-6 p-2" id="amazon-p-cvr-badge" style="background-color: #0d6efd; color: white; font-weight: bold;" title="P CVR% = P Qty ÷ P Views × 100. Both are on the same 30-day pace (L7 units × 30 ÷ 7, and L30 views scaled by P-Sales ÷ L30 Sales)."><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>CVR%: N/A</span>
                        </x-analytics-card>
                        <x-analytics-card title="L30 · Listing">
                            <span class="badge bg-success fs-6 p-2" id="avg-cvr-badge" style="color: black; font-weight: bold;" title="L30 CVR% = L30 units ÷ L30 sessions (Σ Views of INV &gt; 0 SKUs) × 100."><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>CVR: 0%</span>
                            <span class="badge bg-warning fs-6 p-2 d-none" id="avg-price-badge" style="color: black; font-weight: bold;" aria-hidden="true"><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>Price: $0.00</span>
                            <span class="badge bg-info fs-6 p-2" id="total-views-badge" style="color: black; font-weight: bold;"><span class="summary-trend-dot none" title="No prior-day snapshot yet"></span>Views: 0</span>
                            <span class="badge fs-6 p-2 amz-badge-chart" data-metric="total_l30_orders" data-live-value="{{ (int) ($amazonUnitsSoldL30 ?? 0) }}" id="total-qty-sold-badge" style="background-color: #20c997; color: black; font-weight: bold; cursor:pointer;" title="Total Amz units sold in the last 30 days from real Amz orders (Pacific, through yesterday) — same source as /amazon/daily-sales. Click for trend."><span class="summary-trend-dot none" data-metric="total_l30_orders" title="Rolling history"></span>Qty: {{ number_format((int) ($amazonUnitsSoldL30 ?? 0)) }}</span>
                            @include('partials.analytics-dil-badge', ['dilChannel' => 'amazon'])
                        </x-analytics-card>
                        <x-analytics-card title="Rows & Sold">
                            <span class="badge bg-dark fs-6 p-2" id="rows-count-badge" style="color: white; font-weight: bold;" title="Number of rows currently shown (after filters)">Row: 0</span>
                            <span class="badge bg-success fs-6 p-2 sold-filter-badge amz-hover-chart" data-filter="all" data-metric="sold_count" data-live-value="0" data-source="badge" style="color: black; font-weight: bold; cursor: pointer;" title="Click to filter · Click dot for trend">
                                <span class="summary-trend-dot none" data-metric="sold_count" title="Rolling history"></span>Sold >0: <span id="total-sold-count">0</span>
                            </span>
                            <span class="badge bg-danger fs-6 p-2 sold-filter-badge amz-hover-chart" data-filter="zero" data-metric="zero_sold_count" data-live-value="0" data-invert="1" data-source="badge" style="color: white; font-weight: bold; cursor: pointer;" title="Click to filter · Click dot for trend">
                                <span class="summary-trend-dot none" data-metric="zero_sold_count" title="Rolling history"></span>0 Sold: <span id="zero-sold-count">0</span>
                            </span>
                            <span class="badge fs-6 p-2" id="amazon-coupon-count-badge" style="background-color: #20c997; color: black; font-weight: bold;" title="SKUs with a coupon applied (CPN % above 0)">Coupon: <span id="amazon-coupon-count">0</span></span>
                            @include('partials.amazon-basket-promo', ['amazonBasketPromoPart' => 'badge'])
                        </x-analytics-card>
                        <x-analytics-card title="Price & LMP alerts" wide>
                            <span class="badge fs-6 p-2" id="amazon-blue-triangle-badge"
                                style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                title="Blue alert: INV > 0 and Price ≠ S PRC (needs push). Click to show only those SKUs. Cron and Push on reload skip Price = S PRC.">
                                <i class="fas fa-exclamation-triangle"></i> 0
                            </span>
                            <span class="badge fs-6 p-2" id="amazon-clearance-badge"
                                style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                title="C = Clearance SKUs (Inv days clearance = YES). They are priced from the Clearance SNROI block of Std prc vs dil (target SNROI by Dil). With no target for their Dil, S PRC shows the rule price only and nothing is saved or pushed. Click to show only those SKUs. Click again to clear."
                                aria-label="Clearance SKUs">C 0</span>
                            @include('partials.lmp-missing-badge', ['lmpBadgeId' => 'amazon-lmp-missing-badge', 'lmpChannelKey' => 'amazon'])
                            @include('partials.price-gt-lmp-badge', ['pglBadgeId' => 'amazon-price-gt-lmp-badge', 'pglChannelKey' => 'amazon', 'pglPriceField' => 'price'])
                            @include('partials.price-lt80-lmp-badge', ['pltBadgeId' => 'amazon-price-lt80-lmp-badge', 'pltChannelKey' => 'amazon', 'pltPriceField' => 'price'])
                            <span class="badge fs-6 p-2" id="amazon-price-eq-lmp-badge"
                                style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                title="Price = LMP: SKUs (INV &gt; 0) where our Amz Price equals the landed LMP (L1). Click to filter. Click again to clear."
                                aria-label="Price equals LMP"><i class="fas fa-equals"></i> 0</span>
                            <span class="badge fs-6 p-2" id="amazon-sprice-eq-lmp-badge"
                                style="background-color:#6610f2;color:#fff;font-weight:700;cursor:pointer;"
                                title="S PRC = LMP: SKUs where S PRC equals the landed LMP (L1). Click to filter. Click again to clear."
                                aria-label="S PRC equals LMP">S PRC <i class="fas fa-equals"></i> LMP: 0</span>
                            <x-analytics-push-price prefix="amz" />
                        </x-analytics-card>
                    </div>
                </div>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <!-- Price % input: how much to decrease or increase (shown when Decrease/Increase is active) -->
                <div id="discount-input-container" class="p-2 bg-light border-bottom" style="display: none;">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span id="discount-input-label" class="text-muted fw-bold me-1">By how much:</span>
                        <span id="discount-type-select-wrap">
                        <select id="discount-type-select" class="form-select form-select-sm" style="width: 140px;">
                            <option value="percentage">Percentage (%)</option>
                            <option value="value">Value ($)</option>
                        </select>
                        </span>
                        <input type="number" id="discount-percentage-input" class="form-control form-control-sm" 
                            placeholder="e.g. 10 or 2.50" step="0.1" min="0" 
                            style="width: 140px;" title="Enter % or $ amount to decrease/increase price">
                        <button id="apply-discount-btn" class="btn btn-sm btn-primary">
                            <i class="fas fa-check"></i> Apply
                        </button>
                        <span id="selected-skus-count" class="text-muted ms-2"></span>
                    </div>
                </div>
                <div id="amazon-table-wrapper" style="height: calc(100vh - 150px); display: flex; flex-direction: column;">
                    <!-- Table body (scrollable section) -->
                    <div id="amazon-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scout Modal -->
    <div class="modal fade" id="scoutModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Scout Data for <span id="scoutSku"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="scoutDataList"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Std Prc editor (magnifying glass). Std NROI% and Std NPFT% follow the typed price. -->
    <div class="modal fade" id="stdPrcEditModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 720px;">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title mb-0">Std Price — <span id="stdPrcEditSku"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 align-items-end">
                        <div class="col-4">
                            <label class="form-label mb-1 small fw-bold" for="stdPrcEditInput">Std Prc</label>
                            <input type="number" class="form-control form-control-sm text-end fw-bold" id="stdPrcEditInput"
                                step="0.01" min="0.01" placeholder="0.00" autocomplete="off">
                        </div>
                        <div class="col-4">
                            <div class="form-label mb-1 small fw-bold">Std NROI%</div>
                            <div id="stdPrcEditNroi" class="form-control form-control-sm bg-light fw-bold text-center" title="((Std Prc × 0.70 − ship − LP) / LP) × 100">—</div>
                        </div>
                        <div class="col-4">
                            <div class="form-label mb-1 small fw-bold">Std NPFT%</div>
                            <div id="stdPrcEditNpft" class="form-control form-control-sm bg-light fw-bold text-center" title="((Std Prc × 0.70 − ship − LP) / Std Prc) × 100">—</div>
                        </div>
                    </div>
                    <div class="row g-2 mt-2">
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg GPFT%</div>
                            <div id="stdPrcAvgGpft" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg GPFT% from Pricing Master CVR">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg GROI%</div>
                            <div id="stdPrcAvgGroi" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg GROI% from Pricing Master CVR">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg NPFT%</div>
                            <div id="stdPrcAvgNpft" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg NPFT% from Pricing Master CVR">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg NROI%</div>
                            <div id="stdPrcAvgNroi" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg NROI% from Pricing Master CVR">—</div>
                        </div>
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">OV LMP</div>
                            <div id="stdPrcOvLmp" class="form-control form-control-sm bg-light fw-bold text-center" title="Lowest LMP across Amazon, eBay, Temu, and Google">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg LMP</div>
                            <div id="stdPrcAvgLmp" class="form-control form-control-sm bg-light fw-bold text-center" title="Average LMP across Amazon, eBay, Temu, and Google">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">My LMP</div>
                            <div id="stdPrcMyLmp" class="form-control form-control-sm bg-light fw-bold text-center" title="Manual My LMP">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Diff</div>
                            <div id="stdPrcDiff" class="form-control form-control-sm fw-bold text-center" title="(Avg LMP − Avg Price) / Avg Price">—</div>
                        </div>
                        <div class="col">
                            <div class="form-label mb-1 small fw-bold">Avg Price</div>
                            <div id="stdPrcAvgPrice" class="form-control form-control-sm bg-light fw-bold text-center" title="Avg Price from Pricing Master CVR">—</div>
                        </div>
                    </div>
                    <div class="form-text mt-2">Saves Std Prc for this SKU and its Sku Link LMP siblings. Avg and LMP figures match LMP Overall.</div>
                    <div class="small mt-1" id="stdPrcEditMsg"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" id="stdPrcEditSave">Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal -->
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true" data-skip-lmp-sp="1">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title mb-0">
                        <i class="fa fa-shopping-cart me-1"></i> <span id="lmpSku"></span>
                    </h5>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <button type="button" id="lmpPullApiBtn" class="btn btn-sm btn-light"
                            title="Pull live prices, shipping (delivery), and Rank for this SKU from SerpApi (Amz)">
                            <i class="fas fa-cloud-download-alt"></i> Pull
                        </button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <!-- Add competitor and column picker on one line -->
                    <div class="card mb-2 border-primary">
                        <div class="card-body p-2 d-flex flex-wrap align-items-end gap-2">
                            <button type="button" class="btn btn-sm btn-success text-nowrap" id="openAddCompBtn" title="Add Competitor">
                                <i class="fa fa-plus"></i> Comp
                            </button>
                            <div id="lmpColumnPicker" style="display: none;">
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="lmpColumnPickerBtn" aria-expanded="false" title="Columns" aria-label="Columns">
                                        <i class="fas fa-columns"></i>
                                    </button>
                                    <span class="small text-muted" id="lmpColumnPickerCount"></span>
                                </div>
                                <div id="lmpColumnPickerPanel">
                                    <div class="d-flex gap-2 mb-2 flex-nowrap">
                                        <input type="search" class="form-control form-control-sm" id="lmpColumnSearch" placeholder="Find column">
                                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" id="lmpColumnShowAll">Show all</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" id="lmpColumnHideSerp">Hide SERP</button>
                                    </div>
                                    <div id="lmpColumnChecks"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="lmpSerpHoverTip" role="tooltip"></div>
                    <!-- Competitors List -->
                    <div id="lmpDataList">
                        <div class="text-center py-5">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading competitors...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Competitor modal (opened by "+ Comp" in the LMP view) -->
    <div class="modal fade" id="addCompModal" tabindex="-1" aria-labelledby="addCompModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addCompModalLabel">Add Competitor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="addCompetitorForm">
                    <div class="modal-body">
                        <div class="mb-2">
                            <label class="form-label mb-1 small fw-bold" for="addCompSku">SKU</label>
                            <input type="text" class="form-control" id="addCompSku" readonly>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-7">
                                <label class="form-label mb-1 small fw-bold" for="addCompAsin">ASIN <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="addCompAsin" placeholder="B07ABC123" required>
                            </div>
                            <div class="col-5">
                                <label class="form-label mb-1 small fw-bold" for="addCompPrice">Price <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" id="addCompPrice" placeholder="29.99" step="0.01" min="0.01" required>
                            </div>
                        </div>
                        <div>
                            <label class="form-label mb-1 small fw-bold" for="addCompLink">Product Link</label>
                            <input type="url" class="form-control" id="addCompLink" placeholder="https://amazon.com/dp/...">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fa fa-plus"></i> Add Competitor
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="lmpTextPreviewOverlay" class="lmp-text-preview-overlay" hidden>
        <div class="lmp-text-preview-card" role="dialog" aria-modal="true">
            <div class="lmp-text-preview-head">
                <strong id="lmpTextPreviewTitle">Details</strong>
                <button type="button" class="btn-close btn-close-white" id="lmpTextPreviewClose" aria-label="Close"></button>
            </div>
            <div class="lmp-text-preview-body" id="lmpTextPreviewBody"></div>
        </div>
    </div>

    <!-- Sku Link LMP Modal (same as /purchase-master/sku-link-lmp) -->
    <div class="modal fade" id="skuLinkLmpModal" tabindex="-1" aria-labelledby="skuLinkLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="skuLinkLmpModalLabel">Sku Link LMP</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2">Link one or more SKUs to <strong id="sku-link-lmp-source"></strong>. All linked SKUs will show each other.</p>
                    <label for="sku-link-lmp-input" class="form-label mb-1">Search SKU to link</label>
                    <input type="text" id="sku-link-lmp-input" class="form-control" placeholder="Search or enter SKU..." autocomplete="off">
                    <div id="sku-link-lmp-suggestions" class="list-group mt-2 d-none" style="max-height: 220px; overflow-y: auto;"></div>
                    <div id="sku-link-lmp-selected-wrap" class="mt-2 d-none">
                        <div class="small text-muted mb-1">Selected to link (<span id="sku-link-lmp-selected-count">0</span>):</div>
                        <div id="sku-link-lmp-selected-skus" class="d-flex flex-wrap"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="sku-link-lmp-save-btn">
                        <i class="mdi mdi-link"></i> <span id="sku-link-lmp-save-btn-label">Link SKU(s)</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <!-- SKU Metrics Chart Modal (format matches all-marketplace-master) -->
    <div class="modal fade p-0" id="skuMetricsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden; max-height: 92vh;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="skuChartModalTitle">Amz - <span id="modalSkuName"></span> - Metrics</span> <span id="skuChartModalSuffix">(Rolling L30)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="sku-chart-days-filter" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="14">14 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2" style="overflow: auto; max-height: calc(92vh - 42px);">
                    <div id="skuChartContainer" style="height: 32vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="skuMetricsChart"></canvas>
                        </div>
                        <div id="skuChartRefPanel" style="display: flex; gap: 6px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0; min-width: 0; flex-wrap: nowrap; overflow-x: auto;">
                            <div class="sku-ref-col" data-metric="0" style="min-width: 62px; text-align: center; padding: 4px 4px;">
                                <div style="font-size: 7px; font-weight: 700; margin-bottom: 4px; display: flex; align-items: center; justify-content: center; gap: 3px;"><span id="skuChartRefDot" class="sku-col-dot" style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #adb5bd; flex-shrink: 0;"></span><span id="skuChartRefLabel">Price</span></div>
                                <div style="font-size: 6px; font-weight: 700; color: #dc3545;">High</div><div id="skuCol0High" style="font-size: 10px; font-weight: 700; color: #dc3545;">-</div>
                                <div style="font-size: 6px; font-weight: 700; color: #6c757d;">Med</div><div id="skuCol0Med" style="font-size: 10px; font-weight: 700; color: #6c757d;">-</div>
                                <div style="font-size: 6px; font-weight: 700; color: #198754;">Low</div><div id="skuCol0Low" style="font-size: 10px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="skuChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="chart-no-data-message" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No historical data available for this SKU. Data will appear after running the metrics collection command.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Amz Metric Trend Chart Modal -->
    <div class="modal fade p-0" id="amzMetricChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="amzChartModalTitle">Amz - Metric Trend</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="amzChartRangeSelect" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2" style="overflow: auto; max-height: calc(92vh - 42px);">
                    <div id="amzChartContainer" style="height: 32vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="amzMetricChart"></canvas>
                        </div>
                        <div id="amzChartRefPanel" style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="amzChartHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="amzChartMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="amzChartLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="amzChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="amzChartNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No historical data available for this metric.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('partials.amazon-pef-promo', ['amazonPefPromoPart' => 'modals'])
    @include('partials.amazon-cvr-price-rule', ['amazonCvrRulePart' => 'modals'])
    @include('partials.amazon-decrease-rule', ['amazonDecRulePart' => 'modals', 'amzRuleMode' => 'dec'])
    @include('partials.amazon-decrease-rule', ['amazonDecRulePart' => 'modals', 'amzRuleMode' => 'inc'])
    @include('partials.amazon-basket-promo', ['amazonBasketPromoPart' => 'modals'])
    @include('partials.amazon-multi-buy', ['amazonMultiBuyPart' => 'modals'])

@endsection

@section('script-bottom')
    <script>
        /** Stored in DB table channel_tabulator_column_settings (shared across all users — same pattern as ebay2/ebay3/mfrg tabulators). */
        const TABULATOR_COLUMN_CHANNEL = 'amazon_tabulator';
        const TABULATOR_COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
        const AMAZON_REMOVED_COL_FIELDS = {
            NR: true, nrp: true, NRL: true, FBA_Quantity: true, FBA: true, fba: true, fba_price: true, S_STATUS: true, PLS_STATUS: true,
            TPFT: true, _parent_expand: true
        };
        const AMAZON_DELETED_RULE_COL_FIELDS = {
            prmt_pct: true, cvr_up_dn: true, zero_sold: true, zero_sold_prmt: true
        };
        function amazonSkipColVisField(field) {
            return !field || field === '__schema'
                || AMAZON_REMOVED_COL_FIELDS[field]
                || AMAZON_DELETED_RULE_COL_FIELDS[field];
        }
        const TABULATOR_COLUMN_ORDER_URL = '/tabulator-column-order';
        let amazonApplyingColumnOrder = false;
        let amazonColumnOrderSaveTimer = null;
        let skuMetricsChart = null;
        let skuChartFirstSeriesStats = null; // { values, median, dataMin, dataMax, dotColors, labelColors } for ref panel & plugins
        let currentSkuChartMetric = 'price';  // 'price' | 'cvr' - which metric the SKU chart modal shows
        let currentSku = null;
        let table = null; // Global table reference
        let allTableData = []; // Full dataset for ParentExpand
        // Set on the ?lmp_sku= tab: only the LMP view is shown, the grid stays empty.
        const AMAZON_LMP_ONLY_SKU = @json(trim((string) request()->query('lmp_sku')));
        window.AMAZON_LMP_ONLY = AMAZON_LMP_ONLY_SKU !== '';
        let decreaseModeActive = false; // Track decrease mode state
        let increaseModeActive = false; // Track increase mode state
        let samePriceModeActive = false; // Track Same Price mode (one price for all selected rows)
        let targetSnroiModeActive = false; // S PRC solved so SNROI% = the entered %
        let targetSgroiModeActive = false; // S PRC solved so SGROI% = the entered %
        // Single selection set for the leftmost row_select column (Prc Mode + bulk actions)
        let selectedRows = new Set();
        let selectedSkus = selectedRows; // alias — keep older call sites working
        let lmpMissingFilterActive = false;
        let priceGtLmpFilterActive = false;
        let priceLt80LmpFilterActive = false;
        let priceEqLmpFilterActive = false;
        let spriceEqLmpFilterActive = false;
        let blueTriangleFilterActive = false;
        let clearanceFilterActive = false;

        // Escape string for safe use in HTML attribute (fixes SKUs with " e.g. WF 8"-890 1PC)
        function escAttr(s) {
            if (s == null) return '';
            return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        }

        @include('partials.amazon-pef-promo', ['amazonPefPromoPart' => 'script'])
        @include('partials.amazon-cvr-price-rule', ['amazonCvrRulePart' => 'script'])
        @include('partials.amazon-basket-promo', ['amazonBasketPromoPart' => 'script'])
        @include('partials.amazon-multi-buy', ['amazonMultiBuyPart' => 'script'])
        @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'amazon'])

        function amazonNormalizeSkuKey(sku) {
            return String(sku == null ? '' : sku).replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim().toUpperCase();
        }

        function amazonCompetitorIsIgnored(item) {
            if (!item) return false;
            const v = item.ignored;
            return v === true || v === 1 || v === '1' || v === 'true' || v === 'yes';
        }

        function amazonCompetitorLandedPrice(item) {
            if (!item) return 0;
            if (item.landed_price != null && parseFloat(item.landed_price) > 0) {
                return parseFloat(item.landed_price);
            }
            const basePrice = parseFloat(item.price) || 0;
            let shipCost = 0;
            if (item.delivery) {
                const delText = String(item.delivery);
                if (!/\bfree\b/i.test(delText)) {
                    const paidMatch = delText.match(/\$\s*([\d,]+\.?\d*)\s*delivery/i)
                        || delText.match(/\$\s*([\d,]+\.?\d*)/);
                    if (paidMatch) {
                        shipCost = parseFloat(paidMatch[1].replace(/,/g, '')) || 0;
                    }
                }
            }
            return basePrice + shipCost;
        }

        function amazonL1FromCompetitors(competitors) {
            let l1 = null;
            let winner = null;
            (competitors || []).forEach(function(c) {
                if (amazonCompetitorIsIgnored(c)) return;
                const tp = amazonCompetitorLandedPrice(c);
                if (tp > 0 && (l1 === null || tp < l1)) {
                    l1 = tp;
                    winner = c;
                }
            });
            return { l1: l1, winner: winner };
        }

        function amazonApplyL1FromEntries(row) {
            if (!row || row.is_parent_summary) return row;
            const entries = row.lmp_entries || [];
            if (!entries.length) return row;
            const info = amazonL1FromCompetitors(entries);
            row.lmp_price = info.l1;
            if (info.winner) {
                if (info.winner.delivery != null) row.lmp_delivery = info.winner.delivery;
                if (info.winner.asin) row.lmp_asin = info.winner.asin;
                if (info.winner.link || info.winner.product_link) {
                    row.lmp_link = info.winner.product_link || info.winner.link;
                }
            } else {
                row.lmp_delivery = null;
                row.lmp_asin = null;
                row.lmp_link = null;
            }
            return row;
        }

        // Outer LMP = landed L1. The grid stores that price on the row.
        // A loaded competitor list (after the LMP modal) overrides it.
        function lmpWithShipping(rowData) {
            if (!rowData) return 0;
            const entries = rowData.lmp_entries || [];
            if (entries.length) {
                const fromEntries = amazonL1FromCompetitors(entries);
                return fromEntries.l1 != null && fromEntries.l1 > 0 ? fromEntries.l1 : 0;
            }
            const base = parseFloat(rowData.lmp_price || 0) || 0;
            return base > 0 ? base : 0;
        }

        /** Price the "C" columns (NPFT$ C, NPFT% C, GPFT% C, GROI% C, NROI% C) are calculated at: the SKU's Std Prc. 0 when it has none. */
        function amazonCStdPrc(rowData) {
            const std = parseFloat(rowData && rowData.STANDARD_PRICE) || 0;
            return std > 0 ? std : 0;
        }

        /** NPFT$ per piece at Std Prc: Std Prc × 0.70 − ship − LP (same basis as Std NPFT%). null when there is no Std Prc. */
        function amazonCStdNpftUsd(rowData) {
            const p = amazonCStdPrc(rowData);
            if (!(p > 0)) return null;
            const lp = parseFloat(rowData.LP_productmaster);
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const lpVal = (isFinite(lp) && lp > 0) ? lp : 0;
            return p * 0.70 - ship - lpVal;
        }

        /** NPFT% at Std Prc = NPFT$ / Std Prc × 100. null when there is no Std Prc. */
        function amazonCStdNpftPct(rowData) {
            const p = amazonCStdPrc(rowData);
            const profit = amazonCStdNpftUsd(rowData);
            if (!(p > 0) || profit === null) return null;
            return (profit / p) * 100;
        }

        /** GPFT$ per piece at Std Prc: Std Prc × 0.80 − ship − LP (the numerator of GPFT%). null when there is no Std Prc. */
        function amazonCStdGpftUsd(rowData) {
            const p = amazonCStdPrc(rowData);
            if (!(p > 0)) return null;
            const lp = parseFloat(rowData.LP_productmaster);
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const lpVal = (isFinite(lp) && lp > 0) ? lp : 0;
            return p * 0.80 - ship - lpVal;
        }

        /** GPFT% at Std Prc (same GPFT% formula as the GPFT% column, at Std Prc instead of Price). null when there is no Std Prc. */
        function amazonCStdGpftPct(rowData) {
            const p = amazonCStdPrc(rowData);
            if (!(p > 0)) return null;
            const g = amazonComputeGpftAt(p, rowData);
            return (g == null || !isFinite(g)) ? null : g;
        }

        /** GROI% / NROI% at Std Prc: (Std Prc × margin − ship − LP) / LP × 100, margin 0.80 (GROI) or 0.70 (NROI, same as Std NROI%). null without Std Prc or LP. */
        function amazonCStdRoiPct(rowData, margin) {
            const p = amazonCStdPrc(rowData);
            const lp = parseFloat(rowData && rowData.LP_productmaster);
            if (!(p > 0) || !isFinite(lp) || !(lp > 0)) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            return ((p * margin - ship - lp) / lp) * 100;
        }
        function amazonCStdGroiPct(rowData) { return amazonCStdRoiPct(rowData, 0.80); }
        function amazonCStdNroiPct(rowData) { return amazonCStdRoiPct(rowData, 0.70); }

        /** Same test as LMP column red: INV > 0 and Price > landed L1. */
        function amazonPriceGtLandedLmp(data) {
            if (!data || data.is_parent_summary) return false;
            if (window.PriceGtLmpBadge && PriceGtLmpBadge.isParentRow(data)) return false;
            const inv = parseFloat(data.INV) || 0;
            const price = parseFloat(data.price) || 0;
            const lmp = lmpWithShipping(data);
            return inv > 0 && price > 0 && lmp > 0 && price > lmp;
        }

        /** INV > 0 and our Price equals landed L1 LMP (to the cent). */
        function amazonPriceEqLandedLmp(data) {
            if (!data || data.is_parent_summary) return false;
            if (window.PriceGtLmpBadge && PriceGtLmpBadge.isParentRow(data)) return false;
            const inv = parseFloat(data.INV) || 0;
            const price = parseFloat(data.price) || 0;
            const lmp = lmpWithShipping(data);
            return inv > 0 && price > 0 && lmp > 0 && Math.abs(price - lmp) < 0.005;
        }

        /** S PRC equals landed L1 LMP (to the cent). */
        function amazonSpriceEqLandedLmp(data) {
            if (!data || data.is_parent_summary) return false;
            if (window.PriceGtLmpBadge && PriceGtLmpBadge.isParentRow(data)) return false;
            const sprice = parseFloat(data.SPRICE) || 0;
            const lmp = lmpWithShipping(data);
            return sprice > 0 && lmp > 0 && Math.abs(sprice - lmp) < 0.005;
        }

        /** SGROI at a candidate S PRC: ((price × 0.80 − ship − LP) / LP) × 100. */
        function amazonSgroiAtPrice(rowData, price) {
            const sprice = parseFloat(price);
            const lp = parseFloat(rowData && rowData.LP_productmaster);
            if (!(sprice > 0) || !(lp > 0)) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            return ((sprice * 0.80 - ship - lp) / lp) * 100;
        }
        /**
         * S PRC that makes SNROI% or SGROI% equal `targetPct` (inverse of the SNROI% / SGROI% column formulas).
         *   SGROI: price = (LP × (1 + T/100) + ship) / 0.80
         *   SNROI: price = (LP × (1 + T/100) + ship) / (margin − Ads%/100)   (margin = row `percentage`, default 0.80)
         * Returns 0 when LP is missing or the price cannot be solved.
         */
        function amazonPriceForTargetRoi(rowData, targetPct, kind) {
            const t = parseFloat(targetPct);
            const lp = parseFloat(rowData && rowData.LP_productmaster);
            if (!isFinite(t) || !(lp > 0)) return 0;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const need = lp * (1 + t / 100) + ship;
            let denom;
            if (kind === 'snroi') {
                const marginRaw = parseFloat(rowData.percentage);
                const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : 0.80;
                denom = margin - amazonAdsPctAtPrice() / 100;
            } else {
                denom = 0.80;
            }
            if (!(denom > 0)) return 0;
            const price = need / denom;
            return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
        }
        window.amazonPriceForTargetRoi = amazonPriceForTargetRoi;
        /** The LMP rule was removed: S PRC is never lowered to LMP. Kept as a function so existing callers keep working. */
        function amazonShouldCapSpriceToLmp(rowData, sprice) {
            return false;
        }
        function amazonStdPrice(rowData) {
            const raw = rowData && (rowData.STANDARD_PRICE != null && rowData.STANDARD_PRICE !== ''
                ? rowData.STANDARD_PRICE
                : (rowData.standard_price != null && rowData.standard_price !== ''
                    ? rowData.standard_price
                    : rowData.std_price));
            const n = parseFloat(raw);
            return (isFinite(n) && n > 0) ? n : 0;
        }
        /** The Std Prc maximum was removed: S PRC is never held at Std Prc. Kept as a function so existing callers keep working. */
        function amazonCapToStdWhenNoLmp(rowData, sprice) {
            const s = parseFloat(sprice);
            if (!(s > 0)) return s;
            return +Number(s).toFixed(2);
        }
        /** S PRC the rules produced. There is no LMP cap and no Std Prc maximum any more. */
        function amazonCapSpriceToLmp(rowData, sprice) {
            const s = parseFloat(sprice);
            if (!(s > 0)) return s;
            const out = +Number(s).toFixed(2);
            // Clearance SKU on the Sprc Dil rule: priced from the clearance Target NROI%, no Std cap.
            if (typeof window.amzClearanceDilActive === 'function' && window.amzClearanceDilActive(rowData)) return out;
            return amazonCapToStdWhenNoLmp(rowData, out);
        }
        window.amazonSgroiAtPrice = amazonSgroiAtPrice;
        window.amazonShouldCapSpriceToLmp = amazonShouldCapSpriceToLmp;
        window.amazonCapSpriceToLmp = amazonCapSpriceToLmp;

        /**
         * INV vs INV_AMZ map tolerance — same rule as /map-issues:
         * when 3% of INV is below 3 units, require an absolute gap > 3 units to be a mismatch;
         * otherwise apply the rounded 3% rule. Mapped when within tolerance.
         */
        function amazonInvWithinMapTolerance(inv, invAmz) {
            const invNum = parseFloat(inv) || 0;
            const amzNum = parseFloat(invAmz) || 0;
            if (invNum <= 0) {
                return true;
            }
            const diff = Math.abs(invNum - amzNum);
            let isNotMap;
            if (invNum * 0.03 < 3) {
                isNotMap = diff > 3;
            } else {
                isNotMap = Math.round((diff / invNum) * 100) > 3;
            }
            return !isNotMap;
        }

        /** Parent group key: Parent/parent field, or "PARENT xxx" pseudo-SKU on summary rows (matches table filters). */
        function amazonParentKeyFromRow(rowData) {
            if (!rowData) return '';
            var val = rowData['Parent'] != null ? rowData['Parent'] : (rowData['parent'] != null ? rowData['parent'] : '');
            var s = (val != null && val !== '') ? String(val).trim() : '';
            if (!s && rowData['(Child) sku']) {
                var sku = String(rowData['(Child) sku']).trim();
                if (sku.toUpperCase().indexOf('PARENT ') === 0) s = sku.slice(7).trim();
            }
            return String(s).trim().replace(/\s+/g, ' ');
        }

        // Amazon channel Ads% (TACOS) — same value as the Ads badge /all-marketplace-master.
        // Used for PFT% = GPFT% − Ads%, SPFT = SGPFT − Ads%, and net SROI (NROI-badge formula).
        const AMAZON_CHANNEL_ADS_PCT = {{ $amazonAdsPercent !== null ? (float) $amazonAdsPercent : 0 }};
        const AMAZON_AD_SALES = {{ $amazonAdSales !== null ? (float) $amazonAdSales : 'null' }};
        const AMAZON_ACOS_PCT = {{ $amazonAcosPercent !== null ? (float) $amazonAcosPercent : 'null' }};
        const AMAZON_L30_SPEND = {{ isset($amazonL30Spend) && $amazonL30Spend !== null ? (float) $amazonL30Spend : 'null' }};
        const AMAZON_Y_SPEND = {{ isset($amazonYSpend) && $amazonYSpend !== null ? (float) $amazonYSpend : 'null' }};
        const AMAZON_Y_ACOS_PCT = {{ isset($amazonYAcosPercent) && $amazonYAcosPercent !== null ? (float) $amazonYAcosPercent : 'null' }};
        const AMAZON_Y_TACOS_PCT = {{ isset($amazonYTacosPercent) && $amazonYTacosPercent !== null ? (float) $amazonYTacosPercent : 'null' }};
        const AMAZON_Y_SALES_TOTAL = {{ isset($amazonYSalesTotal) && $amazonYSalesTotal !== null ? (float) $amazonYSalesTotal : 'null' }};
        const AMAZON_Y_SALES_PCT = {{ isset($amazonYSalesPercent) && $amazonYSalesPercent !== null ? (float) $amazonYSalesPercent : 'null' }};
        const AMAZON_Y_CVR_PCT = {{ isset($amazonYCvr['cvr']) && $amazonYCvr['cvr'] !== null ? (float) $amazonYCvr['cvr'] : 'null' }};
        const AMAZON_Y_CVR_AS_OF = {!! json_encode((! empty($amazonYCvr['date']) && empty($amazonYCvr['is_yesterday'])) ? \Carbon\Carbon::parse($amazonYCvr['date'])->format('M j') : '') !!};
        const AMAZON_Y_BGT = {{ isset($amazonYBgt) && $amazonYBgt !== null ? (float) $amazonYBgt : 'null' }};
        const AMAZON_Y_BGT_PCT = {{ isset($amazonYBgtPercent) && $amazonYBgtPercent !== null ? (float) $amazonYBgtPercent : 'null' }};
        const AMAZON_Y_UTILIZED_PCT = {{ isset($amazonYUtilizedPercent) && $amazonYUtilizedPercent !== null ? (float) $amazonYUtilizedPercent : 'null' }};
        // GPFT / GROI / NROI / PFT$ / COGS from real L30 orders — same source as /amazon/daily-sales.
        const ORDERS_L30_GPFT = {{ (float) ($ordersL30Gpft ?? 0) }};
        const ORDERS_L30_GROI = {{ (float) ($ordersL30Groi ?? 0) }};
        const ORDERS_L30_NROI = {{ (float) ($ordersL30Nroi ?? 0) }};
        const ORDERS_L30_PFT = {{ (float) ($ordersL30Pft ?? 0) }};
        const ORDERS_L30_COGS = {{ (float) ($ordersL30Cogs ?? 0) }};
        // Projected (L7 pace × 30) — computed server-side from the same real order lines.
        const AMAZON_P_SALES = {{ (float) ($amazonProjected['p_sales'] ?? 0) }};
        const AMAZON_P_QTY = {{ (float) ($amazonProjected['p_qty'] ?? 0) }};
        const AMAZON_P_GROI = {{ (float) ($amazonProjected['p_groi'] ?? 0) }};
        const AMAZON_P_NPFT = {{ (float) ($amazonProjected['p_npft'] ?? 0) }};
        const AMAZON_P_NROI = {{ (float) ($amazonProjected['p_nroi'] ?? 0) }};
        const AMAZON_P_ADS = {{ (float) ($amazonProjected['p_ads'] ?? 0) }};
        const AMAZON_P_ACOS = {{ (float) ($amazonProjected['p_acos'] ?? 0) }};

        /**
         * Net SROI — same shape as the NROI badge:
         *   (gross profit $ − ad spend $) / COGS × 100
         * where ad spend $ = SPRICE × Ads%/100 and COGS = LP.
         * Returns null when SPRICE/LP are missing.
         */
        /** Ads % for a price: the real Amazon channel Ads% (same as the Ads badge). */
        function amazonAdsPctAtPrice(price) {
            if (typeof amzAmazonAdsPct === 'function') return Number(amzAmazonAdsPct()) || 0;
            try { return parseFloat(AMAZON_CHANNEL_ADS_PCT) || 0; } catch (e) { return 0; }
        }
        function amazonRowAdsPct(rowData) {
            return amazonAdsPctAtPrice(rowData && rowData.price);
        }
        /** S PRC the column paints: ON rule, then the same LMP / Std cap. */
        function amazonShownSprice(rowData) {
            if (!rowData || rowData.is_parent_summary) return 0;
            if (typeof amzIsClearanceSku === 'function' && amzIsClearanceSku(rowData)
                && !(typeof amzClearanceHasPrice === 'function' && amzClearanceHasPrice(rowData))) return 0;
            // CVR Price Rule (ON): its % comes off the rule price (or off Std Prc when both S PRC rules are OFF). One number for
            // the cell, profit columns, blue triangle and push.
            try {
                const cvr = (typeof window.amzCvrRuleInfo === 'function') ? window.amzCvrRuleInfo(rowData) : null;
                if (cvr && cvr.price > 0) return cvr.price;
            } catch (e) { /* no CVR Price Rule */ }
            let raw = 0;
            if (typeof amzDisplayedSprice === 'function') {
                raw = Number(amzDisplayedSprice(rowData)) || 0;
            }
            const autoFillOff = typeof window.amzSpriceAutoFillOff === 'function' && window.amzSpriceAutoFillOff(rowData);
            if (!(raw > 0) && !autoFillOff && typeof computeAmzPushPrcPlan === 'function') {
                const plan = computeAmzPushPrcPlan(rowData);
                if (plan && plan.effective > 0) raw = Number(plan.effective);
            }
            if (!(raw > 0)) raw = parseFloat(rowData && rowData.SPRICE) || 0;
            if (!(raw > 0)) return 0;
            const shown = (typeof amazonCapSpriceToLmp === 'function')
                ? amazonCapSpriceToLmp(rowData, raw)
                : +Number(raw).toFixed(2);
            return shown > 0 ? shown : 0;
        }
        function amazonRowSprice(rowData) {
            return amazonShownSprice(rowData);
        }
        /**
         * Price the S PRC cell paints. Same as amazonShownSprice, except clearance SKUs
         * (no saved S PRC) show their rule price next to "C". Used for sorting only.
         */
        function amazonDisplaySprice(rowData) {
            if (!rowData || rowData.is_parent_summary) return 0;
            if (typeof amzIsClearanceSku === 'function' && amzIsClearanceSku(rowData)
                && !(typeof amzClearanceHasPrice === 'function' && amzClearanceHasPrice(rowData))
                && typeof amzClearanceViewSprice === 'function') {
                const raw = Number(amzClearanceViewSprice(rowData)) || 0;
                if (!(raw > 0)) return 0;
                const shown = (typeof amazonCapSpriceToLmp === 'function') ? amazonCapSpriceToLmp(rowData, raw) : raw;
                return shown > 0 ? shown : raw;
            }
            return amazonShownSprice(rowData);
        }
        window.amazonDisplaySprice = amazonDisplaySprice;
        function amazonVisibleSprice(rowData) {
            return amazonShownSprice(rowData);
        }
        function amazonComputeGpftAt(price, rowData) {
            if (!rowData) return null;
            const p = parseFloat(price);
            if (!(p > 0)) return null;
            const lp = parseFloat(rowData.LP_productmaster);
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const cost = (isFinite(lp) && lp > 0) ? lp : 0;
            return ((p * 0.80 - ship - cost) / p) * 100;
        }
        /** NPFT$ of 1 pc for a child SKU at its current price: Price × (GPFT% − Ads%) ÷ 100. Null without a valid price. */
        function amazonChildNpftAmt(rowData) {
            if (!rowData || rowData.is_parent_summary) return null;
            const price = parseFloat(rowData.price);
            if (!isFinite(price) || price <= 0) return null;
            const ads = amazonRowAdsPct(rowData);
            const gpft = amazonComputeGpftAt(price, rowData);
            const pct = (gpft == null || !isFinite(gpft) ? 0 : gpft) - ads;
            return price * pct / 100;
        }
        /**
         * NPFT$ for a row. Child: its own NPFT$ per pc. Parent: average NPFT$ per pc across its child SKUs that have a price
         * (same idea as the parent's Price, which is the average of its children).
         * Parent averages are cached for a moment so sorting / rendering many parent rows stays fast.
         */
        let _amzParentNpftCache = { at: 0, map: null, pass: -1 };
        /**
         * Marks one Tabulator sort pass. table.on('dataSorting') opens it (new id), table.on('dataSorted') closes it.
         * While open, nothing in the table changes, so per-row sort values and the parent totals can be reused for the
         * whole pass instead of being recomputed for every comparison / every 400 ms.
         */
        var _amzSortPass = { open: false, id: 0 };
        /**
         * Per-parent totals built from the child SKU calcs (cached for a moment so sorting / rendering many parent rows stays fast):
         *   n / sum / priceSum  — children with a price: Σ NPFT$ and Σ price
         *   gross               — Σ gross profit $ per pc (price × 0.80 − ship − LP), same numerator as GPFT%
         *   roiN / lpSum / roiGross / roiNet — children with price and LP: Σ LP, Σ gross $, Σ (gross − ads) $ (GROI% / NROI% numerators)
         */
        function amazonParentAgg(rowData) {
            if (!rowData || !rowData.is_parent_summary || !table) return null;
            const now = Date.now();
            // Inside a sort pass the totals are built once for that pass (a long sort used to rebuild them every 400 ms,
            // each rebuild running the price rules over every row). Outside a pass the 400 ms window still applies.
            const parentAggStale = !_amzParentNpftCache.map
                || (_amzSortPass.open
                    ? _amzParentNpftCache.pass !== _amzSortPass.id
                    : now - _amzParentNpftCache.at > 400);
            if (parentAggStale) {
                const sums = {};
                table.getData().forEach(function(r) {
                    if (!r || r.is_parent_summary) return;
                    const key = String(r.Parent || r.parent || '').trim().toUpperCase();
                    if (!key) return;
                    const v = amazonChildNpftAmt(r);
                    if (v == null || !isFinite(v)) return;
                    const price = parseFloat(r.price);
                    if (!sums[key]) sums[key] = { sum: 0, priceSum: 0, n: 0, gross: 0, roiN: 0, lpSum: 0, roiGross: 0, roiNet: 0 };
                    const a = sums[key];
                    a.sum += v;
                    a.priceSum += price;
                    a.n += 1;
                    const lp = parseFloat(r.LP_productmaster);
                    const ship = parseFloat(r.Ship_productmaster) || 0;
                    const gpft = amazonComputeGpftAt(price, r);
                    if (gpft != null && isFinite(gpft)) a.gross += price * gpft / 100;
                    if (isFinite(lp) && lp > 0) {
                        const groi = amazonComputeGroiAt(price, r);
                        const nroi = amazonComputeNroi(r);
                        if (groi != null && isFinite(groi) && nroi != null && isFinite(nroi)) {
                            a.roiN += 1;
                            a.lpSum += lp;
                            a.roiGross += groi * lp / 100;
                            a.roiNet += nroi * lp / 100;
                        }
                    }
                });
                _amzParentNpftCache = { at: now, map: sums, pass: _amzSortPass.open ? _amzSortPass.id : -1 };
            }
            const k = String(rowData.Parent || rowData.parent || '').trim().toUpperCase();
            return _amzParentNpftCache.map[k] || null;
        }
        function amazonRowNpftAmt(rowData) {
            if (!rowData) return null;
            if (!rowData.is_parent_summary) return amazonChildNpftAmt(rowData);
            const s = amazonParentAgg(rowData);
            return (s && s.n > 0) ? s.sum / s.n : null;
        }
        /**
         * NPFT% for a row, using the SKU calc (GPFT% at the row's price − Ads%).
         * Parent: built from its child SKUs = average NPFT$ ÷ average price × 100, so Price × NPFT% ÷ 100 equals the NPFT$ column.
         */
        function amazonRowNpftPct(rowData) {
            if (!rowData) return null;
            if (!rowData.is_parent_summary) {
                const gpft = amazonComputeGpftAt(rowData.price, rowData);
                return (gpft == null || !isFinite(gpft) ? 0 : gpft) - amazonRowAdsPct(rowData);
            }
            const s = amazonParentAgg(rowData);
            if (!s || !(s.n > 0) || !(s.priceSum > 0)) return null;
            return (s.sum / s.priceSum) * 100;
        }
        /** GPFT% for a row. Child: SKU calc at its price. Parent: Σ gross profit $ ÷ Σ price of its child SKUs. */
        function amazonRowGpftPct(rowData) {
            if (!rowData) return null;
            if (!rowData.is_parent_summary) return amazonComputeGpftAt(rowData.price, rowData);
            const s = amazonParentAgg(rowData);
            if (!s || !(s.n > 0) || !(s.priceSum > 0)) return null;
            return (s.gross / s.priceSum) * 100;
        }
        /** GROI% for a row. Child: SKU calc at its price. Parent: Σ gross profit $ ÷ Σ LP of its child SKUs. */
        function amazonRowGroiPct(rowData) {
            if (!rowData) return null;
            if (!rowData.is_parent_summary) return amazonComputeGroiAt(rowData.price, rowData);
            const s = amazonParentAgg(rowData);
            if (!s || !(s.roiN > 0) || !(s.lpSum > 0)) return null;
            return (s.roiGross / s.lpSum) * 100;
        }
        /** NROI% for a row. Child: SKU calc at its price. Parent: Σ (gross − ad spend) $ ÷ Σ LP of its child SKUs. */
        function amazonRowNroiPct(rowData) {
            if (!rowData) return null;
            if (!rowData.is_parent_summary) return amazonComputeNroi(rowData);
            const s = amazonParentAgg(rowData);
            if (!s || !(s.roiN > 0) || !(s.lpSum > 0)) return null;
            return (s.roiNet / s.lpSum) * 100;
        }
        function amazonComputeGroiAt(price, rowData) {
            if (!rowData) return null;
            const p = parseFloat(price);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!(p > 0) || !(lp > 0)) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            return ((p * 0.80 - ship - lp) / lp) * 100;
        }

        /**
         * Your Price is Std when it is above the sale. Sale is the S PRC the buyer pays.
         * Min is 5% under that sale, not under Your Price.
         */
        function amazonYourAndSaleForPush(rowData, fallbackPrice) {
            const std = rowData ? (parseFloat(rowData.STANDARD_PRICE) || 0) : 0;
            let sale = 0;
            if (rowData && typeof amazonShownSprice === 'function') sale = amazonShownSprice(rowData);
            if (!(sale > 0)) sale = parseFloat(fallbackPrice) || 0;
            const your = (std > sale && sale > 0) ? std : sale;
            return { your: your > 0 ? your : sale, sale: sale };
        }

        /** Min and Business are 5% below the shown Sale (S PRC), not Your Price. */
        function amazonMinBusinessPrice(rowData) {
            const sprice = amazonDisplaySprice(rowData);
            if (!(sprice > 0)) return 0;
            if (typeof amzMinBusinessFromSprc === 'function') return amzMinBusinessFromSprc(sprice);
            const rounded = +Number(sprice).toFixed(2);
            let below = +Number(Math.max(0.01, rounded * 0.95)).toFixed(2);
            if (below > rounded) below = rounded;
            return below;
        }

        /** Max is 10% above the shown S PRC. */
        function amazonMaxPrice(rowData) {
            const sprice = amazonDisplaySprice(rowData);
            if (!(sprice > 0)) return 0;
            if (typeof amzMaxFromSale === 'function') return amzMaxFromSale(sprice);
            return +Number(sprice * 1.10).toFixed(2);
        }

        /**
         * The S price the profit columns (S GPFT / SNROI / SNPFT / SGROI) are worked out from: the S PRC the cell shows
         * (the CVR Price Rule's price is already in it when that rule is ON).
         */
        function amazonProfitSprice(rowData) {
            return amazonDisplaySprice(rowData);
        }
        function amazonComputeNetSroi(rowData) {
            if (!rowData) return null;
            // Displayed price, so clearance rows ("C $x") get their margins too.
            const sprice = amazonProfitSprice(rowData);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(sprice) || sprice <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : 0.80;
            // Real channel Ads%.
            const adsFrac = amazonAdsPctAtPrice(sprice) / 100;
            const grossPft = (sprice * margin) - ship - lp;
            const adSpend = sprice * adsFrac;
            return ((grossPft - adSpend) / lp) * 100;
        }

        /**
         * Sroi (SGROI) — same formula as GROI% but with SPRICE:
         *   ((SPRICE × 0.80 − ship − lp) / lp) × 100
         * Returns null when SPRICE/LP are missing.
         */
        function amazonComputeSroi(rowData) {
            return amazonComputeGroiAt(amazonProfitSprice(rowData), rowData);
        }

        /**
         * S GPFT — same profit $ as SGROI, divided by S PRC (not stored SGPFT):
         *   ((SPRICE × 0.80 − ship − lp) / SPRICE) × 100
         */
        function amazonComputeSgpft(rowData) {
            return amazonComputeGpftAt(amazonProfitSprice(rowData), rowData);
        }

        /** SNPFT = live S GPFT − Ads% (the real channel Ads%) */
        function amazonComputeSpft(rowData) {
            const sgpft = amazonComputeSgpft(rowData);
            if (sgpft == null || !isFinite(sgpft)) return null;
            return sgpft - amazonAdsPctAtPrice(amazonProfitSprice(rowData));
        }

        /**
         * Sorter for computed metric columns. Sorts by the same value the cell shows, low → high and
         * high → low, and always keeps rows with no value (blank cell) at the bottom in both directions.
         */
        function amazonMetricSorter(valueFn) {
            // A sort compares each row against many others (~n log n comparisons), and these values run the S PRC
            // rule engine, so computing them per comparison is very slow. Within ONE sort pass (dataSorting ->
            // dataSorted, nothing can change in between) each row's value is computed once. The cache is dropped
            // when the pass ends, so it can never be reused after a row, rule or price changes.
            let cache = new WeakMap();
            let cachePass = -1;
            const valueOf = function(row) {
                const d = row.getData();
                if (!_amzSortPass.open || d === null || typeof d !== 'object') return valueFn(d);
                if (cachePass !== _amzSortPass.id) {
                    cache = new WeakMap();
                    cachePass = _amzSortPass.id;
                }
                if (cache.has(d)) return cache.get(d);
                const v = valueFn(d);
                cache.set(d, v);
                return v;
            };
            return function(a, b, aRow, bRow, column, dir) {
                const av = valueOf(aRow);
                const bv = valueOf(bRow);
                const aOk = av != null && isFinite(av);
                const bOk = bv != null && isFinite(bv);
                if (!aOk && !bOk) return 0;
                if (!aOk) return dir === 'asc' ? 1 : -1;
                if (!bOk) return dir === 'asc' ? -1 : 1;
                return av - bv;
            };
        }
        /** ACOS% as the cell shows it: stored value, else spend ÷ sales, else 100 when spend with no sales. */
        function amazonAcosValue(row) {
            if (!row) return null;
            let acos = parseFloat(row.ACOS);
            if (isFinite(acos)) return acos;
            const spend = parseFloat(row.ad_spend);
            const sales = parseFloat(row.T_Sale_l30);
            if (isFinite(sales) && sales > 0 && isFinite(spend)) return (spend / sales) * 100;
            if (isFinite(spend) && spend > 0) return 100;
            return 0;
        }

        function amazonModalFmtL30(v) {
            const n = parseFloat(v);
            if (isNaN(n)) return '—';
            return Math.round(n).toLocaleString('en-US');
        }
        function amazonModalFmtMoney(v) {
            const n = parseFloat(v);
            if (isNaN(n) || n <= 0) return '—';
            return '$' + n.toFixed(2);
        }
        function amazonModalGpftPftColoredHtml(fieldVal, kind) {
            kind = kind || 'gpft';
            if (window.MetricPctColors) {
                return MetricPctColors.htmlFor(kind, fieldVal, { decimals: 0, empty: '0%' });
            }
            const p = parseFloat(fieldVal);
            const n = isNaN(p) ? 0 : p;
            return '<span style="color:#dc3545;font-weight:600;">' + Math.round(n) + '%</span>';
        }
        /** GROI% — MetricPctColors */
        function amazonModalGroiColoredHtml(fieldVal) {
            if (window.MetricPctColors) {
                return MetricPctColors.htmlFor('groi', fieldVal, { decimals: 0, empty: '0%' });
            }
            const p = parseFloat(fieldVal);
            const n = isNaN(p) ? 0 : p;
            return '<span style="color:#dc3545;font-weight:600;">' + Math.round(n) + '%</span>';
        }
        /** CVR L30 — same formula and colors as tabulator CVR L30 column */
        function amazonModalCvrL30ColoredHtml(row) {
            const aL30 = parseFloat(row['A_L30']) || 0;
            const sess30 = parseFloat(row['Sess30']) || 0;
            if (sess30 === 0) {
                return '<span style="color: #a00211; font-weight: 600;">0.0%</span>';
            }
            const cvr = (aL30 / sess30) * 100;
            let color = '#a00211';
            if (cvr > 4 && cvr <= 7) color = '#ffc107';
            else if (cvr > 7 && cvr <= 13) color = '#28a745';
            else if (cvr > 10) color = '#e83e8c';
            return '<span style="color: ' + color + '; font-weight: 600;">' + cvr.toFixed(1) + '%</span>';
        }
        function amazonModalCountEmphasisHtml(v) {
            const t = amazonModalFmtL30(v);
            if (t === '—') return '<span class="text-muted">—</span>';
            return '<span style="font-weight: 600;">' + t + '</span>';
        }
        /** Price column colors: vs LMP; reference price muted italic */
        function amazonModalChildPriceHtml(row) {
            const isListed = !row.is_missing_amazon;
            if (!isListed) return '<span class="text-muted">—</span>';
            const price = parseFloat(row.price || 0);
            const lmpPrice = parseFloat(row.lmp_price || 0);
            const lmpaPrice = parseFloat(row.price_lmpa || 0);
            if (price > 0) {
                if (lmpPrice > 0 && price > lmpPrice) {
                    return '<span style="color: #dc3545; font-weight: 600;">' + amazonModalFmtMoney(price) + '</span>';
                }
                return '<span>' + amazonModalFmtMoney(price) + '</span>';
            }
            const fallback = lmpPrice > 0 ? lmpPrice : (lmpaPrice > 0 ? lmpaPrice : 0);
            if (fallback > 0) {
                return '<span style="color: #6c757d; font-style: italic;" title="Reference (no Amz list price)">' + amazonModalFmtMoney(fallback) + '</span>';
            }
            return '<span class="text-muted">—</span>';
        }
        /** LMP column: red if LMP &lt; your price, else green (same as grid) */
        function amazonModalLmpColoredHtml(row) {
            const lmpRaw = row.lmp_price;
            const lmpPrice = parseFloat(lmpRaw);
            const totalCompetitors = parseInt(row.lmp_entries_total, 10) || 0;
            if (isNaN(lmpPrice) || lmpPrice <= 0) {
                if (!totalCompetitors) return '<span class="text-muted">N/A</span>';
                return '<span class="text-muted">—</span>';
            }
            const currentPrice = parseFloat(row.price || 0);
            const priceColor = (lmpPrice < currentPrice) ? '#dc3545' : '#28a745';
            return '<span style="color: ' + priceColor + '; font-weight: 600;">' + amazonModalFmtMoney(lmpPrice) + '</span>';
        }
        /**
         * SPRICE vs Amazon price: reduce / hold / increase → red / yellow / green dot.
         * Returns { kind, color, title } or null when no SPRICE.
         */
        function amazonHasBlueTriangle(data) {
            if (!data || data.is_parent_summary) return false;
            const sku = String(data['(Child) sku'] || data.sku || '').trim().toUpperCase();
            if (!sku || sku.indexOf('PARENT') === 0) return false;
            // Same as S PRC column + cron: INV=0 is not a live rule price / not pushable.
            if (!(parseFloat(data.INV) > 0)) return false;
            // Dil / CVR / Rev slabs load after first paint — don't count stale stored SPRICE.
            if (typeof amzRuleSpriceSlabsReady !== 'undefined' && !amzRuleSpriceSlabsReady) return false;
            const price = parseFloat(data.price) || 0;
            const sprice = amazonVisibleSprice(data);
            return sprice > 0 && price > 0 && Math.round(sprice * 100) !== Math.round(price * 100);
        }
        function amazonListingPriceEqualsSprice(data, spriceOverride) {
            const price = parseFloat(data && data.price) || 0;
            const sprice = spriceOverride != null ? (parseFloat(spriceOverride) || 0) : amazonRowSprice(data);
            return price > 0 && sprice > 0 && Math.round(price * 100) === Math.round(sprice * 100);
        }
        function amazonPushLooksSuccessful(data) {
            const st = String((data && (data.PUSH_PRC_STATUS || data.SPRICE_STATUS)) || '').toLowerCase();
            if (st !== 'pushed' && st !== 'applied') return false;
            if (['pending', 'failed', 'different'].includes(data.PRICE_PULL_STATUS)) return false;
            return amazonListingPriceEqualsSprice(data, amazonVisibleSprice(data));
        }
        function amazonApplyPushResponse(row, response, target) {
            const sku = amzPefSku(row.getData());
            const patch = {
                PUSH_PRC_STATUS: 'pushed', SPRICE_STATUS: 'pushed', PUSH_PRC_VALUE: target,
                ...amzOfferPatch(response.price_pulled ? response.price : null, target),
            };
            amzSubmittedPrices.set(sku.toUpperCase(), target);
            row.update(patch);
            amzSyncAllTableData(sku, patch);
            row.reformat();
            return patch;
        }
        function syncAmazonBlueTriangleBadgeState() {
            $('#amazon-blue-triangle-badge').css({
                outline: blueTriangleFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: blueTriangleFilterActive ? '2px' : ''
            });
            $('#amazon-clearance-badge').css({
                outline: clearanceFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: clearanceFilterActive ? '2px' : ''
            });
            $('#amazon-price-eq-lmp-badge').css({
                outline: priceEqLmpFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: priceEqLmpFilterActive ? '2px' : ''
            });
            $('#amazon-sprice-eq-lmp-badge').css({
                outline: spriceEqLmpFilterActive ? '3px solid #ffc107' : '',
                outlineOffset: spriceEqLmpFilterActive ? '2px' : ''
            });
        }
        /** Diff % = (Std Prc - Amz Price) / Amz Price x 100 (same as eBay 1 and the Sprc Dil Diff rule). null when either is missing. */
        function amazonStdPrcDiffPct(rowData) {
            if (!rowData || rowData.is_parent_summary) return null;
            const std = (typeof amazonStdPrice === 'function') ? amazonStdPrice(rowData) : (parseFloat(rowData.STANDARD_PRICE) || 0);
            const price = parseFloat(rowData.price) || 0;
            if (!(std > 0) || !(price > 0)) return null;
            return ((std - price) / price) * 100;
        }
        /** Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
        function amazonRenderStdPrcDiff(el, rowData) {
            const pct = amazonStdPrcDiffPct(rowData);
            let bg = '';
            let color = '';
            let html = '';
            if (pct !== null) {
                if (pct > ((typeof window.ebayDiffAdjCfg === 'function' && isFinite(Number(window.ebayDiffAdjCfg().gt_pct))) ? Number(window.ebayDiffAdjCfg().gt_pct) : 20)) { bg = '#ffb6d9'; color = '#000'; }
                else if (pct < -5) { bg = '#dc3545'; color = '#fff'; }
                else { bg = '#28a745'; color = '#fff'; }
                html = '<span style="font-weight:600;">' + pct.toFixed(1) + '%</span>';
            }
            if (el) {
                el.style.backgroundColor = bg;
                el.style.color = color;
            }
            return html;
        }
        function amazonIsClearanceChildRow(data) {
            if (!data || data.is_parent_summary) return false;
            const sku = String(data['(Child) sku'] || data.Parent || '').trim().toUpperCase();
            if (sku.indexOf('PARENT') === 0) return false;
            return typeof amzIsClearanceSku === 'function' && amzIsClearanceSku(data);
        }
        function amazonSpriceChangeDotMeta(sprice, amazonPrice) {
            const sp = parseFloat(sprice) || 0;
            const ap = parseFloat(amazonPrice) || 0;
            if (sp <= 0) return null;
            if (ap <= 0) {
                return null;
            }
            const sp2 = sp.toFixed(2);
            const ap2 = ap.toFixed(2);
            if (parseFloat(sp2) < parseFloat(ap2)) {
                return { kind: 'reduce', color: '#dc3545', title: 'Reduced vs Amz price' };
            }
            if (parseFloat(sp2) > parseFloat(ap2)) {
                return { kind: 'increase', color: '#28a745', title: 'Increase vs Amz price' };
            }
            return null;
        }

        function amazonSpriceChangeDotHtml(sprice, amazonPrice, sku) {
            const meta = amazonSpriceChangeDotMeta(sprice, amazonPrice);
            if (!meta) return '';
            const tip = meta.title + ' — click for S PRC history';
            if (sku) {
                return '<button type="button" class="btn btn-sm p-0 view-sku-chart sprice-change-dot align-middle" ' +
                    'data-sku="' + escAttr(sku) + '" data-metric="sprice" ' +
                    'title="' + escAttr(tip) + '" ' +
                    'style="border:none;background:none;cursor:pointer;padding:0;line-height:1;vertical-align:middle;">' +
                    '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                    'background:' + meta.color + ';flex-shrink:0;"></span></button>';
            }
            return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                'background:' + meta.color + ';flex-shrink:0;" title="' + escAttr(tip) + '"></span>';
        }

        /** S PRC is Dil/cron-driven — show only, do not edit in the parent modal. */
        function amazonModalSpriceInputHtml(row) {
            const sku = row['(Child) sku'] || '';
            if (!sku) return '<span class="text-muted">—</span>';
            const sprice = parseFloat(row.SPRICE) || 0;
            if (!(sprice > 0)) return '<span class="text-muted">—</span>';
            return '<span class="fw-semibold" title="Not editable">$' + sprice.toFixed(2) + '</span>';
        }
        /** Accept / push from the parent pricing modal (Amazon only). */
        function amazonModalAcceptPushHtml(row) {
            const sku = row['(Child) sku'] || '';
            const sprice = parseFloat(row.SPRICE) || 0;
            const amazonStatus = row.SPRICE_STATUS || null;
            if (!sku || !sprice || sprice <= 0) {
                return '<span class="text-muted">N/A</span>';
            }

            let amazonIcon = '<i class="fas fa-check"></i>';
            let amazonColor = '#28a745';
            let amazonTitle = 'Push to Amz';
            if (amazonPushLooksSuccessful(row)) {
                amazonIcon = '<i class="fa-solid fa-check-double"></i>';
                amazonTitle = 'Price pushed to Amz (Double-click to mark as Applied)';
            } else if (amazonStatus === 'applied') {
                amazonIcon = '<i class="fa-solid fa-check-double"></i>';
                amazonTitle = 'Price applied to Amz (Double-click to change)';
            } else if (amazonStatus === 'error') {
                amazonIcon = '<i class="fa-solid fa-x"></i>';
                amazonColor = '#dc3545';
                amazonTitle = 'Error pushing to Amz';
            } else if (amazonStatus === 'processing') {
                amazonIcon = '<i class="fas fa-spinner fa-spin"></i>';
                amazonColor = '#ffc107';
                amazonTitle = 'Pushing to Amz...';
            }

            const asinVal = (row.asin != null && String(row.asin).trim() !== '') ? escAttr(String(row.asin).trim()) : '';
            return '<div style="display: flex; gap: 8px; align-items: center; justify-content: center;">' +
                '<button type="button" class="btn btn-sm parent-pricing-modal-apply-btn btn-circle" data-sku="' + escAttr(sku) + '" data-price="' + sprice + '" data-asin="' + asinVal + '" data-status="' + escAttr(amazonStatus || '') + '" title="' + escAttr(amazonTitle) + '" style="border: none; background: none; color: ' + amazonColor + '; padding: 0; cursor: pointer;">' + amazonIcon + '</button>' +
                '</div>';
        }
        /** S PFT % — NPFT schema via MetricPctColors */
        function amazonModalSpftColoredHtml(row) {
            const percent = amazonComputeSpft(row);
            if (percent === null || !isFinite(percent)) return '<span class="text-muted">—</span>';
            if (window.MetricPctColors) {
                return MetricPctColors.htmlFor('npft', percent, { decimals: 0 });
            }
            return '<span style="color:#dc3545;font-weight:600;">' + Math.round(percent) + '%</span>';
        }
        /** SROI % — NROI schema via MetricPctColors */
        function amazonModalSroiColoredHtml(row) {
            const percent = amazonComputeNetSroi(row);
            if (percent === null || !isFinite(percent)) return '<span class="text-muted">—</span>';
            if (window.MetricPctColors) {
                return MetricPctColors.htmlFor('nroi', percent, { decimals: 0 });
            }
            return '<span style="color:#dc3545;font-weight:600;">' + Math.round(percent) + '%</span>';
        }
        function collectChildRowsForAmazonParent(parentKey) {
            if (typeof table === 'undefined' || !table || !parentKey) return [];
            const norm = String(parentKey).trim().replace(/\s+/g, ' ');
            const all = table.getData('all') || [];
            return all.filter(function(r) {
                if (!r || r.is_parent_summary) return false;
                return amazonParentKeyFromRow(r) === norm;
            }).sort(function(a, b) {
                return String(a['(Child) sku'] || '').localeCompare(String(b['(Child) sku'] || ''));
            });
        }
        function showParentPricingBreakdownModal(parentKey) {
            const rows = collectChildRowsForAmazonParent(parentKey);
            if (typeof $ === 'undefined') return;
            $('#parentPricingBreakdownModal').data('amazonParentKey', parentKey || '');
            $('#parent-pricing-modal-title').text(parentKey || '—');
            const tbody = $('#parent-pricing-breakdown-tbody');
            tbody.empty();
            if (!rows.length) {
                tbody.append('<tr><td colspan="16" class="text-center text-muted py-3">No child SKUs found for this parent.</td></tr>');
            } else {
                rows.forEach(function(row) {
                    const sku = row['(Child) sku'] || '—';
                    const tr = $('<tr></tr>').attr('data-child-sku', sku);
                    tr.append($('<td></td>').text(sku));
                    tr.append($('<td class="text-end"></td>').html(amazonModalChildPriceHtml(row)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalCountEmphasisHtml(row.Sess30)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalCountEmphasisHtml(row.L30)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalCountEmphasisHtml(row['A_L30'])));
                    tr.append($('<td class="text-end"></td>').html(amazonModalCvrL30ColoredHtml(row)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalGpftPftColoredHtml(row['GPFT%'])));
                    // PFT% = GPFT% − Ads% (channel TACOS)
                    const modalPft = (parseFloat(row['GPFT%']) || 0) - amazonRowAdsPct(row);
                    tr.append($('<td class="text-end"></td>').html(amazonModalGpftPftColoredHtml(modalPft, 'npft')));
                    tr.append($('<td class="text-end"></td>').html(amazonModalGroiColoredHtml(row['GROI%'])));
                    tr.append($('<td class="text-end"></td>').html(amazonModalLmpColoredHtml(row)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalSpriceInputHtml(row)));
                    tr.append($('<td class="text-center"></td>').html(amazonModalAcceptPushHtml(row)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalSroiColoredHtml(row)));
                    tr.append($('<td class="text-end"></td>').html(amazonModalSpftColoredHtml(row)));
                    tbody.append(tr);
                });
            }
            $('#parentPricingBreakdownModal').modal('show');
        }

        // Play / Pause parent navigation (same as product-master / eBay)
        let productUniqueParents = [];
        let isProductNavigationActive = false;
        let currentProductParentIndex = -1;

        // Chart.js is loaded only when a chart modal opens (PEF promo also calls window.loadChartJs).
        let chartJsLoadPromise = null;
        function loadChartJs() {
            if (typeof Chart !== 'undefined') return Promise.resolve();
            if (chartJsLoadPromise) return chartJsLoadPromise;
            chartJsLoadPromise = new Promise(function(resolve, reject) {
                const s = document.createElement('script');
                s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js';
                s.onload = function() { resolve(); };
                s.onerror = reject;
                document.head.appendChild(s);
            });
            return chartJsLoadPromise;
        }
        window.loadChartJs = loadChartJs;
        function withChartJs(fn) {
            loadChartJs().then(fn).catch(function() {
                if (typeof showToast === 'function') showToast('error', 'Could not load chart library');
            });
        }

        // === Amazon Metric Trend Chart ===
        let amzChartInstance = null;
        let amzChartDays = 30;
        let amzChartMetricKey = '';
        let amzChartAjax = null;

        const amzMetricLabels = {
            'l30_sales': 'L30 Sales', 'l30_orders': 'L30 Orders', 'qty': 'Total Qty',
            'gprofit': 'Gprofit%', 'groi': 'G ROI%',
            'npft': 'N PFT%', 'missing_l': 'Miss',
            'nmap': 'Miss M',
            // Badge-stat metrics (daily snapshot counts)
            'sold_count': 'Sold >0', 'zero_sold_count': '0 Sold',
            'map_count': 'Miss M', 'nmap_count': 'Miss M', 'missing_count': 'Miss L',
            'prc_gt_lmp_count': 'Prc > LMP',
            'total_pft': 'PFT', 'total_sales': 'Sales',
            'gpft_pct': 'GPFT%', 'npft_pct': 'NPFT%', 'groi_pct': 'GROI%', 'nroi_pct': 'NROI%',
            'tcos_pct': 'Ads%', 'total_l30_orders': 'Qty',
            'p_sales': 'Projected Sales', 'p_qty': 'Projected Qty', 'p_groi_pct': 'Projected GROI%',
            'p_npft': 'Projected NPFT%', 'p_nroi_pct': 'Projected NROI%', 'p_ads_pct': 'Projected TACOS%', 'p_acos_pct': 'Projected ACOS%',
            'p_views': 'Projected Views',
            'y_spend': 'Y Spend', 'y_acos_pct': 'Y ACOS%', 'y_tacos_pct': 'Y TACOS%', 'y_sales': 'Y Sales',
            'y_cvr_pct': 'Y CVR%', 'y_bgt': 'Y Bgt', 'y_utilized_pct': 'Y Utilized%',
            'cvr_down_count': 'CVR Down SKUs', 'cvr_same_count': 'CVR Within Target SKUs', 'cvr_up_count': 'CVR Up SKUs',
        };

        // Metrics stored in badge stats table (daily counts/amounts)
        const amzBadgeStatMetrics = [
            'sold_count', 'zero_sold_count', 'map_count', 'nmap_count',
            'missing_count', 'prc_gt_lmp_count',
            'total_pft', 'total_sales',
            'gpft_pct', 'npft_pct', 'groi_pct', 'nroi_pct',
            'tcos_pct', 'total_l30_orders',
            'p_sales', 'p_qty', 'p_groi_pct', 'p_npft', 'p_nroi_pct', 'p_ads_pct', 'p_acos_pct', 'p_views',
            'y_spend', 'y_acos_pct', 'y_tacos_pct', 'y_sales', 'y_cvr_pct', 'y_bgt', 'y_utilized_pct',
            'cvr_down_count', 'cvr_same_count', 'cvr_up_count',
        ];

        const amzPctMetrics = ['gprofit', 'groi', 'npft', 'gpft_pct', 'npft_pct', 'groi_pct', 'nroi_pct', 'tcos_pct', 'p_groi_pct', 'p_npft', 'p_nroi_pct', 'p_ads_pct', 'p_acos_pct', 'y_acos_pct', 'y_tacos_pct', 'y_cvr_pct', 'y_utilized_pct'];
        const amzDollarMetrics = ['l30_sales', 'total_pft', 'total_sales', 'p_sales', 'y_spend', 'y_sales', 'y_bgt'];
        /** Metrics where lower is better → invert 3-color (up=red, down=green) */
        const amzBadgeInvertMetrics = { p_ads_pct: true, p_acos_pct: true, tcos_pct: true, zero_sold_count: true, prc_gt_lmp_count: true, y_acos_pct: true, y_tacos_pct: true, y_spend: true, cvr_down_count: true };
        let amzBadgePrevDay = null;
        let amzBadgePrevDayLoaded = false;

        function amzFmtVal(v) {
            if (amzDollarMetrics.includes(amzChartMetricKey)) return '$' + Math.round(v).toLocaleString('en-US');
            if (amzPctMetrics.includes(amzChartMetricKey)) return v.toFixed(1) + '%';
            return Math.round(v).toLocaleString('en-US');
        }

        function amzTodayPtDate() {
            try {
                return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Los_Angeles' }).format(new Date());
            } catch (e) {
                const d = new Date();
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }
        }

        function amzChartXTicks(labelCount) {
            return {
                maxRotation: 90,
                minRotation: 90,
                autoSkip: false,
                autoSkipPadding: 0,
                font: { size: labelCount > 45 ? 9 : 10, weight: '600' },
                callback: function(value) {
                    return this.getLabelForValue(value);
                }
            };
        }

        function amzHistoryRowIsEmpty(r) {
            if (!r) return true;
            if (currentSkuChartMetric === 'prmt' && r.prmt_pct != null && r.prmt_pct !== '' && isFinite(Number(r.prmt_pct))) return false;
            if (currentSkuChartMetric === 'push_prc' && Number(r.push_prc) > 0) return false;
            if (currentSkuChartMetric === 'sprice' && Number(r.sprice) > 0) return false;
            if (currentSkuChartMetric === 'inv' && r.inv != null && r.inv !== '' && isFinite(Number(r.inv))) return false;
            if (currentSkuChartMetric === 'inv_amz' && r.inv_amz != null && r.inv_amz !== '' && isFinite(Number(r.inv_amz))) return false;
            const views = Number(r.views || r.total_views || 0);
            const aL30 = Number(r.a_l30 || 0);
            const cvr = Number(r.cvr_percent || r.avg_cvr_percent || 0);
            return views <= 0 && aL30 <= 0 && cvr <= 0;
        }

        function amzFillEveryDate(rows, days) {
            const n = parseInt(days, 10) || 0;
            const src = Array.isArray(rows) ? rows.slice() : [];
            if (n <= 0) return src;
            const byDate = {};
            src.forEach(function(r) {
                const key = r.full_date || r.date || '';
                if (key && /^\d{4}-\d{2}-\d{2}$/.test(key) && !amzHistoryRowIsEmpty(r)) byDate[key] = r;
            });
            const end = new Date(amzTodayPtDate() + 'T12:00:00');
            const out = [];
            let carry = null;
            for (let i = n - 1; i >= 0; i--) {
                const d = new Date(end);
                d.setDate(end.getDate() - i);
                const key = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                const label = d.toLocaleDateString('en-US', { month: 'short', day: '2-digit' });
                if (byDate[key] && !amzHistoryRowIsEmpty(byDate[key])) {
                    carry = byDate[key];
                    const row = Object.assign({}, carry);
                    row.date = label;
                    row.date_formatted = label;
                    row.full_date = key;
                    if (!row.source) row.source = (key === amzTodayPtDate()) ? 'live' : 'snapshot';
                    out.push(row);
                    continue;
                }
                if (!carry) continue;
                const row = Object.assign({}, carry);
                row.date = label;
                row.date_formatted = label;
                row.source = 'carried';
                row.full_date = key;
                out.push(row);
            }
            return out.length ? out : src.slice(-n);
        }

        function amzFmtBadgeVal(v, metricKey) {
            const n = Number(v);
            if (!isFinite(n)) return '—';
            const key = (metricKey || '').toString();
            const $b = $('#summary-stats .badge[data-metric="' + key + '"]').first();
            const fmt = ($b.data('format') || '').toString();
            if (fmt === 'money' || amzDollarMetrics.includes(key)) return '$' + Math.round(n).toLocaleString('en-US');
            if (fmt === 'pct' || amzPctMetrics.includes(key)) return (/gpft|npft|groi|nroi|tcos/i.test(key) ? Math.round(n) : n.toFixed(1)) + '%';
            return Math.round(n).toLocaleString('en-US');
        }
        function amzTrendClass(curr, prev, invert) {
            if (!isFinite(curr) || !isFinite(prev)) return 'none';
            const diff = curr - prev;
            let cls = 'flat';
            if (diff > 0.05) cls = 'up';
            else if (diff < -0.05) cls = 'down';
            if (invert && cls === 'up') cls = 'down';
            else if (invert && cls === 'down') cls = 'up';
            return cls;
        }
        function applyAmzSummaryTrendDot(metricKey, currentVal) {
            const $dot = $('#summary-stats .summary-trend-dot[data-metric="' + metricKey + '"]');
            if (!$dot.length) return;
            const prev = amzBadgePrevDay && amzBadgePrevDay[metricKey];
            const invert = !!amzBadgeInvertMetrics[metricKey];
            if (!isFinite(currentVal) || prev == null || !isFinite(prev)) {
                $dot.attr('class', 'summary-trend-dot none')
                    .attr('title', 'Click for rolling history (no prior day yet)');
                return;
            }
            const cls = amzTrendClass(currentVal, prev, invert);
            const tip = (cls === 'up' ? 'Up' : (cls === 'down' ? 'Down' : 'Same'))
                + ' vs prior day (' + amzFmtBadgeVal(prev, metricKey)
                + ' → ' + amzFmtBadgeVal(currentVal, metricKey) + '). Click for rolling history.';
            $dot.attr('class', 'summary-trend-dot ' + cls).attr('title', tip);
        }
        function syncAmzSummaryTrendDots() {
            ensureAmzKpiDots();
            $('#summary-stats [data-metric]').each(function() {
                const metric = $(this).data('metric');
                if (!metric || !$(this).find('.summary-trend-dot').addBack('.summary-trend-dot').length) return;
                if ($(this).hasClass('summary-trend-dot')) return;
                let live = parseFloat($(this).attr('data-live-value'));
                if (!isFinite(live)) live = parseFloat($(this).data('live-value'));
                applyAmzSummaryTrendDot(metric, live);
            });
        }
        function loadAmzBadgePrevDay(done) {
            if (amzBadgePrevDayLoaded) {
                syncAmzSummaryTrendDots();
                if (typeof done === 'function') done();
                return;
            }
            $.ajax({
                url: '/amazon-badge-prev-day',
                method: 'GET',
                success: function(resp) {
                    amzBadgePrevDayLoaded = true;
                    amzBadgePrevDay = (resp && resp.success && resp.metrics) ? resp.metrics : null;
                    syncAmzSummaryTrendDots();
                    if (typeof done === 'function') done();
                },
                error: function() {
                    amzBadgePrevDayLoaded = true;
                    amzBadgePrevDay = null;
                    syncAmzSummaryTrendDots();
                    if (typeof done === 'function') done();
                }
            });
        }
        function ensureAmzKpiDots() {
            $('#summary-stats .analytics-card__badges > .badge, #summary-stats .d-flex > .badge').each(function() {
                if (this.id === 'rows-count-badge' || this.hasAttribute('data-no-dot')) return;
                const $b = $(this);
                let $dot = $b.children('.summary-trend-dot').first();
                if (!$dot.length) $dot = $b.find('.summary-trend-dot').first();
                if (!$dot.length) {
                    const metric = $b.attr('data-metric') || '';
                    $dot = $('<span class="summary-trend-dot none" title="Rolling history"></span>');
                    if (metric) $dot.attr('data-metric', metric);
                    $b.prepend($dot);
                } else if ($b.children().get(0) !== $dot.get(0)) {
                    $b.prepend($dot);
                }
            });
        }
        function setAmzSummaryBadge($el, label, liveVal) {
            if (!$el || !$el.length) return;
            const $dot = $el.find('.summary-trend-dot').first().detach();
            $el.text(label);
            if ($dot.length) $el.prepend($dot);
            else ensureAmzKpiDots();
            if (liveVal != null && isFinite(liveVal)) {
                $el.attr('data-live-value', liveVal);
            }
        }

        function showAmzMetricChart(metricKey) {
            amzChartMetricKey = metricKey;
            amzChartDays = 30;
            $('#amzChartRangeSelect').val('30');
            const label = amzMetricLabels[metricKey] || metricKey;
            const isBadge = amzBadgeStatMetrics.includes(metricKey);
            const badgeSnapshotMetrics = ['total_pft', 'total_sales', 'gpft_pct', 'npft_pct', 'groi_pct', 'nroi_pct', 'tcos_pct', 'total_l30_orders', 'p_sales', 'p_qty', 'p_groi_pct', 'p_npft', 'p_nroi_pct', 'p_ads_pct', 'p_acos_pct', 'p_views', 'y_spend', 'y_acos_pct', 'y_tacos_pct', 'y_sales', 'y_cvr_pct', 'y_bgt', 'y_utilized_pct'];
            const suffix = isBadge ? (badgeSnapshotMetrics.includes(metricKey) ? 'Daily Snapshot' : 'Daily Count') : 'Rolling L30';
            $('#amzChartModalTitle').text(`Amz - ${label} (${suffix})`);
            withChartJs(function() {
                const modal = new bootstrap.Modal(document.getElementById('amzMetricChartModal'));
                modal.show();
                loadAmzMetricChart();
            });
        }

        function loadAmzMetricChart() {
            if (amzChartAjax) amzChartAjax.abort();
            $('#amzChartNoData').hide();
            $('#amzChartContainer').hide();
            $('#amzChartLoading').show();

            // Determine endpoint based on metric type
            const isBadgeStat = amzBadgeStatMetrics.includes(amzChartMetricKey);
            const ajaxUrl = isBadgeStat ? '/amazon-badge-chart-data' : '/channel-metric-chart-data';
            const ajaxData = isBadgeStat
                ? { metric: amzChartMetricKey, days: amzChartDays }
                : { channel: 'amazon', metric: amzChartMetricKey, days: amzChartDays };

            amzChartAjax = $.ajax({
                url: ajaxUrl,
                method: 'GET',
                data: ajaxData,
                success: function(resp) {
                    amzChartAjax = null;
                    $('#amzChartLoading').hide();
                    if (resp.success && resp.data && resp.data.length > 0) {
                        $('#amzChartContainer').show();
                        renderAmzMetricChart(amzFillEveryDate(resp.data, amzChartDays));
                    } else {
                        $('#amzChartNoData').show();
                    }
                },
                error: function(xhr, status) {
                    amzChartAjax = null;
                    if (status === 'abort') return;
                    $('#amzChartLoading').hide();
                    $('#amzChartNoData').show();
                }
            });
        }

        $(document).on('change', '#amzChartRangeSelect', function() {
            const days = parseInt($(this).val());
            if (days === amzChartDays) return;
            amzChartDays = days;
            const rangeLabel = days === 0 ? 'Lifetime' : 'L' + days;
            const titleEl = $('#amzChartModalTitle');
            titleEl.text(titleEl.text().replace(/\(Rolling [^)]+\)/, `(Rolling ${rangeLabel})`));
            loadAmzMetricChart();
        });

        document.addEventListener('click', function(e) {
            const el = e.target && e.target.closest ? e.target.closest('#summary-stats .summary-trend-dot, #amzCvrRuleModal .summary-trend-dot') : null;
            if (!el) return;
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();
            const m = el.getAttribute('data-metric')
                || (el.closest('[data-metric]') && el.closest('[data-metric]').getAttribute('data-metric'));
            if (m && (amzBadgeStatMetrics.indexOf(m) !== -1 || amzMetricLabels[m])) {
                showAmzMetricChart(m);
            }
        }, true);
        // History chart opened over the CVR Price Rule modal: lift its backdrop above that modal too.
        $(document).on('shown.bs.modal', '#amzMetricChartModal', function() {
            $('.modal-backdrop').last().css('z-index', 10790);
        });

        // Badge click handler
        $(document).on('click', '.amz-badge-chart', function(e) {
            if ($(e.target).closest('.summary-trend-dot').length) return;
            const id = this.id || '';
            if (id === '' && $(this).hasClass('sold-filter-badge')) return;
            showAmzMetricChart($(this).data('metric'));
        });

        // Hover-to-chart for badges (500ms delay). Filter badges: no hover chart so click = filter only.
        let amzHoverTimer = null;
        var amzHoverChartFilterBadgeSelector = '.sold-filter-badge, .map-filter-badge';
        $(document).on('mouseenter', '.amz-hover-chart', function() {
            if ($(this).is(amzHoverChartFilterBadgeSelector)) return; // filter badges: click applies filter, never open chart on hover
            const metric = $(this).data('metric');
            if (!metric) return;
            amzHoverTimer = setTimeout(() => {
                showAmzMetricChart(metric);
            }, 500);
        });
        $(document).on('mouseleave', '.amz-hover-chart', function() {
            if (amzHoverTimer) { clearTimeout(amzHoverTimer); amzHoverTimer = null; }
        });
        $(document).on('mousedown', '.amz-hover-chart', function() {
            if (amzHoverTimer) { clearTimeout(amzHoverTimer); amzHoverTimer = null; }
        });

        function renderAmzMetricChart(data) {
            const ctx = document.getElementById('amzMetricChart').getContext('2d');
            if (amzChartInstance) amzChartInstance.destroy();

            const labels = data.map(d => d.date);
            const values = data.map(d => d.value);

            const dataMin = Math.min(...values);
            const dataMax = Math.max(...values);
            const sorted = [...values].sort((a, b) => a - b);
            const mid = Math.floor(sorted.length / 2);
            const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
            const range = dataMax - dataMin || 1;
            const yMin = Math.max(0, dataMin - range * 0.1);
            const yMax = dataMax + range * 0.1;

            document.getElementById('amzChartHighest').textContent = amzFmtVal(dataMax);
            document.getElementById('amzChartMedian').textContent = amzFmtVal(median);
            document.getElementById('amzChartLowest').textContent = amzFmtVal(dataMin);

            const dotColors = values.map((v, i) => {
                if (data[i] && data[i].source === 'carried') return '#ced4da';
                if (data[i] && data[i].source === 'live') return '#0d6efd';
                return i === 0 ? '#6c757d' : v < values[i - 1] ? '#dc3545' : v > values[i - 1] ? '#28a745' : '#6c757d';
            });
            const labelColors = values.map(v => v === 0 ? '#198754' : v > 0 ? '#dc3545' : '#6c757d');

            const medianLinePlugin = {
                id: 'medianLine',
                afterDraw(chart) {
                    const yScale = chart.scales.y, xScale = chart.scales.x, ctx = chart.ctx;
                    const yPixel = yScale.getPixelForValue(median);
                    ctx.save(); ctx.setLineDash([6, 4]); ctx.strokeStyle = '#6c757d'; ctx.lineWidth = 1.2;
                    ctx.beginPath(); ctx.moveTo(xScale.left, yPixel); ctx.lineTo(xScale.right, yPixel); ctx.stroke(); ctx.restore();
                }
            };

            const valueLabelsPlugin = {
                id: 'valueLabels',
                afterDatasetsDraw(chart) {
                    const dataset = chart.data.datasets[0], meta = chart.getDatasetMeta(0), ctx = chart.ctx;
                    ctx.save(); ctx.font = 'bold 7px Inter, system-ui, sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
                    meta.data.forEach((point, i) => {
                        const offsetY = (i % 2 === 0) ? -7 : -14;
                        ctx.fillStyle = labelColors[i];
                        ctx.fillText(amzFmtVal(dataset.data[i]), point.x, point.y + offsetY);
                    });
                    ctx.restore();
                }
            };

            amzChartInstance = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: 'rgba(108,117,125,0.08)',
                        borderColor: '#adb5bd',
                        borderWidth: 1.5,
                        fill: true, tension: 0.3,
                        pointRadius: 3, pointHoverRadius: 5,
                        pointBackgroundColor: dotColors,
                        pointBorderColor: dotColors,
                        pointBorderWidth: 1.5
                    }]
                },
                plugins: [medianLinePlugin, valueLabelsPlugin],
                options: {
                    responsive: true, maintainAspectRatio: false,
                    layout: { padding: { top: 36, left: 8, right: 16, bottom: 28 } },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            titleFont: { size: 10 }, bodyFont: { size: 10 }, padding: 6,
                            callbacks: {
                                label: function(context) {
                                    const idx = context.dataIndex;
                                    let parts = ['Value: ' + amzFmtVal(context.raw)];
                                    if (idx > 0) {
                                        const diff = context.raw - values[idx - 1];
                                        parts.push('vs Yesterday: ' + (diff < 0 ? '▼' : diff > 0 ? '▲' : '▬') + ' ' + amzFmtVal(Math.abs(diff)));
                                    }
                                    if (idx >= 7) {
                                        const diff7 = context.raw - values[idx - 7];
                                        parts.push('vs 7d Ago: ' + (diff7 < 0 ? '▼' : diff7 > 0 ? '▲' : '▬') + ' ' + amzFmtVal(Math.abs(diff7)));
                                    }
                                    return parts;
                                }
                            }
                        }
                    },
                    scales: {
                        y: { min: yMin, max: yMax, ticks: { font: { size: 9 }, callback: v => amzFmtVal(v) } },
                        x: { offset: true, ticks: amzChartXTicks(labels.length) }
                    }
                }
            });
        }

        // Format helper for SKU chart first series (Price)
        function skuChartFmtVal(v) {
            return '$' + (Number(v) === v && v % 1 !== 0 ? v.toFixed(2) : Math.round(v).toLocaleString('en-US'));
        }

        // SKU-specific chart (layout/plugins match all-marketplace-master: ref panel, median line, value labels on first series)
        function initSkuMetricsChart() {
            const ctx = document.getElementById('skuMetricsChart').getContext('2d');

            const medianLinePlugin = {
                id: 'skuMedianLine',
                afterDraw(chart) {
                    if (!skuChartFirstSeriesStats || skuChartFirstSeriesStats.median === undefined) return;
                    const yScale = chart.scales.y;
                    const xScale = chart.scales.x;
                    const ctx = chart.ctx;
                    const yPixel = yScale.getPixelForValue(skuChartFirstSeriesStats.median);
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
                id: 'skuValueLabels',
                afterDatasetsDraw(chart) {
                    if (!chart.data.datasets.length) return;
                    const dataset = chart.data.datasets[0];
                    const meta = chart.getDatasetMeta(0);
                    const ctx = chart.ctx;
                    ctx.save();
                    ctx.font = 'bold 6px Inter, system-ui, sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    const fmt = skuChartFmtVal;
                    const seriesColor = dataset.borderColor || '#6c757d';
                    meta.data.forEach((point, i) => {
                        const val = dataset.data[i];
                        if (val == null) return;
                        const offsetY = (i % 2 === 0) ? -6 : -10;
                        const valueFmt = (skuChartFirstSeriesStats && skuChartFirstSeriesStats.valueFmt) ? skuChartFirstSeriesStats.valueFmt : skuChartFmtVal;
                        const countColors = skuChartFirstSeriesStats && skuChartFirstSeriesStats.countColors;
                        ctx.fillStyle = (countColors && countColors[i]) ? countColors[i] : seriesColor;
                        ctx.fillText(valueFmt(val), point.x, point.y + offsetY);
                    });
                    ctx.restore();
                }
            };

            skuMetricsChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [],
                    datasets: [
                        {
                            label: 'Price (USD)',
                            data: [],
                            borderColor: '#adb5bd',
                            backgroundColor: 'rgba(108,117,125,0.08)',
                            borderWidth: 1.5,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            yAxisID: 'y',
                            tension: 0.3,
                            fill: true
                        }
                    ]
                },
                plugins: [medianLinePlugin, valueLabelsPlugin],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 36, left: 8, right: 16, bottom: 28 } },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        title: { display: false },
                        tooltip: {
                            enabled: true,
                            mode: 'index',
                            intersect: false,
                            titleFont: { size: 10 },
                            bodyFont: { size: 10 },
                            padding: 6,
                            callbacks: {
                                label: function(context) {
                                    return 'Price: ' + skuChartFmtVal(context.parsed.y || 0);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            offset: true,
                            ticks: amzChartXTicks(30)
                        },
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            beginAtZero: true,
                            ticks: { font: { size: 9 }, callback: function(v) { return '$' + (Number(v) === v && v % 1 !== 0 ? v.toFixed(2) : Math.round(v).toLocaleString('en-US')); } }
                        }
                    }
                }
            });
        }

        function openAmazonSkuChart(sku, metric) {
            if (!sku) return;
            currentSkuChartMetric = metric || 'price';
            currentSku = sku;
            $('#modalSkuName').text(sku);
            $('#sku-chart-days-filter').val('30');
            const metricLabels = { cvr: 'CVR%', views: 'View L30', inv: 'INV', inv_amz: 'INV AMZ', al30: 'A L30', ovl30: 'OV L30', sprice: 'S PRC', prmt: 'PRMT %', cpn: 'CPN %', push_prc: 'Push Prc' };
            const metricLabel = metricLabels[currentSkuChartMetric] || 'Price';
            $('#skuChartModalSuffix').text(metricLabel + ' (Rolling L30)');
            $('#skuChartLoading').show();
            $('#skuChartContainer').hide();
            $('#chart-no-data-message').hide();
            withChartJs(function() {
                if (!skuMetricsChart) initSkuMetricsChart();
                loadSkuMetricsData(sku, 30);
                $('#skuMetricsModal').modal('show');
            });
        }

        function loadSkuMetricsData(sku, days = 30) {
            $('#skuChartLoading').show();
            $('#skuChartContainer').hide();
            $('#chart-no-data-message').hide();
            const daysNum = days === 0 || days === '0' ? 0 : (parseInt(days, 10) || 30);
            fetch(`/amazon-metrics-history?days=${daysNum}&sku=${encodeURIComponent(sku)}`)
                .then(response => {
                    if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                    return response.json();
                })
                .then(data => {
                    $('#skuChartLoading').hide();
                    if (!skuMetricsChart) return;
                    function setSkuRefCol(dsIdx, high, med, low, fmt) {
                        const refRed = '#dc3545', refGray = '#6c757d', refGreen = '#198754';
                        const hEl = document.getElementById('skuCol' + dsIdx + 'High');
                        const mEl = document.getElementById('skuCol' + dsIdx + 'Med');
                        const lEl = document.getElementById('skuCol' + dsIdx + 'Low');
                        if (hEl) { hEl.textContent = fmt(high); hEl.style.color = high === 0 ? refGreen : high > 0 ? refRed : refGray; }
                        if (mEl) { mEl.textContent = fmt(med); mEl.style.color = med === 0 ? refGreen : med > 0 ? refRed : refGray; }
                        if (lEl) { lEl.textContent = fmt(low); lEl.style.color = low === 0 ? refGreen : low > 0 ? refRed : refGray; }
                    }
                    function statsForArr(arr) {
                        const valid = arr.filter(v => v != null && !isNaN(v));
                        if (valid.length === 0) return { min: 0, max: 0, median: 0 };
                        const min = Math.min(...valid);
                        const max = Math.max(...valid);
                        const sorted = [...valid].sort((a, b) => a - b);
                        const mid = Math.floor(sorted.length / 2);
                        const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                        return { min, max, median };
                    }
                    if (!data || data.length === 0) {
                        skuChartFirstSeriesStats = null;
                        const h = document.getElementById('skuCol0High');
                        const m = document.getElementById('skuCol0Med');
                        const l = document.getElementById('skuCol0Low');
                        if (h) h.textContent = '-';
                        if (m) m.textContent = '-';
                        if (l) l.textContent = '-';
                        skuMetricsChart.data.labels = [];
                        skuMetricsChart.data.datasets.forEach(dataset => { dataset.data = []; });
                        skuMetricsChart.update('active');
                        $('#chart-no-data-message').show();
                        return;
                    }
                    const liveRow = (typeof getAmazonTabulatorRowDataBySku === 'function')
                        ? getAmazonTabulatorRowDataBySku(sku)
                        : null;
                    if (liveRow) {
                        const today = amzTodayPtDate();
                        const todayLabel = new Date(today + 'T12:00:00').toLocaleDateString('en-US', { month: 'short', day: '2-digit' });
                        const aL30 = parseFloat(liveRow['A_L30']) || 0;
                        const sess30 = parseFloat(liveRow['Sess30']) || 0;
                        const liveCvr = sess30 > 0 ? (aL30 / sess30) * 100 : 0;
                        let last = data.length ? data[data.length - 1] : null;
                        const lastKey = last ? (last.date || last.full_date || '') : '';
                        const liveSprice = (typeof amazonRowSprice === 'function')
                            ? amazonRowSprice(liveRow)
                            : (parseFloat(liveRow.SPRICE) || 0);
                        const liveInv = parseFloat(liveRow.INV);
                        const liveInvAmz = parseFloat(liveRow.INV_AMZ);
                        if (last && (lastKey === today || last.date_formatted === todayLabel)) {
                            last.cvr_percent = liveCvr;
                            last.views = sess30;
                            last.a_l30 = aL30;
                            last.price = parseFloat(liveRow.price || last.price) || last.price;
                            if (liveSprice > 0) last.sprice = liveSprice;
                            if (isFinite(liveInv)) last.inv = liveInv;
                            if (isFinite(liveInvAmz)) last.inv_amz = liveInvAmz;
                            last.source = 'live';
                        } else {
                            data.push({
                                date: today,
                                full_date: today,
                                date_formatted: todayLabel,
                                cvr_percent: liveCvr,
                                views: sess30,
                                a_l30: aL30,
                                inv: isFinite(liveInv) ? liveInv : null,
                                inv_amz: isFinite(liveInvAmz) ? liveInvAmz : null,
                                price: parseFloat(liveRow.price) || 0,
                                sprice: liveSprice > 0 ? liveSprice : (parseFloat(liveRow.price) || 0),
                                source: 'live'
                            });
                        }
                    }
                    data = amzFillEveryDate(data, daysNum);
                    const labels = data.map(d => d.date_formatted || d.date || '');
                    const isCvr = currentSkuChartMetric === 'cvr';
                    const isViews = currentSkuChartMetric === 'views';
                    const isInv = currentSkuChartMetric === 'inv';
                    const isInvAmz = currentSkuChartMetric === 'inv_amz';
                    const isAl30 = currentSkuChartMetric === 'al30';
                    const isOvl30 = currentSkuChartMetric === 'ovl30';
                    const isSprice = currentSkuChartMetric === 'sprice';
                    const isPrmt = currentSkuChartMetric === 'prmt';
                    const isCpn = currentSkuChartMetric === 'cpn';
                    const isPushPrc = currentSkuChartMetric === 'push_prc';
                    const intFmt = v => Math.round(Number(v) || 0).toLocaleString('en-US');
                    const values = isCvr ? data.map(d => Number(d.cvr_percent) || 0)
                        : isViews ? data.map(d => Number(d.views) || 0)
                        : isInv ? data.map(d => (d.inv == null || d.inv === '' || !isFinite(Number(d.inv))) ? null : Number(d.inv))
                        : isInvAmz ? data.map(d => (d.inv_amz == null || d.inv_amz === '' || !isFinite(Number(d.inv_amz))) ? null : Number(d.inv_amz))
                        : isAl30 ? data.map(d => Number(d.a_l30) || 0)
                        : isOvl30 ? data.map(d => Number(d.l30) ?? 0)
                        : isSprice ? data.map(d => {
                            const sp = Number(d.sprice);
                            if (isFinite(sp) && sp > 0) return sp;
                            return Number(d.price) || 0;
                        })
                        : isPushPrc ? data.map(d => {
                            const n = Number(d.push_prc);
                            return isFinite(n) && n > 0 ? n : null;
                        })
                        : isPrmt ? data.map(d => {
                            const n = Number(d.prmt_pct);
                            return isFinite(n) ? n : null;
                        })
                        : isCpn ? data.map(d => {
                            const n = Number(d.cpn_pct);
                            return isFinite(n) ? n : null;
                        })
                        : data.map(d => Number(d.price) || 0);
                    const refLabelEl = document.getElementById('skuChartRefLabel');
                    const refDotEl = document.getElementById('skuChartRefDot');
                    const refLabels = { cvr: 'CVR%', views: 'View L30', inv: 'INV', inv_amz: 'INV AMZ', al30: 'A L30', ovl30: 'OV L30', sprice: 'S PRC', prmt: 'PRMT %', cpn: 'CPN %', push_prc: 'Push Prc' };
                    const refLabelText = refLabels[currentSkuChartMetric] || 'Price';
                    if (refLabelEl) refLabelEl.textContent = refLabelText;
                    const refColors = { cvr: '#008000', views: '#0000FF', inv: '#795548', inv_amz: '#17a2b8', al30: '#e83e8c', ovl30: '#fd7e14', sprice: '#0d6efd', prmt: '#0d6efd', cpn: '#20c997', push_prc: '#FF9900', price: '#6f42c1' };
                    if (refDotEl) refDotEl.style.background = refColors[currentSkuChartMetric] || '#adb5bd';

                    if (skuMetricsChart.options.scales && skuMetricsChart.options.scales.x) {
                        skuMetricsChart.options.scales.x.offset = true;
                        skuMetricsChart.options.scales.x.ticks = amzChartXTicks(labels.length);
                    }
                    skuMetricsChart.data.labels = labels;
                    skuMetricsChart.data.datasets[0].data = values;
                    skuMetricsChart.data.datasets[0].label = refLabelText + ((currentSkuChartMetric === 'price' || isSprice || isPushPrc) ? ' (USD)' : ((isPrmt || isCpn || isCvr) ? ' (%)' : ''));
                    skuMetricsChart.data.datasets[0].borderColor = refColors[currentSkuChartMetric] || '#adb5bd';
                    const bgColors = { cvr: 'rgba(0, 128, 0, 0.1)', views: 'rgba(0, 0, 255, 0.1)', inv: 'rgba(121,85,72,0.1)', inv_amz: 'rgba(23,162,184,0.1)', al30: 'rgba(232,62,140,0.1)', ovl30: 'rgba(253,126,20,0.1)', sprice: 'rgba(13,110,253,0.1)', prmt: 'rgba(13,110,253,0.1)', cpn: 'rgba(32,201,151,0.1)', push_prc: 'rgba(255,153,0,0.12)', price: 'rgba(111,66,193,0.1)' };
                    skuMetricsChart.data.datasets[0].backgroundColor = bgColors[currentSkuChartMetric] || 'rgba(108,117,125,0.08)';
                    const cvrFmt = v => (Number(v) === v ? v.toFixed(1) : v) + '%';
                    const viewsFmt = intFmt;
                    const refFmt = (isCvr || isPrmt || isCpn) ? cvrFmt : (isViews || isInv || isInvAmz || isAl30 || isOvl30) ? intFmt : skuChartFmtVal;
                    if (skuMetricsChart.options.scales && skuMetricsChart.options.scales.y) {
                        if (isCvr || isPrmt || isCpn) skuMetricsChart.options.scales.y.ticks.callback = function(v) { return v.toFixed(0) + '%'; };
                        else if (isViews || isInv || isInvAmz || isAl30 || isOvl30) skuMetricsChart.options.scales.y.ticks.callback = function(v) { return Math.round(v).toLocaleString('en-US'); };
                        else skuMetricsChart.options.scales.y.ticks.callback = function(v) { return '$' + (Number(v) === v && v % 1 !== 0 ? v.toFixed(2) : Math.round(v).toLocaleString('en-US')); };
                    }
                    if (skuMetricsChart.options.plugins && skuMetricsChart.options.plugins.tooltip && skuMetricsChart.options.plugins.tooltip.callbacks) {
                        if (isCvr) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'CVR%: ' + (context.parsed.y != null ? (Number(context.parsed.y).toFixed(1) + '%') : '-'); };
                        else if (isPrmt) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'PRMT %: ' + (context.parsed.y != null ? (Number(context.parsed.y).toFixed(1) + '%') : '-'); };
                        else if (isCpn) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'CPN %: ' + (context.parsed.y != null ? (Number(context.parsed.y).toFixed(1) + '%') : '-'); };
                        else if (isViews) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'View L30: ' + (context.parsed.y != null ? intFmt(context.parsed.y) : '-'); };
                        else if (isInv || isInvAmz || isAl30 || isOvl30) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return refLabelText + ': ' + (context.parsed.y != null ? intFmt(context.parsed.y) : '-'); };
                        else if (isSprice) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'S PRC: ' + skuChartFmtVal(context.parsed.y || 0); };
                        else if (isPushPrc) skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'Push Prc: ' + skuChartFmtVal(context.parsed.y || 0); };
                        else skuMetricsChart.options.plugins.tooltip.callbacks.label = function(context) { return 'Price: ' + skuChartFmtVal(context.parsed.y || 0); };
                    }

                    const s0 = statsForArr(values);
                    setSkuRefCol(0, s0.max, s0.median, s0.min, refFmt);
                    // Y axis min / max as per the standard metric chart: the data range plus 10% padding, never below 0
                    // (it used to start at 0, which flattened price lines into a strip at the top).
                    if (skuMetricsChart.options.scales && skuMetricsChart.options.scales.y) {
                        const finiteVals = values.filter(function(v) { return v !== null && v !== undefined && isFinite(v); });
                        if (finiteVals.length) {
                            const vMin = Math.min.apply(null, finiteVals);
                            const vMax = Math.max.apply(null, finiteVals);
                            const vRange = (vMax - vMin) || 1;
                            skuMetricsChart.options.scales.y.beginAtZero = false;
                            skuMetricsChart.options.scales.y.min = Math.max(0, vMin - vRange * 0.1);
                            skuMetricsChart.options.scales.y.max = vMax + vRange * 0.1;
                        }
                    }

                    const refRed = '#dc3545';
                    const refGray = '#6c757d';
                    const refGreen = '#198754';
                    const refYellow = '#ffc107';
                    const invCountColor = (v, i) => {
                        if (v == null || !isFinite(Number(v))) return refGray;
                        if (i === 0 || values[i - 1] == null || !isFinite(Number(values[i - 1]))) return refYellow;
                        const cur = Number(v);
                        const prev = Number(values[i - 1]);
                        if (cur > prev) return '#28a745';
                        if (cur < prev) return refRed;
                        return refYellow;
                    };
                    const useInvCountColors = isInv || isInvAmz;
                    const dotColors = values.map((v, i) => {
                        if (useInvCountColors) return invCountColor(v, i);
                        if (data[i] && data[i].source === 'carried') return '#ced4da';
                        if (data[i] && data[i].source === 'live') return '#0d6efd';
                        if (i === 0) return refGray;
                        return v > values[i - 1] ? '#28a745' : v < values[i - 1] ? refRed : refGray;
                    });
                    const labelColors = values.map(v => v === 0 ? refGreen : v > 0 ? refRed : refGray);
                    skuChartFirstSeriesStats = { values, median: s0.median, dataMin: s0.min, dataMax: s0.max, dotColors, labelColors, countColors: useInvCountColors ? dotColors : null, valueFmt: refFmt };
                    skuMetricsChart.data.datasets[0].pointBackgroundColor = dotColors;
                    skuMetricsChart.data.datasets[0].pointBorderColor = dotColors;
                    skuMetricsChart.data.datasets[0].pointBorderWidth = 1.5;

                    $('#skuChartContainer').show();
                    skuMetricsChart.update('active');
                })
                .catch(error => {
                    $('#skuChartLoading').hide();
                    skuChartFirstSeriesStats = null;
                    const h = document.getElementById('skuCol0High');
                    const m = document.getElementById('skuCol0Med');
                    const l = document.getElementById('skuCol0Low');
                    if (h) h.textContent = '-';
                    if (m) m.textContent = '-';
                    if (l) l.textContent = '-';
                    $('#chart-no-data-message').show();
                    console.error('Error loading SKU metrics data:', error);
                });
        }

        // Global variable to store current LMP data
        let currentLmpData = {
            sku: null,
            competitors: [],
            lowestPrice: null,
            linkedLmpSkus: [],
            rowData: null
        };

        function getAmazonTabulatorRowDataBySku(sku) {
            if (!sku) return null;
            const target = amazonNormalizeSkuKey(sku);
            const matchRow = function(d) {
                if (!d || d.is_parent_summary) return false;
                return amazonNormalizeSkuKey(d['(Child) sku'] || d.SKU || d.sku) === target;
            };
            if (typeof table !== 'undefined' && table && table.getRows) {
                try {
                    const rows = table.getRows('all') || table.getRows() || [];
                    for (let i = 0; i < rows.length; i++) {
                        const d = rows[i].getData();
                        if (matchRow(d)) return d;
                    }
                } catch (e) {
                    const rows = table.getRows() || [];
                    for (let i = 0; i < rows.length; i++) {
                        const d = rows[i].getData();
                        if (matchRow(d)) return d;
                    }
                }
            }
            if (Array.isArray(allTableData)) {
                for (let i = 0; i < allTableData.length; i++) {
                    if (matchRow(allTableData[i])) return allTableData[i];
                }
            }
            return null;
        }

        /** GROI% at a given SP — same as Sroi / GROI% with SPRICE: ((SP×0.80 − ship − lp) / lp) × 100 */
        function amazonComputeGroiAtSp(sp, rowData) {
            if (!rowData) return null;
            const sprice = parseFloat(sp);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(sprice) || sprice <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            return ((sprice * 0.80 - ship - lp) / lp) * 100;
        }

        /** NROI% at a given SP — same as NROI badge / SNROI: (gross − ad spend) / LP × 100 */
        function amazonComputeNroiAtSp(sp, rowData) {
            if (!rowData) return null;
            const sprice = parseFloat(sp);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(sprice) || sprice <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const marginRaw = parseFloat(rowData.percentage);
            const margin = (isFinite(marginRaw) && marginRaw > 0) ? marginRaw : 0.80;
            // Real channel Ads%.
            const adsFrac = amazonAdsPctAtPrice(sprice) / 100;
            const grossPft = (sprice * margin) - ship - lp;
            const adSpend = sprice * adsFrac;
            return ((grossPft - adSpend) / lp) * 100;
        }

        /** NROI% on current Amazon price — same formula as SNROI / NROI badge */
        function amazonComputeNroi(rowData) {
            return amazonComputeNroiAtSp(rowData && rowData.price, rowData);
        }

        /** Std NROI% — same as /lmp-overall. ((Std × 0.70 − ship − LP) / LP) × 100 */
        function amazonStdNroiAt(rowData) {
            if (!rowData) return null;
            const price = parseFloat(rowData.STANDARD_PRICE);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            return ((price * 0.70 - ship - lp) / lp) * 100;
        }

        /** Std NPFT% — same as /lmp-overall. ((Std × 0.70 − ship − LP) / Std) × 100 */
        function amazonStdNpftAt(rowData) {
            if (!rowData) return null;
            const price = parseFloat(rowData.STANDARD_PRICE);
            if (!isFinite(price) || price <= 0) return null;
            const lp = parseFloat(rowData.LP_productmaster);
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const lpVal = (isFinite(lp) && lp > 0) ? lp : 0;
            return ((price * 0.70 - ship - lpVal) / price) * 100;
        }

        /** Modal NROI at Std — ((Std × 0.70 − ship − LP) / LP) × 100 */
        function amazonModalNroiAtStd(sp, rowData) {
            if (!rowData) return null;
            const price = parseFloat(sp);
            const lp = parseFloat(rowData.LP_productmaster);
            if (!isFinite(price) || price <= 0 || !isFinite(lp) || lp <= 0) return null;
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            return ((price * 0.70 - ship - lp) / lp) * 100;
        }

        /** Std NPFT% at a typed Std Prc. ((Std × 0.70 − ship − LP) / Std) × 100 */
        function amazonModalNpftAtStd(sp, rowData) {
            if (!rowData) return null;
            const price = parseFloat(sp);
            if (!isFinite(price) || price <= 0) return null;
            const lp = parseFloat(rowData.LP_productmaster);
            const ship = parseFloat(rowData.Ship_productmaster) || 0;
            const lpVal = (isFinite(lp) && lp > 0) ? lp : 0;
            return ((price * 0.70 - ship - lpVal) / price) * 100;
        }

        function amazonModalNroiColoredHtml(fieldVal) {
            if (window.MetricPctColors) {
                const html = MetricPctColors.htmlFor('nroi', fieldVal, { decimals: 0, empty: '' });
                return html || '<span class="text-muted">—</span>';
            }
            const p = parseFloat(fieldVal);
            if (!isFinite(p)) return '<span class="text-muted">—</span>';
            return '<span style="color:#dc3545;font-weight:600;">' + Math.round(p) + '%</span>';
        }

        function amazonModalNpftColoredHtml(fieldVal) {
            if (window.MetricPctColors) {
                const html = MetricPctColors.htmlFor('npft', fieldVal, { decimals: 0, empty: '' });
                return html || '<span class="text-muted">—</span>';
            }
            const p = parseFloat(fieldVal);
            if (!isFinite(p)) return '<span class="text-muted">—</span>';
            return '<span style="font-weight:600;">' + Math.round(p) + '%</span>';
        }

        function initLmpModalSpFromSku(sku) {
            const row = getAmazonTabulatorRowDataBySku(sku);
            currentLmpData.rowData = row;
        }

        /** Apply STANDARD_PRICE to a SKU row + all Sku Link LMP siblings in the grid */
        function applyStandardPriceToLinkedRows(sku, std, appliedSkus) {
            if (typeof table === 'undefined' || !table) return null;
            const target = String(sku || '').trim().toUpperCase();
            const appliedSet = new Set(
                (Array.isArray(appliedSkus) ? appliedSkus : [])
                    .map(function(s) { return String(s || '').trim().toUpperCase(); })
                    .filter(Boolean)
            );
            if (target) appliedSet.add(target);

            let primaryRow = null;
            (table.getRows() || []).forEach(function(r) {
                const d = r.getData();
                if (!d || d.is_parent_summary) return;
                const rowSku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                if (!rowSku) return;
                const rowKey = rowSku.toUpperCase();
                const linked = Array.isArray(d.linked_lmp_skus) ? d.linked_lmp_skus : [];
                const inGroup = appliedSet.has(rowKey)
                    || linked.some(function(s) { return String(s || '').trim().toUpperCase() === target; })
                    || (target && rowKey === target);
                if (!inGroup) return;
                r.update({ STANDARD_PRICE: std });
                if (typeof r.reformat === 'function') r.reformat();
                if (rowKey === target) primaryRow = r;
            });
            return primaryRow;
        }

        let stdPrcEditState = { sku: '', rowData: null, lastSaved: null };

        function refreshStdPrcEditMetrics() {
            const sp = parseFloat($('#stdPrcEditInput').val());
            const row = stdPrcEditState.rowData;
            const nroi = amazonModalNroiAtStd(sp, row);
            const npft = amazonModalNpftAtStd(sp, row);
            $('#stdPrcEditNroi').html(nroi === null ? '<span class="text-muted">—</span>' : amazonModalNroiColoredHtml(nroi));
            $('#stdPrcEditNpft').html(npft === null ? '<span class="text-muted">—</span>' : amazonModalNpftColoredHtml(npft));
        }

        const stdPrcLmpMetricIds = ['stdPrcAvgGpft', 'stdPrcAvgGroi', 'stdPrcAvgNpft', 'stdPrcAvgNroi', 'stdPrcOvLmp', 'stdPrcAvgLmp', 'stdPrcMyLmp', 'stdPrcDiff', 'stdPrcAvgPrice'];
        const stdPrcLmpCache = {};
        let stdPrcLmpXhr = null;

        function stdPrcMetricDash(id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.style.background = '';
            el.style.color = '';
            el.innerHTML = '<span class="text-muted">—</span>';
        }

        function stdPrcPaintPct(id, kind, value) {
            const el = document.getElementById(id);
            if (!el) return;
            el.style.background = '';
            el.style.color = '';
            const n = Number(value);
            if (value == null || value === '' || !isFinite(n)) {
                el.innerHTML = '<span class="text-muted">—</span>';
                return;
            }
            if (window.MetricPctColors && typeof MetricPctColors.htmlFor === 'function') {
                el.innerHTML = MetricPctColors.htmlFor(kind, n, { decimals: 0, empty: '—' });
                return;
            }
            el.textContent = Math.round(n) + '%';
        }

        function stdPrcPaintMoney(id, value) {
            const el = document.getElementById(id);
            if (!el) return;
            el.style.background = '';
            el.style.color = '';
            const n = Number(value);
            el.innerHTML = (isFinite(n) && n > 0)
                ? ('$' + n.toFixed(2))
                : '<span class="text-muted">—</span>';
        }

        function paintStdPrcLmpMetrics(data) {
            if (!data) {
                stdPrcLmpMetricIds.forEach(stdPrcMetricDash);
                return;
            }
            stdPrcPaintPct('stdPrcAvgGpft', 'gpft', data.gpft);
            stdPrcPaintPct('stdPrcAvgGroi', 'groi', data.groi);
            stdPrcPaintPct('stdPrcAvgNpft', 'npft', data.npft);
            stdPrcPaintPct('stdPrcAvgNroi', 'nroi', data.nroi);
            stdPrcPaintMoney('stdPrcOvLmp', data.ov_lmp);
            stdPrcPaintMoney('stdPrcAvgLmp', data.avg_lmp);
            stdPrcPaintMoney('stdPrcMyLmp', data.my_lmp);
            stdPrcPaintMoney('stdPrcAvgPrice', data.avg_price);
            const diffEl = document.getElementById('stdPrcDiff');
            const pct = Number(data.diff);
            if (!diffEl) return;
            if (data.diff == null || data.diff === '' || !isFinite(pct)) {
                stdPrcMetricDash('stdPrcDiff');
                return;
            }
            let bg = '#ff00ff';
            if (pct < 0) bg = '#dc3545';
            else if (pct < 10) bg = '#28a745';
            else if (pct <= 20) bg = '#ffc107';
            diffEl.style.background = bg;
            diffEl.style.color = '#000';
            diffEl.textContent = Math.round(pct) + '%';
        }

        function loadStdPrcLmpMetrics(sku) {
            const key = String(sku || '').trim().toUpperCase();
            if (!key) {
                paintStdPrcLmpMetrics(null);
                return;
            }
            if (stdPrcLmpCache[key]) {
                paintStdPrcLmpMetrics(stdPrcLmpCache[key]);
                return;
            }
            stdPrcLmpMetricIds.forEach(function(id) {
                const el = document.getElementById(id);
                if (!el) return;
                el.style.background = '';
                el.style.color = '';
                el.textContent = '…';
            });
            if (stdPrcLmpXhr && typeof stdPrcLmpXhr.abort === 'function') stdPrcLmpXhr.abort();
            stdPrcLmpXhr = $.ajax({
                url: '/lmp-overall/sku-metrics',
                method: 'GET',
                data: { sku: sku },
                headers: { 'Accept': 'application/json' }
            }).done(function(res) {
                if (String(stdPrcEditState.sku || '').trim().toUpperCase() !== key) return;
                if (!res || !res.success) {
                    paintStdPrcLmpMetrics(null);
                    return;
                }
                stdPrcLmpCache[key] = res;
                paintStdPrcLmpMetrics(res);
            }).fail(function(xhr) {
                if (xhr && xhr.statusText === 'abort') return;
                if (String(stdPrcEditState.sku || '').trim().toUpperCase() !== key) return;
                paintStdPrcLmpMetrics(null);
            });
        }

        function openStdPrcEditModal(sku) {
            const key = String(sku || '').trim();
            if (!key) return;
            const row = getAmazonTabulatorRowDataBySku(key);
            stdPrcEditState.sku = key;
            stdPrcEditState.rowData = row || null;
            let sp = null;
            if (row) {
                const std = parseFloat(row.STANDARD_PRICE);
                if (isFinite(std) && std > 0) sp = std;
            }
            stdPrcEditState.lastSaved = sp;
            $('#stdPrcEditSku').text(key);
            $('#stdPrcEditMsg').text('');
            $('#stdPrcEditInput').val(sp != null ? sp.toFixed(2) : '');
            refreshStdPrcEditMetrics();
            loadStdPrcLmpMetrics(key);
            const el = document.getElementById('stdPrcEditModal');
            if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;
            bootstrap.Modal.getOrCreateInstance(el).show();
            setTimeout(function() {
                const input = document.getElementById('stdPrcEditInput');
                if (input) {
                    input.focus();
                    input.select();
                }
            }, 200);
        }

        function saveStdPrcEditModal(closeAfter) {
            const sku = stdPrcEditState.sku;
            const sp = parseFloat($('#stdPrcEditInput').val());
            if (!sku || !isFinite(sp) || sp <= 0) return;
            if (stdPrcEditState.lastSaved != null && Math.abs(stdPrcEditState.lastSaved - sp) < 0.0001) {
                if (closeAfter) {
                    const el = document.getElementById('stdPrcEditModal');
                    if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                        bootstrap.Modal.getOrCreateInstance(el).hide();
                    }
                }
                return;
            }
            stdPrcEditState.lastSaved = sp;
            $('#stdPrcEditMsg').text('Saving…');
            $.ajax({
                url: '/save-amazon-sprice',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    sku: sku,
                    sprice: sp,
                    is_standard_price: 1
                },
                success: function(response) {
                    const std = parseFloat(response.data);
                    const saved = (isFinite(std) && std > 0) ? std : sp;
                    stdPrcEditState.lastSaved = saved;
                    const primary = applyStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                    if (primary) stdPrcEditState.rowData = primary.getData();
                    refreshStdPrcEditMetrics();
                    if (typeof amzScheduleRuleSpriceSync === 'function') {
                        amzScheduleRuleSpriceSync({ force: true, delay: 200 });
                    }
                    const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                    $('#stdPrcEditMsg').text(n > 1 ? ('Saved for ' + n + ' linked SKUs') : 'Saved');
                    if (typeof showToast === 'function') {
                        showToast('success', n > 1
                            ? ('Std Prc saved for ' + n + ' linked SKUs')
                            : 'Std Prc saved');
                    }
                    if (closeAfter) {
                        const el = document.getElementById('stdPrcEditModal');
                        if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                            bootstrap.Modal.getOrCreateInstance(el).hide();
                        }
                    }
                },
                error: function() {
                    stdPrcEditState.lastSaved = null;
                    $('#stdPrcEditMsg').text('Failed to save');
                    if (typeof showToast === 'function') {
                        showToast('error', 'Failed to save Std Prc');
                    }
                }
            });
        }

        const linkedSkuAddUrl = @json(route('sku.link.lmp.linked-skus.add'));
        const linkedSkuBulkLinkUrl = @json(route('sku.link.lmp.linked-skus.bulk-link'));
        const linkedSkuRemoveUrl = @json(route('sku.link.lmp.linked-skus.remove'));
        const filteredSkusUrl = @json(route('sku.link.lmp.filtered-skus'));
        const skuLinkLmpCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        let linkedSkuModal = null;
        let linkedSkuModalRow = null;
        let linkedSkuModalSelectedSkus = new Set();
        let linkedSkuSuggestionTimer = null;
        let linkedSkuSuggestionRequestId = 0;

        function rowSkuForLinkLmp(rowData) {
            return String(rowData?.['(Child) sku'] || rowData?.sku || '').trim();
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        }

        function escapeHtmlAttr(text) {
            return escapeHtml(text).replace(/"/g, '&quot;');
        }

        function linkedLmpSkuFormatter(cell) {
            const row = cell.getRow().getData();
            if (row.is_parent_summary) {
                return '';
            }

            const rowSku = rowSkuForLinkLmp(row);
            let skus = row.linked_lmp_skus || [];
            if (typeof skus === 'string') {
                try { skus = JSON.parse(skus) || []; } catch (e) { skus = []; }
            }
            if (!Array.isArray(skus)) {
                skus = [];
            }
            if (!skus.length && rowSku) {
                skus = [rowSku];
            }

            const seenSkuNorms = new Set();
            skus = skus.filter(function (sku) {
                const norm = String(sku || '').trim().toUpperCase();
                if (!norm || seenSkuNorms.has(norm)) {
                    return false;
                }
                seenSkuNorms.add(norm);
                return true;
            });

            const badges = skus.length
                ? skus.map(function (sku) {
                    const skuText = String(sku || '').trim();
                    const isSelf = skuText.toUpperCase() === rowSku.toUpperCase();
                    const removeBtn = isSelf
                        ? ''
                        : `<button type="button" class="btn-close sku-link-lmp-remove"
                            data-linked-sku="${escapeHtmlAttr(skuText)}" aria-label="Remove link to ${escapeHtmlAttr(skuText)}"></button>`;
                    return `<span class="linked-sku-badge-wrap badge bg-info-subtle text-dark border me-1 mb-1">
                        <span class="linked-sku-badge">${escapeHtml(skuText)}</span>${removeBtn}
                    </span>`;
                }).join('')
                : '<span class="text-muted fst-italic">No SKUs</span>';

            return `<div class="d-flex flex-wrap align-items-start py-1" style="line-height:1.6;">${badges}</div>`;
        }

        function linkedLmpSkuAddFormatter(cell) {
            const row = cell.getRow().getData();
            if (row.is_parent_summary) {
                return '';
            }
            const rowSku = rowSkuForLinkLmp(row);
            if (!rowSku) {
                return '';
            }
            return `<div class="d-flex align-items-center justify-content-center py-1">
                <button type="button" class="btn btn-sm btn-outline-primary sku-link-lmp-add-btn"
                    title="Link another SKU" style="padding:2px 8px;" data-sku="${escapeHtmlAttr(rowSku)}">
                    <i class="mdi mdi-plus"></i>
                </button>
            </div>`;
        }

        function applyAffectedLinkedSkuRows(affected) {
            if (!table || !Array.isArray(affected)) {
                return;
            }

            const bySku = {};
            affected.forEach(function (item) {
                if (item?.sku) {
                    bySku[item.sku] = item.linked_lmp_skus || [];
                }
            });

            table.getRows().forEach(function (row) {
                const data = row.getData();
                const sku = rowSkuForLinkLmp(data);
                if (!Object.prototype.hasOwnProperty.call(bySku, sku)) {
                    return;
                }
                row.update({ linked_lmp_skus: bySku[sku] });
            });

            table.replaceData();
        }

        function removeLinkedSkuFromRow(rowData, linkedSku) {
            const sku = rowSkuForLinkLmp(rowData);
            const target = String(linkedSku || '').trim();
            if (!sku || !target) {
                return;
            }

            if (!confirm(`Remove LMP link between "${sku}" and "${target}"?`)) {
                return;
            }

            fetch(linkedSkuRemoveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': skuLinkLmpCsrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ sku: sku, linked_sku: target }),
            })
            .then(function (res) { return res.json(); })
            .then(function (response) {
                if (!response.success) {
                    throw new Error(response.message || 'Could not remove linked SKU.');
                }
                applyAffectedLinkedSkuRows(response.affected);
            })
            .catch(function (err) {
                alert(err.message || 'Could not remove linked SKU.');
            });
        }

        function updateLinkedSkuSelectedSummary() {
            const wrap = document.getElementById('sku-link-lmp-selected-wrap');
            const listEl = document.getElementById('sku-link-lmp-selected-skus');
            const countEl = document.getElementById('sku-link-lmp-selected-count');
            const saveLabel = document.getElementById('sku-link-lmp-save-btn-label');
            const selected = Array.from(linkedSkuModalSelectedSkus);

            if (countEl) {
                countEl.textContent = String(selected.length);
            }
            if (saveLabel) {
                saveLabel.textContent = selected.length > 1
                    ? 'Link ' + selected.length + ' SKUs'
                    : 'Link SKU(s)';
            }
            if (!wrap || !listEl) {
                return;
            }

            if (!selected.length) {
                wrap.classList.add('d-none');
                listEl.innerHTML = '';
                return;
            }

            wrap.classList.remove('d-none');
            listEl.innerHTML = selected.map(function (sku) {
                return `<span class="sku-link-lmp-selected-chip">
                    ${escapeHtml(sku)}
                    <button type="button" class="sku-link-lmp-selected-remove" data-sku="${escapeHtmlAttr(sku)}" title="Remove">&times;</button>
                </span>`;
            }).join('');
        }

        function renderLinkedSkuSuggestions(term) {
            const wrap = document.getElementById('sku-link-lmp-suggestions');
            if (!wrap) {
                return;
            }

            const query = String(term || '').trim();
            if (!query) {
                wrap.classList.add('d-none');
                wrap.innerHTML = '';
                return;
            }

            clearTimeout(linkedSkuSuggestionTimer);
            linkedSkuSuggestionTimer = setTimeout(function () {
                const requestId = ++linkedSkuSuggestionRequestId;
                fetch(`${filteredSkusUrl}?sku=${encodeURIComponent(query)}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                })
                .then(function (res) { return res.json(); })
                .then(function (response) {
                    if (requestId !== linkedSkuSuggestionRequestId) {
                        return;
                    }
                    if (!response.success) {
                        throw new Error(response.message || 'Could not search SKUs.');
                    }

                    const currentSku = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();
                    const existing = new Set(
                        (Array.isArray(linkedSkuModalRow?.linked_lmp_skus) ? linkedSkuModalRow.linked_lmp_skus : [])
                            .map(function (sku) { return String(sku || '').trim().toUpperCase(); })
                    );

                    const matches = (Array.isArray(response.skus) ? response.skus : [])
                        .map(function (sku) { return String(sku || '').trim(); })
                        .filter(function (sku) {
                            const norm = sku.toUpperCase();
                            return sku && norm !== currentSku && !existing.has(norm);
                        })
                        .slice(0, 12);

                    if (!matches.length) {
                        wrap.classList.add('d-none');
                        wrap.innerHTML = '';
                        return;
                    }

                    wrap.classList.remove('d-none');
                    wrap.innerHTML = matches.map(function (sku) {
                        const checked = linkedSkuModalSelectedSkus.has(sku);
                        return `<label class="list-group-item list-group-item-action py-2 sku-link-lmp-suggestion-item d-flex align-items-center gap-2 mb-0">
                            <input type="checkbox" class="form-check-input sku-link-lmp-suggestion-cb"
                                value="${escapeHtmlAttr(sku)}" ${checked ? 'checked' : ''}>
                            <span class="flex-grow-1">${escapeHtml(sku)}</span>
                        </label>`;
                    }).join('');
                })
                .catch(function () {
                    if (requestId !== linkedSkuSuggestionRequestId) {
                        return;
                    }
                    wrap.classList.add('d-none');
                    wrap.innerHTML = '';
                });
            }, 200);
        }

        function getLinkedSkuModalSelections() {
            const selected = Array.from(linkedSkuModalSelectedSkus);
            const inputVal = String(document.getElementById('sku-link-lmp-input')?.value || '').trim();
            const sourceNorm = rowSkuForLinkLmp(linkedSkuModalRow).toUpperCase();

            if (inputVal && inputVal.toUpperCase() !== sourceNorm) {
                const alreadySelected = selected.some(function (sku) {
                    return sku.toUpperCase() === inputVal.toUpperCase();
                });
                if (!alreadySelected) {
                    selected.push(inputVal);
                }
            }

            return selected;
        }

        function openLinkedSkuModal(rowData) {
            if (!linkedSkuModal || !rowSkuForLinkLmp(rowData)) {
                return;
            }

            linkedSkuModalRow = rowData;
            linkedSkuModalSelectedSkus = new Set();
            document.getElementById('sku-link-lmp-source').textContent = rowSkuForLinkLmp(rowData);
            const input = document.getElementById('sku-link-lmp-input');
            input.value = '';
            renderLinkedSkuSuggestions('');
            updateLinkedSkuSelectedSummary();
            linkedSkuModal.show();
            setTimeout(function () { input?.focus(); }, 200);
        }

        function saveLinkedSkuFromModal() {
            const sourceSku = rowSkuForLinkLmp(linkedSkuModalRow);
            if (!sourceSku) {
                return;
            }

            const toLink = getLinkedSkuModalSelections();
            if (!toLink.length) {
                alert('Select one or more SKUs from the list, or enter a SKU to link.');
                return;
            }

            const allSkus = [sourceSku].concat(toLink);
            const uniqueSkus = [];
            const seen = new Set();
            allSkus.forEach(function (sku) {
                const norm = String(sku || '').trim().toUpperCase();
                if (!norm || seen.has(norm)) {
                    return;
                }
                seen.add(norm);
                uniqueSkus.push(String(sku).trim());
            });

            if (uniqueSkus.length < 2) {
                alert('Select at least one SKU to link.');
                return;
            }

            const btn = document.getElementById('sku-link-lmp-save-btn');
            const original = btn?.innerHTML || '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Linking...';
            }

            const isBulk = uniqueSkus.length > 2 || toLink.length > 1;
            const fetchPromise = isBulk
                ? fetch(linkedSkuBulkLinkUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': skuLinkLmpCsrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ skus: uniqueSkus }),
                })
                : fetch(linkedSkuAddUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': skuLinkLmpCsrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        sku: sourceSku,
                        linked_sku: toLink[0],
                    }),
                });

            fetchPromise
            .then(function (res) { return res.json(); })
            .then(function (response) {
                if (!response.success) {
                    throw new Error(response.message || 'Could not link SKU(s).');
                }
                linkedSkuModalSelectedSkus = new Set();
                linkedSkuModal?.hide();
                applyAffectedLinkedSkuRows(response.affected);
            })
            .catch(function (err) {
                alert(err.message || 'Could not link SKU(s).');
            })
            .finally(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = original;
                }
            });
        }

        $(document).ready(function() {
            if (typeof initAmazonPefPromoUi === 'function') {
                initAmazonPefPromoUi();
            }
            if (typeof ensureAmzKpiDots === 'function') ensureAmzKpiDots();
            if (typeof loadAmzBadgePrevDay === 'function') loadAmzBadgePrevDay();

            // Sold filter badge click handlers (toggle: click again returns to "show all")
            // Keeps #sold-filter dropdown as the single source of truth.
            $('.sold-filter-badge').on('click', function(e) {
                if ($(e.target).closest('.summary-trend-dot').length) return;
                const filter = $(this).data('filter');
                // "Sold >0" badge → 'sold', "0 Sold" badge → 'zero'
                const targetVal = (filter === 'zero') ? 'zero' : 'sold';
                const current = $('#sold-filter').val();
                $('#sold-filter').val(current === targetVal ? 'all' : targetVal);
                applyFilters();
            });

            // Price = LMP badge: toggle filter (clears the other LMP badge filters)
            // S PRC = LMP badge: same behavior
            $('#amazon-sprice-eq-lmp-badge').on('click', function() {
                spriceEqLmpFilterActive = !spriceEqLmpFilterActive;
                if (spriceEqLmpFilterActive) {
                    priceEqLmpFilterActive = false;
                    lmpMissingFilterActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    blueTriangleFilterActive = false;
                    clearanceFilterActive = false;
                    [
                        [window.LmpMissingBadge, 'amazon-lmp-missing-badge'],
                        [window.PriceGtLmpBadge, 'amazon-price-gt-lmp-badge'],
                        [window.PriceLt80LmpBadge, 'amazon-price-lt80-lmp-badge']
                    ].forEach(function(pair) {
                        if (pair[0] && typeof pair[0].setOutline === 'function') {
                            pair[0].setOutline(document.getElementById(pair[1]), false);
                        }
                    });
                }
                applyFilters();
                syncAmazonBlueTriangleBadgeState();
            });

            $('#amazon-price-eq-lmp-badge').on('click', function() {
                priceEqLmpFilterActive = !priceEqLmpFilterActive;
                if (priceEqLmpFilterActive) {
                    spriceEqLmpFilterActive = false;
                    lmpMissingFilterActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    blueTriangleFilterActive = false;
                    clearanceFilterActive = false;
                    [
                        [window.LmpMissingBadge, 'amazon-lmp-missing-badge'],
                        [window.PriceGtLmpBadge, 'amazon-price-gt-lmp-badge'],
                        [window.PriceLt80LmpBadge, 'amazon-price-lt80-lmp-badge']
                    ].forEach(function(pair) {
                        if (pair[0] && typeof pair[0].setOutline === 'function') {
                            pair[0].setOutline(document.getElementById(pair[1]), false);
                        }
                    });
                }
                applyFilters();
                syncAmazonBlueTriangleBadgeState();
            });

            $('#amazon-blue-triangle-badge').on('click', function() {
                blueTriangleFilterActive = !blueTriangleFilterActive;
                if (blueTriangleFilterActive) {
                    lmpMissingFilterActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    priceEqLmpFilterActive = false;
                    spriceEqLmpFilterActive = false;
                    clearanceFilterActive = false;
                }
                applyFilters();
                syncAmazonBlueTriangleBadgeState();
            });
            $('#amazon-clearance-badge').on('click', function() {
                clearanceFilterActive = !clearanceFilterActive;
                if (clearanceFilterActive) {
                    blueTriangleFilterActive = false;
                    lmpMissingFilterActive = false;
                    priceGtLmpFilterActive = false;
                    priceLt80LmpFilterActive = false;
                    priceEqLmpFilterActive = false;
                    spriceEqLmpFilterActive = false;
                    if (window.LmpMissingBadge && typeof LmpMissingBadge.setOutline === 'function') {
                        LmpMissingBadge.setOutline(document.getElementById('amazon-lmp-missing-badge'), false);
                    }
                    if (window.PriceGtLmpBadge && typeof PriceGtLmpBadge.setOutline === 'function') {
                        PriceGtLmpBadge.setOutline(document.getElementById('amazon-price-gt-lmp-badge'), false);
                    }
                    if (window.PriceLt80LmpBadge && typeof PriceLt80LmpBadge.setOutline === 'function') {
                        PriceLt80LmpBadge.setOutline(document.getElementById('amazon-price-lt80-lmp-badge'), false);
                    }
                }
                applyFilters();
                syncAmazonBlueTriangleBadgeState();
            });
            if (window.LmpMissingBadge) {
                LmpMissingBadge.bind({
                    badge: '#amazon-lmp-missing-badge',
                    getActive: function() { return lmpMissingFilterActive; },
                    onToggle: function(on) {
                        lmpMissingFilterActive = on;
                        if (on) { blueTriangleFilterActive = false; clearanceFilterActive = false; priceEqLmpFilterActive = false; spriceEqLmpFilterActive = false; }
                        applyFilters();
                        syncAmazonBlueTriangleBadgeState();
                    }
                });
            }
            if (window.PriceGtLmpBadge) {
                PriceGtLmpBadge.bind({
                    badge: '#amazon-price-gt-lmp-badge',
                    getActive: function() { return priceGtLmpFilterActive; },
                    onToggle: function(on) {
                        priceGtLmpFilterActive = on;
                        if (on) { blueTriangleFilterActive = false; clearanceFilterActive = false; priceEqLmpFilterActive = false; spriceEqLmpFilterActive = false; }
                        applyFilters();
                        syncAmazonBlueTriangleBadgeState();
                    }
                });
            }
            if (window.PriceLt80LmpBadge) {
                PriceLt80LmpBadge.bind({
                    badge: '#amazon-price-lt80-lmp-badge',
                    getActive: function() { return priceLt80LmpFilterActive; },
                    onToggle: function(on) {
                        priceLt80LmpFilterActive = on;
                        if (on) { blueTriangleFilterActive = false; clearanceFilterActive = false; priceEqLmpFilterActive = false; spriceEqLmpFilterActive = false; }
                        applyFilters();
                        syncAmazonBlueTriangleBadgeState();
                    }
                });
            }

            // Discount type dropdown change handler
            $('#discount-type-select').on('change', function() {
                const type = $(this).val();
                const $input = $('#discount-percentage-input');
                
                if (type === 'percentage') {
                    $input.attr('placeholder', 'Enter percentage');
                    $input.attr('max', '100');
                } else {
                    $input.attr('placeholder', 'Enter value');
                    $input.removeAttr('max');
                }
            });

            // Price % (Decrease / Increase / Same Price) — uses leftmost row_select column
            function exitPricePctMode() {
                decreaseModeActive = false;
                increaseModeActive = false;
                samePriceModeActive = false;
                targetSnroiModeActive = false;
                targetSgroiModeActive = false;
                $('#discount-input-container').hide();
                $('#price-pct-btn').removeClass('btn-danger btn-warning btn-success btn-info').addClass('btn-primary')
                    .html('<i class="fas fa-percent"></i> Prc Mode');
                $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply');
                $('#discount-type-select-wrap').show();
                $('#discount-input-label').text('By how much:');
                $('#discount-percentage-input')
                    .attr('placeholder', 'e.g. 10 or 2.50')
                    .attr('title', 'Enter % or $ amount to decrease/increase price');
                updateSelectedCount();
            }

            function setPricePctMode(mode) {
                if (mode === 'cancel') {
                    exitPricePctMode();
                    return;
                }

                decreaseModeActive = (mode === 'decrease');
                increaseModeActive = (mode === 'increase');
                samePriceModeActive  = (mode === 'same');
                targetSnroiModeActive = (mode === 'target_snroi');
                targetSgroiModeActive = (mode === 'target_sgroi');
                $('#discount-input-container').show();
                $('#discount-percentage-input').val('');

                if (mode === 'decrease') {
                    $('#discount-type-select-wrap').show();
                    $('#discount-input-label').text('By how much:');
                    $('#discount-percentage-input')
                        .attr('placeholder', 'e.g. 10 or 2.50')
                        .attr('title', 'Enter % or $ amount to decrease price');
                    $('#price-pct-btn').removeClass('btn-primary btn-success btn-info').addClass('btn-warning')
                        .html('<i class="fas fa-minus-circle"></i> Decrease');
                    $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply Decrease');
                } else if (mode === 'increase') {
                    $('#discount-type-select-wrap').show();
                    $('#discount-input-label').text('By how much:');
                    $('#discount-percentage-input')
                        .attr('placeholder', 'e.g. 10 or 2.50')
                        .attr('title', 'Enter % or $ amount to increase price');
                    $('#price-pct-btn').removeClass('btn-primary btn-warning btn-info').addClass('btn-success')
                        .html('<i class="fas fa-plus-circle"></i> Increase');
                    $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply Increase');
                } else if (mode === 'same') {
                    $('#discount-type-select-wrap').hide();
                    $('#discount-input-label').text('Same Price ($):');
                    $('#discount-percentage-input')
                        .attr('placeholder', 'Enter price (e.g. 19.99)')
                        .attr('title', 'This single price will be applied to every selected SKU');
                    $('#price-pct-btn').removeClass('btn-primary btn-warning btn-success').addClass('btn-info')
                        .html('<i class="fas fa-equals"></i> Same Price');
                    $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply Same Price');
                } else if (mode === 'target_snroi' || mode === 'target_sgroi') {
                    const lbl = (mode === 'target_snroi') ? 'SNROI' : 'SGROI';
                    $('#discount-type-select-wrap').hide();
                    $('#discount-input-label').text('Target ' + lbl + ' (%):');
                    $('#discount-percentage-input')
                        .attr('placeholder', 'e.g. 25 (can be negative)')
                        .attr('title', 'S PRC of every selected SKU is set so that ' + lbl + '% equals this value, then saved');
                    $('#price-pct-btn').removeClass('btn-primary btn-warning btn-success btn-info').addClass('btn-info')
                        .html('<i class="fas fa-bullseye"></i> Target ' + lbl + '%');
                    $('#apply-discount-btn').html('<i class="fas fa-check"></i> Apply Target ' + lbl + '%');
                }
                updateSelectedCount();
            }

            $(document).on('click', '#price-pct-dropdown a[data-mode]', function(e) {
                e.preventDefault();
                const mode = $(this).data('mode');
                setPricePctMode(mode);
            });

            // Single updateSelectedCount — bulk badge + Prc Mode label (merged select column)
            function updateSelectedCount() {
                const selectedCount = selectedRows.size;
                if (selectedCount > 0) {
                    $('#selected-rows-count').text(selectedCount + ' selected').show();
                    $('#clear-selection-btn').show();
                    $('#bulk-actions-container').show();
                } else {
                    $('#selected-rows-count').hide();
                    $('#clear-selection-btn').hide();
                    $('#bulk-actions-container').hide();
                }
                // Manual Push S PRC button is always visible; the badge shows how many SKUs are selected ("All" = nothing selected -> pushes the whole current view)
                $('#amz-manual-sprice-push-count').text(selectedCount > 0 ? selectedCount : 'All');
                if (decreaseModeActive || increaseModeActive || samePriceModeActive || targetSnroiModeActive || targetSgroiModeActive) {
                    $('#discount-input-container').show();
                }
                $('#selected-skus-count').text(
                    selectedCount > 0
                        ? '(' + selectedCount + ' SKU' + (selectedCount > 1 ? 's' : '') + ' selected)'
                        : '(select SKUs in table)'
                );
            }

            // Clear SPRICE button
            $('#clear-sprice-btn').on('click', function() {
                clearSpriceForSelected();
            });

            // Clear SPRICE for selected SKUs
            function clearSpriceForSelected() {
                if (selectedSkus.size === 0) {
                    showToast('error', 'Please select SKUs first');
                    return;
                }

                if (!confirm(`Are you sure you want to clear SPRICE for ${selectedSkus.size} selected SKU(s)?`)) {
                    return;
                }

                let clearedCount = 0;
                const updates = [];

                // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs:
                // they stay blank and are not re-saved until the page reloads or the ON rule is switched.
                const clearedSet = window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());

                // Iterate rows and clear SPRICE where selected ('all' = also rows hidden by a filter)
                table.getRows('all').forEach(row => {
                    const rowData = row.getData();
                    const sku = rowData['(Child) sku'];
                    if (sku && selectedSkus.has(sku)) {
                        clearedSet.add(String(sku).trim().toUpperCase());
                        // Also the full-data copy the page re-reads when it redraws.
                        (allTableData || []).some(function(r) {
                            if (String((r && r['(Child) sku']) || '').trim().toUpperCase() !== String(sku).trim().toUpperCase()) return false;
                            r.SPRICE = 0; r.has_custom_sprice = false; r._amz_persisted_sprice = 0;
                            return true;
                        });
                        // Clear in table
                        row.update({
                            SPRICE: 0,
                            SGPFT: 0,
                            'Spft%': 0,
                            SROI: 0,
                            SGROI: 0,
                            SPRICE_STATUS: null,
                            has_custom_sprice: false,
                            _amz_persisted_sprice: 0
                        });
                        try { row.reformat(); } catch (e) { /* ignore */ }

                        updates.push({ sku: sku, sprice: 0 });
                        clearedCount++;
                    }
                });

                if (updates.length > 0) {
                    // Send to server to persist
                    $.ajax({
                        url: '/amazon-clear-sprice',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        data: { updates: updates },
                        success: function(response) {
                            showToast('success', `SPRICE cleared for ${clearedCount} SKU(s)`);
                        },
                        error: function(xhr) {
                            console.error('Failed to clear SPRICE:', xhr);
                            showToast('error', 'Failed to clear SPRICE data');
                        }
                    });
                } else {
                    showToast('warning', 'No SPRICE values to clear for selected SKUs');
                }
            }

            // Helper: round to retail (.99 endings)
            function roundToRetailPrice(price) {
                if (price < 20.99) {
                    return +price.toFixed(2);
                }
                const roundedDollar = Math.ceil(price);
                return +(roundedDollar - 0.01).toFixed(2);
            }
            // Helper: round to retail (.49 endings) — use when .99 would match current price so S PRC stays visible
            function roundToRetailPrice49(price) {
                if (price < 20.99) {
                    return +price.toFixed(2);
                }
                const roundedDollar = Math.ceil(price);
                return +(roundedDollar - 0.51).toFixed(2);
            }

            /** Wipe SPRICE = 0, then insert the discounted or LMP-capped price. */
            function amazonPersistClearThenSave(sku, fill, row) {
                let toSave = parseFloat(fill);
                if (!(toSave > 0)) toSave = 0;
                else if (row && typeof row.getData === 'function') {
                    toSave = amazonCapSpriceToLmp(row.getData(), toSave);
                }
                if (row && typeof row.update === 'function') {
                    row.update({ SPRICE: 0, has_custom_sprice: false, SGPFT: 0, SGROI: 0, SROI: 0, 'Spft%': 0 });
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                const token = $('meta[name="csrf-token"]').attr('content');
                const deferred = $.Deferred();
                const wipe = $.ajax({
                    url: '/save-amazon-sprice',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token },
                    data: { sku: sku, sprice: 0, _token: token }
                });
                wipe.always(function() {
                    $.ajax({
                        url: '/save-amazon-sprice',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token },
                        data: { sku: sku, sprice: toSave, _token: token }
                    }).done(function(res) {
                        if (row && typeof row.update === 'function') {
                            const saved = (res && res.data != null && res.data !== '') ? res.data : toSave;
                            row.update({ _amz_persisted_sprice: saved });
                        }
                        deferred.resolve(res);
                    }).fail(function(xhr) {
                        deferred.reject(xhr);
                    });
                });
                return deferred.promise();
            }
            window.amazonPersistClearThenSave = amazonPersistClearThenSave;

            // Apply Discount/Increase/Same-Price Button
            $('#apply-discount-btn').on('click', function() {
                const rawInput = $('#discount-percentage-input').val();
                const inputValue = parseFloat(String(rawInput).replace(',', '.'));
                
                if (rawInput === '' || rawInput == null) {
                    showToast('error', samePriceModeActive ? 'Please enter a price' : ((targetSnroiModeActive || targetSgroiModeActive) ? 'Please enter the target %' : 'Please enter a value (% or $)'));
                    return;
                }
                const targetModeOn = targetSnroiModeActive || targetSgroiModeActive;
                if (isNaN(inputValue) || (!targetModeOn && inputValue < 0)) {
                    showToast('error', 'Please enter a valid positive number');
                    return;
                }
                
                const discountType = $('#discount-type-select').val();
                if (!samePriceModeActive && !targetModeOn && discountType === 'percentage' && inputValue > 100) {
                    showToast('error', 'Percentage cannot exceed 100');
                    return;
                }
                
                if (selectedSkus.size === 0) {
                    showToast('error', 'Please select at least one SKU');
                    return;
                }
                
                if (!decreaseModeActive && !increaseModeActive && !samePriceModeActive && !targetModeOn) {
                    showToast('error', 'Please activate Decrease, Increase, Same Price, Target SNROI% or Target SGROI% mode first');
                    return;
                }
                
                const mode = targetSnroiModeActive ? 'target_snroi'
                    : (targetSgroiModeActive ? 'target_sgroi'
                    : (samePriceModeActive ? 'same' : (increaseModeActive ? 'increase' : 'decrease')));
                const isTargetMode = (mode === 'target_snroi' || mode === 'target_sgroi');
                const modeActionText = function(m) {
                    return m === 'same' ? 'Same Price'
                        : (m === 'increase' ? 'Increase'
                        : (m === 'target_snroi' ? 'Target SNROI%'
                        : (m === 'target_sgroi' ? 'Target SGROI%' : 'Discount')));
                };
                let successCount = 0;
                let errorCount = 0;
                let totalToProcess = selectedSkus.size;
                
                // Disable button during processing
                $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');
                
                // Process each selected SKU
                selectedSkus.forEach(sku => {
                    // Try to find the row - it might be on a different page
                    let row = null;
                    table.getRows().forEach(r => {
                        if (r.getData()['(Child) sku'] === sku) {
                            row = r;
                        }
                    });
                    
                    if (row) {
                        const rowData = row.getData();
                        const originalPrice = parseFloat(rowData.price) || 0;
                        
                        // Same Price mode applies even when the live price column is empty.
                        if (mode === 'same' || isTargetMode || originalPrice > 0) {
                            let newPrice;

                            if (isTargetMode) {
                                // Solve S PRC so SNROI% / SGROI% hits the target (same formulas as the SNROI% / SGROI% columns).
                                newPrice = amazonPriceForTargetRoi(rowData, inputValue, mode === 'target_snroi' ? 'snroi' : 'sgroi');
                                if (!(newPrice > 0)) {
                                    errorCount++;
                                    if (successCount + errorCount === totalToProcess) {
                                        $('#apply-discount-btn').prop('disabled', false).html(`<i class="fas fa-check"></i> Apply ${modeActionText(mode)}`);
                                        showToast('error', `Applied to ${successCount} SKU${successCount > 1 ? 's' : ''}, ${errorCount} failed (missing LP or price not solvable for ${errorCount > 1 ? 'some SKUs' : 'a SKU'})`);
                                    }
                                    return;
                                }
                            } else if (mode === 'same') {
                                // One fixed price for every selected row, regardless of current price.
                                newPrice = Math.max(0.01, inputValue);
                            } else if (discountType === 'percentage') {
                                // Treat as percentage
                                const decimal = inputValue / 100;
                                if (mode === 'decrease') {
                                    newPrice = originalPrice * (1 - decimal);
                                } else {
                                    newPrice = originalPrice * (1 + decimal);
                                }
                            } else {
                                // Treat as fixed value ($)
                                if (mode === 'decrease') {
                                    newPrice = Math.max(0.01, originalPrice - inputValue);
                                } else {
                                    newPrice = originalPrice + inputValue;
                                }
                            }

                            // Round to retail .99; when that would match current price, use .49 so S PRC doesn’t show blank
                            // Target SNROI% / SGROI%: keep the exact price (cents) so the ROI lands on the target.
                            if (!isTargetMode) {
                                newPrice = roundToRetailPrice(newPrice);
                                if (mode !== 'same' && newPrice.toFixed(2) === originalPrice.toFixed(2)) {
                                    newPrice = roundToRetailPrice49(newPrice);
                                }
                            }
                            const newPriceNum = amazonCapSpriceToLmp(row.getData(), parseFloat(newPrice.toFixed(2)));
                            
                            amazonPersistClearThenSave(sku, newPriceNum, row)
                                .done(function(response) {
                                    successCount++;
                                    
                                    // Update row so SPRICE column shows the new value (use number so formatter works)
                                    const updateData = {
                                        'SPRICE': newPriceNum,
                                        'has_custom_sprice': true,
                                        'SPRICE_STATUS': response.SPRICE_STATUS != null ? response.SPRICE_STATUS : null
                                    };
                                    if (response.sgpft_percent !== undefined) {
                                        updateData['SGPFT'] = response.sgpft_percent;
                                    }
                                    if (response.spft_percent !== undefined) {
                                        updateData['Spft%'] = response.spft_percent;
                                    }
                                    if (response.sroi_percent !== undefined) {
                                        updateData['SROI'] = response.sroi_percent;
                                    }
                                    if (response.sgroi_percent !== undefined) {
                                        updateData['SGROI'] = response.sgroi_percent;
                                    }
                                    
                                    row.update(updateData);
                                    row.reformat();
                                    
                                    // Check if all requests are complete
                                    if (successCount + errorCount === totalToProcess) {
                                        const actionText = modeActionText(mode);
                                        $('#apply-discount-btn').prop('disabled', false).html(`<i class="fas fa-check"></i> Apply ${actionText}`);
                                        if (errorCount === 0) {
                                            showToast('success', `${actionText} applied successfully to ${successCount} SKU${successCount > 1 ? 's' : ''}`);
                                        } else {
                                            showToast('error', `Applied to ${successCount} SKU${successCount > 1 ? 's' : ''}, ${errorCount} failed`);
                                        }
                                    }
                                })
                                .fail(function() {
                                    errorCount++;
                                    if (successCount + errorCount === totalToProcess) {
                                        const actionText = modeActionText(mode);
                                        $('#apply-discount-btn').prop('disabled', false).html(`<i class="fas fa-check"></i> Apply ${actionText}`);
                                        showToast('error', `Applied to ${successCount} SKU${successCount > 1 ? 's' : ''}, ${errorCount} failed`);
                                    }
                                });
                        } else {
                            errorCount++;
                            if (successCount + errorCount === totalToProcess) {
                                const actionText = modeActionText(mode);
                                $('#apply-discount-btn').prop('disabled', false).html(`<i class="fas fa-check"></i> Apply ${actionText}`);
                                showToast('error', `Applied to ${successCount} SKU${successCount > 1 ? 's' : ''}, ${errorCount} failed`);
                            }
                        }
                    } else {
                        errorCount++;
                        if (successCount + errorCount === totalToProcess) {
                            const actionText = modeActionText(mode);
                            $('#apply-discount-btn').prop('disabled', false).html(`<i class="fas fa-check"></i> Apply ${actionText}`);
                            showToast('error', `Applied to ${successCount} SKU${successCount > 1 ? 's' : ''}, ${errorCount} failed`);
                        }
                    }
                });
            });

            // Allow Enter key to apply discount
            $('#discount-percentage-input').on('keypress', function(e) {
                if (e.which === 13) { // Enter key
                    $('#apply-discount-btn').click();
                }
            });

            @include('partials.amazon-decrease-rule', ['amazonDecRulePart' => 'script', 'amzRuleMode' => 'dec'])
            @include('partials.amazon-decrease-rule', ['amazonDecRulePart' => 'script', 'amzRuleMode' => 'inc'])

            /** CVR slab/trend helpers for toolbar filters (not tied to bulk SPRICE rules). */
            function amazonCvrIsZero(cvr) {
                const v = parseFloat(cvr);
                return !isFinite(v) || Math.abs(v) < 0.005;
            }

            function amazonRowCvrL30(rd) {
                if (!rd) return 0;
                const aL30 = parseFloat(rd['A_L30']) || 0;
                const sess30 = parseFloat(rd['Sess30']) || 0;
                if (sess30 <= 0) return 0;
                return (aL30 / sess30) * 100;
            }

            function amazonRowCvrL60(rd) {
                if (!rd) return 0;
                const aL60 = parseFloat(rd['units_ordered_l60']) || 0;
                const sess60 = parseFloat(rd['sessions_l60']) || 0;
                if (sess60 <= 0) return 0;
                return (aL60 / sess60) * 100;
            }

            function amazonCvrTrend(rd, tol) {
                const cvrL30 = amazonRowCvrL30(rd);
                const cvrL60 = amazonRowCvrL60(rd);
                const t = (tol != null && isFinite(tol)) ? tol : 0.1;
                if (cvrL30 > cvrL60 + t) return 'up';
                if (cvrL30 < cvrL60 - t) return 'down';
                return 'equal';
            }

            /** LT O CVR (%): overall CVR over the last 60 days, ads + organic. (A L30 + L60 orders) ÷ (Sess30 + Sess60) × 100. A SKU with no sessions has no lifetime CVR yet: it starts at 0%. */
            function amazonRowLtoCvr(rd) {
                if (!rd) return null;
                const sess = (parseFloat(rd['Sess30']) || 0) + (parseFloat(rd['sessions_l60']) || 0);
                if (sess <= 0) return 0;
                const units = (parseFloat(rd['A_L30']) || 0) + (parseFloat(rd['units_ordered_l60']) || 0);
                const n = (units / sess) * 100;
                return isFinite(n) ? n : null;
            }

            /** CVR vs LT O CVR: 1 = above the Up target, -1 = below the Down target (CVR Price Rule modal, default 20% each), 0 = within. No lifetime CVR (no sessions) starts from LT O CVR = 0%. */
            function amazonCvrVsLtoTrend(rd) {
                return amzCvrRuleTrendValue(rd, null);
            }

            function amazonCvrSlab(cvr, low, mid, high) {
                const v = parseFloat(cvr) || 0;
                const pinkAfter = high + 0.01;
                if (v <= low) return 'red';
                if (v <= mid) return 'blue';
                if (v <= pinkAfter) return 'green';
                return 'pink';
            }

            // Parent pricing modal: push SPRICE to Amazon only
            $(document).on('click', '.parent-pricing-modal-apply-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const $btn = $(this);
                if ($btn.prop('disabled')) return;
                const sku = $btn.attr('data-sku');
                const price = parseFloat($btn.attr('data-price'));
                if (!sku || !price || price <= 0 || isNaN(price)) {
                    showToast('error', 'Invalid SKU or price');
                    return;
                }
                const modalRow = (typeof table !== 'undefined' && table)
                    ? table.getRows().find(function(r) {
                        return String((r.getData()['(Child) sku'] || '')).trim() === String(sku).trim();
                    })
                    : null;
                if (modalRow && amazonListingPriceEqualsSprice(modalRow.getData(), price)) {
                    showToast('success', sku + ': Price already equals S PRC — left unchanged');
                    return;
                }
                $btn.prop('disabled', true);
                $btn.html('<i class="fas fa-clock fa-spin" style="color: black;"></i>');
                const asinModal = ($btn.attr('data-asin') || '').trim();
                const modalData = modalRow ? modalRow.getData() : null;
                const pushed = amazonYourAndSaleForPush(modalData, price);
                
                // Your Price stays Std when it is higher. Sale is S PRC.
                // Min is 5% under that Sale, so it cannot sit above the sale.
                $.ajax({
                    url: '/apply-amazon-price',
                    method: 'POST',
                    timeout: 120000,
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        sku: sku,
                        price: pushed.your,
                        sale_price: pushed.sale,
                        asin: asinModal || null,
                        push_shopify: false,
                        update_amazon_min_price: true
                    },
                    success: function(response) {
                        if (response.errors && response.errors.length > 0) {
                            const errorMsg = response.errors[0].message || 'Unknown error';
                            showToast('error', `Amz push failed: ${errorMsg}`);
                            const pk = $('#parentPricingBreakdownModal').data('amazonParentKey');
                            if (pk) {
                                showParentPricingBreakdownModal(pk);
                            }
                            return;
                        }
                        
                        let observation;
                        if (table) {
                            const tabRow = table.getRows().find(function(r) {
                                return (r.getData()['(Child) sku'] || '') === sku;
                            });
                            if (tabRow) {
                                observation = amazonApplyPushResponse(tabRow, response, pushed.sale);
                                window.updateAmazonSummary?.();
                            }
                        }
                        const minPush = response.min_price_push;
                        if (observation?.PRICE_PULL_STATUS === 'different') {
                            showToast('warning', `Submitted $${pushed.sale.toFixed(2)}. Amazon currently shows $${observation.price.toFixed(2)}.`);
                        } else if (observation?.PRICE_PULL_STATUS !== 'pulled') {
                            showToast('warning', 'Submitted to Amazon. The live offer is not confirmed yet.');
                        } else if (minPush && minPush.ok === false) {
                            const minErr = (minPush.errors && minPush.errors[0] && minPush.errors[0].message) || 'Unknown error';
                            showToast('warning', `Amz: Price $${Number(price).toFixed(2)} pushed for SKU: ${sku}, but min price failed: ${minErr}`);
                        } else {
                            showToast('success', `Amazon confirmed $${observation.price.toFixed(2)} for SKU: ${sku}`);
                        }
                        const pk = $('#parentPricingBreakdownModal').data('amazonParentKey');
                        if (pk) {
                            showParentPricingBreakdownModal(pk);
                        }
                    },
                    error: function(xhr) {
                        if (table) {
                            const tabRow = table.getRows().find(function(r) {
                                return (r.getData()['(Child) sku'] || '') === sku;
                            });
                            if (tabRow) {
                                const rowData = tabRow.getData();
                                rowData.SPRICE_STATUS = 'error';
                                tabRow.update(rowData);
                            }
                        }
                        const errorMsg = xhr.responseJSON?.errors?.[0]?.message || 'Unknown error';
                        showToast('error', `Amz push failed: ${errorMsg}`);
                        const pk = $('#parentPricingBreakdownModal').data('amazonParentKey');
                        if (pk) {
                            showParentPricingBreakdownModal(pk);
                        }
                    }
                });
            });

            $(document).on('dblclick', '.parent-pricing-modal-apply-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const $btn = $(this);
                const sku = $btn.attr('data-sku');
                const currentStatus = $btn.attr('data-status') || '';
                if (currentStatus === 'pushed') {
                    $.ajax({
                        url: '/update-sprice-status',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        data: { sku: sku, status: 'applied' },
                        success: function() {
                            if (table) {
                                const tabRow = table.getRows().find(function(r) {
                                    return (r.getData()['(Child) sku'] || '') === sku;
                                });
                                if (tabRow) {
                                    const rowData = tabRow.getData();
                                    rowData.SPRICE_STATUS = 'applied';
                                    tabRow.update(rowData);
                                }
                            }
                            showToast('success', 'Status updated to Applied');
                            const pk = $('#parentPricingBreakdownModal').data('amazonParentKey');
                            if (pk) {
                                showParentPricingBreakdownModal(pk);
                            }
                        },
                        error: function() {
                            showToast('error', 'Failed to update status');
                        }
                    });
                } else if (currentStatus === 'applied') {
                    showToast('info', 'Price is already marked as Applied');
                } else {
                    showToast('info', 'Please push the price first before marking as Applied');
                }
            });

            function saveParentModalSpriceFromInput($input) {
                if (!$input || !$input.length) return;
                const sku = $input.attr('data-sku');
                if (!sku || !table) return;
                let raw = String($input.val() || '').trim().replace(',', '.');
                const all = table.getData('all') || [];
                const rowData = all.find(function(x) {
                    return (x['(Child) sku'] || '') === sku;
                });
                if (!rowData) return;
                if (raw === '') {
                    const sp = parseFloat(rowData.SPRICE) || 0;
                    $input.val(sp > 0 ? sp.toFixed(2) : '');
                    return;
                }
                const num = parseFloat(raw);
                if (isNaN(num) || num <= 0) {
                    showToast('error', 'Enter a valid price greater than 0');
                    const sp = parseFloat(rowData.SPRICE) || 0;
                    $input.val(sp > 0 ? sp.toFixed(2) : '');
                    return;
                }
                const current = parseFloat(rowData.SPRICE) || 0;
                if (Math.abs(current - num) < 0.0001) return;

                $input.prop('disabled', true);
                const tabRow = table.getRows().find(function(r) {
                    return (r.getData()['(Child) sku'] || '') === sku;
                });
                amazonPersistClearThenSave(sku, amazonCapSpriceToLmp(rowData, num), tabRow || null)
                    .done(function(response) {
                        showToast('success', 'SPRICE updated successfully');
                        if (tabRow) {
                            const u = {
                                SPRICE: response.data || amazonCapSpriceToLmp(rowData, num),
                                has_custom_sprice: true
                            };
                            if (response.sgpft_percent !== undefined) {
                                u.SGPFT = response.sgpft_percent;
                            }
                            if (response.spft_percent !== undefined) {
                                u['Spft%'] = response.spft_percent;
                            }
                            if (response.sroi_percent !== undefined) {
                                u.SROI = response.sroi_percent;
                            }
                            if (response.sgroi_percent !== undefined) {
                                u.SGROI = response.sgroi_percent;
                            }
                            if (response.SPRICE_STATUS != null) {
                                u.SPRICE_STATUS = response.SPRICE_STATUS;
                            }
                            tabRow.update(u);
                        }
                        const pk = $('#parentPricingBreakdownModal').data('amazonParentKey');
                        if (pk) {
                            showParentPricingBreakdownModal(pk);
                        }
                        $input.prop('disabled', false);
                    })
                    .fail(function(xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Failed to update SPRICE';
                        showToast('error', msg);
                        const sp = parseFloat(rowData.SPRICE) || 0;
                        $input.val(sp > 0 ? sp.toFixed(2) : '');
                        $input.prop('disabled', false);
                    });
            }

            $(document).on('keydown', '.parent-modal-sprice-input', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    $(this).blur();
                }
            });

            $(document).on('blur', '.parent-modal-sprice-input', function() {
                saveParentModalSpriceFromInput($(this));
            });

            $(document).on('click', '.parent-modal-sprice-input', function(e) {
                e.stopPropagation();
            });

            // SKU chart days filter
            $('#sku-chart-days-filter').on('change', function() {
                const days = $(this).val();
                const daysNum = parseInt(days, 10);
                const rangeLabel = daysNum === 0 ? 'Lifetime' : 'L' + daysNum;
                const metricLabels = { cvr: 'CVR%', views: 'View L30', inv: 'INV', inv_amz: 'INV AMZ', al30: 'A L30', ovl30: 'OV L30', sprice: 'S PRC', prmt: 'PRMT %', cpn: 'CPN %', push_prc: 'Push Prc' };
                const metricLabel = metricLabels[currentSkuChartMetric] || 'Price';
                $('#skuChartModalSuffix').text(metricLabel + ' (Rolling ' + rangeLabel + ')');
                if (currentSku) {
                    withChartJs(function() {
                        if (!skuMetricsChart) initSkuMetricsChart();
                        loadSkuMetricsData(currentSku, daysNum || 0);
                    });
                }
            });
            // ---- Image column hover preview ----
            let amzImagePreviewHideTimer = null;
            let amzImagePreviewEl = null;
            function amzRemoveImagePreview() {
                if (amzImagePreviewHideTimer) {
                    clearTimeout(amzImagePreviewHideTimer);
                    amzImagePreviewHideTimer = null;
                }
                document.querySelectorAll('#image-hover-preview').forEach(function(el) { el.remove(); });
                amzImagePreviewEl = null;
            }
            function amzCancelImagePreviewHide() {
                if (amzImagePreviewHideTimer) {
                    clearTimeout(amzImagePreviewHideTimer);
                    amzImagePreviewHideTimer = null;
                }
            }
            function amzScheduleImagePreviewHide() {
                amzCancelImagePreviewHide();
                amzImagePreviewHideTimer = setTimeout(amzRemoveImagePreview, 220);
            }
            function amzEnsureImagePreviewListeners(wrap) {
                if (wrap.dataset.amzPreviewListeners === '1') return;
                wrap.dataset.amzPreviewListeners = '1';
                wrap.addEventListener('mouseenter', amzCancelImagePreviewHide);
                wrap.addEventListener('mouseleave', amzScheduleImagePreviewHide);
            }
            function amzClampPreviewPosition(wrap, clientX, clientY) {
                const pad = 12;
                let left = clientX + pad;
                let top = clientY + pad;
                wrap.style.position = 'fixed';
                wrap.style.left = left + 'px';
                wrap.style.top = top + 'px';
                const rect = wrap.getBoundingClientRect();
                const vw = window.innerWidth;
                const vh = window.innerHeight;
                const m = 8;
                if (rect.right > vw - m) left = Math.max(m, vw - rect.width - m);
                if (rect.bottom > vh - m) top = Math.max(m, vh - rect.height - m);
                if (left < m) left = m;
                if (top < m) top = m;
                wrap.style.left = left + 'px';
                wrap.style.top = top + 'px';
            }
            function amzShowImagePreview(clientX, clientY, fullUrl) {
                if (!fullUrl) return;
                amzCancelImagePreviewHide();
                const existing = amzImagePreviewEl;
                if (existing && document.body.contains(existing)) {
                    const prevImg = existing.querySelector('img');
                    if (prevImg && prevImg.getAttribute('src') === fullUrl) {
                        amzClampPreviewPosition(existing, clientX, clientY);
                        return;
                    }
                }
                document.querySelectorAll('#image-hover-preview').forEach(function(el) { el.remove(); });
                amzImagePreviewEl = null;
                const wrap = document.createElement('div');
                wrap.id = 'image-hover-preview';
                wrap.style.zIndex = '10050';
                wrap.style.pointerEvents = 'auto';
                wrap.style.border = '1px solid #ccc';
                wrap.style.background = '#fff';
                wrap.style.padding = '4px';
                wrap.style.boxShadow = '0 4px 16px rgba(0,0,0,0.18)';
                wrap.style.borderRadius = '6px';
                const big = document.createElement('img');
                big.style.display = 'block';
                big.alt = '';
                // Size to 0.4× natural dimensions (capped so huge assets stay usable)
                big.onload = function() {
                    const nw = big.naturalWidth || 0;
                    const nh = big.naturalHeight || 0;
                    if (nw > 0 && nh > 0) {
                        const w = Math.max(1, Math.round(nw * 0.4));
                        const h = Math.max(1, Math.round(nh * 0.4));
                        big.style.width = w + 'px';
                        big.style.height = h + 'px';
                    }
                    amzClampPreviewPosition(wrap, clientX, clientY);
                };
                big.src = fullUrl;
                wrap.appendChild(big);
                amzEnsureImagePreviewListeners(wrap);
                document.body.appendChild(wrap);
                amzImagePreviewEl = wrap;
                amzClampPreviewPosition(wrap, clientX, clientY);
            }

            function syncAmazonTableHeight() {
                var wrap = document.getElementById('amazon-table-wrapper');
                if (!wrap || !table || typeof table.setHeight !== 'function') return;
                var h = wrap.clientHeight;
                if (h <= 160) return;
                var holder = wrap.querySelector('.tabulator-tableholder');
                var sl = holder ? holder.scrollLeft : 0;
                var st = holder ? holder.scrollTop : 0;
                try { table.setHeight(h); } catch (e) { /* ignore */ }
                holder = wrap.querySelector('.tabulator-tableholder');
                if (holder) {
                    holder.scrollLeft = sl;
                    holder.scrollTop = st;
                }
            }
            var amzTableResizeTimer = null;
            window.addEventListener('resize', function() {
                if (amzTableResizeTimer) clearTimeout(amzTableResizeTimer);
                amzTableResizeTimer = setTimeout(syncAmazonTableHeight, 150);
            });

            function amazonPrepareRows(rows) {
                rows.forEach(function(row) {
                    if (!row || typeof row !== 'object') return;
                    const ovRaw = Number(row.ov_l30);
                    const invRaw = Number(row.INV);
                    const ov = isFinite(ovRaw) ? ovRaw : 0;
                    const inv = isFinite(invRaw) ? invRaw : 0;
                    row.ov_l30 = ov;
                    row.L30 = ov;
                    row.INV = inv;
                    row._dil_ov_l30 = ov;
                    row._dil_inv = inv > 0 ? inv : 0;
                    amazonApplyL1FromEntries(row);
                });
            }

            table = new Tabulator("#amazon-table", {
                ajaxURL: AMAZON_LMP_ONLY_SKU ? '' : "/amazon-data-json",
                // POST so FastPanel/nginx GET disk-cache cannot serve a stale LMP
                ajaxConfig: {
                    method: "POST",
                    headers: {
                        "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr('content') || '',
                        "X-Requested-With": "XMLHttpRequest",
                        "Accept": "application/json"
                    }
                },
                ajaxParams: function() {
                    return { _ts: Date.now() };
                },
                ajaxSorting: false,
                sortMode: "local",
                headerSort: true,
                headerSortElement: false,
                headerSortClickElement: "header",
                layout: "fitDataStretch",
                height: "100%",
                autoResize: false,
                layoutColumnsOnNewData: false,
                movableColumns: true,
                rowHeight: 36,
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 200, 500, 1000, true], // true = All
                columnCalcs: "both",
                initialSort: [{
                    column: "Parent",
                    dir: "asc"
                }],
                ajaxResponse: function(url, params, response) {
                    var payload = response.data || response;
                    if (Array.isArray(payload)) {
                        amazonPrepareRows(payload);
                        allTableData = payload;
                        if (window.ParentExpand) ParentExpand.captureDataset(payload);
                    }
                    return payload;
                },
                rowFormatter: function(row) {
                    const data = row.getData();
                    const el = row.getElement();
                    if (data.is_parent_summary === true) {
                        el.style.backgroundColor = "#fffef2";
                        el.style.fontWeight = "bold";
                        el.classList.add("parent-row");
                    } else {
                        el.style.backgroundColor = "";
                        el.style.fontWeight = "";
                        el.classList.remove("parent-row");
                    }
                },
                columns: [
                    // Row selection checkbox column
                    {
                        title: "<div style='transform: rotate(0deg) !important; display: flex; justify-content: center; align-items: center;'><input type='checkbox' id='select-all-rows' title='Select / clear all SKUs on this page' style='transform: rotate(0deg) !important; width: 16px; height: 16px; cursor: pointer;'></div>",
                        field: "row_select",
                        hozAlign: "center",
                        headerSort: false,
                        headerVertical: false,
                        width: 40,
                        frozen: true,
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var sku = row['(Child) sku'] || '';
                            return "<input type='checkbox' class='row-select-checkbox' data-sku='" + sku + "' style='width: 16px; height: 16px; cursor: pointer;'>";
                        },
                        cellClick: function(e, cell) {
                            // Prevent row click event
                            e.stopPropagation();
                        }
                    },
                    {
                        title: "Parent",
                        field: "Parent",
                        sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search Parent...",
                        cssClass: "text-primary",
                        tooltip: true,
                        frozen: true,
                        width: 120,
                        visible: true,
                        formatter: function(cell) {
                            var row = cell.getRow().getData();
                            var val = row['Parent'] != null ? row['Parent'] : (row['parent'] != null ? row['parent'] : '');
                            var s = (val != null && val !== '') ? String(val).trim() : '';
                            if (!s && row['(Child) sku']) {
                                var sku = String(row['(Child) sku']).trim();
                                if (sku.toUpperCase().indexOf('PARENT ') === 0) s = sku.slice(7).trim();
                            }
                            return s || '—';
                        }
                    },

                    {
                        title: "Image",
                        field: "image_path",
                        hozAlign: "center",
                        formatter: function(cell) {
                            const imagePath = cell.getValue();
                            if (imagePath) {
                                const u = String(imagePath).replace(/"/g, '&quot;');
                                // no-img-hover: skip global layout preview (js/image-hover-preview.js) — local preview only
                                return `<img src="${u}" data-full="${u}" class="hover-thumb no-img-hover" data-no-img-hover style="width: 28px; height: 28px; object-fit: cover; border-radius: 4px; cursor: zoom-in;" />`;
                            }
                            return '';
                        },
                        cellMouseOver: function(e, cell) {
                            const img = cell.getElement().querySelector('.hover-thumb');
                            if (!img) return;
                            amzShowImagePreview(e.clientX, e.clientY, img.getAttribute('data-full'));
                        },
                        cellMouseMove: function(e, cell) {
                            const preview = amzImagePreviewEl;
                            if (!preview || !document.body.contains(preview)) return;
                            const img = cell.getElement().querySelector('.hover-thumb');
                            const fullUrl = img ? img.getAttribute('data-full') : '';
                            const big = preview.querySelector('img');
                            if (!fullUrl || !big || big.getAttribute('src') !== fullUrl) return;
                            amzClampPreviewPosition(preview, e.clientX, e.clientY);
                        },
                        cellMouseOut: function(e, cell) {
                            const related = e.relatedTarget;
                            if (related && typeof related.closest === 'function' && related.closest('#image-hover-preview')) {
                                amzCancelImagePreviewHide();
                                return;
                            }
                            amzScheduleImagePreviewHide();
                        },
                        width: 80
                    },

                    {
                        title: "SKU",
                        field: "(Child) sku",
                        sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                        headerFilter: "input",
                        headerFilterPlaceholder: "Search SKU...",
                        frozen: true,
                        width: 200,
                        formatter: function(cell) {
                            const sku = cell.getValue();
                            const rowData = cell.getRow().getData();

                            // Don't show copy button for parent rows
                            if (rowData.is_parent_summary) {
                                return `<span style="font-weight: bold;">${sku}</span>`;
                            }

                            const isListed = !rowData.is_missing_amazon;
                            const chartBtn = (sku && isListed) ? `<button class="btn btn-sm ms-1 view-sku-chart" data-sku="${escAttr(sku)}" title="View Metrics Chart" style="border: none; background: none; color: #87CEEB; padding: 2px 6px;"><i class="fa fa-info-circle"></i></button>` : '';
                            return `<div style="display: flex; align-items: center; gap: 4px; flex-wrap: nowrap; min-width: 0; max-width: 100%;">
                                <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0;" title="${escAttr(sku)}">${sku}</span>
                                <button class="btn btn-sm btn-link copy-sku-btn p-0 flex-shrink-0" data-sku="${escAttr(sku)}" title="Copy SKU">
                                    <i class="fas fa-copy"></i>
                                </button>
                                ${chartBtn}
                            </div>`;
                        },
                     
                    },
                    {
                        title: "LT O CVR",
                        field: "LT_O_CVR",
                        hozAlign: "center",
                        headerTooltip: "Overall CVR, ads + organic together: (A L30 + units ordered L60) ÷ (Sess30 + Sess60) × 100 (the last 60 days, the longest window stored). A SKU with no sessions starts at 0.0%.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const lto = amazonRowLtoCvr(row);
                            if (lto === null) return '<span class="text-muted">—</span>';
                            const units = (parseFloat(row['A_L30']) || 0) + (parseFloat(row['units_ordered_l60']) || 0);
                            const sess = (parseFloat(row['Sess30']) || 0) + (parseFloat(row['sessions_l60']) || 0);
                            return '<span title="' + escAttr(units + ' orders ÷ ' + sess + ' sessions (L30 + L60)') + '">' + lto.toFixed(1) + '%</span>';
                        },
                        sorter: function(a, b, aRow, bRow) {
                            const x = amazonRowLtoCvr(aRow.getData());
                            const y = amazonRowLtoCvr(bRow.getData());
                            return (x === null ? -1 : x) - (y === null ? -1 : y);
                        },
                        width: 78
                    },
                    {
                        title: "CVR L30",
                        field: "CVR_L30",
                        hozAlign: "center",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const aL30 = parseFloat(row['A_L30']) || 0;
                            const sess30 = parseFloat(row['Sess30']) || 0;
                            if (sess30 === 0 && row['Sess30_missing'] && aL30 > 0) {
                                return '<span class="text-muted" title="Sessions L30 not synced yet (no value stored), so CVR cannot be computed">—</span>';
                            }
                            const cvr = sess30 === 0 ? 0 : (aL30 / sess30) * 100;
                            let color = '#e83e8c';
                            if (cvr <= 4) color = '#a00211';
                            else if (cvr > 4 && cvr <= 7) color = '#ffc107';
                            else if (cvr > 7 && cvr <= 13) color = '#28a745';
                            const pctLabel = sess30 === 0 ? '0.0%' : (cvr.toFixed(1) + '%');
                            return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">'
                                + '<span style="color:' + color + ';font-weight:600;">' + pctLabel + '</span>'
                                + '</span>';
                        },
                        sorter: function(a, b, aRow, bRow) {
                            const calcCVR = (row) => {
                                const aL30 = parseFloat(row['A_L30']) || 0;
                                const sess30 = parseFloat(row['Sess30']) || 0;
                                return sess30 === 0 ? 0 : (aL30 / sess30) * 100;
                            };
                            return calcCVR(aRow.getData()) - calcCVR(bRow.getData());
                        },
                        width: 78
                    },
                    {
                        title: "CVR Δ",
                        field: "CVR_VS_LTO",
                        hozAlign: "center",
                        headerTooltip: "CVR L30 vs LT O CVR using the targets set in CVR Price Rule (default 20%): within the targets shows --, above the Up target shows the up arrow, below the Down target shows the down arrow. A CVR L30 between 7% and 13% never shows an up / down arrow. A pink up arrow is added when CVR L30 is above the pink target set in the CVR Price Rule modal (default 12.99%).",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const t = amazonCvrVsLtoTrend(row);
                            const cvr30 = amazonRowCvrL30(row);
                            // CVR L30 above the pink target (CVR Price Rule modal, default 12.99%): an extra pink up arrow next to the normal arrow.
                            const pinkAbove = (typeof amzCvrRulePinkAbove === 'function') ? amzCvrRulePinkAbove() : 12.99;
                            const pinkUp = (isFinite(cvr30) && cvr30 > pinkAbove)
                                ? '<span title="' + escAttr('CVR L30 ' + cvr30.toFixed(1) + '% is above ' + pinkAbove + '%') + '"><i class="fas fa-arrow-up" style="color:#e83e8c;font-size:12px;"></i></span>'
                                : '';
                            let main;
                            if (t === null) {
                                main = pinkUp ? '' : '<span class="text-muted">—</span>';
                            } else {
                                const lto = amazonRowLtoCvr(row) || 0; // no lifetime CVR starts from 0%
                                const tip = 'CVR ' + cvr30.toFixed(1) + '% vs LT O CVR ' + lto.toFixed(1) + '%';
                                if (t > 0) {
                                    main = '<span title="' + escAttr(tip + ' · more than ' + amzCvrRuleBandPcts().up + '% above') + '"><i class="fas fa-arrow-up" style="color:#28a745;font-size:12px;"></i></span>';
                                } else if (t < 0) {
                                    main = '<span title="' + escAttr(tip + ' · more than ' + amzCvrRuleBandPcts().down + '% below') + '"><i class="fas fa-arrow-down" style="color:#a00211;font-size:12px;"></i></span>';
                                } else {
                                    main = '<span title="' + escAttr(tip + ' · within the CVR targets') + '">--</span>';
                                }
                            }
                            return (main && pinkUp) ? (main + ' ' + pinkUp) : (main || pinkUp);
                        },
                        sorter: function(a, b, aRow, bRow) {
                            const x = amazonCvrVsLtoTrend(aRow.getData());
                            const y = amazonCvrVsLtoTrend(bRow.getData());
                            return (x === null ? -2 : x) - (y === null ? -2 : y);
                        },
                        width: 60
                    },
                    {
                        title: "Reviews",
                        field: "amz_avg_rating",
                        hozAlign: "center",
                        headerSort: true,
                        width: 85,
                        headerTooltip: "Avg rating + review count from Amz Ads API cron (amazon:collect-reviews). Falls back to SP-API Catalog when Ads Brand Posts is unavailable.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent_summary) return '';
                            const rating = row.amz_avg_rating;
                            const reviews = row.amz_review_count;
                            if (rating === null || rating === undefined || rating === '' || parseFloat(rating) <= 0) {
                                return '<span style="color: #6c757d;">-</span>';
                            }
                            const ratingVal = parseFloat(rating);
                            let ratingColor = '#a00211';
                            if (ratingVal >= 3 && ratingVal <= 3.5) ratingColor = '#ffc107';
                            else if (ratingVal >= 3.51 && ratingVal <= 3.99) ratingColor = '#3591dc';
                            else if (ratingVal >= 4 && ratingVal <= 4.5) ratingColor = '#28a745';
                            else if (ratingVal > 4.5) ratingColor = '#e83e8c';
                            const count = parseInt(reviews, 10) || 0;
                            const reviewColor = count < 4 ? '#a00211' : '#6c757d';
                            const src = row.amz_reviews_source ? String(row.amz_reviews_source) : 'amazon';
                            return `<span style="color: ${ratingColor}; font-weight: 600;" title="Source: ${escapeHtmlAttr(src)} · ${count.toLocaleString()} reviews">
                                    <i class="fa fa-star"></i> ${ratingVal.toFixed(1)}
                                    <span style="color: ${reviewColor};">(${count.toLocaleString()})</span>
                                </span>`;
                        },
                        sorter: amazonMetricSorter(function(d) { const r = parseFloat(d.amz_avg_rating); return r > 0 ? r : null; })},
                    {
                        title: "Buyer Link",
                        field: "asin",
                        width: 50,
                        hozAlign: "center",
                        visible: false,
                        headerTooltip: "Dynamic buyer link (same as /listing-amazon): https://www.amazon.com/dp/{asin}",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent_summary) return '';
                            const itemId = String(row.asin || '').trim();
                            if (!itemId) {
                                return '<span class="text-muted" title="No amazon ASIN">—</span>';
                            }
                            const href = 'https://www.amazon.com/dp/' + encodeURIComponent(itemId);
                            return `<a href="${escapeHtmlAttr(href)}" target="_blank" rel="noopener noreferrer"
                                title="Buyer link — Amz ASIN ${escapeHtmlAttr(itemId)}"
                                style="font-weight:600;color:#0d6efd;text-decoration:none;"
                                onclick="event.stopPropagation();">
                                <i class="fas fa-external-link-alt"></i>
                            </a>`;
                        },
                        headerSort: false
                    },
                    {
                        title: "Seller Link",
                        field: "seller_asin_link",
                        width: 90,
                        hozAlign: "center",
                        visible: false,
                        headerTooltip: "Dynamic seller link (same as /listing-amazon): Seller Central inventory by ASIN",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent_summary) return '';
                            const itemId = String(row.asin || '').trim();
                            if (!itemId) {
                                return '<span class="text-muted" title="No amazon ASIN">—</span>';
                            }
                            const href = 'https://sellercentral.amazon.com/inventory/ref=xx_invmgr_dnav_xx?asin=' + encodeURIComponent(itemId);
                            return `<a href="${escapeHtmlAttr(href)}" target="_blank" rel="noopener noreferrer"
                                title="Seller Central inventory — Amz ASIN ${escapeHtmlAttr(itemId)}"
                                style="font-weight:600;color:#0d6efd;text-decoration:none;"
                                onclick="event.stopPropagation();">
                                <i class="fas fa-external-link-alt me-1"></i>Seller
                            </a>`;
                        },
                        headerSort: false
                    },

                    {
                        title: "INV",
                        field: "INV",
                        hozAlign: "center",
                        width: 50,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const sku = row['(Child) sku'] || '';
                            const isListed = !row.is_missing_amazon;
                            const value = cell.getValue();
                            const num = Math.round(parseFloat(value) || 0);
                            const prevInv = row.INV_PREV;
                            let dotColor = '#ffc107';
                            let dotTitle = 'View INV chart';
                            if (prevInv != null && prevInv !== '' && isFinite(Number(prevInv))) {
                                const prev = Math.round(Number(prevInv));
                                if (num > prev) {
                                    dotColor = '#28a745';
                                    dotTitle = 'INV up vs previous (' + prev + ' → ' + num + ')';
                                } else if (num < prev) {
                                    dotColor = '#dc3545';
                                    dotTitle = 'INV down vs previous (' + prev + ' → ' + num + ')';
                                } else {
                                    dotTitle = 'INV same as previous (' + num + ')';
                                }
                            }
                            const dotBtn = (sku && isListed) ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${escAttr(sku)}" data-metric="inv" title="${escAttr(dotTitle)}" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: ${dotColor};"></span></button>` : '';
                            return `${num} ${dotBtn}`.trim();
                        }
                    },

                    {
                        title: "INV AMZ",
                        field: "INV_AMZ",
                        hozAlign: "center",
                        width: 65,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        formatter: function(cell) {
                            const value = parseFloat(cell.getValue()) || 0;
                            const rowData = cell.getRow().getData();
                            const sku = rowData['(Child) sku'] || '';
                            const isListed = !rowData.is_missing_amazon;
                            const shopifyInv = parseFloat(rowData.INV) || 0;
                            let color = '';
                            const difference = Math.abs(value - shopifyInv);
                            const tol = shopifyInv * 0.03;
                            if (amazonInvWithinMapTolerance(shopifyInv, value)) color = '#28a745';
                            else if (difference <= Math.max(tol, 3)) color = '#ffc107';
                            else color = '#dc3545';
                            const dotBtn = (sku && isListed) ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${escAttr(sku)}" data-metric="inv_amz" title="View INV AMZ chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #17a2b8;"></span></button>` : '';
                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(value)}</span> ${dotBtn}`.trim();
                        }
                    },
                    {
                        title: "OV L30",
                        field: "L30",
                        hozAlign: "center",
                        width: 50,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const sku = row['(Child) sku'] || '';
                            const isListed = !row.is_missing_amazon;
                            const value = cell.getValue();
                            const num = Math.round(parseFloat(value) || 0);
                            const dotBtn = (sku && isListed) ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${escAttr(sku)}" data-metric="ovl30" title="View OV L30 chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #fd7e14;"></span></button>` : '';
                            return `${num} ${dotBtn}`.trim();
                        }
                    },



                    {
                        title: "Dil",
                        field: "E Dil%",
                        hozAlign: "center",
                        headerSort: true,
                        headerTooltip: "OV L30 ÷ INV. Red <25% · Green 25–50% · Pink 50%+.",
                        sorter: function(a, b, aRow, bRow) {
                            const dilOf = function(row) {
                                return (typeof amzPefDil === 'function') ? amzPefDil(row) : 0;
                            };
                            return dilOf(aRow.getData()) - dilOf(bRow.getData());
                        },
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const dil = (typeof amzPefDil === 'function') ? amzPefDil(rowData) : 0;

                            if (!(dil > 0)) return '<span style="color: #6c757d;">0%</span>';
                            let color = '#a00211';
                            if (dil < 25) color = '#a00211';
                            else if (dil < 50) color = '#28a745';
                            else color = '#e83e8c';

                            return `<span style="color: ${color}; font-weight: 600;">${Math.round(dil)}%</span>`;
                        },
                        width: 50
                    },
                    {
                        title: "AL60 Sold",
                        field: "units_ordered_l60",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Amazon units sold in the prior 30 days (L31\u2013L60), from the Amazon datasheet.",
                        formatter: function(cell) {
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "A L30",
                        field: "A_L30",
                        hozAlign: "center",
                        width: 75,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Amazon units sold L30 from real orders — same source and window as /amazon/daily-sales (Pacific, through yesterday, exclude canceled). Arrow compares A L30 vs AL60 Sold: green up = L30 is higher, red down = L30 is lower, grey = equal.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const sku = row['(Child) sku'] || '';
                            const isListed = !row.is_missing_amazon;
                            const value = cell.getValue();
                            const num = Math.round(value || 0);
                            const dotBtn = (sku && isListed) ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${escAttr(sku)}" data-metric="al30" title="View A L30 chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #e83e8c;"></span></button>` : '';
                            const l60 = Math.round(parseFloat(row['units_ordered_l60']) || 0);
                            let tColor = '#6c757d', tIcon = 'fa-minus', tLabel = 'equal';
                            if (num > l60) { tColor = '#28a745'; tIcon = 'fa-arrow-up'; tLabel = 'up'; }
                            else if (num < l60) { tColor = '#dc3545'; tIcon = 'fa-arrow-down'; tLabel = 'down'; }
                            const tPct = l60 > 0 ? Math.round(((num - l60) / l60) * 100) : (num > 0 ? 100 : 0);
                            const tTip = 'A L30 ' + num + ' vs AL60 ' + l60 + ' (' + (tPct > 0 ? '+' : '') + tPct + '%) \u2013 ' + tLabel;
                            const arrow = `<i class="fas ${tIcon}" style="color:${tColor};font-size:11px;margin-left:2px;" title="${tTip}"></i>`;
                            return `<span style="white-space:nowrap;">${num} ${arrow} ${dotBtn}</span>`;
                        }
                    },
                    {
                        title: "AL7 Sold",
                        field: "A_L7_sold",
                        hozAlign: "center",
                        width: 60,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Amazon units sold in the last 7 Pacific days (through yesterday, exclude canceled) from real orders \u2014 same source as A L30.",
                        formatter: function(cell) {
                            return Math.round(parseFloat(cell.getValue()) || 0);
                        }
                    },
                    {
                        title: "PAL30",
                        field: "p_al30",
                        hozAlign: "center",
                        width: 75,
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Projected Amazon units sold (30-day pace) = AL7 Sold \u00f7 7 \u00d7 30. Arrow compares PAL30 vs A L30: green up = projected is higher, red down = projected is lower, grey = equal.",
                        mutator: function(value, data) {
                            return ((parseFloat(data.A_L7_sold) || 0) / 7) * 30;
                        },
                        formatter: function(cell) {
                            const row = cell.getRow().getData() || {};
                            const p = Math.round(parseFloat(cell.getValue()) || 0);
                            const l30 = Math.round(parseFloat(row['A_L30']) || 0);
                            let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                            if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                            else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                            const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                            const tip = 'PAL30 ' + p + ' vs A L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                            return '<span style="white-space:nowrap;">' + p +
                                ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                        }
                    },
                    {
                        title: "A DIL %",
                        field: "A DIL %",
                        sorter: amazonMetricSorter(function(d) { const al30 = parseFloat(d.A_L30); const inv = parseFloat(d.INV); return (isFinite(al30) && isFinite(inv) && inv > 0) ? (al30 / inv) * 100 : null; }),
                        hozAlign: "center",
                        visible: false,
                        formatter: function(cell) {
                            const data = cell.getRow().getData();
                            const al30 = parseFloat(data.A_L30);
                            const inv = parseFloat(data.INV);
                            if (!isNaN(al30) && !isNaN(inv) && inv !== 0) {
                                const dilPercent = (al30 / inv) * 100;
                                let color = '#a00211';
                                if (dilPercent < 25) color = '#a00211';
                                else if (dilPercent < 50) color = '#28a745';
                                else color = '#e83e8c';
                                return `<span style="color: ${color}; font-weight: 600;">${Math.round(dilPercent)}%</span>`;
                            }
                            return '<span style="color: #6c757d;">0%</span>';
                        }
                    },
                    {
                        title: "View L30",
                        field: "Sess30",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        width: 70,
                        headerTooltip: "Amazon sessions L30. History dot opens the View L30 chart.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const sku = row['(Child) sku'] || '';
                            const isListed = !row.is_missing_amazon;
                            const num = Math.round(cell.getValue() || 0);
                            const formatted = num.toLocaleString('en-US');
                            const dotBtn = (sku && isListed) ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${escAttr(sku)}" data-metric="views" title="View L30 chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #0000FF;"></span></button>` : '';
                            return `${formatted} ${dotBtn}`.trim();
                        }
                    },

                    {
                        title: "View L7",
                        field: "Sess7",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        width: 55,
                        formatter: function(cell) {
                            const num = Math.round(cell.getValue() || 0);
                            const formatted = num.toLocaleString('en-US');
                            if (num < 70) {
                                return `<span style="color: #a00211; font-weight: 600;">${formatted}</span>`;
                            }
                            return formatted;
                        }
                    },

                    {
                        title: "Std Prc",
                        field: "STANDARD_PRICE",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { const n = parseFloat(d.STANDARD_PRICE); return n > 0 ? n : null; }),
                        headerTooltip: "Standard Price. Not editable here. Magnifying glass opens Std Prc, Std NROI%, and Std NPFT%.",
                        width: 108,
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const value = cell.getValue();
                            const currentPrice = parseFloat(rowData.price) || 0;
                            const std = parseFloat(value) || 0;
                            const sku = rowData['(Child) sku'] || '';
                            const searchBtn = sku
                                ? `<button type="button" class="btn btn-sm p-0 open-std-prc-modal" data-sku="${escAttr(sku)}" title="Std Prc plus Avg GPFT, GROI, NPFT, NROI, OV LMP, Avg LMP, My LMP, Diff, and Avg Price" style="border:none;background:none;color:#0d6efd;line-height:1;"><i class="fa fa-search"></i></button>`
                                : '';
                            if (!value || std <= 0) {
                                return searchBtn || '';
                            }
                            const dot = amazonSpriceChangeDotHtml(std, currentPrice, sku);
                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                                dot + ('$' + std.toFixed(2)) + searchBtn + '</span>';
                        },
                        cellClick: function(e, cell) {
                            const btn = e.target && e.target.closest ? e.target.closest('.open-std-prc-modal') : null;
                            if (btn) {
                                e.preventDefault();
                                e.stopPropagation();
                                const rowData = cell.getRow().getData() || {};
                                const sku = btn.getAttribute('data-sku') || rowData['(Child) sku'] || '';
                                if (sku) {
                                    openStdPrcEditModal(sku);
                                }
                                return false;
                            }
                            if (e.target.closest('.view-sku-chart') || e.target.closest('.sprice-change-dot')) {
                                e.stopPropagation();
                                return false;
                            }
                        }
                    },

                    {
                        title: "Std Diff",
                        field: "std_prc_diff",
                        hozAlign: "center",
                        width: 70,
                        headerSort: true,
                        headerTooltip: "Diff = (Std Prc − Price) / Price. Pink = above the Diff threshold set in Sprc Dil (default 20%, adds points to the Target NROI), Red < −5% (Price is above Std Prc), otherwise Green.",
                        sorter: amazonMetricSorter(function(d) { return amazonStdPrcDiffPct(d); }),
                        formatter: function(cell) {
                            return amazonRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                        }
                    },

                    {
                        title: "Amz Chg",
                        field: "amz_chg",
                        hozAlign: "center",
                        width: 70,
                        headerSort: true,
                        headerTooltip: "Amazon charge = Std Prc × 15%.",
                        sorter: amazonMetricSorter(function(d) { const s = parseFloat(d.STANDARD_PRICE); return s > 0 ? s * 0.15 : null; }),
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const std = parseFloat(rowData.STANDARD_PRICE);
                            if (!(std > 0)) return '<span style="color: #999;">—</span>';
                            return '<span style="font-weight: 600;">$' + (std * 0.15).toFixed(2) + '</span>';
                        }
                    },

                    {
                        title: "Ship",
                        field: "Ship_productmaster",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Shipping cost from CP Master / Shipping Master (Values.ship).",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const value = parseFloat(val);
                            if (!Number.isFinite(value)) return '';
                            const labelQty = parseInt(rowData.label_qty, 10);
                            let tip = '';
                            if (Number.isFinite(labelQty) && labelQty >= 2) {
                                tip = ` title="Label QTY ${labelQty}. Ship is the stored CP Master / Shipping Master value (already includes combo)."`;
                            }
                            return `<span${tip}>$${value.toFixed(2)}</span>`;
                        },
                        width: 60
                    },
                    {
                        title: "LP",
                        field: "LP_productmaster",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Landed price (product master)",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const value = parseFloat(val);
                            if (!Number.isFinite(value)) return '';
                            return `<span>$${value.toFixed(2)}</span>`;
                        },
                        width: 60
                    },

                    {
                        title: "NPFT$ C",
                        field: "c_std_npft_usd",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { return amazonCStdNpftUsd(d); }),
                        headerTooltip: "Profit in $ per piece at Std Prc = Std Prc × 0.70 − ship − LP.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const v = amazonCStdNpftUsd(rowData);
                            if (v === null) return '<span style="color: #999;">—</span>';
                            const color = v < 0 ? '#dc3545' : '#198754';
                            return '<span style="color:' + color + '; font-weight: 600;">' + (v < 0 ? '-' : '') + '$' + Math.abs(v).toFixed(2) + '</span>';
                        },
                        width: 75
                    },

                    {
                        title: "Price",
                        field: "price",
                        hozAlign: "center",
                        headerTooltip: "Last observed Amazon customer offer. Click a price to recheck without pushing.",
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('price', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        cellClick: function(e, cell) {
                            if (typeof $ === 'undefined') return;
                            if ($(e.target).closest('.amz-check-offer').length) {
                                e.stopPropagation();
                                checkAmazonOffer(cell.getRow());
                                return;
                            }
                            const $btn = $(e.target).closest('.parent-pricing-eye-btn');
                            if ($btn.length) {
                                e.stopPropagation();
                                e.preventDefault();
                                const pk = $btn.attr('data-parent');
                                if (pk) {
                                    showParentPricingBreakdownModal(pk);
                                }
                            }
                        },
                        formatter: function(cell) {
                            const value = cell.getValue();
                            const rowData = cell.getRow().getData();

                            if (rowData.is_parent_summary) {
                                const pk = amazonParentKeyFromRow(rowData);
                                if (!pk) return '';
                                return `<button type="button" class="btn btn-link p-0 parent-pricing-eye-btn" data-parent="${escAttr(pk)}" title="Child SKU pricing (incl. S PRC, push, SNPFT, SNROI)" style="color: #0dcaf0;"><i class="fas fa-eye" style="font-size: 16px;"></i></button>`;
                            }

                            const price = parseFloat(value || 0);
                            const lmpPrice = parseFloat(rowData.lmp_price || 0);
                            const isListed = !rowData.is_missing_amazon;

                            if (!isListed) return '';

                            const priceFormatted = price > 0 ? '$' + price.toFixed(2) : 'Check';
                            const lmpCmp = (typeof lmpWithShipping === 'function')
                                ? lmpWithShipping(rowData)
                                : lmpPrice;
                            // History dot (same as INV / A L30): opens the SKU chart on the Price metric.
                            const priceSku = rowData['(Child) sku'] || '';
                            const dotBtn = priceSku ? `<button type="button" class="btn btn-sm p-0 view-sku-chart align-middle" data-sku="${escAttr(priceSku)}" data-metric="price" title="View Price chart" style="border: none; background: none; cursor: pointer; padding: 0 2px; line-height: 1; vertical-align: middle;"><span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #6f42c1;"></span></button>` : '';
                            const color = lmpCmp > 0 && price > lmpCmp ? '#dc3545' : 'inherit';
                            const title = ['pending', 'failed'].includes(rowData.PRICE_PULL_STATUS)
                                ? 'Last known price; push unconfirmed. Click to check Amazon.'
                                : 'Click to check the current Amazon offer without pushing.';
                            return `<button type="button" class="amz-check-offer" style="border:0;background:none;padding:0;color:${color};font-weight:700;" title="${title}">${priceFormatted}</button> ${dotBtn}`;
                        },
                        sorter: amazonMetricSorter(function(d) { const n = parseFloat(d.price); return n > 0 ? n : null; }),
                        width: 88
                    },

                    @include('partials.amazon-basket-promo', ['amazonBasketPromoPart' => 'columns'])

                    @include('partials.amazon-multi-buy', ['amazonMultiBuyPart' => 'columns'])

                    {
                        title: "Sprc Dil",
                        field: "SPRC_DIL",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) {
                            const v = (typeof amzSprcDilForRow === 'function') ? (Number(amzSprcDilForRow(d)) || 0) : 0;
                            return v > 0 ? v : null;
                        }),
                        headerTooltip: "Suggested price from Dil → Target NROI% slabs (including 0 Sold). CVR Down < 7% subtracts 10 from Target NROI%; CVR Up > 10% adds 10. Formula: (LP × (1 + NROI%/100) + Ship) / (0.80 − Ads%/100) so SNROI = target.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            if (typeof amzDilGroiMetaForRow !== 'function') return '';
                            const meta = amzDilGroiMetaForRow(rowData);
                            if (!meta || !(meta.sprc > 0)) return '';
                            const slabNroi = (meta.slabNroi != null)
                                ? meta.slabNroi
                                : ((meta.slabGroi != null) ? meta.slabGroi : (meta.nroi != null ? meta.nroi : meta.groi));
                            const liveNroi = (meta.nroi != null) ? meta.nroi : meta.groi;
                            let tip = 'Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                                + ' → ' + meta.label
                                + ' → NROI ' + slabNroi + '%';
                            if (meta.cvrAdj) {
                                const sign = meta.cvrAdj > 0 ? '+' : '';
                                const cfg = (typeof amzCvrGroiAdjNow === 'function')
                                    ? amzCvrGroiAdjNow()
                                    : { down_lt: 7, up_gt: 10 };
                                const why = meta.cvrAdj > 0
                                    ? ('CVR Up > ' + cfg.up_gt + '%')
                                    : ('CVR Down < ' + cfg.down_lt + '%');
                                tip += ' ' + sign + meta.cvrAdj + ' (' + why + ') → ' + liveNroi + '%';
                            }
                            tip += ' → $' + meta.sprc.toFixed(2);
                            return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="font-weight:600;color:#6f42c1;">$'
                                + meta.sprc.toFixed(2) + '</span>';
                        },
                        width: 78
                    },

                    {
                        title: "S PRC",
                        field: "SPRICE",
                        hozAlign: "center",
                        cellMouseEnter: function(e, cell) { if (typeof temuRuleTipShow === 'function') temuRuleTipShow('sprice', cell); },
                        cellMouseLeave: function() { if (typeof temuRuleTipScheduleHide === 'function') temuRuleTipScheduleHide(); },
                        headerSort: true,
                        // Sort by the price the cell shows (clearance rows show their rule price next to "C").
                        // Blank cells stay at the bottom in both directions.
                        sorter: amazonMetricSorter(function(d) {
                            const v = (typeof amazonDisplaySprice === 'function')
                                ? (Number(amazonDisplaySprice(d)) || 0)
                                : (parseFloat(d && d.SPRICE) || 0);
                            return v > 0 ? v : null;
                        }),
                        editable: false,
                        headerTooltip: "Read-only. S PRC = Std Prc − (Age Disc + Dil Disc + B Disc + 0 Sold + CVR Disc + Rev Disc). There is no LMP cap and no Std Prc maximum. With the CVR Price Rule ON, its % is taken off this price and the result is the S PRC that is saved and pushed.",
                        formatter: amzCvrRuleSpriceFormatter(function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            // Clearance SKUs: show the rule price with a red "C" in front. It is display only —
                            // no S PRC is saved or pushed for them.
                            const isClearanceAny = typeof amzIsClearanceSku === 'function' && amzIsClearanceSku(rowData);
                            // A clearance SKU with a Clearance SNROI target is priced, saved and pushed; only the "C" mark stays.
                            const clearancePriced = isClearanceAny && typeof amzClearanceHasPrice === 'function' && amzClearanceHasPrice(rowData);
                            const isClearance = isClearanceAny && !clearancePriced;
                            const clearanceBadge = isClearanceAny
                                ? '<span class="amazon-sprice-clearance" title="' + (clearancePriced ? 'Clearance — priced from the Clearance SNROI block' : 'Clearance — price shown only, not saved or pushed') + '" style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:#dc3545;color:#fff;font-size:10px;font-weight:800;line-height:1;">C</span>'
                                : '';
                            const hasCustomSprice = rowData.has_custom_sprice;
                            const currentPrice = parseFloat(rowData.price) || 0;
                            let raw = 0;
                            if (isClearance && typeof amzClearanceViewSprice === 'function') {
                                raw = Number(amzClearanceViewSprice(rowData)) || 0;
                            } else if (typeof amzLiveRuleSprice === 'function') {
                                raw = Number(amzLiveRuleSprice(rowData)) || 0;
                            }
                            const autoFillOff = typeof window.amzSpriceAutoFillOff === 'function' && window.amzSpriceAutoFillOff(rowData);
                            if (!(raw > 0) && !autoFillOff && typeof computeAmzPushPrcPlan === 'function') {
                                const plan = computeAmzPushPrcPlan(rowData);
                                if (plan && plan.effective > 0) raw = Number(plan.effective);
                            }
                            if (!(raw > 0) && !isClearance) raw = parseFloat(rowData.SPRICE) || 0;

                            if (!(raw > 0)) return isClearance ? clearanceBadge : '';

                            const lmpNow = lmpWithShipping(rowData);
                            const stdNow = amazonStdPrice(rowData);
                            const shown = amazonCapSpriceToLmp(rowData, raw);
                            // CVR Price Rule (ON): its price is the S PRC (one number; saved and pushed like the other rules).
                            const cvrInfo = (typeof window.amzCvrRuleInfo === 'function') ? window.amzCvrRuleInfo(rowData) : null;
                            const sprice = cvrInfo ? cvrInfo.price : (shown > 0 ? shown : raw);
                            const wouldHitLmp = lmpNow > 0 && raw + 0.0001 >= lmpNow;
                            const appliedLmp = wouldHitLmp && shown + 0.0001 <= lmpNow + 0.0001;
                            const atOrAboveLmp = wouldHitLmp;
                            const lmpAboveStd = lmpNow > 0 && stdNow > 0 && lmpNow + 0.0001 > stdNow;
                            const stdCappedHighLmp = lmpAboveStd && raw + 0.0001 > stdNow
                                && shown + 0.0001 <= stdNow + 0.0001;
                            const stdCapped = !lmpAboveStd && !appliedLmp && stdNow > 0 && raw + 0.0001 > stdNow
                                && shown + 0.0001 <= stdNow + 0.0001;
                            const sgroiAtLmp = (typeof amazonSgroiAtPrice === 'function')
                                ? amazonSgroiAtPrice(rowData, lmpNow)
                                : null;

                            const sku = rowData['(Child) sku'] || '';
                            const dot = amazonSpriceChangeDotHtml(sprice, currentPrice, sku);
                            const blueTri = amazonHasBlueTriangle(rowData)
                                ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S PRC $'
                                    + sprice.toFixed(2) + ' ≠ Price $' + currentPrice.toFixed(2) + '"></i>'
                                : '';

                            let formattedValue = '$' + sprice.toFixed(2);
                            // Plain suggested price: no LMP / Std alert colours or triangles in this cell.
                            if (hasCustomSprice === false) {
                                formattedValue = '<span style="color: #0d6efd; font-weight: 500;">' + formattedValue + '</span>';
                            }

                            const cvrMark = (cvrInfo && typeof window.amzCvrRuleMarkHtml === 'function') ? window.amzCvrRuleMarkHtml(cvrInfo) : '';
                            return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                                dot + formattedValue + cvrMark + clearanceBadge + blueTri + '</span>';
                        }),
                        cellClick: function(e) {
                            if (e.target.closest('.view-sku-chart') || e.target.closest('.sprice-change-dot')) {
                                e.stopPropagation();
                                return false;
                            }
                        },
                        width: 175,
                        minWidth: 150
                    },

                    {
                        title: "Min",
                        field: "MIN_PRICE",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { const n = amazonMinBusinessPrice(d); return n > 0 ? n : null; }),
                        headerTooltip: "Minimum seller price. 5% below the Sale price (S PRC). Stays under the sale so Amazon does not deactivate the offer.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const n = amazonMinBusinessPrice(rowData);
                            if (!(n > 0)) return '';
                            return '<span>$' + n.toFixed(2) + '</span>';
                        },
                        width: 70
                    },

                    {
                        title: "Business",
                        field: "BUSINESS_PRICE",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { const n = amazonMinBusinessPrice(d); return n > 0 ? n : null; }),
                        headerTooltip: "Amazon Business price. 5% below the S PRC in this row.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const n = amazonMinBusinessPrice(rowData);
                            if (!(n > 0)) return '';
                            return '<span>$' + n.toFixed(2) + '</span>';
                        },
                        width: 78
                    },

                    {
                        title: "Max",
                        field: "MAX_PRICE",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { const n = amazonMaxPrice(d); return n > 0 ? n : null; }),
                        headerTooltip: "Maximum seller price. 10% above the S PRC in this row.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const n = amazonMaxPrice(rowData);
                            if (!(n > 0)) return '';
                            return '<span>$' + n.toFixed(2) + '</span>';
                        },
                        width: 70
                    },

                    {
                        title: "LMP",
                        field: "lmp_price",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { const n = (typeof lmpWithShipping === 'function') ? lmpWithShipping(d) : parseFloat(d.lmp_price); return n > 0 ? n : null; }),
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();

                            if (window.ParentExpand) {
                                const avgHtml = ParentExpand.parentAvgLmpHtml(rowData, {
                                    dataset: typeof allTableData !== 'undefined' ? allTableData : undefined
                                });
                                if (avgHtml !== null) return avgHtml;
                            }
                            if (rowData.is_parent_summary) return '';

                            const lmpPrice = cell.getValue();
                            const lmpEntries = rowData.lmp_entries || [];
                            const sku = rowData['(Child) sku'];
                            const totalCompetitors = rowData.lmp_entries_total || lmpEntries.length || 0;
                            const linkedSkus = Array.isArray(rowData.linked_lmp_skus) ? rowData.linked_lmp_skus : [];
                            const linkedSkusAttr = escAttr(JSON.stringify(linkedSkus));
                            const finalPrice = lmpWithShipping(rowData);

                            if (!(finalPrice > 0) && totalCompetitors === 0) {
                                return '<span style="color: #999;">N/A</span>';
                            }

                            // LMP price + clickable competitor count in brackets: $28.70 (4)
                            // Price is L1 (lowest non-ignored), never an ignored competitor.
                            if (finalPrice > 0) {
                                const base = parseFloat(lmpPrice) || finalPrice;
                                const shipCost = finalPrice - base;
                                const priceFormatted = '$' + finalPrice.toFixed(2);
                                const currentPrice = parseFloat(rowData.price || 0);
                                const priceColor = (finalPrice < currentPrice) ? '#dc3545' : '#28a745';
                                const shipTip = shipCost > 0
                                    ? ('$' + base.toFixed(2) + ' + $' + shipCost.toFixed(2) + ' ship')
                                    : '';
                                const modalHref = window.location.pathname + '?lmp_sku=' + encodeURIComponent(sku || '');
                                const priceHtml = '<a href="' + escAttr(modalHref) + '" target="_blank" rel="noopener noreferrer"'
                                    + ' class="view-lmp-competitors" data-sku="' + escAttr(sku) + '"'
                                    + ' data-linked-skus="' + linkedSkusAttr + '"'
                                    + ' title="' + escAttr(shipTip || 'Open LMP competitors') + '"'
                                    + ' style="color: ' + priceColor + '; font-weight: 600; text-decoration: none;">'
                                    + priceFormatted + '</a>';
                                let html = '<span style="color: ' + priceColor + '; font-weight: 600;">'
                                    + priceHtml;
                                if (totalCompetitors > 0) {
                                    html += ' <a href="' + escAttr(modalHref) + '" target="_blank" rel="noopener noreferrer" class="view-lmp-competitors" data-sku="' + escAttr(sku)
                                        + '" data-linked-skus="' + linkedSkusAttr + '"'
                                        + ' title="View ' + totalCompetitors + ' competitor'
                                        + (totalCompetitors === 1 ? '' : 's') + '"'
                                        + ' style="color: #007bff; text-decoration: none; cursor: pointer; font-weight: 600;">'
                                        + '(' + totalCompetitors + ')</a>';
                                }
                                html += '</span>';
                                return html;
                            }

                            if (totalCompetitors > 0) {
                                return '<a href="' + escAttr(window.location.pathname + '?lmp_sku=' + encodeURIComponent(sku || '')) + '" target="_blank" rel="noopener noreferrer" class="view-lmp-competitors" data-sku="' + escAttr(sku)
                                    + '" data-linked-skus="' + linkedSkusAttr + '"'
                                    + ' title="View ' + totalCompetitors + ' competitor'
                                    + (totalCompetitors === 1 ? '' : 's') + '"'
                                    + ' style="color: #007bff; text-decoration: none; cursor: pointer; font-weight: 600;">'
                                    + '(' + totalCompetitors + ')</a>';
                            }

                            return '<span style="color: #999;">N/A</span>';
                        },
                        width: 100
                    },

                    {
                        title: "NPFT% C",
                        field: "c_std_npft_pct",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { return amazonCStdNpftPct(d); }),
                        headerTooltip: "NPFT% on Std Prc = NPFT$ / Std Prc × 100.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const v = amazonCStdNpftPct(rowData);
                            if (v === null) return '<span style="color: #999;">—</span>';
                            const st = (window.MetricPctColors && MetricPctColors.styleForField('npft', v)) || '';
                            const txt = Math.round(v) + '%';
                            return st ? '<span style="' + st + '">' + txt + '</span>'
                                : '<span style="font-weight:600;color:' + (v < 0 ? '#dc3545' : '#198754') + ';">' + txt + '</span>';
                        },
                        width: 70
                    },

                    {
                        title: "GPFT% C",
                        field: "c_std_gpft_pct",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { return amazonCStdGpftPct(d); }),
                        headerTooltip: "GPFT% at Std Prc = (Std Prc × 0.80 − ship − LP) / Std Prc × 100.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const v = amazonCStdGpftPct(rowData);
                            if (v === null) return '<span style="color: #999;">—</span>';
                            const st = (window.MetricPctColors && MetricPctColors.styleForField('gpft', v)) || '';
                            const txt = Math.round(v) + '%';
                            return st ? '<span style="' + st + '">' + txt + '</span>'
                                : '<span style="font-weight:600;color:' + (v < 0 ? '#dc3545' : '#198754') + ';">' + txt + '</span>';
                        },
                        width: 70
                    },

                    {
                        title: "GPFT$ C",
                        field: "c_std_gpft_usd",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { return amazonCStdGpftUsd(d); }),
                        headerTooltip: "Gross profit in $ per piece at Std Prc = Std Prc × 0.80 − ship − LP.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const v = amazonCStdGpftUsd(rowData);
                            if (v === null) return '<span style="color: #999;">—</span>';
                            const color = v < 0 ? '#dc3545' : '#198754';
                            return '<span style="color:' + color + '; font-weight: 600;">' + (v < 0 ? '-' : '') + '$' + Math.abs(v).toFixed(2) + '</span>';
                        },
                        width: 75
                    },

                    {
                        title: "GROI% C",
                        field: "c_std_groi_pct",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { return amazonCStdGroiPct(d); }),
                        headerTooltip: "GROI% at Std Prc = (Std Prc × 0.80 − ship − LP) / LP × 100.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const v = amazonCStdGroiPct(rowData);
                            if (v === null) return '<span style="color: #999;">—</span>';
                            const st = (window.MetricPctColors && MetricPctColors.styleForField('groi', v)) || '';
                            const txt = Math.round(v) + '%';
                            return st ? '<span style="' + st + '">' + txt + '</span>'
                                : '<span style="font-weight:600;color:' + (v < 0 ? '#dc3545' : '#198754') + ';">' + txt + '</span>';
                        },
                        width: 70
                    },

                    {
                        title: "NROI% C",
                        field: "c_std_nroi_pct",
                        hozAlign: "center",
                        headerSort: true,
                        sorter: amazonMetricSorter(function(d) { return amazonCStdNroiPct(d); }),
                        headerTooltip: "NROI% at Std Prc = (Std Prc × 0.70 − ship − LP) / LP × 100.",
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const v = amazonCStdNroiPct(rowData);
                            if (v === null) return '<span style="color: #999;">—</span>';
                            const st = (window.MetricPctColors && MetricPctColors.styleForField('nroi', v)) || '';
                            const txt = Math.round(v) + '%';
                            return st ? '<span style="' + st + '">' + txt + '</span>'
                                : '<span style="font-weight:600;color:' + (v < 0 ? '#dc3545' : '#198754') + ';">' + txt + '</span>';
                        },
                        width: 70
                    },

                    // CVR Disc. / Rev Disc. / T Discounts / Push Prc
                    ...amazonPefPromoColumns(),


                    {
                        title: "GROI%",
                        field: "GROI%",
                        hozAlign: "center",
                        formatter: function(cell) {
                            const percent = amazonRowGroiPct(cell.getRow().getData());
                            if (percent === null || !isFinite(percent)) return cell.getRow().getData().is_parent_summary ? '' : '0.00%';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField(cell.getField ? cell.getField() : 'GROI%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        sorter: amazonMetricSorter(amazonRowGroiPct),
                        width: 65
                    },

                    {
                        title: "GPFT %",
                        field: "GPFT%",
                        hozAlign: "center",
                        sorter: amazonMetricSorter(amazonRowGpftPct),
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            const percent = amazonRowGpftPct(d);
                            if (percent === null || !isFinite(percent)) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField(cell.getField ? cell.getField() : 'GPFT%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 50
                    },

                    {
                        title: "NROI%",
                        field: "NROI",
                        hozAlign: "center",
                        headerTooltip: "NROI% = (gross PFT$ − ad spend$) / LP × 100, using current Amazon price. Ad spend uses the channel Ads%.",
                        sorter: amazonMetricSorter(amazonRowNroiPct),
                        formatter: function(cell) {
                            const percent = amazonRowNroiPct(cell.getRow().getData());
                            if (percent === null || !isFinite(percent)) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleFor('nroi', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 65
                    },
                    {
                        title: "Spend",
                        field: "ad_spend",
                        hozAlign: "center",
                        headerSortStartingDir: "desc",
                        headerTooltip: "Ad spend L30 for this SKU (Spend L30). Same value ACOS uses.",
                        sorter: amazonMetricSorter(function(d) {
                            const v = parseFloat(d && d.ad_spend);
                            return isFinite(v) ? v : null;
                        }),
                        formatter: function(cell) {
                            const v = parseFloat(cell.getRow().getData().ad_spend);
                            if (!isFinite(v) || v <= 0) return '<span style="color:#999;">—</span>';
                            return `<span style="font-weight:600;">$${v.toFixed(2)}</span>`;
                        },
                        width: 65
                    },
                    {
                        title: "Ads %",
                        field: "ADS_PCT",
                        hozAlign: "center",
                        headerTooltip: "Amz channel Ads% (Total Ad Spend / L30 Sales) — same as the Ads badge. NPFT% = GPFT% − Ads%.",
                        sorter: amazonMetricSorter(function(d) {
                            return (d && d.is_parent_summary) ? null : amazonRowAdsPct(d);
                        }),
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent_summary) return '';
                            const ads = amazonRowAdsPct(rowData);
                            return `<span style="font-weight:600;color:#fd7e14;">${ads.toFixed(1)}%</span>`;
                        },
                        width: 55
                    },
                    {
                        title: "NPFT$",
                        field: "npft_amt",
                        hozAlign: "center",
                        headerTooltip: "NPFT$ of 1 pc at the current sale price = Price × NPFT% ÷ 100 (= Price × 0.80 − ship − LP − Price × Ads%). Parent rows show the average NPFT$ per pc across their child SKUs.",
                        // Same value the cell shows.
                        sorter: amazonMetricSorter(amazonRowNpftAmt),
                        formatter: function(cell) {
                            const amt = amazonRowNpftAmt(cell.getRow().getData());
                            if (amt == null || !isFinite(amt)) return '';
                            const color = amt < 0 ? '#a00211' : '#28a745';
                            return `<span style="font-weight:600;color:${color};">${amt < 0 ? '-' : ''}$${Math.abs(amt).toFixed(2)}</span>`;
                        },
                        width: 62
                    },
                    {
                        title: "NPFT%",
                        field: "PFT%",
                        hozAlign: "center",
                        headerTooltip: "NPFT% = GPFT% at the current price − Ads%. Parent rows are built from their child SKUs (average NPFT$ ÷ average price).",
                        // Same value the cell shows (blank GPFT counts as 0, minus Ads%). Parent rows use their child SKUs.
                        sorter: amazonMetricSorter(amazonRowNpftPct),
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();
                            const percent = amazonRowNpftPct(rowData);
                            if (percent == null || !isFinite(percent)) return '';
                            const _st = (window.MetricPctColors && MetricPctColors.styleFor('npft', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 50
                    },
                    {
                        title: "ACOS",
                        field: "ACOS",
                        hozAlign: "center",
                        sorter: amazonMetricSorter(amazonAcosValue),
                        headerSortStartingDir: "desc",
                        headerTooltip: "ACOS % = Spend L30 ÷ L30 sales × 100. Spend with $0 sales is 100%.",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            const spend = parseFloat(row.ad_spend);
                            const sales = parseFloat(row.T_Sale_l30);
                            let acos = parseFloat(cell.getValue());
                            if (!isFinite(acos)) {
                                if (isFinite(sales) && sales > 0 && isFinite(spend)) acos = (spend / sales) * 100;
                                else if (isFinite(spend) && spend > 0) acos = 100;
                                else acos = 0;
                            }
                            let color = '#a00211';
                            if (acos < 20) color = '#28a745';
                            else if (acos < 30) color = '#3591dc';
                            else if (acos < 40) color = '#ffc107';
                            return `<span style="color:${color};font-weight:600;">${Math.round(acos)}%</span>`;
                        },
                        width: 55
                    },
                    {
                        title: "Sku Link LMP",
                        field: "linked_lmp_skus",
                        hozAlign: "left",
                        headerHozAlign: "center",
                        width: 220,
                        headerSort: false,
                        cssClass: "linked-sku-col",
                        formatter: linkedLmpSkuFormatter,
                        cellClick: function (e, cell) {
                            if (e.target.closest('.sku-link-lmp-remove')) {
                                e.preventDefault();
                                e.stopPropagation();
                                removeLinkedSkuFromRow(
                                    cell.getRow().getData(),
                                    e.target.closest('.sku-link-lmp-remove').dataset.linkedSku || ''
                                );
                            }
                        },
                    },
                    {
                        title: "+",
                        field: "linked_lmp_sku_add",
                        hozAlign: "center",
                        headerHozAlign: "center",
                        width: 52,
                        headerSort: false,
                        cssClass: "linked-sku-add-col",
                        formatter: linkedLmpSkuAddFormatter,
                        cellClick: function (e, cell) {
                            if (e.target.closest('.sku-link-lmp-add-btn')) {
                                e.preventDefault();
                                e.stopPropagation();
                                openLinkedSkuModal(cell.getRow().getData());
                            }
                        },
                    },
                    {
                        title: "Diff",
                        field: "lmp_diff_pct",
                        hozAlign: "center",
                        width: 80,
                        headerSortStartingDir: "desc",
                        sorter: amazonMetricSorter(function(rd) { const lmp = lmpWithShipping(rd); if (!lmp || lmp <= 0) return null; const price = parseFloat(rd.price || 0); return ((lmp - price) / lmp) * 100; }),
                        formatter: function(cell) {
                            const rowData = cell.getRow().getData();

                            // Empty for parent rows
                            if (rowData.is_parent_summary) return '';

                            const lmp = lmpWithShipping(rowData);
                            const price = parseFloat(rowData.price || 0);

                            if (!lmp || lmp <= 0) {
                                return '<span style="color: #999;">N/A</span>';
                            }

                            // (LMP incl. shipping - Amazon price) / LMP, as a percentage
                            const diff = ((lmp - price) / lmp) * 100;
                            const color = diff < 0 ? '#dc3545' : '#28a745';

                            return `<span style="color: ${color}; font-weight: 600;">${diff.toFixed(1)}%</span>`;
                        }
                    },
                    {
                        title: "SGROI%",
                        field: "SGROI",
                        hozAlign: "center",
                        // Same formula as GROI%: ((SPRICE × 0.80 − ship − lp) / lp) × 100
                        sorter: amazonMetricSorter(amazonComputeSroi),
                        formatter: function(cell) {
                            const percent = amazonComputeSroi(cell.getRow().getData());
                            if (percent === null || !isFinite(percent)) return '';

                            const _st = (window.MetricPctColors && MetricPctColors.styleForField(cell.getField ? cell.getField() : 'GROI%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 65
                    },
                    {
                        title: "S GPFT%",
                        field: "SGPFT",
                        hozAlign: "center",
                        headerTooltip: "Live from the new S price (the CVR Price Rule suggestion when it shows one, else S PRC): ((S PRC × 0.80 − ship − LP) / S PRC) × 100. Same profit $ as SGROI.",
                        sorter: amazonMetricSorter(amazonComputeSgpft),
                        formatter: function(cell) {
                            const percent = amazonComputeSgpft(cell.getRow().getData());
                            if (percent === null || !isFinite(percent)) return '';

                            const _st = (window.MetricPctColors && MetricPctColors.styleForField(cell.getField ? cell.getField() : 'GPFT%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80
                    },
                    {
                        title: "SNROI%",
                        field: "SROI",
                        hozAlign: "center",
                        headerTooltip: "SNROI% = (gross PFT$ at S PRC − ad spend$) / LP × 100. Ad spend uses the channel Ads%.",
                        // Same formula as NROI badge: (PFT$ − Ad Spend$) / COGS × 100
                        sorter: amazonMetricSorter(amazonComputeNetSroi),
                        formatter: function(cell) {
                            const percent = amazonComputeNetSroi(cell.getRow().getData());
                            if (percent === null || !isFinite(percent)) return '';
                            
                            const _st = (window.MetricPctColors && MetricPctColors.styleForField(cell.getField ? cell.getField() : 'GROI%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80
                    },
                    {
                        title: "SNPFT%",
                        field: "Spft%",
                        hozAlign: "center",
                        headerTooltip: "SNPFT = live S GPFT − Ads%. Same S PRC as SGROI / S GPFT.",
                        sorter: amazonMetricSorter(amazonComputeSpft),
                        formatter: function(cell) {
                            const percent = amazonComputeSpft(cell.getRow().getData());
                            if (percent === null || !isFinite(percent)) return '';

                            const _st = (window.MetricPctColors && MetricPctColors.styleForField(cell.getField ? cell.getField() : 'GPFT%', percent)) || '';
                            return _st ? `<span style="${_st}">${percent.toFixed(0)}%</span>` : `${percent.toFixed(0)}%`;
                        },
                        width: 80
                    },
                    {
                        title: "Issue",
                        field: "issue_found",
                        hozAlign: "left",
                        visible: false
                    },
                    {
                        title: "Action",
                        field: "action_taken",
                        hozAlign: "left",
                        visible: false
                    },
                    {
                        title: "KW S",
                        field: "kw_spend_l30",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: L30 spend (SPL30 on /amazon-ads/all) of the \"PARENT <parent> KW\" campaign.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${Math.round(n).toLocaleString('en-US')}</span>`;
                        },
                        width: 70
                    },
                    {
                        title: "PT S",
                        field: "pt_spend_l30",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: L30 spend (SPL30 on /amazon-ads/all) of the \"PARENT <parent> PT\" campaign.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${Math.round(n).toLocaleString('en-US')}</span>`;
                        },
                        width: 70
                    },
                    {
                        title: "KW+PT S",
                        field: "kw_pt_spend_l30",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: KW S + PT S (L30 spend of the parent's KW and PT campaigns).",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${Math.round(n).toLocaleString('en-US')}</span>`;
                        },
                        width: 80
                    },
                    {
                        title: "LT Spend",
                        field: "lt_spend",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: lifetime spend (LT Spend on /amazon-ads/all) of the parent's KW + PT campaigns combined.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${Math.round(n).toLocaleString('en-US')}</span>`;
                        },
                        width: 80
                    },
                    {
                        title: "LT Sales",
                        field: "lt_sales",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: lifetime ad sales (LT Sales on /amazon-ads/all) of the parent's KW + PT campaigns combined.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${Math.round(n).toLocaleString('en-US')}</span>`;
                        },
                        width: 80
                    },
                    {
                        title: "LT Sold",
                        field: "lt_sold",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: lifetime Ads Sold (LT Sold on /amazon-ads/all) of the parent's KW + PT campaigns combined.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>${Math.round(n).toLocaleString('en-US')}</span>`;
                        },
                        width: 70
                    },
                    {
                        title: "ACOS %",
                        field: "lt_cps",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: lifetime ACOS % = LT Spend ÷ LT Sales × 100 (KW + PT campaigns). Blank when there are no lifetime sales.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>${Math.round(n * 100)}%</span>`;
                        },
                        width: 60
                    },
                    {
                        title: "TCOS%",
                        field: "lt_tcos",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: TCOS% = ACOS % × 0.60, where ACOS % = LT Spend ÷ LT Sales × 100 (KW + PT campaigns). Blank when there are no lifetime sales.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>${Math.round(n)}%</span>`;
                        },
                        width: 62
                    },
                    {
                        title: "CPS",
                        field: "lt_cpc",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: CPS = LT Spend ÷ LT Sold (lifetime spend per Ads Sold unit, KW + PT campaigns). Blank when there are no lifetime sold units.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${n.toFixed(2)}</span>`;
                        },
                        width: 60
                    },
                    {
                        title: "TCPS",
                        field: "lt_tcps",
                        hozAlign: "center",
                        sorter: "number", sorterParams: { alignEmptyValues: "bottom" },
                        headerTooltip: "Parent rows: TCPS = CPS × 0.60, where CPS = LT Spend ÷ LT Sold. Blank when there are no lifetime sold units.",
                        formatter: function(cell) {
                            if (!cell.getRow().getData().is_parent_summary) return '';
                            const val = cell.getValue();
                            if (val == null || val === '') return '';
                            const n = parseFloat(val);
                            if (!Number.isFinite(n)) return '';
                            return `<span>$${n.toFixed(2)}</span>`;
                        },
                        width: 60
                    }
                ]
            });

            // Sort pass boundaries (see _amzSortPass): per-row sort values are reused only within one sort.
            table.on('dataSorting', function() {
                _amzSortPass.id++;
                _amzSortPass.open = true;
            });
            table.on('dataSorted', function() {
                _amzSortPass.open = false;
            });

            // Every applyFilters() run is a full filter + summary + sort + render pass, so wait until the user pauses typing
            // instead of running it on every keystroke.
            var amzSearchDebounceTimer = null;
            function amazonDebouncedApplyFilters() {
                if (amzSearchDebounceTimer) clearTimeout(amzSearchDebounceTimer);
                amzSearchDebounceTimer = setTimeout(function() {
                    amzSearchDebounceTimer = null;
                    applyFilters();
                }, 250);
            }

            // SKU Search: use applyFilters() so it stacks with Sold, A L30 range, and all other filters
            $('#sku-search').on('keyup', amazonDebouncedApplyFilters);

            // Parent Search: use applyFilters() so it stacks with all other filters
            $('#parent-search').on('keyup', amazonDebouncedApplyFilters);

            table.on('cellEdited', function(cell) {
                var row = cell.getRow();
                var data = row.getData();
                var field = cell.getColumn().getField();
                var value = cell.getValue();

                if (field === 'STANDARD_PRICE') {
                    const sku = data['(Child) sku'];
                    const std = parseFloat(value);
                    if (!sku || !isFinite(std) || std <= 0) {
                        row.update({ STANDARD_PRICE: null });
                        return;
                    }
                    $.ajax({
                        url: '/save-amazon-sprice',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        data: {
                            sku: sku,
                            sprice: std,
                            is_standard_price: 1
                        },
                        success: function(response) {
                            const saved = response.data || std;
                            applyStandardPriceToLinkedRows(sku, saved, response.applied_skus);
                            if (typeof amzScheduleRuleSpriceSync === 'function') {
                                amzScheduleRuleSpriceSync({ delay: 200 });
                            }
                            const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                            showToast('success', n > 1
                                ? ('Std Prc saved for ' + n + ' linked SKUs')
                                : 'Std Prc saved');
                        },
                        error: function() {
                            showToast('error', 'Failed to save Std Prc');
                        }
                    });
                } else if (field === 'SPRICE') {
                    const sku = data['(Child) sku'];
                    value = amazonCapSpriceToLmp(data, value);
                    row.update({ SPRICE: value });
                    amazonPersistClearThenSave(sku, value, row)
                        .done(function(response) {
                            showToast('success', 'SPRICE updated successfully');
                            const updates = { 'SPRICE': response.data || value };
                            if (response.sgpft_percent !== undefined) {
                                updates['SGPFT'] = response.sgpft_percent;
                            }
                            if (response.spft_percent !== undefined) {
                                updates['Spft%'] = response.spft_percent;
                            }
                            if (response.sroi_percent !== undefined) {
                                updates['SROI'] = response.sroi_percent;
                            }
                            if (response.sgroi_percent !== undefined) {
                                updates['SGROI'] = response.sgroi_percent;
                            }
                            row.update(updates);
                        })
                        .fail(function() {
                            showToast('error', 'Failed to update SPRICE');
                        });
                } else if (field === 'Listed' || field === 'Live' || field === 'APlus') {
                    const sku = data['(Child) sku'];
                    $.ajax({
                        url: '/update-amazon-listed-live',
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        },
                        data: {
                            sku: sku,
                            field: field,
                            value: value ? 1 : 0
                        },
                        success: function(response) {
                            showToast('success', field + ' updated successfully');
                        },
                        error: function(xhr) {
                            showToast('error', 'Failed to update ' + field);
                        }
                    });
                }
            });

            // Apply filters
            // Normalize parent key (trim + collapse spaces) to match backend and fix Play filter matching
            function normalizeParentKey(val) {
                if (val == null || val === '') return '';
                return String(val).trim().replace(/\s+/g, ' ');
            }
            // Build parent list from table (for Play/Next/Previous - same as eBay)
            function buildProductUniqueParentsFromTable() {
                if (typeof table === 'undefined' || !table) return [];
                var allRows = table.getData('all') || [];
                var seen = {};
                var list = [];
                allRows.forEach(function(r) {
                    var p = normalizeParentKey(r.Parent || r.parent);
                    if (p && !r.is_parent_summary && !String(p).toUpperCase().startsWith('PARENT') && !seen[p]) {
                        seen[p] = true;
                        list.push(p);
                    }
                });
                list.sort(function(a, b) { return String(a).localeCompare(String(b)); });
                return list;
            }

            // Play / Pause parent navigation - init and handlers
            function initProductPlaybackControls() {
                if (typeof table === 'undefined' || !table) return;
                if (!productUniqueParents || productUniqueParents.length === 0) {
                    productUniqueParents = buildProductUniqueParentsFromTable();
                }
                $(document).off('click.amzplay', '#play-forward').on('click.amzplay', '#play-forward', productNextParent);
                $(document).off('click.amzplay', '#play-backward').on('click.amzplay', '#play-backward', productPreviousParent);
                $(document).off('click.amzplay', '#play-pause').on('click.amzplay', '#play-pause', productStopNavigation);
                $(document).off('click.amzplay', '#play-auto').on('click.amzplay', '#play-auto', productStartNavigation);
                updateProductButtonStates();
            }
            function productStartNavigation(e) {
                if (e) e.preventDefault();
                if (!productUniqueParents || productUniqueParents.length === 0) {
                    productUniqueParents = buildProductUniqueParentsFromTable();
                }
                if (!productUniqueParents || productUniqueParents.length === 0) {
                    showToast('info', 'No parent groups in data');
                    return;
                }
                isProductNavigationActive = true;
                currentProductParentIndex = 0;
                applyFilters();
                table.setPage(1);
                $('#play-auto').hide();
                $('#play-pause').show().removeClass('btn-light');
                updateProductButtonStates();
            }
            function productStopNavigation(e) {
                if (e) e.preventDefault();
                isProductNavigationActive = false;
                currentProductParentIndex = -1;
                $('#play-pause').hide();
                $('#play-auto').show().removeClass('btn-success btn-warning btn-danger').addClass('btn-light');
                applyFilters();
                updateProductButtonStates();
            }
            function productNextParent(e) {
                if (e) e.preventDefault();
                if (!isProductNavigationActive) return;
                if (currentProductParentIndex >= productUniqueParents.length - 1) return;
                currentProductParentIndex++;
                applyFilters();
                table.setPage(1);
                updateProductButtonStates();
            }
            function productPreviousParent(e) {
                if (e) e.preventDefault();
                if (!isProductNavigationActive) return;
                if (currentProductParentIndex <= 0) return;
                currentProductParentIndex--;
                applyFilters();
                table.setPage(1);
                updateProductButtonStates();
            }
            function updateProductButtonStates() {
                $('#play-backward').prop('disabled', !isProductNavigationActive || currentProductParentIndex <= 0);
                $('#play-forward').prop('disabled', !isProductNavigationActive || currentProductParentIndex >= productUniqueParents.length - 1);
                $('#play-auto').attr('title', isProductNavigationActive ? 'Show all products' : 'Start parent navigation');
                $('#play-pause').attr('title', 'Stop navigation and show all');
                $('#play-forward').attr('title', 'Next parent');
                $('#play-backward').attr('title', 'Previous parent');
                if (isProductNavigationActive) {
                    $('#play-forward, #play-backward').removeClass('btn-light').addClass('btn-primary');
                } else {
                    $('#play-forward, #play-backward').removeClass('btn-primary').addClass('btn-light');
                }
            }

            /** Re-apply sort + clamp page after filter pass (Tabulator can drop sort / leave page past max when data shrinks). */
            function amazonTabulatorFinalizeFilterApply(sortSnapshot) {
                queueMicrotask(function() {
                    if (typeof table === 'undefined' || !table) return;
                    if (sortSnapshot && sortSnapshot.length) {
                        try {
                            table.setSort(sortSnapshot);
                        } catch (eSort) { /* ignore */ }
                    }
                    try {
                        var maxP = table.getPageMax();
                        if (typeof maxP === 'number' && maxP >= 1) {
                            var cur = table.getPage();
                            if (cur > maxP) {
                                table.setPage(maxP);
                            }
                        }
                    } catch (ePage) { /* ignore */ }
                });
            }

            function applyFilters() {
                if (typeof table === 'undefined' || !table) return;
                window.applyFilters = applyFilters;
                var sortSnapshot = [];
                try {
                    sortSnapshot = (table.getSorters() || []).map(function(s) {
                        try {
                            var col = s.column;
                            var field = col && typeof col.getField === 'function' ? col.getField() : null;
                            return field ? { column: field, dir: s.dir } : null;
                        } catch (errCol) {
                            return null;
                        }
                    }).filter(Boolean);
                } catch (errSnap) {
                    sortSnapshot = [];
                }

                const inventoryFilter = $('#inventory-filter').val();
                const gpftFilter = $('#gpft-filter').val();
                const roiFilter = $('#roi-filter').val();
                const nroiFilter = $('#nroi-filter').val();
                const npftFilter = $('#npft-filter').val();
                const diffFilter = $('#diff-filter').val();
                const cvrFilters = (($('#cvr-filter').val() || [])).filter(function (v) { return v !== 'all'; });
                const cvrFilter = cvrFilters.length ? 'multi' : 'all';
                const cvrTrendFilter = $('#cvr-trend-filter').val();
                const al30TrendFilter = $('#al30-trend-filter').val();
                const pal30TrendFilter = $('#pal30-trend-filter').val();
                const cvrDeltaFilter = $('#cvr-delta-filter').val();
                const dilFilters = (($('#dil-filter').val() || [])).filter(function (v) { return v !== 'all'; });
                const dilFilter = dilFilters.length ? 'multi' : 'all';
                const ratingFilter = $('#rating-filter').val();
                const parentFilter = $('#parent-filter').val();
                // Parents mode: only parent rows, and every filter is evaluated on the PARENT row's own values
                //   (summed INV / Sold / sessions, parent GPFT% / GROI%, parent CVR, DIL ...).
                // SKUs mode: only SKU rows, filters run on the SKU values (parent rows are removed by the dedicated filter below).
                // All Rows: show parents + SKUs — parents bypass data filters or they get dropped.
                const parentRowsBypassDataFilters = (parentFilter === 'all');
                // Diff / Reviews / Status / S PRC are blank on parent rows (no parent value to test),
                // so parents are not dropped by them in Parents mode.
                const parentRowsBypassBlankColFilters = (parentFilter === 'parents' || parentFilter === 'all');
                const statusFilter = $('#status-filter').val();
                const soldFilter = $('#sold-filter').val();
                const spriceFilter = $('#sprice-filter').val();
                $('.sold-filter-badge').css({ 'outline': '', 'outline-offset': '' });
                if (soldFilter === 'zero') {
                    $('.sold-filter-badge[data-filter="zero"]').css({ 'outline': '2px solid #212529', 'outline-offset': '1px' });
                } else if (soldFilter === 'sold') {
                    $('.sold-filter-badge[data-filter="all"]').css({ 'outline': '2px solid #212529', 'outline-offset': '1px' });
                }

                // Collect every filter first, then apply them in ONE pass. Each table.addFilter() / clearFilter() call
                // runs its own full filter + sort + render of the table, so with N filters on this used to cost N+1 passes
                // (each re-sorting by the heavy S PRC / SNROI columns). Same end state: all filters AND-ed, header filters cleared.
                var amzPendingFilters = [];
                var amzAddFilter = function(fn) { amzPendingFilters.push({ field: fn }); };
                var amzCommitFilters = function() {
                    try {
                        if (typeof table.getHeaderFilters === 'function' && table.getHeaderFilters().length) {
                            table.clearHeaderFilter();
                        }
                    } catch (eHdr) { /* ignore */ }
                    if (amzPendingFilters.length) {
                        table.setFilter(amzPendingFilters);
                    } else {
                        table.clearFilter();
                    }
                };

                // Blue triangle click = only Price ≠ S PRC children (INV > 0).
                // Do not stack INV/Sold/GPFT — that made Row: 430 vs badge 597.
                if (blueTriangleFilterActive) {
                    amzAddFilter(function(data) {
                        return amazonHasBlueTriangle(data);
                    });
                    amzCommitFilters();
                    updateSummary();
                    amazonTabulatorFinalizeFilterApply(sortSnapshot);
                    setTimeout(function() {
                        updateRowSelectAllCheckbox();
                    }, 100);
                    return;
                }

                if (window.amazonBuyPromoFilterActive) {
                    amzAddFilter(function(data) {
                        return typeof window.amazonBuyPromoForRow === 'function' && !!window.amazonBuyPromoForRow(data);
                    });
                    amzCommitFilters();
                    updateSummary();
                    amazonTabulatorFinalizeFilterApply(sortSnapshot);
                    setTimeout(function() {
                        updateRowSelectAllCheckbox();
                    }, 100);
                    return;
                }

                // Clearance "C" badge click = only clearance SKUs (same isolation as the blue triangle).
                if (clearanceFilterActive) {
                    amzAddFilter(function(data) {
                        return amazonIsClearanceChildRow(data);
                    });
                    amzCommitFilters();
                    updateSummary();
                    amazonTabulatorFinalizeFilterApply(sortSnapshot);
                    setTimeout(function() {
                        updateRowSelectAllCheckbox();
                    }, 100);
                    return;
                }

                // When Play is active: apply ONLY playback filter so parent summary row always shows (no other filter can hide it)
                if (isProductNavigationActive && productUniqueParents.length > 0 && currentProductParentIndex >= 0) {
                    var currentKey = productUniqueParents[currentProductParentIndex];
                    if (currentKey) {
                        amzAddFilter(function(data) {
                            var p = normalizeParentKey(data.Parent || data.parent);
                            return p === currentKey || p === ('PARENT ' + currentKey);
                        });
                    }
                    amzCommitFilters();
                    updateSummary();
                    amazonTabulatorFinalizeFilterApply(sortSnapshot);
                    return;
                }

                if (inventoryFilter === 'zero') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        return parseFloat(data.INV) === 0 || !data.INV;
                    });
                } else if (inventoryFilter === 'more') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        return parseFloat(data.INV) > 0;
                    });
                }

                if (gpftFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const gpft = (data.is_parent_summary ? amazonRowGpftPct(data) : parseFloat(data['GPFT%'])) || 0;
                        if (gpftFilter === 'lt-20') return gpft <= 20;
                        if (gpftFilter === '20-30') return gpft > 20 && gpft < 30;
                        if (gpftFilter === '30-43') return gpft >= 30 && gpft < 43;
                        if (gpftFilter === 'gt-43') return gpft >= 43;
                        // legacy
                        if (gpftFilter === 'negative' || gpftFilter === '0-10' || gpftFilter === '10-20') return gpft <= 20;
                        if (gpftFilter === '30-40') return gpft >= 30 && gpft < 43;
                        if (gpftFilter === '40plus') return gpft >= 43;
                        return true;
                    });
                }

                if (roiFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const roiVal = (data.is_parent_summary ? amazonRowGroiPct(data) : parseFloat(data['GROI%'])) || 0;
                        if (roiFilter === 'lt-60') return roiVal < 60;
                        if (roiFilter === '60-90') return roiVal >= 60 && roiVal < 90;
                        if (roiFilter === '90-150') return roiVal >= 90 && roiVal < 150;
                        if (roiFilter === 'gte-150') return roiVal >= 150;
                        // legacy
                        if (roiFilter === 'lt40') return roiVal < 60;
                        if (roiFilter === 'gt100') return roiVal >= 150;
                        const [min, max] = roiFilter.split('-').map(Number);
                        return roiVal >= min && roiVal < (max || Infinity);
                    });
                }

                if (nroiFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        // Same value the NROI% column shows (parents use their child SKUs).
                        const v = parseFloat(amazonRowNroiPct(data)) || 0;
                        if (nroiFilter === 'lt-40') return v < 40;
                        if (nroiFilter === '40-70') return v >= 40 && v < 70;
                        if (nroiFilter === '70-125') return v >= 70 && v < 125;
                        if (nroiFilter === 'gte-125') return v >= 125;
                        return true;
                    });
                }

                if (npftFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        // Same value the NPFT% column shows (parents use their child SKUs).
                        const v = parseFloat(amazonRowNpftPct(data)) || 0;
                        if (npftFilter === 'lte-10') return v <= 10;
                        if (npftFilter === '10-20') return v > 10 && v < 20;
                        if (npftFilter === '20-33') return v >= 20 && v < 33;
                        if (npftFilter === 'gte-33') return v >= 33;
                        return true;
                    });
                }

                if (diffFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassBlankColFilters) return true;
                        const lmp = lmpWithShipping(data);
                        const price = parseFloat(data.price || 0);
                        if (!lmp || lmp <= 0) return false;
                        const diff = ((lmp - price) / lmp) * 100;
                        if (diffFilter === 'lt80') return diff < 80;
                        if (diffFilter === '80-100') return diff >= 80 && diff <= 100;
                        if (diffFilter === 'gt100') return diff > 100;
                        return true;
                    });
                }

                if (cvrFilter !== 'all') {
                    const slabs = { low: 3.5, mid: 7, high: 13, yellow_start: 0.01, pink_after: 13.01 };
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const cvr = (typeof amazonRowCvrL30 === 'function')
                            ? amazonRowCvrL30(data)
                            : ((parseFloat(data['Sess30']) || 0) <= 0 ? 0
                                : ((parseFloat(data['A_L30']) || 0) / (parseFloat(data['Sess30']) || 1)) * 100);
                        const isZero = (typeof amazonCvrIsZero === 'function')
                            ? amazonCvrIsZero(cvr)
                            : (!isFinite(cvr) || Math.abs(cvr) < 0.005);

                        const slab = (typeof amazonCvrSlab === 'function')
                            ? amazonCvrSlab(cvr, slabs.low, slabs.mid, slabs.high)
                            : (cvr <= slabs.low ? 'red' : (cvr <= slabs.mid ? 'blue' : (cvr <= (slabs.high + 0.01) ? 'green' : 'pink')));
                        // A row passes when it matches ANY ticked band.
                        return cvrFilters.some(function (sel) {
                            if (sel === 'zero' || sel === '0-0') return isZero;
                            if (isZero) return false;
                            // Legacy option values → new slab keys
                            let key = sel;
                            if (key === '0-3') key = 'yellow';
                            else if (key === '3-7') key = 'blue';
                            else if (key === '7-13') key = 'green';
                            else if (key === '13plus') key = 'pink';
                            // Yellow band uses internal key "red" in amazonCvrSlab
                            if (key === 'yellow') return slab === 'red';
                            if (key === 'blue' || key === 'green' || key === 'pink') return slab === key;
                            return true;
                        });
                    });
                }

                // A L30 arrow filter: rounded A L30 vs AL60 Sold (same rule as the column arrow)
                if (al30TrendFilter && al30TrendFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const l30 = Math.round(parseFloat(data.A_L30) || 0);
                        const l60 = Math.round(parseFloat(data.units_ordered_l60) || 0);
                        if (al30TrendFilter === 'up') return l30 > l60;
                        if (al30TrendFilter === 'down') return l30 < l60;
                        if (al30TrendFilter === 'equal') return l30 === l60;
                        return true;
                    });
                }

                // PAL30 arrow filter: rounded PAL30 vs A L30 (same rule as the column arrow)
                if (pal30TrendFilter && pal30TrendFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const p = Math.round(((parseFloat(data.A_L7_sold) || 0) / 7) * 30);
                        const l30 = Math.round(parseFloat(data.A_L30) || 0);
                        if (pal30TrendFilter === 'up') return p > l30;
                        if (pal30TrendFilter === 'down') return p < l30;
                        if (pal30TrendFilter === 'equal') return p === l30;
                        return true;
                    });
                }

                // CVR trend filter: CVR L30 vs prior L31–L60 (CVR L60)
                if (cvrTrendFilter !== 'all') {
                    const cvrTrendTol = 0.1; // Same within ±0.1%
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const trend = (typeof amazonCvrTrend === 'function')
                            ? amazonCvrTrend(data, cvrTrendTol)
                            : null;
                        if (cvrTrendFilter === 'down') return trend === 'down';
                        if (cvrTrendFilter === 'up') return trend === 'up';
                        if (cvrTrendFilter === 'same' || cvrTrendFilter === 'equal') return trend === 'equal';
                        return true;
                    });
                }

                // CVR Δ filter: CVR L30 vs LT O CVR (more than 20% above = up, more than 20% below = down, else within ±20%)
                if (cvrDeltaFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const t = amazonCvrVsLtoTrend(data);
                        if (cvrDeltaFilter === 'up') return t === 1;
                        if (cvrDeltaFilter === 'down') return t === -1;
                        if (cvrDeltaFilter === 'same') return t === 0;
                        return true;
                    });
                }

                // DIL filter (sales velocity = L30 / INV * 100)
                if (dilFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        const inv = parseFloat(data['INV']) || 0;
                        const l30 = parseFloat(data['L30']) || 0;
                        const dil = inv === 0 ? 0 : (l30 / inv) * 100;

                        return dilFilters.some(function (sel) {
                            if (sel === 'd0_10') return dil >= 0 && dil < 10;
                            if (sel === 'd10_25') return dil >= 10 && dil < 25;
                            if (sel === 'green') return dil >= 25 && dil < 50;
                            if (sel === 'd50_100') return dil >= 50 && dil <= 100;
                            if (sel === 'd100plus') return dil > 100;
                            return true;
                        });
                    });
                }

                // Reviews filter (Amazon avg rating from amazon:collect-reviews)
                if (ratingFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassBlankColFilters) return true;
                        const rawRating = data['amz_avg_rating'];
                        const rating = parseFloat(rawRating);

                        if (ratingFilter === 'red') {
                            if (rawRating === null || rawRating === undefined) return false;
                            if (typeof rawRating === 'string' && rawRating.trim() === '') return false;
                            if (isNaN(rating) || rating <= 0) return false;
                            return rating < 3;
                        }
                        if (ratingFilter === 'yellow') return rating >= 3 && rating <= 3.5;
                        if (ratingFilter === 'blue') return rating >= 3.51 && rating <= 3.99;
                        if (ratingFilter === 'green') return rating >= 4 && rating <= 4.5;
                        if (ratingFilter === 'pink') return rating > 4.5;
                        return true;
                    });
                }

                // Filter Rows: parents, skus, or all (skip when Play is active - show current parent group only)
                if (!isProductNavigationActive) {
                    if (parentFilter === 'parents') {
                        amzAddFilter(function(data) {
                            return data.is_parent_summary === true;
                        });
                    } else if (parentFilter === 'skus') {
                        amzAddFilter(function(data) {
                            return data.is_parent_summary !== true;
                        });
                    }
                }

                // Play / Pause filter is applied at top of applyFilters when isProductNavigationActive (early return)

                // SKU search: match SKU (or Parent for parent rows).
                // Normalize away all whitespace + case so inconsistently formatted SKUs
                // (e.g. "CAPO BLUE 2 Pcs" vs "CAPO BLUE 2PCS") still match.
                var searchVal = ($('#sku-search').val() || '').replace(/\s+/g, '').toLowerCase();
                if (searchVal) {
                    amzAddFilter(function(data) {
                        var sku = (data.is_parent_summary ? (data.Parent || data['(Child) sku'] || data.sku || '') : (data['(Child) sku'] || data.sku || ''));
                        sku = (sku + '').replace(/\s+/g, '').toLowerCase();
                        return sku.indexOf(searchVal) !== -1;
                    });
                }

                // Parent search: filter by Parent column
                var parentSearchVal = ($('#parent-search').val() || '').replace(/\s+/g, '').toLowerCase();
                if (parentSearchVal) {
                    amzAddFilter(function(data) {
                        var parent = (data.Parent || '').toString().replace(/\s+/g, '').toLowerCase();
                        return parent.indexOf(parentSearchVal) !== -1;
                    });
                }

                if (statusFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassBlankColFilters) return true;
                        
                        const status = data.SPRICE_STATUS || null;
                        
                        if (statusFilter === 'not-pushed') {
                            return status !== 'pushed' || !amazonPushLooksSuccessful(data);
                        } else if (statusFilter === 'pushed') {
                            return status === 'pushed' && amazonPushLooksSuccessful(data);
                        } else if (statusFilter === 'applied') {
                            return status === 'applied';
                        } else if (statusFilter === 'error') {
                            return status === 'error';
                        }
                        return true;
                    });
                }

                // Sold filter (based on A_L30)
                if (soldFilter !== 'all') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassDataFilters) return true;
                        
                        const aL30 = parseFloat(data.A_L30) || 0;
                        
                        if (soldFilter === 'zero') {
                            return aL30 === 0;
                        } else if (soldFilter === 'sold') {
                            return aL30 > 0;
                        }
                        return true;
                    });
                }

                // S PRC filter: show only rows where SPRICE is blank (no value or 0)
                if (spriceFilter === 'blank') {
                    amzAddFilter(function(data) {
                        if (data.is_parent_summary && parentRowsBypassBlankColFilters) return true;
                        const sprice = data.SPRICE;
                        if (sprice == null || sprice === '') return true;
                        const num = parseFloat(sprice);
                        return isNaN(num) || num <= 0;
                    });
                }

                if (lmpMissingFilterActive && window.LmpMissingBadge) {
                    amzAddFilter(function(data) {
                        return LmpMissingBadge.isMissingLmp(data);
                    });
                }
                if (priceGtLmpFilterActive && window.PriceGtLmpBadge) {
                    amzAddFilter(function(data) {
                        return amazonPriceGtLandedLmp(data);
                    });
                }
                if (priceLt80LmpFilterActive && window.PriceLt80LmpBadge) {
                    amzAddFilter(function(data) {
                        return PriceLt80LmpBadge.hasPurpleTriangle(data, 'price');
                    });
                }
                if (priceEqLmpFilterActive) {
                    amzAddFilter(function(data) {
                        return amazonPriceEqLandedLmp(data);
                    });
                }
                if (spriceEqLmpFilterActive) {
                    amzAddFilter(function(data) {
                        return amazonSpriceEqLandedLmp(data);
                    });
                }
                amzCommitFilters();
                updateSummary();
                amazonTabulatorFinalizeFilterApply(sortSnapshot);
                setTimeout(function() {
                    updateRowSelectAllCheckbox();
                }, 100);
            }

            // Tick-box (multi-select) dropdown over a <select>; the select stays as the data holder (.val() = array).
            (function () {
                if (!document.getElementById('amz-ms-style')) {
                    const st = document.createElement('style');
                    st.id = 'amz-ms-style';
                    st.textContent = '.amz-ms-btn{width:auto;display:inline-block;text-align:left;cursor:pointer;min-width:84px}.amz-ms-btn.has-sel{border-color:#1a56b7;background-color:#eef4ff;font-weight:600}'
                        + '.amz-ms-panel{position:fixed;z-index:3000;min-width:170px;max-height:340px;overflow-y:auto;background:#fff;border:1px solid #b6c2d9;border-radius:6px;box-shadow:0 8px 24px rgba(0,0,0,.2);padding:4px 0;font-size:13px}'
                        + '.amz-ms-panel label{display:flex;align-items:center;gap:8px;margin:0;padding:5px 12px;cursor:pointer;font-weight:400;color:#222}.amz-ms-panel label:hover{background:#eef4ff}.amz-ms-panel label.is-on{background:#dbe8ff;font-weight:600}'
                        + '.amz-ms-panel .amz-ms-clear{border-bottom:1px solid #e3e8f0;font-weight:600;color:#1a56b7}';
                    document.head.appendChild(st);
                }
                function makeMulti(sel) {
                    if (!sel || sel.dataset.ms === '1') return;
                    sel.dataset.ms = '1';
                    sel.multiple = true;
                    Array.prototype.forEach.call(sel.options, function (o) { o.selected = false; });
                    sel.style.display = 'none';
                    const allLabel = (sel.querySelector('option[value="all"]') || {}).textContent || 'All';
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'form-select form-select-sm amz-ms-btn';
                    sel.insertAdjacentElement('afterend', btn);
                    let panel = null;
                    const label = function () {
                        const on = Array.prototype.filter.call(sel.options, function (o) { return o.selected && o.value !== 'all'; });
                        btn.classList.toggle('has-sel', on.length > 0);
                        btn.textContent = on.length === 0 ? allLabel : (on.length === 1 ? on[0].textContent : on.length + ' selected');
                        btn.title = on.length ? on.map(function (o) { return o.textContent; }).join(', ') : (sel.title || '');
                    };
                    const onScroll = function (e) { if (panel && !panel.contains(e.target)) close(); };
                    const outside = function (e) { if (panel && !panel.contains(e.target) && e.target !== btn) close(); };
                    function close() {
                        if (panel) { panel.remove(); panel = null; }
                        document.removeEventListener('mousedown', outside, true);
                        window.removeEventListener('resize', close);
                        window.removeEventListener('scroll', onScroll, true);
                    }
                    const changed = function () { label(); $(sel).trigger('change'); };
                    btn.addEventListener('click', function () {
                        if (panel) { close(); return; }
                        panel = document.createElement('div');
                        panel.className = 'amz-ms-panel';
                        const clear = document.createElement('label');
                        clear.className = 'amz-ms-clear';
                        clear.textContent = allLabel + ' (clear selection)';
                        clear.addEventListener('click', function (e) {
                            e.preventDefault();
                            Array.prototype.forEach.call(sel.options, function (o) { o.selected = false; });
                            panel.querySelectorAll('input').forEach(function (i) { i.checked = false; });
                            panel.querySelectorAll('label.is-on').forEach(function (l) { l.classList.remove('is-on'); });
                            changed();
                        });
                        panel.appendChild(clear);
                        Array.prototype.forEach.call(sel.options, function (o) {
                            if (o.value === 'all') return;
                            const l = document.createElement('label');
                            const cb = document.createElement('input');
                            cb.type = 'checkbox';
                            cb.checked = o.selected;
                            l.classList.toggle('is-on', o.selected);
                            l.appendChild(cb);
                            l.appendChild(document.createTextNode(o.textContent));
                            cb.addEventListener('change', function () {
                                o.selected = cb.checked;
                                l.classList.toggle('is-on', cb.checked);
                                changed();
                            });
                            panel.appendChild(l);
                        });
                        document.body.appendChild(panel);
                        const r = btn.getBoundingClientRect();
                        const ph = Math.min(panel.offsetHeight, 340);
                        let top = r.bottom + 2;
                        if (top + ph > window.innerHeight - 8) top = Math.max(8, r.top - ph - 2);
                        panel.style.top = top + 'px';
                        panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - panel.offsetWidth - 8)) + 'px';
                        document.addEventListener('mousedown', outside, true);
                        window.addEventListener('resize', close);
                        window.addEventListener('scroll', onScroll, true);
                    });
                    label();
                }
                makeMulti(document.getElementById('cvr-filter'));
                makeMulti(document.getElementById('dil-filter'));
            })();

            $('#inventory-filter, #gpft-filter, #roi-filter, #nroi-filter, #npft-filter, #diff-filter, #cvr-filter, #cvr-trend-filter, #al30-trend-filter, #pal30-trend-filter, #cvr-delta-filter, #dil-filter, #rating-filter, #parent-filter, #status-filter, #sold-filter, #sprice-filter').on('change', function() {
                applyFilters();
            });

            // Update summary badges for INV > 0
            function updateSummary({ readOnly = false } = {}) {
            // The LMP-only tab has no grid rows; counting them would report zeros to the badge history.
            if (AMAZON_LMP_ONLY_SKU) return;
                // Use "active" data for campaign/badge counts so Campaign count matches "Showing X of Y rows"
                const allData = table.getData("all");
                const data = table.getData("active");
                let totalSkuCount = 0;
                let totalSoldCount = 0;
                let zeroSoldCount = 0;
                let prcGtLmpCount = 0;
                let mapCount = 0;
                let missingCount = 0;
                let missingAmazonCount = 0;
                let totalViews = 0;

                data.forEach(row => {
                    if (!row['is_parent_summary'] && parseFloat(row['INV']) > 0) {
                        totalSkuCount++;
                        totalViews += parseFloat(row['Sess30'] || 0);

                        if (amazonPriceGtLandedLmp(row)) {
                            prcGtLmpCount++;
                        }

                        const price = parseFloat(row['price'] || 0);
                        const inv = parseFloat(row['INV'] || 0);
                        const nrValue = row['NR'] || '';
                        const isMissingAmazon = row['is_missing_amazon'] || false;

                        if (isMissingAmazon && nrValue !== 'NR') {
                            missingAmazonCount++;
                        }

                        if (inv > 0 && nrValue === 'REQ' && !isMissingAmazon && price > 0) {
                            const invAmzNum = parseFloat(row['INV_AMZ'] || 0);
                            if (invAmzNum > 0) {
                                if (amazonInvWithinMapTolerance(inv, invAmzNum)) {
                                    mapCount++;
                                } else {
                                    missingCount++;
                                }
                            }
                        }
                    }
                });

                const SERVER_AMZ_SALES_L30 = {{ (float) ($amazonSalesL30 ?? 0) }};
                const SERVER_AMZ_QTY_L30 = {{ (int) ($amazonUnitsSoldL30 ?? 0) }};

                const avgPrice = SERVER_AMZ_QTY_L30 > 0 ? (SERVER_AMZ_SALES_L30 / SERVER_AMZ_QTY_L30) : 0;
                setAmzSummaryBadge($('#avg-price-badge'), 'Price: $' + avgPrice.toFixed(2));

                let totalViewsAll = 0;
                let blueTriangleCount = 0;
                let clearanceCount = 0;
                let clearanceInv = 0;
                let couponCount = 0;
                allData.forEach(row => {
                    if (!row['is_parent_summary']) {
                        const couponSku = String(row['(Child) sku'] || row['Parent'] || '').trim().toUpperCase();
                        if (couponSku.indexOf('PARENT') !== 0) {
                            const cpnRaw = (row['cpn_pct'] != null && row['cpn_pct'] !== '') ? row['cpn_pct'] : row['_cpn_pct_applied'];
                            if ((parseFloat(cpnRaw) || 0) > 0) couponCount++;
                        }
                    }
                    if (!row['is_parent_summary'] && parseFloat(row['INV']) > 0) {
                        totalViewsAll += parseFloat(row['Sess30'] || 0);
                        const sku = String(row['(Child) sku'] || row['Parent'] || '').trim().toUpperCase();
                        if (sku.indexOf('PARENT') !== 0) {
                            if (parseFloat(row['A_L30'] || 0) > 0) totalSoldCount++;
                            else zeroSoldCount++;
                        }
                    }
                    if (amazonHasBlueTriangle(row)) blueTriangleCount++;
                    if (amazonIsClearanceChildRow(row)) {
                        clearanceCount++;
                        clearanceInv += parseFloat(row['INV']) || 0;
                    }
                });
                $('#amazon-clearance-badge').text(
                    (typeof amzStdClearanceSet !== 'undefined' && !amzStdClearanceSet)
                        ? 'C …'
                        : 'C ' + clearanceCount.toLocaleString() + ' · INV ' + Math.round(clearanceInv).toLocaleString()
                );
                const avgCVR = totalViewsAll > 0 ? (SERVER_AMZ_QTY_L30 / totalViewsAll * 100) : 0;
                setAmzSummaryBadge($('#avg-cvr-badge'), 'CVR: ' + avgCVR.toFixed(1) + '%');
                setAmzSummaryBadge($('#total-views-badge'), 'Views: ' + totalViews.toLocaleString());
                // Qty Sold badge is driven from real Amazon orders (server-computed, same source as
                // /amazon/daily-sales) so it matches that page — do NOT overwrite it with the per-SKU
                // A_L30 sum here.
                // Update sold counts
                $('#amazon-coupon-count').text(couponCount.toLocaleString());
                $('#total-sold-count').text(totalSoldCount.toLocaleString());
                $('#zero-sold-count').text(zeroSoldCount.toLocaleString());
                $('.sold-filter-badge[data-metric="sold_count"]').attr('data-live-value', totalSoldCount);
                $('.sold-filter-badge[data-metric="zero_sold_count"]').attr('data-live-value', zeroSoldCount);
                if (window.LmpMissingBadge) {
                    LmpMissingBadge.update('#amazon-lmp-missing-badge', allData, 'amazon');
                }
                if (window.PriceGtLmpBadge) {
                    PriceGtLmpBadge.update('#amazon-price-gt-lmp-badge', allData, 'amazon', 'price', lmpWithShipping);
                }
                if (window.PriceLt80LmpBadge) {
                    PriceLt80LmpBadge.update('#amazon-price-lt80-lmp-badge', allData, 'amazon', 'price');
                }
                $('#amazon-price-eq-lmp-badge').html(
                    '<i class="fas fa-equals"></i> ' + allData.filter(amazonPriceEqLandedLmp).length.toLocaleString()
                );
                $('#amazon-sprice-eq-lmp-badge').html(
                    'S PRC <i class="fas fa-equals"></i> LMP: ' + allData.filter(amazonSpriceEqLandedLmp).length.toLocaleString()
                );
                if (typeof amzRuleSpriceSlabsReady !== 'undefined' && !amzRuleSpriceSlabsReady) {
                    $('#amazon-blue-triangle-badge').html(
                        '<i class="fas fa-exclamation-triangle"></i> …'
                    );
                } else {
                    $('#amazon-blue-triangle-badge').html(
                        '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangleCount.toLocaleString()
                    );
                    if (!readOnly && blueTriangleCount > 0 && typeof window.amzPushLeftoverBlues === 'function') {
                        clearTimeout(window._amzLeftoverTimer);
                        window._amzLeftoverTimer = setTimeout(window.amzPushLeftoverBlues, 2000);
                    }
                }
                syncAmazonBlueTriangleBadgeState();

                // Filtered (active) row count — exclude parent summary rows
                const visibleRowCount = data.filter(function(row) {
                    if (row['is_parent_summary']) return false;
                    const sku = String(row['(Child) sku'] || row['Parent'] || '').trim().toUpperCase();
                    return !(sku.indexOf('PARENT ') === 0 || sku === 'PARENT');
                }).length;
                $('#rows-count-badge').text('Row: ' + visibleRowCount.toLocaleString());

                // Ads% (from /all-marketplace-master, Amazon channel).
                const amazonAdsPercent = parseFloat(AMAZON_CHANNEL_ADS_PCT) || 0;

                // GROI / GPFT / NROI / NPFT — real L30 orders, same as /amazon/daily-sales.
                // Not the sheet Total_pft / (LP × A_L30) path (today's list price). Not filter-dependent.
                const groiPercent = ORDERS_L30_GROI;
                setAmzSummaryBadge($('#groi-percent-badge'), 'GROI: ' + Math.round(groiPercent) + '%', Math.round(groiPercent));

                const nroiPercent = ORDERS_L30_NROI;
                setAmzSummaryBadge($('#nroi-percent-badge'), 'NROI: ' + Math.round(nroiPercent) + '%', Math.round(nroiPercent));
                
                setAmzSummaryBadge($('#total-pft-amt-badge'), 'PFT: $' + Math.round(ORDERS_L30_PFT), Math.round(ORDERS_L30_PFT));
                // Sales badge = real-orders 30-day sales (matches /amazon/daily-sales). Not filter-dependent.
                setAmzSummaryBadge($('#total-sales-amt-badge'), 'Sales: $' + Math.round(SERVER_AMZ_SALES_L30).toLocaleString('en-US'), Math.round(SERVER_AMZ_SALES_L30));
                setAmzSummaryBadge($('#total-qty-sold-badge'), 'Qty: ' + Math.round(SERVER_AMZ_QTY_L30).toLocaleString('en-US'), SERVER_AMZ_QTY_L30);
                setAmzSummaryBadge($('#amazon-ads-badge'), 'Ads: ' + (isFinite(amazonAdsPercent) ? (Math.round(amazonAdsPercent * 10) / 10) + '%' : 'N/A'), amazonAdsPercent);
                const amazonAdSales = (typeof AMAZON_AD_SALES === 'number' && isFinite(AMAZON_AD_SALES)) ? AMAZON_AD_SALES : null;
                const amazonAcosPct = (typeof AMAZON_ACOS_PCT === 'number' && isFinite(AMAZON_ACOS_PCT)) ? AMAZON_ACOS_PCT : null;
                setAmzSummaryBadge($('#amazon-ad-sales-badge'), 'Ads sales: ' + (amazonAdSales === null ? 'N/A' : '$' + Math.round(amazonAdSales).toLocaleString('en-US')), amazonAdSales);
                setAmzSummaryBadge($('#amazon-acos-badge'), 'ACOS: ' + (amazonAcosPct === null ? 'N/A' : (Math.round(amazonAcosPct * 10) / 10) + '%'), amazonAcosPct);
                const amzMoney = function (v) {
                    return (typeof v === 'number' && isFinite(v)) ? ('$' + Math.round(v).toLocaleString('en-US')) : 'N/A';
                };
                const amzPct = function (v) {
                    return (typeof v === 'number' && isFinite(v)) ? ((Math.round(v * 10) / 10) + '%') : 'N/A';
                };
                const amazonL30Spend = (typeof AMAZON_L30_SPEND === 'number' && isFinite(AMAZON_L30_SPEND)) ? AMAZON_L30_SPEND : null;
                const amazonYSpend = (typeof AMAZON_Y_SPEND === 'number' && isFinite(AMAZON_Y_SPEND)) ? AMAZON_Y_SPEND : null;
                const amazonYAcos = (typeof AMAZON_Y_ACOS_PCT === 'number' && isFinite(AMAZON_Y_ACOS_PCT)) ? AMAZON_Y_ACOS_PCT : null;
                const amazonYSalesPct = (typeof AMAZON_Y_SALES_PCT === 'number' && isFinite(AMAZON_Y_SALES_PCT)) ? AMAZON_Y_SALES_PCT : null;
                const amazonYBgtPct = (typeof AMAZON_Y_BGT_PCT === 'number' && isFinite(AMAZON_Y_BGT_PCT)) ? AMAZON_Y_BGT_PCT : null;
                const amazonYUtilized = (typeof AMAZON_Y_UTILIZED_PCT === 'number' && isFinite(AMAZON_Y_UTILIZED_PCT)) ? AMAZON_Y_UTILIZED_PCT : null;
                const amazonTacosPct = (amazonL30Spend !== null && SERVER_AMZ_SALES_L30 > 0) ? (amazonL30Spend / SERVER_AMZ_SALES_L30 * 100) : null;
                setAmzSummaryBadge($('#amazon-tacos-badge'), 'TACOS%: ' + amzPct(amazonTacosPct), amazonTacosPct);
                setAmzSummaryBadge($('#amazon-l30-spend-badge'), 'L30 spend: ' + amzMoney(amazonL30Spend), amazonL30Spend);
                setAmzSummaryBadge($('#amazon-y-spend-badge'), 'Y spend: ' + amzMoney(amazonYSpend), amazonYSpend);
                setAmzSummaryBadge($('#amazon-y-acos-badge'), 'Y ACOS%: ' + amzPct(amazonYAcos), amazonYAcos);
                const amazonYTacos = (typeof AMAZON_Y_TACOS_PCT === 'number' && isFinite(AMAZON_Y_TACOS_PCT)) ? AMAZON_Y_TACOS_PCT : null;
                setAmzSummaryBadge($('#amazon-y-tacos-badge'), 'Y TACOS%: ' + amzPct(amazonYTacos), amazonYTacos);
                const amazonYSalesTotal = (typeof AMAZON_Y_SALES_TOTAL === 'number' && isFinite(AMAZON_Y_SALES_TOTAL)) ? AMAZON_Y_SALES_TOTAL : null;
                setAmzSummaryBadge($('#amazon-y-sales-pct-badge'), 'Y Sales: ' + amzMoney(amazonYSalesTotal), amazonYSalesTotal);
                const amazonYCvr = (typeof AMAZON_Y_CVR_PCT === 'number' && isFinite(AMAZON_Y_CVR_PCT)) ? AMAZON_Y_CVR_PCT : null;
                setAmzSummaryBadge($('#amazon-y-cvr-badge'), 'Y CVR%: ' + amzPct(amazonYCvr), amazonYCvr);
                const amazonYBgt = (typeof AMAZON_Y_BGT === 'number' && isFinite(AMAZON_Y_BGT)) ? AMAZON_Y_BGT : null;
                setAmzSummaryBadge($('#amazon-y-bgt-pct-badge'), 'Y bgt: ' + amzMoney(amazonYBgt), amazonYBgt);
                setAmzSummaryBadge($('#amazon-y-utilized-badge'), 'Y utilized %: ' + amzPct(amazonYUtilized), amazonYUtilized);
                
                const avgGpft = ORDERS_L30_GPFT;
                setAmzSummaryBadge($('#avg-gpft-badge'), 'GPFT: ' + Math.round(avgGpft) + '%', Math.round(avgGpft));
                
                // AVG PFT% (Net Profit %) = GPFT% − Ads%  (Ads% from /all-marketplace-master, Amazon channel)
                const avgPft = avgGpft - amazonAdsPercent;
                setAmzSummaryBadge($('#avg-pft-badge'), 'NPFT: ' + Math.round(avgPft) + '%', Math.round(avgPft));
                // Projected Views = Σ Views × (P-Sales ÷ L30 Sales) — same 30-day pace as P-Sales.
                const pViewsProjected = (SERVER_AMZ_SALES_L30 > 0 && AMAZON_P_SALES > 0)
                    ? totalViewsAll * (AMAZON_P_SALES / SERVER_AMZ_SALES_L30)
                    : totalViewsAll;
                setAmzSummaryBadge($('#amazon-p-views-badge'), 'Views: ' + Math.round(pViewsProjected).toLocaleString('en-US'), Math.round(pViewsProjected));
                // Projected CVR = P Qty ÷ P Views (same 30-day pace for both).
                const pCvrProjected = (pViewsProjected > 0 && AMAZON_P_QTY > 0) ? (AMAZON_P_QTY / pViewsProjected * 100) : null;
                setAmzSummaryBadge($('#amazon-p-cvr-badge'), 'CVR%: ' + amzPct(pCvrProjected), pCvrProjected);
                if (typeof syncAmzSummaryTrendDots === 'function') syncAmzSummaryTrendDots();
                
                // Save badge stats daily (fire-and-forget, once per page load)
                // Only save when totalSkuCount > 0 (proof that real data was processed)
                if (!window._badgeStatsSaved && totalSkuCount > 0) {
                    window._badgeStatsSaved = true;
                    // CVR Price Rule modal SKU counts (saved targets) for its history dots.
                    const cvrRuleCounts = (typeof amzCvrRuleCounts === 'function') ? amzCvrRuleCounts(amzCvrRule).counts : { down: '', same: '', up: '' };
                    $.post('/amazon-badge-stats-save', {
                        cvr_down_count: cvrRuleCounts.down,
                        cvr_same_count: cvrRuleCounts.same,
                        cvr_up_count: cvrRuleCounts.up,
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        sold_count: totalSoldCount,
                        zero_sold_count: zeroSoldCount,
                        map_count: mapCount,
                        nmap_count: missingCount,
                        missing_count: missingAmazonCount,
                        missing_fba_count: 0,
                        missing_nonfba_count: missingAmazonCount,
                        prc_gt_lmp_count: prcGtLmpCount,
                        total_pft: Math.round(ORDERS_L30_PFT),
                        total_sales: Math.round(SERVER_AMZ_SALES_L30),
                        gpft_pct: Math.round(avgGpft),
                        npft_pct: Math.round(avgPft),
                        groi_pct: Math.round(groiPercent),
                        nroi_pct: Math.round(nroiPercent),
                        tcos_pct: amazonAdsPercent,
                        total_l30_orders: SERVER_AMZ_QTY_L30,
                        p_sales: Math.round(AMAZON_P_SALES),
                        p_qty: Math.round(AMAZON_P_QTY),
                        p_groi_pct: AMAZON_P_GROI,
                        p_npft: AMAZON_P_NPFT,
                        p_nroi_pct: AMAZON_P_NROI,
                        p_ads_pct: AMAZON_P_ADS,
                        p_acos_pct: AMAZON_P_ACOS,
                        p_views: Math.round(pViewsProjected),
                        // Yesterday block (null / N/A is sent as '' and skipped by the server)
                        y_spend: amazonYSpend === null ? '' : amazonYSpend,
                        y_acos_pct: amazonYAcos === null ? '' : amazonYAcos,
                        y_tacos_pct: amazonYTacos === null ? '' : amazonYTacos,
                        y_sales: amazonYSalesTotal === null ? '' : amazonYSalesTotal,
                        y_cvr_pct: amazonYCvr === null ? '' : amazonYCvr,
                        y_bgt: amazonYBgt === null ? '' : amazonYBgt,
                        y_utilized_pct: amazonYUtilized === null ? '' : amazonYUtilized
                    });
                }
            
                if (window.AnalyticsDilBadge) {
                    var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                        : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                        : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return table.getData() || []; } catch (e) { return []; } })()
                        : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
                    AnalyticsDilBadge.paintFromRows(__dilRows);
                }
            }
            window.updateAmazonSummary = updateSummary;

            /*
             * Column visibility — 4 groups (Basic / Price / Ads / Other).
             * Persists in channel_tabulator_column_settings (channel = amazon_tabulator).
             * Every column with a field is listed; none are removed.
             */
            const COL_VIS_BASE_KEYS = ['basic', 'price', 'discounts', 'ads', 'other'];
            const COL_VIS_BASE_LABELS = {
                basic: 'Basic',
                price: 'Price',
                discounts: 'Discounts',
                ads: 'Ads',
                other: 'Other'
            };
            // Your own headers (added with "+ Add header" in the Columns menu): [{ key: 'u_xxxx', label }]. Saved in this browser.
            const AMAZON_COL_GROUP_STORAGE = 'amazon_tabulator_col_groups_v1';
            function loadAmazonColGroups() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(AMAZON_COL_GROUP_STORAGE) || '[]');
                    return (Array.isArray(parsed) ? parsed : []).filter(function(g) {
                        return g && /^u_[a-z0-9]+$/.test(String(g.key || '')) && String(g.label || '').trim();
                    }).map(function(g) { return { key: String(g.key), label: String(g.label).trim().slice(0, 30) }; });
                } catch (e) { return []; }
            }
            function saveAmazonColGroups(list) {
                try { localStorage.setItem(AMAZON_COL_GROUP_STORAGE, JSON.stringify(list || [])); } catch (e) { /* ignore */ }
            }
            /** Built-in headers first, then yours (read each time, so a new header is picked up at once). */
            function amazonColVisKeys() { return COL_VIS_BASE_KEYS.concat(loadAmazonColGroups().map(function(g) { return g.key; })); }
            // New names you gave to the built-in headers (Basic, Price ...): { key: label }.
            const AMAZON_COL_LABEL_STORAGE = 'amazon_tabulator_col_labels_v1';
            function loadAmazonColLabels() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(AMAZON_COL_LABEL_STORAGE) || '{}');
                    return (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) ? parsed : {};
                } catch (e) { return {}; }
            }
            function saveAmazonColLabels(map) {
                try { localStorage.setItem(AMAZON_COL_LABEL_STORAGE, JSON.stringify(map || {})); } catch (e) { /* ignore */ }
            }
            function amazonColVisLabel(key) {
                if (COL_VIS_BASE_LABELS[key]) {
                    const custom = String(loadAmazonColLabels()[key] || '').trim();
                    return custom || COL_VIS_BASE_LABELS[key];
                }
                const g = loadAmazonColGroups().filter(function(x) { return x.key === key; })[0];
                return g ? g.label : key;
            }
            function amazonColVisIsCustom(key) { return COL_VIS_BASE_KEYS.indexOf(key) === -1; }

            function amazonColVisPlainTitle(def) {
                const field = def && def.field ? String(def.field) : '';
                if (field === 'row_select') return 'Row Select';
                if (field === 'push_prc') return 'Push Prc';
                if (field === 'age_discount') return 'Age Disc';
                if (field === 'dil_discount') return 'Dil Disc';
                if (field === 'buss_discount') return 'B Disc';
                if (field === 'zero_sold_discount') return '0 Sold';
                if (field === 'cvr_discount') return 'CVR Disc.';
                if (field === 'review_discount') return 'Rev Disc.';
                if (field === 'sum_discount') return 'Sum disc';
                if (field === 'sum_discount_amt') return 'Sum Disc $';
                if (field === 't_discounts') return 'T Discounts';
                if (field === 'SPRC_DIL') return 'Sprc Dil';
                const raw = (def && def.title != null) ? def.title : field;
                const t = String(raw).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
                return t || field;
            }

            function classifyAmazonColumn(field, title) {
                const f = String(field || '');
                // Every discount column goes under one Discounts header.
                if (/^(age|dil|lmp|moq_m|buss|pricing|roi|zero_sold|cvr|review|sum)_discount(_amt)?$|^t_discounts$/i.test(f)) return 'discounts';
                const t = String(title || field || '').toLowerCase();
                const fl = f.toLowerCase();

                // Ads — ad spend / campaign / ROAS style metrics (if present)
                if (
                    /^(nra|kw_spend|hl_spend|pt_spend|total_spend|acos|roas|ads_percent|ad_spend)$/i.test(f) ||
                    /\b(ads?|acos|roas|spend|campaign|tacos)\b/i.test(t)
                ) {
                    return 'ads';
                }

                // Price — selling price, LMP, SPRICE, profit/ROI %
                if (
                    /^(price|ship_productmaster|gpft%|groi%|pft%|nroi|standard_price|std_nroi|std_npft|lmp_price|linked_lmp_skus|linked_lmp_sku_add|lmp_diff_pct|std_prc_diff|c_std_npft_usd|c_std_npft_pct|c_std_gpft_pct|c_std_gpft_usd|c_std_groi_pct|c_std_nroi_pct|amz_chg|sprice|sprc_dil|min_price|business_price|max_price|push_prc|age_discount|dil_discount|buss_discount|zero_sold_discount|cvr_discount|review_discount|sum_discount|sum_discount_amt|t_discounts|sgpft|sgroi|spft%|sroi)$/i.test(f) ||
                    /\b(price|prc|ship|gpft|groi|nroi|pft|sp\b|lmp|s\s*prc|sprc\s*dil|push|sgpft|sroi|snpft|snroi|diff)\b/i.test(t)
                ) {
                    return 'price';
                }

                // Basic — identity, CVR, inventory, listing links, dil/views
                if (
                    /^(row_select|parent|image_path|\(child\) sku|cvr_l30|amz_avg_rating|asin|seller_asin_link|inv|inv_amz|l30|e dil%|a_l30|a dil %|sess30|sess7)$/i.test(f) ||
                    /\b(parent|image|sku|cvr|miss|reviews?|buyer|seller|inv|ov\s*l30|dil|a\s*l30|view)\b/i.test(t)
                ) {
                    return 'basic';
                }

                // Other — review/issue/action notes and anything unmatched
                if (
                    /^(issue_found|action_taken)$/i.test(f) ||
                    /\b(issue|action)\b/i.test(t)
                ) {
                    return 'other';
                }

                // Fallback by field list so nothing is dropped
                if (fl.includes('cvr') || fl.includes('inv') || fl.includes('sku') || fl.includes('parent') || fl.includes('dil')) {
                    return 'basic';
                }
                if (fl.includes('price') || fl.includes('lmp') || fl.includes('sprice') || fl.includes('gpft') || fl.includes('groi') || fl.includes('roi') || fl.includes('pft')) {
                    return 'price';
                }
                return 'other';
            }

            const AMAZON_COL_CAT_STORAGE = 'amazon_tabulator_col_cats_v1';
            function loadAmazonColCats() {
                try {
                    const raw = localStorage.getItem(AMAZON_COL_CAT_STORAGE);
                    const parsed = raw ? JSON.parse(raw) : {};
                    return (parsed && typeof parsed === 'object') ? parsed : {};
                } catch (e) {
                    return {};
                }
            }
            function saveAmazonColCats(map) {
                try { localStorage.setItem(AMAZON_COL_CAT_STORAGE, JSON.stringify(map || {})); } catch (e) { /* ignore */ }
            }
            // A column can also show under other headers: { field: [header keys] } (copies; the column itself stays one column).
            const AMAZON_COL_EXTRA_STORAGE = 'amazon_tabulator_col_extra_v1';
            function loadAmazonColExtras() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(AMAZON_COL_EXTRA_STORAGE) || '{}');
                    return (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) ? parsed : {};
                } catch (e) { return {}; }
            }
            function saveAmazonColExtras(map) {
                try { localStorage.setItem(AMAZON_COL_EXTRA_STORAGE, JSON.stringify(map || {})); } catch (e) { /* ignore */ }
            }
            function amazonColExtraAdd(field, cat) {
                const ex = loadAmazonColExtras();
                const list = Array.isArray(ex[field]) ? ex[field] : [];
                if (list.indexOf(cat) === -1) list.push(cat);
                ex[field] = list;
                saveAmazonColExtras(ex);
            }
            function amazonColExtraRemove(field, cat) {
                const ex = loadAmazonColExtras();
                if (!Array.isArray(ex[field])) return;
                ex[field] = ex[field].filter(function(c) { return c !== cat; });
                if (!ex[field].length) delete ex[field];
                saveAmazonColExtras(ex);
            }
            /** Same column shown under several headers: keep every checkbox of one field equal, and every header tick right. */
            function amazonColVisSyncField(menu, field, checked) {
                menu.querySelectorAll('.col-vis-item input.col-vis-field-toggle').forEach(function(cb) {
                    if ((cb.getAttribute('data-field') || cb.value) === field) cb.checked = checked;
                });
                menu.querySelectorAll('.col-vis-group').forEach(syncAmazonGroupHeaderCheckbox);
            }
            // Order of the columns inside each header: { header key: [fields] }. Changed by dragging a column up / down in its header.
            const AMAZON_COL_ORDER_STORAGE = 'amazon_tabulator_col_order_v1';
            function loadAmazonColOrder() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(AMAZON_COL_ORDER_STORAGE) || '{}');
                    return (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) ? parsed : {};
                } catch (e) { return {}; }
            }
            function amazonColVisSaveOrder(list) {
                if (!list) return;
                const ord = loadAmazonColOrder();
                ord[list.dataset.category] = Array.from(list.children).filter(function(li) { return li.classList.contains('col-vis-item'); })
                    .map(function(li) { return li.dataset.field; });
                try { localStorage.setItem(AMAZON_COL_ORDER_STORAGE, JSON.stringify(ord)); } catch (e) { /* ignore */ }
            }
            /** Put the columns of every header in their saved order (columns with no saved place keep their order, after the placed ones). */
            function amazonColVisApplyOrder(lists) {
                const ord = loadAmazonColOrder();
                Object.keys(lists).forEach(function(cat) {
                    const saved = ord[cat];
                    if (!Array.isArray(saved)) return;
                    const rank = function(f) { const i = saved.indexOf(f); return i < 0 ? 1e6 : i; };
                    Array.from(lists[cat].children).map(function(li, i) { return { li: li, i: i }; })
                        .sort(function(a, b) { return (rank(a.li.dataset.field) - rank(b.li.dataset.field)) || (a.i - b.i); })
                        .forEach(function(o) { lists[cat].appendChild(o.li); });
                });
            }
            let amazonColVisDropRef = null;      // { li, after }: where a dragged column will land
            let amazonColVisActiveCat = '';      // header that Ctrl+V pastes into
            let amazonColVisFlashMsg = '';       // one-time message shown after the menu is rebuilt
            function amazonColVisClearDropMarks(root) {
                (root || document).querySelectorAll('.col-vis-drop-before, .col-vis-drop-after').forEach(function(el) {
                    el.classList.remove('col-vis-drop-before', 'col-vis-drop-after');
                });
            }
            function bindAmazonColVisDrag(li, groupEls) {
                li.draggable = true;
                li.addEventListener('dragstart', function(e) {
                    e.stopPropagation();
                    li.classList.add('col-vis-dragging');
                    e.dataTransfer.setData('text/plain', li.dataset.field || '');
                    e.dataTransfer.setData('text/col-vis-field', li.dataset.field || '');
                    e.dataTransfer.setData('text/col-vis-from', li.dataset.group || '');
                    e.dataTransfer.effectAllowed = 'move';
                });
                li.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    const r = li.getBoundingClientRect();
                    const after = (e.clientY - r.top) > r.height / 2;
                    amazonColVisClearDropMarks(li.parentNode);
                    li.classList.add(after ? 'col-vis-drop-after' : 'col-vis-drop-before');
                    amazonColVisDropRef = { li: li, after: after };
                });
                li.addEventListener('dragend', function() {
                    amazonColVisDropRef = null;
                    amazonColVisClearDropMarks(li.closest('#column-dropdown-menu'));
                    li.classList.remove('col-vis-dragging');
                    Object.keys(groupEls).forEach(function(k) {
                        groupEls[k].classList.remove('col-vis-drop-over');
                    });
                });
            }
            function bindAmazonColVisDropZone(group, list, groupEls) {
                [group, list].forEach(function(zone) {
                    zone.addEventListener('dragover', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        group.classList.add('col-vis-drop-over');
                        if (!e.target.closest || !e.target.closest('.col-vis-item')) amazonColVisDropRef = null;
                        e.dataTransfer.dropEffect = 'move';
                    });
                    zone.addEventListener('dragleave', function(e) {
                        if (!group.contains(e.relatedTarget)) group.classList.remove('col-vis-drop-over');
                    });
                    zone.addEventListener('drop', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        group.classList.remove('col-vis-drop-over');
                        const field = e.dataTransfer.getData('text/col-vis-field')
                            || e.dataTransfer.getData('text/plain');
                        if (!field) return;
                        const menu = document.getElementById('column-dropdown-menu');
                        const from = e.dataTransfer.getData('text/col-vis-from');
                        const li = menu ? (menu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"][data-group="' + CSS.escape(from) + '"]')
                            || menu.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]')) : null;
                        if (!li) return;
                        const nextCat = group.dataset.category;
                        if (!nextCat) return;
                        // Where in the list it lands: before / after the column it was dropped on, else at the end.
                        const ref = (amazonColVisDropRef && list.contains(amazonColVisDropRef.li) && amazonColVisDropRef.li !== li) ? amazonColVisDropRef : null;
                        const place = function() {
                            if (ref) list.insertBefore(li, ref.after ? ref.li.nextSibling : ref.li);
                            else list.appendChild(li);
                        };
                        amazonColVisDropRef = null;
                        amazonColVisClearDropMarks(menu);
                        // Same header: only the order changes.
                        if (li.dataset.group === nextCat) {
                            place();
                            amazonColVisSaveOrder(list);
                            amazonScheduleColumnArrangement();
                            return;
                        }
                        // The column is already under that header (same column in two headers is allowed, twice in one is not).
                        if (list.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]')) return;
                        const fromGroup = li.closest('.col-vis-group');
                        const prevCat = li.dataset.group;
                        place();
                        li.dataset.group = nextCat;
                        const cb = li.querySelector('input[type="checkbox"]');
                        if (cb) cb.dataset.group = nextCat;
                        if (li.dataset.copy === '1') {
                            amazonColExtraRemove(field, prevCat);
                            amazonColExtraAdd(field, nextCat);
                        } else {
                            const cats = loadAmazonColCats();
                            cats[field] = nextCat;
                            saveAmazonColCats(cats);
                        }
                        syncAmazonGroupHeaderCheckbox(fromGroup);
                        syncAmazonGroupHeaderCheckbox(group);
                        amazonColVisSaveOrder(list);
                        amazonColVisSaveOrder(fromGroup ? fromGroup.querySelector('.col-vis-group-list') : null);
                        amazonScheduleColumnArrangement();
                    });
                });
            }

            function syncAmazonGroupHeaderCheckbox(groupEl) {
                if (!groupEl) return;
                const headerCb = groupEl.querySelector('.col-vis-group-toggle');
                const itemCbs = groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]');
                if (!headerCb || !itemCbs.length) return;
                let checked = 0;
                itemCbs.forEach(function(cb) { if (cb.checked) checked++; });
                headerCb.checked = checked === itemCbs.length;
                headerCb.indeterminate = checked > 0 && checked < itemCbs.length;
            }

            function buildColumnDropdown() {
                const menu = document.getElementById("column-dropdown-menu");
                if (!menu) return;
                menu.innerHTML = '';

                fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
                        method: 'GET',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    })
                    .then(res => res.json())
                    .then(savedVisibility => {
                        const map = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};
                        const catOverrides = loadAmazonColCats();
                        const extras = loadAmazonColExtras();

                        const groupsLi = document.createElement("li");
                        groupsLi.className = "col-vis-full";
                        const groupsWrap = document.createElement("div");
                        groupsWrap.className = "col-vis-groups";

                        const lists = {};
                        const groupEls = {};
                        const visKeys = amazonColVisKeys();

                        // Toolbar: quick search over every column + add your own header.
                        const toolbarLi = document.createElement("li");
                        toolbarLi.className = "col-vis-full";
                        toolbarLi.innerHTML = '<div class="col-vis-toolbar">'
                            + '<input type="search" class="form-control form-control-sm col-vis-search" placeholder="Quick search columns…" autocomplete="off">'
                            + '<input type="text" class="form-control form-control-sm col-vis-newname" maxlength="30" placeholder="New header name" autocomplete="off">'
                            + '<button type="button" class="btn btn-sm btn-primary col-vis-addgroup" title="Add a new header (column group)">+ Add header</button>'
                            + '<button type="button" class="btn btn-sm btn-success col-vis-save ms-auto" title="Arrange the table columns as shown here, save, and close">Save &amp; Close</button>'
                            + '</div>'
                            + '<div class="col-vis-hint"><span class="col-vis-status"></span>'
                            + '<span class="text-muted">⌘/Ctrl + click a column to select (Shift = range) · ⌘/Ctrl+C copy · ⌘/Ctrl+V paste into the highlighted header · drag a column to move or re-order it</span></div>';
                        menu.appendChild(toolbarLi);
                        if (amazonColVisFlashMsg) {
                            toolbarLi.querySelector('.col-vis-status').textContent = amazonColVisFlashMsg + ' ';
                            amazonColVisFlashMsg = '';
                        }

                        visKeys.forEach(function(cat) {
                            const group = document.createElement("div");
                            group.className = "col-vis-group" + (amazonColVisIsCustom(cat) ? " col-vis-group-custom" : "");
                            group.dataset.category = cat;
                            if (cat === amazonColVisActiveCat) group.classList.add("col-vis-active");

                            const titleEl = document.createElement("label");
                            titleEl.className = "col-vis-group-title";
                            const groupCb = document.createElement("input");
                            groupCb.type = "checkbox";
                            groupCb.className = "col-vis-group-toggle";
                            groupCb.dataset.group = cat;
                            groupCb.title = "Select / deselect all in " + amazonColVisLabel(cat);
                            titleEl.appendChild(groupCb);
                            titleEl.appendChild(document.createTextNode(amazonColVisLabel(cat)));
                            group.appendChild(titleEl);

                            // Every header: a search box that finds any column and adds it here, and a rename button.
                            // Your own headers also get a delete button.
                            const tools = document.createElement("div");
                            tools.className = "col-vis-group-tools";
                            tools.innerHTML = '<input type="search" class="form-control form-control-sm col-vis-group-search" placeholder="Search &amp; add column…" autocomplete="off" data-category="' + cat + '">'
                                + '<button type="button" class="btn btn-sm btn-outline-secondary col-vis-rename" data-category="' + cat + '" title="Rename this header"><i class="fas fa-pen"></i></button>'
                                + (amazonColVisIsCustom(cat)
                                    ? '<button type="button" class="btn btn-sm btn-outline-danger col-vis-delgroup" data-category="' + cat + '" title="Delete this header (its columns go back to their normal header)"><i class="fas fa-trash-alt"></i></button>'
                                    : '');
                            group.appendChild(tools);
                            const results = document.createElement("div");
                            results.className = "col-vis-group-results";
                            results.style.display = "none";
                            group.appendChild(results);

                            const list = document.createElement("ul");
                            list.className = "col-vis-group-list";
                            list.dataset.category = cat;
                            group.appendChild(list);
                            groupsWrap.appendChild(group);
                            lists[cat] = list;
                            groupEls[cat] = group;
                            bindAmazonColVisDropZone(group, list, groupEls);
                        });

                        table.getColumns().forEach(col => {
                            const def = col.getDefinition();
                            const field = def.field;
                            if (!field) return;

                            const title = amazonColVisPlainTitle(def);
                            let cat = catOverrides[field];
                            if (visKeys.indexOf(cat) === -1) {
                                cat = classifyAmazonColumn(field, title);
                            }
                            if (amazonSkipColVisField(field)) return;
                            const isVisible = amazonVisibilityIsStale(map)
                                ? (def.visible !== false)
                                : (map.hasOwnProperty(field) ? (map[field] !== false) : col.isVisible());

                            const makeItem = function(itemCat, isCopy) {
                                const li = document.createElement("li");
                                li.className = "col-vis-item";
                                li.dataset.field = field;
                                li.dataset.group = itemCat;
                                if (isCopy) li.dataset.copy = '1';

                                const label = document.createElement("label");
                                const checkbox = document.createElement("input");
                                checkbox.type = "checkbox";
                                checkbox.value = field;
                                checkbox.setAttribute('data-field', field);
                                checkbox.className = "col-vis-field-toggle";
                                checkbox.dataset.group = itemCat;
                                checkbox.checked = isVisible;

                                label.appendChild(checkbox);
                                label.appendChild(document.createTextNode(' ' + title));
                                label.title = title + ' (drag to another header)';
                                li.appendChild(label);
                                const xBtn = document.createElement("button");
                                xBtn.type = "button";
                                xBtn.className = "col-vis-item-x";
                                xBtn.innerHTML = "&times;";
                                xBtn.dataset.field = field;
                                xBtn.title = isCopy ? "Remove from this header" : "Remove from this header (in a normal header: hide the column)";
                                li.appendChild(xBtn);
                                bindAmazonColVisDrag(li, groupEls);
                                lists[itemCat].appendChild(li);
                            };
                            makeItem(cat, false);
                            // The same column also shown under other headers.
                            const extraCats = extras[field];
                            if (Array.isArray(extraCats)) {
                                extraCats.forEach(function(c) {
                                    if (c !== cat && lists[c]) makeItem(c, true);
                                });
                            }
                        });

                        amazonColVisApplyOrder(lists);
                        // Headers that already have a saved order: keep it equal to what the menu shows now (new copies, removed columns).
                        Object.keys(loadAmazonColOrder()).forEach(function(cat) { if (lists[cat]) amazonColVisSaveOrder(lists[cat]); });
                        visKeys.forEach(function(cat) {
                            syncAmazonGroupHeaderCheckbox(groupEls[cat]);
                        });

                        groupsLi.appendChild(groupsWrap);
                        menu.appendChild(groupsLi);
                    })
                    .catch(err => console.error('Error loading column visibility:', err));
            }

            function amazonVisibilityIsStale(map) {
                if (!map || typeof map !== 'object') return false;
                return Object.keys(AMAZON_REMOVED_COL_FIELDS).some(function(f) {
                    return Object.prototype.hasOwnProperty.call(map, f);
                });
            }

            function applyAmazonColumnDefinitionDefaults() {
                table.getColumns().forEach(function(col) {
                    const def = col.getDefinition();
                    if (!def.field || def.field === '__schema') return;
                    if (def.visible === false) col.hide();
                    else col.show();
                });
            }

            function saveColumnVisibilityToServer() {
                const visibility = {};
                table.getColumns().forEach(col => {
                    const field = col.getDefinition().field;
                    if (field && !amazonSkipColVisField(field)) {
                        visibility[field] = col.isVisible();
                    }
                });

                fetch(TABULATOR_COLUMN_VISIBILITY_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({
                        channel: TABULATOR_COLUMN_CHANNEL,
                        visibility: visibility
                    })
                }).catch(err => console.error('Error saving column visibility:', err));
            }

            /** Saved layouts hid Sprc Dil while it was forced off. Show it once, then keep the user's choice. */
            function amazonRevealSprcDil() {
                try {
                    if (localStorage.getItem('amazon_sprc_dil_revealed') === '1') return;
                    localStorage.setItem('amazon_sprc_dil_revealed', '1');
                } catch (e) { /* ignore */ }
                try { table.showColumn('SPRC_DIL'); } catch (e) {}
                saveColumnVisibilityToServer();
            }

            function applyColumnVisibilityFromServer() {
                return fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
                        method: 'GET',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    })
                    .then(res => res.json())
                    .then(savedVisibility => {
                        if (!savedVisibility || typeof savedVisibility !== 'object' || amazonVisibilityIsStale(savedVisibility)) {
                            applyAmazonColumnDefinitionDefaults();
                            saveColumnVisibilityToServer();
                        } else {
                            table.getColumns().forEach(col => {
                                const field = col.getDefinition().field;
                                if (amazonSkipColVisField(field)) return;
                                if (!savedVisibility.hasOwnProperty(field)) return;
                                if (savedVisibility[field]) col.show();
                                else col.hide();
                            });
                        }
                        amazonRevealSprcDil();
                    })
                    .catch(err => console.error('Error applying column visibility:', err));
            }

            function currentAmazonColumnOrder() {
                if (!table) return [];
                return table.getColumns()
                    .map(function(col) { return col.getField(); })
                    .filter(function(f) { return !!f; });
            }

            function saveAmazonColumnOrderToServer() {
                if (!table || amazonApplyingColumnOrder) return;
                const order = currentAmazonColumnOrder();
                if (!order.length) return;
                fetch(TABULATOR_COLUMN_ORDER_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    body: JSON.stringify({
                        channel: TABULATOR_COLUMN_CHANNEL,
                        order: order
                    })
                }).catch(err => console.error('Error saving column order:', err));
            }

            function scheduleAmazonColumnOrderSave() {
                if (amazonColumnOrderSaveTimer) clearTimeout(amazonColumnOrderSaveTimer);
                amazonColumnOrderSaveTimer = setTimeout(saveAmazonColumnOrderToServer, 350);
            }

            function applyAmazonColumnOrder(order) {
                if (!table || !Array.isArray(order) || !order.length) return;
                const existing = currentAmazonColumnOrder();
                if (!existing.length) return;

                const valid = [];
                const seen = {};
                order.forEach(function(f) {
                    if (!f || seen[f] || existing.indexOf(f) === -1) return;
                    seen[f] = true;
                    valid.push(f);
                });
                existing.forEach(function(f) {
                    if (seen[f]) return;
                    seen[f] = true;
                    let inserted = false;
                    const existingIdx = existing.indexOf(f);
                    for (let j = existingIdx - 1; j >= 0; j--) {
                        const prevIdx = valid.indexOf(existing[j]);
                        if (prevIdx !== -1) {
                            valid.splice(prevIdx + 1, 0, f);
                            inserted = true;
                            break;
                        }
                    }
                    if (!inserted) valid.unshift(f);
                });

                const priceIdx = valid.indexOf('price');
                const sprcDilIdx = valid.indexOf('SPRC_DIL');
                const spriceIdx = valid.indexOf('SPRICE');
                if (priceIdx !== -1 && (spriceIdx !== -1 || sprcDilIdx !== -1)) {
                    if (spriceIdx !== -1) valid.splice(valid.indexOf('SPRICE'), 1);
                    if (valid.indexOf('SPRC_DIL') !== -1) valid.splice(valid.indexOf('SPRC_DIL'), 1);
                    let insertAt = valid.indexOf('price') + 1;
                    if (sprcDilIdx !== -1) {
                        valid.splice(insertAt, 0, 'SPRC_DIL');
                        insertAt++;
                    }
                    if (spriceIdx !== -1) {
                        valid.splice(insertAt, 0, 'SPRICE');
                    }
                }

                // Keep the S-metrics together in a fixed order (SGROI, SGPFT, SNROI, SNPFT), even when a
                // saved per-user order has them scattered. They land where the left-most of the four was.
                const sMetricOrder = ['SGROI', 'SGPFT', 'SROI', 'Spft%'];
                const sMetricPresent = sMetricOrder.filter(function(f) { return valid.indexOf(f) !== -1; });
                if (sMetricPresent.length > 1) {
                    const sAnchor = Math.min.apply(null, sMetricPresent.map(function(f) { return valid.indexOf(f); }));
                    sMetricPresent.forEach(function(f) { valid.splice(valid.indexOf(f), 1); });
                    Array.prototype.splice.apply(valid, [sAnchor, 0].concat(sMetricPresent));
                }

                const shipIdx = valid.indexOf('Ship_productmaster');
                if (shipIdx !== -1) {
                    valid.splice(shipIdx, 1);
                    valid.push('Ship_productmaster');
                    ['kw_spend_l30', 'pt_spend_l30', 'kw_pt_spend_l30', 'lt_spend', 'lt_sales', 'lt_sold', 'lt_cps', 'lt_tcos', 'lt_cpc', 'lt_tcps'].forEach(function(f) {
                        const i = valid.indexOf(f);
                        if (i !== -1) valid.splice(i, 1);
                        if (existing.indexOf(f) !== -1) valid.push(f);
                    });
                }

                amazonApplyingColumnOrder = true;
                try {
                    for (let i = 0; i < valid.length; i++) {
                        const field = valid[i];
                        const cols = table.getColumns().filter(function(c) { return !!c.getField(); });
                        const currentIdx = cols.findIndex(function(c) { return c.getField() === field; });
                        if (currentIdx === i || currentIdx < 0) continue;
                        if (i === 0) {
                            const firstField = cols[0].getField();
                            if (firstField && firstField !== field) {
                                table.moveColumn(field, firstField, false);
                            }
                        } else {
                            const prevField = valid[i - 1];
                            if (prevField) table.moveColumn(field, prevField, true);
                        }
                    }
                } catch (err) {
                    console.error('Error applying column order:', err);
                } finally {
                    amazonApplyingColumnOrder = false;
                }
            }

            /**
             * Table column order from the Columns menu. A header you made (or whose columns you re-ordered) becomes one block of
             * columns in the table, in the order shown in the menu, starting where its left-most column already was.
             * Your own headers go first, so a column kept in one of them follows it. Headers you never touched change nothing.
             */
            function amazonColumnArrangementGroups() {
                const groups = [];
                const catsMap = loadAmazonColCats();
                const extras = loadAmazonColExtras();
                const ord = loadAmazonColOrder();
                loadAmazonColGroups().forEach(function(g) {
                    const members = new Set();
                    Object.keys(catsMap).forEach(function(f) { if (catsMap[f] === g.key) members.add(f); });
                    Object.keys(extras).forEach(function(f) { if (Array.isArray(extras[f]) && extras[f].indexOf(g.key) !== -1) members.add(f); });
                    const saved = Array.isArray(ord[g.key]) ? ord[g.key] : [];
                    const list = saved.filter(function(f) { return members.has(f); });
                    members.forEach(function(f) { if (list.indexOf(f) === -1) list.push(f); });
                    if (list.length) groups.push(list);
                });
                COL_VIS_BASE_KEYS.forEach(function(cat) {
                    if (!Array.isArray(ord[cat]) || !ord[cat].length) return;
                    // A copy of a column placed here does not pull the column out of its own header in the table.
                    const own = ord[cat].filter(function(f) { return !(Array.isArray(extras[f]) && extras[f].indexOf(cat) !== -1); });
                    if (own.length) groups.push(own);
                });
                return groups;
            }
            function amazonMoveColumnsToOrder(order) {
                if (!table || !Array.isArray(order)) return;
                amazonApplyingColumnOrder = true;
                try {
                    for (let i = 0; i < order.length; i++) {
                        const field = order[i];
                        const cols = table.getColumns().filter(function(c) { return !!c.getField(); });
                        const currentIdx = cols.findIndex(function(c) { return c.getField() === field; });
                        if (currentIdx === i || currentIdx < 0) continue;
                        if (i === 0) {
                            const firstField = cols[0].getField();
                            if (firstField && firstField !== field) table.moveColumn(field, firstField, false);
                        } else if (order[i - 1]) {
                            table.moveColumn(field, order[i - 1], true);
                        }
                    }
                } catch (err) {
                    console.error('Error arranging columns:', err);
                } finally {
                    amazonApplyingColumnOrder = false;
                }
            }
            function amazonApplyColumnArrangement() {
                if (!table) return;
                const groups = amazonColumnArrangementGroups();
                if (!groups.length) return;
                let order = currentAmazonColumnOrder();
                if (!order.length) return;
                const consumed = new Set();
                groups.forEach(function(list) {
                    const have = new Set(order);
                    const L = [];
                    list.forEach(function(f) { if (have.has(f) && !consumed.has(f) && L.indexOf(f) === -1) L.push(f); });
                    L.forEach(function(f) { consumed.add(f); });
                    if (L.length < 2) return;
                    const inL = new Set(L);
                    const next = [];
                    let placed = false;
                    order.forEach(function(f) {
                        if (inL.has(f)) {
                            if (!placed) { placed = true; L.forEach(function(x) { next.push(x); }); }
                        } else {
                            next.push(f);
                        }
                    });
                    order = next;
                });
                amazonMoveColumnsToOrder(order);
            }
            let amazonArrangeTimer = null;
            /** Re-sequence the table a moment after a change in the Columns menu, and keep it saved. */
            function amazonScheduleColumnArrangement() {
                if (amazonArrangeTimer) clearTimeout(amazonArrangeTimer);
                amazonArrangeTimer = setTimeout(function() {
                    amazonApplyColumnArrangement();
                    scheduleAmazonColumnOrderSave();
                }, 250);
            }

            function applyColumnOrderFromServer() {
                return fetch(TABULATOR_COLUMN_ORDER_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
                        method: 'GET',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                        }
                    })
                    .then(res => res.json())
                    .then(resp => {
                        if (resp && resp.success && Array.isArray(resp.order) && resp.order.length) {
                            applyAmazonColumnOrder(resp.order);
                        }
                    })
                    .catch(err => console.error('Error loading column order:', err));
            }

            // Wait for table to be built - applyFilters first for fast visible result, then defer heavy work
            table.on('tableBuilt', function() {
                syncAmazonTableHeight();
                applyFilters();
                requestAnimationFrame(function() {
                    Promise.resolve(applyColumnVisibilityFromServer())
                        .then(function() { return applyColumnOrderFromServer(); })
                        .then(function() { amazonApplyColumnArrangement(); })
                        .finally(function() {
                            buildColumnDropdown();
                        });
                });
            });

            table.on('columnMoved', function() {
                if (amazonApplyingColumnOrder) return;
                scheduleAmazonColumnOrderSave();
                // Keep Columns dropdown labels in sync with new order
                buildColumnDropdown();
            });

            table.on('dataLoaded', function() {
                if (typeof amazonBuyPromoRefreshGrid === 'function') amazonBuyPromoRefreshGrid();
                var allRows = table.getData('all') || [];
                var seenParent = {};
                var parents = [];
                allRows.forEach(function(r) {
                    var p = normalizeParentKey(r.Parent || r.parent);
                    if (p && !r.is_parent_summary && !String(p).toUpperCase().startsWith('PARENT') && !seenParent[p]) {
                        seenParent[p] = true;
                        parents.push(p);
                    }
                });
                parents.sort(function(a, b) { return String(a).localeCompare(String(b)); });
                productUniqueParents = parents.slice(0);
                initProductPlaybackControls();
                updateSummary();
                requestAnimationFrame(function() {
                    $('[data-bs-toggle="tooltip"]').tooltip();
                    $('.row-select-checkbox').each(function() {
                        var sku = $(this).data('sku');
                        $(this).prop('checked', selectedRows.has(sku));
                    });
                    updateRowSelectAllCheckbox();
                    updateSelectedCount();
                });
            });

            var amzRenderUiTimer = null;
            table.on('renderComplete', function() {
                if (amzRenderUiTimer) clearTimeout(amzRenderUiTimer);
                amzRenderUiTimer = setTimeout(function() {
                    $('#amazon-table .row-select-checkbox').each(function() {
                        var sku = $(this).data('sku');
                        $(this).prop('checked', selectedRows.has(sku));
                    });
                    updateRowSelectAllCheckbox();
                    updateSelectedCount();
                }, 200);
            });

            /**
             * Child rows on the *current pagination page* only.
             * Do not use getRows('visible') — that is the virtual-scroll window, not the page.
             * Selections on other pages stay in selectedRows when paging.
             */
            function getCurrentPageChildRows() {
                if (!table) return [];
                var allActive = (table.getRows('active') || []).filter(function(row) {
                    var rd = row.getData() || {};
                    return !rd.is_parent_summary;
                });
                var pageSize = (typeof table.getPageSize === 'function' ? table.getPageSize() : 0) || 100;
                var currentPage = (typeof table.getPage === 'function' ? table.getPage() : 1) || 1;
                // Tabulator "All" option → pageSize is true (or >= total)
                if (pageSize === true || pageSize === 'true') {
                    return allActive;
                }
                pageSize = Number(pageSize) || 100;
                if (pageSize >= allActive.length && allActive.length > 0) {
                    return allActive;
                }
                var start = (currentPage - 1) * pageSize;
                return allActive.slice(start, start + pageSize);
            }

            // Select all — current pagination page only (other-page selections kept)
            $(document).on('change', '#select-all-rows', function() {
                var isChecked = $(this).prop('checked');
                if (!table) return;

                getCurrentPageChildRows().forEach(function(row) {
                    var rd = row.getData() || {};
                    var sku = rd['(Child) sku'] || '';
                    if (!sku) return;
                    if (isChecked) selectedRows.add(sku);
                    else selectedRows.delete(sku);
                });

                $('.row-select-checkbox').each(function() {
                    var sku = $(this).data('sku');
                    $(this).prop('checked', selectedRows.has(sku));
                });
                $(this).prop('indeterminate', false);
                updateSelectedCount();
            });

            // Individual row checkbox handler
            $(document).on('change', '.row-select-checkbox', function() {
                var sku = $(this).data('sku');
                if ($(this).prop('checked')) {
                    selectedRows.add(sku);
                } else {
                    selectedRows.delete(sku);
                }
                updateRowSelectAllCheckbox();
                updateSelectedCount();
            });

            // Header checkbox reflects selection on the current page only
            function updateRowSelectAllCheckbox() {
                if (!table) {
                    $('#select-all-rows').prop('checked', false).prop('indeterminate', false);
                    return;
                }
                var pageRows = getCurrentPageChildRows();
                if (pageRows.length === 0) {
                    $('#select-all-rows').prop('checked', false).prop('indeterminate', false);
                    return;
                }

                var selectedCount = 0;
                pageRows.forEach(function(row) {
                    var sku = (row.getData() || {})['(Child) sku'] || '';
                    if (sku && selectedRows.has(sku)) selectedCount++;
                });

                if (selectedCount === 0) {
                    $('#select-all-rows').prop('checked', false).prop('indeterminate', false);
                } else if (selectedCount === pageRows.length) {
                    $('#select-all-rows').prop('checked', true).prop('indeterminate', false);
                } else {
                    $('#select-all-rows').prop('checked', false).prop('indeterminate', true);
                }
            }

            // Clear selection button handler
            $('#clear-selection-btn').on('click', function() {
                clearRowSelections();
            });

            // Bulk action handler
            $(document).on('click', '.bulk-action-item', function(e) {
                e.preventDefault();
                var action = $(this).data('action');
                var selectedSkusList = getSelectedSkus();
                
                if (selectedSkusList.length === 0) {
                    alert('Please select at least one row');
                    return;
                }
                
                // Show loading
                var $btn = $('#bulkActionsDropdown');
                var originalText = $btn.html();
                $btn.html('<i class="fas fa-spinner fa-spin"></i> Processing...').prop('disabled', true);
                
                // Handle NRA/RA/LATER actions - use same URL as single-cell save
                var bulkSaveUrl = "{{ url('update-amazon-nr-nrl-fba') }}";
                    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                    var promises = selectedSkusList.map(function(sku) {
                        return fetch(bulkSaveUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: JSON.stringify({
                                sku: sku,
                                field: 'NRA',
                                value: action
                            })
                        }).then(function(res) {
                            if (!res.ok) {
                                return res.text().then(function(text) {
                                    var msg = res.status === 419 ? 'Session expired.' : (text || 'Save failed (' + res.status + ')');
                                    return { ok: false, sku: sku, error: msg };
                                });
                            }
                            return res.json().then(function(data) {
                                return { ok: data.success !== false, sku: sku, data: data };
                            });
                        }).catch(function(err) {
                            return { ok: false, sku: sku, error: err.message || 'Network error' };
                        });
                    });

                    Promise.all(promises).then(function(results) {
                        var succeeded = 0;
                        var failed = [];
                        results.forEach(function(r) {
                            if (r.ok) {
                                succeeded++;
                                var rows = table.getRows().filter(function(row) {
                                    return row.getData()['(Child) sku'] === r.sku;
                                });
                                rows.forEach(function(row) {
                                    row.update({ NRA: action });
                                });
                            } else {
                                failed.push(r.sku + (r.error ? ': ' + r.error : ''));
                            }
                        });

                        if (failed.length > 0) {
                            showToast('danger', succeeded + ' saved, ' + failed.length + ' failed. ' + (failed[0].length > 60 ? failed[0].substring(0, 60) + '…' : failed[0]));
                            if (failed.length > 1) console.error('Bulk NRA failures:', failed);
                        } else {
                            showToast('success', succeeded + ' row(s) marked as ' + action);
                        }
                        clearRowSelections();
                        $btn.html(originalText).prop('disabled', false);
                    }).catch(function(err) {
                        console.error('Bulk action error:', err);
                        alert('Error processing bulk action: ' + (err.message || 'Unknown error'));
                        $btn.html(originalText).prop('disabled', false);
                    });
            });

            // Bulk Push Actions - Amazon only
            $(document).on('click', '#executeBulkPush', function(e) {
                e.preventDefault();
                e.stopPropagation();

                if (!$('#bulkPushAmazon').is(':checked')) {
                    alert('Please select Amz');
                    return;
                }

                var selectedSkusList = getSelectedSkus();

                if (selectedSkusList.length === 0) {
                    alert('Please select at least one row');
                    return;
                }

                if (!confirm('Push ' + selectedSkusList.length + ' price(s) to Amz?')) {
                    return;
                }
                
                // Show loading
                var $btn = $('#bulkActionsDropdown');
                var originalText = $btn.html();
                $btn.html('<i class="fas fa-spinner fa-spin"></i> Pushing...').prop('disabled', true);
                
                var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
                
                // For each SKU, push to all selected marketplaces
                var allPromises = [];
                
                selectedSkusList.forEach(function(sku) {
                    // Get SPRICE for this SKU
                    var row = table.getRows().find(function(r) {
                        return r.getData()['(Child) sku'] === sku;
                    });
                    
                    if (!row) {
                        allPromises.push(Promise.resolve({ 
                            ok: false, 
                            sku: sku, 
                            marketplace: 'all',
                            error: 'Row not found' 
                        }));
                        return;
                    }
                    
                    var rowData = row.getData();
                    var spriceRaw = rowData.SPRICE;
                    
                    if (!spriceRaw || spriceRaw === '' || spriceRaw === '0' || spriceRaw === '0.00') {
                        allPromises.push(Promise.resolve({ 
                            ok: false, 
                            sku: sku, 
                            marketplace: 'all',
                            error: 'No SPRICE set' 
                        }));
                        return;
                    }

                    var pushedOffer = (typeof amazonYourAndSaleForPush === 'function')
                        ? amazonYourAndSaleForPush(rowData, spriceRaw)
                        : { your: parseFloat(spriceRaw) || 0, sale: parseFloat(spriceRaw) || 0 };
                    
                    var promise = fetch("{{ route('apply.amazon.price') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            sku: sku,
                            price: pushedOffer.your,
                            sale_price: pushedOffer.sale,
                            push_shopify: false,
                            update_amazon_min_price: true
                        })
                    }).then(function(res) {
                        if (!res.ok) {
                            return res.text().then(function(text) {
                                var msg = res.status === 419 ? 'Session expired.' : (text || 'Push failed (' + res.status + ')');
                                return { ok: false, sku: sku, marketplace: 'amazon', error: msg };
                            });
                        }
                        return res.json().then(function(data) {
                            return { ok: data.success !== false && !data.errors?.length, sku, data, target: pushedOffer.sale, error: data.errors?.[0]?.message };
                        });
                    }).catch(function(err) {
                        return { ok: false, sku: sku, marketplace: 'amazon', error: err.message || 'Network error' };
                    });

                    allPromises.push(promise);
                });
                
                Promise.all(allPromises).then(function(results) {
                    var succeeded = 0;
                    var failed = [];
                    const skusToUpdate = new Map();
                    let confirmed = 0;
                    
                    results.forEach(function(r) {
                        if (r.ok) {
                            succeeded++;
                            skusToUpdate.set(r.sku, r);
                        } else {
                            failed.push(r.sku + (r.error ? ': ' + r.error : ''));
                        }
                    });

                    amzEachTableRow(function(row) {
                        const result = skusToUpdate.get(amzPefSku(row.getData()));
                        if (!result) return;
                        const patch = amazonApplyPushResponse(row, result.data, result.target);
                        if (patch.PRICE_PULL_STATUS === 'pulled') confirmed++;
                    });
                    window.updateAmazonSummary?.();
                    showToast(failed.length || confirmed < succeeded ? 'warning' : 'success',
                        `Amazon: ${confirmed} confirmed, ${succeeded - confirmed} unconfirmed, ${failed.length} failed.`);
                    if (failed.length) console.error('Bulk push failures:', failed);
                    clearRowSelections();
                    $btn.html(originalText).prop('disabled', false);
                }).catch(function(err) {
                    console.error('Bulk push error:', err);
                    alert('Error processing bulk push: ' + (err.message || 'Unknown error'));
                    $btn.html(originalText).prop('disabled', false);
                });
            });

            // Function to get all selected SKUs
            function getSelectedSkus() {
                return Array.from(selectedRows);
            }

            // Function to clear all selections
            function clearRowSelections() {
                selectedRows.clear();
                $('.row-select-checkbox').prop('checked', false);
                $('#select-all-rows').prop('checked', false);
                $('#select-all-rows').prop('indeterminate', false);
                updateSelectedCount();
            }

            // Toggle column / group from dropdown
            document.getElementById("column-dropdown-menu").addEventListener("change", function(e) {
                if (e.target.type !== 'checkbox') return;
                // Ticks in the "Search & add column" list are only a pick list, not column on / off switches.
                if (e.target.closest('.col-vis-group-results')) return;

                // Group header: select / deselect entire category
                if (e.target.classList.contains('col-vis-group-toggle')) {
                    const checked = e.target.checked;
                    const groupEl = e.target.closest('.col-vis-group');
                    const itemCbs = groupEl
                        ? groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]')
                        : [];
                    itemCbs.forEach(function(cb) {
                        const field = cb.getAttribute('data-field') || cb.value;
                        cb.checked = checked;
                        const col = table.getColumn(field);
                        if (!col) return;
                        if (checked) col.show();
                        else col.hide();
                        amazonColVisSyncField(document.getElementById('column-dropdown-menu'), field, checked);
                    });
                    e.target.indeterminate = false;
                    saveColumnVisibilityToServer();
                    return;
                }

                const field = e.target.getAttribute('data-field') || e.target.value;
                const col = table.getColumn(field);
                if (!col) return;
                if (e.target.checked) col.show();
                else col.hide();
                const groupEl = e.target.closest('.col-vis-group');
                syncAmazonGroupHeaderCheckbox(groupEl);
                amazonColVisSyncField(document.getElementById('column-dropdown-menu'), field, e.target.checked);
                saveColumnVisibilityToServer();
            });

            // Keep dropdown open when clicking checkboxes / labels
            document.getElementById("column-dropdown-menu").addEventListener("click", function(e) {
                if (e.target.closest('label') || e.target.type === 'checkbox') {
                    e.stopPropagation();
                }
            });

            // ---- Columns menu: your own headers + quick search ----
            (function() {
                const menuEl = document.getElementById("column-dropdown-menu");
                if (!menuEl) return;

                /** Put a column under another header (same as dragging it there) and remember it. */
                function moveColToGroup(field, cat) {
                    const li = menuEl.querySelector('.col-vis-item[data-field="' + CSS.escape(field) + '"]:not([data-copy="1"])');
                    const group = menuEl.querySelector('.col-vis-group[data-category="' + CSS.escape(cat) + '"]');
                    if (!li || !group) return;
                    const fromGroup = li.closest('.col-vis-group');
                    group.querySelector('.col-vis-group-list').appendChild(li);
                    li.dataset.group = cat;
                    const cb = li.querySelector('input[type="checkbox"]');
                    if (cb) cb.dataset.group = cat;
                    const cats = loadAmazonColCats();
                    cats[field] = cat;
                    saveAmazonColCats(cats);
                    syncAmazonGroupHeaderCheckbox(fromGroup);
                    syncAmazonGroupHeaderCheckbox(group);
                    amazonColVisSaveOrder(group.querySelector('.col-vis-group-list'));
                    amazonColVisSaveOrder(fromGroup ? fromGroup.querySelector('.col-vis-group-list') : null);
                    amazonScheduleColumnArrangement();
                }
                function addHeaderFromToolbar() {
                    const input = menuEl.querySelector('.col-vis-newname');
                    const name = input ? input.value.trim().slice(0, 30) : '';
                    if (!name) { if (input) input.focus(); return; }
                    const list = loadAmazonColGroups();
                    const dup = list.concat(COL_VIS_BASE_KEYS.map(function(k) { return { label: COL_VIS_BASE_LABELS[k] }; }))
                        .some(function(g) { return String(g.label).toLowerCase() === name.toLowerCase(); });
                    if (dup) { alert('A header named "' + name + '" already exists.'); return; }
                    list.push({ key: 'u_' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5), label: name });
                    saveAmazonColGroups(list);
                    buildColumnDropdown();
                }
                // Ticked results per header (kept while you keep typing), so several columns can be added at once.
                const pickedByGroup = {};
                function pickedSet(cat) { return pickedByGroup[cat] || (pickedByGroup[cat] = new Set()); }
                function paintGroupResults(searchEl) {
                    const group = searchEl.closest('.col-vis-group');
                    const box = group ? group.querySelector('.col-vis-group-results') : null;
                    if (!box) return;
                    const cat = group.dataset.category;
                    const picked = pickedSet(cat);
                    const q = searchEl.value.trim().toLowerCase();
                    if (!q) { picked.clear(); box.style.display = 'none'; box.innerHTML = ''; return; }
                    const hits = [];
                    const seen = {};
                    // Columns already in this header are left out; a column that is in another header can still be added (same column in two headers).
                    menuEl.querySelectorAll('.col-vis-item').forEach(function(li) {
                        if (li.dataset.group === cat) seen[li.dataset.field] = true;
                    });
                    menuEl.querySelectorAll('.col-vis-item:not([data-copy="1"])').forEach(function(li) {
                        if (seen[li.dataset.field]) return;
                        seen[li.dataset.field] = true;
                        const text = ((li.querySelector('label') || li).textContent || '').trim();
                        if (text.toLowerCase().indexOf(q) !== -1) hits.push({ field: li.dataset.field, text: text, from: amazonColVisLabel(li.dataset.group) });
                    });
                    const shown = hits.slice(0, 40);
                    // Only keep ticks that are still in the list.
                    Array.from(picked).forEach(function(f) { if (!shown.some(function(h) { return h.field === f; })) picked.delete(f); });
                    box.innerHTML = '';
                    if (!shown.length) {
                        box.innerHTML = '<div class="col-vis-noresult">No column found</div>';
                        box.style.display = '';
                        return;
                    }
                    shown.forEach(function(h) {
                        const row = document.createElement('label');
                        row.className = 'col-vis-result';
                        const cb = document.createElement('input');
                        cb.type = 'checkbox';
                        cb.className = 'col-vis-result-cb';
                        cb.dataset.field = h.field;
                        cb.checked = picked.has(h.field);
                        const name = document.createElement('span');
                        name.textContent = h.text;
                        const from = document.createElement('small');
                        from.textContent = h.from;
                        row.appendChild(cb); row.appendChild(name); row.appendChild(from);
                        box.appendChild(row);
                    });
                    const foot = document.createElement('div');
                    foot.className = 'col-vis-result-foot';
                    foot.innerHTML = '<label class="col-vis-result-all"><input type="checkbox" class="col-vis-result-cb-all"> All</label>'
                        + '<button type="button" class="btn btn-sm btn-primary col-vis-add-selected" disabled>Add selected</button>';
                    box.appendChild(foot);
                    box.style.display = '';
                    syncResultFoot(box, cat);
                }
                function syncResultFoot(box, cat) {
                    const cbs = box.querySelectorAll('.col-vis-result-cb');
                    const n = Array.from(cbs).filter(function(c) { return c.checked; }).length;
                    const all = box.querySelector('.col-vis-result-cb-all');
                    const btn = box.querySelector('.col-vis-add-selected');
                    if (all) { all.checked = cbs.length > 0 && n === cbs.length; all.indeterminate = n > 0 && n < cbs.length; }
                    if (btn) { btn.disabled = n === 0; btn.textContent = n ? ('Add selected (' + n + ')') : 'Add selected'; }
                }

                menuEl.addEventListener('input', function(e) {
                    const t = e.target;
                    if (t.classList && t.classList.contains('col-vis-search')) {
                        // Quick search: hide the columns that do not match, in every header.
                        const q = t.value.trim().toLowerCase();
                        menuEl.querySelectorAll('.col-vis-item').forEach(function(li) {
                            li.style.display = (!q || ((li.querySelector('label') || li).textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
                        });
                    } else if (t.classList && t.classList.contains('col-vis-group-search')) {
                        paintGroupResults(t);
                    }
                });
                menuEl.addEventListener('change', function(e) {
                    const t = e.target;
                    if (!t.classList) return;
                    const group = t.closest('.col-vis-group');
                    const box = t.closest('.col-vis-group-results');
                    if (!group || !box) return;
                    const cat = group.dataset.category;
                    const picked = pickedSet(cat);
                    if (t.classList.contains('col-vis-result-cb')) {
                        if (t.checked) picked.add(t.dataset.field); else picked.delete(t.dataset.field);
                    } else if (t.classList.contains('col-vis-result-cb-all')) {
                        box.querySelectorAll('.col-vis-result-cb').forEach(function(c) {
                            c.checked = t.checked;
                            if (t.checked) picked.add(c.dataset.field); else picked.delete(c.dataset.field);
                        });
                    } else { return; }
                    syncResultFoot(box, cat);
                });
                menuEl.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('col-vis-newname')) {
                        e.preventDefault();
                        addHeaderFromToolbar();
                    }
                });
                // ---- Select columns (Ctrl/Cmd + click, Shift for a range), Ctrl+C copy, Ctrl+V paste into the highlighted header ----
                let colClipboard = [];
                let lastSelectedLi = null;
                function setActiveHeader(cat) {
                    amazonColVisActiveCat = cat || '';
                    menuEl.querySelectorAll('.col-vis-group').forEach(function(g) {
                        g.classList.toggle('col-vis-active', g.dataset.category === amazonColVisActiveCat);
                    });
                }
                function flashStatus(msg) {
                    const el = menuEl.querySelector('.col-vis-status');
                    if (el) el.textContent = msg + ' ';
                }
                menuEl.addEventListener('mousedown', function(e) {
                    const g = e.target.closest ? e.target.closest('.col-vis-group') : null;
                    if (g) setActiveHeader(g.dataset.category);
                });
                menuEl.addEventListener('click', function(e) {
                    const lab = e.target.closest ? e.target.closest('.col-vis-item > label') : null;
                    if (!lab) return;
                    const li = lab.closest('.col-vis-item');
                    if (e.ctrlKey || e.metaKey || e.shiftKey) {
                        e.preventDefault(); // select only, do not tick / untick the column
                        if (e.shiftKey && lastSelectedLi && lastSelectedLi.parentNode === li.parentNode) {
                            const items = Array.from(li.parentNode.children);
                            const a = items.indexOf(lastSelectedLi), b = items.indexOf(li);
                            items.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function(x) { x.classList.add('col-vis-selected'); });
                        } else {
                            li.classList.toggle('col-vis-selected');
                            lastSelectedLi = li;
                        }
                        const g = li.closest('.col-vis-group');
                        if (g) setActiveHeader(g.dataset.category);
                    } else {
                        menuEl.querySelectorAll('.col-vis-item.col-vis-selected').forEach(function(x) { x.classList.remove('col-vis-selected'); });
                    }
                });
                document.addEventListener('keydown', function(e) {
                    if (!menuEl.classList.contains('show')) return;
                    if (!(e.ctrlKey || e.metaKey)) return;
                    const t = e.target;
                    if (t && ((t.tagName === 'INPUT' && t.type !== 'checkbox') || t.tagName === 'TEXTAREA' || t.isContentEditable)) return;
                    const k = String(e.key || '').toLowerCase();
                    if (k === 'c') {
                        const fields = [];
                        menuEl.querySelectorAll('.col-vis-item.col-vis-selected').forEach(function(li) {
                            if (fields.indexOf(li.dataset.field) === -1) fields.push(li.dataset.field);
                        });
                        if (!fields.length) return;
                        e.preventDefault();
                        colClipboard = fields;
                        flashStatus('Copied ' + fields.length + ' column' + (fields.length === 1 ? '' : 's') + '.');
                    } else if (k === 'v') {
                        if (!colClipboard.length) return;
                        e.preventDefault();
                        const cat = amazonColVisActiveCat;
                        const group = cat ? menuEl.querySelector('.col-vis-group[data-category="' + CSS.escape(cat) + '"]') : null;
                        if (!group) { flashStatus('Click a header first, then paste.'); return; }
                        let added = 0;
                        colClipboard.forEach(function(f) {
                            if (group.querySelector('.col-vis-item[data-field="' + CSS.escape(f) + '"]')) return; // already there
                            amazonColExtraAdd(f, cat);
                            added++;
                        });
                        if (!added) { flashStatus('Already in ' + amazonColVisLabel(cat) + '.'); return; }
                        amazonScheduleColumnArrangement();
                        amazonColVisFlashMsg = 'Pasted ' + added + ' column' + (added === 1 ? '' : 's') + ' into ' + amazonColVisLabel(cat) + '.';
                        buildColumnDropdown();
                    }
                });

                menuEl.addEventListener('click', function(e) {
                    const saveBtn = e.target.closest('.col-vis-save');
                    if (saveBtn) {
                        e.preventDefault();
                        if (amazonArrangeTimer) { clearTimeout(amazonArrangeTimer); amazonArrangeTimer = null; }
                        amazonApplyColumnArrangement();
                        saveColumnVisibilityToServer();
                        saveAmazonColumnOrderToServer();
                        const tg = document.getElementById('columnVisibilityDropdown');
                        if (tg && window.bootstrap && bootstrap.Dropdown) bootstrap.Dropdown.getOrCreateInstance(tg).hide();
                        else if (tg) tg.click();
                        return;
                    }
                    const addBtn = e.target.closest('.col-vis-addgroup');
                    if (addBtn) { e.preventDefault(); addHeaderFromToolbar(); return; }

                    const xBtn = e.target.closest('.col-vis-item-x');
                    if (xBtn) {
                        e.preventDefault();
                        e.stopPropagation();
                        const li = xBtn.closest('.col-vis-item');
                        if (!li) return;
                        const field = li.dataset.field;
                        if (li.dataset.copy === '1') {
                            // A copy of the column under this header: just take it out of here (the column and its own header stay).
                            amazonColExtraRemove(field, li.dataset.group);
                            const grp = li.closest('.col-vis-group');
                            li.remove();
                            syncAmazonGroupHeaderCheckbox(grp);
                            amazonColVisSaveOrder(grp ? grp.querySelector('.col-vis-group-list') : null);
                            amazonScheduleColumnArrangement();
                        } else if (amazonColVisIsCustom(li.dataset.group)) {
                            // Your header: take the column out, it goes back to its normal header.
                            const def = table.getColumn(field) ? table.getColumn(field).getDefinition() : null;
                            const home = classifyAmazonColumn(field, amazonColVisPlainTitle(def || { field: field }));
                            moveColToGroup(field, home);
                            const cats = loadAmazonColCats();
                            delete cats[field];
                            saveAmazonColCats(cats);
                        } else {
                            // Normal header: hide the column in the table (tick it again to bring it back).
                            const col = table.getColumn(field);
                            if (col) col.hide();
                            const cb = li.querySelector('input[type="checkbox"]');
                            if (cb) cb.checked = false;
                            syncAmazonGroupHeaderCheckbox(li.closest('.col-vis-group'));
                            saveColumnVisibilityToServer();
                        }
                        return;
                    }

                    const addSel = e.target.closest('.col-vis-add-selected');
                    if (addSel) {
                        e.preventDefault();
                        const group = addSel.closest('.col-vis-group');
                        if (!group) return;
                        const cat = group.dataset.category;
                        // Added as a copy: the column stays under its own header too.
                        Array.from(pickedSet(cat)).forEach(function(f) { amazonColExtraAdd(f, cat); });
                        pickedSet(cat).clear();
                        amazonScheduleColumnArrangement();
                        buildColumnDropdown();
                        return;
                    }

                    const renBtn = e.target.closest('.col-vis-rename');
                    if (renBtn) {
                        e.preventDefault();
                        const key = renBtn.dataset.category;
                        const name = prompt('Header name', amazonColVisLabel(key));
                        if (name === null) return;
                        const clean = name.trim().slice(0, 30);
                        if (!clean) return;
                        if (amazonColVisIsCustom(key)) {
                            const list = loadAmazonColGroups();
                            list.forEach(function(g) { if (g.key === key) g.label = clean; });
                            saveAmazonColGroups(list);
                        } else {
                            const labels = loadAmazonColLabels();
                            labels[key] = clean;
                            saveAmazonColLabels(labels);
                        }
                        buildColumnDropdown();
                        return;
                    }

                    const delBtn = e.target.closest('.col-vis-delgroup');
                    if (delBtn) {
                        e.preventDefault();
                        const key = delBtn.dataset.category;
                        if (!confirm('Delete the header "' + amazonColVisLabel(key) + '"? Its columns go back to their normal header (they stay as they are in the table).')) return;
                        saveAmazonColGroups(loadAmazonColGroups().filter(function(g) { return g.key !== key; }));
                        const cats = loadAmazonColCats();
                        Object.keys(cats).forEach(function(f) { if (cats[f] === key) delete cats[f]; });
                        saveAmazonColCats(cats);
                        const ex = loadAmazonColExtras();
                        Object.keys(ex).forEach(function(f) { amazonColExtraRemove(f, key); });
                        amazonScheduleColumnArrangement();
                        buildColumnDropdown();
                    }
                });
            })();

            // Copy SKU to clipboard
            document.addEventListener("click", function(e) {
                // Copy SKU to clipboard
                if (e.target.classList.contains("copy-sku-btn") || e.target.closest('.copy-sku-btn')) {
                    const btn = e.target.classList.contains("copy-sku-btn") ? e.target : e.target.closest(
                        '.copy-sku-btn');
                    const sku = btn.getAttribute('data-sku');

                    navigator.clipboard.writeText(sku).then(() => {
                        showToast('success', 'SKU copied to clipboard');
                    }).catch(err => {
                        showToast('error', 'Failed to copy SKU');
                    });
                }

                // View SKU chart (Price or CVR from column dot / SKU info icon)
                if (e.target.closest('.view-sku-chart')) {
                    e.preventDefault();
                    e.stopPropagation();
                    const el = e.target.closest('.view-sku-chart');
                    openAmazonSkuChart(el.getAttribute('data-sku'), el.getAttribute('data-metric') || 'price');
                }
            });

            // Handle NRA/NRL dropdown changes - save to database
            document.addEventListener("change", function(e) {
                if (e.target.classList.contains("editable-select")) {
                    let sku = (e.target.getAttribute("data-sku") || '').toString().trim();
                    let field = (e.target.getAttribute("data-field") || '').toString().trim();
                    let value = (e.target.value || '').toString().trim();

                    if (!sku || !field || (field !== 'NRL' && field !== 'NRA')) return;

                    // Update color immediately for NRA field
                    if (field === 'NRA') {
                        if (value === 'NRA') {
                            e.target.style.backgroundColor = '#dc3545'; // red
                            e.target.style.color = '#000';
                        } else if (value === 'RA') {
                            e.target.style.backgroundColor = '#28a745'; // green
                            e.target.style.color = '#000';
                        } else if (value === 'LATER') {
                            e.target.style.backgroundColor = '#ffc107'; // yellow
                            e.target.style.color = '#000';
                        }
                    }

                    var saveUrl = "{{ url('update-amazon-nr-nrl-fba') }}";
                    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                    fetch(saveUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            sku: sku,
                            field: field,
                            value: value
                        })
                    })
                    .then(function(res) {
                        if (!res.ok) {
                            return res.text().then(function(t) {
                                throw new Error(res.status === 419 ? 'Session expired. Please refresh the page.' : (t || 'Save failed (' + res.status + ')'));
                            });
                        }
                        return res.json();
                    })
                    .then(function(data) {
                        if (data.success && typeof table !== 'undefined' && table) {
                            var childSku = (sku || '').toString().trim();
                            var rows = table.getRows().filter(function(r) {
                                var d = r.getData();
                                var rowSku = (d['(Child) sku'] || d.sku || '').toString().trim();
                                return rowSku === childSku;
                            });
                            if (rows.length > 0) {
                                var row = rows[0];
                                if (field === 'NRL') {
                                    row.update({ NRL: value, NR: value === 'NRL' ? 'NR' : 'REQ' });
                                } else {
                                    row.update({ NRA: value });
                                }
                            }
                        }
                        if (typeof showToast === 'function') {
                            showToast('success', field === 'NRL' ? 'NRL saved.' : 'NRA saved.');
                        }
                    })
                    .catch(function(err) {
                        console.error('Error saving NRL/NRA:', err);
                        alert("Failed to save: " + (err.message || "Network error"));
                    });
                }
            });

            // Single toast: accepts showToast(message, type) or showToast(type, message)
            function showToast(a, b) {
                var type, message;
                if (['success','error','info','warning','danger'].indexOf(String(a)) !== -1 && typeof b === 'string') {
                    type = a;
                    message = b;
                } else {
                    message = a;
                    type = b || 'info';
                }
                var container = document.querySelector('.toast-container');
                if (!container) return;
                var bg = (type === 'error' || type === 'danger') ? 'danger' : (type === 'success' ? 'success' : (type === 'warning' ? 'warning' : 'info'));
                var toast = document.createElement('div');
                toast.className = 'toast align-items-center text-white bg-' + bg + ' border-0';
                toast.setAttribute('role', 'alert');
                toast.innerHTML = '<div class="d-flex"><div class="toast-body">' + (message || '') + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>';
                container.appendChild(toast);
                new bootstrap.Toast(toast).show();
                toast.addEventListener('hidden.bs.toast', function() { toast.remove(); });
            }
            // Expose for the global-scope Amz push logic (partials/amazon-pef-promo): its amzPefToast() looks for a global showToast,
            // otherwise messages ("Select SKUs first", "Queued N SKU(s)", ...) are only console.logged and the user sees nothing.
            window.showToast = showToast;

            // Load Competitors Modal Function
            // Pass options.refresh = true to live-fetch price + delivery (ship) via SerpApi
            // (same pattern as eBay #lmpPullApiBtn → GET /ebay-lmp-data?refresh=1).
            function loadCompetitorsModal(sku, linkedLmpSkus, options) {
                options = options || {};
                const refreshFromApi = !!options.refresh;
                $('#lmpSku').text(sku);
                
                // Pre-fill form with SKU
                $('#addCompSku').val(sku);
                $('#addCompAsin').val('');
                $('#addCompPrice').val('');
                $('#addCompLink').val('');

                const rowData = getAmazonTabulatorRowDataBySku(sku);
                if ((!linkedLmpSkus || !linkedLmpSkus.length) && rowData && Array.isArray(rowData.linked_lmp_skus)) {
                    linkedLmpSkus = rowData.linked_lmp_skus;
                }

                currentLmpData.sku = sku;
                currentLmpData.linkedLmpSkus = Array.isArray(linkedLmpSkus) ? linkedLmpSkus : [];
                if (currentLmpData.ownProduct && currentLmpData.ownProduct.sku !== sku) {
                    currentLmpData.ownProduct = null;
                }
                initLmpModalSpFromSku(sku);

                const cachedEntries = (rowData && Array.isArray(rowData.lmp_entries)) ? rowData.lmp_entries.slice() : [];
                const cachedIds = cachedEntries.map(function(e) { return e && e.id; }).filter(Boolean);
                
                $('#lmpModal').modal('show');

                // Same (N) list the LMP column already counted — show immediately
                if (cachedEntries.length && !refreshFromApi) {
                    currentLmpData.competitors = cachedEntries;
                    const cachedL1 = amazonL1FromCompetitors(cachedEntries);
                    currentLmpData.lowestPrice = cachedL1.l1;
                    renderCompetitorsList(cachedEntries, cachedL1.l1);
                    return;
                }

                $('#lmpDataList').html(`
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">${refreshFromApi ? 'Pulling live prices, shipping, and Rank from Amz API...' : 'Loading competitors...'}</p>
                    </div>
                `);

                const reqData = {
                    sku: sku,
                    linked_lmp_skus: currentLmpData.linkedLmpSkus,
                    own_asin: (rowData && rowData.asin) || '',
                };
                if (cachedIds.length) {
                    reqData.ids = cachedIds;
                }
                if (refreshFromApi) {
                    reqData.refresh = 1;
                }
                
                // POST so linked SKUs + ids cannot be truncated on GET (that made
                // Pull L1 look like $75 while refresh still used the sibling $29).
                $.ajax({
                    url: '/amazon/competitors',
                    method: 'POST',
                    traditional: true,
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '',
                        'Accept': 'application/json'
                    },
                    data: reqData,
                    // Parallel ASIN pool — usually finishes in one or two rounds
                    timeout: refreshFromApi ? 90000 : 60000,
                    success: function(response) {
                        if (response.success) {
                            currentLmpData.ownProduct = response.own_product || null;
                        }
                        if (response.success && response.competitors && response.competitors.length > 0) {
                            currentLmpData.sku = sku;
                            currentLmpData.competitors = response.competitors;
                            const l1Info = amazonL1FromCompetitors(response.competitors);
                            const l1 = l1Info.l1 != null ? l1Info.l1 : response.lowest_price;
                            currentLmpData.lowestPrice = l1;
                            
                            renderCompetitorsList(response.competitors, l1);
                            patchAmazonGridLmp(
                                l1,
                                l1Info.winner ? (l1Info.winner.delivery || null) : (response.lowest_delivery || null),
                                response.competitors
                            );

                            if (refreshFromApi) {
                                showToast('Pulled live LMP prices, shipping, and Rank for ' + sku, 'success');
                            }
                        } else if (cachedEntries.length) {
                            if (refreshFromApi) {
                                showToast('Live pull returned no rows; showing saved LMP list', 'warning');
                            }
                        } else {
                            if (currentLmpData.ownProduct) {
                                currentLmpData.competitors = [];
                                currentLmpData.lowestPrice = null;
                                renderCompetitorsList([], null);
                            } else {
                                $('#lmpDataList').html(`
                                    <div class="alert alert-warning">
                                        <i class="fa fa-info-circle"></i> No competitors found yet. Add your first competitor above!
                                    </div>
                                `);
                            }
                            if (refreshFromApi) {
                                showToast('No competitors found for ' + sku, 'warning');
                            }
                        }
                    },
                    error: function(xhr) {
                        console.error('Error loading competitors:', xhr);
                        if (cachedEntries.length) {
                            if (refreshFromApi) {
                                const apiMsg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || '';
                                showToast(apiMsg || 'Failed to pull Amz LMP data', 'error');
                            }
                            return;
                        }
                        const apiMsg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || '';
                        $('#lmpDataList').html(`
                            <div class="alert alert-danger">
                                <i class="fa fa-exclamation-triangle"></i>
                                Could not load competitors. Please close this dialog and try again.
                                ${apiMsg ? `<div class="small mt-1">${$('<div>').text(apiMsg).html()}</div>` : ''}
                            </div>
                        `);
                        if (refreshFromApi) {
                            showToast(apiMsg || 'Failed to pull Amz LMP data', 'error');
                        }
                    },
                    complete: function() {
                        const $btn = $('#lmpPullApiBtn');
                        if ($btn.length) {
                            $btn.prop('disabled', false).html('<i class="fas fa-cloud-download-alt"></i> Pull');
                        }
                    }
                });
            }

            // Pull live competitor prices + shipping (delivery) + Rank for the open SKU
            $(document).on('click', '#lmpPullApiBtn', function() {
                const sku = currentLmpData.sku || $('#lmpSku').text().trim();
                if (!sku) {
                    showToast('No SKU selected', 'error');
                    return;
                }
                const $btn = $(this);
                $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Pulling...');
                loadCompetitorsModal(sku, currentLmpData.linkedLmpSkus || [], { refresh: true });
            });

            function patchAmazonGridLmp(lowestPrice, lowestDelivery, competitors) {
                const entries = Array.isArray(competitors) ? competitors : null;
                const patch = {
                    lmp_price: lowestPrice,
                    lmp_delivery: lowestPrice == null ? null : (lowestDelivery != null ? lowestDelivery : undefined)
                };
                if (entries) {
                    patch.lmp_entries = entries;
                    patch.lmp_entries_total = entries.length;
                }

                const targets = new Set();
                const addTarget = function(s) {
                    const t = amazonNormalizeSkuKey(s);
                    if (t) targets.add(t);
                };
                addTarget(currentLmpData.sku);
                (currentLmpData.linkedLmpSkus || []).forEach(addTarget);
                if (!targets.size) return;

                const applyToData = function(d) {
                    if (!d || d.is_parent_summary) return false;
                    const rowSku = amazonNormalizeSkuKey(d['(Child) sku'] || d.SKU || d.sku);
                    if (!targets.has(rowSku)) return false;
                    d.lmp_price = patch.lmp_price;
                    if (patch.lmp_delivery !== undefined) d.lmp_delivery = patch.lmp_delivery;
                    if (entries) {
                        d.lmp_entries = entries;
                        d.lmp_entries_total = entries.length;
                    }
                    amazonApplyL1FromEntries(d);
                    return true;
                };

                if (Array.isArray(allTableData)) {
                    allTableData.forEach(applyToData);
                    if (window.ParentExpand) ParentExpand.captureDataset(allTableData);
                }

                if (typeof table === 'undefined' || !table || !table.getRows) return;
                let rows = [];
                try {
                    rows = table.getRows('all') || table.getRows() || [];
                } catch (e) {
                    rows = table.getRows() || [];
                }
                rows.forEach(function(row) {
                    const d = row.getData();
                    if (!applyToData(d)) return;
                    const upd = {
                        lmp_price: d.lmp_price,
                        lmp_delivery: d.lmp_delivery
                    };
                    if (entries) {
                        upd.lmp_entries = d.lmp_entries;
                        upd.lmp_entries_total = d.lmp_entries_total;
                    }
                    row.update(upd);
                });
            }

            function lmpDash() {
                return '<span style="color:#999;">—</span>';
            }
            function lmpPlainText(value, maxLen) {
                const raw = (value == null) ? '' : String(value).trim();
                if (!raw || raw === '—' || raw === 'N/A') {
                    return lmpDash();
                }
                const short = (maxLen && raw.length > maxLen) ? (raw.substring(0, maxLen) + '…') : raw;
                return '<span title="' + escAttr(raw) + '">' + escAttr(short) + '</span>';
            }
            function lmpMoneyText(value) {
                const n = parseFloat(value);
                if (!isFinite(n)) return lmpDash();
                return '$' + n.toFixed(2);
            }
            function lmpSerpColumns(competitors) {
                const keys = [];
                const seen = {};
                (competitors || []).forEach(function(item) {
                    const raw = item && item.serp_raw && typeof item.serp_raw === 'object' ? item.serp_raw : {};
                    Object.keys(raw).forEach(function(key) {
                        if (!seen[key]) {
                            seen[key] = true;
                            keys.push(key);
                        }
                    });
                });
                const rank = function(key) {
                    if (key.indexOf('serp.') === 0) return 0;
                    if (key.indexOf('params.') === 0) return 1;
                    if (key.indexOf('api.') === 0) return 2;
                    return 3;
                };
                keys.sort(function(a, b) {
                    const d = rank(a) - rank(b);
                    return d !== 0 ? d : a.localeCompare(b);
                });
                const hiddenKeys = [
                    'api.lmp_result.thumbnail',
                    'serp.created_at', 'serp.http_status', 'serp.id', 'serp.marketplace', 'serp.page',
                    'params.amazon_domain', 'params.api_key', 'params.engine',
                    'serp.raw_body', 'serp.request_params', 'serp.search_query', 'serp.success'
                ];
                return keys.filter(function(key) {
                    return hiddenKeys.indexOf(key) === -1;
                });
            }
            function lmpCompactDate(value) {
                const raw = String(value == null ? '' : value).trim();
                const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2})?)?(?:\s*UTC)?$/);
                if (!match) return '';
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const month = months[parseInt(match[2], 10) - 1];
                if (!month) return '';
                return String(parseInt(match[3], 10)) + ' ' + month + match[1].slice(-2);
            }
            function lmpSerpCell(value) {
                if (value === null || value === undefined || value === '') return lmpDash();
                const raw = String(value);
                const compact = lmpCompactDate(raw);
                const display = compact || raw.replace(/\s+/g, ' ').trim();
                const short = display.length > 42 ? (display.substring(0, 42) + '…') : display;
                return '<span class="lmp-serp-value" data-full="' + escAttr(raw) + '">' + escAttr(short) + '</span>';
            }
            function hideLmpSerpHoverTip() {
                const tip = document.getElementById('lmpSerpHoverTip');
                if (!tip) return;
                tip.style.display = 'none';
                tip.textContent = '';
            }
            function showLmpSerpHoverTip(anchor, text) {
                const tip = document.getElementById('lmpSerpHoverTip');
                if (!tip || !text) return;
                tip.textContent = text;
                tip.style.display = 'block';
                const rect = anchor.getBoundingClientRect();
                const tipRect = tip.getBoundingClientRect();
                let left = rect.left;
                let top = rect.bottom + 6;
                if (left + tipRect.width > window.innerWidth - 12) {
                    left = Math.max(12, window.innerWidth - tipRect.width - 12);
                }
                if (top + tipRect.height > window.innerHeight - 12) {
                    top = Math.max(12, rect.top - tipRect.height - 6);
                }
                tip.style.left = left + 'px';
                tip.style.top = top + 'px';
            }
            function bindLmpSerpHover() {
                const list = document.getElementById('lmpDataList');
                if (!list || list.dataset.serpHoverBound === '1') return;
                list.dataset.serpHoverBound = '1';
                list.addEventListener('mouseover', function(e) {
                    const cell = e.target.closest('td.lmp-serp-col, th.lmp-serp-col');
                    if (!cell || !list.contains(cell)) return;
                    const valueEl = cell.querySelector('.lmp-serp-value');
                    const full = valueEl ? (valueEl.getAttribute('data-full') || valueEl.textContent) : cell.textContent;
                    showLmpSerpHoverTip(cell, String(full || '').trim());
                });
                list.addEventListener('mouseout', function(e) {
                    const cell = e.target.closest('td.lmp-serp-col, th.lmp-serp-col');
                    if (!cell) return;
                    if (e.relatedTarget && cell.contains(e.relatedTarget)) return;
                    const tip = document.getElementById('lmpSerpHoverTip');
                    if (tip && e.relatedTarget && (e.relatedTarget === tip || tip.contains(e.relatedTarget))) return;
                    hideLmpSerpHoverTip();
                });
                list.addEventListener('scroll', hideLmpSerpHoverTip, true);
                const tip = document.getElementById('lmpSerpHoverTip');
                if (tip && tip.dataset.hideBound !== '1') {
                    tip.dataset.hideBound = '1';
                    tip.addEventListener('mouseleave', hideLmpSerpHoverTip);
                }
            }
            function lmpTextPreviewCell(label, text) {
                const raw = (text == null) ? '' : String(text).trim();
                if (!raw || raw === '—' || raw === 'N/A') {
                    return lmpDash();
                }
                return '<span class="lmp-text-cell">'
                    + '<span class="lmp-text-value" title="' + escAttr(raw) + '">' + escAttr(raw) + '</span>'
                    + '<button type="button" class="lmp-text-preview-btn" title="View full ' + escAttr(label) + '"'
                    + ' data-label="' + escAttr(label) + '" data-text="' + escAttr(raw) + '">'
                    + '<i class="fa fa-search"></i></button>'
                    + '</span>';
            }
            function lmpAsinLinkCell(asin, link) {
                const raw = (asin == null) ? '' : String(asin).trim();
                if (!raw || raw === '—' || raw === 'N/A') {
                    return '<span style="color:#999;">—</span>';
                }
                const href = (link && String(link).trim() && String(link).trim() !== '#')
                    ? String(link).trim()
                    : ('https://www.amazon.com/dp/' + raw);
                return '<a class="lmp-asin-link" href="' + escAttr(href) + '" target="_blank" rel="noopener noreferrer"'
                    + ' title="' + escAttr(raw) + '" aria-label="' + escAttr(raw) + '">'
                    + '<i class="lmp-asin-hover-dot" aria-hidden="true"></i>'
                    + '<span class="lmp-asin-text">' + escAttr(raw) + '</span>'
                    + '</a>';
            }
            function lmpMetricPctHtml(kind, value) {
                if (value == null || !isFinite(value)) return lmpDash();
                if (window.MetricPctColors) {
                    const html = MetricPctColors.htmlFor(kind, value, { decimals: 0, empty: '' });
                    if (html) return html;
                }
                const color = value < 0 ? '#dc3545' : '#198754';
                return '<span style="font-weight:700;color:' + color + ';">' + Math.round(value) + '%</span>';
            }
            function lmpCompetitorMetrics(suggestedPrice) {
                const rowData = currentLmpData.rowData
                    || (typeof getAmazonTabulatorRowDataBySku === 'function'
                        ? getAmazonTabulatorRowDataBySku(currentLmpData.sku)
                        : null);
                const price = parseFloat(suggestedPrice);
                if (!rowData || !(price > 0)) {
                    return { sgroi: null, sgpft: null, snroi: null, snpft: null };
                }
                const sgroi = (typeof amazonComputeGroiAtSp === 'function') ? amazonComputeGroiAtSp(price, rowData) : null;
                const sgpft = (typeof amazonComputeGpftAt === 'function') ? amazonComputeGpftAt(price, rowData) : null;
                const snroi = (typeof amazonComputeNroiAtSp === 'function') ? amazonComputeNroiAtSp(price, rowData) : null;
                const ads = (typeof amazonAdsPctAtPrice === 'function') ? amazonAdsPctAtPrice(price) : 0;
                const snpft = (sgpft == null || !isFinite(sgpft)) ? null : (sgpft - ads);
                return { sgroi: sgroi, sgpft: sgpft, snroi: snroi, snpft: snpft };
            }
            function bindLmpTableSort() {
                const table = document.querySelector('#lmpDataList table');
                if (!table || !table.tHead) return;
                table.querySelectorAll('thead th').forEach(function(th) {
                    th.classList.add('lmp-sortable');
                    const title = th.getAttribute('title') || '';
                    if (title.indexOf('Click to sort') === -1) {
                        th.setAttribute('title', (title ? title + ' · ' : '') + 'Click to sort');
                    }
                });
                if (table.dataset.sortBound === '1') return;
                table.dataset.sortBound = '1';
                table.tHead.addEventListener('click', function(e) {
                    const th = e.target.closest('th');
                    if (!th || !table.contains(th)) return;
                    sortLmpTable(table, th.cellIndex, th);
                });
            }
            function sortLmpTable(table, colIdx, th) {
                const tbody = table.tBodies[0];
                if (!tbody) return;
                const dir = th.dataset.sortDir === 'asc' ? 'desc' : 'asc';
                table.querySelectorAll('thead th').forEach(function(header) {
                    header.dataset.sortDir = '';
                    header.classList.remove('is-asc', 'is-desc');
                });
                th.dataset.sortDir = dir;
                th.classList.add(dir === 'asc' ? 'is-asc' : 'is-desc');
                const rows = Array.from(tbody.rows);
                rows.sort(function(a, b) {
                    const aCell = a.cells[colIdx];
                    const bCell = b.cells[colIdx];
                    const av = aCell ? String(aCell.getAttribute('data-sort') || '').trim() : '';
                    const bv = bCell ? String(bCell.getAttribute('data-sort') || '').trim() : '';
                    if (av === '' && bv === '') return 0;
                    if (av === '') return 1;
                    if (bv === '') return -1;
                    const an = Number(av);
                    const bn = Number(bv);
                    let cmp;
                    if (av !== '' && bv !== '' && isFinite(an) && isFinite(bn) && /^-?\d+(\.\d+)?$/.test(av) && /^-?\d+(\.\d+)?$/.test(bv)) {
                        cmp = an - bn;
                    } else {
                        cmp = av.localeCompare(bv, undefined, { sensitivity: 'base' });
                    }
                    return dir === 'asc' ? cmp : -cmp;
                });
                rows.forEach(function(row, i) {
                    tbody.appendChild(row);
                    if (row.cells[0]) {
                        row.cells[0].setAttribute('data-sort', String(i + 1));
                        row.cells[0].innerHTML = '<strong>' + (i + 1) + '</strong>';
                    }
                });
            }
            function openLmpTextPreview(label, text) {
                $('#lmpTextPreviewTitle').text(label || 'Details');
                $('#lmpTextPreviewBody').text(text || '');
                $('#lmpTextPreviewOverlay').prop('hidden', false).addClass('is-open');
            }
            function closeLmpTextPreview() {
                $('#lmpTextPreviewOverlay').removeClass('is-open').prop('hidden', true);
            }

            function lmpAsinKey(asin) {
                return String(asin || '').trim().toUpperCase();
            }

            // Our 5 Core listing, with the grid row's price / image / rating / 30-day sales
            function lmpOwnProductItem() {
                const own = currentLmpData.ownProduct;
                if (!own) return null;
                const row = currentLmpData.rowData || {};
                const price = parseFloat(row.price);
                return Object.assign({}, own, {
                    is_own: true,
                    price: price > 0 ? price : 0,
                    image: row.image_path || own.image,
                    rating: parseFloat(row.amz_avg_rating) > 0 ? row.amz_avg_rating : own.rating,
                    reviews: parseInt(row.amz_review_count, 10) > 0 ? row.amz_review_count : own.reviews,
                    monthly_revenue: parseFloat(row.T_Sale_l30) || null,
                    monthly_units_sold: parseInt(row.A_L30, 10) || null
                });
            }

            // Render Competitors List Function
            function renderCompetitorsList(competitors, lowestPrice) {
                competitors = competitors || [];
                const own = lmpOwnProductItem();
                const ownAsin = own ? lmpAsinKey(own.asin) : '';
                // Added only when our ASIN is not already one of the saved entries
                const ownListed = !!ownAsin && competitors.some(function(c) { return lmpAsinKey(c.asin) === ownAsin; });
                if (own && !ownListed) {
                    competitors = [own].concat(competitors);
                }
                if (competitors.length === 0) {
                    $('#lmpDataList').html(`
                        <div class="alert alert-info">
                            <i class="fa fa-info-circle"></i> No competitors found for this SKU
                        </div>
                    `);
                    return;
                }
                
                const l1ValForList = (lowestPrice != null && isFinite(parseFloat(lowestPrice)))
                    ? parseFloat(lowestPrice) : null;
                const serpCols = lmpSerpColumns(competitors);
                const serpHead = serpCols.map(function(key) {
                    return '<th class="lmp-serp-col"><span class="lmp-serp-head">' + escAttr(key) + '</span></th>';
                }).join('');

                let html = '<div class="table-responsive"><table class="table table-hover table-bordered table-sm">';
                html += `
                    <thead class="table-light">
                        <tr>
                            <th style="width: 30px;">#</th>
                            <th style="width: 60px;">Image</th>
                            <th style="width: 120px;" title="Hover to see ASIN. Click the green dot to open the Amz listing">ASIN</th>
                            <th style="width: 200px;" title="Product Title">Title</th>
                            <th style="width: 80px;" title="Landed price = item price + paid delivery">Price</th>
                            <th style="width: 72px;" title="SGROI% if our suggested price equals this competitor price: ((Price × 0.80 − ship − LP) / LP) × 100">SGROI%</th>
                            <th style="width: 72px;" title="SGPFT% if our suggested price equals this competitor price: ((Price × 0.80 − ship − LP) / Price) × 100">SGPFT%</th>
                            <th style="width: 72px;" title="SNROI% if our suggested price equals this competitor price: (gross PFT$ − ad spend$) / LP × 100">SNROI%</th>
                            <th style="width: 72px;" title="SNPFT% if our suggested price equals this competitor price: SGPFT% − Ads%">SNPFT%</th>
                            <th style="width: 90px;">Revenue<br><small>(30d)</small></th>
                            <th style="width: 70px;">Units<br><small>(30d)</small></th>
                            <th style="width: 100px;">Buy Box</th>
                            <th style="width: 60px;">Type</th>
                            <th style="width: 70px;">Rating</th>
                            <th style="width: 70px;">Reviews</th>
                            <th style="width: 78px;" title="1 is the lowest Rank number among these competitors">Rank/5C</th>
                            <th style="width: 90px;" title="Amazon Best Sellers Rank">Rank</th>
                            <th style="width: 60px;" title="Best Sellers Rank category">Cat</th>
                            <th style="width: 60px;" title="Competitor stock quantity from Amz API">Qty</th>
                            <th style="width: 88px; white-space: nowrap;" title="SerpApi data created at">Created</th>
                            ${serpHead}
                            <th class="text-center" style="width: 60px;" title="Ignore for L1">Ignore</th>
                            <th style="width: 80px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                `;
                
                const rank5cByIndex = {};
                const rankedBySalesRank = competitors.map(function(item, index) {
                    const n = item.sales_rank != null && item.sales_rank !== '' ? parseInt(item.sales_rank, 10) : NaN;
                    return { index: index, n: n };
                }).filter(function(row) {
                    return isFinite(row.n) && row.n > 0;
                }).sort(function(a, b) {
                    return a.n - b.n;
                });
                let rank5cPlace = 0;
                let rank5cPrev = null;
                rankedBySalesRank.forEach(function(row, i) {
                    if (rank5cPrev === null || row.n !== rank5cPrev) rank5cPlace = i + 1;
                    rank5cByIndex[row.index] = rank5cPlace;
                    rank5cPrev = row.n;
                });

                competitors.forEach((item, index) => {
                    const basePrice = parseFloat(item.price) || 0;

                    let shipCost = 0;
                    if (item.delivery) {
                        const delText = String(item.delivery);
                        // FREE → do not add; paid "$X.XX delivery" → add
                        if (!/\bfree\b/i.test(delText)) {
                            const paidMatch = delText.match(/\$\s*([\d,]+\.?\d*)\s*delivery/i)
                                || delText.match(/\$\s*([\d,]+\.?\d*)/);
                            if (paidMatch) {
                                shipCost = parseFloat(paidMatch[1].replace(/,/g, '')) || 0;
                            }
                        }
                    }
                    const totalPrice = (item.landed_price != null && parseFloat(item.landed_price) > 0)
                        ? parseFloat(item.landed_price)
                        : (basePrice + shipCost);

                    // L1 compares landed (price + paid delivery); ignored rows never count
                    const ignored = !!item.ignored;
                    const l1Val = (lowestPrice != null && isFinite(parseFloat(lowestPrice)))
                        ? parseFloat(lowestPrice) : null;
                    const isOwn = !!item.is_own || (!!ownAsin && lmpAsinKey(item.asin) === ownAsin);
                    const isLowest = !item.is_own && !ignored && l1Val !== null && Math.abs(totalPrice - l1Val) < 0.01;
                    const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'lmp-lowest-row ' : '')
                        + (isOwn ? 'lmp-own-row' : '');
                    const totalFormatted = '$' + totalPrice.toFixed(2);
                    const priceInner = shipCost > 0
                        ? `${totalFormatted}<br><small style="color:#888;font-weight:400;">$${basePrice.toFixed(2)} + $${shipCost.toFixed(2)} ship</small>`
                        : totalFormatted;
                    const priceBadge = totalPrice <= 0
                        ? lmpDash()
                        : isLowest
                        ? `<span class="badge bg-success">${priceInner} <i class="fa fa-trophy"></i></span>`
                        : (ignored
                            ? `<strong>${priceInner}</strong> <span class="badge bg-secondary">Ignored</span>`
                            : `<strong>${priceInner}</strong>`);
                    const skuEsc = escAttr(currentLmpData.sku || item.sku || '');
                    const ignoreCb = `<input type="checkbox" class="form-check-input lmp-ignore-cb" title="Ignore for L1"`
                        + (ignored ? ' checked' : '')
                        + ` data-id="${item.id}" data-marketplace="amazon" data-sku="${skuEsc}">`;
                    
                    const productLink = item.link || item.product_link || (item.asin ? ('https://www.amazon.com/dp/' + item.asin) : '#');
                    const productTitle = item.title || item.product_title || 'N/A';
                    const titleCell = (isOwn ? '<span class="badge bg-primary mb-1">5 Core</span>' : '')
                        + lmpTextPreviewCell('Product Title', productTitle);
                    const asinCell = lmpAsinLinkCell(item.asin, productLink);
                    const imageUrl = item.image || '';
                    const imageHtml = imageUrl ? `<img src="${imageUrl}" class="lmp-thumb" alt="" />` : '<span style="color: #999;">—</span>';
                    
                    const revenue = item.monthly_revenue ? `<span style="color: #28a745; font-weight: 600;">$${parseFloat(item.monthly_revenue).toFixed(0)}</span>` : '<span style="color: #999;">—</span>';
                    const units = item.monthly_units_sold ? `<span style="color: #007bff; font-weight: 600;">${parseInt(item.monthly_units_sold)}</span>` : '<span style="color: #999;">—</span>';
                    const buyBox = item.buy_box_owner ? `<span style="font-size: 14px; font-weight: 700;">${item.buy_box_owner}</span>` : '<span style="color: #999;">—</span>';
                    const sellerType = item.seller_type ? `<span class="badge bg-${item.seller_type === 'FBA' ? 'warning' : 'secondary'}">${item.seller_type}</span>` : '<span style="color: #999;">—</span>';
                    
                    const rating = item.rating ? `<span style="color: #e0a800; font-weight: 700;">${parseFloat(item.rating).toFixed(1)} <i class="fa fa-star"></i></span>` : '<span style="color: #999;">—</span>';
                    const reviews = item.reviews ? `<span>${parseInt(item.reviews).toLocaleString()}</span>` : '<span style="color: #999;">—</span>';
                    const rankNum = item.sales_rank != null && item.sales_rank !== '' ? parseInt(item.sales_rank, 10) : NaN;
                    const rankTip = item.sales_rank_text || item.sales_rank_category || '';
                    const rank = (isFinite(rankNum) && rankNum > 0)
                        ? `<span style="font-weight: 700;" title="${escAttr(rankTip)}">#${rankNum.toLocaleString()}</span>`
                        : '<span style="color: #999;">—</span>';

                    const stockText = item.stock != null ? String(item.stock).trim() : '';
                    const stockQty = item.stock_quantity != null && item.stock_quantity !== ''
                        ? parseInt(item.stock_quantity, 10)
                        : NaN;
                    let qtyHtml = lmpDash();
                    let qtySort = '';
                    if (isFinite(stockQty)) {
                        const qtyColor = stockQty <= 0 ? '#dc3545' : (stockQty <= 5 ? '#dc3545' : (stockQty <= 20 ? '#ffc107' : '#28a745'));
                        qtyHtml = `<span style="color:${qtyColor};font-weight:700;">${stockQty}</span>`;
                        qtySort = String(stockQty);
                    } else if (stockText && !/\bout\s+of\s+stock\b/i.test(stockText)) {
                        qtyHtml = '<span class="lmp-qty-stock-hover" title="' + escAttr(stockText) + '">'
                            + '<i class="lmp-qty-stock-dot" aria-hidden="true"></i>'
                            + '<span class="lmp-qty-stock-text">' + escAttr(stockText) + '</span>'
                            + '</span>';
                        qtySort = stockText;
                    }

                    const rankCat = item.sales_rank_category || '';
                    // Green dot; the category name shows on hover (same as Qty stock)
                    const rankCatHtml = rankCat
                        ? '<span class="lmp-qty-stock-hover" title="' + escAttr(rankCat) + '">'
                            + '<i class="lmp-qty-stock-dot" aria-hidden="true"></i>'
                            + '<span class="lmp-qty-stock-text">' + escAttr(rankCat) + '</span>'
                            + '</span>'
                        : lmpDash();
                    const metrics = lmpCompetitorMetrics(totalPrice);
                    const serpRaw = item.serp_raw && typeof item.serp_raw === 'object' ? item.serp_raw : {};
                    const createdAt = serpRaw['serp.created_at'] ? String(serpRaw['serp.created_at']) : '';
                    const serpCells = serpCols.map(function(key) {
                        const value = Object.prototype.hasOwnProperty.call(serpRaw, key) ? serpRaw[key] : '';
                        const sortVal = (value === null || value === undefined) ? '' : String(value);
                        return '<td class="lmp-serp-col" data-sort="' + escAttr(sortVal) + '">' + lmpSerpCell(value) + '</td>';
                    }).join('');
                    
                    html += `
                        <tr class="${rowClass}">
                            <td class="text-center" data-sort="${index + 1}"><strong>${index + 1}</strong></td>
                            <td class="text-center" data-sort="${escAttr(imageUrl)}">${imageHtml}</td>
                            <td data-sort="${escAttr(item.asin || '')}">${asinCell}</td>
                            <td data-sort="${escAttr(productTitle)}">${titleCell}</td>
                            <td data-sort="${totalPrice > 0 ? totalPrice : ''}"><strong>${priceBadge}</strong></td>
                            <td class="text-center" data-sort="${metrics.sgroi == null ? '' : metrics.sgroi}">${lmpMetricPctHtml('groi', metrics.sgroi)}</td>
                            <td class="text-center" data-sort="${metrics.sgpft == null ? '' : metrics.sgpft}">${lmpMetricPctHtml('gpft', metrics.sgpft)}</td>
                            <td class="text-center" data-sort="${metrics.snroi == null ? '' : metrics.snroi}">${lmpMetricPctHtml('nroi', metrics.snroi)}</td>
                            <td class="text-center" data-sort="${metrics.snpft == null ? '' : metrics.snpft}">${lmpMetricPctHtml('npft', metrics.snpft)}</td>
                            <td class="text-center" data-sort="${item.monthly_revenue ? parseFloat(item.monthly_revenue) : ''}">${revenue}</td>
                            <td class="text-center" data-sort="${item.monthly_units_sold ? parseInt(item.monthly_units_sold, 10) : ''}">${units}</td>
                            <td style="font-size: 14px; font-weight: 700;" data-sort="${escAttr(item.buy_box_owner || '')}">${buyBox}</td>
                            <td class="text-center" data-sort="${escAttr(item.seller_type || '')}">${sellerType}</td>
                             <td class="text-center" data-sort="${item.rating ? parseFloat(item.rating) : ''}">${rating}</td>
                            <td class="text-center" data-sort="${item.reviews ? parseInt(item.reviews, 10) : ''}">${reviews}</td>
                            <td class="text-center" data-sort="${rank5cByIndex[index] || ''}">${rank5cByIndex[index] ? '<strong>' + rank5cByIndex[index] + '</strong>' : lmpDash()}</td>
                            <td class="text-center" data-sort="${(isFinite(rankNum) && rankNum > 0) ? rankNum : ''}">${rank}</td>
                            <td class="text-center" data-sort="${escAttr(rankCat)}">${rankCatHtml}</td>
                            <td class="text-center" data-sort="${escAttr(qtySort)}">${qtyHtml}</td>
                            <td class="text-center" style="white-space: nowrap;" data-sort="${escAttr(createdAt)}" title="${escAttr(createdAt)}">${createdAt ? escAttr(lmpCompactDate(createdAt) || createdAt) : lmpDash()}</td>
                            ${serpCells}
                            <td class="text-center lmp-ignore-cell align-middle" data-sort="${ignored ? '1' : '0'}">${item.is_own ? lmpDash() : ignoreCb}</td>
                            <td class="text-center" data-sort="${escAttr(item.id || '')}">
                                ${item.is_own ? lmpDash() : `<button class="btn btn-sm btn-danger delete-lmp-btn" 
                                    data-id="${item.id}" 
                                    data-asin="${item.asin}" 
                                    data-price="${item.price}"
                                    title="Delete this competitor">
                                    <i class="fa fa-trash"></i>
                                </button>`}
                            </td>
                        </tr>
                    `;
                });
                
                html += '</tbody></table></div>';
                if (l1ValForList !== null) {
                    html = `<div class="small text-muted mb-2">L1 (lowest non-ignored): <strong>$${Number(l1ValForList).toFixed(2)}</strong></div>` + html;
                }
                $('#lmpDataList').html(html);
                bindLmpTableSort();
                bindLmpSerpHover();
                syncLmpColumnPicker();
            }
            const LMP_HIDDEN_COL_KEY = 'amazon_lmp_hidden_columns';
            let lmpColumnPickerSignature = '';
            function readLmpHiddenColumns() {
                try {
                    const parsed = JSON.parse(localStorage.getItem(LMP_HIDDEN_COL_KEY) || '[]');
                    return Array.isArray(parsed) ? parsed.map(String) : [];
                } catch (e) {
                    return [];
                }
            }
            function saveLmpHiddenColumns(keys) {
                try {
                    localStorage.setItem(LMP_HIDDEN_COL_KEY, JSON.stringify(keys || []));
                } catch (e) { /* ignore */ }
            }
            function lmpColumnKey(th) {
                if (!th) return '';
                if (th.classList.contains('lmp-serp-col')) {
                    const head = th.querySelector('.lmp-serp-head');
                    return 'serp:' + String((head ? head.textContent : th.textContent) || '').trim();
                }
                const text = String(th.textContent || '').replace(/\s+/g, ' ').trim();
                if (th.classList.contains('lmp-sp-col-th') || text === 'SP') return 'SP';
                return text;
            }
            function lmpColumnLabel(key) {
                return key.indexOf('serp:') === 0 ? key.slice(5) : key;
            }
            function applyLmpColumnVisibility() {
                const table = document.querySelector('#lmpDataList table');
                if (!table || !table.tHead || !table.tBodies[0]) return;
                const hidden = {};
                readLmpHiddenColumns().forEach(function(key) { hidden[key] = true; });
                const headers = Array.from(table.tHead.querySelectorAll('th'));
                headers.forEach(function(th, idx) {
                    const key = lmpColumnKey(th);
                    th.dataset.lmpCol = key;
                    const hide = !!hidden[key];
                    th.classList.toggle('lmp-col-hidden', hide);
                    Array.from(table.tBodies[0].rows).forEach(function(row) {
                        if (row.cells[idx]) row.cells[idx].classList.toggle('lmp-col-hidden', hide);
                    });
                });
                const count = document.getElementById('lmpColumnPickerCount');
                if (count) {
                    const hiddenCount = headers.filter(function(th) { return th.classList.contains('lmp-col-hidden'); }).length;
                    count.textContent = hiddenCount ? (hiddenCount + ' hidden') : '';
                }
            }
            function renderLmpColumnChecks(keys) {
                const box = document.getElementById('lmpColumnChecks');
                if (!box) return;
                const hidden = {};
                readLmpHiddenColumns().forEach(function(key) { hidden[key] = true; });
                const query = String((document.getElementById('lmpColumnSearch') || {}).value || '').trim().toLowerCase();
                let html = '';
                let serpStarted = false;
                let baseStarted = false;
                keys.forEach(function(key) {
                    const label = lmpColumnLabel(key);
                    if (query && label.toLowerCase().indexOf(query) === -1) return;
                    const isSerp = key.indexOf('serp:') === 0;
                    if (!isSerp && !baseStarted) {
                        html += '<div class="lmp-col-group">LMP columns</div>';
                        baseStarted = true;
                    }
                    if (isSerp && !serpStarted) {
                        html += '<div class="lmp-col-group">SERP API columns</div>';
                        serpStarted = true;
                    }
                    html += '<label class="' + (isSerp ? 'is-serp' : '') + '">'
                        + '<input type="checkbox" class="form-check-input lmp-col-toggle" data-col="' + escAttr(key) + '"'
                        + (hidden[key] ? '' : ' checked') + '>'
                        + '<span>' + escAttr(label) + '</span></label>';
                });
                box.innerHTML = html || '<div class="small text-muted">No columns match.</div>';
            }
            function syncLmpColumnPicker() {
                const table = document.querySelector('#lmpDataList table');
                const picker = document.getElementById('lmpColumnPicker');
                if (!table || !table.tHead) {
                    if (picker) picker.style.display = 'none';
                    lmpColumnPickerSignature = '';
                    return;
                }
                if (picker) picker.style.display = '';
                const keys = Array.from(table.tHead.querySelectorAll('th')).map(lmpColumnKey).filter(Boolean);
                const signature = keys.join('|');
                if (signature !== lmpColumnPickerSignature) {
                    lmpColumnPickerSignature = signature;
                    renderLmpColumnChecks(keys);
                } else {
                    const hidden = {};
                    readLmpHiddenColumns().forEach(function(key) { hidden[key] = true; });
                    document.querySelectorAll('#lmpColumnChecks .lmp-col-toggle').forEach(function(input) {
                        input.checked = !hidden[input.getAttribute('data-col')];
                    });
                }
                applyLmpColumnVisibility();
            }
            function setLmpColumnHidden(key, hide) {
                const keys = readLmpHiddenColumns().filter(function(item) { return item !== key; });
                if (hide) keys.push(key);
                saveLmpHiddenColumns(keys);
                applyLmpColumnVisibility();
            }
            function bindLmpColumnPicker() {
                const picker = document.getElementById('lmpColumnPicker');
                if (!picker || picker.dataset.bound === '1') return;
                picker.dataset.bound = '1';
                const panel = document.getElementById('lmpColumnPickerPanel');
                const btn = document.getElementById('lmpColumnPickerBtn');
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const open = !panel.classList.contains('is-open');
                    panel.classList.toggle('is-open', open);
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
                document.addEventListener('click', function(e) {
                    if (!picker.contains(e.target)) {
                        panel.classList.remove('is-open');
                        btn.setAttribute('aria-expanded', 'false');
                    }
                });
                document.getElementById('lmpColumnSearch').addEventListener('input', function() {
                    const table = document.querySelector('#lmpDataList table');
                    if (!table || !table.tHead) return;
                    const keys = Array.from(table.tHead.querySelectorAll('th')).map(lmpColumnKey).filter(Boolean);
                    renderLmpColumnChecks(keys);
                });
                document.getElementById('lmpColumnChecks').addEventListener('change', function(e) {
                    const input = e.target.closest('.lmp-col-toggle');
                    if (!input) return;
                    setLmpColumnHidden(input.getAttribute('data-col'), !input.checked);
                });
                document.getElementById('lmpColumnShowAll').addEventListener('click', function() {
                    saveLmpHiddenColumns([]);
                    syncLmpColumnPicker();
                });
                document.getElementById('lmpColumnHideSerp').addEventListener('click', function() {
                    const table = document.querySelector('#lmpDataList table');
                    if (!table || !table.tHead) return;
                    const hidden = readLmpHiddenColumns().filter(function(key) { return key.indexOf('serp:') !== 0; });
                    Array.from(table.tHead.querySelectorAll('th.lmp-serp-col')).forEach(function(th) {
                        hidden.push(lmpColumnKey(th));
                    });
                    saveLmpHiddenColumns(hidden);
                    syncLmpColumnPicker();
                });
                const list = document.getElementById('lmpDataList');
                if (list && list.dataset.colWatch !== '1') {
                    list.dataset.colWatch = '1';
                    const observer = new MutationObserver(function() {
                        syncLmpColumnPicker();
                    });
                    observer.observe(list, { childList: true, subtree: true });
                }
            }
            bindLmpColumnPicker();

            // Live SP → GROI% / NROI% in modal; blur/Enter saves to grid SP column
            $(document).on('click', '#lmpModal .lmp-text-preview-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openLmpTextPreview($(this).attr('data-label'), $(this).attr('data-text'));
            });
            $(document).on('click', '#lmpTextPreviewClose, #lmpTextPreviewOverlay', function(e) {
                if (e.target === this || e.target.id === 'lmpTextPreviewClose') {
                    closeLmpTextPreview();
                }
            });
            $(document).on('keydown', function(e) {
                if (e.key === 'Escape' && $('#lmpTextPreviewOverlay').hasClass('is-open')) {
                    closeLmpTextPreview();
                }
            });
            $('#lmpModal').on('hidden.bs.modal', function() {
                closeLmpTextPreview();
            });

            function applyAmazonLmpIgnoreLocal(id, ignored) {
                (currentLmpData.competitors || []).forEach(function(c) {
                    if (String(c.id) === String(id)) c.ignored = ignored ? 1 : 0;
                });
                const l1Info = amazonL1FromCompetitors(currentLmpData.competitors);
                currentLmpData.lowestPrice = l1Info.l1;
                renderCompetitorsList(currentLmpData.competitors, l1Info.l1);
                patchAmazonGridLmp(
                    l1Info.l1,
                    l1Info.winner ? (l1Info.winner.delivery || null) : null,
                    currentLmpData.competitors
                );
            }

            $(document).on('change', '#lmpModal .lmp-ignore-cb', function() {
                const $cb = $(this);
                const id = $cb.attr('data-id') || $cb.data('id');
                const sku = $cb.attr('data-sku') || $cb.data('sku') || currentLmpData.sku || '';
                const ignored = $cb.is(':checked');
                applyAmazonLmpIgnoreLocal(id, ignored);
                $('#lmpModal .lmp-ignore-cb[data-id="' + id + '"]').prop('disabled', true);

                $.ajax({
                    url: '/amazon/lmp/ignore',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                        'Accept': 'application/json'
                    },
                    data: {
                        id: id,
                        sku: sku,
                        ignored: ignored ? 1 : 0
                    },
                    success: function(res) {
                        $('#lmpModal .lmp-ignore-cb[data-id="' + id + '"]').prop('disabled', false);
                        if (res && res.success) {
                            showToast(res.message || (ignored ? 'Ignored for L1' : 'Included in L1'), 'success');
                        } else {
                            applyAmazonLmpIgnoreLocal(id, !ignored);
                            showToast((res && res.error) || 'Failed to update ignore', 'error');
                        }
                    },
                    error: function(xhr) {
                        applyAmazonLmpIgnoreLocal(id, !ignored);
                        const msg = (xhr.responseJSON && xhr.responseJSON.error) || 'Failed to update ignore';
                        showToast(msg, 'error');
                    }
                });
            });

            // View Competitors Modal Event Listener
            $(document).on('click', '.open-std-prc-modal', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const sku = $(this).attr('data-sku') || $(this).data('sku');
                if (!sku) return;
                openStdPrcEditModal(sku);
            });
            $(document).on('input', '#stdPrcEditInput', function() {
                refreshStdPrcEditMetrics();
            });
            $(document).on('keydown', '#stdPrcEditInput', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    saveStdPrcEditModal(true);
                }
            });
            $(document).on('click', '#stdPrcEditSave', function() {
                saveStdPrcEditModal(true);
            });

            // LMP-only tab: fetch just this SKU's row (the modal needs LP, Ship, Std Prc, linked SKUs).
            function loadAmazonLmpOnlyRow() {
                return $.ajax({
                    url: '/amazon-data-json',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { lmp_sku: AMAZON_LMP_ONLY_SKU, _ts: Date.now() }
                }).done(function(response) {
                    const rows = (response && response.data) || [];
                    amazonPrepareRows(rows);
                    allTableData = rows;
                }).fail(function() {
                    showToast('error', 'Could not load SKU data; margin columns will be blank');
                });
            }

            function reloadLmpAfterChange(sku) {
                if (!AMAZON_LMP_ONLY_SKU) {
                    if (table) table.replaceData();
                    loadCompetitorsModal(sku);
                    return;
                }
                loadAmazonLmpOnlyRow().always(function() { loadCompetitorsModal(sku); });
            }

            if (AMAZON_LMP_ONLY_SKU) {
                $('#lmpSku').text(AMAZON_LMP_ONLY_SKU);
                $('#lmpModal').on('hide.bs.modal', function(e) { e.preventDefault(); });
                $('#lmpModal .modal-header [data-bs-dismiss="modal"]').on('click', function() {
                    window.close();
                    // Opened directly (not from the grid): the browser keeps the tab, so go to the grid.
                    setTimeout(function() { window.location.href = window.location.pathname; }, 200);
                });
                loadAmazonLmpOnlyRow().always(function() {
                    loadCompetitorsModal(AMAZON_LMP_ONLY_SKU, []);
                });
            }
            $(document).on('click', '.view-lmp-competitors', function(e) {
                const href = String($(this).attr('href') || '');
                if (href && href !== '#' && $(this).attr('target') === '_blank') {
                    return;
                }
                e.preventDefault();
                const sku = $(this).data('sku') || $(this).attr('data-sku');
                if (!sku) return;
                window.open(window.location.pathname + '?lmp_sku=' + encodeURIComponent(sku), '_blank', 'noopener');
            });

            const skuLinkLmpModalEl = document.getElementById('skuLinkLmpModal');
            if (skuLinkLmpModalEl) {
                linkedSkuModal = bootstrap.Modal.getOrCreateInstance(skuLinkLmpModalEl);
            }

            document.getElementById('sku-link-lmp-input')?.addEventListener('input', function () {
                renderLinkedSkuSuggestions(this.value);
            });

            document.getElementById('sku-link-lmp-suggestions')?.addEventListener('click', function (e) {
                const item = e.target.closest('.sku-link-lmp-suggestion-item');
                if (!item) {
                    return;
                }
                const cb = item.querySelector('.sku-link-lmp-suggestion-cb');
                if (!cb || e.target === cb) {
                    return;
                }
                cb.checked = !cb.checked;
                cb.dispatchEvent(new Event('change', { bubbles: true }));
            });

            document.getElementById('sku-link-lmp-suggestions')?.addEventListener('change', function (e) {
                const cb = e.target.closest('.sku-link-lmp-suggestion-cb');
                if (!cb) {
                    return;
                }
                const sku = String(cb.value || '').trim();
                if (!sku) {
                    return;
                }
                if (cb.checked) {
                    linkedSkuModalSelectedSkus.add(sku);
                } else {
                    linkedSkuModalSelectedSkus.delete(sku);
                }
                updateLinkedSkuSelectedSummary();
            });

            document.getElementById('sku-link-lmp-selected-skus')?.addEventListener('click', function (e) {
                const btn = e.target.closest('.sku-link-lmp-selected-remove');
                if (!btn) {
                    return;
                }
                linkedSkuModalSelectedSkus.delete(String(btn.dataset.sku || '').trim());
                document.querySelectorAll('.sku-link-lmp-suggestion-cb').forEach(function (cb) {
                    if (cb.value === btn.dataset.sku) {
                        cb.checked = false;
                    }
                });
                updateLinkedSkuSelectedSummary();
            });

            document.getElementById('sku-link-lmp-save-btn')?.addEventListener('click', function () {
                saveLinkedSkuFromModal();
            });

            // Add New Competitor Form Submit
            // Opened from script: the data-bs-toggle API would try to close the LMP view first.
            $('#openAddCompBtn').on('click', function() {
                $('#addCompModal').modal('show');
            });
            $('#addCompModal').on('shown.bs.modal', function() {
                $('#addCompAsin').trigger('focus');
            });

            $('#addCompetitorForm').on('submit', function(e) {
                e.preventDefault();
                
                const sku = $('#addCompSku').val();
                const asin = $('#addCompAsin').val().trim();
                const price = parseFloat($('#addCompPrice').val());
                const link = $('#addCompLink').val().trim();
                const marketplace = 'US';
                
                // Validation
                if (!asin) {
                    showToast('error', 'ASIN is required');
                    return;
                }
                
                if (!price || price <= 0) {
                    showToast('error', 'Valid price is required');
                    return;
                }
                
                const $submitBtn = $(this).find('button[type="submit"]');
                const originalHtml = $submitBtn.html();
                $submitBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Adding...');
                
                $.ajax({
                    url: '/amazon/lmp/add',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        sku: sku,
                        asin: asin,
                        price: price,
                        product_link: link || null,
                        product_title: null,
                        marketplace: marketplace
                    },
                    success: function(response) {
                        showToast('success', 'Competitor added successfully');
                        $submitBtn.prop('disabled', false).html(originalHtml);
                        
                        // Clear form
                        $('#addCompAsin').val('');
                        $('#addCompPrice').val('');
                        $('#addCompLink').val('');
                        $('#addCompModal').modal('hide');
                        
                        // Refresh the SKU row and the modal list
                        reloadLmpAfterChange(sku);
                    },
                    error: function(xhr) {
                        $submitBtn.prop('disabled', false).html(originalHtml);
                        
                        let errorMsg = 'Failed to add competitor';
                        
                        // Handle 409 Conflict (duplicate entry)
                        if (xhr.status === 409) {
                            errorMsg = '⚠️ This ASIN is already saved for this SKU';
                        } else if (xhr.responseJSON?.error) {
                            errorMsg = xhr.responseJSON.error;
                        } else if (xhr.responseJSON?.messages) {
                            errorMsg = Object.values(xhr.responseJSON.messages).flat().join(', ');
                        }
                        
                        showToast('error', errorMsg);
                        console.error('Error adding competitor:', xhr);
                    }
                });
            });

            // Delete LMP Button Click
            $(document).on('click', '.delete-lmp-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                const $btn = $(this);
                const id = $btn.data('id');
                const asin = $btn.data('asin');
                const price = $btn.data('price');
                
                if (!id) {
                    showToast('error', 'Invalid competitor ID');
                    return;
                }
                
                if (!confirm(`Delete competitor ${asin} ($${price}) from tracking?`)) {
                    return;
                }
                
                const originalHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
                
                $.ajax({
                    url: '/amazon/lmp/delete',
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: {
                        _method: 'DELETE',
                        id: id
                    },
                    success: function(response) {
                        showToast('success', 'Competitor deleted successfully');
                        
                        // Refresh the SKU row and the modal list
                        reloadLmpAfterChange(currentLmpData.sku);
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false).html(originalHtml);
                        
                        const errorMsg = xhr.responseJSON?.error || 'Failed to delete competitor';
                        showToast('error', errorMsg);
                        console.error('Error deleting LMP:', xhr);
                    }
                });
            });
        });

        // Scout Modal Event Listener
        $(document).on('click', '.scout-link', function(e) {
            e.preventDefault();
            const sku = $(this).data('sku');
            let data = $(this).data('scout-data');

            try {
                if (typeof data === 'string') {
                    data = JSON.parse(data);
                }
                openScoutModal(sku, data);
            } catch (error) {
                console.error('Error parsing Scout data:', error);
                alert('Error loading Scout data');
            }
        });

        // Scout Modal Function
        function openScoutModal(sku, data) {
            $('#scoutSku').text(sku);
            let html = '';
            data.forEach(item => {
                html += `<div style="margin-bottom: 10px; border: 1px solid #ccc; padding: 10px;">
                    <strong>Price:</strong> $${item.price || 'N/A'}<br>
                    <strong>Sales:</strong> ${item.sales || 'N/A'}<br>
                    <strong>Revenue:</strong> $${item.revenue || 'N/A'}
                </div>`;
            });
            $('#scoutDataList').html(html);
            $('#scoutModal').modal('show');
        }

    </script>
    
    <!-- Campaign Details Modal -->
    <!-- Parent row: child SKU pricing breakdown (KW / all sections) -->
    <div class="modal fade" id="parentPricingBreakdownModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-info text-white py-2 px-3">
                    <h6 class="modal-title mb-0">
                        <i class="fas fa-eye me-1"></i> Child pricing — <span id="parent-pricing-modal-title"></span>
                    </h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-2">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm table-striped mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Child SKU</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end">Views L30</th>
                                    <th class="text-end">OV L30</th>
                                    <th class="text-end">A L30</th>
                                    <th class="text-end">CVR L30</th>
                                    <th class="text-end">GPFT %</th>
                                    <th class="text-end">NPFT %</th>
                                    <th class="text-end">GROI %</th>
                                    <th class="text-end">LMP</th>
                                    <th class="text-end">S PRC</th>
                                    <th class="text-center">Push</th>
                                    <th class="text-end">SNROI %</th>
                                    <th class="text-end">SNPFT %</th>
                                </tr>
                            </thead>
                            <tbody id="parent-pricing-breakdown-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Table export (filtered rows)
        $('#section-export-btn').on('click', function(e) {
            e.preventDefault();
            if (!table) {
                alert('Table not loaded');
                return;
            }
            
            const sectionLabel = 'All';
            
            // Get filtered data
            const data = table.getData("active");
            
            if (data.length === 0) {
                alert('No data to export');
                return;
            }
            
            const columnsToExport = [
                '(Child) sku', 'price', 'INV', 'L30', 'A_L30', 'GPFT%', 'GROI%', 'PFT%',
                'ROI_percentage', 'NRL', 'NRA', 'amz_avg_rating', 'amz_review_count', 'lmp_price'
            ];
            
            // Build CSV
            let csv = '';
            
            // Header row
            csv += columnsToExport.join(',') + '\n';
            
            // Data rows
            data.forEach(row => {
                const values = columnsToExport.map(col => {
                    let value = row[col];
                    if (value === null || value === undefined) value = '';
                    // Escape commas and quotes
                    value = String(value).replace(/"/g, '""');
                    if (String(value).includes(',')) {
                        value = '"' + value + '"';
                    }
                    return value;
                });
                csv += values.join(',') + '\n';
            });
            
            // Download CSV
            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'Amazon_' + sectionLabel + '_Export_' + new Date().toISOString().split('T')[0] + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
            
            showToast('success', 'Exported ' + data.length + ' rows');
        });

        // Export LMP — flatten all competitor entries for every SKU into one CSV
        $('#export-lmp-btn').on('click', function(e) {
            e.preventDefault();
            if (!table) {
                alert('Table not loaded');
                return;
            }

            const allRows = table.getData();
            const lmpRows = [];

            allRows.forEach(function(row) {
                if (row.is_parent_summary) return;
                const sku = row['(Child) sku'] || '';
                const currentPrice = row.price || '';
                const entries = row.lmp_entries || [];

                if (entries.length === 0) {
                    // Include SKU with no competitors so every SKU is represented
                    lmpRows.push({
                        sku: sku,
                        current_price: currentPrice,
                        lmp_lowest: row.lmp_price || '',
                        comp_asin: '',
                        comp_title: '',
                        comp_price: '',
                        comp_seller: '',
                        comp_rating: '',
                        comp_reviews: '',
                        comp_monthly_revenue: '',
                        comp_monthly_units: '',
                        comp_buy_box_owner: '',
                        comp_seller_type: '',
                        comp_link: ''
                    });
                } else {
                    entries.forEach(function(comp) {
                        lmpRows.push({
                            sku: sku,
                            current_price: currentPrice,
                            lmp_lowest: row.lmp_price || '',
                            comp_asin: comp.asin || '',
                            comp_title: comp.title || comp.product_title || '',
                            comp_price: comp.price !== null && comp.price !== undefined ? comp.price : '',
                            comp_seller: comp.seller_name || '',
                            comp_rating: comp.rating !== null && comp.rating !== undefined ? comp.rating : '',
                            comp_reviews: comp.reviews !== null && comp.reviews !== undefined ? comp.reviews : '',
                            comp_monthly_revenue: comp.monthly_revenue !== null && comp.monthly_revenue !== undefined ? comp.monthly_revenue : '',
                            comp_monthly_units: comp.monthly_units_sold !== null && comp.monthly_units_sold !== undefined ? comp.monthly_units_sold : '',
                            comp_buy_box_owner: comp.buy_box_owner || '',
                            comp_seller_type: comp.seller_type || '',
                            comp_link: comp.link || comp.product_link || ''
                        });
                    });
                }
            });

            if (lmpRows.length === 0) {
                alert('No LMP data to export');
                return;
            }

            const headers = [
                'SKU', 'Current Price', 'LMP Lowest', 'Comp ASIN', 'Comp Title',
                'Comp Price', 'Comp Seller', 'Rating', 'Reviews',
                'Monthly Revenue', 'Monthly Units', 'Buy Box Owner', 'Seller Type', 'Link'
            ];
            const fields = [
                'sku', 'current_price', 'lmp_lowest', 'comp_asin', 'comp_title',
                'comp_price', 'comp_seller', 'comp_rating', 'comp_reviews',
                'comp_monthly_revenue', 'comp_monthly_units', 'comp_buy_box_owner', 'comp_seller_type', 'comp_link'
            ];

            function escapeCsvCell(val) {
                val = String(val === null || val === undefined ? '' : val);
                val = val.replace(/"/g, '""');
                if (val.includes(',') || val.includes('"') || val.includes('\n')) {
                    val = '"' + val + '"';
                }
                return val;
            }

            let csv = headers.map(escapeCsvCell).join(',') + '\n';
            lmpRows.forEach(function(r) {
                csv += fields.map(function(f) { return escapeCsvCell(r[f]); }).join(',') + '\n';
            });

            const blob = new Blob([csv], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'Amazon_LMP_Export_' + new Date().toISOString().split('T')[0] + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);

            showToast('success', 'Exported LMP data for ' + lmpRows.length + ' competitor rows');
        });
    </script>
@endsection
