@extends('layouts.vertical', ['title' => 'Item Not Received ('.$label.')'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .inr-stat { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 18px; min-width: 120px; text-align: center; background: #fff; }
        .inr-stat small { display: block; color: #6b7280; font-weight: 600; }
        .inr-stat strong { font-size: 1.4rem; }
        .inr-stat-red { background: #dc2626; border-color: #dc2626; }
        .inr-stat-red small, .inr-stat-red strong { color: #fff; }
        .inr-removed { width: 16px; height: 16px; cursor: pointer; }
        .inr-carrier[aria-pressed="true"] { background: #e7f1ff; border-color: #0d6efd; }
        .inr-id { position: relative; display: inline-flex; }
        .inr-dot { width: 12px; height: 12px; border-radius: 50%; background: #198754; }
        .inr-pop { display: none; position: absolute; left: 100%; top: 50%; transform: translateY(-50%); z-index: 50;
            align-items: center; gap: 8px; white-space: nowrap; padding: 4px 6px 4px 10px; background: #fff;
            border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12); }
        .inr-id:hover .inr-pop { display: flex; }
        #inr-table .tabulator-cell[tabulator-field="transaction_id"],
        #inr-table .tabulator-cell[tabulator-field="tracking_number"],
        #inr-table .tabulator-cell[tabulator-field="case_id"] { overflow: visible; z-index: 12; }
        #inr-table .tabulator-cell[tabulator-field="tracking_number"] .inr-pop,
        #inr-table .tabulator-cell[tabulator-field="case_id"] .inr-pop { left: auto; right: 100%; }
        #inr-table .tabulator-row:has(.inr-id:hover) { z-index: 12; }
        .inr-yes { color: #991b1b; font-weight: 700; }
        /* Compact cells so every column fits the screen width. */
        #inr-table { font-size: 12px; }
        #inr-table .tabulator-cell { padding: 4px 6px; }
        #inr-table .tabulator-col .tabulator-col-content { padding: 4px 6px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Item Not Received ('.$label.')',
        'sub_title' => 'Account Health Master',
    ])

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="mb-3">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <h5 class="mb-0">Official eBay seller standards</h5>
                    <button type="button" id="inrRefreshRate" class="btn btn-sm btn-outline-secondary" title="Ask eBay again">
                        <i class="fas fa-rotate"></i>
                    </button>
                    <span class="text-muted small">From eBay's Analytics API. Item not received cases count toward the transaction defect rate.</span>
                </div>
                <div id="inrRate" class="text-muted small">Loading from eBay…</div>
            </div>
            <hr>
            <h5 class="mb-2">Item not received cases (uploaded report)</h5>
            <p class="text-muted small mb-2">
                eBay's API gives the overall rates only, not the cases. Download the report in Seller Hub
                (Performance &rarr; Seller dashboard &rarr; Transaction defects &rarr; Item not received &rarr; Download) and upload it here as CSV or Excel.
                Uploading again adds new cases only; cases already here are never overwritten.
            </p>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex flex-wrap gap-2">
                    <div class="inr-stat"><small>Cases</small><strong id="inrRows" data-ace-label="Cases" class="text-danger">0</strong></div>
                    <div class="inr-stat inr-stat-red" title="Cases whose Removed box is not ticked yet"><small>Not removed</small><strong id="inrNotRemoved" data-ace-label="Not removed">0</strong></div>
                    <div class="inr-stat"><small>Counted in rate</small><strong id="inrCounted" data-ace-label="Counted in rate">0</strong></div>
                    <div class="inr-stat" title="No delivered date in the report"><small>Not delivered</small><strong id="inrNotDelivered" data-ace-label="Not delivered" class="text-danger">0</strong></div>
                    <div class="inr-stat" title="Delivered after the estimated delivery date"><small>Delivered late</small><strong id="inrLate" data-ace-label="Delivered late" class="text-danger">0</strong></div>
                    <div class="inr-stat" title="Delivered, and on or before the estimated delivery date"><small>Delivered on time</small><strong id="inrOnTime" data-ace-label="Delivered on time">0</strong></div>
                    <div class="inr-stat" title="Average days from the sale to the case"><small>Avg case days</small><strong id="inrAvgCase" data-ace-label="Avg case days">0</strong></div>
                    <div class="inr-stat"><small>Value</small><strong id="inrValue" data-ace-label="Value">$0</strong></div>
                    <span id="inrCarriers" class="d-flex flex-wrap gap-2"></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" id="inrSearch" class="form-control" placeholder="Search transaction, case, SKU, item, tracking" style="width: 300px;">
                    <input type="file" id="inrFile" class="d-none" accept=".csv,.tsv,.txt,.xlsx,.xls">
                    <button type="button" id="inrUpload" class="btn btn-primary text-nowrap"><i class="fas fa-upload me-1"></i> Upload</button>
                    <div class="dropdown">
                        <button type="button" class="btn btn-success dropdown-toggle text-nowrap" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-download me-1"></i> Download
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><button type="button" class="dropdown-item" data-download="all">All rows</button></li>
                            <li><button type="button" class="dropdown-item" data-download="active">Filtered rows</button></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div id="inrMessage" class="alert d-none" role="alert"></div>
            <div id="inr-table"></div>
        </div>
    </div>

    @include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const message = document.getElementById('inrMessage');
            const say = (type, content) => { message.className = 'alert alert-' + type; message.textContent = content; };
            const escapeHtml = value => { const s = document.createElement('span'); s.textContent = value ?? ''; return s.innerHTML; };

            // ── Official seller standards from eBay's API ────────────────────────────
            const rateBox = document.getElementById('inrRate');
            const percent = (value, numerator, denominator) => {
                if (denominator !== null && denominator !== undefined && Number(denominator) > 0 && numerator !== null && numerator !== undefined) {
                    return (Number(numerator) * 100 / Number(denominator)).toFixed(2) + '%';
                }
                if (value === null || value === undefined || value === '' || isNaN(Number(value))) return '—';
                const number = Number(value);
                return (number <= 1 ? number * 100 : number).toFixed(2) + '%';
            };
            const nice = key => String(key || '').toLowerCase().replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());
            const levelClass = level => ({ TOP_RATED: 'text-success', ABOVE_STANDARD: 'text-success', BELOW_STANDARD: 'text-danger', STANDARD: 'text-success' }[level] || '');
            // Metrics that include item not received cases.
            const related = metric => /DEFECT|CASES_CLOSED|NOT_RECEIVED|INR/.test(metric.key);

            function showRate(result) {
                if (!result.success) {
                    rateBox.innerHTML = '<span class="text-danger">Could not get the rates from eBay: ' + escapeHtml(result.message || 'unknown error') + '</span>';
                    return;
                }
                const profiles = result.profiles || [];
                if (!profiles.length) { rateBox.textContent = 'eBay returned no seller standards profile.'; return; }
                let html = '<div class="d-flex flex-wrap gap-2">';
                profiles.forEach(profile => {
                    const title = [profile.program && nice(profile.program.replace(/^PROGRAM_/, '')), profile.cycle && nice(profile.cycle)].filter(Boolean).join(' · ');
                    const metrics = (profile.metrics || []).filter(related);
                    metrics.forEach(m => {
                        html += '<div class="inr-stat text-start"><small>' + escapeHtml(nice(m.key)) + '<br>' + escapeHtml(title || 'Profile') + '</small>'
                            + '<strong class="' + levelClass(m.level) + '">' + percent(m.value, m.numerator, m.denominator) + '</strong>'
                            + '<div class="small text-muted">' + (m.numerator ?? '—') + ' of ' + (m.denominator ?? '—') + ' transactions</div>'
                            + '<div class="small">Level: <b class="' + levelClass(m.level) + '">' + escapeHtml(nice(m.level)) + '</b></div></div>';
                    });
                    if (!metrics.length) html += '<div class="inr-stat text-start"><small>' + escapeHtml(title || 'Profile') + '</small><strong>—</strong><div class="small text-muted">No defect metric in this profile</div></div>';
                });
                html += '</div><details class="mt-2"><summary class="small">All seller standard metrics</summary>';
                profiles.forEach(profile => {
                    html += '<div class="small fw-bold mt-2">' + escapeHtml([profile.program, profile.cycle, profile.evaluation_date].filter(Boolean).join(' · ')) + '</div>'
                        + '<table class="table table-sm w-auto mb-1"><thead><tr><th>Metric</th><th>Rate</th><th>Count</th><th>Level</th></tr></thead><tbody>';
                    (profile.metrics || []).forEach(m => {
                        html += '<tr><td>' + escapeHtml(nice(m.key)) + '</td><td>' + percent(m.value, m.numerator, m.denominator) + '</td><td>'
                            + (m.numerator ?? '—') + ' / ' + (m.denominator ?? '—') + '</td><td>' + escapeHtml(nice(m.level)) + '</td></tr>';
                    });
                    html += '</tbody></table>';
                });
                html += '</details>';
                if (result.fetched_at) html += '<p class="text-muted small mb-0 mt-1">Fetched ' + escapeHtml(result.fetched_at) + '.</p>';
                rateBox.innerHTML = html;
            }

            async function loadRate(refresh) {
                rateBox.textContent = 'Loading from eBay…';
                try {
                    const response = await fetch(@json(route('ebay'.$channel.'.inr.report.rate')) + (refresh ? '?refresh=1' : ''), { headers: { 'Accept': 'application/json' } });
                    showRate(await response.json());
                } catch (error) {
                    showRate({ success: false, message: error.message });
                }
            }
            document.getElementById('inrRefreshRate').addEventListener('click', () => loadRate(true));
            loadRate(false);

            // ── Table ─────────────────────────────────────────────────────────────────
            const text = (title, field, extra) => Object.assign({ title, field, headerFilter: 'input' }, extra);
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const shortDate = value => {
                const [, month, day, time] = String(value || '').match(/^\d{4}-(\d{2})-(\d{2})(?: (\d{2}:\d{2}))?/) || [];
                return month ? [Number(day), months[month - 1], time].filter(Boolean).join(' ') : '';
            };
            const date = (title, field) => ({
                title, field, headerFilter: 'input', sorter: 'string',
                formatter: cell => shortDate(cell.getValue()),
                headerFilterFunc: (term, value) => (' ' + shortDate(value).toLowerCase()).includes(' ' + term.trim().toLowerCase()),
            });
            const list = (title, field, extra) => Object.assign({
                title, field, headerFilter: 'list', headerFilterParams: { valuesLookup: true, clearable: true }, headerFilterFunc: '=',
            }, extra);
            const day = value => Date.parse(String(value).slice(0, 10)) / 86400000;

            // Delivered: green on or before the estimated delivery, red after it, red "None" when it never arrived.
            const delivered = (title, field) => Object.assign(date(title, field), {
                headerTooltip: 'Delivered date. Red: after the estimated delivery, or not delivered at all',
                formatter: cell => {
                    const row = cell.getData();
                    const value = cell.getValue();
                    if (!value) { cell.getElement().style.backgroundColor = '#f8d7da'; return '<span class="inr-yes">None</span>'; }
                    if (row.estimated_delivery_date) {
                        cell.getElement().style.backgroundColor = day(value) > day(row.estimated_delivery_date) ? '#f8d7da' : '#d1e7dd';
                    }
                    return shortDate(value);
                },
            });

            const copyButton = (value, label) => {
                const button = document.createElement('button');
                const icon = '<i class="fas fa-copy"></i>';
                button.type = 'button';
                button.className = 'btn btn-sm btn-light py-0 px-2';
                button.title = 'Copy ' + label;
                button.innerHTML = icon;
                button.addEventListener('click', async () => {
                    await navigator.clipboard.writeText(value);
                    button.innerHTML = '<i class="fas fa-check text-success"></i>';
                    setTimeout(() => button.innerHTML = icon, 1200);
                });
                return button;
            };
            // The carrier from the tracking number's look, as there is no carrier column in this report.
            const carrierOf = number => {
                const id = String(number || '');
                if (!id) return '';
                if (/^(GFUS|CIUS)/i.test(id)) return 'GOFO';
                if (/^1Z/i.test(id)) return 'UPS';
                if (/^9[1-5]\d{18,20}$/.test(id)) return 'USPS';
                if (/^\d{12,15}$/.test(id)) return 'FedEx';
                return 'Other';
            };
            const trackingUrl = number => {
                const id = encodeURIComponent(number);
                switch (carrierOf(number)) {
                    case 'GOFO': return 'https://www.gofo.com/us/track?searchID=' + id;
                    case 'UPS': return 'https://www.ups.com/track?tracknum=' + id;
                    case 'FedEx': return 'https://www.fedex.com/fedextrack/?trknbr=' + id;
                    case 'USPS': return 'https://tools.usps.com/go/TrackConfirmAction?tLabels=' + id;
                    default: return 'https://t.17track.net/en#nums=' + id; // carrier not recognised: a tracker that finds it
                }
            };
            const idDot = (label, urlFor) => cell => {
                const id = String(cell.getValue() || '');
                const wrap = document.createElement('span');
                if (!id) return wrap;
                wrap.className = 'inr-id';
                wrap.innerHTML = '<span class="inr-dot"></span><span class="inr-pop"><strong></strong></span>';
                const url = urlFor?.(id, cell.getData());
                const shown = document.createElement(url ? 'a' : 'span');
                shown.textContent = id;
                if (url) {
                    Object.assign(shown, { href: url, target: '_blank', rel: 'noopener noreferrer', title: 'Open' });
                    shown.className = 'text-decoration-underline';
                    // Clicking the dot opens the link in a new tab too.
                    const dot = wrap.querySelector('.inr-dot');
                    const open = document.createElement('a');
                    Object.assign(open, { href: url, target: '_blank', rel: 'noopener noreferrer', title: 'Open ' + label + ' in a new tab' });
                    open.style.cssText = 'display:inline-flex;padding:4px;cursor:pointer;';
                    dot.replaceWith(open);
                    open.append(dot);
                }
                wrap.querySelector('strong').append(shown);
                wrap.querySelector('.inr-pop').append(copyButton(id, label));
                return wrap;
            };
            function plainTooltip(event, cell) { return escapeHtml(cell.getValue()); }
            function invTooltip(event, cell) {
                const info = cell.getData().inv_info;
                if (!info) return 'No inventory found for this row.';
                if (info.reason) return escapeHtml(info.reason);
                const sold = shortDate(info.sold_at);
                const dayText = shortDate(info.snapshot_date);
                const exact = info.snapshot_date === String(info.sold_at).slice(0, 10);
                return '<b>Inv ' + escapeHtml(info.closing) + '</b> on ' + escapeHtml(sold) + ' (sold, Pacific time)'
                    + '<br>Daily snapshot of ' + escapeHtml(dayText) + (exact ? '' : ' (latest before the sale)') + ':'
                    + '<br>Opening ' + escapeHtml(info.opening) + ' &rarr; Closing ' + escapeHtml(info.closing)
                    + '<br>Sold ' + escapeHtml(info.sold) + ', restocked ' + escapeHtml(info.restocked)
                    + '<br><span style="opacity:.7">Snapshots are daily, so this is the day\'s figure, not the exact minute.</span>';
            }

            function removedBox(cell) {
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.className = 'inr-removed';
                box.checked = !!cell.getValue();
                box.addEventListener('click', event => event.stopPropagation());
                box.addEventListener('change', async () => {
                    const removed = box.checked;
                    box.disabled = true;
                    try {
                        const response = await fetch(@json(url('/item-not-received-ebay'.$channel)) + '/' + cell.getData().id + '/removed', {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ removed }),
                        });
                        if (!response.ok) { const body = await response.json().catch(() => ({})); throw new Error('HTTP ' + response.status + (body.message ? ': ' + body.message : '')); }
                        await cell.getRow().update(await response.json());
                        summarise(table.getData('active'));
                    } catch (error) {
                        box.checked = !removed;
                        box.disabled = false;
                        say('danger', 'Removed not saved (' + error.message + '). Reload the page and try again.');
                    }
                });
                return box;
            }

            async function saveRemark(cell) {
                const remark = String(cell.getValue() ?? '').trim();
                try {
                    const response = await fetch(@json(url('/item-not-received-ebay'.$channel)) + '/' + cell.getData().id + '/remark', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ remark }),
                    });
                    if (!response.ok) { const body = await response.json().catch(() => ({})); throw new Error('HTTP ' + response.status + (body.message ? ': ' + body.message : '')); }
                    await cell.getRow().update(await response.json());
                } catch (error) {
                    cell.restoreOldValue();
                    say('danger', 'Remark not saved (' + error.message + '). Reload the page and try again.');
                }
            }
            function remarkHistory(entries) {
                const box = document.createElement('div');
                box.style.cssText = 'max-width: 340px; max-height: 260px; overflow-y: auto; padding: 4px 8px;';
                if (!entries.length) box.textContent = 'No history yet.';
                entries.forEach(entry => {
                    const item = document.createElement('div');
                    item.className = 'border-bottom py-1';
                    const meta = document.createElement('small');
                    meta.className = 'd-block text-muted';
                    meta.textContent = shortDate(entry.at) + (entry.user ? ' · ' + entry.user : '');
                    const body = document.createElement('div');
                    body.textContent = entry.remark || '(cleared)';
                    item.append(meta, body);
                    box.append(item);
                });
                return box;
            }

            const table = new Tabulator('#inr-table', {
                ajaxURL: @json(route('ebay'.$channel.'.inr.report.data')),
                layout: 'fitColumns',
                columnDefaults: { hozAlign: 'center', headerHozAlign: 'center', minWidth: 56 },
                height: '68vh',
                pagination: true,
                paginationSize: 100,
                paginationSizeSelector: [50, 100, 250, 500],
                paginationCounter: 'rows',
                placeholder: 'No data. Upload the item not received report to begin.',
                columns: [
                    text('Transaction', 'transaction_id', { minWidth: 110, formatter: idDot('transaction ID') }),
                    text('Item ID', 'item_id', {
                        minWidth: 100,
                        formatter: idDot('item ID', id => 'https://www.ebay.com/itm/' + encodeURIComponent(id)),
                    }),
                    text('SKU', 'sku', { minWidth: 90 }),
                    // Inventory of the SKU on the day it was sold; hover for the day's opening, closing, sold and restocked.
                    {
                        title: 'Inv', field: 'inv', minWidth: 56, sorter: 'number', sorterParams: { alignEmptyValues: 'bottom' },
                        headerFilter: 'input', headerFilterFunc: '=',
                        headerTooltip: 'Inventory of the SKU on the day it was sold (hover a value for the date and time)',
                        formatter: cell => cell.getValue() === null || cell.getValue() === undefined ? '' : escapeHtml(cell.getValue()),
                        tooltip: invTooltip,
                    },
                    text('Item title', 'item_title', { visible: false, width: 260, tooltip: plainTooltip }),
                    date('Sold', 'transaction_date'),
                    date('Handle by', 'handle_by_date'),
                    Object.assign(date('Est Dlvy', 'estimated_delivery_date'), { headerTooltip: 'Estimated delivery date' }),
                    text('Tracking', 'tracking_number', { minWidth: 80, formatter: idDot('tracking number', number => trackingUrl(number)) }),
                    {
                        title: 'Carrier', field: 'carrier', headerFilter: 'list', headerFilterParams: { valuesLookup: true, clearable: true },
                        headerFilterFunc: '=', headerTooltip: 'Worked out from the tracking number',
                        mutator: (value, row) => carrierOf(row.tracking_number),
                    },
                    delivered('Dlvd', 'delivered_date'),
                    // Days from the estimated delivery to the delivery: negative means early, blank means not delivered.
                    {
                        title: 'Delay', field: 'delay_days', headerTooltip: 'Days from the estimated delivery to the delivery (negative = early)',
                        headerFilter: 'input', headerFilterFunc: '=', sorter: 'number', sorterParams: { alignEmptyValues: 'bottom' },
                        mutator: (value, row) => row.delivered_date && row.estimated_delivery_date
                            ? day(row.delivered_date) - day(row.estimated_delivery_date) : '',
                    },
                    date('Case filed', 'case_file_date'),
                    // Calendar days from the sale to the case.
                    {
                        title: 'Case days', field: 'case_days', headerTooltip: 'Days from the sale to the case',
                        headerFilter: 'input', headerFilterFunc: '=', sorter: 'number', sorterParams: { alignEmptyValues: 'bottom' },
                        mutator: (value, row) => row.case_file_date && row.transaction_date ? day(row.case_file_date) - day(row.transaction_date) : '',
                    },
                    text('Case ID', 'case_id', { minWidth: 90, formatter: idDot('case ID') }),
                    list('Counted', 'included_in_rate', {
                        headerTooltip: 'Included in the rate calculation',
                        formatter: cell => cell.getValue() === 'Yes' ? '<span class="inr-yes">Yes</span>' : escapeHtml(cell.getValue()),
                    }),
                    {
                        title: 'Price', field: 'item_price', sorter: 'number', headerFilter: 'input', headerFilterFunc: '>=',
                        formatter: cell => cell.getValue() === null || cell.getValue() === undefined ? '' : '$' + Number(cell.getValue()).toFixed(2),
                        accessorDownload: value => value,
                    },
                    {
                        title: 'Removed', field: 'removed', minWidth: 70, headerTooltip: 'Tick when the case has been removed',
                        headerFilter: 'tickCross', headerFilterParams: { tristate: true }, headerFilterEmptyCheck: value => value === null || value === undefined,
                        sorter: 'boolean',
                        formatter: removedBox,
                        accessorDownload: value => value ? 'Yes' : '',
                    },
                    text('Remarks', 'remark', {
                        minWidth: 120, widthGrow: 2, editor: 'input', editorParams: { elementAttributes: { maxlength: '1000' } },
                        tooltip: plainTooltip, formatter: 'plaintext', cellEdited: saveRemark,
                    }),
                    {
                        title: 'History', field: 'remark_history', headerSort: false,
                        formatter: cell => (cell.getValue() || []).length
                            ? '<i class="fas fa-clock-rotate-left text-primary" title="Show history"></i> ' + cell.getValue().length : '',
                        clickPopup: (event, cell) => remarkHistory(cell.getValue() || []),
                        accessorDownload: history => (history || []).map(h => `${h.at} ${h.user || ''}: ${h.remark || '(cleared)'}`).join(' | '),
                    },
                    text('Buyer', 'buyer_id', { visible: false }),
                    list('Category', 'category', { visible: false }),
                    list('Shipping category', 'shipping_category', { visible: false }),
                    { title: 'Handling days', field: 'stated_handling_time', visible: false, sorter: 'number', headerFilter: 'input', headerFilterFunc: '=' },
                    date('Last uploaded', 'last_uploaded'),
                ],
            });

            // Totals follow the search box and the column filters.
            function summarise(rows) {
                const count = test => rows.filter(test).length;
                const caseDays = rows.map(row => row.case_days).filter(days => days !== '' && days !== null && days !== undefined && !isNaN(Number(days)));
                document.getElementById('inrRows').textContent = rows.length;
                document.getElementById('inrNotRemoved').textContent = count(row => !row.removed);
                document.getElementById('inrCounted').textContent = count(row => row.included_in_rate === 'Yes');
                document.getElementById('inrNotDelivered').textContent = count(row => !row.delivered_date);
                document.getElementById('inrLate').textContent = count(row => row.delay_days !== '' && Number(row.delay_days) > 0);
                document.getElementById('inrOnTime').textContent = count(row => row.delay_days !== '' && Number(row.delay_days) <= 0);
                document.getElementById('inrAvgCase').textContent = caseDays.length
                    ? Math.round(caseDays.reduce((sum, days) => sum + Number(days), 0) / caseDays.length) : '0';
                const value = rows.reduce((sum, row) => sum + Number(row.item_price || 0), 0);
                document.getElementById('inrValue').textContent = '$' + value.toLocaleString('en-US', { maximumFractionDigits: 0 });
            }

            // Carrier badges count every uploaded row and filter the table when clicked.
            let selectedCarrier = null;
            function countCarriers(rows) {
                const totals = {};
                rows.forEach(row => { const name = row.carrier || carrierOf(row.tracking_number); if (name) totals[name] = (totals[name] || 0) + 1; });
                const holder = document.getElementById('inrCarriers');
                holder.innerHTML = '';
                Object.entries(totals).sort((a, b) => b[1] - a[1]).slice(0, 4).forEach(([name, total]) => {
                    const badge = document.createElement('button');
                    badge.type = 'button';
                    badge.className = 'inr-stat inr-carrier';
                    badge.setAttribute('aria-pressed', name === selectedCarrier);
                    badge.title = 'Click to show only ' + name + '; click again to show all';
                    badge.innerHTML = '<small>' + escapeHtml(name) + ' <i class="fas fa-filter"></i></small><strong>' + total + ' (' + (total * 100 / rows.length).toFixed(0) + '%)</strong>';
                    badge.addEventListener('click', () => { selectedCarrier = selectedCarrier === name ? null : name; applyFilters(); countCarriers(table.getData()); });
                    holder.append(badge);
                });
            }

            const search = document.getElementById('inrSearch');
            function applyFilters() {
                const term = search.value.trim().toLowerCase();
                if (!term && !selectedCarrier) { table.clearFilter(); return; }
                table.setFilter(row => (!selectedCarrier || carrierOf(row.tracking_number) === selectedCarrier)
                    && (!term || [row.transaction_id, row.case_id, row.sku, row.item_id, row.item_title, row.tracking_number, row.buyer_id]
                        .some(value => String(value || '').toLowerCase().includes(term))));
            }
            search.addEventListener('input', applyFilters);

            table.on('dataProcessed', () => { summarise(table.getData('active')); countCarriers(table.getData()); });
            table.on('dataFiltered', (filters, rows) => summarise(rows.map(row => row.getData())));

            // Excel rather than CSV, so long tracking numbers keep every digit.
            document.querySelectorAll('[data-download]').forEach(item => item.addEventListener('click', () => {
                const range = item.dataset.download;
                table.download('xlsx', 'ebay{{ $channel }}-item-not-received-' + (range === 'all' ? 'all' : 'filtered') + '.xlsx', { sheetName: 'Item not received' }, range);
            }));

            const fileInput = document.getElementById('inrFile');
            const button = document.getElementById('inrUpload');
            button.addEventListener('click', () => fileInput.click());
            fileInput.addEventListener('change', async function () {
                const file = fileInput.files[0];
                if (!file) return;
                const body = new FormData();
                body.append('file', file);
                button.disabled = true;
                say('info', 'Uploading ' + file.name + '…');
                try {
                    const response = await fetch(@json(route('ebay'.$channel.'.inr.report.upload')), {
                        method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body,
                    });
                    const result = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(result.message || 'Upload failed (HTTP ' + response.status + ').');
                    say('success', result.message);
                    await table.replaceData();
                } catch (error) {
                    say('danger', error.message);
                } finally {
                    button.disabled = false;
                    fileInput.value = '';
                }
            });
        });
    </script>
@endsection