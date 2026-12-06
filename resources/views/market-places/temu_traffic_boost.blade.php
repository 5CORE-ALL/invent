@extends('layouts.vertical', ['title' => 'Temu Traffic Boost', 'sidenav' => 'condensed'])

@section('css')
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .ttb-banner {
            background: #fff4f0;
            border: 1px solid #ffd7c2;
            border-radius: 8px;
            padding: 14px 16px 12px;
            margin-bottom: 10px;
        }
        .ttb-banner h4 {
            color: #e10600;
            font-weight: 800;
            font-size: 1.15rem;
            margin: 0 0 4px;
        }
        .ttb-banner p { margin: 0; color: #5c6570; font-size: 13px; }
        #ttb-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .4rem;
        }
        #ttb-toolbar .form-control,
        #ttb-toolbar .form-select {
            height: 32px;
            font-size: 12px;
        }
        #ttb-toolbar .ttb-amount { width: 110px; }
        #ttb-toolbar .ttb-search { width: 220px; }
        .ttb-label { font-size: 12px; font-weight: 700; color: #495057; }
        .ttb-btn {
            background: #ff7a00;
            border: none;
            color: #fff;
            font-weight: 700;
            font-size: 13px;
            border-radius: 6px;
            padding: 6px 14px;
        }
        .ttb-btn:hover { background: #e86e00; color: #fff; }
        .ttb-btn:disabled { opacity: .65; }
        .ttb-btn-ghost {
            background: #fff;
            border: 1px solid #ced4da;
            color: #343a40;
            font-weight: 600;
            font-size: 13px;
            border-radius: 6px;
            padding: 6px 12px;
        }
        .ttb-btn-ghost.active, .ttb-mode.active {
            border-color: #ff7a00;
            color: #e86e00;
            box-shadow: inset 0 0 0 1px #ff7a00;
        }
        #temu-traffic-boost-table .tabulator-header,
        #temu-traffic-boost-table .tabulator-header .tabulator-col {
            background: #f3f5f7 !important;
            color: #495057 !important;
        }
        #temu-traffic-boost-table .tabulator-header .tabulator-col .tabulator-col-title {
            white-space: normal;
            font-size: 12px;
        }
        #temu-traffic-boost-table .tabulator-cell {
            font-size: 12.5px;
            padding: 6px 8px !important;
        }
        .ttb-product { display: flex; gap: 8px; align-items: flex-start; }
        .ttb-product img {
            width: 46px; height: 46px; object-fit: cover; border-radius: 4px; background: #f1f3f5; flex: 0 0 auto;
        }
        .ttb-product .name { font-weight: 600; color: #212529; line-height: 1.25; }
        .ttb-product .meta { color: #6c757d; font-size: 11px; line-height: 1.35; }
        .ttb-badge {
            display: inline-block;
            background: #ff8a00;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            border-radius: 4px;
            padding: 1px 6px;
            margin-top: 2px;
        }
        .ttb-days { color: #6c757d; font-size: 11px; }
        .ttb-yes { color: #0a7a32; font-weight: 700; }
        .ttb-no { color: #868e96; }
        .ttb-money { font-weight: 700; color: #c2410c; }
        .ttb-foot { font-size: 12px; color: #6c757d; margin: 8px 2px 0; }
        .ttb-status { font-size: 12.5px; min-height: 18px; }
        .ttb-rule label { font-size: 13px; font-weight: 600; }
        .ttb-rule .form-text { font-size: 12px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Temu Traffic Boost',
        'sub_title' => 'Temu',
    ])

    <div class="row">
        <div class="col-12">
            <div class="ttb-banner">
                <h4 id="ttb-alert">TOP PRODUCT ALERT: $0.00 potential sales losses, restock now!</h4>
                <p>If you need time to restock, set a pre-sale quantity so the listing keeps selling. Push sends that quantity to Temu only for rows the approved rules accept.</p>
            </div>

            <div class="card shadow-sm border-0 mb-2">
                <div class="card-body py-2">
                    <div id="ttb-toolbar">
                        <span class="ttb-label">Pre-sale Qty:</span>
                        <button type="button" class="ttb-btn-ghost ttb-mode active" data-mode="fixed">Set to a fixed value</button>
                        <button type="button" class="ttb-btn-ghost ttb-mode" data-mode="increase">Increase</button>
                        <input type="number" min="0" step="1" id="ttb-amount" class="form-control form-control-sm ttb-amount" placeholder="Enter" aria-label="Pre-sale quantity">
                        <button type="button" class="ttb-btn" id="ttb-apply">Apply</button>
                        <input type="text" id="ttb-search" class="form-control form-control-sm ttb-search" placeholder="Search product, SKU, goods id" aria-label="Search">
                        <button type="button" class="ttb-btn" id="ttb-pull">Pull from Temu</button>
                        <button type="button" class="ttb-btn" id="ttb-push">Push approved (0)</button>
                        <button type="button" class="ttb-btn-ghost" id="ttb-rules-open" data-bs-toggle="modal" data-bs-target="#ttb-rules-modal">Approved rules</button>
                        <span class="badge bg-dark" id="ttb-count">Products: 0</span>
                        <span class="badge" id="ttb-approved" style="background:#ff7a00;">Approved: 0</span>
                    </div>
                    <div class="ttb-status text-muted mt-2" id="ttb-status"></div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-body p-0">
                    <div id="temu-traffic-boost-table"></div>
                </div>
            </div>
            <p class="ttb-foot">
                Estimated lost sales = Number of projected out-of-stock days in the look-ahead window × Average items sold per day × Base price per unit.
                Days of supply = ordinary stock + pre-sale stock, divided by average daily sales (Temu units in the last 30 days ÷ 30).
            </p>
        </div>
    </div>

    <div class="modal fade" id="ttb-rules-modal" tabindex="-1" aria-labelledby="ttb-rules-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="ttb-rules-title">Approved rules</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted" style="font-size:13px;">
                        A row is approved when its days of supply are under the limit and the estimated lost sales clear the minimum.
                        Push sends only those rows. Regular quantity is raised up to warehouse stock. The rest is pre-sale.
                    </p>
                    <div class="row g-3 ttb-rule">
                        <div class="col-md-6">
                            <label for="rule-horizon">Look-ahead days</label>
                            <input type="number" min="1" max="60" class="form-control form-control-sm" id="rule-horizon">
                            <div class="form-text">Out-of-stock days are counted inside this window. Seller Center uses 14.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="rule-approve-under">Approve when days of supply are under</label>
                            <input type="number" min="1" max="60" class="form-control form-control-sm" id="rule-approve-under">
                            <div class="form-text">A product at or above this many days is not approved.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="rule-min-lost">Minimum estimated lost sales ($)</label>
                            <input type="number" min="0" step="0.01" class="form-control form-control-sm" id="rule-min-lost">
                            <div class="form-text">Lost sales below this are not approved.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="rule-almost">Almost sold out at or under (days)</label>
                            <input type="number" min="1" max="60" class="form-control form-control-sm" id="rule-almost">
                            <div class="form-text">Shows the orange badge. Does not approve a row by itself.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="rule-cover">Cover this many days of demand</label>
                            <input type="number" min="1" max="90" class="form-control form-control-sm" id="rule-cover">
                            <div class="form-text">Target quantity = average daily sales × these days.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="rule-max-presale">Max pre-sale qty</label>
                            <input type="number" min="0" class="form-control form-control-sm" id="rule-max-presale">
                            <div class="form-text">Pre-sale on a row never goes above this.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="rule-max-target">Max total target qty</label>
                            <input type="number" min="1" class="form-control form-control-sm" id="rule-max-target">
                        </div>
                        <div class="col-md-3">
                            <label for="rule-max-pull">Max SKUs to pull</label>
                            <input type="number" min="1" max="500" class="form-control form-control-sm" id="rule-max-pull">
                        </div>
                        <div class="col-md-3">
                            <label for="rule-max-push">Max SKUs to push</label>
                            <input type="number" min="1" max="200" class="form-control form-control-sm" id="rule-max-push">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="rule-raise-inv">
                                <label class="form-check-label" for="rule-raise-inv">Raise regular qty up to warehouse INV before using pre-sale</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="rule-allow-presale">
                                <label class="form-check-label" for="rule-allow-presale">Allow pre-sale for the quantity warehouse stock does not cover</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="rule-never-lower">
                                <label class="form-check-label" for="rule-never-lower">Never lower the regular quantity that is already on Temu</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="ttb-btn" id="ttb-rules-save">Save rules</button>
                </div>
            </div>
        </div>
    </div>
    @include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const urls = {
                data: @json(route('temu.traffic.boost.data')),
                pull: @json(route('temu.traffic.boost.pull')),
                push: @json(route('temu.traffic.boost.push')),
                save: @json(route('temu.traffic.boost.rules.save')),
            };
            let rules = @json($rules);
            let mode = 'fixed';
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            function escapeHtml(value) {
                return String(value == null ? '' : value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function money(n) {
                return Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function setStatus(text, isError) {
                const el = document.getElementById('ttb-status');
                el.textContent = text || '';
                el.className = 'ttb-status mt-2 ' + (isError ? 'text-danger' : 'text-muted');
            }

            function fillRules(next) {
                rules = next || rules;
                document.getElementById('rule-horizon').value = rules.horizon_days;
                document.getElementById('rule-approve-under').value = rules.approve_under_days;
                document.getElementById('rule-min-lost').value = rules.min_lost_sales;
                document.getElementById('rule-almost').value = rules.almost_sold_out_days;
                document.getElementById('rule-cover').value = rules.cover_days;
                document.getElementById('rule-max-presale').value = rules.max_presale_qty;
                document.getElementById('rule-max-target').value = rules.max_target_qty;
                document.getElementById('rule-max-pull').value = rules.max_pull;
                document.getElementById('rule-max-push').value = rules.max_push;
                document.getElementById('rule-raise-inv').checked = !!rules.raise_regular_to_inv;
                document.getElementById('rule-allow-presale').checked = !!rules.allow_presale;
                document.getElementById('rule-never-lower').checked = !!rules.never_lower_regular;
            }

            function readRules() {
                return {
                    horizon_days: document.getElementById('rule-horizon').value,
                    approve_under_days: document.getElementById('rule-approve-under').value,
                    min_lost_sales: document.getElementById('rule-min-lost').value,
                    almost_sold_out_days: document.getElementById('rule-almost').value,
                    cover_days: document.getElementById('rule-cover').value,
                    max_presale_qty: document.getElementById('rule-max-presale').value,
                    max_target_qty: document.getElementById('rule-max-target').value,
                    max_pull: document.getElementById('rule-max-pull').value,
                    max_push: document.getElementById('rule-max-push').value,
                    raise_regular_to_inv: document.getElementById('rule-raise-inv').checked,
                    allow_presale: document.getElementById('rule-allow-presale').checked,
                    never_lower_regular: document.getElementById('rule-never-lower').checked,
                };
            }

            function paint(summary, rows) {
                const lost = summary && summary.lost_sales != null
                    ? Number(summary.lost_sales)
                    : (rows || []).reduce(function (sum, row) {
                        return sum + (row.approved ? Number(row.lost_sales || 0) : 0);
                    }, 0);
                const approved = summary && summary.approved != null
                    ? summary.approved
                    : (rows || []).filter(function (row) { return row.approved && row.picked; }).length;
                document.getElementById('ttb-alert').textContent = 'TOP PRODUCT ALERT: $' + money(lost) + ' potential sales losses, restock now!';
                document.getElementById('ttb-count').textContent = 'Products: ' + ((summary && summary.count) || (rows || []).length);
                document.getElementById('ttb-approved').textContent = 'Approved: ' + approved;
                const picked = (rows || []).filter(function (row) { return row.picked && row.approved; }).length;
                document.getElementById('ttb-push').textContent = 'Push approved (' + picked + ')';
            }

            function syncPickedCount() {
                const rows = table.getData();
                const picked = rows.filter(function (row) { return row.picked && row.approved; }).length;
                document.getElementById('ttb-push').textContent = 'Push approved (' + picked + ')';
            }

            const table = new Tabulator('#temu-traffic-boost-table', {
                ajaxURL: urls.data,
                ajaxResponse: function (url, params, response) {
                    if (response.rules) fillRules(response.rules);
                    paint(response.summary, response.rows || []);
                    if (response.message) setStatus(response.message, response.ok === false);
                    return response.rows || [];
                },
                layout: 'fitColumns',
                placeholder: 'No products are inside the approved-rules window.',
                columnDefaults: { headerSort: true, vertAlign: 'middle' },
                columns: [
                    {
                        title: '',
                        field: 'picked',
                        width: 46,
                        headerSort: false,
                        hozAlign: 'center',
                        titleFormatter: function () {
                            return '<input type="checkbox" id="ttb-pick-all" aria-label="Select approved rows">';
                        },
                        headerClick: function (event) {
                            const input = event.target.closest('input');
                            if (!input) return;
                            const on = input.checked;
                            table.getRows().forEach(function (row) {
                                const data = row.getData();
                                if (!data.approved) return;
                                row.update({ picked: on });
                            });
                            syncPickedCount();
                        },
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const disabled = row.approved ? '' : ' disabled';
                            const checked = row.picked && row.approved ? ' checked' : '';
                            return '<input type="checkbox" class="ttb-pick"' + checked + disabled + ' aria-label="Approve ' + escapeHtml(row.sku) + '">';
                        },
                        cellClick: function (event, cell) {
                            const input = event.target.closest('input');
                            if (!input || input.disabled) return;
                            cell.getRow().update({ picked: input.checked });
                            syncPickedCount();
                        },
                    },
                    {
                        title: 'Product info',
                        field: 'title',
                        minWidth: 280,
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const img = row.image
                                ? '<img src="' + escapeHtml(row.image) + '" alt="">'
                                : '<img alt="" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">';
                            return '<div class="ttb-product">' + img +
                                '<div><div class="name">' + escapeHtml(row.title) + '</div>' +
                                '<div class="meta">SKU: ' + escapeHtml(row.sku) + '<br>Goods ID: ' + escapeHtml(row.goods_id) +
                                '<br>SKU ID: ' + escapeHtml(row.sku_id) + '</div></div></div>';
                        },
                    },
                    {
                        title: 'Base price sales',
                        field: 'base_price',
                        width: 110,
                        hozAlign: 'right',
                        sorter: 'number',
                        formatter: function (cell) {
                            return '$' + money(cell.getValue());
                        },
                    },
                    {
                        title: 'Current quantity',
                        field: 'current_qty',
                        width: 150,
                        sorter: 'number',
                        headerTooltip: 'Ordinary stock on Temu. Days of supply include any pre-sale stock already set.',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const days = row.days_of_supply == null ? '' : '<div class="ttb-days">Estimated days of supply: ' + row.days_of_supply + '</div>';
                            const badge = row.almost_sold_out ? '<div><span class="ttb-badge">Almost sold out</span></div>' : '';
                            const presale = row.current_presale > 0 ? '<div class="ttb-days">Pre-sale already set: ' + row.current_presale + '</div>' : '';
                            return '<div>' + Number(cell.getValue() || 0) + '</div>' + badge + days + presale;
                        },
                    },
                    {
                        title: 'Updated total Qty',
                        field: 'updated_total',
                        width: 120,
                        hozAlign: 'center',
                        sorter: 'number',
                        headerTooltip: 'Regular qty + pre-sale qty.',
                    },
                    {
                        title: 'Regular Qty',
                        field: 'regular_qty',
                        width: 120,
                        hozAlign: 'center',
                        sorter: 'number',
                        editor: 'number',
                        editorParams: { min: 0, step: 1 },
                        headerTooltip: 'Ordinary stock to send. Warehouse INV caps this when that rule is on.',
                    },
                    {
                        title: 'Pre-sale Qty (Optional)',
                        field: 'presale_qty',
                        width: 150,
                        hozAlign: 'center',
                        sorter: 'number',
                        editor: 'number',
                        editorParams: { min: 0, step: 1 },
                        headerTooltip: 'Pre-sale stock to send (stock type 1). Optional.',
                    },
                    {
                        title: 'Lost sales',
                        field: 'lost_sales',
                        width: 110,
                        hozAlign: 'right',
                        sorter: 'number',
                        formatter: function (cell) {
                            return '<span class="ttb-money">$' + money(cell.getValue()) + '</span>';
                        },
                    },
                    {
                        title: 'INV',
                        field: 'inv',
                        width: 70,
                        hozAlign: 'center',
                        sorter: 'number',
                        headerTooltip: 'Warehouse stock in this app. Regular qty is not raised above this.',
                    },
                    {
                        title: 'Approved',
                        field: 'approved',
                        width: 110,
                        hozAlign: 'center',
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            const cls = cell.getValue() ? 'ttb-yes' : 'ttb-no';
                            const label = cell.getValue() ? 'Yes' : 'No';
                            return '<span class="' + cls + '" title="' + escapeHtml(row.reason || '') + '">' + label + '</span>';
                        },
                    },
                    {
                        title: 'Push',
                        field: 'push_message',
                        minWidth: 160,
                        headerSort: false,
                        formatter: function (cell) {
                            const row = cell.getRow().getData();
                            if (!row.push_message) return '';
                            const color = row.push_status === 'pushed' ? '#0a7a32' : '#c2410c';
                            return '<span style="color:' + color + '">' + escapeHtml(row.push_message) + '</span>';
                        },
                    },
                ],
            });

            table.on('cellEdited', function (cell) {
                const field = cell.getField();
                if (field !== 'regular_qty' && field !== 'presale_qty') return;
                const data = cell.getRow().getData();
                let regular = Math.max(0, parseInt(data.regular_qty, 10) || 0);
                let presale = Math.max(0, parseInt(data.presale_qty, 10) || 0);
                if (rules.never_lower_regular) regular = Math.max(regular, parseInt(data.current_qty, 10) || 0);
                if (!rules.allow_presale) presale = parseInt(data.current_presale, 10) || 0;
                presale = Math.min(presale, parseInt(rules.max_presale_qty, 10) || presale);
                regular = Math.min(regular, parseInt(rules.max_target_qty, 10) || regular);
                cell.getRow().update({
                    regular_qty: regular,
                    presale_qty: presale,
                    updated_total: regular + presale,
                });
            });

            function applyPayload(payload) {
                if (!payload) return;
                if (payload.rules) fillRules(payload.rules);
                table.setData(payload.rows || []);
                paint(payload.summary, payload.rows || []);
                setStatus(payload.message || '', payload.ok === false);
            }

            async function post(url, body) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body || {}),
                });
                const payload = await response.json().catch(function () { return { ok: false, message: 'The server did not return JSON.' }; });
                if (!response.ok && !payload.message) payload.message = 'Request failed (' + response.status + ').';
                return payload;
            }

            document.querySelectorAll('.ttb-mode').forEach(function (button) {
                button.addEventListener('click', function () {
                    mode = button.getAttribute('data-mode');
                    document.querySelectorAll('.ttb-mode').forEach(function (el) { el.classList.remove('active'); });
                    button.classList.add('active');
                });
            });

            document.getElementById('ttb-apply').addEventListener('click', function () {
                const amount = parseInt(document.getElementById('ttb-amount').value, 10);
                if (!Number.isFinite(amount) || amount < 0) {
                    setStatus('Enter a pre-sale quantity to apply.', true);
                    return;
                }
                const cap = parseInt(rules.max_presale_qty, 10);
                let changed = 0;
                table.getRows().forEach(function (row) {
                    const data = row.getData();
                    if (!data.picked || !data.approved) return;
                    let presale = mode === 'increase' ? (parseInt(data.presale_qty, 10) || 0) + amount : amount;
                    if (Number.isFinite(cap)) presale = Math.min(presale, cap);
                    const regular = parseInt(data.regular_qty, 10) || 0;
                    row.update({ presale_qty: presale, updated_total: regular + presale });
                    changed++;
                });
                setStatus(changed ? 'Pre-sale qty applied to ' + changed + ' approved row(s). Push to send it.' : 'Check the approved rows you want to update.', changed === 0);
            });

            document.getElementById('ttb-search').addEventListener('input', function (event) {
                const q = event.target.value.trim().toLowerCase();
                if (!q) {
                    table.clearFilter();
                    return;
                }
                table.setFilter(function (data) {
                    return [data.title, data.sku, data.goods_id, data.sku_id].join(' ').toLowerCase().indexOf(q) !== -1;
                });
            });

            document.getElementById('ttb-pull').addEventListener('click', async function () {
                const button = document.getElementById('ttb-pull');
                button.disabled = true;
                setStatus('Pulling live stock from Temu…');
                try {
                    applyPayload(await post(urls.pull, {}));
                } catch (error) {
                    setStatus(error.message || 'Pull failed.', true);
                } finally {
                    button.disabled = false;
                }
            });

            document.getElementById('ttb-push').addEventListener('click', async function () {
                const items = table.getData().filter(function (row) { return row.picked && row.approved; }).map(function (row) {
                    return {
                        sku: row.sku,
                        regular_qty: parseInt(row.regular_qty, 10) || 0,
                        presale_qty: parseInt(row.presale_qty, 10) || 0,
                    };
                });
                if (!items.length) {
                    setStatus('No approved rows are checked.', true);
                    return;
                }
                const button = document.getElementById('ttb-push');
                button.disabled = true;
                setStatus('Pushing ' + items.length + ' approved SKU(s) to Temu…');
                try {
                    const payload = await post(urls.push, { items: items });
                    applyPayload(payload);
                    const failed = (payload.results || []).filter(function (row) { return !row.ok; });
                    if (failed.length) {
                        setStatus((payload.message || 'Push finished.') + ' ' + failed.slice(0, 3).map(function (row) {
                            return row.sku + ': ' + row.message;
                        }).join(' · '), true);
                    }
                } catch (error) {
                    setStatus(error.message || 'Push failed.', true);
                } finally {
                    button.disabled = false;
                }
            });

            document.getElementById('ttb-rules-save').addEventListener('click', async function () {
                const button = document.getElementById('ttb-rules-save');
                button.disabled = true;
                try {
                    const payload = await post(urls.save, readRules());
                    applyPayload(payload);
                    const modal = document.getElementById('ttb-rules-modal');
                    if (modal && window.bootstrap && window.bootstrap.Modal) {
                        window.bootstrap.Modal.getOrCreateInstance(modal).hide();
                    }
                } catch (error) {
                    setStatus(error.message || 'Could not save rules.', true);
                } finally {
                    button.disabled = false;
                }
            });

            fillRules(rules);
        });
    </script>
@endsection
