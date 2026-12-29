@extends('layouts.vertical', ['title' => 'Videos Master', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
<link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">

    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
        
        /* Vertical Column Headers - Same as Hero Images Master */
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
        
        .tabulator .tabulator-header .tabulator-col {
            height: 100px !important;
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

        /* Video Link Icon Styling */
        .video-link-icon {
            display: inline-block;
            color: #17a2b8;
            font-size: 24px;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .video-link-icon:hover {
            color: #138496;
            transform: scale(1.15);
        }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
            margin: 0 2px;
        }

        .edit-btn {
            background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);
            color: white;
        }

        .edit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(255, 193, 7, 0.3);
        }

        #rainbow-loader {
            display: none;
            text-align: center;
            padding: 40px;
        }

        .rainbow-loader .loading-text {
            margin-top: 20px;
            font-weight: bold;
            color: #2c6ed5;
        }

        .modal-header-gradient {
            background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%);
            border-bottom: 4px solid #4D55E6;
            color: white;
        }

        .video-link {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: #0066cc;
            text-decoration: none;
        }

        .video-link:hover {
            text-decoration: underline;
        }

        .video-link-icon {
            color: #2c6ed5;
            font-size: 20px;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-block;
        }

        .video-link-icon:hover {
            color: #1a56b7;
            transform: scale(1.2);
        }

        .video-link-icon i {
            vertical-align: middle;
        }

        /* Video thumbnails in the table */
        .vm-thumb-wrap {
            position: relative;
            display: inline-block;
            line-height: 0;
        }

        .vm-thumb {
            display: block;
            width: 76px;
            height: 46px;
            object-fit: cover;
            border-radius: 4px;
            background: #1f2937;
            border: 1px solid #d1d5db;
        }

        .vm-thumb-empty {
            background: linear-gradient(135deg, #64748b 0%, #334155 100%);
            color: #e2e8f0;
            font-size: 10px;
            line-height: 46px;
            text-align: center;
            text-transform: capitalize;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
            padding: 0 4px;
        }

        .vm-play {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            pointer-events: none;
        }

        .vm-dl {
            position: absolute;
            right: 2px;
            bottom: 2px;
            width: 18px;
            height: 18px;
            line-height: 18px;
            text-align: center;
            font-size: 10px;
            color: #fff;
            background: rgba(0, 0, 0, 0.6);
            border-radius: 3px;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .vm-dl:hover {
            background: rgba(37, 99, 235, 0.9);
            color: #fff;
        }
    </style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.shared/page-title', [
        'page_title' => 'Videos Master',
        'sub_title' => 'Manage Product Videos',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h4 class="card-title mb-0">Videos Master</h4>
                    <div class="btn-group">
                        <button id="bulkPushBtn" class="btn btn-sm btn-warning" disabled title="Push the videos of the ticked SKUs to the marketplaces">
                            <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" style="vertical-align:-2px;"><path d="M7 18a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 9.5 4.25 4.25 0 0 1 17.5 18H13m-1-6v9m0-9l-3 3m3-3l3 3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Push selected <span id="bulkPushCount"></span>
                        </button>
                        <button id="addVideoBtn" class="btn btn-sm btn-success">
                            <i class="fas fa-plus"></i> Add
                        </button>
                        <button id="importBtn" class="btn btn-sm btn-info">
                            <i class="fas fa-upload"></i> Import
                        </button>
                        <button id="exportBtn" class="btn btn-sm btn-primary">
                            <i class="fas fa-download"></i> Export
                        </button>
                        <input type="file" id="importFile" accept=".csv,.xlsx,.xls" style="display: none;">
                    </div>
                </div>
                
                <div class="card-body" style="padding: 0;">
                    <div id="videos-table-wrapper" style="height: calc(100vh - 200px); display: flex; flex-direction: column;">
                        <!-- Search Bar -->
                        <div class="p-2 bg-light border-bottom">
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <input type="text" id="general-search" class="form-control form-control-sm" placeholder="Search all columns...">
                                </div>
                                <div class="col-md-3">
                                    <input type="text" id="parentSearch" class="form-control form-control-sm" placeholder="Search Parent... (0)">
                                </div>
                                <div class="col-md-3">
                                    <input type="text" id="skuSearch" class="form-control form-control-sm" placeholder="Search SKU... (0)">
                                </div>
                                <div class="col-md-2">
                                    <select id="filterVideos" class="form-control form-control-sm">
                                        <option value="all">All Videos</option>
                                        <option value="missing">Missing Only</option>
                                    </select>
                                </div>
                            </div>
                            <!-- Missing Counts -->
                            <div class="mt-2">
                                <small class="text-muted">
                                    <strong>Missing:</strong>
                                    PO: <span id="productOverviewMissingCount" class="text-danger fw-bold">0</span> | 
                                    Shop: <span id="unboxingMissingCount" class="text-danger fw-bold">0</span> | 
                                    HowTo: <span id="howToMissingCount" class="text-danger fw-bold">0</span> | 
                                    Setup: <span id="setupMissingCount" class="text-danger fw-bold">0</span> | 
                                    TS: <span id="troubleshootingMissingCount" class="text-danger fw-bold">0</span> | 
                                    BS: <span id="brandStoryMissingCount" class="text-danger fw-bold">0</span> | 
                                    PB: <span id="productBenefitsMissingCount" class="text-danger fw-bold">0</span> | 
                                    PWV: <span id="warehouseMissingCount" class="text-danger fw-bold">0</span>
                                </small>
                                <button type="button" id="videoCatToggle" class="btn btn-sm btn-outline-secondary py-0 px-2 ms-2" style="font-size:12px;">
                                    <i class="fas fa-layer-group"></i> By category
                                </button>
                            </div>
                            <div id="videoCatPanel" class="mt-2" style="display:none; max-height:320px; overflow:auto;">
                                <table class="table table-sm table-bordered mb-0" style="font-size:12px;">
                                    <thead class="table-light" style="position:sticky; top:0;">
                                        <tr>
                                            <th>Category</th>
                                            <th class="text-end">SKUs</th>
                                            <th class="text-end">PO</th>
                                            <th class="text-end">Shop</th>
                                            <th class="text-end">HowTo</th>
                                            <th class="text-end">Setup</th>
                                            <th class="text-end">TS</th>
                                            <th class="text-end">BS</th>
                                            <th class="text-end">PB</th>
                                            <th class="text-end">PWV</th>
                                            <th class="text-end">Total missing</th>
                                        </tr>
                                    </thead>
                                    <tbody id="videoCatBody"></tbody>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Table -->
                        <div id="videos-master-table" style="flex: 1;"></div>
                    </div>
                </div>

                    <div id="rainbow-loader" class="rainbow-loader">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <div class="loading-text">Loading Videos Data...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Videos Modal -->
    <div class="modal fade" id="videoModal" tabindex="-1" aria-labelledby="videoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title" id="videoModalLabel">
                        <i class="fas fa-video me-2"></i><span id="modalTitle">Add Videos</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="videoForm">
                        <input type="hidden" id="editSku" name="sku">
                        
                        <div class="mb-3">
                            <label for="selectSku" class="form-label">Select SKU <span class="text-danger">*</span></label>
                            <select class="form-select" id="selectSku" name="sku" required>
                                <option value="">Choose SKU...</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_product_overview" class="form-label">Product Overview</label>
                            <input type="url" class="form-control" id="video_product_overview" name="video_product_overview" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_product_overview_status" name="video_product_overview_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_unboxing" class="form-label">Shoppable Videos</label>
                            <input type="url" class="form-control" id="video_unboxing" name="video_unboxing" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_unboxing_status" name="video_unboxing_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_how_to" class="form-label">How To</label>
                            <input type="url" class="form-control" id="video_how_to" name="video_how_to" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_how_to_status" name="video_how_to_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_setup" class="form-label">Setup</label>
                            <input type="url" class="form-control" id="video_setup" name="video_setup" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_setup_status" name="video_setup_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_troubleshooting" class="form-label">Troubleshooting</label>
                            <input type="url" class="form-control" id="video_troubleshooting" name="video_troubleshooting" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_troubleshooting_status" name="video_troubleshooting_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_brand_story" class="form-label">Brand Story</label>
                            <input type="url" class="form-control" id="video_brand_story" name="video_brand_story" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_brand_story_status" name="video_brand_story_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_product_benefits" class="form-label">Product Benefits</label>
                            <input type="url" class="form-control" id="video_product_benefits" name="video_product_benefits" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_product_benefits_status" name="video_product_benefits_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="video_warehouse" class="form-label">PWV</label>
                            <input type="url" class="form-control" id="video_warehouse" name="video_warehouse" placeholder="https://">
                            <select class="form-select form-select-sm mt-1" id="video_warehouse_status" name="video_warehouse_status">
                                <option value="">-- Status --</option>
                                <option value="N/R">N/R</option>
                                <option value="Done/Uploaded">Done/Uploaded</option>
                                <option value="Assigned">Assigned</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveVideoBtn">
                        <i class="fas fa-save"></i> Save
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Push the videos of one SKU to the marketplaces (same flow as Image Master). --}}
    <div class="modal fade" id="videoPushModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header modal-header-gradient">
                    <h5 class="modal-title text-white">Push videos to marketplaces &mdash; <span id="vpSkuLabel"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="vpBulkList" class="small text-muted border rounded p-2 mb-3" style="display:none; max-height:90px; overflow:auto;"></div>

                    <div id="vpNoVideos" class="alert alert-warning py-2 small" style="display:none;">
                        No video is saved for this SKU yet, so there is nothing to push. Close this window, click <strong>Edit</strong> on the row, upload a video or paste its link, save, then push.
                    </div>

                    <div class="fw-semibold small mb-1">1. Videos to push <span class="text-muted fw-normal">(checked ones are sent, in this order)</span></div>
                    <div id="vpVideos" class="d-flex flex-wrap gap-2 mb-3"></div>

                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                        <div class="fw-semibold small">2. Marketplaces</div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm py-0" id="vpSelectConfigured">Select all with API</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0" id="vpClearMp">Clear</button>
                        </div>
                    </div>
                    <div id="vpMarketplaces" class="border rounded p-2 mb-3" style="background:#f8fafc;"></div>

                    <div class="fw-semibold small mb-1">3. Existing marketplace videos</div>
                    <div class="d-flex gap-3 flex-wrap mb-2">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="vpMode" id="vpModeReplace" value="replace" checked>
                            <label class="form-check-label" for="vpModeReplace"><strong>Replace</strong> &mdash; remove existing, use only the checked videos</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="vpMode" id="vpModeAdd" value="add">
                            <label class="form-check-label" for="vpModeAdd"><strong>Add</strong> &mdash; keep existing, append the checked videos</label>
                        </div>
                    </div>
                    <div class="small text-muted mb-2" id="vpAddHint" style="display:none;">Shopify Main, Shopify PLS and Reverb append to the videos on the listing. The other marketplaces get the videos last pushed from this app plus the checked ones (duplicates removed, marketplace video limit applies).</div>
                    <div class="small text-muted mb-3">Marketplaces need a direct video file. Uploaded videos work; a Dropbox, Drive or YouTube page link may be refused by the marketplace.</div>

                    <div id="vpProgress" class="alert alert-info py-2 px-3 mb-0" style="display:none; word-break:break-word;">
                        <div class="d-flex align-items-center gap-2">
                            <div class="spinner-border spinner-border-sm" id="vpSpinner" role="status"></div>
                            <strong id="vpProgressTitle">Queued&hellip;</strong>
                        </div>
                        <div class="progress my-2" style="height:14px;">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-info" id="vpProgressBar" style="width:100%">Queued&hellip;</div>
                        </div>
                        <div id="vpProgressLog" class="small font-monospace" style="max-height:260px; overflow:auto; white-space:pre-wrap;"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <span class="me-auto small text-muted"><span id="vpSkuCount">0</span> SKU(s) &middot; <span id="vpVideoCount">0</span> video(s) &middot; <span id="vpMpCount">0</span> marketplace(s)</span>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="vpPushBtn">Push</button>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        @verbatim
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        let tableData = [];
        let videoModal;
        let table; // Tabulator instance
        let editButtonsSetup = false;

        // Copy to clipboard function
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                showToast(`SKU "${text}" copied to clipboard!`, 'success');
            }).catch(err => {
                console.error('Failed to copy:', err);
                alert('Failed to copy SKU');
            });
        }

        // Toast notification function
        function showToast(message, type = 'info') {
            // Simple alert for now - can be enhanced with Bootstrap toast
            console.log(`[${type.toUpperCase()}] ${message}`);
        }

        document.addEventListener('DOMContentLoaded', function() {
            videoModal = new bootstrap.Modal(document.getElementById('videoModal'));
            initializeTabulator();
            setupSearchHandlers();
            setupButtonHandlers();
            setupEditButtons();
            setupVideoUploads();
        });

        // ---- Upload / download of video files -------------------------------------------------
        const VIDEO_UPLOAD_FIELDS = {
            video_product_overview: 'Product Overview',
            video_unboxing: 'Shoppable Videos',
            video_how_to: 'How To',
            video_setup: 'Setup',
            video_troubleshooting: 'Troubleshooting',
            video_brand_story: 'Brand Story',
            video_product_benefits: 'Product Benefits',
            video_warehouse: 'PWV'
        };
        const VIDEO_EXTENSIONS = ['mp4', 'mov', 'm4v', 'webm', 'avi', 'mkv', 'wmv', 'mpg', 'mpeg'];
        let videoUploadRunning = false;

        // True when the saved link is a video uploaded to this server (not a Dropbox / YouTube link).
        function isUploadedVideo(url) {
            const path = String(url || '').trim().replace(/^https?:\/\/[^/]+/i, '');
            return /^\/?storage\/videos_master\//.test(path);
        }

        // Icons of the thumbnails are inline SVG so they do not depend on an icon font.
        const VM_PLAY_SVG = '<svg class="vm-play" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="rgba(0,0,0,.45)"/><path d="M9.5 7.5v9l7.5-4.5z" fill="#fff"/></svg>';
        const VM_DOWNLOAD_SVG = '<svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><path d="M12 3v11m0 0l-4-4m4 4l4-4M5 19h14" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';

        // Thumbnail of a video link. Where the browser can read a picture from the link (an uploaded file,
        // a direct video file, Dropbox, YouTube, Google Drive) it is shown; otherwise a tile with the site name.
        function videoThumbHtml(url) {
            const safe = escapeHtml(url);
            const frame = function (src) {
                return '<video class="vm-thumb" src="' + escapeHtml(src) + '#t=0.5" preload="metadata" muted playsinline></video>';
            };
            if (isUploadedVideo(url)) return frame(url);

            const youtube = url.match(/(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i);
            if (youtube) {
                return '<img class="vm-thumb" loading="lazy" src="https://img.youtube.com/vi/' + youtube[1] + '/mqdefault.jpg" alt="">';
            }

            const drive = url.match(/drive\.google\.com\/(?:file\/d\/|open\?id=|uc\?(?:.*&)?id=)([A-Za-z0-9_-]{10,})/i);
            if (drive) {
                return '<img class="vm-thumb" loading="lazy" referrerpolicy="no-referrer" src="https://drive.google.com/thumbnail?id=' + drive[1] + '&sz=w200" alt="">';
            }

            if (/dropbox\.com/i.test(url)) {
                const raw = url.replace(/^https?:\/\/(?:www\.)?dropbox\.com/i, 'https://dl.dropboxusercontent.com').replace(/([?&])dl=\d/, '$1raw=1');
                return frame(raw + (/[?&]raw=1/.test(raw) ? '' : (raw.indexOf('?') === -1 ? '?raw=1' : '&raw=1')));
            }

            if (/\.(mp4|mov|m4v|webm)(\?|#|$)/i.test(url)) return frame(url);

            let host = '';
            try { host = new URL(url).hostname.replace(/^www\./, ''); } catch (e) { host = ''; }
            return '<span class="vm-thumb vm-thumb-empty" title="' + safe + '">' + escapeHtml(host.split('.').slice(-2, -1)[0] || 'video') + '</span>';
        }

        // Column heads of the video columns show how many SKUs are still missing that video, in red.
        let videoMissingTotals = {};
        function videoHeadHtml(label, key) {
            const n = videoMissingTotals[key];
            return escapeHtml(label) + ' <span class="vm-miss" data-miss="' + key + '" style="color:#dc2626;font-weight:700;">' + (n === undefined ? '' : '(' + n + ')') + '</span>';
        }
        function refreshVideoHeadCounts() {
            document.querySelectorAll('#videos-master-table .vm-miss').forEach(function (el) {
                const n = videoMissingTotals[el.getAttribute('data-miss')];
                el.textContent = n === undefined ? '' : '(' + n + ')';
            });
        }

        function videoDownloadUrl(sku, field) {
            return '/videos-master/download?sku=' + encodeURIComponent(sku) + '&field=' + encodeURIComponent(field);
        }

        function modalVideoSku() {
            const selectSku = document.getElementById('selectSku');
            const editSku = document.getElementById('editSku');
            return editSku.value || ($(selectSku).hasClass('select2-hidden-accessible') ? $(selectSku).val() : selectSku.value) || '';
        }

        function refreshVideoDownloadButtons() {
            Object.keys(VIDEO_UPLOAD_FIELDS).forEach(function (field) {
                const input = document.getElementById(field);
                const btn = document.getElementById(field + '_downloadBtn');
                if (!input || !btn) return;
                btn.classList.toggle('d-none', !isUploadedVideo(input.value));
            });
        }

        function setupVideoUploads() {
            Object.keys(VIDEO_UPLOAD_FIELDS).forEach(function (field) {
                const input = document.getElementById(field);
                if (!input) return;
                const box = document.createElement('div');
                box.className = 'video-upload-box mt-1';
                box.innerHTML =
                    '<input type="file" class="d-none" accept="video/*" id="' + field + '_file">' +
                    '<button type="button" class="btn btn-sm btn-outline-primary" id="' + field + '_uploadBtn"><i class="fas fa-upload"></i> Upload video</button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-success d-none" id="' + field + '_downloadBtn"><i class="fas fa-download"></i> Download</button>' +
                    '<span class="small text-muted ms-2" id="' + field + '_uploadMsg"></span>' +
                    '<div class="progress mt-1 d-none" style="height:6px"><div class="progress-bar" id="' + field + '_progress" style="width:0%"></div></div>';
                input.insertAdjacentElement('afterend', box);

                const fileInput = document.getElementById(field + '_file');
                document.getElementById(field + '_uploadBtn').addEventListener('click', function () {
                    if (videoUploadRunning) return;
                    if (!modalVideoSku()) {
                        alert('Select the SKU first.');
                        return;
                    }
                    fileInput.click();
                });
                fileInput.addEventListener('change', function () {
                    const file = fileInput.files && fileInput.files[0];
                    fileInput.value = '';
                    if (file) uploadVideoFile(field, file);
                });
                document.getElementById(field + '_downloadBtn').addEventListener('click', function () {
                    const sku = modalVideoSku();
                    if (!sku) return;
                    window.location.href = videoDownloadUrl(sku, field);
                });
                input.addEventListener('input', refreshVideoDownloadButtons);
            });
        }

        function setVideoUploadBusy(busy) {
            videoUploadRunning = busy;
            Object.keys(VIDEO_UPLOAD_FIELDS).forEach(function (field) {
                const btn = document.getElementById(field + '_uploadBtn');
                if (btn) btn.disabled = busy;
            });
            const saveBtn = document.getElementById('saveVideoBtn');
            if (saveBtn) saveBtn.disabled = busy;
        }

        async function uploadVideoFile(field, file) {
            const sku = modalVideoSku();
            const msg = document.getElementById(field + '_uploadMsg');
            const bar = document.getElementById(field + '_progress');
            const barWrap = bar.parentElement;
            const extension = (file.name.split('.').pop() || '').toLowerCase();
            if (VIDEO_EXTENSIONS.indexOf(extension) === -1) {
                alert('Only video files can be uploaded (' + VIDEO_EXTENSIONS.join(', ') + ').');
                return;
            }
            setVideoUploadBusy(true);
            barWrap.classList.remove('d-none');
            bar.style.width = '0%';
            msg.className = 'small text-muted ms-2';
            msg.textContent = 'Starting...';
            try {
                const infoRes = await fetch('/videos-master/upload-info', { headers: { 'Accept': 'application/json' } });
                const info = await infoRes.json();
                if (!info.success) throw new Error('Could not start the upload.');
                if (file.size > info.max_bytes) throw new Error('The video is bigger than ' + Math.round(info.max_bytes / 1048576) + ' MB.');
                const chunkSize = info.chunk_size;
                const total = Math.max(1, Math.ceil(file.size / chunkSize));
                const uploadId = Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
                let last = null;
                for (let index = 0; index < total; index++) {
                    const form = new FormData();
                    form.append('upload_id', uploadId);
                    form.append('index', index);
                    form.append('total', total);
                    form.append('size', file.size);
                    form.append('sku', sku);
                    form.append('field', field);
                    form.append('filename', file.name);
                    form.append('chunk', file.slice(index * chunkSize, Math.min(file.size, (index + 1) * chunkSize)), 'chunk.part');
                    let json = null;
                    for (let attempt = 1; attempt <= 3; attempt++) {
                        try {
                            const res = await fetch('/videos-master/upload-chunk', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                                body: form
                            });
                            json = await res.json().catch(function () { return null; });
                            if (!json) {
                                throw new Error(res.status === 413
                                    ? 'The server refused the upload piece because it is too large (limit of the web server).'
                                    : 'The server gave an unexpected answer (' + res.status + ').');
                            }
                            if (!json.success) {
                                const fatal = new Error(json.message || 'Upload failed.');
                                fatal.fatal = true;
                                throw fatal;
                            }
                            break;
                        } catch (err) {
                            if (err.fatal || attempt === 3) throw err;
                            await new Promise(function (resolve) { setTimeout(resolve, 1000 * attempt); });
                        }
                    }
                    last = json;
                    const percent = Math.round(((index + 1) / total) * 100);
                    bar.style.width = percent + '%';
                    msg.textContent = 'Uploading ' + percent + '%';
                }
                if (!last || !last.done) throw new Error('The upload did not finish. Please try again.');

                document.getElementById(field).value = last.url;
                const statusSelect = document.getElementById(field + '_status');
                if (statusSelect) statusSelect.value = last.status || 'Done/Uploaded';
                const item = tableData.find(function (d) { return d.SKU === sku; });
                if (item) {
                    item[field] = last.url;
                    item[field + '_status'] = last.status || 'Done/Uploaded';
                }
                msg.className = 'small text-success ms-2';
                msg.textContent = 'Uploaded and saved.';
                refreshVideoDownloadButtons();
                if (table) table.replaceData();
            } catch (err) {
                msg.className = 'small text-danger ms-2';
                msg.textContent = err.message || 'Upload failed.';
                bar.style.width = '0%';
            } finally {
                barWrap.classList.add('d-none');
                setVideoUploadBusy(false);
            }
        }

        function setupButtonHandlers() {
            // Add Videos Button
            document.getElementById('addVideoBtn').addEventListener('click', function() {
                openModal('add');
            });

            // Export Button
            document.getElementById('exportBtn').addEventListener('click', function() {
                exportToExcel();
            });

            // Import Button
            document.getElementById('importBtn').addEventListener('click', function() {
                document.getElementById('importFile').click();
            });

            // Import File Handler
            document.getElementById('importFile').addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    importFromExcel(file);
                }
            });

            // Save button
            document.getElementById('saveVideoBtn').addEventListener('click', function() {
                saveVideoFromModal();
            });
        }

        function setupVideoStatusDropdownHandlers() {
            if (videoStatusHandlersSetup) return;
            videoStatusHandlersSetup = true;
            
            document.getElementById('videos-master-table').addEventListener('change', function(e) {
                if (!e.target.classList.contains('video-status-select')) return;
                const sku = e.target.getAttribute('data-sku');
                const field = e.target.getAttribute('data-field');
                const statusVal = e.target.value;
                const item = tableData.find(d => d.SKU === sku);
                if (!item) return;
                item[field + '_status'] = statusVal;
                const videoData = {
                    sku: sku,
                    video_product_overview: item.video_product_overview || '',
                    video_product_overview_status: item.video_product_overview_status || '',
                    video_unboxing: item.video_unboxing || '',
                    video_unboxing_status: item.video_unboxing_status || '',
                    video_how_to: item.video_how_to || '',
                    video_how_to_status: item.video_how_to_status || '',
                    video_setup: item.video_setup || '',
                    video_setup_status: item.video_setup_status || '',
                    video_troubleshooting: item.video_troubleshooting || '',
                    video_troubleshooting_status: item.video_troubleshooting_status || '',
                    video_brand_story: item.video_brand_story || '',
                    video_brand_story_status: item.video_brand_story_status || '',
                    video_product_benefits: item.video_product_benefits || '',
                    video_product_benefits_status: item.video_product_benefits_status || '',
                    video_warehouse: item.video_warehouse || '',
                    video_warehouse_status: item.video_warehouse_status || ''
                };
                fetch('/videos-master/save', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify(videoData)
                })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        alert(data.message || 'Failed to save status');
                    }
                })
                .catch(err => {
                    console.error(err);
                    alert('Error saving status: ' + err.message);
                });
            });
        }

        function initializeTabulator() {
            document.getElementById('rainbow-loader').style.display = 'block';

            // Helper function for video column formatter
            function videoColumnFormatter(cell, fieldName) {
                const item = cell.getData();
                
                if (item[fieldName]) {
                    const url = String(item[fieldName]).trim();
                    // Thumbnail: a video uploaded here shows its first frame, a YouTube link shows its cover,
                    // any other link (Dropbox, Drive...) cannot be previewed and shows a plain play tile.
                    const thumb = videoThumbHtml(url);
                    let html = `<div class="vm-thumb-wrap">
                        <a href="${escapeHtml(url)}" target="_blank" rel="noopener" title="Click to watch video">${thumb}${VM_PLAY_SVG}</a>`;
                    // A video uploaded here can be downloaded; links to other sites cannot.
                    if (isUploadedVideo(url)) {
                        html += `<a href="${videoDownloadUrl(item.SKU, fieldName)}" class="vm-dl" title="Download video">${VM_DOWNLOAD_SVG}</a>`;
                    }
                    return html + '</div>';
                } else {
                    return '<span class="text-muted" style="font-size: 18px;">—</span>';
                }
            }

            table = new Tabulator("#videos-master-table", {
                ajaxURL: "/videos-master-data-view",
                ajaxSorting: false,
                ajaxResponse: function(url, params, response) {
                    console.log("AJAX Response received:", response);
                    console.log("Response type:", typeof response);
                    
                    if (response && response.data && Array.isArray(response.data)) {
                        console.log("Data array length:", response.data.length);
                        tableData = response.data;
                        
                        // Debug: Check specific SKU
                        const testSku = tableData.find(item => item.SKU === 'FR 15190 17 AL');
                        if (testSku) {
                            console.log("Found SKU 'FR 15190 17 AL':", testSku);
                            console.log("Video fields for this SKU:", {
                                video_product_overview: testSku.video_product_overview,
                                video_unboxing: testSku.video_unboxing,
                                video_how_to: testSku.video_how_to,
                                video_setup: testSku.video_setup,
                                video_troubleshooting: testSku.video_troubleshooting,
                                video_brand_story: testSku.video_brand_story,
                                video_product_benefits: testSku.video_product_benefits
                            });
                        } else {
                            console.log("SKU 'FR 15190 17 AL' not found in data");
                        }
                        
                        updateCounts();
                        const loader = document.getElementById('rainbow-loader');
                        if (loader) loader.style.display = 'none';
                        return response.data;
                    }
                    
                    console.error("Invalid response format:", response);
                    const loader = document.getElementById('rainbow-loader');
                    if (loader) loader.style.display = 'none';
                    return [];
                },
                ajaxError: function(error) {
                    console.error('AJAX Error:', error);
                    alert('Failed to load product data. Check console for details.');
                    const loader = document.getElementById('rainbow-loader');
                    if (loader) loader.style.display = 'none';
                },
                layout: "fitData",
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 200, 500],
                paginationCounter: "rows",
                dataLoaded: function(data) {
                    console.log("Data loaded successfully:", data.length, "rows");
                },
                rowFormatter: function(row) {
                    const data = row.getData();
                    if (data.SKU && data.SKU.toUpperCase().includes('PARENT')) {
                        row.getElement().classList.add('parent-row');
                    }
                },
                langs: {
                    "default": {
                        "pagination": {
                            "page_size": "Show",
                            "counter": {
                                "showing": "Showing",
                                "of": "of",
                                "rows": "rows"
                            }
                        }
                    }
                },
                selectableRows: "highlight",
                selectableRowsCheck: function(row) {
                    // Parent rows are not SKUs of their own, so they cannot be ticked.
                    return !String(row.getData().SKU || '').toUpperCase().includes('PARENT');
                },
                columns: [
                    {
                        formatter: "rowSelection",
                        titleFormatter: "rowSelection",
                        hozAlign: "center",
                        headerHozAlign: "center",
                        headerSort: false,
                        width: 44,
                        frozen: true
                    },
                    {
                        title: "Image",
                        field: "image_path",
                        width: 80,
                        frozen: true,
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (!value) return '-';
                            return `<img src="${value}" style="width:40px;height:40px;object-fit:cover;border-radius:4px;">`;
                        }
                    },
                    {
                        title: "Parent",
                        field: "Parent",
                        width: 150,
                        frozen: true
                    },
                    {
                        title: "SKU",
                        field: "SKU",
                        width: 200,
                        frozen: true,
                        formatter: function(cell) {
                            const sku = cell.getValue();
                            if (!sku) return '-';
                            return `
                                <div style="display: flex; align-items: center; gap: 5px;">
                                    <span>${sku}</span>
                                    <button class="btn btn-sm btn-link p-0 copy-sku-btn" onclick="copyToClipboard('${sku}')" title="Copy SKU">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            `;
                        }
                    },
                    {
                        title: "INV",
                        field: "shopify_inv",
                        width: 80,
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (value === 0 || value === "0") return "0";
                            if (value === null || value === undefined || value === "") return "-";
                            return String(value);
                        }
                    },
                    {
                        title: "Ovl30",
                        field: "ovl30",
                        width: 80,
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = cell.getValue();
                            return (value === null || value === undefined || value === '') ? '0' : String(value);
                        }
                    },
                    {
                        title: "Dil",
                        field: "dil",
                        width: 50,
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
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
                            
                            return `<span style="color: ${dilColor}; font-weight: bold;">${dilText}</span>`;
                        }
                    },
                    {
                        title: "LQS",
                        field: "lqs",
                        width: 80,
                        hozAlign: "center",
                        sorter: "number",
                        formatter: function(cell) {
                            const value = cell.getValue();
                            if (!value) return '-';
                            const score = parseInt(value);
                            let color = '#dc3545';
                            if (score >= 8) color = '#28a745';
                            else if (score >= 6) color = '#ffc107';
                            return `<span class="badge" style="background-color: ${color}; color: ${score >= 6 && score < 8 ? 'black' : 'white'};">${score}</span>`;
                        }
                    },
                    {
                        title: "B/S",
                        field: "buyer_seller",
                        width: 45,
                        hozAlign: "center",
                        formatter: function(cell) {
                            const row = cell.getRow().getData();
                            let html = '<div style="display: flex; justify-content: center; gap: 5px;">';
                            if (row.buyer_link) {
                                html += `<a href="${row.buyer_link}" target="_blank" class="text-decoration-none fw-semibold" style="color: #2c6ed5;" title="Buyer Link">B</a>`;
                            }
                            if (row.seller_link) {
                                html += `<a href="${row.seller_link}" target="_blank" class="text-decoration-none fw-semibold" style="color: #47ad77;" title="Seller Link">S</a>`;
                            }
                            html += '</div>';
                            return (row.buyer_link || row.seller_link) ? html : '-';
                        }
                    },
                    {
                        title: "PO", titleFormatter: function(cell) { return videoHeadHtml("PO", "po"); },
                        field: "video_product_overview",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_product_overview');
                        }
                    },
                    {
                        title: "Shop", titleFormatter: function(cell) { return videoHeadHtml("Shop", "shop"); },
                        field: "video_unboxing",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_unboxing');
                        }
                    },
                    {
                        title: "HowTo", titleFormatter: function(cell) { return videoHeadHtml("HowTo", "howto"); },
                        field: "video_how_to",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_how_to');
                        }
                    },
                    {
                        title: "Setup", titleFormatter: function(cell) { return videoHeadHtml("Setup", "setup"); },
                        field: "video_setup",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_setup');
                        }
                    },
                    {
                        title: "TS", titleFormatter: function(cell) { return videoHeadHtml("TS", "ts"); },
                        field: "video_troubleshooting",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_troubleshooting');
                        }
                    },
                    {
                        title: "BS", titleFormatter: function(cell) { return videoHeadHtml("BS", "bs"); },
                        field: "video_brand_story",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_brand_story');
                        }
                    },
                    {
                        title: "PB", titleFormatter: function(cell) { return videoHeadHtml("PB", "pb"); },
                        field: "video_product_benefits",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_product_benefits');
                        }
                    },
                    {
                        title: "PWV", titleFormatter: function(cell) { return videoHeadHtml("PWV", "wh"); },
                        field: "video_warehouse",
                        width: 96,
                        hozAlign: "center",
                        formatter: function(cell) {
                            return videoColumnFormatter(cell, 'video_warehouse');
                        }
                    },
                    {
                        title: "Action",
                        field: "action",
                        width: 100,
                        hozAlign: "center",
                        frozen: true,
                        frozenDirection: "right",
                        formatter: function(cell) {
                            const sku = cell.getData().SKU;
                            const isParentSku = String(sku || '').toUpperCase().includes('PARENT');
                            // Inline SVG icons: they show even when the icon font does not load.
                            const editIcon = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4zM14 6l4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                            const pushIcon = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M7 18a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 9.5 4.25 4.25 0 0 1 17.5 18H13m-1-6v9m0-9l-3 3m3-3l3 3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                            return `<button class="action-btn edit-btn" style="padding:6px 9px;" data-sku="${escapeHtml(sku)}" title="Edit videos">${editIcon}</button>` +
                                (isParentSku ? '' : `<button class="action-btn vp-push-btn" style="padding:6px 9px;background:linear-gradient(135deg,#6B73FF 0%,#000DFF 100%);color:#fff;" data-sku="${escapeHtml(sku)}" title="Push videos to marketplaces">${pushIcon}</button>`);
                        }
                    }
                ]
            });

            // Keep the "Push selected (n)" button in step with the ticked rows.
            table.on("rowSelectionChanged", function() {
                if (typeof window.videosMasterBulkSelectionChanged === 'function') {
                    window.videosMasterBulkSelectionChanged();
                }
            });
        }


        function setupEditButtons() {
            if (editButtonsSetup) return;
            editButtonsSetup = true;
            
            // Use event delegation for dynamic content
            document.getElementById('videos-master-table').addEventListener('click', function(e) {
                const editBtn = e.target.closest('.edit-btn');
                if (editBtn) {
                    const sku = editBtn.getAttribute('data-sku');
                    openModal('edit', sku);
                }
            });
        }

        function openModal(mode, sku = null) {
            const modal = document.getElementById('videoModal');
            const modalTitle = document.getElementById('modalTitle');
            const selectSku = document.getElementById('selectSku');
            const editSku = document.getElementById('editSku');
            
            // Reset form
            document.getElementById('videoForm').reset();

            if (mode === 'add') {
                modalTitle.textContent = 'Add Videos';
                selectSku.style.display = 'block';
                selectSku.required = true;
                editSku.value = '';
                
                // Destroy Select2 if already initialized
                if ($(selectSku).hasClass('select2-hidden-accessible')) {
                    $(selectSku).select2('destroy');
                }
                
                // Populate SKU dropdown
                selectSku.innerHTML = '<option value="">Choose SKU...</option>';
                tableData.forEach(item => {
                    if (item.SKU && !item.SKU.toUpperCase().includes('PARENT')) {
                        selectSku.innerHTML += '<option value="' + escapeHtml(item.SKU) + '">' + escapeHtml(item.SKU) + '</option>';
                    }
                });
                
                // Initialize Select2 with searchable dropdown
                $(selectSku).select2({
                    theme: 'bootstrap-5',
                    placeholder: 'Choose SKU...',
                    allowClear: true,
                    width: '100%',
                    dropdownParent: $('#videoModal')
                });
            } else if (mode === 'edit' && sku) {
                modalTitle.textContent = 'Edit Videos';
                selectSku.style.display = 'none';
                selectSku.required = false;
                editSku.value = sku;
                
                // Destroy Select2 if initialized
                if ($(selectSku).hasClass('select2-hidden-accessible')) {
                    $(selectSku).select2('destroy');
                }
                
                // Load existing data
                const item = tableData.find(d => d.SKU === sku);
                if (item) {
                    const videoFields = [
                        'video_product_overview',
                        'video_unboxing',
                        'video_how_to',
                        'video_setup',
                        'video_troubleshooting',
                        'video_brand_story',
                        'video_product_benefits',
                        'video_warehouse'
                    ];
                    videoFields.forEach(field => {
                        const input = document.getElementById(field);
                        if (input) input.value = item[field] || '';
                        const statusInput = document.getElementById(field + '_status');
                        if (statusInput) statusInput.value = item[field + '_status'] || '';
                    });
                }
            }

            // Clean up Select2 when modal is hidden
            const modalElement = document.getElementById('videoModal');
            modalElement.addEventListener('hidden.bs.modal', function() {
                if ($(selectSku).hasClass('select2-hidden-accessible')) {
                    $(selectSku).select2('destroy');
                }
            }, { once: true });

            Object.keys(VIDEO_UPLOAD_FIELDS).forEach(function (field) {
                const msg = document.getElementById(field + '_uploadMsg');
                if (msg) msg.textContent = '';
            });
            refreshVideoDownloadButtons();
            videoModal.show();
        }

        function saveVideoFromModal() {
            const form = document.getElementById('videoForm');
            const selectSku = document.getElementById('selectSku');
            const editSku = document.getElementById('editSku');
            // Get SKU value - use Select2 .val() if initialized, otherwise use .value
            const sku = editSku.value || ($(selectSku).hasClass('select2-hidden-accessible') ? $(selectSku).val() : selectSku.value);

            if (!sku) {
                alert('Please select a SKU');
                return;
            }

            const videoData = {
                sku: sku,
                video_product_overview: document.getElementById('video_product_overview').value,
                video_product_overview_status: document.getElementById('video_product_overview_status').value,
                video_unboxing: document.getElementById('video_unboxing').value,
                video_unboxing_status: document.getElementById('video_unboxing_status').value,
                video_how_to: document.getElementById('video_how_to').value,
                video_how_to_status: document.getElementById('video_how_to_status').value,
                video_setup: document.getElementById('video_setup').value,
                video_setup_status: document.getElementById('video_setup_status').value,
                video_troubleshooting: document.getElementById('video_troubleshooting').value,
                video_troubleshooting_status: document.getElementById('video_troubleshooting_status').value,
                video_brand_story: document.getElementById('video_brand_story').value,
                video_brand_story_status: document.getElementById('video_brand_story_status').value,
                video_product_benefits: document.getElementById('video_product_benefits').value,
                video_product_benefits_status: document.getElementById('video_product_benefits_status').value,
                video_warehouse: document.getElementById('video_warehouse').value,
                video_warehouse_status: document.getElementById('video_warehouse_status').value
            };

            const saveBtn = document.getElementById('saveVideoBtn');
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

            fetch('/videos-master/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(videoData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    videoModal.hide();
                    table.replaceData();
                    alert('Videos saved successfully!');
                } else {
                    alert(data.message || 'Failed to save videos');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error saving videos: ' + error.message);
            })
            .finally(() => {
                saveBtn.disabled = false;
                saveBtn.innerHTML = '<i class="fas fa-save"></i> Save';
            });
        }

        function exportToExcel() {
            const exportData = tableData
                .filter(item => item.SKU && !item.SKU.toUpperCase().includes('PARENT'))
                .map(item => ({
                    'Parent': item.Parent || '',
                    'SKU': item.SKU || '',
                    'Shopify Inv': item.shopify_inv !== null && item.shopify_inv !== undefined && item.shopify_inv !== '' ? Number(item.shopify_inv) : '',
                    'Product Overview': item.video_product_overview || '',
                    'Product Overview Status': item.video_product_overview_status || '',
                    'Shoppable Videos': item.video_unboxing || '',
                    'Shoppable Videos Status': item.video_unboxing_status || '',
                    'How To': item.video_how_to || '',
                    'How To Status': item.video_how_to_status || '',
                    'Setup': item.video_setup || '',
                    'Setup Status': item.video_setup_status || '',
                    'Troubleshooting': item.video_troubleshooting || '',
                    'Troubleshooting Status': item.video_troubleshooting_status || '',
                    'Brand Story': item.video_brand_story || '',
                    'Brand Story Status': item.video_brand_story_status || '',
                    'Product Benefits': item.video_product_benefits || '',
                    'Product Benefits Status': item.video_product_benefits_status || '',
                    'PWV': item.video_warehouse || '',
                    'PWV Status': item.video_warehouse_status || ''
                }));

            const ws = XLSX.utils.json_to_sheet(exportData);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Videos');
            XLSX.writeFile(wb, 'videos_master_' + new Date().toISOString().split('T')[0] + '.xlsx');
        }

        function importFromExcel(file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                try {
                    const data = new Uint8Array(e.target.result);
                    const workbook = XLSX.read(data, { type: 'array' });
                    const firstSheet = workbook.Sheets[workbook.SheetNames[0]];
                    const jsonData = XLSX.utils.sheet_to_json(firstSheet);

                    if (jsonData.length === 0) {
                        alert('No data found in the file');
                        return;
                    }

                    processImportedData(jsonData);
                } catch (error) {
                    console.error('Error:', error);
                    alert('Error reading file: ' + error.message);
                }
            };
            reader.readAsArrayBuffer(file);
            document.getElementById('importFile').value = '';
        }

        function processImportedData(jsonData) {
            let successCount = 0;
            let errorCount = 0;
            const errors = [];

            const savePromises = jsonData.map((row, index) => {
                const sku = row['SKU'] || row['sku'];
                
                if (!sku || sku === '') {
                    errorCount++;
                    return Promise.resolve();
                }

                const videoData = {
                    sku: sku,
                    video_product_overview: row['Product Overview'] || '',
                    video_product_overview_status: row['Product Overview Status'] || '',
                    video_unboxing: row['Shoppable Videos'] || row['Unboxing'] || '',
                    video_unboxing_status: row['Shoppable Videos Status'] || row['Unboxing Status'] || '',
                    video_how_to: row['How To'] || '',
                    video_how_to_status: row['How To Status'] || '',
                    video_setup: row['Setup'] || '',
                    video_setup_status: row['Setup Status'] || '',
                    video_troubleshooting: row['Troubleshooting'] || '',
                    video_troubleshooting_status: row['Troubleshooting Status'] || '',
                    video_brand_story: row['Brand Story'] || '',
                    video_brand_story_status: row['Brand Story Status'] || '',
                    video_product_benefits: row['Product Benefits'] || '',
                    video_product_benefits_status: row['Product Benefits Status'] || ''
                };
                // Sheets exported before the PWV video existed must not clear it.
                if ('PWV' in row || 'PWV Status' in row || 'Warehouse' in row || 'Warehouse Status' in row) {
                    videoData.video_warehouse = row['PWV'] || row['Warehouse'] || '';
                    videoData.video_warehouse_status = row['PWV Status'] || row['Warehouse Status'] || '';
                }

                return fetch('/videos-master/save', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(videoData)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        successCount++;
                    } else {
                        errorCount++;
                        if (errors.length < 10) {
                            errors.push('Row ' + (index + 2) + ' (' + sku + '): ' + (data.message || 'Unknown error'));
                        }
                    }
                })
                .catch(err => {
                    errorCount++;
                    if (errors.length < 10) {
                        errors.push('Row ' + (index + 2) + ' (' + sku + '): ' + err.message);
                    }
                });
            });

            Promise.all(savePromises).then(() => {
                let message = 'Import completed!\n\nSuccess: ' + successCount + '\nErrors: ' + errorCount;
                
                if (errors.length > 0) {
                    message += '\n\nFirst errors:\n' + errors.join('\n');
                }
                
                alert(message);
                
                if (successCount > 0) {
                    table.replaceData();
                }
            });
        }

        // Apply all filters
        function applyFilters() {
            const generalFilter = document.getElementById('general-search').value.toLowerCase();
            const parentFilter = document.getElementById('parentSearch').value.toLowerCase();
            const skuFilter = document.getElementById('skuSearch').value.toLowerCase();
            const filterVideos = document.getElementById('filterVideos').value;

            const filters = [];

            // General search across all columns
            if (generalFilter) {
                filters.push(function(data) {
                    const searchStr = generalFilter.toLowerCase();
                    return (data.Parent && data.Parent.toLowerCase().includes(searchStr)) ||
                           (data.SKU && data.SKU.toLowerCase().includes(searchStr)) ||
                           (data.shopify_inv && String(data.shopify_inv).toLowerCase().includes(searchStr)) ||
                           (data.video_product_overview && data.video_product_overview.toLowerCase().includes(searchStr)) ||
                           (data.video_unboxing && data.video_unboxing.toLowerCase().includes(searchStr)) ||
                           (data.video_how_to && data.video_how_to.toLowerCase().includes(searchStr)) ||
                           (data.video_setup && data.video_setup.toLowerCase().includes(searchStr)) ||
                           (data.video_troubleshooting && data.video_troubleshooting.toLowerCase().includes(searchStr)) ||
                           (data.video_brand_story && data.video_brand_story.toLowerCase().includes(searchStr)) ||
                           (data.video_product_benefits && data.video_product_benefits.toLowerCase().includes(searchStr)) ||
                           (data.video_warehouse && data.video_warehouse.toLowerCase().includes(searchStr));
                });
            }

            // Parent search filter
            if (parentFilter) {
                filters.push({field: "Parent", type: "like", value: parentFilter});
            }

            // SKU search filter
            if (skuFilter) {
                filters.push({field: "SKU", type: "like", value: skuFilter});
            }

            // Missing videos filter
            if (filterVideos === 'missing') {
                filters.push(function(data) {
                    return isMissing(data.video_product_overview) || 
                           isMissing(data.video_unboxing) || 
                           isMissing(data.video_how_to) || 
                           isMissing(data.video_setup) || 
                           isMissing(data.video_troubleshooting) || 
                           isMissing(data.video_brand_story) || 
                           isMissing(data.video_product_benefits) ||
                           isMissing(data.video_warehouse);
                });
            }

            table.clearFilter();
            if (filters.length > 0) {
                table.setFilter(filters);
            }
        }

        function setupSearchHandlers() {
            const generalSearch = document.getElementById('general-search');
            const parentSearch = document.getElementById('parentSearch');
            const skuSearch = document.getElementById('skuSearch');
            const filterVideos = document.getElementById('filterVideos');

            generalSearch.addEventListener('input', applyFilters);
            parentSearch.addEventListener('input', applyFilters);
            skuSearch.addEventListener('input', applyFilters);
            filterVideos.addEventListener('change', applyFilters);
        }

        function filterTable() {
            applyFilters();
        }

        // Check if value is missing (null, undefined, empty)
        function isMissing(value) {
            return value === null || value === undefined || value === '' || (typeof value === 'string' && value.trim() === '');
        }

        function updateCounts() {
            const parentSet = new Set();
            let skuCount = 0;
            let productOverviewMissingCount = 0;
            let unboxingMissingCount = 0;
            let howToMissingCount = 0;
            let setupMissingCount = 0;
            let troubleshootingMissingCount = 0;
            let brandStoryMissingCount = 0;
            let productBenefitsMissingCount = 0;
            let warehouseMissingCount = 0;

            // Missing videos per product category (parent SKUs are left out, as in the totals above).
            const videoFields = [
                ['po', 'video_product_overview'], ['shop', 'video_unboxing'], ['howto', 'video_how_to'], ['setup', 'video_setup'],
                ['ts', 'video_troubleshooting'], ['bs', 'video_brand_story'], ['pb', 'video_product_benefits'],
                ['wh', 'video_warehouse'],
            ];
            const byCategory = new Map();

            tableData.forEach(item => {
                if (item.Parent) parentSet.add(item.Parent);
                if (item.SKU && !String(item.SKU).toUpperCase().includes('PARENT')) {
                    const catName = String(item.video_category || '').trim() || 'Uncategorized';
                    if (!byCategory.has(catName)) {
                        byCategory.set(catName, { skus: 0, po: 0, shop: 0, howto: 0, setup: 0, ts: 0, bs: 0, pb: 0, wh: 0 });
                    }
                    const cat = byCategory.get(catName);
                    cat.skus++;
                    videoFields.forEach(([key, field]) => { if (isMissing(item[field])) cat[key]++; });
                    skuCount++;

                    // Count missing data for each video column
                    if (isMissing(item.video_product_overview)) productOverviewMissingCount++;
                    if (isMissing(item.video_unboxing)) unboxingMissingCount++;
                    if (isMissing(item.video_how_to)) howToMissingCount++;
                    if (isMissing(item.video_setup)) setupMissingCount++;
                    if (isMissing(item.video_troubleshooting)) troubleshootingMissingCount++;
                    if (isMissing(item.video_brand_story)) brandStoryMissingCount++;
                    if (isMissing(item.video_product_benefits)) productBenefitsMissingCount++;
                    if (isMissing(item.video_warehouse)) warehouseMissingCount++;
                }
            });

            // Update placeholders
            document.getElementById('parentSearch').placeholder = `Search Parent... (${parentSet.size})`;
            document.getElementById('skuSearch').placeholder = `Search SKU... (${skuCount})`;
            
            // Update missing counts
            document.getElementById('productOverviewMissingCount').textContent = productOverviewMissingCount;
            document.getElementById('unboxingMissingCount').textContent = unboxingMissingCount;
            document.getElementById('howToMissingCount').textContent = howToMissingCount;
            document.getElementById('setupMissingCount').textContent = setupMissingCount;
            document.getElementById('troubleshootingMissingCount').textContent = troubleshootingMissingCount;
            document.getElementById('brandStoryMissingCount').textContent = brandStoryMissingCount;
            document.getElementById('productBenefitsMissingCount').textContent = productBenefitsMissingCount;
            document.getElementById('warehouseMissingCount').textContent = warehouseMissingCount;
            videoMissingTotals = {
                po: productOverviewMissingCount, shop: unboxingMissingCount, howto: howToMissingCount,
                setup: setupMissingCount, ts: troubleshootingMissingCount, bs: brandStoryMissingCount,
                pb: productBenefitsMissingCount, wh: warehouseMissingCount
            };
            refreshVideoHeadCounts();

            // Per-category table: most missing first, with a totals row.
            const catBody = document.getElementById('videoCatBody');
            if (catBody) {
                const keys = ['po', 'shop', 'howto', 'setup', 'ts', 'bs', 'pb', 'wh'];
                const totalOf = c => keys.reduce((n, k) => n + c[k], 0);
                const rows = Array.from(byCategory.entries()).sort((a, b) => totalOf(b[1]) - totalOf(a[1]) || a[0].localeCompare(b[0]));
                const sum = { skus: 0, po: 0, shop: 0, howto: 0, setup: 0, ts: 0, bs: 0, pb: 0, wh: 0 };
                const cell = n => '<td class="text-end' + (n > 0 ? ' text-danger fw-bold' : ' text-muted') + '">' + n + '</td>';
                let html = '';
                rows.forEach(([name, c]) => {
                    sum.skus += c.skus;
                    keys.forEach(k => { sum[k] += c[k]; });
                    html += '<tr><td>' + escapeHtml(name) + '</td><td class="text-end">' + c.skus + '</td>'
                        + keys.map(k => cell(c[k])).join('') + cell(totalOf(c)) + '</tr>';
                });
                html += '<tr class="table-light fw-bold"><td>All categories</td><td class="text-end">' + sum.skus + '</td>'
                    + keys.map(k => '<td class="text-end">' + sum[k] + '</td>').join('') + '<td class="text-end">' + totalOf(sum) + '</td></tr>';
                catBody.innerHTML = html;
            }
        }

        (function () {
            const toggle = document.getElementById('videoCatToggle');
            const panel = document.getElementById('videoCatPanel');
            if (toggle && panel) {
                toggle.addEventListener('click', function () {
                    panel.style.display = panel.style.display === 'none' ? '' : 'none';
                });
            }
        })();

        function escapeHtml(text) {
            if (!text) return '';
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return String(text).replace(/[&<>"']/g, m => map[m]);
        }

        function showError(message) {
            alert(message);
        }
        @endverbatim
    </script>

    @include('partials.marketplace-api-config')
    @include('partials.all-marketplace-master-channels', ['allMpMaster' => 'video'])
    <script>
        @verbatim
        // ---- Push the videos of one SKU (or of every ticked SKU) to the marketplaces ----------------
        (function () {
            const VP_FIELDS = [
                ['video_product_overview', 'PO', 'Product Overview'],
                ['video_unboxing', 'Shop', 'Shoppable Videos'],
                ['video_how_to', 'HowTo', 'How To'],
                ['video_setup', 'Setup', 'Setup'],
                ['video_troubleshooting', 'TS', 'Troubleshooting'],
                ['video_brand_story', 'BS', 'Brand Story'],
                ['video_product_benefits', 'PB', 'Product Benefits'],
                ['video_warehouse', 'PWV', 'PWV']
            ];
            const MPCFG = window.__ALL_MP__ || {};
            const ENABLED = MPCFG.enabled || [];
            const LABELS = MPCFG.labels || {};
            const GROUPS = MPCFG.groups || { gChannels: [], gShopify: [] };
            const ADD_MODE = ['shopify_main', 'shopify_pls', 'reverb'];
            // Marketplaces whose API has no product-video field (Alibaba has none in the app; Best Buy, Purchasing Power and
            // Macy's run on Mirakl, which accepts and ignores video attributes). They stay listed but cannot be ticked.
            const NO_VIDEO_API = ['alibaba', 'bestbuy', 'purchasing_power', 'macy'];
            const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            let pushModal = null;
            let pushing = false;
            let currentSkus = [];

            const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]; }); };
            const el = function (id) { return document.getElementById(id); };
            const absolute = function (url) {
                url = String(url || '').trim();
                return url.charAt(0) === '/' ? window.location.origin + url : url;
            };
            const configured = function (mp) { return typeof window.isMarketplaceApiConfigured === 'function' ? window.isMarketplaceApiConfigured(mp) : true; };
            const sleep = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
            const rowOf = function (sku) { return (typeof tableData !== 'undefined' ? tableData : []).find(function (d) { return d.SKU === sku; }) || null; };

            function selectedMarketplaces() {
                return Array.prototype.slice.call(document.querySelectorAll('.vp-mp-chk:checked:not(:disabled)')).map(function (c) { return c.value; });
            }
            function selectedFields() {
                return Array.prototype.slice.call(document.querySelectorAll('.vp-video-chk:checked')).map(function (c) { return c.value; });
            }
            function videosOf(sku, fields) {
                const item = rowOf(sku);
                if (!item) return [];
                return fields.map(function (f) { return absolute(item[f]); }).filter(Boolean);
            }
            // Every ticked SKU that has at least one ticked video.
            function pushPlan() {
                const fields = selectedFields();
                return currentSkus.map(function (sku) { return { sku: sku, videos: videosOf(sku, fields) }; }).filter(function (p) { return p.videos.length > 0; });
            }
            function refreshCounts() {
                const mps = selectedMarketplaces();
                const plan = pushPlan();
                el('vpVideoCount').textContent = String(plan.reduce(function (n, p) { return n + p.videos.length; }, 0));
                el('vpSkuCount').textContent = String(plan.length);
                el('vpMpCount').textContent = String(mps.length);
                // Add works for every marketplace: Shopify Main / PLS / Reverb append natively, the others get the
                // videos last pushed from this app + the new ones.
                const nonNative = mps.filter(function (mp) { return ADD_MODE.indexOf(mp) === -1; });
                el('vpModeAdd').disabled = false;
                el('vpAddHint').style.display = (el('vpModeAdd').checked && nonNative.length) ? 'block' : 'none';
            }

            function renderMarketplaces() {
                const box = el('vpMarketplaces');
                if (box.getAttribute('data-ready')) return;
                const section = function (title, keys) {
                    keys = (keys || []).filter(function (mp) { return ENABLED.indexOf(mp) !== -1; });
                    if (!keys.length) return '';
                    return '<div class="fw-semibold small text-muted mb-1">' + esc(title) + '</div><div class="row g-1 mb-2">' +
                        keys.map(function (mp) {
                            const noVideo = NO_VIDEO_API.indexOf(mp) !== -1;
                            const ok = configured(mp) && !noVideo;
                            const why = noVideo ? 'This marketplace has no video API; add the video in its seller portal' : 'API not configured';
                            return '<div class="col-6 col-md-3 col-lg-2"><label class="form-check small d-flex align-items-center gap-1 mb-0' + (ok ? '' : ' text-muted') + '" title="' + (ok ? '' : why) + '">' +
                                '<input type="checkbox" class="form-check-input vp-mp-chk mt-0" value="' + esc(mp) + '"' + (ok ? '' : ' disabled') + '> ' + esc(LABELS[mp] || mp) + (ok ? '' : (noVideo ? ' <em>(no video API)</em>' : ' <em>(no API)</em>')) + '</label></div>';
                        }).join('') + '</div>';
                };
                // Business 5Core is its own marketplace, not one of the Shopify stores.
                const notShopify = ['shopify_b5c'];
                const marketplaceKeys = (GROUPS.gChannels || []).concat((GROUPS.gShopify || []).filter(function (mp) { return notShopify.indexOf(mp) !== -1; }));
                const shopifyKeys = (GROUPS.gShopify || []).filter(function (mp) { return notShopify.indexOf(mp) === -1; });
                box.innerHTML = section('Marketplaces', marketplaceKeys) + section('Shopify', shopifyKeys) ||
                    '<span class="text-muted small">No marketplace is set up for video push.</span>';
                box.setAttribute('data-ready', '1');
                box.addEventListener('change', refreshCounts);
            }

            function openPushModal(skus) {
                currentSkus = (skus || []).filter(function (s) { return rowOf(s); });
                if (!currentSkus.length) return;
                const bulk = currentSkus.length > 1;
                el('vpSkuLabel').textContent = bulk ? currentSkus.length + ' SKUs' : currentSkus[0];
                el('vpBulkList').style.display = bulk ? 'block' : 'none';
                el('vpBulkList').textContent = bulk ? currentSkus.join(', ') : '';
                el('vpProgress').style.display = 'none';
                const anyVideo = currentSkus.some(function (s) {
                    const r = rowOf(s) || {};
                    return VP_FIELDS.some(function (f) { return String(r[f[0]] || '').trim() !== ''; });
                });
                el('vpNoVideos').style.display = anyVideo ? 'none' : 'block';
                el('vpPushBtn').disabled = !anyVideo;
                renderMarketplaces();
                el('vpVideos').innerHTML = VP_FIELDS.map(function (f) {
                    const have = currentSkus.filter(function (s) { return String((rowOf(s) || {})[f[0]] || '').trim() !== ''; }).length;
                    const has = have > 0;
                    const note = bulk ? (' &mdash; ' + have + ' of ' + currentSkus.length + ' SKUs') : (has ? '' : ' &mdash; none');
                    return '<label class="border rounded px-2 py-1 small d-flex align-items-center gap-2 mb-0' + (has ? '' : ' text-muted') + '" style="' + (has ? '' : 'opacity:.55;') + '">' +
                        '<input type="checkbox" class="form-check-input vp-video-chk mt-0" value="' + f[0] + '"' + (has ? ' checked' : ' disabled') + '> ' +
                        '<span><strong>' + esc(f[1]) + '</strong> <span class="text-muted">' + esc(f[2]) + '</span>' + note + '</span></label>';
                }).join('');
                document.querySelectorAll('.vp-mp-chk').forEach(function (c) { c.checked = false; });
                el('vpModeReplace').checked = true;
                el('vpVideos').onchange = refreshCounts;
                refreshCounts();
                if (!pushModal) pushModal = new bootstrap.Modal(el('videoPushModal'));
                pushModal.show();
            }

            function showProgress(j, fallbackTitle, extraTitle) {
                const job = (j && j.job) || {};
                const running = job.status === 'running';
                const idx = Number(job.current_index || 0);
                const total = Number(job.total || 0);
                el('vpProgress').style.display = 'block';
                el('vpProgress').className = 'alert py-2 px-3 mb-0 ' + (j && j.success === false && !running ? 'alert-danger' : 'alert-info');
                el('vpSpinner').style.display = (running || (j && j.busy)) ? 'inline-block' : 'none';
                el('vpProgressTitle').textContent = (extraTitle ? extraTitle + ' — ' : '') + (job.last_message || fallbackTitle || 'Video push in progress…') + (total > 0 ? ' (' + idx + '/' + total + ')' : '');
                const bar = el('vpProgressBar');
                if (total <= 0) {
                    bar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-info';
                    bar.style.width = '100%';
                    bar.textContent = 'Queued…';
                } else {
                    const pct = Math.round(Math.min(idx, total) / total * 100);
                    const failed = j && j.success === false && !running;
                    bar.className = 'progress-bar ' + (failed ? 'bg-danger' : (idx >= total ? 'bg-success' : 'bg-info progress-bar-striped progress-bar-animated'));
                    bar.style.width = pct + '%';
                    bar.textContent = idx + '/' + total + ' (' + pct + '%)';
                }
            }

            function logLine(text, ok) {
                const box = el('vpProgressLog');
                box.insertAdjacentHTML('beforeend', '<div class="' + (ok ? 'text-success' : 'text-danger') + '">' + esc(text) + '</div>');
                box.scrollTop = box.scrollHeight;
            }

            async function status() {
                const res = await fetch('/video-master/push/status', { headers: { 'Accept': 'application/json' } });
                const j = await res.json().catch(function () { return {}; });
                if (!res.ok) throw new Error(j.message || ('HTTP ' + res.status));
                return j;
            }

            // Waits until the background push worker has finished the job that is running.
            async function waitIdle(label) {
                let j = await status();
                while (j && j.job && j.job.status === 'running') {
                    showProgress(j, null, label);
                    await sleep(2500);
                    j = await status();
                }
                return j;
            }

            // Sends one SKU and waits for it. Returns { ok, text }.
            async function pushOne(sku, videos, mps, mode, label) {
                for (let attempt = 0; attempt < 6; attempt++) {
                    const res = await fetch('/video-master/push', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: JSON.stringify({ sku: sku, mode: mode, updates: mps.map(function (mp) { return { marketplace: mp, videos: videos }; }) })
                    });
                    const text = await res.text();
                    let j = null;
                    try { j = text ? JSON.parse(text) : null; } catch (e) { j = null; }
                    if (!j) return { ok: false, text: res.ok ? 'Invalid server response' : 'HTTP ' + res.status + (text ? ': ' + text.slice(0, 160) : '') };
                    if (res.status === 409) {
                        // Another push is still running: wait for it, then send this SKU again.
                        await waitIdle(label + ' (waiting for the running push)');
                        continue;
                    }
                    if (!res.ok) return { ok: false, text: j.message || ('HTTP ' + res.status) };
                    while (j && j.job && j.job.status === 'running') {
                        showProgress(j, null, label);
                        await sleep(2500);
                        j = await status();
                    }
                    showProgress(j, null, label);
                    const failedMsgs = ((j.job && j.job.messages) || []).filter(function (m) { return m.ok === false; }).map(function (m) { return m.message; });
                    const ok = j.success !== false && failedMsgs.length === 0;
                    // Result of every selected marketplace for this SKU.
                    const raw = (j.results && Object.keys(j.results).length ? j.results : (j.job && j.job.results)) || {};
                    const perMp = mps.map(function (mp) {
                        const r = raw[mp];
                        if (!r) return { mp: mp, ok: false, text: 'No result returned (push did not reach this marketplace).' };
                        return { mp: mp, ok: r.success === true, text: String(r.message || (r.success ? 'OK' : 'Failed')) };
                    });
                    return { ok: ok, perMp: perMp, text: ok ? ((j.job && j.job.last_message) || 'Done.') : (failedMsgs.slice(0, 3).join(' | ') || (j.message || 'Push failed.')) };
                }
                return { ok: false, text: 'Another push kept running; try again in a moment.' };
            }

            async function push() {
                if (pushing) return;
                const plan = pushPlan();
                const mps = selectedMarketplaces();
                if (!plan.length) { alert('Tick at least one video that the SKU has.'); return; }
                if (!mps.length) { alert('Select at least one marketplace.'); return; }
                if (mps.indexOf('ebay3') !== -1 && !window.confirm('eBay3 has different listing structure. Please verify videos before pushing.')) return;
                const mode = el('vpModeAdd').checked ? 'add' : 'replace';
                if (mode === 'replace' && !window.confirm('Push videos for ' + plan.length + ' SKU(s) to ' + mps.length + ' marketplace(s)?\n\nThis replaces the videos already on those listings.')) return;

                pushing = true;
                el('vpPushBtn').disabled = true;
                el('vpProgressLog').innerHTML = '';
                let okCount = 0;
                let failCount = 0;
                let mpOk = 0;
                let mpFail = 0;
                try {
                    for (let n = 0; n < plan.length; n++) {
                        const p = plan[n];
                        const label = 'SKU ' + (n + 1) + '/' + plan.length + ' ' + p.sku;
                        showProgress({ job: { status: 'running', last_message: 'Queueing the push…' }, busy: true }, null, label);
                        let r;
                        try {
                            r = await pushOne(p.sku, p.videos, mps, mode, label);
                        } catch (err) {
                            r = { ok: false, text: err.message || 'Push failed.' };
                        }
                        if (r.ok) okCount++; else failCount++;
                        if (r.perMp && r.perMp.length) {
                            logLine((r.ok ? '✔ ' : '✘ ') + p.sku, r.ok);
                            r.perMp.forEach(function (m) {
                                if (m.ok) mpOk++; else mpFail++;
                                logLine('    ' + (m.ok ? '✔ SUCCESS ' : '✘ FAILED  ') + (LABELS[m.mp] || m.mp) + ' — ' + m.text, m.ok);
                            });
                        } else {
                            mps.forEach(function () { mpFail++; });
                            logLine('✘ ' + p.sku + ' — ' + r.text, false);
                        }
                    }
                    logLine('Marketplaces: ' + mpOk + ' succeeded, ' + mpFail + ' failed (across ' + plan.length + ' SKU(s) × ' + mps.length + ' marketplace(s)).', mpFail === 0);
                    showProgress({ success: failCount === 0, job: { status: 'done', last_message: 'Finished: ' + mpOk + ' marketplace push(es) succeeded' + (mpFail ? ', ' + mpFail + ' failed' : '') + '.', current_index: plan.length, total: plan.length } });
                } finally {
                    pushing = false;
                    el('vpPushBtn').disabled = false;
                }
            }

            function updateBulkButton() {
                const btn = el('bulkPushBtn');
                if (!btn || typeof table === 'undefined' || !table) return;
                const n = table.getSelectedData().length;
                btn.disabled = n === 0;
                el('bulkPushCount').textContent = n > 0 ? '(' + n + ')' : '';
            }
            window.videosMasterBulkSelectionChanged = updateBulkButton;

            document.addEventListener('click', function (e) {
                const btn = e.target.closest ? e.target.closest('.vp-push-btn') : null;
                if (btn) openPushModal([btn.getAttribute('data-sku')]);
            });
            el('bulkPushBtn').addEventListener('click', function () {
                const skus = table.getSelectedData().map(function (d) { return d.SKU; }).filter(Boolean);
                if (!skus.length) { alert('Tick the SKUs to push first.'); return; }
                openPushModal(skus);
            });
            el('vpPushBtn').addEventListener('click', push);
            el('vpClearMp').addEventListener('click', function () {
                document.querySelectorAll('.vp-mp-chk').forEach(function (c) { c.checked = false; });
                refreshCounts();
            });
            el('vpSelectConfigured').addEventListener('click', function () {
                document.querySelectorAll('.vp-mp-chk:not(:disabled)').forEach(function (c) { c.checked = true; });
                refreshCounts();
            });
            el('vpModeAdd').addEventListener('change', refreshCounts);
        })();        @endverbatim
    </script>
@endsection
