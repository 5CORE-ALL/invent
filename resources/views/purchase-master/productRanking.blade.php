@extends('layouts.vertical', ['title' => 'Product Ranking'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        #pr-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        #pr-count-badge {
            background: #111827;
            color: #fff;
            font-size: 0.85rem;
            font-weight: 700;
        }
        #pr-search {
            min-width: 220px;
            max-width: 320px;
        }
        #pr-row-filter {
            width: auto;
            min-width: 110px;
            max-width: 140px;
        }
        #pr-nrp-filter-btn {
            min-width: 92px;
            font-weight: 700;
            background: #fff;
            border: 1px solid #1d4ed8;
            color: #1d4ed8;
        }
        #pr-nrp-filter-menu {
            min-width: 150px;
        }
        #pr-nrp-filter-menu .dropdown-item-text {
            cursor: pointer;
        }
        #pr-note { font-size: 0.78rem; color: #64748b; }

        #product-ranking-table.tabulator {
            border: 1px solid #5aa8a3;
            background: #fff;
            font-size: 0.72rem;
        }
        #product-ranking-table.tabulator .tabulator-header,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col .tabulator-col-content,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col .tabulator-col-title,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col .tabulator-header-filter {
            background: #7ec8c3 !important;
            background-color: #7ec8c3 !important;
        }
        #product-ranking-table.tabulator .tabulator-header .tabulator-col {
            border-right: 1px solid rgba(255, 255, 255, 0.55);
            text-align: center;
        }
        #product-ranking-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable {
            cursor: pointer;
        }
        #product-ranking-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover .tabulator-col-content,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover .tabulator-col-title-holder,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover .tabulator-col-title,
        #product-ranking-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable:hover .tabulator-header-filter {
            background: #6cb8b3 !important;
            background-color: #6cb8b3 !important;
        }
        #product-ranking-table .tabulator-col .tabulator-sorter,
        #product-ranking-table .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }
        #product-ranking-table .tabulator-header .tabulator-col .tabulator-col-content {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            justify-content: flex-start;
            gap: 4px;
            min-height: 65px;
            padding: 4px 3px;
            box-sizing: border-box;
        }
        #product-ranking-table .tabulator-header .tabulator-col .tabulator-col-title-holder {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            width: 100%;
        }
        #product-ranking-table .tabulator-header .tabulator-col:not(:first-child):not(.tabulator-field-SKU) .tabulator-col-title {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            white-space: nowrap;
            font-weight: 700;
            font-size: 0.68rem;
            line-height: 1.1;
            letter-spacing: 0.02em;
            text-align: center;
            color: #111827;
        }
        #product-ranking-table .tabulator-header .tabulator-col:first-child .tabulator-col-content {
            min-height: auto;
            flex-direction: row;
            align-items: center;
            justify-content: center;
        }
        #product-ranking-table .tabulator-header .tabulator-col:first-child .tabulator-col-title,
        #product-ranking-table .tabulator-header .tabulator-col:first-child .tabulator-col-title-holder {
            writing-mode: horizontal-tb !important;
            transform: none !important;
            min-height: auto !important;
        }
        #product-ranking-table .tabulator-header .tabulator-col.tabulator-field-SKU .tabulator-col-content,
        #product-ranking-table .tabulator-header .tabulator-col[tabulator-field="SKU"] .tabulator-col-content {
            min-height: auto !important;
            justify-content: center;
        }
        #product-ranking-table .tabulator-header .tabulator-col.tabulator-field-SKU .tabulator-col-title,
        #product-ranking-table .tabulator-header .tabulator-col[tabulator-field="SKU"] .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            transform: none !important;
            font-size: 1.36rem !important;
            font-weight: 700;
            line-height: 1.15;
            color: #111827;
            white-space: nowrap;
        }
        #product-ranking-table .tabulator-header .tabulator-header-filter {
            writing-mode: horizontal-tb !important;
            transform: none !important;
            width: 100%;
            margin-top: auto;
        }
        #product-ranking-table .tabulator-header .tabulator-header-filter input,
        #product-ranking-table .tabulator-header .tabulator-header-filter select {
            width: 100%;
            box-sizing: border-box;
            font-size: 0.68rem;
            padding: 2px 3px;
            height: 22px;
        }
        #product-ranking-table .tabulator-cell {
            padding: 3px !important;
            font-size: 0.72rem;
        }
        #product-ranking-table .tabulator-row.tabulator-selected {
            background-color: #fef9c3;
        }
        #product-ranking-table .tabulator-header .tabulator-col[tabulator-field="row_edit"],
        #product-ranking-table .tabulator-header .tabulator-col[tabulator-field="row_edit"] .tabulator-col-content {
            background-color: #7ec8c3 !important;
            border-left: 1px solid #5aa8a3;
        }
        #product-ranking-table .tabulator-header .tabulator-col[tabulator-field="row_edit"] .tabulator-col-content {
            min-height: 75px;
            height: 100%;
        }
        #product-ranking-table .tabulator-cell[tabulator-field="row_edit"] {
            background-color: #fff;
            border-left: 1px solid #5aa8a3;
        }
        #product-ranking-table .tabulator-row.tabulator-selected .tabulator-cell[tabulator-field="row_edit"] {
            background-color: #fef9c3;
        }
        #product-ranking-table .tabulator-footer {
            background: #f4f7fa;
            border-top: 1px solid #262626;
        }
        .pr-dil-pct { font-weight: 700; font-size: 0.95rem; }
        .pr-sku-title-toggle { cursor: pointer; user-select: none; }
        .pr-sku-title-toggle:hover { text-decoration: underline; text-underline-offset: 2px; }
        #pr-rank-rules-badge {
            background: #0f766e;
            color: #fff;
            font-weight: 700;
            border: 0;
        }
        html body #prRankRulesModal.modal { padding: 0 !important; }
        html body #prRankRulesModal.modal .modal-dialog {
            position: fixed !important;
            top: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            left: auto !important;
            margin: 0 !important;
            width: 820px !important;
            max-width: 96vw !important;
            height: 100vh !important;
            min-height: 0 !important;
            max-height: 100vh !important;
            display: flex !important;
            flex-direction: column !important;
            transform: translateX(100%) !important;
            transition: transform 0.28s ease-out !important;
        }
        html body #prRankRulesModal.modal.show .modal-dialog { transform: translateX(0) !important; }
        html body #prRankRulesModal.modal .modal-content {
            width: 100% !important;
            height: 100% !important;
            max-height: 100% !important;
            border: 0 !important;
            border-radius: 0 !important;
            overflow: hidden !important;
            display: flex !important;
            flex-direction: column !important;
            background: #f8fafc;
            box-shadow: -12px 0 36px rgba(15, 23, 42, 0.24) !important;
        }
        .pr-rules-header {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 8px 16px 8px;
            color: #fff;
            background: linear-gradient(135deg, #0f766e 0%, #115e59 48%, #0ea5e9 100%);
            flex: 0 0 auto;
        }
        .pr-rules-eyebrow {
            font-size: 0.68rem;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            font-weight: 700;
            opacity: 0.86;
        }
        .pr-rules-header h5 { margin: 0 0 2px; font-weight: 800; }
        .pr-rules-header p { margin: 0; font-size: 0.74rem; line-height: 1.35; opacity: 0.92; }
        .pr-rules-close {
            margin-left: auto;
            border: 0;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.18);
            color: #fff;
            font-size: 1.25rem;
            line-height: 1;
            flex-shrink: 0;
        }
        .pr-rules-close:hover { background: rgba(255, 255, 255, 0.32); }
        html body #prRankRulesModal .modal-body {
            flex: 1 1 auto !important;
            min-height: 0 !important;
            overflow: hidden !important;
            padding: 6px 12px 4px;
            display: flex;
            flex-direction: column;
        }
        html body #prRankRulesModal .modal-footer {
            flex: 0 0 auto !important;
            background: #fff;
            border-top: 1px solid #e5e7eb;
            padding: 8px 12px;
        }
        #pr-rule-list {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
        }
        .pr-rule-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
        }
        .pr-rule-table th,
        .pr-rule-table td {
            padding: 2px 8px;
            border-bottom: 1px solid #eef2f7;
            vertical-align: middle;
            white-space: nowrap;
            font-size: 0.78rem;
        }
        .pr-rule-table th {
            background: #f8fafc;
            color: #475569;
            font-size: 0.68rem;
            font-weight: 800;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .pr-rule-table th:nth-child(3),
        .pr-rule-table td:nth-child(3),
        .pr-rule-table th:nth-child(4),
        .pr-rule-table td:nth-child(4) { text-align: center; }
        .pr-rule-table tbody tr:hover td { background: #f8fafc; }
        .pr-rule-table tbody tr:last-child td { border-bottom: 0; }
        .pr-rule-table tr.pr-rule-follow td:first-child { color: #64748b; font-weight: 600; }
        .pr-rule-table tr.pr-rule-item.is-editing td { background: #f0fdfa; }
        .pr-rule-column-head {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: nowrap;
        }
        .pr-rule-column-head strong {
            font-size: 0.82rem;
            color: #0f172a;
            min-width: 88px;
        }
        .pr-rule-column-count {
            min-width: 18px;
            padding: 0 6px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #334155;
            font-size: 0.68rem;
            font-weight: 800;
            text-align: center;
            line-height: 18px;
        }
        .pr-rule-column-actions,
        .pr-rule-actions {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-wrap: nowrap;
        }
        .pr-rule-actions { justify-content: flex-end; }
        .pr-rule-icon {
            width: 22px;
            height: 22px;
            border: 0;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            line-height: 1;
            font-size: 0.72rem;
        }
        .pr-rule-icon.pr-rule-add { background: #ccfbf1; color: #0f766e; }
        .pr-rule-icon.pr-rule-edit { background: #dbeafe; color: #1d4ed8; }
        .pr-rule-icon.pr-rule-delete,
        .pr-rule-icon.pr-rule-column-delete { background: #fee2e2; color: #dc2626; }
        .pr-rule-icon:hover { filter: brightness(0.96); }
        .pr-rule-empty { color: #94a3b8; font-weight: 600; }
        .pr-rule-deleted {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 8px 10px;
            margin-top: 8px;
            background: #fff;
        }
        .pr-rule-deleted-title {
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 6px;
        }
        .pr-rule-deleted-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .pr-rule-column-restore {
            border: 0;
            border-radius: 999px;
            background: #f1f5f9;
            color: #0f172a;
            font-size: 0.74rem;
            font-weight: 700;
            padding: 3px 10px;
        }
        .pr-rule-column-restore:hover { background: #e2e8f0; }
        .pr-rule-fields {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: nowrap;
        }
        .pr-rule-fields .form-control {
            width: 72px;
            min-width: 64px;
            height: 22px;
        }
        .pr-rule-count {
            min-width: 42px;
            text-align: center;
            font-weight: 800;
            background: #111827;
            color: #fff;
            border-radius: 999px;
            padding: 1px 7px;
            font-size: 0.75rem;
        }
        .pr-points-pill {
            display: inline-block;
            min-width: 28px;
            padding: 1px 7px;
            border-radius: 999px;
            font-weight: 800;
            background: #fef3c7;
            color: #92400e;
        }
        .pr-rank-pill {
            display: inline-block;
            min-width: 28px;
            padding: 1px 7px;
            border-radius: 999px;
            font-weight: 800;
            background: #ccfbf1;
            color: #115e59;
        }
        .nrp-status-dot {
            display: inline-block;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.15);
        }
        #pr-edit-nrp {
            background: #1d4ed8;
            color: #fff;
            font-weight: 700;
            border: 0;
        }
        .pr-nrp-edit {
            color: #1d4ed8;
            line-height: 1;
        }
        .pr-edit-filter-spacer {
            display: block;
            height: 22px;
        }
        .pr-nrp-option {
            display: flex;
            align-items: center;
            gap: 8px;
            border: 1px solid #d7e3e2;
            border-radius: 8px;
            padding: 8px 10px;
            margin-bottom: 8px;
            cursor: pointer;
        }
        .pr-nrp-option:has(input:checked) {
            border-color: #1d4ed8;
            background: #eff6ff;
        }
        @media (max-width: 900px) {
            html body #prRankRulesModal.modal .modal-dialog { width: 96vw !important; }
        }
        @media (max-width: 700px) {
            .pr-rule-table th,
            .pr-rule-table td { padding: 3px 4px; }
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Product Ranking',
        'sub_title' => 'Purchase Master',
    ])

    <div class="mb-2">
        <div id="pr-note">Same Forecast Analysis values, including NRP, Rat, TAT, Avg NROI, Avg NPFT and PKG/QC. Rank Rules give points when a column value is inside a range. Rank 1 is the highest points. Multi starts as N and is changed from Edit. Rows stay sorted by MSL, highest first.</div>
    </div>

    <div id="pr-toolbar" class="mb-2">
        <span id="pr-count-badge" class="badge">0</span>
        <button type="button" id="pr-rank-rules-badge" class="btn btn-sm" title="Set column point rules">
            Rank Rules <span id="pr-rank-rules-count" class="badge bg-light text-dark ms-1">0</span>
        </button>
        <button type="button" id="pr-edit-nrp" class="btn btn-sm" title="Edit NRP and Multi for the selected SKU">Edit</button>
        <select id="pr-row-filter" class="form-select form-select-sm" aria-label="Show Parent, SKU, or Both">
            <option value="parent">Parent</option>
            <option value="sku" selected>SKU</option>
            <option value="both">Both</option>
        </select>
        <div class="dropdown">
            <button type="button" id="pr-nrp-filter-btn" class="btn btn-sm dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Filter by NRP">NRP</button>
            <ul id="pr-nrp-filter-menu" class="dropdown-menu shadow-sm p-2" aria-labelledby="pr-nrp-filter-btn">
                <li class="small text-muted px-2 mb-1">NRP</li>
                <li><label class="dropdown-item-text mb-0 d-flex align-items-center gap-2"><input type="checkbox" class="form-check-input pr-nrp-ms" value="REQ" checked> REQ</label></li>
                <li><label class="dropdown-item-text mb-0 d-flex align-items-center gap-2"><input type="checkbox" class="form-check-input pr-nrp-ms" value="NR" checked> 2BDC</label></li>
                <li><label class="dropdown-item-text mb-0 d-flex align-items-center gap-2"><input type="checkbox" class="form-check-input pr-nrp-ms" value="LATER" checked> LATER</label></li>
            </ul>
        </div>
        <input id="pr-search" type="search" class="form-control form-control-sm" placeholder="Search parent or SKU" autocomplete="off">
        <div class="dropdown">
            <button type="button" class="btn btn-sm btn-secondary" id="pr-column-visibility" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Show or hide columns" aria-label="Columns">
                <i class="fas fa-columns"></i>
            </button>
            <ul class="dropdown-menu" id="pr-column-dropdown-menu"></ul>
        </div>
        <a href="{{ route('forecast.analysis') }}" class="btn btn-sm btn-outline-secondary ms-auto">Forecast Analysis</a>
    </div>

    <div id="product-ranking-table"></div>

    <div class="modal fade" id="prRankRulesModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="pr-rules-header">
                    <div>
                        <div class="pr-rules-eyebrow">Next Gen</div>
                        <h5 class="modal-title">Rank Rules</h5>
                        <p>Each column rule gives points when the value is inside Min and Max. Default points are 1 and can be edited. Rank 1 is the SKU with the highest points.</p>
                    </div>
                    <button type="button" class="pr-rules-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <span class="badge bg-dark">SKUs: <span id="pr-rule-sku-total">0</span></span>
                        <span class="badge bg-success">Scored: <span id="pr-rule-ranked-total">0</span></span>
                        <span class="badge bg-secondary">Zero: <span id="pr-rule-unranked-total">0</span></span>
                    </div>
                    <div id="pr-rule-list"></div>
                    <div id="pr-rule-status" class="small mt-2"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" id="pr-save-rules" class="btn btn-sm btn-primary">Save Rules</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="prNrpEditModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title">Edit <span id="prNrpEditSku" class="text-muted"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-2">NRP: REQ is green, 2BDC is red, and LATER is yellow. Multi starts as N for every SKU.</p>
                    <div class="fw-bold small mb-1">NRP</div>
                    <label class="pr-nrp-option">
                        <input type="radio" name="pr-nrp-value" value="REQ">
                        <span class="nrp-status-dot" style="background-color:#22c55e;"></span>
                        <span>REQ</span>
                    </label>
                    <label class="pr-nrp-option">
                        <input type="radio" name="pr-nrp-value" value="NR">
                        <span class="nrp-status-dot" style="background-color:#dc3545;"></span>
                        <span>2BDC</span>
                    </label>
                    <label class="pr-nrp-option">
                        <input type="radio" name="pr-nrp-value" value="LATER">
                        <span class="nrp-status-dot" style="background-color:#facc15;"></span>
                        <span>LATER</span>
                    </label>
                    <div class="fw-bold small mb-1 mt-2">Multi</div>
                    <label class="pr-nrp-option">
                        <input type="radio" name="pr-multi-value" value="Y">
                        <span>Y</span>
                    </label>
                    <label class="pr-nrp-option">
                        <input type="radio" name="pr-multi-value" value="N">
                        <span>N</span>
                    </label>
                    <div id="prNrpEditStatus" class="small mt-2"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" id="pr-save-nrp" class="btn btn-sm btn-primary">Save</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="prPkgQcModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title">PKG/QC <span id="prPkgQcSku" class="text-muted"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="prPkgQcBody"></div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        const SKU_COL_WIDTH_COLLAPSED = 160;
        const SKU_COL_WIDTH_EXPANDED = 280;
        let skuColumnExpanded = false;
        try {
            skuColumnExpanded = sessionStorage.getItem('productRanking.skuColumnExpanded') === '1';
        } catch (err) { /* ignore */ }

        function esc(value) {
            return String(value == null ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function isParentRow(row) {
            if (!row) return false;
            if (row.is_parent || row.isParent) return true;
            return String(row.SKU || '').toUpperCase().includes('PARENT');
        }

        function num(value) {
            if (value === null || value === undefined || value === '') return NaN;
            return parseFloat(String(value).replace(/[^0-9.\-]/g, ''));
        }

        function displayMoqForRow(row) {
            if (!row || isParentRow(row)) {
                const parentMoq = parseFloat(row ? row.MOQ : 0);
                return Number.isFinite(parentMoq) ? parentMoq : 0;
            }
            const nr = String(row.nr || '').trim().toUpperCase();
            if (nr === 'NR' || nr === 'LATER') return 0;
            const n = parseFloat(row.MOQ);
            return Number.isFinite(n) ? n : 0;
        }

        function monthlySale(row) {
            const msl = parseFloat(row ? row.msl : 0);
            return Number.isFinite(msl) ? msl / 4 : 0;
        }

        function daysOfStock(row) {
            if (!row || isParentRow(row)) return null;
            const inv = parseFloat(row.INV);
            if (!Number.isFinite(inv)) return null;
            let mAvg = parseFloat(row.m_avg);
            if (!Number.isFinite(mAvg) || mAvg <= 0) {
                const msl = parseFloat(row.msl);
                if (Number.isFinite(msl) && msl > 0) mAvg = msl / 4;
            }
            if (!Number.isFinite(mAvg) || mAvg <= 0) return null;
            const avgPerDay = mAvg / 30;
            if (avgPerDay <= 0) return null;
            return Math.round(inv / avgPerDay);
        }

        function moqDays(row) {
            if (!row) return null;
            const moq = displayMoqForRow(row);
            const msl = parseFloat(row.msl);
            if (!Number.isFinite(moq) || !Number.isFinite(msl) || msl <= 0) return null;
            return Math.round((moq / (msl / 4)) * 30);
        }

        function lowNroiNpft(row) {
            if (!row || isParentRow(row)) return false;
            if (String(row.nr == null ? '' : row.nr).trim().toUpperCase() === 'NR') return false;
            const nroi = num(row.avg_nroi_pct);
            const npft = num(row.avg_npft_pct);
            return Number.isFinite(nroi) && Number.isFinite(npft) && nroi < 30 && npft < 10;
        }

        function rowAlerts(row) {
            const out = [];
            if (!row || isParentRow(row)) return out;
            if (String(row.nr == null ? '' : row.nr).trim().toUpperCase() === 'NR') return out;

            const push = function(sev, label, text) { out.push({ sev: sev, label: label, text: text }); };

            if (!String(row.mfrg_supplier || '').trim()) {
                push('high', 'No supplier', 'No supplier is assigned to this SKU. Assign a supplier before ordering.');
            }
            const cp = num(row.CP);
            if (!Number.isFinite(cp) || cp <= 0) {
                push('high', 'No CP', 'Cost price (CP) is missing or zero, so profit and ROI cannot be trusted.');
            }
            const cbm = num(row.cbm);
            if (!Number.isFinite(cbm) || cbm <= 0) {
                push('med', 'No CBM', 'CBM per unit is missing, so container space and freight cannot be calculated.');
            }
            const moq = displayMoqForRow(row);
            if (!Number.isFinite(moq) || moq <= 0) {
                push('med', 'No MOQ', 'MOQ / approved order qty is not set.');
            }

            const nroi = num(row.avg_nroi_pct);
            const npft = num(row.avg_npft_pct);
            if ((Number.isFinite(nroi) && nroi < 0) || (Number.isFinite(npft) && npft < 0)) {
                push('high', 'Negative margin', 'Avg NROI or Avg NPFT is negative. This SKU loses money at the current price/cost.');
            } else if (lowNroiNpft(row)) {
                push('high', 'Low NROI & NPFT', 'Avg NROI is ' + Math.round(nroi) + '% (below 30%) and Avg NPFT is ' + Math.round(npft) + '% (below 10%). Margins are too low to buy at the current price/cost.');
            } else {
                if (Number.isFinite(nroi) && nroi < 50) {
                    push('med', 'Low NROI', 'Avg NROI is ' + Math.round(nroi) + '% (below 50%). Review price or cost before buying.');
                }
                if (Number.isFinite(npft) && npft < 30) {
                    push('med', 'Low NPFT', 'Avg NPFT is ' + Math.round(npft) + '% (below 30%). Margin is thin.');
                }
            }

            const rr = num(row.return_rate);
            if (Number.isFinite(rr) && rr >= 10) {
                push('high', 'High returns', 'Return rate is ' + rr.toFixed(1) + '% (10% or more). Check quality / listing issues before reordering.');
            } else if (Number.isFinite(rr) && rr >= 5) {
                push('med', 'Returns', 'Return rate is ' + rr.toFixed(1) + '% (5% or more). Keep an eye on quality.');
            }
            const rating = num(row.rating);
            if (Number.isFinite(rating) && rating > 0 && rating < 3.5) {
                push('med', 'Low rating', 'Rating is ' + rating.toFixed(1) + ' (below 3.5). Customers are unhappy with this product.');
            }

            const days = daysOfStock(row);
            if (days != null && days >= 240) {
                push('med', 'Overstock', 'Current stock covers ' + days + ' days (240 or more). No need to buy more now.');
            }
            const covered = moqDays(row);
            if (covered != null && covered > 180) {
                push('med', 'MOQ too high', 'MOQ covers ' + covered + ' days of sales (over 180). Ordering MOQ would overstock.');
            }
            const msl = num(row.msl);
            if ((!Number.isFinite(msl) || msl <= 0 || row.msl_default)) {
                push('low', 'No sales', 'No sales history (MSL is 0). Demand is unproven.');
            }
            if (!row.has_cd) {
                push('low', 'No CD', 'No Comparison Data (CD) saved for this SKU.');
            }
            return out;
        }

        function dilColor(ratio) {
            const percent = parseFloat(ratio) * 100;
            if (percent < 25) return '#dc3545';
            if (percent < 50) return '#1b5e20';
            return '#ad1457';
        }

        function applySkuColumnWidth(table) {
            const col = table.getColumn('SKU');
            if (!col) return;
            const width = skuColumnExpanded ? SKU_COL_WIDTH_EXPANDED : SKU_COL_WIDTH_COLLAPSED;
            col.updateDefinition({
                width: width,
                minWidth: width,
                widthGrow: skuColumnExpanded ? 0 : 1
            });
        }

        function prepareRows(rawRows) {
            const rows = (rawRows || []).map(function(item) {
                const sku = String(item.SKU || '');
                const parent = isParentRow(item) || sku.toUpperCase().includes('PARENT');
                const mslRaw = parseFloat(item.msl);
                return Object.assign({}, item, {
                    Parent: item.Parent || '',
                    SKU: sku,
                    is_parent: parent,
                    isParent: parent,
                    msl: Number.isFinite(mslRaw) ? Math.round(mslRaw) : 0,
                    m_avg: parseFloat(item.m_avg) || 0,
                    INV: parseFloat(item.INV) || 0,
                    L30: parseFloat(item.L30) || 0,
                    MOQ: parseFloat(item.MOQ) || 0,
                    multi: parent ? 'N' : multiForSku(sku)
                });
            });

            const childrenByParent = {};
            rows.forEach(function(row) {
                if (row.isParent) return;
                const key = row.Parent || '';
                if (!childrenByParent[key]) childrenByParent[key] = [];
                childrenByParent[key].push(row);
            });

            rows.forEach(function(row) {
                if (!row.isParent) return;
                const children = childrenByParent[row.Parent] || [];
                let sumInv = 0, sumL30 = 0, sumMsl = 0, sumMAvg = 0, sumMoq = 0;
                let sumReturnQty = 0, sumReturnSold = 0;
                let nroiSum = 0, nroiCnt = 0, npftSum = 0, npftCnt = 0;
                let ratSum = 0, ratCnt = 0, revSum = 0, revCnt = 0;
                children.forEach(function(child) {
                    sumInv += parseFloat(child.INV) || 0;
                    sumL30 += parseFloat(child.L30) || 0;
                    sumMsl += parseFloat(child.msl) || 0;
                    sumMAvg += parseFloat(child.m_avg) || 0;
                    sumReturnQty += parseFloat(child.return_qty) || 0;
                    sumReturnSold += parseFloat(child.return_sold_qty) || 0;
                    if (String(child.nr || '').trim().toUpperCase() !== 'NR') {
                        sumMoq += parseFloat(child.MOQ) || 0;
                    }
                    const nroi = parseFloat(child.avg_nroi_pct);
                    if (Number.isFinite(nroi)) { nroiSum += nroi; nroiCnt++; }
                    const npft = parseFloat(child.avg_npft_pct);
                    if (Number.isFinite(npft)) { npftSum += npft; npftCnt++; }
                    const rat = parseFloat(child.rating);
                    if (Number.isFinite(rat)) { ratSum += rat; ratCnt++; }
                    const rev = parseInt(String(child.reviews == null ? '' : child.reviews).replace(/,/g, ''), 10);
                    if (Number.isFinite(rev)) { revSum += rev; revCnt++; }
                });
                row.INV = sumInv;
                row.L30 = sumL30;
                row.msl = Math.round(sumMsl);
                row.m_avg = sumMAvg;
                row.MOQ = sumMoq;
                row.TAT = null;
                row.return_qty = sumReturnQty;
                row.return_sold_qty = sumReturnSold;
                row.return_rate = sumReturnSold > 0 ? Math.round((sumReturnQty / sumReturnSold) * 1000) / 10 : null;
                row.avg_nroi_pct = nroiCnt ? Math.round(nroiSum / nroiCnt) : null;
                row.avg_npft_pct = npftCnt ? Math.round(npftSum / npftCnt) : null;
                row.rating = ratCnt ? Math.round((ratSum / ratCnt) * 10) / 10 : null;
                row.reviews = revCnt ? Math.round(revSum / revCnt) : null;
            });

            return rows;
        }

        const RANK_COLUMNS = [
            { key: 'INV', label: 'INV' },
            { key: 'L30', label: 'L30' },
            { key: 'DIL', label: 'DIL %' },
            { key: 'return_rate', label: 'Return Rate' },
            { key: 'days_cover', label: 'Days' },
            { key: 'monthly_sale', label: 'Monthly Sale' },
            { key: 'msl', label: 'MSL' },
            { key: 'MOQ', label: 'MOQ' },
            { key: 'rating', label: 'Rat' },
            { key: 'TAT', label: 'TAT' },
            { key: 'avg_nroi_pct', label: 'Avg NROI' },
            { key: 'avg_npft_pct', label: 'Avg NPFT' }
        ];
        const PKG_QC_URL = @json(route('forecast.analysis.pkg.qc.data'));
        const PKG_CHECK_FIELDS = ['barcode', 'instructions_item_pkg', 'ctn_instructions', 'packing_instructions', 'instructions_carton_design', 'packing_cdr_path'];
        let pkgQcMap = null;
        const RANK_RULES_SAVE_URL = @json(route('product.ranking.rules.save'));
        const MULTI_SAVE_URL = @json(route('product.ranking.multi.save'));
        let rankRules = @json($rankRules ?? []);
        let rankHiddenColumns = @json($rankHiddenColumns ?? []);
        let multiFlags = @json($multiFlags ?? []);

        function multiForSku(sku) {
            const key = String(sku || '').trim().toUpperCase();
            return multiFlags[key] === 'Y' ? 'Y' : 'N';
        }
        let draftRules = [];
        let draftHiddenColumns = [];

        function columnKeys() {
            return RANK_COLUMNS.map(function(col) { return col.key; });
        }

        function cloneHiddenColumns(columns) {
            const allowed = columnKeys();
            const next = [];
            (columns || []).forEach(function(column) {
                const key = String(column || '');
                if (allowed.indexOf(key) !== -1 && next.indexOf(key) === -1) next.push(key);
            });
            return next;
        }

        function visibleRankColumns() {
            return RANK_COLUMNS.filter(function(col) {
                return draftHiddenColumns.indexOf(col.key) === -1;
            });
        }

        function visibleDraftRules() {
            return draftRules.filter(function(rule) {
                return draftHiddenColumns.indexOf(rule.column) === -1;
            });
        }

        rankHiddenColumns = cloneHiddenColumns(rankHiddenColumns);

        function blankColumnRule(column) {
            return { column: column, min: '', max: '', points: 1, editing: true };
        }

        function rulePoints(rule) {
            const points = parseFloat(rule && rule.points);
            return Number.isFinite(points) ? points : 1;
        }

        function cloneRules(rules) {
            const next = [];
            (rules || []).forEach(function(rule) {
                if (rule && rule.ranges && typeof rule.ranges === 'object') {
                    RANK_COLUMNS.forEach(function(col) {
                        const range = rule.ranges[col.key];
                        if (!range) return;
                        const min = range.min !== null && range.min !== undefined ? range.min : '';
                        const max = range.max !== null && range.max !== undefined ? range.max : '';
                        if (min === '' && max === '') return;
                        next.push({ column: col.key, min: min, max: max, points: 1, editing: false });
                    });
                    return;
                }
                const column = rule && columnKeys().indexOf(rule.column) !== -1 ? rule.column : '';
                if (!column) return;
                next.push({
                    column: column,
                    min: rule.min !== null && rule.min !== undefined ? rule.min : '',
                    max: rule.max !== null && rule.max !== undefined ? rule.max : '',
                    points: rulePoints(rule),
                    editing: false
                });
            });
            return next;
        }

        rankRules = cloneRules(rankRules);

        function rankingValue(row, key) {
            if (!row) return null;
            if (key === 'INV') return parseFloat(row.INV);
            if (key === 'L30') return parseFloat(row.L30);
            if (key === 'msl') return parseFloat(row.msl);
            if (key === 'return_rate') {
                const v = parseFloat(row.return_rate);
                return Number.isFinite(v) ? v : null;
            }
            if (key === 'DIL') {
                const inv = parseFloat(row.INV);
                const l30 = parseFloat(row.L30);
                if (!Number.isFinite(inv) || inv === 0 || !Number.isFinite(l30)) return 0;
                return (l30 / inv) * 100;
            }
            if (key === 'days_cover') return daysOfStock(row);
            if (key === 'monthly_sale') return monthlySale(row);
            if (key === 'MOQ') return displayMoqForRow(row);
            if (key === 'rating') {
                const v = parseFloat(row.rating);
                return Number.isFinite(v) ? v : null;
            }
            if (key === 'TAT') return tatForRow(row);
            if (key === 'avg_nroi_pct') {
                const v = parseFloat(row.avg_nroi_pct);
                return Number.isFinite(v) ? v : null;
            }
            if (key === 'avg_npft_pct') {
                const v = parseFloat(row.avg_npft_pct);
                return Number.isFinite(v) ? v : null;
            }
            return null;
        }

        function tatForRow(row) {
            if (!row || isParentRow(row)) return null;
            const mAvg = parseFloat(row.m_avg) || 0;
            const moq = parseFloat(row.MOQ) || 0;
            if (mAvg <= 0) return null;
            return Math.round(moq / mAvg);
        }

        function nrpValue(row) {
            let value = String(row && row.nr != null ? row.nr : '').trim().toUpperCase();
            if (value !== 'REQ' && value !== 'NR' && value !== 'LATER') value = 'REQ';
            return value;
        }

        function pkgQcContext(row) {
            const sku = String(row && row.SKU ? row.SKU : '').trim().toUpperCase();
            const extra = (pkgQcMap && pkgQcMap[sku]) || {};
            return Object.assign({}, extra, {
                SKU: sku,
                rating: extra.qc_rating,
                reviews: extra.qc_reviews
            });
        }

        function pkgQcHas(row, key) {
            const v = row[key];
            if (v === null || v === undefined) return false;
            if (typeof v === 'number') return Number.isFinite(v) && v !== 0;
            return String(v).trim() !== '';
        }

        function pkgMissing(row) {
            return PKG_CHECK_FIELDS.some(function(field) { return !pkgQcHas(row, field); });
        }

        function qcMissing(row) {
            const lmpMissing = !pkgQcHas(row, 'lmp_price') && !(parseInt(row.lmp_entries_total, 10) > 0);
            const reviewMissing = !row.has_review && !pkgQcHas(row, 'Reviews') && !pkgQcHas(row, 'positive_review')
                && !pkgQcHas(row, 'negative_review') && !pkgQcHas(row, 'improvement');
            return !pkgQcHas(row, 'issues') || !pkgQcHas(row, 'rating') || lmpMissing || reviewMissing;
        }

        function refreshPkgQcCells() {
            if (typeof table === 'undefined' || !table) return;
            const col = table.getColumn('pkg_view');
            const fmt = col && col.getDefinition().formatter;
            if (typeof fmt !== 'function') return;
            col.getCells().forEach(function(cell) {
                const el = cell.getElement();
                if (el) el.innerHTML = fmt(cell);
            });
        }

        function openPkgQcModal(row) {
            const ctx = pkgQcContext(row);
            document.getElementById('prPkgQcSku').textContent = ctx.SKU ? '( ' + ctx.SKU + ' )' : '';
            const fields = [
                ['Barcode', ctx.barcode],
                ['Item Pkg.', ctx.instructions_item_pkg],
                ['Instr Carton', ctx.ctn_instructions],
                ['Design Instr.', ctx.packing_instructions],
                ['Design Instr Carton', ctx.instructions_carton_design],
                ['CDR', ctx.packing_cdr_path],
                ['Issues', ctx.issues],
                ['Rating', ctx.rating],
                ['Reviews', ctx.reviews],
                ['LMP', ctx.lmp_price],
                ['Review note', ctx.Reviews || ctx.positive_review || ctx.negative_review || ctx.improvement]
            ];
            document.getElementById('prPkgQcBody').innerHTML = fields.map(function(item) {
                const raw = item[1] == null ? '' : String(item[1]).trim();
                const missing = raw === '';
                return '<div class="mb-2"><div class="fw-bold small">' + esc(item[0]) + '</div>' +
                    '<div class="border rounded p-2 ' + (missing ? 'text-danger fst-italic' : '') + '">' +
                    (missing ? 'No data' : esc(raw)) + '</div></div>';
            }).join('');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('prPkgQcModal')).show();
        }

        function rangeBound(value) {
            if (value === '' || value === null || value === undefined) return null;
            const n = parseFloat(value);
            return Number.isFinite(n) ? n : null;
        }

        function ruleHasRange(rule) {
            return rangeBound(rule && rule.min) !== null || rangeBound(rule && rule.max) !== null;
        }

        function columnRuleMatches(row, rule) {
            if (!row || isParentRow(row) || !rule || !ruleHasRange(rule)) return false;
            const value = rankingValue(row, rule.column);
            if (!Number.isFinite(value)) return false;
            const min = rangeBound(rule.min);
            const max = rangeBound(rule.max);
            if (min !== null && value < min) return false;
            if (max !== null && value > max) return false;
            return true;
        }

        function pointsForRow(row, rules) {
            if (!row || isParentRow(row)) return 0;
            let total = 0;
            (rules || rankRules).forEach(function(rule) {
                if (columnRuleMatches(row, rule)) total += rulePoints(rule);
            });
            return Math.round(total * 1000) / 1000;
        }

        let rankBoard = {};

        function rebuildRankBoard(rules) {
            const list = rules || rankRules;
            const board = {};
            const scoring = (list || []).some(ruleHasRange);
            const scored = childRows().map(function(row) {
                return {
                    sku: String(row.SKU || '').trim().toUpperCase(),
                    points: pointsForRow(row, list)
                };
            }).filter(function(item) { return item.sku !== ''; });
            scored.sort(function(a, b) {
                if (b.points !== a.points) return b.points - a.points;
                return a.sku.localeCompare(b.sku);
            });
            let rank = 0;
            let lastPoints = null;
            let seen = 0;
            scored.forEach(function(item) {
                seen++;
                if (!scoring) {
                    board[item.sku] = { points: item.points, rank: '' };
                    return;
                }
                if (lastPoints === null || item.points !== lastPoints) {
                    rank = seen;
                    lastPoints = item.points;
                }
                board[item.sku] = { points: item.points, rank: String(rank) };
            });
            rankBoard = board;
        }

        function rankEntry(row) {
            const sku = String(row && row.SKU ? row.SKU : '').trim().toUpperCase();
            return sku && rankBoard[sku] ? rankBoard[sku] : null;
        }

        function rankForRow(row) {
            if (!row || isParentRow(row)) return '';
            const entry = rankEntry(row);
            return entry ? entry.rank : '';
        }

        function childRows() {
            if (typeof table === 'undefined' || !table) return [];
            return table.getRows().map(function(row) { return row.getData(); }).filter(function(row) {
                return !isParentRow(row);
            });
        }

        function ruleCounts(rules) {
            const rows = childRows();
            const counts = rules.map(function() { return 0; });
            let ranked = 0;
            rows.forEach(function(row) {
                let scored = false;
                rules.forEach(function(rule, index) {
                    if (!columnRuleMatches(row, rule)) return;
                    counts[index]++;
                    scored = true;
                });
                if (scored) ranked++;
            });
            return { counts: counts, total: rows.length, ranked: ranked, unranked: rows.length - ranked };
        }

        let rowView = 'sku';

        function currentRowView() {
            const select = document.getElementById('pr-row-filter');
            const value = select ? String(select.value || 'sku') : rowView;
            return value === 'parent' || value === 'both' ? value : 'sku';
        }

        function selectedNrpValues() {
            const boxes = Array.from(document.querySelectorAll('.pr-nrp-ms'));
            let checked = boxes.filter(function(box) { return box.checked; }).map(function(box) { return box.value; });
            if (!checked.length) {
                boxes.forEach(function(box) { box.checked = true; });
                checked = boxes.map(function(box) { return box.value; });
            }
            updateNrpFilterLabel(checked);
            if (checked.length === boxes.length) return null;
            return new Set(checked);
        }

        function updateNrpFilterLabel(checked) {
            const btn = document.getElementById('pr-nrp-filter-btn');
            if (!btn) return;
            const labels = { REQ: 'REQ', NR: '2BDC', LATER: 'LATER' };
            const values = checked || Array.from(document.querySelectorAll('.pr-nrp-ms:checked')).map(function(box) { return box.value; });
            if (!values.length || values.length === 3) {
                btn.textContent = 'NRP';
                btn.title = 'Filter by NRP: all';
                return;
            }
            btn.textContent = 'NRP: ' + values.map(function(value) { return labels[value] || value; }).join(', ');
            btn.title = 'Filter by NRP: ' + values.map(function(value) { return labels[value] || value; }).join(', ');
        }

        function applyTableFilters() {
            rowView = currentRowView();
            const q = String((document.getElementById('pr-search') || {}).value || '').trim().toLowerCase();
            const nrpSet = selectedNrpValues();
            const parentsWithNrp = new Set();
            if (nrpSet && typeof table !== 'undefined' && table) {
                table.getData().forEach(function(row) {
                    if (!isParentRow(row) && nrpSet.has(nrpValue(row))) {
                        parentsWithNrp.add(String(row.Parent || ''));
                    }
                });
            }
            table.setFilter(function(data) {
                const parent = isParentRow(data);
                if (rowView === 'sku' && parent) return false;
                if (rowView === 'parent' && !parent) return false;
                if (!rowMatchesSearch(data, q)) return false;
                if (!nrpSet) return true;
                if (parent) return parentsWithNrp.has(String(data.Parent || ''));
                return nrpSet.has(nrpValue(data));
            });
        }

        function rowMatchesSearch(row, q) {
            if (!q) return true;
            return String(row.Parent || '').toLowerCase().includes(q) ||
                String(row.SKU || '').toLowerCase().includes(q);
        }

        function refreshCount(tableInstance) {
            const q = String((document.getElementById('pr-search') || {}).value || '').trim().toLowerCase();
            const rows = tableInstance.getData('active');
            const searchedChildren = tableInstance.getData().filter(function(row) {
                return !isParentRow(row) && rowMatchesSearch(row, q);
            }).length;
            const childCount = currentRowView() === 'parent' ? searchedChildren : rows.filter(function(row) { return !isParentRow(row); }).length;
            const parentCount = rows.filter(function(row) { return isParentRow(row); }).length;
            const badgeCount = currentRowView() === 'parent' ? parentCount : childCount;
            document.getElementById('pr-count-badge').textContent = badgeCount.toLocaleString('en-US');
            const col = tableInstance.getColumn('SKU');
            const titleEl = col && col.getElement() ? col.getElement().querySelector('.tabulator-col-title') : null;
            const label = titleEl ? titleEl.querySelector('.pr-sku-title-toggle') : null;
            if (label) label.textContent = 'SKU (' + childCount + ')';
            document.getElementById('pr-rank-rules-count').textContent = String(rankRules.length);
        }

        function rangeText(value) {
            return value === '' || value === null || value === undefined ? 'Any' : String(value);
        }

        function renderRuleModal() {
            const list = document.getElementById('pr-rule-list');
            const stats = ruleCounts(draftRules);
            const visibleStats = ruleCounts(visibleDraftRules());
            document.getElementById('pr-rule-sku-total').textContent = visibleStats.total.toLocaleString('en-US');
            document.getElementById('pr-rule-ranked-total').textContent = visibleStats.ranked.toLocaleString('en-US');
            document.getElementById('pr-rule-unranked-total').textContent = visibleStats.unranked.toLocaleString('en-US');

            const visibleColumns = visibleRankColumns();
            const body = visibleColumns.map(function(col) {
                const rules = draftRules.map(function(rule, index) {
                    return { rule: rule, index: index };
                }).filter(function(item) { return item.rule.column === col.key; });
                const columnHead = '<div class="pr-rule-column-head">' +
                    '<strong>' + esc(col.label) + '</strong>' +
                    '<span class="pr-rule-column-count" title="' + rules.length + (rules.length === 1 ? ' rule' : ' rules') + '">' + rules.length + '</span>' +
                    '<span class="pr-rule-column-actions">' +
                    '<button type="button" class="pr-rule-icon pr-rule-add" data-column="' + esc(col.key) + '" title="Add rule" aria-label="Add rule"><i class="fas fa-plus"></i></button>' +
                    '<button type="button" class="pr-rule-icon pr-rule-column-delete" data-column="' + esc(col.key) + '" title="Delete column" aria-label="Delete column"><i class="fas fa-trash"></i></button>' +
                    '</span></div>';
                if (!rules.length) {
                    return '<tr class="pr-rule-column" data-column="' + esc(col.key) + '">' +
                        '<td>' + columnHead + '</td>' +
                        '<td class="pr-rule-empty">No rule</td>' +
                        '<td></td><td></td><td></td>' +
                        '</tr>';
                }
                return rules.map(function(item, ruleOffset) {
                    const rule = item.rule;
                    const index = item.index;
                    const count = (stats.counts[index] || 0).toLocaleString('en-US');
                    const follow = ruleOffset === 0 ? '' : ' pr-rule-follow';
                    const columnCell = ruleOffset === 0 ? columnHead : esc(col.label);
                    if (rule.editing) {
                        return '<tr class="pr-rule-item is-editing' + follow + '" data-index="' + index + '" data-column="' + esc(col.key) + '">' +
                            '<td>' + columnCell + '</td>' +
                            '<td><div class="pr-rule-fields">' +
                            '<input type="number" step="any" class="form-control form-control-sm pr-rule-min" data-index="' + index + '" placeholder="Min" value="' + esc(rule.min) + '" aria-label="Min">' +
                            '<span>to</span>' +
                            '<input type="number" step="any" class="form-control form-control-sm pr-rule-max" data-index="' + index + '" placeholder="Max" value="' + esc(rule.max) + '" aria-label="Max">' +
                            '</div></td>' +
                            '<td><input type="number" step="any" class="form-control form-control-sm pr-rule-points" data-index="' + index + '" placeholder="Points" value="' + esc(rulePoints(rule)) + '" aria-label="Points" style="width:72px;"></td>' +
                            '<td><span class="pr-rule-count" title="Child SKUs inside this range">' + count + '</span></td>' +
                            '<td><div class="pr-rule-actions"><button type="button" class="pr-rule-icon pr-rule-delete" data-index="' + index + '" title="Delete rule" aria-label="Delete rule"><i class="fas fa-trash"></i></button></div></td>' +
                            '</tr>';
                    }
                    return '<tr class="pr-rule-item' + follow + '" data-index="' + index + '" data-column="' + esc(col.key) + '">' +
                        '<td>' + columnCell + '</td>' +
                        '<td>' + esc(rangeText(rule.min)) + ' to ' + esc(rangeText(rule.max)) + '</td>' +
                        '<td><span class="pr-points-pill">' + esc(rulePoints(rule)) + ' pt</span></td>' +
                        '<td><span class="pr-rule-count" title="Child SKUs inside this range">' + count + '</span></td>' +
                        '<td><div class="pr-rule-actions">' +
                        '<button type="button" class="pr-rule-icon pr-rule-edit" data-index="' + index + '" title="Edit rule" aria-label="Edit rule"><i class="fas fa-pen"></i></button>' +
                        '<button type="button" class="pr-rule-icon pr-rule-delete" data-index="' + index + '" title="Delete rule" aria-label="Delete rule"><i class="fas fa-trash"></i></button>' +
                        '</div></td>' +
                        '</tr>';
                }).join('');
            }).join('');
            if (!visibleColumns.length) {
                list.innerHTML = '<div class="text-muted small mb-2">Every column box is deleted.</div>';
            } else {
                list.innerHTML = '<table class="pr-rule-table">' +
                    '<thead><tr><th>Column</th><th>Range</th><th>Points</th><th>Count</th><th>Actions</th></tr></thead>' +
                    '<tbody>' + body + '</tbody></table>';
            }
            if (draftHiddenColumns.length) {
                const labels = {};
                RANK_COLUMNS.forEach(function(col) { labels[col.key] = col.label; });
                list.innerHTML += '<div class="pr-rule-deleted">' +
                    '<div class="pr-rule-deleted-title">Deleted columns</div>' +
                    '<div class="pr-rule-deleted-list">' +
                    draftHiddenColumns.map(function(column) {
                        return '<button type="button" class="pr-rule-column-restore" data-column="' + esc(column) + '"><i class="fas fa-undo"></i> ' + esc(labels[column] || column) + '</button>';
                    }).join('') +
                    '</div></div>';
            }
        }

        function readDraftFromModal() {
            document.querySelectorAll('#pr-rule-list .pr-rule-item.is-editing').forEach(function(item) {
                const index = Number(item.getAttribute('data-index'));
                if (!draftRules[index]) return;
                const min = item.querySelector('.pr-rule-min');
                const max = item.querySelector('.pr-rule-max');
                const points = item.querySelector('.pr-rule-points');
                draftRules[index].min = min ? min.value : '';
                draftRules[index].max = max ? max.value : '';
                draftRules[index].points = rulePoints({ points: points ? points.value : 1 });
            });
        }

        function refreshRuleCountsOnly() {
            const stats = ruleCounts(draftRules);
            const visibleStats = ruleCounts(visibleDraftRules());
            document.getElementById('pr-rule-sku-total').textContent = visibleStats.total.toLocaleString('en-US');
            document.getElementById('pr-rule-ranked-total').textContent = visibleStats.ranked.toLocaleString('en-US');
            document.getElementById('pr-rule-unranked-total').textContent = visibleStats.unranked.toLocaleString('en-US');
            document.querySelectorAll('#pr-rule-list .pr-rule-item').forEach(function(item) {
                const badge = item.querySelector('.pr-rule-count');
                const index = Number(item.getAttribute('data-index'));
                if (badge) badge.textContent = (stats.counts[index] || 0).toLocaleString('en-US');
            });
        }

        let nrpEditRows = [];

        function csrfToken() {
            const meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.content : '';
        }

        function recomputeParentMoq(parentName) {
            const parentKey = String(parentName || '');
            let sumMoq = 0;
            let parentRow = null;
            table.getRows().forEach(function(row) {
                const d = row.getData() || {};
                if (isParentRow(d)) {
                    if (String(d.Parent || '') === parentKey) parentRow = row;
                    return;
                }
                if (String(d.Parent || '') !== parentKey) return;
                if (String(d.nr || '').trim().toUpperCase() !== 'NR') {
                    sumMoq += parseFloat(d.MOQ) || 0;
                }
            });
            if (parentRow) parentRow.update({ MOQ: sumMoq });
        }

        function openNrpEditModal(rows) {
            nrpEditRows = (rows || []).filter(function(row) {
                return row && !isParentRow(row.getData());
            });
            const status = document.getElementById('prNrpEditStatus');
            const note = document.getElementById('pr-note');
            if (!nrpEditRows.length) {
                if (note) note.textContent = 'Select a child SKU, then click Edit to change NRP and Multi.';
                return;
            }
            if (note) note.textContent = 'Same Forecast Analysis values, including NRP, Rat, TAT, Avg NROI, Avg NPFT and PKG/QC. Rank Rules give points when a column value is inside a range. Rank 1 is the highest points. Multi starts as N and is changed from Edit. Rows stay sorted by MSL, highest first.';
            const first = nrpValue(nrpEditRows[0].getData());
            const same = nrpEditRows.every(function(row) {
                return nrpValue(row.getData()) === first;
            });
            const firstMulti = multiForSku(nrpEditRows[0].getData().SKU);
            const sameMulti = nrpEditRows.every(function(row) {
                return multiForSku(row.getData().SKU) === firstMulti;
            });
            const skuLabel = nrpEditRows.length === 1
                ? '(' + String(nrpEditRows[0].getData().SKU || '') + ')'
                : '(' + nrpEditRows.length + ' SKUs)';
            document.getElementById('prNrpEditSku').textContent = skuLabel;
            document.querySelectorAll('input[name="pr-nrp-value"]').forEach(function(input) {
                input.checked = same && input.value === first;
            });
            document.querySelectorAll('input[name="pr-multi-value"]').forEach(function(input) {
                input.checked = sameMulti && input.value === firstMulti;
            });
            if (status) {
                status.textContent = (same && sameMulti)
                    ? ''
                    : 'Selected SKUs have different values. Saving applies one NRP and one Multi to all of them.';
            }
            bootstrap.Modal.getOrCreateInstance(document.getElementById('prNrpEditModal')).show();
        }

        function saveMultiValue(rows, value) {
            return fetch(MULTI_SAVE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken()
                },
                body: JSON.stringify({
                    skus: rows.map(function(row) { return String(row.getData().SKU || ''); }),
                    multi: value
                })
            }).then(function(res) {
                return res.json().then(function(payload) {
                    if (!res.ok || !payload || payload.success === false) {
                        throw new Error((payload && payload.message) || 'Could not save Multi.');
                    }
                    return payload;
                });
            });
        }

        function saveNrpValue(row, value) {
            const d = row.getData() || {};
            const body = new URLSearchParams();
            body.set('sku', String(d.SKU || ''));
            body.set('parent', String(d.Parent || ''));
            body.set('column', 'NR');
            body.set('value', value);
            body.set('_token', csrfToken());
            return fetch('/update-forecast-data', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken()
                },
                body: body
            }).then(function(res) {
                return res.json().then(function(payload) {
                    if (!res.ok || !payload || payload.success === false) {
                        throw new Error((payload && payload.message) || 'Could not save NRP.');
                    }
                    return payload;
                });
            });
        }

        const table = new Tabulator('#product-ranking-table', {
            height: 'calc(100vh - 220px)',
            layout: 'fitColumns',
            placeholder: 'Loading forecast data…',
            ajaxURL: '/forecast-analysis-data-view',
            ajaxConfig: {
                method: 'GET',
                headers: {
                    'Cache-Control': 'no-cache, no-store, must-revalidate',
                    'Pragma': 'no-cache'
                }
            },
            ajaxResponse: function(url, params, response) {
                return prepareRows(Array.isArray(response && response.data) ? response.data : []);
            },
            ajaxError: function() {
                const note = document.getElementById('pr-note');
                if (note) note.textContent = 'Could not load Forecast Analysis data.';
            },
            index: 'SKU',
            selectableRows: true,
            selectableRowsCheck: function(row) {
                return !isParentRow(row.getData());
            },
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [10, 25, 50, 100, 200],
            paginationCounter: 'rows',
            initialSort: [{ column: 'msl', dir: 'desc' }],
            movableColumns: true,
            resizableColumns: true,
            columnDefaults: {
                headerHozAlign: 'center',
                vertAlign: 'middle'
            },
            rowFormatter: function(row) {
                if (isParentRow(row.getData())) {
                    row.getElement().style.background = '#eef6f5';
                    row.getElement().style.fontWeight = '700';
                    row.getCells().forEach(function(cell) {
                        const el = cell.getElement();
                        if (el.classList.contains('tabulator-frozen')) el.style.backgroundColor = '#eef6f5';
                    });
                }
            },
            columns: [
                {
                    formatter: 'rowSelection',
                    frozen: true,
                    titleFormatter: function(cell) {
                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.style.margin = '0';
                        checkbox.style.cursor = 'pointer';
                        checkbox.addEventListener('click', function(e) {
                            e.stopPropagation();
                            const rows = cell.getTable().getRows('active').filter(function(row) {
                                return !isParentRow(row.getData());
                            });
                            if (checkbox.checked) rows.forEach(function(row) { row.select(); });
                            else rows.forEach(function(row) { row.deselect(); });
                        });
                        return checkbox;
                    },
                    hozAlign: 'center',
                    headerSort: false,
                    width: 40,
                    minWidth: 40,
                    movable: false,
                    cellClick: function(e, cell) {
                        e.stopPropagation();
                        const row = cell.getRow();
                        if (isParentRow(row.getData())) return;
                        row.toggleSelect();
                    }
                },
                {
                    title: '#',
                    field: 'Image',
                    frozen: true,
                    movable: false,
                    headerSort: true,
                    formatter: function(cell) {
                        const url = cell.getValue();
                        if (!url) return '<span class="text-muted">N/A</span>';
                        const fallbackSvg = "data:image/svg+xml;utf8," + encodeURIComponent(
                            "<svg xmlns='http://www.w3.org/2000/svg' width='30' height='30'><rect width='100%' height='100%' fill='%23f3f4f6'/><text x='50%' y='52%' font-size='8' text-anchor='middle' fill='%239ca3af' font-family='Arial'>No Img</text></svg>"
                        );
                        return '<img src="' + esc(url) + '" data-full="' + esc(url) + '" class="hover-thumb" alt="" ' +
                            'onerror="this.onerror=null;this.dataset.full=\'\';this.src=\'' + fallbackSvg + '\';" ' +
                            'style="width:30px;height:30px;border-radius:6px;object-fit:contain;box-shadow:0 1px 4px #0001;cursor:pointer;">';
                    },
                    width: 52,
                    minWidth: 48,
                    maxWidth: 56,
                    widthGrow: 0
                },
                {
                    title: 'Parent',
                    field: 'Parent',
                    frozen: true,
                    movable: false,
                    width: 92,
                    minWidth: 72,
                    maxWidth: 180,
                    widthGrow: 0,
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Search parent.',
                    headerFilterFunc: 'like',
                    formatter: function(cell) {
                        const v = cell.getValue() == null ? '' : String(cell.getValue());
                        if (!v) return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        return '<span title="' + esc(v) + '" style="display:flex;align-items:center;overflow:hidden;min-width:0;">' +
                            '<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;">' + esc(v) + '</span>' +
                            '<i class="fa fa-copy pr-copy" data-copy="' + esc(v) + '" title="Copy Parent" style="cursor:pointer;margin-left:5px;color:#6c757d;font-size:11px;flex-shrink:0;"></i></span>';
                    }
                },
                {
                    title: 'SKU',
                    field: 'SKU',
                    frozen: true,
                    movable: false,
                    width: skuColumnExpanded ? SKU_COL_WIDTH_EXPANDED : SKU_COL_WIDTH_COLLAPSED,
                    minWidth: skuColumnExpanded ? SKU_COL_WIDTH_EXPANDED : SKU_COL_WIDTH_COLLAPSED,
                    widthGrow: skuColumnExpanded ? 0 : 1,
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Search sku.',
                    headerFilterFunc: 'like',
                    titleFormatter: function(cell) {
                        const label = document.createElement('span');
                        label.className = 'pr-sku-title-toggle';
                        label.textContent = cell.getValue() || 'SKU';
                        label.title = skuColumnExpanded ? 'Click to collapse SKU column' : 'Click to expand SKU column';
                        label.addEventListener('mousedown', function(e) { e.stopPropagation(); });
                        label.addEventListener('click', function(e) {
                            e.preventDefault();
                            e.stopPropagation();
                            skuColumnExpanded = !skuColumnExpanded;
                            try {
                                sessionStorage.setItem('productRanking.skuColumnExpanded', skuColumnExpanded ? '1' : '0');
                            } catch (err) { /* ignore */ }
                            applySkuColumnWidth(cell.getTable());
                        });
                        return label;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const v = cell.getValue() == null ? '' : String(cell.getValue());
                        const buyerLink = String(rowData.Clink || '').trim();
                        const buyerBtn = buyerLink
                            ? '<a href="' + esc(buyerLink) + '" target="_blank" class="btn btn-sm btn-outline-primary" title="Buyer Link" style="padding:1px 6px;font-size:11px;line-height:1.4;flex-shrink:0;">B</a>'
                            : '';
                        return '<div style="display:flex;align-items:center;gap:4px;min-width:0;">' +
                            '<span title="' + esc(v) + '" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;">' + esc(v) + '</span>' +
                            '<i class="fa fa-copy pr-copy" data-copy="' + esc(v) + '" title="Copy SKU" style="cursor:pointer;margin-left:6px;color:#6c757d;font-size:12px;flex-shrink:0;"></i>' +
                            buyerBtn +
                            '</div>';
                    }
                },
                {
                    title: 'Rank',
                    field: 'rank',
                    frozen: true,
                    movable: false,
                    width: 72,
                    minWidth: 62,
                    headerSort: true,
                    hozAlign: 'center',
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Rank',
                    headerTooltip: 'Rank 1 is the SKU with the highest points.',
                    accessor: function(value, data) { return rankForRow(data || value); },
                    sorter: function(a, b, aRow, bRow) {
                        const rankNumber = function(row) {
                            const data = row.getData();
                            if (isParentRow(data)) return 999999;
                            const rank = parseInt(rankForRow(data), 10);
                            return Number.isFinite(rank) ? rank : 999998;
                        };
                        return rankNumber(aRow) - rankNumber(bRow);
                    },
                    headerFilterFunc: function(headerValue, rowValue, rowData) {
                        if (!headerValue) return true;
                        return String(rankForRow(rowData) || '').toLowerCase().includes(String(headerValue).toLowerCase());
                    },
                    formatter: function(cell) {
                        const data = cell.getRow().getData() || {};
                        if (isParentRow(data)) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        const rank = rankForRow(data);
                        if (!rank) return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        return '<span class="pr-rank-pill">' + esc(rank) + '</span>';
                    }
                },
                {
                    title: 'Points',
                    field: 'points',
                    frozen: true,
                    movable: false,
                    width: 72,
                    minWidth: 62,
                    headerSort: true,
                    hozAlign: 'center',
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Points',
                    headerTooltip: 'Points earned from Rank Rules.',
                    accessor: function(value, data) {
                        const row = data && typeof data === 'object' ? data : value;
                        if (!row || typeof row !== 'object' || isParentRow(row)) return null;
                        const entry = rankEntry(row);
                        return entry ? entry.points : 0;
                    },
                    sorter: function(a, b, aRow, bRow) {
                        const pointsOf = function(row) {
                            const data = row.getData() || {};
                            if (isParentRow(data)) return -1;
                            const entry = rankEntry(data);
                            return entry ? entry.points : 0;
                        };
                        return pointsOf(aRow) - pointsOf(bRow);
                    },
                    headerFilterFunc: function(headerValue, rowValue, rowData) {
                        if (!headerValue) return true;
                        const entry = rankEntry(rowData);
                        return String(entry ? entry.points : 0).includes(String(headerValue));
                    },
                    formatter: function(cell) {
                        const data = cell.getRow().getData() || {};
                        if (isParentRow(data)) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        const entry = rankEntry(data);
                        const points = entry ? entry.points : 0;
                        return '<span class="pr-points-pill">' + esc(points) + '</span>';
                    }
                },
                {
                    title: 'Multi',
                    field: 'multi',
                    width: 64,
                    minWidth: 56,
                    headerSort: true,
                    hozAlign: 'center',
                    headerFilter: 'list',
                    headerFilterParams: { values: { '': 'All', 'Y': 'Y', 'N': 'N' }, clearable: false },
                    headerTooltip: 'Multi starts as N. Change it from Edit.',
                    accessor: function(row) {
                        if (!row || isParentRow(row)) return 'N';
                        return multiForSku(row.SKU);
                    },
                    formatter: function(cell) {
                        const value = cell.getValue() === 'Y' ? 'Y' : 'N';
                        const color = value === 'Y' ? '#15803d' : '#64748b';
                        return '<span style="display:block;text-align:center;font-weight:800;color:' + color + ';">' + value + '</span>';
                    }
                },
                {
                    title: 'Alert',
                    field: 'alert',
                    headerSort: true,
                    hozAlign: 'center',
                    width: 84,
                    minWidth: 70,
                    headerTooltip: 'Issues to address before purchasing (hover a badge for details). Red = critical, amber = review, grey = info.',
                    sorter: function(a, b, aRow, bRow) {
                        const w = { high: 100, med: 10, low: 1 };
                        const score = function(r) {
                            return rowAlerts(r.getData()).reduce(function(s, x) { return s + (w[x.sev] || 0); }, 0);
                        };
                        return score(aRow) - score(bRow);
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (isParentRow(d)) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        const alerts = rowAlerts(d);
                        if (!alerts.length) {
                            const okTip = String(d.nr || '').trim().toUpperCase() === 'NR'
                                ? 'NR (do not reorder): no alerts checked'
                                : 'No issues found. Ready to purchase.';
                            return '<span style="display:block;text-align:center;color:#16a34a;font-weight:700;" title="' + okTip + '">&#10003;</span>';
                        }
                        const rank = { high: 3, med: 2, low: 1 };
                        const top = alerts.reduce(function(a, b) { return rank[b.sev] > rank[a.sev] ? b : a; });
                        const colors = {
                            high: { bg: '#fee2e2', fg: '#b91c1c', bd: '#fca5a5' },
                            med: { bg: '#fef3c7', fg: '#a16207', bd: '#fcd34d' },
                            low: { bg: '#f3f4f6', fg: '#4b5563', bd: '#d1d5db' }
                        };
                        const c = colors[top.sev];
                        const sevName = { high: 'CRITICAL', med: 'REVIEW', low: 'INFO' };
                        const tip = alerts.map(function(a) {
                            return '[' + sevName[a.sev] + '] ' + a.label + ': ' + a.text;
                        }).join('\n');
                        const more = alerts.length > 1 ? ' +' + (alerts.length - 1) : '';
                        return '<span style="display:inline-block;max-width:100%;padding:1px 6px;border-radius:10px;font-size:0.68rem;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:help;' +
                            'background:' + c.bg + ';color:' + c.fg + ';border:1px solid ' + c.bd + ';" title="' + esc(tip) + '">' +
                            '&#9888; ' + esc(top.label) + more + '</span>';
                    }
                },
                {
                    title: 'INV',
                    field: 'INV',
                    hozAlign: 'center',
                    headerSort: true,
                    sorter: 'number',
                    headerFilter: 'list',
                    headerFilterParams: { values: { '': 'All', '0': '0', 'gt0': '> 0' }, clearable: false },
                    headerFilterFunc: function(headerValue, rowValue) {
                        if (headerValue === '' || headerValue == null) return true;
                        const n = parseFloat(rowValue) || 0;
                        if (String(headerValue) === '0') return n === 0;
                        if (headerValue === 'gt0') return n > 0;
                        return true;
                    },
                    formatter: function(cell) {
                        return '<span style="display:block;text-align:center;">' + (parseFloat(cell.getValue()) || 0) + '</span>';
                    }
                },
                {
                    title: 'l30',
                    field: 'L30',
                    hozAlign: 'center',
                    sorter: 'number',
                    formatter: function(cell) {
                        return '<span style="display:block;text-align:center;">' + (parseFloat(cell.getValue()) || 0) + '</span>';
                    }
                },
                {
                    title: 'DIL',
                    field: 'ov_dil',
                    headerSort: true,
                    hozAlign: 'center',
                    accessor: function(row) {
                        if (!row) return 0;
                        const l30 = parseFloat(row.L30);
                        const inv = parseFloat(row.INV);
                        if (!isNaN(l30) && !isNaN(inv) && inv !== 0) return l30 / inv;
                        return 0;
                    },
                    sorter: 'number',
                    formatter: function(cell) {
                        const data = cell.getData();
                        const l30 = parseFloat(data.L30);
                        const inv = parseFloat(data.INV);
                        if (!isNaN(l30) && !isNaN(inv) && inv !== 0) {
                            const dilDecimal = l30 / inv;
                            const percent = Math.round(dilDecimal * 100);
                            return '<div class="text-center"><span class="pr-dil-pct" style="color:' + dilColor(dilDecimal) + ';">' + percent + '%</span></div>';
                        }
                        return '<div class="text-center"><span class="pr-dil-pct" style="color:#b71c1c;">0%</span></div>';
                    }
                },
                {
                    title: 'Return Rate',
                    field: 'return_rate',
                    headerSort: true,
                    hozAlign: 'center',
                    width: 80,
                    minWidth: 68,
                    sorter: 'number',
                    headerTooltip: 'Return Rate = returned qty (last 12 months, refund records) ÷ units sold (last 12 months + L30)',
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        const v = parseFloat(d.return_rate);
                        if (!Number.isFinite(v)) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        const retQty = parseFloat(d.return_qty) || 0;
                        const sold = parseFloat(d.return_sold_qty) || 0;
                        let col = '#28a745';
                        if (v >= 10) col = '#a00211';
                        else if (v >= 5) col = '#B8860B';
                        return '<span style="display:block;text-align:center;font-weight:700;color:' + col + ';" title="Returned ' + retQty + ' ÷ sold ' + sold + '">' +
                            v.toFixed(1) + '%</span>';
                    }
                },
                {
                    title: 'Days',
                    field: 'days_cover',
                    headerSort: true,
                    hozAlign: 'center',
                    width: 58,
                    minWidth: 48,
                    maxWidth: 72,
                    headerTooltip: 'Days of stock = INV ÷ (MSL monthly avg ÷ 30)',
                    accessor: function(row) { return daysOfStock(row); },
                    sorter: function(a, b, aRow, bRow) {
                        const av = daysOfStock(aRow.getData());
                        const bv = daysOfStock(bRow.getData());
                        if (av == null && bv == null) return 0;
                        if (av == null) return 1;
                        if (bv == null) return -1;
                        return av - bv;
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (isParentRow(d)) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        const days = daysOfStock(d);
                        if (days == null) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        const color = days < 120 ? '#b71c1c' : '#111827';
                        return '<span style="display:block;text-align:center;font-weight:700;color:' + color + ';">' + days + '</span>';
                    }
                },
                {
                    title: 'Monthly Sale',
                    field: 'monthly_sale',
                    headerSort: true,
                    hozAlign: 'center',
                    headerTooltip: 'Monthly Sale = MSL / 4',
                    accessor: function(row) { return monthlySale(row); },
                    sorter: function(a, b, aRow, bRow) {
                        return monthlySale(aRow.getData()) - monthlySale(bRow.getData());
                    },
                    formatter: function(cell) {
                        return '<span style="display:block;text-align:center;">' + Math.round(monthlySale(cell.getRow().getData())) + '</span>';
                    }
                },
                {
                    title: 'MSL',
                    field: 'msl',
                    hozAlign: 'center',
                    sorter: 'number',
                    headerTooltip: 'MSL = sum of the TOP 4 highest-selling months of the last 2 years',
                    accessor: function(row) {
                        return (row && row.msl !== undefined && row.msl !== null) ? row.msl : 0;
                    },
                    formatter: function(cell) {
                        const value = cell.getValue() || 0;
                        return '<div style="text-align:center;font-weight:bold;">' + value + '</div>';
                    }
                },
                {
                    title: 'MOQ',
                    field: 'MOQ',
                    headerTooltip: 'Minimum Order Quantity',
                    headerSort: true,
                    hozAlign: 'center',
                    sorter: function(a, b, aRow, bRow) {
                        return displayMoqForRow(aRow.getData()) - displayMoqForRow(bRow.getData());
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const moqNum = displayMoqForRow(rowData);
                        if (isParentRow(rowData)) {
                            return '<div style="text-align:center;font-weight:bold;color:#6c757d;" title="Total MOQ for this parent">' + esc(moqNum) + '</div>';
                        }
                        let moqColor = '#212529';
                        const msl = parseFloat(rowData.msl);
                        if (Number.isFinite(moqNum) && Number.isFinite(msl) && msl > 0) {
                            if (moqNum < msl) moqColor = '#1b5e20';
                            else if (moqNum > msl) moqColor = '#b71c1c';
                        }
                        const disp = Number.isInteger(moqNum) ? String(moqNum) : moqNum.toFixed(2).replace(/\.?0+$/, '');
                        return '<span style="display:block;text-align:center;font-weight:bold;color:' + moqColor + ';">' + esc(disp) + '</span>';
                    }
                },
                {
                    title: 'NRP',
                    field: 'nr',
                    minWidth: 52,
                    hozAlign: 'center',
                    headerSort: true,
                    headerTooltip: 'REQ = green, 2BDC = red, LATER = yellow.',
                    accessor: function(row) { return nrpValue(row); },
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        const value = nrpValue(d);
                        let dotColor = '#22c55e';
                        let tip = 'REQ';
                        if (value === 'NR') { dotColor = '#dc3545'; tip = '2BDC'; }
                        else if (value === 'LATER') { dotColor = '#facc15'; tip = 'LATER'; }
                        return '<div class="d-flex justify-content-center align-items-center w-100" title="' + tip + '">' +
                            '<span class="nrp-status-dot" style="background-color:' + dotColor + ';"></span></div>';
                    }
                },
                {
                    title: 'Rat',
                    field: 'rating',
                    minWidth: 48,
                    width: 56,
                    headerSort: true,
                    hozAlign: 'center',
                    headerTooltip: 'Rating & reviews (Jungle Scout)',
                    sorter: 'number',
                    accessor: function(row) {
                        const n = parseFloat(row && row.rating);
                        return Number.isFinite(n) ? n : null;
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        const rVal = parseFloat(d.rating);
                        const hasRating = d.rating !== null && d.rating !== undefined && String(d.rating).trim() !== '' && Number.isFinite(rVal);
                        const revParsed = parseInt(String(d.reviews == null ? '' : d.reviews).replace(/,/g, ''), 10);
                        const hasReviews = Number.isFinite(revParsed) && revParsed >= 0 && String(d.reviews).trim() !== '';
                        if (!hasRating && !hasReviews) {
                            return '<div style="text-align:center;color:#6c757d;">—</div>';
                        }
                        let starColor = '#b91c1c';
                        let wrap = '';
                        if (hasRating) {
                            if (rVal >= 4.5) { starColor = '#9d174d'; wrap = 'background:#fce7f3;border-radius:2px;padding:0 1px;'; }
                            else if (rVal >= 4) starColor = '#15803d';
                            else if (rVal >= 3.5) starColor = '#a16207';
                        }
                        const ratingLine = hasRating ? (Number.isInteger(rVal) ? String(rVal) : rVal.toFixed(1)) : '—';
                        const revLine = hasReviews ? ('(' + revParsed.toLocaleString('en-US') + ')') : (hasRating ? '(0)' : '');
                        return '<div style="text-align:center;' + wrap + '">' +
                            '<span style="font-weight:700;color:' + starColor + ';"><i class="fas fa-star" style="font-size:0.68rem;"></i> ' + ratingLine + '</span>' +
                            (revLine ? '<br><span style="font-size:0.62rem;color:#5c5c5c;">' + revLine + '</span>' : '') +
                            '</div>';
                    }
                },
                {
                    title: 'TAT',
                    field: 'TAT',
                    headerSort: true,
                    hozAlign: 'center',
                    headerTooltip: 'Turn Around Time (Months) = MOQ ÷ monthly average',
                    accessor: function(row) { return tatForRow(row); },
                    sorter: function(a, b, aRow, bRow) {
                        const va = tatForRow(aRow.getData());
                        const vb = tatForRow(bRow.getData());
                        if (va == null && vb == null) return 0;
                        if (va == null) return 1;
                        if (vb == null) return -1;
                        return va - vb;
                    },
                    formatter: function(cell) {
                        const tat = tatForRow(cell.getRow().getData());
                        if (tat == null) return '<span style="display:block;text-align:center;color:#6c757d;">—</span>';
                        let color = '#1b5e20';
                        if (tat > 6) color = '#b71c1c';
                        else if (tat >= 4) color = '#9a7b00';
                        return '<span style="display:block;text-align:center;font-weight:700;color:' + color + ';" title="MOQ ÷ monthly average">' + tat + '</span>';
                    }
                },
                {
                    title: 'Avg NROI',
                    field: 'avg_nroi_pct',
                    minWidth: 68,
                    width: 74,
                    headerSort: true,
                    hozAlign: 'center',
                    sorter: 'number',
                    headerTooltip: 'Avg NROI% from pricing-master-cvr',
                    accessor: function(row) {
                        const v = parseFloat(row && row.avg_nroi_pct);
                        return Number.isFinite(v) ? v : null;
                    },
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = cell.getValue();
                        const empty = v === null || v === undefined || v === '' || !Number.isFinite(parseFloat(v));
                        const n = empty ? '' : Math.round(parseFloat(v));
                        let col = '#e83e8c';
                        if (!empty) {
                            if (n < 50) col = '#a00211';
                            else if (n < 100) col = '#B8860B';
                            else if (n <= 150) col = '#28a745';
                        }
                        cell.getElement().style.backgroundColor = lowNroiNpft(row) ? '#fecaca' : '';
                        return empty
                            ? '<span style="display:block;text-align:center;color:#6c757d;">—</span>'
                            : '<span style="display:block;text-align:center;font-weight:700;color:' + col + ';">' + n + '%</span>';
                    }
                },
                {
                    title: 'Avg NPFT',
                    field: 'avg_npft_pct',
                    minWidth: 68,
                    width: 74,
                    headerSort: true,
                    hozAlign: 'center',
                    sorter: 'number',
                    headerTooltip: 'Avg NPFT% from pricing-master-cvr',
                    accessor: function(row) {
                        const v = parseFloat(row && row.avg_npft_pct);
                        return Number.isFinite(v) ? v : null;
                    },
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = cell.getValue();
                        const empty = v === null || v === undefined || v === '' || !Number.isFinite(parseFloat(v));
                        const n = empty ? '' : Math.round(parseFloat(v));
                        let col = '#4e0dab';
                        if (!empty) {
                            if (n < 30) col = '#dc3545';
                            else if (n < 40) col = '#ff9c00';
                            else if (n <= 50) col = '#28a745';
                        }
                        cell.getElement().style.backgroundColor = lowNroiNpft(row) ? '#fecaca' : '';
                        return empty
                            ? '<span style="display:block;text-align:center;color:#6c757d;">—</span>'
                            : '<span style="display:block;text-align:center;font-weight:700;color:' + col + ';">' + n + '%</span>';
                    }
                },
                {
                    title: 'PKG/QC',
                    field: 'pkg_view',
                    hozAlign: 'center',
                    width: 70,
                    minWidth: 60,
                    headerSort: false,
                    headerTooltip: 'Packaging / design / CDR details + Issues, IR, Amz., LMP & Review',
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (isParentRow(d)) return '<span class="text-muted">—</span>';
                        if (!pkgQcMap) {
                            return '<button type="button" class="btn btn-sm btn-link p-0 pr-pkg-btn" title="Loading…"><i class="fas fa-search" style="font-size:16px;color:#9ca3af;"></i></button>';
                        }
                        const ctx = pkgQcContext(d);
                        const missing = pkgMissing(ctx) || qcMissing(ctx);
                        const tip = missing ? 'View packaging & QC details — data missing' : 'View packaging & QC details';
                        const color = missing ? '#dc3545' : '#2563eb';
                        return '<button type="button" class="btn btn-sm btn-link p-0 pr-pkg-btn" title="' + esc(tip) + '"><i class="fas fa-search" style="font-size:16px;color:' + color + ';"></i></button>';
                    },
                    cellClick: function(e, cell) {
                        if (!e.target.closest('.pr-pkg-btn')) return;
                        e.stopPropagation();
                        const d = cell.getRow().getData() || {};
                        if (isParentRow(d) || !pkgQcMap) return;
                        openPkgQcModal(d);
                    }
                },
                {
                    title: 'Edit',
                    field: 'row_edit',
                    frozen: true,
                    movable: false,
                    width: 48,
                    minWidth: 44,
                    maxWidth: 56,
                    widthGrow: 0,
                    headerSort: false,
                    hozAlign: 'center',
                    headerTooltip: 'Edit NRP and Multi for a child SKU.',
                    headerFilter: function() {
                        const spacer = document.createElement('span');
                        spacer.className = 'pr-edit-filter-spacer';
                        spacer.setAttribute('aria-hidden', 'true');
                        return spacer;
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (isParentRow(d)) {
                            return '<span style="display:block;text-align:center;color:#6c757d;">-</span>';
                        }
                        return '<button type="button" class="btn btn-link p-0 pr-nrp-edit" title="Edit NRP and Multi" aria-label="Edit"><i class="fas fa-pen" style="font-size:0.72rem;"></i></button>';
                    },
                    cellClick: function(e, cell) {
                        if (!e.target.closest('.pr-nrp-edit')) return;
                        e.stopPropagation();
                        openNrpEditModal([cell.getRow()]);
                    }
                }
            ]
        });

        table.on('dataLoaded', function() { rebuildRankBoard(rankRules); applyTableFilters(); refreshCount(table); });
        table.on('dataProcessed', function() {
            rebuildRankBoard(rankRules);
            table.getRows().forEach(function(row) { row.reformat(); });
            refreshCount(table);
        });
        table.on('dataFiltered', function() { refreshCount(table); });
        table.on('renderComplete', function() { refreshCount(table); });

        fetch(PKG_QC_URL, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function(res) { return res.json(); })
        .then(function(body) {
            pkgQcMap = (body && body.success && body.data) ? body.data : {};
            refreshPkgQcCells();
        }).catch(function() {
            pkgQcMap = {};
            refreshPkgQcCells();
        });

        document.getElementById('pr-edit-nrp').addEventListener('click', function() {
            const selected = table.getSelectedRows().filter(function(row) {
                return !isParentRow(row.getData());
            });
            openNrpEditModal(selected);
        });

        document.getElementById('pr-save-nrp').addEventListener('click', function() {
            const status = document.getElementById('prNrpEditStatus');
            const btn = document.getElementById('pr-save-nrp');
            const chosen = document.querySelector('input[name="pr-nrp-value"]:checked');
            const chosenMulti = document.querySelector('input[name="pr-multi-value"]:checked');
            if (!chosen) {
                status.textContent = 'Choose REQ, 2BDC, or LATER.';
                return;
            }
            if (!chosenMulti) {
                status.textContent = 'Choose Multi Y or N.';
                return;
            }
            const value = chosen.value;
            const multiValue = chosenMulti.value === 'Y' ? 'Y' : 'N';
            const targets = nrpEditRows.slice();
            if (!targets.length) {
                status.textContent = 'Select a child SKU first.';
                return;
            }
            btn.disabled = true;
            status.textContent = 'Saving…';
            targets.reduce(function(chain, row) {
                return chain.then(function() {
                    if (nrpValue(row.getData()) === value) return null;
                    return saveNrpValue(row, value).then(function() {
                        return row.update({ nr: value });
                    });
                });
            }, Promise.resolve()).then(function() {
                const multiChanged = targets.some(function(row) {
                    return multiForSku(row.getData().SKU) !== multiValue;
                });
                if (!multiChanged) return null;
                return saveMultiValue(targets, multiValue).then(function(payload) {
                    const flags = (payload && payload.flags) || {};
                    Object.keys(flags).forEach(function(sku) {
                        multiFlags[sku] = flags[sku] === 'Y' ? 'Y' : 'N';
                    });
                    return Promise.all(targets.map(function(row) {
                        return row.update({ multi: multiValue });
                    }));
                });
            }).then(function() {
                const parents = {};
                targets.forEach(function(row) {
                    parents[String(row.getData().Parent || '')] = true;
                    row.reformat();
                });
                Object.keys(parents).forEach(recomputeParentMoq);
                applyTableFilters();
                status.textContent = 'Saved.';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('prNrpEditModal')).hide();
            }).catch(function(err) {
                status.textContent = err.message || 'Could not save.';
            }).finally(function() {
                btn.disabled = false;
            });
        });

        document.getElementById('pr-rank-rules-badge').addEventListener('click', function() {
            draftRules = cloneRules(rankRules);
            draftHiddenColumns = cloneHiddenColumns(rankHiddenColumns);
            renderRuleModal();
            document.getElementById('pr-rule-status').textContent = '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('prRankRulesModal')).show();
        });

        document.getElementById('pr-rule-list').addEventListener('input', function() {
            readDraftFromModal();
            refreshRuleCountsOnly();
        });

        document.getElementById('pr-rule-list').addEventListener('click', function(e) {
            const addBtn = e.target.closest('.pr-rule-add');
            if (addBtn) {
                readDraftFromModal();
                draftRules.push(blankColumnRule(addBtn.getAttribute('data-column')));
                renderRuleModal();
                return;
            }
            const editBtn = e.target.closest('.pr-rule-edit');
            if (editBtn) {
                readDraftFromModal();
                const index = Number(editBtn.getAttribute('data-index'));
                if (draftRules[index]) draftRules[index].editing = true;
                renderRuleModal();
                return;
            }
            const columnDelete = e.target.closest('.pr-rule-column-delete');
            if (columnDelete) {
                readDraftFromModal();
                const column = columnDelete.getAttribute('data-column');
                if (draftHiddenColumns.indexOf(column) === -1) draftHiddenColumns.push(column);
                renderRuleModal();
                return;
            }
            const columnRestore = e.target.closest('.pr-rule-column-restore');
            if (columnRestore) {
                readDraftFromModal();
                const column = columnRestore.getAttribute('data-column');
                draftHiddenColumns = draftHiddenColumns.filter(function(key) { return key !== column; });
                renderRuleModal();
                return;
            }
            const deleteBtn = e.target.closest('.pr-rule-delete');
            if (!deleteBtn) return;
            readDraftFromModal();
            draftRules.splice(Number(deleteBtn.getAttribute('data-index')), 1);
            renderRuleModal();
        });

        document.getElementById('pr-save-rules').addEventListener('click', function() {
            readDraftFromModal();
            const status = document.getElementById('pr-rule-status');
            const btn = document.getElementById('pr-save-rules');
            btn.disabled = true;
            status.textContent = 'Saving…';
            fetch(RANK_RULES_SAVE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ rules: visibleDraftRules(), hiddenColumns: draftHiddenColumns })
            }).then(function(res) { return res.json().then(function(body) { return { ok: res.ok, body: body }; }); })
            .then(function(result) {
                if (!result.ok || !result.body.success) {
                    throw new Error((result.body && result.body.message) || 'Could not save rank rules.');
                }
                rankRules = cloneRules(result.body.rules || []);
                rankHiddenColumns = cloneHiddenColumns(result.body.hiddenColumns || []);
                draftRules = cloneRules(rankRules);
                draftHiddenColumns = cloneHiddenColumns(rankHiddenColumns);
                rebuildRankBoard(rankRules);
                renderRuleModal();
                table.redraw(true);
                refreshCount(table);
                status.textContent = 'Saved.';
            }).catch(function(err) {
                status.textContent = err.message || 'Could not save rank rules.';
            }).finally(function() {
                btn.disabled = false;
            });
        });

        document.getElementById('pr-row-filter').addEventListener('change', function() {
            applyTableFilters();
        });

        document.getElementById('pr-search').addEventListener('input', function() {
            applyTableFilters();
        });

        document.querySelectorAll('.pr-nrp-ms').forEach(function(box) {
            box.addEventListener('change', function() {
                applyTableFilters();
            });
        });

        document.getElementById('product-ranking-table').addEventListener('click', function(e) {
            const btn = e.target.closest('.pr-copy');
            if (!btn || !navigator.clipboard) return;
            e.preventDefault();
            e.stopPropagation();
            navigator.clipboard.writeText(btn.getAttribute('data-copy') || '');
        });

        const tcmConfig = {
            channel: 'product_ranking',
            menuId: 'pr-column-dropdown-menu',
            toggleId: 'pr-column-visibility',
            groups: [
                { key: 'identity', label: 'Identity' },
                { key: 'stock', label: 'Stock' },
                { key: 'forecast', label: 'Forecast' },
                { key: 'action', label: 'Action' }
            ],
            fallbackGroup: 'forecast',
            showAll: true,
            redrawOnChange: true
        };
        const tcmHooks = {
            classify: function(field) {
                if (['Image', 'Parent', 'SKU', 'rank', 'points', 'multi'].indexOf(field) !== -1) return 'identity';
                if (['alert', 'INV', 'L30', 'ov_dil', 'return_rate', 'days_cover', 'monthly_sale', 'msl', 'MOQ'].indexOf(field) !== -1) return 'stock';
                if (field === 'row_edit') return 'action';
                return 'forecast';
            },
            skip: function(field, title) {
                return !field || !title;
            }
        };
        @include('partials.tabulator-column-manager')
        applyColumnVisibilityFromServer();
    </script>
@endsection
