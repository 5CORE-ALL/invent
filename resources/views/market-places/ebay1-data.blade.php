@php
    $ebayCfg = $ebayCfg ?? ['key' => 'ebay1', 'label' => 'eBay 1', 'base' => '/ebay1-data', 'main' => true];
    $ebayNo = (int) substr($ebayCfg['key'], -1);
    // Same page for Temu and Amazon: wording and column heads come from the controller cfg (channel = temu / amazon).
    // $isTemu is true for every channel that shows the marketplace's own categories and fields (Temu, Amazon).
    $isAmazon = ($ebayCfg['channel'] ?? 'ebay') === 'amazon';
    $isTikTok = ($ebayCfg['channel'] ?? 'ebay') === 'tiktok';
    // generic = every other marketplace (Walmart, Shein, Mercari ...): data entered with Import CSV and taken out with Export CSV.
    $isGeneric = ($ebayCfg['channel'] ?? 'ebay') === 'generic';
    // Macy's, Best Buy, Doba, TopDawg, Purchasing Power: categories and columns come from the marketplace (its API, or the
    // template sheet), parent wise, and the page shares its data with Marketplace Export.
    $isMacys = $isGeneric && \App\Support\Marketplace\ChannelItemData::isExportLinked((string) ($ebayCfg['key'] ?? ''));
    $exportTemplate = 'macys';
    if ($isMacys) {
        $exportTemplate = (string) ($ebayCfg['key'] ?? '');
        foreach (app(\App\Services\MarketplaceExport\MarketplaceExportService::class)->templateList() as $t) {
            if ((\App\Support\Marketplace\ChannelItemData::forTemplate((string) $t['key'])['key'] ?? '') === ($ebayCfg['key'] ?? '')) {
                $exportTemplate = (string) $t['key'];
                break;
            }
        }
    }
    $isTemu = $isAmazon || $isTikTok || $isGeneric || ($ebayCfg['channel'] ?? 'ebay') === 'temu';
    // A generic page has no live push / pull until its marketplace's attribute API is wired (cfg 'live').
    $noLive = $isGeneric && ! ($ebayCfg['live'] ?? false);
    $siteName = $ebayCfg['site'] ?? 'eBay';
    $idPattern = $ebayCfg['id_regex'] ?? ($isTemu ? '^\d{6,20}$' : '^\d{9,15}$');
    $pageName = $ebayCfg['page'] ?? ('Ebay'.$ebayNo.' Data');
