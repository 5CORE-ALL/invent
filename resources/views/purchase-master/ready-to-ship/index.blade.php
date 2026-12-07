@extends('layouts.vertical', ['title' => 'Ready To Ship', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])
@section('css')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
<style>
    .custom-select-wrapper {
        position: relative;
        font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
    }
    .custom-select-box {
        transition: border-color 0.18s, box-shadow 0.18s;
        background: #fff;
    }
    .custom-select-box.active, .custom-select-box:focus-within {
        border-color: #3bc0c3;
        box-shadow: 0 0 0 2px #3bc0c340;
    }
    .custom-select-dropdown {
        animation: fadeIn 0.18s;
    }
    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(-8px);}
        to { opacity: 1; transform: translateY(0);}
    }
    .custom-select-option {
        cursor: pointer;
        font-size: 1rem;
        transition: background 0.13s, color 0.13s;
        margin: 0 4px;
        color: #222;
        background: #fff;
        border-radius: 6px;
        user-select: none;
    }
    .custom-select-option.selected,
    .custom-select-option:hover,
    .custom-select-option.bg-primary {
        background: #3bc0c3 !important;
        color: #fff !important;
    }
    .custom-select-option:not(:last-child) {
        margin-bottom: 2px;
    }
    .custom-select-dropdown::-webkit-scrollbar {
        width: 7px;
        background: #f4f6fa;
        border-radius: 6px;
    }
    /* Supplier column — first name only; autofit narrow width */
    th[data-column="1"],
    td.forecast-current-supplier-cell-r2s {
        width: 72px;
        min-width: 56px;
        max-width: 96px;
        vertical-align: middle;
        text-align: center;
    }
    td.forecast-current-supplier-cell-r2s .forecast-supplier-name {
        display: inline-block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 100%;
        box-sizing: border-box;
        text-align: center;
        font-weight: 700;
        font-size: 0.72rem;
    }

    .custom-select-dropdown::-webkit-scrollbar-thumb {
        background: #e0e6ed;
        border-radius: 6px;
    }
    /* Product image — beat .wide-table td overflow + Bootstrap img max-width */
    #readyToShipTable.wide-table th[data-column="27"],
    #readyToShipTable.wide-table td[data-column="27"] {
        min-width: 81px !important;
        overflow: visible !important;
        white-space: normal !important;
    }
    #readyToShipTable .r2s-product-thumb {
        width: 67px !important;
        height: 67px !important;
        max-width: none !important;
        object-fit: cover;
        border-radius: 8px;
        vertical-align: middle;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.12);
    }
    .preview-popup {
        position: fixed;
        display: none;
        z-index: 9999;
        pointer-events: none;
        width: min(480px, 92vw);
        height: min(480px, 85vh);
        object-fit: contain;
        background: #fff;
        border-radius: 10px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
        transition: opacity 0.15s ease;
    }
    #readyToShipTable td {
        overflow: visible !important;
    }
    .r2s-cell-with-copy {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        flex-wrap: nowrap;
        max-width: 100%;
    }
    .r2s-cell-with-copy .r2s-cell-copy-text {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .r2s-copy-cell {
        flex-shrink: 0;
        color: #6c757d !important;
        line-height: 1;
        vertical-align: middle;
    }
    .r2s-copy-cell:hover {
        color: #0d6efd !important;
    }
    /* Summary badges — full-width row above filters, equal autosize left to right */
    .r2s-summary {
        display: flex;
        flex-wrap: nowrap;
        align-items: stretch;
        gap: 6px;
        width: 100%;
        margin-bottom: 12px;
    }
    .r2s-summary-badge {
        flex: 1 1 0;
        min-width: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: clamp(4px, 0.8vw, 10px);
        padding: clamp(10px, 1.2vw, 14px) clamp(8px, 1vw, 16px);
        border-radius: 10px;
        font-size: clamp(0.78rem, 1.1vw, 1.05rem);
        font-weight: 600;
        color: #fff;
        line-height: 1.2;
        white-space: nowrap;
        text-align: center;
        box-shadow: 0 2px 4px rgba(15, 23, 42, 0.15);
        border: none;
    }
    .r2s-summary-badge .label {
        opacity: 0.95;
        font-weight: 500;
        flex-shrink: 0;
    }
    .r2s-summary-badge .value {
        font-weight: 700;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .r2s-zone-cbm-badge--ghz {
        background: linear-gradient(135deg, #4f46e5, #6366f1);
    }
    .r2s-zone-cbm-badge--ningbo {
        background: linear-gradient(135deg, #0e7490, #06b6d4);
    }
    .r2s-zone-cbm-badge--tianjin {
        background: linear-gradient(135deg, #047857, #10b981);
    }
    .r2s-badge--amount {
        background: #e4b953;
        color: #000;
    }
    .r2s-badge--amount .label,
    .r2s-badge--amount .value {
        color: #000;
    }
    .r2s-badge--cbm {
        background: #5fd4cc;
    }
    .r2s-badge--items {
        background: #2a8a82;
        color: #000;
    }
    .r2s-badge--items .label,
    .r2s-badge--items .value {
        color: #000;
    }
    .r2s-badge--supp {
        background: #c94c5a;
    }
    @media (max-width: 1100px) {
        .r2s-summary {
            overflow-x: auto;
            scrollbar-width: thin;
        }
        .r2s-summary-badge {
            flex: 0 0 auto;
            min-width: max-content;
            font-size: 0.78rem;
            padding: 10px 12px;
        }
    }
    /* One-page layout: no inner 800px scroll cage; use window scroll + denser grid */
    #r2sTableScrollWrap {
        max-height: none !important;
        overflow-x: auto;
        overflow-y: visible;
    }
    #readyToShipTable.wide-table th,
    #readyToShipTable.wide-table td {
        padding: 7px 10px;
        font-size: 0.8125rem;
    }
    #readyToShipTable.wide-table thead th {
        font-size: 0.75rem;
        padding: 6px 8px;
    }
    /* Dark header */
    #readyToShipTable.wide-table thead,
    #readyToShipTable.wide-table thead tr,
    #readyToShipTable.wide-table thead th {
        background: #0f2a3d !important;
        color: #fff !important;
        border-color: #2b4a5f !important;
    }
    #readyToShipTable.wide-table thead th * {
        color: inherit;
    }
    #readyToShipTable.wide-table thead th input,
    #readyToShipTable.wide-table thead th select {
        color: #212529 !important;
    }
    /* Vertical column titles (same pattern as /forecast.analysis); checkbox + SKU stay horizontal */
    #readyToShipTable.wide-table thead th:not([data-column="0"]):not([data-column="3"]) {
        writing-mode: vertical-rl;
        transform: rotate(180deg);
        white-space: nowrap;
        font-weight: 700;
        font-size: 0.68rem;
        line-height: 1.1;
        letter-spacing: 0.02em;
        text-align: center;
        vertical-align: middle;
        height: 110px;
        min-height: 110px;
        padding: 8px 4px;
        overflow: visible;
        text-overflow: clip;
    }
    #readyToShipTable.wide-table thead th:not([data-column="0"]):not([data-column="3"]) br {
        display: none;
    }
    #readyToShipTable.wide-table thead th:not([data-column="0"]):not([data-column="3"]) .resizer {
        /* Parent th is rotated 180° — pin resizer back to the visual right edge */
        transform: rotate(180deg);
        top: auto;
        bottom: 0;
        right: auto;
        left: 0;
        width: 100%;
        height: 5px;
    }
    #readyToShipTable.wide-table thead th[data-column="0"],
    #readyToShipTable.wide-table thead th[data-column="3"] {
        writing-mode: horizontal-tb !important;
        transform: none !important;
        height: auto;
        min-height: auto;
        vertical-align: middle;
    }
    #readyToShipTable.wide-table thead th[data-column="3"] {
        font-size: 1.36rem !important;
        font-weight: 700;
        letter-spacing: normal;
    }
    #readyToShipTable.wide-table tbody tr:hover {
        transform: none;
    }
    #readyToShipTable .r2s-product-thumb {
        width: 50px !important;
        height: 50px !important;
    }
    #readyToShipTable.wide-table th[data-column="27"],
    #readyToShipTable.wide-table td[data-column="27"] {
        min-width: 62px !important;
    }
    .r2s-page-tight .card-body {
        padding-top: 0.85rem;
        padding-bottom: 0.85rem;
    }
    .r2s-page-tight .column-controls.card {
        margin-bottom: 0.65rem !important;
        padding: 0.65rem 0.85rem !important;
    }
    .r2s-page-tight .r2s-summary {
        margin-bottom: 0.5rem !important;
    }
    .r2s-page-tight .mb-4 {
        margin-bottom: 0.65rem !important;
    }
    #r2s-table-footer {
        border-top: 1px solid #e5e7eb;
        padding-top: 0.5rem;
    }
    #r2s-row-count {
        font-size: 0.95rem;
        color: #374151;
    }
    /* Stage column — same pattern as purchase-master/forecastAnalysis (dot / truck + invisible select) */
    #readyToShipTable.wide-table th[data-column="21"],
    #readyToShipTable.wide-table td[data-column="21"] {
        min-width: 44px;
        width: 52px;
        max-width: 64px;
        vertical-align: middle;
        padding-left: 4px !important;
        padding-right: 4px !important;
    }
    #readyToShipTable .stage-dot-cell {
        min-height: 36px;
        min-width: 40px;
    }
    #readyToShipTable .stage-dot-cell .stage-status-dot {
        width: 14px;
        height: 14px;
        border-radius: 50%;
        flex-shrink: 0;
        box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.12);
    }
    #readyToShipTable .stage-dot-cell .stage-stage-select {
        opacity: 0;
        cursor: pointer;
        margin: 0 !important;
        border: 0 !important;
        padding: 0 !important;
        background: transparent !important;
        -webkit-appearance: none;
        appearance: none;
    }
    #readyToShipTable .stage-dot-cell .stage-transit-icon {
        font-size: 1.05rem;
        line-height: 1;
        color: #334155;
    }
    /* Rec. QTY: plain text until click (no permanent input box) */
    #readyToShipTable .r2s-rec-qty-cell {
        vertical-align: middle !important;
        padding: 4px 6px !important;
    }
    #readyToShipTable .r2s-rec-qty-display {
        display: inline-block;
        min-width: 2.25rem;
        padding: 2px 6px;
        border-radius: 4px;
        cursor: pointer;
        line-height: 1.35;
        font-weight: 600;
        color: #495057;
        user-select: none;
    }
    #readyToShipTable .r2s-rec-qty-display:hover {
        background: rgba(59, 192, 195, 0.14);
        outline: 1px solid rgba(59, 192, 195, 0.35);
    }
    #readyToShipTable .r2s-rec-qty-input {
        width: 76px;
        max-width: 100%;
        height: 30px;
        font-size: 0.8125rem;
        padding: 2px 6px;
        text-align: center;
        margin: 0 auto;
        display: block;
    }
    /* Terms (pay_term): plain text until click — same idea as Rec. QTY */
    #readyToShipTable .r2s-pay-term-cell {
        vertical-align: middle !important;
        padding: 4px 6px !important;
    }
    #readyToShipTable .r2s-pay-term-display {
        display: inline-block;
        min-width: 2.5rem;
        padding: 2px 6px;
        border-radius: 4px;
        cursor: pointer;
        line-height: 1.35;
        font-weight: 600;
        color: #495057;
        user-select: none;
    }
    #readyToShipTable .r2s-pay-term-display:hover {
        background: rgba(59, 192, 195, 0.14);
        outline: 1px solid rgba(59, 192, 195, 0.35);
    }
    #readyToShipTable .r2s-pay-term-select {
        min-width: 88px;
        max-width: 100%;
        font-size: 0.8125rem;
        padding: 2px 28px 2px 8px;
        height: 30px;
        margin: 0 auto;
        display: block;
    }
    .column-dropdown-btn.column-dropdown-btn--icon-only {
        width: 38px;
        height: 38px;
        padding: 0;
        justify-content: center;
    }
    .column-dropdown-btn.column-dropdown-btn--icon-only i {
        font-size: 1.15rem;
        line-height: 1;
    }
    #columnDropdownContent.show {
        min-width: min(92vw, 720px);
        max-width: min(96vw, 780px);
        max-height: 70vh;
        overflow-y: auto;
    }
    #columnDropdownContent .r2s-col-vis-groups {
        display: grid;
        grid-template-columns: repeat(4, minmax(140px, 1fr));
        gap: 8px;
    }
    #columnDropdownContent .r2s-col-vis-group {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 6px;
        padding: 6px;
        min-height: 100px;
    }
    #columnDropdownContent .r2s-col-vis-group-title {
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
        cursor: pointer;
        user-select: none;
    }
    #columnDropdownContent .r2s-col-vis-group-title input { margin: 0; cursor: pointer; }
    #columnDropdownContent .column-checkbox-item {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 3px 5px;
        font-size: 0.8rem;
    }
    /* Supplier summary modal — grouped blocks + history */
    .r2s-sup-history-block { background: #fff; }
    .r2s-sup-history-block .r2s-sup-history-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        padding: 8px 12px;
        background: #f1f5f9;
        border-bottom: 1px solid #e2e8f0;
        font-weight: 600;
        font-size: 0.9rem;
    }
    .r2s-sup-history-block .r2s-sup-history-totals {
        font-size: 0.75rem;
        color: #64748b;
        font-weight: 500;
    }
    .r2s-sup-history-block .list-group-item { border-left: none; border-right: none; }
    .r2s-sup-history-block .list-group-item:first-child { border-top: none; }
    #readyToShipTable.wide-table th[data-column="28"],
    #readyToShipTable.wide-table td[data-column="28"] {
        min-width: 52px;
        width: 52px;
        max-width: 56px;
        text-align: center;
        vertical-align: middle;
        padding-left: 4px !important;
        padding-right: 4px !important;
    }
