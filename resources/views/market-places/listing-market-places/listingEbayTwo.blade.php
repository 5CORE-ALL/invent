@extends('layouts.vertical', ['title' => 'Listing Ebay 2', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

<meta name="csrf-token" content="{{ csrf_token() }}">

@section('css')
    <link rel="stylesheet" href="{{ asset('css/listing-page-tools.css') }}?v=20261028-attach">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* ========== TABLE SHELL ========== */
        #ebay2-listing-wrap {
            overflow-x: auto;
            overflow-y: visible;
            width: 100%;
        }

        #ebay2-listing-wrap .tabulator {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            font-size: 13px;
            background: #fff;
            width: 100% !important;
        }

        .card-body:has(#ebay2-listing-toolbar) {
            width: 100%;
        }

        #ebay2-listing-wrap .tabulator .tabulator-tableholder {
            background: #fff;
        }

        /* ========== HEADER ========== */
        #ebay2-listing-wrap .tabulator .tabulator-header {
            background: #00d5d5;
            border-bottom: 1px solid #ffffff;
        }

        #ebay2-listing-wrap .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-content-holder,
        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-title-holder {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: normal !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: horizontal-tb !important;
            text-orientation: mixed !important;
            transform: none !important;
            white-space: normal !important;
            height: auto !important;
            min-height: 0 !important;
            display: block;
            align-items: unset;
            justify-content: unset;
            font-size: 12.5px;
            font-weight: 700;
            line-height: 1.25;
            padding: 5px 2px;
            text-align: center;
            color: #000 !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content {
            height: auto !important;
            min-height: 34px;
            padding: 0;
        }

        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col {
            height: auto !important;
            min-height: 34px;
            vertical-align: middle;
            background: #00d5d5 !important;
            border-right: 1px solid #ffffff;
            color: #000 !important;
            font-weight: bold;
        }

        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-col-content-holder {
            padding-left: 2px !important;
            padding-right: 2px !important;
        }

        /* Header filters */
        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-header-filter input {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 4px 8px;
            font-size: 12px;
            color: #475569;
            background: #fff;
            box-shadow: none;
        }

        #ebay2-listing-wrap .tabulator .tabulator-header .tabulator-col .tabulator-header-filter input:focus {
            outline: none;
            border-color: #4361ee;
            box-shadow: 0 0 0 2px rgba(67, 97, 238, 0.15);
        }

        /* ========== ROWS / CELLS ========== */
        #ebay2-listing-wrap .tabulator .tabulator-row {
            min-height: 36px;
            border-bottom: 1px solid #f1f5f9;
        }

        #ebay2-listing-wrap .tabulator .tabulator-row .tabulator-cell {
            padding: 5px 6px !important;
            border-right: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        #ebay2-listing-wrap .tabulator-row .tabulator-cell input[type="checkbox"],
        #ebay2-listing-wrap .tabulator-header .tabulator-col input[type="checkbox"] {
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: #4361ee;
            margin: 0;
            vertical-align: middle;
        }

        #ebay2-listing-wrap .tabulator-row.parent-row .tabulator-cell input[type="checkbox"] {
            display: none;
        }

        #ebay2-listing-wrap .tabulator .tabulator-row:hover {
            background-color: #f8fafc !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-row.tabulator-row-even {
            background-color: #fcfcfd;
        }

        #ebay2-listing-wrap .tabulator-row.parent-row,
        #ebay2-listing-wrap .tabulator-row.parent-row .tabulator-cell {
            background-color: #fffef2 !important;
            font-weight: 700 !important;
            color: #0f172a;
        }

        #ebay2-listing-wrap .tabulator-row.parent-row:hover,
        #ebay2-listing-wrap .tabulator-row.parent-row:hover .tabulator-cell {
            background-color: #fefce8 !important;
        }

        /* ========== FOOTER / PAGINATION ========== */
        #ebay2-listing-wrap .tabulator .tabulator-footer {
            background: #f8fafc !important;
            border-top: 1px solid #e2e8f0 !important;
            padding: 10px 16px !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            flex-wrap: wrap;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator label {
            margin-right: 6px;
            font-size: 12px;
            color: #475569;
            font-weight: 600;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page-size {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 4px 8px;
            font-size: 13px;
            color: #475569;
            background: #fff;
            min-height: 36px;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page {
            font-size: 14px !important;
            font-weight: 500 !important;
            min-width: 36px !important;
            height: 36px !important;
            line-height: 36px !important;
            padding: 0 10px !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            background: #fff !important;
            color: #475569 !important;
            cursor: pointer;
            transition: all 0.15s ease !important;
            text-align: center !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page:hover {
            background: #f1f5f9 !important;
            border-color: #cbd5e1 !important;
            color: #1e293b !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page.active {
            background: #4361ee !important;
            border-color: #4361ee !important;
            color: #fff !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(67, 97, 238, 0.3) !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-paginator .tabulator-page[disabled] {
            opacity: 0.4 !important;
            cursor: not-allowed !important;
        }

        #ebay2-listing-wrap .tabulator .tabulator-footer .tabulator-page-counter {
            margin: 0 0.5rem;
            font-size: 12px;
            color: #334155;
        }

        /* ========== TOOLBAR (badges + filters, one line, autofit page) ========== */
        #ebay2-listing-toolbar {
            background: transparent;
            border: none;
            border-radius: 0;
            padding: 0;
            overflow: visible;
            width: 100%;
            box-sizing: border-box;
        }

        #ebay2-listing-toolbar .ebay2-listing-toolbar-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            width: 100%;
            min-width: 0;
            box-sizing: border-box;
        }

        #ebay2-listing-toolbar .listing-stat-badges {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: stretch;
            gap: 0;
            margin: 0;
            padding: 0;
        }

        #ebay2-listing-toolbar .listing-stat-badge {
            flex: 0 0 auto;
            justify-content: center;
            margin: 0 !important;
            border-radius: 0;
        }

        #ebay2-listing-toolbar .listing-stat-badges .listing-stat-badge:first-child {
            border-radius: 8px 0 0 8px;
        }

        #ebay2-listing-toolbar .listing-stat-badges .listing-stat-badge:last-child {
            border-radius: 0 8px 8px 0;
        }

        #ebay2-listing-toolbar .filter-select {
            flex: 0 0 auto;
            min-width: 0;
            width: 92px !important;
            max-width: 92px;
            border-radius: 5px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
            padding: 2px 16px 2px 4px;
            height: 30px;
            line-height: 1.2;
        }

        #ebay2-listing-toolbar .filter-select:focus {
            outline: none;
            border-color: #4361ee;
            box-shadow: 0 0 0 2px rgba(67, 97, 238, 0.15);
        }

        #ebay2-listing-toolbar .toolbar-actions {
            display: flex;
            flex: 0 0 auto;
            align-items: center;
            margin-left: 0;
        }

        #ebay2-listing-toolbar .listing-io-btn {
            border-radius: 5px;
            font-weight: 600;
            font-size: 14px;
            width: 32px;
            height: 30px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            line-height: 1;
        }

        #ebay2-listing-toolbar .listing-io-btn::after {
            display: none;
        }

        #ebay2-listing-toolbar .listing-io-menu {
            min-width: 42px;
            padding: 4px;
        }

        #ebay2-listing-toolbar .listing-io-menu .dropdown-item {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 32px;
            padding: 0;
            border-radius: 4px;
            font-size: 14px;
        }

        #ebay2-listing-toolbar .listing-io-menu .dropdown-item:hover {
            background: #f1f5f9;
        }

        /* ========== STAT BADGES ========== */
        .listing-stat-badge {
            display: inline-flex;
            align-items: center;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: .25rem .4rem;
            border-radius: 6px;
            white-space: nowrap;
            line-height: 1.2;
        }

        .listing-stat-badge > span {
            margin-left: 4px;
            font-weight: 800;
        }

        .listing-stat-badge--req { background: #22c55e; color: #052e16; }
        .listing-stat-badge--nrl { background: #ef4444; color: #fff; }
        .listing-stat-badge--nolink { background: #f59e0b; color: #1c1917; }
        .listing-stat-badge--listed { background: #0ea5e9; color: #fff; }
        .listing-stat-badge--pending { background: #dc3545; color: #fff; }
        .listing-stat-badge--pending {
            cursor: pointer;
            user-select: none;
        }
        .listing-stat-badge--pending:hover {
            filter: brightness(0.95);
        }
        .listing-stat-badge--pending.is-active {
            outline: 2px solid #fff;
            box-shadow: 0 0 0 2px #dc3545;
        }
        .listing-stat-badge--rows { background: #334155; color: #fff; }

        /* ========== DROPDOWNS ========== */
        #ebay2-listing-wrap select.nr-req-dropdown,
        #ebay2-listing-wrap select.listed-dropdown {
            border: 1px solid transparent;
            border-radius: 6px;
            font-weight: 700;
            font-size: 13px;
            padding: 4px 6px;
            cursor: pointer;
            appearance: auto;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }

        #ebay2-listing-wrap select.nr-req-dropdown:focus,
        #ebay2-listing-wrap select.listed-dropdown:focus {
            outline: none;
            box-shadow: 0 0 0 2px rgba(67, 97, 238, 0.25);
        }

        #ebay2-listing-wrap select.nr-req-dropdown[data-val="REQ"],
        #ebay2-listing-wrap select.nr-req-dropdown option.req-option {
            background-color: #28a745;
            color: #fff;
        }

        #ebay2-listing-wrap select.nr-req-dropdown[data-val="NR"],
        #ebay2-listing-wrap select.nr-req-dropdown option.nr-option {
            background-color: #dc3545;
            color: #fff;
        }

        #ebay2-listing-wrap select.listed-dropdown[data-val="Listed"],
        #ebay2-listing-wrap select.listed-dropdown option.listed-option {
            background-color: #28a745;
            color: #fff;
        }

        #ebay2-listing-wrap select.listed-dropdown[data-val="Pending"],
        #ebay2-listing-wrap select.listed-dropdown option.pending-option {
            background-color: #dc3545;
            color: #fff;
        }

        .nrl-badge-btn,
        .listing-auto-badge {
            display: inline-block;
            color: #fff;
            padding: 6px 10px;
            border: none;
            cursor: default;
            font-size: 13px;
            font-weight: 700;
            text-align: center;
            border-radius: 6px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
            min-width: 72px;
        }

        .listing-auto-badge--req,
        .listing-auto-badge--listed { background-color: #28a745; }
        .listing-auto-badge--nrl,
        .listing-auto-badge--not-listed { background-color: #dc3545; }

        .listing-listed-tick {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background-color: #28a745;
            color: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }

        .listing-listed-tick > i {
            font-size: 14px;
            font-weight: 700;
            line-height: 1;
        }

        /* ========== LINK CELL ========== */
        #ebay2-listing-wrap a.listing-item-link {
            font-weight: 600;
            color: #0d6efd;
            text-decoration: none;
        }

        #ebay2-listing-wrap a.listing-item-link:hover {
            color: #1d4ed8 !important;
            text-decoration: underline;
        }

        /* ========== LOADER ========== */
        .card-loader-overlay {
            position: absolute;
            inset: 0;
            background: rgba(255, 255, 255, 0.78);
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 0.375rem;
        }

        .loader-content {
            text-align: center;
            padding: 16px 20px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }

        .loader-text {
            margin-top: 10px;
            font-weight: 600;
            color: #475569;
        }

        /* ========== PLACEHOLDER ========== */
        #ebay2-listing-wrap .tabulator-placeholder {
            color: #64748b;
            font-weight: 600;
            padding: 24px;
        }

    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['page_title' => 'Listing Ebay 2', 'sub_title' => 'Ebay 2'])

    <div class="row">
        <div class="col-12">
            <div class="alert alert-info border-0 shadow-sm mb-3" role="alert">
                <strong>Status page only.</strong>
                This grid shows live eBay 2 listings. To create listings (LitCommerce-style Drafts → fill Category / Business Policies → Save &amp; Publish), open
                <a href="{{ route('listing.manager', ['tab' => 'drafts']) }}" class="alert-link fw-semibold">Listing Manager → Channel Listings</a>.
            </div>
            <div class="card position-relative">
                <div class="card-body">
                    <div id="ebay2-listing-toolbar" class="mb-3">
                        <div class="ebay2-listing-toolbar-row">
                            <div class="listing-stat-badges">
                                <span class="listing-stat-badge listing-stat-badge--req">REQ:<span id="req-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--nrl">NRL:<span id="nrl-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--nolink">No Link:<span id="without-link-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--listed">Listed:<span id="listed-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--pending" id="missing-l-badge" role="button" tabindex="0" title="Click to show Missing L SKUs (REQ + not listed), including the ones with 0 inventory. Click again to clear.">Missing L = 0:<span id="pending-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--pending" id="missing-l-inv-badge" role="button" tabindex="0" title="Click to show Missing L SKUs (REQ + not listed) that have inventory (INV above 0). Click again to clear.">Missing L > 0:<span id="pending-inv-total">0</span></span>
                                <span class="listing-stat-badge listing-stat-badge--rows">Rows:<span id="rows-total">0</span></span>
                            </div>

                            <select id="row-data-type" class="form-select form-select-sm filter-select" aria-label="Data Type">
                                <option value="all" selected>Data Type</option>
                                <option value="sku">SKU (Child)</option>
                                <option value="parent">Parent</option>
                            </select>
                            <select id="inv-filter" class="form-select form-select-sm filter-select" aria-label="INV">
                                <option value="all" selected>INV: All</option>
                                <option value="inv-only">INV Only</option>
                                <option value="inv-zero">INV = 0</option>
                            </select>
                            <select id="nr-req-filter" class="form-select form-select-sm filter-select" aria-label="NRL/REQ">
                                <option value="all" selected>NRL/REQ</option>
                                <option value="REQ">REQ</option>
                                <option value="NR">NRL</option>
                            </select>
                            <select id="link-filter" class="form-select form-select-sm filter-select" aria-label="Buyer Link">
                                <option value="all" selected>Buyer Link</option>
                                <option value="with-link">With Link</option>
                                <option value="without-link">Without Link</option>
                            </select>
                            <select id="listed-filter" class="form-select form-select-sm filter-select" aria-label="Listed">
                                <option value="all" selected>Listed</option>
                                <option value="Listed">Listed Only</option>
                                <option value="Pending">Missing L</option>
                            </select>
                            <button type="button"
                                class="btn btn-sm btn-primary listing-page-tools-btn"
                                id="bulk-publish-btn"
                                title="Publish selected SKUs as parent variations">
                                <i class="fas fa-cloud-upload-alt"></i>
                            </button>
                            <div class="toolbar-actions">
                                <button type="button"
                                    class="btn btn-sm btn-primary listing-io-btn"
                                    id="sales-toggle-btn"
                                    title="Hide the eBay L30, L90 and All sales columns">
                                    <i class="fas fa-eye"></i>
                                </button>
                                <button type="button"
                                    class="btn btn-sm btn-primary listing-io-btn"
                                    id="import-btn"
                                    title="Import">
                                    <i class="fas fa-file-import"></i>
                                </button>
                                <button type="button"
                                    class="btn btn-sm btn-primary listing-io-btn"
                                    id="export-btn"
                                    title="Export the filtered rows, only the columns that are showing">
                                    <i class="fas fa-file-export"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Import Editable Fields</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <a href="{{ asset('sample_excel/sample_listing_file.csv') }}" download class="btn btn-outline-secondary mb-3">📄 Download Sample File</a>
                                    <input type="file" id="importFile" name="file" accept=".csv,.txt" class="form-control" />
                                    <small class="text-muted">Only CSV or TXT files are supported</small>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-primary" id="confirmImportBtn">Import</button>
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    @include('market-places.listing-market-places._listing_publish_modal', ['publishChannel' => 'ebaytwo'])


                    <div id="ebay2-listing-wrap">
                        <div id="eBayTwoListing-table"></div>
                    </div>

                    <div id="data-loader" class="card-loader-overlay" style="display: none;">
                        <div class="loader-content">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <div class="loader-text">Loading Listing data...</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="{{ asset('js/listing-ebay-actions.js') }}?v={{ @filemtime(public_path('js/listing-ebay-actions.js')) }}"></script>
    <script>
        document.body.style.zoom = "80%";

        let ebay2ListingTable = null;
        let allListingData = [];

        function isParentSku(sku) {
            return String(sku || '').toUpperCase().includes('PARENT');
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function showNotification(type, message) {
            const notification = $(`
                <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1080">
                    <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                        ${escapeHtml(message)}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                </div>
            `);
            $('body').append(notification);
            setTimeout(() => notification.find('.alert').alert('close'), 3000);
        }

        function showLoader() {
            $('#data-loader').fadeIn(100);
        }

        function hideLoader() {
            $('#data-loader').fadeOut(100);
        }

        function listingItemId(item) {
            const direct = String((item && (item.eBay_item_id || item.listing_id)) || '').trim();
            if (/^\d{6,}$/.test(direct)) {
                return direct;
            }
            const blobs = [item && item.buyer_link, item && item.seller_link, direct];
            for (let i = 0; i < blobs.length; i++) {
                const text = String(blobs[i] || '');
                const itm = text.match(/\/itm\/(\d{6,})/i);
                if (itm) return itm[1];
                const keyword = text.match(/[?&]keyword=(\d{6,})/i);
                if (keyword) return keyword[1];
            }
            return '';
        }

        function normalizeListingRows(rows) {
            const mapped = (rows || []).map(item => {
                const inv = parseFloat(item.INV) || 0;
                // The server decides Listed (same Missing L total as /missing-listing).
                // A saved buyer or seller link must not turn an ended listing back to Listed.
                const serverDecided = item.listed === 'Listed' || item.listed === 'Pending' || item.listed === 'Created';
                const itemId = serverDecided
                    ? (/^\d{6,}$/.test(String(item.eBay_item_id || '').trim()) ? String(item.eBay_item_id).trim() : '')
                    : listingItemId(item);
                const nrReq = (item.nr_req === 'NR' || item.nr_req === 'NRL') ? 'NR' : 'REQ';
                const listed = item.page_created ? 'Created' : (serverDecided ? item.listed : (itemId ? 'Listed' : 'Pending'));
                return {
                    ...item,
                    parent: item.parent ?? item.Parent ?? '',
                    sku: item.sku ?? '',
                    INV: inv,
                    L30: parseFloat(item.L30) || 0,
                    nr_req: nrReq,
                    listed: listed,
                    eBay_item_id: itemId || null,
                    buyer_link: item.buyer_link || '',
                    seller_link: item.seller_link || '',
                    is_parent: isParentSku(item.sku)
                };
            });

            mapped.sort((a, b) => {
                const parentCmp = String(a.parent || '').localeCompare(String(b.parent || ''), undefined, { sensitivity: 'base' });
                if (parentCmp !== 0) return parentCmp;
                return (a.is_parent ? 1 : 0) - (b.is_parent ? 1 : 0);
            });

            return mapped;
        }

        function calculateTotals() {
            try {
                if (!ebay2ListingTable) {
                    resetMetricsToZero();
                    return;
                }

                const rows = (allListingData && allListingData.length) ? allListingData : (ebay2ListingTable.getData() || []);
                const visibleRows = ebay2ListingTable.getData('active') || [];
                const metrics = {
                    invTotal: 0,
                    reqTotal: 0,
                    nrlTotal: 0,
                    withoutLinkTotal: 0,
                    listedTotal: 0,
                    pendingTotal: 0,
                    pendingInvTotal: 0
                };

                rows.forEach(item => {
                    if (!(item.is_parent || isParentSku(item.sku)) && invFilterPass(item, $('#inv-filter').val())) {
                        const parked = item.listed === 'Created' || item.listed === 'Incomplete' || !!item.page_created;
                        metrics.invTotal += parseFloat(item.INV) || 0;

                        if (item.nr_req === 'REQ') {
                            metrics.reqTotal++;
                            // No Link: REQ rows with no ebay item id (dynamic link unavailable)
                            if (!String(item.eBay_item_id || '').trim()) {
                                metrics.withoutLinkTotal++;
                            }
                        }
                        if (item.nr_req === 'NR') {
                            metrics.nrlTotal++;
                        }
                        if (!parked && item.nr_req !== 'NR') {
                            if (item.listed === 'Listed') {
                                metrics.listedTotal++;
                            }
                        }
                    }

                    // Missing L counts do not follow the INV dropdown: "with 0 Inv" counts every missing SKU, "without 0 Inv" only those with INV above 0.
                    if (!(item.is_parent || isParentSku(item.sku))) {
                        const parkedRow = item.listed === 'Created' || item.listed === 'Incomplete' || !!item.page_created;
                        if (!parkedRow && item.nr_req !== 'NR' && (item.listed === 'Pending' || !item.listed)) {
                            metrics.pendingTotal++;
                            if ((parseFloat(item.INV) || 0) > 0) {
                                metrics.pendingInvTotal++;
                            }
                        }
                    }
                });

                $('#req-total').text(metrics.reqTotal);
                $('#nrl-total').text(metrics.nrlTotal);
                $('#without-link-total').text(metrics.withoutLinkTotal);
                $('#listed-total').text(metrics.listedTotal);
                $('#pending-total').text(metrics.pendingTotal);
                $('#pending-inv-total').text(metrics.pendingInvTotal);
                $('#rows-total').text(visibleRows.length.toLocaleString());
            } catch (error) {
                console.error('Error in calculateTotals:', error);
                resetMetricsToZero();
            }
        }

        function resetMetricsToZero() {
            $('#req-total').text('0');
            $('#nrl-total').text('0');
            $('#without-link-total').text('0');
            $('#listed-total').text('0');
            $('#pending-total').text('0');
            $('#pending-inv-total').text('0');
            $('#rows-total').text('0');
        }

        // INV filter: 'inv-only' keeps rows with stock, 'inv-zero' keeps rows with no stock (INV = 0 or empty), anything else keeps all.
        function invFilterPass(item, mode) {
            const inv = parseFloat(item.INV) || 0;
            if (mode === 'inv-only') return inv > 0;
            if (mode === 'inv-zero') return inv <= 0;
            return true;
        }

        function applyListingFilters() {
            if (!ebay2ListingTable) return;

            const dataType = $('#row-data-type').val();
            const invFilter = $('#inv-filter').val();
            const nrReqFilter = $('#nr-req-filter').val();
            const linkFilter = $('#link-filter').val();
            const listedFilter = $('#listed-filter').val();

            ebay2ListingTable.setFilter(function (data) {
                if (dataType === 'parent' && !data.is_parent) return false;
                if (dataType === 'sku' && data.is_parent) return false;

                if (!data.is_parent && !invFilterPass(data, invFilter)) return false;

                if (nrReqFilter !== 'all' && data.nr_req !== nrReqFilter) return false;

                const hasItemLink = !!String(data.eBay_item_id || '').trim();
                if (linkFilter === 'with-link' && !hasItemLink) return false;
                if (linkFilter === 'without-link' && hasItemLink) return false;

                if (listedFilter === 'Pending') {
                    if (data.is_parent || isParentSku(data.sku) || !invFilterPass(data, invFilter)) return false;
                    if (data.nr_req === 'NR' || data.listed === 'Created' || data.listed === 'Incomplete' || data.page_created) return false;
                    if (data.listed && data.listed !== 'Pending') return false;
                } else if (listedFilter !== 'all' && data.listed !== listedFilter) return false;

                return true;
            });

            calculateTotals();
        }

        function formatNrReq(cell) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';

            const value = data.nr_req || 'REQ';
            if (value === 'NR') {
                return `<span class="listing-auto-badge listing-auto-badge--nrl" title="From ebay2 NRL (EbayTwoDataView)">NRL</span>`;
            }
            return `<span class="listing-auto-badge listing-auto-badge--req" title="From ebay2 NRL (EbayTwoDataView)">REQ</span>`;
        }

        function showBsModal(id) {
            const el = document.getElementById(id);
            if (!el) return;
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).show();
            } else {
                $(el).modal('show');
            }
        }

        function hideBsModal(id) {
            const el = document.getElementById(id);
            if (!el) return;
            if (window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(el).hide();
            } else {
                $(el).modal('hide');
            }
        }

        function formatEbayItemLink(cell, type) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';

            const itemId = String(data.eBay_item_id || '').trim();
            if (!itemId) {
                return `<span class="text-muted" title="No ebay item id">—</span>`;
            }

            const isBuyer = type === 'buyer';
            const href = isBuyer
                ? ('https://www.ebay.com/itm/' + encodeURIComponent(itemId))
                : ('https://www.ebay.com/sh/lst/active?keyword=' + encodeURIComponent(itemId) + '&source=filterbar&action=search');
            const label = isBuyer ? 'Buyer' : 'Seller';
            const title = isBuyer
                ? ('Buyer link — eBay Item ' + itemId)
                : ('Seller active listings search — eBay Item ' + itemId);

            return `<a href="${escapeHtml(href)}" target="_blank" rel="noopener noreferrer" class="listing-item-link"
                title="${escapeHtml(title)}" onclick="event.stopPropagation();">
                <i class="fas fa-external-link-alt me-1"></i>${label}
            </a>`;
        }

        function formatBuyerLink(cell) {
            return formatEbayItemLink(cell, 'buyer');
        }

        function formatSellerLink(cell) {
            return formatEbayItemLink(cell, 'seller');
        }

        function formatListed(cell) {
            const data = cell.getRow().getData();
            if (data.is_parent) return '';

            // Missing Listing logic (same as /ebay2-tabulator-view): has eBay item id = Listed
            const itemId = String(data.eBay_item_id || '').trim();
            if (itemId) {
                return `<span class="listing-listed-tick" title="Listed (ebay_2_metrics.item_id)" aria-label="Listed">
                    <i class="fas fa-check"></i>
                </span>`;
            }
            return `<span class="listing-auto-badge listing-auto-badge--not-listed" title="Missing L — no ebay item id">Missing L</span>`;
        }

        $(document).ready(function () {
            showLoader();

            ebay2ListingTable = new Tabulator('#eBayTwoListing-table', {
                ajaxURL: '/listing_ebaytwo/view-data',
                ajaxResponse: function (url, params, response) {
                    const rows = Array.isArray(response) ? response : (response.data || []);
                    allListingData = normalizeListingRows(rows);
                    return allListingData;
                },
                height: '650px',
                layout: 'fitColumns',
                placeholder: 'No matching records found',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [25, 50, 100, 250, 500],
                paginationCounter: 'rows',
                paginationButtonCount: 10,
                selectableRows: true,
                selectableRowsCheck: function (row) {
                    return !row.getData().is_parent;
                },
                rowFormatter: function (row) {
                    const el = row.getElement();
                    if (row.getData().is_parent) {
                        el.classList.add('parent-row');
                    } else {
                        el.classList.remove('parent-row');
                    }
                },
                columns: [
                    {
                        formatter: 'rowSelection',
                        titleFormatter: 'rowSelection',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 44,
                        minWidth: 44,
                        resizable: false,
                        frozen: true,
                        cellClick: function (e, cell) {
                            e.stopPropagation();
                            const data = cell.getRow().getData();
                            if (data.is_parent) return;
                            cell.getRow().toggleSelect();
                        }
                    },
                    {
                        title: 'Parent',
                        field: 'parent',
                        hozAlign: 'left',
                        headerHozAlign: 'center',
                        minWidth: 140,
                        widthGrow: 1
                    },
                    {
                        title: 'Sku',
                        field: 'sku',
                        hozAlign: 'left',
                        headerHozAlign: 'center',
                        minWidth: 160,
                        widthGrow: 1.2
                    },
                    {
                        title: 'INV',
                        field: 'INV',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        sorter: 'number',
                        width: 90,
                        formatter: function (cell) {
                            const v = parseFloat(cell.getValue()) || 0;
                            return v.toLocaleString();
                        }
                    },

                    {

                        title: 'Std Prc',

                        field: 'std_price',

                        hozAlign: 'center',

                        headerHozAlign: 'center',

                        sorter: 'number',

                        width: 100,

                        headerTooltip: 'Std Prc from LMP Overall. Same STANDARD_PRICE, including linked SKUs.',

                        formatter: function (cell) {

                            const v = parseFloat(cell.getValue());

                            if (!isFinite(v) || v <= 0) return '\u2014';

                            return '<span style="color:#198754;font-weight:600;">$' + v.toFixed(2) + '</span>';

                        }

                    },
                    ...EbayAccountListing.salesColumns(),
                    {
                        title: 'NRL/REQ',
                        field: 'nr_req',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 110,
                        headerTooltip: 'Automatic from EbayTwoDataView NRL (same source as /ebay2-tabulator-view NRL column)',
                        formatter: formatNrReq
                    },
                    {
                        title: 'Buyer Link',
                        field: 'eBay_item_id',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        minWidth: 100,
                        widthGrow: 1,
                        headerTooltip: 'Dynamic buyer link: https://www.ebay.com/itm/{item_id}',
                        formatter: formatBuyerLink
                    },
                    {
                        title: 'Seller Link',
                        field: 'seller_item_link',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        minWidth: 100,
                        widthGrow: 1,
                        headerTooltip: 'Dynamic seller link: https://www.ebay.com/sh/lst/active?keyword={item_id}&source=filterbar&action=search',
                        formatter: formatSellerLink
                    },
                    {
                        title: 'Missing L',
                        field: 'listed',
                        hozAlign: 'center',
                        headerHozAlign: 'center',
                        headerSort: false,
                        width: 130,
                        headerTooltip: 'Automatic from ebay_2_metrics.item_id (same Missing Listing logic as /ebay2-tabulator-view)',
                        formatter: formatListed
                    },
                    EbayAccountListing.actionsColumn()
                ]
            });

            // eBay L30 / L90 / All sales show-hide button, Relist and Delete listing.
            EbayAccountListing.init({
                table: function () { return ebay2ListingTable; },
                rows: function () { return allListingData; },
                base: '/listing_ebaytwo'
            });

            ebay2ListingTable.on('dataProcessed', function () {
                hideLoader();
                // /listing-ebaytwo?missing=1 (link from the Missing L counts) opens on the Missing L list.
                // ?missing=inv opens the Missing L list without the 0-inventory SKUs.
                const missingParam = new URLSearchParams(window.location.search).get('missing');
                if ((missingParam === '1' || missingParam === 'inv') && !window.__ebayMissingApplied) {
                    window.__ebayMissingApplied = true;
                    missingLFilterActive = missingParam === 'inv' ? 'inv' : 'all';
                    $('#row-data-type').val('sku');
                    $('#nr-req-filter').val('REQ');
                    $('#link-filter').val('all');
                    $('#listed-filter').val('Pending');
                    $('#inv-filter').val(missingLFilterActive === 'inv' ? 'inv-only' : 'all');
                    $(missingLFilterActive === 'inv' ? '#missing-l-inv-badge' : '#missing-l-badge').addClass('is-active');
                }
                applyListingFilters();
            });
            ebay2ListingTable.on('dataFiltered', function () {
                calculateTotals();
            });
            ebay2ListingTable.on('dataLoadError', function () {
                hideLoader();
                showNotification('danger', 'Failed to load data. Please try again.');
            });

            $('#row-data-type, #inv-filter, #nr-req-filter, #link-filter, #listed-filter').on('change', applyListingFilters);

            // Missing L badges → filter table to unlisted REQ SKUs (toggle).
            //   'all' = Missing L = 0 (every missing SKU), 'inv' = Missing L > 0 (INV above 0 only).
            let missingLFilterActive = '';
            function applyMissingLBadgeFilter(mode) {
                missingLFilterActive = missingLFilterActive === mode ? '' : mode;
                $('#missing-l-badge, #missing-l-inv-badge').removeClass('is-active');
                if (missingLFilterActive) {
                    $('#row-data-type').val('sku');
                    $('#nr-req-filter').val('REQ');
                    $('#link-filter').val('all');
                    $('#listed-filter').val('Pending');
                    $('#inv-filter').val(missingLFilterActive === 'inv' ? 'inv-only' : 'all');
                    $(missingLFilterActive === 'inv' ? '#missing-l-inv-badge' : '#missing-l-badge').addClass('is-active');
                } else {
                    $('#listed-filter').val('all');
                    $('#nr-req-filter').val('all');
                    $('#inv-filter').val('all');
                }
                applyListingFilters();
            }
            [['#missing-l-badge', 'all'], ['#missing-l-inv-badge', 'inv']].forEach(function (pair) {
                $(document).on('click', pair[0], function () {
                    applyMissingLBadgeFilter(pair[1]);
                });
                $(document).on('keydown', pair[0], function (e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        applyMissingLBadgeFilter(pair[1]);
                    }
                });
            });
            $('#listed-filter, #nr-req-filter, #inv-filter, #row-data-type').on('change.missingLBadge', function () {
                if (!missingLFilterActive) return;
                const stillMissing =
                    $('#listed-filter').val() === 'Pending' &&
                    $('#nr-req-filter').val() === 'REQ' &&
                    $('#row-data-type').val() === 'sku' &&
                    $('#inv-filter').val() !== 'inv-zero' &&
                    ($('#inv-filter').val() === 'inv-only') === (missingLFilterActive === 'inv');
                if (!stillMissing) {
                    missingLFilterActive = '';
                    $('#missing-l-badge, #missing-l-inv-badge').removeClass('is-active');
                }
            });

            $('#import-btn').on('click', function () {
                showBsModal('importModal');
            });

            $(document).on('click', '#confirmImportBtn', function () {
                const file = $('#importFile')[0].files[0];
                if (!file) {
                    alert('Please select a file to import.');
                    return;
                }

                const formData = new FormData();
                formData.append('file', file);

                showLoader();
                $.ajax({
                    url: "{{ route('listing_ebaytwo.import') }}",
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    success: function (response) {
                        hideBsModal('importModal');
                        $('#importFile').val('');
                        let message = 'File imported successfully!';
                        if (response.success) {
                            message = response.success;
                            if (response.processed !== undefined) {
                                message += ` (Processed: ${response.processed}`;
                                if (response.skipped !== undefined) message += `, Skipped: ${response.skipped}`;
                                if (response.errors !== undefined && response.errors > 0) message += `, Errors: ${response.errors}`;
                                message += ')';
                            }
                        }
                        showNotification('success', message);
                        ebay2ListingTable.setData('/listing_ebaytwo/view-data');
                    },
                    error: function (xhr) {
                        hideLoader();
                        let errorMessage = 'Import failed';
                        if (xhr.responseJSON && xhr.responseJSON.error) {
                            errorMessage = xhr.responseJSON.error;
                        }
                        showNotification('danger', errorMessage);
                    }
                });
            });

        });
    </script>

    <script>
        window.listingPageConfig = {
            // Export: the filtered rows, and only the columns that are showing.
            exportVisibleColumns: true,
            exportSkipFields: EbayAccountListing.exportSkipFields,
            exportValue: EbayAccountListing.exportValue,
            wrap: '#ebay2-listing-wrap',
            tableId: 'eBayTwoListing-table',
            exportName: 'ebay2_listing',
            channel: 'ebaytwo',
            channelLabel: "eBay 2",
            previewUrl: '/listing_ebaytwo/save-status',
            publishUrl: '/listing_ebaytwo/save-status'
        };
    </script>
    <script src="{{ asset('js/listing-page-tools.js') }}?v={{ @filemtime(public_path('js/listing-page-tools.js')) }}"></script>
@include('partials.listing-sku-search')
@endsection
