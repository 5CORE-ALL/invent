@extends('layouts.vertical', ['title' => 'Listing Manager', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --lc-blue: #2563eb;
            --lc-blue-dark: #1d4ed8;
            --lc-bg: #f4f6fb;
            --lc-border: #e4e9f2;
            --lc-text: #0f172a;
            --lc-muted: #64748b;
            --lc-danger: #dc2626;
            --lc-warn: #d97706;
            --lc-card: #ffffff;
            --lc-soft: #f8fafc;
            --lc-ink: #111827;
        }
        .content-page:has(.lm-page) .content { padding-top: 18px !important; padding-bottom: 6px !important; }
        .content-page:has(.lm-page) .footer { padding-top: 8px; padding-bottom: 8px; }
        .lm-page {
            background:
                radial-gradient(900px 280px at 0% -8%, rgba(37,99,235,.10), transparent 55%),
                radial-gradient(700px 240px at 100% 0%, rgba(16,185,129,.08), transparent 50%),
                var(--lc-bg);
            margin: 0 -12px;
            padding: 10px 12px 8px;
            min-height: calc(100vh - 132px);
            color: var(--lc-text);
        }
        .lm-card {
            background: var(--lc-card); border: 1px solid rgba(15,23,42,.06);
            border-radius: 14px; box-shadow: 0 8px 24px rgba(15, 23, 42, .05);
            overflow: hidden;
        }
        .lm-header {
            display: flex; flex-wrap: nowrap; align-items: center; gap: .14rem;
            margin: 0 0 .35rem; padding: 0; min-width: 0; overflow-x: auto;
        }
        .lm-header > div:has(> #lm-page-title.d-none) { display: none; }
        .lm-header h1 { margin: 0; font-size: .92rem; font-weight: 750; letter-spacing: -.02em; color: var(--lc-ink); line-height: 1.2; white-space: nowrap; flex-shrink: 0; }
        .lm-actions { display: flex; gap: .14rem; align-items: center; flex-wrap: nowrap; flex-shrink: 0; }
        .lm-header .btn-lc { padding: .12rem .3rem; font-size: .68rem; white-space: nowrap; }
        .lm-header .btn-lc .me-1 { margin-right: .2rem !important; }
        .lm-header .lm-page-tab { padding: .14rem .36rem; font-size: .7rem; white-space: nowrap; }
        .lm-header .lm-page-tabs { padding: .08rem; flex-shrink: 0; }
        .lm-header .lm-filters {
            display: contents;
        }
        .lm-header .lm-filters.d-none { display: none; }
        .lm-header .lm-filters .form-control,
        .lm-header .lm-filters .form-select { width: auto; flex: 1 1 84px; min-width: 68px; max-width: 118px; height: 26px; min-height: 26px; font-size: .7rem; padding: .12rem .32rem; }
        .lm-header .lm-filters #lm-product-type { flex: 0 1 112px; min-width: 96px; max-width: 122px; }
        .lm-header .lm-filters .btn-lc,
        .lm-header .lm-filters .dropdown { flex-shrink: 0; }
        .lm-header .lm-stats { flex-wrap: nowrap; flex-shrink: 0; gap: .14rem; }
        .lm-header .lm-stat { padding: .08rem .3rem; font-size: .64rem; }
        .lm-header .lm-selected { font-size: .66rem; white-space: nowrap; flex-shrink: 0; }
        @media (max-width: 1100px) {
            .lm-header { flex-wrap: wrap; overflow-x: visible; }
        }
        .btn-lc { border-radius: 9px; font-weight: 650; font-size: .8rem; padding: .36rem .75rem; border: 1px solid transparent; }
        .btn-lc-primary { background: var(--lc-blue); border-color: var(--lc-blue-dark); color: #fff !important; }
        .btn-lc-primary:hover { background: var(--lc-blue-dark); color: #fff !important; }
        .btn-lc-primary:disabled, .btn-lc:disabled { opacity: .55; cursor: not-allowed; }
        .btn-lc-ghost { background: #fff; border-color: var(--lc-border); color: var(--lc-text); }
        .btn-lc-danger { background: #fff; border-color: #fecaca; color: #b91c1c; }
        .btn-lc-danger:hover { background: #fef2f2; }
        .lm-page-tabs { display: inline-flex; gap: .15rem; margin: 0; padding: .15rem; background: #fff; border: 1px solid var(--lc-border); border-radius: 10px; }
        .lm-page-tab {
            border: none; background: transparent; color: #475569;
            border-radius: 8px; padding: .32rem .8rem; font-size: .78rem; font-weight: 700; cursor: pointer;
        }
        .lm-page-tab.active { background: #0f172a; color: #fff; }
        .lm-panel { display: none; }
        .lm-panel.active { display: block; }
        .lm-filters {
            display: grid; grid-template-columns: 1.2fr 1fr .9fr auto auto auto auto; gap: .4rem;
            padding: .55rem .75rem; border-bottom: 1px solid var(--lc-border); background: #fbfcfe;
            align-items: center;
        }
        @media (max-width: 1100px) { .lm-filters { grid-template-columns: 1fr 1fr; } }
        .lm-filters .form-control, .lm-filters .form-select { min-height: 32px; font-size: .8rem; border-radius: 8px; border-color: var(--lc-border); padding: .28rem .6rem; }
        .lm-stats { display: flex; gap: .4rem; align-items: center; flex-wrap: wrap; }
        .lm-stat {
            background: #f1f5f9; color: #334155; border-radius: 999px; padding: .2rem .55rem;
            font-size: .72rem; font-weight: 700; white-space: nowrap;
        }
        .lm-stat strong { color: #0f172a; }
        .lm-stock-tabs { display: none; }
        .lm-channel-tabs { display: flex; gap: .45rem; padding: .45rem .75rem 0; flex-wrap: wrap; }
        .lm-stock-tab, .lm-channel-tab {
            border: none; background: transparent; color: #6b7280; border-bottom: 2px solid transparent;
            padding: .45rem .2rem; font-size: .92rem; font-weight: 700; cursor: pointer; margin-right: 1rem;
        }
        .lm-stock-tab.active, .lm-channel-tab.active { color: var(--lc-blue); border-bottom-color: var(--lc-blue); }
        .lm-channel-tab .badge { background: #e5e7eb; color: #374151; margin-left: .25rem; }
        .lm-channel-tab.active .badge { background: #dbeafe; color: #1d4ed8; }
        .lm-toolbar { display: flex; justify-content: space-between; gap: .5rem; flex-wrap: wrap; padding: .45rem .75rem; align-items: center; }
        .lm-info-box {
            background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a;
            border-radius: 8px; padding: .7rem .9rem; font-size: .8rem; margin: 0 1rem .75rem;
        }
        .lm-import-banner {
            background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;
            border-radius: 8px; padding: .4rem .7rem; font-size: .75rem; margin-bottom: .5rem;
        }
        .lm-thumb { width: 32px; height: 32px; object-fit: contain; border: 1px solid var(--lc-border); border-radius: 7px; background: #fff; }
        .lm-thumb-empty {
            width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center;
            border: 1px solid var(--lc-border); border-radius: 7px; color: #94a3b8; background: #f8fafc; font-size: .7rem;
        }
        .lm-qty-pill {
            display: inline-flex; align-items: center; justify-content: center; min-width: 42px;
            border-radius: 999px; padding: .18rem .55rem; font-size: .75rem; font-weight: 750;
            background: #ecfdf5; color: #047857;
        }
        .lm-qty-pill.is-zero { background: #fff7ed; color: #c2410c; }
        .lm-name-link {
            color: var(--lc-blue); font-weight: 600; text-decoration: none; cursor: pointer;
            display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;
        }
        .lm-hero-wrap { position: relative; display: inline-flex; cursor: pointer; }
        .lm-name-link:hover { text-decoration: underline; }
        .lm-sku-magnify {
            color: #2563eb; font-size: .95rem; line-height: 1; padding: 0;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .lm-sku-magnify:hover { color: #1d4ed8; }
        .lm-sku-cell { display: flex; align-items: center; gap: .35rem; width: 100%; min-width: 0; }
        .lm-sku-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; flex: 1 1 auto; }
        .lm-copy-sku {
            flex: 0 0 auto; border: 0; background: none; padding: 0; line-height: 1;
            color: #64748b; cursor: pointer; font-size: .82rem;
        }
        .lm-copy-sku:hover, .lm-copy-sku.is-copied { color: #2563eb; }
        .lm-status-pill {
            display: inline-block; border-radius: 999px; padding: .18rem .55rem;
            font-size: .72rem; font-weight: 700; white-space: nowrap;
        }
        .lm-status-missing { background: #ffedd5; color: #c2410c; }
        .lm-status-ready { background: #dbeafe; color: #1d4ed8; }
        .lm-status-active { background: #dcfce7; color: #166534; }
        .lm-status-failed { background: #fee2e2; color: #991b1b; }
        .lm-status-queued { background: #fef9c3; color: #854d0e; }
        .tabulator.lm-tabulator { border: none; }
        .tabulator.lm-tabulator .tabulator-header { background: #f8fafc; border-color: var(--lc-border); }
        .tabulator.lm-tabulator .tabulator-header .tabulator-col-content {
            padding: 7px 10px; font-size: .68rem; font-weight: 750; text-transform: uppercase; letter-spacing: .04em; color: #64748b;
        }
        .tabulator.lm-tabulator .tabulator-row .tabulator-cell {
            padding: 6px 10px; font-size: .8rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .tabulator.lm-tabulator .tabulator-cell[tabulator-field="price"] {
            font-variant-numeric: tabular-nums;
            font-weight: 500;
            color: #334155;
            text-align: right !important;
        }
        .tabulator.lm-tabulator .tabulator-row { min-height: 38px; }
        .tabulator.lm-tabulator .tabulator-row:hover { background: #f8fafc !important; }
        .lm-toast-wrap { position: fixed; top: 1rem; right: 1rem; z-index: 4000; }
        .lm-publish-overlay {
            position: fixed; inset: 0; z-index: 3500;
            background: rgba(15, 23, 42, .45);
            display: flex; align-items: center; justify-content: center;
        }
        .lm-publish-overlay[hidden] { display: none !important; }
        .lm-publish-overlay-card {
            background: #fff; border-radius: 14px; padding: 1.4rem 1.6rem;
            min-width: min(360px, 90vw); text-align: center;
            box-shadow: 0 18px 50px rgba(15, 23, 42, .22);
        }
        .lm-publish-overlay-card i { font-size: 1.6rem; color: #2563eb; }
        .lm-publish-overlay-card div { margin-top: .65rem; font-weight: 600; color: #0f172a; }
        .lm-channel-list { max-height: 320px; overflow: auto; }
        .lm-channel-row {
            display: flex; align-items: center; gap: .75rem; padding: .75rem .9rem;
            border: 1px solid var(--lc-border); border-radius: 12px; margin-bottom: .5rem; cursor: pointer;
            background: #fff; transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
        }
        .lm-channel-row.is-checked { border-color: #9bb8ee; background: #eef4ff; box-shadow: 0 0 0 3px rgba(61,111,216,.08); }
        .lm-channel-row img { width: 28px; height: 28px; object-fit: contain; border-radius: 4px; border: 1px solid var(--lc-border); }

        /* Full listing editor (LitCommerce-style) */
        .lc-editor-modal .modal-dialog { max-width: min(1180px, 96vw); margin: .75rem auto; }
        .lc-editor-modal .modal-content { border-radius: 16px; border: 1px solid var(--lc-border); height: calc(100vh - 1.5rem); display: flex; flex-direction: column; box-shadow: 0 18px 50px rgba(28,42,58,.12); }
        .lc-editor-modal .modal-header { border-bottom: 1px solid var(--lc-border); padding: .85rem 1rem; flex-shrink: 0; }
        .lc-editor-modal .modal-title { font-size: 1rem; font-weight: 700; max-width: 70%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lc-editor-modal .modal-body { overflow: auto; flex: 1; padding: 0; }
        .lc-editor-modal .modal-footer {
            border-top: 1px solid var(--lc-border); padding: .75rem 1rem; display: flex; flex-direction: column; align-items: stretch; justify-content: flex-start; gap: .5rem; flex-shrink: 0;
        }
        .lc-banner { padding: .55rem .85rem; font-size: .8rem; border-bottom: 1px solid transparent; }
        .lc-banner-danger { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
        .lc-banner-info { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }
        .lc-banner-warn { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .lc-tabs {
            display: flex; gap: 0; border-bottom: 1px solid var(--lc-border); padding: 0 .5rem;
            overflow-x: auto; background: #fff; position: sticky; top: 0; z-index: 2;
        }
        .lc-tab {
            border: none; background: transparent; color: #4b5563; font-weight: 600; font-size: .84rem;
            padding: .85rem .9rem; border-bottom: 2px solid transparent; white-space: nowrap; position: relative;
        }
        .lc-tab.active { color: var(--lc-blue); border-bottom-color: var(--lc-blue); }
        .lc-tab .lc-err {
            position: absolute; top: 8px; right: 2px; width: 16px; height: 16px; border-radius: 50%;
            background: #ef4444; color: #fff; font-size: .65rem; display: inline-flex; align-items: center; justify-content: center;
        }
        .lc-tab[hidden] { display: none !important; }
        .lc-pane { display: none; padding: 1rem 1.25rem 1.5rem; }
        .lc-pane.active { display: block; }
        #lc-editor-channel-badge {
            display: none; font-size: .72rem; font-weight: 700; border-radius: 999px;
            padding: .12rem .5rem; background: #e0e7ff; color: #3730a3; margin-left: .5rem; vertical-align: middle;
        }
        #lc-editor-loading {
            display: none; padding: 2.5rem 1.25rem; text-align: center; color: #64748b; font-size: .9rem;
        }
        .lc-section-title { font-weight: 700; margin-bottom: .65rem; }
        .lc-tag-chip {
            display: inline-flex; align-items: center; gap: .35rem;
            background: #eef2ff; color: #3730a3; border-radius: 999px;
            padding: .2rem .65rem; font-size: .78rem; font-weight: 600;
        }
        .lc-tag-chip button {
            border: 0; background: transparent; color: #4338ca; line-height: 1; padding: 0;
        }
        .lc-help { font-size: .78rem; color: var(--lc-muted); margin-bottom: .85rem; }
        .lc-req { color: var(--lc-danger); }
        .lc-char-warn { color: var(--lc-danger); font-size: .78rem; }
        .lc-char-ok { color: var(--lc-muted); font-size: .78rem; }
        .lc-image-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: .65rem; }
        .lc-image-card {
            border: 1px solid var(--lc-border); border-radius: 8px; background: #fafafa; aspect-ratio: 1;
            display: flex; align-items: center; justify-content: center; position: relative; overflow: hidden;
            cursor: grab;
        }
        .lc-image-card.sortable-ghost { opacity: .45; }
        .lc-image-card img { width: 100%; height: 100%; object-fit: contain; pointer-events: none; background: #fff; }
        .lc-image-card.is-broken { border-color: #fca5a5; background: #fef2f2; }
        .lc-image-card .lc-img-fail {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
            font-size: .68rem; color: #b91c1c; padding: .35rem; text-align: center;
        }
        .lc-image-card .primary-tag {
            position: absolute; left: 0; bottom: 0; background: rgba(31,41,55,.85); color: #fff;
            font-size: .68rem; font-weight: 700; padding: .15rem .4rem;
        }
        .lc-image-card .lc-img-del {
            position: absolute; top: 4px; right: 4px; border: none; background: rgba(220,38,38,.9); color: #fff;
            width: 22px; height: 22px; border-radius: 50%; font-size: .7rem; line-height: 1; display: none;
        }
        .lc-image-card:hover .lc-img-del { display: inline-flex; align-items: center; justify-content: center; }
        .lc-suggested {
            display: inline-block; background: #dcfce7; color: #166534; font-size: .68rem; font-weight: 700;
            border-radius: 999px; padding: .1rem .45rem; margin-left: .35rem;
        }
        .lc-field-warn { color: var(--lc-danger); font-size: .75rem; margin-top: .2rem; }
        .lc-specific-row { display: grid; grid-template-columns: 160px 1fr; gap: .5rem; margin-bottom: .5rem; align-items: center; }
        @media (max-width: 700px) { .lc-specific-row { grid-template-columns: 1fr; } }
        .lc-cat-box { border: 1px solid var(--lc-border); border-radius: 8px; background: #fff; margin-top: .5rem; }
        .lc-cat-search { display: flex; align-items: center; gap: .5rem; padding: .55rem .75rem; border-bottom: 1px solid var(--lc-border); }
        .lc-cat-search i { color: #9ca3af; }
        .lc-cat-results { max-height: 240px; overflow: auto; }
        .lc-cat-item {
            display: block; width: 100%; text-align: left; border: none; background: #fff; padding: .55rem .75rem;
            font-size: .82rem; border-bottom: 1px solid #f3f4f6; color: #1f2937;
        }
        .lc-cat-item:hover { background: #eff6ff; color: var(--lc-blue); }
        .wf-picker { border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; overflow: hidden; }
        .wf-picker-search { display: flex; align-items: center; gap: .6rem; padding: .7rem .9rem; border-bottom: 1px solid #e5e7eb; }
        .wf-picker-search i { color: #9ca3af; }
        .wf-picker-search input { border: 0; box-shadow: none; padding: 0; font-size: .9rem; }
        .wf-picker-search input:focus { box-shadow: none; }
        .wf-picker-selected { display: flex; align-items: center; gap: .55rem; flex-wrap: wrap; padding: .65rem .9rem; border-bottom: 1px solid #eef2f7; font-size: .8rem; color: #6b7280; min-height: 46px; }
        .wf-chip {
            display: inline-flex; align-items: center; gap: .4rem; background: #f3f4f6; color: #111827;
            border: 1px solid #e5e7eb; border-radius: 999px; padding: .2rem .55rem .2rem .7rem; font-weight: 600; font-size: .78rem;
        }
        .wf-chip button { border: 0; background: transparent; color: #6b7280; line-height: 1; padding: 0; font-size: .85rem; }
        .wf-picker-grid { display: grid; grid-template-columns: minmax(180px, 1fr) minmax(220px, 1.15fr) minmax(240px, 1.25fr); min-height: 360px; }
        @media (max-width: 900px) { .wf-picker-grid { grid-template-columns: 1fr; } }
        .wf-picker-col { border-right: 1px solid #eef2f7; display: flex; flex-direction: column; min-height: 360px; }
        .wf-picker-col:last-child { border-right: 0; }
        .wf-picker-col-h { font-weight: 700; font-size: .92rem; padding: .7rem .85rem; border-bottom: 1px solid #eef2f7; }
        .wf-picker-col-h span { font-weight: 600; color: #6b7280; }
        .wf-picker-list { overflow: auto; max-height: 420px; }
        .wf-row {
            width: 100%; display: flex; align-items: center; justify-content: space-between; gap: .5rem;
            border: 0; background: #f8fafc; color: #111827; text-align: left; padding: .62rem .85rem;
            border-bottom: 1px solid #fff; font-size: .82rem;
        }
        .wf-row:hover { background: #eef2ff; }
        .wf-row.is-active { background: #f3e8ff; color: #3b0764; font-weight: 600; }
        .wf-radio { width: 16px; height: 16px; flex: 0 0 16px; accent-color: #6d28d9; }
        .wf-def { padding: .85rem; overflow: auto; max-height: 420px; color: #374151; font-size: .8rem; line-height: 1.45; white-space: pre-wrap; }
        .wf-def-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; color: #6b7280; min-height: 280px; padding: 1.5rem; }
        .wf-def-empty i { font-size: 2.4rem; color: #7c3aed; margin-bottom: .75rem; }
        .wf-q-group { font-weight: 700; font-size: .86rem; margin: 1rem 0 .45rem; }
        .wf-q-row { display: grid; grid-template-columns: minmax(180px, 240px) 1fr; gap: .65rem; align-items: start; margin-bottom: .7rem; }
        @media (max-width: 700px) { .wf-q-row { grid-template-columns: 1fr; } }
        .wf-q-label { font-size: .8rem; font-weight: 600; color: #374151; padding-top: .35rem; }
        .wf-q-help { font-size: .72rem; color: #6b7280; font-weight: 400; margin-top: .15rem; }
        .lc-primary-path { color: var(--lc-blue); font-weight: 600; font-size: .9rem; }
        .lc-policy-row { display: grid; grid-template-columns: 160px 1fr auto; gap: .65rem; align-items: center; margin-bottom: .75rem; }
        .lc-location-row { display: grid; grid-template-columns: 160px 1fr 1fr 1fr; gap: .65rem; align-items: center; }
        @media (max-width: 900px) {
            .lc-policy-row, .lc-location-row { grid-template-columns: 1fr; }
        }
        .lc-italic-note { font-style: italic; color: var(--lc-muted); font-size: .8rem; margin-bottom: .85rem; }
        .lc-desc-toolbar { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; margin-bottom: .5rem; }
        .lc-desc-modes { display: inline-flex; border: 1px solid var(--lc-border); border-radius: 6px; overflow: hidden; }
        .lc-desc-modes button {
            border: none; background: #fff; color: #4b5563; padding: .35rem .65rem; font-size: .8rem; cursor: pointer;
        }
        .lc-desc-modes button.active { background: #eff6ff; color: var(--lc-blue); }
        .lc-desc-wrap { border: 1px solid var(--lc-border); border-radius: 8px; overflow: hidden; background: #fff; position: relative; }
        .lc-desc-wrap.is-fullscreen {
            position: fixed; inset: 12px; z-index: 2100; border-radius: 10px; box-shadow: 0 20px 50px rgba(0,0,0,.25);
            display: flex; flex-direction: column; background: #fff;
        }
        .lc-desc-wrap.is-fullscreen #lc-description,
        .lc-desc-wrap.is-fullscreen #lc-description-preview,
        .lc-desc-wrap.is-fullscreen #lc-description-rich { flex: 1; min-height: 0; height: auto !important; }
        .lc-desc-code-row { display: flex; min-height: 280px; }
        .lc-desc-gutter {
            width: 42px; background: #f8fafc; border-right: 1px solid var(--lc-border);
            color: #9ca3af; font-size: .72rem; line-height: 1.45; padding: .65rem .25rem; text-align: right;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; user-select: none; overflow: hidden;
        }
        #lc-description {
            border: none; border-radius: 0; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: .8rem; line-height: 1.45; resize: vertical; min-height: 280px;
        }
        #lc-description-preview {
            display: none; min-height: 280px; max-height: 520px; overflow: auto; padding: 1rem 1.1rem; background: #fff;
        }
        #lc-description-rich {
            display: none; min-height: 280px; max-height: 520px; overflow: auto; padding: .85rem 1rem;
            outline: none;
        }
        #lc-description-rich:focus { box-shadow: inset 0 0 0 2px #bfdbfe; }
        .lc-desc-side { display: flex; flex-direction: column; gap: .45rem; align-items: flex-start; margin-top: .65rem; }

        /* Product detail modal (LitCommerce All Products) */
        .lm-product-modal .modal-dialog { max-width: min(1100px, 96vw); margin: .6rem auto; }
        .lm-product-modal .modal-content { height: calc(100vh - 1.2rem); display: flex; flex-direction: column; border-radius: 16px; box-shadow: 0 18px 50px rgba(28,42,58,.12); }
        .lm-product-modal .modal-header { flex-shrink: 0; border-bottom: 1px solid var(--lc-border); gap: .75rem; }
        .lm-product-modal .lm-prod-heading { max-width: 62%; min-width: 0; }
        .lm-product-modal .modal-title { font-size: 1rem; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lm-product-modal #lm-prod-snapshot-note { font-size: .74rem; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lm-product-modal .modal-body { flex: 1; overflow: auto; padding: 0; position: relative; }
        .lm-prod-tabs { display: flex; gap: 0; border-bottom: 1px solid var(--lc-border); padding: 0 .75rem; overflow-x: auto; position: sticky; top: 0; background: #fff; z-index: 2; }
        .lm-prod-tab {
            border: none; background: transparent; padding: .85rem .85rem; font-weight: 600; font-size: .84rem; color: #4b5563;
            border-bottom: 2px solid transparent; white-space: nowrap;
        }
        .lm-prod-tab.active { color: var(--lc-blue); border-bottom-color: var(--lc-blue); }
        .lm-prod-pane { display: none; padding: 1rem 1.25rem 1.5rem; }
        .lm-prod-pane.active { display: block; }
        .lm-prod-grid { display: grid; grid-template-columns: 180px 1fr; gap: .55rem 1rem; font-size: .875rem; }
        .lm-prod-grid .k { color: #6b7280; font-weight: 600; }
        .lm-prod-grid .v { color: #111827; word-break: break-word; }
        .lm-prod-edit-grid { display: grid; grid-template-columns: 180px 1fr; gap: .55rem 1rem; align-items: start; font-size: .875rem; }
        .lm-prod-edit-grid label { color: #6b7280; font-weight: 600; padding-top: .4rem; }
        .lm-prod-edit-grid .form-control { font-size: .86rem; }
        .lm-push-results { max-height: 260px; overflow: auto; font-size: .82rem; }
        .lm-push-results .ok { color: #166534; }
        .lm-push-results .fail { color: #b91c1c; }
        .lm-push-panel {
            border: 1px solid #bfdbfe; background: #f8fbff; border-radius: 12px;
            padding: 1rem 1.1rem; margin-bottom: 1rem;
        }
        .lm-push-badge {
            margin-left: auto; font-size: .7rem; font-weight: 700; border-radius: 999px;
            padding: .12rem .5rem; background: #f3f4f6; color: #4b5563; white-space: nowrap;
        }
        .lm-push-badge.listed { background: #dcfce7; color: #166534; }
        .lm-push-badge.draft { background: #dbeafe; color: #1d4ed8; }
        .lm-push-badge.skipped { background: #fef3c7; color: #92400e; }
        .lm-channel-row.is-disabled { opacity: .55; cursor: not-allowed; background: #fafafa; }
        .lm-push-preview { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: .5rem; font-size: .78rem; }
        .lm-push-preview .cell { border: 1px solid var(--lc-border); border-radius: 8px; padding: .45rem .6rem; background: #fafbff; min-width: 0; }
        .lm-push-preview .cell .k { color: #6b7280; font-weight: 700; font-size: .7rem; text-transform: uppercase; letter-spacing: .02em; }
        .lm-push-preview .cell .v { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lm-push-preview .cell.is-empty .v { color: #b91c1c; }
        #lmProductPushModal { z-index: 1065; }
        #lmProductPushModal .modal-dialog { max-width: min(1080px, 96vw); }
        #lmProductPushModal .modal-content { overflow: hidden; }
        #lmProductPushModal .modal-header,
        #lmProductPushModal .modal-footer { padding: .7rem 1rem; }
        #lmProductPushModal .modal-body { padding: .85rem 1rem 1rem; overflow-x: hidden; }
        #lm-push-modal-sub {
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
            overflow: hidden; line-height: 1.3;
        }
        #lmProductPushModal .lc-help { font-size: .78rem; line-height: 1.35; }
        .lm-push-badge.create { background: #eef4ff; color: #1d4ed8; }
        #lm-prod-push-channels.lm-channel-list {
            max-height: none;
            overflow: visible;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .45rem;
        }
        #lm-prod-push-channels > .text-muted { grid-column: 1 / -1; }
        #lm-prod-push-channels .lm-channel-row {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            margin-bottom: 0;
            padding: .5rem .6rem;
            gap: .35rem;
            min-width: 0;
            overflow: hidden;
        }
        #lm-prod-push-channels .lm-ch-main {
            display: flex; align-items: center; gap: .45rem; min-width: 0;
        }
        #lm-prod-push-channels .lm-channel-row img,
        #lm-prod-push-channels .lm-thumb-empty { width: 22px; height: 22px; flex-shrink: 0; }
        #lm-prod-push-channels .lm-channel-row .fw-semibold {
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: .84rem;
        }
        #lm-prod-push-channels .lm-push-badge {
            margin-left: 0;
            align-self: flex-start;
            max-width: 100%;
            white-space: normal;
            line-height: 1.25;
        }
        @media (max-width: 900px) {
            #lm-prod-push-channels.lm-channel-list { grid-template-columns: 1fr; }
        }
        .lm-img-edit-bar { border: 1px solid #bfdbfe; background: #f8fbff; border-radius: 10px; padding: .75rem .9rem; margin-bottom: .9rem; }
        .lm-prod-thumbs .lm-gallery-card { position: relative; }
        .lm-prod-thumbs .lm-gallery-card .lm-thumb-tools {
            position: absolute; inset: auto 0 0 0; display: flex; justify-content: center; gap: 2px;
            background: rgba(17,24,39,.72); padding: 2px; border-radius: 0 0 6px 6px; opacity: 0; transition: opacity .12s;
        }
        .lm-prod-images.is-editing .lm-gallery-card .lm-thumb-tools {
            position: static; opacity: 1; background: #111827; padding: 6px 4px; gap: 4px; border-radius: 0;
        }
        .lm-prod-thumbs .lm-gallery-card:hover .lm-thumb-tools { opacity: 1; }
        .lm-prod-thumbs .lm-gallery-card .lm-thumb-tools button {
            border: 0; background: transparent; color: #fff; font-size: .72rem; width: 20px; height: 20px; line-height: 20px; border-radius: 4px; padding: 0;
        }
        .lm-prod-thumbs .lm-gallery-card .lm-thumb-tools button:hover { background: rgba(255,255,255,.18); }
        .lm-prod-thumbs .lm-gallery-card .lm-thumb-tools button:disabled { opacity: .35; }
        .lm-prod-thumbs .lm-gallery-card .lm-thumb-main { position: absolute; top: 3px; left: 3px; background: var(--lc-blue); color: #fff; font-size: .62rem; font-weight: 700; padding: 1px 5px; border-radius: 999px; }
        .lm-editable-table .lm-row-edit-btn { opacity: .55; }
        .lm-editable-table tr:hover .lm-row-edit-btn { opacity: 1; }
        .lm-editable-table .lm-inline-input { font-size: .82rem; min-width: 160px; }
        .lm-editable-table .lm-inline-actions { display: flex; gap: .3rem; margin-top: .3rem; }
        .lm-editable-table .lm-lock { color: #9ca3af; font-size: .75rem; }
        .lm-editable-table td.lm-cell-editing { background: #f8fbff; }
        .lm-push-status-row {
            display: flex; align-items: flex-start; gap: .55rem; padding: .45rem .2rem;
            border-bottom: 1px solid #e5e7eb;
        }
        .lm-push-status-row:last-child { border-bottom: 0; }
        .lm-push-status-row .ico { width: 1.1rem; text-align: center; margin-top: .1rem; }
        .lm-push-status-row.ok .ico { color: #15803d; }
        .lm-push-status-row.fail .ico { color: #b91c1c; }
        .lm-push-status-row.fail > div > div { color: #b91c1c; }
        .lm-push-summary {
            display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .75rem;
            padding: .5rem .65rem; margin-bottom: .35rem; border-radius: 8px;
            background: #f8fafc; border: 1px solid #e5e7eb; font-size: .8rem; font-weight: 600;
        }
        .lm-push-summary .ok { color: #15803d; }
        .lm-push-summary .fail { color: #b91c1c; }
        .lm-push-summary .skipped { color: #6b7280; }
        .lm-push-summary.is-running { background: #eef4ff; border-color: #c7d7fe; color: #1d4ed8; }
        .lm-push-summary.is-error { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
        .lm-push-overlay {
            position: absolute; inset: 0; background: rgba(255,255,255,.72);
            display: flex; align-items: center; justify-content: center; z-index: 8;
        }
        .lm-push-overlay-card {
            background: #fff; border: 1px solid var(--lc-border); border-radius: 12px;
            box-shadow: 0 12px 30px rgba(28,42,58,.12); padding: 1.15rem 1.4rem;
            text-align: center; min-width: 260px;
        }
        .lm-push-overlay-card .spin { font-size: 1.4rem; color: var(--lc-blue); margin-bottom: .45rem; }
        .lm-product-modal .modal-content { position: relative; }
        .lm-status-active { display: inline-block; background: #dcfce7; color: #166534; font-size: .72rem; font-weight: 700; padding: .15rem .5rem; border-radius: 999px; }
        .lm-prod-desc { border: 1px solid var(--lc-border); border-radius: 8px; padding: 1rem; max-height: 420px; overflow: auto; background: #fff; }
        .lm-prod-desc img { max-width: 100%; height: auto; }
        .lm-masters-links { display: flex; flex-wrap: wrap; gap: .65rem 1rem; font-size: .82rem; }
        .lm-masters-links a { font-weight: 600; }
        .lm-masters-block { border: 1px solid var(--lc-border); border-radius: 10px; overflow: hidden; margin-bottom: 1rem; background: #fff; }
        .lm-masters-head {
            background: #f8fafc; color: #1e3a5f; font-weight: 700; font-size: .82rem;
            padding: .55rem .85rem; border-bottom: 1px solid var(--lc-border);
            display: flex; align-items: center; justify-content: space-between; gap: .5rem;
        }
        .lm-masters-body { padding: .75rem .85rem; }
        .lm-masters-title-row { display: grid; grid-template-columns: 26px 110px 1fr auto auto; gap: .5rem .7rem; padding: .45rem .4rem; margin: 0 -.4rem; border-bottom: 1px solid #f3f4f6; align-items: start; border-radius: 8px; cursor: pointer; transition: background .12s; }
        .lm-masters-title-row:last-child { border-bottom: 0; }
        .lm-masters-title-row:hover { background: #f9fafb; }
        .lm-masters-title-row.is-selected { background: #eef4ff; box-shadow: inset 3px 0 0 #2563eb; }
        .lm-masters-title-row.is-empty { cursor: default; }
        .lm-masters-title-row.is-empty:hover { background: transparent; }
        .lm-masters-title-row .pick { display: flex; align-items: center; justify-content: center; padding-top: .1rem; }
        .lm-masters-title-row .pick input { width: 16px; height: 16px; margin: 0; cursor: pointer; }
        .lm-masters-title-row .pick input:disabled { cursor: not-allowed; opacity: .35; }
        .lm-masters-title-row .k { color: #6b7280; font-weight: 700; font-size: .8rem; }
        .lm-masters-title-row.is-selected .k { color: #1d4ed8; }
        .lm-masters-title-row .v { color: #111827; font-size: .86rem; word-break: break-word; }
        .lm-title-pick-note { font-size: .76rem; font-weight: 600; color: #1d4ed8; background: #eef4ff; border: 1px solid #c7d7fe; border-radius: 999px; padding: .2rem .65rem; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .lm-title-pick-note:empty { display: none; }
        .lm-title-pick-note.is-none { color: #6b7280; background: #f3f4f6; border-color: #e5e7eb; }
        .lm-bullet-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .lm-bullet-table th, .lm-bullet-table td {
            padding: .5rem .65rem; vertical-align: top; border-bottom: 1px solid #eef2f7; font-size: .86rem;
        }
        .lm-bullet-table thead th {
            color: #64748b; font-size: .72rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: .03em; background: #f8fafc;
        }
        .lm-bullet-table .num, .lm-bullet-table td.n {
            width: 48px; text-align: center; font-weight: 700; color: #1e3a5f;
            border-right: 1px solid #e5e7eb; background: #f8fafc;
        }
        .lm-bullet-table td.v { color: #111827; word-break: break-word; }
        .lm-bullet-table td.act, .lm-bullet-table th.act { width: 40px; text-align: center; }
        .lm-bullet-table td.cnt, .lm-bullet-table th.cnt { width: 52px; text-align: right; }
        .lm-bullet-table tbody tr:last-child td { border-bottom: 0; }
        .lm-masters-body.lm-masters-body--table { padding: 0; }
        .lm-char-count {
            font-weight: 700; font-size: .78rem; min-width: 2.4rem; text-align: right;
            white-space: nowrap; padding-top: .35rem; line-height: 1;
        }
        .lm-char-count.is-short { color: #dc2626; }
        .lm-char-count.is-ok { color: #16a34a; }
        .lm-char-count.is-over { color: #7c3aed; }
        .lm-masters-head-actions { display: inline-flex; align-items: center; gap: .55rem; flex-wrap: wrap; justify-content: flex-end; }
        .lm-desc-kind-tag { margin-left: .4rem; font-size: .68rem; font-weight: 600; color: #6b7280; background: #f3f4f6; border-radius: 999px; padding: .1rem .5rem; vertical-align: middle; }
        .lm-row-edit-btn {
            border: 1px solid #dbe3ef; background: #fff; color: #1d4ed8; border-radius: 6px;
            width: 28px; height: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .lm-row-edit-btn:hover { background: #eef4ff; }
        .lm-row-edit-actions { display: flex; gap: .35rem; flex-shrink: 0; }
        .lm-masters-title-row textarea,
        .lm-masters-bullet-row textarea,
        .lm-desc-edit-wrap textarea {
            width: 100%; font-size: .84rem; min-height: 64px;
        }
        .lm-desc-edit-wrap { padding: .75rem .85rem; }
        .lm-family-sync-checks { display: flex; flex-wrap: wrap; gap: .55rem 1.15rem; align-items: center; }
        .lm-family-sync-checks .form-check { display: flex; align-items: center; gap: .4rem; margin: 0; min-height: 0; }
        .lm-family-sync-checks .form-check-label { font-size: .82rem; font-weight: 600; color: #374151; }
        .lm-prod-images { display: grid; grid-template-columns: 280px 1fr; gap: 1rem; }
        @media (max-width: 800px) { .lm-prod-images { grid-template-columns: 1fr; } }
        .lm-prod-main-img { border: 1px solid var(--lc-border); border-radius: 8px; background: #fafafa; min-height: 280px; display: flex; align-items: center; justify-content: center; }
        .lm-prod-main-img img { max-width: 100%; max-height: 360px; object-fit: contain; }
        .lm-prod-thumbs { display: grid; grid-template-columns: repeat(auto-fill, minmax(88px, 1fr)); gap: .5rem; align-content: start; }
        .lm-prod-thumbs img {
            width: 100%; aspect-ratio: 1; object-fit: contain; border: 1px solid var(--lc-border); border-radius: 6px; background: #fff; cursor: pointer;
        }
        .lm-prod-thumbs img.active { border-color: var(--lc-blue); box-shadow: 0 0 0 2px #bfdbfe; }
        .lm-prod-images.is-editing { grid-template-columns: 280px 1fr; align-items: start; }
        .lm-prod-images.is-editing .lm-prod-thumbs {
            grid-template-columns: repeat(auto-fill, minmax(148px, 1fr));
            gap: .65rem;
        }
        .lm-prod-images.is-editing .lm-gallery-card {
            display: flex;
            flex-direction: column;
            width: 100%;
            height: auto;
            min-width: 0;
            max-width: none;
            border: 1px solid var(--lc-border);
            border-radius: 8px;
            background: #fff;
            overflow: hidden;
        }
        .lm-prod-images.is-editing .lm-gallery-card img {
            display: block;
            width: 100%;
            height: 140px;
            min-height: 140px;
            max-height: none;
            aspect-ratio: auto;
            flex: 0 0 140px;
            object-fit: contain;
            border: 0;
            border-radius: 0;
            background: #fff;
        }
        .lm-prod-images.is-editing .lm-gallery-card .lm-thumb-tools {
            position: static;
            opacity: 1;
            display: flex;
            justify-content: space-between;
            gap: 4px;
            background: #111827;
            padding: 6px;
            border-radius: 0;
        }
        .lm-prod-images.is-editing .lm-gallery-card .lm-thumb-tools button {
            flex: 1 1 0;
            width: auto;
            height: 36px;
            font-size: 1rem;
            line-height: 36px;
        }
        .lm-prod-images.is-editing .lm-gallery-card .lm-thumb-main {
            font-size: .72rem;
            padding: 2px 8px;
        }
        .lm-listed-head { background: #dcfce7; color: #166534; font-weight: 700; padding: .55rem .75rem; border-radius: 6px 6px 0 0; }
        .lm-unlist-head { background: #f3f4f6; color: #374151; font-weight: 700; padding: .55rem .75rem; border-radius: 6px 6px 0 0; margin-top: 1rem; }
        .lm-list-table { width: 100%; border-collapse: collapse; font-size: .84rem; }
        .lm-list-table th, .lm-list-table td { padding: .55rem .65rem; border-bottom: 1px solid #f3f4f6; text-align: left; }
        .lm-meta-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .lm-meta-table th, .lm-meta-table td { padding: .45rem .55rem; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
        .lm-meta-table th { width: 220px; color: #6b7280; font-weight: 600; }
        .lm-var-current { background: #eef5ff; }
        .lm-var-label { display: inline-block; background: #e8f1ff; color: #2b56b3; border-radius: 999px; padding: .1rem .5rem; font-size: .72rem; font-weight: 700; }
        .lm-family-bar { display: flex; justify-content: space-between; gap: .75rem; align-items: center; flex-wrap: wrap; margin-bottom: .85rem; }
        .lc-parent-pick {
            display: grid;
            grid-template-columns: minmax(180px, 240px) 1fr;
            gap: .85rem;
            align-items: stretch;
            margin: 0 0 14px;
            padding: .85rem;
            border: 1px solid #dbeafe;
            border-radius: 10px;
            background: #f8fbff;
        }
        .lc-parent-current { display: flex; flex-direction: column; justify-content: center; }
        .lc-parent-current-kicker { font-size: .72rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #2563eb; }
        .lc-parent-current-name { font-size: 1.05rem; font-weight: 750; color: #0f172a; line-height: 1.25; }
        @media (max-width: 720px) { .lc-parent-pick { grid-template-columns: 1fr; } }
        .listing-publish-mode {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin: 0 0 14px;
            padding: 0;
            border: 0;
            background: transparent;
            font-size: 13px;
            color: #0f172a;
        }
        .listing-publish-mode-card {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin: 0;
            cursor: pointer;
            font-weight: 500;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
        }
        .listing-publish-mode-card:has(input:checked) {
            border-color: #0d6efd;
            background: #eff6ff;
            box-shadow: 0 0 0 1px #0d6efd;
        }
        .listing-publish-mode-card:has(input:disabled) {
            opacity: .55;
            cursor: not-allowed;
        }
        .listing-publish-mode-card strong { display: block; font-size: 13px; color: #0f172a; }
        .listing-publish-mode-card em {
            display: block;
            font-style: normal;
            font-weight: 400;
            font-size: 12px;
            color: #475569;
            margin-top: 2px;
        }
        .listing-publish-mode input { margin-top: 3px; flex: 0 0 auto; }
        .lm-publish-mode-footer { width: 100%; margin-bottom: .35rem; }
        .lm-var-include { width: 72px; text-align: center; }
        .lm-family-single .lm-var-include,
        .lm-family-single .lc-var-sku { display: none; }
        @media (max-width: 640px) {
            .listing-publish-mode { grid-template-columns: 1fr; }
        }
    </style>
@endsection

@section('content')
<div class="lm-page">
    <div class="lm-toast-wrap" id="lm-toast-wrap"></div>
    <div id="lm-publish-overlay" class="lm-publish-overlay" hidden>
        <div class="lm-publish-overlay-card">
            <i class="fas fa-spinner fa-spin" aria-hidden="true"></i>
            <div id="lm-publish-overlay-text">Publishing…</div>
        </div>
    </div>

    <div class="lm-header">
        <div>
            <h1 id="lm-page-title" class="d-none">Listing Manager</h1>
        </div>
        <div class="lm-page-tabs">
            <button type="button" class="lm-page-tab active" data-panel="products">All Products</button>
            <button type="button" class="lm-page-tab" data-panel="drafts">Channel Listings</button>
        </div>
        <div class="lm-actions" id="lm-header-actions-products">
            <button type="button" class="btn-lc btn-lc-ghost" id="lm-manage-channels-btn" title="Add Marketplaces"><i class="fas fa-store me-1"></i>Add Marketplaces</button>
            <button type="button" class="btn-lc btn-lc-primary" id="lm-import-amazon-btn" title="Import from Amazon"><i class="fas fa-cloud-download-alt me-1"></i>Import Amz</button>
            <button type="button" class="btn-lc btn-lc-primary" id="lm-import-shopify-btn" title="Import from Shopify"><i class="fas fa-cloud-download-alt me-1"></i>Import Shopify</button>
        </div>
        <div class="lm-filters" id="lm-header-filters-products" data-tcb-toolbar>
            <input type="text" id="lm-q-name" class="form-control" placeholder="Search products">
            <input type="text" id="lm-q-sku" class="form-control" placeholder="Search SKUs">
            <select id="lm-product-type" class="form-select" title="Collection / Type"><option value="all">Collection / Type</option></select>
            <button type="button" class="btn-lc btn-lc-primary" id="lm-search-btn">Search</button>
            <button type="button" class="btn-lc btn-lc-ghost" id="lm-clear-btn">Clear</button>
            <div class="lm-stats">
                <span class="lm-stat">All listings <strong id="lm-all-count">0</strong></span>
                <span class="lm-stat">Shopify INV</span>
            </div>
            <div class="dropdown">
                <button class="btn-lc btn-lc-primary dropdown-toggle" data-bs-toggle="dropdown">List on Channel</button>
                <ul class="dropdown-menu">
                    <li><button type="button" class="dropdown-item" id="lm-add-selected-drafts">Add selected to Channel Drafts</button></li>
                    <li><button type="button" class="dropdown-item" id="lm-add-all-drafts">Add all visible to Channel Drafts</button></li>
                </ul>
            </div>
            <div class="text-muted lm-selected"><span id="lm-selected-count">0</span> selected</div>
        </div>
        <div class="lm-actions d-none" id="lm-header-actions-drafts">
            <button type="button" class="btn-lc btn-lc-primary" id="lm-quick-list-btn"><i class="fas fa-bolt me-1"></i><span id="lm-quick-list-label">Quick/Auto List</span></button>
            <button type="button" class="btn-lc btn-lc-ghost" id="lm-import-channel-btn" disabled title="Coming soon">Import</button>
            <div class="dropdown">
                <button class="btn-lc btn-lc-ghost dropdown-toggle" data-bs-toggle="dropdown">More Actions</button>
                <ul class="dropdown-menu">
                    <li><button type="button" class="dropdown-item" id="lm-draft-refresh-btn">Check Live Status</button></li>
                    <li><a class="dropdown-item" href="#" id="lm-open-listing-page" target="_blank">Open channel listing page</a></li>
                </ul>
            </div>
            <button type="button" class="btn-lc btn-lc-ghost" id="lm-channel-settings-btn"><i class="fas fa-cog"></i></button>
        </div>
    </div>

    {{-- Amazon catalog --}}
    <div class="lm-panel active" id="lm-panel-products">
        <div class="lm-card">
            <div class="lm-stock-tabs" hidden>
                <button type="button" class="lm-stock-tab" data-stock="all">All (<span id="lm-in-stock-count">0</span>)</button>
                <button type="button" class="lm-stock-tab" data-stock="all">All (<span id="lm-out-stock-count">0</span>)</button>
            </div>
            <div id="lm-products-table" class="lm-tabulator"></div>
        </div>
    </div>

    {{-- LitCommerce channel drafts / active --}}
    <div class="lm-panel" id="lm-panel-drafts">
        <div class="lm-import-banner" id="lm-channel-banner">
            These listings are in <strong>Draft</strong> and not yet published. Complete all required fields for products marked
            <span class="lm-status-pill lm-status-missing">Missing Info</span> before publishing them to your store.
        </div>
        <div class="lm-card">
            <div class="lm-filters">
                <input type="text" id="lm-draft-q" class="form-control" placeholder="Search Products">
                <input type="text" id="lm-draft-q-sku" class="form-control" placeholder="Search SKU">
                <select id="lm-draft-channel" class="form-select"><option value="0">All channels</option></select>
                <button type="button" class="btn-lc btn-lc-primary" id="lm-draft-search-btn">Search</button>
                <button type="button" class="btn-lc btn-lc-ghost" id="lm-draft-clear-btn">Clear</button>
                <select id="lm-draft-sort" class="form-select">
                    <option value="updated">Sort by: Updated</option>
                    <option value="name">Sort by: Name</option>
                    <option value="sku">Sort by: SKU</option>
                </select>
            </div>

            <div class="lm-channel-tabs">
                <button type="button" class="lm-channel-tab active" data-tab="drafts">Drafts <span class="badge" id="lm-meta-drafts">0</span></button>
                <button type="button" class="lm-channel-tab" data-tab="active">Active <span class="badge" id="lm-meta-active">0</span></button>
            </div>

            <div class="lm-toolbar">
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <select class="form-select form-select-sm" style="width:auto" disabled>
                        <option>Apply Template/Rules</option>
                    </select>
                    <div class="dropdown">
                        <button class="btn-lc btn-lc-primary dropdown-toggle" data-bs-toggle="dropdown">Select Action</button>
                        <ul class="dropdown-menu">
                            <li><button type="button" class="dropdown-item" id="lm-action-publish-selected">Publish selected (Ready only)</button></li>
                            <li><button type="button" class="dropdown-item" id="lm-action-delete-selected">Delete selected</button></li>
                        </ul>
                    </div>
                    <button type="button" class="btn-lc btn-lc-ghost" id="lm-multi-edit-btn">Multi Edit Mode</button>
                </div>
                <div class="text-muted small"><span id="lm-draft-selected-count">0</span> selected</div>
            </div>

            <div class="lm-info-box" id="lm-drafts-help">
                These listings are in <strong>Draft</strong> and not yet published. Review and <strong>complete all required fields</strong>
                for products marked with <strong>Missing Info</strong> before publishing them to your store.
            </div>

            <div id="lm-drafts-table" class="lm-tabulator"></div>
        </div>
    </div>
</div>

{{-- LitCommerce listing editor --}}
<div class="modal fade lc-editor-modal" id="lmListingEditorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="btn-close me-2" data-bs-dismiss="modal" aria-label="Close"></button>
                <h5 class="modal-title flex-grow-1">
                    <span id="lc-editor-title">Listing</span>
                    <span id="lc-editor-channel-badge"></span>
                </h5>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-fetch-shopify-btn" id="lc-fetch-shopify-btn">
                        <i class="fab fa-shopify me-1"></i>Fetch from Shopify
                    </button>
                    <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lc-reload-amazon-btn">Reload from Main Store</button>
                </div>
            </div>
            <div class="modal-body">
                <input type="hidden" id="lc-draft-id">
                <div id="lc-editor-loading"><i class="fas fa-spinner fa-spin me-2"></i>Loading product details…</div>
                <div id="lc-editor-body">
                <div id="lc-banners"></div>
                <div class="lc-tabs" id="lc-tabs">
                    <button type="button" class="lc-tab active" data-pane="identifiers">Product Identifiers</button>
                    <button type="button" class="lc-tab" data-pane="variations">Variations</button>
                    <button type="button" class="lc-tab" data-pane="title">Title &amp; Description</button>
                    <button type="button" class="lc-tab" data-pane="images">Images</button>
                    <button type="button" class="lc-tab" data-pane="pricing">Pricing</button>
                    <button type="button" class="lc-tab" data-pane="category">Category</button>
                    <button type="button" class="lc-tab" data-pane="policies">Business Policies</button>
                    <button type="button" class="lc-tab" data-pane="relist">Auto Relist</button>
                </div>

                <div class="lc-pane active" data-pane="identifiers">
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                        <div class="lc-section-title mb-0">Product Identifiers</div>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="identifiers">
                            <i class="fas fa-database me-1"></i>Load from Product Master
                        </button>
                    </div>
                    <p class="lc-help" id="lc-identifier-help">Brand is always 5 Core. Model/MPN is the SKU. Condition is New / Brand New.</p>
                    <div class="row g-3">
                        <div class="col-md-6" data-id-field="sku"><label class="form-label">SKU</label><input id="lc-sku" class="form-control" readonly></div>
                        <div class="col-md-6" data-id-field="asin"><label class="form-label" id="lc-asin-label">ASIN / Source</label><input id="lc-asin" class="form-control" readonly></div>
                        <div class="col-md-6" data-id-field="brand"><label class="form-label">Brand</label><input id="lc-brand-id" class="form-control" placeholder="5 Core" readonly></div>
                        <div class="col-md-6" data-id-field="manufacturer"><label class="form-label">Manufacturer</label><input id="lc-manufacturer" class="form-control" placeholder="5 Core" readonly></div>
                        <div class="col-md-6" data-id-field="upc"><label class="form-label">UPC</label><input id="lc-upc" class="form-control" placeholder="Optional"></div>
                        <div class="col-md-6" data-id-field="ean"><label class="form-label">EAN</label><input id="lc-ean" class="form-control" placeholder="Optional"></div>
                        <div class="col-md-6" data-id-field="isbn"><label class="form-label">ISBN</label><input id="lc-isbn" class="form-control" placeholder="Optional"></div>
                        <div class="col-md-6" data-id-field="epid"><label class="form-label">ePID</label><input id="lc-epid" class="form-control" placeholder="Optional"></div>
                    </div>
                    <div class="lc-amazon-only lc-wayfair-share lc-topdawg-share d-none mt-4">
                        <div class="lc-section-title" id="lc-attr-heading">Amazon required attributes</div>
                        <p class="lc-help" id="lc-attr-help">Amazon will reject the listing without these. Color is taken from the SKU when possible.</p>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Color <span class="lc-req">*</span></label>
                                <input id="lc-amazon-color" class="form-control" placeholder="e.g. Red">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Country of origin <span class="lc-req">*</span></label>
                                <select id="lc-amazon-origin" class="form-select">
                                    <option value="CN">China (CN)</option>
                                    <option value="US">United States (US)</option>
                                    <option value="IN">India (IN)</option>
                                    <option value="VN">Vietnam (VN)</option>
                                    <option value="TW">Taiwan (TW)</option>
                                    <option value="MX">Mexico (MX)</option>
                                    <option value="CA">Canada (CA)</option>
                                </select>
                            </div>
                            <div class="col-md-4 lc-wayfair-only d-none">
                                <label class="form-label">Collection name</label>
                                <input id="lc-wayfair-collection" class="form-control" placeholder="Product collection / parent group">
                            </div>
                            <div class="col-md-4 lc-amazon-dgr-only">
                                <label class="form-label">Dangerous goods <span class="lc-req">*</span></label>
                                <select id="lc-amazon-dgr" class="form-select">
                                    <option value="not_applicable">Not applicable</option>
                                    <option value="ghs">GHS</option>
                                    <option value="storage">Storage</option>
                                    <option value="transport">Transport</option>
                                    <option value="waste">Waste</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div id="lc-amz-extra" class="d-none mt-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="lc-section-title mb-0">More fields Amazon requires <span class="text-muted fw-normal" id="lc-amz-extra-type"></span></div>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lc-amz-extra-reload"><i class="fas fa-sync-alt me-1"></i>Reload fields</button>
                        </div>
                        <p class="lc-help" id="lc-amz-extra-help">Amazon rejects this product type without these. Fill them in before you publish.</p>
                        <div id="lc-amz-extra-status" class="lc-help"></div>
                        <div class="row g-3" id="lc-amz-extra-fields"></div>
                    </div>
                </div>

                <div class="lc-pane" data-pane="variations">
                    <div class="lm-family-bar">
                        <div>
                            <div class="lc-section-title mb-0">How do you want to list?</div>
                            <p class="lc-help mb-0" id="lc-family-help">Siblings share <code id="lc-family-parent">—</code> from Product Master. Choose single or variation before you publish.</p>
                        </div>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lc-copy-siblings-btn">
                            <i class="fas fa-copy me-1"></i>Copy listing details to siblings
                        </button>
                    </div>
                    <div class="lc-parent-pick">
                        <div class="lc-parent-current">
                            <div class="lc-parent-current-kicker">Parent group</div>
                            <div class="lc-parent-current-name" id="lc-parent-group-label">—</div>
                            <div class="text-muted small" id="lc-parent-group-meta"></div>
                        </div>
                        <div>
                            <label class="form-label mb-1" for="lc-parent-group">List under this parent</label>
                            <input type="search" id="lc-parent-group-search" class="form-control form-control-sm mb-2" placeholder="Search parent groups (e.g. DJ LGT Stand)" autocomplete="off">
                            <select id="lc-parent-group" class="form-select">
                                <option value="">Loading parent groups…</option>
                            </select>
                            <p class="lc-help mb-0 mt-2">Variation listings publish under this Product Master parent. Change it to group this SKU with a different family.</p>
                        </div>
                    </div>
                    <div class="listing-publish-mode" id="lc-publish-mode-box" role="radiogroup" aria-label="How do you want to list?">
                        <label class="listing-publish-mode-card">
                            <input type="radio" name="lc-publish-mode" value="single" checked>
                            <span>
                                <strong>Single listing</strong>
                                <em>This SKU becomes its own listing. Siblings are not grouped.</em>
                            </span>
                        </label>
                        <label class="listing-publish-mode-card">
                            <input type="radio" name="lc-publish-mode" value="variation">
                            <span>
                                <strong>Variation listing</strong>
                                <em>One listing under the selected parent. Variation Type and Variation Name come from Variation Master.</em>
                            </span>
                        </label>
                    </div>
                    <table class="lm-list-table" id="lc-family-table">
                        <thead><tr><th class="lm-var-include">Include</th><th>SKU</th><th>Variation Type</th><th>Variation Name</th><th>Title</th><th>ASIN</th><th>Qty</th><th>Price</th></tr></thead>
                        <tbody id="lc-family-rows"></tbody>
                    </table>
                </div>

                <div class="lc-pane" data-pane="title">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="lc-section-title mb-0" id="lc-title-heading">Title &amp; Description</div>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-ebay-only" disabled>+ New Template</button>
                    </div>
                    <p class="lc-help mb-1 lc-ebay-only">Use template to quickly populate fields in this section.</p>
                    <select class="form-select mb-3 lc-ebay-only" disabled><option>-- Do Not Use Template --</option></select>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <label class="form-label mb-0">Title <span class="lc-req">*</span></label>
                        <div class="d-flex gap-2 flex-wrap">
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="title">
                            <i class="fas fa-heading me-1"></i>Load Title from Title Master
                        </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lc-load-variation-btn" title="Title, description, and bullets from the parent row on Variation Master">
                                <i class="fas fa-sitemap me-1"></i>Load from Variation Master
                        </button>
                        </div>
                    </div>
                    <input id="lc-title" class="form-control mt-1">
                    <div id="lc-title-count" class="lc-char-ok mt-1">Characters: 0/80</div>
                    <div class="lc-desc-toolbar mt-3">
                        <div>
                            <label class="form-label mb-0">Description <span class="lc-req">*</span></label>
                            <div class="lc-help mb-0">Load description from Amazon, Description Master, or Shopify.</div>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-desc-btn" data-desc-source="amazon">
                                <i class="fab fa-amazon me-1"></i>Load from Amazon
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-desc-btn" data-desc-source="description_master">
                                <i class="fas fa-book me-1"></i>Load from Description Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-desc-btn" data-desc-source="aplus" title="Load the A+ content stored in Description Master (fetched from Shopify if not stored yet)">
                                <i class="fas fa-star me-1"></i>Fetch A+
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-desc-btn" data-desc-source="shopify">
                                <i class="fab fa-shopify me-1"></i>Load from Shopify
                            </button>
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lc-optimize-desc-btn">
                                <i class="fas fa-magic me-1"></i><span id="lc-optimize-desc-label">Optimize Description</span>
                            </button>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                        <div class="lc-desc-modes" id="lc-desc-modes">
                            <button type="button" class="active" data-desc-mode="code" title="HTML source"><i class="fas fa-code"></i></button>
                            <button type="button" data-desc-mode="preview" title="Preview"><i class="fas fa-eye"></i></button>
                            <button type="button" data-desc-mode="rich" title="Rich text"><i class="fas fa-font"></i></button>
                            <button type="button" data-desc-mode="fullscreen" title="Fullscreen"><i class="fas fa-expand"></i></button>
                        </div>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lc-switch-rich-btn">Switch to Rich Text Editor</button>
                    </div>
                    <div class="lc-desc-wrap" id="lc-desc-wrap">
                        <div class="lc-desc-code-row" id="lc-desc-code-row">
                            <div class="lc-desc-gutter" id="lc-desc-gutter">1</div>
                            <textarea id="lc-description" class="form-control" rows="14" spellcheck="false" placeholder="Add a marketplace description, or load it from Amazon, Description Master, or Shopify."></textarea>
                        </div>
                        <div id="lc-description-preview"></div>
                        <div id="lc-description-rich" contenteditable="true"></div>
                    </div>
                    <div class="lc-desc-side">
                        <div id="lc-desc-count" class="lc-char-ok">Characters: 0/500000</div>
                        <div id="lc-desc-over" class="mt-2" style="display:none;">
                            <div class="small text-danger mb-1" id="lc-desc-over-msg"></div>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lc-desc-proceed-btn" title="Ignore the character limit for this listing and publish it with the full description">
                                <i class="fas fa-forward me-1"></i>Proceed anyway
                            </button>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                            <label class="form-label mb-0">Highlighted features / bullets <span class="lc-req lc-amazon-only d-none">*</span></label>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="bullets">
                                <i class="fas fa-list me-1"></i>Load from Bullet Points
                            </button>
                        </div>
                        <textarea id="lc-bullets" class="form-control" rows="4" placeholder="One bullet per line. Loaded from /bullet-points."></textarea>
                    </div>
                </div>

                <div class="lc-pane" data-pane="images">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lc-load-images-btn">Load Images From Image Master</button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="videos">
                                <i class="fas fa-video me-1"></i>Load Videos from Video Master
                            </button>
                            <label class="btn-lc btn-lc-ghost btn-sm mb-0" style="cursor:pointer">
                                <i class="fas fa-upload me-1"></i>Upload Image
                                <input type="file" id="lc-upload-image" accept="image/*" hidden>
                            </label>
                        </div>
                        <div class="form-check lc-ebay-only">
                            <input class="form-check-input" type="checkbox" id="lc-gallery-plus">
                            <label class="form-check-label" for="lc-gallery-plus">Gallery Plus</label>
                        </div>
                    </div>
                    <p class="lc-help" id="lc-images-help">Drag images to reorder. First image is Primary.</p>
                    <input type="hidden" id="lc-images">
                    <div class="lc-image-grid" id="lc-image-preview"></div>
                    <div class="lc-reverb-only d-none mt-3">
                        <label class="form-label">Videos <span class="text-muted fw-normal">(Reverb, one URL per line)</span></label>
                        <textarea id="lc-reverb-videos" class="form-control" rows="3" placeholder="https://www.youtube.com/watch?v=…"></textarea>
                    </div>
                </div>

                <div class="lc-pane" data-pane="pricing">
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                        <div class="lc-section-title mb-0" id="lc-pricing-heading">Pricing</div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-fetch-shopify-btn">
                                <i class="fab fa-shopify me-1"></i>Fetch from Shopify
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="pricing">
                                <i class="fas fa-database me-1"></i>Load from Product Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-ebay-only" disabled>+ New Template</button>
                        </div>
                    </div>
                    <select class="form-select mb-2 lc-ebay-only" disabled><option>-- Do Not Use Template --</option></select>
                    <p class="lc-help lc-ebay-only">When a template is applied, fields below use template values. Select “Do not use template” to edit directly.</p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Price <span class="lc-req">*</span></label>
                            <input type="number" step="0.01" min="0" id="lc-price" class="form-control">
                        </div>
                        <div class="col-md-4 lc-amazon-only lc-wayfair-share d-none">
                            <label class="form-label">List price / MSRP</label>
                            <input type="number" step="0.01" min="0" id="lc-list-price" class="form-control" placeholder="MSRP">
                        </div>
                        <div class="col-md-4 lc-wayfair-only d-none">
                            <label class="form-label">MAP</label>
                            <input type="number" step="0.01" min="0" id="lc-wayfair-map" class="form-control" placeholder="Minimum advertised price">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Quantity <span class="lc-req">*</span> <span class="text-muted fw-normal">(Shopify)</span></label>
                            <input type="number" min="0" id="lc-qty" class="form-control">
                        </div>
                        <div class="col-md-4 lc-reverb-only d-none">
                            <label class="form-label">Currency</label>
                            <input type="text" id="lc-price-currency" class="form-control" value="USD" maxlength="8">
                        </div>
                        <div class="col-md-4 d-flex align-items-end lc-ebay-only">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="lc-best-offer">
                                <label class="form-check-label" for="lc-best-offer">Best Offer</label>
                            </div>
                        </div>
                        <div class="col-md-4 d-flex align-items-end lc-reverb-only d-none">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="lc-has-inventory" checked>
                                <label class="form-check-label" for="lc-has-inventory">Has inventory</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="lc-pane" data-pane="category">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="lc-section-title mb-0" id="lc-category-heading">Primary Category</div>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-ebay-only" disabled>+ New Template</button>
                    </div>
                    <select class="form-select mb-3 lc-ebay-only" disabled><option>-- Do Not Use Template --</option></select>
                    <p class="lc-help" id="lc-category-help">Search and select a marketplace category.</p>

                    <div class="lc-wayfair-only d-none mb-3" id="lc-wayfair-class-picker">
                        <input type="hidden" id="lc-wayfair-class-id">
                        <p class="lc-help d-none mb-2" id="wf-class-id-help"></p>
                        <div class="wf-picker">
                            <div class="wf-picker-search">
                                <i class="fas fa-search"></i>
                                <input type="text" id="lc-wayfair-class-search" class="form-control" placeholder="Search categories or product classes" autocomplete="off">
                            </div>
                            <div class="wf-picker-selected">
                                <span>Selected (<span id="wf-selected-count">0</span>):</span>
                                <div id="wf-selected-chips"></div>
                            </div>
                            <div class="wf-picker-grid">
                                <div class="wf-picker-col">
                                    <div class="wf-picker-col-h">Categories <span id="wf-cat-count">(0)</span></div>
                                    <div class="wf-picker-list" id="wf-categories"></div>
                                </div>
                                <div class="wf-picker-col">
                                    <div class="wf-picker-col-h">Classes</div>
                                    <div class="wf-picker-list" id="wf-classes"></div>
                                </div>
                                <div class="wf-picker-col">
                                    <div class="wf-picker-col-h">Class Definition</div>
                                    <div class="wf-def" id="wf-definition">
                                        <div class="wf-def-empty">
                                            <i class="fas fa-couch"></i>
                                            <div>Choose a product class from the list to see its definition and example images.</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="lc-wayfair-only d-none mt-4" id="lc-wayfair-questions-wrap">
                        <div class="lc-section-title mb-1">Product form</div>
                        <p class="lc-help">These are the same required and recommended fields Wayfair shows after you pick a class. Fill every required question before publish.</p>
                        <div id="lc-wayfair-questions"><div class="text-muted small">Select a class to load Wayfair questions.</div></div>
                    </div>

                    <div class="lc-amazon-only d-none mb-3">
                        <label class="form-label">Amazon Product Type <span class="lc-req">*</span></label>
                        <input id="lc-amazon-product-type" class="form-control" placeholder="Type a keyword (e.g. light stand)" autocomplete="off">
                        <p class="lc-help mb-0">Type a keyword below or here. Pick a suggested Amazon product type such as LIGHTING_ACCESSORY.</p>
                    </div>

                    <div class="mb-2 lc-mp-category-selected">
                        <label class="form-label mb-1" id="lc-category-selected-label">Category <span class="lc-req lc-category-star d-none">*</span></label>
                        <span id="lc-category-path" class="lc-primary-path ms-2">Select a category</span>
                        <span class="text-muted small" id="lc-category-id-chip"></span>
                        <span class="lc-suggested" id="lc-category-suggested" style="display:none">Suggested</span>
                    </div>
                    <div class="mb-3 lc-mp-category-manual d-none">
                        <label class="form-label" id="lc-category-manual-id-label">Category ID <span class="lc-req">*</span></label>
                        <input type="text" id="lc-category-id-visible" class="form-control" placeholder="Marketplace category ID">
                        <label class="form-label mt-2" id="lc-category-manual-path-label">Category path / name</label>
                        <input type="text" id="lc-category-path-visible" class="form-control" placeholder="Optional category name">
                    </div>
                    <input type="hidden" id="lc-category-id">
                    <input type="hidden" id="lc-category-path-input">
                    <div class="lc-field-warn d-none mb-2" id="lc-category-id-warn">Required</div>

                    <div class="lc-ebay-only">
                    <label class="form-label">Secondary Category <i class="fas fa-exclamation-circle text-warning ms-1" title="Optional"></i></label>
                    <input id="lc-secondary-category-id" class="form-control mb-2" placeholder="Optional Category ID">
                    </div>

                    <label class="form-label lc-mp-category-search" id="lc-category-search-label">Search marketplace categories <span class="lc-req lc-category-star d-none">*</span></label>
                    <div class="lc-cat-box mb-3 lc-mp-category-search">
                        <div class="lc-cat-search">
                            <i class="fas fa-search"></i>
                            <input type="text" id="lc-category-search" class="form-control form-control-sm border-0 shadow-none" placeholder="Search categories (e.g. speaker)" autocomplete="off">
                        </div>
                        <div class="lc-cat-results" id="lc-category-results">
                            <div class="text-muted small p-3">Type a keyword to search marketplace categories.</div>
                        </div>
                    </div>

                    <div class="lc-topdawg-only d-none mt-4">
                        <div class="lc-section-title">TopDawg product details</div>
                        <p class="lc-help">These match the required fields on TopDawg Create New Product.</p>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Condition <span class="lc-req">*</span></label>
                                <select id="lc-topdawg-condition" class="form-select">
                                    <option value="New">New</option>
                                    <option value="Refurbished">Refurbished</option>
                                    <option value="Used">Used</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Gender <span class="lc-req">*</span></label>
                                <select id="lc-topdawg-gender" class="form-select">
                                    <option value="Unisex">Unisex</option>
                                    <option value="Men">Men</option>
                                    <option value="Women">Women</option>
                                    <option value="Kids">Kids</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Age group <span class="lc-req">*</span></label>
                                <select id="lc-topdawg-age" class="form-select">
                                    <option value="Adults">Adults</option>
                                    <option value="Kids">Kids</option>
                                    <option value="All Ages">All Ages</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Pack of <span class="lc-req">*</span></label>
                                <input type="number" min="1" id="lc-topdawg-pack" class="form-control" value="1">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Cost</label>
                                <input type="number" min="0" step="0.01" id="lc-topdawg-cost" class="form-control" placeholder="Same as sell price if blank">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">MSRP</label>
                                <input type="number" min="0" step="0.01" id="lc-topdawg-msrp" class="form-control" placeholder="Same as sell price if blank">
                            </div>
                        </div>
                    </div>

                    <div class="lc-faire-only d-none mt-4">
                        <div class="lc-section-title">Product Organization</div>
                        <p class="lc-help">Add tags to create collections and manage products in the Faire brand portal. Each tag can be up to 20 characters.</p>
                        <div class="d-flex gap-2 mb-2">
                            <input type="text" id="lc-faire-tag-input" class="form-control" maxlength="20" placeholder="Add tags">
                            <button type="button" id="lc-faire-tag-add" class="btn-lc btn-lc-ghost">Add</button>
                        </div>
                        <div id="lc-faire-tags" class="d-flex flex-wrap gap-2"></div>
                    </div>

                    <div class="row g-3 mb-3 lc-ebay-only">
                        <div class="col-md-6">
                            <label class="form-label">Condition <span class="lc-req">*</span></label>
                            <select id="lc-condition" class="form-select">
                                <option value="">Please select</option>
                                <option value="New">New</option>
                                <option value="New other">New other</option>
                                <option value="Refurbished">Refurbished</option>
                                <option value="Used">Used</option>
                                <option value="For parts or not working">For parts or not working</option>
                            </select>
                            <div class="lc-field-warn d-none" id="lc-condition-warn">Required</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Listing Format</label>
                            <div class="mt-2">
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="lc-format" id="lc-format-auction" value="Auction">
                                    <label class="form-check-label" for="lc-format-auction">Auction</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="lc-format" id="lc-format-fixed" value="FixedPriceItem" checked>
                                    <label class="form-check-label" for="lc-format-fixed">Fixed Price Item</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Duration</label>
                            <select id="lc-duration" class="form-select">
                                <option value="GTC">Good 'Til Cancelled</option>
                                <option value="Days_7">7 Days</option>
                                <option value="Days_10">10 Days</option>
                                <option value="Days_30">30 Days</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Condition Description</label>
                            <textarea id="lc-condition-desc" class="form-control" rows="2"></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" id="lc-private-listing">
                                <label class="form-check-label" for="lc-private-listing">Private Listing</label>
                            </div>
                        </div>
                    </div>

                    <div class="lc-reverb-only d-none">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <div class="lc-section-title mb-0">Reverb listing details</div>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="reverb">
                                <i class="fas fa-database me-1"></i>Load from Reverb Listing Master
                            </button>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Make <span class="lc-req">*</span></label>
                                <input type="text" id="lc-reverb-make" class="form-control" placeholder="5 Core" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Model <span class="lc-req">*</span></label>
                                <input type="text" id="lc-reverb-model" class="form-control" placeholder="SKU" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Finish</label>
                                <input type="text" id="lc-reverb-finish" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Year</label>
                                <input type="text" id="lc-reverb-year" class="form-control" placeholder="e.g. 2024">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Condition <span class="lc-req">*</span></label>
                                <select id="lc-reverb-condition" class="form-select">
                                    <option value="">Please select</option>
                                </select>
                                <div class="lc-field-warn d-none" id="lc-reverb-condition-warn">Required</div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-3 mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="lc-upc-does-not-apply">
                                <label class="form-check-label" for="lc-upc-does-not-apply">UPC does not apply</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="lc-reverb-handmade">
                                <label class="form-check-label" for="lc-reverb-handmade">Handmade</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="lc-reverb-offers" checked>
                                <label class="form-check-label" for="lc-reverb-offers">Offers enabled</label>
                            </div>
                        </div>
                    </div>

                    <div class="lc-section-title lc-ebay-only">Required Item Specifics</div>
                    <div class="lc-specific-row lc-ebay-only"><span>Brand</span><input id="lc-brand" class="form-control" placeholder="5 Core" readonly></div>
                    <div class="lc-specific-row lc-ebay-only"><span>Manufacturer</span><input id="lc-manufacturer-specific" class="form-control" placeholder="5 Core" readonly></div>
                    <div class="lc-specific-row lc-ebay-only"><span>MPN</span><input id="lc-mpn" class="form-control" placeholder="SKU" readonly></div>
                    <div class="lc-specific-row lc-ebay-only"><span>UPC</span><input id="lc-upc-specific" class="form-control" placeholder="From CP Master"></div>
                    <div class="lc-specific-row lc-ebay-only"><span>Type <span class="lc-req">*</span></span><input id="lc-spec-type" class="form-control" placeholder="e.g. Light Stand"></div>
                    <div class="lc-section-title mt-3 lc-ebay-only">Recommended Item Specifics</div>
                    <div class="lc-specific-row lc-ebay-only"><span>Speaker Size</span><input id="lc-spec-speaker" class="form-control"></div>
                    <div class="lc-specific-row lc-ebay-only"><span>Voice Coil</span><input id="lc-spec-coil" class="form-control"></div>
                    <div class="lc-specific-row lc-ebay-only"><span>RMS Power</span><input id="lc-spec-rms" class="form-control"></div>
                </div>

                <div class="lc-pane" data-pane="policies">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="lc-section-title mb-0" id="lc-policies-title">Business Policies</div>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-ebay-only" disabled>+ New Template</button>
                    </div>
                    <select class="form-select mb-2 lc-ebay-only" disabled><option>-- Do Not Use Template --</option></select>
                    <p class="lc-help" id="lc-policies-help"></p>
                    <div class="mb-3">
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lc-load-master-btn" data-master-source="package">
                            <i class="fas fa-box me-1"></i>Load Package from Dim/Wt Master
                        </button>
                    </div>
                    <p class="lc-italic-note lc-ebay-only">If a listing includes Business Policies information, the Shipping and Payment &amp; Returns sections will be disabled.</p>

                    <div class="lc-tiktok-only d-none mb-3">
                        <label class="form-label">Warehouse ID</label>
                        <input id="lc-warehouse-id" class="form-control" placeholder="TikTok warehouse ID (optional)">
                        <p class="lc-help mb-0">Inventory publishes to this TikTok warehouse when set.</p>
                    </div>

                    <div class="lc-reverb-only d-none mb-3">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label">Shipping profile ID</label>
                                <input type="text" id="lc-reverb-shipping-profile" class="form-control" placeholder="From Reverb Listing Master">
                            </div>
                            <div class="col-md-6 d-flex align-items-end pb-1">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="lc-reverb-local-pickup">
                                    <label class="form-check-label" for="lc-reverb-local-pickup">Local pickup only</label>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Shipping rates (JSON)</label>
                                <textarea id="lc-reverb-shipping-rates" class="form-control font-monospace" rows="4" placeholder='[{"region_code":"US_CON","amount":"10.00","currency":"USD"}]'></textarea>
                                <p class="lc-help mb-0">Provide a profile ID and/or rates, or enable local pickup only.</p>
                            </div>
                        </div>
                    </div>

                    <div class="lc-location-row mb-3 lc-ebay-only">
                        <label class="form-label mb-0">Item Location <span class="lc-req">*</span></label>
                        <input id="lc-location-city" class="form-control" placeholder="City / Town" value="Bellefontaine">
                        <select id="lc-location-country" class="form-select">
                            <option value="">Please select</option>
                            <option value="US" selected>United States</option>
                            <option value="CA">Canada</option>
                            <option value="GB">United Kingdom</option>
                        </select>
                        <input id="lc-location-postal" class="form-control" placeholder="Zip / Postal" value="43311">
                    </div>

                    <div class="lc-section-title">Package Dimensions <span class="text-muted fw-normal small">(from Dim/Wt Master)</span></div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4"><input id="lc-pkg-l" class="form-control" placeholder="Length (in)"></div>
                        <div class="col-md-4"><input id="lc-pkg-w" class="form-control" placeholder="Width (in)"></div>
                        <div class="col-md-4"><input id="lc-pkg-h" class="form-control" placeholder="Height (in)"></div>
                    </div>
                    <div class="lc-wayfair-only d-none row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Lead time (days)</label>
                            <input type="number" min="0" id="lc-wayfair-lead" class="form-control" placeholder="e.g. 3">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Number of boxes</label>
                            <input type="number" min="1" id="lc-wayfair-boxes" class="form-control" placeholder="1">
                        </div>
                        <div class="col-md-4 d-flex align-items-end pb-1">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="lc-wayfair-sioc">
                                <label class="form-check-label" for="lc-wayfair-sioc">Ships in own container</label>
                            </div>
                        </div>
                    </div>
                    <div class="lc-section-title">Package Weight <span class="lc-req lc-weight-req" style="display:none">*</span></div>
                    <div class="d-flex gap-2 align-items-center mb-3" style="max-width:360px">
                        <input id="lc-pkg-lb" class="form-control" placeholder="0"><span class="text-muted">lbs</span>
                        <input id="lc-pkg-oz" class="form-control" placeholder="0"><span class="text-muted">oz</span>
                    </div>

                    <div class="lc-ebay-only">
                    <div class="lc-policy-row">
                        <label class="form-label mb-0">Shipping Policy <span class="lc-req">*</span></label>
                        <select id="lc-shipping-policy" class="form-select"><option value="">Loading…</option></select>
                        <a href="https://www.ebay.com/bp/manage" target="_blank" class="small text-nowrap">+ Create on eBay</a>
                    </div>
                    <div class="lc-field-warn ms-0 mb-2" id="lc-shipping-warn">Required</div>
                    <div class="lc-policy-row">
                        <label class="form-label mb-0">Payment Policy <span class="lc-req">*</span></label>
                        <select id="lc-payment-policy" class="form-select"><option value="">Loading…</option></select>
                        <a href="https://www.ebay.com/bp/manage" target="_blank" class="small text-nowrap">+ Create on eBay</a>
                    </div>
                    <div class="lc-field-warn mb-2" id="lc-payment-warn">Required</div>
                    <div class="lc-policy-row">
                        <label class="form-label mb-0">Return Policy <span class="lc-req">*</span></label>
                        <select id="lc-return-policy" class="form-select"><option value="">Loading…</option></select>
                        <a href="https://www.ebay.com/bp/manage" target="_blank" class="small text-nowrap">+ Create on eBay</a>
                    </div>
                    <div class="lc-field-warn mb-2" id="lc-return-warn">Required</div>
                    <button type="button" class="btn btn-link btn-sm p-0 mb-3" id="lc-refresh-policies">Refresh list of policies</button>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">VAT Percent</label>
                            <input id="lc-vat" class="form-control" type="number" step="0.01" min="0">
                        </div>
                    </div>
                    </div>
                </div>

                <div class="lc-pane" data-pane="relist">
                    <div class="lc-section-title">Auto Relist</div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="lc-auto-relist">
                        <label class="form-check-label" for="lc-auto-relist">Enable Auto Relist</label>
                    </div>
                    <p class="lc-help mt-2">Optional. Auto Relist settings are stored with the draft for future automation.</p>
                </div>
                </div>
            </div>
            <div class="modal-footer flex-column align-items-stretch">
                <div class="listing-publish-mode lm-publish-mode-footer" id="lc-publish-mode-footer" role="radiogroup" aria-label="How do you want to list?">
                    <label class="listing-publish-mode-card">
                        <input type="radio" name="lc-publish-mode-footer" value="single" checked>
                        <span>
                            <strong>Single listing</strong>
                            <em>Publish this SKU by itself.</em>
                        </span>
                    </label>
                    <label class="listing-publish-mode-card">
                        <input type="radio" name="lc-publish-mode-footer" value="variation">
                        <span>
                            <strong>Variation listing</strong>
                            <em>One listing under the selected parent, with the SKUs checked on Variations.</em>
                        </span>
                    </label>
                </div>
                <div class="d-flex gap-2 align-items-center">
                    <button type="button" class="btn-lc btn-lc-danger" id="lc-delete-btn">Delete</button>
                    <div class="d-flex gap-2 ms-auto align-items-center">
                        <button type="button" class="btn-lc btn-lc-primary" id="lc-publish-btn" disabled>
                            <i class="fas fa-cloud-upload-alt me-1"></i>Save &amp; Publish
                        </button>
                        <button type="button" class="btn-lc btn-lc-ghost" id="lc-save-close-btn" disabled>Save &amp; Close</button>
                        <button type="button" class="btn-lc btn-lc-ghost" id="lc-save-btn" disabled>Save Changes</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- List on Channel modal --}}
<div class="modal fade" id="lmListChannelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Products to Channels Drafts</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="lm-select-all-channels">
                    <label class="form-check-label fw-semibold" for="lm-select-all-channels">Select All</label>
                </div>
                <div class="lm-channel-list" id="lm-channel-list"></div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="lm-include-siblings">
                    <label class="form-check-label" for="lm-include-siblings">Also add sibling SKUs from the same parent</label>
                </div>
                <div class="lm-info-box mx-0">Every marketplace with a listing API is shown: Amazon, eBay 1/2/3, Temu 1/2, TikTok 1/2, Reverb, Faire, Wayfair, AliExpress, Alibaba, Shein, Newegg, TopDawg, Macy's, Best Buy, Purchasing Power, PLS, Business 5 Core (B2B), and Doba (update only). Select the ones you want. Products go to <strong>Drafts</strong>. Then open Channel Listings and Save &amp; Publish.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-lc btn-lc-ghost" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn-lc btn-lc-primary" id="lm-add-draft-now-btn">Add As Draft Now</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="lmManageChannelsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Marketplaces</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">Choose which listing APIs appear when you add drafts. Only marketplaces with a listing API are listed: Amazon, eBay, Temu, TikTok, Reverb, Faire, Wayfair, AliExpress, Alibaba, Shein, Newegg, TopDawg, Macy's, Best Buy, and Purchasing Power.</p>
                <div class="lm-channel-list" id="lm-manage-channel-list"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-lc btn-lc-ghost" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn-lc btn-lc-primary" id="lm-save-channels-btn">Save Marketplaces</button>
            </div>
        </div>
    </div>
</div>

{{-- LitCommerce product detail (All Products click) --}}
<div class="modal fade lm-product-modal" id="lmProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                <div class="flex-grow-1 lm-prod-heading">
                    <h5 class="modal-title mb-0" id="lm-prod-title">Product</h5>
                    <div class="small text-muted d-none" id="lm-prod-snapshot-note"></div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lm-prod-edit-btn">
                        <i class="fas fa-pen me-1"></i>Edit
                    </button>
                    <button type="button" class="btn-lc btn-lc-ghost btn-sm d-none" id="lm-prod-cancel-edit-btn">Cancel</button>
                    <button type="button" class="btn-lc btn-lc-ghost btn-sm d-none" id="lm-prod-save-btn">
                        <i class="fas fa-save me-1"></i>Save Changes
                    </button>
                    <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lm-prod-push-btn" title="Update the existing listings on the marketplaces you choose">
                        <i class="fas fa-cloud-upload-alt me-1"></i>Push to Marketplaces
                    </button>
                    <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lm-prod-update-btn">
                        <i class="fas fa-sync-alt me-1"></i>Update from Store
                    </button>
                </div>
            </div>
            <div class="modal-body">
                <div class="lm-prod-tabs" id="lm-prod-tabs">
                    <button type="button" class="lm-prod-tab active" data-pane="info">Product Info</button>
                    <button type="button" class="lm-prod-tab" data-pane="title">Title</button>
                    <button type="button" class="lm-prod-tab" data-pane="bullets">Bullet</button>
                    <button type="button" class="lm-prod-tab" data-pane="description">Description</button>
                    <button type="button" class="lm-prod-tab" data-pane="images">Images</button>
                    <button type="button" class="lm-prod-tab" data-pane="variations">Variations</button>
                    <button type="button" class="lm-prod-tab" data-pane="metafields">Main Store MetaFields</button>
                    <button type="button" class="lm-prod-tab" data-pane="listings">Listings</button>
                    <button type="button" class="lm-prod-tab" data-pane="orders">Orders</button>
                    <button type="button" class="lm-prod-tab" data-pane="changelog">Change Log</button>
                </div>
                <div id="lm-prod-push-overlay" class="lm-push-overlay d-none">
                    <div class="lm-push-overlay-card">
                        <div class="spin"><i class="fas fa-spinner fa-spin"></i></div>
                        <div class="fw-semibold" id="lm-prod-push-overlay-title">Updating marketplaces…</div>
                        <div class="text-muted small mt-1" id="lm-prod-push-overlay-sub">Please wait. This can take a minute.</div>
                    </div>
                </div>
                <div id="lm-prod-loading" class="p-4 text-muted">Loading product…</div>
                <div id="lm-prod-content" class="d-none">
                    <div class="lm-prod-pane active" data-pane="info">
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-prod-master-btn" data-master-source="title">
                                <i class="fas fa-heading me-1"></i>Fetch from Title Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-prod-master-btn" data-master-source="description">
                                <i class="fas fa-book me-1"></i>Fetch from Description Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-prod-master-btn" data-master-source="identifiers">
                                <i class="fas fa-database me-1"></i>Fetch from Product Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-prod-master-btn" data-master-source="pricing">
                                <i class="fas fa-tag me-1"></i>Fetch Price from Product Master
                            </button>
                        </div>
                        <div id="lm-prod-view-wrap">
                            <div class="lm-prod-grid" id="lm-prod-info-grid"></div>
                            <div class="mt-3 fw-semibold mb-2">Description</div>
                            <div class="lm-prod-desc" id="lm-prod-description"></div>
                        </div>
                        <form id="lm-prod-edit-form" class="d-none" autocomplete="off" onsubmit="return false;">
                            <p class="lc-help">Edit the fields below, then Save Changes. Use Push to Marketplaces to update the live listings.</p>
                            <div class="lm-prod-edit-grid mb-3">
                                <label>Product Name</label>
                                <input type="text" class="form-control" id="lm-edit-title" maxlength="500">
                                <label>SKU</label>
                                <input type="text" class="form-control" id="lm-edit-sku" readonly>
                                <label>UPC</label>
                                <input type="text" class="form-control" id="lm-edit-upc">
                                <label>Vendor / Brand</label>
                                <input type="text" class="form-control" id="lm-edit-vendor">
                                <label>Manufacturer</label>
                                <input type="text" class="form-control" id="lm-edit-manufacturer">
                                <label>Product Type</label>
                                <input type="text" class="form-control" id="lm-edit-type">
                                <label>Tags</label>
                                <input type="text" class="form-control" id="lm-edit-tags">
                                <label>Price</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="lm-edit-price">
                                <label>Sale Price</label>
                                <input type="number" step="0.01" min="0" class="form-control" id="lm-edit-sale-price">
                                <label>Condition</label>
                                <input type="text" class="form-control" id="lm-edit-condition">
                                <label>Short Description</label>
                                <textarea class="form-control" id="lm-edit-short-desc" rows="2"></textarea>
                                <label>Meta Title</label>
                                <input type="text" class="form-control" id="lm-edit-meta-title">
                                <label>SEO Description</label>
                                <textarea class="form-control" id="lm-edit-seo" rows="2"></textarea>
                                <label>Description</label>
                                <textarea class="form-control font-monospace" id="lm-edit-description" rows="10" placeholder="HTML or plain text"></textarea>
                            </div>
                        </form>
                    </div>
                    <div class="lm-prod-pane" data-pane="title">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lm-title-fetch-btn">
                                <i class="fas fa-sync-alt me-1"></i>Fetch from Title Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lm-title-fetch-variation-btn" title="Load this parent's title from Variation Master">
                                <i class="fas fa-layer-group me-1"></i>Fetch from Variation Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-master-apply-btn" data-apply="title">
                                <i class="fas fa-file-import me-1"></i>Apply Selected to Product Info
                            </button>
                            <a class="btn-lc btn-lc-ghost btn-sm" href="{{ route('title.master') }}" target="_blank" rel="noopener">Open Title Master</a>
                            <span class="text-muted small lm-master-status" data-for="title"></span>
                            <span class="lm-title-pick-note ms-auto" id="lm-title-pick-note"></span>
                        </div>
                        <div class="lm-family-sync-checks mb-3">
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input lm-sync-siblings">
                                <span class="form-check-label">Sync to siblings</span>
                            </label>
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input lm-sync-parent">
                                <span class="form-check-label">Sync to parent and vice versa</span>
                            </label>
                        </div>
                        <section class="lm-masters-block">
                            <div class="lm-masters-head">Title Master <span class="lm-desc-kind-tag">pick the title to send</span></div>
                            <div class="lm-masters-body" id="lm-masters-titles"></div>
                        </section>
                    </div>
                    <div class="lm-prod-pane" data-pane="bullets">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lm-bullets-fetch-btn">
                                <i class="fas fa-sync-alt me-1"></i>Fetch from Bullet Points
                            </button>
                            <a class="btn-lc btn-lc-ghost btn-sm" href="{{ route('bullet.points') }}" target="_blank" rel="noopener">Open Bullet Points</a>
                            <span class="text-muted small lm-master-status" data-for="bullets"></span>
                        </div>
                        <div class="lm-family-sync-checks mb-3">
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input lm-sync-siblings">
                                <span class="form-check-label">Sync to siblings</span>
                            </label>
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input lm-sync-parent">
                                <span class="form-check-label">Sync to parent and vice versa</span>
                            </label>
                        </div>
                        <section class="lm-masters-block">
                            <div class="lm-masters-head">Bullet Points</div>
                            <div class="lm-masters-body lm-masters-body--table" id="lm-masters-bullets"></div>
                        </section>
                    </div>
                    <div class="lm-prod-pane" data-pane="description">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <button type="button" class="btn-lc btn-lc-primary btn-sm lm-desc-fetch-btn" data-kind="text">
                                <i class="fas fa-align-left me-1"></i>Fetch Text
                            </button>
                            <button type="button" class="btn-lc btn-lc-primary btn-sm lm-desc-fetch-btn" data-kind="aplus">
                                <i class="fas fa-layer-group me-1"></i>Fetch A+
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-var-desc-fetch-btn" data-kind="text" title="Load this parent's text description from Variation Master">
                                <i class="fas fa-align-left me-1"></i>Fetch Description from Variation Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-var-desc-fetch-btn" data-kind="aplus" title="Load this parent's A+ content from Variation Master">
                                <i class="fas fa-layer-group me-1"></i>Fetch A+ from Variation Master
                            </button>
                            <a class="btn-lc btn-lc-ghost btn-sm" href="{{ route('product.description') }}" target="_blank" rel="noopener">Open Description Master</a>
                            <span class="text-muted small lm-master-status" data-for="description"></span>
                        </div>
                        <div class="lm-family-sync-checks mb-3">
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input lm-sync-siblings">
                                <span class="form-check-label">Sync to siblings</span>
                            </label>
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input lm-sync-parent">
                                <span class="form-check-label">Sync to parent and vice versa</span>
                            </label>
                        </div>
                        <section class="lm-masters-block mb-3">
                            <div class="lm-masters-head">
                                <span>Text Description <span class="lm-desc-kind-tag" id="lm-desc-text-source">Description Master</span></span>
                                <div class="lm-masters-head-actions">
                                    <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-master-apply-btn" data-apply="description_text" title="Use this as the Product Info description (what gets pushed)">
                                        <i class="fas fa-file-import me-1"></i>Apply to Product Info
                                    </button>
                                    <button type="button" class="lm-row-edit-btn" data-field="description_html" title="Edit description"><i class="fas fa-pen"></i></button>
                                    <span class="lm-char-count is-short" id="lm-desc-char-count">0</span>
                                </div>
                            </div>
                            <div class="lm-prod-desc" id="lm-masters-description"></div>
                        </section>
                        <section class="lm-masters-block">
                            <div class="lm-masters-head">
                                <span>A+ Content <span class="lm-desc-kind-tag" id="lm-desc-aplus-source">stored from Main Store</span></span>
                                <div class="lm-masters-head-actions">
                                    <span class="text-muted small" id="lm-aplus-meta"></span>
                                    <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-master-apply-btn" data-apply="description_aplus" title="Use the A+ content as the Product Info description (what gets pushed)">
                                        <i class="fas fa-file-import me-1"></i>Apply to Product Info
                                    </button>
                                    <span class="lm-char-count is-short" id="lm-aplus-char-count">0</span>
                                </div>
                            </div>
                            <div class="lm-prod-desc" id="lm-masters-aplus"></div>
                        </section>
                    </div>
                    <div class="lm-prod-pane" data-pane="images">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lm-img-fetch-btn">
                                <i class="fas fa-sync-alt me-1"></i>Fetch from Image Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-primary btn-sm" id="lm-img-fetch-variation-btn" title="Load this parent's photos from Variation Master">
                                <i class="fas fa-layer-group me-1"></i>Fetch from Variation Master
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lm-img-edit-btn">
                                <i class="fas fa-pen me-1"></i>Edit Images
                            </button>
                            <button type="button" class="btn-lc btn-lc-primary btn-sm d-none" id="lm-img-save-btn">
                                <i class="fas fa-save me-1"></i>Save Images
                            </button>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm d-none" id="lm-img-cancel-btn">Cancel</button>
                            <span class="text-muted small" id="lm-img-count"></span>
                        </div>
                        <div class="lm-img-edit-bar d-none" id="lm-img-edit-bar">
                            <p class="lc-help mb-2">First image is the main photo. Use the arrows to reorder, the star to make an image the main photo, and the cross to remove it. Saved to Product Master; use Push to Marketplaces (Images) to update the live galleries.</p>
                            <div class="d-flex gap-2">
                                <input type="url" class="form-control form-control-sm" id="lm-img-add-url" placeholder="https://… paste an image URL">
                                <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lm-img-add-btn"><i class="fas fa-plus me-1"></i>Add</button>
                            </div>
                        </div>
                        <div class="lm-prod-images">
                            <div class="lm-prod-main-img"><img id="lm-prod-main-image" src="" alt=""></div>
                            <div class="lm-prod-thumbs" id="lm-prod-thumbs"></div>
                        </div>
                    </div>
                    <div class="lm-prod-pane" data-pane="variations">
                        <div class="lm-family-bar">
                            <div class="lc-help mb-0">Variations grouped by Product Master parent. Click the pencil to edit a sibling's title (saved to its Product Master). Qty and price are live marketplace values; change price with Push to Marketplaces.</div>
                            <button type="button" class="btn-lc btn-lc-ghost btn-sm" id="lm-prod-copy-siblings-btn">
                                <i class="fas fa-copy me-1"></i>Copy details to siblings
                            </button>
                        </div>
                        <table class="lm-list-table lm-editable-table"><thead><tr><th>SKU</th><th>Pack</th><th>Title</th><th>ASIN</th><th>Qty</th><th>Price</th><th></th></tr></thead><tbody id="lm-prod-variations"></tbody></table>
                    </div>
                    <div class="lm-prod-pane" data-pane="metafields">
                        <p class="lc-help">Attributes stored on Product Master can be edited here. Locked rows come from the Amazon / Main Store listing and are read-only.</p>
                        <table class="lm-meta-table lm-editable-table"><thead><tr><th>Attribute name</th><th>Attribute value</th><th style="width:70px"></th></tr></thead><tbody id="lm-prod-metafields"></tbody></table>
                    </div>
                    <div class="lm-prod-pane" data-pane="listings">
                        <div class="lm-listed-head">Listed On</div>
                        <p class="lc-help">Edit a row to change the product name or price on that marketplace only. The existing listing is updated in place; nothing new is created.</p>
                        <table class="lm-list-table lm-editable-table"><thead><tr><th>Channel</th><th>Product Name</th><th>Qty</th><th>Price</th><th>Status</th><th></th></tr></thead><tbody id="lm-prod-listed"></tbody></table>
                        <div class="lm-unlist-head">Not Listed On</div>
                        <table class="lm-list-table"><thead><tr><th>Channel</th><th></th></tr></thead><tbody id="lm-prod-unlisted"></tbody></table>
                    </div>
                    <div class="lm-prod-pane" data-pane="orders">
                        <div class="text-muted">Orders for this SKU appear in Marketplace Orders. No linked order rows in Listing Manager yet.</div>
                    </div>
                    <div class="lm-prod-pane" data-pane="changelog">
                        <table class="lm-list-table"><thead><tr><th></th><th>Change Details</th><th>Change Time</th></tr></thead><tbody id="lm-prod-changelog"></tbody></table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Push to Marketplaces: choose channels + fields, then update the existing listings in place --}}
<div class="modal fade" id="lmProductPushModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="flex-grow-1">
                    <h5 class="modal-title mb-0">Push to Marketplaces</h5>
                    <div class="small text-muted" id="lm-push-modal-sub"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="lc-section-title mb-1">What to update</div>
                <p class="lc-help mb-2">Ticked fields update listings that already exist. Select a marketplace that is not listed to create a draft in Channel Listings.</p>
                <div class="d-flex flex-wrap gap-3 mb-3" id="lm-push-parts">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-title">
                        <label class="form-check-label" for="lm-push-part-title">Title</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-bullets">
                        <label class="form-check-label" for="lm-push-part-bullets">Bullet Points</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-description">
                        <label class="form-check-label" for="lm-push-part-description">Description</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-aplus">
                        <label class="form-check-label" for="lm-push-part-aplus" title="Sends the A+ content as the description. eBay only.">A+</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-price">
                        <label class="form-check-label" for="lm-push-part-price">Price</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-images">
                        <label class="form-check-label" for="lm-push-part-images">Images</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-dim-wt">
                        <label class="form-check-label" for="lm-push-part-dim-wt" title="Package size and weight from Dim/Wt Master. Sent to Amazon, eBay, Shopify Main and Shopify PLS (Shopify takes weight only).">Dim &amp; Wt</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-variation-type">
                        <label class="form-check-label" for="lm-push-part-variation-type" title="Fetched from Variation Master. eBay only; sent together with Variation Name.">Variation Type</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="lm-push-part-variation-name">
                        <label class="form-check-label" for="lm-push-part-variation-name" title="Fetched from Variation Master. eBay only; sent together with Variation Type.">Variation Name</label>
                    </div>
                </div>
                <div class="lm-push-preview mb-3" id="lm-push-preview"></div>
                <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-2">
                    <div>
                        <div class="lc-section-title mb-0">Marketplaces</div>
                        <p class="lc-help mb-0">Listed rows update the live product. Not-listed rows are sent to the draft section.</p>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="lm-push-select-all">
                        <label class="form-check-label fw-semibold" for="lm-push-select-all">Select all listed</label>
                    </div>
                </div>
                <div class="lm-channel-list" id="lm-prod-push-channels"></div>
                <div class="lm-push-results mt-3 d-none" id="lm-push-results"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-lc btn-lc-ghost" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn-lc btn-lc-primary" id="lm-push-now-btn">
                    <i class="fas fa-cloud-upload-alt me-1"></i>Push Updates
                </button>
            </div>
        </div>
    </div>
</div>
{{-- Amazon: fields the product type requires that are still blank (Amz Data had no value for them) --}}
<div class="modal fade" id="lcAmzExtraModal" tabindex="-1" aria-hidden="true" style="z-index: 1090;" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Amazon needs these fields before it can publish</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3 text-muted" style="font-size: 13px;">
                    The Amz Data page has no value for: <strong id="lc-amz-modal-list"></strong>.
                    Enter them here; they are saved with this draft and on the Amz Data page.
                </p>
                <div class="row g-3" id="lc-amz-modal-fields"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-lc btn-lc-ghost" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn-lc btn-lc-primary" id="lc-amz-modal-save">
                    <i class="fas fa-cloud-upload-alt me-1"></i>Save &amp; Publish
                </button>
            </div>
        </div>
    </div>
</div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let table = null;
    let draftsTable = null;
    let stockFilter = 'all';
    let draftsTab = 'drafts';
    let allChannels = [];
    let pendingSkusForDraft = [];
    let currentDraft = null;
    let multiEdit = false;
    let dirty = false;
    let editorImages = [];
    let imageSortable = null;
    let titleLimit = 80;
    let faireTags = [];
    let descLimit = 500000;
    let allowLongDesc = false;
    let categoryTimer = null;
    let policyDefaults = {};
    let descMode = 'code'; // code|preview|rich

    function ajaxErr(xhr, fallback) {
        const m = xhr && xhr.responseJSON && xhr.responseJSON.message;
        if (m) return m;
        if (xhr && xhr.statusText === 'timeout') return fallback + ' (timed out: the server took too long, try again)';
        if (xhr && xhr.status) return fallback + ' (HTTP ' + xhr.status + ')';
        return fallback + ' (no response from server)';
    }

    function toast(message, type) {
        const wrap = document.getElementById('lm-toast-wrap');
        if (!wrap) return;
        const el = document.createElement('div');
        el.className = 'alert alert-' + (type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info') + ' shadow-sm';
        el.style.minWidth = '280px';
        el.textContent = message;
        wrap.appendChild(el);
        setTimeout(() => el.remove(), 4500);
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function skuWithCopy(cell) {
        const sku = String(cell.getValue() || '').trim();
        if (!sku) return '';
        return '<span class="lm-sku-cell"><span class="lm-sku-text">' + escapeHtml(sku) + '</span>'
            + '<button type="button" class="lm-copy-sku" title="Copy SKU"><i class="fas fa-copy"></i></button></span>';
    }

    function copySkuClick(e, cell) {
        if (!e.target.closest('.lm-copy-sku')) return;
        e.preventDefault();
        e.stopPropagation();
        const sku = String(cell.getValue() || '').trim();
        const btn = e.target.closest('.lm-copy-sku');
        if (!sku || !btn) return;
        const done = function () {
            btn.classList.add('is-copied');
            btn.innerHTML = '<i class="fas fa-check"></i>';
            toast('Copied ' + sku, 'success');
            setTimeout(function () {
                btn.classList.remove('is-copied');
                btn.innerHTML = '<i class="fas fa-copy"></i>';
            }, 1200);
        };
        const fallback = function () {
            const ta = document.createElement('textarea');
            ta.value = sku;
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); done(); }
            catch (err) { toast('Could not copy SKU.', 'error'); }
            ta.remove();
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(sku).then(done).catch(fallback);
        } else {
            fallback();
        }
    }

    function logoSrc(logo) {
        const v = String(logo || '').trim();
        if (!v) return '';
        if (/^https?:\/\//i.test(v) || v.startsWith('/')) return v;
        return '/storage/' + v.replace(/^\/+/, '');
    }

    function statusPill(ui, hint) {
        const map = {
            'Missing Info': 'lm-status-missing',
            'Ready': 'lm-status-ready',
            'Active': 'lm-status-active',
            'Failed': 'lm-status-failed',
            'Publishing…': 'lm-status-queued',
        };
        const cls = map[ui] || 'lm-status-missing';
        const title = hint ? ` title="${escapeHtml(hint)}"` : '';
        return `<span class="lm-status-pill ${cls}"${title}>${escapeHtml(ui || 'Missing Info')}</span>`;
    }

    function showPanel(name) {
        $('.lm-page-tab').removeClass('active');
        $(`.lm-page-tab[data-panel="${name}"]`).addClass('active');
        $('.lm-panel').removeClass('active');
        $(`#lm-panel-${name}`).addClass('active');
        $('#lm-header-actions-products').toggleClass('d-none', name !== 'products');
        $('#lm-header-filters-products').toggleClass('d-none', name !== 'products');
        $('#lm-header-actions-drafts').toggleClass('d-none', name !== 'drafts');
        updatePageTitle();
        if (name === 'drafts') loadDrafts();
        setTimeout(sizeLmTables, 40);
    }

    function sizeLmTables() {
        const footer = document.querySelector('.footer');
        const footerH = footer ? footer.offsetHeight : 32;
        const gap = 14;
        const fit = (instance, selector) => {
            if (!instance) return;
            const el = document.querySelector(selector);
            if (!el || el.offsetParent === null) return;
            const top = el.getBoundingClientRect().top;
            const h = Math.max(280, Math.floor(window.innerHeight - top - footerH - gap));
            instance.setHeight(h);
        };
        fit(table, '#lm-products-table');
        fit(draftsTable, '#lm-drafts-table');
    }

    function updatePageTitle() {
        const channelId = parseInt($('#lm-draft-channel').val() || '0', 10);
        const ch = allChannels.find(c => Number(c.id) === channelId);
        if ($('#lm-panel-drafts').hasClass('active') && ch) {
            const ed = editorProfileForChannel(ch.channel);
            $('#lm-page-title').text(ed.page_title || ((ch.channel || 'Channel') + ' Listings'));
            $('#lm-quick-list-label').text(ed.header_quick || ('Quick/Auto List to ' + ch.channel));
            $('#lm-import-channel-btn').text(ed.header_import || 'Import');
            const listingUrl = ch.listing_url || '#';
            $('#lm-open-listing-page').attr('href', listingUrl).text('Open ' + (ch.channel || 'channel') + ' listing page');
        } else if ($('#lm-panel-drafts').hasClass('active')) {
            $('#lm-page-title').text('Channel Listings');
            $('#lm-quick-list-label').text('Quick/Auto List');
            $('#lm-import-channel-btn').text('Import');
        } else {
            $('#lm-page-title').text('Listing Manager');
        }
        $('#lm-page-title').toggleClass('d-none', $('#lm-page-title').text().trim() === 'Listing Manager');
    }

    function editorProfileForChannel(name) {
        const n = String(name || '').toLowerCase().replace(/[\s\-_]/g, '');
        if (/ebay/.test(n)) {
            return { family: 'ebay', page_title: (name || 'eBay') + ' Listings', header_quick: 'Quick/Auto List to eBay', header_import: 'Import from eBay' };
        }
        if (/tiktok/.test(n)) {
            return { family: 'tiktok', page_title: (name || 'TikTok Shop') + ' Listings', header_quick: 'Quick/Auto List to TikTok Shop', header_import: 'Import from TikTok Shop' };
        }
        if (/temu/.test(n)) {
            return { family: 'temu', page_title: (name || 'Temu') + ' Listings', header_quick: 'Quick/Auto List to Temu', header_import: 'Import from Temu' };
        }
        if (/faire/.test(n)) {
            return { family: 'faire', page_title: (name || 'Faire') + ' Listings', header_quick: 'Quick/Auto List to Faire', header_import: 'Import from Faire' };
        }
        if (/wayfair/.test(n)) {
            return { family: 'wayfair', page_title: (name || 'Wayfair') + ' Listings', header_quick: 'Quick/Auto List to Wayfair', header_import: 'Import from Wayfair' };
        }
        if (/shein/.test(n)) {
            return { family: 'shein', page_title: (name || 'Shein') + ' Listings', header_quick: 'Quick/Auto List to Shein', header_import: 'Import from Shein' };
        }
        return { family: 'default', page_title: (name || 'Channel') + ' Listings', header_quick: 'Quick/Auto List to Channel', header_import: 'Import' };
    }

    function buildProductQuery() {
        return {
            stock: stockFilter,
            q_name: $('#lm-q-name').val() || '',
            q_sku: $('#lm-q-sku').val() || '',
            product_type: $('#lm-product-type').val() || 'all',
            status: 'all',
        };
    }

    function buildDraftQuery() {
        return {
            tab: draftsTab,
            channel_id: $('#lm-draft-channel').val() || 0,
            q: $('#lm-draft-q').val() || '',
            q_sku: $('#lm-draft-q-sku').val() || '',
        };
    }

    function loadTable() {
        if (!table) return;
        const params = new URLSearchParams(buildProductQuery()).toString();
        table.setData("{{ route('listing.manager.data') }}?" + params);
    }

    function loadDrafts() {
        if (!draftsTable) return;
        const params = new URLSearchParams(buildDraftQuery()).toString();
        draftsTable.setData("{{ route('listing.manager.drafts') }}?" + params);
        updatePageTitle();
        $('#lm-drafts-help').toggle(draftsTab === 'drafts');
        $('#lm-channel-banner').toggle(draftsTab === 'drafts');
    }

    function loadChannels() {
        return $.getJSON("{{ route('listing.manager.channels') }}").then(function (res) {
            allChannels = (res && res.channels) ? res.channels : [];
            const $sel = $('#lm-draft-channel');
            const current = $sel.val();
            $sel.find('option:not(:first)').remove();
            allChannels.filter(c => c.enabled).forEach(c => {
                $sel.append(`<option value="${c.id}">${escapeHtml(c.channel)}</option>`);
            });
            // Keep the user's current channel; do not force eBay.
            if (current && current !== '0') {
                $sel.val(current);
            }
            updatePageTitle();
            return allChannels;
        });
    }

    function renderChannelRows(selector, channels, enabledOnly, prechecked) {
        const list = enabledOnly ? channels.filter(c => c.enabled) : channels;
        const checked = new Set((prechecked || []).map(Number));
        $(selector).html(list.map(c => {
            const on = checked.has(Number(c.id));
            const src = logoSrc(c.logo);
            return `<label class="lm-channel-row ${on ? 'is-checked' : ''}">
                <input type="checkbox" class="form-check-input lm-channel-cb" value="${c.id}" ${on ? 'checked' : ''}>
                ${src ? `<img src="${escapeHtml(src)}" alt="">` : '<span class="lm-thumb-empty"><i class="fas fa-store"></i></span>'}
                <span class="fw-semibold">${escapeHtml(c.channel)}</span>
            </label>`;
        }).join(''));
        $(selector).off('change', '.lm-channel-cb').on('change', '.lm-channel-cb', function () {
            $(this).closest('.lm-channel-row').toggleClass('is-checked', this.checked);
        });
    }

    function openListModal(skus) {
        if (!skus.length) { toast('Select at least one product.', 'error'); return; }
        pendingSkusForDraft = skus;
        loadChannels().then(function () {
            const enabled = allChannels.filter(c => c.enabled);
            renderChannelRows('#lm-channel-list', enabled, false, []);
            $('#lm-select-all-channels').prop('checked', false);
            $('#lm-include-siblings').prop('checked', false);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListChannelModal')).show();
        });
    }

    let currentProductSku = '';
    let currentProduct = null;
    let productEditMode = false;

    function setProductPane(pane) {
        $('#lm-prod-tabs .lm-prod-tab').removeClass('active');
        $('#lm-prod-tabs .lm-prod-tab[data-pane="' + pane + '"]').addClass('active');
        $('#lm-prod-content .lm-prod-pane').removeClass('active');
        $('#lm-prod-content .lm-prod-pane[data-pane="' + pane + '"]').addClass('active');
    }

    function money(v) {
        if (v == null || v === '') return '—';
        const n = Number(v);
        return Number.isFinite(n) ? ('$' + n.toFixed(2)) : String(v);
    }

    function renderProductInfo(p) {
        const rows = [
            ['Product Origin', escapeHtml(p.origin || 'Amz') + (p.origin === 'Main Store' ? ' <i class="fab fa-shopify text-success"></i>' : ' <i class="fab fa-amazon" style="color:#ff9900"></i>')],
            ['Product Name', escapeHtml(p.title || '')],
            ['Status', `<span class="lm-status-active">${escapeHtml(p.status || 'ACTIVE')}</span>`],
            ['SKU', escapeHtml(p.sku || '')],
            ['UPC', escapeHtml(p.upc || '—')],
            ['Manufacturer Part Number', escapeHtml(p.mpn || '—')],
            ['ASIN', escapeHtml(p.asin || '—')],
            ['Vendor / Brand', escapeHtml(p.vendor || '5 Core')],
            ['Manufacturer', escapeHtml(p.manufacturer || '5 Core')],
            ['Parent', escapeHtml(p.parent || p.sku || '—')],
            ['Product Type', escapeHtml(p.product_type || '—')],
            ['Tags', escapeHtml(p.tags || '—')],
            ['Collection', escapeHtml(p.collections || '—')],
            ['Price', money(p.price)],
            ['Sale Price', money(p.sale_price)],
            ['MSRP', money(p.msrp)],
            ['Manage Stock', escapeHtml(p.manage_stock || 'Yes')],
            ['In Stock', escapeHtml(p.in_stock || '—')],
            ['Shopify INV', p.quantity != null ? escapeHtml(String(p.quantity)) : '—'],
            ['Condition', escapeHtml(p.condition || '—')],
            ['Package Weight', escapeHtml(p.package_weight || '—')],
            ['Package Dimensions', escapeHtml(p.package_dimensions || '—')],
            ['Store product URL', p.store_url ? `<a href="${escapeHtml(p.store_url)}" target="_blank" rel="noopener">${escapeHtml(p.store_url)}</a>` : '—'],
            ['SEO Description', escapeHtml(p.seo_description || '—')],
            ['Meta Title', escapeHtml(p.meta_title || '—')],
            ['Short Description', escapeHtml(p.short_description || '—')],
            ['Last Modified', escapeHtml(p.updated_at || '—')],
            ['Last Imported', escapeHtml(p.imported_at || '—')],
        ];
        $('#lm-prod-info-grid').html(rows.map(([k, v]) => `<div class="k">${k}</div><div class="v">${v}</div>`).join(''));
        $('#lm-prod-description').html(p.description || '<span class="text-muted">No description</span>');
    }

    function stripLeadingBulletNum(text) {
        return String(text || '').replace(/^\s*\d+\s*[\.\)\-:]\s*/, '');
    }

    function masterRowEditBtn(field) {
        return `<button type="button" class="lm-row-edit-btn" data-field="${escapeHtml(field)}" title="Edit"><i class="fas fa-pen"></i></button>`;
    }

    function charCountClass(n) {
        const count = Number(n) || 0;
        if (count > 170) return 'is-over';
        if (count >= 100) return 'is-ok';
        return 'is-short';
    }

    function charCountHtml(n) {
        const count = Number(n) || 0;
        return `<span class="lm-char-count ${charCountClass(count)}">${count}</span>`;
    }

    function setCharCount($el, n) {
        if (!$el || !$el.length) return;
        const count = Number(n) || 0;
        $el.attr('class', 'lm-char-count ' + charCountClass(count)).text(String(count));
    }

    // Which Title Master row (title150/title100/…) is sent to marketplaces. Remembered per SKU.
    let selectedTitleKey = null;

    function titlePickStorageKey(sku) { return 'lm.titlePick.' + String(sku || ''); }

    function masterTitleRows() {
        const pack = (currentProduct && currentProduct.master_content) || {};
        const rows = (Array.isArray(pack.titles) ? pack.titles : []).map(function (t) {
            return { key: String(t.key || ''), label: String(t.label || t.key || ''), value: String(t.value || '').trim() };
        });
        // Title fetched from Variation Master (shared by the whole parent). Listed last so it never becomes the
        // default pick; "Fetch from Variation Master" selects it on purpose.
        const variationTitle = String(pack.variation_title || '').trim();
        if (variationTitle) rows.push({ key: 'variation_title', label: 'Variation Master', value: variationTitle });
        return rows;
    }

    function resolveSelectedTitleKey(rows) {
        const list = Array.isArray(rows) ? rows : masterTitleRows();
        const has = key => list.some(r => r.key === key && r.value);
        if (selectedTitleKey && has(selectedTitleKey)) return selectedTitleKey;
        let remembered = null;
        try { remembered = localStorage.getItem(titlePickStorageKey(currentProductSku)); } catch (e) { remembered = null; }
        if (remembered && has(remembered)) return remembered;
        const live = String((currentProduct && currentProduct.title) || '').trim();
        const match = live ? list.find(r => r.value && r.value === live) : null;
        if (match) return match.key;
        const first = list.find(r => r.value);
        return first ? first.key : null;
    }

    function selectedMasterTitle() {
        const rows = masterTitleRows();
        const key = resolveSelectedTitleKey(rows);
        if (!key) return null;
        return rows.find(r => r.key === key) || null;
    }

    function setSelectedTitleKey(key, opts) {
        selectedTitleKey = key || null;
        if (currentProductSku) {
            try {
                if (selectedTitleKey) localStorage.setItem(titlePickStorageKey(currentProductSku), selectedTitleKey);
                else localStorage.removeItem(titlePickStorageKey(currentProductSku));
            } catch (e) { /* storage unavailable */ }
        }
        $('.lm-masters-title-row').each(function () {
            const on = $(this).attr('data-field') === selectedTitleKey;
            $(this).toggleClass('is-selected', on).find('.pick input').prop('checked', on);
        });
        renderTitlePickNote();
        if (!(opts && opts.silent) && typeof refreshPushPreview === 'function') refreshPushPreview();
    }

    function renderTitlePickNote() {
        const pick = selectedMasterTitle();
        const $note = $('#lm-title-pick-note');
        if (!pick) {
            $note.addClass('is-none').text(masterTitleRows().some(r => r.value) ? 'No title selected' : 'No titles on Title Master');
            return;
        }
        $note.removeClass('is-none').text('Sending: ' + pick.label + ' · ' + pick.value.length + ' chars');
    }

    function renderMasterContent(pack) {
        const data = pack && typeof pack === 'object' ? pack : {};
        const titles = Array.isArray(data.titles) ? data.titles : [];
        const bullets = Array.isArray(data.bullets) ? data.bullets : [];
        const description = String(data.description_text != null ? data.description_text : (data.description || ''));
        const aplus = String(data.description_aplus || '');
        $('.lm-master-status[data-for="title"]').text(data.has_title === false ? (data.message || '') : '');
        $('.lm-master-status[data-for="bullets"]').text(data.has_bullets === false && data.source === 'bullets' ? (data.message || '') : '');
        $('.lm-master-status[data-for="description"]').text('');
        const titleRows = (titles.length ? titles : [
            { key: 'title150', label: 'Title 170', value: '', chars: 0 },
            { key: 'title100', label: 'Title 100', value: '', chars: 0 },
            { key: 'title80', label: 'Title 80', value: '', chars: 0 },
            { key: 'title75', label: 'Title 75', value: '', chars: 0 },
            { key: 'title60', label: 'Title 60', value: '', chars: 0 }
        ]).slice();
        const variationTitle = String(data.variation_title || '').trim();
        if (variationTitle) {
            titleRows.push({ key: 'variation_title', label: 'Variation Master', value: variationTitle, chars: variationTitle.length });
        }
        const pickedKey = resolveSelectedTitleKey(titleRows.map(function (t) {
            return { key: String(t.key || ''), value: String(t.value || '').trim() };
        }));
        selectedTitleKey = pickedKey;
        $('#lm-masters-titles').html(titleRows.map(function (t) {
            const value = String(t.value || '').trim();
            const chars = value ? (t.chars || value.length) : 0;
            const key = String(t.key || '');
            const on = !!value && key === pickedKey;
            return `<div class="lm-masters-title-row ${on ? 'is-selected' : ''} ${value ? '' : 'is-empty'}" data-field="${escapeHtml(key)}">
                <div class="pick"><input type="radio" name="lm-title-pick" class="lm-title-pick" value="${escapeHtml(key)}" ${on ? 'checked' : ''} ${value ? '' : 'disabled'} title="${value ? 'Send this title to marketplaces' : 'Empty — add a title first'}"></div>
                <div class="k">${escapeHtml(t.label || key)}</div>
                <div class="v">${value ? escapeHtml(value) : '<span class="text-muted">—</span>'}</div>
                ${key === 'variation_title' ? '<span class="lm-desc-kind-tag" title="Edit this title on Variation Master">read-only</span>' : masterRowEditBtn(key)}
                ${charCountHtml(chars)}
            </div>`;
        }).join(''));
        renderTitlePickNote();
        const paddedBullets = [0, 1, 2, 3, 4].map(function (i) {
            return String(bullets[i] || '').trim();
        });
        $('#lm-masters-bullets').html(`<table class="lm-bullet-table">
            <thead><tr><th class="num">#</th><th>Bullet</th><th class="act"></th><th class="cnt"></th></tr></thead>
            <tbody>${paddedBullets.map(function (b, i) {
            const field = 'bullet' + (i + 1);
            const display = stripLeadingBulletNum(b);
            return `<tr class="lm-masters-bullet-row" data-field="${field}">
                <td class="n">${i + 1}</td>
                <td class="v">${display ? escapeHtml(display) : '<span class="text-muted">—</span>'}</td>
                <td class="act">${masterRowEditBtn(field)}</td>
                <td class="cnt">${charCountHtml(b.length)}</td>
            </tr>`;
        }).join('')}</tbody></table>`);
        const $descHeadBtn = $('.lm-prod-pane[data-pane="description"] .lm-row-edit-btn[data-field="description_html"]');
        $descHeadBtn.removeClass('d-none').prop('disabled', false);
        $('#lm-desc-text-source').text(data.text_source === 'variation' ? 'Variation Master' : 'Description Master');
        $('#lm-desc-aplus-source').text(data.aplus_source === 'variation' ? 'Variation Master' : 'stored from Main Store');
        setCharCount($('#lm-desc-char-count'), description.length);
        $('#lm-masters-description').removeClass('lm-desc-edit-wrap').html(description
            ? '<div style="white-space:pre-wrap;word-break:break-word">' + escapeHtml(description) + '</div>'
            : '<span class="text-muted">No text description on Description Master for this SKU. Click <strong>Fetch Text</strong> to reload, or edit to add one.</span>');
        setCharCount($('#lm-aplus-char-count'), aplus.length);
        $('#lm-masters-aplus').html(aplus
            ? aplus
            : '<span class="text-muted">No A+ content stored for this SKU yet. Click <strong>Fetch A+</strong> to pull it from the Main Store once and store it.</span>');
        const metaBits = [];
        if (data.aplus_fetched_at) metaBits.push('fetched ' + String(data.aplus_fetched_at).slice(0, 16));
        if (Array.isArray(data.aplus_images) && data.aplus_images.length) metaBits.push(data.aplus_images.length + ' image(s)');
        if (!aplus && data.aplus_error) metaBits.push('last fetch failed: ' + data.aplus_error);
        $('#lm-aplus-meta').text(metaBits.join(' · ')).toggleClass('text-danger', !aplus && !!data.aplus_error);
    }

    function masterFieldValue(field) {
        const pack = (currentProduct && currentProduct.master_content) || {};
        if (field === 'description_html') return String(pack.description_text != null ? pack.description_text : (pack.description || ''));
        if (String(field).indexOf('bullet') === 0) {
            const idx = parseInt(String(field).replace('bullet', ''), 10) - 1;
            return String((pack.bullets || [])[idx] || '');
        }
        const row = (pack.titles || []).find(function (t) { return t.key === field; });
        return String((row && row.value) || '');
    }

    function beginMasterEdit(field) {
        cancelMasterEdit();
        if (field === 'description_html') {
            const current = masterFieldValue(field);
            $('.lm-prod-pane[data-pane="description"] .lm-row-edit-btn[data-field="description_html"]').addClass('d-none');
            $('#lm-masters-description')
                .addClass('lm-desc-edit-wrap')
                .html(`<textarea class="form-control font-monospace lm-master-edit-input" data-field="description_html"></textarea>
                    <div class="lm-row-edit-actions mt-2">
                        <button type="button" class="btn-lc btn-lc-primary btn-sm lm-master-save-btn" data-field="description_html">Save</button>
                        <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-master-cancel-btn">Cancel</button>
                    </div>`);
            $('#lm-masters-description .lm-master-edit-input').val(current).focus();
            setCharCount($('#lm-desc-char-count'), current.length);
            return;
        }
        const $row = $(`.lm-masters-title-row[data-field="${field}"], .lm-masters-bullet-row[data-field="${field}"]`).first();
        if (!$row.length) return;
        const current = masterFieldValue(field);
        const rows = field.indexOf('title') === 0 ? 3 : 2;
        $row.find('.v').html(`<textarea class="form-control lm-master-edit-input" data-field="${escapeHtml(field)}" rows="${rows}"></textarea>`);
        $row.find('.lm-row-edit-btn').replaceWith(`<div class="lm-row-edit-actions">
            <button type="button" class="btn-lc btn-lc-primary btn-sm lm-master-save-btn" data-field="${escapeHtml(field)}">Save</button>
            <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-master-cancel-btn">Cancel</button>
        </div>`);
        $row.find('.lm-master-edit-input').val(current).focus();
        setCharCount($row.find('.lm-char-count'), current.length);
    }

    function cancelMasterEdit() {
        const pack = (currentProduct && currentProduct.master_content) || {};
        if ($('.lm-master-edit-input').length) {
            renderMasterContent(pack);
        }
    }

    function saveMasterField(field, value) {
        const sku = currentProductSku;
        if (!sku) { toast('Open a product first.', 'error'); return; }
        const prefs = currentSyncPrefs();
        const $btn = $(`.lm-master-save-btn[data-field="${field}"]`);
        $btn.prop('disabled', true).text('Saving…');
        fetch("{{ url('/listing-manager/product/master-field') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({
                sku,
                field,
                value,
                sync_siblings: prefs.siblings,
                sync_parent: prefs.parent
            })
        }).then(function (res) {
            return res.json().then(function (json) {
                if (!res.ok) throw new Error((json && json.message) || 'Save failed');
                return json;
            });
        }).then(function (json) {
            if (json.master_content) {
                mergeMasterContent(json.master_content);
            } else {
                cancelMasterEdit();
            }
            if (field.indexOf('title') === 0 && json.value) {
                currentProduct.title = json.master_content?.title || json.value;
            }
            if (field === 'description_html' && json.master_content?.description) {
                currentProduct.description = json.master_content.description;
            }
            toast(json.message || 'Saved.', 'success');
        }).catch(function (ex) {
            toast(ex.message || 'Save failed.', 'error');
            $btn.prop('disabled', false).text('Save');
        });
    }

    function mergeMasterContent(res) {
        if (!currentProduct) currentProduct = { sku: currentProductSku };
        const prev = currentProduct.master_content && typeof currentProduct.master_content === 'object'
            ? currentProduct.master_content
            : {};
        const next = Object.assign({}, prev, res || {});
        if (Array.isArray(res?.titles)) next.titles = res.titles;
        if (Array.isArray(res?.bullets)) next.bullets = res.bullets;
        if (res && Object.prototype.hasOwnProperty.call(res, 'description') && res.description) {
            next.description = res.description;
        }
        if (res?.title) next.title = res.title;
        currentProduct.master_content = next;
        renderMasterContent(next);
        return next;
    }

    function applySyncPrefs(prefs) {
        const siblings = !!(prefs && prefs.siblings);
        const parent = !!(prefs && prefs.parent);
        $('.lm-sync-siblings').prop('checked', siblings);
        $('.lm-sync-parent').prop('checked', parent);
    }

    function currentSyncPrefs() {
        return {
            siblings: $('.lm-sync-siblings').first().is(':checked'),
            parent: $('.lm-sync-parent').first().is(':checked')
        };
    }

    function saveSyncPrefs() {
        const prefs = currentSyncPrefs();
        fetch("{{ url('/listing-manager/product/sync-prefs') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify(prefs)
        }).catch(function () {});
        return prefs;
    }

    function fillProductEditForm(p) {
        $('#lm-edit-title').val(p.title || '');
        $('#lm-edit-sku').val(p.sku || '');
        $('#lm-edit-upc').val(p.upc || '');
        $('#lm-edit-vendor').val(p.vendor || '');
        $('#lm-edit-manufacturer').val(p.manufacturer || '');
        $('#lm-edit-type').val(p.product_type || '');
        $('#lm-edit-tags').val(p.tags || '');
        $('#lm-edit-price').val(p.price != null ? p.price : '');
        $('#lm-edit-sale-price').val(p.sale_price != null ? p.sale_price : '');
        $('#lm-edit-condition').val(p.condition || '');
        $('#lm-edit-short-desc').val(p.short_description || '');
        $('#lm-edit-meta-title').val(p.meta_title || '');
        $('#lm-edit-seo').val(p.seo_description || '');
        $('#lm-edit-description').val(p.description || '');
    }

    function collectProductEditFields() {
        return {
            sku: currentProductSku,
            title: $('#lm-edit-title').val() || '',
            upc: $('#lm-edit-upc').val() || '',
            vendor: $('#lm-edit-vendor').val() || '',
            manufacturer: $('#lm-edit-manufacturer').val() || '',
            product_type: $('#lm-edit-type').val() || '',
            tags: $('#lm-edit-tags').val() || '',
            price: $('#lm-edit-price').val() || '',
            sale_price: $('#lm-edit-sale-price').val() || '',
            condition: $('#lm-edit-condition').val() || '',
            short_description: $('#lm-edit-short-desc').val() || '',
            meta_title: $('#lm-edit-meta-title').val() || '',
            seo_description: $('#lm-edit-seo').val() || '',
            description: $('#lm-edit-description').val() || '',
        };
    }

    function setProductEditMode(on) {
        productEditMode = !!on;
        $('#lm-prod-view-wrap').toggleClass('d-none', productEditMode);
        $('#lm-prod-edit-form').toggleClass('d-none', !productEditMode);
        $('#lm-prod-edit-btn').toggleClass('d-none', productEditMode);
        $('#lm-prod-cancel-edit-btn').toggleClass('d-none', !productEditMode);
        $('#lm-prod-save-btn').toggleClass('d-none', !productEditMode);
        if (!productEditMode) {
            $('#lm-prod-push-overlay').addClass('d-none');
        }
        if (productEditMode && currentProduct) {
            fillProductEditForm(currentProduct);
            setProductPane('info');
        }
    }

    // Gallery shown in the Images tab. In edit mode the list is a working copy until Save Images.
    let currentImages = [];
    let imagesEditMode = false;
    let imagesBeforeEdit = [];

    function renderProductImages(images) {
        currentImages = (Array.isArray(images) ? images : []).map(u => String(u || '').trim()).filter(Boolean);
        drawProductImages();
    }

    function drawProductImages() {
        const list = currentImages;
        const main = document.getElementById('lm-prod-main-image');
        const thumbs = document.getElementById('lm-prod-thumbs');
        $('#lm-img-count').text(list.length ? (list.length + ' image' + (list.length === 1 ? '' : 's')) : '');
        if (!list.length) {
            main.removeAttribute('src');
            main.alt = 'No images';
            thumbs.innerHTML = '<div class="text-muted">' + (imagesEditMode
                ? 'No images yet. Paste an image URL above to add one.'
                : 'No images on Image Master / Amz / Main Store for this SKU.') + '</div>';
            return;
        }
        main.src = list[0];
        thumbs.innerHTML = list.map((u, i) => {
            const img = `<img src="${escapeHtml(u)}" alt="" class="${i === 0 ? 'active' : ''}" data-idx="${i}">`;
            if (!imagesEditMode) return img;
            return `<div class="lm-gallery-card" data-idx="${i}">
                ${img}
                ${i === 0 ? '<span class="lm-thumb-main">MAIN</span>' : ''}
                <div class="lm-thumb-tools">
                    <button type="button" data-act="left" title="Move left" ${i === 0 ? 'disabled' : ''}><i class="fas fa-arrow-left"></i></button>
                    <button type="button" data-act="main" title="Make main photo" ${i === 0 ? 'disabled' : ''}><i class="fas fa-star"></i></button>
                    <button type="button" data-act="right" title="Move right" ${i === list.length - 1 ? 'disabled' : ''}><i class="fas fa-arrow-right"></i></button>
                    <button type="button" data-act="remove" title="Remove"><i class="fas fa-times"></i></button>
                </div>
            </div>`;
        }).join('');
        $(thumbs).off('click', 'img').on('click', 'img', function () {
            $(thumbs).find('img').removeClass('active');
            $(this).addClass('active');
            main.src = this.src;
        });
        $(thumbs).off('click', '.lm-thumb-tools button').on('click', '.lm-thumb-tools button', function (e) {
            e.stopPropagation();
            const idx = parseInt($(this).closest('.lm-gallery-card').data('idx'), 10);
            const act = $(this).data('act');
            if (Number.isNaN(idx) || !currentImages[idx]) return;
            const next = currentImages.slice();
            if (act === 'remove') next.splice(idx, 1);
            else if (act === 'left' && idx > 0) [next[idx - 1], next[idx]] = [next[idx], next[idx - 1]];
            else if (act === 'right' && idx < next.length - 1) [next[idx + 1], next[idx]] = [next[idx], next[idx + 1]];
            else if (act === 'main' && idx > 0) next.unshift(next.splice(idx, 1)[0]);
            currentImages = next;
            drawProductImages();
        });
    }

    function setImagesEditMode(on) {
        imagesEditMode = !!on;
        if (imagesEditMode) imagesBeforeEdit = currentImages.slice();
        $('#lm-img-edit-btn').toggleClass('d-none', imagesEditMode);
        $('#lm-img-save-btn, #lm-img-cancel-btn, #lm-img-edit-bar').toggleClass('d-none', !imagesEditMode);
        $('.lm-prod-images').toggleClass('is-editing', imagesEditMode);
        $('#lm-img-add-url').val('');
        drawProductImages();
    }

    function saveProductImages() {
        if (!currentProductSku) { toast('Open a product first.', 'error'); return; }
        const $btn = $('#lm-img-save-btn');
        if ($btn.data('loading')) return;
        const idle = $btn.html();
        $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving…');
        $.ajax({
            url: "{{ url('/listing-manager/product/save') }}",
            method: 'POST',
            // jQuery drops empty arrays; send one blank entry so "no images" still clears Product Master.
            data: { sku: currentProductSku, images: currentImages.length ? currentImages : [''] },
            success: function (res) {
                if (currentProduct) {
                    currentProduct.images = currentImages.slice();
                    currentProduct.hero_image = currentImages[0] || null;
                }
                setImagesEditMode(false);
                toast((res && res.message) || 'Images saved.', 'success');
                loadTable();
            },
            error: xhr => toast(xhr.responseJSON?.message || 'Could not save images.', 'error'),
            complete: () => $btn.data('loading', false).prop('disabled', false).html(idle),
        });
    }

    function renderProductListings(p) {
        const listed = p.listed_on || [];
        $('#lm-prod-listed').html(listed.length ? listed.map((r, i) => {
            const name = escapeHtml(r.product_name || p.title || '');
            // Keep listed channel name inside app (open draft editor when available)
            const nameCell = r.draft_id
                ? `<a href="#" class="lm-open-listed-draft" data-id="${r.draft_id}">${name}</a>`
                : name;
            const logo = logoSrc(r.logo);
            const canEdit = Number(r.channel_id || 0) > 0;
            return `<tr class="lm-listed-row" data-idx="${i}" data-channel-id="${escapeHtml(String(r.channel_id || ''))}">
                <td>${logo ? `<img src="${escapeHtml(logo)}" alt="" style="height:18px;margin-right:6px">` : ''}${escapeHtml(r.channel || '')}</td>
                <td class="lm-listed-name">${nameCell}</td>
                <td>${r.qty != null ? escapeHtml(String(r.qty)) : '—'}</td>
                <td class="lm-listed-price">${money(r.price)}</td>
                <td><span class="lm-status-active">${escapeHtml(r.status || 'ACTIVE')}</span></td>
                <td class="text-end">${canEdit
                    ? `<button type="button" class="lm-row-edit-btn lm-listed-edit-btn" title="Edit name / price on ${escapeHtml(r.channel || 'this marketplace')}"><i class="fas fa-pen"></i></button>`
                    : '<span class="lm-lock" title="No connected channel to update"><i class="fas fa-lock"></i></span>'}</td>
            </tr>`;
        }).join('') : '<tr><td colspan="6" class="text-muted">Not listed on any channel yet.</td></tr>');

        const unlisted = p.not_listed_on || [];
        $('#lm-prod-unlisted').html(unlisted.length ? unlisted.map(r => {
            const logo = logoSrc(r.logo);
            return `<tr>
                <td>${logo ? `<img src="${escapeHtml(logo)}" alt="" style="height:18px;margin-right:6px">` : ''}${escapeHtml(r.channel || '')}</td>
                <td class="text-end">
                    <button type="button" class="btn-lc btn-lc-primary btn-sm lm-create-listing-btn"
                        data-channel-id="${r.id}" data-sku="${escapeHtml(p.sku || '')}">+ Create Listing</button>
                </td>
            </tr>`;
        }).join('') : '<tr><td colspan="2" class="text-muted">All enabled channels already have a listing/draft.</td></tr>');
    }

    function renderProductExtras(p) {
        const vars = p.variations || [];
        $('#lm-prod-variations').html(vars.length ? vars.map((v, i) => `<tr class="lm-var-row ${v.is_current ? 'lm-var-current' : ''}" data-idx="${i}" data-sku="${escapeHtml(v.sku || '')}">
            <td><a href="#" class="lm-name-link lm-open-sibling" data-sku="${escapeHtml(v.sku || '')}">${escapeHtml(v.sku || '')}</a></td>
            <td><span class="lm-var-label">${escapeHtml(v.variation_label || v.sku || '')}</span></td>
            <td class="lm-var-title">${escapeHtml(v.title || '')}</td>
            <td>${escapeHtml(v.asin || '—')}</td>
            <td>${v.quantity != null ? escapeHtml(String(v.quantity)) : '—'}</td>
            <td>${money(v.price)}</td>
            <td class="text-end"><button type="button" class="lm-row-edit-btn lm-var-edit-btn" title="Edit title"><i class="fas fa-pen"></i></button></td>
        </tr>`).join('') : '<tr><td colspan="7" class="text-muted">No parent variations in Product Master</td></tr>');

        const meta = p.metafields || [];
        $('#lm-prod-metafields').html(meta.length ? meta.map((m, i) => `<tr class="lm-meta-row" data-idx="${i}" data-name="${escapeHtml(m.name || '')}">
            <th>${escapeHtml(m.name || '')}</th>
            <td class="lm-meta-value"><code style="white-space:pre-wrap;font-size:.78rem">${escapeHtml(m.value || '')}</code></td>
            <td class="text-end">${m.editable
                ? '<button type="button" class="lm-row-edit-btn lm-meta-edit-btn" title="Edit"><i class="fas fa-pen"></i></button>'
                : '<span class="lm-lock" title="From the Amazon / Main Store listing — read-only"><i class="fas fa-lock"></i></span>'}</td>
        </tr>`).join('') : '<tr><td colspan="3" class="text-muted">No metafields</td></tr>');

        const log = p.changelog || [];
        $('#lm-prod-changelog').html(log.length ? log.map(c => {
            const thumb = c.thumbnail
                ? `<img src="${escapeHtml(c.thumbnail)}" alt="" style="width:40px;height:40px;object-fit:contain;border:1px solid #e5e7eb;border-radius:4px">`
                : '<span class="lm-thumb-empty"><i class="fas fa-image"></i></span>';
            return `<tr>
                <td>${thumb}</td>
                <td>${escapeHtml(c.details || '')}</td>
                <td>${escapeHtml(c.changed_at || '—')}</td>
            </tr>`;
        }).join('') : '<tr><td colspan="3" class="text-muted">No changes logged yet.</td></tr>');
    }

    function fillProductModal(p) {
        currentProduct = p;
        currentProductSku = p.sku || '';
        setProductEditMode(false);
        $('#lm-prod-title').text(p.title || p.sku || 'Product');
        renderProductInfo(p);
        renderMasterContent(p.master_content || {});
        applySyncPrefs(p.sync_prefs);
        const images = p.images || p.amazon_images || [];
        if (p.hero_image && images[0] !== p.hero_image) {
            images.unshift(p.hero_image);
        }
        renderProductImages(images);
        renderProductListings(p);
        renderProductExtras(p);
        setProductPane('info');
    }

    function listingManagerProductUrl(sku, edit) {
        const url = new URL("{{ url('/listing-manager') }}", window.location.origin);
        url.searchParams.set('sku', String(sku || '').trim());
        if (edit) url.searchParams.set('edit', '1');
        return url.toString();
    }

    function openProductInNewTab(sku) {
        const s = String(sku || '').trim();
        if (!s) { toast('Missing SKU.', 'error'); return; }
        window.open(listingManagerProductUrl(s, true), '_blank', 'noopener');
    }

    function renderProductSnapshotNote(p) {
        const $note = $('#lm-prod-snapshot-note');
        const snap = p && p.snapshot;
        if (!snap) { $note.addClass('d-none').text(''); return; }
        let text;
        if (snap.from_store) {
            text = 'Stored listing data' + (snap.built_at_human ? ' · updated ' + snap.built_at_human : '');
            if (snap.refreshing) text += ' · refreshing from marketplaces in background';
        } else {
            text = 'Fetched live from Amazon / Main Store just now' + (snap.build_ms ? ' (' + (snap.build_ms / 1000).toFixed(1) + 's)' : '');
        }
        $note.removeClass('d-none').text(text);
    }

    function openProductModal(sku, pane, opts) {
        if (!sku) { toast('Missing SKU.', 'error'); return; }
        const refresh = !!(opts && opts.refresh);
        currentProductSku = sku;
        currentProduct = null;
        selectedTitleKey = null;
        $('#lm-prod-loading').removeClass('d-none').text(refresh ? 'Fetching latest data from Amz / Main Store…' : 'Loading product…');
        $('#lm-prod-content').addClass('d-none');
        $('#lm-prod-snapshot-note').addClass('d-none').text('');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('lmProductModal')).show();
        const params = { sku };
        if (refresh) params.refresh = 1;
        $.getJSON("{{ route('listing.manager.product') }}", params)
            .done(function (res) {
                if (!res || !res.success || !res.product) {
                    $('#lm-prod-loading').text(res?.message || 'Could not load product.');
                    return;
                }
                fillProductModal(res.product);
                renderProductSnapshotNote(res.product);
                if (pane) setProductPane(pane);
                if (opts && opts.edit) setProductEditMode(true);
                $('#lm-prod-loading').addClass('d-none');
                $('#lm-prod-content').removeClass('d-none');
            })
            .fail(function (xhr) {
                $('#lm-prod-loading').text(xhr.responseJSON?.message || 'Failed to load product.');
            });
    }

    function loadProductTypes() {
        $.getJSON("{{ route('listing.manager.product.types') }}", function (res) {
            const $sel = $('#lm-product-type');
            const cur = $sel.val();
            $sel.find('option:not(:first)').remove();
            (res.types || []).forEach(t => $sel.append(`<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`));
            $sel.val(cur || 'all');
        });
    }

    function syncImagesHidden() {
        $('#lc-images').val(editorImages.join('\n'));
    }

    function getDescriptionValue() {
        if (descMode === 'rich') {
            return String($('#lc-description-rich').html() || '').trim();
        }
        return String($('#lc-description').val() || '');
    }

    function setDescriptionValue(html) {
        $('#lc-description').val(html || '');
        $('#lc-description-rich').html(html || '');
        updateDescGutter();
        if (descMode === 'preview') {
            $('#lc-description-preview').html(html || '<p class="text-muted">Nothing to preview.</p>');
        }
    }

    function updateDescGutter() {
        const text = String($('#lc-description').val() || '');
        const lines = Math.max(1, text.split('\n').length);
        let html = '';
        for (let i = 1; i <= lines; i++) html += i + (i < lines ? '\n' : '');
        $('#lc-desc-gutter').text(html);
    }

    function setDescMode(mode) {
        if (mode === 'fullscreen') {
            $('#lc-desc-wrap').toggleClass('is-fullscreen');
            const $btn = $('#lc-desc-modes [data-desc-mode="fullscreen"] i');
            $btn.toggleClass('fa-expand', !$('#lc-desc-wrap').hasClass('is-fullscreen'));
            $btn.toggleClass('fa-compress', $('#lc-desc-wrap').hasClass('is-fullscreen'));
            return;
        }
        // Sync content between modes
        if (descMode === 'rich' && mode !== 'rich') {
            $('#lc-description').val($('#lc-description-rich').html() || '');
        } else if (descMode !== 'rich' && mode === 'rich') {
            $('#lc-description-rich').html($('#lc-description').val() || '');
        }
        descMode = mode;
        $('#lc-desc-modes [data-desc-mode="code"], #lc-desc-modes [data-desc-mode="preview"], #lc-desc-modes [data-desc-mode="rich"]').removeClass('active');
        $('#lc-desc-modes [data-desc-mode="' + mode + '"]').addClass('active');
        $('#lc-desc-code-row').toggle(mode === 'code');
        $('#lc-description-preview').toggle(mode === 'preview');
        $('#lc-description-rich').toggle(mode === 'rich');
        if (mode === 'preview') {
            $('#lc-description-preview').html(getDescriptionValue() || '<p class="text-muted">Nothing to preview. Click Optimize Description for eBay.</p>');
        }
        if (mode === 'code') updateDescGutter();
        $('#lc-switch-rich-btn').text(mode === 'rich' ? 'Switch to HTML Editor' : 'Switch to Rich Text Editor');
    }

    function isPlaceholderAmazonUrl(url) {
        // Broken ASIN placeholders like .../images/P/B0XXXX._AC_SL500_.jpg
        return /\/images\/P\/[A-Z0-9]{8,}/i.test(String(url || ''));
    }

    function sanitizeEditorImages(list) {
        if (typeof list === 'string') {
            const text = list.trim();
            if (!text) return [];
            try {
                const parsed = JSON.parse(text);
                if (Array.isArray(parsed)) list = parsed;
                else list = text.split(/\r?\n/);
            } catch (e) {
                list = text.split(/\r?\n/);
            }
        }
        return (list || []).map(u => String(u || '').trim())
            .filter(u => u && !isPlaceholderAmazonUrl(u))
            .filter((u, i, all) => all.indexOf(u) === i);
    }

    function renderImages() {
        editorImages = sanitizeEditorImages(editorImages);
        syncImagesHidden();
        const $grid = $('#lc-image-preview');
        if (!editorImages.length) {
            $grid.html('<div class="text-muted small">No images yet — click <strong>Load Images From Image Master</strong> or Upload.</div>');
            return;
        }
        $grid.html(editorImages.map((url, i) => `
            <div class="lc-image-card" data-url="${encodeURIComponent(url)}">
                <img src="${escapeHtml(url)}" alt="" loading="lazy"
                     onerror="this.style.display='none'; this.parentElement.classList.add('is-broken'); if(!this.parentElement.querySelector('.lc-img-fail')){ const s=document.createElement('span'); s.className='lc-img-fail'; s.textContent='Image failed to load'; this.parentElement.appendChild(s);}">
                ${i === 0 ? '<span class="primary-tag">Primary</span>' : ''}
                <button type="button" class="lc-img-del" title="Delete">&times;</button>
            </div>
        `).join(''));
        if (imageSortable) imageSortable.destroy();
        if (window.Sortable) {
            imageSortable = Sortable.create($grid[0], {
                animation: 150,
                ghostClass: 'sortable-ghost',
                onEnd: function () {
                    editorImages = $grid.find('.lc-image-card').map(function () {
                        try { return decodeURIComponent($(this).attr('data-url') || ''); } catch (e) { return ''; }
                    }).get().filter(Boolean);
                    dirty = true;
                    renderImages();
                }
            });
        }
    }

    function colorFromSku(sku) {
        const map = {
            RED: 'Red', BLK: 'Black', BLACK: 'Black', WHT: 'White', WHITE: 'White',
            BLU: 'Blue', BLUE: 'Blue', GRN: 'Green', GREEN: 'Green',
            YEL: 'Yellow', YELLOW: 'Yellow', SLV: 'Silver', SILVER: 'Silver',
            GLD: 'Gold', GOLD: 'Gold', PNK: 'Pink', PINK: 'Pink',
            ORG: 'Orange', ORANGE: 'Orange', GRY: 'Gray', GRAY: 'Gray',
            GREY: 'Gray', CLR: 'Clear', CLEAR: 'Clear', BRN: 'Brown',
            BROWN: 'Brown', PUR: 'Purple', PURPLE: 'Purple', CRM: 'Chrome',
            CHROME: 'Chrome', NAT: 'Natural', NATURAL: 'Natural'
        };
        const parts = String(sku || '').toUpperCase().split(/[\s\-_]+/).filter(Boolean);
        for (let i = parts.length - 1; i >= 0; i--) {
            if (map[parts[i]]) return map[parts[i]];
        }
        return 'Black';
    }

    // ---- Amazon: other fields the product type requires (entered before publish) ----
    let amzExtraFields = [];
    let amzExtraLoaded = false;
    let amzExtraType = '';
    let amzExtraSeq = 0;

    function amzHasValue(v) {
        if (Array.isArray(v)) return v.some(x => String(x).trim() !== '');
        return v !== undefined && v !== null && String(v).trim() !== '';
    }

    function savedAmzExtras() {
        const v = currentDraft && currentDraft.listing_details && currentDraft.listing_details.amazon_extra_attributes;
        return (v && typeof v === 'object' && !Array.isArray(v)) ? Object.assign({}, v) : {};
    }

    function collectAmzExtras() {
        if (!amzExtraLoaded) return savedAmzExtras();
        const out = {};
        $('#lc-amz-extra-fields [data-amz-key]').each(function () {
            const key = String($(this).attr('data-amz-key') || '');
            if (!key) return;
            let v;
            if ($(this).is('select[multiple]')) {
                v = ($(this).val() || []).filter(Boolean);
            } else if ($(this).is('textarea')) {
                v = String($(this).val() || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
            } else {
                v = String($(this).val() || '').trim();
            }
            if (amzHasValue(v)) out[key] = v;
        });
        return out;
    }

    function amzExtraFieldHtml(f, value) {
        const key = escapeHtml(f.key);
        const need = !!(f.required || f.from_error);
        const arr = Array.isArray(value) ? value.map(String) : (amzHasValue(value) ? [String(value)] : []);
        const enums = Array.isArray(f.enum) ? f.enum : [];
        const names = Array.isArray(f.enum_names) ? f.enum_names : [];
        let input;
        let col = 'col-md-6';
        if (f.type === 'boolean') {
            const cur = (arr[0] || '').toLowerCase();
            input = `<select class="form-select" data-amz-key="${key}"><option value="">Select…</option>`
                + `<option value="true"${cur === 'true' ? ' selected' : ''}>Yes</option>`
                + `<option value="false"${cur === 'false' ? ' selected' : ''}>No</option></select>`;
        } else if (enums.length) {
            const opts = enums.map((o, i) => {
                const sel = arr.includes(String(o)) ? ' selected' : '';
                return `<option value="${escapeHtml(o)}"${sel}>${escapeHtml(names[i] || o)}</option>`;
            }).join('');
            if (f.multi) {
                input = `<select class="form-select" multiple size="${Math.min(6, Math.max(3, enums.length))}" data-amz-key="${key}">${opts}</select>`
                    + '<div class="form-text">Hold Ctrl (Cmd) to pick more than one.</div>';
            } else {
                input = `<select class="form-select" data-amz-key="${key}"><option value="">Select…</option>${opts}</select>`;
            }
        } else if (f.multi) {
            col = 'col-md-12';
            input = `<textarea class="form-control" rows="3" data-amz-key="${key}" placeholder="One value per line (up to ${parseInt(f.max_items, 10) || 5})">${escapeHtml(arr.join('\n'))}</textarea>`;
        } else {
            const numeric = f.type === 'integer' || f.type === 'number';
            input = `<input class="form-control" data-amz-key="${key}" type="${numeric ? 'number' : 'text'}"${numeric ? ` step="${f.type === 'integer' ? '1' : 'any'}"` : ''}`
                + `${f.max_length ? ` maxlength="${parseInt(f.max_length, 10)}"` : ''} value="${escapeHtml(arr[0] || '')}">`;
        }
        const hint = f.description && !enums.length ? `<div class="form-text">${escapeHtml(f.description)}</div>` : '';
        return `<div class="${col}"><label class="form-label">${escapeHtml(f.title)}${need ? ' <span class="lc-req">*</span>' : ''}</label>${input}${hint}</div>`;
    }

    // Fields marked required (or named by the last failed publish) that have no value yet.
    function amzMissingExtras() {
        if (!amzExtraLoaded) return [];
        const extras = collectAmzExtras();
        return amzExtraFields.filter(f => (f.required || f.from_error) && !amzHasValue(extras[f.key]));
    }

    // Loads the fields Amazon requires for the product type. Values come from the draft, then from the Amz Data page.
    // Returns a promise that resolves when the section is drawn.
    function loadAmzExtras(force) {
        const done = $.Deferred();
        const isAmz = !!(currentDraft && currentDraft.editor && currentDraft.editor.amazon);
        $('#lc-amz-extra').toggleClass('d-none', !isAmz);
        if (!isAmz || !currentDraft || !currentDraft.id) {
            amzExtraLoaded = false;
            amzExtraFields = [];
            return done.resolve().promise();
        }
        const type = String($('#lc-amazon-product-type').val() || $('#lc-category-id').val() || '').trim().toUpperCase();
        $('#lc-amz-extra-type').text(type ? '(' + type + ')' : '');
        if (!/^[A-Z][A-Z0-9_]{1,119}$/.test(type)) {
            amzExtraLoaded = false;
            amzExtraFields = [];
            amzExtraType = '';
            $('#lc-amz-extra-fields').empty();
            $('#lc-amz-extra-status').text('Pick an Amazon product type (Product Type tab) to see the fields it requires.');
            return done.resolve().promise();
        }
        if (!force && amzExtraLoaded && type === amzExtraType) return done.resolve().promise();
        const keep = amzExtraLoaded ? collectAmzExtras() : savedAmzExtras();
        const seq = ++amzExtraSeq;
        $('#lc-amz-extra-status').text('Loading the fields Amazon requires for ' + type + '…');
        $.getJSON("{{ url('/listing-manager/drafts') }}/" + currentDraft.id + '/amazon-attributes', { product_type: type })
            .done(function (res) {
                if (seq !== amzExtraSeq) return done.resolve();
                if (!res || !res.success) {
                    amzExtraLoaded = false;
                    amzExtraFields = [];
                    $('#lc-amz-extra-fields').empty();
                    $('#lc-amz-extra-status').text((res && res.message) || 'Could not load the fields for this product type.');
                    refreshEditorUi(currentDraft);
                    return done.resolve();
                }
                const values = Object.assign({}, res.values || {}, keep);
                amzExtraFields = res.fields || [];
                amzExtraType = type;
                amzExtraLoaded = true;
                $('#lc-amz-extra-fields').html(amzExtraFields.map(f => amzExtraFieldHtml(f, values[f.key])).join(''));
                const fromAmz = (res.from_amz_data || []).filter(k => amzHasValue(values[k]) && !amzHasValue(keep[k])).length;
                let status = amzExtraFields.length
                    ? amzExtraFields.length + ' more field' + (amzExtraFields.length === 1 ? '' : 's') + ' required for ' + type + '. Fields marked * must be filled before you publish.'
                    : 'Amazon asks for no other fields for ' + type + '.';
                if (fromAmz) status += ' ' + fromAmz + ' filled from the Amz Data page.';
                if ((res.unsupported || []).length) {
                    status += ' Also required but not editable here: ' + res.unsupported.join(', ') + '.';
                }
                $('#lc-amz-extra-status').text(status);
                refreshEditorUi(currentDraft);
                done.resolve();
            })
            .fail(function () {
                if (seq === amzExtraSeq) {
                    amzExtraLoaded = false;
                    $('#lc-amz-extra-status').text('Could not load the fields for this product type.');
                }
                done.resolve();
            });
        return done.promise();
    }

    // Before publishing: read the fields again (Amz Data fills what it has). When something Amazon needs is still
    // blank, a pop-up asks for exactly those fields. Resolves true to carry on publishing, false to stop.
    function ensureAmzExtras() {
        const result = $.Deferred();
        if (!(currentDraft && currentDraft.editor && currentDraft.editor.amazon)) return result.resolve(true).promise();
        loadAmzExtras(true).always(function () {
            const missing = amzMissingExtras();
            if (!missing.length) {
                result.resolve(true);
                return;
            }
            const current = collectAmzExtras();
            $('#lc-amz-modal-fields').html(missing.map(f => amzExtraFieldHtml(f, current[f.key])).join(''));
            $('#lc-amz-modal-list').text(missing.map(f => f.title).join(', '));
            const $modal = $('#lcAmzExtraModal');
            // Keep it directly under <body>: inside the editor modal it would sit under the backdrop that is drawn
            // over the whole editor, which made the fields look greyed out and not editable.
            if (!$modal.parent().is('body')) $modal.appendTo('body');
            let confirmed = false;
            $modal.off('.amzx');
            $modal.on('click.amzx', '#lc-amz-modal-save', function () {
                let ok = true;
                $('#lc-amz-modal-fields [data-amz-key]').each(function () {
                    const key = String($(this).attr('data-amz-key'));
                    const field = missing.find(f => f.key === key);
                    let v;
                    if ($(this).is('select[multiple]')) v = ($(this).val() || []);
                    else v = String($(this).val() || '').trim();
                    if (field && !amzHasValue(v)) ok = false;
                    $(this).toggleClass('is-invalid', field && !amzHasValue(v));
                });
                if (!ok) {
                    toast('Fill every field marked * to publish.', 'error');
                    return;
                }
                $('#lc-amz-modal-fields [data-amz-key]').each(function () {
                    const key = String($(this).attr('data-amz-key'));
                    const $target = $('#lc-amz-extra-fields [data-amz-key="' + key.replace(/"/g, '\\"') + '"]');
                    const raw = $(this).is('select[multiple]') ? ($(this).val() || []) : String($(this).val() || '');
                    if ($target.is('textarea')) $target.val(Array.isArray(raw) ? raw.join('\n') : raw);
                    else $target.val(raw);
                });
                confirmed = true;
                dirty = true;
                bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
            });
            $modal.on('hidden.bs.modal.amzx', function () {
                $modal.off('.amzx');
                result.resolve(confirmed);
            });
            // The editor modal traps focus inside itself and would pull the cursor out of these fields.
            $modal.on('focusin.amzx', function (e) { e.stopPropagation(); });
            $modal.on('shown.bs.modal.amzx', function () {
                $('.modal-backdrop').last().css('z-index', 1085);
            });
            bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        });
        return result.promise();
    }

    function collectDetails() {
        if ($('.lc-mp-category-manual').is(':visible')) {
            $('#lc-category-id').val($('#lc-category-id-visible').val() || '');
            $('#lc-category-path-input').val($('#lc-category-path-visible').val() || '');
        }
        const images = editorImages.slice();
        const brand = ($('#lc-brand-id').val() || $('#lc-brand').val() || '5 Core').trim() || '5 Core';
        const manufacturer = ($('#lc-manufacturer').val() || $('#lc-manufacturer-specific').val() || '5 Core').trim() || '5 Core';
        const mpn = ($('#lc-sku').val() || '').trim();
        const upc = ($('#lc-upc').val() || $('#lc-upc-specific').val() || '').trim();
        const specifics = {
            Brand: brand,
            Manufacturer: manufacturer,
            MPN: mpn,
            UPC: upc,
            Type: $('#lc-spec-type').val() || '',
            'Speaker Size': $('#lc-spec-speaker').val() || '',
            'Voice Coil': $('#lc-spec-coil').val() || '',
            'RMS Power': $('#lc-spec-rms').val() || '',
        };
        return {
            description: getDescriptionValue(),
            allow_long_description: !!allowLongDesc,
            condition: $('#lc-topdawg-condition').val() || $('#lc-condition').val() || 'New',
            condition_description: $('#lc-condition-desc').val() || '',
            brand,
            manufacturer,
            mpn,
            upc,
            ean: $('#lc-ean').val() || '',
            isbn: $('#lc-isbn').val() || '',
            epid: $('#lc-epid').val() || '',
            primary_category_id: $('#lc-category-id').val() || '',
            primary_category_path: $('#lc-category-path-input').val() || '',
            secondary_category_id: $('#lc-secondary-category-id').val() || '',
            listing_format: $('input[name="lc-format"]:checked').val() || 'FixedPriceItem',
            duration: $('#lc-duration').val() || 'GTC',
            image_url: images[0] || '',
            images,
            item_specifics: specifics,
            location_city: $('#lc-location-city').val() || '',
            location_country: $('#lc-location-country').val() || '',
            location_postal_code: $('#lc-location-postal').val() || '',
            product_type: $('#lc-amazon-product-type').val() || $('#lc-category-id').val() || '',
            package_length: $('#lc-pkg-l').val() || '',
            package_width: $('#lc-pkg-w').val() || '',
            package_height: $('#lc-pkg-h').val() || '',
            package_weight_lb: $('#lc-pkg-lb').val() || '',
            package_weight_oz: $('#lc-pkg-oz').val() || '',
            shipping_policy_id: $('#lc-shipping-policy').val() || '',
            payment_policy_id: $('#lc-payment-policy').val() || '',
            return_policy_id: $('#lc-return-policy').val() || '',
            vat_percent: $('#lc-vat').val() || '',
            gallery_plus: $('#lc-gallery-plus').is(':checked'),
            best_offer: isEbay3Channel(currentDraft && currentDraft.channel) ? false : $('#lc-best-offer').is(':checked'),
            auto_relist: $('#lc-auto-relist').is(':checked'),
            private_listing: $('#lc-private-listing').is(':checked'),
            warehouse_id: $('#lc-warehouse-id').val() || '',
            make: '5 Core',
            model: ($('#lc-sku').val() || '').trim(),
            finish: $('#lc-reverb-finish').val() || '',
            year: $('#lc-reverb-year').val() || '',
            condition_name: $('#lc-reverb-condition').val()
                ? String($('#lc-reverb-condition option:selected').data('name') || $('#lc-reverb-condition option:selected').text() || '').trim() || 'Brand New'
                : 'Brand New',
            condition_uuid: $('#lc-reverb-condition').val() || '',
            category_uuid: $('#lc-category-id').val() || '',
            category_name: $('#lc-category-path-input').val() || '',
            upc_does_not_apply: $('#lc-upc-does-not-apply').is(':checked'),
            handmade: $('#lc-reverb-handmade').is(':checked'),
            offers_enabled: $('#lc-reverb-offers').is(':checked'),
            has_inventory: $('#lc-has-inventory').is(':checked'),
            local_pickup_only: $('#lc-reverb-local-pickup').is(':checked'),
            shipping_profile_id: $('#lc-reverb-shipping-profile').val() || '',
            shipping_rates: parseReverbShippingRates($('#lc-reverb-shipping-rates').val()),
            videos: parseReverbVideoList($('#lc-reverb-videos').val()),
            price_currency: $('#lc-price-currency').val() || 'USD',
            bullet_1: ($('#lc-bullets').val() || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean)[0] || '',
            bullet_2: ($('#lc-bullets').val() || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean)[1] || '',
            bullet_3: ($('#lc-bullets').val() || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean)[2] || '',
            bullet_4: ($('#lc-bullets').val() || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean)[3] || '',
            bullet_5: ($('#lc-bullets').val() || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean)[4] || '',
            color: ($('#lc-amazon-color').val() || '').trim() || colorFromSku(mpn),
            country_of_origin: ($('#lc-amazon-origin').val() || 'CN').trim(),
            dangerous_goods_regulations: ($('#lc-amazon-dgr').val() || 'not_applicable').trim(),
            amazon_extra_attributes: collectAmzExtras(),
            list_price: $('#lc-list-price').val() || $('#lc-price').val() || '',
            publish_mode: selectedPublishMode(),
            variation_skus: selectedVariationSkus(),
            parent_group: String($('#lc-parent-group').val() || (currentDraft && currentDraft.family && currentDraft.family.parent) || '').trim(),
            gender: $('#lc-topdawg-gender').val() || 'Unisex',
            age_group: $('#lc-topdawg-age').val() || 'Adults',
            pack_of: $('#lc-topdawg-pack').val() || 1,
            cost: $('#lc-topdawg-cost').val() || '',
            msrp: $('#lc-topdawg-msrp').val() || '',
            faire_tags: faireTags.slice(),
            wayfair_collection: $('#lc-wayfair-collection').val() || '',
            wayfair_map_price: $('#lc-wayfair-map').val() || '',
            wayfair_lead_time: $('#lc-wayfair-lead').val() || '',
            wayfair_box_count: $('#lc-wayfair-boxes').val() || '',
            wayfair_sioc: $('#lc-wayfair-sioc').is(':checked'),
            wayfair_answers: collectWayfairAnswers(),
            wayfair_required_ids: wayfairRequiredIds.slice(),
        };
    }

    let wayfairRequiredIds = [];
    let wayfairQuestionRows = [];

    function collectWayfairAnswers() {
        const out = {};
        $('#lc-wayfair-questions [data-wf-qid]').each(function () {
            const id = String($(this).attr('data-wf-qid') || '');
            if (!id) return;
            let value = '';
            if ($(this).is(':checkbox')) {
                const checked = [];
                $('#lc-wayfair-questions [data-wf-qid="' + id.replace(/"/g, '\\"') + '"]:checked').each(function () {
                    checked.push(String($(this).val() || ''));
                });
                value = checked.filter(Boolean).join('|');
            } else if ($(this).is(':radio')) {
                if (!$(this).is(':checked')) return;
                value = String($(this).val() || '');
            } else {
                value = String($(this).val() || '');
            }
            if (value !== '') out[id] = value;
        });
        return out;
    }

    function loadWayfairQuestions(classId, saved) {
        const id = isUsableWayfairClassId(classId) ? (parseInt(classId, 10) || 0) : 0;
        const $box = $('#lc-wayfair-questions');
        if (id <= 0) {
            wayfairRequiredIds = [];
            wayfairQuestionRows = [];
            $box.html('<div class="text-muted small">Select a class to load Wayfair questions.</div>');
            return;
        }
        $box.html('<div class="text-muted small">Loading Wayfair required fields…</div>');
        $.ajax({
            url: "{{ route('listing.manager.wayfair.questions') }}",
            method: 'GET',
            data: { class_id: id },
            dataType: 'json',
            timeout: 25000,
            success: function (res) {
                wayfairQuestionRows = res.questions || [];
                wayfairRequiredIds = res.required_ids || [];
                renderWayfairQuestions(saved || {});
            },
            error: function (xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Wayfair questions failed to load.';
                $box.html('<div class="text-danger small">' + escapeHtml(msg) + '</div>');
            }
        });
    }

    function renderWayfairQuestions(saved) {
        saved = saved || {};
        const $box = $('#lc-wayfair-questions');
        const rows = wayfairQuestionRows || [];
        if (!rows.length) {
            $box.html('<div class="text-muted small">No extra class questions for this class. Fill Color, origin, package, title, images, and price.</div>');
            return;
        }
        $box.html(rows.map(function (q) {
            if (q.group) {
                return '<div class="wf-q-group">' + escapeHtml(q.label || '') + '</div>';
            }
            const req = q.required ? ' <span class="lc-req">*</span>' : (q.recommended ? ' <span class="text-muted small">recommended</span>' : '');
            const help = q.help ? '<div class="wf-q-help">' + escapeHtml(q.help) + '</div>' : '';
            const current = String(saved[q.id] || '');
            let field = '';
            const options = Array.isArray(q.options) ? q.options.slice() : [];
            if (q.na && options.indexOf('Does Not Apply') < 0) options.push('Does Not Apply');
            if (q.unavailable && options.indexOf('Unavailable') < 0) options.push('Unavailable');
            if (options.length && q.multi) {
                field = options.map(function (opt) {
                    const checked = current.split('|').indexOf(opt) >= 0 ? ' checked' : '';
                    return '<label class="form-check"><input type="checkbox" class="form-check-input" data-wf-qid="' + escapeHtml(q.id) + '" value="' + escapeHtml(opt) + '"' + checked + '> ' + escapeHtml(opt) + '</label>';
                }).join('');
            } else if (options.length && (q.type === 'BOOLEAN' || options.length <= 6)) {
                field = options.map(function (opt) {
                    const checked = current === opt ? ' checked' : '';
                    return '<label class="form-check form-check-inline"><input type="radio" class="form-check-input" name="wfq-' + escapeHtml(q.id) + '" data-wf-qid="' + escapeHtml(q.id) + '" value="' + escapeHtml(opt) + '"' + checked + '> ' + escapeHtml(opt) + '</label>';
                }).join('');
            } else if (options.length) {
                field = '<select class="form-select" data-wf-qid="' + escapeHtml(q.id) + '"><option value="">Select</option>' +
                    options.map(function (opt) {
                        return '<option value="' + escapeHtml(opt) + '"' + (current === opt ? ' selected' : '') + '>' + escapeHtml(opt) + '</option>';
                    }).join('') + '</select>';
            } else {
                field = '<input class="form-control" data-wf-qid="' + escapeHtml(q.id) + '" value="' + escapeHtml(current) + '" placeholder="' + escapeHtml(q.label || '') + '">';
            }
            return '<div class="wf-q-row"><div class="wf-q-label">' + escapeHtml(q.label || q.id) + req + help + '</div><div>' + field + '</div></div>';
        }).join(''));
    }

    function renderFaireTags() {
        const $box = $('#lc-faire-tags');
        if (!$box.length) return;
        if (!faireTags.length) {
            $box.html('<span class="text-muted small">No organization tags yet.</span>');
            return;
        }
        $box.html(faireTags.map((tag, i) => (
            '<span class="lc-tag-chip">' + escapeHtml(tag)
            + ' <button type="button" class="lc-faire-tag-remove" data-i="' + i + '" aria-label="Remove tag">&times;</button></span>'
        )).join(''));
    }

    function addFaireTag(raw) {
        const tag = String(raw || '').trim().slice(0, 20);
        if (!tag) return;
        if (faireTags.some(t => t.toLowerCase() === tag.toLowerCase())) return;
        if (faireTags.length >= 250) {
            toast('Faire allows up to 250 organization tags.', 'error');
            return;
        }
        faireTags.push(tag);
        $('#lc-faire-tag-input').val('');
        renderFaireTags();
        dirty = true;
        refreshEditorUi(currentDraft);
    }

    function selectedPublishMode() {
        const checked = document.querySelector('input[name="lc-publish-mode"]:checked')
            || document.querySelector('input[name="lc-publish-mode-footer"]:checked');
        return String((checked && checked.value) || 'single').toLowerCase() === 'variation' ? 'variation' : 'single';
    }

    function setPublishMode(mode) {
        mode = mode === 'variation' ? 'variation' : 'single';
        $('input[name="lc-publish-mode"], input[name="lc-publish-mode-footer"]').each(function () {
            this.checked = this.value === mode;
        });
        updatePublishModeUi();
    }

    function selectedVariationSkus() {
        const currentSku = String($('#lc-sku').val() || (currentDraft && currentDraft.sku) || '').trim();
        const picked = [];
        const seen = {};
        $('#lc-family-rows input.lc-var-sku:checked').each(function () {
            const sku = String($(this).val() || '').trim();
            const key = sku.toUpperCase();
            if (!sku || seen[key]) return;
            seen[key] = true;
            picked.push(sku);
        });
        if (currentSku && !seen[currentSku.toUpperCase()]) {
            picked.unshift(currentSku);
        }
        return picked.length ? picked : (currentSku ? [currentSku] : []);
    }

    function updatePublishModeUi() {
        const listed = !!(currentDraft && currentDraft.status === 'listed');
        const canVary = canPublishVariation();
        let mode = selectedPublishMode();
        if (!canVary && mode === 'variation') {
            $('input[name="lc-publish-mode"], input[name="lc-publish-mode-footer"]').each(function () {
                this.checked = this.value === 'single';
            });
            mode = 'single';
        }
        const isVariation = mode === 'variation';
        $('#lc-family-table').toggleClass('lm-family-single', !isVariation);
        $('input[name="lc-publish-mode"][value="variation"], input[name="lc-publish-mode-footer"][value="variation"]')
            .prop('disabled', listed || !canVary);
        const parent = String($('#lc-parent-group').val() || $('#lc-family-parent').text() || '—').trim() || '—';
        if (isVariation) {
            $('#lc-family-help').html('This listing publishes under parent <code id="lc-family-parent">' + escapeHtml(parent) + '</code>. All checked child SKUs go on one variation listing. Uncheck a SKU only if you do not want it on this listing.');
        } else {
            $('#lc-family-help').html('This SKU belongs to parent <code id="lc-family-parent">' + escapeHtml(parent) + '</code>. Single listing publishes only this SKU. Choose Variation listing to publish the selected parent with its children.');
        }
    }

    function canPublishVariation() {
        const family = (currentDraft && currentDraft.family) || {};
        const kids = (currentDraft && currentDraft.variations && currentDraft.variations.length)
            ? currentDraft.variations
            : (family.children || []);
        if (kids.length > 1) return true;
        return $('#lc-family-rows tr').filter(function () {
            return $(this).find('td').length > 1;
        }).length > 1;
    }

    function applyMasterPayload(res) {
        if (res.draft) currentDraft = res.draft;
        if (res.title) $('#lc-title').val(res.title);
        if (res.description) {
            setDescriptionValue(res.description);
            setDescMode('preview');
        }
        if (Array.isArray(res.images) && res.images.length) {
            editorImages = sanitizeEditorImages(res.images);
        }
        if (Array.isArray(res.videos) && res.videos.length) {
            $('#lc-reverb-videos').val(res.videos.join('\n'));
        }
        if (Array.isArray(res.bullets) && res.bullets.length) {
            $('#lc-bullets').val(res.bullets.join('\n'));
        }
        if (res.upc) $('#lc-upc, #lc-upc-specific').val(res.upc);
        $('#lc-brand, #lc-brand-id').val('5 Core');
        $('#lc-manufacturer, #lc-manufacturer-specific').val('5 Core');
        $('#lc-mpn').val(($('#lc-sku').val() || '').trim());
        $('#lc-reverb-make').val('5 Core');
        $('#lc-reverb-model').val(($('#lc-sku').val() || '').trim());
        if (res.price != null && res.price !== '') $('#lc-price').val(res.price);
        if (res.quantity != null && res.quantity !== '') $('#lc-qty').val(res.quantity);
        if (res.finish) $('#lc-reverb-finish').val(res.finish);
        if (res.year) $('#lc-reverb-year').val(res.year);
        fillReverbConditions([], res.condition_name || 'Brand New');
        if (res.shipping_profile_id) $('#lc-reverb-shipping-profile').val(res.shipping_profile_id);
        if (res.package_length != null) $('#lc-pkg-l').val(res.package_length);
        if (res.package_width != null) $('#lc-pkg-w').val(res.package_width);
        if (res.package_height != null) $('#lc-pkg-h').val(res.package_height);
        if (res.package_weight_lb != null) $('#lc-pkg-lb').val(res.package_weight_lb);
        if (res.package_weight_oz != null) $('#lc-pkg-oz').val(res.package_weight_oz);
        dirty = true;
        refreshEditorUi(currentDraft);
    }

    function parseReverbVideoList(raw) {
        return String(raw || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
    }

    function parseReverbShippingRates(raw) {
        const text = String(raw || '').trim();
        if (!text) return [];
        try {
            const parsed = JSON.parse(text);
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function clientReady() {
        const d = collectDetails();
        const title = String($('#lc-title').val() || '').trim();
        const desc = String(getDescriptionValue() || d.description || '').trim();
        const price = parseFloat($('#lc-price').val());
        const qty = $('#lc-qty').val();
        const errors = { identifiers: [], title: [], images: [], pricing: [], category: [], policies: [] };
        if (!title) errors.title.push('Title');
        else if (title.length > titleLimit) errors.title.push('Title length');
        if (!desc) errors.title.push('Description');
        else if (desc.length > descLimit && !allowLongDesc) errors.title.push('Description length');
        if (!d.images.length) errors.images.push('Images');
        if (!(price > 0)) errors.pricing.push('Price');
        if (qty === '' || qty === null) errors.pricing.push('Quantity');
        const channel = String((currentDraft && currentDraft.channel) || '').toLowerCase();
        const isEbay = /ebay/.test(channel);
        if (isEbay) {
            if (!/^\d+$/.test(String(d.primary_category_id || ''))) errors.category.push('Category');
            if (!d.condition) errors.category.push('Condition');
            if (!isEbay1Channel(channel) && !isEbay3Channel(channel)) {
                if (!d.shipping_policy_id) errors.policies.push('Shipping');
                if (!d.payment_policy_id) errors.policies.push('Payment');
                if (!d.return_policy_id) errors.policies.push('Return');
            }
            if (!d.location_country) errors.policies.push('Country');
            if (!d.location_postal_code) errors.policies.push('Postal');
        }
        const isTiktok = /tiktok/.test(channel);
        const isTemu = /temu/.test(channel);
        const isNewegg = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'newegg') || /newegg/.test(channel);
        const isMirakl = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'mirakl')
            || /macy|best ?buy|purchasing/.test(channel);
        const isReverb = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'reverb') || /reverb/.test(channel);
        if (isReverb) {
            if (!d.primary_category_id) errors.category.push('Category');
            if (!String(d.make || '').trim()) errors.category.push('Make');
            if (!String(d.model || '').trim()) errors.category.push('Model');
            if (!String(d.condition_name || '').trim() && !String(d.condition_uuid || '').trim()) errors.category.push('Condition');
            const hasShip = String(d.shipping_profile_id || '').trim()
                || (Array.isArray(d.shipping_rates) && d.shipping_rates.length)
                || !!d.local_pickup_only;
            if (!hasShip) errors.policies.push('Shipping');
        }
        const isAmazon = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'amazon') || channel === 'amazon';
        if (isAmazon) {
            const ptype = String(d.product_type || d.category || '').trim();
            if (!ptype || /^\d+$/.test(ptype)) errors.category.push('Product Type');
            if (!(parseFloat(d.package_length) > 0) || !(parseFloat(d.package_width) > 0) || !(parseFloat(d.package_height) > 0)) {
                errors.policies.push('Dimensions');
            }
            if (!((parseFloat(d.package_weight_lb) || 0) + ((parseFloat(d.package_weight_oz) || 0) / 16) > 0)) {
                errors.policies.push('Weight');
            }
            const bullets = [d.bullet_1, d.bullet_2, d.bullet_3, d.bullet_4, d.bullet_5].filter(b => String(b || '').trim());
            if (!bullets.length) errors.title.push('Bullet Point');
            if (!String(d.color || '').trim()) errors.identifiers.push('Color');
            if (!String(d.country_of_origin || '').trim()) errors.identifiers.push('Country of Origin');
            if (!String(d.dangerous_goods_regulations || '').trim()) errors.identifiers.push('Dangerous Goods');
            if (!(parseFloat(d.list_price) > 0) && !(price > 0)) errors.pricing.push('List Price');
        }
        if (isNewegg) {
            if (!d.primary_category_id || !/^\d+$/.test(String(d.primary_category_id))) errors.category.push('Category');
        }
        if (isMirakl && !String(d.primary_category_id || '').trim()) {
            errors.category.push('Category');
        }
        const isTopdawg = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'topdawg') || /topdawg/.test(channel);
        if (isTopdawg && !String(d.primary_category_id || d.primary_category_path || '').trim()) {
            errors.category.push('Category');
        }
        if (isTopdawg) {
            if (!(parseFloat(d.package_length) > 0) || !(parseFloat(d.package_width) > 0) || !(parseFloat(d.package_height) > 0)) {
                errors.policies.push('Dimensions');
            }
            if (!((parseFloat(d.package_weight_lb) || 0) + ((parseFloat(d.package_weight_oz) || 0) / 16) > 0)) {
                errors.policies.push('Weight');
            }
        }
        const isShein = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'shein') || /shein/.test(channel);
        if (isShein && (!d.primary_category_id || !/^\d+$/.test(String(d.primary_category_id)))) {
            errors.category.push('Category');
        }
        const isAliexpress = ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'aliexpress') || /aliexpress/.test(channel);
        if (isAliexpress && (!d.primary_category_id || !/^\d+$/.test(String(d.primary_category_id)))) {
            errors.category.push('Category');
        }
        const isFaire = ((currentDraft && currentDraft.editor && currentDraft.editor.faire) || ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'faire') || /faire/.test(channel));
        if (isFaire && !d.primary_category_id) errors.category.push('Product Type');
        const isWayfair = ((currentDraft && currentDraft.editor && currentDraft.editor.wayfair) || ((currentDraft && currentDraft.editor && currentDraft.editor.family) === 'wayfair') || /wayfair/.test(channel));
        if (isWayfair) {
            if (!d.primary_category_id || !/^\d+$/.test(String(d.primary_category_id))) errors.category.push('Class');
            if (!String(d.color || '').trim()) errors.identifiers.push('Color');
            if (!String(d.country_of_origin || '').trim()) errors.identifiers.push('Country of Origin');
            if (!(parseFloat(d.package_length) > 0) || !(parseFloat(d.package_width) > 0) || !(parseFloat(d.package_height) > 0)) {
                errors.policies.push('Dimensions');
            }
            if (!((parseFloat(d.package_weight_lb) || 0) + ((parseFloat(d.package_weight_oz) || 0) / 16) > 0)) {
                errors.policies.push('Weight');
            }
            const answers = d.wayfair_answers || {};
            const missingQ = (d.wayfair_required_ids || []).some(function (qid) {
                return !String(answers[qid] || '').trim();
            });
            if (missingQ) errors.category.push('Class questions');
        }
        if (isTiktok || isTemu) {
            if (!d.primary_category_id) errors.category.push('Category');
            else if (isTiktok && !/^\d+$/.test(String(d.primary_category_id))) errors.category.push('Category');
            if (!String(d.package_weight_lb || '').trim() && !String(d.package_weight_oz || '').trim()) {
                errors.policies.push('Weight');
            } else if (!((parseFloat(d.package_weight_lb) || 0) + ((parseFloat(d.package_weight_oz) || 0) / 16) > 0)) {
                errors.policies.push('Weight');
            }
        }
        return errors;
    }

    function refreshEditorUi(serverDraft) {
        const title = String($('#lc-title').val() || '');
        const desc = getDescriptionValue();
        $('#lc-title-count')
            .text(`Characters: ${title.length}/${titleLimit}`)
            .toggleClass('lc-char-warn', title.length > titleLimit)
            .toggleClass('lc-char-ok', title.length <= titleLimit);
        $('#lc-desc-count')
            .text(`Characters: ${desc.length}/${descLimit}`)
            .toggleClass('lc-char-warn', desc.length > descLimit)
            .toggleClass('lc-char-ok', desc.length <= descLimit);
        if (desc.length > descLimit) {
            $('#lc-desc-over').show();
            $('#lc-desc-over-msg').text(allowLongDesc
                ? `Over the ${descLimit.toLocaleString()} character limit — allowed for this listing.`
                : `Description is over the ${descLimit.toLocaleString()} character limit (${desc.length.toLocaleString()}).`);
            $('#lc-desc-proceed-btn').toggle(!allowLongDesc);
        } else {
            $('#lc-desc-over').hide();
        }
        updateDescGutter();

        renderImages();

        const path = $('#lc-category-path-input').val() || '';
        const catId = String($('#lc-category-id').val() || '').trim();
        $('#lc-category-path').text(path || (catId ? catId : 'Select a category'));
        $('#lc-category-id-chip').text(catId ? ((/^\d+$/.test(catId) ? ('ID '+catId) : catId)) : '');
        $('#lc-category-suggested').toggle(!!path);

        const err = clientReady();
        const tabMap = { identifiers: 'identifiers', title: 'title', images: 'images', pricing: 'pricing', category: 'category', policies: 'policies' };
        $('#lc-tabs .lc-tab').each(function () {
            const pane = $(this).data('pane');
            $(this).find('.lc-err').remove();
            const key = Object.keys(tabMap).find(k => tabMap[k] === pane);
            if (key && err[key] && err[key].length) $(this).append('<span class="lc-err">!</span>');
        });

        const family = (serverDraft && serverDraft.editor && serverDraft.editor.family) || '';
        const banners = [];
        if (err.identifiers && err.identifiers.length) banners.push(['danger', 'Product Identifiers tab is missing required information. Please fill in those required fields.']);
        if (err.category.length) banners.push(['danger', (family === 'amazon' ? 'Product Type' : (family === 'tiktok' ? 'TikTok Category' : (family === 'temu' ? 'Temu Category' : (family === 'newegg' ? 'Newegg Category' : (family === 'reverb' ? 'Reverb Details' : (family === 'wayfair' ? 'Wayfair Class' : (family === 'faire' ? 'Product Type' : 'Category'))))))) + ' tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'ebay') banners.push(['danger', 'Business Policies tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'tiktok') banners.push(['danger', 'Warehouse & Package tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'temu') banners.push(['danger', 'Package tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'reverb') banners.push(['danger', 'Shipping & Package tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'amazon') banners.push(['danger', 'Packaging tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'wayfair') banners.push(['danger', 'Package tab is missing required information. Please fill in those required fields.']);
        if (err.policies.length && family === 'topdawg') banners.push(['danger', 'Package tab is missing required information. Please fill in those required fields.']);
        if (err.title.length) banners.push(['danger', 'Title & Description tab is missing required information. Please fill in those required fields.']);
        if (err.images.length) banners.push(['danger', 'Images tab is missing required information. Please fill in those required fields.']);
        if (err.pricing.length) banners.push(['danger', 'Price & Stock tab is missing required information. Please fill in those required fields.']);
        if (family === 'amazon') {
            const amzBlank = amzMissingExtras();
            if (amzBlank.length) {
                banners.push(['warn', `Amazon also needs: ${amzBlank.map(f => f.title).join(', ')}. Fill them on the Product Identifiers tab, or a pop-up will ask when you publish.`]);
            }
        }
        if (serverDraft && serverDraft.status === 'queued') {
            banners.push(['warn', `Publishing to ${(serverDraft.channel || 'the marketplace')} in the background. This row updates automatically when the marketplace import finishes.`]);
        } else if (serverDraft && serverDraft.status === 'failed' && serverDraft.last_error) {
            banners.push(['danger', `Last publish failed — ${serverDraft.last_error}`]);
        }
        if (!(serverDraft && serverDraft.status === 'listed')) {
            const ch = escapeHtml((serverDraft && serverDraft.channel) || 'channel');
            banners.push(['info', `This is a draft listing and not yet published to ${ch}.`]);
        }
        if (family === 'ebay' && !String($('#lc-shipping-policy').val() || '').trim()) {
            banners.push(['warn', 'To use business policies, your account must be authorized by eBay. Click Refresh list of policies after creating them on eBay.']);
        }
        $('#lc-banners').html(banners.map(([t, m]) => `<div class="lc-banner lc-banner-${t}">${escapeHtml(m)}</div>`).join(''));

        const catOk = catId !== '' && ((family !== 'tiktok' && family !== 'shein' && family !== 'aliexpress') || /^\d+$/.test(catId));
        $('#lc-category-id-warn').toggleClass('d-none', !['ebay', 'tiktok', 'temu', 'reverb', 'newegg', 'faire', 'wayfair', 'mirakl', 'topdawg', 'shein', 'aliexpress'].includes(family) || catOk);
        $('#lc-reverb-condition-warn').toggleClass('d-none', family !== 'reverb' || !!$('#lc-reverb-condition').val());
        $('#lc-condition-warn').toggleClass('d-none', family !== 'ebay' || !!$('#lc-condition').val());
        $('#lc-shipping-warn').toggle(family === 'ebay' && !$('#lc-shipping-policy').val());
        $('#lc-payment-warn').toggle(family === 'ebay' && !$('#lc-payment-policy').val());
        $('#lc-return-warn').toggle(family === 'ebay' && !$('#lc-return-policy').val());

        const ready = !Object.values(err).some(a => a.length);
        const listed = serverDraft && serverDraft.status === 'listed';
        const savedMode = String((serverDraft && serverDraft.listing_details && serverDraft.listing_details.publish_mode) || '').toLowerCase();
        const canRelistVariation = !!listed && canPublishVariation() && savedMode !== 'variation';
        $('input[name="lc-publish-mode"], input[name="lc-publish-mode-footer"]').prop('disabled', !!listed && !canRelistVariation);
        $('input[name="lc-publish-mode"][value="variation"], input[name="lc-publish-mode-footer"][value="variation"]')
            .prop('disabled', (!!listed && !canRelistVariation) || !canPublishVariation());
        $('#lc-publish-btn, #lc-save-close-btn, #lc-save-btn').prop('disabled', !!listed && !canRelistVariation);
        if (!ready) $('#lc-publish-btn').prop('disabled', true);
        if (listed && !canRelistVariation) {
            $('#lc-publish-btn').prop('disabled', true).html('<i class="fas fa-check me-1"></i>Published');
        } else if (listed && canRelistVariation) {
            $('#lc-publish-btn').html('<i class="fas fa-layer-group me-1"></i>Publish as variation listing');
        } else {
            const ch = (serverDraft && serverDraft.channel) ? ` to ${serverDraft.channel}` : '';
            $('#lc-publish-btn').html(`<i class="fas fa-cloud-upload-alt me-1"></i>Save &amp; Publish${ch ? escapeHtml(ch) : ''}`);
        }
        renderFamilyRows(serverDraft);
    }

    function fillPolicySelect($el, rows, selected) {
        const opts = ['<option value="">Please select</option>'].concat(
            (rows || []).map(r => {
                const id = String(r.id || '');
                const name = String(r.name || id);
                const label = name.includes(id) ? name : `${name} (${id})`;
                return `<option value="${escapeHtml(id)}" ${selected && String(selected) === id ? 'selected' : ''}>${escapeHtml(label)}</option>`;
            })
        );
        $el.html(opts.join(''));
        if (selected) $el.val(String(selected));
    }

    function isEbay3Channel(channel) {
        const key = String(channel || '').toLowerCase().replace(/[\s\-_&/]/g, '');
        return key === 'ebay3' || key === 'ebaythree';
    }

    function isEbay1Channel(channel) {
        const key = String(channel || '').toLowerCase().replace(/[\s\-_&/]/g, '');
        return key === 'ebay' || key === 'ebay1' || key === 'ebayone';
    }

    function pickLivePolicyId(list, selected, fallback) {
        const ids = (list || []).map(r => String(r.id || ''));
        if (selected && ids.includes(String(selected))) return String(selected);
        if (fallback && ids.includes(String(fallback))) return String(fallback);
        return ids[0] || '';
    }

    function loadPolicies(selected) {
        const channel = (currentDraft && currentDraft.channel) || '';
        return $.getJSON("{{ route('listing.manager.ebay.policies') }}", { channel }).then(function (res) {
            policyDefaults = res.defaults || {};
            const sel = selected || {};
            const useLivePolicies = isEbay1Channel(channel) || isEbay3Channel(channel);
            const shippingSel = useLivePolicies
                ? pickLivePolicyId(res.shipping || [], sel.shipping_policy_id, policyDefaults.shipping_policy_id)
                : (sel.shipping_policy_id || policyDefaults.shipping_policy_id);
            const paymentSel = useLivePolicies
                ? pickLivePolicyId(res.payment || [], sel.payment_policy_id, policyDefaults.payment_policy_id)
                : (sel.payment_policy_id || policyDefaults.payment_policy_id);
            const returnSel = useLivePolicies
                ? pickLivePolicyId(res.return || [], sel.return_policy_id, policyDefaults.return_policy_id)
                : (sel.return_policy_id || policyDefaults.return_policy_id);
            fillPolicySelect($('#lc-shipping-policy'), res.shipping || [], shippingSel);
            fillPolicySelect($('#lc-payment-policy'), res.payment || [], paymentSel);
            fillPolicySelect($('#lc-return-policy'), res.return || [], returnSel);
            if (isEbay3Channel(channel)) {
                $('#lc-best-offer').prop('checked', false);
            }
            return res;
        }).fail(function () {
            if (isEbay1Channel(channel) || isEbay3Channel(channel)) {
                fillPolicySelect($('#lc-shipping-policy'), [], selected?.shipping_policy_id);
                fillPolicySelect($('#lc-payment-policy'), [], selected?.payment_policy_id);
                fillPolicySelect($('#lc-return-policy'), [], selected?.return_policy_id);
                if (isEbay3Channel(channel)) {
                    $('#lc-best-offer').prop('checked', false);
                }
                return;
            }
            fillPolicySelect($('#lc-shipping-policy'), [], selected?.shipping_policy_id);
            fillPolicySelect($('#lc-payment-policy'), [{ id: '307554145021', name: 'eBay Managed Payments (307554145021)' }], selected?.payment_policy_id || '307554145021');
            fillPolicySelect($('#lc-return-policy'), [{ id: '329818346021', name: '30 days money back (329818346021)' }], selected?.return_policy_id || '329818346021');
        });
    }

    function fillReverbConditions(rows, selected) {
        const $el = $('#lc-reverb-condition');
        if (!$el.length) return;
        const current = selected
            || $el.val()
            || (currentDraft && currentDraft.listing_details && (currentDraft.listing_details.condition_uuid || currentDraft.listing_details.condition_name))
            || '';
        if (Array.isArray(rows) && rows.length) {
            const opts = ['<option value="">Please select</option>'];
            rows.forEach(function (r) {
                const id = String(r.id || r.name || '');
                const name = String(r.name || id);
                opts.push('<option value="' + escapeHtml(id) + '" data-name="' + escapeHtml(name) + '">' + escapeHtml(name) + '</option>');
            });
            $el.html(opts.join(''));
        }
        if (!current) return;
        const match = $el.find('option').filter(function () {
            const name = String($(this).data('name') || $(this).text() || '').toLowerCase();
            return this.value === String(current) || name === String(current).toLowerCase();
        }).first();
        if (match.length) {
            $el.val(match.val());
        } else if (!$el.find('option[value="' + String(current).replace(/"/g, '') + '"]').length) {
            $el.append('<option value="' + escapeHtml(String(current)) + '" data-name="' + escapeHtml(String(current)) + '" selected>' + escapeHtml(String(current)) + '</option>');
        }
    }

    let wayfairPickerState = { groups: [], classes: [], selectedGroup: '' };

    function wayfairEmptyDefinition() {
        return '<div class="wf-def-empty"><i class="fas fa-couch"></i><div>Choose a product class from the list to see its definition and example images.</div></div>';
    }

    function renderWayfairSelectedChip() {
        const id = String($('#lc-category-id').val() || '').trim();
        const name = String($('#lc-category-path-input').val() || '').replace(/\s+\(\d+\)$/, '').trim();
        if (!name && !id) {
            $('#wf-selected-count').text('0');
            $('#wf-selected-chips').html('');
            return;
        }
        $('#wf-selected-count').text('1');
        const chip = name || ('Class ' + id);
        $('#wf-selected-chips').html(
            '<span class="wf-chip">' + escapeHtml(chip) +
            ' <button type="button" id="wf-clear-class" aria-label="Clear class">&times;</button></span>'
        );
    }

    function renderWayfairClassPicker(res) {
        const groups = Array.isArray(res.groups) ? res.groups : [];
        const classes = Array.isArray(res.classes) ? res.classes : (res.categories || []);
        wayfairPickerState.groups = groups;
        wayfairPickerState.classes = classes;
        const selectedId = String($('#lc-category-id').val() || '').trim();
        const selectedName = String($('#lc-category-path-input').val() || '').replace(/\s+\(\d+\)$/, '').trim().toLowerCase();
        $('#wf-cat-count').text('(' + groups.length + ')');
        $('#wf-categories').html(groups.map(g => {
            const active = wayfairPickerState.selectedGroup && g.name === wayfairPickerState.selectedGroup ? ' is-active' : '';
            return '<button type="button" class="wf-row wf-group-row' + active + '" data-group="' + escapeHtml(g.name) + '">' +
                escapeHtml(g.name) + '</button>';
        }).join(''));
        if (!classes.length) {
            $('#wf-classes').html('<div class="text-muted small p-3">No matching classes.</div>');
        } else {
            $('#wf-classes').html(classes.map(r => {
                const id = String(r.id || '');
                const name = String(r.name || r.path || '');
                const active = (id && id === selectedId) || (!id && name.toLowerCase() === selectedName) ? ' is-active' : '';
                const checked = active ? ' checked' : '';
                return '<button type="button" class="wf-row wf-class-row' + active + '" data-id="' + escapeHtml(id) +
                    '" data-name="' + escapeHtml(name) + '">' +
                    '<span>' + escapeHtml(name) + '</span>' +
                    '<input type="radio" class="wf-radio" tabindex="-1"' + checked + '></button>';
            }).join(''));
        }
        const selected = classes.find(r => (String(r.id || '') && String(r.id) === selectedId) || String(r.name || '').toLowerCase() === selectedName);
        if (selected && selected.definition) {
            $('#wf-definition').text(selected.definition);
        } else if (!$('#wf-definition').text().trim()) {
            $('#wf-definition').html(wayfairEmptyDefinition());
        }
        renderWayfairSelectedChip();
    }

    function isUsableWayfairClassId(id) {
        const raw = String(id || '').trim();
        const browse = ['416547', '431590', '416504', '1868409', '1780385', '1773657', '414585'];
        return /^\d{2,}$/.test(raw) && browse.indexOf(raw) < 0;
    }

    function applyWayfairClass(row, opts) {
        const id = isUsableWayfairClassId((row && row.id) || '') ? String(row.id).trim() : '';
        const name = String((row && row.name) || '').trim();
        const path = String((row && row.path) || (id ? (name + ' (' + id + ')') : name)).trim();
        $('#lc-category-id').val(id);
        $('#lc-category-path-input').val(path);
        $('#lc-category-id-visible').val(id);
        $('#lc-category-path-visible').val(path);
        if (row && row.definition) {
            $('#wf-definition').text(row.definition);
        }
        $('#lc-wayfair-class-id').val(id);
        $('#wf-class-id-help').addClass('d-none').text('');
        renderWayfairSelectedChip();
        if (id) {
            loadWayfairQuestions(id, collectWayfairAnswers());
        }
        if (!id && name && !(opts && opts.resolved)) {
            $('#lc-wayfair-questions').html('<div class="text-muted small">Loading Wayfair product form…</div>');
            const sku = String($('#lc-sku').val() || (currentDraft && currentDraft.sku) || '').trim();
            $.ajax({
                url: "{{ route('listing.manager.wayfair.resolve-class') }}",
                method: 'GET',
                data: { name, sku },
                dataType: 'json',
                timeout: 25000,
                success: function (res) {
                    if (res && res.id) {
                        applyWayfairClass(Object.assign({}, row, res), { resolved: true });
                    } else if (!(opts && opts.retry)) {
                        applyWayfairClass(row, { resolved: false, retry: true });
                    } else {
                        $('#lc-wayfair-questions').html('<div class="text-muted small">Class selected. Fill Color, origin, package, title, images, and price.</div>');
                    }
                },
                error: function () {
                    if (!(opts && opts.retry)) {
                        applyWayfairClass(row, { resolved: false, retry: true });
                    } else {
                        $('#lc-wayfair-questions').html('<div class="text-muted small">Class selected. Fill Color, origin, package, title, images, and price.</div>');
                    }
                }
            });
        }
        dirty = true;
        refreshEditorUi(currentDraft);
    }

    function editorFamilyFromChannel(channel, fallback) {
        const ch = String(channel || '').toLowerCase().replace(/[\s\-_&./']/g, '');
        if (ch.includes('alibaba')) return 'alibaba';
        if (ch.includes('aliexpress') || ch === 'ae' || ch === 'ali') return 'aliexpress';
        if (ch.includes('shein')) return 'shein';
        if (ch.includes('newegg')) return 'newegg';
        if (ch.includes('tiktok')) return 'tiktok';
        if (ch.includes('temu')) return 'temu';
        if (ch.includes('ebay')) return 'ebay';
        if (ch.includes('reverb')) return 'reverb';
        if (ch.includes('amazon')) return 'amazon';
        if (ch.includes('faire')) return 'faire';
        if (ch.includes('wayfair')) return 'wayfair';
        if (ch.includes('topdawg')) return 'topdawg';
        if (ch.includes('macy') || ch.includes('bestbuy') || ch.includes('purchasing')) return 'mirakl';
        return fallback || 'default';
    }

    function isEbayNumericCategory(id) {
        return /^\d+$/.test(String(id || '').trim());
    }

    function searchCategories(q, opts) {
        const $box = $('#lc-category-results');
        const channel = (currentDraft && currentDraft.channel) || '';
        let family = (currentDraft && currentDraft.editor && currentDraft.editor.family) || '';
        if (!family || family === 'default') {
            family = editorFamilyFromChannel(channel, family);
        }
        const title = String($('#lc-title').val() || (currentDraft && currentDraft.title) || '').trim();
        if (family !== 'tiktok' && family !== 'reverb' && family !== 'amazon' && family !== 'temu' && family !== 'newegg' && family !== 'faire' && family !== 'wayfair' && family !== 'mirakl' && family !== 'topdawg' && family !== 'shein' && family !== 'aliexpress' && (!q || q.length < 2)) {
            $box.html('<div class="text-muted small p-3">Type a keyword to search marketplace categories.</div>');
            return;
        }
        if (family === 'tiktok' && !q && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword such as speaker, or keep the product title to load TikTok suggestions.</div>');
            return;
        }
        if (family === 'amazon' && (!q || q.length < 2) && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword such as light stand to load Amazon product types.</div>');
            return;
        }
        if (family === 'temu' && (!q || q.length < 2) && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword such as light stand to load Temu category suggestions.</div>');
            return;
        }
        if (family === 'newegg' && (!q || q.length < 2) && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword such as speaker or stand to load Newegg Seller Portal subcategories.</div>');
            return;
        }
        if (family === 'mirakl' && (!q || q.length < 2) && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword to search this marketplace category, or type a category code.</div>');
            return;
        }
        if (family === 'topdawg' && (!q || q.length < 2) && !title) {
            q = '';
        }
        if (family === 'shein' && (!q || q.length < 2) && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword such as light stand to load Shein category suggestions.</div>');
            return;
        }
        if (family === 'aliexpress' && (!q || q.length < 2) && !title) {
            $box.html('<div class="text-muted small p-3">Type a keyword such as light stand to load AliExpress category suggestions, or type a category ID.</div>');
            return;
        }
        if (family === 'wayfair') {
            q = String($('#lc-wayfair-class-search').val() || q || '').trim();
        }
        const searchingLabels = {
            tiktok: 'Searching TikTok Shop categories…',
            reverb: 'Searching Reverb categories…',
            amazon: 'Searching Amazon product types…',
            temu: 'Searching Temu categories…',
            newegg: 'Searching Newegg subcategories…',
            faire: 'Searching Faire product types…',
            wayfair: 'Searching Wayfair classes…',
            mirakl: 'Searching marketplace categories…',
            topdawg: 'Searching TopDawg categories…',
            shein: 'Searching Shein categories…',
            aliexpress: 'Searching AliExpress categories…',
        };
        const searchingLabel = searchingLabels[family] || 'Searching…';
        if (family === 'wayfair') {
            $('#wf-classes').html('<div class="text-muted small p-3">' + searchingLabel + '</div>');
        } else {
            $box.html('<div class="text-muted small p-3">' + searchingLabel + '</div>');
        }
        const desc = String(getDescriptionValue() || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 500);
        if (window._lcCatXhr && window._lcCatXhr.abort) {
            window._lcCatXhr.abort();
        }
        window._lcCatXhr = $.ajax({
            url: "{{ route('listing.manager.ebay.categories') }}",
            method: family === 'tiktok' ? 'POST' : 'GET',
            data: { q, channel, title, description: desc, group: family === 'wayfair' ? (wayfairPickerState.selectedGroup || '') : '' },
            dataType: 'json',
            timeout: 25000,
            success: function (res) {
                if (family === 'reverb' && Array.isArray(res.conditions)) {
                    fillReverbConditions(res.conditions, 'Brand New');
                }
                if (family === 'wayfair') {
                    renderWayfairClassPicker(res || {});
                    return;
                }
                let rows = res.categories || [];
                if (family === 'ebay') {
                    rows = rows.filter(r => isEbayNumericCategory(r.id));
                }
                if (!rows.length) {
                    $box.html(`<div class="text-muted small p-3">${escapeHtml(res.message || 'No categories found.')}</div>`);
                    return;
                }
                $box.html(rows.map(r => `
                    <button type="button" class="lc-cat-item" data-id="${escapeHtml(r.id)}" data-path="${escapeHtml(r.path)}">
                        ${escapeHtml(r.path)}
                        ${r.suggested ? '<span class="lc-suggested">Suggested</span>' : ''}
                        ${r.restricted ? '<span class="badge bg-secondary ms-1">Restricted</span>' : ''}
                    </button>
                `).join(''));
                if (opts && opts.autoPick && family === 'ebay' && rows[0] && !isEbayNumericCategory($('#lc-category-id').val())) {
                    $('#lc-category-id, #lc-category-id-visible').val(String(rows[0].id));
                    $('#lc-category-path-input, #lc-category-path-visible').val(String(rows[0].path || ''));
                    refreshEditorUi(currentDraft);
                }
            },
            error: function (xhr, status) {
                if (status === 'abort') return;
                const timeoutMsg = family === 'amazon'
                    ? 'Amazon product type search timed out. Try again.'
                    : (family === 'temu' ? 'Temu category search timed out. Try again.'
                    : (family === 'newegg' ? 'Newegg subcategory search timed out. Try again.'
                    : (family === 'tiktok' ? 'TikTok category search timed out. Try again.'
                    : (family === 'shein' ? 'Shein category search timed out. Try again.'
                    : (family === 'aliexpress' ? 'AliExpress category search timed out. Try again.' : 'Category search timed out. Try again.')))));
                const msg = (xhr.responseJSON && xhr.responseJSON.message)
                    || (status === 'timeout' ? timeoutMsg : 'Category search failed.');
                $box.html(`<div class="text-danger small p-3">${escapeHtml(msg)}</div>`);
            }
        });
    }

    function applyEditorProfile(draft, pane) {
        const ed = (draft && draft.editor) || { family: 'default', tabs: [] };
        if (!ed.family || ed.family === 'default') {
            ed.family = editorFamilyFromChannel(draft && draft.channel, ed.family || 'default');
        }
        if (ed.family === 'aliexpress') {
            ed.aliexpress = true;
            ed.category_search = true;
            ed.category_manual = true;
        }
        const tabIds = (ed.tabs || []).map(t => t.id);
        $('#lmListingEditorModal').attr('data-mp-family', ed.family || 'default');
        $('#lc-tabs .lc-tab').each(function () {
            const paneId = String($(this).data('pane') || '');
            const spec = (ed.tabs || []).find(t => t.id === paneId);
            this.hidden = !spec;
            if (spec && spec.label) {
                const $err = $(this).find('.lc-err').detach();
                $(this).text(spec.label);
                if ($err.length) $(this).append($err);
            }
        });
        const fields = ed.identifier_fields || ['sku', 'asin', 'brand', 'manufacturer', 'upc'];
        $('[data-id-field]').each(function () {
            $(this).toggle(fields.includes(String($(this).data('id-field'))));
        });
        $('.lc-ebay-only').toggleClass('d-none', !ed.ebay);
        const ebay3 = isEbay3Channel(draft && draft.channel);
        $('#lc-best-offer').prop('disabled', !!ebay3);
        if (ebay3) {
            $('#lc-best-offer').prop('checked', false);
        }
        $('.lc-tiktok-only').toggleClass('d-none', !ed.tiktok);
        $('.lc-temu-only').toggleClass('d-none', !ed.temu);
        $('.lc-topdawg-only').toggleClass('d-none', !ed.topdawg);
        $('.lc-reverb-only').toggleClass('d-none', !ed.reverb);
        $('.lc-faire-only').toggleClass('d-none', !ed.faire);
        $('.lc-wayfair-only').toggleClass('d-none', !ed.wayfair);
        $('.lc-amazon-only').each(function () {
            const share = $(this).hasClass('lc-wayfair-share') || $(this).hasClass('lc-topdawg-share');
            $(this).toggleClass('d-none', !(ed.amazon || (share && (ed.wayfair || ed.topdawg))));
        });
        $('.lc-amazon-dgr-only').toggle(!!ed.amazon);
        $('#lc-attr-heading').text(ed.wayfair && !ed.amazon ? 'Wayfair required attributes' : (ed.topdawg && !ed.amazon ? 'TopDawg required attributes' : 'Amazon required attributes'));
        $('#lc-attr-help').text(ed.wayfair && !ed.amazon
            ? 'Color and country of origin are sent with the Wayfair class questions. Color is taken from the SKU when possible.'
            : (ed.topdawg && !ed.amazon
                ? 'Product made-in is required on TopDawg Create New Product. Country of origin is sent as that field.'
                : 'Amazon will reject the listing without these. Color is taken from the SKU when possible.'));
        const hasCatSearch = ed.category_search !== false && !ed.wayfair;
        const hasCatManual = ed.category_manual === true || ed.temu || ed.newegg || ed.aliexpress || ed.family === 'default';
        $('.lc-mp-category-manual').toggleClass('d-none', !hasCatManual);
        $('.lc-mp-category-search').toggleClass('d-none', !hasCatSearch);
        $('.lc-mp-category-selected').toggleClass('d-none', !hasCatSearch);
        $('.lc-category-star').toggleClass('d-none', !hasCatSearch);
        $('.lc-weight-req').toggle(!!(ed.tiktok || ed.temu || ed.amazon || ed.wayfair || ed.topdawg));
        $('#lc-asin-label').text(ed.ebay ? 'ASIN / Source' : 'Source ASIN');
        $('#lc-category-heading').text(ed.amazon ? 'Amazon Product Type' : (ed.faire ? 'Faire Product Type' : (ed.wayfair ? 'Wayfair Class' : (ed.tiktok ? 'TikTok Category' : (ed.temu ? 'Temu Category' : (ed.newegg ? 'Newegg Subcategory' : (ed.reverb ? 'Reverb Category' : (ed.topdawg ? 'TopDawg Category' : (ed.shein ? 'Shein Category' : (ed.aliexpress ? 'AliExpress Category' : (ed.alibaba ? 'Alibaba Category' : 'Category')))))))))));
        $('#lc-category-id-visible').attr('placeholder', ed.category_placeholder || 'Category ID');
        $('#lc-category-manual-id-label').html(ed.alibaba
            ? 'Category ID <span class="text-muted small">(optional: copied from a listed Alibaba SKU of this parent when empty)</span>'
            : 'Category ID <span class="lc-req">*</span>');
        $('#lc-category-manual-path-label').text('Category path / name');
        $('#lc-category-path-visible').attr('placeholder', 'Optional category name');
        $('#lc-category-search').attr('placeholder', ed.category_placeholder || 'Search categories');
        $('#lc-category-search-label').text(
            ed.aliexpress ? 'Search AliExpress categories'
            : (ed.newegg ? 'Search Newegg subcategories'
            : (ed.shein ? 'Search Shein categories'
            : (ed.tiktok ? 'Search TikTok categories'
            : (ed.temu ? 'Search Temu categories'
            : (ed.ebay ? 'Search eBay categories'
            : (ed.reverb ? 'Search Reverb categories'
            : (ed.amazon ? 'Search Amazon product types'
            : (ed.faire ? 'Search Faire product types'
            : (ed.mirakl ? 'Search marketplace categories'
            : (ed.topdawg ? 'Search TopDawg categories'
            : 'Search marketplace categories'))))))))))
        );
        if (ed.alibaba) {
            $('#lc-category-search-label').text('Alibaba category ID');
        }
        $('#lc-optimize-desc-label').text(ed.optimize_label || 'Optimize Description');
        $('#lc-policies-title').text(
            ed.amazon ? 'Packaging' : (ed.ebay ? 'Business Policies' : (ed.tiktok ? 'Warehouse & Package' : (ed.temu || ed.wayfair || ed.topdawg ? 'Package' : (ed.reverb ? 'Shipping & Package' : 'Shipping'))))
        );
        $('#lc-pricing-heading').text(ed.pricing_title || 'Pricing');
        $('#lc-title-heading').text(ed.title_heading || 'Title & Description');
        $('#lc-identifier-help').text(ed.identifier_help || '').toggle(!!ed.identifier_help);
        $('#lc-images-help').text(ed.images_help || 'Drag images to reorder. First image is Primary. Use Load Images From Image Master.');
        $('#lc-category-help').text(ed.category_help || '').toggle(!!ed.category_help);
        $('#lc-policies-help').text(ed.policies_help || '').toggle(!!ed.policies_help);
        const chLabel = (draft && draft.channel) || ed.label || '';
        if (chLabel) {
            $('#lc-editor-channel-badge').text(chLabel).show();
        } else {
            $('#lc-editor-channel-badge').hide();
        }
        let firstPane = tabIds[0] || 'identifiers';
        if (pane && tabIds.includes(pane)) firstPane = pane;
        $('#lc-tabs .lc-tab').removeClass('active').filter('[data-pane="' + firstPane + '"]').addClass('active');
        $('#lmListingEditorModal .lc-pane').removeClass('active').filter('[data-pane="' + firstPane + '"]').addClass('active');
    }

    function fillEditor(draft, pane) {
        currentDraft = draft;
        dirty = false;
        applyEditorProfile(draft, pane);
        const d = draft.listing_details || {};
        const snap = draft.amazon_snapshot || {};
        const editorFamilyName = String((draft.editor && draft.editor.family) || editorProfileForChannel(draft.channel || '').family || '');
        const isFaire = !!(draft.editor && draft.editor.faire) || editorFamilyName === 'faire' || /faire/i.test(String(draft.channel || ''));
        titleLimit = isFaire ? 60 : Number((draft.limits && draft.limits.title) || 80);
        descLimit = Number((draft.limits && draft.limits.description) || 500000);
        allowLongDesc = !!(d && d.allow_long_description);
        $('#lc-draft-id').val(draft.id);
        $('#lc-editor-title').text(draft.title || draft.sku || 'Listing');
        $('#lc-sku').val(draft.sku || '');
        $('#lc-asin').val(draft.asin || snap.asin || '');
        const sku = String(draft.sku || '').trim();
        const defaultBrand = '5 Core';
        const defaultManufacturer = '5 Core';
        const upcVal = d.upc || (d.item_specifics && d.item_specifics.UPC) || snap.upc || '';
        $('#lc-upc').val(upcVal);
        $('#lc-ean').val(d.ean || '');
        $('#lc-isbn').val(d.isbn || '');
        $('#lc-epid').val(d.epid || '');
        faireTags = Array.isArray(d.faire_tags) ? d.faire_tags.map(t => String(t || '').trim()).filter(Boolean) : [];
        renderFaireTags();
        $('#lc-title').val(isFaire ? (draft.title || '') : (draft.title || snap.item_name || snap.title || ''));
        setDescriptionValue(d.description || snap.product_description || '');
        const loadedBullets = [d.bullet_1, d.bullet_2, d.bullet_3, d.bullet_4, d.bullet_5]
            .map(b => String(b || '').trim()).filter(Boolean);
        $('#lc-bullets').val(loadedBullets.join('\n'));
        $('#lc-amazon-color').val(d.color || colorFromSku(sku));
        $('#lc-amazon-origin').val(d.country_of_origin || 'CN');
        $('#lc-wayfair-collection').val(d.wayfair_collection || d.parent_group || '');
        $('#lc-wayfair-map').val(d.wayfair_map_price || '');
        $('#lc-wayfair-lead').val(d.wayfair_lead_time || '');
        $('#lc-wayfair-boxes').val(d.wayfair_box_count || '');
        $('#lc-wayfair-sioc').prop('checked', !!d.wayfair_sioc);
        $('#lc-amazon-dgr').val(d.dangerous_goods_regulations || 'not_applicable');
        $('#lc-list-price').val(d.list_price || (draft.price != null ? draft.price : ''));
        setDescMode('code');
        const snapImages = Array.isArray(snap.images) ? snap.images : [];
        editorImages = sanitizeEditorImages(
            Array.isArray(d.images) && d.images.length ? d.images.slice() : (d.image_url ? [d.image_url] : snapImages.slice())
        );
        if (!editorImages.length && draft.thumbnail && !isPlaceholderAmazonUrl(draft.thumbnail)) {
            editorImages = [draft.thumbnail];
        }
        if (!editorImages.length && snap.thumbnail_image && !isPlaceholderAmazonUrl(snap.thumbnail_image)) {
            editorImages = [snap.thumbnail_image];
        }
        $('#lc-gallery-plus').prop('checked', !!d.gallery_plus);
        $('#lc-price').val(draft.price != null ? draft.price : '');
        $('#lc-qty').val(draft.quantity != null ? draft.quantity : '');
        $('#lc-best-offer').prop('checked', isEbay3Channel(draft && draft.channel) ? false : !!d.best_offer);
        $('#lc-category-search').val('');
        $('#lc-category-results').empty();
        const savedCategoryId = String(d.primary_category_id || d.category_uuid || '').trim();
        const openingFamily = String((draft.editor && draft.editor.family) || editorFamilyFromChannel(draft.channel || '', '') || '');
        const ebayCategoryId = openingFamily === 'ebay' && !isEbayNumericCategory(savedCategoryId) ? '' : savedCategoryId;
        $('#lc-category-id').val(ebayCategoryId);
        $('#lc-category-path-input').val(ebayCategoryId ? (d.primary_category_path || d.category_name || d.category || '') : (openingFamily === 'ebay' ? '' : (d.primary_category_path || d.category_name || d.category || '')));
        $('#lc-secondary-category-id').val(d.secondary_category_id || '');
        $('#lc-condition').val('New');
        $('#lc-condition-desc').val(d.condition_description || '');
        $('#lc-duration').val(d.duration || 'GTC');
        $(`input[name="lc-format"][value="${d.listing_format || 'FixedPriceItem'}"]`).prop('checked', true);
        $('#lc-private-listing').prop('checked', !!d.private_listing);
        const specs = d.item_specifics || {};
        $('#lc-brand, #lc-brand-id').val(defaultBrand);
        $('#lc-manufacturer, #lc-manufacturer-specific').val(defaultManufacturer);
        $('#lc-mpn').val(sku);
        $('#lc-brand, #lc-brand-id').off('input.brandSync').on('input.brandSync', function () {
            $('#lc-brand, #lc-brand-id').not(this).val($(this).val());
        });
        $('#lc-manufacturer, #lc-manufacturer-specific').off('input.mfrSync').on('input.mfrSync', function () {
            $('#lc-manufacturer, #lc-manufacturer-specific').not(this).val($(this).val());
        });
        $('#lc-upc-specific').val(upcVal);
        // Keep Product Identifiers UPC and Required Item Specifics UPC in sync
        $('#lc-upc, #lc-upc-specific').off('input.upcSync').on('input.upcSync', function () {
            const v = $(this).val();
            $('#lc-upc, #lc-upc-specific').not(this).val(v);
        });
        $('#lc-spec-type').val(specs.Type || specs.type || '');
        $('#lc-spec-speaker').val(specs['Speaker Size'] || '');
        $('#lc-spec-coil').val(specs['Voice Coil'] || '');
        $('#lc-spec-rms').val(specs['RMS Power'] || '');
        $('#lc-location-city').val(d.location_city || policyDefaults.location_city || 'Bellefontaine');
        $('#lc-location-country').val(d.location_country || policyDefaults.location_country || 'US');
        $('#lc-location-postal').val(d.location_postal_code || policyDefaults.location_postal_code || '43311');
        $('#lc-pkg-l').val(d.package_length ?? '');
        $('#lc-pkg-w').val(d.package_width ?? '');
        $('#lc-pkg-h').val(d.package_height ?? '');
        $('#lc-pkg-lb').val(d.package_weight_lb ?? '');
        $('#lc-pkg-oz').val(d.package_weight_oz ?? '');
        $('#lc-topdawg-condition').val(d.condition || d.condition_name || 'New');
        $('#lc-topdawg-gender').val(d.gender || 'Unisex');
        $('#lc-topdawg-age').val(d.age_group || 'Adults');
        $('#lc-topdawg-pack').val(d.pack_of || 1);
        $('#lc-topdawg-cost').val(d.cost || '');
        $('#lc-topdawg-msrp').val(d.msrp || d.list_price || '');
        $('#lc-vat').val(d.vat_percent || '');
        $('#lc-auto-relist').prop('checked', !!d.auto_relist);
        const familyKids = Array.isArray(draft.variations) ? draft.variations : (((draft.family || {}).children) || []);
        const savedMode = String(d.publish_mode || '').toLowerCase();
        setPublishMode(savedMode === 'single'
            ? 'single'
            : ((savedMode === 'variation' || familyKids.length > 1) ? 'variation' : 'single'));
        $('#lc-warehouse-id').val(d.warehouse_id || '');
        const amazonType = String(d.product_type || d.category || '').trim();
        $('#lc-amazon-product-type').val(amazonType);
        if (amazonType && (draft.editor && draft.editor.amazon) && !String($('#lc-category-id').val() || '').trim()) {
            $('#lc-category-id').val(amazonType);
            if (!String($('#lc-category-path-input').val() || '').trim()) {
                $('#lc-category-path-input').val(amazonType);
            }
        }
        $('#lc-category-id-visible').val(ebayCategoryId);
        $('#lc-category-path-visible').val($('#lc-category-path-input').val() || '');
        if (openingFamily !== 'ebay' && d.category_uuid && !$('#lc-category-id').val()) {
            $('#lc-category-id').val(d.category_uuid);
        }
        amzExtraLoaded = false;
        amzExtraFields = [];
        amzExtraType = '';
        $('#lc-amz-extra-fields').empty();
        $('#lc-amz-extra-status').text('');
        loadAmzExtras(true);
        $('#lc-reverb-make').val(defaultBrand);
        $('#lc-reverb-model').val(sku);
        $('#lc-reverb-finish').val(d.finish || '');
        $('#lc-reverb-year').val(d.year || '');
        $('#lc-upc-does-not-apply').prop('checked', !!d.upc_does_not_apply);
        $('#lc-reverb-handmade').prop('checked', !!d.handmade);
        $('#lc-reverb-offers').prop('checked', d.offers_enabled !== false);
        $('#lc-has-inventory').prop('checked', d.has_inventory !== false);
        $('#lc-reverb-local-pickup').prop('checked', !!d.local_pickup_only);
        $('#lc-reverb-shipping-profile').val(d.shipping_profile_id || '');
        $('#lc-price-currency').val(d.price_currency || 'USD');
        $('#lc-reverb-videos').val(Array.isArray(d.videos) ? d.videos.join('\n') : '');
        $('#lc-reverb-shipping-rates').val(Array.isArray(d.shipping_rates) && d.shipping_rates.length
            ? JSON.stringify(d.shipping_rates, null, 2)
            : (typeof d.shipping_rates === 'string' ? d.shipping_rates : ''));
        fillReverbConditions([], d.condition_uuid || d.condition_name || 'Brand New');
        const finish = function () {
            $('#lc-editor-loading').hide();
            $('#lc-editor-body').show();
            refreshEditorUi(draft);
            if (openingFamily === 'ebay' && !isEbayNumericCategory($('#lc-category-id').val())) {
                const ebayTitle = String($('#lc-title').val() || draft.title || '').trim();
                if (ebayTitle) searchCategories(ebayTitle, { autoPick: true });
            }
            const savedParent = String((d.parent_group || (draft.family && (draft.family.parent || draft.family.parent_label)) || '')).trim();
            loadParentGroups(savedParent);
            const family = (draft.editor && draft.editor.family) || '';
            if ((family === 'tiktok' || family === 'reverb') && !String($('#lc-category-id').val() || '').trim()) {
                searchCategories(family === 'reverb' ? String($('#lc-title').val() || '').trim() : '');
            } else if (family === 'wayfair') {
                const savedName = String($('#lc-category-path-input').val() || '').replace(/\s+\(\d+\)$/, '').trim();
                let savedId = String($('#lc-category-id').val() || '').trim();
                if (!isUsableWayfairClassId(savedId)) {
                    savedId = '';
                    $('#lc-category-id').val('');
                    $('#lc-category-id-visible').val('');
                    $('#lc-wayfair-class-id').val('');
                }
                $('#wf-definition').html(wayfairEmptyDefinition());
                if (savedName || savedId) {
                    applyWayfairClass({ id: savedId, name: savedName, path: savedName, definition: '' });
                } else {
                    renderWayfairSelectedChip();
                }
                searchCategories(String($('#lc-wayfair-class-search').val() || '').trim());
                if (savedId) {
                    loadWayfairQuestions(savedId, d.wayfair_answers || {});
                }
            } else if (family === 'reverb' || family === 'amazon' || family === 'temu' || family === 'newegg' || family === 'faire' || family === 'topdawg' || family === 'mirakl' || family === 'shein' || family === 'aliexpress') {
                if (family === 'topdawg' && !String($('#lc-category-id').val() || '').trim() && !String($('#lc-category-path-input').val() || '').trim()) {
                    $('#lc-category-id').val('Electronics|Music|Music Accessories');
                    $('#lc-category-path-input').val('Electronics > Music > Music Accessories');
                    refreshEditorUi(draft);
                }
                const amazonQ = String($('#lc-category-search').val() || $('#lc-amazon-product-type').val() || $('#lc-title').val() || '').trim();
                searchCategories(family === 'topdawg'
                    ? String($('#lc-category-search').val() || '').trim()
                    : (family === 'amazon' ? amazonQ : String($('#lc-category-search').val() || $('#lc-title').val() || '').trim()));
            }
            if (isFaire && draft.id) {
                $.ajax({
                    url: "{{ url('/listing-manager/drafts') }}/" + draft.id + '/load-master',
                    method: 'POST',
                    data: { source: 'title' },
                    timeout: 20000,
                }).done(function (res) {
                    if (res && res.title) {
                        applyMasterPayload(res);
                    }
                });
            }
            if (!editorImages.length && draft.id) {
                $.ajax({
                    url: "{{ url('/listing-manager/drafts') }}/" + draft.id + '/load-images',
                    method: 'POST',
                    timeout: 20000,
                }).done(function (res) {
                    const imgs = sanitizeEditorImages(res.images || []);
                    if (!imgs.length) return;
                    editorImages = imgs;
                    if (res.draft) currentDraft = res.draft;
                    refreshEditorUi(currentDraft);
                });
            }
        };
        if (draft.editor && draft.editor.ebay) {
            loadPolicies({
                shipping_policy_id: d.shipping_policy_id,
                payment_policy_id: d.payment_policy_id,
                return_policy_id: d.return_policy_id,
            }).always(finish);
        } else {
            finish();
        }
    }

    function openEditor(id, pane) {
        if (!id) { toast('Could not load draft.', 'error'); return; }
        $('#lc-editor-loading').html('<i class="fas fa-spinner fa-spin me-2"></i>Loading product details…').show();
        $('#lc-editor-body').hide();
        $('#lc-editor-title').text('Loading…');
        $('#lc-editor-channel-badge').hide();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListingEditorModal')).show();
        $.getJSON("{{ url('/listing-manager/drafts') }}/" + id, function (res) {
            if (!res.success || !res.draft) {
                $('#lc-editor-loading').text('Could not load draft.');
                toast('Could not load draft.', 'error');
                return;
            }
            fillEditor(res.draft, pane);
        }).fail(function (xhr) {
            $('#lc-editor-loading').text(xhr.responseJSON?.message || 'Could not load draft.');
            toast(xhr.responseJSON?.message || 'Could not load draft.', 'error');
        });
    }

    let lcParentGroups = [];

    function selectedParentGroup(draft) {
        const details = (draft && draft.listing_details) || {};
        const family = (draft && draft.family) || {};
        return String($('#lc-parent-group').val() || details.parent_group || family.parent || family.parent_label || '').trim();
    }

    function updateParentGroupLabel(draft) {
        const parent = selectedParentGroup(draft) || '—';
        const family = (draft && draft.family) || (currentDraft && currentDraft.family) || {};
        const group = lcParentGroups.find(g => String(g.id || '').toLowerCase() === parent.toLowerCase());
        const count = group ? Number(group.child_count || 0) : ((family.children || family.skus || []).length || 0);
        const parentSku = (group && group.parent_sku) || family.parent_sku || '';
        $('#lc-parent-group-label').text(parent || '—');
        $('#lc-family-parent').text(parent || '—');
        const bits = [];
        if (parentSku) bits.push(parentSku);
        if (count) bits.push(count + (count === 1 ? ' child SKU' : ' child SKUs'));
        $('#lc-parent-group-meta').text(bits.join(' · '));
    }

    function renderParentGroupSelect(selected) {
        selected = String(selected || '').trim();
        const q = String($('#lc-parent-group-search').val() || '').trim().toLowerCase();
        const rows = !q ? lcParentGroups : lcParentGroups.filter(g => {
            const name = String(g.name || '').toLowerCase();
            const id = String(g.id || '').toLowerCase();
            return name.includes(q) || id.includes(q);
        });
        const opts = rows.map(g => {
            const sel = selected && String(g.id).toLowerCase() === selected.toLowerCase() ? ' selected' : '';
            const count = g.child_count != null ? ' (' + g.child_count + ' SKUs)' : '';
            return `<option value="${escapeHtml(g.id)}"${sel}>${escapeHtml(g.name)}${count}</option>`;
        });
        if (selected && !rows.some(g => String(g.id).toLowerCase() === selected.toLowerCase())) {
            opts.unshift(`<option value="${escapeHtml(selected)}" selected>${escapeHtml(selected)}</option>`);
        }
        $('#lc-parent-group').html(opts.join('') || '<option value="">No parent groups found</option>');
        if (selected) $('#lc-parent-group').val(selected);
        updateParentGroupLabel(currentDraft);
    }

    function loadParentGroups(selected, done) {
        selected = String(selected || '').trim();
        if (lcParentGroups.length) {
            renderParentGroupSelect(selected);
            if (done) done();
            return;
        }
        $.getJSON("{{ route('listing.manager.parent.groups') }}", function (res) {
            lcParentGroups = res.groups || [];
            renderParentGroupSelect(selected);
            if (done) done();
        }).fail(function () {
            if (selected) {
                $('#lc-parent-group').html(`<option value="${escapeHtml(selected)}" selected>${escapeHtml(selected)}</option>`);
                updateParentGroupLabel(currentDraft);
            }
            if (done) done();
        });
    }

    function applyParentGroup(parent) {
        parent = String(parent || '').trim();
        const sku = String($('#lc-sku').val() || (currentDraft && currentDraft.sku) || '').trim();
        if (!parent || !currentDraft) return;
        $.getJSON("{{ route('listing.manager.family') }}", { parent, sku }, function (res) {
            if (!res.success) {
                toast(res.message || 'Could not load that parent group.', 'error');
                return;
            }
            currentDraft.family = res.family;
            currentDraft.variations = res.variations || [];
            if (!currentDraft.listing_details) currentDraft.listing_details = {};
            currentDraft.listing_details.parent_group = parent;
            renderFamilyRows(currentDraft);
            updateParentGroupLabel(currentDraft);
            dirty = true;
            toast('Parent group set to ' + parent + '.', 'success');
        }).fail(function (xhr) {
            toast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not load that parent group.', 'error');
        });
    }

    function renderFamilyRows(draft) {
        const family = (draft && draft.family) || {};
        const kids = (draft && draft.variations && draft.variations.length) ? draft.variations : (family.children || []);
        const parentName = family.parent_label || family.parent || (draft && draft.sku) || '—';
        $('#lc-family-parent').text(parentName);
        updateParentGroupLabel(draft);
        const currentSku = String((draft && draft.sku) || $('#lc-sku').val() || '').trim();
        const existing = [];
        $('#lc-family-rows input.lc-var-sku:checked').each(function () { existing.push(String($(this).val() || '').trim()); });
        const saved = Array.isArray(draft && draft.listing_details && draft.listing_details.variation_skus)
            ? draft.listing_details.variation_skus.map(s => String(s || '').trim()).filter(Boolean)
            : [];
        const savedMode = String((draft && draft.listing_details && draft.listing_details.publish_mode) || '').toLowerCase();
        const defaultAll = kids.length > 1 && savedMode !== 'single' && saved.length <= 1;
        const picked = {};
        (existing.length ? existing : saved).forEach(function (sku) {
            if (sku) picked[sku.toUpperCase()] = true;
        });
        if (currentSku) picked[currentSku.toUpperCase()] = true;
        $('#lc-family-rows').html(kids.length ? kids.map(v => {
            const sku = String(v.sku || '').trim();
            const isCurrent = !!v.is_current || (currentSku && sku.toUpperCase() === currentSku.toUpperCase());
            const checked = isCurrent || defaultAll || !!picked[sku.toUpperCase()];
            const type = String(v.variation_type || '').trim();
            const name = String(v.variation_name || v.variation_label || '').trim();
            return `<tr class="${isCurrent ? 'lm-var-current' : ''}">
            <td class="lm-var-include"><input type="checkbox" class="form-check-input lc-var-sku" value="${escapeHtml(sku)}" ${checked ? 'checked' : ''} ${isCurrent ? 'disabled' : ''}></td>
            <td>${escapeHtml(sku)}</td>
            <td>${type ? escapeHtml(type) : '—'}</td>
            <td><span class="lm-var-label">${name ? escapeHtml(name) : '—'}</span></td>
            <td>${escapeHtml(v.title || '')}</td>
            <td>${escapeHtml(v.asin || '—')}</td>
            <td>${v.quantity != null ? escapeHtml(String(v.quantity)) : '—'}</td>
            <td>${money(v.price)}</td>
        </tr>`;
        }).join('') : '<tr><td colspan="8" class="text-muted">This SKU has no siblings on the same Product Master parent. Set Variation Type and Variation Name on Variation Master.</td></tr>');
        updatePublishModeUi();
    }

    function copyDraftToSiblings(id) {
        if (!id) return;
        const $btn = $('#lc-copy-siblings-btn').prop('disabled', true);
        $.ajax({
            url: "{{ url('/listing-manager/drafts') }}/" + id + '/copy-siblings',
            method: 'POST',
            success: function (res) {
                toast(res.message || 'Copied to siblings.', 'success');
                if (res.draft) fillEditor(res.draft);
                loadDrafts();
            },
            error: xhr => toast(xhr.responseJSON?.message || 'Copy to siblings failed.', 'error'),
            complete: () => $btn.prop('disabled', false),
        });
    }

    function saveDraft(opts) {
        opts = opts || {};
        const id = $('#lc-draft-id').val();
        if (!id) return $.Deferred().reject().promise();
        const payload = {
            title: $('#lc-title').val(),
            price: $('#lc-price').val(),
            quantity: $('#lc-qty').val(),
            listing_details: collectDetails(),
        };
        return $.ajax({
            url: "{{ url('/listing-manager/drafts') }}/" + id,
            method: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify(payload),
        }).then(function (res) {
            if (res.draft) {
                currentDraft = res.draft;
                fillEditor(res.draft);
            }
            dirty = false;
            if (!opts.silent) toast(res.message || 'Saved.', 'success');
            loadDrafts();
            return res;
        }, function (xhr) {
            toast(xhr.responseJSON?.message || 'Save failed.', 'error');
            throw xhr;
        });
    }

    // Mirakl channels publish from a background process; keep the grid fresh until they leave "Publishing…".
    let backgroundPublishTimer = null;
    let backgroundPublishStarted = 0;
    let backgroundPublishWatched = new Set();
    function watchBackgroundPublishes() {
        if (!draftsTable) return;
        // Only report on the rows that were actually publishing, not on older Failed rows.
        (draftsTable.getData() || []).forEach(r => { if (r.status === 'queued') backgroundPublishWatched.add(Number(r.id)); });
        if (backgroundPublishTimer) return;
        backgroundPublishStarted = Date.now();
        backgroundPublishTimer = setInterval(function () {
            if (!draftsTable) return;
            const rows = draftsTable.getData() || [];
            rows.forEach(r => { if (r.status === 'queued') backgroundPublishWatched.add(Number(r.id)); });
            const stillQueued = rows.some(r => r.status === 'queued');
            const expired = Date.now() - backgroundPublishStarted > 45 * 60 * 1000;
            if (!stillQueued || expired) {
                clearInterval(backgroundPublishTimer);
                backgroundPublishTimer = null;
                if (!stillQueued) {
                    const watched = rows.filter(r => backgroundPublishWatched.has(Number(r.id)));
                    const failed = watched.filter(r => r.status === 'failed' && r.last_error);
                    const demoted = watched.filter(r => r.status !== 'failed' && r.status !== 'listed' && r.last_error);
                    const asking = failed.find(r => Array.isArray(r.missing_attributes) && r.missing_attributes.length);
                    if (asking && openMissingAttributes(asking, asking.missing_attributes)) {
                        toast(asking.channel + ' needs more details for ' + asking.sku + ' before it can be published. Fill them in the window.', 'info');
                    } else if (failed.length) {
                        toast(failed[0].channel + ' publish failed for ' + failed[0].sku + ': ' + failed[0].last_error, 'error');
                    } else if (demoted.length) {
                        toast(demoted[0].channel + ' did not list ' + demoted[0].sku + ': ' + demoted[0].last_error, 'error');
                    } else {
                        toast('Background publish finished. Check the Active tab.', 'success');
                    }
                }
                backgroundPublishWatched = new Set();
                return;
            }
            loadDrafts();
        }, 10000);
    }

    // Opens the "fill the missing attributes" window for a draft whose publish stopped on required category fields the SKU has
    // no data for (Shein, Temu). The answers are saved on the SKU in Product Master, then the draft is published again.
    // Returns true when the window was opened.
    function openMissingAttributes(draft, list, hideModalId) {
        if (!draft || !draft.id || !Array.isArray(list) || !list.length || !window.TemuMissingAttrs) return false;
        const isShein = /shein/i.test(String(draft.channel || ''));
        return window.TemuMissingAttrs.handle(
            { responseJSON: { missing_attributes: list } },
            function () {
                return $.ajax({
                    url: "{{ url('/listing-manager/drafts') }}/" + draft.id + '/publish',
                    method: 'POST',
                    data: {},
                });
            },
            {
                title: draft.sku || '',
                channelLabel: isShein ? 'Shein' : (draft.channel || 'Temu'),
                saveUrl: isShein ? '/listing-shein-attributes/save' : '/listing-temu-attributes/save',
                hideModal: hideModalId || '',
                onSuccess: function (res) {
                    toast((res && res.message) || 'Published.', res && res.queued ? 'info' : 'success');
                    loadDrafts();
                    if (res && res.queued) watchBackgroundPublishes();
                },
                onError: function (message) {
                    toast(message || 'Publish failed.', 'error');
                    loadDrafts();
                },
            }
        );
    }

    function publishDraft() {
        const id = $('#lc-draft-id').val();
        if (!id) return;
        const $btn = $('#lc-publish-btn');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Publishing…');
        // Amazon: fetch the required fields (Amz Data fills what it holds), ask for what is still blank, then save.
        ensureAmzExtras().then(function (go) {
            if (!go) {
                return $.Deferred().reject({ responseJSON: { message: 'Publish cancelled. Amazon still needs the fields shown.' } }).promise();
            }
            return saveDraft({ silent: true });
        }).then(function () {
            return $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/publish',
                method: 'POST',
                data: {
                    mode: selectedPublishMode(),
                    variation_skus: selectedVariationSkus(),
                },
            });
        }).then(function (res) {
            toast(res.message || 'Published.', res.queued ? 'info' : 'success');
            if (res.draft) fillEditor(res.draft);
            loadDrafts();
            if (res.queued) {
                // 202: the marketplace import runs in a background process; refresh until it lands.
                watchBackgroundPublishes();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListingEditorModal')).hide();
            } else if (res.success) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListingEditorModal')).hide();
            }
        }).fail(function (xhr) {
            const res = xhr.responseJSON || {};
            // Shein / Temu: the category needs fields the SKU has no data for. Ask for them (nothing was sent), save them on the
            // SKU in Product Master and publish again.
            const asked = openMissingAttributes(res.draft || { id: id, channel: (currentDraft && currentDraft.channel) || '' }, res.missing_attributes, 'lmListingEditorModal');
            if (asked) {
                if (res.draft) fillEditor(res.draft);
                loadDrafts();
                return;
            }
            toast(res.message || 'Publish failed.', 'error');
            if (res.draft) fillEditor(res.draft);
        }).always(function () {
            refreshEditorUi(currentDraft);
        });
    }

    $(function () {
        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': csrf } });

        table = new Tabulator('#lm-products-table', {
            layout: 'fitColumns',
            height: Math.max(360, window.innerHeight - 280),
            placeholder: 'No listings found. Click Import from Amz or Import from Shopify.',
            selectableRows: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [50, 100, 250, 500],
            ajaxURL: "{{ route('listing.manager.data') }}",
            ajaxParams: buildProductQuery,
            ajaxResponse: function (_u, _p, response) {
                const meta = (response && response.meta) || {};
                $('#lm-all-count').text(Number(meta.total || 0).toLocaleString());
                $('#lm-in-stock-count').text(Number(meta.in_stock || 0).toLocaleString());
                $('#lm-out-stock-count').text(Number(meta.out_of_stock || 0).toLocaleString());
                return (response && response.data) ? response.data : [];
            },
            columns: [
                { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 44 },
                {
                    title: '', field: 'thumbnail', width: 44, hozAlign: 'center', headerSort: false,
                    formatter: (cell) => {
                        const src = cell.getValue();
                        if (!src) return '<span class="lm-thumb-empty"><i class="fas fa-image"></i></span>';
                        return `<img class="lm-thumb" src="${escapeHtml(src)}" alt="">`;
                    }
                },
                {
                    title: 'Hero Image', field: 'hero_image', width: 88, hozAlign: 'center', headerSort: false,
                    formatter: (cell) => {
                        const src = cell.getValue();
                        if (!src) return '<span class="lm-thumb-empty" title="No Image Master / Images tab photo"><i class="fas fa-image"></i></span>';
                        return `<span class="lm-hero-wrap" title="Open Images tab"><img class="lm-thumb" src="${escapeHtml(src)}" alt="Hero"></span>`;
                    },
                    cellClick: (e, cell) => {
                        const sku = String(cell.getRow().getData().sku || '').trim();
                        if (sku) openProductModal(sku, 'images');
                    }
                },
                { title: 'SKU', field: 'sku', minWidth: 160, formatter: skuWithCopy, cellClick: copySkuClick },
                {
                    title: '', field: '_magnify', width: 42, hozAlign: 'center', headerSort: false,
                    formatter: () => '<button type="button" class="btn btn-link btn-sm p-0 lm-sku-magnify" title="Open editor in new tab"><i class="fas fa-search"></i></button>',
                    cellClick: (e, cell) => {
                        e.preventDefault();
                        e.stopPropagation();
                        openProductInNewTab(cell.getRow().getData().sku);
                    }
                },
                {
                    title: 'Name', field: 'name', minWidth: 220, widthGrow: 4,
                    formatter: (cell) => {
                        const row = cell.getRow().getData();
                        const name = escapeHtml(cell.getValue() || '');
                        const sku = escapeHtml(String(row.sku || '').trim());
                        if (!sku) return name;
                        return `<a href="#" class="lm-name-link lm-open-product" data-sku="${sku}" title="${name}">${name}</a>`;
                    },
                    cellClick: (e, cell) => {
                        const a = e.target.closest('.lm-open-product');
                        if (!a) return;
                        e.preventDefault();
                        e.stopPropagation();
                        openProductModal(String(cell.getRow().getData().sku || '').trim());
                    }
                },
                { title: 'Origin', field: 'origin', width: 72, hozAlign: 'center', visible: false, formatter: () => '<span style="color:#ff9900;font-weight:700"><i class="fab fa-amazon"></i></span>' },
                {
                    title: 'INV', field: 'total_available', width: 72, hozAlign: 'center', sorter: 'number',
                    formatter: (cell) => {
                        const n = Number(cell.getValue() ?? 0);
                        return `<span class="lm-qty-pill ${n > 0 ? '' : 'is-zero'}">${escapeHtml(String(n))}</span>`;
                    }
                },
                {
                    title: 'Price',
                    field: 'price',
                    width: 90,
                    hozAlign: 'right',
                    headerHozAlign: 'center',
                    sorter: 'number',
                    formatter: (cell) => money(cell.getValue())
                },
                { title: 'Drafts', field: 'draft_channels', width: 80, hozAlign: 'center', formatter: c => Number(c.getValue()||0) ? `<span class="badge bg-primary">${c.getValue()}</span>` : '0' },
            ],
        });
        table.on('rowSelectionChanged', () => $('#lm-selected-count').text(table.getSelectedData().length));
        table.on('tableBuilt', sizeLmTables);

        draftsTable = new Tabulator('#lm-drafts-table', {
            layout: 'fitColumns',
            height: Math.max(360, window.innerHeight - 300),
            placeholder: 'No drafts yet. From All Products → List Products On Channel.',
            selectableRows: true,
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [50, 100, 250],
            ajaxURL: "{{ route('listing.manager.drafts') }}",
            ajaxParams: buildDraftQuery,
            ajaxResponse: function (_u, _p, response) {
                const meta = (response && response.meta) || {};
                $('#lm-meta-drafts').text(Number(meta.drafts_tab || 0).toLocaleString());
                $('#lm-meta-active').text(Number(meta.active_tab || 0).toLocaleString());
                let rows = (response && response.data) ? response.data : [];
                const sort = $('#lm-draft-sort').val();
                if (sort === 'name') rows = rows.slice().sort((a,b) => String(a.title||'').localeCompare(String(b.title||'')));
                if (sort === 'sku') rows = rows.slice().sort((a,b) => String(a.sku||'').localeCompare(String(b.sku||'')));
                if (rows.some(r => r.status === 'queued')) {
                    // Page (re)opened while a background publish is running: keep refreshing.
                    setTimeout(watchBackgroundPublishes, 0);
                }
                return rows;
            },
            columns: [
                { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 44 },
                {
                    title: '', field: 'thumbnail', width: 44, hozAlign: 'center', headerSort: false,
                    formatter: (cell) => {
                        const src = cell.getValue();
                        if (!src) return '<span class="lm-thumb-empty"><i class="fas fa-image"></i></span>';
                        return `<img class="lm-thumb" src="${escapeHtml(src)}" alt="">`;
                    }
                },
                {
                    title: 'Hero Image', field: 'hero_image', width: 88, hozAlign: 'center', headerSort: false,
                    formatter: (cell) => {
                        const src = cell.getValue();
                        if (!src) return '<span class="lm-thumb-empty" title="No Image Master / Images tab photo"><i class="fas fa-image"></i></span>';
                        return `<span class="lm-hero-wrap" title="Open Images tab"><img class="lm-thumb" src="${escapeHtml(src)}" alt="Hero"></span>`;
                    },
                    cellClick: (e, cell) => {
                        openEditor(cell.getRow().getData().id, 'images');
                    }
                },
                {
                    title: '', field: 'id', width: 42, hozAlign: 'center', headerSort: false,
                    formatter: () => '<button type="button" class="btn btn-link btn-sm p-0 lm-open-editor" title="Edit"><i class="fas fa-pen"></i></button>',
                    cellClick: (e, cell) => {
                        e.preventDefault();
                        openEditor(cell.getRow().getData().id);
                    }
                },
                {
                    title: 'Status', field: 'ui_status', width: 120, hozAlign: 'center',
                    formatter: c => {
                        const row = c.getRow().getData() || {};
                        const hint = row.status === 'failed'
                            ? ((Array.isArray(row.missing_attributes) && row.missing_attributes.length ? 'Click to fill the missing attributes. ' : '') + (row.last_error || 'Publish failed — open the editor for details.'))
                            : (row.status === 'queued' ? 'Publishing in the background; refreshes automatically.' : '');
                        return statusPill(c.getValue(), hint);
                    },
                    cellClick: (e, cell) => {
                        const row = cell.getRow().getData() || {};
                        if (row.status === 'failed' && openMissingAttributes(row, row.missing_attributes)) {
                            e.preventDefault();
                            return;
                        }
                        if (row.status === 'failed' && row.last_error) {
                            e.preventDefault();
                            toast(row.last_error, 'error');
                        }
                    }
                },
                {
                    title: 'Publish Error', field: 'last_error', minWidth: 260, widthGrow: 3, headerSort: false,
                    headerTooltip: 'The reason the last publish failed (click a message to read all of it)',
                    formatter: (cell) => {
                        const row = cell.getRow().getData() || {};
                        if (row.status === 'listed') return '';
                        let msg = String(cell.getValue() || '').replace(/^(Publish failed:|Moved back to Drafts:)\s*/i, '').trim();
                        if (!msg && row.status === 'failed') msg = 'Publish failed. Open the editor for details.';
                        if (!msg) return '';
                        return `<span class="lm-err-cell" title="${escapeHtml(msg)}" style="color:#b02a37;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;cursor:pointer;">${escapeHtml(msg)}</span>`;
                    },
                    cellClick: (e, cell) => {
                        const msg = String(cell.getValue() || '').replace(/^(Publish failed:|Moved back to Drafts:)\s*/i, '').trim();
                        if (msg) {
                            e.preventDefault();
                            e.stopPropagation();
                            toast(msg, 'error');
                        }
                    }
                },                { title: 'SKU', field: 'sku', minWidth: 150, formatter: skuWithCopy, cellClick: copySkuClick },
                {
                    title: '', field: '_magnify', width: 42, hozAlign: 'center', headerSort: false,
                    formatter: () => '<button type="button" class="btn btn-link btn-sm p-0 lm-sku-magnify" title="Open editor in new tab"><i class="fas fa-search"></i></button>',
                    cellClick: (e, cell) => {
                        e.preventDefault();
                        e.stopPropagation();
                        openProductInNewTab(cell.getRow().getData().sku);
                    }
                },
                {
                    title: 'Name', field: 'title', minWidth: 220, widthGrow: 4,
                    formatter: (cell) => `<a href="#" class="lm-name-link lm-open-name">${escapeHtml(cell.getValue() || '')}</a>`,
                    cellClick: (e, cell) => {
                        e.preventDefault();
                        openEditor(cell.getRow().getData().id);
                    }
                },
                { title: 'Channel', field: 'channel', minWidth: 100 },
                { title: 'Quantity', field: 'quantity', width: 90, hozAlign: 'center' },
                {
                    title: 'Price',
                    field: 'price',
                    width: 90,
                    hozAlign: 'right',
                    headerHozAlign: 'center',
                    sorter: 'number',
                    formatter: (cell) => money(cell.getValue())
                },
            ],
        });
        draftsTable.on('rowSelectionChanged', () => $('#lm-draft-selected-count').text(draftsTable.getSelectedData().length));
        draftsTable.on('tableBuilt', sizeLmTables);
        window.addEventListener('resize', sizeLmTables);
        setTimeout(sizeLmTables, 80);

        $('.lm-page-tab').on('click', function () { showPanel($(this).data('panel')); });
        $('.lm-stock-tab').on('click', function () {
            $('.lm-stock-tab').removeClass('active');
            $(this).addClass('active');
            stockFilter = $(this).data('stock');
            loadTable();
        });
        $('.lm-channel-tab').on('click', function () {
            $('.lm-channel-tab').removeClass('active');
            $(this).addClass('active');
            draftsTab = $(this).data('tab');
            loadDrafts();
        });

        $('#lm-search-btn').on('click', loadTable);
        $('#lm-clear-btn').on('click', function () {
            $('#lm-q-name,#lm-q-sku').val('');
            $('#lm-product-type').val('all');
            loadTable();
        });
        $('#lm-q-name,#lm-q-sku').on('keydown', e => { if (e.key === 'Enter') loadTable(); });

        $('#lm-draft-search-btn,#lm-draft-sort').on('click change', loadDrafts);
        $('#lm-draft-clear-btn').on('click', function () {
            $('#lm-draft-q,#lm-draft-q-sku').val('');
            loadDrafts();
        });
        $('#lm-draft-channel').on('change', function () { updatePageTitle(); loadDrafts(); });
        $('#lm-draft-q,#lm-draft-q-sku').on('keydown', e => { if (e.key === 'Enter') loadDrafts(); });

        $('#lm-import-amazon-btn').on('click', function () {
            const $btn = $(this);
            if (!confirm('Import all Amz listing details? This may take a few minutes.')) return;
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Importing…');
            $.ajax({
                url: "{{ route('listing.manager.import') }}",
                method: 'POST',
                timeout: 0,
                success: function (res) {
                    toast(res.message || 'Import complete.', res.success ? 'success' : 'error');
                    loadProductTypes();
                    loadTable();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Import failed.', 'error'),
                complete: () => $btn.prop('disabled', false).html('<i class="fas fa-cloud-download-alt me-1"></i>Import from Amz'),
            });
        });

        $('#lm-import-shopify-btn').on('click', function () {
            const $btn = $(this);
            if (!confirm('Import all Shopify products? This may take a few minutes.')) return;
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Importing…');
            $.ajax({
                url: "{{ route('listing.manager.import.shopify') }}",
                method: 'POST',
                timeout: 0,
                success: function (res) {
                    toast(res.message || 'Import complete.', res.success ? 'success' : 'error');
                    loadProductTypes();
                    loadTable();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Shopify import failed.', 'error'),
                complete: () => $btn.prop('disabled', false).html('<i class="fas fa-cloud-download-alt me-1"></i>Import from Shopify'),
            });
        });

        $('#lm-add-selected-drafts').on('click', () => openListModal((table.getSelectedData() || []).map(r => r.sku).filter(Boolean)));
        $('#lm-add-all-drafts').on('click', () => openListModal((table.getData('active') || []).map(r => r.sku).filter(Boolean)));
        $('#lm-quick-list-btn').on('click', () => showPanel('products'));

        $('#lm-select-all-channels').on('change', function () {
            const on = this.checked;
            $('#lm-channel-list .lm-channel-cb').prop('checked', on).each(function () {
                $(this).closest('.lm-channel-row').toggleClass('is-checked', on);
            });
        });

        $('#lm-add-draft-now-btn').on('click', function () {
            const channelIds = $('#lm-channel-list .lm-channel-cb:checked').map(function () { return parseInt(this.value, 10); }).get();
            if (!channelIds.length) { toast('Select at least one marketplace.', 'error'); return; }
            const $btn = $(this).prop('disabled', true).text('Adding…');
            $.ajax({
                url: "{{ route('listing.manager.drafts.add') }}",
                method: 'POST',
                data: { skus: pendingSkusForDraft, channel_ids: channelIds, include_siblings: $('#lm-include-siblings').is(':checked') ? 1 : 0 },
                success: function (res) {
                    toast(res.message || 'Drafts added.', 'success');
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListChannelModal')).hide();
                    loadTable();
                    showPanel('drafts');
                    if (channelIds[0]) $('#lm-draft-channel').val(String(channelIds[0]));
                    loadDrafts();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Failed to add drafts.', 'error'),
                complete: () => $btn.prop('disabled', false).text('Add As Draft Now'),
            });
        });

        $('#lm-manage-channels-btn,#lm-channel-settings-btn').on('click', function () {
            loadChannels().then(function () {
                renderChannelRows('#lm-manage-channel-list', allChannels, false, allChannels.filter(c => c.enabled).map(c => c.id));
                bootstrap.Modal.getOrCreateInstance(document.getElementById('lmManageChannelsModal')).show();
            });
        });
        $('#lm-save-channels-btn').on('click', function () {
            const ids = $('#lm-manage-channel-list .lm-channel-cb:checked').map(function () { return parseInt(this.value, 10); }).get();
            $.ajax({
                url: "{{ route('listing.manager.channels.save') }}",
                method: 'POST',
                data: { channel_ids: ids },
                success: function (res) {
                    toast(res.message || 'Saved.', 'success');
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('lmManageChannelsModal')).hide();
                    loadChannels();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Save failed.', 'error'),
            });
        });

        $('#lm-draft-refresh-btn').on('click', function () {
            $.ajax({
                url: "{{ route('listing.manager.drafts.refresh') }}",
                method: 'POST',
                success: res => { toast(res.message || 'Status refreshed.', 'success'); loadDrafts(); },
                error: xhr => toast(xhr.responseJSON?.message || 'Refresh failed.', 'error'),
            });
        });

        // Product detail modal (All Products → Name click)
        $('#lm-prod-tabs').on('click', '.lm-prod-tab', function () {
            setProductPane($(this).data('pane'));
        });
        $(document).on('change', '.lm-sync-siblings, .lm-sync-parent', function () {
            const isSiblings = $(this).hasClass('lm-sync-siblings');
            if (isSiblings) $('.lm-sync-siblings').prop('checked', this.checked);
            else $('.lm-sync-parent').prop('checked', this.checked);
            saveSyncPrefs();
        });
        $(document).on('click', '.lm-row-edit-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            beginMasterEdit(String($(this).attr('data-field') || ''));
        });
        $(document).on('click', '.lm-master-cancel-btn', function (e) {
            e.preventDefault();
            cancelMasterEdit();
        });
        $(document).on('click', '.lm-master-save-btn', function (e) {
            e.preventDefault();
            const field = String($(this).attr('data-field') || '');
            const value = String($('.lm-master-edit-input[data-field="' + field + '"]').val() || '');
            saveMasterField(field, value);
        });
        $(document).on('input', '.lm-master-edit-input', function () {
            const field = String($(this).attr('data-field') || '');
            const n = String($(this).val() || '').length;
            if (field === 'description_html') {
                setCharCount($('#lm-desc-char-count'), n);
            } else {
                setCharCount($(this).closest('[data-field]').find('.lm-char-count'), n);
            }
        });
        $(document).on('click', '.lm-master-sync-btn', function () {
            const sku = currentProductSku;
            if (!sku) { toast('Open a product first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const source = String($btn.attr('data-master-source') || 'content');
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Syncing…');
            const prefs = currentSyncPrefs();
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", {
                sku,
                source,
                sync_siblings: prefs.siblings ? 1 : 0,
                sync_parent: prefs.parent ? 1 : 0
            })
                .done(function (res) {
                    const pack = mergeMasterContent(res);
                    if (source === 'content' && pack.title) currentProduct.title = pack.title;
                    if (source === 'description' && pack.description) currentProduct.description = pack.description;
                    const ok = source === 'bullets'
                        ? (Array.isArray(res.bullets) && res.bullets.length > 0)
                        : (source === 'description' ? !!res.description : !!(res.has_title || res.title));
                    toast(res.message || 'Synced.', ok ? 'success' : 'error');
                })
                .fail(xhr => toast(xhr.responseJSON?.message || 'Could not sync from Product Masters.', 'error'))
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        });
        $(document).on('click', '.lm-master-apply-btn', function () {
            if (!currentProduct) { toast('Open a product first.', 'error'); return; }
            const pack = currentProduct.master_content || {};
            const which = String($(this).attr('data-apply') || '');
            if (which === 'title') {
                const pick = selectedMasterTitle();
                const title = pick ? pick.value : String(pack.title || '').trim();
                if (!title) { toast('No Title Master title to apply. Click Fetch from Title Master or add one.', 'error'); return; }
                currentProduct.title = title;
                if (productEditMode) fillProductEditForm(currentProduct);
                else renderProductInfo(currentProduct);
                $('#lm-prod-title').text(title);
                toast('Applied ' + (pick ? pick.label : 'Title Master') + ' to Product Info.', 'success');
                return;
            }
            if (which === 'description' || which === 'description_text' || which === 'description_aplus') {
                const isAplus = which === 'description_aplus';
                const description = String(isAplus
                    ? (pack.description_aplus || '')
                    : (pack.description_text != null ? pack.description_text : (pack.description || ''))).trim();
                if (!description) {
                    toast(isAplus ? 'No A+ content to apply. Click Fetch A+ first.' : 'No text description to apply. Click Fetch Text or add one.', 'error');
                    return;
                }
                currentProduct.description = description;
                if (productEditMode) fillProductEditForm(currentProduct);
                else renderProductInfo(currentProduct);
                toast('Applied ' + (isAplus ? 'A+ content' : 'text description') + ' to Product Info. Push to Marketplaces sends this description.', 'success');
            }
        });

        // Title tab: pick which Title Master row goes to marketplaces
        $(document).on('change', '.lm-title-pick', function () {
            const key = String($(this).val() || '');
            setSelectedTitleKey(key);
            const pick = selectedMasterTitle();
            if (pick) toast(pick.label + ' selected — Push to Marketplaces will send this title.', 'success');
        });
        $(document).on('click', '.lm-masters-title-row', function (e) {
            if ($(e.target).closest('button, textarea, input, a, .lm-row-edit-actions').length) return;
            const $radio = $(this).find('.lm-title-pick');
            if (!$radio.length || $radio.prop('disabled') || $radio.prop('checked')) return;
            $radio.prop('checked', true).trigger('change');
        });
        $(document).on('click', '#lm-title-fetch-btn', function () {
            const sku = currentProductSku;
            if (!sku) { toast('Open a product first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Fetching…');
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source: 'content' })
                .done(function (res) {
                    mergeMasterContent({ titles: Array.isArray(res.titles) ? res.titles : [], title: res.title || '', has_title: !!res.has_title });
                    const filled = (Array.isArray(res.titles) ? res.titles : []).filter(t => String(t.value || '').trim()).length;
                    toast(filled ? ('Fetched ' + filled + ' title(s) from Title Master. Pick the one to send.') : 'No titles on Title Master for this SKU yet.', filled ? 'success' : 'error');
                })
                .fail(xhr => toast(xhr.responseJSON?.message || 'Could not fetch from Title Master.', 'error'))
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        });

        // Bullet tab: reload bullet1..5 from Bullet Points master
        $(document).on('click', '#lm-bullets-fetch-btn', function () {
            const sku = currentProductSku;
            if (!sku) { toast('Open a product first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Fetching…');
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source: 'bullets' })
                .done(function (res) {
                    const bullets = Array.isArray(res.bullets) ? res.bullets : [];
                    mergeMasterContent({ bullets, has_bullets: bullets.length > 0 });
                    $('.lm-master-status[data-for="bullets"]').text(bullets.length ? '' : (res.message || ''));
                    toast(bullets.length ? ('Fetched ' + bullets.length + ' bullet(s) from Bullet Points.') : (res.message || 'No bullet points for this SKU yet.'), bullets.length ? 'success' : 'error');
                })
                .fail(function (xhr) {
                    const res = xhr.responseJSON || {};
                    if (Array.isArray(res.bullets)) mergeMasterContent({ bullets: res.bullets, has_bullets: res.bullets.length > 0 });
                    toast(res.message || 'Could not fetch from Bullet Points.', 'error');
                })
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        });

        // Description tab: Fetch Text (Description Master) / Fetch A+ (Main Store, stored once)
        $(document).on('click', '.lm-desc-fetch-btn', function () {
            const sku = currentProductSku;
            if (!sku) { toast('Open a product first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const kind = String($btn.attr('data-kind') || 'text');
            const pack = (currentProduct && currentProduct.master_content) || {};
            const params = { sku, source: kind === 'aplus' ? 'description_aplus' : 'description_text' };
            if (kind === 'aplus' && String(pack.description_aplus || '').trim()) {
                if (!confirm('A+ content is already stored for this SKU. Fetch it again from the Main Store and replace the stored copy?')) return;
                params.force = 1;
            }
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Fetching…');
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", params)
                .done(function (res) {
                    const patch = kind === 'aplus'
                        ? { description_aplus: String(res.description || ''), aplus_images: res.images || [], aplus_fetched_at: res.fetched_at || null, aplus_error: res.error || null, has_aplus: !!res.description, aplus_source: 'master' }
                        : { description_text: String(res.description || ''), has_description_text: !!res.description, text_source: 'master' };
                    mergeMasterContent(patch);
                    toast(res.message || 'Fetched.', res.success ? 'success' : 'error');
                })
                .fail(function (xhr) {
                    const res = xhr.responseJSON || {};
                    if (kind === 'aplus' && res.error) mergeMasterContent({ aplus_error: res.error });
                    toast(res.message || 'Could not fetch description.', 'error');
                })
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        });
        // Fetch from Variation Master: the parent's shared title / description / A+ / photos. Nothing is saved
        // here; it fills the tab so it can be applied to Product Info (or saved with Save Images).
        function fetchFromVariationMaster($btn, source, onDone) {
            const sku = currentProductSku;
            if (!sku) { toast('Open a product first.', 'error'); return; }
            if ($btn.data('loading')) return;
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Fetching…');
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source })
                .done(function (res) { onDone(res || {}); })
                .fail(function (xhr) {
                    toast((xhr.responseJSON && xhr.responseJSON.message) || 'Nothing found in Variation Master.', 'error');
                })
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        }
        $(document).on('click', '#lm-title-fetch-variation-btn', function () {
            fetchFromVariationMaster($(this), 'variation_title', function (res) {
                const title = String(res.title || '').trim();
                if (!title) { toast(res.message || 'No title in Variation Master.', 'error'); return; }
                mergeMasterContent({ variation_title: title });
                setSelectedTitleKey('variation_title');
                toast('Loaded the Variation Master title (' + title.length + ' chars) and selected it. Click Apply Selected to Product Info to use it.', 'success');
            });
        });
        $(document).on('click', '.lm-var-desc-fetch-btn', function () {
            const isAplus = String($(this).attr('data-kind') || 'text') === 'aplus';
            fetchFromVariationMaster($(this), isAplus ? 'variation_aplus' : 'variation_description', function (res) {
                const body = String(res.description || '').trim();
                if (!body) { toast(res.message || 'Nothing found in Variation Master.', 'error'); return; }
                mergeMasterContent(isAplus
                    ? { description_aplus: body, aplus_images: [], aplus_fetched_at: null, aplus_error: null, has_aplus: true, aplus_source: 'variation' }
                    : { description_text: body, has_description_text: true, text_source: 'variation' });
                if (isAplus) {
                    // A+ has its own "A+" tick in Push to Marketplaces; it is not written over the plain description.
                    toast('A+ content loaded from Variation Master. Tick "A+" in Push to Marketplaces to send it to eBay.', 'success');
                    return;
                }
                // Push to Marketplaces sends the Product Info description, so the fetched content becomes it right
                // away (otherwise the old description would be sent and the listing would look unchanged).
                if (currentProduct) {
                    currentProduct.description = body;
                    if (productEditMode) fillProductEditForm(currentProduct);
                    else renderProductInfo(currentProduct);
                }
                toast('Description loaded from Variation Master and set as the description to push. Push to Marketplaces sends it.', 'success');
            });
        });
        $('#lm-img-fetch-variation-btn').on('click', function () {
            if (!currentProduct) { toast('Open a product first.', 'error'); return; }
            fetchFromVariationMaster($(this), 'variation_images', function (res) {
                const images = (Array.isArray(res.images) ? res.images : []).map(u => String(u || '').trim()).filter(Boolean).slice(0, 20);
                if (!images.length) { toast(res.message || 'No images in Variation Master.', 'error'); return; }
                if (!imagesEditMode) setImagesEditMode(true);
                currentImages = images;
                drawProductImages();
                toast('Fetched ' + images.length + ' image(s) from Variation Master. Review, then click Save Images to store (Cancel keeps the previous gallery).', 'success');
            });
        });
        $('#lm-prod-update-btn').on('click', function () {
            if (!currentProductSku) return;
            const $btn = $(this).prop('disabled', true);
            openProductModal(currentProductSku, null, { refresh: true });
            setTimeout(() => $btn.prop('disabled', false), 800);
        });
        $('#lm-prod-edit-btn').on('click', function () {
            if (!currentProduct) { toast('Load a product first.', 'error'); return; }
            setProductEditMode(true);
        });
        $('#lm-prod-cancel-edit-btn').on('click', function () {
            setProductEditMode(false);
        });
        $('#lm-prod-save-btn').on('click', function () {
            if (!currentProductSku) return;
            const $btn = $(this);
            if ($btn.data('loading')) return;
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving…');
            $.ajax({
                url: "{{ url('/listing-manager/product/save') }}",
                method: 'POST',
                data: collectProductEditFields(),
                success: function (res) {
                    toast(res.message || 'Saved.', 'success');
                    if (currentProduct) {
                        currentProduct = Object.assign({}, currentProduct, collectProductEditFields());
                        $('#lm-prod-title').text(currentProduct.title || currentProduct.sku || 'Product');
                    }
                    loadTable();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Could not save product.', 'error'),
                complete: function () {
                    $btn.data('loading', false).prop('disabled', false).html('<i class="fas fa-save me-1"></i>Save Changes');
                }
            });
        });
        function productChannelFlags(p) {
            const listed = new Set();
            const drafted = new Set();
            const listedIds = new Set();
            const draftedIds = new Set();
            (p && p.listed_on ? p.listed_on : []).forEach(function (r) {
                listed.add(String(r.channel || '').toLowerCase());
                if (r.channel_id) listedIds.add(Number(r.channel_id));
            });
            (p && p.drafts ? p.drafts : []).forEach(function (r) {
                const name = String(r.channel || '').toLowerCase();
                const id = Number(r.channel_id || 0);
                if (String(r.status || '') === 'listed') {
                    listed.add(name);
                    if (id) listedIds.add(id);
                } else {
                    drafted.add(name);
                    if (id) draftedIds.add(id);
                }
            });
            // Exists on the marketplace (maybe inactive) but not "Active" here: still updatable.
            const updatable = new Map();
            (p && p.updatable_on ? p.updatable_on : []).forEach(function (r) {
                const info = { state: String(r.state || 'unknown'), listing_id: r.listing_id || '' };
                updatable.set(String(r.channel || '').toLowerCase(), info);
                if (r.channel_id) updatable.set('#' + Number(r.channel_id), info);
            });
            return { listed, drafted, listedIds, draftedIds, updatable };
        }

        function channelIsListed(c, flags) {
            const name = String(c.channel || '').toLowerCase();
            return !!(flags && ((flags.listed && flags.listed.has(name)) || (flags.listedIds && flags.listedIds.has(Number(c.id)))));
        }

        function channelUpdatableInfo(c, flags) {
            if (!flags || !flags.updatable) return null;
            return flags.updatable.get(String(c.channel || '').toLowerCase()) || flags.updatable.get('#' + Number(c.id)) || null;
        }

        function selectedPushSelection() {
            const updateIds = [];
            const draftIds = [];
            $('#lm-prod-push-channels .lm-channel-cb:checked:not(:disabled)').each(function () {
                const id = parseInt(this.value, 10);
                if (!(id > 0)) return;
                if (this.dataset.mode === 'draft') draftIds.push(id);
                else updateIds.push(id);
            });
            return { updateIds, draftIds };
        }

        function updatePushActionLabel() {
            const $btn = $('#lm-push-now-btn');
            if ($btn.data('loading')) return;
            const picked = selectedPushSelection();
            let html = '<i class="fas fa-cloud-upload-alt me-1"></i>Push Updates';
            if (picked.draftIds.length && !picked.updateIds.length) {
                html = '<i class="fas fa-file-alt me-1"></i>Send to Drafts';
            } else if (picked.draftIds.length && picked.updateIds.length) {
                html = '<i class="fas fa-cloud-upload-alt me-1"></i>Push &amp; Create Drafts';
            }
            $btn.html(html);
        }

        function syncListedSelectAll() {
            const boxes = $('#lm-prod-push-channels .lm-channel-cb[data-mode="update"]:not(:disabled)');
            $('#lm-push-select-all').prop('checked', boxes.length > 0 && boxes.filter(':checked').length === boxes.length);
        }

        function openDraftsForChannels(channelIds) {
            const pushModal = document.getElementById('lmProductPushModal');
            const productModal = document.getElementById('lmProductModal');
            if (pushModal) {
                const inst = bootstrap.Modal.getInstance(pushModal);
                if (inst) inst.hide();
            }
            if (productModal) {
                const inst = bootstrap.Modal.getInstance(productModal);
                if (inst) inst.hide();
            }
            showPanel('drafts');
            if (channelIds && channelIds[0]) $('#lm-draft-channel').val(String(channelIds[0]));
            loadDrafts();
        }

        // Listed channels update in place. Unlisted channels can be selected to create a Channel Listings draft.
        function renderPushChannelRows(channels, prechecked, flags) {
            const checked = new Set((prechecked || []).map(Number));
            const drafted = flags && flags.drafted ? flags.drafted : new Set();
            const draftedIds = flags && flags.draftedIds ? flags.draftedIds : new Set();
            $('#lm-prod-push-channels').html(channels.map(function (c) {
                const src = logoSrc(c.logo);
                const name = String(c.channel || '').toLowerCase();
                const isListed = channelIsListed(c, flags);
                const updatable = !isListed ? channelUpdatableInfo(c, flags) : null;
                const canPush = isListed || !!updatable;
                const inDraft = !canPush && (drafted.has(name) || draftedIds.has(Number(c.id)));
                const mode = canPush ? 'update' : 'draft';
                const on = canPush && checked.has(Number(c.id));
                let badge = '<span class="lm-push-badge create">Create draft</span>';
                let hint = 'Not listed yet. Selecting this creates a draft in Channel Listings.';
                if (isListed) {
                    badge = '<span class="lm-push-badge listed">Listed</span>';
                    hint = 'Updates the existing listing in place.';
                } else if (updatable) {
                    badge = `<span class="lm-push-badge ${updatable.state === 'inactive' ? 'draft' : 'listed'}">${updatable.state === 'inactive' ? 'Inactive · update' : 'Can update'}</span>`;
                    hint = 'This SKU already exists on ' + c.channel + (updatable.state === 'inactive' ? ' but is inactive there' : '') + '. Selected fields update that product in place.';
                } else if (inDraft) {
                    badge = '<span class="lm-push-badge draft">In drafts</span>';
                    hint = 'A draft already exists. Selecting this updates that draft in Channel Listings.';
                }
                return `<label class="lm-channel-row ${on ? 'is-checked' : ''}" title="${escapeHtml(hint)}">
                    <span class="lm-ch-main">
                        <input type="checkbox" class="form-check-input lm-channel-cb" data-mode="${mode}" value="${c.id}" ${on ? 'checked' : ''}>
                    ${src ? `<img src="${escapeHtml(src)}" alt="">` : '<span class="lm-thumb-empty"><i class="fas fa-store"></i></span>'}
                    <span class="fw-semibold">${escapeHtml(c.channel)}</span>
                    </span>
                    ${badge}
                </label>`;
            }).join('') || '<div class="text-muted small">No marketplaces enabled. Use Add Marketplaces first.</div>');
            $('#lm-prod-push-channels').off('change', '.lm-channel-cb').on('change', '.lm-channel-cb', function () {
                $(this).closest('.lm-channel-row').toggleClass('is-checked', this.checked);
                syncListedSelectAll();
                updatePushActionLabel();
            });
            updatePushActionLabel();
        }

        function selectedPushParts() {
            const parts = [];
            if ($('#lm-push-part-title').is(':checked')) parts.push('title');
            if ($('#lm-push-part-bullets').is(':checked')) parts.push('bullets');
            if ($('#lm-push-part-description').is(':checked')) parts.push('description');
            if ($('#lm-push-part-aplus').is(':checked')) parts.push('aplus');
            if ($('#lm-push-part-price').is(':checked')) parts.push('price');
            if ($('#lm-push-part-images').is(':checked')) parts.push('images');
            if ($('#lm-push-part-dim-wt').is(':checked')) parts.push('dim_wt');
            if ($('#lm-push-part-variation-type').is(':checked')) parts.push('variation_type');
            if ($('#lm-push-part-variation-name').is(':checked')) parts.push('variation_name');
            return parts;
        }

        // Values fetched from Variation Master for the Push modal (A+ when the A+ card is empty, and this SKU's
        // Variation Type / Name). Reset every time the modal opens.
        let pushVM = { sku: '', aplus: '', type: '', name: '', attrsState: 'idle', aplusState: 'idle', attrsMsg: '', aplusMsg: '' };

        function loadPushVariationAttrs() {
            const sku = currentProductSku;
            if (!sku || pushVM.attrsState === 'loading' || pushVM.attrsState === 'done') return;
            pushVM.attrsState = 'loading';
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source: 'variation_attributes' })
                .done(function (res) {
                    if (pushVM.sku !== sku) return;
                    pushVM.type = String((res && res.variation_type) || '').trim();
                    pushVM.name = String((res && res.variation_name) || '').trim();
                    pushVM.attrsMsg = String((res && res.message) || '');
                    pushVM.attrsState = 'done';
                })
                .fail(function (xhr) {
                    if (pushVM.sku !== sku) return;
                    pushVM.attrsMsg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load Variation Type / Name from Variation Master.';
                    pushVM.attrsState = 'done';
                })
                .always(function () { if (pushVM.sku === sku) refreshPushPreview(); });
        }

        function loadPushVariationAplus() {
            const sku = currentProductSku;
            if (!sku || pushVM.aplusState === 'loading' || pushVM.aplusState === 'done') return;
            pushVM.aplusState = 'loading';
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source: 'variation_aplus' })
                .done(function (res) {
                    if (pushVM.sku !== sku) return;
                    pushVM.aplus = String((res && res.description) || '').trim();
                    pushVM.aplusMsg = String((res && res.message) || '');
                    pushVM.aplusState = 'done';
                })
                .fail(function (xhr) {
                    if (pushVM.sku !== sku) return;
                    pushVM.aplusMsg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the A+ content from Variation Master.';
                    pushVM.aplusState = 'done';
                })
                .always(function () { if (pushVM.sku === sku) refreshPushPreview(); });
        }

        // What the modal currently shows (edit form when editing, otherwise the loaded product),
        // plus bullets from the Bullet tab and the gallery from the Images tab.
        function collectPushFields() {
            const p = currentProduct || { sku: currentProductSku };
            const base = productEditMode ? collectProductEditFields() : {
                sku: currentProductSku,
                title: p.title || '',
                upc: p.upc || '',
                vendor: p.vendor || '',
                manufacturer: p.manufacturer || '',
                product_type: p.product_type || '',
                tags: p.tags || '',
                price: p.price != null ? p.price : '',
                sale_price: p.sale_price != null ? p.sale_price : '',
                condition: p.condition || '',
                short_description: p.short_description || '',
                meta_title: p.meta_title || '',
                seo_description: p.seo_description || '',
                description: p.description || '',
            };
            const pack = (p.master_content && typeof p.master_content === 'object') ? p.master_content : {};
            const bullets = (Array.isArray(pack.bullets) ? pack.bullets : [])
                .map(b => stripLeadingBulletNum(String(b || '')).trim()).filter(Boolean).slice(0, 5);
            const desc = String(base.description || '').trim() || String(pack.description || '').trim();
            const pickedTitle = selectedMasterTitle();
            return Object.assign({}, base, {
                title: pickedTitle && pickedTitle.value ? pickedTitle.value : String(base.title || ''),
                title_source: pickedTitle && pickedTitle.value ? pickedTitle.label : (String(base.title || '').trim() ? 'Product Info' : ''),
                description: desc,
                // A+ already fetched into the A+ card wins; otherwise the Variation Master A+ loaded for this push.
                aplus: String(pack.description_aplus || '').trim() || String(pushVM.aplus || '').trim(),
                variation_type: pushVM.type,
                variation_name: pushVM.name,
                bullets: bullets,
                images: currentImages.slice(),
            });
        }

        function renderPushPreview(fields, parts) {
            const cells = [];
            const add = (key, label, text, emptyText) => {
                if (!parts.includes(key)) return;
                const v = String(text == null ? '' : text).trim();
                const none = String(emptyText || '').trim() || 'Nothing to send — will be skipped';
                cells.push(`<div class="cell ${v ? '' : 'is-empty'}"><div class="k">${label}</div><div class="v" title="${escapeHtml(v || none)}">${v ? escapeHtml(v) : escapeHtml(none)}</div></div>`);
            };
            add('title', fields.title_source ? ('Title (' + fields.title_source + ')') : 'Title', fields.title);
            add('bullets', 'Bullet points', fields.bullets.length ? (fields.bullets.length + ' bullet(s): ' + fields.bullets[0]) : '');
            add('description', 'Description', fields.description ? (String(fields.description).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160)) : '');
            const aplusEmpty = pushVM.aplusState === 'loading' ? 'Loading A+ from Variation Master…' : (pushVM.aplusMsg || '');
            add('aplus', 'A+ (eBay description)', fields.aplus ? (fields.aplus.length.toLocaleString() + ' chars: ' + String(fields.aplus).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140)) : '', aplusEmpty);
            const varEmpty = pushVM.attrsState === 'loading' ? 'Loading from Variation Master…' : (pushVM.attrsMsg || '');
            add('variation_type', 'Variation Type (Variation Master)', fields.variation_type, varEmpty);
            add('variation_name', 'Variation Name (Variation Master)', fields.variation_name, varEmpty);
            add('price', 'Price', fields.price !== '' && fields.price != null && Number(fields.price) > 0 ? money(fields.price) : '');
            add('images', 'Images', fields.images.length ? (fields.images.length + ' image(s), main: ' + fields.images[0]) : '');
            const pkgP = currentProduct || {};
            const pkgText = [pkgP.package_dimensions, pkgP.package_weight].map(v => String(v || '').trim()).filter(Boolean).join(' · ');
            add('dim_wt', 'Dim & Wt (Dim/Wt Master)', pkgText, 'Read from Dim/Wt Master when pushed');
            $('#lm-push-preview').html(cells.join('') || '<div class="text-muted small">Tick at least one field above.</div>');
        }

        function refreshPushPreview() {
            if (!currentProductSku) return;
            renderPushPreview(collectPushFields(), selectedPushParts());
        }

        function renderPushPending(channelIds) {
            const rows = channelIds.map(function (id) {
                const ch = allChannels.find(c => Number(c.id) === Number(id));
                const name = ch ? ch.channel : ('Channel ' + id);
                return `<div class="lm-push-status-row" data-channel-id="${id}">
                    <span class="ico text-muted"><i class="fas fa-clock"></i></span>
                    <div><strong>${escapeHtml(name)}</strong><div class="text-muted">Waiting…</div></div>
                </div>`;
            });
            $('#lm-push-results').removeClass('d-none').html('<div class="lm-push-summary is-running" id="lm-push-summary"><i class="fas fa-spinner fa-spin"></i> Saving to Product Master…</div>' + rows.join(''));
            const box = document.getElementById('lm-push-results');
            if (box) box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        function setPushSummary(html, cls) {
            let $s = $('#lm-push-summary');
            if (!$s.length) {
                $('#lm-push-results').removeClass('d-none').prepend('<div class="lm-push-summary" id="lm-push-summary"></div>');
                $s = $('#lm-push-summary');
            }
            $s.attr('class', 'lm-push-summary ' + (cls || '')).html(html);
        }

        function ajaxErrorMessage(xhr, fallback) {
            const res = (xhr && xhr.responseJSON) || null;
            if (res) {
                if (res.errors && typeof res.errors === 'object') {
                    const parts = [];
                    Object.keys(res.errors).forEach(function (k) {
                        const v = res.errors[k];
                        parts.push(Array.isArray(v) ? v[0] : String(v));
                    });
                    if (parts.length) return parts.join(' ');
                }
                if (res.message) return String(res.message);
            }
            if (xhr && xhr.statusText === 'timeout') return 'Timed out waiting for the server (it did not answer in time).';
            if (xhr && xhr.statusText === 'abort') return 'Request was cancelled.';
            if (xhr && xhr.status === 0) return 'Network error — no response from the server (connection dropped or blocked).';
            if (xhr && xhr.status) return 'Request failed (' + xhr.status + (xhr.statusText ? ' ' + xhr.statusText : '') + ').';
            return fallback || 'Request failed.';
        }

        function failRemainingPushRows(message) {
            $('#lm-push-results .lm-push-status-row').each(function () {
                const $row = $(this);
                const cls = String($row.attr('class') || '');
                if (/\b(ok|fail|text-muted)\b/.test(cls)) return;
                setPushRowStatus(parseInt($row.attr('data-channel-id'), 10), 'fail', message);
            });
        }

        function setPushRowStatus(id, state, message, mode) {
            const ch = allChannels.find(c => Number(c.id) === Number(id));
            const name = ch ? ch.channel : ('Channel ' + id);
            const $row = $('#lm-push-results .lm-push-status-row[data-channel-id="' + id + '"]');
            let ico = '<i class="fas fa-clock"></i>';
            let cls = '';
            let badge = '';
            if (state === 'updating') {
                ico = '<i class="fas fa-spinner fa-spin"></i>';
            } else if (state === 'ok') {
                ico = '<i class="fas fa-check-circle"></i>';
                cls = 'ok';
                badge = mode === 'draft'
                    ? '<span class="lm-push-badge draft">Draft only</span>'
                    : '<span class="lm-push-badge listed">Live updated</span>';
            } else if (state === 'skipped') {
                ico = '<i class="fas fa-minus-circle"></i>';
                cls = 'text-muted';
                badge = '<span class="lm-push-badge skipped">Skipped</span>';
            } else if (state === 'fail') {
                ico = '<i class="fas fa-times-circle"></i>';
                cls = 'fail';
            }
            const html = `<span class="ico">${ico}</span>
                <div><strong>${escapeHtml(name)}</strong> ${badge}
                <div class="${cls || 'text-muted'}">${escapeHtml(message || '')}</div></div>`;
            if ($row.length) {
                $row.attr('class', 'lm-push-status-row ' + cls).html(html);
            } else {
                $('#lm-push-results').append('<div class="lm-push-status-row ' + cls + '" data-channel-id="' + id + '">' + html + '</div>');
            }
        }

        function renderPushResults(rows, fallback) {
            if (!rows.length) {
                $('#lm-push-results').removeClass('d-none').html('<div class="fail">' + escapeHtml(fallback || 'No marketplace results returned.') + '</div>');
                return;
            }
            $('#lm-push-results').removeClass('d-none').html(rows.map(function (r) {
                const ok = !!r.success;
                const mode = String(r.mode || '');
                const badge = mode === 'live'
                    ? '<span class="lm-push-badge listed">Live</span>'
                    : (mode === 'draft' ? '<span class="lm-push-badge draft">Draft only</span>' : '');
                return `<div class="lm-push-status-row ${ok ? 'ok' : 'fail'}">
                    <span class="ico">${ok ? '<i class="fas fa-check-circle"></i>' : '<i class="fas fa-times-circle"></i>'}</span>
                    <div><strong>${escapeHtml(r.channel || r.marketplace || 'Channel')}</strong> ${badge}
                    <div>${escapeHtml(r.message || (ok ? 'Updated.' : 'Failed.'))}</div></div>
                </div>`;
            }).join(''));
        }

        let pushInFlight = false;

        function openProductPushModal() {
            if (!currentProductSku) { toast('Open a product first.', 'error'); return; }
            if (pushInFlight) return;
            const $openBtn = $('#lm-prod-push-btn');
            if ($openBtn.data('loading')) return;
            const openIdle = $openBtn.html();
            $openBtn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading…');
            $('#lm-push-results').addClass('d-none').empty();
            $('#lm-push-modal-sub').text((currentProduct && currentProduct.title ? currentProduct.title + ' · ' : '') + currentProductSku);
            // Nothing is ticked by default except Dim & Wt, which should always follow a product update.
            $('#lm-push-parts input[type="checkbox"]').prop('checked', false);
            $('#lm-push-part-dim-wt').prop('checked', true);
            pushVM = { sku: currentProductSku, aplus: '', type: '', name: '', attrsState: 'idle', aplusState: 'idle', attrsMsg: '', aplusMsg: '' };
            $('#lm-push-now-btn').prop('disabled', false).html('<i class="fas fa-cloud-upload-alt me-1"></i>Push Updates');
            refreshPushPreview();
            $('#lm-prod-push-channels').html('<div class="text-muted small"><i class="fas fa-spinner fa-spin me-1"></i>Loading marketplaces…</div>');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('lmProductPushModal')).show();
            const flags = productChannelFlags(currentProduct);
            loadChannels().then(function () {
                const enabled = allChannels.filter(c => c.enabled);
                const canPush = c => channelIsListed(c, flags) || !!channelUpdatableInfo(c, flags);
                const extra = allChannels.filter(c => !c.enabled && canPush(c));
                const list = extra.concat(enabled).sort((a, b) => {
                    const rank = c => channelIsListed(c, flags) ? 0 : (channelUpdatableInfo(c, flags) ? 1 : 2);
                    return rank(a) - rank(b) || String(a.channel || '').localeCompare(String(b.channel || ''));
                });
                const pre = list.filter(canPush).map(c => c.id);
                renderPushChannelRows(list, pre, flags);
                syncListedSelectAll();
            }).fail(function () {
                toast('Could not load marketplaces.', 'error');
            }).always(function () {
                $openBtn.data('loading', false).prop('disabled', false).html(openIdle);
            });
        }

        $('#lm-prod-push-btn').on('click', function () {
            openProductPushModal();
        });
        $('#lm-push-parts').on('change', 'input', function () {
            // Ticking these fetches the value from Variation Master (once per modal opening).
            if (this.checked && (this.id === 'lm-push-part-variation-type' || this.id === 'lm-push-part-variation-name')) {
                loadPushVariationAttrs();
            }
            if (this.checked && this.id === 'lm-push-part-aplus') {
                const pack = (currentProduct && currentProduct.master_content) || {};
                if (!String(pack.description_aplus || '').trim()) loadPushVariationAplus();
            }
            refreshPushPreview();
        });
        $('#lm-push-select-all').on('change', function () {
            const on = this.checked;
            $('#lm-prod-push-channels .lm-channel-cb[data-mode="update"]:not(:disabled)').prop('checked', on).each(function () {
                $(this).closest('.lm-channel-row').toggleClass('is-checked', on);
            });
            updatePushActionLabel();
        });
        document.getElementById('lmProductPushModal').addEventListener('hide.bs.modal', function (e) {
            if (pushInFlight) e.preventDefault();
        });

        // Polls a background push job until the worker stores its result (or we give up after 20 min).
        async function waitForPushJob(token, onTick) {
            const started = Date.now();
            const deadline = started + 20 * 60 * 1000;
            let misses = 0;
            while (Date.now() < deadline) {
                await new Promise(r => setTimeout(r, 3000));
                let job = null;
                try {
                    job = await $.ajax({
                        url: "{{ url('/listing-manager/product/push/status') }}/" + encodeURIComponent(token),
                        method: 'GET',
                    timeout: 30000,
                });
                    misses = 0;
            } catch (xhr) {
                    if (xhr && xhr.status === 404) {
                        // A single miss happens when cache:clear races the first poll. Keep watching briefly.
                        if (++misses >= 8) {
                            return { success: false, message: (xhr.responseJSON && xhr.responseJSON.message) || 'The background update is no longer tracked.', results: [] };
                        }
                        continue;
                    }
                    // transient network/gateway hiccup: keep polling unless it persists
                    if (++misses >= 10) {
                        return { success: false, message: ajaxErrorMessage(xhr, 'Lost contact with the server while waiting for the marketplace update.'), results: [] };
                    }
                    continue;
                }
                const status = String(job && job.status || '');
                if (status === 'done' || status === 'failed' || status === 'missing') return job;
                if (onTick) onTick(Math.round((Date.now() - started) / 1000));
            }
            return { success: false, message: 'Timed out after 20 minutes waiting for the marketplace to finish; check the listing directly.', results: [] };
        }

        // Runs the update-only push for one or more channels and reports per-channel results.
        async function runMarketplaceUpdate(channelIds, fields, parts, opts) {
            const o = opts || {};
            let ok = 0, fail = 0, skipped = 0;
            const results = [];
            for (let i = 0; i < channelIds.length; i++) {
                const id = channelIds[i];
                const ch = allChannels.find(c => Number(c.id) === Number(id));
                const name = ch ? ch.channel : ('Channel ' + id);
                if (o.onProgress) o.onProgress(i, channelIds.length, name);
                if (o.rows) setPushRowStatus(id, 'updating', 'Updating ' + name + '…');
                try {
                    let res = await $.ajax({
                        url: "{{ url('/listing-manager/product/push') }}",
                        method: 'POST',
                        data: Object.assign({}, fields, { channel_ids: [id], parts, skip_save: 1, update_only: 1, background: 1 }),
                        timeout: 180000,
                    });
                    if (res && res.queued && res.token) {
                        res = await waitForPushJob(res.token, function (elapsedSec) {
                            if (o.rows) setPushRowStatus(id, 'updating', 'Updating ' + name + '… (' + elapsedSec + 's — the marketplace is still processing)');
                        });
                    }
                    const row = (res.results && res.results[0]) ? res.results[0] : null;
                    const mode = row ? String(row.mode || '') : '';
                    if (row && mode === 'skipped') {
                        skipped++;
                        if (o.rows) setPushRowStatus(id, 'skipped', row.message || 'Not listed here — skipped.', mode);
                    } else if (row && row.success) {
                        ok++;
                        if (o.rows) setPushRowStatus(id, 'ok', row.message || 'Updated.', mode);
                    } else {
                        fail++;
                        if (o.rows) setPushRowStatus(id, 'fail', (row && row.message) || res.message || 'Update failed.', mode);
                    }
                    results.push({ id, name, row, res });
                } catch (xhr) {
                    fail++;
                    const msg = (xhr && xhr.message && !xhr.status)
                        ? ('Script error: ' + xhr.message)
                        : ajaxErrorMessage(xhr, 'Could not update this marketplace.');
                    if (o.rows) setPushRowStatus(id, 'fail', msg);
                    results.push({ id, name, row: null, error: msg });
                }
                if (o.onDone) o.onDone(ok, fail, skipped, channelIds.length);
            }
            return { ok, fail, skipped, results };
        }

        function pushSummaryHtml(out, total, done) {
            const bits = [];
            bits.push('<span class="ok"><i class="fas fa-check-circle me-1"></i>' + out.ok + ' updated</span>');
            bits.push('<span class="fail"><i class="fas fa-times-circle me-1"></i>' + out.fail + ' failed</span>');
            bits.push('<span class="skipped"><i class="fas fa-minus-circle me-1"></i>' + out.skipped + ' skipped</span>');
            const head = done
                ? '<span>Done — ' + total + ' marketplace(s):</span>'
                : '<span><i class="fas fa-spinner fa-spin me-1"></i>Updating ' + Math.min(out.ok + out.fail + out.skipped + 1, total) + ' of ' + total + '…</span>';
            return head + bits.join('');
        }

        async function createChannelDrafts(draftIds) {
            const sku = String((currentProduct && currentProduct.sku) || currentProductSku || '').trim();
            return $.ajax({
                url: "{{ route('listing.manager.drafts.add') }}",
                method: 'POST',
                data: { skus: [sku], channel_ids: draftIds },
                timeout: 120000,
            });
        }

        $('#lm-push-now-btn').on('click', async function () {
            const picked = selectedPushSelection();
            const channelIds = picked.updateIds;
            const draftIds = picked.draftIds;
            if (!channelIds.length && !draftIds.length) { toast('Select at least one marketplace.', 'error'); return; }
            const parts = selectedPushParts();
            if (channelIds.length && !parts.length) { toast('Tick at least one field to update.', 'error'); return; }
            if (channelIds.length && (pushVM.attrsState === 'loading' || pushVM.aplusState === 'loading')) {
                toast('Still loading from Variation Master. Try again in a moment.', 'error');
                return;
            }
            const $btn = $(this);
            if ($btn.data('loading') || pushInFlight) return;
            const idleHtml = $btn.html();
            pushInFlight = true;
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving…');
            $('#lm-prod-push-btn').prop('disabled', true);
            renderPushPending(draftIds.concat(channelIds));
            let finalLabel = idleHtml;
            let draftNote = '';
            let goDrafts = null;
            try {
                if (draftIds.length) {
                    if (!channelIds.length) {
                        setPushSummary('<i class="fas fa-spinner fa-spin me-1"></i>Creating drafts…', 'is-running');
                    }
                    draftIds.forEach(function (id) { setPushRowStatus(id, 'updating', 'Creating draft…'); });
                    try {
                        const draftRes = await createChannelDrafts(draftIds);
                        draftIds.forEach(function (id) { setPushRowStatus(id, 'ok', 'Sent to Channel Listings drafts.', 'draft'); });
                        draftNote = (draftRes && draftRes.message) || ('Sent ' + draftIds.length + ' marketplace(s) to drafts.');
                        if (!channelIds.length) {
                            toast(draftNote, 'success');
                            goDrafts = draftIds.slice();
                            return;
                        }
                    } catch (xhr) {
                        const msg = ajaxErrorMessage(xhr, 'Could not create drafts.');
                        draftIds.forEach(function (id) { setPushRowStatus(id, 'fail', msg); });
                        if (!channelIds.length) {
                            toast(msg, 'error');
                            return;
                        }
                        draftNote = 'Drafts were not created: ' + msg + '. ';
                    }
                }
                const fields = collectPushFields();
                // Only the ticked parts travel: keeps validation surface small and never overwrites
                // unrelated Product Master columns during a push.
                const pushFields = { sku: fields.sku || currentProductSku };
                if (parts.includes('title')) pushFields.title = String(fields.title || '');
                if (parts.includes('description')) pushFields.description = String(fields.description || '');
                if (parts.includes('price')) {
                    if (fields.price !== '' && fields.price != null) pushFields.price = fields.price;
                    if (fields.sale_price !== '' && fields.sale_price != null) pushFields.sale_price = fields.sale_price;
                }
                if (parts.includes('aplus')) pushFields.aplus = String(fields.aplus || '');
                if (parts.includes('variation_type') || parts.includes('variation_name')) {
                    pushFields.variation_type = String(fields.variation_type || '');
                    pushFields.variation_name = String(fields.variation_name || '');
                }
                if (parts.includes('bullets') && fields.bullets.length) pushFields.bullets = fields.bullets;
                if (parts.includes('images') && fields.images.length) pushFields.images = fields.images;

                // Persist to Product Master first so the marketplaces and our masters stay in step.
                // A title picked from Title Master is already stored there, so it is not written back
                // (that would overwrite the other Title 170/100/80 columns with the same text).
                const saveData = Object.assign({}, pushFields);
                delete saveData.price;
                delete saveData.sale_price;
                // A+ and the variation type / name come from Variation Master and are not Product Info fields.
                delete saveData.aplus;
                delete saveData.variation_type;
                delete saveData.variation_name;
                const titleFromMaster = !!(fields.title_source && fields.title_source !== 'Product Info');
                if (titleFromMaster) delete saveData.title;
                if (Object.keys(saveData).length > 1) {
                    try {
                        await $.ajax({
                            url: "{{ url('/listing-manager/product/save') }}",
                            method: 'POST',
                            data: saveData,
                            timeout: 90000,
                        });
                    } catch (xhr) {
                        const msg = ajaxErrorMessage(xhr, 'Could not save product before pushing.');
                        setPushSummary('<i class="fas fa-times-circle me-1"></i>Nothing was pushed — saving to Product Master failed: ' + escapeHtml(msg), 'is-error');
                        failRemainingPushRows('Not pushed — Product Master save failed.');
                        toast('Push stopped: ' + msg, 'error');
                        return;
                    }
                }

                const total = channelIds.length;
                setPushSummary(pushSummaryHtml({ ok: 0, fail: 0, skipped: 0 }, total, false), 'is-running');
                const out = await runMarketplaceUpdate(channelIds, pushFields, parts, {
                    rows: true,
                    onProgress: (i, n) => $btn.html('<i class="fas fa-spinner fa-spin me-1"></i>' + (i + 1) + '/' + n),
                    onDone: (ok, fail, skipped, n) => setPushSummary(pushSummaryHtml({ ok, fail, skipped }, n, ok + fail + skipped >= n), ok + fail + skipped >= n ? (fail ? 'is-error' : '') : 'is-running'),
                });
                setPushSummary(pushSummaryHtml(out, total, true), out.fail ? 'is-error' : '');
                const summary = (draftNote ? draftNote + ' ' : '') + 'Updated ' + out.ok + ' marketplace(s)'
                    + (out.fail ? (', ' + out.fail + ' failed') : '')
                    + (out.skipped ? (', ' + out.skipped + ' skipped') : '') + '.';
                toast(summary, out.fail === 0 && !draftNote.startsWith('Drafts were not created') ? 'success' : 'error');
            if (currentProduct) {
                    const patch = Object.assign({}, pushFields);
                    delete patch.aplus;
                    delete patch.variation_type;
                    delete patch.variation_name;
                    delete patch.bullets;
                    delete patch.images;
                    currentProduct = Object.assign({}, currentProduct, patch, { images: currentImages.slice() });
                $('#lm-prod-title').text(currentProduct.title || currentProduct.sku || 'Product');
                    if (!productEditMode) renderProductInfo(currentProduct);
            }
            loadTable();
                finalLabel = '<i class="fas fa-redo me-1"></i>Push Again';
            } catch (err) {
                const msg = (err && err.message) ? err.message : String(err || 'Unexpected error');
                setPushSummary('<i class="fas fa-times-circle me-1"></i>Push stopped: ' + escapeHtml(msg), 'is-error');
                failRemainingPushRows('Not pushed — ' + msg);
                toast('Push stopped: ' + msg, 'error');
                if (window.console) console.error('Listing Manager push failed', err);
            } finally {
                pushInFlight = false;
                $btn.data('loading', false).prop('disabled', false).html(finalLabel);
            $('#lm-prod-push-btn').prop('disabled', false);
                if (goDrafts) openDraftsForChannels(goDrafts);
            }
        });
        $('#lm-prod-content').on('click', '.lm-create-listing-btn', function () {
            const sku = String($(this).data('sku') || currentProductSku || '').trim();
            const channelId = parseInt($(this).data('channel-id'), 10);
            if (!sku || !channelId) { toast('Missing channel or SKU.', 'error'); return; }
            const $btn = $(this).prop('disabled', true).text('Creating…');
            $.ajax({
                url: "{{ route('listing.manager.drafts.add') }}",
                method: 'POST',
                data: { skus: [sku], channel_ids: [channelId] },
                success: function (res) {
                    toast(res.message || 'Draft created.', 'success');
                    openProductModal(sku);
                    loadTable();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Could not create listing draft.', 'error'),
                complete: () => $btn.prop('disabled', false).text('+ Create Listing'),
            });
        });
        $('#lm-prod-content').on('click', '.lm-open-listed-draft', function (e) {
            e.preventDefault();
            const id = parseInt($(this).data('id'), 10);
            if (!id) return;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('lmProductModal')).hide();
            openEditor(id);
        });

        // ---- Images tab: edit gallery ----
        $('#lm-img-edit-btn').on('click', function () {
            if (!currentProduct) { toast('Load a product first.', 'error'); return; }
            setImagesEditMode(true);
        });
        // Fetch from Image Master: loads the master gallery into the editor; nothing is written until Save Images.
        $('#lm-img-fetch-btn').on('click', function () {
            const sku = currentProductSku;
            if (!sku || !currentProduct) { toast('Open a product first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Fetching…');
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source: 'images' })
                .done(function (res) {
                    const images = (Array.isArray(res.images) ? res.images : []).map(u => String(u || '').trim()).filter(Boolean).slice(0, 20);
                    if (!images.length) { toast(res.message || 'No images on Image Master for this SKU.', 'error'); return; }
                    if (!imagesEditMode) setImagesEditMode(true);
                    currentImages = images;
                    drawProductImages();
                    toast('Fetched ' + images.length + ' image(s) from Image Master. Review, then click Save Images to store (Cancel keeps the previous gallery).', 'success');
                })
                .fail(xhr => toast(xhr.responseJSON?.message || 'Could not fetch from Image Master.', 'error'))
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        });
        $('#lm-img-cancel-btn').on('click', function () {
            currentImages = imagesBeforeEdit.slice();
            setImagesEditMode(false);
        });
        $('#lm-img-save-btn').on('click', saveProductImages);
        function addImageUrlFromInput() {
            const url = String($('#lm-img-add-url').val() || '').trim();
            if (!url) return;
            if (!/^https?:\/\//i.test(url) && !url.startsWith('/')) { toast('Enter a full image URL starting with https://', 'error'); return; }
            if (currentImages.includes(url)) { toast('That image is already in the gallery.', 'error'); return; }
            if (currentImages.length >= 20) { toast('Maximum 20 images.', 'error'); return; }
            currentImages = currentImages.concat([url]);
            $('#lm-img-add-url').val('');
            drawProductImages();
        }
        $('#lm-img-add-btn').on('click', addImageUrlFromInput);
        $('#lm-img-add-url').on('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); addImageUrlFromInput(); }
        });

        // ---- Generic inline cell editor for the Variations / MetaFields / Listings tables ----
        function inlineEditCell($cell, fields, onSave) {
            if ($cell.data('editing')) return;
            $cell.data('editing', true).data('orig', $cell.html()).addClass('lm-cell-editing');
            const inputs = fields.map(f => {
                const val = escapeHtml(f.value == null ? '' : String(f.value));
                const attrs = `class="form-control form-control-sm lm-inline-input" data-key="${f.key}" placeholder="${escapeHtml(f.label || '')}"`;
                return f.type === 'textarea'
                    ? `<textarea ${attrs} rows="${f.rows || 2}">${val}</textarea>`
                    : `<input type="${f.type || 'text'}" ${attrs} value="${val}" ${f.step ? 'step="' + f.step + '"' : ''} ${f.min != null ? 'min="' + f.min + '"' : ''}>`;
            }).join('<div class="mt-1"></div>');
            $cell.html(`${inputs}
                <div class="lm-inline-actions">
                    <button type="button" class="btn-lc btn-lc-primary btn-sm lm-inline-save">Save</button>
                    <button type="button" class="btn-lc btn-lc-ghost btn-sm lm-inline-cancel">Cancel</button>
                </div>`);
            $cell.find('.lm-inline-input').first().trigger('focus');
            const restore = () => { $cell.html($cell.data('orig')).removeClass('lm-cell-editing').data('editing', false); };
            $cell.on('click', '.lm-inline-cancel', function (e) { e.stopPropagation(); restore(); $cell.off('click keydown'); });
            $cell.on('keydown', '.lm-inline-input', function (e) { if (e.key === 'Escape') { restore(); $cell.off('click keydown'); } });
            $cell.on('click', '.lm-inline-save', function (e) {
                e.stopPropagation();
                const values = {};
                $cell.find('.lm-inline-input').each(function () { values[$(this).data('key')] = $(this).val(); });
                const $save = $(this).prop('disabled', true).text('Saving…');
                Promise.resolve(onSave(values)).then(function () {
                    $cell.off('click keydown').removeClass('lm-cell-editing').data('editing', false);
                }).catch(function (msg) {
                    toast(msg || 'Save failed.', 'error');
                    $save.prop('disabled', false).text('Save');
                });
            });
        }

        // Variations: sibling title -> that SKU's Product Master
        $('#lm-prod-variations').on('click', '.lm-var-edit-btn', function () {
            const $row = $(this).closest('tr');
            const idx = parseInt($row.data('idx'), 10);
            const v = currentProduct && currentProduct.variations ? currentProduct.variations[idx] : null;
            if (!v) return;
            inlineEditCell($row.find('.lm-var-title'), [{ key: 'title', label: 'Title', value: v.title, type: 'textarea', rows: 2 }], function (vals) {
                const title = String(vals.title || '').trim();
                if (!title) return Promise.reject('Title cannot be empty.');
                return $.ajax({ url: "{{ url('/listing-manager/product/save') }}", method: 'POST', data: { sku: v.sku, title } })
                    .then(function () {
                        v.title = title;
                        $row.find('.lm-var-title').text(title);
                        if (v.is_current && currentProduct) {
                            currentProduct.title = title;
                            $('#lm-prod-title').text(title);
                            if (productEditMode) fillProductEditForm(currentProduct); else renderProductInfo(currentProduct);
                        }
                        toast('Saved title for ' + v.sku + '.', 'success');
                    }, function (xhr) { return Promise.reject(xhr.responseJSON?.message || 'Could not save title.'); });
            });
        });

        // Main Store MetaFields: Product Master-backed attributes
        $('#lm-prod-metafields').on('click', '.lm-meta-edit-btn', function () {
            const $row = $(this).closest('tr');
            const idx = parseInt($row.data('idx'), 10);
            const m = currentProduct && currentProduct.metafields ? currentProduct.metafields[idx] : null;
            if (!m) return;
            const long = String(m.value || '').length > 80;
            inlineEditCell($row.find('.lm-meta-value'), [{ key: 'value', label: m.name, value: m.value, type: long ? 'textarea' : 'text', rows: 3 }], function (vals) {
                const value = String(vals.value == null ? '' : vals.value);
                return $.ajax({ url: "{{ url('/listing-manager/product/metafield') }}", method: 'POST', data: { sku: currentProductSku, name: m.name, value } })
                    .then(function (res) {
                        m.value = res && res.value != null ? res.value : value;
                        $row.find('.lm-meta-value').html('<code style="white-space:pre-wrap;font-size:.78rem">' + escapeHtml(m.value) + '</code>');
                        toast((res && res.message) || 'Saved.', 'success');
                    }, function (xhr) { return Promise.reject(xhr.responseJSON?.message || 'Could not save attribute.'); });
            });
        });

        // Listings: change name / price on one marketplace only (update in place, nothing created)
        $('#lm-prod-listed').on('click', '.lm-listed-edit-btn', function () {
            const $row = $(this).closest('tr');
            const idx = parseInt($row.data('idx'), 10);
            const r = currentProduct && currentProduct.listed_on ? currentProduct.listed_on[idx] : null;
            const channelId = parseInt($row.data('channel-id'), 10);
            if (!r || !channelId) return;
            inlineEditCell($row.find('.lm-listed-name'), [
                { key: 'title', label: 'Product name on ' + (r.channel || 'marketplace'), value: r.product_name || (currentProduct && currentProduct.title) || '', type: 'textarea', rows: 2 },
                { key: 'price', label: 'Price', value: r.price != null ? r.price : '', type: 'number', step: '0.01', min: 0 },
            ], async function (vals) {
                const title = String(vals.title || '').trim();
                const priceRaw = String(vals.price == null ? '' : vals.price).trim();
                const price = priceRaw !== '' ? Number(priceRaw) : null;
                const parts = [];
                if (title && title !== String(r.product_name || '')) parts.push('title');
                if (price != null && price > 0 && Number(price) !== Number(r.price)) parts.push('price');
                if (!parts.length) return Promise.reject('Nothing changed.');
                await loadChannels();
                const fields = { sku: currentProductSku, title, price: price != null ? price : '' };
                const out = await runMarketplaceUpdate([channelId], fields, parts, { rows: false });
                const item = out.results[0] || {};
                const row = item.row;
                if (item.error) return Promise.reject(item.error);
                if (row && row.mode === 'skipped') return Promise.reject(row.message || 'Not listed on this marketplace.');
                if (!row || !row.success) return Promise.reject((row && row.message) || 'Marketplace update failed.');
                if (parts.includes('title')) r.product_name = title;
                if (parts.includes('price')) r.price = price;
                $row.find('.lm-listed-name').html(r.draft_id
                    ? `<a href="#" class="lm-open-listed-draft" data-id="${r.draft_id}">${escapeHtml(r.product_name || '')}</a>`
                    : escapeHtml(r.product_name || ''));
                $row.find('.lm-listed-price').text(money(r.price));
                toast((r.channel || 'Marketplace') + ': ' + (row.message || 'Updated.'), 'success');
            });
        });

        $('#lm-multi-edit-btn').on('click', function () {
            multiEdit = !multiEdit;
            $(this).toggleClass('btn-lc-primary', multiEdit).toggleClass('btn-lc-ghost', !multiEdit);
            toast(multiEdit ? 'Multi Edit Mode on — select rows, then open one listing.' : 'Multi Edit Mode off.', 'info');
        });

        function showPublishLoader(text) {
            $('#lm-publish-overlay-text').text(text || 'Publishing…');
            $('#lm-publish-overlay').removeAttr('hidden');
        }
        function hidePublishLoader() {
            $('#lm-publish-overlay').attr('hidden', true);
        }
        function switchDraftsTab(tab) {
            draftsTab = tab === 'active' ? 'active' : 'drafts';
            $('.lm-channel-tab').removeClass('active');
            $('.lm-channel-tab[data-tab="' + draftsTab + '"]').addClass('active');
            loadDrafts();
        }
        $('#lm-action-publish-selected').on('click', function () {
            const rows = (draftsTable.getSelectedData() || []).filter(r => (r.ui_status === 'Ready' || r.ui_status === 'Failed') && r.status !== 'listed');
            if (!rows.length) { toast('Select Ready (or Failed) drafts only.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('busy')) return;
            $btn.data('busy', true);
            let i = 0;
            let ok = 0;
            let fail = 0;
            let queued = 0;
            let queuedMessage = '';
            const errors = [];
            showPublishLoader('Publishing 1 of ' + rows.length + '…');
            function finish() {
                hidePublishLoader();
                $btn.data('busy', false);
                if (queued > 0) {
                    toast(queuedMessage || (queued + ' listing(s) are publishing in the background.'), 'info');
                    watchBackgroundPublishes();
                }
                if (ok > 0) {
                    toast(ok === 1
                        ? 'Published successfully. The listing is now Active.'
                        : ('Published ' + ok + ' listing(s) successfully. They are now Active.'), 'success');
                    if (fail > 0) {
                        toast((errors[0] || (fail + ' listing(s) failed to publish.')), 'error');
                    }
                    switchDraftsTab('active');
                    return;
                }
                if (fail > 0) toast(errors[0] || 'Publish failed.', 'error');
                loadDrafts();
            }
            function next() {
                if (i >= rows.length) {
                    finish();
                    return;
                }
                const row = rows[i++];
                showPublishLoader('Publishing ' + i + ' of ' + rows.length + '… ' + (row.sku || ''));
                $.ajax({
                    url: "{{ url('/listing-manager/drafts') }}/" + row.id + '/publish',
                    method: 'POST',
                    timeout: 180000,
                }).done(function (res) {
                    if (res && res.success) {
                        ok += 1;
                    } else if (res && res.queued) {
                        queued += 1;
                        if (res.message) queuedMessage = res.message;
                    } else {
                        fail += 1;
                        if (res && res.message) errors.push(res.message);
                    }
                }).fail(function (xhr) {
                    fail += 1;
                    const timedOut = xhr.statusText === 'timeout' || xhr.status === 0;
                    let fallback = 'Publish failed for ' + (row.sku || 'listing') + '.';
                    if (timedOut) {
                        fallback = (row.sku || 'This listing') + ' is still being created. Wait a minute, then click Publish again.';
                    } else if (xhr.status >= 500) {
                        fallback = 'Server error ' + xhr.status + (xhr.statusText ? ' (' + xhr.statusText + ')' : '') + ' while publishing ' + (row.sku || 'listing') + '. Wait a minute, then click Check Live Status.';
                    }
                    errors.push(xhr.responseJSON?.message || fallback);
                }).always(next);
            }
            next();
        });

        $('#lm-action-delete-selected').on('click', function () {
            const rows = draftsTable.getSelectedData() || [];
            if (!rows.length) { toast('Select drafts to delete.', 'error'); return; }
            if (!confirm('Delete ' + rows.length + ' draft(s)?')) return;
            Promise.all(rows.map(r => $.ajax({ url: "{{ url('/listing-manager/drafts') }}/" + r.id, method: 'DELETE' })))
                .then(() => { toast('Deleted.', 'success'); loadDrafts(); loadTable(); });
        });

        // Editor tabs + live validation
        $('#lc-tabs').on('click', '.lc-tab', function () {
            if (this.hidden) return;
            const pane = $(this).data('pane');
            $('#lc-tabs .lc-tab').removeClass('active');
            $(this).addClass('active');
            $('#lmListingEditorModal .lc-pane').removeClass('active');
            $(`#lmListingEditorModal .lc-pane[data-pane="${pane}"]`).addClass('active');
            if (pane === 'category' && currentDraft && currentDraft.editor && (currentDraft.editor.tiktok || currentDraft.editor.reverb || currentDraft.editor.amazon || currentDraft.editor.temu || currentDraft.editor.newegg || currentDraft.editor.wayfair || currentDraft.editor.shein || currentDraft.editor.aliexpress)) {
                const q = currentDraft.editor.wayfair
                    ? String($('#lc-wayfair-class-search').val() || '').trim()
                    : String($('#lc-category-search').val() || (currentDraft.editor.amazon ? ($('#lc-amazon-product-type').val() || $('#lc-title').val() || '') : ((currentDraft.editor.temu || currentDraft.editor.newegg || currentDraft.editor.shein || currentDraft.editor.aliexpress) ? ($('#lc-title').val() || '') : '')) || '').trim();
                searchCategories(q);
            }
        });
        $('#lc-category-id-visible, #lc-category-path-visible').on('input', function () {
            $('#lc-category-id').val($('#lc-category-id-visible').val() || '');
            $('#lc-category-path-input').val($('#lc-category-path-visible').val() || '');
        });
        $('#lmListingEditorModal').on('input change', 'input, textarea, select', function () {
            dirty = true;
            refreshEditorUi(currentDraft);
        });
        $('#lc-title, #lc-description').on('input', function () { refreshEditorUi(currentDraft); });
        $('#lc-description-rich').on('input', function () { refreshEditorUi(currentDraft); });
        $('#lc-desc-modes').on('click', 'button', function () {
            setDescMode($(this).data('desc-mode'));
        });
        $('#lc-switch-rich-btn').on('click', function () {
            setDescMode(descMode === 'rich' ? 'code' : 'rich');
        });
        $('#lc-image-preview').on('click', '.lc-img-del', function (e) {
            e.preventDefault();
            e.stopPropagation();
            let url = '';
            try { url = decodeURIComponent($(this).closest('.lc-image-card').attr('data-url') || ''); } catch (err) { url = ''; }
            editorImages = editorImages.filter(u => u !== url);
            dirty = true;
            refreshEditorUi(currentDraft);
        });
        $('#lc-upload-image').on('change', function () {
            const file = this.files && this.files[0];
            const id = $('#lc-draft-id').val();
            if (!file || !id) return;
            const fd = new FormData();
            fd.append('image', file);
            fd.append('_token', csrf);
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/images',
                method: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                success: function (res) {
                    if (res.url) {
                        editorImages.push(res.url);
                        refreshEditorUi(currentDraft);
                        toast('Image uploaded.', 'success');
                    }
                    if (res.draft) currentDraft = res.draft;
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Upload failed.', 'error'),
                complete: () => { $('#lc-upload-image').val(''); },
            });
        });
        $(document).on('click', '.lc-load-master-btn', function () {
            const id = $('#lc-draft-id').val();
            if (!id) { toast('Open a draft first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const source = String($btn.attr('data-master-source') || '');
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading…');
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/load-master',
                method: 'POST',
                data: { source },
                timeout: 35000,
                success: function (res) {
                    if (!res.success) {
                        toast(res.message || 'Load failed.', 'error');
                        return;
                    }
                    applyMasterPayload(res);
                    toast(res.message || 'Loaded from master.', 'success');
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Could not load from master.', 'error'),
                complete: function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                }
            });
        });
        $(document).on('click', '#lc-load-variation-btn', function () {
            if (!currentDraft) { toast('Open a draft first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading…');
            $.getJSON("{{ url('/listing-manager/variation-content') }}", {
                sku: String(currentDraft.sku || $('#lc-sku').val() || ''),
                parent: selectedParentGroup(currentDraft),
                channel: String((currentDraft && currentDraft.channel) || ''),
            })
                .done(function (res) {
                    if (!res.success) {
                        toast(res.message || 'Nothing on Variation Master.', 'error');
                        return;
                    }
                    if (res.title) $('#lc-title').val(res.title);
                    if (res.description) setDescriptionValue(res.description);
                    if (Array.isArray(res.bullets) && res.bullets.length) $('#lc-bullets').val(res.bullets.join('\n'));
                    // Parent photos lead the shared gallery of the variation listing.
                    if (Array.isArray(res.images) && res.images.length && typeof sanitizeEditorImages === 'function') {
                        const merged = sanitizeEditorImages(res.images.concat(editorImages || []))
                            .filter(function (url, i, all) { return all.indexOf(url) === i; });
                        if (merged.length) {
                            editorImages = merged;
                            dirty = true;
                            renderImages();
                        }
                    }
                    refreshEditorUi(currentDraft);
                    toast(res.message || 'Loaded from Variation Master.', 'success');
                })
                .fail(xhr => toast(xhr.responseJSON?.message || 'Could not load from Variation Master.', 'error'))
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
            });
        });
        $(document).on('click', '.lm-prod-master-btn', function () {
            const sku = currentProductSku;
            if (!sku) { toast('Open a product first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const source = String($btn.attr('data-master-source') || '');
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading…');
            $.getJSON("{{ url('/listing-manager/product/from-master') }}", { sku, source })
                .done(function (res) {
                    if (!res.success) {
                        toast(res.message || 'Load failed.', 'error');
                        return;
                    }
                    if (!currentProduct) currentProduct = { sku };
                    if (res.title) currentProduct.title = res.title;
                    if (res.description) currentProduct.description = res.description;
                    if (res.upc) currentProduct.upc = res.upc;
                    if (res.brand) currentProduct.vendor = res.brand;
                    if (res.manufacturer) currentProduct.manufacturer = res.manufacturer;
                    if (res.price != null) currentProduct.price = res.price;
                    if (res.quantity != null) currentProduct.quantity = res.quantity;
                    if (Array.isArray(res.images) && res.images.length) currentProduct.images = res.images;
                    if (productEditMode) {
                        fillProductEditForm(currentProduct);
                    } else {
                        renderProductInfo(currentProduct);
                        if (res.images) renderProductImages(currentProduct.images);
                    }
                    if (res.title) $('#lm-prod-title').text(res.title);
                    toast(res.message || 'Loaded from master.', 'success');
                })
                .fail(xhr => toast(xhr.responseJSON?.message || 'Could not load from master.', 'error'))
                .always(function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                });
        });
        $('#lc-load-images-btn').on('click', function () {
            const id = $('#lc-draft-id').val();
            if (!id) { toast('Open a draft first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading…');
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/load-images',
                method: 'POST',
                timeout: 90000,
                success: function (res) {
                    const imgs = sanitizeEditorImages(res.images || []);
                    if (!imgs.length) {
                        toast(res.message || 'No images returned.', 'error');
                        return;
                    }
                    editorImages = imgs;
                    dirty = true;
                    if (res.draft) {
                        currentDraft = res.draft;
                        // Keep other fields; only refresh images + validation
                        const d = res.draft.listing_details || {};
                        if (res.draft.thumbnail) currentDraft.thumbnail = res.draft.thumbnail;
                        currentDraft.amazon_snapshot = res.draft.amazon_snapshot || currentDraft.amazon_snapshot;
                    }
                    refreshEditorUi(currentDraft);
                    toast(res.message || ('Loaded ' + imgs.length + ' image(s).'), 'success');
                },
                error: function (xhr) {
                    toast(ajaxErr(xhr, 'Could not load images from Image Master.'), 'error');
                },
                complete: function () {
                    $btn.data('loading', false).prop('disabled', false).html('Load Images From Image Master');
                }
            });
        });
        $(document).on('click', '.lc-fetch-shopify-btn', function () {
            const id = $('#lc-draft-id').val();
            if (!id) { toast('Open a draft first.', 'error'); return; }
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Fetching…');
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/load-master',
                method: 'POST',
                data: { source: 'shopify' },
                timeout: 45000,
                success: function (res) {
                    if (!res.success) {
                        toast(res.message || 'Shopify fetch failed.', 'error');
                        return;
                    }
                    if (res.draft) {
                        fillEditor(res.draft);
                        setDescMode('preview');
                        if (Array.isArray(res.images) && res.images.length > editorImages.length) {
                            editorImages = sanitizeEditorImages(res.images);
                            refreshEditorUi(currentDraft);
                        }
                    } else {
                        applyMasterPayload(res);
                    }
                    toast(res.message || 'Fetched from Shopify.', 'success');
                },
                error: xhr => toast(ajaxErr(xhr, 'Could not fetch from Shopify.'), 'error'),
                complete: function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                }
            });
        });
        $('#lc-reload-amazon-btn').on('click', function () {
            const id = $('#lc-draft-id').val();
            if (!id) return;
            const $btn = $(this).prop('disabled', true).text('Reloading…');
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/reload-store',
                method: 'POST',
                success: function (res) {
                    toast(res.message || 'Reloaded.', 'success');
                    if (res.draft) {
                        fillEditor(res.draft);
                        setDescMode('preview');
                    }
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Reload failed.', 'error'),
                complete: () => $btn.prop('disabled', false).text('Reload from Main Store'),
            });
        });
        $(document).on('click', '.lc-load-desc-btn', function () {
            const id = $('#lc-draft-id').val();
            if (!id) return;
            const $btn = $(this);
            if ($btn.data('loading')) return;
            const source = String($btn.attr('data-desc-source') || 'shopify');
            const idleHtml = $btn.html();
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading…');
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/load-description',
                method: 'POST',
                data: { source },
                timeout: 90000,
                success: function (res) {
                    if (!res.success) {
                        toast(res.message || 'Load failed.', 'error');
                        return;
                    }
                    if (res.draft) currentDraft = res.draft;
                    setDescriptionValue(res.description || '');
                    dirty = true;
                    setDescMode('preview');
                    refreshEditorUi(currentDraft);
                    toast(res.message || 'Description loaded.', 'success');
                },
                error: xhr => toast(ajaxErr(xhr, 'Could not load description.'), 'error'),
                complete: function () {
                    $btn.data('loading', false).prop('disabled', false).html(idleHtml);
                }
            });
        });
        $('#lc-parent-group-search').on('input', function () {
            renderParentGroupSelect($('#lc-parent-group').val());
        });
        $('#lc-parent-group').on('change', function () {
            applyParentGroup($(this).val());
        });
        $('#lc-faire-tag-add').on('click', function () {
            addFaireTag($('#lc-faire-tag-input').val());
        });
        $('#lc-faire-tag-input').on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addFaireTag($(this).val());
            }
        });
        $(document).on('click', '.lc-faire-tag-remove', function () {
            const i = parseInt($(this).attr('data-i'), 10);
            if (Number.isNaN(i)) return;
            faireTags.splice(i, 1);
            renderFaireTags();
            dirty = true;
            refreshEditorUi(currentDraft);
        });
        $('#lc-amazon-product-type').on('change', function () { loadAmzExtras(false); });
        $('#lc-amz-extra-reload').on('click', function () { loadAmzExtras(true); });
        $('#lc-category-search, #lc-amazon-product-type, #lc-wayfair-class-search').on('input', function () {
            const q = String($(this).val() || '').trim();
            if (this.id === 'lc-wayfair-class-search') {
                wayfairPickerState.selectedGroup = '';
            }
            clearTimeout(categoryTimer);
            categoryTimer = setTimeout(() => searchCategories(q), 350);
        });
        $('#wf-categories').on('click', '.wf-group-row', function () {
            const group = String($(this).data('group') || '');
            wayfairPickerState.selectedGroup = wayfairPickerState.selectedGroup === group ? '' : group;
            searchCategories(String($('#lc-wayfair-class-search').val() || '').trim());
        });
        $('#wf-classes').on('click', '.wf-class-row', function () {
            const id = String($(this).data('id') || '');
            const name = String($(this).data('name') || '');
            const row = (wayfairPickerState.classes || []).find(r => (id && String(r.id || '') === id) || String(r.name || '') === name) || {
                id, name, path: name, definition: ''
            };
            applyWayfairClass(row);
            $('#wf-classes .wf-class-row').removeClass('is-active').find('.wf-radio').prop('checked', false);
            $(this).addClass('is-active').find('.wf-radio').prop('checked', true);
            toast('Wayfair class selected.', 'success');
        });
        $('#lc-wayfair-class-id').on('input', function () {
            const id = String($(this).val() || '').trim();
            $('#lc-category-id').val(id);
            $('#lc-category-id-visible').val(id);
            dirty = true;
            refreshEditorUi(currentDraft);
        });
        $('#wf-selected-chips').on('click', '#wf-clear-class', function () {
            applyWayfairClass({ id: '', name: '', path: '', definition: '' });
            $('#wf-definition').html(wayfairEmptyDefinition());
            $('#wf-classes .wf-class-row').removeClass('is-active').find('.wf-radio').prop('checked', false);
        });
        $('#lc-category-results').on('click', '.lc-cat-item', function () {
            const id = String($(this).attr('data-id') || '');
            const path = String($(this).attr('data-path') || '');
            const pickFamily = (currentDraft && currentDraft.editor && currentDraft.editor.family) || '';
            if (pickFamily === 'ebay' && !isEbayNumericCategory(id)) {
                toast('That is not an eBay category. Pick a category with a numeric eBay ID.', 'error');
                return;
            }
            $('#lc-category-id').val(id);
            $('#lc-category-path-input').val(path);
            $('#lc-category-id-visible').val(id);
            $('#lc-category-path-visible').val(path);
            if (currentDraft && currentDraft.editor && currentDraft.editor.amazon) {
                $('#lc-amazon-product-type').val(id);
                loadAmzExtras(false);
            }
            dirty = true;
            refreshEditorUi(currentDraft);
            toast((currentDraft && currentDraft.editor && currentDraft.editor.amazon)
                ? 'Amazon product type selected.'
                : ((currentDraft && currentDraft.editor && currentDraft.editor.faire)
                    ? 'Faire product type selected.'
                    : ((currentDraft && currentDraft.editor && currentDraft.editor.wayfair) ? 'Wayfair class selected.' : 'Category selected.')), 'success');
        });
        $('#lc-refresh-policies').on('click', function () {
            loadPolicies({
                shipping_policy_id: $('#lc-shipping-policy').val(),
                payment_policy_id: $('#lc-payment-policy').val(),
                return_policy_id: $('#lc-return-policy').val(),
            }).then(() => {
                toast('Policies refreshed.', 'success');
                refreshEditorUi(currentDraft);
            });
        });
        $('#lc-optimize-desc-btn').on('click', function () {
            const id = $('#lc-draft-id').val();
            if (!id) return;
            const $btn = $(this);
            if ($btn.data('loading')) return;
            $btn.data('loading', true).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Optimizing…');
            // Ensure latest rich/code content is in textarea before send
            if (descMode === 'rich') {
                $('#lc-description').val($('#lc-description-rich').html() || '');
            }
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id + '/optimize-description',
                method: 'POST',
                data: {
                    description: getDescriptionValue(),
                    images: editorImages,
                },
                success: function (res) {
                    if (!res.success) {
                        toast(res.message || 'Optimize failed.', 'error');
                        return;
                    }
                    setDescriptionValue(res.description || '');
                    if (Array.isArray(res.images) && res.images.length) {
                        editorImages = sanitizeEditorImages(res.images);
                    }
                    if (res.draft) currentDraft = res.draft;
                    dirty = true;
                    setDescMode('preview');
                    refreshEditorUi(currentDraft);
                    toast(res.message || 'Description optimized.', 'success');
                },
                error: function (xhr) {
                    toast(xhr.responseJSON?.message || 'Optimize failed.', 'error');
                },
                complete: function () {
                    const label = (currentDraft && currentDraft.editor && currentDraft.editor.optimize_label)
                        || 'Optimize Description';
                    $btn.data('loading', false).prop('disabled', false)
                        .html('<i class="fas fa-magic me-1"></i>' + label);
                }
            });
        });

        $('#lc-save-btn').on('click', function () {
            const $btn = $(this).prop('disabled', true).text('Saving…');
            saveDraft().always(function () {
                $btn.prop('disabled', false).text('Save Changes');
                refreshEditorUi(currentDraft);
            });
        });
        $('#lc-save-close-btn').on('click', function () {
            const $btn = $(this).prop('disabled', true).text('Saving…');
            saveDraft().then(function () {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListingEditorModal')).hide();
            }).always(function () {
                $btn.prop('disabled', false).text('Save & Close');
                refreshEditorUi(currentDraft);
            });
        });
        $('#lc-publish-btn').on('click', publishDraft);
        $('#lc-desc-proceed-btn').on('click', function () {
            allowLongDesc = true;
            dirty = true;
            refreshEditorUi(currentDraft);
            if ($('#lc-publish-btn').prop('disabled')) {
                toast('Character limit ignored for this listing. Complete the other required fields to publish.', 'info');
                return;
            }
            publishDraft();
        });
        $(document).on('click', '.listing-publish-mode-card', function (e) {
            const $input = $(this).find('input[type="radio"]');
            if (!$input.length || $input.prop('disabled')) return;
            e.preventDefault();
            setPublishMode($input.val());
            dirty = true;
        });
        $(document).on('change', 'input[name="lc-publish-mode"], input[name="lc-publish-mode-footer"]', function () {
            setPublishMode($(this).val());
            dirty = true;
        });
        $(document).on('change', '#lc-family-rows input.lc-var-sku', function () {
            dirty = true;
        });
        $('#lc-copy-siblings-btn').on('click', function () {
            copyDraftToSiblings($('#lc-draft-id').val());
        });
        $('#lm-prod-copy-siblings-btn').on('click', function () {
            const drafts = (currentProduct && currentProduct.drafts) || [];
            const id = drafts[0] && drafts[0].id;
            if (!id) {
                toast('Create a channel listing first, then copy details to siblings.', 'error');
                return;
            }
            copyDraftToSiblings(id);
        });
        $(document).on('click', '.lm-open-sibling', function (e) {
            e.preventDefault();
            const sku = $(this).data('sku');
            if (sku) openProductModal(String(sku));
        });
        $('#lc-delete-btn').on('click', function () {
            const id = $('#lc-draft-id').val();
            if (!id || !confirm('Delete this draft listing?')) return;
            $.ajax({
                url: "{{ url('/listing-manager/drafts') }}/" + id,
                method: 'DELETE',
                success: function (res) {
                    toast(res.message || 'Deleted.', 'success');
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('lmListingEditorModal')).hide();
                    loadDrafts();
                    loadTable();
                },
                error: xhr => toast(xhr.responseJSON?.message || 'Delete failed.', 'error'),
            });
        });

        const params = new URLSearchParams(window.location.search);
        if (params.get('tab') === 'drafts' || params.get('tab') === 'channel') {
            showPanel('drafts');
        }
        const skuParam = String(params.get('sku') || '').trim();
        if (skuParam) {
            openProductModal(skuParam, null, { edit: params.get('edit') !== '0' });
        }

        loadChannels().then(loadDrafts);
        loadProductTypes();
    });
})();
</script>
@include('partials.temu-missing-attributes')
@endsection