</style>
@endsection
@section('content')
@include('layouts.shared.page-title', ['page_title' => 'Ready To Ship', 'sub_title' => 'Ready To Ship'])
<div class="row">
    <div class="col-12 r2s-page-tight">
        <div class="r2s-summary" id="r2sZoneCbmBadges" role="region" aria-label="Ready to Ship summary">
            @foreach($r2sCbmByZone ?? [] as $zoneLabel => $cbmSum)
                @php
                    $zoneClass = 'r2s-zone-cbm-badge--' . \Illuminate\Support\Str::slug($zoneLabel, '-');
                @endphp
                <span class="r2s-summary-badge r2s-zone-cbm-badge {{ $zoneClass }}" title="Sum of (Or. QTY × CBM) for visible rows in {{ $zoneLabel }} (updates based on active filters)">
                    <span class="label">{{ $zoneLabel }}</span>
                    <span class="value fw-bold">{{ number_format((float) $cbmSum, 2) }}</span>
                    <span class="label">m³</span>
                </span>
            @endforeach
            <span class="r2s-summary-badge r2s-badge--amount" title="Total amount for visible rows">
                <span class="label">Amount</span>
                <span class="value" id="total-amount">$0</span>
            </span>
            <span class="r2s-summary-badge r2s-badge--cbm" title="Total CBM — sum of zone badges">
                <span class="label">Total CBM</span>
                <span class="value" id="total-cbm">0</span>
            </span>
            <span class="r2s-summary-badge r2s-badge--items" title="Visible item count">
                <span class="label">Items</span>
                <span class="value" id="total-order-items">0</span>
            </span>
            <span class="r2s-summary-badge r2s-badge--supp" title="Supplier count for visible rows">
                <span class="label">Suppliers</span>
                <span class="value" id="followSupplierCount">0</span>
            </span>
        </div>
        <div class="card shadow-sm">
            <div class="card-body">
                <!-- Filters Row - First Row -->
                <div class="column-controls card mb-3 p-3 shadow-sm" id="columnControls" style="background: #f8f9fa; border-radius: 8px;">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        @include('purchase-master.partials.page-info-toolbar', ['pageKey' => 'r2s'])
                        <!-- Navigation (no label — title on group) -->
                        <div class="col-auto" title="Navigation — play by supplier">
                            <div class="btn-group time-navigation-group" role="group" aria-label="Navigation">
                                <button id="play-backward" class="btn btn-light rounded-circle shadow-sm me-2" title="Previous supplier">
                                    <i class="fas fa-step-backward"></i>
                                </button>
                                <button id="play-pause" class="btn btn-light rounded-circle shadow-sm me-2" style="display: none;" title="Pause">
                                    <i class="fas fa-pause"></i>
                                </button>
                                <button id="play-auto" class="btn btn-primary rounded-circle shadow-sm me-2" title="Play">
                                    <i class="fas fa-play"></i>
                                </button>
                                <button id="play-forward" class="btn btn-light rounded-circle shadow-sm me-2" title="Next supplier">
                                    <i class="fas fa-step-forward"></i>
                                </button>
                                <button id="supplier-remarks-btn" class="btn btn-success shadow-sm" style="border-radius: 6px; margin-left: 8px;" title="History">
                                    <i class="fas fa-comment-alt"></i> History
                                </button>
                                <button type="button" id="r2s-supplier-summary-btn" class="btn btn-info shadow-sm text-white" style="border-radius: 6px; margin-left: 8px;" title="Supplier-wise summary of visible table rows">
                                    <i class="fas fa-table-list"></i> Supplier Summary
                                </button>
                            </div>
                        </div>

                        <!-- Toggle Columns Dropdown -->
                        <div class="col-auto">
                            <div class="column-dropdown position-relative">
                                <button type="button" class="btn text-white column-dropdown-btn column-dropdown-btn--icon-only d-flex align-items-center justify-content-center" id="columnDropdownBtn" style="border-radius: 6px;" title="Toggle Columns" aria-label="Toggle Columns">
                                    <i class="mdi mdi-format-columns" aria-hidden="true"></i>
                                </button>
                                <div class="column-dropdown-content" id="columnDropdownContent"
                                    style="position: absolute; left: 0; top: 110%; min-width: 220px; z-index: 20; background: #fff; box-shadow: 0 2px 12px rgba(60,192,195,0.10); border-radius: 8px; border: 1px solid #e3e3e3; padding: 12px; max-height: 350px; overflow-y: auto;">
                                    <!-- Dynamic Checkboxes -->
                                </div>
                            </div>
                        </div>

                        <!-- Zone filter: matches Zone column (zone_x). -->
                        <div class="col-auto">
                            <select id="zoneFilter" class="form-select border-2 rounded-2 fw-bold" style="min-width: 120px;" title="Zone" aria-label="Zone">
                                <option value="">Zone</option>
                                @foreach(($supplierZoneListOptions ?? ['GHZ', 'Ningbo', 'Tianjin']) as $zf)
                                    <option value="{{ $zf }}">{{ $zf }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-auto">
                            <input type="search" id="r2sToolbarSkuFilter" class="form-control border-2 rounded-2 fw-bold" style="min-width: 132px; height: 42px;" placeholder="SKU" autocomplete="off" title="SKU" aria-label="SKU">
                        </div>
                        <div class="col-auto">
                            <input type="search" id="r2sToolbarSupplierFilter" class="form-control border-2 rounded-2 fw-bold" style="min-width: 148px; height: 42px;" placeholder="Supplier" autocomplete="off" title="Supplier" aria-label="Supplier">
                        </div>
                        {{-- SKU/Supplier filter MUST register here: main page script is 1000+ lines; any JS error above blocks late listeners --}}
                        <script>
                        (function () {
                            var r2sToolbarTextFilterTimer = null;
                            function scheduleR2sToolbarFilter() {
                                clearTimeout(r2sToolbarTextFilterTimer);
                                r2sToolbarTextFilterTimer = setTimeout(function () {
                                    r2sToolbarTextFilterTimer = null;
                                    if (typeof window.filterByR2SStage === 'function') {
                                        window.filterByR2SStage();
                                    }
                                }, 200);
                            }
                            function bindR2sToolbarFilters() {
                                var skuEl = document.getElementById('r2sToolbarSkuFilter');
                                var supEl = document.getElementById('r2sToolbarSupplierFilter');
                                var zoneEl = document.getElementById('zoneFilter');
                                ['input', 'keyup', 'search'].forEach(function (ev) {
                                    if (skuEl) skuEl.addEventListener(ev, scheduleR2sToolbarFilter);
                                    if (supEl) supEl.addEventListener(ev, scheduleR2sToolbarFilter);
                                });
                                if (zoneEl) {
                                    zoneEl.addEventListener('change', function () {
                                        if (typeof window.filterByR2SStage === 'function') {
                                            window.filterByR2SStage();
                                        }
                                    });
                                }
                            }
                            if (document.readyState === 'loading') {
                                document.addEventListener('DOMContentLoaded', bindR2sToolbarFilters);
                            } else {
                                bindR2sToolbarFilters();
                            }
                        })();
                        </script>

                        <!-- Move to transit: container + Move (always visible) -->
                        <div class="col-auto">
                            <div class="d-flex align-items-center gap-2 flex-nowrap">
                                <select id="r2s-move-tab-select" class="form-select border-2 rounded-2 fw-bold" style="min-width: 160px;" title="Container" aria-label="Container">
                                    <option value="">Container</option>
                                    @foreach($transitTabs as $tab)
                                        <option value="{{ $tab }}">{{ $tab }}</option>
                                    @endforeach
                                </select>
                                <button type="button" id="r2s-move-to-transit-btn" class="btn btn-info fw-bold border-2 rounded-2 px-3" style="white-space: nowrap; position: relative; z-index: 106;" title="Move checked rows to selected container">
                                    <i class="mdi mdi-truck-fast"></i> Move
                                </button>
                            </div>
                        </div>
                        {{-- Move handler MUST register here: main page script is 1000+ lines; any JS error above Move blocks the listener --}}
                        <script>
                        (function () {
                            var R2S_MOVE_URL = @json(rtrim(request()->getSchemeAndHttpHost() . request()->getBasePath(), '/') . '/ready-to-ship/move-to-transit');
                            var R2S_CSRF_FALLBACK = @json(csrf_token());
                            function r2sCsrf() {
                                var m = document.querySelector('meta[name="csrf-token"]');
                                return (m && m.getAttribute('content')) || R2S_CSRF_FALLBACK;
                            }
                            function r2sCheckedRows() {
                                var t = document.getElementById('readyToShipTable');
                                if (!t) return [];
                                return Array.prototype.slice.call(t.querySelectorAll('tbody .r2s-row-checkbox')).filter(function (cb) {
                                    if (!cb.checked) return false;
                                    var tr = cb.closest('tr');
                                    return tr && tr.style.display !== 'none';
                                });
                            }
                            /** Rec. QTY column (20); falls back to Or. QTY (4) if empty/invalid */
                            function r2sRecQtyFromRow(tr) {
                                if (!tr) return 0;
                                var recInp = tr.querySelector('td[data-column="20"] input');
                                var v = recInp ? parseFloat(String(recInp.value).trim()) : NaN;
                                if (!isNaN(v) && v >= 0) return v;
                                var orInp = tr.querySelector('td[data-column="4"] input');
                                var ov = orInp ? parseFloat(String(orInp.value).trim()) : 0;
                                return !isNaN(ov) && ov >= 0 ? ov : 0;
                            }
                            function r2sDoMove(ev) {
                                if (ev) {
                                    ev.preventDefault();
                                    ev.stopPropagation();
                                }
                                var btn = document.getElementById('r2s-move-to-transit-btn');
                                var checked = r2sCheckedRows();
                                if (!checked.length) {
                                    alert('No rows selected.');
                                    return;
                                }
                                var tabSel = document.getElementById('r2s-move-tab-select');
                                var tabName = (tabSel && tabSel.value) ? String(tabSel.value).trim() : '';
                                if (!tabName) {
                                    alert('Please choose a container from the dropdown.');
                                    return;
                                }
                                var idList = checked.map(function (c) {
                                    var n = parseInt(c.getAttribute('data-id'), 10);
                                    return (!isNaN(n) && n > 0) ? n : null;
                                }).filter(Boolean);
                                var skus = checked.map(function (c) { return (c.getAttribute('data-sku') || '').trim(); }).filter(Boolean);
                                var recQtyById = {};
                                var recQtyBySku = {};
                                checked.forEach(function (c) {
                                    var tr = c.closest('tr');
                                    var q = r2sRecQtyFromRow(tr);
                                    var id = parseInt(c.getAttribute('data-id'), 10);
                                    if (!isNaN(id) && id > 0) recQtyById[id] = q;
                                    var sku = (c.getAttribute('data-sku') || '').trim();
                                    if (sku) {
                                        var skuK = sku.toUpperCase().replace(/\s+/g, ' ').trim();
                                        if (skuK) recQtyBySku[skuK] = q;
                                    }
                                });
                                var payload = { tab_name: tabName, rec_qty_by_id: recQtyById, rec_qty_by_sku: recQtyBySku };
                                if (idList.length) {
                                    payload.ids = idList;
                                } else if (checked.length === 1 && skus.length === 1) {
                                    payload.skus = [skus[0]];
                                } else {
                                    alert('Row IDs missing on this page. Hard refresh (Ctrl+Shift+R) and try again.');
                                    return;
                                }
                                if (btn) btn.disabled = true;
                                fetch(R2S_MOVE_URL, {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': r2sCsrf(),
                                        'X-Requested-With': 'XMLHttpRequest'
                                    },
                                    body: JSON.stringify(payload)
                                }).then(function (res) {
                                    return res.text().then(function (text) { return { res: res, text: text }; });
                                }).then(function (o) {
                                    if (btn) btn.disabled = false;
                                    var data;
                                    try {
                                        data = o.text ? JSON.parse(o.text) : {};
                                    } catch (e) {
                                        if (o.res.status === 419) alert('Session expired—refresh and log in again.');
                                        else alert('Server error (HTTP ' + o.res.status + '). Check you are logged in.');
                                        return;
                                    }
                                    if (data.success) {
                                        var rem = data.removed_ids || [];
                                        rem.forEach(function (id) {
                                            var cb = document.querySelector('#readyToShipTable .r2s-row-checkbox[data-id="' + id + '"]');
                                            var tr = cb ? cb.closest('tr') : null;
                                            if (tr) tr.remove();
                                        });
                                        (data.partial_updates || []).forEach(function (u) {
                                            var cb = document.querySelector('#readyToShipTable .r2s-row-checkbox[data-id="' + u.id + '"]');
                                            var tr = cb ? cb.closest('tr') : null;
                                            if (tr) {
                                                var nq = u.new_qty != null ? String(u.new_qty) : '';
                                                var orInp = tr.querySelector('td[data-column="4"] input');
                                                if (orInp) orInp.value = nq;
                                                var recInp = tr.querySelector('td[data-column="20"] input');
                                                if (recInp) recInp.value = nq;
                                                if (cb) cb.checked = false;
                                            }
                                        });
                                        if (tabSel) tabSel.value = '';
                                        if (typeof window.r2sAfterMoveSuccess === 'function') {
                                            try { window.r2sAfterMoveSuccess(); } catch (e2) {}
                                        }
                                        alert(data.message || 'Moved successfully.');
                                    } else {
                                        alert(data.message || 'Move failed.');
                                    }
                                }).catch(function () {
                                    if (btn) btn.disabled = false;
                                    alert('Network error.');
                                });
                            }
                            (function attachR2sMove() {
                                var b = document.getElementById('r2s-move-to-transit-btn');
                                if (b) {
                                    b.onclick = function (ev) { r2sDoMove(ev); };
                                } else {
                                    document.addEventListener('DOMContentLoaded', function () {
                                        var b2 = document.getElementById('r2s-move-to-transit-btn');
                                        if (b2) b2.onclick = function (ev) { r2sDoMove(ev); };
                                    });
                                }
                            })();
                            window.r2sDoMoveToTransit = r2sDoMove;
                        })();
                        </script>

                        <!-- 💰 Advance + Pending Summary -->
                        <div class="col-auto">
                            <div id="advance-total-wrapper" style="display: none;">
                                <div id="advance-total-display" class="py-1 px-2 rounded shadow-sm d-inline-flex align-items-center gap-2 flex-wrap"
                                    style="background: linear-gradient(90deg, #e6f4f1 60%, #f8f9fa 100%); color: #10635b; font-weight: 600; font-size: 16px; border: 1.5px solid #3bc0c3; box-shadow: 0 2px 8px rgba(60,192,195,0.08); transition: all 0.3s ease;">
                                    <div class="d-flex align-items-center gap-2" style="min-width: 170px;">
                                        <span class="rounded-circle d-flex align-items-center justify-content-center" style="background: #d1f2eb; width: 36px; height: 36px;">
                                            <i class="mdi mdi-cash-multiple" style="font-size: 22px; color: #10b39c;"></i>
                                        </span>
                                        <span>
                                            <span style="font-size: 13px; color: #23979b;">Total Advance</span><br>
                                            <span style="font-size: 18px; color: #10635b;">$ <span id="advance-amount">0</span></span>
                                        </span>
                                    </div>

                                    <div class="vr" style="height: 38px; width: 2px; background: #cde7e2; margin: 0 18px;"></div>

                                    <div class="d-flex align-items-center gap-2" style="min-width: 170px;">
                                        <span class="rounded-circle d-flex align-items-center justify-content-center" style="background: #ffeaea; width: 36px; height: 36px;">
                                            <i class="mdi mdi-alert-decagram" style="font-size: 22px; color: #ff6b6b;"></i>
                                        </span>
                                        <span>
                                            <span style="font-size: 13px; color: #ff6b6b;">Total Pending</span><br>
                                            <span style="font-size: 18px; color: #b23c3c;">$ <span id="pending-amount">0</span></span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="col-auto">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <button id="delete-selected-btn" class="btn btn-primary text-black d-none" style="border-radius: 6px;">
                                    <i class="mdi mdi-backup-restore"></i> Revert to MFRG
                                </button>
                                {{-- Revert MUST register here: main page script is 1000+ lines; any JS error above blocks late listeners --}}
                                <script>
                                (function () {
                                    var R2S_CSRF_FALLBACK = @json(csrf_token());
                                    var R2S_REVERT_URL = @json(url('/ready-to-ship/revert-back-mfrg'));
                                    function r2sCsrf() {
                                        var m = document.querySelector('meta[name="csrf-token"]');
                                        return (m && m.getAttribute('content')) || R2S_CSRF_FALLBACK;
                                    }
                                    function r2sCheckedVisibleCheckboxes() {
                                        var t = document.getElementById('readyToShipTable');
                                        if (!t) return [];
                                        return Array.prototype.slice.call(t.querySelectorAll('tbody .r2s-row-checkbox')).filter(function (cb) {
                                            if (!cb.checked) return false;
                                            var tr = cb.closest('tr');
                                            return tr && tr.style.display !== 'none';
                                        });
                                    }
                                    function r2sCheckedVisiblePayload() {
                                        var cbs = r2sCheckedVisibleCheckboxes();
                                        var ids = [];
                                        var skus = [];
                                        cbs.forEach(function (cb) {
                                            var id = parseInt(cb.getAttribute('data-id'), 10);
                                            if (!isNaN(id) && id > 0) ids.push(id);
                                            var sku = (cb.getAttribute('data-sku') || '').trim();
                                            if (sku) skus.push(sku);
                                        });
                                        return { ids: ids, skus: skus, checkboxes: cbs };
                                    }
                                    function r2sRemoveRowsByIds(ids) {
                                        var set = {};
                                        ids.forEach(function (id) { set[id] = true; });
                                        document.querySelectorAll('#readyToShipTable tbody .r2s-row-checkbox').forEach(function (cb) {
                                            var id = parseInt(cb.getAttribute('data-id'), 10);
                                            if (set[id]) {
                                                var tr = cb.closest('tr');
                                                if (tr) tr.remove();
                                            }
                                        });
                                        if (typeof window.r2sAfterRowRevertSuccess === 'function') {
                                            try { window.r2sAfterRowRevertSuccess(); } catch (e) {}
                                        }
                                    }
                                    function r2sPostJson(url, payload) {
                                        return fetch(url, {
                                            method: 'POST',
                                            credentials: 'same-origin',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'Accept': 'application/json',
                                                'X-CSRF-TOKEN': r2sCsrf(),
                                                'X-Requested-With': 'XMLHttpRequest'
                                            },
                                            body: JSON.stringify(payload)
                                        }).then(function (res) {
                                            return res.text().then(function (text) {
                                                var data = {};
                                                try { data = text ? JSON.parse(text) : {}; } catch (e) {}
                                                return { res: res, data: data };
                                            });
                                        });
                                    }
                                    window.r2sRevertSelectedToMfrg = window.r2sRevertSelectedToMfrg || function () {
                                        var payload = r2sCheckedVisiblePayload();
                                        if (!payload.ids.length && !payload.skus.length) {
                                            alert('No rows selected.');
                                            return;
                                        }
                                        r2sPostJson(R2S_REVERT_URL, { ids: payload.ids, skus: payload.skus })
                                        .then(function (o) {
                                            if (o.res.ok && o.data.success) {
                                                r2sRemoveRowsByIds(o.data.reverted_ids || payload.ids);
                                                if (o.data.message) alert(o.data.message);
                                            } else {
                                                alert(o.data.message || ('Revert failed (HTTP ' + o.res.status + ').'));
                                            }
                                        }).catch(function () {
                                            alert('Error occurred during revert.');
                                        });
                                    };
                                    function bindR2sRevertButton() {
                                        var revBtn = document.getElementById('delete-selected-btn');
                                        if (revBtn) revBtn.addEventListener('click', function () { window.r2sRevertSelectedToMfrg(); });
                                    }
                                    if (document.readyState === 'loading') {
                                        document.addEventListener('DOMContentLoaded', bindR2sRevertButton);
                                    } else {
                                        bindR2sRevertButton();
                                    }
                                })();
                                </script>
                                <button type="button" id="r2s-add-tab-btn" class="btn btn-primary btn-sm" style="border-radius: 6px;">
                                    <i class="fas fa-plus"></i> Add Container
                                </button>
                                <button type="button" class="btn btn-info btn-sm" style="border-radius: 6px;" data-bs-toggle="modal" data-bs-target="#r2sTransitAddItemModal">
                                    <i class="fas fa-plus"></i> Add Notes
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="d-flex align-items-center justify-content-center gap-3 flex-wrap" id="r2s-supplier-play-banner" style="display: none;">
                        <div class="vr flex-shrink-0" style="height: 40px; display: none;" id="supplier-badge-vr"></div>
                        <div class="text-center" style="min-width: 140px; max-width: 420px; display: none;" id="supplier-badge-container">
                            <div class="text-muted mb-1" style="font-size: 0.75rem; font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase;">
                                🏭 Current Supplier
                            </div>
                            <div id="current-supplier" class="fw-bold text-white" style="font-size: 1.35rem; line-height: 1.2; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #28a745; padding: 8px 16px; border-radius: 12px; display: inline-block; min-width: 120px; word-break: break-word;">
                                -
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Supplier Remarks Modal -->
                <div class="modal fade" id="supplierRemarksModal" tabindex="-1" aria-labelledby="supplierRemarksModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header bg-success text-white">
                                <h5 class="modal-title" id="supplierRemarksModalLabel">
                                    <i class="fas fa-comment-alt"></i> History
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Current Supplier:</label>
                                    <div id="modal-supplier-name" class="badge bg-success fs-6 p-2" style="font-size: 1rem !important;">
                                        -
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="supplier-remark-input" class="form-label fw-bold">Add to History:</label>
                                    <textarea class="form-control" id="supplier-remark-input" rows="3" placeholder="Enter follow-up note here..."></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-bold">History:</label>
                                    <div id="remarksList" class="border rounded p-3" style="max-height: 300px; overflow-y: auto; background: #f8f9fa;">
                                        <p class="text-muted mb-0">No history yet.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                <button type="button" class="btn btn-success" id="saveRemarkBtn">
                                    <i class="fas fa-save"></i> Save Remark
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Supplier Summary (visible rows only, DOM — grouped by supplier) -->
                <div class="modal fade" id="r2sSupplierSummaryModal" tabindex="-1" aria-labelledby="r2sSupplierSummaryModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header bg-info text-white">
                                <h5 class="modal-title" id="r2sSupplierSummaryModalLabel">
                                    <i class="fas fa-table-list me-2"></i>Supplier Summary
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted small mb-3">Totals are from <strong>currently visible</strong> rows (after stage, zone, SKU, and supplier filters). History is shown per supplier below.</p>
                                <div class="table-responsive mb-4">
                                    <table class="table table-sm table-striped table-bordered align-middle mb-0" id="r2s-supplier-summary-table">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Supplier</th>
                                                <th class="text-end">Items</th>
                                                <th class="text-end">QTY</th>
                                                <th class="text-end">CBM</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody id="r2s-supplier-summary-tbody"></tbody>
                                        <tfoot class="table-secondary fw-bold" id="r2s-supplier-summary-tfoot"></tfoot>
                                    </table>
                                </div>
                                <h6 class="fw-semibold mb-3"><i class="fas fa-comments me-1"></i> History by Supplier</h6>
                                <div id="r2s-supplier-summary-history"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" id="r2s-supplier-summary-csv-btn" title="Download summary as CSV">
                                    <i class="fas fa-file-csv me-1"></i> Export CSV
                                </button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Same Add Notes form as transit-container-details --}}
                <div class="modal fade" id="r2sTransitAddItemModal" tabindex="-1" aria-labelledby="r2sTransitAddItemModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-centered shadow-none">
                        <div class="modal-content border-0 shadow-lg">
                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title fw-bold" id="r2sTransitAddItemModalLabel">
                                    <i class="fas fa-file-invoice me-2"></i> Add Notes
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <form id="r2sPurchaseOrderForm" method="POST" action="{{ url('transit-container/save') }}" enctype="multipart/form-data" autocomplete="off">
                                @csrf
                                <div class="modal-body">
                                    <div>
                                        <h5 class="fw-semibold mb-2 text-primary">
                                            <i class="fas fa-boxes-stacked me-1"></i> Notes
                                        </h5>
                                        <div class="row g-2">
                                            <div class="col-md-3">
                                                <label class="form-label fw-semibold">Container <span class="text-danger">*</span></label>
                                                <select class="form-select" name="tab_name" id="r2s-transit-tab-select" required>
                                                    <option value="" disabled selected>select container</option>
                                                    @foreach($transitTabs as $tab)
                                                        <option value="{{ $tab }}">{{ $tab }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div id="r2sProductRowsWrapper">
                                            <div class="row g-2 product-row r2s-product-row border rounded p-2 mt-2 position-relative">
                                                <div class="d-flex justify-content-end position-absolute top-0 end-0 p-2 ">
                                                    <i class="fas fa-trash-alt text-danger r2s-delete-product-row-btn" style="cursor: pointer; font-size: 1.2rem; margin-top:-10px;"></i>
                                                </div>
                                                <div class="col-md-3">
                                                    <select class="form-select r2s-sku-select" name="our_sku[]" required>
                                                        <option value="" disabled selected>Select SKU</option>
                                                        @foreach($transitSkus as $sku)
                                                            <option value="{{ $sku }}">{{ $sku }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Supplier</label>
                                                    <select class="form-select" name="supplier_name[]">
                                                        <option value="" disabled>Select Supplier</option>
                                                        @foreach($transitSuppliers as $supplier)
                                                            <option value="{{ $supplier->name }}">{{ $supplier->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Qty/Ctns</label>
                                                    <input type="number" class="form-control" name="no_of_units[]" step="any">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Qty Ctns</label>
                                                    <input type="number" class="form-control" name="total_ctn[]" step="any">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Qty</label>
                                                    <input type="number" class="form-control" name="pcs_qty[]" step="any">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Rate ($)</label>
                                                    <input type="number" class="form-control" name="rate[]" step="any">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">CBM</label>
                                                    <input type="number" class="form-control" name="cbm[]" step="any">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Unit</label>
                                                    <input type="text" class="form-control" name="unit[]">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Changes</label>
                                                    <input type="text" class="form-control" name="changes[]">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label fw-semibold">Specifications</label>
                                                    <textarea class="form-control" name="specification[]" rows="2"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="mt-3">
                                            <button type="button" class="btn btn-outline-primary btn-sm" id="r2sAddItemRowBtn">
                                                <i class="fas fa-plus-circle me-1"></i> Add Item Row
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <template id="r2s-product-row-template">
                                    <div class="row g-2 r2s-product-row border rounded p-2 mt-2 position-relative">
                                        <div class="d-flex justify-content-end position-absolute top-0 end-0 p-2 ">
                                            <i class="fas fa-trash-alt text-danger r2s-delete-product-row-btn" style="cursor: pointer; font-size: 1.2rem; margin-top:-10px;"></i>
                                        </div>
                                        <div class="col-md-3">
                                            <select class="form-select r2s-sku-select" name="our_sku[]" required>
                                                <option value="" disabled selected>Select SKU</option>
                                                @foreach($transitSkus as $sku)
                                                    <option value="{{ $sku }}">{{ $sku }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Supplier</label>
                                            <select class="form-select" name="supplier_name[]">
                                                <option value="" disabled selected>Select Supplier</option>
                                                @foreach($transitSuppliers as $supplier)
                                                    <option value="{{ $supplier->name }}">{{ $supplier->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Qty/Ctns</label>
                                            <input type="number" class="form-control" name="no_of_units[]" step="any">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Qty Ctns</label>
                                            <input type="number" class="form-control" name="total_ctn[]" step="any">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Qty</label>
                                            <input type="number" class="form-control" name="pcs_qty[]" step="any">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Rate ($)</label>
                                            <input type="number" class="form-control" name="rate[]" step="any">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">CBM</label>
                                            <input type="number" class="form-control" name="cbm[]" step="any">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Unit</label>
                                            <input type="text" class="form-control" name="unit[]">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Changes</label>
                                            <input type="text" class="form-control" name="changes[]">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Specifications</label>
                                            <textarea class="form-control" name="specification[]" rows="2"></textarea>
                                        </div>
                                    </div>
                                </template>
                                <div class="modal-footer bg-white">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                        <i class="fas fa-times me-1"></i> Close
                                    </button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-1"></i> Save
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="modal fade" id="r2sRowEditModal" tabindex="-1" aria-labelledby="r2sRowEditModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title" id="r2sRowEditModalLabel">
                                    <i class="fas fa-pen me-2"></i> Edit Row
                                    <span id="r2sRowEditSku" class="ms-2 fw-normal small"></span>
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted small mb-3" id="r2sRowEditSubtitle"></p>
                                <div id="r2sRowEditPhoto" class="mb-3 text-center" style="display:none;"></div>
                                <div id="r2sRowEditForm" class="row g-3"></div>
                                <div id="r2sRowEditStatus" class="small mt-2"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary" id="r2sRowEditSaveBtn">
                                    <i class="fas fa-save me-1"></i> Save Changes
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="wide-table-wrapper table-container" id="r2sTableScrollWrap">
                    <table class="wide-table" id="readyToShipTable">
                        <thead>
                            <tr>
                                <th data-column="27" class="text-center">Img<div class="resizer"></div></th>
                                <th data-column="26" data-column-name="zone_x">Zone<div class="resizer"></div>
                                </th>
                                <th data-column="1">Supplier<div class="resizer"></div></th>
                                <th data-column="29">Category<div class="resizer"></div></th>
                                <th data-column="2" hidden>
                                    Parent
                                    <div class="resizer"></div>
                                </th>
                                <th data-column="0" style="width: 44px;" class="text-center" title="Select rows for Move / Revert">
                                    <input type="checkbox" id="selectAllCheckbox" title="Select All">
                                    <div class="resizer"></div>
                                </th>
                                <th data-column="3">
                                    SKU
                                    <div class="resizer"></div>
                                </th>
                                <th data-column="21" data-column-name="stage" class="text-center">Stage<div class="resizer"></div></th>
                                <th data-column="22" data-column-name="nr" class="text-center" hidden>NRP<div class="resizer"></div></th>
                                <th data-column="4" data-column-name="qty" class="text-center">Or. QTY<div class="resizer"></div></th>
                                <th data-column="20" data-column-name="rec_qty" class="text-center">Rec. QTY<div class="resizer"></div></th>
                                <th data-column="18" data-column-name="qty" class="text-center" hidden>Rate<div class="resizer"></div></th>
                                <th data-column="6" data-column-name="cbm" hidden>CBM<div class="resizer"></div>
                                </th>
                                <th data-column="19" data-column-name="total_cbm">Total CBM<div class="resizer"></div>
                                </th>
                                <th data-column="25" data-column-name="cp">CP<div class="resizer"></div>
                                </th>
                                <th data-column="24" data-column-name="amount">Amount<div class="resizer"></div>
                                </th>
                                <th data-column="8" data-column-name="shipped_cbm_in_container" hidden>Balance<div
                                        class="resizer"></div>
                                </th>
                                <th data-column="15" data-column-name="packing_list">Packing
                                    @if(!empty($packingListSheetEditUrl ?? ''))
                                        <a href="{{ $packingListSheetEditUrl }}" target="_blank" rel="noopener" class="small ms-1 align-top" title="Open Packing Google Sheet (edit links)" aria-label="Open Packing Google Sheet">↗</a>
                                    @endif
                                    <div class="resizer"></div>
                                </th>
                                <th data-column="10" data-column-name="pay_term">Terms<div class="resizer"></div>
                                </th>
                                <th data-column="11" data-column-name="payment_confirmation" hidden>ADV<br/>CONFIRM<div
                                        class="resizer"></div>
                                </th>
                                <th data-column="12" data-column-name="model_number" hidden>Model<br/>Number<div class="resizer">
                                    </div>
                                </th>
                                <th data-column="13" data-column-name="photo_mail_send">New<br/>Photo<div
                                        class="resizer"></div>
                                </th>
                                <th data-column="14" data-column-name="followup_delivery" hidden>Followup<br/>Delivery<div
                                        class="resizer"></div>
                                </th>
                                <th data-column="16" data-column-name="container_rfq" hidden>Container<br/>RFQ<div class="resizer">
                                    </div>
                                </th>
                                <th data-column="17" data-column-name="quote_result" hidden>Quote<br/>Result<div class="resizer">
                                    </div>
                                </th>
                                <th data-column="28" class="text-center" title="Edit row (applies to selected rows when checkboxes are checked)">Edit<div class="resizer"></div></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($readyToShipList as $item)
                                @php
                                    $nrValue = strtoupper(trim($item->nr ?? ''));
                                    // NR (2BDC) excludes rows from MIP / to-order counts, but ready-to-ship
                                    // rows must stay visible when forecast stage is r2s (matches MIP RTS rule).
                                    $r2sPackingNorm = \App\Services\ReadyToShipPackingListSheetService::normalizeSku($item->sku ?? '');
                                    $r2sPackingLink = ($packingListLinks ?? [])[$r2sPackingNorm] ?? null;
                                    $mfrgSup = trim((string) ($item->mfrg_supplier ?? ''));
                                    // First name only in grid (full name stays in title attribute).
                                    $mfrgDisplay = $mfrgSup !== ''
                                        ? (preg_split('/\s+/', $mfrgSup, -1, PREG_SPLIT_NO_EMPTY)[0] ?? $mfrgSup)
                                        : '—';
                                    $categoryDisplay = trim((string) ($item->Category ?? ''));
                                    $categoryDisplay = $categoryDisplay !== '' ? $categoryDisplay : '—';
                                    $supplierZoneMapLocal = $supplierZoneMap ?? [];
                                    $mappedZone = '';
                                    if ($mfrgSup !== '') {
                                        if (isset($supplierZoneMapLocal[$mfrgSup])) {
                                            $mappedZone = trim((string) $supplierZoneMapLocal[$mfrgSup]);
                                        } else {
                                            foreach ($supplierZoneMapLocal as $n => $z) {
                                                if (strcasecmp(trim((string) $n), $mfrgSup) === 0) {
                                                    $mappedZone = trim((string) $z);
                                                    break;
                                                }
                                            }
                                        }
                                    }
                                    $supplierZoneListOpts = $supplierZoneListOptions ?? ['GHZ', 'Ningbo', 'Tianjin'];
                                    $zoneXStored = trim((string) ($item->zone_x ?? ''));
                                    $zoneXSelected = $zoneXStored !== '' ? $zoneXStored : $mappedZone;
                                    if ($zoneXSelected !== '' && ! in_array($zoneXSelected, $supplierZoneListOpts, true)) {
                                        $supplierZoneListOpts = array_values(array_unique(array_merge([$zoneXSelected], $supplierZoneListOpts)));
                                    }
                                    $r2sStageNorm = strtolower(trim((string) ($item->stage ?? '')));
                                    // Photo shown in the edit modal: CP master (product master) photo first, else the row image.
                                    $r2sModalPhoto = (string) (($item->pm_image ?? null) ?: ($item->Image ?? ''));
                                    if ($r2sModalPhoto !== '') {
                                        if (strpos($r2sModalPhoto, 'storage/') === 0 || strpos($r2sModalPhoto, '/storage/') === 0) {
                                            $r2sModalPhoto = asset($r2sModalPhoto);
                                        } elseif (strpos($r2sModalPhoto, 'http') !== 0 && strpos($r2sModalPhoto, '//') !== 0) {
                                            $r2sModalPhoto = asset($r2sModalPhoto);
                                        }
                                    }
                                @endphp
                            <tr data-stage="{{ e($r2sStageNorm) }}" class="stage-row" data-sku="{{ e($item->sku) }}" data-r2s-supplier="{{ e($item->supplier ?? '') }}" data-mfrg-supplier="{{ e($mfrgSup) }}" data-nr="{{ e(strtoupper(trim((string) ($item->nr ?? '')))) }}" data-pm-id="{{ e($item->pm_id ?? '') }}" data-photo="{{ e($r2sModalPhoto) }}" data-dim-l="{{ e($item->dim_l ?? '') }}" data-dim-w="{{ e($item->dim_w ?? '') }}" data-dim-h="{{ e($item->dim_h ?? '') }}" data-dim-l-cm="{{ e($item->dim_l_cm ?? '') }}" data-dim-w-cm="{{ e($item->dim_w_cm ?? '') }}" data-dim-h-cm="{{ e($item->dim_h_cm ?? '') }}">
                                <td data-column="27" class="text-center align-middle">
                                    @if(!empty($item->Image))
                                        @php
                                            $imageUrl = $item->Image;
                                            if (strpos($imageUrl, 'storage/') === 0 || strpos($imageUrl, '/storage/') === 0) {
                                                $imageUrl = asset($imageUrl);
                                            } elseif (strpos($imageUrl, 'http') !== 0 && strpos($imageUrl, '//') !== 0) {
                                                $imageUrl = asset($imageUrl);
                                            }
                                        @endphp
                                        <img src="{{ $imageUrl }}" class="hover-img r2s-product-thumb" data-src="{{ $imageUrl }}" alt="" loading="lazy" decoding="async" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
                                        <span class="text-muted" style="display: none;">No</span>
                                    @else
                                        <span class="text-muted">No</span>
                                    @endif
                                </td>
                                <td data-column="26" class="text-center align-middle">
                                    <select data-sku="{{ $item->sku }}" data-column="zone_x" class="form-select form-select-sm auto-save r2s-zone-x-select" style="width: 96px; font-size: 13px;" title="Zones from supplier master (supplier list)">
                                        <option value="">—</option>
                                        @foreach ($supplierZoneListOpts as $zxOpt)
                                            <option value="{{ $zxOpt }}" {{ $zoneXSelected === $zxOpt ? 'selected' : '' }}>{{ $zxOpt }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td data-column="1" class="forecast-current-supplier-cell-r2s">
                                    <span class="forecast-supplier-name" title="{{ e($mfrgSup) }}">{{ e($mfrgDisplay) }}</span>
                                </td>
                                <td data-column="29" class="text-center align-middle">
                                    <span style="font-weight:700;">{{ e($categoryDisplay) }}</span>
                                </td>
                                
                                @php
                                    $r2sParentVal = trim((string) ($item->parent ?? ''));
                                @endphp
                                <td data-column="2" class="text-center" hidden>
                                    <span class="r2s-cell-with-copy">
                                        <span class="r2s-cell-copy-text">{{ $r2sParentVal !== '' ? $r2sParentVal : '—' }}</span>
                                        @if($r2sParentVal !== '')
                                            <button type="button" class="btn btn-link btn-sm p-0 r2s-copy-cell" data-copy="{{ e($r2sParentVal) }}" title="Copy Parent" aria-label="Copy Parent">
                                                <i class="far fa-copy" aria-hidden="true"></i>
                                            </button>
                                        @endif
                                    </span>
                                </td>
                                <td data-column="0" class="text-center align-middle">
                                    <input type="checkbox" class="r2s-row-checkbox" data-id="{{ $item->id }}" data-sku="{{ e($item->sku) }}" aria-label="Select row">
                                </td>
                                <td data-column="3" class="text-center">
                                    <span class="r2s-cell-with-copy">
                                        <span class="r2s-cell-copy-text">{{ $item->sku }}</span>
                                        <button type="button" class="btn btn-link btn-sm p-0 r2s-copy-cell" data-copy="{{ e($item->sku) }}" title="Copy SKU" aria-label="Copy SKU">
                                            <i class="far fa-copy" aria-hidden="true"></i>
                                        </button>
                                    </span>
                                </td>
                                <td data-column="21" class="text-center">
                                    @php
                                        $stageTips = [
                                            '' => 'Select stage',
                                            'appr_req' => 'Appr Req — Approval',
                                            'mip' => 'MIP',
                                            'r2s' => 'R2S — Ready to ship',
                                            'transit' => 'Transit',
                                            'to_order_analysis' => 'Order',
                                            'all_good' => 'All Good',
                                        ];
                                        $stageTip = $stageTips[$r2sStageNorm] ?? 'Select stage';
                                        $stageDotColor = '#94a3b8';
                                        if ($r2sStageNorm === 'appr_req') {
                                            $stageDotColor = '#facc15';
                                        } elseif ($r2sStageNorm === 'mip') {
                                            $stageDotColor = '#2563eb';
                                        } elseif ($r2sStageNorm === 'to_order_analysis') {
                                            $stageDotColor = '#c2410c';
                                        } elseif ($r2sStageNorm === 'r2s') {
                                            $stageDotColor = '#16a34a';
                                        } elseif ($r2sStageNorm === 'all_good') {
                                            $stageDotColor = '#22c55e';
                                        }
                                    @endphp
                                    <div class="stage-dot-cell position-relative d-flex justify-content-center align-items-center w-100" title="{{ e($stageTip) }}">
                                        <div class="r2s-stage-marker-host d-flex justify-content-center align-items-center">
                                            @if ($r2sStageNorm === 'transit')
                                                <i class="fas fa-truck stage-transit-icon" aria-hidden="true"></i>
                                            @else
                                                <span class="stage-status-dot" style="background-color: {{ $stageDotColor }};" aria-hidden="true"></span>
                                            @endif
                                        </div>
                                        <select class="form-select form-select-sm editable-select editable-select-stage stage-stage-select position-absolute top-0 start-0 w-100 h-100"
                                            data-type="Stage"
                                            data-sku="{{ e($item->sku) }}"
                                            data-parent="{{ e($item->parent ?? '') }}"
                                            data-initial-stage="{{ e($r2sStageNorm) }}"
                                            aria-label="{{ e($stageTip) }}">
                                            <option value="" {{ $r2sStageNorm === '' ? 'selected' : '' }}>Not Req Now</option>
                                            <option value="mip" {{ $r2sStageNorm === 'mip' ? 'selected' : '' }}>MIP</option>
                                            <option value="r2s" {{ $r2sStageNorm === 'r2s' ? 'selected' : '' }}>R2S</option>
                                            <option value="transit" {{ $r2sStageNorm === 'transit' ? 'selected' : '' }}>Trn</option>
                                            <option value="to_order_analysis" {{ $r2sStageNorm === 'to_order_analysis' ? 'selected' : '' }}>Order</option>
                                            <option value="all_good" {{ $r2sStageNorm === 'all_good' ? 'selected' : '' }}>All Good</option>
                                        </select>
                                    </div>
                                </td>
                                <td data-column="22" class="text-center" hidden>
                                    @php
                                        $nrValue = strtoupper(trim($item->nr ?? ''));
                                        $bgColor = '#ffffff';
                                        $textColor = '#000000';
                                        if (!$nrValue || $nrValue === '') {
                                            $nrValue = 'REQ';
                                        }
                                        // Normalize value to match expected values
                                        if ($nrValue !== 'REQ' && $nrValue !== 'NR' && $nrValue !== 'LATER') {
                                            $nrValue = 'REQ'; // Default to REQ if value doesn't match
                                        }
                                        if ($nrValue === 'NR') {
                                            $bgColor = '#dc3545';
                                            $textColor = '#ffffff';
                                        } else if ($nrValue === 'REQ') {
                                            $bgColor = '#28a745';
                                            $textColor = '#000000';
                                        } else if ($nrValue === 'LATER') {
                                            $bgColor = '#ffc107';
                                            $textColor = '#000000';
                                        }
                                    @endphp
                                    <select class="form-select form-select-sm editable-select-nrp" 
                                        data-type="NR"
                                        data-sku="{{ $item->sku }}"
                                        data-parent="{{ $item->parent ?? '' }}"
                                        style="width: auto; min-width: 85px; padding: 4px 8px;
                                            font-size: 0.875rem; border-radius: 4px; border: 1px solid #dee2e6;
                                            background-color: {{ $bgColor }}; color: {{ $textColor }};">
                                        <option value="REQ" {{ $nrValue === 'REQ' ? 'selected' : '' }}>REQ</option>
                                        <option value="NR" {{ $nrValue === 'NR' ? 'selected' : '' }}>2BDC</option>
                                        <option value="LATER" {{ $nrValue === 'LATER' ? 'selected' : '' }}>LATER</option>
                                    </select>
                                </td>
                                <td data-column="4" class="text-center" style="background-color: #e9ecef;">
                                    <input type="number" 
                                        data-column="qty"
                                        value="{{ $item->qty }}" 
                                        readonly
                                        style="width:80px; text-align:center; background-color: #e9ecef; cursor: not-allowed; border: none;"
                                        class="form-control form-control-sm">
                                </td>
                                <td data-column="20" class="text-center r2s-rec-qty-cell">
                                    @php
                                        $orderQty = $item->qty ?? '';
                                        $recQtyVal = ($item->rec_qty !== null && $item->rec_qty !== '') ? $item->rec_qty : $orderQty;
                                    @endphp
                                    <span class="r2s-rec-qty-display" title="Click to edit">{{ $recQtyVal }}</span>
                                    <input type="number"
                                           class="form-control form-control-sm r2s-rec-qty-input auto-save d-none"
                                           data-sku="{{ $item->sku }}"
                                           data-column="rec_qty"
                                           data-committed="{{ e($recQtyVal) }}"
                                           value="{{ $recQtyVal }}"
                                           min="0"
                                           max="10000"
                                           inputmode="numeric"
                                           aria-label="Rec. QTY">
                                </td>
                                <td data-column="18" hidden>
                                    <input type="number" 
                                           class="form-control auto-save" 
                                           data-sku="{{ $item->sku }}" 
                                           data-column="rate" 
                                           value="{{ $item->rate }}" 
                                           min="0"
                                           max="10000"
                                           style="font-size: 0.95rem; height: 36px; width: 90px;">
                                </td>
                                <td data-column="6" hidden>{{ isset($item->CBM) && $item->CBM !== null ? number_format((float)$item->CBM, 4) : 'N/A' }}</td>
                                <td data-column="19">{{ is_numeric($item->qty ?? null) && is_numeric($item->CBM ?? null) ? number_format($item->qty * $item->CBM, 2, '.', '') : '' }}</td>
                                <td data-column="25" class="text-center">
                                    @php $cpValue = $item->CP ?? null; @endphp
                                    {{ is_numeric($cpValue) ? number_format($cpValue, 2, '.', '') : '' }}
                                </td>
                                <td data-column="24" class="text-center r2s-amount-cell">
                                    {{-- Amount = Or. QTY × R2S Rate (same rule as forecast.analysis R2S value) --}}
                                    @php $r2sRateValue = (float) ($item->rate ?? 0); @endphp
                                    {{ is_numeric($item->qty ?? null) && $r2sRateValue > 0 ? number_format($item->qty * $r2sRateValue, 0, '.', '') : '' }}
                                </td>
                                <td data-column="8" hidden>{{ $item->shipped_cbm_in_container }}</td>
                                <td data-column="15" class="text-center r2s-packing-list-cell" data-r2s-sku-norm="{{ $r2sPackingNorm }}">
                                    @php
                                        $packing = $item->packing_list ?? 'No';
                                        $packingYes = strtoupper(trim($packing)) === 'YES';
                                    @endphp
                                    <div class="r2s-packing-list-inner d-inline-flex align-items-center justify-content-center gap-1 flex-wrap">
                                        @if($r2sPackingLink)
                                            <a href="{{ $r2sPackingLink }}" class="r2s-packing-list-link text-nowrap" target="_blank" rel="noopener" style="color:#0d9488;font-weight:600;">ready-to-ship</a>
                                        @endif
                                        <span
                                            class="packing-toggle {{ $r2sPackingLink ? 'd-none' : '' }}"
                                            data-sku="{{ $item->sku }}"
                                            data-column="packing_list"
                                            data-value="{{ $packingYes ? 'Yes' : 'No' }}"
                                            style="display:inline-block;width:14px;height:14px;border-radius:50%;cursor:pointer;background-color: {{ $packingYes ? '#28a745' : '#dc3545' }};">
                                        </span>
                                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline r2s-packing-link-edit text-secondary" style="font-size:0.7rem;line-height:1;text-decoration:underline;" title="Set or edit URL (saves to database and Google Sheet)" data-sku="{{ e($item->sku) }}" data-current-url="{{ e($r2sPackingLink ?? '') }}">link</button>
                                    </div>
                                </td>
                                <td data-column="10" class="text-center r2s-pay-term-cell">
                                    @php
                                        $payTermVal = trim((string) ($item->pay_term ?? ''));
                                        if ($payTermVal === '') {
                                            $payTermVal = 'EXW';
                                        }
                                    @endphp
                                    <span class="r2s-pay-term-display" title="Click to edit">{{ $payTermVal }}</span>
                                    <select data-sku="{{ $item->sku }}" data-column="pay_term"
                                        class="form-select form-select-sm auto-save r2s-pay-term-select d-none"
                                        data-committed="{{ e($payTermVal) }}"
                                        aria-label="Terms">
                                        <option value="EXW" {{ $payTermVal === 'EXW' ? 'selected' : '' }}>EXW</option>
                                        <option value="FOB" {{ $payTermVal === 'FOB' ? 'selected' : '' }}>FOB</option>
                                    </select>
                                </td>
                                <td data-column="11" hidden>
                                    <select data-sku="{{ $item->sku }}" data-column="payment_confirmation"
                                        class="form-select form-select-sm auto-save"
                                        style="min-width: 90px; font-size: 13px;">
                                        <option value="Yes" {{ ($item->payment_confirmation ?? '') == 'Yes' ? 'selected'
                                            : '' }}>Yes</option>
                                        <option value="No" {{ ($item->payment_confirmation ?? '') == 'No' ? 'selected' :
                                            '' }}>No</option>
                                    </select>
                                </td>
                                <td data-column="12" hidden>{{ $item->model_number }}</td>
                                <td data-column="13" class="text-center">
                                    @php
                                        $newPhoto = $item->photo_mail_send ?? 'No';
                                        $newPhotoYes = strtoupper(trim($newPhoto)) === 'YES';
                                    @endphp
                                    <span
                                        class="new-photo-toggle"
                                        data-sku="{{ $item->sku }}"
                                        data-column="photo_mail_send"
                                        data-value="{{ $newPhotoYes ? 'Yes' : 'No' }}"
                                        style="display:inline-block;width:14px;height:14px;border-radius:50%;cursor:pointer;background-color: {{ $newPhotoYes ? '#28a745' : '#dc3545' }};">
                                    </span>
                                </td>
                                <td data-column="14" hidden>{{ $item->followup_delivery }}</td>
                                <td data-column="16" hidden>{{ $item->container_rfq }}</td>
                                <td data-column="17" hidden>{{ $item->quote_result }}</td>
                                 <td class="total-value d-none">
                                    {{-- Qty × R2S Rate; NR rows excluded (matches forecast.analysis R2S value) --}}
                                    @php
                                        $r2sRateTotal = (float) ($item->rate ?? 0);
                                        $r2sIsNr = strtoupper(trim((string) ($item->nr ?? ''))) === 'NR';
                                    @endphp
                                    {{ (! $r2sIsNr && is_numeric($item->qty ?? null) && $r2sRateTotal > 0) ? round($item->qty * $r2sRateTotal) : 0 }}
                                </td>
                                <td data-column="28" class="text-center align-middle">
                                    <button type="button" class="btn btn-sm btn-outline-primary r2s-row-edit-btn" title="Edit all fields" aria-label="Edit row">
                                        <i class="fas fa-pen" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center mt-2 px-1 gap-2" id="r2s-table-footer">
                    <div class="text-muted fw-medium" id="r2s-row-count">Showing 0 rows</div>
                </div>
                {{-- Select-all + Edit MUST register here: main page script is 1000+ lines; any JS error above blocks late listeners --}}
                <script>
                (function () {
                    function r2sIsVisibleTr(tr) {
                        return !!(tr && tr.style.display !== 'none');
                    }
                    function r2sVisibleRowCheckboxElsForSelectAll() {
                        var t = document.getElementById('readyToShipTable');
                        if (!t) return [];
                        return Array.prototype.slice.call(t.querySelectorAll('tbody .r2s-row-checkbox')).filter(function (cb) {
                            return r2sIsVisibleTr(cb.closest('tr'));
                        });
                    }
                    function r2sUpdateSelectAllCheckboxState() {
                        var hdr = document.getElementById('selectAllCheckbox');
                        var rows = r2sVisibleRowCheckboxElsForSelectAll();
                        if (!hdr) return;
                        if (rows.length === 0) {
                            hdr.checked = false;
                            hdr.indeterminate = false;
                            return;
                        }
                        var allChecked = rows.every(function (cb) { return cb.checked; });
                        var someChecked = rows.some(function (cb) { return cb.checked; });
                        hdr.checked = allChecked;
                        hdr.indeterminate = someChecked && !allChecked;
                    }
                    function onR2sSelectAllChange() {
                        var hdr = document.getElementById('selectAllCheckbox');
                        if (!hdr) return;
                        var rows = r2sVisibleRowCheckboxElsForSelectAll();
                        rows.forEach(function (cb) {
                            cb.checked = hdr.checked;
                        });
                        r2sUpdateSelectAllCheckboxState();
                        if (typeof window.r2sRefreshSelectionUi === 'function') {
                            try { window.r2sRefreshSelectionUi(); } catch (e) {}
                        } else {
                            var deleteBtn = document.getElementById('delete-selected-btn');
                            var anyChecked = rows.some(function (cb) { return cb.checked; });
                            if (deleteBtn) deleteBtn.classList.toggle('d-none', !anyChecked);
                        }
                    }
                    function bindR2sSelectAllCheckbox() {
                        var hdr = document.getElementById('selectAllCheckbox');
                        if (!hdr || hdr.__r2sSelectAllBound) return;
                        hdr.__r2sSelectAllBound = true;
                        hdr.addEventListener('change', onR2sSelectAllChange);
                        hdr.addEventListener('click', function (e) {
                            e.stopPropagation();
                        });
                    }
                    window.r2sUpdateSelectAllCheckboxState = r2sUpdateSelectAllCheckboxState;
                    window.r2sVisibleRowCheckboxElsForSelection = r2sVisibleRowCheckboxElsForSelectAll;
                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', bindR2sSelectAllCheckbox);
                    } else {
                        bindR2sSelectAllCheckbox();
                    }
                })();
                </script>
                <script>
                (function () {
                    function onR2sEditClick(e) {
                        var btn = e.target.closest('.r2s-row-edit-btn');
                        if (!btn) return;
                        var table = document.getElementById('readyToShipTable');
                        if (!table || !table.contains(btn)) return;
                        e.preventDefault();
                        e.stopPropagation();
                        var tr = btn.closest('tr.stage-row');
                        if (!tr) return;
                        if (typeof window.r2sOpenRowEditModal === 'function') {
                            window.r2sOpenRowEditModal(tr);
                        } else {
                            (function retryOpen(n) {
                                if (typeof window.r2sOpenRowEditModal === 'function') {
                                    window.r2sOpenRowEditModal(tr);
                                } else if (n < 40) {
                                    setTimeout(function () { retryOpen(n + 1); }, 50);
                                }
                            })(0);
                        }
                    }
                    function bindR2sEditColumn() {
                        var table = document.getElementById('readyToShipTable');
                        if (table) {
                            table.addEventListener('click', onR2sEditClick, true);
                        }
                    }
                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', bindR2sEditColumn);
                    } else {
                        bindR2sEditColumn();
                    }
                })();
                </script>
            </div>
        </div>
    </div>
</div>

<script>
    document.body.style.zoom = '85%';

    // Auto-fit: shrink the table so every column fits on one screen (no sideways scrolling).
    (function () {
        const MIN_ZOOM = 0.45;
        let busy = false;
        let timer = null;
        function fitR2sTable() {
            const wrap = document.getElementById('r2sTableScrollWrap');
            const table = document.getElementById('readyToShipTable');
            if (!wrap || !table || busy) return;
            busy = true;
            table.style.zoom = '1';
            const needed = table.scrollWidth;
            const avail = wrap.clientWidth;
            if (needed > avail && avail > 0) {
                table.style.zoom = String(Math.max(MIN_ZOOM, Math.floor((avail / needed) * 1000) / 1000 - 0.002));
            }
            busy = false;
        }
        function fitSoon() {
            clearTimeout(timer);
            timer = setTimeout(fitR2sTable, 120);
        }
        window.fitR2sTable = fitR2sTable;
        // Keep Amount (qty × R2S rate) live when Rate or Or. QTY is edited
        function recalcR2sAmount(e) {
            const t = e.target;
            if (!t || !t.closest) return;
            const row = t.closest('tr.stage-row');
            if (!row || !(t.matches('input[data-column="rate"]') || t.matches('input[data-column="qty"]'))) return;
            const q = parseFloat(row.querySelector('input[data-column="qty"]')?.value);
            const rate = parseFloat(row.querySelector('input[data-column="rate"]')?.value);
            const qty = isFinite(q) ? q : parseFloat(String(row.querySelector('td[data-column="4"]')?.textContent || '').replace(/,/g, ''));
            const amt = (isFinite(qty) && isFinite(rate) && rate > 0) ? Math.round(qty * rate) : 0;
            const cell = row.querySelector('td.r2s-amount-cell');
            if (cell) cell.textContent = amt > 0 ? String(amt) : '';
            const isNr = String(row.getAttribute('data-nr') || '').toUpperCase() === 'NR';
            const tot = row.querySelector('.total-value');
            if (tot) tot.textContent = isNr ? '0' : String(amt);
            if (typeof window.calculateTotalAmount === 'function') window.calculateTotalAmount();
        }
        document.addEventListener('input', recalcR2sAmount);
        document.addEventListener('change', recalcR2sAmount);
        document.addEventListener('DOMContentLoaded', function () {
            fitR2sTable();
            // again once images / fonts have settled
            setTimeout(fitR2sTable, 600);
            setTimeout(fitR2sTable, 2000);
            const wrap = document.getElementById('r2sTableScrollWrap');
            if (wrap && window.MutationObserver) {
                new MutationObserver(function (muts) {
                    // ignore our own zoom change on the table element
                    if (muts.every(m => m.target && m.target.id === 'readyToShipTable' && m.type === 'attributes')) return;
                    fitSoon();
                }).observe(wrap, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
            }
            // column show/hide controls
            document.addEventListener('change', e => { if (e.target.closest && e.target.closest('.column-controls')) fitSoon(); });
            document.addEventListener('click', e => { if (e.target.closest && e.target.closest('.column-controls')) fitSoon(); });
        });
        window.addEventListener('load', fitSoon);
        window.addEventListener('resize', fitSoon);
    })();

    const r2sImagePreviewPopup = document.createElement('img');
    r2sImagePreviewPopup.className = 'preview-popup';
    document.body.appendChild(r2sImagePreviewPopup);

    /** R2S assigned supplier (ready_to_ship.supplier) after Supplier column removed from grid */
    window.r2sRowAssignedSupplier = function (row) {
        if (!row || !row.getAttribute) return '';
        return String(row.getAttribute('data-r2s-supplier') || '').trim();
    };

    window.R2S_ZONE_OPTIONS = @json(array_values(array_unique($supplierZoneListOptions ?? ['GHZ', 'Ningbo', 'Tianjin'])));

    document.addEventListener('DOMContentLoaded', function() {
        /** null = all R2S; 'unassigned' = no supplier; string = that supplier (dropdown or play mode) */
        window.r2sSupplierNavLock = null;

        // Row edit modal — register first so Edit works even if later init throws
        (function setupR2sRowEditHelpersEarly() {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';

            function updateForecastFieldAsync(payload) {
                return fetch('/update-forecast-data', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                }).then(function (r) { return r.json(); });
            }

            function inlineUpdateAsync(sku, column, value) {
                return fetch('/ready-to-ship/inline-update-by-sku', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({ sku: sku, column: column, value: value })
                }).then(function (r) { return r.json(); });
            }

            function syncDomAfterR2sField(row, column, value) {
                if (!row) return;
                if (column === 'zone_x') {
                    const sel = row.querySelector('select.r2s-zone-x-select');
                    if (sel) {
                        const opt = Array.prototype.slice.call(sel.options).find(function (o) { return o.value === value; });
                        if (opt || value === '') sel.value = value;
                    }
                    return;
                }
                if (column === 'pay_term') {
                    const sel = row.querySelector('select.r2s-pay-term-select, select.auto-save[data-column="pay_term"]');
                    if (sel) {
                        sel.value = value;
                        sel.setAttribute('data-committed', String(value));
                        const disp = row.querySelector('.r2s-pay-term-display');
                        if (disp) disp.textContent = value;
                    }
                    return;
                }
                if (column === 'payment_confirmation') {
                    const sel = row.querySelector('select.auto-save[data-column="payment_confirmation"]');
                    if (sel) sel.value = value;
                    return;
                }
                if (column === 'qty') {
                    // Or. QTY cell: update the (read-only) input, then let recalcR2sAmount refresh Amount / totals.
                    const inp = row.querySelector('td[data-column="4"] input');
                    if (inp) {
                        inp.value = value;
                        inp.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    return;
                }
                if (column === 'rec_qty') {
                    const inp = row.querySelector('input.r2s-rec-qty-input, input.auto-save[data-column="rec_qty"]');
                    if (inp) {
                        inp.value = value;
                        inp.setAttribute('data-committed', String(value));
                        const disp = row.querySelector('.r2s-rec-qty-display');
                        if (disp) disp.textContent = value;
                    }
                    return;
                }
                if (column === 'packing_list') {
                    const dot = row.querySelector('.packing-toggle');
                    if (dot) {
                        dot.dataset.value = value;
                        dot.style.backgroundColor = (String(value).toLowerCase() === 'yes') ? '#28a745' : '#dc3545';
                    }
                    return;
                }
                if (column === 'photo_mail_send') {
                    const dot = row.querySelector('.new-photo-toggle');
                    if (dot) {
                        dot.dataset.value = value;
                        dot.style.backgroundColor = (String(value).toLowerCase() === 'yes') ? '#28a745' : '#dc3545';
                    }
                    return;
                }
                if (column === 'supplier') {
                    row.setAttribute('data-r2s-supplier', value);
                }
                if (column === 'packing_list_link') {
                    const cell = row.querySelector('td.r2s-packing-list-cell');
                    const btn = cell ? cell.querySelector('.r2s-packing-link-edit') : null;
                    const inner = cell ? cell.querySelector('.r2s-packing-list-inner') : null;
                    if (btn) btn.setAttribute('data-current-url', value || '');
                    if (inner) {
                        let a = inner.querySelector('a.r2s-packing-list-link');
                        const dot = inner.querySelector('.packing-toggle');
                        if (value) {
                            if (!a) {
                                a = document.createElement('a');
                                a.className = 'r2s-packing-list-link text-nowrap';
                                a.target = '_blank';
                                a.rel = 'noopener';
                                a.textContent = 'ready-to-ship';
                                a.style.color = '#0d9488';
                                a.style.fontWeight = '600';
                                inner.insertBefore(a, inner.firstChild);
                            }
                            a.href = value;
                            a.classList.remove('d-none');
                            if (dot) dot.classList.add('d-none');
                        } else if (a) {
                            a.remove();
                            if (dot) dot.classList.remove('d-none');
                        }
                    }
                }
                if (column === 'rate') {
                    const inp = row.querySelector('input[data-column="rate"]');
                    if (inp) inp.value = value;
                }
            }

            function syncDomAfterForecastStage(row, value) {
                const sel = row.querySelector('.editable-select-stage');
                if (!sel) return;
                const v = String(value != null ? value : '').trim().toLowerCase();
                sel.value = v;
                sel.setAttribute('data-initial-stage', v);
                row.setAttribute('data-stage', v);
                if (typeof window.r2sStageMarkerRefresh === 'function') {
                    window.r2sStageMarkerRefresh(sel, v);
                } else if (typeof r2sStageMarkerRefresh === 'function') {
                    r2sStageMarkerRefresh(sel, v);
                }
            }

            function syncDomAfterForecastNr(row, value) {
                const sel = row.querySelector('.editable-select-nrp');
                if (!sel) return;
                sel.value = value;
                let bg = '#ffffff';
                let tc = '#000000';
                if (value === 'NR') { bg = '#dc3545'; tc = '#ffffff'; }
                else if (value === 'REQ') { bg = '#28a745'; tc = '#000000'; }
                else if (value === 'LATER') { bg = '#ffc107'; tc = '#000000'; }
                sel.style.backgroundColor = bg;
                sel.style.color = tc;
            }

            const modalEl = document.getElementById('r2sRowEditModal');
            const formEl = document.getElementById('r2sRowEditForm');
            const skuEl = document.getElementById('r2sRowEditSku');
            const subEl = document.getElementById('r2sRowEditSubtitle');
            const statusEl = document.getElementById('r2sRowEditStatus');
            const saveBtn = document.getElementById('r2sRowEditSaveBtn');
            const tableEl = document.getElementById('readyToShipTable');
            const zones = Array.isArray(window.R2S_ZONE_OPTIONS) ? window.R2S_ZONE_OPTIONS : ['GHZ', 'Ningbo', 'Tianjin'];
            const rowEditState = { anchorRow: null, targetRows: null, pendingTargets: null };
            const YESNO = [['Yes', 'Yes'], ['No', 'No']];
            const STAGE_OPTS = [
                ['', 'Not Req Now'], ['mip', 'MIP'], ['r2s', 'R2S'],
                ['transit', 'Trn'], ['to_order_analysis', 'Order'], ['all_good', 'All Good']
            ];
            const NR_OPTS = [['REQ', 'REQ'], ['NR', '2BDC'], ['LATER', 'LATER']];
            const PAY_OPTS = [['EXW', 'EXW'], ['FOB', 'FOB']];

            function r2sEscForm(s) {
                return String(s != null ? s : '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
            }

            function rowSku(tr) {
                const cb = tr ? tr.querySelector('.r2s-row-checkbox') : null;
                if (cb) {
                    const s = (cb.getAttribute('data-sku') || '').trim();
                    if (s) return s;
                }
                const span = tr ? tr.querySelector('td[data-column="3"] .r2s-cell-copy-text') : null;
                return span ? String(span.textContent || '').trim() : '';
            }

            function dedupeR2sRows(rows) {
                const seen = new Set();
                return (rows || []).filter(function (tr) {
                    if (!tr) return false;
                    const sku = rowSku(tr);
                    if (!sku || seen.has(sku)) return false;
                    seen.add(sku);
                    return true;
                });
            }

            function getCheckedRowsForEdit() {
                const out = [];
                const tbl = document.getElementById('readyToShipTable');
                if (!tbl) return out;
                tbl.querySelectorAll('tbody .r2s-row-checkbox').forEach(function (cb) {
                    if (!cb.checked) return;
                    const tr = cb.closest('tr.stage-row');
                    if (tr && tr.style.display !== 'none') out.push(tr);
                });
                return out;
            }

            function getBulkTargetRows(anchorTr) {
                const checked = getCheckedRowsForEdit();
                if (checked.length > 1) {
                    return dedupeR2sRows(checked);
                }
                const merged = dedupeR2sRows([
                    ...(rowEditState.pendingTargets || []),
                    ...checked,
                    ...(anchorTr ? [anchorTr] : [])
                ]);
                if (merged.length) return merged;
                return anchorTr ? [anchorTr] : [];
            }

            function cellText(tr, col, sel) {
                const td = tr.querySelector('td[data-column="' + col + '"]');
                if (!td) return '';
                const el = sel ? td.querySelector(sel) : td;
                return el ? String(el.textContent || '').trim() : '';
            }

            function readR2sRowData(tr) {
                const zoneSel = tr.querySelector('select.r2s-zone-x-select');
                const stageSel = tr.querySelector('.editable-select-stage');
                const nrSel = tr.querySelector('.editable-select-nrp');
                const orQtyInp = tr.querySelector('td[data-column="4"] input');
                const recInp = tr.querySelector('input[data-column="rec_qty"]');
                const recDisp = tr.querySelector('.r2s-rec-qty-display');
                const rateInp = tr.querySelector('input[data-column="rate"]');
                const paySel = tr.querySelector('select[data-column="pay_term"]');
                const payDisp = tr.querySelector('.r2s-pay-term-display');
                const advSel = tr.querySelector('select[data-column="payment_confirmation"]');
                const packDot = tr.querySelector('.packing-toggle');
                const photoDot = tr.querySelector('.new-photo-toggle');
                const linkBtn = tr.querySelector('.r2s-packing-link-edit');
                const parentText = cellText(tr, '2', '.r2s-cell-copy-text').replace(/^—$/, '');

                return {
                    sku: rowSku(tr),
                    parent: parentText,
                    mfrg_supplier: cellText(tr, '1', '.forecast-supplier-name').replace(/^—$/, ''),
                    zone_x: zoneSel ? zoneSel.value : '',
                    supplier: tr.getAttribute('data-r2s-supplier') || '',
                    stage: stageSel ? stageSel.value : (tr.getAttribute('data-stage') || ''),
                    nr: nrSel ? nrSel.value : 'REQ',
                    or_qty: orQtyInp ? orQtyInp.value : '',
                    rec_qty: recInp ? recInp.value : (recDisp ? recDisp.textContent.trim() : ''),
                    rate: rateInp ? rateInp.value : '',
                    cbm: cellText(tr, '6').replace(/^N\/A$/i, ''),
                    total_cbm: cellText(tr, '19'),
                    cp: cellText(tr, '25'),
                    amount: cellText(tr, '24'),
                    packing_list: packDot ? (packDot.getAttribute('data-value') || 'No') : 'No',
                    packing_list_link: linkBtn ? (linkBtn.getAttribute('data-current-url') || '') : '',
                    pay_term: paySel ? paySel.value : (payDisp ? payDisp.textContent.trim() : 'EXW'),
                    payment_confirmation: advSel ? advSel.value : 'No',
                    photo_mail_send: photoDot ? (photoDot.getAttribute('data-value') || 'No') : 'No',
                    photo: tr.getAttribute('data-photo') || '',
                    dim_l: tr.getAttribute('data-dim-l') || '',
                    dim_w: tr.getAttribute('data-dim-w') || '',
                    dim_h: tr.getAttribute('data-dim-h') || '',
                    dim_l_cm: tr.getAttribute('data-dim-l-cm') || '',
                    dim_w_cm: tr.getAttribute('data-dim-w-cm') || '',
                    dim_h_cm: tr.getAttribute('data-dim-h-cm') || '',
                    model_number: cellText(tr, '12'),
                    followup_delivery: cellText(tr, '14'),
                    container_rfq: cellText(tr, '16'),
                    quote_result: cellText(tr, '17'),
                };
            }

            const R2S_EDIT_FIELDS = [
                { key: 'sku', label: 'SKU', type: 'text', readonly: true },
                { key: 'parent', label: 'Parent', type: 'text', readonly: true },
                { key: 'mfrg_supplier', label: 'Mfrg Supplier', type: 'text', readonly: true },
                { key: 'zone_x', label: 'Zone', type: 'select', source: 'r2s', column: 'zone_x', options: function () {
                    return [['', '— (clear)']].concat(zones.map(function (z) { return [z, z]; }));
                } },
                { key: 'supplier', label: 'R2S Supplier', type: 'text', source: 'r2s', column: 'supplier', hidden: true },
                { key: 'stage', label: 'Stage', type: 'select', source: 'forecast', column: 'Stage', hidden: true, options: function () { return STAGE_OPTS; } },
                { key: 'nr', label: 'NRP', type: 'select', source: 'forecast', column: 'NR', hidden: true, options: function () { return NR_OPTS; } },
                { key: 'or_qty', label: 'Or. QTY', type: 'number', source: 'r2s', column: 'qty' },
                { key: 'rec_qty', label: 'Rec. QTY', type: 'number', source: 'r2s', column: 'rec_qty' },
                { key: 'rate', label: 'Rate', type: 'number', source: 'r2s', column: 'rate' },
                { key: 'cbm', label: 'CBM (unit)', type: 'text', readonly: true },
                { key: 'total_cbm', label: 'Total CBM', type: 'text', readonly: true },
                { key: 'cp', label: 'CP', type: 'text', readonly: true },
                { key: 'amount', label: 'Amount', type: 'text', readonly: true, hidden: true },
                { key: 'packing_list', label: 'Packing', type: 'select', source: 'r2s', column: 'packing_list', options: function () { return YESNO; } },
                { key: 'packing_list_link', label: 'Packing URL', type: 'url', source: 'r2s', column: 'packing_list_link' },
                { key: 'pay_term', label: 'Terms', type: 'select', source: 'r2s', column: 'pay_term', hidden: true, options: function () { return PAY_OPTS; } },
                { key: 'payment_confirmation', label: 'ADV Confirm', type: 'select', source: 'r2s', column: 'payment_confirmation', hidden: true, options: function () { return YESNO; } },
                { key: 'photo_mail_send', label: 'New Photo', type: 'select', source: 'r2s', column: 'photo_mail_send', showOnlyIfNoPhoto: true, options: function () { return YESNO; } },
                // Item dimensions — product master (same data + inch<->cm conversion as /shipping-master).
                { key: 'dim_l', label: 'Length (inch)', type: 'number', source: 'dims', column: 'l', pair: 'dim_l_cm', toPair: 2.54 },
                { key: 'dim_w', label: 'Width (inch)', type: 'number', source: 'dims', column: 'w', pair: 'dim_w_cm', toPair: 2.54 },
                { key: 'dim_h', label: 'Height (inch)', type: 'number', source: 'dims', column: 'h', pair: 'dim_h_cm', toPair: 2.54 },
                { key: 'dim_l_cm', label: 'Length (CM)', type: 'number', source: 'dims', column: 'l_cm', pair: 'dim_l', toPair: 1 / 2.54 },
                { key: 'dim_w_cm', label: 'Width (CM)', type: 'number', source: 'dims', column: 'w_cm', pair: 'dim_w', toPair: 1 / 2.54 },
                { key: 'dim_h_cm', label: 'Height (CM)', type: 'number', source: 'dims', column: 'h_cm', pair: 'dim_h', toPair: 1 / 2.54 },
                { key: 'model_number', label: 'Model Number', type: 'text', readonly: true, hidden: true },
                { key: 'followup_delivery', label: 'Followup Delivery', type: 'text', readonly: true, hidden: true },
                { key: 'container_rfq', label: 'Container RFQ', type: 'text', readonly: true, hidden: true },
                { key: 'quote_result', label: 'Quote Result', type: 'text', readonly: true, hidden: true },
            ];

            function renderEditForm(baseline) {
                if (!formEl) return;
                let html = '';
                R2S_EDIT_FIELDS.forEach(function (f) {
                    if (f.hidden) return; // not shown (and so never saved) from this modal
                    if (f.showOnlyIfNoPhoto && baseline.photo) return; // SKU already has a photo -> no 'New Photo' needed
                    const id = 'r2s-edit-' + f.key;
                    let val = baseline[f.key] == null ? '' : baseline[f.key];
                    let input = '';
                    if (f.type === 'select') {
                        const opts = (f.options ? f.options() : []).map(function (o) {
                            return '<option value="' + r2sEscForm(o[0]) + '"' + (String(o[0]) === String(val) ? ' selected' : '') + '>' + r2sEscForm(o[1]) + '</option>';
                        }).join('');
                        input = '<select class="form-select form-select-sm" id="' + id + '" data-key="' + r2sEscForm(f.key) + '"' + (f.readonly ? ' disabled' : '') + '>' + opts + '</select>';
                    } else {
                        input = '<input type="' + (f.type === 'number' ? 'number' : f.type === 'url' ? 'url' : 'text') + '"' + (f.source === 'dims' ? ' step="0.01" min="0"' : '') + ' class="form-control form-control-sm" id="' + id + '" data-key="' + r2sEscForm(f.key) + '" value="' + r2sEscForm(val) + '"' + (f.readonly ? ' readonly' : '') + '>';
                    }
                    html += '<div class="col-md-4 col-lg-3"><label class="form-label small fw-semibold mb-1" for="' + id + '">' + r2sEscForm(f.label) + '</label>' + input + '</div>';
                });
                formEl.innerHTML = html;

                // CP master photo at the top of the modal (single-row edit only).
                const photoBox = document.getElementById('r2sRowEditPhoto');
                if (photoBox) {
                    if (baseline.photo && !baseline.isBulk) {
                        photoBox.innerHTML = '<img src="' + r2sEscForm(baseline.photo) + '" alt="" style="max-height:180px;max-width:100%;border-radius:6px;border:1px solid #e5e7eb;object-fit:contain;" onerror="this.parentNode.style.display=\'none\'">';
                        photoBox.style.display = '';
                    } else {
                        photoBox.innerHTML = '';
                        photoBox.style.display = 'none';
                    }
                }

                // inch <-> CM auto conversion (same behaviour as /shipping-master edit form).
                R2S_EDIT_FIELDS.forEach(function (f) {
                    if (f.source !== 'dims' || !f.pair) return;
                    const src = document.getElementById('r2s-edit-' + f.key);
                    const dst = document.getElementById('r2s-edit-' + f.pair);
                    if (!src || !dst) return;
                    src.addEventListener('input', function () {
                        const n = parseFloat(src.value);
                        dst.value = Number.isFinite(n) && n !== 0 ? (n * f.toPair).toFixed(2) : '';
                    });
                });
            }

            function openR2sRowEditModal(anchorTr) {
                if (!modalEl || !anchorTr) return;
                rowEditState.anchorRow = anchorTr;
                const targets = getBulkTargetRows(anchorTr);
                rowEditState.pendingTargets = null;
                rowEditState.targetRows = targets;
                const baselineTr = targets.indexOf(anchorTr) !== -1 ? anchorTr : targets[0];
                const baseline = readR2sRowData(baselineTr);
                const isBulk = targets.length > 1;

                if (isBulk) {
                    if (skuEl) skuEl.innerHTML = '<span class="badge bg-warning text-dark">' + targets.length + ' rows selected</span>';
                    if (subEl) subEl.textContent = 'Changes apply to all ' + targets.length + ' selected rows. Only fields you change from the baseline row are overwritten on every row.';
                } else {
                    if (skuEl) skuEl.textContent = baseline.sku || '';
                    if (subEl) subEl.textContent = baseline.parent ? (baseline.sku + ' · ' + baseline.parent) : (baseline.sku || '');
                }
                if (statusEl) statusEl.innerHTML = '';
                baseline.isBulk = isBulk;
                renderEditForm(baseline);
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            }

            window.r2sOpenRowEditModal = openR2sRowEditModal;

            if (tableEl) {
                tableEl.addEventListener('mousedown', function (e) {
                    const btn = e.target.closest('.r2s-row-edit-btn');
                    if (!btn) return;
                    e.stopPropagation();
                    const tr = btn.closest('tr.stage-row');
                    rowEditState.pendingTargets = dedupeR2sRows([
                        ...getCheckedRowsForEdit(),
                        ...(tr ? [tr] : [])
                    ]);
                }, true);
            }

            if (saveBtn && modalEl) {
                saveBtn.addEventListener('click', async function () {
                    const anchorRow = rowEditState.anchorRow;
                    if (!anchorRow) return;
                    const targets = (rowEditState.targetRows && rowEditState.targetRows.length) ? rowEditState.targetRows : [anchorRow];
                    const baselineTr = targets.indexOf(anchorRow) !== -1 ? anchorRow : targets[0];
                    const baseline = readR2sRowData(baselineTr);
                    const btn = this;
                    const origHtml = btn.innerHTML;
                    const changes = [];

                    document.querySelectorAll('#r2sRowEditForm [data-key]').forEach(function (el) {
                        const key = el.dataset.key;
                        const field = R2S_EDIT_FIELDS.find(function (f) { return f.key === key; });
                        if (!field || field.readonly) return;
                        const newVal = String(el.value != null ? el.value : '').trim();
                        const oldVal = String(baseline[key] != null ? baseline[key] : '').trim();
                        if (newVal === oldVal) return;
                        changes.push({
                            key: key,
                            column: field.column || key,
                            source: field.source,
                            newVal: newVal
                        });
                    });

                    if (!changes.length) {
                        if (statusEl) statusEl.innerHTML = '<span class="text-muted">No changes to save.</span>';
                        else bootstrap.Modal.getInstance(modalEl)?.hide();
                        return;
                    }

                    btn.disabled = true;
                    if (statusEl) statusEl.innerHTML = '<span class="text-muted">Saving ' + changes.length + ' field(s) to ' + targets.length + ' row(s)…</span>';

                    const errors = [];
                    let okRows = 0;

                    for (let t = 0; t < targets.length; t++) {
                        const row = targets[t];
                        const sku = rowSku(row);
                        if (!sku) continue;
                        let rowOk = true;
                        let dimsSaved = false;

                        for (let c = 0; c < changes.length; c++) {
                            const ch = changes[c];
                            try {
                                if (ch.source === 'dims') {
                                    // All L/W/H (inch + CM) changes for this row go in ONE product-master save.
                                    if (dimsSaved) continue;
                                    dimsSaved = true;
                                    const pmId = parseInt(row.getAttribute('data-pm-id') || '', 10);
                                    if (!Number.isFinite(pmId) || pmId <= 0) {
                                        rowOk = false;
                                        errors.push(sku + ' · dimensions: SKU not found in product master');
                                        continue;
                                    }
                                    const dimPayload = { product_id: pmId, sku: sku };
                                    changes.forEach(function (d) {
                                        if (d.source !== 'dims') return;
                                        const n = d.newVal === '' ? null : parseFloat(d.newVal);
                                        dimPayload[d.column] = (n === null || !Number.isFinite(n)) ? null : n;
                                    });
                                    const dimRes = await fetch('/dim-wt-master/update', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        },
                                        body: JSON.stringify(dimPayload)
                                    });
                                    const dimData = await dimRes.json().catch(function () { return {}; });
                                    if (!dimRes.ok || dimData.success === false) {
                                        rowOk = false;
                                        errors.push(sku + ' · dimensions: ' + (dimData.message || 'failed'));
                                    } else {
                                        changes.forEach(function (d) {
                                            if (d.source !== 'dims') return;
                                            row.setAttribute('data-' + d.key.replace(/_/g, '-'), d.newVal);
                                        });
                                    }
                                } else if (ch.source === 'r2s') {
                                    let sendVal = ch.newVal;
                                    if ((ch.column === 'rec_qty' || ch.column === 'qty') && sendVal !== '' && !isNaN(Number(sendVal))) {
                                        sendVal = parseInt(sendVal, 10);
                                    }
                                    const res = await inlineUpdateAsync(sku, ch.column, sendVal);
                                    if (!res.success) {
                                        rowOk = false;
                                        errors.push(sku + ' · ' + ch.key + ': ' + (res.message || 'failed'));
                                    } else {
                                        syncDomAfterR2sField(row, ch.column, (ch.column === 'rec_qty' || ch.column === 'qty') ? String(sendVal) : ch.newVal);
                                    }
                                } else if (ch.source === 'forecast') {
                                    const stageSel = row.querySelector('.editable-select-stage');
                                    const parent = stageSel ? (stageSel.getAttribute('data-parent') || '') : '';
                                    if (ch.column === 'Stage') {
                                        const qtyInput = row.querySelector('td[data-column="4"] input');
                                        const orderQty = qtyInput ? parseFloat(qtyInput.value) : 0;
                                        if (!orderQty || orderQty === 0) {
                                            rowOk = false;
                                            errors.push(sku + ': Order Qty cannot be empty or zero for Stage.');
                                            continue;
                                        }
                                    }
                                    const res = await updateForecastFieldAsync({
                                        sku: sku,
                                        parent: parent,
                                        column: ch.column,
                                        value: ch.newVal
                                    });
                                    if (!res.success) {
                                        rowOk = false;
                                        errors.push(sku + ' · ' + ch.key + ': ' + (res.message || 'forecast update failed'));
                                    } else {
                                        if (ch.column === 'Stage') syncDomAfterForecastStage(row, ch.newVal);
                                        if (ch.column === 'NR') syncDomAfterForecastNr(row, ch.newVal);
                                    }
                                }
                            } catch (err) {
                                rowOk = false;
                                errors.push(sku + ' · ' + ch.key + ': network error');
                            }
                        }
                        if (rowOk) okRows++;
                    }

                    btn.disabled = false;
                    btn.innerHTML = origHtml;

                    if (errors.length) {
                        const lines = ['Updated ' + okRows + ' row(s). Errors:'].concat(errors.slice(0, 12).map(function (e) { return '• ' + e; }));
                        if (errors.length > 12) lines.push('…');
                        if (statusEl) statusEl.innerHTML = '<span class="text-warning">' + lines.join('<br>') + '</span>';
                    } else {
                        if (statusEl) statusEl.innerHTML = '<span class="text-success">Saved ' + changes.length + ' field(s) on ' + targets.length + ' row(s).</span>';
                        setTimeout(function () {
                            bootstrap.Modal.getInstance(modalEl)?.hide();
                            document.querySelectorAll('#readyToShipTable tbody .r2s-row-checkbox:checked').forEach(function (cb) { cb.checked = false; });
                            if (typeof window.r2sRefreshSelectionUi === 'function') {
                                window.r2sRefreshSelectionUi();
                            }
                        }, 450);
                    }
                    if (typeof window.filterByR2SStage === 'function') {
                        window.filterByR2SStage();
                    }
                });
            }
        })();

        document.documentElement.setAttribute("data-sidenav-size", "condensed");

        const r2sTbody = document.querySelector('#readyToShipTable tbody');
        if (r2sTbody) {
            let r2sHoverMoveRaf = false;
            let r2sHoverClientX = 0;
            let r2sHoverClientY = 0;
            r2sTbody.addEventListener('mouseover', function (e) {
                const img = e.target.closest('.hover-img');
                if (!img || !r2sTbody.contains(img)) return;
                const src = img.dataset.src || img.getAttribute('src');
                if (src) r2sImagePreviewPopup.src = src;
                r2sImagePreviewPopup.style.display = 'block';
            });
            r2sTbody.addEventListener('mousemove', function (e) {
                if (r2sImagePreviewPopup.style.display !== 'block') return;
                r2sHoverClientX = e.clientX;
                r2sHoverClientY = e.clientY;
                if (r2sHoverMoveRaf) return;
                r2sHoverMoveRaf = true;
                requestAnimationFrame(function () {
                    r2sHoverMoveRaf = false;
                    r2sImagePreviewPopup.style.top = (r2sHoverClientY + 20) + 'px';
                    r2sImagePreviewPopup.style.left = (r2sHoverClientX + 20) + 'px';
                });
            });
            r2sTbody.addEventListener('mouseout', function (e) {
                const img = e.target.closest('.hover-img');
                if (!img || !r2sTbody.contains(img)) return;
                const rel = e.relatedTarget;
                if (rel && img.contains(rel)) return;
                r2sImagePreviewPopup.style.display = 'none';
            });
        }

        const r2sTable = document.getElementById('readyToShipTable');
        if (r2sTable) {
            r2sTable.addEventListener('click', function (e) {
                const btn = e.target.closest('.r2s-copy-cell');
                if (!btn || !r2sTable.contains(btn)) return;
                e.preventDefault();
                e.stopPropagation();
                const text = (btn.getAttribute('data-copy') || '').trim();
                if (!text) return;
                function fallbackCopy(str) {
                    const ta = document.createElement('textarea');
                    ta.value = str;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.left = '-9999px';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); } catch (err) { /* ignore */ }
                    document.body.removeChild(ta);
                }
                const done = function () {
                    const orig = btn.getAttribute('title') || 'Copy';
                    btn.setAttribute('title', 'Copied!');
                    setTimeout(function () { btn.setAttribute('title', orig); }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(function () {
                        fallbackCopy(text);
                        done();
                    });
                } else {
                    fallbackCopy(text);
                    done();
                }
            });
        }

        // Column resizing functionality
        const resizers = document.querySelectorAll('.resizer');
        resizers.forEach(resizer => resizer.addEventListener('mousedown', initResize));

        // Restore column widths from localStorage
        restoreColumnWidths();

        function saveColumnWidths() {
            const widths = {};
            document.querySelectorAll('.wide-table thead th').forEach(th => {
                const col = th.getAttribute('data-column');
                widths[col] = th.offsetWidth;
            });
            localStorage.setItem('columnWidths_readyToShip', JSON.stringify(widths));
        }

        function restoreColumnWidths() {
            const widths = JSON.parse(localStorage.getItem('columnWidths_readyToShip') || '{}');
            Object.keys(widths).forEach(columnIndex => {
                const th = document.querySelector(`.wide-table thead th[data-column="${columnIndex}"]`);
                if (th) {
                    th.style.width = th.style.minWidth = th.style.maxWidth = widths[columnIndex] + 'px';
                }
            });
        }

        // Simple header sort (click column header to sort)
        function setupHeaderSorting() {
            const table = document.querySelector('table.wide-table');
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;

            const numericColumns = new Set(['4', '18', '19', '20', '24', '25']); // qty, rate, cbm, rec qty, amount, cp

            table.querySelectorAll('thead th[data-column]').forEach(th => {
                th.style.cursor = 'pointer';
                th.addEventListener('click', function (e) {
                    if (e.target.classList.contains('resizer')) return;
                    // Don't sort when focusing/typing column search inputs
                    if (e.target.matches && (e.target.matches('input') || e.target.matches('select') || e.target.matches('label'))) return;
                    if (e.target.id === 'selectAllCheckbox' || (e.target.closest && e.target.closest('#selectAllCheckbox'))) return;

                    const col = this.getAttribute('data-column');
                    if (!col || col === '0') return;

                    const currentDir = this.dataset.sortDir === 'asc' ? 'asc' : (this.dataset.sortDir === 'desc' ? 'desc' : null);
                    const nextDir = currentDir === 'asc' ? 'desc' : 'asc';
                    this.dataset.sortDir = nextDir;

                    const rows = Array.from(tbody.querySelectorAll('tr.stage-row'));

                    rows.sort((a, b) => {
                        const aCell = a.querySelector(`td[data-column="${col}"]`);
                        const bCell = b.querySelector(`td[data-column="${col}"]`);
                        const copyTextEl = (cell) => (cell && (col === '2' || col === '3')) ? cell.querySelector('.r2s-cell-copy-text') : null;
                        const aText = aCell ? (copyTextEl(aCell) ? copyTextEl(aCell).textContent.trim() : aCell.textContent.trim()) : '';
                        const bText = bCell ? (copyTextEl(bCell) ? copyTextEl(bCell).textContent.trim() : bCell.textContent.trim()) : '';

                        let cmp = 0;
                        if (numericColumns.has(col)) {
                            const aNum = parseFloat(aText.replace(/,/g, '')) || 0;
                            const bNum = parseFloat(bText.replace(/,/g, '')) || 0;
                            cmp = aNum - bNum;
                        } else {
                            cmp = aText.localeCompare(bText, undefined, { sensitivity: 'base' });
                        }

                        return nextDir === 'asc' ? cmp : -cmp;
                    });

                    // Re-append rows in new order
                    rows.forEach(row => tbody.appendChild(row));

                    // Reapply existing filters after sort (R2S + zone)
                    if (typeof filterByR2SStage === 'function') {
                        filterByR2SStage();
                    }
                });
            });
        }

        function initResize(e) {
            e.preventDefault();
            const th = e.target.parentElement;
            const startX = e.clientX;
            const startWidth = th.offsetWidth;

            e.target.classList.add('resizing');
            th.style.width = th.style.minWidth = th.style.maxWidth = startWidth + 'px';

            const resize = (e) => {
                const newWidth = startWidth + e.clientX - startX;
                if (newWidth > 80) {
                    th.style.width = th.style.minWidth = th.style.maxWidth = newWidth + 'px';
                }
            };

            const stopResize = () => {
                document.removeEventListener('mousemove', resize);
                document.removeEventListener('mouseup', stopResize);
                e.target.classList.remove('resizing');
                saveColumnWidths();
            };

            document.addEventListener('mousemove', resize);
            document.addEventListener('mouseup', stopResize);
        }

        setupHeaderSorting();

        // Column visibility functionality
        const showAllBtn = document.getElementById('showAllColumns');
        const dropdownBtn = document.getElementById('columnDropdownBtn');
        const dropdownContent = document.getElementById('columnDropdownContent');
        const ths = document.querySelectorAll('.wide-table thead th');

        // Capitalize column names and create checkboxes (4 groups: basic / GRP1 / GRP2 / Others)
        if (!dropdownContent || !dropdownBtn) {
            console.warn('[ReadyToShip] Column dropdown elements missing; skipping column visibility UI.');
        } else {
        const R2S_COL_GROUP_KEYS = ['basic', 'grp1', 'grp2', 'others'];
        const R2S_COL_GROUP_LABELS = { basic: 'basic', grp1: 'GRP1', grp2: 'GRP2', others: 'Others' };
        // data-column values
        const R2S_COL_GROUPS = {
            basic: ['27', '26', '1', '29', '3', '21', '0'],
            grp1: ['4', '20', '19', '25', '24'],
            grp2: ['15', '10', '13'],
            others: [],
        };
        function r2sClassifyColumn(colKey) {
            for (let i = 0; i < R2S_COL_GROUP_KEYS.length; i++) {
                const key = R2S_COL_GROUP_KEYS[i];
                if (key === 'others') continue;
                if ((R2S_COL_GROUPS[key] || []).indexOf(String(colKey)) !== -1) return key;
            }
            return 'others';
        }
        function syncR2sGroupHeader(groupEl) {
            if (!groupEl) return;
            const headerCb = groupEl.querySelector('.r2s-col-vis-group-toggle');
            const itemCbs = groupEl.querySelectorAll('.column-checkbox');
            if (!headerCb) return;
            if (!itemCbs.length) {
                headerCb.checked = false;
                headerCb.indeterminate = false;
                headerCb.disabled = true;
                return;
            }
            headerCb.disabled = false;
            let checked = 0;
            itemCbs.forEach(function (cb) { if (cb.checked) checked++; });
            headerCb.checked = checked === itemCbs.length;
            headerCb.indeterminate = checked > 0 && checked < itemCbs.length;
        }
        function applyR2sColumnVisibility(checkbox) {
            const columnIndex = checkbox.getAttribute('data-column');
            const th = document.querySelector(`.wide-table thead th[data-column="${columnIndex}"]`);
            if (!th) return;
            const label = document.querySelector(`label[for="column-${columnIndex}"]`);
            const colName = capitalizeWords((th.textContent || '').trim());
            let hidden = getHiddenColumns();
            document.querySelectorAll(`[data-column="${columnIndex}"]`).forEach(cell => {
                cell.style.display = checkbox.checked ? '' : 'none';
            });
            if (checkbox.checked) {
                hidden = hidden.filter(c => c !== columnIndex);
                if (label) label.innerHTML = `${colName} <i class="mdi mdi-eye text-primary"></i>`;
            } else {
                if (!hidden.includes(columnIndex)) hidden.push(columnIndex);
                if (label) label.innerHTML = `${colName} <i class="mdi mdi-eye-off text-muted"></i>`;
            }
            saveHiddenColumns(hidden);
        }

        dropdownContent.innerHTML = '';
        const head = document.createElement('div');
        head.className = 'd-flex justify-content-between align-items-center mb-2 pb-2 border-bottom';
        head.innerHTML = '<span class="fw-semibold small">Toggle columns</span><button type="button" class="btn btn-sm btn-link p-0 small" id="r2s-columns-all">Show all</button>';
        dropdownContent.appendChild(head);
        const groupsWrap = document.createElement('div');
        groupsWrap.className = 'r2s-col-vis-groups';
        const lists = {};
        const groupEls = {};
        R2S_COL_GROUP_KEYS.forEach(function (cat) {
            const group = document.createElement('div');
            group.className = 'r2s-col-vis-group';
            group.dataset.category = cat;
            group.innerHTML =
                '<label class="r2s-col-vis-group-title">' +
                    '<input type="checkbox" class="r2s-col-vis-group-toggle" data-group="' + cat + '" title="Select / deselect all in ' + R2S_COL_GROUP_LABELS[cat] + '">' +
                    R2S_COL_GROUP_LABELS[cat] +
                '</label>';
            const list = document.createElement('div');
            list.className = 'r2s-col-vis-group-list';
            group.appendChild(list);
            groupsWrap.appendChild(group);
            lists[cat] = list;
            groupEls[cat] = group;
        });
        dropdownContent.appendChild(groupsWrap);

        const hiddenColumns = getHiddenColumns();
        ths.forEach((th) => {
            const colIndex = th.getAttribute('data-column');
            if (!colIndex) return;
            // Skip select-all checkbox column and Edit from picker (keep always available)
            if (colIndex === '0' || colIndex === '28') return;
            const colName = capitalizeWords((th.textContent || '').trim());
            if (!colName) return;
            const cat = r2sClassifyColumn(colIndex);
            const item = document.createElement('div');
            item.className = 'column-checkbox-item';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = `column-${colIndex}`;
            checkbox.className = 'column-checkbox';
            checkbox.setAttribute('data-column', colIndex);
            checkbox.setAttribute('data-group', cat);
            checkbox.checked = !hiddenColumns.includes(colIndex);
            const label = document.createElement('label');
            label.htmlFor = `column-${colIndex}`;
            label.innerHTML = `${colName} <i class="mdi mdi-eye${checkbox.checked ? ' text-primary' : '-off text-muted'}"></i>`;
            item.appendChild(checkbox);
            item.appendChild(label);
            lists[cat].appendChild(item);
            document.querySelectorAll(`[data-column="${colIndex}"]`).forEach(cell => {
                cell.style.display = checkbox.checked ? '' : 'none';
            });
        });
        R2S_COL_GROUP_KEYS.forEach(function (cat) { syncR2sGroupHeader(groupEls[cat]); });

        dropdownBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdownContent.classList.toggle('show');
        });
        window.addEventListener('click', (e) => {
            if (!e.target.closest('.column-dropdown') && !dropdownContent.contains(e.target)) {
                dropdownContent.classList.remove('show');
            }
        });
        dropdownContent.addEventListener('change', function (e) {
            const t = e.target;
            if (t.classList.contains('r2s-col-vis-group-toggle')) {
                const group = t.dataset.group;
                const groupEl = groupEls[group];
                (groupEl ? groupEl.querySelectorAll('.column-checkbox') : []).forEach(function (cb) {
                    cb.checked = t.checked;
                    applyR2sColumnVisibility(cb);
                });
                t.indeterminate = false;
                return;
            }
            if (!t.classList.contains('column-checkbox')) return;
            applyR2sColumnVisibility(t);
            if (t.dataset.group) syncR2sGroupHeader(groupEls[t.dataset.group]);
        });
        document.getElementById('r2s-columns-all')?.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            showAllColumns();
            R2S_COL_GROUP_KEYS.forEach(function (cat) { syncR2sGroupHeader(groupEls[cat]); });
        });

        } // end column dropdown else

        // Show all columns functionality (button optional — was missing and broke all later script)
        if (showAllBtn) {
            showAllBtn.addEventListener('click', showAllColumns);
        }

        function showAllColumns() {
            document.querySelectorAll('.column-checkbox').forEach(checkbox => {
                checkbox.checked = true;
                const columnIndex = checkbox.getAttribute('data-column');
                const th = document.querySelector(`.wide-table thead th[data-column="${columnIndex}"]`);
                if (!th) return;
                const label = document.querySelector(`label[for="column-${columnIndex}"]`);
                document.querySelectorAll(`[data-column="${columnIndex}"]`).forEach(cell => {
                    cell.style.display = '';
                });
                label.innerHTML = `${th.childNodes[0].nodeValue.trim()} <i class="mdi mdi-eye text-primary"></i>`;
            });
            saveHiddenColumns([]);
        }

        // Reusable AJAX call for forecast data updates
        function updateForecastField(data, onSuccess = () => {}, onFail = () => {}) {
            fetch('/update-forecast-data', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(data)
            })
            .then(res => res.json())
            .then(res => {
                if (res.success) {
                    onSuccess();
                } else {
                    onFail();
                }
            })
            .catch(err => {
                console.error('AJAX failed:', err);
                alert('Error saving data.');
                onFail();
            });
        }

        // Reusable AJAX call for updating forecast_analysis table
        function updateForecastField(data, onSuccess = () => {}, onFail = () => {}) {
            fetch('/update-forecast-data', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(res => res.json())
            .then(result => {
                if (result.success) {
                    console.log('Saved:', result.message);
                    onSuccess();
                } else {
                    console.warn('Not saved:', result.message);
                    onFail();
                }
            })
            .catch(err => {
                console.error('AJAX failed:', err);
                alert('Error saving data.');
                onFail();
            });
        }

        function r2sStageMarkerRefresh(selectEl, rawValue) {
            const wrap = selectEl.closest('.stage-dot-cell');
            if (!wrap) return;
            const v = String(rawValue ?? '').trim().toLowerCase();
            const tips = {
                '': 'Select stage',
                appr_req: 'Appr Req — Approval',
                mip: 'MIP',
                r2s: 'R2S — Ready to ship',
                transit: 'Transit',
                to_order_analysis: 'Order',
                all_good: 'All Good'
            };
            const tip = tips[v] || 'Select stage';
            wrap.setAttribute('title', tip);
            selectEl.setAttribute('aria-label', tip);
            const host = wrap.querySelector('.r2s-stage-marker-host');
            if (!host) return;
            let dotColor = '#94a3b8';
            if (v === 'appr_req') dotColor = '#facc15';
            else if (v === 'mip') dotColor = '#2563eb';
            else if (v === 'to_order_analysis') dotColor = '#c2410c';
            else if (v === 'r2s') dotColor = '#16a34a';
            else if (v === 'all_good') dotColor = '#22c55e';
            if (v === 'transit') {
                host.innerHTML = '<i class="fas fa-truck stage-transit-icon" aria-hidden="true"></i>';
            } else {
                host.innerHTML = '<span class="stage-status-dot" style="background-color:' + dotColor + ';" aria-hidden="true"></span>';
            }
        }
        window.r2sStageMarkerRefresh = r2sStageMarkerRefresh;

        // Stage Update Handler (Forecast Analysis–style dot / truck + overlay select)
        function setupStageUpdate() {
            document.querySelectorAll('.editable-select-stage').forEach(function(select) {
                select.addEventListener('change', function() {
                    const sel = this;
                    const sku = sel.dataset.sku;
                    const parent = sel.dataset.parent;
                    const value = sel.value.trim();
                    const previousPersisted = (sel.getAttribute('data-initial-stage') || '').trim().toLowerCase();

                    const row = sel.closest('tr');
                    const qtyInput = row ? row.querySelector('td[data-column="4"] input') : null;
                    const orderQty = qtyInput ? parseFloat(qtyInput.value) : 0;

                    if (!orderQty || orderQty === 0) {
                        alert('Order Qty cannot be empty or zero.');
                        sel.value = previousPersisted;
                        r2sStageMarkerRefresh(sel, previousPersisted);
                        return;
                    }

                    r2sStageMarkerRefresh(sel, value);

                    updateForecastField({
                        sku: sku,
                        parent: parent,
                        column: 'Stage',
                        value: value
                    }, function() {
                        sel.setAttribute('data-initial-stage', value);
                        if (row) row.setAttribute('data-stage', value);
                        if (typeof window.filterByR2SStage === 'function') {
                            window.filterByR2SStage();
                        }
                    }, function() {
                        alert('Failed to save Stage.');
                        sel.value = previousPersisted;
                        r2sStageMarkerRefresh(sel, previousPersisted);
                    });
                });
            });
        }

        // NRP Update Handler
        function setupNRPUpdate() {
            document.querySelectorAll('.editable-select-nrp').forEach(function(select) {
                select.addEventListener('change', function() {
                    const sku = this.dataset.sku;
                    const parent = this.dataset.parent;
                    const value = this.value.trim();
                    const row = this.closest('tr');

                    // Update background color immediately
                    let bgColor = '#ffffff';
                    let textColor = '#000000';
                    if (value === 'NR') {
                        bgColor = '#dc3545';
                        textColor = '#ffffff';
                    } else if (value === 'REQ') {
                        bgColor = '#28a745';
                        textColor = '#000000';
                    } else if (value === 'LATER') {
                        bgColor = '#ffc107';
                        textColor = '#000000';
                    }
                    this.style.backgroundColor = bgColor;
                    this.style.color = textColor;

                    updateForecastField({
                        sku: sku,
                        parent: parent,
                        column: 'NR',
                        value: value
                    }, function() {
                        // Success - update the select value to ensure it matches saved value
                        this.value = value;
                        // Color already updated
                        
                        if (typeof filterByR2SStage === 'function') {
                            filterByR2SStage();
                        }
                    }, function() {
                        alert('Failed to save NRP.');
                        // Revert color and value
                        this.style.backgroundColor = '#fff';
                        this.style.color = '#000';
                        // Reload page to get correct value from database
                        location.reload();
                    });
                });
            });
        }

        // R2S + zone toolbar + supplier nav lock (dropdown / play)
        function r2sIsVisibleRow(row) {
            return !!(row && row.style.display !== 'none');
        }

        function r2sTableRowCheckboxEls() {
            const t = document.getElementById('readyToShipTable');
            return t ? Array.from(t.querySelectorAll('tbody .r2s-row-checkbox')) : [];
        }

        function r2sVisibleRowCheckboxEls() {
            return r2sTableRowCheckboxEls().filter(function (cb) {
                return r2sIsVisibleRow(cb.closest('tr'));
            });
        }

        function updateR2sRowCount(count) {
            const el = document.getElementById('r2s-row-count');
            if (!el) return;
            const n = typeof count === 'number' ? count : r2sVisibleRowCheckboxEls().length;
            el.textContent = n === 1 ? 'Showing 1 row' : 'Showing ' + n + ' rows';
        }

        function pruneR2sSelectionToVisible() {
            r2sTableRowCheckboxEls().forEach(function (cb) {
                const row = cb.closest('tr');
                if (row && !r2sIsVisibleRow(row) && cb.checked) {
                    cb.checked = false;
                }
            });
            if (typeof updateButtonVisibility === 'function') updateButtonVisibility();
            if (typeof updateSelectAllState === 'function') updateSelectAllState();
        }

        function r2sNormalizeFilterText(value) {
            return String(value != null ? value : '').toLowerCase().replace(/\s+/g, ' ').trim();
        }

        function filterByR2SStage() {
            const table = document.getElementById('readyToShipTable');
            const zoneFilter = document.getElementById('zoneFilter');
            const rawZone = zoneFilter ? zoneFilter.value.trim() : '';
            const selectedZone = rawZone.toLowerCase();
            const skuFilterInput = document.getElementById('r2sToolbarSkuFilter');
            const supFilterInput = document.getElementById('r2sToolbarSupplierFilter');
            const skuNeedle = r2sNormalizeFilterText(skuFilterInput ? skuFilterInput.value : '');
            const supNeedle = r2sNormalizeFilterText(supFilterInput ? supFilterInput.value : '');
            const rows = table
                ? table.querySelectorAll('tbody tr.stage-row')
                : document.querySelectorAll('.wide-table tbody tr.stage-row');
            const visibleRows = [];

            rows.forEach(row => {
                const rowStageAttr = row.getAttribute('data-stage')
                    ? row.getAttribute('data-stage').toLowerCase().trim()
                    : '';
                const stageSelect = row.querySelector('.editable-select-stage');
                const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
                const rowStage = rowStageSelect || rowStageAttr;
                const isR2S = rowStage === 'r2s';

                const zoneSelect = row.querySelector('select[data-column="zone_x"]');
                const rowZoneRaw = zoneSelect ? zoneSelect.value.trim() : '';
                const rowZone = rowZoneRaw.toLowerCase();
                const zoneMatch = !selectedZone || rowZone === selectedZone;

                if (!isR2S) {
                    row.style.display = 'none';
                    return;
                }
                const navLock = window.r2sSupplierNavLock;
                if (navLock === 'unassigned') {
                    const sn = typeof window.r2sRowAssignedSupplier === 'function' ? window.r2sRowAssignedSupplier(row) : '';
                    if (sn && sn !== 'supplier') {
                        row.style.display = 'none';
                        return;
                    }
                } else if (navLock && typeof navLock === 'string') {
                    const sn = typeof window.r2sRowAssignedSupplier === 'function' ? window.r2sRowAssignedSupplier(row) : '';
                    if (sn.toLowerCase() !== navLock.toLowerCase()) {
                        row.style.display = 'none';
                        return;
                    }
                }
                if (!zoneMatch) {
                    row.style.display = 'none';
                    return;
                }

                let skuMatch = true;
                if (skuNeedle) {
                    const cb = row.querySelector('.r2s-row-checkbox');
                    const skuFromRow = row.getAttribute('data-sku') || '';
                    const skuFromCb = cb ? String(cb.getAttribute('data-sku') || '') : '';
                    const skuTd = row.querySelector('td[data-column="3"]');
                    const skuSpanEl = skuTd ? skuTd.querySelector('.r2s-cell-copy-text') : null;
                    const skuFromTd = skuSpanEl
                        ? skuSpanEl.textContent
                        : (skuTd ? skuTd.textContent : '');
                    const skuHaystack = r2sNormalizeFilterText(skuFromRow || skuFromCb || skuFromTd);
                    skuMatch = skuHaystack.includes(skuNeedle);
                }
                let supMatch = true;
                if (supNeedle) {
                    const supSpan = row.querySelector('td[data-column="1"] .forecast-supplier-name');
                    const supText = r2sNormalizeFilterText(supSpan ? supSpan.textContent : '');
                    supMatch = supText.includes(supNeedle);
                }
                if (!skuMatch || !supMatch) {
                    row.style.display = 'none';
                    return;
                }

                row.style.display = '';
                visibleRows.push(row);
            });

            // updateZoneCbmBadges() must run before calculateSupplierTotals()
            // because the supplier-totals helper now reads the rendered badge
            // values to keep the Total CBM pill in sync with the 3 badges.
            if (typeof updateZoneCbmBadges === 'function') {
                updateZoneCbmBadges();
            }
            calculateSupplierTotals(visibleRows);
            if (typeof updateFollowSupplierCount === 'function') {
                updateFollowSupplierCount();
            }
            pruneR2sSelectionToVisible();
            updateR2sRowCount(visibleRows.length);
        }

        window.filterByR2SStage = filterByR2SStage;

        // Initialize stage handlers
        setupStageUpdate();
        setupNRPUpdate();
        // Filter to show only R2S stage on page load
        filterByR2SStage();

        // Save data on input change
        document.querySelectorAll('.auto-save').forEach(input => {
            input.addEventListener('change', function() {
                const { sku, column } = this.dataset;
                const value = this.value;

                if (!sku || !column) return;

                if (column === 'zone_x') {
                    setTimeout(() => {
                        filterByR2SStage();
                    }, 100);
                }

                fetch('/ready-to-ship/inline-update-by-sku', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ sku, column, value })
                })
                .then(res => res.json())
                .then(res => {
                    if (column === 'rec_qty') {
                        const td = this.closest('td.r2s-rec-qty-cell');
                        const disp = td ? td.querySelector('.r2s-rec-qty-display') : null;
                        if (res.success) {
                            const v = String(this.value).trim();
                            this.setAttribute('data-committed', v);
                            if (disp) disp.textContent = v;
                            this.classList.add('d-none');
                            if (disp) disp.classList.remove('d-none');
                        } else {
                            alert('Error: ' + res.message);
                            const committed = this.getAttribute('data-committed') || '';
                            this.value = committed;
                            if (disp) disp.textContent = committed;
                            this.classList.add('d-none');
                            if (disp) disp.classList.remove('d-none');
                        }
                        return;
                    }
                    if (column === 'pay_term') {
                        const td = this.closest('td.r2s-pay-term-cell');
                        const disp = td ? td.querySelector('.r2s-pay-term-display') : null;
                        if (res.success) {
                            const v = String(this.value).trim();
                            this.setAttribute('data-committed', v);
                            if (disp) disp.textContent = v;
                            this.classList.add('d-none');
                            if (disp) disp.classList.remove('d-none');
                        } else {
                            alert('Error: ' + res.message);
                            const committed = this.getAttribute('data-committed') || '';
                            this.value = committed;
                            if (disp) disp.textContent = committed;
                            this.classList.add('d-none');
                            if (disp) disp.classList.remove('d-none');
                        }
                        return;
                    }
                    this.style.border = res.success ? '2px solid green' : '2px solid red';
                    if (!res.success) alert('Error: ' + res.message);
                    setTimeout(() => { this.style.border = ''; }, 1000);
                })
                .catch(() => {
                    if (this.dataset.column === 'rec_qty') {
                        const td = this.closest('td.r2s-rec-qty-cell');
                        const disp = td ? td.querySelector('.r2s-rec-qty-display') : null;
                        const committed = this.getAttribute('data-committed') || '';
                        this.value = committed;
                        if (disp) disp.textContent = committed;
                        this.classList.add('d-none');
                        if (disp) disp.classList.remove('d-none');
                    } else if (this.dataset.column === 'pay_term') {
                        const td = this.closest('td.r2s-pay-term-cell');
                        const disp = td ? td.querySelector('.r2s-pay-term-display') : null;
                        const committed = this.getAttribute('data-committed') || '';
                        this.value = committed;
                        if (disp) disp.textContent = committed;
                        this.classList.add('d-none');
                        if (disp) disp.classList.remove('d-none');
                    } else {
                        this.style.border = '2px solid red';
                    }
                    alert('AJAX error occurred.');
                });
            });
        });

        (function setupR2sRecQtyClickToEdit() {
            const table = document.getElementById('readyToShipTable');
            if (!table) return;

            function closeRecQtyEdit(inp, skipSave) {
                const td = inp.closest('td.r2s-rec-qty-cell');
                if (!td) return;
                const disp = td.querySelector('.r2s-rec-qty-display');
                const committed = (inp.getAttribute('data-committed') || '').trim();
                const cur = String(inp.value).trim();
                if (!skipSave && cur !== committed) {
                    inp.dispatchEvent(new Event('change', { bubbles: true }));
                    return;
                }
                if (disp) disp.textContent = cur || committed;
                inp.classList.add('d-none');
                if (disp) disp.classList.remove('d-none');
            }

            table.addEventListener('click', function (e) {
                const td = e.target.closest('td[data-column="20"]');
                if (!td || !table.contains(td) || !td.classList.contains('r2s-rec-qty-cell')) return;
                if (e.target.closest('a, button')) return;
                const inp = td.querySelector('.r2s-rec-qty-input');
                const disp = td.querySelector('.r2s-rec-qty-display');
                if (!inp || !disp) return;
                if (!inp.classList.contains('d-none')) {
                    return;
                }
                disp.classList.add('d-none');
                inp.classList.remove('d-none');
                inp.focus();
                inp.select();
            });

            table.addEventListener('focusout', function (e) {
                const inp = e.target;
                if (!inp || !inp.classList || !inp.classList.contains('r2s-rec-qty-input')) return;
                if (!table.contains(inp)) return;
                setTimeout(function () {
                    if (document.activeElement === inp) return;
                    closeRecQtyEdit(inp, false);
                }, 0);
            });

            table.addEventListener('keydown', function (e) {
                const inp = e.target;
                if (!inp || !inp.classList || !inp.classList.contains('r2s-rec-qty-input')) return;
                if (e.key === 'Enter') {
                    e.preventDefault();
                    inp.blur();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    const committed = inp.getAttribute('data-committed') || '';
                    inp.value = committed;
                    closeRecQtyEdit(inp, true);
                }
            });
        })();

        (function setupR2sPayTermClickToEdit() {
            const table = document.getElementById('readyToShipTable');
            if (!table) return;

            function closePayTermEdit(sel, skipSave) {
                if (!sel || sel.classList.contains('d-none')) return;
                const td = sel.closest('td.r2s-pay-term-cell');
                if (!td) return;
                const disp = td.querySelector('.r2s-pay-term-display');
                const committed = (sel.getAttribute('data-committed') || '').trim();
                const cur = String(sel.value).trim();
                if (!skipSave && cur !== committed) {
                    sel.dispatchEvent(new Event('change', { bubbles: true }));
                    return;
                }
                if (disp) disp.textContent = cur || committed;
                sel.classList.add('d-none');
                if (disp) disp.classList.remove('d-none');
            }

            table.addEventListener('click', function (e) {
                const td = e.target.closest('td[data-column="10"]');
                if (!td || !table.contains(td) || !td.classList.contains('r2s-pay-term-cell')) return;
                if (e.target.closest('a, button')) return;
                const sel = td.querySelector('.r2s-pay-term-select');
                const disp = td.querySelector('.r2s-pay-term-display');
                if (!sel || !disp) return;
                if (!sel.classList.contains('d-none')) return;
                disp.classList.add('d-none');
                sel.classList.remove('d-none');
                sel.focus();
            });

            table.addEventListener('focusout', function (e) {
                const sel = e.target;
                if (!sel || !sel.classList || !sel.classList.contains('r2s-pay-term-select')) return;
                if (!table.contains(sel)) return;
                setTimeout(function () {
                    if (document.activeElement === sel) return;
                    closePayTermEdit(sel, false);
                }, 0);
            });

            table.addEventListener('keydown', function (e) {
                const sel = e.target;
                if (!sel || !sel.classList || !sel.classList.contains('r2s-pay-term-select')) return;
                if (e.key === 'Escape') {
                    e.preventDefault();
                    sel.value = sel.getAttribute('data-committed') || '';
                    closePayTermEdit(sel, true);
                }
            });
        })();

        // New Photo toggle (red/green dot) using ready_to_ship.photo_mail_send (Yes/No)
        document.querySelectorAll('.new-photo-toggle').forEach(dot => {
            dot.addEventListener('click', function () {
                const sku = this.dataset.sku;
                const column = this.dataset.column || 'photo_mail_send';
                const current = (this.dataset.value || 'No').toLowerCase() === 'yes' ? 'Yes' : 'No';
                const next = current === 'Yes' ? 'No' : 'Yes';

                fetch('/ready-to-ship/inline-update-by-sku', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ sku, column, value: next })
                })
                .then(res => res.json())
                .then(res => {
                    if (!res.success) {
                        alert('Error: ' + res.message);
                        return;
                    }
                    this.dataset.value = next;
                    this.style.backgroundColor = next === 'Yes' ? '#28a745' : '#dc3545';
                })
                .catch(() => {
                    alert('AJAX error occurred.');
                });
            });
        });

        // Packing toggle (red/green dot) using ready_to_ship.packing_list (Yes/No)
        document.querySelectorAll('.packing-toggle').forEach(dot => {
            dot.addEventListener('click', function () {
                const sku = this.dataset.sku;
                const column = this.dataset.column || 'packing_list';
                const current = (this.dataset.value || 'No').toLowerCase() === 'yes' ? 'Yes' : 'No';
                const next = current === 'Yes' ? 'No' : 'Yes';

                fetch('/ready-to-ship/inline-update-by-sku', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ sku, column, value: next })
                })
                .then(res => res.json())
                .then(res => {
                    if (!res.success) {
                        alert('Error: ' + res.message);
                        return;
                    }
                    this.dataset.value = next;
                    this.style.backgroundColor = next === 'Yes' ? '#28a745' : '#dc3545';
                })
                .catch(() => {
                    alert('AJAX error occurred.');
                });
            });
        });

        // Refresh Packing links from Google Sheet CSV (cached server-side; poll picks up sheet edits)
        (function () {
            var pollUrl = @json(route('ready.to.ship.packing.list.links'));
            var intervalMs = 120000;

            function applyPackingListLinks(links) {
                if (!links || typeof links !== 'object') {
                    return;
                }
                document.querySelectorAll('td.r2s-packing-list-cell[data-r2s-sku-norm]').forEach(function (td) {
                    var key = td.getAttribute('data-r2s-sku-norm');
                    if (!key) {
                        return;
                    }
                    var href = links[key] || '';
                    var inner = td.querySelector('.r2s-packing-list-inner');
                    if (!inner) {
                        return;
                    }
                    var a = inner.querySelector('a.r2s-packing-list-link');
                    var dot = inner.querySelector('.packing-toggle');
                    var editBtn = inner.querySelector('.r2s-packing-link-edit');
                    if (href) {
                        if (!a) {
                            a = document.createElement('a');
                            a.className = 'r2s-packing-list-link text-nowrap';
                            a.target = '_blank';
                            a.rel = 'noopener';
                            a.textContent = 'ready-to-ship';
                            a.style.color = '#0d9488';
                            a.style.fontWeight = '600';
                            inner.insertBefore(a, inner.firstChild);
                        }
                        a.setAttribute('href', href);
                        a.classList.remove('d-none');
                        if (dot) {
                            dot.classList.add('d-none');
                        }
                    } else {
                        if (a) {
                            a.classList.add('d-none');
                            a.removeAttribute('href');
                        }
                        if (dot) {
                            dot.classList.remove('d-none');
                        }
                    }
                    if (editBtn) {
                        editBtn.setAttribute('data-current-url', href || '');
                    }
                });
            }

            function poll() {
                fetch(pollUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data && data.success && data.links) {
                            applyPackingListLinks(data.links);
                        }
                    })
                    .catch(function () { /* ignore */ });
            }

            if (pollUrl) {
                setInterval(poll, intervalMs);
            }
        })();

        // Add / edit Packing URL (DB + Google Sheet)
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.r2s-packing-link-edit');
            var tbl = document.getElementById('readyToShipTable');
            if (!btn || !tbl || !tbl.contains(btn)) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            var sku = btn.getAttribute('data-sku');
            var cur = btn.getAttribute('data-current-url') || '';
            var msg = window.prompt('Packing URL (https://...). Leave empty to remove link.', cur);
            if (msg === null) {
                return;
            }
            var v = String(msg).trim();
            fetch('/ready-to-ship/inline-update-by-sku', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ sku: sku, column: 'packing_list_link', value: v })
            })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) {
                        alert('Error: ' + (res.message || 'Save failed'));
                        return;
                    }
                    var td = btn.closest('td.r2s-packing-list-cell');
                    var inner = td ? td.querySelector('.r2s-packing-list-inner') : null;
                    if (!inner) {
                        return;
                    }
                    var a = inner.querySelector('a.r2s-packing-list-link');
                    var dot = inner.querySelector('.packing-toggle');
                    btn.setAttribute('data-current-url', v);
                    if (v) {
                        if (!a) {
                            a = document.createElement('a');
                            a.className = 'r2s-packing-list-link text-nowrap';
                            a.target = '_blank';
                            a.rel = 'noopener';
                            a.textContent = 'ready-to-ship';
                            a.style.color = '#0d9488';
                            a.style.fontWeight = '600';
                            inner.insertBefore(a, inner.firstChild);
                        }
                        a.setAttribute('href', v);
                        a.classList.remove('d-none');
                        if (dot) {
                            dot.classList.add('d-none');
                        }
                    } else {
                        if (a) {
                            a.remove();
                        }
                        if (dot) {
                            dot.classList.remove('d-none');
                        }
                    }
                })
                .catch(function () {
                    alert('AJAX error occurred.');
                });
        });

        // Debug: set true for checkbox/Move alerts + extra console logs
        const R2S_DEBUG_UI = false;
        const r2sLog = function(tag, payload) {
            console.log('%c[ReadyToShip]', 'color:#0d9488;font-weight:bold;', tag, payload !== undefined ? payload : '');
        };

        // Row checkboxes: unique class + #readyToShipTable only (avoids clash with other pages using .row-checkbox)
        const readyToShipTableEl = document.getElementById('readyToShipTable');
        function r2sRowCheckboxEls() {
            return r2sTableRowCheckboxEls();
        }
        function r2sCheckedCount() {
            return r2sVisibleRowCheckboxEls().filter(function(cb) { return cb.checked; }).length;
        }

        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        const deleteBtn = document.getElementById('delete-selected-btn');
        const moveToTransitBtn = document.getElementById('r2s-move-to-transit-btn');
        let r2sSuppressRowCheckboxAlert = false;

        r2sLog('init', {
            tableFound: !!readyToShipTableEl,
            rowCheckboxes: r2sRowCheckboxEls().length,
            moveButtonFound: !!moveToTransitBtn,
            selectAllFound: !!selectAllCheckbox,
        });
        if (R2S_DEBUG_UI && !readyToShipTableEl) {
            alert('[ReadyToShip] Table #readyToShipTable NOT found.');
        }
        if (R2S_DEBUG_UI && !moveToTransitBtn) {
            alert('[ReadyToShip] Move button NOT found (id=r2s-move-to-transit-btn). Check layout.');
        }

        // Select-all handler registered inline near table footer (early bindR2sSelectAllCheckbox)

        // Delegated change: works after sort/reorder; count only inside #readyToShipTable
        if (readyToShipTableEl) {
            readyToShipTableEl.addEventListener('change', function(e) {
                const el = e.target;
                if (!el || !el.classList.contains('r2s-row-checkbox')) return;
                const countScoped = r2sCheckedCount();
                const info = {
                    dataId: el.getAttribute('data-id'),
                    dataSku: el.getAttribute('data-sku'),
                    checked: el.checked,
                    checkedCountThisTable: countScoped,
                    countLegacyGlobal: document.querySelectorAll('.row-checkbox:checked').length,
                };
                r2sLog('ROW checkbox change (r2s-row-checkbox)', info);
                if (R2S_DEBUG_UI && !r2sSuppressRowCheckboxAlert) {
                    alert('[ReadyToShip] Row checkbox\nSKU: ' + (info.dataSku || '—') + '\nID: ' + (info.dataId || '—') + '\nChecked: ' + info.checked + '\nChecked in this table: ' + info.checkedCountThisTable);
                }
                updateButtonVisibility();
                updateSelectAllState();
            });
        }

        function updateSelectAllState() {
            if (typeof window.r2sUpdateSelectAllCheckboxState === 'function') {
                window.r2sUpdateSelectAllCheckboxState();
                return;
            }
            const rows = r2sVisibleRowCheckboxEls();
            if (!selectAllCheckbox) return;
            if (rows.length === 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
                return;
            }
            const allChecked = rows.every(function(cb) { return cb.checked; });
            const someChecked = rows.some(function(cb) { return cb.checked; });
            selectAllCheckbox.checked = allChecked;
            selectAllCheckbox.indeterminate = someChecked && !allChecked;
        }

        function updateButtonVisibility() {
            const anyChecked = r2sCheckedCount() > 0;
            if (deleteBtn) deleteBtn.classList.toggle('d-none', !anyChecked);
        }

        window.r2sRefreshSelectionUi = function () {
            try {
                updateButtonVisibility();
                updateSelectAllState();
            } catch (e) {}
        };

        window.r2sAfterMoveSuccess = function() {
            try {
                updateButtonVisibility();
                updateSelectAllState();
            } catch (e) {}
        };

        window.r2sAfterRowRevertSuccess = function() {
            try {
                updateButtonVisibility();
                updateSelectAllState();
                if (typeof filterByR2SStage === 'function') {
                    filterByR2SStage();
                }
            } catch (e) {}
        };

        // Initialize select all state
        updateSelectAllState();

        // Row edit modal: initialized at start of DOMContentLoaded (setupR2sRowEditHelpersEarly).

        // Revert: click handler registered inline near the button (see toolbar scripts).

        // Helper functions
        function capitalizeWords(str) {
            return str.replace(/\w\S*/g, txt => txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase());
        }

        function saveHiddenColumns(hidden) {
            localStorage.setItem('hiddenColumns_readyToShip', JSON.stringify(hidden));
        }

        function getHiddenColumns() {
            return JSON.parse(localStorage.getItem('hiddenColumns_readyToShip') || '[]');
        }

        setupSupplierSelect();

        // Initialize counts on page load
        setTimeout(() => {
            calculateTotalAmount();
            calculateTotalOrderItems();
            updateFollowSupplierCount();
            updateSupplierCounts();
            updateZoneCbmBadges();
        }, 300);

        function setupSupplierSelect() {
            const selectBox = document.getElementById('customSelectBox');
            const dropdown = document.getElementById('customSelectDropdown');
            if (!selectBox || !dropdown) return;

            const selectedText = document.getElementById('customSelectSelectedText');
            const searchInput = document.getElementById('customSelectSearchInput');
            const optionsContainer = document.getElementById('customSelectOptions');
            const wrapper = document.getElementById('advance-total-wrapper');

            let allOptions = Array.from(optionsContainer.querySelectorAll('.custom-select-option'));

            selectBox.addEventListener('click', function () {
                dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
                selectBox.classList.toggle('active', dropdown.style.display === 'block');
                searchInput.value = '';
                allOptions.forEach(option => option.style.display = '');
                updateSupplierCounts();
                setTimeout(() => searchInput.focus(), 100);
            });

            optionsContainer.addEventListener('click', function (e) {
                if (!e.target.classList.contains('custom-select-option')) return;

                allOptions.forEach(opt => opt.classList.remove('selected', 'bg-primary', 'text-white'));
                e.target.classList.add('selected', 'bg-primary', 'text-white');
                
                const optionText = e.target.textContent.trim();
                const displayText = optionText.replace(/\s*\(\d+\)\s*$/, '');
                selectedText.textContent = displayText;
                dropdown.style.display = 'none';
                selectBox.classList.remove('active');

                const selectedSupplier = optionText.replace(/\s*\(\d+\)\s*$/, '').trim();
                const selectedValue = e.target.getAttribute('data-value');
                const r2sTbl = document.getElementById('readyToShipTable');

                if (!selectedSupplier || selectedSupplier === 'Select supplier' || selectedSupplier === 'All supplier') {
                    if (wrapper) wrapper.style.display = 'none';
                    window.r2sSupplierNavLock = null;
                    if (typeof window.filterByR2SStage === 'function') {
                        window.filterByR2SStage();
                    }
                    calculateTotalAmount();
                    calculateTotalOrderItems();
                    updateFollowSupplierCount();
                    updateZoneCbmBadges();
                    return;
                }

                if (selectedValue === '__all_suppliers__' || selectedSupplier === 'Supplier') {
                    window.r2sSupplierNavLock = 'unassigned';
                } else {
                    window.r2sSupplierNavLock = selectedSupplier;
                }
                if (typeof window.filterByR2SStage === 'function') {
                    window.filterByR2SStage();
                }
                const matchingRows = r2sTbl
                    ? Array.from(r2sTbl.querySelectorAll('tbody tr.stage-row')).filter(function (r) {
                        return r.style.display !== 'none';
                    })
                    : [];

                // Hide advance wrapper when any supplier is selected
                if (wrapper) wrapper.style.display = 'none';
                
                if (selectedValue === '__all_suppliers__' || selectedSupplier === 'Supplier') {
                    calculateTotalAmount();
                    calculateTotalOrderItems();
                    updateFollowSupplierCount();
                    updateZoneCbmBadges();
                    return;
                }

                // Calculate advance and pending for selected supplier
                let totalGroupValue = 0;
                matchingRows.forEach(row => {
                    const qtyCell = row.querySelector('td[data-column="4"]');
                    let qty = 0;
                    if (qtyCell) {
                        const qtyInput = qtyCell.querySelector('input');
                        if (qtyInput) {
                            qty = parseFloat(qtyInput.value) || 0;
                        } else {
                            qty = parseFloat(qtyCell.textContent.trim()) || parseFloat(qtyCell.getAttribute('data-qty')) || 0;
                        }
                    }
                    const rate = parseFloat(row.querySelector('input[data-column="rate"]')?.value || '0') || 0;
                    totalGroupValue += qty * rate;
                });

                let totalAdvance = 0;
                matchingRows.forEach(row => {
                    const input = row.querySelector('input[data-supplier]');
                    if (input && !input.disabled) {
                        totalAdvance += parseFloat(input.value || '0') || 0;
                    }
                });

                let totalPending = 0;
                matchingRows.forEach(row => {
                    const qtyCell = row.querySelector('td[data-column="4"]');
                    let qty = 0;
                    if (qtyCell) {
                        const qtyInput = qtyCell.querySelector('input');
                        if (qtyInput) {
                            qty = parseFloat(qtyInput.value) || 0;
                        } else {
                            qty = parseFloat(qtyCell.textContent.trim()) || parseFloat(qtyCell.getAttribute('data-qty')) || 0;
                        }
                    }
                    const rate = parseFloat(row.querySelector('input[data-column="rate"]')?.value || '0') || 0;
                    const rowTotal = qty * rate;
                    let rowAdvance = 0;
                    if (totalGroupValue > 0 && rowTotal > 0) {
                        rowAdvance = (rowTotal / totalGroupValue) * totalAdvance;
                    }
                    const rowPending = rowTotal - rowAdvance;
                    totalPending += rowPending;
                });

                if (document.getElementById('advance-amount')) {
                    document.getElementById('advance-amount').textContent = totalAdvance.toFixed(2);
                }
                if (document.getElementById('pending-amount')) {
                    document.getElementById('pending-amount').textContent = totalPending.toFixed(2);
                }

                calculateTotalAmount();
                calculateTotalOrderItems();
                updateFollowSupplierCount();
                updateZoneCbmBadges();
            });


            // Search filter
            searchInput.addEventListener('input', function () {
                const search = this.value.trim().toLowerCase();
                allOptions.forEach(option => {
                    option.style.display = option.textContent.toLowerCase().includes(search) ? '' : 'none';
                });
            });

            // Keyboard navigation
            searchInput.addEventListener('keydown', function (e) {
                let visibleOptions = allOptions.filter(opt => opt.style.display !== 'none');
                let selectedIdx = visibleOptions.findIndex(opt => opt.classList.contains('selected'));
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (selectedIdx < visibleOptions.length - 1) {
                        if (selectedIdx >= 0) visibleOptions[selectedIdx].classList.remove('selected', 'bg-primary', 'text-white');
                        visibleOptions[selectedIdx + 1].classList.add('selected', 'bg-primary', 'text-white');
                        visibleOptions[selectedIdx + 1].scrollIntoView({ block: 'nearest' });
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (selectedIdx > 0) {
                        visibleOptions[selectedIdx].classList.remove('selected', 'bg-primary', 'text-white');
                        visibleOptions[selectedIdx - 1].classList.add('selected', 'bg-primary', 'text-white');
                        visibleOptions[selectedIdx - 1].scrollIntoView({ block: 'nearest' });
                    }
                } else if (e.key === 'Enter') {
                    if (selectedIdx >= 0) {
                        visibleOptions[selectedIdx].click();
                    }
                }
            });

            // Close dropdown on outside click
            document.addEventListener('mousedown', function (e) {
                if (!selectBox.contains(e.target) && !dropdown.contains(e.target)) {
                    dropdown.style.display = 'none';
                    selectBox.classList.remove('active');
                }
            });
        }

        // SKU/Supplier/zone toolbar filters: bound inline near inputs + early after filterByR2SStage (above).

        function calculateSupplierTotals(visibleRows) {
            let totalAmount = 0;

            visibleRows.forEach(row => {
                const amountCell = row.querySelector('.total-value');
                const amountValue = parseFloat(String(amountCell?.textContent || '').trim().replace(/,/g, ''));
                if (!isNaN(amountValue)) totalAmount += amountValue;
            });

            const totalAmountEl = document.getElementById('total-amount');
            const totalItemsEl = document.getElementById('total-order-items');
            if (totalAmountEl) totalAmountEl.textContent = '$' + totalAmount.toFixed(0);
            if (totalItemsEl) totalItemsEl.textContent = String(visibleRows.length);

            // Total CBM is always the sum of the three zone badges, regardless
            // of which supplier/rows are visible. Defer to the global helper.
            if (typeof calculateTotalCBM === 'function') {
                calculateTotalCBM();
            }
        }

        // Filter to show only R2S stage on page load
        setTimeout(() => {
            filterByR2SStage();
        }, 100);

    });
