@extends('layouts.vertical', ['title' => 'Promotions', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .promo-channel-logo {
            width: 36px;
            height: 36px;
            object-fit: contain;
            border-radius: 6px;
            background: #fff;
            border: 1px solid #e9ecef;
            padding: 2px;
            display: inline-block;
            vertical-align: middle;
        }
        .promo-channel-logo-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 6px;
            background: #f8f9fa;
            border: 1px dashed #ced4da;
            color: #adb5bd;
            font-size: 14px;
            vertical-align: middle;
        }
        .promo-channel-logo-link {
            display: inline-flex;
            line-height: 1;
        }
        .promo-channel-name {
            font-weight: 600;
            color: #1e293b;
        }
        .promo-status-chip {
            display: inline-block;
            padding: 3px 12px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 12px;
            background: #dcfce7;
            color: #15803d;
        }
        #promo-filter-bar {
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 6px 8px;
        }
        .promo-sbadge { font-weight: 700; font-size: 0.74rem; padding: 0.3rem 0.55rem; }
        #promo-filter-bar .form-control-sm { height: 28px; min-height: 28px; font-size: 0.78rem; }
        #promo-filter-bar .btn-sm { padding-top: 0.15rem; padding-bottom: 0.15rem; font-size: 0.78rem; white-space: nowrap; }
        #promo-filter-bar .ace-btn { padding: 3px 12px; font-size: 0.74rem; }
        #promo-filter-bar .promo-filter-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 4px;
        }
        #promotions-table .tabulator-row .tabulator-cell {
            vertical-align: middle;
        }
        .promo-dyn-text {
            display: block;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #334155;
        }
        .promo-notes-text {
            display: block;
            white-space: normal;
            line-height: 1.3;
            color: #334155;
        }
        .promo-empty {
            color: #cbd5e1;
        }
        .promo-tick, .promo-cross {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            font-size: 14px;
        }
        .promo-tick {
            background: #dcfce7;
            color: #16a34a;
        }
        .promo-cross {
            background: #fee2e2;
            color: #dc2626;
        }
        .promo-rule-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 8px;
            background: #5bbcc4;
            color: #fff;
            font-size: 15px;
            cursor: pointer;
            line-height: 1;
        }
        .promo-rule-btn:hover:not(.is-disabled) {
            background: #3da5ae;
        }
        .promo-rule-btn.is-disabled {
            background: #f1f5f9;
            color: #cbd5e1;
            cursor: not-allowed;
        }
        .promo-edit-btn {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0d6efd;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            cursor: pointer;
            line-height: 1;
        }
        .promo-edit-btn:hover {
            background: #0d6efd;
            color: #fff;
            border-color: #0d6efd;
        }

        /* ---- Compact layout: everything fits on one screen ---- */
        #promotions-table .tabulator-header .tabulator-col {
            font-size: 12px;
        }
        #promotions-table .tabulator-header .tabulator-col .tabulator-col-content {
            padding: 4px 6px;
        }
        #promotions-table .tabulator-row .tabulator-cell {
            padding: 2px 6px;
            font-size: 12px;
        }
        #promotions-table .promo-channel-logo,
        #promotions-table .promo-channel-logo-placeholder {
            width: 24px;
            height: 24px;
            padding: 1px;
            font-size: 11px;
        }
        #promotions-table .promo-status-chip {
            padding: 1px 8px;
            font-size: 11px;
        }
        #promotions-table .promo-tick,
        #promotions-table .promo-cross {
            width: 20px;
            height: 20px;
            font-size: 11px;
        }
        #promotions-table .promo-rule-btn,
        #promotions-table .promo-edit-btn {
            width: 24px;
            height: 24px;
            font-size: 12px;
            border-radius: 6px;
        }
        #promotions-table .promo-notes-text {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
        }
        /* Frozen Img + Channels columns: keep them opaque with a divider */
        #promotions-table .tabulator-frozen {
            background: #fff;
            z-index: 3;
        }
        #promotions-table .tabulator-header .tabulator-frozen {
            background: #f8f9fa;
        }
        #promotions-table .tabulator-row.tabulator-row-even .tabulator-frozen {
            background: #fafafa;
        }
        #promotions-table .tabulator-frozen.tabulator-frozen-right,
        #promotions-table .promo-frozen-last {
            border-right: 2px solid #cbd5e1 !important;
        }

        /* Prmt% column — same green button + applied/total badge as /ebay-tabulator-view */
        
        .promo-prmt-btn {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 1px 8px;
            border: 1px solid #198754;
            border-radius: 6px;
            background: #198754;
            color: #fff;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.5;
            cursor: pointer;
            white-space: nowrap;
        }
        .promo-prmt-btn:hover {
            background: #157347;
            border-color: #146c43;
        }
        .promo-prmt-btn .badge {
            font-size: 10px;
            font-weight: 600;
        }
        .promo-prmt-btn.is-disabled {
            background: #f1f5f9;
            border-color: #e2e8f0;
            color: #cbd5e1;
            cursor: not-allowed;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Promotions',
        'sub_title'  => 'Active Channels',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body py-2">
                    <div id="promo-filter-bar" class="mb-2">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-primary promo-sbadge" title="Channels in current filter">
                                CHANNELS: <span id="promo-channel-count">0</span>
                            </span>
                            <input type="text" id="promo-search" class="form-control form-control-sm" style="min-width:160px; width:auto; flex:1 1 160px;" placeholder="Search by Channel..." title="Search">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="promo-filter-clear">Clear</button>
                            <button type="button" class="btn btn-sm btn-success" id="promo-add-column-btn">
                                <i class="fas fa-plus me-1"></i> Add Column
                            </button>
                            @include('partials.ace-buttons', ['acePage' => 'active_channels'])
                        </div>
                    </div>
                    <div id="promotions-table" style="height: calc(100vh - 235px);"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- EL30 Dil % Coupons modals (same as the eBay pages). The buttons stay hidden;
         the Rule column's coupon icon triggers them. --}}
    <div class="d-none">
        @foreach (['ebay1', 'ebay2', 'ebay3'] as $promoEbayKey)
            @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'button', 'ebayZeroSoldChannel' => $promoEbayKey])
        @endforeach
        @include('partials.amazon-dil-price-coupon', ['amazonCouponPart' => 'button'])
    </div>
    @foreach (['ebay1', 'ebay2', 'ebay3'] as $promoEbayKey)
        @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'modal', 'ebayZeroSoldChannel' => $promoEbayKey, 'ebayZeroSoldSnapshot' => true])
    @endforeach
    {{-- Amazon: Dil % x Price coupon rule (reuses the .el30cpn-* styles from the eBay modals above) --}}
    @include('partials.amazon-dil-price-coupon', ['amazonCouponPart' => 'modal'])

    {{-- Prmt% modal: each channel has its own Dil vs PRMT slabs (own store per channel; same endpoints as the Prmt% button on the eBay pages) --}}
    @include('partials.dil-prmt-modal-style')
    <div class="modal fade dpm" id="promo-prmt-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6">
                        <i class="fas fa-sliders-h me-1"></i> Dil vs PRMT
                        <span class="badge bg-light text-dark ms-1" id="promo-prmt-modal-channel"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2">
                        Dil vs PRMT slabs of <strong>this channel only</strong> (every channel keeps its own):
                        <strong>0–3%</strong> … <strong>21–24%</strong>, then <strong>24–25%</strong>.
                        Changing the first row sets the following slabs to &minus;1 each (minimum 0).
                        <strong>Save</strong> stores the slabs for this channel only.
                        <strong>Save &amp; Apply</strong> also applies PRMT% to every SKU of this channel
                        (eBay: pushes the changed % as markdown sales; Amazon: updates S PRC and pushes the changed prices to Amazon immediately;
                        Temu: saves PRMT% only; Doba: per SPU, creates a 30-day Doba sale for SPUs without one (cannot be changed once started); Shopify B2B, Shopify B2C, SHEIN, Best Buy and Macy's: saves PRMT% <strong>and changes the live price</strong>; TikTok 1 / TikTok 2: saves PRMT% <strong>and puts the SKUs in a 30-day "Slab promo" TikTok discount</strong>
                        with the percentage-off promotion for that slab, and puts the original price back when the slab becomes 0%)
                        If <strong>INV = 0</strong>, PRMT% is <strong>0</strong>.
                    </p>
                    <div class="alert alert-warning small py-2 d-none" id="promo-prmt-newegg-warning" role="alert">
                        <strong><i class="fas fa-exclamation-triangle me-1"></i>Newegg promotions are not supported through Newegg's documented API.</strong>
                        The promotion feed (ITEM_PROMOTION_DATA) only submits a <em>deal request</em> to Newegg's promotion team; it does not create a
                        Product Discount, returns no approval status, and an accepted feed does not mean a promotion is live.
                        <strong>Save &amp; Apply only saves PRMT% per SKU. Nothing is sent to Newegg.</strong>
                        Feed status and real promotion approval are shown separately in the Progress column.
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="promo-prmt-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:52%;">Dil%</th>
                                    <th style="width:18%;" class="text-center" title="SKUs currently getting this row's PRMT %">Count</th>
                                    <th style="width:30%;" class="text-end">PRMT %</th>
                                </tr>
                            </thead>
                            <tbody id="promo-prmt-tbody"></tbody>
                        </table>
                    </div>
                    <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-success" id="promo-prmt-add-row">
                            <i class="fas fa-plus me-1"></i>Add more row
                        </button>
                        <span class="badge bg-secondary" id="promo-prmt-row-count">0 rows</span>
                        <span class="small text-muted" id="promo-prmt-count-total"></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="promo-prmt-restore" title="Bring back deleted rows">
                            <i class="fas fa-undo me-1"></i>Restore <span id="promo-prmt-deleted-count">0</span> deleted
                        </button>
                    </div>
                    <div class="small text-muted mt-2" id="promo-prmt-status"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm" id="promo-prmt-save"
                        title="Store the Dil vs PRMT slabs for this channel only. SKUs are not changed until you Apply (or the 10-minute auto job runs). Temu: Save also starts Lightning Deal enrollment of the eligible SKUs automatically.">
                        <i class="fas fa-save me-1"></i>Save
                    </button>
                    <button type="button" class="btn btn-sm btn-success d-none" id="promo-prmt-temu-sheet"
                        title="Download the Excel sheet (Goods ID, SKU, Discount %) for this Temu store from the saved slabs. Upload it to Temu.">
                        <i class="fas fa-file-excel me-1"></i>Download Excel
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" id="promo-prmt-save-apply"
                        title="Save the slabs, then apply PRMT% to every SKU of this channel. eBay: listing Dil → slab, changed % pushed as markdown sales. Amazon: SKU Dil → slab → S PRC (changed prices pushed to Amazon immediately). Temu: SKU Dil → slab → saved PRMT% and Lightning Deal enrollment of the eligible SKUs (also started by Save). TikTok 1 / 2: SKU Dil → slab → TikTok discount activity. Shopify B2B / B2C / SHEIN: SKU Dil → slab → % off promotion on the live channel.">
                        <i class="fas fa-bolt me-1"></i>Save &amp; Apply
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Shopify B2C (main store): real Shopify automatic discount --}}
    <div class="modal fade" id="promo-b2c-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6"><i class="fab fa-shopify me-1"></i> Shopify percentage-off discount
                        <span class="badge bg-light text-dark ms-1">5-core.myshopify.com</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2 p-2 rounded" style="background:#e8f7f0;border:1px solid #b7e4d0;">
                        <div class="small"><strong>Slab-wise:</strong> let each SKU's Dil% decide the % (same Dil vs PRMT slabs as Amazon / eBay). The typed % below is for a manual, one-off promotion.</div>
                        <button type="button" class="btn btn-sm btn-success promo-open-slab" data-slab-channel="shopify_b2c" data-slab-label="Shopify"><i class="fas fa-sliders-h me-1"></i>Slab-wise (Dil% &rarr; PRMT%)</button>
                    </div>
                    <p class="small text-muted mb-2">
                        <strong>Show on product page</strong> (default): lowers the Shopify price and puts the old price in &ldquo;compare at&rdquo;, so customers see
                        the new price with the old one crossed out. It starts immediately; the SKU is held as a hand-set price so the auto-push does not undo it.
                        <strong>Cart discount only</strong>: a Shopify automatic discount that takes the % off in the cart / checkout; the product price is not changed.
                        SKUs that are out of stock, have no LP, or would sell below cost (LP + ship) are skipped unless you tick &ldquo;allow below cost&rdquo;.
                    </p>
                    <p class="small mb-2">
                        <span class="badge bg-secondary">Price Reduction</span> and <span class="badge bg-secondary">Cart discount</span> above are <strong>not coupons</strong> (no code).
                        For a real discount <strong>code</strong> the customer types at checkout (B2C, PLS, B5C), use
                        <a href="{{ route('shopify.coupons') }}"><span class="badge bg-success">Real Shopify Coupon</span> &rarr; Shopify Coupons</a>.
                    </p>
                    <div class="row g-2 mb-2">
                        <div class="col-md-5">
                            <label class="form-label small mb-0" for="promo-b2c-skus">SKUs (one per line)</label>
                            <textarea id="promo-b2c-skus" class="form-control form-control-sm" rows="5" placeholder="e.g.&#10;CONGO 2 GRN"></textarea>
                        </div>
                        <div class="col-md-7">
                            <div class="row g-2">
                                <div class="col-4">
                                    <label class="form-label small mb-0" for="promo-b2c-pct">Discount %</label>
                                    <input type="number" id="promo-b2c-pct" class="form-control form-control-sm" min="1" max="90" step="0.5" value="10">
                                </div>
                                <div class="col-8">
                                    <label class="form-label small mb-0" for="promo-b2c-title">Name (optional)</label>
                                    <input type="text" id="promo-b2c-title" class="form-control form-control-sm" maxlength="100" placeholder="auto: 5C Promo 10% 1128-0930">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0" for="promo-b2c-begin">Start (your local time)</label>
                                    <input type="datetime-local" id="promo-b2c-begin" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0" for="promo-b2c-end">End (optional)</label>
                                    <input type="datetime-local" id="promo-b2c-end" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="promo-b2c-mode" id="promo-b2c-mode-price" value="price" checked>
                                        <label class="form-check-label small" for="promo-b2c-mode-price">Show on product page (crossed-out old price)</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="promo-b2c-mode" id="promo-b2c-mode-discount" value="discount">
                                        <label class="form-check-label small" for="promo-b2c-mode-discount">Cart discount only</label>
                                    </div>
                                </div>
                                <div class="col-12 form-check ms-2">
                                    <input class="form-check-input" type="checkbox" id="promo-b2c-below">
                                    <label class="form-check-label small" for="promo-b2c-below">Allow below cost</label>
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-primary" id="promo-b2c-preview"><i class="fas fa-search me-1"></i>Preview</button>
                                    <button type="button" class="btn btn-sm btn-success" id="promo-b2c-apply" disabled><i class="fas fa-check me-1"></i>Apply to Shopify</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted mb-1" id="promo-b2c-summary"></div>
                    <div class="table-responsive mb-2" style="max-height:24vh;">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>SKU</th><th class="text-end">Price</th><th class="text-end">After discount</th><th class="text-end">Cost (LP+ship)</th>
                                    <th class="text-end">Margin $</th><th class="text-end">INV</th><th>Status</th></tr>
                            </thead>
                            <tbody id="promo-b2c-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small mb-2" id="promo-b2c-status"></div>
                    <div class="border rounded p-2 bg-light mb-2">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <strong class="small me-auto">Product-page promotions running now</strong>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="promo-b2c-edit" disabled title="Copy selected SKUs into the form to change their %">Edit % of selected</button>
                            <button type="button" class="btn btn-sm btn-danger" id="promo-b2c-remove" disabled>Remove selected (restore price)</button>
                        </div>
                        <div class="table-responsive" style="max-height:20vh;">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr><th style="width:34px;"><input type="checkbox" id="promo-b2c-all"></th><th>SKU</th><th class="text-end">%</th>
                                        <th class="text-end">Original</th><th class="text-end">Promo price</th><th class="text-end">Live now</th><th>Ends</th></tr>
                                </thead>
                                <tbody id="promo-b2c-active"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="border rounded p-2 bg-light">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-7">
                                <label class="form-label small mb-0" for="promo-b2c-discount">Existing cart discount</label>
                                <select id="promo-b2c-discount" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-md-5 d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="promo-b2c-reload" title="Reload"><i class="fas fa-sync-alt"></i></button>
                                <button type="button" class="btn btn-sm btn-warning" id="promo-b2c-update" disabled title="Set the % above on the selected discount (all its SKUs)">Update %</button>
                                <button type="button" class="btn btn-sm btn-danger" id="promo-b2c-deactivate" disabled>Deactivate</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Shopify B2B (business5core.com): % off as a lower special price --}}
    <div class="modal fade" id="promo-b2b-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6"><i class="fas fa-tag me-1"></i> Shopify B2B percentage-off
                        <span class="badge bg-light text-dark ms-1">business5core.com</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2 p-2 rounded" style="background:#e8f7f0;border:1px solid #b7e4d0;">
                        <div class="small"><strong>Slab-wise:</strong> let each SKU's Dil% decide the % (same Dil vs PRMT slabs as Amazon / eBay). The typed % below is for a manual, one-off promotion.</div>
                        <button type="button" class="btn btn-sm btn-success promo-open-slab" data-slab-channel="shopify_b2b" data-slab-label="Shopify B2B"><i class="fas fa-sliders-h me-1"></i>Slab-wise (Dil% &rarr; PRMT%)</button>
                    </div>
                    <p class="small text-muted mb-2">
                        This promo lowers the B2B special price. Website coupon codes are managed on <a href="{{ route('business5core.coupons') }}">Business 5 Core Coupons</a>. The discount here is a <strong>lower special price</strong>: customers see the new price in red
                        with the old price crossed out (no &ldquo;% off&rdquo; label). The % is taken from the price before the promo, so you can change
                        it any time. Promo SKUs are held as hand-set S PRC, so the Sprc Dil auto-push does not overwrite them.
                        SKUs that are out of stock, have no LP, or would sell below cost are skipped. Max 30 SKUs per click.
                    </p>
                    <div class="row g-2 mb-2">
                        <div class="col-md-5">
                            <label class="form-label small mb-0" for="promo-b2b-skus">SKUs (one per line)</label>
                            <textarea id="promo-b2b-skus" class="form-control form-control-sm" rows="5" placeholder="e.g.&#10;NW 05 2PCS"></textarea>
                        </div>
                        <div class="col-md-7">
                            <div class="row g-2">
                                <div class="col-4">
                                    <label class="form-label small mb-0" for="promo-b2b-pct">Discount %</label>
                                    <input type="number" id="promo-b2b-pct" class="form-control form-control-sm" min="1" max="90" step="0.5" value="10">
                                </div>
                                <div class="col-8">
                                    <label class="form-label small mb-0" for="promo-b2b-end">End (optional, your local time)</label>
                                    <input type="datetime-local" id="promo-b2b-end" class="form-control form-control-sm">
                                </div>
                                <div class="col-12 form-check ms-2">
                                    <input class="form-check-input" type="checkbox" id="promo-b2b-below">
                                    <label class="form-check-label small" for="promo-b2b-below">Allow below cost</label>
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-primary" id="promo-b2b-preview"><i class="fas fa-search me-1"></i>Preview</button>
                                    <button type="button" class="btn btn-sm btn-success" id="promo-b2b-apply" disabled><i class="fas fa-check me-1"></i>Apply to store</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted mb-1" id="promo-b2b-summary"></div>
                    <div class="table-responsive mb-2" style="max-height:26vh;">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>SKU</th>
                                    <th class="text-end">Live price</th>
                                    <th class="text-end">Original</th>
                                    <th class="text-end">New price</th>
                                    <th class="text-end">Cost (LP)</th>
                                    <th class="text-end">Margin $</th>
                                    <th class="text-end">INV</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="promo-b2b-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small mb-2" id="promo-b2b-status"></div>
                    <div class="border rounded p-2 bg-light">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <strong class="small me-auto">Promotions running now</strong>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="promo-b2b-reload" title="Reload"><i class="fas fa-sync-alt"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="promo-b2b-edit" disabled title="Copy selected SKUs into the form to change their %">Edit % of selected</button>
                            <button type="button" class="btn btn-sm btn-danger" id="promo-b2b-remove" disabled>Remove selected (restore price)</button>
                        </div>
                        <div class="table-responsive" style="max-height:24vh;">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:34px;"><input type="checkbox" id="promo-b2b-all"></th>
                                        <th>SKU</th>
                                        <th class="text-end">%</th>
                                        <th class="text-end">Original</th>
                                        <th class="text-end">Promo price</th>
                                        <th class="text-end">Live now</th>
                                        <th>Ends</th>
                                    </tr>
                                </thead>
                                <tbody id="promo-b2b-active"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- SHEIN: % off as a lower sale price (no seller coupon API) --}}
    <div class="modal fade" id="promo-shein-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6"><i class="fas fa-tag me-1"></i> SHEIN percentage-off
                        <span class="badge bg-light text-dark ms-1">product/price/save</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2 p-2 rounded" style="background:#e8f7f0;border:1px solid #b7e4d0;">
                        <div class="small"><strong>Slab-wise:</strong> let each SKU's Dil% decide the % (same Dil vs PRMT slabs as Amazon / eBay). The typed % below is for a manual, one-off promotion.</div>
                        <button type="button" class="btn btn-sm btn-success promo-open-slab" data-slab-channel="shein" data-slab-label="SHEIN"><i class="fas fa-sliders-h me-1"></i>Slab-wise (Dil% &rarr; PRMT%)</button>
                    </div>
                    <p class="small text-muted mb-2">
                        SHEIN has no seller coupon API (the Seller Center &ldquo;Percent Off Coupon&rdquo; is manual only), so the discount is a
                        <strong>lower sale price</strong> sent with <code>product/price/save</code>: the list price stays crossed out and the sale price is
                        lowered by the %. The % is taken from the sale price before the promo, so you can change it any time. SHEIN may review the price
                        change before it shows, so &ldquo;Live now&rdquo; can lag. Promo SKUs are held as hand-set S PRC, so the Sprc Dil auto-push does not
                        overwrite them. SKUs that are out of stock, have no LP, or would sell below cost are skipped. Max 30 SKUs per click.
                    </p>
                    <div class="row g-2 mb-2">
                        <div class="col-md-5">
                            <label class="form-label small mb-0" for="promo-shein-skus">SKUs (one per line)</label>
                            <textarea id="promo-shein-skus" class="form-control form-control-sm" rows="5" placeholder="e.g.&#10;CONGO 2 GRN"></textarea>
                        </div>
                        <div class="col-md-7">
                            <div class="row g-2">
                                <div class="col-4">
                                    <label class="form-label small mb-0" for="promo-shein-pct">Discount %</label>
                                    <input type="number" id="promo-shein-pct" class="form-control form-control-sm" min="1" max="90" step="0.5" value="10">
                                </div>
                                <div class="col-8">
                                    <label class="form-label small mb-0" for="promo-shein-end">End (optional, your local time)</label>
                                    <input type="datetime-local" id="promo-shein-end" class="form-control form-control-sm">
                                </div>
                                <div class="col-12 form-check ms-2">
                                    <input class="form-check-input" type="checkbox" id="promo-shein-below">
                                    <label class="form-check-label small" for="promo-shein-below">Allow below cost</label>
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-primary" id="promo-shein-preview"><i class="fas fa-search me-1"></i>Preview</button>
                                    <button type="button" class="btn btn-sm btn-success" id="promo-shein-apply" disabled><i class="fas fa-check me-1"></i>Apply to SHEIN</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted mb-1" id="promo-shein-summary"></div>
                    <div class="table-responsive mb-2" style="max-height:26vh;">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>SKU</th>
                                    <th class="text-end">Live price</th>
                                    <th class="text-end">Sale before</th>
                                    <th class="text-end">New sale price</th>
                                    <th class="text-end">Cost (LP+ship)</th>
                                    <th class="text-end">Margin $</th>
                                    <th class="text-end">INV</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="promo-shein-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small mb-2" id="promo-shein-status"></div>
                    <div class="border rounded p-2 bg-light">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <strong class="small me-auto">Promotions running now</strong>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="promo-shein-reload" title="Reload"><i class="fas fa-sync-alt"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="promo-shein-edit" disabled title="Copy selected SKUs into the form to change their %">Edit % of selected</button>
                            <button type="button" class="btn btn-sm btn-danger" id="promo-shein-remove" disabled>Remove selected (restore price)</button>
                        </div>
                        <div class="table-responsive" style="max-height:24vh;">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:34px;"><input type="checkbox" id="promo-shein-all"></th>
                                        <th>SKU</th>
                                        <th class="text-end">%</th>
                                        <th class="text-end">Sale before</th>
                                        <th class="text-end">Promo price</th>
                                        <th class="text-end">Live now</th>
                                        <th>Ends</th>
                                    </tr>
                                </thead>
                                <tbody id="promo-shein-active"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- TikTok 1/2: percentage-off (DIRECT_DISCOUNT) activities, editable % --}}
    <div class="modal fade" id="promo-tt-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6">
                        <i class="fas fa-percent me-1"></i> TikTok percentage-off promotion
                        <span class="badge bg-light text-dark ms-1" id="promo-tt-channel"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2">
                        Creates a TikTok <strong>Product Discount</strong> (DIRECT_DISCOUNT, SKU level) with a % you choose, and you can change the % later
                        with <strong>Update %</strong>. Coupons cannot be created through TikTok&rsquo;s API. SKUs that are out of stock, unlisted or
                        priced below cost (LP + ship, fees not included) are skipped unless you tick &ldquo;allow below cost&rdquo;.
                        Nothing is sent until you press a red/green action button and confirm.
                    </p>
                    <div class="row g-2 mb-2">
                        <div class="col-md-5">
                            <label class="form-label small mb-0" for="promo-tt-skus">SKUs (one per line)</label>
                            <textarea id="promo-tt-skus" class="form-control form-control-sm" rows="6" placeholder="e.g.&#10;LS 120 CRANK&#10;CONGO 2 GRN"></textarea>
                        </div>
                        <div class="col-md-7">
                            <div class="row g-2">
                                <div class="col-4">
                                    <label class="form-label small mb-0" for="promo-tt-pct">Discount %</label>
                                    <input type="number" id="promo-tt-pct" class="form-control form-control-sm" min="1" max="90" step="0.5" value="10">
                                </div>
                                <div class="col-8">
                                    <label class="form-label small mb-0" for="promo-tt-title">Activity name (optional)</label>
                                    <input type="text" id="promo-tt-title" class="form-control form-control-sm" maxlength="100" placeholder="auto: Disc 10% 1128-0930">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0" for="promo-tt-begin">Start (your local time)</label>
                                    <input type="datetime-local" id="promo-tt-begin" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0" for="promo-tt-end">End (your local time)</label>
                                    <input type="datetime-local" id="promo-tt-end" class="form-control form-control-sm">
                                </div>
                                <div class="col-12 form-check ms-2">
                                    <input class="form-check-input" type="checkbox" id="promo-tt-below">
                                    <label class="form-check-label small" for="promo-tt-below">Allow below cost</label>
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-primary" id="promo-tt-preview"><i class="fas fa-search me-1"></i>Preview</button>
                                    <button type="button" class="btn btn-sm btn-success" id="promo-tt-apply" disabled><i class="fas fa-check me-1"></i>Create activity &amp; apply</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="border rounded p-2 mb-2 bg-light">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-7">
                                <label class="form-label small mb-0" for="promo-tt-activity">Existing percentage-off activity</label>
                                <select id="promo-tt-activity" class="form-select form-select-sm"></select>
                            </div>
                            <div class="col-md-5 d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="promo-tt-reload" title="Reload activities"><i class="fas fa-sync-alt"></i></button>
                                <button type="button" class="btn btn-sm btn-warning" id="promo-tt-update" disabled title="Set the % above for the SKUs above in the selected activity">Update % / add SKUs</button>
                                <button type="button" class="btn btn-sm btn-danger" id="promo-tt-deactivate" disabled>Deactivate</button>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted mb-1" id="promo-tt-summary"></div>
                    <div class="table-responsive" style="max-height:34vh;">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>SKU</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end">New price</th>
                                    <th class="text-end">Cost</th>
                                    <th class="text-end">Margin $</th>
                                    <th class="text-end">Stock</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="promo-tt-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small mt-2" id="promo-tt-status"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Temu 1/2/3: join Temu promotion activities (bg.promotion.activity.*) --}}
    <div class="modal fade" id="promo-temu-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6">
                        <i class="fas fa-bolt me-1"></i> Temu promotion
                        <span class="badge bg-light text-dark ms-1" id="promo-temu-channel"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2">
                        Temu has no &ldquo;create promotion&rdquo; API. You join an activity Temu already runs.
                        Price and quantity are <strong>Temu&rsquo;s recommended activity price/quantity</strong> for each eligible SKU
                        (quantity capped to our INV). Nothing is sent until you press <strong>Enroll selected</strong> and confirm.
                    </p>
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-md-3">
                            <label class="form-label small mb-0" for="promo-temu-type">Activity type</label>
                            <select id="promo-temu-type" class="form-select form-select-sm">
                                <option value="2">Lightning deals</option>
                                <option value="27">Clearance deals</option>
                                <option value="100">Official big sale</option>
                                <option value="13">Advanced big sale</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small mb-0" for="promo-temu-activity">Open activity</label>
                            <select id="promo-temu-activity" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="promo-temu-reload" title="Reload open activities">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-primary" id="promo-temu-load">
                                <i class="fas fa-search me-1"></i>Show eligible goods
                            </button>
                        </div>
                    </div>
                    <div class="small text-muted mb-1" id="promo-temu-summary"></div>
                    <div class="table-responsive" style="max-height:48vh;">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:34px;"><input type="checkbox" id="promo-temu-all" title="Select all ready"></th>
                                    <th>SKU</th>
                                    <th>Goods ID</th>
                                    <th class="text-center">SKUs</th>
                                    <th class="text-end">INV</th>
                                    <th class="text-end">Temu qty</th>
                                    <th class="text-end">Enroll qty</th>
                                    <th class="text-end">Activity price</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="promo-temu-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small mt-2" id="promo-temu-status"></div>
                </div>
                <div class="modal-footer py-2">
                    <span class="small text-muted me-auto" id="promo-temu-picked">0 selected</span>
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-success" id="promo-temu-enroll" disabled>
                        <i class="fas fa-bolt me-1"></i>Enroll selected
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Add Column modal --}}
    <div class="modal fade" id="promo-add-column-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Column</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold" for="promo-new-column-name">Column header name</label>
                    <input type="text" id="promo-new-column-name" class="form-control" maxlength="120" placeholder="e.g. Coupon, Discount %, Deal Type">
                    <div class="text-danger small mt-2 d-none" id="promo-add-column-error"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="promo-add-column-save">Add Column</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit row modal (pen button): edits every created column + Notes and Remarks --}}
    <div class="modal fade" id="promo-edit-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit — <span id="promo-edit-channel"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="promo-edit-fields"></div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold" for="promo-edit-notes">Notes and Remarks</label>
                        <textarea id="promo-edit-notes" class="form-control" rows="4" maxlength="5000"></textarea>
                    </div>
                    <div class="text-danger small mt-2 d-none" id="promo-edit-error"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="promo-edit-save">Save</button>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    let table = null;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function updateBadges() {
        const visible = table ? table.getData('active') : [];
        $('#promo-channel-count').text(visible.length.toLocaleString());
    }

    function applyFilters() {
        if (!table) return;
        const q = ($('#promo-search').val() || '').trim().toLowerCase();

        if (!q) {
            table.clearFilter();
        } else {
            table.setFilter(function (data) {
                return String(data.channel || '').toLowerCase().includes(q)
                    || String(data.alias || '').toLowerCase().includes(q);
            });
        }
        updateBadges();
    }

    let dynamicColumns = [];
    // Prmt% badge counts per channel key: { ebay1: {applied, total}, ... }
    let prmtSummary = {};
    // Shared Dil vs PRMT rules (same list the eBay pages edit) + modal state
    let prmtRules = [];
    let prmtModal = null;
    // Dil of every SKU with INV > 0 for the channel in the modal, cached per channel key
    const prmtDilCache = {};
    let prmtDilChannel = null;
    const csrf = $('meta[name="csrf-token"]').attr('content');

    // First three columns: active channels (Img | Channels | Status)
    const startColumns = [
            {
                title: 'Img',
                field: 'image',
                width: 56,
                frozen: true,
                hozAlign: 'center',
                headerHozAlign: 'center',
                headerSort: false,
                formatter: function (cell) {
                    const row = cell.getRow().getData();
                    const logo = cell.getValue();
                    const channel = escapeHtml(row.channel || '');
                    const sellerLink = (row.seller_link || '').trim();

                    const imgHtml = logo
                        ? `<img src="/storage/${escapeHtml(logo)}" alt="${channel}" class="promo-channel-logo" onerror="this.style.display='none'"/>`
                        : `<span class="promo-channel-logo-placeholder" title="No logo"><i class="fas fa-image"></i></span>`;

                    if (sellerLink) {
                        return `<a href="${escapeHtml(sellerLink)}" target="_blank" rel="noopener noreferrer" class="promo-channel-logo-link" title="Open seller page">${imgHtml}</a>`;
                    }
                    return imgHtml;
                },
            },
            {
                title: 'Channels',
                field: 'channel',
                width: 190,
                frozen: true,
                cssClass: 'promo-frozen-last',
                formatter: function (cell) {
                    return `<span class="promo-channel-name">${escapeHtml(cell.getValue() || '')}</span>`;
                },
            },
            {
                title: 'Status',
                field: 'status',
                width: 90,
                hozAlign: 'center',
                headerHozAlign: 'center',
                formatter: function (cell) {
                    return `<span class="promo-status-chip">${escapeHtml(cell.getValue() || 'Active')}</span>`;
                },
            },
    ];

    function textCell(value, cls) {
        const v = String(value ?? '').trim();
        if (!v) return '<span class="promo-empty">—</span>';
        return `<span class="${cls}" title="${escapeHtml(v)}">${escapeHtml(v)}</span>`;
    }

    // A column whose header contains "coupon" is auto-filled with ✔ / ✖ per marketplace.
    function isCouponColumn(col) {
        return /coupon/i.test(String(col && col.name || ''));
    }

    // Manual override ('yes'/'no') wins; otherwise the server's per-channel default.
    // Returns true / false / null (unknown).
    function effectiveCoupon(rowData, col) {
        const manual = String(rowData['dyn_' + col.id] || '').trim().toLowerCase();
        if (manual === 'yes') return true;
        if (manual === 'no') return false;
        return rowData.coupon_allowed === true ? true : (rowData.coupon_allowed === false ? false : null);
    }

    function couponCell(state) {
        if (state === true) {
            return '<span class="promo-tick" title="Coupons can be given"><i class="fas fa-check"></i></span>';
        }
        if (state === false) {
            return '<span class="promo-cross" title="Coupons cannot be given"><i class="fas fa-times"></i></span>';
        }
        return '<span class="promo-empty" title="Unknown">—</span>';
    }

    // Img | Channels | Status | <created columns…> | Notes and Remarks | Edit (pen)
    function buildColumns() {
        const created = dynamicColumns.map(function (col) {
            if (isCouponColumn(col)) {
                return {
                    title: col.name,
                    field: 'dyn_' + col.id,
                    minWidth: 90,
                    hozAlign: 'center',
                    headerHozAlign: 'center',
                    headerSort: true,
                    sorter: function (a, b, aRow, bRow) {
                        const rank = function (s) { return s === true ? 2 : (s === false ? 1 : 0); };
                        return rank(effectiveCoupon(aRow.getData(), col)) - rank(effectiveCoupon(bRow.getData(), col));
                    },
                    formatter: function (cell) {
                        return couponCell(effectiveCoupon(cell.getRow().getData(), col));
                    },
                };
            }
            return {
                title: col.name,
                field: 'dyn_' + col.id,
                minWidth: 100,
                headerSort: true,
                formatter: function (cell) {
                    return textCell(cell.getValue(), 'promo-dyn-text');
                },
            };
        });

        const notes = {
            title: 'Notes and Remarks',
            field: 'notes_remarks',
            minWidth: 160,
            headerSort: false,
            formatter: function (cell) {
                return textCell(cell.getValue(), 'promo-notes-text');
            },
        };

        const edit = {
            title: 'Edit',
            field: '_edit',
            width: 56,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function () {
                return '<button type="button" class="promo-edit-btn" title="Edit"><i class="fas fa-pen"></i></button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                openEditModal(cell.getRow().getData());
            },
        };

        // "Rule": coupon icon that opens the eBay "EL30 Dil % Coupons" modal.
        const rule = {
            title: 'Rule',
            field: 'coupon_rule',
            width: 60,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                const key = cell.getValue();
                if (!key) {
                    return '<span class="promo-rule-btn is-disabled" title="No coupon rule for this channel"><i class="fas fa-ticket-alt"></i></span>';
                }
                const tip = key === 'amazon' ? 'Amazon Dil % × Price coupon rule' : 'EL30 Dil % Coupons rule';
                return '<button type="button" class="promo-rule-btn" title="' + tip + '"><i class="fas fa-ticket-alt"></i></button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                const key = cell.getValue();
                if (key) {
                    // eBay 1/2/3 → EL30 Dil % modal; Amazon → Dil % × Price modal.
                    const btnId = key === 'amazon' ? 'amazon-dil-price-coupon-btn' : key + '-zero-sold-coupon-btn';
                    $('#' + btnId).trigger('click');
                }
            },
        };

        // "Prmt%": same green button + applied/total badge as /ebay-tabulator-view; opens Dil vs PRMT.
        const prmt = {
            title: 'Prmt%',
            field: 'prmt_rule',
            width: 110,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: true,
            sorter: function (a, b, aRow, bRow) {
                const rank = function (row) {
                    const s = prmtSummary[row.getData().prmt_rule];
                    return s ? s.applied : -1;
                };
                return rank(aRow) - rank(bRow);
            },
            formatter: function (cell) {
                const key = cell.getValue();
                if (!key) {
                    return '<span class="promo-prmt-btn is-disabled" title="No Prmt% rule for this channel"><i class="fas fa-sliders-h"></i> Prmt%</span>';
                }
                const s = prmtSummary[key];
                const badge = s ? (s.applied + '/' + s.total) : '…';
                const tip = s
                    ? (s.applied + ' of ' + s.total + ' SKUs have PRMT% applied')
                    : 'SKUs with PRMT% applied / total SKUs';
                return '<button type="button" class="promo-prmt-btn" title="Dil vs PRMT slabs of this channel">'
                    + '<i class="fas fa-sliders-h"></i> Prmt% '
                    + '<span class="badge bg-light text-dark" title="' + escapeHtml(tip) + '">' + badge + '</span></button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                const key = cell.getValue();
                if (key) openPrmtModal(cell.getRow().getData());
            },
        };

        // "Sheet": Temu 1/2/3 only. Downloads the Excel sheet (Goods ID, SKU, Discount %) built from the saved Dil vs PRMT slabs,
        // ready to upload to Temu. Nothing is changed or sent anywhere.
        const sheetCol = {
            title: 'Sheet',
            field: 'prmt_rule',
            width: 100,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                const key = String(cell.getValue() || '');
                if (key.indexOf('temu') !== 0) {
                    return '<span class="promo-prmt-btn is-disabled" title="Excel sheet is for Temu stores only"><i class="fas fa-file-excel"></i> —</span>';
                }
                return '<button type="button" class="promo-prmt-btn" title="Download the Excel sheet (Goods ID, SKU, Discount %) of the Dil-slab discounts for this Temu store"><i class="fas fa-file-excel"></i> Excel</button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                const key = String(cell.getValue() || '');
                if (key.indexOf('temu') !== 0) return;
                window.location.href = '{{ route("promotions.temu.slab.sheet") }}?channel=' + encodeURIComponent(key);
            },
        };

        // "Progress": how many SKUs are pushed to the channel out of the SKUs whose slab has a discount.
        // Filled by the Save & Apply / Lightning jobs (and by a dry run); live while a job runs.
        const progressCol = {
            title: 'Progress',
            field: 'prmt_rule',
            width: 150,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                const key = String(cell.getValue() || '');
                const s = prmtSummary[key];
                const p = s && s.progress;
                if (!key || !p) {
                    return '<span class="text-muted" title="Appears after Save &amp; Apply has run for this channel">—</span>';
                }
                // Newegg: promotions are unsupported through the documented API. Feed status is shown, never "pushed / applied".
                if (p.unsupported) {
                    const st = Array.isArray(p.statuses) ? p.statuses : [];
                    const lines = st.length
                        ? st.map(function (s) { return escapeHtml(s.label) + ': ' + s.count; })
                        : ['Not Submitted'];
                    const tipNe = (p.note || '') + ' Feed submission status is not the same as promotion approval.'
                        + (st.length ? ' Records: ' + st.map(function (s) { return s.label + ' = ' + s.count; }).join('; ') + '.' : '');
                    return '<div title="' + escapeHtml(tipNe) + '" style="line-height:1.15">'
                        + '<div class="small fw-semibold text-danger"><i class="fas fa-ban me-1"></i>Unsupported (API)</div>'
                        + '<div class="small text-muted">' + lines.slice(0, 2).join('<br>') + '</div></div>';
                }
                // The slabs were edited after the last run (or it never ran): the old pushed numbers no longer apply.
                if (p.stale) {
                    const total = (p.total === null || p.total === undefined) ? '?' : p.total;
                    const tipStale = (p.note || 'Not applied yet') + ' — the slabs now give ' + total
                        + ' SKUs a discount, none of them confirmed pushed. Click Save & Apply to push.'
                        + (p.updated_at ? ' Last run: ' + new Date(p.updated_at).toLocaleString() : '');
                    return '<div title="' + escapeHtml(tipStale) + '" style="line-height:1.15">'
                        + '<div class="fw-semibold small"><span class="text-warning"><i class="fas fa-exclamation-triangle me-1"></i></span>— / ' + total + '</div>'
                        + '<div class="small text-warning">Apply needed</div></div>';
                }
                if (!p.total) {
                    return '<span class="text-muted" title="No SKU has a slab discount above 0% on this channel">0 / 0</span>';
                }
                const pct = Math.max(0, Math.min(100, Math.round((p.pushed / p.total) * 100)));
                const running = p.state === 'running';
                const tip = p.pushed + ' of ' + p.total + ' SKUs with a slab discount are pushed'
                    + (p.skipped ? ' · ' + p.skipped + ' skipped (no LP, below cost, not listed…)' : '')
                    + (p.failed ? ' · ' + p.failed + ' failed' : '')
                    + (p.note ? ' · ' + p.note : '')
                    + (running ? ' · running…' : '')
                    + (p.updated_at ? ' · ' + new Date(p.updated_at).toLocaleString() : '');
                return '<div title="' + escapeHtml(tip) + '" style="line-height:1.15">'
                    + '<div class="fw-semibold small">' + (running ? '<i class="fas fa-spinner fa-spin me-1"></i>' : '') + p.pushed + ' / ' + p.total + '</div>'
                    + '<div class="progress" style="height:5px"><div class="progress-bar ' + (pct >= 100 ? 'bg-success' : 'bg-primary') + '" style="width:' + pct + '%"></div></div>'
                    + '</div>';
            },
        };

        // "Temu Promo": join Temu's own promotion activities (Lightning Deal, ...) for Temu 1/2/3.
        const temuPromo = {
            title: 'Temu Promo',
            field: 'temu_promo',
            width: 120,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                if (!cell.getValue()) {
                    return '<span class="promo-prmt-btn is-disabled" title="No promotion API for this channel"><i class="fas fa-bolt"></i> Promo</span>';
                }
                return '<button type="button" class="promo-prmt-btn" title="Join Temu promotion activities (Lightning Deal, Clearance, ...)"><i class="fas fa-bolt"></i> Promo</button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                if (cell.getValue()) openTemuPromoModal(cell.getRow().getData());
            },
        };

        // "TikTok Promo": percentage-off (DIRECT_DISCOUNT) activities for TikTok 1/2, % editable later.
        const tiktokPromo = {
            title: 'TikTok Promo',
            field: 'tiktok_promo',
            width: 130,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                if (!cell.getValue()) {
                    return '<span class="promo-prmt-btn is-disabled" title="No promotion API for this channel"><i class="fas fa-percent"></i> Promo</span>';
                }
                return '<button type="button" class="promo-prmt-btn" title="Percentage-off promotion (editable %)"><i class="fas fa-percent"></i> Promo</button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                if (cell.getValue()) openTikTokPromoModal(cell.getRow().getData());
            },
        };

        // "Shopify Promo": real Shopify automatic discount (% editable, start/end) for the main Shopify (B2C) store.
        const b2cPromo = {
            title: 'Shopify Promo',
            field: 'b2c_promo',
            width: 130,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                if (!cell.getValue()) {
                    return '<span class="promo-prmt-btn is-disabled" title="Only for Shopify (B2C)"><i class="fab fa-shopify"></i> Promo</span>';
                }
                return '<button type="button" class="promo-prmt-btn" title="Shopify automatic discount (editable %)"><i class="fab fa-shopify"></i> Promo</button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                if (cell.getValue()) openB2cPromoModal();
            },
        };

        // "B2B Promo": % off as a lower special price on business5core.com (Shopify B2B), editable, optional end.
        const b2bPromo = {
            title: 'B2B Promo',
            field: 'b2b_promo',
            width: 120,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                if (!cell.getValue()) {
                    return '<span class="promo-prmt-btn is-disabled" title="Only for Shopify B2B"><i class="fas fa-tag"></i> Promo</span>';
                }
                return '<button type="button" class="promo-prmt-btn" title="Percentage-off special price on business5core.com"><i class="fas fa-tag"></i> Promo</button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                if (cell.getValue()) openB2bPromoModal(cell.getRow().getData());
            },
        };

        // "SHEIN Promo": % off as a lower sale price via product/price/save, editable, optional end.
        const sheinPromo = {
            title: 'SHEIN Promo',
            field: 'shein_promo',
            width: 120,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                if (!cell.getValue()) {
                    return '<span class="promo-prmt-btn is-disabled" title="Only for SHEIN"><i class="fas fa-tag"></i> Promo</span>';
                }
                return '<button type="button" class="promo-prmt-btn" title="Percentage-off sale price on SHEIN"><i class="fas fa-tag"></i> Promo</button>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                if (cell.getValue()) openSheinPromoModal(cell.getRow().getData());
            },
        };

        // "Promo": ON/OFF switch per channel. OFF = Save & Apply and the slab promo job skip this channel.
        // Nothing already live is changed. Best Buy: same switch as /bestbuy-pricing.
        const promoSwitchCol = {
            title: 'Promo',
            field: 'promo_enabled',
            width: 90,
            hozAlign: 'center',
            headerHozAlign: 'center',
            headerSort: false,
            formatter: function (cell) {
                const d = cell.getRow().getData();
                if (!d.prmt_rule) {
                    return '<span class="text-muted" title="No promotion rule for this channel">—</span>';
                }
                const on = cell.getValue() !== false;
                return '<div class="form-check form-switch d-inline-block m-0" title="Promotion ' + (on ? 'ON' : 'OFF') + ' — click to switch">'
                    + '<input class="form-check-input promo-switch-input" type="checkbox" role="switch"' + (on ? ' checked' : '') + '>'
                    + '<span class="small ms-1 fw-semibold ' + (on ? 'text-success' : 'text-danger') + '">' + (on ? 'On' : 'Off') + '</span></div>';
            },
            cellClick: function (e, cell) {
                e.stopPropagation();
                const input = e.target.closest('.promo-switch-input');
                if (!input) return;
                const row = cell.getRow();
                const d = row.getData();
                if (!d.prmt_rule) return;
                const enabled = input.checked;
                // OFF also ends the live promotions this job created on the channel (hand-made ones stay).
                const endsLive = ['bestbuy', 'macys', 'shopify_b2b', 'shopify_b2c', 'shein', 'newegg', 'tiktok', 'tiktok2'].indexOf(d.prmt_rule) !== -1;
                if (!enabled && endsLive && !confirm('Switch Promo OFF for ' + d.prmt_rule + '?\n\nThis also ENDS the live promotions Prmt% created on the channel (regular prices come back). Promotions made by hand are not touched.')) {
                    input.checked = true;
                    return;
                }
                input.disabled = true;
                $.ajax({
                    url: '{{ route("promotions.promo.switch") }}',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
                    data: { channel: d.prmt_rule, enabled: enabled ? 1 : 0 },
                }).done(function (res) {
                    row.update({ promo_enabled: !!(res && res.enabled) });
                    if (res && res.ending_live) {
                        alert('Promo is OFF. Ending the live promotions on ' + d.prmt_rule + ' in the background — the regular prices come back in a few minutes.');
                    }
                }).fail(function () {
                    alert('Could not save the Promo switch. Please try again.');
                    row.update({ promo_enabled: !enabled });
                });
            },
        };

        // Prmt% sits right after Status; Rule sits right after the Coupons column (or after Prmt% if none yet).
        const couponIdx = dynamicColumns.findIndex(isCouponColumn);
        const cols = startColumns.slice();
        // Only the slab column (Prmt%) is shown. The per-channel manual Promo columns (temuPromo, tiktokPromo, b2bPromo,
        // b2cPromo, sheinPromo) are defined above but not added; push them here to bring them back.
        cols.push(prmt, sheetCol, progressCol, promoSwitchCol);
        if (couponIdx === -1) {
            cols.push(rule);
        }
        created.forEach(function (c, i) {
            cols.push(c);
            if (i === couponIdx) {
                cols.push(rule);
            }
        });
        cols.push(notes, edit);
        return cols;
    }

    // Flatten server row: values{colId:value} → dyn_<colId> fields
    function flattenRow(row) {
        const out = Object.assign({}, row);
        const values = row.values || {};
        dynamicColumns.forEach(function (col) {
            out['dyn_' + col.id] = values[col.id] != null ? values[col.id] : '';
        });
        return out;
    }

    table = new Tabulator('#promotions-table', {
        layout: 'fitColumns',
        placeholder: 'Loading channels…',
        height: '100%',
        rowHeight: 32,
        pagination: false,
        movableColumns: false,
        data: [],
        columns: buildColumns(),
    });

    function loadData() {
        $.ajax({
            url: '{{ route("promotions.data") }}',
            type: 'GET',
            success: function (response) {
                const ok = response && response.success;
                dynamicColumns = ok && Array.isArray(response.columns) ? response.columns : [];
                const rows = ok && Array.isArray(response.data) ? response.data : [];
                table.setColumns(buildColumns());
                table.setData(rows.map(flattenRow)).then(applyFilters);
                if (rows.some(function (r) { return r.prmt_rule; })) loadPrmtSummary();
            },
            error: function () {
                table.setData([]);
                alert('Failed to load promotions.');
            },
        });
    }
    table.on('tableBuilt', loadData);

    // Size the grid to exactly fill the rest of the viewport so all rows fit on one screen.
    function fitTableHeight() {
        const el = document.getElementById('promotions-table');
        if (!el) return;
        const top = el.getBoundingClientRect().top + window.scrollY;
        const h = Math.max(240, window.innerHeight - top - 24);
        el.style.height = h + 'px';
        if (table && table.redraw) table.redraw(true);
    }
    window.addEventListener('resize', fitTableHeight);
    setTimeout(fitTableHeight, 0);

    // ---------- Add Column ----------
    let addColumnModal = null;
    function getAddColumnModal() {
        if (!addColumnModal) addColumnModal = new bootstrap.Modal(document.getElementById('promo-add-column-modal'));
        return addColumnModal;
    }

    $('#promo-add-column-btn').on('click', function () {
        $('#promo-new-column-name').val('');
        $('#promo-add-column-error').addClass('d-none').text('');
        getAddColumnModal().show();
        setTimeout(function () { $('#promo-new-column-name').trigger('focus'); }, 300);
    });

    function saveNewColumn() {
        const name = ($('#promo-new-column-name').val() || '').trim();
        const $err = $('#promo-add-column-error');
        if (!name) {
            $err.removeClass('d-none').text('Please enter a column name.');
            return;
        }
        const $btn = $('#promo-add-column-save').prop('disabled', true);
        $.ajax({
            url: '{{ route("promotions.columns.store") }}',
            method: 'POST',
            data: { name: name, _token: csrf },
            success: function (res) {
                if (!res || !res.success) {
                    $err.removeClass('d-none').text((res && res.message) || 'Failed to add column.');
                    return;
                }
                getAddColumnModal().hide();
                loadData();
            },
            error: function (xhr) {
                const msg = (xhr.responseJSON && (xhr.responseJSON.message
                    || (xhr.responseJSON.errors && Object.values(xhr.responseJSON.errors)[0][0])))
                    || 'Failed to add column.';
                $err.removeClass('d-none').text(msg);
            },
            complete: function () { $btn.prop('disabled', false); },
        });
    }
    $('#promo-add-column-save').on('click', saveNewColumn);
    $('#promo-new-column-name').on('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); saveNewColumn(); }
    });

    // ---------- Edit (pen) ----------
    let editModal = null;
    let editingId = null;
    function getEditModal() {
        if (!editModal) editModal = new bootstrap.Modal(document.getElementById('promo-edit-modal'));
        return editModal;
    }

    function openEditModal(row) {
        editingId = row.id;
        $('#promo-edit-channel').text(row.channel || '');
        $('#promo-edit-error').addClass('d-none').text('');

        const $fields = $('#promo-edit-fields').empty();
        dynamicColumns.forEach(function (col) {
            const val = row['dyn_' + col.id] != null ? row['dyn_' + col.id] : '';
            const $group = $('<div class="mb-3"></div>');
            $group.append($('<label class="form-label fw-semibold"></label>').text(col.name));
            if (isCouponColumn(col)) {
                const auto = row.coupon_allowed === true ? 'Yes' : (row.coupon_allowed === false ? 'No' : 'Unknown');
                const $sel = $('<select class="form-select promo-edit-input"></select>')
                    .attr('data-col-id', col.id)
                    .append($('<option value=""></option>').text('Auto (' + auto + ')'))
                    .append('<option value="yes">Yes ✔</option>')
                    .append('<option value="no">No ✖</option>');
                const cur = String(val).trim().toLowerCase();
                $sel.val(cur === 'yes' || cur === 'no' ? cur : '');
                $group.append($sel);
            } else {
                $group.append($('<input type="text" class="form-control promo-edit-input" maxlength="2000">')
                    .attr('data-col-id', col.id)
                    .val(val));
            }
            $fields.append($group);
        });

        $('#promo-edit-notes').val(row.notes_remarks || '');
        getEditModal().show();
    }

    $('#promo-edit-save').on('click', function () {
        if (!editingId) return;
        const values = {};
        $('#promo-edit-fields .promo-edit-input').each(function () {
            values[$(this).attr('data-col-id')] = $(this).val();
        });
        const notes = $('#promo-edit-notes').val() || '';
        const $btn = $(this).prop('disabled', true);
        const $err = $('#promo-edit-error');

        $.ajax({
            url: '{{ route("promotions.save.row") }}',
            method: 'POST',
            data: { id: editingId, notes_remarks: notes, values: values, _token: csrf },
            success: function (res) {
                if (!res || !res.success) {
                    $err.removeClass('d-none').text((res && res.message) || 'Failed to save.');
                    return;
                }
                const update = { notes_remarks: notes };
                dynamicColumns.forEach(function (col) {
                    update['dyn_' + col.id] = values[col.id] != null ? values[col.id] : '';
                });
                const target = table.getRows().find(function (r) {
                    return Number(r.getData().id) === Number(editingId);
                });
                if (target) target.update(update);
                getEditModal().hide();
            },
            error: function (xhr) {
                $err.removeClass('d-none').text((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save.');
            },
            complete: function () { $btn.prop('disabled', false); },
        });
    });

    // ---------- Prmt% (per-channel Dil vs PRMT slabs) ----------
    function loadPrmtSummary() {
        $.ajax({
            url: '{{ route("promotions.prmt.summary") }}',
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (!res || !res.success) return;
                prmtSummary = res.data || {};
                if (table) {
                    table.getRows().forEach(function (r) {
                        if (r.getData().prmt_rule) r.reformat();
                    });
                }
                // Progress column: keep refreshing while a push job is still running.
                const anyRunning = Object.keys(prmtSummary).some(function (k) {
                    return prmtSummary[k] && prmtSummary[k].progress && prmtSummary[k].progress.state === 'running';
                });
                clearTimeout(window.__promoProgressTimer);
                if (anyRunning) window.__promoProgressTimer = setTimeout(loadPrmtSummary, 15000);
            },
        });
    }

    // Every channel has its own Dil vs PRMT slabs (until a channel saves, it starts from the old shared values).
    function prmtRulesUrl(key) {
        return '/channel-promo-pricing/' + encodeURIComponent(key) + '/dil-prmt';
    }

    function getPrmtModal() {
        if (!prmtModal) prmtModal = new bootstrap.Modal(document.getElementById('promo-prmt-modal'));
        return prmtModal;
    }

    function prmtIsZeroSoldKey(key) {
        return String(key || '').indexOf('0-sold-') === 0;
    }

    function prmtFmt(n) {
        return String(Math.round(Number(n) * 100) / 100);
    }

    // Built-in slab range comes from the saved min/max, else from its key ("3-6" → 3…6).
    function prmtBuiltinRange(r) {
        const key = String(r.key || '');
        if (key.indexOf('custom-') === 0 || r.deleted) return null;
        const m = /^(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$/.exec(key);
        if (!m || prmtIsZeroSoldKey(key)) return null;
        let lo = parseFloat(m[1]);
        let hi = parseFloat(m[2]);
        if (r.min != null && r.min !== '' && isFinite(Number(r.min))) lo = Number(r.min);
        if (key === '0-3' && Math.abs(lo - 0.01) < 0.0001) lo = 0;
        if (r.max != null && r.max !== '' && isFinite(Number(r.max))) hi = Number(r.max);
        if (!(hi >= lo)) return null;
        return { min: lo, max: hi };
    }

    function prmtDefaultRules() {
        const rules = [];
        let prmt = 12;
        for (let min = 0; min < 24; min += 3) {
            rules.push({ key: min + '-' + (min + 3), label: min + '–' + (min + 3) + '%', prmt: prmt });
            prmt -= 1;
        }
        rules.push({ key: '24-25', label: '24–25%', prmt: 1 });
        return rules;
    }

    function renderPrmtTable() {
        const $tb = $('#promo-prmt-tbody').empty();
        let rowNo = 0;
        let deleted = 0;
        let firstShown = true;
        prmtRules.forEach(function (r, idx) {
            if (prmtIsZeroSoldKey(r.key) || r.key === 'eq-0') return;
            if (r.deleted) { deleted++; return; }
            rowNo++;
            const prmt = isFinite(Number(r.prmt)) ? Number(r.prmt) : 0;
            const isCustom = String(r.key).indexOf('custom-') === 0;
            const range = isCustom ? { min: r.min, max: r.max } : (prmtBuiltinRange(r) || { min: '', max: '' });
            const lo = (range.min != null && range.min !== '' && isFinite(Number(range.min))) ? Number(range.min) : '';
            const hi = (range.max != null && range.max !== '' && isFinite(Number(range.max))) ? Number(range.max) : '';
            const rangeCell = '<td><div class="d-flex align-items-center gap-1">'
                + '<span class="text-muted small" style="min-width:20px;">' + rowNo + '.</span>'
                + '<input type="number" class="form-control form-control-sm promo-prmt-range" data-bound="min" min="0" step="0.1" style="width:78px;" value="' + lo + '" title="Dil% from (inclusive)">'
                + '<span>–</span>'
                + '<input type="number" class="form-control form-control-sm promo-prmt-range" data-bound="max" min="0" step="0.1" style="width:78px;" value="' + hi + '" title="Dil% to (exclusive)">'
                + '<span>%</span>'
                + '<button type="button" class="btn btn-sm btn-outline-danger ms-auto promo-prmt-remove" title="Delete this row"><i class="fas fa-trash"></i></button>'
                + '</div></td>';
            const countCell = '<td class="text-center"><span class="badge ch-promo-dil-prmt-count promo-prmt-count" '
                + 'title="SKUs currently getting this row\'s PRMT %">…</span></td>';
            $tb.append(
                '<tr data-key="' + escapeHtml(r.key) + '"' + (isCustom ? ' class="promo-prmt-custom"' : '') + '>'
                + rangeCell
                + countCell
                + '<td class="text-end"><input type="number" class="form-control form-control-sm promo-prmt-input" min="0" step="0.1" value="' + prmt + '" data-idx="' + idx + '"'
                + ((!isCustom && firstShown) ? ' title="Changing this sets following slabs to −1 each, minimum 0"' : '')
                + '></td></tr>'
            );
            if (!isCustom) firstShown = false;
        });
        $('#promo-prmt-row-count').text(rowNo + (rowNo === 1 ? ' row' : ' rows'));
        $('#promo-prmt-restore').toggleClass('d-none', deleted === 0);
        $('#promo-prmt-deleted-count').text(deleted);
        refreshPrmtCounts();
    }

    // Which slab a Dil falls in — same order as the eBay/Amazon pages: custom rows first, then built-in
    // ranges (min ≤ Dil < max; "24-25" and From = To include max).
    function prmtSlabKey(dil, list) {
        if (!isFinite(dil)) return 'none';
        for (let i = 0; i < list.length; i++) {
            const c = list[i];
            if (String(c.key).indexOf('custom-') !== 0) continue;
            const lo = Number(c.min), hi = Number(c.max);
            if (c.min != null && c.max != null && isFinite(lo) && isFinite(hi) && dil >= lo
                && (hi === lo ? dil <= hi : dil < hi)) return c.key;
        }
        for (let i = 0; i < list.length; i++) {
            const c = list[i];
            if (String(c.key).indexOf('custom-') === 0 || c.deleted || prmtIsZeroSoldKey(c.key)) continue;
            const range = prmtBuiltinRange(c);
            if (!range) continue;
            const inclusiveMax = c.key === '24-25' || range.max === range.min;
            if (dil >= range.min && (dil < range.max || (inclusiveMax && dil <= range.max))) return c.key;
        }
        return 'none';
    }

    // Fill the Count column (and the "Applied SKUs" total) from the cached Dil list and the slabs as currently typed.
    function refreshPrmtCounts() {
        const dils = prmtDilCache[prmtDilChannel];
        const $rows = $('#promo-prmt-tbody tr');
        if (!$rows.length) return;
        if (!Array.isArray(dils)) {
            $rows.find('.promo-prmt-count').text('…');
            $('#promo-prmt-count-total').text('');
            return;
        }
        const list = readPrmtRules();
        const counts = { none: 0 };
        dils.forEach(function (d) {
            const k = prmtSlabKey(Number(d), list);
            counts[k] = (counts[k] || 0) + 1;
        });
        $rows.each(function () {
            $(this).find('.promo-prmt-count').text(counts[String($(this).attr('data-key') || '')] || 0);
        });
        const total = dils.length;
        $('#promo-prmt-count-total').text('Applied SKUs: ' + (total - counts.none) + ' of ' + total
            + (counts.none ? ' (' + counts.none + ' outside all ranges)' : ''));
    }

    function loadPrmtDils(key, force) {
        prmtDilChannel = key;
        if (!force && Array.isArray(prmtDilCache[key])) {
            refreshPrmtCounts();
            return;
        }
        delete prmtDilCache[key];
        refreshPrmtCounts();
        $.ajax({
            url: '{{ route("promotions.prmt.dils") }}',
            type: 'GET',
            dataType: 'json',
            data: { channel: key, refresh: force ? 1 : 0 },
        }).done(function (res) {
            if (res && res.success && Array.isArray(res.dils)) prmtDilCache[key] = res.dils;
        }).fail(function () {
            $('#promo-prmt-count-total').text('Could not load SKU counts.');
        }).always(function () {
            if (prmtDilChannel === key && Array.isArray(prmtDilCache[key])) refreshPrmtCounts();
        });
    }

    // Copy what is typed in the modal back into prmtRules, and return the list to save.
    function readPrmtRules() {
        $('#promo-prmt-tbody tr').each(function () {
            const key = String($(this).attr('data-key') || '');
            const rule = prmtRules.find(function (r) { return r.key === key; });
            if (!rule) return;
            const val = parseFloat($(this).find('.promo-prmt-input').val());
            rule.prmt = (isFinite(val) && val >= 0) ? val : 0;
            const lo = parseFloat($(this).find('.promo-prmt-range[data-bound="min"]').val());
            const hi = parseFloat($(this).find('.promo-prmt-range[data-bound="max"]').val());
            rule.min = isFinite(lo) ? Math.max(0, lo) : null;
            rule.max = isFinite(hi) ? hi : null;
            if (isFinite(rule.min) && isFinite(rule.max) && rule.max >= rule.min) {
                rule.label = prmtFmt(rule.min) + '–' + prmtFmt(rule.max) + '%';
            }
        });
        return prmtRules.map(function (r) {
            const out = { key: r.key, label: r.label, prmt: Number(r.prmt) || 0 };
            if (String(r.key).indexOf('custom-') === 0) {
                out.min = r.min;
                out.max = r.max;
            } else {
                const range = prmtBuiltinRange(r);
                if (range) { out.min = range.min; out.max = range.max; }
                out.deleted = !!r.deleted;
            }
            return out;
        });
    }

    // First row drives the rest: each following built-in slab is 1 lower (min 0).
    function cascadePrmtFromFirst() {
        const $rows = $('#promo-prmt-tbody tr').not('.promo-prmt-custom');
        if (!$rows.length) return;
        const firstVal = parseFloat($rows.eq(0).find('.promo-prmt-input').val());
        if (!isFinite(firstVal)) return;
        $rows.each(function (i) {
            if (i > 0) $(this).find('.promo-prmt-input').val(Math.max(0, firstVal - i));
        });
    }

    function openPrmtModal(row) {
        $('#promo-prmt-modal-channel').text(row.channel || '');
        $('#promo-prmt-status').text('Loading…');
        prmtRules = prmtDefaultRules();
        prmtDilChannel = row.prmt_rule;
        renderPrmtTable();
        getPrmtModal().show();
        loadPrmtDils(row.prmt_rule, false);
        $.ajax({
            url: prmtRulesUrl(row.prmt_rule),
            method: 'GET',
            dataType: 'json',
        }).done(function (res) {
            if (res && Array.isArray(res.rules) && res.rules.length) {
                prmtRules = res.rules.map(function (r) { return Object.assign({}, r); });
            }
            renderPrmtTable();
            $('#promo-prmt-status').text(res && res.is_default
                ? 'Using first-time defaults (0–3 … 21–24, 24–25). Save to store them.'
                : (res && res.own ? 'Loaded the Dil vs PRMT slabs of this channel.' : 'This channel has no slabs of its own yet — showing the old shared values. Save to give it its own.'));
        }).fail(function () {
            $('#promo-prmt-status').text('Could not load saved rules — showing defaults.');
        });
        $('#promo-prmt-save-apply').data('channel', row.prmt_rule);
        $('#promo-prmt-newegg-warning').toggleClass('d-none', row.prmt_rule !== 'newegg');
        $('#promo-prmt-temu-sheet').toggleClass('d-none', String(row.prmt_rule || '').indexOf('temu') !== 0);
    }

    $('#promo-prmt-tbody').on('input change', '.promo-prmt-input', function () {
        if (this === $('#promo-prmt-tbody .promo-prmt-input').get(0)) cascadePrmtFromFirst();
    });
    $('#promo-prmt-tbody').on('change', '.promo-prmt-range', function () {
        refreshPrmtCounts();
    });
    $('#promo-prmt-tbody').on('click', '.promo-prmt-remove', function (e) {
        e.preventDefault();
        readPrmtRules();
        const key = String($(this).closest('tr').attr('data-key') || '');
        const rule = prmtRules.find(function (r) { return r.key === key; });
        if (!rule) return;
        if (!window.confirm('Delete the ' + String(rule.label || rule.key) + ' row?')) return;
        if (key.indexOf('custom-') === 0) {
            prmtRules = prmtRules.filter(function (r) { return r.key !== key; });
        } else {
            rule.deleted = true;
        }
        renderPrmtTable();
        $('#promo-prmt-status').text('Row deleted. Click Save to store.');
    });
    $('#promo-prmt-restore').on('click', function (e) {
        e.preventDefault();
        readPrmtRules();
        prmtRules.forEach(function (r) { if (r.deleted) r.deleted = false; });
        renderPrmtTable();
        $('#promo-prmt-status').text('Deleted rows restored. Click Save to store.');
    });
    $('#promo-prmt-add-row').on('click', function (e) {
        e.preventDefault();
        readPrmtRules();
        let customCount = 0;
        let start = 25;
        prmtRules.forEach(function (r) {
            if (String(r.key).indexOf('custom-') !== 0) return;
            customCount++;
            if (isFinite(Number(r.max))) start = Math.max(start, Number(r.max));
        });
        if (customCount >= 30) {
            $('#promo-prmt-status').text('Maximum 30 extra rows.');
            return;
        }
        prmtRules.push({
            key: 'custom-' + Date.now().toString(36) + Math.floor(Math.random() * 1296).toString(36),
            label: prmtFmt(start) + '–' + prmtFmt(start + 5) + '%',
            min: start,
            max: start + 5,
            prmt: 0,
        });
        renderPrmtTable();
        $('#promo-prmt-tbody tr.promo-prmt-custom').last().find('.promo-prmt-range[data-bound="min"]').trigger('focus').trigger('select');
        $('#promo-prmt-status').text('Row added — set Dil% range and PRMT %, then Save.');
    });
    // Validate the ranges and POST the slabs of this channel. Resolves with the server response, rejects when invalid / failed.
    function savePrmtRules(channel) {
        const dfd = $.Deferred();
        const rules = readPrmtRules();
        let bad = false;
        $('#promo-prmt-tbody tr').each(function () {
            const lo = parseFloat($(this).find('.promo-prmt-range[data-bound="min"]').val());
            const hi = parseFloat($(this).find('.promo-prmt-range[data-bound="max"]').val());
            if (!isFinite(lo) || !isFinite(hi) || lo < 0 || hi < lo) bad = true;
        });
        if (bad) {
            $('#promo-prmt-status').text('Each row needs a valid Dil% range (From ≥ 0 and To ≥ From).');
            return dfd.reject().promise();
        }
        $.ajax({
            url: prmtRulesUrl(channel),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            contentType: 'application/json',
            data: JSON.stringify({ rules: rules, _token: csrf }),
        }).done(function (res) {
            if (res && Array.isArray(res.rules)) {
                prmtRules = res.rules.map(function (r) { return Object.assign({}, r); });
                renderPrmtTable();
            }
            dfd.resolve(res);
        }).fail(function (xhr) {
            $('#promo-prmt-status').text((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save.');
            dfd.reject();
        });
        return dfd.promise();
    }

    // After Apply the job runs in the background: refresh the badge a few times while it works.
    function pollPrmtSummaryAfterApply() {
        [8000, 25000, 60000, 120000].forEach(function (ms) { setTimeout(loadPrmtSummary, ms); });
    }

    function setPrmtBusy(busy) {
        $('#promo-prmt-save, #promo-prmt-save-apply').prop('disabled', busy);
    }

    // Temu: the slab result goes to Temu as an Excel sheet (SKU, Discount %) that you upload there.
    function downloadTemuSheet(channel) {
        if (String(channel || '').indexOf('temu') !== 0) return;
        $('#promo-prmt-status').text('Building the Temu Excel sheet…');
        window.location.href = '{{ route("promotions.temu.slab.sheet") }}?channel=' + encodeURIComponent(channel);
        setTimeout(function () {
            $('#promo-prmt-status').text('Excel sheet (Goods ID, SKU, Discount %) downloaded — upload it to Temu.');
        }, 2500);
    }
    $('#promo-prmt-temu-sheet').on('click', function () {
        const channel = $('#promo-prmt-save-apply').data('channel') || 'temu';
        setPrmtBusy(true);
        savePrmtRules(channel).done(function () { downloadTemuSheet(channel); }).always(function () { setPrmtBusy(false); });
    });

    // Save: store the slabs only.
    $('#promo-prmt-save').on('click', function () {
        const channel = $('#promo-prmt-save-apply').data('channel') || 'ebay1';
        setPrmtBusy(true);
        savePrmtRules(channel).done(function (res) {
            $('#promo-prmt-status').text(res && res.lightning
                ? 'Saved for this channel. ' + res.lightning + ' Eligible = in stock, slab above 0%, deal price not below cost; SKUs that lose eligibility are re-checked on every run.'
                : (res && res.lightning_error ? res.lightning_error
                    : 'Saved for this channel. Click Save & Apply to update the SKUs now.'));
            downloadTemuSheet(channel);
            loadPrmtSummary();      // Progress turns to "Apply needed" for the new slabs right away
            if (res && res.lightning) pollPrmtSummaryAfterApply();
        }).always(function () { setPrmtBusy(false); });
    });

    // Save & Apply: store the slabs, then apply PRMT% to every SKU of this channel (server job).
    // Slab-wise button inside the Shopify B2B / B2C / SHEIN promo popups -> the shared Dil vs PRMT table for that channel.
    $(document).on('click', '.promo-open-slab', function () {
        const ch = String($(this).data('slab-channel'));
        const label = String($(this).data('slab-label'));
        const modalEl = $(this).closest('.modal')[0];
        const bs = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
        const open = function () { openPrmtModal({ channel: label, prmt_rule: ch }); };
        if (bs && modalEl.classList.contains('show')) {
            modalEl.addEventListener('hidden.bs.modal', open, { once: true });
            bs.hide();
        } else {
            open();
        }
    });

    const PRMT_LIVE_PROMO_CHANNELS = ['shopify_b2b', 'shopify_b2c', 'shein', 'bestbuy', 'macys', 'newegg', 'tiktok', 'tiktok2'];
    $('#promo-prmt-save-apply').on('click', function () {
        const channel = $(this).data('channel') || 'ebay1';
        if (channel === 'doba' && !window.confirm(
            'Save & Apply on DOBA creates real Doba SALES.\n\n'
            + '• Works per SPU: the SPU\'s Dil picks the slab %, every item of the SPU gets that % off.\n'
            + '• Each sale runs 30 days (Doba minimum) and Doba does NOT allow changing or closing it once it has started (first 5 days).\n'
            + '• SPUs that already have a Doba sale are skipped. Items that would sell below cost are left out.\n\nContinue?')) {
            return;
        }
        if (channel === 'newegg' && !window.confirm(
            'WARNING: Newegg promotions are NOT supported through Newegg\'s documented API.\n\n'
            + 'Save & Apply will only save PRMT% on every Newegg SKU. NO promotion is submitted to Newegg and no price or deal is changed.\n'
            + 'Earlier Newegg feeds were only deal requests; their real status is unknown until verified in Seller Portal.\n\nContinue?')) {
            return;
        }
        if (channel !== 'newegg' && PRMT_LIVE_PROMO_CHANNELS.indexOf(channel) !== -1 && !window.confirm(
            'Save & Apply will CHANGE LIVE PRICES on ' + channel + ' for every SKU whose Dil slab has a PRMT% above 0.\n\n'
            + 'The % comes from the slab; the original price is put back when a SKU drops to 0%. '
            + 'SKUs that are out of stock, have no LP or would sell below cost are skipped. Promotions you made by hand are not touched.'
            + (channel === 'newegg' ? '\n\nNEWEGG: each SKU gets a 14-day promo price (the regular price is not changed). Newegg has no cancel call: when a SKU drops to 0% the promotion is only shortened to end today when Newegg allows it, otherwise it runs to its end date.' : '')
            + '\n\nContinue?')) {
            return;
        }
        setPrmtBusy(true);
        savePrmtRules(channel).done(function () {
            $('#promo-prmt-status').text('Saved. Starting apply…');
            downloadTemuSheet(channel);
            $.ajax({
                url: '{{ route("promotions.prmt.apply") }}',
                method: 'POST',
                dataType: 'json',
                data: { channel: channel, _token: csrf },
            }).done(function (res) {
                $('#promo-prmt-status').text(
                    (res && res.message) || 'Applying in the background.'
                );
                pollPrmtSummaryAfterApply();
                loadPrmtDils(channel, true);
            }).fail(function (xhr) {
                $('#promo-prmt-status').text('Saved, but apply failed: '
                    + ((xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            }).always(function () { setPrmtBusy(false); });
        }).fail(function () { setPrmtBusy(false); });
    });

    // ---------- Temu 1/2/3: join Temu promotion activities ----------
    let temuPromoModal = null;
    let temuPromoChannel = null;
    let temuPromoRows = [];
    const TEMU_ENROLL_MAX = 50;

    function temuPromoStatus(html, cls) {
        $('#promo-temu-status').attr('class', 'small mt-2 ' + (cls || '')).html(html || '');
    }

    function temuPromoPicked() {
        const n = $('#promo-temu-tbody .promo-temu-pick:checked').length;
        $('#promo-temu-picked').text(n + ' selected' + (n > TEMU_ENROLL_MAX ? ' (max ' + TEMU_ENROLL_MAX + ' per click)' : ''));
        $('#promo-temu-enroll').prop('disabled', n < 1 || n > TEMU_ENROLL_MAX);
    }

    function temuErr(xhr) {
        return (xhr.responseJSON && xhr.responseJSON.message) || 'request failed';
    }

    function loadTemuActivities() {
        $('#promo-temu-activity').empty().append('<option value="">Loading…</option>');
        $('#promo-temu-tbody').empty();
        $('#promo-temu-summary').text('');
        temuPromoRows = [];
        temuPromoPicked();
        $.getJSON('{{ route("promotions.temu.activities") }}', {
            channel: temuPromoChannel,
            activity_type: $('#promo-temu-type').val(),
        }).done(function (res) {
            const $sel = $('#promo-temu-activity').empty();
            const list = (res && res.activities) || [];
            if (!list.length) {
                $sel.append('<option value="">No open activity of this type</option>');
                return;
            }
            list.forEach(function (a) {
                const end = a.activityEndTime ? new Date(Number(a.activityEndTime) * (String(a.activityEndTime).length > 11 ? 1 : 1000)).toLocaleDateString() : '';
                const label = (a.activityName || ('Activity ' + a.activityId)) + ' · ' + (a._status || '') + (end ? ' · ends ' + end : '') + ' · #' + a.activityId;
                $sel.append($('<option>').val(a.activityId).text(label));
            });
        }).fail(function (xhr) {
            $('#promo-temu-activity').empty().append('<option value="">—</option>');
            temuPromoStatus('Could not load activities: ' + escapeHtml(temuErr(xhr)), 'text-danger');
        });
    }

    function openTemuPromoModal(row) {
        if (!temuPromoModal) temuPromoModal = new bootstrap.Modal(document.getElementById('promo-temu-modal'));
        temuPromoChannel = row.temu_promo;
        $('#promo-temu-channel').text(row.channel || temuPromoChannel);
        temuPromoStatus('');
        temuPromoModal.show();
        loadTemuActivities();
    }

    $('#promo-temu-type').on('change', function () {
        temuPromoStatus('');
        loadTemuActivities();
    });
    $('#promo-temu-reload').on('click', function () {
        temuPromoStatus('');
        loadTemuActivities();
    });

    function renderTemuRows() {
        const $b = $('#promo-temu-tbody').empty();
        temuPromoRows.forEach(function (r) {
            const ready = r.status === 'ready';
            const prices = r.skus.map(function (s) { return Number(s.price).toFixed(2); });
            const priceTxt = prices.length > 3 ? (prices.slice(0, 3).join(', ') + ' …') : prices.join(', ');
            const $tr = $('<tr>').toggleClass('table-light text-muted', !ready);
            $tr.append($('<td>').html(ready
                ? '<input type="checkbox" class="promo-temu-pick" value="' + escapeHtml(r.goods_id) + '">'
                : ''));
            $tr.append($('<td>').text(r.sku || '—'));
            $tr.append($('<td>').text(r.goods_id));
            $tr.append($('<td class="text-center">').text(r.skus.length));
            $tr.append($('<td class="text-end">').text(r.inv));
            $tr.append($('<td class="text-end">').text(r.rec_qty));
            $tr.append($('<td class="text-end">').text(ready ? r.qty : '—'));
            $tr.append($('<td class="text-end">').text(priceTxt));
            $tr.append($('<td>').html(ready
                ? '<span class="badge bg-success">Ready</span>'
                : '<span class="badge bg-secondary" title="' + escapeHtml(r.reason || '') + '">Skip</span> <span class="small">' + escapeHtml(r.reason || '') + '</span>'));
            $b.append($tr);
        });
        $('#promo-temu-all').prop('checked', false);
        temuPromoPicked();
    }

    $('#promo-temu-load').on('click', function () {
        const activityId = $('#promo-temu-activity').val();
        if (!activityId) { temuPromoStatus('Pick an open activity first.', 'text-danger'); return; }
        const $btn = $(this).prop('disabled', true);
        temuPromoStatus('Loading eligible goods from Temu…', 'text-muted');
        $.getJSON('{{ route("promotions.temu.preview") }}', {
            channel: temuPromoChannel, activity_id: activityId, refresh: 1,
        }).done(function (res) {
            temuPromoRows = (res && res.rows) || [];
            $('#promo-temu-summary').text(
                res.eligible + ' eligible goods: ' + res.ready + ' ready to enroll, ' + res.skipped + ' skipped'
            );
            renderTemuRows();
            temuPromoStatus('');
        }).fail(function (xhr) {
            temuPromoStatus('Preview failed: ' + escapeHtml(temuErr(xhr)), 'text-danger');
        }).always(function () { $btn.prop('disabled', false); });
    });

    $('#promo-temu-all').on('change', function () {
        $('#promo-temu-tbody .promo-temu-pick').prop('checked', this.checked);
        temuPromoPicked();
    });
    $('#promo-temu-tbody').on('change', '.promo-temu-pick', temuPromoPicked);

    $('#promo-temu-enroll').on('click', function () {
        const ids = $('#promo-temu-tbody .promo-temu-pick:checked').map(function () { return this.value; }).get();
        const activityId = $('#promo-temu-activity').val();
        if (!ids.length || !activityId) return;
        const label = $('#promo-temu-activity option:selected').text();
        if (!window.confirm('Enroll ' + ids.length + ' goods on ' + $('#promo-temu-channel').text()
            + ' in:\n' + label + '\n\nThis sends real promotion enrollments to Temu at Temu\'s recommended price.')) {
            return;
        }
        const $btn = $(this).prop('disabled', true);
        temuPromoStatus('Enrolling on Temu…', 'text-muted');
        $.ajax({
            url: '{{ route("promotions.temu.enroll") }}',
            method: 'POST',
            dataType: 'json',
            data: { channel: temuPromoChannel, activity_id: activityId, goods_ids: ids, confirm: 1, _token: csrf },
        }).done(function (res) {
            const bad = (res.results || []).filter(function (r) { return r.status !== 'ok'; });
            let html = escapeHtml(res.message || 'Done.');
            if (bad.length) {
                html += '<ul class="mb-0">' + bad.slice(0, 10).map(function (r) {
                    return '<li>' + escapeHtml((r.sku || r.goods_id) + ': ' + (r.message || r.status)) + '</li>';
                }).join('') + (bad.length > 10 ? '<li>…and ' + (bad.length - 10) + ' more</li>' : '') + '</ul>';
            }
            temuPromoStatus(html, res.failed ? 'text-warning' : 'text-success');
            $.getJSON('{{ route("promotions.temu.preview") }}', { channel: temuPromoChannel, activity_id: activityId, refresh: 1 })
                .done(function (p) {
                    temuPromoRows = (p && p.rows) || [];
                    $('#promo-temu-summary').text(p.eligible + ' eligible goods: ' + p.ready + ' ready to enroll, ' + p.skipped + ' skipped');
                    renderTemuRows();
                });
        }).fail(function (xhr) {
            temuPromoStatus('Enroll failed: ' + escapeHtml(temuErr(xhr)), 'text-danger');
        }).always(function () { $btn.prop('disabled', false); temuPromoPicked(); });
    });

    // ---- Shopify B2C percentage-off (real automatic discount) ---------------------------------------
    let b2cModal = null;
    let b2cReady = 0;

    function b2cStatus(html, cls) {
        $('#promo-b2c-status').attr('class', 'small mb-2 ' + (cls || '')).html(html || '');
    }
    function b2cMoney(v) { return (v === null || v === undefined) ? '—' : Number(v).toFixed(2); }
    function b2cLocalInput(d) {
        const p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    }
    function b2cEpoch(sel) {
        const v = $(sel).val();
        return v ? Math.floor(new Date(v).getTime() / 1000) : 0;
    }
    function b2cPayload(extra) {
        return Object.assign({
            skus: $('#promo-b2c-skus').val(),
            pct: $('#promo-b2c-pct').val(),
            allow_below_cost: $('#promo-b2c-below').is(':checked') ? 1 : 0,
            mode: $('input[name="promo-b2c-mode"]:checked').val() || 'price',
            _token: csrf,
        }, extra || {});
    }
    function b2cButtons() {
        const has = !!$('#promo-b2c-discount').val();
        const n = $('#promo-b2c-active .promo-b2c-pick:checked').length;
        $('#promo-b2c-apply').prop('disabled', b2cReady < 1);
        $('#promo-b2c-update, #promo-b2c-deactivate').prop('disabled', !has);
        $('#promo-b2c-remove, #promo-b2c-edit').prop('disabled', n < 1);
    }

    function loadB2cActive() {
        $.getJSON('{{ route("promotions.b2c.price.active") }}').done(function (res) {
            const $b = $('#promo-b2c-active').empty();
            const list = (res && res.promotions) || [];
            if (!list.length) $b.append('<tr><td colspan="7" class="text-muted text-center">No product-page promotion running</td></tr>');
            list.forEach(function (a) {
                const $tr = $('<tr>');
                $tr.append($('<td>').html('<input type="checkbox" class="promo-b2c-pick" value="' + escapeHtml(a.sku) + '">'));
                $tr.append($('<td>').text(a.sku));
                $tr.append($('<td class="text-end">').text(a.pct));
                $tr.append($('<td class="text-end">').text(b2cMoney(a.base)));
                $tr.append($('<td class="text-end">').text(b2cMoney(a.promo_price)));
                $tr.append($('<td class="text-end">').html(b2cMoney(a.live) + (a.changed_outside ? ' <span class="badge bg-warning text-dark" title="Price was changed after the promo">changed</span>' : '')));
                $tr.append($('<td>').text(a.end ? new Date(a.end * 1000).toLocaleString() : 'no end'));
                $b.append($tr);
            });
            $('#promo-b2c-all').prop('checked', false);
            b2cButtons();
        }).fail(function (xhr) {
            b2cStatus('Could not load promotions: ' + escapeHtml(temuErr(xhr)), 'text-danger');
        });
    }
    function b2cInvalidate() { b2cReady = 0; b2cButtons(); }

    function renderB2cRows(rows) {
        const $b = $('#promo-b2c-tbody').empty();
        (rows || []).forEach(function (r) {
            const ok = r.status === 'ready';
            const loss = r.margin !== null && r.margin < 0;
            const $tr = $('<tr>').toggleClass('table-light text-muted', !ok);
            $tr.append($('<td>').text(r.sku));
            $tr.append($('<td class="text-end">').text(b2cMoney(r.price)));
            $tr.append($('<td class="text-end fw-bold">').text(b2cMoney(r.new_price)));
            $tr.append($('<td class="text-end">').text(b2cMoney(r.cost)));
            $tr.append($('<td class="text-end">').toggleClass('text-danger', loss).text(b2cMoney(r.margin)));
            $tr.append($('<td class="text-end">').text(r.inv === null ? '—' : r.inv));
            $tr.append($('<td>').html(ok
                ? '<span class="badge bg-success">Ready</span>' + (loss ? ' <span class="small text-danger">below cost</span>' : '')
                : '<span class="badge bg-secondary">Skip</span> <span class="small">' + escapeHtml(r.reason || '') + '</span>'));
            $b.append($tr);
        });
    }

    function loadB2cDiscounts(selectId) {
        const $sel = $('#promo-b2c-discount').empty().append('<option value="">Loading…</option>');
        b2cButtons();
        $.getJSON('{{ route("promotions.b2c.discounts") }}').done(function (res) {
            $sel.empty();
            const list = (res && res.discounts) || [];
            if (!list.length) $sel.append('<option value="">No discount yet</option>');
            list.forEach(function (d) {
                const skus = d.skus.length > 3 ? d.skus.slice(0, 3).join(', ') + ' …' : d.skus.join(', ');
                const ends = d.ends_at ? ' → ' + new Date(d.ends_at).toLocaleString() : ' · no end';
                $sel.append($('<option>').val(d.discount_id).text(d.title + ' · ' + d.status + ' · ' + d.pct + '% · ' + skus + ends));
            });
            if (selectId) $sel.val(selectId);
            b2cButtons();
        }).fail(function (xhr) {
            $sel.empty().append('<option value="">—</option>');
            b2cStatus('Could not load discounts: ' + escapeHtml(temuErr(xhr)), 'text-danger');
            b2cButtons();
        });
    }

    function openB2cPromoModal() {
        if (!b2cModal) b2cModal = new bootstrap.Modal(document.getElementById('promo-b2c-modal'));
        $('#promo-b2c-begin').val(b2cLocalInput(new Date(Date.now() + 5 * 60000)));
        $('#promo-b2c-end').val(b2cLocalInput(new Date(Date.now() + 7 * 86400000)));
        $('#promo-b2c-tbody').empty();
        $('#promo-b2c-summary').text('');
        b2cStatus('');
        b2cInvalidate();
        b2cModal.show();
        loadB2cDiscounts();
        loadB2cActive();
    }

    $('#promo-b2c-skus, #promo-b2c-pct, #promo-b2c-below, input[name="promo-b2c-mode"]').on('input change', b2cInvalidate);
    $('#promo-b2c-all').on('change', function () {
        $('#promo-b2c-active .promo-b2c-pick').prop('checked', this.checked);
        b2cButtons();
    });
    $('#promo-b2c-active').on('change', '.promo-b2c-pick', b2cButtons);
    $('#promo-b2c-edit').on('click', function () {
        const skus = $('#promo-b2c-active .promo-b2c-pick:checked').map(function () { return this.value; }).get();
        $('#promo-b2c-skus').val(skus.join('\n'));
        b2cInvalidate();
        b2cStatus('Set the new % and press Preview, then Apply.', 'text-muted');
    });
    $('#promo-b2c-remove').on('click', function () {
        const skus = $('#promo-b2c-active .promo-b2c-pick:checked').map(function () { return this.value; }).get();
        if (!skus.length) return;
        b2cSend('{{ route("promotions.b2c.price.remove") }}', { skus: skus, confirm: 1, _token: csrf },
            'End the promotion on ' + skus.length + ' SKU(s) and put the original price back on Shopify?', 'Restoring prices');
    });
    $('#promo-b2c-discount').on('change', b2cButtons);
    $('#promo-b2c-reload').on('click', function () { b2cStatus(''); loadB2cDiscounts($('#promo-b2c-discount').val()); });

    $('#promo-b2c-preview').on('click', function () {
        const $btn = $(this).prop('disabled', true);
        b2cStatus('Checking SKUs…', 'text-muted');
        $.ajax({ url: '{{ route("promotions.b2c.preview") }}', method: 'POST', dataType: 'json', data: b2cPayload() })
            .done(function (res) {
                renderB2cRows(res.rows);
                b2cReady = res.ready || 0;
                $('#promo-b2c-summary').text(res.ready + ' ready at ' + res.pct + '% off, ' + res.skipped + ' skipped');
                b2cStatus('');
                b2cButtons();
            })
            .fail(function (xhr) { b2cStatus('Preview failed: ' + escapeHtml(temuErr(xhr)), 'text-danger'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    function b2cResultHtml(res) {
        let html = escapeHtml(res.message || 'Done.');
        const bad = (res.results || []).filter(function (r) { return r.status !== 'ok'; });
        if (bad.length) {
            html += '<ul class="mb-0">' + bad.slice(0, 10).map(function (r) {
                return '<li>' + escapeHtml(r.sku + ': ' + r.message) + '</li>';
            }).join('') + '</ul>';
        }
        return html;
    }

    function b2cSend(url, data, confirmText, verb) {
        if (!window.confirm(confirmText)) return;
        $('#promo-b2c-apply, #promo-b2c-update, #promo-b2c-deactivate').prop('disabled', true);
        b2cStatus(verb + '…', 'text-muted');
        $.ajax({ url: url, method: 'POST', dataType: 'json', data: data })
            .done(function (res) {
                if (res.rows) renderB2cRows(res.rows);
                b2cStatus(b2cResultHtml(res), res.failed ? 'text-warning' : 'text-success');
                loadB2cDiscounts(res.discount_id || $('#promo-b2c-discount').val());
                loadB2cActive();
            })
            .fail(function (xhr) {
                const j = xhr.responseJSON || {};
                if (j.rows) renderB2cRows(j.rows);
                b2cStatus(j.results ? b2cResultHtml(j) : escapeHtml(temuErr(xhr)), 'text-danger');
                loadB2cActive();
            })
            .always(b2cButtons);
    }

    $('#promo-b2c-apply').on('click', function () {
        const begin = b2cEpoch('#promo-b2c-begin');
        const end = b2cEpoch('#promo-b2c-end');
        const page = (b2cPayload().mode !== 'discount');
        b2cSend('{{ route("promotions.b2c.apply") }}',
            b2cPayload({ title: $('#promo-b2c-title').val(), begin_time: begin, end_time: end, confirm: 1 }),
            (page ? 'Change the LIVE price of ' + b2cReady + ' SKU(s) on Shopify to ' + $('#promo-b2c-pct').val() + '% off (old price crossed out)?\n\nStarts immediately.\n'
                  : 'Create a REAL cart discount on the Shopify store?\n\n' + b2cReady + ' SKU(s) at ' + $('#promo-b2c-pct').val() + '% off\n' + ($('#promo-b2c-begin').val() || 'now').replace('T', ' ') + '  →  ')
            + ($('#promo-b2c-end').val() ? 'Ends ' + $('#promo-b2c-end').val().replace('T', ' ') + (page ? ' (original price is restored automatically).' : '') : 'No end date.'),
            page ? 'Pushing price to Shopify' : 'Creating discount on Shopify');
    });
    $('#promo-b2c-update').on('click', function () {
        const id = $('#promo-b2c-discount').val();
        if (!id) return;
        b2cSend('{{ route("promotions.b2c.update") }}', { discount_id: id, pct: $('#promo-b2c-pct').val(), confirm: 1, _token: csrf },
            'Change ALL SKUs in this discount to ' + $('#promo-b2c-pct').val() + '% off?\n\n' + $('#promo-b2c-discount option:selected').text(),
            'Updating discount on Shopify');
    });
    $('#promo-b2c-deactivate').on('click', function () {
        const id = $('#promo-b2c-discount').val();
        if (!id) return;
        b2cSend('{{ route("promotions.b2c.deactivate") }}', { discount_id: id, confirm: 1, _token: csrf },
            'End this discount now?\n\n' + $('#promo-b2c-discount option:selected').text(), 'Deactivating');
    });

    // ---- Shopify B2B percentage-off (lower special price) ------------------------------------------
    let b2bModal = null;
    let b2bReady = 0;

    function b2bStatus(html, cls) {
        $('#promo-b2b-status').attr('class', 'small mb-2 ' + (cls || '')).html(html || '');
    }
    function b2bMoney(v) {
        return (v === null || v === undefined) ? '—' : Number(v).toFixed(2);
    }
    function b2bLocalInput(d) {
        const p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    }
    function b2bPayload(extra) {
        const end = $('#promo-b2b-end').val();
        return Object.assign({
            skus: $('#promo-b2b-skus').val(),
            pct: $('#promo-b2b-pct').val(),
            end_time: end ? Math.floor(new Date(end).getTime() / 1000) : 0,
            allow_below_cost: $('#promo-b2b-below').is(':checked') ? 1 : 0,
            _token: csrf,
        }, extra || {});
    }
    function b2bButtons() {
        $('#promo-b2b-apply').prop('disabled', b2bReady < 1);
        const n = $('#promo-b2b-active .promo-b2b-pick:checked').length;
        $('#promo-b2b-remove, #promo-b2b-edit').prop('disabled', n < 1);
    }
    function b2bInvalidate() { b2bReady = 0; b2bButtons(); }

    function renderB2bRows(rows) {
        const $b = $('#promo-b2b-tbody').empty();
        (rows || []).forEach(function (r) {
            const ok = r.status === 'ready';
            const loss = r.margin !== null && r.margin < 0;
            const $tr = $('<tr>').toggleClass('table-light text-muted', !ok);
            $tr.append($('<td>').text(r.sku));
            $tr.append($('<td class="text-end">').text(b2bMoney(r.live)));
            $tr.append($('<td class="text-end">').text(b2bMoney(r.base)));
            $tr.append($('<td class="text-end fw-bold">').text(b2bMoney(r.new_price)));
            $tr.append($('<td class="text-end">').text(b2bMoney(r.cost)));
            $tr.append($('<td class="text-end">').toggleClass('text-danger', loss).text(b2bMoney(r.margin)));
            $tr.append($('<td class="text-end">').text(r.inv === null ? '—' : r.inv));
            $tr.append($('<td>').html(ok
                ? '<span class="badge bg-success">Ready</span>' + (r.in_promo ? ' <span class="small text-muted">already ' + r.promo_pct + '% – will change</span>' : '') + (loss ? ' <span class="small text-danger">below cost</span>' : '')
                : '<span class="badge bg-secondary">Skip</span> <span class="small">' + escapeHtml(r.reason || '') + '</span>'));
            $b.append($tr);
        });
    }

    function loadB2bActive() {
        $.getJSON('{{ route("promotions.b2b.active") }}').done(function (res) {
            const $b = $('#promo-b2b-active').empty();
            const list = (res && res.promotions) || [];
            if (!list.length) {
                $b.append('<tr><td colspan="7" class="text-muted text-center">No promotion running</td></tr>');
            }
            list.forEach(function (a) {
                const $tr = $('<tr>');
                $tr.append($('<td>').html('<input type="checkbox" class="promo-b2b-pick" value="' + escapeHtml(a.sku) + '">'));
                $tr.append($('<td>').text(a.sku));
                $tr.append($('<td class="text-end">').text(a.pct));
                $tr.append($('<td class="text-end">').text(b2bMoney(a.base)));
                $tr.append($('<td class="text-end">').text(b2bMoney(a.promo_price)));
                $tr.append($('<td class="text-end">').html(b2bMoney(a.live) + (a.changed_outside ? ' <span class="badge bg-warning text-dark" title="Price was changed after the promo">changed</span>' : '')));
                $tr.append($('<td>').text(a.end ? new Date(a.end * 1000).toLocaleString() : 'no end'));
                $b.append($tr);
            });
            $('#promo-b2b-all').prop('checked', false);
            b2bButtons();
        }).fail(function (xhr) {
            b2bStatus('Could not load promotions: ' + escapeHtml(temuErr(xhr)), 'text-danger');
        });
    }

    function openB2bPromoModal() {
        if (!b2bModal) b2bModal = new bootstrap.Modal(document.getElementById('promo-b2b-modal'));
        $('#promo-b2b-tbody').empty();
        $('#promo-b2b-summary').text('');
        b2bStatus('');
        b2bInvalidate();
        b2bModal.show();
        loadB2bActive();
    }

    $('#promo-b2b-skus, #promo-b2b-pct, #promo-b2b-end, #promo-b2b-below').on('input change', b2bInvalidate);
    $('#promo-b2b-reload').on('click', function () { b2bStatus(''); loadB2bActive(); });
    $('#promo-b2b-all').on('change', function () {
        $('#promo-b2b-active .promo-b2b-pick').prop('checked', this.checked);
        b2bButtons();
    });
    $('#promo-b2b-active').on('change', '.promo-b2b-pick', b2bButtons);

    $('#promo-b2b-edit').on('click', function () {
        const skus = $('#promo-b2b-active .promo-b2b-pick:checked').map(function () { return this.value; }).get();
        $('#promo-b2b-skus').val(skus.join('\n'));
        b2bInvalidate();
        b2bStatus('Set the new % and press Preview, then Apply.', 'text-muted');
    });

    $('#promo-b2b-preview').on('click', function () {
        const $btn = $(this).prop('disabled', true);
        b2bStatus('Checking SKUs…', 'text-muted');
        $.ajax({ url: '{{ route("promotions.b2b.preview") }}', method: 'POST', dataType: 'json', data: b2bPayload() })
            .done(function (res) {
                renderB2bRows(res.rows);
                b2bReady = res.ready || 0;
                $('#promo-b2b-summary').text(res.ready + ' ready at ' + res.pct + '% off, ' + res.skipped + ' skipped');
                b2bStatus('');
                b2bButtons();
            })
            .fail(function (xhr) { b2bStatus('Preview failed: ' + escapeHtml(temuErr(xhr)), 'text-danger'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    function b2bResultHtml(res) {
        let html = escapeHtml(res.message || 'Done.');
        const bad = (res.results || []).filter(function (r) { return r.status !== 'ok'; });
        if (bad.length) {
            html += '<ul class="mb-0">' + bad.slice(0, 10).map(function (r) {
                return '<li>' + escapeHtml(r.sku + ': ' + r.message) + '</li>';
            }).join('') + (bad.length > 10 ? '<li>…and ' + (bad.length - 10) + ' more</li>' : '') + '</ul>';
        }
        return html;
    }

    function b2bSend(url, data, confirmText, verb) {
        if (!window.confirm(confirmText)) return;
        $('#promo-b2b-apply, #promo-b2b-remove, #promo-b2b-edit').prop('disabled', true);
        b2bStatus(verb + '…', 'text-muted');
        $.ajax({ url: url, method: 'POST', dataType: 'json', data: data })
            .done(function (res) {
                b2bStatus(b2bResultHtml(res), (res.failed ? 'text-warning' : 'text-success'));
                loadB2bActive();
            })
            .fail(function (xhr) {
                const j = xhr.responseJSON || {};
                b2bStatus(j.results ? b2bResultHtml(j) : escapeHtml(temuErr(xhr)), 'text-danger');
                loadB2bActive();
            })
            .always(b2bButtons);
    }

    $('#promo-b2b-apply').on('click', function () {
        const end = $('#promo-b2b-end').val();
        b2bSend('{{ route("promotions.b2b.apply") }}', b2bPayload({ confirm: 1 }),
            'Change the LIVE price of ' + b2bReady + ' SKU(s) on business5core.com to ' + $('#promo-b2b-pct').val() + '% off?\n\n'
            + (end ? 'Ends ' + end.replace('T', ' ') + ' (original price is restored automatically).' : 'No end date: it stays until you remove it.'),
            'Pushing prices to business5core.com');
    });

    $('#promo-b2b-remove').on('click', function () {
        const skus = $('#promo-b2b-active .promo-b2b-pick:checked').map(function () { return this.value; }).get();
        if (!skus.length) return;
        b2bSend('{{ route("promotions.b2b.remove") }}', { skus: skus, confirm: 1, _token: csrf },
            'End the promotion on ' + skus.length + ' SKU(s) and push the original price back to business5core.com?',
            'Restoring prices');
    });

    // ---- SHEIN percentage-off (lower sale price via product/price/save) ------------------------------------------
    let sheinModal = null;
    let sheinReady = 0;

    function sheinStatus(html, cls) {
        $('#promo-shein-status').attr('class', 'small mb-2 ' + (cls || '')).html(html || '');
    }
    function sheinMoney(v) {
        return (v === null || v === undefined) ? '—' : Number(v).toFixed(2);
    }
    function sheinLocalInput(d) {
        const p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    }
    function sheinPayload(extra) {
        const end = $('#promo-shein-end').val();
        return Object.assign({
            skus: $('#promo-shein-skus').val(),
            pct: $('#promo-shein-pct').val(),
            end_time: end ? Math.floor(new Date(end).getTime() / 1000) : 0,
            allow_below_cost: $('#promo-shein-below').is(':checked') ? 1 : 0,
            _token: csrf,
        }, extra || {});
    }
    function sheinButtons() {
        $('#promo-shein-apply').prop('disabled', sheinReady < 1);
        const n = $('#promo-shein-active .promo-shein-pick:checked').length;
        $('#promo-shein-remove, #promo-shein-edit').prop('disabled', n < 1);
    }
    function sheinInvalidate() { sheinReady = 0; sheinButtons(); }

    function renderSheinRows(rows) {
        const $b = $('#promo-shein-tbody').empty();
        (rows || []).forEach(function (r) {
            const ok = r.status === 'ready';
            const loss = r.margin !== null && r.margin < 0;
            const $tr = $('<tr>').toggleClass('table-light text-muted', !ok);
            $tr.append($('<td>').text(r.sku));
            $tr.append($('<td class="text-end">').text(sheinMoney(r.live)));
            $tr.append($('<td class="text-end">').text(sheinMoney(r.base)));
            $tr.append($('<td class="text-end fw-bold">').text(sheinMoney(r.new_price)));
            $tr.append($('<td class="text-end">').text(sheinMoney(r.cost)));
            $tr.append($('<td class="text-end">').toggleClass('text-danger', loss).text(sheinMoney(r.margin)));
            $tr.append($('<td class="text-end">').text(r.inv === null ? '—' : r.inv));
            $tr.append($('<td>').html(ok
                ? '<span class="badge bg-success">Ready</span>' + (r.in_promo ? ' <span class="small text-muted">already ' + r.promo_pct + '% – will change</span>' : '') + (loss ? ' <span class="small text-danger">below cost</span>' : '')
                : '<span class="badge bg-secondary">Skip</span> <span class="small">' + escapeHtml(r.reason || '') + '</span>'));
            $b.append($tr);
        });
    }

    function loadSheinActive() {
        $.getJSON('{{ route("promotions.shein.active") }}').done(function (res) {
            const $b = $('#promo-shein-active').empty();
            const list = (res && res.promotions) || [];
            if (!list.length) {
                $b.append('<tr><td colspan="7" class="text-muted text-center">No promotion running</td></tr>');
            }
            list.forEach(function (a) {
                const $tr = $('<tr>');
                $tr.append($('<td>').html('<input type="checkbox" class="promo-shein-pick" value="' + escapeHtml(a.sku) + '">'));
                $tr.append($('<td>').text(a.sku));
                $tr.append($('<td class="text-end">').text(a.pct));
                $tr.append($('<td class="text-end">').text(sheinMoney(a.base)));
                $tr.append($('<td class="text-end">').text(sheinMoney(a.promo_price)));
                $tr.append($('<td class="text-end">').html(sheinMoney(a.live) + (a.changed_outside ? ' <span class="badge bg-warning text-dark" title="S PRC was changed after the promo">changed</span>' : (a.pending ? ' <span class="badge bg-info text-dark" title="SHEIN has not shown the new price yet (price review / sync)">pending</span>' : ''))));
                $tr.append($('<td>').text(a.end ? new Date(a.end * 1000).toLocaleString() : 'no end'));
                $b.append($tr);
            });
            $('#promo-shein-all').prop('checked', false);
            sheinButtons();
        }).fail(function (xhr) {
            sheinStatus('Could not load promotions: ' + escapeHtml(temuErr(xhr)), 'text-danger');
        });
    }

    function openSheinPromoModal() {
        if (!sheinModal) sheinModal = new bootstrap.Modal(document.getElementById('promo-shein-modal'));
        $('#promo-shein-tbody').empty();
        $('#promo-shein-summary').text('');
        sheinStatus('');
        sheinInvalidate();
        sheinModal.show();
        loadSheinActive();
    }

    $('#promo-shein-skus, #promo-shein-pct, #promo-shein-end, #promo-shein-below').on('input change', sheinInvalidate);
    $('#promo-shein-reload').on('click', function () { sheinStatus(''); loadSheinActive(); });
    $('#promo-shein-all').on('change', function () {
        $('#promo-shein-active .promo-shein-pick').prop('checked', this.checked);
        sheinButtons();
    });
    $('#promo-shein-active').on('change', '.promo-shein-pick', sheinButtons);

    $('#promo-shein-edit').on('click', function () {
        const skus = $('#promo-shein-active .promo-shein-pick:checked').map(function () { return this.value; }).get();
        $('#promo-shein-skus').val(skus.join('\n'));
        sheinInvalidate();
        sheinStatus('Set the new % and press Preview, then Apply.', 'text-muted');
    });

    $('#promo-shein-preview').on('click', function () {
        const $btn = $(this).prop('disabled', true);
        sheinStatus('Checking SKUs…', 'text-muted');
        $.ajax({ url: '{{ route("promotions.shein.preview") }}', method: 'POST', dataType: 'json', data: sheinPayload() })
            .done(function (res) {
                renderSheinRows(res.rows);
                sheinReady = res.ready || 0;
                $('#promo-shein-summary').text(res.ready + ' ready at ' + res.pct + '% off, ' + res.skipped + ' skipped');
                sheinStatus('');
                sheinButtons();
            })
            .fail(function (xhr) { sheinStatus('Preview failed: ' + escapeHtml(temuErr(xhr)), 'text-danger'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    function sheinResultHtml(res) {
        let html = escapeHtml(res.message || 'Done.');
        const bad = (res.results || []).filter(function (r) { return r.status !== 'ok'; });
        if (bad.length) {
            html += '<ul class="mb-0">' + bad.slice(0, 10).map(function (r) {
                return '<li>' + escapeHtml(r.sku + ': ' + r.message) + '</li>';
            }).join('') + (bad.length > 10 ? '<li>…and ' + (bad.length - 10) + ' more</li>' : '') + '</ul>';
        }
        return html;
    }

    function sheinSend(url, data, confirmText, verb) {
        if (!window.confirm(confirmText)) return;
        $('#promo-shein-apply, #promo-shein-remove, #promo-shein-edit').prop('disabled', true);
        sheinStatus(verb + '…', 'text-muted');
        $.ajax({ url: url, method: 'POST', dataType: 'json', data: data })
            .done(function (res) {
                sheinStatus(sheinResultHtml(res), (res.failed ? 'text-warning' : 'text-success'));
                loadSheinActive();
            })
            .fail(function (xhr) {
                const j = xhr.responseJSON || {};
                sheinStatus(j.results ? sheinResultHtml(j) : escapeHtml(temuErr(xhr)), 'text-danger');
                loadSheinActive();
            })
            .always(sheinButtons);
    }

    $('#promo-shein-apply').on('click', function () {
        const end = $('#promo-shein-end').val();
        sheinSend('{{ route("promotions.shein.apply") }}', sheinPayload({ confirm: 1 }),
            'Change the LIVE price of ' + sheinReady + ' SKU(s) on SHEIN to ' + $('#promo-shein-pct').val() + '% off?\n\n'
            + (end ? 'Ends ' + end.replace('T', ' ') + ' (original price is restored automatically).' : 'No end date: it stays until you remove it.'),
            'Pushing prices to SHEIN');
    });

    $('#promo-shein-remove').on('click', function () {
        const skus = $('#promo-shein-active .promo-shein-pick:checked').map(function () { return this.value; }).get();
        if (!skus.length) return;
        sheinSend('{{ route("promotions.shein.remove") }}', { skus: skus, confirm: 1, _token: csrf },
            'End the promotion on ' + skus.length + ' SKU(s) and send the original sale price back to SHEIN?',
            'Restoring prices');
    });

    // ---- TikTok percentage-off (DIRECT_DISCOUNT) -------------------------------------------------
    let ttModal = null;
    let ttChannel = null;
    let ttReady = 0;   // rows ready in the last preview (for the current inputs)

    function ttStatus(html, cls) {
        $('#promo-tt-status').attr('class', 'small mt-2 ' + (cls || '')).html(html || '');
    }

    function ttMoney(v) {
        return (v === null || v === undefined) ? '—' : Number(v).toFixed(2);
    }

    function ttFmt(ts) {
        return ts ? new Date(Number(ts) * 1000).toLocaleString() : '';
    }

    function ttLocalInput(d) {
        const p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    }

    function ttEpoch(sel) {
        const v = $(sel).val();
        return v ? Math.floor(new Date(v).getTime() / 1000) : 0;
    }

    function ttPayload(extra) {
        return Object.assign({
            channel: ttChannel,
            skus: $('#promo-tt-skus').val(),
            pct: $('#promo-tt-pct').val(),
            allow_below_cost: $('#promo-tt-below').is(':checked') ? 1 : 0,
            _token: csrf,
        }, extra || {});
    }

    function ttButtons() {
        const hasActivity = !!$('#promo-tt-activity').val();
        $('#promo-tt-apply').prop('disabled', ttReady < 1);
        $('#promo-tt-update').prop('disabled', ttReady < 1 || !hasActivity);
        $('#promo-tt-deactivate').prop('disabled', !hasActivity);
    }

    function ttInvalidate() {
        ttReady = 0;
        ttButtons();
    }

    function loadTikTokActivities(selectId) {
        const $sel = $('#promo-tt-activity').empty().append('<option value="">Loading…</option>');
        ttButtons();
        $.getJSON('{{ route("promotions.tiktok.activities") }}', { channel: ttChannel }).done(function (res) {
            $sel.empty();
            const list = (res && res.activities) || [];
            if (!list.length) {
                $sel.append('<option value="">No percentage-off activity yet</option>');
            }
            list.forEach(function (a) {
                const label = (a.title || 'Activity') + ' · ' + a.status + ' · ' + ttFmt(a.begin_time) + ' → ' + ttFmt(a.end_time) + ' · #' + a.activity_id;
                $sel.append($('<option>').val(a.activity_id).text(label));
            });
            if (selectId) $sel.val(selectId);
            ttButtons();
        }).fail(function (xhr) {
            $sel.empty().append('<option value="">—</option>');
            ttStatus('Could not load activities: ' + escapeHtml(temuErr(xhr)), 'text-danger');
            ttButtons();
        });
    }

    function renderTikTokRows(rows) {
        const $b = $('#promo-tt-tbody').empty();
        (rows || []).forEach(function (r) {
            const ok = r.status === 'ready';
            const loss = r.margin !== null && r.margin < 0;
            const $tr = $('<tr>').toggleClass('table-light text-muted', !ok);
            $tr.append($('<td>').text(r.sku));
            $tr.append($('<td class="text-end">').text(ttMoney(r.price)));
            $tr.append($('<td class="text-end">').text(ttMoney(r.new_price)));
            $tr.append($('<td class="text-end">').text(ttMoney(r.cost)));
            $tr.append($('<td class="text-end">').toggleClass('text-danger', loss).text(ttMoney(r.margin)));
            $tr.append($('<td class="text-end">').text(r.stock === null ? '—' : r.stock));
            $tr.append($('<td>').html(ok
                ? '<span class="badge bg-success">Ready</span>' + (loss ? ' <span class="small text-danger">below cost</span>' : '')
                : '<span class="badge bg-secondary">Skip</span> <span class="small">' + escapeHtml(r.reason || '') + '</span>'));
            $b.append($tr);
        });
    }

    function openTikTokPromoModal(row) {
        if (!ttModal) ttModal = new bootstrap.Modal(document.getElementById('promo-tt-modal'));
        ttChannel = row.tiktok_promo;
        $('#promo-tt-channel').text(row.channel || ttChannel);
        const start = new Date(Date.now() + 15 * 60000);
        const end = new Date(Date.now() + 7 * 86400000);
        $('#promo-tt-begin').val(ttLocalInput(start));
        $('#promo-tt-end').val(ttLocalInput(end));
        $('#promo-tt-tbody').empty();
        $('#promo-tt-summary').text('');
        ttStatus('');
        ttInvalidate();
        ttModal.show();
        loadTikTokActivities();
    }

    $('#promo-tt-skus, #promo-tt-pct, #promo-tt-below').on('input change', ttInvalidate);
    $('#promo-tt-activity').on('change', ttButtons);
    $('#promo-tt-reload').on('click', function () { ttStatus(''); loadTikTokActivities($('#promo-tt-activity').val()); });

    $('#promo-tt-preview').on('click', function () {
        const $btn = $(this).prop('disabled', true);
        ttStatus('Checking SKUs…', 'text-muted');
        $.ajax({ url: '{{ route("promotions.tiktok.preview") }}', method: 'POST', dataType: 'json', data: ttPayload() })
            .done(function (res) {
                renderTikTokRows(res.rows);
                ttReady = res.ready || 0;
                $('#promo-tt-summary').text(res.ready + ' ready at ' + res.pct + '% off, ' + res.skipped + ' skipped');
                ttStatus('');
                ttButtons();
            })
            .fail(function (xhr) { ttStatus('Preview failed: ' + escapeHtml(temuErr(xhr)), 'text-danger'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    function ttSend(url, data, confirmText, verb) {
        if (!window.confirm(confirmText)) return;
        $('#promo-tt-apply, #promo-tt-update, #promo-tt-deactivate').prop('disabled', true);
        ttStatus(verb + '…', 'text-muted');
        $.ajax({ url: url, method: 'POST', dataType: 'json', data: data })
            .done(function (res) {
                if (res.rows) renderTikTokRows(res.rows);
                ttStatus(escapeHtml(res.message || 'Done.'), 'text-success');
                loadTikTokActivities(res.activity_id || $('#promo-tt-activity').val());
            })
            .fail(function (xhr) {
                const j = xhr.responseJSON || {};
                if (j.rows) renderTikTokRows(j.rows);
                ttStatus(escapeHtml(temuErr(xhr)), 'text-danger');
                if (j.activity_id) loadTikTokActivities(j.activity_id);
            })
            .always(ttButtons);
    }

    $('#promo-tt-apply').on('click', function () {
        const begin = ttEpoch('#promo-tt-begin');
        const end = ttEpoch('#promo-tt-end');
        if (!begin || !end) { ttStatus('Set start and end time.', 'text-danger'); return; }
        ttSend('{{ route("promotions.tiktok.apply") }}',
            ttPayload({ title: $('#promo-tt-title').val(), begin_time: begin, end_time: end, confirm: 1 }),
            'Create a REAL TikTok promotion on ' + $('#promo-tt-channel').text() + '?\n\n'
            + ttReady + ' SKU(s) at ' + $('#promo-tt-pct').val() + '% off\n'
            + $('#promo-tt-begin').val().replace('T', ' ') + '  →  ' + $('#promo-tt-end').val().replace('T', ' '),
            'Creating activity on TikTok');
    });

    $('#promo-tt-update').on('click', function () {
        const id = $('#promo-tt-activity').val();
        if (!id) return;
        ttSend('{{ route("promotions.tiktok.update") }}',
            ttPayload({ activity_id: id, confirm: 1 }),
            'Set ' + ttReady + ' SKU(s) to ' + $('#promo-tt-pct').val() + '% off in:\n' + $('#promo-tt-activity option:selected').text(),
            'Updating activity on TikTok');
    });

    $('#promo-tt-deactivate').on('click', function () {
        const id = $('#promo-tt-activity').val();
        if (!id) return;
        ttSend('{{ route("promotions.tiktok.deactivate") }}',
            { channel: ttChannel, activity_id: id, confirm: 1, _token: csrf },
            'DEACTIVATE this activity? This ends the discount for all its SKUs and cannot be undone.\n\n' + $('#promo-tt-activity option:selected').text(),
            'Deactivating');
    });

    $('#promo-search').on('keyup', applyFilters);
    $('#promo-filter-clear').on('click', function () {
        $('#promo-search').val('');
        applyFilters();
    });
})();
</script>
<script>
    // The EL30 coupon partial looks for a SKU grid at window.table / window.allTableData and
    // polls until one exists. This page has none, so give it an inert stub (no getData) so it
    // sees zero SKUs: it only loads/saves the slab rule and never pushes coupons or writes
    // zero-count history. The Count column + history dots run in snapshot mode: they read the
    // per-slab counts the eBay pages already saved (/ebay*-el30-cpn-history).
    window.table = window.table || { on: function () {} };
</script>
<script>
    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'script', 'ebayZeroSoldChannel' => 'ebay1', 'ebayZeroSoldSnapshot' => true])
    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'script', 'ebayZeroSoldChannel' => 'ebay2', 'ebayZeroSoldSnapshot' => true])
    @include('partials.ebay-zero-sold-coupon', ['ebayZeroSoldPart' => 'script', 'ebayZeroSoldChannel' => 'ebay3', 'ebayZeroSoldSnapshot' => true])
    @include('partials.amazon-dil-price-coupon', ['amazonCouponPart' => 'script'])
</script>
@endsection