@endphp
@extends('layouts.vertical', ['title' => $pageName, 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    {{-- Font Awesome 6.4.0 is served from this site (public/vendor/fontawesome), not a CDN, so the icons always load. --}}
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/all.min.css') }}?v=6.4.0">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .e1d-card { border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 2px 12px rgba(44,110,213,.06); }
        .e1d-card .card-body { padding: .4rem .6rem; }
        .e1d-toolbar { display: flex; flex-direction: column; gap: .35rem; margin-bottom: .35rem; }
        .e1d-row { display: flex; flex-wrap: nowrap; align-items: center; gap: .35rem; min-width: 0; }
        .e1d-row > input, .e1d-row > select {
            height: 31px; border-radius: 6px; border: 1px solid #cbd5e1; padding: 0 .4rem; font-size: 12px;
        }
        .e1d-row > input { min-width: 72px; flex: 1 1 80px; width: auto; }
        .e1d-row > input.e1d-find { min-width: 64px; flex: 1 1 70px; max-width: 120px; width: auto; }
        .e1d-row > select { width: auto; max-width: 110px; flex: 0 0 auto; }
        .e1d-toolbar .btn:not(.e1d-fmt-main):not(.e1d-fmt-caret) {
            flex: 0 0 auto; height: 31px; padding: .2rem .45rem; font-size: 12px;
            white-space: nowrap; display: inline-flex; align-items: center; justify-content: center; gap: .25rem;
        }
        .e1d-toolbar .btn-group { flex: 0 0 auto; }
        #e1dPullStatus { flex: 0 1 auto; max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; }
        #e1dPullStatus:empty { display: none; }
        #e1dBadges { display: contents; }
        .e1d-badge { padding: .25rem .4rem; border-radius: 6px; font-size: 12px; font-weight: 700; color: #fff; white-space: nowrap; flex: 0 0 auto; }
        .e1d-badge.req { background: #16a34a; }
        .e1d-badge.nrl { background: #dc2626; }
        .e1d-badge.listed { background: #0284c7; }
        .e1d-badge.missing { background: #be123c; }
        .e1d-badge.rows { background: #334155; }
        .e1d-catpicked { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 8px; padding: .45rem .65rem; font-size: .8rem; color: #334155; }
        .e1d-catpicked.on { background: #ecfdf5; border-color: #86efac; color: #14532d; }
        .e1d-catrow { display: block; width: 100%; text-align: left; background: none; border: 0; border-bottom: 1px solid #f1f5f9; padding: .3rem .5rem; font-size: .8rem; color: #334155; cursor: pointer; }
        .e1d-catrow:hover { background: #eff6ff; }
        .e1d-catrow.on { background: #dbeafe; font-weight: 600; }
        .e1d-catrow small { color: #94a3b8; margin-left: .35rem; }
        .e1d-catsug { border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; }
        .e1d-catsug .e1d-catrow .tag { display: inline-block; font-size: .66rem; font-weight: 600; border-radius: 10px; padding: 0 .45rem; margin-right: .4rem; background: #e0e7ff; color: #3730a3; }
        .e1d-catsug .e1d-catrow .tag.ebay { background: #fef3c7; color: #92400e; }
        .e1d-sibhead { background: #f8fafc; font-size: .72rem; font-weight: 700; color: #475569; padding: .25rem .9rem; border-bottom: 1px solid #e2e8f0; text-transform: uppercase; letter-spacing: .03em; }
        .e1d-badge.specmiss { background: #dc2626; display: inline-flex; align-items: center; gap: 6px; }
        .e1d-hist-dot {
            display: inline-block; width: 11px; height: 11px; border-radius: 50%; background: #fff; border: 2px solid #fecaca;
            cursor: pointer; box-shadow: 0 0 0 0 rgba(255,255,255,.7);
        }
        .e1d-hist-dot:hover, .e1d-hist-dot:focus { background: #fde68a; border-color: #fff; outline: none; }
        .e1d-misslive { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: .5rem .7rem; font-size: .85rem; margin-bottom: .6rem; color: #7f1d1d; }
        .e1d-misstable { font-size: .85rem; }
        .e1d-misstable th { font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; color: #64748b; }
        .e1d-misstable summary { cursor: pointer; color: #2563eb; font-size: .78rem; }
        .e1d-misscat { display: flex; justify-content: space-between; gap: 1rem; font-size: .78rem; padding: 1px 0; text-align: left; }
        .e1d-misscat b { color: #dc2626; }
        .e1d-tabs {
            display: flex; flex-wrap: nowrap; gap: 4px; overflow-x: auto; overflow-y: hidden;
            border-bottom: 2px solid #e2e8f0; margin-bottom: .35rem; padding-bottom: 0;
            scrollbar-width: thin;
        }
        .e1d-tab {
            flex: 0 0 auto; max-width: 280px; display: inline-flex; align-items: center; gap: 6px;
            border: 1px solid #e2e8f0; border-bottom: none; border-radius: 8px 8px 0 0;
            background: #f8fafc; color: #475569; padding: .25rem .55rem; font-size: 12px; font-weight: 600;
            cursor: pointer; white-space: nowrap;
        }
        .e1d-tab .e1d-tab-name { overflow: hidden; text-overflow: ellipsis; }
        .e1d-tab .e1d-tab-count {
            background: #e2e8f0; color: #334155; border-radius: 10px; padding: 0 .45rem; font-size: .72rem;
        }
        .e1d-tab .e1d-tab-miss {
            background: #dc2626; color: #fff; border-radius: 10px; padding: 0 .45rem; font-size: .72rem; font-weight: 700;
        }
        .e1d-tab.active .e1d-tab-miss { border: 1px solid #fff; }
        .e1d-tab:hover { background: #eff6ff; color: #1d4ed8; }
        .e1d-tab.active { background: #2c6ed5; border-color: #2c6ed5; color: #fff; }
        .e1d-tab.active .e1d-tab-count { background: rgba(255,255,255,.25); color: #fff; }
        #ebay1-data-table { border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; background: #fff; }
        #ebay1-data-table .tabulator-header { background: linear-gradient(135deg,#2c6ed5 0%,#1a56b7 100%); color: #fff; }
        #ebay1-data-table .tabulator-col { background: transparent !important; border-right: 1px solid rgba(255,255,255,.15); }
        #ebay1-data-table .tabulator-col .tabulator-col-title { color: #fff; font-size: 12px; font-weight: 700; }
        #ebay1-data-table .tabulator-header .tabulator-col.tabulator-frozen { background: #2c6ed5 !important; }
        .e1g-wrap { position: relative; display: inline-block; }
        /* Columns box: same look as /amazon-tabulator-view (full-width panel at the top, one card per header, all open). */
        .e1d-toolbar .e1g-panel {
            position: fixed; top: 0; left: 0; right: 0; z-index: 2000; width: auto; max-height: 85vh; overflow-y: auto;
            background: #fff; border: 0; border-radius: 0 0 8px 8px; box-shadow: 0 6px 24px rgba(0,0,0,.25);
            padding: .6rem 1rem .75rem; margin: 0; color: #334155; font-size: .84rem;
        }
        .e1g-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px; }
        .e1g-panel[hidden] { display: none; }
        .e1d-toolbar .e1g-panel input[type=checkbox] { height: auto; min-width: 0; width: auto; padding: 0; margin: 0; border-radius: 3px; }
        .e1d-toolbar .e1g-panel input[type=text], .e1d-toolbar .e1g-panel input[type=search] { height: 28px; min-width: 0; width: 100%; font-size: .8rem; }
        .e1d-toolbar .e1g-panel select { height: 26px; font-size: .74rem; max-width: 120px; padding: 0 .2rem; border-radius: 6px; }
        .e1g-label { display: inline-flex; align-items: center; gap: 6px; margin: 0; cursor: pointer; }
        .e1g-top { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; padding: .35rem 0; font-size: .78rem; color: #64748b; margin-bottom: .3rem; }
        .e1g-group { background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 6px; padding: 6px; min-height: 120px; display: flex; flex-direction: column; }
        .e1g-group.e1g-over { border-color: #0d6efd; background: #eef5ff; box-shadow: inset 0 0 0 1px rgba(13,110,253,.25); }
        .e1g-head { display: flex; align-items: center; gap: 6px; padding: 2px 4px; margin-bottom: 6px; border-bottom: 1px solid #dee2e6; }
        .e1g-name { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #495057; flex: 1; user-select: none; }
        .e1g-count { color: #868e96; font-size: .72rem; }
        .e1g-body { flex: 1; min-height: 60px; max-height: 300px; overflow-y: auto; }
        .e1g-col { display: flex; align-items: center; gap: 4px; padding: 0 2px; border-radius: 4px; cursor: grab; }
        .e1g-col:active { cursor: grabbing; }
        .e1g-col.e1g-dragging { opacity: .55; }
        .e1g-col:hover { background: rgba(0,0,0,.04); }
        .e1g-col .e1g-label { flex: 1 1 auto; min-width: 0; padding: 3px 3px; font-size: .8rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .e1g-hint { font-size: .72rem; color: #868e96; margin: -2px 0 8px; }
        .e1g-icon { border: 0; background: transparent; color: #dc3545; padding: 0 .3rem; font-weight: 700; line-height: 1; opacity: .55; font-size: 1rem; }
        .e1g-icon:hover { color: #dc3545; opacity: 1; }
        .e1g-add { display: flex; gap: 6px; margin: 0 0 6px; }
        .e1g-new { display: flex; gap: 6px; flex: 0 1 200px; }
        /* Frozen columns (select box and SKU on the left, pen on the right) stay solid while the rest scrolls under them. */
        #ebay1-data-table .tabulator-row .tabulator-cell.tabulator-frozen { background: #fff; z-index: 13; }
        #ebay1-data-table .tabulator-row.tabulator-row-even .tabulator-cell.tabulator-frozen { background: #f8fafc; }
        #ebay1-data-table .tabulator-row:hover .tabulator-cell.tabulator-frozen { background: #e8f0fe !important; }
        #ebay1-data-table .tabulator-row.tabulator-selected .tabulator-cell.tabulator-frozen { background: #d6e6ff; }
        #ebay1-data-table .tabulator-cell.tabulator-frozen-left[tabulator-field="sku"],
        #ebay1-data-table .tabulator-col.tabulator-frozen-left[tabulator-field="sku"] { box-shadow: 3px 0 6px rgba(15,23,42,.15); }
        #ebay1-data-table .tabulator-frozen.tabulator-frozen-right { box-shadow: -3px 0 6px rgba(15,23,42,.15); z-index: 14; }
        #ebay1-data-table .tabulator-col[tabulator-field="_edit"] .tabulator-col-title,
        #ebay1-data-table .tabulator-col[tabulator-field="_copy"] .tabulator-col-title { writing-mode: horizontal-tb; transform: none; }
        /* Cell colours (text colour / fill), like Excel. They sit before the selection rules, so a selected cell still shows as selected. */
        #ebay1-data-table .tabulator-row .tabulator-cell.e1d-bg.e1d-bg.e1d-bg { background-color: var(--e1d-bg) !important; }
        #ebay1-data-table .tabulator-row .tabulator-cell.e1d-fg, #ebay1-data-table .tabulator-row .tabulator-cell.e1d-fg * { color: var(--e1d-fg) !important; }
        .e1d-fmt .e1d-fmt-main { position: relative; padding: 2px 8px 7px; }
        .e1d-fmt .e1d-fmt-caret { padding: 2px 5px; }
        .e1d-fmt .e1d-swatch { position: absolute; left: 6px; right: 6px; bottom: 2px; height: 3px; border-radius: 1px; background: #ff0000; }
        #e1dPal { position: fixed; z-index: 2500; display: none; width: 236px; padding: 8px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 10px 30px rgba(15,23,42,.25); }
        #e1dPal .e1d-pal-title { font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 6px; }
        #e1dPal .e1d-pal-grid { display: grid; grid-template-columns: repeat(10, 1fr); gap: 3px; margin-bottom: 4px; }
        #e1dPal .e1d-sw { width: 20px; height: 20px; padding: 0; border: 1px solid #cbd5e1; border-radius: 3px; cursor: pointer; }
        #e1dPal .e1d-sw:hover { outline: 2px solid #1a56b7; outline-offset: 1px; }
        #e1dPal .e1d-pal-btn { display: block; width: 100%; text-align: left; padding: 4px 6px; margin-bottom: 6px; font-size: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; cursor: pointer; }
        #e1dPal .e1d-pal-btn:hover { background: #e8f0fe; }
        #e1dPal .e1d-pal-foot { margin-top: 6px; padding-top: 6px; border-top: 1px solid #e2e8f0; font-size: 12px; display: flex; align-items: center; gap: 6px; }
        /* Excel-like cell selection: click a cell, Shift+click or drag for a block, Ctrl+C / Ctrl+V. */
        #ebay1-data-table .tabulator-cell { -webkit-user-select: none; user-select: none; }
        #ebay1-data-table .tabulator-row .tabulator-cell.e1d-cell-sel.e1d-cell-sel.e1d-cell-sel { background: #cfe0ff !important; box-shadow: inset 0 0 0 1px #8fb0f0; }
        #ebay1-data-table .tabulator-row .tabulator-cell.e1d-cell-sel.e1d-cell-sel.e1d-cell-sel.e1d-cell-act { background: #fff !important; box-shadow: inset 0 0 0 2px #1a56b7; }
        /* Small pen button to save space. */
        #ebay1-data-table .tabulator-cell.e1d-edit-col { padding: 2px !important; }
        #ebay1-data-table .e1d-edit-btn { padding: 0 !important; width: 22px; height: 20px; line-height: 18px; font-size: 10px; border-radius: 4px; }
        #ebay1-data-table .tabulator-col[tabulator-field="_edit"] .tabulator-col-content,
        #ebay1-data-table .tabulator-col[tabulator-field="_copy"] .tabulator-col-content { padding: 8px 0 !important; }
        #ebay1-data-table .tabulator-col[tabulator-field="_edit"] .tabulator-col-title i,
        #ebay1-data-table .tabulator-col[tabulator-field="_copy"] .tabulator-col-title i { font-size: 11px; transform: none; margin: 0; }
        /* Every header is written vertically, reading bottom to top. */
        #ebay1-data-table .tabulator-header,
        #ebay1-data-table .tabulator-header .tabulator-headers,
        #ebay1-data-table .tabulator-col,
        #ebay1-data-table .tabulator-col-content,
        #ebay1-data-table .tabulator-col-title-holder { height: 105px !important; }
        #ebay1-data-table .tabulator-col-content {
            display: flex !important; align-items: flex-end; justify-content: center; padding: 8px 2px !important;
        }
        #ebay1-data-table .tabulator-col-title-holder { display: flex; align-items: center; justify-content: flex-end; }
        #ebay1-data-table .tabulator-col .tabulator-col-title {
            writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; overflow: hidden;
            text-overflow: ellipsis; max-height: 76px; line-height: 1.15; letter-spacing: .02em; text-align: center;
        }
        /* Red count of rows with no data, at the top of the header. */
        #ebay1-data-table .tabulator-col .e1d-miss {
            position: absolute; top: 4px; left: 50%; transform: translateX(-50%); z-index: 3; min-width: 18px; padding: 0 5px;
            border-radius: 9px; background: #dc2626; color: #fff; border: 1px solid #fff; font-size: 10px; font-weight: 700;
            line-height: 15px; text-align: center; pointer-events: auto; cursor: default;
        }
        /* Amz Data: present / total under the red count (green), so every header shows both. */
        #ebay1-data-table.e1d-amz .tabulator-col .tabulator-col-title { max-height: 58px; }
        #ebay1-data-table .tabulator-col .e1d-have {
            position: absolute; top: 22px; left: 50%; transform: translateX(-50%); z-index: 3; padding: 0 3px;
            border-radius: 7px; background: #16a34a; color: #fff; border: 1px solid #fff; font-size: 8.5px; font-weight: 700;
            line-height: 12px; text-align: center; white-space: nowrap; pointer-events: auto; cursor: default;
        }
        #ebay1-data-table .tabulator-col .e1d-have.e1d-have-short { background: #dc2626; }
        .e1d-allcols { margin: .15rem 0 .35rem; border: 1px solid #e2e8f0; border-radius: 8px; padding: .25rem .5rem; background: #fff; }
        .e1d-allcols > summary { cursor: pointer; display: flex; justify-content: space-between; gap: 1rem; font-size: .82rem; font-weight: 600; color: #1e293b; }
        .e1d-allcols > summary .have { color: #16a34a; font-weight: 700; }
        .e1d-allcols > summary .miss { color: #dc2626; font-weight: 700; }
        .e1d-allcols table { width: 100%; font-size: .78rem; margin-top: .3rem; }
        .e1d-allcols th { font-size: .66rem; text-transform: uppercase; letter-spacing: .05em; color: #64748b; font-weight: 600; }
        .e1d-allcols td.have { color: #16a34a; font-weight: 700; text-align: right; white-space: nowrap; }
        .e1d-allcols td.miss { color: #dc2626; font-weight: 700; text-align: right; white-space: nowrap; }
        #ebay1-data-table .tabulator-col .tabulator-col-title i { transform: rotate(90deg); display: inline-block; margin-top: 4px; }
        #ebay1-data-table .tabulator-row:nth-child(even) { background: #f8fafc; }
        #ebay1-data-table .tabulator-row:hover { background: #e8f0fe !important; }
        #ebay1-data-table .tabulator-cell { font-size: 12px; color: #475569; padding: 4px 6px; }
        #ebay1-data-table .tabulator-col-content { padding-left: 4px; padding-right: 4px; }
        .e1d-pill { display: inline-block; padding: .1rem .5rem; border-radius: 6px; font-size: .75rem; font-weight: 700; color: #fff; }
        .e1d-copy { cursor: pointer; color: #64748b; margin-right: .45rem; padding: 0 .15rem; }
        .e1d-copy:hover { color: #0284c7; }
        .e1d-title-text { vertical-align: middle; }
        .e1d-tick { font-size: 1.1rem; vertical-align: middle; }
        .e1d-tick.green { color: #16a34a; }
        .e1d-tick.red { color: #dc2626; }
        .e1d-dot { display: inline-block; width: 14px; height: 14px; border-radius: 50%; vertical-align: middle; cursor: pointer; }
        .e1d-dot.green { background: #16a34a; }
        .e1d-dot.red { background: #dc2626; }
        .e1d-pill.green { background: #16a34a; }
        .e1d-pill.red { background: #dc2626; }
        .e1d-pill.amber { background: #d97706; }
        .e1d-pill.blue { background: #0284c7; }
        .e1d-pill.grey { background: #64748b; }
        .e1d-muted { color: #94a3b8; }
        .e1d-modal { position: fixed; inset: 0; background: rgba(15,23,42,.28); backdrop-filter: blur(3px); z-index: 2000; display: flex; align-items: stretch; justify-content: flex-end; }
        .e1d-modal[hidden] { display: none; }
        .e1d-addlist { flex: 1 1 auto; min-height: 140px; overflow-y: auto; border: 1px solid #eef2f7; border-radius: 12px; background: #fff; scrollbar-width: thin; }
        .e1d-addlist:empty { display: none; }
        .e1d-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 6px; }
        .e1d-chips:empty { display: none; }
        .e1d-chip { background: #dcfce7; color: #166534; border-radius: 12px; padding: 1px 4px 1px 10px; font-size: .78rem; font-weight: 600; }
        .e1d-chip button { border: 0; background: transparent; color: #166534; font-weight: 700; padding: 0 4px; }
        .e1d-addopt { display: flex; align-items: center; gap: 10px; padding: .55rem .9rem; font-size: .88rem; color: #334155; cursor: pointer; margin: 0; border-bottom: 1px solid #f4f6fa; transition: background .12s; }
        .e1d-cnt { margin-left: auto; font-size: .8rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .e1d-cnt.green { color: #16a34a; }
        .e1d-cnt.red { color: #dc2626; }
        .e1d-job { border: 1px solid #e6ecf5; border-radius: 12px; background: #fcfdff; padding: .65rem .9rem; margin: 0 0 .75rem; box-shadow: 0 2px 10px rgba(15,23,42,.05); }
        .e1d-job[hidden] { display: none; }
        .e1d-job-head { display: flex; align-items: center; gap: .6rem; font-size: .88rem; color: #0f172a; }
        .e1d-job-counts { margin-left: auto; display: flex; gap: .8rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .e1d-ok { color: #16a34a; }
        .e1d-bad { color: #dc2626; }
        .e1d-job-x { border: 0; background: transparent; color: #94a3b8; width: 26px; height: 26px; border-radius: 50%; }
        .e1d-job-x:hover { background: #f1f5f9; color: #334155; }
        .e1d-job-bar { display: flex; height: 8px; border-radius: 999px; background: #e9eef6; overflow: hidden; margin-top: .5rem; }
        .e1d-job-ok { background: #16a34a; transition: width .25s; }
        .e1d-job-bad { background: #dc2626; transition: width .25s; }
        .e1d-job-note { font-size: .78rem; color: #dc2626; margin-top: .4rem; white-space: pre-line; }
        .e1d-job-note:empty { display: none; }
        .e1d-job-icon .fa-spin { color: #2c6ed5; }
        .e1d-sku-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .06em; color: #64748b; font-weight: 600; }
        .e1d-sku-list { display: flex; flex-wrap: wrap; gap: 4px; max-height: 88px; overflow: auto; margin: .25rem 0 .7rem; }
        .e1d-sku-list span { background: #eef4ff; color: #1e40af; border-radius: 999px; padding: 2px 8px; font-size: .75rem; font-weight: 600; }
        .e1d-editfields { display: flex; flex-direction: column; gap: .5rem; max-height: 38vh; overflow-y: auto; padding-right: 2px; }
        .e1d-editfields:empty::before { content: 'Tick a column first'; color: #94a3b8; font-size: .85rem; padding: .35rem .1rem; }
        .e1d-editfield label { font-size: .74rem; font-weight: 600; color: #475569; margin: 0 0 .15rem; display: block; }
        .e1d-editfield input { width: 100%; }
        .e1d-modal-box { position: relative; }
        .e1d-x { position: absolute; top: 1.1rem; right: 1.1rem; width: 34px; height: 34px; border: 0; border-radius: 50%; background: #f1f5f9; color: #475569; display: flex; align-items: center; justify-content: center; transition: background .12s; }
        .e1d-x:hover { background: #e2e8f0; color: #0f172a; }
        .e1d-hdrrow { display: flex; align-items: center; gap: 8px; padding: .35rem .6rem; border-bottom: 1px solid #f1f5f9; }
        .e1d-hdrrow .e1d-hdrorig { flex: 0 0 38%; font-size: .78rem; color: #64748b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .e1d-hdrrow input { flex: 1 1 auto; min-width: 0; }
        .e1d-hdrrow input.changed { border-color: #0284c7; background: #f0f9ff; }
        .e1d-hdrrow .e1d-hdrundo { border: 0; background: transparent; color: #94a3b8; padding: 0 .3rem; }
        .e1d-hdrrow .e1d-hdrundo:hover { color: #dc2626; }
        .e1d-addopt:last-child { border-bottom: 0; }
        .e1d-addopt:hover { background: #f5f8ff; }
        .e1d-addopt input[type=checkbox] { width: 16px; height: 16px; accent-color: #2c6ed5; flex: 0 0 auto; }
        .e1d-addlist button { display: block; width: 100%; text-align: left; border: 0; border-bottom: 1px solid #f4f6fa; background: #fff; padding: .55rem .9rem; font-size: .88rem; color: #334155; transition: background .12s; }
        .e1d-addlist button:hover, .e1d-addlist button.active { background: #f5f8ff; color: #1d4ed8; }
        .e1d-addlist button.new { color: #15803d; font-weight: 700; border-top: 1px solid #e2e8f0; }
        /* Full-height side panel: header on top, list fills the middle, buttons pinned to the bottom. */
        .e1d-modal-box { background: #fcfdff; height: 100vh; width: min(540px, 100vw); padding: 1.75rem 1.75rem 1.25rem; display: flex; flex-direction: column; gap: .35rem; overflow-y: auto; box-shadow: -12px 0 40px rgba(15,23,42,.14); animation: e1dSlide .22s ease-out; }
        @keyframes e1dSlide { from { transform: translateX(32px); opacity: 0; } to { transform: none; opacity: 1; } }
        .e1d-modal-box > h5 { font-size: 1.15rem; font-weight: 600; letter-spacing: .01em; color: #0f172a; margin: 0 0 .15rem !important; }
        .e1d-modal-box > h5 i { margin-right: .35rem; }
        .e1d-modal-box > p { margin: 0 0 .9rem !important; color: #94a3b8 !important; }
        .e1d-modal-box .form-label { font-size: .72rem !important; text-transform: uppercase; letter-spacing: .06em; color: #64748b; margin: .6rem 0 .25rem; font-weight: 600 !important; }
        .e1d-modal-box .form-control, .e1d-modal-box .form-select { border-radius: 10px; border-color: #e5eaf2; background: #fff; padding: .5rem .75rem; font-size: .9rem; height: auto; box-shadow: none; }
        .e1d-modal-box .form-control:focus, .e1d-modal-box .form-select:focus { border-color: #8db2f0; box-shadow: 0 0 0 3px rgba(44,110,213,.12); }
        .e1d-modal-box .alert { border: 0; border-radius: 10px; margin: .5rem 0 !important; }
        .e1d-modal-box > .d-flex:last-child { margin-top: auto; padding-top: 1rem; border-top: 1px solid #eef2f7; }
        .e1d-modal-box .btn { border-radius: 999px; padding: .42rem 1.15rem; font-weight: 600; }
        .e1d-modal-box .btn-light { background: #f1f5f9; border-color: #f1f5f9; color: #475569; }
        .e1d-modal-box .btn-light:hover { background: #e2e8f0; }
        .e1d-chip { padding: 3px 6px 3px 12px; }
        /* Edit Column: the column list must not take the whole panel, step 2 (the data boxes) has to stay visible. */
        #e1dEditModal .e1d-modal-box > * { flex-shrink: 0; }
        #e1dEditModal .e1d-modal-box > .e1d-addlist { flex: 0 0 auto; height: 30vh; min-height: 120px; max-height: 30vh; }
        #e1dEditModal .e1d-editfields { min-height: 90px; max-height: none; overflow-y: visible; }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', [
        'page_title' => $pageName,
        'sub_title' => 'Every '.$ebayCfg['label'].' listing row, category wise'.($isGeneric ? ' (item specifics kept in the app'.(($ebayCfg['api'] ?? false) ? '; title, price and sales come from the '.$siteName.' API sync' : '').'; enter them with Import CSV, take them out with Export CSV)' : ($isTemu ? ($isAmazon ? ' (product types and item specifics as Amazon holds them)' : ($isTikTok ? ' (category and item specifics as TikTok Shop holds them)' : ' (category and item specifics as Temu holds them)')) : ($ebayCfg['main'] ? ' (main page: changes here also go to eBay 2 and eBay 3)' : ' (follows the eBay 1 page)'))),
    ])

    <div class="row">
        <div class="col-12">
            <div class="card e1d-card">
                <div class="card-body">
                    <div class="e1d-toolbar">
                        <div class="e1d-row">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="e1dAuto" aria-pressed="false" aria-label="Auto Push" title="{{ $noLive ? (! empty($ebayCfg['dimwt']) ? 'Auto Push: when ON, a SKU whose Dim/Wt Master weight or size changed after it was sent is sent again to the live '.$ebayCfg['label'].' listing by itself' : 'Auto Push: '.$ebayCfg['label'].' has no live push from this page yet, so nothing is sent automatically') : 'Auto Push: when ON, the cells you edit and the cells autofill changes are pushed to the live '.$ebayCfg['label'].' listings by themselves (only those cells)' }}">
                            <i class="fas fa-bolt"></i> <b id="e1dAutoState">OFF</b>
                        </button>
                        <div class="btn-group btn-group-sm e1d-fmt" role="group" aria-label="Cell text colour">
                            <button type="button" class="btn btn-outline-secondary e1d-fmt-main" id="e1dTxtApply" title="Text colour: colour the text of the selected cells (the bar shows the colour used)" aria-label="Text colour">
                                <i class="fas fa-font"></i><span class="e1d-swatch" id="e1dTxtSwatch"></span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary e1d-fmt-caret" id="e1dTxtMenu" title="Pick a text colour" aria-label="Pick a text colour"><i class="fas fa-caret-down"></i></button>
                        </div>
                        <div class="btn-group btn-group-sm e1d-fmt" role="group" aria-label="Cell background colour">
                            <button type="button" class="btn btn-outline-secondary e1d-fmt-main" id="e1dBgApply" title="Fill colour: colour the background of the selected cells (the bar shows the colour used)" aria-label="Fill colour">
                                <i class="fas fa-fill-drip"></i><span class="e1d-swatch" id="e1dBgSwatch"></span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary e1d-fmt-caret" id="e1dBgMenu" title="Pick a fill colour" aria-label="Pick a fill colour"><i class="fas fa-caret-down"></i></button>
                        </div>
                        <input type="search" id="e1dSearch" placeholder="Search SKU, parent, title or item ID…" autocomplete="off">
                        <input type="search" id="e1dSearchParent" class="e1d-find" placeholder="Parent" title="Search the Parent column only" autocomplete="off">
                        <input type="search" id="e1dSearchSku" class="e1d-find" placeholder="SKU" title="Search the SKU column only" autocomplete="off">
                        <select id="e1dListed" title="Listing state">
                            <option value="all">All</option>
                            <option value="Listed">Listed</option>
                            <option value="Missing">Missing</option>
                            <option value="Created">Created</option>
                        </select>
                        <select id="e1dNr" title="Required or not">
                            <option value="all">All</option>
                            <option value="REQ">REQ</option>
                            <option value="NR">NRL</option>
                        </select>
                        <select id="e1dStock" title="Stock">
                            <option value="all">Stock</option>
                            <option value="in">INV &gt; 0</option>
                            <option value="out">INV 0</option>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="e1dRefresh" title="Refresh: reload the data" aria-label="Refresh">
                            <i class="fas fa-sync-alt"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success" id="e1dExport" title="CSV: download the table as it is shown (the open tab)" aria-label="CSV">
                            <i class="fas fa-file-csv"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-success" id="e1dExportAll" title="Export CSV: download every row of the open category tab (or of all tabs) with its category, title, price and every item specific. Change it and give it back with Import CSV." aria-label="Export CSV">
                            <i class="fas fa-file-export"></i> Export
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success" id="e1dImport" title="Import CSV: enter data from a CSV. One row per SKU; columns SKU, Category (optional), Title / Price (optional) and one column per item specific. A blank cell leaves what the SKU has. The file Export gives is accepted as it is." aria-label="Import CSV">
                            <i class="fas fa-file-import"></i> Import
                        </button>
                        <input type="file" id="e1dImportFile" accept=".csv,.txt,text/csv" hidden>
                        </div>
                        <div class="e1d-row">
                        <span class="small text-muted" id="e1dPullStatus"></span>
                        @if (! $isTemu && ($ebayCfg['main'] ?? false))
                            <button type="button" class="btn btn-sm btn-outline-dark" id="e1dPullEbay" title="Pull from eBay 1: read the current item specifics of every listed SKU from the live eBay 1 listings" aria-label="Pull from eBay 1">
                                <i class="fas fa-cloud-download-alt"></i>
                            </button>
                        @endif
                        <button type="button" class="btn btn-sm btn-primary" id="e1dPush" title="Push the item specifics of the ticked rows, or of the whole open tab, to the live {{ $ebayCfg['label'] }} listings" disabled>
                            <i class="fas fa-cloud-upload-alt"></i> <span id="e1dPushLabel">0</span>
                        </button>
                        @if(! empty($ebayCfg['dimwt']))
                        <button type="button" class="btn btn-sm btn-outline-primary" id="e1dPushDw" title="Push Dim/Wt" aria-label="Push Dim/Wt" disabled>
                            <i class="fas fa-weight-hanging"></i> <span class="badge bg-primary" id="e1dPushDwLabel">0</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success" id="e1dExportDw" title="Export Dim/Wt CSV: download the item weight (lb, oz, kg) and size (in, cm) from Dim/Wt Master of the ticked SKUs, or of the open tab, to enter on {{ $ebayCfg['label'] }} yourself" aria-label="Export Dim/Wt CSV">
                            <i class="fas fa-file-csv"></i> Dim/Wt
                        </button>
                        @endif
                        @unless($isTemu)
                        <button type="button" class="btn btn-sm btn-outline-primary" id="e1dPushUpc" title="Push UPC to {{ $ebayCfg['label'] }}" aria-label="Push UPC" disabled>
                            <i class="fas fa-barcode"></i> <span class="badge bg-primary" id="e1dPushUpcLabel">0</span>
                        </button>
                        @endunless
                        <button type="button" class="btn btn-sm btn-success" id="e1dAddCol" title="Add Column: add a column to the open category tab" aria-label="Add Column" disabled>
                            <i class="fas fa-plus"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-info text-white" id="e1dSrcBtn" title="Source Data: choose which Technical Specifications column a column of this tab always reads from" aria-label="Source Data" disabled>
                            <i class="fas fa-link"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-warning" id="e1dEditCol" title="Edit Column: set one or more columns to a value on every row of the open tab, or only on the ticked rows" aria-label="Edit Column" disabled>
                            <i class="fas fa-edit"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" id="e1dHdrBtn" title="Edit Column Header: rename the header of any column of this table" aria-label="Edit Column Header">
                            <i class="fas fa-heading"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-dark" id="e1dCatBtn" title="Change Category: move the ticked rows (or the open tab) to another {{ $siteName }} category, picked from every {{ $siteName }} category{{ $isTemu ? ' (changed in the app; the live '.$siteName.' listing keeps its category)' : '' }}" aria-label="Change Category">
                            <i class="fas fa-tags"></i>
                        </button>
                        @if ($isAmazon)
                            <button type="button" class="btn btn-sm btn-outline-danger" id="e1dPtBtn" title="Change product type on Amazon: moves ONE ticked listing to another Amazon product type on the live listing. Amazon checks it first; nothing changes until you confirm." aria-label="Change product type on Amazon">
                                <i class="fas fa-exchange-alt"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-success" id="e1dNewTabBtn" title="New tab: search Amazon's product types, create the tab of the one you pick, and fetch every product Amazon holds in it" aria-label="New product type tab">
                                <i class="fas fa-folder-plus"></i>
                            </button>
                        @endif
                        @if (! empty($ebayCfg['copy_from']))
                            <button type="button" class="btn btn-sm btn-outline-dark" id="e1dSyncMain" title="From {{ $ebayCfg['copy_from']['label'] }}: fetch the category and item specifics of every SKU, and the columns, column groups and cell colours added on the {{ $ebayCfg['copy_from']['label'] }} page. A cell that already has a value here is kept. App only: nothing is sent to {{ $ebayCfg['label'] }}; title, price and product ID are not copied.">
                                <i class="fas fa-download"></i> From {{ $ebayCfg['copy_from']['label'] }}
                            </button>
                        @endif
                        @if ($isTemu)
                            <button type="button" class="btn btn-sm btn-outline-dark{{ $isGeneric ? ' d-none' : '' }}" id="e1dPull" title="Pull from {{ $siteName }}: read the {{ $isAmazon ? 'product type' : 'category' }} and the item specifics of the ticked rows (or of the open tab) from the live {{ $isAmazon ? 'Amazon listings' : $ebayCfg['label'].' products' }}, exactly as {{ $siteName }} holds them">
                                <i class="fas fa-cloud-download-alt"></i> Pull
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-dark{{ ($isGeneric && ! $isMacys) ? ' d-none' : '' }}" id="e1dAllFields" title="{{ $isMacys ? 'Read the category tree and the columns of each category from the '.$ebayCfg['label'].' API where the app has one (a category from the sheet keeps its sheet columns). Nothing is changed on '.$ebayCfg['label'].'.' : 'One time: fetch the fields '.$siteName.' defines for every '.($isAmazon ? 'product type' : 'category').' the SKUs are in, and save the columns in the app' }}">
                                <i class="fas fa-columns"></i> {{ $isMacys ? 'Categories from API' : 'All fields' }}
                            </button>
                            @if ($isMacys)
                                <button type="button" class="btn btn-sm btn-outline-success" id="e1dMacysSheet" title="{{ $ebayCfg['label'] }} sheet: upload the {{ $ebayCfg['label'] }} template (.xlsx). Its categories and column heads become the categories and columns of this page, and the {{ $ebayCfg['label'] }} export uses the same sheet.">
                                    <i class="fas fa-file-excel"></i> {{ $ebayCfg['label'] }} sheet
                                </button>
                                <input type="file" id="e1dMacysFile" accept=".xlsx,.xlsm" hidden>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="e1dMacysFill" title="Fill from masters: fills the blank cells of the ticked rows (or of the open tab) with what CP Master, Title / Description / Image masters know. A value already there is kept.">
                                    <i class="fas fa-magic"></i> Fill from masters
                                </button>
                                <button type="button" class="btn btn-sm btn-primary" id="e1dMacysExport" data-template="{{ $exportTemplate }}" title="{{ $ebayCfg['label'] }} Export: downloads the {{ $ebayCfg['label'] }} sheet of the ticked SKUs only (with nothing ticked, of the open tab). It uses the category and the values of this page.">
                                    <i class="fas fa-file-export"></i> {{ $ebayCfg['label'] }} Export
                                </button>
                            @endif
                            @if ($isAmazon)
                                <button type="button" class="btn btn-sm btn-outline-dark" id="e1dFetchCats" title="Fetch categories: read the Amazon product type (and the values) of every listed SKU that has no product type yet, straight from Amazon. Categories on this page come from Amazon only.">
                                    <i class="fas fa-sitemap"></i> Fetch categories
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-dark" id="e1dFetchTitles" title="Fetch titles: read the title Amazon shows for every listed SKU, straight from Amazon (read only, nothing is changed on Amazon).">
                                    <i class="fas fa-heading"></i> Fetch titles
                                </button>
                            @endif
                            @if ($isTikTok)
                                <span class="btn-group btn-group-sm" role="group" aria-label="Open TikTok 1 or 2">
                                    <a class="btn btn-outline-secondary {{ $ebayCfg['key'] === 'tiktok1' ? 'active' : '' }}" href="/tiktok1-item-data">TikTok 1</a>
                                    <a class="btn btn-outline-secondary {{ $ebayCfg['key'] === 'tiktok2' ? 'active' : '' }}" href="/tiktok2-item-data">TikTok 2</a>
                                </span>
                            @elseif (! $isAmazon && ! $isGeneric)
                                <span class="btn-group btn-group-sm" role="group" aria-label="Open Temu 1, 2 or 3">
                                    <a class="btn btn-outline-secondary {{ $ebayCfg['key'] === 'temu1' ? 'active' : '' }}" href="/temu1-item-data">Temu 1</a>
                                    <a class="btn btn-outline-secondary {{ $ebayCfg['key'] === 'temu2' ? 'active' : '' }}" href="/temu2-item-data">Temu 2</a>
                                    <a class="btn btn-outline-secondary {{ $ebayCfg['key'] === 'temu3' ? 'active' : '' }}" href="/temu3-item-data">Temu 3</a>
                                </span>
                            @endif
                        @else
                            @unless ($ebayCfg['main'])
                                <button type="button" class="btn btn-sm btn-outline-dark" id="e1dSyncMain" title="Sync from eBay 1: bring item specifics, categories and added columns of every SKU in line with the eBay 1 page (app only, nothing is sent to {{ $ebayCfg['label'] }}; title and price are not copied)">
                                    <i class="fas fa-download"></i> From eBay 1
                                </button>
                            @endunless
                            <span class="btn-group btn-group-sm" role="group" aria-label="Open eBay 1, 2 or 3">
                                <a class="btn btn-outline-secondary {{ $ebayNo === 1 ? 'active' : '' }}" href="/ebay1-data">eBay 1</a>
                                <a class="btn btn-outline-secondary {{ $ebayNo === 2 ? 'active' : '' }}" href="/ebay2-item-data">eBay 2</a>
                                <a class="btn btn-outline-secondary {{ $ebayNo === 3 ? 'active' : '' }}" href="/ebay3-item-data">eBay 3</a>
                            </span>
                        @endif
                        <button type="button" class="btn btn-sm btn-danger" id="e1dDelCol" title="Delete Column: delete one item-specific column of the open category tab{{ $isTemu ? ' in the app ('.$siteName.' is not changed)' : ', here and on the live '.$ebayCfg['label'].' listings' }}" aria-label="Delete Column" disabled>
                            <i class="fas fa-trash-alt"></i>
                        </button>
                        <div class="e1g-wrap" id="e1gWrap">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="e1gBtn" title="Column headers: show the columns of a header (Basics, Common, Others and your own)" aria-label="Column headers">
                                <i class="fas fa-columns"></i>
                            </button>
                            <div class="e1g-panel" id="e1gPanel" hidden>
                                <input type="search" id="e1gSearch" placeholder="Search headers or columns…" autocomplete="off">
                                <div id="e1gBody"></div>
                            </div>
                        </div>
                        <div class="e1d-badges" id="e1dBadges"></div>
                        </div>
                    </div>

                    <div class="e1d-job" id="e1dJob" hidden>
                        <div class="e1d-job-head">
                            <span class="e1d-job-icon" id="e1dJobIcon"></span>
                            <strong id="e1dJobTitle"></strong>
                            <span class="e1d-job-counts"><span class="e1d-ok" id="e1dJobOk"></span> <span class="e1d-bad" id="e1dJobBad"></span></span>
                            <button type="button" class="e1d-job-x" id="e1dJobClose" title="Dismiss" aria-label="Dismiss"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="e1d-job-bar"><span class="e1d-job-ok" id="e1dJobBarOk"></span><span class="e1d-job-bad" id="e1dJobBarBad"></span></div>
                        <div class="e1d-job-note" id="e1dJobNote"></div>
                    </div>

                    <div class="e1d-tabs" id="e1dTabs" role="tablist" aria-label="{{ $siteName }} categories"></div>

                    <div id="ebay1-data-table"@if($isAmazon) class="e1d-amz"@endif></div>
                </div>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dAddModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dAddTitle">
            <h5 id="e1dAddTitle" class="mb-2"><i class="fas fa-plus-circle text-success"></i> Add Column</h5>
            <p class="small text-muted mb-2" id="e1dAddIntro"></p>
            <label class="form-label small fw-bold" for="e1dAddInput">Search a column, or type a new name</label>
            <div class="e1d-chips" id="e1dAddChips"></div>
            <input type="text" id="e1dAddInput" class="form-control form-control-sm mb-1" placeholder="e.g. Impedance" autocomplete="off">
            <div class="e1d-addlist" id="e1dAddList" role="listbox"></div>
            <div class="small my-2" id="e1dAddHint"></div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-light" id="e1dAddCancel">Cancel</button>
                <button type="button" class="btn btn-sm btn-success" id="e1dAddGo" disabled>Add column</button>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dSrcModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dSrcTitle">
            <h5 id="e1dSrcTitle" class="mb-2"><i class="fas fa-link text-info"></i> Source Data</h5>
            <p class="small text-muted mb-2" id="e1dSrcIntro"></p>
            <label class="form-label small fw-bold" for="e1dSrcCol">Column of this tab</label>
            <select id="e1dSrcCol" class="form-select form-select-sm mb-2"></select>
            <label class="form-label small fw-bold" for="e1dSrcInput">Technical Specifications column to read from</label>
            <input type="text" id="e1dSrcInput" class="form-control form-control-sm mb-1" placeholder="Search a column…" autocomplete="off">
            <div class="e1d-addlist" id="e1dSrcList" role="listbox"></div>
            <div class="small my-2" id="e1dSrcHint"></div>
            <div class="d-flex justify-content-between gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="e1dSrcClear" title="Stop syncing this column">Remove source</button>
                <span class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" id="e1dSrcCancel">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="e1dSrcSave" disabled>Save</button>
                </span>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dEditModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dEditTitle">
            <h5 id="e1dEditTitle" class="mb-2"><i class="fas fa-edit text-warning"></i> Edit Column</h5>
            <p class="small text-muted mb-2" id="e1dEditIntro"></p>
            <div id="e1dEditSkus"></div>
            <label class="form-label small fw-bold" for="e1dEditSearch">1. Search and tick the columns to edit</label>
            <input type="text" id="e1dEditSearch" class="form-control form-control-sm mb-1" placeholder="Quick search a column…" autocomplete="off">
            <label class="e1d-addopt fw-bold border-bottom mb-1"><input type="checkbox" id="e1dEditAll"> Columns shown (tick one or more)</label>
            <div class="e1d-addlist" id="e1dEditList" role="listbox"></div>
            <div class="small my-2 fw-bold" id="e1dEditPicked"></div>
            <label class="form-label small fw-bold">2. New data for each ticked column</label>
            <div class="e1d-editfields" id="e1dEditFields"></div>
            <div class="small my-2" id="e1dEditHint"></div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-light" id="e1dEditCancel">Cancel</button>
                <button type="button" class="btn btn-sm btn-warning" id="e1dEditGo" disabled>Apply</button>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dHdrModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dHdrTitle">
            <h5 id="e1dHdrTitle" class="mb-2"><i class="fas fa-heading text-secondary"></i> Edit Column Header</h5>
            <p class="small text-muted mb-2" id="e1dHdrIntro"></p>
            <input type="text" id="e1dHdrSearch" class="form-control form-control-sm mb-2" placeholder="Quick search a column…" autocomplete="off">
            <div class="e1d-addlist mb-2" id="e1dHdrList"></div>
            <div class="small text-muted mb-2">Only the name shown in the table header changes. Item specific names on eBay and the data stay as they are. Saved in this browser.</div>
            <div class="d-flex justify-content-between gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="e1dHdrReset" title="Put every header back to its original name">Reset all</button>
                <span class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" id="e1dHdrCancel">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="e1dHdrGo">Save</button>
                </span>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dCatModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dCatTitle">
            <h5 id="e1dCatTitle" class="mb-2"><i class="fas fa-tags text-dark"></i> Change Category</h5>
            <p class="small text-muted mb-2" id="e1dCatIntro"></p>
            <div class="mb-2" id="e1dCatSibBox" hidden>
                <label class="e1d-addopt border rounded mb-1"><input type="checkbox" id="e1dCatSibToggle" checked> <span id="e1dCatSibText"></span></label>
                <div class="small text-muted" id="e1dCatSibCats"></div>
            </div>
            <label class="e1d-addopt fw-bold border-bottom mb-1"><input type="checkbox" id="e1dCatAllSkus"> <span id="e1dCatSkuHead">SKUs</span></label>
            <div class="e1d-addlist mb-2" id="e1dCatSkus" style="max-height:{{ in_array($ebayCfg['base'], ['/ebay1-data', '/tiktok1-item-data', '/tiktok2-item-data'], true) ? '230' : '170' }}px"></div>
            <div class="mb-2" id="e1dCatSuggestBox" hidden>
                <div class="small fw-bold mb-1">Suggested categories <span class="text-muted fw-normal">(click one to pick it)</span></div>
                <div id="e1dCatSuggest"></div>
            </div>
            <label class="form-label small fw-bold" for="e1dCatSearch">Move them to this eBay category</label>
            <input type="text" id="e1dCatSearch" class="form-control form-control-sm mb-1" placeholder="Search all eBay categories, e.g. car subwoofers" autocomplete="off">
            <div class="small text-muted mb-1" id="e1dCatCount"></div>
            <div class="e1d-addlist mb-2" id="e1dCatList" role="listbox" style="max-height:230px"></div>
            <div class="e1d-catpicked" id="e1dCatPicked">No category picked yet.</div>
            <div class="small my-2" id="e1dCatHint"></div>
            <div class="d-flex justify-content-between gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="e1dCatRefresh" title="Fetch the category list from eBay again">Refetch list</button>
                <span class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" id="e1dCatCancel">Cancel</button>
                    <button type="button" class="btn btn-sm btn-dark" id="e1dCatGo" disabled>Change category</button>
                </span>
            </div>
        </div>
    </div>

    @if ($isAmazon)
    <div class="e1d-modal" id="e1dPtModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dPtTitle">
            <h5 id="e1dPtTitle" class="mb-2"><i class="fas fa-exchange-alt text-danger"></i> Change product type on Amazon</h5>
            <div class="alert alert-warning small py-2 mb-2">
                This changes the <b>live Amazon listing</b>, one SKU at a time. Amazon checks the change first and nothing is changed
                until you press "Change on Amazon". Price and stock are not touched, but the new product type has its own required
                fields, so Amazon may refuse it or ask for values the listing does not have yet.
            </div>
            <div class="small mb-1"><b>SKU</b>: <span id="e1dPtSku">-</span></div>
            <div class="small mb-2"><b>Product type now</b>: <span id="e1dPtOld">-</span></div>
            <label class="form-label small fw-bold" for="e1dPtType">Move it to this product type</label>
            <input type="text" id="e1dPtType" class="form-control form-control-sm mb-1" list="e1dPtTypes" placeholder="e.g. MICROPHONE" autocomplete="off" spellcheck="false" style="text-transform:uppercase">
            <datalist id="e1dPtTypes"></datalist>
            <div class="small text-muted mb-2">Type the Amazon product type name (capital letters and underscores). The types already used on this page are suggested.</div>
            <div class="small my-2" id="e1dPtResult"></div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-light" id="e1dPtCancel">Close</button>
                <button type="button" class="btn btn-sm btn-outline-dark" id="e1dPtCheck">Check with Amazon</button>
                <button type="button" class="btn btn-sm btn-danger" id="e1dPtGo" disabled>Change on Amazon</button>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dNtModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dNtTitle">
            <h5 id="e1dNtTitle" class="mb-2"><i class="fas fa-folder-plus text-success"></i> New product type tab</h5>
            <p class="small text-muted mb-2">
                Search Amazon's product types and pick one. The tab is created with the fields Amazon defines for it, then every
                product Amazon holds in that product type (and that is in this app) is fetched into the tab. Nothing is changed on Amazon.
            </p>
            <label class="form-label small fw-bold" for="e1dNtSearch">Amazon product type</label>
            <input type="text" id="e1dNtSearch" class="form-control form-control-sm mb-1" placeholder="Search, e.g. microphone, guitar, pet toy" autocomplete="off">
            <div class="small text-muted mb-1" id="e1dNtCount"></div>
            <div class="e1d-addlist mb-2" id="e1dNtList" role="listbox" style="max-height:260px"></div>
            <div class="e1d-catpicked" id="e1dNtPicked">No product type picked yet.</div>
            <div class="small my-2" id="e1dNtStatus"></div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-light" id="e1dNtCancel">Close</button>
                <button type="button" class="btn btn-sm btn-success" id="e1dNtGo" disabled>Create tab and fetch products</button>
            </div>
        </div>
    </div>
    @endif

    <div class="e1d-modal" id="e1dMissModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dMissTitle">
            <h5 id="e1dMissTitle" class="mb-2"><i class="fas fa-history text-danger"></i> Missing specifics history</h5>
            <p class="small text-muted mb-2">Item specific cells with no data, over every category. One figure per day.</p>
            <div id="e1dMissBody"></div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-light" id="e1dMissCancel">Close</button>
            </div>
        </div>
    </div>

    <div class="e1d-modal" id="e1dDelModal" hidden>
        <div class="e1d-modal-box" role="dialog" aria-modal="true" aria-labelledby="e1dDelTitle">
            <h5 id="e1dDelTitle" class="mb-2"><i class="fas fa-trash-alt text-danger"></i> Delete Column</h5>
            <p class="small text-muted mb-2" id="e1dDelIntro"></p>
            <input type="text" id="e1dDelSearch" class="form-control form-control-sm mb-1" placeholder="Quick search a column…" autocomplete="off">
            <label class="e1d-addopt fw-bold border-bottom mb-1"><input type="checkbox" id="e1dDelAll"> Columns of this tab (tick one or more)</label>
            <div class="e1d-addlist mb-2" id="e1dDelList"></div>
            <div class="alert alert-danger small py-2 mb-2" id="e1dDelWarn"></div>
            <div class="small mb-2" id="e1dDelProgress"></div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-light" id="e1dDelCancel">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger" id="e1dDelGo">Delete column</button>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            'use strict';

            const E1_BASE = @json($ebayCfg['base']);
            const E1_MAIN = @json((bool) $ebayCfg['main']);
            // Channel wording and column heads (Temu and Amazon use their own names; the row keys stay the same).
            // E1_TEMU is true for every channel that shows the marketplace's own categories and fields (Temu, Amazon).
            const E1_TEMU = @json($isTemu);
            const E1_AMAZON = @json($isAmazon);
            // Dim/Wt Master columns + Push Dim/Wt (eBay, Amazon, Temu, TikTok, Newegg, Reverb); generic pages find the listing by SKU.
            const E1_DIMWT = @json(! empty($ebayCfg['dimwt']));
            const E1_DW_NOID = @json(! empty($ebayCfg['dimwt_noid']));
            const E1_DW_NOTE = @json((string) ($ebayCfg['dimwt_note'] ?? 'the package weight and size'));
            // A category / product type change is also sent to the live listing (eBay, Amazon); Temu and TikTok Shop: app only.
            const E1_CAT_LIVE = !E1_TEMU || E1_AMAZON;
            const E1_CAT_WORD = E1_AMAZON ? 'product type' : 'category';
            const E1_ITEM_WORD = E1_AMAZON ? 'listing' : 'product';
            const E1_SITE = @json($siteName);
            // eBay 1, TikTok 1 and TikTok 2: the Change Category window suggests categories and offers the sibling SKUs.
            const E1_SIB = ['/ebay1-data', '/tiktok1-item-data', '/tiktok2-item-data'].indexOf(E1_BASE) !== -1;
            const E1_LABEL = @json($ebayCfg['label']);
            const E1_TITLE_NAME = @json($ebayCfg['title_name'] ?? 'eBay title');
            const E1_PRICE_NAME = @json($ebayCfg['price_name'] ?? 'Price');
            const E1_TITLE_MAX = @json((int) ($ebayCfg['title_max'] ?? 80));
            const E1_ITEM_URL = @json($ebayCfg['item_url'] ?? 'https://www.ebay.com/itm/');
            const E1_CAN_PUSH = @json(! $noLive);
            const E1_ITEM_URL_SUFFIX = @json($ebayCfg['item_url_suffix'] ?? '');
            const E1_COL_TITLES = @json((object) ($ebayCfg['col_titles'] ?? []));
            const E1_COL_HIDE = @json($ebayCfg['hide'] ?? []);
            const E1_ID_RE = new RegExp(@json($idPattern));
            const E1_TITLE_KEY = String(E1_TITLE_NAME).toLowerCase().replace(/[^a-z0-9]+/g, '');
            const E1_PRICE_KEY = String(E1_PRICE_NAME).toLowerCase().replace(/[^a-z0-9]+/g, '');

            // ---- Main page (eBay 1) only: every change that was accepted here is repeated on the eBay 2 and eBay 3 pages,
            // in the app and on their live listings, SKU by SKU (the eBay title included). A change made on
            // the eBay 2 / eBay 3 page stays there. The repeats run one after another in the background. ----
            const E1_MIRRORS = [{ name: 'eBay 2', base: '/ebay2-item-data' }, { name: 'eBay 3', base: '/ebay3-item-data' }];
            const E1_MIRROR_PATHS = ['/change-category', '/add-column', '/save-source', '/delete-specific', '/edit-column', '/push'];
            let mirrorQueue = Promise.resolve();
            let mirrorLeft = 0;
            let mirrorProblems = [];

            function mirrorChip() {
                let chip = document.getElementById('e1dMirrorChip');
                if (!chip) {
                    chip = document.createElement('div');
                    chip.id = 'e1dMirrorChip';
                    chip.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:2999;max-width:min(420px,90vw);padding:8px 14px;border-radius:12px;font-size:12px;font-weight:600;color:#fff;box-shadow:0 8px 24px rgba(15,23,42,.3);cursor:pointer;';
                    chip.title = 'Click to hide';
                    chip.addEventListener('click', function () { chip.hidden = true; });
                    document.body.appendChild(chip);
                }
                return chip;
            }

            function mirrorStatus() {
                const chip = mirrorChip();
                if (mirrorLeft > 0) {
                    chip.hidden = false;
                    chip.style.background = '#2563eb';
                    chip.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Repeating on eBay 2 and eBay 3… (' + mirrorLeft + ' left)';
                } else if (mirrorProblems.length) {
                    chip.hidden = false;
                    chip.style.background = '#dc2626';
                    chip.textContent = 'eBay 2 / eBay 3: ' + mirrorProblems.length + ' problem' + (mirrorProblems.length === 1 ? '' : 's') + '. ' + mirrorProblems.slice(0, 3).join(' | ') + (mirrorProblems.length > 3 ? ' …' : '');
                } else if (!chip.hidden) {
                    chip.style.background = '#16a34a';
                    chip.textContent = 'Also done on eBay 2 and eBay 3.';
                    setTimeout(function () { if (mirrorLeft === 0 && !mirrorProblems.length) chip.hidden = true; }, 4000);
                }
            }

            // What to send to the eBay 2 / eBay 3 page for a change that eBay 1 accepted, or null to skip it.
            function mirrorBody(path, body, json) {
                if (!body || typeof body !== 'object') return null;
                if (path === '/push') {
                    const done = new Set((json.results || []).filter(function (r) { return r.status === 'pushed' || r.status === 'unchanged'; }).map(function (r) { return String(r.sku); }));
                    const items = (body.items || []).filter(function (it) { return done.has(String(it.sku)); }).map(function (it) {
                        const out = { sku: it.sku };
                        if (it.specifics && Object.keys(it.specifics).length) out.specifics = it.specifics;
                        if (it.price) out.price = it.price;
                        if (it.title) out.title = it.title;
                        return out;
                    }).filter(function (it) { return it.specifics || it.price || it.title; });
                    return items.length ? { items: items } : null;
                }
                if (path === '/change-category') {
                    const ok = new Set((json.results || []).filter(function (r) { return r.ebay !== 'failed'; }).map(function (r) { return String(r.sku); }));
                    const skus = (body.skus || []).filter(function (s) { return ok.has(String(s)); });
                    return skus.length ? Object.assign({}, body, { skus: skus }) : null;
                }
                if (path === '/edit-column') {
                    return body;
                }
                return body;
            }

            function mirrorPush(path, body, json) {
                const send = mirrorBody(path, body, json);
                if (!send) return;
                E1_MIRRORS.forEach(function (target) {
                    mirrorLeft++;
                    mirrorStatus();
                    mirrorQueue = mirrorQueue.then(async function () {
                        try {
                            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                            const res = await window.fetch(target.base + path, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify(send),
                            });
                            let out = {};
                            try { out = await res.json(); } catch (e) {}
                            if (!res.ok || out.success === false) {
                                mirrorProblems.push(target.name + ' ' + path.slice(1) + ': ' + (out.message || ('HTTP ' + res.status)));
                            }
                            (out.results || []).forEach(function (r) {
                                if (r.status === 'failed' || r.ebay === 'failed') mirrorProblems.push(target.name + ' ' + (r.sku || '') + ': ' + (r.message || 'failed'));
                            });
                        } catch (e) {
                            mirrorProblems.push(target.name + ' ' + path.slice(1) + ': ' + (e && e.message ? e.message : 'failed'));
                        }
                        mirrorLeft--;
                        mirrorStatus();
                    });
                });
            }

            if (E1_MAIN) {
                const nativeFetch = window.fetch.bind(window);
                window.fetch = async function (input, init) {
                    const res = await nativeFetch(input, init);
                    try {
                        if (res.ok && init && String(init.method || '').toUpperCase() === 'POST' && typeof input === 'string' && input.indexOf(E1_BASE + '/') === 0) {
                            const path = input.slice(E1_BASE.length);
                            if (E1_MIRROR_PATHS.indexOf(path) !== -1) {
                                const json = await res.clone().json().catch(function () { return {}; });
                                if (json.success !== false) mirrorPush(path, JSON.parse(String(init.body || '{}')), json);
                            }
                        }
                    } catch (e) { /* a repeat must never break the eBay 1 action */ }
                    return res;
                };
            }

            const ALL = '__all__';
            const NO_CATEGORY = 'No category';
            let table = null;
            let tableReady = false;
            let rows = [];
            let activeTab = ALL;
            let extraTabs = []; // Amazon: product types of the tabs created by hand
            let searchTimer = null;

            function esc(value) {
                return String(value == null ? '' : value)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            }

            function catKey(row) {
                return String(row.category || '').trim() || NO_CATEGORY;
            }

            // Tab label: the last part of the category path; the whole path is the tooltip.
            function catLabel(key) {
                if (key === NO_CATEGORY) return key;
                const parts = key.split(/\s*(?:>|:|\/)\s*/).filter(Boolean);
                return parts.length ? parts[parts.length - 1] : key;
            }

            function isParentRow(row) {
                const sku = String(row.sku || '').trim();
                return /parent/i.test(sku);
            }

            // Products whose SKU is the parent name stay on the page (GSS UKU, MS MOB).
            // They stay out of the missing counts, which is how this page read before those rows were shown.
            function countsTowardMissing(row) {
                const sku = String(row.sku || '').trim();
                const parent = String(row.parent || '').trim();
                return parent === '' || sku.toLowerCase() !== parent.toLowerCase();
            }

            function inStock(row) {
                return Number(row.inv) > 0;
            }

            function isMissing(row) {
                return inStock(row) && row.nr_req !== 'NR' && row.listed !== 'Listed' && row.listed !== 'Created';
            }

            function passesControls(row) {
                const q = String(document.getElementById('e1dSearch').value || '').trim().toLowerCase();
                if (q) {
                    const hay = (row.sku + ' ' + row.parent + ' ' + row.ebay_title + ' ' + row.item_id).toLowerCase();
                    if (hay.indexOf(q) === -1) return false;
                }
                const parentQ = String(document.getElementById('e1dSearchParent').value || '').trim().toLowerCase();
                if (parentQ && String(row.parent || '').toLowerCase().indexOf(parentQ) === -1) return false;
                const skuQ = String(document.getElementById('e1dSearchSku').value || '').trim().toLowerCase();
                if (skuQ && String(row.sku || '').toLowerCase().indexOf(skuQ) === -1) return false;
                const listed = document.getElementById('e1dListed').value;
                if (listed === 'Listed' && row.listed !== 'Listed') return false;
                if (listed === 'Created' && row.listed !== 'Created') return false;
                if (listed === 'Missing' && !isMissing(row)) return false;
                const nr = document.getElementById('e1dNr').value;
                if (nr === 'REQ' && row.nr_req === 'NR') return false;
                if (nr === 'NR' && row.nr_req !== 'NR') return false;
                const stock = document.getElementById('e1dStock').value;
                if (stock === 'in' && !inStock(row)) return false;
                if (stock === 'out' && inStock(row)) return false;
                return true;
            }

            function passesTab(row) {
                return activeTab === ALL || catKey(row) === activeTab;
            }

            // Tabs are counted with the search and filters applied, so the numbers match what the tab then shows.
            function renderTabs() {
                const counts = new Map();
                let total = 0;
                rows.forEach(function (row) {
                    if (!passesControls(row)) return;
                    total++;
                    const key = catKey(row);
                    counts.set(key, (counts.get(key) || 0) + 1);
                });
                const keys = Array.from(counts.keys()).sort(function (a, b) {
                    if (a === NO_CATEGORY) return 1;
                    if (b === NO_CATEGORY) return -1;
                    return catLabel(a).localeCompare(catLabel(b));
                });
                // Amazon: the product type tabs created by hand stay, even while no SKU is in them.
                const handTabs = new Set(E1_AMAZON ? extraTabs : []);
                handTabs.forEach(function (key) { if (!counts.has(key)) { counts.set(key, 0); keys.push(key); } });
                keys.sort(function (a, b) {
                    if (a === NO_CATEGORY) return 1;
                    if (b === NO_CATEGORY) return -1;
                    return catLabel(a).localeCompare(catLabel(b));
                });
                if (activeTab !== ALL && !counts.has(activeTab)) activeTab = ALL;
                const missingTotals = tabMissingTotals();
                scheduleMissingSnapshot();

                const holder = document.getElementById('e1dTabs');
                holder.innerHTML = '';
                function addTab(key, label, title, count) {
                    const tab = document.createElement('button');
                    tab.type = 'button';
                    tab.className = 'e1d-tab' + (key === activeTab ? ' active' : '');
                    tab.setAttribute('role', 'tab');
                    tab.title = title;
                    const miss = missingTotals.get(key) || 0;
                    tab.innerHTML = '<span class="e1d-tab-name">' + esc(label) + '</span><span class="e1d-tab-count">' + count + '</span>'
                        + (miss ? '<span class="e1d-tab-miss" title="' + miss.toLocaleString() + ' missing values, all columns of this tab added up (the red numbers on its column headers)">' + miss.toLocaleString() + '</span>' : '');
                    if (handTabs.has(key) && count === 0) {
                        const close = document.createElement('span');
                        close.className = 'e1d-tab-count';
                        close.textContent = '×';
                        close.title = 'Remove this empty tab';
                        close.addEventListener('click', function (ev) {
                            ev.stopPropagation();
                            removeHandTab(key);
                        });
                        tab.appendChild(close);
                    }
                    tab.addEventListener('click', function () {
                        activeTab = key;
                        renderTabs();
                        syncSpecColumns();
                        applyFilters();
                        updateDelButton();
                        updatePushButton();
                        updateMissingBadges();
                    });
                    holder.appendChild(tab);
                }
                addTab(ALL, 'All', 'All categories', total);
                keys.forEach(function (key) { addTab(key, catLabel(key), key, counts.get(key)); });
            }

            // A specific named SKU is not a column (the SKU column is already on the left), so it is not a missing spec.
            const SPEC_NOT_A_COLUMN = new Set(['sku']);

            function displayedSpecGroups(tabRows) {
                const counts = new Map();
                tabRows.forEach(function (row) {
                    if (!row.specifics || Array.isArray(row.specifics)) return;
                    Object.keys(row.specifics).forEach(function (name) {
                        counts.set(name, (counts.get(name) || 0) + 1);
                    });
                });
                const groups = new Map();
                counts.forEach(function (n, name) {
                    const canon = gKey(String(name).replace(/\([^)]*\)/g, '')) || gKey(name);
                    if (SPEC_NOT_A_COLUMN.has(canon)) return;
                    if (!groups.has(canon)) groups.set(canon, []);
                    groups.get(canon).push(name);
                });
                const out = [];
                groups.forEach(function (names) {
                    names.sort(function (a, b) {
                        return (counts.get(b) - counts.get(a)) || (a.length - b.length) || a.localeCompare(b);
                    });
                    out.push(names);
                });
                return out;
            }

            // Missing values of every column of each tab added up (the same rule as the red number on a column header:
            // every row of the tab counts, columns hidden with Hide Columns do not). The All tab has the page columns only.
            // "Missing specifics" counts only the item-specific columns that category tab shows.
            function tabMissingTotals() {
                const baseFields = [];
                baseColumns().forEach(function (c) {
                    if (c.field && !E1_NO_MISS.has(c.field) && !hiddenFields.has(c.field)) baseFields.push(c.field);
                });
                const byTab = new Map();
                const counted = rows.filter(countsTowardMissing);
                byTab.set(ALL, { rows: counted, fields: new Set(baseFields) });
                counted.forEach(function (row) {
                    const key = catKey(row);
                    if (!byTab.has(key)) byTab.set(key, { rows: [], fields: new Set(baseFields) });
                    const tab = byTab.get(key);
                    tab.rows.push(row);
                    if (row.specifics && !Array.isArray(row.specifics)) {
                        Object.keys(row.specifics).forEach(function (name) {
                            const canon = gKey(String(name).replace(/\([^)]*\)/g, '')) || gKey(name);
                            if (SPEC_NOT_A_COLUMN.has(canon)) return;
                            const field = specKey(name);
                            if (!hiddenFields.has(field)) {
                                tab.fields.add(field);
                                // "Color" and "Color (Main)" are one column on screen, so they count once.
                                tab.canon = tab.canon || new Map();
                                tab.canon.set(field, canon);
                            }
                        });
                    }
                });
                const totals = new Map();
                const specBase = new Set(baseFields);
                const spec = { missing: 0, cells: 0, categories: [] };
                byTab.forEach(function (tab, key) {
                    let sum = 0;
                    const groups = new Map();
                    tab.fields.forEach(function (field) {
                        const canon = specBase.has(field) || !tab.canon ? field : 'c:' + (tab.canon.get(field) || field);
                        if (!groups.has(canon)) groups.set(canon, []);
                        groups.get(canon).push(field);
                    });
                    groups.forEach(function (group) {
                        for (let i = 0; i < tab.rows.length; i++) {
                            if (group.every(function (field) { return isMissingValue(tab.rows[i][field]); })) sum++;
                        }
                    });
                    totals.set(key, sum);
                    if (key === ALL) return;
                    let specSum = 0, specCells = 0;
                    const columns = [];
                    const every = [];
                    displayedSpecGroups(tab.rows).forEach(function (names) {
                        let colMiss = 0;
                        for (let i = 0; i < tab.rows.length; i++) {
                            specCells++;
                            const row = tab.rows[i];
                            // A cell is missing only when every spelling of that column is empty, which is what the
                            // table shows after "Color" and "Color (Main)" are merged into one column.
                            const miss = names.every(function (name) {
                                const raw = row.specifics && !Array.isArray(row.specifics) ? row.specifics[name] : undefined;
                                return isMissingValue(raw) && isMissingValue(row[specKey(name)]);
                            });
                            if (miss) {
                                specSum++;
                                colMiss++;
                            }
                        }
                        if (colMiss) columns.push({ name: names[0], missing: colMiss });
                        every.push({ name: names[0], missing: colMiss, present: tab.rows.length - colMiss, total: tab.rows.length });
                    });
                    columns.sort(function (a, b) { return b.missing - a.missing || a.name.localeCompare(b.name); });
                    every.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }); });
                    spec.missing += specSum;
                    spec.cells += specCells;
                    // "every" (all columns with present / total) is for the screen only; the saved history keeps "columns".
                    spec.categories.push({ name: key, missing: specSum, cells: specCells, columns: columns, every: every });
                });
                spec.categories.sort(function (a, b) { return b.missing - a.missing || a.name.localeCompare(b.name); });
                specMissing = spec;
                return totals;
            }

            // ---- Change Category: pick any eBay category, apply it to many SKUs at once (ticked rows, else the open tab). ----
            let catRows = [];          // rows the window was opened for
            let catPicked = new Set(); // SKUs ticked in the window
            let catChoice = null;      // { id, path }
            let catTimer = null;
            let catBusy = false;
            let catSeq = 0;

            function catScope() {
                const selected = table && tableReady ? table.getSelectedData() : [];
                if (selected.length) return { selected: true, rows: selected };
                if (activeTab === ALL || !table || !tableReady) return { selected: false, rows: [] };
                return { selected: false, rows: table.getData('active').filter(passesTab) };
            }

            // ---- eBay 1: sibling SKUs (same parent, or the same SKU name apart from the last word, e.g. GFS RED / GFS BLACK) ----
            let catSib = new Set(); // SKUs added to the window as siblings of the rows it was opened for

            function skuWords(sku) {
                return String(sku || '').trim().toUpperCase().split(/\s+/).filter(Boolean);
            }

            function findSiblings(base) {
                const have = new Set(base.map(function (r) { return String(r.sku); }));
                const parents = new Set();
                const bases = new Set();   // SKU name without its last word
                const prefixes = new Set(); // every shorter beginning of a SKU name
                base.forEach(function (r) {
                    const p = String(r.parent || '').trim().toLowerCase();
                    if (p) parents.add(p);
                    const w = skuWords(r.sku);
                    if (w.length >= 2) {
                        bases.add(w.slice(0, -1).join(' '));
                        for (let n = 1; n < w.length; n++) prefixes.add(w.slice(0, n).join(' '));
                    }
                });
                return rows.filter(function (r) {
                    const sku = String(r.sku || '');
                    if (!sku || have.has(sku) || isParentRow(r)) return false;
                    const p = String(r.parent || '').trim().toLowerCase();
                    if (p && parents.has(p)) return true;
                    const w = skuWords(sku);
                    if (w.length < 2) return false;
                    if (prefixes.has(w.slice(0, -1).join(' '))) return true;
                    for (let n = 1; n < w.length; n++) if (bases.has(w.slice(0, n).join(' '))) return true;
                    return false;
                }).slice(0, 500);
            }

            function catCurrent(row) {
                const key = catKey(row);
                return key === NO_CATEGORY ? 'No category' : key;
            }

            function renderCatSibSummary() {
                const box = document.getElementById('e1dCatSibBox');
                if (!E1_SIB) { box.hidden = true; return; }
                const sibRows = catRows.filter(function (r) { return catSib.has(String(r.sku)); });
                box.hidden = false;
                const picked = sibRows.filter(function (r) { return catPicked.has(String(r.sku)); }).length;
                const toggle = document.getElementById('e1dCatSibToggle');
                toggle.disabled = !sibRows.length;
                toggle.checked = sibRows.length > 0 && picked === sibRows.length;
                toggle.indeterminate = picked > 0 && picked < sibRows.length;
                document.getElementById('e1dCatSibText').innerHTML = sibRows.length
                    ? 'Also move the <b>' + sibRows.length + ' sibling SKU' + (sibRows.length === 1 ? '' : 's') + '</b> (same parent / same SKU name) in one shot <span class="text-muted">· ' + picked + ' ticked</span>'
                    : 'No sibling SKUs found (same parent or same SKU name).';
                const counts = {};
                sibRows.forEach(function (r) { const c = catCurrent(r); counts[c] = (counts[c] || 0) + 1; });
                const parts = Object.keys(counts).sort(function (a, b) { return counts[b] - counts[a]; }).map(function (c) { return esc(c) + ' (' + counts[c] + ')'; });
                document.getElementById('e1dCatSibCats').innerHTML = parts.length ? 'Siblings now sit in: ' + parts.join(' · ') : '';
            }

            let catSuggestSeq = 0;
            async function loadCatSuggestions() {
                const box = document.getElementById('e1dCatSuggestBox');
                const holder = document.getElementById('e1dCatSuggest');
                if (!E1_SIB) { box.hidden = true; return; }
                const seq = ++catSuggestSeq;
                box.hidden = false;
                holder.innerHTML = '<div class="small text-muted"><i class="fas fa-spinner fa-spin"></i> Looking for suggestions…</div>';
                const baseRows = catRows.filter(function (r) { return !catSib.has(String(r.sku)); });
                const title = String((baseRows[0] || {}).ebay_title || (baseRows[0] || {}).sku || '');
                const paths = [];
                const used = {};
                // "In use": the categories the siblings already sit in (the rows being moved are not counted).
                catRows.forEach(function (r) {
                    const key = catKey(r);
                    if (key === NO_CATEGORY || !catSib.has(String(r.sku))) return;
                    used[key] = (used[key] || 0) + 1;
                });
                Object.keys(used).sort(function (a, b) { return used[b] - used[a]; }).slice(0, 10).forEach(function (p) { paths.push(p); });
                const qs = new URLSearchParams();
                qs.set('q', title);
                paths.forEach(function (p) { qs.append('paths[]', p); });
                try {
                    const res = await fetch(E1_BASE + '/category-suggestions?' + qs.toString(), { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    if (seq !== catSuggestSeq) return;
                    if (!res.ok || json.success === false) throw new Error(json.message || 'No suggestions');
                    const seen = new Set();
                    const items = [];
                    (json.siblings || []).forEach(function (s) {
                        if (seen.has(s.id)) return;
                        seen.add(s.id);
                        items.push({ id: s.id, path: s.path, tag: 'In use · ' + (used[s.from] || 0) + ' SKU' + ((used[s.from] || 0) === 1 ? '' : 's'), ebay: false });
                    });
                    (json.ebay || []).forEach(function (s) {
                        if (seen.has(s.id)) return;
                        seen.add(s.id);
                        items.push({ id: s.id, path: s.path, tag: E1_SITE + ' suggests', ebay: true });
                    });
                    if (!items.length) {
                        holder.innerHTML = '<div class="small text-muted">No suggestion' + (json.note ? ' (' + esc(json.note) + ')' : '') + '. Search below.</div>';
                        return;
                    }
                    holder.innerHTML = '';
                    const wrap = document.createElement('div');
                    wrap.className = 'e1d-catsug';
                    items.forEach(function (it) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'e1d-catrow' + (catChoice && catChoice.id === it.id ? ' on' : '');
                        btn.innerHTML = '<span class="tag' + (it.ebay ? ' ebay' : '') + '">' + esc(it.tag) + '</span>' + esc(it.path) + '<small>' + esc(it.id) + '</small>';
                        btn.addEventListener('click', function () {
                            catChoice = { id: it.id, path: it.path };
                            wrap.querySelectorAll('.e1d-catrow').forEach(function (el) { el.classList.remove('on'); });
                            btn.classList.add('on');
                            document.getElementById('e1dCatList').querySelectorAll('.e1d-catrow').forEach(function (el) { el.classList.remove('on'); });
                            syncCatState();
                        });
                        wrap.appendChild(btn);
                    });
                    holder.appendChild(wrap);
                } catch (e) {
                    if (seq !== catSuggestSeq) return;
                    holder.innerHTML = '<div class="small text-muted">Suggestions are not available (' + esc(e.message || 'error') + '). Search below.</div>';
                }
            }

            function renderCatSkus() {
                const box = document.getElementById('e1dCatSkus');
                box.innerHTML = '';
                let sibHeadDone = false;
                catRows.forEach(function (row, rowIndex) {
                    const sku = String(row.sku);
                    if (E1_SIB && catSib.has(sku) && !sibHeadDone) {
                        sibHeadDone = true;
                        const head = document.createElement('div');
                        head.className = 'e1d-sibhead';
                        head.textContent = 'Siblings (same parent / same SKU name) and the category each is in now';
                        box.appendChild(head);
                    }
                    const label = document.createElement('label');
                    label.className = 'e1d-addopt';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = catPicked.has(sku);
                    cb.addEventListener('change', function () {
                        if (cb.checked) catPicked.add(sku); else catPicked.delete(sku);
                        syncCatState();
                    });
                    const text = document.createElement('span');
                    text.innerHTML = E1_SIB
                        ? esc(sku) + (catSib.has(sku) ? ' <span class="badge bg-info text-dark">sibling</span>' : '') + ' <small class="text-muted" title="' + esc(catCurrent(row)) + '">now in: ' + esc(catCurrent(row)) + '</small>'
                        : esc(sku) + ' <small class="text-muted">' + esc(catLabel(catKey(row))) + '</small>';
                    label.appendChild(cb);
                    label.appendChild(text);
                    box.appendChild(label);
                });
                syncCatState();
            }

            function syncCatState() {
                const all = document.getElementById('e1dCatAllSkus');
                all.checked = catRows.length > 0 && catPicked.size === catRows.length;
                all.indeterminate = catPicked.size > 0 && catPicked.size < catRows.length;
                document.getElementById('e1dCatSkuHead').textContent = 'SKUs to change (' + catPicked.size + ' of ' + catRows.length + ' ticked)';
                renderCatSibSummary();
                document.getElementById('e1dCatGo').disabled = catBusy || !catChoice || catPicked.size === 0;
                const picked = document.getElementById('e1dCatPicked');
                picked.classList.toggle('on', !!catChoice);
                picked.innerHTML = catChoice
                    ? '<b>' + catPicked.size + ' SKU' + (catPicked.size === 1 ? '' : 's') + '</b> will move to <b>' + esc(catChoice.path) + '</b> <small>(ID ' + esc(catChoice.id) + ')</small>'
                    : 'No category picked yet.';
            }

            async function loadCatList() {
                const list = document.getElementById('e1dCatList');
                const count = document.getElementById('e1dCatCount');
                const q = document.getElementById('e1dCatSearch').value.trim();
                const seq = ++catSeq;
                list.innerHTML = '<div class="small text-muted p-2"><i class="fas fa-spinner fa-spin"></i> Loading the ' + E1_SITE + ' categories… The first time, they are fetched from ' + E1_SITE + ' (about a minute' + (E1_TEMU ? ' or more' : '') + ').</div>';
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/ebay-categories?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    if (seq !== catSeq) return;
                    if (json.retry) {
                        // The list is being downloaded in the background: ask again until it is there.
                        count.textContent = '';
                        list.innerHTML = '<div class="small text-muted p-2"><i class="fas fa-spinner fa-spin"></i> ' + esc(json.message || 'Downloading the categories…') + '</div>';
                        setTimeout(function () {
                            if (seq === catSeq && !document.getElementById('e1dCatModal').hidden) loadCatList();
                        }, 10000);
                        return;
                    }
                    if (!res.ok || json.success === false) throw new Error(json.message || ('Could not load the ' + E1_SITE + ' categories'));
                    count.textContent = json.total.toLocaleString() + ' ' + E1_SITE + ' categories' + (q ? ' match' : '') + (json.note ? ' · ' + json.note : '') + (json.total > json.results.length ? ' (first ' + json.results.length + ' shown, type more to narrow)' : '')
                        + (json.fetched_at ? ' · list fetched ' + json.fetched_at : '');
                    list.innerHTML = '';
                    if (!json.results.length) list.innerHTML = '<div class="small text-muted p-2">No ' + E1_SITE + ' category matches.</div>';
                    json.results.forEach(function (cat) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'e1d-catrow' + (catChoice && catChoice.id === cat.id ? ' on' : '');
                        btn.innerHTML = esc(cat.path) + '<small>' + esc(cat.id) + '</small>';
                        btn.addEventListener('click', function () {
                            catChoice = { id: cat.id, path: cat.path };
                            list.querySelectorAll('.e1d-catrow').forEach(function (el) { el.classList.remove('on'); });
                            document.querySelectorAll('#e1dCatSuggest .e1d-catrow').forEach(function (el) { el.classList.remove('on'); });
                            btn.classList.add('on');
                            syncCatState();
                        });
                        list.appendChild(btn);
                    });
                } catch (e) {
                    if (seq !== catSeq) return;
                    count.textContent = '';
                    list.innerHTML = '<div class="alert alert-danger small m-2">' + esc(e.message || ('Could not load the ' + E1_SITE + ' categories')) + '</div>';
                }
            }

            function openCatModal() {
                const scope = catScope();
                if (!scope.rows.length) {
                    rowToast('Tick the rows to change, or open a category tab first.', false);
                    return;
                }
                catRows = scope.rows.slice();
                catSib = new Set();
                if (E1_SIB) {
                    // The siblings of the rows (other tabs included) join the list, ticked, with the category each is in now.
                    findSiblings(catRows).forEach(function (r) { catSib.add(String(r.sku)); catRows.push(r); });
                }
                catPicked = new Set(catRows.map(function (r) { return String(r.sku); }));
                catChoice = null;
                catBusy = false;
                document.getElementById('e1dCatIntro').textContent = scope.selected
                    ? 'The ' + catRows.length + ' ticked row' + (catRows.length === 1 ? '' : 's') + '. Un-tick any SKU to leave it as it is. ' + (!E1_CAT_LIVE ? 'The ' + E1_CAT_WORD + ' is changed in the app only; the live ' + E1_SITE + ' ' + E1_ITEM_WORD + ' keeps its ' + E1_CAT_WORD + '.' : 'The ' + E1_CAT_WORD + ' is changed on the live {{ $ebayCfg['label'] }} listing too.')
                    : 'No row is ticked, so every SKU of the open tab (' + catRows.length + ') is listed. Un-tick any SKU to leave it as it is. ' + (!E1_CAT_LIVE ? 'The ' + E1_CAT_WORD + ' is changed in the app only; the live ' + E1_SITE + ' ' + E1_ITEM_WORD + ' keeps its ' + E1_CAT_WORD + '.' : 'The ' + E1_CAT_WORD + ' is changed on the live {{ $ebayCfg['label'] }} listing too.');
                document.getElementById('e1dCatSearch').value = '';
                document.getElementById('e1dCatHint').innerHTML = '';
                renderCatSkus();
                document.getElementById('e1dCatModal').hidden = false;
                loadCatList();
                loadCatSuggestions();
                setTimeout(function () { document.getElementById('e1dCatSearch').focus(); }, 50);
            }

            async function runCatChange() {
                if (catBusy || !catChoice || !catPicked.size) return;
                const hint = document.getElementById('e1dCatHint');
                const skus = Array.from(catPicked);
                if (!window.confirm('Move ' + skus.length + ' SKU' + (skus.length === 1 ? '' : 's') + ' to "' + catChoice.path + '"?\n\n' + (!E1_CAT_LIVE
                    ? 'This changes the ' + E1_CAT_WORD + ' in the app only (the tab and its columns). The live ' + E1_SITE + ' ' + E1_ITEM_WORD + ' keeps its ' + E1_CAT_WORD + ', and a later Pull restores the ' + E1_CAT_WORD + ' ' + E1_SITE + ' has.'
                    : 'SKUs with a live {{ $ebayCfg['label'] }} listing are changed on {{ $ebayCfg['label'] }} too (' + E1_SITE + ' checks each change first). A SKU ' + E1_SITE + ' rejects stays unchanged, in the app as well.'))) return;
                catBusy = true;
                syncCatState();
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const CHUNK = E1_AMAZON ? 2 : 6; // each live SKU is one or more marketplace calls, so keep every request short
                let saved = 0, onEbay = 0, failed = 0, fatal = '';
                const problems = [];
                const needs = []; // Amazon: SKUs refused only because the new product type requires fields they do not have yet
                for (let i = 0; i < skus.length; i += CHUNK) {
                    const part = skus.slice(i, i + CHUNK);
                    hint.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Changing ' + (!E1_CAT_LIVE ? 'in the app' : 'on {{ $ebayCfg['label'] }} and in the app') + '… ' + Math.min(i + CHUNK, skus.length) + ' / ' + skus.length;
                    try {
                        const res = await fetch('{{ $ebayCfg['base'] }}/change-category', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                            body: JSON.stringify({ skus: part, category_id: catChoice.id, category_path: catChoice.path }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        (json.results || []).forEach(function (r) {
                            if (r.ebay === 'pushed') onEbay++;
                            if (r.ebay === 'failed' && E1_AMAZON && Array.isArray(r.missing) && r.missing.length) { needs.push({ sku: r.sku, message: r.message, missing: r.missing }); return; }
                            if (r.ebay === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                        });
                        if (json.skus) saved += json.skus;
                        if (!res.ok && !(json.results || []).length) throw new Error(json.message || 'Could not change the category');
                    } catch (e) {
                        fatal = e.message || 'Failed';
                        failed += part.length;
                        problems.push('Stopped: ' + fatal);
                        break;
                    }
                }
                document.getElementById('e1dCatModal').hidden = true;
                catBusy = false;
                syncCatState();
                const title = saved + ' SKU' + (saved === 1 ? '' : 's') + ' moved to ' + catChoice.path + (!E1_CAT_LIVE ? ' (in the app)' : ' (' + onEbay + ' on {{ $ebayCfg['label'] }})')
                    + (failed ? ', ' + failed + ' failed' : '');
                if (failed) jobShow(title, skus.length, saved, failed, false, problems);
                else if (!needs.length || saved) rowToast(title + '.', true);
                await loadData(); // the tabs follow the new categories (an emptied tab goes away)
                // Amazon refused some SKUs only because the new product type requires fields they do not have: ask for them.
                if (needs.length) openReqModal(needs, { id: catChoice.id, path: catChoice.path });
            }

            // ---- Amz Data: the fields the new product type requires. Only those are asked for, then the change is sent again. ----
            function openReqModal(needs, choice) {
                let box = document.getElementById('e1dReqModal');
                if (box) box.remove();
                box = document.createElement('div');
                box.className = 'e1d-modal';
                box.id = 'e1dReqModal';
                const sameKeys = {};
                let html = '<div class="e1d-modal-box" role="dialog" aria-modal="true" style="max-width:760px;max-height:88vh;overflow:auto">'
                    + '<h5 class="mb-2"><i class="fas fa-clipboard-list text-danger"></i> Required fields for ' + esc(choice.id) + '</h5>'
                    + '<p class="small text-muted mb-2">Amazon needs these fields before it accepts ' + esc(choice.id) + ', or a value you sent differs from what Amazon\'s catalog holds (marked "Amazon catalog differs", already filled with Amazon\'s value). Fill or confirm them; the SKU is then moved on Amazon and in the app. '
                    + 'A value typed for one SKU is copied to the other SKUs that have the same field still empty (not the part number or product ID).</p>'
                    + '<div id="e1dReqBody">';
                needs.forEach(function (n, ni) {
                    html += '<div class="border rounded p-2 mb-2"><div class="fw-bold small mb-1">' + esc(n.sku) + '</div>'
                        + (n.message ? '<div class="small text-danger mb-1" style="max-height:60px;overflow:auto">' + esc(n.message) + '</div>' : '');
                    n.missing.forEach(function (f, fi) {
                        const id = 'e1dReq_' + ni + '_' + fi;
                        const personal = f.key === 'part_number' || f.key === 'externally_assigned_product_identifier';
                        // A value typed in an earlier round stays in the box (Amazon may ask for it again after a conflict).
                        const kept = choice.given && choice.given[n.sku] && choice.given[n.sku][f.key];
                        if (kept) f = Object.assign({}, f, { default: kept });
                        let control;
                        if (f.options && f.options.length) {
                            control = '<select class="form-select form-select-sm" id="' + id + '" data-sku="' + esc(n.sku) + '" data-key="' + esc(f.key) + '" data-personal="' + (personal ? '1' : '0') + '">'
                                + '<option value="">Choose…</option>' + f.options.map(function (o) { return '<option value="' + esc(o) + '"' + (String(f.default || '') === String(o) ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>';
                        } else {
                            control = '<input type="text" class="form-control form-control-sm" id="' + id + '" data-sku="' + esc(n.sku) + '" data-key="' + esc(f.key) + '" data-personal="' + (personal ? '1' : '0') + '" value="' + esc(f.default || '') + '" autocomplete="off">';
                        }
                        html += '<div class="mb-1' + (f.conflict ? ' border border-warning rounded p-1' : '') + '"><label class="form-label small mb-0" for="' + id + '">' + esc(f.title) + ' <span class="text-muted">(' + esc(f.key) + ')</span>'
                            + (f.conflict ? ' <span class="badge bg-warning text-dark">Amazon catalog differs</span>' : '') + '</label>' + control
                            + (f.hint ? '<div class="small ' + (f.conflict ? 'text-dark' : 'text-muted') + '">' + esc(f.hint) + '</div>' : '') + '</div>';
                    });
                    html += '</div>';
                });
                html += '</div><div class="small my-2" id="e1dReqMsg"></div>'
                    + '<div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-sm btn-light" id="e1dReqCancel">Cancel</button>'
                    + '<button type="button" class="btn btn-sm btn-dark" id="e1dReqGo">Save and update on Amazon</button></div></div>';
                box.innerHTML = html;
                document.body.appendChild(box);
                box.hidden = false;

                box.querySelectorAll('[data-key]').forEach(function (el) {
                    el.addEventListener('change', function () {
                        if (el.dataset.personal === '1' || !el.value) return;
                        box.querySelectorAll('[data-key="' + el.dataset.key + '"]').forEach(function (other) {
                            if (other !== el && other.dataset.personal !== '1' && !other.value) other.value = el.value;
                        });
                    });
                });
                document.getElementById('e1dReqCancel').addEventListener('click', function () { box.remove(); });
                document.getElementById('e1dReqGo').addEventListener('click', async function () {
                    const go = document.getElementById('e1dReqGo');
                    const msg = document.getElementById('e1dReqMsg');
                    const bySku = {};
                    let empty = 0;
                    box.querySelectorAll('[data-key]').forEach(function (el) {
                        const v = String(el.value || '').trim();
                        if (!v) { empty++; el.classList.add('is-invalid'); return; }
                        el.classList.remove('is-invalid');
                        (bySku[el.dataset.sku] = bySku[el.dataset.sku] || {})[el.dataset.key] = v;
                    });
                    if (empty) { msg.innerHTML = '<span class="text-danger">Fill in every field (' + empty + ' empty).</span>'; return; }
                    // Everything entered so far is sent every time: Amazon reports its requirements in rounds, and a value
                    // left out of a later round would bring the earlier complaint (for example the product ID) back.
                    choice.given = choice.given || {};
                    Object.keys(bySku).forEach(function (s) { choice.given[s] = Object.assign({}, choice.given[s] || {}, bySku[s]); });
                    go.disabled = true;
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const again = [];
                    const problems = [];
                    let done = 0;
                    const list = Object.keys(bySku);
                    for (let i = 0; i < list.length; i++) {
                        const sku = list[i];
                        msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Amazon is checking and updating ' + esc(sku) + '… ' + (i + 1) + ' / ' + list.length;
                        try {
                            const res = await fetch('{{ $ebayCfg['base'] }}/change-category', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                                body: JSON.stringify({ skus: [sku], category_id: choice.id, category_path: choice.path, fields: choice.given[sku] }),
                            });
                            const json = await res.json().catch(function () { return {}; });
                            const r = (json.results || [])[0];
                            if (r && r.ebay === 'pushed') done++;
                            else if (r && Array.isArray(r.missing) && r.missing.length) again.push({ sku: sku, message: r.message, missing: r.missing });
                            else problems.push(sku + ': ' + ((r && r.message) || json.message || 'Amazon did not accept it.'));
                        } catch (e) {
                            problems.push(sku + ': ' + (e.message || 'failed'));
                        }
                    }
                    box.remove();
                    if (problems.length) jobShow(done + ' SKU' + (done === 1 ? '' : 's') + ' moved to ' + choice.path + ', ' + problems.length + ' failed', list.length, done, problems.length, false, problems);
                    else if (done) rowToast(done + ' SKU' + (done === 1 ? '' : 's') + ' moved to ' + choice.path + ' on Amazon and in the app.', true);
                    await loadData();
                    if (again.length) openReqModal(again, choice); // Amazon asks for more fields, or refused a value
                });
            }

            // ---- Amz Data: change the product type of ONE live Amazon listing (Amazon checks first, then you confirm). ----
            let ptRow = null;
            let ptChecked = ''; // the product type Amazon accepted in the last check
            let ptBusy = false;

            function ptResult(html) { document.getElementById('e1dPtResult').innerHTML = html; }

            function ptSync() {
                const type = document.getElementById('e1dPtType').value.trim().toUpperCase();
                document.getElementById('e1dPtCheck').disabled = ptBusy || !/^[A-Z][A-Z0-9_]{1,119}$/.test(type);
                document.getElementById('e1dPtGo').disabled = ptBusy || ptChecked === '' || ptChecked !== type;
            }

            function openPtModal() {
                const selected = table && tableReady ? table.getSelectedData() : [];
                if (selected.length !== 1) {
                    rowToast('Tick exactly one row: the product type is changed on one live listing at a time.', false);
                    return;
                }
                ptRow = selected[0];
                if (!String(ptRow.item_id || '').trim()) {
                    rowToast('This SKU has no live Amazon listing (no ASIN).', false);
                    return;
                }
                ptChecked = '';
                document.getElementById('e1dPtSku').textContent = String(ptRow.sku);
                document.getElementById('e1dPtOld').textContent = String(ptRow.category || '') || 'not read yet (use Pull)';
                document.getElementById('e1dPtType').value = '';
                ptResult('');
                const types = new Set();
                rows.forEach(function (r) {
                    const t = String(r.category || '').trim().toUpperCase();
                    if (/^[A-Z][A-Z0-9_]{1,119}$/.test(t)) types.add(t);
                });
                document.getElementById('e1dPtTypes').innerHTML = Array.from(types).sort().map(function (t) { return '<option value="' + esc(t) + '"></option>'; }).join('');
                ptSync();
                document.getElementById('e1dPtModal').hidden = false;
                setTimeout(function () { document.getElementById('e1dPtType').focus(); }, 50);
            }

            function ptIssuesHtml(issues) {
                if (!issues || !issues.length) return '';
                return '<ul class="mb-0 mt-1 ps-3">' + issues.slice(0, 15).map(function (i) {
                    return '<li class="' + (i.severity === 'ERROR' ? 'text-danger' : 'text-muted') + '">' + esc(i.severity) + ': ' + esc(i.message) + '</li>';
                }).join('') + '</ul>' + (issues.length > 15 ? '<div class="text-muted">…and ' + (issues.length - 15) + ' more.</div>' : '');
            }

            async function ptRun(apply) {
                if (ptBusy || !ptRow) return;
                const type = document.getElementById('e1dPtType').value.trim().toUpperCase();
                if (apply && !window.confirm('Change the LIVE Amazon listing of ' + ptRow.sku + ' to the product type ' + type + '?\n\nPrice and stock are not touched. This is a change on Amazon, not only in this app.')) return;
                ptBusy = true;
                ptChecked = '';
                ptSync();
                ptResult('<i class="fas fa-spinner fa-spin"></i> ' + (apply ? 'Changing on Amazon…' : 'Amazon is checking…'));
                try {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const res = await fetch('{{ $ebayCfg['base'] }}/change-product-type', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify({ sku: String(ptRow.sku), product_type: type, apply: !!apply }),
                    });
                    const json = await res.json().catch(function () { return {}; });
                    const text = json.message || (res.ok ? '' : 'Could not reach Amazon.');
                    if (json.success && json.applied) {
                        ptResult('<div class="text-success fw-bold">' + esc(text) + '</div>' + ptIssuesHtml(json.issues));
                        rowToast(ptRow.sku + ': product type changed to ' + type + ' on Amazon.', true);
                        await loadData();
                    } else if (json.success) {
                        ptChecked = type;
                        ptResult('<div class="text-success fw-bold">' + esc(text) + '</div>' + ptIssuesHtml(json.issues) + '<div class="mt-1">Press "Change on Amazon" to apply it.</div>');
                    } else if (Array.isArray(json.missing) && json.missing.length) {
                        // Amazon needs values the listing does not have yet: ask for them in the same dialog as Move category.
                        document.getElementById('e1dPtModal').hidden = true;
                        openReqModal([{ sku: String(ptRow.sku), message: text, missing: json.missing }], { id: type, path: type });
                    } else {
                        ptResult('<div class="text-danger fw-bold">' + esc(text) + '</div>' + ptIssuesHtml(json.issues));
                    }
                } catch (e) {
                    ptResult('<div class="text-danger fw-bold">' + esc(e.message || 'Failed') + '</div>');
                } finally {
                    ptBusy = false;
                    ptSync();
                }
            }

            function bindPtModal() {
                const btn = document.getElementById('e1dPtBtn');
                if (!btn) return;
                btn.addEventListener('click', openPtModal);
                document.getElementById('e1dPtCancel').addEventListener('click', function () { document.getElementById('e1dPtModal').hidden = true; });
                document.getElementById('e1dPtCheck').addEventListener('click', function () { ptRun(false); });
                document.getElementById('e1dPtGo').addEventListener('click', function () { ptRun(true); });
                document.getElementById('e1dPtType').addEventListener('input', function () {
                    this.value = this.value.toUpperCase().replace(/[^A-Z0-9_]/g, '');
                    ptChecked = '';
                    ptSync();
                });
            }

            function bindCatModal() {
                document.getElementById('e1dCatBtn').addEventListener('click', openCatModal);
                document.getElementById('e1dCatCancel').addEventListener('click', function () { document.getElementById('e1dCatModal').hidden = true; });
                document.getElementById('e1dCatGo').addEventListener('click', runCatChange);
                document.getElementById('e1dCatSearch').addEventListener('input', function () {
                    clearTimeout(catTimer);
                    catTimer = setTimeout(loadCatList, 300);
                });
                document.getElementById('e1dCatSibToggle').addEventListener('change', function () {
                    const on = this.checked;
                    catRows.forEach(function (r) {
                        const sku = String(r.sku);
                        if (!catSib.has(sku)) return;
                        if (on) catPicked.add(sku); else catPicked.delete(sku);
                    });
                    renderCatSkus();
                });
                document.getElementById('e1dCatAllSkus').addEventListener('change', function () {
                    catPicked = this.checked ? new Set(catRows.map(function (r) { return String(r.sku); })) : new Set();
                    renderCatSkus();
                });
                document.getElementById('e1dCatRefresh').addEventListener('click', async function () {
                    const list = document.getElementById('e1dCatList');
                    list.innerHTML = '<div class="small text-muted p-2"><i class="fas fa-spinner fa-spin"></i> Fetching the ' + E1_SITE + ' categories again…</div>';
                    try { await fetch('{{ $ebayCfg['base'] }}/ebay-categories?refresh=1&q=__none__', { headers: { Accept: 'application/json' } }); } catch (e) {}
                    loadCatList();
                });
            }

            // ---- Amazon: New tab. Search Amazon's product types, create the tab, fetch every product Amazon holds in it. ----
            let ntChoice = null;
            let ntBusy = false;
            let ntSeq = 0;
            let ntTimer = null;

            function syncNtState() {
                document.getElementById('e1dNtGo').disabled = ntBusy || !ntChoice;
                document.getElementById('e1dNtSearch').disabled = ntBusy;
                const picked = document.getElementById('e1dNtPicked');
                picked.classList.toggle('on', !!ntChoice);
                picked.innerHTML = ntChoice
                    ? 'Tab to create: <b>' + esc(ntChoice.id) + '</b>' + (ntChoice.path && ntChoice.path !== ntChoice.id ? ' <small>' + esc(ntChoice.path) + '</small>' : '')
                    : 'No product type picked yet.';
            }

            async function loadNtList() {
                const list = document.getElementById('e1dNtList');
                const count = document.getElementById('e1dNtCount');
                const q = document.getElementById('e1dNtSearch').value.trim();
                const seq = ++ntSeq;
                list.innerHTML = '<div class="small text-muted p-2"><i class="fas fa-spinner fa-spin"></i> Searching Amazon product types…</div>';
                try {
                    const res = await fetch(E1_BASE + '/ebay-categories?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    if (seq !== ntSeq) return;
                    if (!res.ok || json.success === false) throw new Error(json.message || 'Could not search the Amazon product types');
                    const results = Array.isArray(json.results) ? json.results.slice() : [];
                    // A product type typed in full (capital letters and underscores) can be used even when the search does not list it.
                    const typed = q.toUpperCase().replace(/\s+/g, '_');
                    if (/^[A-Z][A-Z0-9_]{1,119}$/.test(typed) && !results.some(function (c) { return c.id === typed; })) {
                        results.unshift({ id: typed, path: typed + ' (as typed)' });
                    }
                    count.textContent = (json.total != null ? Number(json.total).toLocaleString() + ' product types' + (q ? ' match' : '') : '') + (json.note ? ' · ' + json.note : '');
                    list.innerHTML = '';
                    if (!results.length) list.innerHTML = '<div class="small text-muted p-2">No Amazon product type matches.</div>';
                    results.forEach(function (cat) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        const has = extraTabs.indexOf(cat.id) !== -1 || rows.some(function (r) { return catKey(r) === cat.id; });
                        btn.className = 'e1d-catrow' + (ntChoice && ntChoice.id === cat.id ? ' on' : '');
                        btn.innerHTML = esc(cat.path) + '<small>' + esc(cat.id) + (has ? ' · tab exists, will be refreshed' : '') + '</small>';
                        btn.addEventListener('click', function () {
                            if (ntBusy) return;
                            ntChoice = { id: cat.id, path: cat.path };
                            list.querySelectorAll('.e1d-catrow').forEach(function (el) { el.classList.remove('on'); });
                            btn.classList.add('on');
                            syncNtState();
                        });
                        list.appendChild(btn);
                    });
                } catch (e) {
                    if (seq !== ntSeq) return;
                    count.textContent = '';
                    list.innerHTML = '<div class="alert alert-danger small m-2">' + esc(e.message || 'Could not search the Amazon product types') + '</div>';
                }
            }

            function openNtModal() {
                ntChoice = null;
                ntBusy = false;
                document.getElementById('e1dNtSearch').value = '';
                document.getElementById('e1dNtStatus').innerHTML = '';
                syncNtState();
                document.getElementById('e1dNtModal').hidden = false;
                loadNtList();
                setTimeout(function () { document.getElementById('e1dNtSearch').focus(); }, 50);
            }

            async function runNtCreate() {
                if (ntBusy || !ntChoice) return;
                const type = ntChoice.id;
                const status = document.getElementById('e1dNtStatus');
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                ntBusy = true;
                syncNtState();
                let token = '', steps = 0, scanned = 0, inApp = 0, moved = 0, notInApp = 0, columns = 0, source = '';
                try {
                    status.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin"></i> Loading the fields of ' + esc(type) + ' from Amazon…</span>';
                    do {
                        const res = await fetch(E1_BASE + '/create-tab', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                            body: JSON.stringify({ product_type: type, token: token }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        if (steps === 0) columns = json.columns || 0;
                        source = json.source || source;
                        scanned += json.scanned || 0;
                        inApp += json.in_app || 0;
                        moved += json.moved || 0;
                        notInApp += json.not_in_app || 0;
                        token = json.next || '';
                        steps++;
                        status.innerHTML = '<span class="text-muted"><i class="fas fa-spinner fa-spin"></i> Reading the Amazon listings… ' + scanned.toLocaleString() + ' read, <b>' + inApp.toLocaleString() + '</b> in ' + esc(type) + ' so far.</span>';
                    } while (token !== '' && steps < 500);
                } catch (e) {
                    ntBusy = false;
                    syncNtState();
                    status.innerHTML = '<div class="alert alert-danger small mb-0">' + esc(e.message || 'Failed') + '</div>';
                    await loadData();
                    return;
                }
                ntBusy = false;
                document.getElementById('e1dNtModal').hidden = true;
                await loadData();
                activeTab = type;
                renderTabs();
                syncSpecColumns();
                applyFilters();
                updateDelButton();
                updatePushButton();
                updateMissingBadges();
                const fromReport = source.indexOf('listings report') === 0;
                rowToast('Tab ' + type + ' created: ' + columns + ' fields, ' + inApp.toLocaleString() + ' product' + (inApp === 1 ? '' : 's') + ' fetched from Amazon (' + moved.toLocaleString() + ' new in this tab)'
                    + (notInApp ? ', ' + notInApp.toLocaleString() + ' Amazon SKU' + (notInApp === 1 ? '' : 's') + ' not in this app' : '')
                    + (fromReport ? '. ' + source : '') + '.', inApp > 0);
                // The values of the fields come from the live listings: Pull asks before it reads them.
                if (inApp > 0) setTimeout(function () { runPull(); }, 400);
            }

            async function removeHandTab(type) {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                try {
                    await fetch(E1_BASE + '/remove-tab', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify({ product_type: type }),
                    });
                } catch (e) {}
                extraTabs = extraTabs.filter(function (t) { return t !== type; });
                renderTabs();
            }

            function bindNtModal() {
                const btn = document.getElementById('e1dNewTabBtn');
                if (!btn) return;
                btn.addEventListener('click', openNtModal);
                document.getElementById('e1dNtCancel').addEventListener('click', function () { if (!ntBusy) document.getElementById('e1dNtModal').hidden = true; });
                document.getElementById('e1dNtGo').addEventListener('click', runNtCreate);
                document.getElementById('e1dNtSearch').addEventListener('input', function () {
                    clearTimeout(ntTimer);
                    ntTimer = setTimeout(loadNtList, 300);
                });
            }

            // ---- Badge: missing item specifics over every category, with a history dot (one saved figure per day). ----
            let specMissing = { missing: 0, cells: 0, categories: [] };
            let missPosted = null;
            let missTimerSave = null;

            function scheduleMissingSnapshot() {
                clearTimeout(missTimerSave);
                missTimerSave = setTimeout(function () {
                    if (!rows.length || missPosted === specMissing.missing) return;
                    const sent = specMissing.missing;
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    fetch('{{ $ebayCfg['base'] }}/missing-history', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify({
                            missing: specMissing.missing,
                            cells: specMissing.cells,
                            categories: specMissing.categories.map(function (c) { return { name: c.name, missing: c.missing, cells: c.cells, columns: c.columns }; }),
                        }),
                    }).then(function (res) { if (res.ok) missPosted = sent; }).catch(function () {});
                }, 4000);
            }

            function missingBadgeHtml() {
                if (!rows.length) return '';
                return '<span class="e1d-badge specmiss" title="Item specific cells with no data, all categories added up (' + specMissing.cells.toLocaleString() + ' cells in '
                    + specMissing.categories.length + ' categories)">Missing specifics ' + specMissing.missing.toLocaleString()
                    + ' <span class="e1d-hist-dot" role="button" tabindex="0" title="History of this count, day by day"></span></span>';
            }

            // Every column of every category: values present out of all rows of the category (green), missing (red).
            function allColumnsHtml() {
                const cats = specMissing.categories.filter(function (c) { return (c.every || []).length > 0; });
                if (!cats.length) return '';
                const head = '<div class="small fw-semibold mt-2 mb-1">All columns of each ' + esc(E1_CAT_WORD) + ' (present / total, missing in red)</div>';

                return head + cats.map(function (c) {
                    const total = c.every.length ? c.every[0].total : 0;
                    const present = c.cells - c.missing;
                    const body = c.every.map(function (col) {
                        return '<tr><td>' + esc(col.name) + '</td>'
                            + '<td class="' + (col.missing ? 'miss' : 'have') + '" title="' + col.present + ' of ' + col.total + ' rows have a value">' + col.present.toLocaleString() + '/' + col.total.toLocaleString() + '</td>'
                            + '<td class="miss">' + (col.missing ? col.missing.toLocaleString() : '') + '</td></tr>';
                    }).join('');
                    return '<details class="e1d-allcols"><summary><span>' + esc(catLabel(c.name)) + ' <small class="text-muted">' + c.every.length + ' columns, ' + total.toLocaleString() + ' rows</small></span>'
                        + '<span><span class="' + (c.missing ? 'miss' : 'have') + '">' + present.toLocaleString() + '/' + c.cells.toLocaleString() + '</span> &nbsp; <span class="miss">' + c.missing.toLocaleString() + ' missing</span></span></summary>'
                        + '<table><thead><tr><th>Column</th><th class="text-end">Present / total</th><th class="text-end">Missing</th></tr></thead><tbody>' + body + '</tbody></table></details>';
                }).join('');
            }

            async function openMissingHistory() {
                const modal = document.getElementById('e1dMissModal');
                const body = document.getElementById('e1dMissBody');
                modal.hidden = false;
                body.innerHTML = '<div class="small text-muted p-2">Loading…</div>';
                let days = [];
                let note = '';
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/missing-history', { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    days = Array.isArray(json.days) ? json.days : [];
                    note = json.message || '';
                } catch (e) {
                    body.innerHTML = '<div class="alert alert-danger small">Could not load the history.</div>';
                    return;
                }
                const liveCols = specMissing.categories.filter(function (c) { return c.missing > 0; }).slice(0, 12).map(function (c) {
                    const cols = (c.columns || []).slice(0, 8).map(function (col) {
                        return esc(col.name) + ' ' + Number(col.missing).toLocaleString();
                    }).join(', ');
                    return '<div class="e1d-misscat"><span>' + esc(catLabel(c.name)) + (cols ? ' (' + cols + ')' : '') + '</span><b>' + Number(c.missing).toLocaleString() + '</b></div>';
                }).join('');
                const live = '<div class="e1d-misslive"><b>Now:</b> ' + specMissing.missing.toLocaleString() + ' of ' + specMissing.cells.toLocaleString()
                    + ' item specific cells have no data, over ' + specMissing.categories.length + ' categories.</div>'
                    + (liveCols ? '<div class="e1d-misslive">' + liveCols + '</div>' : '')
                    + allColumnsHtml();
                if (!days.length) {
                    body.innerHTML = live + '<div class="small text-muted p-2">' + esc(note || 'No history yet. Today\u2019s figure is saved a few seconds after the page loads, and a new row is added every day the page is opened.') + '</div>';
                    return;
                }
                let html = live + '<table class="table table-sm e1d-misstable"><thead><tr><th>Date</th><th class="text-end">Missing</th><th class="text-end">Change</th><th></th></tr></thead><tbody>';
                days.forEach(function (day, i) {
                    const prev = days[i + 1];
                    let change = '<span class="text-muted">—</span>';
                    if (prev) {
                        const diff = day.missing - prev.missing;
                        change = diff === 0 ? '<span class="text-muted">0</span>'
                            : diff < 0 ? '<span style="color:#16a34a;font-weight:700;">▼ ' + Math.abs(diff).toLocaleString() + '</span>'
                            : '<span style="color:#dc2626;font-weight:700;">▲ ' + diff.toLocaleString() + '</span>';
                    }
                    const cats = (day.categories || []).filter(function (c) { return c.missing > 0; }).slice(0, 40)
                        .map(function (c) { return '<div class="e1d-misscat"><span>' + esc(catLabel(c.name)) + '</span><b>' + Number(c.missing).toLocaleString() + '</b></div>'; }).join('');
                    html += '<tr><td>' + esc(day.date) + '</td><td class="text-end" style="color:#dc2626;font-weight:700;">' + Number(day.missing).toLocaleString()
                        + '</td><td class="text-end">' + change + '</td><td class="text-end">'
                        + (cats ? '<details><summary>Categories</summary>' + cats + '</details>' : '') + '</td></tr>';
                });
                html += '</tbody></table>';
                body.innerHTML = html;
            }

            function renderBadges() {
                let req = 0, nrl = 0, listed = 0, missing = 0, shown = 0;
                const selected = table && tableReady ? table.getSelectedRows().length : 0;
                rows.forEach(function (row) {
                    if (!passesTab(row) || !passesControls(row)) return;
                    shown++;
                    if (!inStock(row)) return;
                    if (row.nr_req === 'NR') { nrl++; return; }
                    req++;
                    if (row.listed === 'Created') return;
                    if (row.listed === 'Listed') listed++; else missing++;
                });
                document.getElementById('e1dBadges').innerHTML =
                    '<span class="e1d-badge req" title="In stock, required">REQ ' + req + '</span>' +
                    '<span class="e1d-badge nrl" title="In stock, not required">NRL ' + nrl + '</span>' +
                    '<span class="e1d-badge listed">Listed ' + listed + '</span>' +
                    '<span class="e1d-badge missing">Missing L ' + missing + '</span>' +
                    '<span class="e1d-badge rows">Rows ' + shown + '</span>' +
                    missingBadgeHtml() +
                    (selected ? '<span class="e1d-badge listed" title="Rows ticked in the first column">Selected ' + selected + '</span>' : '');
            }

            function applyFilters() {
                if (table && tableReady) {
                    table.setFilter(function (row) { return passesTab(row) && passesControls(row); });
                }
                renderBadges();
            }

            // The place the user is working in: page, vertical and horizontal scroll. A save that refreshes the table
            // puts the view back (refreshAll(true)), instead of jumping to the first page and the top left.
            function viewState() {
                if (!table || !tableReady) return null;
                const holder = table.element.querySelector('.tabulator-tableholder');
                let page = false;
                try { page = table.getPage(); } catch (e) {}
                return { top: holder ? holder.scrollTop : 0, left: holder ? holder.scrollLeft : 0, page: page };
            }

            function restoreView(state) {
                if (!state || !table || !tableReady) return;
                const apply = function () {
                    const holder = table.element.querySelector('.tabulator-tableholder');
                    if (holder) {
                        holder.scrollTop = state.top;
                        holder.scrollLeft = state.left;
                    }
                    csPaint();
                };
                cellHold = Date.now() + 800;
                let go = Promise.resolve();
                try {
                    if (state.page && table.getPage() !== state.page) go = Promise.resolve(table.setPage(state.page)).catch(function () {});
                } catch (e) {}
                go.then(function () {
                    apply();
                    requestAnimationFrame(apply);
                    setTimeout(apply, 120);
                });
            }

            function refreshAll(keepView) {
                const view = keepView === true ? viewState() : null;
                renderTabs();
                syncSpecColumns();
                applyFilters();
                updateDelButton();
                updatePushButton();
                updateMissingBadges();
                if (view) restoreView(view);
            }

            // Red count on every header: how many rows of the open tab have no data in that column, missing listings included.
            // Views, click and reason columns are traffic data, not missing item specifics, so they stay out of the count.
            const E1_NO_MISS = new Set(['_edit', '_copy', 'nr_req', 'listed', 'views', 'l7_views', 'l1_views', 'organic_clicks', 'inactive_reason', 'browse_category']);

            function isMissingValue(value) {
                if (value === null || value === undefined) return true;
                if (Array.isArray(value)) return value.length === 0;
                const text = String(value).trim();
                return text === '' || text === '—';
            }

            function updateMissingBadges() {
                if (!table || !tableReady) return;
                // Every row of the open tab counts, listed or not: search, listing-state, REQ/NRL and stock filters
                // do not hide the rows of missing listings from the count.
                const data = rows.filter(passesTab).filter(countsTowardMissing);
                table.getColumns().forEach(function (col) {
                    const field = col.getField();
                    const el = col.getElement();
                    if (!el) return;
                    let badge = el.querySelector(':scope > .e1d-miss');
                    let have = el.querySelector(':scope > .e1d-have');
                    if (!field || E1_NO_MISS.has(field)) {
                        if (badge) badge.remove();
                        if (have) have.remove();
                        return;
                    }
                    let missing = 0;
                    for (let i = 0; i < data.length; i++) {
                        if (isMissingValue(data[i][field])) missing++;
                    }
                    // Amz Data: how many rows of the tab have a value in this column, out of all rows of the tab.
                    if (E1_AMAZON) {
                        if (!have) {
                            have = document.createElement('span');
                            have.className = 'e1d-have';
                            el.appendChild(have);
                        }
                        have.textContent = (data.length - missing) + '/' + data.length;
                        have.classList.toggle('e1d-have-short', missing > 0);
                        have.title = (data.length - missing) + ' of ' + data.length + ' rows of this tab have a value in this column';
                    }
                    if (!missing) {
                        if (badge) badge.remove();
                        return;
                    }
                    if (!badge) {
                        badge = document.createElement('span');
                        badge.className = 'e1d-miss';
                        el.appendChild(badge);
                    }
                    badge.textContent = missing > 999 ? '999+' : String(missing);
                    badge.title = missing + ' of ' + data.length + ' rows of this tab have no data in this column (missing listings included)';
                });
            }

            // ---- Delete Column: removes one item specific from every SKU of the open tab, here and on {{ $ebayCfg['label'] }}. ----
            // ---- Add Column: pick a Technical Specifications column, or type a new name, for the open tab. ----
            let columnOptions = null;

            function normName(value) {
                return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
            }

            async function loadColumnOptions() {
                if (columnOptions) return;
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/column-options', { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    columnOptions = res.ok && Array.isArray(json.columns) ? json.columns : [];
                } catch (e) {
                    columnOptions = [];
                }
                renderAddList();
                renderSrcList();
            }

            // Columns picked so far, in the order they were picked: normalised key => name.
            let addPicked = new Map();

            function cleanName(value) {
                return String(value || '').replace(/\s+/g, ' ').trim();
            }

            function addState() {
                const typed = cleanName(document.getElementById('e1dAddInput').value);
                const key = normName(typed);
                const inTab = new Set(specNamesForTab().map(normName));
                const known = (columnOptions || []).find(function (name) { return normName(name) === key; }) || '';
                return { typed: typed, key: key, inTab: key !== '' && inTab.has(key), known: known, tabKeys: inTab };
            }

            function togglePicked(name) {
                const key = normName(name);
                if (key === '') return;
                if (addPicked.has(key)) addPicked.delete(key); else addPicked.set(key, name);
                renderAddList();
            }

            function renderAddList() {
                const list = document.getElementById('e1dAddList');
                const chips = document.getElementById('e1dAddChips');
                const hint = document.getElementById('e1dAddHint');
                const go = document.getElementById('e1dAddGo');
                const s = addState();
                list.innerHTML = '';
                chips.innerHTML = '';
                addPicked.forEach(function (name, key) {
                    const chip = document.createElement('span');
                    chip.className = 'e1d-chip';
                    chip.appendChild(document.createTextNode(name + ' '));
                    const x = document.createElement('button');
                    x.type = 'button';
                    x.title = 'Remove';
                    x.innerHTML = '&times;';
                    x.addEventListener('click', function () { addPicked.delete(key); renderAddList(); });
                    chip.appendChild(x);
                    chips.appendChild(chip);
                });
                go.textContent = addPicked.size > 1 ? 'Add ' + addPicked.size + ' columns' : 'Add column';
                go.disabled = addPicked.size === 0 || columnOptions === null;
                if (columnOptions === null) {
                    hint.textContent = 'Loading columns…';
                    return;
                }
                columnOptions.filter(function (name) {
                    const k = normName(name);
                    return !s.tabKeys.has(k) && (s.key === '' || k.indexOf(s.key) !== -1);
                }).slice(0, 100).forEach(function (name) {
                    const row = document.createElement('label');
                    row.className = 'e1d-addopt';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = addPicked.has(normName(name));
                    cb.addEventListener('change', function () { togglePicked(name); });
                    row.appendChild(cb);
                    row.appendChild(document.createTextNode(' ' + name));
                    list.appendChild(row);
                });
                if (s.key !== '' && !s.known && !s.inTab) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'new';
                    b.textContent = '+ Create new column “' + s.typed + '”';
                    b.addEventListener('click', function () {
                        addPicked.set(s.key, s.typed);
                        document.getElementById('e1dAddInput').value = '';
                        renderAddList();
                        document.getElementById('e1dAddInput').focus();
                    });
                    list.appendChild(b);
                }
                if (s.inTab) hint.textContent = 'This column is already in this tab.';
                else if (addPicked.size) hint.textContent = addPicked.size + ' selected. Tick more, or press Add.';
                else hint.textContent = 'Tick one or more columns, or type a name that is not there to create it.';
            }

            function openAddModal() {
                if (activeTab === ALL) return;
                document.getElementById('e1dAddIntro').textContent = 'Category: ' + catLabel(activeTab);
                const input = document.getElementById('e1dAddInput');
                input.value = '';
                addPicked = new Map();
                document.getElementById('e1dAddModal').hidden = false;
                renderAddList();
                input.focus();
                loadColumnOptions();
            }

            function closeAddModal() {
                document.getElementById('e1dAddModal').hidden = true;
            }

            // Enter: put the typed name on the list of picked columns; Enter on an empty box adds them all.
            function addTypedOrSubmit() {
                const s = addState();
                if (s.key === '' || s.inTab) {
                    if (s.key === '' && addPicked.size) runAddColumn();
                    return;
                }
                addPicked.set(s.key, s.known || s.typed);
                document.getElementById('e1dAddInput').value = '';
                renderAddList();
            }

            async function runAddColumn() {
                if (!addPicked.size || activeTab === ALL) return;
                const names = Array.from(addPicked.values());
                const go = document.getElementById('e1dAddGo');
                go.disabled = true;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const skus = rows.filter(passesTab).map(function (row) { return row.sku; });
                document.getElementById('e1dAddHint').textContent = 'Adding…';
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/add-column', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ names: names, category: activeTab === NO_CATEGORY ? '' : activeTab, skus: skus }),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                    columnOptions = null;
                    closeAddModal();
                    const added = json.names || names;
                    document.getElementById('e1dPullStatus').textContent = (added.length === 1
                        ? 'Column "' + added[0] + '" added.'
                        : added.length + ' columns added.') + (json.message ? ' ' + json.message : '');
                    await loadData();
                } catch (e) {
                    document.getElementById('e1dAddHint').innerHTML = '<span class="text-danger">' + esc(e.message || 'Failed') + '</span>';
                    go.disabled = false;
                }
            }

            // ---- REQ / NRL: saved to the same data as the Listing eBay page, then the counts are refreshed. ----
            async function saveNrReq(cell) {
                const row = cell.getRow().getData();
                const value = cell.getValue() === 'NR' ? 'NR' : 'REQ';
                const status = document.getElementById('e1dPullStatus');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/nr-req', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ sku: row.sku, nr_req: value }),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                    row.nr_req = json.nr_req;
                    status.textContent = row.sku + ' set to ' + (json.nr_req === 'NR' ? 'NRL' : 'REQ') + '.';
                    refreshAll(true);
                } catch (e) {
                    cell.restoreOldValue();
                    status.textContent = 'Could not save ' + row.sku + ': ' + (e.message || 'failed');
                }
            }

            // ---- Push: ticked rows if any, otherwise every SKU of the open tab, in one go. ----
            function pushScope() {
                const selected = table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = selected.length ? selected : rows.filter(passesTab);
                const targets = base.filter(function (row) {
                    if (!E1_ID_RE.test(String(row.item_id || '').trim())) return false;
                    if (row.title_pending && String(row.ebay_title || '').trim() !== '') return true;
                    if (row.price_pending && Number(row.ebay_price) > 0) return true;
                    // Same rule on every marketplace page: every filled column of the row goes out.
                    const spec = row.specifics && !Array.isArray(row.specifics) ? row.specifics : {};
                    return Object.keys(spec).some(function (name) { return String(spec[name] || '').trim() !== ''; });
                });
                return { selected: selected.length > 0, targets: targets };
            }

            // ---- Push UPC: the UPC of the ticked rows, else of the open tab, goes to the live listings (UPC only). ----
            // Every SKU with a real UPC is sent whether or not anything was edited here; the server compares the code
            // with the live listing and changes it only when it differs.
            function upcScope() {
                const selected = table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = selected.length ? selected : rows.filter(passesTab);
                const targets = base.filter(function (row) {
                    return E1_ID_RE.test(String(row.item_id || '').trim()) && /^\d{8,14}$/.test(String(row.upc_value || '').trim());
                });
                return { selected: selected.length > 0, targets: targets };
            }

            function updateUpcButton() {
                const btn = document.getElementById('e1dPushUpc');
                if (!btn || btn.dataset.busy === '1') return;
                const scope = upcScope();
                btn.disabled = scope.targets.length === 0;
                document.getElementById('e1dPushUpcLabel').textContent = String(scope.targets.length);
                btn.title = 'Push UPC to {{ $ebayCfg['label'] }} (' + scope.targets.length + (scope.selected ? ' ticked' : '') + '): '
                    + (scope.selected ? 'send the UPC of the ticked rows' : (activeTab === ALL ? 'send the UPC of every listed SKU of all categories' : 'send the UPC of the whole open category'))
                    + ' to the live {{ $ebayCfg['label'] }} listings';
            }

            let upcRunning = false;
            async function pushUpcToEbay() {
                if (upcRunning) return;
                const scope = upcScope();
                const todo = scope.targets;
                if (!todo.length) { rowToast('No listed SKU with a UPC here.', false); return; }
                const where = scope.selected
                    ? todo.length + ' ticked SKU' + (todo.length === 1 ? '' : 's')
                    : 'all ' + todo.length + ' SKUs of ' + (activeTab === ALL ? 'every category' : '"' + catLabel(activeTab) + '"');
                if (!window.confirm('Push the UPC of ' + where + ' to the live {{ $ebayCfg['label'] }} listings?\n\nOnly the UPC is sent. A UPC that is already on the listing is left alone. It takes a second or two per SKU; you can keep working.')) return;
                const btn = document.getElementById('e1dPushUpc');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                upcRunning = true;
                btn.dataset.busy = '1';
                btn.disabled = true;
                let pushed = 0, unchanged = 0, failed = 0, skipped = 0, doneCount = 0;
                const problems = [];
                const size = 5;
                for (let i = 0; i < todo.length; i += size) {
                    const chunk = todo.slice(i, i + size).map(function (row) {
                        return { sku: row.sku, item_id: String(row.item_id || '').trim(), specifics: { UPC: String(row.upc_value).trim() } };
                    });
                    jobShow('Pushing UPC to {{ $ebayCfg['label'] }}…', todo.length, pushed + unchanged, failed, true, problems);
                    try {
                        const res = await fetch('{{ $ebayCfg['base'] }}/push', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ items: chunk, specifics: true }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                            else if (r.status === 'pushed') pushed++;
                            else if (r.status === 'unchanged') unchanged++;
                            else { skipped++; problems.push(r.sku + ': ' + r.message); }
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                upcRunning = false;
                btn.dataset.busy = '0';
                const summary = 'UPC: pushed ' + pushed + ', already on eBay ' + unchanged + (skipped ? ', skipped ' + skipped : '') + (failed ? ', failed ' + failed : '') + '.';
                jobShow(summary, todo.length, pushed + unchanged, failed + skipped, false, problems);
                document.getElementById('e1dPullStatus').textContent = summary;
                rowToast(summary, !failed);
                await loadData();
            }

            // ---- Push Dim/Wt: the item weight and size of Dim/Wt Master go to the live listings (E1_DW_NOTE says which fields). ----
            // Ticked rows: every ticked listed SKU that has figures. Nothing ticked: the SKUs of the open tab not sent yet, or changed since.
            function dwScope() {
                const selected = table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = selected.length ? selected : rows.filter(passesTab);
                const targets = base.filter(function (row) {
                    if ((!E1_DW_NOID && !E1_ID_RE.test(String(row.item_id || '').trim())) || !row.dw_state) return false;
                    return selected.length ? true : row.dw_state !== 'synced';
                });
                return { selected: selected.length > 0, targets: targets };
            }

            function updateDwButton() {
                const btn = document.getElementById('e1dPushDw');
                if (!btn || btn.dataset.busy === '1') return;
                const scope = dwScope();
                btn.disabled = scope.targets.length === 0;
                document.getElementById('e1dPushDwLabel').textContent = String(scope.targets.length);
                btn.title = 'Push Dim/Wt (' + scope.targets.length + (scope.selected ? ' ticked' : '') + '): send the item weight and size from Dim/Wt Master to the live ' + E1_LABEL + ' listings (' + E1_DW_NOTE + ')'
                    + (scope.selected ? '' : ' (only SKUs not sent yet or changed since)');
            }

            // Export Dim/Wt CSV: the Dim/Wt Master figures as a file (for marketplaces whose API takes none, e.g. Reverb).
            function exportDimWtCsv() {
                const selected = table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = (selected.length ? selected : rows.filter(passesTab)).filter(function (row) {
                    return row.dw_wt != null || row.dw_l != null || row.dw_w != null || row.dw_h != null;
                });
                if (!base.length) { rowToast('No SKU with a weight or size in Dim/Wt Master here.', false); return; }
                const cell = function (v) {
                    const s = v == null ? '' : String(v);
                    return /[",\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
                };
                const num = function (v, mul, d) { return v == null ? '' : String(Math.round(Number(v) * mul * Math.pow(10, d)) / Math.pow(10, d)); };
                const lines = [['SKU', 'Parent', 'Listing ID', 'Title', 'Weight (lb)', 'Weight (oz)', 'Weight (kg)', 'Length (in)', 'Width (in)', 'Height (in)', 'Length (cm)', 'Width (cm)', 'Height (cm)', 'Dim/Wt sync']];
                base.forEach(function (row) {
                    lines.push([
                        row.sku, row.parent || '', row.item_id || '', row.ebay_title || '',
                        num(row.dw_wt, 1, 3), num(row.dw_wt, 16, 2), num(row.dw_wt, 0.45359237, 3),
                        num(row.dw_l, 1, 2), num(row.dw_w, 1, 2), num(row.dw_h, 1, 2),
                        num(row.dw_l, 2.54, 1), num(row.dw_w, 2.54, 1), num(row.dw_h, 2.54, 1),
                        row.dw_state === 'synced' ? 'Synced' : row.dw_state === 'changed' ? 'Changed' : 'Not sent',
                    ].map(cell).join(','));
                });
                const text = lines.map(function (l) { return Array.isArray(l) ? l.map(cell).join(',') : l; }).join('\r\n');
                const blob = new Blob(['\uFEFF' + text], { type: 'text/csv;charset=utf-8' });
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = '{{ $ebayCfg['key'] }}_dim_wt.csv';
                document.body.appendChild(a);
                a.click();
                setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
                rowToast('Dim/Wt CSV: ' + base.length + ' SKU' + (base.length === 1 ? '' : 's') + '.', true);
            }

            let dwRunning = false;
            async function pushDimWtToMarketplace() {
                if (dwRunning) return;
                const scope = dwScope();
                const todo = scope.targets;
                if (!todo.length) { rowToast('No listed SKU with a weight or size in Dim/Wt Master waits here.', false); return; }
                const where = scope.selected
                    ? todo.length + ' ticked SKU' + (todo.length === 1 ? '' : 's')
                    : todo.length + ' SKU' + (todo.length === 1 ? '' : 's') + ' of ' + (activeTab === ALL ? 'every category' : '"' + catLabel(activeTab) + '"') + ' not sent yet or changed';
                if (!window.confirm('Push the item weight (lb) and size (in) of ' + where + ' from Dim/Wt Master to the live ' + E1_LABEL + ' listings?\n\nChanged on ' + E1_SITE + ': ' + E1_DW_NOTE + '. The answer is shown per SKU.')) return;
                const btn = document.getElementById('e1dPushDw');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                dwRunning = true;
                btn.dataset.busy = '1';
                btn.disabled = true;
                let pushed = 0, failed = 0, skipped = 0;
                const problems = [];
                const size = 3;
                for (let i = 0; i < todo.length; i += size) {
                    const chunk = todo.slice(i, i + size).map(function (row) { return String(row.sku); });
                    jobShow('Pushing Dim/Wt to ' + E1_LABEL + '…', todo.length, pushed, failed, true, problems);
                    try {
                        const res = await fetch(E1_BASE + '/push-dimwt', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ skus: chunk }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'pushed') { pushed++; if (/^Partly/.test(String(r.message || ''))) problems.push(r.sku + ': ' + r.message); }
                            else if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                            else { skipped++; problems.push(r.sku + ': ' + r.message); }
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                dwRunning = false;
                btn.dataset.busy = '0';
                const summary = 'Dim/Wt: pushed ' + pushed + (skipped ? ', skipped ' + skipped : '') + (failed ? ', failed ' + failed : '') + '.';
                jobShow(summary, todo.length, pushed, failed + skipped, false, problems);
                document.getElementById('e1dPullStatus').textContent = summary;
                rowToast(summary, !failed);
                await loadData();
            }

            function updatePushButton() {
                updateUpcButton();
                updateDwButton();
                const btn = document.getElementById('e1dPush');
                if (!btn || btn.dataset.busy === '1') return;
                const scope = pushScope();
                btn.disabled = scope.targets.length === 0;
                document.getElementById('e1dPushLabel').textContent = String(scope.targets.length);
                btn.setAttribute('aria-label', 'Push to {{ $ebayCfg['label'] }}');
                btn.title = 'Push to {{ $ebayCfg['label'] }} (' + scope.targets.length + (scope.selected ? ' ticked' : '') + '): '
                    + (scope.selected
                        ? 'push the ticked rows to the live {{ $ebayCfg['label'] }} listings'
                        : (activeTab === ALL ? 'push every listed SKU of all categories' : 'push the whole open category to the live {{ $ebayCfg['label'] }} listings'));
            }

            async function pushToEbay() {
                const btn = document.getElementById('e1dPush');
                const status = document.getElementById('e1dPullStatus');
                const scope = pushScope();
                const todo = scope.targets;
                if (!todo.length) return;
                const where = scope.selected
                    ? todo.length + ' selected SKU' + (todo.length === 1 ? '' : 's')
                    : 'all ' + todo.length + ' SKUs of ' + (activeTab === ALL ? 'every category' : '"' + catLabel(activeTab) + '"');
                const confirmText = E1_AMAZON
                    ? 'Push ' + where + ' to the live Amazon listings?\n\nEvery filled column (item specific) of these rows is created / updated on Amazon, together with an edited Amazon title. Amazon may reject a value that is not in its own list; the answer is shown per SKU and field, and the good fields are still saved. Blank values are not sent. The price is not sent from this page.'
                    : E1_TEMU
                    ? 'Push ' + where + ' to the live ' + E1_LABEL + ' products?\n\nEvery filled column (item specific) of these rows is created / updated on ' + E1_SITE + ', together with an edited product name and an edited price. ' + E1_SITE + ' may reject a value that is not in its own list; the answer is shown per SKU and field, and the good fields are still saved. Blank values are not sent.'
                    : 'Push the item specifics of ' + where + ' to the live {{ $ebayCfg['label'] }} listings?\nAn edited eBay title and an edited price are sent too (a pushed price can be replaced later by the saved S PRC sync). Blank values are not sent and values already on eBay are left alone.';
                if (!window.confirm(confirmText)) return;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                btn.dataset.busy = '1';
                btn.disabled = true;
                let pushed = 0, unchanged = 0, skipped = 0, failed = 0;
                const problems = [];
                const size = 5;
                for (let i = 0; i < todo.length; i += size) {
                    const chunk = todo.slice(i, i + size).map(function (row) {
                        const specifics = {};
                        // Every filled column of the row is sent (blank values are skipped by the server).
                        const sendNames = Object.keys(row.specifics || {});
                        sendNames.forEach(function (name) {
                            const v = String((row.specifics || {})[name] || '').trim();
                            if (v !== '') specifics[name] = v;
                        });
                        const item = { sku: row.sku, item_id: String(row.item_id || '').trim(), specifics: specifics };
                        if (row.title_pending) item.title = String(row.ebay_title || '').trim();
                        if (row.price_pending && Number(row.ebay_price) > 0) item.price = Number(row.ebay_price);
                        return item;
                    });
                    status.textContent = 'Pushing ' + Math.min(i + size, todo.length) + ' / ' + todo.length + '…';
                    try {
                        const res = await fetch('{{ $ebayCfg['base'] }}/push', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ items: chunk, specifics: scope.selected }),
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                            else if (r.status === 'pushed') pushed++;
                            else if (r.status === 'unchanged') unchanged++;
                            else skipped++;
                            // Fields eBay refused (the rest of the row was still created / updated on eBay).
                            (r.rejected || []).forEach(function (m) { problems.push(r.sku + ' – eBay refused: ' + m); });
                            // Amazon / Temu / TikTok report the fields they did not take inside the message.
                            if (r.status === 'pushed' && /not sent|not amazon|rejected|not one of the values|is not an attribute/i.test(String(r.message || ''))) {
                                problems.push(r.sku + ': ' + r.message);
                            }
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                btn.dataset.busy = '0';
                status.textContent = 'Pushed ' + pushed + ', unchanged ' + unchanged + (skipped ? ', skipped ' + skipped : '') + (failed ? ', failed ' + failed : '') + '.';
                if (problems.length) window.alert(problems.slice(0, 15).join('\n') + (problems.length > 15 ? '\n…' : ''));
                await loadData();
            }

            // ---- Pull (Temu): reads the category and the item specifics of the ticked rows, else of the open tab, from the live Temu products. ----
            let pullRunning = false;
            // onlyUncategorised (Amazon, Fetch categories): every listed SKU of the page that has no product type yet.
            async function runPull(onlyUncategorised) {
                if (pullRunning) return;
                const uncategorised = onlyUncategorised === true;
                const selected = !uncategorised && table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = uncategorised ? rows.filter(function (row) { return String(row.category || '').trim() === ''; }) : (selected.length ? selected : rows.filter(passesTab));
                const todo = base.filter(function (row) { return E1_ID_RE.test(String(row.item_id || '').trim()) && !isParentRow(row); });
                if (!todo.length) {
                    rowToast(uncategorised
                        ? 'Every listed SKU already has its ' + E1_SITE + ' ' + E1_CAT_WORD + '.'
                        : 'Nothing to pull: no listed SKU with ' + (E1_AMAZON ? 'an Amazon ASIN' : (E1_SITE === 'TikTok Shop' ? 'a TikTok product ID' : 'a Temu goods ID')) + ' here.', false);
                    return;
                }
                const where = uncategorised
                    ? todo.length + ' SKU' + (todo.length === 1 ? '' : 's') + ' with no ' + E1_CAT_WORD + ' yet'
                    : selected.length
                    ? todo.length + ' ticked SKU' + (todo.length === 1 ? '' : 's')
                    : 'all ' + todo.length + ' SKUs of ' + (activeTab === ALL ? 'every category' : '"' + catLabel(activeTab) + '"');
                if (!window.confirm('Pull the ' + E1_CAT_WORD + ' and item specifics of ' + where + ' from ' + E1_SITE + '?\n\nThe columns of each ' + E1_CAT_WORD + ' are the attributes ' + E1_SITE + ' defines for it, and the values are the ones on the live ' + E1_ITEM_WORD + '. Edited cells that are not pushed yet are kept. It takes about a second per SKU; you can keep working.')) return;
                const btn = document.getElementById('e1dPull');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                pullRunning = true;
                btn.disabled = true;
                let ok = 0, bad = 0;
                const problems = [];
                const size = 4;
                for (let i = 0; i < todo.length; i += size) {
                    const part = todo.slice(i, i + size).map(function (row) { return row.sku; });
                    jobShow('Pulling from ' + E1_SITE + '…', todo.length, ok, bad, true, problems);
                    try {
                        const res = await fetch(E1_BASE + '/pull', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ skus: part }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'pulled') ok++;
                            else { bad++; problems.push(r.sku + ': ' + r.message); }
                        });
                    } catch (e) {
                        bad += part.length;
                        problems.push('Stopped: ' + (e.message || 'failed'));
                        break;
                    }
                }
                pullRunning = false;
                btn.disabled = false;
                jobShow('Pulled from ' + E1_SITE + ': ' + ok + ' of ' + todo.length, todo.length, ok, bad, false, problems);
                await loadData();
            }

            // ---- Pull (eBay 1): every listed SKU, the item specifics currently on the live listing. ----
            async function runEbayPull() {
                if (pullRunning) return;
                const todo = rows.filter(function (row) {
                    return E1_ID_RE.test(String(row.item_id || '').trim()) && !isParentRow(row);
                });
                if (!todo.length) {
                    rowToast('Nothing to pull: no SKU with a live eBay item ID.', false);
                    return;
                }
                if (!window.confirm('Pull the current item specifics of all ' + todo.length + ' listed SKUs from eBay 1?\n\nEmpty cells are filled from the live listing. Cells that already have a value are left as they are. This reads one listing at a time and can take a while.')) return;
                const btn = document.getElementById('e1dPullEbay');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                pullRunning = true;
                if (btn) btn.disabled = true;
                let ok = 0, bad = 0, skipped = 0;
                const problems = [];
                const size = 4;
                for (let i = 0; i < todo.length; i += size) {
                    const part = todo.slice(i, i + size).map(function (row) { return row.sku; });
                    jobShow('Pulling from eBay 1… ' + Math.min(i + size, todo.length) + ' / ' + todo.length, todo.length, ok, bad, true, problems);
                    try {
                        const res = await fetch(E1_BASE + '/pull', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ skus: part }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'pulled') ok++;
                            else if (r.status === 'skipped') skipped++;
                            else { bad++; problems.push(r.sku + ': ' + (r.message || 'failed')); }
                        });
                    } catch (e) {
                        bad += part.length;
                        problems.push('Stopped: ' + (e.message || 'failed'));
                        break;
                    }
                }
                pullRunning = false;
                if (btn) btn.disabled = false;
                jobShow('Pulled from eBay 1: ' + ok + ' of ' + todo.length + (skipped ? ' (' + skipped + ' not listed)' : ''), todo.length, ok, bad, false, problems);
                await loadData();
            }

            // ---- Amz Data: fetch the Amazon title of every listed SKU straight from Amazon (read only). ----
            let titlesRunning = false;
            async function runFetchTitles() {
                if (titlesRunning) return;
                // Every SKU is sent (also the ones whose ASIN this table does not hold yet): the server finds the live listing itself.
                const todo = rows.filter(function (row) { return !isParentRow(row) && String(row.sku || '').trim() !== ''; });
                if (!todo.length) {
                    rowToast('Nothing to fetch.', false);
                    return;
                }
                if (!window.confirm('Fetch the Amazon title of all ' + todo.length + ' SKUs from Amazon?\n\nIt only reads the titles Amazon shows (20 listings per request); nothing is changed on Amazon. SKUs without a live Amazon listing are skipped.')) return;
                const btn = document.getElementById('e1dFetchTitles');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                titlesRunning = true;
                if (btn) btn.disabled = true;
                let ok = 0, missing = 0, bad = 0, noListing = 0, failedInARow = 0;
                const problems = [];
                const size = 40;
                for (let i = 0; i < todo.length; i += size) {
                    const part = todo.slice(i, i + size).map(function (row) { return row.sku; });
                    jobShow('Fetching Amazon titles… ' + Math.min(i + size, todo.length) + ' / ' + todo.length, todo.length, ok, bad, true, problems);
                    let done = false;
                    let lastErr = '';
                    for (let attempt = 0; attempt < 3 && !done; attempt++) {
                        try {
                            if (attempt > 0) await new Promise(function (r) { setTimeout(r, 4000 * attempt); });
                            const res = await fetch(E1_BASE + '/fetch-titles', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({ skus: part }),
                            });
                            const json = await res.json().catch(function () { return {}; });
                            if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                            ok += json.fetched || 0;
                            noListing += (json.no_listing || []).length;
                            (json.not_found || []).forEach(function (s) { missing++; problems.push(s + ': Amazon returned no title' + (json.message ? ' (' + json.message + ')' : '')); });
                            done = true;
                        } catch (e) {
                            lastErr = e.message || 'failed';
                        }
                    }
                    if (done) {
                        failedInARow = 0;
                    } else {
                        bad += part.length;
                        failedInARow++;
                        problems.push(part[0] + ' … ' + part[part.length - 1] + ': ' + lastErr);
                        if (failedInARow >= 3) { problems.push('Stopped after 3 failed batches in a row.'); break; }
                    }
                }
                titlesRunning = false;
                if (btn) btn.disabled = false;
                jobShow('Amazon titles fetched: ' + ok + ' of ' + todo.length
                    + (noListing ? ', ' + noListing + ' without a live Amazon listing' : '')
                    + (missing ? ', ' + missing + ' without a title on Amazon' : ''), todo.length, ok, bad + missing, false, problems);
                await loadData();
            }

            // ---- Auto Push: when ON, only the cells that were edited (by hand) or changed by autofill are pushed. ----
            let autoPushOn = false;
            let autoPushBusy = false;
            let autoPushTimer = null;
            const autoSeen = new Set(); // SKUs tried in this page session, so nothing is pushed twice in a loop

            // Remembers on the row that these item specifics were edited and still wait for a push.
            function addPushCol(row, name) {
                const list = Array.isArray(row.push_cols) ? row.push_cols.slice() : [];
                if (!list.some(function (n) { return gKey(n) === gKey(name); })) list.push(name);
                return list;
            }

            function autoItem(row) {
                if (!E1_ID_RE.test(String(row.item_id || '').trim())) return null;
                const spec = row.specifics && !Array.isArray(row.specifics) ? row.specifics : {};
                const specifics = {};
                // Temu: Auto Push sends the product name and base price only; item specifics are pushed by hand (test).
                (E1_TEMU ? [] : (row.push_cols || [])).forEach(function (name) {
                    const v = String(spec[name] == null ? '' : spec[name]).trim();
                    if (v !== '' && gKey(name) !== 'upc') specifics[name] = v;
                });
                // A UPC that was not pushed yet is sent too (the server compares it with eBay and sends only a changed code).
                if (!E1_TEMU && row.upc_pending && String(row.upc_value || '').trim() !== '') specifics['UPC'] = String(row.upc_value).trim();
                const item = { sku: row.sku, item_id: String(row.item_id).trim(), specifics: specifics };
                if (row.title_pending && String(row.ebay_title || '').trim() !== '') item.title = String(row.ebay_title).trim();
                if (row.price_pending && Number(row.ebay_price) > 0) item.price = Number(row.ebay_price);
                return Object.keys(specifics).length || item.title || item.price ? item : null;
            }

            function autoItems(includeSeen) {
                const out = [];
                rows.forEach(function (row) {
                    if (!includeSeen && autoSeen.has(String(row.sku))) return;
                    const item = autoItem(row);
                    if (item) out.push(item);
                });
                return out;
            }

            function renderAutoButton() {
                const btn = document.getElementById('e1dAuto');
                if (!btn) return;
                btn.classList.toggle('btn-success', autoPushOn);
                btn.classList.toggle('btn-outline-secondary', !autoPushOn);
                btn.setAttribute('aria-pressed', autoPushOn ? 'true' : 'false');
                document.getElementById('e1dAutoState').textContent = autoPushOn ? 'ON' : 'OFF';
            }

            function autoPushSoon() {
                if (!autoPushOn) return;
                clearTimeout(autoPushTimer);
                autoPushTimer = setTimeout(runAutoPush, 1200);
            }

            // eBay pages: a SKU whose eBay category in Category Master is not the live listing's category is moved on eBay.
            const E1_CAT_SYNC = /^\/ebay\d/.test(E1_BASE);
            const catSeen = new Set(); // SKUs checked in this page session

            async function autoCategorySync() {
                if (!E1_CAT_SYNC) return 0;
                const todo = rows.filter(function (row) {
                    return row.cat_sync && E1_ID_RE.test(String(row.item_id || '').trim()) && !catSeen.has(String(row.sku));
                }).map(function (row) { return String(row.sku); });
                if (!todo.length) return 0;
                const status = document.getElementById('e1dPullStatus');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                let changed = 0, failed = 0, same = 0, notLeaf = 0;
                const problems = [];
                const notes = [];
                const size = 5;
                for (let i = 0; i < todo.length && autoPushOn; i += size) {
                    const chunk = todo.slice(i, i + size);
                    chunk.forEach(function (sku) { catSeen.add(sku); });
                    status.textContent = 'Checking categories ' + Math.min(i + size, todo.length) + ' / ' + todo.length + '…';
                    try {
                        const res = await fetch(E1_BASE + '/sync-category', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ skus: chunk }),
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'changed') changed++;
                            else if (r.status === 'same') same++;
                            else if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                            else if (r.status === 'skipped' && !/^Not listed/.test(r.message || '')) { notLeaf++; notes.push(r.sku + ': ' + r.message); }
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                if (failed) rowToast('Category sync: ' + failed + ' failed. ' + problems.slice(0, 3).join(' | '), false);
                else if (changed) rowToast('Category sync: ' + changed + ' listing' + (changed === 1 ? '' : 's') + ' moved to the category set in the app.', true);
                if (notLeaf) console.warn('Category sync skipped:', notes);
                status.textContent = 'Category sync: ' + changed + ' changed, ' + same + ' already correct'
                    + (notLeaf ? ', ' + notLeaf + ' with a category that is not an eBay category (' + notes.slice(0, 2).join(' | ') + ')' : '')
                    + (failed ? ', ' + failed + ' failed' : '') + '.';
                return changed;
            }

            // A SKU whose Dim/Wt Master figures changed after they were sent is sent again (never-sent SKUs wait for Push Dim/Wt).
            const dwSeen = new Set();
            async function autoDimWtSync() {
                if (!E1_DIMWT) return 0;
                const todo = rows.filter(function (row) {
                    return row.dw_state === 'changed' && (E1_DW_NOID || E1_ID_RE.test(String(row.item_id || '').trim())) && !dwSeen.has(String(row.sku));
                }).map(function (row) { return String(row.sku); });
                if (!todo.length) return 0;
                const status = document.getElementById('e1dPullStatus');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                let pushed = 0, failed = 0;
                const problems = [];
                const size = 3;
                for (let i = 0; i < todo.length && autoPushOn; i += size) {
                    const chunk = todo.slice(i, i + size);
                    chunk.forEach(function (sku) { dwSeen.add(sku); });
                    status.textContent = 'Dim/Wt sync ' + Math.min(i + size, todo.length) + ' / ' + todo.length + '…';
                    try {
                        const res = await fetch(E1_BASE + '/push-dimwt', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ skus: chunk, auto: true }),
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'pushed') pushed++;
                            else if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                if (failed) rowToast('Dim/Wt sync: ' + failed + ' failed. ' + problems.slice(0, 3).join(' | '), false);
                else if (pushed) rowToast('Dim/Wt sync: ' + pushed + ' listing' + (pushed === 1 ? '' : 's') + ' updated on ' + E1_LABEL + '.', true);
                status.textContent = 'Dim/Wt sync: ' + pushed + ' updated' + (failed ? ', ' + failed + ' failed' : '') + '.';
                return pushed;
            }

            // Dim/Wt and category checks go through hundreds of SKUs one by one (a long run). They run on their own lock, so the
            // edited cells (item specifics, title, price) are never held back behind them.
            let autoBgBusy = false;
            async function runAutoBackground() {
                if (!autoPushOn || autoBgBusy) return;
                autoBgBusy = true;
                try {
                    if (E1_DIMWT && rows.some(function (row) { return row.dw_state === 'changed' && !dwSeen.has(String(row.sku)); })) {
                        let sent = 0;
                        try { sent = await autoDimWtSync(); } catch (e) {}
                        if (sent) await loadData();
                    }
                    if (E1_CAT_SYNC && rows.some(function (row) { return row.cat_sync && !catSeen.has(String(row.sku)); })) {
                        let moved = 0;
                        try { moved = await autoCategorySync(); } catch (e) {}
                        if (moved) await loadData();
                    }
                } finally {
                    autoBgBusy = false;
                }
            }

            async function runAutoPush() {
                if (!autoPushOn) return;
                // Edited cells first; the long background checks start after this request is on its way.
                if (autoPushBusy) return;
                if (!E1_CAN_PUSH) { runAutoBackground(); return; } // pages without a live attribute push: only the Dim/Wt sync is automatic
                const items = autoItems(false);
                if (!items.length) { runAutoBackground(); return; }
                runAutoBackground();
                const status = document.getElementById('e1dPullStatus');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                autoPushBusy = true;
                let pushed = 0, unchanged = 0, skipped = 0, failed = 0;
                const problems = [];
                const size = 5;
                for (let i = 0; i < items.length && autoPushOn; i += size) {
                    const chunk = items.slice(i, i + size);
                    chunk.forEach(function (item) { autoSeen.add(String(item.sku)); });
                    status.textContent = 'Auto push ' + Math.min(i + size, items.length) + ' / ' + items.length + '…';
                    try {
                        const res = await fetch('{{ $ebayCfg['base'] }}/push', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ items: chunk, auto: true }),
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); }
                            else if (r.status === 'pushed') pushed++;
                            else if (r.status === 'unchanged') unchanged++;
                            else skipped++;
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                autoPushBusy = false;
                status.textContent = 'Auto push: pushed ' + pushed + ', unchanged ' + unchanged + (skipped ? ', skipped ' + skipped : '') + (failed ? ', failed ' + failed : '') + '.';
                if (failed) rowToast('Auto push: ' + failed + ' failed. ' + problems.slice(0, 3).join(' | '), false);
                else if (pushed) rowToast('Auto push: ' + pushed + ' SKU' + (pushed === 1 ? '' : 's') + ' pushed to {{ $ebayCfg['label'] }}.', true);
                // Reload so the pushed cells are no longer marked as waiting.
                if (pushed || unchanged) await loadData();
                // Cells edited while this push was running were skipped by the lock: send them now.
                if (autoPushOn && autoItems(false).length) autoPushSoon();
            }

            async function toggleAutoPush() {
                const turnOn = !autoPushOn;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                if (turnOn) {
                    const waiting = autoItems(true).length;
                    if (!window.confirm('Turn Auto Push ON?\n' + (!E1_CAN_PUSH
                        ? (E1_DIMWT
                            ? 'On ' + E1_LABEL + ', Auto Push re-sends the Dim/Wt Master weight and size of SKUs that changed after they were sent. SKUs never sent wait for the Push Dim/Wt button.'
                            : E1_LABEL + ' has no live push from this page yet, so Auto Push has nothing to send automatically.')
                        : E1_AMAZON
                        ? 'On Amazon, Auto Push sends edited Amazon titles only (' + waiting + ' waiting now). Item specifics are never auto pushed: tick the SKUs and press Push.'
                        : E1_TEMU
                        ? 'On ' + E1_LABEL + ', Auto Push sends edited product names and base prices only (' + waiting + ' waiting now). Item specifics are a test and are never auto pushed: tick the SKUs and press Push.'
                        : waiting
                        ? waiting + ' SKU' + (waiting === 1 ? ' has' : 's have') + ' edited or autofilled cells that are not on {{ $ebayCfg['label'] }} yet. Only those cells are pushed to the live listings now, and every later edit is pushed by itself.'
                        : 'Nothing is waiting now. From now on, every cell you edit or autofill changes is pushed to the live {{ $ebayCfg['label'] }} listings by itself.'))) return;
                }
                const btn = document.getElementById('e1dAuto');
                btn.disabled = true;
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/auto-push', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ enabled: turnOn }),
                    });
                    let json = {};
                    try { json = await res.json(); } catch (e) {}
                    if (!res.ok || !json.success) throw new Error(json.message || 'Could not save');
                    autoPushOn = !!json.enabled;
                    autoSeen.clear();
                    catSeen.clear();
                    dwSeen.clear();
                    clearTimeout(autoPushTimer);
                    renderAutoButton();
                    document.getElementById('e1dPullStatus').textContent = autoPushOn ? 'Auto Push is ON.' : 'Auto Push is OFF.';
                    if (autoPushOn) autoPushSoon();
                } catch (e) {
                    rowToast('Auto Push: ' + (e.message || 'could not change'), false);
                } finally {
                    btn.disabled = false;
                }
            }

            // ---- Source Data: a column of this tab always reads from a Technical Specifications column. ----
            function tabCategory() {
                return activeTab === NO_CATEGORY ? '' : activeTab;
            }

            function sourceFor(columnName, category) {
                const cat = String(category == null ? tabCategory() : category).trim().toLowerCase();
                const key = normName(columnName);
                const hit = columnSources.find(function (s) {
                    return String(s.category || '').trim().toLowerCase() === cat && normName(s.column) === key;
                });
                return hit ? hit.source : '';
            }

            function srcState() {
                const typed = String(document.getElementById('e1dSrcInput').value || '').replace(/\s+/g, ' ').trim();
                const key = normName(typed);
                const match = (columnOptions || []).find(function (name) { return normName(name) === key; });
                return { typed: typed, key: key, match: match || '' };
            }

            function renderSrcList() {
                const list = document.getElementById('e1dSrcList');
                const hint = document.getElementById('e1dSrcHint');
                const save = document.getElementById('e1dSrcSave');
                list.innerHTML = '';
                if (columnOptions === null) {
                    hint.textContent = 'Loading columns…';
                    save.disabled = true;
                    return;
                }
                const s = srcState();
                columnOptions.filter(function (name) {
                    return s.key === '' || normName(name).indexOf(s.key) !== -1;
                }).slice(0, 60).forEach(function (name) {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.textContent = name;
                    if (normName(name) === s.key) b.className = 'active';
                    b.addEventListener('click', function () {
                        document.getElementById('e1dSrcInput').value = name;
                        renderSrcList();
                    });
                    list.appendChild(b);
                });
                const col = document.getElementById('e1dSrcCol').value;
                const current = col ? sourceFor(col) : '';
                if (!col) hint.textContent = 'Choose a column of this tab.';
                else if (s.key === '') hint.textContent = current ? 'Currently reads from “' + current + '”.' : 'No source yet. Pick the Technical Specifications column to read from.';
                else if (!s.match) hint.innerHTML = '<span class="text-danger">Pick a column from the list.</span>';
                else hint.innerHTML = 'After saving, <strong>' + esc(col) + '</strong> always shows the current value of <strong>' + esc(s.match) + '</strong> from Technical Specifications.';
                save.disabled = !col || !s.match;
                document.getElementById('e1dSrcClear').disabled = !current;
            }

            function openSrcModal() {
                const names = specNamesForTab();
                if (activeTab === ALL || !names.length) return;
                document.getElementById('e1dSrcIntro').textContent = 'Category: ' + catLabel(activeTab);
                const sel = document.getElementById('e1dSrcCol');
                sel.innerHTML = '';
                names.forEach(function (name) {
                    const opt = document.createElement('option');
                    opt.value = name;
                    const src = sourceFor(name);
                    opt.textContent = src ? name + '  ⇄  ' + src : name;
                    sel.appendChild(opt);
                });
                document.getElementById('e1dSrcInput').value = sourceFor(sel.value);
                document.getElementById('e1dSrcModal').hidden = false;
                renderSrcList();
                document.getElementById('e1dSrcInput').focus();
                loadColumnOptions();
            }

            function closeSrcModal() {
                document.getElementById('e1dSrcModal').hidden = true;
            }

            async function postSource(source) {
                const column = document.getElementById('e1dSrcCol').value;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const save = document.getElementById('e1dSrcSave');
                const hint = document.getElementById('e1dSrcHint');
                save.disabled = true;
                hint.textContent = 'Saving…';
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/save-source', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ category: tabCategory(), column: column, source: source }),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                    closeSrcModal();
                    document.getElementById('e1dPullStatus').textContent = json.removed
                        ? 'Source removed from "' + column + '".'
                        : '"' + column + '" now reads from "' + json.source + '".';
                    await loadData();
                } catch (e) {
                    hint.innerHTML = '<span class="text-danger">' + esc(e.message || 'Failed') + '</span>';
                    save.disabled = false;
                }
            }

            function updateDelButton() {
                const addBtn = document.getElementById('e1dAddCol');
                if (addBtn) addBtn.disabled = activeTab === ALL;
                const srcBtn = document.getElementById('e1dSrcBtn');
                if (srcBtn) srcBtn.disabled = activeTab === ALL || specNamesForTab().length === 0;
                const editBtn = document.getElementById('e1dEditCol');
                if (editBtn) editBtn.disabled = activeTab === ALL || editableColumnNames().length === 0;
                const btn = document.getElementById('e1dDelCol');
                if (!btn) return;
                btn.disabled = false;
                btn.title = E1_TEMU ? 'Hide a page column, or delete an item-specific column of the open tab in the app (' + E1_SITE + ' is not changed)' : 'Hide a page column such as L7, or delete an item-specific column here and on the live {{ $ebayCfg['label'] }} listings';
            }

            // Columns ticked in the Delete Column window.
            let delPicked = new Set();
            // True while a delete keeps running. The window can be closed meanwhile; progress then shows in the toolbar.
            let delRunning = false;

            function delTargets(names) {
                const list = Array.isArray(names) ? names : [names];
                return rows.filter(function (row) {
                    return passesTab(row)
                        && row.specifics && !Array.isArray(row.specifics)
                        && list.some(function (name) { return Object.prototype.hasOwnProperty.call(row.specifics, name); });
                });
            }

            function refreshDelWarning() {
                const picked = Array.from(delPicked);
                const pagePicked = picked.filter(pageColumnByName);
                const specPicked = picked.filter(function (name) { return !pageColumnByName(name); });
                const parts = [];
                if (!picked.length) parts.push('Tick one or more columns.');
                if (pagePicked.length) {
                    const hiding = pagePicked.filter(function (name) { return !hiddenFields.has(pageColumnByName(name).field); });
                    const showing = pagePicked.filter(function (name) { return hiddenFields.has(pageColumnByName(name).field); });
                    if (hiding.length) parts.push('Hides <strong>' + esc(hiding.join(', ')) + '</strong> on this page only. Nothing is sent to ' + E1_SITE + '. Search the name here again to show it.');
                    if (showing.length) parts.push('Shows <strong>' + esc(showing.join(', ')) + '</strong> on this page again.');
                }
                if (specPicked.length) {
                    const n = delTargets(specPicked).length;
                    const label = specPicked.length === 1 ? '<strong>' + esc(specPicked[0]) + '</strong>' : '<strong>' + specPicked.length + ' columns</strong>';
                    parts.push(n === 0
                        ? 'No SKU in this category has ' + label + '. ' + (specPicked.length === 1 ? 'The column is' : 'The columns are') + ' only removed from this tab.'
                        : 'This removes ' + label + ' from <strong>' + n + '</strong> SKU' + (n === 1 ? '' : 's') + ' in this category: ' + (E1_TEMU ? 'in the app only (' + E1_SITE + ' is not changed; a later Pull brings back the attributes ' + E1_SITE + ' has for the ' + E1_CAT_WORD + ')' : 'on the live {{ $ebayCfg['label'] }} listing where there is one, and always in the app') + '. It cannot be undone here.');
                }
                document.getElementById('e1dDelWarn').innerHTML = parts.join(' ');
                const go = document.getElementById('e1dDelGo');
                go.disabled = !picked.length || delRunning;
                if (!specPicked.length && pagePicked.length) {
                    const allHidden = pagePicked.every(function (name) { return hiddenFields.has(pageColumnByName(name).field); });
                    go.textContent = allHidden
                        ? (pagePicked.length > 1 ? 'Show ' + pagePicked.length + ' columns' : 'Show column')
                        : (pagePicked.length > 1 ? 'Hide ' + pagePicked.length + ' columns' : 'Hide column');
                } else if (pagePicked.length) {
                    go.textContent = 'Apply';
                } else {
                    go.textContent = specPicked.length > 1 ? 'Delete ' + specPicked.length + ' columns' : 'Delete column';
                }
                const all = document.getElementById('e1dDelAll');
                const visible = delVisibleNames();
                const ticked = visible.filter(function (name) { return delPicked.has(name); }).length;
                all.checked = visible.length > 0 && ticked === visible.length;
                all.indeterminate = ticked > 0 && ticked < visible.length;
            }

            // Page columns such as L7, Price and Views. Hiding one removes it from the table only.
            const E1_HIDE_KEY = '{{ $ebayCfg['key'] }}_data_hidden_fields_v1';
            let hiddenFields = new Set();
            try {
                let storedHidden = localStorage.getItem(E1_HIDE_KEY);
                // TikTok 2 starts with the columns hidden on TikTok 1 (same heads, same Missing specifics count) until it has its own list.
                if (storedHidden === null && E1_HIDE_KEY === 'tiktok2_data_hidden_fields_v1') storedHidden = localStorage.getItem('tiktok1_data_hidden_fields_v1');
                hiddenFields = new Set(JSON.parse(storedHidden || '[]'));
                // Temu 2 / Temu 3 always hide the columns hidden on Temu 1 too (same columns, same Missing specifics count).
                if (E1_HIDE_KEY === 'temu2_data_hidden_fields_v1' || E1_HIDE_KEY === 'temu3_data_hidden_fields_v1') {
                    JSON.parse(localStorage.getItem('temu1_data_hidden_fields_v1') || '[]').forEach(function (f) { hiddenFields.add(f); });
                }
            } catch (e) { hiddenFields = new Set(); }

            function pageColumns() {
                return baseColumns().filter(function (col) {
                    return col.field && col.title && col.field !== '_edit' && col.field !== '_copy';
                }).map(function (col) { return { name: String(col.title), field: col.field }; });
            }

            function pageColumnByName(name) {
                const key = gKey(name);
                return pageColumns().find(function (col) { return gKey(col.name) === key; }) || null;
            }

            function saveHiddenFields() {
                try { localStorage.setItem(E1_HIDE_KEY, JSON.stringify(Array.from(hiddenFields))); } catch (e) {}
            }

            // Item specifics of the tab, plus every page column, so L7 and the rest can be found.
            function allDeleteNames() {
                const names = pageColumns().map(function (col) { return col.name; });
                const pageKeys = new Set(names.map(gKey));
                const seen = new Set();
                specNamesAllForTab().forEach(function (name) {
                    if (!pageKeys.has(gKey(name)) && !seen.has(name)) {
                        seen.add(name);
                        names.push(name);
                    }
                });
                return names;
            }

            // Columns of the open tab, A to Z, narrowed by the quick search.
            function delVisibleNames() {
                const q = String(document.getElementById('e1dDelSearch').value || '').trim().toLowerCase();
                return allDeleteNames().slice()
                    .sort(function (a, b) { return a.localeCompare(b, undefined, { sensitivity: 'base' }); })
                    .filter(function (name) { return !q || name.toLowerCase().indexOf(q) !== -1; });
            }

            // present / total for one column of the open tab, counted like the red heads: blank and "—" are not data.
            function delPresentCount(name, pageCol) {
                const tabRows = rows.filter(passesTab).filter(countsTowardMissing);
                let present = 0;
                if (pageCol) {
                    tabRows.forEach(function (row) { if (!isMissingValue(row[pageCol.field])) present++; });
                } else {
                    const key = gKey(name);
                    const group = displayedSpecGroups(tabRows).find(function (names) {
                        return names.some(function (n) { return n === name || gKey(n) === key; });
                    }) || [name];
                    tabRows.forEach(function (row) {
                        const has = group.some(function (n) {
                            const raw = row.specifics && !Array.isArray(row.specifics) ? row.specifics[n] : undefined;
                            return !isMissingValue(raw) || !isMissingValue(row[specKey(n)]);
                        });
                        if (has) present++;
                    });
                }
                return { present: present, total: tabRows.length };
            }

            function renderDelList() {
                const names = allDeleteNames();
                delPicked = new Set(Array.from(delPicked).filter(function (name) { return names.some(function (n) { return gKey(n) === gKey(name); }); }));
                const list = document.getElementById('e1dDelList');
                const delTotal = rows.filter(passesTab).length;
                list.innerHTML = '';
                const shown = delVisibleNames();
                if (!shown.length) list.innerHTML = '<div class="small text-muted p-2">No matching column.</div>';
                shown.forEach(function (name) {
                    const row = document.createElement('label');
                    row.className = 'e1d-addopt';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = delPicked.has(name);
                    cb.addEventListener('change', function () {
                        if (cb.checked) delPicked.add(name); else delPicked.delete(name);
                        refreshDelWarning();
                    });
                    row.appendChild(cb);
                    row.appendChild(document.createTextNode(' ' + name + ' '));
                    const pageCol = pageColumnByName(name);
                    const count = document.createElement('span');
                    if (pageCol && (hiddenFields.has(pageCol.field) || E1_NO_MISS.has(pageCol.field))) {
                        const hidden = hiddenFields.has(pageCol.field);
                        count.className = 'e1d-cnt ' + (hidden ? 'red' : 'green');
                        count.textContent = hidden ? 'hidden' : 'page';
                        count.title = hidden
                            ? 'Hidden on this page. Tick it and press the button to show it again.'
                            : 'A column of this page. Hiding it does not change ' + E1_SITE + '.';
                    } else {
                        // Rows of the tab that hold a value in this column, out of all rows of the tab (blank = not present).
                        const pc = delPresentCount(name, pageCol);
                        count.className = 'e1d-cnt ' + (pc.present === pc.total ? 'green' : 'red');
                        count.textContent = pc.present + '/' + pc.total;
                        count.title = pc.present + ' of ' + pc.total + ' rows in this category have data in this column';
                    }
                    row.appendChild(count);
                    list.appendChild(row);
                });
                refreshDelWarning();
            }

            function openDelModal(keepPicked) {
                if (!allDeleteNames().length) return;
                if (keepPicked !== true && !delRunning) delPicked = new Set();
                document.getElementById('e1dDelSearch').value = '';
                document.getElementById('e1dDelIntro').textContent = 'Category: ' + catLabel(activeTab);
                if (!delRunning) document.getElementById('e1dDelProgress').textContent = '';
                document.getElementById('e1dDelModal').hidden = false;
                renderDelList();
            }

            function closeDelModal() {
                document.getElementById('e1dDelModal').hidden = true;
            }

            // Progress shown outside the side panel: bar and counts, green for done and red for failed.
            function jobShow(title, total, done, failed, running, problems) {
                const box = document.getElementById('e1dJob');
                box.hidden = false;
                document.getElementById('e1dJobTitle').textContent = title;
                document.getElementById('e1dJobIcon').innerHTML = running
                    ? '<i class="fas fa-spinner fa-spin"></i>'
                    : (failed ? '<i class="fas fa-exclamation-circle e1d-bad"></i>' : '<i class="fas fa-check-circle e1d-ok"></i>');
                document.getElementById('e1dJobOk').textContent = done ? '✔ ' + done + ' done' : '';
                document.getElementById('e1dJobBad').textContent = failed ? '✖ ' + failed + ' failed' : '';
                const t = Math.max(total, 1);
                document.getElementById('e1dJobBarOk').style.width = Math.min(100, done / t * 100) + '%';
                document.getElementById('e1dJobBarBad').style.width = Math.min(100, failed / t * 100) + '%';
                const list = problems || [];
                document.getElementById('e1dJobNote').textContent = list.slice(0, 6).join('\n') + (list.length > 6 ? '\n… and ' + (list.length - 6) + ' more' : '');
            }

            async function runDelete() {
                const names = Array.from(delPicked);
                if (!names.length || delRunning) return;
                const pagePicked = names.filter(pageColumnByName);
                const specPicked = names.filter(function (name) { return !pageColumnByName(name); });
                const pageNote = pagePicked.map(function (name) {
                    return (hiddenFields.has(pageColumnByName(name).field) ? 'Show ' : 'Hide ') + name;
                }).join(', ');
                const todo = specPicked.length ? delTargets(specPicked) : [];
                const label = specPicked.length === 1 ? '"' + specPicked[0] + '"' : specPicked.length + ' columns';
                const question = (pageNote ? pageNote + ' on this page?' : '')
                    + (specPicked.length
                        ? (pageNote ? '\n\n' : '') + (todo.length
                            ? 'Delete ' + label + ' from ' + todo.length + ' SKUs (' + (E1_TEMU ? 'in the app only, ' + E1_SITE + ' is not changed' : 'live {{ $ebayCfg['label'] }} listing where there is one, and the app') + ')?'
                            : 'Remove ' + label + ' from this tab?')
                        : '');
                if (!window.confirm(question)) return;
                pagePicked.forEach(function (name) {
                    const field = pageColumnByName(name).field;
                    if (hiddenFields.has(field)) hiddenFields.delete(field);
                    else hiddenFields.add(field);
                });
                if (pagePicked.length) {
                    saveHiddenFields();
                    applyColumnGroupVisibility();
                }
                if (!specPicked.length) {
                    closeDelModal();
                    return;
                }
                const namesForEbay = specPicked;
                const category = activeTab === NO_CATEGORY ? '' : activeTab;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const goBtn = document.getElementById('e1dDelGo');
                const progress = document.getElementById('e1dDelProgress');
                goBtn.disabled = true;
                delRunning = true;
                const modalOpen = function () { return !document.getElementById('e1dDelModal').hidden; };
                let done = 0, failed = 0;
                const problems = [];
                const size = 5;
                // With no listing to change, one call still drops the columns of this tab.
                for (let i = 0; i < Math.max(todo.length, 1); i += size) {
                    const chunk = todo.slice(i, i + size).map(function (row) { return { sku: row.sku, item_id: String(row.item_id).trim() }; });
                    progress.textContent = 'Deleting ' + Math.min(i + size, todo.length) + ' / ' + todo.length + '… (you can close this window, it keeps running)';
                    jobShow('Deleting ' + label + '…', todo.length, done, failed, true, problems);
                    try {
                        const res = await fetch('{{ $ebayCfg['base'] }}/delete-specific', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ names: namesForEbay, category: category, items: chunk }),
                        });
                        const json = await res.json();
                        if (!res.ok || !json.success) throw new Error(json.message || 'Request failed');
                        (json.results || []).forEach(function (r) {
                            if (r.status === 'failed') { failed++; problems.push(r.sku + ': ' + r.message); } else { done++; }
                        });
                    } catch (e) {
                        failed += chunk.length;
                        problems.push(e.message || 'Request failed');
                    }
                }
                const summary = 'Deleted ' + done + (failed ? ', failed ' + failed : '') + '.';
                progress.textContent = summary;
                await loadData();
                delRunning = false;
                jobShow('Delete finished: ' + label, todo.length, done, failed, false, problems);
                if (failed) {
                    if (modalOpen()) {
                        openDelModal(true);
                        document.getElementById('e1dDelProgress').textContent = 'Deleted ' + done + ', failed ' + failed + '. Delete again to retry the failed SKUs.';
                    }
                } else if (modalOpen()) {
                    closeDelModal();
                }
            }

            function numberFormatter(decimals) {
                return function (cell) {
                    const v = cell.getValue();
                    if (v === null || v === undefined || v === '') return '<span class="e1d-muted">—</span>';
                    return Number(v).toLocaleString(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
                };
            }

            // Copy icon of a cell: copies the full cell value (clipboard API, with a fallback for plain http).
            function copyCellClick(e, cell) {
                const target = e.target.closest ? e.target.closest('.e1d-copy') : null;
                if (!target) return;
                e.stopPropagation();
                const text = String(cell.getValue() || '').trim();
                const icon = target.querySelector('i');
                const done = function (ok) {
                    if (icon) icon.className = ok ? 'fas fa-check' : 'fas fa-times';
                    setTimeout(function () { if (icon) icon.className = 'far fa-copy'; }, 1200);
                };
                const fallback = function () {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    let ok = false;
                    try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
                    document.body.removeChild(ta);
                    done(ok);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
                } else {
                    fallback();
                }
            }

            function textFormatter(cell) {
                const v = String(cell.getValue() || '').trim();
                return v ? esc(v) : '<span class="e1d-muted">—</span>';
            }

            // Item specifics pulled from eBay become columns of the active category tab (none on the All tab).
            let specSignature = '';
            let columnSources = [];

            function specKey(name) {
                return 'sp_' + String(name).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
            }

            function flattenSpecifics(list) {
                list.forEach(function (row) {
                    const spec = row.specifics && !Array.isArray(row.specifics) ? row.specifics : {};
                    Object.keys(spec).forEach(function (name) { row[specKey(name)] = spec[name]; });
                });
            }

            // Every spelling of every item specific in the open tab (the table merges spellings into one column;
            // the Edit and Delete windows list them all, so each stored name can be found, edited and deleted).
            function specNamesAllForTab() {
                if (activeTab === ALL) return [];
                const counts = new Map();
                rows.forEach(function (row) {
                    if (!passesTab(row) || !row.specifics || Array.isArray(row.specifics)) return;
                    Object.keys(row.specifics).forEach(function (name) { counts.set(name, (counts.get(name) || 0) + 1); });
                });
                const names = Array.from(counts.keys());
                // A column the table shows but no SKU stores yet (added by hand) is listed too.
                specNamesForTab().forEach(function (name) { if (!counts.has(name)) names.push(name); });
                return names.sort(function (a, b) { return (counts.get(b) || 0) - (counts.get(a) || 0) || a.localeCompare(b); });
            }

            function specNamesForTab() {
                if (activeTab === ALL) return [];
                const counts = new Map();
                const tabRows = [];
                rows.forEach(function (row) {
                    if (!passesTab(row) || !row.specifics || Array.isArray(row.specifics)) return;
                    tabRows.push(row);
                    Object.keys(row.specifics).forEach(function (name) { counts.set(name, (counts.get(name) || 0) + 1); });
                });
                // One column per item specific: "Color", "color" and "Color (Main)" are the same specific, so the
                // most used spelling of each group becomes the column and the others fill its blanks.
                const groups = new Map();
                counts.forEach(function (n, name) {
                    const canon = gKey(String(name).replace(/\([^)]*\)/g, '')) || gKey(name);
                    if (!groups.has(canon)) groups.set(canon, []);
                    groups.get(canon).push(name);
                });
                const chosen = [];
                groups.forEach(function (names, canon) {
                    // An item specific called "SKU" would repeat the SKU column that is always on the left.
                    if (canon === 'sku') return;
                    names.sort(function (a, b) {
                        return (counts.get(b) - counts.get(a)) || (a.length - b.length) || a.localeCompare(b);
                    });
                    chosen.push(names[0]);
                    if (names.length < 2) return;
                    const mainKey = specKey(names[0]);
                    tabRows.forEach(function (row) {
                        if (String(row[mainKey] == null ? '' : row[mainKey]).trim() !== '') return;
                        for (let i = 1; i < names.length; i++) {
                            const v = row.specifics[names[i]];
                            if (v != null && String(v).trim() !== '') { row[mainKey] = v; break; }
                        }
                    });
                });
                return chosen.sort(function (a, b) {
                    return (counts.get(b) - counts.get(a)) || a.localeCompare(b);
                });
            }

            // ---- Edit Column: one value for a whole column, or for the ticked rows only ----
            const editPicked = new Map();
            let editBusy = false;
            let editRow = null; // set when the pen button of one row opened the window

            // Every item-specific column of the open tab, including Brand, Country of Origin, UPC and sourced columns.
            function editableColumnNames() {
                return specNamesAllForTab();
            }

            // eBay title and Price are page columns, not item specifics, so they are added beside the specifics.
            function editNames() {
                const names = [E1_TITLE_NAME, E1_PRICE_NAME];
                editableColumnNames().forEach(function (name) {
                    if (gKey(name) !== E1_TITLE_KEY && gKey(name) !== E1_PRICE_KEY) names.push(name);
                });
                return names;
            }

            // The other page columns (INV, L30, Views, ...) are listed too so every column can be found, but
            // they come from eBay and the sheets, so they cannot be edited here.
            function readOnlyEditNames() {
                const taken = new Set(editNames().map(gKey));
                return pageColumns().map(function (col) { return col.name; }).filter(function (name) { return !taken.has(gKey(name)); });
            }

            // What a saved title or price changes on a row. Item specifics return null.
            function pagePatch(name, value) {
                const k = gKey(name);
                if (k === E1_TITLE_KEY) return { ebay_title: value, title_pending: true };
                if (k === E1_PRICE_KEY) {
                    const n = parseFloat(String(value).replace(/[,$\s]/g, ''));
                    return isNaN(n) ? null : { ebay_price: n, price_pending: true };
                }
                return null;
            }

            function pageValue(row, name) {
                const k = gKey(name);
                if (k === E1_TITLE_KEY) return String(row.ebay_title || '');
                if (k === E1_PRICE_KEY) return row.ebay_price == null || row.ebay_price === '' ? '' : String(row.ebay_price);
                return null;
            }

            function renderEditSkus() {
                const box = document.getElementById('e1dEditSkus');
                const scope = editScope();
                const skus = scope.targets.map(function (row) { return row.sku; }).filter(Boolean);
                const head = scope.single ? 'SKU' : (scope.selected ? 'Selected SKUs' : 'SKUs in this tab');
                box.innerHTML = '<div class="e1d-sku-label">' + esc(head) + ' (' + skus.length + ')</div>'
                    + '<div class="e1d-sku-list">' + skus.map(function (sku) { return '<span>' + esc(sku) + '</span>'; }).join('') + '</div>';
            }

            function editScope() {
                if (editRow) return { selected: false, single: true, targets: [editRow] };
                const selected = table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = selected.length ? selected : (table && tableReady ? table.getData('active').filter(passesTab) : []);
                return { selected: selected.length > 0, targets: base };
            }

            // Columns ticked in the window, each with the data typed for it (name -> value) and its suggestions.
            function visibleEditNames() {
                const q = String(document.getElementById('e1dEditSearch').value || '').trim().toLowerCase();
                return editNames()
                    .slice()
                    .sort(function (a, b) { return a.localeCompare(b, undefined, { sensitivity: 'base' }); })
                    .filter(function (n) { return !q || n.toLowerCase().indexOf(q) !== -1; });
            }

            function editSuggestions(name) {
                const values = new Map();
                const sample = editRow ? rows.filter(function (r) { return (r.category || '') === (editRow.category || ''); }) : editScope().targets;
                if (pageValue({}, name) !== null) {
                    sample.forEach(function (row) {
                        const v = String(pageValue(row, name) || '').trim();
                        if (v !== '') values.set(v, (values.get(v) || 0) + 1);
                    });
                    return Array.from(values.keys()).sort(function (a, b) { return values.get(b) - values.get(a); }).slice(0, 40);
                }
                sample.forEach(function (row) {
                    const spec = row.specifics && !Array.isArray(row.specifics) ? row.specifics : {};
                    Object.keys(spec).forEach(function (k) {
                        const v = String(spec[k] || '').trim();
                        if (gKey(k) === gKey(name) && v !== '') values.set(v, (values.get(v) || 0) + 1);
                    });
                });
                return Array.from(values.keys()).sort(function (a, b) { return values.get(b) - values.get(a); }).slice(0, 40);
            }

            function renderEditFields() {
                const box = document.getElementById('e1dEditFields');
                const names = Array.from(editPicked.keys());
                box.innerHTML = '';
                names.forEach(function (name, i) {
                    const wrap = document.createElement('div');
                    wrap.className = 'e1d-editfield';
                    const label = document.createElement('label');
                    label.textContent = name;
                    const input = document.createElement('input');
                    input.type = 'text';
                    input.className = 'form-control form-control-sm';
                    input.autocomplete = 'off';
                    input.placeholder = gKey(name) === E1_TITLE_KEY ? E1_TITLE_NAME + ', ' + E1_TITLE_MAX + ' characters' : (gKey(name) === E1_PRICE_KEY ? E1_PRICE_NAME + ', for example 24.99' : 'Type the data for ' + name);
                    if (gKey(name) === E1_TITLE_KEY) input.maxLength = E1_TITLE_MAX;
                    input.value = editPicked.get(name) || '';
                    input.disabled = editBusy;
                    const listId = 'e1dEditDl' + i;
                    input.setAttribute('list', listId);
                    const dl = document.createElement('datalist');
                    dl.id = listId;
                    dl.innerHTML = editSuggestions(name).map(function (v) { return '<option value="' + esc(v) + '"></option>'; }).join('');
                    input.addEventListener('input', function () { editPicked.set(name, input.value); });
                    input.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') { e.preventDefault(); runEditColumn(); }
                    });
                    wrap.appendChild(label);
                    wrap.appendChild(input);
                    wrap.appendChild(dl);
                    box.appendChild(wrap);
                });
            }

            function refreshEditState() {
                const scope = editScope();
                const n = editPicked.size;
                document.getElementById('e1dEditPicked').textContent = n ? n + ' column' + (n === 1 ? '' : 's') + ' ticked' : 'No column ticked yet.';
                document.getElementById('e1dEditHint').textContent = n
                    ? (scope.single
                        ? 'Changes only ' + editRow.sku + '.'
                        : 'Changes ' + scope.targets.length + (scope.selected ? ' ticked' : '') + ' row' + (scope.targets.length === 1 ? '' : 's') + '.')
                        + ' Nothing is sent to ' + E1_SITE + ' until you press Push.'
                    : '';
                document.getElementById('e1dEditGo').disabled = !n || editBusy || scope.targets.length === 0;
                const visible = visibleEditNames();
                const ticked = visible.filter(function (name) { return editPicked.has(name); }).length;
                const all = document.getElementById('e1dEditAll');
                all.checked = visible.length > 0 && ticked === visible.length;
                all.indeterminate = ticked > 0 && ticked < visible.length;
            }

            // A column's starting value: a single row starts with its own current value.
            function startingEditValue(name) {
                if (!editRow) return '';
                if (pageValue(editRow, name) !== null) return pageValue(editRow, name);
                const spec = editRow.specifics && !Array.isArray(editRow.specifics) ? editRow.specifics : {};
                const own = Object.keys(spec).find(function (k) { return gKey(k) === gKey(name); });
                return own ? String(spec[own] || '') : '';
            }

            function toggleEditColumn(name, on) {
                if (on) {
                    if (!editPicked.has(name)) editPicked.set(name, startingEditValue(name));
                } else {
                    editPicked.delete(name);
                }
                renderEditFields();
                refreshEditState();
            }

            function renderEditList() {
                const list = document.getElementById('e1dEditList');
                const names = visibleEditNames();
                const q = String(document.getElementById('e1dEditSearch').value || '').trim().toLowerCase();
                const locked = readOnlyEditNames()
                    .filter(function (n) { return !q || n.toLowerCase().indexOf(q) !== -1; })
                    .sort(function (a, b) { return a.localeCompare(b, undefined, { sensitivity: 'base' }); });
                list.innerHTML = '';
                if (!names.length && !locked.length) list.innerHTML = '<div class="small text-muted p-2">No matching column.</div>';
                names.forEach(function (name) {
                    const row = document.createElement('label');
                    row.className = 'e1d-addopt';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.checked = editPicked.has(name);
                    cb.disabled = editBusy;
                    cb.addEventListener('change', function () { toggleEditColumn(name, cb.checked); });
                    row.appendChild(cb);
                    row.appendChild(document.createTextNode(' ' + name));
                    list.appendChild(row);
                });
                locked.forEach(function (name) {
                    const row = document.createElement('label');
                    row.className = 'e1d-addopt';
                    row.style.opacity = '.55';
                    row.title = 'A page column from eBay or the sheets. It cannot be edited here.';
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.disabled = true;
                    row.appendChild(cb);
                    row.appendChild(document.createTextNode(' ' + name + ' '));
                    const tag = document.createElement('span');
                    tag.className = 'e1d-cnt';
                    tag.textContent = 'page · read only';
                    row.appendChild(tag);
                    list.appendChild(row);
                });
                refreshEditState();
            }

            // Without a row: the whole open tab (or the ticked rows). With a row (pen button): that row only.
            function openEditModal(row) {
                editRow = row && row.sku ? row : null;
                const scope = editScope();
                if (!scope.targets.length) {
                    editRow = null;
                    window.alert('There are no rows in this tab to edit.');
                    return;
                }
                if (!editNames().length) {
                    editRow = null;
                    window.alert('There are no columns to edit on this tab.');
                    return;
                }
                editPicked.clear();
                document.getElementById('e1dEditSearch').value = '';
                document.getElementById('e1dEditIntro').textContent = scope.single
                    ? 'Editing this SKU only.'
                    : (scope.selected
                        ? 'Only the ticked rows will change.'
                        : 'Every row shown in this tab will change. Tick rows first to change only those.');
                document.getElementById('e1dEditModal').hidden = false;
                renderEditSkus();
                renderEditFields();
                renderEditList();
                document.getElementById('e1dEditSearch').focus();
            }

            function closeEditModal() {
                if (editBusy) return;
                document.getElementById('e1dEditModal').hidden = true;
            }

            async function runEditColumn() {
                if (editBusy || !editPicked.size) return;
                const scope = editScope();
                if (!scope.targets.length) return;
                let edits = Array.from(editPicked.entries()).map(function (e) { return { column: e[0], value: String(e[1] || '').trim() }; });
                const blank = edits.filter(function (e) { return e.value === ''; });
                // A ticked column left empty is skipped, so filling the others does not ask to clear it.
                // The question only comes up when every ticked column is empty, which really is a clear.
                if (blank.length === edits.length) {
                    if (!window.confirm('Clear ' + (blank.length === 1 ? blank[0].column : blank.length + ' columns') + ' on ' + scope.targets.length + ' row' + (scope.targets.length === 1 ? '' : 's') + '?')) return;
                } else {
                    edits = edits.filter(function (e) { return e.value !== ''; });
                }
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const skus = scope.targets.map(function (row) { return row.sku; });
                const go = document.getElementById('e1dEditGo');
                const saved = [];
                editBusy = true;
                renderEditList();
                renderEditFields();
                try {
                    for (let c = 0; c < edits.length; c++) {
                        const edit = edits[c];
                        for (let i = 0; i < skus.length; i += 300) {
                            go.textContent = 'Saving ' + (c + 1) + ' / ' + edits.length + '…';
                            const res = await fetch('{{ $ebayCfg['base'] }}/edit-column', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({ column: edit.column, value: edit.value, skus: skus.slice(i, i + 300) }),
                            });
                            let json = {};
                            try { json = await res.json(); } catch (e) {}
                            if (!res.ok || json.success === false) throw new Error(edit.column + ': ' + (json.message || 'Could not save'));
                        }
                        saved.push(edit);
                    }
                } catch (e) {
                    window.alert((saved.length ? 'Saved ' + saved.length + ' of ' + edits.length + ' columns. ' : '') + (e.message || 'Could not save the columns'));
                }
                // Show what was saved, even when a later column failed.
                if (saved.length) {
                    const bySku = new Map();
                    table.getRows().forEach(function (tRow) { bySku.set(String(tRow.getData().sku), tRow); });
                    table.blockRedraw();
                    try {
                        scope.targets.forEach(function (row) {
                            const tRow = bySku.get(String(row.sku));
                            const data = tRow ? tRow.getData() : row;
                            const spec = data.specifics && !Array.isArray(data.specifics) ? data.specifics : {};
                            const patch = {};
                            saved.forEach(function (edit) {
                                const page = pagePatch(edit.column, edit.value);
                                if (page) {
                                    Object.assign(patch, page);
                                    return;
                                }
                                const existing = Object.keys(spec).find(function (k) { return gKey(k) === gKey(edit.column); });
                                spec[existing || edit.column] = edit.value;
                                patch[specKey(edit.column)] = edit.value;
                                patch.push_cols = addPushCol({ push_cols: patch.push_cols || data.push_cols }, existing || edit.column);
                            });
                            patch.specifics = spec;
                            const source = rows.find(function (r) { return String(r.sku) === String(row.sku); });
                            if (source) Object.assign(source, patch);
                            if (tRow) tRow.update(patch);
                            else Object.assign(row, patch);
                            autoSeen.delete(String(row.sku));
                        });
                    } finally {
                        table.restoreRedraw();
                    }
                    autoPushSoon();
                }
                editBusy = false;
                go.textContent = 'Apply';
                if (saved.length === edits.length) {
                    document.getElementById('e1dEditModal').hidden = true;
                    refreshAll(true);
                } else {
                    saved.forEach(function (edit) { editPicked.delete(edit.column); });
                    renderEditList();
                    renderEditFields();
                    if (saved.length) refreshAll(true);
                }
            }

            // ---- Column headers: named headers (Basics, Common, Others, ...) with tick boxes ----
            // Ticking a header or a column shows only the ticked columns (the select box and SKU always stay).
            // A column can sit in several headers: it can be moved to another header or copied to one.
            const E1G_SEL_KEY = '{{ $ebayCfg['key'] }}_data_group_sel_v1';
            const E1G_DEFAULTS = ['Basics', 'Common', 'Others'];
            let e1gGroups = [];
            let e1gKnown = null;
            const e1gOpen = new Set();
            const e1gSel = (function () {
                try {
                    const parsed = JSON.parse(localStorage.getItem(E1G_SEL_KEY) || '[]');
                    return new Set(Array.isArray(parsed) ? parsed : []);
                } catch (e) {
                    return new Set();
                }
            })();
            let e1gSaving = Promise.resolve();

            function gKey(name) {
                return String(name || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
            }

            function gClean(value) {
                return String(value || '').replace(/\s+/g, ' ').trim();
            }

            function e1gToast(message) {
                window.alert(message);
            }

            function initColumnGroups(saved) {
                const list = Array.isArray(saved) && saved.length ? saved : E1G_DEFAULTS.map(function (n) { return { name: n, columns: [] }; });
                e1gGroups = list.map(function (g) {
                    return { name: String(g.name || ''), columns: Array.isArray(g.columns) ? g.columns.map(String) : [] };
                }).filter(function (g) { return g.name !== ''; });
                e1gKnown = null;
            }

            function persistColumnGroups() {
                const payload = { groups: e1gGroups.map(function (g) { return { name: g.name, columns: g.columns }; }) };
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                e1gSaving = e1gSaving.then(async function () {
                    const res = await fetch('{{ $ebayCfg['base'] }}/column-groups', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify(payload),
                    });
                    let json = {};
                    try { json = await res.json(); } catch (e) {}
                    if (!res.ok || json.success === false) throw new Error(json.message || 'Could not save the headers');
                }).catch(function (e) { e1gToast(e.message || 'Could not save the headers'); });
            }

            // Every column the page can show: the fixed columns and every item specific of any category.
            function e1gKnownColumns() {
                if (e1gKnown) return e1gKnown;
                const map = new Map();
                baseColumns().forEach(function (c) {
                    if (c.title && c.field) map.set(gKey(c.title), c.title);
                });
                const found = new Set();
                rows.forEach(function (row) {
                    if (!row.specifics || Array.isArray(row.specifics)) return;
                    Object.keys(row.specifics).forEach(function (n) { found.add(n); });
                });
                Array.from(found).sort(function (a, b) { return a.localeCompare(b); }).forEach(function (n) {
                    if (!map.has(gKey(n))) map.set(gKey(n), n);
                });
                e1gKnown = map;
                return map;
            }

            function e1gGroupNames(group, map) {
                const out = [];
                const seen = new Set();
                group.columns.forEach(function (c) {
                    const key = gKey(c);
                    const real = map.get(key);
                    if (real && !seen.has(key)) {
                        seen.add(key);
                        out.push(real);
                    }
                });
                return out;
            }

            // Show only the ticked columns that exist in the open tab; nothing ticked (or nothing matching) shows all.
            function applyColumnGroupVisibility() {
                if (!table || !tableReady) return;
                const fieldKey = new Map();
                baseColumns().forEach(function (c) { if (c.field && c.title) fieldKey.set(c.field, gKey(c.title)); });
                specNamesForTab().forEach(function (n) { fieldKey.set(specKey(n), gKey(n)); });
                let matched = 0;
                if (e1gSel.size) fieldKey.forEach(function (k) { if (e1gSel.has(k)) matched++; });
                const filtering = matched > 0;
                table.blockRedraw();
                try {
                    table.getColumns().forEach(function (col) {
                        const field = col.getDefinition().field;
                        if (!field || field === '_edit' || field === '_copy') return;
                        if (hiddenFields.has(field)) {
                            if (col.isVisible()) col.hide();
                            return;
                        }
                        if (field === 'sku') return;
                        const want = !filtering || e1gSel.has(fieldKey.get(field));
                        if (want && !col.isVisible()) col.show();
                        else if (!want && col.isVisible()) col.hide();
                    });
                } finally {
                    table.restoreRedraw();
                }
            }

            function e1gSaveSel() {
                try { localStorage.setItem(E1G_SEL_KEY, JSON.stringify(Array.from(e1gSel))); } catch (e) {}
            }

            function e1gApplySel() {
                e1gSaveSel();
                applyColumnGroupVisibility();
            }

            function renderColumnGroups() {
                const body = document.getElementById('e1gBody');
                if (!body) return;
                const panel = document.getElementById('e1gPanel');
                const scroll = panel.scrollTop;
                const q = String(document.getElementById('e1gSearch').value || '').trim().toLowerCase();
                const map = e1gKnownColumns();
                const allNames = Array.from(map.values());
                let html = '<datalist id="e1gNames">' + allNames.map(function (n) { return '<option value="' + esc(n) + '"></option>'; }).join('') + '</datalist>';
                html += '<div class="e1g-top"><span>' + (e1gSel.size ? e1gSel.size + ' column' + (e1gSel.size === 1 ? '' : 's') + ' ticked' : 'All columns shown') + '</span>'
                    + '<button type="button" class="btn btn-sm btn-outline-secondary py-0" data-act="clear"' + (e1gSel.size ? '' : ' disabled') + '>Show all</button>'
                    + '<span class="e1g-new"><input type="text" id="e1gNewGroup" placeholder="New header name" autocomplete="off" maxlength="100">'
                    + '<button type="button" class="btn btn-sm btn-primary py-0" data-act="newgroup" title="Add a header">+</button></span>'
                    + '<button type="button" class="btn btn-sm btn-light py-0 ms-auto" data-act="closepanel" title="Close">Close</button></div>';
                html += '<div class="e1g-hint">Tick columns to show only those. Drag a column to another header to move it (hold Ctrl / Alt to copy). &times; removes it from its header.</div>';
                html += '<div class="e1g-grid">';
                e1gGroups.forEach(function (group, gi) {
                    const names = e1gGroupNames(group, map);
                    const nameHit = q !== '' && group.name.toLowerCase().indexOf(q) !== -1;
                    const hits = q !== '' ? names.filter(function (n) { return n.toLowerCase().indexOf(q) !== -1; }) : names;
                    if (q !== '' && !nameHit && !hits.length) return;
                    const visibleNames = (q !== '' && !nameHit) ? hits : names;
                    html += '<div class="e1g-group" data-gdrop="' + gi + '"><div class="e1g-head">'
                        + '<input type="checkbox" class="e1g-gcb" data-g="' + gi + '" title="Show the columns of this header">'
                        + '<span class="e1g-name">' + esc(group.name) + '</span>'
                        + '<span class="e1g-count">' + names.length + '</span>'
                        + '<button type="button" class="e1g-icon" data-act="delgroup" data-g="' + gi + '" title="Delete this header (its columns stay)">&times;</button>'
                        + '</div>';
                    html += '<div class="e1g-add"><input type="text" list="e1gNames" data-add="' + gi + '" placeholder="Search &amp; add column…" autocomplete="off"></div>';
                    html += '<div class="e1g-body">';
                    visibleNames.forEach(function (name) {
                        const key = gKey(name);
                        html += '<div class="e1g-col" draggable="true" data-g="' + gi + '" data-name="' + esc(name) + '"><label class="e1g-label"><input type="checkbox" class="e1g-ccb" data-key="' + esc(key) + '"' + (e1gSel.has(key) ? ' checked' : '') + '> ' + esc(name) + '</label>'
                            + '<button type="button" class="e1g-icon" data-act="remove" data-g="' + gi + '" data-name="' + esc(name) + '" title="Remove from this header">&times;</button></div>';
                    });
                    if (!visibleNames.length) html += '<div class="text-muted small">No columns in this header yet.</div>';
                    html += '</div></div>';
                });
                html += '</div>';
                body.innerHTML = html;
                body.querySelectorAll('.e1g-gcb').forEach(function (cb) {
                    const names = e1gGroupNames(e1gGroups[Number(cb.dataset.g)], map);
                    const on = names.filter(function (n) { return e1gSel.has(gKey(n)); }).length;
                    cb.checked = names.length > 0 && on === names.length;
                    cb.indeterminate = on > 0 && on < names.length;
                    cb.disabled = names.length === 0;
                });
                panel.scrollTop = scroll;
            }

            function e1gAddTo(group, name) {
                const key = gKey(name);
                if (!group.columns.some(function (c) { return gKey(c) === key; })) group.columns.push(name);
            }

            function e1gRemoveFrom(group, name) {
                const key = gKey(name);
                group.columns = group.columns.filter(function (c) { return gKey(c) !== key; });
            }

            function e1gNewGroup() {
                const input = document.getElementById('e1gNewGroup');
                const name = gClean(input ? input.value : '');
                if (!name) return;
                if (e1gGroups.some(function (g) { return g.name.toLowerCase() === name.toLowerCase(); })) {
                    e1gToast('A header named ' + name + ' already exists.');
                    return;
                }
                e1gGroups.push({ name: name, columns: [] });
                e1gOpen.add(name);
                persistColumnGroups();
                renderColumnGroups();
                const next = document.querySelector('#e1gBody [data-add="' + (e1gGroups.length - 1) + '"]');
                if (next) next.focus();
            }

            function bindColumnGroups() {
                const wrap = document.getElementById('e1gWrap');
                const panel = document.getElementById('e1gPanel');
                const body = document.getElementById('e1gBody');
                document.getElementById('e1gBtn').addEventListener('click', function () {
                    panel.hidden = !panel.hidden;
                    if (!panel.hidden) {
                        renderColumnGroups();
                        document.getElementById('e1gSearch').focus();
                    }
                });
                document.getElementById('e1gSearch').addEventListener('input', renderColumnGroups);
                document.addEventListener('mousedown', function (e) {
                    if (!wrap.contains(e.target)) panel.hidden = true;
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') panel.hidden = true;
                });
                body.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' && e.target.id === 'e1gNewGroup') {
                        e.preventDefault();
                        e1gNewGroup();
                    }
                });
                body.addEventListener('click', function (e) {
                    const el = e.target.closest('[data-act]');
                    if (!el || el.tagName === 'SELECT') return;
                    const act = el.dataset.act;
                    const group = e1gGroups[Number(el.dataset.g)];
                    if (act === 'closepanel') {
                        panel.hidden = true;
                    } else if (act === 'newgroup') {
                        e1gNewGroup();
                    } else if (act === 'clear') {
                        e1gSel.clear();
                        e1gApplySel();
                        renderColumnGroups();
                    } else if (act === 'toggle' && group) {
                        if (e1gOpen.has(group.name)) e1gOpen.delete(group.name);
                        else e1gOpen.add(group.name);
                        renderColumnGroups();
                    } else if (act === 'delgroup' && group) {
                        if (!window.confirm('Delete the header "' + group.name + '"? Its columns stay in the table.')) return;
                        e1gGroups = e1gGroups.filter(function (g) { return g !== group; });
                        persistColumnGroups();
                        renderColumnGroups();
                    } else if (act === 'remove' && group) {
                        e1gRemoveFrom(group, el.dataset.name);
                        persistColumnGroups();
                        renderColumnGroups();
                    }
                });
                // Drag a column onto another header card: move it (Ctrl / Alt / Cmd = copy).
                let e1gDrag = null;
                body.addEventListener('dragstart', function (e) {
                    const col = e.target.closest ? e.target.closest('.e1g-col') : null;
                    if (!col) return;
                    e1gDrag = { g: Number(col.dataset.g), name: col.dataset.name };
                    col.classList.add('e1g-dragging');
                    e.dataTransfer.effectAllowed = 'copyMove';
                    try { e.dataTransfer.setData('text/plain', col.dataset.name); } catch (err) {}
                });
                body.addEventListener('dragend', function () {
                    e1gDrag = null;
                    body.querySelectorAll('.e1g-dragging, .e1g-over').forEach(function (n) { n.classList.remove('e1g-dragging', 'e1g-over'); });
                });
                body.addEventListener('dragover', function (e) {
                    const card = e.target.closest ? e.target.closest('.e1g-group') : null;
                    if (!card || !e1gDrag) return;
                    e.preventDefault();
                    body.querySelectorAll('.e1g-over').forEach(function (n) { if (n !== card) n.classList.remove('e1g-over'); });
                    card.classList.add('e1g-over');
                });
                body.addEventListener('drop', function (e) {
                    const card = e.target.closest ? e.target.closest('.e1g-group') : null;
                    if (!card || !e1gDrag) return;
                    e.preventDefault();
                    const from = e1gGroups[e1gDrag.g];
                    const to = e1gGroups[Number(card.dataset.gdrop)];
                    const name = e1gDrag.name;
                    e1gDrag = null;
                    if (!from || !to || from === to) { renderColumnGroups(); return; }
                    e1gAddTo(to, name);
                    if (!(e.ctrlKey || e.altKey || e.metaKey)) e1gRemoveFrom(from, name);
                    persistColumnGroups();
                    renderColumnGroups();
                });
                body.addEventListener('change', function (e) {
                    const t = e.target;
                    const map = e1gKnownColumns();
                    if (t.classList.contains('e1g-gcb')) {
                        e1gGroupNames(e1gGroups[Number(t.dataset.g)], map).forEach(function (n) {
                            if (t.checked) e1gSel.add(gKey(n));
                            else e1gSel.delete(gKey(n));
                        });
                        e1gApplySel();
                        renderColumnGroups();
                    } else if (t.classList.contains('e1g-ccb')) {
                        if (t.checked) e1gSel.add(t.dataset.key);
                        else e1gSel.delete(t.dataset.key);
                        e1gApplySel();
                        renderColumnGroups();
                    } else if (t.dataset.act === 'xfer') {
                        const parts = String(t.value || '').split(':');
                        const from = e1gGroups[Number(t.dataset.g)];
                        const to = e1gGroups[Number(parts[1])];
                        if (!from || !to || !parts[0]) return;
                        e1gAddTo(to, t.dataset.name);
                        if (parts[0] === 'move') e1gRemoveFrom(from, t.dataset.name);
                        e1gOpen.add(to.name);
                        persistColumnGroups();
                        renderColumnGroups();
                    } else if (t.dataset.add !== undefined) {
                        const group = e1gGroups[Number(t.dataset.add)];
                        const real = map.get(gKey(t.value));
                        if (!group) return;
                        if (!real) {
                            if (gClean(t.value) !== '') e1gToast('No column named ' + t.value + '. Create it with Add Column first.');
                            return;
                        }
                        e1gAddTo(group, real);
                        persistColumnGroups();
                        renderColumnGroups();
                    }
                });
            }

            function syncSpecColumns(force) {
                if (!table || !tableReady) return;
                const names = specNamesForTab();
                const signature = activeTab + '|' + names.map(function (name) { return name + '=' + sourceFor(name); }).join('|');
                if (!force && signature === specSignature) return;
                specSignature = signature;
                const specColumns = names.map(function (name) {
                    const src = sourceFor(name);
                    // MPN and Model cells carry a copy icon (like SKU and the eBay title): it copies the full value.
                    const copyable = ['mpn', 'model', 'modelnumber', 'modelname'].indexOf(gKey(name)) !== -1;
                    const column = {
                        title: src ? esc(name) + ' <i class="fas fa-link" style="font-size:10px;opacity:.8"></i>' : esc(name),
                        field: specKey(name),
                        specName: name,
                        headerTooltip: src ? 'Synced from Technical Specifications: ' + src : name,
                        formatter: textFormatter,
                    };
                    if (copyable) {
                        column.formatter = function (cell) {
                            const v = String(cell.getValue() || '').trim();
                            if (!v) return '<span class="e1d-muted">—</span>';
                            return '<span class="e1d-copy" title="Copy ' + esc(name) + '"><i class="far fa-copy"></i></span>' + esc(v);
                        };
                        column.cellClick = copyCellClick;
                    }
                    return column;
                });
                table.setColumns(baseColumns().concat(specColumns, [copyColumn(), editColumn()]));
                applyColumnGroupVisibility();
                // New column elements: put the red missing counts on their headers (a tab switch builds them all again).
                updateMissingBadges();
            }

            // One line per word in the header. A trailing link icon (Source Data columns) stays on the last line.
            function breakTitle(cell) {
                const raw = String(cell.getValue() == null ? '' : cell.getValue());
                const at = raw.indexOf(' <i ');
                const text = at === -1 ? raw : raw.slice(0, at);
                const icon = at === -1 ? '' : raw.slice(at);
                // A header renamed with Edit Column Header shows its own name. The column itself keeps its real name.
                const holder = document.createElement('div');
                holder.innerHTML = text;
                const custom = headerLabels[gKey(holder.textContent)];
                if (custom) return esc(custom).trim().split(/\s+/).join('<br>') + icon;
                const safe = at === -1 && /<[a-z]/i.test(raw) ? raw : text.trim().split(/\s+/).join('<br>');
                return safe + icon;
            }

            // ---- Edit Column Header: rename the header text of any column (this browser only). ----
            const E1_HDR_KEY = '{{ $ebayCfg['key'] }}_data_header_names_v1';
            let headerLabels = {};
            try {
                const parsed = JSON.parse(localStorage.getItem(E1_HDR_KEY) || '{}');
                if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) headerLabels = parsed;
            } catch (e) { headerLabels = {}; }
            const hdrDraft = new Map(); // column key -> { orig, text }

            function hdrNames() {
                const seenKeys = new Set();
                return allDeleteNames().filter(function (name) {
                    const k = gKey(name);
                    if (seenKeys.has(k)) return false;
                    seenKeys.add(k);
                    return true;
                }).sort(function (a, b) { return a.localeCompare(b, undefined, { sensitivity: 'base' }); });
            }

            function hdrVisible() {
                const q = String(document.getElementById('e1dHdrSearch').value || '').trim().toLowerCase();
                return hdrNames().filter(function (name) {
                    if (!q) return true;
                    const d = hdrDraft.get(gKey(name));
                    return name.toLowerCase().indexOf(q) !== -1 || (d && d.text.toLowerCase().indexOf(q) !== -1);
                });
            }

            function renderHdrList() {
                const list = document.getElementById('e1dHdrList');
                hdrNames().forEach(function (name) {
                    const key = gKey(name);
                    if (!hdrDraft.has(key)) hdrDraft.set(key, { orig: name, text: headerLabels[key] || name });
                });
                list.innerHTML = '';
                const shown = hdrVisible();
                if (!shown.length) list.innerHTML = '<div class="small text-muted p-2">No matching column.</div>';
                shown.forEach(function (name) {
                    const key = gKey(name);
                    const draft = hdrDraft.get(key);
                    const row = document.createElement('div');
                    row.className = 'e1d-hdrrow';
                    const orig = document.createElement('span');
                    orig.className = 'e1d-hdrorig';
                    orig.textContent = name;
                    orig.title = name;
                    const input = document.createElement('input');
                    input.type = 'text';
                    input.maxLength = 60;
                    input.className = 'form-control form-control-sm' + (draft.text !== name ? ' changed' : '');
                    input.value = draft.text;
                    input.addEventListener('input', function () {
                        draft.text = input.value;
                        input.classList.toggle('changed', draft.text.trim() !== name);
                    });
                    input.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') { e.preventDefault(); saveHdrNames(); }
                    });
                    const undo = document.createElement('button');
                    undo.type = 'button';
                    undo.className = 'e1d-hdrundo';
                    undo.title = 'Back to "' + name + '"';
                    undo.innerHTML = '<i class="fas fa-undo"></i>';
                    undo.addEventListener('click', function () {
                        draft.text = name;
                        input.value = name;
                        input.classList.remove('changed');
                    });
                    row.appendChild(orig);
                    row.appendChild(input);
                    row.appendChild(undo);
                    list.appendChild(row);
                });
            }

            function openHdrModal() {
                hdrDraft.clear();
                document.getElementById('e1dHdrSearch').value = '';
                document.getElementById('e1dHdrIntro').textContent = activeTab === ALL
                    ? 'Page columns. Open a category tab to also rename its item-specific columns.'
                    : 'Category: ' + catLabel(activeTab);
                document.getElementById('e1dHdrModal').hidden = false;
                renderHdrList();
                document.getElementById('e1dHdrSearch').focus();
            }

            function closeHdrModal() {
                document.getElementById('e1dHdrModal').hidden = true;
            }

            function redrawHeaders() {
                if (!table || !tableReady) return;
                syncSpecColumns(true);
                updateMissingBadges();
            }

            function saveHdrNames() {
                hdrDraft.forEach(function (d, key) {
                    const text = String(d.text || '').replace(/\s+/g, ' ').trim();
                    if (text === '' || text === d.orig) delete headerLabels[key];
                    else headerLabels[key] = text;
                });
                try { localStorage.setItem(E1_HDR_KEY, JSON.stringify(headerLabels)); } catch (e) {}
                closeHdrModal();
                redrawHeaders();
            }

            function resetHdrNames() {
                if (!Object.keys(headerLabels).length) return;
                if (!window.confirm('Put every column header back to its original name?')) return;
                headerLabels = {};
                try { localStorage.removeItem(E1_HDR_KEY); } catch (e) {}
                closeHdrModal();
                redrawHeaders();
            }

            // Pen button, always the last column and frozen on the right whatever the horizontal scroll.
            function editColumn() {
                return {
                    title: '', field: '_edit', width: 32, minWidth: 32, hozAlign: 'center', headerHozAlign: 'center',
                    headerSort: false, resizable: false, frozen: true, download: false, cssClass: 'e1d-edit-col',
                    headerTooltip: 'Edit this row',
                    titleFormatter: function () { return '<i class="fas fa-pen" title="Edit"></i>'; },
                    formatter: function () {
                        return '<button type="button" class="btn btn-sm btn-primary e1d-edit-btn" title="Edit this row"><i class="fas fa-pen"></i></button>';
                    },
                    cellClick: function (e, cell) {
                        if (e.target.closest('.e1d-edit-btn')) openEditModal(cell.getRow().getData());
                    },
                };
            }

            // ---- Copy row / paste: copy the shareable data of one row, paste it into the ticked rows (right click). ----
            // Data that belongs to one SKU is never copied: SKU, parent, item id, UPC, MPN, model, EAN, GTIN, ISBN, serial and part numbers.
            // The eBay title and the price are copied with the item specifics.
            const E1_CLIP_KEY = '{{ $ebayCfg['key'] }}_data_row_clip_v2';
            const E1_UNIQUE_KEYS = new Set(['sku', 'parent', 'itemid', 'upc', 'ean', 'gtin', 'isbn', 'mpn', 'model', 'modelnumber', 'modelname',
                'manufacturerpartnumber', 'partnumber', 'serialnumber', 'epid', 'ebaytitle', 'title', 'price', E1_TITLE_KEY, E1_PRICE_KEY]);
            let rowClip = null;
            let pasteBusy = false;
            try { rowClip = JSON.parse(localStorage.getItem(E1_CLIP_KEY) || 'null'); } catch (e) { rowClip = null; }
            if (!rowClip || !Array.isArray(rowClip.entries)) rowClip = null;

            function copyRowData(row) {
                const spec = row && row.specifics && !Array.isArray(row.specifics) ? row.specifics : {};
                const entries = [];
                Object.keys(spec).forEach(function (name) {
                    const value = String(spec[name] == null ? '' : spec[name]).trim();
                    if (value === '' || E1_UNIQUE_KEYS.has(gKey(name))) return;
                    entries.push({ name: name, value: value });
                });
                const title = String(row.ebay_title || '').trim();
                if (title !== '') entries.push({ name: E1_TITLE_NAME, value: title.slice(0, E1_TITLE_MAX) });
                const price = Number(row.ebay_price);
                if (row.ebay_price !== null && row.ebay_price !== '' && price > 0) entries.push({ name: E1_PRICE_NAME, value: price.toFixed(2) });
                const status = document.getElementById('e1dPullStatus');
                if (!entries.length) {
                    status.textContent = 'Nothing to copy from ' + row.sku + '.';
                    rowToast('Nothing copied from ' + row.sku + ': it has no item-specific values to share. Pick a row that shows data in its columns (SKU, ID, UPC, MPN and Model are never copied).', false);
                    return false;
                }
                rowClip = { sku: row.sku, entries: entries };
                try { localStorage.setItem(E1_CLIP_KEY, JSON.stringify(rowClip)); } catch (e) {}
                status.textContent = 'Copied ' + entries.length + ' values of ' + row.sku + '. Right click the rows to paste.';
                rowToast('Copied ' + entries.length + ' values of ' + row.sku + '. Tick the rows, right click one and choose Paste.', true);
                return true;
            }

            // A message that cannot be missed: shown at the bottom of the screen for a few seconds.
            let rowToastTimer = null;
            function rowToast(message, ok) {
                let box = document.getElementById('e1dToast');
                if (!box) {
                    box = document.createElement('div');
                    box.id = 'e1dToast';
                    box.style.cssText = 'position:fixed;left:50%;bottom:28px;transform:translateX(-50%);z-index:3000;max-width:min(560px,92vw);padding:10px 16px;border-radius:12px;color:#fff;font-size:13px;font-weight:600;box-shadow:0 10px 30px rgba(15,23,42,.3);';
                    document.body.appendChild(box);
                }
                box.style.background = ok ? '#16a34a' : '#dc2626';
                box.textContent = message;
                box.style.display = 'block';
                clearTimeout(rowToastTimer);
                rowToastTimer = setTimeout(function () { box.style.display = 'none'; }, ok ? 3500 : 7000);
            }

            function pasteTargets(clickedRow) {
                const selected = table && tableReady ? table.getSelectedData().filter(passesTab) : [];
                const base = selected.length ? selected : (clickedRow ? [clickedRow] : []);
                return base.filter(function (row) { return row.sku && (!rowClip || String(row.sku) !== String(rowClip.sku)); });
            }

            async function pasteRowData(targets) {
                if (!rowClip || pasteBusy || !targets.length) return;
                const entries = rowClip.entries;
                if (!window.confirm('Paste ' + entries.length + ' values copied from ' + rowClip.sku + ' into ' + targets.length + ' row' + (targets.length === 1 ? '' : 's') + '?\nSKU, item ID, UPC, MPN and model are not touched. The ' + E1_TITLE_NAME + ' and ' + E1_PRICE_NAME.toLowerCase() + ' are changed too. Nothing goes to ' + E1_SITE + ' until you press Push.')) return;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const skus = targets.map(function (row) { return row.sku; });
                const problems = [];
                const saved = [];
                let failed = 0;
                pasteBusy = true;
                for (let c = 0; c < entries.length; c++) {
                    jobShow('Pasting ' + rowClip.sku + ' into ' + targets.length + ' rows…', entries.length, saved.length, failed, true, problems);
                    try {
                        for (let i = 0; i < skus.length; i += 300) {
                            const res = await fetch('{{ $ebayCfg['base'] }}/edit-column', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({ column: entries[c].name, value: entries[c].value, skus: skus.slice(i, i + 300) }),
                            });
                            let json = {};
                            try { json = await res.json(); } catch (e) {}
                            if (!res.ok || json.success === false) throw new Error(json.message || 'Could not save');
                        }
                        saved.push(entries[c]);
                    } catch (e) {
                        failed++;
                        problems.push(entries[c].name + ': ' + (e.message || 'failed'));
                    }
                }
                if (saved.length) {
                    const bySku = new Map();
                    table.getRows().forEach(function (tRow) { bySku.set(String(tRow.getData().sku), tRow); });
                    table.blockRedraw();
                    try {
                        targets.forEach(function (row) {
                            const source = rows.find(function (r) { return String(r.sku) === String(row.sku); }) || row;
                            const spec = source.specifics && !Array.isArray(source.specifics) ? source.specifics : {};
                            const patch = {};
                            saved.forEach(function (entry) {
                                const page = pagePatch(entry.name, entry.value);
                                if (page) {
                                    Object.assign(patch, page);
                                    return;
                                }
                                const existing = Object.keys(spec).find(function (k) { return gKey(k) === gKey(entry.name); });
                                spec[existing || entry.name] = entry.value;
                                patch[specKey(entry.name)] = entry.value;
                            });
                            patch.specifics = spec;
                            Object.assign(source, patch);
                            const tRow = bySku.get(String(row.sku));
                            if (tRow) tRow.update(patch);
                        });
                    } finally {
                        table.restoreRedraw();
                    }
                }
                pasteBusy = false;
                jobShow('Paste finished: ' + saved.length + ' of ' + entries.length + ' values into ' + targets.length + ' rows', entries.length, saved.length, failed, false, problems);
                rowToast('Pasted ' + saved.length + ' of ' + entries.length + ' values into ' + targets.length + ' row' + (targets.length === 1 ? '' : 's') + (failed ? ', ' + failed + ' failed' : '') + '.', failed === 0);
                refreshAll();
            }

            // Copy button, just before the pen. Frozen on the right with it.
            function copyColumn() {
                return {
                    title: '', field: '_copy', width: 32, minWidth: 32, hozAlign: 'center', headerHozAlign: 'center',
                    headerSort: false, resizable: false, frozen: true, download: false, cssClass: 'e1d-edit-col',
                    headerTooltip: 'Copy this row (not SKU, ID or UPC). Right click rows to paste.',
                    titleFormatter: function () { return '<i class="far fa-copy" title="Copy row"></i>'; },
                    formatter: function () {
                        return '<button type="button" class="btn btn-sm btn-outline-secondary e1d-edit-btn e1d-rowcopy-btn" title="Copy this row. Right click the rows to paste it."><i class="far fa-copy"></i></button>';
                    },
                    cellClick: function (e, cell) {
                        const btn = e.target.closest('.e1d-rowcopy-btn');
                        if (!btn) return;
                        const ok = copyRowData(cell.getRow().getData());
                        const icon = btn.querySelector('i');
                        icon.className = ok ? 'fas fa-check' : 'fas fa-times';
                        setTimeout(function () { icon.className = 'far fa-copy'; }, 1200);
                    },
                };
            }

            // Right click on a row: paste the copied data into the ticked rows (or the clicked row when none is ticked).
            function rowMenu(e, component) {
                const clicked = component.getData();
                const targets = pasteTargets(clicked);
                const items = [];
                items.push({
                    label: rowClip
                        ? '<i class="fas fa-paste"></i> Paste ' + rowClip.entries.length + ' values from ' + esc(rowClip.sku) + ' into ' + targets.length + ' row' + (targets.length === 1 ? '' : 's')
                        : '<i class="fas fa-paste"></i> Paste (copy a row first with the copy button)',
                    disabled: !rowClip || !targets.length || pasteBusy,
                    action: function () { pasteRowData(targets); },
                });
                items.push({
                    label: '<i class="far fa-copy"></i> Copy data of ' + esc(clicked.sku),
                    action: function () { copyRowData(clicked); },
                });
                return items;
            }

            // The column heads of the channel: Temu renames some heads (Goods ID, Product name, Base price ...) and hides those it has no figure for.
            function baseColumns() {
                return baseColumnDefs().filter(function (col) {
                    if (col.field === 'browse_category' && !E1_AMAZON) return false;
                    if (String(col.field || '').indexOf('dw_') === 0 && !E1_DIMWT) return false;
                    return !(col.field && E1_COL_HIDE.indexOf(col.field) !== -1);
                }).map(function (col) {
                    if (col.field && E1_COL_TITLES[col.field]) col.title = E1_COL_TITLES[col.field];
                    return col;
                });
            }

            function baseColumnDefs() {
                return [
                        {
                            formatter: 'rowSelection', titleFormatter: 'rowSelection', titleFormatterParams: { rowRange: 'active' },
                            hozAlign: 'center', headerHozAlign: 'center', headerSort: false, resizable: false,
                            width: 44, minWidth: 44, frozen: true, download: false, cssClass: 'e1d-select-col',
                        },
                        // The select box and SKU stay side by side on the left while scrolling; Parent follows them.
                        {
                            title: 'SKU', field: 'sku', hozAlign: 'left', minWidth: 110, frozen: true,
                            formatter: function (cell) {
                                const v = String(cell.getValue() || '').trim();
                                if (!v) return '<span class="e1d-muted">—</span>';
                                return '<span class="e1d-copy" title="Copy SKU"><i class="far fa-copy"></i></span><strong>' + esc(v) + '</strong>';
                            },
                            cellClick: copyCellClick,
                        },
                        { title: 'Parent', field: 'parent', hozAlign: 'left', formatter: textFormatter },
                        { title: 'INV', field: 'inv', formatter: numberFormatter(0) },
                        { title: 'Sold L30', field: 'sold_l30', formatter: numberFormatter(0) },
                        {
                            title: 'REQ/NRL', field: 'nr_req', 
                            headerTooltip: 'Click a value to change it. Saved to the same data as the Listing eBay page.',
                            editor: 'list',
                            editorParams: { values: { REQ: 'REQ', NR: 'NRL' }, autocomplete: false, listOnEmpty: true, clearable: false },
                            formatter: function (cell) {
                                return cell.getValue() === 'NR'
                                    ? '<span class="e1d-dot red" title="NRL"></span>'
                                    : '<span class="e1d-dot green" title="REQ"></span>';
                            },
                            cellEdited: function (cell) { saveNrReq(cell); },
                        },
                        {
                            title: 'Listed', field: 'listed', 
                            sorter: function (a, b, aRow, bRow) {
                                const rank = function (d) { return d.listed === 'Listed' ? 2 : (d.listed === 'Created' ? 1 : 0); };
                                return rank(aRow.getData()) - rank(bRow.getData());
                            },
                            formatter: function (cell) {
                                const d = cell.getRow().getData();
                                if (d.listed === 'Listed') return '<i class="fas fa-check-square e1d-tick green" title="Listed"></i>';
                                if (d.listed === 'Created') return '<span class="e1d-pill amber">Created</span>';
                                return '<i class="fas fa-times e1d-tick red" title="Missing L"></i>';
                            },
                        },
                        {
                            title: 'Item ID', field: 'item_id', 
                            formatter: function (cell) {
                                const id = String(cell.getValue() || '').trim();
                                if (!id) return '<span class="e1d-muted">—</span>';
                                const d = cell.getRow().getData();
                                const href = /^https?:/i.test(d.buyer_link || '') ? d.buyer_link : (E1_ITEM_URL ? E1_ITEM_URL + encodeURIComponent(id) + E1_ITEM_URL_SUFFIX : '');
                                if (!href) return esc(id);
                                return '<a href="' + esc(href) + '" target="_blank" rel="noopener">' + esc(id) + '</a>';
                            },
                        },
                        { title: 'Status', field: 'listing_status',  formatter: textFormatter },
                        {
                            title: 'eBay title', field: 'ebay_title', 
                            formatter: function (cell) {
                                const v = String(cell.getValue() || '').trim();
                                if (!v) return '<span class="e1d-muted">—</span>';
                                const shown = v.length > 80 ? v.slice(0, 80).trimEnd() + '…' : v;
                                return '<span class="e1d-copy" title="Copy title"><i class="far fa-copy"></i></span>'
                                    + '<span class="e1d-title-text" title="' + esc(v) + '">' + esc(shown) + '</span>';
                            },
                            cellClick: copyCellClick,
                        },
                        { title: 'Price', field: 'ebay_price', formatter: numberFormatter(2) },
                        { title: 'Stock', field: 'ebay_stock', formatter: numberFormatter(0) },
                        { title: 'L7', field: 'ebay_l7', formatter: numberFormatter(0) },
                        { title: 'L30', field: 'ebay_l30', formatter: numberFormatter(0) },
                        { title: 'L60', field: 'ebay_l60', formatter: numberFormatter(0) },
                        { title: 'Views', field: 'views', formatter: numberFormatter(0) },
                        { title: 'L7 Views', field: 'l7_views', formatter: numberFormatter(0) },
                        { title: 'L1 Views', field: 'l1_views', formatter: numberFormatter(0) },
                        { title: 'Organic Clicks', field: 'organic_clicks', formatter: numberFormatter(0) },
                        { title: 'Reason', field: 'inactive_reason',  formatter: textFormatter },
                        { title: 'Report date', field: 'report_date',  formatter: textFormatter },
                        { title: 'Category', field: 'category',  formatter: textFormatter },
                        // Amz Data: the breadcrumb on the Amazon product page. The product type above is what the tabs follow.
                        {
                            title: 'Amazon category', field: 'browse_category', minWidth: 170,
                            formatter: function (cell) {
                                const v = String(cell.getValue() || '').trim();
                                if (!v) return '<span class="e1d-muted">—</span>';
                                const leaf = v.split(' › ').pop();
                                return '<span title="' + esc(v) + '">' + esc(leaf) + '</span>';
                            },
                        },
                        // Item weight and size from Dim/Wt Master (the values Push Dim/Wt sends to the marketplace).
                        { title: 'Item Wt (lb)', field: 'dw_wt', hozAlign: 'right', headerTooltip: 'Item weight GW (lb) from Dim/Wt Master', formatter: numberFormatter(2) },
                        { title: 'Item L (in)', field: 'dw_l', hozAlign: 'right', headerTooltip: 'Item length (in) from Dim/Wt Master', formatter: numberFormatter(2) },
                        { title: 'Item W (in)', field: 'dw_w', hozAlign: 'right', headerTooltip: 'Item width (in) from Dim/Wt Master', formatter: numberFormatter(2) },
                        { title: 'Item H (in)', field: 'dw_h', hozAlign: 'right', headerTooltip: 'Item height (in) from Dim/Wt Master', formatter: numberFormatter(2) },
                        {
                            title: 'Dim/Wt sync', field: 'dw_state', headerTooltip: 'Whether the Dim/Wt Master weight and size were sent to ' + E1_LABEL,
                            formatter: function (cell) {
                                const s = String(cell.getValue() || '');
                                if (s === 'synced') return '<span class="e1d-pill green" title="Sent and unchanged since">Synced</span>';
                                if (s === 'changed') return '<span class="e1d-pill red" title="Dim/Wt Master changed since it was sent">Changed</span>';
                                if (s === 'pending') return '<span class="e1d-pill amber" title="Not sent yet">Not sent</span>';
                                return '<span class="e1d-muted" title="No weight or size in Dim/Wt Master">—</span>';
                            },
                        },
                ];
            }

            // ---- Excel-like cells: click selects a cell, Shift+click / Shift+arrows / drag select a block,
            // Ctrl+C copies it (tab separated, so it pastes into Excel), Ctrl+V pastes into the selected cell(s). ----
            // Cells the page fills by itself are locked; a channel that keeps the marketplace's own values (Temu, Amazon, ...) does
            // not fill Durability Guarantee / Manufacturer / Condition / Country, so those stay editable there (fixed_fills from the server).
            let csFixed = { always: true, missing: true };
            const CS_LOCKED_ALWAYS = new Set(['brand', 'durabilityguarantee', 'mpn', 'model', 'upc']);
            const CS_LOCKED_MISSING = new Set(['manufacturer', 'condition', 'countryoforigin']);
            function csIsLocked(key, missing) {
                if (key === 'durabilityguarantee') return csFixed.always;
                if (CS_LOCKED_ALWAYS.has(key)) return true;
                return missing && csFixed.missing && CS_LOCKED_MISSING.has(key);
            }
            let cellSel = null; // { a: {sku, field} anchor, f: {sku, field} moving end }
            let cellDrag = false;
            let cellBusy = false;
            let cellKeep = false;
            let cellHold = 0; // until this time, a refresh does not clear the selection

            function csColumns() {
                if (!table || !tableReady) return [];
                return table.getColumns().filter(function (col) {
                    const f = col.getField();
                    return f && f.charAt(0) !== '_' && col.isVisible();
                });
            }

            function csIndex() {
                const rowList = table.getRows('display').filter(function (r) { return r.getData && r.getData() && r.getData().sku !== undefined; });
                const cols = csColumns();
                const rIdx = new Map();
                rowList.forEach(function (r, i) { rIdx.set(String(r.getData().sku), i); });
                const cIdx = new Map();
                cols.forEach(function (c, i) { cIdx.set(c.getField(), i); });
                return { rowList: rowList, cols: cols, rIdx: rIdx, cIdx: cIdx };
            }

            function csBounds(ix) {
                if (!cellSel) return null;
                const ar = ix.rIdx.get(cellSel.a.sku), fr = ix.rIdx.get(cellSel.f.sku);
                const ac = ix.cIdx.get(cellSel.a.field), fc = ix.cIdx.get(cellSel.f.field);
                if (ar === undefined || fr === undefined || ac === undefined || fc === undefined) return null;
                return { r1: Math.min(ar, fr), r2: Math.max(ar, fr), c1: Math.min(ac, fc), c2: Math.max(ac, fc), ar: ar, ac: ac, fr: fr, fc: fc };
            }

            function csPaint() {
                if (!table || !tableReady) return;
                table.element.querySelectorAll('.e1d-cell-sel').forEach(function (el) { el.classList.remove('e1d-cell-sel', 'e1d-cell-act'); });
                if (!cellSel) return;
                const ix = csIndex();
                const b = csBounds(ix);
                if (!b) { cellSel = null; return; }
                table.getRows('visible').forEach(function (row) {
                    const i = ix.rIdx.get(String(row.getData().sku));
                    if (i === undefined || i < b.r1 || i > b.r2) return;
                    for (let c = b.c1; c <= b.c2; c++) {
                        const cell = row.getCell(ix.cols[c].getField());
                        if (!cell) continue;
                        const el = cell.getElement();
                        el.classList.add('e1d-cell-sel');
                        if (i === b.ar && c === b.ac) el.classList.add('e1d-cell-act');
                    }
                });
            }

            function csClear() {
                if (cellKeep || Date.now() < cellHold) return;
                if (!cellSel) return;
                cellSel = null;
                csPaint();
            }

            function csCellPoint(cell) {
                const field = cell.getField();
                const sku = cell.getRow().getData().sku;
                if (!field || field.charAt(0) === '_' || sku === undefined || sku === null || sku === '') return null;
                return { sku: String(sku), field: field };
            }

            function csDown(e, cell) {
                if (e.button !== 0) return;
                const pt = csCellPoint(cell);
                if (!pt) return;
                if (e.shiftKey && cellSel) {
                    cellSel.f = pt;
                    e.preventDefault();
                } else {
                    cellSel = { a: pt, f: pt };
                }
                cellDrag = true;
                csPaint();
            }

            function csEnter(e, cell) {
                if (!cellDrag || !cellSel) return;
                if (!(e.buttons & 1)) { cellDrag = false; return; }
                const pt = csCellPoint(cell);
                if (!pt || (pt.sku === cellSel.f.sku && pt.field === cellSel.f.field)) return;
                cellSel.f = pt;
                csPaint();
            }

            // Keys and paste are left to inputs, the list editor and open side panels.
            function csBlocked(e) {
                const t = e.target;
                if (document.querySelector('.e1d-modal:not([hidden])')) return true;
                if (t && t.closest && t.closest('input, textarea, select, [contenteditable="true"], .tabulator-edit-list, .tabulator-editing')) return true;
                return false;
            }

            function csCellText(data, col) {
                const f = col.getField();
                let v = data[f];
                if (v === null || v === undefined || typeof v === 'object') return '';
                if (f === 'nr_req') return v === 'NR' ? 'NRL' : String(v);
                v = String(v);
                if (/[\t\r\n"]/.test(v)) v = '"' + v.replace(/"/g, '""') + '"';
                return v;
            }

            function csWriteClipboard(text) {
                const fallback = function () {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0;';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy'); } catch (e) {}
                    ta.remove();
                };
                if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).catch(fallback);
                else fallback();
            }

            function csCopy() {
                if (!table || !tableReady) return;
                const ix = csIndex();
                const b = csBounds(ix);
                if (!b) return;
                const lines = [];
                for (let r = b.r1; r <= b.r2; r++) {
                    const data = ix.rowList[r].getData();
                    const vals = [];
                    for (let c = b.c1; c <= b.c2; c++) vals.push(csCellText(data, ix.cols[c]));
                    lines.push(vals.join('\t'));
                }
                csWriteClipboard(lines.join('\n'));
                const count = (b.r2 - b.r1 + 1) * (b.c2 - b.c1 + 1);
                rowToast('Copied ' + count + ' cell' + (count === 1 ? '' : 's') + '.', true);
            }

            function csParse(text) {
                const out = [];
                let row = [], cur = '', q = false;
                text = String(text).replace(/\r\n?/g, '\n');
                for (let i = 0; i < text.length; i++) {
                    const ch = text.charAt(i);
                    if (q) {
                        if (ch === '"') {
                            if (text.charAt(i + 1) === '"') { cur += '"'; i++; } else q = false;
                        } else cur += ch;
                    } else if (ch === '"' && cur === '') q = true;
                    else if (ch === '\t') { row.push(cur); cur = ''; }
                    else if (ch === '\n') { row.push(cur); out.push(row); row = []; cur = ''; }
                    else cur += ch;
                }
                row.push(cur);
                out.push(row);
                // Excel ends what it copies with a line break: that is not an extra row.
                if (out.length > 1 && out[out.length - 1].length === 1 && out[out.length - 1][0] === '') out.pop();
                return out;
            }

            // What one pasted value does to one cell: an edit, or why it is skipped.
            function csEditFor(data, col, raw) {
                const field = col.getField();
                const def = col.getDefinition ? col.getDefinition() : {};
                const value = String(raw === null || raw === undefined ? '' : raw).trim();
                if (field === 'nr_req') {
                    const v = value.toUpperCase();
                    if (v === 'NR' || v === 'NRL') return { kind: 'nr', value: 'NR' };
                    if (v === 'REQ') return { kind: 'nr', value: 'REQ' };
                    return { skip: 'blank' };
                }
                if (field === 'ebay_title') {
                    if (!value) return { skip: 'blank' };
                    if (value.length > E1_TITLE_MAX) return { skip: 'long' };
                    return { kind: 'col', column: E1_TITLE_NAME, value: value };
                }
                if (field === 'ebay_price') {
                    const n = parseFloat(value.replace(/[,$\s]/g, ''));
                    if (isNaN(n) || n < 0.01 || n > 100000) return { skip: 'blank' };
                    return { kind: 'col', column: E1_PRICE_NAME, value: n.toFixed(2) };
                }
                if (def && def.specName) {
                    if (!value) return { skip: 'blank' };
                    const key = gKey(def.specName);
                    const missing = ['Listed', 'Created'].indexOf(String(data.listed)) === -1;
                    if (csIsLocked(key, missing)) return { skip: 'locked' };
                    return { kind: 'col', column: def.specName, value: value };
                }
                return { skip: 'readonly' };
            }

            async function csPaste(text) {
                if (cellBusy || !table || !tableReady) return;
                const grid = csParse(text);
                const ix = csIndex();
                const b = csBounds(ix);
                if (!b || !grid.length) return;
                const single = grid.length === 1 && grid[0].length === 1;
                const targets = [];
                let region = null;
                if (single && (b.r1 !== b.r2 || b.c1 !== b.c2)) {
                    for (let r = b.r1; r <= b.r2; r++) for (let c = b.c1; c <= b.c2; c++) targets.push({ r: r, c: c, v: grid[0][0] });
                } else {
                    let r2 = b.r1, c2 = b.c1;
                    grid.forEach(function (line, i) {
                        line.forEach(function (v, j) {
                            const r = b.r1 + i, c = b.c1 + j;
                            if (r >= ix.rowList.length || c >= ix.cols.length) return;
                            targets.push({ r: r, c: c, v: v });
                            r2 = Math.max(r2, r);
                            c2 = Math.max(c2, c);
                        });
                    });
                    region = { r2: r2, c2: c2 };
                }

                const skipped = { blank: 0, locked: 0, readonly: 0, long: 0 };
                const groups = new Map(); // column|value -> { kind, column, value, skus }
                const nrBySku = new Map();
                let cells = 0;
                targets.forEach(function (t) {
                    const data = ix.rowList[t.r].getData();
                    const edit = csEditFor(data, ix.cols[t.c], t.v);
                    if (edit.skip) { skipped[edit.skip]++; return; }
                    cells++;
                    const sku = String(data.sku);
                    if (edit.kind === 'nr') { nrBySku.set(sku, edit.value); return; }
                    const key = edit.column + '\u0001' + edit.value;
                    if (!groups.has(key)) groups.set(key, { column: edit.column, value: edit.value, skus: [] });
                    groups.get(key).skus.push(sku);
                });
                const skippedTotal = skipped.blank + skipped.locked + skipped.readonly + skipped.long;
                const skippedText = function () {
                    const parts = [];
                    if (skipped.readonly) parts.push(skipped.readonly + ' read-only');
                    if (skipped.locked) parts.push(skipped.locked + ' fixed (autofill) value');
                    if (skipped.long) parts.push(skipped.long + ' title over ' + E1_TITLE_MAX + ' characters');
                    if (skipped.blank) parts.push(skipped.blank + ' blank / not valid');
                    return parts.join(', ');
                };
                if (!cells) {
                    rowToast('Nothing pasted' + (skippedTotal ? ' (' + skippedText() + ').' : '.'), false);
                    return;
                }
                if (cells > 100 && !window.confirm('Paste into ' + cells + ' cells?')) return;

                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const post = async function (url, body) {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify(body),
                    });
                    let json = {};
                    try { json = await res.json(); } catch (e) {}
                    if (!res.ok || json.success === false) throw new Error(json.message || 'Could not save');
                    return json;
                };
                const jobs = [];
                groups.forEach(function (g) {
                    for (let i = 0; i < g.skus.length; i += 300) jobs.push({ kind: 'col', column: g.column, value: g.value, skus: g.skus.slice(i, i + 300) });
                });
                nrBySku.forEach(function (value, sku) { jobs.push({ kind: 'nr', value: value, skus: [sku] }); });

                const status = document.getElementById('e1dPullStatus');
                const done = [];
                let failure = '';
                cellBusy = true;
                try {
                    for (let i = 0; i < jobs.length; i++) {
                        const job = jobs[i];
                        if (jobs.length > 1) status.textContent = 'Pasting ' + (i + 1) + ' / ' + jobs.length + '…';
                        if (job.kind === 'nr') await post('{{ $ebayCfg['base'] }}/nr-req', { sku: job.skus[0], nr_req: job.value });
                        else await post('{{ $ebayCfg['base'] }}/edit-column', { column: job.column, value: job.value, skus: job.skus });
                        done.push(job);
                    }
                } catch (e) {
                    failure = e.message || 'Could not save';
                }
                cellBusy = false;

                if (done.length) {
                    const rowBySku = new Map();
                    rows.forEach(function (r) { rowBySku.set(String(r.sku), r); });
                    const tableBySku = new Map();
                    table.getRows().forEach(function (tRow) { tableBySku.set(String(tRow.getData().sku), tRow); });
                    table.blockRedraw();
                    try {
                        done.forEach(function (job) {
                            job.skus.forEach(function (sku) {
                                const source = rowBySku.get(sku);
                                const tRow = tableBySku.get(sku);
                                const data = tRow ? tRow.getData() : source;
                                if (!data) return;
                                let patch;
                                if (job.kind === 'nr') {
                                    patch = { nr_req: job.value };
                                } else {
                                    patch = pagePatch(job.column, job.value);
                                    if (!patch) {
                                        const spec = data.specifics && !Array.isArray(data.specifics) ? data.specifics : {};
                                        const existing = Object.keys(spec).find(function (k) { return gKey(k) === gKey(job.column); });
                                        spec[existing || job.column] = job.value;
                                        patch = { specifics: spec };
                                        patch[specKey(job.column)] = job.value;
                                        patch.push_cols = addPushCol(data, existing || job.column);
                                    }
                                }
                                autoSeen.delete(sku);
                                if (source) Object.assign(source, patch);
                                if (tRow) tRow.update(patch);
                            });
                        });
                    } finally {
                        table.restoreRedraw();
                    }
                    // Keep the selection through the refresh, like Excel. A pasted block stays selected.
                    if (region) {
                        const last = ix.rowList[region.r2].getData().sku;
                        cellSel = { a: { sku: String(ix.rowList[b.r1].getData().sku), field: ix.cols[b.c1].getField() }, f: { sku: String(last), field: ix.cols[region.c2].getField() } };
                    }
                    cellKeep = true;
                    try { refreshAll(true); } finally { cellKeep = false; }
                    csPaint();
                    autoPushSoon();
                }
                if (failure) {
                    rowToast('Pasted ' + done.length + ' of ' + jobs.length + ' changes, then it stopped: ' + failure, false);
                } else {
                    status.textContent = 'Pasted ' + cells + ' cell' + (cells === 1 ? '' : 's') + '.';
                    rowToast('Pasted ' + cells + ' cell' + (cells === 1 ? '' : 's') + (skippedTotal ? ' · skipped ' + skippedText() : '') + '.', true);
                }
            }

            function csMove(e) {
                const ix = csIndex();
                const b = csBounds(ix);
                if (!b) return;
                let r = b.fr, c = b.fc;
                if (e.key === 'ArrowUp') r--;
                else if (e.key === 'ArrowDown') r++;
                else if (e.key === 'ArrowLeft') c--;
                else if (e.key === 'ArrowRight') c++;
                r = Math.max(0, Math.min(ix.rowList.length - 1, r));
                c = Math.max(0, Math.min(ix.cols.length - 1, c));
                const pt = { sku: String(ix.rowList[r].getData().sku), field: ix.cols[c].getField() };
                if (e.shiftKey) cellSel.f = pt;
                else cellSel = { a: pt, f: pt };
                csPaint();
                try { table.scrollToRow(ix.rowList[r], 'nearest', false).catch(function () {}); } catch (err) {}
                try { table.scrollToColumn(pt.field, 'nearest', false).catch(function () {}); } catch (err) {}
            }

            // Double click a cell to type into it. Enter / Tab / click away saves, Escape cancels. The value goes through
            // the same save path as a paste, so fixed (autofill) cells, the 80 character title limit and the price range apply.
            function csStartEdit(e, cell) {
                if (cellBusy || !table || !tableReady) return;
                const pt = csCellPoint(cell);
                if (!pt) return;
                const field = cell.getField();
                if (field === 'nr_req') return; // has its own dropdown editor
                const el = cell.getElement();
                if (!el || el.querySelector('.e1d-inline-edit')) return;
                const data = cell.getRow().getData();
                const probe = csEditFor(data, cell.getColumn(), '1');
                if (probe.skip === 'locked') { rowToast('This value is filled in automatically and cannot be edited.', false); return; }
                if (probe.skip === 'readonly') { rowToast('This column is read-only.', false); return; }
                const raw = data[field];
                const current = raw === null || raw === undefined || typeof raw === 'object' ? '' : String(raw);
                const saved = el.innerHTML;
                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'e1d-inline-edit';
                input.value = current;
                input.style.cssText = 'width:100%;height:100%;min-height:24px;box-sizing:border-box;border:2px solid #2563eb;border-radius:2px;padding:0 4px;font:inherit;background:#fff;color:#111;outline:none;';
                el.innerHTML = '';
                el.appendChild(input);
                let finished = false;
                const finish = function (commit) {
                    if (finished) return;
                    finished = true;
                    const value = input.value.trim();
                    input.remove();
                    el.innerHTML = saved;
                    if (!commit || value === current.trim()) return;
                    cellSel = { a: pt, f: pt };
                    csPaint();
                    csPaste(value);
                };
                input.addEventListener('keydown', function (ev) {
                    ev.stopPropagation();
                    if (ev.key === 'Enter' || ev.key === 'Tab') { ev.preventDefault(); finish(true); }
                    else if (ev.key === 'Escape') { ev.preventDefault(); finish(false); }
                });
                input.addEventListener('mousedown', function (ev) { ev.stopPropagation(); });
                input.addEventListener('dblclick', function (ev) { ev.stopPropagation(); });
                input.addEventListener('blur', function () { finish(true); });
                setTimeout(function () { input.focus(); input.select(); }, 0);
            }

            function csBind() {
                table.on('cellDblClick', csStartEdit);
                table.on('cellMouseDown', csDown);
                table.on('cellMouseEnter', csEnter);
                table.on('renderComplete', csPaint);
                table.on('scrollVertical', csPaint);
                table.on('pageLoaded', csClear);
                table.on('dataSorted', csClear);
                table.on('dataFiltered', csClear);
            }

            function csBindDocument() {
                document.addEventListener('mouseup', function () { cellDrag = false; });
                document.addEventListener('mousedown', function (e) {
                    if (!cellSel || !table) return;
                    if (e.target.closest && e.target.closest('#ebay1-data-table, .tabulator-menu, .e1d-modal, .e1d-fmt')) return;
                    csClear();
                });
                document.addEventListener('keydown', function (e) {
                    if (!cellSel || cellBusy || csBlocked(e)) return;
                    const mod = e.ctrlKey || e.metaKey;
                    const key = String(e.key || '');
                    if (mod && key.toLowerCase() === 'c') {
                        if (window.getSelection && String(window.getSelection()).trim() !== '') return;
                        e.preventDefault();
                        csCopy();
                    } else if (mod && key.toLowerCase() === 'a') {
                        const ix = csIndex();
                        if (!ix.rowList.length || !ix.cols.length) return;
                        e.preventDefault();
                        cellSel = {
                            a: { sku: String(ix.rowList[0].getData().sku), field: ix.cols[0].getField() },
                            f: { sku: String(ix.rowList[ix.rowList.length - 1].getData().sku), field: ix.cols[ix.cols.length - 1].getField() },
                        };
                        csPaint();
                    } else if (!mod && key === 'Escape') {
                        csClear();
                    } else if (!mod && /^Arrow(Up|Down|Left|Right)$/.test(key)) {
                        e.preventDefault();
                        csMove(e);
                    }
                });
                document.addEventListener('paste', function (e) {
                    if (!cellSel || cellBusy || csBlocked(e)) return;
                    const text = e.clipboardData ? e.clipboardData.getData('text/plain') : '';
                    if (text === '' || text === null || text === undefined) return;
                    e.preventDefault();
                    csPaste(text);
                });
            }

            // ---- Cell colours: text colour and fill of the selected cells (one or many), like Excel. Saved for everyone. ----
            let cellStyles = {}; // SKU key -> field -> [text colour, fill]
            const E1_PAL = [
                ['#c00000', '#ff0000', '#ffc000', '#ffff00', '#92d050', '#00b050', '#00b0f0', '#0070c0', '#002060', '#7030a0'],
                ['#000000', '#262626', '#404040', '#595959', '#7f7f7f', '#a6a6a6', '#bfbfbf', '#d9d9d9', '#f2f2f2', '#ffffff'],
                ['#ffc7ce', '#ffeb9c', '#c6efce', '#ddebf7', '#e4dfec', '#fce4d6', '#fff2cc', '#e2efda', '#d9e1f2', '#ededed'],
            ];
            const fmtLast = { color: '#ff0000', bg: '#ffff00' };
            try {
                fmtLast.color = localStorage.getItem('{{ $ebayCfg['key'] }}_fmt_color') || fmtLast.color;
                fmtLast.bg = localStorage.getItem('{{ $ebayCfg['key'] }}_fmt_bg') || fmtLast.bg;
            } catch (e) {}
            let palMode = 'color';

            function styleKey(sku) {
                return String(sku === null || sku === undefined ? '' : sku).replace(/\u00a0/g, ' ').trim().toUpperCase();
            }

            // Puts the saved colours of one row on its cells (CSS variables, so selection and hover keep working).
            function styleRow(row) {
                const st = cellStyles[styleKey(row.getData().sku)] || null;
                row.getCells().forEach(function (cell) {
                    const f = cell.getField();
                    const el = cell.getElement();
                    if (!el) return;
                    const s = st && f ? st[f] : null;
                    if (s && s[0]) { el.style.setProperty('--e1d-fg', s[0]); el.classList.add('e1d-fg'); }
                    else { el.style.removeProperty('--e1d-fg'); el.classList.remove('e1d-fg'); }
                    if (s && s[1]) { el.style.setProperty('--e1d-bg', s[1]); el.classList.add('e1d-bg'); }
                    else { el.style.removeProperty('--e1d-bg'); el.classList.remove('e1d-bg'); }
                });
            }

            function restyleVisible() {
                if (!table || !tableReady) return;
                table.getRows('visible').forEach(styleRow);
            }

            // patch: { color: '#rrggbb' | null } and/or { bg: '#rrggbb' | null }. null = back to the default colour.
            async function applyCellStyle(patch) {
                if (!table || !tableReady) return;
                const ix = csIndex();
                const b = csBounds(ix);
                if (!b) { rowToast('Select the cells first, then pick a colour.', false); return; }
                const cells = [];
                for (let r = b.r1; r <= b.r2; r++) {
                    const sku = String(ix.rowList[r].getData().sku);
                    for (let c = b.c1; c <= b.c2; c++) cells.push({ sku: sku, field: ix.cols[c].getField() });
                }
                cells.forEach(function (cell) {
                    const k = styleKey(cell.sku);
                    const cur = (cellStyles[k] && cellStyles[k][cell.field]) || [null, null];
                    const next = [
                        Object.prototype.hasOwnProperty.call(patch, 'color') ? patch.color : cur[0],
                        Object.prototype.hasOwnProperty.call(patch, 'bg') ? patch.bg : cur[1],
                    ];
                    if (!next[0] && !next[1]) {
                        if (cellStyles[k]) {
                            delete cellStyles[k][cell.field];
                            if (!Object.keys(cellStyles[k]).length) delete cellStyles[k];
                        }
                    } else {
                        (cellStyles[k] = cellStyles[k] || {})[cell.field] = next;
                    }
                });
                restyleVisible();
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                try {
                    for (let i = 0; i < cells.length; i += 1500) {
                        const res = await fetch('{{ $ebayCfg['base'] }}/cell-styles', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify(Object.assign({ cells: cells.slice(i, i + 1500) }, patch)),
                        });
                        let json = {};
                        try { json = await res.json(); } catch (e) {}
                        if (!res.ok || json.success === false) throw new Error(json.message || 'Could not save');
                    }
                    rowToast('Colour applied to ' + cells.length + ' cell' + (cells.length === 1 ? '' : 's') + '.', true);
                } catch (e) {
                    rowToast('Could not save the colour: ' + (e.message || 'failed'), false);
                    loadData();
                }
            }

            function renderFmtSwatches() {
                document.getElementById('e1dTxtSwatch').style.background = fmtLast.color;
                document.getElementById('e1dBgSwatch').style.background = fmtLast.bg;
            }

            function closePalette() {
                const pal = document.getElementById('e1dPal');
                if (pal) pal.style.display = 'none';
            }

            function pickColour(mode, value) {
                if (value) {
                    fmtLast[mode] = value;
                    try { localStorage.setItem(mode === 'color' ? '{{ $ebayCfg['key'] }}_fmt_color' : '{{ $ebayCfg['key'] }}_fmt_bg', value); } catch (e) {}
                    renderFmtSwatches();
                }
                closePalette();
                applyCellStyle(mode === 'color' ? { color: value || null } : { bg: value || null });
            }

            function openPalette(mode, anchor) {
                let pal = document.getElementById('e1dPal');
                if (pal && pal.style.display === 'block' && palMode === mode) { closePalette(); return; }
                palMode = mode;
                if (!pal) {
                    pal = document.createElement('div');
                    pal.id = 'e1dPal';
                    pal.className = 'e1d-fmt';
                    document.body.appendChild(pal);
                    pal.addEventListener('click', function (e) {
                        const sw = e.target.closest('[data-c]');
                        if (sw) { pickColour(palMode, sw.getAttribute('data-c')); return; }
                        if (e.target.closest('[data-none]')) { pickColour(palMode, null); return; }
                        if (e.target.closest('[data-clear]')) { closePalette(); applyCellStyle({ color: null, bg: null }); }
                    });
                    pal.addEventListener('change', function (e) {
                        if (e.target.matches('input[type="color"]')) pickColour(palMode, e.target.value);
                    });
                }
                const isText = mode === 'color';
                pal.innerHTML = '<div class="e1d-pal-title">' + (isText ? 'Text colour' : 'Cell fill') + ' · selected cells</div>'
                    + '<button type="button" class="e1d-pal-btn" data-none="1">' + (isText ? 'Automatic (default text colour)' : 'No Fill (default background)') + '</button>'
                    + E1_PAL.map(function (line) {
                        return '<div class="e1d-pal-grid">' + line.map(function (c) { return '<button type="button" class="e1d-sw" data-c="' + c + '" style="background:' + c + '" title="' + c + '"></button>'; }).join('') + '</div>';
                    }).join('')
                    + '<div class="e1d-pal-foot"><label class="mb-0">More colours <input type="color" value="' + (isText ? fmtLast.color : fmtLast.bg) + '"></label>'
                    + '<button type="button" class="e1d-pal-btn mb-0" style="width:auto;margin-left:auto" data-clear="1">Clear formatting</button></div>';
                const rect = anchor.getBoundingClientRect();
                pal.style.display = 'block';
                pal.style.left = Math.max(4, Math.min(rect.left, window.innerWidth - 244)) + 'px';
                pal.style.top = (rect.bottom + 4) + 'px';
            }

            function fmtBind() {
                renderFmtSwatches();
                document.getElementById('e1dTxtApply').addEventListener('click', function () { closePalette(); pickColour('color', fmtLast.color); });
                document.getElementById('e1dBgApply').addEventListener('click', function () { closePalette(); pickColour('bg', fmtLast.bg); });
                document.getElementById('e1dTxtMenu').addEventListener('click', function () { openPalette('color', this); });
                document.getElementById('e1dBgMenu').addEventListener('click', function () { openPalette('bg', this); });
                document.addEventListener('mousedown', function (e) {
                    if (e.target.closest && e.target.closest('#e1dPal, .e1d-fmt')) return;
                    closePalette();
                });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePalette(); });
            }

            function buildTable() {
                table = new Tabulator('#ebay1-data-table', {
                    rowFormatter: styleRow,
                    data: rows,
                    layout: 'fitDataFill',
                    height: 'calc(100vh - 250px)',
                    pagination: true,
                    paginationSize: 100,
                    paginationSizeSelector: [50, 100, 200, 500, true],
                    placeholder: 'No rows',
                    initialSort: [{ column: 'sku', dir: 'asc' }],
                    // Rows are ticked only with their checkbox, any number of them. (Click-range mode replaced the
                    // previous tick with the new one, so only one row stayed selected.)
                    selectableRows: 'highlight',
                    // Header titles break at every space (<br>), so the vertical headers stay short.
                    columnDefaults: { titleFormatter: breakTitle, hozAlign: 'center', headerHozAlign: 'center' },
                    columns: baseColumns().concat([copyColumn(), editColumn()]),
                    rowContextMenu: rowMenu,
                });
                csBind();
                table.on('rowSelectionChanged', function () { renderBadges(); updatePushButton(); });
                table.on('tableBuilt', function () {
                    tableReady = true;
                    syncSpecColumns(true);
                    applyFilters();
                    updateMissingBadges();
                });
                table.on('dataFiltered', function () { /* badges are computed from the same rules */ });
                // A redraw (column show / hide, resize, horizontal scroll) can rebuild header elements: put the counts back.
                let missTimer = null;
                table.on('renderComplete', function () {
                    clearTimeout(missTimer);
                    missTimer = setTimeout(updateMissingBadges, 150);
                });
            }

            async function loadData() {
                const placeholder = document.getElementById('e1dBadges');
                placeholder.innerHTML = '<span class="e1d-badge rows">Loading…</span>';
                try {
                    const res = await fetch('{{ $ebayCfg['base'] }}/rows', { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    if (!res.ok || json.status !== 200) {
                        throw new Error(json.message || 'Failed to load Ebay1 Data');
                    }
                    rows = (json.data || []).filter(function (row) { return !isParentRow(row); });
                    columnSources = Array.isArray(json.sources) ? json.sources : [];
                    extraTabs = Array.isArray(json.extra_tabs) ? json.extra_tabs : [];
                    autoPushOn = !!json.auto_push;
                    csFixed = json.fixed_fills ? { always: !!json.fixed_fills.always, missing: !!json.fixed_fills.missing } : { always: true, missing: true };
                    renderAutoButton();
                    cellStyles = json.cell_styles && !Array.isArray(json.cell_styles) ? json.cell_styles : {};
                    initColumnGroups(json.column_groups);
                    flattenSpecifics(rows);
                    const view = viewState();
                    if (table && tableReady) {
                        table.replaceData(rows);
                        renderTabs();
                        syncSpecColumns(true);
                    } else if (!table) {
                        buildTable();
                    }
                    refreshAll();
                    // A reload (Refresh button, after a push) keeps the page and scroll position the user was at.
                    restoreView(view);
                    restyleVisible();
                    autoPushSoon();
                    // Temu: the attribute list of every category not loaded yet is fetched in the background.
                    if (E1_TEMU) loadTemuAttributes(Array.isArray(json.attr_pending) ? json.attr_pending : (Array.isArray(json.temu_pending) ? json.temu_pending : []));
                } catch (e) {
                    placeholder.innerHTML = '<span class="e1d-badge nrl">' + esc(e.message || 'Failed to load') + '</span>';
                }
            }

            // ---- Temu: load the attributes Temu defines for each category, so every category shows its columns ----
            let attrLoading = false;
            const attrFailed = new Set();
            let allFieldsRunning = false;
            async function loadTemuAttributes(ids) {
                ids = ids.filter(function (id) { return !attrFailed.has(id); });
                if (attrLoading || allFieldsRunning || !ids.length) return;
                attrLoading = true;
                const status = document.getElementById('e1dPullStatus');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                let done = 0, bad = 0;
                const problems = [];
                const size = 3;
                for (let i = 0; i < ids.length; i += size) {
                    const part = ids.slice(i, i + size);
                    status.textContent = 'Loading ' + E1_SITE + ' attributes ' + Math.min(i + size, ids.length) + ' / ' + ids.length + '…';
                    try {
                        const res = await fetch(E1_BASE + '/load-attributes', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ category_ids: part }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        (json.results || []).forEach(function (r) {
                            if (r.ok) done++;
                            else { bad++; attrFailed.add(r.id); problems.push('Category ' + r.id + ': ' + r.message); }
                        });
                    } catch (e) {
                        part.forEach(function (id) { attrFailed.add(id); });
                        bad += part.length;
                        problems.push('Stopped: ' + (e.message || 'failed'));
                        break;
                    }
                }
                attrLoading = false;
                status.textContent = E1_SITE + ' attributes: ' + done + ' of ' + ids.length + (E1_AMAZON ? ' product types' : ' categories') + ' loaded' + (bad ? ', ' + bad + ' could not be read' : '') + '.';
                if (bad) jobShow(E1_SITE + ' attributes: ' + bad + (E1_AMAZON ? ' product type' + (bad === 1 ? '' : 's') : ' categor' + (bad === 1 ? 'y' : 'ies')) + ' could not be read', ids.length, done, bad, false, problems);
                if (done) await loadData();
            }

            // One time: fetch the fields of every category the SKUs are in and save the columns in the app.
            async function runAllFields() {
                if (allFieldsRunning) return;
                if (!window.confirm('Fetch the fields of every ' + (E1_AMAZON ? 'Amazon product type' : E1_LABEL + ' category') + ' and save the columns in the app?\n\nIt reads each ' + E1_CAT_WORD + ' from ' + E1_SITE + ' once and keeps the columns, so every SKU of that ' + E1_CAT_WORD + ' shows them. Nothing is changed on ' + E1_SITE + '. It takes about a second per ' + E1_CAT_WORD + '.')) return;
                const btn = document.getElementById('e1dAllFields');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                allFieldsRunning = true;
                btn.disabled = true;
                const problems = [];
                try {
                    const listRes = await fetch(E1_BASE + '/category-field-targets', { headers: { Accept: 'application/json' } });
                    const list = await listRes.json().catch(function () { return {}; });
                    if (!listRes.ok || list.success === false) throw new Error(list.message || 'Could not read the categories');
                    const cats = Array.isArray(list.categories) ? list.categories : [];
                    if (!cats.length) {
                        rowToast('No ' + E1_CAT_WORD + ' to fetch yet. Pull a SKU first, so its ' + E1_SITE + ' ' + E1_CAT_WORD + ' is known.', false);
                        return;
                    }
                    let done = 0, bad = 0, columns = 0;
                    for (let i = 0; i < cats.length; i += 3) {
                        const part = cats.slice(i, i + 3);
                        jobShow('Fetching category fields…', cats.length, done, bad, true, problems);
                        const res = await fetch(E1_BASE + '/load-attributes', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ category_ids: part.map(function (c) { return c.id; }) }),
                        });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                        (json.results || []).forEach(function (r) {
                            const cat = part.find(function (c) { return c.id === r.id; });
                            const label = cat && cat.path ? cat.path : ('Category ' + r.id);
                            if (r.ok) { done++; columns += r.columns || 0; }
                            else { bad++; problems.push(label + ': ' + r.message); }
                        });
                    }
                    jobShow('Category fields saved: ' + done + ' of ' + cats.length + ' (' + columns + ' columns)', cats.length, done, bad, false, problems);
                    await loadData();
                } catch (e) {
                    jobShow('Category fields stopped', 1, 0, 1, false, [e.message || 'failed']);
                } finally {
                    allFieldsRunning = false;
                    btn.disabled = false;
                }
            }

            document.addEventListener('DOMContentLoaded', function () {
                ['e1dSearch', 'e1dSearchParent', 'e1dSearchSku'].forEach(function (id) {
                    document.getElementById(id).addEventListener('input', function () {
                        clearTimeout(searchTimer);
                        searchTimer = setTimeout(refreshAll, 200);
                    });
                });
                ['e1dListed', 'e1dNr', 'e1dStock'].forEach(function (id) {
                    document.getElementById(id).addEventListener('change', refreshAll);
                });
                bindColumnGroups();
                csBindDocument();
                fmtBind();
                document.getElementById('e1dEditCol').addEventListener('click', function () { openEditModal(null); });
                document.getElementById('e1dEditCancel').addEventListener('click', closeEditModal);
                document.getElementById('e1dEditGo').addEventListener('click', runEditColumn);
                document.getElementById('e1dEditSearch').addEventListener('input', renderEditList);
                document.getElementById('e1dEditAll').addEventListener('change', function () {
                    const on = this.checked;
                    visibleEditNames().forEach(function (name) {
                        if (on) { if (!editPicked.has(name)) editPicked.set(name, startingEditValue(name)); }
                        else editPicked.delete(name);
                    });
                    renderEditList();
                    renderEditFields();
                });
                document.getElementById('e1dRefresh').addEventListener('click', loadData);
                document.getElementById('e1dPush').addEventListener('click', pushToEbay);
                const dwBtn = document.getElementById('e1dPushDw');
                if (dwBtn) dwBtn.addEventListener('click', pushDimWtToMarketplace);
                const dwExp = document.getElementById('e1dExportDw');
                if (dwExp) dwExp.addEventListener('click', exportDimWtCsv);
                const upcBtn = document.getElementById('e1dPushUpc');
                if (upcBtn) upcBtn.addEventListener('click', pushUpcToEbay);
                document.getElementById('e1dAuto').addEventListener('click', toggleAutoPush);
                document.getElementById('e1dAddCol').addEventListener('click', openAddModal);
                document.getElementById('e1dAddCancel').addEventListener('click', closeAddModal);
                document.getElementById('e1dAddGo').addEventListener('click', runAddColumn);
                document.getElementById('e1dAddInput').addEventListener('input', renderAddList);
                document.getElementById('e1dAddInput').addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') { e.preventDefault(); addTypedOrSubmit(); }
                    if (e.key === 'Escape') closeAddModal();
                });
                document.getElementById('e1dSrcBtn').addEventListener('click', openSrcModal);
                document.getElementById('e1dSrcCancel').addEventListener('click', closeSrcModal);
                document.getElementById('e1dSrcCol').addEventListener('change', function () {
                    document.getElementById('e1dSrcInput').value = sourceFor(this.value);
                    renderSrcList();
                });
                document.getElementById('e1dSrcInput').addEventListener('input', renderSrcList);
                document.getElementById('e1dSrcSave').addEventListener('click', function () { postSource(srcState().match); });
                document.getElementById('e1dSrcClear').addEventListener('click', function () { postSource(''); });
                document.getElementById('e1dDelCol').addEventListener('click', function () { openDelModal(); });
                document.getElementById('e1dDelCancel').addEventListener('click', closeDelModal);
                document.getElementById('e1dDelAll').addEventListener('change', function () {
                    const visible = delVisibleNames();
                    if (this.checked) visible.forEach(function (name) { delPicked.add(name); });
                    else visible.forEach(function (name) { delPicked.delete(name); });
                    renderDelList();
                });
                document.getElementById('e1dDelSearch').addEventListener('input', renderDelList);
                document.getElementById('e1dHdrBtn').addEventListener('click', openHdrModal);
                document.getElementById('e1dHdrCancel').addEventListener('click', closeHdrModal);
                document.getElementById('e1dHdrGo').addEventListener('click', saveHdrNames);
                document.getElementById('e1dBadges').addEventListener('click', function (e) {
                    if (e.target.closest && e.target.closest('.e1d-hist-dot')) openMissingHistory();
                });
                document.getElementById('e1dBadges').addEventListener('keydown', function (e) {
                    if ((e.key === 'Enter' || e.key === ' ') && e.target.closest && e.target.closest('.e1d-hist-dot')) {
                        e.preventDefault();
                        openMissingHistory();
                    }
                });
                document.getElementById('e1dMissCancel').addEventListener('click', function () { document.getElementById('e1dMissModal').hidden = true; });
                bindCatModal();
                bindPtModal();
                bindNtModal();
                const pullBtn = document.getElementById('e1dPull');
                if (pullBtn) pullBtn.addEventListener('click', function () { runPull(false); });
                const fetchCatsBtn = document.getElementById('e1dFetchCats');
                if (fetchCatsBtn) fetchCatsBtn.addEventListener('click', function () { runPull(true); });
                const fetchTitlesBtn = document.getElementById('e1dFetchTitles');
                if (fetchTitlesBtn) fetchTitlesBtn.addEventListener('click', runFetchTitles);
                const ebayPullBtn = document.getElementById('e1dPullEbay');
                if (ebayPullBtn) ebayPullBtn.addEventListener('click', runEbayPull);
                const allFieldsBtn = document.getElementById('e1dAllFields');
                if (allFieldsBtn) allFieldsBtn.addEventListener('click', runAllFields);
                const syncMainBtn = document.getElementById('e1dSyncMain');
                if (syncMainBtn) {
                    syncMainBtn.addEventListener('click', async function () {
                        const copyFrom = @json($ebayCfg['copy_from'] ?? null);
                        const fromLabel = copyFrom ? copyFrom.label : 'eBay 1';
                        const fromPath = copyFrom ? copyFrom.path : '/sync-from-main';
                        if (!window.confirm(copyFrom
                            ? 'Fetch the data of the ' + fromLabel + ' page into this page?\n\nThe category and item specifics of every SKU, and the columns, column groups and cell colours added there, are copied here. A cell that already has a value here is kept. Title, price and product ID are not copied and nothing is sent to {{ $ebayCfg['label'] }}.'
                            : 'Bring this page in line with the eBay 1 page?\n\nItem specifics and categories of every SKU, and the columns added there, are copied here. Title and price are not copied and nothing is sent to {{ $ebayCfg['label'] }}.')) return;
                        const html = syncMainBtn.innerHTML;
                        syncMainBtn.disabled = true;
                        syncMainBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Syncing…';
                        try {
                            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                            const res = await fetch(E1_BASE + fromPath, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
                            const json = await res.json().catch(function () { return {}; });
                            if (!res.ok || json.success === false) throw new Error(json.message || 'Sync failed');
                            rowToast('Synced from ' + fromLabel + ': ' + json.skus + ' SKUs'
                                + (json.cells ? ', ' + json.cells + ' cells filled' : '')
                                + (json.categories ? ', ' + json.categories + ' categories set' : '')
                                + (json.columns ? ', ' + json.columns + ' columns added' : '') + '.', true);
                            await loadData();
                        } catch (e) {
                            rowToast(e.message || 'Sync failed', false);
                        }
                        syncMainBtn.innerHTML = html;
                        syncMainBtn.disabled = false;
                    });
                }
                document.getElementById('e1dHdrReset').addEventListener('click', resetHdrNames);
                document.getElementById('e1dHdrSearch').addEventListener('input', renderHdrList);
                document.getElementById('e1dDelGo').addEventListener('click', runDelete);
                document.getElementById('e1dJobClose').addEventListener('click', function () { document.getElementById('e1dJob').hidden = true; });
                // Click outside a side panel, or Esc, does the same as its Cancel button.
                const dismissModal = function (modal) {
                    if (!modal) return;
                    const cancel = modal.querySelector('[id$="Cancel"]');
                    if (cancel && !cancel.disabled) cancel.click();
                    else modal.hidden = true;
                };
                // A close (x) button on every side panel.
                document.querySelectorAll('.e1d-modal').forEach(function (modal) {
                    const box = modal.querySelector('.e1d-modal-box');
                    if (!box) return;
                    const x = document.createElement('button');
                    x.type = 'button';
                    x.className = 'e1d-x';
                    x.title = 'Close';
                    x.setAttribute('aria-label', 'Close');
                    x.innerHTML = '<i class="fas fa-times"></i>';
                    x.addEventListener('click', function () { dismissModal(modal); });
                    box.prepend(x);
                });
                window.addEventListener('beforeunload', function (e) {
                    if (!delRunning) return;
                    e.preventDefault();
                    e.returnValue = '';
                });
                document.querySelectorAll('.e1d-modal').forEach(function (modal) {
                    modal.addEventListener('mousedown', function (e) { if (e.target === modal) dismissModal(modal); });
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Escape') return;
                    dismissModal(document.querySelector('.e1d-modal:not([hidden])'));
                });
                document.getElementById('e1dExport').addEventListener('click', function () {
                    if (!table) return;
                    const label = activeTab === ALL ? 'all' : catLabel(activeTab).replace(/[^a-z0-9]+/gi, '_').toLowerCase();
                    table.download('csv', '{{ $ebayCfg['key'] }}_data_' + label + '.csv');
                });
                // Export CSV: every row of the open category tab (all rows on the All tab) with all its item specifics, straight from the server.
                document.getElementById('e1dExportAll').addEventListener('click', function () {
                    const cat = (activeTab === ALL || activeTab === NO_CATEGORY) ? '' : String(activeTab);
                    window.location.href = E1_BASE + '/export-csv' + (cat ? '?category=' + encodeURIComponent(cat) : '');
                });
                // Import CSV: enter data from a CSV file (also the file Export CSV gives).
                const importBtn = document.getElementById('e1dImport');
                const importFile = document.getElementById('e1dImportFile');
                importBtn.addEventListener('click', function () { importFile.value = ''; importFile.click(); });
                importFile.addEventListener('change', async function () {
                    const file = importFile.files && importFile.files[0];
                    if (!file) return;
                    if (!window.confirm('Import "' + file.name + '" into {{ $ebayCfg['label'] }}?\n\nOne row per SKU. Cells in the file replace the value the SKU has; a blank cell leaves it as it is. SKUs that are not in the list are skipped.' + (E1_CAN_PUSH ? '\n\nThe changed cells wait for Push (or Auto Push) to reach the live listings.' : ''))) return;
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const form = new FormData();
                    form.append('file', file);
                    importBtn.disabled = true;
                    jobShow('Importing ' + file.name + '…', 1, 0, 0, true, []);
                    try {
                        const res = await fetch(E1_BASE + '/import-csv', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: form });
                        const json = await res.json().catch(function () { return {}; });
                        if (!res.ok || !json.success) {
                            const first = json.errors ? Object.values(json.errors).flat()[0] : '';
                            throw new Error(json.message || first || 'The import failed');
                        }
                        const notes = [];
                        notes.push(json.skus_changed + ' SKU' + (json.skus_changed === 1 ? '' : 's') + ' changed, ' + json.cells + ' cell' + (json.cells === 1 ? '' : 's') + ', ' + json.categories_changed + ' category change' + (json.categories_changed === 1 ? '' : 's') + '; ' + json.unchanged + ' already the same.');
                        if (json.unknown_count) notes.push(json.unknown_count + ' SKU' + (json.unknown_count === 1 ? ' is' : 's are') + ' not in this list and were skipped: ' + (json.unknown_skus || []).slice(0, 8).join(', ') + (json.unknown_count > 8 ? ', …' : ''));
                        (json.problems || []).forEach(function (p) { notes.push(p); });
                        jobShow('Import finished: ' + file.name, json.rows, json.skus_changed, (json.problems || []).length, false, notes);
                        await loadData();
                    } catch (e) {
                        jobShow('Import failed', 1, 0, 1, false, [e.message || 'The import failed']);
                    } finally {
                        importBtn.disabled = false;
                    }
                });
                // Macy's: upload the template sheet, and fill blank cells from the masters.
                const macysSheetBtn = document.getElementById('e1dMacysSheet');
                const macysSheetFile = document.getElementById('e1dMacysFile');
                if (macysSheetBtn && macysSheetFile) {
                    macysSheetBtn.addEventListener('click', function () { macysSheetFile.value = ''; macysSheetFile.click(); });
                    macysSheetFile.addEventListener('change', async function () {
                        const file = macysSheetFile.files && macysSheetFile.files[0];
                        if (!file) return;
                        if (!window.confirm('Read "' + file.name + '" as the ' + E1_LABEL + ' template?\n\nIts categories and column heads become the categories and columns of this page. Nothing is sent to ' + E1_LABEL + '.')) return;
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const form = new FormData();
                        form.append('file', file);
                        macysSheetBtn.disabled = true;
                        jobShow('Reading ' + file.name + '…', 1, 0, 0, true, []);
                        try {
                            const res = await fetch(E1_BASE + '/import-template', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: form });
                            const json = await res.json().catch(function () { return {}; });
                            if (!res.ok || json.success === false) {
                                const first = json.errors ? Object.values(json.errors).flat()[0] : '';
                                throw new Error(json.message || first || 'The sheet could not be read');
                            }
                            jobShow(json.message || (E1_LABEL + ' sheet read'), 1, 1, 0, false, []);
                            await loadData();
                        } catch (e) {
                            jobShow(E1_LABEL + ' sheet failed', 1, 0, 1, false, [e.message || 'The sheet could not be read']);
                        } finally {
                            macysSheetBtn.disabled = false;
                        }
                    });
                }
                // Marketplace sheet of the ticked SKUs only (nothing ticked: the open tab), downloaded from here; the page is not left.
                const macysExportBtn = document.getElementById('e1dMacysExport');
                if (macysExportBtn) {
                    macysExportBtn.addEventListener('click', async function () {
                        const selected = table && tableReady ? table.getSelectedData().filter(function (r) { return !isParentRow(r); }) : [];
                        let targets = selected;
                        let scopeText = selected.length + ' ticked SKU' + (selected.length === 1 ? '' : 's');
                        if (!targets.length) {
                            targets = table && tableReady ? table.getData('active').filter(function (r) { return passesTab(r) && !isParentRow(r); }) : [];
                            scopeText = activeTab === ALL ? 'all ' + targets.length + ' SKUs' : 'the ' + targets.length + ' SKUs of "' + catLabel(activeTab) + '"';
                            if (!targets.length) {
                                rowToast('Tick the SKUs to export.', false);
                                return;
                            }
                            if (!window.confirm('No SKU is ticked, so ' + scopeText + ' would be exported.\n\nTick the SKUs you want to export first, or press OK to export these.')) return;
                        }
                        const template = macysExportBtn.dataset.template || '{{ $exportTemplate }}';
                        const skus = targets.map(function (r) { return String(r.sku); });
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf };
                        const original = macysExportBtn.innerHTML;
                        macysExportBtn.disabled = true;
                        macysExportBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Preparing…';
                        try {
                            // What the sheet will hold: SKUs without a category are left out, missing required cells stay red.
                            const checkRes = await fetch('/marketplace-export/check', { method: 'POST', headers: headers, body: JSON.stringify({ template: template, skus: skus }) });
                            const check = await checkRes.json().catch(function () { return {}; });
                            if (!checkRes.ok || check.success === false) throw new Error(check.message || ('The check failed (HTTP ' + checkRes.status + ')'));
                            if (!check.exportable) throw new Error('None of ' + scopeText + ' has a ' + E1_LABEL + ' category yet. Choose the category first.');
                            let note = 'Export ' + check.exportable + ' of ' + check.total + ' SKU' + (check.total === 1 ? '' : 's') + ' (' + scopeText + ') as the ' + E1_LABEL + ' sheet?';
                            if (check.no_category && check.no_category.length) note += '\n\n' + check.no_category.length + ' SKU' + (check.no_category.length === 1 ? ' has' : 's have') + ' no category and ' + (check.no_category.length === 1 ? 'is' : 'are') + ' left out.';
                            if (check.missing_count) note += '\n\n' + check.missing_count + ' SKU' + (check.missing_count === 1 ? ' still misses' : 's still miss') + ' required columns (left blank in the sheet).';
                            if (!window.confirm(note)) return;
                            const res = await fetch('/marketplace-export/download', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', Accept: 'application/octet-stream, application/json', 'X-CSRF-TOKEN': csrf },
                                body: JSON.stringify({ template: template, skus: skus.join('\n') }),
                            });
                            if (!res.ok) {
                                const text = await res.text();
                                let message = 'The export failed (HTTP ' + res.status + ')';
                                try { message = JSON.parse(text).message || message; } catch (e) { /* not JSON */ }
                                throw new Error(message);
                            }
                            const blob = await res.blob();
                            const disposition = res.headers.get('Content-Disposition') || '';
                            const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
                            const name = match ? decodeURIComponent(match[1]) : (template + '_export.xlsx');
                            const url = URL.createObjectURL(blob);
                            const a = document.createElement('a');
                            a.href = url;
                            a.download = name;
                            document.body.appendChild(a);
                            a.click();
                            a.remove();
                            setTimeout(function () { URL.revokeObjectURL(url); }, 10000);
                            rowToast(check.exportable + ' SKU' + (check.exportable === 1 ? '' : 's') + ' exported.', true);
                        } catch (e) {
                            rowToast(e.message || 'The export failed', false);
                        } finally {
                            macysExportBtn.disabled = false;
                            macysExportBtn.innerHTML = original;
                        }
                    });
                }
                const macysFillBtn = document.getElementById('e1dMacysFill');
                if (macysFillBtn) {
                    macysFillBtn.addEventListener('click', async function () {
                        const scope = catScope();
                        const targets = scope.rows.filter(function (r) { return r.category && !isParentRow(r); });
                        if (!targets.length) {
                            rowToast('Tick the rows to fill, or open a category tab first. A SKU needs a ' + E1_LABEL + ' category.', false);
                            return;
                        }
                        if (!window.confirm('Fill the blank ' + E1_LABEL + ' cells of ' + targets.length + ' SKU' + (targets.length === 1 ? '' : 's') + ' from the masters?\n\nA value that is already there is kept. Nothing is sent to ' + E1_LABEL + '.')) return;
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        macysFillBtn.disabled = true;
                        const problems = [];
                        let done = 0, bad = 0, cells = 0;
                        try {
                            for (let i = 0; i < targets.length; i += 8) {
                                const part = targets.slice(i, i + 8);
                                jobShow('Filling from masters…', targets.length, done, bad, true, problems);
                                try {
                                    const res = await fetch(E1_BASE + '/fill-masters', {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                                        body: JSON.stringify({ items: part.map(function (r) { return { sku: String(r.sku), category: String(r.category || '') }; }) }),
                                    });
                                    const json = await res.json().catch(function () { return {}; });
                                    if (!res.ok || json.success === false) throw new Error(json.message || ('HTTP ' + res.status));
                                    done += part.length;
                                    cells += json.filled || 0;
                                } catch (e) {
                                    bad += part.length;
                                    problems.push(part.map(function (r) { return r.sku; }).slice(0, 3).join(', ') + ': ' + (e.message || 'failed'));
                                }
                            }
                            jobShow('Filled ' + cells + ' cell' + (cells === 1 ? '' : 's') + ' on ' + done + ' SKU' + (done === 1 ? '' : 's'), targets.length, done, bad, false, problems);
                            await loadData();
                        } finally {
                            macysFillBtn.disabled = false;
                        }
                    });
                }
                loadData();
            });
        })();
    </script>
@endsection