</script>
<script>
    // After main script sets window.filterByR2SStage (DOMContentLoaded), re-apply R2S filter
    function filterByR2SStageOnLoad() {
        if (typeof window.filterByR2SStage === 'function') {
            window.filterByR2SStage();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(filterByR2SStageOnLoad, 150);
        });
    } else {
        setTimeout(filterByR2SStageOnLoad, 150);
    }

</script>

<!-- Add MIP-style filters and counts JavaScript -->
<script>
    // Global functions for R2S stage (adapted from MIP page)
    // Total CBM is literally the sum of the three zone badges shown above the
    // grid (GHZ + Ningbo + Tianjin), so the pill can never disagree with the
    // badges. updateZoneCbmBadges() is always called alongside this function,
    // so the badge values are guaranteed to be up to date when we read them.
    function calculateTotalCBM() {
        const badgeSelectors = [
            '.r2s-zone-cbm-badge.r2s-zone-cbm-badge--ghz',
            '.r2s-zone-cbm-badge.r2s-zone-cbm-badge--ningbo',
            '.r2s-zone-cbm-badge.r2s-zone-cbm-badge--tianjin',
        ];
        let totalCBM = 0;
        badgeSelectors.forEach(sel => {
            const badge = document.querySelector(sel);
            if (!badge) return;
            const valueSpan = badge.querySelector('.fw-bold');
            if (!valueSpan) return;
            const value = parseFloat(String(valueSpan.textContent || '').trim().replace(/,/g, ''));
            if (!isNaN(value)) totalCBM += value;
        });
        const totalCbmEl = document.getElementById('total-cbm');
        if (totalCbmEl) totalCbmEl.textContent = totalCBM.toFixed(2);
    }

    function updateZoneCbmBadges() {
        const zoneCbmTotals = {};
        const zoneLabels = ['GHZ', 'Ningbo', 'Tianjin'];
        
        // Initialize all zones to 0
        zoneLabels.forEach(zone => {
            zoneCbmTotals[zone] = 0;
        });

        // Calculate CBM per zone from visible rows only
        document.querySelectorAll('table.wide-table tbody tr').forEach(row => {
            const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
            const stageSelect = row.querySelector('.editable-select-stage');
            const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
            const rowStage = rowStageSelect || rowStageAttr;
            
            if (rowStage !== 'r2s') return;
            if (row.style.display !== "none") {
                // Get zone from Zone column (data-column="26") - it's a select element
                const zoneSelect = row.querySelector('select[data-column="zone_x"]');
                const rowZone = zoneSelect ? zoneSelect.value.trim() : '';
                
                // Get Total CBM from column 19
                const totalCbmCell = row.querySelector('td[data-column="19"]');
                if (totalCbmCell && rowZone) {
                    const totalCbmText = totalCbmCell.textContent.trim();
                    if (totalCbmText !== '' && totalCbmText !== 'N/A') {
                        const value = parseFloat(totalCbmText.replace(/,/g, ''));
                        if (!isNaN(value)) {
                            // Find matching zone (case insensitive)
                            zoneLabels.forEach(zone => {
                                if (zone.toLowerCase() === rowZone.toLowerCase()) {
                                    zoneCbmTotals[zone] += value;
                                }
                            });
                        }
                    }
                }
            }
        });

        // Update badge display
        zoneLabels.forEach(zone => {
            const badgeClass = 'r2s-zone-cbm-badge--' + zone.toLowerCase();
            const badge = document.querySelector('.r2s-zone-cbm-badge.' + badgeClass);
            if (badge) {
                const valueSpan = badge.querySelector('.fw-bold');
                if (valueSpan) {
                    valueSpan.textContent = zoneCbmTotals[zone].toFixed(2);
                }
            }
        });

        // Total CBM pill = sum of the three zone badges (always consistent)
        calculateTotalCBM();
    }

    function calculateTotalAmount() {
        let totalAmount = 0;
        document.querySelectorAll('table.wide-table tbody tr').forEach(row => {
            const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
            const stageSelect = row.querySelector('.editable-select-stage');
            const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
            const rowStage = rowStageSelect || rowStageAttr;
            if (rowStage !== 'r2s') return;
            if (row.style.display !== "none") {
                const td = row.querySelector('.total-value');
                if (td) {
                    const value = parseFloat(td.textContent.trim().replace(/,/g, ''));
                    if (!isNaN(value)) totalAmount += value;
                }
            }
        });
        const totalAmountEl = document.getElementById('total-amount');
        if (totalAmountEl) totalAmountEl.textContent = '$' + totalAmount.toFixed(0);
    }

    function calculateTotalOrderItems() {
        let totalItems = 0;
        document.querySelectorAll('table.wide-table tbody tr').forEach(row => {
            const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
            const stageSelect = row.querySelector('.editable-select-stage');
            const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
            const rowStage = rowStageSelect || rowStageAttr;
            if (rowStage !== 'r2s') return;
            if (row.style.display !== "none") {
                totalItems++;
            }
        });
        const totalItemsEl = document.getElementById('total-order-items');
        if (totalItemsEl) totalItemsEl.textContent = totalItems;
    }

    function updateFollowSupplierCount() {
        const followSupplierSpan = document.getElementById("followSupplierCount");
        if (!followSupplierSpan) return;
        const supplierSet = new Set();
        const allRows = document.querySelectorAll("table.wide-table tbody tr");
        allRows.forEach(row => {
            const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
            const stageSelect = row.querySelector('.editable-select-stage');
            const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
            const rowStage = rowStageSelect || rowStageAttr;
            if (rowStage !== 'r2s') return;
            if (row.style.display === 'none') return;
            const qtyCell = row.querySelector('td[data-column="4"]');
            let qty = 0;
            if (qtyCell) {
                const qtyInput = qtyCell.querySelector('input');
                if (qtyInput) {
                    qty = parseFloat(qtyInput.value) || 0;
                } else {
                    qty = parseFloat(qtyCell.textContent.trim()) || parseFloat(qtyCell.getAttribute('data-qty')) || 0;
                }
            }
            if (qty > 0) {
                const supplierName = typeof window.r2sRowAssignedSupplier === 'function' ? window.r2sRowAssignedSupplier(row) : '';
                if (supplierName && supplierName !== '' && supplierName !== 'supplier') {
                    supplierSet.add(supplierName);
                }
            }
        });
        followSupplierSpan.textContent = supplierSet.size;
    }

    function updateSupplierCounts() {
        const optionsContainer = document.getElementById('customSelectOptions');
        if (!optionsContainer) return;
        const allOptions = Array.from(optionsContainer.querySelectorAll('.custom-select-option'));
        const allRows = document.querySelectorAll('tbody tr');
        const supplierCounts = {};
        allRows.forEach(row => {
            const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
            const stageSelect = row.querySelector('.editable-select-stage');
            const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
            const rowStage = rowStageSelect || rowStageAttr;
            if (rowStage !== 'r2s') return;
            const supplierName = typeof window.r2sRowAssignedSupplier === 'function' ? window.r2sRowAssignedSupplier(row) : '';
            if (supplierName && supplierName !== '' && supplierName !== 'supplier') {
                supplierCounts[supplierName] = (supplierCounts[supplierName] || 0) + 1;
            }
        });
        allOptions.forEach(option => {
            const optionText = option.textContent.trim();
            const supplierName = optionText.replace(/\s*\(\d+\)\s*$/, '');
            if (optionText === 'All supplier' || optionText === 'Supplier' || option.getAttribute('data-value') === '__all_suppliers__') {
                return;
            }
            if (supplierCounts[supplierName] !== undefined) {
                option.textContent = `${supplierName} (${supplierCounts[supplierName]})`;
                option.setAttribute('data-count', supplierCounts[supplierName]);
            } else {
                option.textContent = supplierName;
                option.setAttribute('data-count', '0');
            }
        });
    }

    // Supplier remarks functions
    function getSupplierRemarks(supplier) {
        const remarksKey = `supplier_remarks_r2s_${supplier}`;
        const remarksJson = localStorage.getItem(remarksKey);
        return remarksJson ? JSON.parse(remarksJson) : [];
    }

    function saveSupplierRemark(supplier, remark) {
        if (!supplier || !remark.trim()) {
            alert('Please enter a follow-up note.');
            return;
        }
        const remarksKey = `supplier_remarks_r2s_${supplier}`;
        const remarks = getSupplierRemarks(supplier);
        const newRemark = {
            id: Date.now(),
            text: remark.trim(),
            timestamp: new Date().toLocaleString()
        };
        remarks.unshift(newRemark);
        localStorage.setItem(remarksKey, JSON.stringify(remarks));
        document.getElementById('supplier-remark-input').value = '';
        loadSupplierRemarks(supplier);
        alert('Remark saved successfully!');
    }

    function loadSupplierRemarks(supplier) {
        const remarksList = document.getElementById('remarksList');
        if (!remarksList) return;
        const remarks = getSupplierRemarks(supplier);
        if (remarks.length === 0) {
            remarksList.innerHTML = '<p class="text-muted mb-0">No history yet.</p>';
            return;
        }
        let html = '<div class="list-group">';
        remarks.forEach(remark => {
            html += `
                <div class="list-group-item mb-2" style="border-left: 4px solid #28a745;">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="flex-grow-1">
                            <p class="mb-1">${remark.text}</p>
                            <small class="text-muted">${remark.timestamp}</small>
                        </div>
                        <button class="btn btn-sm btn-outline-danger delete-remark-btn" data-id="${remark.id}" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            `;
        });
        html += '</div>';
        remarksList.innerHTML = html;
        remarksList.querySelectorAll('.delete-remark-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                deleteSupplierRemark(supplier, parseInt(this.getAttribute('data-id')));
            });
        });
    }

    function deleteSupplierRemark(supplier, remarkId) {
        const remarksKey = `supplier_remarks_r2s_${supplier}`;
        const remarks = getSupplierRemarks(supplier);
        const filteredRemarks = remarks.filter(r => r.id !== remarkId);
        localStorage.setItem(remarksKey, JSON.stringify(filteredRemarks));
        loadSupplierRemarks(supplier);
    }

    // Play button functionality for R2S
    document.addEventListener("DOMContentLoaded", function () {
        const rows = document.querySelectorAll("table.wide-table tbody tr");
        const suppliers = [];
        let supplierIndex = 0;

        // Collect unique suppliers (only from R2S stage rows)
        rows.forEach(row => {
            const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
            const stageSelect = row.querySelector('.editable-select-stage');
            const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
            const rowStage = rowStageSelect || rowStageAttr;
            if (rowStage !== 'r2s') return;
            const supplierName = typeof window.r2sRowAssignedSupplier === 'function' ? window.r2sRowAssignedSupplier(row) : '';
            if (supplierName && supplierName !== '' && supplierName !== 'supplier' && !suppliers.includes(supplierName)) {
                suppliers.push(supplierName);
            }
        });

        function showSupplierRows(supplier) {
            window.r2sSupplierNavLock = supplier || null;
            if (typeof window.filterByR2SStage === 'function') {
                window.filterByR2SStage();
            }

            const playBanner = document.getElementById("r2s-supplier-play-banner");
            const supplierBadgeContainer = document.getElementById("supplier-badge-container");
            const supplierBadge = document.getElementById("current-supplier");
            const supplierBadgeVr = document.getElementById("supplier-badge-vr");
            if (playBanner) playBanner.style.display = "flex";
            if (supplierBadgeContainer) supplierBadgeContainer.style.display = "block";
            if (supplierBadgeVr) supplierBadgeVr.style.display = "block";
            if (supplierBadge) supplierBadge.textContent = supplier || "-";

            const modalSupplierName = document.getElementById("modal-supplier-name");
            if (modalSupplierName) modalSupplierName.textContent = supplier || "-";
            
            if (typeof loadSupplierRemarks === 'function') {
                loadSupplierRemarks(supplier);
            }

            // Update counts after a small delay to ensure DOM is updated
            setTimeout(() => {
                calculateTotalAmount();
                calculateTotalOrderItems();
                updateFollowSupplierCount();
                updateZoneCbmBadges();
            }, 100);
        }

        function refreshSupplierList() {
            suppliers.length = 0;
            rows.forEach(row => {
                const rowStageAttr = row.getAttribute('data-stage') ? row.getAttribute('data-stage').toLowerCase().trim() : '';
                const stageSelect = row.querySelector('.editable-select-stage');
                const rowStageSelect = stageSelect ? stageSelect.value.toLowerCase().trim() : '';
                const rowStage = rowStageSelect || rowStageAttr;
                if (rowStage !== 'r2s') return;
                const supplierName = typeof window.r2sRowAssignedSupplier === 'function' ? window.r2sRowAssignedSupplier(row) : '';
                if (supplierName && supplierName !== '' && supplierName !== 'supplier' && !suppliers.includes(supplierName)) {
                    suppliers.push(supplierName);
                }
            });
        }

        function playNextSupplier() {
            supplierIndex = (supplierIndex + 1) % suppliers.length;
            showSupplierRows(suppliers[supplierIndex]);
            
            // Ensure counts are updated after a small delay
            setTimeout(() => {
                calculateTotalAmount();
                calculateTotalOrderItems();
                updateFollowSupplierCount();
                updateZoneCbmBadges();
            }, 100);
        }

        // Play button event delegation
        document.addEventListener("click", function(e) {
            let targetElement = e.target;
            if (targetElement.id === "play-auto" || (targetElement.closest("#play-auto") && targetElement.tagName === 'I')) {
                e.preventDefault();
                e.stopPropagation();
                refreshSupplierList();
                if (suppliers.length === 0) {
                    alert("No suppliers found. Please add suppliers to rows.");
                    return;
                }
                document.getElementById("play-auto").style.display = "none";
                document.getElementById("play-pause").style.display = "inline-block";
                supplierIndex = 0;
                showSupplierRows(suppliers[supplierIndex]);
            } else if (targetElement.id === "play-pause" || (targetElement.closest("#play-pause") && targetElement.tagName === 'I')) {
                e.preventDefault();
                e.stopPropagation();
                document.getElementById("play-pause").style.display = "none";
                document.getElementById("play-auto").style.display = "inline-block";
                const playBanner = document.getElementById("r2s-supplier-play-banner");
                const supplierBadgeContainer = document.getElementById("supplier-badge-container");
                const supplierBadgeVr = document.getElementById("supplier-badge-vr");
                if (playBanner) playBanner.style.display = "none";
                if (supplierBadgeContainer) supplierBadgeContainer.style.display = "none";
                if (supplierBadgeVr) supplierBadgeVr.style.display = "none";
                window.r2sSupplierNavLock = null;
                if (typeof window.filterByR2SStage === 'function') {
                    window.filterByR2SStage();
                }
                const title = document.getElementById("current-supplier");
                if (title) title.textContent = "-";
                calculateTotalAmount();
                calculateTotalOrderItems();
                updateFollowSupplierCount();
                updateZoneCbmBadges();
            } else if (targetElement.id === "play-forward" || (targetElement.closest("#play-forward") && targetElement.tagName === 'I')) {
                e.preventDefault();
                e.stopPropagation();
                if (suppliers.length === 0) refreshSupplierList();
                if (suppliers.length > 0) playNextSupplier();
            } else if (targetElement.id === "play-backward" || (targetElement.closest("#play-backward") && targetElement.tagName === 'I')) {
                e.preventDefault();
                e.stopPropagation();
                if (suppliers.length === 0) refreshSupplierList();
                if (suppliers.length > 0) {
                    supplierIndex = (supplierIndex - 1 + suppliers.length) % suppliers.length;
                    showSupplierRows(suppliers[supplierIndex]);
                    
                    // Ensure counts are updated after a small delay
                    setTimeout(() => {
                        calculateTotalAmount();
                        calculateTotalOrderItems();
                        updateFollowSupplierCount();
                        updateZoneCbmBadges();
                    }, 100);
                }
            }
        });

        // Supplier remarks button
        const remarksBtn = document.getElementById('supplier-remarks-btn');
        if (remarksBtn) {
            remarksBtn.addEventListener('click', function() {
                const supplierBadge = document.getElementById('current-supplier');
                const currentSupplier = supplierBadge ? supplierBadge.textContent.trim() : '';
                if (!currentSupplier || currentSupplier === '-') {
                    alert('Please select a supplier first using the play button.');
                    return;
                }
                const modalSupplierName = document.getElementById('modal-supplier-name');
                if (modalSupplierName) modalSupplierName.textContent = currentSupplier;
                loadSupplierRemarks(currentSupplier);
                const modalElement = document.getElementById('supplierRemarksModal');
                if (modalElement) {
                    const modal = new bootstrap.Modal(modalElement);
                    modal.show();
                }
            });
        }

        // Save remark button
        const saveRemarkBtn = document.getElementById('saveRemarkBtn');
        if (saveRemarkBtn) {
            saveRemarkBtn.addEventListener('click', function() {
                const supplierBadge = document.getElementById('current-supplier');
                const currentSupplier = supplierBadge ? supplierBadge.textContent.trim() : '';
                const remarkInput = document.getElementById('supplier-remark-input');
                if (remarkInput && currentSupplier && currentSupplier !== '-') {
                    saveSupplierRemark(currentSupplier, remarkInput.value);
                }
            });
        }

        // Initialize counts on page load
        setTimeout(() => {
            calculateTotalAmount();
            calculateTotalOrderItems();
            updateFollowSupplierCount();
            updateSupplierCounts();
            updateZoneCbmBadges();
        }, 500);
    });
