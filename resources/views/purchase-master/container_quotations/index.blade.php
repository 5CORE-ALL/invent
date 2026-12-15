@extends('layouts.vertical', ['title' => 'Quotations Container'])
@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            padding: 8px 16px; margin: 0 4px; border-radius: 6px; font-size: 0.95rem; font-weight: 500;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active { background: #2563eb; color: #fff; }
        .qc-q-btn {
            width: 28px; height: 28px; border-radius: 50%; border: 2px solid #94a3b8; background: #fff;
            color: #64748b; font-weight: 800; font-size: 14px; line-height: 1; padding: 0; cursor: pointer;
        }
        .qc-q-btn:hover { border-color: #2563eb; color: #2563eb; }
        .qc-q-btn.filled { background: #16a34a; border-color: #16a34a; color: #fff; }
        .qc-q-btn.filled:hover { background: #15803d; border-color: #15803d; color: #fff; }
        .qc-qr-btn {
            min-width: 40px; height: 28px; border-radius: 14px; border: 2px solid #94a3b8; background: #fff;
            color: #64748b; font-weight: 800; font-size: 12px; line-height: 1; padding: 0 8px; cursor: pointer;
        }
        .qc-qr-btn:hover { border-color: #2563eb; color: #2563eb; }
        .qc-qr-btn.filled { background: #2563eb; border-color: #2563eb; color: #fff; }
        .qc-qr-btn.filled:hover { background: #1d4ed8; border-color: #1d4ed8; }
        .qc-qr-btn .qc-qr-count { font-weight: 600; margin-left: 4px; opacity: .9; }
        .qr-shot-img { height: 34px; max-width: 64px; object-fit: cover; border: 1px solid #cbd5e1; border-radius: 4px; display: block; }
        .qr-manual-badge { font-size: .65rem; letter-spacing: .02em; }
        #qfModal .qf-extra-row > td { text-align: left !important; background: #fffbeb; border-top: 0; }
        #qfModal .qf-extra-text { white-space: pre-wrap; word-break: break-word; max-height: 140px; overflow: auto; font-size: .78rem; }
        #qfModal .qf-extra-img { max-height: 90px; max-width: 160px; object-fit: cover; border: 1px solid #cbd5e1; border-radius: 4px; }
        .qc-gmail-fabs {
            position: fixed; top: 78px; right: 22px; z-index: 1040; display: flex; flex-direction: column; gap: 10px;
        }
        .qc-gmail-fab {
            position: relative; width: 48px; height: 48px; border-radius: 50%;
            background: #fff; border: 1px solid #e3ebf0; display: flex; align-items: center; justify-content: center;
            box-shadow: 0 8px 22px -6px rgba(15, 42, 61, .45); transition: transform .15s ease, box-shadow .15s ease;
        }
        .qc-gmail-tag {
            position: absolute; right: -2px; bottom: -2px; min-width: 16px; height: 16px; padding: 0 3px;
            border-radius: 8px; background: #0f2a3d; color: #fff; font-size: 9px; font-weight: 800; line-height: 16px; text-align: center;
        }
        .qc-gmail-fab:hover { transform: translateY(-2px) scale(1.06); box-shadow: 0 12px 26px -6px rgba(15, 42, 61, .55); }
        .qc-l-dot {
            width: 16px; height: 16px; border-radius: 50%; border: 2px solid #15803d; background: #22c55e;
            padding: 0; cursor: pointer; box-shadow: 0 0 0 3px rgba(34, 197, 94, .2); vertical-align: middle;
        }
        .qc-l-dot:hover { background: #16a34a; box-shadow: 0 0 0 4px rgba(34, 197, 94, .3); }
        #qfModal .modal-dialog { margin: .5rem auto; }
        #qfModal .modal-body { padding: 10px 18px; }
        #qfModal .modal-header { padding: 10px 18px !important; }
        #qfModal .modal-footer { padding: 8px 18px !important; }
        #qfModal .form-control { padding: .2rem .5rem; font-size: .8rem; min-height: 0; }
        #qfModal .form-label { margin-bottom: 1px; font-size: .75rem; }
        #qfModal table { font-size: .78rem; }
        #qfModal #qfRequestsWrap table th, #qfModal #qfRequestsWrap table td { text-align: center !important; vertical-align: middle; }
        #qfModal #qfRequestsWrap table th { line-height: 1.2; }
        #qfModal table th, #qfModal table td { padding: .25rem .4rem; }
        #qfModal .qf-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
        @media (max-width: 991px) { #qfModal .qf-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        /* QR Form: full-height drawer docked on the right */
        #qfModal .modal-dialog.qf-drawer { position: fixed; top: 0; right: 0; bottom: 0; margin: 0; width: min(1320px, 97vw); max-width: none; height: 100vh; }
        #qfModal.fade .modal-dialog.qf-drawer { transform: translateX(100%); transition: transform .28s ease-out; }
        #qfModal.show .modal-dialog.qf-drawer { transform: none; }
        #qfModal .qf-drawer .modal-content { height: 100%; max-height: 100%; border-radius: 18px 0 0 18px !important; overflow: hidden; background: #f8fafc; box-shadow: -18px 0 50px -12px rgba(15, 23, 42, .45) !important; }
        #qfModal .qf-drawer .modal-header { padding: 14px 24px !important; background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%) !important; }
        #qfModal .qf-drawer .modal-title { font-size: 1.1rem; letter-spacing: .01em; }
        #qfModal .qf-drawer .modal-body { padding: 18px 24px 28px; }
        #qfModal .qf-drawer .modal-body > .d-flex.align-items-center { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 12px; margin-bottom: 10px !important; }
        #qfModal .qf-drawer #qfQuoteBody, #qfModal .qf-drawer #qfQ { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px !important; }
        #qfModal .qf-drawer #qfQ { margin-left: 0; margin-right: 0; }
        #qfModal .qf-drawer #qfRequestsWrap { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; overflow: visible; box-shadow: 0 6px 18px -10px rgba(15, 23, 42, .25); }
        #qfModal .qf-drawer #qfRequestsWrap table { font-size: .84rem; margin-bottom: 0; }
        #qfModal .qf-drawer #qfRequestsWrap table th, #qfModal .qf-drawer #qfRequestsWrap table td { padding: .55rem .5rem; }
        #qfModal .qf-drawer #qfRequestsWrap thead th { position: sticky; top: -18px; z-index: 3; font-size: .78rem; text-transform: uppercase; letter-spacing: .03em; }
        #qfModal .qf-drawer #qfRequestsWrap thead th:first-child { border-top-left-radius: 9px; }
        #qfModal .qf-drawer #qfRequestsWrap thead th:last-child { border-top-right-radius: 9px; }
        #qfModal .qf-drawer #qfRequests > tr:hover > td { background-color: #eff6ff; }
        #qfModal .qf-drawer #qfRequests > tr.table-success > td { background-color: #dcfce7 !important; }
        #qfModal .qf-drawer #qfRequests > tr.qf-approved > td { background-color: #bbf7d0 !important; }
        #qfModal .qf-drawer .qf-grid { gap: 12px; }
        #qfModal .qf-drawer .form-control { font-size: .86rem; padding: .3rem .6rem; border-radius: 8px; }
        #qfModal .qf-drawer .form-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: #64748b; margin-bottom: 3px; }
        #qfModal .qf-drawer .qf-fe-box .form-label { color: #475569; }
        @media (max-width: 1100px) { #qfModal .qf-drawer #qfRequestsWrap { overflow-x: auto; } #qfModal .qf-drawer #qfRequestsWrap thead th { position: static; } }
        .qz-page .tabulator-row.qc-row-approved, .qz-page .tabulator-row.qc-row-approved .tabulator-cell, .qz-page .tabulator-row.qc-row-approved:hover { background-color: #bbf7d0 !important; }
        #qfModal tr.qf-approved > td { background-color: #bbf7d0 !important; box-shadow: none !important; }
        .qz-page .tabulator-row.qc-row-hidden { opacity: .55; }
        .qc-addr-dot { display: inline-block; width: 12px; height: 12px; border-radius: 50%; background: #22c55e; border: 2px solid #15803d; vertical-align: middle; cursor: help; }
        .qc-copy-btn { border: 0; background: transparent; color: #4a6272; padding: 2px 5px; margin-left: 4px; border-radius: 6px; cursor: pointer; vertical-align: middle; }
        .qc-copy-btn:hover { background: #e6f4f4; color: #0f766e; }
        .qc-copy-btn.copied { color: #16a34a; }
        .qz-page .tabulator .tabulator-cell, .qz-page .tabulator .tabulator-col-title { font-size: .82rem; }
        .qz-page .tabulator .tabulator-cell { padding: 6px 4px; }
        /* header words never break in the middle; multi-word headers wrap only at spaces */
        .qz-page .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title { word-break: keep-all; overflow-wrap: normal; hyphens: none; white-space: normal; font-size: .76rem; line-height: 1.15; }
        .qz-page .tabulator .tabulator-header .tabulator-col .tabulator-col-content { padding: 6px 2px; }
        .qz-page .tabulator .tabulator-header .tabulator-col .tabulator-col-content { padding: 6px 4px; }
        /* Draft email: grow to fit the whole message (the page scrolls if the screen is short) */
        #draftModal .modal-body { overflow: visible; }
        #draftModal #dfBody { min-height: 40vh; }
        .qc-wrap2 {
            white-space: normal; line-height: 1.25; max-height: 2.5em; overflow: hidden;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; word-break: break-word;
        }
        .qc-qf-btn, .qc-send-btn, .qc-draft-btn {
            height: 28px; border-radius: 14px; border: 2px solid #94a3b8; background: #fff; color: #64748b;
            font-weight: 700; font-size: 12px; line-height: 1; padding: 0 10px; cursor: pointer; white-space: nowrap;
        }
        .qc-qf-btn:hover, .qc-send-btn:hover, .qc-draft-btn:hover { border-color: #2563eb; color: #2563eb; }
        .qc-qf-btn.filled { background: #16a34a; border-color: #16a34a; color: #fff; }
        .qc-qf-btn.low { border-color: #dc2626; color: #dc2626; background: #fef2f2; }
        .qc-qf-btn.low:hover { border-color: #b91c1c; color: #b91c1c; }
        .qc-qf-btn.changed { border-color: #dc2626; box-shadow: 0 0 0 2px rgba(220, 38, 38, .25); }
        .qc-alert-tri { color: #dc2626; font-size: 14px; margin-right: 4px; animation: qcPulse 1.4s ease-in-out infinite; }
        .qc-qf-btn.filled .qc-alert-tri { color: #fecaca; }
        @keyframes qcPulse { 0%, 100% { opacity: 1; } 50% { opacity: .45; } }
        .qc-send-btn.filled { background: #2563eb; border-color: #2563eb; color: #fff; }
        .qc-qf-btn[disabled], .qc-send-btn[disabled], .qc-draft-btn[disabled] { opacity: .5; cursor: not-allowed; }
        .qf-locked { background: #f8fafc !important; }
        .qf-sec-toggle { border: 1px solid #cbd5e1; background: #fff; width: 28px; height: 28px; margin-right: 10px; border-radius: 6px; color: #334155; line-height: 1; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; }
        .qf-sec-toggle:hover { background: #f1f5f9; color: #0f172a; }
        .qf-sec-toggle i { transition: transform .15s; font-size: .9rem; }
        .qf-sec-toggle.collapsed i { transform: rotate(-90deg); }
        #qrModal .modal-dialog { max-width: 98vw; width: 98vw; margin-left: auto; margin-right: auto; }
        #qrTable input { min-width: 110px; }
        #qrTable tr.qr-lowest td { background: #ecfdf5; }
        /* ───────── Zen UI ───────── */
        .qz-page { --qz-ink:#0f2a3d; --qz-teal:#2a9d9f; --qz-teal-d:#1f7f81; --qz-soft:#f4f8fa; --qz-line:#e3ebf0; }
        .qz-hero {
            position: relative; overflow: hidden; border-radius: 22px; margin: 4px 0 22px; min-height: 240px;
            background: #0f2a3d url('{{ asset('images/quotations-cargo-ship.jpg') }}') right 56% / cover no-repeat;
            box-shadow: 0 18px 40px -22px rgba(15, 42, 61, .55);
        }
        .qz-hero::before {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(95deg, rgba(10, 32, 48, .92) 0%, rgba(10, 32, 48, .7) 34%, rgba(10, 32, 48, .1) 62%, rgba(10, 32, 48, 0) 100%);
        }
        .qz-hero-inner { position: relative; z-index: 1; padding: 26px 34px 30px; color: #fff; }
        .qz-logo {
            display: inline-flex; align-items: center; background: #fff; border-radius: 14px; padding: 9px 18px;
            box-shadow: 0 10px 24px -12px rgba(0, 0, 0, .5);
        }
        .qz-logo img { height: 40px; width: auto; display: block; }
        .qz-hero h1 { font-size: 2rem; font-weight: 700; letter-spacing: .01em; margin: 18px 0 4px; color: #fff; }
        .qz-hero p { margin: 0; color: rgba(255, 255, 255, .78); font-size: .98rem; max-width: 520px; }
        .qz-chips { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 18px; }
        .qz-chip {
            background: rgba(255, 255, 255, .14); border: 1px solid rgba(255, 255, 255, .28); backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px); color: #fff; border-radius: 999px; padding: 5px 14px; font-size: .82rem; font-weight: 600;
        }
        .qz-page > .row .card { border: 1px solid var(--qz-line); border-radius: 20px; box-shadow: 0 14px 36px -26px rgba(15, 42, 61, .5) !important; }
        .qz-page .card-body { padding: 22px 24px; }
        .qz-page .form-control, .qz-page .form-select, .qz-page .input-group-text {
            border-color: var(--qz-line); border-radius: 12px; background-color: #fff;
        }
        .qz-page .input-group > .form-control { border-radius: 0 12px 12px 0; }
        .qz-page .input-group > .input-group-text { border-radius: 12px 0 0 12px; }
        .qz-page .form-control:focus, .qz-page .form-select:focus {
            border-color: var(--qz-teal); box-shadow: 0 0 0 .22rem rgba(42, 157, 159, .16);
        }
        .qz-page .form-label { color: #4a6272; font-size: .82rem; }
        .qz-page .btn { border-radius: 999px; font-weight: 600; padding-left: 16px; padding-right: 16px; }
        .qz-page .btn-primary { background: var(--qz-teal); border-color: var(--qz-teal); }
        .qz-page .btn-primary:hover, .qz-page .btn-primary:focus { background: var(--qz-teal-d); border-color: var(--qz-teal-d); }
        .qz-page .btn-outline-primary { color: var(--qz-teal-d); border-color: var(--qz-teal); }
        .qz-page .btn-outline-primary:hover { background: var(--qz-teal); border-color: var(--qz-teal); color: #fff; }
        .qz-page .btn-outline-primary .badge { background: var(--qz-teal) !important; }
        .qz-page .btn-outline-primary:hover .badge { background: #fff !important; color: var(--qz-teal-d); }
        .qz-page .btn-outline-secondary { border-color: #b8c7d1; color: #4a6272; }
        .qz-page .btn-outline-secondary:hover { background: #4a6272; border-color: #4a6272; color: #fff; }
        #qc-count { background: var(--qz-soft) !important; border: 1px solid var(--qz-line); border-radius: 999px; font-size: .85rem !important; padding: 7px 14px; }
        /* table */
        .qz-page .tabulator { border: 1px solid var(--qz-line); border-radius: 14px; overflow: hidden; background: #fff; }
        .qz-page .tabulator .tabulator-header { background: var(--qz-soft); border-bottom: 1px solid var(--qz-line); }
        .qz-page .tabulator .tabulator-header .tabulator-col { background: var(--qz-soft); border-right-color: var(--qz-line); color: var(--qz-ink); }
        .qz-page .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title-holder { text-align: center; }
        .qz-page .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            text-align: center; width: 100%; padding-right: 0; white-space: normal;
        }
        .qz-page .tabulator-row { border-bottom: 1px solid #eef3f6; }
        .qz-page .tabulator-row:hover { background: #f0f8f8; }
        .qz-page .tabulator-row .tabulator-cell { border-right-color: #f0f4f7; text-align: center; }
        .qz-page .tabulator-row .tabulator-cell .qc-wrap2 { text-align: center; }
        .qz-page .tabulator .tabulator-footer { background: var(--qz-soft); border-top: 1px solid var(--qz-line); }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page { border-radius: 999px; }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active { background: var(--qz-teal, #2a9d9f); color: #fff; }
        /* modals */
        .qz-page .modal-content { border: 0 !important; border-radius: 22px; overflow: hidden; box-shadow: 0 30px 70px -28px rgba(15, 42, 61, .65) !important; }
        .qz-page .modal-header.bg-primary {
            position: relative; padding: 18px 24px;
            background: linear-gradient(100deg, rgba(10, 32, 48, .94), rgba(10, 32, 48, .6)), url('{{ asset('images/quotations-cargo-ship.jpg') }}') right 58% / cover !important;
        }
        .qz-page .modal-header .modal-title { font-size: 1.08rem; letter-spacing: .01em; }
        .qz-page .modal-body { background: #fff; padding: 22px 24px; }
        .qz-page .modal-footer { background: var(--qz-soft); border-top: 1px solid var(--qz-line); padding: 14px 24px; }
        .qz-page .modal .table thead th { background: var(--qz-soft); color: var(--qz-ink); border-bottom: 1px solid var(--qz-line); font-weight: 700; }
        #draftsModal { z-index: 1090; }
        #sdModal { z-index: 1080; }
        #fhModal { z-index: 1090; }
        /* QR Form "Requests sent" table: dark blue header */
        .qz-page #qfModal #qfRequestsWrap table thead th { background: #1e3a8a !important; color: #fff !important; border-bottom: 1px solid #172554; }
        .qz-page .modal .table > :not(caption) > * > * { border-color: #eef3f6; }
        .qz-page .alert { border-radius: 14px; border: 0; }
        .qz-page .qc-q-btn, .qz-page .qc-qr-btn, .qz-page .qc-qf-btn, .qz-page .qc-send-btn { transition: all .15s ease; }
        @media (max-width: 767px) {
            .qz-hero-inner { padding: 20px; }
            .qz-hero h1 { font-size: 1.5rem; }
            .qz-hero::before { background: linear-gradient(180deg, rgba(10, 32, 48, .85), rgba(10, 32, 48, .55)); }
        }    </style>
@endsection
@section('content')
    {{-- Floating Gmail shortcuts: inboxes where forwarder replies arrive --}}
    <div class="qc-gmail-fabs">
        <a href="https://mail.google.com/mail/?authuser=sourcing1@5core.com" target="_blank" rel="noopener"
           class="qc-gmail-fab" title="Open Gmail — sourcing1@5core.com" aria-label="Open Gmail (sourcing1@5core.com)">
            <svg viewBox="0 0 48 48" width="26" height="26" aria-hidden="true">
                <path fill="#4caf50" d="M45 16.2l-5 2.75-5 4.75V40h7c1.66 0 3-1.34 3-3V16.2z"/>
                <path fill="#1e88e5" d="M3 16.2l3.61 1.96L13 23.7V40H6c-1.66 0-3-1.34-3-3V16.2z"/>
                <polygon fill="#e53935" points="35,11.2 24,19.45 13,11.2 12,17 13,23.7 24,31.95 35,23.7 36,17"/>
                <path fill="#c62828" d="M3 12.3v3.9l10 7.5V11.2L9.88 8.87C8.44 7.8 6.67 7.47 5.2 7.9 3.9 8.26 3 9.38 3 12.3z"/>
                <path fill="#fbc02d" d="M45 12.3v3.9l-10 7.5V11.2l3.12-2.33c1.44-1.07 3.21-1.4 4.68-.97C44.1 8.26 45 9.38 45 12.3z"/>
            </svg>
            <span class="qc-gmail-tag">S</span>
        </a>
        <a href="https://mail.google.com/mail/?authuser=purchase@5core.com" target="_blank" rel="noopener"
           class="qc-gmail-fab" title="Open Gmail — purchase@5core.com" aria-label="Open Gmail (purchase@5core.com)">
            <svg viewBox="0 0 48 48" width="26" height="26" aria-hidden="true">
                <path fill="#4caf50" d="M45 16.2l-5 2.75-5 4.75V40h7c1.66 0 3-1.34 3-3V16.2z"/>
                <path fill="#1e88e5" d="M3 16.2l3.61 1.96L13 23.7V40H6c-1.66 0-3-1.34-3-3V16.2z"/>
                <polygon fill="#e53935" points="35,11.2 24,19.45 13,11.2 12,17 13,23.7 24,31.95 35,23.7 36,17"/>
                <path fill="#c62828" d="M3 12.3v3.9l10 7.5V11.2L9.88 8.87C8.44 7.8 6.67 7.47 5.2 7.9 3.9 8.26 3 9.38 3 12.3z"/>
                <path fill="#fbc02d" d="M45 12.3v3.9l-10 7.5V11.2l3.12-2.33c1.44-1.07 3.21-1.4 4.68-.97C44.1 8.26 45 9.38 45 12.3z"/>
            </svg>
            <span class="qc-gmail-tag">P</span>
        </a>
    </div>
    <div class="qz-page">
    <div class="qz-hero">
        <div class="qz-hero-inner">
            <span class="qz-logo"><img src="{{ asset('images/5core_logo_tight.png') }}" alt="5 Core"></span>
            <h1>Quotations Container</h1>
            <p>Request, compare and book freight quotes for every open container &mdash; calm, clear and in one place.</p>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-3 gap-3 flex-wrap">
                        <div class="input-group" style="max-width: 320px;">
                            <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="qc-search" class="form-control border-start-0"
                                placeholder="Search container, supplier, port…" autocomplete="off">
                        </div>
                        @if ($canEdit)
                            <button type="button" id="qc-forwarder-btn" class="btn btn-outline-primary btn-sm" style="border-radius: 6px;"
                                title="Choose the forwarders quote requests are sent to">
                                <i class="fas fa-truck-fast"></i> Forwarder <span class="badge bg-primary" id="qc-forwarder-count">0</span>
                            </button>
                            <button type="button" id="qc-text-btn" class="btn btn-outline-secondary btn-sm" style="border-radius: 6px;"
                                title="Edit the predefined email text sent to forwarders">
                                <i class="fas fa-pen-to-square"></i> Text
                            </button>
                            <button type="button" id="qc-drafts-btn" class="btn btn-outline-secondary btn-sm" style="border-radius: 6px;"
                                title="Saved email drafts — tick the one to send">
                                <i class="fas fa-envelope-open-text"></i> Draft emails
                            </button>
                            <button type="button" id="qc-add-container-btn" class="btn btn-primary btn-sm" style="border-radius: 6px;">
                                <i class="fas fa-plus"></i> Add Container
                            </button>
                        @endif
                        <select id="qc-hide-filter" class="form-select form-select-sm" style="width:auto;border-radius:6px;" title="Show or hide hidden containers">
                            <option value="visible" selected>All except hidden</option>
                            <option value="hidden">Hide (hidden only)</option>
                            <option value="all">All incl. hidden</option>
                        </select>
                        @if ($canEdit)
                            <button type="button" id="qc-hide-btn" class="btn btn-outline-secondary btn-sm" style="border-radius: 6px;" disabled
                                title="Tick containers in the first column, then hide them from the list">
                                <i class="fas fa-eye-slash"></i> <span id="qc-hide-btn-label">Hide selected</span>
                            </button>
                        @endif
                        <span class="badge fs-6 fw-semibold" id="qc-pending" style="background:#fff7e0;color:#92600a;border:1px solid #f1d58a;border-radius:999px;padding:7px 14px;font-size:.85rem !important;"
                            title="Containers in the list, not counting the hidden ones">Quotation Pending: <span id="qc-pending-n">0</span></span>
                        @if ($canEdit)
                            <span class="text-muted small">Click <b>Q</b> to enter or edit a container's quotation details.</span>
                        @else
                            <span class="text-muted small"><i class="fas fa-lock me-1"></i>View only — this form can be filled in by 5Core users only.</span>
                        @endif
                    </div>
                    <div id="quotations-container-table"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="qcModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-file-invoice-dollar me-2"></i>Quotation — <span id="qcModalContainer"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="qcForm" autocomplete="off">
                    <div class="modal-body">
                        <input type="hidden" name="container_number" id="qc_container_number">
                        <div class="alert alert-danger py-2 d-none" id="qcError"></div>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label fw-semibold">Supplier</label>
                                <input type="text" name="supplier" id="qc_supplier" class="form-control"
                                    list="qcSupplierList" placeholder="Type to search supplier…" maxlength="255">
                                <datalist id="qcSupplierList">
                                    @foreach ($suppliers as $s)
                                        <option value="{{ $s }}"></option>
                                    @endforeach
                                </datalist>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Container Size</label>
                                <input type="text" name="container_size" id="qc_container_size" class="form-control"
                                    list="qcSizeList" placeholder="e.g. 45'" maxlength="50">
                                <datalist id="qcSizeList">
                                    <option value="45'"></option>
                                    <option value="20GP"></option>
                                    <option value="40GP"></option>
                                    <option value="40HQ"></option>
                                    <option value="45HQ"></option>
                                    <option value="LCL"></option>
                                </datalist>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Gross Weight</label>
                                <input type="text" name="gross_weight" id="qc_gross_weight" class="form-control"
                                    placeholder="e.g. &lt; 15000 Kgs" maxlength="100">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Pickup Address Supplier</label>
                                <textarea name="pickup_address" id="qc_pickup_address" class="form-control" rows="2" maxlength="2000"></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Load Port</label>
                                <select name="loading_port" id="qc_loading_port" class="form-select">
                                    <option value="">Select load port</option>
                                    <option value="Ningbo">Ningbo</option>
                                    <option value="Guangzhou">Guangzhou</option>
                                    <option value="Tianjin">Tianjin</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Via Port</label>
                                <input type="text" name="via_port" id="qc_via_port" class="form-control" maxlength="255">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Discharge Port</label>
                                <input type="text" name="discharge_port" id="qc_discharge_port" class="form-control" maxlength="255">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="qcSaveBtn">
                            <i class="fas fa-save me-1"></i> Save
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade" id="qrModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-envelope-open-text me-2"></i>Quotes received — <span id="qrModalContainer"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="qrError"></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle" id="qrTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width:200px;">Forwarder</th>
                                    <th style="min-width:150px;">Shipping Line</th>
                                    <th style="min-width:150px;">Landing Sea Port</th>
                                    <th style="min-width:150px;">Est Dt Sail</th>
                                    <th>Pickup Charges ($)</th>
                                    <th>Document Charges ($)</th>
                                    <th>Freight ($)</th>
                                    <th>Total ($)</th>
                                    <th style="min-width:150px;">Screenshot</th>
                                    <th style="min-width:230px;">Mail text</th>
                                    <th style="width:40px;"></th>
                                </tr>
                            </thead>
                            <tbody id="qrBody"></tbody>
                        </table>
                    </div>
                    <datalist id="qcShippingLineList">
                        @foreach ($shippingLines as $sl)
                            <option value="{{ $sl }}"></option>
                        @endforeach
                    </datalist>
                    <datalist id="qcForwarderList">
                        @foreach ($forwarders as $f)
                            <option value="{{ $f['name'] }}">{{ !empty($f['reference']) ? $f['name'].' — '.$f['reference'] : $f['name'] }}</option>
                        @endforeach
                    </datalist>
                    <div class="text-muted small d-none" id="qrEmpty">No quotes entered yet — add the first forwarder quote.</div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-1" id="qrAddRow">
                        <i class="fas fa-plus me-1"></i> Add forwarder quote
                    </button>
                    <span class="text-muted small ms-2">All fields are mandatory. Total ($) is incl. of all charges. The cheapest total is highlighted.</span>
                    <div class="text-muted small mt-2"><span class="badge bg-warning text-dark">Manual</span> quotes you enter here can also carry a screenshot (use <b>Attach</b>, or click in the row and press <b>Ctrl+V</b> to paste one) and the text of the forwarder's mail. Both are optional.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="qrSaveBtn">
                        <i class="fas fa-save me-1"></i> Save
                    </button>
                </div>
            </div>
        </div>
    </div>    {{-- Combined QR Form (Q details read-only + forwarder quote section) --}}
    <div class="modal fade" id="qfModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable qf-drawer">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-file-lines me-2"></i>QR Form — <span id="qfContainer"></span><span class="fw-normal ms-3" id="qfSub" style="font-size:.85rem;opacity:.9;"></span></h5>
                    <button type="button" class="btn btn-sm btn-light ms-auto me-2 qc-open-drafts" title="Saved email drafts — tick the one to send"><i class="fas fa-envelope-open-text me-1"></i>Draft emails</button>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning py-1 mb-2 small d-none" id="qfNoQ">The Q details are not filled in yet — fill them with the Q button first.</div>
                    <div class="d-flex align-items-center mb-2">
                        <button type="button" class="qf-sec-toggle" data-target="qfQ" aria-expanded="true" title="Hide / show"><i class="fas fa-chevron-down"></i></button>
                        <div class="fw-bold text-uppercase small text-muted">Container details (from Q — auto-filled, not editable)</div>
                    </div>
                    <div class="row g-2 mb-2" id="qfQ"></div>
                    <div class="d-flex align-items-center mb-1">
                        <button type="button" class="qf-sec-toggle" data-target="qfQuoteBody" aria-expanded="true" title="Hide / show"><i class="fas fa-chevron-down"></i></button>
                        <div class="fw-bold text-uppercase small text-muted">Forwarder quote</div>
                        @if ($canEdit)
                            <button type="button" class="btn btn-sm btn-primary ms-auto" id="qfAddQuote" title="Add another forwarder quote"><i class="fas fa-plus me-1"></i> Add</button>
                        @endif
                    </div>
                    <div id="qfQuoteBody">
                    <div class="text-muted small mb-2">Forwarders fill this in through the link emailed to them. Use <b>+ Add</b> to enter another forwarder's quote yourself.</div>
                    <div class="qf-grid mb-2">
                        <div><label class="form-label small fw-semibold">Forwarder</label><input class="form-control qf-locked" disabled></div>
                        <div><label class="form-label small fw-semibold">Shipping Line</label><input class="form-control qf-locked" disabled></div>
                        <div><label class="form-label small fw-semibold">Est Dt Sail</label><input type="date" class="form-control qf-locked" disabled></div>
                        <div><label class="form-label small fw-semibold">Pickup Charges ($)</label><input class="form-control qf-locked" disabled></div>
                        <div><label class="form-label small fw-semibold">Document Charges ($)</label><input class="form-control qf-locked" disabled></div>
                        <div><label class="form-label small fw-semibold">Freight ($)</label><input class="form-control qf-locked" disabled></div>
                        <div><label class="form-label small fw-semibold">Total ($)</label><input class="form-control qf-locked" disabled></div>
                    </div>
                    </div>
                    <div class="d-flex align-items-center mb-2">
                        <button type="button" class="qf-sec-toggle" data-target="qfRequestsWrap" aria-expanded="true" title="Hide / show"><i class="fas fa-chevron-down"></i></button>
                        <div class="fw-bold text-uppercase small text-muted">Requests sent for this container</div>
                        @if ($canEdit)
                            <button type="button" class="btn btn-sm btn-outline-danger ms-auto me-2" id="qfClearSel" disabled title="Tick forwarders in the table, then clear their quotes so a fresh quote can be requested">
                                <i class="fas fa-eraser me-1"></i> Clear <span class="badge bg-light text-danger" id="qfClearCount">0</span>
                            </button>
                            <button type="button" class="btn btn-sm btn-primary" id="qfShowDraft" disabled title="Tick forwarders in the table, then show / edit / send the draft only to them">
                                <i class="fas fa-envelope-open-text me-1"></i> Show draft <span class="badge bg-light text-primary" id="qfSelCount">0</span>
                            </button>
                        @endif
                    </div>
                    <div class="table-responsive" id="qfRequestsWrap">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr>
                                <th style="width:34px;"><input type="checkbox" class="form-check-input" id="qfSelAll" title="Select all"></th><th>Rank</th><th>Forwarder</th><th>Email</th><th>Sent</th><th>Status</th>
                                <th>Shipping<br>Line</th><th>Est Dt<br>Sail</th><th>Pickup<br>Charges ($)</th><th>Document<br>Charges ($)</th><th>Freight<br>($)</th><th>Total<br>($)</th><th>Link</th><th style="min-width:120px;">Approved</th><th style="min-width:100px;">History</th><th style="width:60px;" title="Clear a forwarder's quote so a fresh one can be requested">Clear</th>
                            </tr></thead>
                            <tbody id="qfRequests"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Send quote requests to forwarders --}}
    <div class="modal fade" id="sendModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-paper-plane me-2"></i>Send quote request — <span id="sendContainer"></span></h5>
                    <button type="button" class="btn btn-sm btn-light ms-auto me-2 qc-open-drafts" title="Saved email drafts — tick the one to send"><i class="fas fa-envelope-open-text me-1"></i>Draft emails</button>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning py-2 d-none" id="sendNoQ">Fill in the Q details for this container before sending.</div>
                    <div class="alert alert-danger py-2 d-none" id="sendError"></div>
                    <div class="small text-muted mb-2 d-flex align-items-center gap-2 flex-wrap">
                        Each ticked forwarder gets a separate email from
                        <select id="sendFrom" class="form-select form-select-sm" style="width:auto;max-width:340px;" title="Mailbox this email is sent from">
                            @foreach ($senderOptions as $opt)
                                <option value="{{ $opt['key'] }}" @selected($opt['key'] === $senderKey)>{{ $opt['name'] }} &lt;{{ $opt['email'] }}&gt;</option>
                            @endforeach
                        </select>
                        with their own personal form link.
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                        <select id="sendTypeFilter" class="form-select form-select-sm" style="width: 180px;" title="Filter by type">
                            <option value="Supplier">Supplier</option>
                            <option value="Forwarders" selected>Forwarders</option>
                            <option value="Photographer">Photographer</option>
                        </select>
                        <div class="input-group input-group-sm" style="max-width: 240px;">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="sendSearch" class="form-control" placeholder="Search…" autocomplete="off">
                        </div>
                        <div class="form-check mb-0 ms-2">
                            <input class="form-check-input" type="checkbox" id="sendAll">
                            <label class="form-check-label small fw-semibold" for="sendAll">Select all shown</label>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm ms-auto" id="sendAddToggle"><i class="fas fa-plus"></i> Add</button>
                    </div>
                    <div class="border rounded p-2 bg-light mb-2 d-none" id="sendAddBox">
                        <div class="row g-2">
                            <div class="col-md-3"><input type="text" id="sendNewName" class="form-control form-control-sm" placeholder="Name *" maxlength="100"></div>
                            <div class="col-md-3"><input type="text" id="sendNewCompany" class="form-control form-control-sm" placeholder="Company" maxlength="100"></div>
                            <div class="col-md-3"><input type="email" id="sendNewEmail" class="form-control form-control-sm" placeholder="Email" maxlength="100"></div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-success flex-fill" id="sendNewSave">Save</button>
                                <button type="button" class="btn btn-sm btn-light" id="sendNewCancel">Cancel</button>
                            </div>
                        </div>
                        <div class="small text-muted mt-1">Saved with the type currently chosen in the filter.</div>
                    </div>
                    <div id="sendList" class="list-group mb-2"></div>
                    <div id="sendPreviewWrap" class="border rounded mt-3 d-none">
                        <div class="d-flex align-items-center gap-2 px-3 py-2 bg-light border-bottom">
                            <span class="fw-bold text-uppercase small text-muted"><i class="fas fa-eye me-1"></i>Email preview</span>
                            <select id="sendPreviewWho" class="form-select form-select-sm ms-auto" style="max-width: 260px;"></select>
                        </div>
                        <div class="px-3 py-2 small">
                            <div><span class="text-muted">From:</span> <span id="pvFrom"></span></div>
                            <div><span class="text-muted">To:</span> <span id="pvTo"></span></div>
                            <div><span class="text-muted">Subject:</span> <b id="pvSubject"></b></div>
                            <div><span class="text-muted">Attachment:</span> <i class="fas fa-file-pdf text-danger"></i> <span id="pvAttach"></span></div>
                            <hr class="my-2">
                            <div id="pvBody" style="line-height:1.5; word-break:break-word;"></div>
                        </div>
                    </div>
                    <div id="sendResults" class="mt-3"></div>
                </div>
                <div class="modal-footer">
                    <span class="badge bg-light text-dark me-auto" id="sendSelectedCount">0 selected</span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="sendBtn"><i class="fas fa-paper-plane me-1"></i> Send</button>
                </div>
            </div>
        </div>
    </div>

    {{-- L1 / L2 / L3: the three lowest quotes for a container --}}
    <div class="modal fade" id="lModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-ranking-star me-2"></i>Lowest quotes — <span id="lContainer"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr>
                                <th style="width:60px;">Rank</th><th>Forwarder</th><th>Shipping Line</th><th>Est Dt Sail</th>
                                <th class="text-end">Pickup Charges ($)</th><th class="text-end">Document Charges ($)</th><th class="text-end">Freight ($)</th><th class="text-end">Total ($)</th>
                                <th class="text-center" style="min-width:150px;">Approved</th>
                            </tr></thead>
                            <tbody id="lBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button></div>
            </div>
        </div>
    </div>

    {{-- Reason required when an approval is removed or moved to another quote --}}
    <div id="apReasonBox" class="d-none" style="position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.45);">
        <div class="bg-white rounded shadow p-3" style="max-width:480px;margin:12vh auto;">
            <div class="fw-bold mb-2">Change approval</div>
            <div class="small mb-2" id="apReasonText"></div>
            <label class="form-label small fw-semibold mb-1" for="apReasonInput">Reason <span class="text-danger">*</span></label>
            <textarea id="apReasonInput" class="form-control" rows="3" maxlength="1000" placeholder="Why is this approval being changed?"></textarea>
            <div id="apReasonErr" class="small text-danger mt-1 d-none">A reason is required.</div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-light" id="apReasonCancel">Cancel</button>
                <button type="button" class="btn btn-primary" id="apReasonOk">Save change</button>
            </div>
        </div>
    </div>

    {{-- Draft email (what will be sent), shown before sending --}}
    <div class="modal fade" id="draftModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl my-2">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-envelope-open-text me-2"></i>Draft email — <span id="draftContainer"></span></h5>
                    <button type="button" class="btn btn-sm btn-light ms-auto me-2 qc-open-drafts" title="Saved email drafts — tick the one to send"><i class="fas fa-envelope-open-text me-1"></i>Draft emails</button>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="draftError"></div>
                    <div class="alert alert-warning py-2 d-none" id="draftNoQ">The Q details are not filled in yet — the container fields below will show “-” until you fill them with the Q button.</div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="small text-muted" id="draftHint"></span>
                        <select id="draftWho" class="form-select form-select-sm ms-auto d-none" style="max-width: 280px;"></select>
                    </div>
                    <div class="border rounded px-3 py-2 small">
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <span class="text-muted">From:</span>
                            <select id="draftFrom" class="form-select form-select-sm" style="width:auto;max-width:340px;" title="Mailbox this email is sent from">
                                @foreach ($senderOptions as $opt)
                                    <option value="{{ $opt['key'] }}" @selected($opt['key'] === $senderKey)>{{ $opt['name'] }} &lt;{{ $opt['email'] }}&gt;</option>
                                @endforeach
                            </select>
                        </div>
                        <div><span class="text-muted">To:</span> <span id="dfTo"></span></div>
                        <div><span class="text-muted">Subject:</span> <b id="dfSubject"></b></div>
                        <div><span class="text-muted">Attachment:</span> <i class="fas fa-file-pdf text-danger"></i> <span id="dfAttach"></span></div>
                        <hr class="my-2">
                        <div id="dfBody" style="line-height:1.5; word-break:break-word;"></div>
                    </div>
                    <div class="small text-muted mt-2">To change the wording use the <b>Text</b> button above the table.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="draftToSend"><i class="fas fa-paper-plane me-1"></i> Go to Send</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Forwarder list (from the Suppliers page data) with checkboxes --}}
    <div class="modal fade" id="forwarderModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-truck-fast me-2"></i>Forwarders</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="fwError"></div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                        <select id="fwTypeFilter" class="form-select form-select-sm" style="width: 180px;" title="Filter by type">
                            <option value="Supplier">Supplier</option>
                            <option value="Forwarders" selected>Forwarders</option>
                            <option value="Photographer">Photographer</option>
                        </select>
                        <div class="input-group input-group-sm" style="max-width: 240px;">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="fwSearch" class="form-control" placeholder="Search…" autocomplete="off">
                        </div>
                        <div class="form-check mb-0 ms-2">
                            <input class="form-check-input" type="checkbox" id="fwAll">
                            <label class="form-check-label small fw-semibold" for="fwAll">Select all shown</label>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm ms-auto" id="fwAddToggle"><i class="fas fa-plus"></i> Add</button>
                    </div>
                    <div class="border rounded p-2 bg-light mb-2 d-none" id="fwAddBox">
                        <div class="row g-2">
                            <div class="col-md-3"><input type="text" id="fwNewName" class="form-control form-control-sm" placeholder="Name *" maxlength="100"></div>
                            <div class="col-md-2 fw-ref-col"><input type="text" id="fwNewReference" class="form-control form-control-sm" placeholder="Reference" maxlength="100"></div>
                            <div class="col-md-2"><input type="text" id="fwNewCompany" class="form-control form-control-sm" placeholder="Company" maxlength="100"></div>
                            <div class="col-md-3"><input type="email" id="fwNewEmail" class="form-control form-control-sm" placeholder="Email" maxlength="100"></div>
                            <div class="col-md-2 d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-success flex-fill" id="fwNewSave">Save</button>
                                <button type="button" class="btn btn-sm btn-light" id="fwNewCancel">Cancel</button>
                            </div>
                        </div>
                        <div class="small text-muted mt-1">Saved with the type currently chosen in the filter.</div>
                    </div>
                    <div id="fwList" class="list-group"></div>
                </div>
                <div class="modal-footer">
                    <span class="badge bg-light text-dark me-auto" id="fwSelectedCount">0 selected</span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="fwSave"><i class="fas fa-save me-1"></i> Save selection</button>
                </div>
            </div>
        </div>
    </div>
    {{-- Forwarder history: issues logged per forwarder (commitment / performance) --}}
    <div class="modal fade" id="fhModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-clock-rotate-left me-2"></i>History — <span id="fhName"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="fhError"></div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                        <span class="badge bg-secondary" id="fhTotal">0 issues</span>
                        <span id="fhChips" class="d-flex gap-1 flex-wrap"></span>
                        @if ($canEdit)
                            <button type="button" class="btn btn-primary btn-sm ms-auto" id="fhAddToggle"><i class="fas fa-plus"></i> Add issue</button>
                        @endif
                    </div>
                    @if ($canEdit)
                    <div class="border rounded p-3 bg-light mb-3 d-none" id="fhForm">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-0">Type of issue *</label>
                                <select id="fhType" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-md-6 d-none" id="fhNewTypeWrap">
                                <label class="form-label small fw-semibold mb-0">New type *</label>
                                <input type="text" id="fhNewType" class="form-control form-control-sm" maxlength="100" placeholder="e.g. Container not available">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-0">Container</label>
                                <input type="text" id="fhContainer" class="form-control form-control-sm" maxlength="255">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-0">Notes</label>
                                <textarea id="fhNote" class="form-control form-control-sm" rows="3" maxlength="5000" placeholder="What happened?"></textarea>
                            </div>
                            <div class="col-12 d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-success" id="fhSave">Save</button>
                                <button type="button" class="btn btn-sm btn-light" id="fhCancel">Cancel</button>
                            </div>
                        </div>
                    </div>
                    @endif
                    <div id="fhList" class="list-group"></div>
                </div>
            </div>
        </div>
    </div>
    {{-- Show draft: the email for the ticked forwarder(s) of one container; editable for this mail only, sent only to them --}}
    <div class="modal fade" id="sdModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl my-2">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-envelope-open-text me-2"></i>Draft email — <span id="sdContainer"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="sdError"></div>
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                        <span class="small text-muted">Edit this email if you like — changes apply to this email only and are not saved to the Draft emails list.</span>
                        <select id="sdWho" class="form-select form-select-sm ms-auto" style="max-width: 300px;" title="Forwarder"></select>
                    </div>
                    {{-- Pick any saved draft for this forwarder's email; each forwarder can use a different one --}}
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                        <label class="small fw-semibold mb-0" for="sdDraft"><i class="fas fa-file-lines me-1"></i>Draft</label>
                        <select id="sdDraft" class="form-select form-select-sm" style="max-width: 360px;" title="Choose which saved draft to use for this email"></select>
                    </div>
                    <div class="border rounded px-3 py-2 small">
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                            <span class="text-muted">From:</span>
                            <select id="sdFrom" class="form-select form-select-sm" style="width:auto;max-width:340px;" title="Mailbox this email is sent from">
                                @foreach ($senderOptions as $opt)
                                    <option value="{{ $opt['key'] }}" @selected($opt['key'] === $senderKey)>{{ $opt['name'] }} &lt;{{ $opt['email'] }}&gt;</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2"><span class="text-muted">To:</span> <span id="sdTo"></span></div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-0">Subject</label>
                            <input type="text" id="sdSubject" class="form-control form-control-sm" maxlength="255">
                        </div>
                        <div>
                            <label class="form-label small fw-semibold mb-0">Email</label>
                            <textarea id="sdBody" class="form-control form-control-sm" rows="16" maxlength="20000"></textarea>
                        </div>
                        <div class="text-muted mt-2"><i class="fas fa-file-pdf text-danger"></i> <span id="sdAttach"></span></div>
                        {{-- Only for a forwarder who already quoted. Off by default; on = the link accepts one revised quote. --}}
                        <div class="form-check form-switch mt-2 d-none" id="sdResubWrap">
                            <input class="form-check-input" type="checkbox" role="switch" id="sdResub">
                            <label class="form-check-label fw-semibold" for="sdResub">Allow resubmission</label>
                            <div class="text-muted" id="sdResubHint">Off: the forwarder cannot submit a new quote. On: their link accepts one revised quote, which is saved separately so you can compare it with the previous quotation.</div>
                        </div>
                    </div>
                    <div id="sdResults" class="mt-3"></div>
                </div>
                <div class="modal-footer">
                    <span class="badge bg-light text-dark me-auto" id="sdCount"></span>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="sdSend"><i class="fas fa-paper-plane me-1"></i> <span id="sdSendLabel">Send</span></button>
                </div>
            </div>
        </div>
    </div>
    {{-- Draft emails: saved subject + message pairs; the ticked one is used when sending --}}
    <div class="modal fade" id="draftsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-envelope-open-text me-2"></i>Draft emails</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="dmError"></div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="small text-muted">Tick the draft to use — it is the email sent to forwarders from now on.</span>
                        <button type="button" class="btn btn-primary btn-sm ms-auto" id="dmAddToggle"><i class="fas fa-plus"></i> Add</button>
                    </div>
                    <div class="border rounded p-2 bg-light mb-2 d-none" id="dmForm">
                        <input type="hidden" id="dmId">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-0">Subject name *</label>
                            <input type="text" id="dmSubject" class="form-control form-control-sm" maxlength="255" placeholder="Email subject">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-0">Email *</label>
                            <textarea id="dmBody" class="form-control form-control-sm" rows="10" maxlength="10000" placeholder="Email message"></textarea>
                        </div>
                        <div class="small text-muted mb-2">
                            Placeholders replaced for each email: <span id="dmPlaceholders"></span>.
                            <code>{link}</code> is the forwarder's personal form link. Leave it out for follow-up emails (for example to a forwarder who has already quoted) — it is only added automatically when a first quote request is sent.
                        </div>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-sm btn-success" id="dmSave">Save</button>
                            <button type="button" class="btn btn-sm btn-light" id="dmCancel">Cancel</button>
                        </div>
                    </div>
                    <div id="dmList" class="list-group"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    {{-- Editable predefined email text --}}
    <div class="modal fade" id="textModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-pen-to-square me-2"></i>Email text sent to forwarders</h5>
                    <button type="button" class="btn btn-sm btn-light ms-auto me-2 qc-open-drafts" title="Saved email drafts — tick the one to send"><i class="fas fa-envelope-open-text me-1"></i>Draft emails</button>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger py-2 d-none" id="textError"></div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Subject</label>
                        <input type="text" id="textSubject" class="form-control" maxlength="255">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Message</label>
                        <textarea id="textBody" class="form-control" rows="14" maxlength="10000"></textarea>
                    </div>
                    <div class="small text-muted">
                        These placeholders are replaced for each email:
                        <span id="textPlaceholders"></span>
                        <br>Keep <code>{link}</code> in the message — it is the forwarder's personal form link.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary me-auto" id="textReset">Reset to default</button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="textSave"><i class="fas fa-save me-1"></i> Save</button>
                </div>
            </div>
        </div>
    </div>
</div>
@include('partials.tabulator-column-box-auto')
@endsection
@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const canEdit = @json((bool) $canEdit);
            const dataUrl = @json(route('container.quotations.data'));
            const saveUrl = @json(route('container.quotations.save'));
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token());
            // Prefilled on the form until a value is saved.
            const DEFAULTS = {
                container_size: "45'",
                gross_weight: '< 15000 Kgs',
                discharge_port: 'CMH, Ohio, USA',
            };
            // Pickup address last saved per supplier (from the DB) — prefilled when the same supplier is chosen again.
            const FORWARDER_NAMES = @json($forwarders->values());
            function forwarderLabel(item) {
                const name = typeof item === 'string' ? item : String((item && item.name) || '');
                const ref = typeof item === 'string' ? '' : String((item && item.reference) || '').trim();
                return ref ? name + ' — ' + ref : name;
            }
            function setForwarderOptions(rows) {
                FORWARDER_NAMES.splice(0, FORWARDER_NAMES.length, ...(rows || []).map(function (f) {
                    return { name: f.name, reference: f.reference || '' };
                }));
            }
            const supplierDefaults = @json((object) $supplierDefaults);
            const supKey = s => String(s || '').trim().toLowerCase();
            const SUPPLIER_FIELDS = ['pickup_address', 'loading_port'];
            const autoValues = {};   // last value filled in automatically per field (so we never overwrite the user's own choice)
            function autofillFromSupplier() {
                const saved = supplierDefaults[supKey(document.getElementById('qc_supplier').value)];
                if (!saved) return;
                SUPPLIER_FIELDS.forEach(function (f) {
                    const val = saved[f];
                    const el = document.getElementById('qc_' + f);
                    if (!val || !el) return;
                    if (f === 'loading_port' && ![...el.options].some(o => o.value === val)) el.add(new Option(val, val));
                    if (el.value.trim() === '' || el.value === autoValues[f]) {
                        el.value = val;
                        autoValues[f] = val;
                    }
                });
            }
            const fields = ['supplier', 'container_size', 'gross_weight', 'pickup_address',
                'loading_port', 'via_port', 'discharge_port'];

            function esc(v) {
                return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function approvalReasonLine(reason) {
                const t = String(reason || '').trim();
                if (!t) return '';
                return '<div class="small text-muted" style="max-width:180px;white-space:normal;" title="' + esc(t) + '">' + esc(t) + '</div>';
            }
            function askApprovalReason(text) {
                return new Promise(function (resolve) {
                    const box = document.getElementById('apReasonBox');
                    const input = document.getElementById('apReasonInput');
                    const err = document.getElementById('apReasonErr');
                    document.body.appendChild(box);
                    document.getElementById('apReasonText').textContent = text;
                    input.value = '';
                    err.classList.add('d-none');
                    box.classList.remove('d-none');
                    // The quotation popups trap focus. Keep keystrokes in this box.
                    function keepFocus(ev) {
                        if (box.contains(ev.target)) ev.stopImmediatePropagation();
                    }
                    document.addEventListener('focusin', keepFocus, true);
                    setTimeout(function () { input.focus(); }, 30);
                    function finish(val) {
                        box.classList.add('d-none');
                        document.removeEventListener('focusin', keepFocus, true);
                        document.getElementById('apReasonOk').onclick = null;
                        document.getElementById('apReasonCancel').onclick = null;
                        input.onkeydown = null;
                        resolve(val);
                    }
                    document.getElementById('apReasonCancel').onclick = function () { finish(null); };
                    document.getElementById('apReasonOk').onclick = function () {
                        const v = input.value.trim();
                        if (!v) { err.classList.remove('d-none'); input.focus(); return; }
                        finish(v);
                    };
                    input.onkeydown = function (ev) {
                        if (ev.key === 'Escape') { ev.preventDefault(); finish(null); }
                    };
                });
            }
            // Any "17 Nov 2026, 10:35" / "18 NOV 26, 10:33 AM PST" / "1 Dec, 10:33 AM PST" -> "17 Nov 26"
            // (withTime keeps the time after the date: "18 Nov 26, 10:33 AM PST").
            function dayOf(s, withTime) {
                s = String(s ?? '').trim();
                const m = /^(\d{1,2})\s+([A-Za-z]{3})[A-Za-z]*\.?\s*(\d{4}|\d{2})?/.exec(s);
                if (!m) return s;
                const mon = m[2].charAt(0).toUpperCase() + m[2].slice(1).toLowerCase();
                const yr = m[3] ? m[3].slice(-2) : String(new Date().getFullYear()).slice(-2);
                const out = Number(m[1]) + ' ' + mon + ' ' + yr;
                const time = s.indexOf(',') > -1 ? s.slice(s.indexOf(',') + 1).trim() : '';
                return withTime && time ? out + ', ' + time : out;
            }
            // 2026-04-01 -> "1 Apr 26"
            function fmtDate(v) {
                const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v ?? ''));
                if (!m) return String(v ?? '');
                const mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][Number(m[2]) - 1];
                return mon ? Number(m[3]) + ' ' + mon + ' ' + m[1].slice(2) : String(v);
            }
            function textCell(cell) {
                const v = String(cell.getValue() ?? '').trim();
                return v ? esc(v) : '<span class="text-muted">—</span>';
            }
            // Long text (e.g. pickup address) wraps onto at most 2 lines instead of one very wide line.
            function wrapCell(cell) {
                const v = String(cell.getValue() ?? '').trim();
                if (!v) return '<span class="text-muted">—</span>';
                return '<div class="qc-wrap2" title="' + esc(v) + '">' + esc(v) + '</div>';
            }
            // Pickup address: green dot when an address is saved (full text on hover) + a copy icon.
            function addressCell(cell) {
                const v = String(cell.getValue() ?? '').trim();
                if (!v) return '<span class="text-muted">—</span>';
                return '<span class="qc-addr-dot" title="' + esc(v) + '"></span>' +
                    '<button type="button" class="qc-copy-btn" title="Copy address"><i class="far fa-copy"></i></button>';
            }
            function copyText(text, done) {
                const fallback = function () {
                    const ta = document.createElement('textarea');
                    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild(ta); ta.select();
                    try { document.execCommand('copy'); done(true); } catch (e) { done(false); }
                    document.body.removeChild(ta);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
                } else {
                    fallback();
                }
            }
            function numCell(prefix, suffix) {
                return function (cell) {
                    const v = cell.getValue();
                    if (v === null || v === undefined || v === '') return '<span class="text-muted">—</span>';
                    return prefix + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + suffix;
                };
            }

            // Quotes ranked cheapest first (by total); quotes without a total are ignored.
            function rankedQuotes(quotes) {
                return (quotes || [])
                    .filter(q => q && q.total !== null && q.total !== undefined && q.total !== '')
                    .slice()
                    .sort((a, b) => Number(a.total) - Number(b.total));
            }
            // L1 / L2 / L3 = lowest / second lowest / third lowest quote, with forwarder name.
            function lowestColumn(title, rank) {
                return {
                    title: title, field: 'quotes', minWidth: 130, visible: false,
                    sorter: function (a, b) {
                        const x = rankedQuotes(a)[rank], y = rankedQuotes(b)[rank];
                        if (!x && !y) return 0;
                        if (!x) return 1;
                        if (!y) return -1;
                        return Number(x.total) - Number(y.total);
                    },
                    formatter: function (cell) {
                        const q = rankedQuotes(cell.getValue())[rank];
                        if (!q) return '<span class="text-muted">—</span>';
                        return '<div style="line-height:1.25"><b>$' + Number(q.total).toLocaleString(undefined,
                            { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</b><br><span class="small text-muted">' +
                            esc(q.forwarder || '') + '</span></div>';
                    },
                };
            }
            const selectedCn = new Set();
            const table = new Tabulator('#quotations-container-table', {
                ajaxURL: dataUrl,
                ajaxConfig: 'GET',
                layout: 'fitColumns',
                pagination: true,
                paginationSize: 50,
                paginationMode: 'local',
                movableColumns: false,
                resizableColumns: true,
                height: '70vh',
                placeholder: 'No containers found on the Ready To Ship page.',
                index: 'container_number',
                // A container whose quote is approved turns green.
                rowFormatter: function (row) {
                    const approved = (row.getData().quotes || []).some(q => q && q.approved_at);
                    row.getElement().classList.toggle('qc-row-approved', approved);
                    row.getElement().classList.toggle('qc-row-hidden', !!row.getData().hidden);
                },                columns: [
                    // First column: tick containers, then use "Hide selected".
                    { title: '', field: 'container_number', frozen: true, width: 40, hozAlign: 'center', headerHozAlign: 'center',
                      headerSort: false, resizable: false, visible: canEdit,
                      titleFormatter: function () { return '<input type="checkbox" class="form-check-input qc-sel-all" title="Select all shown">'; },
                      headerClick: function (e) {
                          if (!e.target.closest('.qc-sel-all')) return;
                          const on = e.target.checked;
                          table.getRows('active').forEach(function (r) {
                              const cn = r.getData().container_number;
                              if (on) selectedCn.add(cn); else selectedCn.delete(cn);
                              r.reformat();
                          });
                          updateHideBtn();
                      },
                      formatter: function (cell) {
                          return '<input type="checkbox" class="form-check-input qc-sel"' + (selectedCn.has(cell.getValue()) ? ' checked' : '') + '>';
                      },
                      cellClick: function (e, cell) {
                          const cb = e.target.closest('.qc-sel');
                          if (!cb) return;
                          if (cb.checked) selectedCn.add(cell.getValue()); else selectedCn.delete(cell.getValue());
                          updateHideBtn();
                      } },
                    { title: 'CNTR', field: 'container_number', frozen: true, headerSort: true, minWidth: 80, widthGrow: 1,
                      // Shown short ("Container 108" -> "CNTR 108"); the real name stays in the data and in the hover.
                      formatter: c => '<b title="' + esc(c.getValue()) + '">' + esc(String(c.getValue() ?? '').replace(/^container\s*/i, 'CNTR ')) + '</b>' },
                    { title: 'Q', field: 'has_details', frozen: true, width: 46, hozAlign: 'center', headerSort: false,
                      headerHozAlign: 'center',
                      formatter: function (cell) {
                          const filled = cell.getValue() ? ' filled' : '';
                          let tip = cell.getValue() ? 'Edit quotation details' : 'Add quotation details';
                          if (!canEdit) tip = 'Only 5Core users can fill this form';
                          return '<button type="button" class="qc-q-btn' + filled + '" title="' + tip + '"' + (canEdit ? '' : ' disabled style="opacity:.5;cursor:not-allowed"') + '>Q</button>';
                      },
                      cellClick: function (e, cell) {
                          if (canEdit && e.target.closest('.qc-q-btn')) openModal(cell.getRow().getData());
                      } },
                    { title: 'Supplier', field: 'supplier', formatter: function (cell) {
                          const v = String(cell.getValue() ?? '').trim();
                          return v ? esc(toNameCase(v)) : '<span class="text-muted">—</span>';
                      }, minWidth: 100, widthGrow: 2 },
                    { title: 'Size', field: 'container_size', formatter: textCell, minWidth: 50, widthGrow: 1 },
                    { title: 'Address', field: 'pickup_address', formatter: addressCell, width: 90, hozAlign: 'center', headerHozAlign: 'center',
                      headerSort: false,
                      cellClick: function (e, cell) {
                          const btn = e.target.closest('.qc-copy-btn');
                          if (!btn) return;
                          const text = String(cell.getValue() ?? '').trim();
                          copyText(text, function (ok) {
                              const icon = btn.querySelector('i');
                              btn.classList.toggle('copied', ok);
                              if (icon) icon.className = ok ? 'fas fa-check' : 'fas fa-triangle-exclamation';
                              btn.title = ok ? 'Copied' : 'Copy failed';
                              setTimeout(function () {
                                  btn.classList.remove('copied');
                                  if (icon) icon.className = 'far fa-copy';
                                  btn.title = 'Copy address';
                              }, 1500);
                          });
                      } },
                    { title: 'Load<br>Port', field: 'loading_port', formatter: textCell, minWidth: 70, widthGrow: 1 },
                    { title: 'Via Port', field: 'via_port', formatter: textCell, visible: false },
                    { title: 'Discharge Port', field: 'discharge_port', formatter: textCell, visible: false },
                    { title: 'Gross Weight', field: 'gross_weight', formatter: textCell, visible: false },
                    { title: 'Updated', field: 'updated_at', minWidth: 70, widthGrow: 1, formatter: function (cell) {
                          const d = cell.getData();
                          if (!d.updated_at) return '<span class="text-muted">—</span>';
                          // "17 Nov 26"; hover shows the full time and who updated it.
                          const dateOnly = dayOf(d.updated_at);
                          const full = d.updated_at + (d.updated_by ? ' — ' + d.updated_by : '');
                          return '<span class="small" title="' + esc(full) + '" style="cursor:help;">' + esc(dateOnly) + '</span>';
                      } },
                    { title: 'Quotes', field: 'quotes', width: 80, hozAlign: 'center', headerHozAlign: 'center',
                      headerSort: false, visible: false,
                      formatter: function (cell) {
                          const n = (cell.getValue() || []).length;
                          const cls = n ? ' filled' : '';
                          const badge = n ? '<span class="qc-qr-count">' + n + '</span>' : '';
                          return '<button type="button" class="qc-qr-btn' + cls + '" title="' + (canEdit ? 'Quote received' : 'Only 5Core users can fill this form') + '"' + (canEdit ? '' : ' disabled style="opacity:.5;cursor:not-allowed"') + '>QR' + badge + '</button>';
                      },
                      cellClick: function (e, cell) {
                          if (canEdit && e.target.closest('.qc-qr-btn')) openQrModal(cell.getRow().getData());
                      } },
                    { title: 'QR Form', field: 'requests', width: 96, hozAlign: 'center', headerHozAlign: 'center', headerSort: false,
                      formatter: function (cell) {
                          const reqs = cell.getValue() || [];
                          // Manual quotes count too: each one is a quote that is in, and one more row in the total.
                          const manualN = (cell.getData().quotes || []).filter(q => q && q.manual).length;
                          const done = reqs.filter(r => r.submitted_at).length + manualN;
                          const total = reqs.length + manualN;
                          const label = total ? ' ' + done + '/' + total : '';
                          const changed = reqs.some(r => r.changed);
                          // Red until 5 quotes are in (e.g. 0/5 .. 4/5); green once there are 5 or more.
                          const cls = (done >= 5 ? ' filled' : ' low') + (changed ? ' changed' : '');
                          const tri = changed ? '<i class="fas fa-triangle-exclamation qc-alert-tri"></i>' : '';
                          const tip = changed ? 'A forwarder changed their quote after saving — open to review'
                              : (canEdit ? 'Open the combined quote form' : 'Only 5Core users can open this');
                          return '<button type="button" class="qc-qf-btn' + cls + '" title="' + tip + '"' +
                              (canEdit ? '' : ' disabled') + '>' + tri + '<i class="fas fa-file-lines"></i>' + label + '</button>';
                      },
                      cellClick: function (e, cell) {
                          if (canEdit && e.target.closest('.qc-qf-btn')) openFormModal(cell.getRow().getData());
                      } },
                    { title: 'Draft', field: 'container_number', width: 62, hozAlign: 'center', headerHozAlign: 'center', headerSort: false,
                      formatter: function () {
                          return '<button type="button" class="qc-draft-btn" title="' + (canEdit ? 'View the draft email before sending' : 'Only 5Core users can open this') + '"' +
                              (canEdit ? '' : ' disabled') + '><i class="fas fa-envelope-open-text"></i></button>';
                      },
                      cellClick: function (e, cell) {
                          if (canEdit && e.target.closest('.qc-draft-btn')) openDraftModal(cell.getRow().getData());
                      } },
                    { title: 'Send', field: 'requests', width: 58, hozAlign: 'center', headerHozAlign: 'center', headerSort: false,
                      formatter: function (cell) {
                          const reqs = cell.getValue() || [];
                          const cls = reqs.some(r => r.sent_at) ? ' filled' : '';
                          return '<button type="button" class="qc-send-btn' + cls + '" title="' + (canEdit ? 'Send quote request to forwarders' : 'Only 5Core users can send') + '"' +
                              (canEdit ? '' : ' disabled') + '><i class="fas fa-paper-plane"></i></button>';
                      },
                      cellClick: function (e, cell) {
                          if (canEdit && e.target.closest('.qc-send-btn')) openSendModal(cell.getRow().getData());
                      } },
                    { title: 'Count', field: 'quotes', width: 64, hozAlign: 'center', headerHozAlign: 'center',
                      sorter: (a, b) => (a || []).length - (b || []).length,
                      formatter: function (cell) {
                          const n = (cell.getValue() || []).length;
                          return n ? '<b>' + n + '</b>' : '<span class="text-muted">0</span>';
                      } },
                    // L1: green dot when the lowest quote exists; click to see L1, L2 and L3 in a popup.
                    { title: 'L1', field: 'quotes', width: 50, hozAlign: 'center', headerHozAlign: 'center',
                      sorter: function (a, b) {
                          const x = rankedQuotes(a)[0], y = rankedQuotes(b)[0];
                          if (!x && !y) return 0;
                          if (!x) return 1;
                          if (!y) return -1;
                          return Number(x.total) - Number(y.total);
                      },
                      formatter: function (cell) {
                          if (!rankedQuotes(cell.getValue())[0]) return '<span class="text-muted">—</span>';
                          return '<button type="button" class="qc-l-dot" title="View L1, L2 and L3 quotes"></button>';
                      },
                      cellClick: function (e, cell) {
                          if (e.target.closest('.qc-l-dot')) openLModal(cell.getRow().getData());
                      } },
                    Object.assign(lowestColumn('L2', 1), { visible: false }),
                    Object.assign(lowestColumn('L3', 2), { visible: false }),
                    // Approved: shows the approved quote's approver + time (California). Approve from the L1 popup.
                    { title: 'Approved', field: 'quotes', visible: false, minWidth: 110, widthGrow: 2, hozAlign: 'center', headerHozAlign: 'center',
                      sorter: (a, b) => ((a || []).some(q => q && q.approved_at) ? 1 : 0) - ((b || []).some(q => q && q.approved_at) ? 1 : 0),
                      formatter: function (cell) {
                          const ap = (cell.getValue() || []).find(q => q.approved_at);
                          if (ap) {
                              return '<div style="line-height:1.3" title="Approved quote: ' + esc(ap.forwarder || '') + (ap.approval_reason ? '. Reason: ' + esc(ap.approval_reason) : '') + '. Open to change it — a reason is required.">' +
                                  '<input type="checkbox" class="form-check-input qc-approve-cb" checked disabled style="opacity:1;accent-color:#16a34a;">' +
                                  '<div class="small fw-semibold">' + esc(ap.approved_by || '') + '</div>' +
                                  '<div class="small text-muted">' + esc(dayOf(ap.approved_at, true)) + '</div>' +
                                  approvalReasonLine(ap.approval_reason) + '</div>';
                          }
                          return '<input type="checkbox" class="form-check-input qc-approve-cb" title="Open the L1 / L2 / L3 popup to approve a quote">';
                      },
                      cellClick: function (e, cell) {
                          if (!e.target.closest('.qc-approve-cb')) return;
                          e.preventDefault();
                          const d = cell.getRow().getData();
                          if (rankedQuotes(d.quotes).length) openLModal(d);
                          else alert('No quotes received yet for ' + d.container_number + '.');
                      } },
                    // Accepted: the forwarder whose quote was approved for this container.
                    { title: 'Accepted', field: 'quotes', minWidth: 90, widthGrow: 2, hozAlign: 'center', headerHozAlign: 'center',
                      headerSort: false,
                      formatter: function (cell) {
                          const ap = (cell.getValue() || []).find(q => q.approved_at);
                          if (!ap) return '<span class="text-muted">—</span>';
                          return '<div style="line-height:1.3"><div class="fw-semibold">' + esc(ap.forwarder || '') + '</div>' +
                              (ap.shipping_line ? '<div class="small text-muted">' + esc(ap.shipping_line) + '</div>' : '') +
                              approvalReasonLine(ap.approval_reason) + '</div>';
                      } },
                    // Accepted Amount: the approved quote's total, with its rate (freight) underneath.
                    { title: 'Accepted<br>Amount', field: 'quotes', minWidth: 100, widthGrow: 2, hozAlign: 'center', headerHozAlign: 'center',
                      sorter: function (a, b) {
                          const f = qs => { const ap = (qs || []).find(q => q.approved_at); return ap && ap.total !== null && ap.total !== undefined ? Number(ap.total) : null; };
                          const x = f(a), y = f(b);
                          if (x === null && y === null) return 0;
                          if (x === null) return 1;
                          if (y === null) return -1;
                          return x - y;
                      },
                      formatter: function (cell) {
                          const ap = (cell.getValue() || []).find(q => q.approved_at);
                          if (!ap || ap.total === null || ap.total === undefined) return '<span class="text-muted">—</span>';
                          // Total only, rounded off to whole dollars.
                          return '<div class="fw-bold">$' + Math.round(Number(ap.total)).toLocaleString(undefined, { maximumFractionDigits: 0 }) + '</div>';
                      } },
                ],
            });

            // Approved containers go to the bottom (sorted by the Approved column; click its header to change).
            function approvedToBottom() {
                try {
                    const col = table.getColumns().find(c => c.getDefinition().title === 'Approved');
                    if (col) table.setSort([{ column: col, dir: 'asc' }]);
                } catch (e) { /* table not ready yet */ }
            }
            table.on('tableBuilt', approvedToBottom);
            table.on('dataLoaded', approvedToBottom);

            // Re-draw one container's row (the QR / Count / L1 cells all depend on its quotes + requests).
            function reformatContainer(cn) {
                try {
                    const r = table.getRows().find(x => x.getData().container_number === cn);
                    if (r) r.reformat();
                } catch (e) { /* table not ready yet */ }
            }
            function refreshCount() {
                let n = 0, quoteCount = 0, rankedCount = 0;
                try {
                    // containers shown after the search and the hide filter
                    const rows = table.getRows('active');
                    n = rows.length;
                    rows.forEach(function (r) {
                        const qs = (r.getData().quotes || []);
                        quoteCount += qs.length;
                        if (rankedQuotes(qs).length) rankedCount++;
                    });
                } catch (e) { return; }
                const heroQuotes = document.getElementById('qz-hero-quotes'); if (heroQuotes) heroQuotes.textContent = quoteCount;
                const heroRanked = document.getElementById('qz-hero-ranked'); if (heroRanked) heroRanked.textContent = rankedCount;
                const countEl = document.getElementById('qc-count');
                if (countEl) countEl.textContent = n + ' container' + (n === 1 ? '' : 's');
                const heroCount = document.getElementById('qz-hero-count'); if (heroCount) heroCount.textContent = n;
                // Quotation Pending = every container row except the hidden ones (ignores search / filter).
                try {
                    const pendingEl = document.getElementById('qc-pending-n');
                    if (pendingEl) pendingEl.textContent = table.getData().filter(r => !r.hidden).length;
                } catch (e) { /* table not ready yet */ }
            }
            // Update on every way the data can arrive or change (load, filter, edit, redraw).
            ['tableBuilt', 'dataLoaded', 'dataProcessed', 'dataFiltered', 'renderComplete'].forEach(function (ev) {
                table.on(ev, refreshCount);
            });

            const searchEl = document.getElementById('qc-search');
            const hideFilterEl = document.getElementById('qc-hide-filter');
            // Search + hide filter together. Default: everything except the hidden containers.
            function applyFilters() {
                const terms = searchEl.value.toLowerCase().split(/\s+/).filter(Boolean);
                const mode = hideFilterEl.value;
                table.setFilter(function (row) {
                    if (mode === 'visible' && row.hidden) return false;
                    if (mode === 'hidden' && !row.hidden) return false;
                    if (!terms.length) return true;
                    const hay = [row.container_number, (row.quotes || []).map(q => q.forwarder).join(' '), row.supplier, row.container_size, row.pickup_address, row.loading_port, row.via_port,
                        row.discharge_port, row.gross_weight]
                        .map(v => String(v ?? '').toLowerCase()).join(' ');
                    return terms.every(t => hay.indexOf(t) !== -1);
                });
            }
            searchEl.addEventListener('input', applyFilters);
            hideFilterEl.addEventListener('change', function () {
                selectedCn.clear();
                applyFilters();
                table.redraw(true);
                updateHideBtn();
            });
            table.on('tableBuilt', applyFilters);

            // Hide / unhide the ticked containers (shared by everyone).
            function updateHideBtn() {
                const btn = document.getElementById('qc-hide-btn');
                if (!btn) return;
                const unhide = hideFilterEl.value === 'hidden';
                btn.disabled = selectedCn.size === 0;
                document.getElementById('qc-hide-btn-label').textContent =
                    (unhide ? 'Unhide' : 'Hide') + ' selected' + (selectedCn.size ? ' (' + selectedCn.size + ')' : '');
            }
            document.getElementById('qc-hide-btn')?.addEventListener('click', async function () {
                const list = Array.from(selectedCn);
                if (!list.length) return;
                const hide = hideFilterEl.value !== 'hidden';
                const btn = this;
                btn.disabled = true;
                try {
                    const res = await fetch(@json(route('container.quotations.hide')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ containers: list, hidden: hide }),
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || !json.success) throw new Error(json.message || 'Could not update.');
                    selectedCn.clear();
                    table.updateData(json.containers.map(cn => ({ container_number: cn, hidden: json.hidden })));
                    applyFilters();
                    table.redraw(true);
                } catch (err) {
                    alert(err.message);
                }
                updateHideBtn();
            });
            // ── Add Container (same function as on /ready-to-ship) ───────
            document.getElementById('qc-add-container-btn')?.addEventListener('click', async function () {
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
                        'X-CSRF-TOKEN': csrf,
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

            // ── Quotes received (QR) modal ───────────────────────────────
            const qrUrl = @json(route('container.quotations.quotes.save'));
            const qrModalEl = document.getElementById('qrModal');
            const qrBody = document.getElementById('qrBody');
            const qrErr = document.getElementById('qrError');
            const qrEmpty = document.getElementById('qrEmpty');
            const qrSave = document.getElementById('qrSaveBtn');
            let qrContainer = null;

            function num(v) {
                const n = parseFloat(v);
                return isNaN(n) ? 0 : n;
            }
            function fmtMoney(n) {
                return Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            function qrRecalc() {
                let lowest = null;
                const rows = [...qrBody.querySelectorAll('tr')];
                rows.forEach(function (tr) {
                    const totalVal = tr.querySelector('.qr-total').value;
                    const has = String(totalVal).trim() !== '';
                    const total = num(totalVal);
                    tr.dataset.total = has ? String(total) : '';
                    if (has && (lowest === null || total < lowest)) lowest = total;
                });
                const comparable = rows.filter(tr => tr.dataset.total !== '').length;
                rows.forEach(function (tr) {
                    tr.classList.toggle('qr-lowest', comparable > 1 && tr.dataset.total !== '' && Number(tr.dataset.total) === lowest);
                });
                qrEmpty.classList.toggle('d-none', rows.length > 0);
            }
            // Screenshot of a manual quote: tr.dataset.shot holds the uploaded file name that is saved with the quote.
            const qrShotUploadUrl = @json(route('container.quotations.quotes.screenshot.upload'));
            function qrShotSet(tr, path, url) {
                tr.dataset.shot = path || '';
                const view = tr.querySelector('.qr-shot-view');
                const img = tr.querySelector('.qr-shot-img');
                const del = tr.querySelector('.qr-shot-del');
                if (!view) return;
                const has = !!(path && url);
                view.classList.toggle('d-none', !has);
                del.classList.toggle('d-none', !has || tr.dataset.approved === '1');
                if (has) { img.src = url; view.href = url; } else { img.removeAttribute('src'); view.removeAttribute('href'); }
            }
            async function qrShotUpload(tr, file) {
                const msg = tr.querySelector('.qr-shot-msg');
                const say = function (text, bad) { msg.textContent = text; msg.className = 'small qr-shot-msg ' + (bad ? 'text-danger' : 'text-muted'); };
                if (!file || String(file.type || '').indexOf('image/') !== 0) { say('Please choose an image file.', true); return; }
                if (file.size > 8 * 1024 * 1024) { say('Image is larger than 8 MB.', true); return; }
                say('Uploading…', false);
                qrSave.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('screenshot', file, file.name || 'screenshot.png');
                    const res = await fetch(qrShotUploadUrl, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                        body: fd,
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || !json.success) {
                        let m = json.message || 'Upload failed.';
                        if (json.errors) m = Object.values(json.errors).flat().join(' ');
                        throw new Error(m);
                    }
                    qrShotSet(tr, json.path, URL.createObjectURL(file));
                    say('', false);
                } catch (err) {
                    say(err.message || 'Upload failed.', true);
                } finally {
                    qrSave.disabled = false;
                }
            }
            function qrAddRow(q) {
                q = q || {};
                const tr = document.createElement('tr');
                tr.innerHTML =
                    '<td><select class="form-select form-select-sm qr-forwarder" required></select></td>' +
                    '<td><input type="text" class="form-control form-control-sm qr-line" list="qcShippingLineList" maxlength="255" placeholder="Shipping line" autocomplete="off" required></td>' +
                    '<td><input type="text" class="form-control form-control-sm qr-port" maxlength="255" placeholder="Landing sea port" autocomplete="off"' + (q.request_id ? '' : ' required') + '></td>' +
                    '<td><input type="date" class="form-control form-control-sm qr-sail" required></td>' +
                    '<td><input type="number" step="0.01" min="0" class="form-control form-control-sm qr-pickup" required></td>' +
                    '<td><input type="number" step="0.01" min="0" class="form-control form-control-sm qr-document"></td>' +
                    '<td><input type="number" step="0.01" min="0" class="form-control form-control-sm qr-freight" required></td>' +
                    '<td><input type="number" step="0.01" min="0" class="form-control form-control-sm fw-bold qr-total" placeholder="Incl. all charges" required></td>' +
                    '<td class="qr-shot-cell"></td>' +
                    '<td class="qr-mail-cell"></td>' +
                    '<td><button type="button" class="btn btn-sm btn-link text-danger p-0 qr-del" title="Remove"><i class="fas fa-trash-alt"></i></button></td>';
                tr.dataset.requestId = q.request_id || '';
                tr.dataset.quoteId = q.id || '';
                tr.dataset.shot = '';
                if (q.request_id) {
                    tr.querySelector('.qr-forwarder').closest('td').insertAdjacentHTML('beforeend',
                        '<div class="small text-muted">via forwarder form</div>');
                    tr.querySelector('.qr-shot-cell').innerHTML = '<span class="text-muted">—</span>';
                    tr.querySelector('.qr-mail-cell').innerHTML = '<span class="text-muted">—</span>';
                } else {
                    // Manual quote (typed in by us): yellow "Manual" badge + optional screenshot and mail text.
                    tr.dataset.manual = '1';
                    tr.querySelector('.qr-forwarder').closest('td').insertAdjacentHTML('beforeend',
                        '<span class="badge bg-warning text-dark qr-manual-badge mt-1">Manual</span>');
                    tr.querySelector('.qr-shot-cell').innerHTML =
                        '<div class="d-flex align-items-center gap-1">' +
                            '<label class="btn btn-sm btn-outline-secondary mb-0 qr-shot-pick" title="Attach a screenshot (or click in this row and press Ctrl+V to paste one)">' +
                                '<i class="fas fa-paperclip"></i> Attach<input type="file" accept="image/*" class="d-none qr-shot-file"></label>' +
                            '<a class="qr-shot-view d-none" target="_blank" rel="noopener" title="Open full size"><img class="qr-shot-img" alt="Screenshot"></a>' +
                            '<button type="button" class="btn btn-sm btn-link text-danger p-0 qr-shot-del d-none" title="Remove screenshot"><i class="fas fa-times"></i></button>' +
                        '</div><div class="small qr-shot-msg"></div>';
                    tr.querySelector('.qr-mail-cell').innerHTML =
                        '<textarea class="form-control form-control-sm qr-mail" rows="2" maxlength="20000" placeholder="Paste the text of the mail here (optional)"></textarea>';
                    tr.querySelector('.qr-mail').value = q.mail_text ?? '';
                    qrShotSet(tr, q.screenshot_path || '', q.screenshot_url || '');
                }
                // Forwarder dropdown (names from the Suppliers page); keep a saved name even if it is no longer in the list.
                const fwSel = tr.querySelector('.qr-forwarder');
                const fwListOpts = FORWARDER_NAMES.map(function (f) {
                    return typeof f === 'string' ? { name: f, reference: '' } : { name: f.name, reference: f.reference || '' };
                });
                const fwCur = String(q.forwarder ?? '').trim();
                if (fwCur && !fwListOpts.some(n => n.name.toLowerCase() === fwCur.toLowerCase())) fwListOpts.push({ name: fwCur, reference: '' });
                fwSel.innerHTML = '<option value="">Select forwarder</option>' +
                    fwListOpts.map(n => '<option value="' + esc(n.name) + '">' + esc(forwarderLabel(n)) + '</option>').join('');
                fwSel.value = (fwListOpts.find(n => n.name.toLowerCase() === fwCur.toLowerCase()) || {}).name || '';
                tr.querySelector('.qr-line').value = q.shipping_line ?? '';
                tr.querySelector('.qr-port').value = q.landing_sea_port ?? '';
                tr.querySelector('.qr-sail').value = q.est_dt_sail ?? '';
                tr.querySelector('.qr-pickup').value = q.pickup_charges ?? '';
                tr.querySelector('.qr-document').value = q.document_charges ?? '';
                tr.querySelector('.qr-freight').value = q.freight ?? '';
                tr.querySelector('.qr-total').value = q.total ?? '';
                // A saved total that differs from Pickup + Document + Freight was typed by hand (other charges): keep it as is.
                const sum = round2(num(q.pickup_charges) + num(q.document_charges) + num(q.freight));
                tr.dataset.totalManual = (q.total !== null && q.total !== undefined && q.total !== '' && round2(num(q.total)) !== sum) ? '1' : '0';
                if (tr.dataset.totalManual === '0') qrAutoTotal(tr);
                if (q.approved_at) {
                    // approved quotes are locked: no editing, no deleting
                    tr.dataset.approved = '1';
                    tr.classList.add('table-success');
                    tr.querySelectorAll('input, select, textarea').forEach(el => { el.disabled = true; });
                    tr.querySelectorAll('.qr-shot-pick, .qr-shot-del').forEach(el => el.classList.add('d-none'));
                    tr.querySelector('.qr-del').outerHTML = '<i class="fas fa-lock text-success" title="Approved by ' + esc(q.approved_by || '') + ' — ' + esc(dayOf(q.approved_at, true)) + ' — locked"></i>';
                }
                qrBody.appendChild(tr);
                qrRecalc();
                return tr;
            }
            function openQrModal(row) {
                qrContainer = row.container_number;
                qrErr.classList.add('d-none');
                document.getElementById('qrModalContainer').textContent = row.container_number;
                qrBody.innerHTML = '';
                // Cheapest quote first; quotes without a total go to the bottom.
                const sorted = (row.quotes || []).slice().sort(function (a, b) {
                    const x = (a.total === null || a.total === undefined || a.total === '') ? Infinity : Number(a.total);
                    const y = (b.total === null || b.total === undefined || b.total === '') ? Infinity : Number(b.total);
                    return x - y;
                });
                sorted.forEach(q => qrAddRow(q));
                if (!sorted.length) qrAddRow();
                qrRecalc();
                bootstrap.Modal.getOrCreateInstance(qrModalEl).show();
            }
            // Total fills itself with Pickup + Freight; type over it if there are other charges (then it stays as typed).
            const round2 = n => Math.round(n * 100) / 100;
            function qrAutoTotal(tr) {
                if (tr.dataset.totalManual === '1') return;
                const p = tr.querySelector('.qr-pickup').value, d = tr.querySelector('.qr-document').value, f = tr.querySelector('.qr-freight').value;
                tr.querySelector('.qr-total').value = (String(p).trim() === '' && String(d).trim() === '' && String(f).trim() === '') ? '' : round2(num(p) + num(d) + num(f));
            }
            qrBody.addEventListener('input', function (e) {
                const tr = e.target.closest('tr');
                if (tr) {
                    if (e.target.classList.contains('qr-total')) {
                        // typing a total by hand locks it; clearing it hands control back to the automatic sum
                        tr.dataset.totalManual = e.target.value.trim() === '' ? '0' : '1';
                        if (tr.dataset.totalManual === '0') qrAutoTotal(tr);
                    } else if (e.target.classList.contains('qr-pickup') || e.target.classList.contains('qr-document') || e.target.classList.contains('qr-freight')) {
                        qrAutoTotal(tr);
                    }
                }
                qrRecalc();
            });
            qrBody.addEventListener('change', function (e) {
                const f = e.target.closest('.qr-shot-file');
                if (!f) return;
                const tr = f.closest('tr');
                const file = f.files && f.files[0];
                f.value = '';
                if (tr && file) qrShotUpload(tr, file);
            });
            qrBody.addEventListener('click', function (e) {
                const sd = e.target.closest('.qr-shot-del');
                if (sd) { qrShotSet(sd.closest('tr'), '', ''); return; }
            });
            // Ctrl+V with the cursor inside a manual row pastes a copied screenshot straight into that row.
            qrModalEl.addEventListener('paste', function (e) {
                const items = (e.clipboardData && e.clipboardData.items) ? [...e.clipboardData.items] : [];
                const img = items.find(i => String(i.type).indexOf('image/') === 0);
                if (!img) return;
                const tr = e.target.closest ? e.target.closest('#qrBody tr') : null;
                if (!tr || !tr.querySelector('.qr-shot-file') || tr.dataset.approved === '1') return;
                e.preventDefault();
                qrShotUpload(tr, img.getAsFile());
            });
            qrBody.addEventListener('click', function (e) {
                const del = e.target.closest('.qr-del');
                if (!del) return;
                del.closest('tr').remove();
                qrRecalc();
            });
            document.getElementById('qrAddRow').addEventListener('click', function () {
                qrAddRow().querySelector('.qr-forwarder').focus();
            });
            qrSave.addEventListener('click', async function () {
                qrErr.classList.add('d-none');
                qrSave.disabled = true;
                const quotes = [...qrBody.querySelectorAll('tr')].map(tr => ({
                    id: tr.dataset.quoteId || null,
                    request_id: tr.dataset.requestId || null,
                    forwarder: tr.querySelector('.qr-forwarder').value,
                    shipping_line: tr.querySelector('.qr-line').value,
                    landing_sea_port: tr.querySelector('.qr-port').value,
                    est_dt_sail: tr.querySelector('.qr-sail').value,
                    pickup_charges: tr.querySelector('.qr-pickup').value,
                    document_charges: tr.querySelector('.qr-document').value,
                    freight: tr.querySelector('.qr-freight').value,
                    total: tr.querySelector('.qr-total').value,
                    mail_text: tr.querySelector('.qr-mail') ? tr.querySelector('.qr-mail').value : '',
                    screenshot_path: tr.dataset.shot || '',
                }));
                // All fields are mandatory.
                const invalid = [...qrBody.querySelectorAll('input')].find(i => !i.checkValidity());
                if (invalid) {
                    qrErr.textContent = 'All fields are mandatory — please fill every field (Total is incl. of all charges).';
                    qrErr.classList.remove('d-none');
                    invalid.focus();
                    qrSave.disabled = false;
                    return;
                }
                try {
                    const res = await fetch(qrUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify({ container_number: qrContainer, quotes: quotes }),
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || !json.success) {
                        let msg = json.message || 'Could not save.';
                        if (json.errors) msg = Object.values(json.errors).flat().join(' ');
                        throw new Error(msg);
                    }
                    table.updateData([{ container_number: json.container_number, quotes: json.quotes }]);
                    reformatContainer(json.container_number);
                    approvedToBottom();
                    // Newly typed shipping lines become dropdown choices straight away (and stay for next time via the DB).
                    const slList = document.getElementById('qcShippingLineList');
                    (json.quotes || []).forEach(function (q) {
                        const name = String(q.shipping_line || '').trim();
                        if (name && ![...slList.options].some(o => o.value.toLowerCase() === name.toLowerCase())) {
                            slList.appendChild(new Option(name, name));
                        }
                    });
                    bootstrap.Modal.getOrCreateInstance(qrModalEl).hide();
                } catch (err) {
                    qrErr.textContent = err.message || 'Could not save.';
                    qrErr.classList.remove('d-none');
                } finally {
                    qrSave.disabled = false;
                }
            });
            // ── QR Form / Send / Text ─────────────────────────────────────
            const urls = {
                forwarders: @json(route('container.quotations.forwarders')),
                forwarderUpdate: @json(route('container.quotations.forwarders.update')),
                quoteUpdate: @json(route('container.quotations.quotes.update')),
                history: @json(route('container.quotations.history')),
                historySave: @json(route('container.quotations.history.save')),
                historyDelete: @json(route('container.quotations.history.delete')),
                requestDraft: @json(route('container.quotations.request.draft')),
                sendDraft: @json(route('container.quotations.send.draft')),
                drafts: @json(route('container.quotations.drafts')),
                draftSave: @json(route('container.quotations.drafts.save')),
                draftDelete: @json(route('container.quotations.drafts.delete')),
                draftSelect: @json(route('container.quotations.drafts.select')),
                forwarderSelection: @json(route('container.quotations.forwarders.selection')),
                forwarderSelected: @json(route('container.quotations.forwarders.selected')),
                text: @json(route('container.quotations.text')),
                formData: @json(route('container.quotations.form.data')),
                preview: @json(route('container.quotations.preview')),
                send: @json(route('container.quotations.send')),
                ack: @json(route('container.quotations.ack')),
                clear: @json(route('container.quotations.clear')),
            };
            async function api(url, method, body) {
                const opts = {
                    method: method || 'GET',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                };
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
            function showMsg(el, msg) {
                if (!msg) { el.classList.add('d-none'); return; }
                el.textContent = msg;
                el.classList.remove('d-none');
            }

            // Approve one quote from the L1 / L2 / L3 popup. A later change (remove or move) needs a reason.
            let lRow = null;
            function quoteMoney(q) {
                return '$' + Number(q.total || 0).toLocaleString(undefined, { minimumFractionDigits: 2 });
            }
            async function postApproval(body) {
                const res = await fetch(@json(route('container.quotations.approve')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json', 'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(body),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || !json.success) throw new Error(json.message || 'Could not approve.');
                return json;
            }
            async function approveQuote(q, cb, opts) {
                opts = opts || {};
                const who = q.forwarder || 'this forwarder';
                let reason = '';
                if (opts.clear) {
                    reason = await askApprovalReason('Remove the approval of ' + who + ' (' + quoteMoney(q) + ')?');
                    if (reason === null) { cb.checked = true; return; }
                } else if (opts.changing) {
                    reason = await askApprovalReason('Move the approval from ' + (opts.from || 'the current quote') + ' to ' + who + ' (' + quoteMoney(q) + ')?');
                    if (reason === null) { cb.checked = false; return; }
                } else if (!confirm('Approve the quote from ' + who + ' (' + quoteMoney(q) + ')?\n\nYou can change this later, but a reason will be required.')) {
                    cb.checked = false;
                    return;
                }
                cb.disabled = true;
                try {
                    const json = await postApproval({ quote_id: q.id, clear: !!opts.clear, reason: reason });
                    table.updateData([{ container_number: json.container_number, quotes: json.quotes }]);
                    reformatContainer(json.container_number);
                    approvedToBottom();
                    if (lRow) { lRow.quotes = json.quotes; renderLModal(lRow); }
                } catch (err) {
                    cb.checked = !!opts.clear;
                    cb.disabled = false;
                    alert(err.message);
                }
            }

            // L1 / L2 / L3 popup
            const lModalEl = document.getElementById('lModal');
            function renderLModal(row) {
                const fm = v => (v === null || v === undefined || v === '') ? '<span class="text-muted">—</span>'
                    : '$' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const ranked = rankedQuotes(row.quotes);
                const approvedQ = (row.quotes || []).find(q => q.approved_at);
                const approveCell = function (q) {
                    if (q.approved_at) {
                        const box = canEdit
                            ? '<input type="checkbox" class="form-check-input lm-approve" data-id="' + q.id + '" data-approved="1" checked style="accent-color:#16a34a;" title="Untick to remove this approval. A reason is required.">'
                            : '<input type="checkbox" class="form-check-input" checked disabled style="opacity:1;accent-color:#16a34a;" title="Approved">';
                        return '<div style="line-height:1.3">' + box +
                            '<div class="small fw-semibold">' + esc(q.approved_by || '') + '</div><div class="small text-muted">' + esc(dayOf(q.approved_at, true)) + '</div>' +
                            approvalReasonLine(q.approval_reason) + '</div>';
                    }
                    const changing = !!approvedQ;
                    return '<input type="checkbox" class="form-check-input lm-approve" data-id="' + q.id + '"' + (changing ? ' data-changing="1"' : '') + (!canEdit ? ' disabled' : '') +
                        ' title="' + (!canEdit ? 'Only 5Core users can approve' : (changing ? 'Tick to move the approval to this quote. A reason is required.' : 'Tick to approve')) + '">';
                };
                const line = function (label, q, hl) {
                    if (!q) return '<tr><td><b>' + label + '</b></td><td colspan="8" class="text-muted">—</td></tr>';
                    return '<tr' + (hl ? ' class="table-success"' : '') + '><td><b>' + label + '</b></td>' +
                        '<td>' + esc(q.forwarder || '') + '</td><td>' + (esc(q.shipping_line || '') || '<span class="text-muted">—</span>') + '</td>' +
                        '<td>' + (esc(fmtDate(q.est_dt_sail)) || '<span class="text-muted">—</span>') + '</td>' +
                        '<td class="text-end">' + fm(q.pickup_charges) + '</td><td class="text-end">' + fm(q.document_charges) + '</td><td class="text-end">' + fm(q.freight) + '</td>' +
                        '<td class="text-end fw-bold">' + fm(q.total) + '</td><td class="text-center">' + approveCell(q) + '</td></tr>';
                };
                let html = ['L1', 'L2', 'L3'].map((label, i) => line(label, ranked[i], i === 0)).join('');
                // an approved quote that is not in the lowest three is still shown
                if (approvedQ && !ranked.slice(0, 3).some(q => q.id === approvedQ.id)) html += line('✓', approvedQ, false);
                document.getElementById('lBody').innerHTML = html;
                document.getElementById('lBody').dataset.container = row.container_number;
            }
            function openLModal(row) {
                lRow = row;
                document.getElementById('lContainer').textContent = row.container_number;
                renderLModal(row);
                bootstrap.Modal.getOrCreateInstance(lModalEl).show();
            }
            document.getElementById('lBody').addEventListener('change', function (e) {
                const cb = e.target.closest('.lm-approve');
                if (!cb || !lRow) return;
                const q = (lRow.quotes || []).find(x => String(x.id) === cb.dataset.id);
                if (!q) return;
                if (cb.dataset.approved === '1') {
                    if (cb.checked) return;
                    approveQuote(q, cb, { clear: true });
                    return;
                }
                if (!cb.checked) return;
                const from = (lRow.quotes || []).find(x => x.approved_at);
                approveQuote(q, cb, { changing: cb.dataset.changing === '1', from: from && from.forwarder });
            });

            // QR Form (combined preview)
            const qfModalEl = document.getElementById('qfModal');
            async function openFormModal(row) {
                document.getElementById('qfContainer').textContent = row.container_number;
                // Title: container number · load port · supplier (the Q details start collapsed).
                const setSub = function (port, supplier) {
                    const bits = [];
                    if (String(port || '').trim()) bits.push('Load Port: <b>' + esc(String(port).trim()) + '</b>');
                    if (String(supplier || '').trim()) bits.push('Supplier: <b>' + esc(toNameCase(String(supplier).trim())) + '</b>');
                    document.getElementById('qfSub').innerHTML = bits.join(' &nbsp;|&nbsp; ');
                };
                setSub(row.loading_port, row.supplier);
                // By default "Forwarder quote" and "Requests sent" are open; the Q details are collapsed.
                [['qfQ', false], ['qfQuoteBody', true], ['qfRequestsWrap', true]].forEach(function (s) {
                    const el = document.getElementById(s[0]);
                    const btn = qfModalEl.querySelector('.qf-sec-toggle[data-target="' + s[0] + '"]');
                    if (el) el.classList.toggle('d-none', !s[1]);
                    if (btn) { btn.setAttribute('aria-expanded', s[1] ? 'true' : 'false'); btn.classList.toggle('collapsed', !s[1]); }
                });
                const qBox = document.getElementById('qfQ');
                const reqBody = document.getElementById('qfRequests');
                qBox.innerHTML = '<div class="col-12 text-muted">Loading…</div>';
                reqBody.innerHTML = '';
                qfManual = [];
                qfFwEdit = null;
                qfSel.clear();
                bootstrap.Modal.getOrCreateInstance(qfModalEl).show();
                try {
                    const j = await api(urls.formData + '?container=' + encodeURIComponent(row.container_number));
                    const d = j.details;
                    setSub(d.loading_port || row.loading_port, d.supplier || row.supplier);
                    document.getElementById('qfNoQ').classList.toggle('d-none', !!d.has_details);
                    const fieldsQ = [
                        ['Container', d.container_number, 2], ['Container Size', d.container_size, 2], ['Gross Weight', d.gross_weight, 2],
                        ['Load Port', d.loading_port, 2], ['Via Port', d.via_port, 2], ['Discharge Port', d.discharge_port, 2],
                    ];
                    qBox.innerHTML = fieldsQ.map(f =>
                        '<div class="col-md-' + f[2] + '"><label class="form-label small fw-semibold">' + f[0] + '</label>' +
                        '<input class="form-control qf-locked" disabled value="' + esc(f[1] || '') + '"></div>').join('') +
                        '<div class="col-12"><label class="form-label small fw-semibold">Address</label>' +
                        '<textarea class="form-control qf-locked" rows="1" style="resize:none;" title="' + esc(d.pickup_address || '') + '" disabled>' + esc(d.pickup_address || '') + '</textarea></div>';
                    qfManual = j.manual_quotes || [];
                    qfHist = j.history || { byId: {}, byName: {} };
                    renderRequestRows(j.requests);
                } catch (err) {
                    qBox.innerHTML = '<div class="col-12 text-danger">' + esc(err.message) + '</div>';
                }
            }
            // Quotes entered by hand (yellow "Manual") are listed together with the requests sent to forwarders.
            let qfManual = [];
            function manualAsRequest(q) {
                return {
                    manual: true, id: 'm' + q.id, forwarder: q.forwarder, email: '', sent_at: null, submitted_at: null, last_error: null,
                    shipping_line: q.shipping_line, landing_sea_port: q.landing_sea_port, est_dt_sail: q.est_dt_sail, pickup_charges: q.pickup_charges,
                    document_charges: q.document_charges, freight: q.freight, total: q.total, quote_id: q.id,
                    approved_by: q.approved_by, approved_at: q.approved_at, approval_reason: q.approval_reason || '', changed: false, url: null,
                    mail_text: q.mail_text, screenshot_url: q.screenshot_url, updated_by: q.updated_by,
                };
            }
            function renderRequestRows(reqs) {
                const reqBody = document.getElementById('qfRequests');
                qfLastReqs = reqs || [];
                reqs = (reqs || []).concat((qfManual || []).map(manualAsRequest));
                qfAllReqs = reqs;
                if (!reqs.length) {
                    reqBody.innerHTML = '<tr><td colspan="16" class="text-muted">Nothing sent yet — use the Send button.</td></tr>';
                    return;
                }
                const hasTotal = r => r.total !== null && r.total !== undefined && r.total !== '';
                // Whole dollars (rounded off): $10,800 not $10,800.00
                const usd = v => (v === null || v === undefined || v === '') ? '—'
                    : '$' + Math.round(Number(v)).toLocaleString(undefined, { maximumFractionDigits: 0 });
                // Lowest total on top (L1, L2, L3 …); requests without a total follow, in the order they were sent.
                reqs = reqs.map((r, i) => ({ r: r, i: i })).sort(function (a, b) {
                    const x = hasTotal(a.r), y = hasTotal(b.r);
                    if (x && y) return (Number(a.r.total) - Number(b.r.total)) || (a.i - b.i);
                    if (x !== y) return x ? -1 : 1;
                    return a.i - b.i;
                }).map(o => o.r);
                // Per column: the lowest amount stays normal, anything higher is shown in red.
                const colMin = {};
                ['pickup_charges', 'document_charges', 'freight', 'total'].forEach(function (k) {
                    const vals = reqs.map(r => r[k]).filter(v => v !== null && v !== undefined && v !== '').map(Number);
                    colMin[k] = vals.length ? Math.min.apply(null, vals) : null;
                });
                const amt = function (r, k, extra) {
                    const v = r[k];
                    const high = v !== null && v !== undefined && v !== '' && colMin[k] !== null && Number(v) > colMin[k];
                    return '<td class="text-end ' + (extra || '') + (high ? ' text-danger' : '') + '">' + usd(v) + '</td>';
                };
                const anyApproved = reqs.some(r => r.approved_at);
                let rankNo = 0;
                reqBody.innerHTML = reqs.map(function (r) {
                    const isL1 = hasTotal(r) && rankNo === 0;
                    const rank = hasTotal(r)
                        ? '<span class="badge ' + (isL1 ? 'bg-success' : 'bg-secondary') + '">L' + (++rankNo) + '</span>'
                        : '<span class="text-muted">—</span>';
                    const status = r.manual
                        ? '<span class="badge bg-warning text-dark">Manual</span>' + (r.updated_by ? '<div class="small text-muted">' + esc(r.updated_by) + '</div>' : '')
                        : r.submitted_at
                        ? '<span class="badge bg-success">Submitted</span><div class="small text-muted" title="' + esc(r.submitted_at) + '">' + esc(dayOf(r.submitted_at)) + '</div>'
                        : (r.last_error ? '<span class="badge bg-danger" title="' + esc(r.last_error) + '">Send failed</span>'
                            : '<span class="badge bg-warning text-dark">Awaiting quote</span>');
                    const money = f => ['Pickup Charges', 'Document Charges', 'Freight', 'Total'].includes(f);
                    const show = (f, v) => (v === null || v === undefined || v === '') ? '<i>empty</i>'
                        : esc(money(f) ? '$' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : (f === 'Est Dt Sail' ? fmtDate(v) : v));
                    const fwEditRow = (qfFwEdit && qfFwEdit.key === String(r.id))
                        ? (function () {
                            const p = qfFwEdit.party;
                            const locked = !!r.approved_at;
                            const lk = locked ? ' disabled' : '';
                            const num2 = v => (v === null || v === undefined) ? '' : v;
                            const fld = (label, cls, html) => '<div class="col-6 col-md-3 col-lg-2"><label class="form-label small fw-semibold mb-0">' + label + '</label>' + html + '</div>';
                            const inp = (cls, type, val, extra) => '<input type="' + type + '" class="form-control ' + cls + '" value="' + esc(String(val ?? '')) + '" ' + (extra || '') + '>';
                            return '<tr class="qf-fe-row"><td colspan="16" class="qf-fe-box" data-totalmanual="0" style="text-align:left !important;background:#f1f5f9;"><div class="row g-2 align-items-end">' +
                                fld('Forwarder *', '', inp('qf-fe-name', 'text', p ? p.name : r.forwarder, 'maxlength="100" placeholder="Name"')) +
                                (p && p.type === 'Forwarders' ? fld('Reference', '', inp('qf-fe-reference', 'text', p.reference || '', 'maxlength="100" placeholder="Reference"')) : '') +
                                (p ? fld('Company', '', inp('qf-fe-company', 'text', p.company || '', 'maxlength="100" placeholder="Company"')) +
                                     fld('Email', '', inp('qf-fe-email', 'text', p.email || '', 'maxlength="255" placeholder="Email"')) : '') +
                                fld('Shipping Line', '', inp('qf-fe-line', 'text', r.shipping_line || '', 'maxlength="255" list="qcShippingLineList" autocomplete="off"' + lk)) +
                                fld('Landing Sea Port' + (r.manual ? ' *' : ''), '', inp('qf-fe-port', 'text', r.landing_sea_port || '', 'maxlength="255" autocomplete="off"' + lk)) +
                                fld('Est Dt Sail', '', inp('qf-fe-sail', 'date', r.est_dt_sail || '', lk)) +
                                fld('Pickup ($)', '', inp('qf-fe-pickup', 'number', num2(r.pickup_charges), 'step="0.01" min="0"' + lk)) +
                                fld('Document ($)', '', inp('qf-fe-document', 'number', num2(r.document_charges), 'step="0.01" min="0"' + lk)) +
                                fld('Freight ($)', '', inp('qf-fe-freight', 'number', num2(r.freight), 'step="0.01" min="0"' + lk)) +
                                fld('Total ($)', '', inp('qf-fe-total', 'number', num2(r.total), 'step="0.01" min="0" placeholder="Incl. all charges"' + lk)) +
                                '<div class="col-12 d-flex gap-2 align-items-center"><button type="button" class="btn btn-sm btn-success qf-fe-save">Save</button><button type="button" class="btn btn-sm btn-light qf-fe-cancel">Cancel</button>' +
                                (locked ? '<span class="small text-muted">Approved quote — charges are locked; only the forwarder details can be changed.</span>' : '<span class="small text-muted">Total is incl. of all charges. Leave the charges empty to change only the forwarder details.</span>') +
                                '<span class="small text-danger qf-fe-msg"></span></div></div></td></tr>';
                        })()
                        : '';
                    const alertRow = r.changed
                        ? '<tr class="table-danger"><td colspan="16"><i class="fas fa-triangle-exclamation qc-alert-tri"></i>' +
                          '<b>' + esc(r.forwarder) + ' changed the quote after saving</b> <span class="small text-muted">(' + esc(dayOf(r.changed_at || '')) + ')</span>' +
                          '<div class="small mt-1">' + (r.changes || []).map(c =>
                              '<span class="me-3">' + esc(c.label) + ': <s>' + show(c.label, c.old) + '</s> → <b>' + show(c.label, c.new) + '</b></span>').join('') + '</div>' +
                          '<button type="button" class="btn btn-sm btn-outline-danger mt-1 qf-ack" data-id="' + r.id + '"><i class="fas fa-check me-1"></i>Acknowledge</button></td></tr>'
                        : '';
                    // Resubmitted quotes are separate records: shown here next to the original quote, with the change vs the previous one.
                    const revs = r.resubmissions || [];
                    const revRow = revs.length ? (function () {
                        const versions = [{ label: 'Original', submitted_at: r.submitted_at, q: r }].concat(revs.map(v => ({ label: 'Revision ' + v.revision_no, submitted_at: v.submitted_at, q: v })));
                        const num = v => (v === null || v === undefined || v === '') ? null : Number(v);
                        const money = v => num(v) === null ? '—' : '$' + num(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        const diff = function (cur, prev) {
                            if (prev === undefined || num(cur) === null || num(prev) === null) return '';
                            const d = Math.round((num(cur) - num(prev)) * 100) / 100;
                            if (d === 0) return '<div class="small text-muted">no change</div>';
                            return '<div class="small fw-semibold ' + (d < 0 ? 'text-success' : 'text-danger') + '">' + (d > 0 ? '+' : '−') + '$' + Math.abs(d).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</div>';
                        };
                        const txt = (cur, prev, fmt) => {
                            const changed = prev !== undefined && String(cur || '') !== String(prev || '');
                            return '<td' + (changed ? ' class="table-warning"' : '') + '>' + (cur ? esc(fmt ? fmt(cur) : cur) : '—') + '</td>';
                        };
                        const amtCell = (k, i, cls) => '<td class="text-end ' + (cls || '') + '">' + money(versions[i].q[k]) + diff(versions[i].q[k], i ? versions[i - 1].q[k] : undefined) + '</td>';
                        return '<tr class="qf-rev-row"><td colspan="16" style="background:#fffbeb;text-align:left !important;">' +
                            '<div class="fw-semibold mb-1"><i class="fas fa-code-compare me-1"></i>' + esc(r.forwarder) + ' resubmitted — comparison with the previous quotation</div>' +
                            '<table class="table table-sm table-bordered align-middle mb-0 bg-white"><thead><tr><th>Version</th><th>Submitted</th><th>Shipping Line</th><th>Landing Sea Port</th><th>Est Dt Sail</th>' +
                            '<th class="text-end">Pickup</th><th class="text-end">Document</th><th class="text-end">Freight</th><th class="text-end">Total</th></tr></thead><tbody>' +
                            versions.map(function (v, i) {
                                const p = i ? versions[i - 1].q : undefined;
                                return '<tr><td class="fw-semibold text-nowrap">' + esc(v.label) + '</td><td class="small text-nowrap">' + (v.submitted_at ? esc(dayOf(v.submitted_at)) : '—') + '</td>' +
                                    txt(v.q.shipping_line, p && p.shipping_line) + txt(v.q.landing_sea_port, p && p.landing_sea_port) + txt(v.q.est_dt_sail, p && p.est_dt_sail, fmtDate) +
                                    amtCell('pickup_charges', i) + amtCell('document_charges', i) + amtCell('freight', i) + amtCell('total', i, 'fw-bold') + '</tr>';
                            }).join('') + '</tbody></table></td></tr>';
                    })() : '';
                    const apprCell = r.approved_at
                        ? '<td class="text-center" style="line-height:1.25">' +
                            (canEdit
                                ? '<input type="checkbox" class="form-check-input qf-approve" data-approved="1" data-quote="' + (r.quote_id || '') + '" data-forwarder="' + esc(r.forwarder) + '" data-total="' + (r.total ?? '') + '" checked style="accent-color:#16a34a;" title="Untick to remove this approval. A reason is required.">'
                                : '<input type="checkbox" class="form-check-input" checked disabled style="opacity:1;accent-color:#16a34a;" title="Approved">') +
                            '<div class="small fw-semibold">' + esc(r.approved_by || '') + '</div><div class="small text-muted">' + esc(dayOf(r.approved_at, true)) + '</div>' +
                            approvalReasonLine(r.approval_reason) + '</td>'
                        : '<td class="text-center"><input type="checkbox" class="form-check-input qf-approve" data-quote="' + (r.quote_id || '') + '" data-forwarder="' + esc(r.forwarder) + '" data-total="' + (r.total ?? '') + '"' +
                            (anyApproved ? ' data-changing="1"' : '') +
                            (!canEdit || !r.quote_id ? ' disabled' : '') +
                            ' title="' + (!r.quote_id ? 'No quote received from this forwarder yet' : (anyApproved ? 'Tick to move the approval to this quote. A reason is required.' : 'Tick to approve this quote')) + '"></td>';
                    // Manual quote: its screenshot and the pasted mail text show right under the row.
                    const extraRow = (r.manual && (r.mail_text || r.screenshot_url))
                        ? '<tr class="qf-extra-row"><td colspan="16"><div class="d-flex gap-3 align-items-start flex-wrap">' +
                          (r.screenshot_url ? '<a href="' + esc(r.screenshot_url) + '" target="_blank" rel="noopener" title="Open screenshot full size"><img class="qf-extra-img" src="' + esc(r.screenshot_url) + '" alt="Screenshot"></a>' : '') +
                          (r.mail_text ? '<div class="flex-fill"><div class="small fw-semibold text-muted">Mail text</div><div class="qf-extra-text">' + esc(r.mail_text) + '</div></div>' : '') +
                          '</div></td></tr>'
                        : '';
                    const linkCell = r.manual
                        ? '<td><span class="text-muted">—</span></td>'
                        : '<td><button type="button" class="btn btn-sm btn-outline-secondary qf-copy" data-url="' + esc(r.url || '') + '" title="Copy the forwarder\'s form link"><i class="fas fa-link"></i></button></td>';
                    return '<tr' + (r.approved_at ? ' class="qf-approved"' : (isL1 ? ' class="table-success"' : (r.changed ? ' class="table-danger"' : ''))) + '><td><input type="checkbox" class="form-check-input qf-sel" data-key="' + esc(String(r.id)) + '"' + (qfSel.has(String(r.id)) ? ' checked' : '') + '></td><td>' + rank + '</td><td class="text-nowrap">' + esc(r.forwarder) +
                        (canEdit ? ' <button type="button" class="btn btn-sm btn-link p-0 ms-1 qf-fw-edit" data-key="' + esc(String(r.id)) + '" data-fid="' + (r.forwarder_id || '') + '" data-name="' + esc(r.forwarder) + '" title="Edit forwarder name / company / email"><i class="fas fa-pen" style="font-size:.7rem"></i></button>' : '') +
                        '</td><td>' + (String(r.email || '').trim() ? '<span class="qc-addr-dot" title="' + esc(r.email) + '"></span><button type="button" class="qc-copy-btn" data-copy="' + esc(r.email) + '" title="Copy email"><i class="far fa-copy"></i></button>' : '<span class="text-muted">—</span>') + '</td>' +
                        '<td class="small text-nowrap">' + (r.sent_at ? '<span title="' + esc(r.sent_at) + '">' + esc(dayOf(r.sent_at)) + '</span>' : '—') + '</td><td>' + status +
                        (r.allow_resubmission ? '<div><span class="badge bg-info text-dark" title="This forwarder\'s link accepts one revised quote">Resubmission on</span></div>' : '') +
                        ((r.resubmissions || []).length ? '<div><span class="badge bg-secondary" title="Revised quotes received">' + r.resubmissions.length + ' revision' + (r.resubmissions.length === 1 ? '' : 's') + '</span></div>' : '') + '</td>' +
                        '<td>' + (r.shipping_line ? esc(r.shipping_line) : '—') + (r.landing_sea_port ? '<div class="small text-muted" title="Landing sea port"><i class="fas fa-anchor me-1"></i>' + esc(r.landing_sea_port) + '</div>' : '') + '</td>' +
                        '<td class="text-nowrap">' + (r.est_dt_sail ? esc(fmtDate(r.est_dt_sail)) : '—') + '</td>' +
                        amt(r, 'pickup_charges') + amt(r, 'document_charges') + amt(r, 'freight') + amt(r, 'total', 'fw-bold') +
                        linkCell + apprCell + histCell(r) + clearCell(r) + '</tr>' + fwEditRow + alertRow + revRow + extraRow;
                }).join('');
                qfSelSync();
            }
            // Row selection (checkbox column before Rank)
            const qfSel = new Set();
            function qfSelSync() {
                const all = document.getElementById('qfSelAll') || {};
                const boxes = [...qfModalEl.querySelectorAll('#qfRequests .qf-sel:not(:disabled)')];
                const n = boxes.filter(b => b.checked).length;
                const cnt = document.getElementById('qfSelCount');
                if (cnt) cnt.textContent = String(n);
                const sdb = document.getElementById('qfShowDraft');
                if (sdb) sdb.disabled = n === 0;
                const cb = document.getElementById('qfClearSel');
                if (cb) {
                    const cc = qfClearable().length;
                    cb.disabled = cc === 0;
                    document.getElementById('qfClearCount').textContent = String(cc);
                }
                all.checked = boxes.length > 0 && n === boxes.length;
                all.indeterminate = n > 0 && n < boxes.length;
            }
            qfModalEl.addEventListener('change', function (e) {
                if (e.target.id === 'qfSelAll') {
                    qfModalEl.querySelectorAll('#qfRequests .qf-sel:not(:disabled)').forEach(function (b) {
                        b.checked = e.target.checked;
                        if (b.checked) qfSel.add(b.dataset.key); else qfSel.delete(b.dataset.key);
                    });
                    qfSelSync();
                    return;
                }
                const cb = e.target.closest('.qf-sel');
                if (!cb) return;
                if (cb.checked) qfSel.add(cb.dataset.key); else qfSel.delete(cb.dataset.key);
                qfSelSync();
            });
            // History column: issues logged per forwarder (commitment / performance)
            let qfHist = { byId: {}, byName: {} };
            function histCount(r) {
                const byId = (qfHist && qfHist.byId) || {}, byName = (qfHist && qfHist.byName) || {};
                if (r.forwarder_id && byId[String(r.forwarder_id)] !== undefined) return Number(byId[String(r.forwarder_id)]);
                return Number(byName[String(r.forwarder || '').trim().toLowerCase()] || 0);
            }
            // Clear column: "C" wipes this forwarder's (or manual) quote so a fresh one can be requested (not for approved quotes).
            function clearCell(r) {
                const has = r.total !== null && r.total !== undefined && r.total !== '';
                const off = !canEdit || !has || !!r.approved_at;
                const who = r.manual ? (r.forwarder || 'this') + ' (manual)' : (r.forwarder || '');
                const tip = !has ? 'No quote to clear' : (r.approved_at ? 'Approved quote cannot be cleared' : 'Clear ' + who + '\'s quote so a fresh one can be requested');
                return '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger qf-clear fw-bold" data-id="' + esc(String(r.id)) + '" style="min-width:30px;padding:1px 8px;"' +
                    (off ? ' disabled' : '') + ' title="' + esc(tip) + '">C</button></td>';
            }
            function histCell(r) {
                const n = histCount(r);
                const attrs = ' data-fid="' + (r.forwarder_id || '') + '" data-name="' + esc(r.forwarder || '') + '"';
                return '<td class="text-center text-nowrap">' +
                    '<button type="button" class="btn btn-sm qf-hist-open ' + (n ? 'btn-outline-danger' : 'btn-outline-secondary') + '"' + attrs + ' title="View ' + esc(r.forwarder || '') + ' history" style="min-width:34px;padding:1px 8px;">' + n + '</button>' +
                    (canEdit ? ' <button type="button" class="btn btn-sm btn-primary qf-hist-add"' + attrs + ' title="Add an issue for ' + esc(r.forwarder || '') + '" style="padding:1px 7px;"><i class="fas fa-plus" style="font-size:.7rem"></i></button>' : '') +
                    '</td>';
            }
            // Edit a forwarder (name / company / email) right from the QR Form
            let qfFwEdit = null;      // { key, party|null }
            let qfLastReqs = [];
            let qfAllReqs = [];
            function qfRerender() { renderRequestRows(qfLastReqs); }
            async function qfReloadForm() {
                const cn = document.getElementById('qfContainer').textContent;
                const j = await api(urls.formData + '?container=' + encodeURIComponent(cn));
                qfManual = j.manual_quotes || [];
                qfHist = j.history || qfHist;
                qfLastReqs = j.requests || [];
                table.setData();
                qfRerender();
            }
            // Total follows Pickup + Document + Freight until it is typed over by hand.
            qfModalEl.addEventListener('input', function (e) {
                const box = e.target.closest('.qf-fe-box');
                if (!box) return;
                const g = c => box.querySelector(c);
                if (e.target.classList.contains('qf-fe-total')) {
                    box.dataset.totalmanual = e.target.value.trim() === '' ? '0' : '1';
                }
                if (box.dataset.totalmanual !== '1' && (e.target.classList.contains('qf-fe-pickup') || e.target.classList.contains('qf-fe-document') || e.target.classList.contains('qf-fe-freight') || e.target.classList.contains('qf-fe-total'))) {
                    const p = g('.qf-fe-pickup').value, d = g('.qf-fe-document').value, f = g('.qf-fe-freight').value;
                    g('.qf-fe-total').value = (String(p).trim() === '' && String(d).trim() === '' && String(f).trim() === '') ? '' : round2(num(p) + num(d) + num(f));
                }
            });
            qfModalEl.addEventListener('click', async function (e) {
                const ed = e.target.closest('.qf-fw-edit');
                if (ed) {
                    ed.disabled = true;
                    try {
                        const j = await api(urls.forwarders + '?type=Forwarders');
                        const fid = Number(ed.dataset.fid || 0), nm = String(ed.dataset.name || '').toLowerCase();
                        const p = (j.forwarders || []).find(f => (fid && f.id === fid) || (!fid && String(f.name).toLowerCase() === nm)) || null;
                        qfFwEdit = { key: ed.dataset.key, party: p };
                        qfRerender();
                        // the total is a manual one when it differs from the sum of the charges
                        const box = qfModalEl.querySelector('.qf-fe-box');
                        if (box) {
                            const v = c => box.querySelector(c).value;
                            const t = v('.qf-fe-total');
                            box.dataset.totalmanual = (t !== '' && round2(num(t)) !== round2(num(v('.qf-fe-pickup')) + num(v('.qf-fe-document')) + num(v('.qf-fe-freight')))) ? '1' : '0';
                        }
                        qfModalEl.querySelector('.qf-fe-name')?.focus();
                    } catch (err) { alert(err.message); ed.disabled = false; }
                    return;
                }
                if (e.target.closest('.qf-fe-cancel')) { qfFwEdit = null; qfRerender(); return; }
                const sv = e.target.closest('.qf-fe-save');
                if (!sv) return;
                const box = sv.closest('.qf-fe-box');
                const g = c => box.querySelector(c);
                const msg = g('.qf-fe-msg');
                const r = qfAllReqs.find(x => String(x.id) === qfFwEdit.key);
                const name = g('.qf-fe-name').value.trim();
                if (!name) { msg.textContent = 'Enter a forwarder name.'; return; }
                msg.textContent = '';
                const locked = !!(r && r.approved_at);
                const vals = ['.qf-fe-line', '.qf-fe-sail', '.qf-fe-pickup', '.qf-fe-document', '.qf-fe-freight', '.qf-fe-total', '.qf-fe-port'].map(c => g(c).value.trim());
                const anyQuote = vals.some(v => v !== '');
                const saveQuote = !locked && r && (anyQuote || r.quote_id);
                if (saveQuote) {
                    const bad = ['.qf-fe-line', '.qf-fe-sail', '.qf-fe-pickup', '.qf-fe-freight', '.qf-fe-total'].concat(r.manual ? ['.qf-fe-port'] : []).find(c => g(c).value.trim() === '' || !g(c).checkValidity());
                    if (bad) { msg.textContent = 'Fill Shipping Line' + (r.manual ? ', Landing Sea Port' : '') + ', Est Dt Sail, Pickup, Freight and Total (Document is optional).'; g(bad).focus(); return; }
                }
                sv.disabled = true;
                try {
                    // 1) forwarder details (shared Suppliers record; the new name is copied onto the quotes)
                    if (qfFwEdit.party) {
                        const partyPayload = {
                            id: qfFwEdit.party.id,
                            name: name,
                            company: g('.qf-fe-company').value.trim(),
                            email: g('.qf-fe-email').value.trim(),
                        };
                        const refEl = g('.qf-fe-reference');
                        if (refEl) partyPayload.reference = refEl.value.trim();
                        const j = await api(urls.forwarderUpdate, 'POST', partyPayload);
                        if (j.type === 'Forwarders') setForwarderOptions(j.forwarders);
                    }
                    // 2) the quote itself
                    if (saveQuote) {
                        await api(urls.quoteUpdate, 'POST', {
                            container_number: document.getElementById('qfContainer').textContent,
                            quote_id: r.quote_id || null,
                            request_id: r.manual ? null : r.id,
                            forwarder: name,
                            shipping_line: vals[0],
                            landing_sea_port: vals[6],
                            est_dt_sail: vals[1],
                            pickup_charges: vals[2],
                            document_charges: vals[3],
                            freight: vals[4],
                            total: vals[5],
                        });
                    }
                    qfFwEdit = null;
                    await qfReloadForm();
                } catch (err) { msg.textContent = err.message; sv.disabled = false; }
            });
            // Open / close toggle for the "Requests sent for this container" list
            // Chevron (v) buttons: hide / show each section of the QR Form
            qfModalEl.addEventListener('click', function (e) {
                const t = e.target.closest('.qf-sec-toggle');
                if (!t) return;
                const target = document.getElementById(t.dataset.target);
                if (!target) return;
                const open = target.classList.toggle('d-none') === false;
                t.setAttribute('aria-expanded', open ? 'true' : 'false');
                t.classList.toggle('collapsed', !open);
            });
            // "+ Add": enter one more forwarder quote by hand (opens the quotes table with a fresh empty row)
            document.getElementById('qfAddQuote')?.addEventListener('click', function () {
                const cn = document.getElementById('qfContainer').textContent;
                const row = table.getData().find(r => r.container_number === cn);
                if (!row) return;
                qfModalEl.addEventListener('hidden.bs.modal', function () {
                    openQrModal(row);
                    if ((row.quotes || []).length) qrAddRow().querySelector('.qr-forwarder').focus();
                }, { once: true });
                bootstrap.Modal.getOrCreateInstance(qfModalEl).hide();
            });
            // Copy icon next to the green dot (email) in the requests table.
            qfModalEl.addEventListener('click', function (e) {
                const btn = e.target.closest('.qc-copy-btn[data-copy]');
                if (!btn) return;
                copyText(btn.dataset.copy, function (ok) {
                    const icon = btn.querySelector('i');
                    btn.classList.toggle('copied', ok);
                    if (icon) icon.className = ok ? 'fas fa-check' : 'fas fa-triangle-exclamation';
                    btn.title = ok ? 'Copied' : 'Copy failed';
                    setTimeout(function () {
                        btn.classList.remove('copied');
                        if (icon) icon.className = 'far fa-copy';
                        btn.title = 'Copy email';
                    }, 1500);
                });
            });
            // Clear (C): single row button, or bulk for every ticked forwarder that has a quote (approved ones are skipped).
            function qfClearable() {
                return (qfAllReqs || []).filter(r => qfSel.has(String(r.id)) && !r.approved_at &&
                    r.total !== null && r.total !== undefined && r.total !== '');
            }
            async function qfClear(list) {
                if (!list.length) return;
                const names = list.map(r => r.forwarder + (r.manual ? ' (manual)' : '')).join(', ');
                if (!confirm('Clear the submitted quote of: ' + names + '?\n\nThe form becomes blank again so you can request fresh data. ' +
                    'A copy of the cleared quote is kept in the log.')) return;
                const cn = document.getElementById('qfContainer').textContent;
                try {
                    const j = await api(urls.clear, 'POST', {
                        container_number: cn,
                        request_ids: list.filter(r => !r.manual).map(r => Number(r.id)),
                        quote_ids: list.filter(r => r.manual).map(r => Number(r.quote_id)),
                    });
                    table.updateData([{ container_number: j.container_number, quotes: j.quotes, requests: j.requests }]);
                    reformatContainer(j.container_number);
                    qfManual = (j.quotes || []).filter(q => q.manual);
                    renderRequestRows(j.requests);
                    if ((j.skipped || []).length) alert('Not cleared:\n' + j.skipped.join('\n'));
                } catch (err) { alert(err.message); }
            }
            qfModalEl.addEventListener('click', function (e) {
                const one = e.target.closest('.qf-clear');
                if (one && !one.disabled) { qfClear((qfAllReqs || []).filter(r => String(r.id) === one.dataset.id)); return; }
                const bulk = e.target.closest('#qfClearSel');
                if (bulk && !bulk.disabled) qfClear(qfClearable());
            });
            // Approve one forwarder's quote from the QR Form. Removing it or moving it needs a reason.
            qfModalEl.addEventListener('change', async function (e) {
                const cb = e.target.closest('.qf-approve');
                if (!cb) return;
                const clearing = cb.dataset.approved === '1';
                if (clearing && cb.checked) return;
                if (!clearing && !cb.checked) return;
                const who = cb.dataset.forwarder || 'this forwarder';
                const total = cb.dataset.total === '' ? '' : ' ($' + Number(cb.dataset.total).toLocaleString(undefined, { minimumFractionDigits: 2 }) + ')';
                let reason = '';
                if (clearing) {
                    reason = await askApprovalReason('Remove the approval of ' + who + total + '?');
                    if (reason === null) { cb.checked = true; return; }
                } else if (cb.dataset.changing === '1') {
                    const cur = (qfAllReqs || []).find(r => r.approved_at);
                    reason = await askApprovalReason('Move the approval from ' + ((cur && cur.forwarder) || 'the current quote') + ' to ' + who + total + '?');
                    if (reason === null) { cb.checked = false; return; }
                } else if (!confirm('Approve the quote from ' + who + total + '?\n\nYou can change this later, but a reason will be required.')) {
                    cb.checked = false;
                    return;
                }
                cb.disabled = true;
                try {
                    const json = await postApproval({ quote_id: Number(cb.dataset.quote), clear: clearing, reason: reason });
                    table.updateData([{ container_number: json.container_number, quotes: json.quotes, requests: json.requests }]);
                    reformatContainer(json.container_number);
                    approvedToBottom();
                    qfManual = (json.quotes || []).filter(q => q.manual);
                    renderRequestRows(json.requests);
                } catch (err) {
                    cb.checked = clearing;
                    cb.disabled = false;
                    alert(err.message);
                }
            });
            qfModalEl.addEventListener('click', async function (e) {
                const ack = e.target.closest('.qf-ack');
                if (ack) {
                    ack.disabled = true;
                    try {
                        const j = await api(urls.ack, 'POST', { request_id: Number(ack.dataset.id) });
                        table.updateData([{ container_number: document.getElementById('qfContainer').textContent, requests: j.requests }]);
                        renderRequestRows(j.requests);
                    } catch (err) {
                        ack.disabled = false;
                        alert(err.message);
                    }
                    return;
                }
                const b = e.target.closest('.qf-copy');
                if (!b) return;
                const url = b.dataset.url;
                (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject()).then(
                    () => { b.innerHTML = '<i class="fas fa-check"></i>'; setTimeout(() => b.innerHTML = '<i class="fas fa-link"></i>', 1500); },
                    () => window.prompt('Copy this link:', url));
            });

            // Forwarder (list from the Suppliers page data, with checkboxes)
            const fwModalEl = document.getElementById('forwarderModal');
            const fwErr = document.getElementById('fwError');
            const fwList = document.getElementById('fwList');
            const fwSelected = new Set();
            let fwRows = [];
            let fwEditId = null;

            function fwUpdateCount() {
                document.getElementById('fwSelectedCount').textContent = fwSelected.size + ' selected';
                const shown = fwList.querySelectorAll('.fw-cb:not(:disabled)');
                const checked = fwList.querySelectorAll('.fw-cb:checked');
                document.getElementById('fwAll').checked = shown.length > 0 && checked.length === shown.length;
            }
            function fwRender() {
                const q = document.getElementById('fwSearch').value.toLowerCase().trim();
                const showRef = document.getElementById('fwTypeFilter').value === 'Forwarders';
                document.querySelectorAll('.fw-ref-col').forEach(function (el) { el.classList.toggle('d-none', !showRef); });
                const rows = fwRows.filter(r => !q || (r.name + ' ' + (r.reference || '') + ' ' + (r.company || '') + ' ' + (r.email || '')).toLowerCase().indexOf(q) !== -1);
                if (!rows.length) {
                    fwList.innerHTML = '<div class="list-group-item text-muted">' + (fwRows.length ? 'Nothing matches your search.' : 'No entries of this type yet.') + '</div>';
                } else {
                    fwList.innerHTML = rows.map(function (r) {
                        if (r.id === fwEditId) {
                            return '<div class="list-group-item bg-light" data-fw-edit="' + r.id + '"><div class="row g-2">' +
                                '<div class="col-md-3"><input type="text" class="form-control form-control-sm fw-ed-name" placeholder="Name *" maxlength="100" value="' + esc(r.name) + '"></div>' +
                                (showRef ? '<div class="col-md-2"><input type="text" class="form-control form-control-sm fw-ed-reference" placeholder="Reference" maxlength="100" value="' + esc(r.reference || '') + '"></div>' : '') +
                                '<div class="col-md-2"><input type="text" class="form-control form-control-sm fw-ed-company" placeholder="Company" maxlength="100" value="' + esc(r.company || '') + '"></div>' +
                                '<div class="col-md-3"><input type="text" class="form-control form-control-sm fw-ed-email" placeholder="Email" maxlength="255" value="' + esc(r.email || '') + '"></div>' +
                                '<div class="col-md-2 d-flex gap-1"><button type="button" class="btn btn-sm btn-success flex-fill fw-ed-save">Save</button>' +
                                '<button type="button" class="btn btn-sm btn-light fw-ed-cancel">Cancel</button></div></div></div>';
                        }
                        const dis = r.has_email ? '' : ' disabled';
                        return '<label class="list-group-item d-flex align-items-center gap-2' + (r.has_email ? '' : ' text-muted') + '">' +
                            '<input class="form-check-input fw-cb m-0" type="checkbox" value="' + r.id + '"' + dis + (fwSelected.has(r.id) ? ' checked' : '') + '>' +
                            '<span class="flex-grow-1"><b>' + esc(r.name) + '</b>' +
                            (showRef && r.reference ? ' <span class="badge bg-light text-dark border">' + esc(r.reference) + '</span>' : '') +
                            (r.company ? ' <span class="small text-muted">· ' + esc(r.company) + '</span>' : '') +
                            '<div class="small ' + (r.has_email ? 'text-muted' : 'text-danger') + '">' +
                            (r.has_email ? esc(r.email) : 'No email saved — click the pencil to add one') + '</div></span>' +
                            '<button type="button" class="btn btn-sm btn-link p-0 fw-edit" data-id="' + r.id + '" title="Edit name / company / email"><i class="fas fa-pen"></i></button></label>';
                    }).join('');
                }
                fwUpdateCount();
            }
            function fwApply(j) {
                fwRows = j.forwarders || [];
                fwSelected.clear();
                (j.selected || []).forEach(id => fwSelected.add(Number(id)));
                updateForwarderBadge((j.selected_list || []).length);
                fwRender();
            }
            function updateForwarderBadge(n) {
                const b = document.getElementById('qc-forwarder-count');
                if (b) b.textContent = String(n);
            }
            async function fwLoad() {
                fwEditId = null;
                showMsg(fwErr, '');
                fwList.innerHTML = '<div class="list-group-item text-muted">Loading…</div>';
                try {
                    fwApply(await api(urls.forwarders + '?type=' + encodeURIComponent(document.getElementById('fwTypeFilter').value)));
                } catch (err) { showMsg(fwErr, err.message); }
            }
            document.getElementById('qc-forwarder-btn')?.addEventListener('click', function () {
                document.getElementById('fwSearch').value = '';
                document.getElementById('fwAddBox').classList.add('d-none');
                bootstrap.Modal.getOrCreateInstance(fwModalEl).show();
                fwLoad();
            });
            document.getElementById('fwTypeFilter').addEventListener('change', fwLoad);
            document.getElementById('fwSearch').addEventListener('input', fwRender);
            // Edit a forwarder's name / company / email (updates the same row used on the Suppliers page)
            fwList.addEventListener('click', async function (e) {
                const ed = e.target.closest('.fw-edit');
                if (ed) {
                    e.preventDefault();
                    fwEditId = Number(ed.dataset.id);
                    showMsg(fwErr, '');
                    fwRender();
                    fwList.querySelector('.fw-ed-name')?.focus();
                    return;
                }
                if (e.target.closest('.fw-ed-cancel')) {
                    fwEditId = null;
                    fwRender();
                    return;
                }
                const sv = e.target.closest('.fw-ed-save');
                if (!sv) return;
                const box = sv.closest('[data-fw-edit]');
                const name = box.querySelector('.fw-ed-name').value.trim();
                if (!name) { showMsg(fwErr, 'Enter a name.'); return; }
                sv.disabled = true;
                showMsg(fwErr, '');
                try {
                    // keep the current ticks, then update the party
                    await api(urls.forwarderSelection, 'POST', { ids: [...fwSelected] });
                    const j = await api(urls.forwarderUpdate, 'POST', {
                        id: Number(box.dataset.fwEdit),
                        name: name,
                        reference: box.querySelector('.fw-ed-reference') ? box.querySelector('.fw-ed-reference').value.trim() : undefined,
                        company: box.querySelector('.fw-ed-company').value.trim(),
                        email: box.querySelector('.fw-ed-email').value.trim(),
                    });
                    fwEditId = null;
                    fwApply(j);
                    if (j.type === 'Forwarders') setForwarderOptions(j.forwarders);
                    table.setData();
                } catch (err) { showMsg(fwErr, err.message); sv.disabled = false; }
            });
            fwList.addEventListener('change', function (e) {
                const cb = e.target.closest('.fw-cb');
                if (!cb) return;
                const id = Number(cb.value);
                if (cb.checked) fwSelected.add(id); else fwSelected.delete(id);
                fwUpdateCount();
            });
            document.getElementById('fwAll').addEventListener('change', function () {
                fwList.querySelectorAll('.fw-cb:not(:disabled)').forEach(cb => {
                    cb.checked = this.checked;
                    const id = Number(cb.value);
                    if (cb.checked) fwSelected.add(id); else fwSelected.delete(id);
                });
                fwUpdateCount();
            });
            document.getElementById('fwAddToggle').addEventListener('click', function () {
                document.getElementById('fwAddBox').classList.toggle('d-none');
                document.getElementById('fwNewName').focus();
            });
            document.getElementById('fwNewCancel').addEventListener('click', function () {
                document.getElementById('fwAddBox').classList.add('d-none');
            });
            document.getElementById('fwNewSave').addEventListener('click', async function () {
                showMsg(fwErr, '');
                const name = document.getElementById('fwNewName').value.trim();
                if (!name) { showMsg(fwErr, 'Enter a name.'); return; }
                try {
                    // keep the current ticks, then add the new party (which comes back ticked)
                    await api(urls.forwarderSelection, 'POST', { ids: [...fwSelected] });
                    fwApply(await api(urls.forwarders, 'POST', {
                        name: name,
                        reference: document.getElementById('fwTypeFilter').value === 'Forwarders' ? document.getElementById('fwNewReference').value.trim() : '',
                        company: document.getElementById('fwNewCompany').value.trim(),
                        email: document.getElementById('fwNewEmail').value.trim(),
                        type: document.getElementById('fwTypeFilter').value,
                    }));
                    ['fwNewName', 'fwNewReference', 'fwNewCompany', 'fwNewEmail'].forEach(id => { document.getElementById(id).value = ''; });
                    document.getElementById('fwAddBox').classList.add('d-none');
                } catch (err) { showMsg(fwErr, err.message); }
            });
            document.getElementById('fwSave').addEventListener('click', async function () {
                showMsg(fwErr, '');
                try {
                    const j = await api(urls.forwarderSelection, 'POST', { ids: [...fwSelected] });
                    updateForwarderBadge((j.selected_list || []).length);
                    bootstrap.Modal.getOrCreateInstance(fwModalEl).hide();
                } catch (err) { showMsg(fwErr, err.message); }
            });
            if (canEdit) {
                api(urls.forwarderSelected).then(j => updateForwarderBadge((j.selected_list || []).length)).catch(() => {});
            }

            // Send (to the forwarders chosen with the Forwarder button)
            const sendModalEl = document.getElementById('sendModal');
            const sendList = document.getElementById('sendList');
            const sendErr = document.getElementById('sendError');
            const sendResults = document.getElementById('sendResults');
            let sendRow = null;
            let sendRows = [];
            const sendSel = new Set();      // ids ticked for this send (kept across filter changes)
            let sendSavedSel = new Set();   // the globally saved selection (Forwarder button)

            function selectedForwarderIds() { return [...sendSel]; }
            function updateSendCount() {
                document.getElementById('sendSelectedCount').textContent = sendSel.size + ' selected';
                const shown = sendList.querySelectorAll('.send-cb:not(:disabled)');
                const checked = sendList.querySelectorAll('.send-cb:checked');
                document.getElementById('sendAll').checked = shown.length > 0 && checked.length === shown.length;
                sendPreviewRefresh();
            }
            // Email preview (what each ticked forwarder will receive)
            const pvWrap = document.getElementById('sendPreviewWrap');
            const pvWho = document.getElementById('sendPreviewWho');
            const sendNames = {};
            let pvTimer = null;
            let pvSeq = 0;
            function sendPreviewRefresh() {
                clearTimeout(pvTimer);
                pvTimer = setTimeout(sendPreviewLoad, 150);
            }
            async function sendPreviewLoad() {
                const ids = selectedForwarderIds();
                if (!sendRow || !ids.length) { pvWrap.classList.add('d-none'); return; }
                // keep the dropdown in sync with the ticked forwarders (names may come from any type filter)
                const prev = Number(pvWho.value);
                sendRows.forEach(r => { sendNames[r.id] = r.name; });
                const names = sendNames;
                pvWho.innerHTML = ids.map(id => '<option value="' + id + '">' + esc(names[id] || ('Forwarder #' + id)) + '</option>').join('');
                pvWho.value = ids.includes(prev) ? String(prev) : String(ids[0]);
                pvWho.classList.toggle('d-none', ids.length < 2);
                const seq = ++pvSeq;
                try {
                    const j = await api(urls.preview + '?container=' + encodeURIComponent(sendRow.container_number) + '&forwarder_id=' + encodeURIComponent(pvWho.value) + '&sender=' + encodeURIComponent(document.getElementById('sendFrom').value));
                    if (seq !== pvSeq) return;
                    document.getElementById('pvFrom').textContent = j.from;
                    document.getElementById('pvTo').innerHTML = j.to ? esc(j.to) : '<span class="text-danger">No email address saved for ' + esc(j.forwarder) + '</span>';
                    document.getElementById('pvSubject').textContent = j.subject;
                    document.getElementById('pvAttach').textContent = j.attachment;
                    document.getElementById('pvBody').innerHTML = j.html;
                    pvWrap.classList.remove('d-none');
                } catch (err) {
                    if (seq === pvSeq) pvWrap.classList.add('d-none');
                }
            }
            pvWho.addEventListener('change', function () { sendPreviewLoad(); });
            document.getElementById('sendFrom').addEventListener('change', function () {
                const draftFrom = document.getElementById('draftFrom');
                if (draftFrom) draftFrom.value = this.value;
                sendPreviewLoad();
            });
            function sendRender() {
                const q = document.getElementById('sendSearch').value.toLowerCase().trim();
                const rows = sendRows.filter(r => !q || (r.name + ' ' + (r.company || '') + ' ' + (r.email || '')).toLowerCase().indexOf(q) !== -1);
                const reqByEmail = {};
                ((sendRow && sendRow.requests) || []).forEach(r => { reqByEmail[String(r.email).toLowerCase()] = r; });
                if (!rows.length) {
                    sendList.innerHTML = '<div class="list-group-item text-muted">' + (sendRows.length ? 'Nothing matches your search.' : 'No entries of this type yet.') + '</div>';
                } else {
                    sendList.innerHTML = rows.map(function (r) {
                        const first = String(r.email || '').split(/[;,\s]+/)[0].toLowerCase();
                        const rq = reqByEmail[first];
                        let note = '';
                        if (rq && rq.submitted_at) note = ' <span class="badge bg-success ms-1">Quote received</span>';
                        else if (rq && rq.sent_at) note = ' <span class="badge bg-warning text-dark ms-1">Sent ' + esc(dayOf(rq.sent_at)) + '</span>';
                        const dis = r.has_email ? '' : ' disabled';
                        return '<label class="list-group-item d-flex align-items-center gap-2' + (r.has_email ? '' : ' text-muted') + '">' +
                            '<input class="form-check-input send-cb m-0" type="checkbox" value="' + r.id + '"' + dis + (sendSel.has(r.id) ? ' checked' : '') + '>' +
                            '<span class="flex-grow-1"><b>' + esc(r.name) + '</b>' +
                            (r.reference ? ' <span class="badge bg-light text-dark border">' + esc(r.reference) + '</span>' : '') +
                            (r.company ? ' <span class="small text-muted">· ' + esc(r.company) + '</span>' : '') + note +
                            '<div class="small ' + (r.has_email ? 'text-muted' : 'text-danger') + '">' +
                            (r.has_email ? esc(r.email) : 'No email saved — add it on the Suppliers page to send') + '</div></span></label>';
                    }).join('');
                }
                updateSendCount();
            }
            async function sendLoad(firstOpen) {
                sendList.innerHTML = '<div class="list-group-item text-muted">Loading…</div>';
                try {
                    const j = await api(urls.forwarders + '?type=' + encodeURIComponent(document.getElementById('sendTypeFilter').value));
                    sendRows = j.forwarders || [];
                    sendSavedSel = new Set((j.selected || []).map(Number));
                    if (firstOpen) {
                        sendSel.clear();
                        sendSavedSel.forEach(id => sendSel.add(id));
                    }
                    sendRender();
                } catch (err) { showMsg(sendErr, err.message); }
            }
            function openSendModal(row) {
                sendRow = row;
                document.getElementById('sendContainer').textContent = row.container_number;
                document.getElementById('sendNoQ').classList.toggle('d-none', !!row.has_details);
                showMsg(sendErr, '');
                sendResults.innerHTML = '';
                pvWrap.classList.add('d-none');
                document.getElementById('sendSearch').value = '';
                document.getElementById('sendAddBox').classList.add('d-none');
                bootstrap.Modal.getOrCreateInstance(sendModalEl).show();
                sendLoad(true);
            }
            sendList.addEventListener('change', function (e) {
                const cb = e.target.closest('.send-cb');
                if (!cb) return;
                const id = Number(cb.value);
                if (cb.checked) sendSel.add(id); else sendSel.delete(id);
                updateSendCount();
            });
            document.getElementById('sendTypeFilter').addEventListener('change', function () { sendLoad(false); });
            document.getElementById('sendSearch').addEventListener('input', sendRender);
            document.getElementById('sendAll').addEventListener('change', function () {
                sendList.querySelectorAll('.send-cb:not(:disabled)').forEach(cb => {
                    cb.checked = this.checked;
                    const id = Number(cb.value);
                    if (cb.checked) sendSel.add(id); else sendSel.delete(id);
                });
                updateSendCount();
            });
            document.getElementById('sendAddToggle').addEventListener('click', function () {
                document.getElementById('sendAddBox').classList.toggle('d-none');
                document.getElementById('sendNewName').focus();
            });
            document.getElementById('sendNewCancel').addEventListener('click', function () {
                document.getElementById('sendAddBox').classList.add('d-none');
            });
            document.getElementById('sendNewSave').addEventListener('click', async function () {
                showMsg(sendErr, '');
                const name = document.getElementById('sendNewName').value.trim();
                if (!name) { showMsg(sendErr, 'Enter a name.'); return; }
                try {
                    const j = await api(urls.forwarders, 'POST', {
                        name: name,
                        company: document.getElementById('sendNewCompany').value.trim(),
                        email: document.getElementById('sendNewEmail').value.trim(),
                        type: document.getElementById('sendTypeFilter').value,
                    });
                    // the new party comes back as part of the saved selection: tick it here too
                    (j.selected || []).map(Number).forEach(id => { if (!sendSavedSel.has(id)) sendSel.add(id); });
                    sendSavedSel = new Set((j.selected || []).map(Number));
                    sendRows = j.forwarders || [];
                    updateForwarderBadge((j.selected_list || []).length);
                    ['sendNewName', 'sendNewCompany', 'sendNewEmail'].forEach(id => { document.getElementById(id).value = ''; });
                    document.getElementById('sendAddBox').classList.add('d-none');
                    sendRender();
                } catch (err) { showMsg(sendErr, err.message); }
            });            document.getElementById('sendBtn').addEventListener('click', async function () {
                const btn = this;
                const ids = selectedForwarderIds();
                showMsg(sendErr, '');
                sendResults.innerHTML = '';
                if (!ids.length) { showMsg(sendErr, 'Select at least one forwarder.'); return; }
                const fromLabel = (document.getElementById('sendFrom').selectedOptions[0] || {}).textContent || '';
                if (!confirm('Send a separate email' + (fromLabel ? ' from ' + fromLabel.trim() : '') + ' to ' + ids.length + ' forwarder' + (ids.length === 1 ? '' : 's') + '?')) return;
                btn.disabled = true;
                try {
                    const j = await api(urls.send, 'POST', { container_number: sendRow.container_number, forwarder_ids: ids, sender: document.getElementById('sendFrom').value });
                    sendResults.innerHTML = j.results.map(r =>
                        '<div class="small ' + (r.ok ? 'text-success' : 'text-danger') + '">' +
                        (r.ok ? '<i class="fas fa-check-circle me-1"></i>Sent to ' : '<i class="fas fa-times-circle me-1"></i>') +
                        esc(r.forwarder) + (r.email ? ' (' + esc(r.email) + ')' : '') + (r.ok ? '' : ' — ' + esc(r.message || 'failed')) + '</div>').join('');
                    sendRow.requests = j.requests;
                    table.updateData([{ container_number: sendRow.container_number, requests: j.requests }]);
                    sendRender();
                } catch (err) {
                    showMsg(sendErr, err.message);
                } finally {
                    btn.disabled = false;
                }
            });
            // Draft (column before Send): the email as it will go out, for the forwarders chosen with the Forwarder button
            const draftModalEl = document.getElementById('draftModal');
            const draftErr = document.getElementById('draftError');
            const draftWho = document.getElementById('draftWho');
            let draftRow = null;
            let draftSeq = 0;
            async function draftLoad() {
                const seq = ++draftSeq;
                showMsg(draftErr, '');
                try {
                    const j = await api(urls.preview + '?container=' + encodeURIComponent(draftRow.container_number) +
                        (draftWho.value ? '&forwarder_id=' + encodeURIComponent(draftWho.value) : '') +
                        '&sender=' + encodeURIComponent(document.getElementById('draftFrom').value));
                    if (seq !== draftSeq) return;
                    document.getElementById('dfTo').innerHTML = j.to ? esc(j.to) : '<span class="text-muted">— (choose forwarders with the Forwarder button)</span>';
                    document.getElementById('dfSubject').textContent = j.subject;
                    document.getElementById('dfAttach').textContent = j.attachment;
                    document.getElementById('dfBody').innerHTML = j.html;
                    document.getElementById('draftNoQ').classList.toggle('d-none', !!j.has_details);
                } catch (err) { showMsg(draftErr, err.message); }
            }
            async function openDraftModal(row) {
                draftRow = row;
                document.getElementById('draftContainer').textContent = row.container_number;
                draftWho.innerHTML = '';
                draftWho.classList.add('d-none');
                document.getElementById('draftHint').textContent = '';
                bootstrap.Modal.getOrCreateInstance(draftModalEl).show();
                try {
                    const sel = (await api(urls.forwarderSelected)).selected_list || [];
                    draftWho.innerHTML = sel.map(r => '<option value="' + r.id + '">' + esc(r.name) + '</option>').join('');
                    draftWho.classList.toggle('d-none', sel.length < 2);
                    document.getElementById('draftHint').textContent = sel.length
                        ? 'Draft for ' + sel.length + ' selected forwarder' + (sel.length === 1 ? '' : 's') + (sel.length > 1 ? ' — pick one to preview:' : '')
                        : 'No forwarder selected yet — showing a sample with a generic name.';
                } catch (err) { /* fall back to the generic draft */ }
                draftLoad();
            }
            draftWho.addEventListener('change', draftLoad);
            document.getElementById('draftFrom').addEventListener('change', function () {
                const sendFrom = document.getElementById('sendFrom');
                if (sendFrom) sendFrom.value = this.value;
                draftLoad();
            });
            document.getElementById('draftToSend').addEventListener('click', function () {
                const row = draftRow;
                const sendFrom = document.getElementById('sendFrom');
                if (sendFrom) sendFrom.value = document.getElementById('draftFrom').value;
                draftModalEl.addEventListener('hidden.bs.modal', function () { openSendModal(row); }, { once: true });
                bootstrap.Modal.getOrCreateInstance(draftModalEl).hide();
            });

            // Text (editable predefined email text)
            const textModalEl = document.getElementById('textModal');
            const textErr = document.getElementById('textError');
            function fillText(j) {
                document.getElementById('textSubject').value = j.subject || '';
                document.getElementById('textBody').value = j.body || '';
                if (j.placeholders) {
                    document.getElementById('textPlaceholders').innerHTML = j.placeholders.map(p => '<code>{' + p + '}</code>').join(' ');
                }
            }
            document.getElementById('qc-text-btn')?.addEventListener('click', async function () {
                showMsg(textErr, '');
                bootstrap.Modal.getOrCreateInstance(textModalEl).show();
                try { fillText(await api(urls.text)); } catch (err) { showMsg(textErr, err.message); }
            });
            document.getElementById('textSave').addEventListener('click', async function () {
                showMsg(textErr, '');
                try {
                    await api(urls.text, 'POST', {
                        subject: document.getElementById('textSubject').value,
                        body: document.getElementById('textBody').value,
                    });
                    bootstrap.Modal.getOrCreateInstance(textModalEl).hide();
                } catch (err) { showMsg(textErr, err.message); }
            });
            document.getElementById('textReset').addEventListener('click', async function () {
                if (!confirm('Replace the text with the default message?')) return;
                showMsg(textErr, '');
                try { fillText(await api(urls.text, 'POST', { reset: true })); } catch (err) { showMsg(textErr, err.message); }
            });
            // Forwarder history modal
            const fhModalEl = document.getElementById('fhModal');
            const fhErr = document.getElementById('fhError');
            const fhList = document.getElementById('fhList');
            const fhForm = document.getElementById('fhForm');
            let fhCur = null;     // { id, name }
            let fhTypes = [];
            function fhRenderTypes(selected) {
                const sel = document.getElementById('fhType');
                if (!sel) return;
                sel.innerHTML = '<option value="">Select type…</option>' +
                    fhTypes.map(t => '<option value="' + esc(t) + '">' + esc(t) + '</option>').join('') +
                    '<option value="__new__">+ Add new type…</option>';
                sel.value = selected && fhTypes.includes(selected) ? selected : '';
                document.getElementById('fhNewTypeWrap').classList.toggle('d-none', sel.value !== '__new__');
            }
            function fhApply(j) {
                fhCur = { id: j.forwarder_id || null, name: j.forwarder };
                fhTypes = j.types || [];
                document.getElementById('fhName').textContent = j.forwarder;
                const entries = j.entries || [];
                document.getElementById('fhTotal').textContent = entries.length + ' issue' + (entries.length === 1 ? '' : 's');
                document.getElementById('fhTotal').className = 'badge ' + (entries.length ? 'bg-danger' : 'bg-success');
                const byType = {};
                entries.forEach(e => { byType[e.issue_type] = (byType[e.issue_type] || 0) + 1; });
                document.getElementById('fhChips').innerHTML = Object.keys(byType).sort((a, b) => byType[b] - byType[a])
                    .map(t => '<span class="badge bg-light text-dark border">' + esc(t) + ' × ' + byType[t] + '</span>').join('');
                fhList.innerHTML = entries.length ? entries.map(function (e) {
                    return '<div class="list-group-item"><div class="d-flex align-items-start gap-2">' +
                        '<div class="flex-grow-1" style="min-width:0">' +
                            '<div><span class="badge bg-warning text-dark">' + esc(e.issue_type) + '</span>' +
                            (e.container_number ? ' <span class="small text-muted">Container ' + esc(e.container_number) + '</span>' : '') + '</div>' +
                            (e.note ? '<div class="mt-1" style="white-space:pre-wrap;word-break:break-word;">' + esc(e.note) + '</div>' : '') +
                            '<div class="small text-muted mt-1">' + esc(e.created_at || '') + (e.created_by ? ' · ' + esc(e.created_by) : '') + '</div>' +
                        '</div>' +
                        (canEdit ? '<button type="button" class="btn btn-sm btn-link text-danger p-0 fh-del" data-id="' + e.id + '" title="Delete this entry"><i class="fas fa-trash-alt"></i></button>' : '') +
                        '</div></div>';
                }).join('') : '<div class="list-group-item text-muted">No issues logged for this forwarder.</div>';
                if (j.counts) { qfHist = j.counts; qfRerender(); }
                fhRenderTypes('');
            }
            async function fhOpen(fid, name, openForm) {
                showMsg(fhErr, '');
                fhList.innerHTML = '<div class="list-group-item text-muted">Loading…</div>';
                document.getElementById('fhName').textContent = name;
                if (fhForm) fhForm.classList.add('d-none');
                bootstrap.Modal.getOrCreateInstance(fhModalEl).show();
                try {
                    fhApply(await api(urls.history + '?forwarder_id=' + encodeURIComponent(fid || '') + '&name=' + encodeURIComponent(name || '')));
                    if (openForm && fhForm) {
                        document.getElementById('fhContainer').value = document.getElementById('qfContainer').textContent;
                        document.getElementById('fhNote').value = '';
                        document.getElementById('fhNewType').value = '';
                        fhRenderTypes('');
                        fhForm.classList.remove('d-none');
                    }
                } catch (err) { showMsg(fhErr, err.message); fhList.innerHTML = ''; }
            }
            qfModalEl.addEventListener('click', function (e) {
                const b = e.target.closest('.qf-hist-open, .qf-hist-add');
                if (!b) return;
                fhOpen(b.dataset.fid, b.dataset.name, b.classList.contains('qf-hist-add'));
            });
            document.getElementById('fhAddToggle')?.addEventListener('click', function () {
                document.getElementById('fhContainer').value = document.getElementById('qfContainer').textContent;
                fhForm.classList.toggle('d-none');
            });
            document.getElementById('fhCancel')?.addEventListener('click', function () { fhForm.classList.add('d-none'); });
            document.getElementById('fhType')?.addEventListener('change', function () {
                document.getElementById('fhNewTypeWrap').classList.toggle('d-none', this.value !== '__new__');
                if (this.value === '__new__') document.getElementById('fhNewType').focus();
            });
            document.getElementById('fhSave')?.addEventListener('click', async function () {
                showMsg(fhErr, '');
                let type = document.getElementById('fhType').value;
                if (type === '__new__') type = document.getElementById('fhNewType').value.trim();
                if (!type) { showMsg(fhErr, 'Select the type of issue, or add a new type.'); return; }
                const btn = this;
                btn.disabled = true;
                try {
                    fhApply(await api(urls.historySave, 'POST', {
                        forwarder_id: fhCur.id,
                        name: fhCur.name,
                        container_number: document.getElementById('fhContainer').value.trim(),
                        issue_type: type,
                        note: document.getElementById('fhNote').value.trim(),
                    }));
                    fhForm.classList.add('d-none');
                } catch (err) { showMsg(fhErr, err.message); }
                finally { btn.disabled = false; }
            });
            fhList.addEventListener('click', async function (e) {
                const del = e.target.closest('.fh-del');
                if (!del) return;
                if (!confirm('Delete this history entry?')) return;
                showMsg(fhErr, '');
                try { fhApply(await api(urls.historyDelete, 'POST', { id: Number(del.dataset.id) })); }
                catch (err) { showMsg(fhErr, err.message); }
            });
            // Show draft: edit the email for the ticked forwarder(s) of this container and send it only to them
            const sdModalEl = document.getElementById('sdModal');
            const sdErr = document.getElementById('sdError');
            const sdWho = document.getElementById('sdWho');
            let sdItems = [];     // { request_id, forwarder, to, subject, body }
            let sdCur = 0;
            let sdContainer = '';
            function sdSaveCurrent() {
                const it = sdItems[sdCur];
                if (!it) return;
                it.subject = document.getElementById('sdSubject').value;
                it.body = document.getElementById('sdBody').value;
            }
            function sdShow(i) {
                sdCur = i;
                const it = sdItems[i];
                if (!it) return;
                document.getElementById('sdTo').innerHTML = it.to ? esc(it.to) : '<span class="text-danger">No email address saved for ' + esc(it.forwarder) + '</span>';
                document.getElementById('sdSubject').value = it.subject;
                document.getElementById('sdBody').value = it.body;
                document.getElementById('sdDraft').value = String(it.draft_id || 0);
                const wrap = document.getElementById('sdResubWrap');
                const tog = document.getElementById('sdResub');
                // Resubmission can be switched on for any forwarder who already quoted (also an approved quote: the revision is stored separately).
                wrap.classList.toggle('d-none', !it.has_quote);
                tog.checked = !!it.allow_resubmission;
                document.getElementById('sdAttach').textContent = it.has_quote
                    ? (it.allow_resubmission
                        ? 'This forwarder has already submitted a quote — it is shown in the email. Resubmission is on: the form link and the form PDF are sent so they can submit one revised quote.'
                        : 'This forwarder has already submitted a quote — it is shown in the email. No form link and no blank form PDF are sent, so they cannot submit a new quote.')
                    : 'Attachment: Quotation-Form-' + (sdContainer.replace(/[^A-Za-z0-9_-]+/g, '-') || 'container') + '.pdf (sent with this email)';
            }
            // Allow resubmission: adds / removes the form-link paragraph in this email; stays off unless ticked.
            document.getElementById('sdResub').addEventListener('change', function () {
                sdSaveCurrent();
                const it = sdItems[sdCur];
                if (!it) return;
                it.allow_resubmission = this.checked;
                const unedited = it.body === it.orig_body && it.subject === it.orig_subject;
                const text = it.resubmit_text || '';
                if (text) {
                    if (this.checked && !it.body.includes(text)) {
                        it.body = it.body.replace(/\s+$/, '') + '\n\n' + text;
                    } else if (!this.checked && it.body.includes(text)) {
                        it.body = it.body.replace('\n\n' + text, '').replace(text, '');
                    }
                }
                if (unedited) it.orig_body = it.body;
                sdShow(sdCur);
            });
            // Draft picker: load another saved draft (or the Default) into the email of the forwarder shown.
            let sdDrafts = [];
            function sdFillDrafts() {
                document.getElementById('sdDraft').innerHTML = sdDrafts.map(d =>
                    '<option value="' + d.id + '">' + esc(d.name || d.subject) + '</option>').join('');
            }
            document.getElementById('sdDraft').addEventListener('change', async function () {
                sdSaveCurrent();
                const it = sdItems[sdCur];
                if (!it) return;
                const sel = this;
                const edited = it.body !== it.orig_body || it.subject !== it.orig_subject;
                if (edited && !confirm('Replace your edits to this email with the selected draft?')) { sel.value = String(it.draft_id || 0); return; }
                showMsg(sdErr, '');
                sel.disabled = true;
                try {
                    const j = await api(urls.requestDraft + '?container=' + encodeURIComponent(sdContainer) + '&request_id=' + encodeURIComponent(it.request_id) +
                        '&sender=' + encodeURIComponent(document.getElementById('sdFrom').value) + '&draft_id=' + encodeURIComponent(sel.value) +
                        '&allow_resubmission=' + (it.allow_resubmission ? 1 : 0));
                    it.subject = j.subject; it.body = j.body; it.draft_id = j.draft_id;
                    it.orig_subject = j.subject; it.orig_body = j.body;
                } catch (err) { showMsg(sdErr, err.message); sel.value = String(it.draft_id || 0); }
                finally { sel.disabled = false; }
                sdShow(sdCur);
            });
            function sdLabel() {
                document.getElementById('sdCount').textContent = sdItems.length + ' forwarder' + (sdItems.length === 1 ? '' : 's') + ' selected';
                document.getElementById('sdSendLabel').textContent = 'Send to ' + (sdItems.length === 1 ? sdItems[0].forwarder : sdItems.length + ' selected');
                sdWho.classList.toggle('d-none', sdItems.length < 2);
            }
            document.getElementById('qfShowDraft')?.addEventListener('click', async function () {
                const ids = [...qfModalEl.querySelectorAll('#qfRequests .qf-sel:checked:not(:disabled)')].map(b => b.dataset.key);
                if (!ids.length) return;
                sdContainer = document.getElementById('qfContainer').textContent;
                document.getElementById('sdContainer').textContent = sdContainer;
                document.getElementById('sdResults').innerHTML = '';
                showMsg(sdErr, '');
                sdItems = [];
                sdWho.innerHTML = '';
                document.getElementById('sdSubject').value = '';
                document.getElementById('sdBody').value = 'Loading…';
                bootstrap.Modal.getOrCreateInstance(sdModalEl).show();
                try {
                    const from = document.getElementById('sdFrom').value;
                    sdDrafts = (await api(urls.drafts)).drafts || [];
                    sdFillDrafts();
                    for (const id of ids) {
                        const j = await api(urls.requestDraft + '?container=' + encodeURIComponent(sdContainer) + '&request_id=' + encodeURIComponent(id) + '&sender=' + encodeURIComponent(from));
                        sdItems.push({ request_id: j.request_id, forwarder: j.forwarder, to: j.to, subject: j.subject, body: j.body, has_quote: !!j.has_quote, allow_resubmission: !!j.allow_resubmission, resubmit_text: j.resubmit_text || '', draft_id: j.draft_id || 0, orig_subject: j.subject, orig_body: j.body });
                    }
                    sdWho.innerHTML = sdItems.map((it, i) => '<option value="' + i + '">' + esc(it.forwarder) + '</option>').join('');
                    sdLabel();
                    sdShow(0);
                } catch (err) { showMsg(sdErr, err.message); document.getElementById('sdBody').value = ''; }
            });
            sdWho.addEventListener('change', function () { sdSaveCurrent(); sdShow(Number(sdWho.value)); });
            document.getElementById('sdSend').addEventListener('click', async function () {
                sdSaveCurrent();
                showMsg(sdErr, '');
                if (!sdItems.length) return;
                const bad = sdItems.find(it => !String(it.subject).trim() || !String(it.body).trim());
                if (bad) { showMsg(sdErr, 'Subject and email cannot be empty (' + bad.forwarder + ').'); return; }
                const noMail = sdItems.find(it => !it.to);
                if (noMail) { showMsg(sdErr, 'No email address saved for ' + noMail.forwarder + '. Add it with the pencil next to the name, then try again.'); return; }
                const fromSel = document.getElementById('sdFrom');
                const fromLabel = fromSel.options[fromSel.selectedIndex]?.text || '';
                if (!confirm('Send this email' + (fromLabel ? ' from ' + fromLabel.trim() : '') + ' to ONLY: ' + sdItems.map(i => i.forwarder).join(', ') + '?')) return;
                const btn = this;
                btn.disabled = true;
                try {
                    const j = await api(urls.sendDraft, 'POST', {
                        container_number: sdContainer,
                        sender: fromSel.value,
                        mails: sdItems.map(it => ({ request_id: it.request_id, subject: it.subject, body: it.body, allow_resubmission: !!it.allow_resubmission })),
                    });
                    document.getElementById('sdResults').innerHTML = (j.results || []).map(r =>
                        '<div class="small ' + (r.ok ? 'text-success' : 'text-danger') + '"><i class="fas ' + (r.ok ? 'fa-check' : 'fa-triangle-exclamation') + ' me-1"></i>' +
                        esc(r.forwarder) + (r.email ? ' (' + esc(r.email) + ')' : '') + (r.ok ? ' — sent' : ' — ' + esc(r.message || 'failed')) + '</div>').join('');
                    if (j.requests) {
                        qfLastReqs = j.requests;
                        table.updateData([{ container_number: sdContainer, requests: j.requests }]);
                        qfRerender();
                    }
                } catch (err) { showMsg(sdErr, err.message); }
                finally { btn.disabled = false; }
            });
            // Draft emails (saved subject + message pairs; the ticked one is sent)
            const dmModalEl = document.getElementById('draftsModal');
            const dmErr = document.getElementById('dmError');
            const dmList = document.getElementById('dmList');
            const dmForm = document.getElementById('dmForm');
            let dmRows = [];
            function dmRender() {
                dmList.innerHTML = dmRows.map(function (d) {
                    return '<div class="list-group-item' + (d.active ? ' border-success' : '') + '" data-id="' + d.id + '">' +
                        '<div class="d-flex align-items-start gap-2">' +
                        '<input class="form-check-input dm-cb mt-1" type="checkbox" data-id="' + d.id + '"' + (d.active ? ' checked' : '') + ' title="Use this draft for sending">' +
                        '<div class="flex-grow-1" style="min-width:0">' +
                            '<div class="fw-semibold">' + esc(d.subject) + (d.builtin ? ' <span class="badge bg-secondary">Default</span>' : '') + (d.active ? ' <span class="badge bg-success">In use</span>' : '') + '</div>' +
                            '<div class="small text-muted" style="white-space:pre-wrap;max-height:4.5em;overflow:hidden;">' + esc(d.body) + '</div>' +
                        '</div>' +
                        (d.builtin
                            ? '<span class="small text-muted text-nowrap" title="Edit the default wording with the Text button">via Text button</span>'
                            : '<button type="button" class="btn btn-sm btn-link p-0 dm-edit" data-id="' + d.id + '" title="Edit"><i class="fas fa-pen"></i></button>' +
                              '<button type="button" class="btn btn-sm btn-link text-danger p-0 dm-del" data-id="' + d.id + '" title="Delete"><i class="fas fa-trash-alt"></i></button>') +
                        '</div></div>';
                }).join('');
            }
            function dmApply(j) {
                dmRows = j.drafts || [];
                if (j.placeholders) document.getElementById('dmPlaceholders').innerHTML = j.placeholders.map(p => '<code>{' + p + '}</code>').join(' ');
                dmRender();
            }
            function dmOpenForm(d) {
                document.getElementById('dmId').value = d ? d.id : '';
                document.getElementById('dmSubject').value = d ? d.subject : '';
                document.getElementById('dmBody').value = d ? d.body : '';
                dmForm.classList.remove('d-none');
                document.getElementById('dmSubject').focus();
            }
            async function dmOpen() {
                showMsg(dmErr, '');
                dmForm.classList.add('d-none');
                dmList.innerHTML = '<div class="list-group-item text-muted">Loading…</div>';
                bootstrap.Modal.getOrCreateInstance(dmModalEl).show();
                try { dmApply(await api(urls.drafts)); } catch (err) { showMsg(dmErr, err.message); dmList.innerHTML = ''; }
            }
            document.getElementById('qc-drafts-btn')?.addEventListener('click', dmOpen);
            document.addEventListener('click', function (e) { if (e.target.closest('.qc-open-drafts')) dmOpen(); });
            document.getElementById('dmAddToggle').addEventListener('click', function () { dmOpenForm(null); });
            document.getElementById('dmCancel').addEventListener('click', function () { dmForm.classList.add('d-none'); });
            document.getElementById('dmSave').addEventListener('click', async function () {
                showMsg(dmErr, '');
                const subject = document.getElementById('dmSubject').value.trim();
                const body = document.getElementById('dmBody').value;
                if (!subject || !body.trim()) { showMsg(dmErr, 'Enter the subject name and the email.'); return; }
                try {
                    dmApply(await api(urls.draftSave, 'POST', { id: document.getElementById('dmId').value || null, subject: subject, body: body }));
                    dmForm.classList.add('d-none');
                } catch (err) { showMsg(dmErr, err.message); }
            });
            dmList.addEventListener('change', async function (e) {
                const cb = e.target.closest('.dm-cb');
                if (!cb) return;
                showMsg(dmErr, '');
                // one draft is in use at a time; un-ticking it goes back to the default text
                const id = cb.checked ? Number(cb.dataset.id) : 0;
                try { dmApply(await api(urls.draftSelect, 'POST', { id: id })); }
                catch (err) { showMsg(dmErr, err.message); dmRender(); }
            });
            dmList.addEventListener('click', async function (e) {
                const ed = e.target.closest('.dm-edit');
                if (ed) { dmOpenForm(dmRows.find(d => d.id === Number(ed.dataset.id))); return; }
                const del = e.target.closest('.dm-del');
                if (!del) return;
                if (!confirm('Delete this draft email?')) return;
                showMsg(dmErr, '');
                try { dmApply(await api(urls.draftDelete, 'POST', { id: Number(del.dataset.id) })); }
                catch (err) { showMsg(dmErr, err.message); }
            });
            // ── Modal ─────────────────────────────────────────────────────
            const modalEl = document.getElementById('qcModal');
            const errEl = document.getElementById('qcError');
            const saveBtn = document.getElementById('qcSaveBtn');

            function openModal(row) {
                errEl.classList.add('d-none');
                document.getElementById('qcModalContainer').textContent = row.container_number;
                document.getElementById('qc_container_number').value = row.container_number;
                fields.forEach(function (f) {
                    const el = document.getElementById('qc_' + f);
                    if (!el) return;
                    let val = row[f] ?? '';
                    // Keep a previously saved port even if it is not one of the standard choices.
                    if (f === 'loading_port' && val && ![...el.options].some(o => o.value === val)) {
                        el.add(new Option(val, val));
                    }
                    // Autofill defaults for anything not saved yet.
                    if (String(val).trim() === '' && DEFAULTS[f]) val = DEFAULTS[f];
                    el.value = val;
                });
                // No address saved for this container yet: reuse the one saved earlier for this supplier.
                SUPPLIER_FIELDS.forEach(f => { autoValues[f] = null; });
                autofillFromSupplier();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
            ['input', 'change'].forEach(ev => document.getElementById('qc_supplier').addEventListener(ev, autofillFromSupplier));
            modalEl.addEventListener('shown.bs.modal', () => document.getElementById('qc_supplier').focus());

            document.getElementById('qcForm').addEventListener('submit', async function (e) {
                e.preventDefault();
                errEl.classList.add('d-none');
                saveBtn.disabled = true;
                const body = { container_number: document.getElementById('qc_container_number').value };
                fields.forEach(f => { body[f] = document.getElementById('qc_' + f).value; });
                try {
                    const res = await fetch(saveUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify(body),
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || !json.success) {
                        let msg = json.message || 'Could not save.';
                        if (json.errors) msg = Object.values(json.errors).flat().join(' ');
                        throw new Error(msg);
                    }
                    table.updateData([json.row]);
                    // Remember this supplier's address for next time.
                    if (json.row.supplier) {
                        const key = supKey(json.row.supplier);
                        SUPPLIER_FIELDS.forEach(function (f) {
                            if (json.row[f]) (supplierDefaults[key] = supplierDefaults[key] || {})[f] = json.row[f];
                        });
                    }
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                } catch (err) {
                    errEl.textContent = err.message || 'Could not save.';
                    errEl.classList.remove('d-none');
                } finally {
                    saveBtn.disabled = false;
                }
            });
        });
    </script>
@endsection