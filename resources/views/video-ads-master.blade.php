@extends('layouts.vertical', ['title' => 'Video Request & Check', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

    {{-- Tabulator look-and-feel matched to resources/views/usage-images-master.blade.php
         (vertical column headers, no sort triangles, common spacing rules). --}}
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            text-align: center;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            white-space: nowrap;
            font-size: 12px;
            font-weight: 600;
            color: #1f2937;
            letter-spacing: 0.3px;
            text-align: center;
            width: 100%;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        .tabulator-paginator label {
            margin-right: 5px;
        }

        .parent-row {
            background-color: #fffacd !important;
        }

        .copy-sku-btn {
            cursor: pointer;
            padding: 2px 5px;
            margin-left: 5px;
        }

        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }

        /* Video Ads Master accents (kept from the previous version). */
        .vam-link-icon {
            color: #16a34a;
            font-size: 16px;
            text-decoration: none;
        }
        .vam-link-icon:hover { color: #15803d; }
        .vam-dash { color: #adb5bd; }
        .vam-link-locked { color: #dc2626; font-size: 11px; font-weight: 600; line-height: 1.2; display: inline-block; }

        /* Thumbnail column — the frame fills the cell, and hover lifts a larger
           copy out of the table so Tabulator's overflow does not clip it. */
        .vam-thumb-box {
            display: block;
            width: 104px;
            height: 58px;
            margin: 0 auto;
            border-radius: 6px;
            overflow: hidden;
            background: #fff;
            position: relative;
            border: 1px solid #e5e7eb;
        }
        .vam-thumb-box img,
        .vam-thumb-box video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            background: #fff;
            pointer-events: none;
        }
        .vam-thumb-box video::-webkit-media-controls,
        .vam-thumb-box video::-webkit-media-controls-start-playback-button,
        .vam-thumb-box video::-webkit-media-controls-overlay-play-button {
            display: none !important;
            -webkit-appearance: none;
            opacity: 0;
            pointer-events: none;
        }
        .vam-thumb-folder {
            display: grid;
            place-items: center;
            width: 104px;
            height: 58px;
            margin: 0 auto;
            border-radius: 6px;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 22px;
            text-decoration: none;
        }
        .vam-thumb-folder:hover { background: #bae6fd; color: #0369a1; }
        #vam-thumb-pop {
            position: fixed;
            z-index: 10050;
            width: 480px;
            height: 270px;
            border-radius: 10px;
            overflow: hidden;
            background: #fff;
            box-shadow: 0 18px 50px rgba(0, 0, 0, 0.28);
            pointer-events: none;
            border: 1px solid #e5e7eb;
        }
        #vam-thumb-pop[hidden] { display: none; }
        #vam-thumb-pop img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
            background: #fff;
        }

        .vam-target-pill {
            display: inline-block;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            padding: 2px 6px;
            border-radius: 4px;
            margin-right: 6px;
            color: #fff;
        }
        .vam-target-pill.sku    { background: #2c6ed5; }
        .vam-target-pill.parent { background: #16a34a; }
        .vam-target-pill.group  { background: #ea580c; }

        /* Count badges on the toolbar — same shape & size for every kind so
           the strip reads as a uniform set. Width is fixed (min-width) so the
           badges don't change size as numbers grow into the hundreds. */
        .vam-count-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: 100px;
            height: 32px;
            padding: 0 14px;
            border-radius: 4px;
            color: #fff;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0.2px;
            white-space: nowrap;
            line-height: 1;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
        }
        .vam-count-badge span {
            font-weight: 800;
            font-size: 13px;
        }
        .vam-count-badge--sku    { background: #2c6ed5; }
        .vam-count-badge--parent { background: #16a34a; }
        .vam-count-badge--group  { background: #ea580c; }
        .vam-count-badge--total  { background: #6b7280; }
        .vam-count-badge--links  { background: #0ea5e9; }
        .vam-count-badge--missing { background: #dc2626; }
        .vam-count-badge--audience { background: #0d9488; }
        .vam-count-badge--hook    { background: #9333ea; }
        .vam-count-badge--checked { background: #16a34a; }
        .vam-count-badge--unchecked   { background: #6b7280; }
        .vam-count-badge--checkednoad { background: #e11d48; }
        .vam-count-badge--ad      { background: #2c6ed5; }
        .vam-count-badge--redo    { background: #d97706; }
        .vam-count-badge--redone  { background: #7c3aed; }
        /* Clickable filter badges */
        .vam-count-badge[data-filter], #vamClearFilters { cursor: pointer; user-select: none; transition: opacity .15s, box-shadow .15s; }
        .vam-count-badge[data-filter]:hover, #vamClearFilters:hover { opacity: .85; }
        .vam-count-badge.is-active { box-shadow: 0 0 0 3px rgba(17, 24, 39, .35); }
        #vam-toolbar { display: flex; flex-direction: column; gap: .35rem; }
        #vam-toolbar .vam-row {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: .35rem;
        }
        #vam-toolbar .vam-count-badge,
        #vam-toolbar .btn,
        #vam-toolbar select { flex: 0 0 auto; }
        #vam-toolbar #vamSearch {
            flex: 1 1 auto;
            width: auto;
            min-width: 140px;
        }
        #vam-toolbar #vamUserFilter { width: 130px; min-width: 0; }

        /* Icon-only button — a fixed 32×32 square showing only the icon.
           Bootstrap's default padding is overridden so the button stays
           compact regardless of its label content. Tooltip (title attribute)
           is the only label cue. */
        .vam-icon-btn {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            width: 32px;
            min-width: 32px;
            height: 32px;
            padding: 0 !important;
        }

        /* The list-editor popup (Tabulator's built-in autocomplete dropdown)
           needs to clear modal/sticky-header layers. */
        .tabulator-edit-list { z-index: 10500 !important; }
        .tabulator-edit-list .tabulator-edit-list-item.active,
        .tabulator-edit-list .tabulator-edit-list-item:hover { background: #eef4ff !important; }
        /* Multi-select list editor — selected tags stay highlighted so you can
           click several before confirming (Enter / click outside). */
        .tabulator-edit-list .tabulator-edit-list-item.tabulator-selected {
            background: #2c6ed5 !important;
            color: #fff !important;
        }

        /* Subtle hint that data cells are click-to-edit. The action column
           and the # column are excluded so their buttons / numbers don't
           look "editable". */
        #video-ads-master-table .tabulator-cell { cursor: text; }
        #video-ads-master-table .tabulator-cell[tabulator-field="id"],
        #video-ads-master-table .tabulator-cell[tabulator-field="_thumb"],
        #video-ads-master-table .tabulator-cell[tabulator-field="_missing"],
        #video-ads-master-table .tabulator-cell[tabulator-field="_check"],
        #video-ads-master-table .tabulator-cell[tabulator-field="_adcheck"],
        #video-ads-master-table .tabulator-cell[tabulator-field="_actions"],
        #video-ads-master-table .tabulator-cell[tabulator-field="audience"],
        #video-ads-master-table .tabulator-cell[tabulator-field="hook_name"],
        #video-ads-master-table .tabulator-cell[tabulator-field="creators"] { cursor: default; }
        #video-ads-master-table .tabulator-cell[tabulator-field="t_creators"],
        #video-ads-master-table .tabulator-cell[tabulator-field="_tiktok_thumb"] { cursor: default; }
        .vam-tt-cell { display: flex; align-items: center; justify-content: center; gap: 6px; }
        .vam-tt-upload { border: 1px solid #cbd5e1; background: #fff; color: #475569; border-radius: 6px; width: 26px; height: 26px; line-height: 1; padding: 0; cursor: pointer; flex: 0 0 auto; }
        .vam-tt-upload:hover { background: #f1f5f9; color: #0f172a; }
        .vam-tt-upload[disabled] { opacity: .6; cursor: wait; }
        #video-ads-master-table .tabulator-cell.tabulator-editing { background: #fff8d6 !important; }

        /* CHECK column — checkbox + who/when meta + history button. */
        .vam-check-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2px;
            line-height: 1.15;
        }
        .vam-check-top {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .vam-check-box {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        .vam-check-history {
            color: #6b7280;
            font-size: 13px;
            cursor: pointer;
            text-decoration: none;
        }
        .vam-check-history:hover { color: #2c6ed5; }
        .vam-check-meta {
            font-size: 10px;
            color: #6b7280;
            text-align: center;
            white-space: nowrap;
        }
        .vam-check-meta .vam-check-user { font-weight: 700; color: #16a34a; }
        .vam-check-meta .vam-ad-user { font-weight: 700; color: #2c6ed5; }
        .vam-check-meta .vam-redo-user { font-weight: 700; color: #d97706; }
        .vam-check-meta .vam-redone-user { font-weight: 700; color: #7c3aed; }
        .vam-redo-note-flag { text-align: center; color: #d97706; font-size: 11px; cursor: help; }
        .vam-redo-hover { cursor: default; }
        #vamRedoPop {
            position: fixed;
            display: none;
            z-index: 11000;
            width: 260px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .18);
            padding: 10px 12px;
            font-size: 13px;
        }
        #vamRedoPop .vam-pop-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }
        #vamRedoPop .vam-pop-title { font-weight: 700; color: #d97706; }
        #vamRedoPop .vam-pop-meta { font-size: 11px; color: #6b7280; margin-bottom: 6px; }
        #vamRedoPop .vam-pop-text { white-space: pre-wrap; word-break: break-word; max-height: 160px; overflow-y: auto; color: #111827; }
        #vamRedoPop .vam-pop-text.is-empty { color: #9ca3af; font-style: italic; }
        .vam-redo-box, .vam-redone-box {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        /* CHECKLIST column — icon button + progress, opens the checklist modal. */
        .vam-checklist-btn {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 1px;
            border: 0;
            background: transparent;
            color: #6b7280;
            font-size: 18px;
            line-height: 1;
            cursor: pointer;
            padding: 2px 6px;
        }
        .vam-checklist-btn:hover { color: #2c6ed5; }
        .vam-checklist-btn small { font-size: 10px; font-weight: 700; color: #6b7280; }
        .vam-checklist-btn.is-partial { color: #d97706; }
        .vam-checklist-btn.is-complete { color: #16a34a; }
        .vam-checklist-btn.is-partial small { color: #d97706; }
        .vam-checklist-btn.is-complete small { color: #16a34a; }
        #vamChecklistTable th { white-space: nowrap; background: #1e3a5f; color: #fff; font-size: 12px; position: sticky; top: 0; z-index: 1; }
        #vamChecklistTable td { font-size: 12.5px; vertical-align: middle; }
        #vamChecklistTable td.vam-cl-point { font-weight: 600; }
        #vamChecklistTable tr.is-done td { background: #f0fdf4; }
        .vam-cl-note-btn { border: 0; background: transparent; color: #9ca3af; font-size: 15px; cursor: pointer; padding: 2px 6px; }
        .vam-cl-note-btn:hover { color: #2c6ed5; }
        .vam-cl-note-btn.has-note { color: #d97706; }
        #vamChecklistTable tr.vam-cl-note-row td { background: #fffbeb; padding: 6px 12px; }
        #vamChecklistTable tr.vam-cl-note-row textarea { font-size: 12.5px; }
        #vamChecklistTable .vam-cl-box { width: 18px; height: 18px; cursor: pointer; }
        .vam-ad-box {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        /* MISSING column — red dot shown when a row has no valid link. */
        .vam-missing-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #dc2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.18);
        }

        /* AUDIENCE / HOOK multi-select tags (table cells + Select2). */
        .vam-tag {
            display: inline-block;
            font-size: 10px;
            font-weight: 600;
            padding: 2px 7px;
            margin: 1px 3px 1px 0;
            border-radius: 10px;
            white-space: nowrap;
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
        }
        .vam-tag--audience { background: #e0f2fe; color: #0369a1; }
        .vam-tag--hook     { background: #f3e8ff; color: #7e22ce; }
        .vam-creator-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            min-width: 148px;
            max-width: 240px;
            padding: 4px 8px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            background: #fff;
            font-size: 12px;
            color: #111827;
            cursor: pointer;
        }
        .vam-creator-toggle:hover { border-color: #2c6ed5; }
        .vam-creator-header-filter {
            width: 100%;
            padding: 3px 6px;
            font-size: 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            background: #fff;
        }
        .vam-creator-toggle-label {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
            min-width: 0;
            overflow: hidden;
            text-align: left;
        }
        .vam-creator-toggle-label.is-empty { color: #6b7280; white-space: nowrap; }
        .vam-creator-entry {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            line-height: 1.2;
            max-width: 100%;
        }
        .vam-creator-name {
            max-width: 180px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .vam-creator-date {
            font-size: 10px;
            font-weight: 500;
            color: #6b7280;
            white-space: nowrap;
        }
        .vam-creator-menu {
            position: fixed;
            z-index: 10800;
            min-width: 220px;
            max-width: 320px;
            max-height: 320px;
            overflow: auto;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
        }
        .vam-creator-menu-item,
        .vam-creator-menu-add {
            display: flex;
            width: 100%;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border: 0;
            border-bottom: 1px solid #f3f4f6;
            background: #fff;
            text-align: left;
            font-size: 13px;
            color: #111827;
            cursor: pointer;
        }
        .vam-creator-menu-item:hover,
        .vam-creator-menu-add:hover { background: #eff6ff; }
        .vam-creator-menu-item.is-selected { background: #eff6ff; font-weight: 600; color: #1a56b7; }
        .vam-creator-menu-item-text {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            min-width: 0;
            line-height: 1.2;
        }
        .vam-creator-menu-date {
            font-size: 10px;
            font-weight: 500;
            color: #6b7280;
        }
        .vam-creator-menu-add { color: #2c6ed5; font-weight: 600; border-bottom: 0; }
        .vam-creator-menu-new { border-top: 1px solid #e5e7eb; padding: 8px; }
        .vam-creator-menu-new input {
            width: 100%;
            margin-bottom: 6px;
            font-size: 12px;
        }
        .vam-creator-menu-user {
            display: block;
            width: 100%;
            padding: 6px 8px;
            border: 0;
            border-radius: 4px;
            background: transparent;
            text-align: left;
            font-size: 12px;
            cursor: pointer;
        }
        .vam-creator-menu-user:hover { background: #f3f4f6; }
        .vam-tag-cell {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
            min-height: 22px;
        }
        .vam-tag-add-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            padding: 0;
            border: 1px dashed #9ca3af;
            border-radius: 50%;
            background: #fff;
            color: #4b5563;
            font-size: 12px;
            line-height: 1;
            cursor: pointer;
            flex-shrink: 0;
        }
        .vam-tag-add-btn:hover {
            border-color: #2c6ed5;
            color: #2c6ed5;
            background: #eff6ff;
        }
        .vam-pick-option {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 8px 10px;
            border-bottom: 1px solid #eef2f7;
            cursor: pointer;
        }
        .vam-pick-option:last-child { border-bottom: 0; }
        .vam-pick-option:hover { background: #f8fafc; }
        .vam-pick-option.is-checked { background: #eff6ff; }
        .vam-pick-option input { margin-top: 3px; }
        .vam-pick-option-label {
            flex: 1;
            min-width: 0;
            font-size: 13px;
            font-weight: 600;
            color: #111827;
        }
        .vam-pick-option-meta {
            font-size: 11px;
            font-weight: 400;
            color: #6b7280;
            margin-top: 2px;
        }
        .vam-manage-row {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 0;
            border-bottom: 1px solid #eef2f7;
        }
        .vam-manage-row:last-child { border-bottom: 0; }
        .vam-manage-name {
            flex: 1;
            min-width: 0;
            font-weight: 600;
            font-size: 13px;
        }
        .vam-manage-meta {
            font-size: 11px;
            color: #6b7280;
            max-width: 180px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__choice {
            background: #e0f2fe;
            border-color: #bae6fd;
            color: #0369a1;
            font-size: 12px;
        }
        /* Cell editor Select2 must sit above Tabulator layers. */
        .select2-container--open { z-index: 10600 !important; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Video Request & Check',
        'sub_title'  => 'Manage video ads with SKU / Parent / Group targets',
    ])

    <div class="toast-container"></div>

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="vam-toolbar">
                    <div class="vam-row">
                    <button type="button" class="btn btn-sm btn-primary" id="vamAddRowBtn" title="Add Row">
                        <i class="fa fa-plus"></i> Add Row
                    </button>
                    <button type="button" class="btn btn-sm btn-danger" id="vamBulkDeleteBtn" disabled title="Delete the checked rows">
                        <i class="fa fa-trash"></i> Delete
                    </button>
                    <button type="button" class="btn btn-sm btn-success" id="vamImportBtn" title="Upload a CSV of video ads (same headers as the sample template)">
                        <i class="fa fa-upload"></i> Import CSV
                    </button>
                    <button type="button" class="btn btn-sm btn-info text-white" id="vamExportBtn" title="Download the rows currently shown as a CSV (includes who marked Check / AD / Redo / Redone)">
                        <i class="fa fa-file-export"></i> Export CSV
                    </button>
                    <a href="{{ route('video.ads.master.sample.csv') }}" class="btn btn-sm btn-outline-secondary vam-icon-btn" id="vamSampleBtn" title="Download a CSV template with 3 example rows">
                        <i class="fa fa-download"></i>
                    </a>
                    <input type="file" id="vamImportFile" accept=".csv,.txt,text/csv,text/plain,application/csv,application/vnd.ms-excel" style="display: none;">

                    {{-- Count badges (SKU / Parent / Group / Total). They all
                         share .vam-count-badge so width and typography stay
                         identical; only the colour modifier differs. --}}
                    {{-- Every badge except Required is also a filter: click to
                         show only matching rows, click again to clear. Badges
                         in different columns combine (AND); SKU / Parent /
                         Group combine as OR. --}}
                    <span class="vam-count-badge vam-count-badge--sku" data-filter="sku" title="Click to filter: rows targeting a SKU">
                        SKU: <span data-count="sku">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--parent" data-filter="parent" title="Click to filter: rows targeting a Parent">
                        Parent: <span data-count="parent">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--group" data-filter="group" title="Click to filter: rows targeting a Group">
                        Group: <span data-count="group">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--total" id="vamClearFilters" title="Rows currently shown — click to clear all badge filters">
                        Required: <span id="vamRowCount">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--links" data-filter="available" title="Click to filter: rows that have a link">
                        Available: <span data-count="available">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--missing" data-filter="missing" title="Click to filter: rows missing a link">
                        Missing: <span data-count="missing">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--audience" data-filter="audience" title="Click to filter: rows with a Target Audience">
                        Audience: <span data-count="audience">0</span>
                    </span>
                    </div>
                    <div class="vam-row">
                    <span class="vam-count-badge vam-count-badge--hook" data-filter="hook" title="Click to filter: rows with a Hook">
                        Hook: <span data-count="hook">0</span>
                    </span>
                    <select id="vamUserFilter" class="form-select form-select-sm" title="Filter rows by assigned creator (user)">
                        <option value="">Creator</option>
                    </select>
                    <span class="vam-count-badge vam-count-badge--checked" data-filter="checked" title="Click to filter: checked rows">
                        Checked: <span data-count="checked">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--unchecked" data-filter="unchecked" title="Click to filter: rows not yet checked">
                        Unchecked: <span data-count="unchecked">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--checkednoad" data-filter="checkednoad" title="Click to filter: rows that are checked but not marked AD">
                        Checked, No AD: <span data-count="checkednoad">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--ad" data-filter="ad" title="Click to filter: rows marked AD">
                        AD: <span data-count="ad">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--redo" data-filter="redo" title="Click to filter: rows marked REDO">
                        Redo: <span data-count="redo">0</span>
                    </span>
                    <span class="vam-count-badge vam-count-badge--redone" data-filter="redone" title="Click to filter: rows marked REDONE">
                        Redone: <span data-count="redone">0</span>
                    </span>
                    <input type="text" id="vamSearch" class="form-control form-control-sm" placeholder="Search across all columns…">
                    </div>
                </div>
            </div>

            <div class="card-body" style="padding: 0;">
                <div id="vam-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                    <div id="video-ads-master-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: create / edit a video ad row --}}
    <div class="modal fade" id="vamRowModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%); color: #fff;">
                    <h5 class="modal-title" id="vamRowModalTitle">
                        <i class="fas fa-video me-2"></i>Add Video Ad
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="vamRowForm" autocomplete="off">
                        <input type="hidden" id="vam_id">

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">SKU / Parent / Group <span class="text-danger">*</span></label>
                                <select id="vam_target_type" class="form-select" required>
                                    <option value="">— Select —</option>
                                    <option value="sku">SKU</option>
                                    <option value="parent">Parent</option>
                                    <option value="group">Group</option>
                                </select>
                            </div>

                            <div class="col-md-8">
                                <label class="form-label fw-semibold">Name</label>
                                <input type="text" id="vam_name" class="form-control" placeholder="Ad name / label">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Channel</label>
                                <input type="text" id="vam_channel" class="form-control" list="vam-channels-list" placeholder="Pick or type a channel">
                                <datalist id="vam-channels-list"></datalist>
                            </div>

                            <div class="col-md-8">
                                <label class="form-label fw-semibold">Audience</label>
                                <div class="d-flex gap-2 align-items-start">
                                    <div class="flex-grow-1">
                                        <select id="vam_audience" class="form-select" multiple></select>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary" id="vamAudienceManageBtn" title="Manage audience tags (add / edit / delete)">
                                        <i class="fas fa-cog"></i>
                                    </button>
                                </div>
                                <div class="form-text">Pick one or more tags. Type to add a new audience.</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Hook</label>
                                <div class="d-flex gap-2 align-items-start">
                                    <div class="flex-grow-1">
                                        <select id="vam_hook_name" class="form-select" multiple></select>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary" id="vamHookManageBtn" title="Manage hook tags (add / edit / delete)">
                                        <i class="fas fa-cog"></i>
                                    </button>
                                </div>
                                <div class="form-text">Pick one or more tags. Type to add a new hook.</div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Hook Message</label>
                                <input type="text" id="vam_hook" class="form-control" placeholder="Hook copy / message">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Upload video</label>
                                <input type="file" id="vam_video" class="form-control" accept="video/mp4,video/webm,video/quicktime,video/ogg,.mp4,.webm,.mov,.m4v,.mkv,.ogv,.ogg">
                                <div class="form-text" id="vam_video_note">Upload the video here. After you save, its picture shows in the Thumb column like the other rows. Leave this empty to keep using the link below.</div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Link</label>
                                <input type="url" id="vam_link" class="form-control" placeholder="https://…">
                                <div class="form-text" id="vam_link_note">A link icon will be shown in the table when a URL is set.</div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold"><i class="fab fa-tiktok me-1"></i>Upload TikTok video</label>
                                <input type="file" id="vam_tiktok_video" class="form-control" accept="video/mp4,video/webm,video/quicktime,video/ogg,.mp4,.webm,.mov,.m4v,.mkv,.ogv,.ogg">
                                <div class="form-text" id="vam_tiktok_video_note">The TikTok video of this row. Its picture shows in the TikTok Thumb column. Leave this empty to keep using the TikTok link below.</div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold"><i class="fab fa-tiktok me-1"></i>TikTok link</label>
                                <input type="url" id="vam_tiktok_link" class="form-control" placeholder="https://…">
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="vamRowSaveBtn">
                        <i class="fas fa-save me-1"></i>Save
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: add/edit a single HOOK option (name + default message/link). --}}
    <div class="modal fade" id="vamAddHookModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="vamAddHookModalTitle">Add Hook</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="vamEditingHookId" value="">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Hook name <span class="text-danger">*</span></label>
                            <input type="text" id="vamNewHookName" class="form-control" placeholder="e.g. Curiosity Hook" autocomplete="off">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Default Hook Message</label>
                            <input type="text" id="vamNewHookMessage" class="form-control" placeholder="e.g. Tired of cables that crackle?" autocomplete="off">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Default Link</label>
                            <input type="url" id="vamNewHookLink" class="form-control" placeholder="https://…" autocomplete="off">
                            <div class="form-text">When a single hook tag is picked on a row, Hook Message and Link can auto-fill from these defaults.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="vamSaveNewHookBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: pick one or more AUDIENCE / HOOK tags for a single row. --}}
    <div class="modal fade" id="vamPickTagsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="vamPickTagsTitle">Select options</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="text" id="vamPickTagsSearch" class="form-control form-control-sm mb-3" placeholder="Search options…">
                    <div id="vamPickTagsList" class="border rounded" style="max-height: 360px; overflow: auto;">
                        <div class="text-muted text-center py-3">Loading…</div>
                    </div>
                    <div class="input-group mt-3">
                        <input type="text" id="vamPickTagsNew" class="form-control form-control-sm" placeholder="Add a new option…" autocomplete="off">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="vamPickTagsAddNewBtn">
                            <i class="fas fa-plus me-1"></i>Add
                        </button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="vamPickTagsApplyBtn">
                        <i class="fas fa-check me-1"></i>Apply
                    </button>
                </div>
            </div>
        </div>
    </div>

    <input type="file" id="vamTiktokPick" accept="video/mp4,video/webm,video/quicktime,video/ogg,.mp4,.webm,.mov,.m4v,.mkv,.ogv,.ogg" style="display: none;">
    <div id="vamCreatorMenu" class="vam-creator-menu" hidden>
        <div id="vamCreatorMenuOptions"></div>
        <button type="button" id="vamCreatorMenuAdd" class="vam-creator-menu-add">
            <i class="fas fa-plus"></i> Add option
        </button>
        <div id="vamCreatorMenuNew" class="vam-creator-menu-new" hidden>
            <input type="text" id="vamCreatorMenuSearch" class="form-control form-control-sm" placeholder="Search user name…">
            <div id="vamCreatorMenuUsers"></div>
        </div>
    </div>

    {{-- Modal: manage HOOK tag options (add / edit / delete). --}}
    <div class="modal fade" id="vamHookManageModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-anchor me-2"></i>Manage Hooks</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="text-muted small">Hooks used on rows are listed here. Edit to set default message/link.</div>
                        <button type="button" class="btn btn-sm btn-primary" id="vamHookManageAddBtn">
                            <i class="fas fa-plus me-1"></i>Add Hook
                        </button>
                    </div>
                    <div id="vamHookManageList" class="border rounded px-3">
                        <div class="text-muted text-center py-3">Loading…</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: manage AUDIENCE tag options (add / edit / delete). Options
         are shared via video_ad_audience_options and also seeded from any
         audiences already used on rows. --}}
    <div class="modal fade" id="vamAudienceManageModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-users me-2"></i>Manage Audiences</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="input-group mb-3">
                        <input type="text" id="vamAudienceNewName" class="form-control" placeholder="New audience name…" autocomplete="off">
                        <button type="button" class="btn btn-primary" id="vamAudienceAddBtn">
                            <i class="fas fa-plus me-1"></i>Add
                        </button>
                    </div>
                    <div id="vamAudienceManageList" class="border rounded px-3">
                        <div class="text-muted text-center py-3">Loading…</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Hover popup: shows the REDO note. Only the user who ticked REDO sees the Edit button. --}}
    <div id="vamRedoPop">
        <div class="vam-pop-head">
            <span class="vam-pop-title"><i class="fas fa-rotate-left me-1"></i>Redo note</span>
            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" id="vamRedoPopEdit" style="display:none;">Edit</button>
        </div>
        <div class="vam-pop-meta" id="vamRedoPopMeta"></div>
        <div class="vam-pop-text" id="vamRedoPopText"></div>
    </div>

    {{-- Modal: note captured when a row is marked REDO. --}}
    <div class="modal fade" id="vamRedoNoteModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title"><i class="fas fa-rotate-left me-2"></i>Redo note</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <textarea id="vamRedoNoteInput" class="form-control" rows="3" maxlength="2000"
                              placeholder="What needs to be redone?"></textarea>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary btn-sm" id="vamRedoNoteSave">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: video quality checklist for a single row (20 checkpoints with checkboxes). --}}
    <div class="modal fade" id="vamChecklistModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-list-check me-2"></i>Video Checklist
                        <small class="text-muted ms-2" id="vamChecklistSubtitle"></small>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <table class="table table-sm table-bordered mb-0" id="vamChecklistTable">
                        <thead>
                            <tr>
                                <th style="width:50px;" class="text-center">
                                    <input type="checkbox" class="form-check-input vam-cl-box" id="vamChecklistAll" title="Select / clear all">
                                </th>
                                <th style="width:50px;" class="text-center">No</th>
                                <th style="width:190px;">Checkpoint</th>
                                <th>What to Check</th>
                                <th>Why It Matters</th>
                                <th style="width:50px;" class="text-center">Note</th>
                            </tr>
                        </thead>
                        <tbody id="vamChecklistBody"></tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <span class="me-auto fw-semibold" id="vamChecklistProgress"></span>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="vamChecklistSave">Save</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: check/uncheck audit trail for a single row. Populated on
         demand from GET /video-ads-master/{id}/check-history. --}}
    <div class="modal fade" id="vamCheckHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-clock-rotate-left me-2"></i>Check History</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="vamCheckHistoryBody">
                        <div class="text-muted text-center py-3">Loading…</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        (function () {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const currentUserName = @json(auth()->user()?->name ?? 'System');

            // ── State ──────────────────────────────────────────────────────────
            let table              = null;
            let channelOptions     = [];
            let hookOptions        = [];     // [{id, name, hook, link}, …]
            let audienceOptions    = [];     // [{id, name}, …] from video_ad_audience_options
            let creatorOptions     = [];     // dropdown options: Mariya, Rahul, then any added names
            let moreUserOptions    = [];     // all users from the user table, for + Add option
            let rowModal           = null;   // bootstrap.Modal — Add / Edit form
            let addHookModal       = null;   // bootstrap.Modal — add / edit one hook
            let hookManageModal    = null;   // bootstrap.Modal — manage hook tags
            let audienceManageModal = null;  // bootstrap.Modal — manage audience tags
            let pickTagsModal      = null;   // bootstrap.Modal — pick tags for a row cell
            let checkHistoryModal  = null;   // bootstrap.Modal — per-row check audit trail
            let checklistModal     = null;   // bootstrap.Modal — video quality checklist
            let checklistRow       = null;   // Tabulator row whose checklist is open
            let redoNoteModal      = null;   // bootstrap.Modal — note when marking REDO
            let redoNoteRow        = null;   // Tabulator row awaiting a redo note
            let redoNoteSaved      = false;  // true once Save was clicked (so hide doesn't revert)
            let creatorMenuRow     = null;
            let creatorMenuKind    = '';     // '' = Creator column, 't' = T Creator column
            let editingId          = null;   // id of the row currently in the form (null = add mode)
            let editingHookId      = null;   // id of hook option being edited in Add Hook modal
            let pickTagsContext    = null;   // { row, field: 'audience'|'hook_name' }

            // ── Helpers ────────────────────────────────────────────────────────
            function escapeHtml(s) {
                if (s === null || s === undefined) return '';
                return String(s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function showToast(message, type = 'info') {
                const colors = { success: 'bg-success', error: 'bg-danger', info: 'bg-primary', warning: 'bg-warning' };
                const html = `
                    <div class="toast align-items-center text-white ${colors[type] || colors.info} border-0" role="alert">
                        <div class="d-flex">
                            <div class="toast-body">${escapeHtml(message)}</div>
                            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                        </div>
                    </div>`;
                const container = document.querySelector('.toast-container');
                const wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                const el = wrapper.firstElementChild;
                container.appendChild(el);
                const toast = new bootstrap.Toast(el, { delay: 2500 });
                toast.show();
                el.addEventListener('hidden.bs.toast', () => el.remove());
            }

            function isLikelyUrl(value) {
                if (!value) return false;
                const v = String(value).trim();
                return /^(https?:)?\/\//i.test(v) || /^www\./i.test(v) || v.charAt(0) === '/';
            }
            function normalizeUrl(value) {
                const v = String(value || '').trim();
                if (!v) return '';
                if (/^https?:\/\//i.test(v)) return v;
                if (/^\/\//.test(v))         return 'https:' + v;
                if (/^www\./i.test(v))       return 'https://' + v;
                return v;
            }

            // ── Formatters ─────────────────────────────────────────────────────

            const TARGET_LABELS = { sku: 'SKU', parent: 'Parent', group: 'Group' };

            function targetFormatter(cell) {
                const type = String(cell.getValue() || '').toLowerCase();
                if (!type) return '<span class="vam-dash">—</span>';
                if (!TARGET_LABELS[type]) return escapeHtml(type);
                return `<span class="vam-target-pill ${type}">${TARGET_LABELS[type]}</span>`;
            }

            function plainFormatter(cell) {
                const v = cell.getValue();
                if (v === null || v === undefined || v === '') return '<span class="vam-dash">—</span>';
                return escapeHtml(v);
            }

            // Strip a trailing " Hook" from labels so choices read as
            // "Content Creator" instead of "Content Creator Hook".
            function displayHookName(name) {
                const s = String(name || '').trim();
                const stripped = s.replace(/\s+hook$/i, '').trim();
                return stripped || s;
            }

            function normalizeHookName(name) {
                return displayHookName(name);
            }

            // AUDIENCE / HOOK multi-tags are stored pipe-delimited ("A | B")
            // so names can contain commas. Existing single-value cells stay
            // as one tag.
            function parseTags(value) {
                if (value === null || value === undefined) return [];
                if (Array.isArray(value)) {
                    return value.map(v => String(v).trim()).filter(Boolean);
                }
                const s = String(value).trim();
                if (!s) return [];
                if (s.charAt(0) === '[') {
                    try {
                        const arr = JSON.parse(s);
                        if (Array.isArray(arr)) {
                            return arr.map(v => String(v).trim()).filter(Boolean);
                        }
                    } catch (_) { /* fall through */ }
                }
                if (s.indexOf('|') !== -1) {
                    return s.split('|').map(v => v.trim()).filter(Boolean);
                }
                return [s];
            }

            function formatTags(tags) {
                const list = (tags || []).map(v => String(v).trim()).filter(Boolean);
                // De-dupe while preserving order.
                const seen = new Set();
                const unique = [];
                list.forEach(t => {
                    if (seen.has(t)) return;
                    seen.add(t);
                    unique.push(t);
                });
                return unique.length ? unique.join(' | ') : '';
            }

            function tagFormatter(modifier) {
                return function (cell) {
                    const tags = parseTags(cell.getValue());
                    const pills = tags.length
                        ? tags.map(t => {
                            const label = modifier === 'hook' ? displayHookName(t) : t;
                            return `<span class="vam-tag vam-tag--${modifier}" title="${escapeHtml(label)}">${escapeHtml(label)}</span>`;
                        }).join('')
                        : '<span class="vam-dash">—</span>';
                    return `<div class="vam-tag-cell">${pills}<button type="button" class="vam-tag-add-btn" title="Choose options" data-tag-field="${modifier === 'hook' ? 'hook_name' : 'audience'}"><i class="fas fa-plus"></i></button></div>`;
                };
            }
            const audienceFormatter = tagFormatter('audience');
            const hookFormatter     = tagFormatter('hook');

            // kind 't' = the T Creator column (creators of the TikTok video).
            function assignedCreators(data, kind) {
                const list = kind === 't' ? (data && data.t_creators) : (data && data.creators);
                return (Array.isArray(list) ? list : [])
                    .filter(c => Number(c && c.user_id) > 0);
            }

            function mergeCreatorOption(user) {
                if (!user || !Number(user.id)) return;
                if (creatorOptions.some(o => Number(o.id) === Number(user.id))) return;
                creatorOptions.push({ id: Number(user.id), name: user.name });
            }

            function mergeCreatorOptionsFromRows(rows) {
                (rows || []).forEach(row => {
                    assignedCreators(row).forEach(c => mergeCreatorOption({ id: c.user_id, name: c.name }));
                });
            }

            function creatorEntryHtml(creator) {
                const name = escapeHtml(creator.name || '');
                const date = creator.created_at
                    ? `<span class="vam-creator-date">${escapeHtml(creator.created_at)}</span>`
                    : '';
                return `<span class="vam-creator-entry"><span class="vam-creator-name">${name}</span>${date}</span>`;
            }

            const creatorFormatter  = (cell) => creatorCellHtml(cell, '');
            const tCreatorFormatter = (cell) => creatorCellHtml(cell, 't');

            function creatorCellHtml(cell, kind) {
                const creators = assignedCreators(cell.getRow().getData(), kind);
                if (!creators.length) {
                    return `<button type="button" class="vam-creator-toggle"><span class="vam-creator-toggle-label is-empty">Select</span><i class="fas fa-chevron-down"></i></button>`;
                }
                const label = creators.map(creatorEntryHtml).join('');
                const title = creators.map(c => [c.name, c.created_at].filter(Boolean).join(' · ')).join('\n');
                return `<button type="button" class="vam-creator-toggle" title="${escapeHtml(title)}"><span class="vam-creator-toggle-label">${label}</span><i class="fas fa-chevron-down"></i></button>`;
            }

            function closeCreatorMenu() {
                const menu = document.getElementById('vamCreatorMenu');
                if (menu) menu.hidden = true;
                document.getElementById('vamCreatorMenuNew').hidden = true;
                document.getElementById('vamCreatorMenuSearch').value = '';
                creatorMenuRow = null;
                creatorMenuKind = '';
            }

            function renderCreatorMenuOptions() {
                const wrap = document.getElementById('vamCreatorMenuOptions');
                const assigned = assignedCreators(creatorMenuRow && creatorMenuRow.getData(), creatorMenuKind);
                const byId = new Map(assigned.map(c => [Number(c.user_id), c]));
                wrap.innerHTML = (creatorOptions || []).map(o => {
                    const current = byId.get(Number(o.id));
                    const on = current ? ' is-selected' : '';
                    const date = current && current.created_at
                        ? `<span class="vam-creator-menu-date">${escapeHtml(current.created_at)}</span>`
                        : '';
                    return `<button type="button" class="vam-creator-menu-item${on}" data-user-id="${Number(o.id)}"><span class="vam-creator-menu-item-text"><span>${escapeHtml(o.name)}</span>${date}</span></button>`;
                }).join('');
            }

            function renderCreatorMenuUsers() {
                const wrap = document.getElementById('vamCreatorMenuUsers');
                const have = new Set((creatorOptions || []).map(o => Number(o.id)));
                const q = (document.getElementById('vamCreatorMenuSearch').value || '').trim().toLowerCase();
                let options = (moreUserOptions || []).filter(o => !have.has(Number(o.id)));
                if (q) options = options.filter(o => String(o.name || '').toLowerCase().includes(q));
                wrap.innerHTML = options.length
                    ? options.map(o => `<button type="button" class="vam-creator-menu-user" data-user-id="${Number(o.id)}">${escapeHtml(o.name)}</button>`).join('')
                    : '<div class="text-muted small px-1 py-2">No more users.</div>';
            }

            function openCreatorMenu(row, toggleEl, kind) {
                creatorMenuRow = row;
                creatorMenuKind = kind || '';
                const menu = document.getElementById('vamCreatorMenu');
                document.getElementById('vamCreatorMenuNew').hidden = true;
                document.getElementById('vamCreatorMenuSearch').value = '';
                renderCreatorMenuOptions();
                const rect = toggleEl.getBoundingClientRect();
                menu.hidden = false;
                menu.style.left = `${Math.max(8, rect.left)}px`;
                menu.style.top = `${rect.bottom + 4}px`;
            }

            function addCreatorOption(userId) {
                const user = (moreUserOptions || []).find(o => Number(o.id) === Number(userId));
                if (!user) return;
                mergeCreatorOption(user);
                if (creatorMenuRow) addCreatorName(creatorMenuRow, user.id);
                renderCreatorMenuOptions();
                document.getElementById('vamCreatorMenuNew').hidden = true;
                closeCreatorMenu();
            }

            function addCreatorName(row, userId) {
                const id = Number(userId);
                if (!id || !row) return;
                const kind = creatorMenuKind;
                const taken = new Set(assignedCreators(row.getData(), kind).map(c => Number(c.user_id)));
                if (taken.has(id)) {
                    closeCreatorMenu();
                    return;
                }
                const userIds = assignedCreators(row.getData(), kind).map(c => Number(c.user_id));
                userIds.push(id);
                saveCreators(row, userIds, kind);
                closeCreatorMenu();
            }

            function saveCreators(row, userIds, kind) {
                const data = row.getData();
                if (!data.id) return;

                fetch(`/video-ads-master/${data.id}/${kind === 't' ? 'tiktok-creators' : 'creators'}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ user_ids: userIds }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to save creator', 'error');
                        return;
                    }
                    row.update(kind === 't' ? { t_creators: j.creators || [] } : { creators: j.creators || [] });
                    (j.creators || []).forEach(c => mergeCreatorOption({ id: c.user_id, name: c.name }));
                })
                .catch(e => { console.error(e); showToast('Network error while saving creator', 'error'); });
            }

            // Open the pick-tags modal for a row's AUDIENCE or HOOK cell.
            function openPickTagsModal(row, field) {
                pickTagsContext = { row, field };
                const isHook = field === 'hook_name';
                document.getElementById('vamPickTagsTitle').textContent = isHook ? 'Select Hooks' : 'Select Audiences';
                document.getElementById('vamPickTagsSearch').value = '';
                document.getElementById('vamPickTagsNew').value = '';
                document.getElementById('vamPickTagsNew').placeholder = isHook ? 'Add a new hook…' : 'Add a new audience…';
                renderPickTagsList();
                pickTagsModal.show();
            }

            // One entry per hook *type* ("Content Creator Hook" and
            // "Content Creator" collapse to a single "Content Creator").
            function uniqueHookOptions() {
                const byKey = new Map();
                (hookOptions || []).forEach(o => {
                    const clean = displayHookName(o.name);
                    const key = clean.toLowerCase();
                    if (!key) return;
                    const prev = byKey.get(key);
                    if (!prev) {
                        byKey.set(key, { ...o, name: clean });
                        return;
                    }
                    byKey.set(key, {
                        ...prev,
                        name: clean,
                        hook: prev.hook || o.hook || '',
                        link: prev.link || o.link || '',
                    });
                });
                return Array.from(byKey.values()).sort((a, b) =>
                    a.name.localeCompare(b.name, undefined, { sensitivity: 'base' })
                );
            }

            function getPickTagOptions() {
                if (!pickTagsContext) return [];
                if (pickTagsContext.field === 'hook_name') {
                    return uniqueHookOptions().map(o => ({ name: o.name }));
                }
                // Audiences: unique by case-insensitive name.
                const byKey = new Map();
                (audienceOptions || []).forEach(o => {
                    const key = String(o.name || '').trim().toLowerCase();
                    if (!key || byKey.has(key)) return;
                    byKey.set(key, { name: o.name });
                });
                return Array.from(byKey.values()).sort((a, b) =>
                    a.name.localeCompare(b.name, undefined, { sensitivity: 'base' })
                );
            }

            function renderPickTagsList() {
                const wrap = document.getElementById('vamPickTagsList');
                if (!wrap || !pickTagsContext) return;

                const isHook = pickTagsContext.field === 'hook_name';
                const selectedRaw = parseTags(pickTagsContext.row.getData()[pickTagsContext.field]);
                const selected = new Set(
                    selectedRaw.map(n => (isHook ? displayHookName(n) : n).toLowerCase())
                );
                const q = (document.getElementById('vamPickTagsSearch').value || '').trim().toLowerCase();
                let options = getPickTagOptions();

                // Include any currently-selected tags that aren't in the master list yet.
                selectedRaw.forEach(name => {
                    const clean = isHook ? displayHookName(name) : name;
                    if (!options.some(o => o.name.toLowerCase() === clean.toLowerCase())) {
                        options = options.concat([{ name: clean }]);
                    }
                });

                if (q) {
                    options = options.filter(o => o.name.toLowerCase().includes(q));
                }

                if (!options.length) {
                    wrap.innerHTML = '<div class="text-muted text-center py-3">No options found.</div>';
                    return;
                }

                wrap.innerHTML = options.map(o => {
                    const checked = selected.has(o.name.toLowerCase()) ? 'checked' : '';
                    const cls = selected.has(o.name.toLowerCase()) ? 'is-checked' : '';
                    return `
                        <label class="vam-pick-option ${cls}">
                            <input type="checkbox" value="${escapeHtml(o.name)}" ${checked}>
                            <span class="vam-pick-option-label">${escapeHtml(o.name)}</span>
                        </label>`;
                }).join('');
            }

            function applyPickTagsSelection() {
                if (!pickTagsContext) return;
                const wrap = document.getElementById('vamPickTagsList');
                const checked = Array.from(wrap.querySelectorAll('input[type="checkbox"]:checked'))
                    .map(el => el.value.trim())
                    .filter(Boolean);
                const { row, field } = pickTagsContext;
                const tags = field === 'hook_name'
                    ? parseTags(checked.map(normalizeHookName))
                    : parseTags(checked);

                row.update({ [field]: tags });

                if (field === 'audience') {
                    tags.forEach(t => {
                        if (!audienceOptionNames().includes(t)) createAudienceOption(t);
                    });
                    const cell = row.getCell('audience');
                    if (cell) persistCell(cell);
                } else {
                    tags.forEach(t => {
                        if (!hookOptionNames().includes(t)) createHookOption(t);
                    });
                    if (tags.length === 1) {
                        const known = findHook(tags[0]) || findHook(checked[0]);
                        if (known) applyHookDefaultsToRow(row, known);
                    }
                    const cell = row.getCell('hook_name');
                    if (cell) persistCell(cell);
                }

                pickTagsModal.hide();
                pickTagsContext = null;
                showToast('Selection saved', 'success');
            }

            function addNewOptionInPickModal() {
                if (!pickTagsContext) return;
                const input = document.getElementById('vamPickTagsNew');
                const name = (input.value || '').trim();
                if (!name) { showToast('Enter a name', 'warning'); return; }

                const done = () => {
                    // Re-render with the new option pre-checked on the working set.
                    const current = parseTags(pickTagsContext.row.getData()[pickTagsContext.field]);
                    if (!current.includes(name)) {
                        pickTagsContext.row.update({
                            [pickTagsContext.field]: current.concat([name]),
                        });
                    }
                    input.value = '';
                    renderPickTagsList();
                    showToast('Option added', 'success');
                };

                if (pickTagsContext.field === 'hook_name') {
                    const normalized = normalizeHookName(name);
                    createHookOption(normalized).then(opt => {
                        if (!opt) return;
                        // Ensure the working selection uses the normalized name.
                        const current = parseTags(pickTagsContext.row.getData().hook_name)
                            .filter(t => t !== name);
                        if (!current.includes(normalized)) current.push(normalized);
                        pickTagsContext.row.update({ hook_name: current });
                        input.value = '';
                        renderPickTagsList();
                        showToast('Option added', 'success');
                    });
                } else {
                    createAudienceOption(name).then(opt => { if (opt) done(); });
                }
            }

            function linkFormatter(cell) {
                const v = cell.getValue();
                if (!v || !String(v).trim()) {
                    // No link yet: if the checklist isn't fully done, say why in red.
                    const rowData = cell.getRow().getData();
                    if (rowData && rowData.id && !canEditLink(rowData)) {
                        return `<span class="vam-link-locked" title="${escapeHtml(LINK_LOCKED_MSG)}">Complete checklist (${checklistDone(rowData)}/${LINK_MIN_POINTS} needed)</span>`;
                    }
                    return '<span class="vam-dash">—</span>';
                }
                const url = playableLink(v);
                if (!url) return '<span class="vam-dash">—</span>';
                return `<a href="${escapeHtml(url)}" target="_blank" rel="noopener" class="vam-link-icon" title="Open link"><i class="fas fa-link"></i></a>`;
            }

            // Uploaded videos are stored as /video-ads-master/file/… so they play
            // on whatever host the page is open on.
            function playableLink(value) {
                const url = normalizeUrl(value);
                if (!isLikelyUrl(url)) return '';
                try {
                    const parsed = new URL(url, location.origin);
                    if (/\/video-ads-master\/file\/\d+\//i.test(parsed.pathname)) {
                        return parsed.pathname;
                    }
                } catch (e) {}
                return url;
            }

            function extractYoutubeId(value) {
                const s = String(value || '');
                const m = s.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/|youtube\.com\/shorts\/|youtube\.com\/live\/)([a-zA-Z0-9_-]{11})/);
                return m ? m[1] : '';
            }

            // How to preview the LINK cell. The thumb is the picture file in
            // that link (jpg/png next to the video, or the image itself).
            function thumbKind(url, row) {
                let parsed;
                try { parsed = new URL(url, location.origin); } catch (e) { return null; }
                const host = parsed.hostname.replace(/^www\./i, '').toLowerCase();
                const path = decodeURIComponent(parsed.pathname || '');
                const videoExt = /\.(mp4|webm|mov|m4v|ogg|ogv|mkv)$/i.test(path);
                const imageExt = /\.(png|jpe?g|gif|webp|avif|bmp)$/i.test(path);
                const dropbox = host === 'dropbox.com' || host.endsWith('.dropbox.com') || host === 'dropboxusercontent.com' || host.endsWith('.dropboxusercontent.com');
                const hooks = parseTags(row && row.hook_name).map(displayHookName).join('|');
                const dropboxImage = '/video-ads-master/thumb?u=' + encodeURIComponent(url) + '&hooks=' + encodeURIComponent(hooks);
                const dropboxVideo = videoExt || (/\/scl\/fi\//i.test(path) && !imageExt);

                const yt = extractYoutubeId(url);
                if (yt) return { type: 'image', src: 'https://i.ytimg.com/vi/' + yt + '/hqdefault.jpg' };

                const drive = url.match(/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/);
                if (drive) return { type: 'image', src: 'https://drive.google.com/thumbnail?id=' + drive[1] + '&sz=w640' };

                const ownDrive = path.match(/\/drive\/s\/([A-Za-z0-9]{20,64})(?:\/(.*))?$/);
                if (ownDrive && (host === 'inventory.5coremanagement.com' || host.endsWith('.5coremanagement.com') || host === 'localhost' || host === location.hostname.replace(/^www\./i, '').toLowerCase())) {
                    if (imageExt) return { type: 'image', src: parsed.pathname + parsed.search };
                    const token = ownDrive[1];
                    const rest = ownDrive[2] || '';
                    const poster = '/drive/s/' + token + '/poster?hooks=' + encodeURIComponent(hooks);
                    const raw = rest === '' ? ('/drive/s/' + token + '/raw') : (parsed.pathname + parsed.search);
                    return { type: 'image', src: poster, video: raw };
                }

                if (dropbox) {
                    if (/\/sh\//i.test(path) && !/\/scl\/(?:fo|fi)\//i.test(path)) return { type: 'folder' };
                    const video = dropboxVideo ? ('/video-ads-master/media?u=' + encodeURIComponent(url)) : '';
                    return { type: 'image', src: dropboxImage, video: video };
                }

                if (/\/video-ads-master\/file\/\d+\//i.test(parsed.pathname) && videoExt) {
                    return { type: 'image', src: parsed.pathname, video: parsed.pathname, href: parsed.pathname };
                }

                if (imageExt) return { type: 'image', src: url };
                if (videoExt) return { type: 'image', src: url, video: url };
                return null;
            }

            window._vamThumbFail = function (el) {
                const box = el.closest('.vam-thumb-box');
                if (!box) return;
                const videoUrl = box.getAttribute('data-video') || '';
                if (el.tagName === 'IMG' && videoUrl) {
                    box.setAttribute('data-video', '');
                    box.setAttribute('data-src', videoUrl);
                    const video = document.createElement('video');
                    video.muted = true;
                    video.defaultMuted = true;
                    video.playsInline = true;
                    video.preload = 'metadata';
                    video.src = videoUrl + '#t=0.2';
                    video.addEventListener('error', function () { window._vamThumbFail(video); });
                    el.replaceWith(video);
                    return;
                }
                box.outerHTML = '<span class="vam-dash">—</span>';
            };

            function thumbFormatter(cell) {
                return thumbHtml(cell.getRow().getData(), 'link');
            }

            // TIKTOK THUMB: the picture of the row's TikTok video, plus a button to upload one straight from the cell.
            function tiktokThumbFormatter(cell) {
                const data = cell.getRow().getData();
                const upload = data && data.id
                    ? '<button type="button" class="vam-tt-upload" title="Upload TikTok video"><i class="fas fa-upload"></i></button>'
                    : '';
                return `<div class="vam-tt-cell">${thumbHtml(data, 'tiktok_link')}${upload}</div>`;
            }

            function thumbHtml(rowData, field) {
                const url = playableLink(rowData && rowData[field]);
                if (!url) return '<span class="vam-dash">—</span>';
                const kind = thumbKind(url, rowData);
                if (!kind) return '<span class="vam-dash">—</span>';
                const href = kind.href || url;
                if (kind.type === 'folder') {
                    return `<a href="${escapeHtml(href)}" target="_blank" rel="noopener" class="vam-thumb-folder" title="This link is a folder"><i class="fas fa-folder"></i></a>`;
                }
                const videoAttr = kind.video ? ` data-video="${escapeHtml(kind.video)}"` : '';
                return `<a href="${escapeHtml(href)}" target="_blank" rel="noopener" class="vam-thumb-box" data-zoom="image" data-src="${escapeHtml(kind.src)}"${videoAttr} title="Open link"><img src="${escapeHtml(kind.src)}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="window._vamThumbFail(this)"></a>`;
            }

            // Enlarged preview is attached to <body> so the table cannot clip it.
            // A decoded video frame is copied to a canvas (same-origin proxy),
            // which avoids loading the file a second time.
            let vamZoomed = null;
            function vamThumbPop() {
                let pop = document.getElementById('vam-thumb-pop');
                if (pop) return pop;
                pop = document.createElement('div');
                pop.id = 'vam-thumb-pop';
                pop.hidden = true;
                document.body.appendChild(pop);
                return pop;
            }
            function hideThumbPop() {
                const pop = document.getElementById('vam-thumb-pop');
                if (pop) { pop.hidden = true; pop.innerHTML = ''; }
                vamZoomed = null;
            }
            function showThumbPop(box) {
                if (vamZoomed === box) return;
                const pop = vamThumbPop();
                const media = box.querySelector('video, img');
                const src = box.getAttribute('data-src');
                if (!media || !src) return;
                pop.innerHTML = '';
                if (media.tagName === 'VIDEO' && media.readyState >= 2 && media.videoWidth) {
                    try {
                        const canvas = document.createElement('canvas');
                        canvas.width = 840;
                        canvas.height = Math.max(2, Math.round(840 / ((media.videoWidth / media.videoHeight) || (16 / 9))));
                        canvas.getContext('2d').drawImage(media, 0, 0, canvas.width, canvas.height);
                        const shot = document.createElement('img');
                        shot.src = canvas.toDataURL('image/jpeg', 0.86);
                        pop.appendChild(shot);
                    } catch (err) {}
                }
                if (!pop.firstChild) {
                    const img = document.createElement('img');
                    img.src = src;
                    img.referrerPolicy = 'no-referrer';
                    pop.appendChild(img);
                }
                const rect = box.getBoundingClientRect();
                const w = 480, h = 270, gap = 12;
                let left = rect.right + gap;
                if (left + w > window.innerWidth - 8) left = Math.max(8, rect.left - w - gap);
                let top = rect.top + rect.height / 2 - h / 2;
                top = Math.max(8, Math.min(top, window.innerHeight - h - 8));
                pop.style.left = left + 'px';
                pop.style.top = top + 'px';
                pop.hidden = false;
                vamZoomed = box;
            }
            document.addEventListener('mouseover', (e) => {
                const box = e.target.closest && e.target.closest('.vam-thumb-box[data-zoom]');
                if (box) { showThumbPop(box); return; }
                if (vamZoomed) hideThumbPop();
            });
            document.addEventListener('scroll', hideThumbPop, true);
            document.addEventListener('loadedmetadata', (e) => {
                const video = e.target;
                if (!video || video.tagName !== 'VIDEO' || !video.closest('.vam-thumb-box')) return;
                if (video.currentTime < 0.05) {
                    try { video.currentTime = 0.2; } catch (err) {}
                }
            }, true);

            // MISSING column — shows a red dot when the row has no valid link,
            // making it easy to scan for rows that still need one. Rows that
            // already have a link show nothing.
            function missingFormatter(cell) {
                const row = cell.getRow().getData();
                const hasLink = isLikelyUrl(normalizeUrl(row.link));
                if (hasLink) return '';
                return '<span class="vam-missing-dot" title="Link missing"></span>';
            }

            // Human-friendly datetime. Server sends ISO 8601 (datetime cast);
            // fall back to the raw string if it can't be parsed.
            function formatDateTime(v) {
                if (!v) return '';
                const d = new Date(v);
                if (isNaN(d.getTime())) return String(v);
                return d.toLocaleString();
            }

            // CHECK column — a checkbox reflecting is_checked, the user + time
            // stamp of the last check, and a history button. Clicks are wired
            // in the column's cellClick handler (see initTable).
            function checkFormatter(cell) {
                const row     = cell.getRow().getData();
                const checked = !!row.is_checked;
                const by      = row.checked_by ? escapeHtml(row.checked_by) : '';
                const at      = row.checked_at ? escapeHtml(formatDateTime(row.checked_at)) : '';

                let meta = '';
                if (checked && (by || at)) {
                    meta = `<div class="vam-check-meta" title="${by}${at ? ' • ' + at : ''}">`
                         + (by ? `<span class="vam-check-user">${by}</span>` : '')
                         + (at ? `<br>${at}` : '')
                         + `</div>`;
                }

                return `
                    <div class="vam-check-wrap">
                        <div class="vam-check-top">
                            <input type="checkbox" class="vam-check-box form-check-input" ${checked ? 'checked' : ''} title="Mark row as checked / unchecked">
                            <a href="#" class="vam-check-history" title="View check history"><i class="fas fa-clock-rotate-left"></i></a>
                        </div>
                        ${meta}
                    </div>`;
            }

            // CHECKLIST column — icon button (with ticked/total) that opens the
            // video checklist modal. Wired in the column's cellClick handler.
            const CHECKLIST_ITEMS = [
                [1,  'Thumbnail / Cover',      'Is the thumbnail or opening visual eye-catching and clear? Does it make the right audience want to watch?', 'Creates the first impression and can increase the chance of a click/view.'],
                [2,  'Target Audience',        'Is it clear who this video is made for?', 'A focused video usually performs better than a generic one.'],
                [3,  'Audience Match',         'Does the message, visuals and language match the target audience?', 'Improves relevance and conversion potential.'],
                [4,  'Hook',                   'Are the first 1–3 seconds strong enough to stop scrolling?', 'A weak opening can lose viewers immediately.'],
                [5,  'Message Clarity',        'Can viewers quickly understand the main message and what is being sold?', 'Confusion reduces watch time and sales.'],
                [6,  'Product Visibility',     'Is the product shown clearly, properly and early enough?', 'Viewers need to clearly see and understand the product.'],
                [7,  'Product Demonstration',  'Does the video show how the product works or why it is useful?', 'Demonstration can increase trust and purchase intent.'],
                [8,  'Engagement',             'Is the video interesting enough to hold attention?', 'Engaging content can improve retention and ad performance.'],
                [9,  'Watch Till End Potential', 'Does the video give viewers a reason to continue until the end?', 'Higher retention helps the message and CTA reach more viewers.'],
                [10, 'Share Potential',        'Would someone have a reason to send or share this with another person?', 'Shares can increase reach and indicate strong relevance.'],
                [11, 'Like / Reaction Potential', 'Does the video create enough interest, emotion or value to encourage reactions?', 'Positive engagement can indicate audience interest.'],
                [12, 'Pacing',                 'Are there unnecessary pauses, slow sections or repetitive scenes?', 'Better pacing helps maintain attention.'],
                [13, 'Visual Variety',         'Are there enough changes in visuals, angles, text or scenes to maintain interest?', 'Helps prevent viewers from getting bored.'],
                [14, 'Text & Captions',        'Is text easy to read on mobile and are captions used where needed?', 'Improves understanding, especially when sound is off.'],
                [15, 'Sound / Audio',          'Is the voice clear and is music balanced properly?', 'Poor audio can reduce understanding and professionalism.'],
                [16, 'Call to Action',         'Is the CTA clear and does the viewer know exactly what to do next?', 'A clear CTA helps turn attention into action.'],
                [17, 'Sales Potential',        'Does the video create a strong reason or desire to buy?', 'The ultimate goal of a performance ad is conversion.'],
                [18, 'Video Length',           'Is the video between approximately 30–90 seconds, unless a shorter/longer format is strategically required?', 'Keeps the creative concise while allowing enough time to communicate the message.'],
                [19, 'Mobile Friendly',        'Does the video work clearly on a small mobile screen?', 'Most Meta viewers consume ads on mobile.'],
                [20, 'Overall Relevance',      'Does every scene support the message, audience or goal?', 'Removes unnecessary content and strengthens the ad.'],
            ];

            function checklistDone(row) {
                return Array.isArray(row.checklist) ? row.checklist.length : 0;
            }

            // A link can only be added / changed once this many checklist points are ticked.
            const LINK_MIN_POINTS  = 17;
            const LINK_LOCKED_MSG  = `Complete at least ${LINK_MIN_POINTS} of ${CHECKLIST_ITEMS.length} checklist points before adding a link.`;

            function canEditLink(rowData) {
                return !!rowData && (!!rowData.id || !!rowData._draft) && checklistDone(rowData) >= LINK_MIN_POINTS;
            }

            function checklistFormatter(cell) {
                const done  = checklistDone(cell.getRow().getData());
                const total = CHECKLIST_ITEMS.length;
                const cls   = done >= total ? ' is-complete' : (done > 0 ? ' is-partial' : '');
                return `<button type="button" class="vam-checklist-btn${cls}" title="Open checklist (${done}/${total})">
                            <i class="fas fa-list-check"></i><small>${done}/${total}</small>
                        </button>`;
            }

            function updateChecklistProgress() {
                const boxes = document.querySelectorAll('#vamChecklistBody .vam-cl-box');
                let done = 0;
                boxes.forEach(b => {
                    if (b.checked) done++;
                    b.closest('tr').classList.toggle('is-done', b.checked);
                });
                document.querySelectorAll('#vamChecklistBody .vam-cl-note-input').forEach(t => {
                    const btn = document.querySelector(`#vamChecklistBody .vam-cl-note-btn[data-no="${t.dataset.no}"]`);
                    if (btn) btn.classList.toggle('has-note', t.value.trim() !== '');
                });
                const unlocked = done >= LINK_MIN_POINTS;
                document.getElementById('vamChecklistProgress').innerHTML =
                    `${done} / ${boxes.length} completed `
                    + (unlocked
                        ? '<span class="badge bg-success ms-2"><i class="fas fa-lock-open me-1"></i>Link unlocked</span>'
                        : `<span class="badge bg-secondary ms-2"><i class="fas fa-lock me-1"></i>Link locked — tick at least ${LINK_MIN_POINTS} points</span>`);
                document.getElementById('vamChecklistAll').checked = boxes.length > 0 && done === boxes.length;
            }

            function openChecklist(row) {
                const data = row.getData();
                if (!data.id && !data._draft) return;
                checklistRow = row;

                const ticked = new Set((Array.isArray(data.checklist) ? data.checklist : []).map(Number));
                const notes = (data.checklist_notes && typeof data.checklist_notes === 'object') ? data.checklist_notes : {};
                document.getElementById('vamChecklistBody').innerHTML = CHECKLIST_ITEMS.map(it => {
                    const note = notes[it[0]] ? String(notes[it[0]]) : '';
                    return `
                    <tr>
                        <td class="text-center"><input type="checkbox" class="form-check-input vam-cl-box" data-no="${it[0]}" ${ticked.has(it[0]) ? 'checked' : ''}></td>
                        <td class="text-center">${it[0]}</td>
                        <td class="vam-cl-point">${escapeHtml(it[1])}</td>
                        <td>${escapeHtml(it[2])}</td>
                        <td>${escapeHtml(it[3])}</td>
                        <td class="text-center">
                            <button type="button" class="vam-cl-note-btn${note ? ' has-note' : ''}" data-no="${it[0]}" title="Add / edit note">
                                <i class="fas fa-note-sticky"></i>
                            </button>
                        </td>
                    </tr>
                    <tr class="vam-cl-note-row" data-no="${it[0]}" style="${note ? '' : 'display:none;'}">
                        <td></td>
                        <td colspan="5">
                            <textarea class="form-control form-control-sm vam-cl-note-input" data-no="${it[0]}" rows="2" maxlength="2000"
                                      placeholder="Add a note for “${escapeHtml(it[1])}”…">${escapeHtml(note)}</textarea>
                        </td>
                    </tr>`;
                }).join('');

                const label = [data.name, data.target_value].filter(Boolean).join(' — ');
                document.getElementById('vamChecklistSubtitle').textContent = label;
                updateChecklistProgress();
                checklistModal.show();
            }

            function saveChecklist() {
                if (!checklistRow) return;
                const row = checklistRow;
                const data = row.getData();
                const checked = Array.from(document.querySelectorAll('#vamChecklistBody .vam-cl-box:checked'))
                    .map(b => Number(b.dataset.no));
                const notes = {};
                document.querySelectorAll('#vamChecklistBody .vam-cl-note-input').forEach(t => {
                    const v = t.value.trim();
                    if (v) notes[t.dataset.no] = v;
                });

                // Unsaved new row: keep the ticks in the draft; they are sent after the row is created.
                if (data._draft) {
                    row.update({ checklist: checked, checklist_notes: Object.keys(notes).length ? notes : null });
                    checklistModal.hide();
                    showToast('Checklist saved — it will be stored when you save the row', 'success');
                    return;
                }

                const btn = document.getElementById('vamChecklistSave');
                btn.disabled = true;

                fetch(`/video-ads-master/${data.id}/checklist`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ checklist: checked, notes: notes }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to save checklist', 'error');
                        return;
                    }
                    row.update({ checklist: j.row.checklist || [], checklist_notes: j.row.checklist_notes || null });
                    row.reformat();
                    checklistModal.hide();
                    showToast('Checklist saved', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error while saving checklist', 'error'); })
                .finally(() => { btn.disabled = false; });
            }

            // AD column — a checkbox reflecting ad_checked plus the user + time
            // stamp of when the row was marked as an ad. Clicks are wired in
            // the column's cellClick handler (see initTable).
            function adCheckFormatter(cell) {
                const row     = cell.getRow().getData();
                const checked = !!row.ad_checked;
                const by      = row.ad_checked_by ? escapeHtml(row.ad_checked_by) : '';
                const at      = row.ad_checked_at ? escapeHtml(formatDateTime(row.ad_checked_at)) : '';

                let meta = '';
                if (checked && (by || at)) {
                    meta = `<div class="vam-check-meta" title="${by}${at ? ' • ' + at : ''}">`
                         + (by ? `<span class="vam-ad-user">${by}</span>` : '')
                         + (at ? `<br>${at}` : '')
                         + `</div>`;
                }

                return `
                    <div class="vam-check-wrap">
                        <div class="vam-check-top">
                            <input type="checkbox" class="vam-ad-box form-check-input" ${checked ? 'checked' : ''} title="Mark row as an ad">
                        </div>
                        ${meta}
                    </div>`;
            }

            // REDO / REDONE columns — same as AD: a checkbox plus the user + time of the last tick.
            function stampCheckFormatter(flag, boxClass, userClass, title) {
                return function (cell) {
                    const row     = cell.getRow().getData();
                    const checked = !!row[flag];
                    const by      = row[flag + '_by'] ? escapeHtml(row[flag + '_by']) : '';
                    const at      = row[flag + '_at'] ? escapeHtml(formatDateTime(row[flag + '_at'])) : '';

                    let meta = '';
                    if (checked && (by || at)) {
                        meta = `<div class="vam-check-meta" title="${by}${at ? ' • ' + at : ''}">`
                             + (by ? `<span class="${userClass}">${by}</span>` : '')
                             + (at ? `<br>${at}` : '')
                             + `</div>`;
                    }

                    // REDO only: hovering a ticked cell opens the note popup (see redoHover below).
                    const isRedo   = flag === 'redo_checked' && checked;
                    const wrapAttr = isRedo ? ` class="vam-check-wrap vam-redo-hover" data-row-id="${row.id}"` : ' class="vam-check-wrap"';

                    return `
                        <div${wrapAttr}>
                            <div class="vam-check-top">
                                <input type="checkbox" class="${boxClass} form-check-input" ${checked ? 'checked' : ''} title="${title}">
                            </div>
                            ${meta}
                            ${isRedo && row.redo_note ? '<div class="vam-redo-note-flag"><i class="fas fa-note-sticky"></i></div>' : ''}
                        </div>`;
                };
            }
            const redoFormatter   = stampCheckFormatter('redo_checked',   'vam-redo-box',   'vam-redo-user',   'Mark row as redo');
            const redoneFormatter = stampCheckFormatter('redone_checked', 'vam-redone-box', 'vam-redone-user', 'Mark redo as done');

            // ── Inline editors ─────────────────────────────────────────────────
            // All three pickers below use Tabulator's built-in `list` editor,
            // which renders its popup attached to <body> so it doesn't get
            // clipped by the small cell.

            const TARGET_TYPE_OPTIONS = [
                { value: 'sku',    label: 'SKU'    },
                { value: 'parent', label: 'Parent' },
                { value: 'group',  label: 'Group'  },
            ];
            function buildChannelLookup() { return (channelOptions || []).map(c => ({ value: c, label: c })); }

            function audienceOptionNames() {
                return (audienceOptions || []).map(o => o.name);
            }

            function setAudienceOptions(list) {
                audienceOptions = Array.isArray(list) ? list : [];
                // Keep the form Select2 in sync whenever the option list changes.
                const sel = document.getElementById('vam_audience');
                let selected = [];
                if (sel) {
                    selected = $(sel).hasClass('select2-hidden-accessible')
                        ? ($(sel).val() || [])
                        : Array.from(sel.selectedOptions).map(o => o.value);
                }
                rebuildAudienceSelect(selected);
                renderAudienceManageList();
            }

            // Rebuild the form's multi-select Select2 from audienceOptions.
            function rebuildAudienceSelect(selected) {
                const sel = document.getElementById('vam_audience');
                if (!sel) return;
                const chosen = Array.isArray(selected) ? selected : parseTags(selected);

                if ($(sel).hasClass('select2-hidden-accessible')) {
                    $(sel).off('select2:select.vamAudience');
                    $(sel).select2('destroy');
                }

                sel.innerHTML = '';
                const names = audienceOptionNames();
                // Include any currently-selected tags that aren't in the master
                // list yet so Select2 can still show them.
                chosen.forEach(name => {
                    if (!names.includes(name)) names.push(name);
                });
                names.forEach(name => {
                    const o = document.createElement('option');
                    o.value = name;
                    o.textContent = name;
                    if (chosen.includes(name)) o.selected = true;
                    sel.appendChild(o);
                });

                $(sel).select2({
                    theme: 'bootstrap-5',
                    placeholder: 'Select one or more audiences…',
                    allowClear: true,
                    tags: true,
                    closeOnSelect: false,
                    width: '100%',
                    dropdownParent: $('#vamRowModal'),
                    createTag: function (params) {
                        const term = $.trim(params.term);
                        if (!term) return null;
                        if (audienceOptionNames().some(n => n.toLowerCase() === term.toLowerCase())) {
                            return null;
                        }
                        return { id: term, text: '+ Add "' + term + '"', newTag: true };
                    },
                });

                // Persist brand-new tags into video_ad_audience_options.
                $(sel).on('select2:select.vamAudience', function (e) {
                    if (!e.params.data.newTag) return;
                    createAudienceOption(e.params.data.id);
                });
            }

            function getFormAudienceValue() {
                const sel = document.getElementById('vam_audience');
                if (!sel) return null;
                const tags = $(sel).hasClass('select2-hidden-accessible')
                    ? ($(sel).val() || [])
                    : Array.from(sel.selectedOptions).map(o => o.value);
                const joined = formatTags(tags);
                return joined === '' ? null : joined;
            }

            function createAudienceOption(name) {
                const trimmed = String(name || '').trim();
                if (!trimmed) return Promise.resolve(null);
                return fetch('/video-ads-master/audience-options', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ name: trimmed }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to add audience', 'error');
                        return null;
                    }
                    if (j.options) setAudienceOptions(j.options);
                    else if (j.option && !audienceOptions.some(o => o.id === j.option.id)) {
                        setAudienceOptions(audienceOptions.concat([j.option]));
                    }
                    return j.option || null;
                })
                .catch(e => {
                    console.warn('Failed to register audience option:', e);
                    showToast('Network error adding audience', 'error');
                    return null;
                });
            }

            function renderAudienceManageList() {
                const wrap = document.getElementById('vamAudienceManageList');
                if (!wrap) return;
                if (!audienceOptions.length) {
                    wrap.innerHTML = '<div class="text-muted text-center py-3">No audiences yet. Add one above.</div>';
                    return;
                }
                wrap.innerHTML = audienceOptions.map(opt => `
                    <div class="vam-manage-row" data-id="${opt.id}">
                        <span class="vam-manage-name">${escapeHtml(opt.name)}</span>
                        <button type="button" class="btn btn-sm btn-outline-primary vam-aud-edit" title="Rename">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger vam-aud-del" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                `).join('');
            }

            function openAudienceManageModal() {
                renderAudienceManageList();
                document.getElementById('vamAudienceNewName').value = '';
                audienceManageModal.show();
            }

            function addAudienceFromManageModal() {
                const input = document.getElementById('vamAudienceNewName');
                const name = (input.value || '').trim();
                if (!name) { showToast('Enter an audience name', 'warning'); return; }
                createAudienceOption(name).then(opt => {
                    if (opt) {
                        input.value = '';
                        showToast('Audience added', 'success');
                    }
                });
            }

            function renameAudienceOption(id, currentName) {
                const next = window.prompt('Rename audience:', currentName);
                if (next === null) return;
                const name = String(next).trim();
                if (!name) { showToast('Name cannot be empty', 'warning'); return; }
                if (name === currentName) return;

                fetch(`/video-ads-master/audience-options/${id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ name }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to rename', 'error');
                        return;
                    }
                    if (j.options) setAudienceOptions(j.options);
                    // Refresh grid so renamed tags show on rows.
                    refreshTableAudienceCells(currentName, name);
                    showToast('Audience renamed', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error renaming audience', 'error'); });
            }

            function deleteAudienceOption(id, name) {
                if (!confirm(`Delete audience "${name}"? It will be removed from all rows.`)) return;
                fetch(`/video-ads-master/audience-options/${id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to delete', 'error');
                        return;
                    }
                    if (j.options) setAudienceOptions(j.options);
                    refreshTableAudienceCells(name, null);
                    showToast('Audience deleted', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error deleting audience', 'error'); });
            }

            // After rename/delete, rewrite the in-memory table cells so the
            // UI matches the server without a full reload.
            function refreshTableAudienceCells(oldName, newName) {
                if (!table) return;
                table.getRows().forEach(row => {
                    const data = row.getData();
                    const tags = parseTags(data.audience);
                    if (!tags.includes(oldName)) return;
                    const next = newName === null
                        ? tags.filter(t => t !== oldName)
                        : tags.map(t => t === oldName ? newName : t);
                    row.update({ audience: next });
                });
            }

            // Native <select> editor for SKU / PARENT / GROUP — gives a true
            // dropdown experience (no text input, no autocomplete). Tabulator's
            // built-in `list` editor renders an input box that opens a panel
            // on click, which the user found confusing.
            function targetTypeEditor(cell, onRendered, success, cancel) {
                const select = document.createElement('select');
                select.className = 'form-select form-select-sm';
                select.style.cssText = 'width:100%;height:100%;padding:0 4px;font-size:13px;border:none;background-color:#fff8d6;';

                const blank = document.createElement('option');
                blank.value = '';
                blank.textContent = '— Select —';
                select.appendChild(blank);

                TARGET_TYPE_OPTIONS.forEach(opt => {
                    const o = document.createElement('option');
                    o.value = opt.value;
                    o.textContent = opt.label;
                    select.appendChild(o);
                });

                select.value = cell.getValue() || '';

                onRendered(() => {
                    select.focus();
                    // Show the option list immediately on modern browsers.
                    if (typeof select.showPicker === 'function') {
                        try { select.showPicker(); } catch (_) { /* not supported in some browsers */ }
                    }
                });

                let committed = false;
                const commit = () => { if (committed) return; committed = true; success(select.value); };

                select.addEventListener('change', commit);
                select.addEventListener('blur',   commit);
                select.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape') cancel();
                    if (e.key === 'Enter')  commit();
                });

                return select;
            }

            // Lookup lists for Tabulator's multi-select list editor.
            function buildAudienceLookup() {
                return audienceOptionNames().map(n => ({ value: n, label: n }));
            }

            // HOOK — multi-tag Select2 backed by video_ads_hook_options.
            // Options carry optional default message/link for auto-fill when
            // exactly one tag is selected.
            function hookOptionNames() {
                return uniqueHookOptions().map(o => o.name);
            }

            function findHook(name) {
                if (!name) return null;
                const needle = displayHookName(name).toLowerCase();
                return uniqueHookOptions().find(o =>
                    o.name === name || displayHookName(o.name).toLowerCase() === needle
                ) || null;
            }

            function setHookOptions(list) {
                hookOptions = Array.isArray(list) ? list : [];
                const sel = document.getElementById('vam_hook_name');
                let selected = [];
                if (sel) {
                    selected = $(sel).hasClass('select2-hidden-accessible')
                        ? ($(sel).val() || [])
                        : Array.from(sel.selectedOptions).map(o => o.value);
                }
                rebuildHookSelect(selected);
                renderHookManageList();
            }

            function rebuildHookSelect(selected) {
                const sel = document.getElementById('vam_hook_name');
                if (!sel) return;
                const chosen = parseTags(selected).map(normalizeHookName);

                if ($(sel).hasClass('select2-hidden-accessible')) {
                    $(sel).off('select2:select.vamHook');
                    $(sel).select2('destroy');
                }

                sel.innerHTML = '';
                const names = hookOptionNames().slice();
                chosen.forEach(name => {
                    if (!names.some(n => n.toLowerCase() === name.toLowerCase())) names.push(name);
                });
                const chosenKeys = new Set(chosen.map(n => n.toLowerCase()));
                names.forEach(name => {
                    const o = document.createElement('option');
                    o.value = name;
                    o.textContent = name;
                    if (chosenKeys.has(name.toLowerCase())) o.selected = true;
                    sel.appendChild(o);
                });

                $(sel).select2({
                    theme: 'bootstrap-5',
                    placeholder: 'Select one or more hooks…',
                    allowClear: true,
                    tags: true,
                    closeOnSelect: false,
                    width: '100%',
                    dropdownParent: $('#vamRowModal'),
                    createTag: function (params) {
                        const term = $.trim(params.term);
                        if (!term) return null;
                        if (hookOptionNames().some(n => n.toLowerCase() === term.toLowerCase())) {
                            return null;
                        }
                        return { id: term, text: '+ Add "' + term + '"', newTag: true };
                    },
                });

                $(sel).on('select2:select.vamHook', function (e) {
                    if (e.params.data.newTag) createHookOption(e.params.data.id);
                    // Auto-fill message/link when exactly one hook is selected.
                    applyHookDefaultsToForm();
                });
                $(sel).on('select2:unselect.vamHook', applyHookDefaultsToForm);
            }

            function getFormHookValue() {
                const sel = document.getElementById('vam_hook_name');
                if (!sel) return null;
                const tags = $(sel).hasClass('select2-hidden-accessible')
                    ? ($(sel).val() || [])
                    : Array.from(sel.selectedOptions).map(o => o.value);
                const joined = formatTags(tags);
                return joined === '' ? null : joined;
            }

            function createHookOption(name, extras) {
                const trimmed = normalizeHookName(name);
                if (!trimmed) return Promise.resolve(null);
                const body = { name: trimmed };
                if (extras && Object.prototype.hasOwnProperty.call(extras, 'hook')) body.hook = extras.hook;
                if (extras && Object.prototype.hasOwnProperty.call(extras, 'link')) body.link = extras.link;

                return fetch('/video-ads-master/hook-options', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(body),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to add hook', 'error');
                        return null;
                    }
                    if (j.options) setHookOptions(j.options);
                    return j.option || null;
                })
                .catch(e => {
                    console.warn('Failed to register hook option:', e);
                    showToast('Network error adding hook', 'error');
                    return null;
                });
            }

            function renderHookManageList() {
                const wrap = document.getElementById('vamHookManageList');
                if (!wrap) return;
                const unique = uniqueHookOptions();
                if (!unique.length) {
                    wrap.innerHTML = '<div class="text-muted text-center py-3">No hooks yet. Click Add Hook.</div>';
                    return;
                }
                wrap.innerHTML = unique.map(opt => `
                    <div class="vam-manage-row" data-id="${opt.id}">
                        <div class="flex-grow-1 min-w-0">
                            <div class="vam-manage-name">${escapeHtml(opt.name)}</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary vam-hook-edit" title="Edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger vam-hook-del" title="Delete">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                `).join('');
            }

            function openHookManageModal() {
                renderHookManageList();
                hookManageModal.show();
            }

            function openHookEditor(opt) {
                editingHookId = opt && opt.id ? opt.id : null;
                document.getElementById('vamEditingHookId').value = editingHookId || '';
                document.getElementById('vamAddHookModalTitle').textContent = editingHookId ? 'Edit Hook' : 'Add Hook';
                document.getElementById('vamNewHookName').value    = opt ? displayHookName(opt.name || '') : '';
                document.getElementById('vamNewHookMessage').value = opt ? (opt.hook || '') : '';
                document.getElementById('vamNewHookLink').value    = opt ? (opt.link || '') : '';
                addHookModal.show();
            }

            function deleteHookOption(id, name) {
                if (!confirm(`Delete hook "${name}"? It will be removed from all rows.`)) return;
                fetch(`/video-ads-master/hook-options/${id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to delete', 'error');
                        return;
                    }
                    if (j.options) setHookOptions(j.options);
                    refreshTableHookCells(name, null);
                    showToast('Hook deleted', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error deleting hook', 'error'); });
            }

            function refreshTableHookCells(oldName, newName) {
                if (!table) return;
                table.getRows().forEach(row => {
                    const data = row.getData();
                    const tags = parseTags(data.hook_name);
                    if (!tags.includes(oldName)) return;
                    const next = newName === null
                        ? tags.filter(t => t !== oldName)
                        : tags.map(t => t === oldName ? newName : t);
                    row.update({ hook_name: next });
                });
            }

            function buildHookLookup() {
                return hookOptionNames().map(n => ({ value: n, label: displayHookName(n) }));
            }

            // After inline AUDIENCE multi-select: keep tags as an array in the
            // table, register any brand-new values, then persist.
            function audienceEdited(cell) {
                const tags = parseTags(cell.getValue());
                const row  = cell.getRow();
                row.update({ audience: tags });
                tags.forEach(t => {
                    if (!audienceOptionNames().includes(t)) createAudienceOption(t);
                });
                persistCell(cell);
            }

            // After inline HOOK multi-select: same as audience, plus auto-fill
            // Hook Message + Link when exactly one known hook is selected.
            function hookNameEdited(cell) {
                const tags = parseTags(cell.getValue());
                const row  = cell.getRow();
                row.update({ hook_name: tags });
                tags.forEach(t => {
                    if (!hookOptionNames().includes(t)) createHookOption(t);
                });
                if (tags.length === 1) {
                    const known = findHook(tags[0]);
                    if (known) applyHookDefaultsToRow(row, known);
                }
                persistCell(cell);
            }

            // ── Persistence (single-cell PUT) ──────────────────────────────────

            // Saves whichever cell the user just edited. The SKU/PARENT/GROUP
            // column writes to `target_type`; everything else writes to the
            // column's own field name. Badges are refreshed *immediately*
            // (before the network call) so the UI feels instant.
            function persistCell(cell) {
                const row   = cell.getRow();
                const data  = row.getData();
                if (!data.id) return;

                const field = cell.getField();
                const value = cell.getValue();

                const payload = {};
                if (field === '_target') {
                    payload.target_type = (value === '' || value === null) ? null : value;
                    // Keep our local mirror in sync without re-triggering cellEdited.
                    row.update({ target_type: payload.target_type });
                } else if (field === 'audience' || field === 'hook_name') {
                    // Table keeps tags as arrays for multi-select; API gets a
                    // pipe-delimited string.
                    const tags = parseTags(value);
                    payload[field] = formatTags(tags) || null;
                    row.update({ [field]: tags });
                } else {
                    payload[field] = (value === '' ? null : value);
                }

                // Optimistic badge refresh — the row data is already updated
                // locally, so update the counts before the server replies.
                updateCount();

                // Editing the LINK cell changes whether the row is "missing"
                // a link, so refresh that cell's red-dot indicator live.
                if (field === 'link') {
                    const missingCell = row.getCell('_missing');
                    if (missingCell) missingCell.reformat();
                }
                if (field === 'link' || field === 'hook_name') {
                    const thumbCell = row.getCell('_thumb');
                    if (thumbCell) thumbCell.reformat();
                }

                fetch(`/video-ads-master/${data.id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(payload),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to save', 'error');
                        if (field === 'link') {
                            // Server refused the link — put the previous value back.
                            row.update({ link: cell.getOldValue() || null });
                            ['_missing', '_thumb', 'link'].forEach(f => { const c = row.getCell(f); if (c) c.reformat(); });
                            updateCount();
                        }
                        return;
                    }
                    updateCount();
                })
                .catch(e => { console.error(e); showToast('Network error while saving', 'error'); });
            }

            // Apply a hook template's default Hook Message + Link onto a row
            // (both the displayed cell and the underlying data), then push
            // those changes through the per-cell save endpoint so they're
            // persisted. Overwrites whatever was there — same semantics as
            // the form's auto-fill.
            function applyHookDefaultsToRow(row, hook) {
                if (!hook) return;
                const updates = {};
                const desiredHook = hook.hook || '';
                const desiredLink = hook.link || '';
                // The hook's default link only applies once the row's checklist unlocks links.
                const linkAllowed = canEditLink(row.getData());
                if (row.getCell('hook'))  updates.hook = desiredHook;
                if (row.getCell('link') && linkAllowed) updates.link = desiredLink;
                if (Object.keys(updates).length === 0) return;

                // Push the values into the cells without triggering
                // cellEdited (row.update bypasses editor hooks), then issue a
                // single PUT carrying both changes.
                row.update(updates);
                const missingCell = row.getCell('_missing');
                if (missingCell) missingCell.reformat();
                const thumbCell = row.getCell('_thumb');
                if (thumbCell) thumbCell.reformat();
                const id = row.getData().id;
                if (!id) return;

                fetch(`/video-ads-master/${id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(Object.assign(
                        { hook: desiredHook === '' ? null : desiredHook },
                        linkAllowed ? { link: desiredLink === '' ? null : desiredLink } : {}
                    )),
                })
                .catch(e => console.warn('Failed to sync hook defaults to row:', e));
            }

            // ── Modal form helpers ─────────────────────────────────────────────

            // When exactly one known hook tag is selected in the form, copy
            // that hook's default Hook Message + Link into the inputs.
            function applyHookDefaultsToForm() {
                const tags = parseTags(getFormHookValue());
                if (tags.length !== 1) return;
                const hook = findHook(tags[0]);
                if (!hook) return;
                document.getElementById('vam_hook').value = hook.hook || '';
                const linkInput = document.getElementById('vam_link');
                if (!linkInput.disabled) linkInput.value = hook.link || '';
            }

            // The form's Link input follows the same 70% checklist rule as the table cell.
            function setFormLinkLocked(locked) {
                const input = document.getElementById('vam_link');
                input.disabled = !!locked;
                // Uploading a video also sets the row's link, so it is locked the same way.
                const videoInput = document.getElementById('vam_video');
                if (videoInput) {
                    videoInput.disabled = !!locked;
                    if (locked) videoInput.value = '';
                }
                const note = document.getElementById('vam_link_note');
                if (note) {
                    if (locked) {
                        note.innerHTML = '🔒 ' + escapeHtml(LINK_LOCKED_MSG)
                            + ' <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="vamFormOpenChecklist">'
                            + '<i class="fas fa-list-check me-1"></i>Open checklist</button>';
                    } else {
                        note.textContent = 'A link icon will be shown in the table when a URL is set.';
                    }
                    note.classList.toggle('text-danger', !!locked);
                }
            }

            // Open the checklist for the row being edited. The edit form is hidden
            // meanwhile (its typed values are kept) and comes back once the
            // checklist closes, with the Link / video fields re-checked.
            let reopenRowAfterChecklist = false;

            // "Add Row" has no saved row yet, so its checklist is kept in this draft
            // and written to the new row when the form is saved.
            function newDraftRow() {
                return {
                    _data: { _draft: true, checklist: [], checklist_notes: null },
                    getData() { return this._data; },
                    update(d) { Object.assign(this._data, d); },
                    reformat() {},
                };
            }
            let draftRow = newDraftRow();

            function currentFormRow() {
                if (editingId) return table.getRow(editingId);
                draftRow._data.name = (document.getElementById('vam_name').value || '').trim();
                draftRow._data.target_value = '';
                return draftRow;
            }

            function openChecklistFromForm() {
                const row = currentFormRow();
                if (!row) return;
                reopenRowAfterChecklist = true;
                const el = document.getElementById('vamRowModal');
                el.addEventListener('hidden.bs.modal', function () { openChecklist(row); }, { once: true });
                rowModal.hide();
            }

            function restoreRowFormAfterChecklist() {
                if (!reopenRowAfterChecklist) return;
                reopenRowAfterChecklist = false;
                const row = currentFormRow();
                if (row) setFormLinkLocked(!canEditLink(row.getData()));
                rowModal.show();
            }

            // Repopulates the CHANNEL <datalist>. Called on boot.
            function refreshChannelDatalist() {
                const dl = document.getElementById('vam-channels-list');
                dl.innerHTML = '';
                (channelOptions || []).forEach(c => {
                    const o = document.createElement('option');
                    o.value = c;
                    dl.appendChild(o);
                });
            }

            function resetForm() {
                document.getElementById('vam_id').value           = '';
                document.getElementById('vam_target_type').value  = '';
                document.getElementById('vam_name').value         = '';
                document.getElementById('vam_channel').value      = '';
                document.getElementById('vam_hook').value         = '';
                document.getElementById('vam_link').value         = '';
                document.getElementById('vam_video').value        = '';
                document.getElementById('vam_tiktok_link').value  = '';
                document.getElementById('vam_tiktok_video').value = '';
                const videoNote = document.getElementById('vam_video_note');
                if (videoNote) videoNote.textContent = 'Upload the video here. After you save, its picture shows in the Thumb column like the other rows. Leave this empty to keep using the link below.';
                rebuildAudienceSelect([]);
                rebuildHookSelect([]);
            }

            function openAddForm() {
                editingId = null;
                resetForm();
                document.getElementById('vamRowModalTitle').innerHTML = '<i class="fas fa-video me-2"></i>Add Video Ad';
                draftRow = newDraftRow();
                setFormLinkLocked(true);   // a new row has no checklist yet
                rowModal.show();
            }

            function openEditForm(data) {
                editingId = data.id;
                resetForm();
                document.getElementById('vamRowModalTitle').innerHTML = '<i class="fas fa-video me-2"></i>Edit Video Ad';
                document.getElementById('vam_id').value          = data.id;
                document.getElementById('vam_target_type').value = data.target_type || '';
                document.getElementById('vam_name').value        = data.name        || '';
                document.getElementById('vam_channel').value     = data.channel     || '';
                rebuildAudienceSelect(parseTags(data.audience));
                rebuildHookSelect(parseTags(data.hook_name));
                document.getElementById('vam_hook').value        = data.hook        || '';
                document.getElementById('vam_link').value        = data.link        || '';
                document.getElementById('vam_tiktok_link').value = data.tiktok_link || '';
                if (String(data.tiktok_link || '').indexOf('/video-ads-master/file/') !== -1) {
                    const ttNote = document.getElementById('vam_tiktok_video_note');
                    if (ttNote) ttNote.textContent = 'This row already has an uploaded TikTok video. Choose a new file only if you want to replace it.';
                }
                setFormLinkLocked(!canEditLink(data));
                if (String(data.link || '').indexOf('/video-ads-master/file/') !== -1) {
                    const videoNote = document.getElementById('vam_video_note');
                    if (videoNote) videoNote.textContent = 'This row already has an uploaded video. Choose a new file only if you want to replace it.';
                }
                rowModal.show();
            }

            // Collect the form into a clean payload object. Empty strings are
            // sent as null so the server can clear cells when the user blanks
            // them out.
            function collectFormPayload() {
                const v = id => {
                    const raw = (document.getElementById(id).value || '').trim();
                    return raw === '' ? null : raw;
                };
                return {
                    target_type: v('vam_target_type'),
                    name:        v('vam_name'),
                    channel:     v('vam_channel'),
                    audience:    getFormAudienceValue(),
                    hook_name:   getFormHookValue(),
                    hook:        v('vam_hook'),
                    link:        v('vam_link'),
                    tiktok_link: v('vam_tiktok_link'),
                };
            }

            // PHP accepts only a couple of megabytes in one request, so a video
            // is sent as 512 KB pieces and assembled on the server.
            function sendVideoChunks(file, saveBtn) {
                const bytes = new Uint8Array(16);
                crypto.getRandomValues(bytes);
                const uploadId = Array.from(bytes).map(b => b.toString(16).padStart(2, '0')).join('');
                const chunkSize = 512 * 1024;
                const total = Math.max(1, Math.ceil(file.size / chunkSize));
                let chain = Promise.resolve();
                for (let i = 0; i < total; i++) {
                    chain = chain.then(function () {
                        saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Uploading ' + (i + 1) + '/' + total + '…';
                        const body = new FormData();
                        body.append('upload_id', uploadId);
                        body.append('chunk_index', String(i));
                        body.append('total_chunks', String(total));
                        body.append('filename', file.name || 'video.mp4');
                        body.append('chunk', file.slice(i * chunkSize, Math.min(file.size, (i + 1) * chunkSize)), 'part.bin');
                        return fetch('/video-ads-master/video-chunk', {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                            body,
                        }).then(function (res) {
                            return res.json().catch(function () { return {}; }).then(function (json) {
                                if (!res.ok || !json.success) {
                                    throw new Error((json && json.message) || 'Video upload failed');
                                }
                            });
                        });
                    });
                }
                return chain.then(function () { return uploadId; });
            }

            // Upload a TikTok video straight from the TIKTOK THUMB cell: pieces first, then the row is updated.
            let tiktokPickRow = null;
            function pickTiktokVideo(row, btn) {
                tiktokPickRow = row;
                const input = document.getElementById('vamTiktokPick');
                input.value = '';
                input.click();
            }

            function uploadTiktokVideoForRow(row, file) {
                const data = row.getData();
                if (!data.id || !file) return;
                if (file.size > 200 * 1024 * 1024) {
                    showToast('Video must be 200 MB or smaller.', 'warning');
                    return;
                }
                const cellEl = (row.getCell('_tiktok_thumb') || {}).getElement ? row.getCell('_tiktok_thumb').getElement() : null;
                const progress = {
                    set innerHTML(html) { if (cellEl) cellEl.innerHTML = '<span class="vam-dash">' + html + '</span>'; },
                    get innerHTML() { return ''; },
                };
                sendVideoChunks(file, progress)
                    .then(function (uploadId) {
                        return fetch(`/video-ads-master/${data.id}`, {
                            method: 'PUT',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify({ tiktok_video_upload: uploadId }),
                        }).then(r => r.json().catch(() => ({})).then(j => ({ ok: r.ok, j })));
                    })
                    .then(function (res) {
                        if (!res.ok || !res.j.success) {
                            showToast((res.j && res.j.message) || 'Failed to save the TikTok video', 'error');
                            const cell = row.getCell('_tiktok_thumb');
                            if (cell) cell.reformat();
                            return;
                        }
                        row.update(normalizeRowTags(res.j.row));
                        const cell = row.getCell('_tiktok_thumb');
                        if (cell) cell.reformat();
                        showToast('TikTok video uploaded', 'success');
                    })
                    .catch(function (e) {
                        console.error(e);
                        showToast(e && e.message && e.message !== 'Failed to fetch' ? e.message : 'Network error while uploading', 'error');
                        const cell = row.getCell('_tiktok_thumb');
                        if (cell) cell.reformat();
                    });
            }

            function saveFormRow() {
                const payload = collectFormPayload();
                if (!payload.target_type) {
                    showToast('Please select SKU / Parent / Group', 'warning');
                    document.getElementById('vam_target_type').focus();
                    return;
                }

                const isEdit = !!editingId;
                const url    = isEdit ? `/video-ads-master/${editingId}` : '/video-ads-master';
                const videoFile = document.getElementById('vam_video').files[0] || null;
                const tiktokFile = document.getElementById('vam_tiktok_video').files[0] || null;
                if ((videoFile && videoFile.size > 200 * 1024 * 1024) || (tiktokFile && tiktokFile.size > 200 * 1024 * 1024)) {
                    showToast('Video must be 200 MB or smaller.', 'warning');
                    return;
                }
                const saveBtn = document.getElementById('vamRowSaveBtn');
                const saveIdle = saveBtn.innerHTML;
                saveBtn.disabled = true;
                saveBtn.innerHTML = (videoFile || tiktokFile)
                    ? '<i class="fas fa-spinner fa-spin me-1"></i>Uploading…'
                    : '<i class="fas fa-spinner fa-spin me-1"></i>Saving…';

                const request = (videoFile ? sendVideoChunks(videoFile, saveBtn) : Promise.resolve(null))
                .then(function (uploadId) {
                    return (tiktokFile ? sendVideoChunks(tiktokFile, saveBtn) : Promise.resolve(null))
                        .then(function (tiktokUploadId) { return [uploadId, tiktokUploadId]; });
                })
                .then(function (ids) {
                    const uploadId = ids[0];
                    const tiktokUploadId = ids[1];
                    if (tiktokUploadId) payload.tiktok_video_upload = tiktokUploadId;
                    const send = (u, method, body) => fetch(u, {
                        method,
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify(body),
                    }).then(r => r.json().catch(() => ({})).then(j => ({ ok: r.ok, j })));

                    const draft = draftRow.getData();
                    const useDraft = !isEdit && checklistDone(draft) >= LINK_MIN_POINTS;

                    if (!useDraft) {
                        if (uploadId) payload.video_upload = uploadId;
                        return send(url, isEdit ? 'PUT' : 'POST', payload);
                    }

                    // New row with a completed draft checklist: the server only accepts a
                    // link / video once the checklist is stored, so create the row first,
                    // store the checklist, then apply the link / video.
                    const followUp = { link: payload.link };
                    if (uploadId) followUp.video_upload = uploadId;
                    delete payload.link;

                    return send(url, 'POST', payload).then(function (created) {
                        if (!created.ok || !created.j.success) return created;
                        const newId = created.j.row.id;
                        return send(`/video-ads-master/${newId}/checklist`, 'PUT', {
                            checklist: draft.checklist,
                            notes: draft.checklist_notes || {},
                        }).then(function (cl) {
                            if (!cl.ok || !cl.j.success) return created;
                            if (!followUp.link && !followUp.video_upload) return cl.j.row ? { ok: true, j: Object.assign({}, created.j, { row: Object.assign({}, created.j.row, { checklist: cl.j.row.checklist, checklist_notes: cl.j.row.checklist_notes }) }) } : created;
                            return send(`/video-ads-master/${newId}`, 'PUT', followUp);
                        });
                    });
                });

                request
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to save', 'error');
                        return;
                    }
                    const row = normalizeRowTags(j.row);

                    if (isEdit) {
                        table.updateRow(row.id, row);
                        showToast('Row updated', 'success');
                    } else {
                        table.addRow(row, true); // prepend
                        showToast('Row added', 'success');
                    }
                    updateCount();
                    rowModal.hide();
                })
                .catch(e => {
                    console.error(e);
                    const message = e && e.message && e.message !== 'Failed to fetch' ? e.message : 'Network error while saving';
                    showToast(message, 'error');
                })
                .finally(() => {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = saveIdle;
                });
            }

            // ── Boot ───────────────────────────────────────────────────────────
            document.addEventListener('DOMContentLoaded', function () {
                rowModal            = new bootstrap.Modal(document.getElementById('vamRowModal'));
                addHookModal        = new bootstrap.Modal(document.getElementById('vamAddHookModal'));
                hookManageModal     = new bootstrap.Modal(document.getElementById('vamHookManageModal'));
                audienceManageModal = new bootstrap.Modal(document.getElementById('vamAudienceManageModal'));
                pickTagsModal       = new bootstrap.Modal(document.getElementById('vamPickTagsModal'));
                checkHistoryModal   = new bootstrap.Modal(document.getElementById('vamCheckHistoryModal'));
                checklistModal      = new bootstrap.Modal(document.getElementById('vamChecklistModal'));
                document.getElementById('vamChecklistSave').addEventListener('click', saveChecklist);
                document.getElementById('vamTiktokPick').addEventListener('change', (e) => {
                    const file = e.target.files && e.target.files[0];
                    if (file && tiktokPickRow) uploadTiktokVideoForRow(tiktokPickRow, file);
                });
                document.getElementById('vamChecklistModal').addEventListener('hidden.bs.modal', restoreRowFormAfterChecklist);
                document.getElementById('vam_link_note').addEventListener('click', (e) => {
                    if (e.target.closest('#vamFormOpenChecklist')) openChecklistFromForm();
                });
                document.getElementById('vamChecklistBody').addEventListener('change', updateChecklistProgress);
                document.getElementById('vamChecklistBody').addEventListener('input', (e) => {
                    if (e.target.classList.contains('vam-cl-note-input')) updateChecklistProgress();
                });
                // Note icon: show / hide the note box under that checkpoint.
                document.getElementById('vamChecklistBody').addEventListener('click', (e) => {
                    const btn = e.target.closest('.vam-cl-note-btn');
                    if (!btn) return;
                    const noteRow = document.querySelector(`#vamChecklistBody tr.vam-cl-note-row[data-no="${btn.dataset.no}"]`);
                    if (!noteRow) return;
                    const show = noteRow.style.display === 'none';
                    noteRow.style.display = show ? '' : 'none';
                    if (show) noteRow.querySelector('textarea').focus();
                });
                document.getElementById('vamChecklistAll').addEventListener('change', (e) => {
                    document.querySelectorAll('#vamChecklistBody .vam-cl-box').forEach(b => { b.checked = e.target.checked; });
                    updateChecklistProgress();
                });

                // REDO note modal: Save persists the tick + note; any other close reverts the checkbox.
                const redoNoteEl    = document.getElementById('vamRedoNoteModal');
                redoNoteModal       = new bootstrap.Modal(redoNoteEl);
                redoNoteEl.addEventListener('shown.bs.modal', () => document.getElementById('vamRedoNoteInput').focus());
                redoNoteEl.addEventListener('hidden.bs.modal', () => {
                    if (!redoNoteSaved && redoNoteRow) { redoNoteRow.reformat(); }
                    redoNoteRow = null;
                });
                // Hover popup for the REDO note (event delegation — Tabulator re-renders cells).
                const pop = document.getElementById('vamRedoPop');
                let popRow = null, popTimer = null;
                const hidePop = () => { pop.style.display = 'none'; popRow = null; };
                const hidePopSoon = () => { clearTimeout(popTimer); popTimer = setTimeout(hidePop, 200); };
                const keepPop = () => clearTimeout(popTimer);

                document.addEventListener('mouseover', (e) => {
                    const wrap = e.target.closest && e.target.closest('.vam-redo-hover');
                    if (!wrap) return;
                    const row = table && table.getRow(Number(wrap.dataset.rowId));
                    if (!row) return;
                    keepPop();
                    popRow = row;
                    const d = row.getData();
                    const mine = d.redo_checked_by === currentUserName;

                    document.getElementById('vamRedoPopMeta').textContent =
                        (d.redo_checked_by || '') + (d.redo_checked_at ? ' • ' + formatDateTime(d.redo_checked_at) : '');
                    const textEl = document.getElementById('vamRedoPopText');
                    textEl.textContent = d.redo_note || 'No note added.';
                    textEl.classList.toggle('is-empty', !d.redo_note);
                    document.getElementById('vamRedoPopEdit').style.display = mine ? '' : 'none';

                    pop.style.display = 'block';
                    const r = wrap.getBoundingClientRect();
                    const pw = pop.offsetWidth, ph = pop.offsetHeight;
                    let left = Math.min(Math.max(8, r.left + r.width / 2 - pw / 2), window.innerWidth - pw - 8);
                    let top  = r.bottom + 6;
                    if (top + ph > window.innerHeight - 8) top = Math.max(8, r.top - ph - 6);
                    pop.style.left = left + 'px';
                    pop.style.top  = top + 'px';
                });
                document.addEventListener('mouseout', (e) => {
                    if (e.target.closest && e.target.closest('.vam-redo-hover')) hidePopSoon();
                });
                pop.addEventListener('mouseenter', keepPop);
                pop.addEventListener('mouseleave', hidePopSoon);

                document.getElementById('vamRedoPopEdit').addEventListener('click', () => {
                    if (!popRow) return;
                    const d = popRow.getData();
                    if (d.redo_checked_by !== currentUserName) return;
                    redoNoteRow   = popRow;
                    redoNoteSaved = false;
                    document.getElementById('vamRedoNoteInput').value = d.redo_note || '';
                    hidePop();
                    redoNoteModal.show();
                });

                document.getElementById('vamRedoNoteSave').addEventListener('click', () => {
                    const note = document.getElementById('vamRedoNoteInput').value.trim();
                    const row  = redoNoteRow;
                    redoNoteSaved = true;
                    redoNoteModal.hide();
                    if (row) { toggleStamp(row, 'redo_checked', 'redo-check', true, 'redo', { redo_note: note }); }
                });

                fetch('/video-ads-master/data', { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(payload => {
                        if (!payload.success) {
                            showToast('Failed to load data', 'error');
                            return;
                        }
                        channelOptions = payload.channels       || [];
                        setHookOptions(payload.hook_options || []);
                        setAudienceOptions(payload.audience_options || []);
                        creatorOptions = payload.users || [];
                        moreUserOptions = payload.more_users || [];
                        mergeCreatorOptionsFromRows(payload.rows || []);

                        refreshChannelDatalist();
                        initTable(payload.rows || []);
                    })
                    .catch(e => {
                        console.error(e);
                        showToast('Network error loading data', 'error');
                    });

                document.getElementById('vamAddRowBtn').addEventListener('click', openAddForm);
                document.getElementById('vamExportBtn').addEventListener('click', exportCsv);
                document.getElementById('vamBulkDeleteBtn').addEventListener('click', deleteSelectedRows);
                document.getElementById('vamRowSaveBtn').addEventListener('click', saveFormRow);
                document.getElementById('vamSearch').addEventListener('input', applySearch);
                document.querySelectorAll('[data-filter]').forEach(el => {
                    el.addEventListener('click', () => toggleBadgeFilter(el.dataset.filter));
                });
                document.getElementById('vamUserFilter').addEventListener('change', (e) => {
                    selectedUser = e.target.value;
                    applySearch();
                });
                document.getElementById('vamClearFilters').addEventListener('click', () => {
                    activeBadges.clear();
                    selectedUser = '';
                    applySearch();
                });

                document.getElementById('vamAudienceManageBtn').addEventListener('click', openAudienceManageModal);
                document.getElementById('vamAudienceAddBtn').addEventListener('click', addAudienceFromManageModal);
                document.getElementById('vamAudienceNewName').addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') { e.preventDefault(); addAudienceFromManageModal(); }
                });
                document.getElementById('vamAudienceManageList').addEventListener('click', (e) => {
                    const row = e.target.closest('.vam-manage-row');
                    if (!row) return;
                    const id = Number(row.getAttribute('data-id'));
                    const name = (audienceOptions.find(o => o.id === id) || {}).name || '';
                    if (e.target.closest('.vam-aud-edit')) {
                        renameAudienceOption(id, name);
                        return;
                    }
                    if (e.target.closest('.vam-aud-del')) {
                        deleteAudienceOption(id, name);
                    }
                });

                // Import CSV flow: button proxies the hidden file input; the
                // change handler kicks off the upload.
                document.getElementById('vamImportBtn').addEventListener('click', () => {
                    document.getElementById('vamImportFile').click();
                });
                document.getElementById('vamImportFile').addEventListener('change', handleImportFile);

                document.getElementById('vamHookManageBtn').addEventListener('click', openHookManageModal);
                document.getElementById('vamHookManageAddBtn').addEventListener('click', () => openHookEditor(null));
                document.getElementById('vamHookManageList').addEventListener('click', (e) => {
                    const row = e.target.closest('.vam-manage-row');
                    if (!row) return;
                    const id = Number(row.getAttribute('data-id'));
                    const opt = hookOptions.find(o => o.id === id) || null;
                    if (e.target.closest('.vam-hook-edit')) {
                        openHookEditor(opt);
                        return;
                    }
                    if (e.target.closest('.vam-hook-del')) {
                        deleteHookOption(id, (opt && opt.name) || '');
                    }
                });

                document.getElementById('vamSaveNewHookBtn').addEventListener('click', saveNewHook);
                document.getElementById('vamNewHookName').addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') { e.preventDefault(); saveNewHook(); }
                });

                const creatorMenu = document.getElementById('vamCreatorMenu');
                document.getElementById('vamCreatorMenuAdd').addEventListener('click', (e) => {
                    e.stopPropagation();
                    const box = document.getElementById('vamCreatorMenuNew');
                    box.hidden = !box.hidden;
                    if (!box.hidden) {
                        renderCreatorMenuUsers();
                        document.getElementById('vamCreatorMenuSearch').focus();
                    }
                });
                document.getElementById('vamCreatorMenuSearch').addEventListener('input', renderCreatorMenuUsers);
                document.getElementById('vamCreatorMenuOptions').addEventListener('click', (e) => {
                    const btn = e.target.closest('[data-user-id]');
                    if (btn) addCreatorName(creatorMenuRow, btn.getAttribute('data-user-id'));
                });
                document.getElementById('vamCreatorMenuUsers').addEventListener('click', (e) => {
                    const btn = e.target.closest('[data-user-id]');
                    if (btn) addCreatorOption(btn.getAttribute('data-user-id'));
                });
                document.addEventListener('click', (e) => {
                    if (creatorMenu.hidden) return;
                    if (e.target.closest('#vamCreatorMenu') || e.target.closest('.vam-creator-toggle')) return;
                    closeCreatorMenu();
                });
                window.addEventListener('scroll', () => { if (!creatorMenu.hidden) closeCreatorMenu(); }, true);

                document.getElementById('vamPickTagsApplyBtn').addEventListener('click', applyPickTagsSelection);
                document.getElementById('vamPickTagsAddNewBtn').addEventListener('click', addNewOptionInPickModal);
                document.getElementById('vamPickTagsSearch').addEventListener('input', renderPickTagsList);
                document.getElementById('vamPickTagsNew').addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') { e.preventDefault(); addNewOptionInPickModal(); }
                });
                document.getElementById('vamPickTagsList').addEventListener('change', (e) => {
                    const opt = e.target.closest('.vam-pick-option');
                    if (!opt || e.target.type !== 'checkbox') return;
                    opt.classList.toggle('is-checked', e.target.checked);
                });
            });

            // Normalise a server row for the grid: mirror target_type and keep
            // audience / hook_name as tag arrays so the multi-select list
            // editor can pre-tick current choices.
            function normalizeRowTags(r) {
                const row = r || {};
                row._target   = row.target_type || '';
                row.audience  = parseTags(row.audience);
                row.hook_name = parseTags(row.hook_name);
                row.creators  = Array.isArray(row.creators) ? row.creators : [];
                row.t_creators = Array.isArray(row.t_creators) ? row.t_creators : [];
                return row;
            }

            function initTable(rows) {
                rows = (rows || []).map(normalizeRowTags);

                table = new Tabulator('#video-ads-master-table', {
                    data: rows,
                    layout: 'fitData',
                    placeholder: 'No rows yet. Click "Add Row" to start.',
                    pagination: true,
                    paginationSize: 100,
                    paginationSizeSelector: [25, 50, 100, 200, 500],
                    paginationCounter: 'rows',
                    index: 'id',
                    selectableRows: true,
                    columnDefaults: {
                        headerHozAlign: 'center',
                    },
                    columns: [
                        {
                            title: '',
                            formatter: 'rowSelection',
                            titleFormatter: 'rowSelection',
                            hozAlign: 'center',
                            headerSort: false,
                            width: 44,
                            resizable: false,
                        },
                        {
                            title: 'S/P/G', field: '_target',
                            formatter: targetFormatter,
                            editor: targetTypeEditor,
                            cellEdited: persistCell,
                        },
                        {
                            title: 'Target Products', field: 'name',
                            formatter: plainFormatter,
                            editor: 'input',
                            cellEdited: persistCell,
                        },
                        {
                            title: 'Type', field: 'channel',
                            formatter: plainFormatter,
                            editor: 'list',
                            editorParams: {
                                values: buildChannelLookup,
                                autocomplete: true,
                                freetext: true,
                                listOnEmpty: true,
                                clearable: true,
                            },
                            cellEdited: persistCell,
                        },
                        {
                            title: 'Target Audience', field: 'audience',
                            formatter: audienceFormatter,
                            headerSort: false,
                            editable: false,
                            cellClick: (e, cell) => {
                                if (e.target.closest('.vam-tag-add-btn')) {
                                    e.stopPropagation();
                                    openPickTagsModal(cell.getRow(), 'audience');
                                }
                            },
                        },
                        {
                            title: 'HOOK', field: 'hook_name',
                            formatter: hookFormatter,
                            headerSort: false,
                            editable: false,
                            cellClick: (e, cell) => {
                                if (e.target.closest('.vam-tag-add-btn')) {
                                    e.stopPropagation();
                                    openPickTagsModal(cell.getRow(), 'hook_name');
                                }
                            },
                        },
                        {
                            title: 'HOOK MESSAGE', field: 'hook',
                            formatter: plainFormatter,
                            editor: 'input',
                            cellEdited: persistCell,
                        },
                        {
                            title: 'LINK', field: 'link', hozAlign: 'center',
                            formatter: linkFormatter,
                            editor: 'input',
                            // Locked until 70% of the row's checklist is ticked.
                            editable: (cell) => canEditLink(cell.getRow().getData()),
                            cellClick: (e, cell) => {
                                if (e.target.closest('a')) return;
                                if (!canEditLink(cell.getRow().getData())) showToast(LINK_LOCKED_MSG, 'error');
                            },
                            cellEdited: persistCell,
                        },
                        {
                            title: 'CHECKLIST', field: '_checklist', hozAlign: 'center',
                            headerSort: false,
                            formatter: checklistFormatter,
                            cellClick: (e, cell) => {
                                if (e.target.closest('.vam-checklist-btn')) { openChecklist(cell.getRow()); }
                            },
                        },
                        {
                            title: 'THUMB', field: '_thumb', hozAlign: 'center',
                            headerSort: false,
                            width: 124,
                            minWidth: 116,
                            formatter: thumbFormatter,
                        },
                        {
                            title: 'Creator', field: 'creators',
                            formatter: creatorFormatter,
                            headerSort: false,
                            // Dropdown filter in the column header; stays in sync with the toolbar's Creator filter.
                            headerFilter: function (cell, onRendered, success) {
                                const sel = document.createElement('select');
                                sel.className = 'vam-creator-header-filter';
                                sel.title = 'Filter rows by creator';
                                sel.addEventListener('click', (e) => e.stopPropagation());
                                sel.addEventListener('change', () => {
                                    selectedUser = sel.value;
                                    applySearch();   // also refreshes the toolbar + header dropdowns
                                });
                                return sel;
                            },
                            headerFilterFunc: () => true,
                            headerFilterLiveFilter: false,
                            editable: false,
                            cellClick: (e, cell) => {
                                const toggle = e.target.closest('.vam-creator-toggle');
                                if (!toggle) return;
                                e.stopPropagation();
                                openCreatorMenu(cell.getRow(), toggle);
                            },
                        },
                        {
                            title: 'TIKTOK THUMB', field: '_tiktok_thumb', hozAlign: 'center',
                            headerSort: false,
                            width: 156,
                            minWidth: 140,
                            formatter: tiktokThumbFormatter,
                            cellClick: (e, cell) => {
                                const btn = e.target.closest('.vam-tt-upload');
                                if (!btn) return;
                                e.stopPropagation();
                                pickTiktokVideo(cell.getRow(), btn);
                            },
                        },
                        {
                            title: 'T Creator', field: 't_creators',
                            formatter: tCreatorFormatter,
                            headerSort: false,
                            editable: false,
                            cellClick: (e, cell) => {
                                const toggle = e.target.closest('.vam-creator-toggle');
                                if (!toggle) return;
                                e.stopPropagation();
                                openCreatorMenu(cell.getRow(), toggle, 't');
                            },
                        },
                        {
                            title: 'MISSING', field: '_missing', hozAlign: 'center',
                            headerSort: false,
                            formatter: missingFormatter,
                        },
                        {
                            title: 'CHECK', field: '_check', hozAlign: 'center',
                            headerSort: false,
                            formatter: checkFormatter,
                            cellClick: (e, cell) => {
                                if (e.target.closest('.vam-check-history')) {
                                    e.preventDefault();
                                    showCheckHistory(cell.getRow());
                                    return;
                                }
                                const box = e.target.closest('.vam-check-box');
                                if (box) {
                                    // The browser has already flipped the box;
                                    // box.checked is the desired new state.
                                    toggleCheck(cell.getRow(), box.checked);
                                }
                            },
                        },
                        {
                            title: 'AD', field: '_adcheck', hozAlign: 'center',
                            headerSort: false,
                            formatter: adCheckFormatter,
                            cellClick: (e, cell) => {
                                const box = e.target.closest('.vam-ad-box');
                                if (box) {
                                    // The browser has already flipped the box;
                                    // box.checked is the desired new state.
                                    toggleAdCheck(cell.getRow(), box.checked);
                                }
                            },
                        },
                        {
                            title: 'REDO', field: '_redo', hozAlign: 'center',
                            headerSort: false,
                            formatter: redoFormatter,
                            cellClick: (e, cell) => {
                                const box = e.target.closest('.vam-redo-box');
                                if (!box) return;
                                if (box.checked) {
                                    // Ticking REDO asks for a note first; the tick is saved on Save.
                                    redoNoteRow   = cell.getRow();
                                    redoNoteSaved = false;
                                    document.getElementById('vamRedoNoteInput').value = redoNoteRow.getData().redo_note || '';
                                    redoNoteModal.show();
                                } else {
                                    const by = cell.getRow().getData().redo_checked_by;
                                    if (by && by !== currentUserName) {
                                        showToast(`Only ${by} can remove this redo`, 'error');
                                        cell.getRow().reformat();
                                        return;
                                    }
                                    toggleStamp(cell.getRow(), 'redo_checked', 'redo-check', false, 'redo');
                                }
                            },
                        },
                        {
                            title: 'REDONE', field: '_redone', hozAlign: 'center',
                            headerSort: false,
                            formatter: redoneFormatter,
                            cellClick: (e, cell) => {
                                const box = e.target.closest('.vam-redone-box');
                                if (box) { toggleStamp(cell.getRow(), 'redone_checked', 'redone-check', box.checked, 'redone'); }
                            },
                        },
                        {
                            title: '',
                            field: '_actions',
                            hozAlign: 'center',
                            headerSort: false,
                            formatter: () => `
                                <button class="btn btn-sm btn-outline-primary me-1 vam-edit-btn"   title="Edit"><i class="fas fa-edit"></i></button>
                                <button class="btn btn-sm btn-outline-success me-1 vam-copy-btn"  title="Duplicate row"><i class="fas fa-copy"></i></button>
                                <button class="btn btn-sm btn-outline-danger vam-delete-btn"      title="Delete"><i class="fas fa-trash"></i></button>
                            `,
                            cellClick: (e, cell) => {
                                if (e.target.closest('.vam-edit-btn'))   { openEditForm(cell.getRow().getData()); return; }
                                if (e.target.closest('.vam-copy-btn'))   { copyRow(cell.getRow()); return; }
                                if (e.target.closest('.vam-delete-btn')) { deleteRow(cell.getRow()); return; }
                            },
                        },
                    ],
                    dataLoaded:   () => updateCount(),
                    dataChanged:  () => updateCount(),   // covers any setData / addData / etc.
                    rowAdded:     () => updateCount(),
                    rowUpdated:   () => updateCount(),   // covers row.update() from persistCell
                    rowDeleted:   () => updateCount(),
                    dataFiltered: () => updateCount(),   // covers search filter changes
                });

                // Belt-and-braces refresh after the table finishes building —
                // some Tabulator versions don't have `active` data available
                // by the time `dataLoaded` fires.
                table.on('tableBuilt', () => updateCount());
                table.on('rowSelectionChanged', (data) => {
                    const btn = document.getElementById('vamBulkDeleteBtn');
                    if (btn) btn.disabled = !data.length;
                });
                setTimeout(updateCount, 50);
            }

            function deleteSelectedRows() {
                if (!table) return;
                const rows = table.getSelectedRows();
                if (!rows.length) {
                    showToast('Select rows to delete', 'warning');
                    return;
                }
                if (!confirm('Delete ' + rows.length + ' selected row' + (rows.length === 1 ? '' : 's') + '?')) return;
                const ids = rows.map(row => row.getData().id).filter(Boolean);
                const btn = document.getElementById('vamBulkDeleteBtn');
                btn.disabled = true;
                fetch('/video-ads-master/bulk-delete', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ ids }),
                })
                .then(r => r.json())
                .then(j => {
                    if (!j.success) { showToast(j.message || 'Failed to delete', 'error'); return; }
                    rows.forEach(row => row.delete());
                    updateCount();
                    showToast((j.deleted || ids.length) + ' row(s) deleted', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error', 'error'); })
                .finally(() => {
                    btn.disabled = table.getSelectedRows().length === 0;
                });
            }

            function updateCount() {
                if (!table) return;
                const anyFilter = activeBadges.size > 0 || !!searchText() || !!selectedUser;

                // "Required" = rows currently shown (search + every badge filter).
                // Before the first filter pass has run, fall back to the full set.
                let shown;
                try { shown = table.getData('active'); } catch (e) { shown = null; }
                if ((!shown || shown.length === 0) && !anyFilter) shown = table.getData();
                document.getElementById('vamRowCount').textContent = (shown || []).length;

                // Each badge counts the rows that match search + every *other*
                // active badge group, so numbers stay meaningful while filtering
                // (e.g. with REDO on, SKU shows how many redo rows are SKUs).
                const all = table.getData() || [];
                Object.keys(BADGE_FILTERS).forEach(key => {
                    const group = BADGE_FILTERS[key].group;
                    let n = 0;
                    all.forEach(r => {
                        if (rowPassesFilters(r, group) && BADGE_FILTERS[key].test(r)) n++;
                    });
                    const el = document.querySelector(`[data-count="${key}"]`);
                    if (el) el.textContent = n;
                });
                document.querySelectorAll('[data-filter]').forEach(el => {
                    el.classList.toggle('is-active', activeBadges.has(el.dataset.filter));
                });
                refreshUserFilter(all);
            }

            // ── Badge filters ──────────────────────────────────────────────────
            // Badges sharing a `group` are OR-ed (SKU / Parent / Group, Available /
            // Missing); different groups are AND-ed.
            const hasLinkRow = (r) => isLikelyUrl(normalizeUrl(r.link));
            const hasTags    = (v) => parseTags(v).length > 0;
            const targetIs   = (t) => (r) => String(r.target_type || '').toLowerCase() === t;
            const BADGE_FILTERS = {
                sku:       { group: 'target',   test: targetIs('sku') },
                parent:    { group: 'target',   test: targetIs('parent') },
                group:     { group: 'target',   test: targetIs('group') },
                available: { group: 'link',     test: (r) => hasLinkRow(r) },
                missing:   { group: 'link',     test: (r) => !hasLinkRow(r) },
                audience:  { group: 'audience', test: (r) => hasTags(r.audience) },
                hook:      { group: 'hook',     test: (r) => hasTags(r.hook_name) },
                checked:   { group: 'checked',  test: (r) => !!r.is_checked },
                unchecked: { group: 'checked',  test: (r) => !r.is_checked },
                checkednoad: { group: 'checkednoad', test: (r) => !!r.is_checked && !r.ad_checked },
                ad:        { group: 'ad',       test: (r) => !!r.ad_checked },
                redo:      { group: 'redo',     test: (r) => !!r.redo_checked },
                redone:    { group: 'redone',   test: (r) => !!r.redone_checked },
            };
            const activeBadges = new Set();
            let selectedUser = '';   // '' = all, '__none__' = no creator, else a creator user_id

            // Rebuild the user dropdown (name + row count). Counts follow search
            // and the badge filters, but ignore the dropdown itself.
            function refreshUserFilter(allRows) {
                const sel = document.getElementById('vamUserFilter');
                if (!sel) return;
                const users = new Map();   // user_id -> { name, n }
                let none = 0;
                allRows.forEach(r => {
                    if (!rowPassesFilters(r, 'user')) return;
                    const list = assignedCreators(r);
                    if (!list.length) { none++; return; }
                    const seen = new Set();
                    list.forEach(c => {
                        const id = String(c.user_id);
                        if (seen.has(id)) return;
                        seen.add(id);
                        const u = users.get(id) || { name: c.name || ('User #' + id), n: 0 };
                        u.n++;
                        users.set(id, u);
                    });
                });
                // Keep a selected user visible even if the current filters leave them 0 rows.
                if (selectedUser && selectedUser !== '__none__' && !users.has(selectedUser)) {
                    const known = creatorOptions.find(o => String(o.id) === selectedUser);
                    users.set(selectedUser, { name: known ? known.name : ('User #' + selectedUser), n: 0 });
                }
                const items = [...users.entries()].sort((a, b) => String(a[1].name).localeCompare(String(b[1].name)));
                const html = ['<option value="">Creator</option>']
                    .concat(items.map(([id, u]) => `<option value="${escapeHtml(id)}">${escapeHtml(u.name)} (${u.n})</option>`))
                    .concat([`<option value="__none__">No creator (${none})</option>`])
                    .join('');
                if (sel.dataset.sig !== html) { sel.innerHTML = html; sel.dataset.sig = html; }
                sel.value = selectedUser;
                // Mirror into the Creator column-header filter(s).
                document.querySelectorAll('.vam-creator-header-filter').forEach(h => {
                    if (h.dataset.sig !== html) { h.innerHTML = html; h.dataset.sig = html; }
                    h.value = selectedUser;
                });
            }

            function searchText() {
                const el = document.getElementById('vamSearch');
                return el ? el.value.trim().toLowerCase() : '';
            }

            function rowMatchesSearch(data, q) {
                if (!q) return true;
                const haystack = [
                    data._target, data.name, data.channel,
                    formatTags(data.audience), formatTags(data.hook_name),
                    data.hook, data.link,
                    (data.creators || []).map(c => [c.name, c.created_at].filter(Boolean).join(' ')).join(' '),
                ].map(v => (v || '').toString().toLowerCase()).join(' | ');
                return haystack.includes(q);
            }

            // Search + active badge groups (optionally ignoring one group).
            function rowPassesFilters(data, skipGroup) {
                if (!rowMatchesSearch(data, searchText())) return false;
                if (selectedUser && skipGroup !== 'user') {
                    const list = assignedCreators(data);
                    if (selectedUser === '__none__' ? list.length > 0
                                                     : !list.some(c => String(c.user_id) === selectedUser)) return false;
                }
                const byGroup = {};
                activeBadges.forEach(key => {
                    const f = BADGE_FILTERS[key];
                    if (!f || f.group === skipGroup) return;
                    (byGroup[f.group] = byGroup[f.group] || []).push(f.test);
                });
                return Object.keys(byGroup).every(g => byGroup[g].some(test => test(data)));
            }

            function applySearch() {
                if (!table) return;
                if (!searchText() && activeBadges.size === 0 && !selectedUser) {
                    table.clearFilter();
                } else {
                    table.setFilter((data) => rowPassesFilters(data, null));
                }
                updateCount();
            }

            function toggleBadgeFilter(key) {
                if (!BADGE_FILTERS[key]) return;
                if (activeBadges.has(key)) activeBadges.delete(key); else activeBadges.add(key);
                applySearch();
            }

            // Export the rows currently shown (search + badge filters applied) as a
            // CSV built in the browser. The first 7 columns match the Import
            // template, so the file can be re-imported; the extra columns (who
            // marked Check / AD / Redo / Redone, and when) are ignored by Import.
            function exportCsv() {
                if (!table) { showToast('Table is not ready yet', 'warning'); return; }

                // getData('active') can come back empty when no filter pass has run
                // yet (same quirk updateCount() works around), so never trust an
                // empty result on its own — fall back to the filter predicate.
                let rows = [];
                try { rows = table.getData('active') || []; } catch (e) { rows = []; }
                if (!rows.length) {
                    rows = (table.getData() || []).filter(r => rowPassesFilters(r, null));
                }
                if (!rows.length) { showToast('No rows to export', 'warning'); return; }

                const columns = [
                    ['target_type',       r => r.target_type],
                    ['name',              r => r.name],
                    ['channel',           r => r.channel],
                    ['audience',          r => formatTags(r.audience)],
                    ['hook_name',         r => formatTags(r.hook_name)],
                    ['hook',              r => r.hook],
                    ['link',              r => r.link],
                    // Same layout as the grid: creator name with its date on the line below.
                    ['creators',          r => (r.creators || [])
                        .filter(c => c && c.name)
                        .map(c => c.created_at ? `${c.name}\n${c.created_at}` : c.name)
                        .join('\n')],
                    ['tiktok_link',       r => r.tiktok_link],
                    ['t_creators',        r => (r.t_creators || [])
                        .filter(c => c && c.name)
                        .map(c => c.created_at ? `${c.name}\n${c.created_at}` : c.name)
                        .join('\n')],
                    ['checked',           r => r.is_checked ? 'Yes' : 'No'],
                    ['checked_by',        r => r.is_checked ? r.checked_by : ''],
                    ['checked_at',        r => r.is_checked ? formatDateTime(r.checked_at) : ''],
                    ['ad',                r => r.ad_checked ? 'Yes' : 'No'],
                    ['ad_by',             r => r.ad_checked ? r.ad_checked_by : ''],
                    ['ad_at',             r => r.ad_checked ? formatDateTime(r.ad_checked_at) : ''],
                    ['redo',              r => r.redo_checked ? 'Yes' : 'No'],
                    ['redo_by',           r => r.redo_checked ? r.redo_checked_by : ''],
                    ['redo_at',           r => r.redo_checked ? formatDateTime(r.redo_checked_at) : ''],
                    ['redo_note',         r => r.redo_checked ? r.redo_note : ''],
                    ['redone',            r => r.redone_checked ? 'Yes' : 'No'],
                    ['redone_by',         r => r.redone_checked ? r.redone_checked_by : ''],
                    ['redone_at',         r => r.redone_checked ? formatDateTime(r.redone_checked_at) : ''],
                ];

                const esc = (v) => {
                    const s = (v === null || v === undefined) ? '' : String(v);
                    return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
                };
                const lines = [columns.map(c => c[0]).join(',')];
                rows.forEach(r => lines.push(columns.map(c => esc(c[1](r))).join(',')));

                // BOM so Excel opens the UTF-8 file correctly.
                const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
                const url  = URL.createObjectURL(blob);
                const a    = document.createElement('a');
                const d    = new Date();
                const pad  = (n) => String(n).padStart(2, '0');
                a.href     = url;
                a.download = `video-ads-master-${d.getFullYear()}${pad(d.getMonth() + 1)}${pad(d.getDate())}-${pad(d.getHours())}${pad(d.getMinutes())}${pad(d.getSeconds())}.csv`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
                showToast(`Exported ${rows.length} row(s)`, 'success');
            }

            function deleteRow(row) {
                const data = row.getData();
                if (!confirm('Delete this row?')) return;
                fetch(`/video-ads-master/${data.id}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(r => r.json())
                .then(j => {
                    if (!j.success) { showToast(j.message || 'Failed to delete', 'error'); return; }
                    row.delete();
                    updateCount();
                    showToast('Row deleted', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error', 'error'); });
            }

            // Handle CSV import — uploads the file as multipart/form-data,
            // then refreshes the table (the server creates one row per CSV
            // row). The toast surfaces the created/skipped counts; the first
            // few row errors are printed to the console for debugging.
            function handleImportFile(e) {
                const input = e.target;
                const file = input.files && input.files[0];
                if (!file) return;

                const fd = new FormData();
                fd.append('file', file);

                showToast('Uploading ' + file.name + '…', 'info');

                fetch('/video-ads-master/import', {
                    method: 'POST',
                    headers: {
                        // No Content-Type — the browser sets the multipart
                        // boundary automatically. Accept ensures Laravel
                        // returns JSON validation errors instead of a
                        // redirect to the previous page.
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: fd,
                })
                .then(async r => {
                    // Parse the body even on non-2xx — Laravel ships
                    // validation errors as JSON when Accept: application/json.
                    let j = null;
                    const text = await r.text();
                    try { j = text ? JSON.parse(text) : null; } catch (e) { /* not json */ }
                    return { ok: r.ok, status: r.status, j, text };
                })
                .then(({ ok, status, j, text }) => {
                    if (!ok || !j || j.success === false) {
                        // Build the clearest error message we can.
                        let msg = (j && (j.message || j.error)) || `Import failed (HTTP ${status})`;
                        // Laravel validation format: { errors: { field: ["msg"...] } }
                        if (j && j.errors && typeof j.errors === 'object') {
                            const firstField = Object.keys(j.errors)[0];
                            if (firstField && Array.isArray(j.errors[firstField]) && j.errors[firstField][0]) {
                                msg = j.errors[firstField][0];
                            }
                        }
                        console.error('Import failed', { status, body: j || text });
                        showToast(msg, 'error');
                        return;
                    }
                    const created = j.created || 0;
                    const skipped = j.skipped || 0;
                    let msg = `Imported ${created} row(s)`;
                    if (skipped) msg += `, skipped ${skipped}`;
                    showToast(msg, created > 0 ? 'success' : 'warning');

                    if ((j.errors || []).length) {
                        console.warn('Video Ads Master import — row errors:', j.errors);
                    }

                    // Re-pull the full dataset so the new rows + badge counts
                    // appear immediately.
                    reloadTable();
                })
                .catch(err => { console.error(err); showToast('Network error during import', 'error'); })
                .finally(() => { input.value = ''; }); // allow re-import of same file
            }

            // Reloads rows + lookups from the server. Used after CSV import
            // and could be reused for any other server-side bulk mutation.
            function reloadTable() {
                fetch('/video-ads-master/data', { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(payload => {
                        if (!payload.success) { showToast('Failed to reload data', 'error'); return; }
                        channelOptions = payload.channels     || [];
                        setHookOptions(payload.hook_options || []);
                        setAudienceOptions(payload.audience_options || []);
                        creatorOptions = payload.users || [];
                        moreUserOptions = payload.more_users || [];
                        mergeCreatorOptionsFromRows(payload.rows || []);
                        refreshChannelDatalist();
                        table.setData((payload.rows || []).map(normalizeRowTags));
                        updateCount();
                    })
                    .catch(e => { console.error(e); showToast('Network error reloading data', 'error'); });
            }

            // Duplicate a row via POST /video-ads-master/{id}/copy. Server-side
            // replicate() carries every column, returns the fresh row, and we
            // prepend it to the table.
            function copyRow(row) {
                const data = row.getData();
                fetch(`/video-ads-master/${data.id}/copy`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to copy row', 'error');
                        return;
                    }
                    table.addRow(normalizeRowTags(j.row), true); // prepend
                    updateCount();
                    showToast('Row duplicated', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error while copying', 'error'); });
            }

            // Toggle a row's CHECK state. Persists the new state to the
            // server (which stamps user + time and logs history), then
            // mirrors the returned values back onto the row.
            function toggleCheck(row, desired) {
                const data = row.getData();
                if (!data.id) return;

                fetch(`/video-ads-master/${data.id}/check`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ is_checked: !!desired }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to update check', 'error');
                        row.reformat(); // revert the visual toggle
                        return;
                    }
                    row.update({
                        is_checked: j.row.is_checked,
                        checked_by: j.row.checked_by,
                        checked_at: j.row.checked_at,
                    });
                    row.reformat();
                    showToast(j.row.is_checked ? 'Marked as checked' : 'Marked as unchecked', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error while updating check', 'error'); row.reformat(); });
            }

            // Toggle a row's AD state. Persists the new state to the server
            // (which stamps user + time), then mirrors the returned values
            // back onto the row.
            function toggleAdCheck(row, desired) {
                const data = row.getData();
                if (!data.id) return;

                fetch(`/video-ads-master/${data.id}/ad-check`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ ad_checked: !!desired }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || 'Failed to update ad', 'error');
                        row.reformat(); // revert the visual toggle
                        return;
                    }
                    row.update({
                        ad_checked:    j.row.ad_checked,
                        ad_checked_by: j.row.ad_checked_by,
                        ad_checked_at: j.row.ad_checked_at,
                    });
                    row.reformat();
                    showToast(j.row.ad_checked ? 'Marked as ad' : 'Unmarked as ad', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error while updating ad', 'error'); row.reformat(); });
            }

            // Toggle a REDO / REDONE checkbox (same flow as AD): persist, then mirror the stamped values back onto the row.
            function toggleStamp(row, flag, path, desired, label, extra) {
                const data = row.getData();
                if (!data.id) return;

                fetch(`/video-ads-master/${data.id}/${path}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(Object.assign({ [flag]: !!desired }, extra || {})),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) {
                        showToast((j && j.message) || `Failed to update ${label}`, 'error');
                        row.reformat(); // revert the visual toggle
                        return;
                    }
                    row.update({
                        [flag]: j.row[flag],
                        [flag + '_by']: j.row[flag + '_by'],
                        [flag + '_at']: j.row[flag + '_at'],
                        ...(flag === 'redo_checked' ? { redo_note: j.row.redo_note } : {}),
                    });
                    row.reformat();
                    showToast(j.row[flag] ? `Marked as ${label}` : `Unmarked ${label}`, 'success');
                })
                .catch(e => { console.error(e); showToast(`Network error while updating ${label}`, 'error'); row.reformat(); });
            }

            // Fetch and render the check/uncheck audit trail for a row.
            function showCheckHistory(row) {
                const data = row.getData();
                if (!data.id) return;

                const body = document.getElementById('vamCheckHistoryBody');
                body.innerHTML = '<div class="text-muted text-center py-3">Loading…</div>';
                checkHistoryModal.show();

                fetch(`/video-ads-master/${data.id}/check-history`, { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(j => {
                        if (!j.success) { body.innerHTML = '<div class="text-danger text-center py-3">Failed to load history.</div>'; return; }
                        const items = j.history || [];
                        if (items.length === 0) {
                            body.innerHTML = '<div class="text-muted text-center py-3">No check activity yet.</div>';
                            return;
                        }
                        const rowsHtml = items.map(h => {
                            const isChecked = !!h.is_checked;
                            const badge = isChecked
                                ? '<span class="badge bg-success">Checked</span>'
                                : '<span class="badge bg-secondary">Unchecked</span>';
                            return `
                                <tr>
                                    <td>${badge}</td>
                                    <td>${escapeHtml(h.username || '—')}</td>
                                    <td>${escapeHtml(formatDateTime(h.created_at))}</td>
                                </tr>`;
                        }).join('');
                        body.innerHTML = `
                            <table class="table table-sm table-striped mb-0">
                                <thead>
                                    <tr>
                                        <th>Action</th>
                                        <th>User</th>
                                        <th>When</th>
                                    </tr>
                                </thead>
                                <tbody>${rowsHtml}</tbody>
                            </table>`;
                    })
                    .catch(e => { console.error(e); body.innerHTML = '<div class="text-danger text-center py-3">Network error.</div>'; });
            }

            // Save a hook entry from the Add / Edit Hook modal (name + default
            // message/link). Creates via POST or updates via PUT when editing.
            function saveNewHook() {
                const name    = normalizeHookName(document.getElementById('vamNewHookName').value);
                const hookMsg = document.getElementById('vamNewHookMessage').value.trim();
                const link    = document.getElementById('vamNewHookLink').value.trim();
                if (!name) { showToast('Enter a hook name', 'warning'); return; }

                const id = editingHookId || document.getElementById('vamEditingHookId').value || null;
                const oldName = id
                    ? ((hookOptions.find(o => String(o.id) === String(id)) || {}).name || null)
                    : null;
                const url    = id ? `/video-ads-master/hook-options/${id}` : '/video-ads-master/hook-options';
                const method = id ? 'PUT' : 'POST';

                fetch(url, {
                    method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        name: name,
                        hook: hookMsg,
                        link: link,
                    }),
                })
                .then(r => r.json().then(j => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j.success) { showToast((j && j.message) || 'Failed to save hook', 'error'); return; }
                    if (j.options) setHookOptions(j.options);
                    if (oldName && oldName !== name) {
                        refreshTableHookCells(oldName, name);
                    }
                    // Keep the new/renamed hook selected on the form if open.
                    const current = parseTags(getFormHookValue());
                    if (oldName && current.includes(oldName)) {
                        rebuildHookSelect(current.map(t => t === oldName ? name : t));
                    } else if (!current.includes(name)) {
                        rebuildHookSelect(current.concat([name]));
                    }
                    applyHookDefaultsToForm();
                    editingHookId = null;
                    document.getElementById('vamEditingHookId').value = '';
                    addHookModal.hide();
                    showToast(id ? 'Hook updated' : 'Hook saved', 'success');
                })
                .catch(e => { console.error(e); showToast('Network error', 'error'); });
            }
        })();
    </script>
@endsection
