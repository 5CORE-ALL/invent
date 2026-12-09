@extends('layouts.vertical', ['title' => 'Suppliers', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />

    <style>
        .upload-zone {
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px dashed #dee2e6;
            position: relative;
        }
        .upload-zone:hover, .upload-zone.dragover {
            border-color: #198754;
            background-color: rgba(25, 135, 84, 0.05);
        }
        
        /* Smooth transitions for table updates */
        #suppliers-table tbody {
            transition: opacity 0.2s ease-in-out;
        }
        
        #suppliers-table tbody.fade-out {
            opacity: 0.5;
        }
        
        #suppliers-table tbody.fade-in {
            animation: fadeIn 0.3s ease-in-out;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Smooth pagination transitions */
        .pagination-wrapper {
            transition: opacity 0.2s ease-in-out;
        }
        
        /* Smooth count badge update */
        #supplier-count {
            transition: all 0.3s ease;
        }
        
        /* Smooth Select2 transitions */
        .select2-container {
            transition: all 0.2s ease;
        }
        
        /* Loading indicator smooth fade */
        #loading-indicator {
            transition: opacity 0.3s ease;
        }
        
        /* Smooth scroll behavior */
        html {
            scroll-behavior: smooth;
        }

        .supplier-approval-toggle {
            cursor: pointer;
        }
        .supplier-approval-dropdown .supplier-approval-toggle .supplier-approval-dot {
            cursor: pointer;
        }
        .supplier-approval-dropdown .supplier-approval-toggle:hover .supplier-approval-dot {
            transform: scale(1.15);
        }
        .supplier-approval-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            padding: 0;
            border: 2px solid rgba(0, 0, 0, 0.12);
            flex-shrink: 0;
            transition: transform 0.12s ease, box-shadow 0.12s ease;
            display: inline-block;
            vertical-align: middle;
        }
        .supplier-approval-menu .supplier-approval-pick {
            cursor: pointer;
        }
        .supplier-approval-menu .supplier-approval-pick:hover .supplier-approval-dot {
            transform: scale(1.1);
        }
        .supplier-approval-pick:disabled {
            opacity: 0.55;
            pointer-events: none;
        }
        .supplier-approval-dot--red { background-color: #dc3545; }
        .supplier-approval-dot--green { background-color: #198754; }
        .supplier-approval-dot--yellow { background-color: #ffc107; }

        .supplier-company-toggle {
            cursor: pointer;
            line-height: 1;
        }
        .supplier-company-toggle:hover .supplier-approval-dot {
            transform: scale(1.2);
        }

        #suppliers-table th.parents-col,
        #suppliers-table td.parents-col {
            display: none;
        }

        /* Uniform data font size + center headers and cell content */
        #suppliers-table {
            font-size: 0.78rem;
        }
        #suppliers-table thead th,
        #suppliers-table tbody td {
            font-size: 0.78rem !important;
            line-height: 1.15;
            text-align: center !important;
            vertical-align: middle !important;
        }
        #suppliers-table tbody td > .d-flex {
            justify-content: center !important;
        }
        #suppliers-table tbody td .dropdown,
        #suppliers-table tbody td .input-group {
            display: inline-flex !important;
            justify-content: center;
        }
        #suppliers-table tbody td,
        #suppliers-table tbody td .btn,
        #suppliers-table tbody td .badge,
        #suppliers-table tbody td .fw-bold,
        #suppliers-table tbody td .fw-semibold,
        #suppliers-table tbody td span,
        #suppliers-table tbody td a {
            font-size: 0.78rem !important;
        }
        #suppliers-table tbody td .rate-btn {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
            text-decoration: none !important;
            line-height: 1;
        }
        #suppliers-table tbody td .rate-btn-icon {
            font-size: 0.9rem !important;
            margin: 0 !important;
            vertical-align: middle;
        }

        #suppliers-table .supplier-select-col {
            width: 36px;
        }
        #suppliers-table tr.supplier-row-selected {
            background-color: #fff8e1 !important;
        }
        .supplier-bulk-banner {
            display: none;
            background: #fff3cd;
            border: 1px solid #ffe69c;
            color: #664d03;
            border-radius: 6px;
            padding: 6px 12px;
            margin-bottom: 8px;
            font-size: 0.85rem;
        }
        select.form-select.supplier-status-select { width: 118px; min-width: 118px; font-size: .74rem; padding: .15rem 1.5rem .15rem .55rem; background-position: right .4rem center; background-size: 12px 10px; border-radius: 999px; font-weight: 600; cursor: pointer; text-overflow: clip; }
        select.form-select.supplier-status-select.st-Active { background-color: #e6f4ea; color: #146c43; border-color: #a3cfbb; }
        select.form-select.supplier-status-select.st-OnHold { background-color: #fff6e0; color: #8a6200; border-color: #ffe08a; }
        select.form-select.supplier-status-select.st-Inactive { background-color: #eceff1; color: #495057; border-color: #ced4da; }
        select.form-select.supplier-status-select.st-Blacklisted { background-color: #fde8e8; color: #b02a37; border-color: #f1aeb5; }
        .miss-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0 0 8px; }
        .miss-bar-label { font-size: .78rem; font-weight: 600; color: #6c757d; }
        .miss-badge { display: inline-flex; align-items: center; gap: 5px; padding: 2px 4px 2px 10px; border-radius: 999px; background: #fff; border: 1px solid #f1b0b0; color: #495057; font-size: .78rem; font-weight: 600; line-height: 1.5; cursor: pointer; user-select: none; }
        .miss-badge .miss-n { min-width: 22px; padding: 0 6px; border-radius: 999px; background: #fde8e8; color: #c0392b; font-size: .72rem; text-align: center; }
        .miss-badge:hover { background: #fff5f5; }
        .miss-badge.is-active { background: #dc3545; border-color: #dc3545; color: #fff; box-shadow: 0 0 0 2px rgba(220, 53, 69, .25); }
        .miss-badge.is-active .miss-n { background: #fff; color: #dc3545; }
        /* Draft emails: borderless View / Send / Copy + Edit / Delete icons */
        .sdm-actions { display: flex; align-items: flex-start; gap: 2px; flex: 0 0 auto; }
        .sdm-act { display: inline-flex; flex-direction: column; align-items: center; gap: 1px; min-width: 52px; padding: 4px 8px; border: 0 !important; outline: 0; background: transparent; border-radius: 8px; font-size: .74rem; font-weight: 600; line-height: 1.2; cursor: pointer; box-shadow: none !important; }
        .sdm-act i { font-size: 1.15rem; line-height: 1; }
        .sdm-act:hover { background: rgba(100, 116, 139, .12); }
        .sdm-act:disabled { opacity: .6; cursor: default; }
        .sdm-act-view { color: #3bafda; } .sdm-act-view.is-on { background: rgba(59, 175, 218, .16); }
        .sdm-act-send { color: #4a81d4; } .sdm-act-send.is-on { background: rgba(74, 129, 212, .16); }
        .sdm-act-copy { color: #6c757d; }
        .sdm-ico { border: 0 !important; outline: 0; background: transparent; padding: 4px 5px; border-radius: 6px; font-size: 1rem; line-height: 1; cursor: pointer; box-shadow: none !important; }
        .sdm-ico:hover { background: rgba(100, 116, 139, .12); }
        .sdm-ico-edit { color: #1abc9c; } .sdm-ico-del { color: #e74c3c; }
        .supplier-bulk-banner.is-visible { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
        .supplier-bulk-banner .supplier-bulk-actions { display: inline-flex; gap: 6px; margin-left: 6px; }
        .supplier-bulk-banner .supplier-bulk-actions .btn { padding: 1px 10px; font-size: 0.78rem; }
        #suppliers-table tbody .supplier-row-select { cursor: pointer; }
        .supplier-bulk-banner .supplier-bulk-clear {
            color: #664d03;
            text-decoration: underline;
            cursor: pointer;
            margin-left: 8px;
        }
        .approval-form-dots input[type="radio"]:checked + span {
            box-shadow: 0 0 0 2px #495057;
            border-radius: 50%;
        }
        .approval-form-dots label:has(input[type="radio"]:checked) {
            font-weight: 600;
        }

        /* Ali / 1688 / QQ / Email / WhatsApp / Bank / WeChat — green if data, red if missing */
        .supplier-data-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            vertical-align: middle;
        }
        .supplier-data-dot--ok {
            background-color: #198754;
        }
        .supplier-data-dot--missing {
            background-color: #dc3545;
        }
        /* Currency dropdown: green for USD, red for Yuan */
        .supplier-bank-currency.is-usd { background-color: #d1e7dd; border-color: #198754; color: #0f5132; font-weight: 600; }
        .supplier-bank-currency.is-yuan { background-color: #f8d7da; border-color: #dc3545; color: #842029; font-weight: 600; }
        .supplier-bank-paste-box { border: 2px dashed #adb5bd; border-radius: 6px; min-height: 44px; display: flex; align-items: center; justify-content: center; text-align: center; padding: 4px; cursor: pointer; background: #fff; color: #6c757d; font-size: 0.78rem; outline: none; }
        .supplier-bank-paste-box:focus { border-color: #0d6efd; background: #eef4ff; color: #0d6efd; }
        .supplier-bank-paste-box.is-disabled { opacity: .6; cursor: not-allowed; }
        .supplier-bank-img-thumb { max-height: 90px; max-width: 160px; border-radius: 4px; border: 1px solid #dee2e6; background: #fff; }
        #suppliers-table tbody td .supplier-bank-open-btn {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
            line-height: 1;
        }

        .rating-edit-dot {
            line-height: 1;
            min-width: 0;
            vertical-align: middle;
        }
        .rating-edit-dot-inner {
            width: 8px;
            height: 8px;
            background-color: #6c757d !important;
            transition: background-color 0.15s ease, transform 0.15s ease;
        }
        .rating-edit-dot:hover .rating-edit-dot-inner {
            background-color: #495057 !important;
            transform: scale(1.15);
        }

        /* Sortable column headers */
        #suppliers-table thead th.sortable {
            cursor: pointer;
            user-select: none;
            white-space: nowrap;
        }
        #suppliers-table thead th.sortable:hover {
            background-color: #eef0f7;
        }
        #suppliers-table thead th.sortable .sort-icon {
            display: inline-block;
            margin-left: 4px;
            opacity: 0.45;
            font-size: 14px;
            vertical-align: middle;
        }
        #suppliers-table thead th.sortable.active {
            color: #4f46e5;
        }
        #suppliers-table thead th.sortable.active .sort-icon {
            opacity: 1;
            color: #4f46e5;
        }

        /* Remove black backdrop completely */
        .modal-backdrop {
            display: none !important;
        }

        .modal-backdrop.show {
            display: none !important;
        }

        .modal.show {
            background-color: transparent !important;
        }

        /* Add / Edit / View / Rating / Bank — larger modal, all fields visible, no inner scroll */
        #addSupplierModal .modal-dialog,
        #ratingModal .modal-dialog,
        #supplierBankModal .modal-dialog,
        [id^="editSupplierModal"] .modal-dialog,
        [id^="viewSupplierModal"] .modal-dialog {
            max-width: min(1400px, 96vw);
            width: 96vw;
            margin: 0.75rem auto;
        }
        #addSupplierModal .modal-content,
        #ratingModal .modal-content,
        #supplierBankModal .modal-content,
        [id^="editSupplierModal"] .modal-content,
        [id^="viewSupplierModal"] .modal-content {
            max-height: calc(100vh - 1.5rem);
            height: auto;
            overflow: visible;
        }
        #addSupplierModal .modal-header,
        #ratingModal .modal-header,
        #supplierBankModal .modal-header,
        [id^="editSupplierModal"] .modal-header,
        [id^="viewSupplierModal"] .modal-header {
            padding: 0.5rem 1rem;
        }
        #addSupplierModal .modal-body,
        #ratingModal .modal-body,
        #supplierBankModal .modal-body,
        [id^="editSupplierModal"] .modal-body,
        [id^="viewSupplierModal"] .modal-body {
            overflow: visible !important;
            max-height: none !important;
            padding: 0.7rem 1rem !important;
        }
        #supplierBankAccountsList,
        #supplierBankHistoryBody {
            max-height: 26vh;
            overflow: auto;
        }
        #addSupplierModal .form-label,
        #ratingModal .form-label,
        [id^="editSupplierModal"] .form-label {
            margin-bottom: 0.15rem;
            font-size: 0.78rem;
        }
        #addSupplierModal .form-control,
        #addSupplierModal .form-select,
        #ratingModal .form-control,
        #ratingModal .form-select,
        [id^="editSupplierModal"] .form-control,
        [id^="editSupplierModal"] .form-select {
            padding: 0.22rem 0.5rem;
            font-size: 0.85rem;
            min-height: 32px;
        }
        #addSupplierModal .row.g-3,
        [id^="editSupplierModal"] .row.g-3,
        [id^="viewSupplierModal"] .row.g-3,
        #ratingModal .row.g-3 {
            --bs-gutter-y: 0.45rem;
            --bs-gutter-x: 0.7rem;
        }
        #addSupplierModal textarea.form-control,
        [id^="editSupplierModal"] textarea.form-control {
            min-height: 48px;
            resize: none;
        }
        #addSupplierModal .select2-container .select2-selection--multiple,
        [id^="editSupplierModal"] .select2-container .select2-selection--multiple {
            min-height: 32px !important;
        }
        /* ── Next-gen Add / Edit supplier modal (full height, one screen) ── */
        #addSupplierModal .modal-dialog,
        [id^="editSupplierModal"] .modal-dialog {
            max-width: min(1320px, 98vw);
            width: 98vw;
            height: calc(100vh - 1rem);
            margin: .5rem auto;
        }
        #addSupplierModal .sup-modal.modal-content,
        [id^="editSupplierModal"] .sup-modal.modal-content {
            height: 100%;
            max-height: none;
            overflow: visible;
            border-radius: 20px;
            background: linear-gradient(180deg, #eef2ff 0%, #f8f5ff 55%, #fff7ed 100%);
            box-shadow: 0 28px 70px rgba(79, 70, 229, .32) !important;
        }
        .sup-modal .sup-form {
            flex: 1 1 auto;
            min-height: 0;
            display: flex;
            flex-direction: column;
        }
        .sup-modal .sup-header {
            position: relative;
            overflow: hidden;
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 22px !important;
            border: 0;
            border-radius: 20px 20px 0 0;
            color: #fff;
            background: linear-gradient(115deg, #4f46e5 0%, #7c3aed 42%, #db2777 78%, #f97316 100%);
        }
        .sup-modal .sup-header::before,
        .sup-modal .sup-header::after {
            content: "";
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
            background: rgba(255, 255, 255, .13);
        }
        .sup-modal .sup-header::before { width: 190px; height: 190px; right: -50px; top: -95px; }
        .sup-modal .sup-header::after { width: 120px; height: 120px; left: 38%; bottom: -80px; background: rgba(255, 255, 255, .09); }
        .sup-modal .sup-header > * { position: relative; z-index: 1; }
        .sup-modal .sup-header-icon {
            width: 44px;
            height: 44px;
            flex: 0 0 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
            border-radius: 14px;
            background: rgba(255, 255, 255, .2);
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .35), 0 6px 14px rgba(0, 0, 0, .18);
        }
        .sup-modal .sup-header-text { min-width: 0; flex: 1 1 auto; }
        .sup-modal .sup-header .modal-title {
            color: #fff;
            font-size: 1.2rem;
            font-weight: 800;
            letter-spacing: .01em;
            line-height: 1.2;
            margin: 0;
            text-shadow: 0 2px 8px rgba(0, 0, 0, .18);
        }
        .sup-modal .sup-header-zh {
            margin-left: 6px;
            padding: 1px 10px;
            font-size: 1rem;
            font-weight: 700;
            color: #fff;
            border-radius: 999px;
            background: rgba(255, 255, 255, .2);
            white-space: nowrap;
        }
        .sup-modal .sup-header-sub {
            margin-top: 2px;
            font-size: .8rem;
            color: rgba(255, 255, 255, .9);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sup-modal .sup-dot { opacity: .6; margin: 0 4px; }
        .sup-modal .sup-header-pill {
            flex: 0 1 auto;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            max-width: 240px;
            padding: 5px 14px;
            font-size: .8rem;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #fff;
            border-radius: 999px;
            background: rgba(255, 255, 255, .18);
            box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .35);
        }
        .sup-modal .sup-header .btn-close { flex: 0 0 auto; opacity: .9; }

        /* Body fills the remaining height; only scrolls on screens too short for all fields */
        #addSupplierModal .sup-body,
        [id^="editSupplierModal"] .sup-body {
            flex: 1 1 auto;
            min-height: 0;
            padding: 12px 18px 6px !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            max-height: none !important;
        }
        .sup-modal .sup-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            align-items: start;
        }
        .sup-modal .sup-col {
            display: flex;
            flex-direction: column;
            gap: 12px;
            min-width: 0;
        }
        @media (max-width: 991.98px) {
            .sup-modal .sup-grid { grid-template-columns: minmax(0, 1fr); }
        }

        /* Each section has its own colour */
        .sup-modal .sup-card--blue   { --acc: #2563eb; --acc2: #38bdf8; --acc-soft: #e0ecff; --acc-ring: rgba(37, 99, 235, .16); --acc-bg: #f3f8ff; }
        .sup-modal .sup-card--green  { --acc: #059669; --acc2: #34d399; --acc-soft: #d1fae5; --acc-ring: rgba(5, 150, 105, .16);  --acc-bg: #f2fcf7; }
        .sup-modal .sup-card--orange { --acc: #ea580c; --acc2: #fbbf24; --acc-soft: #ffedd5; --acc-ring: rgba(234, 88, 12, .16);  --acc-bg: #fff8f1; }
        .sup-modal .sup-card--violet { --acc: #7c3aed; --acc2: #f472b6; --acc-soft: #ede9fe; --acc-ring: rgba(124, 58, 237, .16); --acc-bg: #faf6ff; }
        .sup-modal .sup-card {
            position: relative;
            padding: 11px 14px 13px 18px;
            background: #fff;
            border: 1px solid color-mix(in srgb, var(--acc) 16%, #e8edf5);
            border-radius: 16px;
            box-shadow: 0 6px 18px var(--acc-ring);
        }
        .sup-modal .sup-card::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 6px;
            border-radius: 16px 0 0 16px;
            background: linear-gradient(180deg, var(--acc), var(--acc2));
        }
        .sup-modal .sup-card-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 9px;
            font-size: .74rem;
            font-weight: 800;
            letter-spacing: .07em;
            text-transform: uppercase;
            color: var(--acc);
        }
        .sup-modal .sup-chip {
            width: 26px;
            height: 26px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            border-radius: 9px;
            color: #fff;
            background: linear-gradient(135deg, var(--acc), var(--acc2));
            box-shadow: 0 4px 10px var(--acc-ring);
        }
        .sup-modal .sup-zh {
            margin-left: 2px;
            padding: 1px 9px;
            font-size: .7rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: none;
            color: var(--acc);
            border-radius: 999px;
            background: var(--acc-soft);
        }
        .sup-modal .sup-label {
            display: block;
            margin-bottom: 3px;
            font-size: .74rem;
            font-weight: 700;
            color: #475569;
        }
        .sup-modal .sup-req { color: #ef4444; }

        /* A field = [icon | control] in one rounded box, so the icon can never overlap the text */
        .sup-modal .sup-input {
            display: flex;
            align-items: center;
            min-height: 38px;
            background: var(--acc-bg);
            border: 1.5px solid color-mix(in srgb, var(--acc) 14%, #e2e8f0);
            border-radius: 12px;
            transition: border-color .15s, box-shadow .15s, background-color .15s;
        }
        .sup-modal .sup-input:hover { border-color: color-mix(in srgb, var(--acc) 45%, #e2e8f0); }
        .sup-modal .sup-input:focus-within {
            background: #fff;
            border-color: var(--acc);
            box-shadow: 0 0 0 .22rem var(--acc-ring);
        }
        .sup-modal .sup-input > .mdi {
            position: static !important;
            flex: 0 0 34px;
            width: 34px;
            text-align: center;
            font-size: 17px;
            line-height: 1;
            color: var(--acc);
            opacity: .85;
            pointer-events: none;
        }
        #addSupplierModal .sup-form .sup-input .form-control,
        #addSupplierModal .sup-form .sup-input .form-select,
        [id^="editSupplierModal"] .sup-form .sup-input .form-control,
        [id^="editSupplierModal"] .sup-form .sup-input .form-select {
            flex: 1 1 auto;
            min-width: 0;
            min-height: 34px;
            padding: .25rem .6rem .25rem 0 !important;
            font-size: .86rem;
            color: #0f172a;
            background-color: transparent !important;
            border: 0 !important;
            border-radius: 0 12px 12px 0;
            box-shadow: none !important;
        }
        #addSupplierModal .sup-form .sup-input .form-select,
        [id^="editSupplierModal"] .sup-form .sup-input .form-select {
            padding-right: 2rem !important;
            cursor: pointer;
        }
        /* Prefix + phone merged into one field */
        #addSupplierModal .sup-form .sup-input--merged .form-control.sup-prefix,
        [id^="editSupplierModal"] .sup-form .sup-input--merged .form-control.sup-prefix {
            flex: 0 0 64px;
            width: 64px;
            padding: .25rem .3rem !important;
            font-weight: 700;
            text-align: center;
            color: var(--acc);
        }
        .sup-modal .sup-merge-sep {
            flex: 0 0 1.5px;
            align-self: stretch;
            margin: 7px 8px 7px 0;
            background: color-mix(in srgb, var(--acc) 28%, #e2e8f0);
            border-radius: 2px;
        }
        .sup-modal .sup-input--area { align-items: flex-start; }
        .sup-modal .sup-input--area > .mdi { margin-top: 9px; }
        #addSupplierModal .sup-form .sup-input textarea.form-control,
        [id^="editSupplierModal"] .sup-form .sup-input textarea.form-control {
            min-height: 72px;
            padding-top: .45rem !important;
            resize: none;
        }
        .sup-modal .sup-input .form-control::placeholder { color: #a3aec0; }

        /* Category multi-select: the dropdown opens inside its own wrapper, right under the field */
        .sup-modal .sup-select-wrap { position: relative; }
        #addSupplierModal .sup-form .select2-container,
        [id^="editSupplierModal"] .sup-form .select2-container { width: 100% !important; }
        #addSupplierModal .sup-form .select2-container .select2-selection--multiple,
        [id^="editSupplierModal"] .sup-form .select2-container .select2-selection--multiple {
            min-height: 38px !important;
            padding: 3px 8px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            background-color: var(--acc-bg);
            border: 1.5px solid color-mix(in srgb, var(--acc) 14%, #e2e8f0);
            border-radius: 12px;
        }
        .sup-modal .select2-container--bootstrap-5.select2-container--focus .select2-selection,
        .sup-modal .select2-container--bootstrap-5.select2-container--open .select2-selection {
            border-color: var(--acc);
            box-shadow: 0 0 0 .22rem var(--acc-ring);
            background-color: #fff;
        }
        .sup-modal .select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__rendered {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            padding: 0;
            margin: 0;
        }
        .sup-modal .select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__choice {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 0;
            border: 0;
            border-radius: 999px;
            padding: 3px 10px 3px 8px;
            font-size: .78rem;
            font-weight: 700;
            color: #fff;
            background: linear-gradient(135deg, #2563eb, #38bdf8);
            box-shadow: 0 3px 8px rgba(37, 99, 235, .25);
        }
        .sup-modal .select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__choice__remove {
            position: static;
            margin: 0;
            width: 12px;
            height: 12px;
            flex: 0 0 12px;
            opacity: .9;
            filter: brightness(0) invert(1);
        }
        .sup-modal .select2-container--bootstrap-5 .select2-search--inline .select2-search__field {
            margin: 0;
            min-height: 26px;
        }
        .sup-modal .select2-container--bootstrap-5 .select2-dropdown {
            z-index: 2100;
            margin-top: 4px;
            border: 1.5px solid color-mix(in srgb, var(--acc) 30%, #e2e8f0);
            border-radius: 12px;
            box-shadow: 0 16px 36px rgba(15, 23, 42, .22);
            overflow: hidden;
        }
        .sup-modal .select2-container--bootstrap-5 .select2-results__options { max-height: 230px; }
        /* the "＋ Add New …" entry stands out at the end of the list */
        .sup-modal .select2-results__option[id$="-__add_new__"] {
            position: sticky;
            bottom: 0;
            font-weight: 800;
            color: var(--acc);
            background: var(--acc-soft);
            border-top: 1px dashed var(--acc);
        }
        .sup-modal .select2-results__option[id$="-__add_new__"]:hover,
        .sup-modal .select2-results__option--highlighted[id$="-__add_new__"] { background: var(--acc); color: #fff; }

        /* Contact picture upload */
        .sup-modal .sup-photo {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 8px;
            background: var(--acc-bg);
            border: 1.5px dashed color-mix(in srgb, var(--acc) 40%, #e2e8f0);
            border-radius: 14px;
        }
        .sup-modal .sup-photo-preview {
            flex: 0 0 56px;
            width: 56px;
            height: 56px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border-radius: 50%;
            color: var(--acc);
            font-size: 34px;
            background: #fff;
            box-shadow: 0 0 0 3px #fff, 0 0 0 5px var(--acc-soft), 0 6px 14px var(--acc-ring);
        }
        .sup-modal .sup-photo-preview img { width: 100%; height: 100%; object-fit: cover; }
        .sup-modal .sup-photo-body { min-width: 0; flex: 1 1 auto; }
        .sup-modal .sup-photo-btn,
        .sup-modal .sup-photo-remove {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            font-size: .78rem;
            font-weight: 700;
            border-radius: 999px;
            cursor: pointer;
            border: 0;
        }
        .sup-modal .sup-photo-btn { color: #fff; background: linear-gradient(135deg, var(--acc), var(--acc2)); box-shadow: 0 4px 10px var(--acc-ring); }
        .sup-modal .sup-photo-btn:hover { filter: brightness(1.06); }
        .sup-modal .sup-photo-remove { color: #dc2626; background: #fee2e2; }
        .sup-modal .sup-photo-hint { font-size: .72rem; color: #7c859a; }

        /* Picture column in the main table */
        #suppliers-table .supplier-photo-thumb {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            object-fit: cover;
            border-radius: 50%;
            vertical-align: middle;
            box-shadow: 0 0 0 2px #fff, 0 2px 6px rgba(15, 23, 42, .25);
        }
        #suppliers-table .supplier-photo-thumb--empty {
            font-size: .85rem;
            font-weight: 800;
            color: #6366f1;
            background: #eef2ff;
            box-shadow: 0 0 0 2px #fff, 0 0 0 3px #e0e7ff;
        }
        #suppliers-table a:hover .supplier-photo-thumb { transform: scale(1.12); transition: transform .12s; }

        /* inline "Add New" strip under Type / Zone / Category */
        .sup-modal .sup-addnew {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 6px;
            padding: 4px 6px 4px 10px;
            background: var(--acc-soft);
            border: 1.5px dashed var(--acc);
            border-radius: 12px;
            animation: supAddNewIn .16s ease-out;
        }
        .sup-modal .sup-addnew > .mdi { font-size: 17px; color: var(--acc); }
        .sup-modal .sup-addnew-input {
            flex: 1 1 auto;
            min-width: 0;
            height: 28px;
            padding: 0 8px;
            font-size: .84rem;
            color: #0f172a;
            background: #fff;
            border: 1px solid color-mix(in srgb, var(--acc) 35%, #e2e8f0);
            border-radius: 8px;
            outline: 0;
        }
        .sup-modal .sup-addnew-input:focus { border-color: var(--acc); box-shadow: 0 0 0 .18rem var(--acc-ring); }
        .sup-modal .sup-addnew-ok,
        .sup-modal .sup-addnew-x {
            width: 28px;
            height: 28px;
            flex: 0 0 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
        }
        .sup-modal .sup-addnew-ok { color: #fff; background: var(--acc); }
        .sup-modal .sup-addnew-x { color: #64748b; background: #fff; }
        @keyframes supAddNewIn { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }

        /* Footer */
        .sup-modal .sup-footer {
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 20px 12px;
            border: 0;
            border-radius: 0 0 20px 20px;
            background: transparent;
        }
        .sup-modal .sup-footnote {
            margin-right: auto;
            font-size: .76rem;
            color: #7c859a;
        }
        .sup-modal .sup-footnote .sup-zh { color: #7c3aed; background: #ede9fe; }
        .sup-modal .sup-btn {
            padding: .5rem 1.3rem;
            font-size: .88rem;
            font-weight: 700;
            border-radius: 12px;
            transition: transform .12s, box-shadow .15s, background-color .15s;
        }
        .sup-modal .sup-btn--ghost {
            color: #475569;
            background: #fff;
            border: 1.5px solid #dbe2ec;
        }
        .sup-modal .sup-btn--ghost:hover { background: #f1f5f9; }
        .sup-modal .sup-btn--ghost .sup-zh { color: #64748b; background: #eef2f7; }
        .sup-modal .sup-btn--primary {
            color: #fff;
            border: 0;
            background: linear-gradient(115deg, #4f46e5, #7c3aed 55%, #db2777);
            box-shadow: 0 8px 20px rgba(124, 58, 237, .38);
        }
        .sup-modal .sup-btn--primary:hover {
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 12px 26px rgba(124, 58, 237, .48);
        }
        .sup-modal .sup-btn--primary:disabled { opacity: .7; transform: none; }
        .sup-modal .sup-zh-btn {
            margin-left: 4px;
            padding: 1px 8px;
            font-size: .75rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, .22);
        }
        @media (max-width: 767.98px) {
            .sup-modal .sup-header-pill { display: none; }
            .sup-modal .sup-header-sub { white-space: normal; }
        }
        @media (max-width: 575.98px) {
            #addSupplierModal .sup-body,
            [id^="editSupplierModal"] .sup-body { padding: 10px 10px 4px !important; }
            .sup-modal .sup-footer { padding: 8px 12px 12px; }
        }

        #ratingModal .rating-criteria-card {
            padding: 0.4rem 0.6rem !important;
        }
        [id^="viewSupplierModal"] .supplier-view-hero {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        [id^="viewSupplierModal"] .supplier-view-avatar {
            width: 48px !important;
            height: 48px !important;
            flex-shrink: 0;
        }
        [id^="viewSupplierModal"] .supplier-view-avatar i {
            font-size: 1.85rem !important;
        }
        [id^="viewSupplierModal"] .sv-field {
            background: #f8fafc;
            border: 1px solid #e8eef5;
            border-radius: 8px;
            padding: 8px 10px;
            min-height: 58px;
            height: 100%;
        }
        [id^="viewSupplierModal"] .sv-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 3px;
        }
        [id^="viewSupplierModal"] .sv-value {
            font-size: 0.86rem;
            font-weight: 600;
            color: #0f172a;
            word-break: break-word;
            line-height: 1.3;
        }
        [id^="viewSupplierModal"] .sv-value a {
            font-weight: 600;
        }
        [id^="viewSupplierModal"] .supplier-view-bank {
            margin-top: 12px;
            padding: 10px 12px 12px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        [id^="viewSupplierModal"] .sv-bank-title {
            font-size: 0.82rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 8px;
        }
        [id^="viewSupplierModal"] .supplier-view-bank .sv-field {
            background: #fff;
            min-height: 52px;
        }

        /* Actions column — no outline/border on soft edit/delete buttons */
        #suppliers-table .btn-soft-primary,
        #suppliers-table .btn-soft-danger {
            border: none !important;
            box-shadow: none !important;
            outline: none !important;
        }
        #suppliers-table .btn-soft-primary:focus,
        #suppliers-table .btn-soft-danger:focus,
        #suppliers-table .btn-soft-primary:active,
        #suppliers-table .btn-soft-danger:active {
            border: none !important;
            box-shadow: none !important;
            outline: none !important;
        }

        /* One-line toolbar: title + badge + filters + actions */
        .supplier-toolbar {
            overflow: visible;
        }
        .supplier-toolbar .select2-container {
            width: 100% !important;
        }
        .supplier-toolbar .select2-container .select2-selection--single {
            height: 32px !important;
            min-height: 32px !important;
        }
        .supplier-toolbar .select2-container--default .select2-selection--single .select2-selection__rendered,
        .supplier-toolbar .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
            line-height: 30px !important;
            font-size: 0.82rem;
            padding-right: 1.75rem !important;
        }
        .supplier-toolbar .select2-container--default .select2-selection--single .select2-selection__arrow,
        .supplier-toolbar .select2-container--bootstrap-5 .select2-selection--single .select2-selection__arrow {
            height: 30px !important;
        }
        .select2-container--open {
            z-index: 3000 !important;
        }
        .supplier-filter-dropdown {
            z-index: 3000 !important;
            min-width: 280px !important;
        }
        .supplier-filter-dropdown .select2-search--dropdown .select2-search__field {
            padding: 4px 8px;
        }

        /* Lock the list to one viewport: chrome stays put, table scrolls inside */
        @media (min-width: 992px) {
            html:has(.supplier-page-wrap),
            body:has(.supplier-page-wrap) {
                height: 100%;
                overflow: hidden;
            }
            body:has(.supplier-page-wrap) .page-title-box {
                display: none !important;
            }
            body:has(.supplier-page-wrap) .content-page {
                height: calc(100vh - var(--ct-topbar-height, 70px));
                min-height: 0;
                overflow: hidden;
                padding-bottom: var(--ct-footer-height, 60px);
            }
            body:has(.supplier-page-wrap) .content-page .content {
                height: 100%;
                overflow: hidden;
            }
            body:has(.supplier-page-wrap) .content-page .content > .container-fluid {
                height: 100%;
                display: flex;
                flex-direction: column;
                padding-top: 6px;
                padding-bottom: 0;
                overflow: hidden;
            }
            .supplier-page-wrap {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
                overflow: hidden;
            }
            .supplier-page-wrap > .alert {
                flex: 0 0 auto;
                margin-bottom: 6px !important;
                padding: 0.4rem 0.75rem;
            }
            .supplier-page-wrap > .row {
                flex: 1 1 auto;
                min-height: 0;
                margin: 0;
            }
            .supplier-page-wrap > .row > [class*="col-"] {
                min-height: 0;
                display: flex;
                flex-direction: column;
            }
            .supplier-page-card {
                height: 100%;
                max-height: calc(100vh - var(--ct-topbar-height, 70px) - var(--ct-footer-height, 60px) - 12px);
                margin-bottom: 0 !important;
                display: flex;
                flex-direction: column;
            }
            .supplier-page-card > .card-body {
                flex: 1 1 auto;
                min-height: 0;
                display: flex;
                flex-direction: column;
                padding: 8px 10px 0 !important;
                overflow: hidden;
            }
            .supplier-page-card .supplier-toolbar {
                flex: 0 0 auto;
                margin-bottom: 6px !important;
            }
            .supplier-page-card .supplier-bulk-banner {
                flex: 0 0 auto;
            }
            .supplier-page-card .table-responsive {
                flex: 1 1 auto;
                min-height: 0;
                overflow: auto !important;
            }
            .supplier-page-card .supplier-pagination {
                flex: 0 0 auto;
                margin-top: 0 !important;
                padding: 6px 4px 8px;
                background: #fff;
                border-top: 1px solid #e5e7eb;
                position: relative;
                z-index: 30;
            }
        }

        .supplier-pagination {
            flex: 0 0 auto;
            background: #fff;
            border-top: 1px solid #e5e7eb;
            padding: 6px 4px 8px;
            z-index: 30;
        }

        .supplier-toolbar .card-title {
            font-size: 1.05rem;
        }
        .supplier-toolbar .btn-sm {
            padding: 0.2rem 0.45rem;
            font-size: 0.78rem;
        }
        .supplier-toolbar .supplier-filter-cat {
            min-width: 220px;
            width: 240px;
            max-width: 280px;
        }
        .supplier-toolbar .supplier-filter-type {
            min-width: 150px;
            width: 170px;
            max-width: 190px;
        }
        .supplier-toolbar .input-group-sm > .form-control,
        .supplier-toolbar .input-group-sm > .input-group-text {
            min-height: 32px;
            padding-top: 0.2rem;
            padding-bottom: 0.2rem;
        }

        #suppliers-table {
            font-size: 0.78rem;
        }
        #suppliers-table thead th,
        #suppliers-table tbody td {
            font-size: 0.78rem !important;
            line-height: 1.15;
            padding: 0.18rem 0.3rem !important;
            white-space: nowrap;
        }
        #suppliers-table tbody td,
        #suppliers-table tbody td .btn,
        #suppliers-table tbody td .badge,
        #suppliers-table tbody td .fw-bold,
        #suppliers-table tbody td .fw-semibold,
        #suppliers-table tbody td span,
        #suppliers-table tbody td a {
            font-size: 0.78rem !important;
        }
        #suppliers-table tbody td .btn-sm {
            padding: 0.08rem 0.28rem;
            line-height: 1.1;
        }
        #suppliers-table tbody td .badge {
            padding: 0.18em 0.4em;
        }
        #suppliers-table td.supplier-name-col {
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        /* Copy icon beside each field label in the bank modal */
        #supplierBankForm .supplier-bank-copy-btn {
            border: 0;
            background: transparent;
            padding: 0 2px;
            line-height: 1;
            font-size: 0.9rem;
            color: #8a93a0;
            cursor: pointer;
        }
        #supplierBankForm .supplier-bank-copy-btn:hover { color: #0d6efd; }
    </style>
@endsection

@section('content')
<div class="supplier-page-wrap">
@if(Session::has('flash_message'))
<div class="alert alert-primary bg-primary text-white alert-dismissible fade show" role="alert" style="background-color: #169e28 !important; color: #fff !important;">
    {{ Session::get('flash_message') }}
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
@endif

<div class="row">
    <div class="col-12 h-100">
        <div class="card shadow-sm supplier-page-card">
            <div class="card-body">
                <!-- Bulk Import Modal -->
                <div class="modal fade" id="bulkImportModal" tabindex="-1" aria-labelledby="bulkImportModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered shadow-none">
                        <div class="modal-content border-0 shadow-lg">
                            <div class="modal-header bg-success text-white">
                                <h5 class="modal-title fw-bold" id="bulkImportModalLabel">
                                    <i class="mdi mdi-file-import me-2"></i> Bulk Import Suppliers
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-4">
                                <form action="{{ route('supplier.import') }}" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                                    @csrf
                                    <div class="text-center mb-4">
                                        <div class="upload-zone p-4 border-2 border-dashed rounded-3 position-relative" id="drop-zone">
                                            <i class="mdi mdi-file-excel text-success" style="font-size: 3rem;"></i>
                                            <h5 class="mt-3 mb-2">Drop your Excel file here</h5>
                                            <p class="text-muted mb-3">or click to browse</p>

                                            <input type="file" name="file" id="file-input" accept=".xlsx, .xls, .csv" class="position-absolute w-100 h-100 top-0 start-0 opacity-0" required style="cursor: pointer;">
                                        </div>
                                        <!-- File name display -->
                                        <div id="file-name" class="mt-2 text-success fw-semibold"></div>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center">
                                        <a href="{{ asset('sample_excel/sample_supplier_import.xlsx') }}" class="btn btn-light">
                                            <i class="mdi mdi-download me-1"></i> Download Template
                                        </a>
                                        <button type="submit" class="btn btn-success">
                                            <i class="mdi mdi-upload me-1"></i> Upload & Import
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <form method="GET" action="{{ route('supplier.list') }}" id="filter-form">
                    {{-- Title + badge + filters + actions — one line L→R --}}
                    <div class="supplier-toolbar d-flex flex-nowrap align-items-center gap-2 mb-2">
                        <h4 class="card-title mb-0 text-nowrap flex-shrink-0">Suppliers</h4>
                        <span class="badge bg-primary rounded-pill px-2 py-1 flex-shrink-0" id="supplier-count" style="font-size: 0.85rem; font-weight: 600;">
                            <strong>{{ number_format($filteredCount) }}</strong>
                            @if($filteredCount != $totalCount)
                                <span class="text-white-50">/ {{ number_format($totalCount) }}</span>
                            @endif
                        </span>

                        <div class="flex-shrink-0 supplier-filter-cat">
                            <select class="form-select form-select-sm select2" id="category-filter" name="category" data-placeholder="Category" aria-label="Category">
                                <option value="">All Categories</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->name }}" {{ request('category') == $category->name ? 'selected' : '' }}>{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex-shrink-0 supplier-filter-type">
                            @php
                                $types = $allTypes ?? ['Supplier','Forwarders', 'Photographer'];
                            @endphp
                            <select class="form-select form-select-sm select2" id="type-filter" name="type" data-placeholder="Type" aria-label="Type">
                                <option value="">All Types</option>
                                @foreach($types as $type)
                                    <option value="{{ $type }}" {{ request('type') == $type ? 'selected' : '' }}>{{ $type }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex-shrink-0" style="min-width: 118px;">
                            <select class="form-select form-select-sm" id="email-filter" name="email_filter" aria-label="Email filter" title="Filter by email (applies to all pages)">
                                <option value="" {{ ($emailFilter ?? '') === '' ? 'selected' : '' }}>All Emails</option>
                                <option value="blank" {{ ($emailFilter ?? '') === 'blank' ? 'selected' : '' }}>Blank Email</option>
                                <option value="filled" {{ ($emailFilter ?? '') === 'filled' ? 'selected' : '' }}>Has Email</option>
                            </select>
                        </div>

                        <div class="input-group input-group-sm flex-grow-1" style="min-width: 140px; max-width: 260px;">
                            <span class="input-group-text py-0"><i class="mdi mdi-magnify"></i></span>
                            <input type="text" id="search-input" name="search" class="form-control" placeholder="Search…" value="{{ request('search') }}" aria-label="Search suppliers">
                        </div>

                        <div class="d-flex gap-1 align-items-center flex-shrink-0 ms-auto">
                            @include('purchase-master.partials.page-info-toolbar', ['pageKey' => 'suppliers'])
                            <button type="button" id="supplier-drafts-btn" class="btn btn-outline-secondary btn-sm text-nowrap"
                                title="Saved email drafts for suppliers">
                                <i class="mdi mdi-email-open-outline me-1"></i>Draft emails
                            </button>
                            <button type="button" id="supplier-formlinks-btn" class="btn btn-outline-primary btn-sm text-nowrap"
                                title="Copy the link of any supplier form">
                                <i class="mdi mdi-link-variant me-1"></i>Form links
                            </button>
                            <button type="button" id="supplier-responses-btn" class="btn btn-outline-info btn-sm text-nowrap"
                                title="Forms sent to suppliers and the answers they submitted">
                                <i class="mdi mdi-clipboard-text-outline me-1"></i>Form responses
                            </button>
                            <button type="button" class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal"
                                data-bs-target="#addSupplierModal">
                                <i class="mdi mdi-plus me-1"></i>Add
                            </button>
                        </div>
                    </div>
                </form>

                <div class="miss-bar" id="miss-bar">
                    <span class="miss-bar-label"><i class="mdi mdi-circle-small text-danger"></i>No data:</span>
                    <span class="miss-badge" data-miss="category_id" role="button" tabindex="0" title="Show only suppliers with no Category. Click again to clear.">Category <b class="miss-n">{{ (int) ($missingCounts['category_id'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="company" role="button" tabindex="0" title="Show only suppliers with no Company. Click again to clear.">Company <b class="miss-n">{{ (int) ($missingCounts['company'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="zone" role="button" tabindex="0" title="Show only suppliers with no Zone. Click again to clear.">Zone <b class="miss-n">{{ (int) ($missingCounts['zone'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="phone" role="button" tabindex="0" title="Show only suppliers with no Phone. Click again to clear.">Phone <b class="miss-n">{{ (int) ($missingCounts['phone'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="alibaba" role="button" tabindex="0" title="Show only suppliers with no Ali (red dot). Click again to clear.">Ali <b class="miss-n">{{ (int) ($missingCounts['alibaba'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="link_1688" role="button" tabindex="0" title="Show only suppliers with no 1688 (red dot). Click again to clear.">1688 <b class="miss-n">{{ (int) ($missingCounts['link_1688'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="qq" role="button" tabindex="0" title="Show only suppliers with no QQ (red dot). Click again to clear.">QQ <b class="miss-n">{{ (int) ($missingCounts['qq'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="email" role="button" tabindex="0" title="Show only suppliers with no Email (red dot). Click again to clear.">Email <b class="miss-n">{{ (int) ($missingCounts['email'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="whatsapp" role="button" tabindex="0" title="Show only suppliers with no WhatsApp (red dot). Click again to clear.">WhatsApp <b class="miss-n">{{ (int) ($missingCounts['whatsapp'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="bank" role="button" tabindex="0" title="Show only suppliers with no Bank (red dot). Click again to clear.">Bank <b class="miss-n">{{ (int) ($missingCounts['bank'] ?? 0) }}</b></span>
                    <span class="miss-badge" data-miss="wechat" role="button" tabindex="0" title="Show only suppliers with no WeChat (red dot). Click again to clear.">WeChat <b class="miss-n">{{ (int) ($missingCounts['wechat'] ?? 0) }}</b></span>
                </div>

                <div class="supplier-bulk-banner" id="supplier-bulk-banner" role="status" aria-live="polite">
                    <i class="mdi mdi-information-outline"></i>
                    <span id="supplier-bulk-banner-text" class="me-1"></span>
                    <span class="supplier-bulk-actions">
                        <button type="button" class="btn btn-sm btn-warning" id="supplier-bulk-edit" title="Open one selected supplier, change a field and apply it to all selected"><i class="mdi mdi-pencil-outline"></i> Bulk edit</button>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="supplier-bulk-email" title="Send the supplier form email to all selected"><i class="mdi mdi-email-outline"></i> Email selected</button>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="supplier-bulk-links" title="Form links"><i class="mdi mdi-link-variant"></i> Form links</button>
                    </span>
                    <span class="supplier-bulk-clear" id="supplier-bulk-clear">Clear selection</span>
                </div>
                <div class="table-responsive" style="position: relative; overflow-x: auto;">
                    <!-- Loading indicator -->
                    <div id="loading-indicator" class="text-center py-5" style="display: none; position: absolute; top: 0; left: 0; right: 0; background: rgba(255,255,255,0.9); z-index: 10;">
                        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-3 text-muted fw-semibold">Loading suppliers...</p>
                    </div>
                    <table class="table table-sm table-centered table-hover mb-0" id="suppliers-table">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center supplier-select-col" style="width: 36px;" title="Select rows to bulk-apply edits">
                                    <input type="checkbox" class="form-check-input supplier-select-all" aria-label="Select all suppliers on this page">
                                </th>
                                <th class="sortable" data-sort-key="category">Category <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="text-center" title="Total suppliers in each of this row's categories (category-wide count)">Suppliers</th>
                                <th class="text-center" style="width: 56px;" title="Contact picture">Picture</th>
                                <th class="sortable" data-sort-key="name">Name <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable text-center" data-sort-key="approval" title="Approved">Appr <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable text-center" data-sort-key="status" title="Manual status (suppliers only)">Status <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="company">Company <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable parents-col" data-sort-key="parent">Product <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="zone">Zone <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="phone">Phone <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="rating">Rating <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="alibaba" title="Alibaba">Ali <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="link_1688">1688 <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="qq">QQ <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="email">Email <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="sortable" data-sort-key="whatsapp">WhatsApp <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="text-center">Bank</th>
                                <th class="sortable" data-sort-key="wechat">WeChat <span class="sort-icon"><i class="mdi mdi-unfold-more-horizontal"></i></span></th>
                                <th class="text-center" title="Who edited this supplier, and when">History</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @include('purchase-master.supplier.partials.rows', [
                                'suppliers' => $suppliers,
                                'categories' => $categories,
                            ])
                        </tbody>
                    </table>
                </div>
                {{-- Footer styled like the Amazon Analytics (Tabulator) pagination: Page Size, First / Prev / 1 2 3 … / Next / Last --}}
                <div class="supplier-pagination sp-footer">
                    <div class="text-muted small mb-0 sp-info" id="supplier-page-info">
                        Showing {{ number_format($suppliers->firstItem() ?? 0) }} to {{ number_format($suppliers->lastItem() ?? 0) }}
                        of {{ number_format($suppliers->total()) }} suppliers
                    </div>
                    <div class="pagination-wrapper sp-paginator" id="pagination-wrapper"
                         data-current="{{ $suppliers->currentPage() }}" data-last="{{ max(1, $suppliers->lastPage()) }}"
                         data-per="{{ $perPageChoice ?? '25' }}"></div>
                </div>

                <style>
                    .supplier-pagination.sp-footer {
                        display: flex; align-items: center; justify-content: center; position: relative; flex-wrap: wrap; gap: 8px;
                        background: #f8fafc !important; border-top: 1px solid #e2e8f0 !important; padding: 10px 16px !important;
                    }
                    .sp-footer .sp-info { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); }
                    .sp-paginator { display: flex; align-items: center; justify-content: center; gap: 4px; flex-wrap: wrap; overflow: visible; }
                    .sp-paginator label { margin: 0 4px 0 0; font-size: 13px; color: #475569; font-weight: 500; }
                    .sp-paginator select.sp-size {
                        height: 36px; border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; color: #475569;
                        font-size: 14px; padding: 0 8px; margin-right: 6px; cursor: pointer;
                    }
                    .sp-paginator .sp-pages { display: inline-flex; gap: 4px; }
                    .sp-paginator .sp-page {
                        font-size: 14px; font-weight: 500; min-width: 36px; height: 36px; line-height: 36px; padding: 0 10px;
                        border-radius: 8px; border: 1px solid #e2e8f0; background: #fff; color: #475569; cursor: pointer;
                        transition: all .15s ease; text-align: center;
                    }
                    .sp-paginator .sp-page:hover { background: #f1f5f9; border-color: #cbd5e1; color: #1e293b; }
                    .sp-paginator .sp-page.active { background: #4361ee; border-color: #4361ee; color: #fff; font-weight: 600; box-shadow: 0 2px 6px rgba(67,97,238,.3); }
                    .sp-paginator .sp-page[disabled] { opacity: .4; cursor: not-allowed; }
                    @media (max-width: 992px) { .sp-footer .sp-info { position: static; transform: none; width: 100%; text-align: center; } }
                </style>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Supplier Modal -->
<div class="modal fade" id="addSupplierModal" tabindex="-1" aria-labelledby="supplierModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered shadow-none">
        <div class="modal-content border-0 shadow-lg sup-modal">
            <form method="POST" action="{{ route('supplier.create') }}" enctype="multipart/form-data" class="needs-validation sup-form" novalidate id="addSupplierForm">
                @csrf
                <div class="modal-header sup-header">
                    <span class="sup-header-icon"><i class="mdi mdi-handshake-outline"></i></span>
                    <div class="sup-header-text">
                        <h5 class="modal-title" id="supplierModalLabel">Grow Together <span class="sup-header-zh">携手共赢</span></h5>
                        <div class="sup-header-sub">Great partners build great business <span class="sup-dot">•</span> 好伙伴成就大事业</div>
                    </div>
                    <span class="sup-header-pill"><i class="mdi mdi-account-plus-outline"></i> New partner · 新伙伴</span>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                @if ($errors->any())
                    <div class="alert alert-danger m-3 mb-0">
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @include('purchase-master.supplier.partials.form-fields', ['supplier' => null])
            </form>
        </div>
    </div>
</div>

<!-- Rating Modal -->
<div class="modal fade" id="ratingModal" tabindex="-1" aria-labelledby="ratingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered shadow-none">
        <div class="modal-content border-0 shadow-lg">
            <form method="POST" action="{{ route('supplier.rating.save') }}" class="needs-validation" novalidate id="rating-modal-form">
                @csrf
                <input type="hidden" id="modal-rating-id" name="rating_id" value="">
                <input type="hidden" id="modal-supplier-id" name="supplier_id">
                <input type="hidden" id="modal-parent" name="parent">

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="ratingModalLabel">
                        🌟 Rate Supplier Performance
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body p-3">
                    <div class="row g-3 mb-2">
                        <!-- Supplier Name -->
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">👤 Supplier</label>
                            <input type="text" class="form-control" id="modal-supplier-name" readonly style="background-color: #e9ecef;">
                        </div>

                        <!-- Evaluation Date -->
                        <div class="col-md-6">
                            <label for="evaluation_date" class="form-label fw-semibold">🗓️ Evaluation Date</label>
                            <input type="date" name="evaluation_date" id="evaluation_date" class="form-control" required value="{{ date('Y-m-d') }}">
                        </div>
                    </div>

                    <!-- Rating Table -->
                    <h6 class="mb-2 fw-semibold">📊 Evaluation Criteria</h6>
                    @php
                        $criteria = [
                            ['emoji' => '💎', 'label' => 'Product Quality', 'weight' => 20],
                            ['emoji' => '🚚', 'label' => 'Timely Delivery', 'weight' => 15],
                            ['emoji' => '📄', 'label' => 'Document Accuracy', 'weight' => 5],
                            ['emoji' => '💰', 'label' => 'Pricing', 'weight' => 15],
                            ['emoji' => '📦', 'label' => 'Packaging & Labeling', 'weight' => 5],
                            ['emoji' => '✅', 'label' => 'Item Match (PO)', 'weight' => 10],
                            ['emoji' => '🤝', 'label' => 'Commercial Terms', 'weight' => 10],
                            ['emoji' => '💬', 'label' => 'Responsiveness', 'weight' => 5],
                            ['emoji' => '🛠️', 'label' => 'Issue Resolution', 'weight' => 5],
                            ['emoji' => '🛡️', 'label' => 'Reliability', 'weight' => 10],
                        ];
                    @endphp

                    <div class="row g-3">
                        @foreach ($criteria as $i => $item)
                        <div class="col-md-4">
                            <div class="p-2 border rounded d-flex justify-content-between align-items-center h-100 rating-criteria-card">
                                <div>
                                    <label for="score_{{ $i }}" class="form-label fw-semibold d-block mb-1">
                                        {{ $item['emoji'] }} {{ $item['label'] }}
                                    </label>
                                    <small class="text-muted">Weight: {{ $item['weight'] }}%</small>
                                </div>
                                <div class="flex-shrink-0" style="width: 90px;">
                                    <input type="number" id="score_{{ $i }}" name="criteria[{{ $i }}][score]" class="form-control form-control-sm text-center" min="0" max="10" step="1" placeholder="0-10">
                                    <input type="hidden" name="criteria[{{ $i }}][label]" value="{{ $item['label'] }}">
                                    <input type="hidden" name="criteria[{{ $i }}][weight]" value="{{ $item['weight'] }}">
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>

                    <!-- Submit Button -->
                    <div class="d-flex justify-content-end mt-2">
                        <button class="btn btn-primary btn-sm" type="submit" id="rating-submit-btn">
                            <i class="mdi mdi-content-save me-1"></i> Submit Rating
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="supplierCompanyModal" tabindex="-1" aria-labelledby="supplierCompanyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="supplierCompanyModalLabel">
                    <span class="supplier-approval-dot supplier-approval-dot--green me-2" style="vertical-align: middle;"></span>
                    Company
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 text-muted small" id="supplierCompanyModalSupplier"></div>
                <div class="fs-5 fw-semibold text-break" id="supplierCompanyModalBody"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Supplier Bank Details modal — multiple accounts; edit gated by email --}}
<div class="modal fade" id="supplierBankModal" tabindex="-1" aria-labelledby="supplierBankModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="supplierBankModalLabel">
                    <i class="mdi mdi-bank me-1"></i>Bank Details — <span id="supplierBankModalSupplierName">—</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="supplierBankSupplierId" value="">
                <input type="hidden" id="supplierBankAccountId" value="">

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="supplierBankHistoryBtn">
                        <i class="mdi mdi-history me-1"></i>History
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="supplierBankEditBtn">
                        <i class="mdi mdi-pencil me-1"></i>Edit
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success d-none" id="supplierBankAddBtn">
                        <i class="mdi mdi-plus me-1"></i>Add account
                    </button>
                    <span class="text-muted small align-self-center" id="supplierBankEditHint"></span>
                </div>

                <div id="supplierBankAccountsPanel">
                    <div class="mb-3" id="supplierBankAccountsList">
                        <div class="text-muted small">Loading…</div>
                    </div>

                    <form id="supplierBankForm" class="row g-2 border rounded-3 p-3 bg-light">
                        <div class="col-12">
                            <div class="fw-semibold mb-1" id="supplierBankFormTitle">Account details</div>
                            <small class="text-muted">All fields required except Address 2. Max 45 characters per field.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-0">Supplier name <span class="text-danger">*</span></label>
                            <select name="supplier_name" id="supplierBankSupplierName" class="form-select form-select-sm" required disabled
                                    data-placeholder="Search supplier…">
                                <option value="">Select…</option>
                                @foreach($bankSupplierNames ?? [] as $sName)
                                    <option value="{{ $sName }}">{{ $sName }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Benificiary <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="company_name" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <input type="text" name="company_name" maxlength="45" class="form-control form-control-sm" required disabled>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Swift <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="swift" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <input type="text" name="swift" maxlength="45" class="form-control form-control-sm" required disabled>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Account number <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="account_number" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <input type="text" name="account_number" maxlength="45" class="form-control form-control-sm" required disabled>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Acc Type <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="acc_type" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <select name="acc_type" class="form-select form-select-sm" required disabled>
                                <option value="">Select…</option>
                                <option value="RMB">RMB</option>
                                <option value="USD">US $</option>
                            </select>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Address <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="address" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <input type="text" name="address" maxlength="45" class="form-control form-control-sm" required disabled>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Address 2 <span class="text-muted fw-normal">(optional)</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="address_2" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <input type="text" name="address_2" maxlength="45" class="form-control form-control-sm" disabled>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">City <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="city" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <input type="text" name="city" maxlength="45" class="form-control form-control-sm" required disabled>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Province <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="province" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <select name="province" id="supplierBankProvince" class="form-select form-select-sm" required disabled
                                    data-placeholder="Search province…">
                                <option value="">Select…</option>
                                @foreach(config('supplier_bank.provinces', []) as $prov)
                                    <option value="{{ $prov }}">{{ $prov }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Country <span class="text-danger">*</span></label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="country" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <select name="country" class="form-select form-select-sm" required disabled>
                                <option value="">Select…</option>
                                <option value="China">China</option>
                                <option value="India">India</option>
                                <option value="Hong Kong">Hong Kong</option>
                            </select>
                        </div>
                        <div class="col-md-4 supplier-bank-field">
                            <div class="d-flex justify-content-between align-items-center">
                                <label class="form-label small fw-semibold mb-0">Currency</label>
                                <button type="button" class="supplier-bank-copy-btn" data-field="currency" title="Copy"><i class="mdi mdi-content-copy"></i></button>
                            </div>
                            <select name="currency" id="supplierBankCurrency" class="form-select form-select-sm supplier-bank-currency is-usd" disabled>
                                <option value="USD">$ USD</option>
                                <option value="RMB">¥ Yuan</option>
                            </select>
                        </div>
                        @foreach([['file_image', 'Add file', 'Choose an image file'], ['snippet_image', 'Add snippet', 'Click the box, then press Ctrl/Cmd + V to paste a snippet']] as [$imgField, $imgLabel, $imgHint])
                            <div class="col-md-6 supplier-bank-img-slot d-none" data-field="{{ $imgField }}">
                                <label class="form-label small fw-semibold mb-0">{{ $imgLabel }}</label>
                                <input type="file" name="{{ $imgField }}" class="form-control form-control-sm supplier-bank-img-input" accept="image/*" disabled>
                                <div class="supplier-bank-paste-box mt-1" tabindex="0" title="{{ $imgHint }}">
                                    <span class="supplier-bank-paste-hint"><i class="mdi mdi-content-paste me-1"></i>Click &amp; paste snippet here (Ctrl/Cmd + V)</span>
                                </div>
                                <div class="supplier-bank-img-preview d-none mt-1 align-items-center gap-2">
                                    <a href="#" target="_blank" rel="noopener" class="supplier-bank-img-link">
                                        <img src="" alt="{{ $imgLabel }}" class="supplier-bank-img-thumb">
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-secondary supplier-bank-img-copy" title="Copy image">
                                        <i class="mdi mdi-content-copy"></i>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                        <div class="col-12 d-flex gap-2 mt-2 d-none" id="supplierBankFormActions">
                            <button type="submit" class="btn btn-primary btn-sm" id="supplierBankSaveBtn">
                                <i class="mdi mdi-content-save me-1"></i>Save
                            </button>
                            <button type="button" class="btn btn-outline-danger btn-sm d-none" id="supplierBankDeleteBtn">
                                <i class="mdi mdi-delete me-1"></i>Delete
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm" id="supplierBankCancelEditBtn">Cancel</button>
                        </div>
                    </form>
                </div>

                <div id="supplierBankHistoryPanel" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0">Change history</h6>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="supplierBankBackFromHistoryBtn">Back</button>
                    </div>
                    <div id="supplierBankHistoryBody" class="table-responsive">
                        <div class="text-muted small">Loading…</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="supplierBankSaveCloseBtn">Save</button>
            </div>
        </div>
    </div>
</div>

{{-- Edit history of one supplier --}}
<div class="modal fade" id="supplierHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header text-white" style="background: linear-gradient(115deg, #4f46e5, #7c3aed 55%, #db2777);">
                <h5 class="modal-title fw-bold"><i class="mdi mdi-history me-1"></i>Edit history — <span id="shName">…</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="background:#f8fafc;">
                <div class="alert alert-danger py-2 d-none" id="shError"></div>
                <div id="shList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Form responses: forms emailed to suppliers and what they submitted --}}
<div class="modal fade" id="supplierFormLinksModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="mdi mdi-link-variant me-1"></i>Form links <span class="small opacity-75">表单链接</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" id="sflError"></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <label class="small fw-semibold mb-0" for="sflSupplier"><i class="mdi mdi-account-outline"></i> Link for supplier:</label>
                    <select id="sflSupplier" class="form-select form-select-sm" style="max-width: 320px;">
                        <option value="">— Select a supplier —</option>
                    </select>
                </div>
                <div class="small text-muted mb-3" id="sflHelp">
                    Each link is personal to the supplier and can be filled in <b>only once</b>. Pick a supplier (or tick suppliers in the table — one link each),
                    then press the copy button next to a form.
                </div>
                <div id="sflList" class="list-group"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="supplierResponsesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header text-white" style="background: linear-gradient(115deg, #0891b2, #4f46e5);">
                <h5 class="modal-title fw-bold"><i class="mdi mdi-clipboard-text-outline me-1"></i>Form responses <span class="small opacity-75">· 表格回复</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" id="srError"></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <select id="srStatus" class="form-select form-select-sm" style="max-width: 200px;">
                        <option value="">All</option>
                        <option value="submitted">Submitted</option>
                        <option value="pending">Waiting for supplier</option>
                    </select>
                    <input type="search" id="srSearch" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Search supplier / form…">
                    <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="srRefresh"><i class="mdi mdi-refresh"></i> Refresh</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Supplier</th><th>Form</th><th>Sent by</th><th>Created</th><th>Status</th><th class="text-end">Actions</th></tr>
                        </thead>
                        <tbody id="srBody"><tr><td colspan="6" class="text-muted">Loading…</td></tr></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Draft emails: saved subject + message templates for emailing suppliers --}}
<div class="modal fade" id="supplierDraftsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="mdi mdi-email-open-outline me-1"></i>Draft emails</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" id="sdmError"></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <label class="small fw-semibold mb-0 d-none" for="sdmSupplier">Fill in for:</label>
                    <select id="sdmSupplier" class="form-select form-select-sm d-none" style="max-width: 260px;">
                        <option value="">— Select a supplier —</option>
                    </select>
                    <label class="small fw-semibold mb-0 ms-2" for="sdmSender"><i class="mdi mdi-email-fast-outline"></i> Send from:</label>
                    <select id="sdmSender" class="form-select form-select-sm" style="max-width: 280px;"></select>
                    <button type="button" class="btn btn-primary btn-sm ms-auto" id="sdmAddToggle"><i class="mdi mdi-plus"></i> Add</button>
                </div>
                <div class="small text-muted mb-2" id="sdmHelp">
                    Tick a supplier in the table to fill in the placeholders, then press <b>Send</b> to email it straight from the system (no mail app opens) or <b>Copy</b> to copy it.
                    On any draft use <b>Attach form</b> to add a one-time form link the supplier can fill in only once (answers appear under <b>Form responses</b>).
                </div>
                <div class="alert alert-success py-2 mb-2 d-none" id="sdmBulk">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <i class="mdi mdi-email-multiple-outline fs-5"></i>
                        <div class="flex-grow-1">
                            <b id="sdmBulkCount">0</b> suppliers are selected in the table. <b>Send</b> emails the chosen draft to
                            <u>each of them separately</u> (one personal email per supplier; <code>{supplier}</code> and <code>{company}</code> are filled in for each).
                        </div>
                    </div>
                </div>
                <div class="d-none mb-2" id="sdmResult"></div>
                <div class="border rounded p-2 bg-light mb-2 d-none" id="sdmForm">
                    <input type="hidden" id="sdmId">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Subject name *</label>
                        <input type="text" id="sdmSubject" class="form-control form-control-sm" maxlength="255" placeholder="Email subject">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Email *</label>
                        <textarea id="sdmBody" class="form-control form-control-sm" rows="9" maxlength="10000" placeholder="Email message"></textarea>
                    </div>
                    <div class="small text-muted mb-2">Placeholders: <span id="sdmPlaceholders"></span></div>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-success" id="sdmSave">Save</button>
                        <button type="button" class="btn btn-sm btn-light" id="sdmCancel">Cancel</button>
                    </div>
                </div>
                <div id="sdmList" class="list-group"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        
        $(document).ready(function() {
            const fileInput = document.getElementById('file-input');
            const fileNameDisplay = document.getElementById('file-name');
            const dropZone = document.getElementById('drop-zone');

            fileInput.addEventListener('change', function () {
                if (fileInput.files.length > 0) {
                    const file = fileInput.files[0];
                    fileNameDisplay.textContent = 'Selected file: ' + file.name;
                }
            });

            // Optional drag-and-drop styling
            dropZone.addEventListener('dragover', function (e) {
                e.preventDefault();
                dropZone.classList.add('dragover');
            });
            dropZone.addEventListener('dragleave', function () {
                dropZone.classList.remove('dragover');
            });
            dropZone.addEventListener('drop', function (e) {
                e.preventDefault();
                dropZone.classList.remove('dragover');
                if (e.dataTransfer.files.length > 0) {
                    fileInput.files = e.dataTransfer.files;
                    const file = e.dataTransfer.files[0];
                    fileNameDisplay.textContent = 'Selected file: ' + file.name;
                }
            });
        });

        // Initialize Select2 for all select2 elements
        function initSelect2(container) {
            const scope = container || document;
            $(scope).find('.select2').each(function() {
                if (!$(this).hasClass('select2-hidden-accessible')) {
                    const $select = $(this);
                    const $modal = $select.closest('.modal');

                    // Per-row edit modals (20+ on the page, each with a big category list) are
                    // initialised lazily when they are opened (shown.bs.modal). Initialising all
                    // of them up-front is what froze the page.
                    if (!container && $modal.length && String($modal.attr('id') || '').indexOf('editSupplierModal') === 0) {
                        return;
                    }
                    
                    // Get selected values from HTML options before initializing Select2
                    const selectedValues = [];
                    $select.find('option:selected').each(function() {
                        const val = $(this).val();
                        if (val && val !== '') {
                            selectedValues.push(val);
                        }
                    });
                    
                    // Check if this is a category select
                    const isCategorySelect = $select.attr('name') === 'category_id[]';
                    const optionCount = $select.find('option').length;
                    
                    if (isCategorySelect) {
                        console.log('Initializing category Select2 - Options count:', optionCount);
                    }
                    
                    var select2Options = {
                        theme: 'bootstrap-5',
                        width: '100%',
                        placeholder: function () {
                            return $select.data('placeholder') || 'Select...';
                        },
                        // Inside the supplier form the dropdown opens in its own wrapper, right under the field.
                        dropdownParent: $select.closest('.sup-select-wrap').length
                            ? $select.closest('.sup-select-wrap')
                            : ($modal.length ? $modal : $(document.body)),
                        allowClear: false
                    };

                    // Category select: allow typing a brand-new category and creating it on the fly.
                    // The actual server-side creation is handled by the global "select2:select" handler below.
                    if (isCategorySelect) {
                        select2Options.tags = true;
                        select2Options.createTag = function (params) {
                            var term = $.trim(params.term);
                            if (term === '') {
                                return null;
                            }
                            // Don't offer "new" if a real option with this exact name already exists.
                            var exists = false;
                            $select.find('option').each(function () {
                                if ($.trim($(this).text()).toLowerCase() === term.toLowerCase()) {
                                    exists = true;
                                    return false;
                                }
                            });
                            if (exists) {
                                return null;
                            }
                            return {
                                id: '__new__:' + term,
                                text: term,
                                newTag: true,
                                newName: term
                            };
                        };
                        select2Options.insertTag = function (data, tag) {
                            data.push(tag);
                        };
                        // "＋ Add New category…" stays at the bottom of the list whatever is typed.
                        select2Options.matcher = function (params, data) {
                            if (data && data.id === '__add_new__') {
                                return data;
                            }
                            if ($.trim(params.term || '') === '') {
                                return data;
                            }
                            if (typeof data.text === 'undefined') {
                                return null;
                            }
                            return data.text.toLowerCase().indexOf(params.term.toLowerCase()) > -1 ? data : null;
                        };
                    }

                    $select.select2(select2Options);
                    
                    // Ensure selected values are set after initialization
                    if (selectedValues.length > 0) {
                        // Set the value in Select2
                        $select.val(selectedValues).trigger('change');
                        
                        // Also ensure the underlying select options are marked as selected
                        // This is important for form submission
                        $select.find('option').prop('selected', false);
                        selectedValues.forEach(function(val) {
                            $select.find('option[value="' + val + '"]').prop('selected', true);
                        });
                    }
                    
                    if (isCategorySelect) {
                        console.log('Category Select2 initialized - Is accessible:', $select.hasClass('select2-hidden-accessible'));
                    }
                }
            });
        }

        $(document).ready(function () {
            var supplierApprovalBaseUrl = @json(rtrim(url('/supplier'), '/'));

            var approvalTitles = { red: 'disqualified', yellow: 'Explore', green: 'Qualified' };

            // Manual Status (suppliers only): pick Active / On Hold / Inactive / Blacklisted, saved right away.
            $(document).on('change', '.supplier-status-select', function () {
                var $sel = $(this), id = $sel.data('id'), val = $sel.val(), prev = $sel.attr('data-prev') || '';
                $sel.prop('disabled', true);
                $.ajax({
                    url: supplierApprovalBaseUrl + '/' + id + '/status',
                    method: 'POST',
                    data: { _token: '{{ csrf_token() }}', status: val },
                    success: function () {
                        $sel.attr('data-prev', val).attr('class', 'form-select form-select-sm supplier-status-select' + (val ? ' st-' + val.replace(/\s+/g, '') : ''));
                    },
                    error: function (xhr) {
                        $sel.val(prev);
                        alert((xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save the status.');
                    },
                    complete: function () { $sel.prop('disabled', false); }
                });
            });

            $(document).on('click', '.supplier-approval-pick', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var $item = $(this);
                var $dropdown = $item.closest('.supplier-approval-dropdown');
                var supplierId = $dropdown.data('supplier-id');
                var status = $item.data('status');
                if (!supplierId || !status) {
                    return;
                }
                var url = supplierApprovalBaseUrl + '/' + supplierId + '/approval-status';
                $dropdown.find('.supplier-approval-pick').prop('disabled', true);
                $.ajax({
                    url: url,
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        approval_status: status
                    },
                    success: function () {
                        var $toggle = $dropdown.find('.supplier-approval-toggle');
                        var $dot = $toggle.find('.supplier-approval-dot');
                        $dot.removeClass('supplier-approval-dot--red supplier-approval-dot--green supplier-approval-dot--yellow');
                        $dot.addClass('supplier-approval-dot--' + status);
                        $toggle.attr('data-current-status', status);
                        $toggle.attr('title', approvalTitles[status] || '');
                    },
                    error: function (xhr) {
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save approval status.';
                        alert(msg);
                    },
                    complete: function () {
                        $dropdown.find('.supplier-approval-pick').prop('disabled', false);
                    }
                });
            });

            // Company green-dot -> show full company name in a modal.
            // The Company cell renders a compact green dot; clicking it pops the
            // full (untruncated) company name so long names stay readable.
            $(document).on('click', '.supplier-company-toggle', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var $btn = $(this);
                var company = $btn.data('company') || '';
                var supplierName = $btn.data('supplier-name') || '';
                $('#supplierCompanyModalBody').text(company);
                $('#supplierCompanyModalSupplier').text(supplierName ? 'Supplier: ' + supplierName : '');
                var modalEl = document.getElementById('supplierCompanyModal');
                if (modalEl) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });

            // -----------------------------------------------------------------
            // Bulk-select + bulk-edit
            //
            // The first column renders a checkbox per row; the header has a
            // "select all" checkbox. When the user opens any row's Edit modal
            // and submits it, the fields they actually changed are propagated
            // to every other checked row as well (one PUT per supplier).
            // Untouched fields are left alone on the other suppliers, so
            // bulk-applying a single field (e.g. Zone) is non-destructive.
            // -----------------------------------------------------------------
            var $bulkBanner = $('#supplier-bulk-banner');
            var $bulkBannerText = $('#supplier-bulk-banner-text');

            // Selection is kept in a Set so it survives table reloads
            // (search / filter / sort / pagination), not just the checkboxes in the DOM.
            var selectedSet = new Set();
            var lastClickedIdx = null;
            var shiftHeld = false;

            function pageBoxes() { return $('#suppliers-table tbody .supplier-row-select'); }

            function getSelectedSupplierIds() {
                return Array.from(selectedSet);
            }

            function syncRowsFromSelection() {
                pageBoxes().each(function () {
                    var on = selectedSet.has(String(this.value));
                    this.checked = on;
                    $(this).closest('tr').toggleClass('supplier-row-selected', on);
                });
            }

            function refreshBulkBanner() {
                var ids = getSelectedSupplierIds();
                var $rowBoxes = pageBoxes();
                var onPage = $rowBoxes.filter(':checked').length;
                if (ids.length === 0) {
                    $bulkBanner.removeClass('is-visible').hide();
                } else {
                    var txt = ids.length + ' supplier' + (ids.length === 1 ? '' : 's') + ' selected';
                    if (ids.length !== onPage) { txt += ' (' + onPage + ' on this page)'; }
                    txt += '.';
                    $bulkBannerText.text(txt);
                    $bulkBanner.addClass('is-visible').css('display', '');
                    $('#supplier-bulk-email').toggle(ids.length >= 1);
                }
                var total = $rowBoxes.length;
                var $all = $('.supplier-select-all');
                if (total === 0 || onPage === 0) {
                    $all.prop('checked', false).prop('indeterminate', false);
                } else if (onPage === total) {
                    $all.prop('checked', true).prop('indeterminate', false);
                } else {
                    $all.prop('checked', false).prop('indeterminate', true);
                }
                document.dispatchEvent(new CustomEvent('supplier-selection-changed', { detail: { ids: ids } }));
            }

            window.SupplierSelection = {
                ids: function () { return getSelectedSupplierIds(); },
                sync: function () { syncRowsFromSelection(); refreshBulkBanner(); },
                clear: function () { selectedSet.clear(); syncRowsFromSelection(); refreshBulkBanner(); }
            };

            $(document).on('click', '.supplier-row-select', function (e) {
                shiftHeld = !!e.shiftKey;
            });

            $(document).on('change', '.supplier-row-select', function () {
                var $boxes = pageBoxes();
                var idx = $boxes.index(this);
                var checked = this.checked;
                if (shiftHeld && lastClickedIdx !== null && lastClickedIdx > -1 && idx > -1) {
                    // Shift + click = select / unselect the whole range.
                    var from = Math.min(lastClickedIdx, idx), to = Math.max(lastClickedIdx, idx);
                    $boxes.slice(from, to + 1).each(function () {
                        if (checked) { selectedSet.add(String(this.value)); } else { selectedSet.delete(String(this.value)); }
                    });
                } else if (checked) {
                    selectedSet.add(String(this.value));
                } else {
                    selectedSet.delete(String(this.value));
                }
                lastClickedIdx = idx;
                shiftHeld = false;
                syncRowsFromSelection();
                refreshBulkBanner();
            });

            // Header checkbox = select / unselect EVERY supplier that matches the current filters,
            // on all pages (not just the 20 rows in view).
            $(document).on('change', '.supplier-select-all', function () {
                var check = $(this).prop('checked');
                var $box = $(this);
                // instant feedback for the rows in view
                pageBoxes().each(function () {
                    if (check) { selectedSet.add(String(this.value)); } else { selectedSet.delete(String(this.value)); }
                });
                syncRowsFromSelection();
                refreshBulkBanner();

                var p = new URLSearchParams();
                var category = $('#category-filter').val() || '';
                var type = $('#type-filter').val() || '';
                var search = ($('#search-input').val() || '').trim();
                if (category) p.set('category', category);
                if (type) p.set('type', type);
                if (search) p.set('search', search);
                var others = Array.from(missingActive).filter(function (k) { return k !== 'email'; });
                if (others.length) p.set('missing', others.join(','));
                var em = missingActive.has('email') ? 'blank' : ($('#email-filter').val() === 'filled' ? 'filled' : '');
                if (em) p.set('email_filter', em);
                p.set('ids_only', '1');

                $bulkBannerText.text('Selecting all pages…');
                $bulkBanner.addClass('is-visible').css('display', '');
                $.ajax({
                    url: '{{ route('supplier.list') }}?' + p.toString(),
                    method: 'GET',
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).done(function (res) {
                    (res.ids || []).forEach(function (id) {
                        if (check) { selectedSet.add(String(id)); } else { selectedSet.delete(String(id)); }
                    });
                }).always(function () {
                    syncRowsFromSelection();
                    refreshBulkBanner();
                });
            });

            $(document).on('click', '#supplier-bulk-clear', function () {
                window.SupplierSelection.clear();
            });

            $(document).on('click', '#supplier-bulk-email', function () {
                $('#supplier-drafts-btn').trigger('click');
            });
            $(document).on('click', '#supplier-bulk-links', function () {
                $('#supplier-formlinks-btn').trigger('click');
            });
            $(document).on('click', '#supplier-bulk-edit', function () {
                // Bulk edit = open any selected supplier that is on this page, change
                // a field and Save: the change is applied to ALL selected suppliers.
                var $first = pageBoxes().filter(':checked').first();
                if (!$first.length) {
                    alert('None of the selected suppliers is on this page. Go to a page that shows one of them, then click Bulk edit.');
                    return;
                }
                var id = $first.val();
                var $m = $('#editSupplierModal' + id);
                if ($m.length) {
                    bootstrap.Modal.getOrCreateInstance($m[0]).show();
                }
            });

            // Snapshot each Edit Supplier modal's form values when it opens, so
            // we can compute exactly which fields the user touched.
            function serializeFormToDict($form) {
                var dict = {};
                $form.serializeArray().forEach(function (item) {
                    if (Object.prototype.hasOwnProperty.call(dict, item.name)) {
                        if (!Array.isArray(dict[item.name])) {
                            dict[item.name] = [dict[item.name]];
                        }
                        dict[item.name].push(item.value);
                    } else {
                        dict[item.name] = item.value;
                    }
                });
                return dict;
            }

            $(document).on('show.bs.modal', '.modal[id^="editSupplierModal"]', function () {
                var $form = $(this).find('form').first();
                if (!$form.length) return;
                $form.data('initialFormSnapshot', serializeFormToDict($form));
            });

            // Field names that should never be bulk-overwritten on other
            // suppliers (these are per-row identity fields).
            var BULK_EDIT_BLOCKED_FIELDS = ['_token', 'supplier_id', 'name', 'photo', 'remove_photo'];

            // Pretty labels for the confirmation dialog so users don't see
            // raw form field names like "category_id[]" / "bank_details".
            var BULK_EDIT_FIELD_LABELS = {
                'type': 'Type',
                'category_id[]': 'Category',
                'company': 'Company',
                'alias': 'Alias',
                'country_code': 'Country Code',
                'phone': 'Phone',
                'city': 'City',
                'zone': 'Zone',
                'approval_status': 'Approved',
                'email': 'Email',
                'whatsapp': 'WhatsApp',
                'wechat': 'WeChat',
                'alibaba': 'Alibaba',
                'link_1688': '1688',
                'qq': 'QQ',
                'website': 'Website',
                'others': 'Others',
                'address': 'Address',
                'bank_details': 'Bank Details',
                'parent': 'Product / Parent'
            };

            function computeDiff(initial, current) {
                var diff = {};
                var keys = new Set();
                Object.keys(initial || {}).forEach(function (k) { keys.add(k); });
                Object.keys(current || {}).forEach(function (k) { keys.add(k); });
                keys.forEach(function (k) {
                    if (BULK_EDIT_BLOCKED_FIELDS.indexOf(k) !== -1) return;
                    var a = (initial || {})[k];
                    var b = (current || {})[k];
                    if (JSON.stringify(a === undefined ? null : a) !== JSON.stringify(b === undefined ? null : b)) {
                        diff[k] = b;
                    }
                });
                return diff;
            }

            // Build a fresh FormData for `$targetForm` containing all of its
            // existing values, with the bulk diff applied as overrides. We
            // build the payload ourselves (instead of mutating the target
            // modal's DOM) so Select2 / radio quirks can't drop fields.
            function buildPayloadForTarget($targetForm, diff) {
                var fd = new FormData();
                var overrideKeys = new Set(Object.keys(diff));
                $targetForm.serializeArray().forEach(function (item) {
                    if (!overrideKeys.has(item.name)) {
                        fd.append(item.name, item.value);
                    }
                });
                Object.keys(diff).forEach(function (name) {
                    var value = diff[name];
                    if (Array.isArray(value)) {
                        value.forEach(function (v) { fd.append(name, v == null ? '' : v); });
                    } else {
                        fd.append(name, value == null ? '' : value);
                    }
                });
                return fd;
            }

            function postSupplierForm($form) {
                return $.ajax({
                    url: $form.attr('action'),
                    method: 'POST',
                    data: new FormData($form[0]),
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
            }

            function postSupplierBulkPayload($targetForm, diff) {
                return $.ajax({
                    url: $targetForm.attr('action'),
                    method: 'POST',
                    data: buildPayloadForTarget($targetForm, diff),
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
            }

            $(document).on('submit', 'form[id^="editSupplierForm"]', function (e) {
                var $form = $(this);
                var sourceId = String($form.find('input[name="supplier_id"]').val() || '');
                var selectedIds = getSelectedSupplierIds();

                // No checkboxes ticked -> behave exactly like single edit.
                if (selectedIds.length === 0) {
                    return;
                }

                e.preventDefault();

                var initial = $form.data('initialFormSnapshot') || {};
                var current = serializeFormToDict($form);
                var diff = computeDiff(initial, current);
                var diffKeys = Object.keys(diff);

                if (diffKeys.length === 0) {
                    alert('No fields were changed — nothing to bulk-apply.');
                    return;
                }

                // Targets = the checked rows. The supplier whose modal is open
                // is NOT automatically a target unless it's also checked; this
                // matches the row-selection metaphor users expect.
                var targetIds = selectedIds.slice();

                var prettyKeys = diffKeys.map(function (k) {
                    return BULK_EDIT_FIELD_LABELS[k] || k;
                });
                var confirmMsg = 'Apply the following changed field(s) to ' + targetIds.length + ' selected supplier(s)?\n\n' +
                    '• ' + prettyKeys.join('\n• ');
                if (!window.confirm(confirmMsg)) {
                    return;
                }

                var $submitBtn = $form.find('button[type="submit"]');
                var origLabel = $submitBtn.html();
                $submitBtn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Saving ' + targetIds.length + '...');

                // The edited supplier (if selected) is saved from its own modal; every other
                // selected supplier gets just the changed fields via ONE server request
                // (works for rows on other pages too).
                var jobs = [];
                var jobIds = [];
                // The full-form save is only needed when per-row identity fields changed
                // (name / picture); everything else goes through the bulk endpoint.
                var photoPicked = !!($form.find('input[type="file"][name="photo"]')[0] && $form.find('input[type="file"][name="photo"]')[0].files.length);
                var needsFullSave = targetIds.indexOf(sourceId) !== -1 && (
                    (initial.name || '') !== (current.name || '') || photoPicked || current.remove_photo === '1');
                if (needsFullSave) {
                    jobs.push(postSupplierForm($form));
                    jobIds.push([sourceId]);
                }
                var otherIds = targetIds.filter(function (id) { return !(needsFullSave && id === sourceId); });
                if (otherIds.length) {
                    var fields = {};
                    Object.keys(diff).forEach(function (k) {
                        fields[k.replace(/\[\]$/, '')] = diff[k];
                    });
                    jobs.push($.ajax({
                        url: @json(route('supplier.bulk-update')),
                        method: 'POST',
                        contentType: 'application/json',
                        dataType: 'json',
                        data: JSON.stringify({ ids: otherIds.map(Number), fields: fields }),
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': $form.find('input[name="_token"]').val() || $('meta[name="csrf-token"]').attr('content') || ''
                        }
                    }));
                    jobIds.push(otherIds);
                }

                // Use $.when with always() so we wait for ALL requests to settle
                // (including failures) before deciding what to show.
                var failures = [];
                var wrapped = jobs.map(function (job, idx) {
                    var d = $.Deferred();
                    job.done(function () { d.resolve(); })
                       .fail(function (xhr) {
                           failures.push({ id: jobIds[idx].join(','), xhr: xhr });
                           d.resolve();
                       });
                    return d.promise();
                });

                $.when.apply($, wrapped).then(function () {
                    if (failures.length === 0) {
                        window.location.reload();
                        return;
                    }
                    $submitBtn.prop('disabled', false).html(origLabel);
                    var failIds = failures.map(function (f) { return '#' + f.id; }).join(', ');
                    var first = failures[0].xhr;
                    var firstMsg = (first && first.responseJSON && first.responseJSON.message)
                        ? first.responseJSON.message
                        : 'Update failed.';
                    alert('Failed to update ' + failures.length + ' supplier(s) (' + failIds + ').\n\n' + firstMsg);
                });
            });

            // Start with a clean selection on page load.
            window.SupplierSelection.sync();

            // Initialize Select2 on page load
            initSelect2();

            // ---------------------------------------------------------------------
            // Inline category creation from the Supplier Add / Edit modals.
            // When the user types a category that doesn't exist and selects the
            // newly offered entry, we POST to category.create, then swap the
            // temporary "__new__:<name>" tag for the real DB ID so the supplier
            // form submits with a valid integer category_id.
            // ---------------------------------------------------------------------
            window.pendingCategoryCreations = window.pendingCategoryCreations || 0;

            function setCategorySubmitButtonsDisabled(disabled) {
                $('form#addSupplierForm, form[id^="editSupplierForm"]').each(function () {
                    $(this).find('button[type="submit"]').prop('disabled', disabled);
                });
            }

            $(document).on('select2:select', 'select[name="category_id[]"]', function (e) {
                var data = e.params && e.params.data ? e.params.data : null;
                if (!data || !data.newTag) {
                    return;
                }

                var $select = $(this);
                var tempId = data.id;
                var newCategoryName = (data.newName || '').trim();
                if (!newCategoryName) {
                    return;
                }

                window.pendingCategoryCreations++;
                setCategorySubmitButtonsDisabled(true);

                $.ajax({
                    url: '{{ route('category.create') }}',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        category_name: newCategoryName,
                        status: 'active'
                    },
                    dataType: 'json',
                    success: function (response) {
                        if (response && response.success && response.category && response.category.id) {
                            var newId = String(response.category.id);
                            var newName = response.category.name || newCategoryName;

                            // Remove the temporary "__new__:..." option / value from this select.
                            var selected = ($select.val() || []).map(String).filter(function (v) {
                                return v !== tempId;
                            });
                            $select.find('option[value="' + tempId + '"]').remove();

                            // Append the real option (if not already present) and select it.
                            if ($select.find('option[value="' + newId + '"]').length === 0) {
                                $select.append(new Option(newName, newId, false, false));
                            }
                            if (selected.indexOf(newId) === -1) {
                                selected.push(newId);
                            }
                            $select.val(selected).trigger('change');

                            $('select[name="category_id[]"]').not($select).each(function () {
                                var $other = $(this);
                                if ($other.find('option[value="' + newId + '"]').length === 0) {
                                    $other.append(new Option(newName, newId, false, false));
                                }
                            });

                            // Add it to the page's category filter (which uses name as the value).
                            var $filter = $('#category-filter');
                            if ($filter.length && $filter.find('option[value="' + newName + '"]').length === 0) {
                                $filter.append(new Option(newName, newName, false, false));
                            }
                        } else {
                            removeTempCategory($select, tempId);
                            alert((response && response.message) || 'Failed to create category.');
                        }
                    },
                    error: function (xhr) {
                        removeTempCategory($select, tempId);
                        var msg = 'Failed to create category.';
                        if (xhr.responseJSON) {
                            if (xhr.responseJSON.errors) {
                                msg = Object.values(xhr.responseJSON.errors).flat().join('\n');
                            } else if (xhr.responseJSON.message) {
                                msg = xhr.responseJSON.message;
                            }
                        }
                        alert(msg);
                    },
                    complete: function () {
                        window.pendingCategoryCreations = Math.max(0, window.pendingCategoryCreations - 1);
                        if (window.pendingCategoryCreations === 0) {
                            setCategorySubmitButtonsDisabled(false);
                        }
                    }
                });
            });

            function removeTempCategory($select, tempId) {
                var selected = ($select.val() || []).filter(function (v) {
                    return String(v) !== String(tempId);
                });
                $select.find('option[value="' + tempId + '"]').remove();
                $select.val(selected).trigger('change');
            }
            
            // ---------------------------------------------------------------------
            // "＋ Add New …" for Type, Zone and Category in the Add / Edit supplier modals.
            // Shows a small inline strip (input + ✓ / ✕) right under the field.
            // Type / Zone become real options (saved with the supplier); a Category is
            // created on the server through the existing category.create flow above.
            // ---------------------------------------------------------------------
            function supCloseAddNew($scope) {
                $scope.find('.sup-addnew').remove();
            }

            function supOpenAddNew($select, label, onSubmit, onCancel) {
                var $anchor = $select.closest('.sup-select-wrap, .sup-input');
                var $col = $anchor.parent();
                supCloseAddNew($col);

                var $strip = $(
                    '<div class="sup-addnew">' +
                        '<i class="mdi mdi-plus-circle-outline"></i>' +
                        '<input type="text" class="sup-addnew-input" maxlength="100" autocomplete="off">' +
                        '<button type="button" class="sup-addnew-ok" title="Add"><i class="mdi mdi-check"></i></button>' +
                        '<button type="button" class="sup-addnew-x" title="Cancel"><i class="mdi mdi-close"></i></button>' +
                    '</div>'
                );
                $strip.find('input').attr('placeholder', 'New ' + label + ' name…');
                $anchor.after($strip);

                function done(ok) {
                    var name = $.trim($strip.find('input').val());
                    if (ok && name === '') {
                        $strip.find('input').trigger('focus');
                        return;
                    }
                    $strip.remove();
                    if (ok) { onSubmit(name); } else if (onCancel) { onCancel(); }
                }
                $strip.on('click', '.sup-addnew-ok', function () { done(true); });
                $strip.on('click', '.sup-addnew-x', function () { done(false); });
                $strip.on('keydown', 'input', function (ev) {
                    if (ev.key === 'Enter') { ev.preventDefault(); done(true); }
                    else if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); done(false); }
                });
                setTimeout(function () { $strip.find('input').trigger('focus'); }, 30);
            }

            // Type / Zone (plain selects)
            $(document).on('focus mousedown', 'select[data-add-new]', function () {
                var v = $(this).val();
                if (v !== '__add_new__') { $(this).data('prev', v); }
            });
            $(document).on('change', 'select[data-add-new]', function () {
                var $sel = $(this);
                if ($sel.val() !== '__add_new__') { return; }
                var prev = $sel.data('prev') || '';
                var label = $sel.attr('data-add-new');
                supOpenAddNew($sel, label, function (name) {
                    var found = null;
                    $sel.find('option').each(function () {
                        if ($(this).val() !== '__add_new__' && $.trim($(this).val()).toLowerCase() === name.toLowerCase()) {
                            found = $(this).val();
                            return false;
                        }
                    });
                    if (found === null) {
                        found = name;
                        $sel.find('option[value="__add_new__"]').before(new Option(name, name, false, false));
                        // keep the same select in every other open modal in sync
                        $('select[data-add-new="' + label + '"]').not($sel).each(function () {
                            $(this).find('option[value="__add_new__"]').before(new Option(name, name, false, false));
                        });
                    }
                    $sel.val(found).data('prev', found);
                }, function () {
                    $sel.val(prev);
                });
            });

            // Category (Select2 multi-select)
            $(document).on('select2:select', 'select[name="category_id[]"]', function (e) {
                var data = e.params && e.params.data ? e.params.data : null;
                if (!data || data.id !== '__add_new__') { return; }
                var $sel = $(this);
                // Drop the placeholder from the selection straight away and close the list.
                $sel.val(($sel.val() || []).filter(function (v) { return v !== '__add_new__'; })).trigger('change');
                if ($sel.data('select2')) { $sel.select2('close'); }
                supOpenAddNew($sel, 'category', function (name) {
                    var existing = null;
                    $sel.find('option').each(function () {
                        if ($(this).val() !== '__add_new__' && $.trim($(this).text()).toLowerCase() === name.toLowerCase()) {
                            existing = $(this).val();
                            return false;
                        }
                    });
                    if (existing !== null) {
                        $sel.val(($sel.val() || []).concat([String(existing)])).trigger('change');
                        return;
                    }
                    // Hand over to the "create category on the server" handler above.
                    var tempId = '__new__:' + name;
                    $sel.append(new Option(name, tempId, true, true));
                    $sel.trigger('change');
                    $sel.trigger({
                        type: 'select2:select',
                        params: { data: { id: tempId, text: name, newTag: true, newName: name } }
                    });
                });
            });

            // Contact picture: preview / remove
            function supPhotoReset($w) {
                var src = $w.attr('data-initial-src') || '';
                $w.find('.sup-photo-input').val('');
                $w.find('.sup-photo-remove-flag').val('0');
                $w.find('img').attr('src', src).toggleClass('d-none', !src);
                $w.find('.mdi-account-circle-outline').toggleClass('d-none', !!src);
                $w.find('.sup-photo-remove').toggleClass('d-none', !src);
                $w.find('.sup-photo-btn-text').text(src ? 'Change picture' : 'Upload picture');
            }
            $(document).on('change', '.sup-photo-input', function () {
                var $w = $(this).closest('.sup-photo');
                var file = this.files && this.files[0];
                if (!file) { return; }
                if (file.size > 4 * 1024 * 1024) {
                    alert('Please choose a picture smaller than 4 MB.');
                    this.value = '';
                    return;
                }
                var url = URL.createObjectURL(file);
                $w.find('img').attr('src', url).removeClass('d-none');
                $w.find('.mdi-account-circle-outline').addClass('d-none');
                $w.find('.sup-photo-remove').removeClass('d-none');
                $w.find('.sup-photo-remove-flag').val('0');
                $w.find('.sup-photo-btn-text').text('Change picture');
            });
            $(document).on('click', '.sup-photo-remove', function () {
                var $w = $(this).closest('.sup-photo');
                $w.find('.sup-photo-input').val('');
                $w.find('.sup-photo-remove-flag').val('1');
                $w.find('img').attr('src', '').addClass('d-none');
                $w.find('.mdi-account-circle-outline').removeClass('d-none');
                $w.find('.sup-photo-remove').addClass('d-none');
                $w.find('.sup-photo-btn-text').text('Upload picture');
            });
            // Cancelling the modal puts the picture widget back to what is saved
            $(document).on('hidden.bs.modal', '#addSupplierModal, [id^="editSupplierModal"]', function () {
                $(this).find('.sup-photo').each(function () { supPhotoReset($(this)); });
            });

            // Closing / re-opening a modal discards any half-typed "Add New" strip.
            $(document).on('hidden.bs.modal', '#addSupplierModal, [id^="editSupplierModal"]', function () {
                $(this).find('.sup-addnew').remove();
            });

            // Initialize Select2 when edit modal is shown
            $(document).on('shown.bs.modal', '[id^="editSupplierModal"]', function() {
                const modal = $(this);
                // Small delay to ensure DOM is ready and Bootstrap modal animation completes
                setTimeout(function() {
                    // Destroy existing Select2 instances in this modal first
                    modal.find('.select2').each(function() {
                        if ($(this).hasClass('select2-hidden-accessible')) {
                            $(this).select2('destroy');
                        }
                    });
                    // Then initialize fresh
                    initSelect2(modal[0]);
                }, 150);
            });
            
            // Initialize Select2 when add modal is shown
            $('#addSupplierModal').on('shown.bs.modal', function() {
                const modal = $(this);
                // Small delay to ensure DOM is ready and Bootstrap modal animation completes
                setTimeout(function() {
                    // Destroy existing Select2 instances in this modal first
                    modal.find('.select2').each(function() {
                        if ($(this).hasClass('select2-hidden-accessible')) {
                            $(this).select2('destroy');
                        }
                    });
                    // Then initialize fresh
                    initSelect2(modal[0]);
                    
                    // Debug: Check if category select was initialized
                    const categorySelect = modal.find('select[name="category_id[]"]');
                    console.log('Add Modal - Category select found:', categorySelect.length);
                    console.log('Add Modal - Is Select2 initialized:', categorySelect.hasClass('select2-hidden-accessible'));
                    console.log('Add Modal - Options count:', categorySelect.find('option').length);
                }, 150);
            });
            
            // Reset form when add modal is closed
            $('#addSupplierModal').on('hidden.bs.modal', function() {
                const modal = $(this);
                // Destroy Select2 instances before reset
                modal.find('.select2').each(function() {
                    if ($(this).hasClass('select2-hidden-accessible')) {
                        $(this).select2('destroy');
                    }
                });
                // Reset form
                modal.find('form')[0].reset();
            });

            // Handle form submission with validation
            $(document).on('submit', 'form[action="{{ route('supplier.create') }}"]', function(e) {
                const form = $(this);
                const formElement = form[0]; // Get native form element
                
                // Use FormData as the source of truth - this is what will actually be submitted
                const formData = new FormData(formElement);
                const formDataCategories = formData.getAll('category_id[]');
                
                // Filter out empty/null/undefined values
                const finalCategories = formDataCategories.filter(function(val) {
                    return val != null && val !== '' && val !== undefined;
                });
                
                // Debug: Log what we found
                console.log('=== Category Validation Debug ===');
                console.log('FormData categories (raw):', formDataCategories);
                console.log('FormData categories length:', formDataCategories.length);
                console.log('Filtered categories:', finalCategories);
                console.log('Filtered categories length:', finalCategories.length);
                console.log('Will block submission?', finalCategories.length === 0);
                
                // Validate category selection - use FormData as primary check
                // ONLY block if FormData has NO valid categories
                if (finalCategories.length === 0) {
                    console.log('❌ BLOCKING: No categories found in FormData');
                    e.preventDefault();
                    alert('Please select at least one category.');
                    // Try to find and focus the category select
                    const categorySelect = form.find('select[name="category_id[]"]');
                    if (categorySelect.length > 0) {
                        if (categorySelect.hasClass('select2-hidden-accessible')) {
                            categorySelect.select2('open');
                        } else {
                            categorySelect.focus();
                        }
                    }
                    return false;
                } else {
                    console.log('✅ ALLOWING: Categories found in FormData:', finalCategories);
                    // Categories are valid, continue with other validations
                }

                // If a new category is still being created on the server, hold the submit
                // until it finishes and the temporary value has been swapped for a real ID.
                if (window.pendingCategoryCreations && window.pendingCategoryCreations > 0) {
                    e.preventDefault();
                    alert('A new category is still being created. Please wait a moment and try again.');
                    return false;
                }

                // Safety net: never submit unresolved "__new__:..." placeholders.
                var unresolved = finalCategories.filter(function (v) {
                    return String(v).indexOf('__new__:') === 0;
                });
                if (unresolved.length > 0) {
                    e.preventDefault();
                    alert('A new category was not created yet. Please wait a moment and try again.');
                    return false;
                }
                
                // Validate type - use FormData
                const typeValue = formData.get('type');
                console.log('Type value from FormData:', typeValue);
                if (!typeValue || typeValue === '' || typeValue === null) {
                    e.preventDefault();
                    alert('Please select a type.');
                    const typeSelect = form.find('select[name="type"]');
                    if (typeSelect.length > 0) {
                        typeSelect.focus();
                    }
                    return false;
                }
                
                // Validate name - use FormData
                const nameValue = formData.get('name');
                console.log('Name value from FormData:', nameValue);
                if (!nameValue || !nameValue.trim()) {
                    e.preventDefault();
                    alert('Please enter supplier name.');
                    const nameInput = form.find('input[name="name"]');
                    if (nameInput.length > 0) {
                        nameInput.focus();
                    }
                    return false;
                }

                // Validate email (mandatory)
                const emailValue = (formData.get('email') || '').trim();
                if (!emailValue || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailValue)) {
                    e.preventDefault();
                    alert(emailValue ? 'Please enter a valid email address.' : 'Please enter the email address.');
                    const emailInput = form.find('input[name="email"]');
                    if (emailInput.length > 0) {
                        emailInput.focus();
                    }
                    return false;
                }
                
                console.log('✅ All validations passed - submitting form');

                // Bulk-edit handler already took over this submit.
                if (e.isDefaultPrevented()) {
                    return;
                }

                // Save via AJAX (no full page reload of the heavy supplier page),
                // then refresh only the table.
                e.preventDefault();

                const $btn = form.find('button[type="submit"]');
                if ($btn.data('saving')) {
                    return false;
                }
                const origLabel = $btn.html();
                $btn.data('saving', true).prop('disabled', true)
                    .html('<i class="mdi mdi-loading mdi-spin"></i> Saving...');

                $.ajax({
                    url: form.attr('action'),
                    method: 'POST',
                    data: new FormData(form[0]),   // FormData so the contact picture is uploaded too
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    timeout: 60000,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).done(function (response) {
                    if (response && response.success) {
                        const isAdd = form.attr('id') === 'addSupplierForm';
                        const modalEl = form.closest('.modal')[0];
                        if (modalEl) {
                            const inst = bootstrap.Modal.getInstance(modalEl);
                            if (inst) { inst.hide(); }
                        }
                        showSupplierToast(response.message || 'Supplier saved.', 'success');
                        const page = parseInt(new URLSearchParams(window.location.search).get('page'), 10) || 1;
                        setTimeout(function () {
                            loadSuppliers(isAdd ? 1 : page);
                        }, 350);
                    } else {
                        alert((response && response.message) || 'Could not save supplier.');
                    }
                }).fail(function (xhr, status) {
                    let msg = 'Could not save supplier. Please try again.';
                    if (status === 'timeout') {
                        msg = 'Saving timed out. Please check the list and try again.';
                    } else if (xhr.responseJSON) {
                        if (xhr.responseJSON.errors) {
                            msg = Object.values(xhr.responseJSON.errors).flat().join('\n');
                        } else if (xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        }
                    } else if (xhr.status === 419) {
                        msg = 'Session expired. Please refresh the page and try again.';
                    }
                    alert(msg);
                }).always(function () {
                    $btn.data('saving', false).prop('disabled', false).html(origLabel);
                });

                return false;
            });

            function showSupplierToast(message, type) {
                const $t = $('<div class="alert alert-' + (type || 'success') + ' shadow"' +
                    ' style="position:fixed;top:20px;right:20px;z-index:20000;min-width:260px;"></div>').text(message);
                $('body').append($t);
                setTimeout(function () { $t.fadeOut(300, function () { $t.remove(); }); }, 3000);
            }

            function initToolbarFilterSelect2($el, placeholder) {
                if (!$el.length || $el.hasClass('select2-hidden-accessible')) {
                    return $el;
                }
                return $el.select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: placeholder,
                    allowClear: true,
                    minimumResultsForSearch: 0,
                    dropdownParent: $(document.body),
                    dropdownCssClass: 'supplier-filter-dropdown',
                }).on('select2:open', function () {
                    setTimeout(function () {
                        $('.select2-container--open .select2-search__field').last().trigger('focus');
                    }, 80);
                });
            }

            // Initialize Select2 for category / type filters (dropdown on body so it is not clipped)
            initToolbarFilterSelect2($('#category-filter'), $('#category-filter').data('placeholder') || 'Filter by category');
            initToolbarFilterSelect2($('#type-filter'), $('#type-filter').data('placeholder') || 'Filter by type');

            // Column sorting state (server-side; round-tripped through loadSuppliers).
            // Initialised from the request that rendered this page so deep-links / refreshes work.
            // Red-count chips ("No data:" bar above the table) for Ali / 1688 / QQ / Email / WhatsApp / Bank / WeChat:
            // click one to show only suppliers that lack that data (click again to clear; several = all of them).
            var missingActive = new Set(@json($missingActive ?? []));
            function updateMissingBadges() {
                $('.miss-badge').each(function () {
                    $(this).toggleClass('is-active', missingActive.has($(this).attr('data-miss')));
                });
                // keep the Email dropdown in step with the Email chip
                var $ef = $('#email-filter');
                if (missingActive.has('email')) { $ef.val('blank'); }
                else if ($ef.val() === 'blank') { $ef.val(''); }
            }
            updateMissingBadges();
            // Email dropdown: All / Blank / Has email — filters every page of the list
            $(document).on('change', '#email-filter', function () {
                if ($(this).val() === 'blank') { missingActive.add('email'); } else { missingActive.delete('email'); }
                updateMissingBadges();
                loadSuppliers(1);
            });
            var currentSort = {
                key: @json($sortKey ?? ''),
                direction: @json(($direction ?? 'asc') === 'desc' ? 'desc' : 'asc')
            };

            function updateSortIcons() {
                $('#suppliers-table thead th.sortable').each(function () {
                    var $th = $(this);
                    var key = $th.attr('data-sort-key');
                    var $icon = $th.find('.sort-icon i');
                    $th.removeClass('active');
                    if (key && key === currentSort.key) {
                        $th.addClass('active');
                        $icon.attr('class', currentSort.direction === 'desc' ? 'mdi mdi-arrow-down' : 'mdi mdi-arrow-up');
                    } else {
                        $icon.attr('class', 'mdi mdi-unfold-more-horizontal');
                    }
                });
            }
            updateSortIcons();

            // Cycle: unsorted -> asc -> desc -> unsorted (per column)
            $(document).on('click', '.miss-badge', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var key = $(this).attr('data-miss');
                if (missingActive.has(key)) { missingActive.delete(key); } else { missingActive.add(key); }
                updateMissingBadges();
                loadSuppliers(1);
            });

            $(document).on('click', '#suppliers-table thead th.sortable', function (e) {
                var key = $(this).attr('data-sort-key');
                if (!key) return;
                if (currentSort.key === key) {
                    if (currentSort.direction === 'asc') {
                        currentSort.direction = 'desc';
                    } else {
                        currentSort.key = '';
                        currentSort.direction = 'asc';
                    }
                } else {
                    currentSort.key = key;
                    currentSort.direction = 'asc';
                }
                updateSortIcons();
                loadSuppliers(1);
            });

            // Function to load suppliers via AJAX (no page refresh)
            function loadSuppliers(page = 1) {
                // Get values from Select2 properly - ensure we get the actual selected value
                // Get from the underlying select element, not from Select2 instance
                const categorySelect = $('#category-filter');
                const category = categorySelect.val() || '';
                
                const typeSelect = $('#type-filter');
                const type = typeSelect.val() || '';
                
                const search = $('#search-input').val().trim() || '';
                
                // Build query parameters
                const params = new URLSearchParams();
                if (category) params.set('category', category);
                if (type) params.set('type', type);
                if (search) params.set('search', search);
                var missingOther = Array.from(missingActive).filter(function (k) { return k !== 'email'; });
                if (missingOther.length) params.set('missing', missingOther.join(','));
                var emailMode = missingActive.has('email') ? 'blank' : ($('#email-filter').val() === 'filled' ? 'filled' : '');
                if (emailMode) params.set('email_filter', emailMode);
                if (currentSort.key) {
                    params.set('sort', currentSort.key);
                    params.set('direction', currentSort.direction);
                }
                if (spPer && spPer !== '25') params.set('per_page', spPer);
                if (page > 1) params.set('page', page);
                
                // Show loading indicator with smooth fade
                $('#loading-indicator').fadeIn(200);
                $('#suppliers-table tbody').addClass('fade-out');
                // the pager stays visible while loading
                
                // Update URL without page refresh
                const newURL = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
                window.history.pushState({ path: newURL }, '', newURL);
                
                // Make AJAX request
                $.ajax({
                    url: '{{ route("supplier.list") }}',
                    method: 'GET',
                    data: params.toString(),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        if (response.success) {
                            // Get current filter values from URL params (most reliable source)
                            const urlParams = new URLSearchParams(window.location.search);
                            // Decode URL-encoded values (e.g., "Drum+Stool" becomes "Drum Stool")
                            const currentCategory = urlParams.get('category') ? decodeURIComponent(urlParams.get('category').replace(/\+/g, ' ')) : '';
                            const currentType = urlParams.get('type') ? decodeURIComponent(urlParams.get('type').replace(/\+/g, ' ')) : '';
                            const currentSearch = urlParams.get('search') ? decodeURIComponent(urlParams.get('search').replace(/\+/g, ' ')) : '';
                            
                            // First, check if modals are actually in the response HTML
                            const hasEditModals = response.html.indexOf('editSupplierModal') !== -1;
                            const hasViewModals = response.html.indexOf('viewSupplierModal') !== -1;
                            console.log('Response HTML contains edit modals:', hasEditModals);
                            console.log('Response HTML contains view modals:', hasViewModals);
                            
                            // Extract modals from raw HTML string
                            // Since modals are inside <tr> tags (invalid HTML), jQuery strips them
                            // We need to extract them manually from the string
                            const modalsToAppend = [];
                            let cleanHtml = response.html;
                            
                            // Find all modal IDs first
                            const idPattern = /id="(editSupplierModal\d+|viewSupplierModal\d+)"/g;
                            const modalIds = [];
                            let idMatch;
                            const htmlStr = response.html;
                            
                            while ((idMatch = idPattern.exec(htmlStr)) !== null) {
                                if (modalIds.indexOf(idMatch[1]) === -1) {
                                    modalIds.push(idMatch[1]);
                                }
                            }
                            
                            console.log('Found modal IDs in HTML string:', modalIds.length, modalIds);
                            
                            // For each modal ID, extract the complete modal HTML
                            modalIds.forEach(function(modalId) {
                                // Find the position of the modal ID
                                const idPos = htmlStr.indexOf('id="' + modalId + '"');
                                if (idPos === -1) return;
                                
                                // Find the opening <div> tag that contains this ID
                                // Go backwards to find the div with class="modal fade"
                                let divStart = htmlStr.lastIndexOf('<div', idPos);
                                let foundStart = false;
                                
                                // Keep going backwards until we find a div with "modal fade" class
                                while (divStart !== -1 && divStart >= 0) {
                                    const divTag = htmlStr.substring(divStart, htmlStr.indexOf('>', divStart) + 1);
                                    if (divTag.indexOf('modal') !== -1 && divTag.indexOf('fade') !== -1) {
                                        foundStart = true;
                                        break;
                                    }
                                    divStart = htmlStr.lastIndexOf('<div', divStart - 1);
                                }
                                
                                if (!foundStart) return;
                                
                                // Now find the matching closing </div> tags
                                // Count div depth to find the correct closing tag
                                let depth = 0;
                                let pos = divStart;
                                let modalEnd = -1;
                                
                                while (pos < htmlStr.length) {
                                    const openDiv = htmlStr.indexOf('<div', pos);
                                    const closeDiv = htmlStr.indexOf('</div>', pos);
                                    
                                    if (closeDiv === -1) break;
                                    
                                    if (openDiv !== -1 && openDiv < closeDiv) {
                                        depth++;
                                        pos = openDiv + 4;
                                    } else {
                                        depth--;
                                        pos = closeDiv + 6;
                                        if (depth === 0) {
                                            modalEnd = pos;
                                            break;
                                        }
                                    }
                                }
                                
                                if (modalEnd !== -1) {
                                    const modalHtml = htmlStr.substring(divStart, modalEnd);
                                    // Parse with jQuery
                                    const $modal = $(modalHtml.trim());
                                    if ($modal.length > 0 && $modal.attr('id') === modalId) {
                                        modalsToAppend.push($modal);
                                        // Remove from clean HTML
                                        cleanHtml = cleanHtml.replace(modalHtml, '');
                                        console.log('Successfully extracted modal:', modalId);
                                    }
                                }
                            });
                            
                            console.log('Total modals extracted:', modalsToAppend.length);
                            
                            // CRITICAL: Remove data-bs-toggle from buttons BEFORE inserting into DOM
                            // This prevents Bootstrap from auto-initializing when HTML is inserted
                            const cleanTempDiv = $('<div>').html(cleanHtml);
                            cleanTempDiv.find('[data-bs-toggle="modal"][data-bs-target^="#editSupplierModal"], [data-bs-toggle="modal"][data-bs-target^="#viewSupplierModal"]').each(function() {
                                $(this).removeAttr('data-bs-toggle');
                                $(this).addClass('manual-modal-trigger');
                            });
                            
                            // Update table body with rows (modals removed, data-bs-toggle already removed)
                            $('#suppliers-table tbody').removeClass('fade-out').html(cleanTempDiv.html()).addClass('fade-in');
                            if (window.SupplierSelection) { window.SupplierSelection.sync(); }
                            
                            // Store modal IDs from extracted modals (reuse the modalIds array from above)
                            // modalIds already contains the IDs we found, but let's also verify from extracted modals
                            const extractedModalIds = [];
                            modalsToAppend.forEach(function($modal) {
                                const modalId = $modal.attr('id');
                                if (modalId) {
                                    extractedModalIds.push(modalId);
                                    console.log('Modal ID from extracted modal:', modalId);
                                }
                            });
                            
                            // Use the modalIds array that was already populated during extraction
                            
                            // Remove old modals from body (only if not currently shown and not in current set)
                            $('body').find('[id^="editSupplierModal"], [id^="viewSupplierModal"]').each(function() {
                                const modalId = $(this).attr('id');
                                // Only remove if it's not in the current set of modals
                                if (modalIds.indexOf(modalId) === -1 && extractedModalIds.indexOf(modalId) === -1 && !$(this).hasClass('show')) {
                                    // Dispose Bootstrap instance if exists
                                    try {
                                        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                                            const instance = bootstrap.Modal.getInstance(this);
                                            if (instance) {
                                                instance.dispose();
                                            }
                                        }
                                    } catch (e) {
                                        // Ignore errors
                                    }
                                    $(this).remove();
                                }
                            });
                            
                            // Append modals to body
                            modalsToAppend.forEach(function($modal) {
                                const modalId = $modal.attr('id');
                                
                                if (!modalId) {
                                    console.warn('Modal has no ID, skipping');
                                    return;
                                }
                                
                                // Check if modal already exists in body
                                const existingModal = $('body').find('#' + modalId);
                                if (existingModal.length > 0) {
                                    // Remove existing and replace with new one
                                    existingModal.remove();
                                }
                                
                                // Ensure modal has proper structure
                                if ($modal.find('.modal-dialog').length > 0 && $modal.find('.modal-content').length > 0) {
                                    // Ensure required attributes
                                    if (!$modal.attr('tabindex')) {
                                        $modal.attr('tabindex', '-1');
                                    }
                                    if (!$modal.attr('aria-hidden')) {
                                        $modal.attr('aria-hidden', 'true');
                                    }
                                    if (!$modal.attr('role')) {
                                        $modal.attr('role', 'dialog');
                                    }
                                    // Remove any existing Bootstrap instance data
                                    $modal.removeData('bs.modal');
                                    // Append to body
                                    $('body').append($modal);
                                    
                                    // Verify modal was appended
                                    const $verifyModal = $('body').find('#' + modalId);
                                    if ($verifyModal.length === 0) {
                                        console.error('Failed to append modal to body:', modalId);
                                    } else {
                                        console.log('Modal successfully appended to body:', modalId);
                                    }
                                } else {
                                    console.warn('Modal structure incomplete, skipping:', modalId);
                                }
                            });
                            setTimeout(function() {
                                $('#suppliers-table tbody').removeClass('fade-in');
                            }, 300);
                            
                            // Verify all modals are in body and ready (they were already appended above)
                            setTimeout(function() {
                                modalIds.forEach(function(modalId) {
                                    const $modalInBody = $('body').find('#' + modalId);
                                    if ($modalInBody.length === 0) {
                                        console.warn('Modal not found in body after append:', modalId);
                                        // Try to find it anywhere
                                        const $modalAnywhere = $('#' + modalId);
                                        if ($modalAnywhere.length > 0) {
                                            console.log('Modal found elsewhere, moving to body:', modalId);
                                            $modalAnywhere.detach().appendTo('body');
                                        }
                                    }
                                });
                            }, 100);
                            
                            // Update the Tabulator-style pager + "Showing x to y of N"
                            $('.pagination-wrapper').show();
                            renderSupplierPager(response.currentPage || 1, response.lastPage || 1);
                            if (response.currentPage && response.lastPage) {
                                var per = parseInt(response.perPage, 10) || 25;
                                var from = response.filteredCount ? ((response.currentPage - 1) * per + 1) : 0;
                                var to = Math.min(response.filteredCount, response.currentPage * per);
                                $('#supplier-page-info').text('Showing ' + formatNumber(from) + ' to ' + formatNumber(to) + ' of ' + formatNumber(response.filteredCount) + ' suppliers');
                            }

                            if (response.missingCounts) {
                                $('.miss-badge').each(function () {
                                    var k = $(this).attr('data-miss');
                                    if (response.missingCounts[k] !== undefined) { $(this).find('.miss-n').text(response.missingCounts[k]); }
                                });
                            }
                            // Update count badge with smooth transition
                            let countHtml = '<strong>' + formatNumber(response.filteredCount) + '</strong>';
                            if (response.filteredCount != response.totalCount) {
                                countHtml += '<span class="text-white-50" style="font-size: 0.95rem;">/ ' + formatNumber(response.totalCount) + '</span>';
                            }
                            $('#supplier-count').fadeOut(100, function() {
                                $(this).html(countHtml).fadeIn(100);
                            });
                            
                            // Restore Select2 values - Destroy and reinitialize for reliability
                            isRestoringValues = true;
                            
                            // Restore values after DOM is ready (reduced delay for smoother experience)
                            setTimeout(function() {
                                // Restore category filter
                                const categorySelect = $('#category-filter');
                                
                                // Store current value before destroying
                                const categoryValue = currentCategory || null;
                                
                                // Properly destroy and clean up Select2
                                if (categorySelect.hasClass('select2-hidden-accessible')) {
                                    try {
                                        categorySelect.select2('destroy');
                                    } catch(e) {
                                        // If destroy fails, force cleanup
                                        console.log('Select2 destroy had issues, forcing cleanup');
                                    }
                                }
                                
                                // Remove any leftover Select2 containers (safety cleanup)
                                categorySelect.nextAll('.select2-container').remove();
                                categorySelect.siblings('.select2-container').remove();
                                
                                // Remove select2 classes and attributes that might be left behind
                                categorySelect.removeClass('select2-hidden-accessible');
                                categorySelect.removeAttr('data-select2-id');
                                categorySelect.find('option').removeAttr('data-select2-id');
                                
                                // Set the value on the underlying select first
                                if (categoryValue) {
                                    // Check if option exists
                                    let optionExists = false;
                                    categorySelect.find('option').each(function() {
                                        if ($(this).val() === categoryValue) {
                                            optionExists = true;
                                            return false;
                                        }
                                    });
                                    if (optionExists) {
                                        categorySelect.val(categoryValue);
                                    } else {
                                        categorySelect.val(null);
                                    }
                                } else {
                                    categorySelect.val(null);
                                }
                                
                                setTimeout(function() {
                                    initToolbarFilterSelect2(
                                        categorySelect,
                                        categorySelect.data('placeholder') || 'Filter by category'
                                    );
                                }, 30);
                                
                                // Restore type filter
                                const typeSelect = $('#type-filter');
                                
                                // Store current value before destroying
                                const typeValue = currentType || null;
                                
                                // Properly destroy and clean up Select2
                                if (typeSelect.hasClass('select2-hidden-accessible')) {
                                    try {
                                        typeSelect.select2('destroy');
                                    } catch(e) {
                                        // If destroy fails, force cleanup
                                        console.log('Select2 destroy had issues, forcing cleanup');
                                    }
                                }
                                
                                // Remove any leftover Select2 containers (safety cleanup)
                                typeSelect.nextAll('.select2-container').remove();
                                typeSelect.siblings('.select2-container').remove();
                                
                                // Remove select2 classes and attributes that might be left behind
                                typeSelect.removeClass('select2-hidden-accessible');
                                typeSelect.removeAttr('data-select2-id');
                                typeSelect.find('option').removeAttr('data-select2-id');
                                
                                // Set the value on the underlying select first
                                if (typeValue) {
                                    // Check if option exists
                                    let optionExists = false;
                                    typeSelect.find('option').each(function() {
                                        if ($(this).val() === typeValue) {
                                            optionExists = true;
                                            return false;
                                        }
                                    });
                                    if (optionExists) {
                                        typeSelect.val(typeValue);
                                    } else {
                                        typeSelect.val(null);
                                    }
                                } else {
                                    typeSelect.val(null);
                                }
                                
                                setTimeout(function() {
                                    initToolbarFilterSelect2(
                                        typeSelect,
                                        typeSelect.data('placeholder') || 'Filter by type'
                                    );
                                }, 30);
                                
                                // Restore search input value
                                $('#search-input').val(currentSearch);
                                
                                // Re-attach event handlers after reinitialization
                                attachFilterHandlers();
                                
                                // Reset flag after values are restored
                                setTimeout(function() {
                                    isRestoringValues = false;
                                }, 200);
                            }, 150);
                            
                            // Re-initialize Select2 in modals if needed
                            initSelect2();
                            
                            // Re-bind rating modal buttons
                            bindRatingButtons();
                            
                            // Modals are already extracted and moved to body above
                            // No additional action needed - Bootstrap will handle initialization via data attributes
                        }
                    },
                    error: function(xhr) {
                        console.error('Error loading suppliers:', xhr);
                        alert('Error loading suppliers. Please try again.');
                    },
                    complete: function() {
                        $('#loading-indicator').fadeOut(200);
                    }
                });
            }
            
            // Helper function to format numbers
            function formatNumber(num) {
                return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            }
            
            // Flag to prevent infinite loop when restoring Select2 values
            let isRestoringValues = false;
            
            // Function to attach filter event handlers (needed after re-initialization)
            function attachFilterHandlers() {
                // Remove existing handlers to avoid duplicates
                $('#category-filter').off('change.select2-filter select2:select select2:clear');
                $('#type-filter').off('change.select2-filter');
                
                // Apply filters when category changes (including Select2 selection)
                $('#category-filter').on('change.select2-filter', function (e) {
                    // Skip if we're just restoring values after AJAX
                    if (!isRestoringValues) {
                        loadSuppliers(1); // Reset to page 1
                    }
                });

                // Also listen to Select2 select event to ensure it triggers when selecting from search
                $('#category-filter').on('select2:select', function (e) {
                    if (!isRestoringValues) {
                        // Wait a bit to ensure Select2 has finished updating its display
                        setTimeout(function() {
                            loadSuppliers(1); // Reset to page 1
                        }, 50);
                    }
                });

                // Handle clearing the filter
                $('#category-filter').on('select2:clear', function (e) {
                    if (!isRestoringValues) {
                        loadSuppliers(1); // Reset to page 1
                    }
                });

                // Apply filters when type changes
                $('#type-filter').on('change.select2-filter', function (e) {
                    // Skip if we're just restoring values after AJAX
                    if (!isRestoringValues) {
                        loadSuppliers(1); // Reset to page 1
                    }
                });
            }
            
            // Attach handlers initially
            attachFilterHandlers();

            // Apply filters when search input changes (with debounce and Enter key)
            let searchTimer;
            $('#search-input').on('keyup', function (e) {
                if (e.key === 'Enter') {
                    clearTimeout(searchTimer);
                    loadSuppliers(1); // Reset to page 1
                    return;
                }
                
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => {
                    loadSuppliers(1); // Reset to page 1
                }, 800);
            });
            
            // ---- Tabulator-style pager (same look as the Amazon Analytics page) ----
            var SP_SIZES = ['25', '50', '100', '200', '500', '1000', 'all'];
            var spPer = String($('#pagination-wrapper').data('per') || '25');
            function renderSupplierPager(current, last) {
                current = parseInt(current, 10) || 1; last = Math.max(1, parseInt(last, 10) || 1);
                var h = '<label>Page Size</label><select class="sp-size" aria-label="Page Size" title="Page Size">';
                SP_SIZES.forEach(function (v) { h += '<option value="' + v + '"' + (v === spPer ? ' selected' : '') + '>' + (v === 'all' ? 'All' : v) + '</option>'; });
                h += '</select>';
                h += '<button type="button" class="sp-page" data-page="1" title="First Page"' + (current <= 1 ? ' disabled' : '') + '>First</button>';
                h += '<button type="button" class="sp-page" data-page="' + (current - 1) + '" title="Prev Page"' + (current <= 1 ? ' disabled' : '') + '>Prev</button>';
                var start = Math.max(1, Math.min(current - 2, last - 4)), end = Math.min(last, start + 4);
                h += '<span class="sp-pages">';
                for (var i = start; i <= end; i++) {
                    h += '<button type="button" class="sp-page' + (i === current ? ' active' : '') + '" data-page="' + i + '" title="Show Page ' + i + '">' + i + '</button>';
                }
                h += '</span>';
                h += '<button type="button" class="sp-page" data-page="' + (current + 1) + '" title="Next Page"' + (current >= last ? ' disabled' : '') + '>Next</button>';
                h += '<button type="button" class="sp-page" data-page="' + last + '" title="Last Page"' + (current >= last ? ' disabled' : '') + '>Last</button>';
                $('#pagination-wrapper').html(h).attr('data-current', current).attr('data-last', last);
            }
            window.renderSupplierPager = renderSupplierPager;
            window.supplierPerPage = function () { return spPer; };
            renderSupplierPager($('#pagination-wrapper').data('current'), $('#pagination-wrapper').data('last'));
            $(document).on('click', '#pagination-wrapper .sp-page:not([disabled])', function () {
                loadSuppliers(parseInt($(this).attr('data-page'), 10) || 1);
            });
            $(document).on('change', '#pagination-wrapper .sp-size', function () {
                spPer = String($(this).val());
                loadSuppliers(1);
            });

            // Handle pagination clicks via AJAX
            $(document).on('click', '.pagination-wrapper .pagination a', function(e) {
                e.preventDefault();
                const url = $(this).attr('href');
                if (url) {
                    const urlObj = new URL(url);
                    const page = urlObj.searchParams.get('page') || 1;
                    loadSuppliers(page);
                }
            });
        });

        function openWhatsApp(number) {
            const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
            const baseURL = isMobile
                ? 'https://api.whatsapp.com/send?phone='
                : 'https://web.whatsapp.com/send?phone=';
            window.open(baseURL + number, '_blank');
        }

        var RATING_CRITERIA_LABELS = [
            'Product Quality', 'Timely Delivery', 'Document Accuracy', 'Pricing',
            'Packaging & Labeling', 'Item Match (PO)', 'Commercial Terms', 'Responsiveness',
            'Issue Resolution', 'Reliability'
        ];

        function clearRatingModalForm() {
            $('#modal-rating-id').val('');
            RATING_CRITERIA_LABELS.forEach(function (_, i) {
                $('#score_' + i).val('');
            });
            $('#evaluation_date').val(new Date().toISOString().slice(0, 10));
            $('#ratingModalLabel').text('🌟 Rate Supplier Performance');
            $('#rating-submit-btn').html('<i class="mdi mdi-content-save me-1"></i> Submit Rating');
        }

        function fillRatingModalForm(payload) {
            payload = payload || {};
            $('#modal-rating-id').val(payload.id ? String(payload.id) : '');
            $('#evaluation_date').val(payload.evaluation_date || new Date().toISOString().slice(0, 10));
            var criteria = payload.criteria || [];
            RATING_CRITERIA_LABELS.forEach(function (label, i) {
                var row = criteria.find(function (c) { return c && c.label === label; });
                var v = row && row.score !== null && row.score !== undefined && row.score !== '' ? row.score : '';
                $('#score_' + i).val(v);
            });
            if (payload.id) {
                $('#ratingModalLabel').text('✏️ Edit supplier rating');
                $('#rating-submit-btn').html('<i class="mdi mdi-content-save me-1"></i> Update rating');
            } else {
                $('#ratingModalLabel').text('🌟 Rate Supplier Performance');
                $('#rating-submit-btn').html('<i class="mdi mdi-content-save me-1"></i> Submit Rating');
            }
        }

        // Function to bind rating modal buttons (needed after AJAX updates) - Global scope
        function bindRatingButtons() {
            $('.rate-btn').off('click.rating').on('click.rating', function () {
                clearRatingModalForm();
                var supplierId = $(this).data('supplier-id');
                var supplierName = $(this).data('supplier-name');
                var parent = $(this).data('parent');
                var skus = $(this).data('skus');

                $('#modal-supplier-id').val(supplierId);
                $('#modal-parent').val(parent || '');
                $('#modal-supplier-name').val(supplierName);

                var skuSelect = $('#modal-skus');
                if (skuSelect.length) {
                    skuSelect.empty();
                    if (Array.isArray(skus)) {
                        skus.forEach(function (sku) {
                            skuSelect.append(new Option((parent || '') + ' → ' + sku, sku, true, true));
                        });
                    }
                    skuSelect.trigger('change');
                }
            });

            $('.rate-edit-btn').off('click.rating').on('click.rating', function () {
                var supplierId = $(this).data('supplier-id');
                var supplierName = $(this).data('supplier-name');
                var payload = $(this).data('rating-payload');
                if (typeof payload === 'string') {
                    try { payload = JSON.parse(payload); } catch (e) { payload = {}; }
                }
                $('#modal-supplier-id').val(supplierId);
                $('#modal-parent').val('');
                $('#modal-supplier-name').val(supplierName);
                fillRatingModalForm(payload);
            });
        }

        // Initial binding of rating modal buttons when document is ready
        $(document).ready(function() {
            bindRatingButtons();
            
            // Move initial page load modals to body (Bootstrap requirement)
            // Modals should not be inside table structure
            // Also remove data-bs-toggle from initial page load buttons
            setTimeout(function() {
                $('[id^="editSupplierModal"], [id^="viewSupplierModal"]').each(function() {
                    const $modal = $(this);
                    if ($modal.closest('tbody, table').length > 0) {
                        $modal.detach().appendTo('body');
                    }
                });
                
                // Remove data-bs-toggle from initial page load buttons
                $('[data-bs-toggle="modal"][data-bs-target^="#editSupplierModal"], [data-bs-toggle="modal"][data-bs-target^="#viewSupplierModal"]').each(function() {
                    $(this).removeAttr('data-bs-toggle');
                    $(this).addClass('manual-modal-trigger');
                });
            }, 50);
            
            // Handle modal button clicks manually (for buttons without data-bs-toggle)
            // This prevents Bootstrap auto-initialization errors
            $(document).on('click', '.manual-modal-trigger[data-bs-target^="#editSupplierModal"], .manual-modal-trigger[data-bs-target^="#viewSupplierModal"]', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                const targetId = $(this).attr('data-bs-target');
                if (!targetId) return false;
                
                // Extract modal ID from target (e.g., "#editSupplierModal118" -> "editSupplierModal118")
                const modalId = targetId.replace('#', '');
                
                console.log('Looking for modal:', modalId, 'Target:', targetId);
                
                // Find the modal - search in body first (where they should be)
                let $modal = $('body').find('#' + modalId);
                console.log('Modal in body:', $modal.length);
                
                // If not found in body, search everywhere
                if ($modal.length === 0) {
                    $modal = $('#' + modalId);
                    console.log('Modal anywhere:', $modal.length);
                }
                
                // If still not found, try searching in table
                if ($modal.length === 0) {
                    $modal = $('#suppliers-table').find('#' + modalId);
                    console.log('Modal in table:', $modal.length);
                    if ($modal.length > 0) {
                        console.log('Found modal in table, moving to body:', targetId);
                    }
                }
                
                // If still not found, list all modals in body for debugging
                if ($modal.length === 0) {
                    const allModals = $('body').find('[id^="editSupplierModal"], [id^="viewSupplierModal"]');
                    console.warn('Modal not found:', modalId);
                    console.log('All modals in body:', allModals.length);
                    allModals.each(function() {
                        console.log('  - Modal ID:', $(this).attr('id'));
                    });
                    
                    // Wait a bit and try again (might be in process of being appended)
                    setTimeout(function() {
                        $modal = $('body').find('#' + modalId);
                        if ($modal.length === 0) {
                            $modal = $('#' + modalId);
                        }
                        if ($modal.length > 0) {
                            console.log('Modal found after retry, opening:', modalId);
                            // Retry opening modal by calling the handler again
                            const $btn = $('[data-bs-target="' + targetId + '"]').first();
                            if ($btn.length > 0) {
                                $btn.trigger('click');
                            }
                        } else {
                            console.error('Modal still not found after retry:', modalId);
                        }
                    }, 300);
                    return false;
                }
                
                // Ensure modal is in body (not in table)
                if ($modal.closest('tbody, table').length > 0) {
                    $modal.detach().appendTo('body');
                    // Re-query after moving
                    $modal = $(targetId);
                    if ($modal.length === 0) {
                        console.warn('Modal lost after moving:', targetId);
                        return false;
                    }
                }
                
                // Ensure modal has proper structure
                if ($modal.find('.modal-dialog').length === 0 || $modal.find('.modal-content').length === 0) {
                    console.warn('Modal structure incomplete:', targetId);
                    return false;
                }
                
                // Get the modal element
                const modalElement = $modal[0];
                if (!modalElement || !modalElement.parentNode) {
                    console.warn('Modal element not in DOM:', targetId);
                    return false;
                }
                
                // Initialize modal with proper error handling
                try {
                    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                        // Dispose any existing instance
                        const existingInstance = bootstrap.Modal.getInstance(modalElement);
                        if (existingInstance) {
                            try {
                                existingInstance.dispose();
                            } catch (disposeError) {
                                // Ignore dispose errors
                            }
                        }
                        
                        // Verify element is still valid
                        if (!modalElement || !modalElement.parentNode) {
                            console.warn('Modal element invalid before initialization:', targetId);
                            return false;
                        }
                        
                        // Create new instance with explicit options
                        const modalInstance = new bootstrap.Modal(modalElement, {
                            backdrop: true,
                            keyboard: true,
                            focus: true
                        });
                        
                        // Verify element is still valid before showing
                        if (!modalElement || !modalElement.parentNode) {
                            console.warn('Modal element invalid before showing:', targetId);
                            return false;
                        }
                        
                        // Show the modal
                        modalInstance.show();
                    } else {
                        // Fallback to jQuery
                        $modal.modal('show');
                    }
                } catch (error) {
                    console.error('Error initializing modal:', error, targetId, modalElement);
                    return false;
                }
                
                return false;
            });
            
        });

        document.body.style.zoom = '90%';

        /* ── Supplier Bank Details ─────────────────────────────────────── */
        const SUPPLIER_BANK_CAN_EDIT = @json($canEditSupplierBank ?? false);
        const SUPPLIER_BANK_CSRF = '{{ csrf_token() }}';
        let supplierBankEditMode = false;
        let supplierBankAccountsCache = [];
        let supplierBankDefaultName = '';

        const SUPPLIER_BANK_MAX_LEN = 45;
        const SUPPLIER_BANK_PROVINCES = @json(config('supplier_bank.provinces', []));

        function initSupplierBankSelect2($el, placeholder) {
            if (!$el.length || !$.fn.select2) return;
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
            }
            $el.select2({
                dropdownParent: $('#supplierBankModal'),
                width: '100%',
                placeholder: placeholder,
                allowClear: false,
                theme: 'bootstrap-5',
            });
        }

        function initSupplierBankSearchSelects() {
            initSupplierBankSelect2($('#supplierBankSupplierName'), 'Search supplier…');
            initSupplierBankSelect2($('#supplierBankProvince'), 'Search province…');
        }

        function supplierBankEnsureSelectOption($el, value) {
            const val = String(value || '').trim();
            if (!val || !$el.length) return;
            if (!$el.find('option').filter(function () { return $(this).val() === val; }).length) {
                $el.append($('<option>', { value: val, text: val }));
            }
        }

        function supplierBankSetFormEnabled(enabled) {
            $('#supplierBankForm').find('input, select').prop('disabled', !enabled);
            $('#supplierBankFormActions').toggleClass('d-none', !enabled);
            $('#supplierBankForm .supplier-bank-paste-box').toggleClass('is-disabled', !enabled);
            ['#supplierBankSupplierName', '#supplierBankProvince'].forEach(function (sel) {
                const $el = $(sel);
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.prop('disabled', !enabled).trigger('change.select2');
                }
            });
        }

        // ---- Copy helpers (used by the bank modal copy icons) ----
        function supplierCopyText(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            }
            return new Promise(function (resolve, reject) {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                const ok = document.execCommand('copy');
                document.body.removeChild(ta);
                ok ? resolve() : reject(new Error('copy failed'));
            });
        }

        function supplierCopyFlash($btn, ok) {
            const $i = $btn.find('i');
            $i.removeClass('mdi-content-copy mdi-check mdi-close text-success text-danger')
              .addClass(ok ? 'mdi-check text-success' : 'mdi-close text-danger');
            setTimeout(function () {
                $i.removeClass('mdi-check mdi-close text-success text-danger').addClass('mdi-content-copy');
            }, 1200);
        }

        // Copy icon beside each field label in the bank modal (text inputs and dropdowns)
        $(document).on('click', '#supplierBankForm .supplier-bank-copy-btn', function (e) {
            e.preventDefault();
            const $btn = $(this);
            const el = $btn.closest('.supplier-bank-field').find('input, select').filter('[name="' + $btn.data('field') + '"]')[0];
            let text = '';
            if (el) {
                text = el.tagName === 'SELECT'
                    ? ((el.selectedOptions[0] && el.value) ? el.selectedOptions[0].text.trim() : '')
                    : String(el.value || '').trim();
            }
            if (!text) { supplierCopyFlash($btn, false); return; }
            supplierCopyText(text)
                .then(function () { supplierCopyFlash($btn, true); })
                .catch(function () { supplierCopyFlash($btn, false); });
        });

        // ---- Image slots (Add file / Add snippet): preview, paste, copy ----
        function supplierBankSlot(field) {
            return $('#supplierBankForm .supplier-bank-img-slot[data-field="' + field + '"]');
        }

        // url '' hides the preview; otherwise shows it (saved URL or a local object URL)
        function supplierBankSetSlotImage(field, url) {
            const $slot = supplierBankSlot(field);
            if (!$slot.length) return;
            const $prev = $slot.find('.supplier-bank-img-preview');
            if (url) {
                $slot.find('.supplier-bank-img-thumb').attr('src', url);
                $slot.find('.supplier-bank-img-link').attr('href', url);
                $prev.removeClass('d-none').addClass('d-flex');
            } else {
                $slot.find('.supplier-bank-img-thumb').removeAttr('src');
                $slot.find('.supplier-bank-img-link').attr('href', '#');
                $prev.addClass('d-none').removeClass('d-flex');
            }
        }

        $(document).on('change', '#supplierBankForm .supplier-bank-img-input', function () {
            const field = this.name;
            const file = this.files && this.files[0];
            supplierBankSetSlotImage(field, file ? URL.createObjectURL(file) : '');
        });

        $(document).on('paste', '#supplierBankForm .supplier-bank-paste-box', function (e) {
            const $slot = $(this).closest('.supplier-bank-img-slot');
            const input = $slot.find('.supplier-bank-img-input')[0];
            e.preventDefault();
            if (input.disabled) return;
            const items = (e.originalEvent.clipboardData && e.originalEvent.clipboardData.items) || [];
            for (let i = 0; i < items.length; i++) {
                if (items[i].type.indexOf('image') === 0) {
                    const blob = items[i].getAsFile();
                    if (!blob) continue;
                    const ext = blob.type === 'image/jpeg' ? 'jpg' : 'png';
                    const file = new File([blob], 'pasted-snippet-' + Date.now() + '.' + ext, { type: blob.type });
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    input.files = dt.files;
                    supplierBankSetSlotImage($slot.data('field'), URL.createObjectURL(file));
                    return;
                }
            }
            alert('No image found in the clipboard. Copy a screenshot first.');
        });

        // Copy the image itself to the clipboard (re-encoded as PNG, which browsers accept)
        $(document).on('click', '#supplierBankForm .supplier-bank-img-copy', function () {
            const $btn = $(this);
            const src = $btn.closest('.supplier-bank-img-slot').find('.supplier-bank-img-thumb').attr('src');
            if (!src) return;
            if (!navigator.clipboard || !window.ClipboardItem) {
                alert('Copying images needs a secure (https / localhost) page and a supported browser.');
                return;
            }
            const toPng = fetch(src)
                .then(r => r.blob())
                .then(blob => createImageBitmap(blob))
                .then(bmp => new Promise(function (resolve, reject) {
                    const canvas = document.createElement('canvas');
                    canvas.width = bmp.width;
                    canvas.height = bmp.height;
                    canvas.getContext('2d').drawImage(bmp, 0, 0);
                    canvas.toBlob(b => b ? resolve(b) : reject(new Error('encode failed')), 'image/png');
                }));
            navigator.clipboard.write([new ClipboardItem({ 'image/png': toPng })])
                .then(function () {
                    const $i = $btn.find('i');
                    $i.removeClass('mdi-content-copy').addClass('mdi-check text-success');
                    setTimeout(function () { $i.removeClass('mdi-check text-success').addClass('mdi-content-copy'); }, 1500);
                })
                .catch(function () { alert('Could not copy the image.'); });
        });

        // Currency dropdown colour: green = USD, red = Yuan
        function supplierBankColorCurrency() {
            const $sel = $('#supplierBankCurrency');
            const isYuan = $sel.val() === 'RMB';
            $sel.toggleClass('is-yuan', isYuan).toggleClass('is-usd', !isYuan);
            // Add file / Add snippet are only available for Yuan
            $('#supplierBankForm .supplier-bank-img-slot').toggleClass('d-none', !isYuan);
        }
        $(document).on('change', '#supplierBankCurrency', supplierBankColorCurrency);

        // ---- Special characters: typed text inputs allow letters, numbers and spaces only ----
        const SUPPLIER_BANK_TEXT_SELECTOR = '#supplierBankForm input[type="text"]';
        const SUPPLIER_BANK_NO_SPECIAL_RE = /^[\p{L}\p{N}\s]*$/u;

        function supplierBankValidateSpecial(input) {
            const $input = $(input);
            const bad = !SUPPLIER_BANK_NO_SPECIAL_RE.test(input.value || '');
            $input.toggleClass('is-invalid', bad);
            let $msg = $input.siblings('.supplier-bank-special-msg');
            if (bad && !$msg.length) {
                $msg = $('<div class="invalid-feedback supplier-bank-special-msg">Special characters are not allowed.</div>').insertAfter($input);
            }
            $msg.toggle(bad);
            return !bad;
        }

        function supplierBankValidateAllSpecial() {
            let ok = true;
            $(SUPPLIER_BANK_TEXT_SELECTOR).each(function () {
                if (!supplierBankValidateSpecial(this)) ok = false;
            });
            return ok;
        }

        $(document).on('input blur', SUPPLIER_BANK_TEXT_SELECTOR, function () {
            supplierBankValidateSpecial(this);
        });

        function supplierBankClearForm(prefillName) {
            $('#supplierBankAccountId').val('');
            const form = document.getElementById('supplierBankForm');
            form.reset();
            supplierBankSetSlotImage('file_image', '');
            supplierBankSetSlotImage('snippet_image', '');
            supplierBankColorCurrency();
            supplierBankValidateAllSpecial();
            const nameVal = String(prefillName || '').trim();
            supplierBankEnsureSelectOption($('#supplierBankSupplierName'), nameVal);
            $('#supplierBankSupplierName').val(nameVal).trigger('change');
            $('#supplierBankProvince').val('').trigger('change');
            $('#supplierBankFormTitle').text('New bank account');
            $('#supplierBankDeleteBtn').addClass('d-none');
        }

        function supplierBankFillForm(account) {
            $('#supplierBankAccountId').val(account.id || '');
            const form = document.getElementById('supplierBankForm');
            ['company_name','swift','address','address_2','city','country','account_number','acc_type'].forEach(function (f) {
                const el = form.querySelector('[name="' + f + '"]');
                if (el) el.value = account[f] || '';
            });
            supplierBankValidateAllSpecial();
            form.querySelector('[name="currency"]').value = account.currency || 'USD';
            supplierBankColorCurrency();
            ['file_image', 'snippet_image'].forEach(function (f) {
                form.querySelector('[name="' + f + '"]').value = '';
                supplierBankSetSlotImage(f, account[f + '_url'] || '');
            });
            const supplierNameVal = account.supplier_name || '';
            supplierBankEnsureSelectOption($('#supplierBankSupplierName'), supplierNameVal);
            $('#supplierBankSupplierName').val(supplierNameVal).trigger('change');
            const provinceVal = account.province || '';
            supplierBankEnsureSelectOption($('#supplierBankProvince'), provinceVal);
            $('#supplierBankProvince').val(provinceVal).trigger('change');
            $('#supplierBankFormTitle').text(account.id ? ('Edit account #' + account.id) : 'New bank account');
            $('#supplierBankDeleteBtn').toggleClass('d-none', !account.id || !SUPPLIER_BANK_CAN_EDIT);
        }

        function supplierBankRenderList(accounts) {
            supplierBankAccountsCache = accounts || [];
            const $list = $('#supplierBankAccountsList');
            if (!supplierBankAccountsCache.length) {
                $list.html('<div class="alert alert-light border mb-0 py-2 small">No bank accounts yet.</div>');
                return;
            }
            let html = '<div class="list-group mb-0">';
            supplierBankAccountsCache.forEach(function (a) {
                const title = a.nick_name || a.company_name || a.account_number || ('Account #' + a.id);
                const sub = [a.supplier_name, a.swift, a.country].filter(Boolean).join(' · ');
                html += `
                    <button type="button" class="list-group-item list-group-item-action supplier-bank-account-item py-2"
                            data-account-id="${a.id}">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-semibold">${$('<div>').text(title).html()}</div>
                                <small class="text-muted">${$('<div>').text(sub || '—').html()}</small>
                            </div>
                            <i class="mdi mdi-chevron-right"></i>
                        </div>
                    </button>`;
            });
            html += '</div>';
            $list.html(html);
        }

        function supplierBankLoadAccounts(supplierId) {
            $('#supplierBankAccountsList').html('<div class="text-muted small">Loading…</div>');
            return fetch('/supplier/' + supplierId + '/bank-accounts', {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': SUPPLIER_BANK_CSRF }
            })
            .then(r => r.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Failed to load');
                supplierBankRenderList(data.accounts || []);
                return data;
            });
        }

        function supplierBankOpenModal(supplierId, supplierName) {
            supplierBankEditMode = false;
            supplierBankDefaultName = supplierName || '';
            $('#supplierBankSupplierId').val(supplierId);
            $('#supplierBankModalSupplierName').text(supplierName || '—');
            $('#supplierBankAccountsPanel').removeClass('d-none');
            $('#supplierBankHistoryPanel').addClass('d-none');
            $('#supplierBankEditBtn').toggleClass('d-none', !SUPPLIER_BANK_CAN_EDIT);
            $('#supplierBankAddBtn').toggleClass('d-none', !SUPPLIER_BANK_CAN_EDIT);
            $('#supplierBankEditHint').text(SUPPLIER_BANK_CAN_EDIT ? '' : 'View only — edit restricted');
            supplierBankClearForm(supplierBankDefaultName);
            supplierBankSetFormEnabled(false);
            supplierBankLoadAccounts(supplierId).catch(() => {
                $('#supplierBankAccountsList').html('<div class="alert alert-danger mb-0 py-2 small">Failed to load bank accounts.</div>');
            });
            bootstrap.Modal.getOrCreateInstance(document.getElementById('supplierBankModal')).show();
        }

        $('#supplierBankModal').on('shown.bs.modal', function () {
            initSupplierBankSearchSelects();
        });

        $(document).on('click', '.supplier-bank-open-btn', function () {
            supplierBankOpenModal($(this).data('supplier-id'), $(this).data('supplier-name'));
        });

        $('#supplierBankEditBtn').on('click', function () {
            if (!SUPPLIER_BANK_CAN_EDIT) return;
            supplierBankEditMode = true;
            supplierBankSetFormEnabled(true);
            if (!$('#supplierBankAccountId').val()) {
                supplierBankClearForm(supplierBankDefaultName);
                supplierBankSetFormEnabled(true);
            }
        });

        $('#supplierBankAddBtn').on('click', function () {
            if (!SUPPLIER_BANK_CAN_EDIT) return;
            supplierBankEditMode = true;
            supplierBankClearForm(supplierBankDefaultName);
            supplierBankSetFormEnabled(true);
        });

        $('#supplierBankCancelEditBtn').on('click', function () {
            supplierBankEditMode = false;
            supplierBankClearForm(supplierBankDefaultName);
            supplierBankSetFormEnabled(false);
        });

        $(document).on('click', '.supplier-bank-account-item', function () {
            const id = $(this).data('account-id');
            const account = supplierBankAccountsCache.find(a => String(a.id) === String(id));
            if (!account) return;
            supplierBankFillForm(account);
            if (SUPPLIER_BANK_CAN_EDIT && supplierBankEditMode) {
                supplierBankSetFormEnabled(true);
            } else {
                supplierBankSetFormEnabled(false);
            }
        });

        // Footer "Save": saves the account being edited, then closes the modal.
        // When nothing is being edited (view only / history) it just closes.
        let supplierBankCloseAfterSave = false;
        $('#supplierBankSaveCloseBtn').on('click', function () {
            const form = document.getElementById('supplierBankForm');
            const editing = SUPPLIER_BANK_CAN_EDIT && supplierBankEditMode
                && !$('#supplierBankAccountsPanel').hasClass('d-none');
            if (!editing) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('supplierBankModal')).hide();
                return;
            }
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            supplierBankCloseAfterSave = true;
            form.requestSubmit();
        });

        $('#supplierBankForm').on('submit', function (e) {
            e.preventDefault();
            const closeAfterSave = supplierBankCloseAfterSave;
            supplierBankCloseAfterSave = false;
            if (!SUPPLIER_BANK_CAN_EDIT) return;
            const supplierId = $('#supplierBankSupplierId').val();
            const accountId = $('#supplierBankAccountId').val();
            if (!supplierBankValidateAllSpecial()) {
                const first = $(SUPPLIER_BANK_TEXT_SELECTOR).filter('.is-invalid').first();
                first.trigger('focus');
                return;
            }
            const rawData = new FormData(this);
            // Multipart body (images included); text values capped at SUPPLIER_BANK_MAX_LEN chars.
            const formData = new FormData();
            rawData.forEach((v, k) => {
                if (v instanceof File) {
                    // images only apply when Yuan is selected
                    if (v.size > 0 && rawData.get('currency') === 'RMB') formData.append(k, v);
                } else if (['currency', 'supplier_name', 'province', 'country', 'acc_type'].includes(k)) {
                    formData.append(k, String(v));
                } else {
                    formData.append(k, String(v).slice(0, SUPPLIER_BANK_MAX_LEN));
                }
            });
            if (!SUPPLIER_BANK_PROVINCES.includes(String(formData.get('province') || '').trim())) {
                alert('Please select a valid province.');
                $('#supplierBankProvince').select2('open');
                return;
            }

            const url = accountId
                ? '/supplier/' + supplierId + '/bank-accounts/' + accountId
                : '/supplier/' + supplierId + '/bank-accounts';
            if (accountId) formData.append('_method', 'PUT');

            fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': SUPPLIER_BANK_CSRF
                },
                body: formData
            })
            .then(r => r.json().then(j => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (!ok || !j.success) {
                    alert(j.message || (j.errors ? JSON.stringify(j.errors) : 'Save failed'));
                    return;
                }
                supplierBankEditMode = false;
                supplierBankSetFormEnabled(false);
                supplierBankLoadAccounts(supplierId).then(() => {
                    if (j.account) supplierBankFillForm(j.account);
                });
                if (closeAfterSave) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('supplierBankModal')).hide();
                }
                // Refresh table badge count
                if (typeof loadSuppliers === 'function') {
                    const page = new URLSearchParams(window.location.search).get('page') || 1;
                    loadSuppliers(page);
                }
            })
            .catch(() => alert('Save failed'));
        });

        $('#supplierBankDeleteBtn').on('click', function () {
            if (!SUPPLIER_BANK_CAN_EDIT) return;
            const supplierId = $('#supplierBankSupplierId').val();
            const accountId = $('#supplierBankAccountId').val();
            if (!accountId || !confirm('Delete this bank account?')) return;
            fetch('/supplier/' + supplierId + '/bank-accounts/' + accountId, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': SUPPLIER_BANK_CSRF }
            })
            .then(r => r.json())
            .then(j => {
                if (!j.success) {
                    alert(j.message || 'Delete failed');
                    return;
                }
                supplierBankClearForm(supplierBankDefaultName);
                supplierBankSetFormEnabled(false);
                supplierBankEditMode = false;
                supplierBankLoadAccounts(supplierId);
                if (typeof loadSuppliers === 'function') {
                    const page = new URLSearchParams(window.location.search).get('page') || 1;
                    loadSuppliers(page);
                }
            })
            .catch(() => alert('Delete failed'));
        });

        $('#supplierBankHistoryBtn').on('click', function () {
            const supplierId = $('#supplierBankSupplierId').val();
            $('#supplierBankAccountsPanel').addClass('d-none');
            $('#supplierBankHistoryPanel').removeClass('d-none');
            $('#supplierBankHistoryBody').html('<div class="text-muted small">Loading…</div>');
            fetch('/supplier/' + supplierId + '/bank-history', {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': SUPPLIER_BANK_CSRF }
            })
            .then(r => r.json())
            .then(data => {
                if (!data.success || !data.history || !data.history.length) {
                    $('#supplierBankHistoryBody').html('<div class="alert alert-info mb-0 py-2 small">No history yet.</div>');
                    return;
                }
                let html = '<table class="table table-sm table-bordered table-striped mb-0"><thead class="table-light"><tr><th>Date</th><th>User</th><th>Action</th><th>Changes</th></tr></thead><tbody>';
                data.history.forEach(function (h) {
                    let changeText = '';
                    if (h.action === 'created' && h.changes && h.changes.new) {
                        changeText = Object.keys(h.changes.new).filter(k => h.changes.new[k]).map(k => k + ': ' + h.changes.new[k]).join('; ');
                    } else if (h.action === 'deleted' && h.changes && h.changes.old) {
                        changeText = 'Deleted ' + (h.changes.old.account_number || h.changes.old.nick_name || 'account');
                    } else if (h.changes) {
                        changeText = Object.keys(h.changes).map(k => {
                            const c = h.changes[k];
                            if (!c || typeof c !== 'object' || !('old' in c || 'new' in c)) return '';
                            return k + ': ' + (c.old || 'empty') + ' → ' + (c.new || 'empty');
                        }).filter(Boolean).join('; ');
                    }
                    html += `<tr>
                        <td class="fw-semibold text-nowrap">${$('<div>').text(h.date_label || '').html()}</td>
                        <td>${$('<div>').text(h.user_name || 'Unknown').html()}</td>
                        <td>${$('<div>').text(h.action || '').html()}</td>
                        <td class="small" style="word-break:break-word;">${$('<div>').text(changeText || '—').html()}</td>
                    </tr>`;
                });
                html += '</tbody></table>';
                $('#supplierBankHistoryBody').html(html);
            })
            .catch(() => {
                $('#supplierBankHistoryBody').html('<div class="alert alert-danger mb-0 py-2 small">Failed to load history.</div>');
            });
        });

        $('#supplierBankBackFromHistoryBtn').on('click', function () {
            $('#supplierBankHistoryPanel').addClass('d-none');
            $('#supplierBankAccountsPanel').removeClass('d-none');
        });

    </script>

    {{-- WhatsApp number fields always start with "+" and hold digits only --}}
    <script>
    (function () {
        function plusDigits(v) {
            var d = String(v || '').replace(/\D/g, '');
            return d ? '+' + d : '';
        }
        document.addEventListener('focusin', function (e) {
            var el = e.target;
            if (el.matches && el.matches('input[data-plus-prefix]') && !el.value) el.value = '+';
        });
        document.addEventListener('input', function (e) {
            var el = e.target;
            if (el.matches && el.matches('input[data-plus-prefix]')) el.value = plusDigits(el.value) || '+';
        });
        document.addEventListener('focusout', function (e) {
            var el = e.target;
            if (el.matches && el.matches('input[data-plus-prefix]') && el.value === '+') el.value = '';
            // WeChat ID that is a phone number gets the +86 prefix; text handles are left alone
            if (el.matches && el.matches('input[data-cn-prefix]')) {
                var v = el.value.trim();
                if (v && /^\+?[\d\s\-().]+$/.test(v)) {
                    var d = v.replace(/\D/g, '');
                    if (d) {
                        if (v.charAt(0) !== '+' && !(d.indexOf('86') === 0 && d.length >= 12)) d = '86' + d.replace(/^0+/, '');
                        el.value = '+' + d;
                    }
                }
            }
        });
    })();
    </script>

    {{-- Draft emails (saved subject + message templates for suppliers) --}}
    <script>
    (function () {
        const urls = {
            list: @json(route('supplier.drafts')),
            save: @json(route('supplier.drafts.save')),
            del: @json(route('supplier.drafts.delete')),
            send: @json(route('supplier.drafts.send')),
            link: @json(route('supplier.forms.link')),
            attach: @json(route('supplier.drafts.form')),
            suppliers: @json(route('supplier.list.json')),
        };
        const csrf = @json(csrf_token());
        const senderName = @json(trim((string) (auth()->user()->name ?? '')) ?: '5Core Purchase');

        const modalEl = document.getElementById('supplierDraftsModal');
        const errEl = document.getElementById('sdmError');
        const listEl = document.getElementById('sdmList');
        const formEl = document.getElementById('sdmForm');
        const supplierSel = document.getElementById('sdmSupplier');
        let rows = [];
        const expanded = new Set(); // ids of drafts whose full text is shown
        let suppliers = [];
        let suppliersLoaded = false;
        let senders = [];
        let defaultSender = '';
        const bulkEl = document.getElementById('sdmBulk');
        const resultEl = document.getElementById('sdmResult');
        const senderSel = document.getElementById('sdmSender');
        const attachByDraft = new Map(); // draft id -> form key attached to that draft (saved on the server)
        const attachFlash = new Map();   // draft id -> 'saved' | 'saving' | 'error' (small status next to the dropdown)
        let formsList = [];
        const attachKey = d => attachByDraft.get(d.id) || '';
        const formTitle = k => { const f = formsList.find(x => x.key === k); return f ? f.title + ' · ' + f.zh : ''; };
        const LINK_PREVIEW = '🔗 [personal form link]';
        const editing = new Map(); // draft id -> { subject, body } while it is being edited inline

        // Supplier a single-recipient action (Email / Copy) is for: the one ticked row, else "Fill in for"
        function targetSupplierId() {
            const ids = selectedIds();
            if (ids.length === 1) return ids[0];
            const s = currentSupplier();
            return s ? Number(s.id) : 0;
        }
        const FORM_INTRO = '\n\nPlease fill in this form (it can be submitted only once):\n';
        // Subject + body with placeholders filled in; creates the supplier's personal form link when a form is attached.
        async function compose(d, supplierObj) {
            const subject = fill(d.subject, supplierObj);
            let body = fill(d.body, supplierObj);
            const formKey = attachKey(d);
            if (!formKey) return { subject: subject, body: body.replace(/\{form_link\}/g, '') };
            // personal link for this supplier; with nobody picked a general one-time link is made
            const sid = supplierObj ? Number(supplierObj.id) : targetSupplierId();
            const j = await api(urls.link, 'POST', { supplier_id: sid || null, form_key: formKey });
            body = /\{form_link\}/.test(body) ? body.replace(/\{form_link\}/g, j.url) : body.replace(/\s+$/, '') + FORM_INTRO + j.url;
            return { subject: subject, body: body };
        }

        // Suppliers ticked in the main table (checkbox column)
        function selectedIds() {
            return (window.SupplierSelection ? window.SupplierSelection.ids() : []).map(Number).filter(Boolean);
        }
        function isBulk() { return selectedIds().length >= 2; }
        function refreshBulk() {
            const n = selectedIds().length;
            const bulk = n >= 2;
            bulkEl.classList.toggle('d-none', !bulk);
            document.getElementById('sdmBulkCount').textContent = n;
            document.getElementById('sdmHelp').classList.toggle('d-none', bulk);
            supplierSel.disabled = bulk;
            if (bulk) supplierSel.value = '';
        }

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        function showErr(msg) {
            errEl.textContent = msg || '';
            errEl.classList.toggle('d-none', !msg);
        }
        async function api(url, method, body) {
            const opts = { method: method || 'GET', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf } };
            if (body !== undefined) {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(body);
            }
            const res = await fetch(url, opts);
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.success === false) {
                let msg = json.message || 'Request failed.';
                if (json.errors) msg = Object.values(json.errors).flat().join(' ');
                throw new Error(msg);
            }
            return json;
        }

        // Replace {placeholders} using the supplier chosen in the dropdown (left as-is when none is chosen).
        function currentSupplier() {
            return suppliers.find(s => String(s.id) === supplierSel.value) || null;
        }
        function fill(text, supplierOverride) {
            const s = supplierOverride || currentSupplier();
            const map = {
                supplier: s ? (s.name || '') : null,
                company: s ? (s.company || s.name || '') : null,
                email: s ? (s.email || '') : null,
                sender: senderName,
            };
            return String(text || '').replace(/\{(supplier|company|email|sender)\}/g, function (m, k) {
                return map[k] === null || map[k] === undefined ? m : map[k];
            });
        }

        function render() {
            if (!rows.length) {
                listEl.innerHTML = '<div class="list-group-item text-muted">No drafts yet.</div>';
                return;
            }
            const bulk = isBulk();
            listEl.innerHTML = rows.map(function (d) {
                const open = expanded.has(d.id);
                const fk = attachKey(d);
                const previewBody = (function () {
                    let b = fill(d.body);
                    if (!fk) return b;
                    return /\{form_link\}/.test(b) ? b.replace(/\{form_link\}/g, LINK_PREVIEW) : b.replace(/\s+$/, '') + FORM_INTRO + LINK_PREVIEW;
                })();
                const attachRow =
                    '<div class="d-flex flex-wrap align-items-center gap-2 mt-2 sdm-attach-row">' +
                        '<span class="small fw-semibold text-nowrap"><i class="mdi mdi-paperclip"></i> Attach form:</span>' +
                        '<select class="form-select form-select-sm sdm-attach" data-id="' + d.id + '" style="max-width:300px" title="The supplier gets a personal link and can fill the form only once">' +
                            '<option value="">— No form —</option>' +
                            formsList.map(f => '<option value="' + esc(f.key) + '"' + (f.key === fk ? ' selected' : '') + '>' + esc(f.title) + ' · ' + esc(f.zh) + '</option>').join('') +
                        '</select>' +
                        (attachFlash.get(d.id) === 'saving' ? '<span class="small text-muted"><span class="spinner-border spinner-border-sm"></span> Saving…</span>'
                            : attachFlash.get(d.id) === 'saved' ? '<span class="badge bg-success"><i class="mdi mdi-check"></i> Saved</span>'
                            : attachFlash.get(d.id) === 'error' ? '<span class="badge bg-danger">Not saved</span>'
                            : '') +
                        (fk ? '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="mdi mdi-link-variant"></i> one-time link will be added</span>' : '') +
                    '</div>';
                return '<div class="list-group-item" data-id="' + d.id + '">' +
                    '<div class="d-flex align-items-start gap-2">' +
                    '<div class="flex-grow-1" style="min-width:0">' +
                    '<div class="fw-semibold">' + esc(fill(d.subject)) + (d.builtin ? ' <span class="badge bg-secondary">Default</span>' : '') + '</div>' +
                    (open && editing.has(d.id)
                        ? '<div class="mt-1">' +
                            '<input type="text" class="form-control form-control-sm mb-1 sdm-ed-subject" data-id="' + d.id + '" maxlength="255" placeholder="Subject" value="' + esc(editing.get(d.id).subject) + '">' +
                            '<textarea class="form-control form-control-sm sdm-ed-body" data-id="' + d.id + '" rows="10" maxlength="10000" placeholder="Email message">' + esc(editing.get(d.id).body) + '</textarea>' +
                            '<div class="small text-muted mt-1">' + (d.builtin ? '<b>Save</b> replaces this default with your own editable version. ' : '') +
                                'Placeholders: <code>{supplier}</code> <code>{company}</code> <code>{email}</code> <code>{sender}</code> <code>{form_link}</code></div>' +
                            '<div class="d-flex gap-1 mt-1">' +
                                '<button type="button" class="btn btn-sm btn-success sdm-save-inline" data-id="' + d.id + '"><i class="mdi mdi-content-save-outline"></i> Save</button>' +
                                '<button type="button" class="btn btn-sm btn-light sdm-cancel-inline" data-id="' + d.id + '">Cancel</button>' +
                            '</div></div>'
                        : open
                        ? '<div class="small border rounded bg-light p-2 mt-1" style="white-space:pre-wrap;">' + esc(previewBody) + '</div>' +
                            '<div class="mt-1"><button type="button" class="btn btn-sm btn-outline-secondary sdm-edit-inline" data-id="' + d.id + '"><i class="mdi mdi-pencil"></i> Edit</button></div>'
                        : '<div class="small text-muted" style="white-space:pre-wrap;max-height:4.5em;overflow:hidden;">' + esc(previewBody) + '</div>') +
                    attachRow +
                    '</div>' +
                    '<div class="sdm-actions">' +
                    '<button type="button" class="sdm-act sdm-act-view' + (open ? ' is-on' : '') + ' sdm-view" data-id="' + d.id + '" title="' + (open ? 'Hide full draft' : 'View full draft') + '">' +
                        '<i class="mdi ' + (open ? 'mdi-eye-off-outline' : 'mdi-eye-outline') + '"></i><span>View</span></button>' +
                    (bulk
                        ? '<button type="button" class="sdm-act sdm-act-send is-on sdm-mail" data-id="' + d.id + '" title="Send a separate email to each of the ' + selectedIds().length + ' selected suppliers"><i class="mdi mdi-send"></i><span>Send to ' + selectedIds().length + '</span></button>'
                        : '<button type="button" class="sdm-act sdm-act-send sdm-mail" data-id="' + d.id + '" title="Send this email to the supplier"><i class="mdi mdi-send"></i><span>Send</span></button>') +
                    '<button type="button" class="sdm-act sdm-act-copy sdm-copy" data-id="' + d.id + '" title="Copy subject and message"><i class="mdi mdi-content-copy"></i><span>Copy</span></button>' +
                    '<button type="button" class="sdm-ico sdm-ico-edit sdm-edit" data-id="' + d.id + '" title="' + (d.builtin ? 'Edit (saves your own version in place of this default)' : 'Edit') + '"><i class="mdi mdi-pencil"></i></button>' +
                    '<button type="button" class="sdm-ico sdm-ico-del sdm-del" data-id="' + d.id + '" title="' + (d.builtin ? 'Delete (removes this default from this page)' : 'Delete') + '"><i class="mdi mdi-delete"></i></button>' +
                    '</div>' +
                    '</div></div>';
            }).join('');
        }
        function apply(j) {
            rows = j.drafts || [];
            // the attached form of every draft is stored on the server
            attachByDraft.clear();
            rows.forEach(function (d) { if (d.form_key) attachByDraft.set(d.id, d.form_key); });
            if (j.senders) {
                senders = j.senders;
                defaultSender = j.default_sender || '';
                const keep = senderSel.value;
                senderSel.innerHTML = senders.map(x => '<option value="' + esc(x.key) + '">' + esc(x.email) + '</option>').join('');
                senderSel.value = keep && senders.some(x => x.key === keep) ? keep : (defaultSender || (senders[0] ? senders[0].key : ''));
            }
            if (j.forms) {
                formsList = j.forms;
            }
            if (j.placeholders) document.getElementById('sdmPlaceholders').innerHTML = j.placeholders.map(p => '<code>{' + p + '}</code>').join(' ');
            render();
        }
        let replaceDefaultId = null;   // when editing a built-in default: its id (it is replaced by the saved copy)
        let replaceFormKey = null;
        function openForm(d) {
            replaceDefaultId = d && d.builtin ? d.id : null;
            replaceFormKey = d && d.builtin ? (attachKey(d) || null) : null;
            document.getElementById('sdmId').value = d && !d.builtin ? d.id : '';
            document.getElementById('sdmSubject').value = d ? d.subject : '';
            document.getElementById('sdmBody').value = d ? d.body : '';
            formEl.classList.remove('d-none');
            document.getElementById('sdmSubject').focus();
        }
        async function loadSuppliers() {
            if (suppliersLoaded) return;
            try {
                const j = await api(urls.suppliers);
                suppliers = j.suppliers || [];
                suppliersLoaded = true;
                supplierSel.innerHTML = '<option value="">— Select a supplier —</option>' +
                    suppliers.map(s => '<option value="' + s.id + '">' + esc(s.name) + '</option>').join('');
            } catch (err) { /* placeholders just stay unfilled */ }
        }
        async function open() {
            showErr('');
            resultEl.classList.add('d-none');
            refreshBulk();
            formEl.classList.add('d-none');
            listEl.innerHTML = '<div class="list-group-item text-muted">Loading…</div>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            loadSuppliers().then(function () {
                const ids = selectedIds();
                if (ids.length === 1 && Array.from(supplierSel.options).some(o => o.value === String(ids[0]))) {
                    supplierSel.value = String(ids[0]);
                    render();
                }
            });
            try { apply(await api(urls.list)); } catch (err) { showErr(err.message); listEl.innerHTML = ''; }
        }

        document.getElementById('supplier-drafts-btn').addEventListener('click', open);
        supplierSel.addEventListener('change', render);
        document.getElementById('sdmAddToggle').addEventListener('click', function () { openForm(null); });
        document.getElementById('sdmCancel').addEventListener('click', function () { formEl.classList.add('d-none'); });
        document.getElementById('sdmSave').addEventListener('click', async function () {
            showErr('');
            const subject = document.getElementById('sdmSubject').value.trim();
            const body = document.getElementById('sdmBody').value;
            if (!subject || !body.trim()) { showErr('Enter the subject name and the email.'); return; }
            try {
                apply(await api(urls.save, 'POST', { id: document.getElementById('sdmId').value || null, subject: subject, body: body, replace_default: replaceDefaultId, form_key: replaceFormKey }));
                replaceDefaultId = null; replaceFormKey = null;
                formEl.classList.add('d-none');
            } catch (err) { showErr(err.message); }
        });
        listEl.addEventListener('input', function (e) {
            const sub = e.target.closest('.sdm-ed-subject');
            const body = e.target.closest('.sdm-ed-body');
            const el = sub || body;
            if (!el) return;
            const ed = editing.get(Number(el.dataset.id));
            if (ed) ed[sub ? 'subject' : 'body'] = el.value;
        });
        listEl.addEventListener('change', function (e) {
            const sel = e.target.closest('.sdm-attach');
            if (!sel) return;
            const id = Number(sel.dataset.id);
            if (sel.value) attachByDraft.set(id, sel.value); else attachByDraft.delete(id);
            attachFlash.set(id, 'saving');
            render();
            showErr('');
            // save the choice so it is still attached next time
            api(urls.attach, 'POST', { draft_id: id, form_key: sel.value || null }).then(function () {
                attachFlash.set(id, 'saved');
            }).catch(function (err) {
                attachFlash.set(id, 'error');
                showErr(err.message);
            }).then(function () {
                render();
                setTimeout(function () { attachFlash.delete(id); render(); }, 2200);
            });
        });
        listEl.addEventListener('click', async function (e) {
            const find = btn => rows.find(d => d.id === Number(btn.dataset.id));
            const edit = e.target.closest('.sdm-edit');
            if (edit) { openForm(find(edit)); return; }
            const editInline = e.target.closest('.sdm-edit-inline');
            if (editInline) {
                const d = find(editInline);
                editing.set(d.id, { subject: d.subject, body: d.body });
                render();
                return;
            }
            const cancelInline = e.target.closest('.sdm-cancel-inline');
            if (cancelInline) { editing.delete(Number(cancelInline.dataset.id)); render(); return; }
            const saveInline = e.target.closest('.sdm-save-inline');
            if (saveInline) {
                const id = Number(saveInline.dataset.id);
                const d = rows.find(x => x.id === id);
                const ed = editing.get(id);
                const subject = (ed.subject || '').trim();
                if (!subject || !(ed.body || '').trim()) { showErr('Enter the subject name and the email.'); return; }
                showErr('');
                saveInline.disabled = true;
                try {
                    // defaults are read-only, so saving one stores a new editable draft
                    apply(await api(urls.save, 'POST', { id: d.builtin ? null : id, subject: subject, body: ed.body, form_key: attachKey(d) || null, replace_default: d.builtin ? id : null }));
                    editing.delete(id);
                    expanded.delete(id);
                    render();
                } catch (err) { showErr(err.message); saveInline.disabled = false; }
                return;
            }
            const view = e.target.closest('.sdm-view');
            if (view) {
                const id = Number(view.dataset.id);
                if (expanded.has(id)) expanded.delete(id); else expanded.add(id);
                render();
                return;
            }
            const mail = e.target.closest('.sdm-mail');
            if (mail) {
                const d = find(mail);
                const bulk = isBulk();
                const ids = bulk ? selectedIds() : [targetSupplierId()].filter(Boolean);
                if (!ids.length) { showErr('Tick a supplier in the table first.'); return; }
                const from = senderSel.options[senderSel.selectedIndex] ? senderSel.options[senderSel.selectedIndex].textContent : '';
                const formName = attachKey(d) ? formTitle(attachKey(d)) : '';
                const who = bulk ? ids.length + ' separate emails (one per selected supplier)'
                    : 'an email to ' + ((suppliers.find(x => Number(x.id) === ids[0]) || {}).name || 'the supplier');
                if (!confirm('Send "' + d.subject.replace(/\{[a-z_]+\}/g, '…') + '" as ' + who +
                    (from ? ' from ' + from : '') + (formName ? '\nwith a personal one-time form link: ' + formName : '') + '?')) return;
                showErr('');
                resultEl.classList.add('d-none');
                const orig = mail.innerHTML;
                mail.disabled = true;
                mail.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sending…';
                try {
                    // No limit on how many suppliers: they are sent in batches of 25 (no timeouts), with progress shown.
                    const j = { sent: 0, failed: 0, results: [], from: '' };
                    const BATCH = 25;
                    for (let i = 0; i < ids.length; i += BATCH) {
                        if (ids.length > BATCH) {
                            mail.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sending ' + Math.min(i + BATCH, ids.length) + ' / ' + ids.length + '…';
                        }
                        const part = await api(urls.send, 'POST', { draft_id: d.id, supplier_ids: ids.slice(i, i + BATCH), sender: senderSel.value, form_key: attachKey(d) || null });
                        j.sent += part.sent || 0;
                        j.failed += part.failed || 0;
                        j.results = j.results.concat(part.results || []);
                        j.from = part.from || j.from;
                    }
                    const lines = (j.results || []).map(r =>
                        '<li class="' + (r.ok ? 'text-success' : 'text-danger') + '"><i class="mdi ' + (r.ok ? 'mdi-check-circle' : 'mdi-alert-circle') + '"></i> <b>' + esc(r.supplier) + '</b>' +
                        (r.email ? ' — ' + esc(r.email) : '') + (r.ok ? '' : ' — ' + esc(r.message || 'failed')) + '</li>').join('');
                    resultEl.className = 'alert ' + (j.failed ? 'alert-warning' : 'alert-success') + ' py-2 mb-2';
                    resultEl.innerHTML = '<div class="fw-semibold mb-1">Sent ' + j.sent + ' email' + (j.sent === 1 ? '' : 's') + (j.failed ? ', ' + j.failed + ' failed' : '') +
                        ' (from ' + esc(j.from) + ')</div><ul class="list-unstyled mb-0 small">' + lines + '</ul>';
                    resultEl.scrollIntoView({ block: 'nearest' });
                } catch (err) { showErr(err.message); }
                finally { mail.disabled = false; mail.innerHTML = orig; }
                return;
            }
            const copy = e.target.closest('.sdm-copy');
            if (copy) {
                const d = find(copy);
                try {
                    let text;
                    if (isBulk() && attachKey(d)) {
                        // several suppliers ticked: one block per supplier, each with its own form link
                        const blocks = [];
                        for (const id of selectedIds()) {
                            const sup = suppliers.find(x => Number(x.id) === id);
                            if (!sup) continue;
                            const c = await compose(d, sup);
                            blocks.push('===== ' + sup.name + (sup.email ? ' <' + sup.email + '>' : '') + ' =====\nSubject: ' + c.subject + '\n\n' + c.body);
                        }
                        text = blocks.join('\n\n\n');
                    } else {
                        const c = await compose(d);
                        text = 'Subject: ' + c.subject + '\n\n' + c.body;
                    }
                    await navigator.clipboard.writeText(text);
                    copy.innerHTML = '<i class="mdi mdi-check"></i> Copied';
                    setTimeout(render, 1200);
                } catch (err) { showErr(err.message || 'Could not copy to the clipboard.'); }
                return;
            }
            const del = e.target.closest('.sdm-del');
            if (!del) return;
            const delDraft = find(del);
            if (!confirm(delDraft && delDraft.builtin ? 'Remove this default draft from this page?' : 'Delete this draft email?')) return;
            showErr('');
            try { apply(await api(urls.del, 'POST', { id: Number(del.dataset.id) })); }
            catch (err) { showErr(err.message); }
        });
    })();
    </script>


    {{-- Form links: copy the link of any supplier form --}}
    @php
        $supplierFormLinkList = [];
        foreach (\App\Support\SupplierForms::all() as $formKey => $formDef) {
            $supplierFormLinkList[] = [
                'key' => $formKey,
                'title' => $formDef['title'],
                'zh' => $formDef['zh'],
                'intro' => $formDef['intro'] ?? '',
            ];
        }
    @endphp
    <script>
    (function () {
        const FORMS = @json($supplierFormLinkList);
        const urls = { link: @json(route('supplier.forms.link')), suppliers: @json(route('supplier.list.json')), preview: @json(route('supplier.forms.preview')) };
        const csrf = @json(csrf_token());
        const modalEl = document.getElementById('supplierFormLinksModal');
        const listEl = document.getElementById('sflList');
        const errEl = document.getElementById('sflError');
        const supSel = document.getElementById('sflSupplier');
        let suppliers = [];
        let loaded = false;
        const made = {}; // form key -> text of the last generated link(s)

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        function showErr(m) { errEl.textContent = m || ''; errEl.classList.toggle('d-none', !m); }
        function ticked() {
            return (window.SupplierSelection ? window.SupplierSelection.ids() : []).map(Number).filter(Boolean);
        }
        function nameOf(id) { const s = suppliers.find(x => Number(x.id) === Number(id)); return s ? s.name : ('#' + id); }
        async function copyText(text) {
            try {
                await navigator.clipboard.writeText(text);
            } catch (e) {
                const ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                const ok = document.execCommand('copy');
                document.body.removeChild(ta);
                if (!ok) throw new Error('Could not copy to the clipboard.');
            }
        }
        function render() {
            listEl.innerHTML = FORMS.map(function (f) {
                const text = made[f.key];
                return '<div class="list-group-item" data-key="' + esc(f.key) + '">' +
                    '<div class="d-flex align-items-start gap-2">' +
                        '<div class="flex-grow-1" style="min-width:0">' +
                            '<div class="fw-semibold">' + esc(f.title) + ' <span class="text-muted fw-normal">· ' + esc(f.zh) + '</span></div>' +
                            '<div class="small text-muted">' + esc(f.intro) + '</div>' +
                        '</div>' +
                        '<div class="d-flex gap-1 flex-shrink-0">' +
                            '<button type="button" class="btn btn-sm btn-outline-secondary text-nowrap sfl-view" data-key="' + esc(f.key) + '" title="Open a read-only preview of this form (nothing is sent)"><i class="mdi mdi-eye-outline"></i> View</button>' +
                            '<button type="button" class="btn btn-sm btn-outline-primary text-nowrap sfl-copy" data-key="' + esc(f.key) + '" title="Create the link and copy it"><i class="mdi mdi-content-copy"></i> Copy link</button>' +
                        '</div>' +
                    '</div>' +
                    (text ? '<div class="input-group input-group-sm mt-2"><textarea class="form-control sfl-out" rows="' + Math.min(4, text.split('\n').length) + '" readonly>' + esc(text) + '</textarea>' +
                        '<button type="button" class="btn btn-outline-secondary sfl-recopy" data-key="' + esc(f.key) + '" title="Copy again"><i class="mdi mdi-content-copy"></i></button></div>' : '') +
                '</div>';
            }).join('');
        }
        async function loadSuppliers() {
            if (loaded) return;
            try {
                const res = await fetch(urls.suppliers, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const j = await res.json();
                suppliers = j.suppliers || [];
                loaded = true;
                supSel.innerHTML = '<option value="">— Select a supplier —</option>' + suppliers.map(s => '<option value="' + s.id + '">' + esc(s.name) + '</option>').join('');
            } catch (e) { /* the select just stays empty */ }
        }
        function targets() {
            const t = ticked();
            if (t.length) return t;
            return supSel.value ? [Number(supSel.value)] : [];
        }
        async function make(formKey) {
            const ids = targets();
            if (!ids.length) throw new Error('Pick a supplier (or tick suppliers in the table) first.');
            const lines = [];
            for (const id of ids) {
                const res = await fetch(urls.link, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ supplier_id: id, form_key: formKey }),
                });
                const j = await res.json().catch(() => ({}));
                if (!res.ok || j.success === false) throw new Error(j.message || 'Could not create the link.');
                lines.push(ids.length > 1 ? nameOf(id) + ': ' + j.url : j.url);
            }
            return lines.join('\n');
        }
        function refreshHelp() {
            const n = ticked().length;
            supSel.disabled = n > 0;
            document.getElementById('sflHelp').innerHTML = n > 0
                ? '<b>' + n + '</b> supplier' + (n === 1 ? ' is' : 's are') + ' ticked in the table — a personal link is created for ' + (n === 1 ? 'it' : 'each') + '. Each link can be filled in <b>only once</b>.'
                : 'Each link is personal to the supplier and can be filled in <b>only once</b>. Pick a supplier (or tick suppliers in the table — one link each), then press <b>Copy link</b> next to a form.';
        }

        document.getElementById('supplier-formlinks-btn').addEventListener('click', function () {
            showErr('');
            Object.keys(made).forEach(k => delete made[k]);
            refreshHelp();
            render();
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            loadSuppliers().then(function () {
                const t = ticked();
                if (t.length === 1) supSel.value = String(t[0]);
            });
        });
        supSel.addEventListener('change', function () { Object.keys(made).forEach(k => delete made[k]); render(); });
        listEl.addEventListener('click', async function (e) {
            const re = e.target.closest('.sfl-recopy');
            if (re) {
                try { await copyText(made[re.dataset.key] || ''); re.innerHTML = '<i class="mdi mdi-check"></i>'; setTimeout(() => { re.innerHTML = '<i class="mdi mdi-content-copy"></i>'; }, 1200); }
                catch (err) { showErr(err.message); }
                return;
            }
            const view = e.target.closest('.sfl-view');
            if (view) {
                const t = targets();
                let u = urls.preview + '?form_key=' + encodeURIComponent(view.dataset.key);
                if (t.length) u += '&supplier_id=' + encodeURIComponent(t[0]);
                window.open(u, '_blank', 'noopener');
                return;
            }
            const btn = e.target.closest('.sfl-copy');
            if (!btn) return;
            showErr('');
            const key = btn.dataset.key;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Creating…';
            try {
                made[key] = await make(key);
                render();
                const again = listEl.querySelector('.sfl-copy[data-key="' + key + '"]');
                try {
                    await copyText(made[key]);
                    if (again) { again.classList.replace('btn-outline-primary', 'btn-success'); again.innerHTML = '<i class="mdi mdi-check"></i> Copied'; }
                } catch (err) {
                    showErr('Link created — copy it from the box below.');
                }
                setTimeout(render, 1800);
            } catch (err) {
                showErr(err.message);
                btn.disabled = false;
                btn.innerHTML = '<i class="mdi mdi-content-copy"></i> Copy link';
            }
        });
    })();
    </script>

    {{-- Edit history popup (History column) --}}
    <script>
    (function () {
        const urlBase = @json(rtrim(url('/supplier'), '/'));
        const modalEl = document.getElementById('supplierHistoryModal');
        const listEl = document.getElementById('shList');
        const errEl = document.getElementById('shError');
        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        const ACTION = {
            created: ['Created', 'bg-success', 'mdi-plus-circle-outline'],
            updated: ['Edited', 'bg-primary', 'mdi-pencil-outline'],
            approval: ['Approval changed', 'bg-warning text-dark', 'mdi-check-decagram-outline'],
            deleted: ['Deleted', 'bg-danger', 'mdi-delete-outline'],
        };
        function empty(v) { return v === '' || v == null ? '<span class="text-muted fst-italic">empty</span>' : esc(v); }
        function render(items) {
            if (!items.length) {
                listEl.innerHTML = '<div class="text-center text-muted py-4"><i class="mdi mdi-history fs-1 d-block"></i>No edits recorded yet. Changes made from now on will appear here.</div>';
                return;
            }
            listEl.innerHTML = items.map(function (h) {
                const a = ACTION[h.action] || ACTION.updated;
                const changes = (h.changes || []).map(c =>
                    '<div class="row g-1 py-1 border-top small">' +
                    '<div class="col-sm-3 fw-semibold text-secondary">' + esc(c.label) + '</div>' +
                    '<div class="col-sm-9" style="word-break:break-word;white-space:pre-wrap;">' +
                        '<span class="text-danger text-decoration-line-through">' + empty(c.old) + '</span>' +
                        ' <i class="mdi mdi-arrow-right text-muted"></i> ' +
                        '<span class="text-success fw-semibold">' + empty(c.new) + '</span></div></div>').join('');
                return '<div class="card border-0 shadow-sm mb-2"><div class="card-body py-2 px-3">' +
                    '<div class="d-flex align-items-center gap-2">' +
                        '<span class="badge ' + a[1] + '"><i class="mdi ' + a[2] + '"></i> ' + a[0] + '</span>' +
                        '<span class="fw-semibold">' + esc(h.user) + '</span>' +
                        '<span class="text-muted small ms-auto" title="' + esc(h.at) + '">' + esc(h.at) + ' · ' + esc(h.ago) + '</span>' +
                    '</div>' + changes + '</div></div>';
            }).join('');
        }
        document.addEventListener('click', async function (e) {
            const btn = e.target.closest('.supplier-history-btn');
            if (!btn) return;
            errEl.classList.add('d-none');
            document.getElementById('shName').textContent = btn.dataset.name || '';
            listEl.innerHTML = '<div class="text-muted">Loading…</div>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            try {
                const res = await fetch(urlBase + '/' + btn.dataset.id + '/edit-history', { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const j = await res.json().catch(() => ({}));
                if (!res.ok || j.success === false) throw new Error(j.message || 'Could not load the history.');
                render(j.history || []);
            } catch (err) {
                errEl.textContent = err.message;
                errEl.classList.remove('d-none');
                listEl.innerHTML = '';
            }
        });
    })();
    </script>

    {{-- Form responses: forms sent to suppliers and the answers they submitted --}}
    <script>
    (function () {
        const url = @json(route('supplier.forms.responses'));
        const applyBase = @json(rtrim(url('/supplier/forms'), '/'));
        const csrfToken = @json(csrf_token());
        let needsReload = false; // supplier records changed -> refresh the table when this window closes
        const modalEl = document.getElementById('supplierResponsesModal');
        const bodyEl = document.getElementById('srBody');
        const errEl = document.getElementById('srError');
        const statusSel = document.getElementById('srStatus');
        const searchEl = document.getElementById('srSearch');
        let rows = [];
        const openIds = new Set();

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        function render() {
            const q = searchEl.value.trim().toLowerCase();
            const list = rows.filter(r => !q || (r.supplier + ' ' + r.form + ' ' + (r.email || '')).toLowerCase().includes(q));
            if (!list.length) {
                bodyEl.innerHTML = '<tr><td colspan="6" class="text-muted">No forms found.</td></tr>';
                return;
            }
            bodyEl.innerHTML = list.map(function (r) {
                const done = r.status === 'submitted';
                const reopened = r.status === 'reopened';
                const viewable = done || reopened;
                const open = openIds.has(r.id);
                let html = '<tr>' +
                    '<td><div class="fw-semibold">' + esc(r.supplier) + '</div><div class="small text-muted">' + esc(r.email || '') + '</div></td>' +
                    '<td>' + esc(r.form) + '</td>' +
                    '<td>' + esc(r.created_by || '') + '</td>' +
                    '<td class="small text-nowrap">' + esc(r.created_at) + '</td>' +
                    '<td>' + (done
                        ? '<span class="badge bg-success">Submitted</span><div class="small text-muted">' + esc(r.submitted_at) + '</div>' + (r.resubmissions ? '<div class="small text-muted">Resubmitted ' + r.resubmissions + '×</div>' : '')
                        : reopened
                        ? '<span class="badge bg-info text-dark">Resubmission requested</span><div class="small text-muted">since ' + esc(r.reopened_at) + '</div>'
                        : '<span class="badge bg-warning text-dark">Waiting for supplier</span>') + '</td>' +
                    '<td class="text-end text-nowrap">' +
                        (viewable ? '<button type="button" class="btn btn-sm ' + (open ? 'btn-info text-white' : 'btn-outline-info') + ' sr-view" data-id="' + r.id + '"><i class="mdi mdi-eye-outline"></i> ' + (open ? 'Hide' : 'View') + '</button> ' : '') +
                        (done ? '<button type="button" class="btn btn-sm btn-outline-warning sr-reopen" data-id="' + r.id + '" title="Let the supplier edit and submit this form again"><i class="mdi mdi-lock-open-variant-outline"></i> Ask to resubmit</button>' : '') +
                        (!done && r.url ? '<button type="button" class="btn btn-sm btn-outline-secondary sr-copy" data-url="' + esc(r.url) + '"><i class="mdi mdi-link-variant"></i> Copy link</button>' : '') +
                    '</td></tr>';
                if (viewable && open) {
                    html += '<tr class="table-light"><td colspan="6"><div class="row g-2">' +
                        (r.answers.length ? r.answers.map(a =>
                            '<div class="col-md-4"><div class="small text-muted">' + esc(a.label) + ' <span class="opacity-75">' + esc(a.zh) + '</span></div>' +
                            (a.url ? '<a href="' + esc(a.url) + '" target="_blank" rel="noopener"><img src="' + esc(a.url) + '" alt="" style="height:64px;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.2)"></a></div>'
                                : '<div class="fw-semibold" style="white-space:pre-wrap;word-break:break-word;">' + esc(a.value) + '</div></div>')).join('')
                            : '<div class="text-muted">No answers.</div>') +
                        '</div>' +
                        (r.can_apply
                            ? '<div class="mt-2 d-flex align-items-center gap-2"><button type="button" class="btn btn-sm btn-primary sr-apply" data-id="' + r.id + '"><i class="mdi mdi-account-check-outline"></i> ' + (r.applied_at ? 'Update supplier record again' : 'Update supplier record') + '</button>' +
                                (r.applied_at ? '<span class="badge bg-success"><i class="mdi mdi-check"></i> Applied ' + esc(r.applied_at) + '</span>' : '<span class="small text-muted">Copies these answers into the supplier\'s details.</span>') +
                                '</div>' : '') +
                        '</td></tr>';
                }
                return html;
            }).join('');
        }
        async function load() {
            errEl.classList.add('d-none');
            bodyEl.innerHTML = '<tr><td colspan="6" class="text-muted">Loading…</td></tr>';
            try {
                const res = await fetch(url + (statusSel.value ? '?status=' + encodeURIComponent(statusSel.value) : ''), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const j = await res.json().catch(() => ({}));
                if (!res.ok || j.success === false) throw new Error(j.message || 'Could not load the form responses.');
                rows = j.rows || [];
                render();
            } catch (err) {
                errEl.className = 'alert alert-danger py-2';
                errEl.textContent = err.message;
                bodyEl.innerHTML = '';
            }
        }
        document.getElementById('supplier-responses-btn').addEventListener('click', function () {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            load();
        });
        document.getElementById('srRefresh').addEventListener('click', load);
        modalEl.addEventListener('hidden.bs.modal', function () { if (needsReload) window.location.reload(); });
        statusSel.addEventListener('change', load);
        searchEl.addEventListener('input', render);
        bodyEl.addEventListener('click', async function (e) {
            const view = e.target.closest('.sr-view');
            if (view) {
                const id = Number(view.dataset.id);
                if (openIds.has(id)) openIds.delete(id); else openIds.add(id);
                render();
                return;
            }
            const apply = e.target.closest('.sr-apply');
            if (apply) {
                const orig = apply.innerHTML;
                apply.disabled = true;
                apply.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Updating…';
                try {
                    const res = await fetch(applyBase + '/' + apply.dataset.id + '/apply', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
                    });
                    const j = await res.json().catch(() => ({}));
                    if (!res.ok || j.success === false) throw new Error(j.message || 'Could not update the supplier.');
                    needsReload = true;
                    await load();
                    errEl.className = 'alert alert-success py-2';
                    errEl.textContent = j.message;
                } catch (err) {
                    errEl.className = 'alert alert-danger py-2';
                    errEl.textContent = err.message;
                    apply.disabled = false;
                    apply.innerHTML = orig;
                }
                return;
            }
            const reopenBtn = e.target.closest('.sr-reopen');
            if (reopenBtn) {
                if (!confirm('Open this form again so the supplier can edit and resubmit it?\n(The earlier answers are kept.)')) return;
                reopenBtn.disabled = true;
                try {
                    const res = await fetch(applyBase + '/' + reopenBtn.dataset.id + '/reopen', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
                    });
                    const j = await res.json().catch(() => ({}));
                    if (!res.ok || j.success === false) throw new Error(j.message || 'Could not reopen the form.');
                    await load();
                    errEl.className = 'alert alert-success py-2';
                    errEl.textContent = j.message;
                    try { await navigator.clipboard.writeText(j.url); errEl.textContent += ' (Link copied.)'; } catch (e2) { /* copy button is on the row */ }
                } catch (err) {
                    errEl.className = 'alert alert-danger py-2';
                    errEl.textContent = err.message;
                    reopenBtn.disabled = false;
                }
                return;
            }
            const copy = e.target.closest('.sr-copy');
            if (copy) {
                try {
                    await navigator.clipboard.writeText(copy.dataset.url);
                    copy.innerHTML = '<i class="mdi mdi-check"></i> Copied';
                } catch (err) { prompt('Copy this link:', copy.dataset.url); }
            }
        });
    })();
    </script>
@endsection
