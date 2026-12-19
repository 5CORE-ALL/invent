@extends('layouts.vertical', ['title' => 'Verification & Adjustment', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="{{ asset('css/verification-adjustment.css') }}">
    <style>
        /* ========== PAGE: fit viewport, prevent horizontal page scroll ========== */
        .va-page {
            min-width: 0;
            max-width: 100%;
        }

        .va-page > [class*="col-"] {
            min-width: 0;
            max-width: 100%;
        }

        .va-page .card {
            max-width: 100%;
        }

        .va-page .card-body {
            min-width: 0;
            max-width: 100%;
        }

        /* ========== TABLE STRUCTURE ========== */
        .table-container {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            box-sizing: border-box;
            overflow-x: auto;
            overflow-y: auto;
            position: relative;
            max-height: min(600px, calc(100dvh - 15rem));
            -webkit-overflow-scrolling: touch;
        }

        @supports not (height: 100dvh) {
            .table-container {
                max-height: min(600px, calc(100vh - 15rem));
            }
        }

        .custom-resizable-table {
            width: 100%;
            min-width: 100%;
            border-collapse: collapse;
            margin: 0;
            table-layout: auto;
        }

        .custom-resizable-table th,
        .custom-resizable-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
            position: relative;
            white-space: nowrap;
            overflow: visible !important;
            vertical-align: middle;
        }
        
        /* Ensure table cells maintain proper alignment */
        .custom-resizable-table th,
        .custom-resizable-table td {
            box-sizing: border-box;
        }

        .custom-resizable-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            user-select: none;
            position: sticky;
            top: 0;
            z-index: 10;
            text-align: center;
            vertical-align: middle;
        }

        /* Allow text selection and interaction in search inputs */
        .custom-resizable-table th input,
        .custom-resizable-table th select,
        .custom-resizable-table th button {
            user-select: auto;
            pointer-events: auto;
        }

        /* Center header content but exclude search containers and vertical-header wrapper */
        .custom-resizable-table th > div:not(.dropdown-search-container):not(.header-text):not(.va-th-v-inner) {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
        }

        /* Ensure search containers are clickable and properly positioned */
        .custom-resizable-table th .dropdown-search-container {
            position: relative;
            z-index: 100 !important;
            pointer-events: auto !important;
            margin-top: 8px;
            width: 100%;
            display: block;
        }

        .custom-resizable-table th .dropdown-search-container input {
            pointer-events: auto !important;
            z-index: 101 !important;
            position: relative;
            cursor: text !important;
            user-select: auto !important;
            -webkit-user-select: auto !important;
            -moz-user-select: auto !important;
            -ms-user-select: auto !important;
        }

        .custom-resizable-table th .dropdown-search-results {
            pointer-events: auto !important;
            z-index: 102 !important;
        }

        /* ========== RESIZABLE COLUMNS ========== */
        .resize-handle {
            position: absolute;
            top: 0;
            right: 0;
            width: 5px;
            height: 100%;
            background: rgba(0, 0, 0, 0.1);
            cursor: col-resize;
            z-index: 100;
        }

        .resize-handle:hover,
        .resize-handle.resizing {
            background: rgba(0, 0, 0, 0.3);
        }

        /* ========== TOOLTIP SYSTEM ========== */
        .tooltip-container {
            position: relative;
            display: inline-block;
            margin-left: 8px;
        }

        .tooltip-icon {
            cursor: pointer;
            transform: translateY(1px);
        }

        .tooltip {
            z-index: 9999 !important;
            pointer-events: none;
        }

        .tooltip-inner {
            transform: translate(-5px, -5px) !important;
            max-width: 300px;
            padding: 6px 10px;
            font-size: 13px;
        }

        .bs-tooltip-top .tooltip-arrow {
            bottom: 0;
        }

        .bs-tooltip-top .tooltip-arrow::before {
            transform: translateX(5px) !important;
            border-top-color: var(--bs-tooltip-bg);
        }

        /* ========== COLOR CODED CELLS ========== */
        .dil-percent-cell {
            padding: 8px 4px !important;
        }

        .dil-percent-value {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: bold;
        }

        .dil-percent-value.red {
            background-color: #dc3545;
            color: white;
        }

        .dil-percent-value.blue {
            background-color: #3591dc;
            color: white;
        }

        .dil-percent-value.yellow {
            background-color: #ffc107;
            color: #212529;
        }

        .dil-percent-value.green {
            background-color: #28a745;
            color: white;
        }

        .dil-percent-value.pink {
            background-color: #e83e8c;
            color: white;
        }

        .dil-percent-value.gray {
            background-color: #6c757d;
            color: white;
        }

        /* ========== VERIFIED STOCK INPUT ========== */
        .verified-stock-input {
            min-width: 100px;
            width: 100%;
            max-width: 120px;
        }

        /* ========== TABLE CONTROLS ========== */
        .table-controls {
            position: sticky;
            bottom: 0;
            background: white;
            padding: 10px 0;
            border-top: 1px solid #ddd;
        }
        
        /* ========== PAGINATION CONTROLS ========== */
        .pagination-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 15px 0;
            margin-top: 15px;
            border-top: 1px solid #ddd;
        }
        
        .pagination-controls .form-group {
            margin: 0;
            margin-right: 15px;
        }
        
        .pagination-controls button {
            min-width: 80px;
        }
        
        .pagination-controls button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* ========== VERIFIED STATUS BUTTONS ========== */
        .verified-status-btn {
            min-width: 0;
            font-size: 12px;
            padding: 0;
            line-height: 1;
        }
        .verified-column .verified-status-btn:hover i.fa-circle {
            transform: scale(1.25);
        }

        .verified-filter-btn {
            margin-right: 5px;
        }

        .verified-filter-btn.active {
            box-shadow: 0 0 0 2px rgba(0, 123, 255, 0.5);
        }

        /* Merged Verified / Unverified pie filter */
        .va-verified-pie-wrap {
            position: relative;
            width: 66px;
            height: 66px;
            flex-shrink: 0;
        }

        #va-verified-pie {
            width: 66px;
            height: 66px;
            cursor: pointer;
        }

        .va-verified-pie-wrap.has-filter {
            box-shadow: 0 0 0 2px rgba(0, 123, 255, 0.45);
            border-radius: 50%;
        }

        .va-verified-pie-wrap.has-filter.filter-green {
            box-shadow: 0 0 0 2px rgba(40, 167, 69, 0.65);
        }

        .va-verified-pie-wrap.has-filter.filter-yellow {
            box-shadow: 0 0 0 2px rgba(220, 53, 69, 0.65);
        }

        .va-verified-pie-legend {
            display: none;
        }

        /* ========== MERGED LOG COLUMN (USER + HISTORY + ACTIVITY) ========== */
        .custom-resizable-table th.va-merged-log-header,
        .custom-resizable-table td.va-merged-log-col {
            text-align: center;
            vertical-align: middle;
            min-width: 88px;
        }

        .va-merged-log-cell {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2px;
            line-height: 1.25;
        }

        .va-merged-log-cell.va-merged-log-clickable {
            cursor: pointer;
        }

        .va-merged-log-cell.va-merged-log-clickable:hover .va-merged-log-user,
        .va-merged-log-cell.va-merged-log-clickable:hover .va-merged-log-history {
            color: #0a58ca;
            text-decoration: underline;
        }

        .va-merged-log-user {
            font-weight: 600;
            font-size: 12px;
            color: #212529;
        }

        .va-merged-log-history {
            font-size: 11px;
            color: #495057;
            white-space: nowrap;
        }

        /* ========== DATE FILTER (modal) ========== */
        #verifiedDateFilterBtn.btn-warning {
            color: #212529;
        }

        /* ========== SORTING ========== */
        .sortable {
            cursor: pointer;
        }

        .sortable:hover {
            background-color: #f1f1f1;
        }

        .sort-arrow {
            display: none !important; /* Hide sort arrow icon but keep click-to-sort */
            margin-left: 5px;
        }

        /* ========== PARENT ROWS ========== */
        .parent-row {
            /* background-color: #fffef2 !important; */
        }

        /* ========== SKU TOOLTIPS ========== */
        .sku-tooltip-container {
            position: relative;
            display: inline-block;
        }

        .sku-tooltip {
            visibility: hidden;
            width: auto;
            min-width: 120px;
            background-color: #fff;
            color: #333;
            text-align: left;
            border-radius: 4px;
            padding: 8px;
            position: absolute;
            z-index: 1001;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            opacity: 0;
            transition: opacity 0.3s;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            border: 1px solid #ddd;
            white-space: nowrap;
        }

        .sku-tooltip-container:hover .sku-tooltip {
            visibility: visible;
            opacity: 1;
        }

        .sku-link {
            padding: 4px 0;
            white-space: nowrap;
        }

        .sku-link a {
            color: #0d6efd;
            text-decoration: none;
        }

        .sku-link a:hover {
            text-decoration: underline;
        }

        /* ========== SKU HISTORY EYE ICON ========== */
        .view-sku-history-icon {
            transition: all 0.2s ease;
        }

        .view-sku-history-icon:hover {
            transform: scale(1.2);
            color: #0056b3 !important;
        }

        .view-parent-history-icon {
            transition: all 0.2s ease;
        }

        .view-parent-history-icon:hover {
            transform: scale(1.2);
            color: #17a2b8 !important;
        }

        /* ========== VERTICAL TABLE HEADERS (narrow columns, label reads upward) ========== */
        /* Height auto-fits longest label via writing-mode (no fixed 132px row). */
        #ebay-table thead th.va-th-v {
            height: auto;
            width: 40px;
            min-width: 36px;
            max-width: 52px;
            padding: 4px 2px !important;
            vertical-align: bottom !important;
            text-align: center !important;
            box-sizing: border-box;
        }

        #ebay-table thead th.va-th-v .va-th-v-inner {
            display: inline-flex;
            align-items: center;
            justify-content: flex-start;
            width: auto;
            max-width: 100%;
            min-height: 0;
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            white-space: nowrap;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.1;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 2px 0;
        }

        #ebay-table thead th.va-th-v .va-th-v-inner .header-text {
            white-space: nowrap;
            text-align: center;
        }

        #ebay-table thead th.va-th-v .sort-arrow {
            display: none !important;
            font-size: 0.85em;
            margin-left: 2px;
        }

        /* ========== HORIZONTAL HEADERS (shared with vertical layout) ========== */
        .horizontal-header {
            text-align: center;
            white-space: normal;
            vertical-align: bottom;
            font-size: 12px !important;
            font-weight: 600;
            line-height: 1.3;
            padding: 6px 2px !important;
            width: auto;
            min-width: 36px;
            max-width: 52px;
        }

        .horizontal-header .header-text {
            display: block;
            width: 100%;
            text-align: center;
            white-space: nowrap;
        }

        .horizontal-header .dropdown-search-container {
            margin-top: 10px;
            width: 100%;
            position: relative;
            z-index: 100;
            pointer-events: auto;
        }

        .horizontal-header .search-input {
            margin-top: 8px;
            font-size: 0.5em !important; /* Half size for search inputs (24px -> 12px) */
            width: 100%;
            max-width: 150px;
            margin: 8px auto 0;
            pointer-events: auto;
            cursor: text;
            user-select: auto;
            position: relative;
            z-index: 101;
        }

        .horizontal-header .dropdown-search-results {
            pointer-events: auto;
            z-index: 102;
        }

        .horizontal-header .sort-arrow {
            font-size: 0.7em !important; /* Slightly smaller for sort arrow */
            vertical-align: middle;
        }

        .horizontal-header .sortable-header {
            display: inline-block;
        }

        /* Ensure select-all checkbox is clickable */
        #select-all-checkbox {
            pointer-events: auto !important;
            z-index: 1000 !important;
            position: relative;
            cursor: pointer;
        }

        th[data-field="bulk-select"] {
            pointer-events: auto !important;
            position: relative;
            z-index: 1000 !important;
        }

        th[data-field="bulk-select"] * {
            pointer-events: auto !important;
        }

        /* ========== ACTIVITY LOG FILTER BAR ========== */
        .activity-log-filter-bar {
            border-radius: 0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .activity-log-filter-bar .form-label {
            font-size: 13px;
            text-shadow: 0 1px 2px rgba(0,0,0,0.2);
        }

        .activity-log-filter-bar .form-control {
            border: 1px solid rgba(255,255,255,0.3);
            background-color: rgba(255,255,255,0.95);
            transition: all 0.3s ease;
        }

        .activity-log-filter-bar .form-control:focus {
            background-color: #fff;
            border-color: rgba(255,255,255,0.8);
            box-shadow: 0 0 0 0.2rem rgba(255,255,255,0.5);
        }

        .activity-log-filter-bar .btn-light {
            background-color: rgba(255,255,255,0.9);
            border: 1px solid rgba(255,255,255,0.5);
            color: #667eea;
            font-weight: 600;
        }

        .activity-log-filter-bar .btn-light:hover {
            background-color: #fff;
            color: #764ba2;
        }

        /* ========== DROPDOWNS ========== */
        .custom-dropdown {
            position: relative;
            display: inline-block;
        }

        .custom-dropdown-menu {
            display: none;
            position: absolute;
            background-color: white;
            min-width: 200px;
            box-shadow: 0px 8px 16px 0px rgba(0, 0, 0, 0.2);
            z-index: 1000;
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #ddd;
            border-radius: 4px;
        }

        .custom-dropdown-menu.show {
            display: block;
        }

        .column-toggle-item {
            padding: 8px 16px;
            cursor: pointer;
            display: flex;
            align-items: center;
        }

        .column-toggle-item:hover {
            background-color: #f8f9fa;
        }

        .column-toggle-checkbox {
            margin-right: 8px;
        }

        /* ========== LOADER ========== */
        .card-loader-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255, 255, 255, 0.8);
            z-index: 100;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 0.25rem;
        }

        .loader-content {
            text-align: center;
            padding: 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        }

        .loader-text {
            margin-top: 15px;
            font-weight: 500;
            color: #333;
        }

        .spinner-border {
            width: 3rem;
            height: 3rem;
        }

        /* ========== ACCEPT BUTTON ========== */
        button.btn.approve-accept-btn,
        .approve-accept-btn {
            background-color: #ffc107 !important;
            background-image: none !important;
            border: 1px solid #e0a800 !important;
            color: #212529 !important;
            font-weight: 600;
            font-size: 11px;
            padding: 2px 8px;
            line-height: 1.4;
            white-space: nowrap;
            border-radius: 4px;
            box-shadow: none !important;
        }

        button.btn.approve-accept-btn:hover:not(:disabled),
        button.btn.approve-accept-btn:focus:not(:disabled),
        button.btn.approve-accept-btn:active:not(:disabled),
        .approve-accept-btn:hover:not(:disabled),
        .approve-accept-btn:focus:not(:disabled),
        .approve-accept-btn:active:not(:disabled) {
            background-color: #ffca2c !important;
            background-image: none !important;
            border-color: #e0a800 !important;
            color: #212529 !important;
        }

        button.btn.approve-accept-btn:disabled,
        .approve-accept-btn:disabled {
            background-color: #ffc107 !important;
            opacity: 0.65;
            cursor: not-allowed;
        }

        /* ========== CARD BODY ========== */
        .card-body {
            position: relative;
        }

        /* ========== SEARCH DROPDOWNS ========== */
        .dropdown-search-container {
            position: relative;
        }

        .dropdown-search-results {
            position: absolute;
            width: 100%;
            max-height: 300px;
            overflow-y: auto;
            z-index: 1000;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            display: none;
        }

        .dropdown-search-item {
            padding: 8px 12px;
            cursor: pointer;
        }

        .dropdown-search-item:hover {
            background-color: #f8f9fa;
        }

        .no-results {
            color: #6c757d;
            font-style: italic;
        }

        /* ========== STATUS INDICATORS ========== */
        .status-circle {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 6px;
            vertical-align: middle;
            border: 1px solid #fff;
        }

        .status-circle.default {
            background-color: #6c757d;
        }

        .status-circle.red {
            background-color: #dc3545;
        }

        .status-circle.yellow {
            background-color: #ffc107;
        }

        .status-circle.blue {
            background-color: #007bff;
        }

        .status-circle.green {
            background-color: #28a745;
        }

        .status-circle.pink {
            background-color: #e83e8c;
        }

        /* ========== FILTER CONTROLS ========== */
        .d-flex.flex-wrap.gap-2 {
            gap: 0.5rem !important;
            margin-bottom: 1rem;
        }

        .btn-sm i.fas {
            margin-right: 5px;
        }

        .manual-dropdown-container {
            position: relative;
            display: inline-block;
        }

        .manual-dropdown-container .dropdown-menu {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 1000;
            min-width: 160px;
            padding: 5px 0;
            margin: 2px 0 0;
            background-color: #fff;
            border: 1px solid rgba(0, 0, 0, .15);
            border-radius: 4px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, .175);
        }

        .manual-dropdown-container.show .dropdown-menu {
            display: block;
        }

        .dropdown-item {
            display: block;
            width: 100%;
            padding: 8px 16px;
            clear: both;
            font-weight: 400;
            color: #212529;
            text-align: inherit;
            white-space: nowrap;
            background-color: transparent;
            border: 0;
        }

        .dropdown-item:hover {
            color: #16181b;
            text-decoration: none;
            background-color: #f8f9fa;
        }

        /* ========== MODAL SYSTEM ========== */
        .custom-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1050;
            overflow: hidden;
            outline: 0;
            pointer-events: none;
        }

        .custom-modal.show {
            display: block;
        }

        .custom-modal-dialog {
            position: fixed;
            width: auto;
            min-width: 600px;
            max-width: 90vw;
            margin: 1.75rem auto;
            pointer-events: auto;
            z-index: 1051;
            transition: transform 0.3s ease-out;
            background-color: white;
            border-radius: 0.3rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }

        .custom-modal-content {
            pointer-events: auto;
        }

        .custom-modal-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            padding: 1rem;
            border-bottom: 1px solid #dee2e6;
            border-top-left-radius: 0.3rem;
            border-top-right-radius: 0.3rem;
            background-color: #f8f9fa;
        }

        .custom-modal-title {
            margin-bottom: 0;
            line-height: 1.5;
            font-size: 1.25rem;
        }

        .custom-modal-close {
            padding: 0;
            background-color: transparent;
            border: 0;
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1;
            color: #000;
            text-shadow: 0 1px 0 #fff;
            opacity: 0.5;
            cursor: pointer;
        }

        .custom-modal-close:hover {
            opacity: 0.75;
        }

        .custom-modal-body {
            position: relative;
            flex: 1 1 auto;
            padding: 1rem;
            overflow-y: auto;
            max-height: 70vh;
        }

        /* Multiple Modal Stacking */
        .custom-modal:nth-child(1) .custom-modal-dialog {
            top: 20px;
            right: 20px;
            z-index: 1051;
        }

        .custom-modal:nth-child(2) .custom-modal-dialog {
            top: 40px;
            right: 40px;
            z-index: 1052;
        }

        .custom-modal:nth-child(3) .custom-modal-dialog {
            top: 60px;
            right: 60px;
            z-index: 1053;
        }

        .custom-modal:nth-child(4) .custom-modal-dialog {
            top: 80px;
            right: 80px;
            z-index: 1054;
        }

        .custom-modal:nth-child(5) .custom-modal-dialog {
            top: 100px;
            right: 100px;
            z-index: 1055;
        }

        /* For more than 5 modals - dynamic calculation */
        .custom-modal:nth-child(n+6) .custom-modal-dialog {
            top: calc(100px + (var(--modal-offset) * 20px));
            right: calc(100px + (var(--modal-offset) * 20px));
            z-index: calc(1055 + var(--modal-offset));
        }

        /* Animations */
        @keyframes modalSlideIn {
            from {
                transform: translateX(30px);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .custom-modal.show .custom-modal-dialog {
            animation: modalSlideIn 0.3s ease-out;
        }

        .custom-modal-backdrop.show {
            display: block;
            animation: modalFadeIn 0.15s linear;
        }

        /* Body scroll lock */
        body.custom-modal-open {
            overflow: hidden;
            padding-right: 15px;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .custom-modal-dialog {
                min-width: 95vw;
                max-width: 95vw;
                margin: 0.5rem auto;
            }

            .custom-modal:nth-child(1) .custom-modal-dialog,
            .custom-modal:nth-child(2) .custom-modal-dialog,
            .custom-modal:nth-child(3) .custom-modal-dialog,
            .custom-modal:nth-child(4) .custom-modal-dialog,
            .custom-modal:nth-child(5) .custom-modal-dialog,
            .custom-modal:nth-child(n+6) .custom-modal-dialog {
                top: 10px;
                right: 10px;
                left: 10px;
                margin: 0 auto;
            }
        }

        /* Status color overlays */
        .custom-modal .card.card-bg-red {
            background: linear-gradient(135deg, rgba(245, 0, 20, 0.69), rgba(255, 255, 255, 0.85));
            border-color: rgba(220, 53, 70, 0.72);
        }

        .custom-modal .card.card-bg-green {
            background: linear-gradient(135deg, rgba(3, 255, 62, 0.424), rgba(255, 255, 255, 0.85));
            border-color: rgba(40, 167, 69, 0.3);
        }

        .custom-modal .card.card-bg-yellow {
            background: linear-gradient(135deg, rgba(255, 193, 7, 0.15), rgba(255, 255, 255, 0.85));
            border-color: rgba(255, 193, 7, 0.3);
        }

        .custom-modal .card.card-bg-blue {
            background: linear-gradient(135deg, rgba(0, 123, 255, 0.15), rgba(255, 255, 255, 0.85));
            border-color: rgba(0, 123, 255, 0.3);
        }

        .custom-modal .card.card-bg-pink {
            background: linear-gradient(135deg, rgba(232, 62, 140, 0.15), rgba(255, 255, 255, 0.85));
            border-color: rgba(232, 62, 141, 0.424);
        }

        .custom-modal .card.card-bg-gray {
            background: linear-gradient(135deg, rgba(108, 117, 125, 0.15), rgba(255, 255, 255, 0.85));
            border-color: rgba(108, 117, 125, 0.3);
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .custom-modal.show .custom-modal-dialog {
            animation: slideInRight 0.3s ease-out;
        }

        /* Close All button */
        #close-all-modals {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1060;
        }

        .custom-modal-dialog {
            position: fixed !important;
            top: 20px;
            right: 20px;
            margin: 0 !important;
            transform: none !important;
            cursor: move;
        }

        .custom-modal-header {
            cursor: move;
        }


        /* ========== PLAY/PAUSE NAVIGATION BUTTONS ========== */
        .time-navigation-group {
            margin-left: 10px;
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
            width: 40px;
            height: 40px;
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

        .time-navigation-group button:active {
            transform: scale(0.95);
        }

        .time-navigation-group button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none !important;
        }

        .time-navigation-group button i {
            font-size: 1.1rem;
            transition: transform 0.2s ease;
        }

        /* Play button */
        #play-auto {
            color: #28a745;
        }

        #play-auto:hover {
            background-color: #28a745 !important;
            color: white !important;
        }

        /* Pause button */
        #play-pause {
            color: #ffc107;
            display: none;
        }

        #play-pause:hover {
            background-color: #ffc107 !important;
            color: white !important;
        }

        /* Navigation buttons */
        #play-backward,
        #play-forward {
            color: #007bff;
        }

        #play-backward:hover,
        #play-forward:hover {
            background-color: #007bff !important;
            color: white !important;
        }

        /* Button state colors - must come after hover styles */
        #play-auto.btn-success,
        #play-pause.btn-success {
            background-color: #28a745 !important;
            color: white !important;
        }

        #play-auto.btn-warning,
        #play-pause.btn-warning {
            background-color: #ffc107 !important;
            color: #212529 !important;
        }

        #play-auto.btn-danger,
        #play-pause.btn-danger {
            background-color: #dc3545 !important;
            color: white !important;
        }

        #play-auto.btn-light,
        #play-pause.btn-light {
            background-color: #f8f9fa !important;
            color: #212529 !important;
        }

        /* Ensure hover doesn't override state colors */
        #play-auto.btn-success:hover,
        #play-pause.btn-success:hover {
            background-color: #28a745 !important;
            color: white !important;
        }

        #play-auto.btn-warning:hover,
        #play-pause.btn-warning:hover {
            background-color: #ffc107 !important;
            color: #212529 !important;
        }

        #play-auto.btn-danger:hover,
        #play-pause.btn-danger:hover {
            background-color: #dc3545 !important;
            color: white !important;
        }

        /* Active state styling */
        .time-navigation-group button:focus {
            outline: none;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.25);
        }

        .va-icon-btn {
            width: 32px;
            height: 32px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .time-navigation-group button {
                width: 36px;
                height: 36px;
            }

            .time-navigation-group button i {
                font-size: 1rem;
            }
        }

        /* Add to your CSS file or style section */
        .hide-column {
            display: none !important;
        }

        /*popup modal style*/

        .choose-file {
            background-color: #ff6b2c;
            color: white;
            padding: 10px;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            width: 100%;
            display: block;
            transition: background-color 0.3s;
        }

        .choose-file:hover {
            background-color: #e65c1e;
        }

        .modal-content {
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 0 30px rgba(0, 0, 0, 0.1);
        }

        .form-label {
            font-weight: 600;
        }

        .form-section {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 15px;
        }

        option[value="Todo"] {
            background-color: #2196f3;
        }

        option[value="Not Started"] {
            background-color: #ffff00;
            color: #000;
        }

        option[value="Working"] {
            background-color: #ff00ff;
        }

        option[value="In Progress"] {
            background-color: #f1c40f;
            color: #000;
        }

        option[value="Monitor"] {
            background-color: #5c6bc0;
        }

        option[value="Done"] {
            background-color: #00ff00;
            color: #000;
        }

        option[value="Need Help"] {
            background-color: #e91e63;
        }

        option[value="Review"] {
            background-color: #ffffff;
            color: #000;
        }

        option[value="Need Approval"] {
            background-color: #d4ff00;
            color: #000;
        }

        option[value="Dependent"] {
            background-color: #ff9999;
        }

        option[value="Approved"] {
            background-color: #ffeb3b;
            color: #000;
        }

        option[value="Hold"] {
            background-color: #ffffff;
            color: #000;
        }

        option[value="Rework"] {
            background-color: #673ab7;
        }

        option[value="Urgent"] {
            background-color: #f44336;
        }

        option[value="Q-Task"] {
            background-color: #ff00ff;
        }


        /*popup modal style end */

        /* ========== TABLE FORMAT (readable headers, spacing, stripes) ========== */
        #ebay-table th,
        #ebay-table td {
            padding: 10px 12px !important;
            font-size: 13px;
            white-space: nowrap;
            border-color: #e9ecef !important;
            vertical-align: middle !important;
        }

        #ebay-table thead tr th {
            position: sticky;
            top: 0;
            background: #fff;
            z-index: 10;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            padding: 12px 10px !important;
            font-size: 12px;
            font-weight: 600;
            color: #212529;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            border-bottom: 2px solid #dee2e6 !important;
            min-height: 0;
            max-width: none;
        }

        /* Sticky header row: height follows vertical label length */
        #ebay-table thead th {
            height: auto;
            min-height: 0;
            max-width: none;
            padding: 8px 10px !important;
            text-align: center;
            vertical-align: middle !important;
        }

        #ebay-table thead th.va-th-v {
            vertical-align: bottom !important;
            padding: 4px 2px !important;
        }

        /* Body: Parent + SKU stay left-aligned */
        #ebay-table tbody td.va-td-parent {
            text-align: left;
        }

        #ebay-table td.skuColumn {
            text-align: left;
        }

        #ebay-table td.skuColumn .shopify-link-icon {
            position: relative;
            z-index: 5;
            pointer-events: auto;
            display: inline-flex;
            align-items: center;
            vertical-align: middle;
            cursor: pointer;
        }

        #ebay-table td.skuColumn .copy-sku-icon {
            position: relative;
            z-index: 5;
            pointer-events: auto;
        }

        /* Vertical headers: inner wrapper handles rotation (see .va-th-v-inner above) */
        #ebay-table thead th:not(.va-th-v) > div {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
        }

        #ebay-table thead th:not(.va-th-v) > div > div.d-flex:not(.dropdown-search-container) {
            writing-mode: horizontal-tb;
            text-orientation: mixed;
            transform: none;
            white-space: nowrap;
            margin: 0;
        }

        #ebay-table thead th:not(.va-th-v) > div > div.dropdown-search-container {
            margin-top: 6px;
            width: 100%;
            pointer-events: auto;
            z-index: 100;
            position: relative;
        }

        #ebay-table thead th:not(.va-th-v) > div > div.dropdown-search-container input {
            width: 100%;
            height: 28px;
            font-size: 12px;
            pointer-events: auto;
            cursor: text;
            user-select: auto;
            position: relative;
            z-index: 101;
        }

        #ebay-table thead th:not(.va-th-v) > div > div.dropdown-search-results {
            pointer-events: auto;
            z-index: 102;
        }

        /* Data rows: alternating stripe + hover */
        #ebay-table tbody tr {
            transition: background-color 0.15s ease;
        }

        #ebay-table tbody tr:nth-child(even) {
            background-color: #fafbfc;
        }

        #ebay-table tbody tr:hover {
            background-color: #f1f3f5;
        }

        #ebay-table tbody td {
            border-bottom: 1px solid #e9ecef !important;
            text-align: center;
        }

        /* Inputs inside table */
        #ebay-table .form-control {
            font-size: 13px;
            padding: 6px 10px;
            border-radius: 4px;
            border: 1px solid #ced4da;
        }

        #ebay-table .form-control:focus {
            border-color: #80bdff;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.15);
        }

    #ebay-table {
        color: #000 !important; /* Force dark black font */
    }
    
    /* Reason dropdown styling */
    .reason-select {
        min-width: 120px;
        font-size: 12px;
        padding: 4px 8px;
        border: 1px solid #ced4da;
        border-radius: 4px;
        background-color: #fff;
        cursor: pointer;
    }
    
    .reason-select:focus {
        border-color: #80bdff;
        outline: 0;
        box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
    }
    
    .reason-select option {
        padding: 4px 8px;
        background-color: #fff;
    }

    /* VERIFIED (verified stock #) + REASON: tighter columns */
    #ebay-table thead th[data-field="price"] {
        width: 52px;
        min-width: 48px;
        max-width: 60px;
    }

    #ebay-table thead th[data-field="roi"] {
        width: 72px;
        min-width: 68px;
        max-width: 84px;
    }

    #ebay-table td:has(.verified-stock-input) {
        width: 1%;
        max-width: 60px;
        padding-left: 4px !important;
        padding-right: 4px !important;
    }

    #ebay-table td:has(.reason-select) {
        width: 1%;
        max-width: 84px;
        padding-left: 4px !important;
        padding-right: 4px !important;
    }

    #ebay-table .verified-stock-input {
        min-width: 0;
        max-width: 100%;
        width: 100%;
        padding: 4px 6px;
        font-size: 12px;
    }

    #ebay-table .reason-select {
        min-width: 0;
        max-width: 100%;
        width: 100%;
        font-size: 11px;
        padding: 2px 4px;
    }

    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['page_title' => 'Verification & Adjustment', 'sub_title' => 'Inventory Management'])
    <!-- <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <button id="updateAllSkusBtn" class="btn btn-primary">
                        <i class="ri-refresh-line me-1"></i> Update All SKUs
                    </button>
                    <div id="updateStatus" class="mt-2"></div>
                </div>
            </div>
        </div>
    </div> -->
    <div class="row va-page">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <!-- Single toolbar: title → actions → filters (left to right) -->
                    <div class="va-controls-bar va-controls-filters d-flex flex-nowrap align-items-center mb-3 py-2 px-2 rounded border bg-light w-100">
                        <div class="d-flex flex-nowrap align-items-center gap-1 va-controls-actions-group flex-shrink-0">
                            <div class="btn-group time-navigation-group" role="group" aria-label="Parent navigation">
                                <button type="button" id="play-backward" class="btn btn-sm btn-light" title="Previous parent">
                                    <i class="fas fa-step-backward"></i>
                                </button>
                                <button type="button" id="play-pause" class="btn btn-sm btn-light" title="Show all products" style="display: none;">
                                    <i class="fas fa-pause"></i>
                                </button>
                                <button type="button" id="play-auto" class="btn btn-sm btn-light" title="Start parent navigation">
                                    <i class="fas fa-play"></i>
                                </button>
                                <button type="button" id="play-forward" class="btn btn-sm btn-light" title="Next parent">
                                    <i class="fas fa-step-forward"></i>
                                </button>
                            </div>
                            <button id="exportToGoogleSheets" class="btn btn-success btn-sm" title="Export CSV" aria-label="Export CSV">
                                <i class="fas fa-download"></i> CSV
                            </button>
                            <button id="activity-log-btn" class="btn btn-dark btn-sm" data-toggle="modal" data-target="#activityLogModal" title="Activity Log — All history by work date" aria-label="Activity Log">
                                <i class="fas fa-history"></i>
                            </button>
                        </div>
                        <div class="va-controls-divider flex-shrink-0" aria-hidden="true"></div>
                        <div class="va-controls-filters-grow d-flex flex-nowrap align-items-center flex-grow-1 min-w-0">
                            <div class="d-flex align-items-center va-controls-inner">
                                <select id="row-data-type" class="form-control form-control-sm va-input-sm" title="All">
                                    <option value="all">All</option>
                                    <option value="sku">SKU (Child)</option>
                                    <option value="parent">Parent</option>
                                </select>
                            </div>
                            <div class="d-flex align-items-center va-controls-inner">
                                <div class="dropdown-search-container w-100">
                                    <input type="text" class="form-control form-control-sm parent-search va-input-sm" placeholder="Parent..." id="parentSearch" title="Search parent" autocomplete="off">
                                    <div class="dropdown-search-results" id="parentSearchResults"></div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center va-controls-inner">
                                <div class="dropdown-search-container w-100">
                                    <input type="text" class="form-control form-control-sm sku-search va-input-sm" placeholder="SKU..." id="skuSearch" title="Search SKU" autocomplete="off">
                                    <div class="dropdown-search-results" id="skuSearchResults"></div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center va-controls-inner">
                                <select id="invFilter" class="form-control form-control-sm va-input-sm" title="Filter by Main-INV">
                                    <option value="">INV</option>
                                    <option value="0">0</option>
                                    <option value="0-30">0-30</option>
                                    <option value="gt30">&gt;30</option>
                                </select>
                            </div>
                            <div class="d-flex align-items-center va-controls-inner">
                                <select id="l30Filter" class="form-control form-control-sm va-input-sm" title="Filter by L30">
                                    <option value="">L30</option>
                                    <option value="0">0</option>
                                    <option value="0-30">0-30</option>
                                    <option value="gt30">&gt;30</option>
                                </select>
                            </div>
                            <div class="d-flex align-items-center va-controls-inner">
                                <select id="dilFilter" class="form-control form-control-sm va-input-sm" title="Filter by DIL color">
                                    <option value="">DIL</option>
                                    <option value="red">Red</option>
                                    <option value="green">Green</option>
                                    <option value="magenta">Magenta</option>
                                </select>
                            </div>
                            <div class="d-flex align-items-center va-controls-inner">
                                <select id="statusFilter" class="form-control form-control-sm va-input-sm" title="Filter by Product Master status">
                                    <option value="" selected>All status</option>
                                    <option value="active">&#128994; Active</option>
                                    <option value="inactive">&#128308; Inactive</option>
                                    <option value="dc">&#128308; DC</option>
                                    <option value="coming">&#128993; Coming</option>
                                    <option value="2bdc">&#128309; 2BDC</option>
                                    <option value="missing">No status</option>
                                </select>
                            </div>
                        </div>
                        <div class="d-flex align-items-center va-controls-status flex-shrink-0">
                            <button class="btn btn-outline-info btn-sm py-1 px-2 mr-1" type="button" id="verifiedDateFilterBtn" data-toggle="modal" data-target="#verifiedDateFilterModal" title="Filter by last verified date">
                                <i class="fas fa-calendar-alt"></i> <span class="va-btn-text">Date</span>
                            </button>
                            {{-- Hidden buttons keep existing verified-filter-btn logic; pie drives them --}}
                            <button type="button" id="filter-verified-green" class="verified-filter-btn d-none" data-status="green" aria-hidden="true" tabindex="-1">
                                <span id="green-count">0</span>
                            </button>
                            <button type="button" id="filter-verified-yellow" class="verified-filter-btn d-none" data-status="yellow" aria-hidden="true" tabindex="-1">
                                <span id="yellow-count">0</span>
                            </button>
                            <div class="va-verified-pie-wrap" id="va-verified-pie-wrap" title="Verified / Unverified — click a slice to filter">
                                <div id="va-verified-pie" role="img" aria-label="Verified vs Unverified pie chart"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Date filter modal -->
                    <div class="modal fade" id="verifiedDateFilterModal" tabindex="-1" role="dialog" aria-labelledby="verifiedDateFilterModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-sm modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header py-2">
                                    <h5 class="modal-title" id="verifiedDateFilterModalLabel">
                                        <i class="fas fa-calendar-alt mr-1"></i> Date filter
                                    </h5>
                                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                                <div class="modal-body">
                                    <p class="small text-muted mb-3">Filter by last verified date</p>
                                    <div class="form-group mb-2">
                                        <label for="verifiedDateFrom" class="small mb-1">From</label>
                                        <input type="date" id="verifiedDateFrom" class="form-control form-control-sm">
                                    </div>
                                    <div class="form-group mb-3">
                                        <label for="verifiedDateTo" class="small mb-1">To</label>
                                        <input type="date" id="verifiedDateTo" class="form-control form-control-sm">
                                    </div>
                                    <div id="verifiedDateFilterStatus" class="small text-muted mb-0"></div>
                                </div>
                                <div class="modal-footer py-2">
                                    <button type="button" id="clearVerifiedDateFilter" class="btn btn-secondary btn-sm">
                                        <i class="fas fa-times"></i> Clear
                                    </button>
                                    <button type="button" id="applyVerifiedDateFilter" class="btn btn-primary btn-sm">
                                        <i class="fas fa-check"></i> Apply
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Activity Log modal: all history by work date (top Activity Log button) -->
                    <div class="modal fade" id="activityLogModal" tabindex="-1" role="dialog" aria-labelledby="activityLogModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl activity-log-modal-wide">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="activityLogModalLabel">Activity Log — All history by work date</h5>
                                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                                <div class="modal-body p-0">
                                    <div class="activity-log-filter-bar p-3 mb-0" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                                        <div class="row g-2">
                                            <div class="col-md-3">
                                                <label for="activityLogFilterParent" class="form-label text-white small font-weight-600">Parent</label>
                                                <input type="text" id="activityLogFilterParent" class="form-control form-control-sm" placeholder="Search Parent...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="activityLogFilterSku" class="form-label text-white small font-weight-600">SKU</label>
                                                <input type="text" id="activityLogFilterSku" class="form-control form-control-sm" placeholder="Search SKU...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="activityLogFilterReason" class="form-label text-white small font-weight-600">Reason</label>
                                                <input type="text" id="activityLogFilterReason" class="form-control form-control-sm" placeholder="Search Reason...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="activityLogFilterPerson" class="form-label text-white small font-weight-600">Person</label>
                                                <input type="text" id="activityLogFilterPerson" class="form-control form-control-sm" placeholder="Search Person...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="activityLogFilterRemarks" class="form-label text-white small font-weight-600">Remarks</label>
                                                <input type="text" id="activityLogFilterRemarks" class="form-control form-control-sm" placeholder="Search Remarks...">
                                            </div>
                                        </div>
                                        <div class="row mt-2">
                                            <div class="col-12 text-end">
                                                <button id="activityLogClearFilters" class="btn btn-light btn-sm">
                                                    <i class="fas fa-times"></i> Clear filters
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-3 activity-log-table-wrap">
                                        <div class="table-responsive">
                                            <table class="table table-bordered table-sm mb-0" id="activityLogTable">
                                                <thead>
                                                    <tr>
                                                        <th>Parent</th>
                                                        <th>SKU</th>
                                                        <th>Verified</th>
                                                        <th>Adjusted</th>
                                                        <th><span id="activityLossGainTotal" class="badge bg-primary">0</span> Loss/Gain</th>
                                                        <th>Reason</th>
                                                        <th>Approved By</th>
                                                        <th>Approved</th>
                                                        <th class="activity-log-remarks-col">Remarks</th>
                                                    </tr>
                                                </thead>
                                                <tbody></tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- History modal (used by Activity Logs column and history icon) -->
                    <div class="modal fade" id="skuHistoryModal" tabindex="-1" aria-labelledby="skuHistoryModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                            <div class="modal-header d-flex justify-content-between align-items-center">
                                <h5 class="modal-title" id="skuHistoryModalLabel">Adjustment History</h5>
                                <div class="d-flex align-items-center">
                                    <a href="#" id="shopifyInventoryLink" target="_blank" class="btn btn-success btn-sm me-2" style="display: none;">
                                        <i class="fas fa-external-link-alt"></i> View in Shopify
                                    </a>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                            </div>
                            <div class="modal-body" id="sku-history-content">
                                Loading...
                            </div>
                            </div>
                        </div>
                    </div>

                        <!-- <div id="zeroInvLabel" style="background-color: #d0e7ff; color: #004080; font-size: 14px; font-weight: 600; padding: 6px 12px; border-radius: 6px; display: inline-block; margin-bottom: 10px;"> -->
                            <!-- Will be filled by JS -->
                        <!-- </div> -->

                            <!-- <div class="form-inline">
                                <div class="form-group mr-2">
                                    <label for="row-data-type" class="mr-2">Data Type:</label>
                                    <select id="row-data-type" class="form-control form-control-sm">
                                        <option value="all">All</option>
                                        <option value="sku">SKU (Child)</option>
                                        <option value="parent">Parent</option>
                                    </select>
                                </div>
                            </div> -->
                        <!-- <div>
                            <div class="form-group mr-2 custom-dropdown">
                                <button id="hideColumnsBtn" class="btn btn-sm btn-outline-secondary">
                                    Hide Columns
                                </button>
                                <div class="custom-dropdown-menu" id="columnToggleMenu">
                                </div>
                            </div>
                            <div class="form-group">
                                <button id="showAllColumns" class="btn btn-sm btn-outline-secondary">
                                    Show All
                                </button>
                            </div>
                        </div> -->

                        <!-- Search on right -->
                        <!-- <div class="form-inline">
                            <div class="form-group">
                                <label for="search-input" class="mr-2">Search:</label>
                                <input type="text" id="search-input" class="form-control form-control-sm"
                                    placeholder="Search all columns">
                            </div>
                        </div> -->
                    </div>

                   

                    <div class="table-container">
                        <table class="custom-resizable-table" id="ebay-table">
                            <thead>
                                <tr>
                                    <th data-field="bulk-select" style="width: 50px; text-align: center;">
                                        <input type="checkbox" id="select-all-checkbox" title="Select All">
                                    </th>
                                    <th data-field="sl_no" class="va-th-v">
                                        <div class="va-th-v-inner">IMAGES <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="Parent" class="horizontal-header va-th-v">
                                        <div class="va-th-v-inner">
                                            <div class="header-text">
                                                <span class="sortable-header">PARENT <span class="sort-arrow">↓</span></span>
                                            </div>
                                        </div>
                                    </th>
                                    <th data-field="P" class="text-center va-th-v" style="width: 36px;">
                                        <div class="va-th-v-inner">P <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="SKU" class="horizontal-header va-th-v">
                                        <div class="va-th-v-inner">
                                            <div class="header-text sortable">
                                                SKU <span class="sort-arrow">↓</span>
                                            </div>
                                        </div>
                                    </th>
                                    <th data-field="STATUS" class="va-th-v" title="Product Master status">
                                        <div class="va-th-v-inner">STATUS <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="r&a" class="hide-column va-th-v">
                                        <div class="va-th-v-inner">R&amp;A <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="INV" class="va-th-v">
                                        <div class="va-th-v-inner">Main <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="L30" class="va-th-v">
                                        <div class="va-th-v-inner">L30 <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="DIL" class="va-th-v">
                                        <div class="va-th-v-inner">DIL <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="AVAILABLE_TO_SELL" class="va-th-v">
                                        <div class="va-th-v-inner">AVL SELL <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="COMMITTED" class="va-th-v">
                                        <div class="va-th-v-inner">Commit <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="UNAVAILABLE" data-no-column-toggle="1" class="hide-column va-th-v unavailable-col-header" title="Shopify: reserved + damaged + safety stock + quality control">
                                        <div class="va-th-v-inner">UNAVAIL <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="INCOMING" data-no-column-toggle="1" class="hide-column va-th-v incoming-col-header">
                                        <div class="va-th-v-inner">INCOMING <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="ON_HAND" data-no-column-toggle="1" class="hide-column va-th-v on-hand-col-header">
                                        <div class="va-th-v-inner">ON HAND <span class="sort-arrow">↓</span></div>
                                    </th>
                                    <th data-field="price" class="va-th-v">
                                        <div class="va-th-v-inner">VERIFIED <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="pft" class="va-th-v">
                                        <div class="va-th-v-inner">TO ADJUST <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="roi" class="horizontal-header va-th-v">
                                        <div class="va-th-v-inner">
                                            <div class="header-text">REASON <span class="sort-arrow"></span></div>
                                        </div>
                                    </th>
                                    <th data-field="remark" class="horizontal-header va-th-v">
                                        <div class="va-th-v-inner">
                                            <div class="header-text remarks-input">REMARK <span class="sort-arrow"></span></div>
                                        </div>
                                    </th>
                                    <th data-field="tacos" class="va-th-v">
                                        <div class="va-th-v-inner">ACCEPT <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="shopify_push" class="text-center va-th-v" style="min-width: 88px; white-space: nowrap;" title="Shopify Push Pull status. Yellow = pending, green tick = done, red cross = not done / failed.">
                                        <div class="va-th-v-inner">Push Pull <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="tacos" class="va-th-v" style="display: none;">
                                        <div class="va-th-v-inner">ADJ HISTORY <span class="sort-arrow"></span></div>
                                    </th>
                                    <!-- <th data-field="tacos" style="vertical-align: middle; white-space: nowrap;">
                                        <div class="d-flex flex-column align-items-center">
                                            <div class="d-flex align-items-center">
                                                APPR-IH <span class="sort-arrow">↓</span>
                                            </div>
                                        </div>
                                    </th> -->
                                    <th data-field="cvr" class="va-th-v">
                                        <div class="va-th-v-inner">ADJ QTY <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="ad cost/ pc" class="va-th-v">
                                        <div class="va-th-v-inner"><span id="lossGainHeader">LOSS/GAIN</span> <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="ad cost/ pc" class="va-th-v">
                                        <div class="va-th-v-inner">VERIFIED <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="lastVerifiedQty" class="va-th-v" title="Last verified quantity from adjustment history">
                                        <div class="va-th-v-inner">LAST QTY <span class="sort-arrow"></span></div>
                                    </th>
                                    <th data-field="activityLog" class="va-merged-log-header va-th-v" style="min-width: 88px;" title="User and history date — click text to open activity log">
                                        <div class="va-th-v-inner">LOG <span class="sort-arrow"></span></div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Data will be populated by JavaScript -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination controls -->
                    <div class="pagination-controls mt-2">
                        <div class="form-group"> 
                            <span id="visible-rows" class="badge badge-light" style="color: #dc3545;">Showing 1-25 of
                                150</span>
                        </div>
                        <button id="first-page" class="btn btn-sm btn-outline-secondary mr-1">First</button>
                        <button id="prev-page" class="btn btn-sm btn-outline-secondary mr-1">Previous</button>
                        <span id="page-info" class="mx-2">Page 1 of 6</span>
                        <button id="next-page" class="btn btn-sm btn-outline-secondary ml-1">Next</button>
                        <button id="last-page" class="btn btn-sm btn-outline-secondary ml-1">Last</button>
                    </div>

                    <div id="data-loader" class="card-loader-overlay va-loader-overlay" style="display: none;">
                        <div class="loader-content">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <div class="loader-text">Loading data...</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!--for popup modal script-->
    <script>
        flatpickr("#duration", {
            enableTime: true,
            mode: "range",
            dateFormat: "M d, Y h:i K"
        });
    </script>

    <script>
        document.body.style.zoom = "80%";
        $(document).ready(function() {
            // --- OPTIMIZATION: CSRF, debounced search, escapeHtml for XSS, cached product master (controller), external CSS ---
            // Global AJAX setup for CSRF token
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                beforeSend: function(xhr, settings) {
                    // Only add CSRF token for non-GET requests
                    if (settings.type !== 'GET') {
                        var token = $('meta[name="csrf-token"]').attr('content');
                        if (token) {
                            xhr.setRequestHeader('X-CSRF-TOKEN', token);
                        }
                    }
                },
                error: function(xhr, status, error) {
                    // Handle CSRF token mismatch errors globally
                    if (xhr.status === 419) {
                        console.error('CSRF token mismatch detected. The page may need to be refreshed.');
                        alert('Your session has expired. The page will now reload to refresh your session.');
                        location.reload();
                    }
                }
            });

            // Function to refresh CSRF token (can be called manually if needed)
            window.refreshCSRFToken = function() {
                return $.ajax({
                    url: '{{ route("verify-adjust") }}',
                    type: 'GET',
                    success: function(response) {
                        // Extract and update CSRF token from response
                        var html = $(response);
                        var newToken = html.find('meta[name="csrf-token"]').attr('content');
                        if (newToken) {
                            $('meta[name="csrf-token"]').attr('content', newToken);
                            console.log('CSRF token refreshed successfully');
                        }
                    },
                    error: function() {
                        console.error('Failed to refresh CSRF token');
                    }
                });
            };

            // Periodically refresh CSRF token (every 30 minutes) to prevent timeout issues
            setInterval(function() {
                window.refreshCSRFToken();
            }, 30 * 60 * 1000); // 30 minutes

            $('#updateAllSkusBtn').click(function() {
                // Disable button and show loading state
                $(this).prop('disabled', true);
                $(this).html('<i class="ri-loader-4-line me-1"></i> Updating...');
                $('#updateStatus').html(
                '<div class="alert alert-info">Updating SKUs, please wait...</div>');

                // Get CSRF token from meta tag
                const csrfToken = $('meta[name="csrf-token"]').attr('content');

                // Make AJAX request
                $.ajax({
                    url: '/update-all-ebay-skus',
                    type: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken
                    },
                    data: {
                        _token: csrfToken
                    },
                    success: function(response) {
                        $('#updateStatus').html(`
                            <div class="alert alert-success">
                                ${response.message}<br>
                                Total updated: ${response.total_updated} SKUs
                            </div>
                        `);
                    },
                    error: function(xhr) {
                        let errorMsg = 'An error occurred';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        $('#updateStatus').html(`
                            <div class="alert alert-danger">
                                ${errorMsg}
                            </div>
                        `);
                    },
                    complete: function() {
                        $('#updateAllSkusBtn').prop('disabled', false);
                        $('#updateAllSkusBtn').html(
                            '<i class="ri-refresh-line me-1"></i> Update All SKUs');
                    }
                });
            });

            // Cache system
            const ebayDataCache = {
                cache: {},

                set: function(id, data) {
                    this.cache[id] = JSON.parse(JSON.stringify(data));
                },

                get: function(id) {
                    return this.cache[id] ? JSON.parse(JSON.stringify(this.cache[id])) : null;
                },

                updateField: function(id, field, value) {
                    if (this.cache[id]) {
                        this.cache[id][field] = value;
                    }
                },

                clear: function() {
                    this.cache = {};
                }
            };

            // Clear cache on page load
            window.addEventListener('load', function() {
                ebayDataCache.clear();
            });

            // Current state
            let currentPage = 1;
            let rowsPerPage = 25;
            let currentSort = {
                field: null,
                direction: 1
            };
            let tableData = [];
            let filteredData = [];
            let isResizing = false;
            let isLoading = false;
            let isEditMode = false;
            let currentEditingElement = null;
            let isNavigationActive = false; // Add this line

            // Parent Navigation System
            let currentParentIndex = -1; // -1 means showing all products
            let uniqueParents = [];
            let isPlaying = false;
            let allData = []; 

            // Define status indicator fields for different modal types
            // const statusIndicatorFields = {
            //     'price view': ['PFT %', 'TPFT', 'ROI%', 'Spft%', 'a+spft', 'a+ROI'],
            //     'advertisement view': [
            //         'KwCtrL60', 'KwCtrL30', 'KwCtrL7',
            //         'KwAcosL60', 'KwAcosL30', 'KwAcosL7',
            //         'KwCvrL30', 'KwCvrL7',
            //         'Ub 7', 'Ub yes',
            //         'PmtCtrL30', 'PmtCtrL7',
            //         'PmtAcosL30', 'PmtAcosL7',
            //         'PmtCvrL30', 'PmtCvrL7',
            //         'Pmt%',
            //         'TacosL30'
            //     ],
            //     'conversion view': ['SCVR', 'KwCvrL60', 'KwCvrL30', 'KwCvrL7', 'PmtCvrL30', 'PmtCvrL7'],
            //     'visibility view': ['KwCtrL60', 'KwCtrL30', 'KwCtrL7', 'PmtCtrL30', 'PmtCtrL7']
            // };

            // Filter state
            const state = {
                filters: {
                    'Dil%': 'all',
                    'E Dil%': 'all',
                    'OV CLICKS L30': 'all',
                    'PFT %': 'all',
                    'Roi': 'all',
                    'Tacos30': 'all',
                    'SCVR': 'all',
                    'entryType': 'all'
                }
            };

            // Modal System
            const ModalSystem = {
                modals: [],
                zIndex: 1050,

                createModal: function(id, title, content) {
                    // Remove existing modal if it exists
                    let existingModal = document.getElementById(id);
                    if (existingModal) {
                        existingModal.remove();
                        this.modals = this.modals.filter(m => m.id !== id);
                    }

                    // Create modal element
                    const modalElement = document.createElement('div');
                    modalElement.id = id;
                    modalElement.className = 'custom-modal fade';
                    modalElement.style.zIndex = this.zIndex++;

                    // Set modal HTML
                    modalElement.innerHTML = `
                        <div class="custom-modal-dialog">
                            <div class="custom-modal-content">
                                <div class="custom-modal-header">
                                    <h5 class="custom-modal-title">${title}</h5>
                                    <button type="button" class="custom-modal-close" data-modal-id="${id}">&times;</button>
                                </div>
                                <div class="custom-modal-body">${content}</div>
                            </div>
                        </div>
                    `;

                    document.body.appendChild(modalElement);

                    // Store modal reference
                    const modal = {
                        id: id,
                        element: modalElement,
                        zIndex: modalElement.style.zIndex
                    };
                    this.modals.push(modal);

                    // Setup events after a brief delay to ensure DOM is ready
                    setTimeout(() => {
                        this.setupModalEvents(modal);
                    }, 50);

                    return modal;
                },

                setupModalEvents: function(modal) {
                    const modalElement = modal.element;

                    // Find close button
                    const closeBtn = modalElement.querySelector('.custom-modal-close');
                    if (!closeBtn) {
                        console.error('Close button not found in modal', modal.id);
                        return;
                    }

                    // Setup close button click
                    closeBtn.addEventListener('click', (e) => {
                        e.preventDefault();
                        this.closeModal(modal.id);
                    });

                    // Make draggable
                    this.makeDraggable(modalElement);
                },

                makeDraggable(modalElement) {
                    if (!modalElement) {
                        console.error('Modal element not found');
                        return;
                    }

                    const header = modalElement.querySelector('.custom-modal-header');
                    const dialog = modalElement.querySelector('.custom-modal-dialog');

                    if (!header || !dialog) {
                        console.error('Could not find modal elements', {
                            header,
                            dialog
                        });
                        return;
                    }

                    let isDragging = false;
                    let startX, startY, initialLeft, initialTop;

                    const downHandler = (e) => {
                        if (e.button !== 0 || $(e.target).is('input, select, textarea, button, a')) return;

                        isDragging = true;
                        startX = e.clientX;
                        startY = e.clientY;

                        // Get current position
                        const rect = dialog.getBoundingClientRect();
                        initialLeft = rect.left;
                        initialTop = rect.top;

                        // Prevent text selection during drag
                        document.body.style.userSelect = 'none';
                        document.body.style.cursor = 'grabbing';

                        e.preventDefault();
                    };

                    const moveHandler = (e) => {
                        if (!isDragging) return;

                        // Calculate new position
                        const dx = e.clientX - startX;
                        const dy = e.clientY - startY;

                        // Apply new position
                        dialog.style.left = `${initialLeft + dx}px`;
                        dialog.style.top = `${initialTop + dy}px`;
                    };

                    const upHandler = () => {
                        if (!isDragging) return;

                        isDragging = false;
                        document.body.style.userSelect = '';
                        document.body.style.cursor = '';
                    };

                    // Add event listeners
                    header.addEventListener('mousedown', downHandler);
                    document.addEventListener('mousemove', moveHandler);
                    document.addEventListener('mouseup', upHandler);

                    // Store references for cleanup
                    modalElement._dragHandlers = {
                        downHandler,
                        moveHandler,
                        upHandler
                    };
                },

                cleanupDragHandlers(modalElement) {
                    if (!modalElement || !modalElement._dragHandlers) return;

                    const {
                        downHandler,
                        moveHandler,
                        upHandler
                    } = modalElement._dragHandlers;
                    const header = modalElement.querySelector('.custom-modal-header');

                    if (header) {
                        header.removeEventListener('mousedown', downHandler);
                    }

                    document.removeEventListener('mousemove', moveHandler);
                    document.removeEventListener('mouseup', upHandler);

                    // Reset cursor and selection
                    document.body.style.userSelect = '';
                    document.body.style.cursor = '';

                    delete modalElement._dragHandlers;
                },

                bringToFront: function(modal) {
                    modal.element.style.zIndex = this.zIndex++;
                    modal.zIndex = modal.element.style.zIndex;
                },

                showModal: function(id) {
                    const modal = this.modals.find(m => m.id === id);
                    if (!modal) return;

                    this.bringToFront(modal);

                    // Show modal
                    modal.element.classList.add('show');
                    modal.element.style.display = 'block';

                    // Show close all button if we have modals
                    if (this.modals.length > 0) {
                        $('#close-all-modals').show();
                    }
                },

                closeModal: function(id) {
                    const modalIndex = this.modals.findIndex(m => m.id === id);
                    if (modalIndex === -1) return;

                    const modal = this.modals[modalIndex];
                    this.cleanupDragHandlers(modal.element);
                    modal.element.classList.remove('show');

                    setTimeout(() => {
                        modal.element.style.display = 'none';

                        // Remove from array
                        this.modals.splice(modalIndex, 1);

                        // Hide close all button if no modals left
                        if (this.modals.length === 0) {
                            $('#close-all-modals').hide();
                        }
                    }, 300);
                },
                closeAllModals: function() {
                    // Close all modals from last to first to prevent z-index issues
                    while (this.modals.length > 0) {
                        const modal = this.modals.pop();
                        this.cleanupDragHandlers(modal.element);
                        modal.element.classList.remove('show');
                        setTimeout(() => {
                            modal.element.style.display = 'none';
                        }, 50);
                    }
                    $('#close-all-modals').hide();
                }
            };
            // Close all modals button handler
            $('#close-all-modals').on('click', function() {
                ModalSystem.closeAllModals();
            });

            function rebuildUniqueParents() {
                // Same approach as CP Master: unique Parent values from loaded table data
                uniqueParents = [...new Set(
                    tableData
                        .map(item => item.Parent)
                        .filter(parent => parent !== undefined && parent !== null && String(parent).trim() !== '')
                )];
            }

            function initPlaybackControls() {
                rebuildUniqueParents();

                // Bind once (avoid stacked handlers if init runs again)
                $('#play-forward').off('click').on('click', nextParent);
                $('#play-backward').off('click').on('click', previousParent);
                $('#play-pause').off('click').on('click', stopNavigation);
                $('#play-auto').off('click').on('click', startNavigation);

                updateButtonStates();
            }

            // Start navigation (Play) — same behavior as CP Master
            function startNavigation() {
                rebuildUniqueParents();
                if (uniqueParents.length === 0) return;

                isNavigationActive = true;
                currentParentIndex = 0;

                showCurrentParent();

                // Use flex (not jQuery .show()) so it matches .time-navigation-group button layout
                $('#play-auto').hide();
                $('#play-pause').css('display', 'flex').removeClass('btn-light');

                updateButtonStates();
            }

            // Stop navigation (Pause) — show all products again
            function stopNavigation() {
                isNavigationActive = false;
                currentParentIndex = -1;

                $('#play-pause').hide();
                $('#play-auto')
                    .css('display', 'flex')
                    .removeClass('btn-success btn-warning btn-danger')
                    .addClass('btn-light');

                filteredData = tableData.filter(item => itemMatchesStatusFilter(item));
                currentPage = 1;
                renderTable();
                calculateTotals();
                updateButtonStates();
            }

            function nextParent() {
                if (!isNavigationActive) return;
                if (currentParentIndex >= uniqueParents.length - 1) return;

                currentParentIndex++;
                showCurrentParent();
            }

            function previousParent() {
                if (!isNavigationActive) return;
                if (currentParentIndex <= 0) return;

                currentParentIndex--;
                showCurrentParent();
            }

            function showCurrentParent() {
                if (!isNavigationActive || currentParentIndex === -1) return;

                const currentParent = uniqueParents[currentParentIndex];
                filteredData = tableData.filter(item => item.Parent === currentParent);

                currentPage = 1;
                renderTable();
                calculateTotals();
                updateButtonStates();
            }

            function updateButtonStates() {
                $('#play-backward').prop(
                    'disabled',
                    !isNavigationActive || currentParentIndex <= 0
                );

                $('#play-forward').prop(
                    'disabled',
                    !isNavigationActive || currentParentIndex >= uniqueParents.length - 1
                );

                $('#play-auto').attr(
                    'title',
                    isNavigationActive ? 'Show all products' : 'Start parent navigation'
                );
                $('#play-pause').attr('title', 'Stop navigation and show all');
                $('#play-forward').attr('title', 'Next parent');
                $('#play-backward').attr('title', 'Previous parent');

                if (isNavigationActive) {
                    $('#play-forward, #play-backward')
                        .removeClass('btn-light')
                        .addClass('btn-primary');
                } else {
                    $('#play-forward, #play-backward')
                        .removeClass('btn-primary')
                        .addClass('btn-light');
                }
            }

            function checkParentRAStatus() {
                // Kept for R&A edit handlers; play/pause no longer depends on R&A coloring (CP Master style)
                if (!isNavigationActive || currentParentIndex === -1) return;

                const currentParent = uniqueParents[currentParentIndex];
                const parentRows = tableData.filter(item => item.Parent === currentParent);
                if (parentRows.length === 0) return;

                let checkedCount = 0;
                let totalRows = 0;

                parentRows.forEach(row => {
                    const ra = row['R&A'];
                    totalRows++;
                    if (ra === true || ra === 'true' || ra === 1 || ra === '1') {
                        checkedCount++;
                    }
                });

                const $activeButton = $('#play-pause').is(':visible') ? $('#play-pause') : $('#play-auto');
                $activeButton.removeClass('btn-success btn-warning btn-danger btn-light');

                if (checkedCount === 0) {
                    $activeButton.addClass('btn-danger');
                } else if (checkedCount === totalRows) {
                    $activeButton.addClass('btn-success');
                } else {
                    $activeButton.addClass('btn-warning');
                }
            }

            // Initialize everything
            function initTable() {
                loadData().then(() => {
                    // Keep R&A column hidden (not used by play/pause — CP Master style parent navigation)
                    $('th[data-field="r&a"]').addClass('hide-column');
                    renderTable();
                    initResizableColumns();
                    initSorting();
                    initPagination();
                    initColumnToggle();
                    initFilters();
                    calculateTotals();
                    initEnhancedDropdowns();
                    initManualDropdowns();
                    initModalTriggers();
                    initPlaybackControls();
                    initRAEditHandlers();

                });
            }

            // Initialize modal triggers
            function initModalTriggers() {
                $(document).on('click', '.wmpnm-view-trigger', function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    const rawData = $(this).data('item');
                    if (rawData) {
                        openModal(rawData, 'WMPNM view');
                    } else {
                        console.error("No data found for WMPNM view");
                    }
                });

                $(document).on('click', '.ad-view-trigger', function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    const rawData = $(this).data('item');
                    if (rawData) {
                        openModal(rawData, 'visibility view');
                    } else {
                        console.error("No data found for Visibility view");
                    }
                });

                $(document).on('click', '.price-view-trigger', function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    const rawData = $(this).data('item');
                    if (rawData) {
                        openModal(rawData, 'price view');
                    } else {
                        console.error("No data found for Price view");
                    }
                });

                $(document).on('click', '.advertisement-view-trigger', function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    const rawData = $(this).data('item');
                    if (rawData) {
                        openModal(rawData, 'advertisement view');
                    } else {
                        console.error("No data found for Advertisement view");
                    }
                });

                $(document).on('click', '.conversion-view-trigger', function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    const rawData = $(this).data('item');
                    if (rawData) {
                        openModal(rawData, 'conversion view');
                    } else {
                        console.error("No data found for Conversion view");
                    }
                });
            }

            

            // $(document).ready(function () {
            //     loadData().then((data) => {
            //         renderTable(data); 
            //     });
            // });

            function formatApprovedAt(rawDate) {
                if (!rawDate) return '-';

                const dateObj = new Date(rawDate);
                if (isNaN(dateObj)) return '-';

                const day = dateObj.getDate(); // no leading zero: 1 Apr
                const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun",
                                    "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                const month = monthNames[dateObj.getMonth()];

                let hours = dateObj.getHours();
                const minutes = dateObj.getMinutes().toString().padStart(2, '0');
                const ampm = hours >= 12 ? 'PM' : 'AM';
                hours = hours % 12 || 12;

                const datePart = `${day} ${month}`;
                const timePart = `${hours}:${minutes} ${ampm}`;

                return `<div style="line-height:1.3">${datePart}<br><small>${timePart}</small></div>`;
            }

            // Format date/time for display (returns string format: "1 Apr, 7:15 PM")
            function formatOhioTime(rawDate) {
                if (!rawDate) return '';

                const dateObj = new Date(rawDate);
                if (isNaN(dateObj)) return '';

                const day = dateObj.getDate(); // no leading zero: 1 Apr
                const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun",
                                    "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                const month = monthNames[dateObj.getMonth()];

                let hours = dateObj.getHours();
                const minutes = dateObj.getMinutes().toString().padStart(2, '0');
                const ampm = hours >= 12 ? 'PM' : 'AM';
                hours = hours % 12 || 12;

                return `${day} ${month}, ${hours}:${minutes} ${ampm}`;
            }

            /** History-log date only: "1 Apr" */
            function formatHistoryDate(rawDate) {
                if (!rawDate) return '';
                const dateObj = new Date(rawDate);
                if (isNaN(dateObj)) return String(rawDate);
                const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun",
                                    "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                return `${dateObj.getDate()} ${monthNames[dateObj.getMonth()]}`;
            }

            /**
             * Normalize history timestamps for display as "1 Apr, 7:15 PM".
             * Accepts ISO strings or already-formatted "d M Y, h:i A" values from the API.
             */
            function formatHistoryLogDateTime(raw) {
                if (raw == null || raw === '' || raw === '-') return '-';
                const s = String(raw).trim();
                // Already short form
                if (/^\d{1,2} [A-Za-z]{3}, /.test(s)) return s;
                // API style: "04 Aug 2026, 07:15 PM" or with timezone suffix
                const m = s.match(/^(\d{1,2})\s+([A-Za-z]{3})\s+\d{4},\s*(.+)$/);
                if (m) {
                    return `${parseInt(m[1], 10)} ${m[2]}, ${m[3].replace(/\s+[A-Z]{2,4}$/, '').trim()}`;
                }
                const parsed = formatOhioTime(s);
                return parsed || s;
            }

            /** Escape for HTML attributes (SKUs with inch mark e.g. WF 8"-890 2PC break value="..." otherwise). */
            function escAttr(s) {
                if (s == null) return '';
                return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            }

            function normalizeShopifyStoreHost(domain) {
                if (!domain) return '';
                return String(domain).trim().replace(/^https?:\/\//i, '').replace(/\/+$/, '');
            }

            /** Exact SKU filter — matches transit container / Shopify Admin inventory search. */
            function buildShopifyAdminInventoryUrl(sku) {
                const host = normalizeShopifyStoreHost('{{ config("services.shopify.store_url") }}');
                const skuText = String(sku || '').trim();
                if (!host || !skuText) return '';
                const query = 'sku:"' + skuText.replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '"';
                return 'https://' + host + '/admin/products/inventory?query=' + encodeURIComponent(query);
            }

            function shopifyLinkIconHtml(sku) {
                const url = buildShopifyAdminInventoryUrl(sku);
                if (!url) {
                    return '';
                }
                return `<a href="${escAttr(url)}" target="_blank" rel="noopener noreferrer" class="shopify-link-icon" data-shopify-url="${escAttr(url)}" title="View in Shopify" style="margin-left: 8px; color: #28a745; text-decoration: none;"><i class="fas fa-external-link-alt"></i></a>`;
            }

            function shopifyPushTimeLabel(isoOrStr) {
                if (!isoOrStr) return '';
                const t = new Date(isoOrStr);
                if (isNaN(t)) return String(isoOrStr);
                return formatOhioTime(t);
            }

            /**
             * Single Push/Pull status icon:
             * pending → yellow dot, success → green tick, failed → red cross, loading → spinner
             */
            function shopifyStatusIcon(kind, status, title) {
                let icon = 'fa-circle';
                let cls = 'va-pp-pending';
                let label = title || (kind === 'pull' ? 'Pull pending' : 'Push pending');

                if (status === 'loading') {
                    icon = 'fa-spinner fa-spin';
                    cls = 'va-pp-loading text-primary';
                    label = title || (kind === 'pull' ? 'Pulling from Shopify…' : 'Pushing to Shopify…');
                } else if (status === 'success' || status === 'na') {
                    icon = 'fa-check';
                    cls = 'va-pp-done text-success';
                    label = title || (kind === 'pull'
                        ? 'Pull done'
                        : (status === 'na' ? 'No Shopify change (0 adjustment)' : 'Push done'));
                } else if (status === 'failed') {
                    icon = 'fa-times';
                    cls = 'va-pp-failed text-danger';
                    label = title || (kind === 'pull' ? 'Pull not done' : 'Push not done');
                }

                return '<span class="va-pp-dot va-pp-' + kind + ' ' + cls + '" title="' + escAttr(label) + '" aria-label="' + escAttr(label) + '">' +
                    '<i class="fas fa-2x ' + icon + '"></i></span>';
            }

            /** Two indicators: Push + Pull (yellow dots by default). */
            function shopifyPushPullMarkup(pushStatus, pullStatus, pushErr, pullErr, succeededAt) {
                let pushTitle = null;
                if (pushStatus === 'success') {
                    const when = shopifyPushTimeLabel(succeededAt);
                    pushTitle = when ? 'Push done · ' + when : 'Push done';
                } else if (pushStatus === 'failed') {
                    const msg = (pushErr == null || pushErr === '') ? 'Push not done / failed' : String(pushErr).trim();
                    pushTitle = msg.slice(0, 500);
                } else if (pushStatus === 'na') {
                    pushTitle = 'No Shopify change (0 adjustment) · record saved';
                } else if (pushStatus === 'loading') {
                    pushTitle = 'Pushing to Shopify…';
                } else if (pushStatus === 'pending') {
                    pushTitle = (pushErr == null || pushErr === '')
                        ? 'Shopify is busy. Automatic retry is running.'
                        : String(pushErr).trim().slice(0, 500);
                }

                let pullTitle = null;
                if (pullStatus === 'success') {
                    pullTitle = 'Pull done · inventory refreshed from Shopify';
                } else if (pullStatus === 'failed') {
                    const msg = (pullErr == null || pullErr === '') ? 'Pull not done / failed' : String(pullErr).trim();
                    pullTitle = msg.slice(0, 500);
                } else if (pullStatus === 'loading') {
                    pullTitle = 'Pulling from Shopify…';
                }

                return '<span class="va-shopify-push va-pp-pair d-inline-flex align-items-center justify-content-center">' +
                    shopifyStatusIcon('push', pushStatus || 'pending', pushTitle) +
                    shopifyStatusIcon('pull', pullStatus || 'pending', pullTitle) +
                    '</span>';
            }

            function shopifyPushMarkupFromState(status, err, succeededAt, pullStatus, pullErr) {
                // Always show both dots (pending yellow when unknown)
                return shopifyPushPullMarkup(status || 'pending', pullStatus || 'pending', err, pullErr, succeededAt);
            }

            function shopifyPushLoadingHtml(phase) {
                if (phase === 'pull') {
                    return shopifyPushPullMarkup('success', 'loading', null, null, null);
                }
                return shopifyPushPullMarkup('loading', 'pending', null, null, null);
            }

            function setRowShopifyPushUi($row, status, err, succeededAt, pullStatus, pullErr) {
                if ($row.is('.parent-row')) {
                    return;
                }
                const $cell = $row.find('td.va-shopify-push-col');
                if (!$cell.length) {
                    return;
                }
                $cell.html(shopifyPushMarkupFromState(status, err, succeededAt, pullStatus, pullErr));
            }

            function setRowShopifyPullUi($row, pullStatus, pullErr) {
                if ($row.is('.parent-row')) {
                    return;
                }
                const $cell = $row.find('td.va-shopify-push-col');
                if (!$cell.length) {
                    return;
                }
                const $push = $cell.find('.va-pp-push');
                const pushStatus = $push.hasClass('va-pp-done')
                    ? 'success'
                    : ($push.hasClass('va-pp-failed') ? 'failed' : ($push.hasClass('va-pp-loading') ? 'loading' : 'pending'));
                const pushTitle = $push.attr('title') || null;
                // Preserve push success time title; rebuild pair
                const skuKey = String($row.find('.sku-hidden').val() || '').trim();
                let pushErr = null;
                let succeededAt = null;
                let storedPush = pushStatus;
                [tableData, filteredData].forEach(function (arr) {
                    const j = arr.findIndex(function (it) { return String(it.SKU || '').trim() === skuKey; });
                    if (j !== -1) {
                        storedPush = arr[j].SHOPIFY_PUSH_STATUS || storedPush;
                        pushErr = arr[j].SHOPIFY_PUSH_ERROR || null;
                        succeededAt = arr[j].SHOPIFY_PUSH_AT || null;
                        arr[j].SHOPIFY_PULL_STATUS = pullStatus || null;
                        arr[j].SHOPIFY_PULL_ERROR = pullErr || null;
                    }
                });
                $cell.html(shopifyPushPullMarkup(storedPush || pushStatus, pullStatus || 'pending', pushErr, pullErr, succeededAt));
                if (pushTitle && storedPush === 'success') {
                    // keep richer title from previous render when available
                }
            }

            // Load data from server
            function loadData() {
                showLoader();
                
                return $.ajax({
                    url: '/verification-adjustment-data-view',
                    type: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        if (response && response.data) {
                            console.log('FULL API RESPONSE:', response);

                            tableData = response.data.map((item, index) => {
                                const INV = parseFloat(item.INV) || 0;
                                const L30 = parseFloat(item.L30) || 0;
                                let DIL = 0;

                                if (INV > 0 && L30 === 0) {
                                    DIL = 0;
                                } else if (INV !== 0) {
                                    DIL = (L30 / INV).toFixed(2);
                                }
                                
                                return {
                                    // sl_no: index + 1, // Serial number
                                    IMAGE_URL: item.IMAGE_URL || '',
                                    Parent: item.Parent || item.parent || item.parent_asin || item.Parent_ASIN || '(No Parent)',
                                    // SKU: item['SKU'] || '', // Normalize SKU field
                                    SKU: (item.sku || item.SKU || '').toString().trim(), // Normalize SKU field (support both keys)
                                    SHOPIFY_SKU: (item.shopify_sku || item.SHOPIFY_SKU || '').toString().trim(),
                                    TITLE: item['TITLE'] || '', // Title field from the sheet
                                    STATUS: (item.status ?? item.STATUS ?? '').toString().trim(), // Product Master status (Active / Inactive / DC / Coming / 2BDC)

                                    INV: INV, // Inventory
                                    L30: L30, // Last 30 Days 
                                    DIL: DIL, 
                                    ON_HAND: item.ON_HAND || 0,
                                    COMMITTED: item.COMMITTED || 0,
                                    AVAILABLE_TO_SELL: item.AVAILABLE_TO_SELL || 0,
                                    UNAVAILABLE: item.UNAVAILABLE ?? 0,
                                    INCOMING: item.INCOMING ?? 0,
                                    VERIFIED_STOCK: item.verified_stock || '', // User input
                                    TO_ADJUST: (item.to_adjust !== undefined && item.to_adjust !== null && item.to_adjust !== '')
                                        ? item.to_adjust
                                        : (item.TO_ADJUST !== undefined && item.TO_ADJUST !== null && item.TO_ADJUST !== '' ? item.TO_ADJUST : ''),
                                    REASON: item.reason || 'Count', // Dropdown - default to "Count"
                                    REMARK: item.REMARKS || item.remarks || '', // Remark field
                                    APPROVED: item.APPROVED === true, // Checkbox state
                                    APPROVED_BY:  item.approved_by || '',
                                    IS_VERIFIED: (item.is_verified === true || item.is_verified === 1 || item.is_verified === '1' || item.IS_VERIFIED === 1 || item.IS_VERIFIED === true) ? 1 : 0, // Verified status from DB
                                    VERIFIED_BY_FIRST_NAME: item.VERIFIED_BY_FIRST_NAME || item.verified_by_first_name || null, // First name of user who verified
                                    // LOSS_GAIN: item.LOSS_GAIN && !isNaN(item.LOSS_GAIN) ? parseFloat(item.LOSS_GAIN) : '',
                                    LOSS_GAIN: (item.APPROVED === true && !item.approved_at) ? item.LOSS_GAIN : '',

                                    APPROVED_AT: item.approved_at ? formatOhioTime(item.approved_at) : '',
                                    approved_at: item.approved_at || null,
                                    LAST_APPROVED_AT: formatApprovedAt(item.APPROVED_AT),
                                    LAST_VERIFIED_AT: item.last_verified_at || item.HISTORY || null,
                                    LAST_VERIFIED_QTY: item.last_verified_qty ?? item.LAST_VERIFIED_QTY ?? null,
                                    HISTORY: item.HISTORY ? formatOhioTime(item.HISTORY) : '',

                                    is_parent: (() => {
                                        const skuVal = (item.sku || item.SKU || '').toString().trim().toUpperCase();
                                        const parentVal = (item.Parent || item.parent || item.parent_asin || item.Parent_ASIN || '').toString().trim().toUpperCase();
                                        // Only treat as parent if SKU explicitly starts with 'PARENT'
                                        // Don't treat standalone SKUs (where SKU === Parent) as parents
                                        return skuVal.startsWith('PARENT');
                                    })(),

                                    // OVERRIDE: Set IS_HIDE to 0 for all items to ensure all SKUs are displayed
                                    IS_HIDE: 0,
                                    is_hide: 0,

                                    // Latest save row: Shopify push result (for check / cross next to SKU)
                                    SHOPIFY_PUSH_STATUS: item.shopify_adjustment_status != null && item.shopify_adjustment_status !== '' ? item.shopify_adjustment_status : null,
                                    SHOPIFY_PUSH_ERROR: item.shopify_adjustment_error || null,
                                    SHOPIFY_PUSH_AT: item.shopify_adjustment_succeeded_at || null,
                                    // Pull status is session/runtime (after Accept); default pending yellow until known
                                    SHOPIFY_PULL_STATUS: item.shopify_pull_status != null && item.shopify_pull_status !== '' ? item.shopify_pull_status : null,
                                    SHOPIFY_PULL_ERROR: item.shopify_pull_error || null,

                                    raw_data: item || {} // Full original row, in case needed later
                                };
                            });

                            // Show all products from product_master, including those without Shopify data
                            // Default: Show all items
                            filteredData = [...tableData];

                            // Default sort: latest update/approval first (then by INV)
                            filteredData.sort((a, b) => {
                                const dateA = a.approved_at ? new Date(a.approved_at).getTime() : 0;
                                const dateB = b.approved_at ? new Date(b.approved_at).getTime() : 0;
                                if (dateB !== dateA) return dateB - dateA; // latest first
                                const valA = parseFloat(a.INV) || 0;
                                const valB = parseFloat(b.INV) || 0;
                                return valA - valB;
                            });

                            currentSort.field = 'approved_at';
                            currentSort.direction = -1;

                            // Status filter defaults to All status: apply the current selection to the first render (keeps the sort above)
                            filteredData = filteredData.filter(item => itemMatchesStatusFilter(item));

                            renderTable(filteredData);
                           
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error loading data:', error);
                        showNotification('danger', 'Failed to load data. Please try again.');
                    },
                    complete: function() {
                        hideLoader();
                    }
                });
            }

            function renderTable() {
                const $tbody = $('#ebay-table tbody');
                $tbody.empty();

                if (isLoading) {
                    $tbody.append('<tr><td colspan="28" class="text-center va-empty-state py-4"><span class="va-empty-state-icon"><i class="fas fa-spinner fa-spin"></i></span><br>Loading data...</td></tr>');
                    return;
                }

                // OVERRIDE: Display ALL SKUs from product_master - NO FILTERING
                // All filtering logic based on IS_HIDE or is_hide has been removed
                // All SKUs from product_master will be displayed regardless of any other conditions


                if (filteredData.length === 0) {
                    $tbody.append('<tr><td colspan="28" class="text-center va-empty-state py-4"><span class="va-empty-state-icon"><i class="fas fa-inbox text-muted"></i></span><br>No matching records found</td></tr>');
                    return;
                }

                // Apply pagination
                const startIndex = (currentPage - 1) * rowsPerPage;
                const endIndex = startIndex + rowsPerPage;
                const paginatedData = filteredData.slice(startIndex, endIndex);
                
                // Group rows by Parent so that child SKUs render first and parent row is appended last
                const parentTotalsMap = {};
                const groups = {}; // parentName -> { children: [], parentRow: null }
                const parentOrder = [];

                paginatedData.forEach(item => {
                    const parentName = item.Parent || '(No Parent)';
                    const isParentRow = !!item.is_parent || (item.SKU && String(item.SKU).toUpperCase().startsWith('PARENT'));

                    if (!groups[parentName]) {
                        groups[parentName] = { children: [], parentRow: null };
                        parentOrder.push(parentName);
                    }

                    if (isParentRow) {
                        groups[parentName].parentRow = item;
                    } else {
                        groups[parentName].children.push(item);

                        // accumulate totals from children for parent totals
                        if (!parentTotalsMap[parentName]) {
                            parentTotalsMap[parentName] = {
                                INV: 0,
                                L30: 0,
                                ON_HAND: 0,
                                COMMITTED: 0,
                                AVAILABLE_TO_SELL: 0,
                                UNAVAILABLE: 0,
                                INCOMING: 0,
                                count: 0
                            };
                        }

                        // Sum child INV (same source as AVAILABLE_TO_SELL from API).
                        parentTotalsMap[parentName].INV += parseFloat(item.INV) || 0;
                        parentTotalsMap[parentName].L30 += parseFloat(item.L30) || 0;
                        parentTotalsMap[parentName].ON_HAND += parseFloat(item.ON_HAND) || 0;
                        parentTotalsMap[parentName].COMMITTED += parseFloat(item.COMMITTED) || 0;
                        parentTotalsMap[parentName].AVAILABLE_TO_SELL += parseFloat(item.AVAILABLE_TO_SELL) || 0;
                        parentTotalsMap[parentName].UNAVAILABLE += parseFloat(item.UNAVAILABLE) || 0;
                        parentTotalsMap[parentName].INCOMING += parseFloat(item.INCOMING) || 0;
                        parentTotalsMap[parentName].count += 1;
                    }
                });

                // Build ordered array: for each parent, push children then parentRow (if exists)
                const orderedRows = [];
                parentOrder.forEach(parentName => {
                    const grp = groups[parentName];
                    if (!grp) return;
                    // push children in their original order
                    grp.children.forEach(ch => orderedRows.push(ch));
                    if (grp.parentRow) orderedRows.push(grp.parentRow);
                });

                // Now render rows from orderedRows
                orderedRows.forEach((item, rowIndex) => {
                    // OVERRIDE: Display ALL SKUs - removed filtering logic that hides rows
                    // Previously: Hide row if SKU contains parent as string - THIS HAS BEEN REMOVED
                    // All SKUs from product_master will be displayed
                    
                    // Define sku variable for use in rendering (no filtering applied)
                    const sku = item.SKU || '';

                    // Hide rows that have "parent" in SKU string (case-insensitive)
                    const skuUpper = String(sku).toUpperCase();
                    const hasParentInSku = skuUpper.includes('PARENT');

                    const $row = $('<tr>');
                    
                    // Hide row by default if SKU contains "parent"
                    if (hasParentInSku) {
                        $row.css('display', 'none');
                        $row.addClass('parent-sku-hidden');
                    }

                    const isParentRow = !!item.is_parent || (item.SKU && String(item.SKU).toUpperCase().startsWith('PARENT'));
                    if (isParentRow) {
                        $row.css({
                            // backgroundColor: 'rgba(13, 110, 253, 0.2)',
                            backgroundColor: '#fffef2',
                            fontWeight: '500'
                        });

                        // Inject totals into parent row
                        const totals = parentTotalsMap[item.Parent];
                        if (totals) {
                            item.INV = totals.INV;
                            item.L30 = totals.L30;
                            item.ON_HAND = totals.ON_HAND;
                            item.COMMITTED = totals.COMMITTED;
                            item.AVAILABLE_TO_SELL = totals.AVAILABLE_TO_SELL;
                            item.UNAVAILABLE = totals.UNAVAILABLE;
                            item.INCOMING = totals.INCOMING;
                            item.DIL = (totals.INV > 0 && totals.L30 === 0) ? 0 : (totals.INV > 0 ? (totals.L30 / totals.INV).toFixed(2) : 0);
                        }
                    }

                    if (item.is_parent) {
                        $row.addClass('parent-row');
                    }

                    // Count SKUs with INV === 0
                    const zeroInvCount = filteredData.filter(item => parseFloat(item.AVAILABLE_TO_SELL) === 0).length;
                    $('#zeroInvLabel').text(`0 Inv SKUs: ${zeroInvCount}`);

                    const getDilColor = (value) => {
                        const percent = parseFloat(value) * 100;
                        if (percent < 25) return 'red';
                        if (percent <= 50) return 'green';
                        return 'pink';
                    };

                    // Add checkbox column as first column
                    const $checkboxCell = $('<td>').css('text-align', 'center').html(
                        `<input type="checkbox" class="row-checkbox" data-sku="${escAttr(item.SKU || '')}" data-index="${rowIndex}">`
                    );
                    $row.append($checkboxCell);

                    const imgTd = $('<td>').html(
                        item.IMAGE_URL ? `<img src="${escAttr(item.IMAGE_URL)}" alt="Product" class="product-thumb" style="width:32px;height:32px;object-fit:cover;">` : ''
                    );
                    $row.append(imgTd);

                    // $row.append($('<td>').text(item.sl_no));
                    $row.append($('<td>').addClass('va-td-parent').text(item.Parent));

                    // P column: dot to show all SKUs in this parent
                    const parentName = item.Parent || '(No Parent)';
                    const $pCell = $('<td>').addClass('text-center p-dot-cell').css('vertical-align', 'middle');
                    const pIcon = (window.ParentExpand && typeof window.ParentExpand.yellowSvg === 'function')
                        ? window.ParentExpand.yellowSvg()
                        : '<i class="fas fa-play" style="font-size:12px;color:#ffc107;"></i>';
                    $pCell.html(`<button type="button" class="btn btn-link p-0 border-0 p-dot-btn parent-sku-dot" data-parent="${parentName.replace(/"/g, '&quot;')}" title="Filter table to this parent only">${pIcon}</button>`);
                    $row.append($pCell);

                    const $skuCell = $('<td>').addClass('skuColumn').css('position', 'static');
                    
                    // Copy icon button for copying SKU to clipboard
                    const copyButton = `<i class="fas fa-copy text-secondary copy-sku-icon" 
                        data-sku="${escAttr(item.SKU || '')}" 
                        title="Copy SKU to clipboard" 
                        style="cursor: pointer; margin-left: 5px; font-size: 12px; opacity: 0.7;" 
                        onmouseover="this.style.opacity='1'" 
                        onmouseout="this.style.opacity='0.7'"></i>`;
                    
                    // Shopify link icon for non-parent rows (prefer synced Shopify SKU for exact admin match)
                    const shopifyLinkSku = (item.SHOPIFY_SKU || item.SKU || '').trim();
                    const shopifyLinkIcon = !isParentRow ? shopifyLinkIconHtml(shopifyLinkSku) : '';
                    
                    if (isParentRow) {
                        $skuCell.html(`<strong>${escAttr(sku)}</strong> ${copyButton}<input type="hidden" class="sku-hidden" value="${escAttr(item.SKU || '')}" />`);
                    } else {
                        const buyerLink = item.raw_data?.['B Link'] || '';
                        const sellerLink = item.raw_data?.['AMZ LINK SL'] || '';
                        if (buyerLink || sellerLink) {
                            $skuCell.html(`
                                <div class="sku-tooltip-container d-inline-block">
                                    <span class="sku-text">${escAttr(sku)}</span>
                                    <div class="sku-tooltip">
                                        ${buyerLink ? `<div class="sku-link"><a href="${escAttr(buyerLink)}" target="_blank" rel="noopener noreferrer">Buyer link</a></div>` : ''}
                                        ${sellerLink ? `<div class="sku-link"><a href="${escAttr(sellerLink)}" target="_blank" rel="noopener noreferrer">Seller link</a></div>` : ''}
                                    </div>
                                </div>
                                ${copyButton}
                                ${shopifyLinkIcon}
                                <input type="hidden" class="sku-hidden" value="${escAttr(item.SKU || '')}" />
                            `);
                        } else {
                            $skuCell.html(`${escAttr(sku)} ${copyButton}${shopifyLinkIcon}<input type="hidden" class="sku-hidden" value="${escAttr(item.SKU || '')}" />`);
                        }
                    }
                    $row.append($skuCell);

                    // STATUS column (Product Master status, same as CP master)
                    $row.append($('<td>').addClass('va-status-col text-center').html(isParentRow ? '' : statusDotHtml(item.STATUS)));

                    // R&A column stays hidden (header has hide-column); play mode matches CP Master and does not inject an extra cell
                    $row.append($('<td>').addClass('va-inv-col').text(item.INV || 0));

                    $row.append($('<td>').addClass('va-l30-col').text(item.L30));

                    const dilValue = parseFloat(item.DIL) || 0;
                    let dilContent;
                    if (dilValue <= 0) {
                        dilContent = `<span>-</span>`;
                    } else {
                        const dilPercent = Math.round(dilValue * 100);
                        const dilClass = getDilColor(dilValue);
                        dilContent = `<span class="dil-percent-value ${dilClass}">${dilPercent}%</span>`;
                    }
                    $row.append($('<td>').addClass('va-dil-col').html(dilContent));

                    $row.append($('<td>').addClass('va-available-col').text(item.AVAILABLE_TO_SELL));
                    $row.append($('<td>').addClass('va-committed-col').text(item.COMMITTED));
                    $row.append($('<td>').addClass('hide-column unavailable-col-cell').text(item.UNAVAILABLE ?? 0));
                    $row.append($('<td>').addClass('hide-column incoming-col-cell').text(item.INCOMING ?? 0));
                    $row.append($('<td>').addClass('hide-column on-hand on-hand-col-cell').text(item.ON_HAND));

                    $row.append($('<td>').html(`
                        <input type="number" class="form-control verified-stock-input" 
                            data-sku="${escAttr(item.SKU)}" data-index="${rowIndex}" value="${escAttr(item.VERIFIED_STOCK ?? '')}" />
                    `));

                    const toAdjust = item.VERIFIED_STOCK !== '' ? parseInt(item.VERIFIED_STOCK) - parseInt(item.ON_HAND || 0) : '';
                    item.TO_ADJUST = toAdjust;
                    $row.append($('<td>').addClass('to-adjust').text(toAdjust));

                    // Parse comma-separated reasons - take first value for single select
                    // Default to "Count" if no reason is set
                    const reasonStr = item.REASON || '';
                    const selectedReason = reasonStr ? reasonStr.split(',').map(r => r.trim())[0] : 'Count';

                    $row.append($('<td>').html(`
                        <select class="form-control reason-select" data-sku="${escAttr(item.SKU)}" data-index="${rowIndex}">
                            <option value="">Select reason...</option>
                            <option value="Count" ${selectedReason === 'Count' ? 'selected' : ''}>Count</option>
                            <option value="Received" ${selectedReason === 'Received' ? 'selected' : ''}>Received</option>
                            <option value="Return Restock" ${selectedReason === 'Return Restock' ? 'selected' : ''}>Return Restock</option>
                            <option value="Damaged" ${selectedReason === 'Damaged' ? 'selected' : ''}>Damaged</option>
                            <option value="Theft or Loss" ${selectedReason === 'Theft or Loss' ? 'selected' : ''}>Theft or Loss</option>
                            <option value="Promotion" ${selectedReason === 'Promotion' ? 'selected' : ''}>Promotion</option>
                            <option value="Unknown" ${selectedReason === 'Unknown' ? 'selected' : ''}>Unknown</option>
                            <option value="Adjustment" ${selectedReason === 'Adjustment' ? 'selected' : ''}>Adjustment</option>
                            <option value="Combo" ${selectedReason === 'Combo' ? 'selected' : ''}>Combo</option>
                            <option value="Maybe FBA" ${selectedReason === 'Maybe FBA' ? 'selected' : ''}>Maybe FBA</option>
                            <option value="Need 2 Find" ${selectedReason === 'Need 2 Find' ? 'selected' : ''}>Need 2 Find</option>
                        </select>
                    `));

                    // REMARK column - contains remarks input only
                    // Field should be blank (not showing latest remark) per requirement
                    $row.append(`<td>
                        <input type="text" class="form-control remarks-input" data-sku="${escAttr(item.SKU)}" value="" placeholder="Enter remark...">
                    </td>`);

                    $row.append($('<td>').html(`
                        <div class="d-flex flex-column align-items-center">
                            <button type="button" class="btn btn-sm btn-warning approve-accept-btn"
                                data-index="${rowIndex}">Accept</button>
                            <small class="approved-by text-success">${item.APPROVED_BY || ''}</small>
                        </div>
                    `));

                    // Dedicated Push & Pull column (Shopify) — right after Accept
                    // Default: 2 yellow dots; green tick = done; red cross = not done / failed
                    let rowPullStatus = item.SHOPIFY_PULL_STATUS;
                    let rowPullErr = item.SHOPIFY_PULL_ERROR;
                    if (!rowPullStatus && item.SHOPIFY_PUSH_STATUS === 'failed') {
                        rowPullStatus = 'failed';
                        rowPullErr = 'Pull not done (push failed)';
                    }
                    const pushColumnHtml = isParentRow
                        ? '<span class="text-muted" title="N/A for parent">—</span>'
                        : shopifyPushMarkupFromState(
                            item.SHOPIFY_PUSH_STATUS,
                            item.SHOPIFY_PUSH_ERROR,
                            item.SHOPIFY_PUSH_AT,
                            rowPullStatus,
                            rowPullErr
                        );
                    $row.append($('<td>').addClass('text-center align-middle va-shopify-push-col').html(pushColumnHtml));

                    const $historyIcon = $(`
                        <td class="text-center" style="display: none;">
                            <i class="fas fa-external-link-alt text-primary view-history-icon" 
                            data-sku="${escAttr(item.SKU)}" 
                            title="View History" 
                            style="cursor: pointer;"></i>
                        </td>
                    `);
                    $row.append($historyIcon);

                    $row.append($('<td>').addClass('adjusted-qty').text(toAdjust));

                    const lossGain = item.LOSS_GAIN;
                    $row.append($('<td>').addClass('loss-gain').text(lossGain === '' ? '' : Math.trunc(lossGain)));

                    // Verified column — green if last verified date is within 29 days, else red
                    const verifiedDotGreen = isVerifiedDotGreen(item);
                    const dotColor = getVerifiedDotColor(item);
                    const verifiedHTML = `<button type="button" class="btn btn-sm verified-status-btn" 
                        data-sku="${escAttr(item.SKU || '')}" data-index="${rowIndex}" data-verified="${verifiedDotGreen ? '1' : '0'}"
                        title="${escAttr(getVerifiedDotTitle(item))}"
                        style="background: none; border: none; padding: 0; cursor: pointer;">
                        <i class="fas fa-circle" style="color: ${dotColor}; font-size: 12px;"></i>
                    </button>`;
                    const $verifiedCell = $('<td>').addClass('verified-column').css('text-align', 'center').html(verifiedHTML);
                    $row.append($verifiedCell);

                    const lastQtyRaw = item.LAST_VERIFIED_QTY;
                    const lastQtyDisplay = (lastQtyRaw !== null && lastQtyRaw !== '' && !isNaN(parseFloat(lastQtyRaw)))
                        ? parseFloat(lastQtyRaw)
                        : '—';
                    $row.append($('<td>').addClass('va-last-qty-col text-center align-middle').text(lastQtyDisplay));

                    // Merged LOG column: user + history (click text to open activity log)
                    const verifiedByFirstName = item.VERIFIED_BY_FIRST_NAME || item.verified_by_first_name || '';
                    // Line 1 = user name; line 2 = date + time together
                    let historyHTML = '—';
                    if (item.HISTORY && item.HISTORY.includes(', ')) {
                        const [datePart, timePart] = item.HISTORY.split(', ');
                        historyHTML = `${escAttr(datePart)} ${escAttr(timePart)}`;
                    } else if (item.HISTORY) {
                        historyHTML = escAttr(item.HISTORY);
                    }

                    const logClickable = (!isParentRow && item.SKU);
                    const mergedLogHTML = `
                        <div class="va-merged-log-cell${logClickable ? ' va-merged-log-clickable view-activity-logs-btn' : ''}"
                            ${logClickable ? `data-sku="${escAttr(item.SKU || '')}" title="View activity log for this SKU" role="button" tabindex="0"` : ''}>
                            <div class="va-merged-log-user">${escAttr(verifiedByFirstName) || '—'}</div>
                            <div class="va-merged-log-history">${historyHTML}</div>
                        </div>
                    `;
                    $row.append($('<td>').addClass('va-merged-log-col text-center align-middle').html(mergedLogHTML));

                    $tbody.append($row);
                });

                let totalLossGain = filteredData.reduce((sum, item) => {
                    const value = parseFloat(item.LOSS_GAIN);
                    return !isNaN(value) ? sum + value : sum;
                }, 0);

                $('#lossGainTotalText').text(`$ ${Math.trunc(totalLossGain)}`);
                updatePaginationInfo();
                initTooltips();
                
                // Update Verified status counts
                updateVerifiedCounts();
            }
            
            // Helper: true if row is a parent (do not count in Verified/Unverified)
            function isParentRow(item) {
                return !!item.is_parent || (item.SKU && String(item.SKU).toUpperCase().startsWith('PARENT'));
            }

            const VERIFIED_MAX_AGE_DAYS = 29;

            function getVerifiedAgeDays(rawDate) {
                if (!rawDate) return null;
                const last = new Date(rawDate);
                if (isNaN(last.getTime())) return null;
                return Math.floor((Date.now() - last.getTime()) / 86400000);
            }

            /** Green dot only when last verified date is within 29 days (inclusive). */
            function isVerifiedDotGreen(item) {
                const ageDays = getVerifiedAgeDays(item.LAST_VERIFIED_AT);
                if (ageDays === null) return false;
                return ageDays <= VERIFIED_MAX_AGE_DAYS;
            }

            function getVerifiedDotColor(item) {
                return isVerifiedDotGreen(item) ? '#28a745' : '#dc3545';
            }

            function getVerifiedDotTitle(item) {
                const ageDays = getVerifiedAgeDays(item.LAST_VERIFIED_AT);
                if (ageDays === null) {
                    return 'Not verified — no verification date on record';
                }
                if (ageDays > VERIFIED_MAX_AGE_DAYS) {
                    return `Verification stale — last verified ${ageDays} days ago (>${VERIFIED_MAX_AGE_DAYS} days)`;
                }
                return `Verified — last verified ${ageDays} day${ageDays === 1 ? '' : 's'} ago`;
            }

            let verifiedDateFilter = {
                fromDate: null,
                toDate: null,
                active: false
            };

            function parseItemVerifiedDate(item) {
                const raw = item?.LAST_VERIFIED_AT;
                if (!raw) return null;
                const d = new Date(raw);
                return isNaN(d.getTime()) ? null : d;
            }

            function itemMatchesVerifiedDateFilter(item) {
                if (!verifiedDateFilter.active) return true;
                if (isParentRow(item)) return false;
                const verifiedDate = parseItemVerifiedDate(item);
                if (!verifiedDate) return false;
                if (verifiedDateFilter.fromDate && verifiedDate < verifiedDateFilter.fromDate) return false;
                if (verifiedDateFilter.toDate && verifiedDate > verifiedDateFilter.toDate) return false;
                return true;
            }

            function itemMatchesInvFilter(item) {
                const choice = $('#invFilter').val();
                if (!choice) return true;
                const inv = parseFloat(item.INV);
                const invVal = isNaN(inv) ? 0 : inv;
                if (choice === '0') return invVal === 0;
                if (choice === '0-30') return invVal > 0 && invVal <= 30;
                if (choice === 'gt30') return invVal > 30;
                return true;
            }

            function itemMatchesL30Filter(item) {
                const choice = $('#l30Filter').val();
                if (!choice) return true;
                const l30 = parseFloat(item.L30);
                const l30Val = isNaN(l30) ? 0 : l30;
                if (choice === '0') return l30Val === 0;
                if (choice === '0-30') return l30Val > 0 && l30Val <= 30;
                if (choice === 'gt30') return l30Val > 30;
                return true;
            }

            function getDilColorBand(item) {
                const dil = parseFloat(item.DIL);
                if (isNaN(dil) || dil <= 0) {
                    return 'red';
                }
                return getDilColorClass(dil);
            }

            /** Product Master status → active | inactive | dc | coming | 2bdc | '' (aliases accepted). */
            function normalizeStatusKey(raw) {
                const s = String(raw || '').trim().toLowerCase();
                if (s === '') return '';
                if (s === 'upcoming' || s === 'coming' || s === 'comming') return 'coming';
                return s;
            }

            function statusDotHtml(raw) {
                const key = normalizeStatusKey(raw);
                if (key === '') return '<span class="text-muted">-</span>';
                const colors = { active: '#22c55e', inactive: '#dc2626', dc: '#dc2626', coming: '#eab308', '2bdc': '#2563eb' };
                const labels = { active: 'Active', inactive: 'Inactive', dc: 'DC', coming: 'Coming', '2bdc': '2BDC' };
                const color = colors[key] || '#9ca3af';
                const label = labels[key] || String(raw).trim();
                return '<span style="display:inline-flex;align-items:center;gap:4px;white-space:nowrap;font-size:11px;">'
                    + '<span style="width:10px;height:10px;border-radius:50%;background:' + color + ';display:inline-block;"></span>'
                    + escAttr(label) + '</span>';
            }

            function itemMatchesStatusFilter(item) {
                const choice = $('#statusFilter').val();
                if (!choice) return true;
                if (isParentRow(item)) return false;
                const key = normalizeStatusKey(item.STATUS);
                if (choice === 'missing') return key === '';
                return key === choice;
            }

            function itemMatchesDilFilter(item) {
                const choice = $('#dilFilter').val();
                if (!choice) return true;
                const band = getDilColorBand(item);
                if (choice === 'magenta') return band === 'pink';
                return band === choice;
            }

            function updateVerifiedDateFilterButtonState() {
                const $btn = $('#verifiedDateFilterBtn');
                if (verifiedDateFilter.active) {
                    $btn.removeClass('btn-outline-info').addClass('btn-warning');
                } else {
                    $btn.removeClass('btn-warning').addClass('btn-outline-info');
                }
            }

            function clearVerifiedDateFilter(silent) {
                verifiedDateFilter.fromDate = null;
                verifiedDateFilter.toDate = null;
                verifiedDateFilter.active = false;
                $('#verifiedDateFrom').val('');
                $('#verifiedDateTo').val('');
                $('#verifiedDateFilterStatus').text('').removeClass('text-success').addClass('text-muted');
                updateVerifiedDateFilterButtonState();
                if (!silent) {
                    applyAllFilters();
                }
            }

            // Helper: set verified dot to green in a row (after any value/remark update)
            function setRowVerifiedGreen($row, skuOptional) {
                const sku = skuOptional || $row.find('.sku-hidden').val();
                const nowIso = new Date().toISOString();
                [tableData, filteredData].forEach(function(arr) {
                    arr.forEach(function(item) {
                        if (String(item.SKU || '').trim() === String(sku || '').trim()) {
                            item.IS_VERIFIED = 1;
                            item.is_verified = true;
                            item.LAST_VERIFIED_AT = nowIso;
                        }
                    });
                });
                const item = tableData.find(function(i) { return String(i.SKU || '').trim() === String(sku || '').trim(); });
                syncVerifiedDotInRow($row, item);
                updateVerifiedCounts();
            }

            function buildMergedLogHistoryHtml(historyFormatted) {
                if (!historyFormatted) {
                    return '—';
                }
                // Keep date + time on one line (LOG cell is user on line 1, datetime on line 2)
                if (String(historyFormatted).includes(', ')) {
                    const [datePart, timePart] = String(historyFormatted).split(', ');
                    return `${escAttr(datePart)} ${escAttr(timePart)}`;
                }
                return escAttr(historyFormatted);
            }

            /** Update LOG column (user + timestamp) in DOM and in-memory data without full reload. */
            function updateMergedLogCell($row, options) {
                const opts = options || {};
                const sku = String(opts.sku || $row.find('.sku-hidden').val() || '').trim();
                const hasUser = Object.prototype.hasOwnProperty.call(opts, 'userName');
                const userName = hasUser ? (opts.userName || '') : null;
                const historyRaw = opts.historyRaw || null;
                const historyFormatted = Object.prototype.hasOwnProperty.call(opts, 'historyFormatted')
                    ? (opts.historyFormatted || '')
                    : (historyRaw ? formatOhioTime(historyRaw) : null);

                if (sku) {
                    [tableData, filteredData].forEach(function(arr) {
                        const j = arr.findIndex(function(it) {
                            return String(it.SKU || '').trim() === sku;
                        });
                        if (j === -1) return;
                        if (hasUser) {
                            arr[j].VERIFIED_BY_FIRST_NAME = userName || null;
                            arr[j].verified_by_first_name = userName || null;
                        }
                        if (historyRaw) {
                            arr[j].LAST_VERIFIED_AT = historyRaw;
                            arr[j].approved_at = historyRaw;
                        }
                        if (historyFormatted !== null) {
                            arr[j].HISTORY = historyFormatted;
                        }
                    });
                }

                const $logCol = $row.find('td.va-merged-log-col');
                if (!$logCol.length) return;

                let $cell = $logCol.find('.va-merged-log-cell');
                if (!$cell.length) {
                    $logCol.html(`
                        <div class="va-merged-log-cell${sku ? ' va-merged-log-clickable view-activity-logs-btn' : ''}"
                            ${sku ? `data-sku="${escAttr(sku)}" title="View activity log for this SKU" role="button" tabindex="0"` : ''}>
                            <div class="va-merged-log-user">—</div>
                            <div class="va-merged-log-history">—</div>
                        </div>
                    `);
                    $cell = $logCol.find('.va-merged-log-cell');
                }

                if (hasUser) {
                    $cell.find('.va-merged-log-user').text(userName || '—');
                }
                if (historyFormatted !== null) {
                    $cell.find('.va-merged-log-history').html(buildMergedLogHistoryHtml(historyFormatted));
                }
                if (sku) {
                    $cell.addClass('va-merged-log-clickable view-activity-logs-btn')
                        .attr('data-sku', sku)
                        .attr('title', 'View activity log for this SKU')
                        .attr('role', 'button')
                        .attr('tabindex', '0');
                }
            }

            function syncVerifiedDotInRow($row, item) {
                const $btn = $row.find('.verified-status-btn');
                if (!$btn.length || !item) return;
                const isGreen = isVerifiedDotGreen(item);
                $btn.attr('data-verified', isGreen ? '1' : '0');
                $btn.attr('title', getVerifiedDotTitle(item));
                $btn.find('i.fa-circle').css('color', getVerifiedDotColor(item));
            }

            // Update Verified status counts (exclude parent rows; uses 29-day rule)
            let vaVerifiedPieChart = null;

            function syncVerifiedPieWrapState() {
                const $wrap = $('#va-verified-pie-wrap');
                const active = String($('.verified-filter-btn.active').data('status') || '');
                $wrap.removeClass('has-filter filter-green filter-yellow');
                if (active === 'green') {
                    $wrap.addClass('has-filter filter-green');
                } else if (active === 'yellow') {
                    $wrap.addClass('has-filter filter-yellow');
                }
            }

            function applyVerifiedPieFilter(status) {
                const current = String($('.verified-filter-btn.active').data('status') || '');
                $('.verified-filter-btn').removeClass('active');

                // Clicking the same slice again clears the filter (show all)
                if (status && status === current) {
                    syncVerifiedPieWrapState();
                    applyAllFilters();
                    return;
                }

                if (status === 'green') {
                    $('#filter-verified-green').addClass('active');
                } else if (status === 'yellow') {
                    $('#filter-verified-yellow').addClass('active');
                }
                syncVerifiedPieWrapState();
                applyAllFilters();
            }

            function renderVerifiedPieChart(greenCount, yellowCount) {
                if (typeof Highcharts === 'undefined' || !$('#va-verified-pie').length) {
                    return;
                }

                const seriesData = [
                    {
                        id: 'green',
                        name: 'Verified',
                        y: greenCount,
                        color: '#28a745',
                        filterStatus: 'green'
                    },
                    {
                        id: 'yellow',
                        name: 'Unverified',
                        y: yellowCount,
                        color: '#dc3545',
                        filterStatus: 'yellow'
                    }
                ];

                if (vaVerifiedPieChart) {
                    vaVerifiedPieChart.series[0].setData(seriesData, true);
                    syncVerifiedPieWrapState();
                    return;
                }

                vaVerifiedPieChart = Highcharts.chart('va-verified-pie', {
                    chart: {
                        type: 'pie',
                        backgroundColor: 'transparent',
                        margin: [0, 0, 0, 0],
                        spacing: [0, 0, 0, 0],
                        height: 66,
                        width: 66,
                        style: { cursor: 'pointer' }
                    },
                    title: { text: undefined },
                    credits: { enabled: false },
                    exporting: { enabled: false },
                    tooltip: {
                        useHTML: true,
                        pointFormat: '<b>{point.y}</b> ({point.percentage:.0f}%)'
                    },
                    plotOptions: {
                        pie: {
                            innerSize: '42%',
                            size: '100%',
                            borderWidth: 1,
                            borderColor: '#fff',
                            dataLabels: { enabled: false },
                            showInLegend: false,
                            cursor: 'pointer',
                            point: {
                                events: {
                                    click: function () {
                                        applyVerifiedPieFilter(this.options.filterStatus || this.id);
                                    }
                                }
                            }
                        }
                    },
                    series: [{
                        name: 'Status',
                        colorByPoint: true,
                        data: seriesData
                    }]
                });

                // Click donut hole / empty area → clear filter
                $('#va-verified-pie').on('click', function (e) {
                    if ($(e.target).closest('.highcharts-point').length) {
                        return;
                    }
                    applyVerifiedPieFilter(null);
                });

                syncVerifiedPieWrapState();
            }

            function updateVerifiedCounts() {
                const nonParentItems = tableData.filter(item => !isParentRow(item));
                const greenCount = nonParentItems.filter(item => isVerifiedDotGreen(item)).length;
                const yellowCount = nonParentItems.length - greenCount;
                $('#green-count').text(greenCount);
                $('#yellow-count').text(yellowCount);
                renderVerifiedPieChart(greenCount, yellowCount);
                const total = greenCount + yellowCount;
                $('#va-verified-pie-wrap').attr(
                    'title',
                    `Verified ${greenCount} / Unverified ${yellowCount}` +
                    (total ? ` (${Math.round((greenCount / total) * 100)}% verified)` : '') +
                    ' — click a slice to filter'
                );
            }

            function refreshVerifiedBulkHint() {
                const n = $('.row-checkbox:checked').length;
                $('.verified-status-btn').each(function() {
                    const $btn = $(this);
                    const baseTitle = $btn.data('base-title') || $btn.attr('title') || 'Verified status';
                    if (!$btn.data('base-title')) {
                        $btn.data('base-title', baseTitle);
                    }
                    if (n > 1) {
                        $btn.attr('title', `Bulk edit: click to mark all ${n} selected as Verified/Unverified`);
                    } else {
                        $btn.attr('title', $btn.data('base-title'));
                    }
                });
            }

            // Select All checkbox functionality
            $(document).on('change', '#select-all-checkbox', function() {
                const isChecked = $(this).is(':checked');
                $('.row-checkbox').prop('checked', isChecked);
                refreshVerifiedBulkHint();
            });

            // Individual row checkbox - update select all state
            $(document).on('change', '.row-checkbox', function() {
                const totalCheckboxes = $('.row-checkbox').length;
                const checkedCheckboxes = $('.row-checkbox:checked').length;
                $('#select-all-checkbox').prop('checked', totalCheckboxes > 0 && totalCheckboxes === checkedCheckboxes);
                refreshVerifiedBulkHint();
            });

            // Get selected rows (for bulk operations)
            function getSelectedRows() {
                const selectedSkus = [];
                $('.row-checkbox:checked').each(function() {
                    const sku = $(this).data('sku');
                    if (sku) selectedSkus.push(String(sku));
                });
                return selectedSkus;
            }

            function clearRowSelection() {
                $('.row-checkbox').prop('checked', false);
                $('#select-all-checkbox').prop('checked', false);
            }

            /**
             * Bulk set verified status for SKUs (sequential AJAX).
             * Used by toolbar Apply and by VERIFIED status-dot when multi-selected.
             */
            function bulkSetVerifiedStatus(skus, isVerified) {
                const list = (skus || []).map(String).filter(Boolean);
                if (!list.length) {
                    return $.Deferred().reject().promise();
                }

                showNotification('info', `Processing ${list.length} product(s)...`);

                let processed = 0;
                let failed = 0;
                const deferred = $.Deferred();

                function processNext(index) {
                    if (index >= list.length) {
                        if (failed === 0) {
                            showNotification('success', `Successfully ${isVerified ? 'verified' : 'unverified'} ${processed} product(s)`);
                        } else {
                            showNotification('warning', `Processed ${processed} product(s), ${failed} failed`);
                        }
                        loadData();
                        clearRowSelection();
                        deferred.resolve({ processed, failed });
                        return;
                    }

                    const sku = list[index];
                    $.ajax({
                        url: '/update-verified-status',
                        method: 'POST',
                        data: {
                            sku: sku,
                            is_verified: isVerified ? 1 : 0,
                            _token: $('meta[name="csrf-token"]').attr('content')
                        },
                        success: function(res) {
                            if (res.success) processed++;
                            else failed++;
                            processNext(index + 1);
                        },
                        error: function() {
                            failed++;
                            processNext(index + 1);
                        }
                    });
                }

                processNext(0);
                return deferred.promise();
            }

            // Verified status button click handler
            // Copy SKU to clipboard functionality (for main table)
            $(document).on('click', '.copy-sku-icon', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                const sku = $(this).data('sku') || '';
                if (!sku) {
                    return;
                }
                
                copyToClipboard(sku, e.target);
            });

            // Open Shopify admin inventory — stopPropagation so table/sort handlers don't swallow the click
            $(document).on('click', '.shopify-link-icon', function(e) {
                e.stopPropagation();
                const url = $(this).attr('data-shopify-url') || $(this).attr('href') || '';
                if (!url || url === '#') {
                    e.preventDefault();
                    showNotification('danger', 'Shopify store URL is not configured.');
                    return;
                }
                e.preventDefault();
                window.open(url, '_blank', 'noopener,noreferrer');
            });
            
            // Copy SKU to clipboard functionality (for activity log table)
            $(document).on('click', '.copy-sku-icon-activity', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                const sku = $(this).data('sku') || '';
                if (!sku) {
                    return;
                }
                
                copyToClipboard(sku, e.target);
            });
            
            // Shared copy to clipboard function
            function copyToClipboard(text, iconElement) {
                // Use modern Clipboard API if available
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function() {
                        // Show success feedback
                        const $icon = $(iconElement);
                        const originalClass = $icon.attr('class');
                        $icon.removeClass('fa-copy').addClass('fa-check text-success');
                        $icon.attr('title', 'Copied!');
                        
                        setTimeout(function() {
                            $icon.attr('class', originalClass);
                            $icon.attr('title', 'Copy SKU to clipboard');
                        }, 2000);
                    }).catch(function(err) {
                        console.error('Failed to copy: ', err);
                        // Fallback to old method
                        fallbackCopyToClipboard(text, iconElement);
                    });
                } else {
                    // Fallback for older browsers
                    fallbackCopyToClipboard(text, iconElement);
                }
            }
            
            // Fallback copy function for older browsers
            function fallbackCopyToClipboard(text, iconElement) {
                const textArea = document.createElement('textarea');
                textArea.value = text;
                textArea.style.position = 'fixed';
                textArea.style.left = '-999999px';
                textArea.style.top = '-999999px';
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                
                try {
                    const successful = document.execCommand('copy');
                    if (successful) {
                        const $icon = $(iconElement);
                        const originalClass = $icon.attr('class');
                        $icon.removeClass('fa-copy').addClass('fa-check text-success');
                        $icon.attr('title', 'Copied!');
                        
                        setTimeout(function() {
                            $icon.attr('class', originalClass);
                            $icon.attr('title', 'Copy SKU to clipboard');
                        }, 2000);
                    }
                } catch (err) {
                    console.error('Fallback copy failed: ', err);
                    alert('Failed to copy SKU. Please copy manually: ' + text);
                }
                
                document.body.removeChild(textArea);
            }

            function getDilColorClass(value) {
                const percent = parseFloat(value) * 100;
                if (percent < 25) return 'red';
                if (percent <= 50) return 'green';
                return 'pink';
            }

            function buildDilCellHtml(dilValue) {
                const dil = parseFloat(dilValue) || 0;
                if (dil <= 0) {
                    return '<span>-</span>';
                }
                const dilPercent = Math.round(dil * 100);
                const dilClass = getDilColorClass(dil);
                return `<span class="dil-percent-value ${dilClass}">${dilPercent}%</span>`;
            }

            function applyShopifyRefreshDataToArrays(sku, data) {
                const normalizedSku = String(sku || '').trim();
                [tableData, filteredData].forEach(arr => {
                    arr.forEach(item => {
                        if (String(item.SKU || '').trim() !== normalizedSku) {
                            return;
                        }
                        Object.assign(item, data);
                        const verifiedStock = item.VERIFIED_STOCK;
                        if (verifiedStock !== '' && verifiedStock != null && !isNaN(parseInt(verifiedStock))) {
                            item.TO_ADJUST = parseInt(verifiedStock) - parseInt(data.ON_HAND || 0);
                        }
                    });
                });
            }

            function applyShopifyRefreshDataToRow($row, data) {
                $row.find('.va-inv-col').text(data.INV ?? 0);
                $row.find('.va-l30-col').text(data.L30 ?? 0);
                $row.find('.va-dil-col').html(buildDilCellHtml(data.DIL));
                $row.find('.va-available-col').text(data.AVAILABLE_TO_SELL ?? 0);
                $row.find('.va-committed-col').text(data.COMMITTED ?? 0);
                $row.find('.unavailable-col-cell').text(data.UNAVAILABLE ?? 0);
                $row.find('.incoming-col-cell').text(data.INCOMING ?? 0);
                $row.find('.on-hand').text(data.ON_HAND ?? 0);

                const verifiedStockRaw = $row.find('.verified-stock-input').val();
                let toAdjust = '';
                if (verifiedStockRaw != null && String(verifiedStockRaw).trim() !== '') {
                    const verifiedStock = parseInt(String(verifiedStockRaw).trim(), 10);
                    if (!isNaN(verifiedStock)) {
                        toAdjust = verifiedStock - parseInt(data.ON_HAND || 0, 10);
                    }
                }
                $row.find('.to-adjust').text(toAdjust);
                $row.find('.adjusted-qty').text(toAdjust);
            }

            /**
             * Pull live inventory from Shopify for one SKU and update this row/app data.
             * Returns a jQuery Deferred so callers can chain (e.g. after Accept push).
             */
            function pullShopifyInventoryForSku(sku, $row, options) {
                const opts = options || {};
                const normalizedSku = String(sku || '').trim();
                const csrfToken = $('meta[name="csrf-token"]').attr('content');

                if (!normalizedSku) {
                    return $.Deferred().reject({ message: 'Missing SKU' }).promise();
                }

                return $.ajax({
                    url: '/verification-adjustment-refresh-shopify',
                    type: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken
                    },
                    data: {
                        sku: normalizedSku,
                        _token: csrfToken
                    }
                }).then(function(response) {
                    if (!response.success || !response.data) {
                        const msg = response.message || 'Failed to refresh inventory from Shopify.';
                        if (opts.notify !== false) {
                            showNotification('danger', msg);
                        }
                        return $.Deferred().reject(response).promise();
                    }

                    applyShopifyRefreshDataToArrays(normalizedSku, response.data);
                    if ($row && $row.length) {
                        applyShopifyRefreshDataToRow($row, response.data);
                    }
                    if (opts.notifySuccess) {
                        showNotification('success', response.message || 'Inventory refreshed from Shopify.');
                    }
                    return response;
                }, function(xhr) {
                    let errorMsg = 'Failed to refresh inventory from Shopify.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    if (opts.notify !== false) {
                        showNotification(opts.notifyErrorType || 'danger', errorMsg);
                    }
                    return $.Deferred().reject({ message: errorMsg, xhr: xhr }).promise();
                });
            }

            $(document).on('click', '.verified-status-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();

                const $btn = $(this);
                const sku = String($btn.data('sku') || '');
                const currentVerifiedAttr = $btn.attr('data-verified');
                const currentVerified = currentVerifiedAttr === '1' || currentVerifiedAttr === 1 || currentVerifiedAttr === true;
                const newVerified = !currentVerified;

                // Multi-select: VERIFIED dot acts as bulk edit for all checked rows
                const selectedSkus = getSelectedRows();
                if (selectedSkus.length > 1) {
                    const skusToUpdate = selectedSkus.includes(sku)
                        ? selectedSkus
                        : selectedSkus.concat([sku]);
                    const actionLabel = newVerified ? 'Verified' : 'Unverified';
                    if (!confirm(`Bulk edit: mark ${skusToUpdate.length} selected items as ${actionLabel}?`)) {
                        return false;
                    }
                    $btn.prop('disabled', true);
                    bulkSetVerifiedStatus(skusToUpdate, newVerified).always(function() {
                        $btn.prop('disabled', false);
                    });
                    return false;
                }

                // Single-row toggle
                $btn.prop('disabled', true);

                $.ajax({
                    url: '/update-verified-status',
                    method: 'POST',
                    data: {
                        sku: sku,
                        is_verified: newVerified ? 1 : 0,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        if (response.success) {
                            const itemIndex = tableData.findIndex(item => item.SKU === sku);
                            const nowIso = new Date().toISOString();
                            const verifiedByFirstName = response.verified_by_first_name || null;
                            if (itemIndex !== -1) {
                                tableData[itemIndex].IS_VERIFIED = newVerified ? 1 : 0;
                                tableData[itemIndex].is_verified = newVerified;
                                if (newVerified) {
                                    tableData[itemIndex].LAST_VERIFIED_AT = nowIso;
                                }
                                filteredData.forEach(item => {
                                    if (item.SKU === sku) {
                                        item.IS_VERIFIED = tableData[itemIndex].IS_VERIFIED;
                                        item.is_verified = tableData[itemIndex].is_verified;
                                        item.LAST_VERIFIED_AT = tableData[itemIndex].LAST_VERIFIED_AT;
                                    }
                                });
                            }

                            const itemRef = itemIndex !== -1 ? tableData[itemIndex] : { LAST_VERIFIED_AT: newVerified ? nowIso : null };
                            const newColor = newVerified ? getVerifiedDotColor(itemRef) : '#dc3545';
                            const $icon = $btn.find('i.fa-circle');

                            if ($icon.length > 0) {
                                $icon.css('color', newColor);
                            } else {
                                $btn.html(`<i class="fas fa-circle" style="color: ${newColor}; font-size: 12px;"></i>`);
                            }

                            $btn.attr('data-verified', newVerified && isVerifiedDotGreen(itemRef) ? '1' : '0');
                            $btn.attr('title', newVerified ? getVerifiedDotTitle(itemRef) : 'Marked unverified');
                            updateVerifiedCounts();

                            updateMergedLogCell($btn.closest('tr'), {
                                sku: sku,
                                userName: newVerified ? verifiedByFirstName : ''
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Error updating verified status:', error);
                        console.error('Response:', xhr.responseText);
                        alert('Failed to update verified status. Please try again.');
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                    }
                });

                return false;
            });

            // Unified filter function that applies all filters together (AND logic)
            function applyAllFilters() {
                // While Play navigation is active, keep focusing the current parent (same idea as marketplace play mode)
                if (isNavigationActive) {
                    showCurrentParent();
                    return;
                }

                currentPage = 1; // Reset to first page when filters change
                let tempData = [...tableData];
                
                // 1. Data Type filter
                const dataType = $('#row-data-type').val();
                if (dataType === 'parent') {
                    tempData = tempData.filter(item => item.is_parent);
                } else if (dataType === 'sku') {
                    tempData = tempData.filter(item => !item.is_parent);
                }
                
                // 2. Parent Search filter
                const selectedParent = $('#parentSearch').val()?.trim();
                if (selectedParent) {
                    tempData = tempData.filter(item => {
                        const parent = String(item.Parent || '').toUpperCase();
                        return parent.includes(selectedParent.toUpperCase());
                    });
                }
                
                // 3. SKU Search filter
                const selectedSku = $('#skuSearch').val()?.trim();
                if (selectedSku) {
                    tempData = tempData.filter(item => {
                        const sku = String(item.SKU || '').toUpperCase();
                        return sku.includes(selectedSku.toUpperCase());
                    });
                }

                // 4. Main-INV filter (0, 0-30, >30)
                tempData = tempData.filter(item => itemMatchesInvFilter(item));

                // 5. L30 filter (0, 0-30, >30)
                tempData = tempData.filter(item => itemMatchesL30Filter(item));

                // 6. DIL color filter (red, green, magenta)
                tempData = tempData.filter(item => itemMatchesDilFilter(item));

                // 6b. Product Master status filter (Active / Inactive / DC / Coming / 2BDC)
                tempData = tempData.filter(item => itemMatchesStatusFilter(item));
                
                // 7. Verified filter (exclude parent rows from Verified/Unverified so count matches list)
                const verifiedFilter = $('.verified-filter-btn.active').data('status');
                if (verifiedFilter && verifiedFilter !== 'all') {
                    if (verifiedFilter === 'green') {
                        tempData = tempData.filter(item => {
                            if (isParentRow(item)) return false;
                            return isVerifiedDotGreen(item);
                        });
                    } else if (verifiedFilter === 'yellow') {
                        tempData = tempData.filter(item => {
                            if (isParentRow(item)) return false;
                            return !isVerifiedDotGreen(item);
                        });
                        // Sort by INV (lowest to highest) when Unverified filter is active
                        tempData.sort((a, b) => {
                            const invA = parseInt(a.INV) || 0;
                            const invB = parseInt(b.INV) || 0;
                            return invA - invB;
                        });
                    }
                }
                
                // 8. Verified date range filter (last verified date in LOG column)
                if (verifiedDateFilter.active) {
                    tempData = tempData.filter(item => itemMatchesVerifiedDateFilter(item));
                }
                
                // Note: All filters above are applied with AND logic - items must match ALL active filters
                
                filteredData = tempData;
                renderTable();
            }

            // Verified filter button handlers (hidden; driven by pie chart)
            $(document).on('click', '.verified-filter-btn', function() {
                // Toggle active state for verified filters (only one verified filter can be active)
                $('.verified-filter-btn').removeClass('active');
                $(this).addClass('active');
                syncVerifiedPieWrapState();
                applyAllFilters();
            });

            // Doubtful filter button handler - Can work alongside verified filter
            $(document).on('click', '.doubtful-filter-btn', function() {
                // Toggle active state for doubtful filter
                if ($(this).hasClass('active')) {
                    $(this).removeClass('active');
                } else {
                    $(this).addClass('active');
                }
                applyAllFilters();
            });

            // Legacy function - now calls unified filter
            function applyVerifiedFilter(status) {
                applyAllFilters();
            }


            // Legacy function - now calls unified filter
            function applyDoubtfulFilter(status) {
                applyAllFilters();
            }

            //for update Adjusted qty
            $('#ebay-table').on('input', '.verified-stock-input', function () {
                const $input = $(this);
                const $row = $input.closest('tr');
                const index = parseInt($input.data('index'));
                const inputVal = $input.val().trim();

                const verifiedStock = parseInt(inputVal);
                const onHand = parseInt($row.find('.on-hand').text().trim()) || 0;

                let toAdjust = '';

                // Only calculate if input is a valid number
                if (!isNaN(verifiedStock)) {
                    toAdjust = verifiedStock - onHand;
                }

                // Update Adjusted Qty cell
                $row.find('.to-adjust').text(toAdjust);

                // Update in-memory tableData
                if (!isNaN(index) && tableData[index]) {
                    tableData[index].VERIFIED_STOCK = isNaN(verifiedStock) ? '' : verifiedStock;
                    tableData[index].TO_ADJUST = toAdjust;
                }
            });

            
            function findAdjustmentRow(sku) {
                const wanted = String(sku || '').trim();
                let $found = $();
                $('#ebay-table tbody tr').each(function () {
                    if (String($(this).find('.sku-hidden').val() || '').trim() === wanted) {
                        $found = $(this);
                        return false;
                    }
                });
                return $found;
            }

            function clearRowAdjustAlert($row) {
                $row.removeClass('va-adjust-failed');
                $row.find('.va-row-alert').remove();
            }

            function showRowAdjustAlert($row, message) {
                if (!$row || !$row.length) {
                    return;
                }
                $row.addClass('va-adjust-failed');
                const text = message || 'Shopify update failed for this row.';
                let $alert = $row.find('.va-row-alert');
                if (!$alert.length) {
                    $alert = $('<div class="va-row-alert" role="alert"></div>');
                    const $cell = $row.find('td.va-shopify-push-col');
                    ($cell.length ? $cell : $row.find('td').first()).append($alert);
                }
                $alert.text(text);
            }

            function rememberShopifyPushState(sku, pushStatus, pushErr, pushAt, pullStatus, pullErr) {
                [tableData, filteredData].forEach(function (arr) {
                    const j = arr.findIndex(function (it) { return String(it.SKU || '').trim() === String(sku || '').trim(); });
                    if (j !== -1) {
                        arr[j].SHOPIFY_PUSH_STATUS = pushStatus;
                        arr[j].SHOPIFY_PUSH_ERROR = pushErr;
                        arr[j].SHOPIFY_PUSH_AT = pushAt;
                        arr[j].SHOPIFY_PULL_STATUS = pullStatus;
                        arr[j].SHOPIFY_PULL_ERROR = pullErr;
                    }
                });
            }

            function applyShopifyPushResponse(sku, pushRes, pollAttempt) {
                const $live = findAdjustmentRow(sku);
                const status = pushRes && pushRes.shopify_adjustment_status ? pushRes.shopify_adjustment_status : null;
                if (status === 'success' || status === 'na') {
                    if ($live.length) {
                        clearRowAdjustAlert($live);
                    }
                    const pulled = pushRes.shopify_pull && pushRes.shopify_pull.success ? pushRes.shopify_pull.data : null;
                    if (pulled) {
                        applyShopifyRefreshDataToArrays(sku, pulled);
                        if ($live.length) {
                            applyShopifyRefreshDataToRow($live, pulled);
                        }
                    }
                    const pushAt = pushRes.shopify_adjustment_succeeded_at || null;
                    if ($live.length) {
                        setRowShopifyPushUi($live, status, null, pushAt, 'success', null);
                    }
                    rememberShopifyPushState(sku, status, null, pushAt, 'success', null);
                    return;
                }
                if (status === 'pending' || (pushRes && pushRes.queued)) {
                    const pendingMsg = (pushRes && pushRes.message)
                        ? pushRes.message
                        : 'Shopify is busy. This row will retry automatically.';
                    if ($live.length) {
                        setRowShopifyPushUi($live, 'pending', pendingMsg, null, 'pending', null);
                    }
                    rememberShopifyPushState(sku, 'pending', pendingMsg, null, 'pending', null);
                    scheduleShopifyPushStatusPoll(pushRes.inventory_id || null, sku, pollAttempt || 0);
                    return;
                }
                const msg = (pushRes && pushRes.message) || 'Shopify update failed for this row.';
                if ($live.length) {
                    setRowShopifyPushUi($live, 'failed', msg, null, 'failed', 'Pull not done (push failed)');
                    showRowAdjustAlert($live, msg);
                }
                rememberShopifyPushState(sku, 'failed', msg, null, 'failed', 'Pull not done (push failed)');
            }

            function scheduleShopifyPushStatusPoll(inventoryId, sku, pollAttempt) {
                const id = inventoryId || null;
                if (!id || pollAttempt >= 6) {
                    return;
                }
                const delayMs = Math.min(15000 * Math.max(1, pollAttempt + 1), 90000);
                setTimeout(function () {
                    $.ajax({
                        url: '/push-verification-shopify-adjustment',
                        method: 'POST',
                        data: {
                            inventory_id: id,
                            status_only: 1,
                            _token: $('meta[name="csrf-token"]').attr('content')
                        }
                    }).done(function (pushRes) {
                        pushRes.inventory_id = pushRes.inventory_id || id;
                        applyShopifyPushResponse(sku, pushRes, pollAttempt + 1);
                    });
                }, delayMs);
            }

            function pushShopifyForSavedRow(inventoryId, sku) {
                $.ajax({
                    url: '/push-verification-shopify-adjustment',
                    method: 'POST',
                    data: {
                        inventory_id: inventoryId,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    }
                }).done(function (pushRes) {
                    pushRes.inventory_id = pushRes.inventory_id || inventoryId;
                    applyShopifyPushResponse(sku, pushRes, 0);
                }).fail(function (xhr) {
                    const body = xhr.responseJSON || {};
                    if (body.shopify_adjustment_status === 'pending' || body.queued) {
                        body.inventory_id = body.inventory_id || inventoryId;
                        applyShopifyPushResponse(sku, body, 0);
                        return;
                    }
                    const $live = findAdjustmentRow(sku);
                    const msg = body.message || 'Shopify update failed for this row.';
                    if ($live.length) {
                        setRowShopifyPushUi($live, 'failed', msg, null, 'failed', 'Pull not done (push failed)');
                        showRowAdjustAlert($live, msg);
                    }
                    rememberShopifyPushState(sku, 'failed', msg, null, 'failed', 'Pull not done (push failed)');
                });
            }

            // Accept button — save immediately, then push Shopify in the background
            $('#ebay-table').on('click', '.approve-accept-btn', function () {
                const $btn = $(this);
                const $row = $btn.closest('tr');
                $row.find('.remarks-input').removeData('skip-blur-save');

                if ($btn.prop('disabled')) {
                    return;
                }
                const sku = $row.find('.sku-hidden').val();
                const verifiedStock = parseInt($row.find('.verified-stock-input').val().trim()) || 0;
                const onHand = parseInt($row.find('.on-hand').text().trim()) || 0;
                const toAdjust = verifiedStock - onHand;
                const reason = $row.find('.reason-select').val() || '';
                const isApproved = 1;
                const index = parseInt($btn.data('index'));
                const remarks = $row.find('.remarks-input').val() || '';
                console.log("Remarks for SKU", sku, ":", remarks);

                $row.find('.to-adjust').text(toAdjust);

                if ($row.find('.verified-stock-input').val().trim() === '') {
                    alert('Please enter Verified before approving.');
                    return;
                }

                if (!reason) {
                    alert('Please select a reason before approving.');
                    return;
                }

                $.ajax({
                    url: '/update-verified-stock',
                    method: 'POST',
                    data: {
                        sku: sku,
                        on_hand: onHand,
                        verified_stock: verifiedStock,
                        to_adjust: toAdjust,
                        reason: reason,
                        remarks: remarks,
                        is_approved: isApproved,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    beforeSend: function () {
                        $btn.prop('disabled', true);
                        if ($row.is('.parent-row')) {
                            return;
                        }
                        const $pc = $row.find('td.va-shopify-push-col');
                        if ($pc.length) {
                            $pc.html(shopifyPushLoadingHtml('push'));
                        }
                    },
                    success: function (res) {
                        if (res.success) {
                            const approvedAt = res.data.approved_at;
                            const approvedBy = res.data.approved_by;
                            const lossGain = res.data.loss_gain ?? 0;
                            const pushStatus = res.shopify_adjustment_status || res.data?.shopify_adjustment_status || null;
                            const pushErr = res.data?.shopify_adjustment_error || null;
                            const pushAt = res.data?.shopify_adjustment_succeeded_at || null;

                            // Format approved_at visually only (do NOT change timezone)
                            let approvedAtFormatted = '-';
                            if (approvedAt) {
                                const dateObj = new Date(approvedAt);
                                const day = dateObj.getUTCDate().toString().padStart(2, '0');
                                const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun",
                                                    "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                                const month = monthNames[dateObj.getUTCMonth()];
                                const year = dateObj.getUTCFullYear();

                                let hours = dateObj.getUTCHours();
                                const minutes = dateObj.getUTCMinutes().toString().padStart(2, '0');
                                const ampm = hours >= 12 ? 'PM' : 'AM';
                                hours = hours % 12;
                                hours = hours ? hours : 12; // 0 becomes 12

                                approvedAtFormatted = `${day} ${month} ${year}<br><small>${hours}:${minutes} ${ampm}</small>`;

                            }

                            // Resolve pull status from server payload (or mark not-done when push failed)
                            let pullStatus = 'pending';
                            let pullErr = null;
                            if (pushStatus === 'failed') {
                                pullStatus = 'failed';
                                pullErr = 'Pull not done (push failed)';
                            } else if (pushStatus === 'success') {
                                if (res.shopify_pull && res.shopify_pull.success && (res.data?.shopify_pull || res.shopify_pull.data)) {
                                    pullStatus = 'success';
                                } else if (res.data?.shopify_pull) {
                                    pullStatus = 'success';
                                } else if (res.shopify_pull && res.shopify_pull.success === false) {
                                    pullStatus = 'failed';
                                    pullErr = res.shopify_pull.message || 'Pull not done';
                                } else {
                                    pullStatus = 'loading';
                                }
                            } else if (pushStatus === 'na') {
                                // No push needed; pull not attempted
                                pullStatus = 'failed';
                                pullErr = 'Pull not done (no Shopify adjustment)';
                            }

                            if (!isNaN(index) && filteredData[index]) {
                                filteredData[index].APPROVED = !!isApproved;
                                filteredData[index].APPROVED_BY = isApproved ? approvedBy : '-';
                                filteredData[index].APPROVED_AT = isApproved ? approvedAt : '-';
                                filteredData[index].TO_ADJUST = toAdjust;
                                filteredData[index].ADJUSTED_QTY = isApproved ? toAdjust : 0;
                                filteredData[index].LOSS_GAIN = isApproved ? lossGain : 0;
                                filteredData[index].IS_VERIFIED = 1;
                                filteredData[index].is_verified = true;
                            }
                            [tableData, filteredData].forEach(function (arr) {
                                const j = arr.findIndex(function (it) { return String(it.SKU || '').trim() === String(sku || '').trim(); });
                                if (j !== -1) {
                                    arr[j].IS_VERIFIED = 1;
                                    arr[j].is_verified = true;
                                    arr[j].LAST_VERIFIED_AT = res.data?.approved_at || new Date().toISOString();
                                    if (isApproved && res.data?.verified_stock != null && res.data?.verified_stock !== '') {
                                        arr[j].LAST_VERIFIED_QTY = res.data.verified_stock;
                                    }
                                    if (res.data) {
                                        arr[j].SHOPIFY_PUSH_STATUS = pushStatus;
                                        arr[j].SHOPIFY_PUSH_ERROR = pushErr;
                                        arr[j].SHOPIFY_PUSH_AT = pushAt;
                                        arr[j].SHOPIFY_PULL_STATUS = pullStatus === 'loading' ? null : pullStatus;
                                        arr[j].SHOPIFY_PULL_ERROR = pullErr;
                                    }
                                }
                            });
                            if (res.data) {
                                setRowShopifyPushUi($row, pushStatus, pushErr, pushAt, pullStatus, pullErr);
                            }

                            setRowVerifiedGreen($row, sku);

                            // Instantly refresh LOG column (user + date) without page reload
                            if (isApproved) {
                                updateMergedLogCell($row, {
                                    sku: sku,
                                    userName: res.data?.verified_by_first_name || (approvedBy ? String(approvedBy).split(' ')[0] : ''),
                                    historyRaw: res.data?.approved_at || null,
                                    historyFormatted: res.data?.approved_at ? formatOhioTime(res.data.approved_at) : ''
                                });
                            }

                            $row.find('.va-last-qty-col').text(
                                isApproved && res.data?.verified_stock != null && res.data?.verified_stock !== ''
                                    ? parseFloat(res.data.verified_stock)
                                    : '—'
                            );

                            $row.find('.approved-by').text(isApproved ? approvedBy : '-');
                            $row.find('.remarks-input').val('');

                            $row.find('.adjusted-qty').text(isApproved ? toAdjust : '-');
                            $row.find('.loss-gain').text(isApproved ? Math.trunc(lossGain) : '0');

                            let totalLossGain = filteredData.reduce((sum, item) => {
                                const val = parseFloat(item.LOSS_GAIN);
                                return !isNaN(val) ? sum + val : sum;
                            }, 0);

                            $('#lossGainTotalText')
                                // .addClass('bg-primary')
                                .text(`$ ${Math.trunc(totalLossGain)}`);

                            clearRowAdjustAlert($row);

                            // Clear verified stock so the next row can be entered immediately
                            $row.find('.verified-stock-input').val('');
                            $row.find('.to-adjust').text('');
                            $btn.prop('disabled', false);

                            if (!isNaN(index)) {
                                filteredData[index].APPROVED = false;
                            }

                            if (pushStatus === 'pending' && res.data?.inventory_id && !$row.is('.parent-row')) {
                                setRowShopifyPushUi($row, 'loading', null, null, 'pending', null);
                                pushShopifyForSavedRow(res.data.inventory_id, sku);
                                return;
                            }

                            if (pushStatus === 'failed') {
                                const failMsg = pushErr || res.message || 'Shopify update failed for this row.';
                                showRowAdjustAlert($row, failMsg);
                                return;
                            }
                        } else {
                            const failMsg = res.message || 'Something went wrong.';
                            setRowShopifyPushUi($row, 'failed', failMsg, null, 'failed', 'Pull not done');
                            showRowAdjustAlert($row, failMsg);
                        }
                        $btn.prop('disabled', false);
                    },
                    error: function (xhr) {
                        const errMsg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to update data. Please try again.';
                        setRowShopifyPushUi($row, 'failed', errMsg, null, 'failed', 'Pull not done');
                        showRowAdjustAlert($row, errMsg);
                        $btn.prop('disabled', false);
                    }
                });
            });

            // Clicking Accept blurs the remark field first. Skip that blur-save so the
            // remark is stored only on the new Accept entry, not on the previous row.
            $('#ebay-table').on('mousedown', '.approve-accept-btn', function () {
                $(this).closest('tr').find('.remarks-input').data('skip-blur-save', 1);
            });

            // Save remark when user leaves the field (blur) or presses Enter
            $(document).on('blur', '.remarks-input', function() {
                const $input = $(this);
                const sku = $input.data('sku');
                const remark = $input.val().trim();

                if ($input.data('skip-blur-save')) {
                    $input.removeData('skip-blur-save');
                    return;
                }
                
                if (!sku || !remark) {
                    return;
                }
                
                // Save remark
                $.ajax({
                    url: '/save-remark',
                    method: 'POST',
                    data: {
                        sku: sku,
                        remark: remark,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(res) {
                        if (res.success) {
                            // Clear the remark field after saving
                            $input.val('');
                            const $row = $input.closest('tr');
                            const skuVal = ($input.data('sku') || '').toString().trim();
                            [tableData, filteredData].forEach(function(arr) {
                                const idx = arr.findIndex(item => String(item.SKU || '').trim() === skuVal);
                                if (idx !== -1) {
                                    arr[idx].IS_VERIFIED = 1;
                                    arr[idx].is_verified = true;
                                }
                            });
                            setRowVerifiedGreen($row, sku);
                            updateMergedLogCell($row, {
                                sku: skuVal,
                                userName: res.data?.verified_by_first_name || ''
                            });
                            showNotification('success', 'Remark saved successfully');
                        } else {
                            showNotification('danger', res.message || 'Failed to save remark');
                        }
                    },
                    error: function(xhr) {
                        let errorMsg = 'Failed to save remark. Please try again.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        showNotification('danger', errorMsg);
                    }
                });
            });
            
            // Save remark when user presses Enter
            $(document).on('keypress', '.remarks-input', function(e) {
                if (e.which === 13) { // Enter key
                    e.preventDefault();
                    $(this).blur(); // Trigger blur event which will save the remark
                }
            });

            // Escape for safe HTML output (XSS prevention)
            function escapeHtml(str) {
                if (str == null) return '';
                const div = document.createElement('div');
                div.textContent = str;
                return div.innerHTML;
            }

            // Function to load and show SKU history
            function showSkuHistory(sku) {
                const safeSku = escapeHtml(String(sku || ''));
                $.ajax({
                    url: '/sku-adjustment-history',
                    type: 'GET',
                    data: { sku: safeSku },
                    success: function (res) {
                        let html = `<p class="mb-2"><strong>Activity log for SKU: ${safeSku}</strong> <span class="text-muted">(newest first)</span></p><hr>`;
                        if (!res.data || !res.data.length) {
                            html += `<p class="text-muted">No activity found for this SKU.</p>`;
                        } else {
                            html += `
                                <div class="table-responsive">
                                <table class="table table-bordered table-sm table-hover">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>#</th>
                                            <th>On Hand</th>
                                            <th>Verified</th>
                                            <th>To Adjust</th>
                                            <th>Reason</th>
                                            <th>Remarks</th>
                                            <th>Approved By</th>
                                            <th>Approved At</th>
                                            <th>Updated At</th>
                                        </tr>
                                    </thead>
                                    <tbody>`;
                            res.data.forEach((entry, idx) => {
                                html += `<tr>
                                    <td>${idx + 1}</td>
                                    <td>${escapeHtml(entry.on_hand ?? '-')}</td>
                                    <td>${escapeHtml(entry.verified_stock ?? '-')}</td>
                                    <td>${escapeHtml(entry.to_adjust ?? '-')}</td>
                                    <td>${escapeHtml(entry.reason ?? '-')}</td>
                                    <td>${escapeHtml(entry.remarks ?? '-')}</td>
                                    <td>${escapeHtml(entry.approved_by ?? '-')}</td>
                                    <td>${escapeHtml(formatHistoryLogDateTime(entry.approved_at))}</td>
                                    <td>${escapeHtml(formatHistoryLogDateTime(entry.updated_at))}</td>
                                </tr>`;
                            });
                            html += `</tbody></table></div>`;
                        }

                        $('#sku-history-content').html(html);
                        
                        // Update modal title
                        $('#skuHistoryModalLabel').text(`Activity Log — SKU: ${sku}`);
                        
                        // Update Shopify link
                        $('#shopifyInventoryLink').attr('href', buildShopifyAdminInventoryUrl(sku)).show();
                        
                        $('#skuHistoryModal').modal('show');
                    },
                    error: function () {
                        $('#sku-history-content').html('<p class="text-danger">Failed to load history.</p>');
                        $('#skuHistoryModalLabel').text(`Adjustment History - SKU: ${sku}`);
                        $('#shopifyInventoryLink').hide();
                        $('#skuHistoryModal').modal('show');
                    }
                });
            }

            // Handle click on ADJ HISTORY column icon
            $(document).on('click', '.view-history-icon', function () {
                const sku = $(this).data('sku');
                showSkuHistory(sku);
            });

            // Handle click on eye icon next to SKU
            $(document).on('click', '.view-sku-history-icon', function () {
                const sku = $(this).data('sku');
                showSkuHistory(sku);
            });

            // Handle click on eye icon next to Parent row - show all SKUs history
            $(document).on('click', '.view-parent-history-icon', function () {
                const parent = $(this).data('parent');
                showParentHistory(parent);
            });

            // P column: dot click – filter main table to show only rows with the same parent
            $(document).on('click', '.p-dot-btn', function () {
                // Exit play mode if active so parent-dot filter owns the view
                if (isNavigationActive) {
                    stopNavigation();
                }
                const parentName = $(this).data('parent');
                filteredData = tableData.filter(item => (item.Parent || '(No Parent)') === parentName);
                $('#parentSearch').val(parentName);
                currentPage = 1;
                renderTable();
            });

            // Function to show history for all SKUs in a parent
            function showParentHistory(parent) {
                // Get all SKUs that belong to this parent from tableData
                const parentSkus = tableData
                    .filter(item => item.Parent === parent && !item.is_parent)
                    .map(item => item.SKU)
                    .filter(sku => sku && sku.trim() !== '');

                if (parentSkus.length === 0) {
                    $('#sku-history-content').html(`<p>No SKUs found for parent: ${parent}</p>`);
                    $('#skuHistoryModalLabel').text(`Adjustment History - Parent: ${parent}`);
                    $('#shopifyInventoryLink').hide();
                    $('#skuHistoryModal').modal('show');
                    return;
                }

                // Show loading message
                $('#sku-history-content').html('<p>Loading history for all SKUs...</p>');
                $('#skuHistoryModalLabel').text(`Adjustment History - Parent: ${parent} (${parentSkus.length} SKUs)`);
                $('#skuHistoryModal').modal('show');

                // Fetch history for all SKUs using Promise.all
                const historyPromises = parentSkus.map(sku => {
                    return $.ajax({
                        url: '/sku-adjustment-history',
                        type: 'GET',
                        data: { sku },
                        dataType: 'json'
                    }).then(function(response) {
                        return { sku: sku, response: response };
                    }).catch(function(error) {
                        return { sku: sku, response: null, error: error };
                    });
                });

                // Wait for all requests to complete
                Promise.all(historyPromises).then(function(results) {
                    let html = `<strong>History for Parent: ${parent}</strong><br>`;
                    html += `<small class="text-muted">Total SKUs: ${parentSkus.length}</small><hr>`;

                    let allHistory = [];
                    let hasHistory = false;

                    // Process each response
                    results.forEach(function(result) {
                        const sku = result.sku;
                        const response = result.response;
                        if (response && response.data && response.data.length > 0) {
                            hasHistory = true;
                            response.data.forEach(function(entry) {
                                allHistory.push({
                                    sku: sku,
                                    on_hand: entry.on_hand,
                                    verified_stock: entry.verified_stock,
                                    to_adjust: entry.to_adjust,
                                    reason: entry.reason,
                                    remarks: entry.remarks,
                                    approved_by: entry.approved_by,
                                    approved_at: entry.approved_at
                                });
                            });
                        }
                    });

                    if (!hasHistory || allHistory.length === 0) {
                        html += `<p>No history found for any SKUs in this parent.</p>`;
                    } else {
                        // Sort by approved_at descending (most recent first)
                        allHistory.sort(function(a, b) {
                            const dateA = new Date(a.approved_at || 0);
                            const dateB = new Date(b.approved_at || 0);
                            return dateB - dateA;
                        });

                        html += `
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm table-striped">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>SKU</th>
                                            <th>On Hand</th>
                                            <th>Verified</th>
                                            <th>To Adjust</th>
                                            <th>Reason</th>
                                            <th>Remarks</th>
                                            <th>Approved By</th>
                                            <th>Approved</th>
                                        </tr>
                                    </thead>
                                    <tbody>`;
                        allHistory.forEach(function(entry) {
                            html += `
                                <tr>
                                    <td><strong>${entry.sku || '-'}</strong></td>
                                    <td>${entry.on_hand || '-'}</td>
                                    <td>${entry.verified_stock || '-'}</td>
                                    <td>${entry.to_adjust || '-'}</td>
                                    <td>${entry.reason || '-'}</td>
                                    <td>${entry.remarks || '-'}</td>
                                    <td>${entry.approved_by || '-'}</td>
                                    <td>${escapeHtml(formatHistoryLogDateTime(entry.approved_at))}</td>
                                </tr>`;
                        });
                        html += `</tbody></table>
                            </div>`;
                        html += `<p class="mt-2"><small class="text-muted">Total history entries: ${allHistory.length}</small></p>`;
                    }

                    $('#sku-history-content').html(html);
                    $('#shopifyInventoryLink').hide(); // Hide Shopify link for parent view
                }).catch(function(error) {
                    $('#sku-history-content').html('<p class="text-danger">Failed to load history for some SKUs.</p>');
                    console.error('Error loading parent history:', error);
                });
            }

            // Date range filter modal (last verified date)
            $('#applyVerifiedDateFilter').on('click', function() {
                const fromDate = $('#verifiedDateFrom').val();
                const toDate = $('#verifiedDateTo').val();

                if (!fromDate && !toDate) {
                    alert('Please select at least one date.');
                    return;
                }

                verifiedDateFilter.fromDate = fromDate ? new Date(fromDate + 'T00:00:00') : null;
                verifiedDateFilter.toDate = toDate ? new Date(toDate + 'T23:59:59.999') : null;
                verifiedDateFilter.active = true;

                let statusMsg = 'Showing dates: ';
                if (fromDate && toDate) {
                    statusMsg += `${fromDate} to ${toDate}`;
                } else if (fromDate) {
                    statusMsg += `from ${fromDate}`;
                } else {
                    statusMsg += `until ${toDate}`;
                }
                $('#verifiedDateFilterStatus').text(statusMsg).removeClass('text-muted').addClass('text-success');
                updateVerifiedDateFilterButtonState();
                applyAllFilters();
                $('#verifiedDateFilterModal').modal('hide');
            });

            $('#clearVerifiedDateFilter').on('click', function() {
                clearVerifiedDateFilter(false);
                $('#verifiedDateFilterModal').modal('hide');
            });

            function triggerBlobDownload(blob, filename) {
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            }

            function downloadVerificationCsv(rows) {
                if (!rows || !rows.length) return;
                const headers = Object.keys(rows[0]);
                const escapeCsv = function (val) {
                    const s = val === null || val === undefined ? '' : String(val);
                    if (/[",\n\r]/.test(s)) {
                        return '"' + s.replace(/"/g, '""') + '"';
                    }
                    return s;
                };
                const csv = [headers.map(escapeCsv).join(',')]
                    .concat(rows.map(function (row) {
                        return headers.map(function (key) { return escapeCsv(row[key]); }).join(',');
                    }))
                    .join('\n');
                const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
                const stamp = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');
                triggerBlobDownload(blob, 'verification-adjustment-' + stamp + '.csv');
            }

            $("#exportToGoogleSheets").on("click", function () {
                if (!filteredData || filteredData.length === 0) {
                    alert("No data to export!");
                    return;
                }

                const exportData = filteredData.filter(item => {
                    const skuVal = (item.sku || item.SKU || '').toString().trim().toUpperCase();
                    return !(skuVal.startsWith('PARENT') || item.is_parent);
                });

                if (exportData.length === 0) {
                    alert("No data to export after filtering!");
                    return;
                }

                const rows = exportData.map(item => {
                    const historyRaw = item.HISTORY == null ? '' : String(item.HISTORY);
                    let historyDate = '';
                    if (historyRaw.includes(', ')) {
                        historyDate = historyRaw.split(', ')[0];
                    } else if (historyRaw) {
                        historyDate = historyRaw;
                    }

                    return {
                        Parent: item.Parent,
                        SKU: item.SKU,
                        'Main-INV': item.INV,
                        L30: item.L30,
                        DIL: item.DIL,
                        ON_HAND: item.ON_HAND,
                        COMMITTED: item.COMMITTED,
                        AVAILABLE_TO_SELL: item.AVAILABLE_TO_SELL,
                        UNAVAILABLE: item.UNAVAILABLE ?? 0,
                        INCOMING: item.INCOMING ?? 0,
                        VERIFIED: isVerifiedDotGreen(item) ? '✓' : '✗',
                        'Last Verified By': item.VERIFIED_BY_FIRST_NAME || item.verified_by_first_name || '',
                        HISTORY: historyDate
                    };
                });

                downloadVerificationCsv(rows);
            });

            

            function getParentBySku(sku) {
                if (!sku || !tableData || tableData.length === 0) {
                    return '(No Parent)';
                }
                // Normalize SKU for matching - handle various formats
                const normalizedSku = String(sku).trim().toUpperCase().replace(/\s+/g, ' ');
                const row = tableData.find(item => {
                    if (!item || !item.SKU) return false;
                    const itemSku = String(item.SKU).trim().toUpperCase().replace(/\s+/g, ' ');
                    return itemSku === normalizedSku;
                });
                return row && row.Parent ? row.Parent : '(No Parent)';
            }

            function getLPBySku(sku) {
                const row = tableData.find(item => item.SKU.trim().toUpperCase() === sku.trim().toUpperCase());
                return row ? parseFloat(row.raw_data?.LP || 0) : 0;
            }

            // Top Activity Log button: load all history by work date
            let activityLogData = [];
            $('#activity-log-btn').on('click', function () {
                $.ajax({
                    url: '/verified-stock-activity-log',
                    method: 'GET',
                    success: function (res) {
                        activityLogData = res.data || [];
                        renderActivityLogTable(activityLogData);
                        $('#activityLogModal').modal('show');
                    },
                    error: function () {
                        alert('Failed to load activity log.');
                    }
                });
            });

            function renderActivityLogTable(data) {
                const tableBody = $('#activityLogTable tbody');
                tableBody.empty();
                let totalLossGain = 0;
                if (!data || data.length === 0) {
                    tableBody.append('<tr><td colspan="9" class="text-center">No activity found.</td></tr>');
                } else {
                    data.forEach(item => {
                        const parentTitle = getParentBySku(item.sku);
                        const toAdjust = parseFloat(item.to_adjust) || 0;
                        const lp = getLPBySku(item.sku);
                        let lossGainValue = (item.loss_gain != null && item.loss_gain !== undefined)
                            ? parseFloat(item.loss_gain) : (lp ? toAdjust * lp : 0);
                        totalLossGain += lossGainValue;
                        const formattedLossGain = lossGainValue !== 0 ? lossGainValue.toFixed(2) : '-';
                        const copyBtn = '<i class="fas fa-copy text-secondary copy-sku-icon-activity" data-sku="' + (item.sku || '') + '" title="Copy SKU" style="cursor:pointer;margin-left:5px;font-size:12px;"></i>';
                        const normalizedParent = (parentTitle || '').toString().toLowerCase().trim();
                        const remarksVal = (item.remarks != null && item.remarks !== undefined) ? String(item.remarks).trim() : '';
                        const remarksDisplay = remarksVal === '' ? '-' : escapeHtml(remarksVal);
                        const remarksFilter = remarksVal.toLowerCase();
                        tableBody.append('<tr data-parent="' + normalizedParent + '" data-sku="' + (item.sku || '').toString().toLowerCase().trim() + '" data-reason="' + (item.reason || '').toString().toLowerCase().trim() + '" data-person="' + (item.approved_by || '').toString().toLowerCase().trim() + '" data-remarks="' + remarksFilter.replace(/"/g, '&quot;') + '">' +
                            '<td>' + (parentTitle || '-') + '</td>' +
                            '<td>' + (item.sku || '') + ' ' + copyBtn + '</td>' +
                            '<td>' + (item.verified_stock ?? '-') + '</td>' +
                            '<td>' + (item.to_adjust ?? '-') + '</td>' +
                            '<td>' + formattedLossGain + '</td>' +
                            '<td>' + (item.reason ?? '-') + '</td>' +
                            '<td>' + (item.approved_by ?? '-') + '</td>' +
                            '<td>' + escapeHtml(formatHistoryLogDateTime(item.approved_at)) + '</td>' +
                            '<td class="activity-log-remarks-cell">' + remarksDisplay + '</td></tr>');
                    });
                }
                $('#activityLossGainTotal').text(Math.trunc(totalLossGain));
            }

            function filterActivityLogTable() {
                const parentFilter = $('#activityLogFilterParent').val().toLowerCase().trim();
                const skuFilter = $('#activityLogFilterSku').val().toLowerCase().trim();
                const reasonFilter = $('#activityLogFilterReason').val().toLowerCase().trim();
                const personFilter = $('#activityLogFilterPerson').val().toLowerCase().trim();
                const remarksFilter = $('#activityLogFilterRemarks').val().toLowerCase().trim();
                let visibleLossGainTotal = 0;
                $('#activityLogTable tbody tr').each(function () {
                    const $row = $(this);
                    if ($row.find('td').length === 1) return;
                    const parent = ($row.data('parent') || '').toString();
                    const sku = ($row.data('sku') || '').toString();
                    const reason = ($row.data('reason') || '').toString();
                    const person = ($row.data('person') || '').toString();
                    const remarks = ($row.data('remarks') || '').toString();
                    const show = (!parentFilter || parent.indexOf(parentFilter) > -1) &&
                        (!skuFilter || sku.indexOf(skuFilter) > -1) &&
                        (!reasonFilter || reason.indexOf(reasonFilter) > -1) &&
                        (!personFilter || person.indexOf(personFilter) > -1) &&
                        (!remarksFilter || remarks.indexOf(remarksFilter) > -1);
                    $row.toggle(show);
                    if (show) {
                        const lgText = $row.find('td:eq(4)').text().trim();
                        const v = parseFloat(lgText);
                        if (!isNaN(v)) visibleLossGainTotal += v;
                    }
                });
                $('#activityLossGainTotal').text(Math.trunc(visibleLossGainTotal));
                if ($('#activityLogTable tbody tr:visible').length === 0 && (parentFilter || skuFilter || reasonFilter || personFilter || remarksFilter)) {
                    $('#activityLogTable tbody').append('<tr><td colspan="9" class="text-center text-muted">No matching records.</td></tr>');
                }
            }

            $('#activityLogFilterParent, #activityLogFilterSku, #activityLogFilterReason, #activityLogFilterPerson, #activityLogFilterRemarks').on('keyup', function () {
                $('#activityLogTable tbody tr').filter(function () { return $(this).find('td').length === 1; }).remove();
                filterActivityLogTable();
            });
            $('#activityLogClearFilters').on('click', function () {
                $('#activityLogFilterParent, #activityLogFilterSku, #activityLogFilterReason, #activityLogFilterPerson, #activityLogFilterRemarks').val('');
                $('#activityLogTable tbody tr').filter(function () { return $(this).find('td').length === 1; }).remove();
                filterActivityLogTable();
            });

            // Merged LOG column: click name/date text to open SKU activity history
            $(document).on('click', '.view-activity-logs-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const sku = $(this).data('sku') || $(this).closest('.view-activity-logs-btn').data('sku');
                if (sku) showSkuHistory(sku);
            });

            $(document).on('keydown', '.view-activity-logs-btn', function (e) {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                e.preventDefault();
                const sku = $(this).data('sku');
                if (sku) showSkuHistory(sku);
            });

            //call after checked the appr-IH checkbox
            $('#ebay-table').on('change', '.ih-approve-checkbox', function () {
                const $checkbox = $(this);
                const $row = $(this).closest('tr');
                const sku = $row.find('.sku-hidden').val();
                const approvedByIH = $checkbox.is(':checked') ? 1 : 0;
                const index = parseInt($checkbox.data('index'));

                $.ajax({
                    url: '/update-approved-by-ih',  
                    method: 'POST',
                    data: {
                        sku: sku,
                        approved_by_ih: approvedByIH,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function (res) {
                        if (res.success) {
                            if (!isNaN(index)) {
                                tableData[index].APPROVED_BY_IH = approvedByIH;
                            }

                            // $checkbox.prop('disabled', true); // Optional: disable after check
                            showNotification('success', 'IH approval saved.');
                        } else {
                            $checkbox.prop('checked', false);
                            showNotification('danger', res.message || 'Failed to save IH approval.');
                        }
                    },
                    error: function () {
                        $checkbox.prop('checked', false);
                        showNotification('danger', 'Server error. Could not save IH approval.');
                    }
                });
            });


            //call after checked the  R&A field checkbox
            $('#ebay-table').on('change', '.ra-checkbox', function () {
                const $checkbox = $(this);
                const sku = $checkbox.data('sku');
                const isChecked = $checkbox.is(':checked') ? 1 : 0;
                
                $.ajax({
                    url: '/update-ra-status',
                    method: 'POST',
                    data: {
                        sku: sku,
                        is_ra_checked: isChecked,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function (res) {
                    if (res.success) {
                        showNotification('success', `R&A updated for SKU: ${sku}`);
                    } else {
                        $checkbox.prop('checked', !$checkbox.is(':checked')); // revert change
                        showNotification('danger', `Failed to update R&A for SKU: ${sku}`);
                    }
                    },
                    error: function (xhr) {
                        $checkbox.prop('checked', !$checkbox.is(':checked'));
                        console.error(xhr.responseText); // to inspect what went wrong
                        showNotification('danger', `Error updating R&A for SKU: ${sku}`);
                    }
                });
            });

           





            function initRAEditHandlers() {
                $(document).on('click', '.edit-icon', function(e) {
                    e.stopPropagation();
                    const $icon = $(this);
                    const $checkbox = $icon.siblings('.ra-checkbox');
                    const $row = $checkbox.closest('tr');
                    const rowData = filteredData.find(item => item['Sl'] == $row.find('td:eq(0)')
                        .text());

                    if ($icon.hasClass('fa-pen')) {
                        // Enter edit mode
                        $checkbox.prop('disabled', false)
                            .data('original-value', $checkbox.is(':checked'));
                        $icon.removeClass('fa-pen text-primary')
                            .addClass('fa-save text-success')
                            .attr('title', 'Save Changes');
                    } else {
                        // Prepare data for saveChanges
                        const $cell = $checkbox.closest('.ra-cell');
                        const slNo = $row.find('td:eq(0)').text();
                        const title = "R&A";
                        const updatedValue = $checkbox.is(':checked') ? "true" : "false";

                        // Show saving indicator
                        $icon.html('<i class="fas fa-spinner fa-spin"></i>');

                        saveChanges(
                            $cell,
                            title,
                            slNo,
                            false, // isHyperlink
                            updatedValue,
                            true // isCheckbox
                        );

                        // Immediately disable checkbox after save
                        $checkbox.prop('disabled', true);
                        $icon.removeClass('fa-save text-success')
                            .addClass('fa-pen text-primary');
                    }
                });

                // Handle direct checkbox changes (for keyboard accessibility)
                $(document).on('change', '.ra-checkbox:not(:disabled)', function(e) {
                    e.stopPropagation();
                    $(this).siblings('.edit-icon').trigger('click');
                });
            }

            window.openModal = function(selectedItem, type) {
                try {
                    // Handle both string and object inputs
                    let itemData;
                    if (typeof selectedItem === 'string') {
                        try {
                            itemData = JSON.parse(selectedItem);
                        } catch (e) {
                            try {
                                itemData = JSON.parse(decodeURIComponent(selectedItem));
                            } catch (e2) {
                                console.error("Error parsing item data:", e2);
                                showNotification('danger', 'Failed to open details view. Data format error.');
                                return;
                            }
                        }
                    } else {
                        itemData = selectedItem;
                    }

                    if (!itemData || typeof itemData !== 'object') {
                        console.error("Invalid item data:", itemData);
                        showNotification('danger', 'Failed to open details view. Invalid data.');
                        return;
                    }

                    const itemId = itemData['Sl'] || 'unknown';
                    const modalId = `modal-${itemId}-${type.replace(/\s+/g, '-').toLowerCase()}`;

                    // Check cache first - use the cached data if available
                    const cachedData = ebayDataCache.get(itemId);
                    const dataToUse = cachedData || itemData;

                    // Store the data in cache if it wasn't already
                    if (!cachedData) {
                        ebayDataCache.set(itemId, itemData);
                    }

                    // Check if this modal already exists
                    const existingModal = ModalSystem.modals.find(m => m.id === modalId);
                    if (existingModal) {
                        // Just bring it to front if it exists
                        ModalSystem.bringToFront(existingModal);
                        return;
                    }

                    // Create modal content based on type
                    const mainContainer = document.createElement('div');
                    mainContainer.className = 'd-flex flex-nowrap align-items-start gap-3 p-3 overflow-auto';

                    // Common fields for all modal types
                    const commonFields = [{
                            title: 'Parent',
                            content: dataToUse['Parent']
                        },
                        {
                            title: 'SKU',
                            content: dataToUse['(Child) sku']
                        }
                    ];

                    // Fields specific to each modal type
                 

                    // Combine common fields with type-specific fields
                    fieldsToDisplay = [...commonFields, ...fieldsToDisplay];

                    // Create cards for each field
                    fieldsToDisplay.forEach(field => {
                        if (field.isSectionHeader) {
                            // Create section container
                            const sectionContainer = document.createElement('div');
                            sectionContainer.className = 'd-flex flex-column';

                            // Section header
                            const header = document.createElement('div');
                            header.className = 'fw-bold text-nowrap';
                            header.style.cssText = `
                                padding-left: 8px;
                                margin-bottom: 3px;
                                color: rgb(73, 80, 87);
                                position: relative;
                                z-index: 1;
                            `;
                            header.textContent = field.title;
                            sectionContainer.appendChild(header);

                            // Cards row
                            const cardsRow = document.createElement('div');
                            cardsRow.className = 'd-flex flex-nowrap gap-2';
                            cardsRow.style.marginTop = '2px';

                            // Create cards for each child field
                            field.children.forEach(childField => {
                                const card = createFieldCard(childField, dataToUse, type,
                                    itemId);
                                cardsRow.appendChild(card);
                            });

                            sectionContainer.appendChild(cardsRow);
                            mainContainer.appendChild(sectionContainer);
                        } else {
                            // Create standalone card
                            const card = createFieldCard(field, dataToUse, type, itemId);
                            mainContainer.appendChild(card);
                        }
                    });

                    // Create modal with the content
                    const modal = ModalSystem.createModal(
                        modalId,
                        `${type.charAt(0).toUpperCase() + type.slice(1)} Details`,
                        mainContainer.outerHTML
                    );

                    // Show the modal
                    ModalSystem.showModal(modalId);

                    // Setup edit handlers after modal is shown
                    setTimeout(() => {
                        setupEditHandlers(modalId);
                    }, 100);
                } catch (error) {
                    console.error("Error in openModal:", error);
                    showNotification('danger', 'Failed to open details view. Please try again.');
                }
            };

            // Helper function to create a field card
            function createFieldCard(field, data, type, itemId) {
                const hyperlinkFields = ['link 1', 'link 2', 'link 3'];

                const editableFields = ['S price', 'LMP 1', 'link 1', 'lmp 2', 'link 2', 'lmp 3', 'link 3',
                    'HIDE', 'LISTED', 'LIVE / ACTIVE', 'VISIBILITY ISSUE', 'INV SYNCED',
                    'RIGHT CATEGORY', 'INCOMPLETE LISTING', 'BUYBOX ISSUE', 'SEO  (KW RICH) ISSUE',
                    'TITLE ISSUEAD ISSUE', 'AD ISSUE', 'BP ISSUE', 'DESCR ISSUE', 'SPECS ISSUE',
                    'IMG ISSUE', 'CATEGORY ISSUE', 'MAIN IMAGE ISSUE', 'PRICE ISSUE',
                    'REVIEW ISSUE', 'WRONG KW IN LISTING', 'CVR ISSUE', 'REV ISSUE',
                    'IMAGE ISSUE', 'VID ISSUE', 'USP HIGHLIGHT ISSUE', 'SPECS ISSUES',
                    'MISMATCH ISSUE', 'NOTES', 'ACTION', 'TITLE ISSUE'
                ];

                const percentageFields = ['KwCtrL60', 'KwCtrL30', 'KwCtrL7', 'PFT %', 'ROI%',
                    'a+spft', 'a+ROI', 'SCVR', 'KwCvrL60', 'KwCvrL30', 'KwCvrL7',
                    'PmtCvrL30', 'PmtCvrL7', 'KwCtrL60', 'KwCtrL30', 'KwCtrL7', 'PmtCtrL30',
                    'PmtCtrL7', 'KwAcosL60', 'KwAcosL30', 'KwAcosL7', 'KwCvrL30', 'KwCvrL7',
                    'Ub 7',
                    'Ub yes',
                    'PmtCtrL30', 'PmtCtrL7', 'PmtAcosL30', 'PmtAcosL7', 'PmtCvrL30',
                    'PmtCvrL7',
                    'Pmt%', 'TacosL30'
                ];

                // const getIndicatorColor = (fieldTitle, fieldValue) => {
                //     const value = (fieldValue * 100).toFixed(2) || 0;

                //     if (type === 'price view') {
                //         if (['PFT %', 'Spft%'].includes(fieldTitle)) {
                //             if (value < 10) return 'red';
                //             if (value >= 10 && value < 15) return 'yellow';
                //             if (value >= 15 && value < 20) return 'blue';
                //             if (value >= 20 && value < 40) return 'green';
                //             if (value >= 40) return 'pink';
                //         }

                //         if (fieldTitle === 'ROI%') {
                //             if (value < 50) return 'red';
                //             if (value >= 50 && value < 75) return 'yellow';
                //             if (value >= 75 && value < 125) return 'green';
                //             if (value >= 125) return 'pink';
                //         }

                //         if (['a+spft', 'a+ROI'].includes(fieldTitle)) {
                //             return 'gray'; // Missing in sheet
                //         }

                //         return 'gray';
                //     }

                //     if (type === 'visibility view') {
                //         if (['KwCtrL60', 'KwCtrL30', 'KwCtrL7', 'PmtCtrL30', 'PmtCtrL7'].includes(fieldTitle)) {
                //             return 'gray'; // Marked as missing
                //         }

                //         return 'gray';
                //     }

                //     if (type === 'advertisement view') {
                //         if (['KwAcosL60', 'KwAcosL30', 'KwAcosL7', 'TacosL30'].includes(fieldTitle)) {
                //             if (value == 0 || value == 100) return 'red';
                //             if (value > 0 && value <= 7) return 'pink';
                //             if (value > 7 && value <= 14) return 'green';
                //             if (value > 14 && value <= 21) return 'yellow';
                //             if (value > 21) return 'red';
                //         }

                //         if (['KwCvrL30', 'KwCvrL7'].includes(fieldTitle)) {
                //             if (value < 7) return 'red';
                //             if (value > 7 && value <= 13) return 'green';
                //             if (value > 13) return 'pink';
                //         }

                //         if (['Ub 7', 'Ub yes'].includes(fieldTitle)) {
                //             if (value < 50) return 'red';
                //             if (value >= 50 && value <= 90) return 'green';
                //             if (value > 90) return 'pink';
                //         }

                //         if (['PmtAcosL30', 'PmtAcosL7'].includes(fieldTitle)) {
                //             if (value == 0) return 'red';
                //             if (value > 0 && value <= 10) return 'pink';
                //             if (value > 10 && value <= 20) return 'green';
                //             if (value > 20) return 'red';
                //         }

                //         if (fieldTitle === 'PmtCvrL30') {
                //             if (value < 7) return 'red';
                //             if (value > 7 && value < 13) return 'green';
                //             if (value >= 13) return 'pink';
                //         }

                //         if (fieldTitle === 'PmtCvrL7') {
                //             if (value < 7) return 'red';
                //             if (value > 7 && value < 14) return 'green';
                //             if (value >= 14) return 'pink';
                //         }

                //         if (['KwCtrL60', 'KwCtrL30', 'KwCtrL7', 'PmtCtrL30', 'PmtCtrL7', 'Pmt%'].includes(
                //                 fieldTitle)) {
                //             return 'gray'; // Missing in sheet
                //         }

                //         return 'gray';
                //     }

                //     if (type === 'conversion view') {
                //         if (['Scvr', 'KwCvr60', 'KwCvr30', 'PtCvr60', 'PtCvr30', 'DspCvr60', 'DspCvr30',
                //                 'HdCvr60',
                //                 'HdCvr30', 'TCvr60', 'TCvr30'
                //             ].includes(fieldTitle)) {
                //             if (value <= 7) return 'red';
                //             if (value > 7 && value <= 13) return 'green';
                //             if (value > 13) return 'pink';
                //         }
                //         return 'gray';
                //     }

                //     return 'gray';
                // };

                let content = field.content === null || field.content === undefined || field.content === '' ? ' ' :
                    field.content;
                const showStatusIndicator = statusIndicatorFields[type]?.includes(field.title) || false;
                const indicatorColor = showStatusIndicator ? getIndicatorColor(field.title, content) : '';
                const isHyperlink = hyperlinkFields.includes(field.title) || field.isHyperlink;
                const isCheckbox = field.isCheckbox || false;

                // Create card element
                const card = document.createElement('div');
                card.className =
                    `card flex-shrink-0 position-relative ${showStatusIndicator ? 'card-bg-' + indicatorColor : ''}`;
                card.style.cssText = `
                    min-width: 160px;
                    width: auto;
                    max-width: 100%;
                    margin-top: 0px;
                    border-radius: 8px;
                    box-shadow: rgba(0, 0, 0, 0.1) 0px 2px 4px;
                `;

                // Add hidden SL No input
                const slInput = document.createElement('input');
                slInput.type = 'hidden';
                slInput.className = 'hidden-sl-no';
                slInput.value = itemId;
                card.appendChild(slInput);

                // Add hidden field name input
                const fieldInput = document.createElement('input');
                fieldInput.type = 'hidden';
                fieldInput.className = 'hidden-field-name';
                fieldInput.value = field.title;
                card.appendChild(fieldInput);

                // if (percentageFields.includes(field.title) && typeof content ===
                //     'number') {
                //     content = `${(content * 100).toFixed(2)}%`;
                // }

                // Add edit icon if field is editable
                if (editableFields.includes(field.title)) {
                    const editIcon = document.createElement('div');
                    editIcon.className = 'position-absolute top-0 end-0 p-2 edit-icon';
                    editIcon.style.cssText = 'cursor:pointer; z-index: 1;';
                    editIcon.innerHTML = '<i class="fas fa-pen text-primary"></i>';
                    card.appendChild(editIcon);
                }

                const cardBody = document.createElement('div');
                cardBody.className = 'card-body';
                cardBody.style.padding = '0.75rem';
                cardBody.style.position = 'relative';

                // Add card title
                const cardTitle = document.createElement('h6');
                cardTitle.className = 'card-title';
                cardTitle.style.cssText = `
                    font-size: 0.85rem;
                    margin-bottom: 0.5rem;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    padding-right: 24px;
                `;
                cardTitle.textContent = field.title;
                cardBody.appendChild(cardTitle);

                // Add card content
                const cardContent = document.createElement('p');
                cardContent.className = 'card-text editable-content';
                cardContent.setAttribute('data-is-hyperlink', isHyperlink);

                if (isCheckbox) {
                    // Create checkbox container
                    const checkboxContainer = document.createElement('div');
                    checkboxContainer.className = 'form-check form-switch';

                    // Create checkbox input
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.className = 'form-check-input';
                    checkbox.checked = content === true || content === 'true';
                    checkbox.disabled = true;

                    checkboxContainer.appendChild(checkbox);
                    cardContent.appendChild(checkboxContainer);
                } else if (isHyperlink) {
                    const link = document.createElement('a');
                    link.href = content;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.textContent = content.length > 30 ?
                        content.substring(0, 15) + '...' + content.slice(-10) :
                        content;
                    cardContent.appendChild(link);
                } else {
                    cardContent.textContent = content;
                }

                cardBody.appendChild(cardContent);
                card.appendChild(cardBody);

                return card;
            }

            function setupEditHandlers(modalId) {
                const modalElement = document.getElementById(modalId);
                if (!modalElement) return;

                $(modalElement).off('click', '.edit-icon, .save-icon');

                $(modalElement).on('click', '.edit-icon', function(e) {
                    e.stopPropagation();

                    const icon = $(this);
                    const card = icon.closest('.card');
                    const contentElement = card.find('.editable-content');
                    const checkbox = contentElement.find('.form-check-input');
                    const title = card.find('.card-title').text().trim();

                    // If it's a checkbox field, enable it and change to save icon
                    if (checkbox.length > 0) {
                        checkbox.prop('disabled', false);
                        icon.html('<i class="fas fa-check text-success"></i>')
                            .removeClass('edit-icon')
                            .addClass('save-icon');
                        return;
                    }

                    const isHyperlink = contentElement.data('is-hyperlink');
                    const slNo = card.find('.hidden-sl-no').val();

                    if (currentEditingElement && currentEditingElement.is(contentElement)) {
                        return;
                    }

                    if (isEditMode && currentEditingElement) {
                        exitEditMode(currentEditingElement);
                    }

                    let originalContent = contentElement.text().trim();
                    if (isHyperlink && contentElement.find('a').length) {
                        originalContent = contentElement.find('a').attr('href');
                    }

                    contentElement.data('original-content', originalContent)
                        .html(originalContent)
                        .attr('contenteditable', 'true')
                        .addClass('border border-primary')
                        .focus();

                    isEditMode = true;
                    currentEditingElement = contentElement;

                    icon.html('<i class="fas fa-check text-success"></i>')
                        .removeClass('edit-icon')
                        .addClass('save-icon');
                });

                // Save handler
                $(modalElement).on('click', '.save-icon', function(e) {
                    e.stopPropagation();
                    const icon = $(this);
                    const card = icon.closest('.card');
                    const contentElement = card.find('.editable-content');
                    const checkbox = contentElement.find('.form-check-input');
                    const title = card.find('.card-title').text().trim();
                    const slNo = card.find('.hidden-sl-no').val();
                    const isHyperlink = contentElement.data('is-hyperlink');

                    // Get the updated value
                    let updatedValue;
                    if (checkbox.length > 0) {
                        updatedValue = checkbox.prop('checked') ? "true" : "false";
                        checkbox.prop('disabled', true);
                    } else {
                        updatedValue = contentElement.text().trim();
                        if (isHyperlink && contentElement.find('a').length) {
                            updatedValue = contentElement.find('a').attr('href');
                        }
                    }

                    saveChanges(contentElement, title, slNo, isHyperlink, updatedValue, checkbox.length >
                        0);
                });
            }

            function exitEditMode(contentElement) {
                const isCheckbox = contentElement.find('.form-check-input').length > 0;

                if (isCheckbox) {
                    contentElement.find('.form-check-input').prop('disabled', true);
                } else {
                    const isHyperlink = contentElement.data('is-hyperlink');
                    const originalContent = contentElement.data('original-content');

                    if (originalContent) {
                        if (isHyperlink) {
                            const displayText = originalContent.length > 30 ?
                                originalContent.substring(0, 15) + '...' + originalContent.slice(-10) :
                                originalContent;
                            contentElement.html(
                                `<a href="${originalContent}" target="_blank" rel="noopener noreferrer">${displayText}</a>`
                            );
                        } else {
                            contentElement.text(originalContent);
                        }
                    }

                    contentElement.attr('contenteditable', 'false')
                        .removeClass('border border-primary');
                }

                const card = contentElement.closest('.card');
                card.find('.save-icon').html('<i class="fas fa-pen text-primary"></i>')
                    .removeClass('save-icon')
                    .addClass('edit-icon');

                isEditMode = false;
                currentEditingElement = null;
            }

            function saveChanges(contentElement, title, slNo, isHyperlink, updatedValue, isCheckbox, rowElement) {
                const card = contentElement.closest('.card') || contentElement.closest('tr');
                const itemId = card.find('.hidden-sl-no').val() || slNo;
                const saveIcon = card.find('.save-icon') || card.find('.edit-icon');

                // Prepare data for API call
                const data = {
                    slNo: parseInt(itemId),
                    updates: {
                        [title]: updatedValue
                    }
                };

                // Show loading indicator
                if (saveIcon) {
                    saveIcon.html('<i class="fas fa-spinner fa-spin text-primary"></i>');
                }

                // 1. First update the cache immediately
                const cacheUpdateValue = isCheckbox ? (updatedValue === "true") : updatedValue;
                ebayDataCache.updateField(itemId, title, cacheUpdateValue);

                // 2. Update the filteredData array to reflect the change
                const index = filteredData.findIndex(item => item['Sl'] == itemId);
                if (index !== -1) {
                    filteredData[index][title] = cacheUpdateValue;

                    // If this is an R&A update, ensure the raw_data is also updated
                    if (title === 'R&A' && filteredData[index].raw_data) {
                        filteredData[index].raw_data[title] = cacheUpdateValue;
                    }
                }

                // 3. Update the UI immediately
                if (rowElement) {
                    // For table rows (R&A column)
                    const checkbox = rowElement.find('.ra-checkbox');
                    if (checkbox.length) {
                        checkbox.prop('checked', cacheUpdateValue);
                    }
                } else {
                    // For modal cards
                    if (isCheckbox) {
                        contentElement.find('.form-check-input').prop('checked', cacheUpdateValue);
                    } else if (isHyperlink) {
                        const displayText = cacheUpdateValue.length > 30 ?
                            cacheUpdateValue.substring(0, 15) + '...' + cacheUpdateValue.slice(-10) :
                            cacheUpdateValue;
                        contentElement.html(
                            `<a href="${cacheUpdateValue}" target="_blank" rel="noopener noreferrer">${displayText}</a>`
                        );
                    } else {
                        contentElement.text(cacheUpdateValue);
                    }
                }

                // 4. Send the update to the server with dynamic URL
                $.ajax({
                    method: 'POST',
                    url: window.location.origin + (window.location.pathname.includes('/public') ?
                        '/public' : '') + '/api/update-ebay-column',
                    data: JSON.stringify(data),
                    contentType: 'application/json',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        // Update was already done in cache, just show success
                        if (saveIcon) {
                            saveIcon.html('<i class="fas fa-pen text-primary"></i>')
                                .removeClass('save-icon')
                                .addClass('edit-icon');
                        }

                        // Make the field uneditable again
                        if (!rowElement) {
                            if (isCheckbox) {
                                contentElement.find('.form-check-input').prop('disabled', true);
                            } else {
                                contentElement.attr('contenteditable', 'false')
                                    .removeClass('border border-primary');
                            }
                        }

                        showNotification('success', `${title} Updated Successfully`);

                        // If this was an R&A update from the table, ensure UI is consistent
                        if (rowElement) {
                            checkParentRAStatus();
                            renderTable();
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Update failed:', {
                            status: xhr.status,
                            error: error,
                            response: xhr.responseText
                        });

                        // Revert changes on error
                        const originalValue = contentElement.data('original-value');

                        // Revert cache
                        ebayDataCache.updateField(itemId, title, originalValue);

                        // Revert filteredData
                        if (index !== -1) {
                            filteredData[index][title] = originalValue;
                            if (title === 'R&A' && filteredData[index].raw_data) {
                                filteredData[index].raw_data[title] = originalValue;
                            }
                        }

                        // Revert UI
                        if (rowElement) {
                            const checkbox = rowElement.find('.ra-checkbox');
                            if (checkbox.length) {
                                checkbox.prop('checked', originalValue);
                            }
                            renderTable();
                        } else {
                            if (isCheckbox) {
                                contentElement.find('.form-check-input')
                                    .prop('checked', originalValue)
                                    .prop('disabled', true);
                            } else if (isHyperlink) {
                                const displayText = originalValue.length > 30 ?
                                    originalValue.substring(0, 15) + '...' + originalValue.slice(-10) :
                                    originalValue;
                                contentElement.html(
                                    `<a href="${originalValue}" target="_blank" rel="noopener noreferrer">${displayText}</a>`
                                );
                            } else {
                                contentElement.text(originalValue);
                            }
                        }

                        if (saveIcon) {
                            saveIcon.html('<i class="fas fa-pen text-primary"></i>')
                                .removeClass('save-icon')
                                .addClass('edit-icon');
                        }

                        // Make sure field is uneditable after error
                        if (!rowElement && !isCheckbox) {
                            contentElement.attr('contenteditable', 'false')
                                .removeClass('border border-primary');
                        }

                        let errorMessage = 'Update failed - please try again';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMessage = xhr.responseJSON.message;
                        }

                        showNotification('danger', errorMessage, title);
                    }
                });
            }

            // Initialize tooltips
            function initTooltips() {
                $('[data-bs-toggle="tooltip"]').tooltip({
                    trigger: 'hover',
                    placement: 'top',
                    boundary: 'window',
                    container: 'body',
                    offset: [0, 5],
                    template: '<div class="tooltip" role="tooltip">' +
                        '<div class="tooltip-arrow"></div>' +
                        '<div class="tooltip-inner"></div></div>'
                });
            }

            // Make columns resizable
            function initResizableColumns() {
                const $table = $('#ebay-table');
                const $headers = $table.find('th');
                let startX, startWidth, columnIndex;

                $headers.each(function() {
                    $(this).append('<div class="resize-handle"></div>');
                });

                $table.on('mousedown', '.resize-handle', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    isResizing = true;
                    $(this).addClass('resizing');

                    const $th = $(this).parent();
                    columnIndex = $th.index();
                    startX = e.pageX;
                    startWidth = $th.outerWidth();

                    $('body').css('user-select', 'none');
                });

                $(document).on('mousemove', function(e) {
                    if (!isResizing) return;

                    const $resizer = $('.resize-handle.resizing');
                    if ($resizer.length) {
                        const $th = $resizer.parent();
                        const newWidth = startWidth + (e.pageX - startX);
                        $th.css('width', newWidth + 'px');
                        $th.css('min-width', newWidth + 'px');
                        $th.css('max-width', newWidth + 'px');
                    }
                });

                $(document).on('mouseup', function(e) {
                    if (!isResizing) return;

                    e.stopPropagation();
                    $('.resize-handle').removeClass('resizing');
                    $('body').css('user-select', '');
                    isResizing = false;
                });
            }

            // Initialize sorting functionality
            // function initSorting() {
            //     $('th[data-field]').addClass('sortable').on('click', function(e) {
            //         if (isResizing) {
            //             e.stopPropagation();
            //             return;
            //         }

            //         // Prevent sorting when clicking on search inputs
            //         if ($(e.target).is('input') || $(e.target).closest('.position-relative').length) {
            //             return;
            //         }

            //         const th = $(this).closest('th');
            //         const thField = th.data('field');
            //         const dataField = thField === 'parent' ? 'Parent' : thField;

            //         // Toggle direction if clicking same column, otherwise reset to ascending
            //         if (currentSort.field === dataField) {
            //             currentSort.direction *= -1;
            //         } else {
            //             currentSort.field = dataField;
            //             currentSort.direction = 1;
            //         }

            //         // Update UI arrows
            //         $('.sort-arrow').html('↓');
            //         $(this).find('.sort-arrow').html(currentSort.direction === 1 ? '↑' : '↓');

            //         // Sort with fresh data
            //         const freshData = [...tableData];
            //         freshData.sort((a, b) => {
            //             const valA = a[dataField] || '';
            //             const valB = b[dataField] || '';

            //             // Numeric comparison for numeric fields
            //             if (dataField === 'sl_no' || dataField === 'INV' || dataField === 'L30') {
            //                 return (parseFloat(valA) - parseFloat(valB)) * currentSort.direction;
            //             }

            //             // String comparison for other fields
            //             return String(valA).localeCompare(String(valB)) * currentSort.direction;
            //         });

            //         filteredData = freshData;
            //         currentPage = 1;
            //         renderTable();
            //     });
            // }

            function initSorting() {
                $('th[data-field]').addClass('sortable').off('click').on('click', function (e) {
                    if (isResizing) {
                        e.stopPropagation();
                        return;
                    }

                    // Prevent sorting when clicking inside inputs/selects
                    if ($(e.target).is('input, select') || $(e.target).closest('.position-relative').length) {
                        return;
                    }

                    const $th = $(this);
                    const dataField = $th.data('field');

                    if (!dataField || dataField === 'shopify_push' || dataField === 'bulk-select') return;

                    const sortField = dataField === 'parent'
                        ? 'Parent'
                        : (dataField === 'activityLog' ? 'HISTORY' : (dataField === 'lastVerifiedQty' ? 'LAST_VERIFIED_QTY' : dataField));

                    // Toggle sort direction
                    if (currentSort.field === sortField) {
                        currentSort.direction *= -1;
                    } else {
                        currentSort.field = sortField;
                        currentSort.direction = 1;
                    }

                    // Update UI arrows
                    // Sort icons stay hidden; keep direction state for click-to-sort only
                    $('th .sort-arrow').html('');
                    $th.find('.sort-arrow').html('');

                    // Sort tableData (not just filteredData)
                    const sorted = [...filteredData].sort((a, b) => {
                        let valA = a[sortField] ?? '';
                        let valB = b[sortField] ?? '';

                        // Explicitly handle numeric fields (INV, L30, DIL, etc.)
                        const numericFields = ['INV', 'L30', 'DIL', 'ON_HAND', 'COMMITTED', 'AVAILABLE_TO_SELL', 'UNAVAILABLE', 'INCOMING', 'LAST_VERIFIED_QTY'];
                        if (numericFields.includes(sortField)) {
                            valA = parseFloat(valA) || 0;
                            valB = parseFloat(valB) || 0;
                            return (valA - valB) * currentSort.direction;
                        }

                        // Handle numbers (for other numeric fields)
                        const numA = parseFloat(valA);
                        const numB = parseFloat(valB);
                        if (!isNaN(numA) && !isNaN(numB) && valA !== '' && valB !== '') {
                            return (numA - numB) * currentSort.direction;
                        }

                        // Fallback: string compare
                        return String(valA).localeCompare(String(valB)) * currentSort.direction;
                    });

                    filteredData = sorted;
                    currentPage = 1;
                    renderTable();
                });
            }


            // Initialize pagination
            function initPagination() {
                $('#first-page').on('click', function() {
                    currentPage = 1;
                    renderTable();
                });

                $('#prev-page').on('click', function() {
                    if (currentPage > 1) {
                        currentPage--;
                        renderTable();
                    }
                });

                $('#next-page').on('click', function() {
                    const totalPages = Math.ceil(filteredData.length / rowsPerPage);
                    if (currentPage < totalPages) {
                        currentPage++;
                        renderTable();
                    }
                });

                $('#last-page').on('click', function() {
                    const totalPages = Math.ceil(filteredData.length / rowsPerPage);
                    currentPage = totalPages || 1;
                    renderTable();
                });
            }

            function updatePaginationInfo() {
                // Show pagination with proper info
                $('.pagination-controls').show();
                
                const totalRows = filteredData.length;
                const totalPages = Math.ceil(totalRows / rowsPerPage);
                const startRow = totalRows === 0 ? 0 : (currentPage - 1) * rowsPerPage + 1;
                const endRow = Math.min(currentPage * rowsPerPage, totalRows);
                
                $('#visible-rows').text(`Showing ${startRow}-${endRow} of ${totalRows}`);
                $('#page-info').text(`Page ${currentPage} of ${totalPages || 1}`);
                
                // Enable/disable pagination buttons
                $('#first-page, #prev-page').prop('disabled', currentPage === 1 || totalPages === 0);
                $('#next-page, #last-page').prop('disabled', currentPage >= totalPages || totalPages === 0);
            }

            // Debounce helper: reduces API/CPU cost on repeated keyup
            function debounce(fn, ms) {
                let t = null;
                return function() {
                    const args = arguments;
                    if (t) clearTimeout(t);
                    t = setTimeout(function() { fn.apply(this, args); }, ms);
                };
            }

            // Initialize column toggle functionality
            function initColumnToggle() {
                const $table = $('#ebay-table');
                const $headers = $table.find('th[data-field]');
                const $menu = $('#columnToggleMenu');
                const $dropdownBtn = $('#hideColumnsBtn');

                $menu.empty();

                $headers.each(function() {
                    const $th = $(this);
                    if ($th.data('no-column-toggle')) return;
                    const field = $th.data('field');
                    const title = $th.text().trim().replace(' ↓', '');

                    const $item = $(`
                        <div class="column-toggle-item">
                            <input type="checkbox" class="column-toggle-checkbox" 
                                   id="toggle-${field}" data-field="${field}" checked>
                            <label for="toggle-${field}">${title}</label>
                        </div>
                    `);

                    $menu.append($item);
                });

                $dropdownBtn.on('click', function(e) {
                    e.stopPropagation();
                    $menu.toggleClass('show');
                });

                $(document).on('click', function(e) {
                    if (!$(e.target).closest('.custom-dropdown').length) {
                        $menu.removeClass('show');
                    }
                });

                $menu.on('change', '.column-toggle-checkbox', function() {
                    const field = $(this).data('field');
                    const isVisible = $(this).is(':checked');

                    const colIndex = $headers.filter(`[data-field="${field}"]`).index();
                    $table.find('tr').each(function() {
                        $(this).find('td, th').eq(colIndex).toggle(isVisible);
                    });
                });

                $('#showAllColumns').on('click', function() {
                    $menu.find('.column-toggle-checkbox').prop('checked', true).trigger('change');
                    $menu.removeClass('show');
                });
            }

            // Initialize filters
            function initFilters() {
                $('.dropdown-menu').on('click', '.column-filter', function(e) {
                    e.preventDefault();
                    const $this = $(this);
                    const column = $this.data('column');
                    const color = $this.data('color');
                    const text = $this.find('span').text().trim();

                    $this.closest('.dropdown')
                        .find('.dropdown-toggle')
                        .html(`<span class="status-circle ${color}"></span> ${column} (${text})`);

                    state.filters[column] = color;
                    $this.closest('.dropdown-menu').removeClass('show');
                    applyColumnFilters();
                });

                // Entry type filter
                $('.entry-type-filter').on('click', function(e) {
                    e.preventDefault();
                    const value = $(this).data('value');
                    const text = $(this).text();

                    $('#entryTypeFilter').html(`Entry Type: ${text}`);
                    state.filters.entryType = value;
                    $('.dropdown-menu').removeClass('show');
                    applyColumnFilters();
                });
            }

            // Apply column filters
            function applyColumnFilters() {
                if (isNavigationActive) {
                    showCurrentParent();
                    return;
                }

                console.log('Applying column filters...');
                filteredData = [...tableData]; // start fresh

                // Apply Data Type filter
                const rowTypeFilter = $('#row-data-type').val();
                if (rowTypeFilter === 'parent') {
                    filteredData = filteredData.filter(item => item.is_parent === true);
                } else if (rowTypeFilter === 'sku') {
                    filteredData = filteredData.filter(item => item.is_parent === false);
                }

                // Apply any other active filters if you have them
                if (state.filters && Object.keys(state.filters).length > 0) {
                    Object.entries(state.filters).forEach(([column, filterValue]) => {
                        if (filterValue === 'all') return;

                        filteredData = filteredData.filter(item => {
                            if (column === 'entryType') {
                                if (filterValue === 'parent') return item.is_parent === true;
                                if (filterValue === 'child') return item.is_parent === false;
                                return true;
                            }

                            const color = getColorForColumn(column, item);
                            return color === filterValue;
                        });
                    });
                }

                currentPage = 1;
                renderTable();
                calculateTotals();
            }

            // Get color for column based on value
            function getColorForColumn(column, rowData) {
                if (!rowData || rowData[column] === undefined || rowData[column] === null || rowData[column] ===
                    '') {
                    return '';
                }

                // For OV CLICKS L30, use the raw value (not percentage)
                if (column === 'OV CLICKS L30') {
                    const value = parseInt(rowData[column]) || 0;
                    return value >= 30 ? 'green' : 'red';
                }

                const value = parseFloat(rowData[column]) * 100;

                // Special cases for numeric columns that must be valid numbers
                const numericColumns = ['PFT %', 'Roi', 'Tacos30', 'SCVR']; // Add other numeric columns as needed
                if (numericColumns.includes(column) && isNaN(value)) {
                    return '';
                }


                const colorRules = {
                    'Dil%': {
                        ranges: [25, 50],
                        colors: ['red', 'green', 'pink']
                    },
                    'E Dil%': {
                        ranges: [25, 50],
                        colors: ['red', 'green', 'pink']
                    },
                    'PFT %': {
                        ranges: [10, 15, 20, 40],
                        colors: ['red', 'yellow', 'blue', 'green', 'pink']
                    },
                    'Roi': {
                        ranges: [50, 75, 125],
                        colors: ['red', 'yellow', 'green', 'pink']
                    },
                    'Tacos30': {
                        ranges: [7, 14, 21],
                        colors: ['pink', 'green', 'yellow', 'red']
                    },
                    'SCVR': {
                        ranges: [4, 7, 10],
                        colors: ['red', 'yellow', 'green', 'pink']
                    }
                };

                const rule = colorRules[column] || {};
                if (!rule.ranges) return '';

                let colorIndex = rule.ranges.length; // Default to last color
                for (let i = 0; i < rule.ranges.length; i++) {
                    if (value < rule.ranges[i]) {
                        colorIndex = i;
                        break;
                    }
                }

                return rule.colors[colorIndex] || '';
            }

            // Calculate and display totals
            function calculateTotals() {
                try {
                    if (isLoading || filteredData.length === 0) {
                        resetMetricsToZero();
                        return;
                    }

                    const metrics = {
                        invTotal: 0,
                        ovL30Total: 0,
                        ovDilTotal: 0,
                        el30Total: 0,
                        eDilTotal: 0,
                        viewsTotal: 0,
                        pftSum: 0,
                        roiSum: 0,
                        tacosTotal: 0,
                        scvrSum: 0,
                        rowCount: 0,
                        onHand:0,
                        committed:0,
                        avlToSell:0
                    };

                    filteredData.forEach(item => {
                        const sku = String(item.SKU || '').trim().toUpperCase();
                        if (sku.startsWith('PARENT ')) return;

                        metrics.invTotal += parseFloat(item.INV) || 0;
                        metrics.ovL30Total += parseFloat(item.L30) || 0;
                        metrics.onHand += parseFloat(item.ON_HAND) || 0;
                        metrics.committed += parseFloat(item.COMMITTED) || 0;
                        metrics.avlToSell += parseFloat(item.AVAILABLE_TO_SELL) || 0;
                        metrics.el30Total += parseFloat(item['E L30']) || 0;
                        metrics.viewsTotal += parseFloat(item['OV CLICKS L30']) || 0;

                        // Make sure these property names match your data structure
                        metrics.pftSum += parseFloat(item['PFT %']) || 0;
                        metrics.roiSum += parseFloat(item.Roi) || 0; // Changed from ROI% to Roi
                        metrics.tacosTotal += parseFloat(item.Tacos30) ||
                            0; // Changed from TacosL30 to Tacos30
                        metrics.scvrSum += parseFloat(item.SCVR) || 0;
                        metrics.rowCount++;
                    });

                    // Calculate percentages
                    metrics.ovDilTotal = metrics.invTotal > 0 ?
                        (metrics.ovL30Total / metrics.invTotal) * 100 : 0;
                    metrics.eDilTotal = metrics.el30Total > 0 ?
                        (metrics.el30Total / metrics.ovL30Total) * 100 : 0;

                    const divisor = metrics.rowCount || 1;

                    // Summary row removed from table header; metric calculations kept for any future use

                } catch (error) {
                    console.error('Error in calculateTotals:', error);
                    resetMetricsToZero();
                }
            }

            function resetMetricsToZero() {
                // Summary row removed; no DOM elements to reset
            }

            // Initialize enhanced dropdowns
            function initEnhancedDropdowns() {
                // Define constants at the function level
                const minSearchLength = 1;

                // Parent dropdown
                const $parentSearch = $('#parentSearch');
                const $parentResults = $('#parentSearchResults');

                // SKU dropdown
                const $skuSearch = $('#skuSearch');
                const $skuResults = $('#skuSearchResults');

                // Initialize both dropdowns
                initEnhancedDropdown($parentSearch, $parentResults, 'Parent');
                initEnhancedDropdown($skuSearch, $skuResults, 'SKU');

                // Close dropdowns when clicking outside
                $(document).on('click', function(e) {
                    if (!$(e.target).closest('.dropdown-search-container').length) {
                        $('.dropdown-search-results').hide();
                    }
                });

                // Function to update dropdown results
                function updateDropdownResults($results, field, searchTerm) {
                    if (!tableData.length) return;

                    $results.empty();

                    // Get unique values for the field
                    const uniqueValues = [...new Set(tableData.map(item => String(item[field] || '')))];

                    const normalizedSearch = searchTerm.replace(/\s+/g, '').toLowerCase();

                    // Filter based on search term if provided
                    // const filteredValues = searchTerm.length >= minSearchLength ?
                    //     uniqueValues.filter(value =>
                    //         // value.toLowerCase().includes(searchTerm.toLowerCase())
                    //         const normalizedValue = value.replace(/\s+/g, '').toLowerCase();
                    //         return normalizedValue.includes(normalizedSearch);
                    //     ) :
                    //     uniqueValues;
                    const filteredValues =
                        searchTerm.length >= minSearchLength
                            ? uniqueValues.filter(value => {
                                const normalizedValue = value.replace(/\s+/g, '').toLowerCase();
                                return normalizedValue.includes(normalizedSearch);
                            })
                            : uniqueValues;

                    if (filteredValues.length) {
                        filteredValues.sort().forEach(value => {
                            if (value) {
                                $results.append(
                                    `<div class="dropdown-search-item" tabindex="0" data-value="${escAttr(value)}">${escAttr(value)}</div>`
                                );
                            }
                        });
                    } else {
                        $results.append('<div class="dropdown-search-item no-results">No matches found</div>');
                    }

                    $results.show();
                }

                // Function to filter the table by column value - now uses unified filter
                function filterByColumn(column, value) {
                    // Use unified filter function that applies all filters together
                    applyAllFilters();
                    currentPage = 1;
                    calculateTotals();
                }

                // Initialize a single dropdown
                function initEnhancedDropdown($input, $results, field) {
                    let timeout;

                    // Show dropdown when input is focused
                    $input.on('focus', function(e) {
                        e.stopPropagation();
                        updateDropdownResults($results, field, $(this).val().trim().toLowerCase());
                    });

                    // Handle input events
                    $input.on('input', function() {
                        clearTimeout(timeout);
                        const searchTerm = $(this).val().trim().toLowerCase();

                        if (searchTerm === '') {
                            applyAllFilters(); // Use unified filter
                            $results.hide();
                            return;
                        }

                        timeout = setTimeout(() => {
                            updateDropdownResults($results, field, searchTerm);
                            // Apply unified filter after updating dropdown
                            applyAllFilters();
                        }, 300);
                    });

                    // Handle item selection
                    $results.on('click', '.dropdown-search-item:not(.no-results)', function(e) {
                        e.preventDefault();
                        e.stopPropagation();

                        const value = $(this).attr('data-value') || '';
                        $input.val(value);
                        applyAllFilters(); // Use unified filter
                        $results.hide();
                    });

                    // Handle keyboard navigation
                    $input.on('keydown', function(e) {
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            const $firstItem = $results.find('.dropdown-search-item').first();
                            if ($firstItem.length) {
                                $firstItem.focus();
                                $results.show();
                            }
                        } else if (e.key === 'Escape') {
                            $results.hide();
                        }
                    });

                    $results.on('keydown', '.dropdown-search-item', function(e) {
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            $(this).next('.dropdown-search-item').focus();
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            const $prev = $(this).prev('.dropdown-search-item');
                            if ($prev.length) {
                                $prev.focus();
                            } else {
                                $input.focus();
                            }
                        } else if (e.key === 'Enter') {
                            e.preventDefault();
                            $(this).click();
                            $results.hide();
                        } else if (e.key === 'Escape') {
                            $results.hide();
                            $input.focus();
                        }
                    });
                }

                // $('#row-data-type').on('change', function() {
                //     const filterType = $(this).val();
                //     applyRowTypeFilter(filterType);
                // });
                $(document).on('change', '#row-data-type', function () {
                    const filterType = $(this).val();
                    applyRowTypeFilter(filterType);
                });

                $('#invFilter').on('change', function() {
                    applyAllFilters();
                });

                $('#l30Filter').on('change', function() {
                    applyAllFilters();
                });

                $('#dilFilter').on('change', function() {
                    applyAllFilters();
                });

                $('#statusFilter').on('change', function() {
                    applyAllFilters();
                });
                
                // Add direct event handlers for search inputs to trigger unified filter
                // Parent search
                $('#parentSearch').on('input', function() {
                    const value = $(this).val().trim();
                    if (value === '') {
                        applyAllFilters();
                    }
                });
                
                // SKU search
                $('#skuSearch').on('input', function() {
                    const value = $(this).val().trim();
                    if (value === '') {
                        applyAllFilters();
                    }
                });
            }

            // function initEnhancedDropdown($input, $results, field) {
            //     let timeout;
            //     const minSearchLength = 1;

            //     // Show dropdown when input is clicked
            //     $input.on('click', function(e) {
            //         e.stopPropagation();
            //         updateDropdownResults($results, field, $(this).val().trim().toLowerCase());
            //     });

            //     // Handle input events
            //     $input.on('input', function() {
            //         clearTimeout(timeout);
            //         const searchTerm = $(this).val().trim().toLowerCase();

            //         // If search is cleared, trigger filtering immediately
            //         if (searchTerm === '') {
            //             filterByColumn(field, '');
            //             $results.hide();
            //             return;
            //         }

            //         timeout = setTimeout(() => {
            //             updateDropdownResults($results, field, searchTerm);
            //         }, 300);
            //     });

            //     // Handle item selection
            //     $results.on('click', '.dropdown-search-item', function(e) {
            //         e.preventDefault();
            //         e.stopPropagation();

            //         const value = $(this).data('value');
            //         $input.val(value);
            //         filterByColumn(field, value);

            //         // Close the dropdown after selection
            //         $results.hide();

            //         // If you want to clear the filter when clicking the same value again
            //         if ($input.data('last-value') === value) {
            //             $input.val('');
            //             filterByColumn(field, '');
            //         }
            //         $input.data('last-value', value);
            //     });

            //     // Handle keyboard navigation
            //     $input.on('keydown', function(e) {
            //         if (e.key === 'ArrowDown') {
            //             e.preventDefault();
            //             const $firstItem = $results.find('.dropdown-search-item').first();
            //             if ($firstItem.length) {
            //                 $firstItem.focus();
            //             }
            //         }
            //     });

            //     $results.on('keydown', '.dropdown-search-item', function(e) {
            //         if (e.key === 'ArrowDown') {
            //             e.preventDefault();
            //             $(this).next('.dropdown-search-item').focus();
            //         } else if (e.key === 'ArrowUp') {
            //             e.preventDefault();
            //             const $prev = $(this).prev('.dropdown-search-item');
            //             if ($prev.length) {
            //                 $prev.focus();
            //             } else {
            //                 $input.focus();
            //             }
            //         } else if (e.key === 'Enter') {
            //             e.preventDefault();
            //             $(this).click();
            //             $results.hide();
            //         } else if (e.key === 'Escape') {
            //             $results.hide();
            //             $input.focus();
            //         }
            //     });
            // }

            // function updateDropdownResults($results, field, searchTerm) {
            //     if (!tableData.length) return;

            //     $results.empty();

            //     if (searchTerm.length < minSearchLength) {
            //         // Show all unique values when search is empty
            //         const uniqueValues = [...new Set(tableData.map(item => String(item[field] || '')))];
            //         uniqueValues.sort().forEach(value => {
            //             if (value) {
            //                 $results.append(
            //                     `<div class="dropdown-search-item" data-value="${value}">${value}</div>`
            //                 );
            //             }
            //         });
            //     } else {
            //         // Filter results based on search term
            //         const matches = tableData.filter(item =>
            //             String(item[field] || '').toLowerCase().includes(searchTerm)
            //         );

            //         if (matches.length) {
            //             const uniqueMatches = [...new Set(matches.map(item => String(item[field] || '')))];
            //             uniqueMatches.sort().forEach(value => {
            //                 if (value) {
            //                     $results.append(
            //                         `<div class="dropdown-search-item" data-value="${value}">${value}</div>`
            //                     );
            //                 }
            //             });
            //         } else {
            //             $results.append('<div class="dropdown-search-item no-results">No matches found</div>');
            //         }
            //     }

            //     $results.show();
            // }

            function applyRowTypeFilter(filterType) {
                // Use unified filter function
                applyAllFilters();
                currentPage = 1;
                calculateTotals();
            }

            // Initialize manual dropdowns
            function initManualDropdowns() {
                // Toggle dropdown when any filter button is clicked
                $(document).on('click', '.dropdown-toggle', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    $(this).next('.dropdown-menu').toggleClass('show');

                    // Close other open dropdowns
                    $('.dropdown-menu').not($(this).next('.dropdown-menu')).removeClass('show');
                });

                // Close dropdown when clicking outside
                $(document).on('click', function(e) {
                    if (!$(e.target).closest('.dropdown').length) {
                        $('.dropdown-menu').removeClass('show');
                    }
                });

                // Handle dropdown item selection for all filters
                $(document).on('click', '.dropdown-item', function(e) {
                    e.preventDefault();
                    const $dropdown = $(this).closest('.dropdown');

                    // Update button text
                    const color = $(this).data('color');
                    const text = $(this).text().trim();
                    $dropdown.find('.dropdown-toggle').html(
                        `<span class="status-circle ${color}"></span> ${text.split(' ')[0]}`
                    );

                    // Close dropdown
                    $dropdown.find('.dropdown-menu').removeClass('show');

                    // Apply filter logic
                    const column = $(this).data('column');
                    state.filters[column] = color;
                    applyColumnFilters();
                });

                // Keyboard navigation for dropdowns
                $(document).on('keydown', '.dropdown', function(e) {
                    const $menu = $(this).find('.dropdown-menu');
                    const $items = $menu.find('.dropdown-item');
                    const $active = $items.filter(':focus');

                    switch (e.key) {
                        case 'Escape':
                            $menu.removeClass('show');
                            $(this).find('.dropdown-toggle').focus();
                            break;
                        case 'ArrowDown':
                            if ($menu.hasClass('show')) {
                                e.preventDefault();
                                $active.length ? $active.next().focus() : $items.first().focus();
                            }
                            break;
                        case 'ArrowUp':
                            if ($menu.hasClass('show')) {
                                e.preventDefault();
                                $active.length ? $active.prev().focus() : $items.last().focus();
                            }
                            break;
                        case 'Enter':
                            if ($active.length) {
                                e.preventDefault();
                                $active.click();
                            }
                            break;
                    }
                });
            }

            // Show notification - centered on page; Success = green + tick, Danger = red + cross + "Try Again"
            function showNotification(type, message) {
                const isSuccess = type === 'success';
                const isDanger = type === 'danger' || type === 'error';
                let alertClass = 'alert-' + type;
                let iconHtml = '';
                let displayText = message;
                let inlineStyle = 'box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.15); min-width: 280px;';
                if (isSuccess) {
                    alertClass = 'alert-success';
                    iconHtml = '<i class="fas fa-check-circle me-2" style="color: #0f5132; font-size: 1.25rem;"></i>';
                    displayText = message || 'Success';
                    inlineStyle += ' font-size: 14px; padding: 16px 20px; color: #0f5132;';
                } else if (isDanger) {
                    alertClass = 'alert-danger';
                    iconHtml = '<i class="fas fa-times-circle me-2" style="color: #842029; font-size: 1.25rem;"></i>';
                    displayText = 'Try Again';
                    inlineStyle += ' font-size: 16px; font-weight: 600; padding: 18px 22px; color: #842029;';
                } else {
                    inlineStyle += ' font-size: 14px; padding: 16px 20px;';
                }
                const notification = $(`
                    <div class="notification-toast-wrapper" style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 9999; pointer-events: none;">
                        <div style="pointer-events: auto;">
                            <div class="alert ${alertClass} alert-dismissible fade show d-flex align-items-center" role="alert" style="${inlineStyle}">
                                ${iconHtml}<span>${displayText}</span>
                                <button type="button" class="btn-close ms-2" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        </div>
                    </div>
                `);

                $('body').append(notification);

                setTimeout(() => {
                    notification.find('.alert').alert('close');
                }, isDanger ? 5000 : 3000); // Error messages stay longer
            }

            // Loader functions
            function showLoader() {
                $('#data-loader').fadeIn();
            }

            function hideLoader() {
                $('#data-loader').fadeOut();
            }

            // Initialize everything
            initTable();

        });
    </script>
@endsection
