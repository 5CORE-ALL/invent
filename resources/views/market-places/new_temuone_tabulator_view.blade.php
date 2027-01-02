@extends('layouts.vertical', ['title' => 'Temu 1 Analytics', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        /* Vertical column headers — scoped to this grid only so LMP / other modals stay horizontal */
        #new-temuone-table.tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
        }

        #new-temuone-table.tabulator .tabulator-header .tabulator-col {
            height: 80px !important;
        }

        /* Recom B Prc / Rec Recom: yellow header and cells */
        #new-temuone-table.tabulator .tabulator-header .tabulator-col.nto-rec-yellow,
        #new-temuone-table.tabulator .tabulator-row .tabulator-cell.nto-rec-yellow {
            background-color: #fff3a3 !important;
        }

        #new-temuone-table.tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }
        #new-temuone-table.tabulator .tabulator-cell[tabulator-field="(Child) sku"] {
            white-space: normal !important;
            overflow: visible !important;
            text-overflow: clip !important;
            text-align: left;
            line-height: 1.25;
        }

        .tabulator-paginator label {
            margin-right: 5px;
        }

        #summary-stats { gap: .35rem !important; margin-bottom: .35rem; }
        #summary-stats .form-select,
        #summary-stats .form-control { height: 31px; font-size: 12px; }
        /* Compact selects (less right padding for the arrow) so the toolbar fits in two rows. */
        #summary-stats .form-select {
            flex: 0 0 auto; width: auto !important;
            padding-left: .45rem; padding-right: 1.5rem;
            background-position: right .4rem center;
        }
        #summary-stats .btn {
            flex: 0 0 auto; height: 31px; padding: .2rem .4rem; white-space: nowrap;
            display: inline-flex; align-items: center; gap: .25rem;
        }
        #summary-stats .dropdown,
        #summary-stats #sprice-rule-switch { flex: 0 0 auto; }
        #summary-stats #parent-search,
        #summary-stats #sku-search { flex: 1 1 100px; min-width: 90px; max-width: 200px; width: auto; }
        #summary-stats #newtemuone-badge-row { display: contents !important; }
        #summary-stats .badge {
            flex: 0 0 auto; font-size: 12px !important; font-weight: 700;
            padding: .25rem .4rem !important; white-space: nowrap;
        }

        .lmp-eye-btn {
            line-height: 1;
            vertical-align: middle;
        }
        #lmpModal #lmpListTable,
        #lmpModal #lmpListTable th,
        #lmpModal #lmpListTable td,
        #lmpModal #lmpListTable .badge,
        #lmpModal #lmpListTable .form-control,
        #lmpModal h6 {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            height: auto !important;
            min-height: 0 !important;
        }
        #lmpModal #lmpListTable {
            width: 100%;
            table-layout: auto;
        }
        #lmpModal #lmpListTable th,
        #lmpModal #lmpListTable td {
            display: table-cell !important;
            vertical-align: middle;
            white-space: nowrap;
        }
        #lmpModal #lmpListTable thead th {
            font-size: 13px;
            font-weight: 600;
        }
        #lmpModal #lmpListTable .lmp-price,
        #lmpModal #lmpListTable .lmp-delivery {
            width: 5.5rem;
            max-width: 100%;
            display: inline-block;
        }
        #lmpModal #lmpListTable .lmp-link {
            flex: 1 1 auto;
            min-width: 8rem;
            max-width: none;
        }
        #lmpModal #lmpListTable .lmp-cell-flex {
            display: flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        #lmpModal input[type=number] {
            -moz-appearance: textfield;
        }
        #lmpModal input[type=number]::-webkit-inner-spin-button,
        #lmpModal input[type=number]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        #lmpModal tr.lmp-lowest-row,
        #lmpModal tr.lmp-lowest-row > td {
            background-color: #d1ecf1 !important;
        }
        #lmpModal tr.lmp-ignored-row,
        #lmpModal tr.lmp-ignored-row > td {
            opacity: 0.7;
            background: #f1f3f5 !important;
        }
        #lmpModal tr.lmp-ignored-row td {
            text-decoration: line-through;
            text-decoration-color: #adb5bd;
        }
        #lmpModal tr.lmp-ignored-row td:last-child,
        #lmpModal tr.lmp-ignored-row .lmp-ignore-cb {
            text-decoration: none;
        }
        #lmpModal .lmp-ignore-cb {
            cursor: pointer;
            width: 1.1em;
            height: 1.1em;
        }

        .toast-container {
            position: fixed;
            top: 16px;
            right: 16px;
            z-index: 1080;
        }

        #newtemuone-cvr-vs-cpn-btn {
            background: #20c997;
            border-color: #20c997;
            color: #fff;
        }
        #newtemuone-cvr-vs-cpn-btn:hover,
        #newtemuone-cvr-vs-cpn-btn:focus {
            background: #1aa179;
            border-color: #1aa179;
            color: #fff;
        }
        #newtemuone-cvr-cpn-table .newtemuone-cvr-cpn-input {
            max-width: 90px;
            margin-left: auto;
            text-align: right;
            font-weight: 600;
            background: #198754;
            border-color: #198754;
            color: #fff;
        }
        #column-dropdown-menu.show {
            min-width: min(92vw, 900px);
            max-width: min(96vw, 960px);
            max-height: 70vh;
            overflow-y: auto;
            padding: 0.4rem 0.5rem 0.55rem;
        }
        #column-dropdown-menu > li.col-vis-full { list-style: none; }
        #column-dropdown-menu .col-vis-groups {
            display: grid;
            grid-template-columns: repeat(5, minmax(130px, 1fr));
            gap: 8px;
            list-style: none;
            margin: 0;
            padding: 0;
        }
        #column-dropdown-menu .col-vis-group {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 6px;
            min-height: 120px;
            display: flex;
            flex-direction: column;
        }
        #column-dropdown-menu .col-vis-group-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #495057;
            margin: 0 0 6px;
            padding: 2px 4px;
            border-bottom: 1px solid #dee2e6;
            user-select: none;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-title input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            cursor: pointer;
        }
        #column-dropdown-menu .col-vis-group-list {
            flex: 1;
            min-height: 60px;
            max-height: 280px;
            overflow-y: auto;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        #column-dropdown-menu .col-vis-item { list-style: none; margin: 0; padding: 0; border-radius: 4px; }
        #column-dropdown-menu .col-vis-item > label {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 3px 5px;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin: 0;
            font-size: 0.8rem;
            user-select: none;
        }
        #column-dropdown-menu .col-vis-item > label input[type="checkbox"] {
            margin: 0;
            flex-shrink: 0;
            width: 14px;
            height: 14px;
        }
        #column-dropdown-menu .col-vis-item > label:hover { background: #e9ecef; }
        .nto-parent-toggle {
            display: inline-flex; align-items: center; gap: 3px; padding: 1px 6px; margin-right: 4px;
            border: 1px solid #93c5fd; border-radius: 10px; background: #eff6ff; color: #1d4ed8;
            font-size: 11px; font-weight: 700; line-height: 1.4; cursor: pointer;
        }
        .nto-parent-toggle:hover { background: #dbeafe; }
        .nto-parent-toggle svg { transition: transform .15s; }
        .nto-parent-toggle.is-open svg { transform: rotate(90deg); }
        .nto-parent-row,
        .nto-parent-row .tabulator-cell,
        .nto-parent-row.tabulator-row-even,
        .nto-parent-row.tabulator-row-odd,
        .nto-parent-row.tabulator-selectable:hover,
        .nto-parent-row.tabulator-selectable:hover .tabulator-cell {
            background-color: #fffbe0 !important;
        }
        @include('partials.temuone-big-sale', ['bsPart' => 'css'])
        @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'css', 'channelPromoChannel' => 'newtemuone'])
        @include('partials.ebay-sprc-dil', [
            'ebaySprcDilPart' => 'css',
            'ebaySprcDilChannel' => 'temu',
            'ebaySprcDilClampToNearest' => true,
        ])
        .nto-server-push-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex: 0 0 auto;
            white-space: nowrap;
            padding: 4px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            background: #f1f5f9;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            line-height: 1.2;
            margin: 0;
        }
        .nto-reload-push-switch {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 0 0 auto;
            white-space: nowrap;
            padding: 4px 10px 4px 12px;
            border: 1px solid #86efac;
            border-radius: 999px;
            background: #f0fdf4;
            font-size: 12px;
            font-weight: 700;
            color: #15803d;
            line-height: 1.2;
            cursor: pointer;
            user-select: none;
            margin: 0;
        }
        .nto-reload-push-switch.is-off {
            border-color: #cbd5e1;
            background: #f8fafc;
            color: #64748b;
        }
        .nto-reload-push-switch .nto-reload-push-text {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .nto-reload-push-switch .nto-reload-push-state {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #16a34a;
        }
        .nto-reload-push-switch.is-off .nto-reload-push-state {
            color: #94a3b8;
        }
        .nto-reload-push-switch > input[type="checkbox"] {
            appearance: none;
            -webkit-appearance: none;
            position: relative !important;
            float: none !important;
            left: auto !important;
            margin: 0 !important;
            flex: 0 0 36px;
            width: 36px;
            height: 20px;
            border: 0;
            border-radius: 999px;
            background: #86efac;
            box-shadow: inset 0 0 0 1px #4ade80;
            cursor: pointer;
        }
        .nto-reload-push-switch.is-off > input[type="checkbox"] {
            background: #cbd5e1;
            box-shadow: inset 0 0 0 1px #94a3b8;
        }
        .nto-reload-push-switch > input[type="checkbox"]::after {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .25);
            transition: left .15s ease;
        }
        .nto-reload-push-switch > input[type="checkbox"]:checked::after {
            left: 18px;
        }
        .nto-reload-push-cluster {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 1 1 auto;
            min-width: 0;
            max-width: 100%;
        }
        .nto-reload-push-progress {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 1 1 180px;
            min-width: 160px;
            max-width: 320px;
            padding: 4px 10px;
            border: 1px solid #bfdbfe;
            border-radius: 999px;
            background: #eff6ff;
            font-size: 11px;
            font-weight: 700;
            color: #1d4ed8;
            line-height: 1.2;
        }
        .nto-reload-push-progress.is-busy { border-color: #93c5fd; }
        .nto-reload-push-progress.is-done {
            border-color: #86efac;
            background: #f0fdf4;
            color: #15803d;
        }
        .nto-reload-push-progress.is-fail {
            border-color: #fcd34d;
            background: #fffbeb;
            color: #b45309;
        }
        .nto-reload-push-progress-track {
            flex: 1 1 72px;
            height: 8px;
            min-width: 64px;
            border-radius: 999px;
            background: #bfdbfe;
            overflow: hidden;
        }
        .nto-reload-push-progress-track > span {
            display: block;
            height: 100%;
            width: 0;
            background: #93c5fd;
            border-radius: 999px;
            transition: width .25s ease;
        }
        .nto-reload-push-progress.is-done .nto-reload-push-progress-track > span { background: #22c55e; }
        .nto-reload-push-progress.is-fail .nto-reload-push-progress-track > span {
            background: linear-gradient(90deg, #22c55e 70%, #f59e0b 100%);
        }
        .nto-reload-push-progress-pct {
            flex: 0 0 auto;
            min-width: 2.4em;
            text-align: right;
        }
        .nto-reload-push-progress-msg {
            flex: 0 1 auto;
            min-width: 0;
            max-width: 9.5rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-weight: 600;
            color: #64748b;
        }
        .nto-reload-push-progress.is-done .nto-reload-push-progress-msg { color: #15803d; }
        .nto-reload-push-progress-cancel {
            display: none;
            flex: 0 0 auto;
            padding: 0 6px;
            border: 1px solid #fca5a5;
            border-radius: 999px;
            background: #fff;
            color: #dc2626;
            font-size: 10px;
            font-weight: 800;
            line-height: 16px;
            cursor: pointer;
        }
        .nto-reload-push-progress.is-busy .nto-reload-push-progress-cancel { display: inline-block; }
        .nto-push-single-btn {
            border: none;
            background: none;
            color: #0d6efd;
            cursor: pointer;
            padding: 0 2px;
            line-height: 1;
            font-size: 11px;
        }
        .nto-push-single-btn:hover,
        .nto-push-single-btn:focus {
            color: #0a58ca;
        }
        .nto-push-single-btn:disabled,
        .nto-push-single-btn.is-busy {
            color: #6c757d;
            cursor: wait;
        }
        .nto-push-ok {
            color: #28a745;
            font-size: 13px;
            line-height: 1;
        }
        .nto-push-fail {
            color: #dc3545;
            font-size: 12px;
            line-height: 1;
        }
        #new-temuone-table.tabulator .tabulator-header .tabulator-col[tabulator-field="_select"] .tabulator-col-title,
        #new-temuone-table.tabulator .tabulator-header .tabulator-col[tabulator-field="_push"] .tabulator-col-title {
            writing-mode: horizontal-tb;
            text-orientation: mixed;
            transform: none;
            height: auto;
        }
    </style>
    @push('page-title-after')
        <div class="nto-reload-push-cluster" id="nto-reload-push-cluster">
            <label class="nto-reload-push-switch{{ !empty($newtemuonePageReloadPushEnabled) ? '' : ' is-off' }}"
                id="nto-reload-push-wrap"
                title="When ON, this page queues S Base Prc for blue-triangle SKUs (S Base Prc ≠ Promo Base Prc) on load and when you flip the switch. When OFF, this page does not auto-queue (manual Push and the background job still work). Progress shows in the bar.">
                <span class="nto-reload-push-text">
                    Auto push
                    <span class="nto-reload-push-state" id="nto-reload-push-label">{{ !empty($newtemuonePageReloadPushEnabled) ? 'On' : 'Off' }}</span>
                </span>
                <input type="checkbox" role="switch" id="nto-reload-push-switch"
                    {{ !empty($newtemuonePageReloadPushEnabled) ? 'checked' : '' }}>
            </label>
            <div id="nto-reload-push-progress" class="nto-reload-push-progress"
                aria-live="polite" title="Blue-triangle S Base Prc push progress">
                <div class="nto-reload-push-progress-track">
                    <span id="nto-reload-push-progress-bar"></span>
                </div>
                <span class="nto-reload-push-progress-pct" id="nto-reload-push-progress-pct">0%</span>
                <span class="nto-reload-push-progress-msg" id="nto-reload-push-progress-msg">Ready</span>
                <button type="button" class="nto-reload-push-progress-cancel" id="nto-reload-push-progress-cancel">Cancel</button>
            </div>
        </div>
    @endpush
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/tabulator-sort-defaults.js') }}?v={{ file_exists(public_path('js/tabulator-sort-defaults.js')) ? filemtime(public_path('js/tabulator-sort-defaults.js')) : '1' }}"></script>
    <script src="{{ asset('js/temu-view-data-upload.js') }}?v={{ @filemtime(public_path('js/temu-view-data-upload.js')) ?: 1 }}"></script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Temu 1 Analytics',
        'sub_title' => 'Temu 1 Analytics',
    ])
    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div id="summary-stats" class="d-flex align-items-center flex-wrap gap-1">
                    <select id="view-type-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="SKU = child SKU rows only, Parent = parent summary rows only, ALL = Parent + SKU rows">
                        <option value="sku" selected>SKU</option>
                        <option value="parent">Parent</option>
                        <option value="all">ALL</option>
                    </select>
                    <select id="inventory-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;">
                        <option value="all">All INV</option>
                        <option value="zero">INV = 0</option>
                        <option value="more" selected>INV &gt; 0</option>
                    </select>

                    <select id="sold-filter" class="form-select form-select-sm" style="width: auto; display: inline-block;" title="Filter by sold (L30) quantity">
                        <option value="all">Sold</option>
                        <option value="sold">Sold &gt; 0</option>
                        <option value="zero">0 Sold</option>
                    </select>

                    <select id="dil-filter" class="form-select form-select-sm"
                        style="width: 90px; display: inline-block;">
                        <option value="all">DIL%</option>
                        <option value="red">Red (&lt;25%)</option>
                        <option value="green">Green (25-50%)</option>
                        <option value="pink">Pink (50%+)</option>
                    </select>
                    <select id="cvr-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by CVR% = (Temu L30 / Views) × 100.">
                        <option value="all">CVR%</option>
                        <option value="0-0">0%</option>
                        <option value="0-3">0-3%</option>
                        <option value="3-7">3-7%</option>
                        <option value="7-13">7-13%</option>
                        <option value="13plus">13%+</option>
                    </select>
                    <select id="gpft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by GPFT% = Gpft ÷ T Price.">
                        <option value="all">GPFT%</option>
                        <option value="negative">Negative</option>
                        <option value="0-10">0-10%</option>
                        <option value="10-20">10-20%</option>
                        <option value="20-30">20-30%</option>
                        <option value="30-40">30-40%</option>
                        <option value="40plus">Above 40%</option>
                    </select>
                    <select id="groi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by GROI% = Gpft ÷ LP.">
                        <option value="all">GROI%</option>
                        <option value="lt40">&lt; 40%</option>
                        <option value="40-75">40–75%</option>
                        <option value="75-125">75–125%</option>
                        <option value="gt125">125%+</option>
                    </select>
                    <select id="nroi-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by NROI% = NPFT$ ÷ LP (same bands as the NROI% colours).">
                        <option value="all">NROI%</option>
                        <option value="lt-40">&lt; 40%</option>
                        <option value="40-70">40–70%</option>
                        <option value="70-125">70–125%</option>
                        <option value="gte-125">≥ 125%</option>
                    </select>
                    <select id="npft-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Filter by NPFT% = NPFT$ ÷ Price (same bands as the NPFT% colours).">
                        <option value="all">NPFT%</option>
                        <option value="lte-10">≤ 10%</option>
                        <option value="10-20">10–20%</option>
                        <option value="20-33">20–33%</option>
                        <option value="gte-33">≥ 33%</option>
                    </select>
                    <select id="tl30-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Temu L30 arrow: Up = Temu L30 &gt; TL60 Sold, Down = Temu L30 &lt; TL60 Sold, Equal = same">
                        <option value="all" selected>Temu L30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="ptl30-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="PTL30 arrow: Up = PTL30 &gt; Temu L30, Down = PTL30 &lt; Temu L30, Equal = same">
                        <option value="all" selected>PTL30 &#8593;&#8595;</option>
                        <option value="up">&#8593; Up</option>
                        <option value="down">&#8595; Down</option>
                        <option value="equal">&ndash; Equal</option>
                    </select>
                    <select id="cvr-trend-filter" class="form-select form-select-sm"
                        style="width: auto; display: inline-block;"
                        title="Compare CVR 30 (Temu L30 / Views) with CVR 60. ±0.1pp is treated as equal.">
                        <option value="all">CVR trend</option>
                        <option value="l60_gt_l30">CVR60 &gt; CVR30</option>
                        <option value="l30_gt_l60">CVR30 &gt; CVR60</option>
                        <option value="equal">CVR60 = CVR30</option>
                    </select>
                    {{-- Prc Mode dropdown (same UI as /amazon-tabulator-view). Works on the rows ticked in the left checkbox column. --}}
                    <div class="btn-group">
                        <button type="button" id="nto-prc-btn" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Prc Mode" aria-label="Prc Mode">
                            <i class="fas fa-percent"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" id="nto-prc-dropdown">
                            <li><a class="dropdown-item" href="#" data-mode="decrease"><i class="fas fa-minus-circle text-warning"></i> Decrease</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="increase"><i class="fas fa-plus-circle text-success"></i> Increase</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="same"><i class="fas fa-equals text-info"></i> Same Price</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_snroi" title="Set S PRC so SNROI% equals the % you enter"><i class="fas fa-bullseye text-primary"></i> Target SNROI%</a></li>
                            <li><a class="dropdown-item" href="#" data-mode="target_sgroi" title="Set S PRC so SGROI% equals the % you enter"><i class="fas fa-bullseye text-danger"></i> Target SGROI%</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" data-mode="cancel"><i class="fas fa-times"></i> Cancel</a></li>
                        </ul>
                    </div>
                    <span id="nto-prc-bar" class="d-none align-items-center gap-1">
                        <span id="nto-prc-label" class="small fw-bold text-muted">By how much:</span>
                        <span id="nto-prc-type-wrap">
                            <select id="nto-prc-type" class="form-select form-select-sm" style="width: 110px;">
                                <option value="percentage">Percent (%)</option>
                                <option value="value">Value ($)</option>
                            </select>
                        </span>
                        <input type="number" id="nto-prc-input" class="form-control form-control-sm" step="0.01" style="width: 120px;" placeholder="e.g. 10 or 2.50">
                        <button type="button" id="nto-prc-apply" class="btn btn-sm btn-primary"><i class="fas fa-check"></i> Apply</button>
                        <span id="nto-prc-count" class="small text-muted"></span>
                    </span>
                    <button type="button" id="nto-sugg-rec-bprc-btn" class="btn btn-sm btn-info"
                        title="Sugg Rec B Prc: set S PRC to Rec Recom for the ticked SKUs (Recom B Prc on the same scale as Price). Nothing is pushed to Temu. Undo with Clear S PRC."
                        aria-label="Sugg Rec B Prc">
                        <i class="fas fa-copy"></i> Sugg Rec B Prc
                    </button>
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'temu1', 'amzRuleMode' => 'dec'])
                    @include('partials.channel-price-rule', ['chPart' => 'buttons', 'chKey' => 'temu1', 'amzRuleMode' => 'inc'])
                    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'buttons', 'channelPromoChannel' => 'newtemuone'])
                    @include('partials.ebay-sprc-dil', [
                        'ebaySprcDilPart' => 'buttons',
                        'ebaySprcDilChannel' => 'temu',
                        'ebaySprcDilClampToNearest' => true,
                        'ebaySprcDilIndependentSwitches' => false,
                    ])
                    @include('partials.temuone-lightning-prmt', ['tlPart' => 'button'])
                    @include('partials.temuone-big-sale', ['bsPart' => 'button'])
                    <button type="button" class="btn btn-sm btn-warning" id="newtemuone-recom-btn"
                        title="Recom rules: push Temu's recommended base (Recom B Prc) as the base price for the SKUs that meet the rules">
                        <i class="fas fa-bolt"></i> Recom
                    </button>                    <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-secondary dropdown-toggle" type="button"
                            id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-expanded="false" title="Show / hide columns">
                            <i class="fa fa-eye"></i>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="columnVisibilityDropdown" id="column-dropdown-menu"></ul>
                    </div>
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn btn-sm btn-success" id="export-btn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="Download sheet">
                            <i class="fa fa-download"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="export-btn">
                            <li>
                                <a class="dropdown-item" href="#" id="export-l30-btn">
                                    <i class="fa fa-download me-1"></i> Export L30
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="dropdown d-inline-block">
                        <button type="button" class="btn btn-sm btn-success" id="upload-actions-btn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="Upload">
                            <i class="fa fa-upload"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="upload-actions-btn">
                            <li>
                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#uploadViewDataModal">
                                    <i class="fa fa-eye me-1 text-success"></i> Up View Data
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#uploadLmpModal">
                                    <i class="fa fa-link me-1 text-warning"></i> Up LMP
                                </a>
                            </li>
                        </ul>
                    </div>
                <div id="newtemuone-badge-row" class="d-flex flex-wrap gap-1" role="group" aria-label="Summary metrics">
                    <div id="analytics-cards">
                        <x-analytics-card title="Profit & Ads">
                            <span class="badge bg-info fs-6 p-2" id="avg-gpft-badge"
                                style="color: black; font-weight: bold;"
                                title="GPFT% = Σ Gpft ÷ Σ T Price × 100 (margin from marketplace_percentages &quot;Temu&quot;)">GPFT: 0%</span>
                            <span class="badge bg-secondary fs-6 p-2" id="avg-groi-badge"
                                style="color: white; font-weight: bold;"
                                title="GROI% = Σ Gpft ÷ Σ LP × 100 (margin from marketplace_percentages &quot;Temu&quot;)">GROI: 0%</span>
                            @php
                                $adsPct = (float) ($temuAds['percent'] ?? 0);
                                // Same Ads% bands as the /channel-master Ads % column.
                                $adsColor = $adsPct < 5 ? '#e83e8c' : ($adsPct <= 10 ? '#28a745' : '#a00211');
                            @endphp
                            <span class="badge fs-6 p-2" id="ads-percent-badge"
                                style="background-color: {{ $adsColor }}; color: white; font-weight: bold;"
                                title="Ads% = L30 Ad Spend ${{ number_format((float) ($temuAds['spend'] ?? 0), 2) }} ÷ L30 Sales ${{ number_format((float) ($temuAds['sales'] ?? 0), 2) }} × 100. Same source as the /channel-master Temu row: spend from temu_ads_api_reports, sales from temu_orders ({{ $temuAds['window'] ?? 'L30' }}).">Ads: {{ number_format($adsPct, 1) }}%<a
                                    href="/temu/ads" target="_blank" rel="noopener noreferrer"
                                    style="color: white; margin-left: 4px;" title="Open Temu ads page"
                                    onclick="event.stopPropagation();"><i class="fas fa-arrow-up-right-from-square"></i></a></span>
                        </x-analytics-card>
                        <x-analytics-card title="Listing">
                            <span class="badge fs-6 p-2" id="total-l30-badge"
                                style="background-color: #6f42c1; color: white; font-weight: bold;"
                                title="Σ Temu L30 qty of the rows shown">L30: 0</span>
                            <span class="badge bg-info fs-6 p-2" id="total-views-badge"
                                style="color: black; font-weight: bold;"
                                title="Σ Views once per Parent. Variations of the same parent share one listing.">Views: 0</span>
                            @include('partials.analytics-dil-badge', ['dilChannel' => 'temu'])
                            <span class="badge bg-danger fs-6 p-2" id="avg-cvr-badge"
                                style="color: white; font-weight: bold;"
                                title="CVR = (Σ Temu L30 ÷ Σ Views) × 100. Views are unique per Parent; L30 is still every child SKU.">CVR: 0%</span>
                        </x-analytics-card>
                        <x-analytics-card title="Rows & Sold">
                            <span class="badge bg-dark fs-6 p-2" id="rows-count-badge"
                                style="color: white; font-weight: bold;"
                                title="Number of rows currently shown after filters">Rows: 0</span>
                            <span class="badge bg-danger fs-6 p-2" id="zero-sold-count-badge"
                                style="color: white; font-weight: bold; cursor: pointer;"
                                title="Temu L30 = 0 with INV &gt; 0. Click to filter.">0 Sold: 0</span>
                            <span class="badge fs-6 p-2" id="more-sold-count-badge"
                                style="background-color: #b6e0fe; color: #0f172a; font-weight: 700; cursor: pointer;"
                                title="Temu L30 &gt; 0 with INV &gt; 0. Click to filter.">&gt; 0 Sold: 0</span>
                        </x-analytics-card>
                        <x-analytics-card title="Price & LMP Alerts">
                            <span class="badge fs-6 p-2" id="newtemuone-missing-lmp-badge"
                                style="background-color:#28a745;color:#fff;font-weight:700;cursor:pointer;"
                                title="M LMP: SKUs with INV &gt; 0 and no LMP. Green = none missing. Click to filter.">M LMP: 0</span>
                            <span class="badge fs-6 p-2" id="newtemuone-lmp-alert-badge"
                                style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                title="LMP Alert Prc with INV &gt; 0. Click to filter."><i class="fas fa-exclamation-triangle"></i> 0</span>
                            <span class="badge fs-6 p-2" id="newtemuone-price-alert-badge"
                                style="background-color:#dc3545;color:#fff;font-weight:700;cursor:pointer;"
                                title="Price alerts: SKUs whose Temu Price is higher than the LMP or than their Amz / eBay 1-3 / TikTok 1-2 price. Click to filter."><i class="fas fa-exclamation-triangle"></i> Price Alerts: 0</span>
                            @include('partials.price-lt80-lmp-badge', [
                                'pltBadgeId' => 'newtemuone-price-lt80-lmp-badge',
                                'pltChannelKey' => '',
                                'pltPriceField' => 'temu_price',
                            ])
                            <span class="badge fs-6 p-2" id="newtemuone-blue-triangle-badge"
                                style="background-color:#0d6efd;color:#fff;font-weight:700;cursor:pointer;"
                                title="Blue triangle: S Base Prc ≠ Promo Base Prc. Click to filter."><i class="fas fa-exclamation-triangle"></i> 0</span>
                            @include('partials.channel-clearance-badge', ['chClrPart' => 'badge', 'chClrBadgeId' => 'newtemuone-clearance-badge'])
                            <x-analytics-push-price price="S Base Prc" />
                        </x-analytics-card>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="newtemuone-price-alert-open-btn"
                        style="display:none;" title="Open the Price Alerts modal (edit S PRC / match to eBay S PRC)">
                        <i class="fas fa-edit"></i> S PRC
                    </button>
                    <button type="button" class="btn btn-sm btn-danger" id="newtemuone-match-price-btn"
                        title="Match Temu S PRC to the Amz / eBay 1-3 / TikTok 1-2 price, one channel at a time">
                        <i class="fas fa-equals"></i> Match Price
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="newtemuone-clear-sprice-btn"
                        title="Clear the saved S PRC of the selected SKUs (every SKU when none is selected), including hand-set / matched ones. The Dil / Std rules fill it again.">
                        <i class="fas fa-eraser"></i> Clear S PRC
                    </button>
                    @include('partials.price-gt-lmp-badge-script')
                </div>
                    <input type="text" id="parent-search" class="form-control form-control-sm" placeholder="Parent" aria-label="Search parent">
                    <input type="text" id="sku-search" class="form-control form-control-sm" placeholder="SKU" aria-label="Search SKU">
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="new-temuone-table-wrapper" style="height: calc(100vh - 150px); display: flex; flex-direction: column;">
                    <div id="new-temuone-table" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'temu1', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'modals', 'chKey' => 'temu1', 'amzRuleMode' => 'inc'])

    <div class="modal fade" id="newTemuoneEditLinksModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Links</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <small class="text-muted">SKU: <span id="newTemuoneEditLinksSku" class="fw-bold"></span></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Seller Link (S)</label>
                        <input type="url" class="form-control" id="newTemuoneSellerLinkInput" placeholder="https://...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Buyer Link (B)</label>
                        <input type="url" class="form-control" id="newTemuoneBuyerLinkInput" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="newTemuoneSaveLinksBtn">Save</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="lmpModal" tabindex="-1" aria-labelledby="lmpModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="lmpModalLabel"><i class="fas fa-link me-2"></i>LMP for <span id="lmpModalSku"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-3 mb-3 bg-light">
                        <h6 class="mb-3"><i class="fas fa-plus text-success me-1"></i> Add New LMP</h6>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label small mb-0">Price <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="lmpNewPrice" placeholder="e.g. 29.99">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-0">Delivery</label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="lmpNewDelivery" placeholder="0.00">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small mb-0">Product Link</label>
                                <input type="text" class="form-control form-control-sm" id="lmpNewLink" placeholder="https://...">
                            </div>
                            <div class="col-md-3 d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-primary" id="lmpAddRowBtn"><i class="fas fa-plus me-1"></i> Add LMP</button>
                            </div>
                        </div>
                    </div>
                    <h6 class="mb-2">LMP List</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="lmpListTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Price</th>
                                    <th style="width: 90px;">Delivery</th>
                                    <th style="width: 90px;">Price+D</th>
                                    <th>Link</th>
                                    <th class="text-center" style="width: 70px;">Ignore</th>
                                    <th style="width: 80px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="lmpEntriesContainer"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'modals', 'channelPromoChannel' => 'newtemuone'])
    @include('partials.temuone-lightning-prmt', ['tlPart' => 'modal'])
    @include('partials.temuone-big-sale', ['bsPart' => 'modal', 'bigSaleToday' => $bigSaleToday ?? null])
    @include('partials.ebay-sprc-dil', [
        'ebaySprcDilPart' => 'modals',
        'ebaySprcDilChannel' => 'temu',
        'ebaySprcDilClampToNearest' => true,
        'ebaySprcDilIndependentSwitches' => false,
    ])

    <div class="modal fade" id="uploadLmpModal" tabindex="-1" aria-labelledby="uploadLmpModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title" id="uploadLmpModalLabel">
                        <i class="fa fa-link me-2"></i>Upload Temu LMP
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadLmpForm" method="POST" action="{{ route('temu.lmp.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label for="lmp_file" class="form-label fw-bold">File (Excel or CSV/TSV)</label>
                            <input type="file" class="form-control" id="lmp_file" name="lmp_file"
                                   accept=".xlsx,.xls,.csv,.txt" required>
                            <div class="form-text">
                                Writes to shared <code>temu_lmp</code>.
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="uploadLmpForm" class="btn btn-warning">
                        <i class="fa fa-upload me-1"></i>Upload LMP
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="uploadViewDataModal" tabindex="-1" aria-labelledby="uploadViewDataModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="uploadViewDataModalLabel">
                        <i class="fa fa-eye me-2"></i>Upload Temu View Data
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    <form id="uploadViewDataForm" action="{{ route('temu.viewdata.upload') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @if(isset($errors) && $errors->any())
                            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
                        @endif
                        <div class="mb-3">
                            <label for="viewDataFile" class="form-label fw-bold">
                                <i class="fa fa-file-excel text-success me-1"></i>Choose View File(s)
                            </label>
                            <input type="file" class="form-control" id="viewDataFile" name="files[]" accept=".xlsx,.xls,.csv,.tsv,.txt" multiple>
                            <div class="form-text">
                                Select multiple Seller Center daily exports. Writes to <code>temu_view_data</code>.
                            </div>
                            <div id="viewDataFileList" class="small mt-2"></div>
                            <div id="viewDataUploadStatus" class="alert py-2 px-3 mb-0 mt-2" style="display:none;"></div>
                        </div>
                        <div class="alert alert-warning">
                            First batch replaces existing rows in <code>temu_view_data</code>. Extra files merge.
                            <a href="{{ route('temu.viewdata.sample') }}" class="alert-link">
                                <i class="fa fa-download"></i> Download Sample File
                            </a>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" form="uploadViewDataForm" class="btn btn-success">
                        <i class="fa fa-upload me-1"></i>Up View Data
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Match Price: per compared channel, how many SKUs Temu is priced above, and a button to match Temu S PRC to that channel --}}
    <div class="modal fade" id="ntoMatchPriceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title"><i class="fas fa-equals text-danger"></i> Match Price</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2">
                        Each row compares Temu Price with that channel's price for the same SKU. <strong>Match</strong> sets the Temu S PRC of the SKUs
                        Temu is priced above to that channel's price (only those SKUs, and only that channel; other S PRC are not touched).
                        A matched S PRC stays as set, the Dil / Std rules and the LMP cap do not change it. Nothing is pushed to Temu from here.
                        The LMP row works the same way with the SKU's LMP. <strong>Match Lowest S PRC</strong> (last row) sets each SKU to the lowest of the seven prices
                        (Amazon, eBay 1-3, TikTok 1-2 and LMP). <strong>Match Lowest 6 S PRC</strong> does the same without the LMP.
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="nto-mp-skip-loss" checked>
                        <label class="form-check-label small" for="nto-mp-skip-loss">Skip SKUs that would lose money at the matched price (SGROI below 0)</label>
                    </div>
                    <table class="table table-sm table-bordered align-middle mb-0" style="font-size:13px;">
                        <thead class="table-light">
                            <tr>
                                <th>Channel</th>
                                <th class="text-end" title="SKUs that have a price on this channel">Priced</th>
                                <th class="text-end" title="Temu Price is higher than this channel's price">Temu higher</th>
                                <th class="text-end" title="Of those, S PRC would be below cost (SGROI &lt; 0) at the channel price">Loss</th>
                                <th class="text-end" title="Temu higher SKUs whose S PRC already equals this channel's price">Matched</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="nto-mp-body"></tbody>
                    </table>
                    <div class="small text-muted mt-2" id="nto-mp-status"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Recom: rules for pushing Temu's recommended base (Recom B Prc) as the base price --}}
    <div class="modal fade" id="ntoRecomModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2" style="background:#fff3a3;">
                    <h5 class="modal-title"><i class="fas fa-bolt"></i> Recom rules</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2">
                        A SKU is pushed only when it meets <strong>every</strong> rule below (a blank rule is not checked). The price pushed is its
                        <strong>Recom B Prc</strong> as the base price, the same way S Base Prc is pushed. Recom GROI / GPRFT / NPFT / NROI are the
                        yellow Recom columns (profit at the recommended base). SKUs whose live base already equals Recom B Prc are left out.
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-mindil" title="Dil = OV L30 ÷ INV, the Dil% column">1 · Min Dil %</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-mindil" placeholder="no min">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-maxdil" title="Dil = OV L30 ÷ INV, the Dil% column">1 · Max Dil %</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-maxdil" placeholder="no max">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-minsales" title="Temu sales units in the last 30 days, the Temu L30 column">2 · Min Temu sales (L30)</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-minsales" placeholder="no min">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-maxsales" title="Temu sales units in the last 30 days, the Temu L30 column">2 · Max Temu sales (L30)</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-maxsales" placeholder="no max">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input nto-rc-input" type="checkbox" id="nto-rc-inv">
                                <label class="form-check-label small fw-semibold" for="nto-rc-inv">3 · Skip SKUs with INV = 0</label>
                            </div>
                            <span class="small text-muted">Rule 1 is the Dil band (starts at 0 to 25 %), rule 2 the Temu L30 sales band (starts at 0 to 0, so no Temu sales), rule 3 skips SKUs with no inventory (on to begin with). Band ends are included. Change or clear any end, then Save rules.</span>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-groi">Min Recom GROI %</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-groi" placeholder="no rule">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-gprft">Min Recom GPRFT %</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-gprft" placeholder="no rule">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-npft">Min Recom NPFT %</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-npft" placeholder="no rule">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-nroi">Min Recom NROI %</label>
                            <input type="number" step="any" class="form-control form-control-sm nto-rc-input" id="nto-rc-nroi" placeholder="no rule">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-direction">Recom B Prc vs live B Price</label>
                            <select class="form-select form-select-sm nto-rc-input" id="nto-rc-direction">
                                <option value="any">Any (higher or lower)</option>
                                <option value="lower">Only lower than live</option>
                                <option value="higher">Only higher than live</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-semibold mb-0" for="nto-rc-maxchg">Max change % vs live B Price</label>
                            <input type="number" step="any" min="0" class="form-control form-control-sm nto-rc-input" id="nto-rc-maxchg" placeholder="no limit">
                        </div>
                        <div class="col-12 col-md-6 d-flex flex-column justify-content-end">
                            <div class="form-check">
                                <input class="form-check-input nto-rc-input" type="checkbox" id="nto-rc-setsprice">
                                <label class="form-check-label small" for="nto-rc-setsprice">Also set S PRC to Rec Recom, so the S Base Prc auto push does not push the old base back (undo with Clear S PRC)</label>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-1 mb-2" id="nto-rc-totals"></div>
                    <table class="table table-sm table-bordered align-middle mb-2" style="font-size:12.5px;">
                        <thead class="table-light">
                            <tr>
                                <th>Rule</th>
                                <th>Setting</th>
                                <th class="text-end" title="SKUs that pass this rule alone">Pass this rule</th>
                                <th class="text-end" title="SKUs left after this rule and every rule above it">Left after this rule</th>
                            </tr>
                        </thead>
                        <tbody id="nto-rc-counts"></tbody>
                    </table>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <button type="button" class="btn btn-sm btn-warning fw-semibold" id="nto-rc-target" title="Target NROI %: fill Recom B Prc with the base price that reaches the NROI % you set, for the SKUs ticked in this list (else those ticked in the grid, else every SKU in the list)"><i class="fas fa-bullseye"></i> Target</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="nto-rc-refresh" title="Temu changes its recommended price during the day and the daily job only runs 12:05-16:05 IST. This pulls the current one from Temu for every SKU (takes about 2 minutes)."><i class="fas fa-rotate"></i> Refresh from Temu</button>
                        <button type="button" class="btn btn-sm btn-dark" id="nto-rc-apply" title="Open the SKUs these rules apply to in a new tab"><i class="fas fa-up-right-from-square"></i> Apply</button>
                        <button type="button" class="btn btn-sm btn-outline-dark" id="nto-rc-save"><i class="fas fa-save"></i> Save rules</button>
                        <button type="button" class="btn btn-sm btn-warning fw-semibold" id="nto-rc-push"><i class="fas fa-bolt"></i> Push <span id="nto-rc-push-n">0</span> <span id="nto-rc-push-lbl">matching</span></button>
                        <span class="small" id="nto-rc-summary"></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" style="font-size:12.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width:34px;"><input type="checkbox" id="nto-rc-pick-all" title="Select all SKUs in this list"></th>
                                    <th>SKU</th>
                                    <th class="text-end">Dil%</th>
                                    <th class="text-end">Temu L30</th>
                                    <th class="text-end">B Price</th>
                                    <th class="text-end">Recom B Prc</th>
                                    <th class="text-end">Change</th>
                                    <th class="text-end">Recom GROI%</th>
                                    <th class="text-end">GPRFT%</th>
                                    <th class="text-end">NPFT%</th>
                                    <th class="text-end">NROI%</th>
                                </tr>
                            </thead>
                            <tbody id="nto-rc-body"></tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2" id="nto-rc-more"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Target NROI %: the ticked SKUs get the Recom B Prc that reaches the target NROI %. --}}
    <div class="modal fade" id="ntoTargetModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2" style="background:#fff3a3;">
                    <h5 class="modal-title"><i class="fas fa-bullseye"></i> Target NROI %</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2">
                        Works on the SKUs <strong>ticked in the Recom list</strong>, else the ones ticked in the grid, else every SKU in the Recom list. For each one it finds the lowest <strong>Recom B Prc</strong> whose
                        <strong>Recom NROI %</strong> (same maths as the yellow Recom columns: LP, ship, margin and Ads %) reaches the target, and
                        <strong>Fill</strong> puts it into Recom B Prc. Change the target and the list below recalculates at once.
                        Close this to go back to the Recom list to review or push the result.
                    </div>
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-semibold mb-0" for="nto-tg-input">Target NROI %</label>
                            <input type="number" step="any" class="form-control form-control-sm" id="nto-tg-input" value="30">
                        </div>
                        <div class="col-12 col-md-5">
                            <input type="range" class="form-range" id="nto-tg-range" min="0" max="300" step="1" value="30" title="Drag to change the target">
                        </div>
                        <div class="col-12 col-md-5 d-flex flex-wrap gap-2 align-items-center">
                            <button type="button" class="btn btn-sm btn-warning fw-semibold" id="nto-tg-fill"><i class="fas fa-wand-magic-sparkles"></i> Fill <span id="nto-tg-fill-n">0</span> Recom B Prc</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="nto-tg-reset" title="Put the ticked SKUs back to Temu's recommended base price">Reset to Temu</button>
                        </div>
                    </div>
                    <div class="small mb-2" id="nto-tg-summary"></div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" style="font-size:12.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th>SKU</th>
                                    <th class="text-end">LP</th>
                                    <th class="text-end">Ship</th>
                                    <th class="text-end">B Price</th>
                                    <th class="text-end">Recom B Prc now</th>
                                    <th class="text-end" style="background:#fff3a3;">Target B Prc</th>
                                    <th class="text-end">Change vs live</th>
                                    <th class="text-end">GROI% at target</th>
                                    <th class="text-end">NROI% at target</th>
                                </tr>
                            </thead>
                            <tbody id="nto-tg-body"></tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2" id="nto-tg-more"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Price Alerts: SKUs whose Temu Price is above the LMP / another channel's price. Edit or match S PRC to eBay S PRC. --}}
    <div class="modal fade" id="ntoPriceAlertModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle text-danger"></i> Price Alerts <span class="badge bg-danger" id="nto-pa-count">0</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <label class="small fw-semibold mb-0" for="nto-pa-source">eBay S PRC to use</label>
                        <select id="nto-pa-source" class="form-select form-select-sm" style="width:auto;">
                            <option value="lowest">Lowest of eBay 1 / 2 / 3</option>
                            <option value="ebay1">eBay 1</option>
                            <option value="ebay2">eBay 2</option>
                            <option value="ebay3">eBay 3</option>
                        </select>
                        <button type="button" class="btn btn-sm btn-primary" id="nto-pa-match-btn"
                            title="Clears every S PRC first, then sets the S PRC of each SKU below to its eBay S PRC">
                            <i class="fas fa-equals"></i> Match Temu price to eBay S PRC
                        </button>
                        <span class="small text-muted" id="nto-pa-status"></span>
                    </div>
                    <div class="small text-muted mb-2">
                        <strong>Match</strong> first clears the saved S PRC on every SKU, then sets the S PRC of the SKUs below to the eBay S PRC chosen above
                        (SKUs with no eBay S PRC are left on the normal rule). The S PRC column is editable: type a price and press Enter / leave the cell to save it
                        (empty = back to the rule). An edited or matched S PRC stays as typed, the Dil / Std rules and the LMP cap do not change it.
                        Nothing is pushed to Temu from here.
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" id="nto-pa-table" style="font-size:12.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th>SKU</th>
                                    <th class="text-end">Temu Price</th>
                                    <th class="text-end">LMP</th>
                                    <th class="text-end">eBay 1</th>
                                    <th class="text-end">eBay 2</th>
                                    <th class="text-end">eBay 3</th>
                                    <th class="text-end">eBay 1 S PRC</th>
                                    <th class="text-end">eBay 2 S PRC</th>
                                    <th class="text-end">eBay 3 S PRC</th>
                                    <th>S PRC</th>
                                    <th>Alerts</th>
                                </tr>
                            </thead>
                            <tbody id="nto-pa-body"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script-bottom')
    @include('partials.lazy-chart-js')
    @include('partials.temuone-lightning-prmt', ['tlPart' => 'script'])
    @include('partials.temuone-big-sale', ['bsPart' => 'script', 'bigSaleToday' => $bigSaleToday ?? null])
<script>
    let table = null;
    let newTemuoneEditLinksRow = null;

    function chPromoRound2(n) {
        return Math.round((Number(n) || 0) * 100) / 100;
    }
    const chPromoSnroiPriceCache = {};
    /** Live SNROI at a candidate S PRC. Same math as the SNROI column ((S Profit − S PRC × Ads%) ÷ LP). */
    function chPromoTemuSnroiAt(d, price, lp) {
        const parts = temuSpriceCalcParts(d, price);
        if (!parts || parts.sgroi == null || !isFinite(parts.sgroi)) return null;
        const ads = (typeof temuAdsPercentForNet === 'function') ? (parseFloat(temuAdsPercentForNet()) || 0) : 0;
        if (!(ads > 0) || !(lp > 0) || parts.spft == null) return parts.sgroi;
        return ((parts.spft - (price * ads / 100)) / lp) * 100;
    }
    /**
     * Back-solve S PRC so the SNROI column (S Recovery = S PRC × 0.88; S Profit = S R × margin − ship − LP) equals the target.
     * Same as /temu3-decrease chPromoSpriceFromTargetRoi.
     */
    function chPromoSpriceFromTargetRoi(d, roiPct) {
        const lp = parseFloat(d && (d.lp != null ? d.lp : d.LP_productmaster)) || 0;
        if (!(lp > 0)) return 0;
        const ship = parseFloat(d && (d.temu_ship != null ? d.temu_ship : d.Ship_productmaster)) || 0;
        const roi = isFinite(Number(roiPct)) ? Number(roiPct) : 0;
        const margin = temuRowMargin(d);
        const ads = (typeof temuAdsPercentForNet === 'function') ? (parseFloat(temuAdsPercentForNet()) || 0) : 0;
        const key = lp.toFixed(2) + '|' + ship.toFixed(2) + '|' + roi.toFixed(2) + '|' + ads.toFixed(2) + '|' + Number(margin).toFixed(4);
        if (chPromoSnroiPriceCache[key] != null) return chPromoSnroiPriceCache[key];
        let best = 0;
        let bestErr = Infinity;
        function consider(price) {
            const p = chPromoRound2(price);
            if (!(p >= 0.01)) return;
            const sn = chPromoTemuSnroiAt(d, p, lp);
            if (sn == null || !isFinite(sn)) return;
            const err = Math.abs(sn - roi);
            if (err < bestErr - 0.0001) {
                bestErr = err;
                best = p;
            }
        }
        const denom = (TEMU_S_RECOVERY_RATE * margin) - (ads / 100);
        if (denom > 0) {
            const seed = (lp * (1 + roi / 100) + ship) / denom;
            if (isFinite(seed) && seed > 0) consider(seed);
        }
        const hi = Math.max(80, lp * 6 + ship * 4 + 20);
        for (let cents = 50; cents <= Math.round(hi * 100); cents += 5) consider(cents / 100);
        if (best > 0) {
            const start = Math.max(1, Math.round((best - 0.08) * 100));
            const end = Math.round((best + 0.08) * 100);
            for (let cents = start; cents <= end; cents++) consider(cents / 100);
        }
        chPromoSnroiPriceCache[key] = best > 0 ? best : 0;
        return chPromoSnroiPriceCache[key];
    }
    window.chPromoSpriceFromTargetRoi = chPromoSpriceFromTargetRoi;

    function chPromoIsChildRow(d) {
        return !!(d && !d.is_parent_summary && d['(Child) sku']
            && String(d['(Child) sku']).indexOf('PARENT') === -1);
    }
    function chPromoInv(d) {
        return Number(d && (d.INV != null ? d.INV : d.inventory)) || 0;
    }
    /** Same Dil% as the Dil column and PHP sprc Dil: OV L30 ÷ INV. */
    function chPromoDil(d) {
        const inv = chPromoInv(d);
        if (!(inv > 0)) return 0;
        const l30 = Number(d && (d.L30 != null ? d.L30 : d.ovl30)) || 0;
        return (l30 / inv) * 100;
    }
    function chPromoListingDil(d) {
        return chPromoDil(d);
    }
    window.chPromoIsChildRow = chPromoIsChildRow;
    window.chPromoInv = chPromoInv;
    window.chPromoDil = chPromoDil;
    window.chPromoListingDil = chPromoListingDil;

    @include('partials.ebay-sprc-dil', [
        'ebaySprcDilPart' => 'script',
        'ebaySprcDilChannel' => 'temu',
        'ebaySprcDilZeroSoldUsesMinGroi' => false,
        'ebaySprcDilClampToNearest' => true,
        'ebaySprcDilIndependentSwitches' => false,
    ])

    function temuParseMoney(v) {
        const n = parseFloat(v);
        return (isFinite(n) && n > 0) ? n : 0;
    }

    function temuLmpRefPrice(row) {
        return temuParseMoney(row && (row.lmp_raw != null ? row.lmp_raw : row.lmp));
    }

    function ntoSavedSprice(row) {
        const n = parseFloat(row && (row.sprice != null ? row.sprice : row.SPRICE));
        return (isFinite(n) && n > 0) ? +n.toFixed(2) : 0;
    }

    /**
     * Discounted Price = the ON rule (same as /temu3-decrease): Sprc Dil switch ON = the Sprc Dil price (Dil slab + CVR / Age / Diff
     * points, solved to the Target SNROI); switch OFF = Std prc vs dil. A SKU with no Sprc Dil price gets none.
     */
    /** SKUs cleared with the Clear SPRICE button stay blank (no rule refill) until reload or a rule switch (the switch script empties the Set). Upper-case SKU keys. */
    window.amzSpriceClearedSkus = window.amzSpriceClearedSkus || new Set();
    function ntoSpriceIsCleared(row) {
        if (!row) return false;
        // Saved on the server by the Clear S PRC button (survives reloads). A hand-set / matched S PRC wins over it.
        if (row.nto_cleared && !row.nto_manual_sprice) return true;
        if (!window.amzSpriceClearedSkus || window.amzSpriceClearedSkus.size === 0) return false;
        return window.amzSpriceClearedSkus.has(String(row['(Child) sku'] || row.sku || '').trim().toUpperCase());
    }
    function temuDiscountedPrice(row) {
        if (!row || row.is_parent_summary) return 0;
        if (ntoSpriceIsCleared(row)) return 0;
        // Sprc Dil and Std prc vs dil both switched OFF: no rule sets a price, S PRC stays as saved.
        if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') return 0;
        if (ntoDilRuleOn()) {
            const meta = (typeof ebayDilGroiMetaForRow === 'function') ? ebayDilGroiMetaForRow(row) : null;
            const dilPrice = meta ? Number(meta.sprc) : 0;
            return dilPrice > 0 ? +dilPrice.toFixed(2) : 0;
        }
        if (typeof window.chStdPriceForRow === 'function') {
            const stdRule = Number(window.chStdPriceForRow(row)) || 0;
            if (stdRule > 0) return +stdRule.toFixed(2);
        }
        return 0;
    }

    // The cap chain runs a GROI bisection per call, and a dozen formatters plus the badge
    // pass ask for the same row's cap. Memoize per render pass; every event that can change
    // a cap (redraw after a Sprc Dil edit, new data, refilter) clears it first.
    const temuCapMemo = new Map();
    // Per-row memo for the S chain (Sum disc -> Disc $ -> Price After Discount, S PRC -> S Base Prc). Every cell, sorter,
    // badge loop and the Push test used to re-run that whole chain; now each step runs once per row per render pass.
    let ntoDerivedMemo = new WeakMap();
    function ntoMemo(d, key, fn) {
        if (!d || typeof d !== 'object') return fn();
        let m = ntoDerivedMemo.get(d);
        if (!m) { m = Object.create(null); ntoDerivedMemo.set(d, m); }
        if (key in m) return m[key];
        return (m[key] = fn());
    }

    // PARENT rows show the same calculated columns as a SKU row. Price inputs are the average of the parent's SKUs,
    // sold / INV are the parent's own sums, and every calculation (Dil rules, discounts, S PRC, profit, ROI...) runs
    // through the same SKU formulas on that one parent "aggregate row".
    let ntoParentAggCache = new Map();
    // PARENT arrow: in the default (unfiltered) All view the SKUs of a parent stay folded until its arrow is clicked.
    const ntoExpandedParents = new Set();
    const ntoParentChildCount = new Map();
    let ntoCollapseActive = false;
    function ntoParentKey(d) { return String((d && (d.Parent || d.parent)) || '').trim(); }
    function ntoHeaderFilterActive() {
        try {
            return (table.getHeaderFilters() || []).some(function(h) { return h && String(h.value == null ? '' : h.value).trim() !== ''; });
        } catch (e) { return false; }
    }
    /** Rows the badges / exports work on: every SKU while the arrow-fold is hiding some of them. */
    function ntoActiveDataRows() {
        return ntoCollapseActive ? (table.getData() || []) : (table.getData('active') || []);
    }
    const ntoParentFirstChild = new Map();
    const NTO_PARENT_AVG_FIELDS = [
        't_price', 'temu_price', 'recommended_price', 'recommended_base_price', 'base_price', 'r_price', 'STANDARD_PRICE', 'lp', 'LP_productmaster',
        'temu_ship', 'Ship_productmaster', 'lmp_raw', 'lmp', 'a_price', 'e_price', 'e2_price'
    ];
    const NTO_PARENT_CALC_FIELDS = new Set([
        'STANDARD_PRICE', 'std_prc_diff', 't_price', 'temu_price_12', 'disc_amt', 'price_after_disc', 'ship_disc',
        'promo_base_prc', 'temu_ship', 'gpft_dollar', 'roi_percent', 'profit_percent', 'npft_percent', 'nroi_percent',
        'lmp_raw', 'SPRC_DIL', 'sprice', 's_recovery', 'stemu_price', 's_profit', 'sgroi_percent', 'snroi_percent',
        'sgprft_percent', 'snpft_percent', 'lp',
        'recom_roi_percent', 'recom_profit_percent', 'recom_npft_percent', 'recom_nroi_percent'
    ]);
    function ntoIsParentCalcField(field) {
        const f = String(field || '');
        return NTO_PARENT_CALC_FIELDS.has(f) || /^(age|dil|lmp|moq_m|buss|pricing|roi|zero_sold|cvr|review|sum)_discount(_amt)?$|^t_discounts$/i.test(f);
    }
    /** Average the price inputs of each parent's SKUs onto the parent row (raw values only, no rules). */
    function ntoPrepareParentRows(rows) {
        const kidsByParent = {};
        rows.forEach(function(r) {
            if (!r || r.is_parent_summary) return;
            const p = String(r.Parent || r.parent || '').trim();
            if (!p) return;
            (kidsByParent[p] = kidsByParent[p] || []).push(r);
        });
        ntoParentFirstChild.clear();
        ntoParentChildCount.clear();
        rows.forEach(function(r) {
            if (!r || !r.is_parent_summary) return;
            const p = String(r.Parent || r.parent || '').trim();
            const kids = kidsByParent[p] || [];
            if (!kids.length) return;
            ntoParentFirstChild.set(p, kids[0]);
            ntoParentChildCount.set(p, kids.length);
            NTO_PARENT_AVG_FIELDS.forEach(function(f) {
                let sum = 0, n = 0;
                kids.forEach(function(k) {
                    const v = parseFloat(k[f]);
                    if (isFinite(v) && v > 0) { sum += v; n++; }
                });
                if (n > 0) r[f] = +(sum / n).toFixed(2);
            });
            const pct = kids.map(function(k) { return parseFloat(k.percentage); }).find(function(v) { return isFinite(v) && v > 0; });
            if (pct != null) r.percentage = pct;
        });
    }
    /** The SKU-like row every parent calculation runs on (cached until the next render / data change). */
    function ntoParentAgg(d) {
        if (!d || !d.is_parent_summary) return d;
        const p = String(d.Parent || d.parent || '').trim();
        if (ntoParentAggCache.has(p)) return ntoParentAggCache.get(p);
        const first = ntoParentFirstChild.get(p) || {};
        const agg = Object.assign({}, first, d);
        agg.is_parent_summary = false;
        agg._nto_agg = true;
        agg.sku = 'AGG ' + p;
        agg['(Child) sku'] = 'AGG ' + p;
        agg.SKU = agg.sku;
        // Prices are worked out live from the averaged inputs, never from a saved SKU price.
        agg.sprice = null;
        agg.SPRICE = null;
        agg.sprc_dil = null;
        agg.has_custom_sprice = false;
        agg.nto_use_saved = false;
        agg.lmp_entries = [];
        ntoParentAggCache.set(p, agg);
        return agg;
    }
    function ntoParentCellProxy(cell, agg) {
        const row = cell.getRow();
        const rowProxy = {
            getData: function() { return agg; },
            getElement: function() { return row.getElement(); },
            getCell: function(f) { return row.getCell(f); },
            getTable: function() { return row.getTable(); },
            update: function() { return Promise.resolve(); }
        };
        return {
            getValue: function() { return agg[cell.getField()]; },
            getField: function() { return cell.getField(); },
            getElement: function() { return cell.getElement(); },
            getRow: function() { return rowProxy; },
            getColumn: function() { return cell.getColumn(); },
            getData: function() { return agg; },
            getTable: function() { return cell.getTable(); }
        };
    }
    function ntoParentRowProxy(row, agg) {
        return {
            getData: function() { return agg; },
            getElement: function() { return row.getElement(); },
            getCell: function(f) { return row.getCell(f); },
            getTable: function() { return row.getTable(); }
        };
    }
    /** Parent rows render / sort these columns from the aggregate row; SKU rows are untouched. */
    function ntoWrapParentCalcColumns(cols) {
        return cols.map(function(col) {
            if (!col || !ntoIsParentCalcField(col.field)) return col;
            const out = Object.assign({}, col);
            if (typeof col.formatter === 'function') {
                out.formatter = function(cell, fp, onRendered) {
                    const d = cell.getRow().getData() || {};
                    if (!d.is_parent_summary) return col.formatter.call(this, cell, fp, onRendered);
                    return col.formatter.call(this, ntoParentCellProxy(cell, ntoParentAgg(d)), fp, onRendered);
                };
            }
            if (typeof col.sorter === 'function') {
                out.sorter = function(a, b, aRow, bRow, column, dir, params) {
                    const da = (aRow && aRow.getData && aRow.getData()) || {};
                    const db = (bRow && bRow.getData && bRow.getData()) || {};
                    const ra = da.is_parent_summary ? ntoParentRowProxy(aRow, ntoParentAgg(da)) : aRow;
                    const rb = db.is_parent_summary ? ntoParentRowProxy(bRow, ntoParentAgg(db)) : bRow;
                    return col.sorter.call(this, a, b, ra, rb, column, dir, params);
                };
            }
            if (typeof col.cellMouseEnter === 'function') {
                const enter = col.cellMouseEnter;
                out.cellMouseEnter = function(e, cell) {
                    const d = cell.getRow().getData() || {};
                    if (d.is_parent_summary) return; // rule hover tips are per SKU
                    return enter.call(this, e, cell);
                };
            }
            return out;
        });
    }

    function temuClearCapMemo() {
        temuCapMemo.clear();
        ntoDerivedMemo = new WeakMap();
        ntoParentAggCache = new Map();
    }

    /** Memoized entry point. Callers passing an ad-hoc row must use temuSpriceCapCompute. */
    function temuSpriceCapResult(row, rawSprice, extra) {
        if (rawSprice !== undefined || extra !== undefined) {
            return temuSpriceCapCompute(row, rawSprice, extra);
        }
        const key = row && (row['(Child) sku'] || row.sku);
        if (!key) return temuSpriceCapCompute(row);
        if (temuCapMemo.has(key)) return temuCapMemo.get(key);
        const cap = temuSpriceCapCompute(row);
        temuCapMemo.set(key, cap);
        return cap;
    }

    /**
     * S PRC = Std prc vs dil / Sprc Dil price, then LMP × (1 − x%) when the price reaches LMP (and SNROI at LMP is 20% or more),
     * then Std Prc as the maximum when Sprc Dil is ON. Same as /temu3-decrease (temuSpriceCapResult).
     */
    function temuSpriceCapCompute(row, rawSprice, extra) {
        extra = extra || {};
        if (!row || row.is_parent_summary) return { sprice: 0, labels: [], lmpAlert: false, lmp: 0 };
        // Hand-set S PRC (Price Alerts modal): kept exactly as typed / matched, no rule, LMP cap or Std cap on top.
        if (row.nto_manual_sprice) {
            const hand = ntoSavedSprice(row);
            if (hand > 0) return { sprice: hand, labels: [], lmpAlert: false, lmp: 0 };
        }
        // Cleared with the Clear SPRICE button: no rule price until reload or a rule switch.
        if (ntoSpriceIsCleared(row)) return { sprice: 0, labels: [], lmpAlert: false, lmp: 0 };
        // Clearance (Inv days clearance = YES): only the Clearance Target NROI% prices it, in either mode.
        if (ntoIsClearance(row)) {
            const cp = typeof window.ebayClearancePriceForRow === 'function' ? Number(window.ebayClearancePriceForRow(row)) || 0 : 0;
            return { sprice: cp > 0 ? +cp.toFixed(2) : 0, labels: [], lmpAlert: false, lmp: 0 };
        }
        const liveDiscounted = temuDiscountedPrice(row);
        const passed = parseFloat(rawSprice);
        let discounted = 0;
        if (extra.use_passed_as_discounted && passed > 0) {
            discounted = +passed.toFixed(2);
        } else if (liveDiscounted > 0) {
            discounted = +liveDiscounted.toFixed(2);
        }
        let sprice = discounted > 0 ? discounted : 0;
        if (!(sprice > 0)) return { sprice: 0, labels: [], lmpAlert: false, lmp: 0 };

        const lmp = extra.skip_lmp_cap ? 0 : temuLmpRefPrice(row);
        const zeroSoldOwns = typeof chPromoTemuZeroSoldOwnsSprice === 'function'
            && chPromoTemuZeroSoldOwnsSprice(row);

        let lmpAlert = false;
        if (!zeroSoldOwns && lmp > 0 && sprice + 0.0001 >= lmp) {
            const atLmp = temuSpriceCalcParts(row, lmp);
            if (!atLmp || atLmp.sgroi == null || atLmp.sgroi >= 20) {
                // x% follows the SKU's Dil band (Sprc Dil modal, LMP cap table; default 2% = LMP × 0.98).
                const bandPct = (typeof window.ebayLmpReducePctForRow === 'function') ? Number(window.ebayLmpReducePctForRow(row)) : NaN;
                sprice = +(lmp * (1 - ((isFinite(bandPct) && bandPct >= 0 ? bandPct : 3) / 100))).toFixed(2);
                lmpAlert = true;
            }
        }
        // Sprc Dil ON: Std Prc is the maximum S PRC. A blank Std Prc leaves the price.
        if (ntoDilRuleOn()) {
            const stdMax = ntoRowSpriceStart(row) || 0;
            if (stdMax > 0 && sprice > stdMax + 0.0001) sprice = +stdMax.toFixed(2);
        }
        // CVR up / down rule (Sprc Dil modal): Disc % of Std Prc comes off the final S PRC, after the LMP cap and the Std Prc maximum.
        if (typeof window.ebayLmpCvrApplyToPrice === 'function') {
            const ruled = Number(window.ebayLmpCvrApplyToPrice(row, sprice));
            if (isFinite(ruled) && ruled > 0) sprice = ruled;
        }
        return { sprice: +sprice.toFixed(2), labels: [], lmpAlert: lmpAlert, lmp: lmp };
    }

    /** Live SGROI at a candidate S PRC (S Profit ÷ LP). Same as /temu3-decrease temuSpriceCalcParts. */
    function temuSpriceCalcParts(row, spriceOverride) {
        const recovery = temuSRecovery(temuRowSpriceValue(row, spriceOverride));
        const lp = parseFloat(row && row.lp) || 0;
        const ship = parseFloat(row && row.temu_ship) || 0;
        if (!(recovery > 0) || !(lp > 0)) return { sgroi: null, recovery: recovery, spft: null };
        const spft = recovery * temuRowMargin(row) - ship - lp;
        return { sgroi: (spft / lp) * 100, recovery: recovery, spft: spft };
    }

    function temuSpriceCellModel(row) {
        if (!row) return { value: 0, lmpAlert: false, lmp: 0 };
        const cap = temuSpriceCapResult(row);
        const value = (cap && cap.sprice > 0) ? cap.sprice : ntoSavedSprice(row);
        return {
            value: value,
            lmpAlert: !!(cap && cap.lmpAlert),
            lmp: (cap && cap.lmp) || 0,
        };
    }

    function temuDisplayedSprice(row) {
        const cap = typeof temuSpriceCapResult === 'function' ? temuSpriceCapResult(row) : null;
        if (cap && cap.sprice > 0) return cap.sprice;
        return ntoSavedSprice(row);
    }

    /**
     * S R Prc = S PRC × 0.88. When S PRC is showing the LMP (capped at LMP), S PRC is the LMP,
     * so the same rule applies to it. Mirrors TemuShopifySalesService::newTemuoneSRPrice().
     */
    function temuSRPriceFromSprice(sprice) {
        const cents = Math.round(Number(sprice) * 100);
        return Number.isSafeInteger(cents) && cents > 0 ? Math.round(cents * 88 / 100) / 100 : 0;
    }

    /**
     * S Base Prc = S R Prc; when S R Prc < $30 it is S R Prc − $2.99.
     * Mirrors TemuShopifySalesService::newTemuoneSBasePrice().
     */
    function temuSBaseFromSprice(sprice) {
        const cents = Math.round(temuSRPriceFromSprice(sprice) * 100);
        return Math.max(0, cents < 3000 ? cents - 299 : cents) / 100;
    }
    window.temuSBaseFromSprice = temuSBaseFromSprice;
    window.temuSRPriceFromSprice = temuSRPriceFromSprice;

    function ntoCsrf() {
        return (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }
    function chPromoSku(d) {
        return String((d && (d['(Child) sku'] || d.sku)) || '').trim();
    }
    function chPromoGetSprice(d) {
        return ntoSavedSprice(d);
    }
    function chPromoSpricePatch(price) {
        const n = +Number(price || 0).toFixed(2);
        return {
            SPRICE: n,
            sprice: n,
            has_custom_sprice: n > 0,
            nto_use_saved: n > 0,
            nto_cleared: false
        };
    }
    function ntoWipeSpricePatch() {
        return {
            nto_cleared: false, // only the Clear S PRC button turns this on (below)
            SPRICE: 0,
            sprice: 0,
            sprc_dil: 0,
            s_base_price: null,
            s_r_price: null,
            has_custom_sprice: false,
            nto_use_saved: false,
            sgpft_percent: null,
            sroi_percent: null,
            sgroi_percent: null,
            snpft_percent: null,
            snroi_percent: null
        };
    }
    function chPromoWipeSpriceRow(row) {
        if (!row || typeof row.update !== 'function') return;
        row.update(ntoWipeSpricePatch());
    }
    function chPromoFinalSpriceToSave(d, price) {
        const cap = temuSpriceCapCompute(d, price, { use_passed_as_discounted: true });
        return (cap && cap.sprice > 0) ? cap.sprice : (+Number(price || 0).toFixed(2) || 0);
    }
    function chPromoEachTableRow(fn) {
        if (!table || typeof table.getRows !== 'function') return;
        temuClearCapMemo(); // callers write prices, so never read a memo from before the rules changed
        (table.getRows('all') || []).forEach(function(row) {
            const d = row.getData() || {};
            if (d.is_parent_summary) return; // parent summary rows are display-only
            fn(row, d);
        });
    }
    const CH_PROMO_RULES_BASE = '/channel-promo-pricing/newtemuone';
    function chPromoCsrf() {
        return ntoCsrf();
    }
    function chPromoStdBase(d) {
        const raw = d && (d.STANDARD_PRICE != null && d.STANDARD_PRICE !== '' ? d.STANDARD_PRICE : d.standard_price);
        const n = Number(raw);
        return (isFinite(n) && n > 0) ? Math.round(n * 100) / 100 : 0;
    }
    function chPromoLp(d) {
        const n = Number(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp));
        return isFinite(n) ? n : 0;
    }
    function chPromoShipCost(d) {
        const n = Number(d && (d.Ship_productmaster != null ? d.Ship_productmaster : (d.temu_ship != null ? d.temu_ship : d.ship)));
        return (isFinite(n) && n > 0) ? n : 0;
    }
    function chPromoOvL30(d) {
        const n = Number(d && d.L30);
        return isFinite(n) ? n : 0;
    }
    function chPromoTakehomeMargin(d) {
        const n = Number(d && d.percentage);
        if (!isFinite(n) || n <= 0) return 0.95;
        return n > 1 ? n / 100 : n;
    }
    function chPromoAdsFrac() {
        if (typeof temuAdsPercentForNet !== 'function') return 0;
        const pct = Number(temuAdsPercentForNet()) || 0;
        return pct > 1 ? pct / 100 : pct;
    }
    function chPromoToast(type, msg) {
        if (typeof showToast === 'function') showToast(msg, type || 'info');
    }
    function chPromoPatchRowData(row, patch) {
        if (!row || typeof row.update !== 'function' || !patch) return;
        try { row.update(patch); } catch (e) { /* ignore */ }
    }
    function saveChannelSpriceBatch(updates) {
        if (typeof ntoSaveSpriceChunks !== 'function') return $.Deferred().resolve().promise();
        return ntoSaveSpriceChunks(updates || []);
    }
    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'script', 'channelPromoChannel' => 'newtemuone'])
    // Save and Apply (Std prc vs dil) writes S PRC through this route in a background server process.
    window.CH_BG_SPRICE_URL = '{{ route("newtemuone.save.sprice") }}';
    // After Save and Apply succeeds, reload the page so S PRC, S Base Prc, SNROI% and Push show the new rules.
    window.CH_STD_RELOAD_AFTER_APPLY = true;

    // Decrease / Increase Rule (generic partial): the same per-SKU S PRC save the Prc Mode Apply uses (hand-set S PRC, nothing is pushed to Temu).
    let chRuleRepaintTimer = null;
    const chRuleAdapter = {
        table: () => table,
        sku: d => chPromoSku(d),
        isParent: d => !chPromoIsChildRow(d),
        inv: d => chPromoInv(d),
        // Price = the Temu Price column (the same base the Prc Mode Decrease / Increase takes the % off)
        price: d => ntoTemuLivePrice(d),
        // Dil% column: OV L30 / INV (chPromoDil)
        l30: d => parseFloat(d && d.L30) || 0,
        // CVR 30 column
        cvr: d => parseFloat(d && (d.cvr_30 != null ? d.cvr_30 : d.cvr_percent)) || 0,
        // NPFT% / NROI% columns (a dash on the page counts as 0, like the page's own filters)
        npft: d => { const v = temuNpftPercent(d); return (v == null || !isFinite(v)) ? 0 : v; },
        nroi: d => { const v = temuNroiPercent(d); return (v == null || !isFinite(v)) ? 0 : v; },
        // Temu L30 column
        sold: d => parseFloat(d && d.temu_l30) || 0,
        // Same CVR trend as the page's CVR trend filter (CVR 30 vs CVR 60, within TEMU_CVR_TREND_TOL counts as equal)
        trend: d => {
            const c30 = parseFloat(d && (d.cvr_30 != null ? d.cvr_30 : d.cvr_percent)) || 0;
            const c60 = parseFloat(d && d.cvr_60) || 0;
            const tol = (typeof TEMU_CVR_TREND_TOL === 'number') ? TEMU_CVR_TREND_TOL : 0.1;
            if (c30 > c60 + tol) return 'up';
            if (c60 > c30 + tol) return 'down';
            return 'equal';
        },
        // Same payload the Prc Mode Apply sends (manual S PRC, no push); ntoSaveSpriceChunks rejects on an HTTP error
        save: (sku, price, row) => {
            const d = row.getData() || {};
            return ntoSaveSpriceChunks([{ sku: sku, sprice: price, lp: parseFloat(d.lp) || 0, ship: parseFloat(d.temu_ship) || 0, sprc_dil: 0, manual: true }]);
        },
        // Same row patch as the Prc Mode Apply; the grid is repainted once, shortly after the last save
        applySaved: (row, sku, price) => {
            row.update(Object.assign(chPromoSpricePatch(price), { nto_manual_sprice: true, sprc_dil: price }));
            try { row.reformat(); } catch (e) { /* ignore */ }
            clearTimeout(chRuleRepaintTimer);
            chRuleRepaintTimer = setTimeout(ntoRepaintNow, 700);
        },
        // showToast(message, type): 'success' is green, 'error' is red, anything else is blue
        toast: (type, message) => showToast(message, type === 'success' ? 'success' : (type === 'error' ? 'error' : 'info'))
    };
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'temu1', 'amzRuleMode' => 'dec'])
    @include('partials.channel-price-rule', ['chPart' => 'script', 'chKey' => 'temu1', 'amzRuleMode' => 'inc'])
    async function ntoSaveSpriceChunks(updates) {
        const size = 200;
        for (let i = 0; i < updates.length; i += size) {
            const chunk = updates.slice(i, i + size);
            await $.ajax({
                url: '{{ route("newtemuone.save.sprice") }}',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': ntoCsrf(),
                    'Accept': 'application/json'
                },
                // JSON body: a form-encoded chunk is 6+ vars per SKU and blows PHP's max_input_vars (1000).
                contentType: 'application/json',
                data: JSON.stringify({ updates: chunk, _token: ntoCsrf() })
            });
        }
    }
    /**
     * Dil GET / slab edit: persist the painted (capped) S PRC like Amazon.
     * Only writes SKUs whose cell $ differs from the last saved NTO_SPRICE.
     */
    async function ntoPersistDisplayedSprice() {
        const updates = [];
        const rows = [];
        chPromoEachTableRow(function(row, d) {
            if (!chPromoIsChildRow(d) || !(chPromoInv(d) > 0)) return;
            const sku = chPromoSku(d);
            if (!sku) return;
            const live = typeof temuDiscountedPrice === 'function' ? temuDiscountedPrice(d) : 0;
            const cap = typeof temuSpriceCapCompute === 'function'
                ? temuSpriceCapCompute(d, live, { use_passed_as_discounted: true })
                : null;
            const price = (cap && cap.sprice > 0)
                ? cap.sprice
                : chPromoFinalSpriceToSave(d, live);
            if (!(price > 0)) return;
            const current = ntoSavedSprice(d);
            if (ntoMoneyEq(current, price)) return;
            const labels = [];
            updates.push({
                sku: sku,
                sprice: price,
                lp: parseFloat(d.lp) || 0,
                ship: parseFloat(d.temu_ship) || 0,
                sprc_dil: live,
                labels: labels
            });
            rows.push({ row: row, price: price, labels: labels, sprcDil: live });
        });
        if (!updates.length) return 0;
        await ntoSaveSpriceChunks(updates);
        // row.update() is ~6 ms per row (a freeze after load when hundreds of SKUs differ): write the data objects, repaint once.
        rows.forEach(function(item) {
            const d = item.row && typeof item.row.getData === 'function' ? item.row.getData() : null;
            if (d) {
                Object.assign(d, chPromoSpricePatch(item.price), {
                    sprc_dil: item.sprcDil > 0 ? item.sprcDil : item.price,
                    sprice_labels: item.labels || []
                });
            }
        });
        ntoRepaintNow();
        if (typeof updateSummary === 'function') {
            try { updateSummary(); } catch (e) { /* ignore */ }
        }
        return updates.length;
    }
    /**
     * Save the painted S Base Prc so the headless Auto push (10-minute job, page closed) sends the same price
     * as the Push column. Only runs once the Std prc vs dil rules are loaded: before that the discount is 0 and the
     * price would be too high.
     */
    let ntoPromoPersistBusy = false;
    async function ntoPersistPromoBase() {
        if (ntoPromoPersistBusy || !table) return 0;
        if (typeof ntoLmpAlertRulesReady === 'function' && !ntoLmpAlertRulesReady()) return 0;
        ntoPromoPersistBusy = true;
        try {
            const updates = [];
            const rows = [];
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsChildRow(d)) return;
                const sku = chPromoSku(d);
                if (!sku) return;
                const price = chPromoInv(d) > 0 ? ntoRowPushPrice(d) : 0;
                const saved = parseFloat(d.nto_s_promo_base) || 0;
                if (Math.abs(saved - price) < 0.005) return;
                updates.push({ sku: sku, promo_base: price });
                rows.push({ row: row, price: price });
            });
            if (!updates.length) return 0;
            const size = 200;
            for (let i = 0; i < updates.length; i += size) {
                await $.ajax({
                    url: '{{ route("newtemuone.save.promo-base") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': ntoCsrf(), 'Accept': 'application/json' },
                    contentType: 'application/json',
                    data: JSON.stringify({ updates: updates.slice(i, i + size), _token: ntoCsrf() })
                });
            }
            rows.forEach(function(item) {
                try {
                    const d = item.row.getData();
                    d.nto_s_promo_base = item.price > 0 ? item.price : null; // data only, no repaint
                } catch (e) { /* ignore */ }
            });
            return updates.length;
        } finally {
            ntoPromoPersistBusy = false;
        }
    }
    window.ntoPersistPromoBase = ntoPersistPromoBase;
    let ntoSavingTargets = false;
    async function ntoSaveTargetsBeforeReloadPush() {
        if (ntoSavingTargets || !table) return;
        if (!ntoLmpAlertRulesReady()) {
            window._ntoPushAfterRules = true;
            return;
        }
        ntoSavingTargets = true;
        try {
            await ntoPersistDisplayedSprice();
            await ntoPersistPromoBase();
        } catch (e) {
            showToast('Temu S PRC could not be saved. Refresh before pushing.', 'error');
            return;
        } finally {
            ntoSavingTargets = false;
        }
        ntoTryQueuePushOnReload();
    }
    /**
     * Dil Save writes the painted S PRC cell into NTO_SPRICE.
     * Push queues that same cell dollar (S Base of the cell), not a second solve.
     */
    /** Repaint the grid with the active rule right now. Keeps the scroll position. */
    function ntoRepaintNow() {
        if (!table) return;
        temuClearCapMemo();
        const holder = document.querySelector('#new-temuone-table .tabulator-tableholder');
        const top = holder ? holder.scrollTop : 0;
        const left = holder ? holder.scrollLeft : 0;
        try { table.redraw(true); } catch (e) { /* ignore */ }
        if (holder) { holder.scrollTop = top; holder.scrollLeft = left; }
        if (typeof updateSummaryNow === 'function') updateSummaryNow();
    }
    /**
     * The Sprc Dil / Std prc vs dil switch was flipped. Same steps as Amazon, with the Temu formula:
     * 1) repaint every S column from the ON rule at once (S PRC, S Base Prc, SNROI% ...),
     * 2) save the new S PRC and S Base Prc in the background (no push).
     */
    let ntoRuleSwitchSeq = 0;
    /** A rule switch / Save and Apply lets the rules price the SKUs cleared by the Clear S PRC button again (the saves below drop the server flag). */
    function ntoUnclearAllSprice() {
        if (window.amzSpriceClearedSkus) window.amzSpriceClearedSkus.clear();
        const release = [];
        chPromoEachTableRow(function(row, d) {
            if (!d.nto_cleared) return;
            d.nto_cleared = false;
            const sku = chPromoSku(d);
            if (sku) release.push({ sku: sku, sprice: 0 }); // zero save without cleared=true drops the server flag
        });
        // The grid is free right away; the returned promise is awaited before the new prices are saved.
        return release.length ? ntoSaveSpriceChunks(release).catch(function() {}) : Promise.resolve();
    }
    window.spriceOnRuleSwitched = function(rule) {
        const seq = ++ntoRuleSwitchSeq;
        const released = ntoUnclearAllSprice();
        ntoRepaintNow();
        (async function() {
            try {
                await released;
                await ntoPersistDisplayedSprice();
                if (seq !== ntoRuleSwitchSeq) return; // flipped again meanwhile: the newer run saves
                await ntoPersistPromoBase();
            } catch (e) {
                if (typeof showToast === 'function') showToast('Could not save the recalculated prices', 'error');
            }
        })();
    };
    async function chPromoClearThenApplyAllRules(opts) {
        opts = opts || {};
        if (opts.persist !== true) return 0;
        const released = ntoUnclearAllSprice();
        ntoRepaintNow(); // new slabs / rules show in the grid first, saving follows
        await released;
        const n = await ntoPersistDisplayedSprice();
        try { await ntoPersistPromoBase(); } catch (e) { /* ignore */ }
        if (opts.push === true) {
            window._ntoReloadPushQueued = false;
            if (typeof ntoTryQueuePushOnReload === 'function') ntoTryQueuePushOnReload({ manual: true });
        }
        return n;
    }
    window.chPromoSku = chPromoSku;
    window.chPromoGetSprice = chPromoGetSprice;
    window.chPromoSpricePatch = chPromoSpricePatch;
    window.chPromoWipeSpriceRow = chPromoWipeSpriceRow;
    window.chPromoFinalSpriceToSave = chPromoFinalSpriceToSave;
    window.chPromoEachTableRow = chPromoEachTableRow;
    window.chPromoUsesClearThenApply = function() { return true; };
    window.chPromoClearThenApplyAllRules = chPromoClearThenApplyAllRules;

    const TEMU_MARGIN_FALLBACK = {{ (float) $temuMargin }};

    /** Take-home margin from marketplace_percentages "Temu" (passed per row). */
    function temuRowMargin(row) {
        const raw = parseFloat(row && row.percentage);
        if (isFinite(raw) && raw > 0) return raw > 1 ? raw / 100 : raw;
        return TEMU_MARGIN_FALLBACK;
    }

    /**
     * What Temu pays the seller for the base price it holds now: the exact inverse of S Base Prc.
     * S side: S R prc = S PRC × 0.88, S Base Prc = S R prc − $2.99 when S R prc < $30 (else S R prc).
     * So a base that matches S Base Prc has the same recovery as the S side (base + $2.99 under $27.01).
     * Running this on Temu Price × 0.88 instead left out the $2.99 and made GPFT / GROI / NPFT / NROI
     * differ from SGPFT / SGROI / SNPFT / SNROI even when the two bases were identical.
     */
    function ntoRecoveryFromBase(base) {
        const b = parseFloat(base);
        if (!isFinite(b) || b <= 0) return null;
        const sR = Math.round((b + 2.99) * 100) / 100;
        return sR < 30 ? sR : b;
    }

    /**
     * Price side, same chain as the S side: recovery of the live Temu base (Promo Base Prc), see ntoRecoveryFromBase.
     * Profit = recovery × margin − Temu Ship − LP. null on parent rows or without a base / Price.
     */
    function temuPriceRecovery(row) {
        if (!row || row.is_parent_summary) return null;
        const sku = (typeof ntoRowSku === 'function') ? ntoRowSku(row) : String(row.sku || '');
        if (sku && sku.toUpperCase().indexOf('PARENT') === 0) return null;
        return ntoRecoveryFromBase(ntoRowPromoBasePrc(row));
    }

    /**
     * The Price the Gpft / Npft percentages and the Ads cut are taken on: the S PRC that gives this base
     * (recovery ÷ 0.88), the same way S Profit is taken on S PRC. Falls back to Temu Price.
     */
    function temuPriceBasis(row) {
        const recovery = temuPriceRecovery(row);
        if (recovery > 0) return recovery / 0.88;
        return parseFloat(row && row.t_price) || 0;
    }

    /** Gpft$ = recovery of the live Temu base × margin − Temu Ship − LP. The profit behind GPFT$ / GROI% / GPRFT% / NPFT% / NROI%. */
    function temuPriceProfit(row) {
        const recovery = temuPriceRecovery(row);
        if (recovery == null) return null;
        const lp = parseFloat(row && row.lp) || 0;
        const ship = parseFloat(row && row.temu_ship) || 0;
        return (recovery * temuRowMargin(row)) - ship - lp;
    }
    function temuGpftDollars(row) { return temuPriceProfit(row); }

    /** S Recovery = S PRC × 0.88. */
    const TEMU_S_RECOVERY_RATE = 0.88;
    function temuSRecovery(sprice) {
        const s = parseFloat(sprice);
        if (!isFinite(s) || s <= 0) return 0;
        return s * TEMU_S_RECOVERY_RATE;
    }

    /** The S PRC a profit formula runs on: an explicit override, else the displayed S PRC, else the saved one. */
    function temuRowSpriceValue(row, spriceOverride) {
        if (spriceOverride != null) {
            const n = parseFloat(spriceOverride);
            if (isFinite(n) && n > 0) return +n.toFixed(2);
        }
        const shown = temuDisplayedSprice(row);
        if (shown > 0) return shown;
        return ntoSavedSprice(row);
    }

    /** S Profit (SPFT$) = S Recovery × margin − LP − Temu Ship, S Recovery = S PRC × 0.88. Same as /temu3-decrease temu2SProfit. */
    function temuSpftDollars(row, spriceOverride) {
        const recovery = temuSRecovery(temuRowSpriceValue(row, spriceOverride));
        if (!(recovery > 0)) return null;
        const lp = parseFloat(row && row.lp) || 0;
        const ship = parseFloat(row && row.temu_ship) || 0;
        return (recovery * temuRowMargin(row)) - lp - ship;
    }

    /** GPRFT% = Gpft ÷ Price basis (the S PRC equivalent of the live base, like SGPRFT% ÷ S PRC). */
    function temuGpftPercent(row) {
        const gpft = temuPriceProfit(row);
        const basis = temuPriceBasis(row);
        if (gpft == null || !(basis > 0)) return null;
        return (gpft / basis) * 100;
    }

    /** GROI% = Pft$ ÷ LP. */
    function temuGroiPercent(row) {
        const gpft = temuPriceProfit(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (gpft == null || !(lp > 0)) return null;
        return (gpft / lp) * 100;
    }

    /** SGPRFT% = S Profit ÷ S PRC. */
    function temuSgpftPercent(row) {
        const sprice = temuRowSpriceValue(row);
        const spft = temuSpftDollars(row);
        if (spft == null || !(sprice > 0)) return null;
        return (spft / sprice) * 100;
    }

    /** SROI% = live SPFT ÷ LP (not the Dil/CVR SGROI target). */
    function temuSroiPercent(row) {
        const spft = temuSpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (spft == null || !(lp > 0)) return null;
        return (spft / lp) * 100;
    }

    /** SGROI% = live SPFT ÷ LP at the displayed S PRC (not the Dil target). */
    function temuSgroiPercent(row) {
        return temuSroiPercent(row);
    }

    // Channel-level Ads% (the header Ads badge, same as /channel-master), applied like Amazon:
    // SNPFT% = SGPRFT% − Ads%, SNROI = (S Profit − S PRC × Ads%) ÷ LP, NPFT$ = Gpft − (Temu Price × Ads%).
    const TEMU_ADS_PERCENT = {{ (float) ($temuAds['percent'] ?? 0) }};

    function temuAdsPercentForNet() {
        const n = parseFloat(TEMU_ADS_PERCENT);
        return (Number.isFinite(n) && n > 0) ? n : 0;
    }
    // The SNROI Cap (Std prc vs dil) judges the same Ads% the SNROI column uses.
    window.CH_PROMO_ADS_FN = function() { return temuAdsPercentForNet(); };

    /** SNPFT$ = S Profit − (S PRC × Ads%). */
    function temuSnpftDollars(row, spriceOverride) {
        const spft = temuSpftDollars(row, spriceOverride);
        if (spft == null) return null;
        const sprice = temuRowSpriceValue(row, spriceOverride);
        return spft - ((sprice > 0 ? sprice : 0) * (temuAdsPercentForNet() / 100));
    }

    /** SNPFT% = (S Profit − S PRC × Ads%) ÷ S PRC = SGPRFT% − Ads%. */
    function temuSnpftPercent(row) {
        const sprice = temuRowSpriceValue(row);
        const snpft = temuSnpftDollars(row, sprice);
        if (snpft == null || !(sprice > 0)) return null;
        return (snpft / sprice) * 100;
    }

    function temuSnroiPercent(row) {
        const snpft = temuSnpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (snpft == null || !(lp > 0)) return null;
        return (snpft / lp) * 100;
    }

    /** NPFT$ = Gpft − (Temu Price × Ads%). Ads% is the header Ads badge (L30 ad spend ÷ L30 sales). */
    function temuNpftDollars(row) {
        const gpft = temuPriceProfit(row);
        if (gpft == null) return null;
        return gpft - (temuPriceBasis(row) * (temuAdsPercentForNet() / 100));
    }

    /** NPFT% = NPFT$ ÷ Price basis. */
    function temuNpftPercent(row) {
        const npft = temuNpftDollars(row);
        const basis = temuPriceBasis(row);
        if (npft == null || !(basis > 0)) return null;
        return (npft / basis) * 100;
    }

    /** NROI% = NPFT$ ÷ LP. */
    function temuNroiPercent(row) {
        const npft = temuNpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (npft == null || !(lp > 0)) return null;
        return (npft / lp) * 100;
    }

    /**
     * Recom profit chain: the same GROI / GPRFT / NPFT / NROI math as the Price side, but on Temu's recommended base
     * (Recom B Prc) instead of the live base. Recovery = rec base + $2.99 under $30, Basis = recovery ÷ 0.88.
     */
    function temuRecomRecovery(row) {
        if (!row || row.is_parent_summary) return null;
        const sku = (typeof ntoRowSku === 'function') ? ntoRowSku(row) : String(row.sku || '');
        if (sku && sku.toUpperCase().indexOf('PARENT') === 0) return null;
        return ntoRecoveryFromBase(row.recommended_base_price);
    }
    function temuRecomBasis(row) {
        const recovery = temuRecomRecovery(row);
        return recovery > 0 ? recovery / 0.88 : 0;
    }
    function temuRecomGpftDollars(row) {
        const recovery = temuRecomRecovery(row);
        if (recovery == null) return null;
        const lp = parseFloat(row && row.lp) || 0;
        const ship = parseFloat(row && row.temu_ship) || 0;
        return (recovery * temuRowMargin(row)) - ship - lp;
    }
    function temuRecomNpftDollars(row) {
        const gpft = temuRecomGpftDollars(row);
        if (gpft == null) return null;
        return gpft - (temuRecomBasis(row) * (temuAdsPercentForNet() / 100));
    }
    function temuRecomGroiPercent(row) {
        const gpft = temuRecomGpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (gpft == null || !(lp > 0)) return null;
        return (gpft / lp) * 100;
    }
    function temuRecomGpftPercent(row) {
        const gpft = temuRecomGpftDollars(row);
        const basis = temuRecomBasis(row);
        if (gpft == null || !(basis > 0)) return null;
        return (gpft / basis) * 100;
    }
    function temuRecomNpftPercent(row) {
        const npft = temuRecomNpftDollars(row);
        const basis = temuRecomBasis(row);
        if (npft == null || !(basis > 0)) return null;
        return (npft / basis) * 100;
    }
    function temuRecomNroiPercent(row) {
        const npft = temuRecomNpftDollars(row);
        const lp = parseFloat(row && row.lp) || 0;
        if (npft == null || !(lp > 0)) return null;
        return (npft / lp) * 100;
    }

    /**
     * Sorter for columns whose displayed value is computed client-side (live S PRC cap, Ads%, etc.).
     * The stored row field can be null/stale, so sort by the same function the formatter uses.
     * Rows with no value ("—") always sort as lowest.
     */
    function temuComputedSorter(valueFn) {
        return function(a, b, aRow, bRow) {
            const toNum = function(row) {
                let v = null;
                try { v = valueFn(row.getData()); } catch (e) { v = null; }
                return (v == null || !isFinite(v)) ? -Infinity : v;
            };
            const x = toNum(aRow);
            const y = toNum(bRow);
            if (x === y) return 0;
            return x < y ? -1 : 1;
        };
    }

    // CVR 30 vs CVR 60, ±0.1pp dead band. Same rule the Amazon tabulator uses for its
    // CVR arrow, and the same trend that shifts the Sprc Dil Target GROI by ±10.
    const TEMU_CVR_TREND_TOL = 0.1;

    function temuCvrTrend(cvr, cvrPrior) {
        const val = parseFloat(cvr) || 0;
        const prior = parseFloat(cvrPrior) || 0;
        if (val === 0 || val < prior - TEMU_CVR_TREND_TOL) return 'down';
        if (val > prior + TEMU_CVR_TREND_TOL) return 'up';
        return 'flat';
    }

    function temuFormatCvrPct(val) {
        const n = parseFloat(val) || 0;
        return (n > 3.5 ? String(Math.round(n)) : n.toFixed(1)) + '%';
    }

    function temuCvrTrendArrowHtml(cvr, cvrPrior) {
        const val = parseFloat(cvr) || 0;
        const prior = parseFloat(cvrPrior) || 0;
        const trend = temuCvrTrend(val, prior);
        const priorLabel = prior.toFixed(1) + '%';
        let icon = 'fa-minus';
        let color = '#ffc107';
        let tip = 'Flat vs CVR 60 ' + priorLabel;
        if (trend === 'down') {
            icon = 'fa-arrow-down';
            color = '#a00211';
            tip = val === 0 ? 'CVR 30 is 0 → Down' : 'Down vs CVR 60 ' + priorLabel;
        } else if (trend === 'up') {
            icon = 'fa-arrow-up';
            color = '#28a745';
            tip = 'Up vs CVR 60 ' + priorLabel;
        }
        return ' <span title="' + tip + '" style="vertical-align: middle;">'
            + '<i class="fas ' + icon + '" style="color: ' + color + '; font-size: 12px;"></i></span>';
    }

    // Same CVR% → CPN% slabs as /temu1-data (channel-pef-promo). Stored as temu_cvr_vs_cpn.
    const TEMU_CVR_CPN_URL = '{{ url("/channel-promo-pricing/temu/cvr-cpn") }}';
    const TEMU_CVR_CPN_DEFAULTS = [
        { key: '0.01-1', label: '0.01–1%', cpn: 9 },
        { key: '1-1.5', label: '1–1.5%', cpn: 8 },
        { key: '1.5-2', label: '1.5–2%', cpn: 7 },
        { key: '2-3', label: '2–3%', cpn: 6 },
        { key: '3-4', label: '3–4%', cpn: 5 },
        { key: '4-5', label: '4–5%', cpn: 4 },
        { key: '5-6', label: '5–6%', cpn: 3 },
        { key: '6-6.5', label: '6–6.5%', cpn: 2 },
        { key: '6.5-7', label: '6.5–7%', cpn: 1 },
        { key: 'gt-7', label: '> 7%', cpn: 0 },
    ];
    let temuCvrCpnRules = TEMU_CVR_CPN_DEFAULTS.map(function(r) { return Object.assign({}, r); });

    function temuCvrCpnCsrf() {
        return (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }

    function temuCvrSlabKey(cvr) {
        const n = Number(cvr);
        if (!isFinite(n) || n <= 0) return 'eq-0';
        if (n > 7) return 'gt-7';
        if (n >= 6.5) return '6.5-7';
        if (n >= 6) return '6-6.5';
        if (n >= 5) return '5-6';
        if (n >= 4) return '4-5';
        if (n >= 3) return '3-4';
        if (n >= 2) return '2-3';
        if (n >= 1.5) return '1.5-2';
        if (n >= 1) return '1-1.5';
        return '0.01-1';
    }

    function temuCpnForCvr(cvr) {
        const key = temuCvrSlabKey(cvr);
        const rule = temuCvrCpnRules.find(function(r) { return r.key === key; });
        if (!rule) return 0;
        const n = Number(rule.cpn);
        return isFinite(n) && n >= 0 ? n : 0;
    }

    /** INV = 0 or CVR = 0 → 0. Same as /temu1-data. */
    function temuCpnForRow(row) {
        if (!row || row.is_parent_summary) return 0;
        const inv = parseFloat(row.INV != null ? row.INV : row.inventory) || 0;
        const cvr = parseFloat(row.cvr_percent != null ? row.cvr_percent : row.cvr_30) || 0;
        if (!(inv > 0) || !(cvr > 0)) return 0;
        return temuCpnForCvr(cvr);
    }

    function temuRenderCvrCpnModalTable() {
        const $tb = $('#newtemuone-cvr-cpn-tbody').empty();
        temuCvrCpnRules.forEach(function(r, idx) {
            const cpn = isFinite(Number(r.cpn)) ? Number(r.cpn) : 0;
            $tb.append(
                '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                + '<td>' + String(r.label || r.key) + '</td>'
                + '<td class="text-end">'
                + '<input type="number" class="form-control form-control-sm newtemuone-cvr-cpn-input" '
                + 'min="0" step="0.1" value="' + cpn + '" data-idx="' + idx + '">'
                + '</td></tr>'
            );
        });
    }

    function temuReadCvrCpnRulesFromModal() {
        $('#newtemuone-cvr-cpn-tbody tr').each(function() {
            const key = String($(this).attr('data-key') || '');
            const val = parseFloat($(this).find('.newtemuone-cvr-cpn-input').val());
            const rule = temuCvrCpnRules.find(function(r) { return r.key === key; });
            if (!rule) return;
            rule.cpn = (isFinite(val) && val >= 0) ? val : 0;
        });
        return temuCvrCpnRules.map(function(r) {
            return { key: r.key, label: r.label, cpn: Number(r.cpn) || 0 };
        });
    }

    function temuCascadeCvrCpnFromInput(inputEl) {
        const $inputs = $('#newtemuone-cvr-cpn-tbody .newtemuone-cvr-cpn-input');
        const start = $inputs.index(inputEl);
        if (start < 0) return;
        const startVal = parseFloat($(inputEl).val());
        if (!isFinite(startVal)) return;
        $inputs.each(function(i) {
            if (i < start) return;
            const cpn = Math.max(0, startVal - (i - start));
            $(this).val(cpn);
            const key = String($(this).closest('tr').attr('data-key') || '');
            const rule = temuCvrCpnRules.find(function(r) { return r.key === key; });
            if (rule) rule.cpn = cpn;
        });
        if (table) {
            try { table.redraw(true); } catch (e) { /* ignore */ }
        }
    }

    function temuApplyCvrCpnRules(list) {
        if (!Array.isArray(list) || !list.length) return;
        temuCvrCpnRules = list
            .filter(function(r) { return r && r.key !== 'eq-0'; })
            .map(function(r) {
                const cpn = r.cpn != null ? r.cpn : r.disc;
                return { key: r.key, label: r.label, cpn: Number(cpn) || 0 };
            });
    }

    function temuLoadCvrCpnRules() {
        $('#newtemuone-cvr-cpn-status').text('Loading…');
        return $.ajax({
            url: TEMU_CVR_CPN_URL,
            method: 'GET',
            dataType: 'json',
        }).done(function(res) {
            if (res && Array.isArray(res.rules) && res.rules.length) {
                temuApplyCvrCpnRules(res.rules);
            }
            temuRenderCvrCpnModalTable();
            $('#newtemuone-cvr-cpn-status').text(res && res.is_default
                ? 'Using first-time defaults (0.01–1% → 9 … > 7% → 0, no 0% slab). Save Rule to store.'
                : 'Loaded saved CVR → CPN slabs (same as /temu1-data).');
            if (table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
        }).fail(function() {
            temuRenderCvrCpnModalTable();
            $('#newtemuone-cvr-cpn-status').text('Could not load saved rules — showing defaults.');
        });
    }

    function temuSaveCvrCpnRules() {
        const rules = temuReadCvrCpnRulesFromModal();
        const $btn = $('#newtemuone-cvr-cpn-save-btn');
        const html = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
        return $.ajax({
            url: TEMU_CVR_CPN_URL,
            method: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            headers: {
                'X-CSRF-TOKEN': temuCvrCpnCsrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            data: JSON.stringify({ rules: rules }),
        }).done(function(res) {
            if (res && Array.isArray(res.rules) && res.rules.length) {
                temuApplyCvrCpnRules(res.rules);
            }
            temuRenderCvrCpnModalTable();
            $('#newtemuone-cvr-cpn-status').text('Saved.');
            showToast('CVR → CPN rules saved', 'success');
            if (table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
        }).fail(function() {
            $('#newtemuone-cvr-cpn-status').text('Save failed. Slabs still apply on this page.');
            showToast('Could not save CVR → CPN rules', 'error');
        }).always(function() {
            $btn.prop('disabled', false).html(html);
        });
    }

    /** Band + hex for a metric. kind 'pft' = GPFT/SGPFT slabs, 'roi' = GROI/SGROI slabs. */
    function temuPercentBand(value, kind) {
        if (!window.MetricPctColors) return { band: '', color: '' };
        const band = kind === 'pft'
            ? MetricPctColors.gpftBand(value)
            : MetricPctColors.groiBand(value);
        const color = kind === 'pft'
            ? MetricPctColors.gpftColor(value)
            : MetricPctColors.groiColor(value);
        return { band: band || '', color: color || '' };
    }

    /** Colored text only. Yellow keeps a filled pill — yellow text is unreadable on white. */
    function temuPercentCell(value, kind, tip) {
        if (value == null || !isFinite(value)) return '<span style="color: #6c757d;">—</span>';
        const meta = temuPercentBand(value, kind);
        const label = Math.round(value) + '%';
        const titleAttr = ' title="' + String(tip).replace(/"/g, '&quot;') + '"';
        if (meta.band === 'yellow') {
            return '<span class="dil-percent-value yellow"' + titleAttr + '>' + label + '</span>';
        }
        return '<span style="color: ' + (meta.color || '#6c757d') + '; font-weight: 700;"' + titleAttr + '>'
            + label + '</span>';
    }
    window.temuDisplayedSprice = temuDisplayedSprice;
    window.temuSpriceCapResult = temuSpriceCapResult;
    window.temuDiscountedPrice = temuDiscountedPrice;

    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;

        const toast = document.createElement('div');
        toast.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type === 'success' ? 'success' : 'info'} border-0`;
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `
            <div class="d-flex">
                <div class="toast-body">${message}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>
        `;
        toastContainer.appendChild(toast);
        const bsToast = new bootstrap.Toast(toast);
        bsToast.show();
        toast.addEventListener('hidden.bs.toast', () => toast.remove());
    }

    function temuLmpRecovery(price) {
        const p = parseFloat(price);
        if (!(p > 0)) return null;
        if (p <= 27) return +((p * 0.85) + 2.99).toFixed(2);
        return +(p * 0.85).toFixed(2);
    }

    function temuLmpEntryEffective(entry) {
        if (!entry || entry.ignored) return null;
        const base = parseFloat(entry.price);
        if (!(base > 0)) return null;
        const dRaw = parseFloat(entry.delivery);
        let delivery = (isFinite(dRaw) && dRaw > 0) ? dRaw : 0;
        if (delivery <= 0 && base < 27) delivery = 2.99;
        return { raw: +(base + delivery).toFixed(2) };
    }

    let lmpModalSku = '';
    let lmpSaveTimer = null;
    let lmpSaveInFlight = false;
    let lmpSaveQueued = false;

    function openLmpModal(sku, entries) {
        lmpModalSku = sku || '';
        document.getElementById('lmpModalSku').textContent = lmpModalSku;
        $('#lmpNewPrice').val('');
        $('#lmpNewDelivery').val('');
        $('#lmpNewLink').val('');
        const tbody = $('#lmpEntriesContainer');
        tbody.empty();
        (Array.isArray(entries) ? entries : []).forEach(function(entry) {
            appendLmpTableRow(
                tbody,
                entry.price !== undefined && entry.price !== null ? entry.price : '',
                entry.delivery !== undefined && entry.delivery !== null ? entry.delivery : '',
                entry.link || '',
                !!entry.ignored,
                entry.source_sku || ''
            );
        });
        updateLmpLowestHighlight();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('lmpModal')).show();
    }

    function getLmpRowEffectivePrice(tr) {
        const num = parseFloat($(tr).find('.lmp-price').val());
        if (isNaN(num)) return null;
        let delivery = parseFloat($(tr).find('.lmp-delivery').val());
        if (isNaN(delivery) || delivery < 0) delivery = 0;
        if (delivery <= 0 && num < 27) delivery = 2.99;
        return num + delivery;
    }

    function appendLmpTableRow(tbody, price, delivery, link, ignored, sourceSku) {
        const tr = $('<tr class="lmp-entry-row">' +
            '<td class="lmp-num text-center align-middle"></td>' +
            '<td class="align-middle"><div class="lmp-cell-flex">' +
            '<input type="number" step="0.01" min="0" class="form-control form-control-sm lmp-price border-0 bg-transparent" placeholder="Price">' +
            '<span class="lmp-lowest-badge"></span></div></td>' +
            '<td class="align-middle"><input type="number" step="0.01" min="0" class="form-control form-control-sm lmp-delivery border-0 bg-transparent" placeholder="0.00"></td>' +
            '<td class="align-middle text-center"><span class="lmp-price-d text-muted">—</span></td>' +
            '<td class="align-middle"><div class="lmp-cell-flex">' +
            '<input type="text" class="form-control form-control-sm lmp-link border-0 bg-transparent" placeholder="https://...">' +
            '<a href="#" class="btn btn-sm btn-outline-primary lmp-open-link" target="_blank" rel="noopener" title="Open link"><i class="fas fa-external-link-alt"></i></a></div></td>' +
            '<td class="align-middle text-center"><input type="checkbox" class="form-check-input lmp-ignore-cb" title="Ignore for L1"></td>' +
            '<td class="align-middle"><button type="button" class="btn btn-sm btn-outline-danger lmp-remove-row" title="Remove"><i class="fas fa-trash-alt"></i></button></td></tr>');
        tr.find('.lmp-price').val(price !== '' && price != null ? price : '');
        tr.find('.lmp-delivery').val(delivery !== '' && delivery != null ? delivery : '');
        tr.find('.lmp-link').val(link || '');
        tr.data('source-sku', sourceSku || lmpModalSku || '');
        tr.data('ignored', ignored ? 1 : 0);
        if (ignored) {
            tr.addClass('lmp-ignored-row');
            tr.find('.lmp-ignore-cb').prop('checked', true);
        }
        tbody.append(tr);
        updateLmpPriceD(tr);
        renumberLmpRows();
    }

    function updateLmpPriceD(tr) {
        const total = getLmpRowEffectivePrice(tr);
        const $el = $(tr).find('.lmp-price-d');
        if (total === null) $el.text('—').addClass('text-muted');
        else $el.text('$' + Number(total).toFixed(2)).removeClass('text-muted');
    }

    function renumberLmpRows() {
        $('#lmpEntriesContainer .lmp-entry-row').each(function(i) {
            $(this).find('.lmp-num').text(i + 1);
        });
    }

    function updateLmpLowestHighlight() {
        let minVal = null;
        let minTr = null;
        $('#lmpEntriesContainer .lmp-entry-row').each(function() {
            const tr = $(this);
            tr.removeClass('lmp-lowest-row');
            tr.find('.lmp-lowest-badge').empty();
            if (tr.hasClass('lmp-ignored-row') || tr.data('ignored') == 1) return;
            const total = getLmpRowEffectivePrice(tr);
            if (total === null) return;
            if (minVal === null || total < minVal) {
                minVal = total;
                minTr = tr;
            }
        });
        if (minTr) {
            minTr.addClass('lmp-lowest-row');
            minTr.find('.lmp-lowest-badge').html(' <span class="badge bg-info">LOWEST</span>');
        }
    }

    function collectLmpModalEntries() {
        const entries = [];
        $('#lmpEntriesContainer .lmp-entry-row').each(function() {
            const $tr = $(this);
            const price = $tr.find('.lmp-price').val();
            const delivery = $tr.find('.lmp-delivery').val();
            const link = $tr.find('.lmp-link').val();
            if (!price && !link && !delivery) return;
            const deliveryNum = delivery !== '' && delivery != null ? parseFloat(delivery) : 0;
            entries.push({
                price: price ? parseFloat(price) : null,
                delivery: (!isNaN(deliveryNum) && deliveryNum > 0) ? deliveryNum : 0,
                link: link ? String(link).trim() : null,
                ignored: $tr.hasClass('lmp-ignored-row') || $tr.data('ignored') == 1,
                source_sku: $tr.data('source-sku') || lmpModalSku
            });
        });
        return entries;
    }

    function syncLmpModalToTable(entries) {
        if (!table || !lmpModalSku) return;
        // A new LMP changes this SKU's cap, so the memoized value is no longer valid.
        temuClearCapMemo();
        let best = null;
        (entries || []).forEach(function(e) {
            const meta = temuLmpEntryEffective(e);
            if (!meta) return;
            if (!best || meta.raw < best.raw) best = meta;
        });
        const raw = best ? best.raw : null;
        const recovery = raw != null ? temuLmpRecovery(raw) : null;
        let lowestLink = null;
        (entries || []).forEach(function(e) {
            const meta = temuLmpEntryEffective(e);
            if (meta && raw != null && +Number(meta.raw).toFixed(2) === +Number(raw).toFixed(2) && !lowestLink) {
                lowestLink = e.link || null;
            }
        });
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            const sku = String(d.sku || d['(Child) sku'] || '');
            if (sku !== String(lmpModalSku)) return;
            const next = {
                lmp_entries: entries,
                lmp_raw: raw,
                lmp: recovery,
                lmp_link: lowestLink,
                nto_use_saved: false
            };
            const cap = typeof temuSpriceCapCompute === 'function'
                ? temuSpriceCapCompute(Object.assign({}, d, next))
                : null;
            if (cap && cap.sprice > 0) {
                next.sprice = cap.sprice;
                next.SPRICE = cap.sprice;
                next.sprice_labels = [];
                next.sprice_lmp_alert = cap.lmpAlert;
                next.s_base_price = temuSBaseFromSprice(cap.sprice) || null;
                next.s_r_price = temuSRPriceFromSprice(cap.sprice) || null;
                const merged = Object.assign({}, d, next);
                const sgpft = temuSgpftPercent(merged);
                const sroi = temuSroiPercent(merged);
                const sgroi = temuSgroiPercent(merged);
                const snpft = temuSnpftPercent(merged);
                const snroi = temuSnroiPercent(merged);
                next.sgpft_percent = sgpft != null ? +sgpft.toFixed(2) : null;
                next.sroi_percent = sroi != null ? +sroi.toFixed(2) : null;
                next.sgroi_percent = sgroi != null ? +sgroi.toFixed(2) : null;
                next.snpft_percent = snpft != null ? +snpft.toFixed(2) : null;
                next.snroi_percent = snroi != null ? +snroi.toFixed(2) : null;
            }
            row.update(next);
            row.reformat();
        });
        if (typeof updateSummary === 'function') updateSummary();
    }

    function saveLmpEntriesNow() {
        if (!lmpModalSku) return;
        if (lmpSaveInFlight) {
            lmpSaveQueued = true;
            return;
        }
        const entries = collectLmpModalEntries();
        lmpSaveInFlight = true;
        $.ajax({
            url: '{{ route("temu.lmp.save") }}',
            method: 'POST',
            contentType: 'application/json',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            data: JSON.stringify({
                sku: lmpModalSku,
                lmp_entries: entries
            }),
            success: function(response) {
                if (response && response.success) {
                    syncLmpModalToTable(entries);
                } else {
                    showToast((response && (response.message || response.error)) || 'Failed to save LMP', 'error');
                }
            },
            error: function(xhr) {
                const msg = (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) || 'Failed to save LMP';
                showToast(msg, 'error');
            },
            complete: function() {
                lmpSaveInFlight = false;
                if (lmpSaveQueued) {
                    lmpSaveQueued = false;
                    saveLmpEntriesNow();
                }
            }
        });
    }

    function scheduleLmpAutosave() {
        clearTimeout(lmpSaveTimer);
        lmpSaveTimer = setTimeout(saveLmpEntriesNow, 400);
    }

    function openNewTemuoneEditLinksModal(row) {
        newTemuoneEditLinksRow = row;
        const d = row.getData();
        const sku = d['(Child) sku'] || d.sku || '';
        document.getElementById('newTemuoneEditLinksSku').textContent = sku;
        document.getElementById('newTemuoneSellerLinkInput').value = d['S Link'] || '';
        document.getElementById('newTemuoneBuyerLinkInput').value = d['B Link'] || '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('newTemuoneEditLinksModal')).show();
    }

    let blueTriangleFilterActive = false;
    let zeroSoldFilterActive = false;
    let moreSoldFilterActive = false;
    let priceLt80LmpFilterActive = false;
    let missingLmpFilterActive = false;
    let lmpAlertFilterActive = false;
    let priceAlertFilterActive = false;

    // Same LMP basis /temu2-decrease passes in: lmp is the recovery price, lmp_raw the landed one.
    function temuBadgeLmpValue(row) {
        return parseFloat(row && (row.lmp_price || row.lmp || row.LMP)) || 0;
    }

    function temuLmpEntryIgnored(entry) {
        if (!entry) return false;
        const v = entry.ignored;
        if (v === true || v === 1 || v === '1') return true;
        if (typeof v === 'string') {
            return ['true', 'yes', 'on'].indexOf(v.toLowerCase().trim()) !== -1;
        }
        return false;
    }

    function temuHasLmp(row) {
        if (!row || row.is_parent_summary) return false;
        if (Array.isArray(row.lmp_entries) && row.lmp_entries.length) {
            for (let i = 0; i < row.lmp_entries.length; i++) {
                const e = row.lmp_entries[i] || {};
                if (temuLmpEntryIgnored(e)) continue;
                const p = parseFloat(e.total_price != null ? e.total_price : (e.price != null ? e.price : e.lmp));
                if (isFinite(p) && p > 0) return true;
            }
            return false;
        }
        const raw = parseFloat(row.lmp_raw != null ? row.lmp_raw : (row.lmp_price != null ? row.lmp_price : row.lmp));
        return isFinite(raw) && raw > 0;
    }

    function temuIsMissingLmp(row) {
        if (!row || row.is_parent_summary) return false;
        if (!((parseFloat(row.INV) || 0) > 0)) return false;
        return !temuHasLmp(row);
    }

    function temuHasPriceLt80Lmp(row) {
        return !!(window.PriceLt80LmpBadge
            && PriceLt80LmpBadge.hasPurpleTriangle(row, 'temu_price'));
    }

    /** Red alert: a child SKU with INV > 0 whose S PRC reached LMP, so it lands on LMP × 0.98 (the red triangle on S PRC). */
    function temuHasLmpAlert(row) {
        if (!row || row.is_parent_summary) return false;
        if (!((parseFloat(row.INV) || 0) > 0)) return false;
        return !!temuSpriceCellModel(row).lmpAlert;
    }

    function temuLiveListingPrice(row) {
        const t = parseFloat(row && row.temu_price);
        if (isFinite(t) && t > 0) return t;
        const r = parseFloat(row && row.t_price);
        return (isFinite(r) && r > 0) ? r : 0;
    }

    /**
     * Blue triangle: the base we push (S Base Prc) is not the base Temu holds (Promo Base Prc). Same test as the blue
     * triangles in the two base cells, the S PRC cell and the newtemuone:push-blue-prices job (S Base ≠ live Temu base).
     * Comparing S PRC with Price flagged SKUs whose bases already matched, because S PRC → base rounds to the cent
     * and Price → S PRC cannot be exact for every S PRC.
     */
    function temuHasBlueTriangle(row) {
        if (!row || row.is_parent_summary) return false;
        return ntoBaseMismatch(row);
    }

    /**
     * A blue-triangle SKU the push can still act on. The badge / filter count every blue triangle; the Auto push queue
     * leaves out the ones that must not be sent again:
     *  - S Base Prc is already pushed (or being pushed): Temu only shows the new base a few days later;
     *  - the push is blocked by the negative-SNROI guard.
     * Failed rows stay in so they retry.
     */
    function temuBluePushReason(row) {
        if (!temuHasBlueTriangle(row)) return '';
        if (typeof ntoRowPushState === 'function') {
            const st = ntoRowPushState(row);
            if (st === 'pushed' || st === 'pushing') return 'pushed';
            // Temu refused the last try (still reviewing the previous change, or an error): hold it, do not re-send now.
            // It is retried on the next page load after the hold window, and by the 10-minute server job.
            if (st === 'error') return 'hold';
        }
        if (row && row.nto_push_hold) return 'hold';
        if (typeof ntoRowPushPrice === 'function') {
            const pushPrc = ntoRowPushPrice(row);
            if (pushPrc > 0) {
                const liveBase = parseFloat(row && row.base_price) || 0;
                if (liveBase > 0 && Math.round(pushPrc * 100) === Math.round(liveBase * 100)) return 'same';
                if (ntoRowNegSnroiBlocked(row, pushPrc)) return 'neg';
            }
        }
        return 'push';
    }
    function temuNeedsBluePush(row) {
        return temuBluePushReason(row) === 'push';
    }
    window.temuHasBlueTriangle = temuHasBlueTriangle;
    window.temuNeedsBluePush = temuNeedsBluePush;

    // New Temu One pushes every SKU, negative SNROI included (NegativeSnroiPushGuard is off for it).
    const NTO_IGNORE_NEG_SNROI = false;
    /**
     * Same test as NegativeSnroiPushGuard::shouldSkipTemuPromoBase(): promo price = base (+ $2.99 when base ≤ $27.01),
     * SNPFT = promo price × 0.95 − Ship − LP − Std Prc × Ads%. Negative SNROI is never pushed.
     */
    function ntoRowNegSnroiBlocked(row, basePrc) {
        if (!NTO_IGNORE_NEG_SNROI) return false;
        const base = parseFloat(basePrc) || 0;
        const lp = parseFloat(row && row.lp) || 0;
        if (!(base > 0) || !(lp > 0)) return false;
        const ship = parseFloat(row && row.temu_ship) || 0;
        const promo = base <= 27.01 ? base + 2.99 : base;
        const stdRaw = typeof ntoRowSpriceStart === 'function' ? ntoRowSpriceStart(row) : null;
        const std = stdRaw > 0 ? stdRaw : promo;
        const ads = (typeof temuAdsPercentForNet === 'function' ? temuAdsPercentForNet() : 0) / 100;
        return (((promo * 0.95) - ship - lp - (std * ads)) / lp) * 100 < 0;
    }
    window.ntoRowNegSnroiBlocked = ntoRowNegSnroiBlocked;

    const NTO_PUSH_SPRICE_URL = '/channel-push-sprice/newtemuone';
    const NTO_PUSH_SPRICE_LIVE = @json(!empty($newtemuonePushSpriceLive));
    let ntoPageReloadPushEnabled = @json(!empty($newtemuonePageReloadPushEnabled));
    let ntoPushSpricePollTimer = null;
    let ntoPushSpriceExpecting = false;
    let ntoPushSpriceLastToastKey = '';

    function ntoPushCsrf() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }
    // Auto push switch: when ON the page queues blue-triangle S Base Prc pushes on load / when flipped on.
    // When OFF only manual actions (Push buttons, Dil Save & push) queue a push.
    function ntoPageReloadPushAllowed() {
        return ntoPageReloadPushEnabled === true;
    }
    function syncNtoReloadPushSwitchUi() {
        const on = ntoPageReloadPushAllowed();
        const $wrap = $('#nto-reload-push-wrap');
        const $sw = $('#nto-reload-push-switch');
        $wrap.toggleClass('is-off', !on);
        $('#nto-reload-push-label').text(on ? 'On' : 'Off');
        if ($sw.length && $sw.prop('checked') !== on) $sw.prop('checked', on);
    }
    function saveNtoPageReloadPush(enabled) {
        ntoPageReloadPushEnabled = !!enabled;
        syncNtoReloadPushSwitchUi();
        return $.ajax({
            url: '/channel-promo-pricing/newtemuone/page-reload-push',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
            data: { _token: ntoPushCsrf(), enabled: enabled ? 1 : 0 },
        });
    }
    function setNtoPushSpriceProgress(opts) {
        opts = opts || {};
        const $pill = $('#nto-reload-push-progress');
        if (!$pill.length) return;
        const total = Number(opts.total) || 0;
        const done = Number(opts.done) || 0;
        const ok = Number(opts.ok) || 0;
        const fail = Number(opts.fail) || 0;
        const active = !!opts.active;
        const pct = (opts.pct != null)
            ? Math.min(100, Number(opts.pct) || 0)
            : (total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0);
        const finished = !active && total > 0 && (done >= total || pct >= 100);

        $pill.toggleClass('is-busy', !!active);
        $pill.toggleClass('is-done', !!(finished || (!active && pct >= 100)));
        $pill.toggleClass('is-fail', fail > 0);
        $('#nto-reload-push-progress-pct').text(pct + '%');
        $('#nto-reload-push-progress-bar').css('width', pct + '%');

        let msg = opts.msg || '';
        if (!msg && total) {
            msg = done + '/' + total + ' SKUs · ' + ok + ' ok'
                + (fail ? (' · ' + fail + ' failed') : '');
        }
        $('#nto-reload-push-progress-msg').text(msg || 'Ready');

        if (finished) {
            clearTimeout(setNtoPushSpriceProgress._hideTimer);
            setNtoPushSpriceProgress._hideTimer = setTimeout(function() {
                if (!$pill.hasClass('is-done')) return;
                $pill.removeClass('is-busy is-done is-fail');
                $('#nto-reload-push-progress-bar').css('width', '0%');
                $('#nto-reload-push-progress-pct').text('0%');
                $('#nto-reload-push-progress-msg').text('Ready');
            }, 8000);
        }
    }
    @include('partials.temu-rule-hover', ['temuRuleHoverKind' => 'temu3'])
    @include('partials.channel-clearance-badge', ['chClrPart' => 'script'])
    function ntoRowSku(d) {
        return String((d && (d['(Child) sku'] || d.SKU || d.sku)) || '').trim();
    }
    /** PM = Sum disc of the row (child SKUs with stock only). */
    function ntoRowPm(d) {
        if (!d || d.is_parent_summary) return 0;
        return ntoMemo(d, 'pm', function() {
            const sku = ntoRowSku(d);
            if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return 0;
            if (typeof chStdSumDisc !== 'function') return 0;
            const n = Number(chStdSumDisc(d)) || 0;
            return n > 0 ? +n.toFixed(2) : 0;
        });
    }
    /** Disc $ = Std Price × Disc % (Disc % = Sum disc = PM). */
    function ntoRowDiscAmt(d) {
        const pm = ntoRowPm(d);
        const std = parseFloat(d && d.STANDARD_PRICE) || 0;
        if (!(pm > 0) || !(std > 0)) return 0;
        return +(std * pm / 100).toFixed(2);
    }
    /** 12% $ = Temu Price × 12%. */
    function ntoRowTwelvePct(d) {
        const t = parseFloat(d && d.t_price) || 0;
        return t > 0 ? +(t * 0.12).toFixed(2) : 0;
    }
    /** Price After Discount = Std Price − 12% $ − Disc $. Child SKUs with a Std Price only. */
    function ntoRowPriceAfterDisc(d) {
        if (!d || d.is_parent_summary) return null;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return null;
        const std = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
        if (!(std > 0)) return null;
        return +(std - ntoRowTwelvePct(d) - ntoRowDiscAmt(d)).toFixed(2);
    }
    /** Ship Disc = $2.99 when Price After Discount is $30 or less, otherwise 0. */
    function ntoRowShipDisc(d) {
        const p = ntoRowPriceAfterDisc(d);
        if (p == null) return null;
        return p <= 30 ? 2.99 : 0;
    }
    /** Promo Base Prc = the base price Temu holds on its server (last pull). Never calculated; null when not pulled. */
    function temuServerBasePrc(d) {
        if (!d || d.is_parent_summary) return null;
        const n = parseFloat(d.base_price);
        return (isFinite(n) && n > 0) ? +n.toFixed(2) : null;
    }
    /** Std Prc for the S breakup. Same STANDARD_PRICE as the Std Price column. */
    function ntoRowSpriceStart(d) {
        if (!d || d.is_parent_summary) return null;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return null;
        const std = temuParseMoney(d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price);
        return std > 0 ? +Number(std).toFixed(2) : null;
    }
    /** The Sprc Dil switch is ON: S PRC comes from the Sprc Dil Target SNROI, not from Std prc vs dil. */
    function ntoDilRuleOn() {
        return typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil';
    }
    /**
     * A SKU under clearance (Inv days clearance = YES): only the Clearance Target NROI% (last row of the Sprc Dil modal) prices it,
     * in Std prc vs dil and Sprc Dil alike. No slab, CVR, Diff, discount or LMP rule applies. The shared hover reads this flag.
     */
    window.NTO_CLEARANCE_NROI_PRICED = true;
    function ntoIsClearance(d) {
        return !!d && !d.is_parent_summary && typeof window.chStdIsClearance === 'function' && !!window.chStdIsClearance(d);
    }
    /** Diff rule (same as eBay 1): Diff = (Std Prc − Price) / Price above 20% adds +10 to the Target SNROI. Price = Temu Price. */
    window.ebayDiffStdPrice = function(d) { return (typeof ntoRowSpriceStart === 'function' ? ntoRowSpriceStart(d) : null) || parseFloat(d && d.STANDARD_PRICE) || 0; };
    window.ebayDiffLivePrice = function(d) { return parseFloat(d && d.t_price) || 0; };
    /** The Diff rule setting saved in the Sprc Dil modal (default: above 20% adds +10). */
    function ntoDiffCfgNow() {
        const c = (typeof window.ebayDiffAdjCfg === 'function') ? window.ebayDiffAdjCfg() : null;
        return { gt_pct: c && isFinite(Number(c.gt_pct)) ? Number(c.gt_pct) : 20, points: c && isFinite(Number(c.points)) ? Number(c.points) : 10 };
    }
    /** Std Diff % = (Std Prc - Temu Price) / Temu Price x 100, same as /amazon-tabulator-view. null when either is missing or on a parent row. */
    function ntoStdPrcDiffPct(d) {
        if (!d || (typeof chPromoIsChildRow === 'function' && !chPromoIsChildRow(d))) return null;
        const std = window.ebayDiffStdPrice(d);
        const price = window.ebayDiffLivePrice(d);
        if (!(std > 0) || !(price > 0)) return null;
        return ((std - price) / price) * 100;
    }
    /** Std Diff cell: pink above the Sprc Dil Diff threshold (default 20%), red < -5%, else green. Styles the cell element itself. */
    function ntoRenderStdPrcDiff(el, d) {
        const pct = ntoStdPrcDiffPct(d);
        let html = '';
        let bg = '';
        let color = '';
        if (pct !== null) {
            if (pct > ntoDiffCfgNow().gt_pct) { bg = '#ffb6d9'; color = '#000'; }
            else if (pct < -5) { bg = '#dc3545'; color = '#fff'; }
            else { bg = '#28a745'; color = '#fff'; }
            html = '<span style="font-weight:600;">' + pct.toFixed(1) + '%</span>';
        }
        if (el) {
            el.style.backgroundColor = bg;
            el.style.color = color;
        }
        return html;
    }
    /** Only a supplier observation can confirm the base; never reverse a rounded display price. */
    function ntoRowPromoBasePrc(d) {
        if (!d || d.is_parent_summary) return null;
        const sku = ntoRowSku(d);
        if (!sku || sku.toUpperCase().indexOf('PARENT') === 0) return null;
        return temuServerBasePrc(d);
    }
    function ntoPromoBaseIsServer(d) {
        return temuServerBasePrc(d) != null;
    }
    /**
     * S Base Prc = S R prc, where S R prc = S PRC × 0.88; when S R prc is under $30 it is S R prc − $2.99.
     * Same as /temu3-decrease (temu2SBasePrcFromRow) and TemuShopifySalesService::newTemuoneSBasePrice().
     */
    function ntoRowSBasePrc(d) {
        if (!d || d.is_parent_summary) return null;
        return ntoMemo(d, 'sBase', function() {
            const sprice = temuDisplayedSprice(d);
            return sprice > 0 ? (temuSBaseFromSprice(sprice) || null) : null;
        });
    }
    /** Price the Push column sends: the S Base Prc cell. */
    function ntoRowPushPrice(d) {
        const n = ntoRowSBasePrc(d);
        return (n != null && n > 0) ? n : 0;
    }
    // Keep the displayed retail price with its supplier base all the way through the queue.
    const ntoPaintedSprice = new WeakMap();
    const ntoCheckedTargets = new WeakMap();
    function ntoPushItem(d, price) {
        const sprice = temuDisplayedSprice(d);
        if ((ntoPaintedSprice.has(d) && !ntoMoneyEq(ntoPaintedSprice.get(d), sprice))
            || !ntoMoneyEq(temuSBaseFromSprice(sprice), price)) return null;
        return { sku: ntoRowSku(d), price, sprice };
    }
    function ntoMoneyEq(a, b) {
        return Math.round((Number(a) || 0) * 100) === Math.round((Number(b) || 0) * 100);
    }
    /**
     * S Base Prc and Promo Base Prc are both shown but differ: the base we want on Temu is not the base Temu shows.
     * Both cells show a blue triangle (see ntoPaintBaseMismatch).
     */
    function ntoBaseMismatch(d) {
        if (!d || d.is_parent_summary) return false;
        const sBase = ntoRowSBasePrc(d);
        const promo = ntoRowPromoBasePrc(d);
        if (!(sBase > 0) || !(promo > 0)) return false;
        return !ntoMoneyEq(sBase, promo);
    }
    /** Blue triangle shown next to the price in both base cells when S Base Prc and Promo Base Prc differ. */
    const NTO_BASE_MISMATCH_TRI = '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:11px;margin-left:4px;"></i>';
    /** Returns whether this row is a mismatch and clears any cell fill (the alert is the blue triangle, not a background). */
    function ntoPaintBaseMismatch(cell, d) {
        const el = cell && cell.getElement ? cell.getElement() : null;
        if (!el) return false;
        const bad = ntoBaseMismatch(d);
        // Reset any earlier fill: the alert is the blue triangle only, the cell background stays plain.
        el.style.backgroundColor = '';
        el.style.color = '';
        return bad;
    }
    function ntoRowPushState(d) {
        if (!d || d.is_parent_summary) return '';
        const queued = String(d.nto_push_status || '');
        if (queued === 'pushing') return 'pushing';
        if (queued === 'error') return 'error';
        const sBase = ntoRowPushPrice(d);
        const pushed = parseFloat(d.nto_pushed_base);
        if (sBase > 0 && pushed > 0 && ntoMoneyEq(sBase, pushed)) return 'pushed';
        return '';
    }
    function ntoPushCellHtml(d) {
        const sBase = ntoRowPushPrice(d);
        if (!(sBase > 0)) return '';
        const sku = ntoRowSku(d);
        const esc = String(sku).replace(/"/g, '&quot;');
        const state = ntoRowPushState(d);
        if (state === 'pushing') {
            return '<i class="fas fa-spinner fa-spin" style="color:#ffc107;" title="Pushing S Base Prc $'
                + sBase.toFixed(2) + '…"></i>';
        }
        if (state === 'pushed') {
            const when = d.nto_pushed_at ? String(d.nto_pushed_at) : '';
            const confirmed = ntoMoneyEq(ntoRowPromoBasePrc(d), sBase);
            const tip = (confirmed ? 'Confirmed' : 'Submitted, awaiting confirmation') + ' S Base Prc $' + sBase.toFixed(2)
                + (when ? ' at ' + when : '');
            // "Pushed" only means our call was accepted, Temu may not have applied it. So the tick stays clickable
            // to push the same price again (spinner + progress bar run like any other push).
            return '<button type="button" class="nto-push-single-btn" data-sku="' + esc
                + '" data-price="' + sBase + '" title="' + (tip + ' — click to push again').replace(/"/g, '&quot;') + '">'
                + (confirmed ? '<i class="fa-solid fa-check-double nto-push-ok"></i>'
                    : '<i class="fa-regular fa-clock text-warning"></i>') + '</button>';
        }
        if (state === 'error') {
            return '<button type="button" class="nto-push-single-btn" data-sku="' + esc
                + '" data-price="' + sBase + '" title="Push failed — click to retry">'
                + '<i class="fas fa-times nto-push-fail"></i></button>';
        }
        return '<button type="button" class="nto-push-single-btn" data-sku="' + esc
            + '" data-price="' + sBase + '" title="Push S Base Prc $' + sBase.toFixed(2)
            + ' — or all checked SKUs"><i class="fas fa-upload"></i></button>';
    }
    function ntoPatchPushRows(skus, patch) {
        if (!table || typeof table.getRows !== 'function' || !skus || !skus.length) return;
        const want = {};
        skus.forEach(function(sku) { want[String(sku).toUpperCase()] = true; });
        const hits = table.getRows().filter(function(row) {
            return want[ntoRowSku(row.getData() || {}).toUpperCase()];
        });
        if (!hits.length) return;
        // A single click repaints its own row right away; only big batches need the redraw blocked.
        const blocked = hits.length > 10 && typeof table.blockRedraw === 'function';
        if (blocked) table.blockRedraw();
        try {
            hits.forEach(function(row) {
                row.update(patch);
                try { row.reformat(); } catch (e) { /* ignore */ }
            });
        } finally {
            if (blocked) table.restoreRedraw();
        }
    }
    function ntoApplyPushTaskResults(tasks) {
        if (!table || typeof table.getRows !== 'function' || !Array.isArray(tasks)) return;
        const bySku = {};
        tasks.forEach(function(task) {
            const sku = String((task && task.sku) || '').trim();
            if (sku) bySku[sku.toUpperCase()] = task;
        });
        const changed = [];
        table.getRows().forEach(function(row) {
            const d = row.getData() || {};
            const task = bySku[ntoRowSku(d).toUpperCase()];
            if (!task) return;
            const st = String(task.status || '');
            const price = parseFloat(task.price) || 0;
            const next = {};
            if ((st === 'ok' || st === 'pushed') && String(task.message || '') === 'negative SNROI') {
                // Skipped by the negative-SNROI guard: nothing was sent, so it is not "pushed". Remember it so the
                // blue-badge queue does not keep re-adding it.
                window._ntoNegSkip = window._ntoNegSkip || {};
                window._ntoNegSkip[ntoRowSku(d).toUpperCase() + '|' + price.toFixed(2)] = true;
            } else if ((st === 'ok' || st === 'pushed') && String(task.message || '') === 'waiting for Temu review') {
                // Temu is still reviewing the previous price change: nothing was sent, so it is not "pushed". Hold it.
                next.nto_push_hold = 'pending_review';
                next.nto_push_status = '';
            } else if (st === 'ok' || st === 'pushed') {
                next.nto_push_status = 'pushed';
                next.nto_push_hold = null;
                if (price > 0) next.nto_pushed_base = +price.toFixed(2);
                next.nto_pushed_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
            } else if (st === 'pushing') {
                next.nto_push_status = 'pushing';
            } else if (st === 'failed' || st === 'error') {
                next.nto_push_status = 'error';
            }
            if (!Object.keys(next).length) return;
            // The status poll re-sends every task every 1.5s. Skip rows that already show this result, otherwise
            // hundreds of rows are rewritten and repainted on every poll.
            const same = String(d.nto_push_status || '') === next.nto_push_status
                && (next.nto_push_hold === undefined || (d.nto_push_hold || null) === next.nto_push_hold)
                && (next.nto_pushed_base == null || ntoMoneyEq(d.nto_pushed_base, next.nto_pushed_base));
            if (same) return;
            changed.push({ row: row, next: next });
        });
        if (!changed.length) return;
        const blocked = changed.length > 10 && typeof table.blockRedraw === 'function';
        if (blocked) table.blockRedraw();
        try {
            changed.forEach(function(item) {
                item.row.update(item.next);
                try { item.row.reformat(); } catch (e) { /* ignore */ }
            });
        } finally {
            if (blocked) table.restoreRedraw();
        }
    }
    function collectNtoPushItemsFromRows(rows) {
        const seen = {};
        const items = [];
        (rows || []).forEach(function(d) {
            if (!d) return;
            const sku = ntoRowSku(d);
            const key = sku.toUpperCase();
            if (!sku || seen[key] || key.indexOf('PARENT') === 0) return;
            const base = ntoRowPushPrice(d);
            if (!(base > 0)) return;
            seen[key] = true;
            items.push(ntoPushItem(d, base));
        });
        return items;
    }
    function collectNtoSelectedPushItems() {
        if (typeof table === 'undefined' || !table || typeof table.getSelectedData !== 'function') return [];
        temuClearCapMemo(); // what gets pushed must come from fresh numbers
        return collectNtoPushItemsFromRows(table.getSelectedData() || []);
    }
    function collectNtoReloadPushItems(manual = false) {
        temuClearCapMemo(); // what gets pushed must come from fresh numbers
        const seen = {};
        const items = [];
        function consider(d) {
            if (!d) return;
            const sku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
            const key = sku.toUpperCase();
            if (!sku || seen[key] || key.indexOf('PARENT') === 0) return;
            if (!temuNeedsBluePush(d)) return;
            const base = ntoRowPushPrice(d);
            if (!(base > 0)) return;
            // A new observation can affect the pricing rule. A readback must not trigger a second price change.
            if (!manual && ntoMoneyEq(ntoCheckedTargets.get(d), base)) return;
            if (window._ntoNegSkip && window._ntoNegSkip[key + '|' + (+base).toFixed(2)]) return;
            seen[key] = true;
            items.push(ntoPushItem(d, base));
        }
        if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
            table.getRows().forEach(function(row) {
                consider(row.getData());
            });
        }
        return items;
    }
    function stopNtoPushSpricePoll() {
        if (ntoPushSpricePollTimer) {
            clearInterval(ntoPushSpricePollTimer);
            ntoPushSpricePollTimer = null;
        }
    }
    // Temu accepts changes for review. Only a supplier-price read can clear the blue triangle.
    async function ntoCheckSubmittedBases(tasks, jobKey) {
        const submitted = new Map();
        for (const task of tasks) {
            if (task.status === 'ok' && task.message === 'pushed') submitted.set(task.sku.toUpperCase(), task.price);
        }
        const skus = [...submitted.keys()];
        if (!skus.length) return;
        const rows = new Map(table.getRows().map(row => [ntoRowSku(row.getData()).toUpperCase(), row]));
        let matched = 0;
        for (let i = 0; i < skus.length; i += 20) {
            if (jobKey !== ntoPushSpriceLastToastKey) return;
            try {
                const resp = await $.ajax({
                    url: '/temu/pull-price', method: 'POST', timeout: 60000,
                    headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
                    contentType: 'application/json', data: JSON.stringify({ skus: skus.slice(i, i + 20) }),
                });
                if (jobKey !== ntoPushSpriceLastToastKey) return;
                for (const result of resp.results || []) {
                    const key = String(result.sku).toUpperCase();
                    const row = rows.get(key);
                    const base = Number(result.base_price);
                    if (!row || !result.success || !(base > 0)) continue;
                    const d = row.getData();
                    if (d.nto_push_status === 'pushing') continue;
                    const price = ntoRecomPriceFromBase(base);
                    if (ntoMoneyEq(base, submitted.get(key))) matched++;
                    await row.update({ base_price: base, t_price: price, temu_price: price });
                    const updated = row.getData();
                    temuCapMemo.delete(updated['(Child) sku'] || updated.sku);
                    ntoDerivedMemo.delete(updated);
                    ntoCheckedTargets.set(updated, ntoRowPushPrice(updated));
                }
            } catch (e) {
                showToast('Temu price check unavailable. Unverified prices were not changed.', 'warning');
                break;
            }
        }
        ntoRepaintNow();
        if (blueTriangleFilterActive) applyFilters();
        showToast('Temu: ' + matched + ' confirmed, ' + (skus.length - matched) + ' unconfirmed.',
            matched === skus.length ? 'success' : 'warning');
    }
    function pollNtoPushSpriceStatus() {
        $.ajax({
            url: NTO_PUSH_SPRICE_URL + '/status',
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            timeout: 20000,
        }).done(function(resp) {
            if (!resp) return;
            if (ntoPushSpriceExpecting && !resp.active && !(Number(resp.total) > 0)) {
                return;
            }
            const active = !!resp.active;
            setNtoPushSpriceProgress({
                active: active,
                done: Number(resp.done_count) || 0,
                total: Number(resp.total) || 0,
                ok: Number(resp.ok_count) || 0,
                fail: Number(resp.fail_count) || 0,
                pct: Number(resp.pct) || 0,
                msg: active ? '' : (resp.message || ''),
            });
            if (Array.isArray(resp.tasks) && resp.tasks.length) {
                ntoApplyPushTaskResults(resp.tasks);
            }
            if (!active) {
                stopNtoPushSpricePoll();
                const jobStatus = resp.job && resp.job.status ? String(resp.job.status) : '';
                const toastKey = resp.job?.id + '|' + jobStatus + '|' + resp.ok_count + '|' + resp.fail_count + '|' + resp.total;
                if (toastKey !== ntoPushSpriceLastToastKey && (Number(resp.total) || 0) > 0) {
                    ntoPushSpriceLastToastKey = toastKey;
                    ntoCheckSubmittedBases(resp.tasks || [], toastKey);
                    showToast(
                        resp.message || ('S Base Prc: ' + (resp.ok_count || 0) + ' ok'),
                        (Number(resp.fail_count) || 0) && !(Number(resp.ok_count) || 0) ? 'error' : 'success'
                    );
                }
                setTimeout(ntoPushLeftoverBlues, 1500);
            }
        });
    }
    function startNtoPushSpricePoll() {
        stopNtoPushSpricePoll();
        ntoPushSpricePollTimer = setInterval(function() {
            if (document.hidden) return; // nobody is looking at the bar; catch up when the tab is back
            pollNtoPushSpriceStatus();
        }, 2500);
        pollNtoPushSpriceStatus();
    }
    function postNtoPushSpriceItems(items, opts) {
        opts = opts || {};
        if (!items || !items.length) return $.Deferred().resolve(null).promise();
        // Show the whole batch (e.g. 637), not just this 200-SKU chunk, so the bar matches the blue badge.
        const progressTotal = Number(opts.progressTotal) > 0 ? Number(opts.progressTotal) : items.length;
        setNtoPushSpriceProgress({
            active: true,
            done: Number(opts.progressDone) || 0,
            total: progressTotal,
            ok: 0,
            fail: 0,
            pct: 0,
        });
        return $.ajax({
            url: NTO_PUSH_SPRICE_URL,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
            contentType: 'application/json',
            data: JSON.stringify({ items: items }),
            timeout: 60000,
        }).done(function(resp) {
            ntoPushSpriceExpecting = false;
            startNtoPushSpricePoll();
            if (resp) {
                setNtoPushSpriceProgress({
                    active: !!resp.active,
                    done: Number(resp.done_count) || 0,
                    total: Number(resp.total) || progressTotal,
                    ok: Number(resp.ok_count) || 0,
                    fail: Number(resp.fail_count) || 0,
                    pct: Number(resp.pct) || 0,
                });
            }
        }).fail(function(xhr) {
            ntoPushSpriceExpecting = false;
            ntoPatchPushRows(items.map(item => item.sku), { nto_push_status: 'error' });
            showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not queue blue-triangle prices', 'error');
            setNtoPushSpriceProgress({
                active: false,
                done: 0,
                total: items.length,
                pct: 0,
                msg: 'Queue failed',
            });
        });
    }
    function queueNtoPushSpriceItems(items, opts) {
        opts = opts || {};
        if (!NTO_PUSH_SPRICE_LIVE) {
            if (!opts.silent) {
                showToast('Live S Base Prc push is disabled on this environment', 'error');
            }
            return;
        }
        if (!items || !items.length) return;
        if (items.some(item => !item)) {
            ntoRepaintNow();
            showToast('S PRC changed. Check the refreshed prices before pushing. Nothing was queued.', 'warning');
            return;
        }
        ntoPatchPushRows(items.map(item => item.sku), { nto_push_status: 'pushing' });
        ntoPushSpriceExpecting = true;
        if (!opts.silent) {
            setNtoPushSpriceProgress({
                active: true,
                done: 0,
                total: items.length,
                ok: 0,
                fail: 0,
                pct: 0,
            });
        }
        // One POST with every SKU (same as Amazon) so the bar total equals the blue badge and the server
        // queue is created once, instead of 200-SKU chunks that each re-queue and respawn the worker.
        return postNtoPushSpriceItems(items, { progressTotal: items.length, progressDone: 0 });
    }
    function ntoPushLeftoverBlues() {
        if (!ntoPageReloadPushAllowed() || ntoSavingTargets || !ntoLmpAlertRulesReady()) return;
        // A job is already running/polling: re-queuing now only re-appends the same SKUs. The poll calls this
        // again when the job finishes.
        if (ntoPushSpricePollTimer || ntoPushSpriceExpecting) return;
        const items = collectNtoReloadPushItems();
        if (!items.length) {
            window._ntoLeftoverLastN = 0;
            return;
        }
        if (items.length !== window._ntoLeftoverLastN) {
            window._ntoLeftoverLastN = items.length;
            window._ntoLeftoverPasses = 0;
        }
        if ((window._ntoLeftoverPasses || 0) >= 12) return;
        window._ntoLeftoverPasses = (window._ntoLeftoverPasses || 0) + 1;
        window._ntoReloadPushQueued = true;
        queueNtoPushSpriceItems(items, { silent: true });
    }
    window.ntoPushLeftoverBlues = ntoPushLeftoverBlues;
    function ntoTryQueuePushOnReload(opts) {
        opts = opts || {};
        // A manual action (e.g. Dil Save & push) always queues; otherwise the Auto push switch decides.
        if (!opts.manual && !ntoPageReloadPushAllowed()) return;
        if (window._ntoReloadPushQueued) return;
        // The discount rules are not loaded yet: S Base Prc would be too high. Wait for chStd:settled.
        if (typeof ntoLmpAlertRulesReady === 'function' && !ntoLmpAlertRulesReady()) {
            window._ntoPushAfterRules = true;
            return;
        }
        const retry = opts.retry || 0;
        if (typeof table === 'undefined' || !table || typeof table.getDataCount !== 'function' || table.getDataCount() === 0) {
            if (retry < 12) {
                setTimeout(function() {
                    ntoTryQueuePushOnReload({ retry: retry + 1, manual: true });
                }, 400);
            }
            return;
        }
        const items = collectNtoReloadPushItems(!!opts.manual);
        window._ntoReloadPushQueued = true;
        if (!items.length) return;
        queueNtoPushSpriceItems(items, { silent: true });
    }
    function cancelNtoPushSpriceJob() {
        $.ajax({
            url: NTO_PUSH_SPRICE_URL + '/cancel',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
            data: { _token: ntoPushCsrf() },
        }).done(function(resp) {
            showToast((resp && resp.message) || 'Price push cancelled', 'success');
            pollNtoPushSpriceStatus();
        }).fail(function(xhr) {
            showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Cancel failed', 'error');
        });
    }
    function initNtoReloadPushUi() {
        syncNtoReloadPushSwitchUi();
        $('#nto-reload-push-switch').off('change.ntoReload').on('change.ntoReload', function() {
            const on = !!this.checked;
            const prev = ntoPageReloadPushAllowed();
            saveNtoPageReloadPush(on)
                .done(function() {
                    showToast(
                        on
                            ? 'Push on reload on — blue-triangle SKUs will queue S Base Prc (S Base Prc ≠ Promo Base Prc).'
                            : 'Push on reload off — nothing auto-pushes.',
                        'success'
                    );
                    if (!on) return;
                    window._ntoReloadPushQueued = false;
                    ntoTryQueuePushOnReload();
                })
                .fail(function(xhr) {
                    ntoPageReloadPushEnabled = prev;
                    syncNtoReloadPushSwitchUi();
                    showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Could not save reload-push switch', 'error');
                });
        });
        $('#nto-reload-push-progress-cancel').off('click.ntoReload').on('click.ntoReload', function(e) {
            e.preventDefault();
            cancelNtoPushSpriceJob();
        });
        $(document).off('click.ntoSinglePush', '.nto-push-single-btn').on('click.ntoSinglePush', '.nto-push-single-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            const $btn = $(this).closest('.nto-push-single-btn');
            if ($btn.prop('disabled') || $btn.hasClass('is-busy')) return;
            const selected = collectNtoSelectedPushItems();
            if (selected.length) {
                queueNtoPushSpriceItems(selected);
                return;
            }
            const sku = String($btn.attr('data-sku') || '').trim();
            if (!sku) return;
            let rowData = null;
            if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
                table.getRows().some(function(row) {
                    const d = row.getData();
                    if (ntoRowSku(d).toUpperCase() === sku.toUpperCase()) {
                        rowData = d;
                        return true;
                    }
                    return false;
                });
            }
            const base = rowData ? ntoRowPushPrice(rowData) : 0;
            if (!(base > 0)) {
                showToast('No S Base Prc to push for ' + sku, 'error');
                return;
            }
            queueNtoPushSpriceItems([ntoPushItem(rowData, base)]);
        });
        if (NTO_PUSH_SPRICE_LIVE) {
            $.ajax({
                url: NTO_PUSH_SPRICE_URL + '/status',
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                timeout: 15000,
            }).done(function(resp) {
                if (resp && resp.active) startNtoPushSpricePoll();
                else if (resp && Number(resp.total) > 0) {
                    setNtoPushSpriceProgress({
                        active: false,
                        done: Number(resp.done_count) || 0,
                        total: Number(resp.total) || 0,
                        ok: Number(resp.ok_count) || 0,
                        fail: Number(resp.fail_count) || 0,
                        pct: Number(resp.pct) || 0,
                        msg: resp.message || '',
                    });
                }
            });
        }
    }

    function syncBadgeOutlines() {
        const pairs = [
            ['#zero-sold-count-badge', zeroSoldFilterActive],
            ['#more-sold-count-badge', moreSoldFilterActive],
            ['#newtemuone-blue-triangle-badge', blueTriangleFilterActive],
            ['#newtemuone-missing-lmp-badge', missingLmpFilterActive],
            ['#newtemuone-lmp-alert-badge', lmpAlertFilterActive],
            ['#newtemuone-price-alert-badge', priceAlertFilterActive]
        ];
        pairs.forEach(function(p) {
            $(p[0]).css('box-shadow', p[1] ? '0 0 0 3px rgba(13,110,253,0.55)' : 'none');
        });
        $('#newtemuone-price-alert-open-btn').toggle(!!priceAlertFilterActive);
        // This one paints its own active state (yellow outline) via the shared module.
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.setOutline(
                document.getElementById('newtemuone-price-lt80-lmp-badge'), priceLt80LmpFilterActive
            );
        }
    }

    /** Badge row — all totals follow the filters currently applied to the table. */
    function ntoSummaryRows() {
        if (!table || typeof table.getData !== 'function') return [];
        const active = ntoActiveDataRows();
        if (Array.isArray(active) && active.length) {
            // Parent summary rows repeat their children's totals, so badges use the SKU rows
            // (only the Parent view, which has no SKU rows, counts the parent rows themselves).
            const kids = active.filter(function(r) { return !(r && r.is_parent_summary); });
            return kids.length ? kids : active;
        }
        const all = table.getData();
        return Array.isArray(all) ? all.filter(function(r) { return !(r && r.is_parent_summary); }) : [];
    }

    function ntoRowViews(row) {
        const n = parseInt(row && row.views, 10);
        return (isFinite(n) && n > 0) ? n : 0;
    }

    /**
     * Views are Goods ID level (variants of one listing share the same clicks), so each Goods ID counts once.
     * A Parent can hold several listings, so counting once per Parent under-counts Views and pushes CVR too high.
     * Rows with no Goods ID add their own Views.
     */
    function ntoViewsForBadge(rows) {
        const byGoods = {};
        let noGoods = 0;
        (rows || []).forEach(function(row) {
            if (!row || row.is_parent_summary) return;
            const v = ntoRowViews(row);
            const gid = String((row.temu_goods_id != null ? row.temu_goods_id : row.goods_id) || '').trim();
            if (gid === '') {
                noGoods += v;
                return;
            }
            if (!(gid in byGoods) || v > byGoods[gid]) byGoods[gid] = v;
        });
        let total = noGoods;
        Object.keys(byGoods).forEach(function(k) { total += byGoods[k]; });
        return total;
    }

    // Filters, paging, data loads and push polls all ask for a badge refresh; one pass over the grid is enough.
    let ntoSummaryTimer = null;
    function updateSummary() {
        if (ntoSummaryTimer) return;
        ntoSummaryTimer = setTimeout(function() {
            ntoSummaryTimer = null;
            updateSummaryNow();
        }, 60);
    }

    function updateSummaryNow() {
        try { if (window.chClr) chClr.refresh(); } catch (e) { /* ignore */ }
        if (!table) return;
        temuClearCapMemo();
        const rows = ntoSummaryRows();

        let rowsCount = 0;
        let zeroSold = 0;
        let moreSold = 0;
        let totalL30 = 0;
        let totalViews = 0;
        let gpftSum = 0;
        let gpftBase = 0;
        let gpftLp = 0;
        let blueTriangle = 0;
        const blueBreakdown = { push: 0, pushed: 0, hold: 0, neg: 0, same: 0 };

        rows.forEach(function(row) {
            rowsCount++;
            const inv = parseFloat(row.INV) || 0;
            const l30 = parseInt(row.temu_l30, 10) || 0;
            const lp = parseFloat(row.lp) || 0;
            const tPrice = parseFloat(row.t_price) || 0;

            totalL30 += l30;
            if (inv > 0 && l30 === 0) zeroSold++;
            if (inv > 0 && l30 > 0) moreSold++;

            const gpft = temuGpftDollars(row);
            if (gpft != null && tPrice > 0) {
                gpftSum += gpft;
                gpftBase += tPrice;
                gpftLp += lp;
            }

            const blueWhy = temuBluePushReason(row);
            if (blueWhy) {
                blueTriangle++;
                blueBreakdown[blueWhy] = (blueBreakdown[blueWhy] || 0) + 1;
            }
        });

        totalViews = ntoViewsForBadge(rows);
        const cvr = totalViews > 0 ? (totalL30 / totalViews) * 100 : 0;
        const gpftPct = gpftBase > 0 ? (gpftSum / gpftBase) * 100 : 0;
        const groiPct = gpftLp > 0 ? (gpftSum / gpftLp) * 100 : 0;
        $('#rows-count-badge').text('Rows: ' + rowsCount.toLocaleString());
        $('#zero-sold-count-badge').text('0 Sold: ' + zeroSold.toLocaleString());
        $('#more-sold-count-badge').text('> 0 Sold: ' + moreSold.toLocaleString());
        $('#total-l30-badge').text('L30: ' + totalL30.toLocaleString());
        $('#total-views-badge').text('Views: ' + totalViews.toLocaleString());
        $('#avg-cvr-badge').text('CVR: ' + cvr.toFixed(1) + '%');
        $('#avg-gpft-badge').text('GPFT: ' + Math.round(gpftPct) + '%');
        $('#avg-groi-badge').text('GROI: ' + Math.round(groiPct) + '%');
        $('#newtemuone-blue-triangle-badge').html(
            '<i class="fas fa-exclamation-triangle"></i> ' + blueTriangle.toLocaleString()
        );
        $('#newtemuone-blue-triangle-badge').attr('title',
            'Blue triangle: S Base Prc ≠ Promo Base Prc. Click to filter.'
            + '\n' + blueTriangle.toLocaleString() + ' SKUs: '
            + blueBreakdown.push.toLocaleString() + ' will be pushed, '
            + blueBreakdown.pushed.toLocaleString() + ' already pushed (waiting for Temu to apply), '
            + blueBreakdown.hold.toLocaleString() + ' on hold (Temu is still reviewing the last price change, or the last try failed), '
            + blueBreakdown.neg.toLocaleString() + ' blocked by negative SNROI, '
            + blueBreakdown.same.toLocaleString() + ' already at Temu\'s base.');
        if (blueTriangle > 0 && typeof window.ntoPushLeftoverBlues === 'function') {
            clearTimeout(window._ntoLeftoverTimer);
            window._ntoLeftoverTimer = setTimeout(window.ntoPushLeftoverBlues, 2000);
        }
        ntoRefreshLmpAlertBadge(true);
        // Counted over the whole dataset, not the filtered view — same as /temu2-decrease.
        const allRows = (table.getData() || []).filter(function(r) { return !(r && r.is_parent_summary); });
        if (window.PriceLt80LmpBadge) {
            PriceLt80LmpBadge.update('#newtemuone-price-lt80-lmp-badge', allRows, '', 'temu_price');
        }
        let missingLmp = 0;
        (allRows || []).forEach(function(row) {
            if (temuIsMissingLmp(row)) missingLmp++;
        });
        // Price alerts (red triangles): SKUs with Temu Price above the LMP / another channel's price — whole dataset.
        try {
            const alertBy = {};
            let alertSkus = 0;
            let alertIssues = 0;
            allRows.forEach(function(row) {
                const issues = ntoTemuPriceIssues(row);
                if (!issues.length) return;
                alertSkus++;
                alertIssues += issues.length;
                issues.forEach(function(i) { alertBy[i.label] = (alertBy[i.label] || 0) + 1; });
            });
            $('#newtemuone-price-alert-badge')
                .html('<i class="fas fa-exclamation-triangle"></i> Price Alerts: ' + alertSkus.toLocaleString())
                .css('background-color', alertSkus === 0 ? '#28a745' : '#dc3545')
                .attr('title', 'Price alerts: ' + alertSkus.toLocaleString() + ' SKUs have Temu Price above the LMP or another channel\'s price ('
                    + alertIssues.toLocaleString() + ' red triangles in total). Click to filter.'
                    + Object.keys(alertBy).map(function(k) { return '\n' + k + ': ' + alertBy[k].toLocaleString(); }).join(''));
        } catch (err) {
            if (window.console && console.warn) console.warn('Price alert badge', err);
        }
        const missingEl = $('#newtemuone-missing-lmp-badge');
        missingEl.text('M LMP: ' + missingLmp.toLocaleString());
        missingEl.css({
            'background-color': missingLmp === 0 ? '#28a745' : '#dc3545',
            color: '#fff',
            'font-weight': '700'
        });
        syncBadgeOutlines();
    
        if (window.AnalyticsDilBadge) {
            var __dilRows = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) ? allTableData
                : (typeof summaryDataCache !== 'undefined' && Array.isArray(summaryDataCache) && summaryDataCache.length) ? summaryDataCache
                : (typeof table !== 'undefined' && table && typeof table.getData === 'function') ? (function () { try { return (table.getData() || []).filter(function(r) { return !(r && r.is_parent_summary); }); } catch (e) { return []; } })()
                : (typeof tableData !== 'undefined' && Array.isArray(tableData) ? tableData : []);
            AnalyticsDilBadge.paintFromRows(__dilRows);
        }
    }
    window.updateSummary = updateSummary;

    /**
     * Red alert badge = rows showing in the grid that have a LMP Alert Prc, INV > 0.
     * The alert depends on Sum disc, so it is only counted once the discount rules are loaded; counting
     * earlier gives a bigger number (every discount is 0). Safe to call often: it is independent of updateSummary.
     */
    let ntoLmpAlertReadyFallback = false;
    let ntoLmpAlertTimer = null;
    function ntoLmpAlertRulesReady() {
        if (ntoLmpAlertReadyFallback) return true;
        return (typeof chStdAutoApplied === 'undefined') || chStdAutoApplied === true;
    }
    function ntoRefreshLmpAlertBadge(now) {
        if (!now) {
            clearTimeout(ntoLmpAlertTimer);
            ntoLmpAlertTimer = setTimeout(function() { ntoRefreshLmpAlertBadge(true); }, 120);
            return;
        }
        try {
            if (!table || typeof table.getData !== 'function') return;
            const $badge = $('#newtemuone-lmp-alert-badge');
            if (!ntoLmpAlertRulesReady()) {
                $badge.html('<i class="fas fa-exclamation-triangle"></i> …');
                return;
            }
            let rows = [];
            try { rows = ntoActiveDataRows().filter(function(r) { return !(r && r.is_parent_summary); }); } catch (e) { rows = []; }
            let count = 0;
            rows.forEach(function(row) {
                if (temuHasLmpAlert(row)) count++;
            });
            $badge.html('<i class="fas fa-exclamation-triangle"></i> ' + count.toLocaleString());
        } catch (err) {
            if (window.console && console.warn) console.warn('LMP alert badge', err);
        }
    }
    window.ntoRefreshLmpAlertBadge = ntoRefreshLmpAlertBadge;
    $(document).off('chStd:settled.ntoLmpAlert').on('chStd:settled.ntoLmpAlert', function() {
        try { temuClearCapMemo(); } catch (e) { /* ignore */ }
        // The grid is redrawn right after this event, so count again once it has settled.
        // updateSummary() recounts every badge, the LMP alert one included, and is coalesced.
        updateSummary();
        setTimeout(updateSummary, 1200);
        setTimeout(function() {
            if (window._ntoPushAfterRules) {
                window._ntoPushAfterRules = false;
                ntoSaveTargetsBeforeReloadPush();
            } else {
                ntoPersistPromoBase().catch(function() {});
            }
        }, 1600);
    });
    // If the rules event never arrives, still show a count instead of staying on "…".
    setTimeout(function() { ntoLmpAlertReadyFallback = true; ntoRefreshLmpAlertBadge(true); }, 8000);

    // Clearance "C" badge: count + click-to-filter (partials/channel-clearance-badge).
    if (window.chClr) chClr.init({ badgeId: 'newtemuone-clearance-badge', getTable: function() { return table; }, applyFilters: function() { applyFilters(); } });
    // Each addFilter() used to re-filter and repaint the grid on its own (up to ~10 passes per change).
    // Blocking the redraw makes Tabulator filter and paint once, when the last filter is in.
    function applyFilters() {
        if (!table) return;
        const blocked = typeof table.blockRedraw === 'function';
        if (blocked) table.blockRedraw();
        try {
            applyFiltersCore();
        } finally {
            if (blocked) table.restoreRedraw();
        }
        ntoSyncParentArrows();
        updateSummary();
    }

    let ntoFilterTimer = null;
    function applyFiltersDebounced() {
        clearTimeout(ntoFilterTimer);
        ntoFilterTimer = setTimeout(applyFilters, 250);
    }

    function applyFiltersCore() {
        const inventoryFilter = $('#inventory-filter').val();
        const dilFilter = $('#dil-filter').val();
        const cvrFilter = $('#cvr-filter').val();
        const gpftFilter = $('#gpft-filter').val();
        const groiFilter = $('#groi-filter').val();
        const nroiFilter = $('#nroi-filter').val();
        const npftFilter = $('#npft-filter').val();
        const cvrTrendFilter = $('#cvr-trend-filter').val();
        const skuSearch = $('#sku-search').val() || '';
        const parentSearch = $('#parent-search').val() || '';

        table.clearFilter();
        if (window.chClr && chClr.filterOn()) table.addFilter(chClr.filterFn);

        // View: All | Parent (parent summary rows only) | SKU (child SKU rows only)
        const viewTypeFilter = $('#view-type-filter').val() || 'all';
        if (viewTypeFilter === 'parent' || viewTypeFilter === 'sku') {
            table.addFilter(function(data) {
                const sku = String((data && (data['(Child) sku'] || data.SKU || data.sku)) || '').trim();
                const isParent = !!(data && data.is_parent_summary) || sku.toUpperCase().indexOf('PARENT') === 0;
                return viewTypeFilter === 'parent' ? isParent : !isParent;
            });
        }

        // Temu L30 arrow filter - same rule as the arrow on the Temu L30 column (rounded L30 vs TL60 Sold)
        const tl30Trend = $('#tl30-trend-filter').val();
        if (tl30Trend && tl30Trend !== 'all') {
            table.addFilter(function(data) {
                const l30 = Math.round(parseFloat(data.temu_l30) || 0);
                const l60 = Math.round(parseFloat(data.temu_l60) || 0);
                if (tl30Trend === 'up') return l30 > l60;
                if (tl30Trend === 'down') return l30 < l60;
                if (tl30Trend === 'equal') return l30 === l60;
                return true;
            });
        }

        // PTL30 arrow filter - same rule as the arrow on the PTL30 column (rounded PTL30 vs Temu L30)
        const ptl30Trend = $('#ptl30-trend-filter').val();
        if (ptl30Trend && ptl30Trend !== 'all') {
            table.addFilter(function(data) {
                const p = Math.round(((parseFloat(data.temu_l7) || 0) / 7) * 30);
                const l30 = Math.round(parseFloat(data.temu_l30) || 0);
                if (ptl30Trend === 'up') return p > l30;
                if (ptl30Trend === 'down') return p < l30;
                if (ptl30Trend === 'equal') return p === l30;
                return true;
            });
        }

        if (inventoryFilter === 'zero') {
            table.addFilter('INV', '=', 0);
        } else if (inventoryFilter === 'more') {
            table.addFilter('INV', '>', 0);
        }

        if (skuSearch) {
            table.addFilter('(Child) sku', 'like', skuSearch);
        }
        if (parentSearch) {
            table.addFilter('Parent', 'like', parentSearch);
        }

        if (dilFilter !== 'all') {
            table.addFilter(function(data) {
                const inv = parseFloat(data['INV']) || 0;
                const l30 = parseFloat(data['L30']) || 0;
                const dil = inv === 0 ? 0 : (l30 / inv) * 100;

                if (dilFilter === 'red') return dil < 25;
                if (dilFilter === 'green') return dil >= 25 && dil < 50;
                if (dilFilter === 'pink') return dil >= 50;
                return true;
            });
        }

        if (cvrFilter && cvrFilter !== 'all') {
            table.addFilter(function(data) {
                const cvrRounded = Math.round((parseFloat(data.cvr_percent != null ? data.cvr_percent : data.cvr_30) || 0) * 100) / 100;
                if (cvrFilter === '0-0') return cvrRounded === 0;
                if (cvrFilter === '0-3') return cvrRounded > 0 && cvrRounded <= 3;
                if (cvrFilter === '3-7') return cvrRounded > 3 && cvrRounded <= 7;
                if (cvrFilter === '7-13') return cvrRounded > 7 && cvrRounded <= 13;
                if (cvrFilter === '13plus') return cvrRounded > 13;
                return true;
            });
        }

        if (gpftFilter && gpftFilter !== 'all') {
            table.addFilter(function(data) {
                const gpft = (typeof temuGpftPercent === 'function') ? temuGpftPercent(data) : null;
                const n = (gpft == null || !isFinite(gpft)) ? 0 : gpft;
                if (gpftFilter === 'negative') return n < 0;
                if (gpftFilter === '0-10') return n >= 0 && n < 10;
                if (gpftFilter === '10-20') return n >= 10 && n < 20;
                if (gpftFilter === '20-30') return n >= 20 && n < 30;
                if (gpftFilter === '30-40') return n >= 30 && n < 40;
                if (gpftFilter === '40plus') return n >= 40;
                return true;
            });
        }

        if (groiFilter && groiFilter !== 'all') {
            table.addFilter(function(data) {
                const groi = (typeof temuGroiPercent === 'function') ? temuGroiPercent(data) : null;
                const n = (groi == null || !isFinite(groi)) ? 0 : groi;
                if (groiFilter === 'lt40') return n < 40;
                if (groiFilter === '40-75') return n >= 40 && n < 75;
                if (groiFilter === '75-125') return n >= 75 && n < 125;
                if (groiFilter === 'gt125') return n >= 125;
                return true;
            });
        }

        if (nroiFilter && nroiFilter !== 'all') {
            table.addFilter(function(data) {
                const nroi = (typeof temuNroiPercent === 'function') ? temuNroiPercent(data) : null; // same value the NROI% column shows
                const n = (nroi == null || !isFinite(nroi)) ? 0 : nroi;
                if (nroiFilter === 'lt-40') return n < 40;
                if (nroiFilter === '40-70') return n >= 40 && n < 70;
                if (nroiFilter === '70-125') return n >= 70 && n < 125;
                if (nroiFilter === 'gte-125') return n >= 125;
                return true;
            });
        }

        if (npftFilter && npftFilter !== 'all') {
            table.addFilter(function(data) {
                const npft = (typeof temuNpftPercent === 'function') ? temuNpftPercent(data) : null; // same value the NPFT% column shows
                const n = (npft == null || !isFinite(npft)) ? 0 : npft;
                if (npftFilter === 'lte-10') return n <= 10;
                if (npftFilter === '10-20') return n > 10 && n < 20;
                if (npftFilter === '20-33') return n >= 20 && n < 33;
                if (npftFilter === 'gte-33') return n >= 33;
                return true;
            });
        }

        if (cvrTrendFilter && cvrTrendFilter !== 'all') {
            table.addFilter(function(data) {
                const cvr30 = parseFloat(data.cvr_30 != null ? data.cvr_30 : data.cvr_percent) || 0;
                const cvr60 = parseFloat(data.cvr_60) || 0;
                const tol = (typeof TEMU_CVR_TREND_TOL === 'number') ? TEMU_CVR_TREND_TOL : 0.1;
                if (cvrTrendFilter === 'l60_gt_l30') return cvr60 > cvr30 + tol;
                if (cvrTrendFilter === 'l30_gt_l60') return cvr30 > cvr60 + tol;
                if (cvrTrendFilter === 'equal') return Math.abs(cvr30 - cvr60) <= tol;
                return true;
            });
        }

        if (zeroSoldFilterActive) {
            table.addFilter(function(data) {
                return (parseFloat(data.INV) || 0) > 0 && (parseInt(data.temu_l30, 10) || 0) === 0;
            });
        }
        if (moreSoldFilterActive) {
            table.addFilter(function(data) {
                return (parseFloat(data.INV) || 0) > 0 && (parseInt(data.temu_l30, 10) || 0) > 0;
            });
        }
        if (blueTriangleFilterActive) {
            table.addFilter(function(data) { return temuHasBlueTriangle(data); });
        }
        if (priceLt80LmpFilterActive) {
            table.addFilter(function(data) { return temuHasPriceLt80Lmp(data); });
        }
        if (missingLmpFilterActive) {
            table.addFilter(function(data) { return temuIsMissingLmp(data); });
        }
        if (lmpAlertFilterActive) {
            table.addFilter(function(data) { return temuHasLmpAlert(data); });
        }
        if (priceAlertFilterActive) {
            table.addFilter(function(data) { return ntoTemuPriceIssues(data).length > 0; });
        }

        // PARENT arrow fold: only in the plain All view (no filter / search active), so a filtered or searched SKU is never hidden.
        ntoCollapseActive = (viewTypeFilter === 'all') && !(table.getFilters() || []).length;
        if (ntoCollapseActive) {
            table.addFilter(function(data) {
                if (!data || data.is_parent_summary) return true;
                const p = ntoParentKey(data);
                if (!p || !ntoParentChildCount.has(p)) return true;
                if (ntoHeaderFilterActive()) return true;
                return ntoExpandedParents.has(p);
            });
        }
    }

    function ntoToggleParent(cell) {
        const d = (cell && cell.getRow().getData()) || {};
        const p = ntoParentKey(d);
        if (!p || !ntoCollapseActive) return;
        if (ntoExpandedParents.has(p)) ntoExpandedParents.delete(p); else ntoExpandedParents.add(p);
        if (typeof table.refreshFilter === 'function') table.refreshFilter(); else applyFilters();
        ntoSyncParentArrows();
        updateSummary();
    }

    /** Arrows follow the fold state (also after filters change or a page is drawn). */
    function ntoSyncParentArrows() {
        document.querySelectorAll('#new-temuone-table .nto-parent-toggle').forEach(function(btn) {
            const pk = btn.getAttribute('data-parent') || '';
            const n = ntoParentChildCount.get(pk) || 0;
            const open = !ntoCollapseActive || ntoExpandedParents.has(pk);
            btn.classList.toggle('is-open', open);
            btn.title = ntoCollapseActive
                ? (open ? 'Hide' : 'Show') + ' the ' + n + ' SKUs of this parent'
                : n + ' SKUs (clear filters to fold)';
        });
    }

    // Same hide/show + persist as /temu1-data, stored under this page's channel.
    const TABULATOR_COLUMN_CHANNEL = 'newtemuone';
    const TABULATOR_COLUMN_VISIBILITY_URL = '{{ url("/tabulator-column-visibility") }}';
    const COL_VIS_CATEGORY_KEYS = ['basics', 'pricing', 'discounts', 'advertisement', 'others'];
    const COL_VIS_CATEGORY_LABELS = {
        basics: 'Basics',
        pricing: 'Pricing',
        discounts: 'Discounts',
        advertisement: 'Advertisement',
        others: 'Others'
    };
    const alwaysHiddenColumns = [];

    function classifyTemuoneColumn(field, title) {
        const f = String(field || '');
        // Every discount column goes under one Discounts header.
        if (/^(age|dil|lmp|moq_m|buss|pricing|roi|zero_sold|cvr|review|sum)_discount(_amt)?$|^t_discounts$/i.test(f)) return 'discounts';
        const t = String(title || field || '').replace(/<[^>]*>/g, '');
        const tl = t.toLowerCase();
        if (
            /^(spend|spend_l30|ad_sold_l30|acos_ad|ad_clicks|t_clicks|impressions|ads_percent)$/i.test(f) ||
            /\b(spend|ad\s*sold|acos|ad\s*clicks|impressions|roas|ads\s*%)\b/i.test(tl)
        ) {
            return 'advertisement';
        }
        if (
            /^(_select|image_path|parent|\(child\) sku|links_column|inv|inventory|temu_stock|l30|temu_l30|temu_l60|temu_l7|p_tl30|views|dil%)$/i.test(f) || /_(pid|link)$/i.test(f) ||
            /\b(sku|links|inv|stock|ovl|dil|temu\s*l\d+|views|parent)\b/i.test(tl)
        ) {
            return 'basics';
        }
        if (
            /^(_push|cvr_percent|cvr_30|cvr_45|cpn_pct|base_price|r_price|t_price|temu_price|recommended_price|recommended_base_price|recom_roi_percent|recom_profit_percent|recom_npft_percent|recom_nroi_percent|standard_price|lmp_raw|lmp|sprc_dil|sprice|s_recovery|stemu_price|s_profit|temu_price_12|disc_amt|price_after_disc|ship_disc|promo_base_prc|lp|temu_ship|gpft_dollar|pm_discount|age_discount|dil_discount|lmp_discount|moq_m_discount|buss_discount|pricing_discount|roi_discount|zero_sold_discount|cvr_discount|review_discount|sum_discount|sum_discount_amt|profit_percent|roi_percent|npft_percent|nroi_percent|sgprft_percent|sgroi_percent|snpft_percent|snroi_percent|bs_discount|bs_gpft|bs_groi|bs_npft|bs_nroi|bs_status)$/i.test(f) ||
            /\b(cvr|cpn|price|prc|gpft|gprft|groi|npft|nroi|lmp|sprc\s*dil|s\s*prc|s\s*profit|s\s*r\s*prc|sgprft|sgroi|snpft|snroi)\b/i.test(tl)
        ) {
            return 'pricing';
        }
        return 'others';
    }

    function enforceAlwaysHiddenColumns() {
        alwaysHiddenColumns.forEach(function(col) {
            try { table.hideColumn(col); } catch (e) {}
        });
    }

    function syncGroupHeaderCheckbox(groupEl) {
        if (!groupEl) return;
        const headerCb = groupEl.querySelector('.col-vis-group-toggle');
        const itemCbs = groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]');
        if (!headerCb || !itemCbs.length) return;
        let checked = 0;
        itemCbs.forEach(function(cb) { if (cb.checked) checked++; });
        headerCb.checked = checked === itemCbs.length;
        headerCb.indeterminate = checked > 0 && checked < itemCbs.length;
    }

    function saveColumnVisibilityToServer() {
        if (!table) return;
        const visibility = {};
        table.getColumns().forEach(function(col) {
            const def = col.getDefinition();
            if (def.field) visibility[def.field] = col.isVisible();
        });
        fetch(TABULATOR_COLUMN_VISIBILITY_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({
                channel: TABULATOR_COLUMN_CHANNEL,
                visibility: visibility,
            }),
        }).catch(function(err) { console.error('Error saving column visibility:', err); });
    }

    function applyColumnVisibilityFromServer() {
        if (!table) return;
        fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function(response) { return response.json(); })
            .then(function(savedVisibility) {
                if (savedVisibility && typeof savedVisibility === 'object') {
                    table.getColumns().forEach(function(col) {
                        const def = col.getDefinition();
                        if (def.field && savedVisibility.hasOwnProperty(def.field)) {
                            if (savedVisibility[def.field]) col.show();
                            else col.hide();
                        }
                    });
                }
                enforceAlwaysHiddenColumns();
            })
            .catch(function(err) { console.error('Error applying column visibility:', err); });
    }

    function buildColumnDropdown() {
        const menu = document.getElementById('column-dropdown-menu');
        if (!menu || !table) return;
        menu.innerHTML = '';
        fetch(TABULATOR_COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(TABULATOR_COLUMN_CHANNEL), {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function(response) { return response.json(); })
            .then(function(savedVisibility) {
                const map = (savedVisibility && typeof savedVisibility === 'object') ? savedVisibility : {};
                const showAllLi = document.createElement('li');
                showAllLi.className = 'col-vis-full';
                showAllLi.innerHTML = '<a class="dropdown-item py-1" href="#" id="show-all-columns-btn"><i class="fa fa-eye"></i> Show All</a>';
                menu.appendChild(showAllLi);

                const groupsLi = document.createElement('li');
                groupsLi.className = 'col-vis-full';
                const groupsWrap = document.createElement('div');
                groupsWrap.className = 'col-vis-groups';
                const lists = {};
                const groupEls = {};
                COL_VIS_CATEGORY_KEYS.forEach(function(cat) {
                    const group = document.createElement('div');
                    group.className = 'col-vis-group';
                    group.dataset.category = cat;
                    const titleEl = document.createElement('label');
                    titleEl.className = 'col-vis-group-title';
                    const groupCb = document.createElement('input');
                    groupCb.type = 'checkbox';
                    groupCb.className = 'col-vis-group-toggle';
                    groupCb.dataset.group = cat;
                    groupCb.title = 'Select / deselect all in ' + COL_VIS_CATEGORY_LABELS[cat];
                    titleEl.appendChild(groupCb);
                    titleEl.appendChild(document.createTextNode(COL_VIS_CATEGORY_LABELS[cat]));
                    group.appendChild(titleEl);
                    const list = document.createElement('ul');
                    list.className = 'col-vis-group-list';
                    group.appendChild(list);
                    groupsWrap.appendChild(group);
                    lists[cat] = list;
                    groupEls[cat] = group;
                });

                table.getColumns().forEach(function(col) {
                    const def = col.getDefinition();
                    if (!def.field) return;
                    if (alwaysHiddenColumns.indexOf(def.field) !== -1) return;
                    const rawTitle = def.title || def.field;
                    const title = String(rawTitle).replace(/<[^>]*>/g, '').trim() || def.field;
                    const cat = classifyTemuoneColumn(def.field, title);
                    const li = document.createElement('li');
                    li.className = 'col-vis-item';
                    const label = document.createElement('label');
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.value = def.field;
                    checkbox.className = 'col-vis-field-toggle';
                    checkbox.dataset.group = cat;
                    checkbox.checked = map.hasOwnProperty(def.field) ? (map[def.field] !== false) : col.isVisible();
                    label.appendChild(checkbox);
                    label.appendChild(document.createTextNode(title));
                    label.title = title;
                    li.appendChild(label);
                    lists[cat].appendChild(li);
                });

                COL_VIS_CATEGORY_KEYS.forEach(function(cat) {
                    syncGroupHeaderCheckbox(groupEls[cat]);
                });
                groupsLi.appendChild(groupsWrap);
                menu.appendChild(groupsLi);
            })
            .catch(function(err) { console.error('Error loading column visibility:', err); });
    }

    function temuCsvEscape(v) {
        if (v == null) return '';
        const s = String(v);
        if (/[",\n\r]/.test(s)) return '"' + s.replace(/"/g, '""') + '"';
        return s;
    }

    function temuDownloadSheet(filename) {
        if (!table) return;
        // Every column of the page (shown or hidden): js/tabulator-download-all-columns.js
        const cols = (window.tabDownloadColumns ? window.tabDownloadColumns(table) : table.getColumns().filter(function(col) { return col.isVisible(); })).filter(function(col) {
            const def = col.getDefinition();
            return def.field && def.field !== '_select' && alwaysHiddenColumns.indexOf(def.field) === -1;
        });
        const headers = cols.map(function(col) {
            const def = col.getDefinition();
            return String(def.title || def.field).replace(/<[^>]*>/g, '').trim();
        });
        const rows = ntoActiveDataRows();
        const lines = [headers.map(temuCsvEscape).join(',')];
        temuClearCapMemo(); // prices are worked out fresh from the rules that are ON now
        rows.forEach(function(sheetRow) {
            // PARENT rows show S PRC, S R prc, S Base Prc, Sprc Dil and the S profit columns from the averaged SKU-like
            // row (the grid does the same): reading them off the raw parent row left every one of them empty.
            const row = (sheetRow && sheetRow.is_parent_summary && typeof ntoParentAgg === 'function') ? ntoParentAgg(sheetRow) : sheetRow;
            lines.push(cols.map(function(col) {
                const field = col.getDefinition().field;
                let v = sheetRow[field];
                if (field === 'links_column') {
                    v = [row['B Link'] || '', row['S Link'] || ''].filter(Boolean).join(' | ');
                } else if (field === 'cpn_pct') {
                    v = temuCpnForRow(row);
                } else if (field === 'sprice') {
                    const s = temuDisplayedSprice(row);
                    v = s > 0 ? s : '';
                } else if (field === 'SPRC_DIL') {
                    const meta = (typeof ebayDilGroiMetaForRow === 'function') ? ebayDilGroiMetaForRow(row) : null;
                    v = (meta && meta.sprc > 0) ? +Number(meta.sprc).toFixed(2) : '';
                } else if (field === 's_recovery') {
                    const s = temuDisplayedSprice(row);
                    v = s > 0 ? +temuSRecovery(s).toFixed(2) : '';
                } else if (field === 'stemu_price') {
                    const amt = ntoRowSBasePrc(row);
                    v = amt == null ? '' : amt;
                } else if (field === 's_profit') {
                    const amt = temuSpftDollars(row);
                    v = amt == null ? '' : +amt.toFixed(2);
                } else if (field === 'sgroi_percent') {
                    const n = temuSgroiPercent(row);
                    v = n == null ? '' : Math.round(n);
                } else if (field === 'snroi_percent') {
                    const n = temuSnroiPercent(row);
                    v = n == null ? '' : Math.round(n);
                } else if (field === 'sgprft_percent') {
                    const n = temuSgpftPercent(row);
                    v = n == null ? '' : Math.round(n);
                } else if (field === 'snpft_percent') {
                    const n = temuSnpftPercent(row);
                    v = n == null ? '' : Math.round(n);
                } else if (/^bs_(gpft|groi|npft|nroi)$/.test(field)) {
                    const n = ntoBsMetricValue(row, field.slice(3));
                    v = n == null ? '' : Math.round(n);
                } else if (field === 'promo_base_prc') {
                    const amt = ntoRowPromoBasePrc(row);
                    v = amt == null ? '' : amt;
                } else if (field === 'Dil%') {
                    const inv = parseFloat(row.INV) || 0;
                    const ov = parseFloat(row.L30) || 0;
                    v = inv > 0 ? Math.round((ov / inv) * 100) : 0;
                }
                return temuCsvEscape(v == null ? '' : v);
            }).join(','));
        });
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = filename || 'new_temuone_l30.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function() { URL.revokeObjectURL(a.href); }, 1000);
    }

    // Same SKU sequence as Listing Temu: Parent group, then SKU (not A–Z across the catalog).
    // One shared collator: localeCompare(..., options) builds a new one on every call, which made the sort slow.
    const temuSkuCollator = new Intl.Collator(undefined, { sensitivity: 'base', numeric: false });
    function temuListingSkuSequence(a, b) {
        const parentA = String((a && (a.Parent || a.parent)) || '').replace(/^PARENT\s+/i, '').trim();
        const parentB = String((b && (b.Parent || b.parent)) || '').replace(/^PARENT\s+/i, '').trim();
        const parentCmp = temuSkuCollator.compare(parentA, parentB);
        if (parentCmp !== 0) return parentCmp;
        const sumA = !!(a && a.is_parent_summary), sumB = !!(b && b.is_parent_summary);
        if (sumA !== sumB) return sumA ? 1 : -1; // SKUs on top, the PARENT summary below them
        const skuA = String((a && (a['(Child) sku'] || a.sku)) || '');
        const skuB = String((b && (b['(Child) sku'] || b.sku)) || '');
        return temuSkuCollator.compare(skuA, skuB);
    }

    // Temu Price above the LMP or above the same SKU's price on Amazon / eBay 1-3 / TikTok 1-2 is a pricing issue:
    // a red triangle goes on Temu Price and on every price Temu is out of line with; hover shows the issue.
    const NTO_TEMU_ALERT_FIELDS = {
        amz_prc: 'Amazon', ebay1_prc: 'eBay 1', ebay2_prc: 'eBay 2', ebay3_prc: 'eBay 3',
        tiktok1_prc: 'TikTok 1', tiktok2_prc: 'TikTok 2'
    };
    function ntoTemuLivePrice(row) {
        return parseFloat(row && (row.t_price || row.temu_price)) || 0;
    }
    /** Every price this SKU's Temu Price is higher than: [{key, label, price}]. Parent (averaged) rows only check the LMP. */
    function ntoTemuPriceIssues(row) {
        const out = [];
        if (!row || row.is_parent_summary) return out;
        const temu = ntoTemuLivePrice(row);
        if (!(temu > 0)) return out;
        const lmp = temuBadgeLmpValue(row);
        if (lmp > 0 && temu - lmp > 0.005) {
            // Compared on the same basis the old Price triangle used (row.lmp, the LMP in Temu recovery terms).
            const raw = parseFloat(row.lmp_raw) || 0;
            out.push({
                key: 'lmp', label: 'LMP', price: lmp,
                note: (raw > 0 && Math.abs(raw - lmp) > 0.005) ? ' (LMP column $' + raw.toFixed(2) + ' = $' + lmp.toFixed(2) + ' in Temu recovery terms)' : ''
            });
        }
        if (row._nto_agg) return out;
        Object.keys(NTO_TEMU_ALERT_FIELDS).forEach(function(f) {
            const p = parseFloat(row[f]) || 0;
            if (p > 0 && temu - p > 0.005) out.push({ key: f, label: NTO_TEMU_ALERT_FIELDS[f] + ' price', price: p });
        });
        return out;
    }
    function ntoTemuAlertTri(title) {
        return ' <i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;cursor:help;" title="'
            + String(title).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/\n/g, '&#10;') + '"></i>';
    }
    /** Triangle for the Temu Price cell: lists every price Temu is higher than. */
    function ntoTemuPriceAlertHtml(row) {
        const issues = ntoTemuPriceIssues(row);
        if (!issues.length) return '';
        const temu = ntoTemuLivePrice(row);
        return ntoTemuAlertTri(issues.map(function(i) {
            return 'Temu price $' + temu.toFixed(2) + ' is higher than ' + i.label + ' $' + i.price.toFixed(2) + (i.note || '');
        }).join('\n'));
    }
    /** Triangle for the price cell Temu is out of line with (key = 'lmp' or a *_prc field). */
    function ntoTemuAffectedAlertHtml(row, key) {
        const hit = ntoTemuPriceIssues(row).filter(function(i) { return i.key === key; })[0];
        if (!hit) return '';
        return ntoTemuAlertTri('Temu price $' + ntoTemuLivePrice(row).toFixed(2) + ' is higher than this '
            + hit.label + ' $' + hit.price.toFixed(2) + (hit.note || ''));
    }

    // ===================== Price Alerts modal: edit S PRC / match Temu S PRC to eBay S PRC =====================
    function ntoPaEsc(v) {
        return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function ntoPaMoney(v) {
        const n = parseFloat(v);
        return n > 0 ? '$' + n.toFixed(2) : '<span class="text-muted">—</span>';
    }
    /** Child SKU rows that carry at least one price alert. */
    function ntoPaAlertRows() {
        const out = [];
        chPromoEachTableRow(function(row, d) {
            if (!chPromoIsChildRow(d)) return;
            if (ntoTemuPriceIssues(d).length) out.push({ row: row, d: d });
        });
        out.sort(function(a, b) { return temuListingSkuSequence(a.d, b.d); });
        return out;
    }
    /** The eBay S PRC to match: one eBay channel, or the lowest of the three. 0 when there is none. */
    function ntoPaEbaySprice(d, source) {
        const vals = { ebay1: parseFloat(d.ebay1_sprice) || 0, ebay2: parseFloat(d.ebay2_sprice) || 0, ebay3: parseFloat(d.ebay3_sprice) || 0 };
        if (source && source !== 'lowest') return vals[source] > 0 ? vals[source] : 0;
        const pos = [vals.ebay1, vals.ebay2, vals.ebay3].filter(function(v) { return v > 0; });
        return pos.length ? Math.min.apply(null, pos) : 0;
    }
    function ntoPaRender() {
        const items = ntoPaAlertRows();
        document.getElementById('nto-pa-count').textContent = items.length.toLocaleString();
        const body = document.getElementById('nto-pa-body');
        if (!items.length) {
            body.innerHTML = '<tr><td colspan="11" class="text-center text-muted py-3">No price alerts.</td></tr>';
            return;
        }
        body.innerHTML = items.map(function(it) {
            const d = it.d;
            const sku = chPromoSku(d);
            const sp = temuDisplayedSprice(d);
            const manual = !!d.nto_manual_sprice;
            const issues = ntoTemuPriceIssues(d).map(function(i) { return i.label + ' $' + i.price.toFixed(2); }).join(', ');
            return '<tr data-sku="' + ntoPaEsc(sku) + '">'
                + '<td class="fw-semibold">' + ntoPaEsc(sku) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(ntoTemuLivePrice(d)) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(temuBadgeLmpValue(d)) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(d.ebay1_prc) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(d.ebay2_prc) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(d.ebay3_prc) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(d.ebay1_sprice) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(d.ebay2_sprice) + '</td>'
                + '<td class="text-end">' + ntoPaMoney(d.ebay3_sprice) + '</td>'
                + '<td style="min-width:120px;"><input type="number" step="0.01" min="0" class="form-control form-control-sm nto-pa-sprice"'
                + ' data-sku="' + ntoPaEsc(sku) + '" value="' + (sp > 0 ? sp.toFixed(2) : '') + '"'
                + (manual ? ' style="border-color:#6f42c1;background:#f6f0ff;" title="Typed / matched by hand"' : ' title="Edit to set your own S PRC"') + '></td>'
                + '<td class="text-danger" style="font-size:11.5px;">Temu above: ' + ntoPaEsc(issues) + '</td>'
                + '</tr>';
        }).join('');
    }
    function ntoOpenPriceAlertModal() {
        ntoPaRender();
        document.getElementById('nto-pa-status').textContent = '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('ntoPriceAlertModal')).show();
    }
    window.ntoOpenPriceAlertModal = ntoOpenPriceAlertModal;

    /** Save one SKU's hand-set S PRC (0 / empty = clear it, the rule takes over again). */
    function ntoPaSaveOne(row, price) {
        const d = row.getData();
        const sku = chPromoSku(d);
        const update = price > 0
            ? { sku: sku, sprice: price, lp: parseFloat(d.lp) || 0, ship: parseFloat(d.temu_ship) || 0, sprc_dil: 0, manual: true }
            : { sku: sku, sprice: 0 };
        return ntoSaveSpriceChunks([update]).then(function() {
            if (price > 0) {
                row.update(Object.assign(chPromoSpricePatch(price), { nto_manual_sprice: true, sprc_dil: price }));
            } else {
                chPromoWipeSpriceRow(row);
                row.update({ nto_manual_sprice: false });
            }
            ntoRepaintNow();
        });
    }
    $(document).on('change', '#nto-pa-body .nto-pa-sprice', function() {
        const input = this;
        const sku = input.getAttribute('data-sku');
        const found = ntoPaAlertRows().filter(function(it) { return chPromoSku(it.d) === sku; })[0];
        if (!found) return;
        const raw = String(input.value || '').trim();
        const price = raw === '' ? 0 : +parseFloat(raw).toFixed(2);
        if (raw !== '' && !(price >= 0)) { showToast('Enter a valid S PRC', 'error'); return; }
        const status = document.getElementById('nto-pa-status');
        input.disabled = true;
        ntoPaSaveOne(found.row, price).then(function() {
            showToast(price > 0 ? sku + ' S PRC saved: $' + price.toFixed(2) : sku + ' S PRC cleared (rule applies)', 'success');
            status.textContent = '';
            ntoPaRender();
        }).catch(function() {
            showToast('Could not save S PRC for ' + sku, 'error');
            input.disabled = false;
        });
    });

    /** Clear every saved S PRC, then set the S PRC of the alert SKUs to their eBay S PRC. */
    async function ntoPaMatchToEbay() {
        const source = document.getElementById('nto-pa-source').value;
        const alerts = ntoPaAlertRows();
        if (!alerts.length) { showToast('No price alerts to match', 'info'); return; }
        const matches = [];
        alerts.forEach(function(it) {
            const p = ntoPaEbaySprice(it.d, source);
            if (p > 0) matches.push({ row: it.row, d: it.d, price: p });
        });
        if (!matches.length) { showToast('None of the alert SKUs has an eBay S PRC', 'error'); return; }
        if (!confirm('This clears the saved S PRC on every SKU first, then sets the S PRC of ' + matches.length.toLocaleString()
            + ' alert SKU(s) to their eBay S PRC.\n\nNothing is pushed to Temu. Continue?')) return;

        const btn = document.getElementById('nto-pa-match-btn');
        const status = document.getElementById('nto-pa-status');
        btn.disabled = true;
        try {
            // 1) clear the whole S PRC column
            status.textContent = 'Clearing S PRC…';
            const wipe = [];
            const wipeRows = [];
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsChildRow(d)) return;
                const sku = chPromoSku(d);
                if (!sku) return;
                wipe.push({ sku: sku, sprice: 0 });
                wipeRows.push(row);
            });
            await ntoSaveSpriceChunks(wipe);
            const blocked = table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                wipeRows.forEach(function(row) { chPromoWipeSpriceRow(row); row.update({ nto_manual_sprice: false }); });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            // 2) apply the eBay S PRC
            status.textContent = 'Applying eBay S PRC…';
            await ntoSaveSpriceChunks(matches.map(function(m) {
                return { sku: chPromoSku(m.d), sprice: m.price, lp: parseFloat(m.d.lp) || 0, ship: parseFloat(m.d.temu_ship) || 0, sprc_dil: 0, manual: true };
            }));
            if (blocked) table.blockRedraw();
            try {
                matches.forEach(function(m) {
                    m.row.update(Object.assign(chPromoSpricePatch(m.price), { nto_manual_sprice: true, sprc_dil: m.price }));
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            ntoRepaintNow();
            ntoPaRender();
            status.textContent = '';
            showToast('S PRC cleared, then ' + matches.length.toLocaleString() + ' SKU(s) set to their eBay S PRC (' + (alerts.length - matches.length) + ' had none)', 'success');
        } catch (err) {
            status.textContent = '';
            showToast('Match failed: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
        } finally {
            btn.disabled = false;
        }
    }
    // ===================== Match Price modal: one compared channel at a time =====================
    /**
     * One entry per compared price: the six channels, the LMP, and 'lowest' (the lowest of those seven for each SKU).
     * items = SKUs Temu is priced above on that price, with the price to match. Loss = S PRC at that price is below cost.
     */
    function ntoMpStats() {
        const out = {};
        Object.keys(NTO_TEMU_ALERT_FIELDS).forEach(function(f) {
            out[f] = { label: NTO_TEMU_ALERT_FIELDS[f], priced: 0, items: [], loss: 0, matched: 0 };
        });
        out.lmp = { label: 'LMP', priced: 0, items: [], loss: 0, matched: 0 };
        out.lowest6 = { label: 'Lowest of 6 channels (no LMP)', priced: 0, items: [], loss: 0, matched: 0, lowest: true };
        out.lowest = { label: 'Lowest of all 7', priced: 0, items: [], loss: 0, matched: 0, lowest: true };
        chPromoEachTableRow(function(row, d) {
            if (!chPromoIsChildRow(d)) return;
            const issues = ntoTemuPriceIssues(d);
            const hits = {};
            issues.forEach(function(i) { hits[i.key] = true; });
            const prices = {};
            Object.keys(NTO_TEMU_ALERT_FIELDS).forEach(function(f) { prices[f] = parseFloat(d[f]) || 0; });
            prices.lmp = parseFloat(temuBadgeLmpValue(d)) || 0;
            let lowestPrice = 0;
            let lowest6Price = 0;
            Object.keys(prices).forEach(function(f) {
                const p = prices[f];
                if (!(p > 0)) return;
                if (!(lowestPrice > 0) || p < lowestPrice) lowestPrice = p;
                if (f !== 'lmp' && (!(lowest6Price > 0) || p < lowest6Price)) lowest6Price = p;
                out[f].priced++;
                if (!hits[f]) return;
                const parts = temuSpriceCalcParts(d, p);
                const loses = !!(parts && parts.sgroi != null && parts.sgroi < 0);
                if (loses) out[f].loss++;
                if (d.nto_manual_sprice && Math.abs(ntoSavedSprice(d) - p) < 0.015) out[f].matched++;
                out[f].items.push({ row: row, d: d, price: +p.toFixed(2), loses: loses });
            });
            if (lowest6Price > 0) {
                out.lowest6.priced++;
                // Temu must be above at least one of the six channel prices (an LMP-only alert does not count here).
                if (issues.some(function(i) { return i.key !== 'lmp'; })) {
                    const l6 = temuSpriceCalcParts(d, lowest6Price);
                    const l6Loses = !!(l6 && l6.sgroi != null && l6.sgroi < 0);
                    if (l6Loses) out.lowest6.loss++;
                    if (d.nto_manual_sprice && Math.abs(ntoSavedSprice(d) - lowest6Price) < 0.015) out.lowest6.matched++;
                    out.lowest6.items.push({ row: row, d: d, price: +lowest6Price.toFixed(2), loses: l6Loses });
                }
            }
            if (!(lowestPrice > 0)) return;
            out.lowest.priced++;
            if (!issues.length) return; // Temu is not above any of the seven
            const lp = temuSpriceCalcParts(d, lowestPrice);
            const lowLoses = !!(lp && lp.sgroi != null && lp.sgroi < 0);
            if (lowLoses) out.lowest.loss++;
            if (d.nto_manual_sprice && Math.abs(ntoSavedSprice(d) - lowestPrice) < 0.015) out.lowest.matched++;
            out.lowest.items.push({ row: row, d: d, price: +lowestPrice.toFixed(2), loses: lowLoses });
        });
        return out;
    }
    function ntoMpRender() {
        const stats = ntoMpStats();
        document.getElementById('nto-mp-body').innerHTML = Object.keys(stats).map(function(f) {
            const s = stats[f];
            const n = s.items.length;
            return '<tr' + (s.lowest ? ' class="table-light fw-bold"' : '') + '>'
                + '<td class="fw-semibold">' + ntoPaEsc(s.label) + '</td>'
                + '<td class="text-end">' + s.priced.toLocaleString() + '</td>'
                + '<td class="text-end ' + (n ? 'text-danger fw-bold' : 'text-muted') + '">' + n.toLocaleString() + '</td>'
                + '<td class="text-end ' + (s.loss ? 'text-warning fw-bold' : 'text-muted') + '">' + s.loss.toLocaleString() + '</td>'
                + '<td class="text-end">' + s.matched.toLocaleString() + '</td>'
                + '<td class="text-center"><button type="button" class="btn btn-sm ' + (s.lowest ? 'btn-danger' : 'btn-outline-danger') + ' py-0 nto-mp-apply" data-field="' + f + '"'
                + (n ? '' : ' disabled') + '>' + (f === 'lowest6' ? 'Match Lowest 6 S PRC' : (s.lowest ? 'Match Lowest S PRC' : 'Match to ' + ntoPaEsc(s.label))) + '</button></td>'
                + '</tr>';
        }).join('');
    }
    function ntoMpIsLowest6(s) { return !!(s && s.lowest && String(s.label).indexOf('6 channels') !== -1); }
    async function ntoMpApply(field) {
        const stats = ntoMpStats();
        const s = stats[field];
        if (!s) return;
        const skipLoss = document.getElementById('nto-mp-skip-loss').checked;
        const todo = s.items.filter(function(it) { return !(skipLoss && it.loses); });
        const skipped = s.items.length - todo.length;
        if (!todo.length) { showToast('Nothing to match for ' + s.label + (skipped ? ' (' + skipped + ' would lose money)' : ''), 'info'); return; }
        if (!confirm('Set the Temu S PRC of ' + todo.length.toLocaleString() + ' SKU(s) to their ' + (ntoMpIsLowest6(s) ? 'lowest of the 6 channel prices (LMP not included)' : (s.lowest ? 'lowest of the 7 compared prices (6 channels + LMP)' : s.label + ' price'))
            + (skipped ? ' (' + skipped.toLocaleString() + ' skipped: loss)' : '') + '?\n\nNothing is pushed to Temu.')) return;
        const status = document.getElementById('nto-mp-status');
        const buttons = document.querySelectorAll('#nto-mp-body .nto-mp-apply');
        buttons.forEach(function(b) { b.disabled = true; });
        status.textContent = 'Saving ' + todo.length.toLocaleString() + ' S PRC…';
        try {
            await ntoSaveSpriceChunks(todo.map(function(it) {
                return { sku: chPromoSku(it.d), sprice: it.price, lp: parseFloat(it.d.lp) || 0, ship: parseFloat(it.d.temu_ship) || 0, sprc_dil: 0, manual: true };
            }));
            const blocked = table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                todo.forEach(function(it) {
                    it.row.update(Object.assign(chPromoSpricePatch(it.price), { nto_manual_sprice: true, sprc_dil: it.price }));
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            ntoRepaintNow();
            showToast(todo.length.toLocaleString() + ' SKU(s): Temu S PRC matched to ' + s.label + (skipped ? ', ' + skipped + ' skipped (loss)' : ''), 'success');
        } catch (err) {
            showToast('Match failed: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
        } finally {
            status.textContent = '';
            ntoMpRender();
        }
    }
    function ntoOpenMatchPriceModal() {
        ntoMpRender();
        document.getElementById('nto-mp-status').textContent = '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('ntoMatchPriceModal')).show();
    }
    $(document).on('click', '#newtemuone-match-price-btn', function() { ntoOpenMatchPriceModal(); });

    /**
     * Clear the saved S PRC (hand-set / matched ones too). The rules fill S PRC again.
     * Ticked rows only when some are ticked; every SKU when none is ticked (or all of them are).
     */
    async function ntoClearAllSprice() {
        const wipe = [];
        const wipeRows = [];
        let manual = 0;
        const picked = ((table && typeof table.getSelectedRows === 'function') ? table.getSelectedRows() : []).filter(function(row) {
            return chPromoIsChildRow(row.getData() || {});
        });
        const add = function(row, d) {
            if (!chPromoIsChildRow(d)) return;
            const sku = chPromoSku(d);
            if (!sku) return;
            if (d.nto_manual_sprice) manual++;
            wipe.push({ sku: sku, sprice: 0, cleared: true }); // cleared: stays blank across reloads
            wipeRows.push(row);
        };
        if (picked.length) {
            picked.forEach(function(row) { add(row, row.getData() || {}); });
        } else {
            chPromoEachTableRow(function(row, d) { add(row, d); });
        }
        const scope = picked.length ? 'the ' + wipe.length.toLocaleString() + ' selected' : 'all ' + wipe.length.toLocaleString();
        if (!wipe.length) { showToast('No SKUs to clear', 'info'); return; }
        if (!confirm('Clear the saved S PRC of ' + scope + ' SKU(s)'
            + (manual ? ', including ' + manual.toLocaleString() + ' set by hand / matched' : '')
            + '?\n\nThey stay blank until you reload the page or switch the S PRC rule. Nothing is pushed to Temu.')) return;
        const btn = document.getElementById('newtemuone-clear-sprice-btn');
        const html = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Clearing…';
        // The S PRC cell repaints the live rule price when nothing is stored, so remember the cleared SKUs (no refill).
        const clearedSet = window.amzSpriceClearedSkus || (window.amzSpriceClearedSkus = new Set());
        wipe.forEach(function(w) { clearedSet.add(String(w.sku).trim().toUpperCase()); });
        // Same as Amazon: wipe the grid first so the clear is instant, then save to the server in the background.
        // row.update() costs ~6 ms per row (1000+ SKUs = a 14 s freeze), so write the data objects directly and repaint once.
        wipeRows.forEach(function(row) {
            const d = row.getData();
            if (d) Object.assign(d, ntoWipeSpricePatch(), { nto_manual_sprice: false, nto_cleared: true });
        });
        ntoRepaintNow();
        if ($('#ntoPriceAlertModal').hasClass('show')) ntoPaRender();
        if ($('#ntoMatchPriceModal').hasClass('show')) ntoMpRender();
        btn.disabled = false;
        btn.innerHTML = html;
        showToast('S PRC cleared on ' + wipe.length.toLocaleString() + ' ' + (picked.length ? 'selected ' : '') + 'SKU(s)', 'success');
        try {
            await ntoSaveSpriceChunks(wipe);
        } catch (err) {
            showToast('Clear was not saved: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
        }
    }
    $(document).on('click', '#newtemuone-clear-sprice-btn', function() { ntoClearAllSprice(); });

    // ===================== Prc Mode: Decrease / Increase / Same Price / Target SNROI% / Target SGROI% on the ticked rows =====================
    // The new S PRC is saved as a hand-set S PRC (like the Price Alerts modal): it stays exactly as set, nothing is pushed to Temu.
    let ntoPrcMode = null; // 'decrease' | 'increase' | 'same' | 'target_snroi' | 'target_sgroi' | null
    function ntoPrcSelectedChildRows() {
        return ((table && typeof table.getSelectedRows === 'function') ? table.getSelectedRows() : []).filter(function(row) {
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            return !d.is_parent_summary && sku && sku.toUpperCase().indexOf('PARENT') === -1;
        });
    }
    function ntoPrcRetailRound(price) {
        if (price < 20.99) return +price.toFixed(2);
        return +(Math.ceil(price) - 0.01).toFixed(2);
    }
    function ntoPrcRetailRound49(price) {
        if (price < 20.99) return +price.toFixed(2);
        return +(Math.ceil(price) - 0.51).toFixed(2);
    }
    /**
     * S PRC that makes SGROI% / SNROI% equal the target (inverse of the S columns):
     *   SGROI% = (S PRC × 0.88 × margin − Ship − LP) ÷ LP,  SNROI% = SGROI% − Ads% × S PRC ÷ LP
     */
    function ntoPrcTargetPrice(d, targetPct, kind) {
        const t = parseFloat(targetPct);
        const lp = parseFloat(d && d.lp) || 0;
        if (!isFinite(t) || !(lp > 0)) return 0;
        const ship = parseFloat(d.temu_ship) || 0;
        const adsFrac = (kind === 'snroi') ? ((parseFloat(temuAdsPercentForNet()) || 0) / 100) : 0;
        const denom = (TEMU_S_RECOVERY_RATE * temuRowMargin(d)) - adsFrac;
        if (!(denom > 0)) return 0;
        const price = (lp * (1 + t / 100) + ship) / denom;
        return (isFinite(price) && price > 0) ? +price.toFixed(2) : 0;
    }
    function ntoPrcModeLabel(mode) {
        return mode === 'decrease' ? 'Decrease' : mode === 'increase' ? 'Increase' : mode === 'same' ? 'Same Price'
            : mode === 'target_snroi' ? 'Target SNROI%' : mode === 'target_sgroi' ? 'Target SGROI%' : '';
    }
    function ntoPrcCount() {
        const n = ntoPrcSelectedChildRows().length;
        $('#nto-prc-count').text(n > 0 ? '(' + n + ' SKU' + (n > 1 ? 's' : '') + ' selected)' : '(tick SKUs in the table)');
    }
    function ntoPrcUi() {
        const $btn = $('#nto-prc-btn');
        $btn.removeClass('btn-primary btn-warning btn-success btn-info');
        const $bar = $('#nto-prc-bar');
        const $in = $('#nto-prc-input');
        if (!ntoPrcMode) {
            $btn.addClass('btn-primary').html('<i class="fas fa-percent"></i>');
            $bar.addClass('d-none').removeClass('d-inline-flex');
            return;
        }
        $bar.removeClass('d-none').addClass('d-inline-flex');
        $('#nto-prc-apply').html('<i class="fas fa-check"></i> Apply ' + ntoPrcModeLabel(ntoPrcMode));
        if (ntoPrcMode === 'decrease' || ntoPrcMode === 'increase') {
            $btn.addClass(ntoPrcMode === 'decrease' ? 'btn-warning' : 'btn-success')
                .html('<i class="fas fa-' + (ntoPrcMode === 'decrease' ? 'minus' : 'plus') + '-circle"></i> ' + ntoPrcModeLabel(ntoPrcMode));
            $('#nto-prc-type-wrap').show();
            $('#nto-prc-label').text('By how much:');
            $in.attr({ placeholder: 'e.g. 10 or 2.50', min: '0' });
        } else if (ntoPrcMode === 'same') {
            $btn.addClass('btn-info').html('<i class="fas fa-equals"></i> Same Price');
            $('#nto-prc-type-wrap').hide();
            $('#nto-prc-label').text('Same Price ($):');
            $in.attr({ placeholder: 'e.g. 19.99', min: '0' });
        } else {
            const lbl = ntoPrcMode === 'target_snroi' ? 'SNROI' : 'SGROI';
            $btn.addClass('btn-info').html('<i class="fas fa-bullseye"></i> Target ' + lbl + '%');
            $('#nto-prc-type-wrap').hide();
            $('#nto-prc-label').text('Target ' + lbl + ' (%):');
            $in.attr('placeholder', 'e.g. 25 (can be negative)').removeAttr('min');
        }
        ntoPrcCount();
    }
    $(document).on('click', '#nto-prc-dropdown a[data-mode]', function(e) {
        e.preventDefault();
        const mode = String($(this).data('mode'));
        ntoPrcMode = (mode === 'cancel') ? null : mode;
        $('#nto-prc-input').val('');
        ntoPrcUi();
    });
    $(document).on('change', '.tabulator input[type="checkbox"]', function() {
        if (ntoPrcMode) setTimeout(ntoPrcCount, 0);
    });
    async function ntoPrcApply() {
        if (!ntoPrcMode) { showToast('Pick a Prc Mode first', 'error'); return; }
        const raw = String($('#nto-prc-input').val() || '').trim().replace(',', '.');
        const v = parseFloat(raw);
        const isTarget = (ntoPrcMode === 'target_snroi' || ntoPrcMode === 'target_sgroi');
        if (raw === '' || isNaN(v)) { showToast(isTarget ? 'Please enter the target %' : (ntoPrcMode === 'same' ? 'Please enter a price' : 'Please enter a value (% or $)'), 'error'); return; }
        if (!isTarget && v < 0) { showToast('Please enter a valid positive number', 'error'); return; }
        if (ntoPrcMode === 'same' && !(v > 0)) { showToast('Please enter a valid positive price', 'error'); return; }
        const type = $('#nto-prc-type').val();
        if ((ntoPrcMode === 'decrease' || ntoPrcMode === 'increase') && type === 'percentage' && v > 100) { showToast('Percentage cannot exceed 100', 'error'); return; }
        const rows = ntoPrcSelectedChildRows();
        if (!rows.length) { showToast('Please select at least one SKU', 'error'); return; }

        const items = [];
        let skipped = 0;
        rows.forEach(function(row) {
            const d = row.getData() || {};
            const base = ntoTemuLivePrice(d);
            let p = 0;
            if (isTarget) {
                p = ntoPrcTargetPrice(d, v, ntoPrcMode === 'target_snroi' ? 'snroi' : 'sgroi');
            } else if (ntoPrcMode === 'same') {
                p = +Math.max(0.01, v).toFixed(2);
            } else if (base > 0) {
                const up = (ntoPrcMode === 'increase');
                let n = (type === 'percentage')
                    ? base * (up ? 1 + v / 100 : 1 - v / 100)
                    : (up ? base + v : Math.max(0.01, base - v));
                n = ntoPrcRetailRound(Math.max(0.01, n));
                if (n.toFixed(2) === base.toFixed(2)) n = ntoPrcRetailRound49(n);
                p = +n.toFixed(2);
            }
            if (p > 0) items.push({ row: row, d: d, price: p }); else skipped++;
        });
        if (!items.length) { showToast('Nothing to apply: no price could be worked out for the selected SKUs (missing LP / price)', 'error'); return; }

        const $btn = $('#nto-prc-apply');
        const html = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying…');
        try {
            await ntoSaveSpriceChunks(items.map(function(it) {
                return { sku: chPromoSku(it.d), sprice: it.price, lp: parseFloat(it.d.lp) || 0, ship: parseFloat(it.d.temu_ship) || 0, sprc_dil: 0, manual: true };
            }));
            const blocked = table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                items.forEach(function(it) {
                    it.row.update(Object.assign(chPromoSpricePatch(it.price), { nto_manual_sprice: true, sprc_dil: it.price }));
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            ntoRepaintNow();
            $('#nto-prc-input').val('');
            showToast(ntoPrcModeLabel(ntoPrcMode) + (isTarget ? ' ' + v + '%' : '') + ' applied to ' + items.length.toLocaleString() + ' SKU(s)'
                + (skipped ? ', ' + skipped + ' skipped (missing LP / price)' : ''), skipped ? 'info' : 'success');
        } catch (err) {
            showToast('Prc Mode failed: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
        } finally {
            $btn.prop('disabled', false).html(html);
        }
    }
    $(document).on('click', '#nto-prc-apply', function() { ntoPrcApply(); });
    $(document).on('keypress', '#nto-prc-input', function(e) { if (e.which === 13) ntoPrcApply(); });
    $(document).on('click', '#nto-mp-body .nto-mp-apply', function() { ntoMpApply(this.getAttribute('data-field')); });

    // ===================== Sugg Rec B Prc: S PRC = Rec Recom for the ticked rows (same idea as Sugg Amz Prc on Macy's / Best Buy) =====================
    /** Rec Recom = Recom B Prc on the Price scale. Prefer the painted Rec Recom; fall back to the inverse of S Base Prc. */
    function ntoSuggRecRecomPrice(d) {
        const rec = parseFloat(d && d.recommended_price) || 0;
        if (rec > 0) return +rec.toFixed(2);
        const base = parseFloat(d && d.recommended_base_price) || 0;
        return (typeof ntoRecomPriceFromBase === 'function') ? ntoRecomPriceFromBase(base) : 0;
    }
    async function ntoSuggRecBprcApply() {
        const $btn = $('#nto-sugg-rec-bprc-btn');
        if ($btn.prop('disabled')) return;
        const rows = ntoPrcSelectedChildRows();
        if (!rows.length) {
            showToast('Tick the SKUs in the left checkbox column first, then click Sugg Rec B Prc', 'error');
            return;
        }
        const items = [];
        let noRec = 0;
        rows.forEach(function(row) {
            const d = row.getData() || {};
            const price = ntoSuggRecRecomPrice(d);
            if (price > 0) items.push({ row: row, d: d, price: price });
            else noRec++;
        });
        if (!items.length) {
            showToast('No Rec Recom / Recom B Prc found for the selected SKU(s)', 'warning');
            return;
        }
        const origHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
        try {
            await ntoSaveSpriceChunks(items.map(function(it) {
                return { sku: chPromoSku(it.d), sprice: it.price, lp: parseFloat(it.d.lp) || 0, ship: parseFloat(it.d.temu_ship) || 0, sprc_dil: 0, manual: true };
            }));
            const blocked = table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                items.forEach(function(it) {
                    it.row.update(Object.assign(chPromoSpricePatch(it.price), { nto_manual_sprice: true, sprc_dil: it.price }));
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            ntoRepaintNow();
            showToast('Rec Recom applied to ' + items.length.toLocaleString() + ' SKU(s)'
                + (noRec ? ' (' + noRec + ' had no Recom B Prc)' : ''), 'success');
        } catch (err) {
            showToast('Sugg Rec B Prc failed: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
        } finally {
            $btn.prop('disabled', false).html(origHtml);
        }
    }
    $(document).on('click', '#nto-sugg-rec-bprc-btn', function() { ntoSuggRecBprcApply(); });

    // ===================== Recom: push Recom B Prc as the base price for the SKUs that meet the rules =====================
    const NTO_RECOM_RULES_URL = '{{ url("/new-temuone-recom-rules") }}';
    let ntoRecomRules = @json($newtemuoneRecomRules ?? new \stdClass);
    const NTO_RECOM_LIST_MAX = 300;

    function ntoRecomNum(id) {
        const raw = String(document.getElementById(id).value || '').trim();
        const n = parseFloat(raw);
        return (raw !== '' && isFinite(n)) ? n : null;
    }
    function ntoRecomReadForm() {
        return {
            min_dil: ntoRecomNum('nto-rc-mindil'),
            max_dil: ntoRecomNum('nto-rc-maxdil'),
            min_sales: ntoRecomNum('nto-rc-minsales'),
            max_sales: ntoRecomNum('nto-rc-maxsales'),
            min_groi: ntoRecomNum('nto-rc-groi'),
            min_gprft: ntoRecomNum('nto-rc-gprft'),
            min_npft: ntoRecomNum('nto-rc-npft'),
            min_nroi: ntoRecomNum('nto-rc-nroi'),
            direction: document.getElementById('nto-rc-direction').value || 'any',
            max_change_pct: ntoRecomNum('nto-rc-maxchg'),
            need_inv: document.getElementById('nto-rc-inv').checked,
            set_sprice: document.getElementById('nto-rc-setsprice').checked
        };
    }
    function ntoRecomFillForm(r) {
        r = r || {};
        const put = function(id, v) { document.getElementById(id).value = (v == null || v === '') ? '' : v; };
        put('nto-rc-mindil', r.min_dil);
        put('nto-rc-maxdil', r.max_dil);
        put('nto-rc-minsales', r.min_sales);
        put('nto-rc-maxsales', r.max_sales);
        put('nto-rc-groi', r.min_groi);
        put('nto-rc-gprft', r.min_gprft);
        put('nto-rc-npft', r.min_npft);
        put('nto-rc-nroi', r.min_nroi);
        put('nto-rc-maxchg', r.max_change_pct);
        document.getElementById('nto-rc-direction').value = r.direction || 'any';
        document.getElementById('nto-rc-inv').checked = r.need_inv !== false;
        document.getElementById('nto-rc-setsprice').checked = r.set_sprice !== false;
    }

    /** Every SKU with a Recom B Prc, with whether it meets the rules. Rows already at Recom B Prc are left out. */
    const NTO_RECOM_RULE_ORDER = ['dil', 'sales', 'inv', 'groi', 'gprft', 'npft', 'nroi', 'direction', 'maxchg'];
    // Recom B Prc typed into the modal list (by SKU, upper case). It replaces Temu's value for this session only:
    // the rules, the profit % columns, the Apply tab and the push all use it.
    const ntoRecomEdits = {};
    /**
     * Set (value > 0) or clear (null) edited Recom B Prc values, { SKU_UPPER: value|null }. The grid row is updated too so the
     * Recom B Prc / Rec Recom / Recom profit columns show it; Temu's own value is kept in nto_rec_orig so Reset can restore it.
     */
    function ntoRecomSetEdits(changes) {
        const found = {};
        chPromoEachTableRow(function(row, d) {
            if (!chPromoIsChildRow(d)) return;
            const k = String(chPromoSku(d)).toUpperCase();
            if (Object.prototype.hasOwnProperty.call(changes, k)) found[k] = { row: row, d: d };
        });
        const blocked = table && typeof table.blockRedraw === 'function';
        if (blocked) table.blockRedraw();
        try {
            Object.keys(changes).forEach(function(k) {
                const v = changes[k];
                const t = found[k];
                if (v > 0) {
                    ntoRecomEdits[k] = v;
                    if (t) {
                        const orig = t.d.nto_rec_orig != null ? t.d.nto_rec_orig : (parseFloat(t.d.recommended_base_price) || 0);
                        t.row.update({ nto_rec_orig: orig, recommended_base_price: v, recommended_price: ntoRecomPriceFromBase(v) });
                    }
                } else {
                    delete ntoRecomEdits[k];
                    if (t && t.d.nto_rec_orig != null) {
                        const o = parseFloat(t.d.nto_rec_orig) || 0;
                        t.row.update({ recommended_base_price: o > 0 ? o : null, recommended_price: o > 0 ? ntoRecomPriceFromBase(o) : null, nto_rec_orig: null });
                    }
                }
            });
        } finally {
            if (blocked) table.restoreRedraw();
        }
    }
    function ntoRecomScan(rules) {
        const out = { total: 0, withRec: 0, same: 0, candidates: 0, alone: {}, cumulative: {}, items: [] };
        NTO_RECOM_RULE_ORDER.forEach(function(k) { out.alone[k] = 0; out.cumulative[k] = 0; });
        chPromoEachTableRow(function(row, d0) {
            if (!chPromoIsChildRow(d0)) return;
            out.total++;
            const ov = ntoRecomEdits[String(chPromoSku(d0)).toUpperCase()];
            const edited = ov > 0;
            // d is what the profit helpers read; with an edit it carries the edited Recom B Prc.
            const d = edited ? Object.assign({}, d0, { recommended_base_price: ov }) : d0;
            const rec = parseFloat(d.recommended_base_price) || 0;
            if (!(rec > 0)) return;
            out.withRec++;
            const live = parseFloat(d.base_price) || 0;
            if ((live > 0 && ntoMoneyEq(live, rec)) || ntoMoneyEq(d.nto_pushed_base, rec)) { out.same++; return; }
            const inv = parseFloat(d.INV != null ? d.INV : d.inventory) || 0;
            const change = live > 0 ? ((rec - live) / live) * 100 : null;
            const m = {
                groi: temuRecomGroiPercent(d),
                gprft: temuRecomGpftPercent(d),
                npft: temuRecomNpftPercent(d),
                nroi: temuRecomNroiPercent(d)
            };
            // Which rules this SKU passes (a rule that is not set always passes).
            const pass = {};
            // Rule 1: the Dil% column value must sit inside the band (both ends included).
            const dil = (typeof chPromoDil === 'function') ? chPromoDil(d) : (parseFloat(d['Dil%']) || 0);
            pass.dil = !((rules.min_dil != null && dil < rules.min_dil - 0.0001) || (rules.max_dil != null && dil > rules.max_dil + 0.0001));
            // Rule 2: Temu L30 sales (units) inside the band, both ends included.
            const sales = parseFloat(d.temu_l30) || 0;
            pass.sales = !((rules.min_sales != null && sales < rules.min_sales - 0.0001) || (rules.max_sales != null && sales > rules.max_sales + 0.0001));
            // Rule 3: skip SKUs with INV = 0.
            pass.inv = !(rules.need_inv && !(inv > 0));
            [['min_groi', 'groi'], ['min_gprft', 'gprft'], ['min_npft', 'npft'], ['min_nroi', 'nroi']].forEach(function(p) {
                pass[p[1]] = rules[p[0]] == null || (m[p[1]] != null && m[p[1]] >= rules[p[0]] - 0.0001);
            });
            pass.direction = !((rules.direction === 'lower' && !(live > 0 && rec < live)) || (rules.direction === 'higher' && !(live > 0 && rec > live)));
            pass.maxchg = !(rules.max_change_pct != null && change != null && Math.abs(change) > rules.max_change_pct + 0.0001);
            out.candidates++;
            let allOk = true;
            let stillIn = true;
            NTO_RECOM_RULE_ORDER.forEach(function(k) {
                if (pass[k]) out.alone[k]++;
                stillIn = stillIn && pass[k];
                if (stillIn) out.cumulative[k]++;
                allOk = allOk && pass[k];
            });
            if (!allOk) return;
            out.items.push({ row: row, d: d, sku: chPromoSku(d), parent: String(d.Parent || d.parent || ''), inv: inv, dil: dil, sales: sales, rec: +rec.toFixed(2), live: live, change: change, m: m,
                edited: edited, recPrice: edited ? ntoRecomPriceFromBase(rec) : (parseFloat(d.recommended_price) || 0) });
        });
        return out;
    }
    function ntoRecomPct(v) { return v == null ? '<span class="text-muted">—</span>' : (Math.round(v) + '%'); }
    /** Per-rule counts (alone and cumulative) with the totals. Only SKUs that have a Recom B Prc not yet live are counted. */
    function ntoRecomCountsParts(rules, scan) {
        const fmt = function(n) { return Number(n || 0).toLocaleString(); };
        const band = function(lo, hi, unit) {
            if (lo == null && hi == null) return null;
            return (lo != null ? lo : '…') + ' to ' + (hi != null ? hi : '…') + unit;
        };
        const defs = {
            dil: ['1 · Dil %', band(rules.min_dil, rules.max_dil, ' %')],
            sales: ['2 · Temu L30 sales', band(rules.min_sales, rules.max_sales, '')],
            inv: ['3 · Skip INV = 0', rules.need_inv ? 'on' : null],
            groi: ['Min Recom GROI %', rules.min_groi != null ? '≥ ' + rules.min_groi + ' %' : null],
            gprft: ['Min Recom GPRFT %', rules.min_gprft != null ? '≥ ' + rules.min_gprft + ' %' : null],
            npft: ['Min Recom NPFT %', rules.min_npft != null ? '≥ ' + rules.min_npft + ' %' : null],
            nroi: ['Min Recom NROI %', rules.min_nroi != null ? '≥ ' + rules.min_nroi + ' %' : null],
            direction: ['Recom B Prc vs live', rules.direction === 'lower' ? 'only lower' : (rules.direction === 'higher' ? 'only higher' : null)],
            maxchg: ['Max change %', rules.max_change_pct != null ? '≤ ' + rules.max_change_pct + ' %' : null]
        };
        const chip = function(label, n, cls) {
            return '<span class="badge ' + cls + '" style="font-size:12px;">' + label + ': ' + fmt(n) + '</span>';
        };
        const totals = chip('All SKUs', scan.total, 'bg-secondary')
            + chip('With Recom B Prc', scan.withRec, 'bg-secondary')
            + chip('Already at Recom B Prc', scan.same, 'bg-secondary')
            + chip('To check', scan.candidates, 'bg-dark')
            + chip('Meet all rules', scan.items.length, 'bg-warning text-dark');
        const rows = NTO_RECOM_RULE_ORDER.map(function(k) {
            const def = defs[k];
            const set = def[1] != null;
            return '<tr' + (set ? '' : ' class="text-muted"') + '>'
                + '<td class="fw-semibold">' + def[0] + '</td>'
                + '<td>' + (set ? ntoPaEsc(def[1]) : 'not set') + '</td>'
                + '<td class="text-end">' + fmt(scan.alone[k]) + ' <span class="text-muted">of ' + fmt(scan.candidates) + '</span></td>'
                + '<td class="text-end fw-semibold">' + fmt(scan.cumulative[k]) + '</td></tr>';
        }).join('');
        return { totals: totals, rows: rows };
    }
    function ntoRecomRenderCounts(rules, scan) {
        const parts = ntoRecomCountsParts(rules, scan);
        document.getElementById('nto-rc-totals').innerHTML = parts.totals;
        document.getElementById('nto-rc-counts').innerHTML = parts.rows;
    }
    // SKUs ticked in the Recom list (by SKU, upper case). With some ticked, Push / Apply / Target work on those only.
    const ntoRecomPicked = {};
    let ntoRecomLastItems = [];
    /** The listed SKUs that are ticked; when none is ticked, every listed SKU. */
    function ntoRecomPickedOrAll(items) {
        const picked = items.filter(function(it) { return ntoRecomPicked[String(it.sku).toUpperCase()]; });
        return picked.length ? picked : items;
    }
    /** Push button label / count and the select-all box, from the current list and ticks. */
    function ntoRecomSyncPick() {
        const items = ntoRecomLastItems;
        const n = items.filter(function(it) { return ntoRecomPicked[String(it.sku).toUpperCase()]; }).length;
        document.getElementById('nto-rc-push-n').textContent = (n || items.length).toLocaleString();
        document.getElementById('nto-rc-push-lbl').textContent = n ? 'selected' : 'matching';
        document.getElementById('nto-rc-push').disabled = !items.length;
        const all = document.getElementById('nto-rc-pick-all');
        all.checked = items.length > 0 && n === items.length;
        all.indeterminate = n > 0 && n < items.length;
    }
    function ntoRecomRender() {
        const rules = ntoRecomReadForm();
        const scan = ntoRecomScan(rules);
        const items = scan.items.slice().sort(function(a, b) { return (b.m.nroi == null ? -1e9 : b.m.nroi) - (a.m.nroi == null ? -1e9 : a.m.nroi); });
        ntoRecomRenderCounts(rules, scan);
        ntoRecomLastItems = items;
        ntoRecomSyncPick();
        document.getElementById('nto-rc-summary').innerHTML = '<strong>' + items.length.toLocaleString() + '</strong> of '
            + scan.withRec.toLocaleString() + ' SKUs with a Recom B Prc meet the rules'
            + (scan.same ? ' · ' + scan.same.toLocaleString() + ' already at Recom B Prc' : '')
            + (Object.keys(ntoRecomEdits).length ? ' · <span class="text-danger">' + Object.keys(ntoRecomEdits).length.toLocaleString() + ' price(s) edited</span> <a href="#" id="nto-rc-edit-reset-all" class="small">reset all</a>' : '');
        document.getElementById('nto-rc-body').innerHTML = items.slice(0, NTO_RECOM_LIST_MAX).map(function(it) {
            const chg = it.change == null ? '<span class="text-muted">—</span>'
                : '<span class="' + (it.change < 0 ? 'text-success' : 'text-danger') + '">' + (it.change > 0 ? '+' : '') + it.change.toFixed(1) + '%</span>';
            return '<tr><td class="text-center"><input type="checkbox" class="nto-rc-pick" data-sku="' + ntoPaEsc(it.sku) + '"'
                + (ntoRecomPicked[String(it.sku).toUpperCase()] ? ' checked' : '') + '></td>'
                + '<td>' + ntoPaEsc(it.sku) + '</td>'
                + '<td class="text-end">' + Math.round(it.dil) + '%</td>'
                + '<td class="text-end">' + it.sales.toLocaleString() + '</td>'
                + '<td class="text-end">' + (it.live > 0 ? '$' + it.live.toFixed(2) : '<span class="text-muted">—</span>') + '</td>'
                + '<td class="text-end" style="background:#fff3a3;white-space:nowrap;">'
                + '<input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end d-inline-block nto-rc-edit fw-semibold" style="width:84px;'
                + (it.edited ? 'border-color:#dc3545;' : '') + '" data-sku="' + ntoPaEsc(it.sku) + '" value="' + it.rec.toFixed(2) + '"'
                + ' title="Edit the Recom B Prc to push for this SKU. Empty it to go back to Temu\'s value.">'
                + (it.edited ? ' <a href="#" class="nto-rc-edit-reset small text-danger" data-sku="' + ntoPaEsc(it.sku) + '" title="Back to Temu\'s value">reset</a>' : '')
                + '</td>'
                + '<td class="text-end">' + chg + '</td>'
                + '<td class="text-end">' + ntoRecomPct(it.m.groi) + '</td>'
                + '<td class="text-end">' + ntoRecomPct(it.m.gprft) + '</td>'
                + '<td class="text-end">' + ntoRecomPct(it.m.npft) + '</td>'
                + '<td class="text-end">' + ntoRecomPct(it.m.nroi) + '</td></tr>';
        }).join('');
        document.getElementById('nto-rc-more').textContent = items.length > NTO_RECOM_LIST_MAX
            ? ('Showing the first ' + NTO_RECOM_LIST_MAX + ' of ' + items.length.toLocaleString() + ' (highest Recom NROI% first). Select all and Push cover every one of them, shown or not.')
            : '';
        return items;
    }
    function ntoRecomSaveRules() {
        const rules = ntoRecomReadForm();
        return $.ajax({
            url: NTO_RECOM_RULES_URL,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
            data: { _token: ntoPushCsrf(), rules: rules }
        }).done(function(resp) {
            if (resp && resp.rules) ntoRecomRules = resp.rules;
        });
    }
    /**
     * Send these SKUs' Recom B Prc to Temu as the base price. With the "set S PRC" rule their S PRC is first set to Rec Recom,
     * so the S Base Prc auto push does not push the old base back. Shared by the modal Push and the new-tab Accept.
     */
    async function ntoRecomRunPush(items, rules, onStatus) {
        if (rules.set_sprice) {
            // Rows are looked up again here: the table may have been reloaded since the items were scanned.
            const rowBySku = {};
            chPromoEachTableRow(function(row, d) {
                if (chPromoIsChildRow(d)) rowBySku[chPromoSku(d).toUpperCase()] = row;
            });
            const withPrice = items.filter(function(it) { return it.recPrice > 0; });
            if (onStatus) onStatus('Setting S PRC on ' + withPrice.length.toLocaleString() + ' SKU(s)…');
            await ntoSaveSpriceChunks(withPrice.map(function(it) {
                return { sku: it.sku, sprice: it.recPrice, lp: parseFloat(it.d.lp) || 0, ship: parseFloat(it.d.temu_ship) || 0, sprc_dil: 0, manual: true };
            }));
            const blocked = table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                withPrice.forEach(function(it) {
                    const row = rowBySku[String(it.sku).toUpperCase()];
                    if (row) row.update(Object.assign(chPromoSpricePatch(it.recPrice), { nto_manual_sprice: true, sprc_dil: it.recPrice }));
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            ntoRepaintNow();
        }
        queueNtoPushSpriceItems(items.map(function(it) {
            return rules.set_sprice ? { sku: it.sku, price: it.rec, sprice: it.recPrice }
                : { sku: it.sku, price: it.rec, source: 'recommended_base' };
        }));
    }
    const NTO_RECOM_REFRESH_URL = '{{ url("/new-temuone-recom-refresh") }}';
    function ntoRecomPriceFromBase(b) {
        const r = ntoRecoveryFromBase(b);
        return r > 0 ? Math.round(Math.round(r * 100) * 100 / 88) / 100 : 0;
    }
    /**
     * Temu changes its recommended price during the day, and the stored copy is only refreshed by the daily job.
     * This asks Temu for the current one (which is also saved) and updates Recom B Prc / Rec Recom on the grid.
     * targets: [{ row, d }]. Resolves with { total, failed, changed, verified: { skuId: true } }.
     */
    async function ntoRecomRefreshTargets(targets, onProgress) {
        const bySkuId = {};
        const list = [];
        targets.forEach(function(t) {
            const gid = String(t.d.temu_goods_id || '').trim();
            const sid = String(t.d.temu_sku_id || '').trim();
            if (!gid || !sid) return;
            list.push({ goods_id: gid, sku_id: sid });
            (bySkuId[sid] = bySkuId[sid] || []).push(t);
        });
        const out = { total: list.length, failed: 0, changed: 0, verified: {} };
        for (let i = 0; i < list.length; i += 100) {
            const chunk = list.slice(i, i + 100);
            let resp = null;
            try {
                resp = await $.ajax({
                    url: NTO_RECOM_REFRESH_URL,
                    method: 'POST',
                    timeout: 175000,
                    headers: { 'X-CSRF-TOKEN': ntoPushCsrf(), 'Accept': 'application/json' },
                    data: { _token: ntoPushCsrf(), items: chunk }
                });
            } catch (err) {
                resp = null;
            }
            const prices = (resp && resp.prices) || {};
            const blocked = table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                Object.keys(prices).forEach(function(sid) {
                    const amount = parseFloat(prices[sid]);
                    if (!(amount > 0)) return;
                    out.verified[sid] = true;
                    (bySkuId[sid] || []).forEach(function(t) {
                        // An edited Recom B Prc stays as typed; only the Temu value kept for Reset moves on.
                        if (ntoRecomEdits[String(chPromoSku(t.d)).toUpperCase()]) { t.row.update({ nto_rec_orig: amount }); return; }
                        if (!ntoMoneyEq(parseFloat(t.d.recommended_base_price) || 0, amount)) out.changed++;
                        t.row.update({ recommended_base_price: amount, recommended_price: ntoRecomPriceFromBase(amount) });
                    });
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            chunk.forEach(function(c) { if (!out.verified[c.sku_id]) out.failed++; });
            if (onProgress) onProgress(Math.min(i + 100, list.length), list.length);
        }
        return out;
    }
    async function ntoRecomRefreshAll() {
        const btn = document.getElementById('nto-rc-refresh');
        const status = document.getElementById('nto-rc-summary');
        const targets = [];
        chPromoEachTableRow(function(row, d) { if (chPromoIsChildRow(d)) targets.push({ row: row, d: d }); });
        if (!targets.length) { showToast('No SKU to refresh', 'info'); return; }
        btn.disabled = true;
        try {
            const r = await ntoRecomRefreshTargets(targets, function(done, total) {
                status.textContent = 'Refreshing from Temu… ' + done.toLocaleString() + ' of ' + total.toLocaleString();
            });
            showToast('Recom: refreshed from Temu — ' + r.changed.toLocaleString() + ' changed'
                + (r.failed ? ', ' + r.failed.toLocaleString() + ' not returned by Temu' : ''), r.failed ? 'info' : 'success');
        } catch (err) {
            showToast('Refresh failed: ' + ((err && err.statusText) || (err && err.message) || 'error'), 'error');
        } finally {
            status.textContent = '';
            btn.disabled = false;
            ntoRecomRender();
        }
    }
    // The SKUs shown in the Apply tab, so Accept in that tab can push the ticked ones.
    const ntoRecomTabSnapshots = {};
    let ntoRecomTabSeq = 0;
    /** Called from an Apply tab (by its id): push the ticked SKUs at their Recom B Prc. */
    window.ntoRecomAcceptFromTab = async function(tabId, skus) {
        if (!NTO_PUSH_SPRICE_LIVE) return { ok: false, message: 'Live push is disabled on this environment' };
        const snap = ntoRecomTabSnapshots[tabId];
        if (!snap) return { ok: false, message: 'The Recom page has no list for this tab any more. Click Apply there again.' };
        const want = {};
        (skus || []).forEach(function(s) { want[String(s).trim().toUpperCase()] = true; });
        const ticked = snap.items.filter(function(it) { return want[String(it.sku).trim().toUpperCase()]; });
        if (!ticked.length) return { ok: false, message: 'None of the ticked SKUs is in the list' };

        // The tab is a snapshot and Temu's recommendation moves during the day: ask Temu again for the ticked SKUs and
        // re-run the rules on the fresh numbers. Only SKUs that are confirmed and still meet the rules are pushed.
        const rowBySku = {};
        chPromoEachTableRow(function(row, d) { if (chPromoIsChildRow(d)) rowBySku[chPromoSku(d).toUpperCase()] = { row: row, d: d }; });
        const targets = [];
        ticked.forEach(function(it) { const t = rowBySku[String(it.sku).toUpperCase()]; if (t) targets.push(t); });
        let ref;
        try {
            ref = await ntoRecomRefreshTargets(targets, null);
        } catch (err) {
            return { ok: false, message: 'Could not check the current Temu recommended prices, so nothing was pushed.' };
        }
        if ((!ref.total || !Object.keys(ref.verified).length) && !ticked.some(function(it) { return it.edited; })) {
            return { ok: false, message: 'Temu did not return current recommended prices for these SKUs, so nothing was pushed.' };
        }
        const fresh = ntoRecomScan(snap.rules).items;
        const freshBySku = {};
        fresh.forEach(function(it) { freshBySku[String(it.sku).toUpperCase()] = it; });
        const items = [];
        const skipped = [];
        const changed = [];
        ticked.forEach(function(old) {
            const key = String(old.sku).toUpperCase();
            const t = rowBySku[key];
            const it = freshBySku[key];
            if (!t || !it || !(it.edited || ref.verified[String(t.d.temu_sku_id || '').trim()])) { skipped.push(key); return; }
            if (!ntoMoneyEq(old.rec, it.rec)) changed.push(key);
            items.push(it);
        });
        if (!items.length) {
            return { ok: false, message: 'Temu\'s current recommended prices no longer meet the rules for any ticked SKU, so nothing was pushed.', skipped: skipped };
        }
        try {
            await ntoRecomRunPush(items, snap.rules, null);
        } catch (err) {
            showToast('Recom accept failed: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
            return { ok: false, message: 'Could not send: ' + ((err && err.statusText) || (err && err.message) || 'error') };
        }
        showToast('Recom: pushing ' + items.length.toLocaleString() + ' SKU(s) at Temu\'s current recommended base price', 'success');
        let note = '';
        if (changed.length) note += changed.length + ' had a new Temu recommendation and were pushed at the new price. ';
        if (skipped.length) note += skipped.length + ' skipped (no longer meet the rules or Temu did not confirm a price): ' + skipped.slice(0, 8).join(', ') + (skipped.length > 8 ? '…' : '') + '. ';
        return { ok: true, count: items.length, setSprice: !!snap.rules.set_sprice, skipped: skipped, note: note };
    };
    async function ntoRecomPush() {
        if (!NTO_PUSH_SPRICE_LIVE) { showToast('Live push is disabled on this environment', 'error'); return; }
        const rules = ntoRecomReadForm();
        let items = ntoRecomPickedOrAll(ntoRecomScan(rules).items);
        if (!items.length) { showToast('No SKU meets the rules', 'info'); return; }
        // Re-check these SKUs against Temu's current recommendation first (the stored one can be hours old).
        const pushBtn = document.getElementById('nto-rc-push');
        const sum = document.getElementById('nto-rc-summary');
        pushBtn.disabled = true;
        try {
            const ref = await ntoRecomRefreshTargets(items.map(function(it) { return { row: it.row, d: it.d }; }), function(done, total) {
                sum.textContent = 'Checking current Temu recommended prices… ' + done.toLocaleString() + ' of ' + total.toLocaleString();
            });
            const freshBySku = {};
            ntoRecomScan(rules).items.forEach(function(it) { freshBySku[String(it.sku).toUpperCase()] = it; });
            const before = items.length;
            items = items.map(function(it) { return freshBySku[String(it.sku).toUpperCase()]; })
                .filter(function(it) { return it && (it.edited || ref.verified[String(it.d.temu_sku_id || '').trim()]); });
            if (items.length !== before) showToast((before - items.length).toLocaleString() + ' SKU(s) dropped: no longer meet the rules at Temu\'s current price, or Temu did not confirm one', 'info');
        } catch (err) {
            showToast('Could not check the current Temu recommended prices: ' + ((err && err.statusText) || (err && err.message) || 'error'), 'error');
            sum.textContent = '';
            ntoRecomRender();
            return;
        }
        sum.textContent = '';
        ntoRecomRender();
        if (!items.length) { showToast('No SKU meets the rules at Temu\'s current recommended prices', 'info'); return; }
        const hasProfitRule = rules.min_groi != null || rules.min_gprft != null || rules.min_npft != null || rules.min_nroi != null;
        if (!confirm('Push the Recom B Prc as the base price of ' + items.length.toLocaleString() + ' SKU(s) to Temu?'
            + (hasProfitRule ? '' : '\n\nNo profit rule is set, so every SKU with a Recom B Prc that passes the other rules is included.')
            + (rules.set_sprice ? '\n\nTheir S PRC is also set to Rec Recom (undo with Clear S PRC).' : ''))) return;
        const btn = document.getElementById('nto-rc-push');
        const status = document.getElementById('nto-rc-summary');
        btn.disabled = true;
        try {
            await ntoRecomSaveRules();
            await ntoRecomRunPush(items, rules, function(msg) { status.textContent = msg; });
            showToast('Recom: pushing ' + items.length.toLocaleString() + ' SKU(s) at their Recom B Prc', 'success');
            items.forEach(function(it) { delete ntoRecomPicked[String(it.sku).toUpperCase()]; });
            bootstrap.Modal.getOrCreateInstance(document.getElementById('ntoRecomModal')).hide();
        } catch (err) {
            showToast('Recom push failed: ' + ((err && err.statusText) || (err && err.message) || 'error') + '. Reload the page to see what was saved.', 'error');
        } finally {
            status.textContent = '';
            btn.disabled = false;
            ntoRecomRender();
        }
    }
    /**
     * Apply: open the SKUs the rules apply to (the same ones Push sends) in a new tab, as a snapshot of the numbers on this page:
     * counts per rule, a sortable table and a CSV download. Nothing is pushed or changed.
     */
    function ntoRecomOpenTab() {
        const rules = ntoRecomReadForm();
        const scan = ntoRecomScan(rules);
        if (!scan.items.length) { showToast('No SKU meets the rules, so there is nothing to show', 'info'); return; }
        const items = ntoRecomPickedOrAll(scan.items).slice().sort(function(a, b) { return (b.m.nroi == null ? -1e9 : b.m.nroi) - (a.m.nroi == null ? -1e9 : a.m.nroi); });
        const parts = ntoRecomCountsParts(rules, scan);
        const tabId = ++ntoRecomTabSeq;
        ntoRecomTabSnapshots[tabId] = { rules: rules, items: items };
        const cols = [
            ['SKU', 's'], ['Parent', 's'], ['INV', 'n'], ['Dil%', 'n'], ['Temu L30', 'n'], ['B Price', 'n'], ['Recom B Prc', 'n'],
            ['Change %', 'n'], ['Rec Recom', 'n'], ['Recom GROI%', 'n'], ['Recom GPRFT%', 'n'], ['Recom NPFT%', 'n'], ['Recom NROI%', 'n']
        ];
        const rows = items.map(function(it) {
            return [
                it.sku, it.parent, it.inv, it.dil, it.sales, it.live > 0 ? it.live : null, it.rec,
                it.change, it.recPrice > 0 ? it.recPrice : null, it.m.groi, it.m.gprft, it.m.npft, it.m.nroi
            ];
        });
        const shown = function(v, i) {
            if (v == null) return '—';
            if (cols[i][1] === 's') return ntoPaEsc(v);
            if (i === 2 || i === 4) return Number(v).toLocaleString();
            if (i === 3 || i >= 9) return Math.round(v) + '%';
            if (i === 7) return (v > 0 ? '+' : '') + v.toFixed(1) + '%';
            return '$' + v.toFixed(2);
        };
        const body = rows.map(function(r, ri) {
            return '<tr data-r="' + ri + '"><td class="text-center"><input type="checkbox" class="sel"></td>' + r.map(function(v, i) {
                const raw = v == null ? '' : (cols[i][1] === 's' ? ntoPaEsc(v) : Number(v).toFixed(4));
                const hi = i === 6 || i === 8 ? ' style="background:#fff3a3;font-weight:600;"' : '';
                return '<td data-v="' + raw + '" class="' + (cols[i][1] === 'n' ? 'text-end' : '') + '"' + hi + '>' + shown(v, i) + '</td>';
            }).join('') + '</tr>';
        }).join('');
        const csvCell = function(v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
        // One CSV line per row (index 0 = header); the tab downloads the ticked rows, or every row when none is ticked.
        const csvLines = [cols.map(function(c) { return csvCell(c[0]); }).join(',')]
            .concat(rows.map(function(r) { return r.map(function(v, i) { return csvCell(v == null ? '' : (cols[i][1] === 'n' ? Number(v).toFixed(2) : v)); }).join(','); }));
        const head = '<th class="text-center" style="width:34px;"><input type="checkbox" id="all" title="Select all"></th>' + cols.map(function(c, i) {
            return '<th data-i="' + i + '" data-t="' + c[1] + '" style="cursor:pointer;white-space:nowrap;"' + (i === 6 || i === 8 ? ' class="recom-y"' : '') + '>' + c[0] + '</th>';
        }).join('');
        const script = 'var L=' + JSON.stringify(csvLines).replace(/</g, '\\u003c') + ';'
            + 'var TABID=' + tabId + ';'
            + 'var tb=document.getElementById("b");var asc={};var csvBtn=document.getElementById("csv");var all=document.getElementById("all");var acc=document.getElementById("acc");'
            + 'function picked(){return [].slice.call(tb.rows).filter(function(r){var c=r.querySelector(".sel");return c.checked&&!c.disabled;});}'
            + 'function sync(){var open=[].slice.call(tb.rows).filter(function(r){return !r.querySelector(".sel").disabled;});var n=picked().length,t=open.length;'
            + 'document.getElementById("cnt").textContent=n+" of "+tb.rows.length+" selected";'
            + 'csvBtn.textContent=n?"Download CSV ("+n+" selected)":"Download CSV (all)";'
            + 'acc.disabled=!n;acc.textContent=n?"Accept "+n+" selected: push base prc to Temu":"Accept (tick SKUs first)";'
            + 'all.checked=n>0&&n===t;all.indeterminate=n>0&&n<t;}'
            + 'tb.addEventListener("change",function(e){if(e.target.className==="sel")sync();});'
            + 'all.onchange=function(){[].slice.call(tb.rows).forEach(function(r){var c=r.querySelector(".sel");if(!c.disabled)c.checked=all.checked;});sync();};'
            + 'acc.onclick=function(){var rs=picked();if(!rs.length)return;'
            + 'if(!window.opener||window.opener.closed||typeof window.opener.ntoRecomAcceptFromTab!=="function"){alert("The New Temu One page that opened this tab is closed or was reloaded. Open Recom there and click Apply again.");return;}'
            + 'if(!confirm("Push the Recom B Prc as the base price of "+rs.length+" SKU(s) to Temu?\\n\\nTemu is asked for its current recommended price first; SKUs that no longer meet the rules are skipped."))return;'
            + 'var skus=rs.map(function(r){return r.cells[1].getAttribute("data-v");});acc.disabled=true;acc.textContent="Checking Temu, then sending...";'
            + 'window.opener.ntoRecomAcceptFromTab(TABID,skus).then(function(res){'
            + 'var sk={};((res&&res.skipped)||[]).forEach(function(s){sk[String(s).toUpperCase()]=1;});'
            + 'if(!res||!res.ok){if(res&&res.skipped){rs.forEach(function(r){if(sk[String(r.cells[1].getAttribute("data-v")).toUpperCase()]){var c=r.querySelector(".sel");c.checked=false;c.disabled=true;r.cells[0].insertAdjacentHTML("beforeend","<div class=\\"small text-danger\\">skipped</div>");}});}alert((res&&res.message)||"Could not send");sync();return;}'
            + 'rs.forEach(function(r){var c=r.querySelector(".sel");var no=sk[String(r.cells[1].getAttribute("data-v")).toUpperCase()];c.checked=false;c.disabled=true;r.cells[0].insertAdjacentHTML("beforeend",no?"<div class=\\"small text-danger\\">skipped</div>":"<div class=\\"small text-success\\">queued</div>");});'
            + 'sync();document.getElementById("msg").textContent=res.count+" SKU(s) queued to push"+(res.setSprice?" (S PRC set to Rec Recom)":"")+". "+(res.note||"")+"Progress shows on the New Temu One page.";'
            + '}).catch(function(e){alert("Could not send: "+e);sync();});};'
            + 'document.querySelectorAll("th[data-i]").forEach(function(th){th.onclick=function(){'
            + 'var i=+th.getAttribute("data-i"),n=th.getAttribute("data-t")==="n";asc[i]=!asc[i];'
            + 'var rs=[].slice.call(tb.rows);rs.sort(function(a,b){var x=a.cells[i+1].getAttribute("data-v"),y=b.cells[i+1].getAttribute("data-v");'
            + 'if(n){x=x===""?-1e15:+x;y=y===""?-1e15:+y;return asc[i]?x-y:y-x;}return asc[i]?x.localeCompare(y):y.localeCompare(x);});'
            + 'rs.forEach(function(r){tb.appendChild(r);});};});'
            + 'csvBtn.onclick=function(){var rs=picked();if(!rs.length)rs=[].slice.call(tb.rows);'
            + 'var out=[L[0]].concat(rs.map(function(r){return L[+r.getAttribute("data-r")+1];})).join("\\n");'
            + 'var b=new Blob([out],{type:"text/csv"});var a=document.createElement("a");'
            + 'a.href=URL.createObjectURL(b);a.download="recom-skus.csv";a.click();};sync();';
        const stamp = new Date().toLocaleString();
        const html = '<!doctype html><html><head><meta charset="utf-8"><title>Recom: ' + items.length + ' SKUs</title>'
            + '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">'
            + '<style>body{padding:14px;font-size:13px}th.recom-y{background:#fff3a3}thead th{position:sticky;top:0;background:#f8f9fa}</style></head><body>'
            + '<div class="d-flex align-items-center gap-2 mb-2"><h5 class="mb-0">Recom: ' + items.length.toLocaleString() + ' SKU(s) the rules apply to</h5>'
            + '<span class="text-muted small">snapshot ' + ntoPaEsc(stamp) + '</span>'
            + '<button id="acc" class="btn btn-sm btn-warning fw-semibold ms-3" disabled title="Push the ticked SKUs: their Recom B Prc goes to Temu as the base price">Accept</button>'
            + '<span id="msg" class="small text-success"></span>'
            + '<span id="cnt" class="badge bg-info text-dark ms-auto"></span>'
            + '<button id="csv" class="btn btn-sm btn-outline-dark">Download CSV</button></div>'
            + '<div class="d-flex flex-wrap gap-1 mb-2">' + parts.totals + '</div>'
            + '<table class="table table-sm table-bordered align-middle mb-3" style="width:auto;min-width:560px;"><thead class="table-light"><tr>'
            + '<th>Rule</th><th>Setting</th><th class="text-end">Pass this rule</th><th class="text-end">Left after this rule</th></tr></thead><tbody>'
            + parts.rows + '</tbody></table>'
            + '<div class="table-responsive" style="max-height:75vh;"><table class="table table-sm table-bordered table-hover mb-0"><thead><tr>' + head + '</tr></thead>'
            + '<tbody id="b">' + body + '</tbody></table></div>'
            + '<script>' + script + '<\/script></body></html>';
        const w = window.open('', '_blank');
        if (!w) { showToast('The browser blocked the new tab. Allow pop-ups for this site and click Apply again.', 'error'); return; }
        w.document.open();
        w.document.write(html);
        w.document.close();
    }
    $(document).on('click', '#nto-rc-apply', function() { ntoRecomOpenTab(); });
    $(document).on('click', '#nto-rc-refresh', function() { ntoRecomRefreshAll(); });
    // Tick boxes in the Recom list: Push, Apply and Target then work on the ticked SKUs only.
    $(document).on('change', '#nto-rc-body .nto-rc-pick', function() {
        const key = String(this.getAttribute('data-sku') || '').toUpperCase();
        if (this.checked) ntoRecomPicked[key] = true; else delete ntoRecomPicked[key];
        ntoRecomSyncPick();
    });
    $(document).on('change', '#nto-rc-pick-all', function() {
        const on = this.checked;
        ntoRecomLastItems.forEach(function(it) {
            const key = String(it.sku).toUpperCase();
            if (on) ntoRecomPicked[key] = true; else delete ntoRecomPicked[key];
        });
        $('#nto-rc-body .nto-rc-pick').prop('checked', on);
        ntoRecomSyncPick();
    });
    // Edit a Recom B Prc in the modal list: it is kept per SKU until reset, and feeds the rules, the Apply tab and the push.
    $(document).on('change', '#nto-rc-body .nto-rc-edit', function() {
        const key = String(this.getAttribute('data-sku') || '').toUpperCase();
        const v = parseFloat(this.value);
        const ch = {};
        ch[key] = v > 0 ? Math.round(v * 100) / 100 : null;
        ntoRecomSetEdits(ch);
        ntoRecomRender();
    });
    $(document).on('click', '#nto-rc-body .nto-rc-edit-reset', function(e) {
        e.preventDefault();
        const ch = {};
        ch[String(this.getAttribute('data-sku') || '').toUpperCase()] = null;
        ntoRecomSetEdits(ch);
        ntoRecomRender();
    });
    $(document).on('click', '#nto-rc-edit-reset-all', function(e) {
        e.preventDefault();
        const ch = {};
        Object.keys(ntoRecomEdits).forEach(function(k) { ch[k] = null; });
        ntoRecomSetEdits(ch);
        ntoRecomRender();
    });
    // ===================== Target NROI %: fill Recom B Prc for the ticked SKUs so they reach a target NROI % =====================
    const NTO_TARGET_KEY = 'nto_target_nroi';
    const NTO_TARGET_LIST_MAX = 500;
    let ntoTargetRows = [];
    let ntoTargetResults = [];
    /**
     * Lowest Recom B Prc whose Recom NROI % reaches targetPct. Recom NROI = (recovery * (margin - Ads%/0.88) - ship - LP) / LP,
     * so recovery = (LP * (1 + target) + ship) / (margin - Ads%/0.88); the base is recovery - $2.99 when recovery < $30, else recovery.
     */
    function ntoTargetCalc(d, targetPct) {
        const lp = parseFloat(d.lp) || 0;
        if (!(lp > 0)) return { ok: false, why: 'No LP' };
        const ship = parseFloat(d.temu_ship) || 0;
        const k = temuRowMargin(d) - (temuAdsPercentForNet() / 100) / 0.88;
        if (!(k > 0)) return { ok: false, why: 'Margin does not cover Ads %' };
        const recovery = (lp * (1 + targetPct / 100) + ship) / k;
        let base = recovery < 30 ? recovery - 2.99 : recovery;
        let floor = false;
        if (!(base >= 0.01)) { base = 0.01; floor = true; }
        base = Math.ceil(base * 100 - 1e-6) / 100;
        const at = function(b) { return Object.assign({}, d, { recommended_base_price: b }); };
        // Cents rounding (and the $30 step) can leave it a hair short: nudge up until it reaches the target.
        for (let i = 0; i < 6 && temuRecomNroiPercent(at(base)) < targetPct - 0.005; i++) base = Math.round((base + 0.01) * 100) / 100;
        const nroi = temuRecomNroiPercent(at(base));
        if (nroi == null) return { ok: false, why: 'No NROI' };
        return { ok: true, base: base, nroi: nroi, groi: temuRecomGroiPercent(at(base)), floor: floor };
    }
    let ntoTargetScope = '';
    /** SKUs ticked in the Recom list; else the rows ticked in the grid; else every SKU in the Recom list (the ones meeting the rules). */
    function ntoTargetCollect() {
        ntoTargetRows = [];
        const listed = ntoRecomScan(ntoRecomReadForm()).items;
        const ticked = listed.filter(function(it) { return ntoRecomPicked[String(it.sku).toUpperCase()]; });
        if (ticked.length) {
            ticked.forEach(function(it) { ntoTargetRows.push({ row: it.row, d: it.row.getData() || it.d }); });
            ntoTargetScope = 'selected in the Recom list';
            return;
        }
        const sel = (table && typeof table.getSelectedRows === 'function') ? table.getSelectedRows() : [];
        sel.forEach(function(row) {
            const d = row.getData() || {};
            if (chPromoIsChildRow(d)) ntoTargetRows.push({ row: row, d: d });
        });
        ntoTargetScope = 'ticked in the grid';
        if (!ntoTargetRows.length) {
            listed.forEach(function(it) { ntoTargetRows.push({ row: it.row, d: it.row.getData() || it.d }); });
            ntoTargetScope = 'in the Recom list';
        }
    }
    function ntoTargetRender() {
        const target = parseFloat(document.getElementById('nto-tg-input').value);
        const valid = isFinite(target);
        ntoTargetResults = [];
        let ok = 0;
        let bad = 0;
        let floorN = 0;
        const html = [];
        ntoTargetRows.forEach(function(t, idx) {
            // Re-read the row: a Fill (or a Temu refresh) may have changed it since the modal opened.
            const d = t.row.getData() || t.d;
            const live = parseFloat(d.base_price) || 0;
            const cur = parseFloat(d.recommended_base_price) || 0;
            const r = valid ? ntoTargetCalc(d, target) : { ok: false, why: 'Enter a target' };
            ntoTargetResults.push({ row: t.row, sku: chPromoSku(d), res: r });
            if (r.ok) { ok++; if (r.floor) floorN++; } else bad++;
            if (idx >= NTO_TARGET_LIST_MAX) return;
            const chg = (r.ok && live > 0) ? ((r.base - live) / live) * 100 : null;
            html.push('<tr><td>' + ntoPaEsc(chPromoSku(d)) + '</td>'
                + '<td class="text-end">' + ((parseFloat(d.lp) || 0) > 0 ? '$' + (parseFloat(d.lp)).toFixed(2) : '<span class="text-muted">—</span>') + '</td>'
                + '<td class="text-end">$' + (parseFloat(d.temu_ship) || 0).toFixed(2) + '</td>'
                + '<td class="text-end">' + (live > 0 ? '$' + live.toFixed(2) : '<span class="text-muted">—</span>') + '</td>'
                + '<td class="text-end">' + (cur > 0 ? '$' + cur.toFixed(2) : '<span class="text-muted">—</span>') + '</td>'
                + (r.ok
                    ? '<td class="text-end fw-semibold" style="background:#fff3a3;">$' + r.base.toFixed(2) + (r.floor ? ' <span class="text-muted" title="Even $0.01 is above the target">min</span>' : '') + '</td>'
                        + '<td class="text-end">' + (chg == null ? '<span class="text-muted">—</span>' : '<span class="' + (chg < 0 ? 'text-success' : 'text-danger') + '">' + (chg > 0 ? '+' : '') + chg.toFixed(1) + '%</span>') + '</td>'
                        + '<td class="text-end">' + ntoRecomPct(r.groi) + '</td>'
                        + '<td class="text-end fw-semibold">' + r.nroi.toFixed(1) + '%</td>'
                    : '<td colspan="4" class="text-danger small">' + ntoPaEsc(r.why) + '</td>')
                + '</tr>');
        });
        document.getElementById('nto-tg-body').innerHTML = html.join('');
        document.getElementById('nto-tg-fill-n').textContent = ok.toLocaleString();
        document.getElementById('nto-tg-fill').disabled = !ok;
        document.getElementById('nto-tg-reset').disabled = !ntoTargetRows.length;
        document.getElementById('nto-tg-summary').innerHTML = ntoTargetRows.length
            ? '<strong>' + ntoTargetRows.length.toLocaleString() + '</strong> SKU(s) ' + ntoTargetScope + ' · <strong>' + ok.toLocaleString() + '</strong> can reach '
                + (valid ? target + '% NROI' : 'the target') + (bad ? ' · <span class="text-danger">' + bad.toLocaleString() + ' cannot</span>' : '')
                + (floorN ? ' · ' + floorN.toLocaleString() + ' already above target at the lowest price' : '')
            : '<span class="text-danger">No SKU to work on: nothing is ticked in the grid and no SKU meets the Recom rules. Close this, tick SKUs (or loosen the rules) and click Target again.</span>';
        document.getElementById('nto-tg-more').textContent = ntoTargetRows.length > NTO_TARGET_LIST_MAX
            ? 'Showing the first ' + NTO_TARGET_LIST_MAX + ' of ' + ntoTargetRows.length.toLocaleString() + '. Fill applies to all of them.' : '';
    }
    // Target lives in the Recom modal: it hands over to the target panel and comes back (re-rendered) when that is closed.
    let ntoTargetFromRecom = false;
    $(document).on('click', '#nto-rc-target', function() {
        const recomEl = document.getElementById('ntoRecomModal');
        ntoTargetCollect();
        let saved = null;
        try { saved = parseFloat(localStorage.getItem(NTO_TARGET_KEY)); } catch (e) { saved = null; }
        const v = isFinite(saved) ? saved : 30;
        document.getElementById('nto-tg-input').value = v;
        document.getElementById('nto-tg-range').value = Math.max(0, Math.min(300, v));
        ntoTargetRender();
        ntoTargetFromRecom = true;
        recomEl.addEventListener('hidden.bs.modal', function() {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('ntoTargetModal')).show();
        }, { once: true });
        bootstrap.Modal.getOrCreateInstance(recomEl).hide();
    });
    // Native listener: this page loads a second jQuery, which never receives Bootstrap's modal events.
    document.addEventListener('hidden.bs.modal', function(e) {
        if (!e.target || e.target.id !== 'ntoTargetModal') return;
        if (!ntoTargetFromRecom) return;
        ntoTargetFromRecom = false;
        ntoRecomRender();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('ntoRecomModal')).show();
    });
    $(document).on('input', '#nto-tg-input', function() {
        const v = parseFloat(this.value);
        if (isFinite(v)) document.getElementById('nto-tg-range').value = Math.max(0, Math.min(300, v));
        ntoTargetRender();
    });
    $(document).on('input', '#nto-tg-range', function() {
        document.getElementById('nto-tg-input').value = this.value;
        ntoTargetRender();
    });
    $(document).on('click', '#nto-tg-fill', function() {
        const target = parseFloat(document.getElementById('nto-tg-input').value);
        if (!isFinite(target)) return;
        const ch = {};
        let n = 0;
        ntoTargetResults.forEach(function(r) {
            if (r.res.ok) { ch[String(r.sku).toUpperCase()] = r.res.base; n++; }
        });
        if (!n) return;
        ntoRecomSetEdits(ch);
        try { localStorage.setItem(NTO_TARGET_KEY, String(target)); } catch (e) { /* storage may be blocked */ }
        ntoTargetRender();
        showToast('Target ' + target + '% NROI: Recom B Prc filled for ' + n.toLocaleString() + ' SKU(s). Close this to review or push them in Recom.', 'success');
    });
    $(document).on('click', '#nto-tg-reset', function() {
        const ch = {};
        ntoTargetRows.forEach(function(t) { ch[String(chPromoSku(t.row.getData() || t.d)).toUpperCase()] = null; });
        ntoRecomSetEdits(ch);
        ntoTargetRender();
        showToast('Recom B Prc put back to Temu\'s value for the ticked SKUs', 'info');
    });
    $(document).on('click', '#newtemuone-recom-btn', function() {
        ntoRecomFillForm(ntoRecomRules);
        ntoRecomRender();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('ntoRecomModal')).show();
    });
    let ntoRecomTimer = null;
    $(document).on('input change', '.nto-rc-input', function() {
        clearTimeout(ntoRecomTimer);
        ntoRecomTimer = setTimeout(ntoRecomRender, 200);
    });
    $(document).on('click', '#nto-rc-save', function() {
        ntoRecomSaveRules().done(function() { showToast('Recom rules saved', 'success'); })
            .fail(function() { showToast('Could not save the Recom rules', 'error'); });
    });
    $(document).on('click', '#nto-rc-push', function() { ntoRecomPush(); });

    $(document).on('click', '#nto-pa-match-btn', function() { ntoPaMatchToEbay(); });
    $(document).on('click', '#newtemuone-price-alert-open-btn', function() { ntoOpenPriceAlertModal(); });

    // Live price of the same SKU on the other marketplaces (server: NewTemuoneController::attachMarketplacePrices),
    // shown exactly as each marketplace's own page shows its current price.
    function ntoMarketPrcColumns() {
        return [
            ['amz_prc', 'Amz Prc', 'Amazon'],
            ['ebay1_prc', 'eBay 1 Prc', 'eBay 1'],
            ['ebay2_prc', 'eBay 2 Prc', 'eBay 2'],
            ['ebay3_prc', 'eBay 3 Prc', 'eBay 3'],
            ['shein_prc', 'Shein Prc', 'Shein'],
            ['tiktok1_prc', 'TikTok 1 Prc', 'TikTok 1'],
            ['tiktok2_prc', 'TikTok 2 Prc', 'TikTok 2'],
            ['temu2_prc', 'Temu 2 Prc', 'Temu 2'],
            ['temu3_prc', 'Temu 3 Prc', 'Temu 3']
        ].map(function(def) {
            return {
                title: def[1],
                field: def[0],
                hozAlign: 'center',
                width: 82,
                sorter: 'number',
                headerTooltip: 'Current ' + def[2] + ' price of this SKU (same value as the ' + def[2] + ' page). Blank when the SKU has no price there.',
                formatter: function(cell) {
                    const row = cell.getRow().getData() || {};
                    if (row.is_parent_summary) return '';
                    const v = parseFloat(cell.getValue());
                    if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                    return '<span style="font-weight: 600;">$' + v.toFixed(2) + '</span>' + ntoTemuAffectedAlertHtml(row, def[0]);
                }
            };
        });
    }

    // Listing / product id of the SKU on the other marketplaces (server: NewTemuoneController::attachMarketplaceIds).
    // A parent-level id is already put on every SKU of that parent; the PARENT row shows its first SKU's id.
    function ntoMarketIdColumns() {
        return [
            ['amz_pid', 'Amz ID', 'Amazon ASIN'],
            ['ebay1_pid', 'eBay 1 ID', 'eBay 1 item ID'],
            ['ebay2_pid', 'eBay 2 ID', 'eBay 2 item ID'],
            ['ebay3_pid', 'eBay 3 ID', 'eBay 3 item ID'],
            ['shein_pid', 'Shein ID', 'Shein product (SPU) ID'],
            ['tiktok1_pid', 'TikTok 1 ID', 'TikTok 1 product ID'],
            ['tiktok2_pid', 'TikTok 2 ID', 'TikTok 2 product ID'],
            ['temu2_pid', 'Temu 2 ID', 'Temu 2 goods ID'],
            ['temu3_pid', 'Temu 3 ID', 'Temu 3 goods ID']
        ].map(function(def) {
            const field = def[0];
            const valueOf = function(row) {
                row = row || {};
                if (row.is_parent_summary) {
                    const first = ntoParentFirstChild.get(String(row.Parent || row.parent || '').trim());
                    return String((first && first[field]) || '').trim();
                }
                return String(row[field] || '').trim();
            };
            return {
                title: def[1],
                field: field,
                hozAlign: 'center',
                width: 110,
                headerSort: true,
                sorter: 'string',
                sorterParams: { alignEmptyValues: 'bottom' },
                headerFilter: 'input',
                headerFilterPlaceholder: 'Search...',
                headerTooltip: def[2] + ' of this SKU. A parent-level ID is used on every SKU of that parent.',
                accessorDownload: function(value, data) { return valueOf(data); },
                formatter: function(cell) {
                    const v = valueOf(cell.getRow().getData());
                    if (!v) return '<span style="color: #6c757d;">—</span>';
                    const esc = v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                    return '<span title="' + esc + '" style="font-size:11.5px;">' + esc + '</span>';
                }
            };
        });
    }

    // Link to the SKU's listing (server: NewTemuoneController::attachMarketplaceLinks). A parent-level link is already
    // put on every SKU of that parent; the PARENT row shows its first SKU's link.
    function ntoMarketLinkColumns() {
        return [
            ['amz_link', 'Amz Link', 'Amazon'],
            ['ebay1_link', 'eBay 1 Link', 'eBay 1'],
            ['ebay2_link', 'eBay 2 Link', 'eBay 2'],
            ['ebay3_link', 'eBay 3 Link', 'eBay 3'],
            ['tiktok1_link', 'TikTok 1 Link', 'TikTok 1'],
            ['tiktok2_link', 'TikTok 2 Link', 'TikTok 2']
        ].map(function(def) {
            const field = def[0];
            const valueOf = function(row) {
                row = row || {};
                if (row.is_parent_summary) {
                    const first = ntoParentFirstChild.get(String(row.Parent || row.parent || '').trim());
                    return String((first && first[field]) || '').trim();
                }
                return String(row[field] || '').trim();
            };
            return {
                title: def[1],
                field: field,
                hozAlign: 'center',
                width: 80,
                headerSort: true,
                sorter: function(a, b) { return (a ? 1 : 0) - (b ? 1 : 0); },
                headerTooltip: 'Link to this SKU\'s ' + def[2] + ' listing. If the parent has a link, the parent link is used for every SKU of that parent.',
                accessorDownload: function(value, data) { return valueOf(data); },
                formatter: function(cell) {
                    const v = valueOf(cell.getRow().getData());
                    if (!/^https?:\/\//i.test(v)) return '<span style="color: #6c757d;">—</span>';
                    const esc = v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                    return '<a href="' + esc + '" target="_blank" rel="noopener noreferrer" class="text-info" title="' + esc
                        + '" style="font-size:12px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> Open</a>';
                }
            };
        });
    }

    $(document).ready(function() {
        table = new Tabulator('#new-temuone-table', {
            ajaxURL: '{{ route("newtemuone.data.json") }}',
            ajaxSorting: false,
            layout: 'fitData',
            layoutColumnsOnNewData: true,
            // ~43 columns x 100 rows: only build cells for the columns on screen so left/right scroll stays smooth.
            renderHorizontal: 'virtual',
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [10, 25, 50, 100, 200, true],
            paginationCounter: 'rows',
            langs: {
                default: {
                    pagination: {
                        page_size: 'SKU Count'
                    }
                }
            },
            selectableRows: true,
            selectableRowsCheck: function(row) {
                const d = row.getData();
                const sku = ntoRowSku(d);
                return !!(sku && !d.is_parent_summary && sku.toUpperCase().indexOf('PARENT') !== 0);
            },
            rowFormatter: function(row) {
                const d = row.getData() || {};
                row.getElement().classList.toggle('nto-parent-row', !!d.is_parent_summary);
            },
            ajaxResponse: function(url, params, response) {
                const rows = Array.isArray(response) ? response : [];
                rows.forEach(function(r) {
                    if (!r) return;
                    if (r.Parent && !r.parent) r.parent = r.Parent;
                });
                ntoPrepareParentRows(rows);
                rows.sort(temuListingSkuSequence);
                return rows;
            },
            columns: ntoWrapParentCalcColumns([
                {
                    title: '',
                    field: '_select',
                    formatter: 'rowSelection',
                    titleFormatter: 'rowSelection',
                    titleFormatterParams: { rowRange: 'active' },
                    hozAlign: 'center',
                    headerSort: false,
                    frozen: true,
                    width: 36,
                    headerTooltip: 'Select SKUs, then click any upload icon to push S Base Prc for all checked rows'
                },
                {
                    title: 'Image',
                    field: 'image_path',
                    frozen: true,
                    width: 54,
                    hozAlign: 'center',
                    headerSort: true,
                    sorter: function(a, b) {
                        const x = a ? 1 : 0;
                        const y = b ? 1 : 0;
                        return x - y;
                    },
                    formatter: function(cell) {
                        const v = cell.getValue();
                        if (!v) return '';
                        return '<img src="' + String(v).replace(/"/g, '&quot;') + '" alt="Product" style="width: 40px; height: 40px; object-fit: cover;">';
                    }
                },
                {
                    title: 'Parent',
                    field: 'Parent',
                    sorter: "alphanum", sorterParams: { alignEmptyValues: "bottom" },
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Search Parent...',
                    frozen: true,
                    width: 130,
                    tooltip: true,
                    formatter: function(cell) {
                        const value = String(cell.getValue() || '').replace(/^PARENT\s+/i, '').trim();
                        return value || '';
                    }
                },
                {
                    title: 'SKU',
                    field: '(Child) sku',
                    headerFilter: 'input',
                    headerFilterPlaceholder: 'Search SKU...',
                    cssClass: 'text-primary fw-bold',
                    tooltip: false,
                    frozen: true,
                    width: 220,
                    hozAlign: 'left',
                    sorter: function(a, b, aRow, bRow) {
                        return temuListingSkuSequence(aRow.getData(), bRow.getData());
                    },
                    cellClick: function(e, cell) {
                        if (e.target.closest && e.target.closest('.nto-parent-toggle')) {
                            e.stopPropagation();
                            ntoToggleParent(cell);
                        }
                    },
                    formatter: function(cell) {
                        const sku = cell.getValue() || '';
                        if (!sku) return '';
                        const esc = String(sku).replace(/"/g, '&quot;');
                        const rowData = cell.getRow().getData() || {};
                        let arrow = '';
                        if (rowData.is_parent_summary) {
                            const pk = ntoParentKey(rowData);
                            const n = ntoParentChildCount.get(pk) || 0;
                            if (n > 0) {
                                const open = !ntoCollapseActive || ntoExpandedParents.has(pk);
                                arrow = '<button type="button" data-parent="' + pk.replace(/"/g, '&quot;') + '" class="nto-parent-toggle' + (open ? ' is-open' : '') + '" title="'
                                    + (ntoCollapseActive ? (open ? 'Hide' : 'Show') + ' the ' + n + ' SKUs of this parent' : n + ' SKUs (clear filters to fold)')
                                    + '"><svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path fill="currentColor" d="M5.5 2.5 11 8l-5.5 5.5-1.4-1.4L8.2 8 4.1 3.9z"/></svg><span>' + n + '</span></button> ';
                            }
                        }
                        return arrow + '<span>' + String(sku).replace(/</g, '&lt;') + '</span>'
                            + ' <button type="button" class="btn btn-sm ms-1 copy-sku-btn" data-sku="' + esc
                            + '" title="Copy SKU" style="border:none;background:none;color:#87CEEB;padding:2px 6px;">'
                            + '<i class="fa fa-copy"></i></button>';
                    }
                },
                {
                    title: 'Links',
                    field: 'links_column',
                    accessorDownload: function(value, data) {
                        return [data['B Link'] || '', data['S Link'] || ''].filter(Boolean).join(' | ');
                    },
                    frozen: true,
                    width: 55,
                    hozAlign: 'center',
                    visible: true,
                    headerSort: false,
                    tooltip: 'Double-click to add / edit links',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const buyerLink = rowData['B Link'] || '';
                        const sellerLink = rowData['S Link'] || '';

                        let html = '<div style="display:flex;flex-direction:column;gap:1px;line-height:1.1;">';
                        if (sellerLink) {
                            html += '<a href="' + String(sellerLink).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-info" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> S</a>';
                        }
                        if (buyerLink) {
                            html += '<a href="' + String(buyerLink).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" class="text-success" style="font-size:11px;text-decoration:none;" onclick="event.stopPropagation();"><i class="fa fa-link"></i> B</a>';
                        }
                        if (!sellerLink && !buyerLink) {
                            html += '<span class="text-muted" style="font-size:12px;">-</span>';
                        }
                        html += '</div>';
                        return html;
                    },
                    cellDblClick: function(e, cell) {
                        openNewTemuoneEditLinksModal(cell.getRow());
                    }
                },
                {
                    title: 'INV',
                    field: 'INV',
                    hozAlign: 'center',
                    width: 60,
                    sorter: 'number'
                },
                {
                    title: 'Temu Stock',
                    field: 'temu_stock',
                    hozAlign: 'center',
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu stock quantity from the Temu metrics.',
                    formatter: function(cell) {
                        const v = cell.getValue();
                        if (v === null || v === undefined || v === '') return '<span style="color: #6c757d;">—</span>';
                        const n = parseFloat(v);
                        return isFinite(n) ? n.toLocaleString() : '<span style="color: #6c757d;">—</span>';
                    }
                },
                {
                    title: 'OVL30',
                    field: 'L30',
                    hozAlign: 'center',
                    width: 65,
                    sorter: 'number'
                },
                {
                    title: 'Dil%',
                    field: 'Dil%',
                    hozAlign: 'center',
                    width: 60,
                    sorter: function(a, b, aRow, bRow) {
                        const val = function(row) {
                            return (typeof chPromoDil === 'function') ? chPromoDil(row) : (parseFloat(row['Dil%']) || 0);
                        };
                        return val(aRow.getData()) - val(bRow.getData());
                    },
                    headerTooltip: 'Dil = OV L30 ÷ Shopify INV, per SKU. Red <25% · Green 25–50% · Pink 50%+. Same Dil the 0–0 count uses.',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        const dil = (typeof chPromoDil === 'function')
                            ? chPromoDil(rowData)
                            : ((parseFloat(rowData.INV) || 0) > 0 ? ((parseFloat(rowData.L30) || 0) / (parseFloat(rowData.INV) || 1)) * 100 : 0);
                        if (!(dil > 0)) return '<span style="color: #6c757d;">0%</span>';
                        let color = '';
                        if (dil < 25) color = '#a00211';
                        else if (dil >= 25 && dil < 50) color = '#28a745';
                        else color = '#e83e8c';
                        return '<span style="color: ' + color + '; font-weight: 600;" title="OV L30 ÷ Shopify INV">' + Math.round(dil) + '%</span>';
                    }
                },
                {
                    title: 'CVR 45',
                    field: 'cvr_45',
                    hozAlign: 'center',
                    sorter: 'number',
                    width: 60,
                    visible: false,
                    formatter: function(cell) {
                        const val = parseFloat(cell.getValue()) || 0;
                        const color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                        return '<span style="color: ' + color + '; font-weight: 600;">' + temuFormatCvrPct(val) + '</span>';
                    }
                },
                {
                    title: 'CVR 30',
                    field: 'cvr_30',
                    hozAlign: 'center',
                    sorter: 'number',
                    width: 78,
                    headerTooltip: 'CVR 30 = (Temu L30 / Views) × 100 — same as /temu1-data. Arrow compares CVR 30 against CVR 60 (prior 30 days). Down + CVR < 7% subtracts 10 from the Sprc Dil Target NROI; Up + CVR > 10% adds 10.',
                    formatter: function(cell) {
                        const val = parseFloat(cell.getValue()) || 0;
                        const color = val <= 4 ? '#a00211' : (val > 4 && val <= 7 ? '#ffc107' : (val > 7 && val <= 13 ? '#28a745' : '#e83e8c'));
                        const cell1 = '<span style="color: ' + color + '; font-weight: 600;">' + temuFormatCvrPct(val) + '</span>';
                        const row = cell.getRow().getData() || {};
                        if (row.is_parent_summary) return cell1;
                        return cell1 + temuCvrTrendArrowHtml(val, parseFloat(row.cvr_60) || 0);
                    }
                },
                {
                    title: 'TL60 Sold',
                    field: 'temu_l60',
                    hozAlign: 'center',
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu units sold in the prior 30 days (days 31-60), from temu_orders.',
                    formatter: function(cell) {
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: 'Temu L30',
                    field: 'temu_l30',
                    hozAlign: 'center',
                    width: 90,
                    sorter: 'number',
                    headerTooltip: 'Temu L30 qty from temu_orders — same sales table and Pacific L30 window as /temu-tabulator Qty Purchased. Arrow compares Temu L30 vs TL60 Sold: green up = L30 is higher, red down = L30 is lower, grey = equal.',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const l30 = Math.round(parseFloat(cell.getValue()) || 0);
                        const l60 = Math.round(parseFloat(rowData.temu_l60) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (l30 > l60) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (l30 < l60) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l60 > 0 ? Math.round(((l30 - l60) / l60) * 100) : (l30 > 0 ? 100 : 0);
                        const tip = 'Temu L30 ' + l30 + ' vs TL60 ' + l60 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + l30 +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: 'TL7 Sold',
                    field: 'temu_l7',
                    hozAlign: 'center',
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu units sold in the last 7 complete Pacific days (ending yesterday), from temu_orders.',
                    formatter: function(cell) {
                        return Math.round(parseFloat(cell.getValue()) || 0);
                    }
                },
                {
                    title: 'PTL30',
                    field: 'p_tl30',
                    hozAlign: 'center',
                    width: 80,
                    sorter: 'number',
                    headerTooltip: 'Projected Temu units sold (30-day pace) = TL7 Sold \u00f7 7 \u00d7 30. Arrow compares PTL30 vs Temu L30: green up = projected is higher, red down = projected is lower, grey = equal.',
                    mutator: function(value, data) {
                        return ((parseFloat(data.temu_l7) || 0) / 7) * 30;
                    },
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData() || {};
                        const p = Math.round(parseFloat(cell.getValue()) || 0);
                        const l30 = Math.round(parseFloat(rowData.temu_l30) || 0);
                        let color = '#6c757d', icon = 'fa-minus', label = 'equal';
                        if (p > l30) { color = '#28a745'; icon = 'fa-arrow-up'; label = 'up'; }
                        else if (p < l30) { color = '#dc3545'; icon = 'fa-arrow-down'; label = 'down'; }
                        const pct = l30 > 0 ? Math.round(((p - l30) / l30) * 100) : (p > 0 ? 100 : 0);
                        const tip = 'PTL30 ' + p + ' vs Temu L30 ' + l30 + ' (' + (pct > 0 ? '+' : '') + pct + '%) \u2013 ' + label;
                        return '<span style="white-space:nowrap;">' + p +
                            ' <i class="fas ' + icon + '" style="color:' + color + ';font-size:11px;margin-left:3px;" title="' + tip + '"></i></span>';
                    }
                },
                {
                    title: 'Views',
                    field: 'views',
                    hozAlign: 'center',
                    width: 60,
                    sorter: 'number',
                    headerTooltip: 'Same as /temu1-data Views: SUM(temu_view_data.product_clicks) by Goods ID; Ads API fallback when the sheet has no row'
                },
                @include('partials.analytics-sku-reviews-column', ['marketplace' => 'temu'])
                {
                    title: 'Std Prc',
                    field: 'STANDARD_PRICE',
                    hozAlign: 'center',
                    width: 88,
                    sorter: 'number',
                    headerTooltip: 'Standard Price (Std Prc) — same shared value as /amazon-tabulator-view.',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary) return '';
                        const std = parseFloat(cell.getValue()) || 0;
                        if (!(std > 0)) return '<span style="color: #6c757d;">—</span>';
                        const tri = (window.SpriceLmpCap && typeof SpriceLmpCap.reviewStdTriangleHtml === 'function')
                            ? SpriceLmpCap.reviewStdTriangleHtml(rowData) : '';
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;font-weight:600;">$' + std.toFixed(2) + tri + '</span>';
                    }
                },
                {
                    title: 'Std Diff',
                    field: 'std_prc_diff',
                    hozAlign: 'center',
                    width: 62,
                    headerTooltip: 'Std Diff = (Std Prc − Temu Price) / Temu Price × 100, same as /amazon-tabulator-view. Pink = above the Sprc Dil Diff threshold (default 20%: Sprc Dil adds +10 to the Target SNROI), red = below −5%, green = the rest.',
                    sorter: tabSortBlankLast(function(d) { return ntoStdPrcDiffPct(d); }),
                    formatter: function(cell) {
                        return ntoRenderStdPrcDiff(cell.getElement(), cell.getRow().getData());
                    }
                },
                {
                    title: 'B Price',
                    field: 'base_price',
                    hozAlign: 'center',
                    width: 66,
                    sorter: 'number',
                    headerTooltip: 'B Price = the Base Price Temu holds on a Listed SKU. Incomplete, Draft, and Deleted goods stay blank. Price = (Base + $2.99) ÷ 0.88 when that is under $30, else Base ÷ 0.88.',
                    formatter: function(cell) {
                        const base = parseFloat(cell.getValue()) || 0;
                        if (!(base > 0)) {
                            return '<span style="color: #6c757d;">—</span>';
                        }
                        return '<span style="font-weight: 600;">$' + base.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Price',
                    field: 't_price',
                    hozAlign: 'center',
                    cellMouseEnter: function(e, cell) { temuRuleTipShow('price', cell); },
                    cellMouseLeave: function() { temuRuleTipScheduleHide(); },
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu Price = the S PRC that gives this Listed base = (Base + $2.99) ÷ 0.88 when that is under $30, else Base ÷ 0.88. Exact inverse of S Base Prc. Blank when the SKU is not Listed.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const base = parseFloat(row.base_price) || 0;
                        const tPrice = parseFloat(cell.getValue()) || 0;
                        if (!(tPrice > 0) || !(base > 0)) {
                            return '<span style="color: #6c757d;">—</span>';
                        }
                        const withShip = +(base + 2.99).toFixed(2);
                        const tip = withShip < 30
                            ? ('Temu Price = (Base + $2.99) ÷ 0.88 → ($' + base.toFixed(2) + ' + $2.99) ÷ 0.88 = $' + tPrice.toFixed(2))
                            : ('Temu Price = Base ÷ 0.88 → $' + base.toFixed(2) + ' ÷ 0.88 = $' + tPrice.toFixed(2) + ' (S R prc $30 or more, no $2.99)');
                        const live = parseFloat(row.temu_price || tPrice) || tPrice;
                        const lmp = temuBadgeLmpValue(row);
                        // Red = Temu Price is above the LMP or above Amazon / eBay 1-3 / TikTok 1-2 (hover lists which).
                        const redTri = ntoTemuPriceAlertHtml(row);
                        const purpleTri = (window.PriceLt80LmpBadge
                            ? PriceLt80LmpBadge.triangleHtml(live, lmp) : '');
                        return '<span style="font-weight: 600;">$' + tPrice.toFixed(2) + '</span>'
                            + redTri + purpleTri;
                    }
                },
                {
                    title: 'Recom B Prc',
                    field: 'recommended_base_price',
                    cssClass: 'nto-rec-yellow',
                    hozAlign: 'center',
                    width: 78,
                    sorter: 'number',
                    headerTooltip: 'Recom B Prc = the base price Temu recommends (temu_metrics.recommended_base_price). Compare with B Price.',
                    formatter: function(cell) {
                        const base = parseFloat(cell.getValue()) || 0;
                        if (!(base > 0)) return '<span style="color: #6c757d;">—</span>';
                        return '<span style="font-weight: 600;">$' + base.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Rec Recom',
                    field: 'recommended_price',
                    cssClass: 'nto-rec-yellow',
                    hozAlign: 'center',
                    width: 78,
                    sorter: 'number',
                    headerTooltip: 'Rec Recom = Temu\'s recommended base on the same scale as Price: (Recom B Prc + $2.99) ÷ 0.88 when that is under $30, else Recom B Prc ÷ 0.88.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const rec = parseFloat(cell.getValue()) || 0;
                        if (!(rec > 0)) return '<span style="color: #6c757d;">—</span>';
                        const base = parseFloat(row.recommended_base_price) || 0;
                        const tip = base > 0
                            ? ('Recom B Prc $' + base.toFixed(2) + ' → Rec Recom $' + rec.toFixed(2))
                            : ('Rec Recom $' + rec.toFixed(2));
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + rec.toFixed(2) + '</span>';
                    }
                },
                ...ntoMarketPrcColumns(),
                ...ntoMarketIdColumns(),
                ...ntoMarketLinkColumns(),
                {
                    title: '12% $',
                    field: 'temu_price_12',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        return ((parseFloat((aRow.getData() || {}).t_price) || 0) * 0.12)
                            - ((parseFloat((bRow.getData() || {}).t_price) || 0) * 0.12);
                    },
                    headerTooltip: '12% $ = Temu Price × 12%',
                    formatter: function(cell) {
                        const tPrice = parseFloat((cell.getRow().getData() || {}).t_price) || 0;
                        if (!(tPrice > 0)) return '<span style="color: #6c757d;">—</span>';
                        const amt = +(tPrice * 0.12).toFixed(2);
                        const tip = '12% of Temu Price → $' + tPrice.toFixed(2) + ' × 12% = $' + amt.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + amt.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Disc $',
                    field: 'disc_amt',
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    width: 66,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        return ntoRowDiscAmt(aRow.getData() || {}) - ntoRowDiscAmt(bRow.getData() || {});
                    },
                    headerTooltip: 'Disc $ = Std Price × Disc % (Disc % = Sum disc = PM). Promo Price pushed to Temu = (Std × 0.88) − Disc $; Base = Price − $2.99 when Price is under $30.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const amt = ntoRowDiscAmt(row);
                        if (!(amt > 0)) return '<span style="color: #6c757d;">—</span>';
                        const std = parseFloat(row.STANDARD_PRICE) || 0;
                        const pm = ntoRowPm(row);
                        const tip = 'Disc $ = Std Price × Disc % → $' + std.toFixed(2) + ' × ' + pm + '% = $' + amt.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip.replace(/"/g, '&quot;') + '">$' + amt.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Ship Disc',
                    field: 'ship_disc',
                    hozAlign: 'center',
                    width: 66,
                    sorter: function(a, b, aRow, bRow) {
                        const x = ntoRowShipDisc(aRow.getData() || {});
                        const y = ntoRowShipDisc(bRow.getData() || {});
                        return (x == null ? -1 : x) - (y == null ? -1 : y);
                    },
                    headerTooltip: 'Ship Disc = $2.99 when Price After Discount is $30 or less. Otherwise blank.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = ntoRowShipDisc(row);
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        const p = ntoRowPriceAfterDisc(row);
                        const tip = 'Price After Discount $' + p.toFixed(2) + ' ≤ $30 → Ship Disc $' + v.toFixed(2);
                        return '<span style="font-weight: 600;" title="' + tip + '">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'Temu Ship',
                    field: 'temu_ship',
                    hozAlign: 'center',
                    width: 70,
                    sorter: 'number',
                    headerTooltip: 'Temu Ship from Product Master.',
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        return '<span style="font-weight: 600;">$' + v.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'GPFT$',
                    field: 'gpft_dollar',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuGpftDollars),
                    headerTooltip: 'GPFT$ = recovery of the live Temu base × margin − LP − Temu Ship (recovery = base + $2.99 when under $27.01, the exact inverse of S Base Prc). Same chain as S Profit, so equal S Base Prc and Promo Base Prc give equal GPFT$ and SPFT$.',
                    formatter: function(cell) {
                        const n = temuGpftDollars(cell.getRow().getData() || {});
                        if (n == null) return '';
                        const color = n < 0 ? '#dc3545' : (n > 0 ? '#28a745' : '#6c757d');
                        return '<span style="color: ' + color + '; font-weight: 600;">$' + n.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'GROI%',
                    field: 'roi_percent',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuGroiPercent),
                    headerTooltip: 'GROI% = Gpft / LP. Gpft = recovery of the live Temu base (base + $2.99 under $27.01) × margin − Temu Ship − LP, same chain as S Profit on S PRC',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuGroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'Gpft $' + temuPriceProfit(row).toFixed(2) + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'GPRFT%',
                    field: 'profit_percent',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuGpftPercent),
                    headerTooltip: 'GPRFT% = Gpft / Price (S PRC equivalent of the live base). Gpft = recovery of the live Temu base (base + $2.99 under $27.01) × margin − Temu Ship − LP, same chain as S Profit on S PRC',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuGpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'Gpft $' + temuPriceProfit(row).toFixed(2) + ' ÷ Price $' + temuPriceBasis(row).toFixed(2);
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'NPFT%',
                    field: 'npft_percent',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuNpftPercent),
                    headerTooltip: 'NPFT% = NPFT$ ÷ Price. NPFT$ = Gpft − (Price × Ads%), Price = S PRC equivalent of the live base. Ads% is the header Ads badge. Gpft = recovery of the live Temu base (base + $2.99 under $27.01) × margin − Temu Ship − LP, same chain as S Profit on S PRC',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuNpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'NPFT $' + temuNpftDollars(row).toFixed(2) + ' (Gpft $' + temuPriceProfit(row).toFixed(2)
                            + ' − Ads ' + temuAdsPercentForNet().toFixed(1) + '% of Price) ÷ Price $'
                            + temuPriceBasis(row).toFixed(2);
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'NROI%',
                    field: 'nroi_percent',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuNroiPercent),
                    headerTooltip: 'NROI% = NPFT$ ÷ LP. NPFT$ = Gpft − (Temu Price × Ads%). Ads% is the header Ads badge.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuNroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'NPFT $' + temuNpftDollars(row).toFixed(2) + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'Recom GROI%',
                    field: 'recom_roi_percent',
                    cssClass: 'nto-rec-yellow',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuRecomGroiPercent),
                    headerTooltip: 'Recom GROI% = Gpft ÷ LP, with Gpft = recovery of Recom B Prc (+ $2.99 under $30) × margin − Temu Ship − LP. Same as GROI% but on the recommended base.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuRecomGroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'Gpft $' + temuRecomGpftDollars(row).toFixed(2) + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                {
                    title: 'Recom GPRFT%',
                    field: 'recom_profit_percent',
                    cssClass: 'nto-rec-yellow',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuRecomGpftPercent),
                    headerTooltip: 'Recom GPRFT% = Gpft ÷ Rec Recom, on the recommended base. Same as GPRFT% but on Recom B Prc.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuRecomGpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'Gpft $' + temuRecomGpftDollars(row).toFixed(2) + ' ÷ Rec Recom $' + temuRecomBasis(row).toFixed(2);
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'Recom NPFT%',
                    field: 'recom_npft_percent',
                    cssClass: 'nto-rec-yellow',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuRecomNpftPercent),
                    headerTooltip: 'Recom NPFT% = (Gpft − Rec Recom × Ads%) ÷ Rec Recom, on the recommended base. Ads% is the header Ads badge.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuRecomNpftPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'NPFT $' + temuRecomNpftDollars(row).toFixed(2) + ' (Gpft $' + temuRecomGpftDollars(row).toFixed(2)
                            + ' − Ads ' + temuAdsPercentForNet().toFixed(1) + '% of Rec Recom) ÷ Rec Recom $' + temuRecomBasis(row).toFixed(2);
                        return temuPercentCell(value, 'pft', tip);
                    }
                },
                {
                    title: 'Recom NROI%',
                    field: 'recom_nroi_percent',
                    cssClass: 'nto-rec-yellow',
                    hozAlign: 'center',
                    width: 80,
                    sorter: temuComputedSorter(temuRecomNroiPercent),
                    headerTooltip: 'Recom NROI% = NPFT$ ÷ LP, on the recommended base. Ads% is the header Ads badge.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const value = temuRecomNroiPercent(row);
                        if (value == null) return '<span style="color: #6c757d;">—</span>';
                        const tip = 'NPFT $' + temuRecomNpftDollars(row).toFixed(2) + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(value, 'roi', tip);
                    }
                },
                // Big Sale: discount %, the four margins the SKU keeps after it, and whether it is running.
                ntoBsDiscountColumn(),
                ntoBsMetricColumn('gpft'),
                ntoBsMetricColumn('groi'),
                ntoBsMetricColumn('npft'),
                ntoBsMetricColumn('nroi'),
                ntoBsStatusColumn(),
                {
                    title: 'LMP',
                    field: 'lmp_raw',
                    hozAlign: 'center',
                    width: 88,
                    sorter: 'number',
                    headerTooltip: 'Lowest LMP from the modal: Price + Delivery (Del $2.99 when Price < $27). Same as Temu 2.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData();
                        const raw = parseFloat(cell.getValue());
                        const displayVal = raw > 0 ? raw : null;
                        const display = displayVal != null
                            ? (displayVal % 1 === 0 ? displayVal.toLocaleString() : displayVal.toFixed(2))
                            : '-';
                        // PARENT rows: average LMP only, the entries / edit modal belong to a SKU.
                        if (row._nto_agg) return displayVal != null ? '<span class="lmp-display">' + display + '</span>' : '<span style="color: #999;">-</span>';
                        const sku = String(row.sku || row['(Child) sku'] || '').replace(/"/g, '&quot;');
                        const count = Array.isArray(row.lmp_entries) ? row.lmp_entries.length : 0;
                        const title = count > 0
                            ? ('Lowest LMP $' + (displayVal != null ? Number(displayVal).toFixed(2) : '-') + ' (' + count + ' entries) - click to edit')
                            : 'Click to add LMP';
                        return '<span class="lmp-display" title="' + title.replace(/"/g, '&quot;') + '">'
                            + (display !== '-' ? display : '<span style="color: #999;">-</span>')
                            + '</span>' + ntoTemuAffectedAlertHtml(row, 'lmp') + ' <button type="button" class="btn btn-sm btn-link p-0 lmp-eye-btn" data-sku="' + sku + '" title="' + title.replace(/"/g, '&quot;') + '"><i class="fas fa-info-circle text-info"></i></button>';
                    },
                    cellClick: function(e, cell) {
                        if (e.target.closest('.lmp-eye-btn')) {
                            e.stopPropagation();
                            const row = cell.getRow().getData();
                            openLmpModal(row.sku || row['(Child) sku'], row.lmp_entries || []);
                        }
                    }
                },
                // Age Disc, Dil Disc, LMP Disc, B Disc, Pricing, 0 Sold, CVR Disc, Rev Disc, Sum disc, Sum Disc $ — the same Std prc vs dil
                // discount columns /amazon-tabulator-view and /temu3-decrease show (Sum disc is the Disc % Disc $ uses).
                ...((typeof chStdDiscColumns === 'function')
                    ? chStdDiscColumns().filter(function(c) { return typeof chStdAppendDiscColumnsFilter !== 'function' || chStdAppendDiscColumnsFilter(c); })
                    : []),
                {
                    title: 'Sprc Dil',
                    field: 'SPRC_DIL',
                    hozAlign: 'center',
                    width: 78,
                    sorter: function(a, b, aRow, bRow) {
                        const val = function(row) {
                            return (typeof ebaySprcDilForRow === 'function')
                                ? (ebaySprcDilForRow(row) || 0)
                                : 0;
                        };
                        return val(aRow.getData()) - val(bRow.getData());
                    },
                    headerTooltip: 'Target SNROI uses the Dil slab (OV L30 ÷ INV), even when Temu L30 = 0. Dil = 0 uses the 0–0 slab. Outside the ranges, the nearest slab applies.',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (typeof ebayDilGroiMetaForRow !== 'function') return '';
                        const meta = ebayDilGroiMetaForRow(rowData);
                        if (!meta || !(meta.sprc > 0)) return '';
                        const tip = (typeof ebayDilGroiTipText === 'function')
                            ? ebayDilGroiTipText(meta)
                            : ('Dil ' + (isFinite(meta.dil) ? meta.dil.toFixed(1) : '0') + '%'
                                + ' → ' + meta.label
                                + ' → SNROI ' + meta.groi + '%'
                                + ' → $' + meta.sprc.toFixed(2));
                        return '<span title="' + String(tip).replace(/"/g, '&quot;') + '" style="font-weight:600;color:#6f42c1;">$'
                            + Number(meta.sprc).toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'S PRC',
                    field: 'sprice',
                    cellMouseEnter: function(e, cell) { temuRuleTipShow('sprice', cell); },
                    cellMouseLeave: function() { temuRuleTipScheduleHide(); },
                    download: true,
                    accessorDownload: function(value, data) {
                        const shown = temuDisplayedSprice(data);
                        return shown > 0 ? +Number(shown).toFixed(2) : '';
                    },
                    hozAlign: 'center',
                    width: 88,
                    headerSort: true,
                    sorter: temuComputedSorter(function(d) { return temuDisplayedSprice(d); }),
                    headerTooltip: 'S PRC follows the ON switch. Sprc Dil ON: the price that lands SNROI on the Dil slab\'s Target SNROI (plus CVR / Age / Diff points), then LMP − x%, and never above Std Prc. Std prc vs dil ON: Std minus Age, Dil, CVR and Review discounts, then LMP. Red triangle = LMP. Blue triangle = S Base Prc ≠ Promo Base Prc.',
                    formatter: function(cell) {
                        const rowData = cell.getRow().getData();
                        if (rowData.is_parent_summary) return '';
                        const model = temuSpriceCellModel(rowData);
                        const value = model.value;
                        ntoPaintedSprice.set(rowData, value);
                        if (!(value > 0)) return '';
                        const live = parseFloat(rowData.t_price) || parseFloat(rowData.temu_price) || 0;
                        const lmp = model.lmp || temuLmpRefPrice(rowData) || 0;
                        const formatted = '$' + value.toFixed(2);
                        const zeroSoldOwns = typeof chPromoTemuZeroSoldOwnsSprice === 'function'
                            && chPromoTemuZeroSoldOwnsSprice(rowData);
                        // Clearance "C" and Std Prc cap marks (same as Amazon). A Std cap replaces the red LMP triangle.
                        const stdM = (window.chClr && typeof chClr.stdMarks === 'function') ? chClr.stdMarks(rowData, value, lmp) : { kind: '', color: '', html: '' };
                        const overLmp = !zeroSoldOwns && !stdM.kind && (model.lmpAlert || (lmp > 0 && value + 0.0001 >= lmp));
                        const priceHtml = overLmp
                            ? '<span style="color:#dc3545;font-weight:600;">' + formatted + '</span>'
                            : (stdM.color ? '<span style="color:' + stdM.color + ';font-weight:600;">' + formatted + '</span>' : formatted);
                        const redTri = overLmp
                            ? '<i class="fas fa-exclamation-triangle" style="color:#dc3545;font-size:10px;margin-left:3px;" title="S PRC capped at LMP $'
                                + Number(lmp || 0).toFixed(2) + '"></i>'
                            : '';
                        const blueTri = ntoBaseMismatch(rowData)
                            ? '<i class="fas fa-exclamation-triangle" style="color:#0d6efd;font-size:10px;margin-left:3px;" title="S Base Prc $'
                                + Number(ntoRowSBasePrc(rowData)).toFixed(2) + ' ≠ Promo Base Prc $' + Number(ntoRowPromoBasePrc(rowData)).toFixed(2) + '"></i>'
                            : '';
                        const clrMark = (window.chClr && chClr.markHtml) ? chClr.markHtml(rowData) : '';
                        return '<span style="white-space:nowrap;display:inline-flex;align-items:center;gap:2px;">' + priceHtml + clrMark + redTri + blueTri + (stdM.html || '') + '</span>';
                    }
                },
                {
                    title: 'S R prc',
                    field: 's_recovery',
                    hozAlign: 'center',
                    width: 70,
                    sorter: temuComputedSorter(function(d) { const s = temuDisplayedSprice(d); return s > 0 ? temuSRecovery(s) : null; }),
                    headerTooltip: 'S R prc = S PRC × 0.88. When S PRC is showing the LMP, the same rule applies to the LMP.',
                    formatter: function(cell) {
                        const sprice = temuDisplayedSprice(cell.getRow().getData() || {});
                        if (!(sprice > 0)) return '';
                        return '$' + temuSRecovery(sprice).toFixed(2);
                    }
                },
                {
                    title: 'S Base Prc',
                    field: 'stemu_price',
                    hozAlign: 'center',
                    width: 78,
                    sorter: temuComputedSorter(ntoRowSBasePrc),
                    download: true,
                    downloadTitle: 'S Base Prc',
                    accessorDownload: function(value, data) {
                        const n = ntoRowSBasePrc(data);
                        return n == null ? '' : n;
                    },
                    headerTooltip: 'S Base Prc = S R prc. When S R prc is under $30, S Base Prc = S R prc − $2.99. This is the base that gets pushed.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const n = ntoRowSBasePrc(row);
                        const bad = ntoPaintBaseMismatch(cell, row);
                        if (n == null) return '';
                        if (!bad) return '$' + n.toFixed(2);
                        const promo = ntoRowPromoBasePrc(row);
                        return '<span style="font-weight: 600;white-space:nowrap;" title="S Base Prc $' + n.toFixed(2) + ' does not match Promo Base Prc $' + promo.toFixed(2) + '">$' + n.toFixed(2) + '</span>'
                            + NTO_BASE_MISMATCH_TRI;
                    }
                },
                {
                    title: 'Push',
                    field: '_push',
                    hozAlign: 'center',
                    width: 44,
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const rank = function(d) {
                            const st = ntoRowPushState(d);
                            if (st === 'pushed') return 4;
                            if (st === 'pushing') return 3;
                            if (st === 'error') return 2;
                            return ntoRowPushPrice(d) > 0 ? 1 : 0;
                        };
                        return rank(aRow.getData()) - rank(bRow.getData());
                    },
                    headerTooltip: 'Push to Temu: Std Prc as the cross price and S Base Prc as the supplier price. Clock = submitted, double tick = confirmed by Temu. Checked rows push together.',
                    formatter: function(cell) {
                        return ntoPushCellHtml(cell.getRow().getData());
                    }
                },
                {
                    title: 'S Profit',
                    field: 's_profit',
                    hozAlign: 'center',
                    width: 88,
                    sorter: temuComputedSorter(function(d) { return temuSpftDollars(d); }),
                    headerTooltip: 'S Profit = S Recovery × marketplace% − LP − Temu Ship',
                    formatter: function(cell) {
                        const sProfit = temuSpftDollars(cell.getRow().getData() || {});
                        if (sProfit == null) return '';
                        const color = sProfit < 0 ? '#dc3545' : (sProfit > 0 ? '#28a745' : '#6c757d');
                        return '<span style="color: ' + color + '; font-weight: 600;">$' + sProfit.toFixed(2) + '</span>';
                    }
                },
                {
                    title: 'SGROI%',
                    field: 'sgroi_percent',
                    hozAlign: 'center',
                    width: 70,
                    sorter: temuComputedSorter(temuSgroiPercent),
                    headerTooltip: 'SGROI% = S Profit ÷ LP. S Profit = S Recovery × margin − LP − Temu Ship. Gross (before Ads%). SNROI% = this minus the ads on S PRC.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = temuSgroiPercent(row);
                        if (v == null) return '';
                        const tip = 'S Profit $' + (temuSpftDollars(row) || 0).toFixed(2) + ' ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(v, 'roi', tip);
                    }
                },
                {
                    title: 'SNROI%',
                    field: 'snroi_percent',
                    hozAlign: 'center',
                    width: 70,
                    sorter: temuComputedSorter(temuSnroiPercent),
                    headerTooltip: 'SNROI% = live SNPFT$ ÷ LP at S PRC. SNPFT$ = S Profit − (S PRC × Ads%), Ads% = the header Ads badge. With Sprc Dil ON it matches the Dil + CVR + Age + Diff Target SNROI (lower only when LMP or Std Prc caps S PRC). With Std prc vs dil ON it follows that rule\'s price.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = temuSnroiPercent(row);
                        if (v == null) return '';
                        const tip = 'SNPFT $' + (temuSnpftDollars(row) || 0).toFixed(2) + ' (S Profit − Ads ' + temuAdsPercentForNet().toFixed(1) + '% of S PRC) ÷ LP $' + (parseFloat(row.lp) || 0).toFixed(2);
                        return temuPercentCell(v, 'roi', tip);
                    }
                },
                {
                    title: 'SGPRFT%',
                    field: 'sgprft_percent',
                    hozAlign: 'center',
                    width: 78,
                    sorter: temuComputedSorter(temuSgpftPercent),
                    headerTooltip: 'SGPRFT% = S Profit ÷ S PRC. S Profit = S R prc × margin − LP − Temu Ship',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = temuSgpftPercent(row);
                        if (v == null) return '';
                        const tip = 'S Profit $' + (temuSpftDollars(row) || 0).toFixed(2) + ' ÷ S PRC $' + temuRowSpriceValue(row).toFixed(2);
                        return temuPercentCell(v, 'pft', tip);
                    }
                },
                {
                    title: 'SNPFT',
                    field: 'snpft_percent',
                    hozAlign: 'center',
                    width: 70,
                    sorter: temuComputedSorter(temuSnpftPercent),
                    headerTooltip: 'SNPFT% = (S Profit − S PRC × Ads%) ÷ S PRC = SGPRFT% − Ads%. Ads% is the header Ads badge, same as Amazon.',
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = temuSnpftPercent(row);
                        if (v == null) return '';
                        const tip = 'SNPFT $' + (temuSnpftDollars(row) || 0).toFixed(2) + ' (S Profit − Ads ' + temuAdsPercentForNet().toFixed(1) + '% of S PRC) ÷ S PRC $' + temuRowSpriceValue(row).toFixed(2);
                        return temuPercentCell(v, 'pft', tip);
                    }
                },
                {
                    title: 'LP',
                    field: 'lp',
                    hozAlign: 'center',
                    width: 60,
                    sorter: 'number',
                    headerTooltip: 'LP from Product Master.',
                    formatter: function(cell) {
                        const v = parseFloat(cell.getValue());
                        if (!(v > 0)) return '<span style="color: #6c757d;">—</span>';
                        return '<span style="font-weight: 600;">$' + v.toFixed(2) + '</span>';
                    }
                },
            ])
        });

        table.on('tableBuilt', function() {
            applyColumnVisibilityFromServer();
            buildColumnDropdown();
        });

        // Std Diff follows the row when Std Prc or the Temu Price changes.
        table.on('rowUpdated', function(row) {
            try {
                const c = row.getCell('std_prc_diff');
                if (!c) return;
                const el = c.getElement();
                el.innerHTML = ntoRenderStdPrcDiff(el, row.getData());
            } catch (e) { /* ignore */ }
        });

        table.on('rowSelectionChanged', function() {
            if (typeof window.ntoBigSaleSelectionChanged === 'function') window.ntoBigSaleSelectionChanged();
        });

        @include('partials.temu-manual-price-push', ['marketplace' => 'Temu 1'])

        table.on('dataLoaded', function() {
            if (typeof window.ntoBigSaleRefreshButton === 'function') window.ntoBigSaleRefreshButton();
            temuClearCapMemo();
            applyFilters();
            window._ntoReloadPushQueued = false;
            setTimeout(function() {
                temuClearCapMemo();
                if (typeof updateSummary === 'function') updateSummary();
                ntoSaveTargetsBeforeReloadPush();
            }, 800);
        });

        initNtoReloadPushUi();

        // Every render starts from a clean memo, so a Sprc Dil slab edit (which redraws
        // the table) can never be served a stale cap.
        table.on('renderStarted', temuClearCapMemo);
        table.on('renderComplete', ntoSyncParentArrows);
        table.on('dataChanged', temuClearCapMemo);

        // Authoritative badge refresh: fires after Tabulator finishes filtering.
        table.on('dataFiltered', function() {
            updateSummary();
        });

        $('#sku-search, #parent-search').on('input', applyFiltersDebounced);
        $('#view-type-filter, #inventory-filter, #dil-filter, #cvr-filter, #gpft-filter, #groi-filter, #nroi-filter, #npft-filter, #cvr-trend-filter, #tl30-trend-filter, #ptl30-trend-filter').on('change', applyFilters);

        temuLoadCvrCpnRules();

        (function() {
            const colMenu = document.getElementById('column-dropdown-menu');
            if (!colMenu) return;
            colMenu.addEventListener('change', function(e) {
                if (e.target.type !== 'checkbox') return;
                if (e.target.classList.contains('col-vis-group-toggle')) {
                    const checked = e.target.checked;
                    const groupEl = e.target.closest('.col-vis-group');
                    const itemCbs = groupEl
                        ? groupEl.querySelectorAll('.col-vis-item input[type="checkbox"]')
                        : [];
                    itemCbs.forEach(function(cb) {
                        const field = cb.value;
                        if (alwaysHiddenColumns.indexOf(field) !== -1) return;
                        cb.checked = checked;
                        const col = table.getColumn(field);
                        if (!col) return;
                        if (checked) col.show();
                        else col.hide();
                    });
                    e.target.indeterminate = false;
                    enforceAlwaysHiddenColumns();
                    saveColumnVisibilityToServer();
                    return;
                }
                const field = e.target.value;
                const col = table.getColumn(field);
                if (!col) return;
                if (e.target.checked) col.show();
                else col.hide();
                syncGroupHeaderCheckbox(e.target.closest('.col-vis-group'));
                saveColumnVisibilityToServer();
            });
            colMenu.addEventListener('click', function(e) {
                const showAll = e.target.closest('#show-all-columns-btn');
                if (!showAll) return;
                e.preventDefault();
                e.stopPropagation();
                table.getColumns().forEach(function(col) { col.show(); });
                enforceAlwaysHiddenColumns();
                buildColumnDropdown();
                saveColumnVisibilityToServer();
            });
        })();

        $('#export-l30-btn').on('click', function(e) {
            e.preventDefault();
            temuDownloadSheet('new_temuone_l30.csv');
        });

        if (window.TemuViewDataUpload) {
            TemuViewDataUpload.init({
                formId: 'uploadViewDataForm',
                inputId: 'viewDataFile',
                listId: 'viewDataFileList',
                statusId: 'viewDataUploadStatus',
                onSuccess: function() {
                    if (table) table.setData('{{ route("newtemuone.data.json") }}');
                }
            });
        }
        @if(session('success'))
        showToast(@json(session('success')), 'success');
        @endif
        @if(session('error'))
        showToast(@json(session('error')), 'error');
        @endif
        @if(session('success') || session('error') || (isset($errors) && $errors->any()))
        try {
            const uploadViewModalEl = document.getElementById('uploadViewDataModal');
            if (uploadViewModalEl && window.bootstrap) {
                bootstrap.Modal.getOrCreateInstance(uploadViewModalEl).show();
            }
        } catch (e) {}
        @endif
        $('#newtemuone-cvr-vs-cpn-btn').on('click', function(e) {
            e.preventDefault();
            temuRenderCvrCpnModalTable();
            bootstrap.Modal.getOrCreateInstance(document.getElementById('newTemuoneCvrVsCpnModal')).show();
        });
        $('#newtemuone-cvr-cpn-save-btn').on('click', function(e) {
            e.preventDefault();
            temuSaveCvrCpnRules();
        });
        $(document).on('input change', '#newtemuone-cvr-cpn-tbody .newtemuone-cvr-cpn-input', function() {
            temuCascadeCvrCpnFromInput(this);
        });

        // Sold dropdown (Sold / Sold > 0 / 0 Sold): drives the same filter as the 0 Sold / > 0 Sold badges
        (function() {
            function soldDdSync() { $('#sold-filter').val((zeroSoldFilterActive ? 'zero' : (moreSoldFilterActive ? 'sold' : 'all'))); }
            $('#sold-filter').on('change', function() {
                const v = $(this).val();
                zeroSoldFilterActive = (v === 'zero'); moreSoldFilterActive = (v === 'sold');
        if (v !== 'all') { blueTriangleFilterActive = priceLt80LmpFilterActive = missingLmpFilterActive = lmpAlertFilterActive = priceAlertFilterActive = false; }
                applyFilters();
                soldDdSync();
            });
            // Badge clicks (and other badges that reset the sold flags) re-sync the dropdown
            document.addEventListener('click', function(ev) {
                if (ev.target && ev.target.closest && ev.target.closest('.badge')) setTimeout(soldDdSync, 0);
            }, true);
            soldDdSync();
        })();

        // Badge filters — one at a time, click again to clear (same as /temu2-decrease).
        const badgeFilters = [
            ['#zero-sold-count-badge', 'zeroSold'],
            ['#more-sold-count-badge', 'moreSold'],
            ['#newtemuone-blue-triangle-badge', 'blueTriangle'],
            ['#newtemuone-price-lt80-lmp-badge', 'priceLt80Lmp'],
            ['#newtemuone-missing-lmp-badge', 'missingLmp'],
            ['#newtemuone-lmp-alert-badge', 'lmpAlert'],
            ['#newtemuone-price-alert-badge', 'priceAlert']
        ];
        badgeFilters.forEach(function(pair) {
            $(document).on('click', pair[0], function(e) {
                // The trend dot belongs to rolling history, not the filter.
                if (e.target && e.target.closest && e.target.closest('.summary-trend-dot')) return;
                const want = pair[1];
                const next = {
                    zeroSold: false,
                    moreSold: false,
                    blueTriangle: false,
                    priceLt80Lmp: false,
                    missingLmp: false,
                    lmpAlert: false,
                    priceAlert: false
                };
                const current = {
                    zeroSold: zeroSoldFilterActive,
                    moreSold: moreSoldFilterActive,
                    blueTriangle: blueTriangleFilterActive,
                    priceLt80Lmp: priceLt80LmpFilterActive,
                    missingLmp: missingLmpFilterActive,
                    lmpAlert: lmpAlertFilterActive,
                    priceAlert: priceAlertFilterActive
                };
                next[want] = !current[want];
                zeroSoldFilterActive = next.zeroSold;
                moreSoldFilterActive = next.moreSold;
                blueTriangleFilterActive = next.blueTriangle;
                priceLt80LmpFilterActive = next.priceLt80Lmp;
                missingLmpFilterActive = next.missingLmp;
                lmpAlertFilterActive = next.lmpAlert;
                priceAlertFilterActive = next.priceAlert;
                applyFilters();
                // Alert button ON: open the modal (edit S PRC / match to eBay S PRC).
                if (want === 'priceAlert' && priceAlertFilterActive) ntoOpenPriceAlertModal();
            });
        });

        $(document).on('click', '.copy-sku-btn', function(e) {
            e.stopPropagation();
            const sku = $(this).data('sku');
            navigator.clipboard.writeText(sku).then(() => {
                showToast(`Copied: ${sku}`, 'success');
            });
        });

        $(document).on('click', '#newTemuoneSaveLinksBtn', function() {
            if (!newTemuoneEditLinksRow) return;
            const d = newTemuoneEditLinksRow.getData();
            const sku = d['(Child) sku'] || d.sku || '';
            const sellerLink = document.getElementById('newTemuoneSellerLinkInput').value.trim();
            const buyerLink = document.getElementById('newTemuoneBuyerLinkInput').value.trim();
            const $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');

            $.ajax({
                url: '{{ route("newtemuone.save.links") }}',
                method: 'POST',
                data: {
                    sku: sku,
                    buyer_link: buyerLink,
                    seller_link: sellerLink
                },
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function(res) {
                    if (res && res.success) {
                        newTemuoneEditLinksRow.update({
                            'S Link': res.seller_link || '',
                            'B Link': res.buyer_link || ''
                        }).then(function() {
                            newTemuoneEditLinksRow.reformat();
                        }).catch(function() {
                            newTemuoneEditLinksRow.reformat();
                        });
                        showToast('Links saved', 'success');
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('newTemuoneEditLinksModal')).hide();
                    } else {
                        showToast((res && res.message) || 'Error saving links', 'error');
                    }
                },
                error: function(xhr) {
                    let msg = 'Error saving links';
                    if (xhr.responseJSON && xhr.responseJSON.message) msg = xhr.responseJSON.message;
                    showToast(msg, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Save');
                }
            });
        });

        $(document).on('click', '#lmpAddRowBtn', function() {
            const price = $('#lmpNewPrice').val();
            if (!price) {
                showToast('Price is required', 'error');
                return;
            }
            appendLmpTableRow(
                $('#lmpEntriesContainer'),
                price,
                $('#lmpNewDelivery').val(),
                $('#lmpNewLink').val(),
                false,
                lmpModalSku
            );
            $('#lmpNewPrice').val('');
            $('#lmpNewDelivery').val('');
            $('#lmpNewLink').val('');
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('input change', '#lmpEntriesContainer .lmp-price, #lmpEntriesContainer .lmp-delivery, #lmpEntriesContainer .lmp-link', function() {
            updateLmpPriceD($(this).closest('tr'));
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('change', '#lmpEntriesContainer .lmp-ignore-cb', function() {
            const $tr = $(this).closest('tr');
            if (this.checked) {
                $tr.addClass('lmp-ignored-row').data('ignored', 1);
            } else {
                $tr.removeClass('lmp-ignored-row').data('ignored', 0);
            }
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('click', '#lmpEntriesContainer .lmp-remove-row', function() {
            $(this).closest('tr').remove();
            renumberLmpRows();
            updateLmpLowestHighlight();
            scheduleLmpAutosave();
        });

        $(document).on('click', '#lmpEntriesContainer .lmp-open-link', function(e) {
            const href = $(this).closest('tr').find('.lmp-link').val();
            if (!href) {
                e.preventDefault();
                return;
            }
            $(this).attr('href', href);
        });
    });
</script>
@endsection
