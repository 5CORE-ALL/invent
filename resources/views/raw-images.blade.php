@php
    $isBatchCoo = ($kind ?? '') === \App\Models\ProductRawImage::KIND_BATCH_COO;
    $isHero2 = ($kind ?? '') === \App\Models\ProductRawImage::KIND_HERO_2;
    $isNoWm = ($kind ?? '') === \App\Models\ProductRawImage::KIND_HERO_NOWM;
    $pageTitle = $pageTitle ?? ($isHero2 ? 'Hero Image 2' : ($isBatchCoo ? 'Raw Images (Batch +COO)' : 'Raw Images'));
    $pageSubtitle = $pageSubtitle ?? ($isHero2 ? 'Upload hero image 2 files by SKU' : ($isBatchCoo ? 'Upload batch and COO raw image files by SKU' : 'Upload original raw image files by SKU'));
    $dataUrl = $dataUrl ?? ($isHero2 ? route('raw.images.hero.2.data') : ($isBatchCoo ? route('raw.images.batch.coo.data') : route('raw.images.data')));
    $uploadUrl = $uploadUrl ?? ($isHero2 ? route('raw.images.hero.2.upload') : ($isBatchCoo ? route('raw.images.batch.coo.upload') : route('raw.images.upload')));
    $destroyBaseUrl = $destroyBaseUrl ?? ($isHero2 ? url('/raw-images-hero-2') : ($isBatchCoo ? url('/raw-images-batch-coo') : url('/raw-images')));
    $bulkImportUrl = $bulkImportUrl ?? ($isHero2 ? route('raw.images.hero.2.bulk.import') : ($isBatchCoo ? route('raw.images.batch.coo.bulk.import') : route('raw.images.bulk.import')));
    $downloadUrl = $downloadUrl ?? ($isHero2 ? route('raw.images.hero.2.download') : ($isBatchCoo ? route('raw.images.batch.coo.download') : route('raw.images.download')));
    $templateUrl = $templateUrl ?? ($isHero2 ? route('raw.images.hero.2.template') : ($isBatchCoo ? route('raw.images.batch.coo.template') : route('raw.images.template')));
    $aiPromptUrl = $aiPromptUrl ?? ($isHero2 ? route('raw.images.hero.2.ai.prompt') : ($isBatchCoo ? route('raw.images.batch.coo.ai.prompt') : route('raw.images.ai.prompt')));
    $aiPromptSaveUrl = $aiPromptSaveUrl ?? ($isHero2 ? route('raw.images.hero.2.ai.prompt.save') : ($isBatchCoo ? route('raw.images.batch.coo.ai.prompt.save') : route('raw.images.ai.prompt.save')));
    $cachedImageUrl = $cachedImageUrl ?? (\Illuminate\Support\Facades\Route::has('raw.images.cached.image') ? route('raw.images.cached.image') : url('/raw-images/cached-image'));
    $manualColumnTitle = $manualColumnTitle ?? ($isHero2 ? 'Hero Image 2' : ($isBatchCoo ? 'Batch +COO' : 'Raw Images'));
    $aiColumnTitle = $aiColumnTitle ?? ($isHero2 ? 'Hero Image 2 AI' : ($isBatchCoo ? 'Batch +COO AI' : 'Raw Images AI'));
    $missingBadgeLabel = $missingBadgeLabel ?? ($isHero2 ? 'Missing Hero Image 2' : ($isBatchCoo ? 'Missing Batch +COO' : 'Missing Raw Images'));
    $zipFileName = $zipFileName ?? ($isHero2 ? 'hero-image-2.zip' : ($isBatchCoo ? 'raw-images-batch-coo.zip' : 'raw-images.zip'));
    $savedAiPrompt = $savedAiPrompt ?? ($isHero2
        ? "Make a hero image 2 from the image in the Hero image column and paste it in the Hero Image 2 AI column.\nThe size should be  2000x2000px.\nmake it realistic and Natural so that AI can not Detect.\nif product is dark then use light Background or vice-versa."
        : ($isBatchCoo
            ? "Convert the Hero image into a Batch + Country of Origin (COO) product photo.\nKeep the product realistic and natural so AI cannot detect it.\nAdd a clear marketplace-compliant MADE IN CHINA label (or the product country of origin if it is not China) on a clean bar at the bottom. Do not cover the product.\nThe size should be 2000x2000px.\nIf the product is dark then use a light background or vice-versa."
            : "Make a raw shoot image background for the image in Hero image column and paste it in raw image column.\nThe size should be  2000x2000px.\nmake it realistic and Natural so that AI can not Detect.\nif product is dark then use light Background or vice-versa."));
    $savedAiLogos = $savedAiLogos ?? [];
    $stampCooUrl = $stampCooUrl ?? ($isBatchCoo ? route('raw.images.batch.coo.stamp') : '');
    $pushChannelsUrl = $pushChannelsUrl ?? ($isBatchCoo ? route('raw.images.batch.coo.push') : '');
    $pushEbayUrl = $pushEbayUrl ?? ($isHero2
        ? (\Illuminate\Support\Facades\Route::has('raw.images.hero.2.push.ebay')
            ? route('raw.images.hero.2.push.ebay')
            : route('raw.images.hero.2.upload'))
        : '');
    $imageChannels = $imageChannels ?? [];
    $cooPresets = $cooPresets ?? \App\Services\BatchCooStampService::PRESETS;