</script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
(function () {
    const r2sProductValues = {!! $transitProductValuesMap !!};

    document.getElementById('r2s-add-tab-btn')?.addEventListener('click', async function () {
        // Pre-fill with the next free number (last container + 1).
        let suggested = '';
        try {
            const nr = await fetch('/transit-container/next-tab-name', { headers: { 'Accept': 'application/json' } });
            const nj = await nr.json();
            if (nj && nj.success) suggested = nj.name || '';
        } catch (e) { /* fall back to an empty prompt */ }
        const tabName = prompt('Enter new container name:', suggested);
        if (!tabName || tabName.trim() === '') {
            alert('Tab name is required.');
            return;
        }
        const response = await fetch('/transit-container/add-tab', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}',
            },
            body: JSON.stringify({ tab_name: tabName.trim() })
        });
        const result = await response.json();
        if (!result.success) {
            alert(result.message || 'Failed to create tab.');
            return;
        }
        location.reload();
    });

    function r2sInitFirstRowSelect2() {
        const $modal = $('#r2sTransitAddItemModal');
        const $sel = $modal.find('#r2sProductRowsWrapper .r2s-product-row:first .r2s-sku-select');
        if ($sel.length && !$sel.hasClass('select2-hidden-accessible')) {
            $sel.select2({ width: '100%', dropdownParent: $modal });
        }
    }

    $('#r2sTransitAddItemModal').on('shown.bs.modal', function () {
        r2sInitFirstRowSelect2();
    });

    document.getElementById('r2sAddItemRowBtn')?.addEventListener('click', function () {
        const tpl = document.getElementById('r2s-product-row-template');
        if (!tpl || !tpl.content) return;
        const node = tpl.content.cloneNode(true);
        document.getElementById('r2sProductRowsWrapper').appendChild(node);
        const $modal = $('#r2sTransitAddItemModal');
        const $last = $('#r2sProductRowsWrapper .r2s-product-row:last .r2s-sku-select');
        $last.select2({ width: '100%', dropdownParent: $modal });
        r2sBindDeleteBtns();
    });

    function r2sBindDeleteBtns() {
        const wrapper = document.getElementById('r2sProductRowsWrapper');
        if (!wrapper) return;
        wrapper.querySelectorAll('.r2s-delete-product-row-btn').forEach(function (btn) {
            btn.onclick = function () {
                const rows = wrapper.querySelectorAll('.r2s-product-row');
                if (rows.length > 1) {
                    const row = btn.closest('.r2s-product-row');
                    const $sku = $(row).find('.r2s-sku-select');
                    if ($sku.hasClass('select2-hidden-accessible')) {
                        $sku.select2('destroy');
                    }
                    row.remove();
                } else {
                    alert('At least one row is required.');
                }
            };
        });
    }
    r2sBindDeleteBtns();

    $(document).on('change', '.r2s-sku-select', function () {
        let selectedSku = $(this).val();
        if (!selectedSku) return;
        selectedSku = selectedSku.toUpperCase().trim().replace(/\s+/g, ' ');
        const row = $(this).closest('.r2s-product-row');
        const values = r2sProductValues[selectedSku];
        if (!values || typeof values !== 'object') {
            row.find('input[name="cbm[]"]').val('');
            row.find('input[name="rate[]"]').val('');
            row.find('input[name="unit[]"]').val('');
            return;
        }
        row.find('input[name="cbm[]"]').val(values.cbm ?? '');
        row.find('input[name="rate[]"]').val(values.cp ?? '');
        row.find('input[name="unit[]"]').val(values.unit ? String(values.unit).toLowerCase().trim() : '');
    });

    // Supplier Summary: visible #readyToShipTable rows only (DOM), grouped by supplier
    $(function () {
        var $tbody = $('#r2s-supplier-summary-tbody');
        var $tfoot = $('#r2s-supplier-summary-tfoot');
        var $modalEl = document.getElementById('r2sSupplierSummaryModal');
        var lastCsvLines = [];

        function r2sEscHtml(text) {
            var s = String(text != null ? text : '');
            return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function r2sEffectiveQty($tr) {
            var recRaw = String($tr.find('td[data-column="20"] input').val() || '').trim();
            var orRaw = String($tr.find('td[data-column="4"] input').val() || '').trim();
            var q;
            if (recRaw !== '') {
                q = parseFloat(recRaw.replace(/,/g, ''));
                if (isFinite(q)) return q;
            }
            if (orRaw !== '') {
                q = parseFloat(orRaw.replace(/,/g, ''));
                if (isFinite(q)) return q;
            }
            return 0;
        }

        function r2sParseCbmCell($tr) {
            var t = $tr.find('td[data-column="6"]').text().replace(/\s/g, '').trim();
            if (!t || /^n\/a$/i.test(t)) return 0;
            var n = parseFloat(String(t).replace(/,/g, ''));
            return isFinite(n) ? n : 0;
        }

        function r2sParseTotalCbmCell($tr) {
            var t = $tr.find('td[data-column="19"]').text().trim();
            var n = parseFloat(String(t).replace(/,/g, ''));
            return isFinite(n) ? n : 0;
        }

        function r2sParseRowTotalCbm($tr) {
            var totalCbm = r2sParseTotalCbmCell($tr);
            if (totalCbm > 0) return totalCbm;
            var qty = r2sEffectiveQty($tr);
            var unitCbm = r2sParseCbmCell($tr);
            if (isFinite(qty) && isFinite(unitCbm)) return qty * unitCbm;
            return 0;
        }

        function r2sParseAmountCell($tr) {
            var $hidden = $tr.find('.total-value');
            if ($hidden.length) {
                var n = parseFloat(String($hidden.text().trim()).replace(/,/g, ''));
                if (isFinite(n)) return n;
            }
            var t = $tr.find('td[data-column="24"]').text().trim();
            var n2 = parseFloat(String(t).replace(/,/g, ''));
            return isFinite(n2) ? n2 : 0;
        }

        function r2sSupplierFromRow($tr) {
            var v = String($tr.attr('data-r2s-supplier') || '').trim();
            return v || 'Unknown';
        }

        function csvEscape(cell) {
            var s = String(cell != null ? cell : '');
            if (/[",\r\n]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
            return s;
        }

        function fmtQty(n) {
            if (!isFinite(n)) return '0';
            if (Math.abs(n - Math.round(n)) < 1e-9) return String(Math.round(n));
            return n.toFixed(2);
        }

        function fmtAmount(n) {
            return Math.round(n).toLocaleString();
        }

        function fmtFollowupDate(raw) {
            if (!raw) return '';
            var d = new Date(raw);
            if (isNaN(d.getTime())) return '';
            return d.getDate() + ' ' + d.toLocaleString('en-US', { month: 'short' }) + ' ' + d.getFullYear();
        }

        function renderR2sFollowupHistoryList(list) {
            if (!list.length) return '<p class="text-muted small mb-0 px-2 py-2">No history yet.</p>';
            var html = '<div class="list-group list-group-flush">';
            list.forEach(function (it) {
                html += '<div class="list-group-item py-2">' +
                    '<div class="d-flex justify-content-between"><span class="fw-semibold small">' + r2sEscHtml(it.created_by || 'Unknown') + '</span>' +
                    '<span class="text-muted small">' + fmtFollowupDate(it.created_at) + '</span></div>' +
                    '<div class="small mt-1">' + r2sEscHtml(it.remark || '') + '</div></div>';
            });
            html += '</div>';
            return html;
        }

        function buildR2sSupplierGroups() {
            var groups = {};
            var $visible = $('#readyToShipTable tbody tr.stage-row').filter(function () {
                var $r = $(this);
                if ($r.css('display') === 'none') return false;
                return $r.is(':visible');
            });

            $visible.each(function () {
                var $tr = $(this);
                var supplier = r2sSupplierFromRow($tr);
                if (!groups[supplier]) {
                    groups[supplier] = { items: 0, totalQty: 0, totalCbm: 0, totalAmount: 0 };
                }
                groups[supplier].items += 1;
                groups[supplier].totalQty += r2sEffectiveQty($tr);
                groups[supplier].totalCbm += r2sParseRowTotalCbm($tr);
                groups[supplier].totalAmount += r2sParseAmountCell($tr);
            });

            return groups;
        }

        function renderR2sSupplierSummaryTable(groups) {
            var names = Object.keys(groups).sort(function (a, b) {
                return a.toLowerCase().localeCompare(b.toLowerCase());
            });

            $tbody.empty();
            $tfoot.empty();
            lastCsvLines = [['Supplier', 'Items', 'QTY', 'CBM', 'Amount']];

            if (names.length === 0) {
                $tbody.append('<tr><td colspan="5" class="text-muted text-center py-3">No rows in the current view.</td></tr>');
                return names;
            }

            var gItems = 0;
            var gQty = 0;
            var gCbm = 0;
            var gAmount = 0;

            names.forEach(function (name) {
                var g = groups[name];
                gItems += g.items;
                gQty += g.totalQty;
                gCbm += g.totalCbm;
                gAmount += g.totalAmount;
                var $tr = $('<tr></tr>');
                $tr.append($('<td></td>').text(name));
                $tr.append($('<td class="text-end"></td>').text(g.items));
                $tr.append($('<td class="text-end"></td>').text(fmtQty(g.totalQty)));
                $tr.append($('<td class="text-end"></td>').text(g.totalCbm.toFixed(2)));
                $tr.append($('<td class="text-end"></td>').text(fmtAmount(g.totalAmount)));
                $tbody.append($tr);
                lastCsvLines.push([name, g.items, fmtQty(g.totalQty), g.totalCbm.toFixed(2), Math.round(g.totalAmount)]);
            });

            lastCsvLines.push(['Grand Total', gItems, fmtQty(gQty), gCbm.toFixed(2), Math.round(gAmount)]);

            var $ftr = $('<tr></tr>');
            $ftr.append($('<td></td>').text('Grand Total'));
            $ftr.append($('<td class="text-end"></td>').text(gItems));
            $ftr.append($('<td class="text-end"></td>').text(fmtQty(gQty)));
            $ftr.append($('<td class="text-end"></td>').text(gCbm.toFixed(2)));
            $ftr.append($('<td class="text-end"></td>').text(fmtAmount(gAmount)));
            $tfoot.append($ftr);

            return names;
        }

        function renderR2sSupplierSummaryHistory(names, groups, historyMap) {
            var box = document.getElementById('r2s-supplier-summary-history');
            if (!box) return;
            if (!names.length) {
                box.innerHTML = '<p class="text-muted small mb-0">No suppliers in the current view.</p>';
                return;
            }
            var html = '';
            names.forEach(function (name) {
                var g = groups[name];
                var list = historyMap[name] || [];
                var totals = fmtQty(g.totalQty) + ' QTY · ' + g.totalCbm.toFixed(2) + ' CBM · ' + fmtAmount(g.totalAmount) + ' Amount';
                html += '<div class="r2s-sup-history-block mb-3 border rounded">' +
                    '<div class="r2s-sup-history-head">' +
                    '<span>' + r2sEscHtml(name) + '</span>' +
                    '<span class="r2s-sup-history-totals">' + g.items + ' items · ' + totals +
                    (list.length ? ' · ' + list.length + ' message' + (list.length === 1 ? '' : 's') : '') +
                    '</span></div>' +
                    renderR2sFollowupHistoryList(list) +
                    '</div>';
            });
            box.innerHTML = html;
        }

        function buildSupplierSummary() {
            var groups = buildR2sSupplierGroups();
            var names = renderR2sSupplierSummaryTable(groups);
            var historyBox = document.getElementById('r2s-supplier-summary-history');
            if (!historyBox) return;

            historyBox.innerHTML = '<p class="text-muted small mb-0"><i class="fas fa-spinner fa-spin"></i> Loading history…</p>';

            if (!names.length) {
                historyBox.innerHTML = '<p class="text-muted small mb-0">No suppliers in the current view.</p>';
                return;
            }

            var historyMap = {};
            Promise.all(names.map(function (name) {
                return fetch('/purchase-master/follow-up-history/supplier/' + encodeURIComponent(name))
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        historyMap[name] = (res && res.data) ? res.data : [];
                    })
                    .catch(function () {
                        historyMap[name] = [];
                    });
            })).then(function () {
                renderR2sSupplierSummaryHistory(names, groups, historyMap);
            });
        }

        $('#r2s-supplier-summary-btn').on('click', function () {
            buildSupplierSummary();
            if ($modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance($modalEl).show();
            } else if ($modalEl && $.fn.modal) {
                $($modalEl).modal('show');
            }
        });

        $('#r2s-supplier-summary-csv-btn').on('click', function () {
            if (!lastCsvLines.length || lastCsvLines.length <= 1) buildSupplierSummary();
            if (lastCsvLines.length <= 1) return;
            var csv = lastCsvLines.map(function (row) {
                return row.map(csvEscape).join(',');
            }).join('\r\n');
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'supplier-summary-' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        });
    });
})();
</script>
@endsection