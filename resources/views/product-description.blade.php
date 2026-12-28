@extends('layouts.vertical', ['title' => 'Description Master', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    @vite(['node_modules/admin-resources/rwd-table/rwd-table.min.css'])
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    @include('partials.marketplace-master-button-colors')
    @include('partials.parent-row-highlight')
    <style>
        .card.dm-master-card { border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 2px 12px rgba(44,110,213,.06); }
        .card.dm-master-card .card-body { padding: 1.25rem 1.5rem; }
        .dm-master-toolbar { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
        .dm-master-toolbar .btn { padding:.3rem .6rem; font-size:.8rem; }
        .table-responsive.dm-table-wrap { position:relative; border:1px solid #e2e8f0; border-radius:10px; max-height:640px; overflow:auto; background:#fff; box-shadow:0 2px 8px rgba(0,0,0,.04); }
        #desc-master-table thead th { position:sticky; top:0; vertical-align:middle!important; background:linear-gradient(135deg,#2c6ed5 0%,#1a56b7 100%)!important; color:#fff; z-index:10; padding:6px 8px; font-size:10px; font-weight:600; text-transform:uppercase; white-space:nowrap; }
        #desc-master-table thead input.th-sub { background:rgba(255,255,255,.95); border:none; border-radius:4px; color:#333; padding:4px 6px; width:100%; font-size:10px; margin-top:4px; }
        #desc-master-table tbody td { padding:8px 10px; vertical-align:middle!important; border-bottom:1px solid #edf2f9; font-size:11px; line-height:1.35; color:#475569; }
        #desc-master-table tbody tr:nth-child(even){ background:#f8fafc; }
        #desc-master-table tbody tr:hover { background:#e8f0fe; }
        .preview-cell { max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; cursor:help; }
        .marketplaces-cell { vertical-align:middle!important; }
        .bp-mp-inline { display:flex; flex-wrap:wrap; align-items:flex-end; gap:6px; justify-content:flex-start; min-width:100px; }
        .bp-mp-th-title { font-weight:600; letter-spacing:0.2px; }
        .bp-mp-th-icons { display:flex; flex-wrap:wrap; gap:4px; margin-top:6px; justify-content:center; align-items:center; }
        .bp-mp-th-pill { width:22px; height:22px; border-radius:4px; font-size:8px; font-weight:700; color:#fff; display:inline-flex; align-items:center; justify-content:center; line-height:1; }
        .dm-mp-item { display:flex; flex-direction:column; align-items:center; gap:2px; min-width:34px; }
        .dm-mp-item .dm-sel-mp { width:14px; height:14px; margin:0; cursor:pointer; }
        .bp-mp-stack { display:flex; flex-direction:column; align-items:center; gap:3px; border:none; background:transparent; padding:0; cursor:pointer; }
        .bp-mp-stack:hover .marketplace-btn { transform:translateY(-1px); box-shadow:0 2px 6px rgba(0,0,0,.18); }
        .bp-mp-dot { width:10px; height:10px; border-radius:50%; border:2px solid #94a3b8; background:transparent; transition:background .15s,border-color .15s; flex-shrink:0; }
        .bp-mp-dot.pushed { background:#22c55e; border-color:#22c55e; }
        .bp-mp-dot.failed { background:#ef4444; border-color:#ef4444; }
        .marketplace-btn { width:28px; height:28px; border:none; border-radius:4px; color:#fff; font-weight:600; font-size:11px; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; transition:all .2s; padding:0; pointer-events:none; }
        .bp-mp-stack { pointer-events:auto; }
        .btn-push-all { background:#ff9900!important; color:#232f3e!important; font-weight:600; }
        .action-buttons-cell { white-space:nowrap; vertical-align:middle!important; }
        .action-buttons-group { display:flex; align-items:center; gap:6px; flex-wrap:nowrap; }
        .action-btn { padding:5px 10px; border:none; border-radius:6px; font-size:11px; font-weight:500; display:inline-flex; align-items:center; gap:4px; cursor:pointer; }
        .view-btn { background:#17a2b8; color:#fff; }
        .pm-tier-btn { background:linear-gradient(135deg,#2c6ed5 0%,#1a56b7 100%); color:#fff; }
        .aplus-btn { background:#0f172a; color:#fff; padding:4px 8px; font-weight:700; letter-spacing:.2px; position:relative; }
        .aplus-btn.has-content { background:linear-gradient(135deg,#059669 0%,#047857 100%); }
        .aplus-btn.has-error { background:linear-gradient(135deg,#dc2626 0%,#b91c1c 100%); }
        .aplus-btn .aplus-dot { width:7px; height:7px; border-radius:50%; background:#94a3b8; display:inline-block; }
        .aplus-btn.has-content .aplus-dot { background:#bbf7d0; }
        .aplus-btn.has-error .aplus-dot { background:#fecaca; }
        .aplus-btn:disabled { opacity:.6; cursor:progress; }
        #shopifyAplusModal .dm-aplus-preview { max-height:min(60vh,560px); font-size:13px; line-height:1.5; color:#1e293b; }
        #shopifyAplusModal .dm-aplus-preview table { max-width:100%; border-collapse:collapse; }
        #shopifyAplusModal .dm-aplus-preview td, #shopifyAplusModal .dm-aplus-preview th { border:1px solid #e2e8f0; padding:4px 6px; }
        #shopifyAplusModal .dm-aplus-preview iframe { max-width:100%; }
        #shopifyAplusModal .aplus-meta { font-size:11px; color:#64748b; }
        #shopifyAplusModal .aplus-source { max-height:200px; overflow:auto; font-size:11px; white-space:pre-wrap; word-break:break-all; background:#0f172a; color:#e2e8f0; border-radius:8px; padding:.6rem; }
        .modal-header-gradient { background:linear-gradient(135deg,#6B73FF 0%,#000DFF 100%); color:#fff; }
        .shopify-hint { font-size:10px; color:#64748b; }
        #loadErrorBanner { display:none; }
        #viewDescModal .dm-view-body { font-size:12px; line-height:1.45; color:#334155; white-space:pre-wrap; word-break:break-word; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:.75rem; min-height:2rem; max-height:min(50vh,360px); overflow-y:auto; }
        #viewDescModal .dm-view-section-title { font-size:11px; font-weight:700; color:#1e40af; padding:.35rem .5rem; background:#eff6ff; border-radius:6px; border-left:4px solid #2563eb; margin-bottom:.5rem; margin-top:.75rem; }
        #dmSkeleton { min-height:0; }
        .dm-skel-table { width:100%; border-collapse:collapse; }
        .dm-skel-table td { padding:10px 8px; }
        .dm-skel-bar { height:12px; border-radius:4px; background:linear-gradient(90deg,#e2e8f0 0%,#f1f5f9 50%,#e2e8f0 100%); background-size:200% 100%; animation:dmShimmer 1.2s ease-in-out infinite; }
        .dm-skel-bar.w-40 { width:40%; } .dm-skel-bar.w-60 { width:60%; } .dm-skel-bar.w-80 { width:80%; }
        @keyframes dmShimmer { 0%{background-position:200% 0}100%{background-position:-200% 0} }
        #dmTableShell.is-loading .dm-table-wrap { opacity:.35; pointer-events:none; }
        .dm-modal-section { border:1px solid #e2e8f0; border-radius:10px; padding:.75rem; background:#f8fafc; margin-bottom:.75rem; }
        .dm-modal-section-title { font-size:12px; font-weight:700; color:#1e3a8a; margin-bottom:.5rem; }
        .aplus-img-list { display:flex; flex-wrap:wrap; gap:8px; max-height:150px; overflow:auto; padding:2px; }
        .aplus-img-item { position:relative; width:76px; height:76px; border:1px solid #e2e8f0; border-radius:6px; overflow:hidden; background:#f8fafc; }
        .aplus-img-item img { width:100%; height:100%; object-fit:contain; display:block; }
        .aplus-img-dl { position:absolute; right:3px; bottom:3px; width:24px; height:24px; border:none; border-radius:50%; background:rgba(15,23,42,.85); color:#fff; font-size:11px; display:flex; align-items:center; justify-content:center; cursor:pointer; padding:0; }
        .aplus-img-dl:hover { background:#2563eb; }
        .aplus-img-num { position:absolute; left:3px; top:3px; background:rgba(15,23,42,.75); color:#fff; font-size:10px; border-radius:4px; padding:0 4px; }
        .dm-aplus-preview { border:1px dashed #cbd5e1; border-radius:8px; background:#fff; padding:.65rem; max-height:280px; overflow:auto; }
        .dm-aplus-preview img { max-width:100%; height:auto; border-radius:6px; margin-bottom:.5rem; }
        .dm-mp-group-title { font-size:11px; font-weight:600; color:#334155; }
        .btn.is-loading { opacity:.75; pointer-events:none; }
        #modalDescCharCount { font-variant-numeric: tabular-nums; }
        #modalDescCharCount.at-limit { color:#dc2626; font-weight:600; }
        .dm-row-sel, #selectAllRowsDm { width:16px; height:16px; cursor:pointer; accent-color:#1a56b7; }
        #desc-master-table th.dm-sel-col, #desc-master-table td.dm-sel-col { width:36px; text-align:center; padding:6px 4px; }
    </style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.shared/page-title', [
        'page_title' => 'Description Master',
        'sub_title' => 'Product descriptions by marketplace',
    ])

        <div class="row">
            <div class="col-12">
            <div class="card dm-master-card">
                <div class="card-body">
                    <div id="loadErrorBanner" class="alert alert-danger mb-3 py-2" style="display:none;" role="alert">
                        <span id="loadErrorText"></span>
                        <button type="button" class="btn btn-sm btn-outline-danger ms-2" id="retryLoadBtn">Retry</button>
                    </div>
                    <div class="mb-3 dm-master-toolbar">
                        @include('partials.parent-playback-controls')
                        <button type="button" id="pullShopifyBtn" class="btn btn-warning btn-sm"><i class="fas fa-download"></i> Shopify Pull</button>
                        <button type="button" id="exportBtn" class="btn btn-primary btn-sm"><i class="fas fa-download"></i> Export</button>
                        <button type="button" id="importBtn" class="btn btn-info btn-sm"><i class="fas fa-upload"></i> Import</button>
                        <button type="button" id="pushSelectedBtn" class="btn btn-secondary btn-sm"><i class="fas fa-cloud-upload-alt"></i> Push Selected</button>
                        <button type="button" id="pushAllBtn" class="btn btn-push-all btn-sm"><i class="fas fa-cloud-upload-alt"></i> Push ALL (this page)</button>
                        <span class="text-muted small" id="rowCountBadge">0 products</span>
                        <span class="text-muted small" id="selectedCountBadge">0 selected</span>
                        <input type="file" id="importFile" accept=".csv,.xlsx,.xls" style="display:none;">
        </div>

                    <div id="dmSimplePanel">
                    <div id="dmTableShell">
                        <div id="dmSkeleton" class="mb-2" style="display:none;">
                            <table class="dm-skel-table"><tbody id="dmSkeletonBody"></tbody></table>
                        </div>
                        <div class="table-responsive dm-table-wrap">
                            <table id="desc-master-table" class="table w-100">
                                <thead>
                                    <tr>
                                        <th class="dm-sel-col">
                                            <input type="checkbox" id="selectAllRowsDm" title="Select all visible rows">
                                        </th>
                                        <th>Parent</th>
                                        <th>
                                            <div class="d-flex align-items-center gap-2"><span>SKU</span><span id="skuCountDm">(0)</span></div>
                                            <input type="text" id="skuSearchDm" class="th-sub" placeholder="Filter SKU" autocomplete="off">
                                        </th>
                                        <th>
                                            <div>Preview (PM)</div>
                                            <input type="text" id="previewSearchDm" class="th-sub" placeholder="Filter preview" autocomplete="off">
                                        </th>
                                        <th>Action</th>
                                        <th title="Amz &amp; Temu: 2000 plain text. Wayfair: 2000 (100–200 words). Reverb &amp; Best Buy: 1500.">
                                            <div class="bp-mp-th-title">DESC 1500</div>
                                            <div class="bp-mp-th-icons">
                                                <span class="bp-mp-th-pill btn-amazon">A</span><span class="bp-mp-th-pill btn-temu">T</span><span class="bp-mp-th-pill btn-reverb">R</span><span class="bp-mp-th-pill btn-wayfair">W</span><span class="bp-mp-th-pill btn-bestbuy">B</span>
                                            </div>
                                        </th>
                                        <th title="Shopify Main &amp; PLS — no platform hard limit (editor allows long HTML body).">
                                            <div class="bp-mp-th-title">DESC 1000</div>
                                            <div class="bp-mp-th-icons"><span class="bp-mp-th-pill btn-shopify">SM</span><span class="bp-mp-th-pill btn-shopify-pls">SP</span></div>
                                        </th>
                                        <th title="eBay1–3 — up to 500,000 chars; ~800 chars show on mobile listing preview.">
                                            <div class="bp-mp-th-title">DESC 800</div>
                                            <div class="bp-mp-th-icons"><span class="bp-mp-th-pill btn-ebay1">E1</span><span class="bp-mp-th-pill btn-ebay2">E2</span><span class="bp-mp-th-pill btn-ebay3">E3</span></div>
                                        </th>
                                        <th title="Macy's, Faire, Alibaba, Newegg, TopDawg, TikTok, Purchasing Power, Shopify B5C — max 600 chars (falls back to 1500 tier).">
                                            <div class="bp-mp-th-title">DESC 600</div>
                                            <div class="bp-mp-th-icons"><span class="bp-mp-th-pill btn-macy">M</span><span class="bp-mp-th-pill btn-faire">F</span><span class="bp-mp-th-pill btn-newegg">NE</span><span class="bp-mp-th-pill btn-tiktok">TT</span></div>
                                        </th>                                        <th title="CJ Dropshipping description: text, picture, text, picture - in the order of the A+ content. Copy it and paste it into the description of the existing CJ product.">
                                            <div class="bp-mp-th-title">CJ A+</div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody id="table-body"></tbody>
                            </table>
                        </div>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editDescModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title" id="editModalTitle"><i class="fas fa-edit me-2"></i>Edit descriptions</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="modalSku">
                    <input type="hidden" id="modalAplusImagesJson" value="[]">
                    <div id="bulkEditBanner" class="alert alert-info py-2 px-3 mb-3" style="display:none;">
                        <i class="fas fa-layer-group me-1"></i>
                        <strong>Bulk Edit:</strong> Saving will update
                        <strong id="bulkEditCount">0</strong> selected SKU(s).
                    </div>
                    <div id="bulkSkuListWrap" class="mb-3" style="display:none;">
                        <div class="small text-muted mb-1">Applying to SKUs:</div>
                        <div id="bulkSkuList" class="small border rounded bg-light p-2" style="max-height:120px; overflow:auto;"></div>
                    </div>
                    <div class="mb-2"><strong>SKU:</strong> <span id="modalSkuLabel"></span></div>
                    <div class="mb-3"><strong>Product:</strong> <span id="modalProductLabel"></span></div>
                    <p class="small text-muted mb-2"><i class="fas fa-info-circle"></i> Each marketplace has its own description. Pick a tab, edit in the editor, then Save. <strong>Fetch live</strong> pulls that marketplace's current listing description (tables &amp; images preserved).</p>

                    <div id="modalMpTabs" class="d-flex flex-wrap gap-1 mb-2"></div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div class="fw-semibold small" id="modalActiveMpLabel">—</div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-success btn-sm" id="modalFetchLiveBtn"><i class="fas fa-cloud-download-alt"></i> Fetch live</button>
                            <button type="button" class="btn btn-outline-dark btn-sm" id="modalFetchAplusBtn" title="Load the stored A+ content for this SKU into the editor (fetched once automatically if not stored yet)"><i class="fas fa-star"></i> Fetch A+</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" id="modalAiGenBtn"><i class="fas fa-wand-magic-sparkles"></i> AI Generate</button>
                        </div>
                    </div>
                    <textarea id="modalDescHtml"></textarea>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-1">
                        <div class="small text-muted" id="modalEditorHint">Editing the selected marketplace's description.</div>
                        <div class="small text-muted" id="modalDescCharCount">0 / —</div>
                    </div>
                    <p class="shopify-hint mb-0 mt-1"><i class="fas fa-info-circle"></i> Some marketplaces can't be fetched live yet (no read API) — those tabs start from the last saved copy.</p>
                    <div class="mt-2 small text-muted d-none" id="modalAiLoadingWrap"><i class="fas fa-spinner fa-spin"></i> <span id="modalAiLoadingTier"></span></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="modalSavePmBtn"><i class="fas fa-save"></i> <span id="modalSaveBtnLabel">Save all</span></button>
                </div>
            </div>
        </div>
    </div>

                    <div class="modal fade" id="viewDescModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title" id="viewDescTitle"><i class="fas fa-eye me-2"></i>Descriptions</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="viewDescSubtitle" class="small text-muted mb-2"></div>
                    <div id="viewDescContent"></div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="viewDescCopyBtn"><i class="fas fa-copy me-1"></i> Copy to clipboard</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="shopifyAplusModal" tabindex="-1" aria-labelledby="shopifyAplusTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:linear-gradient(135deg,#0f172a 0%,#1e3a8a 100%); color:#fff;">
                    <h5 class="modal-title" id="shopifyAplusTitle"><i class="fas fa-star me-2"></i>A+ Content</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="aplusSku">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                        <div>
                            <div><strong>SKU:</strong> <span id="aplusSkuLabel"></span></div>
                            <div class="small text-muted" id="aplusProductLabel"></div>
                        </div>
                        <div class="text-end">
                            <div id="aplusStatusBadge" class="badge bg-secondary">Not fetched</div>
                            <div class="aplus-meta mt-1" id="aplusMeta"></div>
                        </div>
                    </div>
                    <div class="alert alert-info small py-2 mb-2">
                        <i class="fas fa-info-circle me-1"></i>
                        A+ content is fetched <strong>once</strong> and stored in our database. It is fetched automatically in the background;
                        if it is missing or outdated, use <strong>Fetch A+</strong> to pull it manually.
                    </div>
                    <div id="aplusError" class="alert alert-danger small py-2 mb-2" style="display:none;"></div>
                    <div id="aplusLoading" class="text-center text-muted py-4" style="display:none;">
                        <i class="fas fa-spinner fa-spin me-1"></i> <span id="aplusLoadingText">Loading...</span>
                    </div>
                    <div id="aplusEmpty" class="text-center text-muted py-4" style="display:none;">
                        <i class="fas fa-box-open fa-2x mb-2 d-block"></i>
                        No A+ content stored for this SKU yet. Click <strong>Fetch A+</strong> to pull it now, or <strong>Edit</strong> to write it manually.
                    </div>
                    <div id="aplusEditorWrap" style="display:none;">
                        <div class="dm-modal-section mb-0">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <div class="dm-modal-section-title mb-0"><i class="fas fa-pen me-1"></i>Edit A+ content</div>
                                <div class="small text-muted" id="aplusEditorCount">0 chars</div>
                            </div>
                            <textarea id="aplusEditorHtml"></textarea>
                            <div id="aplusImagesPanel" class="mt-2" style="display:none;">
                                <div class="small fw-semibold mb-1"><i class="fas fa-images me-1"></i>Images in this A+ content (<span id="aplusImagesCount">0</span>) &mdash; click <i class="fas fa-download"></i> to download</div>
                                <div id="aplusImagesList" class="aplus-img-list"></div>
                            </div>
                            <div class="small text-muted mt-1">Changes are saved to our database only (not pushed to any marketplace).</div>
                        </div>
                    </div>
                    <div id="aplusContentWrap" style="display:none;">
                        <div class="dm-modal-section">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <div class="dm-modal-section-title mb-0"><i class="fas fa-eye me-1"></i>Preview</div>
                                <div class="btn-group btn-group-sm" role="group">
                                    <button type="button" class="btn btn-outline-secondary active" id="aplusViewRenderedBtn">Rendered</button>
                                    <button type="button" class="btn btn-outline-secondary" id="aplusViewSourceBtn">HTML</button>
                                </div>
                            </div>
                            <div class="dm-aplus-preview" id="aplusPreview"></div>
                            <pre class="aplus-source mb-0" id="aplusSource" style="display:none;"></pre>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-outline-primary" id="aplusCopyBtn"><i class="fas fa-copy me-1"></i> Copy HTML</button>
                    <button type="button" class="btn btn-outline-dark" id="aplusEditBtn"><i class="fas fa-pen me-1"></i> Edit</button>
                    <button type="button" class="btn btn-outline-secondary" id="aplusCancelEditBtn" style="display:none;"><i class="fas fa-times me-1"></i> Cancel edit</button>
                    <button type="button" class="btn btn-success" id="aplusSaveBtn" style="display:none;"><i class="fas fa-save me-1"></i> Save A+</button>
                    <button type="button" class="btn btn-warning" id="aplusFetchBtn"><i class="fas fa-cloud-download-alt me-1"></i> Fetch A+</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="cjAplusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-box-open me-2"></i>CJ A+ &mdash; <span id="cjAplusSku"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2" id="cjAplusMeta"></div>
                    <div class="alert alert-info small py-2"><b>One click:</b> press <b>Copy for CJ</b>, then paste (Ctrl+V) into CJ&#39;s description. The pictures are copied inside the content, so CJ uploads them itself. (CJ refuses picture links from other websites.)</div>
                    <div id="cjAplusError" class="alert alert-warning small py-2" style="display:none;"></div>
                    <div id="cjAplusLoading" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i> Loading...</div>
                    <div class="dm-aplus-preview" id="cjAplusPreview" style="display:none; max-height:none;"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-success" id="cjAplusZipBtn" title="Only if the one-click paste does not bring the pictures: numbered pictures to upload by hand"><i class="fas fa-download me-1"></i> Download pictures (ZIP)</button>
                    <button type="button" class="btn btn-outline-dark" id="cjAplusCopyImportBtn" title="Same content as one line with | between items - the format of CJ's product import file"><i class="fas fa-file-excel me-1"></i> Copy import format</button>
                    <button type="button" class="btn btn-primary" id="cjAplusCopyBtn"><i class="fas fa-copy me-1"></i> Copy for CJ (1 click)</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="marketplacePushConfirmModal" tabindex="-1" aria-labelledby="marketplacePushConfirmTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger-subtle">
                    <h5 class="modal-title" id="marketplacePushConfirmTitle"><i class="fas fa-triangle-exclamation me-2"></i>Confirm Marketplace Push</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="marketplacePushConfirmMessage">Do you want to push this description?</p>
                    <div class="alert alert-danger small mb-0" id="marketplacePushConfirmWarning">
                        This action will update the selected marketplace listing. Please confirm before continuing.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="marketplacePushConfirmBtn"><i class="fas fa-cloud-upload-alt"></i> Yes, Push</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="shopifyPullModal" tabindex="-1" aria-labelledby="shopifyPullModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:linear-gradient(135deg,#6B73FF 0%,#000DFF 100%); color:#fff;">
                    <h5 class="modal-title" id="shopifyPullModalTitle"><i class="fas fa-download me-2"></i>Shopify Description Pull</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning small mb-3">
                        This imports descriptions from Shopify into Product Master only. It does not push anything back to Shopify.
                    </div>
                    <div class="small text-muted mb-2" id="shopifyPullScopeText">Scope: checked rows only.</div>
                    <div id="shopifyPullPanel" class="border rounded bg-light p-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong>Progress</strong>
                            <span class="small text-muted" id="shopifyPullStatus">Ready</span>
                        </div>
                        <div class="progress mb-3" style="height: 12px;">
                            <div id="shopifyPullProgress" class="progress-bar bg-warning" role="progressbar" style="width:0%"></div>
                        </div>
                        <div id="shopifyPullLog" class="small font-monospace bg-white border rounded p-2" style="max-height:280px; overflow:auto;"></div>
                    </div>
                </div>
                <div class="modal-footer border-top bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" id="startShopifyPullBtn" class="btn btn-warning"><i class="fas fa-play"></i> Run in BG</button>
                    <button type="button" id="pauseShopifyPullBtn" class="btn btn-outline-warning" style="display:none;"><i class="fas fa-pause"></i> Pause</button>
                    <button type="button" id="resumeShopifyPullBtn" class="btn btn-outline-success" style="display:none;"><i class="fas fa-play"></i> Resume</button>
                    <button type="button" id="stopShopifyPullBtn" class="btn btn-outline-danger" style="display:none;"><i class="fas fa-stop"></i> Stop</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="shopifyPullConfirmModal" tabindex="-1" aria-labelledby="shopifyPullConfirmTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning-subtle">
                    <h5 class="modal-title" id="shopifyPullConfirmTitle"><i class="fas fa-triangle-exclamation me-2"></i>Confirm Shopify Pull</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="shopifyPullConfirmScope">Do you want to pull descriptions from Shopify?</p>
                    <div class="alert alert-warning small mb-0">
                        This action will update Product Master description fields from Shopify. It will not update Shopify.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" id="shopifyPullConfirmBtn"><i class="fas fa-download"></i> Yes, Pull Descriptions</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('script')
    @include('partials.marketplace-api-config')
    @include('partials.all-marketplace-master-channels', ['allMpMaster' => 'description'])
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tinymce@7/tinymce.min.js" referrerpolicy="origin"></script>
    <script>
document.addEventListener('DOMContentLoaded', () => {
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const __mp = window.__ALL_MP__ || {};
    const LIMITS = {
        amazon: 2000, temu: 2000, temu2: 2000, walmart: 2000, shein: 2000, aliexpress: 2000,
        reverb: 1500, bestbuy: 1500, doba: 1500,
        wayfair: 2000,
        shopify_main: 500000, shopify_pls: 500000,
        ebay: 500000, ebay2: 500000, ebay3: 500000,
        macy: 600, faire: 3000,
    };
    const LIMIT_LABELS = {
        amazon: '2000 (plain text, no HTML)',
        temu: '2000 (plain text)', temu2: '2000 (plain text)', walmart: '2000', shein: '2000', aliexpress: '2000',
        doba: '1500',
        shopify_main: 'no hard limit',
        shopify_pls: 'no hard limit',
        ebay: '500000 (~800 on mobile)',
        ebay2: '500000 (~800 on mobile)',
        ebay3: '500000 (~800 on mobile)',
        reverb: '1500',
        wayfair: '2000 (100–200 words marketing copy)',
        bestbuy: '1500',
        macy: '600', faire: '3000 (A+ text, no images)',
    };
    const LABELS = __mp.labels || {};
    const ENABLED_MP = __mp.enabled || [];
    const TIER1500_SET = new Set(['amazon', 'temu', 'temu2', 'reverb', 'wayfair', 'bestbuy', 'walmart', 'shein', 'aliexpress', 'faire']);
    const TIER1000_SET = new Set(['shopify_main', 'shopify_pls', 'doba']);
    const TIER800_SET = new Set(['ebay', 'ebay2', 'ebay3']);
    const GROUPS = {
        g1500: ENABLED_MP.filter((mp) => TIER1500_SET.has(mp)),
        g1000: ENABLED_MP.filter((mp) => TIER1000_SET.has(mp)),
        g800: ENABLED_MP.filter((mp) => TIER800_SET.has(mp)),
        g600: ENABLED_MP.filter((mp) => !TIER1500_SET.has(mp) && !TIER1000_SET.has(mp) && !TIER800_SET.has(mp)),
    };
    const MP_TILE = {};
    Object.entries(__mp.tiles || {}).forEach(([k, v]) => { MP_TILE[k] = v.cls; });
    const MP_SHORT = {};
    Object.entries(__mp.tiles || {}).forEach(([k, v]) => { MP_SHORT[k] = v.short; });
    const ALL_MP = ENABLED_MP.length ? ENABLED_MP : Object.keys(LIMITS);
    const TIER_MIN_AI = { 1500: 1400, 1000: 900, 800: 700, 600: 500 };
    const EBAY3_WARNING = 'eBay3 has different listing structure. Please verify bullet points format before pushing.';

        let tableData = [];
    const bySku = new Map();
    const selectedSkus = new Set();
    let bulkEditSkus = [];
    let navParent = null;
    let parentPlayback = null;
    let editModal, viewDescModal, marketplacePushConfirmModal, shopifyPullModal, shopifyPullConfirmModal;
    let shopifyPullPollTimer = null;
    let shopifyPullSelectedSkus = null;
    let shopifyPullConfirmResolver = null;
    /** Remaining SKU chunks queued after the active background pull job. */
    let shopifyPullChunkQueue = [];
    let shopifyPullChunkMeta = { totalSkus: 0, chunkIndex: 0, chunkCount: 0, ok: 0, fail: 0, cancelled: false };
    let shopifyPullAdvancingChunk = false;
    let shopifyPullStatusFailCount = 0;
    const SHOPIFY_PULL_CHUNK_SIZE = 25;
    let marketplacePushConfirmResolver = null;
    let tableBodyBound = false;
    let lastViewPlainText = '';
    let currentPage = 1;
    let listMeta = { total: 0, last_page: 1, per_page: 75 };
    let searchDebounce = null;
    let descriptionMasterLoadSeq = 0;

    const esc = (s) => {
        if (s == null) return '';
        return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
    };

    function toast(msg, ok = true) {
        if (window.bootstrap && window.bootstrap.Toast) {
            const el = document.createElement('div');
            el.className = 'toast align-items-center text-bg-' + (ok ? 'success' : 'danger') + ' border-0 position-fixed top-0 end-0 m-3';
            el.style.zIndex = '1090';
            el.setAttribute('role', 'alert');
            el.innerHTML = '<div class="d-flex"><div class="toast-body">' + esc(msg) + '</div></div>';
            document.body.appendChild(el);
            const t = new bootstrap.Toast(el, { delay: 3200 });
            t.show();
            el.addEventListener('hidden.bs.toast', () => el.remove());
        } else {
            alert(msg);
        }
    }

    function confirmEbay3Push(marketplaces) {
        const mps = Array.isArray(marketplaces) ? marketplaces : [];
        if (!mps.includes('ebay3')) return true;
        return window.confirm(EBAY3_WARNING);
    }

    function confirmMarketplacePush({ sku = '', marketplaces = [], mode = 'single' } = {}) {
        const labels = (Array.isArray(marketplaces) ? marketplaces : []).map((mp) => LABELS[mp] || mp);
        const scopeText = labels.length ? labels.join(', ') : 'the selected marketplace(s)';
        const messageEl = document.getElementById('marketplacePushConfirmMessage');
        const confirmBtn = document.getElementById('marketplacePushConfirmBtn');
        if (messageEl) {
            if (mode === 'single' && sku) {
                messageEl.textContent = `Push description for SKU ${sku} to ${scopeText}?`;
            } else if (mode === 'selected') {
                messageEl.textContent = 'Push descriptions for all checked marketplace tiles?';
            } else {
                messageEl.textContent = `Push each row's tier-specific description to every marketplace on this page?`;
            }
        }
        if (confirmBtn) confirmBtn.innerHTML = '<i class="fas fa-cloud-upload-alt"></i> Yes, Push';
        if (!marketplacePushConfirmModal || !window.bootstrap) {
            return Promise.resolve(window.confirm(`Push description to ${scopeText}?`));
        }
        return new Promise((resolve) => {
            marketplacePushConfirmResolver = resolve;
            marketplacePushConfirmModal.show();
        });
    }

    function hideLoadError() {
        const b = document.getElementById('loadErrorBanner');
        if (b) b.style.display = 'none';
    }

    function showLoadError(msg) {
        const b = document.getElementById('loadErrorBanner');
        const t = document.getElementById('loadErrorText');
        if (t) t.textContent = msg || 'Failed to load data.';
        if (b) b.style.display = 'block';
    }

    function tierForMp(mp) {
        if (GROUPS.g1500.includes(mp)) return '1500';
        if (GROUPS.g1000.includes(mp)) return '1000';
        if (GROUPS.g800.includes(mp)) return '800';
        return '600';
    }

    function stripHtmlToPlain(text) {
        if (!text) return '';
        const s = String(text);
        if (!/<[^>]+>/.test(s)) return s.trim();
        const tmp = document.createElement('div');
        tmp.innerHTML = s;
        return (tmp.textContent || tmp.innerText || '').replace(/\s+/g, ' ').trim();
    }

    /** Plain text for PM preview sync and char-count fallbacks. */
    function prepareTextForPush(text, mp) {
        const plain = stripHtmlToPlain(text);
        const lim = LIMITS[mp] || 1500;
        return plain.length > lim ? plain.slice(0, lim) : plain;
    }

    /** Push payload: HTML for rich channels (server uses description_html); plain for char checks / Amazon. */
    function buildPushUpdate(sku, row, mp) {
        const html = enforceMpContentLimit(mp, getDescriptionForPush(sku, row, mp));
        return {
            marketplace: mp,
            description: prepareTextForPush(html, mp),
            description_html: html,
        };
    }

    function storedDescriptionFromSaveResponse(res, fallback) {
        return String((res && (res.description_stored || res.description_plain)) || fallback || '');
    }

    function getCharLimitForMp(mp) {
        return LIMITS[mp] || 1500;
    }

    /** Truncate to plain-text limit; returns safe HTML for the editor. */
    function enforceMpContentLimit(mp, html) {
        const lim = getCharLimitForMp(mp);
        const plain = stripHtmlToPlain(html);
        if (plain.length <= lim) return String(html || '');
        const truncated = plain.slice(0, lim);
        return truncated.replace(/\n/g, '<br>');
    }

    function getPmTextForMp(row, mp) {
        const lim = getCharLimitForMp(mp);
        const t = tierForMp(mp);
        const d1500 = String(row.description_1500 || row.product_description || '').trim();
        const d1000 = String(row.description_1000 || '').trim();
        const d800 = String(row.description_800 || '').trim();
        const d600 = String(row.description_600 || '').trim();
        let text = '';
        if (t === '1500') text = d1500;
        else if (t === '1000') text = d1000 || d1500;
        else if (t === '800') text = d800 || d1500;
        else text = d600 || d1500;
        return text.length > lim ? text.slice(0, lim) : text;
    }

    function preview100(row) {
        const base = String(row.description_1500 || row.product_description || '').trim();
        if (!base) return '—';
        return base.length > 100 ? base.slice(0, 100) + '…' : base;
    }

    function getDisplayDescForMp(row, mp) {
        const d = row.descriptions || {};
        const saved = (d[mp] || '').trim();
        if (saved) return saved;
        return getPmTextForMp(row, mp);
    }

    /** Prefer unsaved modal editor content when the edit modal is open (matches Bullet Points Master). */
    function getDescriptionForPush(sku, row, mp) {
        const editModalEl = document.getElementById('editDescModal');
        const modalSku = document.getElementById('modalSku')?.value || '';
        const editModalOpen = editModalEl && editModalEl.classList.contains('show');
        if (editModalOpen && String(modalSku) === String(sku)) {
            if (String(activeMp) === String(mp)) {
                stashActiveEditorContent();
            }
            const cached = mpContent[mp];
            if (stripHtmlToPlain(cached || '')) {
                return cached;
            }
        }
        return getDisplayDescForMp(row, mp);
    }

    function mpStackHtml(sku, mp, savedText, status = '') {
        const normalizedStatus = String(status || '').toLowerCase();
        const pushed = normalizedStatus === 'success';
        const failed = normalizedStatus === 'failed';
        const cls = MP_TILE[mp] || 'btn-secondary';
        const short = MP_SHORT[mp] || mp;
        const stateText = pushed ? 'Pushed' : (failed ? 'Push failed' : 'Not pushed');
        const dotClass = pushed ? 'pushed' : (failed ? 'failed' : '');
        const st = mpPushTileState(mp, { label: LABELS[mp], implemented: ALL_MP.includes(mp), statusHint: stateText });
        return `
            <div class="dm-mp-item">
                <input type="checkbox" class="form-check-input dm-sel-mp" data-sku="${esc(sku)}" data-mp="${esc(mp)}" title="Include in Push Selected" ${st.configured && st.implemented ? '' : 'disabled'}>
                <button type="button" class="bp-mp-stack${st.noApiClass}" data-push-mp="${esc(mp)}" data-sku="${esc(sku)}" data-api-configured="${st.configured ? '1' : '0'}" title="${esc(st.title)}" ${st.disabled ? 'disabled' : ''}>
                    <span class="bp-mp-dot ${dotClass}" aria-hidden="true"></span>
                    <span class="marketplace-btn ${cls}">${esc(short)}</span>
                </button>
            </div>`;
    }

    function groupCell(groupKey, sku, row) {
        const keys = GROUPS[groupKey] || [];
        const desc = row.descriptions || {};
        const statuses = row.description_push_statuses || {};
        return `
            <td class="marketplaces-cell">
                <div class="bp-mp-inline">
                    ${keys.map((mp) => mpStackHtml(sku, mp, desc[mp] || '', statuses[mp] ?? '')).join('')}
                </div>
            </td>`;
    }

    /** Row "A+" tile: shows whether the one-time Shopify snapshot is stored, failed, or not fetched yet. */
    function aplusButtonHtml(sku, row) {
        const st = (row && row.shopify_aplus) || null;
        const has = !!(st && st.has_content);
        const err = !!(st && st.error && !has);
        let cls = 'action-btn aplus-btn';
        let title = 'A+ content: not fetched yet. Click to fetch it once and view it.';
        if (has) {
            cls += ' has-content';
            title = 'A+ content stored' + (st.fetched_at ? ' on ' + st.fetched_at : '') + '. Click to view.';
        } else if (err) {
            cls += ' has-error';
            title = 'Automatic A+ fetch failed: ' + st.error + '. Click to retry.';
        }
        const icon = has ? 'fa-eye' : (err ? 'fa-triangle-exclamation' : 'fa-cloud-download-alt');
        return `<button type="button" class="${cls}" data-aplus-sku="${esc(sku)}" title="${esc(title)}"><span class="aplus-dot"></span>A+ <i class="fas ${icon}"></i></button>`;
    }

    function buildRowHtml(r) {
        const sku = String(r.SKU || '');
        const pm = String(r.description_1500 || r.product_description || '').trim();
        const prev100 = preview100(r);
        const checked = selectedSkus.has(sku) ? ' checked' : '';
        const parentCls = (window.isPmParentSku && window.isPmParentSku(sku)) ? ' pm-parent-row' : '';
        return `<tr class="${parentCls.trim()}" data-sku="${esc(sku)}">
                <td class="dm-sel-col"><input type="checkbox" class="form-check-input dm-row-sel" data-sku="${esc(sku)}"${checked} title="Select row"></td>
                <td>${esc(r.Parent || r.title150 || sku)}</td>
                <td>${esc(sku)}</td>
                <td class="preview-cell" title="${esc(pm)}">${esc(prev100)}</td>
                <td class="action-buttons-cell">
                    <div class="action-buttons-group">
                        <button type="button" class="action-btn pm-tier-btn" data-edit-pm="${esc(sku)}" title="Edit descriptions &amp; push"><i class="fas fa-edit"></i></button>
                        ${aplusButtonHtml(sku, r)}
                    </div>
                </td>
                ${groupCell('g1500', sku, r)}
                ${groupCell('g1000', sku, r)}
                ${groupCell('g800', sku, r)}
                ${groupCell('g600', sku, r)}                <td class="cj-aplus-cell">
                    <div class="action-buttons-group">
                        <button type="button" class="action-btn cj-aplus-btn" data-cj-copy="${esc(sku)}" title="One click: copies the CJ description (text and pictures). Paste it into CJ description with Ctrl+V"><i class="fas fa-copy"></i> Copy</button>
                        
                        <button type="button" class="action-btn cj-aplus-view" data-cj-view="${esc(sku)}" title="Preview the CJ description"><i class="fas fa-eye"></i></button>
                    </div>
                </td>
            </tr>`;
    }

    function updateSelectedCount() {
        const badge = document.getElementById('selectedCountBadge');
        if (badge) badge.textContent = selectedSkus.size + ' selected';
    }

    function syncSelectAllHeader() {
        const visibleSkus = getFilteredData().map((r) => String(r.SKU || '')).filter(Boolean);
        const allSelected = visibleSkus.length > 0 && visibleSkus.every((sku) => selectedSkus.has(sku));
        const header = document.getElementById('selectAllRowsDm');
        if (header) header.checked = allSelected;
    }

    function bindSelectAllOnce() {
        const header = document.getElementById('selectAllRowsDm');
        if (!header || header.dataset.bound) return;
        header.dataset.bound = '1';
        header.addEventListener('change', () => {
            const checked = header.checked;
            getFilteredData().forEach((r) => {
                const sku = String(r.SKU || '');
                if (!sku) return;
                if (checked) selectedSkus.add(sku);
                else selectedSkus.delete(sku);
            });
            renderTable();
        });
    }

    function resolveBulkEditSkus(clickedSku) {
        const selected = Array.from(selectedSkus).filter((sku) => bySku.has(String(sku)));
        const set = new Set(selected);
        const clicked = String(clickedSku || '').trim();
        if (clicked) set.add(clicked);
        if (!selected.length) return clicked ? [clicked] : [];
        return Array.from(set);
    }

    function bindTableBodyOnce() {
        if (tableBodyBound) return;
        tableBodyBound = true;
            const tbody = document.getElementById('table-body');
        if (!tbody) return;

        tbody.addEventListener('change', (e) => {
            const rowSel = e.target.closest('.dm-row-sel');
            if (!rowSel) return;
            const sku = rowSel.getAttribute('data-sku') || '';
            if (rowSel.checked) selectedSkus.add(sku);
            else selectedSkus.delete(sku);
            updateSelectedCount();
            syncSelectAllHeader();
        });

        tbody.addEventListener('click', (e) => {
            const viewRow = e.target.closest('[data-view-row]');
            if (viewRow) {
                e.preventDefault();
                openViewModal(viewRow.getAttribute('data-view-row'));
                return;
            }
            const cjCopy = e.target.closest('[data-cj-copy]');
            if (cjCopy) {
                e.preventDefault();
                cjAplusCopy(cjCopy.getAttribute('data-cj-copy'), cjCopy);
                return;
            }
            const cjZip = e.target.closest('[data-cj-zip]');
            if (cjZip) {
                e.preventDefault();
                cjAplusZip(cjZip.getAttribute('data-cj-zip'));
                return;
            }
            const cjView = e.target.closest('[data-cj-view]');
            if (cjView) {
                e.preventDefault();
                openCjAplusModal(cjView.getAttribute('data-cj-view'));
                return;
            }            const aplusBtn = e.target.closest('[data-aplus-sku]');
            if (aplusBtn) {
                e.preventDefault();
                openShopifyAplusModal(aplusBtn.getAttribute('data-aplus-sku'));
                return;
            }
            const editPmBtn = e.target.closest('[data-edit-pm]');
            if (editPmBtn) {
                openEditModal(editPmBtn.getAttribute('data-edit-pm'));
                return;
            }
            const pushBtn = e.target.closest('.bp-mp-stack[data-push-mp]:not(:disabled)');
            if (pushBtn) {
                e.preventDefault();
                pushSingleMarketplace(pushBtn.getAttribute('data-sku'), pushBtn.getAttribute('data-push-mp'), pushBtn);
            }
        });
    }

    function openViewModal(sku) {
        const row = bySku.get(String(sku));
        if (!row) return;
        const d1500 = String(row.description_1500 || row.product_description || '').trim();
        const d1000 = String(row.description_1000 || '').trim();
        const d800 = String(row.description_800 || '').trim();
        const d600 = String(row.description_600 || '').trim();
        let html = '<div class="mb-2 pb-2 border-bottom"><strong>Product:</strong> ' + esc(row.Parent || sku) + '</div>';
        html += '<div class="dm-view-section-title">DESC 1500 (Product Master)</div><div class="dm-view-body">' + (d1500 ? esc(d1500) : '<em class="text-muted">Empty</em>') + '</div>';
        html += '<div class="dm-view-section-title">DESC 1000 (Product Master)</div><div class="dm-view-body">' + (d1000 ? esc(d1000) : '<em class="text-muted">Empty</em>') + '</div>';
        html += '<div class="dm-view-section-title">DESC 800 (Product Master)</div><div class="dm-view-body">' + (d800 ? esc(d800) : '<em class="text-muted">Empty</em>') + '</div>';
        html += '<div class="dm-view-section-title">DESC 600 (Product Master)</div><div class="dm-view-body">' + (d600 ? esc(d600) : '<em class="text-muted">Empty</em>') + '</div>';
        html += '<div class="dm-view-section-title">Marketplace copies (metrics)</div>';
        const lines = ['DESC 1500: ' + (d1500 || '(empty)'), 'DESC 1000: ' + (d1000 || '(empty)'), 'DESC 800: ' + (d800 || '(empty)'), 'DESC 600: ' + (d600 || '(empty)')];
        ALL_MP.forEach((mp) => {
            const label = LABELS[mp];
            const t = getDisplayDescForMp(row, mp);
            const display = t ? esc(stripHtmlToPlain(t)) : '<em class="text-muted">Empty</em>';
            html += '<div class="mb-2"><strong>' + esc(label) + '</strong> <span class="text-muted">(' + (LIMIT_LABELS[mp] || LIMITS[mp] || '') + ' max)</span><div class="dm-view-body mt-1">' + display + '</div></div>';
            lines.push(label + ': ' + (t || '(empty)'));
        });
        lastViewPlainText = 'SKU: ' + sku + '\n\n' + lines.join('\n\n');
        document.getElementById('viewDescTitle').innerHTML = '<i class="fas fa-eye me-2"></i>Descriptions';
        document.getElementById('viewDescSubtitle').textContent = 'SKU: ' + sku + ' — Read only';
        document.getElementById('viewDescContent').innerHTML = html;
        if (!viewDescModal) viewDescModal = new bootstrap.Modal(document.getElementById('viewDescModal'));
        viewDescModal.show();
    }

    document.getElementById('viewDescCopyBtn')?.addEventListener('click', () => {
        const t = lastViewPlainText || '';
        if (!t.trim()) { toast('Nothing to copy', false); return; }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(t).then(() => toast('Copied')).catch(() => toast('Copy failed', false));
        } else {
            toast('Clipboard not available', false);
        }
    });

    // ── CJ A+ column: CJ-style description (text, picture, text, picture) to paste into an existing CJ product ──
    const cjAplusCache = new Map();
    let cjAplusModal = null;
    let cjAplusCurrent = null;

    function cjAplusFetch(sku) {
        if (cjAplusCache.has(sku)) return Promise.resolve(cjAplusCache.get(sku));
        return fetch('{{ route('product.description.cj.aplus') }}?sku=' + encodeURIComponent(sku), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((r) => r.json().catch(() => ({})).then((j) => ({ ok: r.ok, j })))
            .then((x) => {
                const data = x.ok && x.j && x.j.success ? x.j : { success: false, message: (x.j && x.j.message) || 'Could not load the CJ content.' };
                if (data.success) cjAplusCache.set(sku, data);
                return data;
            })
            .catch(() => ({ success: false, message: 'Could not load the CJ content.' }));
    }

    // Rich copy (text + pictures) so it keeps its layout when pasted into CJ's description editor; plain text as fallback.
    function cjCopyRich(html, text) {
        const fallback = () => {
            const box = document.createElement('div');
            box.contentEditable = 'true';
            box.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0;';
            box.innerHTML = html;
            document.body.appendChild(box);
            const range = document.createRange();
            range.selectNodeContents(box);
            const sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
            let ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            sel.removeAllRanges();
            box.remove();
            return ok ? Promise.resolve() : Promise.reject(new Error('copy failed'));
        };
        if (navigator.clipboard && window.ClipboardItem) {
            return navigator.clipboard.write([new ClipboardItem({
                'text/html': new Blob([html], { type: 'text/html' }),
                'text/plain': new Blob([text], { type: 'text/plain' }),
            })]).catch(fallback);
        }
        return fallback();
    }

    function cjCopyPlain(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(text);
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;left:-9999px;';
        document.body.appendChild(ta);
        ta.select();
        const ok = document.execCommand('copy');
        ta.remove();
        return ok ? Promise.resolve() : Promise.reject(new Error('copy failed'));
    }

    // One click: the pictures are embedded in the copied content, so CJ's editor uploads them to CJ when pasted.
    function cjCopyInline(sku) {
        const dataP = fetch('{{ route('product.description.cj.aplus.inline') }}?sku=' + encodeURIComponent(sku), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((r) => r.json().catch(() => ({})).then((j) => { if (!r.ok || !j.success) throw new Error(j.message || 'Could not prepare the content.'); return j; }));
        if (navigator.clipboard && window.ClipboardItem) {
            const item = new ClipboardItem({
                'text/html': dataP.then((j) => new Blob([j.html], { type: 'text/html' })),
                'text/plain': dataP.then((j) => new Blob([j.text], { type: 'text/plain' })),
            });
            return navigator.clipboard.write([item]).then(() => dataP);
        }
        return dataP.then((j) => cjCopyRich(j.html, j.text).then(() => j));
    }

    function cjAplusCopy(sku, btn) {
        const old = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Preparing'; }
        toast('Preparing ' + sku + ' (downloading pictures)...');
        cjCopyInline(sku).then((j) => toast('Copied for ' + sku + ' (' + j.pictures + ' pictures' + (j.failed ? ', ' + j.failed + ' failed' : '') + '). Now paste it in CJ description (Ctrl+V).', !j.failed))
            .catch((e) => toast((e && e.message) || 'Copy failed', false))
            .then(() => { if (btn) { btn.disabled = false; btn.innerHTML = old; } });
    }
    function openCjAplusModal(sku) {
        const el = document.getElementById('cjAplusModal');
        if (!el) return;
        if (!cjAplusModal && window.bootstrap) cjAplusModal = new bootstrap.Modal(el);
        document.getElementById('cjAplusSku').textContent = sku;
        document.getElementById('cjAplusMeta').textContent = '';
        document.getElementById('cjAplusError').style.display = 'none';
        document.getElementById('cjAplusPreview').style.display = 'none';
        document.getElementById('cjAplusLoading').style.display = '';
        cjAplusCurrent = null;
        if (cjAplusModal) cjAplusModal.show();
        cjAplusFetch(sku).then((d) => {
            document.getElementById('cjAplusLoading').style.display = 'none';
            if (!d.success) {
                const er = document.getElementById('cjAplusError');
                er.textContent = d.message;
                er.style.display = '';
                return;
            }
            cjAplusCurrent = d;
            document.getElementById('cjAplusMeta').textContent = 'Built from: ' + d.source + ' - ' + d.pictures + ' picture(s), ' + d.chars.toLocaleString('en-US') + ' characters of text.';
            const pv = document.getElementById('cjAplusPreview');
            pv.innerHTML = d.html;
            pv.style.display = '';
        });
    }

    document.getElementById('cjAplusCopyBtn')?.addEventListener('click', () => {
        if (!cjAplusCurrent) return;
        cjAplusCopy(document.getElementById('cjAplusSku').textContent, document.getElementById('cjAplusCopyBtn'));
    });
    document.getElementById('cjAplusZipBtn')?.addEventListener('click', () => {
        if (cjAplusCurrent) cjAplusZip(document.getElementById('cjAplusSku').textContent);
    });
    function cjAplusZip(sku) {
        toast('Preparing the pictures ZIP for ' + sku + ' ...');
        window.location.href = '{{ route('product.description.cj.aplus.pictures') }}?sku=' + encodeURIComponent(sku);
    }
    document.getElementById('cjAplusCopyImportBtn')?.addEventListener('click', () => {
        if (!cjAplusCurrent) return;
        cjCopyPlain(cjAplusCurrent.import_text).then(() => toast('Import-format text copied')).catch(() => toast('Copy failed', false));
    });
    // ── A+ content (one-time Shopify description snapshot) ───────────────
    let shopifyAplusModal = null;
    let aplusCurrentHtml = '';
    let aplusRequestSeq = 0;

    function sanitizeAplusHtml(html) {
        const tmp = document.createElement('div');
        tmp.innerHTML = String(html || '');
        tmp.querySelectorAll('script, style, link, meta, object, embed').forEach((n) => n.remove());
        tmp.querySelectorAll('*').forEach((el) => {
            Array.from(el.attributes).forEach((attr) => {
                const name = attr.name.toLowerCase();
                if (name.startsWith('on') || (name === 'href' && /^\s*javascript:/i.test(attr.value))) el.removeAttribute(attr.name);
            });
            if (el.tagName === 'A') { el.setAttribute('target', '_blank'); el.setAttribute('rel', 'noopener'); }
            if (el.tagName === 'IMG') el.setAttribute('loading', 'lazy');
        });
        return tmp.innerHTML;
    }

    function setAplusView(mode) {
        const rendered = mode !== 'source';
        document.getElementById('aplusPreview').style.display = rendered ? '' : 'none';
        document.getElementById('aplusSource').style.display = rendered ? 'none' : '';
        document.getElementById('aplusViewRenderedBtn')?.classList.toggle('active', rendered);
        document.getElementById('aplusViewSourceBtn')?.classList.toggle('active', !rendered);
    }

    function setAplusLoading(on, text) {
        const l = document.getElementById('aplusLoading');
        if (l) l.style.display = on ? '' : 'none';
        const t = document.getElementById('aplusLoadingText');
        if (t && text) t.textContent = text;
        if (on) {
            document.getElementById('aplusEmpty').style.display = 'none';
            document.getElementById('aplusContentWrap').style.display = 'none';
            document.getElementById('aplusEditorWrap').style.display = 'none';
        }
        setButtonLoading('aplusFetchBtn', on, 'Fetching...');
        const editBtn = document.getElementById('aplusEditBtn');
        if (editBtn) editBtn.disabled = on;
    }

    function syncAplusRowState(sku, data) {
        const row = bySku.get(String(sku));
        if (!row) return;
        row.shopify_aplus = {
            has_content: !!(data && data.has_content),
            chars: (data && data.chars) || 0,
            fetched_at: (data && data.fetched_at) || null,
            error: (data && data.error) || null,
        };
        const tr = document.querySelector(`#table-body tr[data-sku="${CSS.escape(String(sku))}"]`);
        const old = tr ? tr.querySelector('[data-aplus-sku]') : null;
        if (old) old.outerHTML = aplusButtonHtml(sku, row);
    }

    function renderAplusData(data, status) {
        data = data || {};
        const html = String(data.html || '');
        aplusCurrentHtml = html;
        const errEl = document.getElementById('aplusError');
        const badge = document.getElementById('aplusStatusBadge');
        const meta = document.getElementById('aplusMeta');
        const has = !!data.has_content || html.trim() !== '';

        if (data.error && !has) {
            errEl.textContent = 'Last fetch failed: ' + data.error;
            errEl.style.display = '';
        } else {
            errEl.style.display = 'none';
        }

        if (has) {
            badge.className = 'badge bg-success';
            badge.textContent = status === 'fetched' || status === 'refetched' ? 'Fetched & stored' : 'Stored';
        } else if (data.error) {
            badge.className = 'badge bg-danger';
            badge.textContent = 'Fetch failed';
        } else {
            badge.className = 'badge bg-secondary';
            badge.textContent = 'Not fetched';
        }
        const metaParts = [];
        if (data.fetched_at) metaParts.push('Fetched: ' + data.fetched_at);
        if (has) metaParts.push((data.chars || html.length) + ' chars');
        meta.textContent = metaParts.join(' · ');

        document.getElementById('aplusLoading').style.display = 'none';
        document.getElementById('aplusEmpty').style.display = has ? 'none' : '';
        document.getElementById('aplusContentWrap').style.display = has ? '' : 'none';
        if (has) {
            document.getElementById('aplusPreview').innerHTML = sanitizeAplusHtml(html) || '<em class="text-muted">Description body is empty.</em>';
            document.getElementById('aplusSource').textContent = html;
            setAplusView('rendered');
        }
    }

    async function requestAplus(sku, { force = false, autoFetch = false } = {}) {
        const seq = ++aplusRequestSeq;
        const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken };
        let res;
        if (force || autoFetch) {
            res = await fetch('/product-description/shopify-aplus/fetch', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { ...headers, 'Content-Type': 'application/json' },
                body: JSON.stringify({ sku, force }),
            });
        } else {
            res = await fetch('/product-description/shopify-aplus?sku=' + encodeURIComponent(sku), { credentials: 'same-origin', headers });
        }
        const payload = await res.json().catch(() => ({}));
        if (seq !== aplusRequestSeq) return null;
        return { ok: res.ok && !!payload.success, payload };
    }

    async function openShopifyAplusModal(sku) {
        sku = String(sku || '').trim();
        const row = bySku.get(sku);
        if (!sku || !row) return;
        document.getElementById('aplusSku').value = sku;
        document.getElementById('aplusSkuLabel').textContent = sku;
        document.getElementById('aplusProductLabel').textContent = row.Parent || row.title150 || '';
        document.getElementById('aplusError').style.display = 'none';
        document.getElementById('aplusMeta').textContent = '';
        const badge = document.getElementById('aplusStatusBadge');
        badge.className = 'badge bg-secondary';
        badge.textContent = 'Loading';
        if (!shopifyAplusModal && window.bootstrap) shopifyAplusModal = new bootstrap.Modal(document.getElementById('shopifyAplusModal'));
        aplusCurrentHtml = '';
        if (aplusEditing) setAplusEditMode(false);
        if (shopifyAplusModal) shopifyAplusModal.show();

        const has = !!(row.shopify_aplus && row.shopify_aplus.has_content);
        // First open with nothing stored: fetch once automatically. Otherwise just show the stored copy.
        setAplusLoading(true, has ? 'Loading stored A+ content…' : 'Fetching A+ content (one time)…');
        try {
            const out = await requestAplus(sku, { autoFetch: !has });
            if (!out) return;
            const data = (out.payload && out.payload.data) || {};
            renderAplusData(data, out.payload.status);
            syncAplusRowState(sku, data);
            if (!out.ok) {
                const msg = out.payload.message || 'Could not load A+ content.';
                const errEl = document.getElementById('aplusError');
                errEl.textContent = msg;
                errEl.style.display = '';
                if (!has) toast('A+ fetch failed: ' + msg, false);
            } else if (!has && data.has_content) {
                toast('Fetched and stored A+ content for ' + sku + '.');
            }
        } catch (e) {
            renderAplusData({ error: e.message }, 'failed');
            toast('A+ load failed: ' + e.message, false);
        } finally {
            setAplusLoading(false);
        }
    }

    document.getElementById('aplusFetchBtn')?.addEventListener('click', async () => {
        const sku = document.getElementById('aplusSku').value;
        if (!sku) return;
        setAplusLoading(true, 'Fetching latest A+ content…');
        try {
            const out = await requestAplus(sku, { force: true });
            if (!out) return;
            const data = (out.payload && out.payload.data) || {};
            renderAplusData(data, out.payload.status);
            syncAplusRowState(sku, data);
            if (out.ok) toast(out.payload.message || 'A+ content fetched.');
            else {
                const msg = out.payload.message || 'Fetch failed';
                const errEl = document.getElementById('aplusError');
                errEl.textContent = msg;
                errEl.style.display = '';
                toast('A+ fetch failed: ' + msg, false);
            }
        } catch (e) {
            toast('A+ fetch failed: ' + e.message, false);
        } finally {
            setAplusLoading(false);
        }
    });

    // ── A+ edit mode (second TinyMCE instance; saves to our DB only) ─────
    let aplusEditor = null;
    let aplusEditorPromise = null;
    let aplusEditing = false;

    // Every different image in the A+ editor, in the order of the content.
    function aplusImageSources() {
        const body = aplusEditor ? aplusEditor.getBody() : null;
        if (!body) return [];
        const seen = [];
        body.querySelectorAll('img').forEach((img) => {
            const src = (img.getAttribute('src') || '').trim();
            if (src && seen.indexOf(src) === -1) seen.push(src);
        });
        return seen;
    }

    function refreshAplusImages() {
        const panel = document.getElementById('aplusImagesPanel');
        const list = document.getElementById('aplusImagesList');
        if (!panel || !list) return;
        const sources = aplusImageSources();
        panel.style.display = sources.length ? '' : 'none';
        document.getElementById('aplusImagesCount').textContent = String(sources.length);
        list.innerHTML = '';
        sources.forEach((src, i) => {
            const item = document.createElement('div');
            item.className = 'aplus-img-item';
            const img = document.createElement('img');
            img.src = src;
            img.alt = '';
            const num = document.createElement('span');
            num.className = 'aplus-img-num';
            num.textContent = String(i + 1);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'aplus-img-dl';
            btn.title = 'Download image ' + (i + 1);
            btn.innerHTML = '<i class="fas fa-download"></i>';
            btn.addEventListener('click', () => downloadAplusImage(src, i + 1, btn));
            item.appendChild(img);
            item.appendChild(num);
            item.appendChild(btn);
            list.appendChild(item);
        });
    }

    function saveBlobAs(blob, name) {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 10000);
    }

    // Images on other sites cannot be saved by the browser directly, so the server fetches them (Image Master download).
    async function downloadAplusImage(src, number, btn) {
        const sku = document.getElementById('aplusSku').value || 'image';
        if (btn) btn.disabled = true;
        try {
            if (/^data:/i.test(src)) {
                const blob = await (await fetch(src)).blob();
                const ext = (blob.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                saveBlobAs(blob, sku.replace(/[^A-Za-z0-9_\-]+/g, '_') + '_' + String(number).padStart(2, '0') + '.' + ext);
                return;
            }
            const absolute = new URL(src, window.location.href).href;
            const res = await fetch('/image-master/download?url=' + encodeURIComponent(absolute) + '&sku=' + encodeURIComponent(sku) + '&n=' + number, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (!res.ok) {
                const j = await res.json().catch(() => null);
                throw new Error((j && j.message) || ('HTTP ' + res.status));
            }
            const disposition = res.headers.get('Content-Disposition') || '';
            const match = disposition.match(/filename="?([^";]+)"?/i);
            saveBlobAs(await res.blob(), match ? match[1] : ('image_' + number + '.jpg'));
        } catch (e) {
            toast('Image download failed: ' + e.message, false);
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function ensureAplusEditor() {
        if (aplusEditor) return Promise.resolve(aplusEditor);
        if (typeof tinymce === 'undefined') return Promise.resolve(null);
        if (aplusEditorPromise) return aplusEditorPromise;
        aplusEditorPromise = tinymce.init({
            selector: '#aplusEditorHtml',
            license_key: 'gpl',
            height: 440,
            menubar: false,
            plugins: 'lists link image table code',
            toolbar: 'undo redo | blocks | bold italic | bullist numlist | table | link image | removeformat code',
            branding: false,
            promotion: false,
            convert_urls: false,
            content_style: 'img{max-width:100%;height:auto;} table{max-width:100%;border-collapse:collapse;} body{font-size:14px;}',
            setup: (editor) => {
                const count = () => {
                    const el = document.getElementById('aplusEditorCount');
                    if (el) el.textContent = stripHtmlToPlain(editor.getContent()).length + ' chars';
                };
                editor.on('init input change keyup SetContent Undo Redo', count);

                // A download icon for every image inside the content (list under the editor + a button on the selected image).
                let imagesTimer = null;
                editor.on('init input change keyup SetContent Undo Redo', () => {
                    clearTimeout(imagesTimer);
                    imagesTimer = setTimeout(refreshAplusImages, 250);
                });
                editor.ui.registry.addButton('aplusdownload', {
                    icon: 'download',
                    tooltip: 'Download this image',
                    onAction: () => {
                        const node = editor.selection.getNode();
                        if (!node || node.nodeName !== 'IMG') return;
                        const src = node.getAttribute('src') || '';
                        const at = aplusImageSources().indexOf(src);
                        downloadAplusImage(src, at >= 0 ? at + 1 : 1);
                    },
                });
                editor.ui.registry.addContextToolbar('aplusimagedownload', {
                    predicate: (node) => node.nodeName === 'IMG',
                    items: 'aplusdownload',
                    position: 'node',
                    scope: 'node',
                });
            },
        }).then((eds) => {
            aplusEditor = (eds && eds[0]) || (tinymce.get ? tinymce.get('aplusEditorHtml') : null);
            return aplusEditor;
        }).catch(() => null);
        return aplusEditorPromise;
    }

    function getAplusEditorContent() {
        if (aplusEditor) return aplusEditor.getContent();
        const el = document.getElementById('aplusEditorHtml');
        return el ? el.value : '';
    }

    function setAplusEditMode(on) {
        aplusEditing = on;
        const show = (id, visible) => { const el = document.getElementById(id); if (el) el.style.display = visible ? '' : 'none'; };
        show('aplusEditorWrap', on);
        show('aplusSaveBtn', on);
        show('aplusCancelEditBtn', on);
        show('aplusEditBtn', !on);
        show('aplusFetchBtn', !on);
        show('aplusCopyBtn', !on);
        if (on) {
            show('aplusContentWrap', false);
            show('aplusEmpty', false);
            document.getElementById('aplusError').style.display = 'none';
        } else {
            const has = aplusCurrentHtml.trim() !== '';
            show('aplusContentWrap', has);
            show('aplusEmpty', !has);
        }
    }

    document.getElementById('aplusEditBtn')?.addEventListener('click', () => {
        setAplusEditMode(true);
        ensureAplusEditor().then((ed) => {
            if (ed) ed.setContent(aplusCurrentHtml || '');
            else { const el = document.getElementById('aplusEditorHtml'); if (el) el.value = aplusCurrentHtml || ''; }
            const c = document.getElementById('aplusEditorCount');
            if (c) c.textContent = stripHtmlToPlain(aplusCurrentHtml).length + ' chars';
            refreshAplusImages();
        });
    });

    document.getElementById('aplusCancelEditBtn')?.addEventListener('click', () => setAplusEditMode(false));

    document.getElementById('aplusSaveBtn')?.addEventListener('click', async () => {
        const sku = document.getElementById('aplusSku').value;
        if (!sku) return;
        const html = getAplusEditorContent();
        if (!stripHtmlToPlain(html) && !/<img\b/i.test(html)) {
            if (!window.confirm('The A+ content is empty. Save and clear the stored A+ content for ' + sku + '?')) return;
        }
        setButtonLoading('aplusSaveBtn', true, 'Saving...');
        try {
            const res = await fetch('/product-description/shopify-aplus/save', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ sku, html }),
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.success) throw new Error(payload.message || 'Save failed');
            const data = payload.data || {};
            aplusRequestSeq++; // invalidate any in-flight load so it can't overwrite the saved copy
            renderAplusData(data, 'saved');
            syncAplusRowState(sku, data);
            setAplusEditMode(false);
            toast(payload.message || 'A+ content saved.');
        } catch (e) {
            toast('A+ save failed: ' + e.message, false);
        } finally {
            setButtonLoading('aplusSaveBtn', false);
        }
    });

    document.getElementById('shopifyAplusModal')?.addEventListener('hidden.bs.modal', () => {
        if (aplusEditing) setAplusEditMode(false);
    });

    document.getElementById('aplusViewRenderedBtn')?.addEventListener('click', () => setAplusView('rendered'));
    document.getElementById('aplusViewSourceBtn')?.addEventListener('click', () => setAplusView('source'));
    document.getElementById('aplusCopyBtn')?.addEventListener('click', () => {
        if (!aplusCurrentHtml.trim()) { toast('Nothing to copy', false); return; }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(aplusCurrentHtml).then(() => toast('A+ HTML copied')).catch(() => toast('Copy failed', false));
        } else {
            toast('Clipboard not available', false);
        }
    });

    async function pushSingleMarketplace(sku, mp, stackEl) {
        if (!marketplaceApiGuard(mp, LABELS[mp])) return;
        const row = bySku.get(String(sku));
        if (!row) return;
        const confirmed = await confirmMarketplacePush({ sku, marketplaces: [mp], mode: 'single' });
        if (!confirmed) return;
        const update = buildPushUpdate(sku, row, mp);
        if (!update.description) {
            toast('No text for this tier. Edit in the modal, Save all, then push from the marketplace tile.', false);
            openEditModal(sku);
            return;
        }
        let retryLabelTimer;
        let origStackHtml;
        if (stackEl) {
            origStackHtml = stackEl.innerHTML;
            stackEl.disabled = true;
            retryLabelTimer = setTimeout(() => {
                if (stackEl.disabled) stackEl.innerHTML = '<span class="small text-nowrap">Updating...</span>';
            }, 2000);
        }
        pushPayload(sku, [update], (ok) => {
            if (stackEl) {
                stackEl.innerHTML = origStackHtml || stackEl.innerHTML;
                const dot = stackEl.querySelector('.bp-mp-dot');
                if (dot) {
                    dot.classList.remove('pushed', 'failed');
                    dot.classList.add(ok ? 'pushed' : 'failed');
                }
                stackEl.title = `${LABELS[mp] || mp}. ${ok ? 'Pushed' : 'Push failed'}. Click to push.`;
                row.description_push_statuses = row.description_push_statuses || {};
                row.description_push_statuses[mp] = ok ? 'success' : 'failed';
                if (ok) {
                    row.descriptions = row.descriptions || {};
                    row.descriptions[mp] = update.description_html || update.description;
                }
            }
        }, false, null, () => {
            if (retryLabelTimer) clearTimeout(retryLabelTimer);
            if (stackEl) stackEl.disabled = false;
        });
    }

    function buildSkeletonRows(n) {
        let h = '';
        for (let r = 0; r < n; r++) {
            h += '<tr><td><div class="dm-skel-bar w-40"></div></td><td><div class="dm-skel-bar w-60"></div></td><td><div class="dm-skel-bar w-60"></div></td><td><div class="dm-skel-bar w-80"></div></td>';
            h += '<td><div class="dm-skel-bar w-40"></div></td><td><div class="dm-skel-bar w-80"></div></td><td><div class="dm-skel-bar w-60"></div></td><td><div class="dm-skel-bar w-60"></div></td><td><div class="dm-skel-bar w-40"></div></td></tr>';
        }
        return h;
    }

    function setLoadingUi(on) {
        const shell = document.getElementById('dmTableShell');
        const sk = document.getElementById('dmSkeleton');
        const body = document.getElementById('dmSkeletonBody');
        if (shell) shell.classList.toggle('is-loading', on);
        if (on && sk && body) {
            body.innerHTML = buildSkeletonRows(4);
            sk.style.display = 'block';
        } else if (sk) {
            sk.style.display = 'none';
        }
    }

    function loadData() {
        hideLoadError();
        const mySeq = ++descriptionMasterLoadSeq;

        setLoadingUi(true);
        const ctrl = new AbortController();
        const abortTimer = setTimeout(() => ctrl.abort(), 180000);

        fetch('/product-description-data', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: ctrl.signal,
        })
            .then(async (r) => {
                clearTimeout(abortTimer);
                const ct = r.headers.get('content-type') || '';
                if (!r.ok) {
                    let detail = '';
                    try {
                        detail = ct.includes('application/json') ? JSON.stringify(await r.json()) : (await r.text()).slice(0, 400);
                    } catch (e) { detail = r.statusText; }
                    throw new Error('HTTP ' + r.status + ': ' + detail);
                }
                if (!ct.includes('application/json')) {
                    throw new Error('Expected JSON: ' + (await r.text()).slice(0, 200));
                }
                return r.json();
            })
            .then((res) => {
                if (res.status === 500 && res.error) throw new Error(res.message || res.error);
                if (mySeq !== descriptionMasterLoadSeq) return;
                const raw = Array.isArray(res.data) ? res.data : [];
                tableData = raw.filter((i) => i && i.SKU);
                bySku.clear();
                tableData.forEach((r) => bySku.set(String(r.SKU), r));
                listMeta = res.meta || { total: tableData.length };
                setLoadingUi(false);
                if (parentPlayback) parentPlayback.rebuildParents();
                renderTable();
            })
            .catch((e) => {
                clearTimeout(abortTimer);
                setLoadingUi(false);
                if (e.name === 'AbortError' && mySeq !== descriptionMasterLoadSeq) {
                    return;
                }
                const msg = e.name === 'AbortError' ? 'Request timed out.' : (e.message || 'Error');
                console.error('Description Master: load failed', e);
                showLoadError(msg);
                toast('Failed to load: ' + msg, false);
                const tbody = document.getElementById('table-body');
                if (tbody) tbody.innerHTML = '<tr><td colspan="10" class="text-center text-danger py-3">Load failed. Retry or check console (F12).</td></tr>';
            });
    }

    // Client-side filter over the fully-loaded dataset (no server round-trip, no skeleton on search).
    function getFilteredData() {
        const qSku = (document.getElementById('skuSearchDm')?.value || '').trim().toLowerCase();
        const qText = (document.getElementById('previewSearchDm')?.value || '').trim().toLowerCase();
        let rows = tableData;
        if (navParent != null) {
            rows = rows.filter((r) => String(r.Parent || '') === String(navParent));
        }
        if (qSku) rows = rows.filter((r) => String(r.SKU || '').toLowerCase().includes(qSku));
        if (qText) {
            rows = rows.filter((r) => {
                const hay = [r.Parent, r.title150, r.description_1500, r.product_description, r.description_1000, r.description_800, r.description_600]
                    .map((x) => String(x || '').toLowerCase()).join(' ');
                return hay.includes(qText);
            });
        }
        return rows;
    }

    function renderTable() {
        const tbody = document.getElementById('table-body');
        bindTableBodyOnce();
        bindSelectAllOnce();
        const rows = getFilteredData();
        const total = listMeta.total != null ? listMeta.total : tableData.length;
        const badge = document.getElementById('rowCountBadge');
        if (badge) badge.textContent = total + ' products';
        const cnt = document.getElementById('skuCountDm');
        if (cnt) cnt.textContent = '(' + rows.length + ' shown)';
        updateSelectedCount();
        syncSelectAllHeader();
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted">No matching products</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(buildRowHtml).join('');
    }

    function scheduleSearch() {
        if (searchDebounce) clearTimeout(searchDebounce);
        searchDebounce = setTimeout(renderTable, 120);
    }

    function openEditModal(sku) {
        const row = bySku.get(String(sku));
        if (!row) return;
        if (!selectedSkus.has(String(sku))) {
            selectedSkus.add(String(sku));
            updateSelectedCount();
            document.querySelectorAll('.dm-row-sel').forEach((cb) => {
                if (cb.getAttribute('data-sku') === String(sku)) cb.checked = true;
            });
            syncSelectAllHeader();
        }
        bulkEditSkus = resolveBulkEditSkus(sku);
        const isBulk = bulkEditSkus.length > 1;

        document.getElementById('modalSku').value = sku;
        document.getElementById('modalSkuLabel').textContent = isBulk
            ? (bulkEditSkus.length + ' SKUs selected')
            : sku;
        document.getElementById('modalProductLabel').textContent = isBulk
            ? 'Bulk edit — same descriptions will be saved to every selected SKU'
            : (row.Parent || row.title150 || sku);

        const banner = document.getElementById('bulkEditBanner');
        const listWrap = document.getElementById('bulkSkuListWrap');
        const listEl = document.getElementById('bulkSkuList');
        const titleEl = document.getElementById('editModalTitle');
        const saveLabel = document.getElementById('modalSaveBtnLabel');
        if (isBulk) {
            banner.style.display = '';
            document.getElementById('bulkEditCount').textContent = String(bulkEditSkus.length);
            listWrap.style.display = '';
            listEl.textContent = bulkEditSkus.join(', ');
            titleEl.innerHTML = '<i class="fas fa-layer-group me-2"></i>Bulk Edit Descriptions';
            saveLabel.textContent = 'Save to ' + bulkEditSkus.length + ' SKUs';
        } else {
            banner.style.display = 'none';
            listWrap.style.display = 'none';
            listEl.textContent = '';
            titleEl.innerHTML = '<i class="fas fa-edit me-2"></i>Edit descriptions';
            saveLabel.textContent = 'Save all';
        }

        mpContent = {};
        ALL_MP.forEach((mp) => {
            mpContent[mp] = enforceMpContentLimit(mp, String((row.descriptions && row.descriptions[mp]) || ''));
        });
        buildMpTabs();
        activeMp = ALL_MP[0];
        document.getElementById('modalAiLoadingWrap')?.classList.add('d-none');
        if (!editModal) editModal = new bootstrap.Modal(document.getElementById('editDescModal'));
        editModal.show();
    }

    function buildMpTabs() {
        const wrap = document.getElementById('modalMpTabs');
        if (!wrap) return;
        wrap.innerHTML = ALL_MP.map((mp) => `<button type="button" class="btn btn-sm btn-outline-secondary mp-tab" data-mp="${esc(mp)}">${esc(LABELS[mp])}</button>`).join('');
    }

    // Switch the active marketplace tab. stashFirst=true saves the current editor content before switching.
    function selectMp(mp, stashFirst) {
        if (stashFirst && activeMp) stashActiveEditorContent();
        activeMp = mp;
        document.querySelectorAll('#modalMpTabs .mp-tab').forEach((b) => {
            const on = b.getAttribute('data-mp') === mp;
            b.classList.toggle('btn-primary', on);
            b.classList.toggle('btn-outline-secondary', !on);
        });
        const lbl = document.getElementById('modalActiveMpLabel');
        if (lbl) lbl.textContent = LABELS[mp] + ' — max ' + (LIMIT_LABELS[mp] || (LIMITS[mp] + ' plain-text characters'));
        const limited = enforceMpContentLimit(mp, mpContent[mp] || '');
        mpContent[mp] = limited;
        descEditorLastValid[mp] = limited;
        setDescEditorContent(limited);
    }

    // ── Rich HTML editor (TinyMCE) ───────────────────────────────────────
    let descEditor = null;
    let descEditorPromise = null;
    let mpContent = {};
    let activeMp = '';
    let descEditorLastValid = {};
    let descEditorEnforcing = false;

    // Bootstrap modals steal focus from TinyMCE dialogs (link/image/table); let TinyMCE keep it.
    document.addEventListener('focusin', (e) => {
        if (e.target.closest('.tox-tinymce-aux, .tox-dialog, .tox-tinymce') !== null) {
            e.stopImmediatePropagation();
        }
    });

    function getEditorPlainLength(content) {
        return stripHtmlToPlain(content).length;
    }

    function updateDescCharCounter() {
        const mp = activeMp;
        const el = document.getElementById('modalDescCharCount');
        if (!el || !mp) return;
        const lim = getCharLimitForMp(mp);
        const len = getEditorPlainLength(getDescEditorContent());
        if (lim >= 100000) {
            el.textContent = len + ' characters (Shopify/eBay: no hard platform limit)';
            el.classList.remove('at-limit');
            return;
        }
        el.textContent = len + ' / ' + lim + ' plain-text characters';
        el.classList.toggle('at-limit', len >= lim);
    }

    function stashActiveEditorContent() {
        if (!activeMp) return;
        const limited = enforceMpContentLimit(activeMp, getDescEditorContent());
        mpContent[activeMp] = limited;
        descEditorLastValid[activeMp] = limited;
    }

    function enforceEditorCharLimit() {
        if (!descEditor || descEditorEnforcing || !activeMp) return;
        const lim = getCharLimitForMp(activeMp);
        const content = descEditor.getContent();
        const len = getEditorPlainLength(content);
        if (len <= lim) {
            descEditorLastValid[activeMp] = content;
            mpContent[activeMp] = content;
            updateDescCharCounter();
            return;
        }
        descEditorEnforcing = true;
        const prev = descEditorLastValid[activeMp] ?? enforceMpContentLimit(activeMp, content);
        descEditor.setContent(prev);
        mpContent[activeMp] = prev;
        descEditorEnforcing = false;
        updateDescCharCounter();
    }

    function ensureDescEditor() {
        if (descEditor) return Promise.resolve(descEditor);
        if (typeof tinymce === 'undefined') return Promise.resolve(null);
        if (descEditorPromise) return descEditorPromise;
        descEditorPromise = tinymce.init({
            selector: '#modalDescHtml',
            license_key: 'gpl',
            height: 380,
            menubar: false,
            plugins: 'lists link image table code',
            toolbar: 'undo redo | blocks | bold italic | bullist numlist | table | link image | removeformat code',
            branding: false,
            promotion: false,
            convert_urls: false,
            content_style: 'img{max-width:100%;height:auto;} table{max-width:100%;border-collapse:collapse;} body{font-size:14px;}',
            setup: (editor) => {
                const guard = () => {
                    if (descEditorEnforcing) return;
                    enforceEditorCharLimit();
                };
                editor.on('init', () => {
                    if (activeMp) {
                        descEditorLastValid[activeMp] = editor.getContent();
                        updateDescCharCounter();
                    }
                });
                editor.on('input change keyup paste Undo Redo SetContent', guard);
                editor.on('PastePreProcess', (e) => {
                    const mp = activeMp;
                    if (!mp || descEditorEnforcing) return;
                    const lim = getCharLimitForMp(mp);
                    const currentLen = getEditorPlainLength(descEditorLastValid[mp] || editor.getContent());
                    const remaining = lim - currentLen;
                    if (remaining <= 0) {
                        e.content = '';
                        return;
                    }
                    const pastePlain = stripHtmlToPlain(e.content || '');
                    if (pastePlain.length > remaining) {
                        e.content = pastePlain.slice(0, remaining).replace(/\n/g, '<br>');
                    }
                });
            },
        }).then((eds) => {
            descEditor = (eds && eds[0]) || (tinymce.get ? tinymce.get('modalDescHtml') : null);
            return descEditor;
        }).catch(() => null);
        return descEditorPromise;
    }

    function setDescEditorContent(html) {
        const mp = activeMp;
        const limited = mp ? enforceMpContentLimit(mp, html || '') : String(html || '');
        if (mp) {
            mpContent[mp] = limited;
            descEditorLastValid[mp] = limited;
        }
        return ensureDescEditor().then((ed) => {
            descEditorEnforcing = true;
            if (ed) ed.setContent(limited);
            else { const el = document.getElementById('modalDescHtml'); if (el) el.value = limited; }
            descEditorEnforcing = false;
            updateDescCharCounter();
        });
    }

    function getDescEditorContent() {
        if (descEditor) return descEditor.getContent();
        const el = document.getElementById('modalDescHtml');
        return el ? el.value : '';
    }

    document.getElementById('editDescModal')?.addEventListener('shown.bs.modal', () => {
        ensureDescEditor().then(() => selectMp(activeMp || ALL_MP[0], false));
    });

    document.getElementById('modalMpTabs')?.addEventListener('click', (e) => {
        const tab = e.target.closest('.mp-tab');
        if (tab) selectMp(tab.getAttribute('data-mp'), true);
    });

    document.getElementById('modalFetchLiveBtn')?.addEventListener('click', runFetchLive);
    document.getElementById('modalFetchAplusBtn')?.addEventListener('click', runFetchAplusIntoEditor);
    document.getElementById('modalAiGenBtn')?.addEventListener('click', runAiGen);

    // Load the stored Shopify A+ content (fetching once if missing) into the ACTIVE marketplace's editor.
    async function runFetchAplusIntoEditor() {
        const sku = document.getElementById('modalSku')?.value || '';
        const mp = activeMp;
        if (!sku || !mp) return;
        const wrap = document.getElementById('modalAiLoadingWrap');
        const tierEl = document.getElementById('modalAiLoadingTier');
        if (wrap) wrap.classList.remove('d-none');
        if (tierEl) tierEl.textContent = 'Loading A+ content for ' + sku + '…';
        setButtonLoading('modalFetchAplusBtn', true, 'Fetching...');
        try {
            const row = bySku.get(String(sku));
            const has = !!(row && row.shopify_aplus && row.shopify_aplus.has_content);
            const out = await requestAplus(sku, { autoFetch: !has });
            if (!out) return;
            const data = (out.payload && out.payload.data) || {};
            syncAplusRowState(sku, data);
            const html = String(data.html || '');
            if (!out.ok || !html.trim()) {
                toast(out.payload.message || 'No A+ content available for this SKU.', false);
                return;
            }
            const limited = enforceMpContentLimit(mp, html);
            mpContent[mp] = limited;
            descEditorLastValid[mp] = limited;
            if (activeMp === mp) setDescEditorContent(limited);
            const truncated = stripHtmlToPlain(limited).length < stripHtmlToPlain(html).length;
            toast('A+ content loaded into ' + (LABELS[mp] || mp) + (truncated ? ' (truncated to ' + getCharLimitForMp(mp) + ' chars)' : '') + '. Review, then Save.');
        } catch (e) {
            toast('A+ fetch failed: ' + e.message, false);
        } finally {
            if (wrap) wrap.classList.add('d-none');
            setButtonLoading('modalFetchAplusBtn', false);
        }
    }

    function setButtonLoading(btnId, loading, textWhenLoading = 'Loading...') {
        const btn = document.getElementById(btnId);
        if (!btn) return;
        if (!btn.dataset.originalText) btn.dataset.originalText = btn.innerHTML;
        if (loading) {
            btn.classList.add('is-loading');
            btn.disabled = true;
            btn.innerHTML = `<i class="fas fa-spinner fa-spin me-1"></i>${esc(textWhenLoading)}`;
        } else {
            btn.classList.remove('is-loading');
            btn.disabled = false;
            btn.innerHTML = btn.dataset.originalText;
        }
    }

    // Fetch the ACTIVE marketplace's live description into the editor.
    function runFetchLive() {
        const sku = document.getElementById('modalSku')?.value || '';
        const mp = activeMp;
        if (!sku || !mp) return;
        const wrap = document.getElementById('modalAiLoadingWrap');
        const tierEl = document.getElementById('modalAiLoadingTier');
        if (wrap) wrap.classList.remove('d-none');
        if (tierEl) tierEl.textContent = 'Fetching live from ' + (LABELS[mp] || mp) + '…';
        setButtonLoading('modalFetchLiveBtn', true, 'Fetching...');
        fetch('/product-description/pull-marketplace', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({ sku, marketplace: mp })
        })
            .then((r) => r.json())
            .then((res) => {
                if (res.success) {
                    const limited = enforceMpContentLimit(mp, String(res.description_html || res.description_plain || ''));
                    mpContent[mp] = limited;
                    descEditorLastValid[mp] = limited;
                    if (activeMp === mp) setDescEditorContent(limited);
                    toast(res.message || ('Fetched ' + (LABELS[mp] || mp)));
                } else {
                    toast(res.message || 'Fetch failed', false);
                }
            })
            .catch((e) => toast('Fetch failed: ' + e.message, false))
            .finally(() => {
                if (wrap) wrap.classList.add('d-none');
                setButtonLoading('modalFetchLiveBtn', false);
            });
    }

    // AI-generate a description for the ACTIVE marketplace at its tier length.
    function runAiGen() {
        const mp = activeMp;
        if (!mp) return;
        const name = document.getElementById('modalProductLabel').textContent || '';
        const tier = tierForMp(mp);
        const tmp = document.createElement('div');
        tmp.innerHTML = getDescEditorContent() || '';
        const current = (tmp.textContent || '').replace(/\s+/g, ' ').trim();
        const wrap = document.getElementById('modalAiLoadingWrap');
        const tierEl = document.getElementById('modalAiLoadingTier');
        if (wrap) wrap.classList.remove('d-none');
        if (tierEl) tierEl.textContent = 'Generating description for ' + (LABELS[mp] || mp) + ' (max ' + (LIMIT_LABELS[mp] || getCharLimitForMp(mp)) + ')…';
        setButtonLoading('modalAiGenBtn', true, 'Generating...');
        fetch('/product-description/generate', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({
                product_name: name,
                current_text: current,
                tier,
                max_chars: getCharLimitForMp(mp),
                marketplace: mp,
            })
        })
            .then((r) => r.json())
            .then((res) => {
                if (res.success && res.description) {
                    const limited = enforceMpContentLimit(mp, String(res.description));
                    mpContent[mp] = limited;
                    descEditorLastValid[mp] = limited;
                    if (activeMp === mp) setDescEditorContent(limited);
                    toast('AI description generated (' + stripHtmlToPlain(limited).length + ' chars)');
                } else toast(res.message || 'AI failed', false);
            })
            .catch((e) => toast('AI error: ' + e.message, false))
            .finally(() => {
                if (wrap) wrap.classList.add('d-none');
                setButtonLoading('modalAiGenBtn', false);
            });
    }

    function getCheckedSkusForPull() {
        return Array.from(selectedSkus).map((sku) => String(sku || '').trim()).filter(Boolean);
    }

    function shopifyPullHeaders(includeJsonContentType = true) {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || csrfToken;
        const headers = {
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
        };
        if (includeJsonContentType) headers['Content-Type'] = 'application/json';
        return headers;
    }

    function appendShopifyPullLog(message, ok = true) {
        const log = document.getElementById('shopifyPullLog');
        if (!log) return;
        const line = document.createElement('div');
        line.className = ok ? 'text-success' : 'text-danger';
        line.textContent = message;
        log.appendChild(line);
        log.scrollTop = log.scrollHeight;
    }

    function setShopifyPullProgress(done, total, text) {
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;
        const bar = document.getElementById('shopifyPullProgress');
        const status = document.getElementById('shopifyPullStatus');
        if (bar) bar.style.width = pct + '%';
        if (status) status.textContent = text || (done + '/' + total);
    }

    function isShopifyPullActive(status) {
        return ['running', 'paused', 'stopping'].includes(String(status || ''));
    }

    function renderShopifyPullJob(job) {
        job = job || {};
        const status = job.status || 'idle';
        const done = (job.current_index || 0);
        const total = job.total || 0;
        const pullBtn = document.getElementById('startShopifyPullBtn');
        const pauseBtn = document.getElementById('pauseShopifyPullBtn');
        const resumeBtn = document.getElementById('resumeShopifyPullBtn');
        const stopBtn = document.getElementById('stopShopifyPullBtn');
        const active = isShopifyPullActive(status);
        if (pullBtn) pullBtn.style.display = active ? 'none' : '';
        if (pauseBtn) pauseBtn.style.display = status === 'running' ? '' : 'none';
        if (resumeBtn) resumeBtn.style.display = status === 'paused' ? '' : 'none';
        if (stopBtn) stopBtn.style.display = active ? '' : 'none';
        let statusText = job.last_message || status;
        if (shopifyPullChunkMeta.chunkCount > 1) {
            statusText = `Chunk ${shopifyPullChunkMeta.chunkIndex}/${shopifyPullChunkMeta.chunkCount}: ${statusText}`;
        }
        setShopifyPullProgress(done, total, statusText);
        const log = document.getElementById('shopifyPullLog');
        if (log && Array.isArray(job.messages)) {
            log.innerHTML = '';
            job.messages.forEach((m) => appendShopifyPullLog((m.time ? '[' + m.time + '] ' : '') + (m.message || ''), !!m.ok));
        }
    }

    function clearShopifyPullChunkQueue(cancelled = false) {
        shopifyPullChunkQueue = [];
        if (cancelled) shopifyPullChunkMeta.cancelled = true;
    }

    function chunkArray(list, size) {
        const out = [];
        for (let i = 0; i < list.length; i += size) out.push(list.slice(i, i + size));
        return out;
    }

    async function fetchShopifyPullStatus() {
        const res = await fetch('/product-description/shopify-pull/status', {
            credentials: 'same-origin',
            headers: shopifyPullHeaders(false),
        });
        const payload = await res.json().catch(() => ({}));
        if (res.status === 401 || res.status === 419) {
            throw new Error(payload.message || 'Unauthenticated. Refresh the page and try again.');
        }
        if (!res.ok || !payload.success) throw new Error(payload.message || 'Unable to load Shopify pull status');
        return payload.job || {};
    }

    async function maybeStartNextShopifyPullChunk(finishedJob) {
        if (shopifyPullAdvancingChunk) return;
        if (shopifyPullChunkMeta.cancelled) {
            clearShopifyPullChunkQueue();
            return;
        }
        if (!shopifyPullChunkQueue.length) {
            if (shopifyPullChunkMeta.chunkCount > 1 && finishedJob) {
                const ok = shopifyPullChunkMeta.ok + Number(finishedJob.ok_count || 0);
                const fail = shopifyPullChunkMeta.fail + Number(finishedJob.fail_count || 0);
                const chunksDone = shopifyPullChunkMeta.chunkCount;
                shopifyPullChunkMeta.chunkCount = 0;
                toast(`Shopify pull finished all chunks: ${ok} ok, ${fail} failed`, fail === 0);
                appendShopifyPullLog(`All ${chunksDone} chunk(s) finished: ${ok} ok, ${fail} failed.`, fail === 0);
            }
            return;
        }

        shopifyPullAdvancingChunk = true;
        try {
            if (finishedJob) {
                shopifyPullChunkMeta.ok += Number(finishedJob.ok_count || 0);
                shopifyPullChunkMeta.fail += Number(finishedJob.fail_count || 0);
            }
            const nextChunk = shopifyPullChunkQueue.shift();
            shopifyPullChunkMeta.chunkIndex += 1;
            const label = `chunk ${shopifyPullChunkMeta.chunkIndex}/${shopifyPullChunkMeta.chunkCount} (${nextChunk.length} SKU(s))`;
            appendShopifyPullLog(`Starting ${label}…`, true);
            toast(`Starting Shopify pull ${label}…`);

            const res = await fetch('/product-description/shopify-pull/start', {
                method: 'POST',
                credentials: 'same-origin',
                headers: shopifyPullHeaders(),
                body: JSON.stringify({ skus: nextChunk }),
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.success) throw new Error(payload.message || 'Unable to start next pull chunk');
            renderShopifyPullJob(payload.job);
            startShopifyPullPolling();
        } catch (e) {
            appendShopifyPullLog('Next chunk failed to start: ' + e.message, false);
            toast('Shopify pull chunk failed: ' + e.message, false);
            clearShopifyPullChunkQueue(true);
        } finally {
            shopifyPullAdvancingChunk = false;
        }
    }

    async function pollShopifyPullStatus() {
        try {
            const job = await fetchShopifyPullStatus();
            shopifyPullStatusFailCount = 0;
            const wasActive = shopifyPullPollTimer !== null;
            const status = job.status || 'idle';
            renderShopifyPullJob(job);
            if (isShopifyPullActive(status)) {
                startShopifyPullPolling();
                return;
            }
            stopShopifyPullPolling();
            if (status === 'stopped') {
                clearShopifyPullChunkQueue(true);
                if (wasActive) loadData(currentPage);
                return;
            }
            if (status === 'completed') {
                const hadMoreChunks = shopifyPullChunkQueue.length > 0 && !shopifyPullChunkMeta.cancelled;
                await maybeStartNextShopifyPullChunk(job);
                if (wasActive && !hadMoreChunks) loadData(currentPage);
            }
        } catch (e) {
            shopifyPullStatusFailCount += 1;
            // Avoid flooding the log with the same auth/network error every 3s.
            if (shopifyPullStatusFailCount <= 2 || shopifyPullStatusFailCount % 10 === 0) {
                appendShopifyPullLog('Status check failed: ' + e.message, false);
            }
            if (String(e.message || '').toLowerCase().includes('unauthenticated') || String(e.message || '').includes('419')) {
                stopShopifyPullPolling();
                toast('Session expired. Refresh the page, then reopen Shopify Pull — the background job may still be running.', false);
            }
        }
    }

    function startShopifyPullPolling() {
        if (shopifyPullPollTimer !== null) return;
        shopifyPullPollTimer = window.setInterval(pollShopifyPullStatus, 3000);
    }

    function stopShopifyPullPolling() {
        if (shopifyPullPollTimer === null) return;
        window.clearInterval(shopifyPullPollTimer);
        shopifyPullPollTimer = null;
    }

    async function openShopifyPullModal(skus = null) {
        const checked = Array.isArray(skus) && skus.length
            ? skus.map((sku) => String(sku || '').trim()).filter(Boolean)
            : getCheckedSkusForPull();
        if (!checked.length) {
            toast('Select at least one row (checkbox) before Shopify Pull.', false);
            return;
        }
        shopifyPullSelectedSkus = checked;
        const scope = document.getElementById('shopifyPullScopeText');
        if (scope) {
            const preview = checked.slice(0, 12).join(', ');
            scope.textContent = checked.length === 1
                ? ('Scope: checked SKU ' + checked[0] + '.')
                : (`Scope: ${checked.length} checked SKU(s) — ${preview}${checked.length > 12 ? '…' : ''}. Pulled in chunks of ${SHOPIFY_PULL_CHUNK_SIZE}.`);
        }
        if (shopifyPullModal) shopifyPullModal.show();
        await pollShopifyPullStatus();
    }

    function confirmShopifyPull(scopeText) {
        const scope = document.getElementById('shopifyPullConfirmScope');
        if (scope) {
            scope.textContent = 'Do you want to pull descriptions from Shopify for ' + scopeText + '?';
        }
        return new Promise((resolve) => {
            shopifyPullConfirmResolver = resolve;
            if (shopifyPullConfirmModal) shopifyPullConfirmModal.show();
            else resolve(false);
        });
    }

    async function startShopifyPullJobForSkus(skus, options = {}) {
        skus = (skus || []).map((sku) => String(sku || '').trim()).filter(Boolean);
        if (!skus.length) {
            toast('No SKUs selected to pull from Shopify.', false);
            return false;
        }
        const chunks = chunkArray(skus, SHOPIFY_PULL_CHUNK_SIZE);
        const chunkNote = chunks.length > 1
            ? ` in ${chunks.length} chunks of up to ${SHOPIFY_PULL_CHUNK_SIZE}`
            : '';
        const scopeText = options.scopeText || (`${skus.length} SKU(s)${chunkNote}`);
        if (!await confirmShopifyPull(scopeText)) return false;

        shopifyPullChunkMeta = {
            totalSkus: skus.length,
            chunkIndex: 1,
            chunkCount: chunks.length,
            ok: 0,
            fail: 0,
            cancelled: false,
        };
        shopifyPullChunkQueue = chunks.slice(1);
        shopifyPullStatusFailCount = 0;
        const firstChunk = chunks[0];

        try {
            const res = await fetch('/product-description/shopify-pull/start', {
                method: 'POST',
                credentials: 'same-origin',
                headers: shopifyPullHeaders(),
                body: JSON.stringify({ skus: firstChunk }),
            });
            const payload = await res.json().catch(() => ({}));
            if (res.status === 401 || res.status === 419) {
                throw new Error(payload.message || 'Unauthenticated. Refresh the page and try again.');
            }
            if (!res.ok || !payload.success) throw new Error(payload.message || 'Unable to start Shopify pull');
            renderShopifyPullJob(payload.job);
            startShopifyPullPolling();
            const startedMsg = chunks.length > 1
                ? `Background Shopify pull started (chunk 1/${chunks.length}, ${firstChunk.length} SKU(s)). Remaining chunks start automatically.`
                : (options.successMessage || payload.message || 'Background Shopify pull started.');
            if (chunks.length > 1) {
                appendShopifyPullLog(`Queued ${chunks.length} chunk(s) for ${skus.length} SKU(s).`, true);
            }
            toast(startedMsg);
            return true;
        } catch (e) {
            clearShopifyPullChunkQueue(true);
            toast('Shopify pull start failed: ' + e.message, false);
            if (String(e.message || '').includes('already')) pollShopifyPullStatus();
            return false;
        }
    }

    async function startShopifyPullToLocal() {
        const skus = (Array.isArray(shopifyPullSelectedSkus) && shopifyPullSelectedSkus.length)
            ? shopifyPullSelectedSkus.slice()
            : getCheckedSkusForPull();
        if (!skus.length) {
            toast('Select at least one row (checkbox) before Shopify Pull.', false);
            return;
        }
        const scopeText = skus.length === 1 ? ('checked SKU ' + skus[0]) : (skus.length + ' checked SKU(s)');
        await startShopifyPullJobForSkus(skus, { scopeText });
    }

    async function controlShopifyPull(action) {
        try {
            if (action === 'stop') clearShopifyPullChunkQueue(true);
            const res = await fetch('/product-description/shopify-pull/' + action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: shopifyPullHeaders(),
                body: JSON.stringify({}),
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.success) throw new Error(payload.message || ('Unable to ' + action + ' Shopify pull'));
            renderShopifyPullJob(payload.job);
            if (isShopifyPullActive((payload.job || {}).status || 'idle')) startShopifyPullPolling();
            toast('Shopify pull ' + action + ' requested.');
        } catch (e) {
            toast('Shopify pull ' + action + ' failed: ' + e.message, false);
        }
    }

    async function saveDescriptionsForSku(sku) {
        const targets = ALL_MP.filter((mp) => stripHtmlToPlain(mpContent[mp] || '').length > 0);
        if (!targets.length) {
            return { ok: 0, fail: 0, failed: [], skipped: true };
        }
        const tasks = targets.map((mp) => fetch('/product-description/save-marketplace', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({ sku, marketplace: mp, description: enforceMpContentLimit(mp, mpContent[mp]) })
        }).then((r) => r.json()).then((res) => ({ mp, ok: !!res.success, stored: storedDescriptionFromSaveResponse(res, mpContent[mp]) })).catch(() => ({ mp, ok: false, stored: '' })));
        const results = await Promise.all(tasks);
        const failed = results.filter((x) => !x.ok).map((x) => LABELS[x.mp] || x.mp);
        const row = bySku.get(String(sku));
        if (row) {
            row.descriptions = row.descriptions || {};
            results.filter((x) => x.ok).forEach(({ mp, stored }) => {
                row.descriptions[mp] = stored || mpContent[mp];
            });
        }
        return { ok: results.filter((x) => x.ok).length, fail: failed.length, failed, skipped: false };
    }

    // Save all marketplaces' edited descriptions to their metrics (no push).
    document.getElementById('modalSavePmBtn')?.addEventListener('click', async () => {
        stashActiveEditorContent();
        const skus = bulkEditSkus.length
            ? bulkEditSkus.slice()
            : [document.getElementById('modalSku').value].filter(Boolean);
        if (!skus.length) {
            toast('No SKUs to save', false);
            return;
        }
        if (!ALL_MP.some((mp) => stripHtmlToPlain(mpContent[mp] || '').length > 0)) {
            toast('Nothing to save — add text on at least one marketplace tab.', false);
            return;
        }
        setButtonLoading('modalSavePmBtn', true, 'Saving...');
        let totalOk = 0;
        let totalFail = 0;
        const allFailed = [];
        try {
            for (const sku of skus) {
                const result = await saveDescriptionsForSku(sku);
                if (result.skipped) continue;
                totalOk += result.ok;
                totalFail += result.fail;
                if (result.failed.length) allFailed.push(...result.failed);
            }
            renderTable();
            if (skus.length === 1) {
                if (allFailed.length) toast('Saved, but failed: ' + [...new Set(allFailed)].join(', '), false);
                else toast('Saved descriptions for ' + totalOk + ' marketplace(s).');
            } else {
                toast(
                    'Bulk save: ' + skus.length + ' SKU(s)' + (totalFail ? ', some marketplace saves failed' : ' updated'),
                    totalFail ? false : true
                );
            }
        } catch (e) {
            toast('Save failed: ' + e.message, false);
        } finally {
            setButtonLoading('modalSavePmBtn', false);
        }
    });

    /** Appends per-marketplace attempt details when the server used automatic retries. */
    function summarizeMarketplacePushRetries(results) {
        if (!results || typeof results !== 'object') return '';
        const parts = [];
        Object.keys(results).forEach((mp) => {
            const r = results[mp];
            if (!r || typeof r !== 'object') return;
            const label = LABELS[mp] || mp;
            const att = r.attempts != null ? r.attempts : 1;
            if (r.success && r.retried) parts.push(`${label}: ok after ${att} attempts`);
            else if (!r.success && att > 1) parts.push(`${label}: failed after ${att} attempts`);
        });
        return parts.length ? parts.join(' · ') : '';
    }

    /**
     * @param {string|null} loadingBtnId — optional main push button id: disabled for whole request; shows "Retrying..." after 2s while waiting (server may retry).
     */
    function pushPayload(sku, updates, done, doneOnlyOnSuccess, loadingBtnId, onFinally) {
        const updateMps = Array.isArray(updates) ? updates.map((u) => u.marketplace) : [];
        if (!confirmEbay3Push(updateMps)) {
            if (typeof done === 'function') done(false);
            if (typeof onFinally === 'function') onFinally();
            return;
        }
        let retryLabelTimer;
        if (loadingBtnId) {
            retryLabelTimer = setTimeout(() => {
                setButtonLoading(loadingBtnId, true, 'Retrying...');
            }, 2000);
        }
        fetch('/product-description/update', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({ sku, updates })
        })
            .then((r) => r.json())
            .then((res) => {
                const detail = summarizeMarketplacePushRetries(res.results);
                const row = bySku.get(String(sku));
                if (row) {
                    row.description_push_statuses = row.description_push_statuses || {};
                    updates.forEach((u) => {
                        const rmp = res.results && (res.results[u.marketplace] || res.results[String(u.marketplace).toLowerCase()]);
                        const ok = !!(rmp && rmp.success);
                        row.description_push_statuses[u.marketplace] = ok ? 'success' : 'failed';
                        if (ok) {
                            if (!row.descriptions) row.descriptions = {};
                            if (u.description_html) {
                                row.descriptions[u.marketplace] = u.description_html;
                            }
                            if (u.marketplace === 'shopify_main' || u.marketplace === 'shopify_pls') {
                                row.description_1000 = u.description;
                            }
                            if (u.marketplace === 'amazon') {
                                row.description_1500 = u.description;
                                row.product_description = u.description;
                            }
                        }
                    });
                }
                if (res.success) {
                    toast((res.message || 'Pushed') + (detail ? ' — ' + detail : ''));
                    renderTable();
                    if (typeof done === 'function') done(true);
                } else {
                    const failMsg = (res.message || 'Push failed') + (detail ? ' — ' + detail : '');
                    toast(failMsg, false);
                    renderTable();
                    if (typeof done === 'function') done(false);
                }
            })
            .catch((e) => {
                toast('Push failed: ' + e.message, false);
                if (typeof done === 'function') done(false);
            })
            .finally(() => {
                if (retryLabelTimer) clearTimeout(retryLabelTimer);
                if (loadingBtnId) setButtonLoading(loadingBtnId, false);
                if (typeof onFinally === 'function') onFinally();
            });
    }

    document.getElementById('pushSelectedBtn')?.addEventListener('click', async () => {
        const confirmed = await confirmMarketplacePush({ mode: 'selected' });
        if (!confirmed) return;
        const pairs = [];
        document.querySelectorAll('.dm-sel-mp:checked').forEach((chk) => {
            const sku = chk.dataset.sku;
            const mp = chk.dataset.mp;
            const row = bySku.get(String(sku));
            const update = row ? buildPushUpdate(sku, row, mp) : null;
            if (!update || !update.description) return;
            pairs.push({ sku, mp, update });
        });
        if (!pairs.length) {
            toast('Select marketplace checkboxes for rows with PM text for that tier.', false);
            return;
        }
        const byS = {};
        pairs.forEach((p) => {
            if (!byS[p.sku]) byS[p.sku] = [];
            byS[p.sku].push(p.update);
        });
        const bulkBtn = document.getElementById('pushSelectedBtn');
        const bulkAllBtn = document.getElementById('pushAllBtn');
        const prevHtml = bulkBtn ? bulkBtn.innerHTML : '';
        let retryLabelTimer;
        if (bulkBtn) {
            bulkBtn.disabled = true;
            bulkBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Pushing...';
            if (bulkAllBtn) bulkAllBtn.disabled = true;
            retryLabelTimer = setTimeout(() => {
                if (bulkBtn && bulkBtn.disabled) bulkBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Retrying...';
            }, 2000);
        }
        try {
            for (const sku of Object.keys(byS)) {
                await new Promise((resolve) => pushPayload(sku, byS[sku], resolve));
            }
            toast('Bulk push finished');
        } finally {
            if (retryLabelTimer) clearTimeout(retryLabelTimer);
            if (bulkBtn) {
                bulkBtn.disabled = false;
                bulkBtn.innerHTML = prevHtml;
            }
            if (bulkAllBtn) bulkAllBtn.disabled = false;
        }
    });

    document.getElementById('pushAllBtn')?.addEventListener('click', async () => {
        const confirmed = await confirmMarketplacePush({ mode: 'all' });
        if (!confirmed) return;
        const tasks = [];
        tableData.forEach((row) => {
            const sku = String(row.SKU || '');
            ALL_MP.forEach((mp) => {
                if (typeof isMarketplaceApiConfigured === 'function' && !isMarketplaceApiConfigured(mp)) return;
                const update = buildPushUpdate(sku, row, mp);
                if (!update.description) return;
                tasks.push({ sku, mp, update });
            });
        });
        if (!tasks.length) { toast('No tier descriptions to push on this page.', false); return; }
        const bulkBtn = document.getElementById('pushAllBtn');
        const selBtn = document.getElementById('pushSelectedBtn');
        const prevHtml = bulkBtn ? bulkBtn.innerHTML : '';
        let retryLabelTimer;
        if (bulkBtn) {
            bulkBtn.disabled = true;
            bulkBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Pushing...';
            if (selBtn) selBtn.disabled = true;
            retryLabelTimer = setTimeout(() => {
                if (bulkBtn && bulkBtn.disabled) bulkBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Retrying...';
            }, 2000);
        }
        let i = 0;
        function next() {
            if (i >= tasks.length) {
                if (retryLabelTimer) clearTimeout(retryLabelTimer);
                if (bulkBtn) {
                    bulkBtn.disabled = false;
                    bulkBtn.innerHTML = prevHtml;
                }
                if (selBtn) selBtn.disabled = false;
                toast('Push ALL complete');
                renderTable();
                return;
            }
            const { sku, mp, update } = tasks[i++];
            pushPayload(sku, [update], next);
        }
        next();
    });

    document.getElementById('skuSearchDm')?.addEventListener('input', scheduleSearch);
    document.getElementById('previewSearchDm')?.addEventListener('input', scheduleSearch);
    document.getElementById('retryLoadBtn')?.addEventListener('click', () => loadData(currentPage));

    document.getElementById('exportBtn')?.addEventListener('click', () => {
        const rows = tableData.map((row) => {
            const o = {
                SKU: row.SKU,
                Product: row.Parent || '',
                description_1500: row.description_1500 || row.product_description || '',
                description_1000: row.description_1000 || '',
                description_800: row.description_800 || '',
                description_600: row.description_600 || '',
            };
            const d = row.descriptions || {};
            ALL_MP.forEach((mp) => { o[LABELS[mp]] = d[mp] || ''; });
            return o;
        });
        const ws = XLSX.utils.json_to_sheet(rows);
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Descriptions');
        XLSX.writeFile(wb, 'description_master_' + new Date().toISOString().slice(0, 10) + '.xlsx');
        toast('Exported ' + rows.length + ' rows');
    });

    document.getElementById('importBtn')?.addEventListener('click', () => document.getElementById('importFile').click());
    document.getElementById('importFile')?.addEventListener('change', (ev) => {
        const file = ev.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = (e) => {
            try {
                const data = new Uint8Array(e.target.result);
                const wb = XLSX.read(data, { type: 'array' });
                const sheet = wb.Sheets[wb.SheetNames[0]];
                const json = XLSX.utils.sheet_to_json(sheet);
                json.forEach((row) => {
                    const sku = row.SKU || row.sku;
                    if (!sku) return;
                    const payload = { sku };
                    if (row.description_1500 != null) payload.description_1500 = String(row.description_1500);
                    else if (row.PM_description != null) payload.description_1500 = String(row.PM_description);
                    else if (row.product_description != null) payload.product_description = String(row.product_description);
                    if (row.description_1000 != null) payload.description_1000 = String(row.description_1000);
                    if (row.description_800 != null) payload.description_800 = String(row.description_800);
                    if (row.description_600 != null) payload.description_600 = String(row.description_600);
                    if (Object.keys(payload).length > 1) {
                        fetch('/product-description/save', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                    }
                });
                toast('Import queued; reloading…');
                setTimeout(() => loadData(currentPage), 1500);
            } catch (err) { toast('Import failed', false); }
            ev.target.value = '';
        };
        reader.readAsArrayBuffer(file);
    });

    document.getElementById('marketplacePushConfirmBtn')?.addEventListener('click', () => {
        if (marketplacePushConfirmResolver) marketplacePushConfirmResolver(true);
        marketplacePushConfirmResolver = null;
        if (marketplacePushConfirmModal) marketplacePushConfirmModal.hide();
    });
    document.getElementById('marketplacePushConfirmModal')?.addEventListener('hidden.bs.modal', () => {
        if (marketplacePushConfirmResolver) marketplacePushConfirmResolver(false);
        marketplacePushConfirmResolver = null;
    });

    loadData(1);
    if (window.bootstrap) {
        marketplacePushConfirmModal = new bootstrap.Modal(document.getElementById('marketplacePushConfirmModal'));
        shopifyPullModal = new bootstrap.Modal(document.getElementById('shopifyPullModal'));
        shopifyPullConfirmModal = new bootstrap.Modal(document.getElementById('shopifyPullConfirmModal'));
    }

    document.getElementById('pullShopifyBtn')?.addEventListener('click', () => {
        const skus = getCheckedSkusForPull();
        if (!skus.length) {
            toast('Select at least one row (checkbox) before Shopify Pull.', false);
            return;
        }
        openShopifyPullModal(skus);
    });
    document.getElementById('startShopifyPullBtn')?.addEventListener('click', startShopifyPullToLocal);
    document.getElementById('pauseShopifyPullBtn')?.addEventListener('click', () => controlShopifyPull('pause'));
    document.getElementById('resumeShopifyPullBtn')?.addEventListener('click', () => controlShopifyPull('resume'));
    document.getElementById('stopShopifyPullBtn')?.addEventListener('click', () => controlShopifyPull('stop'));
    document.getElementById('shopifyPullConfirmBtn')?.addEventListener('click', () => {
        if (shopifyPullConfirmResolver) shopifyPullConfirmResolver(true);
        shopifyPullConfirmResolver = null;
        if (shopifyPullConfirmModal) shopifyPullConfirmModal.hide();
    });
    document.getElementById('shopifyPullConfirmModal')?.addEventListener('hidden.bs.modal', () => {
        if (shopifyPullConfirmResolver) shopifyPullConfirmResolver(false);
        shopifyPullConfirmResolver = null;
    });

    parentPlayback = window.ParentPlayback.create({
        getAllData: function () { return tableData; },
        applyFilter: function (parent) {
            navParent = parent;
            renderTable();
        },
    });

    pollShopifyPullStatus();
});
    </script>
@endsection