@endphp
@extends('layouts.vertical', ['title' => $pageTitle, 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
<link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
<link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
<style>
    .tabulator-col .tabulator-col-sorter { display: none !important; }

    .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
        writing-mode: vertical-rl;
        text-orientation: mixed;
        white-space: nowrap;
        transform: rotate(180deg);
        height: 100px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 600;
    }

    .tabulator .tabulator-header .tabulator-col { height: 100px !important; }
    .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title { padding-right: 0 !important; }
    .tabulator-paginator label { margin-right: 5px; }

    .parent-row { background-color: #fffacd !important; }

    .copy-sku-btn { cursor: pointer; padding: 2px 5px; margin-left: 5px; }

    .ri-cell-plus {
        width: 36px;
        height: 36px;
        border: 2px dashed #22c55e;
        border-radius: 8px;
        color: #22c55e;
        background: #f0fdf4;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 18px;
        font-weight: 700;
        line-height: 1;
        transition: background .15s, border-color .15s, color .15s;
    }
    .ri-cell-plus:hover { background: #dcfce7; border-color: #16a34a; color: #16a34a; }

    .ri-cell-thumb {
        width: 40px;
        height: 40px;
        object-fit: cover;
        border-radius: 4px;
        cursor: pointer;
        border: 1px solid #e2e8f0;
    }

    .ri-cell-count {
        position: absolute;
        top: -6px;
        right: -8px;
        background: #2c6ed5;
        color: #fff;
        border-radius: 10px;
        font-size: 10px;
        font-weight: 700;
        min-width: 16px;
        height: 16px;
        padding: 0 4px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .ri-ai-loading {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        border-radius: 4px;
        background: linear-gradient(135deg, rgba(124, 58, 237, .1), rgba(37, 99, 235, .1));
        border: 1px solid #c4b5fd;
        color: #7c3aed;
        font-size: 16px;
    }

    .eh-card {
        width: 112px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #fff;
        overflow: hidden;
        cursor: grab;
        position: relative;
    }
    .eh-card.dragging { opacity: .4; }
    .eh-card img { width: 112px; height: 88px; object-fit: cover; display: block; }
    .eh-card-badge {
        position: absolute;
        top: 4px;
        left: 4px;
        background: #0f172a;
        color: #fff;
        font-size: 10px;
        font-weight: 700;
        border-radius: 8px;
        padding: 1px 6px;
    }
    .eh-card-del {
        position: absolute;
        top: 4px;
        right: 4px;
        width: 20px;
        height: 20px;
        border: 0;
        border-radius: 50%;
        background: #dc3545;
        color: #fff;
        font-size: 11px;
        line-height: 1;
        cursor: pointer;
    }
    .eh-add-tile {
        width: 112px;
        height: 88px;
        border: 2px dashed #22c55e;
        border-radius: 8px;
        color: #22c55e;
        background: #f0fdf4;
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-weight: 700;
        gap: 4px;
    }
    .eh-add-tile:hover { background: #dcfce7; }

    .ri-plus-tile {
        width: 160px;
        height: 160px;
        border: 2px dashed #94a3b8;
        border-radius: 14px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: #64748b;
        background: #f8fafc;
        gap: 8px;
        transition: border-color .15s, color .15s, background .15s;
        user-select: none;
    }
    .ri-plus-tile:hover,
    .ri-plus-tile.drag-over { border-color: #2c6ed5; color: #2c6ed5; background: #eff6ff; }
    .ri-plus-tile .ri-plus-icon { font-size: 56px; font-weight: 300; line-height: 1; }
    .ri-plus-tile.ri-plus-tile-sm { width: 120px; height: 120px; }
    .ri-plus-tile.ri-plus-tile-sm .ri-plus-icon { font-size: 36px; }

    .ri-modal-grid { display: flex; flex-wrap: wrap; gap: 12px; min-height: 80px; }

    .ri-card {
        width: {{ $isHero2 ? '168px' : '140px' }};
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
        background: #fff;
        position: relative;
        box-shadow: 0 1px 4px rgba(0,0,0,.06);
    }
    .ri-card img { width: 100%; height: 110px; object-fit: cover; display: block; background: #f1f5f9; }
    .ri-card-file {
        width: 100%;
        height: 110px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        background: #f8fafc;
        color: #475569;
        gap: 6px;
    }
    .ri-card-del {
        position: absolute;
        top: 4px;
        right: 4px;
        background: rgba(220,38,38,.9);
        border: none;
        color: #fff;
        border-radius: 50%;
        width: 22px;
        height: 22px;
        font-size: 11px;
        cursor: pointer;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 0;
        line-height: 1;
        z-index: 2;
    }
    .ri-card:hover .ri-card-del { display: flex; }
    .ri-card-name {
        font-size: 10px;
        color: #64748b;
        padding: 4px 6px 6px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .modal-header-gradient {
        background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%);
        color: #fff;
    }

    #missing-raw-images-badge { cursor: pointer; }
    #missing-raw-images-badge.active-filter { box-shadow: 0 0 0 2px #fff, 0 0 0 4px #dc3545; }
    #missing-history-badge { cursor: pointer; }
    #missing-history-badge.active-filter { box-shadow: 0 0 0 2px #fff, 0 0 0 4px #dc3545; }
    #available-images-badge { cursor: pointer; }
    #available-images-badge.active-filter { box-shadow: 0 0 0 2px #fff, 0 0 0 4px #198754; }

    .ri-card-actions {
        display: flex;
        gap: 4px;
        padding: 0 6px 6px;
    }
    .ri-card-actions button,
    .ri-card-actions a {
        flex: 1;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        border-radius: 4px;
        font-size: 10px;
        padding: 2px 0;
        text-align: center;
        text-decoration: none;
        cursor: pointer;
        line-height: 1.4;
    }
    .ri-card-actions button:hover,
    .ri-card-actions a:hover { background: #e0e7ff; color: #1d4ed8; }
    .ri-card-actions { flex-wrap: wrap; }
    .ri-ebay-push {
        display: flex;
        gap: 4px;
        width: 100%;
        margin-top: 2px;
    }
    .ri-ebay-push button {
        flex: 1;
        border: 1px solid #86efac;
        background: #f0fdf4;
        color: #166534;
        border-radius: 4px;
        font-size: 9px;
        font-weight: 700;
        padding: 3px 0;
        cursor: pointer;
        line-height: 1.3;
    }
    .ri-ebay-push button:hover:not(:disabled) { background: #dcfce7; color: #14532d; }
    .ri-ebay-push button:disabled { opacity: .65; cursor: wait; }
    .ri-ebay-push button[data-account="ebay"] { border-color: #93c5fd; background: #eff6ff; color: #1d4ed8; }
    .ri-ebay-push button[data-account="ebay"]:hover:not(:disabled) { background: #dbeafe; }
    .ri-ebay-push button[data-account="ebay2"] { border-color: #fcd34d; background: #fffbeb; color: #92400e; }
    .ri-ebay-push button[data-account="ebay2"]:hover:not(:disabled) { background: #fef3c7; }
    .ri-ebay-push button[data-account="ebay3"] { border-color: #c4b5fd; background: #f5f3ff; color: #5b21b6; }
    .ri-ebay-push button[data-account="ebay3"]:hover:not(:disabled) { background: #ede9fe; }
    .ri-ebay-push button.is-pushed { box-shadow: inset 0 0 0 2px currentColor; font-weight: 800; }
    .ri-ebay-stamps { display: flex; justify-content: center; gap: 3px; flex-wrap: wrap; }
    .ri-ebay-stamp {
        display: inline-block;
        min-width: 28px;
        padding: 2px 5px;
        border-radius: 4px;
        border: 1px dashed #cbd5e1;
        color: #94a3b8;
        background: #f8fafc;
        font-size: 9px;
        font-weight: 700;
        line-height: 1.3;
        letter-spacing: .02em;
    }
    .ri-ebay-stamp.is-pushed.ri-ebay-stamp-ebay { border-style: solid; border-color: #93c5fd; background: #dbeafe; color: #1d4ed8; }
    .ri-ebay-stamp.is-pushed.ri-ebay-stamp-ebay2 { border-style: solid; border-color: #fcd34d; background: #fef3c7; color: #92400e; }
    .ri-ebay-stamp.is-pushed.ri-ebay-stamp-ebay3 { border-style: solid; border-color: #c4b5fd; background: #ede9fe; color: #5b21b6; }
    .ri-ebay-push-status {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
    }
    .ri-ebay-push-status .ri-ebay-stamp { font-size: 10px; min-width: 36px; padding: 3px 7px; }

    #rainbow-loader { display: none; text-align: center; padding: 40px; }

    .ri-ai-btn,
    .ri-ai-btn:hover,
    .ri-ai-btn:focus,
    .ri-ai-btn:active,
    .ri-ai-btn:disabled {
        background: linear-gradient(135deg, #7c3aed 0%, #2563eb 100%) !important;
        border: none !important;
        color: #fff !important;
        --bs-btn-color: #fff;
        --bs-btn-hover-color: #fff;
        --bs-btn-active-color: #fff;
        --bs-btn-disabled-color: #fff;
        box-shadow: 0 1px 2px rgba(37, 99, 235, .25);
    }
    .ri-ai-btn i,
    .ri-ai-btn:hover i,
    .ri-ai-btn:focus i {
        color: #fff !important;
    }
    .ri-ai-btn:hover, .ri-ai-btn:focus { filter: brightness(1.08); }
    .ri-cell-ai {
        padding: 4px 8px !important;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: .02em;
    }
    .ri-ai-overlay {
        position: fixed;
        inset: 0;
        z-index: 2050;
        background: rgba(15, 23, 42, .48);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .ri-ai-overlay-card {
        background: #fff;
        border-radius: 16px;
        padding: 36px 44px;
        text-align: center;
        box-shadow: 0 18px 50px rgba(15, 23, 42, .28);
        min-width: 280px;
        max-width: 420px;
    }
    .ri-ai-overlay-title {
        margin-top: 16px;
        font-size: 18px;
        font-weight: 700;
        color: #1e3a8a;
    }
    .ri-ai-overlay-sub {
        margin-top: 8px;
        font-size: 13px;
        color: #64748b;
        line-height: 1.4;
    }
    .ri-ai-logo-preview {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }
    .ri-ai-logo-chip {
        position: relative;
        width: 64px;
        height: 64px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #fff;
        overflow: hidden;
    }
    .ri-ai-logo-chip img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
        background: repeating-conic-gradient(#f1f5f9 0% 25%, #fff 0% 50%) 50% / 12px 12px;
    }
    .ri-ai-logo-chip button {
        position: absolute;
        top: 2px;
        right: 2px;
        width: 18px;
        height: 18px;
        border: 0;
        border-radius: 50%;
        background: #dc3545;
        color: #fff;
        font-size: 11px;
        line-height: 1;
        cursor: pointer;
        padding: 0;
    }

    #raw-images-table .tabulator-cell[tabulator-field="barcode"] {
        overflow: visible !important;
        padding: 8px 4px !important;
    }
    .ri-barcode-square {
        width: 91px;
        min-height: 83px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
        background: #fff;
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 6px 4px;
        box-sizing: border-box;
        gap: 3px;
        cursor: pointer;
        vertical-align: middle;
    }
    .ri-save-hero-btn { width: 32px; height: 32px; padding: 0; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; }
    .ri-save-opt { flex: 1; border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px; text-align: center; cursor: pointer; background: #fff; }
    .ri-save-opt.selected { border-color: #16a34a; box-shadow: 0 0 0 2px rgba(22,163,74,.2); }
    .ri-save-opt.disabled { opacity: .45; cursor: not-allowed; background: #f8fafc; }
    .ri-save-opt img { width: 100%; max-height: 130px; object-fit: contain; border-radius: 6px; background: #f8fafc; }
    .ri-save-opt .ri-save-opt-title { font-weight: 700; font-size: 12px; margin-top: 6px; }
    .ri-barcode-square:hover { box-shadow: 0 0 0 2px #4dd0e1; }
    .ri-barcode-square img,
    .ri-barcode-square svg {
        width: 77px;
        height: 34px;
        max-width: 77px;
        max-height: 34px;
        object-fit: contain;
        display: block;
        flex-shrink: 0;
        background: #fff;
    }
    .ri-barcode-sku {
        font-size: 8px;
        font-weight: 700;
        color: #1a3d7c;
        line-height: 1.2;
        text-align: center;
        width: 100%;
        word-break: break-word;
        max-height: 2.4em;
        overflow: hidden;
    }
    .ri-barcode-code {
        font-size: 8px;
        font-weight: 600;
        color: #374151;
        line-height: 1.2;
        text-align: center;
        width: 100%;
        word-break: break-all;
    }
    .ri-barcode-empty {
        width: 91px;
        min-height: 83px;
        border: 1px dashed #cbd5e1;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        font-size: 11px;
        background: #f8fafc;
    }
    #riBarcodeModal .modal-content { border-radius: 14px; border: 1px solid #c5d4ea; }
    #riBarcodeModalSku { font-size: 22px; font-weight: 700; color: #1a3d7c; word-break: break-word; }
    #riBarcodeModalCode { font-size: 16px; font-weight: 600; color: #1a3d7c; letter-spacing: .04em; word-break: break-all; }
    #riBarcodeModalMedia { min-height: 120px; display: flex; align-items: center; justify-content: center; border: 1px solid #e5e7eb; border-radius: 10px; padding: 16px; background: #fff; }
    #riBarcodeModalMedia img, #riBarcodeModalMedia svg { max-width: 100%; max-height: 160px; }
</style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.shared/page-title', [
        'page_title' => $pageTitle,
        'sub_title' => $pageSubtitle,
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="card-title mb-0">{{ $pageTitle }}</h4>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <button type="button" class="btn btn-sm ri-ai-btn" id="riAiBtn" title="{{ $isNoWm ? 'Remove the watermark from the hero image of all selected SKUs' : ($isHero2 ? 'Generate Hero Image 2 AI for all selected SKUs' : ($isBatchCoo ? 'Convert selected SKUs into Batch +COO AI images' : 'Generate AI images for all selected SKUs')) }}">
                            <i class="fas fa-wand-magic-sparkles me-1"></i> {{ $isBatchCoo ? 'Conversion AI' : 'AI' }}
                        </button>
                        @if($isBatchCoo)
                        <button type="button" class="btn btn-sm btn-outline-danger" id="riCooStampBtn" title="Stamp Made in China / country of origin on selected SKUs">
                            <i class="fas fa-stamp me-1"></i> Made in…
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="riChannelPushBtn" title="Upload Batch +COO images to marketplace channels">
                            <i class="fas fa-cloud-upload-alt me-1"></i> Upload to Channel
                        </button>
                        @endif
                        @if($isNoWm && !empty($ratioAiUrl))
                        <button type="button" class="btn btn-sm ri-ai-btn" id="riRatio11Btn" title="Make the 1:1 image of all selected SKUs with AI">
                            <i class="fas fa-wand-magic-sparkles me-1"></i> AI 1:1
                        </button>
                        <button type="button" class="btn btn-sm ri-ai-btn" id="riRatio34Btn" title="Make the 3:4 image of all selected SKUs with AI">
                            <i class="fas fa-wand-magic-sparkles me-1"></i> AI 3:4
                        </button>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Save the new 1:1 / 3:4 images of all selected SKUs">
                                <i class="fas fa-save me-1"></i> Save
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item js-ratio-save-bulk" href="#" data-ratio="1:1">Save 1:1 (selected)</a></li>
                                <li><a class="dropdown-item js-ratio-save-bulk" href="#" data-ratio="3:4">Save 3:4 (selected)</a></li>
                                <li><a class="dropdown-item js-ratio-save-bulk" href="#" data-ratio="both">Save both (selected)</a></li>
                            </ul>
                        </div>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Download the saved 1:1 / 3:4 images of all selected SKUs">
                                <i class="fas fa-download me-1"></i> Download
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item js-ratio-download" href="#" data-ratio="1:1">1:1 images (ZIP)</a></li>
                                <li><a class="dropdown-item js-ratio-download" href="#" data-ratio="3:4">3:4 images (ZIP)</a></li>
                            </ul>
                        </div>
                        @endif
                        @if($isHero2 && !empty($saveImageMasterUrl))
                        <button type="button" class="btn btn-sm btn-primary" id="riSaveSelectedBtn" title="Save Hero Image 2 of all selected SKUs to Image Master">
                            <i class="fas fa-save me-1"></i> Save Selected
                        </button>
                        @endif
                        @if($isHero2)
                        <div class="dropdown">
                            <button class="btn btn-sm btn-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Push Hero Image 2 of selected SKUs to one eBay account">
                                <i class="fas fa-cloud-upload-alt"></i> Bulk Push
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item js-bulk-push-ebay" href="#" data-account="ebay">eBay 1</a></li>
                                <li><a class="dropdown-item js-bulk-push-ebay" href="#" data-account="ebay2">eBay 2</a></li>
                                <li><a class="dropdown-item js-bulk-push-ebay" href="#" data-account="ebay3">eBay 3</a></li>
                            </ul>
                        </div>
                        @endif
                        <div class="dropdown">
                            <button class="btn btn-sm btn-warning dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-layer-group"></i> Bulk Update
                            </button>
                            <ul class="dropdown-menu">
                                <li>
                                    <a class="dropdown-item" href="#" id="bulkFromSheetBtn">
                                        <i class="fas fa-file-excel me-2"></i>From Sheet
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="#" id="bulkFromDropboxBtn">
                                        <i class="fab fa-dropbox me-2"></i>From Dropbox
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary" id="downloadSelectedBtn" title="Download {{ strtolower($pageTitle) }} for selected SKUs">
                            <i class="fas fa-download"></i> Download
                        </button>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-copy"></i> Copy
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <a class="dropdown-item" href="#" id="copySelectedSkusBtn">
                                        <i class="fas fa-barcode me-2"></i>Copy selected SKUs
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item" href="#" id="copySelectedUrlsBtn">
                                        <i class="fas fa-link me-2"></i>Copy selected image URLs
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <span class="badge bg-secondary fs-6 p-2" id="selectedCountBadge">Selected: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="available-images-badge" title="Click to show SKUs that have a {{ strtolower($manualColumnTitle) }} or AI image">
                            Image: <span id="availableImagesCount">0</span>
                        </span>
                        <span class="badge bg-danger fs-6 p-2" id="missing-raw-images-badge" title="SKUs with INV &gt; 0 that are missing {{ $manualColumnTitle }} (0 inventory is not counted)">
                            {{ $missingBadgeLabel }}: <span id="missingRawImagesCount">0</span>
                        </span>
                        @if ($isHero2)
                        <span class="badge bg-danger fs-6 p-2" id="missing-history-badge" title="Click to show only the SKUs whose History column is blank (not pushed to any eBay account yet)">
                            Missing: <span id="missingHistoryCount">0</span>
                        </span>
                        @endif
                        <span class="badge bg-primary fs-6 p-2">
                            SKUs: <span id="skuCountBadge">0</span>
                        </span>
                    </div>
                </div>

                <div class="card-body" style="padding: 0;">
                    <div id="raw-images-table-wrapper" style="height: calc(100vh - 220px); display: flex; flex-direction: column;">
                        <div class="p-2 bg-light border-bottom">
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <input type="text" id="parentSearch" class="form-control form-control-sm" placeholder="Search Parent... (0)">
                                </div>
                                <div class="col-md-4">
                                    <input type="text" id="skuSearch" class="form-control form-control-sm" placeholder="Search SKU... (0)">
                                </div>
                                <div class="col-md-4">
                                    <select id="filterRawImages" class="form-control form-control-sm">
                                        <option value="all">All SKUs</option>
                                        <option value="available">Available Images</option>
                                        <option value="missing">Missing Only (INV &gt; 0)</option>
                                        @if ($isHero2)
                                        <option value="history_missing">Missing History (blank)</option>
                                        @endif
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div id="raw-images-table" style="flex: 1;"></div>
                    </div>
                </div>

                <div id="rainbow-loader" class="rainbow-loader">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="mt-2 fw-semibold text-primary">Loading {{ $pageTitle }}...</div>
                </div>

                <div id="riAiProcessLoader" class="ri-ai-overlay" aria-live="polite" aria-busy="true">
                    <div class="ri-ai-overlay-card">
                        <div class="spinner-border text-primary" role="status" style="width:2.5rem;height:2.5rem;">
                            <span class="visually-hidden">Generating…</span>
                        </div>
                        <div class="ri-ai-overlay-title" id="riAiProcessLoaderTitle">Generating {{ $aiColumnTitle }}…</div>
                        <div class="ri-ai-overlay-sub" id="riAiProcessLoaderText">Please wait. This can take a minute.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="rawImageModal" tabindex="-1" aria-labelledby="rawImageModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title" id="rawImageModalLabel">
                        <i class="fas fa-image me-2"></i><span id="modalKindLabel">{{ $pageTitle }}</span> — <span id="modalSkuLabel"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="modalSku">
                    <div class="mb-2"><strong>SKU:</strong> <span id="modalSkuText"></span></div>
                    <div class="mb-2 text-muted small">Parent: <span id="modalParentText">—</span></div>
                    <div id="hero2EbayPushStatus" class="ri-ebay-push-status mb-3" style="display:none;"></div>
                    <div id="rawImageGrid" class="ri-modal-grid"></div>
                    <input type="file" id="rawImageFileInput" class="d-none" accept="image/*,.dng,.cr2,.cr3,.nef,.arw,.raf,.orf,.rw2,.tif,.tiff,.heic" multiple>
                    <div class="small text-muted mt-3" id="rawUploadHint">
                        JPG, PNG, WEBP, or camera RAW files. Max 50 MB each.
                    </div>
                    <div class="small text-success fw-semibold mt-1" id="rawUploadMsg" style="display:none;"></div>
                    <div class="small text-danger fw-semibold mt-1" id="rawUploadErr" style="display:none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="ebayHeroGalleryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title">
                        <i class="fas fa-image me-2"></i>Ebay H Img — <span id="ebayHeroSkuLabel"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-sm btn-outline-primary" id="ebayHeroFetchBtn">
                            <i class="fab fa-ebay me-1"></i> Fetch from eBay
                        </button>
                        <button type="button" class="btn btn-sm btn-success" id="ebayHeroAddBtn">
                            <i class="fas fa-plus me-1"></i> Add images
                        </button>
                        <input type="file" id="ebayHeroFileInput" class="d-none" accept="image/jpeg,image/png,image/webp" multiple>
                    </div>
                    <div class="small text-muted mb-2">Drag cards to rearrange. First image is the eBay gallery lead.</div>
                    <div id="ebayHeroGrid" class="ri-modal-grid"></div>
                    <div class="small text-success fw-semibold mt-2" id="ebayHeroMsg" style="display:none;"></div>
                    <div class="small text-danger fw-semibold mt-2" id="ebayHeroErr" style="display:none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="ebayHeroSaveBtn">
                        <i class="fas fa-save me-1"></i> Save to eBay
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="bulkSheetModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title"><i class="fas fa-file-excel me-2"></i>Bulk update from sheet</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 small mb-3">
                        Use columns <strong>SKU</strong> and <strong>URL</strong> (Dropbox or any direct image link). Existing images are kept; new files are added.
                    </div>
                    <div class="mb-3">
                        <a href="{{ $templateUrl }}" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-file-csv me-1"></i> Download CSV template
                        </a>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Upload CSV / Excel</label>
                        <input type="file" class="form-control form-control-sm" id="bulkSheetFile" accept=".csv,.xlsx,.xls,.txt">
                    </div>
                    <div class="text-center text-muted small mb-2">or</div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Google Sheet URL</label>
                        <input type="url" class="form-control form-control-sm" id="bulkSheetUrl" placeholder="https://docs.google.com/spreadsheets/d/...">
                        <div class="form-text">Sheet must be published or allow CSV export.</div>
                    </div>
                    <div id="bulkSheetResult" class="small"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-warning" id="bulkSheetSubmitBtn">
                        <i class="fas fa-upload me-1"></i> Import
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="bulkDropboxModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title"><i class="fab fa-dropbox me-2"></i>Bulk update from Dropbox</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 small mb-3">
                        Paste <strong>file</strong> share links (not folders). One per line as <code>SKU, URL</code>. If you paste only a URL, the filename is matched to a SKU. <code>dl=0</code> links are converted automatically.
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Dropbox file links</label>
                        <textarea class="form-control form-control-sm" id="bulkDropboxUrls" rows="8" placeholder="SKU-001, https://www.dropbox.com/s/.../image.jpg?dl=0"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Or upload a sheet of SKU + Dropbox URLs</label>
                        <input type="file" class="form-control form-control-sm" id="bulkDropboxFile" accept=".csv,.xlsx,.xls,.txt">
                    </div>
                    <div id="bulkDropboxResult" class="small"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-warning" id="bulkDropboxSubmitBtn">
                        <i class="fas fa-cloud-download-alt me-1"></i> Import
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if($isBatchCoo)
    <div class="modal fade" id="riCooStampModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title"><i class="fas fa-stamp me-2"></i>Made in / COO stamp</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Stamps a marketplace-style origin bar on the existing Batch +COO image, or the hero image if none is uploaded. 0-inventory SKUs can still be stamped if you select them.</p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="riCooCountry">Country</label>
                        <select class="form-select form-select-sm" id="riCooCountry">
                            @foreach($cooPresets as $key => $label)
                                <option value="{{ $key }}" @selected($key === 'china')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="riCooUseOrigin">
                        <label class="form-check-label" for="riCooUseOrigin">Use each SKU’s country of origin when it is set (otherwise the country above)</label>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="riCooCustom">Custom text (optional)</label>
                        <input type="text" class="form-control form-control-sm" id="riCooCustom" maxlength="80" placeholder="MADE IN CHINA">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="riCooBatch">Batch / lot line (optional)</label>
                        <input type="text" class="form-control form-control-sm" id="riCooBatch" maxlength="80" placeholder="BATCH 2026-09">
                    </div>
                    <div id="riCooStampHint" class="small text-muted"></div>
                    <div id="riCooStampResult" class="small mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-danger" id="riCooStampSubmitBtn">
                        <i class="fas fa-stamp me-1"></i> Stamp selected
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="riChannelPushModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title"><i class="fas fa-cloud-upload-alt me-2"></i>Upload Batch +COO to channels</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Uses the same marketplace image APIs as Image Master. Default is <strong>append</strong> — the Batch +COO file is added to the current gallery, not used as the only image.</p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="riChannelSelectAll">Select all</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="riChannelSelectNone">Clear</button>
                    </div>
                    <div class="row g-2" id="riChannelList">
                        @php
                            $channelLabels = $imageChannels['labels'] ?? [];
                            $enabledChannels = $imageChannels['enabled'] ?? array_keys($channelLabels);
                        @endphp
                        @foreach($enabledChannels as $channelKey)
                            <div class="col-md-4 col-sm-6">
                                <label class="form-check border rounded px-2 py-1 mb-0">
                                    <input class="form-check-input ri-channel-cb" type="checkbox" value="{{ $channelKey }}">
                                    <span class="form-check-label">{{ $channelLabels[$channelKey] ?? $channelKey }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3">
                        <label class="form-label fw-semibold">Push mode</label>
                        <select class="form-select form-select-sm" id="riChannelMode" style="max-width:360px;">
                            <option value="append">Append Batch +COO to existing channel images</option>
                            <option value="replace">Replace channel gallery with Batch +COO only</option>
                        </select>
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="riChannelDryRun">
                        <label class="form-check-label" for="riChannelDryRun">Dry run (validate only, no live API write)</label>
                    </div>
                    <div id="riChannelPushHint" class="small text-muted mt-2"></div>
                    <div id="riChannelPushResult" class="small mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="riChannelPushSubmitBtn">
                        <i class="fas fa-cloud-upload-alt me-1"></i> Upload
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    <div class="modal fade" id="riAiModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title"><i class="fas fa-wand-magic-sparkles me-2"></i><span id="riAiModalTitle">AI prompt</span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold" for="riAiPrompt">Prompt</label>
                    <textarea class="form-control" id="riAiPrompt" rows="8" maxlength="8000">{{ $savedAiPrompt }}</textarea>
                    <div class="form-text" id="riAiFormHint">Edits are saved automatically. Gemini generates a {{ $isNoWm ? 'watermark-free hero' : ($isHero2 ? 'Hero Image 2 AI' : ($isBatchCoo ? 'Batch +COO AI' : 'raw-shoot')) }} image for every selected SKU, one after another. Ctrl / ⌘ + Enter to save and close.</div>
                    <div class="mt-3"@if($isNoWm) style="display:none"@endif>
                        <label class="form-label fw-semibold mb-1" for="riAiLogoInput">Logos (optional)</label>
                        <div class="small text-muted mb-2">Upload logos to include in every AI image. They stay saved for everyone until someone removes or replaces them.</div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="riAiLogoBtn">
                            <i class="fas fa-upload me-1"></i> Upload logos
                        </button>
                        <input type="file" id="riAiLogoInput" class="d-none" accept="image/png,image/jpeg,image/webp,image/gif" multiple>
                        <div id="riAiLogoPreview" class="ri-ai-logo-preview mt-2"></div>
                    </div>
                    <div id="riAiSelectedHint" class="small mt-2 text-muted"></div>
                    <div id="riAiResult" class="small mt-3"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn ri-ai-btn" id="riAiSubmitBtn">
                        <i class="fas fa-save me-1"></i> Save and Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if (!empty($saveImageMasterUrl))
    <div class="modal fade" id="riSaveHero2Modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title mb-0"><i class="fas fa-save me-2"></i>Save to Image Master — <span id="riSaveHero2Sku"></span></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">Choose which image to save as <strong>Hero 2</strong> (Image 2) in Image Master. It will <strong>overwrite</strong> the image currently in that column.</p>
                    <div class="d-flex gap-3" id="riSaveHero2Options"></div>
                    <div id="riSaveHero2Msg" class="small mt-3"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="riSaveHero2ConfirmBtn"><i class="fas fa-save me-1"></i> Save</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($isNoWm && !empty($ratioAiUrl))
    <div class="modal fade" id="riRatioModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title mb-0"><i class="fas fa-wand-magic-sparkles me-2"></i><span id="riRatioTitle">1:1 image AI</span></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold" for="riRatioPrompt">Prompt</label>
                    <textarea class="form-control" id="riRatioPrompt" rows="6" maxlength="8000"></textarea>
                    <div class="form-text">Edits are saved automatically and shared. The image is made from the watermark-free image of each SKU (Hero Without Watermark AI, else the manual one, else the product hero) and replaces the SKU's current image in this column.</div>
                    <div id="riRatioHint" class="small mt-2 text-muted"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn ri-ai-btn" id="riRatioRunBtn"><i class="fas fa-wand-magic-sparkles me-1"></i> Run</button>
                </div>
            </div>
        </div>
    </div>
    @endif

    <div class="modal fade" id="riBarcodeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title mb-0 text-muted">Barcode</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center d-flex flex-column align-items-center gap-3">
                    <div id="riBarcodeModalSku"></div>
                    <div id="riBarcodeModalMedia"></div>
                    <div id="riBarcodeModalCode"></div>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const rawImagesDataUrl = @json($dataUrl);
        const rawImagesUploadUrl = @json($uploadUrl);
        const rawImagesDestroyBaseUrl = @json($destroyBaseUrl);
        const rawImagesBulkImportUrl = @json($bulkImportUrl);
        const rawImagesDownloadUrl = @json($downloadUrl);
        const rawImagesAiPromptUrl = @json($aiPromptUrl);
        const rawImagesAiPromptSaveUrl = @json($aiPromptSaveUrl);
        const rawImagesCachedImageUrl = @json($cachedImageUrl ?? (\Illuminate\Support\Facades\Route::has('raw.images.cached.image') ? route('raw.images.cached.image') : url('/raw-images/cached-image')));
        const ebayHeroFetchUrl = @json(\Illuminate\Support\Facades\Route::has('image.master.ebay.images') ? route('image.master.ebay.images') : url('/image-master/ebay-images'));
        const ebayHeroUploadUrl = @json(\Illuminate\Support\Facades\Route::has('image.master.upload') ? route('image.master.upload') : url('/image-master/upload'));
        const ebayHeroSaveUrl = @json(\Illuminate\Support\Facades\Route::has('raw.images.ebay.hero.save') ? route('raw.images.ebay.hero.save') : $uploadUrl);
        const rawImagesPageTitle = @json($pageTitle);
        const rawImagesManualColumnTitle = @json($manualColumnTitle);
        const rawImagesAiColumnTitle = @json($aiColumnTitle);
        const rawImagesIsHero2 = @json((bool) $isHero2);
        const rawImagesSaveImageMasterUrl = @json($saveImageMasterUrl ?? null);
        const rawImagesIsBatchCoo = @json((bool) $isBatchCoo);
        const rawImagesIsNoWm = @json((bool) $isNoWm);
        const rawImagesRatioAiUrl = @json($ratioAiUrl ?? '');
        const rawImagesRatioPromptSaveUrl = @json($ratioPromptSaveUrl ?? '');
        const rawImagesRatioSaveUrl = @json($ratioSaveUrl ?? '');
        const rawImagesRatioDownloadUrl = @json($ratioDownloadUrl ?? '');
        const rawImagesRatioPrompts = @json($ratioPrompts ?? new \stdClass());
        const rawImagesStampCooUrl = @json($stampCooUrl);
        const rawImagesPushChannelsUrl = @json($pushChannelsUrl);
        const rawImagesPushEbayUrl = @json($pushEbayUrl ?? '');
        const rawImagesBulkPushEbayUrl = @json($bulkPushEbayUrl ?? '');
        const hero2EbayAccounts = [
            { id: 'ebay', short: 'EB1', label: 'eBay 1' },
            { id: 'ebay2', short: 'EB2', label: 'eBay 2' },
            { id: 'ebay3', short: 'EB3', label: 'eBay 3' }
        ];
        const rawImagesZipFileName = @json($zipFileName);
        const riImageWarm = new Set();

        function isParentRow(item) {
            return !!(item && item.SKU && String(item.SKU).toUpperCase().includes('PARENT'));
        }

        function cachedImageSrc(url, thumbUrl) {
            if (thumbUrl && String(thumbUrl).indexOf('/storage/image-cache/') !== -1) {
                return thumbUrl;
            }
            return url || thumbUrl || '';
        }

        function warmImage(url) {
            if (!url || riImageWarm.has(url)) return url;
            riImageWarm.add(url);
            const img = new Image();
            img.decoding = 'async';
            img.src = url;
            return url;
        }

        // Hero Without Watermark: hand-uploaded 1:1 / 3:4 pictures ("+" placeholder after each ratio column).
        function isRatioManualSource(source) { return source === 'm11' || source === 'm34'; }
        function ratioManualLabel(source) { return source === 'm34' ? '3:4 image' : '1:1 image'; }

        function rawImageSourceImages(row, source) {
            if (source === 'm11') return Array.isArray(row.ratio11_manual_images) ? row.ratio11_manual_images : [];
            if (source === 'm34') return Array.isArray(row.ratio34_manual_images) ? row.ratio34_manual_images : [];
            if (source === 'ai') return Array.isArray(row.raw_ai_images) ? row.raw_ai_images : [];
            return Array.isArray(row.raw_images) ? row.raw_images : [];
        }

        function rawImageCellHtml(row, source) {
            const sku = row.SKU || '';
            const isAi = source === 'ai';
            const images = rawImageSourceImages(row, source);
            const titles = {
                ai: 'View ' + rawImagesAiColumnTitle,
                manual: 'View / add ' + rawImagesManualColumnTitle.toLowerCase()
            };
            titles.m11 = 'View / add 1:1 image';
            titles.m34 = 'View / add 3:4 image';
            const title = titles[source] || titles.manual;
            if (source === 'ai' && !images.length && (row.ai_generating || riAiLoadingSkus.has(sku))) {
                return '<span class="ri-ai-loading" title="Generating AI image…"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i></span>';
            }
            if (!images.length) {
                if (isAi) {
                    return '<button type="button" class="btn btn-sm ri-ai-btn ri-cell-ai js-open-ai-prompt" data-sku="' + escapeHtml(sku) + '" title="Add prompt for ' + escapeHtml(rawImagesAiColumnTitle) + '">'
                        + '<i class="fas fa-wand-magic-sparkles me-1"></i> AI</button>';
                }
                const addTitle = isRatioManualSource(source) ? ratioManualLabel(source) : rawImagesManualColumnTitle;
                return '<button type="button" class="ri-cell-plus js-open-raw-modal" data-sku="' + escapeHtml(sku) + '" data-source="' + (isRatioManualSource(source) ? source : 'manual') + '" title="Add ' + addTitle + '">+</button>';
            }
            const first = images[0];
            const count = images.length;
            const alt = source === 'ai' ? 'Raw AI' : 'Raw';
            let inner;
            if ((first.previewable !== false) && (first.thumb_url || first.url)) {
                inner = thumbHtml(cachedImageSrc(first.url, first.thumb_url), alt);
            } else {
                inner = '<i class="fas fa-file-image" style="font-size:22px;color:#2c6ed5;"></i>';
            }
            return '<button type="button" class="btn btn-link p-0 js-open-raw-modal" data-sku="' + escapeHtml(sku) + '" data-source="' + escapeHtml(source) + '" title="' + title + '" style="position:relative;display:inline-flex;">'
                + inner
                + (count > 1 ? '<span class="ri-cell-count">' + count + '</span>' : '')
                + '</button>';
        }

        function thumbHtml(url, alt, href) {
            if (!url) return '<span class="text-muted">—</span>';
            const src = warmImage(url);
            const fallback = href && href !== url ? href : '';
            const img = '<img src="' + escapeHtml(src) + '" class="ri-cell-thumb" alt="' + escapeHtml(alt || '') + '" loading="lazy" decoding="async"'
                + (fallback ? ' data-fallback="' + escapeHtml(fallback) + '"' : '')
                + ' onerror="if(this.dataset.fallback){ var f=this.dataset.fallback; this.dataset.fallback=\'\'; this.src=f; } else { this.style.visibility=\'hidden\'; }">';
            if (!href) return img;
            return '<a href="' + escapeHtml(href) + '" target="_blank" title="Image Master / Images tab">' + img + '</a>';
        }

        function ebayHeroImages(row) {
            if (row && Array.isArray(row.ebay_hero_images) && row.ebay_hero_images.length) {
                return row.ebay_hero_images;
            }
            const url = (row && row.ebay_hero_image) || '';
            if (!url) return [];
            return [{ url: url, thumb_url: (row && row.ebay_hero_thumb) || url }];
        }

        function hero2EbayPushes(row) {
            const raw = row && row.hero2_ebay_pushes;
            if (!raw || typeof raw !== 'object') return {};
            return raw;
        }

        function hero2HasImage(row) {
            return rawImageSourceImages(row, 'manual').length > 0
                || rawImageSourceImages(row, 'ai').length > 0;
        }

        // The History column is blank (a dash) when the SKU was not pushed to any eBay account.
        function hero2HistoryIsBlank(row) {
            const pushes = hero2EbayPushes(row);
            return !hero2EbayAccounts.some(function (a) {
                const p = pushes[a.id];
                return !!(p && p.pushed_at);
            });
        }

        function hero2HistoryCellHtml(row) {
            if (!hero2HasImage(row)) {
                return '<span class="text-muted" title="No Hero Image 2 to push">—</span>';
            }
            const pushes = hero2EbayPushes(row);
            const stamps = hero2EbayAccounts.reduce(function (html, a) {
                const p = pushes[a.id];
                if (!p || !p.pushed_at) {
                    return html;
                }
                let title = a.label + ' updated ' + (p.pushed_at_label || '');
                if (p.variation_value) title += ' — ' + p.variation_value;
                return html + '<span class="ri-ebay-stamp is-pushed ri-ebay-stamp-' + a.id + '" title="' + escapeHtml(title) + '">' + a.short + '</span>';
            }, '');
            if (!stamps) {
                return '<span class="text-muted" title="Hero Image 2 not pushed to eBay yet">—</span>';
            }
            return '<div class="ri-ebay-stamps">' + stamps + '</div>';
        }

        function renderHero2EbayPushStatus(row) {
            const el = document.getElementById('hero2EbayPushStatus');
            if (!el) return;
            if (!rawImagesIsHero2) {
                el.style.display = 'none';
                el.innerHTML = '';
                return;
            }
            const pushes = hero2EbayPushes(row);
            const parts = ['<span class="small text-muted me-1">Pushed to:</span>'];
            let any = false;
            hero2EbayAccounts.forEach(function (a) {
                const p = pushes[a.id];
                if (p && p.pushed_at) {
                    any = true;
                    let title = p.pushed_at_label || '';
                    if (p.variation_value) title += ' · ' + p.variation_value;
                    parts.push('<span class="ri-ebay-stamp is-pushed ri-ebay-stamp-' + a.id + '" title="' + escapeHtml(title) + '">' + a.label + (p.pushed_at_label ? ' · ' + p.pushed_at_label : '') + '</span>');
                }
            });
            if (!any) {
                el.innerHTML = '<span class="small text-muted">Not pushed to any eBay account yet.</span>';
            } else {
                el.innerHTML = parts.join('');
            }
            el.style.display = 'flex';
        }

        function applyHero2PushStamp(sku, account, stamp) {
            if (!account) return;
            const next = stamp && typeof stamp === 'object' ? Object.assign({}, stamp) : {};
            if (!next.pushed_at) {
                next.pushed_at = new Date().toISOString();
                next.pushed_at_label = next.pushed_at_label || 'just now';
            }
            const item = findDataItemBySku(sku);
            const current = Object.assign({}, hero2EbayPushes(item || {}));
            current[account] = next;
            patchRowsBySku(sku, { hero2_ebay_pushes: current });
            // The SKU now has a History entry: refresh the Missing count and drop it from the Missing view.
            updateCounts();
            if (document.getElementById('filterRawImages').value === 'history_missing') applyFilters();
            if (document.getElementById('modalSku') && skuKey(document.getElementById('modalSku').value) === skuKey(sku)) {
                renderHero2EbayPushStatus(findDataItemBySku(sku));
                const grid = document.getElementById('rawImageGrid');
                if (grid) {
                    grid.querySelectorAll('.js-push-ebay[data-account="' + account + '"]').forEach(function (btn) {
                        btn.classList.add('is-pushed');
                    });
                }
            }
        }

        function ebayHeroCellHtml(row) {
            const images = ebayHeroImages(row);
            const sku = row.SKU || '';
            if (!images.length) {
                return '<button type="button" class="ri-cell-plus js-open-ebay-hero" data-sku="' + escapeHtml(sku) + '" title="Add Ebay H Img">+</button>';
            }
            const first = images[0];
            const src = cachedImageSrc(first.url, first.thumb_url);
            const count = images.length;
            const inner = thumbHtml(src, 'Ebay H Img');
            return '<button type="button" class="btn btn-link p-0 js-open-ebay-hero" data-sku="' + escapeHtml(sku) + '" title="'
                + (count > 1 ? (count + ' eBay images — drag to rearrange') : 'Open eBay images') + '" style="position:relative;display:inline-flex;">'
                + inner
                + (count > 1 ? '<span class="ri-cell-count">' + count + '</span>' : '')
                + '</button>';
        }

        let ebayHeroSku = '';
        let ebayHeroUrls = [];
        let ebayHeroDragFrom = null;
        const ebayHeroMax = 12;

        function setEbayHeroMsg(text) {
            const el = document.getElementById('ebayHeroMsg');
            if (!el) return;
            el.style.display = text ? 'block' : 'none';
            el.textContent = text || '';
        }
        function setEbayHeroErr(text) {
            const el = document.getElementById('ebayHeroErr');
            if (!el) return;
            el.style.display = text ? 'block' : 'none';
            el.textContent = text || '';
        }

        function uniqueEbayUrls(urls) {
            const seen = {};
            const out = [];
            (urls || []).forEach(function (u) {
                const url = String((typeof u === 'string' ? u : (u && (u.url || u.cdn_url))) || '').trim();
                if (!url) return;
                const key = url.toLowerCase();
                if (seen[key]) return;
                seen[key] = true;
                out.push(url);
            });
            return out.slice(0, ebayHeroMax);
        }

        function renderEbayHeroGrid() {
            const grid = document.getElementById('ebayHeroGrid');
            if (!grid) return;
            const cards = ebayHeroUrls.map(function (url, idx) {
                const src = cachedImageSrc(url);
                return '<div class="eh-card" draggable="true" data-idx="' + idx + '">'
                    + '<span class="eh-card-badge">' + (idx === 0 ? 'MAIN' : (idx + 1)) + '</span>'
                    + '<button type="button" class="eh-card-del" data-i="' + idx + '" title="Remove">&times;</button>'
                    + '<img src="' + escapeHtml(src) + '" alt="eBay ' + (idx + 1) + '" draggable="false">'
                    + '</div>';
            }).join('');
            grid.innerHTML = cards
                + (ebayHeroUrls.length < ebayHeroMax
                    ? '<button type="button" class="eh-add-tile" id="ebayHeroAddTile"><span style="font-size:22px;">+</span><span class="small">Add image</span></button>'
                    : '');

            grid.querySelectorAll('.eh-card-del').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const i = parseInt(btn.getAttribute('data-i'), 10);
                    ebayHeroUrls.splice(i, 1);
                    renderEbayHeroGrid();
                });
            });
            const addTile = document.getElementById('ebayHeroAddTile');
            if (addTile) addTile.addEventListener('click', function () {
                document.getElementById('ebayHeroFileInput').click();
            });

            ebayHeroDragFrom = null;
            grid.querySelectorAll('.eh-card').forEach(function (card) {
                card.addEventListener('dragstart', function (e) {
                    ebayHeroDragFrom = parseInt(card.getAttribute('data-idx'), 10);
                    card.classList.add('dragging');
                    e.dataTransfer.effectAllowed = 'move';
                });
                card.addEventListener('dragend', function () {
                    card.classList.remove('dragging');
                    ebayHeroDragFrom = null;
                });
                card.addEventListener('dragover', function (e) { e.preventDefault(); });
                card.addEventListener('drop', function (e) {
                    e.preventDefault();
                    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                        uploadEbayHeroFiles(e.dataTransfer.files);
                        return;
                    }
                    const to = parseInt(card.getAttribute('data-idx'), 10);
                    if (ebayHeroDragFrom === null || ebayHeroDragFrom === to) return;
                    const moved = ebayHeroUrls.splice(ebayHeroDragFrom, 1)[0];
                    ebayHeroUrls.splice(to, 0, moved);
                    renderEbayHeroGrid();
                });
            });

            grid.ondragover = function (e) {
                if (e.dataTransfer && Array.from(e.dataTransfer.types || []).indexOf('Files') !== -1) {
                    e.preventDefault();
                }
            };
            grid.ondrop = function (e) {
                if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) return;
                e.preventDefault();
                uploadEbayHeroFiles(e.dataTransfer.files);
            };
        }

        function applyEbayHeroToSku(sku, images) {
            const patch = {
                ebay_hero_images: images,
                ebay_hero_image: images.length ? images[0].url : null,
                ebay_hero_thumb: images.length ? (images[0].thumb_url || images[0].url) : null,
                ebay_hero_image_count: images.length
            };
            const item = tableData.find(function (d) { return d.SKU === sku; });
            if (item) Object.assign(item, patch);
            if (table) {
                table.searchRows('SKU', '=', sku).forEach(function (row) { row.update(patch); });
            }
        }

        function openEbayHeroGallery(sku) {
            ebayHeroSku = sku || '';
            document.getElementById('ebayHeroSkuLabel').textContent = ebayHeroSku;
            const item = tableData.find(function (d) { return d.SKU === ebayHeroSku; }) || {};
            ebayHeroUrls = uniqueEbayUrls(ebayHeroImages(item).map(function (img) { return img.url; }));
            setEbayHeroMsg('');
            setEbayHeroErr('');
            renderEbayHeroGrid();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('ebayHeroGalleryModal')).show();
            fetchEbayHeroImages(true);
        }

        function fetchEbayHeroImages(silent) {
            if (!ebayHeroSku) return;
            setEbayHeroErr('');
            const fetchBtn = document.getElementById('ebayHeroFetchBtn');
            if (fetchBtn) fetchBtn.disabled = true;
            if (!silent) setEbayHeroMsg('Fetching from eBay…');
            fetch(ebayHeroFetchUrl + '?sku=' + encodeURIComponent(ebayHeroSku) + '&account=ebay', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                const urls = uniqueEbayUrls(result.data.images || []);
                if (urls.length) {
                    ebayHeroUrls = urls;
                    renderEbayHeroGrid();
                    applyEbayHeroToSku(ebayHeroSku, urls.map(function (url) { return { url: url, thumb_url: url }; }));
                    setEbayHeroMsg('Loaded ' + urls.length + ' image' + (urls.length === 1 ? '' : 's') + ' from eBay.');
                    setEbayHeroErr('');
                    return;
                }
                if (!silent || !ebayHeroUrls.length) {
                    setEbayHeroMsg('');
                    setEbayHeroErr((result.data && result.data.message) || 'No eBay images for this SKU. Use Add images.');
                }
            })
            .catch(function () {
                if (!silent || !ebayHeroUrls.length) {
                    setEbayHeroMsg('');
                    setEbayHeroErr('Could not fetch eBay images.');
                }
            })
            .finally(function () {
                if (fetchBtn) fetchBtn.disabled = false;
            });
        }

        function uploadEbayHeroFiles(fileList) {
            if (!ebayHeroSku) {
                setEbayHeroErr('SKU is missing.');
                return;
            }
            const room = ebayHeroMax - ebayHeroUrls.length;
            if (room <= 0) {
                setEbayHeroErr('eBay allows 12 images. Remove one first.');
                return;
            }
            const files = Array.from(fileList || []).slice(0, room);
            if (!files.length) return;
            const form = new FormData();
            form.append('sku', ebayHeroSku);
            files.forEach(function (file) { form.append('files[]', file); });
            setEbayHeroMsg('Uploading…');
            setEbayHeroErr('');
            fetch(ebayHeroUploadUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: form
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                const uploaded = (result.data && (result.data.urls || result.data.images)) || [];
                const urls = uniqueEbayUrls(uploaded.map(function (item) {
                    return typeof item === 'string' ? item : (item && (item.url || item.cdn_url));
                }));
                if (!result.ok || !urls.length) {
                    setEbayHeroMsg('');
                    setEbayHeroErr((result.data && result.data.message) || 'Upload failed.');
                    return;
                }
                ebayHeroUrls = uniqueEbayUrls(ebayHeroUrls.concat(urls));
                renderEbayHeroGrid();
                setEbayHeroMsg('Added ' + urls.length + ' image' + (urls.length === 1 ? '' : 's') + '. Drag to arrange, then Save to eBay.');
                setEbayHeroErr('');
            })
            .catch(function () {
                setEbayHeroMsg('');
                setEbayHeroErr('Upload failed.');
            });
        }

        function saveEbayHeroImages() {
            if (!ebayHeroSku) return;
            if (!ebayHeroUrls.length) {
                setEbayHeroErr('Add at least one image first.');
                return;
            }
            const btn = document.getElementById('ebayHeroSaveBtn');
            if (btn) btn.disabled = true;
            setEbayHeroMsg('Saving to eBay…');
            setEbayHeroErr('');
            fetch(ebayHeroSaveUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ sku: ebayHeroSku, images: ebayHeroUrls, ebay_hero: true })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (!result.data.success) {
                    setEbayHeroMsg('');
                    setEbayHeroErr(result.data.message || 'Save failed.');
                    return;
                }
                const images = result.data.images || ebayHeroUrls.map(function (url) { return { url: url, thumb_url: url }; });
                applyEbayHeroToSku(ebayHeroSku, images);
                setEbayHeroMsg(result.data.message || 'Saved to eBay.');
                setEbayHeroErr('');
            })
            .catch(function () {
                setEbayHeroMsg('');
                setEbayHeroErr('Save failed.');
            })
            .finally(function () {
                if (btn) btn.disabled = false;
            });
        }

        function setupEbayHeroHandlers() {
            const fetchBtn = document.getElementById('ebayHeroFetchBtn');
            const addBtn = document.getElementById('ebayHeroAddBtn');
            const fileInput = document.getElementById('ebayHeroFileInput');
            const saveBtn = document.getElementById('ebayHeroSaveBtn');
            if (fetchBtn) fetchBtn.addEventListener('click', function () { fetchEbayHeroImages(false); });
            if (addBtn) addBtn.addEventListener('click', function () { fileInput && fileInput.click(); });
            if (fileInput) fileInput.addEventListener('change', function () {
                uploadEbayHeroFiles(fileInput.files);
                fileInput.value = '';
            });
            if (saveBtn) saveBtn.addEventListener('click', saveEbayHeroImages);
        }

        function barcodeCellHtml(row) {
            const sku = String(row.SKU || '').trim();
            const code = String(row.barcode || row.upc || '').trim();
            const img = String(row.barcode_image || '').trim();
            if (!code && !img) {
                return '<div class="ri-barcode-empty">No barcode</div>';
            }
            const media = code
                ? '<svg class="ri-barcode-svg" data-barcode="' + escapeHtml(code) + '"></svg>'
                : '<img src="' + escapeHtml(img) + '" alt="Barcode">';
            return '<div class="ri-barcode-open ri-barcode-square" role="button" tabindex="0" title="View barcode"'
                + ' data-sku="' + escapeHtml(sku) + '" data-code="' + escapeHtml(code) + '" data-img="' + escapeHtml(img) + '">'
                + '<div class="ri-barcode-sku">' + escapeHtml(sku || '—') + '</div>'
                + media
                + '<div class="ri-barcode-code">' + escapeHtml(code || '—') + '</div>'
                + '</div>';
        }

        function paintBarcodeSvg(svg, code, large) {
            if (!svg || !code || typeof JsBarcode !== 'function') return;
            const digits = String(code).replace(/\D/g, '');
            const format = (digits.length === 11 || digits.length === 12) ? 'UPC' : 'CODE128';
            const opts = {
                format: format,
                displayValue: false,
                margin: 0,
                width: large ? 2.6 : 1,
                height: large ? 140 : 34,
                background: '#ffffff',
                lineColor: '#111827'
            };
            try {
                JsBarcode(svg, format === 'UPC' ? digits : code, opts);
            } catch (e) {
                try {
                    JsBarcode(svg, code, Object.assign({}, opts, { format: 'CODE128' }));
                } catch (e2) {}
            }
        }

        function paintBarcodeSvgs(root) {
            (root || document).querySelectorAll('.ri-barcode-svg').forEach(function (svg) {
                paintBarcodeSvg(svg, (svg.getAttribute('data-barcode') || '').trim(), false);
            });
        }

        function openBarcodeModal(el) {
            const sku = el.getAttribute('data-sku') || '';
            const code = el.getAttribute('data-code') || '';
            const img = el.getAttribute('data-img') || '';
            document.getElementById('riBarcodeModalSku').textContent = sku || '—';
            document.getElementById('riBarcodeModalCode').textContent = code || '—';
            const media = document.getElementById('riBarcodeModalMedia');
            if (code && typeof JsBarcode === 'function') {
                media.innerHTML = '<svg id="riBarcodeModalSvg"></svg>';
                paintBarcodeSvg(document.getElementById('riBarcodeModalSvg'), code, true);
            } else if (img) {
                media.innerHTML = '<img src="' + escapeHtml(img) + '" alt="Barcode">';
            } else {
                media.innerHTML = '<span class="text-muted">No barcode</span>';
            }
            bootstrap.Modal.getOrCreateInstance(document.getElementById('riBarcodeModal')).show();
        }
        let riAiSaveTimer = null;
        let riAiLastSaved = @json($savedAiPrompt);
        let riAiTarget = 'raw';
        const riAiLoadingSkus = new Set();
        let riAiLogoFiles = [];
        let riAiSavedLogos = @json($savedAiLogos);
        if (!Array.isArray(riAiSavedLogos)) riAiSavedLogos = [];
        let riAiLogoPersist = Promise.resolve();
        let riAiLogoPersistAgain = false;
        const riSelected = new Set();
        let tableData = [];
        let table;
        let rawImageModal;
        let bulkSheetModal;
        let bulkDropboxModal;
        let riAiModal;
        let riCooStampModal;
        let riChannelPushModal;
        let missingFilterOn = false;
        let imageFilterOn = false;
        let currentModalSource = 'manual';

        document.addEventListener('DOMContentLoaded', function () {
            rawImageModal = new bootstrap.Modal(document.getElementById('rawImageModal'));
            bulkSheetModal = new bootstrap.Modal(document.getElementById('bulkSheetModal'));
            bulkDropboxModal = new bootstrap.Modal(document.getElementById('bulkDropboxModal'));
            riAiModal = new bootstrap.Modal(document.getElementById('riAiModal'));
            if (rawImagesIsBatchCoo) {
                const stampEl = document.getElementById('riCooStampModal');
                const pushEl = document.getElementById('riChannelPushModal');
                if (stampEl) riCooStampModal = new bootstrap.Modal(stampEl);
                if (pushEl) riChannelPushModal = new bootstrap.Modal(pushEl);
            }
            initializeTabulator();
            setupSearchHandlers();
            setupModalHandlers();
            setupTableEvents();
            setupBulkHandlers();
            setupAiHandlers();
            setupBatchCooHandlers();
            setupEbayHeroHandlers();
            renderAiLogoPreview();
        });

        function initializeTabulator() {
            document.getElementById('rainbow-loader').style.display = 'block';

            table = new Tabulator('#raw-images-table', {
                ajaxURL: rawImagesDataUrl,
                ajaxSorting: false,
                ajaxResponse: function (url, params, response) {
                    if (response && Array.isArray(response.data)) {
                        tableData = response.data;
                        updateCounts();
                        updateSelectedCount();
                        hideLoader();
                        return response.data.filter(function (row) { return !isParentRow(row); });
                    }
                    hideLoader();
                    return [];
                },
                ajaxError: function () {
                    hideLoader();
                    alert('Failed to load ' + rawImagesPageTitle + ' data.');
                },
                renderComplete: function () {
                    paintBarcodeSvgs(document.getElementById('raw-images-table'));
                    document.querySelectorAll('.ri-row-select').forEach(function (cb) {
                        cb.checked = riSelected.has(skuKey(cb.getAttribute('data-sku')));
                    });
                    updateSelectedCount();
                },
                layout: 'fitData',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 200, 500],
                paginationCounter: 'rows',
                rowFormatter: function (row) {
                    const data = row.getData();
                    if (data.SKU && String(data.SKU).toUpperCase().includes('PARENT')) {
                        row.getElement().classList.add('parent-row');
                    }
                },
                langs: {
                    default: {
                        pagination: {
                            page_size: 'Show',
                            counter: { showing: 'Showing', of: 'of', rows: 'rows' }
                        }
                    }
                },
                columns: [
                    {
                        title: "<input type='checkbox' id='ri-select-all' title='Select all'>",
                        field: 'row_select',
                        width: 44,
                        hozAlign: 'center',
                        headerSort: false,
                        frozen: true,
                        formatter: function (cell) {
                            const sku = cell.getData().SKU || '';
                            const checked = riSelected.has(skuKey(sku)) ? ' checked' : '';
                            return "<input type='checkbox' class='ri-row-select' data-sku='" + escapeHtml(sku) + "'" + checked + ">";
                        }
                    },
                    {
                        title: 'Images',
                        field: 'image_path',
                        width: 80,
                        frozen: true,
                        hozAlign: 'center',
                        formatter: function (cell) {
                            const value = cell.getValue();
                            if (!value) return '-';
                            return thumbHtml(cachedImageSrc(value), 'Product');
                        }
                    },
                    {
                        title: 'Parent',
                        field: 'Parent',
                        width: 150,
                        frozen: true
                    },
                    {
                        title: 'SKU',
                        field: 'SKU',
                        width: 200,
                        frozen: true,
                        formatter: function (cell) {
                            const sku = cell.getValue();
                            if (!sku) return '-';
                            return '<div style="display:flex;align-items:center;gap:5px;">'
                                + '<span>' + escapeHtml(sku) + '</span>'
                                + '<button type="button" class="btn btn-sm btn-link p-0 copy-sku-btn" data-sku="' + escapeHtml(sku) + '" title="Copy SKU">'
                                + '<i class="fas fa-copy"></i></button></div>';
                        }
                    },
                    {
                        title: 'Barcode',
                        field: 'barcode',
                        width: 115,
                        hozAlign: 'center',
                        headerSort: false,
                        formatter: function (cell) {
                            const html = barcodeCellHtml(cell.getData());
                            const el = cell.getElement();
                            setTimeout(function () { paintBarcodeSvgs(el); }, 0);
                            return html;
                        }
                    },
                    {
                        title: 'Inv',
                        field: 'shopify_inv',
                        width: 80,
                        hozAlign: 'center',
                        sorter: 'number',
                        formatter: function (cell) {
                            const value = cell.getValue();
                            if (value === 0 || value === '0') return '0';
                            if (value === null || value === undefined || value === '') return '-';
                            return String(value);
                        }
                    },
                    {
                        title: 'Ov L30',
                        field: 'ovl30',
                        width: 80,
                        hozAlign: 'center',
                        sorter: 'number',
                        formatter: function (cell) {
                            const value = cell.getValue();
                            return (value === null || value === undefined || value === '') ? '0' : String(value);
                        }
                    },
                    {
                        title: 'Dil',
                        field: 'dil',
                        width: 50,
                        hozAlign: 'center',
                        sorter: 'number',
                        formatter: function (cell) {
                            const value = cell.getValue();
                            let dilText = '0%';
                            let dilColor = '#a00211';
                            if (value !== null && value !== undefined && value !== '') {
                                const dilNum = parseFloat(value);
                                dilText = Math.round(dilNum) + '%';
                                if (dilNum < 25) dilColor = '#dc3545';
                                else if (dilNum >= 25 && dilNum < 50) dilColor = '#28a745';
                                else if (dilNum >= 50) dilColor = '#e83e8c';
                            }
                            return '<span style="color:' + dilColor + ';font-weight:bold;">' + dilText + '</span>';
                        }
                    },
                    {
                        title: 'Hero Image',
                        field: 'hero_image',
                        width: 90,
                        hozAlign: 'center',
                        headerSort: false,
                        formatter: function (cell) {
                            const row = cell.getData();
                            const value = cell.getValue();
                            if (!value) return '<span class="text-muted">—</span>';
                            const src = cachedImageSrc(value, row.hero_thumb);
                            return thumbHtml(src, 'Hero', value);
                        }
                    },
                    ...(rawImagesIsNoWm ? [] : [{
                        title: 'Ebay H Img',
                        field: 'ebay_hero_image',
                        width: 90,
                        hozAlign: 'center',
                        headerSort: false,
                        formatter: function (cell) {
                            return ebayHeroCellHtml(cell.getData());
                        }
                    }]),
                    {
                        title: rawImagesAiColumnTitle,
                        field: 'has_raw_ai_image',
                        width: 100,
                        hozAlign: 'center',
                        headerSort: false,
                        formatter: function (cell) {
                            return rawImageCellHtml(cell.getData(), 'ai');
                        }
                    },
                    {
                        title: rawImagesManualColumnTitle,
                        field: 'has_raw_image',
                        width: 90,
                        hozAlign: 'center',
                        headerSort: false,
                        formatter: function (cell) {
                            return rawImageCellHtml(cell.getData(), 'manual');
                        }
                    },
                    ...(rawImagesIsNoWm && rawImagesRatioAiUrl ? [
                        { title: '1:1', headerTooltip: '1:1 image (2000x2000) made by AI from the watermark-free image. Click this header to SAVE the new 1:1 images of all selected SKUs.', headerClick: function () { saveRatioImages('1:1', null); }, field: 'ratio11_images', width: 100, hozAlign: 'center', headerSort: false, formatter: function (cell) { return ratioCellHtml(cell.getData(), '1:1'); } },
                        { title: '1:1 Manual', headerTooltip: 'Add your own 1:1 image (click +)', field: 'ratio11_manual_images', width: 90, hozAlign: 'center', headerSort: false, formatter: function (cell) { return rawImageCellHtml(cell.getData(), 'm11'); } },
                        { title: '3:4', headerTooltip: '3:4 image (1500x2000) made by AI from the watermark-free image. Click this header to SAVE the new 3:4 images of all selected SKUs.', headerClick: function () { saveRatioImages('3:4', null); }, field: 'ratio34_images', width: 100, hozAlign: 'center', headerSort: false, formatter: function (cell) { return ratioCellHtml(cell.getData(), '3:4'); } },
                        { title: '3:4 Manual', headerTooltip: 'Add your own 3:4 image (click +)', field: 'ratio34_manual_images', width: 90, hozAlign: 'center', headerSort: false, formatter: function (cell) { return rawImageCellHtml(cell.getData(), 'm34'); } }
                    ] : []),
                    ...(rawImagesIsHero2 && rawImagesSaveImageMasterUrl ? [{
                        title: 'Save',
                        headerTooltip: 'Save Hero Image 2 or Hero Image 2 AI as Hero 2 (Image 2) in Image Master. Click this header to save ALL selected SKUs at once.',
                        field: 'save_hero2',
                        width: 70,
                        hozAlign: 'center',
                        headerSort: false,
                        headerClick: function () { openSaveHero2Multi(); },
                        formatter: function (cell) {
                            const sku = cell.getData().SKU || '';
                            if (!sku) return '';
                            return '<button type="button" class="btn btn-success ri-save-hero-btn js-save-hero2" data-sku="' + escapeHtml(sku) + '" title="Save to Image Master (Hero 2)"><i class="fas fa-save"></i></button>';
                        }
                    }] : []),
                    ...(rawImagesIsHero2 ? [{
                        title: 'History',
                        headerTooltip: 'History: EB1 / EB2 / EB3 only after this SKU’s Hero Image 2 was pushed to that eBay account. Dash means no image or not pushed.',
                        field: 'hero2_ebay_pushes',
                        width: 118,
                        hozAlign: 'center',
                        headerSort: false,
                        formatter: function (cell) {
                            return hero2HistoryCellHtml(cell.getData());
                        }
                    }] : [])
                ]
            });
        }

        function setupTableEvents() {
            const wrap = document.getElementById('raw-images-table');

            wrap.addEventListener('change', function (e) {
                if (e.target.id === 'ri-select-all') {
                    const on = !!e.target.checked;
                    currentPageSkus().forEach(function (sku) {
                        if (on) riSelected.add(skuKey(sku));
                        else riSelected.delete(skuKey(sku));
                    });
                    wrap.querySelectorAll('.ri-row-select').forEach(function (cb) {
                        cb.checked = riSelected.has(skuKey(cb.getAttribute('data-sku')));
                    });
                    updateSelectedCount();
                    return;
                }
                if (e.target.classList.contains('ri-row-select')) {
                    const sku = e.target.getAttribute('data-sku') || '';
                    if (e.target.checked) riSelected.add(skuKey(sku));
                    else riSelected.delete(skuKey(sku));
                    updateSelectedCount();
                }
            });

            wrap.addEventListener('click', function (e) {
                const copyBtn = e.target.closest('.copy-sku-btn');
                if (copyBtn) {
                    e.preventDefault();
                    copyToClipboard(copyBtn.getAttribute('data-sku') || '', null, 'SKU copied.');
                    return;
                }
                const ratioSaveBtn = e.target.closest('.js-ratio-save');
                if (ratioSaveBtn) {
                    e.preventDefault();
                    saveRatioImages(ratioSaveBtn.getAttribute('data-ratio') || '1:1', [ratioSaveBtn.getAttribute('data-sku') || '']);
                    return;
                }
                const ratioBtn = e.target.closest('.js-ratio-ai');
                if (ratioBtn) {
                    e.preventDefault();
                    openRatioModal(ratioBtn.getAttribute('data-ratio') || '1:1', [ratioBtn.getAttribute('data-sku') || '']);
                    return;
                }
                const saveHeroBtn = e.target.closest('.js-save-hero2');
                if (saveHeroBtn) {
                    e.preventDefault();
                    const heroSku = saveHeroBtn.getAttribute('data-sku') || '';
                    // A selected row's Save button saves every selected SKU at once.
                    if (riSelected.has(skuKey(heroSku)) && selectedSkus().length > 1) {
                        openSaveHero2Multi();
                    } else {
                        openSaveHero2Modal(heroSku);
                    }
                    return;
                }
                const barcodeBtn = e.target.closest('.ri-barcode-open');
                if (barcodeBtn) {
                    e.preventDefault();
                    openBarcodeModal(barcodeBtn);
                    return;
                }
                const openBtn = e.target.closest('.js-open-raw-modal');
                if (openBtn) {
                    e.preventDefault();
                    openRawImageModal(openBtn.getAttribute('data-sku'), openBtn.getAttribute('data-source') || 'manual');
                    return;
                }
                const ebayHeroBtn = e.target.closest('.js-open-ebay-hero');
                if (ebayHeroBtn) {
                    e.preventDefault();
                    openEbayHeroGallery(ebayHeroBtn.getAttribute('data-sku') || '');
                    return;
                }
                const aiPromptBtn = e.target.closest('.js-open-ai-prompt');
                if (aiPromptBtn) {
                    e.preventDefault();
                    selectSkuForAi(aiPromptBtn.getAttribute('data-sku') || '');
                    openAiPromptModal('raw');
                }
            });
        }

        function setupSearchHandlers() {
            document.getElementById('parentSearch').addEventListener('input', applyFilters);
            document.getElementById('skuSearch').addEventListener('input', applyFilters);
            document.getElementById('filterRawImages').addEventListener('change', function () {
                missingFilterOn = this.value === 'missing';
                imageFilterOn = this.value === 'available';
                syncBadges();
                applyFilters();
            });
            document.getElementById('available-images-badge').addEventListener('click', function () {
                const select = document.getElementById('filterRawImages');
                select.value = select.value === 'available' ? 'all' : 'available';
                missingFilterOn = false;
                imageFilterOn = select.value === 'available';
                syncBadges();
                applyFilters();
            });
            const missingHistoryBadge = document.getElementById('missing-history-badge');
            if (missingHistoryBadge) {
                missingHistoryBadge.addEventListener('click', function () {
                    const select = document.getElementById('filterRawImages');
                    select.value = select.value === 'history_missing' ? 'all' : 'history_missing';
                    missingFilterOn = false;
                    imageFilterOn = false;
                    syncBadges();
                    applyFilters();
                });
            }
            document.getElementById('missing-raw-images-badge').addEventListener('click', function () {
                const select = document.getElementById('filterRawImages');
                select.value = select.value === 'missing' ? 'all' : 'missing';
                missingFilterOn = select.value === 'missing';
                imageFilterOn = false;
                syncBadges();
                applyFilters();
            });
        }

        function setupModalHandlers() {
            const fileInput = document.getElementById('rawImageFileInput');
            fileInput.addEventListener('change', function () {
                if (fileInput.files && fileInput.files.length) {
                    uploadRawFiles(fileInput.files);
                    fileInput.value = '';
                }
            });

            document.getElementById('rawImageGrid').addEventListener('click', function (e) {
                const plus = e.target.closest('.ri-plus-tile');
                if (plus) {
                    fileInput.click();
                    return;
                }
                const del = e.target.closest('.ri-card-del');
                if (del) {
                    deleteRawImage(del.getAttribute('data-id'));
                    return;
                }
                const copyBtn = e.target.closest('.js-copy-image-url');
                if (copyBtn) {
                    e.preventDefault();
                    copyToClipboard(copyBtn.getAttribute('data-url') || '', 'Image URL copied.');
                    return;
                }
                const pushBtn = e.target.closest('.js-push-ebay');
                if (pushBtn) {
                    e.preventDefault();
                    pushHero2ImageToEbay(pushBtn);
                }
            });

            const grid = document.getElementById('rawImageGrid');
            grid.addEventListener('dragover', function (e) {
                e.preventDefault();
                const plus = grid.querySelector('.ri-plus-tile');
                if (plus) plus.classList.add('drag-over');
            });
            grid.addEventListener('dragleave', function () {
                const plus = grid.querySelector('.ri-plus-tile');
                if (plus) plus.classList.remove('drag-over');
            });
            grid.addEventListener('drop', function (e) {
                e.preventDefault();
                const plus = grid.querySelector('.ri-plus-tile');
                if (plus) plus.classList.remove('drag-over');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                    uploadRawFiles(e.dataTransfer.files);
                }
            });
        }

        function resolveModalSource(source) {
            if (source === 'ai' || isRatioManualSource(source)) return source;
            return 'manual';
        }

        function isAiModalSource(source) {
            return source === 'ai';
        }

        function openRawImageModal(sku, source) {
            currentModalSource = resolveModalSource(source);
            const item = tableData.find(function (d) { return d.SKU === sku; });
            const images = item ? rawImageSourceImages(item, currentModalSource) : [];
            document.getElementById('modalSku').value = sku || '';
            document.getElementById('modalSkuLabel').textContent = sku || '';
            document.getElementById('modalSkuText').textContent = sku || '';
            document.getElementById('modalParentText').textContent = (item && item.Parent) ? item.Parent : '—';
            renderHero2EbayPushStatus(item);
            const kindLabel = document.getElementById('modalKindLabel');
            if (kindLabel) {
                kindLabel.textContent = currentModalSource === 'ai'
                    ? rawImagesAiColumnTitle
                    : (isRatioManualSource(currentModalSource) ? rawImagesPageTitle + ' ' + ratioManualLabel(currentModalSource) : rawImagesPageTitle);
            }
            const hint = document.getElementById('rawUploadHint');
            if (hint) {
                hint.textContent = currentModalSource === 'ai'
                    ? 'These images are created by the AI button on selected rows.'
                    : (rawImagesIsHero2
                        ? 'eBay 2/3 variation listings update this SKU only. Parent and sibling pictures stay as they are.'
                        : 'JPG, PNG, WEBP, or camera RAW files. Max 50 MB each.');
            }
            renderModalGrid(images);
            setUploadMsg('');
            setUploadErr('');
            rawImageModal.show();
        }

        function renderModalGrid(images) {
            const grid = document.getElementById('rawImageGrid');
            const list = Array.isArray(images) ? images : [];
            let html = '';

            list.forEach(function (img) {
                const url = img.url || '';
                const name = img.name || 'image';
                html += '<div class="ri-card">';
                html += '<button type="button" class="ri-card-del" data-id="' + escapeHtml(String(img.id)) + '" title="Remove"><i class="fas fa-times"></i></button>';
                if (img.previewable && url) {
                    const thumb = cachedImageSrc(url, img.thumb_url);
                    html += '<a href="' + escapeHtml(url) + '" target="_blank"><img src="' + escapeHtml(thumb) + '" alt=""></a>';
                } else {
                    html += '<div class="ri-card-file"><i class="fas fa-file-image fa-2x"></i><span class="small">File</span></div>';
                }
                html += '<div class="ri-card-name" title="' + escapeHtml(name) + '">' + escapeHtml(name) + '</div>';
                html += '<div class="ri-card-actions">';
                html += '<a href="' + escapeHtml(url) + '" download="' + escapeHtml(name) + '" title="Download"><i class="fas fa-download"></i> Save</a>';
                html += '<button type="button" class="js-copy-image-url" data-url="' + escapeHtml(url) + '" title="Copy URL"><i class="fas fa-copy"></i> Copy</button>';
                if (rawImagesIsHero2 && url) {
                    const sku = document.getElementById('modalSku').value;
                    const item = findDataItemBySku(sku);
                    const pushes = hero2EbayPushes(item || {});
                    html += '<div class="ri-ebay-push">';
                    hero2EbayAccounts.forEach(function (a) {
                        const pushed = !!(pushes[a.id] && pushes[a.id].pushed_at);
                        const title = pushed
                            ? (a.label + ' already updated ' + (pushes[a.id].pushed_at_label || '') + '. Click to push again for this SKU only.')
                            : ('Push this image to ' + a.label + ' for this SKU only (not the parent).');
                        html += '<button type="button" class="js-push-ebay' + (pushed ? ' is-pushed' : '') + '" data-account="' + a.id + '" data-url="' + escapeHtml(url) + '" title="' + escapeHtml(title) + '">' + a.label + '</button>';
                    });
                    html += '</div>';
                }
                html += '</div></div>';
            });

            if (!isAiModalSource(currentModalSource)) {
                const plusClass = list.length ? 'ri-plus-tile ri-plus-tile-sm' : 'ri-plus-tile';
                const plusLabel = list.length ? 'Add more' : 'Add ' + (isRatioManualSource(currentModalSource) ? ratioManualLabel(currentModalSource) : rawImagesManualColumnTitle);
                html += '<div class="' + plusClass + '" title="' + plusLabel + '">'
                    + '<span class="ri-plus-icon">+</span>'
                    + '<span class="small fw-semibold">' + plusLabel + '</span>'
                    + '</div>';
            }

            grid.innerHTML = html;
        }

        function uploadRawFiles(fileList) {
            if (isAiModalSource(currentModalSource)) {
                setUploadErr('AI images are created with the AI button.');
                return;
            }
            const sku = document.getElementById('modalSku').value;
            if (!sku) {
                setUploadErr('SKU is missing.');
                return;
            }

            const form = new FormData();
            form.append('sku', sku);
            if (isRatioManualSource(currentModalSource)) form.append('ratio_manual', currentModalSource);
            Array.from(fileList).forEach(function (file) {
                form.append('files[]', file);
            });

            setUploadMsg('Uploading…');
            setUploadErr('');

            fetch(rawImagesUploadUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: form
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (!result.data.success) {
                    setUploadMsg('');
                    setUploadErr(result.data.message || 'Upload failed.');
                    return;
                }
                setUploadErr('');
                setUploadMsg(result.data.message || 'Uploaded.');
                applyImagesToSku(sku, result.data.images || [], isRatioManualSource(currentModalSource) ? currentModalSource : 'manual');
            })
            .catch(function (err) {
                setUploadMsg('');
                setUploadErr('Upload failed: ' + err.message);
            });
        }

        function deleteRawImage(id) {
            if (!id || !confirm('Remove this raw image?')) return;

            const sku = document.getElementById('modalSku').value;
            fetch(rawImagesDestroyBaseUrl + '/' + encodeURIComponent(id) + (isRatioManualSource(currentModalSource) ? '?ratio_manual=' + encodeURIComponent(currentModalSource) : ''), {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (!data.success) {
                    setUploadErr(data.message || 'Failed to remove image.');
                    return;
                }
                setUploadErr('');
                setUploadMsg(data.message || 'Removed.');
                applyImagesToSku(sku, data.images || [], data.source || currentModalSource);
            })
            .catch(function (err) {
                setUploadErr('Delete failed: ' + err.message);
            });
        }

        // ── Save Hero Image 2 / Hero Image 2 AI to Image Master (Image 2 = Hero 2 column) ──
        let saveHero2State = { sku: '', source: null, options: {} };
        // Multi mode: one Save for every selected SKU. { skus: [...], source: 'ai' | 'manual' }
        let saveHero2Multi = null;
        let saveHero2Busy = false;

        function saveHero2Pick(sku, pref) {
            const row = findDataItemBySku(sku);
            if (!row) return null;
            const ai = rawImageSourceImages(row, 'ai')[0] || null;
            const manual = rawImageSourceImages(row, 'manual')[0] || null;
            const order = pref === 'manual' ? [['manual', manual], ['ai', ai]] : [['ai', ai], ['manual', manual]];
            for (let i = 0; i < order.length; i++) {
                if (order[i][1]) return { sku: row.SKU || sku, source: order[i][0], img: order[i][1] };
            }
            return null;
        }

        function openSaveHero2Multi() {
            const skus = selectedSkus();
            if (!skus.length) {
                alert('Select at least one SKU first (tick the checkboxes), then click Save.');
                return;
            }
            const aiCount = skus.filter(function (s) { const r = findDataItemBySku(s); return r && rawImageSourceImages(r, 'ai')[0]; }).length;
            const manualCount = skus.filter(function (s) { const r = findDataItemBySku(s); return r && rawImageSourceImages(r, 'manual')[0]; }).length;
            saveHero2Multi = { skus: skus, source: aiCount >= manualCount ? 'ai' : 'manual', aiCount: aiCount, manualCount: manualCount };
            document.getElementById('riSaveHero2Sku').textContent = skus.length + ' selected SKUs';
            document.getElementById('riSaveHero2Msg').textContent = '';
            renderSaveHero2MultiOptions();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('riSaveHero2Modal')).show();
        }

        function renderSaveHero2MultiOptions() {
            const m = saveHero2Multi;
            if (!m) return;
            const defs = [['ai', rawImagesAiColumnTitle, m.aiCount], ['manual', rawImagesManualColumnTitle, m.manualCount]];
            document.getElementById('riSaveHero2Options').innerHTML = defs.map(function (d) {
                const cls = 'ri-save-opt' + (d[2] ? '' : ' disabled') + (m.source === d[0] ? ' selected' : '');
                return '<label class="' + cls + '" data-source="' + d[0] + '">'
                    + '<input type="radio" name="riSaveHero2Src" class="form-check-input me-1" value="' + d[0] + '"'
                    + (d[2] ? '' : ' disabled') + (m.source === d[0] ? ' checked' : '') + '>'
                    + '<div class="py-3"><strong>' + escapeHtml(d[1]) + '</strong><div class="small text-muted mt-1">'
                    + d[2] + ' of ' + m.skus.length + ' SKUs have it</div></div></label>';
            }).join('');
            const other = m.source === 'ai' ? rawImagesManualColumnTitle : rawImagesAiColumnTitle;
            document.getElementById('riSaveHero2Options').insertAdjacentHTML('beforeend',
                '<div class="small text-muted align-self-center" style="max-width:220px;">SKUs without this image use <strong>' + escapeHtml(other) + '</strong> instead; SKUs with neither are skipped.</div>');
        }

        function runSaveHero2Multi(btn) {
            const m = saveHero2Multi;
            const msg = document.getElementById('riSaveHero2Msg');
            const items = [];
            const skipped = [];
            m.skus.forEach(function (sku) {
                const pick = saveHero2Pick(sku, m.source);
                if (pick) items.push(pick); else skipped.push(sku);
            });
            if (!items.length) {
                msg.className = 'small mt-3 text-danger';
                msg.textContent = 'None of the selected SKUs has a Hero Image 2 / AI image to save.';
                return;
            }
            const label = btn.innerHTML;
            btn.disabled = true;
            saveHero2Busy = true;
            const failed = [];
            let done = 0;
            let saved = 0;

            function step() {
                if (done >= items.length) return Promise.resolve();
                const it = items[done];
                msg.className = 'small mt-3 text-muted';
                msg.textContent = 'Saving ' + (done + 1) + ' of ' + items.length + ' — ' + it.sku + '…';
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving ' + (done + 1) + '/' + items.length;
                return fetch(rawImagesSaveImageMasterUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ sku: it.sku, source: it.source, image_id: it.img.id })
                })
                .then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, data: data }; }); })
                .then(function (result) {
                    if (result.ok && result.data.success) {
                        saved++;
                    } else {
                        const errs = result.data && result.data.errors ? Object.values(result.data.errors).flat().join(' ') : '';
                        failed.push(it.sku + ': ' + ((result.data && result.data.message) || errs || 'Save failed'));
                    }
                })
                .catch(function (err) { failed.push(it.sku + ': ' + err.message); })
                .then(function () { done++; return step(); });
            }

            step().then(function () {
                btn.disabled = false;
                btn.innerHTML = label;
                saveHero2Busy = false;
                let text = 'Saved ' + saved + ' of ' + items.length + ' to Image Master.';
                if (skipped.length) text += ' Skipped (no image): ' + skipped.length + '.';
                if (!failed.length) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('riSaveHero2Modal')).hide();
                    flashAction(text + (skipped.length ? ' ' + skipped.slice(0, 5).join(', ') + (skipped.length > 5 ? '…' : '') : ''));
                    return;
                }
                msg.className = 'small mt-3 text-danger';
                msg.innerHTML = escapeHtml(text) + '<br>Failed (' + failed.length + '):<br>' + failed.map(escapeHtml).join('<br>');
            });
        }

        function openSaveHero2Modal(sku) {
            const row = findDataItemBySku(sku);
            if (!row) return;
            const opts = {
                ai: rawImageSourceImages(row, 'ai')[0] || null,
                manual: rawImageSourceImages(row, 'manual')[0] || null
            };
            saveHero2Multi = null;
            saveHero2State = { sku: row.SKU || sku, source: opts.ai ? 'ai' : (opts.manual ? 'manual' : null), options: opts };
            document.getElementById('riSaveHero2Sku').textContent = saveHero2State.sku;
            document.getElementById('riSaveHero2Msg').textContent = '';
            renderSaveHero2Options();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('riSaveHero2Modal')).show();
        }

        function renderSaveHero2Options() {
            const defs = [['ai', rawImagesAiColumnTitle], ['manual', rawImagesManualColumnTitle]];
            document.getElementById('riSaveHero2Options').innerHTML = defs.map(function (d) {
                const img = saveHero2State.options[d[0]];
                const cls = 'ri-save-opt' + (img ? '' : ' disabled') + (saveHero2State.source === d[0] ? ' selected' : '');
                const media = img
                    ? '<img src="' + escapeHtml(cachedImageSrc(img.url, img.thumb_url)) + '" alt="">'
                    : '<div class="text-muted small py-4">No image</div>';
                return '<label class="' + cls + '" data-source="' + d[0] + '">'
                    + '<input type="radio" name="riSaveHero2Src" class="form-check-input me-1" value="' + d[0] + '"'
                    + (img ? '' : ' disabled') + (saveHero2State.source === d[0] ? ' checked' : '') + '>'
                    + media + '<div class="ri-save-opt-title">' + escapeHtml(d[1]) + '</div></label>';
            }).join('');
        }

        document.getElementById('riSaveSelectedBtn')?.addEventListener('click', openSaveHero2Multi);

        document.getElementById('riSaveHero2Options')?.addEventListener('change', function (e) {
            if (e.target.name !== 'riSaveHero2Src') return;
            if (saveHero2Multi) {
                saveHero2Multi.source = e.target.value;
                renderSaveHero2MultiOptions();
                return;
            }
            saveHero2State.source = e.target.value;
            renderSaveHero2Options();
        });

        document.getElementById('riSaveHero2ConfirmBtn')?.addEventListener('click', function () {
            const btn = this;
            const msg = document.getElementById('riSaveHero2Msg');
            if (saveHero2Multi) {
                if (!saveHero2Busy) runSaveHero2Multi(btn);
                return;
            }
            const img = saveHero2State.options[saveHero2State.source];
            if (!saveHero2State.source || !img) {
                msg.className = 'small mt-3 text-danger';
                msg.textContent = 'Select an image to save.';
                return;
            }
            const label = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
            msg.className = 'small mt-3 text-muted';
            msg.textContent = 'Saving to Image Master…';
            fetch(rawImagesSaveImageMasterUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ sku: saveHero2State.sku, source: saveHero2State.source, image_id: img.id })
            })
            .then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (result.ok && result.data.success) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('riSaveHero2Modal')).hide();
                    flashAction(result.data.message || 'Saved to Image Master.');
                } else {
                    const errs = result.data && result.data.errors ? Object.values(result.data.errors).flat().join(' ') : '';
                    msg.className = 'small mt-3 text-danger';
                    msg.textContent = (result.data && result.data.message) || errs || 'Save failed.';
                }
            })
            .catch(function (err) {
                msg.className = 'small mt-3 text-danger';
                msg.textContent = 'Save failed: ' + err.message;
            })
            .finally(function () {
                btn.disabled = false;
                btn.innerHTML = label;
            });
        });

        // ── Hero Image Without Watermark: 1:1 and 3:4 AI columns ──
        let riRatioState = { ratio: '1:1', skus: null };
        let riRatioSaveTimer = null;
        let riRatioBusy = false;
        const riRatioPrompts = Object.assign({ '1:1': '', '3:4': '' }, rawImagesRatioPrompts || {});

        function ratioField(ratio) { return ratio === '3:4' ? 'ratio34' : 'ratio11'; }

        function ratioCellHtml(row, ratio) {
            const sku = row.SKU || '';
            const f = ratioField(ratio);
            const saved = (Array.isArray(row[f + '_images']) ? row[f + '_images'] : [])[0] || null;
            const draft = row[f + '_draft'] || null;
            const box = 'display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;min-width:68px;min-height:68px;padding:3px;border-radius:8px;';
            const attrs = ' data-sku="' + escapeHtml(sku) + '" data-ratio="' + ratio + '"';
            if (row[f + '_generating']) {
                return '<span style="' + box + 'border:1.5px dashed #94a3b8;" title="Generating ' + ratio + ' image…"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i></span>';
            }
            const shown = draft || saved;
            if (!shown) {
                return '<span style="' + box + 'border:1.5px dashed #cbd5e1;">'
                    + '<button type="button" class="btn btn-sm ri-ai-btn ri-cell-ai js-ratio-ai"' + attrs + ' title="Make the ' + ratio + ' image with AI"><i class="fas fa-wand-magic-sparkles me-1"></i> AI</button></span>';
            }
            const thumb = thumbHtml(cachedImageSrc(shown.url, shown.thumb_url), ratio, shown.url);
            const regen = '<button type="button" class="btn btn-link p-0 js-ratio-ai" style="font-size:11px;line-height:1;"' + attrs + ' title="Make this ' + ratio + ' image again"><i class="fas fa-rotate-right"></i></button>';
            if (draft) {
                return '<span style="' + box + 'border:1.5px solid #f59e0b;background:#fffbeb;">' + thumb
                    + '<span style="display:flex;align-items:center;gap:6px;">'
                    + '<button type="button" class="btn btn-success ri-save-hero-btn js-ratio-save"' + attrs + ' title="Save this ' + ratio + ' image"><i class="fas fa-save"></i></button>' + regen + '</span>'
                    + '<span style="font-size:10px;color:#b45309;font-weight:600;">Unsaved</span></span>';
            }
            return '<span style="' + box + 'border:1.5px solid #22c55e;background:#f0fdf4;">' + thumb
                + '<span style="display:flex;align-items:center;gap:6px;">' + regen + '</span>'
                + '<span style="font-size:10px;color:#15803d;font-weight:600;"><i class="fas fa-check"></i> Saved</span></span>';
        }

        function saveRatioImages(ratio, skus) {
            const f = ratioField(ratio);
            let list = (skus || []).filter(Boolean);
            if (!list.length) list = selectedSkus();
            if (!list.length) {
                alert('Select one or more SKUs first (tick the checkboxes), then click Save.');
                return Promise.resolve();
            }
            // Only SKUs that have a new (unsaved) image.
            const withDraft = list.filter(function (sku) { const it = findDataItemBySku(sku); return it && it[f + '_draft']; });
            if (!withDraft.length) {
                alert('Nothing to save: none of the ' + list.length + ' SKU(s) has a new ' + ratio + ' image. Generate it with AI first.');
                return Promise.resolve();
            }
            return fetch(rawImagesRatioSaveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ ratio: ratio, skus: withDraft })
            })
            .then(function (res) { return res.json().catch(function () { return {}; }).then(function (d) { return { ok: res.ok, d: d }; }); })
            .then(function (r) {
                if (!r.ok || !r.d.success) {
                    alert((r.d && r.d.message) || 'Save failed.');
                    return;
                }
                Object.keys(r.d.saved || {}).forEach(function (sku) {
                    const patch = {};
                    patch[f + '_images'] = r.d.saved[sku];
                    patch[f + '_draft'] = null;
                    patchRowsBySku(sku, patch);
                });
                flashAction(r.d.message || 'Saved.');
            })
            .catch(function (err) { alert('Save failed: ' + err.message); });
        }

        function downloadRatioImages(ratio) {
            const skus = selectedSkus();
            if (!skus.length) {
                alert('Select at least one SKU.');
                return;
            }
            fetch(rawImagesRatioDownloadUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ ratio: ratio, skus: skus })
            })
            .then(function (res) {
                const type = res.headers.get('Content-Type') || '';
                if (type.indexOf('application/json') !== -1) {
                    return res.json().then(function (d) { throw new Error(d.message || 'Download failed.'); });
                }
                if (!res.ok) throw new Error('Download failed.');
                return res.blob();
            })
            .then(function (blob) {
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'hero-without-watermark-' + ratio.replace(':', 'x') + '.zip';
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
            })
            .catch(function (err) { alert(err.message || 'Download failed.'); });
        }

        function openRatioModal(ratio, skus) {
            const modalEl = document.getElementById('riRatioModal');
            if (!modalEl) return;
            let list = (skus || []).filter(Boolean);
            if (!list.length) list = selectedSkus();
            if (!list.length) {
                alert('Select one or more SKUs first (tick the checkboxes), then click AI ' + ratio + '.');
                return;
            }
            riRatioState = { ratio: ratio, skus: list };
            document.getElementById('riRatioTitle').textContent = ratio + ' image AI';
            document.getElementById('riRatioPrompt').value = riRatioPrompts[ratio] || '';
            document.getElementById('riRatioHint').textContent = 'This will run on ' + list.length + ' SKU' + (list.length === 1 ? '' : 's') + (list.length === 1 ? ': ' + list[0] : '') + '.';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        function runRatioAi() {
            if (riRatioBusy) return;
            const ratio = riRatioState.ratio;
            const f = ratioField(ratio);
            const prompt = (document.getElementById('riRatioPrompt').value || '').trim();
            if (prompt.length < 2) {
                document.getElementById('riRatioHint').textContent = 'Enter a prompt first.';
                return;
            }
            const skus = (riRatioState.skus || []).slice();
            if (skus.length > 20 && !confirm('Make ' + ratio + ' images for ' + skus.length + ' SKUs? This runs one after another and can take a while.')) return;

            riRatioPrompts[ratio] = prompt;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('riRatioModal')).hide();
            riRatioBusy = true;
            const buttons = [document.getElementById('riRatio11Btn'), document.getElementById('riRatio34Btn')].filter(Boolean);
            buttons.forEach(function (b) { b.disabled = true; });
            skus.forEach(function (sku) { const p = {}; p[f + '_generating'] = true; patchRowsBySku(sku, p); });

            const errors = [];
            let done = 0;
            function next() {
                if (done >= skus.length) return Promise.resolve();
                const sku = skus[done];
                const item = findDataItemBySku(sku) || {};
                return fetch(rawImagesRatioAiUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ sku: sku, ratio: ratio, prompt: prompt, hero_image: item.hero_image || item.image_path || '' })
                })
                .then(function (res) { return res.json().catch(function () { return {}; }).then(function (d) { return { ok: res.ok, d: d }; }); })
                .then(function (r) {
                    const patch = {};
                    patch[f + '_generating'] = false;
                    if (r.ok && r.d.success) {
                        patch[f + '_draft'] = r.d.draft || null;
                    } else {
                        const errs = r.d && r.d.errors ? Object.values(r.d.errors).flat().join(' ') : '';
                        errors.push((r.d && r.d.message) || errs || (sku + ': failed'));
                    }
                    patchRowsBySku(sku, patch);
                })
                .catch(function (err) {
                    const patch = {}; patch[f + '_generating'] = false; patchRowsBySku(sku, patch);
                    errors.push(sku + ': ' + err.message);
                })
                .then(function () { done++; return next(); });
            }
            next().then(function () {
                riRatioBusy = false;
                buttons.forEach(function (b) { b.disabled = false; });
                if (errors.length) {
                    alert('Made ' + (skus.length - errors.length) + ' of ' + skus.length + ' ' + ratio + ' images.\n' + errors.slice(0, 10).join('\n'));
                } else {
                    flashAction('Made ' + skus.length + ' ' + ratio + ' image' + (skus.length === 1 ? '' : 's') + ' — click Save to keep ' + (skus.length === 1 ? 'it' : 'them') + '.');
                }
            });
        }

        document.getElementById('riRatio11Btn')?.addEventListener('click', function () { openRatioModal('1:1', null); });
        document.getElementById('riRatio34Btn')?.addEventListener('click', function () { openRatioModal('3:4', null); });
        document.getElementById('riRatioRunBtn')?.addEventListener('click', runRatioAi);
        document.querySelectorAll('.js-ratio-save-bulk').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                const r = el.getAttribute('data-ratio');
                if (r === 'both') {
                    saveRatioImages('1:1', null).then(function () { return saveRatioImages('3:4', null); });
                } else {
                    saveRatioImages(r, null);
                }
            });
        });
        document.querySelectorAll('.js-ratio-download').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                downloadRatioImages(el.getAttribute('data-ratio'));
            });
        });
        document.getElementById('riRatioPrompt')?.addEventListener('input', function () {
            const ratio = riRatioState.ratio;
            const value = this.value;
            riRatioPrompts[ratio] = value;
            clearTimeout(riRatioSaveTimer);
            riRatioSaveTimer = setTimeout(function () {
                if (value.trim().length < 2 || !rawImagesRatioPromptSaveUrl) return;
                fetch(rawImagesRatioPromptSaveUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ ratio: ratio, prompt: value })
                }).catch(function () {});
            }, 600);
        });

        function skuKey(sku) {
            return String(sku || '').replace(/\u00a0/g, ' ').trim().toUpperCase();
        }

        function findDataItemBySku(sku) {
            const key = skuKey(sku);
            return tableData.find(function (d) { return skuKey(d.SKU) === key; }) || null;
        }

        function patchRowsBySku(sku, patch) {
            const item = findDataItemBySku(sku);
            if (item) Object.assign(item, patch);
            if (!table || !patch) return;
            const key = skuKey(sku);
            const rows = typeof table.getRows === 'function' ? table.getRows() : [];
            rows.forEach(function (row) {
                if (skuKey(row.getData().SKU) !== key) return;
                row.update(patch);
                if (typeof row.reformat === 'function') {
                    row.reformat();
                }
            });
        }

        function applyImagesToSku(sku, images, source) {
            const resolved = source || currentModalSource;
            const list = Array.isArray(images) ? images : [];
            const patches = {
                ai: {
                    raw_ai_images: list,
                    raw_ai_image_count: list.length,
                    has_raw_ai_image: list.length > 0,
                    raw_ai_image_url: list.length ? list[0].url : null,
                    ai_generating: false
                },
                manual: {
                    raw_images: list,
                    raw_image_count: list.length,
                    has_raw_image: list.length > 0,
                    raw_image_url: list.length ? list[0].url : null
                },
                m11: { ratio11_manual_images: list },
                m34: { ratio34_manual_images: list }
            };
            const patch = patches[resolved] || patches.manual;
            if (resolved === 'ai') {
                riAiLoadingSkus.delete(sku);
                const item = findDataItemBySku(sku);
                if (item && item.SKU) riAiLoadingSkus.delete(item.SKU);
            }
            patchRowsBySku(sku, patch);
            list.forEach(function (img) {
                if (img && (img.thumb_url || img.url)) {
                    warmImage(cachedImageSrc(img.url, img.thumb_url));
                }
            });
            if ((source || currentModalSource) === currentModalSource) {
                renderModalGrid(list);
            }
            updateCounts();
        }

        function applyFilters() {
            if (!table) return;

            const parentFilter = document.getElementById('parentSearch').value.toLowerCase();
            const skuFilter = document.getElementById('skuSearch').value.toLowerCase();
            const filterMode = document.getElementById('filterRawImages').value;
            const filters = [
                function (data) { return !isParentRow(data); }
            ];

            if (parentFilter) {
                filters.push({ field: 'Parent', type: 'like', value: parentFilter });
            }
            if (skuFilter) {
                filters.push({ field: 'SKU', type: 'like', value: skuFilter });
            }
            if (filterMode === 'available') {
                filters.push(function (data) {
                    if (data.SKU && String(data.SKU).toUpperCase().includes('PARENT')) return false;
                    return hasAvailableImage(data);
                });
            }
            if (filterMode === 'missing') {
                filters.push(function (data) {
                    if (data.SKU && String(data.SKU).toUpperCase().includes('PARENT')) return false;
                    if (!hasPositiveInv(data.shopify_inv)) return false;
                    return !hasAvailableImage(data);
                });
            }
            if (filterMode === 'history_missing') {
                filters.push(function (data) {
                    if (data.SKU && String(data.SKU).toUpperCase().includes('PARENT')) return false;
                    return hero2HistoryIsBlank(data);
                });
            }

            table.clearFilter();
            if (filters.length) table.setFilter(filters);
        }

        function hasAvailableImage(item) {
            return !!(item && (item.has_raw_image || item.has_raw_ai_image));
        }

        function updateCounts() {
            const parentSet = new Set();
            let skuCount = 0;
            let missing = 0;
            let available = 0;
            let historyMissing = 0;

            tableData.forEach(function (item) {
                if (item.Parent) parentSet.add(item.Parent);
                if (item.SKU && !String(item.SKU).toUpperCase().includes('PARENT')) {
                    skuCount++;
                    if (rawImagesIsHero2 && hero2HistoryIsBlank(item)) historyMissing++;
                    if (hasAvailableImage(item)) available++;
                    if (hasPositiveInv(item.shopify_inv) && !hasAvailableImage(item)) missing++;
                }
            });

            document.getElementById('parentSearch').placeholder = 'Search Parent... (' + parentSet.size + ')';
            document.getElementById('skuSearch').placeholder = 'Search SKU... (' + skuCount + ')';
            document.getElementById('skuCountBadge').textContent = skuCount;
            document.getElementById('availableImagesCount').textContent = available;
            document.getElementById('missingRawImagesCount').textContent = missing;
            const historyCountEl = document.getElementById('missingHistoryCount');
            if (historyCountEl) historyCountEl.textContent = historyMissing;
            syncBadges();
        }

        function syncMissingBadge() {
            syncBadges();
        }

        function syncBadges() {
            const missingEl = document.getElementById('missing-raw-images-badge');
            const imageEl = document.getElementById('available-images-badge');
            if (missingEl) missingEl.classList.toggle('active-filter', missingFilterOn);
            if (imageEl) imageEl.classList.toggle('active-filter', imageFilterOn);
            const historyEl = document.getElementById('missing-history-badge');
            if (historyEl) historyEl.classList.toggle('active-filter', document.getElementById('filterRawImages').value === 'history_missing');
        }

        function hideLoader() {
            const loader = document.getElementById('rainbow-loader');
            if (loader) loader.style.display = 'none';
        }

        function showAiProcessLoader(skus, progress) {
            const el = document.getElementById('riAiProcessLoader');
            const titleEl = document.getElementById('riAiProcessLoaderTitle');
            const textEl = document.getElementById('riAiProcessLoaderText');
            const n = (skus || []).length;
            const current = progress && progress.current ? progress.current : 0;
            const sku = progress && progress.sku ? progress.sku : '';
            if (titleEl) titleEl.textContent = 'Generating ' + rawImagesAiColumnTitle + '…';
            if (textEl) {
                if (n > 1 && current) {
                    textEl.textContent = 'SKU ' + current + ' of ' + n + (sku ? ' — ' + sku : '') + '. Please wait — this can take a minute each.';
                } else if (n) {
                    textEl.textContent = 'Working on ' + n + ' SKU' + (n === 1 ? '' : 's') + '. Please wait — this can take a minute.';
                } else {
                    textEl.textContent = 'Please wait. This can take a minute.';
                }
            }
            if (el) el.style.display = 'flex';
        }

        function hideAiProcessLoader() {
            const el = document.getElementById('riAiProcessLoader');
            if (el) el.style.display = 'none';
        }

        function setupBulkHandlers() {
            document.getElementById('bulkFromSheetBtn').addEventListener('click', function (e) {
                e.preventDefault();
                document.getElementById('bulkSheetResult').innerHTML = '';
                bulkSheetModal.show();
            });
            document.getElementById('bulkFromDropboxBtn').addEventListener('click', function (e) {
                e.preventDefault();
                document.getElementById('bulkDropboxResult').innerHTML = '';
                bulkDropboxModal.show();
            });
            document.getElementById('bulkSheetSubmitBtn').addEventListener('click', function () {
                submitBulkImport('sheet', {
                    file: document.getElementById('bulkSheetFile').files[0] || null,
                    sheetUrl: document.getElementById('bulkSheetUrl').value.trim(),
                    resultEl: document.getElementById('bulkSheetResult'),
                    button: this
                });
            });
            document.getElementById('bulkDropboxSubmitBtn').addEventListener('click', function () {
                submitBulkImport('dropbox', {
                    file: document.getElementById('bulkDropboxFile').files[0] || null,
                    urls: document.getElementById('bulkDropboxUrls').value.trim(),
                    resultEl: document.getElementById('bulkDropboxResult'),
                    button: this
                });
            });
            document.getElementById('downloadSelectedBtn').addEventListener('click', downloadSelectedImages);
            document.getElementById('copySelectedSkusBtn').addEventListener('click', function (e) {
                e.preventDefault();
                copySelectedSkus();
            });
            document.getElementById('copySelectedUrlsBtn').addEventListener('click', function (e) {
                e.preventDefault();
                copySelectedUrls();
            });
            document.querySelectorAll('.js-bulk-push-ebay').forEach(function (el) {
                el.addEventListener('click', function (e) {
                    e.preventDefault();
                    bulkPushHero2ToEbay(el.getAttribute('data-account') || '');
                });
            });
        }

        function selectedSkuCountHint(elId) {
            const el = document.getElementById(elId);
            if (!el) return;
            const n = selectedSkus().length;
            el.className = n ? 'small text-muted' : 'small text-danger';
            el.textContent = n
                ? 'This will run on ' + n + ' selected SKU' + (n === 1 ? '' : 's') + '.'
                : 'Select one or more rows in the table first.';
        }

        function openCooStampModal() {
            if (!riCooStampModal) return;
            const resultEl = document.getElementById('riCooStampResult');
            if (resultEl) resultEl.innerHTML = '';
            selectedSkuCountHint('riCooStampHint');
            riCooStampModal.show();
        }

        function openChannelPushModal() {
            if (!riChannelPushModal) return;
            const resultEl = document.getElementById('riChannelPushResult');
            if (resultEl) resultEl.innerHTML = '';
            selectedSkuCountHint('riChannelPushHint');
            riChannelPushModal.show();
        }

        function setupBatchCooHandlers() {
            if (!rawImagesIsBatchCoo) return;
            const stampBtn = document.getElementById('riCooStampBtn');
            const pushBtn = document.getElementById('riChannelPushBtn');
            if (stampBtn) stampBtn.addEventListener('click', openCooStampModal);
            if (pushBtn) pushBtn.addEventListener('click', openChannelPushModal);

            const selectAll = document.getElementById('riChannelSelectAll');
            const selectNone = document.getElementById('riChannelSelectNone');
            if (selectAll) {
                selectAll.addEventListener('click', function () {
                    document.querySelectorAll('.ri-channel-cb').forEach(function (cb) { cb.checked = true; });
                });
            }
            if (selectNone) {
                selectNone.addEventListener('click', function () {
                    document.querySelectorAll('.ri-channel-cb').forEach(function (cb) { cb.checked = false; });
                });
            }

            const stampSubmit = document.getElementById('riCooStampSubmitBtn');
            if (stampSubmit) {
                stampSubmit.addEventListener('click', submitCooStamp);
            }
            const pushSubmit = document.getElementById('riChannelPushSubmitBtn');
            if (pushSubmit) {
                pushSubmit.addEventListener('click', submitChannelPush);
            }
        }

        function submitCooStamp() {
            const skus = selectedSkus();
            const resultEl = document.getElementById('riCooStampResult');
            const button = document.getElementById('riCooStampSubmitBtn');
            selectedSkuCountHint('riCooStampHint');
            if (!skus.length) {
                if (resultEl) resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Select one or more SKUs.</div>';
                return;
            }
            button.disabled = true;
            if (resultEl) resultEl.innerHTML = '<div class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Stamping Made in / COO…</div>';
            fetch(rawImagesStampCooUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    skus: skus,
                    country: (document.getElementById('riCooCountry') || {}).value || 'china',
                    custom_label: (document.getElementById('riCooCustom') || {}).value || '',
                    batch_text: (document.getElementById('riCooBatch') || {}).value || '',
                    use_product_origin: !!(document.getElementById('riCooUseOrigin') || {}).checked
                })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                const data = result.data || {};
                if (data.by_sku) {
                    Object.keys(data.by_sku).forEach(function (sku) {
                        applyImagesToSku(sku, data.by_sku[sku] || [], 'manual');
                    });
                }
                const cls = result.ok ? 'success' : 'danger';
                let html = '<div class="alert alert-' + cls + ' py-2 mb-0">' + escapeHtml(data.message || 'Done.') + '</div>';
                if (data.errors && data.errors.length) {
                    html += '<ul class="small mt-2 mb-0">' + data.errors.map(function (err) {
                        return '<li>' + escapeHtml(err) + '</li>';
                    }).join('') + '</ul>';
                }
                if (resultEl) resultEl.innerHTML = html;
            })
            .catch(function (err) {
                if (resultEl) resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + escapeHtml(err.message || 'Stamp failed.') + '</div>';
            })
            .finally(function () { button.disabled = false; });
        }

        function submitChannelPush() {
            const skus = selectedSkus();
            const resultEl = document.getElementById('riChannelPushResult');
            const button = document.getElementById('riChannelPushSubmitBtn');
            const marketplaces = Array.from(document.querySelectorAll('.ri-channel-cb:checked')).map(function (cb) { return cb.value; });
            selectedSkuCountHint('riChannelPushHint');
            if (!skus.length) {
                if (resultEl) resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Select one or more SKUs.</div>';
                return;
            }
            if (!marketplaces.length) {
                if (resultEl) resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Select at least one channel.</div>';
                return;
            }
            const mode = (document.getElementById('riChannelMode') || {}).value || 'append';
            const dryRun = !!(document.getElementById('riChannelDryRun') || {}).checked;
            if (!dryRun && mode === 'replace' && !confirm('Replace the current channel gallery with Batch +COO images only?')) {
                return;
            }
            button.disabled = true;
            if (resultEl) resultEl.innerHTML = '<div class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>' + (dryRun ? 'Dry-running channel APIs…' : 'Uploading to channels…') + '</div>';
            fetch(rawImagesPushChannelsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    skus: skus,
                    marketplaces: marketplaces,
                    mode: mode,
                    dry_run: dryRun
                })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                const data = result.data || {};
                const cls = result.ok ? 'success' : 'danger';
                let html = '<div class="alert alert-' + cls + ' py-2 mb-0">' + escapeHtml(data.message || 'Done.') + '</div>';
                if (data.errors && data.errors.length) {
                    html += '<ul class="small mt-2 mb-0">' + data.errors.map(function (err) {
                        return '<li>' + escapeHtml(err) + '</li>';
                    }).join('') + '</ul>';
                }
                if (resultEl) resultEl.innerHTML = html;
            })
            .catch(function (err) {
                if (resultEl) resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + escapeHtml(err.message || 'Channel upload failed.') + '</div>';
            })
            .finally(function () { button.disabled = false; });
        }

        function selectedRowsForAi() {
            return selectedSkus().map(function (sku) {
                const item = tableData.find(function (d) { return d.SKU === sku; }) || {};
                return {
                    sku: sku,
                    hero_image: item.hero_image || item.image_path || ''
                };
            });
        }

        function updateAiSelectionHint() {
            const hintEl = document.getElementById('riAiSelectedHint');
            const n = selectedSkus().length;
            if (!hintEl) return;
            if (n === 0) {
                hintEl.className = 'small mt-2 text-danger';
                hintEl.textContent = 'Select one or more rows in the table. Run only works on selected images.';
                return;
            }
            hintEl.className = 'small mt-2 text-muted';
            hintEl.textContent = 'This will run on ' + n + ' selected SKU' + (n === 1 ? '' : 's') + '.';
        }

        function applyAiBySku(bySku, target) {
            if (!bySku || typeof bySku !== 'object') return;
            Object.keys(bySku).forEach(function (sku) {
                applyImagesToSku(sku, bySku[sku] || [], 'ai');
            });
        }

        function selectSkuForAi(sku) {
            if (!sku) return;
            riSelected.add(skuKey(sku));
            document.querySelectorAll('.ri-row-select').forEach(function (cb) {
                if (skuKey(cb.getAttribute('data-sku') || '') === skuKey(sku)) {
                    cb.checked = true;
                }
            });
            updateSelectedCount();
        }

        function openAiPromptModal(target) {
            const promptEl = document.getElementById('riAiPrompt');
            const resultEl = document.getElementById('riAiResult');
            const titleEl = document.getElementById('riAiModalTitle');
            const hintEl = document.getElementById('riAiFormHint');
            riAiTarget = 'raw';
            if (titleEl) titleEl.textContent = rawImagesIsNoWm ? 'Hero Image Without Watermark — AI prompt' : (rawImagesIsHero2 ? 'Hero Image 2 AI prompt' : (rawImagesIsBatchCoo ? 'Batch +COO conversion AI' : 'AI prompt'));
            if (hintEl) {
                hintEl.textContent = rawImagesIsNoWm
                    ? 'Edits are saved automatically. Gemini removes the watermark from the hero image of every selected SKU, one after another. Ctrl / ⌘ + Enter to save and close.'
                    : rawImagesIsHero2
                    ? 'Edits are saved automatically. Gemini generates a Hero Image 2 AI image for every selected SKU, one after another. Ctrl / ⌘ + Enter to save and close.'
                    : (rawImagesIsBatchCoo
                        ? 'Edits are saved automatically. Gemini converts the hero into a Batch +COO AI image (Made in / origin) for every selected SKU. Ctrl / ⌘ + Enter to save and close.'
                        : 'Edits are saved automatically. Gemini generates a raw-shoot image for every selected SKU, one after another. Ctrl / ⌘ + Enter to save and close.');
            }
            promptEl.value = riAiLastSaved;
            if (resultEl) resultEl.innerHTML = '';
            renderAiLogoPreview();
            updateAiSelectionHint();
            riAiModal.show();
            setTimeout(function () { promptEl.focus(); }, 200);
        }

        function applySavedAiLogos(logos) {
            if (!Array.isArray(logos)) return;
            riAiSavedLogos = logos.map(function (item) {
                return {
                    path: String(item.path || ''),
                    url: String(item.url || ''),
                    name: String(item.name || '')
                };
            }).filter(function (item) { return item.path !== ''; });
        }

        function renderAiLogoPreview() {
            const wrap = document.getElementById('riAiLogoPreview');
            if (!wrap) return;
            const savedHtml = (riAiSavedLogos || []).map(function (logo, idx) {
                return '<div class="ri-ai-logo-chip">'
                    + '<img src="' + escapeHtml(logo.url) + '" alt="' + escapeHtml(logo.name || ('Logo ' + (idx + 1))) + '">'
                    + '<button type="button" data-saved="' + idx + '" title="Remove">&times;</button>'
                    + '</div>';
            }).join('');
            const pendingHtml = riAiLogoFiles.map(function (file, idx) {
                const url = URL.createObjectURL(file);
                return '<div class="ri-ai-logo-chip">'
                    + '<img src="' + url + '" alt="Logo ' + (idx + 1) + '">'
                    + '<button type="button" data-pending="' + idx + '" title="Remove">&times;</button>'
                    + '</div>';
            }).join('');
            wrap.innerHTML = savedHtml + pendingHtml;
            wrap.querySelectorAll('button[data-saved]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const i = parseInt(btn.getAttribute('data-saved'), 10);
                    if (!isNaN(i)) riAiSavedLogos.splice(i, 1);
                    renderAiLogoPreview();
                    persistAiLogos();
                });
            });
            wrap.querySelectorAll('button[data-pending]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const i = parseInt(btn.getAttribute('data-pending'), 10);
                    if (!isNaN(i)) riAiLogoFiles.splice(i, 1);
                    renderAiLogoPreview();
                    persistAiLogos();
                });
            });
        }

        function addAiLogoFiles(fileList) {
            const room = 6 - (riAiSavedLogos.length + riAiLogoFiles.length);
            if (room <= 0) return;
            Array.from(fileList || []).slice(0, room).forEach(function (file) {
                if (!file || !file.type || file.type.indexOf('image/') !== 0) return;
                riAiLogoFiles.push(file);
            });
            renderAiLogoPreview();
            persistAiLogos();
        }

        function persistAiLogos() {
            riAiLogoPersistAgain = true;
            riAiLogoPersist = riAiLogoPersist.then(function run() {
                if (!riAiLogoPersistAgain) return;
                riAiLogoPersistAgain = false;
                const promptEl = document.getElementById('riAiPrompt');
                const sentFiles = riAiLogoFiles.slice();
                const form = new FormData();
                form.append('prompt', (promptEl && promptEl.value) ? promptEl.value : riAiLastSaved);
                form.append('keep_logo_paths', JSON.stringify((riAiSavedLogos || []).map(function (logo) { return logo.path; })));
                sentFiles.forEach(function (file) { form.append('logos[]', file); });
                return fetch(rawImagesAiPromptSaveUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: form
                })
                .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
                .then(function (result) {
                    if (!result.ok || !result.data || !result.data.success) return;
                    applySavedAiLogos(result.data.logos);
                    riAiLogoFiles = riAiLogoFiles.filter(function (file) { return sentFiles.indexOf(file) === -1; });
                    renderAiLogoPreview();
                })
                .catch(function () {})
                .then(function () {
                    if (riAiLogoPersistAgain) return run();
                });
            });
            return riAiLogoPersist;
        }

        function setupAiHandlers() {
            const promptEl = document.getElementById('riAiPrompt');
            const resultEl = document.getElementById('riAiResult');
            const submitBtn = document.getElementById('riAiSubmitBtn');

            document.getElementById('riAiBtn').addEventListener('click', function () {
                openAiPromptModal('raw');
            });
            const logoBtn = document.getElementById('riAiLogoBtn');
            const logoInput = document.getElementById('riAiLogoInput');
            if (logoBtn && logoInput) {
                logoBtn.addEventListener('click', function () { logoInput.click(); });
                logoInput.addEventListener('change', function () {
                    addAiLogoFiles(logoInput.files);
                    logoInput.value = '';
                });
            }

            promptEl.addEventListener('input', function () {
                clearTimeout(riAiSaveTimer);
                riAiSaveTimer = setTimeout(function () {
                    saveAiPrompt(promptEl.value, false).catch(function () {});
                }, 500);
            });

            promptEl.addEventListener('keydown', function (e) {
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                    e.preventDefault();
                    saveAndCloseAiPrompt();
                }
            });

            submitBtn.addEventListener('click', function () {
                saveAndCloseAiPrompt();
            });

            function saveAndCloseAiPrompt() {
                const prompt = (promptEl.value || '').trim();
                const selected = selectedRowsForAi();
                updateAiSelectionHint();
                if (prompt.length < 2) {
                    resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Enter a prompt first.</div>';
                    promptEl.focus();
                    return;
                }
                if (!selected.length) {
                    resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Select one or more rows in the table.</div>';
                    return;
                }
                if (selected.length > 20 && !confirm('Generate AI images for ' + selected.length + ' SKUs? This runs one after another and can take a while.')) {
                    return;
                }

                submitBtn.disabled = true;
                resultEl.innerHTML = '<div class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Starting…</div>';
                if (selected.length) {
                    showAiProcessLoader(selected.map(function (row) { return row.sku; }));
                }

                saveAiPrompt(prompt, true)
                    .catch(function () {})
                    .then(function () { return persistAiLogos(); })
                    .then(function () {
                        resultEl.innerHTML = '';
                        riAiModal.hide();
                        if (!selected.length) {
                            hideAiProcessLoader();
                            return;
                        }
                        return runAiOnSelected(selected, prompt);
                    })
                    .catch(function (err) {
                        hideAiProcessLoader();
                        resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">' + escapeHtml(err.message || 'AI request failed.') + '</div>';
                    })
                    .finally(function () {
                        submitBtn.disabled = false;
                    });
            }
        }

        function setAiGenerating(skus, loading, target) {
            const loadingSet = riAiLoadingSkus;
            const field = 'ai_generating';
            (skus || []).forEach(function (sku) {
                if (!sku) return;
                if (loading) {
                    loadingSet.add(sku);
                    const item = findDataItemBySku(sku);
                    if (item && item.SKU) loadingSet.add(item.SKU);
                } else {
                    loadingSet.delete(sku);
                    const item = findDataItemBySku(sku);
                    if (item && item.SKU) loadingSet.delete(item.SKU);
                }
                const patch = {};
                patch[field] = !!loading;
                const dataItem = findDataItemBySku(sku);
                if (dataItem) dataItem[field] = !!loading;
                patchRowsBySku(sku, patch);
            });
            if (loading && table && skus[0] && skus.length === 1) {
                const first = table.searchRows('SKU', '=', skus[0])[0];
                if (first && first.getElement) {
                    first.getElement().scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
            }
        }

        function runAiOnSelected(selected, prompt) {
            const target = 'raw';
            const rows = (selected || []).filter(function (row) { return row && row.sku; });
            const skus = rows.map(function (row) { return row.sku; });
            const aiBtn = document.getElementById('riAiBtn');
            showAiProcessLoader(skus);
            setAiGenerating(skus, true, target);
            if (aiBtn) aiBtn.disabled = true;

            const errors = [];
            let imported = 0;
            let index = 0;

            function postOne(row) {
                const form = new FormData();
                form.append('prompt', prompt);
                form.append('selected', JSON.stringify([row]));
                form.append('keep_logo_paths', JSON.stringify((riAiSavedLogos || []).map(function (logo) { return logo.path; })));
                riAiLogoFiles.forEach(function (file) { form.append('logos[]', file); });
                return fetch(rawImagesAiPromptUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: form
                }).then(function (res) {
                    return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                });
            }

            function next() {
                if (index >= rows.length) {
                    setAiGenerating(skus, false, target);
                    hideAiProcessLoader();
                    if (aiBtn) aiBtn.disabled = false;
                    if (errors.length) {
                        alert('Created images for ' + imported + ' SKU' + (imported === 1 ? '' : 's') + '.'
                            + (errors.length ? '\n' + errors.join('\n') : ''));
                    } else if (imported > 1) {
                        alert('Created images for ' + imported + ' SKUs.');
                    }
                    return Promise.resolve();
                }
                const row = rows[index];
                showAiProcessLoader(skus, { current: index + 1, sku: row.sku });
                return postOne(row)
                    .then(function (result) {
                        const d = result.data || {};
                        if (Array.isArray(d.logos)) {
                            applySavedAiLogos(d.logos);
                            riAiLogoFiles = [];
                            renderAiLogoPreview();
                        }
                        applyAiBySku(d.by_sku, target);
                        setAiGenerating([row.sku], false, target);
                        const errList = Array.isArray(d.errors) ? d.errors : [];
                        if (!result.ok || !d.success) {
                            errors.push.apply(errors, errList.length ? errList : [row.sku + ': ' + (d.message || d.reply || 'AI request failed.')]);
                        } else {
                            imported += d.imported || 1;
                            if (errList.length) errors.push.apply(errors, errList);
                            applyAiAction(d.action || {});
                        }
                    })
                    .catch(function (err) {
                        setAiGenerating([row.sku], false, target);
                        errors.push(row.sku + ': ' + (err.message || 'AI request failed.'));
                    })
                    .then(function () {
                        index += 1;
                        return next();
                    });
            }

            return next().finally(function () {
                setAiGenerating(skus, false, target);
                if (aiBtn) aiBtn.disabled = false;
                hideAiProcessLoader();
            });
        }

        function saveAiPrompt(prompt, force) {
            const next = String(prompt || '');
            if (!force && next === riAiLastSaved) {
                return Promise.resolve();
            }
            riAiLastSaved = next;
            const body = { prompt: next };
            return fetch(rawImagesAiPromptSaveUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            }).then(function (res) {
                if (!res.ok && force) {
                    throw new Error('Could not save the prompt.');
                }
            }).catch(function (err) {
                if (force) {
                    throw err;
                }
            });
        }

        function applyAiAction(action) {
            const type = action && action.type ? String(action.type) : 'none';
            const query = action && action.query ? String(action.query) : '';
            const field = action && action.field ? String(action.field) : 'general';

            if (type === 'filter_missing') {
                document.getElementById('filterRawImages').value = 'missing';
                missingFilterOn = true;
                imageFilterOn = false;
                syncBadges();
                applyFilters();
                return;
            }
            if (type === 'filter_all') {
                document.getElementById('filterRawImages').value = 'all';
                document.getElementById('parentSearch').value = '';
                document.getElementById('skuSearch').value = '';
                missingFilterOn = false;
                imageFilterOn = false;
                syncBadges();
                applyFilters();
                return;
            }
            if (type === 'search' && query) {
                document.getElementById('parentSearch').value = field === 'parent' ? query : '';
                document.getElementById('skuSearch').value = (field === 'sku' || field === 'general') ? query : '';
                applyFilters();
                return;
            }
            if (type === 'open_sheet') {
                document.getElementById('bulkSheetResult').innerHTML = '';
                bulkSheetModal.show();
                return;
            }
            if (type === 'open_dropbox') {
                document.getElementById('bulkDropboxResult').innerHTML = '';
                bulkDropboxModal.show();
                return;
            }
            if (type === 'download_selected') {
                downloadSelectedImages();
                return;
            }
            if (type === 'copy_skus') {
                copySelectedSkus();
                return;
            }
            if (type === 'copy_urls') {
                copySelectedUrls();
                return;
            }
            if (type === 'copy_missing') {
                copyMissingSkus();
                return;
            }
            if (type === 'open_coo_stamp') {
                openCooStampModal();
                return;
            }
            if (type === 'open_channel_push') {
                openChannelPushModal();
            }
        }

        function copyMissingSkus() {
            const skus = tableData.filter(function (item) {
                if (!item.SKU || String(item.SKU).toUpperCase().includes('PARENT')) return false;
                return hasPositiveInv(item.shopify_inv) && !hasAvailableImage(item);
            }).map(function (item) { return item.SKU; });
            if (!skus.length) {
                alert('No missing SKUs with inventory.');
                return;
            }
            copyToClipboard(skus.join('\n'), null, skus.length + ' missing SKU(s) copied.');
        }

        function submitBulkImport(source, opts) {
            const form = new FormData();
            form.append('source', source);
            if (opts.file) form.append('file', opts.file);
            if (opts.sheetUrl) form.append('sheet_url', opts.sheetUrl);
            if (opts.urls) form.append('urls', opts.urls);

            if (!opts.file && !opts.sheetUrl && !opts.urls) {
                opts.resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Add a file, sheet URL, or Dropbox links first.</div>';
                return;
            }

            opts.button.disabled = true;
            opts.resultEl.innerHTML = '<div class="text-muted">Importing images… this can take a minute.</div>';

            fetch(rawImagesBulkImportUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: form
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                const d = result.data || {};
                const errors = Array.isArray(d.errors) ? d.errors : [];
                let html = '<div class="alert ' + (d.success ? 'alert-success' : 'alert-danger') + ' py-2 mb-0">';
                html += escapeHtml(d.message || (d.success ? 'Imported.' : 'Import failed.'));
                if (d.imported != null) html += ' Imported: ' + d.imported + ', skipped: ' + (d.skipped || 0) + '.';
                if (errors.length) {
                    html += '<ul class="mb-0 mt-2 ps-3">';
                    errors.forEach(function (err) { html += '<li>' + escapeHtml(err) + '</li>'; });
                    html += '</ul>';
                }
                html += '</div>';
                opts.resultEl.innerHTML = html;
                if (d.by_sku) {
                    Object.keys(d.by_sku).forEach(function (sku) {
                        applyImagesToSku(sku, d.by_sku[sku] || [], 'manual');
                    });
                }
            })
            .catch(function (err) {
                opts.resultEl.innerHTML = '<div class="alert alert-danger py-2 mb-0">Import failed: ' + escapeHtml(err.message) + '</div>';
            })
            .finally(function () {
                opts.button.disabled = false;
            });
        }

        function allTableSkus() {
            let data = [];
            if (table && typeof table.getData === 'function') {
                try { data = table.getData() || []; } catch (e) { data = []; }
            }
            if (!data.length) data = tableData || [];
            return data.map(function (row) { return row && row.SKU ? row.SKU : ''; }).filter(Boolean);
        }

        function currentPageSkus() {
            const data = (function () {
                if (table && typeof table.getData === 'function') {
                    try { return table.getData() || []; } catch (e) { return []; }
                }
                return tableData || [];
            })();
            if (!table || typeof table.getPage !== 'function' || typeof table.getPageSize !== 'function') {
                return data.map(function (row) { return row && row.SKU ? row.SKU : ''; }).filter(Boolean);
            }
            const page = table.getPage() || 1;
            const size = table.getPageSize() || data.length || 1;
            const start = (page - 1) * size;
            return data.slice(start, start + size).map(function (row) { return row && row.SKU ? row.SKU : ''; }).filter(Boolean);
        }

        function selectedSkus() {
            const fromTable = allTableSkus().filter(function (sku) { return riSelected.has(skuKey(sku)); });
            if (fromTable.length) return fromTable;
            return (tableData || []).map(function (row) { return row && row.SKU ? row.SKU : ''; })
                .filter(function (sku) { return sku && riSelected.has(skuKey(sku)); });
        }

        function updateSelectedCount() {
            const el = document.getElementById('selectedCountBadge');
            if (el) el.textContent = 'Selected: ' + selectedSkus().length;
            const header = document.getElementById('ri-select-all');
            if (header) {
                const skus = currentPageSkus();
                const selectedOnPage = skus.filter(function (sku) { return riSelected.has(skuKey(sku)); }).length;
                header.checked = skus.length > 0 && selectedOnPage === skus.length;
                header.indeterminate = selectedOnPage > 0 && selectedOnPage < skus.length;
            }
            updateAiSelectionHint();
        }

        function downloadSelectedImages() {
            const skus = selectedSkus();
            if (!skus.length) {
                alert('Select at least one SKU.');
                return;
            }

            fetch(rawImagesDownloadUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ skus: skus })
            })
            .then(function (res) {
                const type = res.headers.get('Content-Type') || '';
                if (type.indexOf('application/json') !== -1) {
                    return res.json().then(function (data) {
                        throw new Error(data.message || 'Download failed.');
                    });
                }
                if (!res.ok) throw new Error('Download failed.');
                return res.blob();
            })
            .then(function (blob) {
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = rawImagesZipFileName;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
            })
            .catch(function (err) {
                alert(err.message || 'Download failed.');
            });
        }

        function copySelectedSkus() {
            const skus = selectedSkus();
            if (!skus.length) {
                alert('Select at least one SKU.');
                return;
            }
            copyToClipboard(skus.join('\n'), null, skus.length + ' SKU(s) copied.');
        }

        function copySelectedUrls() {
            const skus = selectedSkus();
            if (!skus.length) {
                alert('Select at least one SKU.');
                return;
            }
            const urls = [];
            skus.forEach(function (sku) {
                const item = tableData.find(function (d) { return d.SKU === sku; });
                const images = item && Array.isArray(item.raw_images) ? item.raw_images : [];
                const aiImages = item && Array.isArray(item.raw_ai_images) ? item.raw_ai_images : [];
                images.concat(aiImages).forEach(function (img) {
                    if (img && img.url) urls.push(img.url);
                });
            });
            if (!urls.length) {
                alert('No raw image URLs on the selected SKUs.');
                return;
            }
            copyToClipboard(urls.join('\n'), null, urls.length + ' URL(s) copied.');
        }

        function hasPositiveInv(value) {
            const inv = parseFloat(value);
            return !isNaN(inv) && inv > 0;
        }

        function flashAction(msg) {
            const el = document.getElementById('selectedCountBadge');
            if (!el) return;
            el.textContent = msg;
            setTimeout(updateSelectedCount, 1800);
        }

        function copyToClipboard(text, modalMsg, toolbarMsg) {
            if (!text) return;
            const done = function () {
                if (modalMsg) setUploadMsg(modalMsg);
                if (toolbarMsg) flashAction(toolbarMsg);
            };
            navigator.clipboard.writeText(text).then(done).catch(function () {
                const ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                ta.remove();
                done();
            });
        }

        function pushHero2ImageToEbay(btn) {
            const sku = document.getElementById('modalSku').value;
            const url = btn.getAttribute('data-url') || '';
            const account = btn.getAttribute('data-account') || '';
            const labels = { ebay: 'eBay 1', ebay2: 'eBay 2', ebay3: 'eBay 3' };
            const label = labels[account] || account;
            if (!rawImagesPushEbayUrl || !sku || !url || !account) {
                setUploadErr('Missing SKU, image, or eBay account.');
                return;
            }

            const row = btn.closest('.ri-ebay-push');
            const buttons = row ? row.querySelectorAll('button') : [btn];
            buttons.forEach(function (b) { b.disabled = true; });
            setUploadMsg('Updating ' + sku + ' on ' + label + '…');
            setUploadErr('');

            fetch(rawImagesPushEbayUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ sku: sku, url: url, account: account, hero2_ebay_push: true })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (!result.data.success) {
                    setUploadMsg('');
                    setUploadErr(result.data.message || ('Could not push to ' + label + '.'));
                    return;
                }
                setUploadErr('');
                setUploadMsg(result.data.message || ('Pushed ' + sku + ' to ' + label + '.'));
                applyHero2PushStamp(sku, account, result.data.stamp || { account: account });
            })
            .catch(function (err) {
                setUploadMsg('');
                setUploadErr('Push to ' + label + ' failed: ' + err.message);
            })
            .finally(function () {
                buttons.forEach(function (b) { b.disabled = false; });
            });
        }

        function bulkPushHero2ToEbay(account) {
            const labels = { ebay: 'eBay 1', ebay2: 'eBay 2', ebay3: 'eBay 3' };
            const label = labels[account] || account;
            const skus = selectedSkus().filter(function (sku) {
                return sku && String(sku).toUpperCase().indexOf('PARENT') === -1;
            });
            if (!rawImagesBulkPushEbayUrl || !account) {
                alert('Bulk push is not available.');
                return;
            }
            if (!skus.length) {
                alert('Select at least one SKU first.');
                return;
            }
            if (skus.length > 50) {
                alert('Select at most 50 SKUs at a time.');
                return;
            }
            if (!confirm('Push Hero Image 2 for ' + skus.length + ' selected SKU' + (skus.length === 1 ? '' : 's') + ' to ' + label + '?\n\nVariation listings update that SKU only, not the parent or siblings.')) {
                return;
            }

            flashAction('Pushing ' + skus.length + ' to ' + label + '…');
            document.querySelectorAll('.js-bulk-push-ebay').forEach(function (el) { el.classList.add('disabled'); });

            fetch(rawImagesBulkPushEbayUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ account: account, skus: skus })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                const rows = Array.isArray(result.data.results) ? result.data.results : [];
                rows.forEach(function (row) {
                    if (row && row.success && row.stamp && row.sku) {
                        applyHero2PushStamp(row.sku, account, row.stamp);
                    }
                });
                const failed = rows.filter(function (row) { return !row.success; });
                flashAction(result.data.message || ('Pushed to ' + label + '.'));
                if (failed.length) {
                    alert((result.data.message || ('Push to ' + label + ' finished.')) + '\n\n' + failed.slice(0, 12).map(function (row) {
                        return (row.sku || '') + ': ' + (row.message || 'failed');
                    }).join('\n'));
                }
            })
            .catch(function (err) {
                flashAction('Bulk push failed');
                alert('Bulk push to ' + label + ' failed: ' + err.message);
            })
            .finally(function () {
                document.querySelectorAll('.js-bulk-push-ebay').forEach(function (el) { el.classList.remove('disabled'); });
                setTimeout(updateSelectedCount, 2200);
            });
        }

        function setUploadMsg(text) {
            const el = document.getElementById('rawUploadMsg');
            el.textContent = text;
            el.style.display = text ? 'block' : 'none';
        }

        function setUploadErr(text) {
            const el = document.getElementById('rawUploadErr');
            el.textContent = text;
            el.style.display = text ? 'block' : 'none';
        }

        function escapeHtml(text) {
            if (!text) return '';
            return String(text).replace(/[&<>"']/g, function (m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
            });
        }
    </script>
@endsection
