@extends('layouts.vertical', ['title' => 'Order'])
@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <link rel="stylesheet" href="{{ asset('css/exec-typeahead.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* CD column (comparison data) */
        .toa-cd-cell {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 28px;
            cursor: pointer;
        }
        .toa-cd-cell i {
            transition: transform 0.15s ease, color 0.15s ease;
        }
        .toa-cd-cell:hover i {
            transform: scale(1.12);
        }
        .toa-supplier-count {
            font-weight: 600;
            color: #2563eb;
            text-decoration: none;
            line-height: 1.2;
            cursor: pointer;
        }
        .toa-supplier-count:hover {
            text-decoration: underline;
        }
        #toa-cd-hover-preview {
            position: fixed;
            z-index: 1080;
            max-width: 320px;
            word-break: break-word;
            padding: 10px 12px;
            background: #1a2942;
            color: #fff;
            border-radius: 8px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
            font-size: 12px;
            line-height: 1.5;
            pointer-events: none;
            display: none;
        }
        #toa-cd-hover-preview .cd-hover-label {
            color: #93c5fd;
            font-weight: 600;
        }

        /* Column show/hide menu */
        .toa-columns-wrap { position: relative; }
        .toa-cl-cell { display: flex; align-items: center; justify-content: center; gap: 4px; }
        .toa-cl-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; border: 1px solid rgba(0,0,0,0.08); }
        .toa-cl-item-row { display: flex; align-items: center; gap: 8px; padding: 6px 0; border-bottom: 1px solid #f1f5f9; }
        .toa-cl-item-row:last-child { border-bottom: none; }
        .toa-cl-item-row .form-check { flex: 1; margin: 0; }
        .toa-cl-item-row .toa-cl-remove-item { color: #94a3b8; }
        .toa-columns-menu {
            position: absolute; z-index: 4000; top: 100%; left: 0; margin-top: 4px;
            background: #fff; border: 1px solid #cbd5e1; border-radius: 8px;
            padding: 8px 10px; min-width: min(92vw, 720px); max-width: min(96vw, 780px);
            max-height: 70vh; overflow: auto;
            box-shadow: 0 6px 18px rgba(0,0,0,0.12);
        }
        .toa-columns-menu .toa-columns-head {
            display: flex; justify-content: space-between; align-items: center;
            gap: 8px; margin-bottom: 6px; padding-bottom: 6px; border-bottom: 1px solid #e2e8f0;
        }
        .toa-columns-menu .toa-col-vis-groups {
            display: grid;
            grid-template-columns: repeat(4, minmax(140px, 1fr));
            gap: 8px;
        }
        .toa-columns-menu .toa-col-vis-group {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 6px;
            min-height: 100px;
            display: flex;
            flex-direction: column;
        }
        .toa-columns-menu .toa-col-vis-group-title {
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
        .toa-columns-menu .toa-col-vis-group-title input { margin: 0; flex-shrink: 0; cursor: pointer; }
        .toa-columns-menu .toa-col-vis-group-list {
            flex: 1;
            max-height: 260px;
            overflow-y: auto;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .toa-columns-menu .toa-col-vis-item {
            margin: 0;
            padding: 0;
        }
        .toa-columns-menu .toa-col-vis-item > label {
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
        }
        .toa-columns-menu .form-check { margin-bottom: 3px; }
        .toa-columns-menu .form-check-label { cursor: pointer; }
        .toa-row-action-btn {
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            padding: 0 !important;
            color: #0d9488;
            line-height: 1;
        }
        .toa-row-action-btn:hover,
        .toa-row-action-btn:focus {
            color: #0f766e;
            background: transparent !important;
            opacity: 0.85;
        }
        .toa-row-action-btn i { font-size: 1.15rem; }

        /* Bulk Edit modal — searchable Select2 dropdowns */
        #toaActionModal .select2-container--bootstrap-5 .select2-selection {
            min-height: 31px;
            font-size: 0.875rem;
        }
        #toaActionModal .select2-container--bootstrap-5 .select2-search--dropdown .select2-search__field {
            font-size: 0.875rem;
        }

        /* Bulk Edit — right-side, full-height panel (--toa-inv-zoom compensates the 80% body zoom) */
        #toaActionModal {
            width: calc(var(--toa-inv-zoom, 1) * 100vw);
            height: calc(var(--toa-inv-zoom, 1) * 100vh);
            overflow: hidden;
        }
        #toaActionModal .modal-dialog.toa-modal-right {
            position: fixed;
            top: 0;
            right: 0;
            margin: 0;
            width: 640px;
            max-width: calc(var(--toa-inv-zoom, 1) * 100vw);
            height: calc(var(--toa-inv-zoom, 1) * 100vh);
            max-height: none;
            transform: translateX(100%);
            transition: transform 0.3s ease-out;
        }
        #toaActionModal.show .modal-dialog.toa-modal-right { transform: none; }
        #toaActionModal .modal-dialog.toa-modal-right .modal-content {
            height: 100%;
            border: 0;
            border-radius: 0;
            box-shadow: -8px 0 28px rgba(0, 0, 0, 0.25);
        }
        #toaActionModal .modal-dialog.toa-modal-right .modal-header { border-radius: 0; }
        #toaActionModal .modal-dialog.toa-modal-right .modal-body { overflow-y: auto; }

        /* ---------- Packaging & QC — full-height right-side panel ---------- */
        #pkgModal {
            width: calc(var(--toa-inv-zoom, 1) * 100vw);
            height: calc(var(--toa-inv-zoom, 1) * 100vh);
            overflow: hidden;
        }
        #pkgModal .modal-dialog.toa-pq-panel {
            position: fixed;
            top: 0;
            right: 0;
            margin: 0;
            width: 1240px;
            max-width: calc(var(--toa-inv-zoom, 1) * 100vw);
            height: calc(var(--toa-inv-zoom, 1) * 100vh);
            max-height: none;
            transform: translateX(100%);
            transition: transform 0.3s ease-out;
        }
        #pkgModal.show .modal-dialog.toa-pq-panel { transform: none; }
        #pkgModal .modal-content {
            height: 100%;
            border: 0;
            border-radius: 0;
            background: #f4f6fb;
            box-shadow: -12px 0 36px rgba(15, 23, 42, 0.28);
        }
        #pkgModal .pq-header {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 60%, #334155 100%);
            color: #fff;
            padding: 14px 20px;
            border: 0;
            display: flex;
            align-items: center;
            gap: 14px;
        }
        #pkgModal .pq-title { font-size: 1.05rem; font-weight: 700; margin: 0; letter-spacing: .2px; }
        #pkgModal .pq-sku-chip {
            display: inline-block;
            margin-left: 10px;
            padding: 3px 12px;
            border-radius: 999px;
            background: rgba(255,255,255,.14);
            border: 1px solid rgba(255,255,255,.25);
            font-size: .8rem;
            font-weight: 600;
        }
        #pkgModal .pq-tabs { display: flex; gap: 6px; margin-left: auto; }
        #pkgModal .pq-tab {
            border: 0;
            border-radius: 999px;
            padding: 5px 14px;
            font-size: .78rem;
            font-weight: 700;
            color: #fff;
            cursor: pointer;
            opacity: .92;
            transition: transform .15s, opacity .15s;
        }
        #pkgModal .pq-tab:hover { opacity: 1; transform: translateY(-1px); }
        #pkgModal .pq-tab-pkg { background: #2563eb; }
        #pkgModal .pq-tab-qc  { background: #d97706; }
        #pkgModal .pq-body {
            padding: 14px 16px;
            overflow: hidden;
            min-height: 0;
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            grid-template-rows: minmax(0, 1fr);
            gap: 16px;
        }

        #pkgModal .pq-section {
            --pq: #2563eb; --pq-soft: #eff6ff; --pq-line: #bfdbfe; --pq-ink: #1e3a8a;
            background: #fff;
            border: 1px solid var(--pq-line);
            border-top: 4px solid var(--pq);
            border-radius: 16px;
            box-shadow: 0 6px 18px rgba(15, 23, 42, .06);
            margin: 0;
            min-height: 0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        #pkgModal .pq-section.pq-qc {
            --pq: #d97706; --pq-soft: #fffbeb; --pq-line: #fde68a; --pq-ink: #92400e;
        }
        #pkgModal .pq-section-head {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 16px;
            background: var(--pq-soft);
            color: var(--pq-ink);
            font-weight: 800;
            font-size: .95rem;
            letter-spacing: .3px;
            border-bottom: 1px solid var(--pq-line);
        }
        #pkgModal .pq-section-icon {
            width: 30px; height: 30px; border-radius: 10px;
            display: inline-flex; align-items: center; justify-content: center;
            background: var(--pq); color: #fff; font-size: .9rem;
        }
        #pkgModal .pq-section-body { padding: 12px 16px 10px; overflow-y: auto; flex: 1 1 auto; min-height: 0; }

        #pkgModal .pq-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 14px; }
        #pkgModal .pq-full { grid-column: 1 / -1; }
        #pkgModal .pq-field label,
        #pkgModal .pq-tile-label {
            display: block;
            margin-bottom: 5px;
            font-size: .7rem;
            font-weight: 800;
            letter-spacing: .6px;
            text-transform: uppercase;
            color: var(--pq);
        }
        #pkgModal .pq-section .form-control {
            border-radius: 10px;
            border: 1px solid var(--pq-line);
            background: #fff;
            font-size: .85rem;
            padding: 6px 10px;
            box-shadow: none;
        }
        #pkgModal .pq-section .form-control:focus {
            border-color: var(--pq);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--pq) 22%, transparent);
        }
        #pkgModal .pq-ro {
            border: 1px dashed var(--pq-line);
            background: var(--pq-soft);
            color: #334155;
            border-radius: 10px;
            padding: 6px 10px;
            font-size: .82rem;
            white-space: pre-wrap;
            word-break: break-word;
            max-height: 110px;
            overflow-y: auto;
        }
        #pkgModal .pq-ro a { color: var(--pq); font-weight: 600; text-decoration: none; }
        #pkgModal .pq-barcode-row { display: flex; align-items: center; gap: 10px; }
        #pkgModal .pq-barcode-preview {
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 190px;
            height: 58px;
            padding: 3px 6px;
            background: #fff;
            border: 1px dashed var(--pq-line);
            border-radius: 10px;
        }
        #pkgModal .pq-barcode-preview img { max-width: 100%; max-height: 100%; object-fit: contain; }
        #pkgModal .pq-input-copy { flex: 1 1 auto; min-width: 0; display: flex; align-items: center; gap: 6px; }
        #pkgModal .pq-input-copy .form-control { flex: 1 1 auto; }
        #pkgModal .pq-copy-btn {
            flex: 0 0 auto;
            width: 32px; height: 32px;
            display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid var(--pq-line);
            border-radius: 9px;
            background: #fff;
            color: var(--pq);
            cursor: pointer;
            transition: background .15s, color .15s;
        }
        #pkgModal .pq-copy-btn:hover { background: var(--pq); color: #fff; }
        #pkgModal .pq-copy-btn.copied { background: #16a34a; border-color: #16a34a; color: #fff; }
        #pkgModal .pq-copy-btn i { font-size: 16px; line-height: 1; }
        #pkgModal .pq-top-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 14px; }
        #pkgModal .pq-top-row .pq-ident { flex: 0 1 200px; min-width: 0; gap: 8px; padding: 6px 8px; }
        #pkgModal .pq-top-row .pq-barcode-field { flex: 1 1 320px; min-width: 0; }
        #pkgModal .pq-top-row .pq-barcode-preview { width: 150px; }
        #pkgModal .pq-top-row .pq-input-copy .form-control { min-width: 60px; }
        #pkgModal .pq-top-row .pq-barcode-field label { margin-bottom: 3px; }
        #pkgModal .pq-ident {
            display: flex; align-items: center; gap: 12px;
            padding: 6px 10px;
            background: var(--pq-soft);
            border: 1px solid var(--pq-line);
            border-radius: 12px;
        }
        #pkgModal .pq-ident-img {
            width: 48px; height: 48px;
            object-fit: contain;
            border-radius: 10px;
            background: #fff;
            border: 1px solid var(--pq-line);
            flex: 0 0 auto;
        }
        #pkgModal .pq-ident-none { display: inline-flex; align-items: center; justify-content: center; color: #94a3b8; }
        #pkgModal .pq-ident-meta { display: flex; flex-direction: column; min-width: 0; flex: 1 1 auto; }
        #pkgModal .pq-ident-sku { font-weight: 800; font-size: .95rem; color: var(--pq-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #pkgModal .pq-dims { margin-top: 6px; padding: 6px 10px; background: var(--pq-soft); border: 1px solid var(--pq-line); border-radius: 12px; display: flex; flex-direction: column; gap: 5px; }
        #pkgModal .pq-dim-row { display: flex; align-items: center; gap: 8px; }
        #pkgModal .pq-dim-unit { flex: 0 0 34px; text-align: center; font-size: .7rem; font-weight: 800; letter-spacing: .5px; color: #fff; background: var(--pq); border-radius: 7px; padding: 4px 0; }
        #pkgModal .pq-dim-cell { flex: 1 1 0; min-width: 0; display: flex; align-items: center; gap: 5px; }
        #pkgModal .pq-dim-k { font-size: .7rem; font-weight: 800; color: var(--pq-ink); }
        #pkgModal .pq-dim-input { min-width: 0; text-align: center; padding: 4px 6px !important; }
        #pkgModal .pq-dim-input.is-changed { border-color: #16a34a; background: #f0fdf4; }
        #pkgModal .pq-dims .pq-copy-btn { width: 28px; height: 28px; }
        #pkgModal .pq-dims-ctn { margin-top: 6px; }
        #pkgModal .pq-siblings { margin: 6px 0 0 2px; padding-left: 1.6em; }
        #pkgModal .pq-siblings .form-check-input { border-color: #198754; accent-color: #198754; cursor: pointer; }
        #pkgModal .pq-siblings .form-check-label { display: inline; margin: 0; font-size: .82rem; font-weight: 600; letter-spacing: 0; text-transform: none; color: #198754 !important; cursor: pointer; }
        #pkgModal .pq-ctn-cbm { background: #f1f5f9 !important; text-align: center; padding: 4px 6px !important; min-width: 0; }
        #pkgModal .pq-cover-box {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 6px;
            padding: 6px 10px;
            background: var(--pq-soft);
            border: 1px dashed var(--pq-line);
            border-radius: 12px;
        }
        #pkgModal .pq-cover-label {
            font-size: .68rem;
            font-weight: 800;
            letter-spacing: .6px;
            text-transform: uppercase;
            color: var(--pq);
        }
        #pkgModal .pq-cover-link img {
            height: auto;
            max-height: 90px;
            max-width: 100%;
            min-height: 40px;
            object-fit: contain;
            border-radius: 8px;
            background: #fff;
            border: 1px solid var(--pq-line);
        }
        #pkgModal .pq-tile { margin-bottom: 0; min-width: 0; }
        #pkgModal .pq-section table { font-size: .8rem; }
        #pkgModal .pq-section thead th {
            background: var(--pq-soft) !important;
            color: var(--pq-ink);
            border-color: var(--pq-line) !important;
            font-weight: 700;
        }
        #pkgModal .pq-section td { border-color: var(--pq-line) !important; }
        #pkgModal .pq-section .btn-outline-primary {
            --bs-btn-color: var(--pq); --bs-btn-border-color: var(--pq);
            --bs-btn-hover-bg: var(--pq); --bs-btn-hover-border-color: var(--pq); --bs-btn-hover-color: #fff;
            --bs-btn-active-bg: var(--pq); --bs-btn-active-border-color: var(--pq);
            border-radius: 10px; font-weight: 600; font-size: .8rem;
        }
        #pkgModal .pq-footer {
            background: #fff;
            border-top: 1px solid #e2e8f0;
            padding: 12px 20px;
            gap: 8px;
        }
        #pkgModal #pkgModalSaveBtn {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            border: 0;
            border-radius: 10px;
            padding: 8px 22px;
            font-weight: 700;
            box-shadow: 0 6px 14px rgba(37, 99, 235, .35);
        }
        #pkgModal .pq-footer .btn-light { border-radius: 10px; font-weight: 600; }
        /* ---------- Issue reports modal (opened from the pen button in the Packaging & QC panel) ---------- */
        #toaIssueModal { z-index: 1075; }
        #toaIssueModal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, .45); }
        #toaIssueModal .toa-issue-header {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 12px 18px; color: #fff;
            background: linear-gradient(135deg, #92400e 0%, #d97706 100%);
        }
        #toaIssueModal .toa-issue-sku {
            display: inline-block; margin-left: 8px; padding: 2px 12px; border-radius: 999px;
            background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.3); font-size: .8rem; font-weight: 600;
        }
        #toaIssueModal .toa-issue-add { background: #fff; color: #92400e; font-weight: 700; border-radius: 999px; padding: 4px 14px; }
        #toaIssueModal .toa-issue-add:hover { background: #fef3c7; }
        #toaIssueModal .toa-issue-card {
            background: #fff; border: 1px solid #fde68a; border-left: 5px solid #d97706; border-radius: 14px;
            padding: 14px 16px; margin-bottom: 16px; box-shadow: 0 4px 14px rgba(146, 64, 14, .08);
        }
        #toaIssueModal .toa-issue-card.is-new { border-left-color: #2563eb; border-color: #bfdbfe; }
        #toaIssueModal .toa-issue-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 16px; }
        #toaIssueModal .toa-issue-full { grid-column: 1 / -1; }
        #toaIssueModal .toa-issue-lbl {
            display: block; margin-bottom: 4px; font-size: .7rem; font-weight: 800; letter-spacing: .6px;
            text-transform: uppercase; color: #b45309;
        }
        #toaIssueModal .form-control { border-radius: 10px; border: 1px solid #fde68a; font-size: .85rem; }
        #toaIssueModal .form-control:focus { border-color: #d97706; box-shadow: 0 0 0 3px rgba(217, 119, 6, .2); }
        #toaIssueModal .toa-issue-media {
            display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 6px;
        }
        #toaIssueModal .toa-issue-media img { max-height: 90px; max-width: 160px; border-radius: 8px; border: 1px solid #fde68a; object-fit: contain; background: #fff; }
        #toaIssueModal .toa-issue-media video { max-height: 130px; max-width: 100%; border-radius: 8px; background: #000; }
        #toaIssueModal .toa-issue-meta { font-size: .75rem; color: #64748b; }
        #toaIssueModal .toa-issue-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
        #toaIssueModal .toa-issue-status { font-size: .8rem; margin-right: auto; }
        #toaIssueModal .toa-issue-history {
            margin-top: 12px; padding: 10px 12px; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0;
            max-height: 220px; overflow-y: auto; font-size: .78rem;
        }
        #toaIssueModal .toa-issue-hist-row { padding: 6px 0; border-bottom: 1px dashed #e2e8f0; }
        #toaIssueModal .toa-issue-hist-row:last-child { border-bottom: 0; }
        #toaIssueModal .toa-issue-hist-user { font-weight: 700; color: #92400e; }
        #toaIssueModal .toa-issue-hist-change { margin-left: 12px; color: #334155; word-break: break-word; }
        #toaIssueModal .toa-issue-hist-old { color: #b91c1c; text-decoration: line-through; }
        #toaIssueModal .toa-issue-hist-new { color: #15803d; font-weight: 600; }
        #pkgModal .pq-issue-summary { margin-top: 10px; display: flex; flex-direction: column; gap: 8px; }
        #pkgModal .pq-issue-summary:empty { display: none; }
        #pkgModal .pq-is-card { background: #fee2e2; border: 1px solid #fca5a5; border-left: 4px solid #dc2626; border-radius: 10px; padding: 8px 10px; }
        #pkgModal .pq-is-meta { font-size: .72rem; color: #64748b; margin-bottom: 4px; }
        #pkgModal .pq-is-sec { display: flex; align-items: flex-start; gap: 8px; padding: 4px 0; }
        #pkgModal .pq-is-sec + .pq-is-sec { border-top: 1px dashed #fca5a5; }
        #pkgModal .pq-is-body { flex: 1 1 auto; min-width: 0; }
        #pkgModal .pq-is-lbl { font-size: .66rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--pq-ink); }
        #pkgModal .pq-is-text { font-size: .82rem; color: #1e293b; white-space: pre-wrap; word-break: break-word; }
        #pkgModal .pq-is-body img { max-width: 160px; max-height: 90px; border-radius: 6px; border: 1px solid var(--pq-line); display: block; margin-top: 2px; }
        #pkgModal .pq-is-body video { max-width: 220px; max-height: 120px; border-radius: 6px; display: block; margin-top: 2px; }
        #pkgModal .pq-is-sec .pq-copy-btn { width: 28px; height: 28px; border-radius: 8px; }
        #pkgModal .pq-is-card .pq-copy-btn { border-color: #fca5a5; }
        #pkgModal .pq-is-card .pq-is-lbl { color: #991b1b; }
        #pkgModal .pq-is-sec .pq-copy-btn i { font-size: 14px; }
        #pkgModal .pq-issue-pen {
            display: inline-flex; align-items: center; gap: 8px;
            border: 1px solid var(--pq); background: #fff; color: var(--pq-ink);
            border-radius: 999px; padding: 6px 16px; font-weight: 700; font-size: .85rem;
            cursor: pointer; transition: background .15s, color .15s;
        }
        #pkgModal .pq-issue-pen:hover { background: var(--pq); color: #fff; }
        #pkgModal .pq-issue-pen i { font-size: 16px; }
        #pkgModal .pq-issue-count {
            min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px;
            display: inline-flex; align-items: center; justify-content: center;
            background: #dc2626; color: #fff; font-size: .72rem; font-weight: 800;
        }
        @media (max-width: 800px) { #toaIssueModal .toa-issue-grid { grid-template-columns: 1fr; } }

        /* Narrow screens: stack Packaging over QC and let the body scroll. */
        @media (max-width: 900px) {
            #pkgModal .pq-body { grid-template-columns: 1fr; grid-template-rows: none; overflow-y: auto; }
            #pkgModal .pq-section { overflow: visible; }
            #pkgModal .pq-section-body { overflow: visible; }
            #pkgModal .pq-grid { grid-template-columns: 1fr; }
        }

        .tabulator .tabulator-header {
            background: linear-gradient(90deg, #D8F3F3 0%, #D8F3F3 100%);
            border-bottom: 1px solid #403f3f;
            box-shadow: 0 4px 16px rgba(37, 99, 235, 0.10);
        }

        .tabulator .tabulator-header .tabulator-col {
            text-align: center;
            background: #D8F3F3;
            border-right: 1px solid #262626;
            padding: 13px 8px;
            font-weight: 700;
            color: #1e293b;
            font-size: 0.86rem;
            letter-spacing: 0.02em;
            transition: background 0.2s;
        }

        .tabulator .tabulator-header .tabulator-col:hover {
            background: #D8F3F3;
            color: #2563eb;
        }

        .tabulator-row {
            background-color: #fff !important;
            transition: background 0.18s;
        }

        .tabulator-row:nth-child(even) {
            background-color: #f8fafc !important;
        }

        .tabulator .tabulator-cell {
            text-align: center;
            padding: 11px 8px;
            border-right: 1px solid #262626;
            border-bottom: 1px solid #262626;
            font-size: 0.8rem;
            color: #22223b;
            vertical-align: middle;
            transition: background 0.18s, color 0.18s;
        }

        .tabulator .tabulator-cell:focus {
            outline: 1px solid #262626;
            background: #e0eaff;
        }

        .tabulator .tabulator-cell.toa-exec-cell {
            padding-left: 2px !important;
            padding-right: 2px !important;
        }

        .tabulator-row:hover {
            background-color: #dbeafe !important;
        }

        /* Frozen columns: checkbox + SKU stay on the left, Action stays on the right while scrolling. */
        .tabulator .tabulator-cell.tabulator-frozen,
        .tabulator .tabulator-header .tabulator-col.tabulator-frozen {
            z-index: 3;
        }
        .tabulator .tabulator-cell.tabulator-frozen { background-color: inherit; }
        .tabulator .tabulator-cell.tabulator-frozen.tabulator-frozen-left,
        .tabulator .tabulator-header .tabulator-col.tabulator-frozen.tabulator-frozen-left {
            box-shadow: 3px 0 5px -2px rgba(15, 23, 42, 0.22);
        }
        .tabulator .tabulator-cell.tabulator-frozen.tabulator-frozen-right,
        .tabulator .tabulator-header .tabulator-col.tabulator-frozen.tabulator-frozen-right {
            box-shadow: -3px 0 5px -2px rgba(15, 23, 42, 0.22);
        }

        .parent-row {
            background-color: #e0eaff !important;
            font-weight: 700;
        }

        #account-health-master .tabulator {
            border-radius: 18px;
            box-shadow: 0 6px 24px rgba(37, 99, 235, 0.13);
            overflow: hidden;
            border: 1px solid #e5e7eb;
        }

        .tabulator .tabulator-row .tabulator-cell:last-child,
        .tabulator .tabulator-header .tabulator-col:last-child {
            border-right: none;
        }

        .tabulator .tabulator-footer {
            background: #f4f7fa;
            border-top: 1px solid #262626;
            font-size: 1rem;
            color: #4b5563;
            padding: 5px 12px;
            min-height: 100px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }

        .tabulator .tabulator-footer .tabulator-page-counter {
            display: block !important;
            font-weight: 500;
            color: #374151;
            padding: 8px 4px;
            white-space: nowrap;
        }

        .tabulator .tabulator-footer:hover {
            background: #e0eaff;
        }

        @media (max-width: 768px) {

            .tabulator .tabulator-header .tabulator-col,
            .tabulator .tabulator-cell {
                padding: 8px 2px;
                font-size: 0.95rem;
            }
        }

        /* Pagination styling */
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            padding: 8px 16px;
            margin: 0 4px;
            border-radius: 6px;
            font-size: 0.95rem;
            font-weight: 500;
            transition: all 0.2s;
        }

        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #e0eaff;
            color: #2563eb;
        }

        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #2563eb;
            color: white;
        }

        .green-bg {
            color: #05bd30 !important;
        }

        .pink-bg {
            color: #ff01d0 !important;
        }

        .red-bg {
            color: #ff2727 !important;
        }
        .to-order-filter-row { gap: 0.75rem; padding: 0.5rem 0; }
        .filter-item .form-select,
        .filter-item .form-control { min-height: 38px; font-size: 0.95rem; padding: 0.4rem 0.65rem; }
        .filter-item .form-select { min-width: 145px; }
        .filter-item .toa-search-input { min-width: 130px; max-width: 160px; }
        .toa-readonly-cell-text {
            color: #111827;
            font-weight: 600;
        }
        .toa-supplier-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.72rem;
            line-height: 1.2;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .toa-bl-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #198754;
        }
        .toa-bl-dot-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            line-height: 1;
        }
        #toOrderAnalysis-table .tabulator-header .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* Vertical column titles (same pattern as /forecast.analysis) */
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col {
            padding: 4px 2px;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            justify-content: center;
            gap: 4px;
            min-height: 65px;
            padding: 4px 3px;
            box-sizing: border-box;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            display: flex;
            flex-direction: row;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 2px;
            flex: 0 0 auto;
            min-height: 34px;
            width: 100%;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col:not(:first-child):not(.tabulator-field-SKU) .tabulator-col-title,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col:not(:first-child):not(.tabulator-field-SKU) .tabulator-title {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            white-space: nowrap;
            font-weight: 700;
            font-size: 0.68rem;
            line-height: 1.1;
            letter-spacing: 0.02em;
            text-align: center;
        }
        /* Header names truly centred: drop the space Tabulator reserves for the sort arrow
           (padding-right on sortable titles) which pushed every title off-centre. */
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col .tabulator-col-title,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding: 0 !important;
            margin: 0 auto;
            text-align: center;
            width: auto;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            justify-content: center;
            text-align: center;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col:first-child .tabulator-col-content {
            min-height: auto;
            flex-direction: row;
            align-items: center;
            justify-content: center;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col:first-child .tabulator-col-title,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col:first-child .tabulator-col-title-holder,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col:first-child .tabulator-title {
            writing-mode: horizontal-tb !important;
            transform: none !important;
            min-height: auto !important;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col.tabulator-field-SKU .tabulator-col-content,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col[tabulator-field="SKU"] .tabulator-col-content {
            min-height: auto !important;
            flex-direction: column;
            align-items: stretch;
            justify-content: center;
            gap: 4px;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col.tabulator-field-SKU .tabulator-col-title-holder,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col[tabulator-field="SKU"] .tabulator-col-title-holder {
            min-height: auto !important;
            flex-direction: row !important;
            align-items: center;
            justify-content: center;
            width: 100%;
        }
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col.tabulator-field-SKU .tabulator-col-title,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col.tabulator-field-SKU .tabulator-title,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col[tabulator-field="SKU"] .tabulator-col-title,
        #toOrderAnalysis-table.tabulator .tabulator-header .tabulator-col[tabulator-field="SKU"] .tabulator-title {
            writing-mode: horizontal-tb !important;
            transform: none !important;
            min-height: auto !important;
            font-size: 1.36rem !important;
            font-weight: 700;
            line-height: 1.15;
            letter-spacing: normal;
            text-align: center;
            white-space: nowrap;
        }

        /* Summary badges + filters on ONE row; wraps (filters drop below) on narrow screens */
        .toa-top-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 12px;
            margin-bottom: 8px;
        }
        .toa-summary {
            display: flex;
            flex-wrap: nowrap;
            align-items: stretch;
            gap: 6px;
            flex: 1 1 760px;
            min-width: 0;
        }
        .toa-top-filters { gap: 0.5rem; padding: 0; flex: 0 0 auto; }
        .toa-top-filters .filter-item .form-select,
        .toa-top-filters .filter-item .form-control { min-height: 34px; font-size: 0.88rem; padding: 0.25rem 0.5rem; }
        .toa-top-filters .filter-item .form-select { min-width: 130px; }
        .toa-top-filters .filter-item .toa-search-input { min-width: 100px; max-width: 120px; }
        .toa-top-row .toa-columns-menu { left: auto; right: 0; }
        .toa-summary-badge {
            flex: 1 1 0;
            min-width: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(3px, 0.5vw, 8px);
            padding: 7px clamp(6px, 0.7vw, 12px);
            border-radius: 8px;
            font-size: clamp(0.72rem, 0.9vw, 0.92rem);
            font-weight: 600;
            color: #fff;
            line-height: 1.2;
            white-space: nowrap;
            text-align: center;
            box-shadow: 0 2px 4px rgba(15, 23, 42, 0.15);
        }
        .toa-summary-badge .label { opacity: 0.95; font-weight: 500; flex-shrink: 0; }
        .toa-summary-badge .value {
            font-weight: 700;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .toa-badge--pending { background: #2563eb; }
        .toa-badge--value   { background: #0891b2; }
        .toa-badge--suppliers { background: #7c3aed; }
        .toa-badge--categories { background: #db2777; }
        .toa-badge--linkm { background: #0f766e; cursor: pointer; transition: transform 0.12s, filter 0.2s; }
        .toa-badge--linkm:hover { transform: translateY(-1px); filter: brightness(1.05); }
        .toa-badge--linkm.is-active { box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.35); }
        .toa-badge--findsup { background: #ea580c; cursor: pointer; transition: transform 0.12s, filter 0.2s; }
        .toa-badge--findsup:hover { transform: translateY(-1px); filter: brightness(1.05); }
        .toa-badge--findsup.is-active { box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.35); }
        .toa-badge--days    { background: #16a34a; cursor: pointer; transition: background 0.2s, transform 0.12s; }
        .toa-badge--days:hover { transform: translateY(-1px); filter: brightness(1.05); }
        .toa-badge--days.is-green  { background: #16a34a; }
        .toa-badge--days.is-yellow { background: #ca8a04; }
        .toa-badge--days.is-red    { background: #dc2626; }
        .toa-badge--cbm     { background: #16a34a; }

        /* History dot on every summary badge (standard summary-trend-dot: green up / red down / grey none). */
        .toa-summary-badge .toa-hist-dot {
            display: inline-block;
            width: 10px;
            height: 10px;
            min-width: 10px;
            border-radius: 50%;
            flex-shrink: 0;
            cursor: pointer;
            background: #9ca3af;
            box-shadow: 0 0 0 1.5px rgba(255, 255, 255, 0.9);
            transition: transform 0.12s;
        }
        .toa-summary-badge .toa-hist-dot.up { background: #22c55e; }
        .toa-summary-badge .toa-hist-dot.down { background: #ef4444; }
        .toa-summary-badge .toa-hist-dot.flat,
        .toa-summary-badge .toa-hist-dot.none { background: #9ca3af; }
        .toa-summary-badge .toa-hist-dot:hover { transform: scale(1.3); }

        /* Days history graph — same full-width layout as /all-marketplace-master */
        #toaDaysChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #toaDaysChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #toaDaysChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
        @media (max-width: 1100px) {
            .toa-summary {
                flex: 1 1 100%;
                overflow-x: auto;
                scrollbar-width: thin;
            }
            .toa-summary-badge {
                flex: 0 0 auto;
                min-width: max-content;
                font-size: 0.78rem;
                padding: 7px 12px;
            }
        }

        .toa-ctn-instr-wrap .toa-ctn-instructions-input {
            font-size: 12px;
        }
        .toa-ctn-instr-wrap .toa-copy-instr {
            flex-shrink: 0;
        }

        /* Instructions item PKG: ~100ch line width, wrap like Dim Wt Master */
        .toa-item-pkg-wrap {
            max-width: 100ch;
            margin: 0 auto;
            text-align: left;
        }
        .toa-item-pkg-textarea {
            width: 100%;
            max-width: 100ch;
            min-width: 12ch;
            min-height: 52px;
            font-size: 12px;
            line-height: 1.35;
            white-space: pre-wrap;
            word-break: break-word;
            overflow-wrap: anywhere;
            resize: vertical;
        }

        .toa-packing-design-instr {
            max-width: 36ch;
            margin: 0 auto;
            text-align: left;
            white-space: pre-wrap;
            word-break: break-word;
            overflow-wrap: anywhere;
            font-size: 12px;
            line-height: 1.35;
            max-height: 88px;
            overflow: auto;
        }

        /* NRP: REQ = green, 2BDC (NR) = red, LATER = yellow — medium dot + invisible select */
        .nrp-dot-cell {
            min-height: 36px;
            min-width: 44px;
        }
        .nrp-dot-cell .nrp-status-dot,
        .toa-data-dot-wrap .toa-status-dot,
        .toa-data-dot-btn .toa-status-dot {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            flex-shrink: 0;
            display: inline-block;
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.15);
        }
        .nrp-dot-cell .nrp-status-dot {
            /* inherits shared dot rules above */
        }
        .open-month-modal .toa-status-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            flex-shrink: 0;
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.15);
        }
        .nrp-dot-cell .nrp-nr-select {
            opacity: 0;
            cursor: pointer;
            margin: 0 !important;
            border: 0 !important;
            padding: 0 !important;
            background: transparent !important;
            -webkit-appearance: none;
            appearance: none;
        }

        .toa-data-dot-wrap {
            min-height: 36px;
            min-width: 44px;
        }
        .toa-data-dot-btn {
            line-height: 1;
            text-decoration: none !important;
        }

        .toa-moq-btn {
            min-width: 44px;
            min-height: 28px;
            line-height: 1.2;
            text-decoration: none !important;
            cursor: pointer;
        }
        .toa-moq-btn:hover {
            text-decoration: underline !important;
        }

        .toa-barcode-cell {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
        }
        .toa-barcode-img {
            max-width: 110px;
            max-height: 44px;
            object-fit: contain;
            border-radius: 4px;
            background: #fff;
        }

        /* Column header tooltips (Tabulator) — up to 2× header size, bold */
        .tabulator-tooltip {
            font-size: 2.16rem !important;
            font-weight: 700 !important;
            line-height: 1.35 !important;
            padding: 12px 18px !important;
            border-radius: 8px !important;
            box-shadow: 0 6px 22px rgba(15, 23, 42, 0.22) !important;
            max-width: min(92vw, 560px);
            white-space: normal;
            text-align: center;
        }

        /* Status-dot hover badges — up to 2× cell text, bold */
        .toa-data-dot-btn,
        .nrp-dot-cell {
            position: relative;
        }
        .purchase-hover-tip-badge {
            display: none;
            position: absolute;
            z-index: 2500;
            left: 50%;
            bottom: calc(100% + 8px);
            transform: translateX(-50%);
            background: #1e293b;
            color: #fff;
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.35;
            padding: 10px 16px;
            border-radius: 8px;
            white-space: nowrap;
            max-width: min(92vw, 420px);
            overflow: hidden;
            text-overflow: ellipsis;
            pointer-events: none;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.28);
        }
        .purchase-hover-tip-badge--wrap {
            white-space: normal;
            text-align: center;
            overflow: visible;
            text-overflow: unset;
        }
        .toa-data-dot-btn:hover .purchase-hover-tip-badge,
        .nrp-dot-cell:hover .purchase-hover-tip-badge {
            display: block;
        }

        @media (max-width: 768px) {
            .tabulator-tooltip {
                font-size: 1.65rem !important;
                padding: 10px 14px !important;
            }
            .purchase-hover-tip-badge {
                font-size: 1.5rem;
                padding: 8px 12px;
            }
        }
        .supplier-approval-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            padding: 0;
            border: 2px solid rgba(0, 0, 0, 0.12);
            display: inline-block;
            vertical-align: middle;
            cursor: pointer;
        }
        #addSupplierModal .modal-content,
        #addSupplierModal .modal-body {
            background-color: #fff !important;
        }
        .supplier-approval-dot--red { background-color: #dc3545; }
        .supplier-approval-dot--green { background-color: #198754; }
        .supplier-approval-dot--yellow { background-color: #ffc107; }
        .approval-form-dots label:has(input[type="radio"]:checked) {
            font-weight: 600;
        }
        .approval-form-dots input[type="radio"]:checked + span {
            box-shadow: 0 0 0 2px #495057;
            border-radius: 50%;
        }

        .toa-tm-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.7rem;
            min-width: 1.7rem;
            height: 1.4rem;
            padding: 0;
            margin: 0;
            border: none;
            border-radius: 7px;
            background: linear-gradient(135deg, #0d9488, #14b8a6);
            color: #fff;
            font-size: 0.62rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            line-height: 1;
            cursor: pointer;
        }
        .toa-tm-btn:hover {
            background: linear-gradient(135deg, #0f766e, #0d9488);
            color: #fff;
        }

        /* Full-viewport modal overlay — avoids misaligned dark block with body zoom / nested layout */
        .modal-backdrop {
            position: fixed !important;
            inset: 0 !important;
            z-index: 1040 !important;
            background-color: rgba(0, 0, 0, 0.5) !important;
        }
        .modal {
            z-index: 1050 !important;
        }
        .modal.show {
            background: transparent !important;
        }
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'css', 'lmpIgnoreModal' => '#toaLmpModal'])
    </style>
@endsection
@section('content')
    @include('layouts.shared.page-title', ['page_title' => 'Order', 'sub_title' => 'Order'])

    <div class="row">
        <div class="col-12">
            {{-- Summary badges + filters share ONE row to save vertical space (wraps on narrow screens) --}}
            <div class="toa-top-row">
            <div class="toa-summary" aria-label="Summary">
                <span class="toa-summary-badge toa-badge--pending" title="Pending items in current view">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="pending" role="button" tabindex="0" title="Pending history" aria-label="Pending history"></span>
                    <span class="label">🕒 Pending</span>
                    <span class="value" id="pendingItemsCount">00</span>
                </span>
                <span class="toa-summary-badge toa-badge--suppliers" id="toaSupplierBadge" title="Distinct suppliers in current view">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="suppliers" role="button" tabindex="0" title="Suppliers history" aria-label="Suppliers history"></span>
                    <span class="label">🏭 Suppliers</span>
                    <span class="value" id="toaSupplierCount">00</span>
                </span>
                <span class="toa-summary-badge toa-badge--findsup" id="toaFindSupplierBadge" role="button" tabindex="0"
                      title="Items with no supplier — click to show only these (click again to clear)">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="find_supplier" role="button" tabindex="0" title="Find Supplier history" aria-label="Find Supplier history"></span>
                    <span class="label">🔍 Find Supplier</span>
                    <span class="value" id="toaFindSupplierCount">00</span>
                </span>
                <span class="toa-summary-badge toa-badge--linkm" id="toaLinkMBadge" role="button" tabindex="0"
                      title="Items with no Sourcing link — click to show only these (click again to clear)">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="link_m" role="button" tabindex="0" title="Link M history" aria-label="Link M history"></span>
                    <span class="label">🔗 Link M</span>
                    <span class="value" id="toaLinkMCount">00</span>
                </span>
                <span class="toa-summary-badge toa-badge--categories" id="toaCategoryBadge" title="Distinct categories in current view">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="categories" role="button" tabindex="0" title="Categories history" aria-label="Categories history"></span>
                    <span class="label">🗂️ Categories</span>
                    <span class="value" id="toaCategoryCount">00</span>
                </span>
                <span class="toa-summary-badge toa-badge--value" title="Order value — sum of CP × MOQ for visible rows">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="value" role="button" tabindex="0" title="$ Value history" aria-label="Value history"></span>
                    <span class="label">$ Value</span>
                    <span class="value" id="totalOrderValue">0</span>
                </span>
                <span class="toa-summary-badge toa-badge--days is-green" id="toaDaysBadge"
                      role="button" tabindex="0"
                      title="Average days since DOA for visible rows. Click for history graph."
                      data-exact-value="">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="days" role="button" tabindex="0" title="Days history" aria-label="Days history"></span>
                    <span class="label">Days</span>
                    <span class="value" id="toaAverageDays">00</span>
                </span>
                <span class="toa-summary-badge toa-badge--cbm" title="Total CBM for visible rows">
                    <span class="summary-trend-dot none toa-hist-dot" data-metric="cbm" role="button" tabindex="0" title="CBM history" aria-label="CBM history"></span>
                    <span class="label">📦 CBM</span>
                    <span class="value" id="totalCBM">00</span>
                </span>
            </div>

            {{-- Filters + search (labels live in placeholders / default options) --}}
            <div class="d-flex flex-nowrap align-items-center to-order-filter-row toa-top-filters">
                <div class="filter-item">
                    <input type="text" id="toa-search-parent" class="form-control toa-search-input border border-primary" placeholder="Parent" aria-label="Parent">
                </div>
                <div class="filter-item">
                    <input type="text" id="toa-search-sku" class="form-control toa-search-input border border-primary" placeholder="SKU" aria-label="SKU">
                </div>
                <div class="filter-item" title="Navigation — play by supplier">
                    <div class="d-flex align-items-center gap-1">
                        <div class="btn-group" role="group" aria-label="Navigation">
                            <button id="play-backward" class="btn btn-light rounded-circle shadow-sm" style="width: 34px; height: 34px; padding: 0;" title="Previous supplier"><i class="fas fa-step-backward"></i></button>
                            <button id="play-pause" class="btn btn-warning rounded-circle shadow-sm" style="width: 34px; height: 34px; padding: 0; display: none;" title="Stop supplier play"><i class="fas fa-pause"></i></button>
                            <button id="play-auto" class="btn btn-primary rounded-circle shadow-sm" style="width: 34px; height: 34px; padding: 0;" title="Play by supplier"><i class="fas fa-play"></i></button>
                            <button id="play-forward" class="btn btn-light rounded-circle shadow-sm" style="width: 34px; height: 34px; padding: 0;" title="Next supplier"><i class="fas fa-step-forward"></i></button>
                        </div>
                        <span class="badge bg-warning text-dark" id="toa-supplier-play-label" style="font-size:0.7rem;display:none;max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title=""></span>
                    </div>
                </div>
                <div class="filter-item">
                    <select id="supplier-filter" class="form-select border border-primary exec-typeahead" title="Supplier" aria-label="Supplier" data-eta-placeholder="Supplier">
                        <option value="">Supplier</option>
                        <option value="__blank__">Blank / No supplier</option>
                        @foreach($allSuppliers ?? [] as $s)
                        <option value="{{ $s }}">{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-item toa-columns-wrap">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="toa-columns-btn" title="Show / hide columns" aria-label="Show / hide columns">
                        <i class="fas fa-table-columns"></i>
                    </button>
                    <div id="toa-columns-menu" class="toa-columns-menu" style="display:none;"></div>
                </div>
            </div>
            </div>{{-- /.toa-top-row --}}
            <span id="totalApprovedQty" class="d-none">00</span>
        </div>
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body">

                    <div id="toa-bulk-edit-badge" class="d-none mb-2 p-2 rounded border bg-light align-items-center gap-2 flex-wrap" style="min-height: 40px;">
                        <span class="fw-semibold text-dark" id="toa-bulk-edit-count">0 selected</span>
                        <span class="text-muted small">Select rows with checkboxes, then use <strong>Action</strong> for bulk field edits or <strong>CL Bulk Edit</strong> for the pre-order checklist.</span>
                        <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="toa-bulk-cl-btn" title="Bulk edit Pre-Order checklist for selected rows">
                            <i class="mdi mdi-magnify me-1"></i> CL Bulk Edit
                        </button>
                    </div>
                    <div id="toOrderAnalysis-table"></div>
                </div>
            </div>
        </div>
    </div>
    <!-- Review Modal -->
    <div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form id="reviewForm">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="reviewModalLabel">📝 To Order Review</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">🏭 Parent</label>
                                <input type="text" class="form-control" id="review_parent" name="parent"
                                    readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">🔢 SKU</label>
                                <input type="text" class="form-control" id="review_sku" name="sku" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">🏢 Supplier</label>
                                <input type="text" class="form-control" id="review_supplier" name="supplier"
                                    readonly>
                            </div>

                            <div class="col-md-12">
                                <label for="positive_review" class="form-label">✨ Positive Review <span
                                        class="text-danger">*</span></label>
                                <textarea class="form-control" id="positive_review" name="positive_review" rows="3"
                                    placeholder="Enter positive aspects..." required></textarea>
                            </div>
                            <div class="col-md-12">
                                <label for="negative_review" class="form-label">⚠️ Negative Review <span
                                        class="text-danger">*</span></label>
                                <textarea class="form-control" id="negative_review" name="negative_review" rows="3"
                                    placeholder="Enter areas of concern..." required></textarea>
                            </div>
                            <div class="col-md-12">
                                <label for="improvement" class="form-label">📈 Improvement Required <span
                                        class="text-danger">*</span></label>
                                <textarea class="form-control" id="improvement" name="improvement" rows="3"
                                    placeholder="Enter suggested improvements..." required></textarea>
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <label for="date_updated" class="form-label">📅 Date Updated <span
                                            class="text-danger">*</span></label>
                                    <input type="date" class="form-control" id="date_updated" name="date_updated"
                                        required>
                                </div>
                                <div class="col-md-6">
                                    <label for="clink" class="form-label">🔗 Competitor Link</label>
                                    <div class="input-group">
                                        <a href="#" class="btn btn-outline-primary" id="clink"
                                            target="_blank">
                                            <i class="mdi mdi-eye me-1"></i>
                                            View Competitor Link
                                        </a>
                                    </div>
                                    <small class="text-muted mt-1 d-block">Click to view the competitor link</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">❌ Close</button>
                        <button type="submit" class="btn btn-primary">
                            💾 Save Review
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- MONTH VIEW modal (Jan–Dec, same as forecast analysis) --}}
    <div class="modal fade" id="monthModal" tabindex="-1" aria-labelledby="monthModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content border-0 shadow-sm">
                <div class="modal-header bg-info text-white d-flex justify-content-between align-items-center">
                    <h5 class="modal-title mb-0">MONTH VIEW <span id="month-view-sku" class="ms-1"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body" id="monthModalBody">
                    <div id="monthCardWrapper" class="px-3">
                        <!-- Month cards inserted here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="toa-cd-hover-preview"></div>

    {{-- LMP Competitors Modal (same data source as /amazon-tabulator-view) --}}
    <div class="modal fade" id="toaLmpModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="fa fa-shopping-cart"></i> LMP Competitors for SKU: <span id="toaLmpSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="toaLmpDataList">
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

    {{-- MOQ edit modal --}}
    <div class="modal fade" id="toaMoqModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title mb-0">
                        MOQ
                        <span class="ms-1 text-white-50 small" id="toaMoqModalSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label for="toaMoqModalInput" class="form-label fw-semibold">Approved quantity (MOQ)</label>
                    <input type="number" id="toaMoqModalInput" class="form-control" min="0" max="99999" step="1" placeholder="Enter MOQ">
                    <div id="toaMoqModalDoaWrap" class="mt-3" style="display:none;">
                        <label for="toaMoqModalDoaInput" class="form-label fw-semibold">DOA</label>
                        <input type="date" id="toaMoqModalDoaInput" class="form-control">
                        <div class="form-text small">Date of approval (president only).</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="toaMoqModalSaveBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Instruction data modal (Item Pkg, Instr Carton, Design fields) --}}
    <div class="modal fade" id="toaDataModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title mb-0">
                        <span id="toaDataModalTitle">Instructions</span>
                        <span class="ms-1 text-white-50 small" id="toaDataModalSku"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="toaDataModalEmpty" class="alert alert-warning d-none mb-0">Data required</div>
                    <div id="toaDataModalFileWrap" class="d-none">
                        <p class="mb-2 text-break fw-semibold" id="toaDataModalFileLabel"></p>
                        <a id="toaDataModalFileLink" href="#" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-file-download me-1"></i> Download file
                        </a>
                    </div>
                    <textarea id="toaDataModalTextarea" class="form-control d-none" rows="8" maxlength="2000"></textarea>
                    <input type="text" id="toaDataModalInput" class="form-control d-none" maxlength="100">
                    <div id="toaDataModalReadonly" class="border rounded p-3 bg-light d-none" style="white-space:pre-wrap;word-break:break-word;"></div>
                    <p id="toaDataModalSourceNote" class="text-muted small mb-0 mt-2 d-none">Source: QC &amp; Packing (<a href="/customer-care/qc-and-packing" target="_blank" rel="noopener">open page</a>)</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary d-none" id="toaDataModalCopyBtn">
                        <i class="far fa-copy me-1"></i> Copy
                    </button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary d-none" id="toaDataModalSaveBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Suppliers-by-category modal: lists all suppliers in the row's category -->
    <div class="modal fade" id="supplierCategoryModal" tabindex="-1" aria-labelledby="supplierCategoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="supplierCategoryModalLabel">
                        <i class="fas fa-truck me-2"></i> Suppliers <span id="supplierCategoryName" class="ms-2 fw-normal"></span>
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <a href="https://www.alibaba.com" target="_blank" rel="noopener noreferrer"
                            class="d-inline-flex align-items-center justify-content-center bg-white rounded p-1"
                            title="Go to Alibaba.com" style="width:34px;height:34px;">
                            <img src="{{ asset('assets/images/alibaba-icon.png') }}" alt="Alibaba" style="width:24px;height:24px;object-fit:contain;">
                        </a>
                        <button type="button" class="btn btn-light btn-sm fw-semibold" id="catModalAddSupplierBtn">
                            <i class="mdi mdi-plus me-1"></i> Add Supplier
                        </button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body" id="supplierCategoryModalBody" style="background-color:#fff;"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- PKG & QC modal (merged): packaging / design / barcode / CDR + Issues, IR, Amz., LMP & Review for a SKU -->
    <div class="modal fade" id="pkgModal" tabindex="-1" aria-labelledby="pkgModalLabel" aria-hidden="true">
        <div class="modal-dialog toa-pq-panel">
            <div class="modal-content d-flex flex-column">
                <div class="pq-header justify-content-between">
                    <h5 class="pq-title" id="pkgModalLabel">
                        <i class="fas fa-layer-group me-2"></i>Packaging &amp; QC<span id="pkgModalSku" class="pq-sku-chip"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="pq-body flex-grow-1" id="pkgModalScroll">
                    <section class="pq-section pq-pkg" id="pqPackagingSection">
                        <div class="pq-section-head"><span class="pq-section-icon"><i class="fas fa-box-open"></i></span> Packaging</div>
                        <div class="pq-section-body">
                            <div class="pq-grid" id="pkgModalBody"></div>
                        </div>
                    </section>

                    <section class="pq-section pq-qc" id="pqQcSection">
                        <div class="pq-section-head"><span class="pq-section-icon"><i class="fas fa-wrench"></i></span> QC</div>
                        <div class="pq-section-body">
                            <div class="pq-grid">
                                <div class="pq-tile">
                                    <span class="pq-tile-label">Amz.</span>
                                    <div id="toaFixAmz"></div>
                                </div>
                                <div class="pq-tile">
                                    <span class="pq-tile-label">LMP</span>
                                    <div id="toaFixLmp"></div>
                                </div>
                                <div class="pq-tile pq-full">
                                    <span class="pq-tile-label">IR</span>
                                    <div id="toaFixIr"></div>
                                </div>
                                <div class="pq-tile pq-full">
                                    <span class="pq-tile-label">Review</span>
                                    <div id="toaFixReview"></div>
                                </div>
                                <div class="pq-tile pq-full">
                                    <button type="button" class="pq-issue-pen" id="toaIssuePenBtn" title="Explain an issue, add screenshot / video and a corrective action">
                                        <i class="mdi mdi-pencil"></i> Report / edit issues
                                        <span class="pq-issue-count d-none" id="toaIssuePenCount">0</span>
                                    </button>
                                    <div class="pq-issue-summary" id="toaIssueSummary"></div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
                <div class="modal-footer pq-footer">
                    <span id="pkgModalStatus" class="me-auto small text-muted"></span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="pkgModalSaveBtn">
                        <i class="fas fa-save me-1"></i> Save
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Issue reports modal: explain issue + screenshot + video + corrective action (multiple, with edit history) -->
    <div class="modal fade" id="toaIssueModal" tabindex="-1" aria-labelledby="toaIssueModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="toa-issue-header">
                    <h5 class="m-0 fw-bold" id="toaIssueModalLabel">
                        <i class="mdi mdi-pencil-box-outline me-2"></i>Issues <span id="toaIssueModalSku" class="toa-issue-sku"></span>
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm toa-issue-add" id="toaIssueAddBtn"><i class="mdi mdi-plus"></i> Add issue</button>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body" id="toaIssueList" style="background:#fffbf2;"></div>
                <div class="modal-footer">
                    <span class="me-auto small text-muted">Every save and delete is recorded in the issue's history with your name.</span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- QC / Improvement Required Modal (data from /customer-care/qc-and-packing) -->
    <div class="modal fade" id="qcIssueModal" tabindex="-1" aria-labelledby="qcIssueModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="qcIssueModalLabel">
                        <img src="{{ asset('assets/images/improvement.png') }}" alt="" style="width:24px;height:24px;object-fit:contain;" class="me-2">
                        Improvement Required <span id="qcIssueModalSku" class="ms-2 fw-normal"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="background-color:#fff;">
                    <h6 class="fw-bold text-secondary mb-2"><i class="fas fa-exclamation-triangle me-1"></i> Issues</h6>
                    <div id="qcIssueModalIssues"></div>
                    <hr class="my-3">
                    <h6 class="fw-bold text-secondary mb-2"><i class="fas fa-clock-rotate-left me-1"></i> History</h6>
                    <div id="qcIssueModalHistory"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Supplier Modal (duplicated from supplier list page; saves via supplier.create) -->
    <div class="modal fade" id="addSupplierModal" tabindex="-1" aria-labelledby="supplierModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered shadow-none">
            <div class="modal-content border-0 shadow-lg">
                <form method="POST" action="{{ route('supplier.create') }}" class="needs-validation" novalidate id="addSupplierForm">
                    @csrf
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold" id="supplierModalLabel">
                            <i class="mdi mdi-account-plus me-2"></i> Add Supplier
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body py-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Type <span class="text-danger">*</span></label>
                                @php
                                    $supplierTypes = ['Supplier','Forwarders', 'Photographer'];
                                @endphp
                                <select name="type" class="form-select" required>
                                    <option value="">Select Type</option>
                                    @foreach($supplierTypes as $type)
                                        <option value="{{ $type }}">{{ $type }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                                <select name="category_id[]" class="form-select select2" data-placeholder="Select Category" multiple required style="min-height: 42px;">
                                    @foreach($categories ?? [] as $category)
                                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" required placeholder="Supplier Name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Company</label>
                                <input type="text" name="company" class="form-control" placeholder="Company Name">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Parents</label>
                                <input type="text" name="parent" class="form-control" placeholder="Use commas to separate multiple Parents (e.g., TV-BOX, CAMERA)">
                                <small class="text-muted">Separate multiple parents with commas</small>
                            </div>
                            <div class="col-md-6">
                                <div class="row">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Country Code</label>
                                        <input type="text" name="country_code" class="form-control" placeholder="+86">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label fw-semibold">Phone</label>
                                        <input type="text" name="phone" class="form-control" placeholder="Phone Number">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">City</label>
                                <input type="text" name="city" class="form-control" placeholder="City">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Zone</label>
                                <select name="zone" class="form-select">
                                    <option value="">Select Zone</option>
                                    <option value="GHZ">GHZ</option>
                                    <option value="Ningbo">Ningbo</option>
                                    <option value="Tianjin">Tianjin</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Approved</label>
                                <div class="d-flex align-items-center gap-2 approval-form-dots flex-wrap">
                                    <label class="mb-0 cursor-pointer small text-muted border rounded px-2 py-1" title="Not set">
                                        <input type="radio" name="approval_status" value="" class="d-none" checked> None
                                    </label>
                                    <label class="mb-0 cursor-pointer d-inline-flex align-items-center" title="disqualified">
                                        <input type="radio" name="approval_status" value="red" class="d-none">
                                        <span class="d-inline-block supplier-approval-dot supplier-approval-dot--red border-0" title="disqualified"></span>
                                    </label>
                                    <label class="mb-0 cursor-pointer d-inline-flex align-items-center" title="Qualified">
                                        <input type="radio" name="approval_status" value="green" class="d-none">
                                        <span class="d-inline-block supplier-approval-dot supplier-approval-dot--green border-0" title="Qualified"></span>
                                    </label>
                                    <label class="mb-0 cursor-pointer d-inline-flex align-items-center" title="Explore">
                                        <input type="radio" name="approval_status" value="yellow" class="d-none">
                                        <span class="d-inline-block supplier-approval-dot supplier-approval-dot--yellow border-0" title="Explore"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control" placeholder="Email Address" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">WhatsApp</label>
                                <input type="text" name="whatsapp" class="form-control" placeholder="WhatsApp Number (e.g. +8613924469339)">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">WeChat</label>
                                <input type="text" name="wechat" class="form-control" placeholder="WeChat ID (e.g. +8613924469339)">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Alibaba</label>
                                <input type="text" name="alibaba" class="form-control" placeholder="Alibaba Profile">
                            </div>
                            <div class="col-md-12">
                                <div class="row">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Website URL</label>
                                        <input type="text" name="website" class="form-control" placeholder="enter website URL">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Others</label>
                                        <input type="text" name="others" class="form-control" placeholder="Other Details">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Address</label>
                                        <input type="text" name="address" class="form-control" placeholder="Full Address">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Bank Details</label>
                                <textarea name="bank_details" class="form-control" rows="2" placeholder="Bank Details"></textarea>
                            </div>
                        </div>
                        <div class="d-flex justify-content-end mt-3">
                            <button type="submit" class="btn btn-primary" id="addSupplierSubmitBtn">
                                <i class="mdi mdi-content-save"></i> Save Supplier
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Bulk Action modal: opened from the Action column.
         Targets = the row whose Action button was clicked, plus any
         checkbox-selected rows. Only fields with a non-empty value are
         applied; leave any field blank to skip it. --}}
    <div class="modal fade" id="toaActionModal" tabindex="-1" aria-labelledby="toaActionModalLabel" aria-hidden="true">
        <div class="modal-dialog toa-modal-right modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold d-flex align-items-center m-0" id="toaActionModalLabel">
                        <i class="mdi mdi-pencil-box-multiple-outline me-2"></i>
                        Bulk Edit
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border d-flex align-items-center mb-3 py-2 px-3" role="status">
                        <i class="mdi mdi-information-outline text-primary me-2"></i>
                        <div class="small">
                            Editing <strong id="toa-action-target-count">0</strong> row(s):
                            <span class="text-muted" id="toa-action-target-skus"></span>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Only fields you fill in below will be applied. Leave a field blank to keep its current value.</p>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">MOQ</label>
                            <input type="number" id="toa-action-moq" class="form-control form-control-sm" min="0" max="99999" step="1" placeholder="— Keep current —">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">DOA</label>
                            <input type="date" id="toa-action-doa" class="form-control form-control-sm" placeholder="— Keep current —">
                            <div class="form-text small" id="toa-action-doa-note" style="display:none;">Only president@5core.com can change DOA.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Supplier</label>
                            <select id="toa-action-supplier" class="form-select form-select-sm toa-action-select2" data-placeholder="— Keep current —">
                                <option value="">— Keep current —</option>
                                @foreach($allSuppliers ?? [] as $s)
                                    <option value="{{ $s }}">{{ $s }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between">
                                <label class="form-label fw-semibold mb-1">Category</label>
                                <button type="button" id="toa-add-category-toggle" class="btn btn-link btn-sm p-0 mb-1 text-decoration-none fw-semibold">
                                    <i class="mdi mdi-plus"></i> Add category
                                </button>
                            </div>
                            <select id="toa-action-category" class="form-select form-select-sm toa-action-select2" data-placeholder="— Keep current —">
                                <option value="">— Keep current —</option>
                                @foreach($allCategories ?? [] as $catName)
                                    <option value="{{ $catName }}">{{ $catName }}</option>
                                @endforeach
                            </select>
                            <div id="toa-add-category-box" class="input-group input-group-sm mt-2" style="display:none;">
                                <input type="text" id="toa-add-category-name" class="form-control" maxlength="255" placeholder="New category name" autocomplete="off">
                                <button type="button" id="toa-add-category-save" class="btn btn-primary">Add</button>
                                <button type="button" id="toa-add-category-cancel" class="btn btn-outline-secondary">Cancel</button>
                            </div>
                            <div id="toa-add-category-msg" class="small mt-1" style="display:none;"></div>
                            <div class="form-text small">Type to search categories. Applies only to the selected row(s).</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Executive</label>
                            <select id="toa-action-executive" class="form-select form-select-sm toa-action-select2" data-placeholder="— Keep current —">
                                <option value="">— Keep current —</option>
                                <option value="__unassigned__">— Unassigned —</option>
                                @foreach (($execUsers ?? []) as $execName)
                                    <option value="{{ $execName }}">{{ $execName }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">NRP</label>
                            <select id="toa-action-nrp" class="form-select form-select-sm">
                                <option value="">— Keep current —</option>
                                <option value="REQ">REQ</option>
                                <option value="NR">2BDC</option>
                                <option value="LATER">LATER</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Stage</label>
                            <select id="toa-action-stage" class="form-select form-select-sm">
                                <option value="">— Keep current —</option>
                                <option value="mip">MIP</option>
                                <option value="r2s">R2S</option>
                                <option value="transit">Transit</option>
                                <option value="all_good">😊 All Good</option>
                                <option value="to_order_analysis">Order</option>
                            </select>
                            <div class="form-text small">Stage rows must have MOQ &gt; 0; rows without MOQ will be skipped.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">C link</label>
                            <input type="text" id="toa-action-clink" class="form-control form-control-sm" maxlength="500" placeholder="— Keep current —">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Sourcing link</label>
                            <input type="url" id="toa-action-sourcing" class="form-control form-control-sm" maxlength="1000" placeholder="— Keep current —">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Reviews (improvement note)</label>
                            <textarea id="toa-action-reviews" class="form-control form-control-sm" rows="2" maxlength="2000" placeholder="— Keep current —"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-danger me-auto" id="toa-action-delete-btn" title="Delete the selected row(s)">
                        <i class="mdi mdi-delete-outline me-1"></i> Delete
                    </button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="toa-action-apply-btn">
                        <i class="mdi mdi-check-bold me-1"></i> Apply
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Pre-Order Checklist (CL) modal --}}
    <div class="modal fade" id="toaPreOrderClModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="mdi mdi-magnify me-2"></i> Pre-Order Checklist <span id="toa-cl-modal-title" class="ms-2 fw-normal small"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p id="toa-cl-modal-subtitle" class="text-muted small mb-3">Checklist before ORDER: QC, packing, printing, compliance, profitability, and instructions.</p>
                    <div id="toa-cl-items-list" class="mb-3"></div>
                    <div class="d-flex gap-2 mb-3">
                        <input type="text" id="toa-cl-new-item" class="form-control form-control-sm" placeholder="Add checklist point…" maxlength="500">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="toa-cl-add-item-btn"><i class="fas fa-plus"></i> Add</button>
                    </div>
                    <div id="toa-cl-escalate-wrap" class="mb-2">
                        <label class="form-label small fw-semibold" for="toa-cl-escalation-note">Escalation note (required when escalating)</label>
                        <textarea id="toa-cl-escalation-note" class="form-control form-control-sm" rows="2" placeholder="Which points failed?"></textarea>
                    </div>
                    <div id="toa-cl-status" class="small"></div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-danger" id="toa-cl-escalate-btn"><i class="fas fa-bell me-1"></i> Escalate</button>
                        <button type="button" class="btn btn-success" id="toa-cl-clear-btn"><i class="fas fa-check me-1"></i> Clear to load</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Days history graph (same format as Forecast Available % history) --}}
    <div class="modal fade p-0" id="toaDaysChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow: hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size: 13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="toaDaysChartTitle">Order — Days (Rolling 30 Days)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="toaDaysChartRange" class="form-select form-select-sm bg-white" style="width: 110px; height: 26px; font-size: 11px; padding: 1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="31">31 Days</option>
                            <option value="32">32 Days</option>
                            <option value="35">35 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size: 10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="toaDaysChartContainer" style="height: 20vh; display: flex; align-items: stretch;">
                        <div style="flex: 1; min-width: 0; position: relative;">
                            <canvas id="toaDaysChart"></canvas>
                        </div>
                        <div id="toaDaysRefPanel" style="width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0;">
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #dc3545; margin-bottom: 1px;">Highest</div>
                                <div id="toaDaysHighest" style="font-size: 13px; font-weight: 700; color: #dc3545;">-</div>
                            </div>
                            <div style="text-align: center; border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #6c757d; margin-bottom: 1px;">Median</div>
                                <div id="toaDaysMedian" style="font-size: 13px; font-weight: 700; color: #6c757d;">-</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #198754; margin-bottom: 1px;">Lowest</div>
                                <div id="toaDaysLowest" style="font-size: 13px; font-weight: 700; color: #198754;">-</div>
                            </div>
                        </div>
                    </div>
                    <div id="toaDaysChartLoading" class="text-center py-3" style="display: none;">
                        <div class="spinner-border spinner-border-sm text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data...</p>
                    </div>
                    <div id="toaDaysChartNoData" class="text-center py-3" style="display: none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">Daily Days history is not available yet.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection
@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/exec-typeahead.js') }}"></script>
    <script src="{{ asset('js/exec-colors.js') }}"></script>
    <script>
        // Add Supplier modal (duplicated from supplier list page) — Select2 + AJAX save
        $(function () {
            const $modal = $('#addSupplierModal');
            if (!$modal.length) return;

            function initCategorySelect2() {
                const $sel = $modal.find('select[name="category_id[]"]');
                if ($sel.length && !$sel.hasClass('select2-hidden-accessible')) {
                    $sel.select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        placeholder: $sel.data('placeholder') || 'Select Category',
                        dropdownParent: $modal,
                        allowClear: false
                    });
                }
            }

            $modal.on('shown.bs.modal', function () {
                setTimeout(initCategorySelect2, 100);
            });

            $modal.on('hidden.bs.modal', function () {
                const $sel = $modal.find('select[name="category_id[]"]');
                if ($sel.hasClass('select2-hidden-accessible')) {
                    $sel.select2('destroy');
                }
                $modal.find('form')[0].reset();
                $sel.val(null).trigger('change');
            });

            $('#addSupplierForm').on('submit', function (e) {
                e.preventDefault();
                const form = this;
                const $btn = $('#addSupplierSubmitBtn');

                const fd = new FormData(form);
                const cats = fd.getAll('category_id[]').filter(v => v != null && v !== '');
                if (cats.length === 0) {
                    alert('Please select at least one category.');
                    return;
                }
                if (!fd.get('type')) { alert('Please select a type.'); return; }
                if (!String(fd.get('name') || '').trim()) { alert('Please enter supplier name.'); return; }
                if (!String(fd.get('email') || '').trim()) { alert('Please enter the email address.'); return; }

                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin me-1"></i> Saving...');

                $.ajax({
                    url: form.action,
                    method: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .done(function (res) {
                    if (res && res.success) {
                        const newName = res.supplier && res.supplier.name ? res.supplier.name : '';
                        // Make the new supplier available in the supplier filter immediately
                        if (newName) {
                            const el = document.getElementById('supplier-filter');
                            if (el && !Array.from(el.options).some(o => o.value === newName)) {
                                el.add(new Option(newName, newName));
                            }
                        }
                        const modalInst = bootstrap.Modal.getInstance($modal[0]) || new bootstrap.Modal($modal[0]);
                        modalInst.hide();
                    } else {
                        alert((res && res.message) ? res.message : 'Something went wrong while saving.');
                    }
                })
                .fail(function (xhr) {
                    let msg = 'Error saving supplier.';
                    if (xhr.responseJSON) {
                        if (xhr.responseJSON.errors) {
                            msg = Object.values(xhr.responseJSON.errors).flat().join('\n');
                        } else if (xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        }
                    }
                    alert(msg);
                })
                .always(function () {
                    $btn.prop('disabled', false).html(orig);
                });
            });
        });
    </script>
    <script>
        @include('partials.qc-issue-column')
    </script>
    <script>
        @include('partials.lmp-ignore', ['lmpIgnorePart' => 'script'])
        document.addEventListener("DOMContentLoaded", function() {
            document.body.style.zoom = "80%";
            // Browsers may report body.style.zoom as "80%" or "0.8" — normalise to a factor (0.8).
            // (parseFloat("80%") is 80, which made the Bulk Edit panel / backdrop collapse to ~1% size.)
            function toaBodyZoom() {
                const raw = String(document.body.style.zoom || '').trim();
                let z = parseFloat(raw);
                if (!isFinite(z) || z <= 0) return 1;
                if (raw.indexOf('%') !== -1 || z > 5) z = z / 100;
                return z;
            }

            document.documentElement.setAttribute("data-sidenav-size", "condensed");

            // Move modals to body so fixed positioning + backdrop cover the full viewport.
            (function initToaModalBackdropFix() {
                const modalIds = [
                    'toaActionModal', 'toaPreOrderClModal', 'reviewModal', 'monthModal',
                    'toaLmpModal', 'toaMoqModal', 'toaDataModal', 'supplierCategoryModal',
                    'pkgModal', 'toaIssueModal', 'qcIssueModal', 'addSupplierModal'
                ];

                function fixBackdrop() {
                    const zoom = toaBodyZoom();
                    const inv = zoom > 0 ? (1 / zoom) : 1;
                    document.querySelectorAll('.modal-backdrop').forEach(function (bd) {
                        bd.style.position = 'fixed';
                        bd.style.top = '0';
                        bd.style.left = '0';
                        bd.style.width = inv === 1 ? '100vw' : (inv * 100) + 'vw';
                        bd.style.height = inv === 1 ? '100vh' : (inv * 100) + 'vh';
                        bd.style.zIndex = '1040';
                    });
                }

                function cleanupBackdrop() {
                    if (!document.querySelector('.modal.show')) {
                        document.querySelectorAll('.modal-backdrop').forEach(function (el) {
                            el.remove();
                        });
                        document.body.classList.remove('modal-open');
                        document.body.style.removeProperty('overflow');
                        document.body.style.removeProperty('padding-right');
                    }
                }

                modalIds.forEach(function (id) {
                    const el = document.getElementById(id);
                    if (!el) return;
                    if (el.parentElement !== document.body) {
                        document.body.appendChild(el);
                    }
                    if (id === 'toaActionModal' || id === 'pkgModal') {
                        const z = toaBodyZoom();
                        el.style.setProperty('--toa-inv-zoom', z > 0 ? String(1 / z) : '1');
                    }
                    el.addEventListener('shown.bs.modal', fixBackdrop);
                    el.addEventListener('hidden.bs.modal', cleanupBackdrop);
                });
            })();

            const globalPreview = Object.assign(document.createElement("div"), {
                id: "image-hover-preview",
            });

            Object.assign(globalPreview.style, {
                position: "fixed",
                left: "50%",
                top: "50%",
                transform: "translate(-50%, -50%)",
                pointerEvents: "none",
                zIndex: 9999,
                border: "1px solid #ccc",
                background: "#fff",
                padding: "4px",
                boxShadow: "0 2px 8px rgba(0,0,0,0.2)",
                display: "none",
            });
            // NOTE: this page-local preview box is intentionally NOT attached to the DOM any more.
            // The shared hover script (js/image-hover-preview.js) is now the ONLY thing that shows the
            // enlarged thumbnail (always centred), so the image can never open twice.

            let hideTimeout;
            let uniqueSuppliers = [];
            let allSuppliers = @json($allSuppliers ?? []);
            const currentUserEmail = @json(strtolower((string) (auth()->user()->email ?? '')));
            const canEditDoa = currentUserEmail === 'president@5core.com';

            function escapeHtmlAttr(s) {
                return String(s ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/"/g, '&quot;')
                    .replace(/</g, '&lt;');
            }

            function escapeHtml(s) {
                return String(s ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');
            }

            const TOA_SUPPLIER_PALETTE = [
                { bg: '#dbeafe', text: '#1e3a8a' },
                { bg: '#dcfce7', text: '#14532d' },
                { bg: '#fce7f3', text: '#831843' },
                { bg: '#e0e7ff', text: '#3730a3' },
                { bg: '#ffedd5', text: '#9a3412' },
                { bg: '#ccfbf1', text: '#115e59' },
                { bg: '#f3e8ff', text: '#581c87' },
                { bg: '#fee2e2', text: '#991b1b' },
                { bg: '#fef3c7', text: '#92400e' },
                { bg: '#cffafe', text: '#155e75' },
            ];

            function toaSupplierColors(name) {
                const key = String(name || '').trim().toUpperCase();
                if (!key) return null;
                if (key === 'FIND') return { bg: '#ffc107', text: '#111827' };
                let hash = 0;
                for (let i = 0; i < key.length; i++) {
                    hash = ((hash << 5) - hash) + key.charCodeAt(i);
                    hash |= 0;
                }
                return TOA_SUPPLIER_PALETTE[Math.abs(hash) % TOA_SUPPLIER_PALETTE.length];
            }

            function toaSupplierFirstName(name) {
                const v = String(name || '').trim();
                if (!v) return '';
                return toNameCase(v.split(/\s+/).filter(Boolean)[0] || v);
            }

            function formatToaSupplierCell(name) {
                const v = String(name || '').trim();
                if (!v) return '<span class="text-muted">—</span>';
                const display = toaSupplierFirstName(v);
                const colors = toaSupplierColors(v);
                if (!colors) {
                    return `<span class="toa-readonly-cell-text" title="${escapeHtmlAttr(toNameCase(v))}">${escapeHtml(display)}</span>`;
                }
                return `<span class="toa-supplier-badge" style="background:${colors.bg};color:${colors.text};" title="${escapeHtmlAttr(toNameCase(v))}">${escapeHtml(display)}</span>`;
            }

            const TOA_DATA_FIELD_META = {
                barcode: { title: "Barcode", editable: true, multiline: false, maxLength: 255, productMaster: true },
                instructions_item_pkg: { title: "Item Pkg.", editable: true, multiline: true },
                ctn_instructions: { title: "Instr Carton", editable: true, multiline: false, maxLength: 100 },
                packing_instructions: { title: "Design Instr.", editable: false, multiline: true, maxLength: 0 },
                instructions_carton_design: { title: "Design Instr Carton", editable: true, multiline: true, maxLength: 2000 },
                packing_cdr_path: { title: "CDR", editable: false, isFilePath: true },
                issues: { title: "Issues", editable: false, multiline: true, maxLength: 0, qcSource: true },
            };

            let activeToaDataRow = null;
            let activeToaDataField = null;
            let activeMoqRow = null;
            let activePkgTabulatorRow = null;

            function renderDesignDataDot(rawValue, meta) {
                meta = meta || {};
                const v = (rawValue || "").trim();
                const hasData = v.length > 0;
                const dotColor = hasData ? "#22c55e" : "#dc3545";
                const tip = hasData
                    ? escapeHtmlAttr(meta.tip != null ? meta.tip : v)
                    : "Data required";
                const field = escapeHtmlAttr(meta.field || "");
                const sku = escapeHtmlAttr(meta.sku || "");
                const parent = escapeHtmlAttr(meta.parent || "");
                const pid = meta.pid ? String(meta.pid) : "";
                const editable = meta.editable === false ? "0" : "1";
                const tipHtml = escapeHtmlAttr(tip);
                const wrapClass = hasData && tip.length > 36 ? " purchase-hover-tip-badge--wrap" : "";
                return `<div class="toa-data-dot-wrap d-flex justify-content-center align-items-center w-100">
                    <button type="button" class="toa-data-dot-btn btn btn-link p-0 border-0"
                        data-field="${field}" data-sku="${sku}" data-parent="${parent}" data-pid="${pid}" data-editable="${editable}"
                        aria-label="${tipHtml}">
                        <span class="toa-status-dot" style="background-color:${dotColor};"></span>
                        <span class="purchase-hover-tip-badge${wrapClass}">${tipHtml}</span>
                    </button>
                </div>`;
            }

            const TOA_PKG_CHECK_FIELDS = [
                'barcode',
                'instructions_item_pkg',
                'ctn_instructions',
                'packing_instructions',
                'instructions_carton_design',
                'packing_cdr_path',
            ];

            function toaFieldHasValue(row, fieldKey) {
                const v = row[fieldKey];
                if (v === null || v === undefined) return false;
                if (typeof v === 'number') return Number.isFinite(v) && v !== 0;
                return String(v).trim() !== '';
            }

            /** PKG icon: red if any packaging/design/CDR field is empty; blue when all filled. */
            function toaPkgDataMissing(row) {
                if (!row || row.is_parent) return false;
                return TOA_PKG_CHECK_FIELDS.some(function (f) { return !toaFieldHasValue(row, f); });
            }

            /** QC icon: red if Issues / Amz / LMP / Review data is missing; blue when present. */
            function toaQcDataMissing(row) {
                if (!row || row.is_parent) return false;
                const issuesMissing = !toaFieldHasValue(row, 'issues');
                const amzMissing = !toaFieldHasValue(row, 'rating');
                const lmpMissing = !toaFieldHasValue(row, 'lmp_price')
                    && !(parseInt(row.lmp_entries_total, 10) > 0);
                const reviewMissing = !row.has_review
                    && !toaFieldHasValue(row, 'Reviews')
                    && !toaFieldHasValue(row, 'positive_review')
                    && !toaFieldHasValue(row, 'negative_review')
                    && !toaFieldHasValue(row, 'improvement');
                return issuesMissing || amzMissing || lmpMissing || reviewMissing;
            }

            function toaSearchIconHtml(missing, title, btnClass) {
                const color = missing ? '#dc3545' : '#2563eb';
                const tip = missing
                    ? (title + ' — data missing')
                    : title;
                const cls = 'btn btn-sm btn-link p-0' + (btnClass ? (' ' + btnClass) : '');
                return `<button type="button" class="${cls}" title="${escapeHtmlAttr(tip)}">
                    <i class="fas fa-search" style="font-size:16px;color:${color};"></i>
                </button>`;
            }

            function renderToaDataDotCell(cell, fieldKey, opts) {
                opts = opts || {};
                const row = cell.getRow().getData();
                if (row.is_parent) {
                    return '<span class="text-muted small">—</span>';
                }
                if (opts.requireProductId && !row.product_master_id) {
                    return renderDesignDataDot("", { field: fieldKey, sku: row.SKU, parent: row.Parent, editable: false });
                }
                const meta = TOA_DATA_FIELD_META[fieldKey] || {};
                let tipOverride = null;
                if (meta.isFilePath) {
                    const raw = String(cell.getValue() ?? "").trim();
                    tipOverride = raw ? (raw.split(/[/\\]/).pop() || raw) : null;
                }
                if (fieldKey === "issues") {
                    const raw = String(cell.getValue() ?? "").trim();
                    if (raw) {
                        const firstLine = raw.split("\n")[0];
                        tipOverride = firstLine.length > 160 ? firstLine.slice(0, 157) + "..." : firstLine;
                    }
                }
                return renderDesignDataDot(cell.getValue(), {
                    field: fieldKey,
                    sku: row.SKU,
                    parent: row.Parent,
                    pid: row.product_master_id,
                    editable: meta.editable !== false,
                    tip: tipOverride,
                });
            }

            function toaFileUrl(raw) {
                const path = String(raw || "").trim();
                if (!path) return "";
                return /^https?:\/\//i.test(path) ? path : ("/" + path.replace(/^\//, ""));
            }

            // Open Packaging Details modal — editable fields as inputs; barcode included.
            function openPkgModal(rowData, tabulatorRow) {
                const body = document.getElementById("pkgModalBody");
                const skuEl = document.getElementById("pkgModalSku");
                const statusEl = document.getElementById("pkgModalStatus");
                const saveBtn = document.getElementById("pkgModalSaveBtn");
                skuEl.textContent = rowData.SKU ? `( ${rowData.SKU} )` : "";
                if (statusEl) statusEl.textContent = "";
                if (saveBtn) saveBtn.disabled = false;
                activePkgTabulatorRow = tabulatorRow || null;

                // Issues is shown in the QC half; order so short fields pair up two-per-row (fits the screen height).
                const pkgOrder = ['barcode', 'instructions_item_pkg', 'ctn_instructions', 'packing_cdr_path', 'packing_instructions', 'instructions_carton_design'];
                const pkgKeys = pkgOrder.filter(function (k) { return TOA_DATA_FIELD_META[k]; })
                    .concat(Object.keys(TOA_DATA_FIELD_META).filter(function (k) { return k !== 'issues' && pkgOrder.indexOf(k) === -1; }));
                const identSku = String(rowData.SKU || '').trim();
                const identImg = String(rowData.Image || '').trim();
                const identHtml = `<div class="pq-field pq-ident">
                    ${identImg
                        ? `<img src="${escapeHtmlAttr(identImg)}" alt="" class="pq-ident-img" loading="lazy" onerror="this.style.display='none'">`
                        : '<span class="pq-ident-img pq-ident-none"><i class="fas fa-image"></i></span>'}
                    <div class="pq-ident-meta">
                        <span class="pq-tile-label mb-0">Product SKU</span>
                        <span class="pq-ident-sku">${escapeHtml(identSku)}</span>
                    </div>
                    <button type="button" class="pq-copy-btn" data-pq-copy="${escapeHtmlAttr(identSku)}" title="Copy SKU" aria-label="Copy SKU"><i class="mdi mdi-content-copy"></i></button>
                </div>`;
                const fieldHtmlList = pkgKeys.map(function(fieldKey) {
                    const meta = TOA_DATA_FIELD_META[fieldKey] || { title: fieldKey };
                    const raw = String(rowData[fieldKey] ?? "").trim();
                    const title = escapeHtmlAttr(meta.title || fieldKey);
                    let valueHtml;

                    if (meta.editable) {
                        if (meta.multiline) {
                            valueHtml = `<textarea class="form-control pkg-modal-input" data-field="${escapeHtmlAttr(fieldKey)}"
                                rows="2" maxlength="${meta.maxLength || 2000}"
                                placeholder="Enter ${title}…">${escapeHtml(raw)}</textarea>`;
                        } else {
                            valueHtml = `<input type="text" class="form-control pkg-modal-input" data-field="${escapeHtmlAttr(fieldKey)}"
                                maxlength="${meta.maxLength || 255}" value="${escapeHtmlAttr(raw)}"
                                placeholder="Enter ${title}…">`;
                        }
                    } else if (!raw) {
                        valueHtml = '<div class="pq-ro"><span class="text-danger fst-italic">No data</span></div>';
                    } else if (meta.isFilePath) {
                        const url = toaFileUrl(raw);
                        const name = raw.split(/[/\\]/).pop() || raw;
                        valueHtml = `<div class="pq-ro"><a href="${escapeHtmlAttr(url)}" target="_blank" rel="noopener noreferrer"><i class="fas fa-file-arrow-down me-1"></i>${escapeHtmlAttr(name)}</a></div>`;
                    } else {
                        valueHtml = `<div class="pq-ro">${escapeHtml(raw)}</div>`;
                    }

                    // Barcode: show the Masters-page barcode image (stored image, else rendered from the code).
                    if (fieldKey === 'barcode') {
                        const imgUrl = String(rowData.barcode_image || '').trim();
                        const code = raw;
                        let src = imgUrl;
                        if (!src && code) {
                            src = 'https://bwipjs-api.metafloor.com/?bcid=code128&text=' + encodeURIComponent(code)
                                + '&scale=2&height=10&includetext&backgroundcolor=ffffff';
                        }
                        const preview = src
                            ? `<div class="pq-barcode-preview"><img src="${escapeHtmlAttr(src)}" alt="Barcode" loading="lazy"
                                onerror="this.closest('.pq-barcode-preview').innerHTML='<span class=&quot;text-muted small&quot;>Barcode image unavailable</span>'"></div>`
                            : '<div class="pq-barcode-preview"><span class="text-muted small fst-italic">No barcode image on Masters page</span></div>';
                        valueHtml = `<div class="pq-barcode-row">${preview}<div class="pq-input-copy">${valueHtml}
                            <button type="button" class="pq-copy-btn" data-pq-copy-input title="Copy barcode" aria-label="Copy barcode"><i class="mdi mdi-content-copy"></i></button></div></div>`;
                    }

                    // Item Pkg.: text + "Itm pkg Cover" image, both from the Dim Wt Master (item masters) page.
                    if (fieldKey === 'instructions_item_pkg') {
                        const cover = String(rowData.item_pkg_cover || '').trim();
                        // Item Masters stores either an image path/URL or free text in this field.
                        const coverIsImage = /^https?:\/\//i.test(cover) || /\.(png|jpe?g|gif|webp|svg|bmp|avif)(\?.*)?$/i.test(cover);
                        const coverHtml = (cover && !coverIsImage)
                            ? `<span class="small fw-semibold" style="color:var(--pq-ink);">${escapeHtml(cover.replace(/^\//, ''))}</span>`
                            : cover
                            ? `<a href="${escapeHtmlAttr(cover)}" target="_blank" rel="noopener noreferrer" class="pq-cover-link" title="Open Itm pkg Cover">
                                    <img src="${escapeHtmlAttr(cover)}" alt="Itm pkg Cover" loading="lazy"
                                        onerror="this.closest('.pq-cover-link').outerHTML='<span class=&quot;text-muted small&quot;>Cover image unavailable</span>'">
                               </a>`
                            : '<span class="text-muted small fst-italic">No Itm pkg Cover on Item Masters page</span>';
                        valueHtml += `<div class="pq-cover-box"><span class="pq-cover-label">Itm pkg Cover</span>${coverHtml}</div>`;

                        // Item pkg size + Outer CTN size in inches and cm (Dim & Wt Master fields) - editable.
                        // Item L/W/H are stored in inches (+ cm); CTN L/W/H are stored in cm (inches derived).
                        const dimsDisabled = /PARENT/i.test(identSku) ? ' disabled' : '';
                        const fmtDim = function (n) { return isFinite(n) ? String(+n.toFixed(2)) : ''; };
                        const dimStored = function (grp, unit, k) {
                            if (grp === 'item') return String(rowData['item_' + k + (unit === 'cm' ? '_cm' : '')] ?? '').trim();
                            const cm = parseFloat(rowData['ctn_' + k]);
                            if (!isFinite(cm)) return '';
                            return unit === 'cm' ? fmtDim(cm) : fmtDim(cm / 2.54);
                        };
                        const dimInput = function (grp, unit, k) {
                            const v = dimStored(grp, unit, k);
                            return `<div class="pq-dim-cell"><span class="pq-dim-k">${k.toUpperCase()}</span>
                                <input type="number" min="0" step="0.01" inputmode="decimal" class="form-control pq-dim-input"
                                    data-grp="${grp}" data-dim="${k}" data-unit="${unit}" data-initial="${escapeHtmlAttr(v)}" value="${escapeHtmlAttr(v)}"${dimsDisabled}></div>`;
                        };
                        const dimRow = function (grp, unit, label) {
                            return `<div class="pq-dim-row"><span class="pq-dim-unit">${label}</span>
                                ${dimInput(grp, unit, 'l')}${dimInput(grp, unit, 'w')}${dimInput(grp, unit, 'h')}
                                <button type="button" class="pq-copy-btn" data-pq-copy-dims="${grp}:${unit}" title="Copy size in ${label}" aria-label="Copy size in ${label}"><i class="mdi mdi-content-copy"></i></button></div>`;
                        };
                        valueHtml += `<div class="pq-dims"><span class="pq-cover-label">Item pkg size</span>
                            ${dimRow('item', 'in', 'IN')}${dimRow('item', 'cm', 'CM')}</div>`;

                        const ctnQty = String(rowData.ctn_qty ?? '').trim();
                        const ctnCbm = (function () {
                            const l = parseFloat(rowData.ctn_l), w = parseFloat(rowData.ctn_w), h = parseFloat(rowData.ctn_h);
                            return (l > 0 && w > 0 && h > 0) ? String(+((l * w * h) / 1000000).toFixed(4)) : '';
                        })();
                        valueHtml += `<div class="pq-dims pq-dims-ctn"><span class="pq-cover-label">Outer CTN size</span>
                            ${dimRow('ctn', 'in', 'IN')}${dimRow('ctn', 'cm', 'CM')}
                            <div class="pq-dim-row">
                                <span class="pq-dim-unit">QTY</span>
                                <div class="pq-dim-cell"><input type="text" maxlength="100" class="form-control pq-dim-input pq-ctn-qty" data-initial="${escapeHtmlAttr(ctnQty)}" value="${escapeHtmlAttr(ctnQty)}" placeholder="pcs per carton"${dimsDisabled}></div>
                                <span class="pq-dim-unit">CBM</span>
                                <div class="pq-dim-cell"><input type="text" class="form-control pq-ctn-cbm" value="${escapeHtmlAttr(ctnCbm)}" readonly tabindex="-1" title="L x W x H (cm) / 1,000,000"></div>
                                <button type="button" class="pq-copy-btn" data-pq-copy="${escapeHtmlAttr(ctnQty)}" data-pq-copy-ctnqty title="Copy CTN QTY" aria-label="Copy CTN QTY"><i class="mdi mdi-content-copy"></i></button>
                            </div></div>`;

                        // Same "save also to Siblings" option as the Dim & Wt Master edit form.
                        const sibOn = String(rowData.save_also_to_siblings ?? '') === '1' || rowData.save_also_to_siblings === true;
                        valueHtml += `<div class="form-check pq-siblings" title="Same as Dim & Wt Master: checked keeps this SKU in its Link SKU group with matching siblings; unchecked + save on the size removes the group. Weight and dimensions are never copied onto another SKU.">
                            <input class="form-check-input" type="checkbox" id="pqSaveSiblings" autocomplete="off" data-initial="${sibOn ? '1' : '0'}"${sibOn ? ' checked' : ''}${dimsDisabled}>
                            <label class="form-check-label" for="pqSaveSiblings">save also to Siblings</label>
                        </div>`;
                    }

                    const fullWidth = fieldKey === 'instructions_item_pkg';
                    return `<div class="pkg-modal-item pq-field${fullWidth ? ' pq-full' : ''}${fieldKey === 'barcode' ? ' pq-barcode-field' : ''}">
                        <label>${title}</label>
                        ${valueHtml}
                    </div>`;
                });
                // d-flex row: Product SKU card and Barcode side by side (wraps on narrow widths).
                const barcodeIdx = pkgKeys.indexOf('barcode');
                const barcodeHtml = barcodeIdx >= 0 ? fieldHtmlList.splice(barcodeIdx, 1)[0] : '';
                const html = `<div class="pq-full pq-top-row">${identHtml}${barcodeHtml}</div>` + fieldHtmlList.join("");

                body.innerHTML = html;
                fillToaQcSections(rowData);
                bootstrap.Modal.getOrCreateInstance(document.getElementById("pkgModal")).show();
            }

            // =====================================================================
            // Issue reports (pen button under Review in the Packaging & QC panel)
            // =====================================================================
            const TOA_ISSUE_URLS = {
                list: @json(route('to.order.analysis.issue.reports')),
                save: @json(route('to.order.analysis.issue.reports.save')),
                del: function (id) { return @json(url('/to-order-analysis/issue-reports')) + '/' + id + '/delete'; },
            };
            const TOA_ISSUE_MAX_IMG = 10 * 1024 * 1024;
            const TOA_ISSUE_MAX_VID = 100 * 1024 * 1024;
            const toaIssueState = { sku: '', reports: [] };

            function toaIssueCsrf() {
                const m = document.querySelector('meta[name="csrf-token"]');
                return m ? m.content : '';
            }

            function toaIssueAbsUrl(u) {
                try { return new URL(u, window.location.origin).href; } catch (e) { return u; }
            }

            // Read-only summary of the saved issues, shown below the pen button.
            function toaIssueRenderSummary() {
                const box = document.getElementById('toaIssueSummary');
                if (!box) return;
                const copyBtn = function (text, title) {
                    return '<button type="button" class="pq-copy-btn" data-pq-copy="' + escapeHtmlAttr(text) + '" title="' + escapeHtmlAttr(title) + '" aria-label="' + escapeHtmlAttr(title) + '"><i class="mdi mdi-content-copy"></i></button>';
                };
                const sec = function (label, bodyHtml, copyText, copyTitle) {
                    return '<div class="pq-is-sec"><div class="pq-is-body"><div class="pq-is-lbl">' + label + '</div>' + bodyHtml + '</div>'
                        + copyBtn(copyText, copyTitle) + '</div>';
                };
                box.innerHTML = toaIssueState.reports.map(function (r, i) {
                    let h = '<div class="pq-is-card"><div class="pq-is-meta">Issue #' + (i + 1) + ' &middot; ' + escapeHtml(r.created_by || '')
                        + ' &middot; ' + escapeHtml(r.created_at || '')
                        + (r.updated_at && r.updated_at !== r.created_at ? ' &middot; edited by ' + escapeHtml(r.updated_by || '') + ' ' + escapeHtml(r.updated_at) : '') + '</div>';
                    h += sec('Issue', '<div class="pq-is-text">' + escapeHtml(r.issue_text || '') + '</div>', r.issue_text || '', 'Copy issue');
                    if (r.screenshot_url) {
                        const u = toaIssueAbsUrl(r.screenshot_url);
                        h += sec('Screenshot', '<a href="' + escapeHtmlAttr(u) + '" target="_blank" rel="noopener"><img src="' + escapeHtmlAttr(u) + '" alt="Screenshot"></a>', u, 'Copy screenshot link');
                    }
                    if (r.video_url) {
                        const u = toaIssueAbsUrl(r.video_url);
                        h += sec('Video', '<video src="' + escapeHtmlAttr(u) + '" controls preload="metadata"></video>', u, 'Copy video link');
                    }
                    if (r.corrective_action) {
                        h += sec('Corrective action', '<div class="pq-is-text">' + escapeHtml(r.corrective_action) + '</div>', r.corrective_action, 'Copy corrective action');
                    }
                    return h + '</div>';
                }).join('');
            }

            function toaIssueSetCount(n) {
                const el = document.getElementById('toaIssuePenCount');
                if (el) {
                    el.textContent = String(n);
                    el.classList.toggle('d-none', !(n > 0));
                }
                toaIssueRenderSummary();
            }

            async function toaIssueFetch(sku) {
                const r = await fetch(TOA_ISSUE_URLS.list + '?sku=' + encodeURIComponent(sku), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const j = await r.json();
                if (!r.ok || !j.success) throw new Error((j && j.message) || 'Failed to load issues');
                return j.data || [];
            }

            // Called when the Packaging & QC panel opens: remember the SKU and show how many issues exist.
            function toaIssueOnPanelOpen(sku) {
                toaIssueState.sku = sku;
                toaIssueState.reports = [];
                toaIssueSetCount(0);
                if (!sku) return;
                toaIssueFetch(sku).then(function (list) {
                    if (toaIssueState.sku !== sku) return;
                    toaIssueState.reports = list;
                    toaIssueSetCount(list.length);
                }).catch(function () {});
            }

            function toaIssueHistoryHtml(history) {
                if (!history || !history.length) return '<div class="text-muted fst-italic">No history yet.</div>';
                const verb = { created: 'Created', updated: 'Edited', deleted: 'Deleted' };
                return history.map(function (h) {
                    const changes = (h.changes || []).map(function (c) {
                        const o = c.old ? '<span class="toa-issue-hist-old">' + escapeHtml(c.old) + '</span>' : '<span class="text-muted">empty</span>';
                        const n = c.new ? '<span class="toa-issue-hist-new">' + escapeHtml(c.new) + '</span>' : '<span class="text-muted">removed</span>';
                        return '<div class="toa-issue-hist-change"><b>' + escapeHtml(c.label) + ':</b> ' + (h.action === 'created' ? '' : o + ' &rarr; ') + n + '</div>';
                    }).join('');
                    return '<div class="toa-issue-hist-row"><span class="toa-issue-hist-user">' + escapeHtml(h.user) + '</span> '
                        + (verb[h.action] || h.action).toLowerCase() + ' &middot; <span class="text-muted">' + escapeHtml(h.at) + '</span>' + changes + '</div>';
                }).join('');
            }

            function toaIssueCardHtml(r) {
                const isNew = !r || !r.id;
                r = r || {};
                const shot = r.screenshot_url
                    ? '<div class="toa-issue-media toa-issue-existing-shot"><a href="' + escapeHtmlAttr(r.screenshot_url) + '" target="_blank" rel="noopener"><img src="' + escapeHtmlAttr(r.screenshot_url) + '" alt="Screenshot"></a>'
                        + '<label class="small text-danger"><input type="checkbox" class="toa-issue-remove-shot"> remove</label></div>'
                    : '';
                const vid = r.video_url
                    ? '<div class="toa-issue-media toa-issue-existing-vid"><video src="' + escapeHtmlAttr(r.video_url) + '" controls preload="metadata"></video>'
                        + '<label class="small text-danger"><input type="checkbox" class="toa-issue-remove-vid"> remove</label></div>'
                    : '';
                const meta = isNew
                    ? '<span class="toa-issue-meta">New issue &mdash; will be recorded under your name.</span>'
                    : '<span class="toa-issue-meta">Added by <b>' + escapeHtml(r.created_by) + '</b> &middot; ' + escapeHtml(r.created_at)
                        + (r.updated_at && r.updated_at !== r.created_at ? ' &nbsp;|&nbsp; Last edit by <b>' + escapeHtml(r.updated_by) + '</b> &middot; ' + escapeHtml(r.updated_at) : '')
                        + '</span>';
                return '<div class="toa-issue-card' + (isNew ? ' is-new' : '') + '" data-id="' + (isNew ? '' : r.id) + '">'
                    + '<div class="mb-2">' + meta + '</div>'
                    + '<div class="toa-issue-grid">'
                    +   '<div class="toa-issue-full"><label class="toa-issue-lbl">Explain the issue *</label>'
                    +     '<textarea class="form-control toa-issue-text" rows="3" maxlength="5000" placeholder="What is the problem? (you can paste a screenshot here)">' + escapeHtml(r.issue_text || '') + '</textarea></div>'
                    +   '<div><label class="toa-issue-lbl">Screenshot</label>'
                    +     '<input type="file" class="form-control toa-issue-shot" accept="image/*">' + shot + '</div>'
                    +   '<div><label class="toa-issue-lbl">Video</label>'
                    +     '<input type="file" class="form-control toa-issue-vid" accept="video/*">' + vid + '</div>'
                    +   '<div class="toa-issue-full"><label class="toa-issue-lbl">Suggested corrective action</label>'
                    +     '<textarea class="form-control toa-issue-action" rows="2" maxlength="5000" placeholder="What should be done to fix it?">' + escapeHtml(r.corrective_action || '') + '</textarea></div>'
                    + '</div>'
                    + '<div class="toa-issue-actions">'
                    +   '<span class="toa-issue-status"></span>'
                    +   (isNew ? '' : '<button type="button" class="btn btn-sm btn-outline-secondary toa-issue-hist-btn"><i class="mdi mdi-history"></i> History (' + ((r.history || []).length) + ')</button>')
                    +   (isNew ? '<button type="button" class="btn btn-sm btn-outline-secondary toa-issue-discard">Discard</button>'
                           : '<button type="button" class="btn btn-sm btn-outline-danger toa-issue-delete"><i class="mdi mdi-delete-outline"></i> Delete</button>')
                    +   '<button type="button" class="btn btn-sm btn-warning fw-bold toa-issue-save"><i class="mdi mdi-content-save-outline"></i> Save</button>'
                    + '</div>'
                    + (isNew ? '' : '<div class="toa-issue-history d-none">' + toaIssueHistoryHtml(r.history) + '</div>')
                    + '</div>';
            }

            function toaIssueRender(addBlank) {
                const list = document.getElementById('toaIssueList');
                if (!list) return;
                let html = toaIssueState.reports.map(toaIssueCardHtml).join('');
                if (addBlank || !toaIssueState.reports.length) html += toaIssueCardHtml(null);
                list.innerHTML = html;
                toaIssueSetCount(toaIssueState.reports.length);
            }

            async function openToaIssueModal() {
                const sku = toaIssueState.sku;
                if (!sku) return;
                document.getElementById('toaIssueModalSku').textContent = '( ' + sku + ' )';
                const list = document.getElementById('toaIssueList');
                list.innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-warning"></i></div>';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('toaIssueModal')).show();
                try {
                    toaIssueState.reports = await toaIssueFetch(sku);
                    toaIssueRender(false);
                } catch (err) {
                    list.innerHTML = '<div class="text-danger">' + escapeHtml(err.message || 'Failed to load issues') + '</div>';
                }
            }

            async function toaIssueSaveCard(card) {
                const statusEl = card.querySelector('.toa-issue-status');
                const saveBtn = card.querySelector('.toa-issue-save');
                const say = function (html) { if (statusEl) statusEl.innerHTML = html; };
                const text = card.querySelector('.toa-issue-text').value.trim();
                if (!text) { say('<span class="text-danger">Please explain the issue.</span>'); return; }
                const shot = card.querySelector('.toa-issue-shot').files[0];
                const vid = card.querySelector('.toa-issue-vid').files[0];
                if (shot && shot.size > TOA_ISSUE_MAX_IMG) { say('<span class="text-danger">Screenshot is over 10 MB.</span>'); return; }
                if (vid && vid.size > TOA_ISSUE_MAX_VID) { say('<span class="text-danger">Video is over 100 MB.</span>'); return; }

                const fd = new FormData();
                fd.append('sku', toaIssueState.sku);
                if (card.dataset.id) fd.append('id', card.dataset.id);
                fd.append('issue_text', text);
                fd.append('corrective_action', card.querySelector('.toa-issue-action').value.trim());
                if (shot) fd.append('screenshot', shot);
                if (vid) fd.append('video', vid);
                const rs = card.querySelector('.toa-issue-remove-shot');
                const rv = card.querySelector('.toa-issue-remove-vid');
                if (rs && rs.checked) fd.append('remove_screenshot', '1');
                if (rv && rv.checked) fd.append('remove_video', '1');

                saveBtn.disabled = true;
                say('<span class="text-muted"><i class="fas fa-spinner fa-spin"></i> Saving' + (vid ? ' (uploading video…)' : '…') + '</span>');
                try {
                    const r = await fetch(TOA_ISSUE_URLS.save, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': toaIssueCsrf(), 'X-Requested-With': 'XMLHttpRequest' },
                        body: fd,
                    });
                    let j = null;
                    try { j = await r.json(); } catch (e) { /* non-JSON (e.g. 413) */ }
                    if (!r.ok || !j || !j.success) {
                        let msg = (j && j.message) || (r.status === 413 ? 'File is too large for the server upload limit.' : 'Save failed (' + r.status + ').');
                        if (j && j.errors) msg = Object.values(j.errors).map(function (a) { return a.join(' '); }).join(' ');
                        throw new Error(msg);
                    }
                    const saved = j.data;
                    const idx = toaIssueState.reports.findIndex(function (x) { return x.id === saved.id; });
                    if (idx >= 0) toaIssueState.reports[idx] = saved; else toaIssueState.reports.push(saved);
                    const wrap = document.createElement('div');
                    wrap.innerHTML = toaIssueCardHtml(saved);
                    const fresh = wrap.firstElementChild;
                    card.replaceWith(fresh);
                    const fs = fresh.querySelector('.toa-issue-status');
                    if (fs) fs.innerHTML = '<span class="text-success"><i class="fas fa-check"></i> ' + escapeHtml(j.message || 'Saved.') + '</span>';
                    toaIssueSetCount(toaIssueState.reports.length);
                } catch (err) {
                    say('<span class="text-danger">' + escapeHtml(err.message || 'Save failed') + '</span>');
                    saveBtn.disabled = false;
                }
            }

            async function toaIssueDeleteCard(card) {
                if (!confirm('Delete this issue? The deletion is kept in the history log.')) return;
                const statusEl = card.querySelector('.toa-issue-status');
                try {
                    const r = await fetch(TOA_ISSUE_URLS.del(card.dataset.id), {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': toaIssueCsrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const j = await r.json();
                    if (!r.ok || !j.success) throw new Error((j && j.message) || 'Delete failed');
                    toaIssueState.reports = toaIssueState.reports.filter(function (x) { return String(x.id) !== String(card.dataset.id); });
                    card.remove();
                    toaIssueSetCount(toaIssueState.reports.length);
                    if (!document.querySelector('#toaIssueList .toa-issue-card')) toaIssueRender(true);
                } catch (err) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">' + escapeHtml(err.message || 'Delete failed') + '</span>';
                }
            }

            document.addEventListener('click', function (e) {
                if (e.target.closest('#toaIssuePenBtn')) { openToaIssueModal(); return; }
                const modal = e.target.closest('#toaIssueModal');
                if (!modal) return;
                if (e.target.closest('#toaIssueAddBtn')) {
                    const list = document.getElementById('toaIssueList');
                    const wrap = document.createElement('div');
                    wrap.innerHTML = toaIssueCardHtml(null);
                    const card = wrap.firstElementChild;
                    list.appendChild(card);
                    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    const ta = card.querySelector('.toa-issue-text');
                    if (ta) ta.focus();
                    return;
                }
                const card = e.target.closest('.toa-issue-card');
                if (!card) return;
                if (e.target.closest('.toa-issue-save')) toaIssueSaveCard(card);
                else if (e.target.closest('.toa-issue-delete')) toaIssueDeleteCard(card);
                else if (e.target.closest('.toa-issue-discard')) {
                    card.remove();
                    if (!document.querySelector('#toaIssueList .toa-issue-card')) toaIssueRender(true);
                } else if (e.target.closest('.toa-issue-hist-btn')) {
                    const h = card.querySelector('.toa-issue-history');
                    if (h) h.classList.toggle('d-none');
                }
            });

            // Paste a screenshot straight into the issue text box.
            document.addEventListener('paste', function (e) {
                const ta = e.target.closest && e.target.closest('#toaIssueModal .toa-issue-card .form-control');
                if (!ta) return;
                const items = (e.clipboardData && e.clipboardData.items) || [];
                for (let i = 0; i < items.length; i++) {
                    if (items[i].kind === 'file' && /^image\//.test(items[i].type)) {
                        const file = items[i].getAsFile();
                        const input = ta.closest('.toa-issue-card').querySelector('.toa-issue-shot');
                        if (file && input && window.DataTransfer) {
                            const dt = new DataTransfer();
                            dt.items.add(new File([file], 'pasted-screenshot.png', { type: file.type }));
                            input.files = dt.files;
                            const st = ta.closest('.toa-issue-card').querySelector('.toa-issue-status');
                            if (st) st.innerHTML = '<span class="text-success">Screenshot pasted &mdash; press Save.</span>';
                            e.preventDefault();
                        }
                        break;
                    }
                }
            });

            // Item pkg / Outer CTN size: typing inches updates cm (x 2.54) and vice versa.
            function pqDimEl(grp, k, unit) {
                return document.querySelector('#pkgModal .pq-dim-input[data-grp="' + grp + '"][data-dim="' + k + '"][data-unit="' + unit + '"]');
            }
            function pqCtnCbmRefresh() {
                const cbmEl = document.querySelector('#pkgModal .pq-ctn-cbm');
                if (!cbmEl) return;
                const v = ['l', 'w', 'h'].map(function (k) { const el = pqDimEl('ctn', k, 'cm'); return el ? parseFloat(el.value) : NaN; });
                cbmEl.value = v.every(function (n) { return n > 0; }) ? String(+((v[0] * v[1] * v[2]) / 1000000).toFixed(4)) : '';
            }
            document.addEventListener('input', function (e) {
                const inp = e.target.closest && e.target.closest('#pkgModal .pq-dim-input');
                if (!inp) return;
                if (inp.classList.contains('pq-ctn-qty')) {
                    inp.classList.toggle('is-changed', inp.value.trim() !== inp.getAttribute('data-initial'));
                    return;
                }
                const grp = inp.getAttribute('data-grp');
                const k = inp.getAttribute('data-dim');
                const unit = inp.getAttribute('data-unit');
                const other = pqDimEl(grp, k, unit === 'in' ? 'cm' : 'in');
                const n = parseFloat(inp.value);
                if (other) {
                    if (inp.value.trim() === '' || !isFinite(n)) other.value = '';
                    else other.value = String(+((unit === 'in' ? n * 2.54 : n / 2.54).toFixed(2)));
                }
                ['in', 'cm'].forEach(function (u) {
                    const el = pqDimEl(grp, k, u);
                    if (el) el.classList.toggle('is-changed', el.value.trim() !== el.getAttribute('data-initial'));
                });
                if (grp === 'ctn') pqCtnCbmRefresh();
            });

            // Copy buttons inside the Packaging & QC panel (SKU text / live barcode input value).
            document.addEventListener('click', function (e) {
                const btn = e.target.closest('#pkgModal .pq-copy-btn');
                if (!btn) return;
                let text = btn.getAttribute('data-pq-copy');
                if (btn.hasAttribute('data-pq-copy-input')) {
                    const inp = btn.closest('.pq-input-copy').querySelector('input');
                    text = inp ? inp.value : '';
                }
                if (btn.hasAttribute('data-pq-copy-dims')) {
                    const parts = btn.getAttribute('data-pq-copy-dims').split(':');
                    const grp = parts[0], unit = parts[1];
                    const vals = ['l', 'w', 'h'].map(function (k) {
                        const el = pqDimEl(grp, k, unit);
                        return el ? el.value.trim() : '';
                    });
                    text = vals.every(function (v) { return v === ''; }) ? '' : vals.join(' x ') + (unit === 'cm' ? ' cm' : ' in');
                }
                if (btn.hasAttribute('data-pq-copy-ctnqty')) {
                    const q = document.querySelector('#pkgModal .pq-ctn-qty');
                    text = q ? q.value : '';
                }
                text = String(text || '').trim();
                if (!text) return;
                const done = function () {
                    const icon = btn.querySelector('i');
                    if (!icon) return;
                    icon.className = 'mdi mdi-check';
                    btn.classList.add('copied');
                    setTimeout(function () { icon.className = 'mdi mdi-content-copy'; btn.classList.remove('copied'); }, 1200);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(function () {});
                } else {
                    const tmp = document.createElement('textarea');
                    tmp.value = text;
                    document.body.appendChild(tmp);
                    tmp.select();
                    try { document.execCommand('copy'); done(); } catch (err) {}
                    document.body.removeChild(tmp);
                }
            });

            // Header pills scroll the panel to the Packaging / QC section.
            document.addEventListener('click', function (e) {
                const jump = e.target.closest('[data-pq-jump]');
                if (!jump) return;
                const target = document.getElementById(jump.getAttribute('data-pq-jump'));
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });

            async function savePkgModalBarcode(sku, value) {
                const res = await fetch('/product_master/update-field', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ sku: sku, field: 'barcode', value: value == null ? '' : String(value) }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Failed to save barcode');
                }
                return data.data && data.data.value != null ? String(data.data.value) : String(value || '');
            }

            async function savePkgModalAll() {
                const statusEl = document.getElementById("pkgModalStatus");
                const saveBtn = document.getElementById("pkgModalSaveBtn");
                if (!activePkgTabulatorRow) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">No row selected.</span>';
                    return;
                }
                const rowData = activePkgTabulatorRow.getData() || {};
                const sku = String(rowData.SKU || '').trim();
                if (!sku) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">Missing SKU.</span>';
                    return;
                }

                const inputs = Array.from(document.querySelectorAll('#pkgModalBody .pkg-modal-input'));
                const patch = {};
                const failed = [];

                if (saveBtn) saveBtn.disabled = true;
                if (statusEl) statusEl.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin"></i> Saving…</span>';

                for (let i = 0; i < inputs.length; i++) {
                    const el = inputs[i];
                    const fieldKey = el.getAttribute('data-field');
                    const meta = TOA_DATA_FIELD_META[fieldKey] || {};
                    if (!meta.editable) continue;
                    const newVal = String(el.value || '').trim();
                    const prevVal = String(rowData[fieldKey] ?? '').trim();
                    if (newVal === prevVal) continue;

                    try {
                        if (fieldKey === 'barcode' || meta.productMaster) {
                            patch[fieldKey] = await savePkgModalBarcode(sku, newVal);
                        } else {
                            patch[fieldKey] = await saveToaDataField(fieldKey, rowData, newVal);
                        }
                    } catch (err) {
                        failed.push((meta.title || fieldKey) + ': ' + (err.message || 'error'));
                    }
                }

                const sibNotes = [];
                // Item pkg size + Outer CTN size -> Dim & Wt Master (same endpoint / fields as /dim-wt-master).
                const dimInputs = Array.from(document.querySelectorAll('#pkgModalBody .pq-dim-input'));
                if (dimInputs.length && !dimInputs.some(function (el) { return el.disabled; })) {
                    const dv = function (grp, k, unit) {
                        const el = document.querySelector('#pkgModalBody .pq-dim-input[data-grp="' + grp + '"][data-dim="' + k + '"][data-unit="' + unit + '"]');
                        return el ? el.value.trim() : '';
                    };
                    const grpChanged = function (grp) {
                        return dimInputs.some(function (el) { return el.getAttribute('data-grp') === grp && el.value.trim() !== el.getAttribute('data-initial'); });
                    };
                    const qtyEl = document.querySelector('#pkgModalBody .pq-ctn-qty');
                    const itemChanged = grpChanged('item');
                    const ctnChanged = grpChanged('ctn') || (qtyEl && qtyEl.value.trim() !== qtyEl.getAttribute('data-initial'));
                    const sibEl = document.getElementById('pqSaveSiblings');
                    const sibNow = sibEl && sibEl.checked ? '1' : '0';
                    const sibChanged = !!sibEl && sibNow !== sibEl.getAttribute('data-initial');
                    if (itemChanged || ctnChanged || sibChanged) {
                        const payload = { product_id: parseInt(rowData.product_master_id, 10), sku: sku, parent: rowData.Parent || '' };
                        if (sibEl) payload.save_also_to_siblings = sibNow === '1' ? 1 : 0;
                        let dimBad = false;
                        const chk = function (v) { if (v !== '' && !(parseFloat(v) >= 0)) dimBad = true; };
                        if (itemChanged) {
                            ['l', 'w', 'h'].forEach(function (k) {
                                const vin = dv('item', k, 'in'), vcm = dv('item', k, 'cm');
                                chk(vin); chk(vcm);
                                payload[k] = vin === '' ? null : parseFloat(vin);
                                payload[k + '_cm'] = vcm === '' ? null : parseFloat(vcm);
                            });
                        }
                        if (ctnChanged) {
                            ['l', 'w', 'h'].forEach(function (k) {
                                const vcm = dv('ctn', k, 'cm');
                                chk(vcm);
                                if (vcm !== '') payload['ctn_' + k] = parseFloat(vcm);
                            });
                            const cl = parseFloat(dv('ctn', 'l', 'cm')), cw = parseFloat(dv('ctn', 'w', 'cm')), ch = parseFloat(dv('ctn', 'h', 'cm'));
                            if (cl > 0 && cw > 0 && ch > 0) payload.ctn_cbm = +((cl * cw * ch) / 1000000).toFixed(6);
                            if (qtyEl && qtyEl.value.trim() !== '') payload.ctn_qty = qtyEl.value.trim();
                        }
                        try {
                            if (dimBad) throw new Error('Enter valid positive numbers');
                            const res = await fetch('/dim-wt-master/update', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                                body: JSON.stringify(payload),
                            });
                            const data = await res.json();
                            if (!res.ok || data.success === false) {
                                let msg = data.message || 'Save failed';
                                if (data.errors) msg = Object.values(data.errors).map(function (a) { return a.join(' '); }).join(' ');
                                throw new Error(msg);
                            }
                            if (itemChanged) {
                                ['l', 'w', 'h'].forEach(function (k) {
                                    patch['item_' + k] = dv('item', k, 'in');
                                    patch['item_' + k + '_cm'] = dv('item', k, 'cm');
                                });
                            }
                            if (ctnChanged) {
                                ['l', 'w', 'h'].forEach(function (k) { if (dv('ctn', k, 'cm') !== '') patch['ctn_' + k] = dv('ctn', k, 'cm'); });
                                if (qtyEl && qtyEl.value.trim() !== '') patch.ctn_qty = qtyEl.value.trim();
                            }
                            if (sibEl) patch.save_also_to_siblings = sibNow;
                            if (data.delinked) sibNotes.push('Link SKU group removed');
                            else if (Array.isArray(data.linked_skus) && data.linked_skus.length) sibNotes.push('linked with ' + data.linked_skus.length + ' sibling SKU(s)');
                        } catch (err) {
                            failed.push('Pkg / CTN size: ' + (err.message || 'error'));
                        }
                    }
                }

                if (Object.keys(patch).length) {
                    activePkgTabulatorRow.update(patch, true);
                    if (typeof activePkgTabulatorRow.reformat === 'function') {
                        activePkgTabulatorRow.reformat();
                    }
                }

                if (saveBtn) saveBtn.disabled = false;
                if (failed.length) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">' + escapeHtml(failed.join(' · ')) + '</span>';
                    return;
                }
                if (!Object.keys(patch).length) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-muted">No changes to save.</span>';
                    return;
                }
                if (statusEl) statusEl.innerHTML = '<span class="text-success">Saved' + (sibNotes.length ? ' (' + escapeHtml(sibNotes.join(', ')) + ')' : '') + '.</span>';
                setTimeout(function () {
                    bootstrap.Modal.getInstance(document.getElementById("pkgModal"))?.hide();
                }, 500);
            }

            function toaFixTextBlock(label, value) {
                const raw = String(value ?? '').trim();
                const body = raw
                    ? `<div class="pq-ro">${escapeHtml(raw)}</div>`
                    : '<span class="text-muted">—</span>';
                return `<div class="mb-3"><div class="fw-semibold small mb-1" style="color:var(--pq-ink);">${escapeHtml(label)}</div>${body}</div>`;
            }

            function renderToaFixAmzHtml(row) {
                const rating = row.rating;
                const reviews = row.reviews || 0;
                if (!rating || rating === 0) {
                    return '<span class="text-muted">No Amz rating data</span>';
                }
                let ratingColor = '#6c757d';
                const ratingVal = parseFloat(rating);
                // Below 4 = red, 4 to 4.5 = dark yellow, above 4.5 = green.
                if (ratingVal < 4) ratingColor = '#dc2626';
                else if (ratingVal <= 4.5) ratingColor = '#b8860b';
                else ratingColor = '#16a34a';
                const reviewColor = reviews < 4 ? '#a00211' : '#6c757d';
                return `<div class="d-flex flex-column align-items-start gap-1">
                    <span style="color:${ratingColor};font-weight:600;font-size:15px;"><i class="fa fa-star"></i> ${ratingVal.toFixed(1)}</span>
                    <span style="font-size:13px;color:${reviewColor};font-weight:600;">${parseInt(reviews, 10).toLocaleString()} reviews</span>
                </div>`;
            }

            function renderToaFixLmpHtml(row) {
                const sku = row.SKU || '';
                const lmpPrice = row.lmp_price;
                const totalCompetitors = parseInt(row.lmp_entries_total, 10) || 0;
                const lmpLink = String(row.lmp_link || '').trim();
                if (!lmpPrice && totalCompetitors === 0) {
                    return '<span class="text-muted">N/A</span>';
                }
                let html = '<div class="d-flex flex-column gap-2">';
                if (lmpPrice) {
                    const priceFormatted = '$' + parseFloat(lmpPrice).toFixed(2);
                    if (lmpLink) {
                        html += `<a href="${escapeHtmlAttr(lmpLink)}" target="_blank" rel="noopener" style="color:#28a745;font-weight:600;text-decoration:none;">${priceFormatted}</a>`;
                    } else {
                        html += `<span style="color:#28a745;font-weight:600;">${priceFormatted}</span>`;
                    }
                }
                if (totalCompetitors > 0) {
                    html += `<button type="button" class="btn btn-sm btn-outline-primary toa-fix-lmp-btn" data-sku="${escapeHtmlAttr(sku)}">
                        <i class="fa fa-eye me-1"></i> View ${totalCompetitors} competitor(s)
                    </button>`;
                }
                html += '</div>';
                return html;
            }

            function renderToaFixReviewHtml(row) {
                if (!row.has_review) {
                    return '<span class="text-muted">No review recorded for this SKU.</span>';
                }
                return [
                    toaFixTextBlock('Positive Review', row.positive_review),
                    toaFixTextBlock('Negative Review', row.negative_review),
                    toaFixTextBlock('Improvement Required', row.improvement),
                    toaFixTextBlock('Date Updated', row.date_updated),
                    toaFixTextBlock('Reviews Note', row.Reviews),
                ].join('');
            }

            function renderToaFixQcIssuesTable(issues, containerId) {
                const el = document.getElementById(containerId);
                if (!el) return;
                const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                const txt = v => { const s = esc(v); return s.trim() ? s : '<span class="text-muted">—</span>'; };
                if (!issues.length) {
                    el.innerHTML = '<div class="text-muted fst-italic">No QC / packing issues recorded.</div>';
                    return;
                }
                // Consolidate repeated issues: same "Issue?" text => one row with the count beside it.
                const groups = [];
                const byKey = {};
                issues.forEach(function (it) {
                    const label = String(it.what_happened ?? '').trim();
                    const key = label.toLowerCase().replace(/\s+/g, ' ');
                    let g = byKey[key];
                    if (!g) {
                        g = byKey[key] = { label: label, count: 0, items: [] };
                        groups.push(g);
                    }
                    g.count++;
                    g.items.push(it);
                });
                // RC Found / Root Cause Found / RC Fixed / Root Cause Fixed columns are intentionally hidden.
                const rows = groups.map(function (g) {
                    const countBadge = g.count > 1
                        ? ` <span class="badge rounded-pill bg-danger ms-1" title="${g.count} times">&times;${g.count}</span>`
                        : '';
                    return `<tr><td>${txt(g.label)}${countBadge}</td></tr>`;
                }).join('');
                el.innerHTML = `<div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead>
                            <tr><th>Issue?</th></tr>
                        </thead>
                        <tbody>${rows}</tbody>
                    </table>
                </div>`;
            }

            // QC half of the merged "Packaging & QC" modal: Issues, IR, Amz., LMP & Review.
            function fillToaQcSections(rowData) {
                const sku = String(rowData.SKU || '').trim();
                toaIssueOnPanelOpen(sku);

                document.getElementById('toaFixIr').innerHTML = '<div class="text-center py-3"><i class="fas fa-spinner fa-spin text-primary"></i></div>';
                document.getElementById('toaFixAmz').innerHTML = renderToaFixAmzHtml(rowData);
                document.getElementById('toaFixLmp').innerHTML = renderToaFixLmpHtml(rowData);
                document.getElementById('toaFixReview').innerHTML = renderToaFixReviewHtml(rowData);

                if (!sku) {
                    document.getElementById('toaFixIr').innerHTML = '<span class="text-muted">—</span>';
                    return;
                }

                fetch('{{ route('to.order.analysis.qc.issues') }}?sku=' + encodeURIComponent(sku), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(res => res.json())
                .then(res => {
                    renderToaFixQcIssuesTable((res && res.issues) || [], 'toaFixIr');
                })
                .catch(function () {
                    document.getElementById('toaFixIr').innerHTML = '<div class="text-danger">Failed to load IR / QC issues.</div>';
                });
            }

            $(document).on('click', '.toa-fix-lmp-btn', function (e) {
                e.preventDefault();
                const sku = $(this).data('sku');
                if (sku) loadToaLmpModal(sku);
            });

            // Open a modal listing all suppliers in the given category.
            function openSupplierCategoryModal(category) {
                const nameEl = document.getElementById("supplierCategoryName");
                const body = document.getElementById("supplierCategoryModalBody");
                const cat = (category || "").trim();
                nameEl.textContent = cat ? `( ${cat} )` : "";

                if (!cat) {
                    body.innerHTML = '<div class="text-muted fst-italic">No category set for this row.</div>';
                    bootstrap.Modal.getOrCreateInstance(document.getElementById("supplierCategoryModal")).show();
                    return;
                }

                body.innerHTML = '<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>';
                bootstrap.Modal.getOrCreateInstance(document.getElementById("supplierCategoryModal")).show();

                const dotColor = { red: "#dc3545", green: "#198754", yellow: "#ffc107" };
                fetch('{{ route('to.order.analysis.suppliers.by.category') }}?category=' + encodeURIComponent(cat), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(res => res.json())
                .then(res => {
                    const list = (res && res.suppliers) || [];
                    if (!list.length) {
                        body.innerHTML = '<div class="text-muted fst-italic">No suppliers found for this category.</div>';
                        return;
                    }
                    const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    let rows = list.map(function(s) {
                        const dot = s.approval_status && dotColor[s.approval_status]
                            ? `<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:${dotColor[s.approval_status]};"></span>`
                            : '<span class="text-muted">—</span>';
                        return `<tr>
                            <td class="text-center">${dot}</td>
                            <td>${esc(s.name)}</td>
                            <td>${esc(s.company) || '<span class="text-muted">—</span>'}</td>
                            <td>${esc(s.phone) || '<span class="text-muted">—</span>'}</td>
                            <td>${esc(s.email) || '<span class="text-muted">—</span>'}</td>
                            <td>${esc(s.whatsapp) || '<span class="text-muted">—</span>'}</td>
                            <td>${esc(s.city) || '<span class="text-muted">—</span>'}</td>
                        </tr>`;
                    }).join("");
                    body.innerHTML = `<div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0" style="font-size:13px;">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center">Appr</th><th>Name</th><th>Company</th>
                                    <th>Phone</th><th>Email</th><th>WhatsApp</th><th>City</th>
                                </tr>
                            </thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>`;
                })
                .catch(() => {
                    body.innerHTML = '<div class="text-danger">Failed to load suppliers.</div>';
                });
            }

            $(document).on('click', '.toa-supplier-cat-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                openSupplierCategoryModal(this.getAttribute('data-category') || '');
            });

            // Open the QC / Improvement-required modal for a SKU (data from qc-and-packing).
            function openQcIssueModal(sku) {
                const titleSku = document.getElementById("qcIssueModalSku");
                const issuesBody = document.getElementById("qcIssueModalIssues");
                const historyBody = document.getElementById("qcIssueModalHistory");
                titleSku.textContent = sku ? `( ${sku} )` : "";
                issuesBody.innerHTML = '<div class="text-center py-3"><i class="fas fa-spinner fa-spin fa-2x text-primary"></i></div>';
                historyBody.innerHTML = '';
                bootstrap.Modal.getOrCreateInstance(document.getElementById("qcIssueModal")).show();

                const esc = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                const txt = v => { const s = esc(v); return s.trim() ? s : '<span class="text-muted">—</span>'; };
                const dot = v => String(v ?? '').trim()
                    ? '<span style="display:inline-block;width:11px;height:11px;border-radius:50%;background:#198754;"></span>'
                    : '<span style="display:inline-block;width:11px;height:11px;border-radius:50%;background:#dc3545;"></span>';

                fetch('{{ route('to.order.analysis.qc.issues') }}?sku=' + encodeURIComponent(sku), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(res => res.json())
                .then(res => {
                    const issues = (res && res.issues) || [];
                    const history = (res && res.history) || [];

                    if (!issues.length) {
                        issuesBody.innerHTML = '<div class="text-muted fst-italic p-2">No QC / packing issues recorded for this SKU.</div>';
                    } else {
                        const rows = issues.map(function(it) {
                            const found = [it.issue, it.issue_remark].filter(Boolean).join(': ');
                            const fixed = [it.c_action_1, it.c_action_1_remark].filter(Boolean).join(': ');
                            return `<tr>
                                <td>${txt(it.what_happened)}</td>
                                <td class="text-center">${dot(it.issue)}</td>
                                <td>${txt(found)}</td>
                                <td class="text-center">${dot(it.c_action_1)}</td>
                                <td>${txt(fixed)}</td>
                            </tr>`;
                        }).join("");
                        issuesBody.innerHTML = `<div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0" style="font-size:13px;">
                                <thead class="table-light">
                                    <tr>
                                        <th>Issue?</th>
                                        <th class="text-center">RC Found</th>
                                        <th>Root Cause Found</th>
                                        <th class="text-center">RC Fixed</th>
                                        <th>Root Cause Fixed</th>
                                    </tr>
                                </thead>
                                <tbody>${rows}</tbody>
                            </table>
                        </div>`;
                    }

                    if (!history.length) {
                        historyBody.innerHTML = '<div class="text-muted fst-italic p-2">No history found.</div>';
                    } else {
                        const hrows = history.map(function(h) {
                            const found = [h.issue, h.issue_remark].filter(Boolean).join(': ');
                            const fixed = [h.c_action_1, h.c_action_1_remark].filter(Boolean).join(': ');
                            const when = h.logged_at || h.created_at || '';
                            return `<tr>
                                <td>${txt(when)}</td>
                                <td>${txt(h.event_type)}</td>
                                <td>${txt(h.what_happened)}</td>
                                <td>${txt(found)}</td>
                                <td>${txt(fixed)}</td>
                                <td>${txt(h.created_by)}</td>
                            </tr>`;
                        }).join("");
                        historyBody.innerHTML = `<div class="table-responsive">
                            <table class="table table-sm table-striped align-middle mb-0" style="font-size:12px;">
                                <thead class="table-light">
                                    <tr>
                                        <th>When</th><th>Event</th><th>Issue?</th>
                                        <th>Root Cause Found</th><th>Root Cause Fixed</th><th>By</th>
                                    </tr>
                                </thead>
                                <tbody>${hrows}</tbody>
                            </table>
                        </div>`;
                    }
                })
                .catch(() => {
                    issuesBody.innerHTML = '<div class="text-danger p-2">Failed to load issues.</div>';
                });
            }

            // "Add Supplier" inside the suppliers-by-category modal: close it, then open the Add Supplier modal
            $(document).on('click', '#catModalAddSupplierBtn', function() {
                const catModalEl = document.getElementById('supplierCategoryModal');
                const catInst = bootstrap.Modal.getInstance(catModalEl);
                const openAdd = function() {
                    catModalEl.removeEventListener('hidden.bs.modal', openAdd);
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('addSupplierModal')).show();
                };
                catModalEl.addEventListener('hidden.bs.modal', openAdd);
                if (catInst) { catInst.hide(); } else { openAdd(); }
            });

            function openToaMoqModal(rowData) {
                const skuEl = document.getElementById("toaMoqModalSku");
                const inp = document.getElementById("toaMoqModalInput");
                const doaWrap = document.getElementById("toaMoqModalDoaWrap");
                const doaInp = document.getElementById("toaMoqModalDoaInput");
                const val = rowData.approved_qty;
                const num = parseInt(val, 10);
                skuEl.textContent = rowData.SKU ? `(${rowData.SKU})` : "";
                inp.value = (val !== "" && val != null && !isNaN(num)) ? num : "";
                if (doaWrap && doaInp) {
                    doaWrap.style.display = canEditDoa ? '' : 'none';
                    doaInp.value = canEditDoa ? toaDateInputValue(rowData['Date of Appr']) : '';
                }
                bootstrap.Modal.getOrCreateInstance(document.getElementById("toaMoqModal")).show();
                setTimeout(function () { inp.focus(); inp.select(); }, 300);
            }

            function toaDateInputValue(raw) {
                if (!raw) return '';
                const m = String(raw).match(/^(\d{4})-(\d{2})-(\d{2})/);
                if (m) return m[1] + '-' + m[2] + '-' + m[3];
                const d = new Date(raw);
                if (isNaN(d.getTime())) return '';
                return d.getFullYear() + '-'
                    + String(d.getMonth() + 1).padStart(2, '0') + '-'
                    + String(d.getDate()).padStart(2, '0');
            }

            async function saveToaMoq(rowData, newValue) {
                const sku = rowData.SKU || "";
                const res = await fetch("/update-link", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "Accept": "application/json",
                        "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        sku: sku,
                        parent: rowData.Parent || "",
                        column: "approved_qty",
                        value: newValue,
                        sku_only: true,
                    }),
                });
                const data = await res.json();
                if (!data.success) {
                    throw new Error(data.message || "Save failed");
                }
                return newValue;
            }

            function openToaDataModal(fieldKey, rowData, opts) {
                opts = opts || {};
                const meta = TOA_DATA_FIELD_META[fieldKey] || { title: fieldKey, editable: false };
                const editable = opts.editable === false ? false : meta.editable !== false;
                const val = String(rowData[fieldKey] ?? "").trim();
                const sku = rowData.SKU || "";
                const modalEl = document.getElementById("toaDataModal");
                const titleEl = document.getElementById("toaDataModalTitle");
                const skuEl = document.getElementById("toaDataModalSku");
                const emptyEl = document.getElementById("toaDataModalEmpty");
                const ta = document.getElementById("toaDataModalTextarea");
                const inp = document.getElementById("toaDataModalInput");
                const ro = document.getElementById("toaDataModalReadonly");
                const fileWrap = document.getElementById("toaDataModalFileWrap");
                const fileLabel = document.getElementById("toaDataModalFileLabel");
                const fileLink = document.getElementById("toaDataModalFileLink");
                const sourceNote = document.getElementById("toaDataModalSourceNote");
                const saveBtn = document.getElementById("toaDataModalSaveBtn");
                const copyBtn = document.getElementById("toaDataModalCopyBtn");

                titleEl.textContent = meta.title || fieldKey;
                skuEl.textContent = sku ? `(${sku})` : "";

                ta.classList.add("d-none");
                inp.classList.add("d-none");
                ro.classList.add("d-none");
                fileWrap.classList.add("d-none");
                sourceNote?.classList.add("d-none");
                emptyEl.classList.add("d-none");
                saveBtn.classList.add("d-none");
                copyBtn.classList.add("d-none");

                if (editable) {
                    if (meta.multiline) {
                        ta.classList.remove("d-none");
                        ta.value = val;
                        ta.maxLength = meta.maxLength || 2000;
                        ta.readOnly = false;
                    } else {
                        inp.classList.remove("d-none");
                        inp.value = val;
                        inp.maxLength = meta.maxLength || 100;
                        inp.readOnly = false;
                    }
                    saveBtn.classList.remove("d-none");
                    if (val) copyBtn.classList.remove("d-none");
                } else {
                    if (val) {
                        if (meta.isFilePath) {
                            fileWrap.classList.remove("d-none");
                            const base = val.split(/[/\\]/).pop() || val;
                            fileLabel.textContent = base;
                            fileLink.href = toaFileUrl(val);
                            fileLink.setAttribute("download", base);
                        } else {
                            ro.classList.remove("d-none");
                            ro.textContent = val;
                            if (meta.qcSource) {
                                sourceNote?.classList.remove("d-none");
                            } else {
                                copyBtn.classList.remove("d-none");
                            }
                        }
                    } else {
                        emptyEl.classList.remove("d-none");
                        if (meta.qcSource) {
                            emptyEl.textContent = "Data required — add issues on QC & packing page.";
                            sourceNote?.classList.remove("d-none");
                        } else {
                            emptyEl.textContent = "Data required";
                        }
                    }
                }

                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }

            async function saveToaDataField(fieldKey, rowData, newText) {
                const pid = parseInt(rowData.product_master_id, 10);
                const sku = rowData.SKU || "";
                const parent = rowData.Parent || "";
                const csrf = document.querySelector('meta[name="csrf-token"]').content;

                if (fieldKey === "instructions_item_pkg") {
                    const res = await fetch("/instructions-item-pkg/update", {
                        method: "POST",
                        headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": csrf },
                        body: JSON.stringify({ product_id: pid, sku: sku, instructions: newText }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || "Save failed");
                    return data.instructions != null ? String(data.instructions) : "";
                }

                if (fieldKey === "instructions_carton_design") {
                    const res = await fetch("/instructions-carton-design/update", {
                        method: "POST",
                        headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": csrf },
                        body: JSON.stringify({ product_id: pid, sku: sku, instructions: newText }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || "Save failed");
                    return data.instructions != null ? String(data.instructions) : "";
                }

                if (fieldKey === "ctn_instructions") {
                    const res = await fetch("/dim-wt-master/update", {
                        method: "POST",
                        headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": csrf },
                        body: JSON.stringify({
                            product_id: pid,
                            sku: sku,
                            parent: parent,
                            ctn_instructions: newText.length ? newText : null,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || "Save failed");
                    return newText;
                }

                throw new Error("This field cannot be saved here.");
            }

            // Server month window (Pacific), same as /forecast.analysis. Filled by ajaxResponse.
            let toaMonthWindow = null;

            // Same MONTH VIEW as /forecast.analysis: last 12 months + L30 + MSL (top 4 months) formula.
            function openMonthModal(monthData, sku, mslInfo, l30) {
                const wrapper = document.getElementById("monthCardWrapper");
                if (!wrapper) return;

                wrapper.innerHTML = "";
                wrapper.style.cssText = "";
                // Last 12 months, oldest → current, plus a Last 30 days card
                wrapper.style.setProperty('grid-template-columns', 'repeat(13, minmax(0, 1fr))', 'important');

                const monthNames = ["JAN", "FEB", "MAR", "APR", "MAY", "JUN", "JUL", "AUG", "SEP", "OCT", "NOV", "DEC"];
                const monthSlots = [];
                if (Array.isArray(toaMonthWindow) && toaMonthWindow.length) {
                    toaMonthWindow.forEach(slot => {
                        monthSlots.push({ key: slot.key, label: slot.label });
                    });
                } else {
                    const now = new Date();
                    for (let i = 11; i >= 0; i--) {
                        const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
                        monthSlots.push({
                            key: monthNames[d.getMonth()],
                            label: monthNames[d.getMonth()] + ' ' + d.getFullYear(),
                        });
                    }
                }

                function appendQtyCard(parent, label, value, cardStyle) {
                    const card = document.createElement("div");
                    card.className = "month-card";
                    if (cardStyle) card.style.cssText = cardStyle;
                    const title = document.createElement("div");
                    title.className = "month-title";
                    title.innerText = label;
                    const count = document.createElement("div");
                    count.className = "month-value";
                    count.innerText = value;
                    card.appendChild(title);
                    card.appendChild(count);
                    parent.appendChild(card);
                    return card;
                }

                monthSlots.forEach(slot => {
                    appendQtyCard(wrapper, slot.label, monthData[slot.key] ?? 0);
                });
                const l30Card = appendQtyCard(
                    wrapper,
                    "L30",
                    (l30 === null || l30 === undefined || l30 === '') ? 0 : l30,
                    "border-top:2px solid #2563eb;"
                );
                l30Card.title = "Last 30 days";
                l30Card.querySelector(".month-title").title = "Last 30 days";

                // MSL = sum of the TOP 4 highest-selling months of the last 2 years.
                if (mslInfo) {
                    const topMonthsList = Array.isArray(mslInfo.topMonths) ? mslInfo.topMonths : [];
                    const topMonthsStr  = topMonthsList.length ? topMonthsList.join(' + ') : 'No sales (default 1)';
                    const mslNum        = parseFloat(mslInfo.msl) || 0;
                    const mAvg          = parseFloat(mslInfo.mAvg) || 0;

                    const formulaEl = document.createElement("div");
                    formulaEl.style.cssText = `
                        grid-column: 1 / -1;
                        background: #f0fdf9;
                        border: 1px solid #a7f3d0;
                        border-radius: 8px;
                        padding: 10px 16px;
                        margin-top: 4px;
                        display: flex;
                        align-items: center;
                        flex-wrap: wrap;
                        gap: 6px 18px;
                        font-size: 0.82rem;
                        color: #065f46;
                    `;
                    formulaEl.innerHTML = `
                        <span style="font-weight:700; color:#047857; font-size:0.88rem; margin-right:4px;">MSL Formula</span>

                        <span style="display:inline-flex; align-items:center; gap:6px;" title="Sum of the 4 highest-selling months across the last 2 years (24 months; current month = max of month-to-date and L30).">
                            <span style="background:#dbeafe; color:#1d4ed8; font-size:0.7rem; font-weight:600; padding:1px 7px; border-radius:20px;">Top 4 months</span>
                            <span style="color:#374151;"><strong>${topMonthsStr}</strong></span>
                            <span style="color:#6b7280;">=</span>
                            <span style="background:#065f46; color:#fff; font-weight:700; padding:3px 12px; border-radius:20px; font-size:0.9rem;">MSL: ${String(Math.round(mslNum))}</span>
                        </span>

                        <span style="color:#9ca3af; font-size:0.73rem;">(M.Avg: ${mAvg > 0 ? mAvg.toFixed(2) : '0'})</span>
                    `;
                    wrapper.appendChild(formulaEl);
                }

                document.getElementById("month-view-sku").innerText = `( ${sku} )`;
                const modal = new bootstrap.Modal(document.getElementById("monthModal"));
                modal.show();
            }

            const DEFAULT_TOA_CL_ITEMS = [
                { id: 'qc', label: 'QC', checked: false },
                { id: 'packing', label: 'Packing inner and outer', checked: false },
                { id: 'printing', label: 'Printing', checked: false },
                { id: 'compliance', label: 'Compliance', checked: false },
                { id: 'profitability', label: 'Profitability', checked: false },
                { id: 'instructions', label: 'Instructions', checked: false },
            ];
            const toaClState = { mode: 'single', rows: [], items: [] };

            function toaClStatusColor(d) {
                const st = String(d.pre_order_checklist_status || '').toLowerCase();
                if (st === 'clear_to_load') return '#22c55e';
                if (st === 'escalated') return '#dc3545';
                const met = parseInt(d.pre_order_checklist_met_count, 10) || 0;
                const tot = parseInt(d.pre_order_checklist_total_count, 10) || DEFAULT_TOA_CL_ITEMS.length;
                if (met > 0 && met < tot) return '#f59e0b';
                return '#94a3b8';
            }
            function toaClFormatter(cell) {
                const d = cell.getRow().getData();
                const color = toaClStatusColor(d);
                const met = parseInt(d.pre_order_checklist_met_count, 10) || 0;
                const tot = parseInt(d.pre_order_checklist_total_count, 10) || DEFAULT_TOA_CL_ITEMS.length;
                const st = String(d.pre_order_checklist_status || 'pending');
                const tip = st + ' (' + met + '/' + tot + ')';
                return '<div class="toa-cl-cell">' +
                    '<span class="toa-cl-dot" style="background:' + color + ';" title="' + escapeHtmlAttr(tip) + '"></span>' +
                    '<button type="button" class="btn btn-link btn-sm p-0 toa-cl-open-btn" title="Pre-Order checklist">' +
                    '<i class="mdi mdi-magnify" style="font-size:18px;color:#3bc0c3;line-height:1;"></i></button></div>';
            }
            function mergeToaClItemsFromRow(d) {
                const raw = d && d.pre_order_checklist_items;
                if (!Array.isArray(raw) || !raw.length) {
                    return DEFAULT_TOA_CL_ITEMS.map(function (i) { return { id: i.id, label: i.label, checked: false }; });
                }
                return raw.map(function (i) {
                    return { id: String(i.id || ''), label: String(i.label || ''), checked: !!i.checked };
                });
            }
            function cloneToaClItems(items) {
                return (items || []).map(function (i) {
                    return { id: i.id, label: i.label, checked: !!i.checked };
                });
            }
            function toaAllClItemsChecked(items) {
                if (!items || !items.length) return false;
                return items.every(function (i) { return i.checked; });
            }
            function renderToaClItemsList() {
                const box = document.getElementById('toa-cl-items-list');
                if (!box) return;
                let html = '';
                toaClState.items.forEach(function (item, idx) {
                    const id = 'toa-cl-chk-' + idx;
                    html += '<div class="toa-cl-item-row" data-idx="' + idx + '">' +
                        '<div class="form-check">' +
                        '<input class="form-check-input toa-cl-item-chk" type="checkbox" id="' + id + '" data-idx="' + idx + '"' + (item.checked ? ' checked' : '') + '>' +
                        '<label class="form-check-label" for="' + id + '">' + escapeHtmlAttr(item.label) + '</label></div>' +
                        '<button type="button" class="btn btn-link btn-sm p-0 toa-cl-remove-item" data-idx="' + idx + '" title="Remove point"><i class="fas fa-times"></i></button></div>';
                });
                box.innerHTML = html || '<p class="text-muted small mb-0">No checklist points — add one below.</p>';
                syncToaClActionButtons();
            }
            function syncToaClActionButtons() {
                const allMet = toaAllClItemsChecked(toaClState.items);
                const clearBtn = document.getElementById('toa-cl-clear-btn');
                const escalateBtn = document.getElementById('toa-cl-escalate-btn');
                if (clearBtn) clearBtn.disabled = !allMet;
                if (escalateBtn) escalateBtn.disabled = allMet;
            }
            function openToaClModal(mode, rows) {
                toaClState.mode = mode;
                toaClState.rows = rows || [];
                const titleEl = document.getElementById('toa-cl-modal-title');
                const subEl = document.getElementById('toa-cl-modal-subtitle');
                const noteEl = document.getElementById('toa-cl-escalation-note');
                const statusEl = document.getElementById('toa-cl-status');
                if (statusEl) statusEl.innerHTML = '';
                if (noteEl) noteEl.value = '';

                if (mode === 'bulk') {
                    titleEl.textContent = '';
                    titleEl.innerHTML = '<span class="badge bg-warning text-dark">' + toaClState.rows.length + ' rows</span>';
                    subEl.textContent = 'Apply the same checklist to all ' + toaClState.rows.length + ' selected rows. Add or remove points as needed.';
                    toaClState.items = cloneToaClItems(DEFAULT_TOA_CL_ITEMS);
                } else {
                    const d = toaClState.rows[0] ? toaClState.rows[0].getData() : {};
                    titleEl.textContent = d.SKU || '';
                    subEl.textContent = 'Item-wise checklist before ORDER. All points must be met to Clear to load; otherwise Escalate.';
                    toaClState.items = mergeToaClItemsFromRow(d);
                    if (d.pre_order_checklist_escalation_note) {
                        noteEl.value = d.pre_order_checklist_escalation_note;
                    }
                }
                renderToaClItemsList();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('toaPreOrderClModal')).show();
            }
            function patchToaRowClData(row, payload) {
                if (!row || !payload) return;
                const items = payload.items || toaClState.items;
                row.update({
                    pre_order_checklist_items: items,
                    pre_order_checklist_status: payload.status,
                    pre_order_checklist_escalation_note: payload.escalation_note || null,
                    pre_order_checklist_met_count: payload.met_count != null ? payload.met_count : items.filter(function (i) { return i.checked; }).length,
                    pre_order_checklist_total_count: payload.total_count != null ? payload.total_count : items.length,
                });
            }
            function findToaRowBySku(sku) {
                if (!table || !sku) return null;
                const s = String(sku).trim().toUpperCase();
                return table.getRows().find(function (r) {
                    return String(r.getData().SKU || '').trim().toUpperCase() === s;
                }) || null;
            }
            async function saveToaClChecklist(action) {
                const statusEl = document.getElementById('toa-cl-status');
                const note = (document.getElementById('toa-cl-escalation-note').value || '').trim();
                const items = toaClState.items.map(function (i) {
                    return { id: i.id, label: i.label, checked: !!i.checked };
                });
                const csrf = document.querySelector('meta[name="csrf-token"]').content;

                if (action === 'clear_to_load' && !toaAllClItemsChecked(items)) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">All points must be checked before Clear to load.</span>';
                    return;
                }
                if (action === 'escalate' && toaAllClItemsChecked(items)) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-warning">All points are met — use Clear to load instead.</span>';
                    return;
                }
                if (action === 'escalate' && !note) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">Please enter an escalation note.</span>';
                    return;
                }

                const clearBtn = document.getElementById('toa-cl-clear-btn');
                const escalateBtn = document.getElementById('toa-cl-escalate-btn');
                if (clearBtn) clearBtn.disabled = true;
                if (escalateBtn) escalateBtn.disabled = true;
                if (statusEl) statusEl.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin"></i> Saving…</span>';

                try {
                    let res;
                    if (toaClState.mode === 'bulk') {
                        const rowsPayload = toaClState.rows.map(function (r) {
                            const d = r.getData();
                            return {
                                to_order_analysis_id: d.id || null,
                                sku: d.SKU || '',
                            };
                        });
                        const r = await fetch('/to-order-analysis/pre-order-checklist/bulk', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ rows: rowsPayload, items: items, action: action, escalation_note: note }),
                        });
                        res = await r.json();
                        if (!r.ok) throw new Error(res.message || 'Save failed');
                        if (res.success && res.data) {
                            res.data.forEach(function (ref) {
                                const row = findToaRowBySku(ref.sku);
                                if (row) patchToaRowClData(row, {
                                    status: ref.status,
                                    items: items,
                                    met_count: ref.met_count,
                                    total_count: ref.total_count,
                                    escalation_note: action === 'escalate' ? note : null,
                                });
                            });
                        }
                    } else {
                        const row = toaClState.rows[0];
                        const d = row.getData();
                        const r = await fetch('/to-order-analysis/pre-order-checklist', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({
                                to_order_analysis_id: d.id || null,
                                sku: d.SKU || '',
                                items: items,
                                action: action,
                                escalation_note: note,
                            }),
                        });
                        res = await r.json();
                        if (!r.ok) throw new Error(res.message || 'Save failed');
                        if (res.success && res.data) {
                            patchToaRowClData(row, res.data);
                        }
                    }

                    if (!res.success) {
                        throw new Error(res.message || 'Save failed');
                    }

                    if (statusEl) statusEl.innerHTML = '<span class="text-success"><i class="fas fa-check"></i> Saved.</span>';
                    setTimeout(function () {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('toaPreOrderClModal')).hide();
                    }, 400);
                } catch (err) {
                    if (statusEl) statusEl.innerHTML = '<span class="text-danger">' + escapeHtmlAttr(err.message || 'Save failed') + '</span>';
                } finally {
                    syncToaClActionButtons();
                }
            }

            const comparisonCdBaseUrl = @json(route('comparison.sheet.page'));
            const toaCdHoverPreview = document.getElementById('toa-cd-hover-preview');

            function isToaGoogleSheetUrl(url) {
                return /^https?:\/\/(docs|sheets)\.google\.com\/spreadsheets/i.test(String(url || '').trim());
            }

            function buildToaCdHoverHtml(row) {
                const clink = String(row.clink || row.Clink || '').trim();
                const clinkIsSheet = !!row.clink_is_sheet || isToaGoogleSheetUrl(clink);
                const lmpPrice = row.lmp_price;
                const count = parseInt(row.lmp_entries_total, 10) || 0;
                const hasSheet = !!row.has_sheet_data;
                const supplierCount = parseInt(row.sheet_supplier_count, 10) || 0;
                const sheetSku = row.sheet_sku || row.SKU;

                let sheetLabel = 'No sheet saved';
                if (hasSheet) {
                    sheetLabel = supplierCount + ' supplier column(s) saved';
                    if (sheetSku && sheetSku !== row.SKU) {
                        sheetLabel += ` (shared from ${sheetSku})`;
                    }
                } else if (clinkIsSheet) {
                    sheetLabel = 'C link sheet ready — click to load';
                }

                let html = '';
                html += `<div><span class="cd-hover-label">Sheet:</span> ${sheetLabel}</div>`;
                html += `<div><span class="cd-hover-label">C link:</span> ${clink ? escapeHtml(clink) : '—'}</div>`;
                html += `<div><span class="cd-hover-label">LMP:</span> ${lmpPrice ? '$' + parseFloat(lmpPrice).toFixed(2) : 'N/A'}</div>`;
                html += `<div><span class="cd-hover-label">Competitors:</span> ${count}</div>`;
                html += `<div class="mt-1 text-white-50">Click to view and edit</div>`;
                return html;
            }

            // The CD hover card opens in the centre of the screen (class cd-hover-centered).
            // toaCdHoverOwner = the cell that currently owns the card, so a late mouse-leave
            // from the previous cell can't hide the card of the cell you just entered.
            let toaCdHoverOwner = null;

            function showToaCdHover(event, row, ownerEl) {
                if (!toaCdHoverPreview) return;
                toaCdHoverOwner = ownerEl || null;
                toaCdHoverPreview.innerHTML = buildToaCdHoverHtml(row);
                toaCdHoverPreview.classList.add('cd-hover-centered');
                toaCdHoverPreview.style.display = 'block';
            }

            function positionToaCdHover() { /* centred by CSS — nothing to follow */ }

            function hideToaCdHover(ownerEl) {
                if (ownerEl && toaCdHoverOwner && ownerEl !== toaCdHoverOwner) return;
                toaCdHoverOwner = null;
                if (toaCdHoverPreview) {
                    toaCdHoverPreview.style.display = 'none';
                }
            }

            function openToaComparisonCd(rowData) {
                const sku = String(rowData?.SKU || '').trim();
                if (!sku) return;

                hideToaCdHover();
                const parent = String(rowData?.Parent || '').trim();
                const params = new URLSearchParams({ sku: sku });
                if (parent) {
                    params.set('parent', parent);
                }

                // Open the Comparison Data page in a new browser tab (no modal).
                window.open(`${comparisonCdBaseUrl}?${params.toString()}`, '_blank', 'noopener');
            }

            // Executive list — dynamic from the users table (server-provided), matching
            // the Forecast Analysis page. Drives the Exec column list editor.
            const TOA_EXEC_USERS = @json($execUsers ?? []);
            const TOA_EXEC_EDITOR_VALUES = (function () {
                const o = { "": "NA" };
                (TOA_EXEC_USERS || []).forEach(function (n) {
                    const v = String(n == null ? '' : n).trim();
                    if (v) o[v] = v;
                });
                return o;
            })();

            // Frozen header: size the grid to the visible area so the column header (and the
            // topbar / summary above it) never scroll out of view — rows scroll inside the grid.
            function toaFitTableHeight() {
                const el = document.getElementById('toOrderAnalysis-table');
                let z = toaBodyZoom();
                if (z > 3) z = z / 100; // "80%" → 0.8
                if (!el || !(z > 0)) return 700;
                const topAtPageTop = el.getBoundingClientRect().top + window.scrollY;
                const avail = (window.innerHeight - topAtPageTop - 12) / z;
                return Math.max(360, Math.floor(avail));
            }
            let toaFitTimer = null;
            function toaRefitTable() {
                clearTimeout(toaFitTimer);
                toaFitTimer = setTimeout(function () {
                    if (typeof table === 'undefined' || !table || typeof table.setHeight !== 'function') return;
                    try { table.setHeight(toaFitTableHeight()); } catch (e) {}
                }, 120);
            }
            window.addEventListener('resize', toaRefitTable);
            window.addEventListener('load', toaRefitTable);   // body zoom + layout are final by now
            setTimeout(toaRefitTable, 800);

            const table = new Tabulator("#toOrderAnalysis-table", {
                ajaxURL: "/to-order-analysis/data",
                ajaxConfig: {
                    method: "GET",
                    headers: {
                        "Cache-Control": "no-cache, no-store, must-revalidate",
                        "Pragma": "no-cache"
                    }
                },
                index: "SKU",
                selectableRows: true,
                layout: "fitData",
                height: toaFitTableHeight(),
                initialSort: [{ column: "Date of Appr", dir: "asc" }],
                pagination: true,
                paginationSize: 100,
                paginationCounter: "rows",
                movableColumns: false,
                resizableColumns: true,
                columns: [
                    {
                        formatter: "rowSelection",
                        titleFormatter: "rowSelection",
                        titleFormatterParams: { rowRange: "active" },
                        hozAlign: "center",
                        frozen: true,
                        width: 50,
                        headerSort: false,
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            const row = cell.getRow();
                            if (!isToaSelectableRow(row)) return;
                            row.toggleSelect();
                        }
                    },
                    {
                        title: "SKU",
                        field: "SKU",
                        frozen: true,
                        width: 200,
                        headerTooltip: "Short name of product",
                        formatter: function (cell) {
                            const sku = String(cell.getValue() ?? '').trim();
                            if (!sku) return '';
                            return `<span style="display:inline-flex;align-items:center;justify-content:center;gap:6px;max-width:100%;">
                                <span style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${escapeHtmlAttr(sku)}">${escapeHtml(sku)}</span>
                                <button type="button" class="toa-sku-copy btn btn-sm btn-link p-0 text-secondary" style="line-height:1;flex-shrink:0;" title="Copy SKU" aria-label="Copy SKU">
                                    <i class="mdi mdi-content-copy" style="font-size:14px;"></i>
                                </button>
                            </span>`;
                        },
                        cellClick: function (e, cell) {
                            const btn = e.target.closest('.toa-sku-copy');
                            if (!btn) return;
                            e.stopPropagation();
                            const text = String(cell.getValue() ?? '').trim();
                            if (!text) return;
                            const done = function () {
                                const icon = btn.querySelector('i');
                                if (!icon) return;
                                icon.className = 'mdi mdi-check';
                                icon.style.color = '#16a34a';
                                btn.title = 'Copied!';
                                setTimeout(function () {
                                    icon.className = 'mdi mdi-content-copy';
                                    icon.style.color = '';
                                    btn.title = 'Copy SKU';
                                }, 1200);
                            };
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(text).then(done).catch(function () {});
                            } else {
                                const tmp = document.createElement('textarea');
                                tmp.value = text;
                                document.body.appendChild(tmp);
                                tmp.select();
                                try { document.execCommand('copy'); done(); } catch (err) {}
                                document.body.removeChild(tmp);
                            }
                        },
                    },
                    {
                        title: "#",
                        field: "Image",
                        headerSort: false,
                        formatter: (cell) => {
                            const url = cell.getValue();
                            return url ?
                                `<img src="${url}" data-full="${url}" class="hover-thumb" 
                                   style="width:30px;height:30px;border-radius:6px;object-fit:contain;
                                   box-shadow:0 1px 4px #0001;cursor: pointer;">` :
                                `<span class="text-muted">N/A</span>`;
                        },
                        cellMouseOver: (e, cell) => {
                            clearTimeout(hideTimeout);

                            const img = cell.getElement().querySelector(".hover-thumb");
                            if (!img) return;

                            globalPreview.innerHTML = `<img src="${img.dataset.full}" style="max-width:350px;max-height:350px;">`;
                            globalPreview.style.display = "block";
                        },
                        cellMouseMove: (e) => {
                        },
                        cellMouseOut: () => {
                            hideTimeout = setTimeout(() => {
                                globalPreview.style.display = "none";
                            }, 150);
                        },
                    },
                    {
                        title: "Parent",
                        field: "Parent",
                        width: 180,
                    },
                    {
                        title: "Sourcing Link",
                        titleFormatter: function () {
                            return '<span style="display:inline-block;text-align:center;">Sourcing<br>Link</span>';
                        },
                        headerHozAlign: "center",
                        field: "Sourcing",
                        width: 78,
                        minWidth: 64,
                        hozAlign: "center",
                        headerSort: false,
                        download: false,
                        headerTooltip: "Sourcing link — add/edit with the Action (edit) button",
                        formatter: function (cell) {
                            const url = String(cell.getValue() || '').trim();
                            const dotStyle = 'display:inline-block;width:14px;height:14px;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,0.15);vertical-align:middle;';
                            // Red dot = no sourcing link available.
                            if (!url) {
                                return `<span title="Sourcing link not available" aria-label="No sourcing link"
                                    style="${dotStyle}background-color:#dc3545;"></span>`;
                            }
                            // Green dot = link available (click to open).
                            const auto = !!cell.getRow().getData().sourcing_is_auto;
                            const tip = (auto ? 'Auto-filled from Shopify buyer link\n' : '') + url;
                            return `<a href="${escapeHtmlAttr(url)}" target="_blank" rel="noopener noreferrer"
                                title="${escapeHtmlAttr(tip)}" aria-label="Open sourcing link"
                                style="display:inline-flex;align-items:center;justify-content:center;padding:4px;">
                                <span style="${dotStyle}background-color:#22c55e;"></span></a>`;
                        },
                    },
                    window.QcIssueCol.column('SKU', { showCount: true }),
                    {
                        title: "Specs",
                        field: "specs",
                        width: 180,
                        minWidth: 120,
                        visible: false,
                        hozAlign: "left",
                        headerTooltip: "Product specifications (product master)",
                        editor: "input",
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v == null || String(v).trim() === '') {
                                return '<span class="text-muted">—</span>';
                            }
                            return escapeHtml(String(v));
                        },
                        cellEdited: function (cell) {
                            saveProductMasterField(cell, cell.getValue());
                        },
                    },
                    {
                        title: "Barcode",
                        field: "barcode",
                        width: 120,
                        minWidth: 100,
                        visible: false,
                        headerSort: false,
                        hozAlign: "center",
                        headerTooltip: "Barcode — edit in Packaging Details (PKG)",
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const imgUrl = String(row.barcode_image || '').trim();
                            if (imgUrl) {
                                const safeUrl = escapeHtmlAttr(imgUrl);
                                return `<span class="toa-barcode-cell" title="Barcode image">
                                    <img src="${safeUrl}" alt="Barcode" class="toa-barcode-img hover-thumb" data-full="${safeUrl}">
                                </span>`;
                            }
                            const code = String(row.barcode || cell.getValue() || '').trim();
                            if (!code) {
                                return '<span class="text-muted">—</span>';
                            }
                            const src = 'https://bwipjs-api.metafloor.com/?bcid=code128&text='
                                + encodeURIComponent(code)
                                + '&scale=2&height=10&includetext&backgroundcolor=ffffff';
                            const safeSrc = escapeHtmlAttr(src);
                            const safeCode = escapeHtmlAttr(code);
                            return `<span class="toa-barcode-cell" title="${safeCode}">
                                <img src="${safeSrc}" alt="Barcode" class="toa-barcode-img hover-thumb" data-full="${safeSrc}">
                            </span>`;
                        },
                        cellMouseOver: function (e, cell) {
                            clearTimeout(hideTimeout);
                            const img = cell.getElement().querySelector('.hover-thumb');
                            if (!img) return;
                            globalPreview.innerHTML = `<img src="${img.dataset.full}" style="max-width:350px;max-height:350px;object-fit:contain;">`;
                            globalPreview.style.display = 'block';
                        },
                        cellMouseMove: function (e) {
                            if (globalPreview.style.display !== 'block') return;
                        },
                        cellMouseOut: function () {
                            hideTimeout = setTimeout(function () {
                                globalPreview.style.display = 'none';
                            }, 150);
                        },
                    },
                    {
                        title: "MSL",
                        field: "msl",
                        hozAlign: "center",
                        headerSort: true,
                        width: 90,
                        headerTooltip: "MSL = sum of the TOP 4 highest-selling months of the last 2 years (same as /forecast.analysis)",
                        formatter: function(cell) {
                            const msl = cell.getValue();
                            const val = msl != null && msl !== '' ? parseInt(msl, 10) : 0;
                            if (val <= 0) {
                                return '<span class="text-muted">—</span>';
                            }
                            return `
                                <div style="text-align:center; font-weight:bold;">
                                    ${val}
                                    <button class="btn btn-sm btn-link open-month-modal d-inline-flex align-items-center" style="padding: 0 4px; vertical-align: middle;" title="View Monthly">
                                        <span class="toa-status-dot" style="background-color:#22c55e;" aria-hidden="true"></span>
                                    </button>
                                </div>
                            `;
                        },
                        cellClick: function(e, cell) {
                            if (e.target.closest(".open-month-modal")) {
                                const row = cell.getRow().getData();
                                const sku = row["SKU"] || '';
                                const monthData = {
                                    "JAN": row["Jan"] ?? 0,
                                    "FEB": row["Feb"] ?? 0,
                                    "MAR": row["Mar"] ?? 0,
                                    "APR": row["Apr"] ?? 0,
                                    "MAY": row["May"] ?? 0,
                                    "JUN": row["Jun"] ?? 0,
                                    "JUL": row["Jul"] ?? 0,
                                    "AUG": row["Aug"] ?? 0,
                                    "SEP": row["Sep"] ?? 0,
                                    "OCT": row["Oct"] ?? 0,
                                    "NOV": row["Nov"] ?? 0,
                                    "DEC": row["Dec"] ?? 0
                                };
                                // Trailing-12-month values keyed by month name (same as /forecast.analysis).
                                const mslInfo = {
                                    total:        row.msl_basis_qty ?? 0,
                                    activeMonths: row.msl_basis_months ?? 0,
                                    msl:          row["msl"] ?? 0,
                                    mAvg:         row["m_avg"] ?? 0,
                                    topMonths:    row.msl_top_months ?? [],
                                };
                                openMonthModal(monthData, sku, mslInfo, row["L30"] ?? 0);
                            }
                        }
                    },
                    {
                        title: "MOQ",
                        field: "approved_qty",
                        headerTooltip: "Minimum order quantity",
                        hozAlign: "center",
                        vertAlign: "middle",
                        width: 80,
                        minWidth: 70,
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const val = cell.getValue();
                            const num = parseInt(val, 10);
                            const hasVal = val !== "" && val != null && !isNaN(num);
                            const display = hasVal ? num : "—";
                            const sku = escapeHtmlAttr(row.SKU || "");

                            // Cell background: green when MOQ < MSL, red when MOQ > MSL (equal / missing = none).
                            const mslNum = parseFloat(row.msl);
                            let cellBg = '';
                            let cellTip = 'Click to edit MOQ';
                            if (hasVal && Number.isFinite(mslNum)) {
                                if (num < mslNum) {
                                    cellBg = '#bbf7d0';
                                    cellTip = 'MOQ ' + num + ' < MSL ' + mslNum + ' — click to edit MOQ';
                                } else if (num > mslNum) {
                                    cellBg = '#fecaca';
                                    cellTip = 'MOQ ' + num + ' > MSL ' + mslNum + ' — click to edit MOQ';
                                }
                            }
                            const cellEl = cell.getElement();
                            if (cellEl) cellEl.style.backgroundColor = cellBg;

                            return `<div class="d-flex justify-content-center align-items-center w-100">
                                <button type="button" class="toa-moq-btn btn btn-link p-0 border-0 text-dark fw-semibold"
                                    data-sku="${sku}" title="${escapeHtmlAttr(cellTip)}">${display}</button>
                            </div>`;
                        }
                    },
                    {
                        title: "DOA",
                        field: "Date of Appr",
                        width: 80,
                        minWidth: 72,
                        headerTooltip: canEditDoa
                            ? "Approval (needs to be ordered within 15 days max) - click to edit"
                            : "Approval (needs to be ordered within 15 days max)",
                        sorter: "date",
                        sorterParams: { format: "YYYY-MM-DD", alignEmptyValues: "bottom" },
                        editor: canEditDoa ? "date" : false,
                        cellEdited: function (cell) {
                            saveLinkUpdate(cell, cell.getValue());
                        },
                        formatter: function (cell) {
                            const value = cell.getValue() || "";
                            let displayText = "-";
                            let bgColor = "";
                            const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

                            if (value) {
                                let d;
                                const parts = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
                                if (parts) {
                                    d = new Date(parseInt(parts[1], 10), parseInt(parts[2], 10) - 1, parseInt(parts[3], 10));
                                } else {
                                    d = new Date(value);
                                }
                                if (!isNaN(d.getTime())) {
                                    displayText = `${d.getDate()} ${monthNames[d.getMonth()]}`;
                                }

                                const today = new Date();
                                today.setHours(0, 0, 0, 0);
                                d.setHours(0, 0, 0, 0);
                                const diffTime = today - d;
                                const daysDiff = Math.floor(diffTime / (1000 * 60 * 60 * 24));

                                if (daysDiff >= 14) {
                                    bgColor = "color:red; font-weight:700;";
                                } else if (daysDiff >= 7) {
                                    bgColor = "color:#FFC106; font-weight:700;";
                                }
                            }

                            return `<span style="min-width:52px; display:inline-block; ${bgColor}">${displayText}</span>`;
                        }
                    },
                    {
                        title: "Days",
                        field: "doa_days",
                        width: 56,
                        minWidth: 48,
                        hozAlign: "center",
                        headerTooltip: "Days since Date of Approval (DOA)",
                        sorter: function (a, b, aRow, bRow) {
                            const av = getDaysSinceDoa(aRow.getData());
                            const bv = getDaysSinceDoa(bRow.getData());
                            return (av == null ? -1 : av) - (bv == null ? -1 : bv);
                        },
                        formatter: function (cell) {
                            const days = getDaysSinceDoa(cell.getRow().getData());
                            if (days === null) return '<span class="text-muted">-</span>';
                            let style = "";
                            if (days >= 14) style = "color:red;font-weight:700;";
                            else if (days >= 7) style = "color:#FFC106;font-weight:700;";
                            return `<span style="${style}">${days}</span>`;
                        }
                    },
                    {
                        title: "Supplier",
                        field: "Supplier",
                        width: 72,
                        minWidth: 56,
                        maxWidth: 96,
                        widthGrow: 0,
                        hozAlign: "center",
                        formatter: function (cell) {
                            // Supplier colour fills the whole cell background (not a text pill).
                            const v = String(cell.getValue() || '').trim();
                            const colors = toaSupplierColors(v);
                            const el = cell.getElement();
                            if (el) {
                                el.style.backgroundColor = colors ? colors.bg : '';
                                el.style.color = colors ? colors.text : '';
                            }
                            if (!v) return '<span class="text-muted">—</span>';
                            const full = toNameCase(v);
                            return `<span style="font-weight:700;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${escapeHtmlAttr(full)}">${escapeHtml(toaSupplierFirstName(v))}</span>`;
                        }
                    },
                    {
                        title: "Category",
                        field: "Category",
                        width: 120,
                        minWidth: 90,
                        headerTooltip: "Category (per SKU, or from supplier when not set)",
                        formatter: function (cell) {
                            const v = (cell.getValue() || "").trim();
                            return v ? v : '<span class="text-muted">—</span>';
                        }
                    },
                    {
                        title: "Suppliers",
                        field: "category_supplier_count",
                        width: 72,
                        minWidth: 56,
                        hozAlign: "center",
                        headerTooltip: "Suppliers in this category — click count to view all",
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const cat = (row.Category || "").trim();
                            if (!cat) {
                                return '<span class="text-muted">0</span>';
                            }
                            const count = parseInt(cell.getValue(), 10);
                            if (!Number.isFinite(count)) {
                                return '<span class="text-muted">0</span>';
                            }
                            const catEsc = escapeHtmlAttr(cat);
                            return `<button type="button" class="btn btn-link btn-sm p-0 border-0 toa-supplier-cat-btn toa-supplier-count" data-category="${catEsc}" title="View ${count} supplier(s) in ${catEsc}">${count}</button>`;
                        }
                    },
                    {
                        // Merged PKG + QC column: one icon opens the combined "Packaging & QC" modal.
                        title: "PKG/QC",
                        field: "pkg_view",
                        hozAlign: "center",
                        vertAlign: "middle",
                        width: 70,
                        minWidth: 60,
                        headerSort: false,
                        headerTooltip: "Packaging / design / CDR details + Issues, IR, Amz., LMP & Review",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent) {
                                return '<span class="text-muted small">—</span>';
                            }
                            const pkgMissing = toaPkgDataMissing(row);
                            const qcMissing = toaQcDataMissing(row);
                            const parts = [];
                            if (pkgMissing) parts.push('packaging');
                            if (qcMissing) parts.push('QC');
                            const tip = parts.length
                                ? ('View packaging & QC details — missing: ' + parts.join(', '))
                                : 'View packaging & QC details';
                            return toaSearchIconHtml(
                                pkgMissing || qcMissing,
                                tip,
                                'toa-pkg-view-btn'
                            );
                        },
                        cellClick: function(e, cell) {
                            if (e.target.closest(".toa-pkg-view-btn")) {
                                const tRow = cell.getRow();
                                const row = tRow.getData();
                                if (row.is_parent) return;
                                openPkgModal(row, tRow);
                            }
                        }
                    },
                    {
                        title: "Item Pkg.",
                        field: "instructions_item_pkg",
                        visible: false,
                        width: 70,
                        minWidth: 60,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Packaging instruction for a single unit",
                        formatter: function (cell) {
                            return renderToaDataDotCell(cell, "instructions_item_pkg", { requireProductId: true });
                        }
                    },
                    {
                        title: "Instr Carton",
                        field: "ctn_instructions",
                        visible: false,
                        width: 70,
                        minWidth: 60,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Packaging instructions for carton",
                        formatter: function (cell) {
                            return renderToaDataDotCell(cell, "ctn_instructions", { requireProductId: true });
                        }
                    },
                    {
                        title: "Design Instr.",
                        field: "packing_instructions",
                        visible: false,
                        width: 70,
                        minWidth: 60,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Instructions for single unit box design",
                        formatter: function (cell) {
                            return renderToaDataDotCell(cell, "packing_instructions");
                        }
                    },
                    {
                        title: "Design Instr Carton",
                        field: "instructions_carton_design",
                        visible: false,
                        width: 70,
                        minWidth: 60,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Design instructions for carton",
                        formatter: function (cell) {
                            return renderToaDataDotCell(cell, "instructions_carton_design", { requireProductId: true });
                        }
                    },
                    {
                        title: "CDR",
                        field: "packing_cdr_path",
                        visible: false,
                        width: 70,
                        minWidth: 60,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Coral draw files for inner and carton box",
                        formatter: function (cell) {
                            return renderToaDataDotCell(cell, "packing_cdr_path");
                        }
                    },
                    {
                        title: "Issues",
                        field: "issues",
                        visible: false,
                        width: 70,
                        minWidth: 60,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Previous issue that needs to be rectified in the next purchase",
                        formatter: function (cell) {
                            return renderToaDataDotCell(cell, "issues");
                        }
                    },
                    {
                        title: "IR",
                        field: "Reviews",
                        visible: false,
                        width: 90,
                        minWidth: 70,
                        hozAlign: "center",
                        vertAlign: "middle",
                        headerSort: false,
                        headerTooltip: "Improvement Required",
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent) {
                                return '<span class="text-muted small">—</span>';
                            }
                            const hasData = String(row.issues || "").trim() !== "";
                            if (hasData) {
                                return `<button type="button" class="btn btn-sm btn-link p-0 toa-qc-issue-btn" title="View improvement / QC issues">
                                    <img src="{{ asset('assets/images/improvement.png') }}" alt="Issues" style="width:24px;height:24px;object-fit:contain;">
                                </button>`;
                            }
                            return `<button type="button" class="btn btn-sm btn-link p-0 toa-qc-issue-btn" title="No issues recorded — view / add">
                                <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#dc3545;"></span>
                            </button>`;
                        },
                        cellClick: function (e, cell) {
                            if (e.target.closest(".toa-qc-issue-btn")) {
                                const row = cell.getRow().getData();
                                if (row.is_parent) return;
                                openQcIssueModal(row.SKU || "");
                            }
                        }
                    },
                    {
                        title: "Rating",
                        field: "rating",
                        width: 62,
                        minWidth: 56,
                        hozAlign: "center",
                        headerSort: true,
                        sorter: "number",
                        headerTooltip: "Amazon rating (review count below)",
                        formatter: function(cell) {
                            const rating = cell.getValue();
                            const rowData = cell.getRow().getData();
                            const reviews = rowData.reviews || 0;
                            if (!rating || rating === 0) {
                                return '<span style="color: #6c757d;">-</span>';
                            }
                            let ratingColor = '';
                            const ratingVal = parseFloat(rating);
                            if (ratingVal < 3) ratingColor = '#a00211';
                            else if (ratingVal >= 3 && ratingVal <= 3.5) ratingColor = '#ffc107';
                            else if (ratingVal >= 3.51 && ratingVal <= 3.99) ratingColor = '#3591dc';
                            else if (ratingVal >= 4 && ratingVal <= 4.5) ratingColor = '#28a745';
                            else ratingColor = '#e83e8c';
                            const reviewColor = reviews < 4 ? '#a00211' : '#6c757d';
                            return `<div style="display: flex; flex-direction: column; align-items: center; gap: 2px;">
                                <span style="color: ${ratingColor}; font-weight: 600;"><i class="fa fa-star"></i> ${parseFloat(rating).toFixed(1)}</span>
                                <span style="font-size: 11px; color: ${reviewColor}; font-weight: 600;" title="${parseInt(reviews).toLocaleString()} reviews">${parseInt(reviews).toLocaleString()}</span>
                            </div>`;
                        },
                        width: 80
                    },
                    {
                        title: "LMP",
                        field: "lmp_price",
                        visible: false,
                        hozAlign: "center",
                        headerSort: true,
                        headerTooltip: "Lowest market price and competition product links",
                        width: 100,
                        formatter: function (cell) {
                            const rowData = cell.getRow().getData();
                            if (rowData.is_parent) {
                                return '<span class="text-muted">—</span>';
                            }

                            const lmpPrice = cell.getValue();
                            const sku = rowData.SKU || "";
                            const totalCompetitors = parseInt(rowData.lmp_entries_total, 10) || 0;
                            const lmpLink = rowData.lmp_link || "";

                            if (!lmpPrice && totalCompetitors === 0) {
                                return '<span style="color: #999;">N/A</span>';
                            }

                            let html = '<div style="display:flex;flex-direction:column;align-items:center;gap:4px;">';

                            if (lmpPrice) {
                                const priceFormatted = "$" + parseFloat(lmpPrice).toFixed(2);
                                if (lmpLink) {
                                    html += `<a href="${escapeHtmlAttr(lmpLink)}" target="_blank" rel="noopener"
                                        style="color:#28a745;font-weight:600;font-size:14px;text-decoration:none;"
                                        title="Lowest competitor link">${priceFormatted}</a>`;
                                } else {
                                    html += `<span style="color:#28a745;font-weight:600;font-size:14px;">${priceFormatted}</span>`;
                                }
                            }

                            if (totalCompetitors > 0) {
                                html += `<a href="#" class="toa-view-lmp-competitors" data-sku="${escapeHtmlAttr(sku)}"
                                    style="color:#007bff;text-decoration:none;cursor:pointer;font-size:11px;">
                                    <i class="fa fa-eye"></i> View ${totalCompetitors}
                                </a>`;
                            }

                            html += "</div>";
                            return html;
                        }
                    },
                    {
                        title: "Review",
                        field: "Review",
                        visible: false,
                        formatter: function(cell){
                            const data = cell.getRow().getData();
                            if(data.has_review){
                                return `<button class="btn btn-sm btn-outline-info review-btn" data-action="view"><i class="fas fa-eye"></i> View</button>`;
                            } else {
                                return `<button class="btn btn-sm btn-outline-dark review-btn" data-action="review"><i class="fas fa-plus"></i> Review</button>`;
                            }
                        }
                    },
                    {
                        title: "C link",
                        field: "Clink",
                        headerTooltip: "Comparison link",
                        // Green dot when a link is available (click opens it); empty cell otherwise.
                        formatter: function (cell) {
                            const url = String(cell.getValue() || "").trim();
                            if (!url) return "";
                            return `<a href="${escapeHtmlAttr(url)}" target="_blank" rel="noopener noreferrer"
                                class="toa-bl-dot-link" title="${escapeHtmlAttr(url)}" aria-label="Open comparison link">
                                <span class="toa-bl-dot"></span>
                            </a>`;
                        },
                        editor: "input",
                        hozAlign: "center",
                        cellEdited: function(cell) {
                            saveLinkUpdate(cell, cell.getValue());
                        }
                    },
                    {
                        title: "CD",
                        field: "cd_view",
                        hozAlign: "center",
                        headerSort: false,
                        headerTooltip: "Comparison Data",
                        width: 60,
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            if (row.is_parent) {
                                return '<span class="text-muted">—</span>';
                            }

                            const hasSheet = !!row.has_sheet_data;
                            const clink = String(row.clink || row.Clink || '').trim();
                            const clinkIsSheet = !!row.clink_is_sheet || /^https?:\/\/(docs|sheets)\.google\.com\/spreadsheets/i.test(clink);
                            const sharedFrom = row.sheet_sku && row.sheet_sku !== row.SKU ? row.sheet_sku : '';
                            const title = hasSheet
                                ? (sharedFrom
                                    ? `View/edit shared comparison sheet (latest from ${sharedFrom})`
                                    : 'View/edit comparison sheet')
                                : (clinkIsSheet ? 'Load comparison sheet from C link' : 'View comparison data');
                            const color = hasSheet ? '#16a34a' : (clinkIsSheet ? '#d97706' : '#2563eb');

                            return `<div class="toa-cd-cell" role="button" tabindex="0" aria-label="${escapeHtmlAttr(title)}">
                                <i class="mdi mdi-magnify" style="font-size:18px;color:${color};line-height:1;"></i>
                            </div>`;
                        },
                        cellMouseEnter: function (e, cell) {
                            showToaCdHover(e, cell.getRow().getData(), cell.getElement());
                        },
                        cellMouseLeave: function (e, cell) {
                            hideToaCdHover(cell.getElement());
                        },
                        cellClick: function (e, cell) {
                            e.preventDefault();
                            e.stopPropagation();
                            openToaComparisonCd(cell.getRow().getData());
                        },
                    },
                    {
                        title: "Adv date",
                        field: "Adv date",
                        visible: false,
                        formatter: function (cell) {
                            const value = cell.getValue() || "";
                            const rowData = cell.getRow().getData();

                            const html = `
                                <div style="display: flex; flex-direction: column; align-items: flex-start;">
                                    <input type="date" class="form-control form-control-sm adv_date_input" value="${value}" style="width:100%; min-width:140px; max-width:145px;">
                                </div>
                            `;

                            setTimeout(() => {
                                const input = cell.getElement().querySelector(".adv_date_input");
                                if (input) {
                                    input.addEventListener("change", function () {
                                        const newValue = this.value;
                                        saveLinkUpdate(cell, newValue);
                                    });
                                }
                            }, 10);

                            return html;
                        }
                    },
                    {
                        title: "Stage",
                        field: "stage",
                        width: 72,
                        minWidth: 60,
                        hozAlign: "center",
                        accessor: row => row?.["stage"] ?? null,
                        headerSort: false,
                        formatter: function(cell, formatterParams, onRendered) {
                            const value = cell.getValue() ?? '';
                            const rowData = cell.getRow().getData();

                            const STAGE_META = {
                                "":                 { label: "Select",   color: "#adb5bd" },
                                "appr_req":         { label: "Appr. Req", color: "#6f42c1" },
                                "mip":              { label: "MIP",       color: "#0d6efd" },
                                "r2s":              { label: "R2S",       color: "#198754" },
                                "transit":          { label: "Transit",   color: "#fd7e14" },
                                "all_good":         { label: "😊 All Good", color: "#20c997" },
                                "to_order_analysis":{ label: "Order",   color: "#ffc107" },
                            };
                            const meta = STAGE_META[value] || STAGE_META[""];

                            const html = `
                                <div class="nrp-dot-cell position-relative d-flex justify-content-center align-items-center w-100" aria-label="${escapeHtmlAttr(meta.label)}">
                                    <span class="nrp-status-dot" style="background-color:${meta.color};" aria-hidden="true"></span>
                                    <span class="purchase-hover-tip-badge">${escapeHtmlAttr(meta.label)}</span>
                                    <select class="form-select form-select-sm editable-select position-absolute top-0 start-0 w-100 h-100"
                                        data-type="Stage"
                                        data-sku='${rowData["SKU"]}'
                                        data-parent='${rowData["Parent"]}'
                                        style="opacity:0;cursor:pointer;"
                                        aria-label="Stage: ${escapeHtmlAttr(meta.label)}">
                                        <option value="">Select</option>
                                        <option value="mip" ${value === 'mip' ? 'selected' : ''}>MIP</option>
                                        <option value="r2s" ${value === 'r2s' ? 'selected' : ''}>R2S</option>
                                        <option value="transit" ${value === 'transit' ? 'selected' : ''}>Transit</option>
                                        <option value="all_good" ${value === 'all_good' ? 'selected' : ''}>😊 All Good</option>
                                        <option value="to_order_analysis" ${value === 'to_order_analysis' ? 'selected' : ''}>Order</option>
                                    </select>
                                </div>`;
                            if (onRendered) onRendered(function() {
                                const el = cell.getElement().querySelector('select');
                                if (el) el.value = value;
                            });
                            return html;
                        }
                    },
                    {
                        title: "NRP",
                        field: "nr",
                        headerTooltip: "Required / not required / later",
                        minWidth: 52,
                        hozAlign: "center",
                        accessor: row => {
                            const val = row?.["nr"];
                            // Return null/undefined as empty string, but preserve actual values
                            if (val === null || val === undefined) return '';
                            // Convert to string and normalize
                            const strVal = String(val);
                            const normalized = strVal.trim().toUpperCase();
                            // Return normalized value (even if empty string)
                            return normalized;
                        },
                        headerSort: false,
                        formatter: function(cell, formatterParams, onRendered) {
                            const rowData = cell.getRow().getData();
                            let value = cell.getValue();
                            if (value === null || value === undefined || value === '') value = rowData["nr"];
                            if (value === null || value === undefined) value = ''; else value = String(value).trim().toUpperCase();
                            if (!value || value === '') value = 'REQ';
                            if (value !== 'REQ' && value !== 'NR' && value !== 'LATER') value = 'REQ';
                            const sku = rowData["SKU"] || '', parent = rowData["Parent"] || '';
                            let dotColor = '#22c55e';
                            let tip = 'REQ';
                            if (value === 'NR') {
                                dotColor = '#dc3545';
                                tip = '2BDC';
                            } else if (value === 'LATER') {
                                dotColor = '#facc15';
                                tip = 'LATER';
                            }
                            const tipLabel = `${tip} (click to change)`;
                            const tipEsc = escapeHtmlAttr(tipLabel);
                            const html = `
                                <div class="nrp-dot-cell position-relative d-flex justify-content-center align-items-center w-100" aria-label="${tipEsc}">
                                    <span class="nrp-status-dot" style="background-color:${dotColor};" aria-hidden="true"></span>
                                    <span class="purchase-hover-tip-badge">${escapeHtmlAttr(tip)}</span>
                                    <select class="form-select form-select-sm editable-select nrp-nr-select position-absolute top-0 start-0 w-100 h-100"
                                        data-type="NR" data-sku='${sku}' data-parent='${parent}'
                                        aria-label="NRP: ${tip}">
                                        <option value="REQ" ${value === 'REQ' ? 'selected' : ''}>REQ</option>
                                        <option value="NR" ${value === 'NR' ? 'selected' : ''}>2BDC</option>
                                        <option value="LATER" ${value === 'LATER' ? 'selected' : ''}>LATER</option>
                                    </select>
                                </div>`;
                            if (onRendered) onRendered(function() {
                                const el = cell.getElement().querySelector('select');
                                if (el) el.value = value;
                            });
                            return html;
                        }
                    },
                    {
                        title: "CL",
                        field: "pre_order_checklist_status",
                        width: 64,
                        hozAlign: "center",
                        headerSort: false,
                        download: false,
                        headerTooltip: "Pre-Order checklist before ORDER — click magnify to open",
                        formatter: toaClFormatter,
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            openToaClModal('single', [cell.getRow()]);
                        }
                    },
                    {
                        title: "TM",
                        field: "_tm",
                        width: 56,
                        minWidth: 50,
                        hozAlign: "center",
                        headerSort: false,
                        download: false,
                        headerTooltip: "Assign a task (Sruti → Jack) for this SKU / supplier",
                        formatter: function (cell) {
                            if (!isToaSelectableRow(cell.getRow())) {
                                return '<span class="text-muted">-</span>';
                            }
                            return '<button type="button" class="toa-tm-btn" title="Assign task (Sruti → Jack)" aria-label="Assign task">TM</button>';
                        },
                        cellClick: function (e, cell) {
                            if (e && e.stopPropagation) e.stopPropagation();
                            if (!isToaSelectableRow(cell.getRow())) return;
                            openToaTmModal(cell.getRow().getData());
                        },
                    },
                    {
                        // Action column — opens the shared bulk-edit modal.
                        // Targets = {clicked row} ∪ {checkbox-selected rows},
                        // so a single click works for one row OR for many.
                        title: "Action",
                        field: "_action",
                        hozAlign: "center",
                        headerSort: false,
                        download: false,
                        width: 72,
                        minWidth: 64,
                        frozen: true,
                        headerTooltip: "Edit Supplier / Executive / Stage for this row (or all selected rows)",
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const sku = (row.SKU || '').toString().replace(/"/g, '&quot;');
                            return '<button type="button" class="toa-row-action-btn" ' +
                                'data-sku="' + sku + '" title="Edit this row (or all selected rows)">' +
                                '<i class="mdi mdi-square-edit-outline"></i></button>';
                        },
                        cellClick: function (e, cell) {
                            if (!e.target.closest('.toa-row-action-btn')) return;
                            e.stopPropagation();
                            e.preventDefault();
                            openToaActionModal(cell.getRow());
                        },
                        cellMouseDown: function (e, cell) {
                            if (!e.target.closest('.toa-row-action-btn')) return;
                            e.stopPropagation();
                        }
                    },
                ],
                ajaxResponse: (url, params, response) => {
                    let data = response.data;
                    if (Array.isArray(response.month_window)) {
                        toaMonthWindow = response.month_window;
                    }

                    // Backend already returns the Forecast yellow cohort only; do not drop MIP (or other) stage
                    // rows here — Forecast star count (e.g. 146) can include stage=mip when pipeline qty is still empty.
                    let filtered = data.filter(item => {
                        let isParent = item.SKU && item.SKU.startsWith("PARENT");
                        return !isParent;
                    });

                    uniqueSuppliers = [...new Set(filtered.map(item => item.Supplier))].filter(Boolean);

                    return filtered;
                },
            });

            function isToaSelectableRow(row) {
                const sku = String((row.getData && row.getData().SKU) || '').trim();
                return sku && !sku.startsWith('PARENT');
            }

            // TM column: open the shared quick-task side panel pre-filled with
            // Group = row supplier, Assignor = Sruti, Assignee = Jack.
            function findToaTmUserId(needles) {
                try {
                    const el = document.getElementById('quick-assignee-users-data');
                    const users = el ? JSON.parse(el.textContent || '[]') : [];
                    const hit = users.find(function (u) {
                        const name = String(u.name || '').toLowerCase();
                        return needles.some(function (n) { return name.indexOf(n) !== -1; });
                    });
                    return hit ? hit.id : 0;
                } catch (e) {
                    return 0;
                }
            }

            function openToaTmModal(rowData) {
                if (typeof window.openQuickTaskForm !== 'function') {
                    alert('Task Manager form is not available on this page.');
                    return;
                }
                const supplier = String((rowData && rowData.Supplier) || '').trim();
                const srutiId = findToaTmUserId(['sruti', 'sruthi']);
                const jackId = findToaTmUserId(['jack']);
                window.openQuickTaskForm({
                    group: supplier,
                    assignorId: srutiId || undefined,
                    assigneeIds: jackId ? [jackId] : [],
                    referenceLink: window.location.origin + window.location.pathname
                });
                setTimeout(function () {
                    const t = document.getElementById('quick_title');
                    if (t) t.focus();
                }, 350);
            }

            function getToaActiveSelectedRows() {
                if (!table) return [];
                const activeSet = new Set(table.getRows('active'));
                return dedupeToaRows((table.getSelectedRows() || []).filter(function (row) {
                    return activeSet.has(row);
                }));
            }

            function pruneToaSelectionToActive() {
                if (!table) return;
                const activeSet = new Set(table.getRows('active'));
                (table.getSelectedRows() || []).forEach(function (row) {
                    if (!activeSet.has(row)) {
                        row.deselect();
                    }
                });
                toaBulkSelectionCache = getToaActiveSelectedRows();
                updateToaBulkEditBadge();
            }

            let toaBulkSelectionCache = [];
            let toaActionPendingTargets = null;
            const toaActionModalState = { currentRows: [], bsModal: null, initialized: false, applyCompleted: false };

            function restoreToaRowSelection(rows) {
                if (!table || !rows || !rows.length) return;
                rows.forEach(function (row) {
                    if (row && isToaSelectableRow(row)) {
                        row.select();
                    }
                });
            }

            function syncToaBulkEditUiFromModalTargets() {
                if (!toaActionModalState.currentRows.length) return;
                restoreToaRowSelection(toaActionModalState.currentRows);
                toaBulkSelectionCache = dedupeToaRows(toaActionModalState.currentRows);
                updateToaBulkEditBadge();
            }

            function openToaActionModal(clickedRow) {
                if (!clickedRow || !toaActionModalState.initialized || !toaActionModalState.bsModal) return;

                const sku = String(clickedRow.getData().SKU || '').trim();
                toaActionModalState.currentRows = (toaActionPendingTargets && toaActionPendingTargets.length)
                    ? toaActionPendingTargets
                    : getToaBulkTargetRows(sku, [clickedRow]);
                toaActionPendingTargets = null;
                toaActionModalState.applyCompleted = false;
                toaBulkSelectionCache = dedupeToaRows(toaActionModalState.currentRows);

                const $supplierSel = $('#toa-action-supplier');
                const $execSel = $('#toa-action-executive');
                const $stageSel = $('#toa-action-stage');
                const $countEl = $('#toa-action-target-count');
                const $skusEl = $('#toa-action-target-skus');

                resetToaActionModalFields();

                const skuList = toaActionModalState.currentRows.map(function (r) { return r.getData().SKU; })
                    .filter(Boolean);
                $countEl.text(toaActionModalState.currentRows.length);
                $skusEl.text(skuList.length <= 6
                    ? skuList.join(', ')
                    : skuList.slice(0, 6).join(', ') + ' (+' + (skuList.length - 6) + ' more)');

                if (canEditDoa && toaActionModalState.currentRows.length === 1) {
                    const d = toaActionModalState.currentRows[0].getData();
                    $('#toa-action-doa').val(toaDateInputValue(d['Date of Appr']));
                }

                syncToaBulkEditUiFromModalTargets();
                toaActionModalState.bsModal.show();
                setTimeout(syncToaBulkEditUiFromModalTargets, 0);
                requestAnimationFrame(syncToaBulkEditUiFromModalTargets);
            }

            function updateToaBulkEditBadge() {
                toaRefitTable(); // the bulk-edit bar above the grid shows/hides and shifts it
                const badge = document.getElementById('toa-bulk-edit-badge');
                const countEl = document.getElementById('toa-bulk-edit-count');
                if (!badge || !countEl) return;
                const modalEl = document.getElementById('toaActionModal');
                const modalOpen = modalEl && modalEl.classList.contains('show');
                let n = getToaActiveSelectedRows().length;
                if (modalOpen && toaActionModalState.currentRows.length) {
                    n = toaActionModalState.currentRows.length;
                }
                if (n > 0) {
                    badge.classList.remove('d-none');
                    badge.classList.add('d-flex');
                    countEl.textContent = n + ' selected';
                } else {
                    badge.classList.add('d-none');
                    badge.classList.remove('d-flex');
                }
            }

            function dedupeToaRows(rows) {
                const seen = new Set();
                return (rows || []).filter(function (r) {
                    if (!isToaSelectableRow(r)) return false;
                    const sku = String(r.getData().SKU || '').trim();
                    if (!sku || seen.has(sku)) return false;
                    seen.add(sku);
                    return true;
                });
            }

            /** Checkbox-selected rows; keeps multi-select when focus moves to Action edit (forecast pattern). */
            function getToaBulkTargetRows(primarySku, extraRows) {
                const merged = dedupeToaRows([
                    ...(toaBulkSelectionCache || []),
                    ...getToaActiveSelectedRows(),
                    ...(extraRows || [])
                ]);
                if (merged.length > 0) return merged;

                if (primarySku) {
                    const row = table.searchRows('SKU', '=', primarySku)[0];
                    if (row && isToaSelectableRow(row)) return [row];
                }
                return [];
            }

            function postStageUpdate(sku, parent, value) {
                return new Promise(function (resolve, reject) {
                    $.post('/update-forecast-data', {
                        sku: sku,
                        parent: parent || '',
                        column: 'Stage',
                        value: value,
                        _token: $('meta[name="csrf-token"]').attr('content')
                    }).done(function (res) {
                        if (res && res.success) resolve(res);
                        else reject(new Error((res && res.message) ? res.message : 'Save failed'));
                    }).fail(function () { reject(new Error('Network error')); });
                });
            }

            function toaTodayIsoDate() {
                const d = new Date();
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return y + '-' + m + '-' + day;
            }

            async function applyStageToRow(row, stageVal) {
                const d = row.getData();
                const sku = String(d.SKU || '').trim();
                const parent = String(d.Parent || '').trim();
                const prevStage = String(d.stage || '').trim().toLowerCase();
                const moq = parseInt(d.approved_qty, 10) || 0;
                if (!moq) return { ok: false, skippedMoq: true, sku: sku };
                try {
                    await postStageUpdate(sku, parent, stageVal);
                    const rowPatch = { stage: stageVal };
                    if (stageVal === 'to_order_analysis' && prevStage === 'appr_req') {
                        rowPatch['Date of Appr'] = toaTodayIsoDate();
                    }
                    // Order → MIP: autofill Adv date (today) when blank; persist + pass to MIP insert.
                    let advDateForMip = String(d['Adv date'] || '').trim();
                    const fromOrder = !prevStage || prevStage === 'to_order_analysis' || prevStage === 'order';
                    if (stageVal === 'mip' && fromOrder && !advDateForMip) {
                        advDateForMip = toaTodayIsoDate();
                        rowPatch['Adv date'] = advDateForMip;
                        try {
                            await applyLinkColumnToRows([row], 'Adv date', advDateForMip);
                        } catch (e) { /* still try MIP insert with stamped date */ }
                    }
                    if (stageVal === 'mip') {
                        const insertRes = await fetch('/mfrg-progresses/insert', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                parent: d.Parent || '',
                                sku: d.SKU || '',
                                order_qty: d.approved_qty || '',
                                supplier: d.Supplier || '',
                                adv_date: advDateForMip || d['Adv date'] || ''
                            })
                        }).then(function (r) { return r.json(); });
                        if (insertRes.success) {
                            row.delete();
                            return { ok: true, deleted: true, sku: sku };
                        }
                        row.update(rowPatch, true);
                        if (rowPatch['Date of Appr'] || rowPatch['Adv date']) row.reformat();
                        return { ok: false, error: insertRes.message || 'insert failed', sku: sku };
                    }
                    row.update(rowPatch, true);
                    if (rowPatch['Date of Appr']) {
                        row.reformat();
                        updateCounts();
                    }
                    return { ok: true, sku: sku };
                } catch (e) {
                    return { ok: false, error: e.message || 'error', sku: sku };
                }
            }

            async function applyStageToRows(rows, stageVal) {
                const skippedMoq = [];
                const failed = [];
                let ok = 0;
                for (let i = 0; i < rows.length; i++) {
                    const res = await applyStageToRow(rows[i], stageVal);
                    if (res.skippedMoq) skippedMoq.push(res.sku);
                    else if (res.ok) ok++;
                    else failed.push(res.sku + (res.error ? ': ' + res.error : ''));
                }
                return { ok: ok, failed: failed, skippedMoq: skippedMoq };
            }

            async function applyMoqToRows(rows, moqVal) {
                const num = parseInt(moqVal, 10);
                if (isNaN(num) || num < 0) {
                    throw new Error('MOQ must be a non-negative number');
                }
                const failed = [];
                let ok = 0;
                for (let i = 0; i < rows.length; i++) {
                    const d = rows[i].getData();
                    const sku = String(d.SKU || '').trim();
                    if (!sku || sku.startsWith('PARENT')) continue;
                    try {
                        await saveToaMoq(d, num);
                        rows[i].update({ approved_qty: num }, true);
                        ok++;
                    } catch (e) {
                        failed.push(sku + ': ' + (e.message || 'error'));
                    }
                }
                updateCounts();
                return { ok: ok, failed: failed };
            }

            async function applyNrpToRows(rows, nrpVal) {
                const value = String(nrpVal || '').trim().toUpperCase();
                const failed = [];
                let ok = 0;
                for (let i = 0; i < rows.length; i++) {
                    const row = rows[i];
                    const d = row.getData();
                    const sku = String(d.SKU || '').trim();
                    if (!sku || sku.startsWith('PARENT')) continue;
                    try {
                        await new Promise(function (resolve, reject) {
                            updateForecastField({
                                sku: d.SKU,
                                parent: d.Parent || '',
                                column: 'NR',
                                value: value
                            }, function () {
                                row.update({ nr: value }, true);
                                row.reformat();
                                resolve();
                            }, function () {
                                reject(new Error('save failed'));
                            });
                        });
                        ok++;
                    } catch (e) {
                        failed.push(sku + ': ' + (e.message || 'error'));
                    }
                }
                return { ok: ok, failed: failed };
            }

            async function applyLinkColumnToRows(rows, column, value) {
                const failed = [];
                let ok = 0;
                const fieldMap = {
                    'Date of Appr': 'Date of Appr',
                    'Adv date': 'Adv date',
                    'Clink': 'Clink',
                    'Sourcing': 'Sourcing',
                    'Reviews': 'Reviews'
                };
                const dataField = fieldMap[column] || column;
                const csrf = document.querySelector('meta[name="csrf-token"]').content;

                for (let i = 0; i < rows.length; i++) {
                    const row = rows[i];
                    const d = row.getData();
                    const sku = String(d.SKU || '').trim();
                    if (!sku || sku.startsWith('PARENT')) continue;
                    const payload = {
                        sku: sku,
                        parent: d.Parent || '',
                        column: column,
                        value: value,
                        sku_only: true,
                    };
                    if (column === 'Reviews') payload.parent = d.Parent || '';
                    try {
                        const res = await fetch('/update-link', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify(payload)
                        });
                        const data = await res.json();
                        if (!res.ok || !data.success) {
                            throw new Error(data.message || 'Save failed');
                        }
                        row.update({ [dataField]: (column === 'Sourcing' && data.value != null) ? data.value : value }, true);
                        if (column === 'Date of Appr') row.reformat();
                        ok++;
                    } catch (e) {
                        failed.push(sku + ': ' + (e.message || 'error'));
                    }
                }
                if (column === 'Date of Appr' || column === 'approved_qty') updateCounts();
                return { ok: ok, failed: failed };
            }

            async function applyDataFieldToRows(rows, fieldKey, text) {
                const skipped = [];
                const failed = [];
                let ok = 0;
                for (let i = 0; i < rows.length; i++) {
                    const row = rows[i];
                    const d = row.getData();
                    const sku = String(d.SKU || '').trim();
                    if (!d.product_master_id) {
                        if (sku) skipped.push(sku);
                        continue;
                    }
                    try {
                        const saved = await saveToaDataField(fieldKey, d, text);
                        row.update({ [fieldKey]: saved }, true);
                        ok++;
                    } catch (e) {
                        failed.push(sku + ': ' + (e.message || 'error'));
                    }
                }
                return { ok: ok, skipped: skipped, failed: failed };
            }

            // Bulk Edit → "Add category": saves into the existing `categories` table
            // (same endpoint as the Category list page) and selects it in the dropdown.
            function toaAddCategoryMsg(text, isError) {
                const $m = $('#toa-add-category-msg');
                if (!text) { $m.hide().text(''); return; }
                $m.text(text).removeClass('text-danger text-success').addClass(isError ? 'text-danger' : 'text-success').show();
            }

            function toaAddCategoryClose() {
                $('#toa-add-category-box').hide();
                $('#toa-add-category-name').val('');
            }

            $(document).on('click', '#toa-add-category-toggle', function () {
                toaAddCategoryMsg('');
                $('#toa-add-category-box').toggle();
                if ($('#toa-add-category-box').is(':visible')) {
                    $('#toa-add-category-name').trigger('focus');
                }
            });

            $(document).on('click', '#toa-add-category-cancel', function () {
                toaAddCategoryClose();
                toaAddCategoryMsg('');
            });

            $(document).on('keydown', '#toa-add-category-name', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    $('#toa-add-category-save').trigger('click');
                }
            });

            $(document).on('click', '#toa-add-category-save', async function () {
                const $btn = $(this);
                const name = ($('#toa-add-category-name').val() || '').trim();
                if (!name) {
                    toaAddCategoryMsg('Enter a category name.', true);
                    return;
                }
                $btn.prop('disabled', true);
                toaAddCategoryMsg('');
                try {
                    const res = await fetch('{{ route('category.create') }}', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        },
                        body: JSON.stringify({ category_name: name })
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok || data.success === false) {
                        const msg = (data.errors && Object.values(data.errors).flat()[0]) || data.message || 'Could not add category.';
                        throw new Error(msg);
                    }
                    const savedName = String((data.category && data.category.name) || name).trim();
                    const $sel = $('#toa-action-category');
                    const exists = $sel.find('option').filter(function () {
                        return String(this.value).toLowerCase() === savedName.toLowerCase();
                    }).length > 0;
                    if (!exists) {
                        $sel.append(new Option(savedName, savedName, false, false));
                    }
                    $sel.val(savedName).trigger('change');
                    toaAddCategoryClose();
                    toaAddCategoryMsg('Category "' + savedName + '" added and selected.', false);
                } catch (err) {
                    toaAddCategoryMsg(err.message || 'Could not add category.', true);
                } finally {
                    $btn.prop('disabled', false);
                }
            });

            function resetToaActionModalFields() {
                toaAddCategoryClose();
                toaAddCategoryMsg('');
                const selectIds = ['#toa-action-supplier', '#toa-action-executive', '#toa-action-stage', '#toa-action-nrp', '#toa-action-category'];
                selectIds.forEach(function (sel) {
                    const $el = $(sel);
                    $el.val('');
                    if ($el.hasClass('select2-hidden-accessible')) {
                        $el.trigger('change');
                    }
                });
                $('#toa-action-moq, #toa-action-doa, #toa-action-clink, #toa-action-sourcing, #toa-action-reviews').val('');
            }

            function initToaActionSelect2Search() {
                const $modal = $('#toaActionModal');
                $modal.find('select.toa-action-select2').each(function () {
                    const $sel = $(this);
                    if ($sel.hasClass('select2-hidden-accessible')) {
                        return;
                    }
                    $sel.select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        dropdownParent: $modal,
                        placeholder: $sel.data('placeholder') || '— Keep current —',
                        allowClear: true,
                        minimumResultsForSearch: 0,
                    });
                });
            }

            function destroyToaActionSelect2Search() {
                $('#toaActionModal select.toa-action-select2').each(function () {
                    const $sel = $(this);
                    if ($sel.hasClass('select2-hidden-accessible')) {
                        $sel.select2('destroy');
                    }
                });
            }

            function toaActionHasAnyField() {
                const checks = [
                    '#toa-action-moq', '#toa-action-doa', '#toa-action-supplier', '#toa-action-category',
                    '#toa-action-executive', '#toa-action-nrp', '#toa-action-stage',
                    '#toa-action-clink', '#toa-action-sourcing', '#toa-action-reviews'
                ];
                return checks.some(function (sel) {
                    const el = document.querySelector(sel);
                    if (!el) return false;
                    return String(el.value || '').trim() !== '';
                });
            }

            function applySupplierToRows(rows, supplierName) {
                const skus = rows.map(function (r) { return (r.getData().SKU || '').trim().toUpperCase(); })
                    .filter(function (s) { return s && !s.startsWith('PARENT'); });
                if (skus.length === 0) {
                    return Promise.resolve({ ok: 0, skipped: rows.length });
                }
                return fetch('{{ route('to.order.analysis.bulk.supplier') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ skus: skus, supplier_name: supplierName })
                }).then(function (res) { return res.json(); }).then(function (res) {
                    if (!res || !res.success) {
                        throw new Error((res && res.message) ? res.message : 'Supplier update failed');
                    }
                    rows.forEach(function (row) {
                        row.update({ Supplier: supplierName }, true);
                    });
                    return { ok: skus.length, skipped: rows.length - skus.length, message: res.message };
                });
            }

            function applyCategoryToRows(rows, categoryName) {
                const skus = rows.map(function (r) { return (r.getData().SKU || '').trim().toUpperCase(); })
                    .filter(function (s) { return s && !s.startsWith('PARENT'); });
                if (skus.length === 0) {
                    return Promise.resolve({ ok: 0, skipped: rows.length, noSupplier: [], notFound: [] });
                }
                return fetch('{{ route('to.order.analysis.bulk.category') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ skus: skus, category: categoryName })
                }).then(function (res) { return res.json(); }).then(function (res) {
                    if (!res || !res.success) {
                        throw new Error((res && res.message) ? res.message : 'Category update failed');
                    }
                    const appliedSkus = new Set((res.applied_skus || []).map(function (s) {
                        return String(s || '').trim().toUpperCase();
                    }));
                    rows.forEach(function (row) {
                        const sku = (row.getData().SKU || '').trim().toUpperCase();
                        if (appliedSkus.has(sku)) {
                            row.update({ Category: categoryName }, true);
                        }
                    });
                    return {
                        ok: res.rows_succeeded || 0,
                        skipped: rows.length - skus.length,
                        noSupplier: res.skipped_no_supplier || 0,
                        notFound: res.skipped_supplier_not_found || 0,
                        message: res.message || ''
                    };
                });
            }

            function applyExecutiveToRows(rows, execValue) {
                const skus = rows.map(function (r) { return (r.getData().SKU || '').trim().toUpperCase(); })
                    .filter(function (s) { return s && !s.startsWith('PARENT'); });
                if (skus.length === 0) {
                    return Promise.resolve({ ok: 0, skipped: rows.length });
                }
                const execName = execValue === '__unassigned__' ? '' : execValue;
                return fetch('/to-order-analysis/bulk-update-exec', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ skus: skus, exec_name: execName })
                }).then(function (res) { return res.json(); }).then(function (res) {
                    if (!res || !res.success) {
                        throw new Error((res && res.message) ? res.message : 'Executive update failed');
                    }
                    rows.forEach(function (row) {
                        row.update({ Exec: execName || '' }, true);
                    });
                    return { ok: skus.length, skipped: rows.length - skus.length, message: res.message };
                });
            }

            window.QcIssueCol.attach(table);

            table.on("rowSelectionChanged", function(data, rows) {
                const modalEl = document.getElementById('toaActionModal');
                if (modalEl && modalEl.classList.contains('show') && toaActionModalState.currentRows.length) {
                    setTimeout(syncToaBulkEditUiFromModalTargets, 0);
                    return;
                }
                toaBulkSelectionCache = getToaActiveSelectedRows();
                updateToaBulkEditBadge();
            });

            // Snapshot checkbox selection on mousedown before Tabulator collapses it (forecast pattern).
            document.addEventListener('mousedown', function (e) {
                const btn = e.target.closest('.toa-row-action-btn');
                if (!btn) return;
                const rowEl = btn.closest('.tabulator-row');
                if (!rowEl || !table) return;
                const clickedRow = table.getRow(rowEl);
                toaActionPendingTargets = dedupeToaRows([
                    ...(toaBulkSelectionCache || []),
                    ...getToaActiveSelectedRows(),
                    ...(clickedRow ? [clickedRow] : [])
                ]);
                e.stopPropagation();
                e.stopImmediatePropagation();
            }, true);

            initActionColumn();

            // -----------------------------------------------------------------
            // Action column — replaces the previous bulk-actions toolbar.
            //
            // Per-row Action button opens a single shared modal where the user
            // can bulk-edit any editable grid field. Targets = (clicked row) ∪
            // (checkbox-selected rows), deduped. Only filled fields are applied.
            //
            // Endpoints match inline editors:
            //   • /update-link (MOQ, DOA, C link, Adv date, Reviews)
            //   • bulk supplier / bulk exec routes
            //   • /update-forecast-data (NRP, Stage)
            //   • instruction endpoints (Item Pkg, Instr Carton, Design Instr Carton)
            // -----------------------------------------------------------------
            function initActionColumn() {
                const modalEl = document.getElementById('toaActionModal');
                if (!modalEl) return;
                toaActionModalState.bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                toaActionModalState.initialized = true;
                const doaField = document.getElementById('toa-action-doa');
                const doaNote = document.getElementById('toa-action-doa-note');
                if (doaField) {
                    doaField.disabled = !canEditDoa;
                    if (doaNote) doaNote.style.display = canEditDoa ? 'none' : '';
                }
                const $supplierSel = $('#toa-action-supplier');
                const $execSel     = $('#toa-action-executive');
                const $stageSel    = $('#toa-action-stage');
                const applyBtn     = document.getElementById('toa-action-apply-btn');

                $(modalEl).off('shown.bs.modal.toaActionSelect2 hidden.bs.modal.toaActionSelect2')
                    .on('shown.bs.modal.toaActionSelect2', function () {
                        setTimeout(initToaActionSelect2Search, 50);
                        syncToaBulkEditUiFromModalTargets();
                    })
                    .on('hidden.bs.modal.toaActionSelect2', function () {
                        destroyToaActionSelect2Search();
                        resetToaActionModalFields();
                        if (!toaActionModalState.applyCompleted && toaActionModalState.currentRows.length) {
                            syncToaBulkEditUiFromModalTargets();
                        }
                        toaActionModalState.applyCompleted = false;
                    });

                // Bulk delete: soft-deletes the saved to-order records of every row in this modal.
                $('#toa-action-delete-btn').off('click.toaActionDelete').on('click.toaActionDelete', async function () {
                    const delBtn = this;
                    const currentRows = (toaActionModalState.currentRows || []).filter(isToaSelectableRow);
                    if (!currentRows.length) return;

                    const skus = currentRows.map(function (r) { return r.getData().SKU; });
                    const preview = skus.length <= 6 ? skus.join(', ') : skus.slice(0, 6).join(', ') + ' (+' + (skus.length - 6) + ' more)';
                    if (!confirm('Delete ' + currentRows.length + ' row(s)?\n\n' + preview + '\n\nThis cannot be undone from this page.')) return;

                    const ids = currentRows
                        .map(function (r) { return parseInt(r.getData().id, 10); })
                        .filter(function (n) { return Number.isFinite(n) && n > 0; });
                    const origHtml = delBtn.innerHTML;
                    delBtn.disabled = true;
                    delBtn.innerHTML = '<i class="mdi mdi-loading mdi-spin me-1"></i> Deleting...';
                    try {
                        if (ids.length) {
                            const res = await fetch('{{ route('delete.to_order_analysis') }}', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                                },
                                body: JSON.stringify({ ids: ids })
                            });
                            const data = await res.json().catch(function () { return {}; });
                            if (!res.ok || data.success === false) {
                                throw new Error(data.message || 'Delete failed');
                            }
                        }
                        toaActionModalState.applyCompleted = true;
                        toaActionModalState.bsModal.hide();
                        table.deselectRow();
                        currentRows.forEach(function (r) { try { r.delete(); } catch (e) {} });
                        toaBulkSelectionCache = [];
                        toaActionModalState.currentRows = [];
                        updateToaBulkEditBadge();
                        updateCounts();
                    } catch (err) {
                        alert('Error: ' + (err.message || 'Delete failed'));
                    } finally {
                        delBtn.disabled = false;
                        delBtn.innerHTML = origHtml;
                    }
                });

                $(applyBtn).off('click.toaActionApply').on('click.toaActionApply', async function () {
                    const currentRows = toaActionModalState.currentRows;
                    if (!currentRows.length) return;

                    if (!toaActionHasAnyField()) {
                        alert('Fill in at least one field to apply.');
                        return;
                    }

                    const moqVal      = ($('#toa-action-moq').val() || '').trim();
                    const doaVal      = ($('#toa-action-doa').val() || '').trim();
                    const supplierVal = ($supplierSel.val() || '').trim();
                    const categoryVal = ($('#toa-action-category').val() || '').trim();
                    const execVal     = ($execSel.val() || '').trim();
                    const nrpVal      = ($('#toa-action-nrp').val() || '').trim();
                    const stageVal    = ($stageSel.val() || '').trim();
                    const clinkVal    = ($('#toa-action-clink').val() || '').trim();
                    const sourcingVal = ($('#toa-action-sourcing').val() || '').trim();
                    const reviewsVal  = ($('#toa-action-reviews').val() || '').trim();

                    const summary = [];
                    const origHtml = applyBtn.innerHTML;
                    applyBtn.disabled = true;
                    applyBtn.innerHTML = '<i class="mdi mdi-loading mdi-spin me-1"></i> Applying...';

                    try {
                        if (moqVal) {
                            const res = await applyMoqToRows(currentRows, moqVal);
                            let line = 'MOQ → ' + moqVal + ': ' + res.ok + ' row(s)';
                            if (res.failed.length) line += ' • errors: ' + res.failed.join('; ');
                            summary.push(line);
                        }
                        if (doaVal) {
                            if (!canEditDoa) {
                                alert('You are not allowed to edit DOA.');
                            } else {
                                const res = await applyLinkColumnToRows(currentRows, 'Date of Appr', doaVal);
                                let line = 'DOA → ' + doaVal + ': ' + res.ok + ' row(s)';
                                if (res.failed.length) line += ' • errors: ' + res.failed.join('; ');
                                summary.push(line);
                            }
                        }
                        if (supplierVal) {
                            const res = await applySupplierToRows(currentRows, supplierVal);
                            summary.push('Supplier → ' + supplierVal + ': ' + res.ok + ' row(s)' +
                                (res.skipped ? ' (' + res.skipped + ' parent/empty skipped)' : ''));
                        }
                        if (categoryVal) {
                            const res = await applyCategoryToRows(currentRows, categoryVal);
                            summary.push(res.message || ('Category → ' + categoryVal + ': ' + res.ok + ' row(s)'));
                        }
                        if (execVal) {
                            const res = await applyExecutiveToRows(currentRows, execVal);
                            const label = execVal === '__unassigned__' ? 'Unassigned' : execVal;
                            summary.push('Executive → ' + label + ': ' + res.ok + ' row(s)' +
                                (res.skipped ? ' (' + res.skipped + ' parent/empty skipped)' : ''));
                        }
                        if (nrpVal) {
                            const res = await applyNrpToRows(currentRows, nrpVal);
                            let line = 'NRP → ' + nrpVal + ': ' + res.ok + ' row(s)';
                            if (res.failed.length) line += ' • errors: ' + res.failed.join('; ');
                            summary.push(line);
                        }
                        if (stageVal) {
                            const res = await applyStageToRows(currentRows, stageVal);
                            let line = 'Stage → ' + stageVal + ': ' + res.ok + ' row(s)';
                            if (res.skippedMoq.length) line += ' • skipped (MOQ=0): ' + res.skippedMoq.join(', ');
                            if (res.failed.length)     line += ' • errors: ' + res.failed.join('; ');
                            summary.push(line);
                        }
                        if (clinkVal) {
                            const res = await applyLinkColumnToRows(currentRows, 'Clink', clinkVal);
                            let line = 'C link: ' + res.ok + ' row(s)';
                            if (res.failed.length) line += ' • errors: ' + res.failed.join('; ');
                            summary.push(line);
                        }
                        if (sourcingVal) {
                            const res = await applyLinkColumnToRows(currentRows, 'Sourcing', sourcingVal);
                            let line = 'Sourcing link: ' + res.ok + ' row(s)';
                            if (res.failed.length) line += ' • errors: ' + res.failed.join('; ');
                            summary.push(line);
                        }
                        if (reviewsVal) {
                            const res = await applyLinkColumnToRows(currentRows, 'Reviews', reviewsVal);
                            let line = 'Reviews: ' + res.ok + ' row(s)';
                            if (res.failed.length) line += ' • errors: ' + res.failed.join('; ');
                            summary.push(line);
                        }

                        toaActionModalState.applyCompleted = true;
                        toaActionModalState.bsModal.hide();
                        table.deselectRow();
                        toaBulkSelectionCache = [];
                        toaActionModalState.currentRows = [];
                        updateToaBulkEditBadge();
                        // No success pop-up; only surface problems (failed rows / skipped).
                        const problems = summary.filter(function (l) { return /errors:|skipped/i.test(l); });
                        if (problems.length) alert(problems.join('\n'));
                    } catch (err) {
                        alert('Error: ' + (err.message || 'Something went wrong'));
                    } finally {
                        applyBtn.disabled = false;
                        applyBtn.innerHTML = origHtml;
                    }
                });
            }

            function linkFormatter(cell) {
                let url = cell.getValue() || "";
                if (url && url.trim() !== "") {
                    return `
                        <div style="display:flex;align-items:center;justify-content:center;">
                            <a href="${url}" target="_blank" rel="noopener noreferrer"
                                class="btn btn-sm btn-outline-primary"
                                title="Open link" aria-label="Open link">
                                <i class="mdi mdi-link"></i>
                            </a>
                        </div>
                    `;
                }
            }

            // edit field updated
            function saveLinkUpdate(cell, value) {
                const rowData = cell.getRow().getData();
                let sku = rowData.SKU;
                let column = cell.getColumn().getField();
                const payload = { sku: sku, column: column, value: value };
                if (column === "Reviews") {
                    payload.parent = rowData.Parent || "";
                }

                fetch('/update-link', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(payload)
                })
                .then(res => res.json())
                .then(res => {
                    if (!res.success) {
                        alert("Error: " + res.message);
                        return;
                    }
                    if (column === "Reviews") {
                        const tbl = Tabulator.findTable("#toOrderAnalysis-table")[0];
                        if (tbl) {
                            const row = tbl.searchRows("SKU", "=", sku)[0];
                            if (row) {
                                row.update({ Reviews: value }, true);
                            }
                        }
                    }
                })
                .catch(err => console.error(err));
            }

            function saveProductMasterField(cell, value) {
                const rowData = cell.getRow().getData();
                const sku = rowData.SKU;
                const field = cell.getColumn().getField();
                if (!sku || !field) return;

                fetch('/product_master/update-field', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        sku: sku,
                        field: field,
                        value: value == null ? '' : String(value)
                    })
                })
                .then(function (res) { return res.json(); })
                .then(function (res) {
                    if (!res.success) {
                        alert('Error: ' + (res.message || 'Could not save'));
                    }
                })
                .catch(function (err) {
                    console.error(err);
                    alert('Error saving product master field.');
                });
            }

            // Reusable AJAX call for forecast data updates
            function updateForecastField(data, onSuccess = () => {}, onFail = () => {}) {
                $.post('/update-forecast-data', {
                    ...data,
                    _token: $('meta[name="csrf-token"]').attr('content')
                }).done(res => {
                    if (res.success) {
                        console.log('Saved:', res.message);
                        onSuccess();
                    } else {
                        console.warn('Not saved:', res.message);
                        onFail();
                    }
                }).fail(err => {
                    console.error('AJAX failed:', err);
                    alert('Error saving data.');
                    onFail();
                });
            }

            // Keep row selection when opening inline Stage / NRP dropdowns.
            $(document).off('mousedown.toaBulkSelect click.toaBulkSelect', '.editable-select, .toa-exec-select')
                .on('mousedown.toaBulkSelect click.toaBulkSelect', '.editable-select, .toa-exec-select', function (e) {
                    e.stopPropagation();
                });

            // Handle editable select fields (Stage, NRP) — applies to all checkbox-selected rows
            $(document).off('change', '.editable-select').on('change', '.editable-select', async function() {
                const $el = $(this);
                const sku = $el.data('sku');
                const parent = $el.data('parent');
                const column = $el.data('column');
                const field = $el.data('type');
                const value = $el.val().trim();
                const targets = getToaBulkTargetRows(sku);

                if (!targets.length) return;

                if (field === 'Stage' || field === 'NR') {
                    if (field === 'Stage') {
                        const skippedMoq = [];
                        targets.forEach(function (row) {
                            const moq = parseInt(row.getData().approved_qty, 10) || 0;
                            if (!moq) skippedMoq.push(row.getData().SKU);
                        });
                        if (skippedMoq.length === targets.length) {
                            alert('MOQ cannot be empty or zero.');
                            $el.val('');
                            return;
                        }

                        targets.forEach(function (row) {
                            const stageSel = row.getElement().querySelector('.editable-select[data-type="Stage"]');
                            if (stageSel) stageSel.value = value;
                        });

                        const failed = [];
                        let ok = 0;
                        for (let i = 0; i < targets.length; i++) {
                            const res = await applyStageToRow(targets[i], value);
                            if (res.skippedMoq) continue;
                            if (res.ok) ok++;
                            else failed.push(res.sku + (res.error ? ': ' + res.error : ''));
                        }
                        if (skippedMoq.length) {
                            alert('Skipped (MOQ=0): ' + skippedMoq.join(', '));
                        }
                        if (failed.length) {
                            alert('Some rows failed: ' + failed.join('; '));
                        }
                        return;
                    }

                    // NR / NRP bulk
                    targets.forEach(function (row) {
                        const nrSel = row.getElement().querySelector('.editable-select[data-type="NR"]');
                        if (nrSel) nrSel.value = value;
                    });

                    let pending = targets.length;
                    let hadError = false;
                    targets.forEach(function (row) {
                        const d = row.getData();
                        updateForecastField({
                            sku: d.SKU,
                            parent: d.Parent || parent || '',
                            column: 'NR',
                            value: value
                        }, function () {
                            row.update({ nr: value }, true);
                            row.reformat();
                            pending--;
                        }, function () {
                            hadError = true;
                            pending--;
                        });
                    });
                    if (hadError) alert('Failed to save NRP on one or more rows.');
                    return;
                }

                if (column === 'nrl') {
                    targets.forEach(function (row) {
                        const d = row.getData();
                        updateForecastField({
                            sku: d.SKU,
                            parent: d.Parent || parent || '',
                            column: 'NR',
                            value: value
                        }, function () {
                            row.update({ nr: value }, true);
                            row.reformat();
                        }, function () {
                            alert('Failed to save NRP.');
                        });
                    });
                    return;
                }

                // Other columns (Adv date, C link, Reviews, etc.) — single row only
                const payload = { sku, column, value };
                fetch('/update-link', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                })
                .then(res => {
                    if (!res.ok) {
                        return res.json().then(data => { throw new Error(data.message || 'Request failed'); }).catch(() => { throw new Error('Request failed'); });
                    }
                    return res.json();
                })
                .then(result => {
                    if (!result.success) {
                        alert('Update failed: ' + (result.message || 'Unknown error'));
                        return;
                    }
                    const tbl = Tabulator.findTable("#toOrderAnalysis-table")[0];
                    if (tbl && column) {
                        const row = tbl.searchRows("SKU", "=", sku)[0];
                        if (row) {
                            const fieldMap = { 'Adv date': 'Adv date', 'Rfq Report Link': 'Rfq Report Link', 'Reviews': 'Reviews' };
                            const dataField = fieldMap[column] || column;
                            row.update({ [dataField]: value }, true);
                        }
                    }
                })
                .catch(error => {
                    console.error('Network error:', error);
                    alert('Error saving: ' + (error.message || 'Please try again.'));
                });
            });

            let toaLinkMissingOnly = false; // "Link M" badge: only rows with no Sourcing link
            let isSupplierPlaying = false;
            let supplierPlayIndex = 0;
            let currentSupplierFilter = null;

            function rowPassesToaFilters(row, skipSupplierFilters) {
                const stage = '';
                const supplierFilterEl = document.getElementById("supplier-filter");
                const manualSupplierFilter = supplierFilterEl ? supplierFilterEl.value.trim() : '';
                const executiveFilterEl = document.getElementById("executive-filter");
                const executiveFilter = executiveFilterEl ? executiveFilterEl.value.trim() : '';
                const parentSearchEl = document.getElementById("toa-search-parent");
                const parentTerm = parentSearchEl ? (parentSearchEl.value || '').trim().toLowerCase() : '';
                const skuSearchEl = document.getElementById("toa-search-sku");
                const skuTerm = skuSearchEl ? (skuSearchEl.value || '').trim().toLowerCase() : '';

                let keep = true;

                if (parentTerm) {
                    keep = keep && String(row.Parent || '').toLowerCase().includes(parentTerm);
                }

                if (skuTerm) {
                    keep = keep && String(row.SKU || '').toLowerCase().includes(skuTerm);
                }

                if (stage) keep = keep && (row.stage || '').toLowerCase() === stage;
                if (toaLinkMissingOnly) keep = keep && !String(row.Sourcing || '').trim();

                // When building the supplier play list, skip ALL supplier filters
                // (dropdown is synced to current supplier during play and would collapse the list).
                if (!skipSupplierFilters) {
                    if (currentSupplierFilter) {
                        keep = keep && (row.Supplier || '').trim().toLowerCase() === currentSupplierFilter.toLowerCase();
                    } else if (manualSupplierFilter) {
                        if (manualSupplierFilter === '__blank__') {
                            keep = keep && (row.Supplier || '').trim() === '';
                        } else {
                            keep = keep && (row.Supplier || '').trim().toLowerCase() === manualSupplierFilter.toLowerCase();
                        }
                    }
                }

                if (executiveFilter) {
                    const exec = (row.Exec || '').trim();
                    if (executiveFilter === '__unassigned__') {
                        keep = keep && exec === '';
                    } else {
                        keep = keep && exec.toLowerCase() === executiveFilter.toLowerCase();
                    }
                }

                return keep;
            }

            function getToaSupplierList() {
                const seen = new Set();
                const list = [];
                (table.getData() || []).forEach(function (row) {
                    if (!rowPassesToaFilters(row, true)) return;
                    const s = String(row.Supplier || '').trim();
                    if (s && s !== '-' && !seen.has(s)) {
                        seen.add(s);
                        list.push(s);
                    }
                });
                return list.sort(function (a, b) { return a.localeCompare(b); });
            }

            function syncToaSupplierPlayIndex(list, supplier) {
                const idx = list.indexOf(supplier);
                supplierPlayIndex = idx >= 0 ? idx : 0;
            }

            function ensureSupplierFilterOption(name) {
                const el = document.getElementById('supplier-filter');
                if (!el || !name) return;
                if (!Array.from(el.options).some(function (o) { return o.value === name; })) {
                    el.add(new Option(name, name));
                }
            }

            function renderToaSupplierGroup(supplier) {
                currentSupplierFilter = supplier;
                ensureSupplierFilterOption(supplier);
                applyFilters();
                const list = getToaSupplierList();
                syncToaSupplierPlayIndex(list, supplier);
                const lbl = document.getElementById('toa-supplier-play-label');
                if (lbl) {
                    lbl.textContent = supplier;
                    lbl.title = supplier;
                    lbl.style.display = 'inline-block';
                }
                if (table && table.rowManager && table.rowManager.element) {
                    table.rowManager.element.scrollTop = 0;
                }
            }

            function startToaSupplierPlay(list, index) {
                isSupplierPlaying = true;
                supplierPlayIndex = index;
                renderToaSupplierGroup(list[supplierPlayIndex]);
                document.getElementById('play-pause').style.display = 'inline-block';
                document.getElementById('play-auto').style.display = 'none';
            }

            function stopToaSupplierPlay() {
                isSupplierPlaying = false;
                currentSupplierFilter = null;
                const sel = document.getElementById('supplier-filter');
                if (sel) {
                    sel.value = '';
                    sel.dispatchEvent(new Event('eta:sync')); // refresh the type-to-search box
                }
                applyFilters();
                document.getElementById('play-pause').style.display = 'none';
                document.getElementById('play-auto').style.display = 'inline-block';
                const lbl = document.getElementById('toa-supplier-play-label');
                if (lbl) lbl.style.display = 'none';
            }

            function applyToolbarFilters() {
                applyFilters();
                if (!isSupplierPlaying || !currentSupplierFilter) return;
                const list = getToaSupplierList();
                if (!list.length) {
                    stopToaSupplierPlay();
                    return;
                }
                if (!list.includes(currentSupplierFilter)) {
                    renderToaSupplierGroup(list[0]);
                } else {
                    syncToaSupplierPlayIndex(list, currentSupplierFilter);
                }
            }

            // Parse DOA and return days since approval (local midnight), or null if missing/invalid.
            function parseDoaDate(value) {
                if (!value) return null;
                let d;
                const parts = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
                if (parts) {
                    d = new Date(parseInt(parts[1], 10), parseInt(parts[2], 10) - 1, parseInt(parts[3], 10));
                } else {
                    d = new Date(value);
                }
                if (isNaN(d.getTime())) return null;
                d.setHours(0, 0, 0, 0);
                return d;
            }

            function getDaysSinceDoa(row) {
                const d = parseDoaDate(row["Date of Appr"]);
                if (!d) return null;
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                return Math.floor((today - d) / (1000 * 60 * 60 * 24));
            }

            function formatToaBadgeK(value) {
                const n = parseFloat(value);
                if (!Number.isFinite(n)) return '0';
                if (n >= 1000) return Math.round(n / 1000).toLocaleString('en-US') + 'K';
                return Math.round(n).toLocaleString('en-US');
            }

            // Update counts & totals based on filtered rows
            function updateCounts() {
                const tableData = table.getData("active");
                let totalApproved=0, pendingItems=0, totalCBM=0, totalOrderDays=0, totalOrderValue=0, noSupplierItems=0, noCategoryItems=0, noSourcingItems=0;
                const supplierSet = new Set();
                const categorySet = new Set();

                tableData.forEach(row => {
                    const qty = parseFloat(row["approved_qty"]) || 0;
                    totalApproved += qty;
                    // Every visible row on this page is an item still pending to be ordered,
                    // regardless of whether an MOQ has been set yet.
                    pendingItems++;

                    const supplierName = String(row.Supplier || '').trim();
                    if (supplierName && supplierName !== '-') supplierSet.add(supplierName.toLowerCase());
                    else noSupplierItems++;

                    if (!String(row.Sourcing || '').trim()) noSourcingItems++;

                    const categoryName = String(row.Category || '').trim();
                    if (categoryName && categoryName !== '-') categorySet.add(categoryName.toLowerCase());
                    else noCategoryItems++;

                    const days = getDaysSinceDoa(row);
                    if (days !== null) totalOrderDays += days;

                    const cbm = parseFloat(row["total_cbm"]) || 0;
                    totalCBM += cbm;

                    const cp = parseFloat(row.CP) || 0;
                    totalOrderValue += cp * qty;
                });

                // Update the display counts immediately
                document.getElementById("pendingItemsCount").innerText = pendingItems.toString();
                document.getElementById("totalApprovedQty").innerText = totalApproved.toString();
                const linkMEl = document.getElementById("toaLinkMCount");
                if (linkMEl) linkMEl.textContent = noSourcingItems.toString();
                const linkMBadge = document.getElementById("toaLinkMBadge");
                if (linkMBadge) linkMBadge.classList.toggle('is-active', toaLinkMissingOnly);
                const findSupEl = document.getElementById("toaFindSupplierCount");
                if (findSupEl) {
                    findSupEl.textContent = noSupplierItems.toString();
                }
                const findSupBadge = document.getElementById("toaFindSupplierBadge");
                if (findSupBadge) {
                    const supFilter = document.getElementById("supplier-filter");
                    findSupBadge.classList.toggle('is-active', !!supFilter && supFilter.value === '__blank__');
                }
                const categoryCountEl = document.getElementById("toaCategoryCount");
                if (categoryCountEl) {
                    categoryCountEl.textContent = categorySet.size.toString();
                    const categoryBadgeEl = document.getElementById("toaCategoryBadge");
                    if (categoryBadgeEl) {
                        categoryBadgeEl.title = 'Distinct categories in current view' +
                            (noCategoryItems ? ' (' + noCategoryItems + ' item(s) without a category)' : '');
                    }
                }
                const supplierCountEl = document.getElementById("toaSupplierCount");
                if (supplierCountEl) {
                    supplierCountEl.textContent = supplierSet.size.toString();
                    const supplierBadgeEl = document.getElementById("toaSupplierBadge");
                    if (supplierBadgeEl) {
                        supplierBadgeEl.title = 'Distinct suppliers in current view' +
                            (noSupplierItems ? ' (' + noSupplierItems + ' item(s) without a supplier)' : '');
                    }
                }
                document.getElementById("totalCBM").innerText = totalCBM.toFixed(0);
                const orderValueEl = document.getElementById("totalOrderValue");
                if (orderValueEl) {
                    orderValueEl.textContent = formatToaBadgeK(totalOrderValue);
                    orderValueEl.title = 'Order value (CP × MOQ): $' + Math.round(totalOrderValue).toLocaleString('en-US');
                }
                const daysEl = document.getElementById("toaAverageDays");
                const daysBadge = document.getElementById("toaDaysBadge");
                if (daysEl) {
                    const avg = pendingItems > 0 ? (totalOrderDays / pendingItems) : 0;
                    const days = pendingItems > 0 ? Math.round(avg) : 0;
                    daysEl.textContent = String(days);
                    if (daysBadge) {
                        daysBadge.setAttribute('data-exact-value', String(days));
                        daysBadge.classList.remove('is-green', 'is-yellow', 'is-red');
                        daysBadge.classList.add(toaDaysBadgeTone(days));
                        daysBadge.title = 'Average days since DOA (' + totalOrderDays + ' ÷ ' + pendingItems +
                            ' = ' + days + '). Green < 7 · Yellow 7–15 · Red > 15. Click for history.';
                    }
                }

                // History dots: remember exact live values, colour dots vs yesterday, persist today's snapshot.
                if (typeof toaBadgeLiveUpdate === 'function') {
                    toaBadgeLiveUpdate({
                        pending: pendingItems,
                        suppliers: supplierSet.size,
                        find_supplier: noSupplierItems,
                        link_m: noSourcingItems,
                        categories: categorySet.size,
                        value: totalOrderValue,
                        days: pendingItems > 0 ? Math.round(totalOrderDays / pendingItems) : 0,
                        cbm: totalCBM,
                    });
                }
            }

            /** Days badge color: green < 7, yellow 7–15, red > 15 */
            function toaDaysBadgeTone(days) {
                const n = Number(days);
                if (!Number.isFinite(n) || n < 7) return 'is-green';
                if (n <= 15) return 'is-yellow';
                return 'is-red';
            }
            function toaDaysPointColor(days) {
                const tone = toaDaysBadgeTone(days);
                if (tone === 'is-green') return '#16a34a';
                if (tone === 'is-yellow') return '#ca8a04';
                return '#dc2626';
            }

            // Apply all filters (supplier play uses currentSupplierFilter when active)
            function applyFilters() {
                table.clearFilter(true);
                table.setFilter(function (data) {
                    return rowPassesToaFilters(data, false);
                });
                setTimeout(updateCounts, 0);
            }

            function debounce(func, wait=300) {
                let timeout;
                return function(...args) {
                    clearTimeout(timeout);
                    timeout = setTimeout(() => func.apply(this, args), wait);
                }
            }

            // Supplier play navigation (mirrors MIP / forecast supplier play)
            document.getElementById("play-auto").addEventListener("click", function () {
                const list = getToaSupplierList();
                // Rows without a supplier are skipped; if nothing has a supplier, just do nothing.
                if (!list.length) return;
                startToaSupplierPlay(list, 0);
            });
            document.getElementById("play-pause").addEventListener("click", stopToaSupplierPlay);
            document.getElementById("play-forward").addEventListener("click", function () {
                const list = getToaSupplierList();
                if (!list.length) return;
                if (!isSupplierPlaying) {
                    startToaSupplierPlay(list, 0);
                    return;
                }
                supplierPlayIndex = (supplierPlayIndex + 1) % list.length;
                renderToaSupplierGroup(list[supplierPlayIndex]);
            });
            document.getElementById("play-backward").addEventListener("click", function () {
                const list = getToaSupplierList();
                if (!list.length) return;
                if (!isSupplierPlaying) {
                    startToaSupplierPlay(list, list.length - 1);
                    return;
                }
                supplierPlayIndex = (supplierPlayIndex - 1 + list.length) % list.length;
                renderToaSupplierGroup(list[supplierPlayIndex]);
            });

            table.on('dataLoaded', function () {
                if (isSupplierPlaying) stopToaSupplierPlay();
                applyFilters();
            });

            // Filter change events
            document.getElementById("toa-search-parent")?.addEventListener("input", debounce(() => applyFilters(), 300));
            document.getElementById("toa-search-sku")?.addEventListener("input", debounce(() => applyFilters(), 300));
            // Find Supplier badge: toggle the "Blank / No supplier" filter.
            (function () {
                const badge = document.getElementById("toaFindSupplierBadge");
                if (!badge) return;
                function toggleFindSupplier() {
                    const sel = document.getElementById("supplier-filter");
                    if (!sel) return;
                    if (isSupplierPlaying) stopToaSupplierPlay();
                    sel.value = (sel.value === '__blank__') ? '' : '__blank__';
                    sel.dispatchEvent(new Event('eta:sync')); // refresh the type-to-search box
                    sel.dispatchEvent(new Event('change'));
                }
                badge.addEventListener('click', toggleFindSupplier);
                badge.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggleFindSupplier(); }
                });
            })();
            // Link M badge: toggle "no Sourcing link" filter.
            (function () {
                const badge = document.getElementById("toaLinkMBadge");
                if (!badge) return;
                function toggleLinkM() {
                    toaLinkMissingOnly = !toaLinkMissingOnly;
                    applyToolbarFilters();
                }
                badge.addEventListener('click', toggleLinkM);
                badge.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggleLinkM(); }
                });
            })();
            document.getElementById("supplier-filter").addEventListener("change", function () {
                if (isSupplierPlaying) stopToaSupplierPlay();
                else applyFilters();
            });
            (function () {
                const el = document.getElementById("executive-filter");
                if (el) el.addEventListener("change", () => applyToolbarFilters());
            })();

            function buildToaPkgExportCell(rowData) {
                const pkgFields = [
                    'instructions_item_pkg',
                    'ctn_instructions',
                    'packing_instructions',
                    'instructions_carton_design',
                    'packing_cdr_path',
                ];
                return pkgFields.map(function (fieldKey) {
                    const meta = TOA_DATA_FIELD_META[fieldKey] || {};
                    const label = meta.title || fieldKey;
                    const raw = String(rowData[fieldKey] ?? '').trim();
                    if (!raw) {
                        return label + ': (no data)';
                    }
                    return label + ': ' + raw;
                }).join('\n');
            }

            function buildToaQcAmzExportText(rowData) {
                const rating = rowData.rating;
                const reviews = rowData.reviews || 0;
                if (!rating || rating === 0) {
                    return 'Amz: No rating data';
                }
                return 'Amz: ' + parseFloat(rating).toFixed(1) + ' stars, ' + parseInt(reviews, 10).toLocaleString() + ' reviews';
            }

            function buildToaQcLmpExportText(rowData) {
                const lmpPrice = rowData.lmp_price;
                const totalCompetitors = parseInt(rowData.lmp_entries_total, 10) || 0;
                const lmpLink = String(rowData.lmp_link || '').trim();
                let line = 'LMP: ';
                if (lmpPrice) {
                    line += '$' + parseFloat(lmpPrice).toFixed(2);
                    if (lmpLink) line += ' (' + lmpLink + ')';
                } else {
                    line += 'N/A';
                }
                if (totalCompetitors > 0) {
                    line += ' | ' + totalCompetitors + ' competitor(s)';
                }
                return line;
            }

            function buildToaQcReviewExportText(rowData) {
                if (!rowData.has_review) {
                    return 'Review: No review recorded';
                }
                const parts = ['Review:'];
                [
                    ['Positive', rowData.positive_review],
                    ['Negative', rowData.negative_review],
                    ['Improvement', rowData.improvement],
                    ['Date Updated', rowData.date_updated],
                    ['Reviews Note', rowData.Reviews],
                ].forEach(function (pair) {
                    const v = String(pair[1] ?? '').trim();
                    if (v) parts.push(pair[0] + ': ' + v);
                });
                return parts.join('\n');
            }

            function buildToaQcIrExportText(irIssues) {
                if (!irIssues || !irIssues.length) {
                    return 'IR: No QC / packing issues recorded';
                }
                const lines = ['IR:'];
                irIssues.forEach(function (it, idx) {
                    const found = [it.issue, it.issue_remark].filter(Boolean).join(': ');
                    const fixed = [it.c_action_1, it.c_action_1_remark].filter(Boolean).join(': ');
                    lines.push(
                        (idx + 1) + '. ' + (it.what_happened || '—')
                        + ' | RC Found: ' + (found || '—')
                        + ' | RC Fixed: ' + (fixed || '—')
                    );
                });
                return lines.join('\n');
            }

            function buildToaQcExportCell(rowData, irIssues) {
                const issuesRaw = String(rowData.issues || '').trim();
                return [
                    'Issues: ' + (issuesRaw || 'No issues text'),
                    buildToaQcIrExportText(irIssues),
                    buildToaQcAmzExportText(rowData),
                    buildToaQcLmpExportText(rowData),
                    buildToaQcReviewExportText(rowData),
                ].join('\n\n');
            }

            function fetchToaQcIssuesForExport(sku) {
                return fetch('{{ route('to.order.analysis.qc.issues') }}?sku=' + encodeURIComponent(sku), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) { return (data && data.issues) || []; })
                    .catch(function () { return []; });
            }

            function downloadToaExportCsv(csvData, filename) {
                const escapeCsv = function (v) {
                    return '"' + String(v ?? '').replace(/"/g, '""') + '"';
                };
                const csv = csvData.map(function (row) {
                    return row.map(escapeCsv).join(',');
                }).join('\r\n');
                const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
            }

            // Export filtered rows: Image, SKU, MOQ, PKG, QC, CP, Amount (MOQ × CP)
            (function () {
                const exportBtn = document.getElementById('toa-export-btn');
                if (!exportBtn) return;
                exportBtn.addEventListener('click', async function () {
                    const btn = this;
                    const origHtml = btn.innerHTML;
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Exporting…';

                    try {
                        const activeRows = table.getRows('active').filter(function (row) {
                            const d = row.getData();
                            return !d.is_parent && !(d.SKU && String(d.SKU).startsWith('PARENT'));
                        });

                        if (!activeRows.length) {
                            alert('No filtered rows to export.');
                            return;
                        }

                        const irBySku = {};
                        await Promise.all(activeRows.map(async function (row) {
                            const sku = String(row.getData().SKU || '').trim();
                            if (!sku) return;
                            irBySku[sku] = await fetchToaQcIssuesForExport(sku);
                        }));

                        const headers = ['Image', 'SKU', 'MOQ', 'PKG', 'QC', 'CP', 'Amount'];
                        const csvData = [headers];

                        activeRows.forEach(function (row) {
                            const d = row.getData();
                            const sku = String(d.SKU || '').trim();
                            const moqRaw = d.approved_qty;
                            const moq = moqRaw != null && moqRaw !== '' ? parseInt(moqRaw, 10) : NaN;
                            const cpRaw = d.CP;
                            const cp = cpRaw != null && cpRaw !== '' ? parseFloat(cpRaw) : NaN;
                            const amount = Number.isFinite(moq) && Number.isFinite(cp) ? moq * cp : '';
                            csvData.push([
                                d.Image || '',
                                d.SKU || '',
                                Number.isFinite(moq) ? moq : '',
                                buildToaPkgExportCell(d),
                                buildToaQcExportCell(d, irBySku[sku] || []),
                                Number.isFinite(cp) ? cp : '',
                                amount !== '' ? amount : '',
                            ]);
                        });

                        const date = new Date().toISOString().slice(0, 10);
                        downloadToaExportCsv(csvData, 'to_order_analysis_export_' + date + '.csv');
                    } catch (err) {
                        console.error('TOA export error:', err);
                        alert('Export failed. Please try again.');
                    } finally {
                        btn.disabled = false;
                        btn.innerHTML = origHtml;
                    }
                });
            })();

            // Table events
            table.on("dataFiltered", function () {
                pruneToaSelectionToActive();
                updateCounts();
            });
            table.on("dataSorted", updateCounts);
            table.on("dataChanged", updateCounts);
            table.on("cellEdited", updateCounts);

            // ---- Column show/hide menu (shared for all users via channel_tabulator_column_settings) ----
            (function () {
                const TOA_COLUMN_CHANNEL = 'to_order_analysis';
                const TOA_COLUMN_URL = '/tabulator-column-visibility';
                const TOA_CSRF = '{{ csrf_token() }}';
                const colBtn = document.getElementById('toa-columns-btn');
                const colMenu = document.getElementById('toa-columns-menu');
                if (!colBtn || !colMenu) return;

                // Permanently hidden — also stripped from column picker / saved visibility / "Show all".
                const TOA_FORCE_HIDDEN_FIELDS = [
                    'specs', 'barcode',
                    'issues', 'qc_issue_what', 'stage', 'nr', 'Reviews', 'lmp_price', 'Review', 'RFQ Form Link',
                    'Adv date',
                    'instructions_item_pkg', 'ctn_instructions', 'packing_instructions',
                    'instructions_carton_design', 'packing_cdr_path',
                ];
                const TOA_COL_GROUP_KEYS = ['basic', 'grp1', 'grp2', 'others'];
                const TOA_COL_GROUP_LABELS = { basic: 'basic', grp1: 'GRP1', grp2: 'GRP2', others: 'Others' };
                const TOA_COL_GROUPS = {
                    basic: ['Image', 'Parent', 'SKU', 'Sourcing', 'Supplier', 'Category', 'category_supplier_count', 'stage', 'Exec'],
                    grp1: ['msl', 'approved_qty', 'Date of Appr', 'doa_days', 'nr', 'pre_order_checklist_status'],
                    grp2: ['pkg_view'],
                    others: [], // remainder
                };

                function enforceToaHiddenColumns() {
                    TOA_FORCE_HIDDEN_FIELDS.forEach(function (field) {
                        try { table.hideColumn(field); } catch (e) { /* column may not exist */ }
                    });
                }

                function escAttr(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }
                function columnLabel(col) {
                    const def = col.getDefinition() || {};
                    const field = col.getField();
                    let label = def.title || field || '';
                    const tmp = document.createElement('div');
                    tmp.innerHTML = label;
                    label = (tmp.textContent || tmp.innerText || '').trim();
                    return label || field || '(column)';
                }
                function toaClassifyColumn(field) {
                    for (let i = 0; i < TOA_COL_GROUP_KEYS.length; i++) {
                        const key = TOA_COL_GROUP_KEYS[i];
                        if (key === 'others') continue;
                        if ((TOA_COL_GROUPS[key] || []).indexOf(field) !== -1) return key;
                    }
                    return 'others';
                }
                function syncToaGroupHeader(groupEl) {
                    if (!groupEl) return;
                    const headerCb = groupEl.querySelector('.toa-col-vis-group-toggle');
                    const itemCbs = groupEl.querySelectorAll('.toa-col-toggle');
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
                function buildMenu() {
                    const lists = {};
                    const groupEls = {};
                    let groupsHtml = '';
                    TOA_COL_GROUP_KEYS.forEach(function (cat) {
                        groupsHtml +=
                            '<div class="toa-col-vis-group" data-category="' + cat + '">' +
                                '<label class="toa-col-vis-group-title">' +
                                    '<input type="checkbox" class="toa-col-vis-group-toggle" data-group="' + cat + '" title="Select / deselect all in ' + TOA_COL_GROUP_LABELS[cat] + '">' +
                                    TOA_COL_GROUP_LABELS[cat] +
                                '</label>' +
                                '<ul class="toa-col-vis-group-list" data-category="' + cat + '"></ul>' +
                            '</div>';
                    });
                    colMenu.innerHTML =
                        '<div class="toa-columns-head"><span class="fw-semibold small">Toggle columns</span>' +
                        '<button type="button" class="btn btn-sm btn-link p-0 small" id="toa-columns-all">Show all</button></div>' +
                        '<div class="toa-col-vis-groups">' + groupsHtml + '</div>';

                    TOA_COL_GROUP_KEYS.forEach(function (cat) {
                        lists[cat] = colMenu.querySelector('.toa-col-vis-group-list[data-category="' + cat + '"]');
                        groupEls[cat] = colMenu.querySelector('.toa-col-vis-group[data-category="' + cat + '"]');
                    });

                    table.getColumns().forEach(function (col) {
                        const field = col.getField();
                        if (!field) return;
                        // CL + Action stay visible — core workflow columns (not in picker)
                        if (field === 'pre_order_checklist_status' || field === '_action') return;
                        if (TOA_FORCE_HIDDEN_FIELDS.indexOf(field) !== -1) return;
                        const cat = toaClassifyColumn(field);
                        const list = lists[cat];
                        if (!list) return;
                        const checked = col.isVisible() ? 'checked' : '';
                        const id = 'toacol-' + field.replace(/[^a-zA-Z0-9_-]/g, '_');
                        const li = document.createElement('li');
                        li.className = 'toa-col-vis-item';
                        li.innerHTML =
                            '<label for="' + escAttr(id) + '">' +
                                '<input class="form-check-input toa-col-toggle" type="checkbox" data-field="' + escAttr(field) + '" data-group="' + cat + '" id="' + escAttr(id) + '" ' + checked + '>' +
                                '<span>' + escAttr(columnLabel(col)) + '</span>' +
                            '</label>';
                        list.appendChild(li);
                    });

                    TOA_COL_GROUP_KEYS.forEach(function (cat) {
                        syncToaGroupHeader(groupEls[cat]);
                    });
                }
                function saveVisibility() {
                    const visibility = {};
                    table.getColumns().forEach(function (col) {
                        const field = col.getField();
                        if (field && TOA_FORCE_HIDDEN_FIELDS.indexOf(field) === -1) visibility[field] = col.isVisible();
                    });
                    fetch(TOA_COLUMN_URL, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': TOA_CSRF },
                        body: JSON.stringify({ channel: TOA_COLUMN_CHANNEL, visibility: visibility })
                    }).catch(function () {});
                }
                function applyVisibility() {
                    return fetch(TOA_COLUMN_URL + '?channel=' + encodeURIComponent(TOA_COLUMN_CHANNEL), {
                        method: 'GET',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': TOA_CSRF }
                    })
                        .then(function (r) { return r.json(); })
                        .then(function (saved) {
                            if (!saved || typeof saved !== 'object' || !Object.keys(saved).length) return;
                            let needsCleanup = false;
                            TOA_FORCE_HIDDEN_FIELDS.forEach(function (forced) {
                                if (Object.prototype.hasOwnProperty.call(saved, forced)) {
                                    delete saved[forced];
                                    needsCleanup = true;
                                }
                            });
                            table.getColumns().forEach(function (col) {
                                const field = col.getField();
                                if (!field) return;
                                if (field === 'pre_order_checklist_status' || field === '_action' || TOA_FORCE_HIDDEN_FIELDS.indexOf(field) !== -1) return;
                                if (saved[field] === false) col.hide();
                                else if (saved[field] === true) col.show();
                            });
                            enforceToaHiddenColumns();
                            table.redraw(true);
                            if (needsCleanup) {
                                fetch(TOA_COLUMN_URL, {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': TOA_CSRF },
                                    body: JSON.stringify({ channel: TOA_COLUMN_CHANNEL, visibility: saved })
                                }).catch(function () {});
                            }
                        })
                        .catch(function () {});
                }
                table.on('tableBuilt', function () {
                    applyVisibility().finally(enforceToaHiddenColumns);
                });
                enforceToaHiddenColumns();

                colBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (colMenu.style.display === 'none' || colMenu.style.display === '') {
                        buildMenu();
                        colMenu.style.display = 'block';
                    } else {
                        colMenu.style.display = 'none';
                    }
                });
                colMenu.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (e.target && e.target.id === 'toa-columns-all') {
                        table.getColumns().forEach(function (col) {
                            const field = col.getField();
                            if (!field || TOA_FORCE_HIDDEN_FIELDS.indexOf(field) !== -1) return;
                            table.showColumn(field);
                        });
                        enforceToaHiddenColumns();
                        table.redraw(true);
                        buildMenu();
                        saveVisibility();
                    }
                });
                colMenu.addEventListener('change', function (e) {
                    const t = e.target;
                    if (t.classList.contains('toa-col-vis-group-toggle')) {
                        const group = t.dataset.group;
                        const groupEl = colMenu.querySelector('.toa-col-vis-group[data-category="' + group + '"]');
                        const itemCbs = groupEl ? groupEl.querySelectorAll('.toa-col-toggle') : [];
                        itemCbs.forEach(function (cb) {
                            cb.checked = t.checked;
                            const field = cb.dataset.field;
                            if (!field) return;
                            if (t.checked) table.showColumn(field); else table.hideColumn(field);
                        });
                        t.indeterminate = false;
                        enforceToaHiddenColumns();
                        table.redraw(true);
                        saveVisibility();
                        return;
                    }
                    if (!t.classList.contains('toa-col-toggle')) return;
                    const field = t.dataset.field;
                    if (t.checked) table.showColumn(field); else table.hideColumn(field);
                    table.redraw(true);
                    saveVisibility();
                    const group = t.dataset.group;
                    if (group) {
                        syncToaGroupHeader(colMenu.querySelector('.toa-col-vis-group[data-category="' + group + '"]'));
                    }
                });
                document.addEventListener('click', function (e) {
                    if (colMenu.style.display === 'block' && !colMenu.contains(e.target) && e.target !== colBtn) {
                        colMenu.style.display = 'none';
                    }
                });
            })();

            // add and edit review
            let activeReviewRow = null;

            document.addEventListener("click", function(e){
                const btn = e.target.closest(".review-btn");
                if (!btn) return;

                const rowEl = btn.closest(".tabulator-row");
                const tbl = Tabulator.findTable("#toOrderAnalysis-table")[0];
                if (!rowEl || !tbl) return;

                const row = tbl.getRow(rowEl);
                if (!row) return;

                activeReviewRow = row;
                const rowData = row.getData();
                const today = new Date().toISOString().split("T")[0];

                document.getElementById("review_parent").value = rowData.Parent || "";
                document.getElementById("review_sku").value = rowData.SKU || "";
                document.getElementById("review_supplier").value = rowData.Supplier || "";
                document.getElementById("positive_review").value = rowData.positive_review || "";
                document.getElementById("negative_review").value = rowData.negative_review || "";
                document.getElementById("improvement").value = rowData.improvement || "";
                document.getElementById("date_updated").value = rowData.date_updated || today;
                document.getElementById("clink").href = rowData.Clink || "#";

                const reviewModal = new bootstrap.Modal(document.getElementById("reviewModal"));
                reviewModal.show();
            });

            document.getElementById("reviewModal")?.addEventListener("hidden.bs.modal", function () {
                activeReviewRow = null;
            });

            document.addEventListener("click", function (e) {
                const moqBtn = e.target.closest(".toa-moq-btn");
                if (moqBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    const sku = moqBtn.dataset.sku || "";
                    const tbl = Tabulator.findTable("#toOrderAnalysis-table")[0] || table;
                    const match = sku ? tbl.searchRows("SKU", "=", sku)[0] : null;
                    if (!match) return;
                    activeMoqRow = match;
                    openToaMoqModal(match.getData());
                    return;
                }

                const dotBtn = e.target.closest(".toa-data-dot-btn");
                if (!dotBtn) return;
                e.preventDefault();
                e.stopPropagation();

                const fieldKey = dotBtn.dataset.field;
                const sku = dotBtn.dataset.sku || "";
                if (!fieldKey) return;

                const tbl = Tabulator.findTable("#toOrderAnalysis-table")[0] || table;
                const match = sku ? tbl.searchRows("SKU", "=", sku)[0] : null;
                if (!match) return;

                activeToaDataRow = match;
                activeToaDataField = fieldKey;
                openToaDataModal(fieldKey, match.getData(), {
                    editable: dotBtn.dataset.editable !== "0",
                });
            });

            document.getElementById("toaDataModal")?.addEventListener("hidden.bs.modal", function () {
                activeToaDataRow = null;
                activeToaDataField = null;
            });

            document.getElementById("toaMoqModal")?.addEventListener("hidden.bs.modal", function () {
                activeMoqRow = null;
            });

            document.getElementById("toaMoqModalSaveBtn")?.addEventListener("click", async function () {
                if (!activeMoqRow) return;
                const inp = document.getElementById("toaMoqModalInput");
                const raw = (inp?.value || "").trim();
                if (raw === "" || isNaN(parseInt(raw, 10))) {
                    alert("Please enter a valid MOQ.");
                    inp?.focus();
                    return;
                }
                const newValue = String(Math.max(0, Math.min(99999, parseInt(raw, 10))));
                const saveBtn = document.getElementById("toaMoqModalSaveBtn");
                saveBtn.disabled = true;
                try {
                    await saveToaMoq(activeMoqRow.getData(), newValue);
                    activeMoqRow.update({ approved_qty: newValue });
                    if (canEditDoa) {
                        const doaInp = document.getElementById('toaMoqModalDoaInput');
                        const doaVal = (doaInp?.value || '').trim();
                        if (doaVal) {
                            await applyLinkColumnToRows([activeMoqRow], 'Date of Appr', doaVal);
                        }
                    }
                    activeMoqRow.reformat();
                    bootstrap.Modal.getInstance(document.getElementById("toaMoqModal"))?.hide();
                } catch (err) {
                    alert(err.message || "Save failed");
                } finally {
                    saveBtn.disabled = false;
                }
            });

            document.getElementById("toaMoqModalInput")?.addEventListener("keydown", function (e) {
                if (e.key === "Enter") {
                    e.preventDefault();
                    document.getElementById("toaMoqModalSaveBtn")?.click();
                }
            });

            document.getElementById("toaDataModalCopyBtn")?.addEventListener("click", function () {
                const ta = document.getElementById("toaDataModalTextarea");
                const inp = document.getElementById("toaDataModalInput");
                const ro = document.getElementById("toaDataModalReadonly");
                let text = "";
                if (ta && !ta.classList.contains("d-none")) {
                    text = ta.value;
                } else if (inp && !inp.classList.contains("d-none")) {
                    text = inp.value;
                } else if (ro && !ro.classList.contains("d-none")) {
                    text = ro.textContent;
                }
                text = (text || "").trim();
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).catch(function () {});
                } else {
                    const tmp = document.createElement("textarea");
                    tmp.value = text;
                    document.body.appendChild(tmp);
                    tmp.select();
                    try { document.execCommand("copy"); } catch (err) {}
                    document.body.removeChild(tmp);
                }
            });

            document.getElementById("pkgModalSaveBtn")?.addEventListener("click", function () {
                savePkgModalAll();
            });

            document.getElementById("toaDataModalSaveBtn")?.addEventListener("click", async function () {
                if (!activeToaDataRow || !activeToaDataField) return;
                const meta = TOA_DATA_FIELD_META[activeToaDataField] || {};
                const ta = document.getElementById("toaDataModalTextarea");
                const inp = document.getElementById("toaDataModalInput");
                let newText = "";
                if (meta.multiline) {
                    newText = (ta?.value || "").trim().slice(0, meta.maxLength || 2000);
                } else {
                    newText = (inp?.value || "").trim().slice(0, meta.maxLength || 100);
                }
                const rowData = activeToaDataRow.getData();
                const saveBtn = document.getElementById("toaDataModalSaveBtn");
                saveBtn.disabled = true;
                try {
                    const saved = await saveToaDataField(activeToaDataField, rowData, newText);
                    const upd = {};
                    upd[activeToaDataField] = saved;
                    activeToaDataRow.update(upd);
                    activeToaDataRow.reformat();
                    bootstrap.Modal.getInstance(document.getElementById("toaDataModal"))?.hide();
                } catch (err) {
                    alert(err.message || "Save failed");
                } finally {
                    saveBtn.disabled = false;
                }
            });

            $('#reviewForm').on('submit', function(e) {
                e.preventDefault();
                const form = this;
                const formData = new FormData(form);
                $.ajax({
                    url: '{{ route('save.to_order_review') }}',
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    success: res => {
                        if (res.success) {
                            const saved = {
                                has_review: true,
                                positive_review: form.positive_review.value,
                                negative_review: form.negative_review.value,
                                improvement: form.improvement.value,
                                date_updated: form.date_updated.value,
                            };
                            if (activeReviewRow) {
                                activeReviewRow.update(saved);
                            } else {
                                const sku = form.sku.value;
                                const match = table.searchRows("SKU", "=", sku)[0];
                                if (match) {
                                    match.update(saved);
                                }
                            }
                            bootstrap.Modal.getInstance(document.getElementById("reviewModal"))?.hide();
                        } else {
                            alert('Failed to save review: ' + (res.message || 'Unknown error'));
                        }
                    },
                    error: xhr => {
                        alert('Error saving review: ' + (xhr.responseJSON?.message ||
                            'Unknown error occurred'));
                    }
                });
            });

            let toaCurrentLmp = { sku: '', competitors: [] };
            function renderToaLmpCompetitorsList(competitors, lowestPrice) {
                competitors = Array.isArray(competitors) ? competitors : [];
                toaCurrentLmp.competitors = competitors;
                if (!competitors.length) {
                    $("#toaLmpDataList").html(
                        '<div class="alert alert-info"><i class="fa fa-info-circle"></i> No competitors found for this SKU</div>'
                    );
                    return;
                }

                const l1 = (window.LmpIgnore && LmpIgnore.l1) ? LmpIgnore.l1(competitors, 'price') : parseFloat(lowestPrice);

                let html = '<div class="table-responsive"><table class="table table-hover table-bordered table-sm">';
                html += `<thead class="table-light"><tr>
                    <th>#</th><th>Image</th><th>ASIN</th><th>Product Title</th><th>Seller</th>
                    <th>Price</th><th>Rating</th><th>Reviews</th><th>Link</th>${LmpIgnore.header()}
                </tr></thead><tbody>`;

                competitors.forEach(function (item, index) {
                    const ignored = !!item.ignored;
                    const isLowest = !ignored && l1 != null && Math.abs(parseFloat(item.price) - l1) < 0.01;
                    const rowClass = (ignored ? 'lmp-ignored-row ' : '') + (isLowest ? "table-success" : "");
                    const priceFormatted = "$" + parseFloat(item.price).toFixed(2);
                    const productLink = item.link || item.product_link || "#";
                    const productTitle = item.title || item.product_title || "N/A";
                    const sellerName = item.seller_name || "—";
                    const imageUrl = item.image || "";
                    const imageHtml = imageUrl
                        ? `<img src="${escapeHtmlAttr(imageUrl)}" style="width:50px;height:50px;object-fit:contain;" alt="">`
                        : '<span style="color:#999;">—</span>';
                    const rating = item.rating
                        ? `<span style="color:#ffc107;">${parseFloat(item.rating).toFixed(1)} <i class="fa fa-star"></i></span>`
                        : '<span style="color:#999;">—</span>';
                    const reviews = item.reviews
                        ? `<span>${parseInt(item.reviews, 10).toLocaleString()}</span>`
                        : '<span style="color:#999;">—</span>';

                    html += `<tr class="${rowClass}">
                        <td class="text-center"><strong>${index + 1}</strong></td>
                        <td class="text-center">${imageHtml}</td>
                        <td><span class="text-primary fw-semibold" style="font-size:11px;">${escapeHtmlAttr(item.asin || "N/A")}</span></td>
                        <td style="font-size:11px;" title="${escapeHtmlAttr(productTitle)}">${escapeHtmlAttr(productTitle.length > 60 ? productTitle.substring(0, 60) + "…" : productTitle)}</td>
                        <td style="font-size:11px;">${escapeHtmlAttr(sellerName)}</td>
                        <td><strong>${priceFormatted}${isLowest ? ' <i class="fa fa-trophy text-success"></i>' : ""}${ignored ? ' <span class="badge bg-secondary">Ignored</span>' : ''}</strong></td>
                        <td class="text-center">${rating}</td>
                        <td class="text-center">${reviews}</td>
                        <td class="text-center">
                            <a href="${escapeHtmlAttr(productLink)}" target="_blank" rel="noopener" class="btn btn-sm btn-info" title="View product">
                                <i class="fa fa-external-link"></i>
                            </a>
                        </td>
                        <td class="text-center align-middle">${LmpIgnore.checkbox(item, 'amazon', toaCurrentLmp.sku || '')}</td>
                    </tr>`;
                });

                html += "</tbody></table></div>";
                $("#toaLmpDataList").html(html);
            }
            LmpIgnore.bind({
                modal: '#toaLmpModal',
                marketplace: 'amazon',
                sku: function() { return toaCurrentLmp.sku; },
                onToggled: function(id, ignored) {
                    toaCurrentLmp.competitors.forEach(function(c) {
                        if (String(c.id) === String(id)) c.ignored = ignored;
                    });
                    renderToaLmpCompetitorsList(toaCurrentLmp.competitors, LmpIgnore.l1(toaCurrentLmp.competitors, 'price'));
                }
            });

            function loadToaLmpModal(sku) {
                toaCurrentLmp.sku = sku || '';
                $("#toaLmpSku").text(sku);
                const modal = new bootstrap.Modal(document.getElementById("toaLmpModal"));
                modal.show();

                $("#toaLmpDataList").html(`
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Loading competitors...</p>
                    </div>
                `);

                $.ajax({
                    url: "/amazon/competitors",
                    method: "GET",
                    data: { sku: sku },
                    success: function (response) {
                        if (response.success) {
                            renderToaLmpCompetitorsList(response.competitors, response.lowest_price);
                        } else {
                            $("#toaLmpDataList").html(
                                '<div class="alert alert-warning"><i class="fa fa-info-circle"></i> No competitors found for this SKU.</div>'
                            );
                        }
                    },
                    error: function () {
                        $("#toaLmpDataList").html(
                            '<div class="alert alert-warning"><i class="fa fa-info-circle"></i> Could not load competitor data.</div>'
                        );
                    }
                });
            }

            $(document).on("click", ".toa-view-lmp-competitors", function (e) {
                e.preventDefault();
                const sku = $(this).data("sku");
                if (sku) {
                    loadToaLmpModal(sku);
                }
            });

            globalPreview.addEventListener("mouseenter", () => clearTimeout(hideTimeout));
            globalPreview.addEventListener("mouseleave", () => {
                globalPreview.style.display = "none";
            });

            document.getElementById('toa-cl-items-list').addEventListener('change', function (e) {
                const chk = e.target.closest('.toa-cl-item-chk');
                if (!chk) return;
                const idx = parseInt(chk.dataset.idx, 10);
                if (toaClState.items[idx]) toaClState.items[idx].checked = chk.checked;
                syncToaClActionButtons();
            });
            document.getElementById('toa-cl-items-list').addEventListener('click', function (e) {
                const btn = e.target.closest('.toa-cl-remove-item');
                if (!btn) return;
                const idx = parseInt(btn.dataset.idx, 10);
                if (!isNaN(idx)) {
                    toaClState.items.splice(idx, 1);
                    renderToaClItemsList();
                }
            });
            document.getElementById('toa-cl-add-item-btn').addEventListener('click', function () {
                const input = document.getElementById('toa-cl-new-item');
                const label = (input.value || '').trim();
                if (!label) return;
                const id = 'custom_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);
                toaClState.items.push({ id: id, label: label, checked: false });
                input.value = '';
                renderToaClItemsList();
            });
            document.getElementById('toa-cl-new-item').addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    document.getElementById('toa-cl-add-item-btn').click();
                }
            });
            document.getElementById('toa-cl-clear-btn').addEventListener('click', function () { saveToaClChecklist('clear_to_load'); });
            document.getElementById('toa-cl-escalate-btn').addEventListener('click', function () { saveToaClChecklist('escalate'); });
            document.getElementById('toa-bulk-cl-btn').addEventListener('click', function () {
                const selected = getToaActiveSelectedRows();
                if (!selected.length) {
                    alert('Select one or more rows with checkboxes first.');
                    return;
                }
                openToaClModal('bulk', selected);
            });

            // ── Days history graph (same Chart.js format as Forecast Available %) ──
            let toaDaysChartInstance = null;
            let toaDaysChartDays = 30;
            let toaDaysChartAjax = null;
            var toaDaysPersistTimer = null;
            var toaBadgeLastPersistedJson = '';
            var toaBadgePrev = null;        // previous-day value per badge (from /badge-trends)
            var toaBadgeTrendsLoading = false;
            var toaBadgeLive = {};          // exact live value per badge
            var toaHistMetric = 'days';

            // One entry per summary badge. `lower` = a lower value is the good direction
            // (dot / chart colours flip, like ACOS elsewhere).
            var TOA_BADGE_METRICS = {
                pending:       { label: 'Pending',       lower: true  },
                suppliers:     { label: 'Suppliers',     lower: false },
                find_supplier: { label: 'Find Supplier', lower: true  },
                link_m:        { label: 'Link M',        lower: true  },
                categories:    { label: 'Categories',    lower: false },
                value:         { label: '$ Value',       lower: false },
                days:          { label: 'Days',          lower: true  },
                cbm:           { label: 'CBM',           lower: false },
            };

            /** Dot colour vs yesterday: green = moved in the good direction, red = bad, grey = same / no history. */
            function toaPaintHistDots() {
                document.querySelectorAll('.toa-hist-dot[data-metric]').forEach(function (dot) {
                    const metric = dot.getAttribute('data-metric');
                    const cfg = TOA_BADGE_METRICS[metric];
                    const live = toaBadgeLive[metric];
                    const prev = toaBadgePrev ? toaBadgePrev[metric] : null;
                    let cls = 'none';
                    let tip = (cfg ? cfg.label : metric) + ' history';
                    if (cfg && Number.isFinite(live) && prev !== null && prev !== undefined && Number.isFinite(Number(prev))) {
                        const diff = live - Number(prev);
                        if (Math.abs(diff) < 0.05) {
                            cls = 'flat';
                            tip += ' — same as yesterday (' + Math.round(prev).toLocaleString('en-US') + ')';
                        } else {
                            const good = cfg.lower ? diff < 0 : diff > 0;
                            cls = good ? 'up' : 'down';
                            tip += ' — ' + (diff > 0 ? '▲' : '▼') + ' ' + Math.round(Math.abs(diff)).toLocaleString('en-US') +
                                ' vs yesterday (' + Math.round(prev).toLocaleString('en-US') + ')';
                        }
                    }
                    dot.classList.remove('up', 'down', 'flat', 'none');
                    dot.classList.add(cls);
                    dot.title = tip;
                });
            }

            function toaLoadBadgeTrends() {
                if (toaBadgeTrendsLoading) return;
                toaBadgeTrendsLoading = true;
                fetch('/to-order-analysis/badge-trends', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        toaBadgeTrendsLoading = false;
                        if (res && res.success && res.prev) {
                            toaBadgePrev = res.prev;
                            toaPaintHistDots();
                        }
                    })
                    .catch(function () { toaBadgeTrendsLoading = false; });
            }

            /** Called from updateCounts(): store exact values, repaint dots, persist today's snapshot (debounced). */
            function toaBadgeLiveUpdate(values) {
                const metrics = {};
                Object.keys(values).forEach(function (k) {
                    const n = Number(values[k]);
                    if (!Number.isFinite(n)) return;
                    toaBadgeLive[k] = n;
                    metrics[k] = Math.round(n * 10) / 10;
                });
                if (toaBadgePrev === null) toaLoadBadgeTrends(); else toaPaintHistDots();

                const json = JSON.stringify(metrics);
                if (json === toaBadgeLastPersistedJson) return;
                clearTimeout(toaDaysPersistTimer);
                toaDaysPersistTimer = setTimeout(function () {
                    toaBadgeLastPersistedJson = json;
                    const params = new URLSearchParams({ days: '1', persist_only: '1' });
                    Object.keys(metrics).forEach(function (k) { params.set('metrics[' + k + ']', String(metrics[k])); });
                    fetch('/to-order-analysis/days-history?' + params.toString(), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    }).catch(function () {});
                }, 1500);
            }

            function toaDaysRangeLabel(days) {
                if (!days || days <= 0) return 'Lifetime';
                return days + ' Days';
            }

            function toaHistTitle() {
                const cfg = TOA_BADGE_METRICS[toaHistMetric] || { label: toaHistMetric };
                return 'Order — ' + cfg.label + ' (Rolling ' + toaDaysRangeLabel(toaDaysChartDays) + ')';
            }

            function showToaDaysChart(metric) {
                toaHistMetric = TOA_BADGE_METRICS[metric] ? metric : 'days';
                toaDaysChartDays = 30;
                const rangeEl = document.getElementById('toaDaysChartRange');
                if (rangeEl) rangeEl.value = '30';
                const titleEl = document.getElementById('toaDaysChartTitle');
                if (titleEl) titleEl.textContent = toaHistTitle();
                const modalEl = document.getElementById('toaDaysChartModal');
                if (!modalEl) return;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                loadToaDaysChart();
            }

            function loadToaDaysChart() {
                const loading = document.getElementById('toaDaysChartLoading');
                const container = document.getElementById('toaDaysChartContainer');
                const noData = document.getElementById('toaDaysChartNoData');
                if (toaDaysChartAjax && typeof toaDaysChartAjax.abort === 'function') {
                    try { toaDaysChartAjax.abort(); } catch (e) {}
                }
                if (loading) loading.style.display = 'block';
                if (container) container.style.display = 'none';
                if (noData) noData.style.display = 'none';

                const badgeValue = toaBadgeLive[toaHistMetric];
                const params = new URLSearchParams();
                params.set('days', String(toaDaysChartDays));
                params.set('metric', toaHistMetric);
                if (Number.isFinite(badgeValue)) params.set('badge_value', String(Math.round(badgeValue * 10) / 10));

                const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
                toaDaysChartAjax = controller || null;
                fetch('/to-order-analysis/days-history?' + params.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    signal: controller ? controller.signal : undefined,
                })
                    .then(function (r) { return r.json(); })
                    .then(function (response) {
                        toaDaysChartAjax = null;
                        if (loading) loading.style.display = 'none';
                        if (response && response.success && response.data && response.data.length) {
                            if (container) container.style.display = 'flex';
                            renderToaDaysChart(response.data);
                        } else if (noData) {
                            noData.style.display = 'block';
                        }
                    })
                    .catch(function (err) {
                        if (err && err.name === 'AbortError') return;
                        toaDaysChartAjax = null;
                        if (loading) loading.style.display = 'none';
                        if (noData) noData.style.display = 'block';
                    });
            }

            function renderToaDaysChart(data) {
                // Same Chart.js UI as /all-marketplace-master adBreakdownChart.
                const canvas = document.getElementById('toaDaysChart');
                if (!canvas || typeof Chart === 'undefined') return;
                const ctx = canvas.getContext('2d');
                if (toaDaysChartInstance) {
                    toaDaysChartInstance.destroy();
                    toaDaysChartInstance = null;
                }

                const labels = data.map(function (d) { return d.date; });
                const values = data.map(function (d) { return Number(d.value) || 0; });
                const dataMin = Math.min.apply(null, values);
                const dataMax = Math.max.apply(null, values);
                const sorted = values.slice().sort(function (a, b) { return a - b; });
                const mid = Math.floor(sorted.length / 2);
                const median = sorted.length % 2 !== 0
                    ? sorted[mid]
                    : (sorted[mid - 1] + sorted[mid]) / 2;
                const range = dataMax - dataMin || 1;
                const yMin = Math.max(0, dataMin - range * 0.1);
                const yMax = dataMax + range * 0.1;
                const fmtVal = function (v) { return Math.round(v).toLocaleString('en-US'); };

                // Reference panel — same colors as /all-marketplace-master
                // (positive = red, zero = green) for lower-is-better badges (Days, Pending, Find Supplier, Link M).
                // Higher-is-better badges (Suppliers, Categories, $ Value, CBM) flip: positive = green, zero = grey.
                const histCfg = TOA_BADGE_METRICS[toaHistMetric] || { label: toaHistMetric, lower: true };
                const lowerBetter = !!histCfg.lower;
                const refRed = lowerBetter ? '#dc3545' : '#198754';
                const refGray = '#6c757d';
                const refGreen = lowerBetter ? '#198754' : '#dc3545';
                const highestEl = document.getElementById('toaDaysHighest');
                const medianEl = document.getElementById('toaDaysMedian');
                const lowestEl = document.getElementById('toaDaysLowest');
                if (highestEl) {
                    highestEl.textContent = fmtVal(dataMax);
                    highestEl.style.color = dataMax === 0 ? refGreen : dataMax > 0 ? refRed : refGray;
                }
                if (medianEl) {
                    medianEl.textContent = fmtVal(median);
                    medianEl.style.color = median === 0 ? refGreen : median > 0 ? refRed : refGray;
                }
                if (lowestEl) {
                    lowestEl.textContent = fmtVal(dataMin);
                    lowestEl.style.color = dataMin === 0 ? refGreen : dataMin > 0 ? refRed : refGray;
                }

                // Dot colors inverted (like ACOS): lower vs yesterday = green (good), higher = red.
                // Higher-is-better badges flip the colours.
                const goodColor = '#28a745';
                const badColor = '#dc3545';
                const dotColors = values.map(function (v, i) {
                    if (i === 0) return '#6c757d';
                    if (v === values[i - 1]) return '#6c757d';
                    const down = v < values[i - 1];
                    return (down === lowerBetter) ? goodColor : badColor;
                });
                const labelColors = values.map(function (v) {
                    return v === 0 ? refGreen : v > 0 ? refRed : refGray;
                });

                const medianLinePlugin = {
                    id: 'toaDaysMedianLine',
                    afterDraw: function (chart) {
                        const yScale = chart.scales.y;
                        const xScale = chart.scales.x;
                        const c = chart.ctx;
                        const yPixel = yScale.getPixelForValue(median);
                        c.save();
                        c.setLineDash([6, 4]);
                        c.strokeStyle = '#6c757d';
                        c.lineWidth = 1.2;
                        c.beginPath();
                        c.moveTo(xScale.left, yPixel);
                        c.lineTo(xScale.right, yPixel);
                        c.stroke();
                        c.restore();
                    }
                };
                const valueLabelsPlugin = {
                    id: 'toaDaysValueLabels',
                    afterDatasetsDraw: function (chart) {
                        const dataset = chart.data.datasets[0];
                        const meta = chart.getDatasetMeta(0);
                        const c = chart.ctx;
                        c.save();
                        c.font = 'bold 11px Inter, system-ui, sans-serif';
                        c.textAlign = 'center';
                        c.textBaseline = 'bottom';
                        meta.data.forEach(function (point, i) {
                            const offsetY = (i % 2 === 0) ? -10 : -20;
                            c.fillStyle = labelColors[i];
                            c.fillText(fmtVal(dataset.data[i]), point.x, point.y + offsetY);
                        });
                        c.restore();
                    }
                };

                toaDaysChartInstance = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: histCfg.label,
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
                            pointBorderWidth: 1.5
                        }]
                    },
                    plugins: [medianLinePlugin, valueLabelsPlugin],
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { top: 26, left: 2, right: 2, bottom: 2 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                titleFont: { size: 10 },
                                bodyFont: { size: 10 },
                                padding: 6,
                                callbacks: {
                                    label: function (context) {
                                        const idx = context.dataIndex;
                                        const parts = ['Value: ' + fmtVal(context.raw)];
                                        if (idx > 0) {
                                            const diff = context.raw - values[idx - 1];
                                            const arrow = diff < 0 ? '▼' : diff > 0 ? '▲' : '▬';
                                            parts.push('vs Yesterday: ' + arrow + ' ' + fmtVal(Math.abs(diff)));
                                        }
                                        if (idx >= 7) {
                                            const diff7 = context.raw - values[idx - 7];
                                            const arrow7 = diff7 < 0 ? '▼' : diff7 > 0 ? '▲' : '▬';
                                            parts.push('vs 7d Ago: ' + arrow7 + ' ' + fmtVal(Math.abs(diff7)));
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
                                ticks: {
                                    font: { size: 9 },
                                    callback: function (value) { return fmtVal(value); }
                                }
                            },
                            x: {
                                ticks: {
                                    maxRotation: 45,
                                    minRotation: 45,
                                    autoSkip: false,
                                    maxTicksLimit: Math.max(labels.length, 31),
                                    font: { size: 8 }
                                }
                            }
                        }
                    }
                });
            }

            document.getElementById('toaDaysChartRange')?.addEventListener('change', function () {
                const days = parseInt(this.value, 10);
                if (days === toaDaysChartDays) return;
                toaDaysChartDays = days;
                const titleEl = document.getElementById('toaDaysChartTitle');
                if (titleEl) {
                    titleEl.textContent = toaHistTitle();
                }
                loadToaDaysChart();
            });

            // History dots on every summary badge. stopPropagation so the Find Supplier / Link M
            // filter toggles and the Days badge click don't also fire.
            document.querySelectorAll('.toa-hist-dot[data-metric]').forEach(function (dot) {
                const open = function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    showToaDaysChart(dot.getAttribute('data-metric'));
                };
                dot.addEventListener('click', open);
                dot.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') open(e);
                });
            });

            // Days badge keeps its existing "click for history" behaviour.
            const toaDaysBadgeEl = document.getElementById('toaDaysBadge');
            if (toaDaysBadgeEl) {
                toaDaysBadgeEl.addEventListener('click', function () { showToaDaysChart('days'); });
                toaDaysBadgeEl.addEventListener('keydown', function (e) {
                    if ((e.key === 'Enter' || e.key === ' ') && e.target === toaDaysBadgeEl) {
                        e.preventDefault();
                        showToaDaysChart('days');
                    }
                });
            }
        });
    </script>
@endsection
