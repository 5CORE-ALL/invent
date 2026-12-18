@extends('layouts.vertical', ['title' => 'Shipping Received vs Spent'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    @include('partials.tabulator-column-box-css')
    <style>
        .vb-card { border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 2px 12px rgba(44,110,213,.06); }
        .vb-toolbar { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; margin-bottom:.5rem; }
        .vb-toolbar label > input[type=search] { flex:1; min-width:0; }
        .vb-toolbar label { display:flex; flex-direction:row; align-items:center; gap:.3rem; margin:0; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#475569; white-space:nowrap; }
        .vb-toolbar input, .vb-toolbar select { height:28px; font-size:.78rem; padding-top:.1rem; padding-bottom:.1rem; }
        .vb-toolbar .btn-sm { white-space:nowrap; padding-top:.15rem; padding-bottom:.15rem; font-size:.78rem; }
        .vb-toprow { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; margin-bottom:.5rem; }
        .vb-actions { display:flex; align-items:center; gap:.4rem; margin-left:auto; }
        .vb-actions .btn-sm { white-space:nowrap; padding-top:.15rem; padding-bottom:.15rem; font-size:.78rem; }
        .vb-badges { display:flex; flex-wrap:wrap; gap:.4rem; }
        .vb-badge { display:inline-flex; align-items:baseline; gap:.4rem; border-radius:999px; padding:.15rem .65rem; background:#f8fafc; border:1px solid #e2e8f0; }
        .vb-badge .vb-k { font-size:.64rem; font-weight:700; text-transform:uppercase; color:#64748b; letter-spacing:.03em; }
        .vb-badge .vb-v { font-size:.86rem; font-weight:700; color:#0f172a; }
        .vb-badge.vb-money .vb-v { color:#15803d; }
        .vb-badge.vb-loss .vb-v { color:#b91c1c; }
        .vb-sync { font-size:.74rem; color:#64748b; margin-left:auto; white-space:nowrap; }
        #veeqo-billing-table { border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; background:#fff; }
        #veeqo-billing-table .tabulator-header { background:linear-gradient(135deg,#2c6ed5 0%,#1a56b7 100%) !important; }
        #veeqo-billing-table .tabulator-col { background:transparent !important; color:#fff !important; border-right:1px solid rgba(255,255,255,.15); }
        /* Frozen header cells must be opaque, or scrolled columns show through them. */
        #veeqo-billing-table .tabulator-col.tabulator-frozen { background:#2262c6 !important; z-index:5; }
        #veeqo-billing-table .tabulator-col-title { font-size:11px; font-weight:700; text-transform:uppercase; white-space:normal; line-height:1.2; }
        #veeqo-billing-table .tabulator-header-filter input { border:none; border-radius:4px; padding:3px 5px; font-size:11px; color:#333; }
        #veeqo-billing-table .tabulator-cell { font-size:11.5px; color:#334155; text-align:center !important; padding:3px 6px; white-space:nowrap; }
        #veeqo-billing-table .tabulator-col .tabulator-col-content { padding:3px 4px; }
        /* Vertical (rotated) column headers */
        #veeqo-billing-table .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl; text-orientation: mixed; transform: rotate(180deg);
            white-space: nowrap; text-transform: none; font-size: 11px; font-weight: 600;
            display: flex; align-items: center; justify-content: center;
            min-height: 64px; margin: 0 auto; padding: 0; overflow: visible; text-overflow: clip;
        }
        #veeqo-billing-table .tabulator-col .tabulator-col-content { text-align: center; }
        /* Own ascending / descending buttons replace Tabulator's single arrow */
        #veeqo-billing-table .tabulator-col .tabulator-col-sorter { display:none !important; }
        #veeqo-billing-table .vb-sort-btns { display:flex; justify-content:center; gap:2px; margin:3px auto 0; }
        #veeqo-billing-table .vb-sort-btn { border:0; background:rgba(255,255,255,.14); color:rgba(255,255,255,.65); font-size:8px; line-height:1; width:15px; height:15px; padding:0; border-radius:3px; cursor:pointer; }
        #veeqo-billing-table .vb-sort-btn:hover { background:rgba(255,255,255,.35); color:#fff; }
        #veeqo-billing-table .vb-sort-btn.active { background:#fff; color:#1a56b7; }
        /* Sort arrow sits under the rotated title, white on the blue header */
        #veeqo-billing-table .tabulator-col .tabulator-col-content .tabulator-col-title-holder { display:flex; flex-direction:column; align-items:center; }
        #veeqo-billing-table .tabulator-col .tabulator-col-content .tabulator-col-sorter { position:static; display:flex; justify-content:center; align-items:center; height:14px; margin:2px auto 0; padding:0; }
        #veeqo-billing-table .tabulator-col .tabulator-col-content .tabulator-col-sorter .tabulator-arrow { border-left:5px solid transparent !important; border-right:5px solid transparent !important; border-bottom:6px solid rgba(255,255,255,.45) !important; border-top:none !important; }
        #veeqo-billing-table .tabulator-col[aria-sort="ascending"] .tabulator-col-sorter .tabulator-arrow { border-bottom:6px solid #fff !important; border-top:none !important; }
        #veeqo-billing-table .tabulator-col[aria-sort="descending"] .tabulator-col-sorter .tabulator-arrow { border-top:6px solid #fff !important; border-bottom:none !important; }
        #veeqo-billing-table .tabulator-col[tabulator-field] { cursor:pointer; }
        .vb-card .card-body { padding:.6rem; }
        #veeqo-billing-table .tabulator-row:nth-child(even) { background:#f8fafc; }
        #veeqo-billing-table .tabulator-row:hover { background:#e8f0fe !important; }
        #veeqo-billing-table .vb-ship-alert { color:#dc3545; margin-left:3px; font-size:11px; }
        #vbZoneMenu .vb-zone-opt { display:flex; align-items:center; gap:.5rem; margin:0 0 .25rem; padding:.1rem .2rem; cursor:pointer; text-transform:none; font-size:.82rem; font-weight:600; letter-spacing:0; color:#334155; }
        #vbZoneMenu .vb-zone-opt:hover { background:#f1f5f9; border-radius:4px; }
        #vbZoneMenu input.vb-zone-cb { width:16px !important; height:16px !important; min-width:16px; padding:0; margin:0; flex:none; cursor:pointer; }
        .vb-section { display:flex; align-items:center; gap:.6rem; margin:0 0 .5rem; padding:.35rem .6rem; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:10px; }
        .vb-section-title { font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.05em; color:#2c6ed5; white-space:nowrap; }
        .vb-badge.vb-carrier { cursor:pointer; background:#fff; }
        .vb-badge.vb-carrier:hover { border-color:#2c6ed5; }
        .vb-badge.vb-carrier.vb-active { background:#2c6ed5; border-color:#2c6ed5; }
        .vb-badge.vb-carrier.vb-active .vb-k, .vb-badge.vb-carrier.vb-active .vb-v { color:#fff; }
        .vb-dot { display:inline-block; width:12px; height:12px; border-radius:50%; cursor:pointer; vertical-align:middle; box-shadow:0 0 0 2px rgba(0,0,0,.06); }
        .vb-dot-red { background:#dc3545; }
        .vb-dot-green { background:#22c55e; }
        .vb-dot-grey { background:#cbd5e1; }
        #vbOrderPop { position:fixed; z-index:2100; display:none; align-items:center; gap:.4rem; background:#0f172a; color:#fff; border-radius:8px; padding:.3rem .45rem .3rem .6rem; font-size:12px; font-weight:600; box-shadow:0 6px 18px rgba(15,23,42,.3); }
        #vbOrderPop .vb-op-copy { border:0; background:rgba(255,255,255,.14); color:#fff; border-radius:6px; padding:.1rem .4rem; cursor:pointer; font-size:12px; }
        #vbOrderPop .vb-op-copy:hover { background:rgba(255,255,255,.28); }
        #vbOrderPop .vb-op-copy.copied { background:#22c55e; }
        #vbRaw { white-space:pre-wrap; word-break:break-word; font-family:ui-monospace,Consolas,monospace; font-size:12px; max-height:65vh; overflow:auto; }
    </style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.shared/page-title', [
        'page_title' => 'Shipping Received vs Spent',
        'sub_title' => 'Label Spent',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card vb-card">
                <div class="card-body">
                    <div class="vb-toprow">
                        <div class="vb-badges" id="vbBadges"></div>
                        <div class="vb-actions">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-primary" type="button" id="columnVisibilityDropdown" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Columns">
                                    <i class="fas fa-columns"></i>
                                </button>
                                <ul class="dropdown-menu" id="column-dropdown-menu" aria-labelledby="columnVisibilityDropdown"></ul>
                            </div>
                            <button type="button" class="btn btn-sm btn-primary" id="vbExport" title="Export page" aria-label="Export page"><i class="fas fa-download"></i></button>
                            <button type="button" class="btn btn-sm btn-success" id="vbSync"><i class="fas fa-sync"></i> Sync now</button>
                        </div>
                    </div>

                    <div class="vb-section">
                        <div class="vb-section-title">Carriers</div>
                        <div class="vb-badges" id="vbCarrierBadges"><span class="text-muted small">Loading…</span></div>
                    </div>

                    <div class="vb-toolbar">
                        <label>From <input type="date" id="vbFrom" class="form-control form-control-sm" style="width:125px;"></label>
                        <label>To <input type="date" id="vbTo" class="form-control form-control-sm" style="width:125px;"></label>
                        <label>Source
                            <select id="vbSource" class="form-select form-select-sm" style="width:110px;">
                                <option value="">All</option>
                                <option value="Veeqo">Veeqo</option>
                                <option value="Shopify">Shopify</option>
                                <option value="ShipStation">ShipStation</option>
                                <option value="GOFO">GOFO</option>
                                <option value="4Seller">4Seller</option>
                                <option value="GoShippo">GoShippo</option>
                            </select>
                        </label>
                        <div class="dropdown" id="vbZoneWrap">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="vbZoneBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" style="height:28px;font-size:.78rem;padding:.1rem .5rem;">Zone: All</button>
                            <div class="dropdown-menu p-2" id="vbZoneMenu" style="min-width:150px;">
                                <div class="d-flex justify-content-between mb-1">
                                    <a href="#" id="vbZoneAll" class="small">All</a>
                                    <a href="#" id="vbZoneClear" class="small text-danger">Clear</a>
                                </div>
                                @foreach (range(1, 9) as $z)
                                    <label class="vb-zone-opt"><input type="checkbox" class="vb-zone-cb" value="{{ $z }}"> Z{{ $z }}</label>
                                @endforeach
                                <label class="vb-zone-opt"><input type="checkbox" class="vb-zone-cb" value="none"> No zone</label>
                            </div>
                        </div>
                        <label>Shipped by <select id="vbShippedBy" class="form-select form-select-sm" style="width:120px;"><option value="">All</option></select></label>
                        <label>Carrier <select id="vbCarrier" class="form-select form-select-sm" style="width:90px;"><option value="">All</option></select></label>
                        <label>Channel <select id="vbChannel" class="form-select form-select-sm" style="width:100px;"><option value="">All</option></select></label>
                        <label>Tracking status <select id="vbStatus" class="form-select form-select-sm" style="width:105px;"><option value="">All</option></select></label>
                        <label>Label
                            <select id="vbLabel" class="form-select form-select-sm" style="width:150px;">
                                <option value="" selected>All shipments</option>
                                <option value="with">With a label cost</option>
                                <option value="without">No label cost</option>
                            </select>
                        </label>
                        <label style="min-width:160px;flex:1;">Search
                            <input type="search" id="vbSearch" class="form-control form-control-sm" placeholder="Order, tracking, SKU, channel, service…">
                        </label>
                    </div>

                    <div id="vbLoadError" class="alert alert-danger py-1 px-2 mb-2" style="display:none;font-size:.8rem;"></div>
                    <div id="veeqo-billing-table"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="vbOrderPop"><span class="vb-op-num"></span><button type="button" class="vb-op-copy" title="Copy order number"><i class="fas fa-copy"></i></button></div>

    <div class="modal fade" id="vbRawModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="vbRawTitle">Shipment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body"><div id="vbRaw"></div></div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const COL_KEY = 'veeqo_billing_hidden_cols_v1';
            let table = null;
            let rawModal = null;
            let chargeIds = @json($chargeIds ?? []);
            let summaryFresh = false; // set after a sync so the badges skip the 1-minute cache

            function esc(s) {
                return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function money(v) {
                if (v === null || v === undefined || v === '') return '';
                const n = Number(v);
                if (isNaN(n)) return esc(v);
                const abs = Math.abs(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                return (n < 0 ? '-$' : '$') + abs;
            }
            function moneyWhole(v) {
                const n = Number(v);
                if (isNaN(n)) return money(v);
                const rounded = Math.round(n);
                const abs = Math.abs(rounded).toLocaleString();
                return (rounded < 0 ? '-$' : '$') + abs;
            }
            function moneyCell(cell) { return money(cell.getValue()); }
            function shipRecdCell(cell) {
                const html = money(cell.getValue());
                if (!html) return '';
                const data = cell.getRow().getData();
                const tip = data.ship_recd_tip ? ' title="' + esc(data.ship_recd_tip) + '"' : '';
                let out = '<span' + tip + '>' + html + '</span>';
                if (data.ship_short) {
                    out += ' <i class="fas fa-exclamation-triangle vb-ship-alert" title="Ship 2B Recd is less than Ship Spent"></i>';
                }
                return out;
            }
            function signedMoneyCell(cell) {
                const v = cell.getValue();
                if (v === null || v === undefined || v === '') return '';
                const n = Number(v);
                if (isNaN(n)) return esc(v);
                const color = n < 0 ? '#b91c1c' : (n > 0 ? '#15803d' : '#64748b');
                return '<span style="color:' + color + ';font-weight:700;">' + money(n) + '</span>';
            }
            function boolCell(cell) {
                const v = cell.getValue();
                if (v === null || v === undefined) return '';
                return v ? '<i class="fas fa-check text-success"></i>' : '<i class="fas fa-times text-muted"></i>';
            }
            function label(id) {
                const words = id.toLowerCase().replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()).split(' ').filter(Boolean);
                if (words.length < 2) return words.join(' ');
                return words.slice(0, -1).join(' ') + '<br>' + words[words.length - 1];
            }
            function params() {
                return {
                    from: document.getElementById('vbFrom').value,
                    to: document.getElementById('vbTo').value,
                    source: document.getElementById('vbSource').value,
                    carrier: document.getElementById('vbCarrier').value,
                    shipped_by: document.getElementById('vbShippedBy').value,
                    channel: document.getElementById('vbChannel').value,
                    status: document.getElementById('vbStatus').value,
                    label: document.getElementById('vbLabel').value,
                    search: document.getElementById('vbSearch').value.trim(),
                    zones: Array.prototype.map.call(document.querySelectorAll('.vb-zone-cb:checked'), function (cb) { return cb.value; }).join(','),
                };
            }
            function qs(obj) {
                return Object.keys(obj).filter(k => obj[k] !== '').map(k => encodeURIComponent(k) + '=' + encodeURIComponent(obj[k])).join('&');
            }
            function headerFilters() {
                if (!table || typeof table.getHeaderFilters !== 'function') return [];
                return table.getHeaderFilters().filter(function (f) {
                    return f && f.field && f.value !== '' && f.value != null;
                });
            }
            function summaryQuery() {
                const parts = qs(params()).split('&').filter(Boolean);
                headerFilters().forEach(function (f, i) {
                    parts.push('filter[' + i + '][field]=' + encodeURIComponent(f.field));
                    parts.push('filter[' + i + '][value]=' + encodeURIComponent(f.value));
                });
                return parts.join('&');
            }

            function col(title, field, extra) {
                return Object.assign({ title: title, field: field, headerFilter: false, minWidth: 90 }, extra || {});
            }
            function moneyCol(title, field) {
                return col(title, field, { hozAlign: 'right', formatter: moneyCell, headerFilter: false, minWidth: 90 });
            }
            function boolCol(title, field) {
                return col(title, field, { hozAlign: 'center', formatter: boolCell, headerFilter: false, minWidth: 70 });
            }

            function columns() {
                const charges = chargeIds.map(id => moneyCol(label(id), 'charge_' + id));
                return [
                    {
                        title: '', field: '_view', width: 44, headerSort: false, hozAlign: 'center', frozen: true,
                        formatter: () => '<button type="button" class="btn btn-sm btn-outline-info py-0 px-1" title="All Veeqo fields"><i class="fas fa-eye"></i></button>',
                        cellClick: (e, cell) => openRaw(cell.getRow().getData()),
                    },
                    col('Shipped<br>(label)', 'shipment_created_at', {
                        frozen: true, width: 70, minWidth: 70,
                        formatter: function (cell) {
                            const v = cell.getValue();
                            const m = String(v == null ? '' : v).match(/^(\d{4})-(\d{2})-(\d{2})/);
                            if (!m) return esc(v);
                            const mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][Number(m[2]) - 1];
                            return '<span title="' + esc(v) + '">' + Number(m[3]) + ' ' + mon + '</span>';
                        },
                    }),
                    col('Shipped<br>By', 'shipped_by', {
                        frozen: true, minWidth: 44, // frozen so it stays beside the date
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined || String(v).trim() === '') return '';
                            const name = String(v).trim();
                            // Initials of the first two words: Shreya Maity -> SM, Puspendu N... -> PN
                            let initials = name.split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0).toUpperCase(); }).join('');
                            if (/^pu(s|sh)pendu/i.test(name)) initials = 'PN';
                            else if (/^shreya/i.test(name)) initials = 'SM';
                            return '<span title="' + esc(name) + '">' + esc(initials) + '</span>';
                        },
                    }),
                    col('Order<br>#', 'order_number', {
                        frozen: true, minWidth: 64,
                        // Dot only: red = Ship 2B Recd is below Ship spent, green = covered, grey = no Ship 2B Recd price.
                        // The order number shows on hover (with a copy button).
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined || v === '') return '';
                            const d = cell.getRow().getData();
                            const cls = d.ship_short ? 'vb-dot-red' : (d.ship_recd !== null && d.ship_recd !== undefined && d.ship_recd !== '' ? 'vb-dot-green' : 'vb-dot-grey');
                            return '<span class="vb-dot ' + cls + '" data-order="' + esc(v) + '"></span>';
                        },
                    }),
                    col('Source', 'label_source', {
                        minWidth: 100,
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined || v === '') return '';
                            const abbr = { veeqo: 'V', shopify: 'S', goshippo: 'GS' }[String(v).trim().toLowerCase()];
                            return abbr ? '<span title="' + esc(v) + '">' + abbr + '</span>' : esc(v);
                        },
                        headerTooltip: 'Where the label was bought: Veeqo, Shopify, ShipStation, GOFO, 4Seller, or GoShippo.' }),
                    col('SKU', 'sku', { minWidth: 140, headerTooltip: 'SKU on the order.' }),
                    col('QTY', 'qty', { hozAlign: 'right', headerFilter: false, minWidth: 70, headerTooltip: 'Quantity on the order.' }),
                    col('ACT<br>wt', 'act_wt', { hozAlign: 'right', headerFilter: false, headerSort: false, minWidth: 80, headerTooltip: 'Actual weight (lb) of the SKU from Shipping Master.' }),
                    col('Decl<br>wt', 'decl_wt', { hozAlign: 'right', headerFilter: false, headerSort: false, minWidth: 80, headerTooltip: 'Declared weight (lb) of the SKU from Shipping Master.' }),
                    col('Total<br>Weight', 'total_weight', { hozAlign: 'right', headerFilter: false, minWidth: 110, headerTooltip: 'Qty × ACT wt, added across every SKU on the order.' }),
                    col('Cust<br>Pin', 'cust_pin', { minWidth: 90, headerTooltip: 'Customer postal code.' }),
                    col('Zone', 'zone', {
                        minWidth: 50,
                        formatter: function (cell) {
                            const v = cell.getValue();
                            if (v === null || v === undefined || v === '') return '';
                            const s = String(v).trim();
                            const m = s.match(/^zone\s*(\d+)$/i);
                            return m ? '<span title="' + esc(s) + '">Z' + m[1] + '</span>' : esc(s);
                        }, headerTooltip: 'Zone 1 to 9 by distance from pin 43311 to the customer pin. Zone 9 is AK, HI, and US territories.' }),
                    col('Ship 2B<br>Recd', 'ship_recd', {
                        hozAlign: 'right', formatter: shipRecdCell, headerFilter: false, minWidth: 130,
                        headerTooltip: 'Shipping Master ship rate for Total Weight. Red triangle when this is less than Ship Spent.',
                    }),
                    moneyCol('Ship<br>spent', 'total_cost'),
                    col('Buyer<br>paid', 'order_delivery_cost', {
                        hozAlign: 'right', formatter: moneyCell, headerFilter: false, minWidth: 100,
                        headerTooltip: 'Shipping the buyer paid on this order.',
                    }),
                    col('T<br>RECD', 't_recd', {
                        hozAlign: 'right', headerFilter: false, headerSort: false, minWidth: 90,
                        headerTooltip: 'Total received = Buyer paid + Ship 2B Recd.',
                        formatter: function (cell) {
                            const d = cell.getRow().getData();
                            const has = function (v) { return v !== null && v !== undefined && v !== '' && !isNaN(Number(v)); };
                            if (!has(d.order_delivery_cost) && !has(d.ship_recd)) return '';
                            const total = (has(d.order_delivery_cost) ? Number(d.order_delivery_cost) : 0) + (has(d.ship_recd) ? Number(d.ship_recd) : 0);
                            return '<span style="font-weight:700;color:#0f766e;">' + money(Math.round(total * 100) / 100) + '</span>';
                        },
                    }),
                    col('Diff', 'ship_diff', {
                        hozAlign: 'right', formatter: signedMoneyCell, headerFilter: false, minWidth: 90,
                        headerTooltip: 'Ship 2B Recd minus Ship spent. For Expedited orders it is T RECD (Buyer paid + Ship 2B Recd) minus Ship spent. Green means more received than spent.',
                    }),
                    col('Delivery<br>Method', 'delivery_method', { minWidth: 110 }),
                    moneyCol('Label<br>Cost', 'label_cost'),
                    moneyCol('Surcharges', 'surcharge_total'),
                    moneyCol('Carrier<br>Fees', 'carrier_fee_total'),
                    ...charges,
                    col('Carrier', 'sub_carrier_id'),
                    col('Service', 'service_name', { minWidth: 180 }),
                    col('Short<br>Service', 'short_service_name'),
                    col('Service<br>Carrier', 'service_carrier_name'),
                    col('Service<br>Type', 'service_type'),
                    col('Carrier<br>Account', 'carrier_name'),
                    col('Carrier<br>Slug', 'carrier_slug'),
                    col('Provider', 'provider_type'),
                    col('Carrier ID', 'carrier_id'),
                    col('Tracking<br>#', 'tracking_number', { minWidth: 180 }),
                    col('Tracking<br>Status', 'tracking_status'),
                    boolCol('Billed', 'tracking_billed'),
                    boolCol('Cancelled', 'tracking_cancelled'),
                    boolCol('Used', 'tracking_used'),
                    col('In<br>Transit', 'in_transit_at', { minWidth: 130 }),
                    col('Delivered', 'delivered_at', { minWidth: 130 }),
                    col('Cancelled<br>At', 'cancelled_at', { minWidth: 130 }),
                    col('Returned<br>At', 'returned_to_sender_at', { minWidth: 130 }),
                    col('Shipment<br>Wt', 'shipment_weight', { hozAlign: 'right', headerFilter: false }),
                    col('Allocation<br>Wt', 'allocation_weight', { hozAlign: 'right', headerFilter: false }),
                    col('Wt<br>Unit', 'weight_unit', { minWidth: 60 }),
                    boolCol('Return<br>Label', 'has_return_label'),
                    col('Outbound<br>Date', 'outbound_shipment_date', { minWidth: 130 }),
                    col('Channel', 'channel_name'),
                    col('Channel<br>Type', 'channel_type'),
                    col('Order<br>Status', 'order_status'),
                    col('Order<br>Created', 'order_created_at', { minWidth: 130 }),
                    col('Order<br>Shipped', 'order_shipped_at', { minWidth: 130 }),
                    moneyCol('Order<br>Total', 'order_total_price'),
                    moneyCol('Order<br>Subtotal', 'order_subtotal_price'),
                    col('Line<br>Items', 'line_item_count', { hozAlign: 'right', headerFilter: false, minWidth: 70 }),
                ].map(function (c) {
                    // Hidden columns are applied in the definition (not hide() after build) so the frozen
                    // left columns measure their header and body together.
                    if (c.field && c.field !== '_view' && (savedColumnVisibility || {})[c.field] === false) c.visible = false;
                    // Vertical headers read on one line, so the manual line breaks become spaces.
                    if (typeof c.title === 'string') c.title = c.title.replace(/<br\s*\/?>/gi, ' ');
                    // Auto-fit: each column is as wide as its data (nothing cut off); when the columns
                    // are narrower than the screen the table stretches to fill it.
                    if (c.field && c.field !== '_view') {
                        c.minWidth = 40;
                        delete c.width;
                    }
                    return c;
                });
            }

            /* ---- Columns box (same as /amazon-tabulator-view) ----
               Unticking a column hides it and saves it at once (channel_tabulator_column_settings, per user).
               Headers keep this page's names; column names are exactly the table's own titles. */
            const COLUMN_VISIBILITY_URL = '/tabulator-column-visibility';
            const COLUMN_VISIBILITY_CHANNEL = 'veeqo_billing_user_{{ auth()->id() ?? 'guest' }}';
            let savedColumnVisibility = null;
            let savedColumnVisibilityPromise = null;

            // Headers in the box (names as before). Fields not listed (and charge_* columns) are placed by rule below.
            const PICKER_GROUPS = [
                ['Basic', ['shipment_created_at', 'order_number', 'label_source', 'sku', 'qty', 'act_wt', 'decl_wt', 'total_weight', 'cust_pin', 'zone',
                    'channel_name', 'channel_type',
                    'order_status', 'line_item_count', 'shipped_by', 'order_created_at', 'order_shipped_at',
                    'outbound_shipment_date', 'delivery_method']],
                ['Money', ['ship_recd', 'total_cost', 'ship_diff', 'order_delivery_cost', 't_recd', 'label_cost', 'surcharge_total',
                    'carrier_fee_total', 'order_total_price', 'order_subtotal_price']],
                ['Carrier & Tracking', ['sub_carrier_id', 'service_name', 'short_service_name', 'service_carrier_name',
                    'service_type', 'carrier_name', 'carrier_slug', 'provider_type', 'carrier_id', 'tracking_number',
                    'tracking_status', 'tracking_billed', 'tracking_cancelled', 'tracking_used', 'in_transit_at',
                    'delivered_at', 'cancelled_at', 'returned_to_sender_at', 'shipment_weight', 'allocation_weight',
                    'weight_unit', 'has_return_label']],
                ['Other', []],
            ];

            const COLUMN_GROUP_KEYS = ['basic', 'money', 'carrier', 'other'];
            function columnGroupKey(field) {
                if (String(field).indexOf('charge_') === 0) return 'money'; // per-charge amounts sit with Money
                for (let i = 0; i < PICKER_GROUPS.length - 1; i++) {
                    if (PICKER_GROUPS[i][1].indexOf(field) !== -1) return COLUMN_GROUP_KEYS[i];
                }
                return 'other';
            }

            function fetchColumnVisibility() {
                if (savedColumnVisibilityPromise) return savedColumnVisibilityPromise;
                savedColumnVisibilityPromise = fetch(COLUMN_VISIBILITY_URL + '?channel=' + encodeURIComponent(COLUMN_VISIBILITY_CHANNEL), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' }
                    })
                    .then(function (r) { return r.json(); })
                    .then(function (map) {
                        savedColumnVisibility = (map && typeof map === 'object' && !Array.isArray(map)) ? map : {};
                        if (!Object.keys(savedColumnVisibility).length) {
                            // First time on the server: keep what this browser had hidden before.
                            try {
                                (JSON.parse(localStorage.getItem(COL_KEY) || '[]') || []).forEach(function (f) { savedColumnVisibility[f] = false; });
                            } catch (_) {}
                        }
                        return savedColumnVisibility;
                    })
                    .catch(function () {
                        savedColumnVisibility = {};
                        return savedColumnVisibility;
                    });
                return savedColumnVisibilityPromise;
            }

            function saveColumnVisibility() {
                const visibility = Object.assign({}, savedColumnVisibility || {});
                if (table) {
                    table.getColumns().forEach(function (c) {
                        const field = c.getDefinition().field;
                        if (field && field !== '_view') visibility[field] = c.isVisible();
                    });
                }
                savedColumnVisibility = visibility;
                return fetch(COLUMN_VISIBILITY_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                    body: JSON.stringify({ channel: COLUMN_VISIBILITY_CHANNEL, visibility: visibility }),
                }).then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json().catch(function () { return {}; });
                });
            }

            let columnVisibilitySaveTimer = null;
            function columnSaveFailed(err) { console.error('Failed to save column settings.', err); }
            function queueColumnVisibilitySave() {
                if (table) table.redraw(true); // re-measure header + frozen columns
                clearTimeout(columnVisibilitySaveTimer);
                columnVisibilitySaveTimer = setTimeout(function () { saveColumnVisibility().catch(columnSaveFailed); }, 300);
            }

            @include('partials.tabulator-column-box-js')

            const columnBox = createTabulatorColumnBox({
                getTable: function () { return table; },
                menuId: 'column-dropdown-menu',
                toggleId: 'columnVisibilityDropdown',
                channel: COLUMN_VISIBILITY_CHANNEL,
                storageKey: COLUMN_VISIBILITY_CHANNEL,
                baseGroups: PICKER_GROUPS.map(function (g, i) { return { key: COLUMN_GROUP_KEYS[i], label: g[0] }; }),
                classify: columnGroupKey,
                isExcluded: function (field) { return field === '_view'; },
                noOrder: true,
                onVisibilityChange: queueColumnVisibilitySave,
                saveVisibilityNow: function () {
                    clearTimeout(columnVisibilitySaveTimer);
                    saveColumnVisibility().catch(columnSaveFailed);
                }
            });

            /* ---- Ascending / descending buttons in every sortable header ---- */
            function showLoadError(msg) {
                const el = document.getElementById('vbLoadError');
                if (!el) return;
                el.textContent = msg;
                el.style.display = msg ? 'block' : 'none';
            }
            function markSort() {
                if (!table) return;
                const s = (table.getSorters && table.getSorters()) || [];
                const cur = s.length ? s[0] : null;
                table.getColumns().forEach(function (c) {
                    const el = c.getElement();
                    if (!el) return;
                    const f = c.getField();
                    el.querySelectorAll('.vb-sort-btn').forEach(function (b) {
                        b.classList.toggle('active', !!cur && cur.field === f && cur.dir === b.getAttribute('data-dir'));
                    });
                });
            }
            function addSortButtons() {
                if (!table) return;
                table.getColumns().forEach(function (c) {
                    const def = c.getDefinition();
                    const f = def.field;
                    if (!f || f === '_view' || def.headerSort === false) return;
                    const el = c.getElement();
                    if (!el || el.querySelector('.vb-sort-btns')) return;
                    const holder = el.querySelector('.tabulator-col-content');
                    if (!holder) return;
                    const box = document.createElement('div');
                    box.className = 'vb-sort-btns';
                    [['asc', '▲', 'Sort ascending'], ['desc', '▼', 'Sort descending']].forEach(function (d) {
                        const b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'vb-sort-btn';
                        b.setAttribute('data-dir', d[0]);
                        b.title = d[2];
                        b.textContent = d[1];
                        b.addEventListener('click', function (e) {
                            e.stopPropagation();
                            e.preventDefault();
                            const s = table.getSorters() || [];
                            if (s.length && s[0].field === f && s[0].dir === d[0]) {
                                table.clearSort(); // clicking the active arrow again removes the sort
                            } else {
                                table.setSort(f, d[0]);
                            }
                            markSort();
                        });
                        box.appendChild(b);
                    });
                    holder.appendChild(box);
                });
                markSort();
            }

            function buildTable() {
                if (table) table.destroy();
                table = new Tabulator('#veeqo-billing-table', {
                    layout: 'fitDataStretch',
                    responsiveLayout: false,
                    height: 'calc(100vh - 250px)',
                    placeholder: 'No Veeqo shipments for these filters yet.',
                    pagination: true,
                    paginationMode: 'remote',
                    paginationSize: 100,
                    paginationSizeSelector: [50, 100, 250, 500, 1000],
                    paginationCounter: 'rows',
                    sortMode: 'remote',
                    filterMode: 'remote',
                    ajaxURL: '{{ route('veeqo.billing.data') }}',
                    ajaxParams: params,
                    ajaxResponse: function (url, p, response) {
                        return response;
                    },
                    columns: columns(),
                });
                table.on('tableBuilt', function () {
                    columnBox.build();
                    addSortButtons();
                    table.redraw(true);
                });
                table.on('renderComplete', addSortButtons);
                table.on('dataLoading', function () { markSort(); showLoadError(''); });
                table.on('dataLoadError', function (err) {
                    console.error('Veeqo billing data failed', err);
                    showLoadError('Could not load the table' + (err && err.status ? ' (HTTP ' + err.status + ')' : '') + '. Try another sort or filter, or reload the page.');
                });
                if (!window.__vbResizeBound) {
                    window.__vbResizeBound = true;
                    let vbResizeTimer = null;
                    window.addEventListener('resize', function () {
                        clearTimeout(vbResizeTimer);
                        vbResizeTimer = setTimeout(function () { if (table) table.redraw(true); }, 150);
                    });
                }
                table.on('dataLoaded', function () {
                    if (summaryQuery() !== summaryFilterKey) loadSummary(false);
                });
            }

            function setOptions(id, values) {
                const sel = document.getElementById(id);
                const current = sel.value;
                sel.innerHTML = '<option value="">All</option>' + (values || []).map(v => '<option value="' + esc(v) + '">' + esc(v) + '</option>').join('');
                sel.value = current;
            }

            function badge(k, v, cls, title) {
                return '<div class="vb-badge ' + (cls || '') + '"' + (title ? ' title="' + esc(title) + '"' : '') + '><div class="vb-k">' + esc(k) + '</div><div class="vb-v">' + v + '</div></div>';
            }

            async function loadShipRecdTotal(query) {
                try {
                    const res = await fetch('{{ route('veeqo.billing.ship-recd-total') }}?' + query, { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    if (query !== summaryFilterKey) return; // a newer filter is already loading
                    const el = document.getElementById('vbRecdVal');
                    if (!el) return;
                    const pending = Number(json.pending || 0);
                    const approx = pending > 0 ? '~' : ''; // still calculating in the background: total is partial
                    el.textContent = approx + moneyWhole(Number(json.ship_recd_total || 0)).replace(/<[^>]*>/g, '');
                    if (pending > 0) {
                        setTimeout(function () { if (query === summaryFilterKey) loadShipRecdTotal(query); }, 15000);
                    }
                    // T Recd badge = Buyer paid + Ship 2B Recd
                    const tEl = document.getElementById('vbTRecdVal');
                    if (tEl) tEl.textContent = approx + moneyWhole(lastBuyerPaid + Number(json.ship_recd_total || 0)).replace(/<[^>]*>/g, '');
                    // Diff badge = Ship 2B Recd - Ship spent
                    const diffEl = document.getElementById('vbDiffVal');
                    if (diffEl) {
                        // Diff = Ship 2B Recd - Ship spent; Expedited orders also count Buyer paid (T RECD - Ship spent).
                        // Only shipments that have a Ship spent (a label bought) are compared, same as the Diff column.
                        const d = Number(json.ship_diff_total || 0);
                        diffEl.textContent = approx + moneyWhole(d).replace(/<[^>]*>/g, '');
                        const diffBadge = diffEl.closest('.vb-badge');
                        if (diffBadge) {
                            diffBadge.classList.toggle('vb-loss', d < 0);
                            diffBadge.classList.toggle('vb-money', d >= 0);
                        }
                    }
                    const badgeEl = el.closest('.vb-badge');
                    if (badgeEl) {
                        badgeEl.title = (pending > 0 ? 'Still calculating ' + pending.toLocaleString() + ' shipments in the background, so this total is partial (~) and refreshes by itself. ' : '') +
                            'Total of the Ship 2B Recd column for every row these filters match. ' +
                            Number(json.priced || 0).toLocaleString() + ' of ' + Number(json.rows || 0).toLocaleString() +
                            ' shipments have a price (the rest have no ACT wt). ' + Number(json.short || 0).toLocaleString() + ' are below Ship spent.';
                    }
                } catch (e) {
                    const el = document.getElementById('vbRecdVal');
                    if (el) el.textContent = 'n/a';
                    const diffEl = document.getElementById('vbDiffVal');
                    if (diffEl) diffEl.textContent = 'n/a';
                    const tEl2 = document.getElementById('vbTRecdVal');
                    if (tEl2) tEl2.textContent = 'n/a';
                }
            }

            let summaryFilterKey = '';
            let lastShipSpent = 0;
            let lastBuyerPaid = 0;
            async function loadSummary(rebuildIfChargesChange) {
                const query = summaryQuery();
                summaryFilterKey = query;
                const fresh = summaryFresh ? '&fresh=1' : '';
                summaryFresh = false;
                const res = await fetch('{{ route('veeqo.billing.summary') }}?' + query + fresh, { headers: { Accept: 'application/json' } });
                const json = await res.json();
                const t = json.totals || {};
                const received = Number(t.ship_received || 0);
                const spent = Number(t.total_cost || 0);
                lastShipSpent = spent;
                lastBuyerPaid = received;
                document.getElementById('vbBadges').innerHTML =
                    badge('Shipments', Number(t.shipments || 0).toLocaleString()) +
                    badge('Orders', Number(t.orders || 0).toLocaleString()) +
                    badge('Labels', Number(t.labelled || 0).toLocaleString()) +
                    badge('Buyer paid', moneyWhole(received), 'vb-money', 'Shipping the buyer paid. Counted once per order, even when the order has more than one label.') +
                    badge('Ship 2B Recd', '<span id="vbRecdVal">…</span>', 'vb-money', 'Total of the Ship 2B Recd column for every row these filters match.') +
                    badge('T Recd', '<span id="vbTRecdVal">…</span>', 'vb-money', 'Buyer paid + Ship 2B Recd.') +
                    badge('Ship spent', moneyWhole(spent), 'vb-money', 'Label cost plus carrier fees (total billed).') +
                    badge('Diff', '<span id="vbDiffVal">…</span>', 'vb-money', 'Ship 2B Recd minus Ship spent, only for shipments that have a Ship spent (a label bought). Expedited orders use T RECD (Buyer paid + Ship 2B Recd).') +
                    badge('Label cost', moneyWhole(t.label_cost || 0), 'vb-money') +
                    badge('Surcharges', moneyWhole(t.surcharge_total || 0), 'vb-money') +
                    badge('Carrier fees', moneyWhole(t.carrier_fee_total || 0), 'vb-money');

                loadShipRecdTotal(summaryFilterKey);

                // Carrier section: one badge per carrier with its shipment count; click one to filter by it.
                const picked = document.getElementById('vbCarrier').value;
                const carriers = json.carrier_counts || [];
                document.getElementById('vbCarrierBadges').innerHTML = carriers.length
                    ? carriers.map(function (c) {
                        return '<div class="vb-badge vb-carrier' + (picked === c.carrier ? ' vb-active' : '') + '" data-carrier="' + esc(c.carrier) + '" title="Click to filter by ' + esc(c.carrier) + '">' +
                            '<div class="vb-k">' + esc(c.carrier) + '</div><div class="vb-v">' + Number(c.count).toLocaleString() + '</div></div>';
                    }).join('')
                    : '<span class="text-muted small">No shipments for these filters.</span>';

                const f = json.filters || {};
                setOptions('vbCarrier', f.carriers);
                setOptions('vbChannel', f.channels);
                setOptions('vbStatus', f.statuses);
                setOptions('vbShippedBy', f.shipped_by);

                const s = json.sync || {};
                let info = Number(s.rows || 0).toLocaleString() + ' shipments stored';
                if (s.last_incremental_at) info += ' · last sync ' + String(s.last_incremental_at).replace('T', ' ').slice(0, 16);
                if (s.running) info += ' · 1-year backfill in progress (next Veeqo page ' + s.page + ')';
                document.getElementById('vbSync').title = info;

                const ids = json.charge_ids || [];
                if (rebuildIfChargesChange && ids.join(',') !== chargeIds.join(',')) {
                    chargeIds = ids;
                    buildTable();
                }
                return json;
            }

            function refresh() {
                if (table) table.setData();
                loadSummary(true);
            }

            async function openRaw(row) {
                document.getElementById('vbRawTitle').textContent = 'Shipment ' + row.shipment_id + ' · ' + (row.order_number || '');
                document.getElementById('vbRaw').textContent = 'Loading…';
                rawModal.show();
                try {
                    const res = await fetch('/veeqo-billing/shipment/' + encodeURIComponent(row.shipment_id), { headers: { Accept: 'application/json' } });
                    const json = await res.json();
                    document.getElementById('vbRaw').textContent = JSON.stringify(json.shipment || json, null, 2);
                } catch (e) {
                    document.getElementById('vbRaw').textContent = 'Could not load shipment.';
                }
            }

            // Auto sync: ask the server to start a background sync (it decides if one is due),
            // then wait for "last sync" to move and reload the table quietly.
            let lastSyncSeen = null;
            async function autoSync() {
                try {
                    const res = await fetch('{{ route('veeqo.billing.auto-sync') }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                    });
                    const json = await res.json();
                    lastSyncSeen = json.last_incremental_at || null;
                    if (!json.started) return;
                    for (let i = 0; i < 24; i++) {
                        await new Promise(r => setTimeout(r, 10000));
                        const s = await (await fetch('{{ route('veeqo.billing.summary') }}?' + qs(params()), { headers: { Accept: 'application/json' } })).json();
                        const now = (s.sync || {}).last_incremental_at || null;
                        if (now && now !== lastSyncSeen) {
                            summaryFresh = true;
                            refresh();
                            return;
                        }
                    }
                } catch (e) { /* silent; the scheduler still syncs hourly */ }
            }

            async function syncNow(btn) {
                btn.disabled = true;
                const html = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Syncing…';
                try {
                    const res = await fetch('{{ route('veeqo.billing.sync') }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
                    });
                    const json = await res.json();
                    alert(json.message || (res.ok ? 'Sync finished.' : 'Sync failed.'));
                    summaryFresh = true;
                    refresh();
                } catch (e) {
                    alert('Sync failed: ' + e.message);
                } finally {
                    btn.disabled = false;
                    btn.innerHTML = html;
                }
            }

            /* ---- Order number hover bubble with copy ---- */
            const pop = document.getElementById('vbOrderPop');
            const popNum = pop.querySelector('.vb-op-num');
            const popCopy = pop.querySelector('.vb-op-copy');
            let popHideTimer = null;
            function showPop(dot) {
                clearTimeout(popHideTimer);
                popNum.textContent = dot.getAttribute('data-order') || '';
                popCopy.classList.remove('copied');
                popCopy.innerHTML = '<i class="fas fa-copy"></i>';
                pop.style.display = 'flex';
                const r = dot.getBoundingClientRect();
                const w = pop.offsetWidth;
                const left = Math.min(Math.max(4, r.left + r.width / 2 - w / 2), window.innerWidth - w - 4);
                pop.style.left = left + 'px';
                pop.style.top = (r.bottom + 6) + 'px';
            }
            function hidePopSoon() {
                clearTimeout(popHideTimer);
                popHideTimer = setTimeout(function () { pop.style.display = 'none'; }, 250);
            }
            function copyText(text) {
                if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
                return new Promise(function (resolve, reject) {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); }
                    document.body.removeChild(ta);
                });
            }
            function doCopy() {
                copyText(popNum.textContent).then(function () {
                    popCopy.classList.add('copied');
                    popCopy.innerHTML = '<i class="fas fa-check"></i>';
                }).catch(function () { alert('Could not copy. Order number: ' + popNum.textContent); });
            }
            popCopy.addEventListener('click', doCopy);
            pop.addEventListener('mouseenter', function () { clearTimeout(popHideTimer); });
            pop.addEventListener('mouseleave', hidePopSoon);
            document.addEventListener('mouseover', function (e) {
                const dot = e.target.closest && e.target.closest('.vb-dot');
                if (dot) showPop(dot);
            });
            document.addEventListener('mouseout', function (e) {
                if (e.target.closest && e.target.closest('.vb-dot')) hidePopSoon();
            });
            document.addEventListener('click', function (e) {
                const dot = e.target.closest && e.target.closest('.vb-dot');
                if (dot) { showPop(dot); doCopy(); } // clicking the dot copies too
            });
            document.addEventListener('scroll', function () { pop.style.display = 'none'; }, true);

            document.addEventListener('DOMContentLoaded', function () {
                rawModal = new bootstrap.Modal(document.getElementById('vbRawModal'));
                const today = new Date();
                const from = new Date();
                from.setDate(today.getDate() - 30);
                const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                document.getElementById('vbFrom').value = iso(from);
                document.getElementById('vbTo').value = iso(today);

                ['vbFrom', 'vbTo', 'vbSource', 'vbShippedBy', 'vbCarrier', 'vbChannel', 'vbStatus', 'vbLabel'].forEach(id => document.getElementById(id).addEventListener('change', refresh));
                let timer = null;
                document.getElementById('vbSearch').addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(refresh, 350);
                });
                // Zone multi-select (a slow lookup, so changes are applied after a short pause)
                let zoneTimer = null;
                function zoneChanged() {
                    const picked = Array.prototype.map.call(document.querySelectorAll('.vb-zone-cb:checked'), function (cb) {
                        return cb.value === 'none' ? 'No zone' : 'Z' + cb.value;
                    });
                    const btn = document.getElementById('vbZoneBtn');
                    btn.textContent = picked.length ? 'Zone: ' + (picked.length > 3 ? picked.length + ' selected' : picked.join(', ')) : 'Zone: All';
                    btn.classList.toggle('btn-primary', picked.length > 0);
                    btn.classList.toggle('btn-outline-secondary', picked.length === 0);
                    clearTimeout(zoneTimer);
                    zoneTimer = setTimeout(refresh, 400);
                }
                document.querySelectorAll('.vb-zone-cb').forEach(function (cb) { cb.addEventListener('change', zoneChanged); });
                document.getElementById('vbZoneAll').addEventListener('click', function (e) {
                    e.preventDefault();
                    document.querySelectorAll('.vb-zone-cb').forEach(function (cb) { cb.checked = cb.value !== 'none'; });
                    zoneChanged();
                });
                document.getElementById('vbZoneClear').addEventListener('click', function (e) {
                    e.preventDefault();
                    document.querySelectorAll('.vb-zone-cb').forEach(function (cb) { cb.checked = false; });
                    zoneChanged();
                });
                document.getElementById('vbCarrierBadges').addEventListener('click', function (e) {
                    const b = e.target.closest('.vb-carrier');
                    if (!b) return;
                    const sel = document.getElementById('vbCarrier');
                    const name = b.getAttribute('data-carrier');
                    const unknown = name === 'Unknown';
                    if (unknown) return; // blank carriers cannot be filtered
                    sel.value = sel.value === name ? '' : name; // click again to clear
                    refresh();
                });
                document.getElementById('vbSync').addEventListener('click', function () { syncNow(this); });
                document.getElementById('vbExport').addEventListener('click', function () {
                    if (table) table.download('csv', 'veeqo_billing_page.csv');
                });

                // Saved column visibility is loaded first so hidden columns are part of the first table build.
                // The table starts loading at once (charge columns come with the page); the badges load in parallel.
                fetchColumnVisibility().then(buildTable).catch(buildTable);
                loadSummary(true).catch(function (e) { console.error('Summary failed', e); });

                autoSync();
                setInterval(function () { if (!document.hidden) autoSync(); }, 5 * 60 * 1000);
            });
        })();
    </script>
@endsection
