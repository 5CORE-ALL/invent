@extends('layouts.vertical', ['title' => 'LQS Amz', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 12px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .tabulator-col .tabulator-col-sorter { display: none !important; }
        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl; text-orientation: mixed; transform: rotate(180deg);
            white-space: nowrap; height: 78px; display: flex; align-items: center;
            justify-content: center; font-size: 11px; font-weight: 600;
        }
        .tabulator .tabulator-header .tabulator-col { height: 80px !important; }
        .tabulator .tabulator-row { min-height: 50px; }

        /* ── Parent row ── */
        .tabulator-row.amz-lqs-parent-row,
        .tabulator-row.amz-lqs-parent-row .tabulator-cell {
            background-color: #fff3cd !important;
            font-weight: 700 !important;
            min-height: 48px !important;
        }
        .tabulator-row.amz-lqs-parent-row .tabulator-cell {
            min-height: 48px !important; height: 48px !important;
            padding-top: 8px !important; padding-bottom: 8px !important;
            overflow: visible !important; vertical-align: middle !important;
            color: #664d03;
        }
        .tabulator-row.amz-lqs-parent-row:hover,
        .tabulator-row.amz-lqs-parent-row:hover .tabulator-cell {
            background-color: #ffe69c !important;
        }

        /* ── Modern pagination ── */
        .tabulator .tabulator-footer {
            background: #f8fafc !important; border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator {
            display: flex; align-items: center; justify-content: center; gap: 4px;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            font-size: 14px !important; font-weight: 500 !important;
            min-width: 36px !important; height: 36px !important; line-height: 36px !important;
            padding: 0 10px !important; border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important; background: #fff !important;
            color: #475569 !important; cursor: pointer; transition: all 0.15s ease !important;
            text-align: center !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #f1f5f9 !important; border-color: #cbd5e1 !important; color: #1e293b !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #ff9900 !important; border-color: #ff9900 !important;
            color: #fff !important; font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(255,153,0,0.35) !important;
        }
        .tabulator .tabulator-footer .tabulator-paginator .tabulator-page[disabled] {
            opacity: 0.4 !important; cursor: not-allowed !important;
        }
        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0 !important;
        }

        .amz-asin-cell { display: flex; flex-direction: column; align-items: flex-start; gap: 3px; line-height: 1.1; }
        .amz-asin-code { color: #212529; font-weight: 700; font-size: 11px; cursor: default; pointer-events: none; text-decoration: none; }
        .amz-asin-views { display: flex; gap: 4px; }
        .amz-asin-btn {
            border: 1px solid #ff9900; background: #fff; color: #b36b00;
            width: 22px; height: 18px; padding: 0; line-height: 1;
            border-radius: 3px; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .amz-asin-btn i { font-size: 11px; pointer-events: none; }
        .amz-asin-btn:hover { background: #ff9900; color: #fff; }
        .amz-asin-btn-m { border-color: #0d6efd; color: #0d6efd; }
        .amz-asin-btn-m:hover { background: #0d6efd; color: #fff; }
        .amz-sku-cell { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; }
        .amz-sku-text { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
        .amz-copy-sku {
            flex: 0 0 auto; border: 0; background: none; padding: 0; line-height: 1;
            color: #64748b; cursor: pointer; font-size: 12px;
        }
        .amz-copy-sku:hover, .amz-copy-sku.is-copied { color: #0d6efd; }
        .amz-copy-sku i { pointer-events: none; }

        /* ── DIL dropdown ── */
        .amz-lqs-dropdown { position: relative; display: inline-block; }
        .amz-lqs-dropdown .dropdown-menu {
            position: absolute; top: 100%; left: 0; z-index: 1050;
            display: none; min-width: 200px; padding: .5rem 0; margin: 0;
            background: #fff; border: 1px solid #dee2e6; border-radius: .375rem;
            box-shadow: 0 .125rem .25rem rgba(0,0,0,.075);
        }
        .amz-lqs-dropdown.show .dropdown-menu { display: block; }
        .amz-dil-item {
            display: block; width: 100%; padding: .5rem 1rem; clear: both;
            font-weight: 400; color: #212529; text-decoration: none;
            background: transparent; border: 0; cursor: pointer; white-space: nowrap;
        }
        .amz-dil-item:hover { background: #e9ecef; }

        /* ── Status circles ── */
        .amz-sc { display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:6px; border:1px solid #ddd; }
        .amz-sc.def    { background:#6c757d; }
        .amz-sc.red    { background:#dc3545; }
        .amz-sc.yellow { background:#ffc107; }
        .amz-sc.green  { background:#28a745; }
        .amz-sc.pink   { background:#e83e8c; }

        #amz-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #amz-toolbar .form-select,
        #amz-toolbar .btn,
        #amz-toolbar .amz-lqs-dropdown { flex: 0 0 auto; }
        #amz-toolbar #amz-sku-search {
            flex: 1 1 150px;
            width: auto;
            min-width: 130px;
            max-width: 200px;
        }
        #amz-toolbar .badge,
        #amz-toolbar #lqs-last-updated-badge {
            flex: 0 0 auto;
            font-size: 14px !important;
            font-weight: 700;
            padding: .4rem .7rem !important;
            line-height: 1.2;
            white-space: nowrap;
        }
        #amz-toolbar .badge i { font-size: 14px; }

        /* Amazon orange accent */
        .btn-amz-orange { background: #ff9900; border-color: #e88e00; color: #fff; }
        .btn-amz-orange:hover { background: #e88e00; color: #fff; }

        /* ── Action dot ── */
        .amz-action-dot {
            display: inline-block; width: 14px; height: 14px; border-radius: 50%;
            cursor: pointer; border: 2px solid rgba(0,0,0,0.15);
            transition: transform 0.15s, box-shadow 0.15s;
        }
        .amz-action-dot:hover { transform: scale(1.3); box-shadow: 0 0 6px rgba(0,0,0,0.25); }
        .amz-action-dot.no-action  { background: #dc3545; }
        .amz-action-dot.has-action { background: #28a745; }

        /* ── History cell ── */
        .amz-history-cell {
            font-size: 10px; line-height: 1.35; max-width: 160px;
            overflow: hidden; cursor: pointer;
        }
        .amz-history-cell .amz-hist-user { font-weight: 700; color: #495057; }
        .amz-history-cell .amz-hist-date { color: #6c757d; }
        .amz-history-cell .amz-hist-text { color: #212529; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 150px; display: block; }
        .amz-history-cell .amz-hist-more { color: #ff9900; font-weight: 600; font-size: 9px; }

        /* ── History modal entries ── */
        .amz-hist-entry {
            border-left: 3px solid #ff9900; padding: 6px 10px;
            margin-bottom: 8px; background: #fffdf8; border-radius: 0 4px 4px 0;
        }
        .amz-hist-entry:last-child { margin-bottom: 0; }
        .amz-hist-entry .amz-he-meta { font-size: 11px; color: #6c757d; margin-bottom: 2px; line-height: 1.45; }
        .amz-hist-entry .amz-he-text { font-size: 12px; color: #212529; font-weight: 500; }
        .amz-he-latest {
            display: inline-block; margin-left: 4px; padding: 0 5px; border-radius: 8px;
            background: #ff9900; color: #fff; font-size: 9px; font-weight: 700; vertical-align: 1px;
        }

        /* Metric history modals — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #amzCvrChartModal.modal,
        #amzBadgeChartModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #amzCvrChartModal .modal-dialog,
        #amzBadgeChartModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #amzCvrChartModal .modal-content,
        #amzBadgeChartModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
        #lqs-pulse { position: relative; margin: 0 0 14px; border: 1px solid #dee2e6; border-radius: 6px; background: #fff; overflow: hidden; }
        #lqs-pulse .lqs-pulse-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 4px 12px; background: #0dcaf0; color: #fff; }
        #lqs-pulse .lqs-pulse-head h6 { margin: 0; font-size: 13px; font-weight: 600; color: #fff; }
        #lqs-pulse .lqs-pulse-head-right { display: flex; align-items: center; gap: 8px; }
        #lqs-pulse .lqs-pulse-chip { font-size: 11px; font-weight: 600; background: rgba(255,255,255,.22); border-radius: 999px; padding: 2px 9px; white-space: nowrap; }
        #lqs-pulse .lqs-pulse-chip b { font-weight: 800; margin-left: 2px; }
        #lqs-pulse .lqs-pulse-body { display: flex; align-items: stretch; height: 20vh; min-height: 150px; padding: 8px; }
        #lqs-pulse .lqs-pulse-canvas { position: relative; flex: 1; min-width: 0; }
        #lqs-pulse .lqs-pulse-ref { width: 100px; display: flex; flex-direction: column; justify-content: center; gap: 8px; padding: 6px 8px; border-left: 1px solid #e9ecef; background: #f8f9fa; border-radius: 0 4px 4px 0; }
        #lqs-pulse .lqs-pulse-ref > div { text-align: center; }
        #lqs-pulse .lqs-pulse-ref .mid { border-top: 1px dashed #adb5bd; border-bottom: 1px dashed #adb5bd; padding: 4px 0; }
        #lqs-pulse .lqs-pulse-ref small { display: block; font-size: 8px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 1px; }
        #lqs-pulse .lqs-pulse-ref b { font-size: 13px; font-weight: 700; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'LQS Amz',
        'sub_title'  => 'Amz Listing Quality Score – Parent SKU, ASIN, Sessions, Units & LQS metrics',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">

                    {{-- ── Filter bar ── --}}
                    <div id="amz-toolbar">

                        {{-- Row type filter --}}
                        <select id="amz-row-type-filter" class="form-select form-select-sm" style="width:110px;" title="Row type">
                            <option value="all" selected>All Rows</option>
                            <option value="parents">Parents</option>
                            <option value="skus">SKUs</option>
                        </select>

                        {{-- Inventory filter --}}
                        <select id="amz-inv-filter" class="form-select form-select-sm" style="width:130px;" title="Inventory">
                            <option value="all" selected>All Inventory</option>
                            <option value="zero">0 Inventory</option>
                            <option value="more">More than 0</option>
                        </select>

                        {{-- LQS filter --}}
                        <select id="amz-score-filter" class="form-select form-select-sm" style="width:130px;" title="LQS">
                            <option value="all" selected>All LQS</option>
                            <option value="8-10">High (8-10)</option>
                            <option value="6-7">Good (6-7)</option>
                            <option value="4-5">Medium (4-5)</option>
                            <option value="1-3">Low (1-3)</option>
                            <option value="below-9">Below 9</option>
                            <option value="missing">No LQS</option>
                        </select>

                        {{-- DIL% dropdown --}}
                        <div class="amz-lqs-dropdown">
                            <button class="btn btn-light btn-sm amz-dil-toggle" type="button" id="amz-dil-btn">
                                <span class="amz-sc def"></span>DIL%
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="amz-dil-item" href="#" data-color="all">
                                    <span class="amz-sc def"></span>All DIL</a></li>
                                <li><a class="amz-dil-item" href="#" data-color="red">
                                    <span class="amz-sc red"></span>Red (&lt;25%)</a></li>
                                <li><a class="amz-dil-item" href="#" data-color="green">
                                    <span class="amz-sc green"></span>Green (25–50%)</a></li>
                                <li><a class="amz-dil-item" href="#" data-color="pink">
                                    <span class="amz-sc pink"></span>Pink (50%+)</a></li>
                            </ul>
                        </div>

                        {{-- SKU search --}}
                        <input type="text" id="amz-sku-search" class="form-control form-control-sm"
                            placeholder="Search SKU / ASIN">

                        <button type="button" id="amz-refresh-btn" class="btn btn-sm btn-outline-primary" title="Refresh">
                            <i class="fa fa-refresh"></i>
                        </button>
                        <button type="button" id="amz-export-btn" class="btn btn-sm btn-success" title="Export CSV">
                            <i class="fas fa-file-csv"></i>
                        </button>

                        <span class="badge bg-info amz-badge-chart" id="amz-total-sess-badge"
                              data-metric="total_sessions" style="color:#111;cursor:pointer;" title="Click for trend">Sessions L30: 0</span>
                        <span class="badge bg-warning amz-badge-chart" id="amz-avg-dil-badge"
                              data-metric="avg_dil" style="color:#111;cursor:pointer;"
                              title="Dilution % · Click for trend">DIL: 0%</span>
                        <span class="badge bg-success amz-badge-chart" id="amz-avg-lqs-badge"
                              data-metric="avg_lqs" style="cursor:pointer;" title="Average LQS on a 0–10 scale. Scored from the live Amazon listing; Jungle Scout is used only where a listing has not been scored yet. Click for trend">LQS: –</span>
                        <span class="badge bg-secondary amz-badge-chart" id="amz-avg-rating-badge"
                              data-metric="avg_rating" style="cursor:pointer;" title="Click for trend">Rating: –</span>
                        <span class="badge amz-badge-chart" id="amz-lqs-below9-badge"
                              data-metric="lqs_below_9_count"
                              style="cursor:pointer;background:#dc3545;color:#fff;"
                              title="SKUs with LQS score below 9 · Click for trend">&lt; 9: –</span>
                        <span class="badge" id="amz-cvr-badge"
                              style="background:#146eb4;color:#fff;cursor:pointer;" title="CVR = Total Sold ÷ Total Sessions × 100 · Click for trend">CVR: –</span>
                        @include('partials.lqs-last-updated-badge', ['lqsLastUpdated' => $lqsLastUpdated ?? null])
                        <span class="badge" id="amz-api-sync-badge"
                              style="background:#146eb4;color:#fff;cursor:pointer;user-select:none;"
                              title="Score every listing from the live Amazon API (title, bullets, images, attributes, Amazon issues)">
                            <i class="fab fa-amazon" id="amz-api-sync-icon"></i> Sync LQS
                        </span>
                        <span class="badge" id="amz-js-refresh-badge"
                              style="background:#198754;color:#fff;cursor:pointer;user-select:none;"
                              title="Pull latest LQS data from Jungle Scout API">
                            <i class="fas fa-sync-alt" id="amz-js-refresh-icon"></i>
                        </span>
                    </div>

                    <div id="lqs-pulse" data-url="{{ route('lqs.amz.rating.pulse') }}" data-lqs-url="{{ route('lqs.amz.badge.chart') }}" data-lqs-percent="0">
                        <div class="lqs-pulse-head">
                            <h6><i class="fas fa-chart-area me-1"></i> Action Taken – Rolling <span id="lqs-pulse-range-label">L30</span></h6>
                            <div class="lqs-pulse-head-right">
                                <span class="lqs-pulse-chip">Today <b id="lqs-pulse-today">0</b></span>
                                <span class="lqs-pulse-chip">Daily avg <b id="lqs-pulse-avg">0</b></span>
                                <select id="lqs-pulse-range" class="form-select form-select-sm bg-white" style="width:110px;height:26px;font-size:11px;padding:1px 8px;">
                                    <option value="7">7 Days</option>
                                    <option value="14">14 Days</option>
                                    <option value="30" selected>30 Days</option>
                                    <option value="60">60 Days</option>
                                </select>
                            </div>
                        </div>
                        <div class="lqs-pulse-body">
                            <div class="lqs-pulse-canvas"><canvas id="lqsPulseChart"></canvas></div>
                            <div class="lqs-pulse-ref">
                                <div><small style="color:#dc3545;">Highest</small><b id="lqs-pulse-highest" style="color:#dc3545;">–</b></div>
                                <div class="mid"><small style="color:#6c757d;">Median</small><b id="lqs-pulse-median" style="color:#6c757d;">–</b></div>
                                <div><small style="color:#198754;">Lowest</small><b id="lqs-pulse-lowest" style="color:#198754;">–</b></div>
                            </div>
                        </div>
                    </div>

                    <div id="amz-lqs-table"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── CVR History Chart Modal (matches all-marketplace-master design) ── --}}
    <div class="modal fade p-0" id="amzCvrChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow:hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size:13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="amzCvrChartTitle">LQS Amz – CVR (Rolling)</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="amzCvrChartRange" class="form-select form-select-sm bg-white"
                            style="width:110px;height:26px;font-size:11px;padding:1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="14">14 Days</option>
                            <option value="30">30 Days</option>
                            <option value="32" selected>32 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="amzCvrChartContainer" style="height:20vh;display:flex;align-items:stretch;">
                        <div style="flex:1;min-width:0;position:relative;">
                            <canvas id="amzCvrChart"></canvas>
                        </div>
                        <div id="amzCvrRefPanel" style="width:100px;display:flex;flex-direction:column;justify-content:center;
                                gap:8px;padding:6px 8px;border-left:1px solid #e9ecef;background:#f8f9fa;border-radius:0 4px 4px 0;">
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#dc3545;margin-bottom:1px;">Highest</div>
                                <div id="amzCvrHighest" style="font-size:13px;font-weight:700;color:#dc3545;">–</div>
                            </div>
                            <div style="text-align:center;border-top:1px dashed #adb5bd;border-bottom:1px dashed #adb5bd;padding:4px 0;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;margin-bottom:1px;">Median</div>
                                <div id="amzCvrMedian" style="font-size:13px;font-weight:700;color:#6c757d;">–</div>
                            </div>
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#198754;margin-bottom:1px;">Lowest</div>
                                <div id="amzCvrLowest" style="font-size:13px;font-weight:700;color:#198754;">–</div>
                            </div>
                        </div>
                    </div>
                    <div id="amzCvrLoading" class="text-center py-3" style="display:none;">
                        <div class="spinner-border spinner-border-sm text-primary"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data…</p>
                    </div>
                    <div id="amzCvrNoData" class="text-center py-3" style="display:none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No CVR history yet. Data is saved each time the page loads.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Action Taken Modal ── --}}
    <div class="modal fade" id="amzActionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm" style="max-width:400px;">
            <div class="modal-content" style="border-radius:10px;overflow:hidden;">
                <div class="modal-header py-2 px-3" style="background:#ff9900;">
                    <h6 class="modal-title mb-0 text-white" style="font-size:13px;">
                        <i class="fas fa-edit me-1"></i> Action Taken
                    </h6>
                    <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <p class="text-muted mb-1" style="font-size:11px;">
                        SKU: <strong id="amzActionSkuLabel" class="text-dark"></strong>
                    </p>
                    <textarea id="amzActionText" class="form-control form-control-sm" rows="3"
                        maxlength="100" placeholder="Describe the action taken… (max 100 chars)"
                        style="resize:none;font-size:12px;"></textarea>
                    <div class="d-flex justify-content-between align-items-center mt-1">
                        <small class="text-muted"><span id="amzActionCharCount">0</span>/100</small>
                        <small id="amzActionErr" class="text-danger" style="display:none;font-size:11px;"></small>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3 justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="amzActionSaveBtn" class="btn btn-sm" style="background:#ff9900;color:#fff;border-color:#e88e00;">
                        <i class="fas fa-save me-1"></i> Save
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ── History Modal ── --}}
    <div class="modal fade" id="amzHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog" style="max-width:480px;">
            <div class="modal-content" style="border-radius:10px;overflow:hidden;">
                <div class="modal-header py-2 px-3" style="background:#495057;">
                    <h6 class="modal-title mb-0 text-white" style="font-size:13px;">
                        <i class="fas fa-history me-1"></i> Action History –
                        <span id="amzHistorySkuLabel" style="font-size:11px;opacity:.85;"></span>
                    </h6>
                    <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3" style="max-height:55vh;overflow-y:auto;">
                    <div id="amzHistoryLoading" class="text-center py-3">
                        <div class="spinner-border spinner-border-sm text-secondary"></div>
                        <p class="mt-1 small text-muted mb-0">Loading history…</p>
                    </div>
                    <div id="amzHistoryList" style="display:none;"></div>
                    <div id="amzHistoryEmpty" class="text-center py-3" style="display:none;">
                        <i class="fas fa-inbox text-muted fa-2x mb-2"></i>
                        <p class="small text-muted mb-0">No actions recorded yet.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Badge Trend Chart Modal – matches all-marketplace-master design --}}
    <div class="modal fade p-0" id="amzBadgeChartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content" style="overflow:hidden;">
                <div class="modal-header bg-info text-white py-1 px-3">
                    <h6 class="modal-title mb-0" style="font-size:13px;">
                        <i class="fas fa-chart-area me-1"></i>
                        <span id="amzBadgeChartTitle">LQS Amz – Trend</span>
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <select id="amzBadgeChartRange" class="form-select form-select-sm bg-white"
                            style="width:110px;height:26px;font-size:11px;padding:1px 8px;">
                            <option value="7">7 Days</option>
                            <option value="14">14 Days</option>
                            <option value="30">30 Days</option>
                            <option value="32" selected>32 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" style="font-size:10px;" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-2">
                    <div id="amzBadgeChartContainer" style="height:20vh;display:flex;align-items:stretch;">
                        <div style="flex:1;min-width:0;position:relative;">
                            <canvas id="amzBadgeChart"></canvas>
                        </div>
                        <div id="amzBadgeRefPanel" style="width:100px;display:flex;flex-direction:column;justify-content:center;
                                gap:8px;padding:6px 8px;border-left:1px solid #e9ecef;background:#f8f9fa;border-radius:0 4px 4px 0;">
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#dc3545;margin-bottom:1px;">Highest</div>
                                <div id="amzBadgeHighest" style="font-size:13px;font-weight:700;color:#dc3545;">–</div>
                            </div>
                            <div style="text-align:center;border-top:1px dashed #adb5bd;border-bottom:1px dashed #adb5bd;padding:4px 0;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;margin-bottom:1px;">Median</div>
                                <div id="amzBadgeMedian" style="font-size:13px;font-weight:700;color:#6c757d;">–</div>
                            </div>
                            <div style="text-align:center;">
                                <div style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#198754;margin-bottom:1px;">Lowest</div>
                                <div id="amzBadgeLowest" style="font-size:13px;font-weight:700;color:#198754;">–</div>
                            </div>
                        </div>
                    </div>
                    <div id="amzBadgeLoading" class="text-center py-3" style="display:none;">
                        <div class="spinner-border spinner-border-sm text-primary"></div>
                        <p class="mt-1 text-muted small mb-0">Loading chart data…</p>
                    </div>
                    <div id="amzBadgeNoData" class="text-center py-3" style="display:none;">
                        <i class="fas fa-exclamation-circle text-warning fa-2x mb-2"></i>
                        <p class="text-muted small mb-0">No trend data yet. Data is saved each time the page loads.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        let amzTable = null;
        let amzSummaryCache = [];
        let amzAllRows = [];
        let amzApplyingFilters = false;
        let amzLoadedPasses = 0;

        function amzEsc(value) {
            return String(value || '').replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        window.amzCopySku = function (btn) {
            const sku = String((btn && btn.getAttribute('data-sku')) || '').trim();
            if (!sku || !btn) return;
            const done = function () {
                btn.classList.add('is-copied');
                btn.innerHTML = '<i class="fas fa-check"></i>';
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
                catch (err) { amzNotify('Could not copy SKU.', 'error'); }
                ta.remove();
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(sku).then(done).catch(fallback);
            } else {
                fallback();
            }
        };

        function amzNotify(msg, type) {
            if (window.toastr) {
                if (type === 'warning') toastr.warning(msg);
                else if (type === 'error') toastr.error(msg);
                else toastr.success(msg);
            } else {
                alert(msg);
            }
        }

        // ── applyFilters ────────────────────────────────────────────────
        function amzIsParentRow(d) {
            return d && (d.is_parent === true || d.is_parent === 1 || d.is_parent === '1');
        }

        function amzRowKey(d) {
            return (amzIsParentRow(d) ? 'p:' : 'c:') + String(d && d.sku != null ? d.sku : '');
        }

        function amzMatchesSearch(d, skuSearch) {
            if (!skuSearch) return true;
            const sku    = String(d.sku || '').toLowerCase();
            const asin   = String(d.asin || '').toLowerCase();
            const parent = String(d.parent || '').toLowerCase();
            return sku.includes(skuSearch) || asin.includes(skuSearch) || parent.includes(skuSearch);
        }

        function amzMatchesInv(d, invFilter) {
            if (invFilter === 'all') return true;
            const inv = parseInt(d.inv, 10) || 0;
            if (invFilter === 'zero') return inv <= 0;
            if (invFilter === 'more') return inv > 0;
            return true;
        }

        function amzMatchesLqs(d, lqsFilter) {
            if (lqsFilter === 'all') return true;
            const lqs = parseFloat(d.lqs);
            const hasLqs = d.lqs !== null && d.lqs !== '' && !isNaN(lqs);
            if (lqsFilter === 'missing') return !hasLqs;
            if (!hasLqs) return false;
            if (lqsFilter === '8-10') return lqs >= 8;
            if (lqsFilter === '6-7')  return lqs >= 6 && lqs < 8;
            if (lqsFilter === '4-5')  return lqs >= 4 && lqs < 6;
            if (lqsFilter === '1-3')  return lqs >= 1 && lqs < 4;
            if (lqsFilter === 'below-9') return lqs < 9;
            return true;
        }

        function amzMatchesDil(d, dilColor) {
            if (dilColor === 'all') return true;
            const inv = parseInt(d.inv, 10) || 0;
            const l30 = parseFloat(d.l30) || 0;
            const dil = inv === 0 ? 0 : (l30 / inv) * 100;
            if (dilColor === 'red')   return dil < 25;
            if (dilColor === 'green') return dil >= 25 && dil < 50;
            if (dilColor === 'pink')  return dil >= 50;
            return true;
        }

        function amzGetFilteredRows() {
            const skuSearch = ($('#amz-sku-search').val() || '').toLowerCase().trim();
            const rowType   = $('#amz-row-type-filter').val() || 'all';
            const invFilter = $('#amz-inv-filter').val() || 'all';
            const lqsFilter = $('#amz-score-filter').val() || 'all';
            const dilColor  = ($('.amz-dil-item.active').attr('data-color') || 'all');

            const matchingChildren = [];
            const parentKeys = {};

            amzAllRows.forEach(function(d) {
                if (amzIsParentRow(d)) return;
                if (!amzMatchesSearch(d, skuSearch)) return;
                if (!amzMatchesInv(d, invFilter)) return;
                if (!amzMatchesLqs(d, lqsFilter)) return;
                if (!amzMatchesDil(d, dilColor)) return;
                matchingChildren.push(d);
                parentKeys[String(d.parent || d.sku)] = true;
            });

            if (rowType === 'skus') {
                return matchingChildren;
            }

            const childSet = new Set(matchingChildren);

            return amzAllRows.filter(function(d) {
                if (amzIsParentRow(d)) {
                    if (rowType === 'skus') return false;
                    return !!parentKeys[String(d.sku || '')];
                }
                if (rowType === 'parents') return false;
                return childSet.has(d);
            });
        }

        function amzApplyFilters(fromUser) {
            if (!amzTable || amzApplyingFilters) return;
            if (fromUser) amzLoadedPasses = 0;

            const filtered = amzGetFilteredRows();
            const current  = amzNormalizeRows(amzTable.getData());
            const sameLen  = current.length === filtered.length;
            const sameKeys = sameLen && current.every(function(row, i) {
                return amzRowKey(row) === amzRowKey(filtered[i]);
            });

            if (!sameKeys) {
                amzApplyingFilters = true;
                try {
                    if (typeof amzTable.replaceData === 'function') {
                        amzTable.replaceData(filtered);
                    } else {
                        amzTable.setData(filtered);
                    }
                } finally {
                    amzApplyingFilters = false;
                }
            }

            amzUpdateSummary(filtered);
        }

        function amzNormalizeRows(input) {
            if (Array.isArray(input)) {
                return input.map(r => (r && typeof r.getData === 'function') ? r.getData() : (r || {}));
            }
            if (input && typeof input === 'object') {
                return Object.values(input).map(r => (r && typeof r.getData === 'function') ? r.getData() : (r || {}));
            }
            return [];
        }

        function amzUpdateSummary(input) {
            let rows;
            if (arguments.length > 0) {
                rows = amzNormalizeRows(input);
            } else if (amzTable && typeof amzTable.getData === 'function') {
                rows = amzNormalizeRows(amzTable.getData());
            } else {
                rows = amzNormalizeRows(amzAllRows.length ? amzAllRows : amzSummaryCache);
            }

            let totalInv = 0, totalL30 = 0, totalSess = 0, totalSold = 0, totalSessions = 0;
            let dilSum = 0, dilCount = 0;
            let lqsSum = 0, lqsCount = 0;
            let ratingSum = 0, ratingCount = 0;
            let lqsBelow9Count = 0;

            rows.forEach(function(row) {
                if (row.is_parent) return;
                const inv    = parseFloat(row.inv)      || 0;
                const l30    = parseFloat(row.l30)      || 0;
                const sess   = parseFloat(row.sessions) || 0;
                const lqs    = parseFloat(row.lqs);
                const hasLqs = row.lqs !== null && row.lqs !== '' && !isNaN(lqs);
                const rating = parseFloat(row.rating)   || 0;

                totalInv      += inv;
                totalL30      += l30;
                totalSess     += sess;
                totalSold     += l30;
                totalSessions += sess;

                if (inv > 0) { dilSum += (l30 / inv) * 100; dilCount++; }
                if (hasLqs) { lqsSum += lqs; lqsCount++; }
                if (rating > 0) { ratingSum += rating; ratingCount++; }
                if (hasLqs && lqs < 9) { lqsBelow9Count++; }
            });

            const avgDil    = dilCount    > 0 ? dilSum    / dilCount    : 0;
            const avgLqs    = lqsCount    > 0 ? lqsSum    / lqsCount    : 0;
            const avgRating = ratingCount > 0 ? ratingSum / ratingCount : 0;
            const cvr       = totalSessions > 0 ? (totalSold / totalSessions) * 100 : null;

            $('#amz-total-inv-badge').text('Total INV: ' + Math.round(totalInv));
            $('#amz-total-l30-badge').text('Total L30: ' + Math.round(totalL30));
            $('#amz-total-sess-badge').text('Sessions L30: ' + totalSess.toLocaleString());
            $('#amz-avg-dil-badge').text('DIL: ' + Math.round(avgDil) + '%');
            $('#amz-avg-lqs-badge').text('LQS: ' + (avgLqs > 0 ? avgLqs.toFixed(1) : '–'));
            $('#amz-avg-rating-badge').text('Rating: ' + (avgRating > 0 ? avgRating.toFixed(1) : '–'));
            $('#amz-cvr-badge').text('CVR: ' + (cvr !== null ? cvr.toFixed(1) + '%' : '–'));
            $('#amz-lqs-below9-badge').text('< 9: ' + lqsBelow9Count);
        }

        window.amzOpenMobile = function (asin) {
            window.open('/lqs/amz/mobile/' + encodeURIComponent(asin), 'amzMobile', 'width=420,height=900,menubar=no,toolbar=no,location=yes,status=no,resizable=yes,scrollbars=yes');
        };

        $(document).ready(function() {
            amzTable = new Tabulator('#amz-lqs-table', {
                ajaxURL: '{{ route("lqs.amz.data") }}',
                ajaxResponse: function(url, params, response) {
                    if (!Array.isArray(response)) {
                        amzNotify((response && response.error) || 'Failed to load LQS Amz data', 'error');
                        amzAllRows = [];
                        amzSummaryCache = [];
                        return [];
                    }
                    amzAllRows = amzNormalizeRows(response);
                    amzLoadedPasses = 0;
                    amzSummaryCache = amzAllRows;
                    amzUpdateSummary(amzAllRows);
                    return amzAllRows;
                },
                layout: 'fitDataStretch',
                filterMode: 'local',
                paginationMode: 'local',
                sortMode: 'local',
                pagination: true,
                paginationSize: 100,
                initialSort: [],
                rowFormatter: function(row) {
                    if (row.getData().is_parent === true) {
                        row.getElement().classList.add('amz-lqs-parent-row');
                    }
                },
                columns: [
                    {
                        title: 'Parent',
                        field: 'parent',
                        width: 120,
                        frozen: true,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const v = cell.getValue() || '';
                            if (!v) return '<span style="color:#adb5bd;">–</span>';
                            return `<span style="color:#0d6efd;font-size:11px;font-weight:600;">${v}</span>`;
                        }
                    },
                    {
                        title: 'Image',
                        field: 'image',
                        width: 60,
                        headerSort: false,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            const src = cell.getValue();
                            if (d.is_parent) return '';
                            const asin = d.asin || '';
                            const imgTag = src
                                ? `<img src="${src}" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:4px;" onerror="this.style.display='none'">`
                                : `<span style="color:#adb5bd;font-size:10px;">No img</span>`;
                            return asin
                                ? `<a href="https://www.amazon.com/dp/${asin}" target="_blank" title="View on Amz">${imgTag}</a>`
                                : imgTag;
                        }
                    },
                    {
                        title: 'SKU',
                        field: 'sku',
                        minWidth: 180,
                        frozen: true,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            const val = String(cell.getValue() || '');
                            if (!val) return '';
                            const textStyle = d.is_parent
                                ? 'color:#664d03;font-size:13px;font-weight:700;'
                                : 'font-weight:600;';
                            return '<span class="amz-sku-cell">'
                                + '<span class="amz-sku-text" style="' + textStyle + '">' + amzEsc(val) + '</span>'
                                + '<button type="button" class="amz-copy-sku" title="Copy SKU" aria-label="Copy SKU" data-sku="' + amzEsc(val) + '"'
                                + ' onclick="event.stopPropagation();amzCopySku(this)"><i class="fas fa-copy"></i></button>'
                                + '</span>';
                        }
                    },
                    {
                        title: 'ASIN',
                        field: 'asin',
                        width: 118,
                        formatter: function(cell) {
                            const d    = cell.getRow().getData();
                            const asin = String(cell.getValue() || '').replace(/[^A-Za-z0-9]/g, '');
                            if (d.is_parent || !asin) return '<span style="color:#adb5bd;">–</span>';
                            const desk = 'https://www.amazon.com/dp/' + asin;
                            return '<div class="amz-asin-cell">'
                                + '<span class="amz-asin-code">' + asin + '</span>'
                                + '<span class="amz-asin-views">'
                                + '<button type="button" class="amz-asin-btn" title="Desktop view" aria-label="Desktop view"'
                                + ' onclick="event.stopPropagation();window.open(\'' + desk + '\',\'_blank\',\'noopener\')"><i class="fas fa-desktop"></i></button>'
                                + '<button type="button" class="amz-asin-btn amz-asin-btn-m" title="Mobile view" aria-label="Mobile view"'
                                + ' onclick="event.stopPropagation();amzOpenMobile(\'' + asin + '\')"><i class="fas fa-mobile-screen-button"></i></button>'
                                + '</span></div>';
                        }
                    },
                    {
                        title: 'INV',
                        field: 'inv',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 55,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            const val = parseInt(cell.getValue(), 10) || 0;
                            if (d.is_parent) return `<span style="font-weight:700;">${val}</span>`;
                            if (val === 0) return `<span style="color:#dc3545;font-weight:600;">0</span>`;
                            return `<span style="font-weight:600;">${val}</span>`;
                        }
                    },
                    {
                        title: 'L30',
                        field: 'l30',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 55,
                        formatter: function(cell) {
                            const val = parseInt(cell.getValue(), 10) || 0;
                            return `<span style="font-weight:600;">${val}</span>`;
                        }
                    },
                    {
                        title: 'Sessions L30',
                        field: 'sessions',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 70,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const val = parseInt(cell.getValue(), 10) || 0;
                            if (val === 0) return '<span style="color:#adb5bd;">–</span>';
                            return `<span style="font-weight:600;">${val.toLocaleString()}</span>`;
                        }
                    },
                    {
                        title: 'DIL%',
                        field: 'dil_percent',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 55,
                        formatter: function(cell) {
                            const row   = cell.getRow().getData();
                            const inv   = parseFloat(row.inv) || 0;
                            const l30   = parseFloat(row.l30) || 0;
                            if (inv === 0) return `<span style="color:#6c757d;">0%</span>`;
                            const dil   = (l30 / inv) * 100;
                            const color = dil < 25 ? '#dc3545' : dil < 50 ? '#28a745' : '#e83e8c';
                            return `<span style="color:${color};font-weight:600;">${Math.round(dil)}%</span>`;
                        }
                    },
                    {
                        title: 'Price',
                        field: 'price',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 65,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const val = parseFloat(cell.getValue()) || 0;
                            if (val === 0) return '<span style="color:#adb5bd;">–</span>';
                            return `<span style="font-weight:600;">$${val.toFixed(2)}</span>`;
                        }
                    },
                    {
                        title: 'Rating',
                        field: 'rating',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 60,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const val = parseFloat(cell.getValue()) || 0;
                            if (!val) return '<span style="color:#adb5bd;">–</span>';
                            const color = val >= 4.5 ? '#28a745' : val >= 4.0 ? '#3591dc' : val >= 3.5 ? '#ffc107' : '#dc3545';
                            return `<span style="color:${color};font-weight:600;">★ ${val.toFixed(1)}</span>`;
                        }
                    },
                    {
                        title: 'Reviews',
                        field: 'reviews',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 65,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const raw = cell.getValue();
                            if (raw === null || raw === undefined || raw === '') {
                                return '<span style="color:#adb5bd;">–</span>';
                            }
                            const val = parseInt(raw, 10);
                            if (isNaN(val)) return '<span style="color:#adb5bd;">–</span>';
                            return `<span style="font-weight:600;">${val.toLocaleString()}</span>`;
                        }
                    },
                    {
                        title: 'Avg CVR',
                        field: 'cvr',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 65,
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            const val = parseFloat(cell.getValue());
                            if (val === null || val === undefined || isNaN(val)) {
                                return '<span style="color:#adb5bd;">–</span>';
                            }
                            let color = '#6c757d';
                            if (val >= 15)      color = '#28a745';
                            else if (val >= 10) color = '#3591dc';
                            else if (val >= 5)  color = '#ffc107';
                            else                color = '#dc3545';
                            return `<span style="color:${color};font-weight:700;">${val.toFixed(1)}%</span>`;
                        }
                    },
                    {
                        title: 'LQS',
                        field: 'lqs',
                        sorter: 'number',
                        hozAlign: 'center',
                        width: 62,
                        headerTooltip: 'Listing quality score, 0–10. Scored from the live Amazon listing (title, bullets, images, attributes, Amazon issues). Jungle Scout is the fallback where a listing has not been scored yet.',
                        formatter: function(cell) {
                            const d   = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const lqs = parseFloat(cell.getValue());
                            if (!lqs || isNaN(lqs)) return '<span style="color:#adb5bd;">–</span>';
                            let color = '#6c757d';
                            if (lqs >= 8)      color = '#28a745';
                            else if (lqs >= 6) color = '#3591dc';
                            else if (lqs >= 4) color = '#ffc107';
                            else               color = '#dc3545';
                            const label = Number.isInteger(lqs) ? lqs : lqs.toFixed(1);
                            const src   = d.lqs_source === 'amazon_api' ? 'Amazon listing API' : 'Jungle Scout (not yet scored from the API)';
                            const tip   = ('Source: ' + src + (d.lqs_tip ? '\n\nTo improve:\n' + d.lqs_tip : ''))
                                .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                            const mark  = d.lqs_source === 'amazon_api' ? '' : '<sup style="color:#adb5bd;">js</sup>';
                            return `<span title="${tip}" style="color:${color};font-weight:700;font-size:13px;">${label}</span>${mark}`;
                        }
                    },
                    {
                        title: 'Action Taken',
                        field: 'has_action',
                        hozAlign: 'center',
                        headerSort: false,
                        width: 72,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return '';
                            const active = d.has_action;
                            const cls    = active ? 'has-action' : 'no-action';
                            const tip    = active
                                ? `Last: ${d.latest_action_user} – ${d.latest_action_date}`
                                : 'No action recorded. Click to add.';
                            return `<span class="amz-action-dot ${cls}" data-sku="${d.sku}" title="${tip}"></span>`;
                        },
                        cellClick: function(e, cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent) return;
                            amzOpenActionModal(d.sku, cell);
                        }
                    },
                    {
                        title: 'History',
                        field: 'latest_action_text',
                        headerSort: false,
                        width: 160,
                        formatter: function(cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent || !d.has_action) {
                                return '<span style="color:#adb5bd;font-size:10px;">–</span>';
                            }
                            return `<div class="amz-history-cell" data-sku="${d.sku}" title="Click to see full history">
                                <span class="amz-hist-user">${d.latest_action_user || ''}</span>
                                <span class="amz-hist-date"> · ${d.latest_action_date || ''}</span><br>
                                <span class="amz-hist-text">${d.latest_action_text || ''}</span>
                                <span class="amz-hist-more">▶ Full history</span>
                            </div>`;
                        },
                        cellClick: function(e, cell) {
                            const d = cell.getRow().getData();
                            if (d.is_parent || !d.has_action) return;
                            amzOpenHistoryModal(d.sku);
                        }
                    }
                ],
                dataLoaded: function() {
                    // Re-filtering reloads the table, which fires this again. Allow only a couple of passes so a
                    // filter that never settles can never loop and freeze the page.
                    if (amzApplyingFilters || ++amzLoadedPasses > 3) {
                        return;
                    }
                    amzApplyFilters();
                }
            });

            // ── Filter events ──────────────────────────────────────────
            $('#amz-sku-search').on('input', function()      { amzApplyFilters(true); });
            $('#amz-row-type-filter').on('change', function() { amzApplyFilters(true); });
            $('#amz-inv-filter').on('change',    function()  { amzApplyFilters(true); });
            $('#amz-score-filter').on('change',  function()  { amzApplyFilters(true); });

            // DIL dropdown
            $(document).on('click', '.amz-dil-toggle', function(e) {
                e.stopPropagation();
                $(this).closest('.amz-lqs-dropdown').toggleClass('show');
            });
            $(document).on('click', '.amz-dil-item', function(e) {
                e.preventDefault(); e.stopPropagation();
                $('.amz-dil-item').removeClass('active');
                $(this).addClass('active');
                const circle = $(this).find('.amz-sc').clone();
                $('#amz-dil-btn').html('').append(circle).append('DIL%');
                $(this).closest('.amz-lqs-dropdown').removeClass('show');
                amzApplyFilters(true);
            });
            $(document).on('click', function() {
                $('.amz-lqs-dropdown').removeClass('show');
            });

            $('#amz-refresh-btn').on('click', function() {
                amzTable.setData('{{ route("lqs.amz.data") }}');
            });
            $('#amz-export-btn').on('click', function() {
                amzTable.download('csv', 'lqs_amz_data.csv');
            });

            // ── CVR Badge History Chart ───────────────────────────────
            let amzCvrChartInstance = null;
            let amzCvrChartDays     = 32;
            let amzCvrAjax          = null;

            function amzCvrFmt(v) {
                return (Number(v) || 0).toFixed(1) + '%';
            }

            function amzCvrRangeLabel(d) {
                return d === 0 ? 'Lifetime' : ('L' + d);
            }

            function amzRenderCvrChart(data) {
                const labels = data.map(d => d.date);
                const values = data.map(d => Number(d.value) || 0);

                const dataMin = Math.min(...values);
                const dataMax = Math.max(...values);
                const sorted  = [...values].sort((a, b) => a - b);
                const mid     = Math.floor(sorted.length / 2);
                const median  = sorted.length % 2 !== 0
                    ? sorted[mid]
                    : (sorted[mid - 1] + sorted[mid]) / 2;

                const range = dataMax - dataMin || 1;
                const yMin  = Math.max(0, dataMin - range * 0.1);
                const yMax  = dataMax + range * 0.1;

                // Right panel
                document.getElementById('amzCvrHighest').textContent = amzCvrFmt(dataMax);
                document.getElementById('amzCvrMedian').textContent  = amzCvrFmt(median);
                document.getElementById('amzCvrLowest').textContent  = amzCvrFmt(dataMin);

                // Dot colors: green=up, red=down vs previous day
                const dotColors = values.map((v, i) => {
                    if (i === 0) return '#6c757d';
                    return v > values[i - 1] ? '#28a745' : v < values[i - 1] ? '#dc3545' : '#6c757d';
                });

                const labelColors = values.map(v => v === 0 ? '#198754' : v > 0 ? '#dc3545' : '#6c757d');

                // Median dashed line plugin (matches all-marketplace-master)
                const medianLinePlugin = {
                    id: 'amzCvrMedianLine',
                    afterDraw(chart) {
                        const yScale = chart.scales.y;
                        const xScale = chart.scales.x;
                        const c      = chart.ctx;
                        const yPx    = yScale.getPixelForValue(median);
                        c.save();
                        c.setLineDash([6, 4]);
                        c.strokeStyle = '#6c757d';
                        c.lineWidth   = 1.2;
                        c.beginPath();
                        c.moveTo(xScale.left, yPx);
                        c.lineTo(xScale.right, yPx);
                        c.stroke();
                        c.restore();
                    }
                };

                // Value labels plugin (alternating -10 / -20 offsets)
                const valueLabelsPlugin = {
                    id: 'amzCvrValueLabels',
                    afterDatasetsDraw(chart) {
                        const dataset = chart.data.datasets[0];
                        const meta    = chart.getDatasetMeta(0);
                        const c       = chart.ctx;
                        c.save();
                        c.font          = 'bold 11px Inter, system-ui, sans-serif';
                        c.textAlign     = 'center';
                        c.textBaseline  = 'bottom';
                        meta.data.forEach((point, i) => {
                            const offsetY = (i % 2 === 0) ? -10 : -20;
                            c.fillStyle   = labelColors[i];
                            c.fillText(amzCvrFmt(dataset.data[i]), point.x, point.y + offsetY);
                        });
                        c.restore();
                    }
                };

                const ctx = document.getElementById('amzCvrChart').getContext('2d');
                if (amzCvrChartInstance) amzCvrChartInstance.destroy();

                amzCvrChartInstance = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [{
                            label: 'CVR',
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
                                bodyFont:  { size: 10 },
                                padding:   6,
                                callbacks: {
                                    label: function(ctx) {
                                        const i = ctx.dataIndex;
                                        const parts = ['Value: ' + amzCvrFmt(ctx.raw)];
                                        if (i > 0) {
                                            const diff  = ctx.raw - values[i - 1];
                                            const arrow = diff > 0 ? '▲' : diff < 0 ? '▼' : '▬';
                                            parts.push('vs Yesterday: ' + arrow + ' ' + amzCvrFmt(Math.abs(diff)));
                                        }
                                        if (i >= 7) {
                                            const diff7  = ctx.raw - values[i - 7];
                                            const arrow7 = diff7 > 0 ? '▲' : diff7 < 0 ? '▼' : '▬';
                                            parts.push('vs 7d Ago: ' + arrow7 + ' ' + amzCvrFmt(Math.abs(diff7)));
                                        }
                                        return parts;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                min: yMin, max: yMax,
                                ticks: { font: { size: 9 }, callback: v => amzCvrFmt(v) }
                            },
                            x: {
                                ticks: {
                                    maxRotation: 45, minRotation: 45,
                                    autoSkip: labels.length > 14,
                                    maxTicksLimit: labels.length > 14 ? 14 : labels.length,
                                    font: { size: 8 }
                                }
                            }
                        }
                    }
                });

                $('#amzCvrChartContainer').show();
            }

            function amzLoadCvrChart() {
                if (amzCvrAjax) amzCvrAjax.abort();
                $('#amzCvrChartContainer,#amzCvrNoData').hide();
                $('#amzCvrLoading').show();

                amzCvrAjax = $.ajax({
                    url: '{{ route("lqs.amz.cvr.history") }}',
                    method: 'GET',
                    data: { days: amzCvrChartDays },
                    success: function(res) {
                        amzCvrAjax = null;
                        $('#amzCvrLoading').hide();
                        if (res.success && res.data && res.data.length) {
                            amzRenderCvrChart(res.data);
                        } else {
                            $('#amzCvrNoData').show();
                        }
                    },
                    error: function() {
                        amzCvrAjax = null;
                        $('#amzCvrLoading').hide();
                        $('#amzCvrNoData').show();
                    }
                });
            }

            $('#amz-cvr-badge').on('click', function() {
                amzCvrChartDays = 32;
                $('#amzCvrChartRange').val('32');
                $('#amzCvrChartTitle').text('LQS Amz – CVR (Rolling L32)');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('amzCvrChartModal')).show();
                amzLoadCvrChart();
            });

            // ── Amazon API LQS sync badge ──────────────────────────────
            let amzApiSyncTimer = null;
            function amzApiSyncPoll() {
                $.getJSON('{{ route("lqs.amz.api.sync.status") }}', function(res) {
                    const $badge = $('#amz-api-sync-badge');
                    if (res.running) {
                        const done = (res.done || 0) + (res.failed || 0);
                        $badge.html('<i class="fab fa-amazon fa-beat"></i> ' + done + (res.total ? '/' + res.total : '') + '…');
                        return;
                    }
                    clearInterval(amzApiSyncTimer);
                    amzApiSyncTimer = null;
                    $badge.data('running', false).css({ opacity: '1', cursor: 'pointer' })
                          .html('<i class="fab fa-amazon"></i> Sync LQS');
                    amzTable.setData('{{ route("lqs.amz.data") }}');
                    amzNotify(res.message || 'Amazon LQS sync finished.', res.failed ? 'warning' : 'success');
                });
            }
            $('#amz-api-sync-badge').on('click', function() {
                const $badge = $(this);
                if ($badge.data('running')) return;
                $badge.data('running', true).css({ opacity: '0.7', cursor: 'not-allowed' });
                $.ajax({
                    url: '{{ route("lqs.amz.api.sync") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        if (res.success) {
                            amzNotify(res.message || 'Amazon LQS sync started.', 'success');
                            amzApiSyncTimer = setInterval(amzApiSyncPoll, 5000);
                            setTimeout(amzApiSyncPoll, 1500);
                        } else {
                            $badge.data('running', false).css({ opacity: '1', cursor: 'pointer' });
                            amzNotify(res.message || 'Could not start the sync.', 'error');
                        }
                    },
                    error: function(xhr) {
                        $badge.data('running', false).css({ opacity: '1', cursor: 'pointer' });
                        amzNotify((xhr.responseJSON && xhr.responseJSON.message) || 'Could not start the sync.', 'error');
                    }
                });
            });

            // ── Jungle Scout Refresh badge ─────────────────────────────
            $('#amz-js-refresh-badge').on('click', function() {
                const $badge = $(this);
                const $icon  = $('#amz-js-refresh-icon');

                if ($badge.data('running')) return;
                $badge.data('running', true)
                      .css({ opacity: '0.7', cursor: 'not-allowed' });
                $icon.addClass('fa-spin');

                $.ajax({
                    url: '{{ route("lqs.amz.refresh.js") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function(res) {
                        amzTable.setData('{{ route("lqs.amz.data") }}');
                        if (res.success) {
                            amzNotify(res.message || 'Jungle Scout refresh is running. Reload in a few minutes.', 'success');
                        } else {
                            amzNotify(res.message || 'Refresh failed.', 'error');
                        }
                    },
                    error: function(xhr) {
                        amzTable.setData('{{ route("lqs.amz.data") }}');
                        const msg = (xhr.responseJSON && xhr.responseJSON.message)
                            ? xhr.responseJSON.message
                            : 'Failed to trigger refresh. Please try again.';
                        amzNotify(msg, 'error');
                    },
                    complete: function() {
                        setTimeout(function() {
                            $icon.removeClass('fa-spin');
                            $badge.data('running', false)
                                  .css({ opacity: '1', cursor: 'pointer' });
                        }, 4000);
                    }
                });
            });

            $(document).on('change', '#amzCvrChartRange', function() {
                const d = parseInt($(this).val(), 10);
                if (d === amzCvrChartDays) return;
                amzCvrChartDays = d;
                $('#amzCvrChartTitle').text('LQS Amz – CVR (Rolling ' + amzCvrRangeLabel(d) + ')');
                amzLoadCvrChart();
            });

            // ── Action Taken modal ────────────────────────────────────
            let amzActionCurrentSku  = null;
            let amzActionCurrentCell = null;

            window.amzOpenActionModal = function(sku, cell) {
                amzActionCurrentSku  = sku;
                amzActionCurrentCell = cell;
                $('#amzActionSkuLabel').text(sku);
                $('#amzActionText').val('').trigger('input');
                $('#amzActionErr').hide();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('amzActionModal')).show();
                setTimeout(() => $('#amzActionText').focus(), 350);
            };

            $('#amzActionText').on('input', function() {
                $('#amzActionCharCount').text($(this).val().length);
            });

            $('#amzActionSaveBtn').on('click', function() {
                const text = $('#amzActionText').val().trim();
                if (!text) {
                    $('#amzActionErr').text('Please enter an action.').show();
                    return;
                }
                const $btn = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving…');

                $.ajax({
                    url: '{{ route("lqs.amz.action.save") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    data: { sku: amzActionCurrentSku, action: text },
                    success: function(res) {
                        if (res.success && amzActionCurrentCell) {
                            // Update the row data in Tabulator
                            const row = amzActionCurrentCell.getRow();
                            row.update({
                                has_action:         true,
                                latest_action_text: res.action,
                                latest_action_user: res.user_name,
                                latest_action_date: res.created_at,
                            });
                        }
                        bootstrap.Modal.getInstance(document.getElementById('amzActionModal')).hide();
                        amzNotify('Action saved!', 'success');
                        if (window.lqsReloadPulse) window.lqsReloadPulse();
                    },
                    error: function() {
                        $('#amzActionErr').text('Failed to save. Please try again.').show();
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Save');
                    }
                });
            });

            // ── History modal ─────────────────────────────────────────
            window.amzOpenHistoryModal = function(sku) {
                $('#amzHistorySkuLabel').text(sku);
                $('#amzHistoryList').hide().empty();
                $('#amzHistoryEmpty').hide();
                $('#amzHistoryLoading').show();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('amzHistoryModal')).show();

                $.ajax({
                    url: '/lqs/amz/action-history/' + encodeURIComponent(sku),
                    method: 'GET',
                    success: function(res) {
                        $('#amzHistoryLoading').hide();
                        const rows = (res.data || []).slice().sort(function(a, b) {
                            return (Number(b.created_ts) || 0) - (Number(a.created_ts) || 0);
                        });
                        if (!res.success || !rows.length) {
                            $('#amzHistoryEmpty').show();
                            return;
                        }
                        const esc = function(v) {
                            return String(v == null ? '' : v)
                                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                        };
                        const html = rows.map(function(e, i) {
                            return '<div class="amz-hist-entry">'
                                + '<div class="amz-he-meta">'
                                + '<i class="fas fa-clock me-1"></i>' + esc(e.created_at)
                                + (i === 0 ? ' <span class="amz-he-latest">Latest</span>' : '')
                                + '<br><i class="fas fa-user-circle me-1"></i>' + esc(e.user_name)
                                + '</div>'
                                + '<div class="amz-he-text">' + esc(e.action) + '</div>'
                                + '</div>';
                        }).join('');
                        $('#amzHistoryList').html(html).show();
                    },
                    error: function() {
                        $('#amzHistoryLoading').hide();
                        $('#amzHistoryEmpty').show();
                    }
                });
            };

            // ── Badge Trend Chart (all-marketplace-master design) ─────
            let amzBadgeChartInstance = null;
            let amzMetric    = '';
            let amzChartDays = 32;
            let amzChartAjax = null;

            const amzBadgeLabels = {
                total_inv:          'Total INV',
                total_l30:          'Total L30',
                total_sessions:     'Sessions L30',
                avg_dil:            'DIL%',
                avg_lqs:            'LQS',
                avg_rating:         'Rating',
                lqs_below_9_count:  'LQS < 9'
            };

            function amzBadgeFmt(v) {
                const n = Number(v) || 0;
                if (amzMetric === 'avg_lqs')           return n.toFixed(1);
                if (amzMetric === 'avg_dil')           return Math.round(n) + '%';
                if (amzMetric === 'avg_rating')        return n.toFixed(1) + ' ★';
                if (amzMetric === 'lqs_below_9_count') return Math.round(n) + ' SKUs';
                return Math.round(n).toLocaleString('en-US');
            }

            function amzBadgeRangeLabel(d) {
                return d === 0 ? 'Lifetime' : ('L' + d);
            }

            function amzRenderBadgeChart(data) {
                const labels  = data.map(d => d.date);
                const values  = data.map(d => Number(d.value) || 0);
                const dataMin = Math.min(...values);
                const dataMax = Math.max(...values);
                const sorted  = [...values].sort((a, b) => a - b);
                const mid     = Math.floor(sorted.length / 2);
                const median  = sorted.length % 2 !== 0
                    ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;

                const range = dataMax - dataMin || 1;
                const yMin  = Math.max(0, dataMin - range * 0.1);
                const yMax  = dataMax + range * 0.1;

                // Right reference panel
                document.getElementById('amzBadgeHighest').textContent = amzBadgeFmt(dataMax);
                document.getElementById('amzBadgeMedian').textContent  = amzBadgeFmt(median);
                document.getElementById('amzBadgeLowest').textContent  = amzBadgeFmt(dataMin);

                // Dot colors: green=up, red=down vs previous day
                const dotColors = values.map((v, i) =>
                    i === 0 ? '#6c757d' : v > values[i-1] ? '#28a745' : v < values[i-1] ? '#dc3545' : '#6c757d'
                );
                const labelColors = values.map(v => v === 0 ? '#198754' : v > 0 ? '#dc3545' : '#6c757d');

                // Median dashed line plugin
                const medianLinePlugin = {
                    id: 'amzBadgeMedianLine',
                    afterDraw(chart) {
                        const yScale = chart.scales.y, xScale = chart.scales.x, c = chart.ctx;
                        const yPx = yScale.getPixelForValue(median);
                        c.save();
                        c.setLineDash([6, 4]); c.strokeStyle = '#6c757d'; c.lineWidth = 1.2;
                        c.beginPath(); c.moveTo(xScale.left, yPx); c.lineTo(xScale.right, yPx); c.stroke();
                        c.restore();
                    }
                };

                // Value labels plugin (alternating -10 / -20 offsets)
                const valueLabelsPlugin = {
                    id: 'amzBadgeValueLabels',
                    afterDatasetsDraw(chart) {
                        const dataset = chart.data.datasets[0];
                        const meta = chart.getDatasetMeta(0);
                        const c = chart.ctx;
                        c.save();
                        c.font = 'bold 11px Inter, system-ui, sans-serif';
                        c.textAlign = 'center'; c.textBaseline = 'bottom';
                        meta.data.forEach((point, i) => {
                            const offsetY = (i % 2 === 0) ? -10 : -20;
                            c.fillStyle = labelColors[i];
                            c.fillText(amzBadgeFmt(dataset.data[i]), point.x, point.y + offsetY);
                        });
                        c.restore();
                    }
                };

                const ctx = document.getElementById('amzBadgeChart').getContext('2d');
                if (amzBadgeChartInstance) amzBadgeChartInstance.destroy();

                amzBadgeChartInstance = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [{
                            label: amzBadgeLabels[amzMetric] || amzMetric,
                            data: values,
                            backgroundColor: 'rgba(108,117,125,0.08)',
                            borderColor: '#adb5bd',
                            borderWidth: 1.5,
                            fill: true, tension: 0.3,
                            pointRadius: 3, pointHoverRadius: 5,
                            pointBackgroundColor: dotColors,
                            pointBorderColor: dotColors,
                            pointBorderWidth: 1.5
                        }]
                    },
                    plugins: [medianLinePlugin, valueLabelsPlugin],
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        layout: { padding: { top: 26, left: 2, right: 2, bottom: 2 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                titleFont: { size: 10 }, bodyFont: { size: 10 }, padding: 6,
                                callbacks: {
                                    label: function(ctx) {
                                        const i = ctx.dataIndex;
                                        const parts = ['Value: ' + amzBadgeFmt(ctx.raw)];
                                        if (i > 0) {
                                            const diff = ctx.raw - values[i - 1];
                                            parts.push('vs Yesterday: ' + (diff > 0 ? '▲' : diff < 0 ? '▼' : '▬') + ' ' + amzBadgeFmt(Math.abs(diff)));
                                        }
                                        if (i >= 7) {
                                            const diff7 = ctx.raw - values[i - 7];
                                            parts.push('vs 7d Ago: ' + (diff7 > 0 ? '▲' : diff7 < 0 ? '▼' : '▬') + ' ' + amzBadgeFmt(Math.abs(diff7)));
                                        }
                                        return parts;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                min: yMin, max: yMax,
                                ticks: { font: { size: 9 }, callback: v => amzBadgeFmt(v) }
                            },
                            x: {
                                ticks: {
                                    maxRotation: 45, minRotation: 45,
                                    autoSkip: labels.length > 14,
                                    maxTicksLimit: labels.length > 14 ? 14 : labels.length,
                                    font: { size: 8 }
                                }
                            }
                        }
                    }
                });

                $('#amzBadgeChartContainer').show();
            }

            function amzLoadBadgeChart() {
                if (!amzMetric) return;
                if (amzChartAjax) amzChartAjax.abort();
                $('#amzBadgeChartContainer,#amzBadgeNoData').hide();
                $('#amzBadgeLoading').show();

                amzChartAjax = $.ajax({
                    url: '{{ route("lqs.amz.badge.chart") }}',
                    method: 'GET',
                    data: { metric: amzMetric, days: amzChartDays },
                    success: function(res) {
                        amzChartAjax = null;
                        $('#amzBadgeLoading').hide();
                        const pts = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                        if (pts.length) {
                            amzRenderBadgeChart(pts);
                        } else {
                            $('#amzBadgeNoData').show();
                        }
                    },
                    error: function() {
                        amzChartAjax = null;
                        $('#amzBadgeLoading').hide();
                        $('#amzBadgeNoData').show();
                    }
                });
            }

            $(document).on('click', '.amz-badge-chart', function() {
                amzMetric    = $(this).data('metric');
                amzChartDays = 32;
                $('#amzBadgeChartRange').val('32');
                $('#amzBadgeChartTitle').text('LQS Amz – ' + (amzBadgeLabels[amzMetric] || amzMetric) + ' (Rolling L32)');
                bootstrap.Modal.getOrCreateInstance(document.getElementById('amzBadgeChartModal')).show();
                amzLoadBadgeChart();
            });

            $(document).on('change', '#amzBadgeChartRange', function() {
                const d = parseInt($(this).val(), 10);
                if (d === amzChartDays) return;
                amzChartDays = d;
                $('#amzBadgeChartTitle').text(
                    'LQS Amz – ' + (amzBadgeLabels[amzMetric] || amzMetric) + ' (Rolling ' + amzBadgeRangeLabel(d) + ')'
                );
                amzLoadBadgeChart();
            });

            @include('market-places.lqs._pulse_script')
        });
    </script>
@endsection
