@extends('layouts.vertical', ['title' => 'Price Increase', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* Hide sort icons – sorting still works on header click */
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* Vertical column headers */
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 80px;
            display: block; /* block (not flex) so a <br> in a title really starts a new line */
            text-align: center;
            line-height: 1.2;
            font-size: 11px;
            font-weight: 600;
        }
        /* Outer main table: no column-expand grips (resize only inside OV L30 modal) */
        .tabulator .tabulator-header .tabulator-col-resize-handle {
            display: none !important;
        }


        .tabulator .tabulator-header .tabulator-col {
            height: 80px !important;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        /* Custom pagination label */
        .tabulator-paginator label {
            margin-right: 5px;
        }

        /* OV L30 Modal – compact, readable UI */
        #ovl30DetailsModal #modal-price-pct-btn {
            width: 30px;
            height: 28px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
        }
        #ovl30DetailsModal #modal-price-pct-btn.dropdown-toggle::after {
            display: none;
        }
        #ovl30DetailsModal #modal-price-pct-dropdown {
            z-index: 2000;
        }
        #ovl30DetailsModal .modal-header .btn-group {
            position: relative;
        }
        #ovl30DetailsModal .ovl30-prc-row-cb,
        #ovl30DetailsModal #ovl30-select-all-cb {
            width: 15px;
            height: 15px;
            cursor: pointer;
            margin: 0;
            vertical-align: middle;
        }
        #ovl30DetailsModal .modal-vertical-header th.ovl30-select-th,
        #ovl30DetailsModal .modal-vertical-header th.ovl30-bulk-push-th,
        #ovl30DetailsModal .modal-vertical-header th.ovl30-sprice-suggest-th {
            padding: 4px 2px !important;
            vertical-align: middle;
            text-align: center;
        }
        #ovl30DetailsModal .ovl30-bulk-push-btn {
            width: 24px;
            height: 22px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
        }
        #ovl30DetailsModal .modal-header {
            background: #f8fafc !important;
            color: #0f172a !important;
            border-bottom: 1px solid #e2e8f0 !important;
            padding: 0.55rem 0.85rem !important;
        }
        #ovl30DetailsModal .table thead {
            background-color: #5FA6AA !important;
            color: #fff !important;
            border-color: #4f969a !important;
        }
        /* Horizontal compact headers — teal from reference */
        #ovl30DetailsModal .modal-vertical-header th {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed;
            white-space: nowrap;
            transform: none !important;
            height: auto !important;
            min-height: 0 !important;
            vertical-align: middle;
            font-size: max(14px, var(--ovl30-fs, 14px)) !important;
            font-weight: 700;
            letter-spacing: 0.01em;
            padding: 6px 5px !important;
            background-color: #5FA6AA !important;
            color: #fff !important;
            border-color: #4f969a !important;
            line-height: 1.15;
        }
        #ovl30DetailsModal .modal-vertical-header th span {
            color: #fff !important;
            display: inline;
        }
        #ovl30DetailsModal .modal-vertical-header th:nth-child(1) {
            writing-mode: horizontal-tb;
            transform: none;
            min-width: 72px;
            text-align: left !important;
        }
        #ovl30DetailsModal .ovl30-sprice-suggest-btn {
            padding: 2px 6px;
            line-height: 1;
            font-size: 11px;
        }
        #ovl30DetailsModal .ovl30-header-sku {
            font-size: 1.05rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
            max-width: 220px;
        }
        #ovl30DetailsModal .ovl30-ch-wrap { display: inline-flex; align-items: center; gap: 6px; }
        #ovl30DetailsModal .ovl30-ch-logo { width: 22px; height: 22px; object-fit: contain; flex-shrink: 0; border-radius: 4px; background: #fff; }
        #ovl30DetailsModal .ovl30-sku-thumb {
            width: 30px; height: 30px; object-fit: contain; flex-shrink: 0;
            background: #fff; border: 1px solid #e2e8f0; border-radius: 4px; padding: 1px; cursor: zoom-in;
        }
        #ovl30SkuThumbPreview {
            position: fixed; z-index: 3000; display: none; pointer-events: none;
            background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 6px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .35);
        }
        #ovl30SkuThumbPreview img { display: block; max-width: 340px; max-height: 340px; object-fit: contain; }
        #ovl30DetailsModal .ovl30-sku-play-group .btn.rounded-circle {
            width: 30px;
            height: 30px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        #ovl30DetailsModal .ovl30-sku-play-group #modal-sku-play,
        #ovl30DetailsModal .ovl30-sku-play-group #modal-sku-pause {
            width: 34px;
            height: 34px;
        }
        #ovl30DetailsModal #modal-sku-play-pos {
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
            min-width: 36px;
            text-align: center;
        }
        #ovl30DetailsModal .ovl30-stat {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #e2e8f0;
            font-size: 14.4px; /* 12px × 1.2 */
            color: #475569;
            white-space: nowrap;
        }
        #ovl30DetailsModal .ovl30-stat.pricing-master-chart-link {
            cursor: pointer;
            user-select: none;
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        #ovl30DetailsModal .ovl30-stat.pricing-master-chart-link:hover {
            border-color: #94a3b8;
            background: #f8fafc;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
        }
        #ovl30DetailsModal .ovl30-stat strong {
            color: #0f172a;
            font-weight: 700;
        }
        #ovl30DetailsModal .ovl30-toolbar {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem 0.65rem;
            padding: 0.55rem 0.85rem;
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
        }
        #ovl30DetailsModal .ovl30-tool-group {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.2rem 0.45rem;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
        }
        #ovl30DetailsModal .ovl30-tool-group label {
            margin: 0;
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            white-space: nowrap;
        }
        /* SPRICE $ column in the table (modal's SPRICE $ input + ✓ + GPFT / GROI / NPFT / NROI) */
        .pi-box-wrap { display: flex; align-items: center; gap: 4px; flex-wrap: nowrap; white-space: nowrap; }
        .pi-box-wrap .pi-box-input { width: 78px; min-width: 78px; height: 28px; font-size: 13px; font-weight: 600; padding: 2px 6px; }
        /* No outline / border / focus ring around the SPRICE $ input in the table column */
        .pi-box-wrap .pi-box-input,
        .pi-box-wrap .pi-box-input:hover,
        .pi-box-wrap .pi-box-input:focus,
        .pi-box-wrap .pi-box-input:focus-visible { border: 0 !important; outline: none !important; box-shadow: none !important; background: transparent !important; }
        .pi-box-wrap .pi-box-go { height: 28px; width: 30px; padding: 0; line-height: 1; flex: 0 0 auto; }
        .pi-box-wrap .pi-box-chips { display: inline-flex; align-items: center; gap: 3px; margin-left: 4px; padding-left: 6px; border-left: 1px solid #cbd5e1; }
        .pi-box-wrap .pi-box-chip { display: inline-flex; align-items: center; gap: 3px; height: 26px; padding: 0 5px; background: #fff; border: 1px solid #ced4da; border-radius: 6px; font-size: 11px; font-weight: 700; }
        .pi-box-wrap .pi-box-lbl { font-size: 9px; font-weight: 700; color: #64748b; }
        /* The table ✓ prepares the SKU in the SKU modal without showing it */
        #ovl30DetailsModal.pi-stealth { opacity: 0 !important; pointer-events: none !important; transition: none !important; }
        #ovl30DetailsModal.pi-stealth .modal-dialog { transition: none !important; transform: none !important; }
        body.pi-stealth-open .modal-backdrop { opacity: 0 !important; pointer-events: none !important; transition: none !important; }
        body.pi-stealth-open { overflow: auto !important; padding-right: 0 !important; }
        #ovl30DetailsModal .ovl30-tool-group .spm-wrap { display: none; align-items: center; gap: 4px; margin-left: 4px; padding-left: 8px; border-left: 1px solid #cbd5e1; flex-wrap: nowrap; white-space: nowrap; }
        #ovl30DetailsModal .ovl30-tool-group .spm-chip { display: inline-flex; align-items: center; gap: 4px; height: 28px; padding: 0 7px; background: #fff; border: 1px solid #ced4da; border-radius: 6px; font-size: 12px; font-weight: 700; }
        #ovl30DetailsModal .ovl30-tool-group .spm-lbl { font-size: 10px; font-weight: 700; color: #64748b; }
        #ovl30DetailsModal .ovl30-tool-group .form-control {
            height: 28px;
            font-size: 12px;
            padding: 2px 6px;
        }
        #ovl30DetailsModal .ovl30-tool-group .btn,
        #ovl30DetailsModal .ovl30-toolbar > .btn {
            height: 28px;
            font-size: 12px;
            padding: 2px 10px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        #ovl30DetailsModal .ovl30-toolbar .form-check {
            margin: 0;
            padding: 0.2rem 0.55rem 0.2rem 1.7rem;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
            min-height: 0;
        }
        #ovl30DetailsModal .ovl30-toolbar .form-check-label {
            font-size: 11px;
            font-weight: 700;
            color: #475569;
        }
        #ovl30DetailsModal #modal-clear-all-sprice-btn {
            background: #fff;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        #ovl30DetailsModal #modal-clear-all-sprice-btn:hover {
            background: #fef2f2;
            color: #991b1b;
            border-color: #fca5a5;
        }
        #ovl30DetailsModal .ovl30-tool-group-sp {
            max-width: 420px;
        }
        #ovl30DetailsModal .ovl30-tool-group-sp .ovl30-sp-hint {
            font-size: 11px;
            line-height: 1.25;
            max-width: 220px;
        }
        #ovl30DetailsModal #modal-std-sp-input {
            font-weight: 700;
        }
        #ovl30DetailsModal .modal-footer {
            padding: 0.45rem 0.85rem;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        #ovl30DetailsModal #ovl30DetailsTable td:nth-child(1) {
            font-weight: 700 !important;
            color: #0f172a !important;
        }
        #ovl30DetailsModal #modal-header-lmp-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        /* Fixed column widths so header / totals / body stay aligned */
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-channel { width: 88px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-num { width: 52px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-price { width: 68px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-std-prc { width: 64px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-cpn,
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-cpn-pct,
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-dsc { width: 52px; }
        #ovl30DetailsModal .modal-vertical-header th.ovl30-cpn-pct-th {
            background: #e83e8c !important;
            color: #000 !important;
        }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-lmp { width: 64px; }
        #ovl30DetailsModal .modal-vertical-header th.ovl30-std-prc-th {
            background: #20c997 !important;
            color: #000 !important;
        }
        #ovl30DetailsModal .modal-vertical-header th.ovl30-cpn-th {
            background: #e83e8c !important;
            color: #000 !important;
        }
        #ovl30DetailsModal .modal-vertical-header th.ovl30-dsc-th {
            background: #6f42c1 !important;
            color: #fff !important;
        }
        #ovl30DetailsModal .editable-std-prc,
        #ovl30DetailsModal .editable-cpn-dollar,
        #ovl30DetailsModal .editable-cpn-pct,
        #ovl30DetailsModal .editable-dsc {
            width: 3.2em !important;
            min-width: 0 !important;
            max-width: 100% !important;
            display: inline-block;
            padding: 1px 2px !important;
            font-size: inherit !important;
            height: auto !important;
            line-height: 1.3 !important;
            text-align: right;
            border: none !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            outline: none !important;
            -moz-appearance: textfield;
            appearance: textfield;
        }
        #ovl30DetailsModal .editable-std-prc:focus,
        #ovl30DetailsModal .editable-cpn-dollar:focus,
        #ovl30DetailsModal .editable-cpn-pct:focus,
        #ovl30DetailsModal .editable-dsc:focus {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
            outline: none !important;
        }
        #ovl30DetailsModal .editable-std-prc::-webkit-outer-spin-button,
        #ovl30DetailsModal .editable-std-prc::-webkit-inner-spin-button,
        #ovl30DetailsModal .editable-cpn-dollar::-webkit-outer-spin-button,
        #ovl30DetailsModal .editable-cpn-dollar::-webkit-inner-spin-button,
        #ovl30DetailsModal .editable-cpn-pct::-webkit-outer-spin-button,
        #ovl30DetailsModal .editable-cpn-pct::-webkit-inner-spin-button,
        #ovl30DetailsModal .editable-dsc::-webkit-outer-spin-button,
        #ovl30DetailsModal .editable-dsc::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        #ovl30DetailsModal .ovl30-std-prc-wrap,
        #ovl30DetailsModal .ovl30-cpn-dollar-wrap,
        #ovl30DetailsModal .ovl30-cpn-pct-wrap,
        #ovl30DetailsModal .ovl30-dsc-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }
        #ovl30DetailsModal #modal-cpn-dollar-input,
        #ovl30DetailsModal #modal-cpn-pct-input,
        #ovl30DetailsModal #modal-dsc-input {
            font-weight: 700;
            width: 56px;
        }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-link { width: 40px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-check { width: 34px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-icon { width: 34px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-sprice { width: 72px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-push { width: 36px; }
        #ovl30DetailsModal #ovl30DetailsTable col.ovl30-col-history { width: 52px; }
        .ovl30-history-btn {
            border: none;
            background: transparent;
            color: #5FA6AA;
            padding: 0 4px;
            font-size: 12px;
            line-height: 1;
            cursor: pointer;
        }
        .ovl30-history-btn:hover { color: #3d7f83; }
        .ovl30-history-btn.has-history { color: #0d6efd; }
        #ovl30ChannelsPushModal { z-index: 1080; }
        #ovl30ChannelsPushModal .chpush-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(215px, 1fr));
            gap: 12px;
            align-items: start;
        }
        #ovl30ChannelsPushModal .chpush-card {
            min-width: 0;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            overflow: hidden;
            background: #fff;
        }
        #ovl30ChannelsPushModal .chpush-card-head {
            padding: 8px 12px;
            background: #f1f3f9;
            border-bottom: 1px solid #dee2e6;
            font-weight: 700;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        #ovl30ChannelsPushModal .chpush-table {
            width: 100%;
            table-layout: fixed;
            margin: 0;
            border-collapse: collapse;
        }
        #ovl30ChannelsPushModal .chpush-table th {
            font-size: 11px;
            background: #fafbfe;
            color: #475569;
            padding: 5px 6px;
            border-bottom: 1px solid #e5e7eb;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #ovl30ChannelsPushModal .chpush-table td {
            vertical-align: middle;
            font-size: 12px;
            padding: 4px 6px;
            border-bottom: 1px solid #f1f3f5;
            word-break: break-word;
        }
        #ovl30ChannelsPushModal .chpush-table tr:last-child td { border-bottom: 0; }
        #ovl30ChannelsPushModal .chpush-table th:nth-child(2),
        #ovl30ChannelsPushModal .chpush-table td:nth-child(2) { width: 84px; }
        #ovl30ChannelsPushModal .chpush-table th:nth-child(3),
        #ovl30ChannelsPushModal .chpush-table td:nth-child(3) { width: 44px; text-align: center; }
        #ovl30ChannelsPushModal .chpush-input {
            width: 100%;
            min-width: 0;
            height: 26px;
            padding: 2px 6px;
            text-align: right;
        }
        /* Typed price: green = already pushed to the channel, red = not pushed yet */
        #ovl30ChannelsPushModal .chpush-input.chpush-pushed { color: #198754; font-weight: 700; }
        #ovl30ChannelsPushModal .chpush-input.chpush-notpushed { color: #dc3545; font-weight: 700; }
        #pi-pending-alert {
            display: none; align-items: center; gap: 6px;
            color: #dc3545; font-weight: 600; font-size: 14px; cursor: pointer; white-space: nowrap;
        }
        #pi-pending-alert #pi-pending-view-btn { text-decoration: underline; }
        #ovl30ChannelsPushModal .chpush-btn { padding: 2px 8px; line-height: 1.3; }
        #ovl30ChannelsPushModal .chpush-col-btn { padding: 1px 8px; line-height: 1.3; }
        #ovl30ChannelsPushModal .chpush-btn.btn-success,
        #ovl30ChannelsPushModal .chpush-col-btn.btn-success { background: #198754; border-color: #198754; color: #fff; }
        #ovl30ChannelsPushModal .chpush-btn.btn-danger,
        #ovl30ChannelsPushModal .chpush-col-btn.btn-danger { background: #dc3545; border-color: #dc3545; color: #fff; }
        #ovl30ChannelsPushModal .chpush-unavail td:first-child { color: #9aa0a6; }
        #ovl30PushHistoryModal {
            z-index: 1080;
        }
        #ovl30PushHistoryModal .table th,
        #ovl30PushHistoryModal .table td {
            font-size: 12px;
            vertical-align: middle;
        }
        #ovl30DetailsModal #ovl30DetailsTable th.ovl30-select-th,
        #ovl30DetailsModal #ovl30DetailsTable td.ovl30-select-cell,
        #ovl30DetailsModal #ovl30DetailsTable th.ovl30-sprice-suggest-th,
        #ovl30DetailsModal #ovl30DetailsTable th.ovl30-bulk-push-th,
        #ovl30DetailsModal #ovl30DetailsTable td.ovl30-push-cell,
        #ovl30DetailsModal #ovl30DetailsTable td.ovl30-link-cell {
            text-align: center !important;
            vertical-align: middle !important;
            padding-left: 2px !important;
            padding-right: 2px !important;
        }
        #ovl30DetailsModal #ovl30DetailsTable .ovl30-prc-row-cb,
        #ovl30DetailsModal #ovl30-select-all-cb {
            display: block;
            margin: 0 auto;
        }
        #ovl30DetailsModal #ovl30DetailsTable .editable-sprice {
            display: inline-block;
            margin: 0;
            vertical-align: middle;
        }
        #ovl30DetailsModal .ovl30-sprice-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 4px;
            width: 100%;
        }
        #ovl30DetailsModal .ovl30-sprice-lmp-alert {
            color: #dc3545;
            font-size: 11px;
            line-height: 1;
            cursor: help;
            flex-shrink: 0;
        }
        #ovl30DetailsModal #ovl30DetailsTable td.ovl30-num-cell,
        #ovl30DetailsModal #ovl30DetailsTable th.ovl30-num-th {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
        }

        /* Playback controls – default (teal/primary) + NPFT (violet) */
        .cvr-play-group .btn.rounded-circle {
            width: 24px;
            height: 24px;
            padding: 0;
            font-size: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .cvr-play-group #play-auto,
        .cvr-play-group #play-pause,
        .cvr-play-group #play-npft-auto,
        .cvr-play-group #play-npft-pause,
        .cvr-play-group #play-dil-auto,
        .cvr-play-group #play-dil-pause,
        .cvr-play-group #play-cvr-auto,
        .cvr-play-group #play-cvr-pause,
        .cvr-play-group #play-groi-auto,
        .cvr-play-group #play-groi-pause {
            width: 28px;
            height: 28px;
            font-size: 12px;
        }
        .cvr-play-group.btn-group { gap: 2px; }
        .cvr-play-group .btn.me-1 { margin-right: 0 !important; }
        .cvr-play-npft-main {
            background-color: #6f42c1 !important;
            border-color: #5a32a3 !important;
            color: #fff !important;
        }
        .cvr-play-npft-main:hover {
            background-color: #5a32a3 !important;
            border-color: #4b278a !important;
            color: #fff !important;
        }
        .cvr-play-dil-main {
            background-color: #fd7e14 !important;
            border-color: #e96b05 !important;
            color: #fff !important;
        }
        .cvr-play-dil-main:hover {
            background-color: #e96b05 !important;
            border-color: #d05f00 !important;
            color: #fff !important;
        }
        .cvr-play-cvr-main {
            background-color: #e83e8c !important;
            border-color: #d63384 !important;
            color: #fff !important;
        }
        .cvr-play-cvr-main:hover {
            background-color: #d63384 !important;
            border-color: #c22573 !important;
            color: #fff !important;
        }
        .cvr-play-groi-main {
            background-color: #0dcaf0 !important;
            border-color: #0bb5d7 !important;
            color: #fff !important;
        }
        .cvr-play-groi-main:hover {
            background-color: #0bb5d7 !important;
            border-color: #0a9fb8 !important;
            color: #fff !important;
        }
        #ovl30DetailsModal .ovl30-sprice-suggest-btn i {
            font-size: 11px;
        }
        #spriceSuggestModal {
            z-index: 1065;
        }
        #spriceSuggestModal .sprice-suggest-rule {
            border-left: 3px solid #198754;
            background: #f8fafc;
            padding: 0.45rem 0.65rem;
            margin-bottom: 0.4rem;
            font-size: 12px;
        }
        #spriceSuggestModal .sprice-rule-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 0.5rem 0.75rem;
        }
        #spriceSuggestModal .sprice-rule-field label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 2px;
            color: #334155;
        }
        #spriceSuggestModal .sprice-rule-field input {
            width: 100%;
            max-width: 110px;
            height: 28px;
            font-size: 12px;
            padding: 2px 6px;
        }
        #spriceSuggestModal .sprice-rule-card {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 0.5rem 0.65rem;
            background: #fff;
            margin-bottom: 0.5rem;
        }
        #spriceSuggestModal .sprice-rule-card h6 {
            font-size: 12px;
            font-weight: 700;
            margin: 0 0 0.35rem;
            color: #0f172a;
        }
        #spriceSuggestModal .sprice-rule-card .rule-desc {
            font-size: 11px;
            color: #64748b;
            margin-bottom: 0.4rem;
        }
        #spriceSuggestModal .table th,
        #spriceSuggestModal .table td {
            font-size: 12px;
            vertical-align: middle;
        }

        /* ========== STATUS INDICATORS ========== */
        .status-circle {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-right: 8px;
            border: 1px solid #ddd;
        }

        .status-circle.default {
            background-color: #6c757d;
        }

        /* Toolbar: everything on ONE row (compact controls) */
        /* Compact header: totals badges on one row, toolbar on the next (no extra header spacing) */
        .summary-header-bar.d-flex { padding: 6px 12px !important; gap: 6px !important; }
        .summary-header-bar .summary-chart-badge,
        .summary-header-bar .summary-badge-only { padding: 2px 7px; font-size: 12px; gap: 4px; white-space: nowrap; }
        .summary-header-bar .summary-badge-dot { width: 7px; height: 7px; }
        /* Badge background = soft tint of its dot colour */
        .summary-header-bar .summary-chart-badge,
        .summary-header-bar .summary-badge-only {
            background-color: color-mix(in srgb, var(--pb, #6c757d) 12%, #fff);
            border-color: color-mix(in srgb, var(--pb, #6c757d) 40%, #fff);
        }
        .summary-header-bar .summary-chart-badge:hover { background-color: color-mix(in srgb, var(--pb, #6c757d) 22%, #fff); }
        /* Hist / Push Pending counts: only show once they have a value */
        .summary-header-bar .pi-count-badge:has(.summary-badge-value:empty) { display: none; }
        @media (max-width: 1099px) { .summary-header-bar .pb-pre { display: none; } }
        .card-body:has(> #pi-toolbar) { padding-top: 6px !important; padding-bottom: 6px !important; }
        #pi-toolbar { gap: 4px !important; }
        #pi-toolbar > * { flex: 0 0 auto; }
        .summary-header-bar > .pi-search { flex: 1 1 110px; min-width: 90px; max-width: 170px; width: auto; height: 26px; font-size: 12px; }
        @media (min-width: 1100px) { #pi-toolbar { flex-wrap: nowrap !important; } }
        #pi-toolbar .cvr-play-group .btn.rounded-circle { width: 20px; height: 20px; font-size: 9px; }
        #pi-toolbar .cvr-play-group #play-auto, #pi-toolbar .cvr-play-group #play-pause,
        #pi-toolbar .cvr-play-group #play-npft-auto, #pi-toolbar .cvr-play-group #play-npft-pause,
        #pi-toolbar .cvr-play-group #play-dil-auto, #pi-toolbar .cvr-play-group #play-dil-pause,
        #pi-toolbar .cvr-play-group #play-cvr-auto, #pi-toolbar .cvr-play-group #play-cvr-pause,
        #pi-toolbar .cvr-play-group #play-groi-auto, #pi-toolbar .cvr-play-group #play-groi-pause { width: 24px; height: 24px; font-size: 10px; }
        #pi-toolbar .cvr-play-group.btn-group { gap: 1px; }
        #pi-toolbar .btn.dropdown-toggle { padding: 3px 6px; font-size: 12px; }
        #pi-toolbar .btn.dropdown-toggle::after { margin-left: 4px; }
        #pi-toolbar .form-select-sm { padding: 2px 18px 2px 6px; font-size: 12px; background-position: right 4px center; }
        #pi-toolbar #inventory-filter { width: 62px !important; }
        #pi-toolbar #sw-l30-match-filter { width: 82px !important; }
        #pi-toolbar #sku-parent-filter { width: 118px !important; }
        #pi-toolbar .cvr-play-group { margin-left: 2px !important; }
        #pi-toolbar .pi-hl-switch { padding: 2px 6px !important; gap: 4px !important; min-height: 28px !important; }
        #pi-toolbar #push-history-total { font-size: 11px !important; }
        /* High / Low switch: compact "H/L" until you hover it, then the full text shows */
        .pi-hl-full { display: none; }
        .pi-hl-switch:hover .pi-hl-short, .pi-hl-switch:focus-within .pi-hl-short { display: none; }
        .pi-hl-switch:hover .pi-hl-full, .pi-hl-switch:focus-within .pi-hl-full { display: inline; }
        /* No grey "no filter" dot on the filter buttons (saves space); a coloured dot still shows once a colour is picked */
        .dropdown-toggle > .status-circle.default { display: none; }
        .status-circle.red {
            background-color: #dc3545;
        }

        .status-circle.yellow {
            background-color: #ff9c00;
        }

        .status-circle.blue {
            background-color: #3591dc;
        }

        .status-circle.green {
            background-color: #28a745;
        }

        .status-circle.pink {
            background-color: #e83e8c;
        }
        .status-circle.magenta-bg {
            background-color: #e83e8c;
            border: 1px solid #111;
            box-shadow: inset 0 0 0 2px #e83e8c;
        }

        /* Columns panel: styled by resources/views/partials/tabulator-column-manager.blade.php (same as /amazon-tabulator-view) */
        
        /* Totals row – light background, dark text; same font size as body rows */
        #ovl30DetailsModal .modal-totals-row {
            background-color: #eef2ff !important;
            font-weight: 600 !important;
            font-size: var(--ovl30-fs, 14px) !important;
            color: #0f172a !important;
            border-top: 1px solid #c7d2fe !important;
        }
        #ovl30DetailsModal .modal-totals-row th {
            font-weight: 600 !important;
            font-size: var(--ovl30-fs, 14px) !important;
            line-height: 1.2;
            padding: 4px 3px !important;
            color: #0f172a !important;
            border-color: #e2e8f0 !important;
        }
        #ovl30DetailsModal .modal-dialog {
            max-width: 98vw !important;
            width: 98vw;
            height: 100vh;
            max-height: 100vh;
            margin: 0 auto;
            display: flex;
            align-items: stretch;
        }
        #ovl30DetailsModal .modal-content {
            height: 100%;
            max-height: 100vh;
            display: flex;
            flex-direction: column;
            border-radius: 0;
            border: 0;
            box-shadow: none;
        }
        #ovl30DetailsModal .modal-header,
        #ovl30DetailsModal .modal-footer {
            flex-shrink: 0;
        }
        #ovl30DetailsModal .modal-body {
            background-color: #fff !important;
            color: #0f172a !important;
            flex: 1 1 auto;
            min-height: 0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            padding: 0.35rem 0.65rem 0.5rem !important;
        }
        #ovl30DetailsModal .ovl30-table-wrap {
            --ovl30-fs: 14px;
            --ovl30-header-h: 36px;
            flex: 1 1 auto;
            min-height: 0;
            max-height: none;
            overflow-y: auto;
            overflow-x: auto;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
        }
        #ovl30DetailsModal .table tbody {
            background-color: #fff !important;
            color: #0f172a !important;
        }
        #ovl30DetailsModal .table tbody tr:nth-child(even) {
            background-color: #fafbfc !important;
        }
        #ovl30DetailsModal .table tbody tr:hover {
            background-color: #f1f5f9 !important;
        }
        #ovl30DetailsModal #ovl30DetailsTable {
            width: 100%;
            max-width: none;
            table-layout: fixed;
            margin-bottom: 0;
            border-color: #e2e8f0;
        }
        /* OV L30: column resize grips on header right edge */
        #ovl30DetailsModal .modal-vertical-header th {
            position: relative;
        }
        #ovl30DetailsModal .ovl30-col-resizer {
            position: absolute;
            top: 0;
            right: -3px;
            left: auto;
            width: 8px;
            height: 100%;
            cursor: ew-resize;
            z-index: 6;
            user-select: none;
            touch-action: none;
            background: transparent;
        }
        /* No visible gray grip marks — only a blue highlight while resizing */
        #ovl30DetailsModal .ovl30-col-resizer::before {
            content: none;
            display: none;
        }
        #ovl30DetailsModal .ovl30-col-resizer:hover,
        #ovl30DetailsModal .ovl30-col-resizer.is-resizing {
            background: rgba(13, 110, 253, 0.18);
        }
        #ovl30DetailsModal .modal-vertical-header th {
            border-color: #e2e8f0 !important;
            border-top: none !important;
        }
        #ovl30DetailsModal .table {
            border-collapse: collapse;
        }
        #ovl30DetailsModal .table > :not(caption) > * > * {
            border-bottom-width: 1px;
        }
        #ovl30DetailsModal.ovl30-cols-manual #ovl30DetailsTable {
            width: max-content;
            min-width: 100%;
        }
        body.ovl30-col-resizing {
            cursor: ew-resize !important;
            user-select: none !important;
        }
        #ovl30DetailsModal .table td {
            color: #334155 !important;
            padding: 4px 3px !important;
            font-size: var(--ovl30-fs) !important;
            font-weight: 600 !important;
            line-height: 1.25;
            vertical-align: middle;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            border-color: #eef2f6 !important;
        }
        /* Default center; numeric / channel override via cell classes */
        #ovl30DetailsModal .ovl30-table-wrap .table th,
        #ovl30DetailsModal .ovl30-table-wrap .table td {
            text-align: center;
        }
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(1),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(1) {
            text-align: left !important;
            padding-left: 8px !important;
        }
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(3),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(3),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(5),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(5),
        /* Right: Views→Ads (5–11), LMP (13), SPRICE→SPFT (16–20) */
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(6),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(6),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(7),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(7),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(8),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(8),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(9),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(9),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(10),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(10),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(11),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(11),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(12),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(12),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(14),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(14),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(17),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(17),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(22),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(22),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(19),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(19),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(20),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(20),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(21),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(21) {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
        }
        /* Center: Miss, Link, Check, Suggest, STD, Push, Hist */
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(4),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(4),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(13),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(13),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(15),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(15),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(16),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(16),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(18),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(18),
        #ovl30DetailsModal .ovl30-table-wrap .table th:nth-child(23),
        #ovl30DetailsModal .ovl30-table-wrap .table td:nth-child(23) {
            text-align: center !important;
        }
        #ovl30DetailsModal #ovl30DetailsTable td:nth-child(14) .lmp-channel-price,
        #ovl30DetailsModal #ovl30DetailsTable td:nth-child(14) .lmp-add-btn {
            font-size: inherit;
            white-space: nowrap;
        }
        #ovl30DetailsModal .ovl30-table-wrap .table th.ovl30-std-prc-th,
        #ovl30DetailsModal .ovl30-table-wrap .table td.ovl30-std-prc-cell,
        #ovl30DetailsModal .ovl30-table-wrap .table th.ovl30-cpn-th,
        #ovl30DetailsModal .ovl30-table-wrap .table td.ovl30-cpn-dollar-cell,
        #ovl30DetailsModal .ovl30-table-wrap .table th.ovl30-cpn-pct-th,
        #ovl30DetailsModal .ovl30-table-wrap .table td.ovl30-cpn-pct-cell,
        #ovl30DetailsModal .ovl30-table-wrap .table th.ovl30-dsc-th,
        #ovl30DetailsModal .ovl30-table-wrap .table td.ovl30-dsc-cell {
            text-align: center !important;
        }
        #ovl30DetailsModal .table .editable-sprice {
            width: 4em !important;
            min-width: 0 !important;
            max-width: 100% !important;
            height: 24px;
            padding: 0 2px !important;
            font-size: var(--ovl30-fs) !important;
            font-weight: 600;
            text-align: center;
            margin: 0 auto;
            display: inline-block;
            border: none !important;
            border-radius: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            outline: none !important;
            -moz-appearance: textfield;
            appearance: textfield;
        }
        #ovl30DetailsModal .table .editable-sprice:focus {
            border: none !important;
            background: transparent !important;
            outline: none !important;
            box-shadow: none !important;
        }
        #ovl30DetailsModal .table .editable-sprice::-webkit-outer-spin-button,
        #ovl30DetailsModal .table .editable-sprice::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        /* Sticky table header + totals row in OV L30 Details modal */
        #ovl30DetailsModal .table thead .modal-vertical-header th {
            position: sticky;
            top: 0;
            z-index: 11;
            background-color: #5FA6AA !important;
            box-shadow: 0 1px 0 0 #4f969a;
        }
        #ovl30DetailsModal .table thead .modal-totals-row th {
            position: sticky;
            top: var(--ovl30-header-h, 34px);
            z-index: 10;
            background-color: #e8f4f4 !important;
            box-shadow: 0 1px 0 0 #c5e0e1;
        }
        #ovl30DetailsModal .table thead .modal-vertical-header th:nth-child(1) {
            min-height: var(--ovl30-header-h, 34px);
        }
        /* Sortable column headers – cursor and sort icon */
        #ovl30DetailsModal .table thead .modal-vertical-header th.ovl30-sortable {
            cursor: pointer;
            user-select: none;
        }
        #ovl30DetailsModal .table thead .modal-vertical-header th.ovl30-sortable:hover {
            background-color: #4f969a !important;
            color: #fff !important;
        }
        #ovl30DetailsModal .table thead .modal-vertical-header th.ovl30-sortable:hover span {
            color: #fff !important;
        }

        /* Missing L modal – stacks above the detail modal */
        #missingLModal {
            z-index: 1060;
        }
        .missing-l-dot:hover {
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.35);
            transform: scale(1.3);
            transition: transform 0.12s ease, box-shadow 0.12s ease;
        }
        /* Sort icons hidden; click-to-sort on headers still works */
        #ovl30DetailsModal .ovl30-sort-icon {
            display: none !important;
        }

        /* ========== DROPDOWN STYLING ========== */
        .manual-dropdown-container {
            position: relative;
            display: inline-block;
        }

        .manual-dropdown-container .dropdown-menu {
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 1000;
            display: none;
            min-width: 200px;
            padding: 0.5rem 0;
            margin: 0;
            background-color: #fff;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }

        .manual-dropdown-container.show .dropdown-menu {
            display: block;
        }

        .dropdown-item {
            display: block;
            width: 100%;
            padding: 0.5rem 1rem;
            clear: both;
            font-weight: 400;
            color: #212529;
            text-align: inherit;
            text-decoration: none;
            white-space: nowrap;
            background-color: transparent;
            border: 0;
            cursor: pointer;
        }

        .dropdown-item:hover {
            color: #1e2125;
            background-color: #e9ecef;
        }

        /* Parent row styling - Light blue background like Amazon */
        .parent-row {
            background-color: #fffef2 !important;
            font-weight: bold !important;
        }

        .tabulator-row.parent-row {
            background-color: #fffef2 !important;
            font-weight: bold !important;
        }

        /* Push price button styling — compact icon to save column space */
        #ovl30DetailsModal .push-price-btn,
        .push-price-btn {
            font-size: 10px;
            padding: 1px 4px;
            line-height: 1;
            white-space: nowrap;
            min-width: 0;
            width: 22px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        
        #ovl30DetailsModal .push-price-btn i,
        .push-price-btn i {
            font-size: 10px;
            line-height: 1;
        }
        
        .hist-dd .dropdown-toggle { font-weight: 600; font-size: 12px; white-space: nowrap; }
        .hist-dd .dropdown-toggle .hist-count { font-weight: 700; }
        .hist-dd-menu { padding: 4px; min-width: 190px; }
        .hist-dd-item { display: flex; align-items: center; gap: 7px; margin: 0; padding: 6px 10px; border-radius: 4px;
            font-size: 13px; font-weight: 600; cursor: pointer; user-select: none; white-space: nowrap; }
        .hist-dd-item:hover { background: #f1f3f5; }
        .hist-dd-item:has(input:checked) { background: #e7f0ff; }
        .hist-dd-item input { margin: 0; cursor: pointer; }
        .hist-dd-item .hist-count { margin-left: auto; padding-left: 14px; font-weight: 700; color: #495057; }
        .push-price-btn:disabled {
            cursor: not-allowed;
            opacity: 0.7;
        }

        /* Chart modal stacks above OV L30 only when both are open (set via JS — do not raise all backdrops) */
        #pricingMasterChartModal.pi-chart-over-ovl30 { z-index: 1085; }

        #ovl30DetailsModal .table td:has(.push-price-btn),
        #ovl30DetailsModal .table td.ovl30-push-cell {
            width: 36px;
            max-width: 40px;
            padding: 2px !important;
        }
        #ovl30DetailsModal .ovl30-sprice-suggest-btn,
        #ovl30DetailsModal .ovl30-bulk-push-btn,
        #ovl30DetailsModal .push-price-btn {
            margin: 0 auto;
        }

        #ovl30DetailsModal .lmp-add-btn {
            color: #28a745;
            font-size: 14px;
            line-height: 1;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        #ovl30DetailsModal .lmp-add-btn:hover {
            color: #1e7e34;
        }
        #lmpModal .lmp-add-form-box {
            border: 1px solid #dee2e6;
            border-radius: 6px;
            background: #f8fafc;
            padding: 8px 10px;
            margin-bottom: 10px;
        }
        #lmpModal .lmp-add-form-box .form-control,
        #lmpModal .lmp-add-form-box .form-select {
            font-size: 12px;
            height: 28px;
            padding: 2px 8px;
        }
        #lmpModal .lmp-add-form-box .btn {
            font-size: 12px;
            padding: 3px 10px;
        }
        
        /* Pushed By – green dot; full name + date on hover */
        .pushed-by-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: #28a745;
            cursor: default;
            vertical-align: middle;
        }

        /* Modal width - 95% of screen */
        .modal-xxl {
            max-width: 90% !important;
        }

        /* LMP Competitors – right-side drawer (full height, ~48% width) */
        #lmpModal {
            z-index: 1065;
        }
        #lmpModal .modal-dialog {
            position: fixed;
            top: 0;
            right: 0;
            left: auto;
            margin: 0;
            width: 72vw;      /* 1.5 × the old 48vw */
            max-width: 72vw;
            min-width: 780px;
            height: 100vh !important;
            max-height: 100vh !important;
            bottom: 0;
            transform: none;
        }
        @media (max-width: 768px) {
            #lmpModal .modal-dialog {
                width: 100vw;
                max-width: 100vw;
                min-width: 0;
            }
        }
        #lmpModal.fade .modal-dialog {
            transform: translateX(100%);
            transition: transform 0.25s ease-out;
        }
        #lmpModal.show .modal-dialog {
            transform: translateX(0);
        }
        #lmpModal .modal-content {
            height: 100vh;
            max-height: 100vh;
            border-radius: 0;
            border: none;
            border-left: 1px solid #cbd5e1;
            display: flex;
            flex-direction: column;
        }
        #lmpModal .modal-header {
            flex-shrink: 0;
            padding: 0.6rem 0.85rem;
        }
        #lmpModal .modal-title {
            font-size: 0.95rem;
            line-height: 1.3;
        }
        #lmpModal .modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
            padding: 0.6rem;
        }
        #lmpModal .table {
            font-size: 11px;
            margin-bottom: 0;
        }
        #lmpModal .table th,
        #lmpModal .table td {
            padding: 0.3rem 0.35rem;
            vertical-align: middle;
            white-space: nowrap;
        }
        #lmpModal .table img.lmp-thumb {
            height: 28px !important;
            width: 28px !important;
        }
        /* Channel icon + competitor product image columns (before Price) */
        #lmpModal .table td.lmp-ch-cell,
        #lmpModal .table td.lmp-img-cell { text-align: center; padding: 0.2rem; }
        #lmpModal .table td.lmp-ch-cell .lmp-channel-icon { width: 28px; height: 28px; font-size: 14px; margin: 0; }
        #lmpModal .table td.lmp-ch-cell .lmp-channel-icon.aliexpress,
        #lmpModal .table td.lmp-ch-cell .lmp-channel-icon.tiktok,
        #lmpModal .table td.lmp-ch-cell .lmp-channel-icon.bestbuy,
        #lmpModal .table td.lmp-ch-cell .lmp-channel-icon.macy,
        #lmpModal .table td.lmp-ch-cell .lmp-channel-icon.reverb { font-size: 11px; }
        #lmpModal .table img.lmp-prod-img { width: 56px; height: 56px; object-fit: contain; background: #fff; border-radius: 4px; border: 1px solid #e2e8f0; }
        #lmpModal .lmp-our-img { width: 46px; height: 46px; object-fit: contain; background: #fff; border-radius: 6px; padding: 2px; margin-right: 10px; flex-shrink: 0; }
        #lmpModal .lmp-channel-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            margin-bottom: 0.5rem;
        }
        #lmpModal .lmp-channel-filters .btn {
            font-size: 11px;
            padding: 2px 8px;
            line-height: 1.4;
        }
        #lmpModal .lmp-channel-filters .btn.active {
            font-weight: 600;
        }
        #lmpModal .lmp-lowest-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            margin-bottom: 0.5rem;
        }
        #lmpModal .lmp-channel-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            border-radius: 3px;
            font-size: 11px;
            flex-shrink: 0;
            margin-right: 4px;
        }
        #lmpModal .lmp-channel-icon.amazon {
            background: #ff9900;
            color: #111;
        }
        #lmpModal .lmp-channel-icon.ebay {
            background: #0064d2;
            color: #fff;
        }
        #lmpModal .lmp-channel-icon.google {
            background: #fff;
            color: #4285f4;
            border: 1px solid #dadce0;
        }
        #lmpModal tr.lmp-ignored-row {
            opacity: 0.55;
            background-color: #f1f3f5 !important;
        }
        #lmpModal tr.lmp-ignored-row .lmp-ps-cell,
        #lmpModal tr.lmp-ignored-row td {
            text-decoration: line-through;
        }
        #lmpModal tr.lmp-ignored-row td:last-child,
        #lmpModal tr.lmp-ignored-row td.text-center,
        #lmpModal tr.lmp-ignored-row .lmp-ignore-cb {
            text-decoration: none;
        }
        #lmpModal .lmp-ignore-cb {
            cursor: pointer;
            width: 16px;
            height: 16px;
        }
        /* Blue 5 Core reference row — same as /ebay-tabulator-view */
        #lmpModal .lmp-five-core-row,
        #lmpModal .lmp-five-core-row > td {
            background-color: #dbeafe !important;
            color: #1e3a8a;
            --bs-table-bg-type: #dbeafe;
            --bs-table-striped-bg: #dbeafe;
            --bs-table-hover-bg: #bfdbfe;
            font-weight: 600;
        }
        #lmpModal .lmp-five-core-row:hover > td {
            background-color: #bfdbfe !important;
        }
        #lmpModal .lmp-five-core-row .lmp-five-core-price {
            font-size: 14px;
            font-weight: 700;
        }
        #lmpModal .lmp-channel-icon.temu {
            background: #fb7701;
            color: #fff;
        }
        #lmpModal .lmp-channel-icon.aliexpress {
            background: #e43225;
            color: #fff;
            font-size: 9px;
            font-weight: 700;
        }
        #lmpModal .lmp-channel-icon.tiktok {
            background: #111;
            color: #fff;
            font-size: 9px;
            font-weight: 700;
        }
        #lmpModal .lmp-channel-icon.bestbuy {
            background: #0046be;
            color: #fff;
            font-size: 9px;
            font-weight: 700;
        }
        #lmpModal .lmp-channel-icon.macy {
            background: #e21a2c;
            color: #fff;
            font-size: 9px;
            font-weight: 700;
        }
        #lmpModal .lmp-channel-icon.reverb {
            background: #d9281d;
            color: #fff;
            font-size: 9px;
            font-weight: 700;
        }

        /* Parent expand icon - P column (glossy yellow play triangle) */
        .parent-sku-dot {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 16px;
            height: 16px;
            cursor: pointer;
            vertical-align: middle;
            line-height: 0;
            transition: transform 0.2s ease, filter 0.2s ease, opacity 0.2s ease;
            filter: drop-shadow(0 1px 1px rgba(180, 110, 0, 0.35));
        }
        .parent-sku-dot svg {
            width: 14px;
            height: 14px;
            display: block;
        }
        .parent-sku-dot:hover {
            filter: drop-shadow(0 2px 3px rgba(180, 110, 0, 0.45));
            transform: scale(1.08);
        }
        .parent-sku-dot.is-expanded {
            transform: rotate(90deg);
        }
        .parent-sku-dot.is-expanded:hover {
            transform: rotate(90deg) scale(1.08);
        }
        .parent-sku-dot.no-parent {
            cursor: default;
            opacity: 0.35;
            filter: grayscale(1) drop-shadow(none);
        }
        .parent-sku-dot.no-parent:hover {
            transform: none;
            filter: grayscale(1) drop-shadow(none);
        }

        /* SKU column — keep long SKUs inside the cell (do not overwrite Details) */
        .pricing-master-sku-wrap {
            display: flex;
            align-items: flex-start;
            gap: 6px;
            max-width: 100%;
            min-width: 0;
            overflow: hidden;
        }
        .pricing-master-sku-text {
            flex: 1 1 auto;
            min-width: 0;
            overflow: hidden;
            overflow-wrap: anywhere;
            word-break: break-word;
            white-space: normal;
            line-height: 1.25;
            cursor: default;
        }
        .pricing-master-sku-wrap .copy-sku-btn {
            flex: 0 0 auto;
            margin-left: 0 !important;
        }
        .tabulator .tabulator-cell.pricing-master-sku-col {
            overflow: hidden;
        }

        /* Row selection checkboxes */
        .row-select-cb, .select-all-cb {
            cursor: pointer;
            width: 16px;
            height: 16px;
        }

        /* Summary header bar */
        .summary-header-bar {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            font-size: 14px;
        }
        .summary-item {
            color: #495057;
        }
        .summary-item strong {
            color: #212529;
            margin-right: 4px;
        }
        .summary-chart-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 13px;
            color: #212529;
            background-color: #fff;
            border: 1px solid #dee2e6;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 0.15s, border-color 0.15s, box-shadow 0.15s;
        }
        .summary-chart-badge:hover {
            background-color: #f8f9fa;
            border-color: #ff9c00;
            box-shadow: 0 1px 4px rgba(255, 156, 0, 0.2);
        }
        .summary-chart-badge .summary-badge-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .summary-chart-badge .summary-badge-value {
            font-weight: 700;
        }
        .summary-badge-only {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 13px;
            color: #212529;
            background-color: #fff;
            border: 1px solid #dee2e6;
        }
        .summary-badge-only .summary-badge-value {
            font-weight: 700;
        }

        /* Metric history modal — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #pricingMasterChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #pricingMasterChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #pricingMasterChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }

        /* Label column (Shipping Master) — blue dot only; modal matches /sales-order-fulfillment */
        .tabulator .tabulator-header .tabulator-col.pi-label-col {
            background: #cfe2ff !important;
        }
        .pi-label-cell {
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .pi-label-dims-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #6c8cff;
            box-shadow: 0 0 0 2px rgba(108, 140, 255, 0.22);
            cursor: pointer;
            flex-shrink: 0;
            vertical-align: middle;
            border: none;
            padding: 0;
        }
        .pi-label-dims-dot:hover {
            box-shadow: 0 0 0 3px rgba(108, 140, 255, 0.4);
        }
        #piLabelDimsModal .modal-dialog {
            max-width: min(1600px, 96vw);
            width: 96vw;
            margin: 1rem auto;
        }
        #piLabelDimsModal .modal-header {
            padding: 1rem 1.5rem;
            background: #cfe2ff;
            border-bottom-color: #9ec5fe;
        }
        #piLabelDimsModal .modal-title {
            font-size: 1.5rem;
            color: #084298;
        }
        #piLabelDimsModal .modal-body {
            padding: 1.5rem 1.75rem;
            font-size: 1.15rem;
        }
        #piLabelDimsModal .modal-footer {
            padding: 1rem 1.5rem;
        }
        #piLabelDimsModal .modal-footer .btn {
            font-size: 1rem;
            padding: 0.5rem 1.25rem;
        }
        #piLabelDimsModal .pi-label-sku-row {
            display: flex;
            align-items: flex-start;
            gap: 1.25rem;
            margin-bottom: 1.25rem;
            flex-wrap: wrap;
        }
        #piLabelDimsModal .pi-label-type-right {
            margin-left: auto;
            text-align: right;
            font-size: 2rem;
            line-height: 1.3;
            white-space: nowrap;
            padding-top: 0.15rem;
        }
        #piLabelDimsModal .pi-label-type-right .text-muted {
            font-size: 2rem;
            color: #64748b !important;
        }
        #piLabelDimsModal #pi-label-dims-type {
            font-size: 2rem;
            font-weight: 700;
        }
        #piLabelDimsModal .pi-label-sku-img {
            width: 120px;
            height: 120px;
            object-fit: contain;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            background: #f8f9fa;
            flex-shrink: 0;
        }
        #piLabelDimsModal .pi-label-sku-img.is-missing {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #adb5bd;
            font-size: 0.85rem;
        }
        #piLabelDimsModal .pi-label-sku-meta {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            min-width: 0;
            flex: 1;
        }
        #piLabelDimsModal .pi-label-sku-line {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            flex-wrap: wrap;
        }
        #piLabelDimsModal .pi-label-sku-label {
            color: #64748b;
            font-size: 1rem;
        }
        #piLabelDimsModal #pi-label-dims-sku {
            font-size: 2.55rem;
            font-weight: 700;
            color: #0f766e;
            word-break: break-word;
            line-height: 1.2;
        }
        #piLabelDimsModal .pi-sku-copy {
            border: none;
            background: #f1f5f9;
            color: #475569;
            width: 36px;
            height: 36px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
            padding: 0;
            font-size: 1rem;
        }
        #piLabelDimsModal .pi-sku-copy:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        #piLabelDimsModal .pi-sku-copy.copied {
            background: #d1e7dd;
            color: #0f5132;
        }
        #piLabelDimsModal .pi-label-dims-table {
            font-size: 1.15rem;
            margin-bottom: 0;
        }
        #piLabelDimsModal .pi-label-dims-table th,
        #piLabelDimsModal .pi-label-dims-table thead th,
        #piLabelDimsModal .pi-label-dims-table > :not(caption) > * > th {
            font-weight: 700;
            text-align: center;
            white-space: nowrap;
            font-size: 1rem;
            text-transform: lowercase;
            color: #000;
            vertical-align: middle;
            padding: 0.85rem 0.75rem;
            --bs-table-bg: #fffef2;
            --bs-table-accent-bg: #fffef2;
            background-color: #fffef2 !important;
        }
        #piLabelDimsModal .pi-label-dims-table th.pi-dim-decl {
            --bs-table-bg: #f8d7da;
            --bs-table-accent-bg: #f8d7da;
            background-color: #f8d7da !important;
        }
        #piLabelDimsModal .pi-label-dims-table td {
            text-align: center;
            vertical-align: middle;
            padding: 1rem 0.75rem;
            font-size: 1.25rem;
        }
        /* CP$ / FRG / LP (Product Master) — blue header bar like PM */
        #piLabelDimsModal .pi-label-cost-table {
            font-size: 1.15rem;
            margin-bottom: 1rem;
        }
        #piLabelDimsModal .pi-label-cost-table th {
            font-weight: 700;
            text-align: center;
            white-space: nowrap;
            font-size: 1rem;
            text-transform: uppercase;
            color: #fff !important;
            vertical-align: middle;
            padding: 0.65rem 0.75rem;
            background: linear-gradient(180deg, #4a90d9 0%, #2c6fbb 100%) !important;
            border-color: #2c6fbb !important;
        }
        #piLabelDimsModal .pi-label-cost-table td {
            text-align: center;
            vertical-align: middle;
            padding: 0.85rem 0.75rem;
            font-size: 1.25rem;
            font-weight: 600;
        }

    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Price Increase',
        'sub_title' => 'Price Increase Data with Editable SPRICE',
    ])
    <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 9999;"></div>

    <!-- Channels (from Channel Master) grouped by type, 4 columns -->
    <div class="modal fade" id="channelsListModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-store me-2"></i> Channels
                        <small class="text-muted ms-2">({{ collect($channelsByType ?? [])->flatten()->count() }})</small>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    @if (empty($channelsByType))
                        <div class="text-muted text-center py-3">No channels found.</div>
                    @else
                        <div class="row g-3 row-cols-1 row-cols-sm-2 row-cols-lg-6">
                            @foreach ($channelsByType as $type => $names)
                                <div class="col">
                                    <div class="border rounded h-100">
                                        <div class="px-3 py-2 bg-light border-bottom fw-bold d-flex justify-content-between">
                                            <span>{{ $type }}</span>
                                            <span class="badge bg-secondary">{{ count($names) }}</span>
                                        </div>
                                        <ul class="list-unstyled mb-0 px-3 py-2 small">
                                            @foreach ($names as $name)
                                                <li class="py-1">{{ $name }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    
    <!-- Remark History Modal -->
    <div class="modal fade" id="remarkHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #6c757d;">
                    <h5 class="modal-title text-white">
                        <i class="fas fa-history me-2"></i> 
                        Remark History - <span id="historySkuName"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead style="background-color: #6c757d; color: white;">
                                <tr>
                                    <th style="width: 50%;">Remark</th>
                                    <th>User</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="remarkHistoryTableBody">
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No remarks yet</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- OV L30 Details Modal -->
    <div class="modal fade" id="ovl30DetailsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xxl">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-title d-flex align-items-center justify-content-between w-100 gap-2 flex-wrap pe-2">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            <i class="fas fa-layer-group text-primary"></i>
                            <img id="modalSkuThumb" class="ovl30-sku-thumb" alt="" style="display:none;" onerror="this.style.display='none'">
                            <span id="modalSkuName" class="ovl30-header-sku text-truncate">SKU</span>
                            <div class="btn-group align-items-center ovl30-sku-play-group" role="group"
                                aria-label="Sibling SKU playback" title="Walk child SKUs under the same parent (respects current table filters)">
                                <button type="button" id="modal-sku-prev" class="btn btn-sm btn-light rounded-circle shadow-sm"
                                    title="Previous sibling SKU" disabled>
                                    <i class="fas fa-step-backward"></i>
                                </button>
                                <button type="button" id="modal-sku-play" class="btn btn-sm btn-primary rounded-circle shadow-sm mx-1"
                                    title="Play: auto-advance to next sibling SKU (same parent, filtered order)">
                                    <i class="fas fa-play"></i>
                                </button>
                                <button type="button" id="modal-sku-pause" class="btn btn-sm btn-primary rounded-circle shadow-sm mx-1" style="display:none;"
                                    title="Pause sibling SKU auto-advance">
                                    <i class="fas fa-pause"></i>
                                </button>
                                <button type="button" id="modal-sku-next" class="btn btn-sm btn-light rounded-circle shadow-sm"
                                    title="Next sibling SKU" disabled>
                                    <i class="fas fa-step-forward"></i>
                                </button>
                                <span id="modal-sku-play-pos" class="ms-1" title="Position in sibling queue">-</span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="ovl30-stat pricing-master-chart-link" id="modal-header-inv-badge"
                                data-metric="inv" data-sku="" data-parent=""
                                title="View Inv graph (Rolling L30)">
                                INV <strong id="modal-header-inv">0</strong>
                            </span>
                            <span class="ovl30-stat pricing-master-chart-link" id="modal-header-l30-badge"
                                data-metric="ov_l30" data-sku="" data-parent=""
                                title="View OV L30 graph (Rolling L30)">
                                L30 <strong id="modal-header-l30">0</strong>
                            </span>
                            <span class="ovl30-stat pricing-master-chart-link" id="modal-header-dil-badge"
                                data-metric="dil" data-sku="" data-parent=""
                                title="View DIL history (Rolling L30)">
                                Dil% <strong id="modal-header-dil">0%</strong>
                            </span>
                            <span class="ovl30-tool-group py-0">
                                <label for="modal-group-select" class="mb-0">Type</label>
                                <select id="modal-group-select" class="form-select form-select-sm modal-type-select" style="width: auto; min-width: 78px; height: 28px; font-size: 12px;"
                                    title="Show only the channels of this Type (the Type column)">
                                    <option value="">All</option>
                                    <option value="b2c">B2C</option>
                                    <option value="b2c w/o">B2C W/o</option>
                                    <option value="b2b">B2B</option>
                                    <option value="b2b w/o">B2B W/o</option>
                                    <option value="c2c">C2C</option>
                                    <option value="hs">Hs</option>
                                </select>
                            </span>
                            <button type="button" id="modal-header-lmp-link" class="btn btn-sm btn-outline-primary"
                                title="View LMP competitors" style="height: 28px;">
                                <i class="fas fa-search"></i> LMP
                            </button>
                            <div class="btn-group">
                                <button type="button" id="modal-price-pct-btn" class="btn btn-sm btn-primary dropdown-toggle"
                                    data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false"
                                    title="Price change mode">
                                    <i class="fas fa-percent"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" id="modal-price-pct-dropdown">
                                    <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                                    <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-primary"></i> Increase</a></li>
                                    <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                                    <li><a class="dropdown-item" href="#" data-mode="clear"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times text-muted"></i> Cancel</a></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div id="modal-discount-input-container" class="ovl30-toolbar" style="display: none;">
                    <span id="modal-selected-channels-count" class="fw-semibold small text-muted">(select channels)</span>
                    <span id="modal-discount-input-label" class="text-muted small">By how much:</span>
                    <span id="modal-discount-type-select-wrap">
                        <select id="modal-discount-type-select" class="form-select form-select-sm" style="width: 120px; height: 28px;">
                            <option value="percentage">Percentage</option>
                            <option value="value">Value ($)</option>
                        </select>
                    </span>
                    <input type="text" id="modal-discount-percentage-input" class="form-control form-control-sm"
                        inputmode="decimal" placeholder="e.g. 10 or 2.50" autocomplete="off" style="width: 110px; height: 28px;">
                    <button type="button" id="modal-apply-discount-btn" class="btn btn-sm btn-primary">
                        <i class="fas fa-check"></i> Apply
                    </button>
                    <button type="button" id="modal-select-all-channels-btn" class="btn btn-sm btn-outline-secondary">
                        Select all editable
                    </button>
                    <span class="ovl30-tool-group py-0">
                        <label for="modal-group-select-bar" class="mb-0">Type</label>
                        <select id="modal-group-select-bar" class="form-select form-select-sm modal-type-select" style="width: auto; min-width: 78px; height: 28px; font-size: 12px;"
                            title="Show only the channels of this Type (the Type column)">
                            <option value="">All</option>
                            <option value="b2c">B2C</option>
                            <option value="b2c w/o">B2C W/o</option>
                            <option value="b2b">B2B</option>
                            <option value="b2b w/o">B2B W/o</option>
                            <option value="c2c">C2C</option>
                            <option value="hs">Hs</option>
                        </select>
                    </span>
                </div>
                <div id="modal-target-controls" class="ovl30-toolbar">
                    <div class="form-check"
                        title="When checked: SPRICE, CPN $, CPN %, DSC, STD→SPRICE and Same $ use the same rules on all sibling SKUs under this parent (incl. INV 0). Preference remembered per SKU. Never applies 0.">
                        <input class="form-check-input" type="checkbox" id="modal-siblings-apply-cb">
                        <label class="form-check-label" for="modal-siblings-apply-cb">
                            Siblings
                            <span id="modal-siblings-count" class="text-muted fw-normal"></span>
                        </label>
                    </div>
                    <div class="ovl30-tool-group"
                        title="Siblings addition ($): every sibling gets this SKU's price + this amount (e.g. 7.44 + 0.01 = 7.45). Saved automatically with the Siblings tick, per SKU.">
                        <label for="modal-sprice-bump-input">+$ SPRICE</label>
                        <input type="number" id="modal-sprice-bump-input" class="form-control form-control-sm text-end"
                            placeholder="0" step="0.01" style="width: 58px;"
                            title="Added to the price of every sibling (7.44 + 0.01 → siblings 7.45). Saved automatically (per SKU).">
                        <small id="modal-siblings-save-note" class="text-success" style="min-width:12px;"></small>
                    </div>
                    <div class="ovl30-tool-group ovl30-tool-group-sp"
                        title="STD PRC for all marketplaces.">
                        <label for="modal-std-sp-input">STD PRC</label>
                        <input type="number" id="modal-std-sp-input" class="form-control form-control-sm text-end fw-bold"
                            placeholder="0.00" step="0.01" min="0.01" style="width: 72px;"
                            title="STD PRC — Apply uses STD PRC as SPRICE (channel rules).">
                        <button type="button" id="modal-apply-std-prc-btn" class="btn btn-sm btn-success"
                            title="Save STD PRC and apply it as SPRICE (channel rules)"
                            aria-label="Apply STD PRC">
                            <i class="fas fa-check"></i>
                        </button>
                        
                    </div>
                    <div class="ovl30-tool-group"
                        title="SPRICE for every channel (saved automatically). Separate from STD PRC. Doba −25%; TopDawg/Faire/SB2B = (price × marketplace%) − Ship; Purchase = (price × 1.15) − Ship.">
                        <label for="modal-sprice-same-input">SPRICE $</label>
                        <input type="number" id="modal-sprice-same-input" class="form-control form-control-sm text-end"
                            placeholder="19.99" step="0.01" min="0.01" style="width: 72px;"
                            title="SPRICE — saved automatically as you type. Does not change STD PRC. Doba −25%; TopDawg/Faire/SB2B = (price×marketplace%)−Ship; Purchase = (price×1.15)−Ship">
                        <button type="button" id="modal-apply-sprice-same-btn" class="btn btn-sm btn-outline-success"
                            title="Push All — fills every channel by its column rule, then saves and pushes them (same as Channels ▸ Push All)" aria-label="Push all channels with this SPRICE">
                            <i class="fas fa-check"></i>
                        </button>
                        <span id="modal-same-sprice-metrics" class="spm-wrap"></span>
                    </div>
                    <button type="button" id="modal-clear-all-sprice-btn" class="btn btn-sm"
                        title="Clear SPRICE on every marketplace for this SKU (this SKU only — siblings never get 0)">
                        <i class="fas fa-eraser"></i> Clear Sprice
                    </button>
                    <button type="button" id="modal-channels-push-btn" class="btn btn-sm btn-outline-primary"
                        title="Suggested price per channel (grouped by type) with push buttons">
                        <i class="fas fa-store"></i> Channels
                    </button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive ovl30-table-wrap">
                        <table class="table table-bordered table-hover mb-0" id="ovl30DetailsTable">
                            <colgroup>
                                <col class="ovl30-col-channel">
                                <col class="ovl30-col-type">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-icon">
                                <col class="ovl30-col-price">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-lmp">
                                <col class="ovl30-col-link">
                                <col class="ovl30-col-check">
                                <col class="ovl30-col-sprice">
                                <col class="ovl30-col-push">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-num">
                                <col class="ovl30-col-history">
                            </colgroup>
                            <thead>
                                <tr class="modal-vertical-header">
                                    <th class="ovl30-sortable" data-sort="marketplace" data-dir="asc" title="Marketplace"><span>Channel</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-type-th ovl30-sortable" data-sort="type" data-dir="asc" title="Channel type — same grouping as the Channels modal (B2C, B2C W/o = B2C without ship, B2B, B2B W/o = B2B without ship, C2C, Hs = High Shipping)"><span>Type</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="l30" data-dir="desc" title="L30 Sold"><span>L30</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="miss" data-dir="desc" title="Missing Listings – click dot to view channels with no price"><span>Miss</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="price" data-dir="desc" title="Price"><span>Price</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="views" data-dir="desc" title="Views"><span>Views</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="cvr" data-dir="desc" title="CVR%"><span>CVR</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="groi" data-dir="desc" title="GROI% = (Price × Margin − LP − Ship) ÷ LP × 100"><span>GROI</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="gpft" data-dir="desc" title="GPFT%"><span>GPFT</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="nroi" data-dir="desc" title="NROI% = (Gross Profit − Ads $) ÷ LP × 100"><span>NROI</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="npft" data-dir="desc" title="NPFT%"><span>NPFT</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable ovl30-metric-col" data-sort="ad" data-dir="asc" title="Ads% from All Marketplace Master"><span>Ads</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-review-col ovl30-sortable" data-sort="review" data-dir="desc" title="Rating ★ and review count for this channel"><span>Review</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="lmp" data-dir="desc" title="Lowest Marketplace Price"><span>LMP</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="link" data-dir="desc" title="Listing links"><span>Link</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-select-th ovl30-sortable" data-sort="sel" data-dir="desc" title="Select channels (respects Type filter) — click the header to sort selected first">
                                        <input type="checkbox" id="ovl30-select-all-cb" title="Select as per filter">
                                    </th>
                                    <th class="ovl30-sortable" data-sort="sprice" data-dir="desc" title="Suggested Price"><span>SPRICE</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-bulk-push-th ovl30-sortable" data-sort="push" data-dir="desc" title="Bulk push SPRICE to selected / visible marketplaces">
                                        <button type="button" class="btn btn-sm btn-primary ovl30-bulk-push-btn" id="ovl30-bulk-push-btn"
                                            title="Bulk Push — pushes SPRICE marketplace-wise (selected channels, or all visible if none selected)">
                                            <i class="fas fa-upload"></i>
                                        </button>
                                    </th>
                                    <th class="ovl30-sortable" data-sort="sroi" data-dir="desc" title="SROI%"><span>SROI</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="snroi" data-dir="desc" title="SNROI% = (SPRICE × Margin − LP − Ship − SPRICE × Ads%) ÷ LP × 100"><span>SNROI</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="sgpft" data-dir="desc" title="SGPFT%"><span>SGPFT</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="spft" data-dir="desc" title="SPFT%"><span>SPFT</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                    <th class="ovl30-sortable" data-sort="hist" data-dir="desc" title="Push history — date, price, user for this marketplace"><span>Hist</span><i class="ovl30-sort-icon fas fa-sort ms-1"></i></th>
                                </tr>
                                <tr class="modal-totals-row">
                                    <th><img id="modal-product-image" src="" alt="" style="width: 36px; height: 36px; max-width: 36px; max-height: 36px; object-fit: cover; border-radius: 4px; display: none;"></th>
                                    <th></th>
                                    <th class="text-end">
                                        <span id="modal-total-l30">0</span>
                                        <i class="fas fa-circle pricing-master-chart-link ms-1" id="modal-l30-chart-dot"
                                            data-metric="ov_l30" data-sku="" data-current-value=""
                                            style="cursor:pointer;color:#28a745;font-size:8px;vertical-align:middle;"
                                            title="View L30 history (Rolling L30)"></i>
                                    </th>
                                    <th class="text-center">
                                        <span class="missing-l-dot" data-sku=""
                                            style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#dc3545;cursor:pointer;border:1px solid #a00211;"
                                            title="View missing listings for this SKU"></span>
                                    </th>
                                    <th class="text-end">
                                        <span id="modal-total-price">$0.00</span>
                                        <i class="fas fa-circle pricing-master-chart-link ms-1" id="modal-price-chart-dot"
                                            data-metric="price" data-sku=""
                                            style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;"
                                            title="View Price history (Rolling L30)"></i>
                                    </th>
                                    <th class="text-end ovl30-metric-col" id="modal-total-views">0</th>
                                    <th class="text-end ovl30-metric-col">
                                        <span id="modal-avg-cvr">0%</span>
                                        <i class="fas fa-circle pricing-master-chart-link ms-1" id="modal-cvr-chart-dot"
                                            data-metric="cvr" data-sku=""
                                            style="cursor:pointer;color:#ff9c00;font-size:8px;vertical-align:middle;"
                                            title="View CVR history (Rolling L30)"></i>
                                    </th>
                                    <th class="text-end ovl30-metric-col" id="modal-avg-groi">0%</th>
                                    <th class="text-end ovl30-metric-col" id="modal-avg-gpft">0%</th>
                                    <th class="text-end ovl30-metric-col" id="modal-avg-nroi">0%</th>
                                    <th class="text-end ovl30-metric-col" id="modal-avg-npft">0%</th>
                                    <th class="text-end ovl30-metric-col" id="modal-avg-ad">0%</th>
                                    <th class="ovl30-review-col"></th>
                                    <th></th>
                                    <th></th>
                                    <th></th>
                                    <th class="text-end" id="modal-avg-sprice">$0.00</th>
                                    <th></th>
                                    <th class="text-end" id="modal-avg-sroi">0%</th>
                                    <th class="text-end" id="modal-avg-snroi">0%</th>
                                    <th class="text-end" id="modal-avg-sgpft">0%</th>
                                    <th class="text-end" id="modal-avg-spft">0%</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="ovl30DetailsTableBody">
                                <!-- Table rows will be populated dynamically -->
                                <tr>
                                    <td colspan="23" class="text-center text-muted py-4">No data available</td>
                                </tr>
                            </tbody>
                        </table>

                    
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Channels by type: suggested price per channel + push (opened from the SKU modal) -->
    <script>window.PI_CHANNELS_BY_TYPE = @json($channelsByType ?? []);</script>
    <script>window.PI_CHANNEL_LOGOS = @json($channelLogos ?? new \stdClass());</script>
    <div class="modal fade" id="ovl30ChannelsPushModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 96vw;">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-store me-2"></i> Channels — Suggested Price
                        <small class="text-muted ms-2" id="chpush-sku"></small>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="chpush-body"></div>
                <div class="modal-footer justify-content-between">
                    <small class="text-muted">Prefilled from each channel's saved SPRICE. Prices you type are saved automatically (not pushed) — push per channel, per column or push all to send them live. Blank = no saved price yet (or the channel has no row for this SKU).</small>
                    <small id="chpush-save-note" class="ms-2 fw-semibold text-success"></small>
                    <button type="button" id="chpush-all-btn" class="btn btn-primary">
                        <i class="fas fa-upload me-1"></i> Push All
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Channels NOT updated for a SKU (red count in the Hist column) -->
    <div class="modal fade" id="piSkuFailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:#dc3545;color:#fff;">
                    <h6 class="modal-title mb-0">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Channels not updated — <span id="piSkuFailTitle"></span>
                    </h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-2">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th class="piskufail-sku-col">SKU</th>
                                    <th>Channel</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-center">Tries</th>
                                    <th>Last try</th>
                                    <th>Reason</th>
                                    <th class="text-center" title="Done = the action needed for this channel was completed (e.g. the listing task); Awaited = still waiting (automatic hourly retry / listing task open)">Action</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="piSkuFailBody">
                                <tr><td colspan="8" class="text-center text-muted py-3">Loading…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-1">
                    <small class="text-muted me-auto">Failed pushes are retried every hour automatically.</small>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- OV L30 Push History (per marketplace) -->
    <div class="modal fade" id="ovl30PushHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:#5FA6AA;color:#fff;">
                    <h6 class="modal-title mb-0">
                        <i class="fas fa-history me-2"></i>
                        Push History — <span id="ovl30PushHistoryMarketplace">Channel</span>
                        <span class="fw-normal opacity-75"> / <span id="ovl30PushHistorySku"></span></span>
                    </h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-2">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Marketplace</th>
                                    <th class="text-end">Price</th>
                                    <th>User</th>
                                </tr>
                            </thead>
                            <tbody id="ovl30PushHistoryBody">
                                <tr><td colspan="4" class="text-center text-muted py-3">No push history</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-1">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Missing L – Channels with Price Modal -->
    <div class="modal fade" id="missingLModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #e2e8f0; color: #0f172a;">
                    <h5 class="modal-title">
                        <i class="fas fa-exclamation-triangle me-2" style="color:#dc3545;"></i> Missing Listings &mdash; <span id="missingLSkuName" style="font-weight:bold;"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0" id="missingLTable">
                            <thead style="background-color: #e2e8f0; color: #0f172a;">
                                <tr>
                                    <th>Channel</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center">Listed</th>
                                    <th class="text-end">L30</th>
                                </tr>
                            </thead>
                            <tbody id="missingLTableBody">
                                <tr><td colspan="4" class="text-center text-muted py-4">No data.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Amz SPRICE Table Modal -->
    <div class="modal fade" id="amazonSpriceTableModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #232f3e; color: white;">
                    <h5 class="modal-title">
                        <i class="fas fa-table me-2"></i> Amz SPRICE Table
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0" id="amazonSpriceTableModalTable">
                            <thead style="background-color: #232f3e; color: white;">
                                <tr>
                                    <th>SKU</th>
                                    <th class="text-end">SPRICE</th>
                                    <th class="text-end">Amz Margin</th>
                                    <th class="text-end">SGPFT%</th>
                                    <th class="text-end">SPFT%</th>
                                    <th class="text-end">SROI%</th>
                                    <th class="text-end">Avg PFT%</th>
                                    <th>Updated At</th>
                                </tr>
                            </thead>
                            <tbody id="amazonSpriceTableModalBody">
                                <tr><td colspan="8" class="text-center text-muted py-4">Load data using the button below.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- LMP Competitors Modal – right-side drawer (Amz + eBay) -->
    <div class="modal fade" id="lmpModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <img id="lmpOurImage" class="lmp-our-img" alt="" style="display:none;" onerror="this.style.display='none'">
                    <h5 class="modal-title mb-0">
                        <i class="fa fa-shopping-cart me-1"></i> LMP: <span id="lmpSku"></span>
                    </h5>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <button type="button" id="lmpPullApiBtn" class="btn btn-sm btn-light"
                            title="Pull live LMP prices from SerpApi (Amz / eBay / Google — same as pricing tabulators)">
                            <i class="fas fa-cloud-download-alt"></i> Pull
                        </button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">
                    <div id="lmpDataList">
                        <div class="text-center py-5 text-muted">
                            <div class="spinner-border text-primary me-2"></div>Loading competitors...
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Label details modal (Shipping Master) — same as /sales-order-fulfillment --}}
    <div class="modal fade" id="piLabelDimsModal" tabindex="-1" aria-labelledby="piLabelDimsModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-semibold mb-0" id="piLabelDimsModalLabel">Label details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="pi-label-sku-row">
                        <img id="pi-label-dims-img" class="pi-label-sku-img d-none" alt="SKU image" src="">
                        <div id="pi-label-dims-img-missing" class="pi-label-sku-img is-missing">No image</div>
                        <div class="pi-label-sku-meta">
                            <div class="pi-label-sku-line">
                                <span class="pi-label-sku-label">SKU:</span>
                                <code id="pi-label-dims-sku">—</code>
                                <button type="button" class="pi-sku-copy" id="pi-label-dims-sku-copy" title="Copy SKU" aria-label="Copy SKU">
                                    <i class="fas fa-copy" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div class="pi-label-type-right">
                            <span class="text-muted">Type:</span>
                            <span id="pi-label-dims-type" class="ms-1">—</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <span class="fw-semibold">Label Qty:</span>
                        <span id="pi-label-dims-qty" class="ms-1">—</span>
                    </div>
                    <div class="table-responsive mb-3">
                        <table class="table table-bordered pi-label-cost-table mb-0">
                            <thead>
                                <tr>
                                    <th title="Cost Price (Product Master)">CP$</th>
                                    <th title="Freight — Product Master FRGHT (CBM × 200)">FRG</th>
                                    <th title="Landed Price (Product Master)">LP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td id="pi-label-dims-cp">—</td>
                                    <td id="pi-label-dims-frg">—</td>
                                    <td id="pi-label-dims-lp">—</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered pi-label-dims-table">
                            <thead>
                                <tr>
                                    <th class="pi-dim-act">itm wt gw</th>
                                    <th class="pi-dim-act">item l in</th>
                                    <th class="pi-dim-act">item w in</th>
                                    <th class="pi-dim-act">item h in</th>
                                    <th class="pi-dim-decl">itm wt gw<br>decl</th>
                                    <th class="pi-dim-decl">item l in<br>decl</th>
                                    <th class="pi-dim-decl">item w in<br>decl</th>
                                    <th class="pi-dim-decl">item h in<br>decl</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td id="pi-label-dims-wt-act">—</td>
                                    <td id="pi-label-dims-l">—</td>
                                    <td id="pi-label-dims-w">—</td>
                                    <td id="pi-label-dims-h">—</td>
                                    <td id="pi-label-dims-wt-decl">—</td>
                                    <td id="pi-label-dims-l-decl">—</td>
                                    <td id="pi-label-dims-w-decl">—</td>
                                    <td id="pi-label-dims-h-decl">—</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Price Increase Rolling L30 Chart Modal (Inv, OV L30, Price, CVR) -->
    <div class="modal fade p-0" id="pricingMasterChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="pricingMasterChartModalTitle">Price Increase - Inv (Rolling L30)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="pricingMasterChartRangeSelect" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="pricingMasterChartContainer" style="height: 20vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="pricingMasterChart"></canvas>
                        </div>
                        <div id="pricingMasterChartRefPanel" style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="pricingMasterChartHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="pricingMasterChartMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="pricingMasterChartLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="pricingMasterChartLoading" class="text-center py-3">
                        <div class="spinner-border spinner-border-sm text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="pricingMasterChartNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No daily data for this SKU yet.</p>
                        <p class="text-muted small mb-0"><strong>Refresh this page (Price Increase)</strong> once so today’s SKU data is saved, then open the graph again.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="card shadow-sm">
            <!-- Header Bar - Totals (badges with chart links) -->
            <div class="summary-header-bar px-3 py-2 d-flex flex-wrap align-items-center gap-2 border-bottom">
                <a href="#" class="summary-chart-badge" data-metric="inv" data-aggregate="1" title="Click to view Inv line graph" style="--pb: #4361ee;">
                    <span class="summary-badge-dot" style="background-color: #4361ee;"></span>
                    <span><span class="pb-pre">Total </span>INV:</span>
                    <span class="summary-badge-value" id="total-inv-badge">0</span>
                </a>
                <a href="#" class="summary-chart-badge" data-metric="ov_l30" data-aggregate="1" title="Click to view OV L30 line graph" style="--pb: #28a745;">
                    <span class="summary-badge-dot" style="background-color: #28a745;"></span>
                    <span><span class="pb-pre">Total </span>OV L30:</span>
                    <span class="summary-badge-value" id="total-l30-badge">0</span>
                </a>
                <a href="#" class="summary-chart-badge" data-metric="dil" data-aggregate="1" title="Click to view DIL line graph" style="--pb: #0d6efd;">
                    <span class="summary-badge-dot" style="background-color: #0d6efd;"></span>
                    <span>DIL:</span>
                    <span class="summary-badge-value" id="avg-dil-badge">0%</span>
                </a>
                <a href="#" class="summary-chart-badge" data-metric="total_views" data-aggregate="1" title="Click to view Total Views line graph" style="--pb: #17a2b8;">
                    <span class="summary-badge-dot" style="background-color: #17a2b8;"></span>
                    <span><span class="pb-pre">Total </span>Views:</span>
                    <span class="summary-badge-value" id="total-views-badge">0</span>
                </a>
                <a href="#" class="summary-chart-badge" data-metric="cvr" data-aggregate="1" title="Click to view CVR line graph" style="--pb: #ff9c00;">
                    <span class="summary-badge-dot" style="background-color: #ff9c00;"></span>
                    <span>CVR:</span>
                    <span class="summary-badge-value" id="avg-cvr-badge">0%</span>
                </a>
                <a href="#" class="summary-chart-badge" data-metric="price" data-aggregate="1" title="Click to view Avg Price line graph" style="--pb: #e83e8c;">
                    <span class="summary-badge-dot" style="background-color: #e83e8c;"></span>
                    <span><span class="pb-pre">Avg </span>Price:</span>
                    <span class="summary-badge-value" id="avg-price-badge">$0.00</span>
                </a>
                <span class="summary-badge-only" title="Avg LMP" style="--pb: #6c757d;">
                    <span class="summary-badge-dot" style="background-color: #6c757d;"></span>
                    <span><span class="pb-pre">Avg </span>LMP:</span>
                    <span class="summary-badge-value" id="amz-lmp-badge">$0.00</span>
                </span>
                <span class="summary-badge-only" title="AVG LQS" style="--pb: #6f42c1;">
                    <span class="summary-badge-dot" style="background-color: #6f42c1;"></span>
                    <span><span class="pb-pre">AVG </span>LQS:</span>
                    <span class="summary-badge-value" id="avg-lqs-badge">-</span>
                </span>
                <span class="summary-badge-only pi-count-badge" style="--pb: #198754;" title="Hist: SKUs with a push date / all SKUs">
                    <span class="summary-badge-dot" style="background-color: #198754;"></span>
                    <span>Hist:</span>
                    <span class="summary-badge-value" id="hist-hdr-count"></span>
                </span>
                <span class="summary-badge-only pi-count-badge" style="--pb: #dc3545;" title="Push Pending: channels whose last price push did NOT go through (all SKUs)">
                    <span class="summary-badge-dot" style="background-color: #dc3545;"></span>
                    <span>Push Pending:</span>
                    <span class="summary-badge-value" id="pp-hdr-count" style="color:#dc3545;"></span>
                </span>
                <!-- SKU & Parent Search: fills the free space at the right of the badges row -->
                <input type="text" id="parent-search" class="form-control form-control-sm pi-search ms-auto" placeholder="Search Parent...">
                <input type="text" id="sku-search" class="form-control form-control-sm pi-search" placeholder="Search SKU...">
            </div>
            {{-- Red alert while at least one channel price push is still pending (retried hourly, e-mailed to software5@5core.com) --}}
            <div class="card-body py-3">
             
                <div id="pi-toolbar" class="d-flex align-items-center flex-wrap gap-2">
                    <span id="pi-pending-alert" role="alert" title="Click to see the pending pushes">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span id="pi-pending-alert-text" class="d-none"></span>
                        <span id="pi-pending-view-btn">View list</span>
                    </span>
                    <select id="inventory-filter" class="form-select form-select-sm"
                        style="width: 80px;" title="Inventory: All / = 0 / &gt; 0">
                        <option value="all">All</option>
                        <option value="zero">= 0</option>
                        <option value="more" selected>&gt; 0</option>
                    </select>

                    <!-- DIL Filter (Walmart-style dropdown) -->
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-light dropdown-toggle" type="button" id="dilFilterDropdown">
                            <span class="status-circle default"></span> DIL%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="dilFilterDropdown">
                            <li><a class="dropdown-item column-filter active" href="#" data-column="dil_percent" data-color="all">
                                    <span class="status-circle default"></span> All DIL</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="red">
                                    <span class="status-circle red"></span> Red (&lt;25%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="green">
                                    <span class="status-circle green"></span> Green (25-50%)</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="dil_percent" data-color="pink">
                                    <span class="status-circle pink"></span> Pink (50%+)</a></li>
                        </ul>
                    </div>

                    <!-- CVR Filter -->
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-light dropdown-toggle" type="button" id="cvrFilterDropdown">
                            <span class="status-circle default"></span> CVR
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="cvrFilterDropdown">
                            <li><a class="dropdown-item column-filter active" href="#" data-column="avg_cvr" data-range="all">
                                    <span class="status-circle default"></span> All CVR</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="0">
                                    <span class="status-circle red"></span> 0 to 0.00%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="0.01-1">
                                    <span class="status-circle red"></span> 0.01 - 1%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="1-2">
                                    <span class="status-circle yellow"></span> 1-2%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="2-3">
                                    <span class="status-circle yellow"></span> 2-3%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="3-4">
                                    <span class="status-circle green"></span> 3-4%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="0-4">
                                    <span class="status-circle default"></span> 0-4%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="4-7">
                                    <span class="status-circle green"></span> 4-7%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="7-13">
                                    <span class="status-circle green"></span> 7-13%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_cvr" data-range="10+">
                                    <span class="status-circle pink"></span> 10%+</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item column-filter" href="#" id="cvrCustomActiveItem" data-column="avg_cvr" data-range="custom" style="display:none;">
                                    <span class="status-circle default"></span> <span id="cvrCustomActiveLabel">Custom</span></a></li>
                            <li><a class="dropdown-item" href="#" id="cvrCustomOpen">
                                    <span class="status-circle default"></span> Custom range…</a></li>
                        </ul>
                    </div>

                    <!-- GPFT% Filter -->
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-light dropdown-toggle" type="button" id="gpftFilterDropdown">
                            <span class="status-circle default"></span> GPFT%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="gpftFilterDropdown">
                            <li><a class="dropdown-item column-filter active" href="#" data-column="avg_gpft" data-range="all">
                                    <span class="status-circle default"></span> All GPFT</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_gpft" data-range="lt-20">
                                    <span class="status-circle red"></span> ≤ 20%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_gpft" data-range="20-30">
                                    <span class="status-circle yellow"></span> 20-30%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_gpft" data-range="30-43">
                                    <span class="status-circle green"></span> 30-43%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_gpft" data-range="gt-43">
                                    <span class="status-circle magenta-bg"></span> ≥ 43%</a></li>
                        </ul>
                    </div>

                    <!-- NPFT% Filter -->
                    <div class="dropdown manual-dropdown-container">
                        <button class="btn btn-light dropdown-toggle" type="button" id="npftFilterDropdown">
                            <span class="status-circle default"></span> NPFT%
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="npftFilterDropdown">
                            <li><a class="dropdown-item column-filter active" href="#" data-column="avg_pft" data-range="all">
                                    <span class="status-circle default"></span> All NPFT</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_pft" data-range="lt-10">
                                    <span class="status-circle red"></span> ≤ 10%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_pft" data-range="10-20">
                                    <span class="status-circle yellow"></span> 10-20%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_pft" data-range="20-33">
                                    <span class="status-circle green"></span> 20-33%</a></li>
                            <li><a class="dropdown-item column-filter" href="#" data-column="avg_pft" data-range="gte-33">
                                    <span class="status-circle pink"></span> ≥ 33%</a></li>
                        </ul>
                    </div>

                    <!-- OV vs SW L30 (green = match, red = mismatch) -->
                    <select id="sw-l30-match-filter" class="form-select form-select-sm" style="width: 112px;"
                        title="SW L30: All rows, or Red only = rows where SW L30 does not match OV L30 (red text)">
                        <option value="all" selected>SW: All</option>
                        <option value="red">SW: Red</option>
                    </select>

                    <!-- High / Low switch: sorts the table by DIL% (off = High → Low, on = Low → High) -->
                    <div class="form-check form-switch pi-hl-switch d-flex align-items-center gap-2 mb-0 px-2 py-1 border rounded bg-white"
                        style="min-height: 31px;" title="Switch DIL% order: off = High → Low, on = Low → High">
                        <input class="form-check-input ms-0 mt-0" type="checkbox" role="switch" id="dil-high-low-switch" style="cursor:pointer;">
                        <label class="form-check-label mb-0" for="dil-high-low-switch" style="cursor:pointer; font-size: 13px; white-space: nowrap;">
                            <span class="pi-hl-short">H/L</span><span class="pi-hl-full">High / Low: <b id="dil-high-low-label">High → Low</b></span>
                        </label>
                    </div>

                    <!-- SKU/Parent Filter -->
                    <select id="sku-parent-filter" class="form-select form-select-sm" style="width: 150px;" title="Show: 📚 Both (SKU + Parent) / 🏷️ SKU only / 📁 Parent only" aria-label="SKU / Parent view">
                        <option value="both" title="Both (SKU + Parent)">📚 Both</option>
                        <option value="sku" title="SKU only">🏷️ SKU</option>
                        <option value="parent" title="Parent only" selected>📁 Parent</option>
                    </select>

                    <button type="button" id="channels-list-btn" class="btn btn-sm btn-primary" data-bs-toggle="modal"
                        data-bs-target="#channelsListModal" title="Channels — show all channels by type" aria-label="Channels">
                        <i class="fas fa-store"></i>
                    </button>

                    <!-- Push history (Hist column): default shows everything; hiding recent pushes is opt-in -->
                    <div id="push-history-blocks" class="dropdown hist-dd" title="Parent push history (Hist dot) — tick one or more">
                        <button type="button" id="push-history-dd-btn" class="btn btn-sm btn-outline-secondary dropdown-toggle"
                            data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Push history filter" aria-label="Push history">
                            <span id="push-history-dd-label"><i class="fas fa-history"></i></span>
                        </button>
                        <div class="dropdown-menu hist-dd-menu">
                            <label class="hist-dd-item" title="Every parent — nothing hidden"><input type="checkbox" value="all" class="form-check-input">
                                <span>History All</span> <b class="hist-count" data-count="all">0</b></label>
                            <label class="hist-dd-item" title="All children pushed; oldest last push 7 days ago or less"><input type="checkbox" value="green" class="form-check-input">
                                <i class="fas fa-circle" style="color:#28a745"></i> <span>&le; 7d</span> <b class="hist-count" data-count="green">0</b></label>
                            <label class="hist-dd-item" title="All children pushed; oldest last push 8–14 days ago"><input type="checkbox" value="yellow" class="form-check-input" checked>
                                <i class="fas fa-circle" style="color:#ffc107"></i> <span>7–14d</span> <b class="hist-count" data-count="yellow">0</b></label>
                            <label class="hist-dd-item" title="All children pushed; oldest last push more than 14 days ago"><input type="checkbox" value="red" class="form-check-input" checked>
                                <i class="fas fa-circle" style="color:#dc3545"></i> <span>&gt; 14d</span> <b class="hist-count" data-count="red">0</b></label>
                        </div>
                    </div>
                    <span id="push-history-total" class="badge bg-light text-dark border" style="font-size:12px;"
                        title="Parents where every child SKU has been pushed, out of all parents">Pushed 0 / 0</span>

                    <!-- Play → shows Pause, enables Next/Prev; Pause → back to normal, disables Next/Prev -->
                    <div class="btn-group align-items-center ms-1 cvr-play-group" role="group" aria-label="Parent playback">
                        <button type="button" id="play-backward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Previous parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-auto" class="btn btn-sm btn-primary rounded-circle shadow-sm me-1"
                            title="Play: walk parents in default order" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-pause" class="btn btn-sm btn-primary rounded-circle shadow-sm me-1" style="display: none;"
                            title="Pause: stop and show all rows" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-forward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Next parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>

                    <!-- NPFT Play: start from Lowest NPFT% (different color) -->
                    <div class="btn-group align-items-center ms-1 cvr-play-group cvr-play-npft" role="group" aria-label="Lowest NPFT% playback">
                        <button type="button" id="play-npft-backward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Previous: lower NPFT% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-npft-auto" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-npft-main"
                            title="Play Lowest NPFT%: walk parents starting from lowest Avg NPFT%" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-npft-pause" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-npft-main" style="display: none;"
                            title="Pause: stop NPFT playback and show all rows" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-npft-forward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Next: next higher NPFT% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>

                    <!-- Dil Play: start from Lowest Dil% (orange) -->
                    <div class="btn-group align-items-center ms-1 cvr-play-group cvr-play-dil" role="group" aria-label="Lowest Dil% playback">
                        <button type="button" id="play-dil-backward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Previous: lower Dil% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-dil-auto" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-dil-main"
                            title="Play Lowest Dil%: walk parents starting from lowest Dil%" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-dil-pause" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-dil-main" style="display: none;"
                            title="Pause: stop Dil% playback and show all rows" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-dil-forward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Next: next higher Dil% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>

                    <!-- CVR Play: start from Lowest CVR% (pink) -->
                    <div class="btn-group align-items-center ms-1 cvr-play-group cvr-play-cvr" role="group" aria-label="Lowest CVR% playback">
                        <button type="button" id="play-cvr-backward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Previous: lower CVR% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-cvr-auto" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-cvr-main"
                            title="Play Lowest CVR%: walk parents starting from lowest Avg CVR%" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-cvr-pause" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-cvr-main" style="display: none;"
                            title="Pause: stop CVR% playback and show all rows" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-cvr-forward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Next: next higher CVR% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>

                    <!-- GROI Play: start from Lowest GROI% (cyan) -->
                    <div class="btn-group align-items-center ms-1 cvr-play-group cvr-play-groi" role="group" aria-label="Lowest GROI% playback">
                        <button type="button" id="play-groi-backward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Previous: lower GROI% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-backward"></i>
                        </button>
                        <button type="button" id="play-groi-auto" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-groi-main"
                            title="Play Lowest GROI%: walk parents starting from lowest Avg GROI%" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-play"></i>
                        </button>
                        <button type="button" id="play-groi-pause" class="btn btn-sm rounded-circle shadow-sm me-1 cvr-play-groi-main" style="display: none;"
                            title="Pause: stop GROI% playback and show all rows" data-bs-toggle="tooltip" data-bs-placement="bottom">
                            <i class="fas fa-pause"></i>
                        </button>
                        <button type="button" id="play-groi-forward" class="btn btn-sm btn-light rounded-circle shadow-sm"
                            title="Next: next higher GROI% parent" data-bs-toggle="tooltip" data-bs-placement="bottom" disabled>
                            <i class="fas fa-step-forward"></i>
                        </button>
                    </div>

                    <!-- Column Visibility Dropdown (6-column layout; drag to reorder, copy / paste the layout) -->
                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Columns" aria-label="Columns">
                            <i class="fas fa-table-columns"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu">
                            <!-- Columns will be populated by JavaScript -->
                        </ul>
                    </div>
                    <button id="export-btn" class="btn btn-sm btn-info" title="Export CSV" aria-label="Export CSV">
                        <i class="fas fa-file-excel"></i>
                    </button>

                    {{-- Temu Clear/Push removed from outer toolbar — use OV L30 modal Temu push instead --}}
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="cvr-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <!-- Table body -->
                    <div id="cvr-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Pending channel price pushes (red alert on this page) --}}
    <!-- CVR custom range filter modal -->
    <div class="modal fade" id="cvrRangeModal" tabindex="-1" aria-hidden="true" style="z-index: 1075;">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0">Filter by CVR% range</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1" for="cvrRangeFrom">From (%)</label>
                            <input type="number" class="form-control form-control-sm" id="cvrRangeFrom" min="0" step="0.01" placeholder="e.g. 0">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1" for="cvrRangeTo">To (%)</label>
                            <input type="number" class="form-control form-control-sm" id="cvrRangeTo" min="0" step="0.01" placeholder="e.g. 4">
                        </div>
                    </div>
                    <div class="form-text">Inclusive. Leave one box empty for no lower / upper limit.</div>
                    <div class="text-danger small mt-1" id="cvrRangeError" style="display:none;"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="cvrRangeClear">Clear</button>
                    <button type="button" class="btn btn-sm btn-primary" id="cvrRangeApply">Apply</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="piPendingModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white py-2">
                    <h6 class="modal-title mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Price pushes still pending</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="small text-muted px-3 py-2 border-bottom">
                        These prices were not accepted by the channel. They are retried automatically every hour and
                        software5@5core.com is e-mailed. The alert disappears when every channel is pushed.
                    </div>
                    <table class="table table-sm table-striped mb-0 align-middle">
                        <thead><tr><th>SKU</th><th>Channel</th><th class="text-end">Price</th><th class="text-center">Tries</th><th>Last try</th><th>Reason</th><th></th></tr></thead>
                        <tbody id="pi-pending-body"></tbody>
                    </table>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-danger" id="pi-pending-retry-all"><i class="fas fa-redo me-1"></i>Retry now</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Audit modal — same tables/APIs as /amz-cvr-issues --}}
    @include('market-places.partials.amz_cvr_audit_modals')
@endsection

@section('script-bottom')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/amz-cvr-audit.js') }}"></script>
<script>
    window.__authUserName = @json(optional(auth()->user())->name ?? optional(auth()->user())->email ?? 'You');
    /** eBay / Temu / Temu2 take-home from marketplace_percentages */
    const MARKETPLACE_TAKEHOME = @json($ebayTakeHomeMap ?? []);
    /** Margin / ads rates for STD GROI/GPFT/GNROI/GNPFT — same saved formula as /std-pricing */
    window.stdPricingFormula = @json($stdFormula ?? ['margin' => 0.80, 'ads' => 0.10]);
    function marketplaceTakeHome(mp) {
        let key = String(mp || '').toLowerCase().replace(/\s+/g, '');
        if (!Object.prototype.hasOwnProperty.call(MARKETPLACE_TAKEHOME, key)) {
            if (key.indexOf('temu2') !== -1) key = 'temu2';
            else if (key.indexOf('temu') !== -1) key = 'temu';
        }
        if (!Object.prototype.hasOwnProperty.call(MARKETPLACE_TAKEHOME, key)) return 1;
        const t = Number(MARKETPLACE_TAKEHOME[key]);
        if (!isFinite(t)) return 1;
        return t > 1 ? t / 100 : t;
    }
    /**
     * ========================================
     * CVR MASTER - TABULATOR VIEW
     * ========================================
     * 
     * FEATURES:
     * - Display: Image, SKU, INV, OV L30, DIL%
     * - Color-coded DIL% (Red <25%, Green 25–50%, Pink 50%+)
     * - SKU-wise breakdown modal (click info icon on OV L30)
     * - Filters: Inventory, DIL%
     * - Export to CSV
     * 
     * BACKEND ENDPOINTS:
     * 1. GET /cvr-master-data-json - Main table data
     * 2. GET /cvr-master-breakdown?sku=... - Modal breakdown data
     * 3. GET/POST /cvr-master-column-visibility - Column visibility
     * ========================================
     */

    let table = null;

    /**
     * Temu / Temu2 — same as /temu-decrease:
     *   Full Price = (Base × 1.1364); +$2.99 if that ≤ $26.99
     *   S Recovery = SPRICE × 0.88
     *   SGPFT = (SPRICE × margin − LP − ship) / SPRICE
     *   SROI  = (S Recovery × margin − LP − ship) / LP
     *   Push base = SPRICE × 0.88, minus $2.99 when that is under $30
     */
    const TEMU_S_RECOVERY_RATE = 0.88;
    const TEMU_FULL_PRICE_MULT = 1.1364;
    // Temu Price from a base = the S PRC that pushes it: (base + $2.99) ÷ 0.88 while that stays under $30, else base ÷ 0.88
    // (exact inverse of temuPushBaseFromSprice, same as /new-temuone Price).
    function temuFullPriceFromBase(basePrice) {
        const b = parseFloat(basePrice) || 0;
        if (b <= 0) return 0;
        const recovery = (b + 2.99) < 30 ? b + 2.99 : b;
        return recovery / TEMU_S_RECOVERY_RATE;
    }
    function temuBaseFromFullPrice(full) {
        const f = parseFloat(full) || 0;
        if (!(f > 0)) return 0;
        const candidates = [(f - 2.99) / TEMU_FULL_PRICE_MULT, f / TEMU_FULL_PRICE_MULT];
        let best = 0;
        let bestErr = Infinity;
        candidates.forEach(function(base) {
            if (!(base > 0)) return;
            const rebuilt = temuFullPriceFromBase(base);
            const err = Math.abs(rebuilt - f);
            if (err < bestErr - 1e-6) {
                bestErr = err;
                best = base;
            } else if (Math.abs(err - bestErr) <= 1e-6 && base > best) {
                best = base;
            }
        });
        if (!(best > 0) || bestErr > 0.05) return 0;
        return best;
    }
    function temuBaseFromRPrice(rPrice) {
        const r = parseFloat(rPrice) || 0;
        if (r <= 0) return 0;
        if (r > 29.98) return r;
        const base = r - 2.99;
        return base > 0 ? base : r;
    }
    function temuFullPriceFromItem(item) {
        const base = parseFloat(item && (item.base_price || item.temu_base_price)) || 0;
        if (base > 0) return temuFullPriceFromBase(base);
        const price = parseFloat(item && item.price) || 0;
        return price > 0 ? temuFullPriceFromBase(temuBaseFromRPrice(price)) : 0;
    }
    function temuSuggestedPercents(sprice, margin, lp, ship, adsPct, isTemu2) {
        const s = parseFloat(sprice) || 0;
        const m = parseFloat(margin) || 0;
        const l = parseFloat(lp) || 0;
        const sh = parseFloat(ship) || 0;
        const ads = isTemu2 ? 0 : (parseFloat(adsPct) || 0);
        if (!(s > 0) || !(m > 0)) {
            return { sgpft: 0, sroi: 0, spft: 0, snroi: 0 };
        }
        const pftProfit = (s * m) - l - sh;
        const sProfit = (s * TEMU_S_RECOVERY_RATE * m) - l - sh;
        const sgpft = (pftProfit / s) * 100;
        const sroi = l > 0 ? (sProfit / l) * 100 : 0;
        const spft = ads === 100 ? sgpft : (sgpft - ads);
        const snroi = ads === 100 ? sroi : (sroi - ads);
        return { sgpft: sgpft, sroi: sroi, spft: spft, snroi: snroi };
    }
    /**
     * Push base for every Temu channel (Temu 1, 2, 3): (SPRICE × 0.88) − $2.99 when that is under $30, else SPRICE × 0.88.
     * Same as S Base Prc on /new-temuone, /new-temu2, /temu3-decrease and TemuShopifySalesService::newTemuoneSBasePrice().
     */
    function temuPushBaseFromSprice(sprice) {
        const s = parseFloat(sprice);
        if (!isFinite(s) || s <= 0) return null;
        const sR = Math.round(s * TEMU_S_RECOVERY_RATE * 100) / 100;
        if (!(sR > 0)) return null;
        const base = sR < 30 ? Math.round((sR - 2.99) * 100) / 100 : sR;
        return base > 0 ? +base.toFixed(2) : null;
    }

    // ==================== LABEL DETAILS MODAL (Shipping Master) ====================

    function piLabelDimsDisplay(v) {
        if (v === null || v === undefined || v === '') {
            return '—';
        }
        return String(v);
    }

    function piCopyTextToClipboard(text, btn) {
        const value = (text || '').toString();
        if (!value) {
            return;
        }
        const done = function() {
            if (!btn) return;
            btn.classList.add('copied');
            btn.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i>';
            setTimeout(function() {
                btn.classList.remove('copied');
                btn.innerHTML = '<i class="fas fa-copy" aria-hidden="true"></i>';
            }, 1200);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(done).catch(function() {
                window.prompt('Copy:', value);
            });
        } else {
            window.prompt('Copy:', value);
            done();
        }
    }

    function openPiLabelDimsModal(row) {
        const modalEl = document.getElementById('piLabelDimsModal');
        if (!modalEl || typeof bootstrap === 'undefined') {
            return;
        }
        const data = row || {};
        const sku = (data.sku || '').toString().trim();
        const skuEl = document.getElementById('pi-label-dims-sku');
        const typeEl = document.getElementById('pi-label-dims-type');
        const qtyEl = document.getElementById('pi-label-dims-qty');
        const imgEl = document.getElementById('pi-label-dims-img');
        const imgMissingEl = document.getElementById('pi-label-dims-img-missing');
        if (skuEl) skuEl.textContent = sku || '—';
        if (typeEl) typeEl.textContent = (data.label || '').toString().trim() || '—';
        if (qtyEl) qtyEl.textContent = piLabelDimsDisplay(data.label_qty);

        const imageUrl = (data.sku_image || data.image_path || '').toString().trim();
        if (imgEl && imgMissingEl) {
            if (imageUrl) {
                imgEl.src = imageUrl;
                imgEl.alt = sku ? ('Image for ' + sku) : 'SKU image';
                imgEl.classList.remove('d-none');
                imgMissingEl.classList.add('d-none');
                imgEl.onerror = function() {
                    imgEl.classList.add('d-none');
                    imgEl.removeAttribute('src');
                    imgMissingEl.classList.remove('d-none');
                };
            } else {
                imgEl.classList.add('d-none');
                imgEl.removeAttribute('src');
                imgMissingEl.classList.remove('d-none');
            }
        }

        // FRG = Product Master FRGHT (stored, else CBM×200 from ACT dims)
        let frg = data.frght;
        if (frg === null || frg === undefined || frg === '') {
            const l = parseFloat(data.l);
            const w = parseFloat(data.w);
            const h = parseFloat(data.h);
            if (isFinite(l) && isFinite(w) && isFinite(h)) {
                const cbm = (((l * 2.54) * (w * 2.54) * (h * 2.54)) / 1000000);
                frg = +(cbm * 200).toFixed(2);
            }
        }
        const lpVal = (data.lp != null && data.lp !== '')
            ? data.lp
            : (data.amazon_lp != null ? data.amazon_lp : '');

        const map = {
            'pi-label-dims-cp': data.cp,
            'pi-label-dims-frg': frg,
            'pi-label-dims-lp': lpVal,
            'pi-label-dims-wt-act': data.wt_act,
            'pi-label-dims-l': data.l,
            'pi-label-dims-w': data.w,
            'pi-label-dims-h': data.h,
            'pi-label-dims-wt-decl': data.wt_decl,
            'pi-label-dims-l-decl': data.l_decl,
            'pi-label-dims-w-decl': data.w_decl,
            'pi-label-dims-h-decl': data.h_decl,
        };
        Object.keys(map).forEach(function(id) {
            const el = document.getElementById(id);
            if (!el) return;
            const v = map[id];
            if (v === null || v === undefined || v === '') {
                el.textContent = '—';
                return;
            }
            // Money-ish fields: show 2 decimals when numeric
            if ((id === 'pi-label-dims-cp' || id === 'pi-label-dims-frg' || id === 'pi-label-dims-lp')
                && isFinite(parseFloat(v))) {
                el.textContent = parseFloat(v).toFixed(2);
                return;
            }
            el.textContent = piLabelDimsDisplay(v);
        });

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    document.getElementById('pi-label-dims-sku-copy')?.addEventListener('click', function(ev) {
        ev.preventDefault();
        const skuEl = document.getElementById('pi-label-dims-sku');
        const sku = (skuEl?.textContent || '').trim();
        if (!sku || sku === '—') {
            return;
        }
        piCopyTextToClipboard(sku, ev.currentTarget);
    });
    
    // ==================== UTILITY FUNCTIONS ====================
    
    /** Safe text for an HTML attribute value (SKUs can contain quotes, e.g. WF 8"-890 1PC). */
    function piAttr(v) {
        return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;
        
        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${message}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast);
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
    }

    $(document).ready(function() {
        
        // ==================== MODAL FUNCTIONS ====================
        
        // OVL30 Details modal sort state (column header click)
        let ovl30ModalSortBy = 'l30_desc';

        let ovl30JustResizedCol = false;
        $(document).on('click', '#ovl30DetailsModal .modal-vertical-header th.ovl30-sortable', function(e) {
            // Ignore click after a column resize drag
            if ($(e.target).closest('.ovl30-col-resizer').length) return;
            if (ovl30JustResizedCol) return;
            if ($(e.target).closest('input, button, a').length) return; // select-all checkbox / bulk push button keep their own action
            const sortField = $(this).data('sort');
            const currentVal = (ovl30ModalSortBy || 'l30_desc').toString();
            const [currentField, currentDir] = currentVal.split('_');
            let newDir = currentDir;
            if (currentField === sortField) {
                newDir = currentDir === 'asc' ? 'desc' : 'asc';
            } else {
                newDir = (sortField === 'marketplace' || sortField === 'type') ? 'asc' : 'desc';
            }
            ovl30ModalSortBy = sortField + '_' + newDir;
            if (ovl30ModalData.length) {
                renderMarketplaceData();
                updateOvl30SortIcons();
            }
        });

        // OV L30 Info Icon Click Handler (SKU-wise)
        $(document).on('click', '.ovl30-info-icon', function(e) {
            e.stopPropagation();
            e.preventDefault();
            
            const $icon = $(this);
            const sku = $icon.data('sku');
            
            // Validate that we have a valid SKU (prevents wrong row issue)
            if (!sku || sku.trim() === '') {
                console.error('Invalid SKU in click handler');
                return;
            }
            
            // Get data from the icon's data attributes (set in formatter)
            const imagePath = $icon.data('image') || '';
            const inv = parseInt($icon.data('inv')) || 0;
            const l30 = parseInt($icon.data('l30')) || 0;
            const dil = parseFloat($icon.data('dil')) || 0;
            
            // Double-check by getting row data from Tabulator if possible
            try {
                const $row = $icon.closest('.tabulator-row');
                if ($row.length && typeof table !== 'undefined') {
                    const tabulatorRow = table.getRowFromElement($row[0]);
                    if (tabulatorRow) {
                        const rowData = tabulatorRow.getData();
                        // Use row data if available and valid (ensures correct row)
                        if (rowData && rowData.sku && !rowData.is_parent_summary) {
                            loadMarketplaceBreakdown(
                                rowData.sku,
                                rowData.image_path || imagePath,
                                rowData.inventory ?? rowData.inv ?? inv,
                                parseFloat(rowData.overall_l30 || 0),
                                rowData.dil_percent || dil
                            );
                            return;
                        }
                    }
                }
            } catch (err) {
                // If we can't get row data, continue with icon data attributes
                console.warn('Could not get row data from Tabulator, using icon data:', err);
            }
            
            loadMarketplaceBreakdown(sku, imagePath, inv, l30, dil);
        });
        
        // LMP value click (from modal breakdown) – open channel-filtered LMP drawer
        $(document).on('click', '.lmp-channel-price', function(e) {
            e.stopPropagation();
            e.preventDefault();
            const sku = $(this).data('sku');
            const marketplace = $(this).data('marketplace'); // amazon | ebay | google | bestbuy | macy | reverb | temu | aliexpress | tiktok
            if (sku) {
                loadLmpCompetitorsModal(sku, marketplace || null, false);
            }
        });

        // No LMP → Add (+) opens drawer with add form for that channel
        $(document).on('click', '.lmp-add-btn', function(e) {
            e.stopPropagation();
            e.preventDefault();
            const sku = $(this).data('sku') || $('#modalSkuName').text();
            const marketplace = $(this).data('marketplace') || 'amazon';
            if (sku) {
                loadLmpCompetitorsModal(sku, marketplace, true);
            }
        });
        
        // LMP Header Link Click Handler (from modal header)
        $(document).on('click', '#modal-header-lmp-link', function(e) {
            e.stopPropagation();
            const sku = $('#modalSkuName').text();
            console.log('Opening LMP modal from header for:', sku);
            loadLmpCompetitorsModal(sku);
        });

        // Missing L main-table dot – directly open missing listings modal without detail modal
        $(document).on('click', '.missing-l-main-dot', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');

            // Show modal with loading state immediately
            $('#missingLSkuName').text(sku);
            $('#missingLTableBody').html(
                '<tr><td colspan="4" class="text-center text-muted py-4">' +
                '<div class="spinner-border spinner-border-sm text-danger me-2" role="status"></div>' +
                'Loading missing listings for ' + sku + '…</td></tr>'
            );
            const missingLModalEl = document.getElementById('missingLModal');
            const existing = bootstrap.Modal.getInstance(missingLModalEl);
            if (existing) { existing.dispose(); }
            new bootstrap.Modal(missingLModalEl, { backdrop: true }).show();

            // Fetch breakdown data and render missing channels
            $.ajax({
                url: '/cvr-master-breakdown?sku=' + encodeURIComponent(sku),
                method: 'GET',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(data) {
                    ovl30ModalData = data.slice();

                    const channels = data.filter(function(item) {
                        const price = parseFloat(item.price || 0);
                        if (price > 0) return false;
                        const mp = (item.marketplace || '').toLowerCase();
                        if ((mp === 'ebaytwo' || mp === 'ebay2') && parseFloat(item.act_wt || 0) > 0.75) return false;
                        return true;
                    });

                    let html = '';
                    channels.forEach(function(item) {
                        const l30 = parseInt(item.l30 || 0);
                        const isListed = item.is_listed !== false;
                        const listedBadge = isListed
                            ? '<span class="badge" style="background:#28a745;">Listed</span>'
                            : '<span class="badge bg-danger">Not Listed</span>';
                        html += '<tr>' +
                            '<td><strong>' + (item.marketplace || '-') + '</strong></td>' +
                            '<td class="text-center"><span class="badge bg-danger">Missing Listing</span></td>' +
                            '<td class="text-center">' + listedBadge + '</td>' +
                            '<td class="text-end">' + l30.toLocaleString() + '</td>' +
                            '</tr>';
                    });
                    if (!html) {
                        html = '<tr><td colspan="4" class="text-center text-muted py-4">No missing listings found.</td></tr>';
                    }
                    $('#missingLTableBody').html(html);
                },
                error: function() {
                    $('#missingLTableBody').html(
                        '<tr><td colspan="4" class="text-center text-danger py-4">' +
                        '<i class="fas fa-exclamation-circle me-2"></i>Failed to load data.</td></tr>'
                    );
                }
            });
        });

        // Missing L – show all channels with price
        $(document).on('click', '.missing-l-dot', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku') || $('#modalSkuName').text();
            $('#missingLSkuName').text(sku);

            // Show only channels where price is 0 or null (missing listings)
            // Exception: hide EbayTwo if act_wt > 0.75 LB (weight restriction)
            const channels = ovl30ModalData.filter(item => {
                const price = parseFloat(item.price || 0);
                if (price > 0) return false; // already listed – hide
                const mp = (item.marketplace || '').toLowerCase();
                if ((mp === 'ebaytwo' || mp === 'ebay2') && parseFloat(item.act_wt || 0) > 0.75) return false; // weight restriction
                return true; // missing listing – show
            });

            let html = '';
            channels.forEach(item => {
                const l30 = parseInt(item.l30 || 0);
                const isListed = item.is_listed !== false;
                const listedBadge = isListed
                    ? '<span class="badge" style="background:#28a745;">Listed</span>'
                    : '<span class="badge bg-danger">Not Listed</span>';
                html += `<tr>
                    <td><strong>${item.marketplace || '-'}</strong></td>
                    <td class="text-center"><span class="badge bg-danger">Missing Listing</span></td>
                    <td class="text-center">${listedBadge}</td>
                    <td class="text-end">${l30.toLocaleString()}</td>
                </tr>`;
            });
            if (!html) {
                html = '<tr><td colspan="4" class="text-center text-muted py-4">No missing listings found.</td></tr>';
            }
            $('#missingLTableBody').html(html);

            const missingLModalEl = document.getElementById('missingLModal');
            const existing = bootstrap.Modal.getInstance(missingLModalEl);
            if (existing) { existing.dispose(); }
            new bootstrap.Modal(missingLModalEl, { backdrop: false }).show();
        });

        let ovl30BreakdownXhr = null;
        let ovl30BreakdownReqId = 0;
        let ovl30ModalClosedByUser = false;

        // Modal sibling-SKU play/pause (same parent, respects current table filters)
        let modalSkuPlayActive = false;
        let modalSkuPlayIndex = 0;
        let modalSkuPlayQueue = []; // [{ sku, image_path, inv, l30, dil, parent }]
        let modalSkuPlayTimer = null;
        const MODAL_SKU_PLAY_MS = 2800;

        function clearModalSkuPlayTimer() {
            if (modalSkuPlayTimer) {
                clearTimeout(modalSkuPlayTimer);
                modalSkuPlayTimer = null;
            }
        }

        /** Visible/filtered child SKUs under the same parent as the current modal SKU. */
        function buildModalSkuPlayQueue(preferredSku) {
            const currentSku = String(preferredSku || getModalPrimarySku() || '').trim();
            let sourceRows = [];
            try {
                if (typeof table !== 'undefined' && table && typeof table.getData === 'function') {
                    // 'active' = currently filtered + sorted view (includes play-parent filter)
                    sourceRows = table.getData('active') || [];
                }
            } catch (e) { /* ignore */ }
            if (!sourceRows.length && typeof fullDataset !== 'undefined' && Array.isArray(fullDataset)) {
                sourceRows = fullDataset.slice();
            }

            const findRow = function(sku) {
                const norm = String(sku || '').trim().toUpperCase();
                if (!norm) return null;
                let row = sourceRows.find(function(r) {
                    return !r.is_parent_summary && String(r.sku || '').trim().toUpperCase() === norm;
                });
                if (!row && typeof fullDataset !== 'undefined' && Array.isArray(fullDataset)) {
                    row = fullDataset.find(function(r) {
                        return !r.is_parent_summary && String(r.sku || '').trim().toUpperCase() === norm;
                    });
                }
                return row || null;
            };

            const cur = findRow(currentSku);
            let parent = cur && cur.parent ? String(cur.parent).trim() : '';
            if (!parent && currentSku.toUpperCase().indexOf('PARENT ') === 0) {
                parent = currentSku.replace(/^PARENT\s+/i, '').trim();
            }

            let children = [];
            if (parent) {
                const parentNorm = parent.toUpperCase();
                children = sourceRows.filter(function(r) {
                    return !r.is_parent_summary
                        && String(r.parent || '').trim().toUpperCase() === parentNorm
                        && String(r.sku || '').trim() !== '';
                });
            }

            // Ensure current SKU is in the queue even if filters hid it
            if (cur && !children.some(function(r) {
                return String(r.sku || '').trim().toUpperCase() === String(cur.sku || '').trim().toUpperCase();
            })) {
                children = [cur].concat(children);
            }

            // Dedupe by SKU, keep table order
            const seen = {};
            const queue = [];
            children.forEach(function(r) {
                const sku = String(r.sku || '').trim();
                const key = sku.toUpperCase();
                if (!sku || seen[key]) return;
                seen[key] = true;
                queue.push({
                    sku: sku,
                    image_path: r.image_path || '',
                    inv: parseInt(r.inventory != null ? r.inventory : (r.inv || 0), 10) || 0,
                    l30: parseFloat(r.overall_l30 || 0) || 0,
                    dil: parseFloat(r.dil_percent || 0) || 0,
                    parent: String(r.parent || parent || '')
                });
            });

            // Fallback: siblings from API list + current
            if (queue.length <= 1 && Array.isArray(modalSiblingSkus) && modalSiblingSkus.length) {
                const base = queue[0] || {
                    sku: currentSku,
                    image_path: '',
                    inv: 0,
                    l30: 0,
                    dil: 0,
                    parent: parent
                };
                const all = [base.sku].concat(modalSiblingSkus);
                all.forEach(function(s) {
                    const sku = String(s || '').trim();
                    const key = sku.toUpperCase();
                    if (!sku || seen[key]) return;
                    seen[key] = true;
                    const row = findRow(sku);
                    queue.push(row ? {
                        sku: sku,
                        image_path: row.image_path || '',
                        inv: parseInt(row.inventory != null ? row.inventory : (row.inv || 0), 10) || 0,
                        l30: parseFloat(row.overall_l30 || 0) || 0,
                        dil: parseFloat(row.dil_percent || 0) || 0,
                        parent: String(row.parent || parent || '')
                    } : {
                        sku: sku,
                        image_path: '',
                        inv: 0,
                        l30: 0,
                        dil: 0,
                        parent: parent
                    });
                });
            }

            modalSkuPlayQueue = queue;
            const idx = queue.findIndex(function(item) {
                return String(item.sku || '').trim().toUpperCase() === String(currentSku).trim().toUpperCase();
            });
            modalSkuPlayIndex = idx >= 0 ? idx : 0;
            updateModalSkuPlayUi();
            return queue;
        }

        function updateModalSkuPlayUi() {
            const n = modalSkuPlayQueue.length;
            const i = modalSkuPlayIndex;
            const atStart = n <= 1 || i <= 0;
            const atEnd = n <= 1 || i >= n - 1;
            $('#modal-sku-prev').prop('disabled', atStart);
            $('#modal-sku-next').prop('disabled', atEnd);
            $('#modal-sku-play-pos').text(n > 0 ? ((i + 1) + '/' + n) : '-');
            if (modalSkuPlayActive) {
                $('#modal-sku-play').hide();
                $('#modal-sku-pause').show();
            } else {
                $('#modal-sku-pause').hide();
                $('#modal-sku-play').show();
            }
            $('#modal-sku-play').prop('disabled', n <= 1);
        }

        function stopModalSkuPlay(opts) {
            opts = opts || {};
            clearModalSkuPlayTimer();
            modalSkuPlayActive = false;
            if (!opts.keepQueue) {
                // keep queue/index for manual next/prev
            }
            updateModalSkuPlayUi();
        }

        function startModalSkuPlay() {
            const q = buildModalSkuPlayQueue(getModalPrimarySku());
            if (q.length <= 1) {
                showToast('No other sibling SKUs under this parent (with current filters)', 'info');
                stopModalSkuPlay();
                return;
            }
            modalSkuPlayActive = true;
            updateModalSkuPlayUi();
            scheduleModalSkuPlayNext();
            showToast('Playing sibling SKUs (' + q.length + ') — same parent, filtered order', 'success');
        }

        function scheduleModalSkuPlayNext() {
            clearModalSkuPlayTimer();
            if (!modalSkuPlayActive) return;
            modalSkuPlayTimer = setTimeout(function() {
                modalSkuPlayTimer = null;
                if (!modalSkuPlayActive) return;
                if (modalSkuPlayIndex >= modalSkuPlayQueue.length - 1) {
                    stopModalSkuPlay();
                    showToast('Reached last sibling SKU — paused', 'info');
                    return;
                }
                goModalSkuPlay(1, { fromAuto: true });
            }, MODAL_SKU_PLAY_MS);
        }

        function goModalSkuPlay(delta, opts) {
            opts = opts || {};
            if (!modalSkuPlayQueue.length) {
                buildModalSkuPlayQueue(getModalPrimarySku());
            }
            const next = modalSkuPlayIndex + delta;
            if (next < 0 || next >= modalSkuPlayQueue.length) {
                if (opts.fromAuto) {
                    stopModalSkuPlay();
                    showToast('Reached end of sibling SKUs', 'info');
                }
                updateModalSkuPlayUi();
                return;
            }
            clearModalSkuPlayTimer();
            modalSkuPlayIndex = next;
            const item = modalSkuPlayQueue[modalSkuPlayIndex];
            updateModalSkuPlayUi();
            if (!item || !item.sku) return;
            loadMarketplaceBreakdown(
                item.sku,
                item.image_path || '',
                item.inv || 0,
                item.l30 || 0,
                item.dil || 0,
                { fromSkuPlay: true }
            );
        }

        /** Small SKU picture left of the SKU text in the modal header; hover shows it full size. */
        function setModalSkuThumb(sku, imagePath) {
            let src = String(imagePath || '').trim();
            if (!src) {
                try {
                    const norm = String(sku || '').trim().toUpperCase();
                    const rows = (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? table.getData() : [];
                    const hit = rows.find(function(r) { return String(r.sku || '').trim().toUpperCase() === norm && r.image_path; });
                    if (hit) src = String(hit.image_path);
                } catch (e) { /* ignore */ }
            }
            const $t = $('#modalSkuThumb');
            if (!src) { $t.hide().removeAttr('src'); return; }
            $t.attr('src', src).attr('alt', sku || '').show();
        }
        (function() {
            const $pv = $('<div id="ovl30SkuThumbPreview"><img alt=""></div>').appendTo('body');
            $(document).on('mouseenter', '#modalSkuThumb', function() {
                const src = $(this).attr('src');
                if (!src) return;
                $pv.find('img').attr('src', src);
                const r = this.getBoundingClientRect();
                $pv.css({ display: 'block', left: Math.max(8, r.left), top: r.bottom + 8 });
            });
            $(document).on('mouseleave', '#modalSkuThumb', function() { $pv.hide(); });
            $('#ovl30DetailsModal').on('hidden.bs.modal', function() { $pv.hide(); });
        })();

        function loadMarketplaceBreakdown(sku, imagePath, inv, l30, dil, opts) {
            opts = opts || {};
            ovl30ModalClosedByUser = false;
            const reqId = ++ovl30BreakdownReqId;

            // Cancel any in-flight breakdown so closing/reopening doesn't stack "Loading..." loops
            if (ovl30BreakdownXhr && typeof ovl30BreakdownXhr.abort === 'function') {
                try { ovl30BreakdownXhr.abort(); } catch (e) { /* ignore */ }
                ovl30BreakdownXhr = null;
            }

            $('#modalSkuName').text(sku);
            setModalSkuThumb(sku, imagePath);
            // New SKU: drop the previous SKU's typed SPRICE $ (it is refilled from this SKU's saved price once the data is in)
            clearTimeout(sameAutoTimer);
            samePriceDirty = false;
            samePricePv.clear();
            $('#modal-sprice-same-input').val('');
            $('#modal-same-sprice-metrics').hide().empty();
            loadSameSpriceBox(sku); // the box's own saved price (not Amazon's) refills the box when it arrives
            // Wire totals-row Price / CVR chart dots + header INV/L30/Dil badges to this SKU
            const chartSku = String(sku || '').trim();
            const isParentSku = chartSku.toUpperCase().indexOf('PARENT ') === 0;
            const chartParent = isParentSku ? chartSku.replace(/^PARENT\s+/i, '').trim() : '';
            $('#modal-price-chart-dot, #modal-cvr-chart-dot, #modal-l30-chart-dot')
                .attr('data-sku', chartSku)
                .attr('data-parent', chartParent);
            $('#modal-header-inv-badge, #modal-header-l30-badge, #modal-header-dil-badge')
                .attr('data-sku', chartSku)
                .attr('data-parent', chartParent)
                .attr('title', function() {
                    const metric = $(this).attr('data-metric') || '';
                    const labels = { inv: 'Inv', ov_l30: 'OV L30', dil: 'DIL' };
                    const label = labels[metric] || metric;
                    return 'View ' + label + ' graph' + (chartParent ? ' (Parent, Rolling L30)' : ' (Rolling L30)');
                });
            syncModalGroupSelects('');
            // Restore per-SKU siblings preference (saved when user ticks Siblings for this SKU)
            $('#modal-siblings-apply-cb').prop('checked', getSiblingsPrefForSku(sku));
            $('#modal-sprice-bump-input').val(getSiblingsAddForSku(sku)); // saved siblings addition for this SKU
            $('#modal-std-sp-input').val('');
            modalCpnDollarRaw = '';
            modalCpnPctRaw = '';
            modalDscRaw = '';
            modalCpnDollarByChannel = {};
            modalCpnPctByChannel = {};
            $('#modal-cpn-dollar-input, #modal-cpn-dollar-header-input').val('');
            $('#modal-cpn-pct-input, #modal-cpn-pct-header-input').val('');
            $('#modal-dsc-input, #modal-dsc-header-input, .editable-dsc').val('');
            refreshModalSiblingSkus(sku);
            // Keep sibling play queue in sync (manual open rebuilds; auto-play keeps index)
            if (!opts.fromSkuPlay) {
                buildModalSkuPlayQueue(sku);
            } else {
                updateModalSkuPlayUi();
            }
            
            // Set product image in modal totals row
            const imgElement = $('#modal-product-image');
            if (imagePath) {
                imgElement.attr('src', imagePath);
                imgElement.attr('alt', sku);
                imgElement.show();
            } else {
                imgElement.hide();
            }
            
            // Update header stats with color formatting
            $('#modal-header-inv').text(inv.toLocaleString());
            $('#modal-header-l30').text(l30.toLocaleString());
            
            // Dil% colors: Red <25%, Green 25–50%, Pink 50%+
            const dilValue = parseFloat(dil);
            const dilColor = getDilPercentColor(dilValue);
            
            $('#modal-header-dil').html(`<span style="${styleForCellColor(dilColor)}">${Math.round(dilValue)}%</span>`);
            ovl30ModalDil = isFinite(dilValue) ? dilValue : 0;
            
            showModalLoading(sku);

            // Reuse existing instance — `new Modal().show()` on an already-open modal
            // stacks orphan .modal-backdrop layers and leaves a black screen after close/refresh.
            // Never re-show while the user is closing / already dismissed this open.
            const modalEl = document.getElementById('ovl30DetailsModal');
            if (modalEl && !ovl30ModalClosedByUser) {
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                if (!modalEl.classList.contains('show')) {
                    modal.show();
                }
            }
            
            // Fetch marketplace breakdown and FBA data
            ovl30BreakdownXhr = $.ajax({
                url: '/cvr-master-breakdown?sku=' + encodeURIComponent(sku),
                method: 'GET',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(data) {
                    if (reqId !== ovl30BreakdownReqId || ovl30ModalClosedByUser) return;
                    if (!$('#ovl30DetailsModal').hasClass('show')) return;
                    renderMarketplaceData(data);
                    updateModalSkuPlayUi();
                    // After each SKU loads, auto-advance if Play is on
                    if (modalSkuPlayActive) {
                        scheduleModalSkuPlayNext();
                    }
                },
                error: function(xhr, status) {
                    if (status === 'abort') return;
                    if (reqId !== ovl30BreakdownReqId || ovl30ModalClosedByUser) return;
                    if (!$('#ovl30DetailsModal').hasClass('show')) return;
                    showModalError('Failed to load data');
                    if (modalSkuPlayActive) {
                        scheduleModalSkuPlayNext(); // skip failed SKU
                    }
                },
                complete: function() {
                    if (reqId === ovl30BreakdownReqId) ovl30BreakdownXhr = null;
                }
            });
        }

        $(document).on('click', '#modal-sku-play', function(e) {
            e.preventDefault();
            startModalSkuPlay();
        });
        $(document).on('click', '#modal-sku-pause', function(e) {
            e.preventDefault();
            stopModalSkuPlay();
            showToast('Sibling SKU play paused', 'info');
        });
        $(document).on('click', '#modal-sku-next', function(e) {
            e.preventDefault();
            goModalSkuPlay(1);
        });
        $(document).on('click', '#modal-sku-prev', function(e) {
            e.preventDefault();
            goModalSkuPlay(-1);
        });

        /** Remove leftover Bootstrap backdrops when no modal is open (fixes black screen). */
        function cleanupOrphanModalBackdrops() {
            if (document.querySelector('.modal.show')) return;
            document.querySelectorAll('.modal-backdrop').forEach(function(el) { el.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }

        // Deep-link from /ebay-tabulator-view LMP magnifying glass (and others):
        // /price-increase?sku=XXX&inv=&l30=&dil= → open same analytics modal once.
        // Clear ?sku= from the URL immediately so close/refresh does not keep reopening.
        (function openSkuBreakdownFromQuery() {
            try {
                const params = new URLSearchParams(window.location.search || '');
                const sku = String(params.get('sku') || params.get('openSku') || '').trim();
                if (!sku) return;
                const inv = parseInt(params.get('inv'), 10) || 0;
                const l30 = parseInt(params.get('l30'), 10) || 0;
                const dil = parseFloat(params.get('dil')) || 0;
                const image = params.get('image') || '';

                // Strip deep-link params BEFORE opening (prevents reopen loops on close/reload)
                if (window.history && window.history.replaceState) {
                    const url = new URL(window.location.href);
                    ['sku', 'openSku', 'inv', 'l30', 'dil', 'image'].forEach(function(k) {
                        url.searchParams.delete(k);
                    });
                    window.history.replaceState({}, '', url.pathname + (url.search || '') + (url.hash || ''));
                }

                let opened = false;
                function openOnce() {
                    if (opened) return;
                    opened = true;
                    loadMarketplaceBreakdown(sku, image, inv, l30, dil);
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', openOnce, { once: true });
                } else {
                    // Defer one tick so Bootstrap/modal DOM is ready; still only once
                    setTimeout(openOnce, 0);
                }
            } catch (err) {
                console.warn('openSkuBreakdownFromQuery failed', err);
            }
        })();

        function showModalLoading(sku) {
            $('#ovl30DetailsTableBody').html(`
                <tr>
                    <td colspan="23" class="text-center text-muted py-4">
                        <div class="spinner-border spinner-border-sm text-info me-2" role="status"></div>
                        Loading data for ${sku}...
                    </td>
                </tr>
            `);
        }

        function showModalEmpty(sku) {
            $('#ovl30DetailsTableBody').html(`
                <tr>
                    <td colspan="23" class="text-center text-muted py-4">
                        No marketplace data available for ${sku}
                    </td>
                </tr>
            `);
        }

        function showModalError(message) {
            $('#ovl30DetailsTableBody').html(`
                <tr>
                    <td colspan="23" class="text-center text-danger py-4">
                        <i class="fas fa-exclamation-circle me-2"></i>${message}
                    </td>
                </tr>
            `);
        }

        let ovl30ModalData = [];
        let ovl30ModalDil = 0;
        let modalPrcModeActive = false;
        let modalDecreaseModeActive = false;
        let modalIncreaseModeActive = false;
        let modalSamePriceModeActive = false;
        let modalClearSpriceModeActive = false;
        let modalSelectedChannels = new Set();
        let modalSiblingSkus = []; // other SKUs sharing the same parent
        let modalCpnDollarRaw = '';
        let modalCpnPctRaw = '';
        let modalDscRaw = ''; // shared DSC value (dollar only, e.g. "1" or "5")
        let modalCpnDollarByChannel = {};
        let modalCpnPctByChannel = {};

        function getModalPrimarySku() {
            const sku = String($('#modalSkuName').text() || '').trim();
            if (!sku || sku.toUpperCase() === 'SKU' || sku.toUpperCase() === 'NOT LISTED') return '';
            return sku;
        }

        function isModalSiblingsApply() {
            return $('#modal-siblings-apply-cb').is(':checked');
        }

        // Persist Siblings checkbox per SKU so reopening the same SKU restores it
        const SIBLINGS_PREF_STORAGE_KEY = 'cvr_master_siblings_apply_by_sku_v1';
        function getSiblingsPrefMap() {
            try {
                const raw = localStorage.getItem(SIBLINGS_PREF_STORAGE_KEY);
                const map = raw ? JSON.parse(raw) : {};
                return (map && typeof map === 'object') ? map : {};
            } catch (e) {
                return {};
            }
        }
        function setSiblingsPrefForSku(sku, on) {
            sku = String(sku || '').trim();
            if (!sku) return;
            const key = sku.toUpperCase();
            const map = getSiblingsPrefMap();
            if (on) map[key] = 1;
            else delete map[key];
            try { localStorage.setItem(SIBLINGS_PREF_STORAGE_KEY, JSON.stringify(map)); } catch (e) { /* ignore */ }
        }
        function getSiblingsPrefForSku(sku) {
            sku = String(sku || '').trim();
            if (!sku) return false;
            return !!getSiblingsPrefMap()[sku.toUpperCase()];
        }

        // Siblings addition ($ in the "+$ SPRICE" box) — saved per SKU together with the Siblings tick
        const SIBLINGS_ADD_STORAGE_KEY = 'cvr_master_siblings_add_by_sku_v1';
        function getSiblingsAddMap() {
            try {
                const raw = localStorage.getItem(SIBLINGS_ADD_STORAGE_KEY);
                const map = raw ? JSON.parse(raw) : {};
                return (map && typeof map === 'object') ? map : {};
            } catch (e) {
                return {};
            }
        }
        function getSiblingsAddForSku(sku) {
            sku = String(sku || '').trim();
            if (!sku) return '';
            const v = getSiblingsAddMap()[sku.toUpperCase()];
            return (v === undefined || v === null) ? '' : String(v);
        }
        /** Save the Siblings tick + addition for the open SKU (called on every change). Ticked or unticked is always stored. */
        let siblingsSaveNoteTimer = null;
        function saveSiblingsSettingsNow() {
            const sku = getModalPrimarySku();
            if (!sku) return;
            const key = sku.toUpperCase();
            setSiblingsPrefForSku(sku, $('#modal-siblings-apply-cb').is(':checked'));
            const raw = String($('#modal-sprice-bump-input').val() || '').trim();
            const map = getSiblingsAddMap();
            if (raw === '') delete map[key]; else map[key] = raw;
            try { localStorage.setItem(SIBLINGS_ADD_STORAGE_KEY, JSON.stringify(map)); } catch (e) { /* ignore */ }
            const $n = $('#modal-siblings-save-note').text('✓').attr('title', 'Saved');
            clearTimeout(siblingsSaveNoteTimer);
            siblingsSaveNoteTimer = setTimeout(function() { $n.text(''); }, 1500);
        }
        let siblingsSaveTimer = null;
        $(document).on('input change', '#modal-sprice-bump-input', function() {
            clearTimeout(siblingsSaveTimer);
            siblingsSaveTimer = setTimeout(saveSiblingsSettingsNow, 300);
        });

        /** "+$ SPRICE" box: the amount ADDED to the siblings' price (7.44 + 0.01 → siblings get 7.45; -1 → 6.44). Negative allowed. 0 when empty / invalid. */
        function siblingsAddAmount() {
            const v = parseFloat(String($('#modal-sprice-bump-input').val() || '').replace(/[$,\s]/g, '').replace(',', '.'));
            return isFinite(v) ? +Math.max(-10000, Math.min(10000, v)).toFixed(2) : 0;
        }
        /** A sibling's price = this SKU's price + the +$ amount (never below $0.01). */
        function siblingPriceWithAdd(price, add) {
            return Math.max(0.01, +((parseFloat(price) || 0) + (add || 0)).toFixed(2));
        }

        function siblingsApplyPayload(price) {
            // Never apply 0 / empty to siblings — only real suggested prices
            if (price !== undefined && price !== null) {
                const n = parseFloat(price);
                if (!isFinite(n) || !(n > 0)) return 0;
            }
            return isModalSiblingsApply() ? 1 : 0;
        }

        /** Temu ↔ Temu2 pair for auto-apply */
        function temuPairedMarketplace(mp) {
            const m = String(mp || '').toLowerCase();
            if (m === 'temu') return 'temu2';
            if (m === 'temu2') return 'temu';
            return null;
        }

        /** Ebay1 ↔ Ebay2 ↔ Ebay3 family aliases */
        function ebayChannelFamily(mp) {
            const m = String(mp || '').toLowerCase();
            if (m === 'ebay' || m === 'ebay1' || m === 'ebayone') return 'ebay1';
            if (m === 'ebaytwo' || m === 'ebay2') return 'ebay2';
            if (m === 'ebaythree' || m === 'ebay3') return 'ebay3';
            return null;
        }

        /** Other eBay channels that share SPRICE with source */
        function ebayPairedMarketplaces(mp) {
            const family = ebayChannelFamily(mp);
            if (!family) return [];
            return ['ebay1', 'ebay2', 'ebay3'].filter(function(ch) { return ch !== family; });
        }

        function marketplaceMatchesEbayFamily(mp, family) {
            return ebayChannelFamily(mp) === family;
        }

        /** Mirror SPRICE into the paired Temu row in the open modal (UI only; backend already saved). */
        function syncTemuPairedSpriceInModal(sourceMp, sprice) {
            const other = temuPairedMarketplace(sourceMp);
            if (!other) return;
            const $otherRow = $('#ovl30DetailsTableBody tr').filter(function() {
                return String($(this).attr('data-marketplace') || '').toLowerCase() === other;
            }).first();
            if (!$otherRow.length) return;
            const $input = $otherRow.find('.editable-sprice');
            if (!$input.length) return;
            const display = (sprice > 0) ? Number(sprice).toFixed(2) : '';
            $input.val(display).attr('data-temu-synced', '1').trigger('input');
            ovl30ModalData.forEach(function(item) {
                if (String(item.marketplace || '').toLowerCase() === other) {
                    item.sprice = sprice > 0 ? sprice : 0;
                }
            });
        }

        /** Mirror SPRICE into Ebay1/2/3 paired rows in the open modal (UI only; backend already saved). */
        function syncEbayPairedSpriceInModal(sourceMp, sprice) {
            const others = ebayPairedMarketplaces(sourceMp);
            if (!others.length) return;
            const display = (sprice > 0) ? Number(sprice).toFixed(2) : '';
            others.forEach(function(family) {
                const $otherRow = $('#ovl30DetailsTableBody tr').filter(function() {
                    return marketplaceMatchesEbayFamily($(this).attr('data-marketplace'), family);
                }).first();
                if ($otherRow.length) {
                    const $input = $otherRow.find('.editable-sprice');
                    if ($input.length) {
                        $input.val(display).attr('data-ebay-synced', '1').trigger('input');
                    }
                }
                ovl30ModalData.forEach(function(item) {
                    if (marketplaceMatchesEbayFamily(item.marketplace, family)) {
                        item.sprice = sprice > 0 ? sprice : 0;
                    }
                });
            });
        }

        function siblingsApplyLabel() {
            if (!isModalSiblingsApply()) return '';
            const n = modalSiblingSkus.length;
            if (n > 0) {
                const preview = modalSiblingSkus.slice(0, 3).join(', ')
                    + (n > 3 ? (' +' + (n - 3) + ' more') : '');
                const add = siblingsAddAmount();
                return ' (+' + n + ' siblings: ' + preview + (add !== 0 ? (', each ' + (add > 0 ? '+' : '−') + '$' + Math.abs(add).toFixed(2)) : '') + ')';
            }
            return ' (+ siblings)';
        }

        function updateModalSiblingsCountUi() {
            const n = modalSiblingSkus.length;
            const $count = $('#modal-siblings-count');
            const $cb = $('#modal-siblings-apply-cb');
            if (n > 0) {
                $count.text('(' + n + ')').attr('title', modalSiblingSkus.join(', '));
                $cb.prop('disabled', false);
            } else {
                $count.text('(0)').attr('title', 'No sibling SKUs share this parent');
            }
        }

        function refreshModalSiblingSkus(sku) {
            modalSiblingSkus = [];
            updateModalSiblingsCountUi();
            sku = String(sku || getModalPrimarySku() || '').trim();
            if (!sku || sku.toUpperCase() === 'NOT LISTED') return;

            // Prefer in-memory master table rows (same parent)
            try {
                if (typeof fullDataset !== 'undefined' && Array.isArray(fullDataset)) {
                    const norm = String(sku).trim().toUpperCase();
                    const row = fullDataset.find(function(r) {
                        return !r.is_parent_summary && String(r.sku || '').trim().toUpperCase() === norm;
                    });
                    const parent = row && row.parent ? String(row.parent).trim() : '';
                    if (parent) {
                        const parentNorm = parent.toUpperCase();
                        // Include ALL siblings under parent — even INV 0
                        modalSiblingSkus = fullDataset
                            .filter(function(r) {
                                return !r.is_parent_summary
                                    && String(r.parent || '').trim().toUpperCase() === parentNorm
                                    && String(r.sku || '').trim().toUpperCase() !== norm;
                            })
                            .map(function(r) { return r.sku; });
                        updateModalSiblingsCountUi();
                    }
                }
            } catch (e) { /* ignore */ }

            $.ajax({
                url: '/cvr-master-siblings',
                method: 'GET',
                data: { sku: sku },
                success: function(res) {
                    if (res && res.success && Array.isArray(res.siblings)) {
                        // API is source of truth (includes INV 0 SKUs not on the filtered table)
                        modalSiblingSkus = res.siblings;
                        updateModalSiblingsCountUi();
                    }
                },
                error: function() {
                    // keep any in-memory siblings already found
                    updateModalSiblingsCountUi();
                }
            });
        }

        /** Save SPRICE for a specific SKU/marketplace (used for siblings, including INV 0). */
        function saveSpriceForSkuMarketplace(sku, marketplace, sprice, metrics, done) {
            metrics = metrics || {};
            $.ajax({
                url: '/cvr-master-save-suggested-data',
                method: 'POST',
                data: {
                    sku: sku,
                    marketplace: marketplace,
                    sprice: sprice,
                    sgpft: metrics.sgpft || 0,
                    spft: metrics.spft || 0,
                    sroi: metrics.sroi || 0,
                    amazon_margin: metrics.margin || 0.80,
                    apply_siblings: 0, // already iterating siblings ourselves
                    _token: '{{ csrf_token() }}'
                },
                success: function(res) { if (done) done(!!(res && (res.success !== false)), res); },
                error: function() { if (done) done(false); }
            });
        }

        /** Apply same SPRICE to every sibling SKU (includes INV 0). Temu↔Temu2 / Ebay1↔2↔3 channels. */
        function applySpriceToSiblingSkus(marketplace, sprice, metrics, done) {
            const list = (modalSiblingSkus || []).map(String).map(function(s) { return s.trim(); }).filter(Boolean);
            if (!list.length || !(sprice > 0) || !marketplace) {
                if (done) done(0);
                return;
            }
            const channels = [marketplace];
            const paired = temuPairedMarketplace(marketplace);
            if (paired) channels.push(paired);
            ebayPairedMarketplaces(marketplace).forEach(function(ch) { channels.push(ch); });
            let i = 0;
            let ok = 0;
            function next() {
                if (i >= list.length) {
                    if (done) done(ok);
                    return;
                }
                const sibSku = list[i++];
                let chIdx = 0;
                let sibOk = false;
                function nextChannel() {
                    if (chIdx >= channels.length) {
                        if (sibOk) ok++;
                        next();
                        return;
                    }
                    const ch = channels[chIdx++];
                    saveSpriceForSkuMarketplace(sibSku, ch, sprice, metrics, function(success) {
                        if (success) sibOk = true;
                        nextChannel();
                    });
                }
                nextChannel();
            }
            next();
        }

        /**
         * When Siblings is turned ON: copy every channel SPRICE currently on this SKU
         * (after PM/CPN/DSC/STD rules) onto all sibling SKUs with the same channel rules.
         */
        function syncCurrentModalSpricesToSiblings(done) {
            const jobs = [];
            $('#ovl30DetailsTableBody tr[data-marketplace]').each(function() {
                const $tr = $(this);
                const mp = String($tr.attr('data-marketplace') || '');
                if (!mp) return;
                let sprice = parseFloat($tr.find('.editable-sprice').val());
                if (!(sprice > 0)) {
                    const txt = String($tr.find('.ovl30-sprice-cell').text() || '').replace(/[$,\s]/g, '');
                    sprice = parseFloat(txt);
                }
                if (!(sprice > 0)) return;
                jobs.push({ $tr: $tr, mp: mp, sprice: sprice });
            });
            if (!jobs.length) {
                if (done) done(0, 0);
                return;
            }
            let i = 0;
            let channelsOk = 0;
            let maxSib = 0;
            function next() {
                if (i >= jobs.length) {
                    if (done) done(channelsOk, maxSib);
                    return;
                }
                const job = jobs[i++];
                saveModalSpriceForRow(job.$tr, job.sprice, function(ok, res) {
                    if (ok) {
                        channelsOk++;
                        if (res && res.siblings_count) {
                            maxSib = Math.max(maxSib, parseInt(res.siblings_count, 10) || 0);
                        }
                    }
                    next();
                }, { applySiblings: true });
            }
            next();
        }

        function turnOnSiblingsAndSync(sku) {
            showToast('Siblings ON — syncing SPRICE / CPN to ' + modalSiblingSkus.length + ' sibling(s)…', 'info');
            syncCurrentModalSpricesToSiblings(function(channelsOk, sibN) {
                if (sibN > 0 || channelsOk > 0) {
                    showToast(
                        'Siblings synced: ' + channelsOk + ' channel SPRICE(s) → '
                        + (sibN || modalSiblingSkus.length) + ' sibling SKU(s)'
                        + ' (same CPN/DSC/STD rules as this SKU)',
                        'success'
                    );
                } else {
                    showToast(
                        'Siblings ON for ' + sku + ' (+' + modalSiblingSkus.length
                        + ') — set SPRICE / CPN and they will apply to siblings too',
                        'success'
                    );
                }
            });
        }

        $(document).on('change', '#modal-siblings-apply-cb', function() {
            const sku = getModalPrimarySku();
            const on = $(this).is(':checked');
            if (!sku) {
                if (on) {
                    showToast('Open a SKU details modal first', 'error');
                    $(this).prop('checked', false);
                }
                return;
            }
            // Remember preference for this SKU (restored next time the modal opens)
            saveSiblingsSettingsNow(); // tick state + addition, ticked or unticked
            if (!on) return;
            if (!modalSiblingSkus.length) {
                // Re-fetch once in case count was stale
                refreshModalSiblingSkus(sku);
                setTimeout(function() {
                    if (!modalSiblingSkus.length) {
                        showToast('No sibling SKUs found for this parent', 'error');
                    } else {
                        turnOnSiblingsAndSync(sku);
                    }
                }, 400);
                return;
            }
            turnOnSiblingsAndSync(sku);
        });
        // Type filter: the channel's Type (B2C / B2B / B2B W/o / C2C / Hs) — the same value the Type column shows.
        function modalTypeKeyOf(mp) {
            const group = chModalGroupOfKey(chpushKey(mp));
            if (!group) return '';
            const g = String(group).toLowerCase().trim();
            if (g === CHPUSH_NOSHIP_GROUP.toLowerCase()) return 'b2b w/o';
            if (g === CHPUSH_B2C_NOSHIP_GROUP.toLowerCase()) return 'b2c w/o';
            if (g === 'high shipping') return 'hs';
            return g;
        }

        function getModalGroupValue() {
            return String($('#modal-group-select').val() || '');
        }

        function syncModalGroupSelects(group) {
            const val = group == null ? getModalGroupValue() : String(group || '');
            $('#modal-group-select, #modal-group-select-bar').val(val);
        }

        function marketplaceInModalGroup(mp, group) {
            if (!group) return true;
            return modalTypeKeyOf(mp) === String(group).toLowerCase();
        }

        function getVisibleModalRowCbs() {
            return $('#ovl30DetailsTableBody tr:visible .ovl30-prc-row-cb');
        }

        function syncOvl30SelectAllHeader() {
            const $cbs = getVisibleModalRowCbs();
            const total = $cbs.length;
            const checked = $cbs.filter(':checked').length;
            const $all = $('#ovl30-select-all-cb');
            if (!$all.length) return;
            if (!total) {
                $all.prop({ checked: false, indeterminate: false });
                return;
            }
            $all.prop('checked', checked === total);
            $all.prop('indeterminate', checked > 0 && checked < total);
        }

        /** Filter channel rows by Type. Pass { selectChannels: true } to also check matching boxes. */
        function applyModalGroupFilter(opts) {
            const selectChannels = !!(opts && opts.selectChannels);
            const group = getModalGroupValue();
            syncModalGroupSelects(group);

            $('#ovl30DetailsTableBody tr[data-marketplace]').each(function() {
                const mp = $(this).attr('data-marketplace');
                $(this).toggle(marketplaceInModalGroup(mp, group));
            });

            if (selectChannels && group) {
                modalSelectedChannels.clear();
                $('#ovl30DetailsTableBody .ovl30-prc-row-cb').each(function() {
                    const mp = String($(this).attr('data-marketplace') || '');
                    const match = marketplaceInModalGroup(mp, group);
                    $(this).prop('checked', match);
                    if (match && mp) modalSelectedChannels.add(mp);
                });
                updateModalPrcSelectedCount();
            }
            syncOvl30SelectAllHeader();
        }

        function updateModalPrcSelectedCount() {
            const n = modalSelectedChannels.size;
            $('#modal-selected-channels-count').text(
                n > 0 ? `(${n} channel${n > 1 ? 's' : ''} selected)` : '(select channels)'
            );
            syncOvl30SelectAllHeader();
        }

        function exitModalPricePctMode(rerender) {
            modalPrcModeActive = false;
            modalDecreaseModeActive = false;
            modalIncreaseModeActive = false;
            modalSamePriceModeActive = false;
            modalClearSpriceModeActive = false;
            modalSelectedChannels.clear();
            $('#ovl30-select-all-cb').prop({ checked: false, indeterminate: false });
            $('#modal-discount-input-container').hide();
            $('#modal-price-pct-btn').removeClass('btn-danger btn-warning btn-success btn-info').addClass('btn-primary')
                .attr('title', 'Prc Mode')
                .html('<i class="fas fa-percent"></i>');
            $('#modal-apply-discount-btn').html('<i class="fas fa-check"></i> Apply');
            $('#modal-discount-type-select-wrap').show();
            $('#modal-discount-input-label').text('By how much:');
            $('#modal-discount-percentage-input').val('').show().attr('placeholder', 'e.g. 10 or 2.50');
            if (rerender !== false && ovl30ModalData.length) {
                renderMarketplaceData();
            } else {
                $('#ovl30DetailsTableBody .ovl30-prc-row-cb').prop('checked', false);
                syncOvl30SelectAllHeader();
            }
        }

        function setModalPricePctMode(mode) {
            if (mode === 'cancel') {
                exitModalPricePctMode(true);
                return;
            }
            modalPrcModeActive = true;
            modalDecreaseModeActive = (mode === 'decrease');
            modalIncreaseModeActive = (mode === 'increase');
            modalSamePriceModeActive = (mode === 'same');
            modalClearSpriceModeActive = (mode === 'clear');
            modalSelectedChannels.clear();
            $('#modal-discount-input-container').show();
            $('#modal-discount-percentage-input').val('');
            updateModalPrcSelectedCount();

            if (mode === 'decrease') {
                $('#modal-discount-type-select-wrap').show();
                $('#modal-discount-percentage-input').show();
                $('#modal-discount-input-label').text('By how much:');
                $('#modal-discount-percentage-input').attr('placeholder', 'e.g. 10 or 2.50');
                $('#modal-price-pct-btn').removeClass('btn-primary btn-success btn-info btn-danger').addClass('btn-warning')
                    .attr('title', 'Decrease')
                    .html('<i class="fas fa-minus-circle"></i>');
                $('#modal-apply-discount-btn').html('<i class="fas fa-check"></i> Apply Decrease');
            } else if (mode === 'increase') {
                $('#modal-discount-type-select-wrap').show();
                $('#modal-discount-percentage-input').show();
                $('#modal-discount-input-label').text('By how much:');
                $('#modal-discount-percentage-input').attr('placeholder', 'e.g. 10 or 2.50');
                $('#modal-price-pct-btn').removeClass('btn-primary btn-warning btn-info btn-danger').addClass('btn-success')
                    .attr('title', 'Increase')
                    .html('<i class="fas fa-plus-circle"></i>');
                $('#modal-apply-discount-btn').html('<i class="fas fa-check"></i> Apply Increase');
            } else if (mode === 'same') {
                $('#modal-discount-type-select-wrap').hide();
                $('#modal-discount-percentage-input').show();
                $('#modal-discount-input-label').text('Same Price ($):');
                $('#modal-discount-percentage-input').attr('placeholder', 'Enter price (e.g. 19.99)');
                $('#modal-price-pct-btn').removeClass('btn-primary btn-warning btn-success btn-danger').addClass('btn-info')
                    .attr('title', 'Same Price')
                    .html('<i class="fas fa-equals"></i>');
                $('#modal-apply-discount-btn').html('<i class="fas fa-check"></i> Apply Same Price');
            } else if (mode === 'clear') {
                $('#modal-discount-type-select-wrap').hide();
                $('#modal-discount-percentage-input').hide();
                $('#modal-discount-input-label').text('Clear SPRICE on selected channels');
                $('#modal-price-pct-btn').removeClass('btn-primary btn-warning btn-success btn-info').addClass('btn-danger')
                    .attr('title', 'Clear SPRICE')
                    .html('<i class="fas fa-eraser"></i>');
                $('#modal-apply-discount-btn').html('<i class="fas fa-eraser"></i> Clear SPRICE');
            }
            if (ovl30ModalData.length) {
                renderMarketplaceData();
            }
        }

        function getOvl30SortCompare() {
            const val = (ovl30ModalSortBy || 'l30_desc').toString();
            const [field, dir] = val.split('_');
            const asc = dir === 'asc' ? 1 : -1;
            return function(a, b) {
                let cmp = 0;
                if (field === 'l30') {
                    cmp = parseInt(a.l30 || 0) - parseInt(b.l30 || 0);
                } else if (field === 'marketplace') {
                    cmp = (a.marketplace || '').toLowerCase().localeCompare((b.marketplace || '').toLowerCase());
                } else if (field === 'type') {
                    const ta = String(chModalGroupOfKey(chpushKey(a.marketplace)) || '').toLowerCase();
                    const tb = String(chModalGroupOfKey(chpushKey(b.marketplace)) || '').toLowerCase();
                    cmp = ta.localeCompare(tb);
                } else if (field === 'miss') {
                    // listed (has a price) vs missing
                    cmp = (parseFloat(a.price || 0) > 0 ? 1 : 0) - (parseFloat(b.price || 0) > 0 ? 1 : 0);
                } else if (field === 'review') {
                    cmp = (parseFloat(a.review_rating) || 0) - (parseFloat(b.review_rating) || 0);
                    if (cmp === 0) cmp = (parseInt(a.review_count, 10) || 0) - (parseInt(b.review_count, 10) || 0);
                } else if (field === 'lmp') {
                    cmp = (parseFloat(a.lmp_price) || 0) - (parseFloat(b.lmp_price) || 0);
                } else if (field === 'link') {
                    const nl = (r) => (r.buyer_link ? 1 : 0) + (r.seller_link ? 1 : 0);
                    cmp = nl(a) - nl(b);
                } else if (field === 'sel') {
                    cmp = (modalSelectedChannels.has(String(a.marketplace || '')) ? 1 : 0) - (modalSelectedChannels.has(String(b.marketplace || '')) ? 1 : 0);
                } else if (field === 'push') {
                    cmp = (parseFloat(a.sprice || 0) > 0 ? 1 : 0) - (parseFloat(b.sprice || 0) > 0 ? 1 : 0);
                } else if (field === 'hist') {
                    const hc = (r) => (Array.isArray(r.push_history) ? r.push_history.length : 0);
                    cmp = hc(a) - hc(b);
                } else if (field === 'price') {
                    cmp = parseFloat(a.price || 0) - parseFloat(b.price || 0);
                } else if (field === 'views') {
                    cmp = parseInt(a.views || 0) - parseInt(b.views || 0);
                } else if (field === 'cvr') {
                    const va = parseInt(a.views || 0), vb = parseInt(b.views || 0);
                    const la = parseInt(a.l30 || 0), lb = parseInt(b.l30 || 0);
                    const cvrA = va > 0 ? (la / va) * 100 : 0;
                    const cvrB = vb > 0 ? (lb / vb) * 100 : 0;
                    cmp = cvrA - cvrB;
                } else if (field === 'groi' || field === 'nroi') {
                    const calcRoi = (row, net) => {
                        const p = parseFloat(row.price || 0);
                        const lpV = parseFloat(row.lp || 0);
                        const shipV = parseFloat(row.ship || 0);
                        const marginV = parseFloat(row.margin || 0.80);
                        const adsPct = parseFloat(row.tacos_ch || 0);
                        const mp = String(row.marketplace || '').toLowerCase();
                        if (!(lpV > 0) || !(p > 0)) return 0;
                        const gross = p * marginV - lpV - shipV;
                        const groiV = (gross / lpV) * 100;
                        // Temu/Temu2: NROI% = GROI% − Ads% (same as /temu-decrease)
                        if (net && (mp === 'temu' || mp === 'temu2')) {
                            return adsPct === 100 ? groiV : (groiV - adsPct);
                        }
                        const profit = net ? (gross - p * (adsPct / 100)) : gross;
                        return (profit / lpV) * 100;
                    };
                    cmp = calcRoi(a, field === 'nroi') - calcRoi(b, field === 'nroi');
                } else if (field === 'gpft') {
                    cmp = parseFloat(a.gpft || 0) - parseFloat(b.gpft || 0);
                } else if (field === 'ad') {
                    // Ads% column uses channel Ads% (tacos_ch)
                    cmp = parseFloat(a.tacos_ch || 0) - parseFloat(b.tacos_ch || 0);
                } else if (field === 'npft') {
                    cmp = parseFloat(a.npft || 0) - parseFloat(b.npft || 0);
                } else if (field === 'sprice') {
                    cmp = parseFloat(a.sprice || 0) - parseFloat(b.sprice || 0);
                } else if (field === 'snroi') {
                    const lpA = parseFloat(a.lp || 0), shipA = parseFloat(a.ship || 0), marginA = parseFloat(a.margin || 0.80);
                    const lpB = parseFloat(b.lp || 0), shipB = parseFloat(b.ship || 0), marginB = parseFloat(b.margin || 0.80);
                    const adsA = parseFloat(a.tacos_ch || 0), adsB = parseFloat(b.tacos_ch || 0);
                    const sA = parseFloat(a.sprice || 0), sB = parseFloat(b.sprice || 0);
                    let nA = 0, nB = 0;
                    if (lpA > 0 && sA > 0) nA = ((sA * marginA - lpA - shipA - sA * (adsA / 100)) / lpA) * 100;
                    if (lpB > 0 && sB > 0) nB = ((sB * marginB - lpB - shipB - sB * (adsB / 100)) / lpB) * 100;
                    cmp = nA - nB;
                } else if (field === 'sgpft') {
                    const lpA = parseFloat(a.lp || 0), shipA = parseFloat(a.ship || 0), marginA = parseFloat(a.margin || 0.80);
                    const lpB = parseFloat(b.lp || 0), shipB = parseFloat(b.ship || 0), marginB = parseFloat(b.margin || 0.80);
                    const sA = parseFloat(a.sprice || 0), sB = parseFloat(b.sprice || 0);
                    let sgA = 0, sgB = 0;
                    if (sA > 0) sgA = ((sA * marginA - shipA - lpA) / sA) * 100;
                    if (sB > 0) sgB = ((sB * marginB - shipB - lpB) / sB) * 100;
                    cmp = sgA - sgB;
                } else if (field === 'spft') {
                    const l30A = parseInt(a.l30 || 0), l30B = parseInt(b.l30 || 0);
                    const adA = parseFloat(a.ad || 0), adB = parseFloat(b.ad || 0);
                    const lpA = parseFloat(a.lp || 0), shipA = parseFloat(a.ship || 0), marginA = parseFloat(a.margin || 0.80);
                    const lpB = parseFloat(b.lp || 0), shipB = parseFloat(b.ship || 0), marginB = parseFloat(b.margin || 0.80);
                    const sA = parseFloat(a.sprice || 0), sB = parseFloat(b.sprice || 0);
                    let spA = 0, spB = 0;
                    if (sA > 0) { const sgA = ((sA * marginA - shipA - lpA) / sA) * 100; spA = l30A === 0 ? sgA : sgA - adA; }
                    if (sB > 0) { const sgB = ((sB * marginB - shipB - lpB) / sB) * 100; spB = l30B === 0 ? sgB : sgB - adB; }
                    cmp = spA - spB;
                } else if (field === 'sroi') {
                    const lpA = parseFloat(a.lp || 0), shipA = parseFloat(a.ship || 0), marginA = parseFloat(a.margin || 0.80);
                    const lpB = parseFloat(b.lp || 0), shipB = parseFloat(b.ship || 0), marginB = parseFloat(b.margin || 0.80);
                    const sA = parseFloat(a.sprice || 0), sB = parseFloat(b.sprice || 0);
                    let rA = 0, rB = 0;
                    if (lpA > 0 && sA > 0) rA = ((sA * marginA - lpA - shipA) / lpA) * 100;
                    if (lpB > 0 && sB > 0) rB = ((sB * marginB - lpB - shipB) / lpB) * 100;
                    cmp = rA - rB;
                }
                return cmp * asc;
            };
        }

        function updateOvl30SortIcons() {
            const val = (ovl30ModalSortBy || 'l30_desc').toString();
            const [field, dir] = val.split('_');
            $('#ovl30DetailsModal .modal-vertical-header th.ovl30-sortable').each(function() {
                const $th = $(this);
                const sortField = $th.data('sort');
                const $icon = $th.find('.ovl30-sort-icon');
                $icon.removeClass('fa-sort-up fa-sort-down active').addClass('fa-sort');
                if (sortField === field) {
                    $icon.removeClass('fa-sort').addClass(dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down').addClass('active');
                }
            });
        }

        // v2: invalidate old vertical-header widths that break horizontal alignment
        const OVL30_COL_WIDTHS_KEY = 'priceIncrease_ovl30_col_widths_v6';
        let ovl30ManualColWidths = false;
        try {
            localStorage.removeItem('priceIncrease_ovl30_col_widths');
            localStorage.removeItem('priceIncrease_ovl30_col_widths_v2');
            localStorage.removeItem('priceIncrease_ovl30_col_widths_v3');
        } catch (e) {}

        function loadOvl30SavedColWidths() {
            try {
                const raw = localStorage.getItem(OVL30_COL_WIDTHS_KEY);
                if (!raw) return null;
                const parsed = JSON.parse(raw);
                return (parsed && typeof parsed === 'object') ? parsed : null;
            } catch (e) { return null; }
        }
        function saveOvl30ColWidths(map) {
            try { localStorage.setItem(OVL30_COL_WIDTHS_KEY, JSON.stringify(map || {})); } catch (e) {}
        }
        function applyOvl30ColWidths(map) {
            if (!map) return;
            const $ths = $('#ovl30DetailsTable thead tr.modal-vertical-header th');
            $ths.each(function(idx) {
                const w = parseInt(map[idx], 10);
                if (!w || w < 24) return;
                $(this).css({ width: w + 'px', minWidth: w + 'px', maxWidth: w + 'px' });
                $('#ovl30DetailsTable tbody td:nth-child(' + (idx + 1) + '), #ovl30DetailsTable thead tr.modal-totals-row th:nth-child(' + (idx + 1) + ')')
                    .css({ width: w + 'px', minWidth: w + 'px', maxWidth: w + 'px' });
            });
        }
        function collectOvl30ColWidths() {
            const map = {};
            $('#ovl30DetailsTable thead tr.modal-vertical-header th').each(function(idx) {
                const w = Math.round($(this).outerWidth());
                if (w > 0) map[idx] = w;
            });
            return map;
        }
        function setOvl30ManualWidthMode(on) {
            ovl30ManualColWidths = !!on;
            $('#ovl30DetailsModal').toggleClass('ovl30-cols-manual', ovl30ManualColWidths);
            const tableEl = document.getElementById('ovl30DetailsTable');
            if (!tableEl) return;
            if (ovl30ManualColWidths) {
                tableEl.style.width = 'max-content';
                tableEl.style.minWidth = '100%';
                tableEl.style.tableLayout = 'fixed';
            }
        }
        function applyWidthToOvl30Col(colIdx, newW) {
            const $th = $('#ovl30DetailsTable thead tr.modal-vertical-header th').eq(colIdx);
            $th.css({ width: newW + 'px', minWidth: newW + 'px', maxWidth: newW + 'px' });
            $('#ovl30DetailsTable tbody td:nth-child(' + (colIdx + 1) + '), #ovl30DetailsTable thead tr.modal-totals-row th:nth-child(' + (colIdx + 1) + ')')
                .css({ width: newW + 'px', minWidth: newW + 'px', maxWidth: newW + 'px' });
        }

        function initOvl30ColResizers() {
            $('#ovl30DetailsTable thead tr.modal-vertical-header th').each(function() {
                const $th = $(this);
                if ($th.find('.ovl30-col-resizer').length) return;
                $th.append('<div class="ovl30-col-resizer" title="Drag to resize column"></div>');
            });
        }

        // Drag ◂▸ grips on OV L30 headers (same look/feel as Tabulator)
        (function bindOvl30ColResize() {
            let resizing = false;
            let startX = 0;
            let startW = 0;
            let colIdx = -1;

            $(document).on('mousedown', '#ovl30DetailsModal .ovl30-col-resizer', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const $th = $(this).closest('th');
                resizing = true;
                startX = e.pageX;
                startW = $th.outerWidth();
                colIdx = $th.index();
                $(this).addClass('is-resizing');
                $('body').addClass('ovl30-col-resizing');
                setOvl30ManualWidthMode(true);
            });
            $(document).on('mousemove.ovl30Resize', function(e) {
                if (!resizing || colIdx < 0) return;
                applyWidthToOvl30Col(colIdx, Math.max(28, Math.round(startW + (e.pageX - startX))));
            });
            $(document).on('mouseup.ovl30Resize', function() {
                if (!resizing) return;
                resizing = false;
                $('body').removeClass('ovl30-col-resizing');
                $('#ovl30DetailsModal .ovl30-col-resizer').removeClass('is-resizing');
                saveOvl30ColWidths(collectOvl30ColWidths());
                ovl30JustResizedCol = true;
                setTimeout(function() { ovl30JustResizedCol = false; }, 0);
                colIdx = -1;
            });
        })();

        /** Prefer readable font; scroll horizontally instead of shrinking below MIN.
         *  Skipped when user has manually resized columns (Tabulator-like widths win). */
        function autoFitOvl30TableFont() {
            const wrap = document.querySelector('#ovl30DetailsModal .ovl30-table-wrap');
            const tableEl = document.getElementById('ovl30DetailsTable');
            if (!wrap || !tableEl || !$('#ovl30DetailsModal').hasClass('show')) return;

            initOvl30ColResizers();

            // Restore / keep manual widths — do not crush them with autofit
            const saved = loadOvl30SavedColWidths();
            if (ovl30ManualColWidths || (saved && Object.keys(saved).length)) {
                setOvl30ManualWidthMode(true);
                applyOvl30ColWidths(saved || collectOvl30ColWidths());
                wrap.style.setProperty('--ovl30-fs', '14px');
                return;
            }

            const avail = wrap.clientWidth;
            if (avail < 80) return;

            const MIN_FS = 14;
            const MAX_FS = 16;
            const applyFs = (fs) => {
                wrap.style.setProperty('--ovl30-fs', fs + 'px');
            };

            // Measure natural width; pick largest that fits, but never below MIN_FS
            tableEl.style.width = 'max-content';
            tableEl.style.tableLayout = 'auto';

            let best = MIN_FS;
            for (let fs = MIN_FS; fs <= MAX_FS; fs += 0.5) {
                applyFs(fs);
                void tableEl.offsetWidth;
                if (tableEl.scrollWidth <= avail + 1) {
                    best = fs;
                } else {
                    break;
                }
            }
            applyFs(best);
            // If still wider than viewport at MIN_FS, keep natural width + horizontal scroll
            void tableEl.offsetWidth;
            if (tableEl.scrollWidth > avail + 1) {
                tableEl.style.width = 'max-content';
                tableEl.style.tableLayout = 'auto';
            } else {
                tableEl.style.width = '100%';
                tableEl.style.tableLayout = 'fixed';
            }
            // Sticky totals offset = actual horizontal header height
            const headerRow = tableEl.querySelector('thead tr.modal-vertical-header');
            const headerH = headerRow ? Math.ceil(headerRow.getBoundingClientRect().height) : 34;
            wrap.style.setProperty('--ovl30-header-h', Math.max(28, headerH) + 'px');
            initOvl30ColResizers();
        }

        let ovl30AutoFitTimer = null;
        function scheduleAutoFitOvl30TableFont() {
            clearTimeout(ovl30AutoFitTimer);
            ovl30AutoFitTimer = setTimeout(autoFitOvl30TableFont, 50);
        }

        $(window).on('resize', function() {
            if ($('#ovl30DetailsModal').hasClass('show')) {
                scheduleAutoFitOvl30TableFont();
            }
        });
        $('#ovl30DetailsModal').on('shown.bs.modal', function() {
            scheduleAutoFitOvl30TableFont();
        });

        /** Channels that show AMM channel Ads% in Ads column — SPFT must subtract that same %. */
        function ovl30UsesChannelAdsForSpft(mpLower) {
            mpLower = String(mpLower || '').toLowerCase();
            return mpLower === 'amazon' || mpLower === 'fba'
                || mpLower === 'tiktok' || mpLower === 'tiktok2' || mpLower === 'tiktok 2'
                || mpLower === 'bestbuy' || mpLower === 'macy' || mpLower === 'aliexpress'
                || mpLower === 'reverb'
                || mpLower === 'sb2c' || mpLower === 'shopify' || mpLower === 'shopifyb2c'
                || ['ebay', 'ebay1', 'ebaytwo', 'ebay2', 'ebaythree', 'ebay3'].includes(mpLower);
        }

        // Channel Master "extra" channels (rows from PricingMasterExtraChannels) — normalized keys (lowercase, a-z0-9 only)
        const OVL30_EXTRA_EDITABLE = new Set([
            'wayfair', 'temu3', 'alibaba', 'newegg', 'pls', 'depop', 'vinted', 'instagramshop',
            'mercariwship', 'mercariwoship', 'fbmarketplace', 'b2b', 'cjdropshipping'
        ]);

        function renderMarketplaceData(data) {
            if (data && data.length > 0) {
                ovl30ModalData = data.slice();
            }
            const toRender = ovl30ModalData.length ? ovl30ModalData : (data || []);
            if (!toRender.length) {
                showModalEmpty($('#modalSkuName').text());
                return;
            }
            const sorted = toRender.slice().filter(function(item) {
                const mp = String(item.marketplace || '').toLowerCase();
                // Walmart / Tiendamia removed from /price-increase
                return mp !== 'walmart' && mp !== 'tiendamia';
            });
            sorted.sort(getOvl30SortCompare());
            data = sorted;

            let html = '';
            let totalPrice = 0;
            let totalViews = 0;
            let totalL30 = 0;
            let totalViewsForCVR = 0;  // Exclude Reverb for avg CVR
            let totalL30ForCVR = 0;    // Exclude Reverb for avg CVR
            let totalCVR = 0;
            let totalPftAmount = 0; // Sum of PFT amounts
            let totalNpftAmount = 0; // Sum of NPFT amounts
            let totalSalesAmount = 0; // Sum of sales amounts
            let totalAdsAmount = 0; // Sum of implied ads $ = sales × Ads%
            let totalCogsAmount = 0; // Sum of LP × L30 (for sales-weighted GROI/NROI)
            let totalSPRICE = 0;
            let totalSGPFT = 0;
            let totalSPFT = 0;
            let totalSROI = 0;
            let totalSNROI = 0;
            let cvrCount = 0;
            let spriceCount = 0;
            let sgpftCount = 0;
            let spftCount = 0;
            let sroiCount = 0;
            let snroiCount = 0;
            
            data.forEach(item => {
                // Show all channels; mute / dash metrics when not listed (do not hide)
                const isListed = !(item.is_listed === false || item.is_listed === 0
                    || item.is_listed === '0' || item.is_listed === 'false');
                const rowClass = !isListed ? 'table-secondary' : '';
                const textClass = !isListed ? 'text-muted fst-italic' : '';
                
                // Calculate CVR% (L30 / Views * 100). null/undefined views → N/A (channel has no view data)
                const viewsMissing = item.views === null || item.views === undefined || item.views === '';
                const views = viewsMissing ? 0 : (parseInt(item.views, 10) || 0);
                const l30 = parseInt(item.l30 || 0);
                const cvr = (!viewsMissing && views > 0) ? (l30 / views) * 100 : 0;
                let gpft = parseFloat(item.gpft || 0);
                const ad = parseFloat(item.ad || 0);
                const mpLower = (item.marketplace || '').toLowerCase();
                const isDobaMp = mpLower === 'doba';
                const isReverbMp = mpLower === 'reverb';
                const isEbayMp = ['ebay', 'ebay1', 'ebaytwo', 'ebay2', 'ebaythree', 'ebay3'].includes(mpLower);
                const isPpMp = mpLower === 'ppower' || mpLower === 'purchasingpower' || mpLower === 'purchase';
                const isTdMp = mpLower === 'topdawg';
                const isSheinMp = mpLower === 'shein';
                const isFaireMp = mpLower === 'faire';
                const isTiktok2Mp = mpLower === 'tiktok2' || mpLower === 'tiktok 2';
                // Doba/PPower/TopDawg/Shein/Faire: Ads% = 0; TikTok 2 uses Amazon formula (ship + Ads)
                const isNoAdsMp = isDobaMp || isPpMp || isTdMp || isSheinMp || isFaireMp;
                // Temu: every row uses aggregate Ads% (~2.6%) — same as /temu-decrease badgeAvgAds
                const isTemuMpRow = mpLower === 'temu';
                const isTemu2MpRow = mpLower === 'temu2';
                const tacosCh = (isNoAdsMp || isTemu2MpRow) ? 0 : parseFloat(item.tacos_ch || 0);
                const adsDisplay = tacosCh;
                // NPFT% = GPFT% − Ads%; Temu skips subtract when Ads%=100 (same as /temu-decrease)
                let npft;
                if (isNoAdsMp || isTemu2MpRow) {
                    npft = gpft;
                } else if (isTemuMpRow && tacosCh === 100) {
                    npft = gpft;
                } else {
                    npft = gpft - tacosCh;
                }

                // SPRICE and calculated values
                const price = parseFloat(item.price || 0);
                const lp = parseFloat(item.lp || 0);
                // Product-master ship on data-ship for Apply; GPFT/ROI formulas zero ship for TD/Faire/SB2B only.
                // PPower uses Ship BB in GROI too — same as its GPFT and /purchasing-power-pricing (was zeroed → GROI 923% vs GPFT 4%)
                const rawShip = parseFloat(item.ship || 0) || 0;
                const isSb2bMp = (mpLower === 'sb2b' || mpLower === 'shopifyb2b' || mpLower === 'shopify_b2b');
                const ship = (isTdMp || isFaireMp || isSb2bMp) ? 0 : rawShip;
                // eBay / Temu / Temu2 from marketplace_percentages; Doba 0.95; Reverb 0.85; PPower 0.65; others 0.80
                const isEbay1Mp = ['ebay', 'ebay1', 'ebayone'].includes(mpLower);
                const isEbay23Mp = ['ebay2', 'ebaytwo', 'ebay3', 'ebaythree'].includes(mpLower);
                const margin = (item.margin !== null && item.margin !== undefined && item.margin !== '')
                    ? parseFloat(item.margin)
                    : ((isEbay1Mp || isEbay23Mp || isTemuMpRow || isTemu2MpRow) ? marketplaceTakeHome(mpLower)
                        : (isDobaMp ? 0.95 : ((isReverbMp) ? 0.85 : (isPpMp ? 0.65 : (isTdMp ? 0 : 0.80)))));
                // TopDawg / Faire / SB2B: SPRICE = (STD × marketplace%) − Ship (same as getBreakdownData / PEF)
                let sprice = parseFloat(item.sprice || 0);
                const stdForApply = parseFloat(item.standard_price) || 0;
                // Prefer row ship; fall back to any positive ship in this modal payload (Amazon)
                let applyShip = rawShip;
                // PPower uses its own Ship BB only — never another channel's ship (Amazon ship etc.)
                if (!isPpMp && !(applyShip > 0) && Array.isArray(toRender)) {
                    for (let si = 0; si < toRender.length; si++) {
                        const sn = parseFloat(toRender[si].ship);
                        if (isFinite(sn) && sn > 0) { applyShip = sn; break; }
                    }
                }
                if (isSb2bMp || isTdMp || isFaireMp) {
                    const ruleBase = stdForApply > 0 ? stdForApply : price;
                    const spriceRate = (isFinite(margin) && margin > 0) ? margin : 0.80;
                    if (ruleBase > 0) {
                        sprice = Math.max(0.01, Math.round(((ruleBase * spriceRate) - applyShip) * 100) / 100);
                        item.sprice = sprice;
                        if (!(rawShip > 0) && applyShip > 0) item.ship = applyShip;
                    }
                } else if (isPpMp) {
                    // Purchase: (STD × 1.15) − Ship
                    const ruleBase = stdForApply > 0 ? stdForApply : price;
                    if (ruleBase > 0) {
                        sprice = Math.max(0.01, Math.round(((ruleBase * 1.15) - applyShip) * 100) / 100);
                        item.sprice = sprice;
                        if (!(rawShip > 0) && applyShip > 0) item.ship = applyShip;
                    }
                }

                // Temu/Temu2 GPFT% on Full Temu Price — same as /temu-decrease
                if ((isTemuMpRow || isTemu2MpRow) && price > 0 && margin > 0) {
                    const fullPrice = temuFullPriceFromItem(item);
                    if (fullPrice > 0) {
                        gpft = ((fullPrice * margin - lp - ship) / fullPrice) * 100;
                        npft = (isTemu2MpRow || tacosCh === 100) ? gpft : (gpft - tacosCh);
                    }
                }

                // GROI% = (Price × Margin − LP − Ship) ÷ LP × 100
                // Doba NROI = GROI (no ads); Temu uses GROI−Ads%; Reverb/others: dollar-ads/LP
                let groi = 0, nroi = 0;
                if (lp > 0 && price > 0) {
                    const grossProfit = price * margin - lp - ship;
                    groi = (grossProfit / lp) * 100;
                    if (isNoAdsMp || isTemu2MpRow) {
                        nroi = groi;
                    } else if (isTemuMpRow) {
                        nroi = (tacosCh === 100) ? groi : (groi - tacosCh);
                    } else {
                        const adsPerUnit = price * (tacosCh / 100);
                        nroi = ((grossProfit - adsPerUnit) / lp) * 100;
                    }
                }
                let sgpft = 0, spft = 0, sroi = 0, snroi = 0;
                if (sprice > 0) {
                    // Temu/Temu2: SGPFT on SPRICE × margin; SROI on S Recovery × 0.88 — same as /temu-decrease
                    const isTemuMp = (mpLower === 'temu' || mpLower === 'temu2');
                    const calcSp = isTemuMp ? (sprice <= 26.99 ? sprice + 2.99 : sprice) : sprice;
                    const temuSug = isTemuMp ? temuSuggestedPercents(sprice, margin, lp, ship, tacosCh, isTemu2MpRow) : null;
                    sgpft = isTemuMp
                        ? temuSug.sgpft
                        : ((calcSp * margin - ship - lp) / calcSp) * 100;
                    // Doba/Temu2: SPFT = SGPFT; Amazon/eBay/TikTok/Temu/etc: SPFT = SGPFT − channel Ads%
                    // (Ads column shows tacos_ch — must use same value, not SKU AD%)
                    if (isNoAdsMp || isTemu2MpRow) {
                        spft = sgpft;
                    } else if (ovl30UsesChannelAdsForSpft(mpLower) || isTemuMpRow) {
                        spft = (tacosCh === 100) ? sgpft : (sgpft - tacosCh);
                    } else {
                        spft = (l30 == 0 ? sgpft : (sgpft - ad));
                    }
                    sroi = isTemuMp
                        ? temuSug.sroi
                        : (lp > 0 ? ((calcSp * margin - lp - ship) / lp) * 100 : 0);
                    // SNROI%: Doba/Temu2 = SROI; Temu = SROI − Ads%; others (incl. Reverb) subtract SPRICE × Ads$
                    if (lp > 0) {
                        if (isNoAdsMp || isTemu2MpRow) {
                            snroi = sroi;
                        } else if (isTemuMpRow) {
                            snroi = (tacosCh === 100) ? sroi : (sroi - tacosCh);
                        } else {
                            const sGross = calcSp * margin - lp - ship;
                            const sAds = calcSp * (tacosCh / 100);
                            snroi = ((sGross - sAds) / lp) * 100;
                        }
                    }
                }
                
                // Every channel /cvr-master-save-suggested-data can store a SPRICE for is editable. The "extra" channels
                // (Wayfair, Temu 3, Alibaba, Newegg, PLS, Depop, Vinted, Instagram Shop, Mercari ×2, FB Marketplace) used to be
                // missing here, so they had no SPRICE box / checkbox and every toolbar ✓ (+$, discount, same price …) skipped them.
                const isEditable = ['amazon', 'doba', 'ebay', 'ebay1', 'ebaytwo', 'ebay2', 'ebaythree', 'ebay3', 'temu', 'temu2', 'tiktok', 'tiktok2', 'tiktok 2', 'bestbuy', 'bestbuyusa', 'macy', 'macys', 'reverb', 'sb2c', 'shopify', 'shopifyb2c', 'sb2b', 'shopifyb2b', 'fba', 'shein', 'faire', 'aliexpress', 'ppower', 'purchasingpower', 'purchase', 'topdawg'].includes(mpLower)
                    || OVL30_EXTRA_EDITABLE.has(mpLower.replace(/[^a-z0-9]/g, ''));
                // STD-rule channels stay editable even when listing metrics are missing
                const forceEditableStdRule = isSb2bMp || isTdMp || isFaireMp || isPpMp;
                // A saved SPRICE alone keeps a channel editable / pushable even when the listing metrics are missing (e.g. AliExpress, Macy "not listed")
                const hasSavedSprice = sprice > 0;
                const canEditSprice = isEditable && (isListed || forceEditableStdRule || hasSavedSprice);
                
                // Color coding for CVR%
                let cvrColor = '';
                if (cvr < 1) cvrColor = '#a00211'; // Dark red
                else if (cvr >= 1 && cvr < 3) cvrColor = '#ffc107'; // Yellow
                else if (cvr >= 3 && cvr < 5) cvrColor = '#28a745'; // Green
                else cvrColor = '#e83e8c'; // Pink
                
                // MetricPctColors: GPFT / NPFT / SGPFT / SPFT / SROI / GROI / NROI / SNROI
                let gpftColor = '';
                let gpftStyle = (window.MetricPctColors && MetricPctColors.gpftStyle(gpft)) || '';
                let adColor = '';
                let npftColor = '';
                let npftStyle = (window.MetricPctColors && MetricPctColors.npftStyle(npft)) || '';
                
                // Ads% color — Temu uses per-SKU Ads%; others use channel Ads%
                const adsColorVal = isTemuMpRow ? adsDisplay : tacosCh;
                if (adsColorVal < 5) adColor = '#e83e8c';
                else if (adsColorVal <= 10) adColor = '#28a745';
                else adColor = '#a00211';
                
                const sgpftStyle = (window.MetricPctColors && MetricPctColors.gpftStyle(sgpft)) || '';
                const sgpftColor = (window.MetricPctColors && MetricPctColors.gpftColor(sgpft)) || '';
                const spftStyle = (window.MetricPctColors && MetricPctColors.npftStyle(spft)) || '';
                const spftColor = (window.MetricPctColors && MetricPctColors.npftColor(spft)) || '';
                // SROI on this page is gross (SGROI); SNROI is net
                const sroiStyle = (window.MetricPctColors && MetricPctColors.groiStyle(sroi)) || '';
                const sroiColor = (window.MetricPctColors && MetricPctColors.groiColor(sroi)) || '';

                const groiColor = (window.MetricPctColors && MetricPctColors.groiColor(groi)) || '';
                const nroiColor = (window.MetricPctColors && MetricPctColors.nroiColor(nroi)) || '';
                const snroiColor = (window.MetricPctColors && MetricPctColors.nroiColor(snroi)) || '';
                
                // Add to totals only if listed
                if (isListed) {
                    // Calculate sold amount = price × L30 qty
                    const soldAmount = price * l30;
                    totalPrice += soldAmount;
                    if (!viewsMissing) {
                        totalViews += views;
                    }
                    totalL30 += l30;
                    // For avg CVR: exclude Reverb views and L30; skip channels with no views data
                    const isReverb = (item.marketplace || '').toLowerCase() === 'reverb';
                    if (!isReverb && !viewsMissing) {
                        totalViewsForCVR += views;
                        totalL30ForCVR += l30;
                    }
                    
                    // Calculate PFT amount = Sales Amount × GPFT%
                    const pftAmount = soldAmount * (gpft / 100);
                    totalPftAmount += pftAmount;
                    
                    // Calculate NPFT amount = Sales Amount × NPFT%
                    const npftAmount = soldAmount * (npft / 100);
                    totalNpftAmount += npftAmount;
                    
                    totalSalesAmount += soldAmount;
                    // Implied ads $ for this channel = sales × channel Ads%
                    totalAdsAmount += soldAmount * (tacosCh / 100);
                    // COGS $ = LP × qty sold (for sales-weighted GROI/NROI)
                    if (lp > 0 && l30 > 0) {
                        totalCogsAmount += lp * l30;
                    }
                    
                    if (cvr > 0) {
                        totalCVR += cvr;
                        cvrCount++;
                    }
                    if (sprice > 0) {
                        totalSPRICE += sprice;
                        spriceCount++;
                    }
                    if (sgpft !== 0) {
                        totalSGPFT += sgpft;
                        sgpftCount++;
                    }
                    if (spft !== 0) {
                        totalSPFT += spft;
                        spftCount++;
                    }
                    if (sroi !== 0) {
                        totalSROI += sroi;
                        sroiCount++;
                    }
                    if (snroi !== 0) {
                        totalSNROI += snroi;
                        snroiCount++;
                    }
                }
                
                // Push button when channel has API price push available and row is listed
                const pushableChannels = [
                    'amazon', 'doba',
                    'ebay', 'ebay1', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree',
                    'sb2c', 'shopify', 'shopifyb2c', 'sb2b', 'shopifyb2b',
                    'bestbuy', 'bestbuyusa', 'macy', 'macys',
                    'ppower', 'purchasingpower', 'purchase',
                    'reverb', 'fba', 'topdawg', 'temu', 'temu2',
                    'tiktok', 'tiktok1', 'tiktok2', 'tiktok 2',
                ];
                // Every channel /cvr-master-push-price accepts gets a push button (API push, or "save only" for channels without
                // a price API: Temu 3, Vinted, Depop, Instagram Shop, Mercari, FB Marketplace). Keys compared without spaces / symbols.
                const pushKeyNorm = String(item.marketplace || '').toLowerCase().replace(/[^a-z0-9]/g, '');
                const extraPushable = ['wayfair', 'temu3', 'alibaba', 'newegg', 'pls', 'depop', 'vinted', 'instagramshop',
                    'mercariwship', 'mercariwoship', 'fbmarketplace', 'bestbuyusa', 'macys', 'tiktokshop', 'shein', 'faire', 'aliexpress', 'ppower', 'purchasingpower', 'b2b', 'cjdropshipping'];
                // STD-rule channels (Faire, Purchasing Power, SB2B, TopDawg) stay editable without listing metrics, so their push button must too
                const canPushPrice = (pushableChannels.includes((item.marketplace || '').toLowerCase())
                    || pushableChannels.includes(pushKeyNorm) || extraPushable.includes(pushKeyNorm)) && (isListed || forceEditableStdRule || hasSavedSprice);
                const hasPushableSprice = parseFloat(item.sprice) > 0;

                // Price in red when LMP is available and LMP < Price
                const lmpForPrice = parseFloat(item.lmp_price);
                // Temu / Temu2 Price column: Full Temu Price (Base × 1.1364; +$2.99 if ≤ $26.99)
                const displayPrice = ((isTemuMpRow || isTemu2MpRow) && price > 0)
                    ? +temuFullPriceFromItem(item).toFixed(2)
                    : price;
                // Price vs LMP: ≤90% LMP → purple; 90%–LMP → dark green; > LMP → red
                let priceColorStyle = '';
                if (isListed && displayPrice > 0 && lmpForPrice > 0) {
                    const lmp90 = lmpForPrice * 0.90;
                    if (displayPrice > lmpForPrice) {
                        priceColorStyle = 'color:#a00211;font-weight:700;';
                    } else if (displayPrice <= lmp90) {
                        priceColorStyle = 'color:#4e0dab;font-weight:700;';
                    } else {
                        // Between LMP×0.90 and LMP (inclusive of LMP)
                        priceColorStyle = 'color:#006400;font-weight:700;';
                    }
                }
                // Rolling history dots — channel Price uses per-marketplace history (not blended avg_price)
                const chartSkuEsc = String(getModalPrimarySku() || item.sku || '')
                    .replace(/"/g, '&quot;');
                const chartMpEsc = String(item.marketplace || '')
                    .replace(/"/g, '&quot;');
                const priceChartDot = (isListed && chartSkuEsc && displayPrice > 0)
                    ? ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="channel_price"'
                        + ' data-sku="' + chartSkuEsc
                        + '" data-marketplace="' + chartMpEsc
                        + '" data-current-price="' + displayPrice.toFixed(2) + '"'
                        + ' style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;"'
                        + ' title="View ' + chartMpEsc + ' Price history (Rolling L30)"></i>'
                    : '';
                const cvrChartDot = (isListed && chartSkuEsc && !viewsMissing)
                    ? ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="cvr"'
                        + ' data-sku="' + chartSkuEsc
                        + '" style="cursor:pointer;color:#ff9c00;font-size:8px;vertical-align:middle;"'
                        + ' title="View CVR history (Rolling L30)"></i>'
                    : '';

                // L30 history dot — per-channel L30 over the last days
                const l30ChartDot = (isListed && chartSkuEsc && chartMpEsc)
                    ? ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="channel_l30"'
                        + ' data-sku="' + chartSkuEsc
                        + '" data-marketplace="' + chartMpEsc
                        + '" data-current-value="' + l30 + '"'
                        + ' style="cursor:pointer;color:#28a745;font-size:8px;vertical-align:middle;"'
                        + ' title="View ' + chartMpEsc + ' L30 history (Rolling L30)"></i>'
                    : '';

                const priceCellHtml = !isListed
                    ? '-'
                    : '<span style="' + priceColorStyle + '" title="' +
                        ((isTemuMpRow || isTemu2MpRow) && price > 0
                            ? ((isTemu2MpRow ? 'Temu2' : 'Temu') + ' Full Price (Base × 1.1364). R Price: $' + price.toFixed(2))
                            : '') +
                      '">$' + displayPrice.toFixed(2) + '</span>' + priceChartDot;

                const pushHistory = Array.isArray(item.push_history) ? item.push_history : [];
                const histCount = pushHistory.length;
                const histTitle = histCount
                    ? (histCount + ' push record(s) — click to view')
                    : 'No push history yet';
                const historyCell = '<button type="button" class="ovl30-history-btn'
                    + (histCount ? ' has-history' : '')
                    + '" data-marketplace="' + String(item.marketplace || '').replace(/"/g, '&quot;') + '"'
                    + ' title="' + histTitle.replace(/"/g, '&quot;') + '">'
                    + '<i class="fas fa-history"></i>'
                    + (histCount ? (' <span class="small">' + histCount + '</span>') : '')
                    + '</button>';
                
                // Miss: red = this channel has no price (same rule as the Missing L list), green = priced; eBay2 over 0.75 lb is not expected to list
                const missNoListWt = (mpLower === 'ebaytwo' || mpLower === 'ebay2') && parseFloat(item.act_wt || 0) > 0.75;
                const missPrice = parseFloat(item.price || 0);
                const missCellHtml = missNoListWt
                    ? '-'
                    : (missPrice > 0
                        ? '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#28a745;border:1px solid #1a7a38;" title="Listed — has a price"></span>'
                        : '<span class="missing-l-dot" data-sku="" style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#dc3545;cursor:pointer;border:1px solid #a00211;" title="No price — missing listing (click to view all)"></span>');
                const lmpPriceAttr = parseFloat(item.lmp_price) || 0;
                html += `
                    <tr class="${rowClass}" data-marketplace="${piAttr(item.marketplace)}" data-sku="${piAttr(item.sku)}" 
                        data-lp="${lp}" data-ship="${(isPpMp || isTdMp || isFaireMp || isSb2bMp) ? applyShip : ship}" data-ad="${ad}" data-tacos-ch="${tacosCh}" data-margin="${margin}" data-l30="${l30}"
                        data-price="${price}" data-base-price="${parseFloat(item.base_price || item.temu_base_price) || ''}" data-lmp="${lmpPriceAttr}" data-cvr="${cvr}" data-views="${views}" data-editable="${canEditSprice ? 1 : 0}">
                        <td class="${textClass}">${chModalChannelCellHtml(item.marketplace)}</td>
                        <td class="text-center ovl30-type-cell ${textClass}">${chModalTypeLabel(item.marketplace)}</td>
                        <td class="text-end ${textClass}">${isListed ? l30.toLocaleString() + l30ChartDot : '-'}</td>
                        <td class="text-center">${missCellHtml}</td>
                        <td class="text-end ${textClass}">${priceCellHtml}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${!isListed ? '-' : (viewsMissing ? 'N/A' : views.toLocaleString())}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${!isListed ? '-' : (viewsMissing ? 'N/A' : (views > 0 ? '<span style="' + styleForCellColor(cvrColor) + '">' + cvr.toFixed(1) + '%</span>' + cvrChartDot : '-'))}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${isListed && price > 0 && lp > 0 ? '<span style="' + styleForCellColor(groiColor) + '">' + Math.round(groi) + '%</span>' : '-'}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${isListed && gpft !== 0 ? '<span style="' + gpftStyle + '">' + Math.round(gpft) + '%</span>' : '-'}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${isListed && price > 0 && lp > 0 ? '<span style="' + styleForCellColor(nroiColor) + '">' + Math.round(nroi) + '%</span>' : '-'}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${isListed ? '<span style="' + npftStyle + '">' + Math.round(npft) + '%</span>' : '-'}</td>
                        <td class="text-end ovl30-metric-col ${textClass}">${isListed ? '<span style="' + styleForCellColor(adColor) + ';font-weight:600;">' + Math.round(adsDisplay) + '%</span>' : '-'}</td>
                        <td class="text-center ovl30-review-col ${textClass}">${ovl30ReviewCellHtml(item)}</td>
                        <td class="text-end ${textClass}">
                            ${(() => {
                                if (!isListed) return '-';
                                const lmpPrice = parseFloat(item.lmp_price);
                                const lmpChannel = (item.lmp_channel || '').toLowerCase();
                                const lmpSku = (item.sku && item.sku !== 'Not Listed')
                                    ? item.sku
                                    : ($('#modalSkuName').text() || '');
                                const skuAttr = String(lmpSku).replace(/"/g, '&quot;');
                                // No LMP for this channel → Add (+)
                                if (lmpChannel && !(lmpPrice > 0)) {
                                    return '<a href="#" class="lmp-add-btn" '
                                        + 'data-sku="' + skuAttr + '" '
                                        + 'data-marketplace="' + lmpChannel + '" '
                                        + 'title="Add ' + lmpChannel + ' LMP">'
                                        + '<i class="fas fa-plus-circle"></i></a>';
                                }
                                if (!lmpChannel || !(lmpPrice > 0)) {
                                    return '<span class="text-muted">-</span>';
                                }
                                return '<a href="#" class="lmp-channel-price" '
                                    + 'data-sku="' + skuAttr + '" '
                                    + 'data-marketplace="' + lmpChannel + '" '
                                    + 'title="View ' + lmpChannel + ' LMP" '
                                    + 'style="color:#0d6efd;font-weight:600;text-decoration:underline;cursor:pointer;">'
                                    + '$' + lmpPrice.toFixed(2)
                                    + '</a>';
                            })()}
                        </td>
                        <td class="text-center ovl30-link-cell ${textClass}" style="white-space: nowrap;">
                            ${(item.buyer_link || item.seller_link) ? 
                                (item.buyer_link ? '<a href="' + item.buyer_link + '" target="_blank" rel="noopener" class="ovl30-link-bs" title="Buyer link' + (item.buyer_link_auto ? ' (auto, from the listing id)' : '') + '" style="color:#0d6efd;font-weight:700;text-decoration:none;padding:0 2px;' + (item.buyer_link_auto ? 'opacity:.7;' : '') + '">B</a>' : '') +
                                (item.seller_link ? '<a href="' + item.seller_link + '" target="_blank" rel="noopener" class="ovl30-link-bs" title="Seller link' + (item.seller_link_auto ? ' (auto, from the listing id)' : '') + '" style="color:#495057;font-weight:700;text-decoration:none;padding:0 2px;' + (item.seller_link_auto ? 'opacity:.7;' : '') + '">S</a>' : '')
                                : '-'}
                        </td>
                        <td class="text-center ovl30-select-cell">
                            ${canEditSprice
                                ? '<input type="checkbox" class="ovl30-prc-row-cb" data-marketplace="'
                                    + String(item.marketplace || '').replace(/"/g, '&quot;')
                                    + '"' + (modalSelectedChannels.has(String(item.marketplace || '')) ? ' checked' : '')
                                    + ' title="Select channel">'
                                : ''}
                        </td>
                        <td class="text-end ovl30-sprice-cell ${textClass}">
                            ${(() => {
                                const lmpVal = parseFloat(item.lmp_price) || 0;
                                const showAlert = sprice > 0 && lmpVal > 0 && sprice > lmpVal;
                                const alertHtml = showAlert
                                    ? '<i class="fas fa-exclamation-triangle ovl30-sprice-lmp-alert" title="SPRICE $'
                                        + sprice.toFixed(2) + ' &gt; LMP $' + lmpVal.toFixed(2) + '"></i>'
                                    : '';
                                if (canEditSprice) {
                                    return '<span class="ovl30-sprice-wrap">'
                                        + '<input type="number" class="form-control form-control-sm editable-sprice" value="'
                                        + sprice.toFixed(2) + '" step="0.01">'
                                        + alertHtml
                                        + '</span>';
                                }
                                if (sprice > 0) {
                                    return '<span class="ovl30-sprice-wrap">$' + sprice.toFixed(2) + alertHtml + '</span>';
                                }
                                return '-';
                            })()}
                        </td>
                        <td class="text-center ovl30-push-cell ${textClass}">
                            ${canPushPrice ? 
                                '<button class="btn btn-sm btn-primary push-price-btn" ' +
                                'data-sku="' + piAttr(item.sku) + '" ' +
                                'data-marketplace="' + piAttr(item.marketplace) + '" ' +
                                (hasPushableSprice ? '' : 'disabled ') +
                                'title="' + (hasPushableSprice
                                    ? ('Push price to ' + item.marketplace)
                                    : 'Enter a SPRICE greater than 0 to push') + '">' +
                                '<i class="fas fa-upload"></i></button>' 
                                : '-'}
                        </td>
                        <td class="text-end ${textClass}">
                            <span class="calculated-sroi" style="${(sroiStyle || styleForCellColor(sroiColor))}">${Math.round(sroi)}%</span>
                        </td>
                        <td class="text-end ${textClass}">
                            ${sprice > 0 && lp > 0
                                ? '<span class="calculated-snroi" style="' + styleForCellColor(snroiColor) + '">' + Math.round(snroi) + '%</span>'
                                : '<span class="calculated-snroi text-muted">-</span>'}
                        </td>
                        <td class="text-end ${textClass}">
                            <span class="calculated-sgpft" style="${sgpftStyle || styleForCellColor(sgpftColor)}">${Math.round(sgpft)}%</span>
                        </td>
                        <td class="text-end ${textClass}">
                            <span class="calculated-spft" style="${(spftStyle || styleForCellColor(spftColor))}">${Math.round(spft)}%</span>
                        </td>
                        <td class="text-center ovl30-history-cell ${textClass}">${historyCell}</td>
                    </tr>
                `;
            });
            
            $('#ovl30DetailsTableBody').html(html);
            
            // Calculate averages
            // Avg CVR using CVR formula: (Total L30 / Total Views) × 100 — exclude Reverb
            const avgCVR = totalViewsForCVR > 0 ? (totalL30ForCVR / totalViewsForCVR) * 100 : 0;
            // Avg GPFT% = (Total PFT Amount / Total Sales Amount) × 100
            const avgGPFT = totalSalesAmount > 0 ? (totalPftAmount / totalSalesAmount) * 100 : 0;
            // Avg Ads% = (Σ ads amount) ÷ (Σ sales amount) × 100
            const avgAD = totalSalesAmount > 0 ? (totalAdsAmount / totalSalesAmount) * 100 : 0;
            // Avg NPFT% = (Total NPFT Amount / Total Sales Amount) × 100
            const avgNPFT = totalSalesAmount > 0 ? (totalNpftAmount / totalSalesAmount) * 100 : 0;
            // Avg GROI% = (Σ Gross Profit $) ÷ (Σ COGS $) × 100
            // Avg NROI% = (Σ Gross Profit $ − Σ Ads $) ÷ (Σ COGS $) × 100
            const avgGROI = totalCogsAmount > 0 ? (totalPftAmount / totalCogsAmount) * 100 : 0;
            const avgNROI = totalCogsAmount > 0 ? ((totalPftAmount - totalAdsAmount) / totalCogsAmount) * 100 : 0;
            const avgSGPFT = sgpftCount > 0 ? totalSGPFT / sgpftCount : 0;
            const avgSPFT = spftCount > 0 ? totalSPFT / spftCount : 0;
            const avgSROI = sroiCount > 0 ? totalSROI / sroiCount : 0;
            const avgSNROI = snroiCount > 0 ? totalSNROI / snroiCount : 0;
            
            // Apply color formatting for totals row
            // CVR% color
            let cvrColorTotal = '';
            if (avgCVR < 1) cvrColorTotal = '#a00211';
            else if (avgCVR >= 1 && avgCVR < 3) cvrColorTotal = '#ffc107';
            else if (avgCVR >= 3 && avgCVR < 5) cvrColorTotal = '#28a745';
            else cvrColorTotal = '#e83e8c';
            
            // MetricPctColors totals
            let gpftStyleTotal = (window.MetricPctColors && MetricPctColors.gpftStyle(avgGPFT)) || '';
            let npftStyleTotal = (window.MetricPctColors && MetricPctColors.npftStyle(avgNPFT)) || '';
            let sgpftColorTotal = (window.MetricPctColors && MetricPctColors.gpftColor(avgSGPFT)) || '';
            const sgpftStyleTotal = (window.MetricPctColors && MetricPctColors.gpftStyle(avgSGPFT)) || '';
            let spftColorTotal = (window.MetricPctColors && MetricPctColors.npftColor(avgSPFT)) || '';
            const spftStyleTotal = (window.MetricPctColors && MetricPctColors.npftStyle(avgSPFT)) || '';
            
            // Ads% color — same thresholds as /all-marketplace-master
            let adColorTotal = '';
            if (avgAD < 5) adColorTotal = '#e83e8c';
            else if (avgAD <= 10) adColorTotal = '#28a745';
            else adColorTotal = '#a00211';
            
            // SROI% color (NROI schema)
            let sroiColorTotal = (window.MetricPctColors && MetricPctColors.groiColor(avgSROI)) || '';
            const sroiStyleTotal = (window.MetricPctColors && MetricPctColors.groiStyle(avgSROI)) || '';
            
            // Update totals with color formatting
            // Calculate average price = Total Sold Amount / Total Sold Qty (L30)
            const avgPrice = totalL30 > 0 ? totalPrice / totalL30 : 0;
            $('#modal-total-price').text('$' + avgPrice.toFixed(2));
            $('#modal-total-views').text(totalViews.toLocaleString());
            $('#modal-total-l30').text(totalL30.toLocaleString());
            $('#modal-l30-chart-dot').attr('data-current-value', totalL30);
            
            // Update header L30 to match the calculated total from breakdown (fixes L30 diff issue)
            $('#modal-header-l30').text(totalL30.toLocaleString());
            
            const roiColorTotal = (pct) => (window.MetricPctColors ? MetricPctColors.groiColor(pct) : '#dc3545');
            const nroiColorTotal = (pct) => (window.MetricPctColors ? MetricPctColors.nroiColor(pct) : '#dc3545');
            $('#modal-avg-cvr').html(`<span style="${styleForCellColor(cvrColorTotal)}">${Math.round(avgCVR)}%</span>`);
            $('#modal-avg-groi').html(`<span style="${styleForCellColor(roiColorTotal(avgGROI))}">${Math.round(avgGROI)}%</span>`);
            $('#modal-avg-nroi').html(`<span style="${styleForCellColor(nroiColorTotal(avgNROI))}">${Math.round(avgNROI)}%</span>`);
            $('#modal-avg-gpft').html(`<span style="${gpftStyleTotal}">${Math.round(avgGPFT)}%</span>`);
            $('#modal-avg-ad').html(`<span style="${styleForCellColor(adColorTotal)};font-weight:600;">${Math.round(avgAD)}%</span>`);
            $('#modal-avg-npft').html(`<span style="${npftStyleTotal}">${Math.round(avgNPFT)}%</span>`);
            
            $('#modal-avg-sprice').text('$' + (spriceCount > 0 ? totalSPRICE / spriceCount : 0).toFixed(2));
            $('#modal-avg-sgpft').html(`<span style="${(sgpftStyleTotal || styleForCellColor(sgpftColorTotal))}">${Math.round(avgSGPFT)}%</span>`);
            $('#modal-avg-spft').html(`<span style="${(spftStyleTotal || styleForCellColor(spftColorTotal))}">${Math.round(avgSPFT)}%</span>`);
            $('#modal-avg-sroi').html(`<span style="${(sroiStyleTotal || styleForCellColor(sroiColorTotal))}">${Math.round(avgSROI)}%</span>`);
            $('#modal-avg-snroi').html(`<span style="${styleForCellColor(nroiColorTotal(avgSNROI))}">${Math.round(avgSNROI)}%</span>`);
            syncModalToolbarSpInput();
            syncSameSpriceBoxFromSaved(); // SPRICE $ box = the saved price; profit badges always visible
            // Prefer SP from Sku Link LMP siblings (shared group value)
            loadModalToolbarSpFromSkuLinkGroup(getModalPrimarySku());
            updateOvl30SortIcons();
            scheduleAutoFitOvl30TableFont();
            applyModalGroupFilter({ selectChannels: false });
        }

        /** Shared SKU STANDARD_PRICE from any marketplace row in the OV L30 modal. */
        function getModalSharedStandardPrice() {
            let std = 0;
            if (!Array.isArray(ovl30ModalData)) return std;
            // Prefer Amazon row, then any channel with a positive SP
            for (let pass = 0; pass < 2; pass++) {
                for (let i = 0; i < ovl30ModalData.length; i++) {
                    const item = ovl30ModalData[i];
                    const mp = String(item.marketplace || '').toLowerCase();
                    if (pass === 0 && mp !== 'amazon') continue;
                    if (pass === 1 && mp === 'amazon') continue;
                    const n = parseFloat(item.standard_price);
                    if (isFinite(n) && n > 0) return n;
                }
            }
            return std;
        }

        function setModalSharedStandardPrice(saved) {
            const std = parseFloat(saved);
            if (!isFinite(std) || std <= 0 || !Array.isArray(ovl30ModalData)) return;
            ovl30ModalData.forEach(function(item) {
                item.standard_price = std;
            });
        }

        /** Toolbar SP — same STANDARD_PRICE as STD PRC on every marketplace row. */
        function syncModalToolbarSpInput(forcedValue) {
            const $input = $('#modal-std-sp-input');
            if (!$input.length) return;
            if ($input.is(':focus')) return;
            let std = parseFloat(forcedValue);
            if (!isFinite(std) || std <= 0) {
                std = getModalSharedStandardPrice();
            }
            $input.val(std > 0 ? std.toFixed(2) : '');
        }

        /**
         * Load SP from Sku Link LMP siblings (/amazon-standard-price) into OV L30 toolbar + STD PRC.
         * Ensures SP shows the shared sibling value even when this SKU has no STANDARD_PRICE saved.
         */
        function loadModalToolbarSpFromSkuLinkGroup(sku) {
            sku = String(sku || getModalPrimarySku() || '').trim();
            if (!sku || sku.toUpperCase().indexOf('PARENT') !== -1) return;
            $.getJSON('/amazon-standard-price', { sku: sku })
                .done(function(res) {
                    const std = parseFloat(res && res.standard_price);
                    if (!isFinite(std) || std <= 0) return;
                    if (String(getModalPrimarySku() || '') !== sku) return; // modal moved on to another SKU
                    setModalSharedStandardPrice(std);
                    syncModalToolbarSpInput(std);
                    refreshModalStdPrcCells(std);
                });
        }

        /** Refresh STD PRC inputs on all listed marketplace rows (shared SP). */
        function refreshModalStdPrcCells(saved) {
            const std = parseFloat(saved);
            if (!isFinite(std) || std <= 0) return;
            const sku = getModalPrimarySku();
            $('#ovl30DetailsTableBody tr[data-marketplace], #ovl30DetailsTable tbody tr[data-marketplace]').each(function() {
                const $row = $(this);
                const rowSku = String($row.attr('data-sku') || '');
                if (!rowSku || rowSku === 'Not Listed') return;
                const $cell = $row.find('.ovl30-std-prc-cell');
                if (!$cell.length) return;
                const channelPrice = parseFloat($row.attr('data-price')) || 0;
                const dotHtml = priceIncreaseSpChangeDotHtml(std, channelPrice, sku);
                $cell.html(
                    '<span class="ovl30-std-prc-wrap">'
                    + (dotHtml || '')
                    + '<input type="number" class="form-control form-control-sm editable-std-prc" '
                    + 'value="' + std.toFixed(2) + '" step="0.01" min="0" '
                    + 'title="Standard Price (STD PRC) — same SP for all marketplaces">'
                    + '</span>'
                );
            });
        }
        // Back-compat alias
        function refreshModalAmazonStdPrcCells(saved) {
            refreshModalStdPrcCells(saved);
        }

        /** Red number = channels whose last price push did NOT go through for this SKU (parent: all its child SKUs). Click → reasons. */
        function histFailBadgeHtml(n, sku, parent) {
            if (!(n > 0)) return '';
            const esc = function(s) { return String(s).replace(/"/g, '&quot;'); };
            return ' <span class="pi-skufail-btn" data-sku="' + esc(sku) + '" data-parent="' + esc(parent) + '" '
                + 'style="color:#dc3545;font-weight:700;font-size:12px;cursor:pointer;display:inline-block;padding:0 3px;" '
                + 'title="' + n + ' channel(s) NOT updated' + (parent ? ' (all child SKUs)' : '') + ' — click to see which and why">' + n + '</span>';
        }

        // "pushed/ALL" shown beside the Hist header: SKUs with a push date / all SKUs (parent summary rows not counted)
        let histHeaderCountText = '';
        function updateHistHeaderCount() {
            const rows = (typeof fullDataset !== 'undefined' && Array.isArray(fullDataset)) ? fullDataset : [];
            let all = 0, done = 0;
            rows.forEach(function(r) {
                if (!r || r.is_parent_summary === true) return;
                all++;
                if (r.push_history_last_at) done++;
            });
            histHeaderCountText = all ? (done + '/' + all) : '';
            $('#hist-hdr-count').text(histHeaderCountText);
        }

        // Red total beside the "Push Pending" header: channels not updated, over all SKUs (parent summary rows not counted)
        let pushPendingHeaderCountText = '';
        function updatePushPendingHeaderCount() {
            let rows = (typeof fullDataset !== 'undefined' && Array.isArray(fullDataset)) ? fullDataset : [];
            try { if (typeof table !== 'undefined' && table && table.getData) rows = table.getData(); } catch (e) { /* table not ready */ }
            let n = 0;
            rows.forEach(function(r) {
                if (!r || r.is_parent_summary === true) return;
                n += parseInt(r.push_failed_count, 10) || 0;
            });
            pushPendingHeaderCountText = n > 0 ? String(n) : '';
            $('#pp-hdr-count').text(pushPendingHeaderCountText);
        }

        /** Hist dot colour by age of a push date (YYYY-MM-DD): green <= 7 days, yellow 8-14, red > 14. Same rule parent and child rows. */
        function histAgeDotHtml(dateStr, title) {
            const d = String(dateStr || '').slice(0, 10);
            if (!/^\d{4}-\d{2}-\d{2}$/.test(d)) return '';
            const p = d.split('-');
            const t0 = new Date(); t0.setHours(0, 0, 0, 0);
            const days = Math.max(0, Math.round((t0 - new Date(+p[0], +p[1] - 1, +p[2])) / 86400000));
            const color = days <= 7 ? '#28a745' : (days <= 14 ? '#ffc107' : '#dc3545');
            const label = days <= 7 ? 'within 7 days' : (days <= 14 ? '7–14 days ago' : 'over 14 days ago');
            return '<i class="fas fa-circle" style="color:' + color + ';font-size:10px;vertical-align:middle;" '
                + 'title="' + String(title || 'Last push').replace(/"/g, '&quot;') + ' ' + d + ' (' + days + ' day(s) ago, ' + label + ')"></i>';
        }

        // ==================== TABULATOR INITIALIZATION ====================
        
        table = new Tabulator("#cvr-table", {
            ajaxURL: "/cvr-master-data-json",
            ajaxSorting: false,
            layout: "fitDataFill",
            columnDefaults: {
                resizable: false,
                minWidth: 40
            },
            movableColumns: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200],
            paginationCounter: "rows",
            columnCalcs: "top",
            langs: {
                "default": {
                    "pagination": {
                        "page_size": "SKU Count"
                    }
                }
            },
            initialSort: [{ column: "dil_percent", dir: (function() { try { return localStorage.getItem('price_increase_dil_high_low_v1') === 'asc' ? 'asc' : 'desc'; } catch (e) { return 'desc'; } })() }],
            rowFormatter: function(row) {
                const data = row.getData();
                if (data.is_parent_summary === true) {
                    row.getElement().style.backgroundColor = "#fffef2";
                    row.getElement().style.fontWeight = "bold";
                    row.getElement().classList.add("parent-row");
                }
            },
            columns: [
                {
                    title: "#",
                    field: "_selected",
                    headerSort: false,
                    minWidth: 40,
                    hozAlign: "center",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = rowData.sku;
                        const checked = selectedSkus.has(sku) ? 'checked' : '';
                        return `<input type="checkbox" class="row-select-cb" data-sku="${(sku || '').replace(/"/g, '&quot;')}" ${checked}>`;
                    },
                    titleFormatter: function(column) {
                        const allChecked = isAllFilteredSelected();
                        return `<input type="checkbox" class="select-all-cb" title="Select all filtered rows SKUs (excludes parent rows)" ${allChecked ? 'checked' : ''}>`;
                    }
                },
                {
                    title: "Image",
                    field: "image_path",
                    sorter: "string",
                    visible: false,
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value) {
                            return `<img src="${value}" alt="Product" style="width: 50px; height: 50px; object-fit: cover;">`;
                        }
                        return '';
                    },
                    minWidth: 60
                },
                {
                    title: "P",
                    field: "parent",
                    sorter: "string",
                    minWidth: 40,
                    hozAlign: "center",
                    formatter: function(cell) {
                        const parent = cell.getValue();
                        const uid = 'pi' + Math.random().toString(36).slice(2, 9);
                        const playIcon =
                            '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' +
                            '<defs>' +
                            `<linearGradient id="${uid}g" x1="4" y1="2" x2="20" y2="22" gradientUnits="userSpaceOnUse">` +
                            '<stop offset="0%" stop-color="#FFE566"/>' +
                            '<stop offset="45%" stop-color="#FFC107"/>' +
                            '<stop offset="100%" stop-color="#F59E0B"/>' +
                            '</linearGradient>' +
                            `<linearGradient id="${uid}s" x1="6" y1="3" x2="14" y2="14" gradientUnits="userSpaceOnUse">` +
                            '<stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.75"/>' +
                            '<stop offset="55%" stop-color="#FFFFFF" stop-opacity="0.12"/>' +
                            '<stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>' +
                            '</linearGradient>' +
                            '</defs>' +
                            `<path d="M8.2 4.8c-.9-.55-2.05.1-2.05 1.15v12.1c0 1.05 1.15 1.7 2.05 1.15l10.2-6.05c.85-.5.85-1.8 0-2.3L8.2 4.8z" fill="url(#${uid}g)"/>` +
                            `<path d="M8.2 4.8c-.9-.55-2.05.1-2.05 1.15v12.1c0 1.05 1.15 1.7 2.05 1.15l10.2-6.05c.85-.5.85-1.8 0-2.3L8.2 4.8z" fill="url(#${uid}s)"/>` +
                            '<path d="M8.2 4.8c-.9-.55-2.05.1-2.05 1.15v12.1c0 1.05 1.15 1.7 2.05 1.15l10.2-6.05c.85-.5.85-1.8 0-2.3L8.2 4.8z" fill="none" stroke="#D97706" stroke-opacity="0.35" stroke-width="0.8"/>' +
                            '</svg>';
                        if (!parent) {
                            return '<span class="parent-sku-dot no-parent" title="No parent">' + playIcon + '</span>';
                        }
                        const parentEsc = parent.replace(/"/g, '&quot;');
                        const isExpanded = (typeof dotExpandedParent !== 'undefined' && dotExpandedParent === parent)
                            || (cell.getRow().getData()._expanded === true);
                        const expandedCls = isExpanded ? ' is-expanded' : '';
                        return `<span class="parent-sku-dot parent-sku-dot-btn${expandedCls}"
                                    data-parent="${parentEsc}"
                                    title="Click to view SKUs for parent: ${parentEsc}">${playIcon}</span>`;
                    }
                },
                {
                    title: "Parent",
                    field: "parent_display",
                    sorter: "string",
                    visible: false,
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search Parent",
                    minWidth: 80,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const parent = rowData.parent;
                        if (parent === undefined || parent === null || (typeof parent === 'string' && !parent.trim())) return '-';
                        return (typeof parent === 'string' ? parent : String(parent)).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                    },
                    headerFilterFunc: function(headerValue, rowValue, rowData) {
                        if (!headerValue) return true;
                        const parent = String(rowData.parent || '');
                        return parent.toLowerCase().includes(String(headerValue).toLowerCase());
                    }
                },
                {
                    title: "SKU",
                    field: "sku",
                    sorter: "string",
                    headerFilter: "input",
                    headerFilterPlaceholder: "Search SKU...",
                    cssClass: "text-primary fw-bold pricing-master-sku-col",
                    tooltip: true,
                    frozen: true,
                    minWidth: 120,
                    formatter: function(cell) {
                        const sku = cell.getValue() ?? '';
                        const safeSku = String(sku)
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;');
                        return `<span class="pricing-master-sku-wrap">` +
                            `<span class="pricing-master-sku-text" title="${safeSku}">${safeSku}</span>` +
                            `<i class="fa fa-copy text-secondary copy-sku-btn" ` +
                            `style="cursor: pointer; font-size: 14px;" ` +
                            `data-sku="${safeSku}" title="Copy SKU"></i>` +
                            `</span>`;
                    }
                },
                {
                    title: "Details",
                    field: "details_dot",
                    headerSort: false,
                    hozAlign: "center",
                    minWidth: 52,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary === true) return '';
                        const sku = rowData.sku;
                        const imagePath = rowData.image_path || '';
                        const inv = rowData.inventory ?? rowData.inv ?? 0;
                        const value = parseFloat(cell.getRow().getData().overall_l30 || 0);
                        const dilPercent = rowData.dil_percent || 0;
                        return `<i class="fas fa-search text-info ovl30-info-icon" 
                               style="cursor: pointer; font-size: 12px;" 
                               data-sku="${piAttr(sku)}"
                               data-image="${imagePath}"
                               data-inv="${inv}"
                               data-l30="${value}"
                               data-dil="${dilPercent}"
                               title="View breakdown for ${piAttr(sku)}"></i>`;
                    }
                },
                {
                    title: "Hist",
                    field: "push_history_count",
                    headerSort: false,
                    hozAlign: "center",
                    minWidth: 68,
                    headerTooltip: "Push history dot (green ≤7d, yellow 8–14d, red >14d). Header count = SKUs pushed / all SKUs. Click a SKU's dot to see its push history.",
                    // "Hist  pushed/ALL" — SKUs with a push / all SKUs (kept in histHeaderCountText, refreshed on every load)
                    titleFormatter: function() {
                        return 'Hist'; // pushed/ALL count lives in the totals bar above the table (#hist-hdr-count)
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary === true) {
                            // Dot only when every child has push history; colour = age of the OLDEST child's newest push
                            const total = parseInt(rowData.push_history_children, 10) || 0;
                            const done = parseInt(rowData.push_history_children_done, 10) || 0;
                            const oldest = String(rowData.push_history_oldest_at || '').slice(0, 10);
                            const parentDot = (total && done >= total && /^\d{4}-\d{2}-\d{2}$/.test(oldest))
                                ? histAgeDotHtml(oldest, 'All ' + total + ' child SKU(s) pushed — oldest last push')
                                : '';
                            return parentDot; // channels not updated → own column "Push Pending"
                        }
                        // Child: the dot (click → push history). Channels not updated → own column "Push Pending"
                        const skuEsc = String(rowData.sku || '').replace(/"/g, '&quot;');
                        const histCount = parseInt(cell.getValue() || rowData.push_history_count || 0, 10) || 0;
                        let dot = histAgeDotHtml(rowData.push_history_last_at, 'Last push');
                        if (!dot && histCount > 0) {
                            dot = '<i class="fas fa-circle" style="color:#adb5bd;font-size:10px;vertical-align:middle;" title="Pushed (no Amazon / Temu push date)"></i>';
                        }
                        const dotHtml = dot
                            ? '<span class="outer-push-history-btn" data-sku="' + skuEsc + '" style="cursor:pointer;display:inline-block;padding:0 4px;" '
                                + 'title="' + (histCount ? (histCount + ' push record(s) — click to view') : 'Push history — click to view') + '">' + dot + '</span>'
                            : '';
                        return dotHtml;
                    }
                },
                {
                    title: "Push<br>Pending",
                    field: "push_failed_count",
                    hozAlign: "center",
                    minWidth: 78,
                    sorter: "number",
                    sorterParams: { alignEmptyValues: "bottom" },
                    headerTooltip: "Channels whose last price push did NOT succeed (pending / retried hourly). Click a red number to see the channels and the reason.",
                    titleFormatter: function() {
                        return 'Push<br>Pending'; // total count lives in the totals bar above the table (#pp-hdr-count)
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const n = parseInt(rowData.push_failed_count, 10) || 0;
                        if (!(n > 0)) return '';
                        const isParent = rowData.is_parent_summary === true;
                        const esc = function(s) { return String(s).replace(/"/g, '&quot;'); };
                        return '<span class="pi-skufail-btn" data-sku="' + esc(isParent ? '' : (rowData.sku || '')) + '" data-parent="' + esc(isParent ? (rowData.parent || '') : '') + '" '
                            + 'style="color:#dc3545;font-weight:700;font-size:13px;cursor:pointer;display:inline-block;padding:0 6px;" '
                            + 'title="' + n + ' channel(s) NOT updated' + (isParent ? ' (all child SKUs)' : '') + ' — click to see which and why">' + n + '</span>';
                    }
                },
                {
                    title: "INV",
                    field: "inventory",
                    hozAlign: "center",
                    minWidth: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseFloat(cell.getValue() || 0);
                        let html = value === 0 ? '<span style="color: #dc3545; font-weight: 600;">0</span>' : `<span style="font-weight: 600;">${value}</span>`;
                        const parentEsc = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEsc = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="inv" data-parent="' + parentEsc + '" data-sku="' + skuEsc + '" style="cursor:pointer;color:#4361ee;font-size:8px;vertical-align:middle;" title="View Inv graph (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="inv" data-sku="' + skuEsc + '" style="cursor:pointer;color:#4361ee;font-size:8px;vertical-align:middle;" title="View Inv graph (Rolling L30)"></i>';
                        }
                        return html;
                    }
                },
                {
                    title: "OV L30<br>+ FBA",
                    field: "ov_l30_plus_fba",
                    hozAlign: "center",
                    minWidth: 100,
                    sorter: "number",
                    headerTooltip: "Shopify OV L30 plus FBA L30: Product SKU is resolved to an FBA listing (FbaInventoryService, same as FBA Dispatch), then fba_monthly_sales.l30_units for that MSKU.",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        return `<span style="font-weight: 600;">${value}</span>`;
                    }
                },
                {
                    title: "OV<br>L30",
                    field: "overall_l30",
                    hozAlign: "center",
                    minWidth: 80,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        const rowData = cell.getRow().getData();
                        const sku = rowData.sku;
                        const parentEsc = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEsc = (sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            return `<span style="font-weight: 600;">${value}</span>
                            <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="ov_l30" data-parent="${parentEsc}" data-sku="${skuEsc}" style="cursor:pointer;color:#28a745;font-size:8px;vertical-align:middle;" title="View OV L30 graph (Parent, Rolling L30)"></i>`;
                        }
                        return `<span style="font-weight: 600;">${value}</span>
                            <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="ov_l30" data-sku="${skuEsc}" style="cursor:pointer;color:#28a745;font-size:8px;vertical-align:middle;" title="View OV L30 graph (Rolling L30)"></i>`;
                    }
                },
                {
                    title: "SW<br>L30",
                    field: "m_l30",
                    hozAlign: "center",
                    minWidth: 80,
                    sorter: "number",
                    headerTooltip: "SW L30: total L30 summed across marketplace channels (Amz, eBay, Temu, Temu 2, Macy's, Reverb, etc. — Walmart & Tiendamia excluded). Per-channel values appear in the SKU detail modal. Green when SW L30 equals OV L30; red otherwise.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sw = parseFloat(cell.getValue() || 0);
                        const ov = parseFloat(rowData.overall_l30 ?? 0);
                        const match = Math.abs(sw - ov) < 0.01;
                        const color = match ? '#28a745' : '#dc3545';
                        return `<span style="font-weight: 600; color: ${color};">${sw}</span>`;
                    }
                },
                {
                    title: "Dil %",
                    field: "dil_percent",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "DIL%: Red <25% · Green 25–50% · Pink 50%+",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseFloat(cell.getValue() || 0);
                        const color = getDilPercentColor(value);

                        let html = `<span style="${styleForCellColor(color)}">${Math.round(value)}%</span>`;
                        const parentEscDil = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEscDil = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="dil" data-parent="' + parentEscDil + '" data-sku="' + skuEscDil + '" style="cursor:pointer;color:#0d6efd;font-size:8px;vertical-align:middle;" title="View DIL history (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="dil" data-sku="' + skuEscDil + '" style="cursor:pointer;color:#0d6efd;font-size:8px;vertical-align:middle;" title="View DIL history (Rolling L30)"></i>';
                        }
                        return html;
                    },
                    minWidth: 60
                },
                {
                    title: "Label",
                    field: "label",
                    hozAlign: "center",
                    headerHozAlign: "center",
                    headerSort: false,
                    cssClass: "pi-label-col",
                    headerTooltip: "Shipping Master Label. Click the blue dot for Label Qty & dimensions.",
                    formatter: function(cell) {
                        const data = cell.getRow().getData() || {};
                        const wrap = document.createElement('span');
                        wrap.className = 'pi-label-cell';
                        const dot = document.createElement('button');
                        dot.type = 'button';
                        dot.className = 'pi-label-dims-dot';
                        dot.title = 'View Label Qty & dimensions';
                        dot.setAttribute('aria-label', 'View Label Qty and dimensions');
                        dot.addEventListener('click', function(ev) {
                            ev.preventDefault();
                            ev.stopPropagation();
                            openPiLabelDimsModal(data);
                        });
                        wrap.appendChild(dot);
                        return wrap;
                    },
                    minWidth: 50,
                    width: 55
                },
                {
                    title: "Std<br>Prc",
                    field: "amazon_standard_price",
                    hozAlign: "center",
                    headerTooltip: "Standard Price (Std Prc) — same as /amazon-tabulator-view (amazon_data_view.STANDARD_PRICE). Parent shows average of child Std Prc; (1) when children differ.",
                    editor: "input",
                    minWidth: 70,
                    sorter: "number",
                    editable: function(cell) {
                        const d = cell.getRow().getData();
                        return d.is_parent_summary !== true && d.sku && String(d.sku).indexOf('PARENT') === -1;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = cell.getValue();
                        const std = parseFloat(value) || 0;
                        // Parent: show average of child Std Prc; append (1) when children have different values.
                        // Red when any child is missing Std Prc.
                        if (rowData.is_parent_summary) {
                            const missing = !!rowData.amazon_standard_price_missing;
                            const mixed = !!rowData.amazon_standard_price_mixed;
                            const color = missing ? '#dc3545' : 'inherit';
                            if (!value || std <= 0) {
                                if (!missing) return '';
                                return '<span style="font-weight:600;color:#dc3545;" title="One or more children missing Std Prc">—</span>';
                            }
                            let tip = 'Avg of child Std Prc $' + std.toFixed(2);
                            if (missing) tip += ' — one or more children missing Std Prc';
                            else if (mixed) tip += ' — children have different Std Prc';
                            return '<span style="font-weight:600;color:' + color + ';" title="' + tip.replace(/"/g, '&quot;') + '">$'
                                + std.toFixed(2)
                                + (mixed ? ' <span style="font-weight:500;color:' + (missing ? '#dc3545' : '#6c757d') + ';">(1)</span>' : '')
                                + '</span>';
                        }
                        const currentPrice = parseFloat(rowData.amazon_price) || 0;
                        if (!value || std <= 0) return '';
                        const sku = rowData.sku || '';
                        // Hold (Std Prc = Amazon price): show price only — no yellow dot
                        const reviewTri = (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function' ? SpriceLmpCap.reviewStdTriangleHtml(rowData) : '');
                        if (currentPrice > 0 && currentPrice.toFixed(2) === std.toFixed(2)) {
                            return '<span style="font-weight:600;" title="Hold (matches Amz price) — Std Prc">$'
                                + std.toFixed(2) + reviewTri + '</span>';
                        }
                        const dot = priceIncreaseSpChangeDotHtml(std, currentPrice, sku);
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">' +
                            dot + ('$' + std.toFixed(2)) + reviewTri + '</span>';
                    }
                },
                {
                    title: "Sugg<br>Std Prc",
                    field: "suggested_std_price",
                    hozAlign: "center",
                    headerTooltip: "Suggested Std Price — editable, saved per SKU (does not change the real Std Prc). Its GROI / GPFT / GNROI / GNPFT are shown in the Sugg columns next to it. Parent shows the average of its children. Clear the cell to remove it.",
                    editor: "input",
                    minWidth: 70,
                    sorter: "number",
                    cssClass: "pi-sugg-std-col",
                    editable: function(cell) {
                        const d = cell.getRow().getData();
                        return d.is_parent_summary !== true && d.sku && String(d.sku).indexOf('PARENT') === -1;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const n = parseFloat(cell.getValue());
                        const isParent = rowData.is_parent_summary === true;
                        if (!isFinite(n) || n <= 0) {
                            if (isParent) return '';
                            // Empty SKU row: show a greyed sync icon so the button is discoverable
                            const emptyWrap = document.createElement('span');
                            emptyWrap.style.cssText = 'display:inline-flex;align-items:center;justify-content:center;gap:5px;';
                            const dash = document.createElement('span');
                            dash.style.color = '#adb5bd';
                            dash.title = 'Click to enter a suggested Std Price';
                            dash.textContent = '—';
                            const ghost = document.createElement('i');
                            ghost.className = 'fas fa-sync-alt pi-sugg-sync';
                            ghost.style.cssText = 'cursor:pointer;font-size:11px;color:#ced4da;';
                            ghost.title = 'Enter a Suggested Std Prc first, then click here to sync it to Std Prc';
                            ghost.addEventListener('mousedown', function(ev) { ev.stopPropagation(); });
                            ghost.addEventListener('click', function(ev) {
                                ev.stopPropagation();
                                ev.preventDefault();
                                showToast('Enter a Suggested Std Prc first, then click sync', 'error');
                            });
                            emptyWrap.appendChild(dash);
                            emptyWrap.appendChild(ghost);
                            return emptyWrap;
                        }
                        const tip = isParent ? 'Avg of child Suggested Std Prc' : 'Suggested Std Prc — click to edit';
                        if (isParent) {
                            return '<span style="font-weight:600;color:#6f42c1;" title="' + tip + '">$' + n.toFixed(2) + '</span>';
                        }
                        // SKU row: price + sync icon (copies Sugg Std Prc into the real Std Prc and saves it everywhere)
                        const std = parseFloat(rowData.amazon_standard_price) || 0;
                        const synced = std > 0 && std.toFixed(2) === n.toFixed(2);
                        const wrap = document.createElement('span');
                        wrap.style.cssText = 'display:inline-flex;align-items:center;justify-content:center;gap:5px;';
                        const priceEl = document.createElement('span');
                        priceEl.style.cssText = 'font-weight:600;color:#6f42c1;';
                        priceEl.title = tip;
                        priceEl.textContent = '$' + n.toFixed(2);
                        const btn = document.createElement('i');
                        btn.className = 'fas ' + (synced ? 'fa-check-circle' : 'fa-sync-alt') + ' pi-sugg-sync';
                        btn.style.cssText = 'cursor:' + (synced ? 'default' : 'pointer') + ';font-size:11px;color:' + (synced ? '#198754' : '#0d6efd') + ';';
                        btn.title = synced
                            ? 'Std Prc already equals this Suggested Std Prc'
                            : 'Sync: save $' + n.toFixed(2) + ' as the Std Prc (updates /std-pricing and every page)';
                        btn.addEventListener('mousedown', function(ev) { ev.stopPropagation(); });
                        btn.addEventListener('click', function(ev) {
                            ev.stopPropagation();
                            ev.preventDefault();
                            if (synced || btn.dataset.busy === '1') return;
                            piSyncSuggestedToStd(cell.getRow(), btn);
                        });
                        wrap.appendChild(priceEl);
                        wrap.appendChild(btn);
                        return wrap;
                    }
                },
                piStdPctColumn("sug", "Sugg<br>GROI%", "sug_groi", "groiStyle", "Sugg GROI% = ((Sugg Std Prc × 0.80 − ship − LP) / LP) × 100 — same formula as /std-pricing (ads not included). Parent shows the average of its children."),
                piStdPctColumn("sug", "Sugg<br>GPFT%", "sug_gpft", "gpftStyle", "Sugg GPFT% = ((Sugg Std Prc × 0.80 − ship − LP) / Sugg Std Prc) × 100 — same formula as /std-pricing (ads not included). Parent shows the average of its children."),
                piStdPctColumn("sug", "Sugg<br>GNROI%", "sug_gnroi", "nroiStyle", "Sugg GNROI% = ((Sugg Std Prc × 0.80 − ship − LP − Sugg Std Prc × 10%) / LP) × 100 — same formula as /std-pricing. Parent shows the average of its children."),
                piStdPctColumn("sug", "Sugg<br>GNPFT%", "sug_gnpft", "npftStyle", "Sugg GNPFT% = Sugg GPFT% minus 10% ads — same formula as /std-pricing. Parent shows the average of its children."),
                piStdPctColumn("std", "STD<br>GROI%", "std_groi", "groiStyle", "STD GROI% = ((Std Prc × 0.80 − ship − LP) / LP) × 100 — same as /std-pricing (ads not included). Parent shows the average of its children."),
                piStdPctColumn("std", "STD<br>GPFT%", "std_gpft", "gpftStyle", "STD GPFT% = ((Std Prc × 0.80 − ship − LP) / Std Prc) × 100 — same as /std-pricing (ads not included). Parent shows the average of its children."),
                piStdPctColumn("std", "STD<br>GNROI%", "std_gnroi", "nroiStyle", "STD GNROI% = ((Std Prc × 0.80 − ship − LP − Std Prc × 10%) / LP) × 100 — same as /std-pricing. Parent shows the average of its children."),
                piStdPctColumn("std", "STD<br>GNPFT%", "std_gnpft", "npftStyle", "STD GNPFT% = STD GPFT% minus 10% ads — same as /std-pricing. Parent shows the average of its children."),
                {
                    title: "Avg<br>Price",
                    field: "avg_price",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseFloat(cell.getValue() || 0);
                        let html = value === 0 ? '<span style="color: #6c757d;">-</span>' : `<span style="font-weight: 600;">$${value.toFixed(2)}</span>`;
                        const parentEscPrice = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEscPrice = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="price" data-parent="' + parentEscPrice + '" data-sku="' + skuEscPrice + '" style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;" title="View Price graph (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="price" data-sku="' + skuEscPrice + '" style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;" title="View Price graph (Rolling L30)"></i>';
                        }
                        return html;
                    },
                    minWidth: 70
                },
                {
                    title: "LMP by<br>Channel",
                    field: "lmp_channels",
                    headerSort: false,
                    hozAlign: "center",
                    width: 140,
                    minWidth: 110,
                    headerTooltip: "Marketplace price (LMP) of every channel, lowest first. Click to open the main LMP drawer. Parent rows show the averages of the children.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData();
                        const isParent = d.is_parent_summary === true;
                        const skuAttr = String(d.sku || '').replace(/"/g, '&quot;');
                        const chans = [
                            { f: 'amazon_lmp_price',  mp: 'amazon',  label: 'Amazon', short: 'A',   style: 'background:transparent;color:#ff9900;border:1px solid #ff9900;' },
                            { f: 'ebay_lmp_price',    mp: 'ebay',    label: 'eBay',  short: 'E',   style: 'background:#0dcaf0;color:#000;' },
                            { f: 'google_lmp_price',  mp: 'google',  label: 'Google', short: 'G',   style: 'background:#198754;color:#fff;' },
                            { f: 'bestbuy_lmp_price', mp: 'bestbuy', label: 'BestBuy', short: 'B',   style: 'background:#0046be;color:#fff;' },
                            { f: 'macy_lmp_price',    mp: 'macy',    label: 'Macy',  short: 'M',   style: 'background:#e21a2c;color:#fff;' },
                            { f: 'reverb_lmp_price',  mp: 'reverb',  label: 'Reverb', short: 'R',   style: 'background:#d9281d;color:#fff;' },
                            { f: 'temu_lmp_price',    mp: 'temu',    label: 'Temu',  short: 'T',   style: 'background:#fb7701;color:#fff;' },
                            { f: 'aliexpress_lmp_price', mp: 'aliexpress', label: 'AliExpress', short: 'AE', style: 'background:#ff4747;color:#fff;' },
                            { f: 'tiktok_lmp_price',  mp: 'tiktok',  label: 'TikTok', short: 'TK',  style: 'background:#111;color:#fff;' }
                        ];
                        // Every channel LMP is shown, LOWEST first (then ascending)
                        const found = [];
                        chans.forEach(function(c) {
                            const v = parseFloat(d[c.f]);
                            if (!isFinite(v) || !(v > 0)) return;
                            found.push({ c: c, v: v });
                        });
                        found.sort(function(a, b) { return a.v - b.v; });
                        const all = found.map(function(x) { return x.c.label + ' $' + x.v.toFixed(2); });
                        // Dot = same action as the "LMP" button in the SKU modal header (opens the LMP drawer)
                        const dot = isParent ? '' : '<a href="#" class="view-lmp-competitors ms-1" data-sku="' + skuAttr
                            + '" style="text-decoration:none;" title="View LMP competitors">'
                            + '<i class="fas fa-circle" style="color:#5bb8c0;font-size:10px;vertical-align:middle;"></i></a>';
                        if (!found.length) return '<span class="text-muted">-</span>' + dot;
                        const tipBase = isParent ? 'Average of child LMPs, lowest first: ' : 'LMP by channel, lowest first — click to open the LMP drawer\n';
                        const tip = (tipBase + all.join(' · ')).replace(/"/g, '&quot;');
                        const badges = found.map(function(x, i) {
                            // Lowest (first) = normal size; the other channels are small
                            const size = i === 0 ? '' : 'font-size:9px;padding:2px 4px;font-weight:500;opacity:.9;';
                            // Channel shown by its first letter only (TikTok = TK); the full name is in the badge tooltip
                            return '<span class="badge" style="font-weight:600;' + x.c.style + size + '" title="' + x.c.label + '">' + x.c.short + ' $' + x.v.toFixed(2) + '</span>';
                        }).join('');
                        const wrap = '<span style="display:inline-flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:3px;vertical-align:middle;">' + badges + '</span>';
                        if (isParent) return '<span title="' + tip + '">' + wrap + '</span>';
                        return '<a href="#" class="view-lmp-competitors" data-sku="' + skuAttr + '" style="text-decoration:none;" title="' + tip + '">' + wrap + '</a>' + dot;
                    }
                },
                {
                    title: "Avg<br>GROI%",
                    field: "avg_roi",
                    hozAlign: "center",
                    minWidth: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value == null || value === '') return '-';
                        const pct = parseFloat(value);
                        if (!Number.isFinite(pct)) return '-';
                        const st = (window.MetricPctColors && MetricPctColors.groiStyle(pct)) || '';
                        return st ? `<span style="${st}">${Math.round(pct)}%</span>` : `${Math.round(pct)}%`;
                    }
                },
                {
                    title: "Avg<br>GPFT%",
                    field: "avg_gpft",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        // <20 red, 20–30 yellow, 30–40 green, >40 black on magenta
                        return `<span style="${styleForGpftValue(value)}">${Math.round(value)}%</span>`;
                    },
                    minWidth: 70
                },
                {
                    title: "Avg<br>NROI%",
                    field: "avg_nroi",
                    hozAlign: "center",
                    minWidth: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value == null || value === '') return '-';
                        const pct = parseFloat(value);
                        if (!Number.isFinite(pct)) return '-';
                        const st = (window.MetricPctColors && MetricPctColors.nroiStyle(pct)) || '';
                        return st ? `<span style="${st}">${Math.round(pct)}%</span>` : `${Math.round(pct)}%`;
                    }
                },
                {
                    title: "Avg<br>NPFT%",
                    field: "avg_pft",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        // NPFT: <30 red, 30–40 yellow, 40–50 green, >50 black on magenta
                        return `<span style="${styleForNpftValue(value)}">${Math.round(value)}%</span>`;
                    },
                    minWidth: 70
                },
                {
                    title: "Missing<br>L",
                    field: "missing_l",
                    hozAlign: "center",
                    minWidth: 55,
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary === true) return '';
                        const hasMissing = cell.getValue();
                        const color = hasMissing ? '#dc3545' : '#28a745';
                        const borderColor = hasMissing ? '#a00211' : '#1a7a38';
                        const title = hasMissing ? 'Has missing listings – click to view breakdown' : 'All channels have a price';
                        const sku = (rowData.sku || '').replace(/"/g, '&quot;');
                        const imagePath = (rowData.image_path || '').replace(/"/g, '&quot;');
                        const inv = rowData.inventory ?? rowData.inv ?? 0;
                        const l30 = rowData.overall_l30 || 0;
                        const dil = rowData.dil_percent || 0;
                        return `<span class="missing-l-main-dot"
                            data-sku="${sku}"
                            data-image="${imagePath}"
                            data-inv="${inv}"
                            data-l30="${l30}"
                            data-dil="${dil}"
                            style="display:inline-block;width:10px;height:10px;border-radius:50%;background:${color};cursor:pointer;border:1px solid ${borderColor};"
                            title="${title}"></span>`;
                    }
                },
                {
                    title: "CVR",
                    field: "avg_cvr",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseFloat(cell.getValue() || 0);
                        let color = '';
                        if (value === 0) color = '#6c757d';
                        else if (value < 1) color = '#a00211';
                        else if (value >= 1 && value < 3) color = '#ffc107';
                        else if (value >= 3 && value < 5) color = '#28a745';
                        else color = '#e83e8c';
                        let html = `<span style="${styleForCellColor(color)}">${value.toFixed(1)}%</span>`;
                        const parentEscCvr = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEscCvr = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="cvr" data-parent="' + parentEscCvr + '" data-sku="' + skuEscCvr + '" style="cursor:pointer;color:#ff9c00;font-size:8px;vertical-align:middle;" title="View CVR graph (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="cvr" data-sku="' + skuEscCvr + '" style="cursor:pointer;color:#ff9c00;font-size:8px;vertical-align:middle;" title="View CVR graph (Rolling L30)"></i>';
                        }
                        return html;
                    },
                    minWidth: 70
                },
                {
                    title: "Amz<br>Price",
                    field: "amazon_price",
                    visible: false,
                    hozAlign: "right",
                    minWidth: 70,
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = cell.getValue();
                        let html = '';
                        if (value == null || value === '' || parseFloat(value) <= 0) {
                            html = '-';
                        } else {
                            const num = parseFloat(value);
                            html = `<span style="font-weight: 600;">$` + num.toFixed(2) + '</span>';
                        }
                        const parentEscAmz = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEscAmz = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="amz_price" data-parent="' + parentEscAmz + '" data-sku="' + skuEscAmz + '" style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;" title="View Amz Price history (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="amz_price" data-sku="' + skuEscAmz + '" style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;" title="View Amz Price history (Rolling L30)"></i>';
                        }
                        return html;
                    }
                },
                {
                    title: "Amz<br>GPFT%",
                    field: "amz_pft",
                    visible: false,
                    hozAlign: "center",
                    minWidth: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value == null || value === '') return '-';
                        const pct = parseFloat(value);
                        return `<span style="${styleForGpftValue(pct)}">${Math.round(pct)}%</span>`;
                    }
                },
                {
                    title: "Amz<br>GROI%",
                    field: "amz_roi",
                    visible: false,
                    hozAlign: "center",
                    minWidth: 60,
                    sorter: "number",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value == null || value === '') return '-';
                        const pct = parseFloat(value);
                        const st = (window.MetricPctColors && MetricPctColors.groiStyle(pct)) || '';
                        return st ? `<span style="${st}">${pct.toFixed(0)}%</span>` : `${pct.toFixed(0)}%`;
                    }
                },
                {
                    title: "Audit",
                    field: "audit",
                    hozAlign: "center",
                    headerSort: false,
                    width: 70,
                    minWidth: 60,
                    headerTooltip: "Open audit modal — same as /amz-cvr-issues (amz_cvr_audit_histories)",
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary) return '';
                        const sku = String(d.sku || '').replace(/"/g, '&quot;');
                        if (!sku || sku.indexOf('PARENT') !== -1) return '';
                        return '<button type="button" class="amz-cvr-audit-btn" data-sku="'
                            + sku + '" title="Open audit"><i class="fa fa-search"></i></button>';
                    },
                    cellClick: function(e, cell) {
                        e.preventDefault();
                        e.stopPropagation();
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary || !d.sku || String(d.sku).indexOf('PARENT') !== -1) return;
                        if (window.AmzCvrAudit && typeof window.AmzCvrAudit.open === 'function') {
                            window.AmzCvrAudit.open(d);
                        }
                    }
                },
                {
                    // The modal's "SPRICE $" toolbar in the table: input + ✓ (Push All) + GPFT / GROI / NPFT / NROI badges
                    title: "SPRICE $",
                    field: "box_sprice",
                    visible: true,
                    hozAlign: "left",
                    headerSort: false,
                    minWidth: 430,
                    width: 440,
                    cssClass: "pi-box-sprice-col",
                    headerTooltip: "Same as the SKU modal's SPRICE $ box: type a price and press ✓ (or Enter) to fill every channel by its column rule, save and push (Push All). GPFT / GROI / NPFT / NROI = Amazon percentages on that price.",
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary === true || !d.sku || String(d.sku).toUpperCase().indexOf('PARENT') === 0) return '';
                        return piBoxSpriceCellEl(cell);
                    }
                },
                {
                    title: "Rating",
                    field: "rating",
                    hozAlign: "center",
                    sorter: "number",
                    tooltip: "Rating and reviews from Jungle Scout",
                    formatter: function(cell) {
                        const rating = cell.getValue();
                        const rowData = cell.getRow().getData();
                        const reviews = rowData.reviews || 0;
                        let html = '';
                        if (!rating || rating === 0) {
                            html = '<span style="color: #6c757d;">-</span>';
                        } else {
                            let ratingColor = '';
                            const ratingVal = parseFloat(rating);
                            if (ratingVal < 3) ratingColor = '#a00211';
                            else if (ratingVal >= 3 && ratingVal <= 3.5) ratingColor = '#ffc107';
                            else if (ratingVal >= 3.51 && ratingVal <= 3.99) ratingColor = '#3591dc';
                            else if (ratingVal >= 4 && ratingVal <= 4.5) ratingColor = '#28a745';
                            else ratingColor = '#e83e8c';
                            const reviewColor = reviews < 4 ? '#a00211' : '#6c757d';
                            html = `<div class="d-flex align-items-center justify-content-center gap-1 flex-wrap">
                                <span style="${styleForCellColor(ratingColor)}"><i class="fa fa-star"></i> ${parseFloat(rating).toFixed(1)}</span>
                                <span style="font-size: 11px; ${styleForCellColor(reviewColor)}">(${parseInt(reviews).toLocaleString()})</span>
                            </div>`;
                        }
                        const parentEscRat = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEscRat = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="rating" data-parent="' + parentEscRat + '" data-sku="' + skuEscRat + '" style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;" title="View Rating history (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="rating" data-sku="' + skuEscRat + '" style="cursor:pointer;color:#e83e8c;font-size:8px;vertical-align:middle;" title="View Rating history (Rolling L30)"></i>';
                        }
                        return html;
                    },
                    minWidth: 70
                },
                {
                    title: "AVG<br>LQS",
                    field: "listing_quality_score",
                    hozAlign: "center",
                    sorter: "number",
                    tooltip: "5core Listing Quality Score from Jungle Scout",
                    formatter: function(cell) {
                        const value = cell.getValue();
                        if (value == null || value === '') return '<span style="color: #6c757d;">-</span>';
                        const num = typeof value === 'number' ? value : parseFloat(value);
                        if (isNaN(num)) return '<span style="color: #6c757d;">-</span>';
                        return '<span style="font-weight: 600;">' + num + '</span>';
                    },
                    minWidth: 50
                },
                {
                    title: "Total<br>Views",
                    field: "total_views",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseInt(cell.getValue() || 0);
                        let html = value === 0 ? '<span style="color: #6c757d;">0</span>' : `<span style="font-weight: 600;">${value.toLocaleString()}</span>`;
                        const parentEscTv = (rowData.parent || '').replace(/"/g, '&quot;');
                        const skuEscTv = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="total_views" data-parent="' + parentEscTv + '" data-sku="' + skuEscTv + '" style="cursor:pointer;color:#17a2b8;font-size:8px;vertical-align:middle;" title="View Total Views history (Parent, Rolling L30)"></i>';
                        } else {
                            html += ' <i class="fas fa-circle pricing-master-chart-link ms-1" data-metric="total_views" data-sku="' + skuEscTv + '" style="cursor:pointer;color:#17a2b8;font-size:8px;vertical-align:middle;" title="View Total Views history (Rolling L30)"></i>';
                        }
                        return html;
                    },
                    minWidth: 80
                },
                {
                    title: "Temu<br>Views",
                    field: "temu_views",
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "L30 Temu ad clicks — same as /temu-decrease Views (temu_metrics.product_clicks_l30).",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseInt(cell.getValue() || 0);
                        const skuEsc = (rowData.sku || '').replace(/"/g, '&quot;');
                        let html = value === 0
                            ? '<span style="color: #6c757d;">0</span>'
                            : `<span style="font-weight: 600;">${value.toLocaleString()}</span>`;
                        if (rowData.is_parent_summary !== true && skuEsc) {
                            html += ' <button type="button" class="btn btn-sm p-0 temu-views-chart-link align-middle" data-sku="' + skuEsc + '" title="View Temu Views chart (same as /temu-decrease)" style="border:none;background:none;cursor:pointer;padding:0 2px;line-height:1;vertical-align:middle;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#0000FF;"></span></button>';
                        }
                        return html;
                    },
                    minWidth: 70
                },
                {
                    title: "Temu<br>S PRC",
                    field: "temu_sprice",
                    hozAlign: "center",
                    sorter: "number",
                    editable: false,
                    headerTooltip: "Not editable. Temu Suggested Price (base/supplier) — same as /temu-decrease S PRC. Saved to temu_data_view.",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary) {
                            const v = cell.getValue();
                            if (v == null || v === '' || parseFloat(v) <= 0) return '';
                            return '<span style="font-weight:600;">$' + parseFloat(v).toFixed(2) + '</span>';
                        }
                        const value = cell.getValue();
                        const currentPrice = parseFloat(rowData.temu_base_price) || 0;
                        const spriceNum = (value != null && value !== '') ? parseFloat(value) : NaN;
                        const sprice = isNaN(spriceNum) ? 0 : spriceNum;
                        if (value == null || value === '' || isNaN(spriceNum) || sprice <= 0) return '';
                        if (currentPrice > 0 && currentPrice.toFixed(2) === sprice.toFixed(2)) return '';
                        return '$' + sprice.toFixed(2);
                    },
                    minWidth: 80
                },
                {
                    title: "S Temu<br>B Prc",
                    field: "stemu_price_display",
                    hozAlign: "center",
                    headerSort: false,
                    headerTooltip: "Temu push base = SPRICE × 0.88, minus $2.99 when that is under $30",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary) return '';
                        const pushBase = temuPushBaseFromSprice(rowData.temu_sprice);
                        if (pushBase == null) return '';
                        return '<span style="font-weight:600;">$' + pushBase.toFixed(2) + '</span>';
                    },
                    minWidth: 80
                },
                {
                    title: "Temu<br>Push",
                    field: "_temu_push",
                    width: 60,
                    hozAlign: "center",
                    headerSort: false,
                    headerTooltip: "Push Temu base = SPRICE × 0.88, minus $2.99 when that is under $30",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary) return '';
                        const sprice = parseFloat(rowData.temu_sprice) || 0;
                        const pushBase = temuPushBaseFromSprice(sprice);
                        const pushStatus = rowData.temu_push_status || null;
                        if (sprice <= 0 || pushBase == null) return '';

                        const sku = String(rowData.sku || '').replace(/"/g, '&quot;');
                        const goodsId = String(rowData.temu_goods_id || '').replace(/"/g, '&quot;');
                        const skuId = String(rowData.temu_sku_id || '').replace(/"/g, '&quot;');

                        if (pushStatus === 'pushing') {
                            return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing to Temu..."></i>';
                        }
                        if (pushStatus === 'pushed') {
                            return '<i class="fa-solid fa-check-double" style="color:#28a745;" title="Pushed to Temu"></i>';
                        }
                        if (pushStatus === 'error') {
                            return '<button type="button" class="pi-temu-push-single-btn" data-sku="' + sku + '" data-price="' + pushBase + '" data-goods-id="' + goodsId + '" data-sku-id="' + skuId + '" style="border:none;background:none;color:#dc3545;cursor:pointer;" title="Push failed — click to retry"><i class="fa-solid fa-x"></i></button>';
                        }
                        return '<button type="button" class="pi-temu-push-single-btn" data-sku="' + sku + '" data-price="' + pushBase + '" data-goods-id="' + goodsId + '" data-sku-id="' + skuId + '" style="border:none;background:none;color:#0d6efd;cursor:pointer;" title="Push base $' + pushBase.toFixed(2) + ' to Temu"><i class="fas fa-upload"></i></button>';
                    }
                },
                {
                    title: "eBay<br>LMP",
                    field: "ebay_lmp_price",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = (rowData.sku || '').replace(/"/g, '&quot;');
                        const skuEnc = encodeURIComponent(rowData.sku || '');
                        if (rowData.is_parent_summary === true) {
                            const v = cell.getValue();
                            return v != null ? '<span style="font-weight: 600;">$' + parseFloat(v).toFixed(2) + '</span>' : '<span class="text-muted">-</span>';
                        }
                        const value = cell.getValue();
                        const price = value != null && value !== '' ? parseFloat(value) : null;
                        if (price == null || price <= 0) {
                            const url = '/repricer/ebay-search' + (skuEnc ? '?sku=' + skuEnc : '');
                            return '<a href="' + url + '" target="_blank" rel="noopener" class="lmp-no-data-link" title="No LMP – open eBay repricer search"><i class="fas fa-circle" style="color: #ff9c00; font-size: 10px;"></i></a>';
                        }
                        const avgPrice = parseFloat(rowData.avg_price || 0);
                        const color = (avgPrice > 0 && price < avgPrice) ? '#dc3545' : '#28a745';
                        return `<a href="#" class="lmp-price-link" data-sku="${sku}" data-marketplace="ebay" style="${styleForCellColor(color)} text-decoration: none; cursor: pointer;">$${price.toFixed(2)}</a>`;
                    },
                    minWidth: 70
                },
                {
                    title: "Google<br>LMP",
                    field: "google_lmp_price",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = (rowData.sku || '').replace(/"/g, '&quot;');
                        const skuEnc = encodeURIComponent(rowData.sku || '');
                        if (rowData.is_parent_summary === true) {
                            const v = cell.getValue();
                            return v != null ? '<span style="font-weight: 600;">$' + parseFloat(v).toFixed(2) + '</span>' : '<span class="text-muted">-</span>';
                        }
                        const value = cell.getValue();
                        const price = value != null && value !== '' ? parseFloat(value) : null;
                        if (price == null || price <= 0) {
                            const url = '/repricer/google-search' + (skuEnc ? '?sku=' + skuEnc : '');
                            return '<a href="' + url + '" target="_blank" rel="noopener" class="lmp-no-data-link" title="No LMP – open Google repricer search"><i class="fas fa-circle" style="color: #ff9c00; font-size: 10px;"></i></a>';
                        }
                        const avgPrice = parseFloat(rowData.avg_price || 0);
                        const color = (avgPrice > 0 && price < avgPrice) ? '#dc3545' : '#28a745';
                        return `<a href="#" class="lmp-price-link" data-sku="${sku}" data-marketplace="google" style="${styleForCellColor(color)} text-decoration: none; cursor: pointer;">$${price.toFixed(2)}</a>`;
                    },
                    minWidth: 80
                },
                {
                    title: "Temu<br>LMP",
                    field: "temu_lmp_price",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Temu LMP L1 = Price + Del (Del defaults to $2.99 when Price &lt; $27)",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const sku = (rowData.sku || '').replace(/"/g, '&quot;');
                        if (rowData.is_parent_summary === true) {
                            const v = cell.getValue();
                            return v != null ? '<span style="font-weight: 600;">$' + parseFloat(v).toFixed(2) + '</span>' : '<span class="text-muted">-</span>';
                        }
                        const value = cell.getValue();
                        const price = value != null && value !== '' ? parseFloat(value) : null;
                        if (price == null || price <= 0) {
                            return '<a href="#" class="lmp-price-link" data-sku="' + sku + '" data-marketplace="temu" title="No Temu LMP – open drawer"><i class="fas fa-circle" style="color: #ff9c00; font-size: 10px;"></i></a>';
                        }
                        const avgPrice = parseFloat(rowData.avg_price || 0);
                        const color = (avgPrice > 0 && price < avgPrice) ? '#dc3545' : '#28a745';
                        return `<a href="#" class="lmp-price-link" data-sku="${sku}" data-marketplace="temu" style="${styleForCellColor(color)} text-decoration: none; cursor: pointer;" title="Temu LMP (direct)">$${price.toFixed(2)}</a>`;
                    },
                    minWidth: 70
                },
                {
                    title: "Avg<br>AD",
                    field: "avg_ad",
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseFloat(cell.getValue() || 0);
                        let color = '';
                        
                        // Color coding for AD% (lower is better)
                        if (value >= 100) color = '#a00211';
                        else if (value >= 50) color = '#dc3545';
                        else if (value >= 20) color = '#ffc107';
                        else if (value >= 10) color = '#3591dc';
                        else if (value > 0) color = '#28a745';
                        else color = '#6c757d';
                        
                        return `<span style="${styleForCellColor(color)}">${Math.round(value)}%</span>`;
                    },
                    minWidth: 70
                },
                {
                    title: "Sh<br>L30",
                    field: "shein_l30",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const value = parseInt(cell.getValue() || 0);
                        if (value === 0) return '<span style="color:#6c757d;">0</span>';
                        return `<span style="color:#e83e8c;font-weight:600;">${value.toLocaleString()}</span>`;
                    },
                    minWidth: 60
                },
                {
                    title: "Fr<br>L30",
                    field: "faire_l30",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue() || 0);
                        if (value === 0) return '<span style="color:#6c757d;">0</span>';
                        return `<span style="color:#0d6efd;font-weight:600;">${value.toLocaleString()}</span>`;
                    },
                    minWidth: 60
                },
                {
                    title: "AE<br>L30",
                    field: "ae_l30",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue() || 0);
                        if (value === 0) return '<span style="color:#6c757d;">0</span>';
                        return `<span style="color:#ff6600;font-weight:600;">${value.toLocaleString()}</span>`;
                    },
                    minWidth: 60
                },
                {
                    title: "PP<br>L30",
                    field: "pp_l30",
                    visible: false,
                    hozAlign: "center",
                    sorter: "number",
                    tooltip: "Purchasing Power last-30-days sales",
                    formatter: function(cell) {
                        const value = parseInt(cell.getValue() || 0);
                        if (value === 0) return '<span style="color:#6c757d;">0</span>';
                        return `<span style="color:#6f42c1;font-weight:600;">${value.toLocaleString()}</span>`;
                    },
                    minWidth: 60
                }
            ]
        });

        // ==================== SPRICE $ column (the SKU modal's SPRICE $ toolbar, inside the table) ====================
        // input + ✓ (Push All, same as the modal's ✓) + GPFT / GROI / NPFT / NROI badges.
        const piBoxTyped = {}; // SKU (UPPER) -> text typed in the table's SPRICE $ input and not pushed yet
        const piBoxPushBusySkus = {}; // SKU (UPPER) -> true while its ✓ is being prepared / waiting in the queue
        function piBoxIsPushing(sku) {
            try { return (chpushRunning[String(sku)] || 0) > 0 || !!piBoxPushBusySkus[piBoxKey(sku)]; } catch (e) { return !!piBoxPushBusySkus[piBoxKey(sku)]; }
        }
        function piBoxKey(sku) { return String(sku || '').trim().toUpperCase(); }

        /** The price a SKU's SPRICE $ box shows: its own saved box price, else (never fed) the saved Amazon / first-channel SPRICE — like the modal. */
        function piBoxSpriceValue(d) {
            const own = parseFloat(d && d.box_sprice);
            if (own > 0) return own;
            const seed = parseFloat(d && d.amazon_sprice);
            return seed > 0 ? seed : 0;
        }

        /** GPFT / GROI / NPFT / NROI of Amazon at this price — same formulas as the modal's badges / Amazon analytics page. */
        function piBoxSpriceMetrics(price, d) {
            price = parseFloat(price) || 0;
            const lp = parseFloat(d && d.amazon_lp) || 0;
            const ship = parseFloat(d && d.amazon_ship) || 0;
            const ads = (d && d.amazon_ads != null && d.amazon_ads !== '') ? (parseFloat(d.amazon_ads) || 0) : (parseFloat(d && d.amazon_ad) || 0);
            const mAttr = parseFloat(d && d.amazon_margin);
            const margin = isFinite(mAttr) && mAttr > 0 ? mAttr : 0.80;
            if (!(price > 0) || !(lp > 0)) return null;
            const gross080 = price * 0.80 - ship - lp;
            const gpft = (gross080 / price) * 100;
            return {
                price: price, lp: lp, ship: ship, ads: ads, margin: margin,
                gpft: gpft,
                groi: (gross080 / lp) * 100,
                npft: gpft - ads,
                nroi: ((price * margin - ship - lp - price * (ads / 100)) / lp) * 100
            };
        }

        function piBoxChipsHtml(price, d) {
            const am = piBoxSpriceMetrics(price, d);
            // Same colouring as /amazon-tabulator-view: MetricPctColors with each metric's own bands
            // (GPFT / GROI / NPFT / NROI), e.g. NPFT 28% = green, GROI 128% = green.
            const defs = [['GPFT', am && am.gpft, 'gpft'], ['GROI', am && am.groi, 'groi'],
                          ['NPFT', am && am.npft, 'npft'], ['NROI', am && am.nroi, 'nroi']];
            const title = am
                ? ('Amazon percentages on $' + am.price.toFixed(2) + ': LP $' + am.lp.toFixed(2) + ', ship $' + am.ship.toFixed(2)
                    + ', Ads ' + am.ads.toFixed(2) + '%, margin ' + Math.round(am.margin * 100) + '%')
                : 'Enter a price (needs LP) to see GPFT / GROI / NPFT / NROI';
            return defs.map(function(v) {
                let val = '<span class="text-muted">-</span>';
                if (am) {
                    val = window.MetricPctColors
                        ? MetricPctColors.htmlFor(v[2], v[1], { decimals: 0, empty: '0%' })
                        : '<span style="color:#dc3545;font-weight:600;">' + Math.round(v[1]) + '%</span>';
                }
                return '<span class="pi-box-chip" title="' + title + '"><span class="pi-box-lbl">' + v[0] + '</span>' + val + '</span>';
            }).join('');
        }

        /** Lowest LMP across every channel of a row (0 when none). */
        function piBoxLowestLmp(d) {
            let low = 0;
            ['amazon_lmp_price', 'ebay_lmp_price', 'google_lmp_price', 'bestbuy_lmp_price', 'macy_lmp_price',
             'reverb_lmp_price', 'temu_lmp_price', 'aliexpress_lmp_price', 'tiktok_lmp_price'].forEach(function(f) {
                const v = parseFloat(d && d[f]);
                if (isFinite(v) && v > 0 && (low === 0 || v < low)) low = v;
            });
            return low;
        }
        /** SPRICE below the lowest LMP → the number shows in red. */
        function piBoxPaintSprice(input, price, d) {
            const p = parseFloat(price);
            const low = piBoxLowestLmp(d);
            const below = isFinite(p) && p > 0 && low > 0 && p < low - 0.004;
            input.style.color = below ? '#dc3545' : '';
            input.style.fontWeight = below ? '700' : '';
            const base = 'SPRICE $ — press ✓ or Enter to fill every channel, save and push (Push All)';
            input.title = below ? ('SPRICE is below the lowest LMP ($' + low.toFixed(2) + ')\n' + base) : base;
        }

        /** Cell content of the SPRICE $ column. */
        function piBoxSpriceCellEl(cell) {
            const row = cell.getRow();
            const d = row.getData() || {};
            const key = piBoxKey(d.sku);
            const saved = piBoxSpriceValue(d);
            const typed = Object.prototype.hasOwnProperty.call(piBoxTyped, key) ? piBoxTyped[key] : null;
            const shown = typed != null ? typed : (saved > 0 ? saved.toFixed(2) : '');

            const wrap = document.createElement('div');
            wrap.className = 'pi-box-wrap';
            wrap.innerHTML =
                '<input type="number" class="form-control form-control-sm text-end pi-box-input" step="0.01" min="0.01" placeholder="0.00"'
                + ' title="SPRICE $ — press ✓ or Enter to fill every channel, save and push (Push All)">'
                + '<button type="button" class="btn btn-sm btn-outline-success pi-box-go"'
                + ' title="Push All — fills every channel by its column rule, then saves and pushes them (same as the modal\'s SPRICE $ ✓)" aria-label="Push all channels with this SPRICE">'
                + '<i class="fas fa-check"></i></button>'
                + '<span class="pi-box-chips"></span>';
            const input = wrap.querySelector('.pi-box-input');
            const btn = wrap.querySelector('.pi-box-go');
            const chips = wrap.querySelector('.pi-box-chips');
            input.value = shown;
            input.setAttribute('data-sku', d.sku);
            chips.innerHTML = piBoxChipsHtml(parseFloat(shown) > 0 ? shown : saved, d);
            piBoxPaintSprice(input, shown, d);
            if (piBoxIsPushing(d.sku)) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }

            ['click', 'mousedown', 'dblclick', 'keyup'].forEach(function(ev) {
                wrap.addEventListener(ev, function(e) { e.stopPropagation(); });
            });
            input.addEventListener('input', function() {
                piBoxTyped[key] = input.value;
                const p = parseFloat(input.value);
                chips.innerHTML = piBoxChipsHtml(p > 0 ? p : saved, row.getData() || d);
                piBoxPaintSprice(input, input.value, row.getData() || d);
            });
            input.addEventListener('keydown', function(e) {
                e.stopPropagation();
                if (e.key === 'Enter') { e.preventDefault(); piBoxSpricePushClick(row, input, btn); }
            });
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                piBoxSpricePushClick(row, input, btn);
            });
            return wrap;
        }

        /** A saved SPRICE $ box price (modal ✓ / typing there / /lmp-overall) → the table's column, without stealing focus from an input being typed in. */
        function piApplyBoxSpriceToData(sku, price) {
            const key = piBoxKey(sku);
            if (!key) return;
            const v = parseFloat(price) > 0 ? +parseFloat(price).toFixed(2) : null;
            if (Array.isArray(fullDataset)) {
                fullDataset.forEach(function(r) {
                    if (r && r.is_parent_summary !== true && piBoxKey(r.sku) === key) r.box_sprice = v;
                });
            }
            try {
                if (typeof table === 'undefined' || !table) return;
                table.getRows().forEach(function(row) {
                    const d = row.getData() || {};
                    if (d.is_parent_summary === true || piBoxKey(d.sku) !== key) return;
                    const el = row.getElement && row.getElement();
                    const inp = el && el.querySelector('.pi-box-input');
                    if (inp && document.activeElement === inp) { d.box_sprice = v; return; } // typing: keep the box as is
                    row.update({ box_sprice: v });
                });
            } catch (e) { /* the next table load shows it */ }
        }

        /** SP vs Amazon price: reduce / hold / increase → red / yellow / green (same as amazon-tabulator-view). */
        function priceIncreaseSpChangeDotMeta(sprice, amazonPrice) {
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

        function priceIncreaseSpChangeDotHtml(sprice, amazonPrice, sku) {
            const meta = priceIncreaseSpChangeDotMeta(sprice, amazonPrice);
            if (!meta) return '';
            const tip = meta.title + ' — SP (Standard Price)';
            return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;' +
                'background:' + meta.color + ';flex-shrink:0;" title="' + String(tip).replace(/"/g, '&quot;') + '"></span>';
        }

        // ==================== Temu SPRICE / Push (same as /temu-decrease) ====================
        function collectPiTemuSpriceRows() {
            const out = [];
            const seen = new Set();
            const useSelection = typeof selectedSkus !== 'undefined' && selectedSkus.size > 0;

            function addChild(d) {
                if (!d || d.is_parent_summary) return;
                const key = String(d.sku || '').trim().toUpperCase();
                if (!key || key.indexOf('PARENT') === 0 || seen.has(key)) return;
                seen.add(key);
                out.push(d);
            }

            if (useSelection) {
                selectedSkus.forEach(function(selSku) {
                    const key = String(selSku || '').trim().toUpperCase();
                    if (!key) return;
                    if (key.indexOf('PARENT ') === 0 || (fullDataset || []).some(r =>
                        r.is_parent_summary && String(r.sku || '').trim().toUpperCase() === key
                    )) {
                        const parentRow = (fullDataset || []).find(r =>
                            r.is_parent_summary && String(r.sku || '').trim().toUpperCase() === key
                        );
                        const parentName = parentRow
                            ? String(parentRow.parent || '').trim()
                            : String(selSku || '').replace(/^PARENT\s+/i, '').trim();
                        (fullDataset || []).forEach(function(r) {
                            if (r.is_parent_summary) return;
                            if (String(r.parent || '').trim() === parentName) addChild(r);
                        });
                        return;
                    }
                    const child = (fullDataset || []).find(r =>
                        !r.is_parent_summary && String(r.sku || '').trim().toUpperCase() === key
                    );
                    if (child) addChild(child);
                });
            } else if (table) {
                table.getRows('active').forEach(function(r) {
                    const d = r.getData();
                    if (!d) return;
                    if (d.is_parent_summary) {
                        const parentName = String(d.parent || '').trim();
                        (fullDataset || []).forEach(function(row) {
                            if (row.is_parent_summary) return;
                            if (String(row.parent || '').trim() === parentName) addChild(row);
                        });
                    } else {
                        addChild(d);
                    }
                });
            }
            return out;
        }

        function findPiTableRowBySku(sku) {
            if (!table || !sku) return null;
            const key = String(sku).trim().toUpperCase();
            return (table.getRows() || []).find(function(r) {
                return String(r.getData().sku || '').trim().toUpperCase() === key;
            }) || null;
        }

        function pushPiTemuPriceForRow(row, price) {
            const data = row.getData();
            const sku = data.sku;
            const goodsId = data.temu_goods_id || '';
            const skuId = data.temu_sku_id || '';
            // Accept either raw SPRICE or already-converted base; always normalize via formula
            const raw = parseFloat(price);
            const fromSprice = temuPushBaseFromSprice(data.temu_sprice);
            // Prefer convert-from-SPRICE; fall back to provided price if already a push base
            let pushPrice = fromSprice;
            if (pushPrice == null && isFinite(raw) && raw > 0) pushPrice = +raw.toFixed(2);
            if (!sku || !(pushPrice > 0)) {
                return Promise.reject({ message: 'SKU and price required' });
            }

            row.update({ temu_push_status: 'pushing' });
            row.reformat();

            return new Promise(function(resolve, reject) {
                $.ajax({
                    url: '/temu/push-price',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: {
                        _token: '{{ csrf_token() }}',
                        sku: sku,
                        price: pushPrice,
                        goods_id: goodsId,
                        sku_id: skuId
                    },
                    success: function(response) {
                        if (response && response.success) {
                            row.update({ temu_push_status: 'pushed' });
                            row.reformat();
                            if (Array.isArray(fullDataset)) {
                                const key = String(sku).trim().toUpperCase();
                                fullDataset.forEach(function(r) {
                                    if (!r || r.is_parent_summary) return;
                                    if (String(r.sku || '').trim().toUpperCase() === key) {
                                        r.temu_push_status = 'pushed';
                                    }
                                });
                            }
                            resolve(response);
                        } else {
                            row.update({ temu_push_status: 'error' });
                            row.reformat();
                            reject({ message: (response && response.message) || 'Push failed' });
                        }
                    },
                    error: function(xhr) {
                        row.update({ temu_push_status: 'error' });
                        row.reformat();
                        const msg = (xhr.responseJSON && (xhr.responseJSON.message
                            || (xhr.responseJSON.errors && xhr.responseJSON.errors[0] && xhr.responseJSON.errors[0].message)))
                            || 'Push failed';
                        reject({ message: msg });
                    }
                });
            });
        }

        $(document).on('click', '.pi-temu-push-single-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $btn = $(this);
            const sku = $btn.data('sku');
            const row = findPiTableRowBySku(sku);
            if (!row) return;
            const sprice = parseFloat(row.getData().temu_sprice) || 0;
            const pushBase = temuPushBaseFromSprice(sprice);
            if (pushBase == null) {
                showToast('Cannot push — invalid Temu SPRICE', 'error');
                return;
            }
            if (!confirm(
                'Push Temu base $' + pushBase.toFixed(2)
                + ' (SPRICE $' + sprice.toFixed(2) + ' × 0.88, − $2.99 when under $30)'
                + ' for SKU: ' + sku + '?'
            )) return;

            pushPiTemuPriceForRow(row, sprice).then(function() {
                showToast('Price pushed to Temu', 'success');
            }).catch(function(err) {
                showToast((err && err.message) || 'Failed to push price', 'error');
            });
        });

        $('#pi-push-temu-price-btn').on('click', function() {
            if (!table) {
                showToast('Table not ready', 'error');
                return;
            }
            const items = [];
            const rows = collectPiTemuSpriceRows();
            rows.forEach(function(d) {
                const sprice = parseFloat(d.temu_sprice) || 0;
                const pushBase = temuPushBaseFromSprice(sprice);
                if (sprice <= 0 || pushBase == null || d.temu_push_status === 'pushed') return;
                const row = findPiTableRowBySku(d.sku);
                if (row) items.push({ row: row, price: sprice, sku: d.sku, pushBase: pushBase });
            });

            if (items.length === 0) {
                showToast('No rows with Temu SPRICE to push (or all already pushed)', 'warning');
                return;
            }
            if (!confirm(
                'Push Temu base for ' + items.length + ' SKU(s)?\n'
                + 'Base = SPRICE × 0.88, minus $2.99 when that is under $30'
            )) return;

            const $btn = $('#pi-push-temu-price-btn');
            const btnHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            let ok = 0, fail = 0, i = 0;

            function next() {
                if (i >= items.length) {
                    $btn.prop('disabled', false).html(btnHtml);
                    showToast('Temu push done: ' + ok + ' ok, ' + fail + ' failed', fail ? 'warning' : 'success');
                    return;
                }
                const item = items[i++];
                pushPiTemuPriceForRow(item.row, item.price).then(function() {
                    ok++;
                    setTimeout(next, 250);
                }).catch(function() {
                    fail++;
                    setTimeout(next, 250);
                });
            }
            next();
        });

        $('#pi-clear-temu-sprice-btn').on('click', function() {
            if (!table) {
                showToast('Table not ready', 'error');
                return;
            }
            const rows = collectPiTemuSpriceRows().filter(function(d) {
                return (parseFloat(d.temu_sprice) || 0) > 0;
            });
            if (rows.length === 0) {
                showToast('No Temu SPRICE to clear', 'warning');
                return;
            }
            if (!confirm('Clear Temu SPRICE for ' + rows.length + ' SKU(s)?')) return;

            const $btn = $('#pi-clear-temu-sprice-btn');
            const btnHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            let ok = 0, fail = 0, done = 0;

            rows.forEach(function(d) {
                $.ajax({
                    url: '/cvr-master-save-suggested-data',
                    method: 'POST',
                    data: {
                        sku: d.sku,
                        marketplace: 'temu',
                        sprice: 0,
                        sgpft: 0,
                        spft: 0,
                        sroi: 0,
                        _token: '{{ csrf_token() }}'
                    },
                    success: function() {
                        ok++;
                        const row = findPiTableRowBySku(d.sku);
                        if (row) {
                            row.update({ temu_sprice: null, temu_push_status: null });
                            row.reformat();
                        }
                        if (Array.isArray(fullDataset)) {
                            const key = String(d.sku || '').trim().toUpperCase();
                            fullDataset.forEach(function(r) {
                                if (!r || r.is_parent_summary) return;
                                if (String(r.sku || '').trim().toUpperCase() === key) {
                                    r.temu_sprice = null;
                                    r.temu_push_status = null;
                                }
                            });
                        }
                    },
                    error: function() { fail++; },
                    complete: function() {
                        done++;
                        if (done >= rows.length) {
                            $btn.prop('disabled', false).html(btnHtml);
                            showToast('Cleared Temu SPRICE: ' + ok + ' ok' + (fail ? (', ' + fail + ' failed') : ''), fail ? 'warning' : 'success');
                        }
                    }
                });
            });
        });

        // ---- STD / Sugg STD  GROI% · GPFT% · GNROI% · GNPFT% — same formula as /std-pricing ----
        // gross = Price × margin − ship − LP ; net = gross − Price × ads. GROI/GNROI need LP > 0.
        // 'std' = Std Prc (amazon_standard_price) · 'sug' = editable Suggested Std Prc (suggested_std_price)
        var PI_STD_SOURCES = { std: 'amazon_standard_price', sug: 'suggested_std_price' };
        var piStdParentCache = {};
        function piStdRates() {
            const f = window.stdPricingFormula || {};
            let margin = parseFloat(f.margin);
            if (!isFinite(margin) || margin <= 0 || margin >= 1) margin = 0.80;
            let ads = parseFloat(f.ads);
            if (!isFinite(ads) || ads < 0) ads = 0.10;
            ads = Math.min(ads, margin - 0.01);
            return { margin: margin, ads: ads };
        }
        function piMetricKeys(src) {
            return [src + '_groi', src + '_gpft', src + '_gnroi', src + '_gnpft'];
        }
        function piEmptyMetrics(src) {
            const o = {};
            piMetricKeys(src).forEach(function(k) { o[k] = null; });
            return o;
        }
        function piMetricsFor(src, price, lp, ship) {
            const p = parseFloat(price);
            const out = piEmptyMetrics(src);
            if (!isFinite(p) || p <= 0) return out;
            const cost = parseFloat(lp);
            const landed = isFinite(cost) && cost > 0 ? cost : 0;
            const freight = parseFloat(ship) || 0;
            const r = piStdRates();
            const gross = (p * r.margin) - freight - landed;
            const net = gross - (p * r.ads);
            out[src + '_groi'] = landed > 0 ? (gross / landed) * 100 : null;
            out[src + '_gpft'] = (gross / p) * 100;
            out[src + '_gnroi'] = landed > 0 ? (net / landed) * 100 : null;
            out[src + '_gnpft'] = (net / p) * 100;
            return out;
        }
        function piChildMetrics(src, d) {
            const lp = (d.amazon_lp != null && d.amazon_lp !== '') ? d.amazon_lp : d.lp;
            return piMetricsFor(src, d[PI_STD_SOURCES[src]], lp, d.amazon_ship);
        }
        /** Parent row = average of the children's metrics (children that have a price only). */
        function piParentMetrics(src, parentKey) {
            const key = String(parentKey || '').trim().toUpperCase();
            if (!piStdParentCache[src]) {
                let source = [];
                try { source = Array.isArray(fullDataset) ? fullDataset : []; } catch (e) { source = []; }
                if (!source.length) return piEmptyMetrics(src);
                const cache = piStdParentCache[src] = {};
                source.forEach(function(row) {
                    if (!row || row.is_parent_summary) return;
                    const k = String(row.parent || '').trim().toUpperCase();
                    if (!k) return;
                    const m = piChildMetrics(src, row);
                    const acc = cache[k] || (cache[k] = {});
                    piMetricKeys(src).forEach(function(f) {
                        (acc[f] || (acc[f] = [])).push.apply(acc[f], (m[f] != null && isFinite(m[f])) ? [m[f]] : []);
                    });
                });
            }
            const acc = piStdParentCache[src][key];
            const out = piEmptyMetrics(src);
            if (!acc) return out;
            piMetricKeys(src).forEach(function(f) {
                if (acc[f] && acc[f].length) out[f] = acc[f].reduce(function(a, b) { return a + b; }, 0) / acc[f].length;
            });
            return out;
        }
        function piMetricsOfRow(src, d) {
            if (!d) return piEmptyMetrics(src);
            return d.is_parent_summary === true ? piParentMetrics(src, d.parent) : piChildMetrics(src, d);
        }
        function piStdPctColumn(src, title, field, styleFn, tip) {
            return {
                title: title,
                field: field,
                hozAlign: "center",
                minWidth: 60,
                sorter: function(a, b, aRow, bRow) {
                    const av = piMetricsOfRow(src, aRow.getData())[field];
                    const bv = piMetricsOfRow(src, bRow.getData())[field];
                    return (av != null && isFinite(av) ? av : -Infinity) - (bv != null && isFinite(bv) ? bv : -Infinity);
                },
                headerTooltip: tip,
                formatter: function(cell) {
                    const d = cell.getRow().getData();
                    const pct = piMetricsOfRow(src, d)[field];
                    if (pct == null || !isFinite(pct)) return '<span style="color:#6c757d;">-</span>';
                    const st = (window.MetricPctColors && MetricPctColors[styleFn] && MetricPctColors[styleFn](pct)) || '';
                    const txt = Math.round(pct) + '%';
                    return st ? '<span style="' + st + '">' + txt + '</span>' : txt;
                }
            };
        }
        /** Re-render the STD / Sugg STD metric cells after a price change (child edit, linked SKUs, parent average). */
        function piStdRefreshMetricCells(parentKeys) {
            piStdParentCache = {};
            if (!table) return;
            const set = new Set(Array.from(parentKeys || []).map(function(p) { return String(p || '').trim().toUpperCase(); }));
            if (!set.size) return;
            (table.getRows() || []).forEach(function(r) {
                const d = r.getData();
                if (d && set.has(String(d.parent || '').trim().toUpperCase())) r.reformat();
            });
        }

        /** Recompute parent-row SP from children: average of >0 SPs; mixed → (1); any missing → red. */
        function refreshParentStandardPriceSummary(parentKey) {
            const parentNorm = String(parentKey || '').trim().toUpperCase();
            if (!parentNorm || !Array.isArray(fullDataset)) return;
            const childVals = [];
            let childCount = 0;
            let missing = false;
            fullDataset.forEach(function(row) {
                if (!row || row.is_parent_summary) return;
                if (String(row.parent || '').trim().toUpperCase() !== parentNorm) return;
                childCount++;
                const v = parseFloat(row.amazon_standard_price);
                if (isFinite(v) && v > 0) {
                    childVals.push(+v.toFixed(2));
                } else {
                    missing = true;
                }
            });
            if (childCount === 0) missing = false;
            const unique = Array.from(new Set(childVals));
            const avgSp = childVals.length
                ? Math.round((childVals.reduce(function(a, b) { return a + b; }, 0) / childVals.length) * 100) / 100
                : null;
            const mixed = unique.length > 1;
            const patch = {
                amazon_standard_price: avgSp,
                amazon_standard_price_mixed: mixed,
                amazon_standard_price_missing: missing
            };
            fullDataset.forEach(function(row) {
                if (!row || !row.is_parent_summary) return;
                if (String(row.parent || '').trim().toUpperCase() !== parentNorm) return;
                row.amazon_standard_price = avgSp;
                row.amazon_standard_price_mixed = mixed;
                row.amazon_standard_price_missing = missing;
            });
            if (!table) return;
            (table.getRows() || []).forEach(function(r) {
                const d = r.getData();
                if (!d || !d.is_parent_summary) return;
                if (String(d.parent || '').trim().toUpperCase() !== parentNorm) return;
                r.update(patch);
            });
        }

        /** Apply STANDARD_PRICE to SKU + any linked SKUs returned by /save-amazon-sprice. */
        function applyStandardPriceToPriceIncreaseRows(sku, std, appliedSkus) {
            if (!table) return;
            const target = String(sku || '').trim().toUpperCase();
            const appliedSet = new Set(
                (Array.isArray(appliedSkus) ? appliedSkus : [])
                    .map(function(s) { return String(s || '').trim().toUpperCase(); })
                    .filter(Boolean)
            );
            if (target) appliedSet.add(target);
            const parentsToRefresh = new Set();
            (table.getRows() || []).forEach(function(r) {
                const d = r.getData();
                if (!d || d.is_parent_summary) return;
                const rowSku = String(d.sku || '').trim().toUpperCase();
                if (!rowSku || !appliedSet.has(rowSku)) return;
                r.update({ amazon_standard_price: std });
                if (d.parent) parentsToRefresh.add(String(d.parent).trim());
            });
            // Keep fullDataset in sync so parent/expand views keep the new SP
            if (Array.isArray(fullDataset)) {
                fullDataset.forEach(function(row) {
                    if (!row || row.is_parent_summary) return;
                    const rowSku = String(row.sku || '').trim().toUpperCase();
                    if (rowSku && appliedSet.has(rowSku)) {
                        row.amazon_standard_price = std;
                        if (row.parent) parentsToRefresh.add(String(row.parent).trim());
                    }
                });
            }
            parentsToRefresh.forEach(function(p) { refreshParentStandardPriceSummary(p); });
            piStdRefreshMetricCells(parentsToRefresh);
        }

        /**
         * Sync icon on Sugg Std Prc: save the suggested price as the real Std Prc
         * (amazon_data_view.STANDARD_PRICE via /save-amazon-sprice — the same store /std-pricing,
         * /amazon-tabulator-view and every other page read), then refresh this grid.
         */
        function piSyncSuggestedToStd(row, btn) {
            const d = row.getData();
            const sku = d && d.sku;
            const sug = parseFloat(d && d.suggested_std_price);
            if (!sku || !isFinite(sug) || sug <= 0) {
                showToast('Enter a Suggested Std Prc first', 'error');
                return;
            }
            const std = Math.round(sug * 100) / 100;
            if (btn) {
                btn.dataset.busy = '1';
                btn.className = 'fas fa-spinner fa-spin pi-sugg-sync';
            }
            $.ajax({
                url: '/save-amazon-sprice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { sku: sku, sprice: std, is_standard_price: 1, _token: '{{ csrf_token() }}' },
                success: function(response) {
                    if (response && response.success === false) {
                        showToast(response.message || 'Failed to sync Standard Price', 'error');
                        row.reformat();
                        return;
                    }
                    const saved = parseFloat(response && (response.data || response.STANDARD_PRICE)) || std;
                    applyStandardPriceToPriceIncreaseRows(sku, saved, response && response.applied_skus);
                    if (typeof setModalSharedStandardPrice === 'function') setModalSharedStandardPrice(saved);
                    if (typeof refreshModalStdPrcCells === 'function') {
                        refreshModalStdPrcCells(saved);
                    } else if (typeof refreshModalAmazonStdPrcCells === 'function') {
                        refreshModalAmazonStdPrcCells(saved);
                    }
                    if (typeof syncModalToolbarSpInput === 'function') syncModalToolbarSpInput(saved);
                    // Re-render the Sugg cell(s) so the icon turns into the green "synced" tick
                    (table.getRows() || []).forEach(function(r) {
                        const rd = r.getData();
                        if (rd && String(rd.sku || '').trim().toUpperCase() === String(sku).trim().toUpperCase()) r.reformat();
                    });
                    const n = Array.isArray(response && response.applied_skus) ? response.applied_skus.length : 1;
                    showToast(n > 1
                        ? ('Std Prc synced to $' + saved.toFixed(2) + ' for ' + n + ' linked SKUs')
                        : ('Std Prc synced to $' + saved.toFixed(2)), 'success');
                },
                error: function() {
                    showToast('Failed to sync Standard Price', 'error');
                    row.reformat();
                }
            });
        }

        // Shared LMP modal SP box (lmp-modal-sp.js) → keep grid SP + modal toolbar SP in sync
        document.addEventListener('lmp-modal-sp-saved', function(e) {
            const d = e && e.detail ? e.detail : {};
            applyStandardPriceToPriceIncreaseRows(d.sku, d.standard_price, d.applied_skus);
            const saved = parseFloat(d.standard_price);
            if (isFinite(saved) && saved > 0) {
                setModalSharedStandardPrice(saved);
                refreshModalStdPrcCells(saved);
                syncModalToolbarSpInput(saved);
            }
        });

        // SP / Temu S PRC edited in table
        table.on('cellEdited', function(cell) {
            const field = cell.getField();
            const row = cell.getRow();
            const rowData = row.getData();
            if (rowData.is_parent_summary === true) return;
            const sku = rowData.sku;

            // Suggested Std Price — own editable value per SKU (amazon_data_view.SUGGESTED_STD_PRICE)
            if (field === 'suggested_std_price') {
                if (!sku) return;
                const rawSug = parseFloat(cell.getValue());
                const sug = (isFinite(rawSug) && rawSug > 0) ? Math.round(rawSug * 100) / 100 : null;
                row.update({ suggested_std_price: sug });
                const skuU = String(sku).trim().toUpperCase();
                if (Array.isArray(fullDataset)) {
                    fullDataset.forEach(function(r) {
                        if (!r || r.is_parent_summary) return;
                        if (String(r.sku || '').trim().toUpperCase() === skuU) r.suggested_std_price = sug;
                    });
                }
                const refreshSuggParent = function() {
                    const pk = String(rowData.parent || '').trim().toUpperCase();
                    if (!pk) { row.reformat(); return; }
                    // Parent row average of child suggested prices
                    const vals = [];
                    (Array.isArray(fullDataset) ? fullDataset : []).forEach(function(r) {
                        if (!r || r.is_parent_summary) return;
                        if (String(r.parent || '').trim().toUpperCase() !== pk) return;
                        const v = parseFloat(r.suggested_std_price);
                        if (isFinite(v) && v > 0) vals.push(v);
                    });
                    const avg = vals.length ? Math.round((vals.reduce(function(a, b) { return a + b; }, 0) / vals.length) * 100) / 100 : null;
                    fullDataset.forEach(function(r) {
                        if (r && r.is_parent_summary && String(r.parent || '').trim().toUpperCase() === pk) r.suggested_std_price = avg;
                    });
                    (table.getRows() || []).forEach(function(r) {
                        const d = r.getData();
                        if (d && d.is_parent_summary && String(d.parent || '').trim().toUpperCase() === pk) r.update({ suggested_std_price: avg });
                    });
                    piStdRefreshMetricCells([rowData.parent]);
                };
                refreshSuggParent();
                $.ajax({
                    url: '/price-increase-suggested-std',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { sku: sku, price: sug === null ? '' : sug, _token: '{{ csrf_token() }}' },
                    success: function(response) {
                        if (response && response.success === false) {
                            showToast(response.message || 'Failed to save Suggested Std Price', 'error');
                            return;
                        }
                        showToast(sug === null ? 'Suggested Std Price cleared' : 'Suggested Std Price saved', 'success');
                    },
                    error: function() {
                        showToast('Failed to save Suggested Std Price', 'error');
                    }
                });
                return;
            }

            // SP (Standard Price) — same store as /amazon-tabulator-view via /save-amazon-sprice
            if (field === 'amazon_standard_price') {
                const std = parseFloat(cell.getValue());
                if (!sku || !isFinite(std) || std <= 0) {
                    row.update({ amazon_standard_price: null });
                    if (Array.isArray(fullDataset)) {
                        const skuU = String(sku || '').trim().toUpperCase();
                        fullDataset.forEach(function(r) {
                            if (!r || r.is_parent_summary) return;
                            if (String(r.sku || '').trim().toUpperCase() === skuU) {
                                r.amazon_standard_price = null;
                            }
                        });
                    }
                    if (rowData.parent) {
                        refreshParentStandardPriceSummary(rowData.parent);
                        piStdRefreshMetricCells([rowData.parent]);
                    }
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
                        is_standard_price: 1,
                        _token: '{{ csrf_token() }}'
                    },
                    success: function(response) {
                        const saved = parseFloat(response.data || response.STANDARD_PRICE || std) || std;
                        applyStandardPriceToPriceIncreaseRows(sku, saved, response.applied_skus);
                        if (typeof setModalSharedStandardPrice === 'function') {
                            setModalSharedStandardPrice(saved);
                        }
                        if (typeof refreshModalStdPrcCells === 'function') {
                            refreshModalStdPrcCells(saved);
                        } else if (typeof refreshModalAmazonStdPrcCells === 'function') {
                            refreshModalAmazonStdPrcCells(saved);
                        }
                        if (typeof syncModalToolbarSpInput === 'function') {
                            syncModalToolbarSpInput(saved);
                        }
                        const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                        showToast(n > 1
                            ? ('Standard Price (SP) saved for ' + n + ' linked SKUs')
                            : 'Standard Price (SP) saved', 'success');
                    },
                    error: function() {
                        showToast('Failed to save Standard Price', 'error');
                    }
                });
                return;
            }

            // Temu S PRC — same as /temu-decrease via /temu-pricing/save-sprice
            if (field === 'temu_sprice') {
                const newSprice = parseFloat(cell.getValue());
                if (!sku) return;
                if (!isFinite(newSprice) || newSprice <= 0) {
                    row.update({ temu_sprice: null, temu_push_status: null });
                    row.reformat();
                    // Clear stored SPRICE (same keys as /temu-decrease)
                    $.ajax({
                        url: '/cvr-master-save-suggested-data',
                        method: 'POST',
                        data: {
                            sku: sku,
                            marketplace: 'temu',
                            sprice: 0,
                            sgpft: 0,
                            spft: 0,
                            sroi: 0,
                            _token: '{{ csrf_token() }}'
                        }
                    });
                    return;
                }
                row.update({ temu_sprice: +newSprice.toFixed(2), temu_push_status: null });
                row.reformat();
                $.ajax({
                    url: '/temu-pricing/save-sprice',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        sku: sku,
                        sprice: newSprice
                    },
                    success: function() {
                        if (Array.isArray(fullDataset)) {
                            fullDataset.forEach(function(r) {
                                if (!r || r.is_parent_summary) return;
                                if (String(r.sku || '').trim().toUpperCase() === String(sku).trim().toUpperCase()) {
                                    r.temu_sprice = +newSprice.toFixed(2);
                                    r.temu_push_status = null;
                                }
                            });
                        }
                        showToast('Temu SPRICE saved', 'success');
                    },
                    error: function() {
                        showToast('Failed to save Temu SPRICE', 'error');
                    }
                });
                return;
            }
        });

        // ==================== TABLE EVENT HANDLERS ====================
        
        // Search goes through applyFilters() so it stacks with Inventory / DIL / CVR / GPFT / NPFT / SKU-Parent view.
        // (table.setFilter() here used to REPLACE every other active filter.)
        let piSearchTimer = null;
        $('#sku-search, #parent-search').on('input keyup', function() {
            clearTimeout(piSearchTimer);
            piSearchTimer = setTimeout(applyFilters, 250);
        });

        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            navigator.clipboard.writeText(sku).then(() => {
                showToast(`Copied: ${sku}`, 'success');
            });
        });

        // ==================== SPRICE EDITING ====================
        
        // Helper: same color logic as modal table for SGPFT%, SPFT%, SROI%
        function getSgpftSpftColor(pct) {
            if (window.MetricPctColors) return MetricPctColors.gpftColor(pct) || '#dc3545';
            return '#dc3545';
        }
        function getSgroiColor(pct) {
            // SGROI → GROI schema
            if (window.MetricPctColors) return MetricPctColors.groiColor(pct) || '#dc3545';
            return '#dc3545';
        }
        function getSroiColor(pct) {
            // SNROI → NROI schema
            if (window.MetricPctColors) return MetricPctColors.nroiColor(pct) || '#dc3545';
            return '#dc3545';
        }
        /** Dil%: Red <25%, Green 25–50%, Pink 50%+ */
        function getDilPercentColor(value) {
            const v = parseFloat(value) || 0;
            if (v < 25) return '#a00211';
            if (v < 50) return '#28a745';
            return '#e83e8c';
        }

        function styleForCellColor(c) {
            if (window.MetricPctColors && typeof MetricPctColors.styleForCellColor === 'function') {
                return MetricPctColors.styleForCellColor(c);
            }
            if (!c) return 'font-weight:600;';
            if (c === '#ffc107') return 'color:#000;background-color:#ffc107;font-weight:700;padding:1px 5px;border-radius:3px;';
            return 'color:' + c + ';font-weight:600;';
        }
        // GPFT / NPFT via MetricPctColors
        function styleForGpftValue(value) {
            if (window.MetricPctColors) return MetricPctColors.gpftStyle(value) || '';
            return styleForCellColor('#dc3545');
        }
        function styleForNpftValue(value) {
            if (window.MetricPctColors) return MetricPctColors.npftStyle(value) || '';
            return styleForCellColor('#dc3545');
        }
        function applyCellColor($el, c) {
            if (c === '#ffc107') { $el.css({ backgroundColor: '#ffc107', color: '#000', fontWeight: 700, padding: '1px 5px', borderRadius: '3px' }); }
            else { $el.css({ backgroundColor: '', color: c || '#6c757d', padding: '', borderRadius: '' }); }
        }

        /** Red triangle when SPRICE > LMP (OV L30 modal). */
        function updateOvl30SpriceLmpAlert($row) {
            if (!$row || !$row.length) return;
            const $wrap = $row.find('.ovl30-sprice-wrap');
            if (!$wrap.length) return;
            const $input = $row.find('.editable-sprice');
            const sprice = $input.length
                ? (parseFloat(String($input.val() || '').replace(/[$,\s]/g, '')) || 0)
                : 0;
            const lmp = parseFloat($row.attr('data-lmp')) || 0;
            $wrap.find('.ovl30-sprice-lmp-alert').remove();
            if (sprice > 0 && lmp > 0 && sprice > lmp) {
                $wrap.append(
                    '<i class="fas fa-exclamation-triangle ovl30-sprice-lmp-alert" title="SPRICE $'
                    + sprice.toFixed(2) + ' > LMP $' + lmp.toFixed(2) + '"></i>'
                );
            }
        }

        // Real-time calculation when SPRICE changes (OVL30 modal – same formula as main table)
        $(document).on('input', '.editable-sprice', function() {
            const input = $(this);
            const row = input.closest('tr');
            const sprice = parseFloat(input.val()) || 0;
            const lp = parseFloat(row.attr('data-lp')) || 0;
            const ad = parseFloat(row.attr('data-ad')) || 0;
            const mpForMargin = String(row.attr('data-marketplace') || '').toLowerCase();
            const isPpEdit = (mpForMargin === 'ppower' || mpForMargin === 'purchasingpower' || mpForMargin === 'purchase');
            const isTdEdit = (mpForMargin === 'topdawg');
            const isSheinEdit = (mpForMargin === 'shein');
            const isFaireEdit = (mpForMargin === 'faire');
            const isSb2bEdit = (mpForMargin === 'sb2b' || mpForMargin === 'shopifyb2b' || mpForMargin === 'shopify_b2b');
            const isTiktok2Edit = (mpForMargin === 'tiktok2' || mpForMargin === 'tiktok 2');
            // TikTok 2: Amazon-style (ship + Ads) — not in no-ads list
            const isNoAdsEdit = (mpForMargin === 'doba' || isPpEdit || isTdEdit || isSheinEdit || isFaireEdit);
            // TopDawg/Faire/SB2B: ship excluded (PPower keeps Ship BB, same as /purchasing-power-pricing)
            const ship = (isTdEdit || isFaireEdit || isSb2bEdit) ? 0 : (parseFloat(row.attr('data-ship')) || 0);
            const tacosCh = isNoAdsEdit ? 0 : (parseFloat(row.attr('data-tacos-ch')) || 0);
            const marginAttr = row.attr('data-margin');
            const margin = (marginAttr !== null && marginAttr !== undefined && marginAttr !== '')
                ? parseFloat(marginAttr)
                : (['ebay', 'ebay1', 'ebayone', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree', 'temu', 'temu2', 'temutwo'].includes(mpForMargin)
                    ? marketplaceTakeHome(mpForMargin)
                    : (mpForMargin === 'doba' ? 0.95
                        : ((mpForMargin === 'reverb') ? 0.85
                            : (isPpEdit ? 0.65 : (isTdEdit ? 0 : 0.80)))));
            const l30 = parseFloat(row.attr('data-l30')) || 0;
            
            const $sgpftSpan = row.find('.calculated-sgpft');
            const $spftSpan = row.find('.calculated-spft');
            const $roiSpan = row.find('.calculated-sroi');
            const $snroiSpan = row.find('.calculated-snroi');

            updateOvl30SpriceLmpAlert(row);
            
            if (sprice > 0) {
                const mpLower = String(row.attr('data-marketplace') || '').toLowerCase();
                const isTemuMp = (mpLower === 'temu' || mpLower === 'temu2');
                const isTemu2Mp = (mpLower === 'temu2');
                const isNoAdsMp = (mpLower === 'doba' || isPpEdit || isTdEdit || isSheinEdit || isFaireEdit);
                const calcSp = isTemuMp ? (sprice <= 26.99 ? sprice + 2.99 : sprice) : sprice;
                const temuSug = isTemuMp ? temuSuggestedPercents(sprice, margin, lp, ship, tacosCh, isTemu2Mp) : null;
                const sgpft = isTemuMp
                    ? temuSug.sgpft
                    : ((calcSp * margin - ship - lp) / calcSp) * 100;
                // Doba/Shein: no ads; Amazon/eBay/TikTok/etc: SGPFT − channel Ads% (same as Ads column)
                const isChannelAdsMp = ovl30UsesChannelAdsForSpft(mpLower);
                const spft = isTemuMp ? temuSug.spft
                    : (isNoAdsMp ? sgpft
                    : ((isChannelAdsMp || isTemuMp) ? (sgpft - tacosCh) : (l30 == 0 ? sgpft : (sgpft - ad))));
                const sroi = isTemuMp
                    ? temuSug.sroi
                    : (lp > 0 ? ((calcSp * margin - lp - ship) / lp) * 100 : 0);
                const snroi = isTemuMp ? temuSug.snroi
                    : (lp > 0
                    ? (isNoAdsMp || isTemu2Mp
                        ? sroi
                        : (((calcSp * margin - lp - ship) - calcSp * (tacosCh / 100)) / lp) * 100)
                    : 0);
                
                applyCellColor($sgpftSpan, getSgpftSpftColor(sgpft));
                $sgpftSpan.text(Math.round(sgpft) + '%');
                applyCellColor($spftSpan, getSgpftSpftColor(spft));
                $spftSpan.text(Math.round(spft) + '%');
                applyCellColor($roiSpan, getSroiColor(sroi));
                $roiSpan.text(Math.round(sroi) + '%');
                applyCellColor($snroiSpan, getSroiColor(snroi));
                $snroiSpan.text(Math.round(snroi) + '%');
                row.find('.push-price-btn').prop('disabled', false).attr('title', 'Push price to ' + (row.attr('data-marketplace') || ''));
            } else {
                applyCellColor($sgpftSpan, '#6c757d');
                $sgpftSpan.text('-');
                applyCellColor($spftSpan, '#6c757d');
                $spftSpan.text('-');
                applyCellColor($roiSpan, '#6c757d');
                $roiSpan.text('-');
                applyCellColor($snroiSpan, '#6c757d');
                $snroiSpan.text('-');
                // Do not allow push when SPRICE is 0 / empty / null
                row.find('.push-price-btn').prop('disabled', true).attr('title', 'Enter a SPRICE greater than 0 to push');
            }
        });
        
        // STD PRC (Standard Price) — shared SP for all marketplaces; same store as /amazon-tabulator SP
        $(document).on('blur', '.editable-std-prc', function() {
            const input = $(this);
            const row = input.closest('tr');
            const sku = getModalPrimarySku() || row.attr('data-sku');
            if (!sku || String(sku).indexOf('PARENT') !== -1 || String(sku) === 'Not Listed') return;

            const raw = String(input.val() || '').trim();
            if (raw === '') return; // leave blank — do not clear on empty blur
            const std = parseFloat(raw);
            if (!isFinite(std) || std <= 0) {
                input.val('');
                return;
            }

            input.css('border-color', '#20c997');
            $.ajax({
                url: '/save-amazon-sprice',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    sku: sku,
                    sprice: std,
                    is_standard_price: 1,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    const saved = parseFloat(response.data || response.STANDARD_PRICE || std) || std;
                    setModalSharedStandardPrice(saved);
                    if (typeof applyStandardPriceToPriceIncreaseRows === 'function') {
                        applyStandardPriceToPriceIncreaseRows(sku, saved, response.applied_skus);
                    }
                    refreshModalStdPrcCells(saved);
                    syncModalToolbarSpInput(saved);
                    // Fill SPRICE inputs from STD (channel rules) — not STD-only
                    if (typeof applyStdPriceToModalSpriceInputs === 'function') {
                        applyStdPriceToModalSpriceInputs(saved, { silent: true });
                    } else {
                        const n = Array.isArray(response.applied_skus) ? response.applied_skus.length : 1;
                        showToast(n > 1
                            ? ('STD PRC saved for all marketplaces (' + n + ' linked SKUs)')
                            : 'STD PRC saved for all marketplaces', 'success');
                    }
                    const $wrap = row.find('.ovl30-std-prc-wrap');
                    $wrap.find('.editable-std-prc').css('border-color', '#28a745');
                    setTimeout(function() {
                        $wrap.find('.editable-std-prc').css('border-color', '');
                    }, 800);
                },
                error: function() {
                    input.css('border-color', '#dc3545');
                    showToast('Failed to save STD PRC', 'error');
                }
            });
        });
        $(document).on('keydown', '.editable-std-prc', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $(this).blur();
            }
        });

        /** Parse toolbar +$ SPRICE bump (0 when empty). */
        function readModalSpriceBumpAmount() {
            const raw = $('#modal-sprice-bump-input').val();
            if (raw === '' || raw == null) return 0;
            const bump = parseFloat(String(raw).replace(/[$,\s]/g, '').replace(',', '.'));
            return isFinite(bump) ? bump : 0;
        }

        /** Parse toolbar STD PRC (>0) or null. */
        function readModalStdPrcAmount() {
            const raw = String($('#modal-std-sp-input').val() || '').trim();
            if (raw === '') return null;
            const std = parseFloat(raw.replace(/[$,\s]/g, '').replace(',', '.'));
            return (isFinite(std) && std > 0) ? std : null;
        }

        /**
         * When both STD PRC and +$ SPRICE have values: SPRICE base = STD + bump.
         * Returns { std, bump, applyBase } or null if STD missing.
         */
        function getModalStdPlusBumpCombo() {
            const std = readModalStdPrcAmount();
            if (!(std > 0)) return null;
            // The +$ SPRICE box is never added to STD PRC
            const bump = 0;
            const applyBase = Math.max(0.01, +std.toFixed(2));
            return { std: std, bump: bump, applyBase: applyBase };
        }

        // Toolbar STD PRC — save STANDARD_PRICE + apply into SPRICE inputs
        // When +$ SPRICE also filled: save STD as-is, apply SPRICE = STD + bump (both work together)
        function saveAndApplyModalToolbarStdPrc(opts) {
            opts = opts || {};
            const fromButton = !!opts.fromButton;
            const $input = $('#modal-std-sp-input');
            const $btn = $('#modal-apply-std-prc-btn');
            const sku = getModalPrimarySku();
            if (!sku || String(sku).indexOf('PARENT') !== -1) {
                if (fromButton) showToast('Open a SKU first', 'error');
                return;
            }

            const combo = getModalStdPlusBumpCombo();
            if (!combo) {
                if (fromButton) {
                    showToast('Enter STD PRC greater than 0', 'error');
                    $input.focus();
                }
                return;
            }
            const std = combo.std;
            const applyBase = combo.applyBase;
            const bump = combo.bump;

            const origBtnHtml = $btn.length ? $btn.html() : '';
            if (fromButton && $btn.length) {
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            }
            $input.css('border-color', '#20c997');

            $.ajax({
                url: '/save-amazon-sprice',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    sku: sku,
                    sprice: std,
                    is_standard_price: 1,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    const saved = parseFloat(response.data || response.STANDARD_PRICE || std) || std;
                    setModalSharedStandardPrice(saved);
                    if (typeof applyStandardPriceToPriceIncreaseRows === 'function') {
                        applyStandardPriceToPriceIncreaseRows(sku, saved, response.applied_skus);
                    }
                    refreshModalStdPrcCells(saved);
                    syncModalToolbarSpInput(saved);
                    // SPRICE = saved STD + bump when both inputs have values
                    const spriceBase = Math.max(0.01, +(saved + bump).toFixed(2));
                    if (typeof applyStdPriceToModalSpriceInputs === 'function') {
                        applyStdPriceToModalSpriceInputs(spriceBase, {
                            silent: true,
                            comboLabel: bump
                                ? ('STD $' + saved.toFixed(2) + ' + $' + bump.toFixed(2) + ' = $' + spriceBase.toFixed(2))
                                : null
                        });
                    } else {
                        showToast('STD PRC saved', 'success');
                    }
                    $input.css('border-color', '#28a745');
                    setTimeout(function() { $input.css('border-color', ''); }, 800);
                },
                error: function() {
                    $input.css('border-color', '#dc3545');
                    showToast('Failed to save STD PRC', 'error');
                },
                complete: function() {
                    if (fromButton && $btn.length) {
                        $btn.prop('disabled', false).html(origBtnHtml);
                    }
                }
            });
        }

        $(document).on('click', '#modal-apply-std-prc-btn', function(e) {
            e.preventDefault();
            saveAndApplyModalToolbarStdPrc({ fromButton: true });
        });
        $(document).on('blur', '#modal-std-sp-input', function(e) {
            // Skip if focus moved to the Apply check (click will apply once)
            const related = e && e.relatedTarget;
            if (related && (related.id === 'modal-apply-std-prc-btn' || $(related).closest('#modal-apply-std-prc-btn').length)) {
                return;
            }
            saveAndApplyModalToolbarStdPrc({ fromButton: false });
        });
        $(document).on('keydown', '#modal-std-sp-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveAndApplyModalToolbarStdPrc({ fromButton: true });
            }
        });

        // ==================== CPN $ / CPN % (per-channel only) ====================
        // $ column → dollar less. % column → percent less. Auto-save on type; toolbar = checked only.
        function parseModalDollarAmount(raw) {
            const s = String(raw == null ? '' : raw).trim();
            if (!s || /%/.test(s)) return null;
            const num = parseFloat(s.replace(/[$,\s]/g, '').replace(',', '.'));
            if (!isFinite(num) || num === 0) return null;
            return { type: 'dollar', value: Math.abs(num), label: '$' + Math.abs(num).toFixed(2) };
        }

        function parseModalPercentAmount(raw) {
            const s = String(raw == null ? '' : raw).trim();
            if (!s) return null;
            const num = parseFloat(s.replace(/[%$,\s]/g, '').replace(',', '.'));
            if (!isFinite(num) || num === 0) return null;
            return { type: 'percent', value: Math.abs(num), label: Math.abs(num) + '%' };
        }

        function parseModalPromotion(raw) {
            // Legacy helper for DSC / callers that still pass "1" or "10%"
            const s = String(raw == null ? '' : raw).trim();
            if (!s) return null;
            if (/%/.test(s)) return parseModalPercentAmount(s);
            return parseModalDollarAmount(s);
        }

        function applyPromotionToSpriceBase(base, promo) {
            if (!(base > 0) || !promo) return null;
            let next = promo.type === 'percent'
                ? base * (1 - (promo.value / 100))
                : base - promo.value;
            return Math.max(0.01, +Number(next).toFixed(2));
        }

        function mpKeyFromRow($tr) {
            return String(($tr && $tr.attr('data-marketplace')) || '').toLowerCase().replace(/\s+/g, '');
        }

        function collectCheckedPromoRows() {
            const $rows = [];
            const seen = {};
            if (modalSelectedChannels.size === 0) return $rows;
            $('#ovl30DetailsTableBody tr[data-marketplace]').each(function() {
                const $tr = $(this);
                if (!$tr.find('.editable-sprice').length) return;
                if (String($tr.attr('data-editable') || '') === '0') return;
                const mp = String($tr.attr('data-marketplace') || '');
                if (!modalSelectedChannels.has(mp)) return;
                const key = mp.toLowerCase().replace(/\s+/g, '');
                if (seen[key]) return;
                seen[key] = true;
                $rows.push($tr);
            });
            return $rows;
        }

        // DSC still targets all editable SPRICE rows (CPN uses checked-only)
        function collectModalPromoTargetRows() {
            const $rows = [];
            $('#ovl30DetailsTableBody tr[data-marketplace]').each(function() {
                const $tr = $(this);
                if (!$tr.find('.editable-sprice').length) return;
                if (String($tr.attr('data-editable') || '') === '0') return;
                const rowSku = String($tr.attr('data-sku') || '');
                if (!rowSku || rowSku === 'Not Listed') return;
                $rows.push($tr);
            });
            return $rows;
        }

        function discountFieldMeta(kind, mode) {
            // kind: 'cpn' ; mode: 'dollar' | 'percent'
            if (mode === 'percent') {
                return {
                    label: 'CPN %',
                    inputSel: '.editable-cpn-pct',
                    map: function() { return modalCpnPctByChannel; },
                    setMap: function(k, v) { modalCpnPctByChannel[k] = v; },
                    $btn: function() { return $('#modal-apply-cpn-pct-btn'); },
                    parse: parseModalPercentAmount,
                    err: 'Enter CPN % (e.g. 10)'
                };
            }
            return {
                label: 'CPN $',
                inputSel: '.editable-cpn-dollar',
                map: function() { return modalCpnDollarByChannel; },
                setMap: function(k, v) { modalCpnDollarByChannel[k] = v; },
                $btn: function() { return $('#modal-apply-cpn-dollar-btn'); },
                parse: parseModalDollarAmount,
                err: 'Enter CPN $ (e.g. 1)'
            };
        }

        function parseMoneyVal(raw) {
            const n = parseFloat(String(raw == null ? '' : raw).replace(/[$,\s]/g, '').replace(',', '.'));
            return (isFinite(n) && n > 0) ? n : 0;
        }

        function getRowSpriceNow($tr) {
            const $inp = $tr.find('.editable-sprice');
            if ($inp.length) {
                const v = parseMoneyVal($inp.val());
                if (v > 0) return v;
            }
            const text = parseMoneyVal($tr.find('.ovl30-sprice-cell').text());
            if (text > 0) return text;
            // Fall back to channel Price if SPRICE empty
            return parseMoneyVal($tr.attr('data-price'));
        }

        function discountAppliedAttr(kind, mode) {
            return 'data-' + kind + '-' + (mode === 'percent' ? 'pct' : 'dollar') + '-applied';
        }

        function getDiscountBase($tr, kind, mode) {
            let base = getRowSpriceNow($tr);
            const prev = parseFloat($tr.attr(discountAppliedAttr(kind, mode)) || 0) || 0;
            // Undo previous apply of THIS field so re-typing recalculates from pre-discount SPRICE
            if (mode === 'dollar' && prev > 0) {
                base = base + prev;
            } else if (mode === 'percent' && prev > 0 && prev < 100) {
                base = base / (1 - (prev / 100));
            }
            return +Number(base).toFixed(2);
        }

        function setRowSpriceUi($tr, newPrice) {
            const $inp = $tr.find('.editable-sprice');
            if ($inp.length) {
                $inp.val(newPrice.toFixed(2)).trigger('input');
                return;
            }
            // Non-editable display: still show updated SPRICE
            const $cell = $tr.find('.ovl30-sprice-cell');
            if ($cell.length) {
                $cell.html('<span class="ovl30-sprice-wrap">$' + newPrice.toFixed(2) + '</span>');
            }
        }

        function applyDiscountToRows($rows, raw, kind, mode, $btn, opts) {
            opts = opts || {};
            const meta = discountFieldMeta(kind, mode);
            const promo = meta.parse(raw);
            if (!promo) {
                if (!opts.silent) showToast(meta.err, 'error');
                return;
            }
            if (!$rows.length) {
                if (!opts.silent) showToast('Check the channel(s) to apply — e.g. only Temu', 'error');
                return;
            }
            const modeLabel = promo.type === 'percent'
                ? (promo.value + '% less on SPRICE')
                : ('$' + Math.abs(promo.value).toFixed(2) + ' less on SPRICE');
            const names = $rows.map(function($tr) { return $tr.attr('data-marketplace'); }).join(', ');
            // Confirm only for multi-channel toolbar apply
            if (!opts.skipConfirm && $rows.length > 1) {
                if (!confirm(
                    'Apply ' + meta.label + ' (' + modeLabel + ') to:\n' + names
                    + '\n\nOnly these channel(s) — not all marketplaces.'
                    + siblingsApplyLabel()
                )) return;
            }

            const $applyBtn = $btn && $btn.length ? $btn : meta.$btn();
            const origHtml = $applyBtn && $applyBtn.length ? $applyBtn.html() : '';
            if ($applyBtn && $applyBtn.length) $applyBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

            let doneCount = 0;
            let okCount = 0;
            let skipped = 0;
            let siblingsOk = 0;
            const withSiblings = isModalSiblingsApply();
            const displayVal = promo.type === 'percent'
                ? String(promo.value)
                : String(+Number(promo.value).toFixed(2));
            const appliedAttr = discountAppliedAttr(kind, mode);

            $rows.forEach(function($tr) {
                const mp = String($tr.attr('data-marketplace') || '');
                const key = mpKeyFromRow($tr);
                $tr.find(meta.inputSel).val(displayVal);
                meta.setMap(key, displayVal);

                const base = getDiscountBase($tr, kind, mode);
                const newPrice = applyPromotionToSpriceBase(base, promo);
                if (!(newPrice > 0) || !(base > 0)) {
                    skipped++;
                    doneCount++;
                    if (doneCount === $rows.length && $applyBtn && $applyBtn.length) {
                        $applyBtn.prop('disabled', false).html(origHtml);
                        if (!opts.silent) {
                            showToast(okCount ? (meta.label + ' applied to ' + okCount + ' channel(s)') : 'No SPRICE/Price to discount', okCount ? 'success' : 'error');
                        }
                    }
                    return;
                }

                // Update UI immediately so user sees SPRICE change even before AJAX finishes
                setRowSpriceUi($tr, newPrice);
                $tr.attr(appliedAttr, String(promo.value));

                // Siblings checked → same discounted SPRICE (CPN) saved on sibling SKUs too
                saveModalSpriceForRow($tr, newPrice, function(ok, res) {
                    if (ok) {
                        okCount++;
                        if (Array.isArray(ovl30ModalData)) {
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === mp) item.sprice = newPrice;
                            });
                        }
                        if (res && res.siblings_count) {
                            siblingsOk = Math.max(siblingsOk, parseInt(res.siblings_count, 10) || 0);
                        }
                    }
                    doneCount++;
                    if (doneCount === $rows.length) {
                        if ($applyBtn && $applyBtn.length) $applyBtn.prop('disabled', false).html(origHtml);
                        if (!opts.silent) {
                            showToast(
                                okCount
                                    ? (meta.label + ': ' + modeLabel + ' → $' + newPrice.toFixed(2)
                                        + ' on ' + names
                                        + (siblingsOk ? (' (+' + siblingsOk + ' siblings)') : '')
                                        + (skipped ? '; skipped ' + skipped : '')
                                        + '. Use Push to go live.')
                                    : 'Failed to save ' + meta.label,
                                okCount ? 'success' : 'error'
                            );
                        }
                    }
                }, {
                    applySiblings: withSiblings,
                    // Keep Temu promo from copying to Temu2 in THIS modal; siblings still get channel via API
                    skipPairSync: true
                });
            });
        }

        function applyModalCpnDollar() {
            const raw = String($('#modal-cpn-dollar-input').val() || $('#modal-cpn-dollar-header-input').val() || modalCpnDollarRaw || '').trim();
            modalCpnDollarRaw = raw;
            applyDiscountToRows(collectCheckedPromoRows(), raw, 'cpn', 'dollar', $('#modal-apply-cpn-dollar-btn'));
        }
        function applyModalCpnPct() {
            const raw = String($('#modal-cpn-pct-input').val() || $('#modal-cpn-pct-header-input').val() || modalCpnPctRaw || '').trim();
            modalCpnPctRaw = raw;
            applyDiscountToRows(collectCheckedPromoRows(), raw, 'cpn', 'percent', $('#modal-apply-cpn-pct-btn'));
        }

        // Row typing → auto-apply + save this channel (no click outside needed)
        function applyRowDiscountFromInput(el, kind, mode, opts) {
            opts = opts || {};
            const $el = $(el);
            const raw = String($el.val() || '').trim();
            if (!raw) return;
            const $tr = $el.closest('tr');
            if (!$tr.length || !$tr.attr('data-marketplace')) return;
            // Skip duplicate apply for same value
            const stamp = kind + '|' + mode + '|' + raw;
            if ($el.data('ovl30-last-apply') === stamp) return;
            $el.data('ovl30-last-apply', stamp);
            const $btn = discountFieldMeta(kind, mode).$btn();
            applyDiscountToRows([$tr], raw, kind, mode, $btn, {
                skipConfirm: true,
                silent: !!opts.silent
            });
        }

        function scheduleRowDiscountAutoSave(el, kind, mode) {
            const $el = $(el);
            $el.removeData('ovl30-last-apply');
            const key = mpKeyFromRow($el.closest('tr'));
            const raw = String($el.val() || '');
            if (kind === 'cpn' && mode === 'dollar' && key) modalCpnDollarByChannel[key] = raw;
            if (kind === 'cpn' && mode === 'percent' && key) modalCpnPctByChannel[key] = raw;

            const prevTimer = $el.data('ovl30-autosave-timer');
            if (prevTimer) clearTimeout(prevTimer);
            // Debounce: save ~350ms after user stops typing (no click / Enter needed)
            const timer = setTimeout(function() {
                $el.removeData('ovl30-autosave-timer');
                applyRowDiscountFromInput(el, kind, mode, { silent: true });
            }, 350);
            $el.data('ovl30-autosave-timer', timer);
        }

        $(document).on('input', '.editable-cpn-dollar', function() {
            scheduleRowDiscountAutoSave(this, 'cpn', 'dollar');
        });
        $(document).on('input', '.editable-cpn-pct', function() {
            scheduleRowDiscountAutoSave(this, 'cpn', 'percent');
        });

        function syncToolbarPair(a, b, setter) {
            const v = String($(a).val() || '');
            setter(v);
            if (document.activeElement !== $(b)[0]) $(b).val(v);
        }
        $(document).on('input', '#modal-cpn-dollar-input, #modal-cpn-dollar-header-input', function() {
            const other = this.id === 'modal-cpn-dollar-input' ? '#modal-cpn-dollar-header-input' : '#modal-cpn-dollar-input';
            syncToolbarPair(this, other, function(v) { modalCpnDollarRaw = v; });
        });
        $(document).on('input', '#modal-cpn-pct-input, #modal-cpn-pct-header-input', function() {
            const other = this.id === 'modal-cpn-pct-input' ? '#modal-cpn-pct-header-input' : '#modal-cpn-pct-input';
            syncToolbarPair(this, other, function(v) { modalCpnPctRaw = v; });
        });

        $(document).on('click', '#modal-apply-cpn-dollar-btn', function(e) { e.preventDefault(); applyModalCpnDollar(); });
        $(document).on('click', '#modal-apply-cpn-pct-btn', function(e) { e.preventDefault(); applyModalCpnPct(); });

        $(document).on('keydown', '.editable-cpn-dollar', function(e) {
            if (e.key !== 'Enter' && e.keyCode !== 13) return;
            e.preventDefault();
            e.stopPropagation();
            const t = $(this).data('ovl30-autosave-timer');
            if (t) clearTimeout(t);
            $(this).removeData('ovl30-autosave-timer');
            applyRowDiscountFromInput(this, 'cpn', 'dollar', { silent: false });
        });
        $(document).on('keydown', '.editable-cpn-pct', function(e) {
            if (e.key !== 'Enter' && e.keyCode !== 13) return;
            e.preventDefault();
            e.stopPropagation();
            const t = $(this).data('ovl30-autosave-timer');
            if (t) clearTimeout(t);
            $(this).removeData('ovl30-autosave-timer');
            applyRowDiscountFromInput(this, 'cpn', 'percent', { silent: false });
        });

        // Blur still applies if debounce hasn't fired yet
        $(document).on('blur', '.editable-cpn-dollar', function() {
            const t = $(this).data('ovl30-autosave-timer');
            if (t) clearTimeout(t);
            $(this).removeData('ovl30-autosave-timer');
            applyRowDiscountFromInput(this, 'cpn', 'dollar', { silent: true });
        });
        $(document).on('blur', '.editable-cpn-pct', function() {
            const t = $(this).data('ovl30-autosave-timer');
            if (t) clearTimeout(t);
            $(this).removeData('ovl30-autosave-timer');
            applyRowDiscountFromInput(this, 'cpn', 'percent', { silent: true });
        });

        $(document).on('keydown', '#modal-cpn-dollar-input, #modal-cpn-dollar-header-input', function(e) {
            if (e.key === 'Enter' || e.keyCode === 13) { e.preventDefault(); applyModalCpnDollar(); }
        });
        $(document).on('keydown', '#modal-cpn-pct-input, #modal-cpn-pct-header-input', function(e) {
            if (e.key === 'Enter' || e.keyCode === 13) { e.preventDefault(); applyModalCpnPct(); }
        });

        // ==================== DSC (dollar only — no %) ====================
        function parseModalDsc(raw) {
            const s = String(raw == null ? '' : raw).trim();
            if (!s) return null;
            if (/%/.test(s)) return null; // percent not allowed
            const num = parseFloat(s.replace(/[$,\s]/g, '').replace(',', '.'));
            if (!isFinite(num) || num === 0) return null;
            return { type: 'dollar', value: Math.abs(num), label: '$' + Math.abs(num).toFixed(2) };
        }

        function syncModalDscInputs(raw, exceptEl) {
            modalDscRaw = String(raw == null ? '' : raw);
            const $except = exceptEl ? $(exceptEl) : $();
            $('#modal-dsc-input, #modal-dsc-header-input, .editable-dsc').each(function() {
                if ($except.length && this === $except[0]) return;
                if ($(this).is(':focus') && !$except.length) return;
                $(this).val(modalDscRaw);
            });
        }

        function applyModalDscToAll() {
            const raw = String($('#modal-dsc-input').val() || modalDscRaw || '').trim();
            if (/%/.test(raw)) {
                showToast('DSC is dollar only — enter an amount like 1 or 5 (no %)', 'error');
                $('#modal-dsc-input').focus();
                return;
            }
            const promo = parseModalDsc(raw);
            if (!promo) {
                showToast('Enter a DSC dollar amount (e.g. 1 or 5)', 'error');
                $('#modal-dsc-input').focus();
                return;
            }
            syncModalDscInputs(raw);
            const $rows = collectModalPromoTargetRows();
            if (!$rows.length) {
                showToast('No editable SPRICE rows — check channels or enter SPRICE first', 'error');
                return;
            }
            const modeLabel = '$' + Math.abs(promo.value).toFixed(2) + ' less on each channel SPRICE';
            if (!confirm(
                'Apply DSC (' + modeLabel + ') to ' + $rows.length
                + ' channel(s)?\n\nEach marketplace keeps its own SPRICE, then the $ discount is applied'
                + ' (so results differ by channel).'
                + siblingsApplyLabel()
            )) return;

            const $btn = $('#modal-apply-dsc-btn');
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

            let doneCount = 0;
            let okCount = 0;
            let skipped = 0;
            let siblingsOk = 0;

            $rows.forEach(function($tr) {
                const mp = String($tr.attr('data-marketplace') || '');
                let base = parseFloat($tr.find('.editable-sprice').val());
                if (!(base > 0)) base = parseFloat($tr.attr('data-price')) || 0;
                const newPrice = applyPromotionToSpriceBase(base, promo);
                if (!(newPrice > 0) || !(base > 0)) {
                    skipped++;
                    doneCount++;
                    if (doneCount === $rows.length) {
                        $btn.prop('disabled', false).html(origHtml);
                        showToast(
                            okCount
                                ? ('DSC applied to ' + okCount + ' channel(s)'
                                    + (skipped ? ('; skipped ' + skipped) : '')
                                    + '. Use Push to go live.')
                                : 'No channel SPRICE to discount — set SPRICE first',
                            okCount ? 'success' : 'error'
                        );
                    }
                    return;
                }
                $tr.find('.editable-sprice').val(newPrice.toFixed(2)).trigger('input');
                saveModalSpriceForRow($tr, newPrice, function(ok, res) {
                    if (ok) {
                        okCount++;
                        if (res && res.siblings_count) {
                            siblingsOk = Math.max(siblingsOk, parseInt(res.siblings_count, 10) || 0);
                        }
                        if (Array.isArray(ovl30ModalData)) {
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === mp) {
                                    item.sprice = newPrice;
                                }
                            });
                        }
                    }
                    doneCount++;
                    if (doneCount === $rows.length) {
                        $btn.prop('disabled', false).html(origHtml);
                        showToast(
                            okCount
                                ? ('DSC: ' + modeLabel + ' on ' + okCount + ' channel(s)'
                                    + (siblingsOk ? (' (+' + siblingsOk + ' siblings)') : '')
                                    + (skipped ? ('; skipped ' + skipped) : '')
                                    + '. Use Push to go live.')
                                : 'Failed to apply DSC',
                            okCount ? 'success' : 'error'
                        );
                    }
                });
            });
        }

        $(document).on('input', '#modal-dsc-input, #modal-dsc-header-input, .editable-dsc', function() {
            syncModalDscInputs($(this).val(), this);
        });
        $(document).on('click', '#modal-apply-dsc-btn', function(e) {
            e.preventDefault();
            applyModalDscToAll();
        });
        $(document).on('keydown', '#modal-dsc-input, #modal-dsc-header-input, .editable-dsc', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                syncModalDscInputs($(this).val(), this);
                applyModalDscToAll();
            }
        });

        // Auto-save on blur
        $(document).on('blur', '.editable-sprice', function() {
            const input = $(this);
            // Paired Temu↔Temu2 / Ebay1↔2↔3 UI sync — skip re-POST (already saved on the source channel)
            if (input.attr('data-temu-synced')) {
                input.removeAttr('data-temu-synced');
                return;
            }
            if (input.attr('data-ebay-synced')) {
                input.removeAttr('data-ebay-synced');
                return;
            }
            const row = input.closest('tr');
            // Always use modal SKU (row data-sku can be "Not Listed" / channel listing SKU)
            const sku = getModalPrimarySku() || row.attr('data-sku');
            const marketplace = row.attr('data-marketplace');
            const sprice = parseFloat(input.val()) || 0;
            
            if (!sku || sprice === 0) return;
            
            const lp = parseFloat(row.attr('data-lp')) || 0;
            const mpLower = String(marketplace || '').toLowerCase();
            // TikTok 2 uses Amazon formula (ship + Ads) — not no-ads
            const isNoAdsBlur = (mpLower === 'doba' || mpLower === 'ppower' || mpLower === 'purchasingpower'
                || mpLower === 'purchase' || mpLower === 'topdawg' || mpLower === 'shein'
                || mpLower === 'faire' || mpLower === 'aliexpress');
            const ship = (mpLower === 'topdawg' || mpLower === 'faire'
                || mpLower === 'sb2b' || mpLower === 'shopifyb2b' || mpLower === 'shopify_b2b')
                ? 0 : (parseFloat(row.attr('data-ship')) || 0);
            const ad = parseFloat(row.attr('data-ad')) || 0;
            const tacosCh = isNoAdsBlur ? 0 : (parseFloat(row.attr('data-tacos-ch')) || 0);
            const marginAttrBlur = row.attr('data-margin');
            const margin = (marginAttrBlur !== null && marginAttrBlur !== undefined && marginAttrBlur !== '')
                ? parseFloat(marginAttrBlur)
                : ((mpLower === 'temu' || mpLower === 'temu2') ? marketplaceTakeHome(mpLower) : 0.80);
            const l30 = parseFloat(row.attr('data-l30')) || 0;
            const isTemuMp = (mpLower === 'temu' || mpLower === 'temu2');
            const calcSp = isTemuMp ? (sprice <= 26.99 ? sprice + 2.99 : sprice) : sprice;
            const temuSugBlur = isTemuMp ? temuSuggestedPercents(sprice, margin, lp, ship, tacosCh, mpLower === 'temu2') : null;
            const sgpft = sprice > 0
                ? (isTemuMp
                    ? temuSugBlur.sgpft
                    : ((calcSp * margin - ship - lp) / calcSp) * 100)
                : 0;
            const isChannelAdsMp = ovl30UsesChannelAdsForSpft(mpLower);
            const spft = isTemuMp ? temuSugBlur.spft
                : (isNoAdsBlur ? sgpft
                : ((isChannelAdsMp || isTemuMp) ? (sgpft - tacosCh) : (l30 == 0 ? sgpft : (sgpft - ad))));
            const sroi = isTemuMp
                ? temuSugBlur.sroi
                : (lp > 0 ? ((calcSp * margin - lp - ship) / lp) * 100 : 0);
            
            input.css('border-color', '#ff9c00');
            
            $.ajax({
                url: '/cvr-master-save-suggested-data',
                method: 'POST',
                data: {
                    sku: sku,
                    marketplace: marketplace,
                    sprice: sprice,
                    sgpft: sgpft,
                    spft: spft,
                    sroi: sroi,
                    amazon_margin: margin,
                    apply_siblings: siblingsApplyPayload(sprice),
                    _token: '{{ csrf_token() }}'
                },
                success: function(res) {
                    input.css('border-color', '#28a745');
                    setTimeout(() => input.css('border-color', ''), 1000);
                    if (isTemuMp) {
                        syncTemuPairedSpriceInModal(mpLower, sprice);
                    }
                    const isEbayMp = !!ebayChannelFamily(mpLower);
                    if (isEbayMp) {
                        syncEbayPairedSpriceInModal(mpLower, sprice);
                    }
                    const sibN = res && res.siblings_count ? res.siblings_count : 0;
                    let msg = 'Saved!';
                    if (isTemuMp) msg += ' (Temu + Temu2)';
                    if (isEbayMp) msg += ' (Ebay1 + Ebay2 + Ebay3)';
                    if (sibN) msg += ' (+' + sibN + ' siblings)';
                    showToast(msg, 'success');
                },
                error: function() {
                    input.css('border-color', '#dc3545');
                    showToast('Failed to save', 'error');
                }
            });
        });

        // ==================== DETAILS MODAL PRC MODE (Increase / Decrease / Same) ====================
        function roundModalRetailPrice(price) {
            if (!(price > 0)) return 0.01;
            if (price < 20.99) return +Number(price).toFixed(2);
            return +(Math.ceil(price) - 0.01).toFixed(2);
        }
        function roundModalRetailPrice49(price) {
            if (!(price > 0)) return 0.01;
            if (price < 20.99) return +Number(price).toFixed(2);
            return +(Math.ceil(price) - 0.51).toFixed(2);
        }
        function computeModalModePrice(basePrice, mode, inputValue, discountType) {
            let newPrice;
            if (mode === 'same') {
                newPrice = Math.max(0.01, inputValue);
            } else if (discountType === 'percentage') {
                const decimal = inputValue / 100;
                newPrice = mode === 'decrease' ? basePrice * (1 - decimal) : basePrice * (1 + decimal);
            } else {
                newPrice = mode === 'decrease'
                    ? Math.max(0.01, basePrice - inputValue)
                    : basePrice + inputValue;
            }
            newPrice = roundModalRetailPrice(newPrice);
            if (mode !== 'same' && newPrice.toFixed(2) === Number(basePrice).toFixed(2)) {
                newPrice = roundModalRetailPrice49(newPrice);
            }
            return Math.max(0.01, parseFloat(newPrice.toFixed(2)));
        }

        /**
         * Clear SPRICE on every editable marketplace row for the open SKU.
         * This SKU only — siblings never get 0 (same rule as Prc Mode → Clear SPRICE).
         */
        function clearAllMarketplaceSpriceInModal() {
            const sku = getModalPrimarySku();
            if (!sku || sku.toUpperCase() === 'NOT LISTED') {
                showToast('No SKU loaded in modal', 'error');
                return;
            }
            forgetSameSprice(sku); // Clear SPRICE also clears the box's own price
            const $rows = [];
            $('#ovl30DetailsTableBody tr').each(function() {
                const $tr = $(this);
                if (!$tr.find('.editable-sprice').length) return;
                // Only clear rows that currently have a SPRICE (or any editable listed row)
                const mp = String($tr.attr('data-marketplace') || '');
                if (!mp) return;
                $rows.push($tr);
            });
            if (!$rows.length) {
                showToast('No editable SPRICE rows to clear', 'warning');
                return;
            }
            if (!confirm(
                'Clear SPRICE on ALL ' + $rows.length + ' marketplace(s) for SKU: ' + sku + '?\n\n'
                + 'This SKU only — siblings are never cleared to 0.'
            )) return;

            const $btn = $('#modal-clear-all-sprice-btn');
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Clearing...');
            let doneCount = 0;
            let okCount = 0;

            $rows.forEach(function($tr) {
                const mp = String($tr.attr('data-marketplace') || '');
                $tr.find('.editable-sprice').val('').trigger('input');
                saveModalSpriceForRow($tr, 0, function(ok) {
                    if (ok) {
                        okCount++;
                        ovl30ModalData.forEach(function(item) {
                            if (String(item.marketplace || '') === mp) {
                                item.sprice = 0;
                                item.sgpft = 0;
                                item.sroi = 0;
                                item.spft = 0;
                            }
                        });
                    }
                    doneCount++;
                    if (doneCount === $rows.length) {
                        $btn.prop('disabled', false).html(origHtml);
                        showToast(
                            okCount
                                ? ('Cleared SPRICE on ' + okCount + '/' + $rows.length + ' marketplace(s)')
                                : 'Failed to clear SPRICE',
                            okCount ? 'success' : 'error'
                        );
                    }
                });
            });
        }

        $(document).on('click', '#modal-clear-all-sprice-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            clearAllMarketplaceSpriceInModal();
        });

        function saveModalSpriceForRow($row, sprice, done, opts) {
            opts = opts || {};
            const sku = opts.sku || getModalPrimarySku() || $row.attr('data-sku');
            const marketplace = $row.attr('data-marketplace');
            const lp = parseFloat($row.attr('data-lp')) || 0;
            const ad = parseFloat($row.attr('data-ad')) || 0;
            const mpLower = String(marketplace || '').toLowerCase();
            const isPpMp = (mpLower === 'ppower' || mpLower === 'purchasingpower' || mpLower === 'purchase');
            const isTdMp = (mpLower === 'topdawg');
            const isSheinMp = (mpLower === 'shein');
            const isFaireMp = (mpLower === 'faire');
            const isSb2bMp = (mpLower === 'sb2b' || mpLower === 'shopifyb2b' || mpLower === 'shopify_b2b');
            const isTiktok2Mp = (mpLower === 'tiktok2' || mpLower === 'tiktok 2');
            // TikTok 2 matches Amazon: include ship + Ads (L30==0 → skip Ads on SPFT)
            const isNoAdsMp = (mpLower === 'doba' || isPpMp || isTdMp || isSheinMp || isFaireMp);
            // TopDawg/Faire/SB2B: ship excluded (PPower keeps Ship BB; Shein uses product_master ship)
            const ship = (isTdMp || isFaireMp || isSb2bMp) ? 0 : (parseFloat($row.attr('data-ship')) || 0);
            const tacosCh = isNoAdsMp ? 0 : (parseFloat($row.attr('data-tacos-ch')) || 0);
            const marginAttrSave = $row.attr('data-margin');
            const margin = (marginAttrSave !== null && marginAttrSave !== undefined && marginAttrSave !== '')
                ? parseFloat(marginAttrSave)
                : (['ebay', 'ebay1', 'ebayone', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree', 'temu', 'temu2', 'temutwo'].includes(mpLower)
                    ? marketplaceTakeHome(mpLower)
                    : (mpLower === 'doba' ? 0.95
                        : ((mpLower === 'reverb') ? 0.85
                            : (isPpMp ? 0.65 : (isTdMp ? 0 : 0.80)))));
            const l30 = parseFloat($row.attr('data-l30')) || 0;
            const isTemuMp = (mpLower === 'temu' || mpLower === 'temu2');
            const calcSp = isTemuMp ? (sprice <= 26.99 ? sprice + 2.99 : sprice) : sprice;
            const temuSugSave = isTemuMp ? temuSuggestedPercents(sprice, margin, lp, ship, tacosCh, mpLower === 'temu2') : null;
            const sgpft = sprice > 0
                ? (isTemuMp
                    ? temuSugSave.sgpft
                    : ((calcSp * margin - ship - lp) / calcSp) * 100)
                : 0;
            const isChannelAdsMp = ovl30UsesChannelAdsForSpft(mpLower);
            const spft = isTemuMp ? temuSugSave.spft
                : (isNoAdsMp ? sgpft
                : ((isChannelAdsMp || isTemuMp) ? (sgpft - tacosCh) : (l30 == 0 ? sgpft : (sgpft - ad))));
            const sroi = isTemuMp
                ? temuSugSave.sroi
                : (lp > 0 ? ((calcSp * margin - lp - ship) / lp) * 100 : 0);

            if (!sku || !marketplace) {
                if (done) done(false);
                return;
            }

            const applySiblings = (opts.applySiblings !== undefined)
                ? (opts.applySiblings && sprice > 0 ? 1 : 0)
                : siblingsApplyPayload(sprice);

            $.ajax({
                url: '/cvr-master-save-suggested-data',
                method: 'POST',
                data: {
                    sku: sku,
                    marketplace: marketplace,
                    sprice: sprice,
                    sgpft: sgpft,
                    spft: spft,
                    sroi: sroi,
                    amazon_margin: margin,
                    apply_siblings: applySiblings,
                    siblings_add: applySiblings ? siblingsAddAmount() : 0, // siblings get SPRICE + this amount
                    skip_pair_sync: opts.skipPairSync ? 1 : 0,
                    _token: '{{ csrf_token() }}'
                },
                success: function(res) {
                    // Amazon's SPRICE is the one /lmp-overall shows: tell its open tabs
                    if (mpLower === 'amazon' && sprice > 0) announceSpriceSaved(sku, sprice);
                    // Promo/CPN applies set skipPairSync so Temu does not copy to Temu2 / all.
                    // Background saves (opts.sku) must not touch the modal once it shows another SKU.
                    if (!opts.skipPairSync && (!opts.sku || opts.sku === getModalPrimarySku())) {
                        if (isTemuMp) {
                            syncTemuPairedSpriceInModal(mpLower, sprice);
                        }
                        if (ebayChannelFamily(mpLower)) {
                            syncEbayPairedSpriceInModal(mpLower, sprice);
                        }
                    }
                    if (done) done(true, res);
                },
                error: function() { if (done) done(false); }
            });
        }

        $(document).on('click', '#modal-price-pct-dropdown a[data-mode]', function(e) {
            e.preventDefault();
            e.stopPropagation();
            setModalPricePctMode($(this).data('mode'));
        });

        $(document).on('change', '.ovl30-prc-row-cb', function() {
            const mp = String($(this).attr('data-marketplace') || '');
            if ($(this).is(':checked')) modalSelectedChannels.add(mp);
            else modalSelectedChannels.delete(mp);
            updateModalPrcSelectedCount();
        });

        // Header select-all: only visible rows (respects Type filter)
        $(document).on('change', '#ovl30-select-all-cb', function() {
            const on = $(this).is(':checked');
            $(this).prop('indeterminate', false);
            getVisibleModalRowCbs().each(function() {
                const mp = String($(this).attr('data-marketplace') || '');
                $(this).prop('checked', on);
                if (!mp) return;
                if (on) modalSelectedChannels.add(mp);
                else modalSelectedChannels.delete(mp);
            });
            updateModalPrcSelectedCount();
        });

        $(document).on('click', '#modal-select-all-channels-btn', function(e) {
            e.preventDefault();
            getVisibleModalRowCbs().each(function() {
                const mp = String($(this).attr('data-marketplace') || '');
                $(this).prop('checked', true);
                if (mp) modalSelectedChannels.add(mp);
            });
            updateModalPrcSelectedCount();
        });

        $(document).on('change', '#modal-group-select, #modal-group-select-bar', function() {
            syncModalGroupSelects($(this).val());
            applyModalGroupFilter({ selectChannels: true });
        });

        $(document).on('change', '#modal-discount-type-select', function() {
            $('#modal-discount-percentage-input').attr(
                'placeholder',
                $(this).val() === 'percentage' ? 'Enter percentage' : 'Enter value ($)'
            );
        });

        $('#ovl30DetailsModal').on('hide.bs.modal', function() {
            // User closed — stop in-flight load so it cannot re-show / flip back to "Loading..."
            ovl30ModalClosedByUser = true;
            ovl30BreakdownReqId++;
            if (ovl30BreakdownXhr && typeof ovl30BreakdownXhr.abort === 'function') {
                try { ovl30BreakdownXhr.abort(); } catch (e) { /* ignore */ }
                ovl30BreakdownXhr = null;
            }
            stopModalSkuPlay();
        });

        $('#ovl30DetailsModal').on('hidden.bs.modal', function() {
            exitModalPricePctMode(false);
            syncModalGroupSelects('');
            modalSkuPlayQueue = [];
            modalSkuPlayIndex = 0;
            updateModalSkuPlayUi();
            // After push-reload used to stack backdrops; clear any leftover black screen
            setTimeout(cleanupOrphanModalBackdrops, 50);
        });

        $(document).on('click', '#modal-apply-discount-btn', function() {
            if (!modalPrcModeActive) {
                showToast('Choose Decrease, Increase, Same Price, or Clear SPRICE from Prc Mode first', 'error');
                return;
            }
            // No checkbox selection needed: with nothing ticked, every editable channel row is used

            // Same Price: always include Doba + STD-rule channels (SB2B/TopDawg/Faire/Purchase)
            const $rows = modalSamePriceModeActive
                ? collectModalTargetRows({
                    alwaysIncludeDoba: true,
                    alwaysIncludeStdRuleChannels: true,
                    includeAllEditableWhenNoneSelected: true
                })
                : (function() {
                    const list = [];
                    const noneTicked = modalSelectedChannels.size === 0;
                    $('#ovl30DetailsTableBody tr').each(function() {
                        const $tr = $(this);
                        const mp = String($tr.attr('data-marketplace') || '');
                        if (!noneTicked && !modalSelectedChannels.has(mp)) return;
                        if (!$tr.find('.editable-sprice').length) return;
                        list.push($tr);
                    });
                    return list;
                })();
            if (!$rows.length) {
                showToast('No editable SPRICE rows selected', 'error');
                return;
            }

            // Clear SPRICE — no price input required (never clears siblings; Do NOT apply 0)
            if (modalClearSpriceModeActive) {
                if (isModalSiblingsApply()) {
                    showToast('Clear SPRICE applies to this SKU only (siblings never get 0)', 'info');
                }
                if (!confirm('Clear SPRICE for ' + $rows.length + ' channel(s) on this SKU only?')) return;
                const $btn = $(this);
                const origHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Clearing...');
                let doneCount = 0;
                let okCount = 0;
                $rows.forEach(function($tr) {
                    const mp = String($tr.attr('data-marketplace') || '');
                    const $input = $tr.find('.editable-sprice');
                    $input.val('').trigger('input');
                    // Force apply_siblings off via price=0 guard in saveModalSpriceForRow
                    saveModalSpriceForRow($tr, 0, function(ok) {
                        if (ok) {
                            okCount++;
                            // Keep in-memory modal data in sync
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === mp) {
                                    item.sprice = 0;
                                    item.sgpft = 0;
                                    item.sroi = 0;
                                    item.spft = 0;
                                }
                            });
                        }
                        doneCount++;
                        if (doneCount === $rows.length) {
                            $btn.prop('disabled', false).html(origHtml);
                            showToast(okCount
                                ? ('Cleared SPRICE on ' + okCount + ' channel(s)')
                                : 'Failed to clear SPRICE', okCount ? 'success' : 'error');
                        }
                    });
                });
                return;
            }

            const rawInput = $('#modal-discount-percentage-input').val();
            const inputValue = parseFloat(String(rawInput == null ? '' : rawInput).replace(/[$,\s]/g, '').replace(',', '.'));
            if (rawInput === '' || rawInput == null || isNaN(inputValue) || inputValue < 0) {
                showToast(modalSamePriceModeActive ? 'Please enter a price' : 'Please enter a valid value (% or $)', 'error');
                $('#modal-discount-percentage-input').focus();
                return;
            }
            const discountType = $('#modal-discount-type-select').val() || 'percentage';
            if (!modalSamePriceModeActive && discountType === 'percentage' && inputValue > 100) {
                showToast('Percentage cannot exceed 100', 'error');
                return;
            }

            const mode = modalSamePriceModeActive ? 'same' : (modalIncreaseModeActive ? 'increase' : 'decrease');
            const actionLabel = mode === 'same' ? 'Same Price' : (mode === 'increase' ? 'Increase' : 'Decrease');
            const withSiblings = isModalSiblingsApply();
            if (!confirm(
                actionLabel + ' SPRICE for ' + $rows.length + ' channel(s)' + siblingsApplyLabel()
                + (withSiblings ? '\n\nSibling SKUs (including INV 0) will get the same new SPRICE.' : '')
                + '?'
            )) return;

            const $btn = $(this);
            const origHtml = $btn.html();

            function runPrcModeApply() {
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying...');

                let doneCount = 0;
                let okCount = 0;
                let siblingsOk = 0;
                let skipped = 0;

                function finishIfDone() {
                    if (doneCount !== $rows.length) return;
                    $btn.prop('disabled', false).html(origHtml);
                    showToast(okCount
                        ? (actionLabel + ' applied to ' + okCount + ' channel(s)'
                            + (skipped ? ' (' + skipped + ' skipped)' : '')
                            + (siblingsOk ? (' (+' + siblingsOk + ' siblings, incl. INV 0)') : '')
                            + '. Use Push to go live.')
                        : (skipped === $rows.length
                            ? 'Selected channels have no Price'
                            : 'Failed to save SPRICE'),
                        okCount ? 'success' : 'error');
                    $('#modal-discount-percentage-input').val('');
                }

                $rows.forEach(function($tr) {
                    const mp = String($tr.attr('data-marketplace') || '');
                    const mpLower = mp.toLowerCase();
                    const basePrice = parseFloat($tr.attr('data-price')) || 0;
                    const $input = $tr.find('.editable-sprice');
                    if (mode !== 'same' && !(basePrice > 0)) {
                        skipped++;
                        doneCount++;
                        finishIfDone();
                        return;
                    }
                    let newPrice = computeModalModePrice(basePrice, mode, inputValue, discountType);
                    // Same-price apply: Doba −25%; TopDawg/Faire/SB2B = ×0.80−Ship; Purchase = ×1.15−Ship
                    if (mode === 'same') {
                        newPrice = adjustAppliedSpriceForChannel(inputValue, $tr);
                    }
                    const lp = parseFloat($tr.attr('data-lp')) || 0;
                    const ship = parseFloat($tr.attr('data-ship')) || 0;
                    const margin = parseFloat($tr.attr('data-margin')) || 0.80;
                    const isTemuMp = (String(mp).toLowerCase() === 'temu' || String(mp).toLowerCase() === 'temu2');
                    const temuSugApply = isTemuMp ? temuSuggestedPercents(newPrice, margin, lp, ship, 0, String(mp).toLowerCase() === 'temu2') : null;
                    const sgpft = newPrice > 0
                        ? (isTemuMp ? temuSugApply.sgpft : ((newPrice * margin - ship - lp) / newPrice) * 100)
                        : 0;
                    const sroi = isTemuMp
                        ? temuSugApply.sroi
                        : (lp > 0 ? ((newPrice * margin - lp - ship) / lp) * 100 : 0);
                    const metrics = { sgpft: sgpft, spft: isTemuMp ? temuSugApply.spft : sgpft, sroi: sroi, margin: margin };

                    $input.val(newPrice.toFixed(2)).trigger('input');
                    saveModalSpriceForRow($tr, newPrice, function(ok) {
                        if (ok) {
                            okCount++;
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === mp) item.sprice = newPrice;
                            });
                        }
                        if (ok && withSiblings && modalSiblingSkus.length) {
                            applySpriceToSiblingSkus(mp, newPrice, metrics, function(sibOk) {
                                siblingsOk = Math.max(siblingsOk, sibOk || 0);
                                doneCount++;
                                finishIfDone();
                            });
                        } else {
                            doneCount++;
                            finishIfDone();
                        }
                    }, { applySiblings: false });
                });
            }

            if (withSiblings) {
                refreshModalSiblingSkus(getModalPrimarySku());
                setTimeout(runPrcModeApply, 350);
            } else {
                runPrcModeApply();
            }
        });

        $(document).on('keydown', '#modal-discount-percentage-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#modal-apply-discount-btn').trigger('click');
            }
        });

        // ==================== BULK SPRICE ====================
        // From STD PRC: Doba ×0.75; TopDawg/Faire/SB2B = (STD×marketplace%)−Ship; Purchase/PPower = (STD×1.15)−Ship
        /** Doba prices are never pushed in bulk / automatically (saved only). */
        function isDobaNoPush(mp) {
            return String(mp || '').toLowerCase().replace(/[^a-z0-9]/g, '').indexOf('doba') === 0;
        }
        function isDobaChannel(mpLower) {
            return String(mpLower || '').toLowerCase().replace(/\s+/g, '') === 'doba';
        }
        function isBulkSprice25OffChannel(mpLower) {
            return isDobaChannel(mpLower);
        }
        function isBulkSpricePpowerChannel(mpLower) {
            const m = String(mpLower || '').toLowerCase().replace(/\s+/g, '');
            return m === 'ppower' || m === 'purchasingpower' || m === 'purchase' || m === 'purchasing';
        }
        function isBulkSpriceSb2bChannel(mpLower) {
            const m = String(mpLower || '').toLowerCase().replace(/\s+/g, '');
            return m === 'sb2b' || m === 'shopifyb2b' || m === 'shopify_b2b';
        }
        function isBulkSpriceTopDawgChannel(mpLower) {
            const m = String(mpLower || '').toLowerCase().replace(/\s+/g, '');
            return m === 'topdawg' || m === 'topdog';
        }
        function isBulkSpriceFaireChannel(mpLower) {
            return String(mpLower || '').toLowerCase().replace(/\s+/g, '') === 'faire';
        }
        /** TopDawg / Faire / SB2B: (STD × marketplace%) − Ship — same as getBreakdownData / PEF */
        function isBulkSprice20OffMinusShipChannel(mpLower) {
            return isBulkSpriceTopDawgChannel(mpLower)
                || isBulkSpriceFaireChannel(mpLower)
                || isBulkSpriceSb2bChannel(mpLower);
        }
        /** Shared product-master ship (fallback when row data-ship is 0) */
        function getModalSharedProductShip() {
            let ship = 0;
            if (!Array.isArray(ovl30ModalData)) return ship;
            for (let i = 0; i < ovl30ModalData.length; i++) {
                const n = parseFloat(ovl30ModalData[i].ship);
                if (!(isFinite(n) && n > 0)) continue;
                const mp = String(ovl30ModalData[i].marketplace || '').toLowerCase();
                if (mp === 'amazon') return n;
                if (!(ship > 0)) ship = n;
            }
            return ship;
        }
        function getModalRowShipForApply($tr) {
            let ship = parseFloat($tr && $tr.attr('data-ship'));
            if (isFinite(ship) && ship > 0) return ship;
            return getModalSharedProductShip();
        }
        /** Doba: always 25% less than the applied STD/base. */
        function sprice25OffFromBase(basePrice) {
            return Math.max(0.01, +(Number(basePrice) * 0.75).toFixed(2));
        }
        /** TopDawg / Faire / SB2B: (STD × marketplace%) − Ship */
        function spriceMarginTimesMinusShipFromBase(basePrice, rowShip, marginRate) {
            const ship = (isFinite(rowShip) && rowShip > 0) ? rowShip : 0;
            const rate = (isFinite(marginRate) && marginRate > 0) ? marginRate : 0.80;
            return Math.max(0.01, +((Number(basePrice) * rate) - ship).toFixed(2));
        }
        /** Purchase / PPower: (STD × 1.15) − Ship */
        function ppowerSpriceFromBase(basePrice, rowShip) {
            const ship = (isFinite(rowShip) && rowShip > 0) ? rowShip : 0;
            return Math.max(0.01, +((Number(basePrice) * 1.15) - ship).toFixed(2));
        }
        /**
         * Convert STD / apply base into the channel SPRICE.
         * TopDawg/Faire/SB2B = (STD×marketplace%)−Ship; Purchase = (STD×1.15)−Ship; Doba ×0.75.
         */
        function adjustAppliedSpriceForChannel(basePrice, $tr) {
            const mpLower = String(($tr && $tr.attr('data-marketplace')) || '').toLowerCase();
            const base = Math.max(0.01, +Number(basePrice).toFixed(2));
            const rowShip = getModalRowShipForApply($tr);
            if (isBulkSprice25OffChannel(mpLower)) {
                return sprice25OffFromBase(base);
            }
            if (isBulkSpricePpowerChannel(mpLower)) {
                return ppowerSpriceFromBase(base, rowShip);
            }
            if (isBulkSprice20OffMinusShipChannel(mpLower)) {
                const marginRate = parseFloat($tr.attr('data-margin'));
                return spriceMarginTimesMinusShipFromBase(base, rowShip, marginRate);
            }
            return base;
        }
        /** Find editable row for marketplace even if hidden / not checked. */
        function findModalEditableRowByMatcher(matcherFn) {
            let $found = $();
            $('#ovl30DetailsTableBody tr[data-marketplace]').each(function() {
                const $tr = $(this);
                if (!matcherFn($tr.attr('data-marketplace'))) return;
                // STD-rule / Doba rows may stay editable even when muted; only need SPRICE input
                if (!$tr.find('.editable-sprice').length) return;
                $found = $tr;
                return false;
            });
            return $found;
        }
        /** Find editable Doba row even if hidden / not checked (Doba always gets −25% on SP apply). */
        function findModalDobaEditableRow() {
            return findModalEditableRowByMatcher(isDobaChannel);
        }
        function findModalSb2bEditableRow() {
            return findModalEditableRowByMatcher(isBulkSpriceSb2bChannel);
        }
        function findModalTopDawgEditableRow() {
            return findModalEditableRowByMatcher(isBulkSpriceTopDawgChannel);
        }
        function findModalFaireEditableRow() {
            return findModalEditableRowByMatcher(isBulkSpriceFaireChannel);
        }
        function findModalPpowerEditableRow() {
            return findModalEditableRowByMatcher(isBulkSpricePpowerChannel);
        }

        /**
         * Toolbar SPRICE box = the Channels modal rules:
         *   B2C = X · B2B and C2C = 0.75 × X · High Shipping = X + Shipping Master Diff (Ship BB − Ship).
         */
        function chModalGroupOfKey(key) {
            if (CHPUSH_NOSHIP_KEYS.has(key)) return CHPUSH_NOSHIP_GROUP;
            if (CHPUSH_B2C_NOSHIP_KEYS.has(key)) return CHPUSH_B2C_NOSHIP_GROUP;
            const src = window.PI_CHANNELS_BY_TYPE || {};
            const overrides = CHPUSH_TYPE_OVERRIDES;
            const moves = { dropship: 'B2B', ds: 'B2B', sheets: 'C2C' };
            let found = null;
            Object.keys(src).forEach(function(t) {
                (src[t] || []).forEach(function(name) {
                    if (chpushKey(name) !== key) return;
                    const nk = String(name).toLowerCase().replace(/[^a-z0-9]/g, '');
                    found = overrides[nk] || moves[String(t).toLowerCase().trim()] || t;
                });
            });
            return found;
        }
        /** Channel logo (Channel Master) by channel key, or '' when the channel has none. */
        function chModalChannelLogo(marketplace) {
            const logos = window.PI_CHANNEL_LOGOS || {};
            const key = chpushKey(marketplace);
            let url = '';
            Object.keys(logos).forEach(function(name) { if (!url && chpushKey(name) === key) url = logos[name]; });
            return url;
        }
        /** Channel column of the SKU modal: small channel logo + name. */
        function chModalChannelCellHtml(marketplace) {
            const name = String(marketplace || '-');
            const logo = marketplace ? chModalChannelLogo(marketplace) : '';
            const esc = chpushEsc(name);
            if (!logo) return esc;
            return '<span class="ovl30-ch-wrap"><img src="' + chpushEsc(logo) + '" alt="" class="ovl30-ch-logo" onerror="this.style.display=\'none\'">' + esc + '</span>';
        }
        /** Type column of the SKU modal: the channel's group in the Channels modal, abbreviated. */
        function chModalTypeLabel(marketplace) {
            const group = chModalGroupOfKey(chpushKey(marketplace));
            if (!group) return '<span class="text-muted">-</span>';
            const g = String(group).toLowerCase().trim();
            let label = String(group);
            if (g === CHPUSH_NOSHIP_GROUP.toLowerCase()) label = 'B2B W/o';
            else if (g === CHPUSH_B2C_NOSHIP_GROUP.toLowerCase()) label = 'B2C W/o';
            else if (g === 'high shipping') label = 'Hs';
            // One colour per type
            const colors = {
                'b2c': 'background:#0d6efd;color:#fff;',          // blue
                'b2b': 'background:#198754;color:#fff;',          // green
                'b2b w/o': 'background:#20c997;color:#000;',      // teal
                'b2c w/o': 'background:#0dcaf0;color:#000;',      // cyan
                'c2c': 'background:#6f42c1;color:#fff;',          // purple
                'hs': 'background:#fd7e14;color:#000;'            // orange
            };
            const style = colors[label.toLowerCase()] || 'background:#6c757d;color:#fff;';
            return '<span class="badge" style="font-weight:600;' + style + '" title="' + chpushEsc(group) + '">'
                + chpushEsc(label) + '</span>';
        }
        function chBulkSpriceFor(base, $tr) {
            const x = Math.max(0.01, +Number(base).toFixed(2));
            const group = String(chModalGroupOfKey(chpushKey($tr && $tr.attr('data-marketplace'))) || '').toLowerCase().trim();
            if (group === CHPUSH_NOSHIP_GROUP.toLowerCase()) return chpushNoShipPrice(x);
            if (group === CHPUSH_B2C_NOSHIP_GROUP.toLowerCase()) return chpushB2cNoShipPrice(x);
            if (group === 'b2b' || group === 'c2c') return Math.max(0.01, +(x * 0.75).toFixed(2));
            if (group === 'high shipping') {
                const d = chpushShipDiff();
                return d != null ? Math.max(0.01, +(x + d).toFixed(2)) : x;
            }
            return x;
        }

        function applyModalBulkSprice() {
            const rawInput = $('#modal-bulk-sprice-input').val();
            const basePrice = parseFloat(String(rawInput == null ? '' : rawInput).replace(/[$,\s]/g, '').replace(',', '.'));
            if (rawInput === '' || rawInput == null || !isFinite(basePrice) || !(basePrice > 0)) {
                showToast('Please enter a SPRICE greater than 0', 'error');
                $('#modal-bulk-sprice-input').focus();
                return;
            }
            // No channel ticked → every editable channel
            const $rows = collectModalTargetRows({ includeAllEditableWhenNoneSelected: true });
            if (!$rows.length) {
                showToast('No editable SPRICE rows', 'error');
                return;
            }

            const hsDiff = chpushShipDiff();
            if (!confirm(
                'Apply SPRICE $' + basePrice.toFixed(2) + ' to ' + $rows.length + ' channel(s)?\n\n'
                + 'B2C = $' + basePrice.toFixed(2)
                + '\nB2B / C2C = $' + (basePrice * 0.75).toFixed(2) + ' (× 0.75)'
                + '\nB2C without ship = $' + chpushB2cNoShipPrice(basePrice).toFixed(2) + ' (SPRICE − Ship $' + chpushShipAmount().toFixed(2) + ')'
                + '\nB2B without ship = $' + chpushNoShipPrice(basePrice).toFixed(2) + ' (× 0.75 − Ship $' + chpushShipAmount().toFixed(2) + ')'
                + '\nHigh Shipping = $' + (hsDiff != null ? Math.max(0, basePrice + hsDiff).toFixed(2) + ' (+ Diff ' + hsDiff.toFixed(2) + ')' : basePrice.toFixed(2))
                + siblingsApplyLabel()
            )) return;

            bulkSpritePv.clear(); // the previewed values are being saved now — do not restore them
            const $btn = $('#modal-apply-bulk-sprice-btn');
            const origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

            let doneCount = 0;
            let okCount = 0;
            let siblingsOk = 0;
            $rows.forEach(function($tr) {
                const mp = String($tr.attr('data-marketplace') || '');
                const newPrice = chBulkSpriceFor(basePrice, $tr);
                $tr.find('.editable-sprice').val(newPrice.toFixed(2)).trigger('input');
                saveModalSpriceForRow($tr, newPrice, function(ok, res) {
                    if (ok) {
                        okCount++;
                        if (res && res.siblings_count) {
                            siblingsOk = Math.max(siblingsOk, parseInt(res.siblings_count, 10) || 0);
                        }
                        ovl30ModalData.forEach(function(item) {
                            if (String(item.marketplace || '') === mp) {
                                item.sprice = newPrice;
                            }
                        });
                    }
                    doneCount++;
                    if (doneCount === $rows.length) {
                        $btn.prop('disabled', false).html(origHtml);
                        showToast(
                            okCount
                                ? ('SPRICE applied to ' + okCount + ' channel(s)'
                                    + (siblingsOk ? (' (+' + siblingsOk + ' siblings)') : '')
                                    + '. B2B/C2C ×0.75, High Shipping + Diff. Use Push to go live.')
                                : 'Failed to save SPRICE',
                            okCount ? 'success' : 'error'
                        );
                    }
                });
            });
        }

        $(document).on('click', '#modal-apply-bulk-sprice-btn', function(e) {
            e.preventDefault();
            applyModalBulkSprice();
        });
        $(document).on('keydown', '#modal-bulk-sprice-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyModalBulkSprice();
            }
        });

        // Live preview: typing in a toolbar SPRICE box recalculates the target channels right away
        // (SGPFT / SROI / SNROI / SPFT columns) and shows the average NROI% / NPFT% next to the box.
        // Nothing is saved until the check button / Enter is used.
        function bulkSpriceMetricNum($tr, sel) {
            const v = parseFloat(String($tr.find(sel).first().text()).replace('%', ''));
            return isFinite(v) ? v : null;
        }
        /** Average GPFT / GROI / NPFT / NROI of the given modal rows, read from the table cells (what you see). */
        /** Amazon's modal row (its margin %, Ads %, LP and ship drive the readout), or an empty jQuery. */
        function spriceAmazonRow() {
            return $('#ovl30DetailsTableBody tr').filter(function() {
                return String($(this).attr('data-marketplace') || '').toLowerCase() === 'amazon';
            }).first();
        }
        /**
         * GPFT / GROI / NPFT / NROI exactly like the Amazon analytics page (amazon_tabulator S GPFT / SGROI / SNPFT / SNROI):
         *   GPFT = (P × 0.80 − Ship − LP) ÷ P         GROI = (P × 0.80 − Ship − LP) ÷ LP
         *   NPFT = GPFT − Ads%                         NROI = (P × margin − Ship − LP − P × Ads%) ÷ LP
         * P = the Amazon row's SPRICE (the preview has already put the typed price there), else the typed price.
         * LP / Ship = product master, Ads% = Amazon channel Ads%, margin = Amazon % (default 0.80).
         */
        function amazonSpriceMetrics(typedPrice) {
            const $a = spriceAmazonRow();
            if (!$a.length) return null;
            const lp = parseFloat($a.attr('data-lp')) || 0;
            const ship = parseFloat($a.attr('data-ship')) || 0;
            const ads = parseFloat($a.attr('data-tacos-ch')) || 0;
            const mAttr = parseFloat($a.attr('data-margin'));
            const margin = isFinite(mAttr) && mAttr > 0 ? mAttr : 0.80;
            let price = parseFloat(String($a.find('.editable-sprice').val() || '').replace(/[$,\s]/g, '')) || 0;
            if (!(price > 0)) price = parseFloat(typedPrice) || 0;
            if (!(price > 0) || !(lp > 0)) return null;
            const gross080 = price * 0.80 - ship - lp;
            const gpft = (gross080 / price) * 100;
            const groi = (gross080 / lp) * 100;
            const npft = gpft - ads;
            const nroi = ((price * margin - ship - lp - price * (ads / 100)) / lp) * 100;
            return { price: price, lp: lp, ship: ship, ads: ads, margin: margin, gpft: gpft, groi: groi, npft: npft, nroi: nroi };
        }
        function renderSpriceMetrics($out, rows, headNote, basePrice) {
            const am = amazonSpriceMetrics(parseFloat(basePrice) || 0);
            if (am) {
                const vals = [['GPFT', am.gpft, getSgpftSpftColor], ['GROI', am.groi, getSgroiColor],
                              ['NPFT', am.npft, getSgpftSpftColor], ['NROI', am.nroi, getSroiColor]];
                $out.html(vals.map(function(v) {
                    return '<span class="spm-chip"><span class="spm-lbl">' + v[0] + '</span><span style="'
                        + styleForCellColor(v[2](v[1])) + '">' + Math.round(v[1]) + '%</span></span>';
                }).join(''))
                    .attr('title', (headNote || '') + 'Amazon percentages on $' + am.price.toFixed(2)
                        + ' (same formulas as the Amazon analytics page): LP $' + am.lp.toFixed(2) + ', ship $' + am.ship.toFixed(2)
                        + ', Ads ' + am.ads.toFixed(2) + '%, margin ' + Math.round(am.margin * 100) + '%')
                    .css('display', 'inline-flex');
                return;
            }
            const defs = [
                { label: 'GPFT', sel: '.calculated-sgpft', color: getSgpftSpftColor },
                { label: 'GROI', sel: '.calculated-sroi', color: getSgroiColor },
                { label: 'NPFT', sel: '.calculated-spft', color: getSgpftSpftColor },
                { label: 'NROI', sel: '.calculated-snroi', color: getSroiColor }
            ];
            const sums = defs.map(function() { return { s: 0, c: 0 }; });
            const lines = [];
            rows.forEach(function($tr) {
                const parts = [];
                defs.forEach(function(d, i) {
                    const v = bulkSpriceMetricNum($tr, d.sel);
                    if (v !== null) { sums[i].s += v; sums[i].c++; }
                    parts.push(d.label + ' ' + (v !== null ? Math.round(v) + '%' : '-'));
                });
                lines.push(String($tr.attr('data-marketplace') || '') + ': $' + (parseFloat($tr.find('.editable-sprice').val()) || 0).toFixed(2)
                    + ' → ' + parts.join(', '));
            });
            // One small bordered box per metric, inside the same SPRICE box (not loose text)
            const html = defs.map(function(d, i) {
                const val = sums[i].c
                    ? '<span style="' + styleForCellColor(d.color(sums[i].s / sums[i].c)) + '">' + Math.round(sums[i].s / sums[i].c) + '%</span>'
                    : '<span class="text-muted">-</span>';
                return '<span class="spm-chip"><span class="spm-lbl">' + d.label + '</span>' + val + '</span>';
            }).join('');
            $out.html(html)
                .attr('title', (headNote || '') + (rows.length > 1 ? 'Average of ' + rows.length + ' channels\n' : '') + lines.join('\n'))
                .css('display', 'inline-flex');
        }
        function makeSpricePreview(cfg) {
            let rowsState = []; // [{ $tr, orig }]
            let timer = null;
            function restore(keepSet) {
                rowsState = rowsState.filter(function(p) {
                    if (keepSet && keepSet.indexOf(p.$tr[0]) !== -1) return true;
                    p.$tr.find('.editable-sprice').val(p.orig).trigger('input');
                    return false;
                });
            }
            function run() {
                const $out = $(cfg.out);
                const raw = $(cfg.input).val();
                const base = parseFloat(String(raw == null ? '' : raw).replace(/[$,\s]/g, '').replace(',', '.'));
                if (!isFinite(base) || !(base > 0)) {
                    restore(null);
                    if (cfg.summaryWhenEmpty) {
                        const $cur = collectModalTargetRows({ includeAllEditableWhenNoneSelected: true });
                        const fb = cfg.fallbackPrice ? (parseFloat(cfg.fallbackPrice()) || 0) : 0;
                        // With a fallback price the badges are ALWAYS visible (saved values; "-" when nothing is saved yet)
                        if (cfg.fallbackPrice || $cur.length || spriceAmazonRow().length) renderSpriceMetrics($out, $cur, 'Saved values\n', fb);
                        else $out.hide().empty();
                    } else {
                        $out.hide().empty();
                    }
                    return;
                }
                if (cfg.requireSelection && modalSelectedChannels.size === 0) {
                    restore(null);
                    $out.html('<span class="text-muted">select channels</span>').show();
                    return;
                }
                const rows = collectModalTargetRows(cfg.rowsOpts);
                restore(rows.map(function($tr) { return $tr[0]; }));
                rows.forEach(function($tr) {
                    const $inp = $tr.find('.editable-sprice');
                    if (!rowsState.some(function(p) { return p.$tr[0] === $tr[0]; })) {
                        rowsState.push({ $tr: $tr, orig: $inp.val() });
                    }
                    $inp.val((cfg.priceFn || adjustAppliedSpriceForChannel)(base, $tr).toFixed(2)).trigger('input');
                });
                renderSpriceMetrics($out, rows, 'Preview — saved automatically\n', base);
            }
            function schedule(ms) {
                clearTimeout(timer);
                timer = setTimeout(run, ms);
            }
            return {
                schedule: schedule,
                // The previewed values are being saved (or the modal closed): keep them, do not restore
                clear: function() { clearTimeout(timer); rowsState = []; },
                // Undo the preview (put the saved SPRICEs back) without touching the input box
                restore: function() { clearTimeout(timer); restore(null); },
                reset: function() {
                    clearTimeout(timer); rowsState = [];
                    $(cfg.input).val('');
                    $(cfg.out).hide().empty();
                },
                active: function() { return cfg.isActive ? !!cfg.isActive() : String($(cfg.input).val() || '') !== ''; }
            };
        }
        const bulkSpritePv = makeSpricePreview({
            input: '#modal-bulk-sprice-input', out: '#modal-bulk-sprice-metrics',
            requireSelection: false, summaryWhenEmpty: true, priceFn: chBulkSpriceFor,
            rowsOpts: { includeAllEditableWhenNoneSelected: true }
        });
        // "SPRICE $" box: same rules; every editable channel when none is ticked (same as its ✓ button)
        // True only while the user's own typed value is in the box (a value prefilled from the saved price is NOT a preview)
        let samePriceDirty = false;
        /** The saved price shown in the SPRICE $ box: Amazon's saved SPRICE, else any channel's. (Never STD PRC — separate data.) */
        function getSavedSameSprice() {
            const items = Array.isArray(ovl30ModalData) ? ovl30ModalData : [];
            for (let pass = 0; pass < 2; pass++) {
                for (let i = 0; i < items.length; i++) {
                    const isAmazon = String(items[i].marketplace || '').toLowerCase() === 'amazon';
                    if ((pass === 0) !== isAmazon) continue;
                    const n = parseFloat(items[i].sprice);
                    if (isFinite(n) && n > 0) return n;
                }
            }
            return 0;
        }
        // ---- The SPRICE $ box has its OWN data store (table price_increase_box_sprices, one row per SKU) ----
        // It is NOT read from the Amazon analytics page / any channel SPRICE: the price fed in the box is saved here
        // (on ✓ and on the auto-save) and is what the box shows after a refresh / reopen.
        // Only when a SKU has never had a box price is it seeded from the channels' saved SPRICE (Amazon's, else any).
        const sameSpriceBox = {}; // SKU (UPPER) -> { loaded: bool, price: number }
        function sameBoxKey(sku) { return String(sku || '').trim().toUpperCase(); }

        /** Fetch this SKU's own box price; the box is refilled as soon as it arrives. */
        function loadSameSpriceBox(sku) {
            const key = sameBoxKey(sku);
            if (!key || key === 'NOT LISTED') return;
            delete sameSpriceBox[key]; // always re-read (another tab / user may have changed it)
            $.ajax({ url: '/price-increase-box-sprice', method: 'GET', data: { sku: sku }, timeout: 15000 })
                .done(function(res) {
                    const p = res && res.sprice != null ? parseFloat(res.sprice) : 0;
                    sameSpriceBox[key] = { loaded: true, price: p > 0 ? p : 0 };
                })
                .fail(function() { sameSpriceBox[key] = { loaded: true, price: 0 }; }) // fall back to the seed, never block the box
                .always(function() {
                    if (sameBoxKey(getModalPrimarySku()) === key) syncSameSpriceBoxFromSaved();
                });
        }

        /** Save the price fed in the box as this SKU's own box price (sprice 0 / empty clears it). */
        function persistSameSpriceBox(sku, x) {
            const key = sameBoxKey(sku);
            if (!key || key === 'NOT LISTED') return;
            const p = parseFloat(x);
            sameSpriceBox[key] = { loaded: true, price: p > 0 ? +p.toFixed(2) : 0 }; // immediately, before the request returns
            piApplyBoxSpriceToData(sku, p > 0 ? p : null); // the table's SPRICE $ column follows
            $.ajax({
                url: '/price-increase-box-sprice', method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { sku: sku, sprice: p > 0 ? p.toFixed(2) : '' }
            }).fail(function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save the SPRICE $ box price';
                showToast(msg, 'error');
            });
        }
        function rememberSameSprice(sku, x) {
            if (parseFloat(x) > 0) persistSameSpriceBox(sku, x);
        }
        function forgetSameSprice(sku) { persistSameSpriceBox(sku, 0); }

        /** Put the box's own price in the SPRICE $ box (never over something the user is typing) and refresh the profit badges. */
        function syncSameSpriceBoxFromSaved() {
            const $same = $('#modal-sprice-same-input');
            if (!$same.length || $same.is(':focus') || samePriceDirty) { refreshSpriceSummarySoon(); return; }
            const own = sameSpriceBox[sameBoxKey(getModalPrimarySku())];
            // Own price not fetched yet: leave the box alone — loadSameSpriceBox() refills it as soon as it arrives
            if (!own || !own.loaded) { refreshSpriceSummarySoon(); return; }
            const v = own.price > 0 ? own.price : getSavedSameSprice(); // seed only when never fed
            $same.val(v > 0 ? v.toFixed(2) : '');
            refreshSpriceSummarySoon();
        }
        // ---- Live sync with /lmp-overall (SPRICE $ there = SPRICE $ here; both save the same stores) ----
        // A SPRICE saved here is announced to open /lmp-overall tabs; one saved there updates this table's SPRICE $ column at once.
        const spriceSyncChannel = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('invent-sprice-sync') : null;
        function announceSpriceSaved(sku, sprice) {
            try {
                if (spriceSyncChannel && sku && sprice > 0) {
                    spriceSyncChannel.postMessage({ type: 'sprice', sku: String(sku), sprice: +Number(sprice).toFixed(2), from: 'price-increase' });
                }
            } catch (e) { /* other tabs pick it up on their next refresh */ }
        }
        if (spriceSyncChannel) {
            spriceSyncChannel.onmessage = function(event) {
                const msg = event && event.data;
                if (!msg || msg.type !== 'sprice' || msg.from === 'price-increase') return;
                piApplyBoxSpriceToData(msg.sku, msg.sprice);
            };
        }
        const samePricePv = makeSpricePreview({
            input: '#modal-sprice-same-input', out: '#modal-same-sprice-metrics',
            requireSelection: false,
            summaryWhenEmpty: true,
            fallbackPrice: getSavedSameSprice,
            // Same column rules as the ✓ / auto-save (PPower & BestBuy = High Shipping = X + Diff, not the old STD "×1.15 − Ship"),
            // so the previewed boxes show exactly what gets saved. Doba stays −25%.
            priceFn: function(base, $tr) {
                const mpLower = String(($tr && $tr.attr('data-marketplace')) || '').toLowerCase();
                if (isBulkSprice25OffChannel(mpLower)) return sprice25OffFromBase(base);
                return chBulkSpriceFor(base, $tr);
            },
            isActive: function() { return samePriceDirty && String($('#modal-sprice-same-input').val() || '') !== ''; },
            rowsOpts: { alwaysIncludeDoba: true, alwaysIncludeStdRuleChannels: true, includeAllEditableWhenNoneSelected: true }
        });
        const spricePreviews = [bulkSpritePv, samePricePv];
        $(document).on('input', '#modal-bulk-sprice-input', function() { bulkSpritePv.schedule(120); });
        $(document).on('input', '#modal-sprice-same-input', function() { samePricePv.schedule(120); });
        // Re-run when the channel selection changes while a SPRICE is typed
        $(document).on('change', '.ovl30-prc-row-cb, #ovl30-select-all-cb', function() {
            spricePreviews.forEach(function(pv) { if (pv.active()) pv.schedule(150); });
        });
        $(document).on('click', '#modal-select-all-channels-btn', function() {
            spricePreviews.forEach(function(pv) { if (pv.active()) pv.schedule(150); });
        });
        // Closing the modal drops the unsaved preview
        $('#ovl30DetailsModal').on('hidden.bs.modal', function() {
            samePriceDirty = false;
            spricePreviews.forEach(function(pv) { pv.reset(); });
        });
        // Keep the GPFT / GROI / NPFT / NROI readout current: any SPRICE edit (ROI% / GPFT% targets, ✓ apply, manual)
        // and every table render refresh it.
        let spriceSummaryTimer = null;
        function refreshSpriceSummarySoon() {
            clearTimeout(spriceSummaryTimer);
            spriceSummaryTimer = setTimeout(function() {
                if (!$('#ovl30DetailsModal').hasClass('show')) return;
                // The user's typed price has its own live preview (it draws the badges itself)
                if (samePricePv.active()) return;
                // Otherwise the 4 profit badges ALWAYS show the saved SPRICE (Amazon's, else any channel's)
                const rows = collectModalTargetRows({ includeAllEditableWhenNoneSelected: true });
                renderSpriceMetrics($('#modal-same-sprice-metrics'), rows, 'Saved values\n', getSavedSameSprice());
            }, 200);
        }
        $(document).on('input', '#ovl30DetailsTableBody .editable-sprice', refreshSpriceSummarySoon);
        $(document).on('change', '.ovl30-prc-row-cb, #ovl30-select-all-cb', refreshSpriceSummarySoon);
        (function() {
            const tb = document.getElementById('ovl30DetailsTableBody');
            if (tb && window.MutationObserver) {
                new MutationObserver(refreshSpriceSummarySoon).observe(tb, { childList: true });
            }
        })();

        // ==================== +$ BUMP SPRICE (add fixed $ to current SPRICE) ====================
        // Adds the $ to the current SPRICE of the selected channels (STD PRC is NOT added)
        function applyModalSpriceBump() {
            const rawInput = $('#modal-sprice-bump-input').val();
            const bump = parseFloat(String(rawInput == null ? '' : rawInput).replace(/[$,\s]/g, '').replace(',', '.'));
            // 0 is allowed: SPRICE stays as it is, and with "Siblings" ticked every sibling SKU gets this SKU's SPRICE
            if (rawInput === '' || rawInput == null || !isFinite(bump)) {
                showToast('Enter a $ amount to add (0, 1, 2 …)', 'error');
                $('#modal-sprice-bump-input').focus();
                return;
            }

            // +$ only adds to each channel's current SPRICE — STD PRC is never added in here.
            const $rows = collectModalTargetRows({ includeAllEditableWhenNoneSelected: true });
            if (!$rows.length) {
                showToast('No editable SPRICE rows found', 'error');
                return;
            }

            const bumpLabel = (bump > 0 ? '+' : '') + '$' + Math.abs(bump).toFixed(2);
            const withSiblings = isModalSiblingsApply();

            function runBump() {
                if (!confirm(
                    'Increase SPRICE by ' + bumpLabel + ' on ' + $rows.length + ' selected channel(s)'
                    + siblingsApplyLabel()
                    + (withSiblings ? '\n\nSibling SKUs (including INV 0) will get the same new SPRICE.' : '')
                    + '?'
                )) return;

                const $btn = $('#modal-apply-sprice-bump-btn');
                const origHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

                let doneCount = 0;
                let okCount = 0;
                let skipped = 0;
                let siblingsOk = 0;

                function finishIfDone() {
                    if (doneCount !== $rows.length) return;
                    $btn.prop('disabled', false).html(origHtml);
                    showToast(
                        okCount
                            ? ('SPRICE ' + bumpLabel + ' applied to ' + okCount + ' channel(s)'
                                + (skipped ? ' (' + skipped + ' skipped)' : '')
                                + (siblingsOk ? (' (+' + siblingsOk + ' siblings, incl. INV 0)') : '')
                                + '. Use Push to go live.')
                            : (skipped === $rows.length
                                ? 'Selected channels have no SPRICE/Price to increase'
                                : 'Failed to save SPRICE'),
                        okCount ? 'success' : 'error'
                    );
                }

                $rows.forEach(function($tr) {
                    const mp = String($tr.attr('data-marketplace') || '');
                    const $input = $tr.find('.editable-sprice');
                    const currentSprice = parseFloat(String($input.val() || '').replace(/[$,\s]/g, '')) || 0;
                    const basePrice = parseFloat($tr.attr('data-price')) || 0;
                    // Prefer current SPRICE; fall back to live Price if SPRICE empty
                    const base = currentSprice > 0 ? currentSprice : basePrice;
                    if (!(base > 0)) {
                        skipped++;
                        doneCount++;
                        finishIfDone();
                        return;
                    }
                    const newPrice = Math.max(0.01, +(base + bump).toFixed(2));
                    const lp = parseFloat($tr.attr('data-lp')) || 0;
                    const ship = parseFloat($tr.attr('data-ship')) || 0;
                    const margin = parseFloat($tr.attr('data-margin')) || 0.80;
                    const isTemuMp = (String(mp).toLowerCase() === 'temu' || String(mp).toLowerCase() === 'temu2');
                    const temuSugApply = isTemuMp ? temuSuggestedPercents(newPrice, margin, lp, ship, 0, String(mp).toLowerCase() === 'temu2') : null;
                    const sgpft = newPrice > 0
                        ? (isTemuMp ? temuSugApply.sgpft : ((newPrice * margin - ship - lp) / newPrice) * 100)
                        : 0;
                    const sroi = isTemuMp
                        ? temuSugApply.sroi
                        : (lp > 0 ? ((newPrice * margin - lp - ship) / lp) * 100 : 0);
                    const metrics = { sgpft: sgpft, spft: isTemuMp ? temuSugApply.spft : sgpft, sroi: sroi, margin: margin };

                    $input.val(newPrice.toFixed(2)).trigger('input');
                    // Primary SKU only here; siblings (incl. INV 0) saved explicitly below
                    saveModalSpriceForRow($tr, newPrice, function(ok) {
                        if (ok) {
                            okCount++;
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === mp) item.sprice = newPrice;
                            });
                        }

                        // Explicitly apply same new SPRICE to every sibling (including INV 0)
                        if (ok && withSiblings && modalSiblingSkus.length) {
                            applySpriceToSiblingSkus(mp, newPrice, metrics, function(sibOk) {
                                siblingsOk = Math.max(siblingsOk, sibOk || 0);
                                doneCount++;
                                finishIfDone();
                            });
                        } else {
                            doneCount++;
                            finishIfDone();
                        }
                    }, { applySiblings: false });
                });
            }

            // Refresh sibling list from API first so INV 0 siblings are included
            if (withSiblings) {
                const sku = getModalPrimarySku();
                refreshModalSiblingSkus(sku);
                setTimeout(runBump, 350);
            } else {
                runBump();
            }
        }

        // The ✓ button is gone: the Siblings tick and the +$ amount are saved automatically (see saveSiblingsSettingsNow)
        $(document).on('keydown', '#modal-sprice-bump-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveSiblingsSettingsNow();
                $(this).blur();
            }
        });

        // ==================== SPRICE $ ✓ = Channels modal "Push All" ====================
        /**
         * The SPRICE $ ✓ does exactly what "Push All" in the Channels modal does: the typed price fills every channel box by
         * its column rule (B2C = X, B2B/C2C = 0.75 × X, B2B without ship = 0.75 × X − Ship, High Shipping = X + Diff), then
         * every channel is saved and pushed in a background job (tracked: failures retried hourly, e-mailed, red alert).
         * Doba keeps its own rule (−25%) and, like in Push All, is never pushed.
         */
        function applyModalSameSpriceFromBox() {
            let rawInput = $('#modal-sprice-same-input').val();
            let samePrice = parseFloat(String(rawInput == null ? '' : rawInput).replace(/[$,\s]/g, '').replace(',', '.'));
            // SPRICE and STD PRC are separate prices: this box never reads or writes STD PRC
            if (rawInput === '' || rawInput == null || !isFinite(samePrice) || !(samePrice > 0)) {
                showToast('Enter SPRICE $ greater than 0', 'error');
                $('#modal-sprice-same-input').focus();
                return;
            }
            const sku = String(getModalPrimarySku() || '');
            if (!sku || sku.toUpperCase() === 'NOT LISTED') {
                showToast('No SKU selected', 'error');
                return;
            }
            if ((chpushRunning[sku] || 0) > 0) {
                showToast('A push for ' + sku + ' is still running', 'error');
                return;
            }
            const basePrice = Math.max(0.01, +samePrice.toFixed(2));
            rememberSameSprice(sku, basePrice); // saved at once in the box's own table
            clearTimeout(sameAutoTimer); // the ✓ saves everything itself

            function runPushAll() {
                // Previewed values were never saved: put the saved SPRICEs back so the Channels boxes start from real data
                samePricePv.restore();
                bulkSpritePv.restore();

                // Fill every Channels box from the typed price (same rules as the Channels modal) — modal itself stays closed
                chpushSameBase = { sku: sku, x: basePrice, applied: false };
                renderChannelsPushModal();
                $('#chpush-body tr[data-channel]').each(function() {
                    if (chpushKey($(this).attr('data-channel')) === 'doba') {
                        $(this).find('.chpush-input').val(sprice25OffFromBase(basePrice).toFixed(2)); // Doba always −25%
                    }
                });

                // From here on: same job as the Push All button (minus its confirm dialog)
                const targets = chpushCollectTargets($('#chpush-body'));
                if (!targets.length) {
                    chpushSaveOnlyOrToast('No channels have a pushable suggested price (> 0)'); // e.g. Doba only → saved in the app
                    return;
                }
                // No confirm dialog: the ✓ itself is the confirmation.
                // Siblings ticked → the same click also saves this SPRICE on every sibling SKU and pushes it to their channels
                const sibSkus = isModalSiblingsApply() ? chpushSiblingSkusFor(sku) : [];
                chpushStartJob(targets, sibSkus.length
                    ? { siblingSkus: sibSkus, siblingPrices: chpushCollectAllPrices() }
                    : {});
            }

            // Refresh the sibling list first so INV 0 siblings are included when "apply to siblings" is on
            if (isModalSiblingsApply()) {
                refreshModalSiblingSkus(sku);
                setTimeout(runPushAll, 350);
            } else {
                runPushAll();
            }
        }

        $(document).on('click', '#modal-apply-sprice-same-btn', function(e) {
            e.preventDefault();
            applyModalSameSpriceFromBox();
        });
        $(document).on('keydown', '#modal-sprice-same-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyModalSameSpriceFromBox();
            }
        });

        // ==================== SPRICE $ column ✓ (table) = the modal's SPRICE $ ✓ ====================
        /**
         * The table's ✓ runs the SAME Push All as the modal's SPRICE $ ✓. That code works on the SKU modal's data, so the SKU
         * is loaded into the modal invisibly (no flash, no backdrop), the typed price is put in its SPRICE $ box, the ✓ is
         * pressed, and the modal is closed again as soon as the background push job has started.
         * Several ✓ clicks are queued and prepared one SKU at a time.
         */
        const piBoxPushQueue = [];
        let piBoxPushRunning = false;

        function piBoxSetBtnBusy(sku, busy) {
            $('.pi-box-input').filter(function() { return piBoxKey($(this).attr('data-sku')) === piBoxKey(sku); }).each(function() {
                const $btn = $(this).siblings('.pi-box-go');
                $btn.prop('disabled', !!busy).html(busy ? '<i class="fas fa-spinner fa-spin"></i>' : '<i class="fas fa-check"></i>');
            });
        }

        function piBoxSpricePushClick(row, input, btn) {
            const d = row.getData() || {};
            const sku = String(d.sku || '');
            const key = piBoxKey(sku);
            const price = parseFloat(String(input.value == null ? '' : input.value).replace(/[$,\s]/g, '').replace(',', '.'));
            if (!isFinite(price) || !(price > 0)) {
                showToast('Enter SPRICE $ greater than 0', 'error');
                input.focus();
                return;
            }
            if (!sku || sku.toUpperCase() === 'NOT LISTED') { showToast('No SKU selected', 'error'); return; }
            if (piBoxIsPushing(sku)) { showToast('A push for ' + sku + ' is still running', 'error'); return; }
            if ($('#ovl30DetailsModal').hasClass('show') && !$('#ovl30DetailsModal').hasClass('pi-stealth')) {
                showToast('Close the open SKU window first', 'error');
                return;
            }
            const base = Math.max(0.01, +price.toFixed(2));
            delete piBoxTyped[key];
            piBoxPushBusySkus[key] = true;
            piBoxSetBtnBusy(sku, true);
            piBoxPushQueue.push({ sku: sku, key: key, price: base, data: d });
            piBoxPushNext();
        }

        function piBoxPushNext() {
            if (piBoxPushRunning) return;
            const job = piBoxPushQueue.shift();
            if (!job) return;
            piBoxPushRunning = true;
            piBoxPushStage(job, function() {
                delete piBoxPushBusySkus[job.key];
                piBoxPushRunning = false;
                const still = (function() { try { return (chpushRunning[job.sku] || 0) > 0; } catch (e) { return false; } })();
                if (!still) piBoxSetBtnBusy(job.sku, false);
                if (typeof job.onStaged === 'function') { try { job.onStaged(still); } catch (e) { /* ignore */ } }
                piBoxPushNext();
            });
        }

        function piBoxPushStage(job, done) {
            const $m = $('#ovl30DetailsModal');
            const d = job.data || {};
            let finished = false;
            function finish() { if (finished) return; finished = true; done(); }
            function closeInvisibleModal() {
                if (!$m.hasClass('show')) { $m.removeClass('pi-stealth'); $('body').removeClass('pi-stealth-open'); finish(); return; }
                $m.one('hidden.bs.modal', finish);
                bootstrap.Modal.getOrCreateInstance($m[0]).hide();
                setTimeout(finish, 2500); // safety: never leave the queue stuck
            }

            // Load this SKU into the SKU modal, kept invisible
            $m.addClass('pi-stealth');
            $('body').addClass('pi-stealth-open');
            loadMarketplaceBreakdown(
                job.sku, d.image_path || '',
                parseInt(d.inventory ?? d.inv, 10) || 0,
                parseFloat(d.overall_l30) || 0,
                parseFloat(d.dil_percent) || 0
            );

            let tries = 0;
            (function waitLoaded() {
                const ready = piBoxKey(getModalPrimarySku()) === job.key
                    && $m.hasClass('show')
                    && $('#ovl30DetailsTableBody tr[data-marketplace]').length > 0;
                if (!ready) {
                    if (++tries > 100) { // ~20 s
                        showToast('Could not load ' + job.sku + ' — try again', 'error');
                        closeInvisibleModal();
                        return;
                    }
                    setTimeout(waitLoaded, 200);
                    return;
                }
                // /sales-loss-order passes its Siblings tick (the same per-SKU switch as this window's Siblings checkbox)
                if (typeof job.siblings === 'boolean') {
                    $('#modal-siblings-apply-cb').prop('checked', job.siblings);
                    if (job.siblings && job.siblingAdd !== undefined) $('#modal-sprice-bump-input').val(job.siblingAdd);
                    saveSiblingsSettingsNow();
                }
                // Same as typing the price in the modal's SPRICE $ box, then pressing its ✓
                $('#modal-sprice-same-input').val(job.price.toFixed(2));
                samePriceDirty = true; // never overwritten by the saved-price prefill that is still arriving
                applyModalSameSpriceFromBox();

                // The push job is tracked in the background: close the invisible modal once it has started
                let waited = 0;
                (function waitStarted() {
                    let running = false;
                    try { running = (chpushRunning[job.sku] || 0) > 0; } catch (e) { /* ignore */ }
                    if (running || waited >= 5000) { setTimeout(closeInvisibleModal, 400); return; }
                    waited += 200;
                    setTimeout(waitStarted, 200);
                })();
            })();
        }

        // The invisible SKU modal is a normal modal again once it is closed
        $('#ovl30DetailsModal').on('hidden.bs.modal', function() {
            $(this).removeClass('pi-stealth');
            $('body').removeClass('pi-stealth-open');
        });

        // ==================== Bridge for /volume-pricing (this page loaded in a hidden frame) ====================
        // /volume-pricing's SPRICE $ ✓ asks this page to run the SAME Push All as this table's SPRICE $ ✓ (same queue, same channel
        // rules, same tracked background job). Same-origin messages only.
        window.addEventListener('message', function(ev) {
            if (ev.origin !== window.location.origin) return;
            const m = ev.data;
            if (!m || m.type !== 'pi-box-push') return;
            const sku = String(m.sku || '');
            const key = piBoxKey(sku);
            const price = parseFloat(m.price);
            function reply(ok, message, staged) {
                try { ev.source.postMessage({ type: 'pi-box-push-result', sku: sku, ok: !!ok, staged: !!staged, message: message || '' }, ev.origin); } catch (e) { /* ignore */ }
            }
            if (!sku || sku.toUpperCase() === 'NOT LISTED' || !isFinite(price) || !(price > 0)) { reply(false, 'Enter SPRICE $ greater than 0'); return; }
            if (piBoxIsPushing(sku)) { reply(false, 'A push for ' + sku + ' is still running'); return; }
            piBoxPushBusySkus[key] = true;
            piBoxPushQueue.push({
                sku: sku, key: key, price: Math.max(0.01, +price.toFixed(2)), data: m.data || {},
                siblings: (typeof m.siblings === 'boolean') ? m.siblings : undefined,
                siblingAdd: (m.siblingAdd === undefined || m.siblingAdd === null) ? undefined : String(m.siblingAdd),
                onStaged: function(started) { reply(started, started ? 'Push started' : 'Could not start the push for ' + sku, true); }
            });
            piBoxPushNext();
        });
        try {
            if (window.parent && window.parent !== window) window.parent.postMessage({ type: 'pi-bridge-ready' }, window.location.origin);
        } catch (e) { /* ignore */ }

        // ==================== TARGET ROI% / GPFT% (same as /doba-tabulator) ====================
        // ROI:  sprice = (LP × (1 + ROI%/100) + Ship) / margin
        // GPFT: sprice = (LP + Ship) / (margin − GPFT%/100)

        function collectModalTargetRows(opts) {
            const alwaysIncludeDoba = !!(opts && opts.alwaysIncludeDoba);
            const alwaysIncludeStdRuleChannels = !!(opts && (opts.alwaysIncludeStdRuleChannels || opts.alwaysIncludeSb2bTopDawg));
            const includeAllEditableWhenNoneSelected = !!(opts && opts.includeAllEditableWhenNoneSelected);
            const $rows = [];
            const seen = {};
            const noneSelected = modalSelectedChannels.size === 0;
            if (noneSelected && !alwaysIncludeDoba && !alwaysIncludeStdRuleChannels && !includeAllEditableWhenNoneSelected) {
                return $rows;
            }
            // Include selected editable rows (or all editable when none selected + flag)
            $('#ovl30DetailsTableBody tr[data-marketplace]').each(function() {
                const $tr = $(this);
                if (!$tr.find('.editable-sprice').length) return;
                if (String($tr.attr('data-editable') || '') === '0') return;
                const mp = String($tr.attr('data-marketplace') || '');
                if (!noneSelected && !modalSelectedChannels.has(mp)) return;
                if (noneSelected && !includeAllEditableWhenNoneSelected) return;
                $rows.push($tr);
                seen[mp.toLowerCase().replace(/\s+/g, '')] = true;
            });
            // Doba always gets SP Apply at −25%, even if unchecked / in another group
            if (alwaysIncludeDoba && !seen.doba) {
                const $doba = findModalDobaEditableRow();
                if ($doba.length) $rows.push($doba);
            }
            // STD-rule channels always: SB2B / TopDawg / Faire / Purchase
            if (alwaysIncludeStdRuleChannels) {
                if (!seen.sb2b && !seen.shopifyb2b && !seen.shopify_b2b) {
                    const $sb2b = findModalSb2bEditableRow();
                    if ($sb2b.length) $rows.push($sb2b);
                }
                if (!seen.topdawg && !seen.topdog) {
                    const $td = findModalTopDawgEditableRow();
                    if ($td.length) $rows.push($td);
                }
                if (!seen.faire) {
                    const $faire = findModalFaireEditableRow();
                    if ($faire.length) $rows.push($faire);
                }
                if (!seen.ppower && !seen.purchasingpower && !seen.purchase && !seen.purchasing) {
                    const $pp = findModalPpowerEditableRow();
                    if ($pp.length) $rows.push($pp);
                }
            }
            return $rows;
        }

        /**
         * Push STD PRC into every editable SPRICE input (channel rules) and save.
         * Called after STD PRC is entered/saved so SPRICE fills without a separate Apply click.
         */
        function applyStdPriceToModalSpriceInputs(stdPrice, opts) {
            opts = opts || {};
            const basePrice = parseFloat(stdPrice);
            if (!isFinite(basePrice) || !(basePrice > 0)) return;
            const silent = opts.silent !== false; // default: no confirm dialog
            const skipConfirm = !!opts.skipConfirm;
            const comboLabel = opts.comboLabel || null;
            const $same = $('#modal-sprice-same-input');
            if ($same.length && !$same.is(':focus')) {
                $same.val(basePrice.toFixed(2));
            }
            const $rows = collectModalTargetRows({
                alwaysIncludeDoba: true,
                alwaysIncludeStdRuleChannels: true,
                includeAllEditableWhenNoneSelected: true
            });
            if (!$rows.length) return;
            samePricePv.clear();
            bulkSpritePv.clear();

            if (!silent && !skipConfirm && !confirm(
                (comboLabel
                    ? ('Apply ' + comboLabel + ' to ' + $rows.length + ' channel SPRICE?')
                    : ('Apply STD $' + basePrice.toFixed(2) + ' to ' + $rows.length + ' channel SPRICE?'))
                + '\nDoba −25%; TopDawg/Faire/SB2B = (STD×marketplace%)−Ship; Purchase = (STD×1.15)−Ship'
            )) return;

            let doneCount = 0;
            let okCount = 0;
            let siblingsOk = 0;
            const withSiblings = isModalSiblingsApply();
            $rows.forEach(function($tr) {
                const mp = String($tr.attr('data-marketplace') || '');
                const newPrice = adjustAppliedSpriceForChannel(basePrice, $tr);
                const $input = $tr.find('.editable-sprice');
                if (!$input.length) {
                    doneCount++;
                    return;
                }
                $input.val(newPrice.toFixed(2)).trigger('input');
                saveModalSpriceForRow($tr, newPrice, function(ok, res) {
                    if (ok) {
                        okCount++;
                        if (Array.isArray(ovl30ModalData)) {
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === mp) item.sprice = newPrice;
                            });
                        }
                        if (res && res.siblings_count) {
                            siblingsOk = Math.max(siblingsOk, parseInt(res.siblings_count, 10) || 0);
                        }
                    }
                    doneCount++;
                    if (doneCount === $rows.length && !silent) {
                        showToast(
                            okCount
                                ? ((comboLabel ? (comboLabel + ' → SPRICE') : 'STD → SPRICE')
                                    + ' applied on ' + okCount + ' channel(s)'
                                    + (siblingsOk ? (' (+' + siblingsOk + ' siblings)') : ''))
                                : 'Failed to apply STD to SPRICE',
                            okCount ? 'success' : 'error'
                        );
                    } else if (doneCount === $rows.length && silent && okCount) {
                        showToast(
                            (comboLabel
                                ? (comboLabel + ' → SPRICE on ' + okCount + ' channel(s)')
                                : ('STD PRC saved — SPRICE updated on ' + okCount + ' channel(s)'))
                            + (siblingsOk ? (' (+' + siblingsOk + ' siblings)') : ''),
                            'success'
                        );
                    }
                }, { applySiblings: withSiblings });
            });
        }

        function applyModalTargetBackSolve(computeFn, labelPrefix) {
            // No channel ticked → every editable channel
            const $rows = collectModalTargetRows({ includeAllEditableWhenNoneSelected: true });
            if (!$rows.length) {
                showToast('No editable SPRICE rows', 'error');
                return;
            }
            if (!confirm(labelPrefix + ' — set SPRICE on ' + $rows.length + ' channel(s)' + siblingsApplyLabel() + '?')) return;

            let doneCount = 0;
            let okCount = 0;
            let skipped = 0;
            let siblingsOk = 0;
            $rows.forEach(function($tr) {
                const lp = parseFloat($tr.attr('data-lp')) || 0;
                const ship = parseFloat($tr.attr('data-ship')) || 0;
                const mpLower = String($tr.attr('data-marketplace') || '').toLowerCase();
                let margin = parseFloat($tr.attr('data-margin'));
                if (!(margin > 0)) {
                    margin = ['ebay', 'ebay1', 'ebayone', 'ebay2', 'ebaytwo', 'ebay3', 'ebaythree', 'temu', 'temu2', 'temutwo'].includes(mpLower)
                        ? marketplaceTakeHome(mpLower)
                        : ((mpLower === 'doba') ? 0.95
                            : ((mpLower === 'reverb') ? 0.85 : 0.80));
                }
                const computed = computeFn({ lp: lp, ship: ship, margin: margin, marketplace: mpLower });
                if (!computed || !(computed.newPrice > 0)) {
                    skipped++;
                    doneCount++;
                    if (doneCount === $rows.length) {
                        showToast(
                            okCount
                                ? (labelPrefix + ' applied to ' + okCount + ' channel(s)'
                                    + (skipped ? ' (' + skipped + ' skipped)' : ''))
                                : (labelPrefix + ' — no rows could be solved (need LP & margin)'),
                            okCount ? 'success' : 'error'
                        );
                    }
                    return;
                }
                const newPrice = +Number(computed.newPrice).toFixed(2);
                const mp = String($tr.attr('data-marketplace') || '');
                $tr.find('.editable-sprice').val(newPrice.toFixed(2)).trigger('input');
                saveModalSpriceForRow($tr, newPrice, function(ok, res) {
                    if (ok) {
                        okCount++;
                        if (res && res.siblings_count) {
                            siblingsOk = Math.max(siblingsOk, parseInt(res.siblings_count, 10) || 0);
                        }
                        ovl30ModalData.forEach(function(item) {
                            if (String(item.marketplace || '') === mp) item.sprice = newPrice;
                        });
                    }
                    doneCount++;
                    if (doneCount === $rows.length) {
                        showToast(
                            okCount
                                ? (labelPrefix + ' applied to ' + okCount + ' channel(s)'
                                    + (skipped ? ' (' + skipped + ' skipped)' : '')
                                    + (siblingsOk ? (' (+' + siblingsOk + ' siblings)') : ''))
                                : 'Failed to save SPRICE',
                            okCount ? 'success' : 'error'
                        );
                    }
                });
            });
        }

        $(document).on('click', '#modal-apply-target-roi-btn', function() {
            const rawInput = $('#modal-target-roi-input').val();
            const targetRoiPct = parseFloat(String(rawInput == null ? '' : rawInput).replace(',', '.'));
            if (rawInput === '' || rawInput == null) {
                showToast('Please enter a Target ROI%', 'error');
                $('#modal-target-roi-input').focus();
                return;
            }
            if (!isFinite(targetRoiPct)) {
                showToast('Target ROI% must be a number', 'error');
                return;
            }
            applyModalTargetBackSolve(function(ctx) {
                if (!(ctx.lp > 0)) return null;
                // Temu/Temu2 SROI = (S Recovery × margin − ship − LP) / LP
                // → sprice = (LP × (1 + ROI%/100) + ship) / (0.88 × margin)
                const isTemuMp = ['temu', 'temu2', 'temutwo'].includes(String(ctx.marketplace || '').toLowerCase());
                const margin = ctx.margin;
                if (!(margin > 0)) return null;
                const denom = isTemuMp ? (TEMU_S_RECOVERY_RATE * margin) : margin;
                const candidate = (ctx.lp * (1 + targetRoiPct / 100) + ctx.ship) / denom;
                if (!isFinite(candidate) || candidate <= 0) return null;
                return { newPrice: candidate };
            }, 'Target ROI ' + targetRoiPct + '%');
        });

        $(document).on('click', '#modal-apply-target-gpft-btn', function() {
            const rawInput = $('#modal-target-gpft-input').val();
            const targetGpftPct = parseFloat(String(rawInput == null ? '' : rawInput).replace(',', '.'));
            if (rawInput === '' || rawInput == null) {
                showToast('Please enter a Target GPFT%', 'error');
                $('#modal-target-gpft-input').focus();
                return;
            }
            if (!isFinite(targetGpftPct)) {
                showToast('Target GPFT% must be a number', 'error');
                return;
            }
            applyModalTargetBackSolve(function(ctx) {
                if (!(ctx.lp > 0)) return null;
                // Temu/Temu2 SGPFT: (SPRICE × margin − ship − LP) / SPRICE — same as /temu-decrease
                const isTemuMp = ['temu', 'temu2', 'temutwo'].includes(String(ctx.marketplace || '').toLowerCase());
                const margin = ctx.margin;
                if (!(margin > 0)) return null;
                const denom = margin - targetGpftPct / 100;
                if (!(denom > 0)) return null;
                const candidate = (ctx.lp + ctx.ship) / denom;
                if (!isFinite(candidate) || candidate <= 0) return null;
                return { newPrice: candidate };
            }, 'Target GPFT ' + targetGpftPct + '%');
        });

        $(document).on('keydown', '#modal-target-roi-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#modal-apply-target-roi-btn').trigger('click');
            }
        });
        $(document).on('keydown', '#modal-target-gpft-input', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#modal-apply-target-gpft-btn').trigger('click');
            }
        });

        // ==================== PRICE PUSH ====================

        function parseOvl30PushPrice(raw) {
            if (raw === null || raw === undefined) return null;
            const s = String(raw).trim();
            if (s === '' || s.toLowerCase() === 'null' || s.toLowerCase() === 'undefined') return null;
            const price = parseFloat(s.replace(/[$,\s]/g, '').replace(',', '.'));
            if (!isFinite(price) || !(price > 0)) return null;
            return +price.toFixed(2);
        }

        function collectOvl30PushTargets(onlySelected) {
            const targets = [];
            const primarySku = getModalPrimarySku();
            $('#ovl30DetailsTableBody tr:visible').each(function() {
                const $tr = $(this);
                const $btn = $tr.find('.push-price-btn');
                if (!$btn.length || $btn.prop('disabled')) return;
                const mp = String($btn.data('marketplace') || $tr.attr('data-marketplace') || '');
                if (isDobaNoPush(mp)) return; // Doba: never pushed in bulk
                if (onlySelected && modalSelectedChannels.size > 0 && !modalSelectedChannels.has(mp)) return;
                const sku = primarySku || String($btn.attr('data-sku') || $tr.attr('data-sku') || '');
                const price = parseOvl30PushPrice($tr.find('.editable-sprice').val());
                if (price == null || !sku || !mp || sku.toUpperCase() === 'NOT LISTED') return;
                targets.push({ sku: sku, marketplace: mp, price: price, $btn: $btn, $tr: $tr });
            });
            return targets;
        }

        /** Bulk push never pushes Doba: save its SPRICE (when it differs from what is stored) so the price is not lost. */
        function saveDobaRowsNotPushed(onlySelected) {
            const sku = String(getModalPrimarySku() || '');
            if (!sku || sku.toUpperCase() === 'NOT LISTED') return;
            $('#ovl30DetailsTableBody tr:visible').each(function() {
                const $tr = $(this);
                const mp = String($tr.attr('data-marketplace') || '');
                if (!isDobaNoPush(mp) || !$tr.find('.editable-sprice').length) return;
                if (String($tr.attr('data-editable') || '') === '0') return;
                if (onlySelected && modalSelectedChannels.size > 0 && !modalSelectedChannels.has(mp)) return;
                const price = parseOvl30PushPrice($tr.find('.editable-sprice').val());
                if (price == null) return;
                const saved = (ovl30ModalData || []).find(function(it) { return String(it.marketplace || '') === mp; });
                if (saved && Math.abs((parseFloat(saved.sprice) || 0) - price) < 0.005) return; // already stored
                saveModalSpriceForRow($tr, price, function(ok) {
                    if (ok) {
                        (ovl30ModalData || []).forEach(function(it) { if (String(it.marketplace || '') === mp) it.sprice = price; });
                        showToast(mp + ' $' + price.toFixed(2) + ' saved in the app (not pushed)', 'success');
                    } else {
                        showToast('Could not save ' + mp + ' price in the app', 'error');
                    }
                }, { sku: sku });
            });
        }

        /**
         * The exact request body of one channel push (Temu base conversion, Doba self-pick, Temu ids, siblings …).
         * Returns { skip: 'why' } when it must not be pushed, else { payload, pushPrice }.
         */
        function ovl30BuildPushPayload(target) {
            const price = parseOvl30PushPrice(target && target.price);
            if (price == null) {
                return { skip: 'Skipped — price is 0 or empty' };
            }
            target.price = price;
            const mpLower = String(target.marketplace || '').toLowerCase();
            const mpKeyNoSpace = mpLower.replace(/\s+/g, '');
            // Temu / Temu2 / Temu3: push base = SPRICE × 0.88, − $2.99 when under $30
            let pushPrice = price;
            if (mpLower === 'temu' || mpLower === 'temu2' || mpKeyNoSpace === 'temu3') {
                const converted = temuPushBaseFromSprice(price);
                if (converted == null) {
                    return { skip: 'Skipped — ' + (mpLower === 'temu2' ? 'Temu2' : 'Temu') + ' SPRICE converts to invalid base' };
                }
                pushPrice = converted;
                target.price = converted;
            }
            const payload = {
                sku: target.sku,
                price: pushPrice,
                marketplace: target.marketplace,
                // Background jobs snapshot the siblings toggle when they start (target.applySiblings)
                apply_siblings: (target.applySiblings !== undefined)
                    ? (target.applySiblings && pushPrice > 0 ? 1 : 0)
                    : siblingsApplyPayload(pushPrice)
            };
            // Siblings pushed by the server get this price + the "+$ SPRICE" amount (Temu: base price differs, handled by explicit sibling pushes)
            if (payload.apply_siblings && !(mpLower === 'temu' || mpLower === 'temu2' || mpKeyNoSpace === 'temu3')) {
                payload.siblings_add = siblingsAddAmount();
            }
            // Doba: Self Pick = SPRICE − Ship (same as /doba-tabulator)
            if (mpLower === 'doba' && target.$tr && target.$tr.length) {
                const ship = parseFloat(target.$tr.attr('data-ship')) || 0;
                payload.self_pick_price = Math.max(0, +(price - ship).toFixed(2));
            }
            // Temu / Temu2: pass goods_id / sku_id when available
            if ((mpLower === 'temu' || mpLower === 'temu2') && target.$tr && target.$tr.length) {
                const goodsId = target.$tr.attr('data-goods-id') || (target.$btn && target.$btn.data('goods-id')) || '';
                const skuId = target.$tr.attr('data-sku-id') || (target.$btn && target.$btn.data('sku-id')) || '';
                if (goodsId) payload.goods_id = goodsId;
                if (skuId) payload.sku_id = skuId;
            }
            payload.channel = String(target.channel || target.marketplace || '');
            return { payload: payload, pushPrice: pushPrice };
        }

        /**
         * Push targets on the SERVER in the background (POST /price-push-background): the pushes keep running when this
         * page is refreshed or closed. This page only polls /price-push-status for the outcome.
         * hooks: onAccepted() once the server has taken the job (refreshing is safe from then on),
         *        onResult(index, result) for every target. Resolves with the results array (same order as targets).
         */
        function ovl30PushInBackground(sku, targets, hooks) {
            hooks = hooks || {};
            const dfd = $.Deferred();
            const results = new Array(targets.length);
            const items = [];
            let accepted = false;
            function accept() { if (!accepted) { accepted = true; if (hooks.onAccepted) hooks.onAccepted(); } }
            function finishItem(i, result) {
                results[i] = result;
                if (hooks.onResult) hooks.onResult(i, result);
            }
            targets.forEach(function(t, i) {
                const b = ovl30BuildPushPayload(t);
                if (b.skip) { finishItem(i, { ok: false, marketplace: t.marketplace, message: b.skip }); return; }
                items.push({ i: i, payload: b.payload, pushPrice: b.pushPrice });
            });
            if (!items.length) { accept(); dfd.resolve(results); return dfd.promise(); }

            const pending = items.slice();
            const startedAt = Date.now();
            function poll() {
                $.getJSON('/price-push-status', { sku: sku }).done(function(res) {
                    const rows = (res && res.rows) || {};
                    for (let k = pending.length - 1; k >= 0; k--) {
                        const it = pending[k];
                        const r = rows[String(it.payload.marketplace || '').toLowerCase().replace(/\s+/g, '')];
                        if (!r) continue;
                        if (r.status === 'pending' && /^Queued/i.test(String(r.error || ''))) continue; // still running
                        const t = targets[it.i];
                        pending.splice(k, 1);
                        if (r.status === 'pushed') {
                            if (t.$btn && t.$btn.length) {
                                t.$btn.html('<i class="fas fa-check"></i>').removeClass('btn-primary').addClass('btn-success').prop('disabled', true);
                            }
                            finishItem(it.i, {
                                ok: true, sku: t.sku, savedOnly: !!r.saved_only, marketplace: t.marketplace,
                                message: r.message || '', price: it.pushPrice, $tr: t.$tr, $btn: t.$btn
                            });
                        } else {
                            finishItem(it.i, { ok: false, marketplace: t.marketplace, message: r.error || r.message || 'Failed to push price' });
                        }
                    }
                }).always(function() {
                    if (!pending.length) { piPendingRefreshSoon(); dfd.resolve(results); return; }
                    if (Date.now() - startedAt > 45 * 60 * 1000) { // stop waiting; the server queue keeps going (one push at a time, in order)
                        pending.forEach(function(it) {
                            finishItem(it.i, { ok: false, marketplace: targets[it.i].marketplace, message: 'Still waiting in the server queue (pushes run one at a time, in order) — check Push Pending shortly' });
                        });
                        piPendingRefreshSoon();
                        dfd.resolve(results);
                        return;
                    }
                    setTimeout(poll, 1500);
                });
            }
            // The job is written to an outbox BEFORE it is sent and removed only once the server has it. A refresh, a closed
            // tab or a failed request therefore never loses a push: the page keeps retrying, and sends what is left on the next load.
            const body = { sku: sku, items: items.map(function(x) { return x.payload; }) };
            const entry = ppOutboxAdd(body);
            const sentAt = entry.at;
            const retryDelays = [2000, 5000, 12000, 25000];
            let attempt = 0;
            function failAll(msg) {
                accept();
                items.forEach(function(it) { finishItem(it.i, { ok: false, marketplace: targets[it.i].marketplace, message: msg }); });
                dfd.resolve(results);
            }
            function taken() { // the server has the job → follow it
                ppOutboxRemove(entry.id);
                accept();
                piPendingRefreshSoon();
                setTimeout(poll, 800);
            }
            function send() {
                $.ajax({
                    url: '/price-push-background', method: 'POST', dataType: 'json', contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: JSON.stringify(body)
                }).done(taken).fail(function(xhr) {
                    const st = xhr.status || 0;
                    const j = xhr.responseJSON || {};
                    const why = j.message ? (j.message + ' (HTTP ' + st + ')') : ('HTTP ' + (st || 'no connection'));
                    // Clear refusal from the server (validation / not available): retrying cannot help
                    if (st === 422 || (st === 503 && j.message)) { ppOutboxRemove(entry.id); failAll('Could not start the background push — ' + why); return; }
                    if (st === 419 || st === 401) { failAll('Session expired — reload the page: this push is saved and is sent automatically after reload (' + why + ')'); return; }
                    // Ambiguous (timeout / 5xx / network): the server may already have the job — look before sending it again
                    ppServerHasJob(entry, function(has) {
                        if (has) { taken(); return; }
                        if (attempt >= retryDelays.length) {
                            failAll('Could not reach the server (' + why + '). The push is saved in this browser and is sent again automatically (every retry and on the next page load).');
                            return;
                        }
                        setTimeout(send, retryDelays[attempt++]);
                    });
                });
            }
            send();
            return dfd.promise();
        }

        // ---- Outbox: background push jobs not yet accepted by the server (survives refresh / closed tab) ----
        const PP_OUTBOX_KEY = 'price_push_outbox_v1';
        function ppOutboxAll() {
            try {
                const a = JSON.parse(localStorage.getItem(PP_OUTBOX_KEY) || '[]');
                return Array.isArray(a) ? a : [];
            } catch (e) { return []; }
        }
        function ppOutboxSave(list) {
            try { localStorage.setItem(PP_OUTBOX_KEY, JSON.stringify(list)); } catch (e) { /* storage full / blocked */ }
        }
        function ppOutboxAdd(body) {
            const entry = { id: 'pp' + Date.now() + Math.random().toString(36).slice(2, 7), at: Date.now(), body: body };
            const list = ppOutboxAll();
            list.push(entry);
            ppOutboxSave(list);
            return entry;
        }
        function ppOutboxRemove(id) {
            ppOutboxSave(ppOutboxAll().filter(function(e) { return e.id !== id; }));
        }
        /** Did the server already take this job? (every item's row was written after the job was created) */
        function ppServerHasJob(entry, cb) {
            const sku = String(entry.body.sku || '');
            $.getJSON('/price-push-status', { sku: sku }).done(function(res) {
                const rows = (res && res.rows) || {};
                const items = entry.body.items || [];
                const has = items.length > 0 && items.every(function(it) {
                    const r = rows[String(it.marketplace || '').toLowerCase().replace(/\s+/g, '')];
                    if (!r || !r.at) return false;
                    return new Date(r.at).getTime() >= (entry.at - 120000) && Math.abs((parseFloat(r.price) || 0) - (parseFloat(it.price) || 0)) < 0.005;
                });
                cb(has);
            }).fail(function() { cb(false); });
        }
        let ppOutboxResuming = false;
        /** Send what a refresh / closed tab / failed request left behind. Runs on page load and every 2 minutes. */
        function ppOutboxResume() {
            if (ppOutboxResuming) return;
            const dayAgo = Date.now() - 24 * 3600 * 1000;
            const list = ppOutboxAll().filter(function(e) { return e && e.body && e.at > dayAgo; });
            ppOutboxSave(list);
            if (!list.length) return;
            ppOutboxResuming = true;
            let sent = 0, idx = 0;
            (function next() {
                if (idx >= list.length) {
                    ppOutboxResuming = false;
                    if (sent) { showToast('Resumed ' + sent + ' interrupted price push job(s) in the background', 'info'); piPendingRefreshSoon(); }
                    return;
                }
                const e = list[idx++];
                // a job that is still being sent by THIS page (young entry) is not touched
                if (Date.now() - e.at < 90000 && chpushBg.sending > 0) { next(); return; }
                ppServerHasJob(e, function(has) {
                    if (has) { ppOutboxRemove(e.id); next(); return; }
                    $.ajax({
                        url: '/price-push-background', method: 'POST', dataType: 'json', contentType: 'application/json',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                        data: JSON.stringify(e.body)
                    }).done(function() { sent++; ppOutboxRemove(e.id); }).fail(function(xhr) {
                        if (xhr.status === 422) ppOutboxRemove(e.id); // refused for good
                    }).always(next);
                });
            })();
        }
        $(function() { setTimeout(ppOutboxResume, 2500); });
        setInterval(ppOutboxResume, 120000);

        function pushOvl30PriceToMarketplace(target) {
            const built = ovl30BuildPushPayload(target);
            if (built.skip) {
                return $.Deferred().resolve({
                    ok: false,
                    marketplace: target && target.marketplace,
                    message: built.skip
                }).promise();
            }
            const payload = built.payload;
            const pushPrice = built.pushPrice;
            payload._token = '{{ csrf_token() }}';
            return $.ajax({
                // Same push as /cvr-master-push-price, but a failure is remembered: retried hourly + e-mail + red alert
                url: '/price-push-tracked',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: payload,
                complete: function() { piPendingRefreshSoon(); }
            }).then(function(response) {
                if (response && response.success) {
                    target.$btn.html('<i class="fas fa-check"></i>')
                        .removeClass('btn-primary').addClass('btn-success')
                        .prop('disabled', true);
                    return {
                        ok: true,
                        sku: target.sku,
                        savedOnly: !!response.saved_only,
                        marketplace: target.marketplace,
                        message: response.message,
                        price: pushPrice,
                        $tr: target.$tr,
                        $btn: target.$btn
                    };
                }
                return {
                    ok: false,
                    marketplace: target.marketplace,
                    message: (response && (response.message || (response.errors && response.errors[0] && response.errors[0].message))) || 'Failed to push price'
                };
            }, function(xhr) {
                const j = xhr.responseJSON || {};
                return {
                    ok: false,
                    marketplace: target.marketplace,
                    message: j.message || (j.errors && j.errors[0] && j.errors[0].message) || 'Failed to push price'
                };
            });
        }

        /**
         * After push: patch the affected row in-place (no full /cvr-master-breakdown reload).
         * Full reload was making every modal action feel slow.
         */
        function patchOvl30RowAfterPush($tr, pushedPrice, marketplace) {
            if (!$tr || !$tr.length || !(pushedPrice > 0)) return;
            const mp = String(marketplace || $tr.attr('data-marketplace') || '');
            const mpLower = mp.toLowerCase();
            const basePrice = +Number(pushedPrice).toFixed(2);

            $tr.attr('data-price', basePrice);

            // Price cell: Temu/Temu2 Full Price from pushed base — same as /temu-decrease
            const isTemu = (mpLower === 'temu' || mpLower === 'temu2' || mpLower.replace(/\s+/g, '') === 'temu3');
            const displayPrice = (isTemu && basePrice > 0)
                ? +temuFullPriceFromBase(basePrice).toFixed(2)
                : basePrice;
            const $priceTd = $tr.children('td').eq(4);
            const tip = isTemu
                ? ((mpLower === 'temu2' ? 'Temu2' : 'Temu') + ' Price = (Base + $2.99) ÷ 0.88 under $30, else Base ÷ 0.88. Pushed base: $' + basePrice.toFixed(2))
                : '';
            const existingDot = $priceTd.find('.pricing-master-chart-link').prop('outerHTML') || '';
            $priceTd.html(
                '<span style="font-weight:700;" title="' + tip.replace(/"/g, '&quot;') + '">$'
                + displayPrice.toFixed(2) + '</span>' + (existingDot ? (' ' + existingDot) : '')
            );

            const nowLabel = 'Just now';
            const $tds = $tr.children('td');

            // Keep in-memory modal data in sync + prepend history entry
            const userName = (window.__authUserName || 'You');
            const atIso = new Date().toISOString().slice(0, 16).replace('T', ' ');
            ovl30ModalData.forEach(function(item) {
                if (String(item.marketplace || '') === mp) {
                    item.price = basePrice;
                    item.pushed_by = item.pushed_by || userName;
                    item.pushed_at = nowLabel;
                    item.pushed_price = basePrice;
                    item.pushed_at_iso = new Date().toISOString();
                    if (!Array.isArray(item.push_history)) item.push_history = [];
                    item.push_history.unshift({
                        price: basePrice,
                        by: userName,
                        at: atIso,
                        marketplace: mp,
                    });
                    const count = item.push_history.length;
                    $tds.filter('.ovl30-history-cell').html(
                        '<button type="button" class="ovl30-history-btn has-history" data-marketplace="'
                        + String(mp).replace(/"/g, '&quot;') + '" title="' + count + ' push record(s) — click to view">'
                        + '<i class="fas fa-history"></i> <span class="small">' + count + '</span></button>'
                    );
                }
            });
        }

        /** Review column: ★ rating + review count for the channel ("-" when the channel has no review data). */
        function ovl30ReviewCellHtml(item) {
            const rating = parseFloat(item && item.review_rating);
            const count = parseInt(item && item.review_count, 10);
            const hasR = isFinite(rating) && rating > 0;
            const hasC = isFinite(count) && count > 0;
            if (!hasR && !hasC) return '<span class="text-muted">-</span>';
            let color = '#6c757d';
            if (hasR) color = rating < 3 ? '#a00211' : (rating <= 3.5 ? '#ffc107' : (rating < 4 ? '#3591dc' : (rating <= 4.5 ? '#28a745' : '#e83e8c')));
            return (hasR ? '<span style="' + styleForCellColor(color) + '"><i class="fa fa-star"></i> ' + rating.toFixed(1) + '</span>' : '')
                + (hasC ? ' <span style="font-size:11px;' + styleForCellColor(count < 4 ? '#a00211' : '#6c757d') + '">(' + count.toLocaleString() + ')</span>' : '');
        }

        /** Parse history/push/edit timestamps to YYYY-MM-DD (dynamic calendar day). */
        function ovl30HistoryDayKey(raw) {
            if (raw == null || raw === '') return '';
            const s = String(raw).trim();
            // Already "Y-m-d ..." or ISO
            const m = s.match(/^(\d{4}-\d{2}-\d{2})/);
            if (m) return m[1];
            const d = new Date(s);
            if (isNaN(d.getTime())) return '';
            const y = d.getFullYear();
            const mo = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return y + '-' + mo + '-' + day;
        }

        function ovl30HistoryDaysAgoKey(daysAgo) {
            const d = new Date();
            d.setHours(0, 0, 0, 0);
            d.setDate(d.getDate() - (parseInt(daysAgo, 10) || 0));
            const y = d.getFullYear();
            const mo = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return y + '-' + mo + '-' + day;
        }

        /**
         * Filter push history:
         * 1) Hide rows when History day === SPRICE edit day === Push day (same calendar day).
         * 2) Keep one row per marketplace+day (newest first — history is already newest-first).
         * 3) Optional dynamic day-range (Today / 7 / 30 / 90 / All).
         */
        function filterOvl30PushHistory(history, opts) {
            opts = opts || {};
            const list = Array.isArray(history) ? history.slice() : [];
            const pushedDay = ovl30HistoryDayKey(opts.pushedAtIso || opts.pushedAt || '');
            const editedDay = ovl30HistoryDayKey(opts.spriceEditedAt || '');
            const days = parseInt(opts.days, 10);
            const cutoff = (isFinite(days) && days > 0) ? ovl30HistoryDaysAgoKey(days - 1) : null;
            const seenDayMp = {};

            return list.filter(function(h) {
                const day = ovl30HistoryDayKey(h && h.at);
                if (!day) return true;

                // Dynamic day window
                if (cutoff && day < cutoff) return false;

                // Prefer per-history-row meta (All-channels view); fall back to modal-level meta
                const rowPushedDay = ovl30HistoryDayKey(h.pushed_at_iso || opts.pushedAtIso || opts.pushedAt || '') || pushedDay;
                const rowEditedDay = ovl30HistoryDayKey(h.sprice_edited_at || opts.spriceEditedAt || '') || editedDay;
                const rowPushedPrice = (h.pushed_price != null && h.pushed_price !== '')
                    ? parseFloat(h.pushed_price)
                    : parseFloat(opts.pushedPrice);

                // Hide when History date, SPRICE edit date, and Push date are the same day
                if (day && rowPushedDay && rowEditedDay && day === rowPushedDay && day === rowEditedDay) {
                    return false;
                }
                // Hide current By push when same day + same price (redundant with By column)
                const histPrice = parseFloat(h && h.price);
                if (
                    day && rowPushedDay && day === rowPushedDay
                    && isFinite(rowPushedPrice) && isFinite(histPrice)
                    && Math.abs(rowPushedPrice - histPrice) < 0.005
                ) {
                    return false;
                }

                // One visible row per marketplace + calendar day
                const mpKey = String((h && h.marketplace) || opts.fallbackMarketplace || '').toLowerCase();
                const dedupeKey = mpKey + '|' + day;
                if (seenDayMp[dedupeKey]) return false;
                seenDayMp[dedupeKey] = true;
                return true;
            });
        }

        let ovl30PushHistoryState = {
            marketplaceLabel: '',
            sku: '',
            history: [],
            pushedAtIso: null,
            spriceEditedAt: null,
            pushedPrice: null,
        };

        /** "2026-04-01 12:08" → "1 Apr 26" (date only, hover shows the full timestamp) */
        function ovl30HistoryDateLabel(at) {
            const m = String(at || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
            if (!m) return String(at || '-').replace(/</g, '&lt;');
            const mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][parseInt(m[2], 10) - 1] || m[2];
            return parseInt(m[3], 10) + ' ' + mon + ' ' + m[1].slice(2);
        }

        function renderOvl30PushHistoryRows(history, fallbackMarketplace) {
            const mp = String(fallbackMarketplace || '');
            if (!history || !history.length) {
                return '<tr><td colspan="4" class="text-center text-muted py-3">No push history</td></tr>';
            }
            let html = '';
            history.forEach(function(h) {
                const price = (h.price != null && isFinite(parseFloat(h.price)))
                    ? ('$' + parseFloat(h.price).toFixed(2))
                    : '-';
                html += '<tr>'
                    + '<td class="text-nowrap" title="' + String(h.at || '').replace(/"/g, '&quot;') + '">' + ovl30HistoryDateLabel(h.at) + '</td>'
                    + '<td>' + String(h.marketplace || mp || '-').replace(/</g, '&lt;') + '</td>'
                    + '<td class="text-end fw-semibold">' + price + '</td>'
                    + '<td>' + String(h.by || '-').replace(/</g, '&lt;') + '</td>'
                    + '</tr>';
            });
            return html;
        }

        /** Every push record (newest first) — no day range, nothing hidden. */
        function refreshOvl30PushHistoryBody() {
            $('#ovl30PushHistoryBody').html(
                renderOvl30PushHistoryRows(ovl30PushHistoryState.history, ovl30PushHistoryState.marketplaceLabel)
            );
        }

        function showOvl30PushHistoryModal(marketplaceLabel, sku, history, meta) {
            meta = meta || {};
            ovl30PushHistoryState = {
                marketplaceLabel: marketplaceLabel || 'Channel',
                sku: sku || '-',
                history: Array.isArray(history) ? history : [],
                pushedAtIso: meta.pushedAtIso || meta.pushed_at_iso || null,
                spriceEditedAt: meta.spriceEditedAt || meta.sprice_edited_at || null,
                pushedPrice: meta.pushedPrice != null ? meta.pushedPrice : meta.pushed_price,
            };
            $('#ovl30PushHistoryMarketplace').text(ovl30PushHistoryState.marketplaceLabel);
            $('#ovl30PushHistorySku').text(ovl30PushHistoryState.sku);
            refreshOvl30PushHistoryBody();
            const el = document.getElementById('ovl30PushHistoryModal');
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
        }

        function openOvl30PushHistory(marketplace) {
            const mp = String(marketplace || '');
            const sku = getModalPrimarySku() || $('#modalSkuName').text() || '';
            const item = (ovl30ModalData || []).find(function(r) {
                return String(r.marketplace || '') === mp;
            });
            const history = (item && Array.isArray(item.push_history)) ? item.push_history : [];
            showOvl30PushHistoryModal(mp || 'Channel', sku, history, {
                pushedAtIso: item ? (item.pushed_at_iso || item.pushed_at || null) : null,
                spriceEditedAt: item ? (item.sprice_edited_at || null) : null,
                pushedPrice: item ? item.pushed_price : null,
            });
        }

        function openOuterSkuPushHistory(sku, $btn) {
            const skuKey = String(sku || '').trim();
            if (!skuKey) return;
            $('#ovl30PushHistoryMarketplace').text('All channels');
            $('#ovl30PushHistorySku').text(skuKey);
            $('#ovl30PushHistoryBody').html(
                '<tr><td colspan="4" class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin me-1"></i>Loading…</td></tr>'
            );
            const el = document.getElementById('ovl30PushHistoryModal');
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
            $.ajax({
                url: '/cvr-master-push-history',
                method: 'GET',
                data: { sku: skuKey },
                success: function(resp) {
                    const history = (resp && Array.isArray(resp.history)) ? resp.history : [];
                    const displaySku = (resp && resp.sku) ? resp.sku : skuKey;
                    showOvl30PushHistoryModal('All channels', displaySku, history);
                    const count = history.length;
                    if ($btn && $btn.length) {
                        $btn.toggleClass('has-history', count > 0);
                        $btn.attr('title', count
                            ? (count + ' push record(s) — click to view')
                            : 'No push history yet');
                        try {
                            const row = (typeof table !== 'undefined' && table)
                                ? table.getRows().find(function(r) {
                                    return String((r.getData() || {}).sku || '') === skuKey;
                                })
                                : null;
                            if (row) {
                                const upd = { push_history_count: count };
                                let newest = '';
                                history.forEach(function(h) { const d = String((h && h.at) || '').slice(0, 10); if (/^\d{4}-\d{2}-\d{2}$/.test(d) && d > newest) newest = d; });
                                if (newest) upd.push_history_last_at = newest;
                                row.update(upd);
                            }
                        } catch (e) { /* ignore */ }
                    }
                },
                error: function() {
                    $('#ovl30PushHistoryBody').html(
                        '<tr><td colspan="4" class="text-center text-danger py-3">Failed to load push history</td></tr>'
                    );
                }
            });
        }

        $(document).on('click', '#ovl30DetailsModal .ovl30-history-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            openOvl30PushHistory($(this).attr('data-marketplace') || $(this).data('marketplace'));
        });

        $(document).on('click', '.outer-push-history-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $btn = $(this);
            openOuterSkuPushHistory($btn.attr('data-sku') || $btn.data('sku'), $btn);
        });

        function patchOvl30LmpCell(marketplace, lmpPrice) {
            if (!$('#ovl30DetailsModal').hasClass('show')) return;
            const mp = String(marketplace || '').toLowerCase();
            if (!mp) return;
            // Drawer filter channel (Ebay1/2/3 → ebay, FBA → amazon)
            let linkMp = mp;
            if (['ebay1', 'ebay2', 'ebay3', 'ebaytwo', 'ebaythree', 'ebay'].indexOf(mp) !== -1) {
                linkMp = 'ebay';
            } else if (mp === 'fba') {
                linkMp = 'amazon';
            } else if (mp === 'temu2') {
                linkMp = 'temu';
            } else if (mp === 'tiktok2' || mp === 'tiktok 2') {
                linkMp = 'tiktok';
            }
            const $tr = $('#ovl30DetailsTableBody tr').filter(function() {
                return String($(this).attr('data-marketplace') || '').toLowerCase() === mp;
            }).first();
            if (!$tr.length) return;
            const sku = getModalPrimarySku() || '';
            const skuAttr = String(sku).replace(/"/g, '&quot;');
            const $lmpTd = $tr.children('td').eq(13); // LMP column (14th, after the Type column)
            if (!(lmpPrice > 0)) {
                $lmpTd.html(
                    '<a href="#" class="lmp-add-btn" data-sku="' + skuAttr + '" data-marketplace="' + linkMp
                    + '" title="Add ' + linkMp + ' LMP"><i class="fas fa-plus-circle"></i></a>'
                );
                $tr.attr('data-lmp', '0');
                return;
            }
            const p = +Number(lmpPrice).toFixed(2);
            $tr.attr('data-lmp', p);
            $lmpTd.html(
                '<a href="#" class="lmp-channel-price" data-sku="' + skuAttr + '" data-marketplace="' + linkMp
                + '" title="View ' + linkMp + ' LMP" style="color:#0d6efd;font-weight:600;text-decoration:underline;cursor:pointer;">$'
                + p.toFixed(2) + '</a>'
            );
            ovl30ModalData.forEach(function(item) {
                if (String(item.marketplace || '').toLowerCase() === mp) {
                    item.lmp_price = p;
                    item.lmp_channel = linkMp;
                }
            });
        }

        /** No full-table reload after push — only patch pushed rows. */
        function reloadOvl30ModalAfterPush(pushedTargets) {
            if (!$('#ovl30DetailsModal').hasClass('show')) return;
            const list = Array.isArray(pushedTargets) ? pushedTargets : [];
            list.forEach(function(t) {
                if (!t || !t.ok) return;
                // Background pushes can finish after the modal moved to another SKU — never patch that SKU's rows
                if (t.sku && String(t.sku) !== String(getModalPrimarySku() || '')) return;
                const $tr = t.$tr && t.$tr.length
                    ? t.$tr
                    : $('#ovl30DetailsTableBody tr').filter(function() {
                        return String($(this).attr('data-marketplace') || '') === String(t.marketplace || '');
                    }).first();
                const price = parseFloat(t.price) || parseFloat($tr.attr('data-price')) || 0;
                patchOvl30RowAfterPush($tr, price, t.marketplace);
            });
        }

        // Single-row push
        $(document).on('click', '.push-price-btn', function(e) {
            e.stopPropagation();
            const btn = $(this);
            if (btn.prop('disabled')) return;
            const row = btn.closest('tr');
            const sku = getModalPrimarySku() || String(btn.attr('data-sku') || row.attr('data-sku') || '');
            const marketplace = btn.attr('data-marketplace') || btn.data('marketplace') || row.attr('data-marketplace');
            const priceInput = row.find('.editable-sprice');
            const price = parseOvl30PushPrice(priceInput.val());

            if (price == null) {
                showToast('Cannot push — SPRICE is 0 or empty', 'error');
                priceInput.focus();
                return;
            }
            if (!sku || sku.toUpperCase() === 'NOT LISTED') {
                showToast('Cannot push — invalid SKU', 'error');
                return;
            }

            const mpLowerConfirm = String(marketplace || '').toLowerCase();
            let confirmPrice = price;
            let confirmExtra = '';
            if (mpLowerConfirm === 'temu' || mpLowerConfirm === 'temu2') {
                const converted = temuPushBaseFromSprice(price);
                if (converted == null) {
                    showToast('Cannot push — ' + (mpLowerConfirm === 'temu2' ? 'Temu2' : 'Temu') + ' SPRICE converts to invalid base', 'error');
                    return;
                }
                confirmPrice = converted;
                confirmExtra = ' (SPRICE $' + price.toFixed(2) + ' × 0.88, − $2.99 when under $30)';
            }

            if (!confirm(
                'Push price $' + confirmPrice.toFixed(2) + confirmExtra
                + ' to ' + String(marketplace).toUpperCase()
                + ' for SKU: ' + sku + siblingsApplyLabel() + '?'
            )) {
                return;
            }

            const originalHtml = btn.html();
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

            // Pushed by the server in the background (survives a page refresh)
            chpushBg.sending++;
            ovl30PushInBackground(sku, [{
                sku: sku,
                marketplace: marketplace,
                price: price,
                $btn: btn,
                $tr: row
            }], {
                onAccepted: function() { chpushBg.sending = Math.max(0, chpushBg.sending - 1); }
            }).then(function(results) {
                const result = (results && results[0]) || { ok: false, message: 'Failed to push price' };
                if (result.ok) {
                    showToast(result.message || 'Price pushed', 'success');
                    reloadOvl30ModalAfterPush([result]);
                } else {
                    showToast(result.message || 'Failed to push price', 'error');
                    btn.html(originalHtml).prop('disabled', false);
                }
            });
        });

        // Header bulk push — marketplace-wise for selected channels (or all visible pushable rows)
        $(document).on('click', '#ovl30-bulk-push-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $bulkBtn = $(this);
            if ($bulkBtn.prop('disabled')) return;

            const onlySelected = modalSelectedChannels.size > 0;
            const targets = collectOvl30PushTargets(onlySelected);
            saveDobaRowsNotPushed(onlySelected); // Doba is skipped by the bulk push → keep its price in the app
            if (!targets.length) {
                showToast(
                    onlySelected
                        ? 'No selected channels have a pushable SPRICE (> 0)'
                        : 'No visible channels with pushable SPRICE. Select channels or enter SPRICE first.',
                    'error'
                );
                return;
            }

            const names = targets.map(function(t) {
                return t.marketplace + ' $' + t.price.toFixed(2);
            }).join(', ');
            if (!confirm(
                'Bulk push SPRICE to ' + targets.length + ' marketplace(s)'
                + siblingsApplyLabel() + '?\n\n' + names
            )) {
                return;
            }

            const origHtml = $bulkBtn.html();
            $bulkBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            targets.forEach(function(t) {
                t.$btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            });

            let okCount = 0;
            const errors = [];
            const okResults = [];

            // The server pushes in the background (survives a page refresh); this page just follows the progress
            chpushBg.sending++;
            ovl30PushInBackground(String(getModalPrimarySku() || targets[0].sku || ''), targets, {
                onAccepted: function() { chpushBg.sending = Math.max(0, chpushBg.sending - 1); },
                onResult: function(i, result) {
                    const target = targets[i];
                    if (result.ok) {
                        okCount++;
                        okResults.push(result);
                    } else {
                        errors.push(String(target.marketplace));
                        target.$btn.html('<i class="fas fa-upload"></i>')
                            .removeClass('btn-success').addClass('btn-primary')
                            .prop('disabled', false);
                    }
                }
            }).always(function() {
                $bulkBtn.prop('disabled', false).html(origHtml);
                if (okCount > 0) {
                    showToast(
                        'Pushed ' + okCount + '/' + targets.length + ' marketplace(s)'
                            + (errors.length ? ('. Failed: ' + errors.join(', ')) : ''),
                        errors.length ? 'error' : 'success'
                    );
                    reloadOvl30ModalAfterPush(okResults);
                } else {
                    showToast('Bulk push failed' + (errors.length ? ': ' + errors.join(', ') : ''), 'error');
                    targets.forEach(function(t) {
                        if (!t.$btn.hasClass('btn-success')) {
                            t.$btn.prop('disabled', false).html('<i class="fas fa-upload"></i>')
                                .removeClass('btn-success').addClass('btn-primary');
                        }
                    });
                }
            });
        });

        // ==================== CHANNELS BY TYPE: SUGGESTED PRICE + PUSH ====================
        // Channel Master name → key used by the SKU modal rows (item.marketplace, lowercased, no spaces)
        const CHPUSH_ALIASES = {
            bestbuyusa: 'bestbuy', macys: 'macy', purchasingpower: 'ppower',
            ebay: 'ebay1', ebaytwo: 'ebay2', ebaythree: 'ebay3', tiktokshop: 'tiktok',
            business5coreb2b: 'sb2b' // "Business 5 Core (B2B)" is the Shopify B2B store
        };

        // Marketplace keys accepted by /cvr-master-push-price (pushPriceToAmazon)
        const CHPUSH_SUPPORTED = new Set([
            'amazon', 'doba', 'walmart', 'shopify', 'sb2c', 'sb2b', 'pls', 'reverb', 'fba',
            'ebay1', 'ebay2', 'ebay3', 'bestbuy', 'macy', 'ppower', 'wayfair', 'topdawg', 'faire',
            'temu', 'temu2', 'tiktok', 'tiktok2', 'aliexpress', 'shein', 'alibaba', 'newegg',
            // no price API: the push saves the price only (sheet / channel pricing store)
            'temu3', 'vinted', 'instagramshop', 'depop', 'mercariwship', 'mercariwoship', 'fbmarketplace', 'b2b', 'cjdropshipping'
        ]);

        function chpushKey(name) {
            const k = String(name || '').toLowerCase().replace(/[^a-z0-9]/g, '');
            return CHPUSH_ALIASES[k] || k;
        }

        function chpushEsc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        /** Shipping Master Diff (Ship BB − Ship) for the open SKU, taken from the AliExpress breakdown row; null if unavailable. */
        function chpushShipDiff() {
            const rows = Array.isArray(ovl30ModalData) ? ovl30ModalData : [];
            for (let i = 0; i < rows.length; i++) {
                if (chpushKey(rows[i] && rows[i].marketplace) === 'aliexpress') {
                    const d = parseFloat(rows[i].ship_diff);
                    return isFinite(d) ? d : null;
                }
            }
            return null;
        }

        /** Channels where no shipping is applied in the SKU modal (ship = 0): they get their own "B2B without ship" column. */
        const CHPUSH_NOSHIP_KEYS = new Set(['sb2b', 'topdawg', 'wayfair']); // Purchasing Power stays in High Shipping
        /** B2C channels with no shipping applied: own "B2C without ship" column, price = SPRICE − Ship. */
        const CHPUSH_B2C_NOSHIP_KEYS = new Set(['faire']);
        const CHPUSH_B2C_NOSHIP_GROUP = 'B2C without ship';
        /** Per-channel type overrides for this modal (normalized channel name → type). Shopify, Faire, Vinted, Depop, FB Marketplace and both Mercari channels are shown under B2C (full SPRICE). */
        const CHPUSH_TYPE_OVERRIDES = { alibaba: 'B2B', shopify: 'B2C', faire: 'B2C', vinted: 'B2C', depop: 'B2C', fbmarketplace: 'B2C', mercariwship: 'B2C', mercariwoship: 'B2C' };
        const CHPUSH_NOSHIP_GROUP = 'B2B without ship';
        /** Shipping $ of the open SKU (AliExpress row, else Amazon row); 0 when unknown. */
        function chpushShipAmount() {
            const rows = Array.isArray(ovl30ModalData) ? ovl30ModalData : [];
            for (const want of ['aliexpress', 'amazon']) {
                for (let i = 0; i < rows.length; i++) {
                    if (chpushKey(rows[i] && rows[i].marketplace) === want) {
                        const sh = parseFloat(rows[i].ship);
                        if (isFinite(sh) && sh > 0) return sh;
                    }
                }
            }
            return 0;
        }
        /** B2C price less ship: X − Ship (never below $0.01). */
        function chpushB2cNoShipPrice(x) {
            return Math.max(0.01, +(x - chpushShipAmount()).toFixed(2));
        }
        /** B2B price less ship: 0.75 × X − Ship (never below $0.01). */
        function chpushNoShipPrice(x) {
            return Math.max(0.01, +((x * 0.75) - chpushShipAmount()).toFixed(2));
        }

        /**
         * Saved SPRICE of a channel as the master shows it: the SKU-modal row's SPRICE box, else the row data itself.
         * Channels with their own analytics page (Depop, Vinted, FB Marketplace, Mercari, PLS, Newegg, Wayfair ...) have no
         * SPRICE box in the SKU modal, but their saved SPRICE (read from that page's table) is in the row data.
         */
        function chpushSavedSprice(channelName, $row) {
            if ($row && $row.length) {
                const v = parseOvl30PushPrice($row.find('.editable-sprice').val());
                if (v != null) return v;
            }
            const key = chpushKey(channelName);
            const rows = Array.isArray(ovl30ModalData) ? ovl30ModalData : [];
            for (let i = 0; i < rows.length; i++) {
                if (chpushKey(rows[i] && rows[i].marketplace) !== key) continue;
                const sp = parseFloat(rows[i].sprice);
                if (isFinite(sp) && sp > 0) return +sp.toFixed(2);
            }
            return null;
        }

        /** SKU-modal table row for a Channel Master channel (or null when this SKU has no such row). */
        function chpushFindRow(channelName) {
            const key = chpushKey(channelName);
            let found = null;
            $('#ovl30DetailsTableBody tr').each(function() {
                if (chpushKey($(this).attr('data-marketplace')) === key) {
                    found = $(this);
                    return false;
                }
            });
            return found;
        }

        function renderChannelsPushModal() {
            // In this modal Dropship (DS) channels live under B2B and the DS column is hidden.
            const groups = {};
            const srcGroups = window.PI_CHANNELS_BY_TYPE || {};
            // Per-channel overrides (by normalized name) and whole-type moves for this modal:
            //   Alibaba → B2B, Shopify/Faire → B2C, Dropship → B2B, Sheets (Mercari, Vinted) → C2C
            const channelOverride = CHPUSH_TYPE_OVERRIDES;
            const typeMoves = { dropship: 'B2B', ds: 'B2B', sheets: 'C2C' };
            Object.keys(srcGroups).forEach(function(t) {
                (srcGroups[t] || []).forEach(function(name) {
                    const nameKey = String(name).toLowerCase().replace(/[^a-z0-9]/g, '');
                    let target = channelOverride[nameKey] || typeMoves[String(t).toLowerCase().trim()] || t;
                    if (CHPUSH_NOSHIP_KEYS.has(chpushKey(name))) target = CHPUSH_NOSHIP_GROUP; // no ship applied
                    if (CHPUSH_B2C_NOSHIP_KEYS.has(chpushKey(name))) target = CHPUSH_B2C_NOSHIP_GROUP; // no ship applied
                    (groups[target] = groups[target] || []).push(name);
                });
            });
            ['B2B', 'C2C', CHPUSH_NOSHIP_GROUP, CHPUSH_B2C_NOSHIP_GROUP].forEach(function(t) {
                if (groups[t]) {
                    groups[t].sort(function(a, b) { return String(a).localeCompare(String(b), undefined, { sensitivity: 'base' }); });
                }
            });
            let types = Object.keys(groups);
            // "B2B without ship" sits right after B2B
            if (groups[CHPUSH_NOSHIP_GROUP]) {
                types = types.filter(function(t) { return t !== CHPUSH_NOSHIP_GROUP; });
                const bi = types.findIndex(function(t) { return String(t).toLowerCase() === 'b2b'; });
                types.splice(bi >= 0 ? bi + 1 : types.length, 0, CHPUSH_NOSHIP_GROUP);
            }
            // "B2C without ship" sits right after B2C
            if (groups[CHPUSH_B2C_NOSHIP_GROUP]) {
                types = types.filter(function(t) { return t !== CHPUSH_B2C_NOSHIP_GROUP; });
                const ci = types.findIndex(function(t) { return String(t).toLowerCase() === 'b2c'; });
                types.splice(ci >= 0 ? ci + 1 : 0, 0, CHPUSH_B2C_NOSHIP_GROUP);
            }
            $('#chpush-sku').text(getModalPrimarySku() || '');
            if (!types.length) {
                $('#chpush-body').html('<div class="text-muted text-center py-3">No channels found.</div>');
                return;
            }
            let html = '<div class="chpush-grid">';
            types.forEach(function(type) {
                const names = groups[type] || [];
                let anyPushable = false;
                let rowsHtml = '';
                names.forEach(function(name) {
                    const $row = chpushFindRow(name);
                    const $rowBtn = $row ? $row.find('.push-price-btn') : $();
                    // Every channel the backend can push is pushable here — even when the SKU modal has no push button
                    // for it (e.g. not listed yet): the push is attempted and a failure shows the red triangle + reason.
                    const pushable = CHPUSH_SUPPORTED.has(chpushKey(name));
                    if (pushable) anyPushable = true;
                    const sprice = chpushSavedSprice(name, $row);
                    const mp = $row ? String($row.attr('data-marketplace') || '') : chpushKey(name);
                    const why = !pushable
                        ? 'Price push is not supported for this channel'
                        : (($row && $rowBtn.length > 0) ? '' : 'Not listed for this SKU — push will be attempted and may fail');
                    rowsHtml += '<tr class="' + (pushable ? '' : 'chpush-unavail') + '" data-channel="' + chpushEsc(name) + '" data-marketplace="' + chpushEsc(mp) + '">'
                        + '<td>' + chpushEsc(name) + '</td>'
                        + '<td class="text-end"><input type="number" step="0.01" min="0" class="form-control form-control-sm chpush-input ms-auto"'
                        + ' value="' + (sprice != null ? sprice.toFixed(2) : '') + '"'
                        + (pushable ? '' : ' title="' + chpushEsc(why) + ' — editable, but cannot be pushed"') + '></td>'
                        + '<td class="text-center"><button type="button" class="btn btn-sm btn-primary chpush-btn" data-pushable="' + (pushable ? '1' : '0') + '"'
                        + (pushable ? ' title="' + chpushEsc(why || ('Push price to ' + name)) + '"' : ' disabled title="' + chpushEsc(why) + '"')
                        + '><i class="fas fa-upload"></i></button></td></tr>';
                });
                html += '<div class="chpush-card" data-type="' + chpushEsc(type) + '">'
                    + '<div class="chpush-card-head">'
                    + '<span>' + chpushEsc(type)
                    + (String(type).toLowerCase() === 'high shipping'
                        ? (function() {
                            const d = chpushShipDiff();
                            return ' <small class="text-muted fw-normal" title="Aliexpress price + Shipping Master Diff (Ship BB − Ship)">'
                                + (d != null ? ('Diff ' + (d >= 0 ? '+' : '−') + '$' + Math.abs(d).toFixed(2)) : 'Diff n/a') + '</small>';
                        })()
                        : (type === CHPUSH_NOSHIP_GROUP
                            ? ' <small class="text-muted fw-normal" title="0.75 × price − Ship (no shipping applied on these channels)">Ship −$' + chpushShipAmount().toFixed(2) + '</small>'
                            : (type === CHPUSH_B2C_NOSHIP_GROUP
                                ? ' <small class="text-muted fw-normal" title="SPRICE − Ship (no shipping applied on these channels)">Ship −$' + chpushShipAmount().toFixed(2) + '</small>'
                                : '')))
                    + '</span><span class="d-flex align-items-center gap-2"><span class="badge bg-secondary">' + names.length + '</span>'
                    + '<button type="button" class="btn btn-sm btn-primary chpush-col-btn" data-pushable="' + (anyPushable ? '1' : '0') + '"'
                    + (anyPushable ? ' title="Push all ' + chpushEsc(type) + ' channels"' : ' disabled title="No pushable channels in this column"')
                    + '><i class="fas fa-upload"></i></button></span></div>'
                    + '<table class="chpush-table"><thead><tr>'
                    + '<th>Channel</th><th class="text-end">Suggested Price</th><th class="text-center">Push</th>'
                    + '</tr></thead><tbody>' + rowsHtml + '</tbody></table></div>';
            });
            html += '</div>';
            $('#chpush-body').html(html);
            chpushRenderedSku = String(getModalPrimarySku() || '');
            const regBoxes = chpushReg(chpushRenderedSku).boxes;
            if ((chpushRunning[chpushRenderedSku] || 0) > 0 && regBoxes) {
                // A push of this SKU is running: show exactly what that push was started with. Re-reading the saved prices now
                // would show a mix (channels already saved = new price, the rest = old price) while the saves are still going.
                $('#chpush-body tr[data-channel]').each(function() {
                    const v = regBoxes[String($(this).attr('data-channel'))];
                    if (v != null) $(this).find('.chpush-input').val(v);
                });
            } else if (chpushSameBase.x > 0 && !chpushSameBase.applied && chpushSameBase.sku === chpushRenderedSku) {
                // A price typed in the SPRICE $ box fills (and overwrites) every box once, as soon as this modal opens
                chpushApplySameBase();
            } else {
                // Otherwise every box follows the SPRICE $ box by its column rule (B2C = X, B2B / C2C = 0.75 × X, B2B w/o ship = 0.75 × X − Ship, B2C w/o ship = X − Ship,
                // High Shipping = X + Diff, Doba −25%). Shown only — nothing is saved until you push or type.
                const boxX = parseOvl30PushPrice($('#modal-sprice-same-input').val());
                if (boxX > 0) {
                    chpushSameBase = { sku: chpushRenderedSku, x: boxX, applied: false };
                    chpushApplySameBase({ save: false });
                }
            }
            chpushPaint(); // restore tick / triangle / spinner of pushes that ran (or still run) in the background
        }

        /** Build a push target from a row in the Channels modal (reuses the SKU modal row for Doba/Temu context). */
        function chpushTargetFor($chTr) {
            const $btn = $chTr.find('.chpush-btn');
            if (!$btn.length || $btn.prop('disabled')) return null;
            const $row = chpushFindRow($chTr.attr('data-channel')); // null when the SKU has no row for this channel
            const price = parseOvl30PushPrice($chTr.find('.chpush-input').val());
            const sku = getModalPrimarySku() || ($row ? String($row.attr('data-sku') || '') : '');
            if (price == null || !sku || sku.toUpperCase() === 'NOT LISTED') return null;
            return {
                sku: sku,
                marketplace: $row
                    ? String($row.attr('data-marketplace') || '')
                    : String($chTr.attr('data-marketplace') || ''),
                price: price,
                $btn: $btn,
                $tr: $row || $(),
                channel: String($chTr.attr('data-channel') || '')
            };
        }

        // ---- SPRICE $ box (SKU modal toolbar) → every box of the Channels modal, by column rule ----
        // Only a price the user really typed counts (the box is also prefilled with the STD price, which must not overwrite saved prices).
        let chpushSameBase = { sku: '', x: 0, applied: false };

        /** Suggested price of a Channels column for base price X (null = cannot be derived). */
        function chpushPriceForType(type, x) {
            const t = String(type || '').toLowerCase().trim();
            if (t === 'b2b' || t === 'c2c') return +(x * 0.75).toFixed(2);          // 0.75 × X
            if (t === CHPUSH_NOSHIP_GROUP.toLowerCase()) return chpushNoShipPrice(x); // 0.75 × X − Ship
            if (t === CHPUSH_B2C_NOSHIP_GROUP.toLowerCase()) return chpushB2cNoShipPrice(x); // X − Ship
            if (t === 'high shipping') {                                              // X + Shipping Master Diff
                const d = chpushShipDiff();
                // No Diff (Ship BB / Ship missing in Product Master): use X itself — never leave PPower / BestBuy untouched
                return Math.max(0.01, +(x + (d == null ? 0 : d)).toFixed(2));
            }
            return +x.toFixed(2);                                                     // B2C and the rest = X
        }

        /** Overwrite every box of the Channels modal from the typed SPRICE $ (existing saved SPRICE is replaced), then auto-save. */
        function chpushApplySameBase(opts) {
            const x = chpushSameBase.x;
            if (!(x > 0)) return;
            $('#ovl30ChannelsPushModal .chpush-card').each(function() {
                const v = chpushPriceForType($(this).attr('data-type'), x);
                if (v == null) return;
                $(this).find('.chpush-input').val(v.toFixed(2));
            });
            // Doba always follows its own −25% rule (same as the SPRICE ✓ / auto-save paths)
            $('#chpush-body tr[data-channel]').each(function() {
                if (chpushKey($(this).attr('data-channel')) === 'doba') {
                    $(this).find('.chpush-input').val(sprice25OffFromBase(x).toFixed(2));
                }
            });
            chpushSameBase.applied = true;
            chpushPaint();
            if (!opts || opts.save !== false) chpushAutoSaveSoon(700);
        }

        // ---- SPRICE $ box: the typed price is ALWAYS saved (no push) — every channel by its column rule, Doba −25% ----
        let sameAutoTimer = null, sameAutoSaving = false;
        function saveSameSpriceAlways() {
            const x = parseOvl30PushPrice($('#modal-sprice-same-input').val());
            const sku = String(getModalPrimarySku() || '');
            if (!(x > 0) || !sku || sku.toUpperCase() === 'NOT LISTED' || sku.indexOf('PARENT') !== -1) return;
            if ((chpushRunning[sku] || 0) > 0 || $('#ovl30ChannelsPushModal').hasClass('show')) return; // a push / the Channels modal handles it
            if (sameAutoSaving) { sameAutoTimer = setTimeout(saveSameSpriceAlways, 600); return; }
            // Put the saved SPRICEs back under the live preview so "changed?" compares against real saved values
            samePricePv.restore();
            bulkSpritePv.restore();
            chpushSameBase = { sku: sku, x: x, applied: false };
            renderChannelsPushModal();
            $('#chpush-body tr[data-channel]').each(function() {
                if (chpushKey($(this).attr('data-channel')) === 'doba') {
                    $(this).find('.chpush-input').val(sprice25OffFromBase(x).toFixed(2));
                }
            });
            const jobs = chpushCollectSaveJobs();
            if (!jobs.length) { samePricePv.schedule(60); return; }
            sameAutoSaving = true;
            chpushRunSaves(sku, jobs, isModalSiblingsApply() ? 1 : 0).always(function(res) {
                sameAutoSaving = false;
                if (res && res.failed) showToast('Could not save ' + res.failed + ' SPRICE value(s) in the app', 'error');
                else showToast('SPRICE $' + x.toFixed(2) + ' saved for ' + ((res && res.saved) || 0) + ' channel(s)', 'success');
                if (String(getModalPrimarySku() || '') === sku) samePricePv.schedule(60); // refresh the profit readout
            });
        }

        $(document).on('input', '#modal-sprice-same-input', function(e) {
            if (!e.originalEvent) return; // programmatic prefill
            samePriceDirty = true; // the user's own value from here on (never overwritten by the saved-price prefill)
            clearTimeout(sameAutoTimer);
            const typedSku = String(getModalPrimarySku() || '');
            sameAutoTimer = setTimeout(function() {
                // The typed price is the box's own saved price — stored even when the channel auto-save below is skipped
                // (push running / Channels modal open). Empty box clears it.
                const typed = parseOvl30PushPrice($('#modal-sprice-same-input').val());
                if (typedSku && typedSku === String(getModalPrimarySku() || '')) persistSameSpriceBox(typedSku, typed > 0 ? typed : 0);
                saveSameSpriceAlways();
            }, 1000);
            const x = parseOvl30PushPrice($(this).val());
            chpushSameBase = { sku: String(getModalPrimarySku() || ''), x: x || 0, applied: false };
            if ($('#ovl30ChannelsPushModal').hasClass('show') && chpushRenderedSku === chpushSameBase.sku) {
                chpushApplySameBase();
            }
        });

        // Typing a price in the first row of a column autofills the rest of that column
        $(document).on('input', '#ovl30ChannelsPushModal .chpush-input', function() {
            // Aliexpress = X  →  every B2B channel = 0.75 × X
            const typeInputs = function(type) {
                return $('#ovl30ChannelsPushModal .chpush-card').filter(function() {
                    return String($(this).attr('data-type') || '').toLowerCase() === type;
                }).find('.chpush-input');
            };
            const channel = String($(this).closest('tr').attr('data-channel') || '');
            if (chpushKey(channel) === 'aliexpress') {
                const x = parseFloat($(this).val());
                const b2bVal = (isFinite(x) && x > 0) ? (x * 0.75).toFixed(2) : '';
                typeInputs('b2b').val(b2bVal);
                typeInputs('c2c').val(b2bVal); // C2C follows the B2B price
                // B2B without ship = B2B price less ship
                typeInputs(CHPUSH_NOSHIP_GROUP.toLowerCase()).val((isFinite(x) && x > 0) ? chpushNoShipPrice(x).toFixed(2) : '');
                // B2C without ship = Aliexpress (B2C) price less ship
                typeInputs(CHPUSH_B2C_NOSHIP_GROUP.toLowerCase()).val((isFinite(x) && x > 0) ? chpushB2cNoShipPrice(x).toFixed(2) : '');

                // High Shipping channels = Aliexpress price + Shipping Master Diff (Ship BB − Ship)
                const diff = chpushShipDiff();
                if (diff != null) {
                    const hsVal = (isFinite(x) && x > 0) ? Math.max(0, x + diff).toFixed(2) : '';
                    typeInputs('high shipping').val(hsVal);
                }
            }

            const $inputs = $(this).closest('table').find('.chpush-input');
            if (!$inputs.length || !$inputs.first().is(this)) return;
            const v = $(this).val();
            $inputs.not(this).val(v);
            // Typing the B2B column price also autofills C2C with the same price
            if (String($(this).closest('.chpush-card').attr('data-type') || '').toLowerCase() === 'b2b') {
                typeInputs('c2c').val(v);
            }
        });

        $(document).on('click', '#modal-channels-push-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            renderChannelsPushModal();
            const el = document.getElementById('ovl30ChannelsPushModal');
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
        });

        // Channels Master name → SKU-modal marketplace keys that /cvr-master-save-suggested-data can store
        const CHSAVE_SUPPORTED = new Set([
            'amazon', 'fba', 'ebay', 'ebay1', 'ebay2', 'ebay3', 'ebaytwo', 'ebaythree', 'temu', 'temu2', 'doba', 'walmart',
            'tiktok', 'tiktok2', 'bestbuy', 'bestbuyusa', 'macy', 'macys', 'reverb', 'topdawg', 'shein', 'faire',
            'aliexpress', 'ppower', 'purchasingpower', 'purchase', 'shopify', 'shopifyb2c', 'sb2c', 'shopifyb2b', 'sb2b',
            // no price API — SPRICE is saved on the channel's own store (e.g. depop_pricing)
            'pls', 'newegg', 'wayfair', 'temu3', 'temu 3', 'alibaba', 'cjdropshipping', 'b2b', 'depop', 'vinted', 'instagramshop', 'instagram shop', 'mercariwship', 'mercari w ship', 'mercariwoship',
            'mercari w/o ship', 'fbmarketplace', 'fb marketplace'
        ]);

        // Same list ignoring spaces / punctuation: a row named "TikTok 2" or "Mercari w/o ship" must match 'tiktok2' / 'mercariwoship'.
        // (The exact-match check silently skipped TikTok 2 — its SPRICE never reached /tiktok-two pricing from the SPRICE $ box.)
        const CHSAVE_SUPPORTED_COMPACT = new Set(Array.from(CHSAVE_SUPPORTED).map(function(k) {
            return String(k).replace(/[^a-z0-9]/g, '');
        }));
        function chsaveIsSupported(mp) {
            const lower = String(mp || '').toLowerCase().trim();
            if (!lower) return false;
            return CHSAVE_SUPPORTED.has(lower) || CHSAVE_SUPPORTED_COMPACT.has(lower.replace(/[^a-z0-9]/g, ''));
        }

        /** idle | busy | ok (green tick) | fail (red alert triangle) for a Channels-modal push button. */
        function chpushSetBtnState($btn, state, msg) {
            if (!$btn || !$btn.length) return;
            const pushable = String($btn.attr('data-pushable')) === '1';
            $btn.removeClass('btn-primary btn-success btn-danger');
            if (state === 'busy') {
                $btn.addClass('btn-primary').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
            } else if (state === 'ok') {
                $btn.addClass('btn-success').prop('disabled', !$btn.hasClass('chpush-col-btn'))
                    .attr('title', msg || 'Pushed').html('<i class="fas fa-check"></i>');
            } else if (state === 'fail') {
                $btn.addClass('btn-danger').prop('disabled', false)
                    .attr('title', (msg || 'Push failed') + ' — click to retry').html('<i class="fas fa-exclamation-triangle"></i>');
            } else {
                $btn.addClass('btn-primary').prop('disabled', !pushable).html('<i class="fas fa-upload"></i>');
            }
        }

        // ---- Background-safe push jobs -------------------------------------------------------------
        // A job keeps running when the Channels modal (or the SKU modal) is closed: everything it needs is
        // snapshotted when it starts and its progress lives in this registry, not in the modal's DOM.
        const chpushRegistry = {};   // sku -> { rows: { channel: {state,msg,price} }, cols: { type: {state,msg} } }
        const chpushRunning = {};    // sku -> number of running jobs
        // done = finished (pushed + failed), ok = pushed, fail = failed; waiting = total - done
        const chpushBg = { jobs: 0, done: 0, ok: 0, fail: 0, total: 0, sku: '', sending: 0 }; // sending = jobs not yet handed to the server
        /** Count one finished push (success or failure) for the floating progress badge. */
        function chpushBgCount(ok) {
            chpushBg.done++;
            if (ok) chpushBg.ok++; else chpushBg.fail++;
            chpushBgUpdate();
        }
        let chpushRenderedSku = '';
        const CHPUSH_ALL_HTML = '<i class="fas fa-upload me-1"></i> Push All';

        function chpushReg(sku) {
            return chpushRegistry[sku] || (chpushRegistry[sku] = { rows: {}, cols: {} });
        }

        function chpushSetRow(sku, channel, state, msg, price) {
            chpushReg(sku).rows[channel] = { state: state, msg: msg || '', price: price };
            chpushPaint();
        }

        function chpushSetCol(sku, type, state, msg) {
            chpushReg(sku).cols[type] = { state: state, msg: msg || '' };
            chpushPaint();
        }

        /** True when this channel already has `typed` as its pushed price (this session's push, or the stored last push). */
        function chpushIsPushed(channel, typed, regEntry) {
            if (regEntry && regEntry.state === 'ok' && regEntry.price != null && Math.abs(regEntry.price - typed) < 0.005) return true;
            if (regEntry && regEntry.state === 'fail') return false;
            const key = chpushKey(channel);
            const rows = Array.isArray(ovl30ModalData) ? ovl30ModalData : [];
            for (let i = 0; i < rows.length; i++) {
                if (chpushKey(rows[i] && rows[i].marketplace) !== key) continue;
                const pp = parseFloat(rows[i].pushed_price);
                if (!isFinite(pp) || pp <= 0) return false;
                // Temu stores the pushed BASE price, the box shows the Temu SPRICE
                const mp = String(rows[i].marketplace || '').toLowerCase().replace(/\s+/g, '');
                const cmp = (mp === 'temu' || mp === 'temu2' || mp === 'temu3') ? temuPushBaseFromSprice(typed) : typed;
                return cmp != null && Math.abs(pp - cmp) < 0.005;
            }
            return false;
        }

        /** Draw registry state onto the open Channels modal (no-op while it is closed / shows another SKU). */
        function chpushPaint() {
            const sku = chpushRenderedSku;
            if (!sku || !$('#chpush-body .chpush-card').length) return;
            const reg = chpushReg(sku);
            $('#chpush-body tr[data-channel]').each(function() {
                const $tr = $(this);
                const ch = String($tr.attr('data-channel'));
                const e = reg.rows[ch];
                const $btn = $tr.find('.chpush-btn');
                // Price text: green = pushed, red = not pushed
                const typedNow = parseOvl30PushPrice($tr.find('.chpush-input').val());
                $tr.find('.chpush-input')
                    .toggleClass('chpush-pushed', typedNow != null && chpushIsPushed(ch, typedNow, e))
                    .toggleClass('chpush-notpushed', typedNow != null && !chpushIsPushed(ch, typedNow, e));
                if (!e) { chpushSetBtnState($btn, 'idle'); return; }
                if (e.state === 'busy') { chpushSetBtnState($btn, 'busy'); return; }
                // tick / triangle only stay while the typed price is still the one that was pushed
                const typed = parseOvl30PushPrice($tr.find('.chpush-input').val());
                if (typed == null || e.price == null || Math.abs(typed - e.price) >= 0.005) {
                    delete reg.rows[ch];
                    chpushSetBtnState($btn, 'idle');
                    return;
                }
                chpushSetBtnState($btn, e.state, e.msg);
            });
            $('#chpush-body .chpush-col-btn').each(function() {
                const $colBtn = $(this);
                const $card = $colBtn.closest('.chpush-card');
                const type = String($card.attr('data-type') || '');
                const e = reg.cols[type];
                if (!e) { chpushSetBtnState($colBtn, 'idle'); return; }
                if (e.state === 'busy') { chpushSetBtnState($colBtn, 'busy'); return; }
                if ($card.find('.chpush-btn[data-pushable="1"]').not('.btn-success, .btn-danger').length) {
                    delete reg.cols[type];
                    chpushSetBtnState($colBtn, 'idle');
                    return;
                }
                chpushSetBtnState($colBtn, e.state, e.msg);
            });
            const $all = $('#chpush-all-btn');
            if ((chpushRunning[sku] || 0) > 0) {
                $all.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Pushing...');
            } else {
                $all.prop('disabled', false).html(CHPUSH_ALL_HTML);
            }
        }

        /** Floating progress badge — visible while pushes run after the modal is closed. */
        function chpushBgUpdate() {
            let $b = $('#chpush-bg-badge');
            if (!chpushBg.jobs) { $b.remove(); return; }
            if (!$b.length) {
                $b = $('<div id="chpush-bg-badge"></div>').css({
                    position: 'fixed', right: '16px', bottom: '16px', zIndex: 2100, padding: '8px 14px',
                    background: '#0d6efd', color: '#fff', borderRadius: '8px', fontSize: '13px',
                    boxShadow: '0 4px 14px rgba(0,0,0,.25)'
                }).appendTo('body');
            }
            const waiting = Math.max(0, chpushBg.total - chpushBg.done);
            $b.html('<i class="fas fa-spinner fa-spin me-2"></i>Pushing prices… <b>' + chpushBg.ok + '/' + chpushBg.total + ' pushed</b>'
                + (chpushBg.fail ? ' · <span style="color:#ffd1d1;">' + chpushBg.fail + ' failed</span>' : '')
                + (waiting ? ' · ' + waiting + ' waiting' : '')
                + ' <small style="opacity:.8">(' + chpushEsc(chpushBg.sku) + ')</small>');
        }

        // Only while prices are being saved / handed to the server. Once the server has the job it pushes in the
        // background, so refreshing the page is safe.
        window.addEventListener('beforeunload', function(e) {
            if (chpushBg.sending > 0) {
                e.preventDefault();
                e.returnValue = 'Prices are still being saved and sent to the server. Wait a moment before leaving.';
            }
        });

        /** Snapshot of every changed channel price that should be saved for next time. */
        function chpushCollectSaveJobs() {
            const jobs = [];
            $('#chpush-body tr[data-channel]').each(function() {
                const $chTr = $(this);
                const price = parseOvl30PushPrice($chTr.find('.chpush-input').val());
                if (price == null) return;
                const $row = chpushFindRow($chTr.attr('data-channel'));
                // No SKU-modal row for this channel: save by the channel's own key (every input must be stored)
                const mp = $row ? String($row.attr('data-marketplace') || '') : chpushKey($chTr.attr('data-channel'));
                if (!chsaveIsSupported(mp)) return;
                const current = chpushSavedSprice($chTr.attr('data-channel'), $row);
                if (current != null && Math.abs(current - price) < 0.005) return; // already saved with this value
                jobs.push({ $row: $row, mp: mp, price: price });
            });
            return jobs;
        }

        /** Save the snapshot sequentially (explicit SKU, so it is safe even after the modal moved on). */
        function chpushRunSaves(sku, jobs, applySiblings) {
            const dfd = $.Deferred();
            let idx = 0, saved = 0, failed = 0;
            (function next() {
                if (idx >= jobs.length) { dfd.resolve({ saved: saved, failed: failed }); return; }
                const j = jobs[idx++];
                if (!j.$row) {
                    // Channel without a SKU-modal row: store the price straight through the save endpoint
                    $.ajax({
                        url: '/cvr-master-save-suggested-data', method: 'POST',
                        data: { sku: sku, marketplace: j.mp, sprice: j.price, apply_siblings: 0, _token: '{{ csrf_token() }}' }
                    }).done(function(res) {
                        if (res && res.success === false) { failed++; return; }
                        saved++;
                        // keep the modal's own data in step, otherwise reopening the Channels modal shows the OLD saved price
                        if (String(getModalPrimarySku() || '') === sku) {
                            const k = chpushKey(j.mp);
                            ovl30ModalData.forEach(function(item) {
                                if (chpushKey(item && item.marketplace) === k) item.sprice = j.price;
                            });
                        }
                    }).fail(function() { failed++; }).always(next);
                    return;
                }
                saveModalSpriceForRow(j.$row, j.price, function(ok) {
                    if (ok) {
                        saved++;
                        if (String(getModalPrimarySku() || '') === sku) {
                            j.$row.find('.editable-sprice').val(j.price.toFixed(2)).trigger('input');
                            ovl30ModalData.forEach(function(item) {
                                if (String(item.marketplace || '') === j.mp) item.sprice = j.price;
                            });
                        }
                    } else {
                        failed++;
                    }
                    next();
                }, { sku: sku, applySiblings: applySiblings });
            })();
            return dfd.promise();
        }

        /** Every channel box with a price > 0 (saved or not): what the siblings must get when the SPRICE $ ✓ is clicked. */
        function chpushCollectAllPrices() {
            const out = [];
            $('#chpush-body tr[data-channel]').each(function() {
                const $chTr = $(this);
                const price = parseOvl30PushPrice($chTr.find('.chpush-input').val());
                if (price == null) return;
                const $row = chpushFindRow($chTr.attr('data-channel'));
                const mp = $row ? String($row.attr('data-marketplace') || '') : chpushKey($chTr.attr('data-channel'));
                if (!chsaveIsSupported(mp)) return;
                out.push({ mp: mp, price: price });
            });
            return out;
        }

        /** Other SKUs under the same parent (INV 0 included) — the ones the SPRICE $ ✓ must update when Siblings is ticked. */
        function chpushSiblingSkusFor(sku) {
            const me = String(sku || '').trim().toUpperCase();
            const seen = {};
            return (modalSiblingSkus || []).map(function(s) { return String(s || '').trim(); }).filter(function(s) {
                const u = s.toUpperCase();
                if (!s || u === me || u === 'NOT LISTED' || seen[u]) return false;
                seen[u] = true;
                return true;
            });
        }

        /** Save every channel price on every sibling SKU (3 siblings at a time, each one channel after the other). */
        function chpushSaveToSiblings(sibSkus, prices) {
            const dfd = $.Deferred();
            let saved = 0, failed = 0, next = 0, active = 0;
            const total = sibSkus.length * prices.length;
            if (!total) { dfd.resolve({ saved: 0, failed: 0, total: 0 }); return dfd.promise(); }
            function worker() {
                if (next >= sibSkus.length) {
                    if (active === 0) dfd.resolve({ saved: saved, failed: failed, total: total });
                    return;
                }
                const sibSku = sibSkus[next++];
                let pi = 0;
                active++;
                (function step() {
                    if (pi >= prices.length) { active--; worker(); return; }
                    const p = prices[pi++];
                    saveSpriceForSkuMarketplace(sibSku, p.mp, p.price, {}, function(ok) {
                        if (ok) saved++; else failed++;
                        step();
                    });
                })();
            }
            for (let k = 0; k < 3; k++) worker();
            return dfd.promise();
        }

        /**
         * Save every channel price, then push the targets one by one — in the background.
         * opts.colType: column whose header button started the job.
         * opts.siblingSkus + opts.siblingPrices: SPRICE $ ✓ with Siblings ticked — every sibling SKU gets the same SPRICE saved
         *   on every channel (even when the main SKU already had that value) and the push goes to the siblings too.
         */
        function chpushStartJob(targets, opts) {
            opts = opts || {};
            if (!targets.length) return;
            const sku = String(getModalPrimarySku() || targets[0].sku || '');
            // Siblings ticked: EVERY sibling SKU gets its own save + push of the same channels in this one click, at this price
            // + the "+$ SPRICE" amount (7.44 + 0.01 → siblings 7.45). They are handled here (tracked, one by one by the server queue),
            // so the server-side "copy the same price to siblings" is switched off for this job.
            const sibsOn = isModalSiblingsApply();
            const sibSkus = Array.isArray(opts.siblingSkus) ? opts.siblingSkus : (sibsOn ? chpushSiblingSkusFor(sku) : []);
            const sibAdd = sibsOn ? siblingsAddAmount() : 0;
            const applySiblings = (sibsOn && !sibSkus.length) ? 1 : 0;
            const sibBasePrices = (opts.siblingPrices && opts.siblingPrices.length)
                ? opts.siblingPrices
                : targets.map(function(t) { return { mp: t.marketplace, price: t.price }; });
            const sibPrices = sibBasePrices
                .filter(function(p) { return p.mp && chsaveIsSupported(p.mp); })
                .map(function(p) { return { mp: p.mp, price: siblingPriceWithAdd(p.price, sibAdd) }; });
            const sibSaveDfd = sibSkus.length
                ? chpushSaveToSiblings(sibSkus, sibPrices)
                : $.Deferred().resolve({ saved: 0, failed: 0, total: 0 }).promise();
            let sibPushOk = 0, sibPushTot = 0;
            const sibErrors = [];
            const saveJobs = chpushCollectSaveJobs();
            // Detached buttons: the push helper may restyle them, the real UI is driven by the registry.
            const jobTargets = targets.map(function(t) {
                return {
                    sku: t.sku, marketplace: t.marketplace, price: t.price, priceTyped: t.price,
                    channel: t.channel, $tr: t.$tr, $btn: $('<button type="button"></button>'),
                    applySiblings: applySiblings
                };
            });

            // Remember every box as it is NOW — the Channels modal can be closed / reopened while the saves + pushes run
            const boxSnap = {};
            $('#chpush-body tr[data-channel]').each(function() {
                boxSnap[String($(this).attr('data-channel'))] = $(this).find('.chpush-input').val();
            });
            if (Object.keys(boxSnap).length) chpushReg(sku).boxes = boxSnap;

            chpushRunning[sku] = (chpushRunning[sku] || 0) + 1;
            chpushBg.jobs++;
            chpushBg.sending++;
            chpushBg.total += jobTargets.length * (1 + sibSkus.length);
            chpushBg.sku = sku;
            chpushBgUpdate();
            jobTargets.forEach(function(t) { chpushReg(sku).rows[t.channel] = { state: 'busy', msg: '', price: t.priceTyped }; });
            if (opts.colType) chpushReg(sku).cols[opts.colType] = { state: 'busy', msg: '' };
            chpushPaint();

            // The siblings' SPRICE is saved before anything is pushed, so every sibling push already has its price in place
            $.when(chpushRunSaves(sku, saveJobs, applySiblings), sibSaveDfd).always(function(saveRes, sibSaveRes) {
                sibSaveRes = sibSaveRes || { saved: 0, failed: 0, total: 0 };
                // Siblings ticked: the other rows' SPRICE $ column follows too (this price + the "+$ SPRICE" amount),
                // saved in each sibling's own box price so it also survives a refresh
                if (sibSkus.length && sibSaveRes.total && sibSaveRes.failed < sibSaveRes.total) {
                    const mainBox = sameSpriceBox[sameBoxKey(sku)];
                    const baseBox = (chpushSameBase && sameBoxKey(chpushSameBase.sku) === sameBoxKey(sku) && chpushSameBase.x > 0)
                        ? chpushSameBase.x
                        : (mainBox && mainBox.price > 0 ? mainBox.price : 0);
                    if (baseBox > 0) {
                        sibSkus.forEach(function(sibSku) { persistSameSpriceBox(sibSku, siblingPriceWithAdd(baseBox, sibAdd)); });
                    }
                }
                if (saveRes && saveRes.failed) {
                    showToast('Could not save the suggested price for ' + saveRes.failed + ' channel(s) of ' + sku, 'error');
                } else {
                    // Doba is never pushed here — make it clear its price was kept in the app instead
                    const dobaSaved = saveJobs.filter(function(j) { return isDobaNoPush(j.mp); });
                    if (dobaSaved.length) {
                        showToast('Doba $' + dobaSaved[0].price.toFixed(2) + ' saved in the app (not pushed)', 'success');
                    }
                }
                const okResults = [];
                const errors = [];
                const errorDetails = [];
                const savedOnlyNames = [];
                let lastMsg = '';
                function finish() {
                    chpushRunning[sku] = Math.max(0, (chpushRunning[sku] || 1) - 1);
                    if (!chpushRunning[sku]) { delete chpushReg(sku).boxes; piBoxSetBtnBusy(sku, false); } // table SPRICE $ ✓ ready again
                    chpushBg.jobs = Math.max(0, chpushBg.jobs - 1);
                    if (!chpushBg.jobs) { chpushBg.done = 0; chpushBg.ok = 0; chpushBg.fail = 0; chpushBg.total = 0; }
                    chpushBgUpdate();
                    if (opts.colType) {
                        chpushReg(sku).cols[opts.colType] = errors.length
                            ? { state: 'fail', msg: 'Failed: ' + errors.join(', ') }
                            : { state: 'ok', msg: 'All pushed' };
                    }
                    chpushPaint();
                    piRefreshSkuFailCounts([sku].concat(sibSkus)); // red numbers of the "Push Pending" column
                    if (okResults.length) reloadOvl30ModalAfterPush(okResults);
                    if (String(getModalPrimarySku() || '') === sku) syncSameSpriceBoxFromSaved(); // SPRICE $ box + badges show what was saved
                    const modalOpen = $('#ovl30ChannelsPushModal').hasClass('show');
                    const prefix = modalOpen ? '' : (sku + ': ');
                    const msg = jobTargets.length === 1
                        ? (errors.length ? ('Failed: ' + errorDetails[0]) : (lastMsg || (savedOnlyNames.length ? 'Saved (not pushed)' : 'Price pushed')))
                        : ('Pushed ' + (okResults.length - savedOnlyNames.length) + '/' + jobTargets.length + ' channel(s)'
                            + (savedOnlyNames.length ? ('. Saved only (no API, not pushed): ' + savedOnlyNames.join(', ')) : '')
                            + (errorDetails.length ? '. Failed: ' + errorDetails.join(' | ') : ''));
                    // Siblings: how many sibling SPRICEs were saved / sibling pushes went through (server pushes them with the main SKU)
                    let sibNote = '';
                    let sibBad = false;
                    if (sibSkus.length) {
                        sibNote = ' | Siblings (' + sibSkus.length + (sibAdd !== 0 ? (', ' + (sibAdd > 0 ? '+' : '−') + '$' + Math.abs(sibAdd).toFixed(2) + ' each') : '') + '): SPRICE saved '
                            + (sibSaveRes.total - sibSaveRes.failed) + '/' + sibSaveRes.total
                            + (sibPushTot ? (', pushed ' + sibPushOk + '/' + sibPushTot) : '')
                            + (sibErrors.length ? ('. Failed: ' + sibErrors.slice(0, 4).join(' | ') + (sibErrors.length > 4 ? (' … +' + (sibErrors.length - 4) + ' more (see Push Pending)') : '')) : '');
                        sibBad = sibSaveRes.failed > 0 || sibErrors.length > 0;
                    }
                    showToast(prefix + msg + sibNote, okResults.length && !errors.length && !sibBad ? 'success' : 'error');
                }
                // The server pushes in the background (survives a page refresh); this page just follows the progress
                const mainPush = ovl30PushInBackground(sku, jobTargets, {
                    onAccepted: function() { chpushBg.sending = Math.max(0, chpushBg.sending - 1); },
                    onResult: function(i, result) {
                        const t = jobTargets[i];
                        chpushBgCount(!!result.ok);
                        if (result.ok) {
                            okResults.push(result);
                            lastMsg = result.message || '';
                            if (result.savedOnly) savedOnlyNames.push(t.channel);
                            chpushSetRow(sku, t.channel, 'ok',
                                result.savedOnly ? ('Saved, not pushed — ' + (result.message || '')) : (result.message || 'Pushed'), t.priceTyped);
                        } else {
                            errors.push(t.channel);
                            errorDetails.push(t.channel + ' — ' + String(result.message || 'failed').slice(0, 140));
                            chpushSetRow(sku, t.channel, 'fail', result.message, t.priceTyped);
                        }
                    }
                });
                // Every sibling: same channels, price + addition — queued right behind this SKU (server runs them one at a time)
                const sibPushes = sibSkus.map(function(sibSku) {
                    const sibTargets = jobTargets.map(function(t) {
                        return {
                            sku: sibSku, marketplace: t.marketplace, price: siblingPriceWithAdd(t.priceTyped, sibAdd),
                            channel: t.channel, $tr: $(), $btn: $('<button type="button"></button>'), applySiblings: 0
                        };
                    });
                    return ovl30PushInBackground(sibSku, sibTargets, {
                        onResult: function(i, result) {
                            chpushBgCount(!!result.ok);
                            sibPushTot++;
                            if (result.ok) sibPushOk++;
                            else sibErrors.push(sibSku + ' ' + sibTargets[i].channel + ' — ' + String(result.message || 'failed').slice(0, 100));
                        }
                    });
                });
                $.when.apply($, [mainPush].concat(sibPushes)).always(finish);
            });
        }

        /** Build targets for every pushable channel row inside $scope with a price > 0. */
        function chpushCollectTargets($scope) {
            const targets = [];
            $scope.find('tr[data-channel]').each(function() {
                if (isDobaNoPush($(this).attr('data-channel'))) return; // Doba: column / Push All never push it
                const t = chpushTargetFor($(this));
                if (t) targets.push(t);
            });
            return targets;
        }

        /**
         * Doba is never pushed in bulk / Push All. Its price must still end up in the app: save every changed Channels price
         * (Doba included) without pushing. Used when nothing is pushable; shows noneMsg only when there was nothing to save either.
         */
        function chpushSaveOnlyOrToast(noneMsg) {
            const sku = String(getModalPrimarySku() || '');
            const jobs = chpushCollectSaveJobs();
            if (!sku || !jobs.length) { showToast(noneMsg, 'error'); return; }
            const names = jobs.map(function(j) { return j.mp + ' $' + j.price.toFixed(2); }).join(', ');
            chpushRunSaves(sku, jobs, isModalSiblingsApply() ? 1 : 0).always(function(res) {
                if (res && res.failed) showToast('Could not save ' + res.failed + ' price(s) in the app', 'error');
                else showToast('Saved in the app (not pushed): ' + names, 'success');
            });
        }

        // Editing a price (or autofill from another price) resets tick / triangle so it can be pushed again
        $(document).on('input', '#ovl30ChannelsPushModal .chpush-input', function() {
            chpushPaint();
            chpushAutoSaveSoon(900); // typed / autofilled prices are saved without pushing
        });

        // ---- Auto-save: every edited channel price is stored as that channel's SPRICE (no push) ----
        let chpushAutoSaveTimer = null;
        let chpushAutoSaving = false;
        function chpushAutoSaveSoon(ms) {
            clearTimeout(chpushAutoSaveTimer);
            chpushAutoSaveTimer = setTimeout(chpushAutoSaveNow, ms || 900);
        }
        function chpushAutoSaveNow() {
            if (chpushAutoSaving) { chpushAutoSaveSoon(500); return; }
            const sku = String(chpushRenderedSku || '');
            if (!sku || sku !== String(getModalPrimarySku() || '') || !$('#ovl30ChannelsPushModal').hasClass('show')) return;
            const jobs = chpushCollectSaveJobs();
            if (!jobs.length) return;
            const $note = $('#chpush-save-note');
            chpushAutoSaving = true;
            $note.removeClass('text-danger').addClass('text-success').text('Saving…');
            chpushRunSaves(sku, jobs, 0).always(function(res) {
                chpushAutoSaving = false;
                if (res && res.failed) {
                    $note.removeClass('text-success').addClass('text-danger').text('Could not save ' + res.failed + ' price(s)');
                } else {
                    $note.text('Saved ' + ((res && res.saved) || 0) + ' price(s)');
                    setTimeout(function() { if (!chpushAutoSaving) $note.text(''); }, 4000);
                }
            });
        }

        // ---- Red alert on the pricing page while any channel push is pending ----
        let piPendingTimer = null;
        function piPendingRefreshSoon() {
            clearTimeout(piPendingTimer);
            piPendingTimer = setTimeout(piPendingRefresh, 1500);
        }
        function piPendingRender(res) {
            const $a = $('#pi-pending-alert');
            const n = (res && res.count) || 0;
            if (!n) { $a.hide(); return; }
            $('#pi-pending-alert-text').text(n + ' channel price push' + (n > 1 ? 'es are' : ' is') + ' NOT pushed yet ('
                + res.skus + ' SKU' + (res.skus > 1 ? 's' : '') + ') — retried every hour, alert sent to software5@5core.com');
            $a.attr('title', $('#pi-pending-alert-text').text()).css('display', 'inline-flex');
            const $b = $('#pi-pending-body');
            if ($b.length) {
                $b.html((res.items || []).map(function(r) {
                    return '<tr><td class="fw-semibold">' + chpushEsc(r.sku) + '</td><td>' + chpushEsc(r.channel) + '</td>'
                        + '<td class="text-end">$' + Number(r.price).toFixed(2) + '</td>'
                        + '<td class="text-center">' + (r.attempts || 0) + (r.status === 'failed' ? ' <span class="badge bg-dark">gave up</span>' : '') + '</td>'
                        + '<td class="text-nowrap" title="' + chpushEsc(r.last_attempt_at || '') + '">' + ovl30HistoryDateLabel(r.last_attempt_at) + '</td>'
                        + '<td class="text-danger small">' + chpushEsc(String(r.error || 'Not pushed').slice(0, 400)) + '</td>'
                        + '<td><button type="button" class="btn btn-sm btn-outline-danger pi-pending-retry" data-id="' + r.id + '"><i class="fas fa-redo"></i></button></td></tr>';
                }).join(''));
            }
        }
        function piPendingRefresh() {
            return $.getJSON('/price-push-pending').done(piPendingRender);
        }
        function piPendingRetry(id, $btn) {
            if ($btn) $btn.prop('disabled', true);
            $.ajax({
                url: '/price-push-pending/retry', method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: id ? { id: id } : {}
            }).done(function(r) {
                showToast('Retried ' + (r.tried || 0) + ', pushed ' + (r.ok || 0), (r.ok || 0) > 0 ? 'success' : 'error');
            }).always(function() {
                if ($btn) $btn.prop('disabled', false);
                piPendingRefresh();
            });
        }
        $(document).on('click', '#pi-pending-alert', function() {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('piPendingModal')).show();
        });
        // ---- Hist column: red "channels not updated" count → which channels + why ----
        let piSkuFailCtx = { sku: '', parent: '' };
        /** last_error may be JSON ({"errors":[...]} / {"message":..}) — show the readable part. */
        function piFailReason(raw) {
            let s = String(raw || '').trim();
            if (!s) return 'Not pushed';
            try {
                const j = JSON.parse(s);
                if (j && Array.isArray(j.errors) && j.errors.length) s = j.errors.join('; ');
                else if (j && (j.message || j.error)) s = String(j.message || j.error);
            } catch (e) { /* plain text */ }
            return s.length > 300 ? s.slice(0, 300) + '…' : s;
        }
        function piSkuFailSkus() {
            if (Array.isArray(piSkuFailCtx.skus) && piSkuFailCtx.skus.length) return piSkuFailCtx.skus;
            if (piSkuFailCtx.sku) return [piSkuFailCtx.sku];
            return (Array.isArray(fullDataset) ? fullDataset : []).filter(function(r) {
                return r && r.is_parent_summary !== true && String(r.parent || '') === piSkuFailCtx.parent;
            }).map(function(r) { return String(r.sku || ''); }).filter(Boolean);
        }
        /** Keep the red numbers in the table in step with the server (child row + its parent summary). */
        function piSyncFailCounts(items) {
            if (typeof table === 'undefined' || !table) return;
            const per = {};
            (items || []).forEach(function(r) { const k = String(r.sku || '').toUpperCase(); per[k] = (per[k] || 0) + 1; });
            const asked = piSkuFailSkus();
            const parents = {};
            table.getRows().forEach(function(row) {
                const d = row.getData() || {};
                if (d.is_parent_summary === true) return;
                const k = String(d.sku || '').toUpperCase();
                if (asked.some(function(a) { return a.toUpperCase() === k; })) {
                    const n = per[k] || 0;
                    if (n !== (parseInt(d.push_failed_count, 10) || 0)) row.update({ push_failed_count: n });
                    parents[String(d.parent || '')] = true;
                }
            });
            table.getRows().forEach(function(row) {
                const d = row.getData() || {};
                if (d.is_parent_summary !== true || !parents[String(d.parent || '')]) return;
                let sum = 0;
                table.getRows().forEach(function(c) {
                    const cd = c.getData() || {};
                    if (cd.is_parent_summary !== true && String(cd.parent || '') === String(d.parent || '')) sum += parseInt(cd.push_failed_count, 10) || 0;
                });
                row.update({ push_failed_count: sum });
            });
            updatePushPendingHeaderCount();
        }
        function piSkuFailLoad() {
            const skus = piSkuFailSkus();
            const $b = $('#piSkuFailBody');
            if (!skus.length) { $b.html('<tr><td colspan="8" class="text-center text-muted py-3">No SKUs</td></tr>'); return; }
            $.getJSON('/price-push-pending', { skus: skus }).done(function(res) {
                const items = (res && res.items) || [];
                piSyncFailCounts(items);
                if (!items.length) {
                    $b.html('<tr><td colspan="8" class="text-center text-success py-3"><i class="fas fa-check-circle me-1"></i>All channels are updated</td></tr>');
                    return;
                }
                $b.html(items.map(function(r) {
                    return '<tr><td class="fw-semibold text-nowrap">' + chpushEsc(r.sku) + '</td>'
                        + '<td class="text-nowrap">' + chpushEsc(r.channel) + '</td>'
                        + '<td class="text-end">$' + Number(r.price).toFixed(2) + '</td>'
                        + '<td class="text-center">' + (r.attempts || 0) + (r.status === 'failed' ? ' <span class="badge bg-dark">gave up</span>' : '') + '</td>'
                        + '<td class="text-nowrap small" title="' + chpushEsc(r.last_attempt_at || '') + '">' + ovl30HistoryDateLabel(r.last_attempt_at) + '</td>'
                        + '<td class="text-danger small">' + chpushEsc(piFailReason(r.error)) + '</td>'
                        + '<td class="text-center text-nowrap" title="' + chpushEsc(r.action_note || '') + '">'
                        + (r.action === 'done'
                            ? '<span class="badge bg-success">Done</span>'
                            : '<span class="badge bg-warning text-dark">Awaited</span>') + '</td>'
                        + '<td><button type="button" class="btn btn-sm btn-outline-danger pi-skufail-retry" data-id="' + r.id + '" title="Retry now"><i class="fas fa-redo"></i></button></td></tr>';
                }).join(''));
            }).fail(function() {
                $b.html('<tr><td colspan="8" class="text-center text-danger py-3">Could not load the failed channels</td></tr>');
            });
        }
        $(document).on('click', '.pi-skufail-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            piSkuFailCtx = { sku: String($(this).attr('data-sku') || ''), parent: String($(this).attr('data-parent') || '') };
            $('#piSkuFailTitle').text(piSkuFailCtx.sku || ('parent ' + piSkuFailCtx.parent));
            $('#piSkuFailBody').html('<tr><td colspan="8" class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin me-1"></i>Loading…</td></tr>');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('piSkuFailModal')).show();
            piSkuFailLoad();
        });
        $(document).on('click', '.pi-skufail-retry', function() {
            const $btn = $(this).prop('disabled', true);
            $.ajax({
                url: '/price-push-pending/retry', method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { id: $btn.data('id') }
            }).done(function(r) {
                showToast('Retried ' + (r.tried || 0) + ', pushed ' + (r.ok || 0), (r.ok || 0) > 0 ? 'success' : 'error');
            }).always(function() { piSkuFailLoad(); piPendingRefresh(); });
        });
        /** After a push job: refresh the red number of that SKU in the table. */
        /** Same for several SKUs at once (the SKU + its siblings after a one-click push). */
        function piRefreshSkuFailCounts(skus) {
            skus = (skus || []).map(function(s) { return String(s || '').trim(); }).filter(Boolean);
            if (!skus.length) return;
            const keep = piSkuFailCtx;
            piSkuFailCtx = { sku: '', parent: '', skus: skus };
            $.getJSON('/price-push-pending', { skus: skus }).done(function(res) { piSyncFailCounts((res && res.items) || []); })
                .always(function() { piSkuFailCtx = keep; });
        }
        function piRefreshSkuFailCount(sku) {
            sku = String(sku || '');
            if (!sku) return;
            const keep = piSkuFailCtx;
            piSkuFailCtx = { sku: sku, parent: '' };
            $.getJSON('/price-push-pending', { skus: [sku] }).done(function(res) { piSyncFailCounts((res && res.items) || []); })
                .always(function() { piSkuFailCtx = keep; });
        }
        $(document).on('click', '.pi-pending-retry', function() { piPendingRetry($(this).data('id'), $(this)); });
        $(document).on('click', '#pi-pending-retry-all', function() { piPendingRetry(null, $(this)); });
        piPendingRefresh();
        setInterval(piPendingRefresh, 60000);

        // Push a single channel
        $(document).on('click', '#ovl30ChannelsPushModal .chpush-btn', function(e) {
            e.preventDefault();
            const $chTr = $(this).closest('tr');
            const target = chpushTargetFor($chTr);
            if (!target) {
                showToast('Cannot push — enter a suggested price greater than 0', 'error');
                $chTr.find('.chpush-input').focus();
                return;
            }
            if (!confirm('Push price $' + target.price.toFixed(2) + ' to ' + target.channel
                + ' for SKU: ' + target.sku + siblingsApplyLabel() + '?')) {
                return;
            }
            chpushStartJob([target], {});
        });

        // Push every channel in one column
        $(document).on('click', '#ovl30ChannelsPushModal .chpush-col-btn', function(e) {
            e.preventDefault();
            const $colBtn = $(this);
            if ($colBtn.prop('disabled')) return;
            const $card = $colBtn.closest('.chpush-card');
            const type = String($card.attr('data-type') || '');
            const targets = chpushCollectTargets($card);
            if (!targets.length) {
                chpushSaveOnlyOrToast('No ' + type + ' channels have a pushable suggested price (> 0)');
                return;
            }
            if (!confirm('Push ' + type + ' to ' + targets.length + ' channel(s)' + siblingsApplyLabel() + '?\n\n'
                + targets.map(function(t) { return t.channel + ' $' + t.price.toFixed(2); }).join(', '))) {
                return;
            }
            chpushStartJob(targets, { colType: type });
        });

        // Push all channels together (every channel with a pushable suggested price)
        $(document).on('click', '#chpush-all-btn', function(e) {
            e.preventDefault();
            if ($(this).prop('disabled')) return;
            const targets = chpushCollectTargets($('#chpush-body'));
            if (!targets.length) {
                chpushSaveOnlyOrToast('No channels have a pushable suggested price (> 0)');
                return;
            }
            if (!confirm('Push to ' + targets.length + ' channel(s)' + siblingsApplyLabel() + '?\n\n'
                + targets.map(function(t) { return t.channel + ' $' + t.price.toFixed(2); }).join(', '))) {
                return;
            }
            chpushStartJob(targets, {});
        });

        // ==================== LMP COMPETITORS MODAL ====================

        let lmpModalCache = { sku: '', rows: [], filter: 'all', showAdd: false };
        // draftPrice/draftLink hold typed values so re-renders don't wipe direct input
        let lmpEditState = null; // { id, channel, extId, origPrice, origLink, draftPrice, draftLink, draftExtId }

        function resetLmpEditState() {
            lmpEditState = null;
        }

        function parseLmpPriceInput(raw) {
            if (raw == null) return NaN;
            const cleaned = String(raw).replace(/[$,\s]/g, '').trim();
            if (cleaned === '') return NaN;
            return parseFloat(cleaned);
        }

        function syncLmpEditDraftFromForm() {
            if (!lmpEditState) return;
            lmpEditState.draftPrice = $('#lmpAddPrice').val();
            lmpEditState.draftLink = $('#lmpAddLink').val();
            if ($('#lmpAddShip').length) {
                lmpEditState.draftShip = $('#lmpAddShip').val();
            }
            if ($('#lmpAddId').length) {
                lmpEditState.draftExtId = $('#lmpAddId').val();
            }
        }

        function applyLmpEditFormState() {
            const $form = $('#lmpAddForm');
            if (!$form.length) return;
            const isEdit = !!lmpEditState;
            const ch = isEdit
                ? lmpEditState.channel
                : (($('#lmpAddChannel').val() || lmpModalCache.filter || 'amazon').toLowerCase());
            const labelMap = { amazon: 'Amz', ebay: 'eBay', google: 'Google', bestbuy: 'BestBuy', macy: 'Macy', reverb: 'Reverb', temu: 'Temu', aliexpress: 'AliExpress', tiktok: 'TikTok' };
            const label = labelMap[ch] || ch;
            const $box = $form.closest('.lmp-add-form-box');
            $box.find('strong').html(
                isEdit
                    ? '<i class="fas fa-edit text-warning me-1"></i>Edit ' + label + ' LMP'
                    : '<i class="fas fa-plus-circle text-success me-1"></i>Add ' + label + ' LMP'
            );
            $('#lmpEditId').val(isEdit ? String(lmpEditState.id) : '');
            $('#lmpFormChannel').val(ch);
            $('#lmpAddChannel').val(ch);
            if (isEdit) {
                $('#lmpAddChannel').prop('disabled', true);
                // Prefer draft (what user typed) over original row values
                const priceVal = lmpEditState.draftPrice != null && lmpEditState.draftPrice !== ''
                    ? lmpEditState.draftPrice
                    : (lmpEditState.origPrice != null ? Number(lmpEditState.origPrice).toFixed(2) : '');
                const linkVal = lmpEditState.draftLink != null
                    ? lmpEditState.draftLink
                    : (lmpEditState.origLink || '');
                const extVal = lmpEditState.draftExtId != null
                    ? lmpEditState.draftExtId
                    : (lmpEditState.extId || '');
                $('#lmpAddPrice').val(priceVal);
                $('#lmpAddLink').val(linkVal);
                if ($('#lmpAddShip').length) {
                    const shipVal = lmpEditState.draftShip != null && lmpEditState.draftShip !== ''
                        ? lmpEditState.draftShip
                        : (lmpEditState.origDelivery != null && lmpEditState.origDelivery !== ''
                            ? Number(lmpEditState.origDelivery).toFixed(2)
                            : '0.00');
                    $('#lmpAddShip').val(shipVal);
                }
                if ($('#lmpAddId').length) {
                    $('#lmpAddId').val(extVal);
                }
                $('#lmpAddSubmitBtn').removeClass('btn-success').addClass('btn-warning')
                    .html('<i class="fas fa-save me-1"></i>Update');
                $('#lmpCancelEditBtn').removeClass('d-none');
            } else {
                $('#lmpAddChannel').prop('disabled', false);
                $('#lmpAddSubmitBtn').removeClass('btn-warning').addClass('btn-success')
                    .html('<i class="fas fa-plus me-1"></i>Add');
                $('#lmpCancelEditBtn').addClass('d-none');
            }
        }

        function enterLmpEditMode(row) {
            if (!row || !row.id) return;
            const priceStr = row.price != null && row.price !== '' ? String(row.price) : '';
            const shipNum = parseFloat(row.delivery != null ? row.delivery : (row.shipCost != null ? row.shipCost : 0));
            const shipStr = (!isNaN(shipNum) && shipNum >= 0) ? String(shipNum) : '0';
            lmpEditState = {
                id: row.id,
                channel: row.channel,
                extId: row.extId || '',
                origPrice: row.price,
                origLink: row.link || '',
                origDelivery: !isNaN(shipNum) ? shipNum : 0,
                sourceSku: row.sourceSku || row.sku || '',
                draftPrice: priceStr,
                draftLink: row.link || '',
                draftShip: shipStr,
                draftExtId: row.extId || '',
            };
            lmpModalCache.filter = row.channel;
            lmpModalCache.showAdd = true;
            $('#lmpModal').data('lmp-filter', row.channel);
            renderLmpMergedTable();
            setTimeout(function() {
                const el = document.getElementById('lmpAddPrice');
                if (el) {
                    el.focus();
                    el.select();
                }
            }, 0);
        }

        /** Channels that support live SerpApi LMP Pull (same as amazon/ebay pricing tabulators). */
        const LMP_PULLABLE_CHANNELS = ['amazon', 'ebay', 'google'];

        function updateLmpPullBtnTitle(filter) {
            const $btn = $('#lmpPullApiBtn');
            if (!$btn.length) return;
            const ch = String(filter || 'all').toLowerCase();
            if (ch === 'all') {
                $btn.attr('title', 'Pull live LMP for Amz + eBay + Google (SerpApi) — same as pricing tabulators');
            } else if (LMP_PULLABLE_CHANNELS.indexOf(ch) !== -1) {
                $btn.attr('title', 'Pull live ' + ch.charAt(0).toUpperCase() + ch.slice(1) + ' LMP prices from SerpApi');
            } else {
                $btn.attr('title', 'Live Pull is available for Amz, eBay, and Google. Select one of those channels (or All).');
            }
        }

        /** Patch main-table LMP columns after a live Pull. */
        function patchPriceIncreaseLmpFromPull(sku, amazonRes, ebayRes, googleRes) {
            if (!table || !sku) return;
            const key = String(sku).trim().toUpperCase();
            const patch = {};
            if (amazonRes && amazonRes.lowest_price != null && amazonRes.lowest_price > 0) {
                patch.amazon_lmp_price = amazonRes.lowest_price;
            }
            if (ebayRes && ebayRes.lowest_price != null && ebayRes.lowest_price > 0) {
                patch.ebay_lmp_price = ebayRes.lowest_price;
            }
            if (googleRes && googleRes.lowest_price != null && googleRes.lowest_price > 0) {
                patch.google_lmp_price = googleRes.lowest_price;
            }
            if (!Object.keys(patch).length) return;
            patch.lmp_channels = Date.now(); // virtual field: re-renders the "LMP by Channel" cell

            (table.getRows() || []).forEach(function(r) {
                const d = r.getData();
                if (!d || d.is_parent_summary) return;
                if (String(d.sku || '').trim().toUpperCase() !== key) return;
                r.update(patch);
            });
            if (Array.isArray(fullDataset)) {
                fullDataset.forEach(function(row) {
                    if (!row || row.is_parent_summary) return;
                    if (String(row.sku || '').trim().toUpperCase() !== key) return;
                    Object.keys(patch).forEach(function(k) { row[k] = patch[k]; });
                });
            }
        }

        /** Lowest ranked LMP from current modal cache (Amazon = price + paid delivery). */
        function lowestLmpFromModalCache(channel) {
            const ch = String(channel || '').toLowerCase();
            if (!ch || !lmpModalCache || !Array.isArray(lmpModalCache.rows)) return null;
            let lowest = null;
            lmpModalCache.rows.forEach(function(r) {
                if (!r || r.channel !== ch || r.ignored) return;
                const ranked = (typeof lmpRankValue === 'function' ? lmpRankValue(r) : null) || r.price;
                if (ranked > 0 && (lowest == null || ranked < lowest)) lowest = ranked;
            });
            return lowest;
        }

        /** Patch a single *_lmp_price field on the main grid (+ cached dataset) for a SKU. */
        function patchPriceIncreaseLmpField(sku, field, value) {
            if (!sku || !field) return;
            const key = String(sku).trim().toUpperCase();
            const patch = {};
            patch[field] = value;
            patch.lmp_channels = Date.now(); // virtual field: re-renders the "LMP by Channel" cell
            if (table) {
                (table.getRows() || []).forEach(function(r) {
                    const d = r.getData();
                    if (!d || d.is_parent_summary) return;
                    if (String(d.sku || '').trim().toUpperCase() !== key) return;
                    r.update(patch);
                });
            }
            if (Array.isArray(fullDataset)) {
                fullDataset.forEach(function(row) {
                    if (!row || row.is_parent_summary) return;
                    if (String(row.sku || '').trim().toUpperCase() !== key) return;
                    row[field] = value;
                });
            }
        }

        /**
         * After any LMP add / edit / delete / ignore: recompute the channel's lowest LMP from the
         * freshly loaded drawer data and push it to every outer place that shows it
         * (OV L30 breakdown rows for all aliased channels + main grid column) — no page refresh.
         */
        function syncLmpToOuterUi(sku, channel) {
            const ch = String(channel || '').toLowerCase();
            if (!ch) return;
            const lowest = lowestLmpFromModalCache(ch);
            const value = (lowest != null && lowest > 0) ? +Number(lowest).toFixed(2) : null;

            // OV L30 channel names that share this LMP channel
            const ovlAliases = {
                amazon: ['amazon', 'fba'],
                ebay: ['ebay', 'ebay1', 'ebay2', 'ebay3', 'ebaytwo', 'ebaythree'],
                temu: ['temu', 'temu2'],
                tiktok: ['tiktok', 'tiktok2', 'tiktok 2'],
                bestbuy: ['bestbuy', 'bestbuyusa'],
                macy: ['macy', 'macys']
            };
            (ovlAliases[ch] || [ch]).forEach(function(mp) { patchOvl30LmpCell(mp, value); });

            // Main grid column (only channels that have an *_lmp_price column)
            if (['amazon', 'ebay', 'google', 'bestbuy', 'macy', 'reverb', 'temu', 'aliexpress', 'tiktok'].indexOf(ch) !== -1) {
                patchPriceIncreaseLmpField(sku, ch + '_lmp_price', value);
            }
        }

        /**
         * After Pull: refresh open LMP drawer + patch OV L30 LMP cells in place
         * (no page reload, no closing/reopening modals).
         */
        function applyLmpPullResultsToOpenUi(sku, amazonRes, ebayRes, googleRes) {
            patchPriceIncreaseLmpFromPull(sku, amazonRes, ebayRes, googleRes);

            const amz = (amazonRes && amazonRes.lowest_price != null && amazonRes.lowest_price > 0)
                ? +Number(amazonRes.lowest_price).toFixed(2)
                : lowestLmpFromModalCache('amazon');
            const ebay = (ebayRes && ebayRes.lowest_price != null && ebayRes.lowest_price > 0)
                ? +Number(ebayRes.lowest_price).toFixed(2)
                : lowestLmpFromModalCache('ebay');
            const google = (googleRes && googleRes.lowest_price != null && googleRes.lowest_price > 0)
                ? +Number(googleRes.lowest_price).toFixed(2)
                : lowestLmpFromModalCache('google');

            if (amz != null) {
                patchOvl30LmpCell('amazon', amz);
                patchOvl30LmpCell('fba', amz);
            }
            if (ebay != null) {
                // OV L30 channel labels: Ebay1 / Ebay2 / Ebay3
                ['ebay1', 'ebay2', 'ebay3'].forEach(function(mp) {
                    patchOvl30LmpCell(mp, ebay);
                });
            }
            if (google != null) {
                patchOvl30LmpCell('google', google);
            }
        }

        /**
         * Load multi-channel LMP drawer.
         * Pass options.refresh = true to live-fetch Amazon/eBay/Google via SerpApi
         * (same pattern as amazon/ebay tabulator #lmpPullApiBtn → ?refresh=1).
         */
        function loadLmpCompetitorsModal(sku, marketplace, showAddForm, options) {
            options = options || {};
            const refreshFromApi = !!options.refresh;
            resetLmpEditState();
            $('#lmpSku').text(sku);
            (function() {
                // Our product image, top-left of the drawer
                let img = '';
                try {
                    img = (getLmpOurListing(sku, 'amazon') || {}).image || (getLmpOurListing(sku, 'ebay') || {}).image || '';
                } catch (e) { img = ''; }
                if (!img && String(getModalPrimarySku() || '') === String(sku)) img = $('#modal-product-image').attr('src') || '';
                const $oi = $('#lmpOurImage');
                if (img) $oi.attr('src', img).show(); else $oi.hide().removeAttr('src');
            })();
            if (marketplace === 'macys' || marketplace === 'bestbuyusa') {
                marketplace = marketplace === 'macys' ? 'macy' : 'bestbuy';
            }
            if (marketplace === 'tiktok2' || marketplace === 'tiktok 2') {
                marketplace = 'tiktok';
            }

            // On Pull, keep the currently selected channel filter when possible
            let initialFilter;
            if (refreshFromApi && lmpModalCache && lmpModalCache.sku === sku && lmpModalCache.filter) {
                initialFilter = lmpModalCache.filter;
            } else {
                initialFilter = (marketplace === 'amazon' || marketplace === 'ebay' || marketplace === 'google' || marketplace === 'bestbuy' || marketplace === 'macy' || marketplace === 'reverb' || marketplace === 'temu' || marketplace === 'aliexpress' || marketplace === 'tiktok')
                    ? marketplace
                    : 'all';
            }

            // Live Pull only for Amazon / eBay / Google
            if (refreshFromApi) {
                const ch = String(initialFilter || 'all').toLowerCase();
                if (ch !== 'all' && LMP_PULLABLE_CHANNELS.indexOf(ch) === -1) {
                    showToast('Live Pull is available for Amz, eBay, and Google. Select one of those channels (or All).', 'warning');
                    const $btn = $('#lmpPullApiBtn');
                    if ($btn.length) $btn.prop('disabled', false).html('<i class="fas fa-cloud-download-alt"></i> Pull');
                    return;
                }
            }

            const showAdd = (refreshFromApi && lmpModalCache && lmpModalCache.sku === sku)
                ? !!lmpModalCache.showAdd
                : (!!showAddForm || initialFilter !== 'all');
            $('#lmpModal').data('lmp-marketplace', marketplace || null);
            $('#lmpModal').data('lmp-filter', initialFilter);
            $('#lmpModal').data('lmp-show-add', showAdd);
            updateLmpPullBtnTitle(initialFilter);

            // Keep LMP drawer open for both initial load and live Pull (no page/modal reopen)
            const lmpEl = document.getElementById('lmpModal');
            if (lmpEl) {
                const modal = bootstrap.Modal.getOrCreateInstance(lmpEl);
                if (!lmpEl.classList.contains('show')) {
                    modal.show();
                }
            }

            const loadingMsg = refreshFromApi
                ? 'Pulling live LMP prices from SerpApi...'
                : 'Loading competitors...';
            $('#lmpDataList').html('<div class="text-center py-5 text-muted"><div class="spinner-border text-primary me-2"></div>' + loadingMsg + '</div>');

            const refreshAmazon = refreshFromApi && (initialFilter === 'all' || initialFilter === 'amazon');
            const refreshEbay = refreshFromApi && (initialFilter === 'all' || initialFilter === 'ebay');
            const refreshGoogle = refreshFromApi && (initialFilter === 'all' || initialFilter === 'google');

            let amazonData = null;
            let ebayData = null;
            let googleData = null;
            let bestbuyData = null;
            let macyData = null;
            let reverbData = null;
            let temuData = null;
            let aliexpressData = null;
            let tiktokData = null;
            let loaded = 0;
            const totalNeeded = 9;
            let pullHadError = false;

            function tryRender() {
                loaded++;
                if (loaded < totalNeeded) return;

                // Re-render LMP drawer in place with fresh Pull/DB data
                const rows = buildLmpMergedRows(sku, amazonData, ebayData, googleData, bestbuyData, macyData, reverbData, temuData, aliexpressData, tiktokData);
                lmpModalCache = { sku: sku, rows: rows, filter: initialFilter, showAdd: showAdd };
                renderLmpMergedTable();
                updateLmpPullBtnTitle(initialFilter);

                // Cache is now fresh → let callers (add/edit/delete) sync outer UI with real data
                if (typeof options.onLoaded === 'function') {
                    try { options.onLoaded(rows); } catch (e) { console.error('LMP onLoaded failed', e); }
                }

                // Ensure drawer stayed open after DOM rebuild
                if (lmpEl && !lmpEl.classList.contains('show')) {
                    bootstrap.Modal.getOrCreateInstance(lmpEl).show();
                }

                if (refreshFromApi) {
                    if (pullHadError) {
                        showToast('LMP Pull finished with some errors — check the list', 'warning');
                    } else {
                        const labels = [];
                        if (refreshAmazon) labels.push('Amz');
                        if (refreshEbay) labels.push('eBay');
                        if (refreshGoogle) labels.push('Google');
                        showToast('Pulled live LMP for ' + (labels.join(', ') || 'channels') + ' — ' + sku, 'success');
                    }
                    // Update main table + OV L30 LMP cells without page/modal refresh
                    applyLmpPullResultsToOpenUi(sku, amazonData, ebayData, googleData);
                }

                const $btn = $('#lmpPullApiBtn');
                if ($btn.length) {
                    $btn.prop('disabled', false).html('<i class="fas fa-cloud-download-alt"></i> Pull');
                }
            }

            // Always load all channels so filter tabs work; only Amazon/eBay/Google get ?refresh=1
            $.ajax({
                url: '/amazon/competitors',
                method: 'GET',
                data: refreshAmazon ? { sku: sku, refresh: 1 } : { sku: sku },
                timeout: refreshAmazon ? 90000 : 10000,
                success: function(res) {
                    amazonData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    amazonData = null;
                    if (refreshAmazon) pullHadError = true;
                    tryRender();
                }
            });

            $.ajax({
                url: '/ebay-lmp-data',
                method: 'GET',
                data: refreshEbay ? { sku: sku, refresh: 1 } : { sku: sku },
                timeout: refreshEbay ? 300000 : 10000,
                success: function(res) {
                    ebayData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    ebayData = null;
                    if (refreshEbay) pullHadError = true;
                    tryRender();
                }
            });

            $.ajax({
                url: '/google-lmp-data',
                method: 'GET',
                data: refreshGoogle ? { sku: sku, refresh: 1 } : { sku: sku },
                timeout: refreshGoogle ? 90000 : 10000,
                success: function(res) {
                    googleData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    googleData = null;
                    if (refreshGoogle) pullHadError = true;
                    tryRender();
                }
            });

            $.ajax({
                url: '/bestbuy-lmp-data',
                method: 'GET',
                data: { sku: sku },
                timeout: 10000,
                success: function(res) {
                    bestbuyData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    bestbuyData = null;
                    tryRender();
                }
            });

            $.ajax({
                url: '/macy-lmp-data',
                method: 'GET',
                data: { sku: sku },
                timeout: 10000,
                success: function(res) {
                    macyData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    macyData = null;
                    tryRender();
                }
            });

            $.ajax({
                url: '/reverb-lmp-data',
                method: 'GET',
                data: { sku: sku },
                timeout: 10000,
                success: function(res) {
                    reverbData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    reverbData = null;
                    tryRender();
                }
            });

            $.ajax({
                url: '/cvr-master-temu-lmp',
                method: 'GET',
                data: { sku: sku },
                timeout: 10000,
                success: function(res) {
                    temuData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    temuData = null;
                    tryRender();
                }
            });

            $.ajax({
                url: '/aliexpress-lmp/data',
                method: 'GET',
                data: { sku: sku },
                timeout: 10000,
                success: function(res) {
                    aliexpressData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    aliexpressData = null;
                    tryRender();
                }
            });

            $.ajax({
                url: '/tiktok/competitors',
                method: 'GET',
                data: { sku: sku },
                timeout: 10000,
                success: function(res) {
                    tiktokData = res.success && res.competitors ? res : null;
                    tryRender();
                },
                error: function() {
                    tiktokData = null;
                    tryRender();
                }
            });
        }

        // Pull live LMP (Amazon / eBay / Google) — same as pricing tabulators
        $(document).on('click', '#lmpPullApiBtn', function() {
            const sku = (lmpModalCache && lmpModalCache.sku) || $('#lmpSku').text().trim();
            if (!sku) {
                showToast('No SKU selected', 'error');
                return;
            }
            const filter = (lmpModalCache && lmpModalCache.filter)
                || $('#lmpModal').data('lmp-filter')
                || 'all';
            const ch = String(filter || 'all').toLowerCase();
            if (ch !== 'all' && LMP_PULLABLE_CHANNELS.indexOf(ch) === -1) {
                showToast('Live Pull is available for Amz, eBay, and Google. Select one of those channels (or All).', 'warning');
                return;
            }
            const $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Pulling...');
            const marketplace = $('#lmpModal').data('lmp-marketplace') || ch;
            const showAdd = !!(lmpModalCache && lmpModalCache.showAdd);
            loadLmpCompetitorsModal(sku, marketplace === 'all' ? null : marketplace, showAdd, { refresh: true });
        });

        /** Parse shipping $ from LMP delivery text. Free / Prime free → 0. Unknown → null. */
        function parseLmpShipCost(delivery) {
            if (delivery == null || delivery === '') return null;
            // Numeric shipping (eBay shipping_cost from /ebay-tabulator-view)
            if (typeof delivery === 'number' && !isNaN(delivery)) {
                return Math.max(0, delivery);
            }
            const text = String(delivery).trim();
            if (!text) return null;
            if (/^[\d.]+$/.test(text)) {
                const n = parseFloat(text);
                return isNaN(n) ? null : Math.max(0, n);
            }

            const isFree = /\bfree\b/i.test(text)
                || /\bfree\s+(delivery|shipping)\b/i.test(text)
                || (/\bprime\b/i.test(text) && /\bfree\b/i.test(text));
            if (isFree) return 0;

            const amountMatch = text.match(/\$\s*([0-9]+(?:\.[0-9]{1,2})?)/);
            if (amountMatch) {
                const amount = parseFloat(amountMatch[1]);
                if (!isNaN(amount) && amount >= 0) return amount;
            }
            return null;
        }

        /** Amazon competitor Inv/stock from SerpApi (numeric qty or status text). */
        function formatLmpStockCell(row) {
            if (!row || row.channel !== 'amazon') {
                return '<span class="text-muted">-</span>';
            }
            const stockText = row.stock != null ? String(row.stock).trim() : '';
            const qty = row.stock_quantity != null && row.stock_quantity !== ''
                ? parseInt(row.stock_quantity, 10)
                : NaN;
            if (!stockText && !isFinite(qty)) {
                return '<span class="text-muted">-</span>';
            }
            const tip = (stockText || (isFinite(qty) ? String(qty) : '')).replace(/"/g, '&quot;');
            if (isFinite(qty) && qty === 0) {
                return '<span style="color:#dc3545;font-weight:700;" title="' + tip + '">0</span>';
            }
            if (isFinite(qty) && qty > 0) {
                const color = qty <= 5 ? '#dc3545' : (qty <= 20 ? '#ffc107' : '#28a745');
                return '<span style="color:' + color + ';font-weight:700;" title="' + tip + '">' + qty + '</span>';
            }
            if (/\bout\s+of\s+stock\b/i.test(stockText)) {
                return '<span style="color:#dc3545;font-weight:600;" title="' + tip + '">OOS</span>';
            }
            if (/\bin\s+stock\b/i.test(stockText)) {
                return '<span style="color:#28a745;font-weight:600;" title="' + tip + '">In Stock</span>';
            }
            const short = stockText.length > 14 ? stockText.substring(0, 14) + '…' : stockText;
            return '<span style="font-size:10px;" title="' + tip + '">' + short.replace(/</g, '&lt;') + '</span>';
        }

        /** Prefer row.shipCost (eBay), else parse delivery text (Amazon). */
        function getLmpRowShipCost(row) {
            if (!row) return null;
            if (row.shipCost != null && row.shipCost !== '' && !isNaN(parseFloat(row.shipCost))) {
                return Math.max(0, parseFloat(row.shipCost));
            }
            return parseLmpShipCost(row.delivery);
        }

        function formatLmpDelivery(deliveryOrShip, tipText) {
            const ship = (typeof deliveryOrShip === 'number' && !isNaN(deliveryOrShip))
                ? Math.max(0, deliveryOrShip)
                : parseLmpShipCost(deliveryOrShip);
            if (ship === null) {
                return '<span class="text-muted">-</span>';
            }
            if (ship === 0) {
                const tip = String(tipText || deliveryOrShip || 'Free shipping').replace(/"/g, '&quot;');
                return '<span style="color:#28a745;font-weight:600;" title="' + tip + '">0</span>';
            }
            return '<span style="font-weight:600;">$' + ship.toFixed(2) + '</span>';
        }

        /** Price + shipping (P+S). eBay: same as /ebay-tabulator-view Total = price + shipping_cost. */
        function lmpPricePlusShip(row) {
            const price = parseFloat(row.price) || 0;
            if (!(price > 0)) return null;
            if (row.totalPrice != null && parseFloat(row.totalPrice) > 0) {
                return parseFloat(row.totalPrice);
            }
            const ship = getLmpRowShipCost(row);
            if (ship === null) return price;
            return price + ship;
        }

        /**
         * Value used for L1 / channel badge / sort — must match outer OV L30 LMP.
         * Amazon: price + paid delivery (FREE delivery does not add) — same as backend landedPrice().
         * Google: item price. eBay / BestBuy / Macy / Reverb / Temu: landed P+S.
         */
        function lmpRankValue(row) {
            if (!row) return null;
            const ch = String(row.channel || '').toLowerCase();
            const price = parseFloat(row.price) || 0;
            if (!(price > 0)) return null;
            if (ch === 'google') {
                return price;
            }
            // Amazon + marketplaces with ship: FREE → +0, paid delivery → price + ship
            return lmpPricePlusShip(row) || price;
        }

        function lmpChannelIconHtml(channel) {
            if (channel === 'amazon') {
                return '<span class="lmp-channel-icon amazon" title="Amz"><i class="fab fa-amazon"></i></span>';
            }
            if (channel === 'ebay') {
                return '<span class="lmp-channel-icon ebay" title="eBay"><i class="fas fa-gavel"></i></span>';
            }
            if (channel === 'google') {
                return '<span class="lmp-channel-icon google" title="Google"><i class="fab fa-google"></i></span>';
            }
            if (channel === 'temu') {
                return '<span class="lmp-channel-icon temu" title="Temu">T</span>';
            }
            if (channel === 'aliexpress') {
                return '<span class="lmp-channel-icon aliexpress" title="AliExpress">AE</span>';
            }
            if (channel === 'tiktok') {
                return '<span class="lmp-channel-icon tiktok" title="TikTok">TT</span>';
            }
            if (channel === 'bestbuy') {
                return '<span class="lmp-channel-icon bestbuy" title="Best Buy">BB</span>';
            }
            if (channel === 'macy') {
                return '<span class="lmp-channel-icon macy" title="Macy\'s">M</span>';
            }
            if (channel === 'reverb') {
                return '<span class="lmp-channel-icon reverb" title="Reverb">R</span>';
            }
            return '';
        }

        function buildLmpMergedRows(sku, amazonRes, ebayRes, googleRes, bestbuyRes, macyRes, reverbRes, temuRes, aliexpressRes, tiktokRes) {
            const rows = [];
            const amzList = (amazonRes && amazonRes.competitors) ? amazonRes.competitors : [];
            const ebayList = (ebayRes && ebayRes.competitors) ? ebayRes.competitors : [];
            const googleList = (googleRes && googleRes.competitors) ? googleRes.competitors : [];
            const bestbuyList = (bestbuyRes && bestbuyRes.competitors) ? bestbuyRes.competitors : [];
            const macyList = (macyRes && macyRes.competitors) ? macyRes.competitors : [];
            const reverbList = (reverbRes && reverbRes.competitors) ? reverbRes.competitors : [];
            const temuList = (temuRes && temuRes.competitors) ? temuRes.competitors : [];
            const aliexpressList = (aliexpressRes && aliexpressRes.competitors) ? aliexpressRes.competitors : [];
            const tiktokList = (tiktokRes && tiktokRes.competitors) ? tiktokRes.competitors : [];

            amzList.forEach(function(amz) {
                const price = parseFloat(amz.price) || 0;
                if (price <= 0) return;
                const delivery = amz.delivery || '';
                const shipCost = parseLmpShipCost(delivery);
                const stockQty = amz.stock_quantity != null && amz.stock_quantity !== ''
                    ? parseInt(amz.stock_quantity, 10)
                    : null;
                rows.push({
                    channel: 'amazon',
                    id: amz.id,
                    sku: sku,
                    price: price,
                    shipCost: shipCost,
                    totalPrice: shipCost != null ? price + shipCost : null,
                    ignored: !!amz.ignored,
                    link: amz.product_link || amz.link || '',
                    extId: amz.asin || '',
                    image: amz.image || '',
                    title: amz.product_title || amz.title || '',
                    rating: (function() {
                        const r = amz.rating != null ? parseFloat(amz.rating) : NaN;
                        return (isFinite(r) && r > 0) ? r : null;
                    })(),
                    reviews: parseLmpReviewCount(
                        amz.reviews != null ? amz.reviews
                            : (amz.reviews_count != null ? amz.reviews_count
                                : (amz.ratings_total != null ? amz.ratings_total : null))
                    ),
                    old_price: amz.extracted_old_price != null ? parseFloat(amz.extracted_old_price) : null,
                    delivery: delivery,
                    stock: amz.stock || '',
                    stock_quantity: (stockQty != null && isFinite(stockQty)) ? stockQty : null,
                    source: '',
                });
            });

            ebayList.forEach(function(ebay) {
                // Same source as /ebay-tabulator-view LMP modal:
                // Price = item price, Del/Ship = shipping_cost, P+S/Total = total_price
                const basePrice = parseFloat(ebay.price) || 0;
                const shipCost = parseFloat(ebay.shipping_cost);
                const ship = !isNaN(shipCost) ? Math.max(0, shipCost) : 0;
                const totalPrice = parseFloat(ebay.total_price) || (basePrice > 0 ? basePrice + ship : 0);
                if (!(basePrice > 0) && !(totalPrice > 0)) return;
                rows.push({
                    channel: 'ebay',
                    id: ebay.id,
                    sku: sku,
                    price: basePrice > 0 ? basePrice : totalPrice,
                    shipCost: ship,
                    totalPrice: totalPrice > 0 ? totalPrice : null,
                    ignored: !!ebay.ignored,
                    link: ebay.link || ebay.product_link || '',
                    extId: ebay.item_id || '',
                    image: ebay.image || '',
                    title: ebay.product_title || ebay.title || '',
                    rating: null,
                    reviews: null,
                    old_price: null,
                    delivery: ship, // numeric — formatLmpDelivery / Del column
                    source: '',
                });
            });

            googleList.forEach(function(google) {
                // google.price = final LMP price (item + shipping); base_price = item price.
                const totalPrice = parseFloat(google.price) || 0;
                if (totalPrice <= 0) return;
                const gShip = Math.max(0, parseFloat(google.shipping) || 0);
                const price = google.base_price != null ? (parseFloat(google.base_price) || totalPrice) : totalPrice;
                rows.push({
                    channel: 'google',
                    id: google.id,
                    sku: sku,
                    price: price,
                    shipCost: gShip,
                    totalPrice: totalPrice,
                    ignored: !!google.ignored,
                    link: google.link || google.product_link || '',
                    extId: google.product_id || '',
                    image: google.image || '',
                    title: google.product_title || google.title || '',
                    rating: google.rating != null ? parseFloat(google.rating) : null,
                    reviews: google.reviews != null ? parseInt(google.reviews) : null,
                    old_price: null,
                    delivery: gShip,
                    source: google.source || '',
                });
            });

            bestbuyList.forEach(function(bb) {
                // Same shape as eBay: Price + shipping_cost → total_price
                const basePrice = parseFloat(bb.price) || 0;
                const shipCost = parseFloat(bb.shipping_cost);
                const ship = !isNaN(shipCost) ? Math.max(0, shipCost) : 0;
                const totalPrice = parseFloat(bb.total_price) || (basePrice > 0 ? basePrice + ship : 0);
                if (!(basePrice > 0) && !(totalPrice > 0)) return;
                rows.push({
                    channel: 'bestbuy',
                    id: bb.id,
                    sku: sku,
                    price: basePrice > 0 ? basePrice : totalPrice,
                    shipCost: ship,
                    totalPrice: totalPrice > 0 ? totalPrice : null,
                    ignored: !!bb.ignored,
                    link: bb.link || bb.product_link || '',
                    extId: bb.item_id || '',
                    image: bb.image || '',
                    title: bb.product_title || bb.title || '',
                    rating: null,
                    reviews: null,
                    old_price: null,
                    delivery: ship,
                    source: '',
                });
            });

            macyList.forEach(function(macy) {
                const basePrice = parseFloat(macy.price) || 0;
                const shipCost = parseFloat(macy.shipping_cost);
                const ship = !isNaN(shipCost) ? Math.max(0, shipCost) : 0;
                const totalPrice = parseFloat(macy.total_price) || (basePrice > 0 ? basePrice + ship : 0);
                if (!(basePrice > 0) && !(totalPrice > 0)) return;
                rows.push({
                    channel: 'macy',
                    id: macy.id,
                    sku: sku,
                    price: basePrice > 0 ? basePrice : totalPrice,
                    shipCost: ship,
                    totalPrice: totalPrice > 0 ? totalPrice : null,
                    ignored: !!macy.ignored,
                    link: macy.link || macy.product_link || '',
                    extId: macy.item_id || '',
                    image: macy.image || '',
                    title: macy.product_title || macy.title || '',
                    rating: null,
                    reviews: null,
                    old_price: null,
                    delivery: ship,
                    source: '',
                });
            });

            reverbList.forEach(function(reverb) {
                const basePrice = parseFloat(reverb.price) || 0;
                const shipCost = parseFloat(reverb.shipping_cost);
                const ship = !isNaN(shipCost) ? Math.max(0, shipCost) : 0;
                const totalPrice = parseFloat(reverb.total_price) || (basePrice > 0 ? basePrice + ship : 0);
                if (!(basePrice > 0) && !(totalPrice > 0)) return;
                rows.push({
                    channel: 'reverb',
                    id: reverb.id,
                    sku: sku,
                    price: basePrice > 0 ? basePrice : totalPrice,
                    shipCost: ship,
                    totalPrice: totalPrice > 0 ? totalPrice : null,
                    ignored: !!reverb.ignored,
                    link: reverb.link || reverb.product_link || '',
                    extId: reverb.item_id || '',
                    image: reverb.image || '',
                    title: reverb.product_title || reverb.title || '',
                    rating: null,
                    reviews: null,
                    old_price: null,
                    delivery: ship,
                    source: '',
                });
            });

            temuList.forEach(function(temu) {
                const price = parseFloat(temu.price) || 0;
                if (price <= 0) return;
                // Temu Del: use saved delivery, else default $2.99 when Price < $27
                let ship = parseFloat(temu.delivery != null ? temu.delivery : temu.shipping_cost);
                if (isNaN(ship) || ship < 0) ship = 0;
                if (ship <= 0 && price < 27) ship = 2.99;
                const totalPrice = parseFloat(temu.total_price);
                rows.push({
                    channel: 'temu',
                    id: temu.id,
                    sku: sku,
                    price: price,
                    shipCost: ship,
                    totalPrice: (!isNaN(totalPrice) && totalPrice > 0) ? totalPrice : (price + ship),
                    ignored: !!temu.ignored,
                    link: temu.link || temu.product_link || '',
                    extId: '',
                    image: temu.image || '',
                    title: temu.product_title || temu.title || '',
                    rating: null,
                    reviews: null,
                    old_price: null,
                    delivery: ship,
                    sourceSku: temu.source_sku || sku,
                    source: 'Temu',
                });
            });

            aliexpressList.forEach(function(ae) {
                const price = parseFloat(ae.price) || 0;
                if (price <= 0) return;
                let ship = parseFloat(ae.shipping_cost != null ? ae.shipping_cost
                    : (ae.ship != null ? ae.ship : ae.delivery));
                if (isNaN(ship) || ship < 0) ship = 0;
                const totalPrice = parseFloat(ae.total_price);
                rows.push({
                    channel: 'aliexpress',
                    id: ae.id,
                    sku: sku,
                    price: price,
                    shipCost: ship,
                    totalPrice: (!isNaN(totalPrice) && totalPrice > 0) ? totalPrice : (price + ship),
                    ignored: !!ae.ignored,
                    link: ae.link || ae.product_link || '',
                    extId: '',
                    image: ae.image || '',
                    title: ae.product_title || ae.title || '',
                    rating: null,
                    reviews: null,
                    old_price: null,
                    delivery: ship,
                    sourceSku: ae.source_sku || sku,
                    source: 'AliExpress',
                });
            });

            tiktokList.forEach(function(tt) {
                const price = parseFloat(tt.price) || 0;
                if (price <= 0) return;
                let ship = parseFloat(tt.shipping_cost != null ? tt.shipping_cost : tt.delivery);
                if (isNaN(ship) || ship < 0) ship = 0;
                const totalPrice = parseFloat(tt.total_price);
                rows.push({
                    channel: 'tiktok',
                    id: tt.id,
                    sku: sku,
                    price: price,
                    shipCost: ship,
                    totalPrice: (!isNaN(totalPrice) && totalPrice > 0) ? totalPrice : (price + ship),
                    ignored: !!tt.ignored,
                    link: tt.link || tt.product_link || '',
                    extId: tt.product_id || '',
                    image: tt.image || '',
                    title: tt.product_title || tt.title || '',
                    rating: tt.rating != null ? parseFloat(tt.rating) : null,
                    reviews: tt.reviews != null ? parseInt(tt.reviews, 10) : null,
                    old_price: null,
                    delivery: ship,
                    sourceSku: tt.sku || sku,
                    source: 'TikTok',
                });
            });

            // Sort by channel L1 metric (Amazon/Google = item price; eBay/etc = P+S)
            rows.sort(function(a, b) {
                const pa = lmpRankValue(a) || a.price || 0;
                const pb = lmpRankValue(b) || b.price || 0;
                return pa - pb;
            });
            return rows;
        }

        /**
         * Our listing for the blue 5 Core LMP row (same idea as /ebay-tabulator-view).
         * Prefer OV L30 breakdown price when available; else main-table fields.
         */
        function getLmpOurListing(sku, channel) {
            const ch = String(channel || 'ebay').toLowerCase();
            const skuKey = String(sku || '').trim();
            let price = 0;
            let link = '';
            let image = '';
            let itemId = '';
            let title = '5 Core — ' + skuKey;

            // 1) OV L30 modal breakdown (most accurate per-channel price / links)
            if (Array.isArray(ovl30ModalData) && ovl30ModalData.length) {
                const mpAliases = {
                    ebay: ['ebay', 'ebay1', 'ebayone'],
                    amazon: ['amazon'],
                    temu: ['temu'],
                };
                const aliases = mpAliases[ch] || [ch];
                const hit = ovl30ModalData.find(function(item) {
                    return aliases.indexOf(String(item.marketplace || '').toLowerCase()) !== -1
                        && parseFloat(item.price) > 0;
                });
                if (hit) {
                    price = parseFloat(hit.price) || 0;
                    link = hit.buyer_link || hit.seller_link || '';
                    image = hit.image_path || hit.image || '';
                }
            }

            // 2) Main Tabulator / fullDataset row
            let rowData = null;
            if (!(price > 0) || !image) {
                if (typeof table !== 'undefined' && table && table.getRows) {
                    const r = (table.getRows() || []).find(function(row) {
                        const d = row.getData();
                        return String(d.sku || '').trim() === skuKey;
                    });
                    if (r) rowData = r.getData();
                }
                if (!rowData && Array.isArray(fullDataset)) {
                    rowData = fullDataset.find(function(r) {
                        return String(r.sku || '').trim() === skuKey && r.is_parent_summary !== true;
                    }) || null;
                }
                if (rowData) {
                    if (!(price > 0)) {
                        if (ch === 'ebay') price = parseFloat(rowData.ebay1_price) || 0;
                        else if (ch === 'amazon') price = parseFloat(rowData.amazon_price) || 0;
                        else if (ch === 'temu') price = parseFloat(rowData.temu_price) || parseFloat(rowData.temu_base_price) || 0;
                    }
                    if (!image) image = rowData.image_path || rowData.image || '';
                    if (ch === 'ebay') itemId = rowData.ebay1_item_id ? String(rowData.ebay1_item_id) : '';
                }
            }

            if (!link && ch === 'ebay' && itemId) {
                link = 'https://www.ebay.com/itm/' + itemId;
            }
            if (!title || title === '5 Core — ') title = '5 Core — ' + (skuKey || 'our listing');

            // Amazon our-listing reviews (Jungle Scout / main table Rating column)
            let rating = null;
            let reviews = null;
            if (!rowData && Array.isArray(fullDataset)) {
                rowData = fullDataset.find(function(r) {
                    return String(r.sku || '').trim() === skuKey && r.is_parent_summary !== true;
                }) || null;
            }
            if (!rowData && typeof table !== 'undefined' && table && table.getRows) {
                const r = (table.getRows() || []).find(function(row) {
                    const d = row.getData();
                    return String(d.sku || '').trim() === skuKey;
                });
                if (r) rowData = r.getData();
            }
            if (rowData && ch === 'amazon') {
                const rVal = parseFloat(rowData.rating);
                if (isFinite(rVal) && rVal > 0) rating = rVal;
                const revVal = parseLmpReviewCount(rowData.reviews);
                if (revVal != null) reviews = revVal;
            }

            return {
                price: price,
                link: link,
                image: image,
                itemId: itemId,
                title: title,
                channel: ch,
                rating: rating,
                reviews: reviews
            };
        }

        function parseLmpReviewCount(v) {
            if (v == null || v === '') return null;
            if (typeof v === 'number' && isFinite(v)) return Math.max(0, Math.round(v));
            const n = parseInt(String(v).replace(/[,\s]/g, ''), 10);
            return isFinite(n) ? Math.max(0, n) : null;
        }

        function formatLmpRatingReviewsCells(rating, reviews) {
            const r = rating != null ? parseFloat(rating) : NaN;
            const rev = parseLmpReviewCount(reviews);
            let ratingCell = '<span class="text-muted">-</span>';
            let reviewsCell = '<span class="text-muted">-</span>';
            if (isFinite(r) && r > 0) {
                let ratingColor = '#a00211';
                if (r >= 3 && r <= 3.5) ratingColor = '#ffc107';
                else if (r >= 3.51 && r <= 3.99) ratingColor = '#3591dc';
                else if (r >= 4 && r <= 4.5) ratingColor = '#28a745';
                else if (r > 4.5) ratingColor = '#e83e8c';
                ratingCell = '<span style="color:' + ratingColor + ';font-weight:600;">'
                    + '<i class="fa fa-star text-warning"></i> ' + r.toFixed(1) + '</span>';
            }
            if (rev != null) {
                const reviewColor = rev < 4 ? '#a00211' : '#334155';
                reviewsCell = '<span style="color:' + reviewColor + ';font-weight:600;" title="'
                    + rev.toLocaleString() + ' Amz reviews">'
                    + rev.toLocaleString() + '</span>';
            }
            return { ratingCell: ratingCell, reviewsCell: reviewsCell };
        }

        /** Our own selling price on a channel (OV L30 breakdown first, then the main grid row). 0 when we do not sell there. */
        function getLmpSellingPrice(sku, channel) {
            const ch = String(channel || '').toLowerCase();
            const aliases = {
                amazon: ['amazon', 'fba'],
                ebay: ['ebay', 'ebay1', 'ebayone'],
                temu: ['temu', 'temu2'],
                bestbuy: ['bestbuy', 'bestbuyusa'],
                macy: ['macy', 'macys'],
                tiktok: ['tiktok', 'tiktok2', 'tiktok 2']
            };
            const names = aliases[ch] || [ch];
            if (Array.isArray(ovl30ModalData)) {
                const hit = ovl30ModalData.find(function(item) {
                    return names.indexOf(String(item.marketplace || '').toLowerCase()) !== -1 && parseFloat(item.price) > 0;
                });
                if (hit) return parseFloat(hit.price) || 0;
            }
            if (ch === 'amazon' || ch === 'ebay' || ch === 'temu') {
                try { return parseFloat(getLmpOurListing(sku, ch).price) || 0; } catch (e) { return 0; }
            }
            return 0;
        }

        function buildLmpFiveCoreRowHtml(our) {
            const price = parseFloat(our.price) || 0;
            if (!(price > 0)) return '';
            const thumb = our.image
                ? '<img src="' + String(our.image).replace(/"/g, '&quot;') + '" alt="" class="lmp-prod-img" onerror="this.style.display=\'none\'">'
                : '<span class="text-muted">-</span>';
            const linkHtml = our.link
                ? ' <a href="' + String(our.link).replace(/"/g, '&quot;') + '" target="_blank" class="text-primary ms-1" title="Open our listing"><i class="fa fa-external-link"></i></a>'
                : '';
            const chIcon = lmpChannelIconHtml(our.channel || 'ebay');
            const priceCell = '<div class="d-flex align-items-center">'
                + '<span class="lmp-five-core-price">$' + price.toFixed(2) + '</span>'
                + ' <span class="badge bg-primary ms-1">Ours</span>'
                + linkHtml
                + '</div>';
            const psCell = '<strong class="lmp-five-core-price">$' + price.toFixed(2) + '</strong>'
                + ' <span class="badge bg-primary ms-1">5 CORE</span>';
            const titleEsc = String(our.title || '5 Core (our listing)').replace(/"/g, '&quot;');
            const rr = formatLmpRatingReviewsCells(our.rating, our.reviews);
            return '<tr class="lmp-five-core-row" title="Our 5 Core listing — sorted by price to show market level">'
                + '<td class="text-center text-muted small">—</td>'
                + '<td class="text-center text-muted small">—</td>'
                + '<td class="lmp-ch-cell">' + chIcon + '</td>'
                + '<td class="lmp-img-cell">' + thumb + '</td>'
                + '<td>' + priceCell + '</td>'
                + '<td class="text-center fw-bold">$' + price.toFixed(2) + '</td>'
                + '<td class="text-center">' + rr.ratingCell + '</td>'
                + '<td class="text-center">' + rr.reviewsCell + '</td>'
                + '<td><span class="badge bg-primary">Ours</span></td>'
                + '<td title="' + titleEsc + '">' + psCell + '</td>'
                + '<td class="text-center text-muted small">—</td>'
                + '<td class="text-center text-muted small">—</td>'
                + '<td class="text-muted small">' + titleEsc + '</td>'
                + '</tr>';
        }

        function renderLmpMergedTable() {
            const sku = lmpModalCache.sku;
            const filter = lmpModalCache.filter || 'all';
            const allRows = lmpModalCache.rows || [];
            const rows = filter === 'all' ? allRows : allRows.filter(function(r) { return r.channel === filter; });

            // L1 / badges: Amazon/Google = item price (matches outer); eBay/etc = P+S
            function activeRanked(ch) {
                return allRows
                    .filter(function(r) { return r.channel === ch && !r.ignored; })
                    .map(function(r) { return lmpRankValue(r); })
                    .filter(function(v) { return v != null && v > 0; });
            }
            const amzPrices = activeRanked('amazon');
            const ebayPrices = activeRanked('ebay');
            const googlePrices = activeRanked('google');
            const bestbuyPrices = activeRanked('bestbuy');
            const macyPrices = activeRanked('macy');
            const reverbPrices = activeRanked('reverb');
            const temuPrices = activeRanked('temu');
            const amzLowest = amzPrices.length ? Math.min.apply(null, amzPrices) : null;
            const ebayLowest = ebayPrices.length ? Math.min.apply(null, ebayPrices) : null;
            const googleLowest = googlePrices.length ? Math.min.apply(null, googlePrices) : null;
            const bestbuyLowest = bestbuyPrices.length ? Math.min.apply(null, bestbuyPrices) : null;
            const macyLowest = macyPrices.length ? Math.min.apply(null, macyPrices) : null;
            const reverbLowest = reverbPrices.length ? Math.min.apply(null, reverbPrices) : null;
            const temuLowest = temuPrices.length ? Math.min.apply(null, temuPrices) : null;
            const aePrices = activeRanked('aliexpress');
            const aliexpressLowest = aePrices.length ? Math.min.apply(null, aePrices) : null;
            const ttPrices = activeRanked('tiktok');
            const tiktokLowest = ttPrices.length ? Math.min.apply(null, ttPrices) : null;
            const channelLowest = {
                amazon: amzLowest,
                ebay: ebayLowest,
                google: googleLowest,
                bestbuy: bestbuyLowest,
                macy: macyLowest,
                reverb: reverbLowest,
                temu: temuLowest,
                aliexpress: aliexpressLowest,
                tiktok: tiktokLowest,
            };

            const counts = {
                all: allRows.length,
                amazon: allRows.filter(function(r) { return r.channel === 'amazon'; }).length,
                ebay: allRows.filter(function(r) { return r.channel === 'ebay'; }).length,
                google: allRows.filter(function(r) { return r.channel === 'google'; }).length,
                bestbuy: allRows.filter(function(r) { return r.channel === 'bestbuy'; }).length,
                macy: allRows.filter(function(r) { return r.channel === 'macy'; }).length,
                reverb: allRows.filter(function(r) { return r.channel === 'reverb'; }).length,
                temu: allRows.filter(function(r) { return r.channel === 'temu'; }).length,
                aliexpress: allRows.filter(function(r) { return r.channel === 'aliexpress'; }).length,
                tiktok: allRows.filter(function(r) { return r.channel === 'tiktok'; }).length,
            };

            let html = '';
            html += '<div class="lmp-channel-filters">';
            [
                { key: 'all', label: 'All' },
                { key: 'amazon', label: 'Amz' },
                { key: 'ebay', label: 'eBay' },
                { key: 'google', label: 'Google' },
                { key: 'bestbuy', label: 'BestBuy' },
                { key: 'macy', label: 'Macy' },
                { key: 'reverb', label: 'Reverb' },
                { key: 'temu', label: 'Temu' },
                { key: 'aliexpress', label: 'AliExpress' },
                { key: 'tiktok', label: 'TikTok' },
            ].forEach(function(opt) {
                const active = filter === opt.key ? ' active' : '';
                let btnClass = 'btn-outline-secondary';
                if (filter === opt.key) {
                    if (opt.key === 'amazon') btnClass = 'btn-warning';
                    else if (opt.key === 'ebay') btnClass = 'btn-primary';
                    else if (opt.key === 'google') btnClass = 'btn-success';
                    else if (opt.key === 'bestbuy') btnClass = 'btn-primary';
                    else if (opt.key === 'macy') btnClass = 'btn-danger';
                    else if (opt.key === 'reverb') btnClass = 'btn-danger';
                    else if (opt.key === 'temu') btnClass = 'btn-warning';
                    else if (opt.key === 'aliexpress') btnClass = 'btn-danger';
                    else if (opt.key === 'tiktok') btnClass = 'btn-dark';
                    else btnClass = 'btn-dark';
                }
                html += '<button type="button" class="btn ' + btnClass + active + ' lmp-channel-filter-btn" data-filter="' + opt.key + '">'
                    + opt.label + ' <span class="badge bg-light text-dark ms-1">' + counts[opt.key] + '</span></button>';
            });
            html += '</div>';

            const badgeParts = [];
            if (amzLowest != null) {
                badgeParts.push('<span class="badge" style="background:transparent;color:#ff9900;font-weight:600;border:1px solid #ff9900;">Amz $' + amzLowest.toFixed(2) + '</span>');
            }
            // Our Amazon rating + review count (from main table / Jungle Scout)
            (function() {
                const ourAmz = getLmpOurListing(sku, 'amazon');
                if (!(ourAmz.rating > 0) && !(ourAmz.reviews != null)) return;
                const star = (ourAmz.rating > 0)
                    ? ('★ ' + Number(ourAmz.rating).toFixed(1))
                    : '★ —';
                const revTxt = (ourAmz.reviews != null) ? ourAmz.reviews.toLocaleString() : '—';
                badgeParts.push(
                    '<span class="badge" style="background:#fff7ed;color:#9a3412;font-weight:600;border:1px solid #fdba74;" '
                    + 'title="Our Amz listing rating &amp; review count">'
                    + 'Amz Reviews ' + star + ' · ' + revTxt
                    + '</span>'
                );
            })();
            if (ebayLowest != null) {
                badgeParts.push('<span class="badge bg-info text-dark">eBay $' + ebayLowest.toFixed(2) + '</span>');
            }
            if (googleLowest != null) {
                badgeParts.push('<span class="badge bg-success">Google $' + googleLowest.toFixed(2) + '</span>');
            }
            if (bestbuyLowest != null) {
                badgeParts.push('<span class="badge" style="background:#0046be;color:#fff;">BB $' + bestbuyLowest.toFixed(2) + '</span>');
            }
            if (macyLowest != null) {
                badgeParts.push('<span class="badge" style="background:#e21a2c;color:#fff;">Macy $' + macyLowest.toFixed(2) + '</span>');
            }
            if (reverbLowest != null) {
                badgeParts.push('<span class="badge" style="background:#d9281d;color:#fff;">Reverb $' + reverbLowest.toFixed(2) + '</span>');
            }
            if (temuLowest != null) {
                // Direct Temu LMP (raw L1 — no Recovery calculation)
                badgeParts.push('<span class="badge" style="background:#fb7701;color:#fff;" title="Temu LMP (direct)">'
                    + 'Temu $' + temuLowest.toFixed(2) + '</span>');
            }
            if (aliexpressLowest != null) {
                badgeParts.push('<span class="badge" style="background:#e43225;color:#fff;" title="AliExpress LMP">'
                    + 'AE $' + aliexpressLowest.toFixed(2) + '</span>');
            }
            if (tiktokLowest != null) {
                badgeParts.push('<span class="badge" style="background:#111;color:#fff;" title="TikTok LMP">'
                    + 'TT $' + tiktokLowest.toFixed(2) + '</span>');
            }
            if (badgeParts.length) {
                html += '<div class="lmp-lowest-badges">' + badgeParts.join('') + '</div>';
            }

            // Add LMP form (shown when opened via +, or when a specific channel filter is active)
            const addChannel = (filter !== 'all') ? filter : (lmpModalCache.showAdd ? 'amazon' : null);
            if (addChannel || lmpModalCache.showAdd) {
                html += buildLmpAddFormHtml(sku, addChannel || 'amazon');
            }

            // 5 Core our-listing row — same as /ebay-tabulator-view (insert at our price level)
            // Show for eBay (primary), and Amazon/Temu when those filters are active.
            const fiveCoreChannel = (filter === 'ebay' || filter === 'amazon' || filter === 'temu')
                ? filter
                : (filter === 'all' ? 'ebay' : null);
            const ourListing = fiveCoreChannel ? getLmpOurListing(sku, fiveCoreChannel) : { price: 0 };
            const fiveCoreHtml = buildLmpFiveCoreRowHtml(ourListing);

            if (!rows.length && !fiveCoreHtml) {
                const labelMap = { all: 'Amz, eBay, Google, BestBuy, Macy, Reverb, or Temu', amazon: 'Amz', ebay: 'eBay', google: 'Google', bestbuy: 'BestBuy', macy: 'Macy', reverb: 'Reverb', temu: 'Temu' };
                const label = labelMap[filter] || 'competitors';
                html += '<div class="alert alert-info mb-0 py-2 px-2"><i class="fa fa-info-circle"></i> No ' + label + ' competitors found</div>';
                $('#lmpDataList').html(html);
                applyLmpEditFormState();
                return;
            }

            let toolbar = '<div class="d-flex align-items-center justify-content-between gap-2 mb-2 flex-wrap">';
            toolbar += '<div class="small text-muted mb-0">Select competitors, then delete</div>';
            if (rows.length > 0) {
                toolbar += '<button type="button" class="btn btn-sm btn-danger" id="lmp-bulk-delete-btn" disabled>'
                    + '<i class="fa fa-trash"></i> Delete Selected</button>';
            }
            toolbar += '</div>';
            html += toolbar;

            html += '<div class="table-responsive"><table class="table table-hover table-bordered table-sm" data-skip-sp-col="1"><thead class="table-light">'
                + '<tr>'
                + '<th class="text-center" style="width:36px;" title="Select for bulk delete">'
                + '<input type="checkbox" class="form-check-input" id="lmp-select-all-cb" title="Select all">'
                + '</th>'
                + '<th>#</th>'
                + '<th class="text-center" title="Channel">Ch</th>'
                + '<th class="text-center" title="Competitor product image">Image</th>'
                + '<th>Price</th>'
                + '<th class="text-center" style="width:78px;" title="Our selling price on this channel">Selling Price</th>'
                + '<th title="Amz competitor star rating (SerpApi / Jungle Scout for Ours)">Rating</th>'
                + '<th title="Amz review count">Reviews</th>'
                + '<th>Del</th>'
                + '<th title="Price + Shipping">P+S</th>'
                + '<th title="Competitor inventory / stock (Amz SerpApi)">Inv</th>'
                + '<th title="Ignore for L1 (same as Temu Decrease)">Ign</th><th></th></tr>'
                + '</thead><tbody>';

            let fiveCoreInserted = false;
            const ourPrice = parseFloat(ourListing.price) || 0;
            let lIndex = 0;
            const sellPriceByChannel = {};

            rows.forEach(function(row) {
                const rankVal = lmpRankValue(row) || row.price;
                const landedPs = lmpPricePlusShip(row) || row.price;
                // Insert 5 Core just before the first competitor at/above our price (never counts as L1)
                if (!fiveCoreInserted && fiveCoreHtml && ourPrice > 0 && rankVal >= ourPrice) {
                    html += fiveCoreHtml;
                    fiveCoreInserted = true;
                }

                lIndex++;
                const sn = 'L' + lIndex;
                const lowest = channelLowest[row.channel];
                const isLowest = !row.ignored && lowest != null && Math.abs(rankVal - lowest) < 0.01;
                const thumb = row.image
                    ? '<img src="' + String(row.image).replace(/"/g, '&quot;') + '" alt="" class="lmp-prod-img" onerror="this.style.display=\'none\'">'
                    : '<span class="text-muted">-</span>';
                const linkHtml = row.link
                    ? ' <a href="' + String(row.link).replace(/"/g, '&quot;') + '" target="_blank" class="text-primary ms-1" title="Open product"><i class="fa fa-external-link"></i></a>'
                    : '';
                const priceCell = '<div class="d-flex align-items-center">'
                    + (isLowest ? '<i class="fa fa-trophy text-success me-1"></i>' : '')
                    + '<span style="font-weight:600;">$' + row.price.toFixed(2) + '</span>'
                    + linkHtml
                    + '</div>';
                if (!(row.channel in sellPriceByChannel)) sellPriceByChannel[row.channel] = getLmpSellingPrice(sku, row.channel);
                const sellVal = sellPriceByChannel[row.channel];
                const sellCell = sellVal > 0 ? ('$' + sellVal.toFixed(2)) : '<span class="text-muted">-</span>';
                const rrCells = formatLmpRatingReviewsCells(row.rating, row.reviews);
                const ratingCell = rrCells.ratingCell;
                const reviewsCell = rrCells.reviewsCell;
                const shipCost = getLmpRowShipCost(row);
                const shipChannelLabel = ({ ebay: 'eBay', bestbuy: 'BestBuy', macy: 'Macy', reverb: 'Reverb', aliexpress: 'AliExpress', temu: 'Temu', tiktok: 'TikTok' })[row.channel];
                const deliveryCell = (shipCost !== null)
                    ? formatLmpDelivery(
                        shipCost,
                        shipChannelLabel
                            ? (shipChannelLabel + ' shipping_cost: $' + Number(shipCost).toFixed(2))
                            : row.delivery
                    )
                    : formatLmpDelivery(row.delivery);
                const psTotal = landedPs;
                const psTip = (shipCost === null)
                    ? 'Price (no ship data)'
                    : ('Price $' + row.price.toFixed(2) + ' + Ship $' + Number(shipCost).toFixed(2));
                const psCell = (psTotal != null && psTotal > 0)
                    ? '<span class="lmp-ps-cell" style="font-weight:700;" title="' + psTip.replace(/"/g, '&quot;') + '">$' + psTotal.toFixed(2) + '</span>'
                    : '<span class="text-muted">-</span>';
                const stockCell = formatLmpStockCell(row);
                const ignoreCb = '<input type="checkbox" class="form-check-input lmp-ignore-cb" title="Ignore for L1"'
                    + (row.ignored ? ' checked' : '')
                    + ' data-id="' + String(row.id).replace(/"/g, '&quot;') + '"'
                    + ' data-marketplace="' + row.channel + '"'
                    + ' data-sku="' + String(sku || '').replace(/"/g, '&quot;') + '">';
                const titleAttr = (row.title || row.source || '').replace(/"/g, '&quot;');
                const linkAttr = String(row.link || '').replace(/"/g, '&quot;');
                const extAttr = String(row.extId || '').replace(/"/g, '&quot;');
                const skuAttr = String(sku || '').replace(/"/g, '&quot;');
                const sourceSkuAttr = String(row.sourceSku || sku || '').replace(/"/g, '&quot;');
                const deliveryAttr = (row.delivery != null && row.delivery !== '') ? String(row.delivery) : '';
                const selectCb = '<input type="checkbox" class="form-check-input lmp-row-cb" title="Select for delete"'
                    + ' data-id="' + String(row.id).replace(/"/g, '&quot;') + '"'
                    + ' data-marketplace="' + row.channel + '"'
                    + ' data-sku="' + skuAttr + '"'
                    + ' data-source-sku="' + sourceSkuAttr + '"'
                    + ' data-price="' + row.price + '"'
                    + ' data-delivery="' + deliveryAttr + '"'
                    + ' data-ext-id="' + extAttr + '"'
                    + ' data-link="' + linkAttr + '">';
                const editBtn = '<button type="button" class="btn btn-sm btn-outline-warning edit-lmp-row-btn me-1" data-id="' + row.id
                    + '" data-marketplace="' + row.channel
                    + '" data-sku="' + skuAttr
                    + '" data-source-sku="' + sourceSkuAttr
                    + '" data-price="' + row.price
                    + '" data-delivery="' + deliveryAttr
                    + '" data-link="' + linkAttr
                    + '" data-ext-id="' + extAttr
                    + '" title="Edit price"><i class="fa fa-edit"></i></button>';
                const delBtn = '<button type="button" class="btn btn-sm btn-danger delete-lmp-row-btn" data-id="' + row.id
                    + '" data-marketplace="' + row.channel
                    + '" data-sku="' + skuAttr
                    + '" data-source-sku="' + sourceSkuAttr
                    + '" data-price="' + row.price
                    + '" data-delivery="' + deliveryAttr
                    + '" data-ext-id="' + extAttr
                    + '" data-link="' + linkAttr
                    + '" title="Delete"><i class="fa fa-trash"></i></button>';
                const rowClass = (row.ignored ? 'lmp-ignored-row ' : '') + (isLowest ? 'table-success' : '');
                html += '<tr class="' + rowClass + '" title="' + titleAttr + '">'
                    + '<td class="text-center align-middle">' + selectCb + '</td>'
                    + '<td>' + sn + '</td>'
                    + '<td class="lmp-ch-cell">' + lmpChannelIconHtml(row.channel) + '</td>'
                    + '<td class="lmp-img-cell">' + thumb + '</td>'
                    + '<td>' + priceCell + '</td>'
                    + '<td class="text-center fw-bold">' + sellCell + '</td>'
                    + '<td>' + ratingCell + '</td>'
                    + '<td>' + reviewsCell + '</td>'
                    + '<td>' + deliveryCell + '</td>'
                    + '<td>' + psCell + '</td>'
                    + '<td class="text-center">' + stockCell + '</td>'
                    + '<td class="text-center">' + ignoreCb + '</td>'
                    + '<td class="text-nowrap">' + editBtn + delBtn + '</td>'
                    + '</tr>';
            });

            if (!fiveCoreInserted && fiveCoreHtml) {
                html += fiveCoreHtml;
            }

            html += '</tbody></table></div>';
            $('#lmpDataList').html(html);
            applyLmpEditFormState();
            updateLmpBulkDeleteUi();
        }

        function buildLmpAddFormHtml(sku, channel) {
            const ch = (channel || 'amazon').toLowerCase();
            const labelMap = { amazon: 'Amz', ebay: 'eBay', google: 'Google', bestbuy: 'BestBuy', macy: 'Macy', reverb: 'Reverb', temu: 'Temu', aliexpress: 'AliExpress', tiktok: 'TikTok' };
            const label = labelMap[ch] || ch;
            let idField = '';
            if (ch === 'amazon') {
                idField = '<div class="col-4"><label class="form-label mb-0 small">ASIN</label>'
                    + '<input type="text" class="form-control" id="lmpAddId" placeholder="B0XXXXXXXX" required></div>';
            } else if (ch === 'ebay' || ch === 'bestbuy' || ch === 'macy' || ch === 'reverb') {
                const idPlaceholder = ({ ebay: 'eBay item id', bestbuy: 'BestBuy item id', macy: 'Macy item id', reverb: 'Reverb item id' })[ch] || 'Item id';
                idField = '<div class="col-4"><label class="form-label mb-0 small">Item ID</label>'
                    + '<input type="text" class="form-control" id="lmpAddId" placeholder="' + idPlaceholder + '" required></div>';
            } else if (ch === 'google' || ch === 'tiktok') {
                const idPlaceholder = ch === 'tiktok' ? 'TikTok product ID' : 'Product ID';
                idField = '<div class="col-4"><label class="form-label mb-0 small">Product ID</label>'
                    + '<input type="text" class="form-control" id="lmpAddId" placeholder="' + idPlaceholder + '" required></div>';
            } else {
                // Temu / AliExpress: no ASIN/item id
                idField = '';
            }
            const showShip = (ch === 'aliexpress' || ch === 'tiktok' || ch === 'google');
            const shipField = showShip
                ? ('<div class="col-2"><label class="form-label mb-0 small">Ship</label>'
                    + '<input type="text" class="form-control" id="lmpAddShip" inputmode="decimal" placeholder="0.00" autocomplete="off" title="Shipping cost (Del)"></div>')
                : '';
            let priceCol = idField ? 'col-3' : 'col-4';
            let linkCol = idField ? 'col-3' : 'col-5';
            if (showShip && !idField) {
                priceCol = 'col-3';
                linkCol = 'col-4';
            } else if (showShip && idField) {
                priceCol = 'col-2';
                linkCol = 'col-3';
            }
            const chLabel = ({ aliexpress: 'AliExpress', tiktok: 'TikTok' })[ch] || label;
            return '<div class="lmp-add-form-box">'
                + '<div class="d-flex align-items-center justify-content-between mb-1">'
                + '<strong style="font-size:12px;"><i class="fas fa-plus-circle text-success me-1"></i>Add ' + chLabel + ' LMP</strong>'
                + '<select class="form-select form-select-sm" id="lmpAddChannel" style="width:120px;">'
                + '<option value="amazon"' + (ch === 'amazon' ? ' selected' : '') + '>Amz</option>'
                + '<option value="ebay"' + (ch === 'ebay' ? ' selected' : '') + '>eBay</option>'
                + '<option value="google"' + (ch === 'google' ? ' selected' : '') + '>Google</option>'
                + '<option value="bestbuy"' + (ch === 'bestbuy' ? ' selected' : '') + '>BestBuy</option>'
                + '<option value="macy"' + (ch === 'macy' ? ' selected' : '') + '>Macy</option>'
                + '<option value="reverb"' + (ch === 'reverb' ? ' selected' : '') + '>Reverb</option>'
                + '<option value="temu"' + (ch === 'temu' ? ' selected' : '') + '>Temu</option>'
                + '<option value="aliexpress"' + (ch === 'aliexpress' ? ' selected' : '') + '>AliExpress</option>'
                + '<option value="tiktok"' + (ch === 'tiktok' ? ' selected' : '') + '>TikTok</option>'
                + '</select></div>'
                + '<form id="lmpAddForm" class="row g-1 align-items-end" novalidate data-sku="' + String(sku || '').replace(/"/g, '&quot;') + '">'
                + '<input type="hidden" id="lmpEditId" value="">'
                + '<input type="hidden" id="lmpFormChannel" value="' + ch + '">'
                + idField
                + '<div class="' + priceCol + '"><label class="form-label mb-0 small">Price</label>'
                + '<input type="text" class="form-control" id="lmpAddPrice" inputmode="decimal" placeholder="0.00" autocomplete="off"></div>'
                + shipField
                + '<div class="' + linkCol + '"><label class="form-label mb-0 small">Link</label>'
                + '<input type="text" class="form-control" id="lmpAddLink" placeholder="https://..." autocomplete="off"></div>'
                + '<div class="col-auto d-flex gap-1">'
                + '<button type="submit" class="btn btn-success btn-sm" id="lmpAddSubmitBtn"><i class="fas fa-plus me-1"></i>Add</button>'
                + '<button type="button" class="btn btn-outline-secondary btn-sm d-none" id="lmpCancelEditBtn">Cancel</button>'
                + '</div></form></div>';
        }

        function extractAmazonAsin(link) {
            const m = String(link || '').match(/\/(?:dp|gp\/product)\/([A-Z0-9]{10})/i)
                || String(link || '').match(/[?&]asin=([A-Z0-9]{10})/i);
            return m ? m[1].toUpperCase() : '';
        }
        function extractEbayItemId(link) {
            const m = String(link || '').match(/\/itm\/(?:[^\/]+\/)?(\d{9,15})/i)
                || String(link || '').match(/[?&]item=(\d{9,15})/i);
            return m ? m[1] : '';
        }
        function extractBestbuyItemId(link) {
            const m = String(link || '').match(/\/site\/[^\/]+\/(\d+)\.p/i)
                || String(link || '').match(/[?&]skuId=(\d+)/i)
                || String(link || '').match(/bestbuy\.com\/.*?\/(\d{5,})/i);
            return m ? m[1] : '';
        }
        function extractMacyItemId(link) {
            const m = String(link || '').match(/[?&]ID=(\d+)/i)
                || String(link || '').match(/\/(\d+)\.html/i)
                || String(link || '').match(/macys\.com\/.*?[?&]ID=(\d+)/i);
            return m ? m[1] : '';
        }
        function extractReverbItemId(link) {
            const m = String(link || '').match(/reverb\.com\/item\/(\d+)/i)
                || String(link || '').match(/\/item\/(\d+)/i);
            return m ? m[1] : '';
        }
        function extractTiktokProductId(link) {
            const m = String(link || '').match(/\/(?:pdp|product)\/(?:[^\/?]+\/)?(\d{8,})/i)
                || String(link || '').match(/[?&]product_id=(\d{8,})/i)
                || String(link || '').match(/(\d{15,})/);
            return m ? m[1] : '';
        }

        $(document).on('input change', '#lmpAddPrice, #lmpAddShip, #lmpAddLink, #lmpAddId', function() {
            syncLmpEditDraftFromForm();
        });

        $(document).on('change', '#lmpAddChannel', function() {
            if (lmpEditState) return;
            lmpModalCache.showAdd = true;
            lmpModalCache.filter = $(this).val() || 'amazon';
            $('#lmpFormChannel').val(lmpModalCache.filter);
            $('#lmpModal').data('lmp-filter', lmpModalCache.filter);
            renderLmpMergedTable();
        });

        $(document).on('click', '#lmpCancelEditBtn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            resetLmpEditState();
            renderLmpMergedTable();
        });

        $(document).on('click', '.edit-lmp-row-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $btn = $(this);
            enterLmpEditMode({
                id: $btn.attr('data-id') || $btn.data('id'),
                channel: ($btn.attr('data-marketplace') || $btn.data('marketplace') || '').toLowerCase(),
                extId: $btn.attr('data-ext-id') || '',
                price: $btn.attr('data-price') || $btn.data('price'),
                link: $btn.attr('data-link') || '',
                delivery: $btn.attr('data-delivery') || $btn.data('delivery'),
                sourceSku: $btn.attr('data-source-sku') || $btn.data('source-sku') || '',
                sku: $btn.attr('data-sku') || $btn.data('sku') || '',
            });
        });

        function refreshLmpAfterMutation(sku, channel) {
            resetLmpEditState();
            // Refresh LMP drawer only — do NOT reload full OV L30 breakdown (too slow).
            // Outer LMP cells are synced once the drawer data has actually been re-fetched
            // (a fixed timeout raced the 9 parallel requests and re-applied the stale value).
            const ch = String(channel || 'amazon').toLowerCase();
            loadLmpCompetitorsModal(sku, channel, true, {
                onLoaded: function() { syncLmpToOuterUi(sku, ch); }
            });
        }

        function saveTemuLmpEntries(sku, entries, done) {
            if (!sku) {
                done(false, 'Missing SKU');
                return;
            }
            $.ajax({
                url: '/temu-lmp/save',
                method: 'POST',
                contentType: 'application/json',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json',
                },
                data: JSON.stringify({ sku: sku, lmp_entries: entries }),
                success: function(r) { done(!!(r && r.success), (r && (r.message || r.error)) || 'Temu LMP saved'); },
                error: function(xhr) {
                    let msg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || 'Failed to save Temu LMP';
                    if (xhr.responseJSON && xhr.responseJSON.errors) {
                        const first = Object.values(xhr.responseJSON.errors)[0];
                        if (Array.isArray(first) && first[0]) msg = first[0];
                    }
                    done(false, msg);
                }
            });
        }

        function withTemuLmpEntries(sku, mutator, done) {
            $.ajax({
                url: '/cvr-master-temu-lmp',
                method: 'GET',
                data: { sku: sku },
                success: function(res) {
                    const existing = (res && res.competitors) ? res.competitors : [];
                    const entries = existing.map(function(c) {
                        let delivery = parseFloat(c.delivery != null ? c.delivery : c.shipping_cost);
                        if (isNaN(delivery) || delivery < 0) delivery = 0;
                        return {
                            price: c.price,
                            delivery: delivery,
                            link: c.link || c.product_link || null,
                            ignored: !!c.ignored,
                            source_sku: c.source_sku || sku,
                        };
                    });
                    const next = mutator(entries, existing);
                    if (next === false) {
                        done(false, 'Temu LMP entry not found');
                        return;
                    }
                    saveTemuLmpEntries(sku, next, done);
                },
                error: function() {
                    done(false, 'Failed to load Temu LMP entries');
                }
            });
        }

        function saveAliexpressLmpEntries(sku, entries, done) {
            if (!sku) {
                done(false, 'Missing SKU');
                return;
            }
            $.ajax({
                url: '/aliexpress-lmp/save',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json',
                },
                data: {
                    _token: '{{ csrf_token() }}',
                    sku: sku,
                    lmp_entries: entries,
                },
                success: function(r) { done(!!(r && r.success), (r && (r.message || r.error)) || 'AliExpress LMP saved'); },
                error: function(xhr) {
                    let msg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || 'Failed to save AliExpress LMP';
                    if (xhr.responseJSON && xhr.responseJSON.errors) {
                        const first = Object.values(xhr.responseJSON.errors)[0];
                        if (Array.isArray(first) && first[0]) msg = first[0];
                    }
                    done(false, msg);
                }
            });
        }

        function withAliexpressLmpEntries(sku, mutator, done) {
            $.ajax({
                url: '/aliexpress-lmp/data',
                method: 'GET',
                data: { sku: sku },
                success: function(res) {
                    const existing = (res && res.competitors) ? res.competitors : [];
                    const entries = existing.map(function(c) {
                        let ship = parseFloat(c.ship != null ? c.ship
                            : (c.shipping_cost != null ? c.shipping_cost : c.delivery));
                        if (isNaN(ship) || ship < 0) ship = 0;
                        return {
                            price: c.price,
                            ship: ship,
                            delivery: ship,
                            link: c.link || c.product_link || null,
                            ignored: !!c.ignored,
                            source_sku: c.source_sku || sku,
                        };
                    });
                    const next = mutator(entries, existing);
                    if (next === false) {
                        done(false, 'AliExpress LMP entry not found');
                        return;
                    }
                    saveAliexpressLmpEntries(sku, next, done);
                },
                error: function() {
                    done(false, 'Failed to load AliExpress LMP entries');
                }
            });
        }

        function findAliexpressEntryIndex(entries, editId, origPrice, origLink) {
            const idMatch = String(editId || '').match(/^aliexpress-(\d+)$/i);
            if (idMatch) {
                const idx = parseInt(idMatch[1], 10) - 1;
                if (idx >= 0 && idx < entries.length) return idx;
            }
            const op = parseLmpPriceInput(origPrice);
            const ol = String(origLink || '').trim().toUpperCase();
            for (let i = 0; i < entries.length; i++) {
                const ep = parseLmpPriceInput(entries[i].price);
                const el = String(entries[i].link || '').trim().toUpperCase();
                if (!isNaN(op) && !isNaN(ep) && Math.abs(ep - op) < 0.001 && el === ol) {
                    return i;
                }
            }
            return -1;
        }

        $(document).on('change', '.lmp-ignore-cb', function() {
            const $cb = $(this);
            const id = $cb.attr('data-id') || $cb.data('id');
            const marketplace = ($cb.attr('data-marketplace') || $cb.data('marketplace') || '').toLowerCase();
            const sku = $cb.attr('data-sku') || $cb.data('sku') || $('#lmpSku').text() || '';
            const ignored = $cb.is(':checked');
            $cb.prop('disabled', true);

            $.ajax({
                url: '/cvr-master-lmp-ignore',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: { id: id, marketplace: marketplace, sku: sku, ignored: ignored ? 1 : 0 },
                success: function(res) {
                    $cb.prop('disabled', false);
                    if (res && res.success) {
                        // Update cache + re-render so L1 trophy moves
                        (lmpModalCache.rows || []).forEach(function(r) {
                            if (String(r.id) === String(id) && r.channel === marketplace) {
                                r.ignored = ignored;
                            }
                        });
                        renderLmpMergedTable();
                        showToast(res.message || (ignored ? 'Ignored for L1' : 'Included in L1'), 'success');
                        // Patch OV L30 + main grid LMP (no full breakdown reload)
                        syncLmpToOuterUi(sku, String(marketplace || '').toLowerCase());
                    } else {
                        $cb.prop('checked', !ignored);
                        showToast((res && res.error) || 'Failed to update ignore', 'error');
                    }
                },
                error: function(xhr) {
                    $cb.prop('disabled', false);
                    $cb.prop('checked', !ignored);
                    showToast((xhr.responseJSON && xhr.responseJSON.error) || 'Failed to update ignore', 'error');
                }
            });
        });

        function findTemuEntryIndex(entries, editId, origPrice, origLink) {
            const m = String(editId || '').match(/^temu-(\d+)$/i);
            const idxFromId = m ? (parseInt(m[1], 10) - 1) : -1;
            if (idxFromId >= 0 && idxFromId < entries.length) {
                return idxFromId;
            }
            const op = parseLmpPriceInput(origPrice);
            const ol = String(origLink || '').trim().toUpperCase();
            for (let i = 0; i < entries.length; i++) {
                const ep = parseLmpPriceInput(entries[i].price);
                const el = String(entries[i].link || '').trim().toUpperCase();
                if (!isNaN(op) && !isNaN(ep) && Math.abs(ep - op) < 0.001 && el === ol) {
                    return i;
                }
            }
            return -1;
        }

        $(document).on('submit', '#lmpAddForm', function(e) {
            e.preventDefault();
            e.stopPropagation();
            syncLmpEditDraftFromForm();
            const sku = $(this).attr('data-sku') || $(this).data('sku') || $('#lmpSku').text() || '';
            const channel = (
                (lmpEditState && lmpEditState.channel)
                || $('#lmpFormChannel').val()
                || $('#lmpAddChannel').val()
                || 'amazon'
            ).toLowerCase();
            const editId = ($('#lmpEditId').val() || (lmpEditState && lmpEditState.id) || '').toString();
            const isEdit = !!editId;
            let price = parseLmpPriceInput($('#lmpAddPrice').val());
            let link = ($('#lmpAddLink').val() || '').trim();
            let idVal = ($('#lmpAddId').val() || '').trim();
            if (!(price > 0)) {
                showToast('Enter a valid LMP price', 'error');
                $('#lmpAddPrice').focus();
                return;
            }
            if (channel === 'amazon' && !idVal) idVal = extractAmazonAsin(link);
            if (channel === 'ebay' && !idVal) idVal = extractEbayItemId(link);
            if (channel === 'bestbuy' && !idVal) idVal = extractBestbuyItemId(link);
            if (channel === 'macy' && !idVal) idVal = extractMacyItemId(link);
            if (channel === 'reverb' && !idVal) idVal = extractReverbItemId(link);
            if (channel === 'tiktok' && !idVal) idVal = extractTiktokProductId(link);
            if (channel !== 'temu' && channel !== 'aliexpress' && !idVal) {
                showToast(
                    channel === 'amazon' ? 'ASIN is required'
                        : ((channel === 'ebay' || channel === 'bestbuy' || channel === 'macy' || channel === 'reverb') ? 'Item ID is required' : 'Product ID is required'),
                    'error'
                );
                return;
            }

            const $btn = $('#lmpAddSubmitBtn');
            const originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

            function done(ok, msg) {
                $btn.prop('disabled', false).html(originalHtml);
                if (ok) {
                    showToast(msg || (isEdit ? 'LMP updated' : 'LMP added'), 'success');
                    refreshLmpAfterMutation(sku, channel);
                } else {
                    showToast(msg || (isEdit ? 'Failed to update LMP' : 'Failed to add LMP'), 'error');
                }
            }

            if (channel === 'amazon') {
                $.ajax({
                    url: isEdit ? '/amazon/lmp/update' : '/amazon/lmp/add',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, asin: idVal, price: price, product_link: link || null }
                        : { sku: sku, asin: idVal, price: price, product_link: link || null, marketplace: 'amazon' },
                    success: function(r) { done(!!r.success, r.message || (isEdit ? 'Amz LMP updated' : 'Amz LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update Amz LMP' : 'Failed to add Amz LMP'));
                    }
                });
                return;
            }
            if (channel === 'ebay') {
                $.ajax({
                    url: isEdit ? '/ebay-lmp-update' : '/ebay-lmp-add',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null }
                        : { sku: sku, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null },
                    success: function(r) { done(!!r.success, r.message || (isEdit ? 'eBay LMP updated' : 'eBay LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update eBay LMP' : 'Failed to add eBay LMP'));
                    }
                });
                return;
            }
            if (channel === 'bestbuy') {
                $.ajax({
                    url: isEdit ? '/bestbuy-lmp-update' : '/bestbuy-lmp-add',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null }
                        : { sku: sku, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null },
                    success: function(r) { done(!!r.success, r.message || (isEdit ? 'BestBuy LMP updated' : 'BestBuy LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update BestBuy LMP' : 'Failed to add BestBuy LMP'));
                    }
                });
                return;
            }
            if (channel === 'macy') {
                $.ajax({
                    url: isEdit ? '/macy-lmp-update' : '/macy-lmp-add',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null }
                        : { sku: sku, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null },
                    success: function(r) { done(!!r.success, r.message || (isEdit ? 'Macy LMP updated' : 'Macy LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update Macy LMP' : 'Failed to add Macy LMP'));
                    }
                });
                return;
            }
            if (channel === 'reverb') {
                $.ajax({
                    url: isEdit ? '/reverb-lmp-update' : '/reverb-lmp-add',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null }
                        : { sku: sku, item_id: idVal, price: price, shipping_cost: 0, product_link: link || null },
                    success: function(r) { done(!!r.success, r.message || (isEdit ? 'Reverb LMP updated' : 'Reverb LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update Reverb LMP' : 'Failed to add Reverb LMP'));
                    }
                });
                return;
            }
            if (channel === 'google') {
                let gShipIn = parseLmpPriceInput($('#lmpAddShip').val());
                if (isNaN(gShipIn) || gShipIn < 0) gShipIn = 0;
                $.ajax({
                    url: isEdit ? '/google-lmp-update' : '/google-lmp-add',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, product_id: idVal, price: price, shipping: gShipIn, product_link: link || null }
                        : { sku: sku, product_id: idVal, price: price, shipping: gShipIn, product_link: link || null, source: 'manual' },
                    success: function(r) { done(!!(r.success || r.data), r.message || (isEdit ? 'Google LMP updated' : 'Google LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update Google LMP' : 'Failed to add Google LMP'));
                    }
                });
                return;
            }
            if (channel === 'tiktok') {
                let ship = parseLmpPriceInput($('#lmpAddShip').val());
                if (isNaN(ship) || ship < 0) ship = 0;
                $.ajax({
                    url: isEdit ? '/tiktok/competitors/update' : '/tiktok/competitors',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: isEdit
                        ? { id: editId, product_id: idVal, price: price, shipping_cost: ship, product_link: link || null }
                        : { sku: sku, product_id: idVal, price: price, shipping_cost: ship, product_link: link || null, marketplace: 'tiktok', region: 'US' },
                    success: function(r) { done(!!r.success, r.message || (isEdit ? 'TikTok LMP updated' : 'TikTok LMP added')); },
                    error: function(xhr) {
                        done(false, (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message)) || (isEdit ? 'Failed to update TikTok LMP' : 'Failed to add TikTok LMP'));
                    }
                });
                return;
            }

            // Temu: append or replace entry then save (keeps source_sku + delivery)
            if (channel === 'temu') {
                if (isEdit) {
                    const origPrice = lmpEditState ? lmpEditState.origPrice : null;
                    const origLink = lmpEditState ? lmpEditState.origLink : '';
                    const sourceSku = (lmpEditState && lmpEditState.sourceSku) ? lmpEditState.sourceSku : sku;
                    const origDelivery = lmpEditState && lmpEditState.origDelivery != null
                        ? parseFloat(lmpEditState.origDelivery) : 0;
                    withTemuLmpEntries(sku, function(entries) {
                        const idx = findTemuEntryIndex(entries, editId, origPrice, origLink);
                        if (idx < 0) return false;
                        const prev = entries[idx] || {};
                        let delivery = parseFloat(prev.delivery);
                        if (isNaN(delivery) || delivery < 0) delivery = (!isNaN(origDelivery) && origDelivery > 0) ? origDelivery : 0;
                        entries[idx] = {
                            price: price,
                            delivery: delivery,
                            link: link || null,
                            ignored: !!prev.ignored,
                            source_sku: prev.source_sku || sourceSku || sku,
                        };
                        return entries;
                    }, done);
                    return;
                }
                withTemuLmpEntries(sku, function(entries) {
                    entries.push({
                        price: price,
                        delivery: (price < 27 ? 2.99 : 0),
                        link: link || null,
                        ignored: false,
                        source_sku: sku,
                    });
                    return entries;
                }, function(ok, msg) {
                    if (!ok && msg === 'Failed to load Temu LMP entries') {
                        saveTemuLmpEntries(sku, [{
                            price: price,
                            delivery: (price < 27 ? 2.99 : 0),
                            link: link || null,
                            ignored: false,
                            source_sku: sku,
                        }], done);
                        return;
                    }
                    done(ok, msg || 'Temu LMP added');
                });
                return;
            }

            // AliExpress: save to aliexpress_lmp_data_sheet via /aliexpress-lmp/save (price + ship)
            if (channel === 'aliexpress') {
                let ship = parseLmpPriceInput($('#lmpAddShip').val());
                if (isNaN(ship) || ship < 0) ship = 0;
                if (isEdit) {
                    const origPrice = lmpEditState ? lmpEditState.origPrice : null;
                    const origLink = lmpEditState ? lmpEditState.origLink : '';
                    const sourceSku = (lmpEditState && lmpEditState.sourceSku) ? lmpEditState.sourceSku : sku;
                    withAliexpressLmpEntries(sku, function(entries) {
                        const idx = findAliexpressEntryIndex(entries, editId, origPrice, origLink);
                        if (idx < 0) return false;
                        const prev = entries[idx] || {};
                        entries[idx] = {
                            price: price,
                            ship: ship,
                            delivery: ship,
                            link: link || null,
                            ignored: !!prev.ignored,
                            source_sku: prev.source_sku || sourceSku || sku,
                        };
                        return entries;
                    }, done);
                    return;
                }
                withAliexpressLmpEntries(sku, function(entries) {
                    entries.push({
                        price: price,
                        ship: ship,
                        delivery: ship,
                        link: link || null,
                        ignored: false,
                        source_sku: sku,
                    });
                    return entries;
                }, function(ok, msg) {
                    if (!ok && msg === 'Failed to load AliExpress LMP entries') {
                        saveAliexpressLmpEntries(sku, [{
                            price: price,
                            ship: ship,
                            delivery: ship,
                            link: link || null,
                            ignored: false,
                            source_sku: sku,
                        }], done);
                        return;
                    }
                    done(ok, msg || 'AliExpress LMP added');
                });
                return;
            }
        });

        $(document).on('click', '.lmp-channel-filter-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (lmpEditState) resetLmpEditState();
            const filter = $(this).data('filter') || 'all';
            lmpModalCache.filter = filter;
            if (filter !== 'all') lmpModalCache.showAdd = true;
            $('#lmpModal').data('lmp-filter', filter);
            updateLmpPullBtnTitle(filter);
            renderLmpMergedTable();
        });
        
        $(document).on('click', '.view-lmp-competitors', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = $(this).data('sku');
            if (sku) loadLmpCompetitorsModal(sku);
        });

        $(document).on('click', '.lmp-price-link', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = $(this).data('sku');
            const marketplace = $(this).data('marketplace'); // 'amazon' or 'ebay'
            if (sku) loadLmpCompetitorsModal(sku, marketplace);
        });

        function updateLmpBulkDeleteUi() {
            const $cbs = $('#lmpModal .lmp-row-cb');
            const $checked = $cbs.filter(':checked');
            const total = $cbs.length;
            const selected = $checked.length;
            const $all = $('#lmp-select-all-cb');
            if ($all.length) {
                $all.prop('checked', total > 0 && selected === total);
                $all.prop('indeterminate', selected > 0 && selected < total);
            }
            const $btn = $('#lmp-bulk-delete-btn');
            if ($btn.length) {
                $btn.prop('disabled', selected === 0)
                    .html(selected > 0
                        ? '<i class="fa fa-trash"></i> Delete Selected (' + selected + ')'
                        : '<i class="fa fa-trash"></i> Delete Selected');
            }
        }

        function collectCheckedLmpRows() {
            return $('#lmpModal .lmp-row-cb:checked').map(function() {
                const $el = $(this);
                return {
                    id: $el.attr('data-id') || $el.data('id'),
                    marketplace: ($el.attr('data-marketplace') || $el.data('marketplace') || '').toLowerCase(),
                    sku: $el.attr('data-sku') || $el.data('sku') || $('#lmpSku').text(),
                    price: $el.attr('data-price') || $el.data('price'),
                    extId: $el.attr('data-ext-id') || $el.data('ext-id') || '',
                    link: $el.attr('data-link') || $el.data('link') || '',
                };
            }).get().filter(function(r) { return r.id || r.extId; });
        }

        function deleteLmpApiRow(item) {
            const marketplace = (item.marketplace || '').toLowerCase();
            const id = item.id;
            const extId = item.extId || '';
            const url = marketplace === 'amazon' ? '/amazon/lmp/delete'
                : (marketplace === 'google' ? '/google-lmp-delete'
                    : (marketplace === 'bestbuy' ? '/bestbuy-lmp-delete'
                        : (marketplace === 'macy' ? '/macy-lmp-delete'
                            : (marketplace === 'reverb' ? '/reverb-lmp-delete'
                                : (marketplace === 'tiktok' ? '/tiktok/competitors/delete' : '/ebay-lmp-delete')))));
            const payload = { id: id, _token: '{{ csrf_token() }}' };
            if ((marketplace === 'ebay' || marketplace === 'bestbuy' || marketplace === 'macy' || marketplace === 'reverb') && extId) {
                payload.item_id = extId;
            }
            if (marketplace === 'amazon' && extId) payload.asin = extId;
            if (marketplace === 'google' && extId) payload.product_id = extId;
            return $.ajax({
                url: url,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                data: payload,
            });
        }

        function deleteLmpSelectedRows(items, opts) {
            opts = opts || {};
            const list = (items || []).filter(function(r) { return r && (r.id || r.extId); });
            if (!list.length) {
                showToast('Select at least one competitor to delete', 'warning');
                return;
            }
            const label = opts.confirmLabel || (list.length === 1
                ? 'Delete this competitor from LMP? This cannot be undone.'
                : 'Delete ' + list.length + ' selected competitors from LMP? This cannot be undone.');
            if (!confirm(label)) return;

            const $bulkBtn = $('#lmp-bulk-delete-btn');
            const bulkHtml = $bulkBtn.html();
            $bulkBtn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Deleting...');
            $('#lmpModal .delete-lmp-row-btn, #lmpModal .lmp-row-cb, #lmp-select-all-cb').prop('disabled', true);

            const sku = list[0].sku || $('#lmpSku').text();
            const refreshChannel = (lmpModalCache.filter && lmpModalCache.filter !== 'all')
                ? lmpModalCache.filter
                : (list[0].marketplace || 'amazon');

            const temuItems = list.filter(function(r) { return r.marketplace === 'temu'; });
            const aliexpressItems = list.filter(function(r) { return r.marketplace === 'aliexpress'; });
            const apiItems = list.filter(function(r) {
                return r.marketplace !== 'temu' && r.marketplace !== 'aliexpress';
            });
            let success = 0;
            let failed = 0;

            function finish() {
                $bulkBtn.prop('disabled', false).html(bulkHtml);
                if (failed === 0) {
                    showToast(success === 1
                        ? 'Competitor deleted successfully'
                        : success + ' competitors deleted successfully', 'success');
                } else {
                    showToast('Deleted ' + success + ' of ' + list.length + ' (' + failed + ' failed)', 'error');
                }
                if (success > 0) {
                    refreshLmpAfterMutation(sku, refreshChannel);
                } else {
                    $('#lmpModal .delete-lmp-row-btn, #lmpModal .lmp-row-cb, #lmp-select-all-cb').prop('disabled', false);
                    updateLmpBulkDeleteUi();
                }
            }

            function runApiDeletes(done) {
                let i = 0;
                function next() {
                    if (i >= apiItems.length) {
                        done();
                        return;
                    }
                    const item = apiItems[i++];
                    deleteLmpApiRow(item)
                        .done(function(response) {
                            if (response && response.success) success++;
                            else failed++;
                        })
                        .fail(function() { failed++; })
                        .always(next);
                }
                next();
            }

            function runTemuDeletes(done) {
                if (!temuItems.length) {
                    done();
                    return;
                }
                let removedCount = 0;
                // Match against API competitors[] (parallel to mapped entries) by temu-N id,
                // then rewrite remaining rows back into temu_lmp via /temu-lmp/save.
                withTemuLmpEntries(sku, function(entries, existing) {
                    const removeIds = {};
                    temuItems.forEach(function(item) {
                        const id = String(item.id || '').trim();
                        if (id) removeIds[id] = true;
                    });
                    const next = [];
                    const list = Array.isArray(existing) ? existing : [];
                    for (let i = 0; i < list.length; i++) {
                        const c = list[i] || {};
                        const id = String(c.id || ('temu-' + (i + 1)));
                        if (removeIds[id]) {
                            removedCount++;
                            continue;
                        }
                        // Prefer mapped entry (has delivery/source_sku); fall back to competitor fields
                        if (entries[i]) {
                            next.push(entries[i]);
                        } else {
                            let delivery = parseFloat(c.delivery != null ? c.delivery : c.shipping_cost);
                            if (isNaN(delivery) || delivery < 0) delivery = 0;
                            next.push({
                                price: c.price,
                                delivery: delivery,
                                link: c.link || c.product_link || null,
                                ignored: !!c.ignored,
                                source_sku: c.source_sku || sku,
                            });
                        }
                    }
                    // Fallback: if id match failed, try price+link match on remaining
                    if (removedCount === 0) {
                        temuItems.forEach(function(item) {
                            const idx = findTemuEntryIndex(next, item.id, item.price, item.link);
                            if (idx >= 0) {
                                next.splice(idx, 1);
                                removedCount++;
                            }
                        });
                    }
                    if (!removedCount) return false;
                    return next;
                }, function(ok) {
                    if (ok) {
                        success += removedCount;
                        failed += Math.max(0, temuItems.length - removedCount);
                        // Optimistic UI: drop deleted Temu rows from cache immediately
                        if (removedCount > 0 && lmpModalCache && Array.isArray(lmpModalCache.rows)) {
                            const dropIds = {};
                            temuItems.forEach(function(item) {
                                const id = String(item.id || '').trim();
                                if (id) dropIds[id] = true;
                            });
                            lmpModalCache.rows = lmpModalCache.rows.filter(function(r) {
                                if (r.channel !== 'temu') return true;
                                return !dropIds[String(r.id || '')];
                            });
                            if (typeof renderLmpMergedTable === 'function') {
                                renderLmpMergedTable();
                            }
                        }
                    } else {
                        failed += temuItems.length;
                    }
                    done();
                });
            }

            function runAliexpressDeletes(done) {
                if (!aliexpressItems.length) {
                    done();
                    return;
                }
                let removedCount = 0;
                withAliexpressLmpEntries(sku, function(entries, existing) {
                    const removeIds = {};
                    aliexpressItems.forEach(function(item) {
                        const id = String(item.id || '').trim();
                        if (id) removeIds[id] = true;
                    });
                    const next = [];
                    const list = Array.isArray(existing) ? existing : [];
                    for (let i = 0; i < list.length; i++) {
                        const c = list[i] || {};
                        const id = String(c.id || ('aliexpress-' + (i + 1)));
                        if (removeIds[id]) {
                            removedCount++;
                            continue;
                        }
                        if (entries[i]) {
                            next.push(entries[i]);
                        } else {
                            let ship = parseFloat(c.ship != null ? c.ship
                                : (c.shipping_cost != null ? c.shipping_cost : c.delivery));
                            if (isNaN(ship) || ship < 0) ship = 0;
                            next.push({
                                price: c.price,
                                ship: ship,
                                delivery: ship,
                                link: c.link || c.product_link || null,
                                ignored: !!c.ignored,
                                source_sku: c.source_sku || sku,
                            });
                        }
                    }
                    if (removedCount === 0) {
                        aliexpressItems.forEach(function(item) {
                            const idx = findAliexpressEntryIndex(next, item.id, item.price, item.link);
                            if (idx >= 0) {
                                next.splice(idx, 1);
                                removedCount++;
                            }
                        });
                    }
                    if (!removedCount) return false;
                    return next;
                }, function(ok) {
                    if (ok) {
                        success += removedCount;
                        failed += Math.max(0, aliexpressItems.length - removedCount);
                        if (removedCount > 0 && lmpModalCache && Array.isArray(lmpModalCache.rows)) {
                            const dropIds = {};
                            aliexpressItems.forEach(function(item) {
                                const id = String(item.id || '').trim();
                                if (id) dropIds[id] = true;
                            });
                            lmpModalCache.rows = lmpModalCache.rows.filter(function(r) {
                                if (r.channel !== 'aliexpress') return true;
                                return !dropIds[String(r.id || '')];
                            });
                            if (typeof renderLmpMergedTable === 'function') {
                                renderLmpMergedTable();
                            }
                        }
                    } else {
                        failed += aliexpressItems.length;
                    }
                    done();
                });
            }

            runTemuDeletes(function() {
                runAliexpressDeletes(function() {
                    runApiDeletes(finish);
                });
            });
        }

        $(document).on('change', '#lmp-select-all-cb', function() {
            const checked = $(this).is(':checked');
            $('#lmpModal .lmp-row-cb').prop('checked', checked);
            updateLmpBulkDeleteUi();
        });

        $(document).on('change', '#lmpModal .lmp-row-cb', function() {
            updateLmpBulkDeleteUi();
        });

        $(document).on('click', '#lmp-bulk-delete-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const selected = collectCheckedLmpRows();
            if (!selected.length) {
                showToast('Select at least one competitor to delete', 'warning');
                return;
            }
            deleteLmpSelectedRows(selected, {
                confirmLabel: selected.length === 1
                    ? 'Delete the selected competitor from LMP? This cannot be undone.'
                    : 'Delete ' + selected.length + ' selected competitors from LMP? This cannot be undone.'
            });
        });

        $(document).on('click', '#lmpModal .delete-lmp-row-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const btn = $(this);
            if (btn.prop('disabled')) return;
            const id = btn.attr('data-id') || btn.data('id');
            const marketplace = (btn.attr('data-marketplace') || btn.data('marketplace') || '').toLowerCase();
            const sku = btn.attr('data-sku') || btn.data('sku') || $('#lmpSku').text();
            const price = btn.attr('data-price') || btn.data('price');
            const extId = btn.attr('data-ext-id') || btn.data('ext-id') || '';
            const link = btn.attr('data-link') || btn.closest('tr').find('a.text-primary').attr('href') || '';
            const labelMap = { amazon: 'Amz', ebay: 'eBay', google: 'Google', bestbuy: 'BestBuy', macy: 'Macy', reverb: 'Reverb', temu: 'Temu', aliexpress: 'AliExpress', tiktok: 'TikTok' };
            const label = labelMap[marketplace] || marketplace;

            const selected = collectCheckedLmpRows();
            if (selected.length > 1) {
                const hasClicked = selected.some(function(r) {
                    return String(r.id) === String(id) && r.marketplace === marketplace;
                });
                if (!hasClicked && (id || extId)) {
                    selected.push({ id: id, marketplace: marketplace, sku: sku, price: price, extId: extId, link: link });
                }
                deleteLmpSelectedRows(selected, {
                    confirmLabel: 'Delete ' + selected.length + ' selected competitors from LMP? This cannot be undone.'
                });
                return;
            }

            if (!id && !extId) {
                showToast('Cannot delete — missing competitor id', 'error');
                return;
            }

            deleteLmpSelectedRows([{
                id: id,
                marketplace: marketplace,
                sku: sku,
                price: price,
                extId: extId,
                link: link,
            }], {
                confirmLabel: 'Delete this ' + label + ' competitor ($'
                    + (price ? parseFloat(price).toFixed(2) : '')
                    + ') from LMP? This cannot be undone.'
            });
        });

        // ==================== REMARK FUNCTIONS ====================
        
        // Submit remark
        $(document).on('click', '.submit-remark-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            const remarkInput = $(".remark-input").filter(function() { return $(this).attr("data-sku") === String(sku); });
            const remark = remarkInput.val().trim();
            
            if (!remark) {
                showToast('Please enter a remark', 'error');
                return;
            }
            
            $.ajax({
                url: '/cvr-master-remark',
                method: 'POST',
                data: {
                    sku: sku,
                    remark: remark,
                    _token: '{{ csrf_token() }}'
                },
                success: function(response) {
                    showToast('Remark saved successfully', 'success');
                    remarkInput.val(''); // Clear input
                    
                    // Update the cell directly
                    const row = table.getRow(function(row){ return row.getData().sku === sku; });
                    if (row) {
                        row.update({latest_remark: remark, remark_solved: false});
                    }
                },
                error: function() {
                    showToast('Failed to save remark', 'error');
                }
            });
        });

        // Open remark history modal
        $(document).on('click', '.remark-history-icon', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            loadRemarkHistory(sku);
        });

        function loadRemarkHistory(sku) {
            $('#historySkuName').text(sku);
            const modal = new bootstrap.Modal(document.getElementById('remarkHistoryModal'));
            modal.show();
            
            $('#remarkHistoryTableBody').html(`
                <tr>
                    <td colspan="5" class="text-center">
                        <div class="spinner-border spinner-border-sm text-info me-2" role="status"></div>
                        Loading history...
                    </td>
                </tr>
            `);
            
            $.ajax({
                url: `/cvr-master-remark-history/${sku}`,
                method: 'GET',
                success: function(data) {
                    if (data.length === 0) {
                        $('#remarkHistoryTableBody').html(`
                            <tr><td colspan="5" class="text-center text-muted py-4">No remarks yet for this SKU</td></tr>
                        `);
                        return;
                    }
                    
                    let html = '';
                    data.forEach(item => {
                        const statusClass = item.is_solved ? 'success' : 'warning';
                        const statusText = item.is_solved ? 'Solved' : 'Pending';
                        const statusIcon = item.is_solved ? 'check-circle' : 'clock';
                        
                        html += `
                            <tr>
                                <td>${item.remark}</td>
                                <td>${item.user_name}</td>
                                <td><small>${item.created_at}</small></td>
                                <td>
                                    <span class="badge bg-${statusClass}">
                                        <i class="fas fa-${statusIcon}"></i> ${statusText}
                                    </span>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-${item.is_solved ? 'warning' : 'success'} toggle-solved-btn" 
                                            data-id="${item.id}"
                                            title="${item.is_solved ? 'Mark as Pending' : 'Mark as Solved'}">
                                        <i class="fas fa-${item.is_solved ? 'undo' : 'check'}"></i>
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                    
                    $('#remarkHistoryTableBody').html(html);
                },
                error: function() {
                    $('#remarkHistoryTableBody').html(`
                        <tr><td colspan="5" class="text-center text-danger py-4">Failed to load history</td></tr>
                    `);
                }
            });
        }

        // Toggle solved status
        $(document).on('click', '.toggle-solved-btn', function(e) {
            e.stopPropagation();
            const id = $(this).data('id');
            const sku = $('#historySkuName').text();
            
            $.ajax({
                url: `/cvr-master-remark-toggle/${id}`,
                method: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function(response) {
                    showToast('Status updated', 'success');
                    loadRemarkHistory(sku); // Reload history
                    
                    // Update the row in table if it's the latest remark
                    const row = table.getRow(function(row){ return row.getData().sku === sku; });
                    if (row) {
                        const currentData = row.getData();
                        row.update({remark_solved: response.is_solved});
                    }
                },
                error: function() {
                    showToast('Failed to update status', 'error');
                }
            });
        });

        // Store all data for parent expand/collapse
        let fullDataset = [];
        let expandedParent = null;
        let dotExpandedParent = null;
        // Play/Pause parent navigation (same as product master: show only current parent, ignore other filters)
        // playNavMode: null | 'default' | 'npft' | 'dil' | 'cvr' | 'groi'
        let isPlayNavigationActive = false;
        let playNavMode = null;
        let currentPlayParentIndex = 0;
        // Prevent dataLoaded side-effects for local setData operations
        let suppressDataLoadedHandler = false;

        /** Reorder data so "10 FR" group is first, then other groups A-Z by parent; within each group children A-Z by SKU then parent row last. */
        function reorderDataWith10FRFirst(data) {
            if (!data || data.length === 0) return data;
            const parentGroups = {};
            data.forEach(row => {
                const p = (row.parent || '').toString().trim();
                if (!parentGroups[p]) parentGroups[p] = { children: [], parentRow: null };
                if (row.is_parent_summary === true) {
                    parentGroups[p].parentRow = row;
                } else {
                    parentGroups[p].children.push(row);
                }
            });
            const PREFER_FIRST = '10 FR';
            const parentNames = Object.keys(parentGroups).filter(p => p !== '');
            parentNames.sort((a, b) => {
                if (a === PREFER_FIRST) return -1;
                if (b === PREFER_FIRST) return 1;
                return String(a).localeCompare(String(b));
            });
            const out = [];
            parentNames.forEach(p => {
                const g = parentGroups[p];
                if (!g) return;
                g.children.sort((a, b) => String((a.sku || '')).localeCompare(String((b.sku || ''))));
                out.push(...g.children);
                if (g.parentRow) out.push(g.parentRow);
            });
            // Rows with empty parent at end
            if (parentGroups['']) {
                const g = parentGroups[''];
                g.children.sort((a, b) => String((a.sku || '')).localeCompare(String((b.sku || ''))));
                out.push(...g.children);
                if (g.parentRow) out.push(g.parentRow);
            }
            return out;
        }

        // Row selection - Set of selected SKUs
        let selectedSkus = new Set();

        function isAllFilteredSelected() {
            if (!table) return false;
            const rows = table.getRows('active');
            if (rows.length === 0) return false;
            return rows.every(r => selectedSkus.has(r.getData().sku));
        }

        // Row checkbox click
        $(document).on('change', '.row-select-cb', function() {
            if (!table) return;
            const sku = $(this).data('sku');
            if ($(this).is(':checked')) {
                selectedSkus.add(sku);
            } else {
                selectedSkus.delete(sku);
            }
            const row = table.getRow(function(r) { return r.getData().sku === sku; });
            if (row) row.reformat();
            const headerCb = document.querySelector('#cvr-table .select-all-cb');
            if (headerCb) headerCb.checked = isAllFilteredSelected();
        });

        // Select all checkbox click
        $(document).on('change', '.select-all-cb', function() {
            if (!table) return;
            const $cb = $(this);
            const rows = table.getRows('active');
            if ($cb.is(':checked')) {
                rows.forEach(r => selectedSkus.add(r.getData().sku));
            } else {
                rows.forEach(r => selectedSkus.delete(r.getData().sku));
            }
            table.getRows().forEach(r => r.reformat());
            const headerCb = document.querySelector('#cvr-table .select-all-cb');
            if (headerCb) headerCb.checked = isAllFilteredSelected();
        });

        // Parent SKU dot click - expand to show parent + all child rows with full data
        $(document).on('click', '.parent-sku-dot-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $dot = $(this);
            const parentVal = $dot.data('parent');
            if (!parentVal) return;

            if (dotExpandedParent === parentVal) {
                // Keep current value; applyFilters() needs it to restore fullDataset
                applyFilters();
                return;
            }

            dotExpandedParent = parentVal;

            const parentRow = fullDataset.find(row =>
                row.is_parent_summary === true && row.parent === parentVal
            );
            const childRows = dropRecentPushedRows(fullDataset.filter(row =>
                row.parent === parentVal && row.is_parent_summary !== true
            ));

            // Children first, parent blue row last (clear Dil% sort so order is preserved)
            let displayData = childRows.slice();
            if (parentRow) {
                parentRow._expanded = true;
                displayData.push(parentRow);
            }

            suppressDataLoadedHandler = true;
            table.clearSort();
            table.setData(displayData).then(() => {
                updateSummary();
            });
        });

        // ---- Hist blocks: All | ≤7d green | 8–14d yellow | >14d red (multi-select checkboxes) ----
        // Buckets are decided per PARENT (its dot): every child pushed → age of the oldest child's newest push.
        // Parents without a dot (some child never pushed) only show under "All".
        const HIST_BUCKETS = ['green', 'yellow', 'red'];
        const HIST_DEFAULT = ['yellow', 'red'];
        const HIST_STORAGE_KEY = 'price_increase_hist_v1';
        function histSelected() {
            return $('#push-history-blocks input:checked').map(function() { return this.value; }).get();
        }
        function histSetSelected(list) {
            $('#push-history-blocks input').each(function() { this.checked = list.indexOf(this.value) !== -1; });
        }
        /** green | yellow | red for a parent summary row, or null when it has no dot. */
        function histBucketOfParent(p) {
            if (!p) return null;
            const total = parseInt(p.push_history_children, 10) || 0;
            const done = parseInt(p.push_history_children_done, 10) || 0;
            const oldest = String(p.push_history_oldest_at || '').slice(0, 10);
            if (!total || done < total || !/^\d{4}-\d{2}-\d{2}$/.test(oldest)) return null;
            return histBucketOfDate(oldest);
        }
        /** green | yellow | red for a push date (YYYY-MM-DD) — same thresholds as the dot colours. */
        function histBucketOfDate(d) {
            d = String(d || '').slice(0, 10);
            if (!/^\d{4}-\d{2}-\d{2}$/.test(d)) return null;
            if (d >= ovl30HistoryDaysAgoKey(7)) return 'green';
            if (d >= ovl30HistoryDaysAgoKey(14)) return 'yellow';
            return 'red';
        }
        /** 'all' = nothing hidden; 'buckets' = only the ticked colours. */
        function pushHistoryFilterMode() {
            const sel = histSelected();
            return (!sel.length || sel.indexOf('all') !== -1) ? 'all' : 'buckets';
        }
        // parent name -> SKU rows (rebuilt whenever fullDataset is replaced)
        let phChildIdx = null, phParentIdx = null, phChildIdxSrc = null;
        function phBuildIdx() {
            if (phChildIdxSrc !== fullDataset) {
                phChildIdx = {};
                phParentIdx = {};
                (fullDataset || []).forEach(function(r) {
                    if (r.is_parent_summary === true) { phParentIdx[r.parent] = r; return; }
                    (phChildIdx[r.parent] = phChildIdx[r.parent] || []).push(r);
                });
                phChildIdxSrc = fullDataset;
            }
        }
        function phChildrenOf(parent) {
            phBuildIdx();
            return phChildIdx[parent] || [];
        }
        function passesPushHistoryFilter(row, mode) {
            if (!row) return true;
            mode = mode || pushHistoryFilterMode();
            if (mode === 'all') return true;
            // Parent rows: bucket of the parent dot. SKU rows: with parents shown they follow their parent (so a parent's
            // totals always match the SKUs listed under it); in "SKU Only" view (no parents) they use their OWN dot.
            let bucket;
            if (row.is_parent_summary === true) {
                bucket = histBucketOfParent(row);
            } else if ($('#sku-parent-filter').val() === 'sku') {
                bucket = histBucketOfDate(row.push_history_last_at);
            } else {
                phBuildIdx();
                bucket = histBucketOfParent(phParentIdx[row.parent]);
            }
            return !!bucket && histSelected().indexOf(bucket) !== -1;
        }
        /** SKUs of an opened parent: ALL of them stay listed (the parent already passed the filter), so its totals add up. */
        function dropRecentPushedRows(rows) {
            return rows;
        }
        /** Dropdown button text: "History All 258" or the ticked colours with their counts. */
        function updateHistLabel() {
            const sel = histSelected();
            const cnt = function(k) { return $('#push-history-blocks .hist-count[data-count="' + k + '"]').first().text() || '0'; };
            const dots = { green: '#28a745', yellow: '#ffc107', red: '#dc3545' };
            let html;
            if (!sel.length || sel.indexOf('all') !== -1) {
                html = '<i class="fas fa-history"></i> All <b class="hist-count">' + cnt('all') + '</b>';
            } else {
                html = '<i class="fas fa-history"></i> ' + HIST_BUCKETS.filter(function(k) { return sel.indexOf(k) !== -1; }).map(function(k) {
                    return '<i class="fas fa-circle" style="color:' + dots[k] + ';font-size:9px"></i> <b class="hist-count">' + cnt(k) + '</b>';
                }).join(' ');
            }
            $('#push-history-dd-label').html(html);
        }
        /** Counts (parents) on the dropdown. */
        function updateRecentPushedToggle() {
            const parents = (fullDataset || []).filter(function(r) { return r.is_parent_summary === true; });
            const c = { all: parents.length, green: 0, yellow: 0, red: 0 };
            parents.forEach(function(p) { const b = histBucketOfParent(p); if (b) c[b]++; });
            Object.keys(c).forEach(function(k) { $('#push-history-blocks .hist-count[data-count="' + k + '"]').text(c[k]); });
            // pushed = parents whose every child has a push (they all carry a green / yellow / red dot)
            $('#push-history-total').text('Pushed ' + (c.green + c.yellow + c.red) + ' / ' + c.all);
            updateHistLabel();
        }
        $(document).on('change', '#push-history-blocks input', function() {
            let sel = histSelected();
            if (this.value === 'all' && this.checked) sel = ['all'];                 // All → clears the colours
            else if (this.value !== 'all') sel = sel.filter(function(v) { return v !== 'all'; }); // a colour → clears All
            if (!sel.length) sel = ['all'];                                          // nothing ticked = everything
            histSetSelected(sel);
            try { localStorage.setItem(HIST_STORAGE_KEY, JSON.stringify(sel)); } catch (e) { /* ignore */ }   // remembered as the default
            updateHistLabel();
            applyFilters();
        });
        // Restore the History choice the user made last time (default: 7–14d + >14d)
        (function() {
            try {
                const saved = JSON.parse(localStorage.getItem(HIST_STORAGE_KEY) || 'null');
                if (Array.isArray(saved) && saved.length) {
                    const ok = saved.filter(function(v) { return v === 'all' || HIST_BUCKETS.indexOf(v) !== -1; });
                    if (ok.length) histSetSelected(ok.indexOf('all') !== -1 ? ['all'] : ok);
                }
            } catch (e) { /* ignore */ }
        })();
        $(updateHistLabel);

        // High / Low switch: unchecked = High → Low (desc, default), checked = Low → High (asc)
        function dilSortDir() {
            return $('#dil-high-low-switch').is(':checked') ? 'asc' : 'desc';
        }

        const DIL_HL_STORAGE_KEY = 'price_increase_dil_high_low_v1';
        // Restore the High / Low choice the user made last time
        (function() {
            try {
                if (localStorage.getItem(DIL_HL_STORAGE_KEY) === 'asc') {
                    $('#dil-high-low-switch').prop('checked', true);
                    $('#dil-high-low-label').text('Low → High');
                }
            } catch (e) { /* ignore */ }
        })();

        $('#dil-high-low-switch').on('change', function() {
            const asc = dilSortDir() === 'asc';
            try { localStorage.setItem(DIL_HL_STORAGE_KEY, asc ? 'asc' : 'desc'); } catch (e) { /* ignore */ }   // remembered as the default
            $('#dil-high-low-label').text(asc ? 'Low → High' : 'High → Low');
            applyFilters();
            // Parent Only re-sorts inside buildParentView; for SKU / Both just re-sort the table
            if (!isPlayNavigationActive && $('#sku-parent-filter').val() !== 'parent') {
                table.setSort([{ column: "dil_percent", dir: dilSortDir() }]);
            }
        });

        function buildParentView() {
            console.log('=== Building Parent View ===');
            console.log('fullDataset length:', fullDataset.length);
            console.log('expandedParent:', expandedParent);
            
            if (!fullDataset || fullDataset.length === 0) {
                console.error('❌ No data available in fullDataset');
                return;
            }
            
            const parentRows = fullDataset
                .filter(row => row.is_parent_summary === true)
                .filter(row => passesPushHistoryFilter(row)) // hide parents whose SKUs were all pushed < 7 days ago
                .slice()
                .sort((a, b) => dilSortDir() === 'asc'
                    ? (parseFloat(a.dil_percent) || 0) - (parseFloat(b.dil_percent) || 0)
                    : (parseFloat(b.dil_percent) || 0) - (parseFloat(a.dil_percent) || 0));
            const childRows = fullDataset.filter(row => row.is_parent_summary !== true);
            
            console.log('Parents found:', parentRows.length);
            console.log('Children found:', childRows.length);
            
            // Debug: Show first few parent values
            if (parentRows.length > 0) {
                console.log('Sample parent values:', parentRows.slice(0, 3).map(p => p.parent));
            }
            
            let displayData = [];
            
            // Build ordered list: when expanded, show children first then parent last (parent row highlighted at bottom)
            parentRows.forEach(parent => {
                // Mark parent as expanded or not (for icon display)
                parent._expanded = (expandedParent === parent.parent);
                
                if (expandedParent !== null && expandedParent === parent.parent) {
                    const children = dropRecentPushedRows(childRows.filter(child => child.parent === expandedParent));
                    console.log('✓ Parent matched! Adding', children.length, 'children then parent for:', parent.parent);
                    if (children.length > 0) {
                        console.log('Sample children SKUs:', children.slice(0, 3).map(c => c.sku));
                    }
                    // Children first, then parent at bottom (like product-master: parent row highlighted last)
                    displayData = displayData.concat(children);
                    displayData.push(parent);
                } else {
                    displayData.push(parent);
                }
            });
            
            // Parent Only: every filter below works on the PARENT rows only. The SKUs of an opened parent are listed
            // as they are (they are not filtered by their own INV / DIL / CVR / GPFT / NPFT), and are put back after filtering.
            const openedChildRows = displayData.filter(row => row.is_parent_summary !== true);
            if (openedChildRows.length) {
                displayData = displayData.filter(row => row.is_parent_summary === true);
            }

            // Apply inventory filter to parent view (so "More than 0" hides parent rows with INV 0)
            const inventoryFilter = $('#inventory-filter').val();
            if (inventoryFilter === 'zero') {
                displayData = displayData.filter(row => (parseFloat(row.inventory) || 0) === 0);
            } else if (inventoryFilter === 'more') {
                displayData = displayData.filter(row => (parseFloat(row.inventory) || 0) > 0);
            }
            // Apply DIL% filter to parent view
            const dilFilter = $('.column-filter[data-column="dil_percent"].active')?.data('color') || 'all';
            if (dilFilter !== 'all') {
                displayData = displayData.filter(row => {
                    const inv = parseFloat(row.inventory) || 0;
                    const l30 = parseFloat(row.overall_l30) || 0;
                    const dil = inv === 0 ? 0 : (l30 / inv) * 100;
                    if (dilFilter === 'red') return dil < 25;
                    if (dilFilter === 'green') return dil >= 25 && dil < 50;
                    if (dilFilter === 'pink') return dil >= 50;
                    return true;
                });
            }
            // Apply CVR filter to parent view (ranges: 0, 0.01-1, 1-2, 2-3, 3-4, 0-4, 4-7, 7-10, 10+)
            const cvrRange = piActiveRange('avg_cvr');
            if (cvrRange !== 'all') {
                displayData = displayData.filter(row => {
                    return piCvrRangeMatch(parseFloat(row.avg_cvr) || 0, cvrRange);
                });
            }
            // Apply GPFT% filter (<20, 20-30, 30-40, >40)
            const gpftRange = piActiveRange('avg_gpft');
            if (gpftRange !== 'all') {
                displayData = displayData.filter(row => {
                    const gpft = parseFloat(row.avg_gpft) || 0;
                    if (gpftRange === 'lt-20') return gpft <= 20;
                    if (gpftRange === '20-30') return gpft > 20 && gpft < 30;
                    if (gpftRange === '30-43') return gpft >= 30 && gpft < 43;
                    if (gpftRange === 'gt-43') return gpft >= 43;
                    if (gpftRange === '30-40') return gpft >= 30 && gpft < 43;
                    if (gpftRange === 'gt-40') return gpft >= 43;
                    // legacy saved filters
                    if (gpftRange === 'negative' || gpftRange === '0-10' || gpftRange === '10-20') return gpft < 20;
                    if (gpftRange === '40-50' || gpftRange === '50-60' || gpftRange === '50+') return gpft > 40;
                    return true;
                });
            }
            // Apply NPFT% filter (<30, 30-40, 40-50, >50)
            const npftRange = piActiveRange('avg_pft');
            if (npftRange !== 'all') {
                displayData = displayData.filter(row => {
                    const npft = parseFloat(row.avg_pft) || 0;
                    if (npftRange === 'lt-10') return npft <= 10;
                    if (npftRange === '10-20') return npft > 10 && npft < 20;
                    if (npftRange === '20-33') return npft >= 20 && npft < 33;
                    if (npftRange === 'gte-33') return npft >= 33;
                    // legacy
                    if (npftRange === 'lt-30') return npft <= 10;
                    if (npftRange === '30-40') return npft > 10 && npft < 20;
                    if (npftRange === '40-50') return npft >= 20 && npft < 33;
                    if (npftRange === 'gt-50') return npft >= 33;
                    return true;
                });
            }
            const swL30MatchFilter = ($('#sw-l30-match-filter').val() || 'all').toString();
            if (swL30MatchFilter === 'red') {
                displayData = displayData.filter(row => {
                    const sw = parseFloat(row.m_l30 ?? 0);
                    const ov = parseFloat(row.overall_l30 ?? 0);
                    return Math.abs(sw - ov) >= 0.01;
                });
            }
            
            // Put the opened parent's SKUs back (before their parent row) when that parent passed the filters
            if (openedChildRows.length) {
                const openedIdx = displayData.findIndex(row => row.is_parent_summary === true && row.parent === expandedParent);
                if (openedIdx !== -1) {
                    displayData.splice(openedIdx, 0, ...openedChildRows);
                }
            }

            console.log('Final display data length:', displayData.length);
            console.log('Expected:', parentRows.length, '+ children if expanded');
            
            // Update table
            suppressDataLoadedHandler = true;
            table.setData(displayData).then(() => {
                console.log('✓ Table updated successfully');
                // Re-apply SKU and Parent search when in parent view
                const skuSearchFn = piSkuSearchFilterFn();
                if (skuSearchFn) table.addFilter(skuSearchFn);
                const parentVal = $('#parent-search').val();
                if (parentVal) table.addFilter("parent", "like", parentVal);
                // Dil% order follows the High / Low switch (default high → low); keep child grouping when a parent is expanded
                if (expandedParent === null) {
                    table.setSort([{ column: "dil_percent", dir: dilSortDir() }]);
                }
                updateSummary();
            }).catch(err => {
                console.error('❌ Error updating table:', err);
            });
        }

        // ==================== NAVIGATE PARENTS (Play/Pause like product master) ====================
        function getParentRows() {
            if (!fullDataset || fullDataset.length === 0) return [];
            return fullDataset.filter(row => row.is_parent_summary === true);
        }

        /**
         * Does this parent pass the toolbar filters that are on right now (Inventory, DIL / CVR / GPFT / NPFT, SW L30, History,
         * Parent search)? Play walks only the parents that pass, exactly like the Parent Only list.
         */
        function parentPassesActiveFilters(row) {
            const inv = parseFloat(row.inventory) || 0;
            const inventoryFilter = $('#inventory-filter').val();
            if (inventoryFilter === 'zero' && inv !== 0) return false;
            if (inventoryFilter === 'more' && !(inv > 0)) return false;

            const dilFilter = $('.column-filter[data-column="dil_percent"].active')?.data('color') || 'all';
            if (dilFilter !== 'all') {
                const l30 = parseFloat(row.overall_l30) || 0;
                const dil = inv === 0 ? 0 : (l30 / inv) * 100;
                if (dilFilter === 'red' && !(dil < 25)) return false;
                if (dilFilter === 'green' && !(dil >= 25 && dil < 50)) return false;
                if (dilFilter === 'pink' && !(dil >= 50)) return false;
            }

            const cvrRange = piActiveRange('avg_cvr');
            if (cvrRange !== 'all') {
                const cvr = parseFloat(row.avg_cvr) || 0;
                if (!piCvrRangeMatch(cvr, cvrRange)) return false;
            }

            const gpftRange = piActiveRange('avg_gpft');
            if (gpftRange !== 'all') {
                const gpft = parseFloat(row.avg_gpft) || 0;
                let ok = true;
                if (gpftRange === 'lt-20') ok = gpft <= 20;
                else if (gpftRange === '20-30') ok = gpft > 20 && gpft < 30;
                else if (gpftRange === '30-43' || gpftRange === '30-40') ok = gpft >= 30 && gpft < 43;
                else if (gpftRange === 'gt-43' || gpftRange === 'gt-40') ok = gpft >= 43;
                else if (gpftRange === 'negative' || gpftRange === '0-10' || gpftRange === '10-20') ok = gpft < 20;
                else if (gpftRange === '40-50' || gpftRange === '50-60' || gpftRange === '50+') ok = gpft > 40;
                if (!ok) return false;
            }

            const npftRange = piActiveRange('avg_pft');
            if (npftRange !== 'all') {
                const npft = parseFloat(row.avg_pft) || 0;
                let ok = true;
                if (npftRange === 'lt-10' || npftRange === 'lt-30') ok = npft <= 10;
                else if (npftRange === '10-20' || npftRange === '30-40') ok = npft > 10 && npft < 20;
                else if (npftRange === '20-33' || npftRange === '40-50') ok = npft >= 20 && npft < 33;
                else if (npftRange === 'gte-33' || npftRange === 'gt-50') ok = npft >= 33;
                if (!ok) return false;
            }

            if (($('#sw-l30-match-filter').val() || 'all') === 'red') {
                const sw = parseFloat(row.m_l30 ?? 0);
                const ov = parseFloat(row.overall_l30 ?? 0);
                if (!(Math.abs(sw - ov) >= 0.01)) return false;
            }

            if (pushHistoryFilterMode() !== 'all' && !passesPushHistoryFilter(row)) return false;

            const parentVal = String($('#parent-search').val() || '').trim().toLowerCase();
            if (parentVal && String(row.parent || '').toLowerCase().indexOf(parentVal) === -1) return false;

            const skuSearchFn = piSkuSearchFilterFn();
            if (skuSearchFn && !skuSearchFn(row)) return false;
            return true;
        }

        /** Dil play order follows the High / Low switch: off = highest Dil% first, on = lowest Dil% first. */
        function dilPlayLowestFirst() {
            return $('#dil-high-low-switch').is(':checked');
        }

        /**
         * Parent list for active playback: only parents that pass the toolbar filters.
         * npft/cvr/groi = lowest metric first; dil = by the High / Low switch.
         */
        function getPlayParentRows() {
            const parents = getParentRows().filter(parentPassesActiveFilters);
            let field = null;
            if (playNavMode === 'npft') field = 'avg_pft';
            else if (playNavMode === 'dil') field = 'dil_percent';
            else if (playNavMode === 'cvr') field = 'avg_cvr';
            else if (playNavMode === 'groi') field = 'avg_roi';
            if (!field) return parents;
            const highFirst = playNavMode === 'dil' && !dilPlayLowestFirst();
            return parents.slice().sort(function(a, b) {
                const na = parseFloat(a[field]);
                const nb = parseFloat(b[field]);
                const va = isFinite(na) ? na : (highFirst ? Number.NEGATIVE_INFINITY : Number.POSITIVE_INFINITY);
                const vb = isFinite(nb) ? nb : (highFirst ? Number.NEGATIVE_INFINITY : Number.POSITIVE_INFINITY);
                if (va !== vb) return highFirst ? (vb - va) : (va - vb);
                return String(a.parent || '').localeCompare(String(b.parent || ''));
            });
        }

        function resetAllPlayUiButtons() {
            $('#play-pause, #play-npft-pause, #play-dil-pause, #play-cvr-pause, #play-groi-pause').hide();
            $('#play-auto, #play-npft-auto, #play-dil-auto, #play-cvr-auto, #play-groi-auto').show();
            $('#play-backward, #play-forward, #play-npft-backward, #play-npft-forward, #play-dil-backward, #play-dil-forward, #play-cvr-backward, #play-cvr-forward, #play-groi-backward, #play-groi-forward').prop('disabled', true);
        }

        function getCurrentParentIndex() {
            const parentRows = getParentRows();
            if (parentRows.length === 0 || expandedParent === null) return -1;
            const idx = parentRows.findIndex(p => p.parent === expandedParent);
            return idx >= 0 ? idx : -1;
        }

        function goToParentByIndex(index) {
            const parentRows = getParentRows();
            if (parentRows.length === 0 || index < 0 || index >= parentRows.length) return;
            expandedParent = parentRows[index].parent;
            buildParentView();
        }

        function refreshPlayTooltips() {
            if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
            document.querySelectorAll('.cvr-play-group [data-bs-toggle="tooltip"]').forEach(function(el) {
                const existing = bootstrap.Tooltip.getInstance(el);
                if (existing) existing.dispose();
                new bootstrap.Tooltip(el);
            });
        }

        /** Show only current parent's rows (children first, parent row last – like product master). No other filters. */
        let currentPlayParentName = null; // so a filter / switch change keeps the parent you are on when it is still in the list

        // Remember Play / Pause + the parent you are on, so after a page refresh Play starts from there (not from the first parent)
        const PLAY_STATE_STORAGE_KEY = 'price_increase_play_state_v1';
        let playResumeParent = null;   // parent to start from on the next Play (set after a refresh)
        function savePlayState(active) {
            try {
                const prev = JSON.parse(localStorage.getItem(PLAY_STATE_STORAGE_KEY) || 'null') || {};
                const state = {
                    active: !!active,
                    mode: playNavMode || prev.mode || 'default',
                    parent: (active ? currentPlayParentName : (prev.parent || currentPlayParentName)) || null
                };
                localStorage.setItem(PLAY_STATE_STORAGE_KEY, JSON.stringify(state));
            } catch (e) { /* ignore */ }
        }
        /** Once, after the first data load: continue Play (or just remember the parent for the next Play) where the page was refreshed. */
        function restorePlayState() {
            let st = null;
            try { st = JSON.parse(localStorage.getItem(PLAY_STATE_STORAGE_KEY) || 'null'); } catch (e) { st = null; }
            if (!st || !st.parent) return;
            playResumeParent = st.parent;
            if (st.active) startPlayNavigation(st.mode || 'default');
        }

        function showCurrentParentPlayView() {
            if (!fullDataset || fullDataset.length === 0) return;
            const parentRows = getPlayParentRows();
            // Stay on the same parent when it still passes the filters, else go back to the first one
            if (currentPlayParentName != null) {
                const keep = parentRows.findIndex(p => p.parent === currentPlayParentName);
                currentPlayParentIndex = keep >= 0 ? keep : 0;
            }
            if (currentPlayParentIndex >= parentRows.length) currentPlayParentIndex = Math.max(0, parentRows.length - 1);
            if (currentPlayParentIndex < 0) currentPlayParentIndex = 0;
            let displayData = [];
            if (parentRows.length > 0) {
                const currentParent = parentRows[currentPlayParentIndex].parent;
                currentPlayParentName = currentParent;
                const inventoryFilter = $('#inventory-filter').val();
                const childRows = fullDataset.filter(row => {
                    if (row.parent !== currentParent || row.is_parent_summary === true) return false;
                    const inv = parseFloat(row.inventory) || 0;
                    if (inventoryFilter === 'zero') return inv === 0;
                    if (inventoryFilter === 'more') return inv > 0;
                    return true;
                });
                const parentRow = fullDataset.find(row => row.is_parent_summary === true && row.parent === currentParent);
                // Children first, then parent row at the end (same order as product master)
                displayData = [...childRows];
                if (parentRow) displayData.push(parentRow);
            } else {
                currentPlayParentName = null; // nothing matches the filters
            }
            // Filters set by "Both" / "SKU Only" (inventory, history, SKU-only …) stay on the table otherwise and hide every row of the parent
            table.clearFilter();
            suppressDataLoadedHandler = true;
            table.clearSort(); // Keep our order: parent row last, don't re-sort by DIL% etc.
            savePlayState(true);
            table.setData(displayData).then(() => {
                updateSummary();
                updatePlayButtonStates();
            });
        }

        function startPlayNavigation(mode) {
            const nextMode = mode || 'default';
            const parentRowsPreview = (function() {
                const prev = playNavMode;
                playNavMode = nextMode;
                const rows = getPlayParentRows();
                playNavMode = prev;
                return rows;
            })();
            if (parentRowsPreview.length === 0) {
                showToast('No parents match the current filters — change the filters to use Play', 'error');
                return;
            }

            playNavMode = nextMode;
            isPlayNavigationActive = true;
            currentPlayParentIndex = 0;
            // After a refresh start from the parent you were on (when it is in the list), otherwise from the first one
            currentPlayParentName = (playResumeParent && parentRowsPreview.some(function(p) { return p.parent === playResumeParent; }))
                ? playResumeParent : null;
            playResumeParent = null;
            dotExpandedParent = null;
            expandedParent = null;
            showCurrentParentPlayView();

            resetAllPlayUiButtons();
            if (playNavMode === 'npft') {
                $('#play-npft-auto').hide();
                $('#play-npft-pause').show();
            } else if (playNavMode === 'dil') {
                $('#play-dil-auto').hide();
                $('#play-dil-pause').show();
            } else if (playNavMode === 'cvr') {
                $('#play-cvr-auto').hide();
                $('#play-cvr-pause').show();
            } else if (playNavMode === 'groi') {
                $('#play-groi-auto').hide();
                $('#play-groi-pause').show();
            } else {
                $('#play-auto').hide();
                $('#play-pause').show();
            }
            updatePlayButtonStates();
            refreshPlayTooltips();
        }

        function stopPlayNavigation() {
            savePlayState(false);   // paused: keep the parent (and mode) for the next Play after a refresh
            isPlayNavigationActive = false;
            playNavMode = null;
            currentPlayParentIndex = 0;
            currentPlayParentName = null;
            expandedParent = null;
            dotExpandedParent = null;
            resetAllPlayUiButtons();
            refreshPlayTooltips();
            if (fullDataset.length > 0) {
                suppressDataLoadedHandler = true;
                table.setData(fullDataset).then(function() {
                    applyFilters();
                    // Play cleared the sort: put the Dil % order (High / Low switch) back for SKU Only / Both
                    if ($('#sku-parent-filter').val() !== 'parent') {
                        table.setSort([{ column: "dil_percent", dir: dilSortDir() }]);
                    }
                });
            } else {
                applyFilters();
            }
        }

        function updatePlayButtonStates() {
            const parentRows = getPlayParentRows();
            const atStart = !isPlayNavigationActive || currentPlayParentIndex <= 0;
            const atEnd = !isPlayNavigationActive || currentPlayParentIndex >= parentRows.length - 1;

            $('#play-backward, #play-forward, #play-npft-backward, #play-npft-forward, #play-dil-backward, #play-dil-forward, #play-cvr-backward, #play-cvr-forward, #play-groi-backward, #play-groi-forward').prop('disabled', true);
            if (playNavMode === 'npft') {
                $('#play-npft-backward').prop('disabled', atStart);
                $('#play-npft-forward').prop('disabled', atEnd);
            } else if (playNavMode === 'dil') {
                $('#play-dil-backward').prop('disabled', atStart);
                $('#play-dil-forward').prop('disabled', atEnd);
            } else if (playNavMode === 'cvr') {
                $('#play-cvr-backward').prop('disabled', atStart);
                $('#play-cvr-forward').prop('disabled', atEnd);
            } else if (playNavMode === 'groi') {
                $('#play-groi-backward').prop('disabled', atStart);
                $('#play-groi-forward').prop('disabled', atEnd);
            } else if (playNavMode === 'default') {
                $('#play-backward').prop('disabled', atStart);
                $('#play-forward').prop('disabled', atEnd);
            }

            $('#play-auto').attr('title', 'Play: walk parents in default order');
            $('#play-pause').attr('title', 'Pause: stop and show all rows');
            $('#play-backward').attr('title', 'Previous parent');
            $('#play-forward').attr('title', 'Next parent');
            $('#play-npft-auto').attr('title', 'Play Lowest NPFT%: walk parents starting from lowest Avg NPFT%');
            $('#play-npft-pause').attr('title', 'Pause: stop NPFT playback and show all rows');
            $('#play-npft-backward').attr('title', 'Previous: lower NPFT% parent');
            $('#play-npft-forward').attr('title', 'Next: next higher NPFT% parent');
            const dilLowFirst = dilPlayLowestFirst();
            $('#play-dil-auto').attr('title', dilLowFirst
                ? 'Play Dil%: walk parents from lowest Dil% to highest (High / Low switch is on)'
                : 'Play Dil%: walk parents from highest Dil% to lowest (High / Low switch is off)');
            $('#play-dil-pause').attr('title', 'Pause: stop Dil% playback and show all rows');
            $('#play-dil-backward').attr('title', dilLowFirst ? 'Previous: lower Dil% parent' : 'Previous: higher Dil% parent');
            $('#play-dil-forward').attr('title', dilLowFirst ? 'Next: next higher Dil% parent' : 'Next: next lower Dil% parent');
            $('#play-cvr-auto').attr('title', 'Play Lowest CVR%: walk parents starting from lowest Avg CVR%');
            $('#play-cvr-pause').attr('title', 'Pause: stop CVR% playback and show all rows');
            $('#play-cvr-backward').attr('title', 'Previous: lower CVR% parent');
            $('#play-cvr-forward').attr('title', 'Next: next higher CVR% parent');
            $('#play-groi-auto').attr('title', 'Play Lowest GROI%: walk parents starting from lowest Avg GROI%');
            $('#play-groi-pause').attr('title', 'Pause: stop GROI% playback and show all rows');
            $('#play-groi-backward').attr('title', 'Previous: lower GROI% parent');
            $('#play-groi-forward').attr('title', 'Next: next higher GROI% parent');
            refreshPlayTooltips();
        }

        function playNextParent() {
            if (!isPlayNavigationActive) return;
            const parentRows = getPlayParentRows();
            if (currentPlayParentIndex >= parentRows.length - 1) return;
            currentPlayParentIndex++;
            currentPlayParentName = parentRows[currentPlayParentIndex] ? parentRows[currentPlayParentIndex].parent : null;
            showCurrentParentPlayView();
        }

        function playPreviousParent() {
            if (!isPlayNavigationActive) return;
            if (currentPlayParentIndex <= 0) return;
            currentPlayParentIndex--;
            const prevRows = getPlayParentRows();
            currentPlayParentName = prevRows[currentPlayParentIndex] ? prevRows[currentPlayParentIndex].parent : null;
            showCurrentParentPlayView();
        }

        $('#play-auto').on('click', function() { startPlayNavigation('default'); });
        $('#play-pause').on('click', stopPlayNavigation);
        $('#play-forward').on('click', playNextParent);
        $('#play-backward').on('click', playPreviousParent);

        $('#play-npft-auto').on('click', function() { startPlayNavigation('npft'); });
        $('#play-npft-pause').on('click', stopPlayNavigation);
        $('#play-npft-forward').on('click', playNextParent);
        $('#play-npft-backward').on('click', playPreviousParent);

        $('#play-dil-auto').on('click', function() { startPlayNavigation('dil'); });
        $('#play-dil-pause').on('click', stopPlayNavigation);
        $('#play-dil-forward').on('click', playNextParent);
        $('#play-dil-backward').on('click', playPreviousParent);

        $('#play-cvr-auto').on('click', function() { startPlayNavigation('cvr'); });
        $('#play-cvr-pause').on('click', stopPlayNavigation);
        $('#play-cvr-forward').on('click', playNextParent);
        $('#play-cvr-backward').on('click', playPreviousParent);

        $('#play-groi-auto').on('click', function() { startPlayNavigation('groi'); });
        $('#play-groi-pause').on('click', stopPlayNavigation);
        $('#play-groi-forward').on('click', playNextParent);
        $('#play-groi-backward').on('click', playPreviousParent);

        // Init hover tooltips for playback controls
        $(function() { refreshPlayTooltips(); });

        // ==================== FILTER FUNCTIONS ====================

        // CVR% filter: preset bands + custom From/To range (set from the "Custom range…" modal). null = no limit.
        const piCvrCustom = { min: null, max: null };
        /**
         * Active range of a toolbar filter as a string. jQuery .data('range') turns data-range="0" into the
         * NUMBER 0, and `0 || 'all'` is 'all', so the "0 to 0.00%" CVR filter was silently ignored and every
         * row showed. Read the attribute instead (always a string).
         */
        function piActiveRange(column) {
            const v = $('.column-filter[data-column="' + column + '"].active').first().attr('data-range');
            return (v === undefined || v === null || v === '') ? 'all' : String(v);
        }

        function piCvrRangeMatch(cvr, range) {
            range = String(range);
            switch (range) {
                case 'all': return true;
                case '0': return cvr >= 0 && cvr < 0.01;
                case '0.01-1': return cvr >= 0.01 && cvr < 1;
                case '1-2': return cvr >= 1 && cvr < 2;
                case '2-3': return cvr >= 2 && cvr < 3;
                case '3-4': return cvr >= 3 && cvr < 4;
                case '0-4': return cvr >= 0 && cvr < 4;
                case '4-7': return cvr >= 4 && cvr < 7;
                case '7-13': return cvr >= 7 && cvr < 13;
                case '10+': return cvr >= 10;
                case 'custom':
                    if (piCvrCustom.min !== null && cvr < piCvrCustom.min) return false;
                    if (piCvrCustom.max !== null && cvr > piCvrCustom.max) return false;
                    return true;
                default: return true;
            }
        }

        $(document).on('click', '#cvrCustomOpen', function(e) {
            e.preventDefault();
            e.stopPropagation();
            $('.manual-dropdown-container').removeClass('show');
            $('#cvrRangeFrom').val(piCvrCustom.min !== null ? piCvrCustom.min : '');
            $('#cvrRangeTo').val(piCvrCustom.max !== null ? piCvrCustom.max : '');
            $('#cvrRangeError').hide();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('cvrRangeModal')).show();
        });

        $(document).on('click', '#cvrRangeApply', function() {
            const fromRaw = ($('#cvrRangeFrom').val() || '').toString().trim();
            const toRaw = ($('#cvrRangeTo').val() || '').toString().trim();
            const min = fromRaw === '' ? null : parseFloat(fromRaw);
            const max = toRaw === '' ? null : parseFloat(toRaw);
            const $err = $('#cvrRangeError');
            if (min === null && max === null) {
                $err.text('Enter a From and/or To value (or use Clear).').show();
                return;
            }
            if ((min !== null && isNaN(min)) || (max !== null && isNaN(max))) {
                $err.text('Enter valid numbers.').show();
                return;
            }
            if (min !== null && max !== null && min > max) {
                $err.text('From cannot be greater than To.').show();
                return;
            }
            piCvrCustom.min = min;
            piCvrCustom.max = max;
            const label = (min !== null && max !== null) ? (min + ' - ' + max + '%')
                : (min !== null ? ('≥ ' + min + '%') : ('≤ ' + max + '%'));
            $('#cvrCustomActiveLabel').text('Custom: ' + label);
            $('#cvrCustomActiveItem').show();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('cvrRangeModal')).hide();
            // Reuse the normal dropdown flow: marks it active, updates the button, re-applies filters
            $('#cvrCustomActiveItem').trigger('click');
        });

        $(document).on('click', '#cvrRangeClear', function() {
            piCvrCustom.min = null;
            piCvrCustom.max = null;
            $('#cvrRangeFrom, #cvrRangeTo').val('');
            $('#cvrCustomActiveItem').hide();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('cvrRangeModal')).hide();
            $('.column-filter[data-column="avg_cvr"][data-range="all"]').trigger('click');
        });

        $(document).on('click', '.manual-dropdown-container .btn', function(e) {
            e.stopPropagation();
            const container = $(this).closest('.manual-dropdown-container');
            $('.manual-dropdown-container').not(container).removeClass('show');
            container.toggleClass('show');
        });

        $(document).on('click', '.column-filter', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $item = $(this);
            const container = $item.closest('.manual-dropdown-container');
            const button = container.find('.btn');
            const column = $item.data('column');
            
            container.find('.column-filter').removeClass('active');
            $item.addClass('active');
            
            const statusCircle = $item.find('.status-circle').clone();
            const label = column === 'dil_percent' ? ' DIL%'
                : (column === 'avg_cvr' ? ' CVR'
                : (column === 'avg_gpft' ? ' GPFT%'
                : (column === 'avg_pft' ? ' NPFT%' : '')));
            button.html('').append(statusCircle).append(label);
            container.removeClass('show');
            
            applyFilters();
        });

        $(document).on('click', function() {
            $('.manual-dropdown-container').removeClass('show');
        });

        /** Icon + count in the Both / SKU / Parent dropdown (counts follow the inventory filter). */
        function updateViewCounts() {
            const sel = document.getElementById('sku-parent-filter');
            if (!sel || !Array.isArray(fullDataset)) return;
            const inventoryFilter = $('#inventory-filter').val();
            let parents = 0, skus = 0;
            fullDataset.forEach(function(row) {
                const inv = parseFloat(row.inventory) || 0;
                if (inventoryFilter === 'zero' && inv !== 0) return;
                if (inventoryFilter === 'more' && !(inv > 0)) return;
                if (row.is_parent_summary === true) parents++; else skus++;
            });
            const fmt = function(n) { return n.toLocaleString('en-US'); };
            const set = function(val, icon, name, n, tip) {
                const opt = sel.querySelector('option[value="' + val + '"]');
                if (!opt) return;
                opt.textContent = icon + ' ' + name + ' ' + fmt(n);
                opt.title = tip + ': ' + fmt(n);
            };
            set('both', '📚', 'Both', parents + skus, 'Both (SKU + Parent)');
            set('sku', '🏷️', 'SKU', skus, 'SKU only');
            set('parent', '📁', 'Parent', parents, 'Parent only');
            sel.title = 'Show: 📚 Both (' + fmt(parents + skus) + ') / 🏷️ SKU only (' + fmt(skus) + ') / 📁 Parent only (' + fmt(parents) + ')';
        }

        /**
         * SKU search. A SKU row matches on its own SKU. A parent row (its "sku" is just "PARENT <name>") matches when
         * any of its child SKUs matches, so Parent / Both views keep working instead of going empty.
         * Returns null when the SKU box is empty.
         */
        function piSkuSearchFilterFn() {
            const term = String($('#sku-search').val() || '').trim().toLowerCase();
            if (!term) return null;
            const parentsWithMatch = {};
            (fullDataset || []).forEach(function(r) {
                if (r.is_parent_summary !== true && String(r.sku || '').toLowerCase().indexOf(term) !== -1) {
                    parentsWithMatch[r.parent] = true;
                }
            });
            return function(data) {
                if (data.is_parent_summary === true) return !!parentsWithMatch[data.parent];
                return String(data.sku || '').toLowerCase().indexOf(term) !== -1;
            };
        }

        function applyFilters() {
            updateViewCounts();
            // When Play navigation is active, ignore all filters and show only current parent (same as product master)
            if (isPlayNavigationActive) {
                showCurrentParentPlayView();
                return;
            }

            const wasInDotView = !!dotExpandedParent;
            dotExpandedParent = null;
            const skuParentFilter = $('#sku-parent-filter').val();

            // Parent Only rebuilds its own dataset from fullDataset
            if (skuParentFilter === 'parent') {
                table.clearFilter();
                expandedParent = null;
                buildParentView();
                return;
            }

            const doFilters = function() {
                const inventoryFilter = $('#inventory-filter').val();
                const dilFilter = $('.column-filter[data-column="dil_percent"].active')?.data('color') || 'all';

                table.clearFilter();

                // Hist filter (default: hide SKU rows pushed within the last 7 days)
                if (pushHistoryFilterMode() !== 'all') {
                    table.addFilter(function(data) { return passesPushHistoryFilter(data); });
                }

                // SKU Only — hide parent summary rows
                if (skuParentFilter === 'sku') {
                    table.addFilter(function(data) {
                        return data.is_parent_summary !== true;
                    });
                }

                if (inventoryFilter === 'zero') {
                    table.addFilter("inventory", "=", 0);
                } else if (inventoryFilter === 'more') {
                    table.addFilter("inventory", ">", 0);
                }

                if (dilFilter !== 'all') {
                    table.addFilter(function(data) {
                        const inv = parseFloat(data['inventory']) || 0;
                        const l30 = parseFloat(data['overall_l30']) || 0;
                        const dil = inv === 0 ? 0 : (l30 / inv) * 100;
                        if (dilFilter === 'red') return dil < 25;
                        if (dilFilter === 'green') return dil >= 25 && dil < 50;
                        if (dilFilter === 'pink') return dil >= 50;
                        return true;
                    });
                }

                const cvrRange = piActiveRange('avg_cvr');
                if (cvrRange !== 'all') {
                    table.addFilter(function(data) {
                        return piCvrRangeMatch(parseFloat(data['avg_cvr']) || 0, cvrRange);
                    });
                }

                const gpftRange = piActiveRange('avg_gpft');
                if (gpftRange !== 'all') {
                    table.addFilter(function(data) {
                        const gpft = parseFloat(data['avg_gpft']) || 0;
                        if (gpftRange === 'lt-20') return gpft <= 20;
                        if (gpftRange === '20-30') return gpft > 20 && gpft < 30;
                        if (gpftRange === '30-43') return gpft >= 30 && gpft < 43;
                        if (gpftRange === 'gt-43') return gpft >= 43;
                        if (gpftRange === '30-40') return gpft >= 30 && gpft < 43;
                        if (gpftRange === 'gt-40') return gpft >= 43;
                        if (gpftRange === 'negative' || gpftRange === '0-10' || gpftRange === '10-20') return gpft < 20;
                        if (gpftRange === '40-50' || gpftRange === '50-60' || gpftRange === '50+') return gpft > 40;
                        return true;
                    });
                }

                const npftRange = piActiveRange('avg_pft');
                if (npftRange !== 'all') {
                    table.addFilter(function(data) {
                        const npft = parseFloat(data['avg_pft']) || 0;
                        if (npftRange === 'lt-10') return npft <= 10;
                        if (npftRange === '10-20') return npft > 10 && npft < 20;
                        if (npftRange === '20-33') return npft >= 20 && npft < 33;
                        if (npftRange === 'gte-33') return npft >= 33;
                        if (npftRange === 'lt-30') return npft <= 10;
                        if (npftRange === '30-40') return npft > 10 && npft < 20;
                        if (npftRange === '40-50') return npft >= 20 && npft < 33;
                        if (npftRange === 'gt-50') return npft >= 33;
                        return true;
                    });
                }

                const swL30MatchFilter = ($('#sw-l30-match-filter').val() || 'all').toString();
                if (swL30MatchFilter === 'red') {
                    table.addFilter(function(data) {
                        const sw = parseFloat(data.m_l30 ?? 0);
                        const ov = parseFloat(data.overall_l30 ?? 0);
                        return Math.abs(sw - ov) >= 0.01;
                    });
                }

                // Apply SKU and Parent search filters
                const skuSearchFn = piSkuSearchFilterFn();
                if (skuSearchFn) table.addFilter(skuSearchFn);
                const parentVal = $('#parent-search').val();
                if (parentVal) table.addFilter("parent", "like", parentVal);

                updateRecentPushedToggle();
                updateSummary();
            };

            // Parent Only / dot-expand replace table data — must restore fullDataset for SKU Only / Both
            const currentLen = (typeof table.getDataCount === 'function')
                ? table.getDataCount('all')
                : ((table.getData('all') || []).length);
            const needsFullRestore = fullDataset.length > 0 && (
                wasInDotView || currentLen !== fullDataset.length
            );

            if (needsFullRestore) {
                suppressDataLoadedHandler = true;
                table.setData(fullDataset).then(doFilters);
            } else {
                doFilters();
            }
        }

        // The Both / SKU Only / Parent Only choice is remembered: it is the default the next time the page opens
        const SKU_PARENT_VIEW_STORAGE_KEY = 'price_increase_sku_parent_view_v1';
        (function restoreSkuParentView() {
            try {
                const saved = localStorage.getItem(SKU_PARENT_VIEW_STORAGE_KEY);
                if (saved && $('#sku-parent-filter option[value="' + saved + '"]').length) {
                    $('#sku-parent-filter').val(saved);
                }
            } catch (e) { /* storage blocked: keep the page default (Parent Only) */ }
        })();
        $('#sku-parent-filter').on('change', function() {
            try { localStorage.setItem(SKU_PARENT_VIEW_STORAGE_KEY, String($(this).val() || 'parent')); } catch (e) { /* ignore */ }
        });

        $('#inventory-filter, #sku-parent-filter, #sw-l30-match-filter').on('change', function() {
            applyFilters();
        });

        // ==================== SUMMARY FUNCTIONS ====================
        
        function updateSummary() {
            const data = table.getData('active');
            const skuParentFilter = $('#sku-parent-filter').val();
            // Avoid double-counting: Parent Only → parents; SKU Only → children; Both → children only
            const metricRows = skuParentFilter === 'parent'
                ? data.filter(r => r.is_parent_summary === true)
                : data.filter(r => r.is_parent_summary !== true);

            let totalInv = 0, totalL30 = 0, totalSwL30 = 0, totalViews = 0;
            let totalPrice = 0, priceCount = 0;
            let totalAmzLmp = 0, amzLmpCount = 0;

            metricRows.forEach(row => {
                totalInv += parseFloat(row['inventory']) || 0;
                totalL30 += parseFloat(row['overall_l30']) || 0;
                totalSwL30 += parseFloat(row['m_l30']) || 0;
                totalViews += parseInt(row['total_views'], 10) || 0;
                const price = parseFloat(row['avg_price']) || 0;
                if (price > 0) {
                    totalPrice += price;
                    priceCount++;
                }
                const amzLmp = parseFloat(row['amazon_lmp_price']) || 0;
                if (amzLmp > 0) {
                    totalAmzLmp += amzLmp;
                    amzLmpCount++;
                }
            });

            // Dil = (Σ OV L30 / Σ INV) × 100 — not mean of row Dil%s
            const avgDil = totalInv > 0 ? (totalL30 / totalInv) * 100 : 0;
            // CVR = (Σ SW L30 / Σ Views) × 100 — same formula as row avg_cvr
            const avgCvr = totalViews > 0 ? (totalSwL30 / totalViews) * 100 : 0;
            const avgPrice = priceCount > 0 ? totalPrice / priceCount : 0;
            const avgAmzLmp = amzLmpCount > 0 ? totalAmzLmp / amzLmpCount : 0;

            const lqsRows = metricRows;
            let lqsSum = 0, lqsCount = 0;
            lqsRows.forEach(row => {
                const lqs = row.listing_quality_score;
                if (lqs == null || lqs === '') return;
                const num = typeof lqs === 'number' ? lqs : parseFloat(lqs);
                if (isNaN(num)) return;
                lqsSum += num;
                lqsCount++;
            });
            const avgLqs = lqsCount > 0 ? lqsSum / lqsCount : null;

            $('#total-inv-badge').text(totalInv.toLocaleString());
            $('#total-l30-badge').text(totalL30.toLocaleString());
            $('#avg-dil-badge').html('<span style="' + styleForCellColor(getDilPercentColor(avgDil)) + '">' + avgDil.toFixed(1) + '%</span>');
            $('#total-views-badge').text(totalViews.toLocaleString());
            $('#avg-cvr-badge').text(avgCvr.toFixed(1) + '%');
            $('#avg-price-badge').text('$' + avgPrice.toFixed(2));
            $('#amz-lmp-badge').text('$' + avgAmzLmp.toFixed(2));
            $('#avg-lqs-badge').text(avgLqs === null ? '-' : avgLqs.toFixed(1));

            const headerCb = document.querySelector('#cvr-table .select-all-cb');
            if (headerCb) headerCb.checked = isAllFilteredSelected();
        }

        // ==================== COLUMN VISIBILITY FUNCTIONS ====================

        // Permanently removed from Columns dropdown and kept hidden in the table
        const CVR_HIDDEN_FROM_COLUMN_MENU = [
            'amazon_price', 'amz_pft', 'amz_roi',
            'ebay_lmp_price', 'google_lmp_price', 'temu_lmp_price',
            'shein_l30', 'faire_l30', 'ae_l30', 'pp_l30'
        ];

        // Columns panel: the same shared panel as /amazon-tabulator-view (resources/views/partials/tabulator-column-manager.blade.php):
        // headers (groups) you can add / rename / delete, quick search, search & add, drag between headers, Ctrl+C / Ctrl+V, Save & Close.
        const tcmConfig = {
            channel: 'price_increase',
            // Same saved visibility as before (channel pricing_master_cvr), so everyone's shown / hidden columns are kept
            visibilityUrl: '/cvr-master-column-visibility',
            groups: [
                { key: 'basic', label: 'Basic' },
                { key: 'inventory', label: 'Inventory & Sales' },
                { key: 'price', label: 'Price' },
                { key: 'other', label: 'Temu & Other' }
            ],
            fallbackGroup: 'other',
            showAll: true,
            skipFields: ['_select'].concat(CVR_HIDDEN_FROM_COLUMN_MENU)
        };
        const tcmHooks = {
            classify: function(field, title) {
                const t = String(title || '').toLowerCase();
                if (/temu/.test(t)) return 'other';
                if (t === 'p' || t === '#' || /\b(sku|parent|image|details|hist|push pending|label|audit|missing)\b/.test(t)) return 'basic';
                if (/\b(inv|ov l30|sw l30|dil|cvr|views|rating|lqs)\b/.test(t)) return 'inventory';
                if (/\b(prc|price|nroi|groi|gpft|npft|lmp|sprice)\b/.test(t)) return 'price';
                return 'other';
            },
            skip: function(field, title) { return !String(title || '').trim(); },
            // Applied after the saved layout loads (the panel can still change them afterwards, as before)
            forceVisible: function(field) {
                if (CVR_HIDDEN_FROM_COLUMN_MENU.indexOf(field) !== -1) return false;
                if (field === 'image_path' || field === 'parent_display') return false; // text columns stay hidden by default
                if (field === 'label' || field === 'audit' || field === 'box_sprice') return true;
                return undefined;
            }
        };
        @include('partials.tabulator-column-manager')

        // ==================== TABLE EVENTS ====================
        
        table.on('tableBuilt', function() {
            applyColumnVisibilityFromServer(); // saved columns + order, then builds the Columns panel
        });

        table.on('dataLoaded', function(data) {
            // Ignore dataLoaded triggered by local setData (dot view / parent view / restore)
            if (suppressDataLoadedHandler) {
                suppressDataLoadedHandler = false;
                return;
            }

            // Reorder so "10 FR" group is first, then others A-Z; within group children A-Z then parent row last
            const reordered = reorderDataWith10FRFirst(data);
            fullDataset = reordered;
            updateHistHeaderCount();
            updatePushPendingHeaderCount();

            suppressDataLoadedHandler = true;
            table.setData(reordered).then(function() {
                updateRecentPushedToggle();
                applyFilters();
                updateSummary();
                if (!playStateRestored) {
                    playStateRestored = true;
                    restorePlayState();   // refresh keeps Play / Pause and the parent you were on
                }
            });
        });
        let playStateRestored = false;

        table.on('renderComplete', function() {
            setTimeout(() => updateSummary(), 100);
        });

        // ==================== EXPORT FUNCTIONS ====================
        
        $('#export-btn').on('click', function() {
            const exportData = [];
            const visibleColumns = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(col => col.isVisible()));
            // ^ every column of the page (shown or hidden), see js/tabulator-download-all-columns.js
            
            const headers = visibleColumns.map(col => {
                let title = col.getDefinition().title || col.getField();
                return title.replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]*>/g, '').trim();
            });
            exportData.push(headers);
            
            const data = table.getData("active");
            data.forEach(row => {
                const rowData = [];
                visibleColumns.forEach(col => {
                    const field = col.getField();
                    let value = row[field];
                    
                    if (value === null || value === undefined) value = '';
                    else if (typeof value === 'number') value = parseFloat(value.toFixed(2));
                    else if (typeof value === 'string') value = value.replace(/<[^>]*>/g, '').trim();
                    
                    rowData.push(value);
                });
                exportData.push(rowData);
            });
            
            let csv = '';
            exportData.forEach(row => {
                csv += row.map(cell => {
                    if (typeof cell === 'string' && (cell.includes(',') || cell.includes('"') || cell.includes('\n'))) {
                        return '"' + cell.replace(/"/g, '""') + '"';
                    }
                    return cell;
                }).join(',') + '\n';
            });
            
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', 'cvr_master_export_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            
            showToast('Export downloaded successfully!', 'success');
        });

        // ==================== PRICING MASTER ROLLING L30 CHARTS (SKU-wise: Inv, OV L30, Price, CVR) ====================
        let pricingMasterChartInstance = null;
        let currentPricingChartMetric = 'inv';
        let currentPricingChartSku = '';
        let currentPricingChartParent = '';
        let currentPricingChartAggregate = false;
        let currentPricingChartDays = 30;
        let currentPricingChartSource = 'cvr'; // 'cvr' | 'temu_views' | 'channel_price'
        let currentPricingChartMarketplace = '';
        let currentPricingChartCurrentPrice = null;
        let currentPricingChartCurrentValue = null;
        const pricingChartMetricLabels = { inv: 'Inv', ov_l30: 'OV L30', channel_l30: 'L30', price: 'Price', channel_price: 'Price', cvr: 'CVR', dil: 'DIL', amz_price: 'Amz Price', rating: 'Rating', total_views: 'Total Views', temu_views: 'Temu Views' };
        const pricingChartRangeLabel = (days) => 'L' + days;

        /**
         * Open chart modal safely. When OV L30 is already open, stack chart above it
         * without trapping the OV L30 modal under a raised backdrop.
         */
        function showPricingMasterChartModal() {
            const chartEl = document.getElementById('pricingMasterChartModal');
            if (!chartEl) return;
            const ovl30Open = $('#ovl30DetailsModal').hasClass('show');
            chartEl.classList.toggle('pi-chart-over-ovl30', ovl30Open);
            const existing = bootstrap.Modal.getInstance(chartEl);
            const modal = existing || new bootstrap.Modal(chartEl);
            modal.show();
            if (ovl30Open) {
                // Raise only the newest backdrop (chart's), leave OV L30 backdrop alone
                setTimeout(function() {
                    const backs = document.querySelectorAll('.modal-backdrop');
                    if (backs.length) {
                        backs[backs.length - 1].style.zIndex = '1080';
                        backs[backs.length - 1].classList.add('pi-chart-backdrop');
                    }
                }, 10);
            }
            loadPricingMasterChart();
        }

        $(document).on('hidden.bs.modal', '#pricingMasterChartModal', function() {
            this.classList.remove('pi-chart-over-ovl30');
            document.querySelectorAll('.modal-backdrop.pi-chart-backdrop').forEach(function(el) {
                el.classList.remove('pi-chart-backdrop');
                el.style.zIndex = '';
            });
            setTimeout(cleanupOrphanModalBackdrops, 50);
        });

        $(document).on('hidden.bs.modal', '#lmpModal, #missingListingsModal, #remarkHistoryModal', function() {
            setTimeout(cleanupOrphanModalBackdrops, 50);
        });

        $(document).on('click', '.summary-chart-badge', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const metric = $(e.currentTarget).attr('data-metric') || $(e.currentTarget).data('metric');
            if (!metric) return;
            currentPricingChartSource = 'cvr';
            currentPricingChartMetric = metric;
            currentPricingChartSku = '';
            currentPricingChartParent = '';
            currentPricingChartAggregate = true;
            currentPricingChartDays = 30;
            $('#pricingMasterChartRangeSelect').val('30');
            const label = pricingChartMetricLabels[metric] || metric;
            $('#pricingMasterChartModalTitle').text('Price Increase - All (Summary) - ' + label + ' (Rolling ' + pricingChartRangeLabel(30) + ')');
            $('#pricingMasterChartContainer').hide();
            $('#pricingMasterChartNoData').hide();
            $('#pricingMasterChartLoading').show();
            showPricingMasterChartModal();
        });

        $(document).on('click', '.pricing-master-chart-link', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $el = $(e.currentTarget);
            const metric = $el.attr('data-metric') || $el.data('metric');
            const sku = String($el.attr('data-sku') || $el.data('sku') || '').trim();
            const parent = String($el.attr('data-parent') || $el.data('parent') || '').trim();
            const marketplace = String($el.attr('data-marketplace') || $el.data('marketplace') || '').trim();
            const currentPriceRaw = $el.attr('data-current-price') || $el.data('current-price');
            if (!metric) return;

            // OV L30 per-channel Price dot → channel-specific history
            if (metric === 'channel_price' || (marketplace && (metric === 'price' || metric === 'amz_price'))) {
                if (!sku) { showToast('SKU not found for chart', 'error'); return; }
                if (!marketplace) { showToast('Marketplace not found for price chart', 'error'); return; }
                currentPricingChartSource = 'channel_price';
                currentPricingChartMetric = 'channel_price';
                currentPricingChartSku = sku;
                currentPricingChartParent = '';
                currentPricingChartAggregate = false;
                currentPricingChartMarketplace = marketplace;
                const cp = parseFloat(currentPriceRaw);
                currentPricingChartCurrentPrice = (isFinite(cp) && cp > 0) ? cp : null;
                currentPricingChartDays = 30;
                $('#pricingMasterChartRangeSelect').val('30');
                $('#pricingMasterChartModalTitle').text(
                    'Price Increase - ' + sku + ' - ' + marketplace + ' Price (Rolling ' + pricingChartRangeLabel(30) + ')'
                );
                $('#pricingMasterChartContainer').hide();
                $('#pricingMasterChartNoData').hide();
                $('#pricingMasterChartLoading').show();
                showPricingMasterChartModal();
                return;
            }

            // Per-channel L30 dot → channel-specific L30 history
            if (metric === 'channel_l30') {
                if (!sku) { showToast('SKU not found for chart', 'error'); return; }
                if (!marketplace) { showToast('Marketplace not found for L30 chart', 'error'); return; }
                currentPricingChartSource = 'channel_l30';
                currentPricingChartMetric = 'channel_l30';
                currentPricingChartSku = sku;
                currentPricingChartParent = '';
                currentPricingChartAggregate = false;
                currentPricingChartMarketplace = marketplace;
                currentPricingChartCurrentPrice = null;
                const cvRaw = parseFloat($el.attr('data-current-value'));
                currentPricingChartCurrentValue = isFinite(cvRaw) ? cvRaw : null;
                currentPricingChartDays = 30;
                $('#pricingMasterChartRangeSelect').val('30');
                $('#pricingMasterChartModalTitle').text(
                    'Price Increase - ' + sku + ' - ' + marketplace + ' L30 (Rolling ' + pricingChartRangeLabel(30) + ')'
                );
                $('#pricingMasterChartContainer').hide();
                $('#pricingMasterChartNoData').hide();
                $('#pricingMasterChartLoading').show();
                showPricingMasterChartModal();
                return;
            }

            currentPricingChartSource = 'cvr';
            currentPricingChartMarketplace = '';
            currentPricingChartCurrentPrice = null;
            currentPricingChartCurrentValue = null;
            currentPricingChartAggregate = false;
            const isParentChart = parent !== '' || (sku.indexOf('PARENT ') === 0);
            const displayName = isParentChart ? (parent || sku.replace(/^PARENT\s+/i, '')) : sku;
            if (!isParentChart && !sku) { showToast('SKU not found for chart', 'error'); return; }
            if (isParentChart) {
                currentPricingChartParent = parent || sku.replace(/^PARENT\s+/i, '').trim();
                currentPricingChartSku = '';
            } else {
                currentPricingChartParent = '';
                currentPricingChartSku = sku;
            }
            currentPricingChartMetric = metric;
            // Modal INV / L30 / Dil badges — overlay today's badge value on the chart
            if (metric === 'inv' || metric === 'ov_l30' || metric === 'dil') {
                let raw = $el.attr('data-current-value');
                if (raw == null || raw === '') {
                    const $strong = $el.find('strong').first();
                    raw = $strong.length ? $strong.text() : '';
                }
                const n = parseFloat(String(raw).replace(/[^0-9.\-]/g, ''));
                currentPricingChartCurrentValue = isFinite(n) ? n : null;
            }
            currentPricingChartDays = 30;
            $('#pricingMasterChartRangeSelect').val('30');
            const label = pricingChartMetricLabels[metric] || metric;
            $('#pricingMasterChartModalTitle').text('Price Increase - ' + displayName + (isParentChart ? ' (Parent)' : '') + ' - ' + label + ' (Rolling ' + pricingChartRangeLabel(30) + ')');
            $('#pricingMasterChartContainer').hide();
            $('#pricingMasterChartNoData').hide();
            $('#pricingMasterChartLoading').show();
            showPricingMasterChartModal();
        });

        // Temu Views chart — same /temu-metrics-history source as /temu-decrease Views dot
        $(document).on('click', '.temu-views-chart-link', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const sku = String($(e.currentTarget).attr('data-sku') || $(e.currentTarget).data('sku') || '').trim();
            if (!sku) {
                showToast('SKU not found for Temu Views chart', 'error');
                return;
            }
            currentPricingChartSource = 'temu_views';
            currentPricingChartMetric = 'temu_views';
            currentPricingChartSku = sku;
            currentPricingChartParent = '';
            currentPricingChartAggregate = false;
            currentPricingChartDays = 30;
            $('#pricingMasterChartRangeSelect').val('30');
            $('#pricingMasterChartModalTitle').text('Price Increase - ' + sku + ' - Temu Views (Rolling L30)');
            $('#pricingMasterChartContainer').hide();
            $('#pricingMasterChartNoData').hide();
            $('#pricingMasterChartLoading').show();
            showPricingMasterChartModal();
        });

        $(document).on('change', '#pricingMasterChartRangeSelect', function() {
            const days = parseInt($(this).val(), 10);
            if (days === currentPricingChartDays) return;
            currentPricingChartDays = days;
            $('#pricingMasterChartModalTitle').text($('#pricingMasterChartModalTitle').text().replace(/Rolling L\d+/, 'Rolling ' + pricingChartRangeLabel(days)));
            loadPricingMasterChart();
        });

        function loadPricingMasterChart() {
            $('#pricingMasterChartLoading').show();
            $('#pricingMasterChartContainer').hide();
            $('#pricingMasterChartNoData').hide();

            // Temu Views history from /temu-decrease API
            if (currentPricingChartSource === 'temu_views') {
                $.ajax({
                    url: '/temu-metrics-history',
                    method: 'GET',
                    data: { sku: currentPricingChartSku, days: currentPricingChartDays },
                    success: function(data) {
                        $('#pricingMasterChartLoading').hide();
                        const rows = Array.isArray(data) ? data : [];
                        if (rows.length > 0) {
                            const mapped = rows.map(function(d) {
                                return {
                                    date: d.date_formatted || d.date || '',
                                    value: parseFloat(d.views) || 0
                                };
                            });
                            $('#pricingMasterChartContainer').show();
                            renderPricingMasterChart(mapped);
                        } else {
                            $('#pricingMasterChartNoData').show();
                        }
                    },
                    error: function() {
                        $('#pricingMasterChartLoading').hide();
                        $('#pricingMasterChartNoData').show();
                    }
                });
                return;
            }

            // Per-channel L30 history (OV L30 modal L30 column dots)
            if (currentPricingChartSource === 'channel_l30') {
                const l30Payload = {
                    sku: currentPricingChartSku,
                    marketplace: currentPricingChartMarketplace,
                    days: currentPricingChartDays
                };
                if (currentPricingChartCurrentValue != null) {
                    l30Payload.current_value = currentPricingChartCurrentValue;
                }
                $.ajax({
                    url: '/cvr-master-channel-l30-chart',
                    method: 'GET',
                    data: l30Payload,
                    success: function(response) {
                        $('#pricingMasterChartLoading').hide();
                        if (response.success && response.data && response.data.length > 0) {
                            $('#pricingMasterChartContainer').show();
                            renderPricingMasterChart(response.data);
                        } else {
                            $('#pricingMasterChartNoData').show();
                        }
                    },
                    error: function() {
                        $('#pricingMasterChartLoading').hide();
                        $('#pricingMasterChartNoData').show();
                    }
                });
                return;
            }

            // Per-channel Price history (OV L30 modal Price column dots)
            if (currentPricingChartSource === 'channel_price') {
                const payload = {
                    sku: currentPricingChartSku,
                    marketplace: currentPricingChartMarketplace,
                    days: currentPricingChartDays
                };
                if (currentPricingChartCurrentPrice != null) {
                    payload.current_price = currentPricingChartCurrentPrice;
                }
                $.ajax({
                    url: '/cvr-master-channel-price-chart',
                    method: 'GET',
                    data: payload,
                    success: function(response) {
                        $('#pricingMasterChartLoading').hide();
                        if (response.success && response.data && response.data.length > 0) {
                            $('#pricingMasterChartContainer').show();
                            renderPricingMasterChart(response.data);
                        } else {
                            $('#pricingMasterChartNoData').show();
                        }
                    },
                    error: function() {
                        $('#pricingMasterChartLoading').hide();
                        $('#pricingMasterChartNoData').show();
                    }
                });
                return;
            }

            const payload = { metric: currentPricingChartMetric, days: currentPricingChartDays };
            if (currentPricingChartAggregate) {
                payload.aggregate = 1;
            } else if (currentPricingChartParent) {
                payload.parent = currentPricingChartParent;
            } else {
                payload.sku = currentPricingChartSku;
            }
            if (currentPricingChartCurrentValue != null
                && (currentPricingChartMetric === 'inv'
                    || currentPricingChartMetric === 'ov_l30'
                    || currentPricingChartMetric === 'dil')) {
                payload.current_value = currentPricingChartCurrentValue;
            }
            $.ajax({
                url: '/cvr-master-chart-data',
                method: 'GET',
                data: payload,
                success: function(response) {
                    $('#pricingMasterChartLoading').hide();
                    if (response.success && response.data && response.data.length > 0) {
                        $('#pricingMasterChartContainer').show();
                        renderPricingMasterChart(response.data);
                    } else {
                        $('#pricingMasterChartNoData').show();
                    }
                },
                error: function() {
                    $('#pricingMasterChartLoading').hide();
                    $('#pricingMasterChartNoData').show();
                }
            });
        }

        function renderPricingMasterChart(data) {
            const ctx = document.getElementById('pricingMasterChart');
            if (!ctx) return;
            if (pricingMasterChartInstance) {
                pricingMasterChartInstance.destroy();
                pricingMasterChartInstance = null;
            }
            const labels = data.map(d => d.date);
            // Preserve nulls (days before first snapshot) — do not coerce to 0
            const values = data.map(function(d) {
                if (d.value === null || d.value === undefined || d.value === '') return null;
                const n = parseFloat(d.value);
                return isFinite(n) ? n : null;
            });
            const isPriceChart = currentPricingChartSource === 'channel_price'
                || currentPricingChartMetric === 'price'
                || currentPricingChartMetric === 'amz_price'
                || currentPricingChartMetric === 'channel_price';
            const numericValues = values.filter(function(v) {
                if (v === null || !isFinite(v)) return false;
                // Price charts: ignore placeholder 0s so MEDIAN/LOWEST stay real prices
                if (isPriceChart && v <= 0) return false;
                return true;
            });
            if (!numericValues.length) {
                $('#pricingMasterChartContainer').hide();
                $('#pricingMasterChartNoData').show();
                return;
            }
            const dataMin = Math.min.apply(null, numericValues);
            const dataMax = Math.max.apply(null, numericValues);
            const sorted = numericValues.slice().sort(function(a, b) { return a - b; });
            const mid = Math.floor(sorted.length / 2);
            const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
            const range = dataMax - dataMin || 1;
            const yMin = Math.max(0, dataMin - range * 0.1);
            const yMax = dataMax + range * 0.1;
            const fmtVal = (v) => {
                if (v === null || v === undefined || !isFinite(Number(v))) return '';
                // Prices: always show 2 decimals (never Math.round → "6")
                if (isPriceChart) {
                    return '$' + Number(v).toFixed(2);
                }
                if (currentPricingChartMetric === 'cvr' || currentPricingChartMetric === 'dil') return Number(v).toFixed(1) + '%';
                if (currentPricingChartMetric === 'rating') return Number(v).toFixed(1);
                if (currentPricingChartMetric === 'total_views' || currentPricingChartMetric === 'temu_views') {
                    return Math.round(v).toLocaleString('en-US');
                }
                return Math.round(v).toLocaleString('en-US');
            };
            $('#pricingMasterChartHighest').text(fmtVal(dataMax)).css('color', '#dc3545');
            $('#pricingMasterChartMedian').text(fmtVal(median)).css('color', '#6c757d');
            $('#pricingMasterChartLowest').text(fmtVal(dataMin)).css('color', '#198754');
            const dotColors = values.map(function(v, i) {
                if (v === null) return '#adb5bd';
                let prev = null;
                for (let j = i - 1; j >= 0; j--) {
                    if (values[j] !== null) { prev = values[j]; break; }
                }
                if (prev === null) return '#6c757d';
                return v > prev ? '#28a745' : v < prev ? '#dc3545' : '#6c757d';
            });
            const medianLinePlugin = {
                id: 'pricingMedianLine',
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
            const valueLabelsPlugin = {
                id: 'pricingValueLabels',
                afterDatasetsDraw(chart) {
                    const dataset = chart.data.datasets[0];
                    const meta = chart.getDatasetMeta(0);
                    const ctx = chart.ctx;
                    const n = meta.data.length;
                    // For dense daily series, label every Nth point (plus first/last / value changes)
                    const step = n > 20 ? Math.ceil(n / 12) : 1;
                    ctx.save();
                    ctx.font = 'bold 7px Inter, system-ui, sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    meta.data.forEach((point, i) => {
                        const val = dataset.data[i];
                        if (val === null || val === undefined || !isFinite(Number(val))) return;
                        let prev = null;
                        for (let j = i - 1; j >= 0; j--) {
                            const p = dataset.data[j];
                            if (p !== null && p !== undefined && isFinite(Number(p))) { prev = Number(p); break; }
                        }
                        const changed = prev !== null && Number(val) !== prev;
                        const show = i === 0 || i === n - 1 || changed || (step === 1) || (i % step === 0);
                        if (!show) return;
                        const x = point.x;
                        const y = point.y;
                        const offsetY = (i % 2 === 0) ? -7 : -14;
                        ctx.fillStyle = Number(val) === 0 ? '#198754' : Number(val) > 0 ? '#dc3545' : '#6c757d';
                        ctx.fillText(fmtVal(val), x, y + offsetY);
                    });
                    ctx.restore();
                }
            };
            pricingMasterChartInstance = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: pricingChartMetricLabels[currentPricingChartMetric] || currentPricingChartMetric,
                        data: values,
                        backgroundColor: 'rgba(108,117,125,0.08)',
                        borderColor: '#adb5bd',
                        borderWidth: 1.5,
                        fill: true,
                        tension: 0.3,
                        spanGaps: true,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        pointBackgroundColor: dotColors,
                        pointBorderColor: dotColors,
                        pointBorderWidth: 1.5
                    }]
                },
                plugins: [medianLinePlugin, valueLabelsPlugin],
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 18, left: 2, right: 2, bottom: 2 } },
                    plugins: { legend: { display: false } },
                    scales: {
                        y: {
                            min: yMin,
                            max: yMax,
                            ticks: { font: { size: 9 }, callback: function(value) { return fmtVal(value); } }
                        },
                        x: {
                            ticks: {
                                font: { size: 9 },
                                maxRotation: 45,
                                autoSkip: true,
                                maxTicksLimit: 16
                            }
                        }
                    }
                }
            });
        }

        // ==================== Audit (same as /amz-cvr-issues) ====================
        window.AmzCvrAuditBridge = {
            getTable: function() { return table; },
            rowSku: function(row) { return String((row && row.sku) || '').trim(); },
            rowParent: function(row) { return String((row && row.parent) || '').trim(); },
            rowInv: function(row) { return parseFloat(row && row.inventory) || 0; },
            rowViews: function(row) { return parseFloat(row && row.total_views) || 0; },
            rowCvr: function(row) { return parseFloat(row && row.avg_cvr) || 0; },
            rowPrice: function(row) { return parseFloat(row && row.amazon_price) || 0; },
            getSelectedSkus: function() { return []; }
        };
        @php
            $piAuditAssigneeEmails = [
                'pricing' => 'pricing1@5core.com',
                'compliance' => 'mgr-content@5core.com',
                'missing_listing' => 'ecomm6@5core.com',
                'advertisement' => 'mgr-advertisement@5core.com',
            ];
            $piAuditAssigneeUsers = \App\Models\User::query()
                ->where(function ($q) use ($piAuditAssigneeEmails) {
                    foreach ($piAuditAssigneeEmails as $email) {
                        $q->orWhereRaw('LOWER(email) = ?', [strtolower($email)]);
                    }
                })
                ->get(['id', 'name', 'email']);
            $piAuditAssigneeMap = [];
            foreach ($piAuditAssigneeEmails as $key => $email) {
                $user = $piAuditAssigneeUsers->first(
                    fn ($u) => strtolower((string) $u->email) === strtolower($email)
                );
                $piAuditAssigneeMap[$key] = [
                    'label' => match ($key) {
                        'pricing' => 'Pricing Issue',
                        'compliance' => 'Compliance Issue',
                        'missing_listing' => 'Missing listing Issue',
                        'advertisement' => 'Advertisement Issue',
                        default => ucfirst(str_replace('_', ' ', $key)) . ' Issue',
                    },
                    'email' => $email,
                    'user_id' => $user ? (int) $user->id : null,
                    'name' => $user ? (string) $user->name : null,
                    'custom' => false,
                ];
            }
        @endphp
        if (window.AmzCvrAudit && typeof window.AmzCvrAudit.init === 'function') {
            window.AmzCvrAudit.init({
                taskStoreUrl: @json(route('tasks.store')),
                historyStoreUrl: @json(route('amz.cvr.issues.history.store')),
                builtInAssignees: @json($piAuditAssigneeMap)
            });
        }
    });
</script>
@endsection
