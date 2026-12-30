@extends('layouts.vertical', ['title' => 'CJ Dropshipping Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        #cjdropshipping-analytics-wrap .tabulator {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            font-size: 13px;
            background: #fff;
        }
        #cjdropshipping-analytics-wrap .tabulator .tabulator-header {
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        #cjdropshipping-analytics-wrap .tabulator-col .tabulator-col-sorter { display: none !important; }
        #cjdropshipping-analytics-wrap .tabulator .tabulator-header .tabulator-col {
            background: #f8f9fa !important;
            border-right: 1px solid #e9ecef;
            font-weight: 700;
        }
        #cjdropshipping-analytics-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            transform: rotate(180deg);
            white-space: nowrap;
            height: 78px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
            padding: 6px 4px;
        }
        #cjdropshipping-analytics-wrap .tabulator .tabulator-row .tabulator-cell {
            padding: 6px 8px !important;
            border-right: 1px solid #f1f5f9;
        }
        /* One compact, wrapping toolbar: badges + filters + buttons share the same rows (2 rows on a normal screen). */
        #cj-toolbar { row-gap: 4px !important; column-gap: 4px !important; }
        #cj-toolbar .badge {
            font-size: .72rem;
            white-space: nowrap;
            font-weight: 700;
            padding: .3rem .5rem !important;
        }
        #cj-toolbar .form-select,
        #cj-toolbar .form-control {
            font-size: .78rem;
            height: 28px;
            padding-top: .1rem;
            padding-bottom: .1rem;
            width: auto !important;
        }
        #cj-toolbar .form-select { padding-left: .4rem; padding-right: 1.5rem; }
        #cj-toolbar .form-control { width: 105px !important; }
        #cj-toolbar .btn { font-size: .78rem; padding: .22rem .5rem; line-height: 1.3; }
        .card-loader-overlay {
            position: absolute;
            inset: 0;
            background: rgba(255, 255, 255, 0.78);
            z-index: 20;
            display: none;
            align-items: center;
            justify-content: center;
            border-radius: 0.375rem;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'CJ Dropshipping Analytics',
        'sub_title' => 'CJ Dropshipping',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card position-relative shadow-sm">
                <div id="cj-loader" class="card-loader-overlay">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
                <div class="card-body">
                    <div id="cj-toolbar" data-tcb-toolbar class="d-flex align-items-center flex-wrap mb-2">
                        <div id="analytics-cards">
                            <x-analytics-card title="Inventory & Listing">
                                <span class="badge bg-dark" id="cj-rows-badge">Row: 0</span>
                                <span class="badge" style="background:#0d9488;color:#fff;" id="cj-inv-badge">INV: 0</span>
                                <span class="badge" style="background:#0369a1;color:#fff;" id="cj-ovl30-badge">OV L30: 0</span>
                                @include('partials.analytics-dil-badge', ['dilChannel' => 'cjdropshipping'])
                            </x-analytics-card>
                            <x-analytics-card title="Profit & ROI">
                                <span class="badge" style="background:#dc3545;color:#fff;" id="cj-gpft-badge"
                                    title="GPFT = total gross profit ÷ total Price of the visible SKUs (one unit each)">GPFT: 0%</span>
                                <span class="badge" style="background:#6f42c1;color:#fff;" id="cj-roi-badge"
                                    title="ROI = total gross profit ÷ total LP of the visible SKUs (one unit each)">ROI: 0%</span>
                            </x-analytics-card>
                            <x-analytics-card title="Listing Alerts">
                                <span class="badge" style="background:#dc3545;color:#fff;cursor:pointer;" id="cj-missing-badge"
                                    title="Click to show only SKUs with inventory but no price on the uploaded CJ sheet"><i class="fas fa-exclamation-triangle"></i> Missing: 0</span>
                                <x-analytics-push-price unavailable="CJ supports saving suggested prices only." />
                            </x-analytics-card>
                        </div>
                        <select id="cj-inventory-filter" class="form-select form-select-sm">
                            <option value="all">All INV</option>
                            <option value="zero">INV = 0</option>
                            <option value="more" selected>INV &gt; 0</option>
                        </select>
                        <select id="cj-row-type" class="form-select form-select-sm" style="width:120px;" title="SKU or parent row">
                            <option value="all">Row</option>
                            <option value="sku" selected>Child Only</option>
                            <option value="row">Parent Only</option>
                        </select>
                        <select id="cj-gpft-filter" class="form-select form-select-sm" style="width:100px;" title="GPFT% of the CJ Price">
                            <option value="all">GPFT%</option>
                            <option value="negative">Negative</option>
                            <option value="0-10">0-10%</option>
                            <option value="10-20">10-20%</option>
                            <option value="20-30">20-30%</option>
                            <option value="30-40">30-40%</option>
                            <option value="40-50">40-50%</option>
                            <option value="50plus">Above 50%</option>
                        </select>
                        <select id="cj-dil-filter" class="form-select form-select-sm" style="width:110px;">
                            <option value="all">DIL%</option>
                            <option value="red">Red (&lt;25%)</option>
                            <option value="green">Green (25–50%)</option>
                            <option value="pink">Pink (50%+)</option>
                        </select>
                        <select id="cj-nroi-filter" class="form-select form-select-sm" style="width:100px;" title="NROI% — same bands as the NROI% colours">
                            <option value="all">NROI%</option>
                            <option value="lt-40">&lt; 40%</option>
                            <option value="40-70">40–70%</option>
                            <option value="70-125">70–125%</option>
                            <option value="gte-125">≥ 125%</option>
                        </select>
                        <select id="cj-npft-filter" class="form-select form-select-sm" style="width:100px;" title="NPFT% — same bands as the NPFT% colours">
                            <option value="all">NPFT%</option>
                            <option value="lte-10">≤ 10%</option>
                            <option value="10-20">10–20%</option>
                            <option value="20-33">20–33%</option>
                            <option value="gte-33">≥ 33%</option>
                        </select>
                        <select id="cj-roi-filter" class="form-select form-select-sm" style="width:100px;" title="ROI% = GROI% of the CJ Price">
                            <option value="all">ROI%</option>
                            <option value="lt40">&lt; 40%</option>
                            <option value="40-75">40–75%</option>
                            <option value="75-125">75–125%</option>
                            <option value="gt125">125%+</option>
                        </select>
                        <button type="button" id="cj-export-btn" class="btn btn-sm btn-success" title="Export CSV" aria-label="Export CSV">
                            <i class="fas fa-download"></i>
                        </button>
                        <div class="btn-group">
                            <button type="button" id="cj-prc-mode-btn" class="btn btn-sm dropdown-toggle text-white" style="background:#5bb6b9;"
                                data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode — set SPRICE for the ticked SKUs" aria-label="Prc Mode">
                                <i class="fas fa-percent"></i>
                            </button>
                            <ul class="dropdown-menu" id="cj-prc-mode-menu">
                                <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set SPRICE so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set SPRICE so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                                <li><a class="dropdown-item" href="#" data-mode="clear" title="Remove the saved SPRICE of the ticked SKUs"><i class="fas fa-eraser text-danger"></i> Clear SPRICE</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                            </ul>
                        </div>
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'cjdropshipping', 'amzRuleMode' => 'dec'])
                        @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'cjdropshipping', 'amzRuleMode' => 'inc'])
                        <button type="button" class="btn btn-sm cj-rule-btn text-white" style="background:#6f42c1;" data-rule="Sprc Dil"
                            title="Dil-slab pricing rule — not on the CJ page yet"><i class="fas fa-sliders-h me-1"></i> Sprc Dil</button>
                        <button type="button" class="btn btn-sm cj-rule-btn fw-bold" style="background:#f0692b;color:#111;" data-rule="Std prc vs dil"
                            title="Std Prc vs Dil rule — not on the CJ page yet"><i class="fas fa-tag me-1"></i> Std prc vs dil</button>
                        <button type="button" class="btn btn-sm cj-rule-btn text-white" style="background:#2f7468;" data-rule="Ship"
                            title="Ship slabs rule — not on the CJ page yet"><i class="fas fa-truck me-1"></i> Ship</button>
                        <input type="text" id="cj-parent-search" class="form-control form-control-sm" style="max-width:160px;" placeholder="Parent" autocomplete="off">
                        <input type="text" id="cj-sku-search" class="form-control form-control-sm" style="max-width:160px;" placeholder="SKU" autocomplete="off">
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#cjUploadModal"
                            title="Upload CJ Dropshipping sheet (replaces previous upload)">
                            <i class="fa fa-upload"></i> Upload
                        </button>
                    </div>

                    {{-- Prc Mode bar (shown after a mode is picked). Applies to the ticked SKUs. --}}
                    <div id="cj-prc-bar" class="p-2 bg-light border rounded mb-2" style="display:none;">
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <span id="cj-prc-type-block" class="d-flex align-items-center gap-2">
                                <label class="mb-0 fw-bold">Type:</label>
                                <select id="cj-prc-type" class="form-select form-select-sm" style="width:130px;">
                                    <option value="percentage">Percentage</option>
                                    <option value="value">Value ($)</option>
                                </select>
                            </span>
                            <label class="mb-0 fw-bold" id="cj-prc-label">Value:</label>
                            <input type="number" id="cj-prc-input" class="form-control form-control-sm" step="0.01" style="width:150px;" placeholder="Enter value">
                            <button type="button" id="cj-prc-apply" class="btn btn-sm btn-primary"><i class="fas fa-check"></i> Apply</button>
                            <button type="button" id="cj-prc-clear" class="btn btn-sm btn-danger"><i class="fa fa-eraser"></i> Clear SPRICE</button>
                            <button type="button" id="cj-prc-cancel" class="btn btn-sm btn-outline-secondary">Cancel</button>
                            <span id="cj-prc-selected" class="text-muted ms-2"></span>
                            <span id="cj-prc-msg" class="small ms-2"></span>
                        </div>
                    </div>

                    <div id="cjdropshipping-analytics-wrap">
                        <div id="cjdropshipping-analytics-table"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')

    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'cjdropshipping', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'cjdropshipping', 'amzRuleMode' => 'inc'])

    <div class="modal fade" id="cjUploadModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fa fa-upload me-2"></i>Upload CJ Dropshipping Sheet</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="cjUploadForm" enctype="multipart/form-data" onsubmit="return false;">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold"><i class="fa fa-file-excel text-success me-1"></i>CJ sheet</label>
                            <input type="file" class="form-control" name="cj_file" id="cj-upload-file" accept=".xlsx,.xls,.csv,.txt" required>
                        </div>
                        <div class="alert alert-info mb-2">
                            <small>
                                Columns: CJ SPU, SPU Item Number, Product name, SKU, SKU Item Number, option1-3 (+ values),
                                Commodity price, Self-pickup Price, Declaration Price, count1-3 / price1-3.
                            </small>
                        </div>
                        <div class="alert alert-warning mb-2">
                            <i class="fa fa-exclamation-triangle me-2"></i><strong>Warning:</strong> The table is truncated and replaced with this file.
                        </div>
                        <div id="cj-upload-msg" class="small"></div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="cj-upload-submit">
                        <i class="fa fa-upload me-1"></i>Upload
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-after-vite')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        let cjTable = null;
        let cjAllRows = [];

        function cjIsParent(data) {
            if (window.isPmParentRowData) return window.isPmParentRowData(data);
            return !!(data && (data.is_parent || data.is_parent_summary || String(data.sku || '').toUpperCase().indexOf('PARENT') === 0));
        }

        function cjInv(data) {
            const n = parseInt(data && (data.inv != null ? data.inv : data.INV), 10);
            return Number.isFinite(n) && n > 0 ? n : 0;
        }

        function cjDil(data) {
            const inv = cjInv(data);
            const ov = parseInt(data && data.ov_l30, 10) || 0;
            if (inv === 0) return 0;
            return (ov / inv) * 100;
        }

        function cjEsc(value) {
            return String(value == null ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function cjMoneyFormatter(cell) {
            if (cjIsParent(cell.getRow().getData())) return '';
            const v = cell.getValue();
            if (v === null || v === undefined || v === '') return '<span style="color:#adb5bd;">–</span>';
            return '$' + Number(v).toFixed(2);
        }

        // ── Profit maths — same as /doba-tabulator ───────────────────────
        //   Gross = P × margin − Ship − LP        Net = Gross − P × Ads%
        //   PFT%  = ÷ P × 100                     ROI% = ÷ LP × 100
        function cjMetrics(price, d) {
            price = parseFloat(price) || 0;
            if (!(price > 0)) return null;
            const lp = parseFloat(d.LP_productmaster) || 0;
            const ship = parseFloat(d.Ship_productmaster) || 0;
            const margin = parseFloat(d.cj_margin) || 0.95;
            const ads = parseFloat(d.cj_ads_pct) || 0;
            const gross = price * margin - ship - lp;
            const net = gross - price * (ads / 100);
            return {
                gpft: gross / price * 100,
                groi: lp > 0 ? gross / lp * 100 : null,
                npft: net / price * 100,
                nroi: lp > 0 ? net / lp * 100 : null
            };
        }

        function cjPctFormatter(kind, source) {
            // kind: gpft | groi | npft | nroi   source: 'price' (Price column) | 'sprice' (S PRC)
            return function (cell) {
                const d = cell.getRow().getData();
                if (cjIsParent(d)) return '';
                const m = cjMetrics(source === 'sprice' ? d.sprice : d.cj_commodity_price, d);
                const v = m ? m[kind] : null;
                if (v == null || !isFinite(v)) return '<span style="color:#adb5bd;">–</span>';
                const field = (kind === 'groi' || kind === 'nroi') ? 'NROI' : 'GPFT%';
                const st = (window.MetricPctColors && MetricPctColors.styleForField(field, v)) || '';
                const txt = Math.round(v) + '%';
                return st ? '<span style="' + st + '">' + txt + '</span>' : txt;
            };
        }

        function cjPctSorter(kind, source) {
            return function (a, b, aRow, bRow) {
                const val = function (row) {
                    const d = row.getData();
                    if (cjIsParent(d)) return -Infinity;
                    const m = cjMetrics(source === 'sprice' ? d.sprice : d.cj_commodity_price, d);
                    return m && m[kind] != null && isFinite(m[kind]) ? m[kind] : -Infinity;
                };
                return val(aRow) - val(bRow);
            };
        }

        // Put a new S PRC (or null to clear) on a row and refresh its SGPFT / SGROI / SNPFT / SNROI.
        function cjSetSprice(row, price) {
            const sp = price > 0 ? Math.round(price * 100) / 100 : null;
            const m = cjMetrics(sp, row.getData()) || {};
            const r2 = function (x) { return x == null || !isFinite(x) ? null : Math.round(x * 100) / 100; };
            const ship = parseFloat(row.getData().Ship_productmaster) || 0;
            row.update({
                sprice: sp,
                s_self_pick: sp ? Math.round(Math.max(0, sp - ship) * 100) / 100 : null,
                sgpft: r2(m.gpft), sgroi: r2(m.groi), snpft: r2(m.npft), snroi: r2(m.nroi)
            });
            row.reformat();
            return sp;
        }

        // ── Prc Mode (same modes and math as /doba-tabulator) ────────────
        let cjPrcMode = null;

        function cjPrcMsg(text, kind) {
            const el = document.getElementById('cj-prc-msg');
            el.className = 'small ms-2 text-' + (kind || 'muted');
            el.textContent = text || '';
        }

        function cjSelectableSku(row) {
            const data = row.getData();
            return !!data.sku && !cjIsParent(data);
        }

        // 'active' includes all filtered pages, not the full dataset or just the rendered page.
        function cjActiveSkuRows() {
            return cjTable ? cjTable.getRows('active').filter(cjSelectableSku) : [];
        }

        function cjSelectedRows(rows = cjActiveSkuRows()) {
            return rows.filter(row => row.isSelected());
        }

        function cjUpdatePrcSelected(rows = cjActiveSkuRows()) {
            const count = cjSelectedRows(rows).length;
            document.getElementById('cj-prc-selected').textContent = count + ' SKU(s) ticked';
            const box = document.getElementById('cj-select-filtered');
            if (!box) return;
            box.disabled = rows.length === 0;
            box.checked = count > 0 && count === rows.length;
            box.indeterminate = count > 0 && count < rows.length;
        }

        function cjSelectFilteredHeader() {
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.id = 'cj-select-filtered';
            box.title = 'Select all filtered SKUs across pages';
            box.setAttribute('aria-label', box.title);
            box.addEventListener('change', function () {
                const rows = cjActiveSkuRows();
                if (!rows.length) return;
                if (box.checked) cjTable.selectRow(rows);
                else cjTable.deselectRow(rows);
            });
            return box;
        }

        function cjSyncFilteredSelection(filters, rows) {
            const eligible = rows.filter(cjSelectableSku);
            const active = new Set(eligible.map(row => row.getData()));
            const hidden = cjTable.getSelectedRows().filter(row => !active.has(row.getData()));
            if (hidden.length) cjTable.deselectRow(hidden);
            cjUpdatePrcSelected(eligible);
        }

        function cjSetPrcMode(mode) {
            const bar = document.getElementById('cj-prc-bar');
            if (!mode || mode === 'cancel') {
                cjPrcMode = null;
                bar.style.display = 'none';
                cjPrcMsg('');
                return;
            }
            const label = document.getElementById('cj-prc-label');
            const input = document.getElementById('cj-prc-input');
            const typeBlock = document.getElementById('cj-prc-type-block');
            const valueUi = [label, input, document.getElementById('cj-prc-apply')];

            if (mode === 'clear') {
                // Clear SPRICE: no value to type — just the ticked SKUs. Ticked already → clear right away (after a confirm).
                cjPrcMode = null;
                valueUi.forEach(function (el) { el.style.display = 'none'; });
                typeBlock.style.display = 'none';
                bar.style.display = '';
                cjUpdatePrcSelected();
                if (cjSelectedRows().length) {
                    cjClearSelectedSprice();
                } else {
                    cjPrcMsg('Tick the SKUs whose SPRICE you want to clear, then press Clear SPRICE.');
                }
                return;
            }
            valueUi.forEach(function (el) { el.style.display = ''; });

            cjPrcMode = mode;
            const labels = {
                decrease: ['Decrease by:', 'Enter amount to decrease'],
                increase: ['Increase by:', 'Enter amount to increase'],
                same: ['Price ($):', 'Enter price for all ticked SKUs'],
                target_snroi: ['Target SNROI (%):', 'Enter target SNROI %'],
                target_sgroi: ['Target SGROI (%):', 'Enter target SGROI %']
            };
            label.textContent = labels[mode][0];
            input.placeholder = labels[mode][1];
            input.value = '';
            typeBlock.style.display = (mode === 'decrease' || mode === 'increase') ? '' : 'none';
            bar.style.display = '';
            cjPrcMsg('Tick the SKUs, enter the value, then press Apply.');
            cjUpdatePrcSelected();
        }

        // Exact S PRC (to the cent) that makes SGROI% or SNROI% equal the target.
        //   SGROI% = (S × margin − Ship − LP) ÷ LP,   SNROI% = SGROI% − Ads% × S ÷ LP
        function cjPriceForTarget(d, targetPct, net) {
            const lp = parseFloat(d.LP_productmaster) || 0;
            if (!(lp > 0) || !isFinite(targetPct)) return 0;
            const ship = parseFloat(d.Ship_productmaster) || 0;
            const margin = parseFloat(d.cj_margin) || 0.95;
            const ads = net ? (parseFloat(d.cj_ads_pct) || 0) / 100 : 0;
            const denom = margin - ads;
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + targetPct / 100) + ship) / denom;
            return isFinite(price) && price > 0 ? Math.round(price * 100) / 100 : 0;
        }

        function cjSavePrices(items) {
            return fetch("{{ route('cjdropshipping.analytics.save-sprice') }}", {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ updates: items })
            }).then(function (r) { return r.json(); }).then(function (j) {
                if (!j || !j.success) throw new Error((j && j.message) || 'Save failed');
                return j;
            });
        }

        function cjApplyPrcMode() {
            const rows = cjSelectedRows();
            if (!rows.length) { cjPrcMsg('Please tick at least one SKU.', 'danger'); return; }
            if (!cjPrcMode) { cjPrcMsg('Pick a Prc Mode first.', 'danger'); return; }
            const val = parseFloat(document.getElementById('cj-prc-input').value);
            if (!isFinite(val) || (cjPrcMode !== 'target_snroi' && cjPrcMode !== 'target_sgroi' && val < 0)) {
                cjPrcMsg('Please enter a valid value.', 'danger');
                return;
            }
            const type = document.getElementById('cj-prc-type').value;
            const plan = [];
            let skipped = 0;
            rows.forEach(function (row) {
                const d = row.getData();
                let np = 0;
                if (cjPrcMode === 'same') {
                    np = val;
                } else if (cjPrcMode === 'target_snroi' || cjPrcMode === 'target_sgroi') {
                    np = cjPriceForTarget(d, val, cjPrcMode === 'target_snroi');
                } else {
                    // Increase / Decrease work from the current CJ Price, like Doba works from its Price.
                    const base = parseFloat(d.cj_commodity_price) || 0;
                    if (base > 0) {
                        const delta = type === 'percentage' ? base * (val / 100) : val;
                        np = Math.max(0, cjPrcMode === 'decrease' ? base - delta : base + delta);
                    }
                }
                np = Math.round(np * 100) / 100;
                if (np > 0) plan.push({ row: row, price: np }); else skipped++;
            });
            if (!plan.length) { cjPrcMsg('No SKU could be priced (needs a CJ Price' + (cjPrcMode.indexOf('target') === 0 ? ' and an LP' : '') + ').', 'danger'); return; }

            const btn = document.getElementById('cj-prc-apply');
            btn.disabled = true;
            cjPrcMsg('Saving…');
            cjSavePrices(plan.map(function (p) { return { sku: p.row.getData().sku, sprice: p.price }; }))
                .then(function () {
                    plan.forEach(function (p) { cjSetSprice(p.row, p.price); });
                    updateSummary(visibleRows());
                    cjPrcMsg('SPRICE set for ' + plan.length + ' SKU(s)' + (skipped ? ', ' + skipped + ' skipped (no price / LP)' : '') + '.', 'success');
                })
                .catch(function (e) { cjPrcMsg('Not saved: ' + e.message, 'danger'); })
                .finally(function () { btn.disabled = false; });
        }

        function cjClearSelectedSprice() {
            const rows = cjSelectedRows();
            if (!rows.length) { cjPrcMsg('Please tick at least one SKU.', 'danger'); return; }
            if (!confirm('Clear SPRICE for ' + rows.length + ' selected SKU(s)?')) return;
            cjSavePrices(rows.map(function (r) { return { sku: r.getData().sku, sprice: '' }; }))
                .then(function () {
                    rows.forEach(function (r) { cjSetSprice(r, null); });
                    cjPrcMsg('SPRICE cleared for ' + rows.length + ' SKU(s).', 'success');
                })
                .catch(function (e) { cjPrcMsg('Not cleared: ' + e.message, 'danger'); });
        }

        function cjSaveSprice(row) {
            const d = row.getData();
            return fetch("{{ route('cjdropshipping.analytics.save-sprice') }}", {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ sku: d.sku, sprice: d.sprice == null ? '' : d.sprice })
            })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j || !j.success) throw new Error((j && j.message) || 'Save failed');
                })
                .catch(function (e) {
                    alert('S PRC not saved for ' + d.sku + ': ' + e.message);
                });
        }

        // Decrease / Increase Rule (generic partial): column conditions + % -> S PRC. S PRC save only (no push exists on this page).
        const chRuleAdapter = {
            table: () => cjTable,
            sku: d => d && d.sku,
            isParent: d => cjIsParent(d),
            inv: d => cjInv(d),
            // same base the page's own Prc Mode Increase / Decrease takes the % from (CJ Price)
            price: d => parseFloat(d && d.cj_commodity_price) || 0,
            // DIL column = OV L30 / INV (cjDil)
            l30: d => parseInt(d && d.ov_l30, 10) || 0,
            // no CVR / CVR trend on this page (no channel orders or views)
            // NPFT% / NROI% columns = cjMetrics() of the CJ Price
            npft: d => { const m = cjMetrics(d && d.cj_commodity_price, d || {}); return m && m.npft != null && isFinite(m.npft) ? m.npft : 0; },
            nroi: d => { const m = cjMetrics(d && d.cj_commodity_price, d || {}); return m && m.nroi != null && isFinite(m.nroi) ? m.nroi : 0; },
            // the only L30 sales number the page has is OV L30 (Shopify quantity)
            sold: d => parseInt(d && d.ov_l30, 10) || 0,
            // the page's own S PRC save (one-element batch); rejects when the server reports a failure
            save: (sku, price, row) => cjSavePrices([{ sku: sku, sprice: Math.round(Number(price) * 100) / 100 }]),
            applySaved: (row, sku, price, response) => { cjSetSprice(row, Math.round(Number(price) * 100) / 100); },
            toast: (type, message) => {
                if (window.toastr && typeof toastr[type] === 'function') { toastr[type](message); return; }
                const el = document.createElement('div');
                el.textContent = message;
                el.style.cssText = 'position:fixed;top:16px;right:16px;z-index:2200;max-width:380px;padding:10px 16px;border-radius:8px;color:#fff;font-size:13px;font-weight:600;box-shadow:0 6px 20px rgba(0,0,0,.3);background:'
                    + (type === 'error' ? '#dc3545' : (type === 'warning' ? '#d97706' : '#198754'));
                document.body.appendChild(el);
                setTimeout(function () { el.remove(); }, 4500);
            }
        };
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'cjdropshipping', 'amzRuleMode' => 'dec'])
        @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'cjdropshipping', 'amzRuleMode' => 'inc'])

        function cjRowMatches(data) {
            if (!data) return false;
            const parent = cjIsParent(data);
            const view = document.getElementById('cj-row-type').value;
            if (view === 'sku' && parent) return false;
            if (view === 'row' && !parent) return false;

            const inv = cjInv(data);
            const inventory = document.getElementById('cj-inventory-filter').value;
            if (inventory === 'zero' && inv !== 0) return false;
            if (inventory === 'more' && inv <= 0) return false;

            const dil = cjDil(data);
            const dilF = document.getElementById('cj-dil-filter').value;
            if (dilF === 'red' && !(dil < 25)) return false;
            if (dilF === 'green' && !(dil >= 25 && dil < 50)) return false;
            if (dilF === 'pink' && !(dil >= 50)) return false;

            const qParent = (document.getElementById('cj-parent-search').value || '').trim().toLowerCase();
            if (qParent) {
                const hay = (String(data.parent || '') + ' ' + String(data.Parent || '')).toLowerCase();
                if (hay.indexOf(qParent) === -1) return false;
            }
            const qSku = (document.getElementById('cj-sku-search').value || '').trim().toLowerCase();
            if (qSku && String(data.sku || '').toLowerCase().indexOf(qSku) === -1) return false;

            if (cjMissingOnly && !cjIsMissing(data)) return false;

            // GPFT% / NROI% / NPFT% / ROI% band filters — same bands as /doba-tabulator.
            // Rows with no CJ price have no profit figures, so they match none of the bands.
            const gpftF = document.getElementById('cj-gpft-filter').value;
            const nroiF = document.getElementById('cj-nroi-filter').value;
            const npftF = document.getElementById('cj-npft-filter').value;
            const roiF = document.getElementById('cj-roi-filter').value;
            if (gpftF !== 'all' || nroiF !== 'all' || npftF !== 'all' || roiF !== 'all') {
                if (parent) return false;
                const m = cjMetrics(data.cj_commodity_price, data);
                if (!m) return false;
                const gpft = m.gpft, nroi = m.nroi, npft = m.npft, groi = m.groi;
                if (gpftF !== 'all') {
                    if (gpftF === 'negative' && !(gpft < 0)) return false;
                    if (gpftF === '0-10' && !(gpft >= 0 && gpft < 10)) return false;
                    if (gpftF === '10-20' && !(gpft >= 10 && gpft < 20)) return false;
                    if (gpftF === '20-30' && !(gpft >= 20 && gpft < 30)) return false;
                    if (gpftF === '30-40' && !(gpft >= 30 && gpft < 40)) return false;
                    if (gpftF === '40-50' && !(gpft >= 40 && gpft < 50)) return false;
                    if (gpftF === '50plus' && !(gpft >= 50)) return false;
                }
                if (nroiF !== 'all') {
                    if (nroi == null) return false;
                    if (nroiF === 'lt-40' && !(nroi < 40)) return false;
                    if (nroiF === '40-70' && !(nroi >= 40 && nroi < 70)) return false;
                    if (nroiF === '70-125' && !(nroi >= 70 && nroi < 125)) return false;
                    if (nroiF === 'gte-125' && !(nroi >= 125)) return false;
                }
                if (npftF !== 'all') {
                    if (npftF === 'lte-10' && !(npft <= 10)) return false;
                    if (npftF === '10-20' && !(npft > 10 && npft < 20)) return false;
                    if (npftF === '20-33' && !(npft >= 20 && npft < 33)) return false;
                    if (npftF === 'gte-33' && !(npft >= 33)) return false;
                }
                if (roiF !== 'all') {
                    if (groi == null) return false;
                    if (roiF === 'lt40' && !(groi < 40)) return false;
                    if (roiF === '40-75' && !(groi >= 40 && groi < 75)) return false;
                    if (roiF === '75-125' && !(groi >= 75 && groi < 125)) return false;
                    if (roiF === 'gt125' && !(groi >= 125)) return false;
                }
            }
            return true;
        }

        // Missing = has inventory but no price on the uploaded CJ sheet.
        let cjMissingOnly = false;
        function cjIsMissing(data) {
            return !cjIsParent(data) && cjInv(data) > 0 && !(parseFloat(data.cj_commodity_price) > 0);
        }

        function updateSummary(rows) {
            let visible = 0, inv = 0, ov = 0;
            (rows || []).forEach(function (row) {
                if (cjIsParent(row)) return;
                visible++;
                inv += cjInv(row);
                ov += parseInt(row.ov_l30, 10) || 0;
            });
            document.getElementById('cj-rows-badge').textContent = 'Row: ' + visible.toLocaleString();
            document.getElementById('cj-inv-badge').textContent = 'INV: ' + inv.toLocaleString();
            document.getElementById('cj-ovl30-badge').textContent = 'OV L30: ' + ov.toLocaleString();
            if (window.AnalyticsDilBadge) {
                window.AnalyticsDilBadge.set(inv > 0 ? (ov / inv) * 100 : 0, ov, inv);
            }

            // GPFT / ROI of the visible SKUs: total gross profit ÷ total Price, and ÷ total LP (one unit each).
            let sumPrice = 0, sumLp = 0, sumGross = 0;
            (rows || []).forEach(function (row) {
                if (cjIsParent(row)) return;
                const price = parseFloat(row.cj_commodity_price) || 0;
                if (!(price > 0)) return;
                const lp = parseFloat(row.LP_productmaster) || 0;
                const ship = parseFloat(row.Ship_productmaster) || 0;
                const margin = parseFloat(row.cj_margin) || 0.95;
                sumPrice += price;
                sumLp += lp;
                sumGross += price * margin - ship - lp;
            });
            document.getElementById('cj-gpft-badge').textContent = 'GPFT: ' + (sumPrice > 0 ? (sumGross / sumPrice * 100).toFixed(1) : '0') + '%';
            document.getElementById('cj-roi-badge').textContent = 'ROI: ' + (sumLp > 0 ? Math.round(sumGross / sumLp * 100) : 0) + '%';

            let missing = 0;
            (cjAllRows || []).forEach(function (row) { if (cjIsMissing(row)) missing++; });
            document.getElementById('cj-missing-badge').innerHTML =
                '<i class="fas fa-exclamation-triangle"></i> Missing: ' + missing.toLocaleString();
        }

        function visibleRows() {
            if (cjTable && typeof cjTable.getData === 'function') {
                try { return cjTable.getData('active') || []; } catch (e) { /* fall through */ }
            }
            return (cjAllRows || []).filter(cjRowMatches);
        }

        function applyFilters() {
            if (!cjTable) return;
            if (window.ParentExpand && ParentExpand.isExpanded()) {
                ParentExpand.beforeFilters(function () { applyFilters(); });
                return;
            }
            cjTable.setFilter(cjRowMatches);
            try { cjTable.setPage(1); } catch (e) { /* ignore */ }
            updateSummary(visibleRows());
        }

        function loadTable() {
            const loader = document.getElementById('cj-loader');
            loader.style.display = 'flex';
            fetch("{{ route('cjdropshipping.analytics.data') }}", { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    cjAllRows = json.data || [];
                    window.allTableData = cjAllRows;
                    if (window.ParentExpand) ParentExpand.captureDataset(cjAllRows);
                    if (cjTable) {
                        applyFilters();
                        return;
                    }
                    cjTable = new Tabulator('#cjdropshipping-analytics-table', {
                        data: cjAllRows,
                        layout: 'fitDataStretch',
                        height: '68vh',
                        placeholder: 'No CJ Dropshipping SKUs found.',
                        pagination: true,
                        paginationSize: 50,
                        paginationSizeSelector: [25, 50, 100, 250, true],
                        selectableRowsCheck: cjSelectableSku,
                        rowFormatter: function (row) {
                            if (window.pmParentRowFormatter) window.pmParentRowFormatter(row);
                        },
                        columns: [
                            {
                                formatter: 'rowSelection',
                                titleFormatter: cjSelectFilteredHeader,
                                hozAlign: 'center',
                                headerSort: false,
                                width: 40,
                                frozen: true,
                                cellClick: function (e, cell) {
                                    const row = cell.getRow();
                                    if (cjSelectableSku(row)) row.toggleSelect();
                                }
                            },
                            {
                                title: 'Image',
                                field: 'image',
                                headerSort: false,
                                width: 60,
                                hozAlign: 'center',
                                formatter: function (cell) {
                                    const data = cell.getRow().getData();
                                    const v = cell.getValue();
                                    if (cjIsParent(data) || !v) return '';
                                    return '<img src="' + cjEsc(v) + '" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:4px;">';
                                }
                            },
                            {
                                title: 'Parent',
                                field: 'parent',
                                hozAlign: 'left',
                                width: 140,
                                frozen: true,
                                formatter: function (cell) {
                                    const data = cell.getRow().getData();
                                    if (cjIsParent(data)) return '';
                                    const v = cell.getValue() || '';
                                    if (!v) return '<span style="color:#adb5bd;">–</span>';
                                    return '<span style="color:#0d6efd;font-size:11px;font-weight:600;">' + cjEsc(v) + '</span>';
                                }
                            },
                            {
                                title: 'SKU',
                                field: 'sku',
                                hozAlign: 'left',
                                minWidth: 180,
                                frozen: true,
                                cssClass: 'fw-bold',
                                formatter: function (cell) {
                                    const data = cell.getRow().getData();
                                    const val = cjEsc(cell.getValue() || '');
                                    if (cjIsParent(data)) return '<span style="color:#1e40af;font-weight:700;">' + val + '</span>';
                                    return '<span class="fw-bold">' + val + '</span>';
                                }
                            },
                            {
                                title: 'Inv',
                                field: 'inv',
                                hozAlign: 'center',
                                width: 70,
                                sorter: 'number',
                                formatter: function (cell) {
                                    const val = cjInv(cell.getRow().getData());
                                    if (val === 0) return '<span style="color:#dc3545;font-weight:600;">0</span>';
                                    return '<span style="font-weight:600;">' + val.toLocaleString() + '</span>';
                                }
                            },
                            {
                                title: 'Ovl30',
                                field: 'ov_l30',
                                hozAlign: 'center',
                                width: 70,
                                sorter: 'number',
                                headerTooltip: 'Shopify quantity, last 30 days',
                                formatter: function (cell) {
                                    return '<span style="font-weight:700;">' + (parseInt(cell.getValue(), 10) || 0).toLocaleString() + '</span>';
                                }
                            },
                            {
                                title: 'Dil',
                                field: 'dil_percent',
                                hozAlign: 'center',
                                width: 70,
                                sorter: 'number',
                                headerTooltip: 'Dil = OV L30 ÷ INV × 100',
                                formatter: function (cell) {
                                    const data = cell.getRow().getData();
                                    const dil = cjDil(data);
                                    if (cjInv(data) === 0) return '<span style="color:#6c757d;">0%</span>';
                                    let color = '#e83e8c';
                                    if (dil < 25) color = '#dc3545';
                                    else if (dil < 50) color = '#28a745';
                                    return '<span style="color:' + color + ';font-weight:600;">' + Math.round(dil) + '%</span>';
                                }
                            },
                            { title: 'Price', field: 'cj_commodity_price', hozAlign: 'center', width: 80, sorter: 'number', headerTooltip: 'CJ Commodity price (with shipping)', formatter: cjMoneyFormatter },
                            { title: 'Pickup Price', field: 'cj_self_pickup_price', hozAlign: 'center', width: 80, sorter: 'number', headerTooltip: 'CJ "Self-pickup Price ($)" column of the uploaded sheet (without shipping). Blank in the sheet = blank here.', formatter: cjMoneyFormatter },
                            { title: 'LP', field: 'LP_productmaster', hozAlign: 'center', width: 70, sorter: 'number', headerTooltip: 'Landed price (Product Master)', formatter: cjMoneyFormatter },
                            { title: 'Ship', field: 'Ship_productmaster', hozAlign: 'center', width: 70, sorter: 'number', headerTooltip: 'Shipping cost (Product Master)', formatter: cjMoneyFormatter },
                            { title: 'GPFT%', field: 'gpft', hozAlign: 'center', width: 70, sorter: cjPctSorter('gpft', 'price'), headerTooltip: 'GPFT% = (Price × margin − Ship − LP) ÷ Price. Margin = Marketplace % page (CJ row, else Doba).', formatter: cjPctFormatter('gpft', 'price') },
                            { title: 'GROI%', field: 'groi', hozAlign: 'center', width: 70, sorter: cjPctSorter('groi', 'price'), headerTooltip: 'GROI% = (Price × margin − Ship − LP) ÷ LP', formatter: cjPctFormatter('groi', 'price') },
                            { title: 'NPFT%', field: 'npft', hozAlign: 'center', width: 70, sorter: cjPctSorter('npft', 'price'), headerTooltip: 'NPFT% = GPFT% − Ads%', formatter: cjPctFormatter('npft', 'price') },
                            { title: 'NROI%', field: 'nroi', hozAlign: 'center', width: 70, sorter: cjPctSorter('nroi', 'price'), headerTooltip: 'NROI% = GROI% − Ads% × Price ÷ LP', formatter: cjPctFormatter('nroi', 'price') },
                            {
                                title: 'SPRICE',
                                field: 'sprice',
                                hozAlign: 'center',
                                width: 90,
                                sorter: 'number',
                                headerTooltip: 'Your selling price. Click to edit; empty clears it. SGPFT / SGROI / SNPFT / SNROI below are calculated from it.',
                                editor: 'number',
                                editorParams: { min: 0, step: 0.01 },
                                editable: function (cell) { return !cjIsParent(cell.getRow().getData()); },
                                formatter: function (cell) {
                                    if (cjIsParent(cell.getRow().getData())) return '';
                                    const v = parseFloat(cell.getValue());
                                    return v > 0 ? '$' + v.toFixed(2) : '<span style="color:#adb5bd;">set</span>';
                                },
                                cellEdited: function (cell) {
                                    const row = cell.getRow();
                                    const v = parseFloat(cell.getValue());
                                    cjSetSprice(row, v > 0 ? v : null);
                                    cjSaveSprice(row);
                                }
                            },
                            {
                                title: 'S Pick Price',
                                field: 's_self_pick',
                                hozAlign: 'center',
                                width: 90,
                                sorter: 'number',
                                headerTooltip: 'S Pick Price = SPRICE − Ship (never below $0), same as /doba-tabulator.',
                                accessorDownload: function (value, data) {
                                    return value > 0 ? Number(value).toFixed(2) : '';
                                },
                                formatter: function (cell) {
                                    const d = cell.getRow().getData();
                                    if (cjIsParent(d)) return '';
                                    const sprice = parseFloat(d.sprice) || 0;
                                    const ship = parseFloat(d.Ship_productmaster) || 0;
                                    const v = sprice > 0 ? Math.max(0, sprice - ship) : 0;
                                    return v > 0 ? '$' + v.toFixed(2) : '';
                                }
                            },
                            { title: 'SGPFT%', field: 'sgpft', hozAlign: 'center', width: 70, sorter: cjPctSorter('gpft', 'sprice'), headerTooltip: 'SGPFT% = (SPRICE × margin − Ship − LP) ÷ SPRICE', formatter: cjPctFormatter('gpft', 'sprice') },
                            { title: 'SGROI%', field: 'sgroi', hozAlign: 'center', width: 70, sorter: cjPctSorter('groi', 'sprice'), headerTooltip: 'SGROI% = (SPRICE × margin − Ship − LP) ÷ LP', formatter: cjPctFormatter('groi', 'sprice') },
                            { title: 'SNPFT%', field: 'snpft', hozAlign: 'center', width: 70, sorter: cjPctSorter('npft', 'sprice'), headerTooltip: 'SNPFT% = SGPFT% − Ads%', formatter: cjPctFormatter('npft', 'sprice') },
                            { title: 'SNROI%', field: 'snroi', hozAlign: 'center', width: 70, sorter: cjPctSorter('nroi', 'sprice'), headerTooltip: 'SNROI% = SGROI% − Ads% × SPRICE ÷ LP', formatter: cjPctFormatter('nroi', 'sprice') }
                        ]
                    });
                    cjTable.on('tableBuilt', function () { applyFilters(); });
                    cjTable.on('dataFiltered', cjSyncFilteredSelection);
                    cjTable.on('rowSelectionChanged', function () { cjUpdatePrcSelected(); });
                    if (window.ParentExpand) {
                        ParentExpand.configure({
                            parentField: 'parent',
                            skuField: 'sku',
                            getTable: function () { return cjTable; },
                            getDataset: function () { return cjAllRows; },
                            onAfterExpand: function () { updateSummary(cjTable.getData()); },
                            onCollapse: function () { applyFilters(); }
                        });
                        ParentExpand.bind();
                    }
                    if (window.AnalyticsDilBadge) {
                        window.AnalyticsDilBadge.init({
                            getRows: function () { return visibleRows(); }
                        });
                    }
                    applyFilters();
                })
                .catch(function () {
                    document.getElementById('cjdropshipping-analytics-table').textContent = 'Failed to load CJ Dropshipping analytics.';
                })
                .finally(function () { loader.style.display = 'none'; });
        }

        ['cj-row-type', 'cj-inventory-filter', 'cj-dil-filter', 'cj-gpft-filter', 'cj-nroi-filter', 'cj-npft-filter', 'cj-roi-filter'].forEach(function (id) {
            document.getElementById(id).addEventListener('change', applyFilters);
        });
        ['cj-parent-search', 'cj-sku-search'].forEach(function (id) {
            document.getElementById(id).addEventListener('input', applyFilters);
        });
        document.getElementById('cj-missing-badge').addEventListener('click', function () {
            cjMissingOnly = !cjMissingOnly;
            this.style.outline = cjMissingOnly ? '3px solid #212529' : '';
            applyFilters();
        });
        document.querySelectorAll('#cj-prc-mode-menu [data-mode]').forEach(function (a) {
            a.addEventListener('click', function (e) { e.preventDefault(); cjSetPrcMode(this.getAttribute('data-mode')); });
        });
        document.getElementById('cj-prc-apply').addEventListener('click', cjApplyPrcMode);
        document.getElementById('cj-prc-clear').addEventListener('click', cjClearSelectedSprice);
        document.getElementById('cj-prc-cancel').addEventListener('click', function () { cjSetPrcMode('cancel'); });
        document.querySelectorAll('.cj-rule-btn').forEach(function (b) {
            b.addEventListener('click', function () {
                alert(this.getAttribute('data-rule') + ' is not available on the CJ Dropshipping page yet. '
                    + 'Use Prc Mode (or edit SPRICE directly) to set prices for now.');
            });
        });
        document.getElementById('cj-export-btn').addEventListener('click', function () {
            if (cjTable) cjTable.download('csv', 'cj_dropshipping_analytics.csv');
        });

        document.getElementById('cj-upload-submit').addEventListener('click', function () {
            const fileInput = document.getElementById('cj-upload-file');
            const msg = document.getElementById('cj-upload-msg');
            const btn = this;
            if (!fileInput.files.length) {
                msg.innerHTML = '<span class="text-danger">Please choose a file.</span>';
                return;
            }
            const fd = new FormData(document.getElementById('cjUploadForm'));
            btn.disabled = true;
            msg.innerHTML = '<span class="text-muted"><i class="fa fa-spinner fa-spin"></i> Uploading...</span>';
            fetch("{{ route('cjdropshipping.analytics.upload') }}", {
                method: 'POST',
                body: fd,
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); })
                .then(function (res) {
                    const text = (res.json && (res.json.message || (res.json.errors && Object.values(res.json.errors)[0][0]))) || 'Upload failed.';
                    if (res.ok && res.json.success) {
                        msg.innerHTML = '<span class="text-success">' + cjEsc(text) + '</span>';
                        fileInput.value = '';
                    } else {
                        msg.innerHTML = '<span class="text-danger">' + cjEsc(text) + '</span>';
                    }
                })
                .catch(function () {
                    msg.innerHTML = '<span class="text-danger">Upload failed.</span>';
                })
                .finally(function () { btn.disabled = false; });
        });

        loadTable();
    </script>
@endsection
